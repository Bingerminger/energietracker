<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Country\De\DeData;
use Energietracker\Country\Registry;
use Energietracker\Support\LocalizedException;

/**
 * v3.15.0 (B3, E54) — „§ 14a: Modul 1 oder 2?“ für eine Wärmepumpe oder Wallbox mit eigenem Zähler: Vorbelegung aus den
 * eigenen Daten und die Rechnung des Länderkerns (CountryRules::charges()->gridModules, De\DeRules). Liest nur, schreibt
 * nichts; Eingaben werden nicht gespeichert (E54). GET /api/para14a; dieselbe Funktion nimmt die Werkstatt (W4).
 *
 * Vorbelegt wird (jede Eingabe überschreibt):
 *   own_point     Gerät (Zähler oder Gruppe HT/NT aus Zählern derselben Rolle) mit eigenem echten Vertrag am Tag =
 *                 eigener Zählpunkt
 *   module1_eur   Betrag des Moduls 1 (`grid_reduction`) am 01.01. des Jahres bzw. heute: am Vertrag des Geräts, sonst des
 *                 Elternzählers, sonst des ersten Stromvertrags mit Rabatt; daraus rechnet der Länderkern den Arbeitspreis
 *   kwh           Netzbezug des Geräts im letzten vollen Kalenderjahr (ConsumptionService::amountBetween ohne offene Tage),
 *                 nur wo die App ihn kennt (BK8-22/010-A Rn. 117: Modul 2 nur für die Entnahme aus dem Netz, „zeitgleich“
 *                 mit dem Verbrauch des Geräts):
 *                   eigener Zähler neben dem Haushaltszähler, Subzähler ohne PV: die Menge des Zählers;
 *                   v3.15.0 (b3b-F4) Kaskade (das Gerät ist der Rest): Zähler minus die Zähler dahinter (Bezug Z1 − Z2);
 *                   v3.15.0 (b3b-F1) Subzähler hinter dem Haushaltszähler mit PV: aus den Viertelstunden von Gerät und
 *                   Haushaltszähler. **Die Sonne deckt zuerst den Haushalt:** Netzbezug des Geräts je Viertelstunde =
 *                   min(Gerät, Bezug am Haushaltszähler), so rechnet auch die Kaskade (Z1 − Z2). Der Anteil aus den
 *                   Viertelstunden (ab FlexibilityService::MIN_COVERAGE) gilt für die Jahresmenge aus den Ablesungen,
 *                   eine Zahl für das Jahr (Lektion 57). Ohne eigenen Zählpunkt nach dem Aufbau des neuen
 *                   (`new_point`): Kaskade der Netzbezug, daneben der ganze Verbrauch (dazu `solar_kwh`).
 *                 Sonst leer, und die Karte zeigt nur „lohnt ab“.
 *   module3_eur   Ersparnis aus Modul 3 im letzten vollen Jahr (FlexibilityService, nur echte Verträge mit `grid_tou`);
 *                 v3.15.1 (#149) unter 0, wenn es mehr kostet, als es spart, derselbe Betrag wie auf der Seite Flexibilität
 *   supplier_base_eur_month   Grundpreis des Vertrags am Elternzähler bzw. Haushalt (nur ohne eigenen Zählpunkt)
 *   metering_eur  Obergrenze des Messentgelts am neuen Zählpunkt mit § 14a (§ 30 Abs. 1 Nr. 4 MsbG), nur ohne eigenen
 *                 Zählpunkt; vorsichtig: Am Haushaltszähler kann das Messentgelt danach sinken
 *   v3.15.0 (b3b, #89):
 *   solar_kwh     Sonnenstrom, der das Gerät im Jahr deckte (Verbrauch − Netzbezug aus den Viertelstunden)
 *   household_ct, feed_in_ct  Arbeitspreis des Haushalts (Vertrag am Elternzähler bzw. Haushalt) und Einspeisevergütung
 *                 (erster Einspeisezähler mit Vertrag), nur ohne eigenen Zählpunkt mit PV: Wert des verlorenen
 *                 Eigenverbrauchs neben dem Haushaltszähler (wie der Hebel „Sonnenstrom“ der Flexibilität)
 *
 * Dazu (v3.15.0, b3b, #89, neben der Rechnung, nur lesend):
 *   module3_assumed  Modul 3 per Schattenvertrag (b3b-F5): Schattenverträge mit `grid_tou` an dem Zählpunkt, an dem für
 *                 das Gerät Modul 1 gilt, der mit dem spätesten Beginn; seine Fenster über das ganze letzte volle Jahr
 *                 (FlexibilityService::module3Assumed). Mit Betrag eine zweite Rechnung `result_assumed`, in der das
 *                 angenommene Modul 3 das echte ersetzt (nie addiert); das Hauptergebnis bleibt ohne Schatten.
 *   dynamic       Dynamischer Tarif nur für das Gerät (BK8-22/010-A Rn. 118, b3b-F6): mit eigenem Vertrag und einem
 *                 dynamischen Angebot am Zählpunkt der Unterschied aus DynamicTariffService (`offer`), sonst mit
 *                 Viertelstunden der Börsenanteil seines Netzbezugs (`profile`, FlexibilityService::profileValue), sonst
 *                 nur der Satz (`basis` null).
 *   Wärmepumpe ohne eigenen Zähler (b3b-F7): Naht `$heatPumpEstimate`, seit W4 mit der Schätzung von K1-2 am Hausanschluss
 *                 (WorkshopPara14a::estimate, s. estimatedDevice() und estimatedKwh(); mit PV der Netzbezug als Spanne).
 *
 * Jahr: das nächste Kalenderjahr, wenn der Länderkern seine Umlagen schon kennt, sonst das laufende (Eingabe `year`).
 */
final class Para14aService
{
    public const DEVICES = ['heat_pump', 'ev_charger'];

    /** Grenzen der Eingaben (Zahlen ab 0; die Felder aus SIGNED von −Grenze bis Grenze) */
    public const LIMITS = ['ap_ct' => 100.0, 'module1_eur' => 5000.0, 'kwh' => 200000.0, 'module3_eur' => 5000.0,
                           'supplier_base_eur_month' => 200.0, 'metering_eur' => 1000.0, 'install_eur' => 100000.0,
                           // v3.15.0 (b3b) — neuer Zählpunkt neben dem Haushaltszähler mit PV
                           'solar_kwh' => 200000.0, 'household_ct' => 200.0, 'feed_in_ct' => 100.0];

    /** v3.15.1 (#149) — Eingaben mit Vorzeichen: Modul 3 kann mehr kosten, als es spart. */
    public const SIGNED = ['module3_eur'];

    /** v3.15.0 (b3b-F2) — Aufbau eines neuen Zählpunkts mit PV; der erste ist die Vorgabe. */
    public const NEW_POINTS = ['cascade', 'parallel'];

    /**
     * v3.15.0 (b3b) — Viertelstunden aus dem letzten vollen Jahr, sonst aus dem jüngsten der Jahre davor (so viele Jahre
     * zusammen): Nach dem Jahreswechsel fehlen sie für das eben beendete Jahr oft noch (Import, Beispieldaten). Die Karte
     * nennt das Jahr.
     */
    public const QH_YEARS = 3;

    private const BOOLS = ['ap_net', 'module1_net', 'own_point'];

    /** @var array<string, array{series: list<?float>, coverage: float}|null> Reihen je Gerät, Jahr und Art (eine Anfrage) */
    private array $seriesMemo = [];

    /**
     * @param \Closure|null $heatPumpEstimate v3.15.0 (b3b-F7) — Naht für die Wärmepumpe ohne eigenen Zähler:
     *        fn(array $householdMeter, int $year, string $today): ?array{value: float, low: float, high: float}, die
     *        geschätzte Strommenge der Wärmepumpe im Jahr; v3.15.0 (W4) wahlfrei `grid` {value, low, high}: ihr Netzbezug mit
     *        PV. bootstrap.php setzt WorkshopPara14a::estimate (Heizanteil aus dem Sommer wie K1-2).
     */
    public function __construct(
        private MeterService $meters,
        private ContractService $contracts,
        private ConsumptionService $consumption,
        private SettingsService $settings,
        private ?FlexibilityService $flexibility = null,
        private ?IntervalService $intervals = null,
        private ?DynamicTariffService $dynamic = null,
        private ?\Closure $heatPumpEstimate = null,
    ) {}

    /**
     * Vorbelegung und Rechnung. `$query`: Gerät (`device_id`), `year` und jede Eingabe von DeRules::gridModules; was
     * fehlt, kommt aus der Vorbelegung. Antwortform in docs/referenz/api.md (GET /api/para14a).
     *
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function evaluate(array $query, string $today): array
    {
        $rules = Registry::current($this->settings)->charges();
        $todayYear = (int)substr($today, 0, 4);
        $years = array_values(array_filter([$todayYear, $todayYear + 1], fn(int $y): bool => $rules->para14aModules(sprintf('%04d-01-01', $y)) !== null));
        if ($years === [] || !in_array('strom', $this->settings->activeUtilities(), true)) {
            return ['supported' => false, 'reason' => $years === [] ? 'country' : 'no_device', 'devices' => []];
        }
        $devices = $this->devices($today);
        if ($devices === []) return ['supported' => false, 'reason' => 'no_device', 'devices' => []];

        $defaultYear = ($rules->enfgLevies($todayYear + 1)['assumed'] ?? true) === false && in_array($todayYear + 1, $years, true) ? $todayYear + 1 : $years[0];
        $year = self::int($query['year'] ?? null) ?? $defaultYear;
        if (!in_array($year, $years, true)) throw new LocalizedException('errors.para14a.valueInvalid', ['field' => 'year', 'value' => (string)$year], 'para14a year');
        $on = max($today, sprintf('%04d-01-01', $year));
        $id = isset($query['device_id']) ? (string)$query['device_id'] : (string)$devices[0]['id'];
        $dev = null;
        foreach ($devices as $d) if ($d['id'] === $id) $dev = $d;
        if ($dev === null) throw new LocalizedException('errors.para14a.valueInvalid', ['field' => 'device_id', 'value' => $id], 'para14a device');

        $inputs = ['year' => $year, 'device' => $dev['role']];
        foreach (self::BOOLS as $k) {
            $v = array_key_exists($k, $query) ? \Energietracker\Support\Input::bool($query[$k]) : null;
            if (array_key_exists($k, $query) && $v === null) throw new LocalizedException('errors.para14a.valueInvalid', ['field' => $k, 'value' => (string)$query[$k]], "para14a $k");
            $inputs[$k] = $v ?? ($k === 'own_point' ? $dev['own_point'] : false);
        }
        // v3.15.0 (b3b-F2) — Aufbau des neuen Zählpunkts mit PV: Kaskade (Vorgabe) oder daneben
        $np = $query['new_point'] ?? null;
        if ($np !== null && $np !== '' && !in_array($np, self::NEW_POINTS, true)) {
            throw new LocalizedException('errors.para14a.valueInvalid', ['field' => 'new_point', 'value' => is_scalar($np) ? (string)$np : ''], 'para14a new_point');
        }
        $inputs['pv'] = $this->hasPv();
        $inputs['new_point'] = in_array($np, self::NEW_POINTS, true) ? $np : self::NEW_POINTS[0];
        $prefill = $this->prefill($dev, $devices, $on, $today, $inputs['own_point'], $inputs['new_point']);
        $source = [];
        foreach (self::LIMITS as $k => $max) {
            if (array_key_exists($k, $query) && $query[$k] !== '' && $query[$k] !== null) {
                $inputs[$k] = self::number($k, $query[$k], $max);
                $source[$k] = 'input';
            } else {
                $inputs[$k] = $prefill[$k]['value'] ?? null;
                $source[$k] = $inputs[$k] !== null ? 'prefill' : null;
            }
        }
        // Ein Arbeitspreis aus der Eingabe schlägt den vorbelegten Modul-1-Betrag nicht: beide gehen an die Rechnung, die
        // prüft, ob sie zusammenpassen (module1_mismatch)
        $result = $rules->gridModules($inputs);
        // v3.15.0 (b3b-F5) — Modul 3 per Schattenvertrag: eine zweite Rechnung, in der das angenommene Modul 3 das echte
        // ersetzt; das Hauptergebnis bleibt ohne Schatten
        $assumed = $this->module3Shadow($dev, $today);
        $resultAssumed = $assumed !== null && $assumed['value'] !== null ? $rules->gridModules(['module3_eur' => $assumed['value']] + $inputs) : null;
        return [
            'supported' => true, 'reason' => null, 'today' => $today, 'year' => $year, 'years' => $years,
            'devices' => $devices, 'device_id' => $dev['id'],
            'inputs' => $inputs, 'input_source' => $source, 'prefill' => $prefill,
            'pv' => $inputs['pv'],
            'result' => $result,
            'module3_assumed' => $assumed,
            'result_assumed' => $resultAssumed,
            'dynamic' => $this->dynamicHint($dev, $today, $inputs['own_point'], $inputs['new_point']),
            'sources' => $this->sources($rules->para14aModules($on), $result !== null && $result['levy_applies'] ? $rules->enfgLevies($year) : null),
        ];
    }

    /**
     * v3.15.0 (W4) — Vorbelegung für die Werkstatt in drei Stufen (WorkshopPara14a), einmal je Anfrage, nie je Kombination:
     * dieselben Quellen wie die Karte, ohne Modul 3 und ohne dynamischen Tarif (Lead F5 B).
     *   year, on       Jahr der Rechnung wie die Karte (das nächste, wenn der Länderkern seine Umlagen kennt) und sein Stichtag
     *   module1        Modul-1-Betrag am Hausanschluss, sonst am ersten Stromvertrag mit Rabatt (daraus der Arbeitspreis)
     *   household      Hausanschluss `$householdId`: Modul heute (1, 2 oder null), Grundpreis je Monat, Arbeitspreis
     *   metering_cap   Obergrenze des Messentgelts an einem neuen Zählpunkt mit § 14a; feed_in_ct, pv wie die Karte
     *   devices        die Geräte der Karte (Para14aService::devices) mit Netzbezug im letzten vollen Jahr wie die Karte
     *                  (`kwh`, Aufbau Kaskade) und dem Modul ihres Elternzählers (`parent_module`)
     * Null, wenn der Länderkern § 14a nicht kennt oder Strom nicht genutzt wird.
     *
     * @return array<string,mixed>|null
     */
    public function workshopBasis(string $today, ?string $householdId, bool $householdIsGroup = false): ?array
    {
        $rules = Registry::current($this->settings)->charges();
        $todayYear = (int)substr($today, 0, 4);
        $years = array_values(array_filter([$todayYear, $todayYear + 1], fn(int $y): bool => $rules->para14aModules(sprintf('%04d-01-01', $y)) !== null));
        if ($years === [] || !in_array('strom', $this->settings->activeUtilities(), true)) return null;
        $year = ($rules->enfgLevies($todayYear + 1)['assumed'] ?? true) === false && in_array($todayYear + 1, $years, true) ? $todayYear + 1 : $years[0];
        $on = max($today, sprintf('%04d-01-01', $year));
        $home = $householdId === null ? null : $this->contractOf($householdIsGroup ? [$householdId] : [], $householdIsGroup ? [] : [['id' => $householdId]], $on);
        // je Kandidat der Vertrag und der Name seines Zählers (oder seiner Gruppe) für den Rechenweg
        $homeSite = $householdId === null ? null
            : ($householdIsGroup ? $this->meters->getGroup('strom', $householdId) : $this->meters->get('strom', $householdId));
        $candidates = [[$home, $homeSite]];
        foreach ($this->meters->list('strom') as $m) $candidates[] = [$this->contractOf([], [$m], $on), $m];
        $module1 = null;
        foreach ($candidates as [$c, $site]) {
            if ($c === null) continue;
            $eur = $this->contracts->valueOnDate((array)($c['grid_reduction'] ?? []), 'eur_per_year', $on);
            if ($eur === null || $eur <= 0.0) continue;   // v3.15.1 (#149) — mit 0 € beendet ist kein Modul 1
            $from = '';
            foreach ((array)$c['grid_reduction'] as $e) if (($e['from'] ?? '') <= $on && ($e['from'] ?? '') > $from) $from = (string)$e['from'];
            // Vertrag und Zähler für den Rechenweg der Werkstatt (Lead F6, „woher der Preis kommt“, wie die Karte)
            $module1 = ['value' => $eur, 'from' => $from, 'contract_id' => (string)$c['id'],
                        'label' => (string)((($c['tariff_name'] ?? '') ?: ($c['provider'] ?? '')) ?: $c['id']),
                        'meter' => is_array($site) ? (string)(($site['name'] ?? '') ?: ($site['id'] ?? '')) : null];
            break;
        }
        $cap = $this->newPointCap($on);
        $devices = [];
        foreach ($this->devices($today) as $d) {
            $parent = $d['parent_meter_id'] !== null ? $this->contractOf([], [['id' => $d['parent_meter_id']]], $on) : null;
            $kwh = !empty($d['estimated']) ? self::estimatedKwh($d['estimate'], $todayYear - 1, false, self::NEW_POINTS[0]) : $this->deviceKwh($d, $today, (bool)$d['own_point'], self::NEW_POINTS[0]);
            // v3.15.1 (#149) — am Stichtag der Rechnung wie Hausanschluss und Elternzähler, nicht heute
            $own = $d['contract_id'] !== null ? $this->contracts->get('strom', (string)$d['contract_id']) : null;
            $devices[] = ['module' => $own !== null ? ContractService::gridModuleOf($own, $on) : $d['module']] + $d
                + ['kwh' => $kwh, 'parent_module' => $parent !== null ? ContractService::gridModuleOf($parent, $on) : null];
        }
        return [
            'year' => $year, 'on' => $on, 'module1' => $module1,
            'household' => ['meter_id' => $householdId, 'contract_id' => $home !== null ? (string)$home['id'] : null, 'module' => $home !== null ? ContractService::gridModuleOf($home, $on) : null,
                            'base_eur_month' => $home !== null ? $this->contracts->valueOnDate((array)($home['base_prices'] ?? []), 'eur_per_month', $on) : null,
                            'ct' => $home !== null ? $this->contracts->valueOnDate(ContractService::workingPricesFor($home, (string)$householdId), 'ct_per_kwh', $on) : null],
            'metering_cap' => $cap !== null && $cap['cap_eur'] !== null ? (float)$cap['cap_eur'] : null,
            'feed_in_ct' => $this->feedInCt($on)['value'] ?? null,
            'pv' => $this->hasPv(),
            'devices' => $devices,
        ];
    }

    /**
     * Geräte: Stromzähler in Betrieb mit Rolle Wärmepumpe oder Wallbox; Zählwerke einer Gruppe (HT/NT) mit derselben Rolle
     * sind ein Gerät.
     *
     * @return list<array<string,mixed>>
     */
    public function devices(string $today): array
    {
        $all = $this->meters->list('strom');
        $byGroup = [];
        $out = [];
        foreach ($all as $m) {
            $role = Utilities::roleOf('strom', $m);
            if (!in_array($role, self::DEVICES, true) || !MeterService::inService($m)) continue;
            $g = (string)($m['meter_group_id'] ?? '');
            if ($g !== '') { $byGroup[$g][] = $m; continue; }
            $out[] = $this->device((string)$m['id'], (string)($m['name'] ?? ''), $role, [$m], $all, $today);
        }
        foreach ($byGroup as $gid => $members) {
            $roles = array_unique(array_map(fn($m) => Utilities::roleOf('strom', $m), $members));
            if (count($roles) !== 1) continue;
            $name = '';
            foreach ($this->meters->listGroups('strom') as $g) if ((string)($g['id'] ?? '') === $gid) $name = (string)($g['name'] ?? '');
            $out[] = $this->device($gid, $name !== '' ? $name : (string)($members[0]['name'] ?? ''), (string)$roles[0], $members, $all, $today, true);
        }
        $est = !in_array('heat_pump', array_column($out, 'role'), true) ? $this->estimatedDevice($all, $today) : null;
        if ($est !== null) $out[] = $est;
        return $out;
    }

    /**
     * v3.15.0 (b3b-F7, Naht für K1-2) — Wärmepumpe ohne eigenen Zähler: Ist in der Einrichtung eine Wärmepumpe gewählt und
     * hat kein Stromzähler die Rolle, schätzt `$heatPumpEstimate` ihre Strommenge aus dem Hausanschluss (Heizanteil aus dem
     * Sommer, K1-2). Ein geschätztes Gerät hat nie einen eigenen Zählpunkt (`estimated` true, ID `estimate:<Zähler>`).
     * Ohne Schätzer oder ohne Wert: kein Gerät, die Karte bleibt wie bisher. v3.15.0 (W4, Lead F8 A): Der Schätzer prüft
     * dazu „Heizung mit eigenem Strom“ (WorkshopPara14a::estimate); beides zusammen, damit weder eine Direktheizung noch eine
     * Gasheizung als Wärmepumpe gilt.
     *
     * @param list<array<string,mixed>> $all
     * @return array<string,mixed>|null
     */
    private function estimatedDevice(array $all, string $today): ?array
    {
        if ($this->heatPumpEstimate === null || !in_array('heat_pump', (array)$this->settings->get('setup_equipment', []), true)) return null;
        foreach ($all as $m) {
            if (!empty($m['parent_meter_id']) || !MeterService::inService($m) || !MeterService::countsInTotals($m)) continue;
            if (Utilities::roleOf('strom', $m) !== 'household' || !empty($m['meter_group_id'])) continue;
            $e = ($this->heatPumpEstimate)($m, (int)substr($today, 0, 4) - 1, $today);
            if (!is_array($e) || !isset($e['value'], $e['low'], $e['high'])) continue;
            $d = $this->device('estimate:' . $m['id'], (string)($m['name'] ?? ''), 'heat_pump', [], $all, $today);
            // v3.15.0 (W4) — mit PV dazu der geschätzte Netzbezug (`grid`, WorkshopPara14a::estimate)
            $grid = is_array($e['grid'] ?? null) ? ['value' => (float)$e['grid']['value'], 'low' => (float)$e['grid']['low'], 'high' => (float)$e['grid']['high']] : null;
            return ['own_point' => false, 'contract_id' => null, 'module' => null, 'parent_meter_id' => (string)$m['id'], 'cascade' => false,
                    'meter_ids' => [], 'estimated' => true, 'estimate' => ['value' => (float)$e['value'], 'low' => (float)$e['low'], 'high' => (float)$e['high']]
                        + ($grid !== null ? ['grid' => $grid] : [])] + $d;
        }
        return null;
    }

    /**
     * @param list<array<string,mixed>> $members
     * @param list<array<string,mixed>> $all
     * @return array<string,mixed>
     */
    private function device(string $id, string $name, string $role, array $members, array $all, string $today, bool $group = false): array
    {
        $contract = $this->contractOf($group ? [$id] : [], $members, $today);
        $memberIds = array_map(fn($m) => (string)$m['id'], $members);
        $parents = array_values(array_unique(array_filter(array_map(fn($m) => (string)($m['parent_meter_id'] ?? ''), $members), fn($p) => $p !== '' && !in_array($p, $memberIds, true))));
        $children = array_filter($all, fn($m) => in_array((string)($m['parent_meter_id'] ?? ''), $memberIds, true) && !in_array((string)$m['id'], $memberIds, true));
        return [
            'id' => $id, 'name' => $name, 'role' => $role, 'is_group' => $group, 'meter_ids' => $memberIds,
            'own_point' => $contract !== null, 'contract_id' => $contract !== null ? (string)$contract['id'] : null,
            'module' => $contract !== null ? ContractService::gridModuleOf($contract, $today) : null,
            'parent_meter_id' => $parents[0] ?? null, 'cascade' => $children !== [],
        ];
    }

    /**
     * Der echte Vertrag des Geräts am Tag (Gruppenvertrag oder Vertrag eines Zählwerks), auch einer, der ohne Kündigung
     * weiterläuft (ContractService::resolveForDate).
     *
     * @param list<string> $groupIds
     * @param list<array<string,mixed>> $members
     */
    private function contractOf(array $groupIds, array $members, string $on): ?array
    {
        foreach ([...$groupIds, ...array_map(fn($m) => (string)$m['id'], $members)] as $target) {
            $list = array_values(array_filter($this->contracts->list('strom', $target), fn($c) => empty($c['is_shadow'])));
            $hit = $list === [] ? null : $this->contracts->resolveForDate($list, $on);
            if ($hit !== null) return $hit['contract'];
        }
        return null;
    }

    /**
     * @param array<string,mixed> $dev
     * @param list<array<string,mixed>> $devices
     * @return array<string, array<string,mixed>|null>
     */
    private function prefill(array $dev, array $devices, string $on, string $today, bool $own, string $newPoint): array
    {
        $out = array_fill_keys(array_keys(self::LIMITS), null);
        // Betrag des Moduls 1: Gerät, Elternzähler, sonst der erste Stromvertrag mit Rabatt
        $candidates = [];
        if ($dev['contract_id'] !== null) $candidates[] = $this->contracts->get('strom', (string)$dev['contract_id']);
        if ($dev['parent_meter_id'] !== null) $candidates[] = $this->contractOf([], [['id' => $dev['parent_meter_id']]], $on);
        foreach ($this->meters->list('strom') as $m) {
            if (in_array((string)$m['id'], $dev['meter_ids'], true)) continue;
            $candidates[] = $this->contractOf([], [$m], $on);
        }
        foreach (array_filter($candidates) as $c) {
            $eur = $this->contracts->valueOnDate((array)($c['grid_reduction'] ?? []), 'eur_per_year', $on);
            if ($eur === null || $eur <= 0.0) continue;   // v3.15.1 (#149) — mit 0 € beendet ist kein Modul 1
            $from = '';
            foreach ((array)$c['grid_reduction'] as $e) if (($e['from'] ?? '') <= $on && ($e['from'] ?? '') > $from) $from = (string)$e['from'];
            $out['module1_eur'] = ['value' => $eur, 'from' => $from, 'contract_id' => (string)$c['id']];
            break;
        }
        $home = $dev['parent_meter_id'] !== null ? $this->contractOf([], [['id' => $dev['parent_meter_id']]], $on) : null;
        foreach ($candidates as $c) { if ($home === null && is_array($c) && (string)$c['id'] !== (string)$dev['contract_id']) $home = $c; }
        if (!$dev['own_point']) {
            $base = $home !== null ? $this->contracts->valueOnDate((array)($home['base_prices'] ?? []), 'eur_per_month', $on) : null;
            if ($base !== null) $out['supplier_base_eur_month'] = ['value' => $base, 'contract_id' => (string)$home['id'], 'basis' => 'household'];
            $cap = $this->newPointCap($on);
            if ($cap !== null && $cap['cap_eur'] !== null) $out['metering_eur'] = ['value' => $cap['cap_eur'], 'rule' => $cap['rule'], 'basis' => 'cap'];
        }
        $out['kwh'] = !empty($dev['estimated']) ? self::estimatedKwh($dev['estimate'], (int)substr($today, 0, 4) - 1, $own, $newPoint) : $this->deviceKwh($dev, $today, $own, $newPoint);
        $out['module3_eur'] = $this->module3($dev, $today);
        // v3.15.0 (b3b-F3) — neuer Zählpunkt neben dem Haushaltszähler mit PV: Sonnenstrom des Geräts und die Preise, mit
        // denen der verlorene Eigenverbrauch zählt (Arbeitspreis des Haushalts, Einspeisevergütung)
        if (($out['kwh']['solar_kwh'] ?? null) !== null) $out['solar_kwh'] = ['value' => $out['kwh']['solar_kwh'], 'year' => $out['kwh']['year']]
            // v3.15.0 (W4) — bei der geschätzten Wärmepumpe aus den Monaten, nicht aus Viertelstunden
            + (str_starts_with((string)($out['kwh']['basis'] ?? ''), 'estimate') ? ['basis' => 'estimate'] : []);
        if (!$own && $this->hasPv()) {
            $hh = $home !== null ? $this->contracts->valueOnDate(ContractService::workingPricesFor($home, (string)($dev['parent_meter_id'] ?? '')), 'ct_per_kwh', $on) : null;
            if ($hh !== null) $out['household_ct'] = ['value' => $hh, 'contract_id' => (string)$home['id']];
            $out['feed_in_ct'] = $this->feedInCt($on);
        }
        return $out;
    }

    /**
     * v3.15.0 (b3b-F7, W4) — Vorbelegung des Netzbezugs eines geschätzten Geräts (WorkshopPara14a::estimate): ohne PV die
     * Schätzung mit Spanne (`basis` estimate). Mit PV (Schätzung mit `grid`) wie ein gemessenes Gerät hinter dem
     * Haushaltszähler (L-B3b F1, die Sonne deckt zuerst den Haushalt): eigener Zählpunkt oder neuer in der Kaskade der
     * Netzbezug mit Spanne (`basis` estimate_grid), daneben der ganze Strom und dazu die Sonne, die ihn bisher deckte.
     *
     * @param array<string,mixed> $e
     * @return array<string,mixed>
     */
    private static function estimatedKwh(array $e, int $year, bool $own, string $newPoint): array
    {
        $base = ['value' => (float)$e['value'], 'low' => (float)$e['low'], 'high' => (float)$e['high'], 'year' => $year, 'basis' => 'estimate'];
        $g = is_array($e['grid'] ?? null) ? $e['grid'] : null;
        if ($g === null) return $base;
        $more = ['consumption_kwh' => (float)$e['value'], 'grid_kwh' => (float)$g['value'], 'solar_kwh' => round(max(0.0, (float)$e['value'] - (float)$g['value']), 1)];
        if (!$own && $newPoint === 'parallel') return $base + $more;
        return ['value' => (float)$g['value'], 'low' => (float)$g['low'], 'high' => (float)$g['high'], 'year' => $year, 'basis' => 'estimate_grid'] + $more;
    }

    /**
     * Obergrenze des Messentgelts an einem neuen Zählpunkt mit § 14a (§ 30 Abs. 1 Nr. 4 MsbG); v3.15.0 (W4) eine Stelle für die
     * Karte und die Werkstatt.
     *
     * @return array<string,mixed>|null
     */
    private function newPointCap(string $on): ?array
    {
        return Registry::current($this->settings)->rights()->meteringCap($on, 'imsys', null, null, true);
    }

    /** Einspeisevergütung am Tag: erster Einspeisezähler in Summen mit echtem Vertrag (ct/kWh, wie am Vertrag). */
    private function feedInCt(string $on): ?array
    {
        if (!in_array('pv_einspeisung', $this->settings->activeUtilities(), true)) return null;
        foreach ($this->meters->list('pv_einspeisung') as $m) {
            if (!MeterService::countsInTotals($m)) continue;
            $list = array_values(array_filter($this->contracts->list('pv_einspeisung', (string)$m['id']), fn($c) => empty($c['is_shadow'])));
            $c = $list === [] ? null : ($this->contracts->resolveForDate($list, $on)['contract'] ?? null);
            $v = $c !== null ? $this->contracts->valueOnDate((array)($c['working_prices'] ?? []), 'ct_per_kwh', $on) : null;
            if ($v !== null) return ['value' => $v, 'contract_id' => (string)$c['id']];
        }
        return null;
    }

    /**
     * Netzbezug des Geräts im letzten vollen Kalenderjahr (bis zu fünf Jahre zurück), oder warum nicht vorbelegt:
     * `reason` cascade | pv_behind | no_full_year.
     *
     * @param array<string,mixed> $dev
     * @return array<string,mixed>
     */
    private function deviceKwh(array $dev, string $today, bool $own, string $newPoint): array
    {
        if (!empty($dev['estimated'])) return ['value' => null, 'reason' => 'estimate'];
        $all = $this->meters->list('strom');
        $members = array_values(array_filter($all, fn($m) => in_array((string)$m['id'], $dev['meter_ids'], true)));
        // v3.15.0 (b3b-F4) — Kaskade: das Gerät ist der Rest, Zähler minus die Zähler dahinter (Bezug Z1 − Z2)
        $behind = $dev['cascade'] ? array_values(array_filter($all, fn($m) => in_array((string)($m['parent_meter_id'] ?? ''), $dev['meter_ids'], true)
            && !in_array((string)$m['id'], $dev['meter_ids'], true))) : [];
        $pvBehind = !$dev['cascade'] && $dev['parent_meter_id'] !== null && $this->hasPv();
        for ($y = (int)substr($today, 0, 4) - 1, $stop = $y - 5; $y > $stop; $y--) {
            $sum = $this->fullYear($members, $y, $today);
            if ($sum === null) continue;
            if ($dev['cascade']) {
                $rest = $this->fullYear($behind, $y, $today);
                if ($rest === null) continue;
                if ($sum - $rest > 0) return ['value' => round($sum - $rest, 1), 'year' => $y, 'basis' => 'cascade'];
                continue;
            }
            if ($sum <= 0) continue;
            if (!$pvBehind) return ['value' => round($sum, 1), 'year' => $y];
            // v3.15.0 (b3b-F1) — mit PV hinter dem Haushaltszähler: Anteil des Netzbezugs aus den Viertelstunden desselben Jahres
            $share = $this->gridShare($dev, $y);
            // v3.15.0 (b3b) — ohne Viertelstunden in diesem Jahr ein früheres volles Jahr mit beidem (die Karte nennt das Jahr)
            if ($share === null) continue;
            $grid = round($sum * $share['share'], 1);
            $total = round($sum, 1);
            return ['value' => !$own && $newPoint === 'parallel' ? $total : $grid, 'year' => $y, 'basis' => 'intervals',
                    'consumption_kwh' => $total, 'grid_kwh' => $grid, 'solar_kwh' => round($total - $grid, 1), 'coverage' => $share['coverage']];
        }
        return ['value' => null, 'reason' => $dev['cascade'] ? 'cascade' : ($pvBehind ? 'pv_behind' : 'no_full_year')];
    }

    /**
     * Menge der Zähler in einem vollen Kalenderjahr ohne offene Tage (null, wenn einem ein Tag fehlt); ohne Zähler 0.
     *
     * @param list<array<string,mixed>> $meters
     */
    private function fullYear(array $meters, int $y, string $today): ?float
    {
        $sum = 0.0;
        foreach ($meters as $m) {
            $a = $this->consumption->amountBetween('strom', $m, "$y-01-01", ($y + 1) . '-01-01', $today);
            if ($a['open'] > 0) return null;
            $sum += $a['kwh'];
        }
        return $sum;
    }

    /**
     * v3.15.0 (b3b-F1) — Anteil des Netzbezugs am Verbrauch eines Geräts hinter dem Haushaltszähler (mit PV), aus den
     * Viertelstunden des Jahres: je Viertelstunde min(Gerät, Bezug am Haushaltszähler), die Sonne deckt zuerst den
     * Haushalt (wie die Kaskade abrechnet: Bezug Z1 − Z2). Nur Viertelstunden, in denen beide Reihen einen Wert haben, ab
     * FlexibilityService::MIN_COVERAGE des Jahres.
     *
     * @param array<string,mixed> $dev
     * @return array{share: float, coverage: float}|null
     */
    private function gridShare(array $dev, int $y): ?array
    {
        $dSeries = $this->deviceSeries($dev, $y);
        $hSeries = $this->sumSeries($this->parentIds($dev), $y);
        if ($dSeries === null || $hSeries === null || $this->intervals === null) return null;
        $n = $this->intervals->slots($y);
        $grid = 0.0; $total = 0.0; $both = 0;
        for ($i = 0; $i < $n; $i++) {
            $d = $dSeries[$i] ?? null; $h = $hSeries[$i] ?? null;
            if ($d === null || $h === null) continue;
            $both++;
            $total += max(0.0, $d);
            $grid += max(0.0, min($d, $h));
        }
        if ($n === 0 || $both / $n < FlexibilityService::MIN_COVERAGE || $total <= 0) return null;
        return ['share' => $grid / $total, 'coverage' => round($both / $n, 4)];
    }

    /**
     * v3.15.0 (b3b-F6) — Netzbezug des Geräts je Viertelstunde, wie sein Zählpunkt ihn abrechnen würde: in der Kaskade Z1
     * minus die Zähler dahinter, hinter dem Haushaltszähler mit PV min(Gerät, Bezug am Haushaltszähler) (eigener
     * Zählpunkt oder neuer in der Kaskade), sonst der Verbrauch des Geräts. Null ohne MIN_COVERAGE.
     *
     * @param array<string,mixed> $dev
     * @return array{series: list<?float>, coverage: float}|null
     */
    private function gridSeries(array $dev, int $y, bool $own, string $newPoint): ?array
    {
        if ($this->intervals === null || !empty($dev['estimated'])) return null;
        $mode = $dev['cascade'] ? 'rest' : ($dev['parent_meter_id'] !== null && $this->hasPv() && ($own || $newPoint === 'cascade') ? 'grid' : 'device');
        $key = $dev['id'] . '|' . $y . '|' . $mode;
        if (array_key_exists($key, $this->seriesMemo)) return $this->seriesMemo[$key];
        $d = $this->deviceSeries($dev, $y);
        $other = match ($mode) {
            'rest' => $this->sumSeries(array_values(array_map(fn($m) => (string)$m['id'], array_filter($this->meters->list('strom'),
                fn($m) => in_array((string)($m['parent_meter_id'] ?? ''), $dev['meter_ids'], true) && !in_array((string)$m['id'], $dev['meter_ids'], true)))), $y),
            'grid' => $this->sumSeries($this->parentIds($dev), $y),
            default => [],
        };
        if ($d === null || $other === null) return $this->seriesMemo[$key] = null;
        $n = $this->intervals->slots($y);
        $out = array_fill(0, $n, null);
        $cnt = 0;
        for ($i = 0; $i < $n; $i++) {
            $a = $d[$i] ?? null;
            $b = $mode === 'device' ? 0.0 : ($other[$i] ?? null);
            if ($a === null || $b === null) continue;
            $out[$i] = match ($mode) { 'rest' => max(0.0, $a - $b), 'grid' => max(0.0, min($a, $b)), default => $a };
            $cnt++;
        }
        if ($n === 0 || $cnt / $n < FlexibilityService::MIN_COVERAGE) return $this->seriesMemo[$key] = null;
        return $this->seriesMemo[$key] = ['series' => $out, 'coverage' => round($cnt / $n, 4)];
    }

    /** @return list<int> das letzte volle Jahr und die Jahre davor, jüngstes zuerst (QH_YEARS) */
    private static function qhYears(string $today): array
    {
        $y = (int)substr($today, 0, 4) - 1;
        return range($y, $y - self::QH_YEARS + 1);
    }

    /** @param array<string,mixed> $dev @return list<?float>|null Verbrauch des Geräts je Viertelstunde (Zählwerke summiert) */
    private function deviceSeries(array $dev, int $y): ?array
    {
        return $dev['meter_ids'] === [] ? null : $this->sumSeries($dev['meter_ids'], $y);
    }

    /** @param array<string,mixed> $dev @return list<string> Elternzähler der Zählwerke des Geräts (ohne eigene) */
    private function parentIds(array $dev): array
    {
        $ids = [];
        foreach ($this->meters->list('strom') as $m) {
            if (!in_array((string)$m['id'], $dev['meter_ids'], true)) continue;
            $p = (string)($m['parent_meter_id'] ?? '');
            if ($p !== '' && !in_array($p, $dev['meter_ids'], true)) $ids[$p] = true;
        }
        return array_keys($ids);
    }

    /**
     * Summe der Viertelstunden mehrerer Stromzähler eines Jahres: null, wenn einem die Reihe fehlt; je Viertelstunde null,
     * wenn einem der Wert fehlt.
     *
     * @param list<string> $ids
     * @return list<?float>|null
     */
    private function sumSeries(array $ids, int $y): ?array
    {
        if ($this->intervals === null || $ids === []) return null;
        $out = null;
        foreach ($ids as $id) {
            $e = $this->intervals->energy('strom', (string)$id, $y);
            if ($e === null) return null;
            if ($out === null) { $out = $e; continue; }
            foreach ($out as $i => $v) $out[$i] = $v === null || ($e[$i] ?? null) === null ? null : $v + $e[$i];
        }
        return $out;
    }

    /**
     * v3.15.0 (b3b-F5) — Modul 3 per Schattenvertrag am Zählpunkt, an dem für das Gerät Modul 1 gilt (wie module3()):
     * der Schatten mit `grid_tou` und dem spätesten Beginn (neuestes Preisblatt), seine Fenster über das ganze letzte volle
     * Jahr. `value` null mit `reason` no_intervals, wenn am Zählpunkt Viertelstunden fehlen; null ohne solchen Schatten.
     *
     * @param array<string,mixed> $dev
     * @return array<string,mixed>|null
     */
    private function module3Shadow(array $dev, string $today): ?array
    {
        $at = $this->module1Registers($dev);
        if ($this->flexibility === null || $at === []) return null;
        $targets = $at;
        if (!empty($dev['is_group'])) $targets[] = (string)$dev['id'];
        foreach ($this->meters->list('strom') as $m) {
            if (in_array((string)$m['id'], $at, true) && ($m['meter_group_id'] ?? '') !== '') $targets[] = (string)$m['meter_group_id'];
        }
        $pick = null;
        foreach (array_unique($targets) as $t) {
            foreach ($this->contracts->list('strom', $t) as $c) {
                if (empty($c['is_shadow']) || !is_array($c['grid_tou'] ?? null)) continue;
                if ($pick === null || (string)($c['start'] ?? '') > (string)($pick['start'] ?? '')) $pick = $c;
            }
        }
        if ($pick === null) return null;
        // das jüngste der Jahre mit Viertelstunden am Zählpunkt (QH_YEARS)
        $years = self::qhYears($today);
        $y = $years[0];
        $sum = null;
        foreach ($years as $yy) {
            if (!$this->allHaveSeries($at, $yy)) continue;
            foreach ($at as $id) {
                try { $m3 = $this->flexibility->module3Assumed((string)$id, $yy, $pick['grid_tou']); } catch (\Throwable) { $m3 = null; }
                if ($m3 !== null) $sum = ($sum ?? 0.0) + (float)$m3['total']['saving_eur'];
            }
            if ($sum !== null) { $y = $yy; break; }
        }
        $label = (string)(($pick['shadow_label'] ?? '') ?: ($pick['tariff_name'] ?? '') ?: ($pick['provider'] ?? '') ?: $pick['id']);
        return ['value' => $sum === null ? null : round($sum, 2), 'year' => $y, 'contract_id' => (string)$pick['id'], 'label' => $label]
            + ($sum === null ? ['reason' => 'no_intervals'] : []);
    }

    /**
     * v3.15.0 (b3b-F6) — Dynamischer Tarif nur für das Gerät (BK8-22/010-A Rn. 118; mit Modul 2 und ebenso mit Modul 1 an
     * einem eigenen Zählpunkt): `offer` mit eigenem Vertrag, dynamischem Angebot am Zählpunkt und Viertelstunden des Geräts
     * (DynamicTariffService, die letzten vollen Monate gegen die Abrechnung), sonst `profile` mit Viertelstunden (Börsenanteil des Netzbezugs im
     * letzten vollen Jahr, FlexibilityService::profileValue), sonst `basis` null (nur der Satz).
     *
     * @param array<string,mixed> $dev
     * @return array<string,mixed>
     */
    private function dynamicHint(array $dev, string $today, bool $own, string $newPoint): array
    {
        $years = self::qhYears($today);
        $hasQh = $this->deviceSeries($dev, $years[0] + 1) !== null;
        foreach ($years as $yy) $hasQh = $hasQh || $this->deviceSeries($dev, $yy) !== null;
        if ($this->dynamic !== null && $dev['own_point'] && empty($dev['estimated']) && $hasQh) {
            try { $check = $this->dynamic->check((string)$dev['id'], $today); } catch (\Throwable) { $check = null; }
            foreach ((array)($check['offers'] ?? []) as $o) {
                $t = $o['totals'] ?? null;
                if ($t === null) continue;
                // Herkunft des Börsenpreises (b4c): wie die Karte „Lohnt sich ein dynamischer Tarif?“
                return ['basis' => 'offer', 'contract_id' => (string)$o['contract_id'], 'label' => (string)$o['label'], 'months' => (int)$t['months'],
                        'delta_eur' => $t['delta_eur'], 'delta_eur_low' => $t['delta_eur_low'], 'delta_eur_high' => $t['delta_eur_high'],
                        'energy_charts' => !empty($check['energy_charts'])];
            }
        }
        // das jüngste der Jahre mit Viertelstunden des Geräts und Börsenpreisen (QH_YEARS)
        foreach ($this->flexibility !== null ? $years : [] as $y) {
            $s = $this->gridSeries($dev, $y, $own, $newPoint);
            $v = $s !== null ? $this->flexibility->profileValue($s['series'], $y) : null;
            if ($v !== null) {
                // Herkunft des Börsenpreises (b4c): Tage des Jahres aus der Ausweichquelle Energy-Charts wie die Flexibilität
                $ec = $this->intervals !== null && (array)($this->intervals->priceSourceDays($y)[MarketPriceService::SOURCE_ENERGY_CHARTS] ?? []) !== [];
                return ['basis' => 'profile', 'year' => $y, 'priced_kwh' => $v['priced_kwh'], 'own_ct' => $v['own_ct'], 'market_ct' => $v['market_ct'],
                        'profile_factor' => $v['profile_factor'], 'advantage_eur' => $v['advantage_eur'], 'coverage' => $v['coverage'],
                        'energy_charts' => $ec];
            }
        }
        return ['basis' => null];
    }

    /**
     * Ersparnis aus Modul 3 im letzten vollen Jahr an dem Zählpunkt, an dem für das Gerät Modul 1 gilt: am eigenen
     * Zählpunkt das Gerät selbst, sonst der Elternzähler (der Haushalt, hinter dem es hängt). Ein anderer Zählpunkt zählt
     * nicht (etwa Modul 3 am eigenen Zählpunkt der Wärmepumpe für die Wallbox am Haushalt). Nur echte Verträge mit
     * Zeitfenstern (FlexibilityService::gridTouByMonth).
     *
     * @param array<string,mixed> $dev
     * @return array<string,mixed>|null
     */
    private function module3(array $dev, string $today): ?array
    {
        $at = $this->module1Registers($dev);
        if ($this->flexibility === null || $at === []) return null;
        $withTou = false;
        foreach ($this->contracts->list('strom') as $c) if (empty($c['is_shadow']) && is_array($c['grid_tou'] ?? null)) $withTou = true;
        if (!$withTou) return null;
        // v3.15.0 (b3b) — das jüngste der Jahre mit Viertelstunden am Zählpunkt (QH_YEARS), nicht nur das letzte volle
        foreach (self::qhYears($today) as $y) {
            if (!$this->allHaveSeries($at, $y)) continue;
            try { $a = $this->flexibility->analyze($y); } catch (\Throwable) { continue; }
            $sum = null;
            foreach ((array)($a['module3'] ?? []) as $row) {
                if (!in_array((string)($row['meter_id'] ?? ''), $at, true)) continue;
                $sum = ($sum ?? 0.0) + (float)($row['total']['saving_eur'] ?? 0.0);
            }
            if ($sum !== null) return ['value' => round($sum, 2), 'year' => $y];
        }
        return null;
    }

    /**
     * v3.15.1 (#149) — die Zählwerke des Zählpunkts, an dem für das Gerät Modul 1 gilt: am eigenen Zählpunkt seine eigenen,
     * sonst der Elternzähler. Steht dort ein Gruppenvertrag (HT und NT), sind es alle Zählwerke der Gruppe: Modul 3 gilt für
     * den ganzen Zählpunkt, nicht für das Zählwerk, hinter dem das Gerät hängt.
     *
     * @param array<string,mixed> $dev
     * @return list<string>
     */
    private function module1Registers(array $dev): array
    {
        if ($dev['own_point']) return $dev['meter_ids'];
        if ($dev['parent_meter_id'] === null) return [];
        $id = (string)$dev['parent_meter_id'];
        $gid = (string)($this->meters->get('strom', $id)['meter_group_id'] ?? '');
        $shared = $gid !== '' && array_filter($this->contracts->list('strom', $gid), fn($c) => empty($c['is_shadow']) && ($c['meter_group_id'] ?? null) === $gid) !== [];
        return $shared ? array_map(fn($m) => (string)$m['id'], $this->meters->groupSumMembers('strom', $gid)) : [$id];
    }

    /**
     * v3.15.1 (#149) — ein Betrag für den Zählpunkt nur, wenn jedes seiner Zählwerke in dem Jahr Viertelstunden hat; sonst wäre
     * es der Betrag eines Teils.
     *
     * @param list<string> $ids
     */
    private function allHaveSeries(array $ids, int $y): bool
    {
        foreach ($ids as $id) if ($this->intervals !== null && $this->intervals->energy('strom', $id, $y) === null) return false;
        return true;
    }

    /** Eine PV-Anlage im Haus: Einspeise- oder Erzeugungszähler in Betrieb einer eingeschalteten Art. */
    public function hasPv(): bool
    {
        $active = $this->settings->activeUtilities();
        foreach (['pv_einspeisung', 'pv_erzeugung'] as $u) {
            if (!in_array($u, $active, true)) continue;
            foreach ($this->meters->list($u) as $m) {
                if (MeterService::inService($m) && in_array(Utilities::roleOf($u, $m), [null, 'generation'], true)) return true;
            }
        }
        return false;
    }

    /**
     * Quellen für das ⓘ der Karte: die Module (BK8-22/010-A) mit Beginn, die Umlagen mit dem Jahr, § 22 EnFG; nur zitierbare
     * (DeData::SOURCES `cite: true`).
     *
     * @param array<string,mixed>|null $modules
     * @param array<string,mixed>|null $levies
     * @return list<array<string,mixed>>
     */
    private function sources(?array $modules, ?array $levies): array
    {
        $out = [];
        $add = function (string $key, array $more) use (&$out): void {
            $s = DeData::SOURCES[$key] ?? null;
            if ($s === null || $s['cite'] !== true) return;
            $out[] = ['key' => $key, 'norm' => $s['norm'], 'url' => $s['url'], 'checked_on' => $s['checked_on']] + $more;
        };
        if ($modules !== null) $add((string)$modules['source'], ['valid_from' => $modules['valid_from']]);
        if ($levies !== null) {
            $add('de.enfg.22', []);
            foreach ($levies['sources'] as $k) $add((string)$k, ['year' => $levies['year'], 'assumed' => $levies['assumed']]);
        }
        return $out;
    }

    private static function int(mixed $v): ?int
    {
        if (is_int($v)) return $v;
        return is_string($v) && preg_match('/^\d{4}$/', $v) ? (int)$v : null;
    }

    /** Zahl ab 0 (SIGNED: ab der negativen Grenze) bis zur Grenze; Text mit Dezimalkomma wie in den Formularen (ReadingImportService::parseNum). */
    private static function number(string $field, mixed $v, float $max): float
    {
        $n = is_int($v) || is_float($v) ? (float)$v : (is_string($v) ? ReadingImportService::parseNum($v) : null);
        if ($n === null || !is_finite($n) || $n < (in_array($field, self::SIGNED, true) ? -$max : 0) || $n > $max) {
            throw new LocalizedException('errors.para14a.valueInvalid', ['field' => $field, 'value' => is_scalar($v) ? (string)$v : ''], "para14a $field");
        }
        return $n;
    }
}
