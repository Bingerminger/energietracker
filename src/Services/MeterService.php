<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Storage\JsonStore;
use Energietracker\Config\Utilities;
use Energietracker\Support\Dates;
use Energietracker\Support\FieldRules;
use Energietracker\Support\Input;
use Energietracker\Http\NotFoundException;
use Energietracker\Support\LocalizedException;
use Energietracker\Support\TextLimits;

/**
 * Manages meters per utility.
 *
 * A "meter" is a logical counter line (e.g. "Heizung Gas", "Warmwasser Gas",
 * "Wallbox Strom"). Each meter has 1..n physical devices over time —
 * device replacement (Zählertausch) is modelled as closing the old device
 * (removed_on + final_counter) and opening a new one (installed_on +
 * initial_counter).
 *
 * Consumption across a device replacement is computed as:
 *   (old.final_counter - reading_on_old_device) +
 *   (reading_on_new_device - new.initial_counter)
 *
 * This eliminates the "phantom drop" that v0.9.0 had after meter replacement.
 */
final class MeterService
{
    /** v3.4.0 (N1020) — Zeichensatz für Kennungen, die der Client wählt (Geräte beim Anlegen). */
    public const ID = '/^[A-Za-z0-9_-]{1,64}$/';

    /**
     * v3.12.0 — Felder eines Zählers, die Text oder eine Zahl sein müssen: Eine Liste oder ein
     * Objekt ergab bisher 500 („Array to string conversion“), s. Support\Input.
     */
    private const TEXT_FIELDS = ['name', 'icon', 'notes', 'installed_on', 'device_serial', 'capacity_unit', 'capture', 'role',
        'external_id', 'parent_meter_id', 'meter_group_id', 'malo_id', 'melo_id', 'obis', 'hdd_base_temp'];

    /**
     * v3.15.0 (B-13) — Schalter am Zähler „Hinweis bei stehendem Stand“ (Wahrheitswert, fehlt = Vorgabe der Rolle,
     * Utilities::staleAlertDefault). Liest StandingReadingService::watches; setzt applyStaleAlert.
     */
    public const STALE_ALERT = 'stale_alert';

    /**
     * v3.15.0 (#111, L-Z111d) — Rundungsspielraum an End- und Anfangsstand eines Zählertauschs: eine Einheit der
     * Zählerstände (1 m³ bzw. 1 kWh). Oben höchstens ein Viertel des Abstands der beiden Stände (deviceFor).
     */
    public const SWAP_ROUNDING = 1.0;

    public function __construct(private JsonStore $store, private I18nService $i18n) {}

    /** v3.7.0 — Zuständigkeit (`assignee_id`) gegen das Personenverzeichnis prüfen. */
    private ?ResponsibilityService $responsibility = null;

    public function attachResponsibility(ResponsibilityService $responsibility): void
    {
        $this->responsibility = $responsibility;
    }

    /**
     * v3.7.0 — zuständige Person aus der Eingabe (fehlt = unverändert, null
     * oder leer = niemand). Ohne Personenverzeichnis genügt die Form der ID.
     *
     * @param array<string,mixed> $m
     * @param array<string,mixed> $input
     */
    private function applyAssignee(array &$m, array $input): void
    {
        if (!array_key_exists('assignee_id', $input)) return;
        $current = is_string($m['assignee_id'] ?? null) ? $m['assignee_id'] : null;
        $id = ($this->responsibility ?? new ResponsibilityService($this->store))->checkInput($input['assignee_id'], $current);
        $m = ResponsibilityService::apply($m, $id);
    }

    /**
     * Zähler, wie die Rechnung sie sieht. v3.13.0 (K2d) — Bestand nach der gemeinsamen Regel
     * (Support\FieldRules::view): Ein Feld, das die Schreibwege heute abweisen (Name als Liste, Tankbestand 10³⁰⁰,
     * Anfangsstand über 10¹²), gilt als nicht eingetragen; ein Zähler ohne Geräteliste fällt aus der Rechnung. Die
     * Datei bleibt, wie sie ist. Schreibwege lesen stored().
     *
     * @return array<int,array<string,mixed>>
     */
    public function list(string $utility): array
    {
        $this->assertUtility($utility);
        return \Energietracker\Support\FieldRules::view($this->store, "$utility/meters.json", 'meters')[0];
    }

    /**
     * v3.13.0 (K2d) — die gespeicherten Zähler, wie sie in der Datei stehen: für jeden Weg, der meters.json liest und
     * wieder schreibt (sonst fielen Zähler mit einem Altwert beim nächsten Speichern weg).
     *
     * @return array<int,array<string,mixed>>
     */
    private function stored(string $utility): array
    {
        $this->assertUtility($utility);
        $meters = $this->store->read("$utility/meters.json", []);
        return is_array($meters) ? array_values($meters) : [];
    }

    public function get(string $utility, string $meterId): ?array
    {
        foreach ($this->list($utility) as $m) {
            if (($m['id'] ?? null) === $meterId) return $m;
        }
        return null;
    }

    /** @var (callable(): bool)|null v3.15.1 — darf diese Anfrage einen Zähler anlegen? (App: nicht als Mitglied) */
    private $mayCreate = null;

    /** v3.15.1 — die Regel für den Zähler, den ein Schreibvorgang ohne `meter_id` anlegt: dieselbe wie für `POST …/meters`. */
    public function attachCreateRule(callable $mayCreate): void
    {
        $this->mayCreate = $mayCreate;
    }

    /** Returns the default meter id (first active one, or first if none active). */
    public function defaultId(string $utility): string
    {
        $meters = $this->list($utility);
        if (empty($meters)) {
            $this->ensureDefault($utility);
            // v3.13.0 (K2d) — sind alle gespeicherten Zähler unbrauchbar, bleibt der erste gespeicherte die Vorgabe
            $meters = $this->list($utility) ?: $this->stored($utility);
        }
        foreach ($meters as $m) {
            if (!empty($m['active'])) return (string)$m['id'];
        }
        return (string)($meters[0]['id'] ?? '');
    }

    public function ensureDefault(string $utility): void
    {
        // v3.13.0 (K2d) — gezählt wird, was in der Datei steht: Ein Zähler mit Altwert darf nie durch den Standardzähler
        // ersetzt werden
        $meters = $this->stored($utility);
        if (!empty($meters)) return;
        if ($this->mayCreate !== null && !($this->mayCreate)()) {
            throw new \Energietracker\Http\HttpStatusException(403, 'errors.auth.adminOnly', logMessage: "default meter for $utility: admins only");
        }
        $u = Utilities::get($utility);
        $meterId = 'm_' . $utility . '_default';
        $this->store->write("$utility/meters.json", [[
            'id'         => $meterId,
            // v2.2.0 — Default-Zählername in der eingestellten Sprache; eine
            // englische Frischinstallation begrüßte den Nutzer sonst mit
            // „Hauptzähler". Der Name wird einmal geschrieben und gehört ab
            // dann dem Nutzer.
            'name'       => $this->i18n->defaultMeterName($utility),
            'icon'       => $u['icon'],
            'created_at' => date('Y-m-d'),
            'active'     => true,
            'notes'      => '',
            'devices'    => [[
                'id'               => 'd_' . $utility . '_1',
                'serial'           => null,
                'installed_on'     => date('Y-m-d'),
                'initial_counter'  => 0.0,
                'removed_on'       => null,
                'final_counter'    => null,
                'reason'           => null,
            ]],
        ]]);
    }

    public function create(string $utility, array $input): array
    {
        $this->assertUtility($utility);
        $u = Utilities::get($utility);
        if (empty($u['allow_multiple_meters']) && !empty($this->stored($utility))) {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.multipleMeters', ['utility' => $this->i18n->utilityLabel($utility)]));
        }
        $isDelivery = Utilities::isDelivery($utility);
        // v3.12.0 — Liste oder Objekt statt Text: 400 statt 500 (Support\Input)
        Input::assertTexts($input, self::TEXT_FIELDS);
        TextLimits::assert($input, 'meters');   // v3.13.0 (Paket F) — Höchstlängen (Name, Notiz, Zäsur, Peilstand)
        foreach (is_array($input['devices'] ?? null) ? $input['devices'] : [] as $d) {
            if (!is_array($d)) continue;
            Input::assertTexts($d, ['id', 'installed_on', 'removed_on', 'reason', 'serial']);   // v3.13.0 — auch die Gerätenummer
            foreach (['installed_on', 'removed_on'] as $f) if (($d[$f] ?? '') !== '') $this->assertDate((string)$d[$f]);
        }

        // v2.6.0 — docs/API.md beschrieb bis v2.5.3 ein Objekt `device`
        // {serial, installed_on, initial_counter}, das der Code nie las: Wer
        // danach integrierte, bekam still Seriennummer null, Einbau heute und
        // Anfangsstand 0 (Review API-18). Jetzt als Alias der Einzelfelder.
        if (isset($input['device']) && is_array($input['device'])) {
            $input += array_filter([
                'device_serial'   => $input['device']['serial'] ?? null,
                'installed_on'    => $input['device']['installed_on'] ?? null,
                'initial_counter' => $input['device']['initial_counter'] ?? null,
                'digits'          => $input['device']['digits'] ?? null,
            ], fn($v) => $v !== null);
        }
        // v3.13.0 — Gerätenummer (auch als device.serial): Text bis TextLimits::NUMBER wie Vertrags- und Kundennummer;
        // bisher ging jede Länge durch, als Liste auch jede Form
        Input::assertTexts($input, ['device_serial']);
        self::assertSerialLength($input['device_serial'] ?? null, 'device_serial');

        // Devices: entweder explizit als komplettes Array übergeben,
        // oder aus den convenience-Feldern abgeleitet.
        if (isset($input['devices']) && is_array($input['devices']) && count($input['devices']) > 0) {
            // v3.4.0 (N1020) — Kennungen, die der Client wählt, nur aus einem
            // sicheren Zeichensatz (sie landen in CSV, Selektoren und Vorlagen)
            foreach ($input['devices'] as $d) {
                if (is_array($d) && isset($d['id']) && !preg_match(self::ID, (string)$d['id'])) {
                    throw new LocalizedException('errors.meter.idInvalid', ['id' => mb_substr((string)$d['id'], 0, 40)], 'unsafe device id');
                }
            }
            $devices = array_map(fn($d) => [
                'id'              => (string)($d['id'] ?? 'd_' . bin2hex(random_bytes(4))),
                'serial'          => $d['serial'] ?? null,
                'installed_on'    => (string)($d['installed_on'] ?? date('Y-m-d')),
                // v3.13.0 — Stände der Geräte nach der Regel der Ablesung (bisher `(float)`: „abc“ wurde 0, 10³⁰⁰ ging durch)
                'initial_counter' => $this->parseCounter(($d['initial_counter'] ?? '') === '' ? 0.0 : $d['initial_counter'], 'devices.initial_counter'),
                'removed_on'      => $d['removed_on'] ?? null,
                'final_counter'   => isset($d['final_counter']) && $d['final_counter'] !== '' ? $this->parseCounter($d['final_counter'], 'devices.final_counter') : null,
                'reason'          => $d['reason'] ?? null,
            ] + $this->digitsField($d['digits'] ?? null), $input['devices']);
        } else {
            $installedOn = (string)($input['installed_on'] ?? '');
            if ($installedOn === '') $installedOn = date('Y-m-d');
            $this->assertDate($installedOn);
            $devices = [[
                'id'              => 'd_' . bin2hex(random_bytes(4)),
                'serial'          => $input['device_serial'] ?? null,
                'installed_on'    => $installedOn,
                // Leer heißt hier 0: Der Anfangsstand zählt nur für die
                // Tausch-Überbrückung; den Verbrauch rechnet die erste Ablesung.
                'initial_counter' => $this->parseCounter(($input['initial_counter'] ?? '') === '' ? 0.0 : $input['initial_counter'], 'initial_counter'),
                'removed_on'      => null,
                'final_counter'   => null,
                'reason'          => null,
            ] + $this->digitsField($input['digits'] ?? null)];
        }

        $meter = [
            'id'         => 'm_' . $utility . '_' . bin2hex(random_bytes(4)),
            'name'       => (string)($input['name'] ?? ''),
            'icon'       => (string)($input['icon'] ?? $u['icon']),
            'created_at' => date('Y-m-d'),
            'active'     => true,
            'notes'      => (string)($input['notes'] ?? ''),
            // v1.2.0 — F1006 Meter-Topologie (Default: keine Beziehung)
            'parent_meter_id' => null,
            'meter_group_id'  => null,
            // v1.3.0 — F1009 HA-Alias (Default: keiner)
            'external_id'     => null,
            // v1.4.0 — F1011 Analyse-Zäsur (Default: keine; leeres Array
            // bedeutet „rechne über die volle Historie", also wie vor v2.4.0)
            'baseline_events' => [],
            'devices'    => $devices,
        ];

        // v1.2.0 — F1006: Topologie-Beziehungen optional schon beim Anlegen
        // setzen. Validierung über den gemeinsamen Pfad (Zyklen, Ketten,
        // Existenz). Bezieht den noch nicht gespeicherten Meter mit ein.
        $existing = $this->list($utility);
        $candidatePool = array_merge($existing, [$meter]);
        if (array_key_exists('parent_meter_id', $input)) {
            $meter['parent_meter_id'] = $this->normalizeRef($input['parent_meter_id']);
        }
        if (array_key_exists('meter_group_id', $input)) {
            $meter['meter_group_id'] = $this->normalizeRef($input['meter_group_id']);
        }
        // v1.3.0 — F1009: external_id (HA-Alias) optional schon beim Anlegen.
        if (array_key_exists('external_id', $input)) {
            $meter['external_id'] = $this->normalizeExternalId($input['external_id'], $utility, $meter['id']);
        }
        // v1.4.0 — F1011: Zäsuren optional schon beim Anlegen.
        if (array_key_exists('baseline_events', $input)) {
            $meter['baseline_events'] = $this->normalizeBaselineEvents($input['baseline_events']);
        }
        $this->assertTopologyValid($utility, $meter, $candidatePool);

        // v1.3.0 — Tank-/Lager-Felder bei Delivery-Utilities (Heizöl/Pellets).
        // Pflicht: capacity > 0 und initial_stock ≥ 0 — ohne diese werden
        // Bestand und Tank-Warnung sinnlos. capacity_unit wird per Default
        // aus der Utility-Definition übernommen.
        if ($isDelivery) {
            if (!isset($input['capacity']) || (is_numeric($input['capacity']) && (float)$input['capacity'] <= 0)) {
                throw new \InvalidArgumentException(
                    $this->i18n->t('errors.meter.capacityRequired', ['label' => $u['label']])
                );
            }
            if (!isset($input['initial_stock']) || (is_numeric($input['initial_stock']) && (float)$input['initial_stock'] < 0)) {
                throw new \InvalidArgumentException(
                    $this->i18n->t('errors.meter.initialStockRequired', ['label' => $u['label']])
                );
            }
            // v3.13.0 — Typ und Obergrenze nach der gemeinsamen Regel (bisher `(float)`: „abc“ wurde 0, 10³⁰⁰ ging durch)
            $meter['capacity']      = self::tankNumber($input, 'capacity');
            $meter['capacity_unit'] = (string)($input['capacity_unit'] ?? $u['volume_unit'] ?? '');
            $meter['initial_stock'] = self::tankNumber($input, 'initial_stock');
            $this->assertStockFits($utility, $meter);   // v3.14.0 — nicht mehr im Tank, als hineinpasst
            // v2.10.0 — Tankbuch: Peilstände und Preis des Anfangsbestands
            if (array_key_exists('tank_levels', $input)) {
                $meter['tank_levels'] = $this->normalizeTankLevels($input['tank_levels'], $meter['capacity']);
            }
            $price = $this->normalizeInitialPrice($input['initial_stock_price_ct'] ?? null);
            if ($price !== null) $meter['initial_stock_price_ct'] = $price;
        }

        // v2.10.0 (CALC-07) — Wärmepumpen-Stromzähler
        if ($utility === 'strom' && self::flag($input['heat_source'] ?? false, 'heat_source')) {
            $meter['heat_source'] = true;
        }
        // v3.1.0 (H3, B9) — Rolle des Zählers (strom: heat_pump ⇔ heat_source)
        $this->applyRole($utility, $meter, $input);
        $this->applyStaleAlert($utility, $meter, $input);   // v3.15.0 (B-13) — nach der Rolle: ihre Vorgabe zählt
        // v3.1.0 (H5, MKT-24) — Marktlokation und Messlokation für den Lieferantenwechsel
        $this->applyLocationIds($meter, $input);
        $this->applyObis($meter, $input);   // v3.9.0 (F1032) — Zählwerk (OBIS-Kennzahl)
        $this->applyMeteringFields($utility, $meter, $input);   // v3.11.0 (F1035) — Messstellenbetrieb
        // v3.1.0 (H7) — PV-Anlage und Wärmepumpe
        $this->applyEnergyFields($utility, $meter, $input);
        $this->applyHeatLimit($utility, $meter, $input);   // v3.9.0 (#38) — auch beim Anlegen
        // v3.7.0 — zuständige Person (Ablesung, Eichfrist, Termine am Zähler)
        $this->applyAssignee($meter, $input);
        // v3.1.0 (H3, B2) — Erfassungsart: Zählerstände (Standard) oder Verbrauch je Zeitraum
        if (array_key_exists('capture', $input)) {
            $capture = $this->normalizeCapture($utility, $input['capture']);
            if ($capture === 'period') $meter['capture'] = 'period';
        }

        if ($meter['name'] === '') {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.nameEmpty'));
        }

        $all = $this->stored($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist
        $all[] = $meter;
        $this->store->write("$utility/meters.json", $all);
        return $meter;
    }

    public function update(string $utility, string $meterId, array $input): array
    {
        $all = $this->stored($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist (Altwerte anderer Zähler bleiben)
        $found = false;
        $isDelivery = Utilities::isDelivery($utility);
        Input::assertTexts($input, self::TEXT_FIELDS);   // v3.12.0
        // v3.12.0 — „aktiv“ als Wahrheitswert (Support\Input::bool); bisher war „nein“ aktiv
        if (array_key_exists('active', $input)) {
            $input['active'] = Input::bool($input['active']) ?? throw new LocalizedException('errors.common.boolExpected', ['field' => 'active'], 'meter active: bool expected');
        }
        foreach ($all as &$m) {
            if (($m['id'] ?? null) !== $meterId) continue;
            $found = true;
            TextLimits::assert($input, 'meters', $m);   // v3.13.0 (Paket F) — nur Mitgeschicktes; Bestand bleibt
            foreach (['name', 'icon', 'notes', 'active'] as $f) {
                if (array_key_exists($f, $input)) {
                    $m[$f] = $f === 'active' ? $input[$f] : (string)$input[$f];
                }
            }
            // v2.10.0 (CALC-07) — Stromzähler einer Wärmepumpe: zählt in der
            // Effizienzkennzahl mit (BenchmarkService)
            if ($utility === 'strom' && array_key_exists('heat_source', $input)) {
                if (self::flag($input['heat_source'], 'heat_source')) $m['heat_source'] = true;
                else unset($m['heat_source']);
            }
            // v3.1.0 (H3, B9) — Rolle; (B2) Erfassungsart, gesperrt solange
            // Daten der anderen Art da sind
            $this->applyRole($utility, $m, $input);
            $this->applyStaleAlert($utility, $m, $input);   // v3.15.0 (B-13) — nach der Rolle
            $this->applyLocationIds($m, $input);
            $this->applyObis($m, $input);   // v3.9.0 (F1032)
            $this->applyMeteringFields($utility, $m, $input);   // v3.11.0 (F1035)
            $this->applyEnergyFields($utility, $m, $input);
            $this->applyHeatLimit($utility, $m, $input);   // v3.7.0 (wirklichkeit-2)
            $this->applyAssignee($m, $input);   // v3.7.0
            if (array_key_exists('capture', $input)) {
                $capture = $this->normalizeCapture($utility, $input['capture']);
                $current = (string)($m['capture'] ?? 'counter');
                if ($capture !== $current) {
                    $other = $current === 'period' ? "$utility/periods.json" : "$utility/readings.json";
                    $rows = $this->store->read($other, []);
                    foreach (is_array($rows) ? $rows : [] as $r) {
                        if (is_array($r) && ($r['meter_id'] ?? null) === $meterId) {
                            throw new LocalizedException('errors.meter.captureLocked', [], 'capture change with data');
                        }
                    }
                    if ($capture === 'period') $m['capture'] = 'period';
                    else unset($m['capture']);
                }
            }
            // v1.2.0 — F1006: Topologie-Beziehungen änderbar
            if (array_key_exists('parent_meter_id', $input)) {
                $m['parent_meter_id'] = $this->normalizeRef($input['parent_meter_id']);
            }
            if (array_key_exists('meter_group_id', $input)) {
                $m['meter_group_id'] = $this->normalizeRef($input['meter_group_id']);
            }
            // v1.3.0 — F1009: external_id (HA-Alias) änderbar; Eindeutigkeit
            // pro Utility wird in normalizeExternalId geprüft (eigene id wird
            // dabei ausgenommen).
            if (array_key_exists('external_id', $input)) {
                $m['external_id'] = $this->normalizeExternalId($input['external_id'], $utility, $meterId);
            }
            // v1.4.0 — F1011: Zäsuren änderbar (anlegen, bearbeiten, löschen —
            // die Liste wird immer als Ganzes geschrieben).
            if (array_key_exists('baseline_events', $input)) {
                $m['baseline_events'] = $this->normalizeBaselineEvents($input['baseline_events']);
            }
            // v2.6.0 — Stellenzahl des Zählwerks am eingebauten Gerät (für
            // die Überlauf-Erkennung der Verbrauchsrechnung). Leer entfernt sie.
            if (array_key_exists('digits', $input) && !$isDelivery) {
                foreach ($m['devices'] as &$dev) {
                    if (!empty($dev['removed_on'])) continue;
                    unset($dev['digits']);
                    $dev += $this->digitsField($input['digits']);
                }
                unset($dev);
            }
            // v1.3.0 — Tank-Felder updatebar (nur bei Delivery-Utilities)
            if ($isDelivery) {
                $tankBefore = [$m['capacity'] ?? null, $m['initial_stock'] ?? null];   // v3.14.0 — für assertStockFits
                // v3.13.0 — beim Ändern dieselben Regeln wie beim Anlegen: Größe über 0, Bestand ab 0, beide eine Zahl
                // bis FieldRules::TANK_MAX (bisher `(float)` ohne Prüfung: −1, „abc“ als 0 und 10³⁰⁰ gespeichert)
                if (array_key_exists('capacity', $input)) {
                    $m['capacity'] = self::tankNumber($input, 'capacity');
                    if ($m['capacity'] <= 0) {
                        throw new \InvalidArgumentException($this->i18n->t('errors.meter.capacityRequired', ['label' => Utilities::get($utility)['label']]));
                    }
                }
                if (array_key_exists('capacity_unit', $input)) {
                    $m['capacity_unit'] = (string)$input['capacity_unit'];
                }
                if (array_key_exists('initial_stock', $input)) {
                    $m['initial_stock'] = self::tankNumber($input, 'initial_stock');
                }
                // v3.14.0 — Größe oder Bestand geändert: das Paar danach (auch wenn nur die Größe sinkt); ein älterer Tank
                // über seiner Größe ändert andere Felder weiter ohne Prüfung, auch wenn der Dialog beide unverändert mitschickt
                if ((float)($m['capacity'] ?? 0) !== (float)($tankBefore[0] ?? 0) || (float)($m['initial_stock'] ?? 0) !== (float)($tankBefore[1] ?? 0)) {
                    $this->assertStockFits($utility, $m);
                }
                // v2.10.0 — Tankbuch: Peilstände (immer die ganze Liste) und
                // Preis des Anfangsbestands (leer entfernt ihn)
                if (array_key_exists('tank_levels', $input)) {
                    $m['tank_levels'] = $this->normalizeTankLevels($input['tank_levels'], (float)($m['capacity'] ?? 0));
                }
                if (array_key_exists('initial_stock_price_ct', $input)) {
                    $price = $this->normalizeInitialPrice($input['initial_stock_price_ct']);
                    if ($price === null) unset($m['initial_stock_price_ct']);
                    else $m['initial_stock_price_ct'] = $price;
                }
            }
        }
        unset($m);
        if (!$found) throw new NotFoundException($this->i18n->t('errors.meter.notFound'));
        // v1.2.0 — F1006: Topologie nach der Änderung validieren (Zyklen,
        // mehrstufige Ketten, Existenz von Eltern/Gruppe).
        if (array_key_exists('parent_meter_id', $input) || array_key_exists('meter_group_id', $input)) {
            $updated = null;
            foreach ($all as $m) {
                if (($m['id'] ?? null) === $meterId) { $updated = $m; break; }
            }
            if ($updated !== null) {
                $this->assertTopologyValid($utility, $updated, $all);
            }
        }
        $this->store->write("$utility/meters.json", $all);
        return $this->get($utility, $meterId);
    }

    public function delete(string $utility, string $meterId): void
    {
        // v3.12.0 — unbekannter Zähler: 404 wie bei GET und PATCH (bisher 200 `deleted: true`,
        // und meters.json wurde trotzdem neu geschrieben)
        // v3.13.0 (K2d) — gesucht in der Datei: Auch ein Zähler, den die Rechnung auslässt, lässt sich löschen
        if (!in_array($meterId, array_column($this->stored($utility), 'id'), true)) throw new NotFoundException($this->i18n->t('errors.meter.notFound'));
        $readings = $this->store->read("$utility/readings.json", []);
        foreach ($readings as $r) {
            if (($r['meter_id'] ?? null) === $meterId) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.hasReadings'));
            }
        }
        // v1.3.0 — auch Lieferungen blocken die Tank-Löschung
        $deliveries = $this->store->read("$utility/deliveries.json", []);
        foreach ($deliveries as $d) {
            if (($d['meter_id'] ?? null) === $meterId) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.hasDeliveries'));
            }
        }
        $contracts = $this->store->read("$utility/contracts.json", []);
        foreach ($contracts as $c) {
            if (($c['meter_id'] ?? null) === $meterId) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.hasContracts'));
            }
        }
        // v3.1.0 (H3, H5) — Verbrauch je Zeitraum und Versorgerrechnungen hängen am Zähler
        foreach (['periods' => 'errors.meter.hasPeriods', 'bills' => 'errors.meter.hasBills'] as $pot => $key) {
            foreach ((array)$this->store->read("$utility/$pot.json", []) as $x) {
                if (is_array($x) && ($x['meter_id'] ?? null) === $meterId) throw new \InvalidArgumentException($this->i18n->t($key));
            }
        }
        // v1.2.0 — F1006: ein Elternzähler mit Subzählern kann nicht gelöscht
        // werden, ohne die Kinder zu verwaisen. Erst Subzähler auflösen.
        foreach ($this->stored($utility) as $m) {
            if (($m['parent_meter_id'] ?? null) === $meterId) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.isParent'));
            }
        }
        // v3.14.0 — Verweise anderer Datensätze auf diesen Zähler gehen mit (references()), in einem Stapel mit dem Zähler
        $this->store->batch(function () use ($utility, $meterId): void {
            $this->dropReferences($utility, $meterId);
            $all = array_values(array_filter($this->stored($utility), fn($m) => ($m['id'] ?? null) !== $meterId));
            $this->store->write("$utility/meters.json", $all);
        });
    }

    /**
     * v3.14.0 — was außerhalb seiner eigenen Daten auf einen Zähler verweist, mit der Folge, wenn er geht. Eine Liste für
     * die Abfrage vor dem Löschen (HouseholdService::dependents, der Dialog nennt jede Stelle) und für das Löschen selbst
     * (dropReferences(), beide Wege: mit und ohne Daten). Bis dahin blieben diese Verweise stehen und zeigten ins Leere;
     * die Rechnung überging sie still.
     *
     *   | kind        | wo                                                   | Folge                                              |
     *   |-------------|------------------------------------------------------|----------------------------------------------------|
     *   | `deduction` | Wasservertrag eines anderen Zählers, Abzugszähler    | Schmutzwasser ohne diesen Abzug; war er der letzte, nach der Trinkwassermenge (`last`) |
     *   | `separate`  | Wasservertrag, eigener Abwasserzähler                | Schmutzwasser nach der Trinkwassermenge            |
     *   | `group`     | Gruppe des Zählers                                   | die Gruppe zählt ohne ihn (`last`: keiner bleibt)  |
     *   | `heat_pump` | Wärmemengenzähler, Stromzähler der Wärmepumpe        | Arbeitszahl ohne diesen Stromzähler                |
     *   | `cascade`   | Einspeisung, Zähler hinter ihr (Kaskade)             | Einspeisung ohne Kaskade                           |
     *   | `tenancy`   | Mietverhältnis, Zähler einer Rolle                   | das Mietverhältnis rechnet ohne ihn                |
     *
     * Unterzähler sperren das Löschen weiter (errors.meter.isParent), Termine am Zähler bleiben (wie bisher).
     *
     * @return list<array<string,mixed>>
     */
    public function references(string $utility, string $meterId): array
    {
        $out = [];
        $txt = [self::class, 'refText'];
        $ids = [self::class, 'refIds'];
        $nameOf = function (string $u, string $id) use ($txt): string {
            foreach ($this->stored($u) as $m) if (is_array($m) && ($m['id'] ?? null) === $id) return $txt($m['name'] ?? null) ?: $id;
            return $id;
        };
        foreach ((array)$this->store->read("$utility/contracts.json", []) as $c) {
            if (!is_array($c) || !is_array($c['schmutzwasser'] ?? null)) continue;
            $sw = $c['schmutzwasser'];
            $ref = ['utility' => $utility, 'meter_id' => $txt($c['meter_id'] ?? null),
                'meter' => $nameOf($utility, $txt($c['meter_id'] ?? null)), 'contract_id' => $txt($c['id'] ?? null),
                'contract' => $txt($c['provider'] ?? null) ?: ($txt($c['tariff_name'] ?? null) ?: $txt($c['id'] ?? null))];
            $deduct = $ids($sw['abzug_meter_ids'] ?? []);
            if (($sw['basis'] ?? null) === 'trinkwasser_minus_abzug' && in_array($meterId, $deduct, true)) {
                $out[] = ['kind' => 'deduction'] + $ref + ['last' => array_diff($deduct, [$meterId]) === []];
            }
            if (($sw['basis'] ?? null) === 'separater_zaehler' && $txt($sw['separater_zaehler_meter_id'] ?? null) === $meterId) {
                $out[] = ['kind' => 'separate'] + $ref;
            }
        }
        $own = null;
        foreach ($this->stored($utility) as $m) if (is_array($m) && ($m['id'] ?? null) === $meterId) $own = $m;
        $gid = is_array($own) ? $txt($own['meter_group_id'] ?? null) : '';
        if ($gid !== '') {
            $name = $gid;
            foreach ($this->storedGroups($utility) as $g) if (is_array($g) && ($g['id'] ?? null) === $gid) $name = $txt($g['name'] ?? null) ?: $gid;
            $others = array_filter($this->stored($utility), fn($m): bool => is_array($m) && ($m['meter_group_id'] ?? null) === $gid && ($m['id'] ?? null) !== $meterId);
            $out[] = ['kind' => 'group', 'utility' => $utility, 'group_id' => $gid, 'group' => $name, 'last' => $others === []];
        }
        if ($utility === 'strom') {
            foreach (['waerme' => 'heat_pump', 'pv_einspeisung' => 'cascade'] as $u => $kind) {
                if (!Utilities::exists($u)) continue;
                foreach ($this->stored($u) as $m) {
                    if (!is_array($m)) continue;
                    $hit = $kind === 'heat_pump' ? in_array($meterId, $ids($m['heat_pump_meter_ids'] ?? []), true)
                        : $txt($m['cascade_meter_id'] ?? null) === $meterId;
                    if ($hit) $out[] = ['kind' => $kind, 'utility' => $u, 'meter_id' => $txt($m['id'] ?? null), 'meter' => $txt($m['name'] ?? null) ?: $txt($m['id'] ?? null)];
                }
            }
        }
        foreach ((array)$this->store->read('tenancies.json', []) as $t) {
            if (!is_array($t) || !is_array($t['meter_ids'] ?? null)) continue;
            foreach ($t['meter_ids'] as $role => $list) {
                if ((TenancyService::METER_ROLES[$role] ?? null) !== $utility || !in_array($meterId, $ids($list), true)) continue;
                $out[] = ['kind' => 'tenancy', 'tenancy_id' => $txt($t['id'] ?? null), 'tenancy' => $txt($t['label'] ?? null) ?: $txt($t['id'] ?? null), 'role' => (string)$role];
            }
        }
        return $out;
    }

    /** Text eines Felds für references(); ein Altwert, der kein Text ist (Liste, Objekt), gilt als leer. */
    private static function refText(mixed $v): string
    {
        return is_string($v) || is_int($v) || is_float($v) ? (string)$v : '';
    }

    /** @return list<string> Kennungen einer Liste (oder eines einzelnen Werts), ohne Altwerte, die kein Text sind */
    private static function refIds(mixed $v): array
    {
        return array_values(array_filter(array_map([self::class, 'refText'], is_array($v) ? $v : [$v]), fn(string $s): bool => $s !== ''));
    }

    /**
     * v3.14.0 — die Verweise aus references() entfernen, bevor der Zähler geht (nichts bleibt verwaist): Abzugszähler
     * aus dem Wasservertrag (war er der letzte, rechnet Schmutzwasser nach der Trinkwassermenge, `basis: trinkwasser`;
     * ein Abzug ohne Zähler wäre beim nächsten Speichern ungültig), ein eigener Abwasserzähler ebenso, der Stromzähler
     * aus der Wärmepumpe eines Wärmemengenzählers, die Kaskade einer Einspeisung, der Zähler aus dem Mietverhältnis. Die
     * Gruppe hält ihre Mitglieder am Zähler selbst (`meter_group_id`), sie verliert ihn mit ihm.
     */
    private function dropReferences(string $utility, string $meterId): void
    {
        $contracts = (array)$this->store->read("$utility/contracts.json", []);
        $changed = false;
        foreach ($contracts as $i => $c) {
            if (!is_array($c) || !is_array($c['schmutzwasser'] ?? null)) continue;
            $sw = $c['schmutzwasser'];
            $deduct = self::refIds($sw['abzug_meter_ids'] ?? []);
            if (in_array($meterId, $deduct, true)) {
                $sw['abzug_meter_ids'] = array_values(array_diff($deduct, [$meterId]));
                if ($sw['abzug_meter_ids'] === [] && ($sw['basis'] ?? null) === 'trinkwasser_minus_abzug') $sw['basis'] = 'trinkwasser';
            }
            if (self::refText($sw['separater_zaehler_meter_id'] ?? null) === $meterId) {
                $sw['separater_zaehler_meter_id'] = null;
                if (($sw['basis'] ?? null) === 'separater_zaehler') $sw['basis'] = 'trinkwasser';
            }
            if ($sw !== $c['schmutzwasser']) {
                $contracts[$i]['schmutzwasser'] = $sw;
                $changed = true;
            }
        }
        if ($changed) $this->store->write("$utility/contracts.json", array_values($contracts));
        if ($utility === 'strom') {
            foreach (['waerme', 'pv_einspeisung'] as $u) {
                if (!Utilities::exists($u)) continue;
                $meters = $this->stored($u);
                $changed = false;
                foreach ($meters as $i => $m) {
                    if (!is_array($m)) continue;
                    $ids = self::refIds($m['heat_pump_meter_ids'] ?? []);
                    if (in_array($meterId, $ids, true)) {
                        $rest = array_values(array_diff($ids, [$meterId]));
                        if ($rest === []) unset($meters[$i]['heat_pump_meter_ids']); else $meters[$i]['heat_pump_meter_ids'] = $rest;
                        $changed = true;
                    }
                    if (self::refText($m['cascade_meter_id'] ?? null) === $meterId) {
                        unset($meters[$i]['cascade_meter_id']);
                        $changed = true;
                    }
                }
                if ($changed) $this->store->write("$u/meters.json", array_values($meters));
            }
        }
        $tenancies = $this->store->read('tenancies.json', []);
        if (is_array($tenancies) && $tenancies !== []) {
            $changed = false;
            foreach ($tenancies as $i => $t) {
                if (!is_array($t) || !is_array($t['meter_ids'] ?? null)) continue;
                foreach ($t['meter_ids'] as $role => $ids) {
                    $list = self::refIds($ids);
                    if ((TenancyService::METER_ROLES[$role] ?? null) !== $utility || !in_array($meterId, $list, true)) continue;
                    $tenancies[$i]['meter_ids'][$role] = array_values(array_diff($list, [$meterId]));
                    $changed = true;
                }
            }
            if ($changed) $this->store->write('tenancies.json', array_values($tenancies));
        }
    }

    /**
     * Replace the current (open) device of a meter with a new device.
     * Implements F2 (Zählertausch).
     *
     * Closes the previous device with final_counter & removed_on,
     * opens a new device with initial_counter & installed_on.
     *
     * @param array{date:string, old_final_counter:float, new_initial_counter:float, serial?:?string, reason?:?string} $input
     */
    public function replaceDevice(string $utility, string $meterId, array $input): array
    {
        // v2.6.0 — die in docs/API.md bis v2.5.3 beschriebenen Namen
        // (removed_on, final_counter, new_device{…}) als Aliase; bisher
        // endeten sie in „old_final_counter fehlt" (Review API-18).
        $new = is_array($input['new_device'] ?? null) ? $input['new_device'] : [];
        Input::assertTexts($input, ['date', 'removed_on', 'serial', 'reason']);   // v3.12.0
        Input::assertTexts($new, ['installed_on', 'serial']);
        $input += array_filter([
            'date'                => $input['removed_on'] ?? ($new['installed_on'] ?? null),
            'old_final_counter'   => $input['final_counter'] ?? null,
            'new_initial_counter' => $new['initial_counter'] ?? null,
            'serial'              => $new['serial'] ?? null,
            'digits'              => $new['digits'] ?? null,
        ], fn($v) => $v !== null);
        self::assertSerialLength($input['serial'] ?? null, 'serial');   // v3.13.0 — Gerätenummer bis TextLimits::NUMBER

        $all = $this->stored($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist
        $found = false;
        $changed = null;
        foreach ($all as &$m) {
            if (($m['id'] ?? null) !== $meterId) continue;
            $found = true;
            $devices = $m['devices'] ?? [];
            // Find the currently-open device
            $openIdx = null;
            foreach ($devices as $i => $d) {
                if (empty($d['removed_on'])) { $openIdx = $i; break; }
            }
            if ($openIdx === null) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.noOpenDevice'));
            }
            $date = (string)($input['date'] ?? '');
            if ($date === '') $date = date('Y-m-d');
            // v2.5.3 — kalendergültig und nicht vor dem Einbau des offenen
            // Geräts. Ein beliebiger String landete bisher als removed_on/
            // installed_on in der Gerätekette und von dort ungefiltert im DOM.
            $this->assertDate($date);
            $openSince = (string)($devices[$openIdx]['installed_on'] ?? '');
            if ($openSince !== '' && $date < $openSince) {
                // Beim ERSTEN Gerät ist das Einbaudatum oft nur der Tag, an dem
                // der Zähler im Energietracker angelegt wurde (Standardzähler
                // beim Erststart). Dann das Einbaudatum vorverlegen. Ein
                // späteres Gerät beginnt an einem echten Tauschtag — ein Tausch
                // davor ist ein Eingabefehler.
                if ($this->isFirstDevice($devices, $openIdx)) {
                    $devices[$openIdx]['installed_on'] = $date;
                } else {
                    throw new \InvalidArgumentException(
                        $this->i18n->t('errors.meter.swapBeforeInstall', ['date' => $date, 'installed' => $openSince])
                    );
                }
            }

            // v1.6.1 — Issue #13: alter Endstand muss explizit
            // angegeben werden. Vorher wurde stillschweigend 0 gesetzt,
            // wenn das Feld fehlte — das führte zu unrealistischen
            // Bridging-Ausschlägen im Monat des Tauschs.
            if (!isset($input['old_final_counter']) || $input['old_final_counter'] === '') {
                throw new \InvalidArgumentException(
                    $this->i18n->t('errors.meter.oldFinalRequired')
                );
            }
            $oldFinal = $this->parseCounter($input['old_final_counter'], 'old_final_counter');
            $newInit  = isset($input['new_initial_counter']) && $input['new_initial_counter'] !== ''
                        ? $this->parseCounter($input['new_initial_counter'], 'new_initial_counter')
                        : 0.0;

            $devices[$openIdx]['removed_on']    = $date;
            $devices[$openIdx]['final_counter'] = $oldFinal;
            $devices[$openIdx]['reason']        = $input['reason'] ?? null;

            // v2.6.0 — Stellenzahl: angegeben, sonst die des alten Geräts
            $newDigits = array_key_exists('digits', $input) ? $input['digits'] : ($devices[$openIdx]['digits'] ?? null);
            $devices[] = [
                'id'              => 'd_' . bin2hex(random_bytes(4)),
                'serial'          => $input['serial'] ?? null,
                'installed_on'    => $date,
                'initial_counter' => $newInit,
                'removed_on'      => null,
                'final_counter'   => null,
                'reason'          => null,
            ] + $this->digitsField($newDigits);
            $m['devices'] = $devices;
            $changed = $m;
        }
        unset($m);
        if (!$found) throw new NotFoundException($this->i18n->t('errors.meter.notFound'));
        // v3.15.0 (#111) — Zähler und Ablesungen in einem Stapel: Ablesungen ab dem Tauschtag, die schon vor dem Tausch
        // erfasst waren, gehören jetzt dem neuen Gerät (deviceFor). Bis v3.14 behielten sie das alte; die Rechnung
        // verglich dann den Anfangsstand des neuen Zählers mit dem letzten des alten (Warnung `decrease`), und der Rest
        // des alten Zählers fehlte.
        return $this->store->batch(function () use ($utility, $meterId, $all, $changed): ?array {
            $this->store->write("$utility/meters.json", $all);
            $this->realignReadings($utility, $changed);
            return $this->get($utility, $meterId);
        });
    }

    /**
     * Resolve which device was active on a given date for a given meter.
     * Returns null if no device covers the date.
     */
    /**
     * v2.5.3 — Verlegt den Einbau des ERSTEN Geräts eines Zählers auf `$date`
     * vor, wenn `$date` davor liegt.
     *
     * Beim Erststart legt der Energietracker Standardzähler an, deren Gerät
     * „heute" eingebaut ist. Jede ältere Ablesung — auch aus dem CSV-Import —
     * scheiterte deshalb mit „kein Gerät aktiv": Wer mit seiner Historie
     * einstieg, kam nicht hinein. Das erste Gerät hat keinen Vorgänger, sein
     * Einbaudatum ist bestenfalls „spätestens seit"; eine ältere Ablesung
     * beweist, dass es früher schon da war. Spätere Geräte beginnen an einem
     * echten Tauschtag und bleiben unberührt.
     *
     * v3.14.0 (O1) — Den Erststart ohne Zähler gibt es seitdem; dieselbe Lage haben die Zähler der Einrichtung
     * (`POST /api/household/setup`) und die von ensureDefault(): Ihr Gerät ist „heute“ eingebaut.
     *
     * @return array|null das angepasste erste Gerät, oder null, wenn nichts zu tun war
     */
    public function backdateFirstDevice(string $utility, string $meterId, string $date): ?array
    {
        // v3.12.0 — nie vor den Eingabebereich: Eine Ablesung im Jahr 0001 verlegte den Einbau dauerhaft
        if (!Dates::isInputDate($date)) return null;
        $all = $this->stored($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist
        foreach ($all as &$m) {
            if (($m['id'] ?? null) !== $meterId) continue;
            $devices = $m['devices'] ?? [];
            if ($devices === []) return null;
            $firstIdx = null;
            foreach ($devices as $i => $d) {
                if ($this->isFirstDevice($devices, $i)) { $firstIdx = $i; break; }
            }
            if ($firstIdx === null) return null;
            $since = (string)($devices[$firstIdx]['installed_on'] ?? '');
            if ($since !== '' && $date >= $since) return null;
            $devices[$firstIdx]['installed_on'] = $date;
            $m['devices'] = $devices;
            $changed = $m;
            unset($m);
            // v3.15.0 (#111) — jede Änderung an der Gerätekette ordnet die Ablesungen des Zählers neu zu (deviceFor)
            $this->store->batch(function () use ($utility, $all, $changed): void {
                $this->store->write("$utility/meters.json", $all);
                $this->realignReadings($utility, $changed);
            });
            return $devices[$firstIdx];
        }
        unset($m);
        return null;
    }

    /**
     * v3.7.0 (Haushalt aus Dokumenten) — die Nummer eines Geräts nachtragen,
     * solange es keine hat (der Standardzähler des Erststarts). Eine andere
     * vorhandene Nummer bleibt: Das wäre ein Gerätewechsel (replaceDevice).
     */
    public function setDeviceSerial(string $utility, string $meterId, string $deviceId, string $serial): array
    {
        $serial = trim($serial);
        if ($serial === '' || mb_strlen($serial) > TextLimits::NUMBER) {
            throw new LocalizedException('errors.meter.valueInvalid', ['field' => 'serial', 'value' => mb_substr($serial, 0, 40)], 'serial');
        }
        $all = $this->stored($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist
        foreach ($all as $mi => $m) {
            if (($m['id'] ?? null) !== $meterId) continue;
            foreach ($m['devices'] ?? [] as $di => $d) {
                if (($d['id'] ?? null) !== $deviceId) continue;
                $cur = trim((string)($d['serial'] ?? ''));
                if ($cur === $serial) return $m;
                if ($cur !== '') throw new LocalizedException('errors.meter.serialSet', ['serial' => $cur], 'serial set');
                $all[$mi]['devices'][$di]['serial'] = $serial;
                $this->store->write("$utility/meters.json", $all);
                return $all[$mi];
            }
        }
        throw new NotFoundException($this->i18n->t('errors.meter.notFound'));
    }

    /** Hat das Gerät keinen Vorgänger in der Kette (frühester Einbau)? */
    private function isFirstDevice(array $devices, int $idx): bool
    {
        $since = (string)($devices[$idx]['installed_on'] ?? '');
        foreach ($devices as $i => $d) {
            if ($i === $idx) continue;
            if ((string)($d['installed_on'] ?? '') < $since) return false;
            // gleicher Einbautag: das frühere im Array gilt als erstes
            if ((string)($d['installed_on'] ?? '') === $since && $i < $idx) return false;
        }
        return true;
    }

    /** Das Gerät, das an einem Tag eingebaut ist (nur nach dem Datum, s. deviceFor); null, wenn keines den Tag abdeckt. */
    public function deviceOnDate(array $meter, string $date): ?array
    {
        return self::deviceFor($meter, $date);
    }

    /**
     * v3.15.0 (#111, L-Z111) — Das Gerät eines Stands: die EINE Stelle der Zuordnung für alle Wege (Erfassen, Ändern,
     * CSV- und Haushaltsimport, Ingest, Zählertausch, Einspielen einer Sicherung, Reparatur beim Start, Rückfall der
     * Rechnung für Stände ohne Gerät).
     *
     * Nach dem Datum (v1.6.1, Issue #13): Am Tausch-Tag (`removed_on`) ist das alte Gerät bereits ausgebaut, der Tag
     * gehört dem neuen (`$date >= removed_on` überspringt das alte).
     *
     * Am Tauschtag gibt es aber zwei richtige Stände: den Endstand des alten und den Anfangsstand des neuen Zählers.
     * Den Endstand am Tauschtag abzulesen und einzutragen ist übliche Praxis. Mit `$counter` gehört ein Stand am
     * Tauschtag deshalb dem ALTEN Gerät, wenn er näher an dessen Endstand liegt als am Anfangsstand des neuen; sonst und
     * bei Gleichstand dem neuen wie bisher. Bis v3.14 hing auch der Endstand am neuen Gerät, und die Rechnung zählte
     * beim Überbrücken den ganzen Endstand als Verbrauch.
     *
     * L-Z111b, L-Z111d — Grenzen davor: Ein Stand über dem Endstand des alten Geräts gehört nie dem alten, einer unter
     * dem Anfangsstand des neuen nie dem neuen (ein kleiner Endstand, etwa 1,2, und 2,0 vom neuen Zähler: das neue Gerät).
     * Gerundet erfasste End- und Anfangsstände lässt ein Spielraum gelten: oben min(1 Einheit, |Endstand − Anfangsstand|
     * / 4), unten 1 Einheit (SWAP_ROUNDING). Innerhalb des Spielraums und wenn beide Grenzen greifen, entscheidet die Nähe;
     * einen Stand knapp jenseits meldet die Rechnung als „vermutlich gerundet“ (swapRoundingHints).
     *
     * @param array<string,mixed> $meter
     * @param mixed $counter Stand der Ablesung; null (oder keine Zahl): nur nach dem Datum
     * @return array<string,mixed>|null null, wenn kein Gerät den Tag abdeckt
     */
    public static function deviceFor(array $meter, string $date, mixed $counter = null): ?array
    {
        $dev = null;
        foreach ($meter['devices'] ?? [] as $d) {
            if (!is_array($d)) continue;
            if ($date < ($d['installed_on'] ?? '9999-99-99')) continue;
            if (!empty($d['removed_on']) && $date >= $d['removed_on']) continue;
            $dev = $d;
            break;
        }
        $c = FieldRules::counter($counter);
        if ($dev === null || $c === null || ($dev['installed_on'] ?? null) !== $date) return $dev;
        foreach ($meter['devices'] as $old) {
            if (!is_array($old) || ($old['removed_on'] ?? null) !== $date) continue;
            $final = FieldRules::counter($old['final_counter'] ?? null);
            if ($final === null) continue;   // ohne Endstand kein Vergleich: nach dem Datum
            $init = FieldRules::counter($dev['initial_counter'] ?? null) ?? 0.0;
            // L-Z111b/L-Z111d — Grenzen mit Rundungsspielraum: Ein Zählwerk läuft nicht über seinen Endstand, ein neues
            // beginnt nicht unter seinem Anfangsstand; gerundet erfasste End- und Anfangsstände verschieben das um wenig.
            // Oben gilt die Grenze ab mehr als min(1 Einheit, |Endstand − Anfangsstand| / 4), unten ab mehr als 1 Einheit.
            // Schließt nur eine Grenze ein Gerät aus, gilt das andere; innerhalb und wenn beide greifen: B2.
            $aboveOld = $c > $final + min(self::SWAP_ROUNDING, abs($final - $init) / 4);
            $belowNew = $c < $init - self::SWAP_ROUNDING;
            if ($aboveOld && !$belowNew) return $dev;
            if ($belowNew && !$aboveOld) return $old;
            return abs($c - $final) < abs($c - $init) ? $old : $dev;
        }
        return $dev;
    }

    /**
     * v3.15.0 (#111, L-Z111d) — Hinweise „vermutlich gerundet“: ein Stand am Tauschtag, der dem alten Gerät gehört und
     * über dessen Endstand liegt (`kind` final), oder dem neuen und unter dessen Anfangsstand (`kind` initial), jeweils
     * nur innerhalb des Rundungsspielraums wie in deviceFor (L-Z111c/L-Z111d). Liegt der Stand weiter jenseits, greifen
     * beide Grenzen und die Nähe entscheidet; „gerundet“ wäre dort falsch, einen eigenen Hinweis gibt es nicht (L-Z111b).
     * Der Stand zählt; die Warnung nennt den Stand des Tauschs (`swap_counter`), der vermutlich gerundet erfasst ist.
     *
     * @param array<array-key,mixed> $readings Ablesungen des Zählers
     * @return list<array{type:string, reading_id:mixed, date:string, counter:float, kind:string, swap_counter:float}>
     */
    public static function swapRoundingHints(array $meter, array $readings): array
    {
        $byId = [];
        $removedOn = [];
        $initOn = [];   // Anfangsstand des am Tag eingebauten Geräts, für den Spielraum oben wie in deviceFor
        foreach ($meter['devices'] ?? [] as $d) {
            if (!is_array($d)) continue;
            if (is_scalar($d['id'] ?? null)) $byId[(string)$d['id']] = $d;
            if (is_string($d['removed_on'] ?? null)) $removedOn[$d['removed_on']] = true;
            if (is_string($d['installed_on'] ?? null)) $initOn[$d['installed_on']] = FieldRules::counter($d['initial_counter'] ?? null) ?? 0.0;
        }
        $out = [];
        foreach ($readings as $r) {
            if (!is_array($r) || !is_string($r['date'] ?? null) || !isset($removedOn[$r['date']])) continue;
            $c = FieldRules::counter($r['counter'] ?? null);
            if ($c === null) continue;
            $id = is_string($r['device_id'] ?? null) ? $r['device_id'] : (self::deviceFor($meter, $r['date'], $c)['id'] ?? null);
            $dev = is_scalar($id) ? ($byId[(string)$id] ?? null) : null;
            if ($dev === null) continue;
            $final = FieldRules::counter($dev['final_counter'] ?? null);
            $init = FieldRules::counter($dev['initial_counter'] ?? null) ?? 0.0;
            // ohne Gerät, das am Tag beginnt, kein Tausch und kein Spielraum
            $up = $final !== null && isset($initOn[$r['date']]) ? min(self::SWAP_ROUNDING, abs($final - $initOn[$r['date']]) / 4) : 0.0;
            if (($dev['removed_on'] ?? null) === $r['date'] && $final !== null && $c > $final
                && $c <= $final + $up) {
                $out[] = ['type' => 'swap_rounded', 'reading_id' => $r['id'] ?? null, 'date' => $r['date'], 'counter' => $c, 'kind' => 'final', 'swap_counter' => $final];
            } elseif (($dev['installed_on'] ?? null) === $r['date'] && $c < $init
                && $c >= $init - self::SWAP_ROUNDING) {
                $out[] = ['type' => 'swap_rounded', 'reading_id' => $r['id'] ?? null, 'date' => $r['date'], 'counter' => $c, 'kind' => 'initial', 'swap_counter' => $init];
            }
        }
        return $out;
    }

    /**
     * v3.15.0 (#111) — Gehören zwei Stände (`date`, `counter`) verschiedenen Geräten (deviceFor)? Für die Rückfragen beim
     * Erfassen und im Haushaltsimport („Gerätetausch dazwischen“: dann kein Vergleich der Stände).
     *
     * @param array<string,mixed> $a
     * @param array<string,mixed> $b
     */
    public static function changesDevice(array $meter, array $a, array $b): bool
    {
        $da = self::deviceFor($meter, (string)($a['date'] ?? ''), $a['counter'] ?? null);
        $db = self::deviceFor($meter, (string)($b['date'] ?? ''), $b['counter'] ?? null);
        return ($da['id'] ?? null) !== ($db['id'] ?? null);
    }

    /**
     * v3.15.0 (#111) — Ablesungen ihrem Gerät zuordnen (deviceFor mit Tag und Stand). Geändert wird nur eine Ablesung,
     * die ein Gerät trägt, das nicht passt, und deren Tag ein Gerät abdeckt. Unberührt bleiben Ablesungen ohne Gerät
     * (die Rechnung ordnet sie selbst zu, ConsumptionService::deviceIdOnDate), Tage ohne Gerät, Ablesungen anderer
     * Zähler und Altwerte ohne lesbaren Tag. Reihenfolge und Schlüssel bleiben.
     *
     * @param list<array<string,mixed>> $meters Zähler einer Verbrauchsart (auch nur einer)
     * @param array<array-key,mixed> $readings Ablesungen der Verbrauchsart, wie gespeichert
     * @return array{0: array<array-key,mixed>, 1: int} Ablesungen und Zahl der neu zugeordneten
     */
    public static function alignReadings(array $meters, array $readings): array
    {
        $byId = [];
        foreach ($meters as $m) {
            if (is_array($m) && is_scalar($m['id'] ?? null) && is_array($m['devices'] ?? null)) $byId[(string)$m['id']] = $m;
        }
        if ($byId === []) return [$readings, 0];
        $n = 0;
        foreach ($readings as $i => $r) {
            if (!is_array($r) || !is_string($r['device_id'] ?? null) || !Dates::isIsoDate($r['date'] ?? null)) continue;
            $m = is_scalar($r['meter_id'] ?? null) ? ($byId[(string)$r['meter_id']] ?? null) : null;
            if ($m === null) continue;
            $d = self::deviceFor($m, $r['date'], $r['counter'] ?? null);
            if (!is_scalar($d['id'] ?? null) || (string)$d['id'] === $r['device_id']) continue;
            $readings[$i]['device_id'] = (string)$d['id'];
            $n++;
        }
        return [$readings, $n];
    }

    /**
     * v3.15.0 (#111) — nach einer Änderung an der Gerätekette eines Zählers seine Ablesungen neu zuordnen
     * (alignReadings); geschrieben wird nur, wenn sich etwas ändert.
     */
    private function realignReadings(string $utility, ?array $meter): int
    {
        if ($meter === null || Utilities::isDelivery($utility)) return 0;
        [$all, $n] = self::alignReadings([$meter], FieldRules::stored($this->store, "$utility/readings.json", 'readings'));
        if ($n > 0) $this->store->write("$utility/readings.json", $all);
        return $n;
    }

    private function assertUtility(string $utility): void
    {
        if (!Utilities::exists($utility)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.unknownUtility', ['utility' => $utility]));
        }
    }

    // ── v1.2.0 — F1006 Meter-Topologie ────────────────────────────────────

    /** Leerstring/leere Werte zu null normalisieren, sonst als string. */
    private function normalizeRef(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === false) return null;
        return (string)$value;
    }

    // ── v1.3.0 — F1009 HA-Alias (external_id) ─────────────────────────────

    /**
     * Findet einen Zähler einer Utility über seine `external_id` (HA-Alias).
     * Leerer/null Alias matcht nie.
     */
    public function getByExternalId(string $utility, string $externalId): ?array
    {
        if ($externalId === '') return null;
        foreach ($this->list($utility) as $m) {
            if (($m['external_id'] ?? null) === $externalId) return $m;
        }
        return null;
    }

    /**
     * Normalisiert und validiert eine `external_id`:
     *  - leer/null → null (Alias entfernt),
     *  - erlaubt sind Buchstaben/Ziffern/`_`/`-`/`.` (HA-/URL-freundlich),
     *  - muss innerhalb der Utility eindeutig sein (eigene id ausgenommen).
     */
    private function normalizeExternalId(mixed $value, string $utility, string $selfId): ?string
    {
        if ($value === null || $value === '' || $value === false) return null;
        $alias = trim((string)$value);
        if ($alias === '') return null;
        if (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $alias)) {
            throw new \InvalidArgumentException(
                $this->i18n->t('errors.meter.invalidAlias', ['alias' => $alias])
            );
        }
        foreach ($this->stored($utility) as $m) {   // v3.13.0 (K2d) — eindeutig unter allen gespeicherten
            if (($m['id'] ?? null) === $selfId) continue;
            if (($m['external_id'] ?? null) === $alias) {
                throw new \InvalidArgumentException(
                    $this->i18n->t('errors.meter.aliasTaken', ['alias' => $alias, 'utility' => $this->i18n->utilityLabel($utility)])
                );
            }
        }
        return $alias;
    }

    // ── v1.4.0 — F1011 Analyse-Zäsur (baseline_events) ────────────────────

    /** Höchstlänge der Bezeichnung einer Zäsur (v3.13.0: Support\TextLimits, Fehler statt Abschneiden). */
    private const BASELINE_LABEL_MAX = TextLimits::MARK;

    /**
     * Normalisiert und validiert die Zäsur-Liste eines Zählers:
     *  - null/leer → `[]` (keine Zäsur, Verhalten wie vor v2.4.0),
     *  - `date` muss ein gültiges ISO-Datum sein (`YYYY-MM-DD`),
     *  - je Zähler darf ein Datum nur einmal vorkommen,
     *  - `label` ist optional, wird getrimmt (Länge: TextLimits, seit v3.13.0 Fehler statt Kappen),
     *  - die Liste wird aufsteigend nach Datum sortiert gespeichert.
     *
     * Künftig datierte Ereignisse sind ausdrücklich erlaubt: Wer den
     * Heizungstausch plant, darf ihn vormerken — {@see activeBaselineEvent()}
     * lässt ihn erst wirken, wenn sein Datum erreicht ist.
     */
    private function normalizeBaselineEvents(mixed $value): array
    {
        if ($value === null || $value === '' || $value === false) return [];
        if (!is_array($value)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.invalidBaselineList'));
        }

        $out  = [];
        $seen = [];
        foreach ($value as $raw) {
            if (!is_array($raw)) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.invalidBaselineList'));
            }
            // v3.13.0 — Liste oder Objekt im Eintrag: 400 statt 500 (Support\Input), wie auf oberster Ebene
            Input::assertTexts($raw, ['date', 'label']);
            $date = trim((string)($raw['date'] ?? ''));
            if (!self::isIsoDate($date)) {
                throw new \InvalidArgumentException(
                    $this->i18n->t('errors.meter.invalidBaselineDate', ['date' => $date])
                );
            }
            if (isset($seen[$date])) {
                throw new \InvalidArgumentException(
                    $this->i18n->t('errors.meter.duplicateBaselineDate', ['date' => $date])
                );
            }
            $seen[$date] = true;

            // v3.13.0 (Paket F) — die Länge prüft TextLimits::assert() vor dem Aufruf (bisher still gekappt)
            $label = trim((string)($raw['label'] ?? ''));
            $out[] = ['date' => $date, 'label' => $label];
        }

        usort($out, fn(array $a, array $b) => strcmp($a['date'], $b['date']));
        return $out;
    }

    /**
     * v2.10.0 — Tankbuch (Review CALC-25): Peilstände eines Tanks/Lagers.
     * Jeder Eintrag ist eine Stützstelle — der Verbrauch bis dorthin ist
     * damit bekannt, nicht mehr geschätzt. Streng beim Speichern: echtes
     * Datum, nicht in der Zukunft, ein Stand je Tag, 0 ≤ Stand ≤ Kapazität
     * (+2 % für Ablesegenauigkeit).
     *
     * @return array<int,array{date:string,level:float,note:string}>
     */
    private function normalizeTankLevels(mixed $value, float $capacity): array
    {
        if ($value === null || $value === '' || $value === false) return [];
        if (!is_array($value)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.invalidTankLevels'));
        }
        $out = [];
        $seen = [];
        $today = date('Y-m-d');
        foreach ($value as $raw) {
            if (!is_array($raw)) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.invalidTankLevels'));
            }
            Input::assertTexts($raw, ['date', 'note']);   // v3.13.0 — Liste oder Objekt im Eintrag: 400 statt 500
            $date = trim((string)($raw['date'] ?? ''));
            if (!self::isIsoDate($date)) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.invalidTankLevelDate', ['date' => $date]));
            }
            if ($date > $today) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.tankLevelFuture', ['date' => $date]));
            }
            if (isset($seen[$date])) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.duplicateTankLevel', ['date' => $date]));
            }
            $seen[$date] = true;
            // v3.13.0 — die gemeinsame Regel (Support\FieldRules), mit Obergrenze auch ohne gepflegte Tankgröße
            $level = FieldRules::number($raw['level'] ?? null, 0, FieldRules::TANK_MAX);
            if ($level === null) {
                $shown = is_scalar($raw['level'] ?? null) ? (string)$raw['level'] : '';
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.tankLevelInvalid', ['value' => $shown]));
            }
            if ($capacity > 0 && $level > $capacity * 1.02) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.tankLevelAboveCapacity', [
                    'level' => (string)$level, 'capacity' => (string)$capacity,
                ]));
            }
            $note = trim((string)($raw['note'] ?? ''));   // v3.13.0 (Paket F) — Länge: TextLimits::assert()
            $out[] =['date' => $date, 'level' => round($level, 2), 'note' => $note];
        }
        usort($out, fn(array $a, array $b) => strcmp($a['date'], $b['date']));
        return $out;
    }

    /**
     * Ja/Nein aus JSON oder Formular. `!empty()` hielt die Zeichenkette
     * "false" für ein Ja — wie `fill_to_full` (DeliveryService) gilt nur ein
     * ausdrückliches Ja.
     *
     * v3.13.0 — die eine Regel (Input::flag): „Ja“ war hier still nein, Unsinn ebenso; jetzt gilt ja/nein wie an
     * jedem Schreibweg, Unlesbares ist 400 mit dem Feld.
     */
    private static function flag(mixed $v, string $field): bool
    {
        return Input::flag($v, $field);
    }

    /**
     * v3.1.0 (H3, B9) — Rolle aus `role` (oder beim Strom aus `heat_source`)
     * setzen und prüfen. Beim Strom bleiben beide Felder gleich: heat_pump ⇔
     * heat_source, damit ältere Versionen die Wärmepumpe weiter erkennen. Die
     * Standardrolle wird nicht gespeichert (fehlt = Standard).
     */
    private function applyRole(string $utility, array &$meter, array $input): void
    {
        $roles = Utilities::meterRoles($utility);
        if ($roles === []) {
            if (isset($input['role']) && $input['role'] !== '' && $input['role'] !== null) {
                throw new LocalizedException('errors.meter.roleInvalid', ['role' => (string)$input['role']], 'role for utility without roles');
            }
            return;
        }
        if (array_key_exists('role', $input)) {
            $role = $input['role'] === null || $input['role'] === '' ? $roles[0] : (string)$input['role'];
            if (!in_array($role, $roles, true)) {
                throw new LocalizedException('errors.meter.roleInvalid', ['role' => $role], 'unknown role');
            }
        } elseif ($utility === 'strom' && array_key_exists('heat_source', $input)) {
            $role = self::flag($input['heat_source'], 'heat_source') ? 'heat_pump' : (($meter['role'] ?? null) === 'heat_pump' ? $roles[0] : ($meter['role'] ?? $roles[0]));
        } else {
            return;
        }
        if ($role === $roles[0]) unset($meter['role']);
        else $meter['role'] = $role;
        if ($utility === 'strom') {
            if ($role === 'heat_pump') $meter['heat_source'] = true;
            else unset($meter['heat_source']);
        }
    }

    /**
     * v3.15.0 (B-13) — `stale_alert`: Meldet die App für diesen Zähler „Stand aus Home Assistant steht“ und den
     * Nachholverbrauch? Wahrheitswert nach der einen Regel (Input::flag, Unlesbares 400 mit dem Feld); `null` oder leer
     * nimmt den Schalter zurück. Gespeichert wird nur eine Abweichung von der Vorgabe der Rolle, die der Zähler nach
     * diesem Schritt hat (deshalb nach applyRole): So hält ein Dialog, der den Schalter beim Rollenwechsel mitschickt,
     * nicht die Vorgabe der alten Rolle fest. Ohne das Feld in der Eingabe bleibt ein gespeicherter Schalter, wie er ist.
     */
    private function applyStaleAlert(string $utility, array &$meter, array $input): void
    {
        if (!array_key_exists(self::STALE_ALERT, $input)) return;
        $v = $input[self::STALE_ALERT];
        if ($v === null || $v === '') { unset($meter[self::STALE_ALERT]); return; }
        $on = self::flag($v, self::STALE_ALERT);
        if ($on === Utilities::staleAlertDefault($utility, Utilities::roleOf($utility, $meter))) unset($meter[self::STALE_ALERT]);
        else $meter[self::STALE_ALERT] = $on;
    }

    /**
     * v3.1.0 (H7) — Felder für eigene Kennzahlen:
     *   pv_erzeugung  plug_in (Balkonkraftwerk), investment_eur und commissioned_on
     *                 (Amortisation, § 51 EEG), battery_capacity_kwh (Vollzyklen)
     *   waerme        heat_pump_meter_ids: Stromzähler der Wärmepumpe (Rolle
     *                 heat_pump) für die Jahresarbeitszahl
     *   pv_einspeisung cascade_meter_id (v3.10.0): Stromzähler hinter dem
     *                 Netzanschluss, an dem dieses Einspeise-Zählwerk sitzt
     * Leer bzw. false entfernt das Feld.
     */
    private function applyEnergyFields(string $utility, array &$meter, array $input): void
    {
        if ($utility === 'pv_erzeugung') {
            if (array_key_exists('plug_in', $input)) {
                if (self::flag($input['plug_in'], 'plug_in')) $meter['plug_in'] = true; else unset($meter['plug_in']);
            }
            foreach (['investment_eur' => 10000000.0, 'battery_capacity_kwh' => 10000.0] as $f => $max) {
                if (!array_key_exists($f, $input)) continue;
                $v = $input[$f];
                if ($v === null || $v === '') { unset($meter[$f]); continue; }
                $n = is_string($v) ? ReadingImportService::parseNum($v) : (is_numeric($v) ? (float)$v : null);
                if ($n === null || $n < 0 || $n > $max) {
                    throw new LocalizedException('errors.meter.valueInvalid', ['field' => $f, 'value' => is_scalar($v) ? (string)$v : ''], $f);
                }
                $meter[$f] = round($n, 2);
            }
            if (array_key_exists('commissioned_on', $input)) {
                $v = (string)Input::text($input, 'commissioned_on');
                if ($v === '') unset($meter['commissioned_on']);
                elseif (!Dates::isInputDate($v)) throw new LocalizedException('errors.meter.valueInvalid', ['field' => 'commissioned_on', 'value' => $v], 'commissioned_on');
                else $meter['commissioned_on'] = $v;
            }
        }
        // v3.10.0 (GitHub #40) — Einspeise-Zählwerk eines Zählers hinter dem Netzanschluss (Kaskade):
        // der Stromzähler, an dem es sitzt (ein Zählwerk von Z2, also ein Subzähler). Es zählt nicht
        // in Summen (countsInTotals), ins Netz geht nur, was der vordere Zähler zählt; aus der
        // Differenz rechnet CascadeFeed den Sonnenstrom je Strang. Leer entfernt die Verbindung.
        if ($utility === 'pv_einspeisung' && array_key_exists('cascade_meter_id', $input)) {
            $id = trim((string)($input['cascade_meter_id'] ?? ''));
            if ($id === '') { unset($meter['cascade_meter_id']); return; }
            $m = $this->get('strom', $id);
            if ($m === null || empty($m['parent_meter_id'])) {
                throw new LocalizedException('errors.meter.cascadeLinkInvalid', ['id' => mb_substr($id, 0, 40)], 'cascade link');
            }
            $meter['cascade_meter_id'] = $id;
        }
        if ($utility === 'waerme' && array_key_exists('heat_pump_meter_ids', $input)) {
            $ids = array_values(array_unique(array_filter(array_map('strval', (array)($input['heat_pump_meter_ids'] ?? [])), fn($x) => $x !== '')));
            foreach ($ids as $id) {
                $m = $this->get('strom', $id);
                if ($m === null || Utilities::roleOf('strom', $m) !== 'heat_pump') {
                    throw new LocalizedException('errors.meter.heatPumpLinkInvalid', ['id' => $id], 'heat pump link');
                }
            }
            if ($ids === []) unset($meter['heat_pump_meter_ids']); else $meter['heat_pump_meter_ids'] = $ids;
        }
    }

    /**
     * v3.7.0 (wirklichkeit-2, GitHub #38) — Heizgrenze dieses Zählers
     * (`hdd_base_temp`), etwa aus dem Heizgrenze-Vorschlag der Analyse. Die
     * Einstellung `hdd_base_temp` bleibt der Standard für alle Zähler ohne
     * eigene; die beste Grenze ist je Haus verschieden. Nur Heizarten, im
     * Raster des Klimanormals (6 bis 22 °C), damit es für sie ein Normal gibt.
     * Leer entfernt sie.
     *
     * v3.9.0 (#38) — auch Heizöl und Pellets (sie verteilen ihre Lieferungen nach
     * den Gradtagen dieser Grenze, DeliveryConsumptionService::tankModel), auch
     * beim Anlegen, und Zählergruppen (updateGroup).
     */
    private function applyHeatLimit(string $utility, array &$meter, array $input): void
    {
        if (!array_key_exists('hdd_base_temp', $input)) return;
        $v = $input['hdd_base_temp'];
        if ($v === null || $v === '') { unset($meter['hdd_base_temp']); return; }
        if (!Utilities::isHgtRelevant($utility)) {
            throw new LocalizedException('errors.meter.valueInvalid', ['field' => 'hdd_base_temp', 'value' => (string)$v], 'hdd_base_temp utility');
        }
        $f = is_numeric($v) ? round((float)$v, 1) : null;
        if ($f === null || $f < ClimateNormalService::BASE_MIN || $f > ClimateNormalService::BASE_MAX) {
            throw new LocalizedException('errors.meter.valueInvalid', ['field' => 'hdd_base_temp', 'value' => (string)$v], 'hdd_base_temp range');
        }
        $meter['hdd_base_temp'] = $f;
    }

    /**
     * v3.1.0 (H5, MKT-24) — MaLo-ID (11 Ziffern, letzte = Prüfziffer) und
     * MeLo-ID (33 Zeichen: „DE" + 31 Ziffern/Großbuchstaben). Leer entfernt.
     */
    private function applyLocationIds(array &$meter, array $input): void
    {
        if (array_key_exists('malo_id', $input)) {
            $v = preg_replace('/\s+/', '', (string)($input['malo_id'] ?? '')) ?? '';
            if ($v === '') unset($meter['malo_id']);
            elseif (!self::isValidMalo($v)) throw new LocalizedException('errors.meter.maloInvalid', ['value' => $v], 'malo');
            else $meter['malo_id'] = $v;
        }
        if (array_key_exists('melo_id', $input)) {
            $v = strtoupper(preg_replace('/\s+/', '', (string)($input['melo_id'] ?? '')) ?? '');
            if ($v === '') unset($meter['melo_id']);
            elseif (!preg_match('/^DE[0-9A-Z]{31}$/', $v)) throw new LocalizedException('errors.meter.meloInvalid', ['value' => $v], 'melo');
            else $meter['melo_id'] = $v;
        }
    }

    /**
     * v3.9.0 (F1032, #40) — Zählwerk eines Zählers als OBIS-Kennzahl (`obis`), etwa
     * `1.8.0` (Bezug), `1.8.1` (Bezug HT), `1.8.2` (Bezug NT), `2.8.0` (Einspeisung),
     * auch mit Präfix `1-0:` und Rest `*255`. Optional; leer entfernt das Feld.
     * Gespeichert wird, wie eingegeben (ohne Leerzeichen); verglichen wird über
     * obisKey(). Wozu: Steht auf einer Rechnung dieselbe Zählernummer mit
     * mehreren Zählwerken, ordnet der Posteingang jeden Stand dem Zähler mit
     * diesem Zählwerk zu; der Home-Assistant-Eingang findet einen Zähler über
     * Zählernummer und Kennzahl.
     */
    private function applyObis(array &$meter, array $input): void
    {
        if (!array_key_exists('obis', $input)) return;
        $v = preg_replace('/\s+/', '', (string)($input['obis'] ?? '')) ?? '';
        if ($v === '') { unset($meter['obis']); return; }
        if (self::obisKey($v) === null) throw new LocalizedException('errors.meter.obisInvalid', ['value' => mb_substr($v, 0, 24)], 'obis');
        $meter['obis'] = $v;
    }

    /**
     * v3.11.0 (F1035, A6, Entscheidung 4a) — Messstellenbetrieb, alle optional, leer entfernt:
     *   strom           metering_device  conventional | mme (moderne Messeinrichtung) | imsys
     *                                    (intelligentes Messsystem), Config\Rights::METERING_DEVICES
     *                   msb_basic        true = grundzuständiger Messstellenbetreiber (der örtliche
     *                                    Netzbetreiber), false = frei gewählter; fehlt = unbekannt
     *   pv_einspeisung  pv_kw            Leistung der Anlage in kW (Fallgruppe nach § 30 Abs. 1 MsbG)
     * Bei einer anderen Art ist ein Wert ein Fehler, kein stilles Verwerfen (Lektion 4).
     */
    private function applyMeteringFields(string $utility, array &$meter, array $input): void
    {
        $given = fn(string $f) => array_key_exists($f, $input) && $input[$f] !== null && $input[$f] !== '';
        foreach (['metering_device' => 'strom', 'msb_basic' => 'strom', 'pv_kw' => 'pv_einspeisung'] as $f => $only) {
            if (!array_key_exists($f, $input)) continue;
            if (!$given($f)) { unset($meter[$f]); continue; }
            if ($utility !== $only) {
                throw new LocalizedException('errors.meter.valueInvalid', ['field' => $f, 'value' => is_scalar($input[$f]) ? (string)$input[$f] : ''], "$f utility");
            }
        }
        if ($utility === 'strom' && $given('metering_device')) {
            $v = $input['metering_device'];
            if (!in_array($v, \Energietracker\Config\Rights::METERING_DEVICES, true)) {
                throw new LocalizedException('errors.meter.valueInvalid', ['field' => 'metering_device', 'value' => is_scalar($v) ? (string)$v : ''], 'metering_device');
            }
            $meter['metering_device'] = $v;
        }
        if ($utility === 'strom' && $given('msb_basic')) {
            $v = $input['msb_basic'];
            $b = match (true) {
                $v === true || $v === 1 || $v === '1' || $v === 'true' => true,
                $v === false || $v === 0 || $v === '0' || $v === 'false' => false,
                default => null,
            };
            if ($b === null) throw new LocalizedException('errors.meter.valueInvalid', ['field' => 'msb_basic', 'value' => is_scalar($v) ? (string)$v : ''], 'msb_basic');
            $meter['msb_basic'] = $b;
        }
        if ($utility === 'pv_einspeisung' && $given('pv_kw')) {
            $v = $input['pv_kw'];
            $n = is_string($v) ? ReadingImportService::parseNum($v) : (is_int($v) || is_float($v) ? (float)$v : null);
            if ($n === null || !is_finite($n) || $n <= 0 || $n > 100000) {
                throw new LocalizedException('errors.meter.valueInvalid', ['field' => 'pv_kw', 'value' => is_scalar($v) ? (string)$v : ''], 'pv_kw');
            }
            $meter['pv_kw'] = round($n, 3);
        }
    }

    /** Muster einer OBIS-Kennzahl: [A-B:]C.D.E[*F] (A, B, F optional), je Teil höchstens drei Ziffern. */
    public const OBIS_PATTERN = '/^(?:(\d{1,3})-(\d{1,3}):)?(\d{1,3})\.(\d{1,3})\.(\d{1,3})(?:\*(\d{1,3}))?$/';

    /**
     * Vergleichsform einer OBIS-Kennzahl: `C.D.E` ohne führende Nullen („1-0:1.8.1*255“ →
     * „1.8.1“), oder null, wenn es keine ist. Gruppe A (Medium) nur, wenn sie nicht Strom (1) ist,
     * vorangestellt: „7-0:3.0.0“ → „7:3.0.0“.
     */
    public static function obisKey(?string $obis): ?string
    {
        $v = preg_replace('/\s+/', '', (string)$obis) ?? '';
        if ($v === '' || !preg_match(self::OBIS_PATTERN, $v, $m)) return null;
        $core = (int)$m[3] . '.' . (int)$m[4] . '.' . (int)$m[5];
        return ($m[1] ?? '') !== '' && (int)$m[1] !== 1 ? (int)$m[1] . ':' . $core : $core;
    }

    /**
     * Zählwerk aus einer Bezeichnung, wie sie auf Rechnungen steht: HT/Hochtarif/Tag → 1.8.1,
     * NT/Niedertarif/Nacht → 1.8.2, Einspeisung/Rücklieferung → 2.8.0, Bezug/Verbrauch → 1.8.0.
     * Eine OBIS-Kennzahl im Text gewinnt. „Lieferung“ allein bleibt offen: Auf Rechnungen heißt
     * auch der Bezug „Stromlieferung“. Unbekannt: null.
     */
    public static function registerKey(?string $label): ?string
    {
        $s = trim((string)$label);
        if ($s === '') return null;
        if (preg_match('/(?:\d{1,3}-\d{1,3}:)?\d{1,3}\.\d{1,3}\.\d{1,3}(?:\*\d{1,3})?/', $s, $m) && ($k = self::obisKey($m[0])) !== null) return $k;
        $l = mb_strtolower($s);
        $einsp = preg_match('/einspeis|rückliefer|ruecklief|export|feed/u', $l) === 1;
        $ht = preg_match('/(?<![a-z])(ht|t1|hochtarif|tagstrom|tarif\s*1|peak)(?![a-z])/u', $l) === 1;
        $nt = preg_match('/(?<![a-z])(nt|t2|niedertarif|nachtstrom|schwachlast|tarif\s*2|off-?peak)(?![a-z])/u', $l) === 1;
        $base = $einsp ? '2.8.' : '1.8.';
        if ($ht && !$nt) return $base . '1';
        if ($nt && !$ht) return $base . '2';
        if ($einsp) return '2.8.0';
        if (preg_match('/bezug|verbrauch|import/u', $l) === 1) return '1.8.0';
        return null;
    }

    /** Zählwerk eines Zählers: seine OBIS-Kennzahl, sonst aus dem Namen (registerKey). */
    public static function meterRegister(array $meter): ?string
    {
        return self::obisKey($meter['obis'] ?? null) ?? self::registerKey((string)($meter['name'] ?? ''));
    }

    /**
     * Prüfziffer der Marktlokations-ID: Ziffern an ungerader Stelle (1, 3, … 9)
     * einfach, an gerader Stelle (2, … 10) doppelt summieren; die Prüfziffer
     * ergänzt die Summe zur nächsten Zehn. Quelle: BDEW-Anwendungshilfe
     * „Identifikatoren in der Marktkommunikation“, Version 1.2 vom 07.02.2025,
     * Kap. 3.2/3.3 und 8.1 (Lok- und Waggon-Kennzeichnungsverfahren).
     */
    public static function isValidMalo(string $id): bool
    {
        if (!preg_match('/^[1-9]\d{10}$/', $id)) return false;
        $odd = 0; $even = 0;
        for ($i = 0; $i < 10; $i++) {
            if ($i % 2 === 0) $odd += (int)$id[$i]; else $even += (int)$id[$i];
        }
        return (10 - (($odd + 2 * $even) % 10)) % 10 === (int)$id[10];
    }

    /** v3.1.0 (H3, B2) — 'counter' oder 'period'; Zeiträume nur bei Zählerständen-Arten. */
    private function normalizeCapture(string $utility, mixed $v): string
    {
        $c = $v === null || $v === '' ? 'counter' : (string)$v;
        if (!in_array($c, ['counter', 'period'], true) || ($c === 'period' && !Utilities::isCumulative($utility))) {
            throw new LocalizedException('errors.meter.captureInvalid', ['value' => is_scalar($v) ? (string)$v : ''], 'capture');
        }
        return $c;
    }

    /**
     * v2.10.0 — Preis des Anfangsbestands in ct je Einheit (L bzw. kg).
     * Leer = nicht gepflegt: Das Tankbuch nimmt dann den Preis der ersten
     * Lieferung (bis v2.9 war der Anfangsbestand kostenlos).
     */
    private function normalizeInitialPrice(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') return null;
        // v3.13.0 — die gemeinsame Regel (Support\FieldRules): auch mit Obergrenze (bisher ging 10³⁰⁰ durch, der
        // Jahresbericht antwortete danach mit 500)
        $v = FieldRules::number($raw, 0, FieldRules::PRICE_MAX);
        if ($v === null) {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.initialPriceInvalid', [
                'value' => is_scalar($raw) ? (string)$raw : '',
            ]));
        }
        return round($v, 4);
    }

    /**
     * Echtes Kalenderdatum im Format YYYY-MM-DD? (seit v2.5.3 eine Stelle: Support\Dates)
     * v3.12.0 — nur für Eingaben (Zäsuren, Peilstände): auch im Jahresbereich.
     */
    private static function isIsoDate(string $d): bool
    {
        return Dates::isInputDate($d);
    }

    private function assertDate(string $date): void
    {
        if (!Dates::isIsoDate($date)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.common.dateInvalid', ['date' => $date]));
        }
        Input::assertDateInRange($date);   // v3.12.0 — Einbau, Zählertausch: 1900 bis 2100
    }

    /**
     * v2.6.0 — optionales Gerätefeld `digits` (Stellen des Zählwerks vor dem
     * Komma, 3–12). Damit erkennt die Verbrauchsrechnung einen Überlauf
     * (99.998 → 12) statt einen fallenden Stand. Leer → Feld entfällt.
     *
     * @return array{digits?: int}
     */
    private function digitsField(mixed $raw): array
    {
        if ($raw === null || $raw === '') return [];
        // v3.12.0 — erst der Bereich, dann die Ganzzahl: (int)1e308 ist unter PHP 8.5 ein Fehler (500)
        if (is_bool($raw) || !is_numeric($raw) || (float)$raw < 3 || (float)$raw > 12 || floor((float)$raw) != (float)$raw) {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.digitsInvalid', ['value' => is_scalar($raw) ? (string)$raw : gettype($raw)]));
        }
        return ['digits' => (int)$raw];
    }

    /**
     * Zählerstand als Zahl ≥ 0 (gleiche Regel wie ReadingService).
     * v3.13.0 — wirklich dieselbe: Support\FieldRules::counter, auch mit der Obergrenze 10¹² (bisher nahm der
     * Anfangsstand eines Zählers 10¹⁴ und 10³⁰⁰ an, die Ablesung daneben nicht).
     */
    /**
     * v3.13.0 — Gerätenummer eines neuen Geräts (device_serial, device.serial, Zählertausch): höchstens TextLimits::NUMBER
     * Zeichen, sonst 400 `errors.common.tooLong` mit Feld, Grenze und Länge. Die Geräteliste prüft TextLimits::assert
     * (`devices.serial`), der Backup-Import und der Bestand dieselbe Grenze.
     */
    private static function assertSerialLength(mixed $serial, string $field): void
    {
        if (($n = TextLimits::length($serial)) > TextLimits::NUMBER) throw TextLimits::tooLong($field, TextLimits::NUMBER, $n);
    }

    private function parseCounter(mixed $raw, string $field): float
    {
        $v = FieldRules::counter($raw);
        if ($v === null) {
            // v3.13.0 — eine Zahl über der Grenze nennt die Grenze (errors.common.numberOutOfRange mit Feld, Wert, min,
            // max), wie die API-Referenz zusagt; bisher hieß es „Erwartet wird eine Zahl ab 0“ auch weit über der Grenze
            $n = is_numeric($raw) && !is_bool($raw) ? (float)$raw : null;
            if ($n !== null && $n > ReadingService::MAX_COUNTER) throw FieldRules::error('counter', $field, $raw, ['number', 0, ReadingService::MAX_COUNTER]);
            $shown = is_scalar($raw) ? (string)$raw : gettype($raw);
            throw new \InvalidArgumentException($this->i18n->t('errors.reading.counterInvalid', ['value' => $shown]));
        }
        return $v;
    }

    /**
     * v3.13.0 — Größe, Bestand und Preis eines Tanks nach der gemeinsamen Regel (Support\FieldRules): eine Zahl
     * (Komma als Dezimaltrenner), nie negativ, höchstens FieldRules::TANK_MAX bzw. PRICE_MAX. Bisher machte der
     * Weg beim Ändern `(float)` daraus: „abc“ wurde 0, −1 blieb −1, 10³⁰⁰ legte Übersicht und Jahresbericht lahm.
     */
    private static function tankNumber(array $input, string $field): float
    {
        $rule = FieldRules::FIELDS['meters'][$field];
        $v = FieldRules::number($input[$field] ?? null, (float)$rule[1], (float)$rule[2]);
        if ($v === null) throw FieldRules::error('number', $field, $input[$field] ?? null, $rule);
        return $v;
    }

    /**
     * v3.14.0 — So weit darf ein Bestand über der Größe des Tanks liegen: Ablesegenauigkeit, wie bei den Peilständen
     * (normalizeTankLevels) und „bis voll“ (DeliveryService). Mehr ist ein Tippfehler (vertauschte Felder) und ergäbe einen
     * Füllstand über 100 %.
     */
    public const TANK_TOLERANCE = 1.02;

    /** v3.14.0 — Liegt ein Bestand über der Größe des Tanks (mit TANK_TOLERANCE)? Ohne Größe nie. */
    public static function stockAboveCapacity(float $stock, float $capacity): bool
    {
        return $capacity > 0 && $stock > $capacity * self::TANK_TOLERANCE;
    }

    /** v3.14.0 — 400, wenn der Anfangsbestand über der Größe liegt (Anlegen und Ändern, nach dem Zusammenführen). */
    private function assertStockFits(string $utility, array $meter): void
    {
        $stock = (float)($meter['initial_stock'] ?? 0);
        $capacity = (float)($meter['capacity'] ?? 0);
        if (!self::stockAboveCapacity($stock, $capacity)) return;
        throw new \InvalidArgumentException($this->i18n->t('errors.meter.initialStockAboveCapacity', [
            'label' => Utilities::get($utility)['label'], 'stock' => (string)$stock, 'capacity' => (string)$capacity,
        ]));
    }

    /**
     * v2.9.0 (Review CALC-15) — Was „inaktiv" heißt, steht hier und nur hier.
     *
     * Ein inaktiver Zähler ist **außer Betrieb**: Seine Historie bleibt wahr
     * und zählt in jeder Summe (Verbrauchsart, Dashboard, CSV, PDF, Effizienz),
     * aber er bekommt keine neuen Ablesungen, erscheint nicht in der Erfassung
     * und löst keine Warnungen oder Empfehlungen aus. Bis v2.8 zählten Utility-
     * Sicht und CSV ihn mit, PDF und Effizienz nicht — derselbe Wasserzähler
     * ergab 138,8 m³ in der einen und 126,7 m³ in der anderen Sicht.
     *
     * `countsInTotals()`: gehört ein Zähler in Summen? Subzähler nie — sie sind
     * im Elternzähler schon enthalten (F1006). Seit v3.1.0 (H3, B9) auch nicht
     * Zähler mit einer Rolle aus ROLES_OUTSIDE_TOTALS: Sie messen Energie, die
     * nicht Verbrauch bzw. Erzeugung der Art ist. Seit v3.10.0 (#40) auch nicht
     * ein Einspeise-Zählwerk hinter dem Netzanschluss (`cascade_meter_id`): Ins
     * Netz geht nur, was der vordere Zähler zählt. `inService()`: ist er in Betrieb?
     */
    public static function countsInTotals(array $meter): bool
    {
        return ($meter['parent_meter_id'] ?? null) === null
            && !in_array($meter['role'] ?? null, self::ROLES_OUTSIDE_TOTALS, true)
            && empty($meter['cascade_meter_id']);
    }

    /**
     * v3.1.0 (H3) — Batterie lädt/entlädt (pv_erzeugung) ist keine Erzeugung,
     * die Wärmeabgabe der Wärmepumpe (waerme) misst dieselbe Wärme wie der
     * Verbrauchszähler noch einmal — beide nur für eigene Kennzahlen (JAZ, Speicher).
     */
    public const ROLES_OUTSIDE_TOTALS = ['battery_charge', 'battery_discharge', 'heat_pump_output'];

    /** v2.9.0 — in Betrieb (Erfassung, Warnungen, Empfehlungen); s. countsInTotals() */
    public static function inService(array $meter): bool
    {
        return ($meter['active'] ?? true) !== false;
    }

    /**
     * Die **wirksame** Zäsur eines Zählers: das späteste Ereignis, dessen
     * Datum nicht in der Zukunft liegt. Künftig datierte Ereignisse sind
     * gespeichert, wirken aber noch nicht.
     *
     * Bewusst `static` und ohne Speicherzugriff — reine Logik auf dem
     * übergebenen Zähler-Array. So können ConsumptionService, ForecastService
     * und die Controller sie nutzen, ohne eine Abhängigkeit auf den
     * MeterService aufzubauen.
     *
     * @return array{date:string,label:string}|null
     */
    public static function activeBaselineEvent(array $meter, ?string $today = null): ?array
    {
        $today  = $today ?? date('Y-m-d');
        $events = $meter['baseline_events'] ?? [];
        if (!is_array($events)) return null;

        $best = null;
        foreach ($events as $e) {
            if (!is_array($e)) continue;
            $d = (string)($e['date'] ?? '');
            if ($d === '' || $d > $today) continue;
            if ($best === null || $d > (string)$best['date']) {
                $best = ['date' => $d, 'label' => (string)($e['label'] ?? '')];
            }
        }
        return $best;
    }

    /** Datum der wirksamen Zäsur, oder `null` wenn keine greift. */
    public static function activeBaselineDate(array $meter, ?string $today = null): ?string
    {
        $e = self::activeBaselineEvent($meter, $today);
        return $e === null ? null : $e['date'];
    }

    /**
     * Validiert die Topologie-Beziehungen eines (ggf. noch nicht persistierten)
     * Zählers gegen den übergebenen Pool aller Zähler derselben Utility.
     *
     * Regeln (Detail-Konzept F1006, 2026-06-01):
     *   - parent_meter_id ≠ eigene id (keine Selbstreferenz),
     *   - Elternzähler muss im Pool existieren,
     *   - keine mehrstufigen Subzähler-Ketten (max. 1 Ebene): der Elternzähler
     *     darf selbst keinen parent_meter_id tragen, und dieser Zähler darf
     *     nicht selbst Elternzähler eines anderen sein,
     *   - meter_group_id muss auf eine existierende Gruppe verweisen.
     *
     * @param array<int,array<string,mixed>> $pool alle Zähler der Utility
     *        (inkl. des zu prüfenden Zählers, in seinem neuen Zustand)
     */
    private function assertTopologyValid(string $utility, array $meter, array $pool): void
    {
        $id     = (string)($meter['id'] ?? '');
        $parent = $meter['parent_meter_id'] ?? null;
        $group  = $meter['meter_group_id'] ?? null;

        if ($parent !== null) {
            if ($parent === $id) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.selfParent'));
            }
            $parentMeter = null;
            foreach ($pool as $m) {
                if (($m['id'] ?? null) === $parent) { $parentMeter = $m; break; }
            }
            if ($parentMeter === null) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.parentNotFound', ['parent' => $parent]));
            }
            // Keine mehrstufige Kette: der Elternzähler darf selbst kein Subzähler sein.
            if (($parentMeter['parent_meter_id'] ?? null) !== null) {
                throw new \InvalidArgumentException(
                    $this->i18n->t('errors.meter.chainParentIsSub')
                );
            }
            // ... und dieser Zähler darf selbst kein Elternzähler sein.
            foreach ($pool as $m) {
                if (($m['parent_meter_id'] ?? null) === $id) {
                    throw new \InvalidArgumentException(
                        $this->i18n->t('errors.meter.chainSelfIsParent')
                    );
                }
            }
        }

        if ($group !== null) {
            if ($this->getGroup($utility, $group) === null) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.groupNotFoundId', ['group' => $group]));
            }
        }
    }

    /**
     * Gruppen, wie die Rechnung sie sieht. v3.13.0 (K2d) — Bestand nach der gemeinsamen Regel
     * (Support\FieldRules::view): Ein Name als Liste aus einer älteren Version gilt als nicht eingetragen (bisher 500
     * bei jeder Auswertung der Gruppe). Schreibwege lesen storedGroups().
     *
     * @return array<int,array<string,mixed>>
     */
    public function listGroups(string $utility): array
    {
        $this->assertUtility($utility);
        return \Energietracker\Support\FieldRules::view($this->store, "$utility/meter_groups.json", 'meter_groups')[0];
    }

    /**
     * v3.13.0 (K2d) — die gespeicherten Gruppen, wie sie dastehen (Schreibwege): Ein Speichern daneben lässt einen
     * Altwert in der Datei.
     *
     * @return array<int,mixed>
     */
    private function storedGroups(string $utility): array
    {
        $this->assertUtility($utility);
        return array_values(\Energietracker\Support\FieldRules::stored($this->store, "$utility/meter_groups.json", 'meter_groups'));
    }

    public function getGroup(string $utility, string $groupId): ?array
    {
        foreach ($this->listGroups($utility) as $g) {
            if (($g['id'] ?? null) === $groupId) return $g;
        }
        return null;
    }

    /** v3.1.0 (H6, #17) — Mitglieder einer Gruppe in der Reihenfolge der Zählerliste; das erste trägt die festen Kosten eines Gruppenvertrags. */
    public function groupMembers(string $utility, string $groupId): array
    {
        return array_values(array_filter($this->list($utility), fn($m) => ($m['meter_group_id'] ?? null) === $groupId));
    }

    /**
     * v3.6.0 (Paket abrechnung) — Die Mitglieder, die in Summen über die
     * Gruppe zählen: ohne Subzähler, deren Elternzähler selbst Mitglied ist —
     * der Elternzähler misst sie mit (F1006, Lektion 19). Die Übersicht rechnete
     * die Gruppensumme schon so (v2.1.3), Verbrauch, Rechnungsprüfung und
     * Abrechnungsjahr einer Gruppe zählten sie doppelt.
     */
    public function groupSumMembers(string $utility, string $groupId): array
    {
        $members = $this->groupMembers($utility, $groupId);
        $ids = array_flip(array_map(fn($m) => (string)($m['id'] ?? ''), $members));
        return array_values(array_filter($members, fn($m) => !isset($ids[(string)($m['parent_meter_id'] ?? '')])));
    }

    /**
     * v3.1.0 (H6, #17) — Eine Gruppe als Ziel von Auswertungen (Verbrauch,
     * Vertragsstatus, Prognose, Wechsel, Rechnungsprüfung): ein Datensatz wie
     * ein Zähler mit `is_group` und den Mitgliedern. Null, wenn es sie nicht gibt.
     */
    public function groupTarget(string $utility, string $groupId): ?array
    {
        $g = $this->getGroup($utility, $groupId);
        if ($g === null) return null;
        return ['id' => $groupId, 'name' => (string)($g['name'] ?? $groupId), 'is_group' => true,
                'members' => array_column($this->groupMembers($utility, $groupId), 'id'),
                'devices' => [], 'active' => true, 'created_at' => (string)($g['created_at'] ?? '')]
            // v3.9.0 (#38) — eigene Heizgrenze der Gruppe (für ihre Summe und ihr Heizmodell)
            + (is_numeric($g['hdd_base_temp'] ?? null) ? ['hdd_base_temp' => (float)$g['hdd_base_temp']] : []);
    }

    /** v3.1.0 (H6) — Zähler oder Gruppe zu einer ID. */
    public function target(string $utility, string $id): ?array
    {
        return $this->get($utility, $id) ?? $this->groupTarget($utility, $id);
    }

    public function createGroup(string $utility, array $input): array
    {
        $this->assertUtility($utility);
        $name = trim((string)Input::text($input, 'name'));   // v3.12.0 — Liste statt Text: 400
        if ($name === '') {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.groupNameEmpty'));
        }
        TextLimits::assert($input, 'meter_groups');   // v3.13.0 (Paket F)
        $group = [
            'id'         => 'g_' . $utility . '_' . bin2hex(random_bytes(4)),
            'name'       => $name,
            'created_at' => date('Y-m-d'),
        ];
        $all = $this->storedGroups($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist
        $all[] = $group;
        $this->store->write("$utility/meter_groups.json", $all);
        return $group;
    }

    public function updateGroup(string $utility, string $groupId, array $input): array
    {
        $all = $this->storedGroups($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist
        $found = false;
        foreach ($all as &$g) {
            if (!is_array($g) || ($g['id'] ?? null) !== $groupId) continue;
            $found = true;
            TextLimits::assert($input, 'meter_groups', $g);   // v3.13.0 (Paket F)
            if (array_key_exists('name', $input)) {
                $name = trim((string)Input::text($input, 'name'));
                if ($name === '') {
                    throw new \InvalidArgumentException($this->i18n->t('errors.meter.groupNameEmpty'));
                }
                $g['name'] = $name;
            }
            // v3.9.0 (#38) — eigene Heizgrenze der Gruppe, wie am Zähler (leer entfernt sie)
            $this->applyHeatLimit($utility, $g, $input);
        }
        unset($g);
        if (!$found) throw new NotFoundException($this->i18n->t('errors.meter.groupNotFound'));
        $this->store->write("$utility/meter_groups.json", $all);
        return $this->getGroup($utility, $groupId);
    }

    /**
     * Löscht eine Gruppe. Mitglieder werden NICHT gelöscht, sondern aus der
     * Gruppe gelöst (meter_group_id → null), damit keine verwaisten Verweise
     * zurückbleiben.
     */
    public function deleteGroup(string $utility, string $groupId): void
    {
        if ($this->getGroup($utility, $groupId) === null) {
            throw new NotFoundException($this->i18n->t('errors.meter.groupNotFound'));
        }
        // v3.1.0 (H6) — ein Gruppenvertrag hängt an der Gruppe
        foreach ((array)$this->store->read("$utility/contracts.json", []) as $c) {
            if (is_array($c) && ($c['meter_group_id'] ?? null) === $groupId) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.groupHasContracts'));
            }
        }
        // Mitglieder lösen
        $meters = $this->stored($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist
        $changed = false;
        foreach ($meters as &$m) {
            if (($m['meter_group_id'] ?? null) === $groupId) {
                $m['meter_group_id'] = null;
                $changed = true;
            }
        }
        unset($m);
        if ($changed) {
            $this->store->write("$utility/meters.json", $meters);
        }
        $all = array_values(array_filter(
            $this->storedGroups($utility),   // v3.13.0 (K2d) — die Datei, wie sie ist
            fn($g) => !is_array($g) || ($g['id'] ?? null) !== $groupId
        ));
        $this->store->write("$utility/meter_groups.json", $all);
    }

    /**
     * Merge-Wizard (F1006): mehrere bestehende Zähler zu einer Gruppe
     * zusammenführen. Legt entweder eine neue Gruppe an (wenn `name` gesetzt)
     * oder nutzt eine bestehende (`group_id`), und setzt bei allen `meter_ids`
     * die `meter_group_id`.
     *
     * @param array{group_id?:string, name?:string, meter_ids:array<int,string>} $input
     * @return array{group:array<string,mixed>, members:int}
     */
    public function mergeIntoGroup(string $utility, array $input): array
    {
        $this->assertUtility($utility);
        $meterIds = $input['meter_ids'] ?? [];
        if (!is_array($meterIds) || count($meterIds) < 2) {
            throw new \InvalidArgumentException($this->i18n->t('errors.meter.mergeNeedTwo'));
        }
        // v3.13.0 — erst alles prüfen, dann schreiben: Bisher legte der Weg die neue Gruppe an, bevor er die
        // Zähler prüfte; ein unbekannter Zähler (400) oder eine Liste als Kennung (500) ließ eine leere Gruppe
        // zurück. Kennungen als Text (Input::text), jeder Zähler bekannt, die Gruppe vorhanden bzw. ihr Name gültig.
        Input::assertTexts($input, ['group_id', 'name']);
        $meterIds = array_map(fn($mid) => (string)Input::text(['meter_ids' => $mid], 'meter_ids'), array_values($meterIds));
        $meters = $this->stored($utility);   // v3.13.0 (K2d) — die Datei, wie sie ist
        $known = [];
        foreach ($meters as $m) {
            if (isset($m['id'])) $known[(string)$m['id']] = true;
        }
        foreach ($meterIds as $mid) {
            if (!isset($known[$mid])) {
                throw new \InvalidArgumentException($this->i18n->t('errors.meter.notFoundId', ['id' => $mid]));
            }
        }

        // Zielgruppe bestimmen oder anlegen; die Gruppe und die Mitglieder in einem Stapel (beides oder nichts)
        return $this->store->batch(function () use ($utility, $input, $meters, $meterIds): array {
            if (!empty($input['group_id'])) {
                $group = $this->getGroup($utility, (string)$input['group_id']);
                if ($group === null) {
                    throw new \InvalidArgumentException($this->i18n->t('errors.meter.groupNotFoundId', ['group' => (string)$input['group_id']]));
                }
            } else {
                $group = $this->createGroup($utility, ['name' => $input['name'] ?? '']);
            }

            $want = array_fill_keys($meterIds, true);
            $members = 0;
            foreach ($meters as &$m) {
                if (isset($want[(string)($m['id'] ?? '')])) {
                    $m['meter_group_id'] = $group['id'];
                    $members++;
                }
            }
            unset($m);
            $this->store->write("$utility/meters.json", $meters);

            return ['group' => $group, 'members' => $members];
        });
    }
}
