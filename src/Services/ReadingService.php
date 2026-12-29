<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Storage\JsonStore;
use Energietracker\Config\Utilities;
use Energietracker\Support\Dates;
use Energietracker\Support\Input;
use Energietracker\Support\LocalizedException;
use Energietracker\Http\NotFoundException;

/**
 * Ablesungs-CRUD pro Utility.
 *
 * Bei Create/Update wird device_id automatisch aus dem aktiven Device des
 * Meters abgeleitet (das letzte Device ohne `removed_on`). Validiert
 * `date` als kalendergültiges JJJJ-MM-TT und `counter` als Zahl ≥ 0.
 *
 * v2.5.3 — Die Zusage stand hier schon länger, geprüft wurde nichts:
 * `(float)"12,5"` wurde still zu 12, ein Datum `2025-13-01` legte danach jede
 * Auswertung mit HTTP 500 lahm. Jetzt lehnen beide Pfade (create, update)
 * ungültige Werte mit 400 ab.
 */
final class ReadingService
{
    /** v2.6.0 — erlaubte Werte für das optionale Feld `source` */
    // v3.7.0 — `inbox`: aus einem Dokument im Posteingang; v3.12.0 (F1037) — `mcp`: von einer KI vorgeschlagen und übernommen
    private const SOURCES = ['ingest', 'csv', 'inbox', 'mcp'];
    /**
     * v3.13.0 — Kennung einer Erfassung (`client_ref`) für Ablesungen und Zeiträume: 8 bis 64 Zeichen aus Buchstaben,
     * Ziffern, `-` und `_`. Mit `_` kann eine übernommene Ablesung genau die Kennung ihres KI-Vorschlags tragen
     * (`mp_…`); bis v3.12 stand dort `mp-…`.
     */
    public const CLIENT_REF = '/^[A-Za-z0-9_-]{8,64}$/';

    public function __construct(
        private JsonStore $store,
        private MeterService $meters,
        private I18nService $i18n,
    ) {}

    /** v3.4.0 (F1024) — Verlauf: eine Ablesung erledigt „Ablesung fällig", wenn sie fällig war. */
    private ?ActivityService $activity = null;

    public function attachActivity(ActivityService $activity): void
    {
        $this->activity = $activity;
    }

    /**
     * Tag der letzten echten Ablesung eines Zählers (nicht geplant, nicht
     * verdächtig) — wie die Erfassung und die Agenda sie sehen.
     *
     * @param array<int,array<string,mixed>> $all Ablesungen der Verbrauchsart
     */
    /** v3.13.0 (K2d) — Tag einer gespeicherten Ablesung zum Sortieren und Vergleichen: nur Text, sonst ''. */
    private static function dateKey(mixed $r): string
    {
        return is_array($r) && is_string($r['date'] ?? null) ? $r['date'] : '';
    }

    /** @param bool $ordered v3.15.1 (#160) — `$all` ist nach dem Tag geordnet: Der letzte passende vom Ende her ist der späteste */
    private static function lastRealDate(array $all, string $meterId, bool $ordered = false): ?string
    {
        $last = null;
        $all = array_values($all);
        for ($i = count($all) - 1; $i >= 0; $i--) {
            $r = $all[$i];
            if (($r['meter_id'] ?? null) !== $meterId || !empty($r['is_future']) || !empty($r['is_suspect'])) continue;
            $d = self::dateKey($r);   // v3.13.0 (K2d) — ein Tag als Liste aus einer älteren Version zählt nicht
            if ($d !== '' && ($last === null || $d > $last)) $last = $d;
            if ($ordered && $last !== null) return $last;
        }
        return $last;
    }

    /**
     * v3.14.0 (#69) — Letzte Änderung des Stands eines Zählers: eine Stelle für „Zu tun“ (Stand aus Home Assistant
     * steht), `/api/summary` und die KI, und für das spätere Entfernen stehender Stände.
     *
     * Aus den echten Ablesungen (nicht geplant, nicht verdächtig, wie lastRealDate) bis `$asOf` einschließlich: die
     * letzte Ablesung und davor ohne Unterbrechung alle mit demselben Stand auf demselben Gerät. `changed_on` ist der Tag
     * der ersten davon, also der Tag, an dem der Zähler zuletzt einen neuen Stand zeigte. `standing` sind die Ablesungen
     * danach mit demselben Stand (die stehenden, älteste zuerst). Ein Gerätewechsel beendet den Lauf. `source` ist die
     * Herkunft der letzten Ablesung (`ingest`, `csv`, `inbox`, `mcp` oder null für von Hand). Null ohne echte Ablesung.
     * v3.15.0 (#113) — Ein Stand aus Home Assistant, den eine Person bearbeitet hat (editedByPerson), zählt in `standing`
     * wie einer von Hand (`source` null): „Stehende Stände entfernen“ lässt ihn stehen. Als letzter Stand zählt nur ein
     * bestätigter so („Stand ist richtig“, bestätigter Stillstand: kein „Stand steht“, keine Lücke); eine geänderte Notiz
     * wie „Sensor defekt“ sagt nicht, dass der Zähler stand. Gespeichert bleibt die Herkunft `ingest`.
     *
     * @param list<array<string,mixed>> $readings Ablesungen eines Zählers, nach Datum sortiert (wie list())
     * @return array{changed_on:string, last_date:string, counter:float, device_id:?string, source:?string,
     *               standing:list<array{id:string, date:string, source:?string}>}|null
     */
    public static function lastChangeIn(array $readings, ?string $asOf = null): ?array
    {
        $real = [];
        foreach ($readings as $r) {
            if (!is_array($r) || !empty($r['is_future']) || !empty($r['is_suspect'])) continue;
            $d = self::dateKey($r);
            if ($d === '' || ($asOf !== null && $d > $asOf)) continue;
            $real[] = $r;
        }
        if ($real === []) return null;
        $n = count($real);
        $last = $real[$n - 1];
        $counter = (float)($last['counter'] ?? 0);
        $device = is_string($last['device_id'] ?? null) ? $last['device_id'] : null;
        $first = $n - 1;
        while ($first > 0) {
            $p = $real[$first - 1];
            // derselbe Stand: dieselbe Zahl (ein wiederholter Push schickt sie unverändert), dasselbe Gerät
            if ((is_string($p['device_id'] ?? null) ? $p['device_id'] : null) !== $device
                || abs((float)($p['counter'] ?? 0) - $counter) > 1e-9) break;
            $first--;
        }
        $source = fn(array $r): ?string => is_string($r['source'] ?? null) && !($r['source'] === 'ingest' && self::editedByPerson($r)) ? $r['source'] : null;
        $lastSource = fn(array $r): ?string => is_string($r['source'] ?? null) && !($r['source'] === 'ingest' && !empty($r['is_verified'])) ? $r['source'] : null;
        $standing = [];
        for ($i = $first + 1; $i < $n; $i++) {
            $standing[] = ['id' => (string)($real[$i]['id'] ?? ''), 'date' => self::dateKey($real[$i]), 'source' => $source($real[$i])];
        }
        return [
            'changed_on' => self::dateKey($real[$first]),
            'last_date'  => self::dateKey($last),
            'counter'    => $counter,
            'device_id'  => $device,
            'source'     => $lastSource($last),
            'standing'   => $standing,
        ];
    }

    /**
     * v3.15.0 (#113, E77) — Hat eine Person diesen Stand angefasst? Merker `edited` (updateNow, nur an Ständen aus Home
     * Assistant: ein Feld aus HANDLED geändert), „Stand ist richtig“ (`is_verified`) oder „Nur für die Abrechnung“
     * (`is_billing_only`). Die beiden letzten direkt gelesen: Rückgängig nimmt sie zurück, und Stände, die vor v3.15.0 so
     * markiert wurden, zählen mit. Ein Stand aus Home Assistant wird damit zum eigenen Stand, den „Stehende Stände
     * entfernen“ stehen lässt (lastChangeIn).
     *
     * @param array<string,mixed> $r
     */
    public static function editedByPerson(array $r): bool
    {
        return !empty($r['edited']) || !empty($r['is_verified']) || !empty($r['is_billing_only']);
    }

    /**
     * v3.15.0 (#113, E77) — Felder einer Ablesung, deren Änderung durch eine Person einen Stand aus Home Assistant zum
     * eigenen macht (Merker `edited`): Stand, Tag, Notiz, Preis, „geschätzt“, Zähler, „gemeldet am“, Foto (setzen, ersetzen,
     * entfernen), Uhrzeit, Verdacht. „Stand ist richtig“ und „Nur für die Abrechnung“ liest editedByPerson direkt.
     */
    public const HANDLED = ['counter', 'date', 'note', 'price_cents', 'is_estimated', 'meter_id', 'reported_on', 'attachment_id',
                            'time_of_day', 'is_suspect'];

    /**
     * v3.15.0 (#113, E77) — Hat sich zwischen dem gespeicherten und dem geänderten Stand ein Feld aus HANDLED geändert?
     * Zahlen als Zahl, Wahrheitswerte als Wahrheitswert, sonst als Text (fehlt und leer sind dasselbe). Ein unverändert
     * gespeicherter Dialog ändert nichts.
     *
     * @param array<string,mixed> $before
     * @param array<string,mixed> $after
     */
    private static function handled(array $before, array $after): bool
    {
        foreach (self::HANDLED as $f) {
            $a = $before[$f] ?? null;
            $b = $after[$f] ?? null;
            $changed = match ($f) {
                'counter', 'price_cents' => ($a === null || $a === '') !== ($b === null || $b === '')
                    || (is_numeric($a) && is_numeric($b) && (float)$a !== (float)$b),
                'is_estimated', 'is_suspect' => !empty($a) !== !empty($b),
                default => (is_scalar($a) ? (string)$a : '') !== (is_scalar($b) ? (string)$b : ''),
            };
            if ($changed) return true;
        }
        return false;
    }

    /**
     * v3.14.0 (#69) — lastChangeIn() für einen Zähler, Stand am Tag `$asOf` (spätere Ablesungen zählen nicht).
     *
     * @return array{changed_on:string, last_date:string, counter:float, device_id:?string, source:?string,
     *               standing:list<array{id:string, date:string, source:?string}>}|null
     */
    public function lastChange(string $utility, string $meterId, ?string $asOf = null): ?array
    {
        return self::lastChangeIn($this->list($utility, $meterId), $asOf);
    }

    /** v3.1.0 (H3, B2) — ein Zähler mit Verbrauch je Zeitraum hat keine Stände. */
    public static function assertCounterMeter(array $meter): void
    {
        if ((($meter['capture'] ?? 'counter')) === 'period') {
            throw new \Energietracker\Support\LocalizedException('errors.reading.periodMeter', [], 'reading on period meter');
        }
    }

    /**
     * Ablesungen, wie die Rechnung sie sieht. v3.13.0 (K2d) — Bestand nach der gemeinsamen Regel
     * (Support\FieldRules::view): Eine Ablesung, die die Schreibwege heute abweisen (Tag außerhalb 1900 bis 2100,
     * Stand über 10¹², Liste statt Text), fällt aus der Rechnung; die Datei bleibt, wie sie ist. Bisher erschöpfte ein
     * Stand im Jahr 0150 beim Abrechnungsjahr den Speicher, einer im Jahr 1200 ergab achthundert Abrechnungsjahre.
     * Was gespeichert ist (Liste der Ablesungen, CSV-Export, Bearbeiten), liefert stored().
     *
     * @return array<int,array<string,mixed>>
     */
    public function list(string $utility, ?string $meterId = null): array
    {
        if (!Utilities::exists($utility)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.common.unknownUtility', ['utility' => $utility]));
        }
        return $this->sorted(\Energietracker\Support\FieldRules::view($this->store, "$utility/readings.json", 'readings')[0], $meterId);
    }

    /**
     * v3.13.0 (K2d) — die gespeicherten Ablesungen ohne Auswahl (Liste der Oberfläche, CSV-Export): Ein Stand aus einer
     * älteren Version bleibt sichtbar, damit man ihn findet, korrigiert oder löscht.
     *
     * @return array<int,array<string,mixed>>
     */
    public function stored(string $utility, ?string $meterId = null): array
    {
        if (!Utilities::exists($utility)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.common.unknownUtility', ['utility' => $utility]));
        }
        $all = \Energietracker\Support\FieldRules::stored($this->store, "$utility/readings.json", 'readings');   // v3.13.0 (K2d) — dasselbe gelesene Array wie die Sicht
        return $this->sorted($all, $meterId);
    }

    /**
     * v3.13.0 (K2d) — Ablesungen eines Zählers, die die Rechnung auslässt, mit ihren Funden (`art:feld`).
     *
     * @return list<array{reading: array<string,mixed>, problems: list<string>}>
     */
    public function excluded(string $utility, string $meterId): array
    {
        $issues = \Energietracker\Support\FieldRules::view($this->store, "$utility/readings.json", 'readings')[1];
        if ($issues === []) return [];
        $all = \Energietracker\Support\FieldRules::stored($this->store, "$utility/readings.json", 'readings');   // v3.13.0 (K2d) — dasselbe gelesene Array wie die Sicht
        $out = [];
        foreach ($issues as $i) {
            $r = is_array($all) ? ($all[$i['index']] ?? null) : null;
            if ($i['excluded'] && is_array($r) && ($r['meter_id'] ?? null) === $meterId) $out[] = ['reading' => $r, 'problems' => $i['problems']];
        }
        return $out;
    }

    /** @param array<array-key,mixed> $all */
    private function sorted(array $all, ?string $meterId): array
    {
        // v3.15.1 (#160) — dieselben Datensätze noch einmal gefragt (stored() und list() je Stand eines Stapels): dieselbe Antwort
        if ($this->lastSorted !== null && $this->lastSorted[1] === $meterId && $this->lastSorted[0] === $all) return $this->lastSorted[2];
        $out = [];
        foreach ($all as $r) if (is_array($r) && ($meterId === null || ($r['meter_id'] ?? null) === $meterId)) $out[] = $r;
        if (!$this->isOrdered($all)) $out = self::byDate($out);
        $this->lastSorted = [$all, $meterId, $out];
        return $out;
    }

    /** @var array{0:array<array-key,mixed>, 1:?string, 2:list<array<string,mixed>>}|null v3.15.1 (#160) — letzte Frage an sorted() */
    private ?array $lastSorted = null;

    /** @var list<mixed>|null v3.15.1 (#160) — die Liste, die dieser Dienst zuletzt nach dem Tag geordnet geschrieben hat */
    private ?array $ordered = null;

    /** Genau die Liste, die dieser Dienst zuletzt geordnet geschrieben hat? In einem Stapel ist es dasselbe Array. */
    private function isOrdered(array $all): bool
    {
        return $this->ordered !== null && $this->ordered === $all;
    }

    /**
     * v3.15.1 (#160) — die erste Ablesung eines Tages in einer nach dem Tag geordneten Liste (stored(), list()), sonst null.
     *
     * @param list<array<string,mixed>> $sorted
     * @return array<string,mixed>|null
     */
    public static function onDay(array $sorted, string $date): ?array
    {
        [$lo, $hi] = [0, count($sorted)];
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if (strcmp(self::dateKey($sorted[$mid]), $date) < 0) $lo = $mid + 1; else $hi = $mid;
        }
        return isset($sorted[$lo]) && self::dateKey($sorted[$lo]) === $date ? $sorted[$lo] : null;
    }

    /**
     * v3.15.1 (#160) — nach dem Tag geordnet, gleiche Tage in der bisherigen Reihenfolge (wie usort mit strcmp, das PHP seit
     * 8.0 stabil sortiert). Meist ist die Liste schon geordnet oder nur der letzte Eintrag ist neu: Dann reicht ein
     * Durchgang, statt bei jedem Stand eines Stapels alles zu sortieren.
     *
     * @param array<array-key,mixed> $all
     * @param bool $onlyLast alle bis auf den letzten Eintrag sind schon geordnet
     * @return list<mixed>
     */
    private static function byDate(array $all, bool $onlyLast = false): array
    {
        $all = array_values($all);
        $n = count($all);
        $last = $onlyLast && $n > 1 ? self::dateKey($all[$n - 2]) : '';
        foreach ($onlyLast && $n > 1 ? [$n - 1 => $all[$n - 1]] : $all as $i => $r) {
            $d = is_array($r) && is_string($r['date'] ?? null) ? $r['date'] : '';   // wie dateKey()
            if (strcmp($d, $last) < 0) {
                if ($i !== $n - 1) {
                    usort($all, fn($a, $b) => strcmp(self::dateKey($a), self::dateKey($b)));
                    return $all;
                }
                // nur der letzte steht falsch: hinter den letzten Eintrag, dessen Tag nicht später ist
                $new = array_pop($all);
                [$lo, $hi] = [0, $n - 1];
                while ($lo < $hi) {
                    $mid = intdiv($lo + $hi, 2);
                    if (strcmp(self::dateKey($all[$mid]), $d) <= 0) $lo = $mid + 1; else $hi = $mid;
                }
                array_splice($all, $lo, 0, [$new]);
                return $all;
            }
            $last = $d;
        }
        return $all;
    }

    /**
     * Create a reading. meter_id is auto-resolved to default if not given.
     * device_id is auto-resolved from the meter's device history by date.
     */
    public function create(string $utility, array $input): array
    {
        // v3.14.0 (Tor) — „Stand von der letzten Rechnung“: `previous {date, counter}` ist ein früherer Stand desselben
        // Zählers im selben Aufruf (die Seite „Zählerstände“ schickt ihn mit dem ersten Stand). Er muss vor dem Stand
        // liegen und durchläuft dieselben Prüfungen wie jeder Stand; beide entstehen in einem Stapel (alles oder nichts).
        // Eine Wiederholung mit derselben `client_ref` legt auch den früheren nicht noch einmal an.
        $previous = $this->previousOf($input);
        unset($input['previous']);
        if ($previous !== null) return $this->store->batch(fn(): array => $this->createWithPrevious($utility, $input, $previous));
        // v3.13.0 — ein Stapel (JsonStore::batch): Wirft eine spätere Prüfung (etwa ein unbekannter Beleg), bleibt
        // auch der vorverlegte Einbau des ersten Geräts ungeschrieben. Bisher stand er nach dem 400 in meters.json.
        return $this->store->batch(fn(): array => $this->createNow($utility, $input));
    }

    /**
     * v3.14.0 (Tor) — der Stand und der frühere im selben Stapel; eine Wiederholung (dieselbe `client_ref`) legt keinen
     * zweiten früheren an. Die Antwort ist der Stand mit dem früheren unter `previous`.
     * @param array{date:string, counter:mixed} $previous
     */
    private function createWithPrevious(string $utility, array $input, array $previous): array
    {
        $reading = $this->createNow($utility, $input);
        if (!empty($reading['duplicate'])) return $reading;
        $earlier = $this->createNow($utility, ['meter_id' => $reading['meter_id'], 'date' => $previous['date'], 'counter' => $previous['counter']]);
        return $reading + ['previous' => $earlier];
    }

    /**
     * v3.14.0 (Tor) — `previous` geprüft: ein Objekt mit Datum und Stand, das Datum vor dem des Stands (sonst 400
     * `errors.reading.previousNotEarlier`). Datum und Stand selbst prüft createNow wie bei jedem Stand.
     * @return array{date:string, counter:mixed}|null
     */
    private function previousOf(array $input): ?array
    {
        if (!array_key_exists('previous', $input) || $input['previous'] === null) return null;
        $p = $input['previous'];
        if (!is_array($p) || array_is_list($p)) throw Input::objectExpected('previous');
        $date = $p['date'] ?? null;
        $counter = $p['counter'] ?? null;
        if (!is_string($date) || trim($date) === '' || $counter === null || (is_string($counter) && trim($counter) === '')) {
            throw new LocalizedException('errors.reading.previousInvalid', [], 'previous incomplete');
        }
        $this->assertDate($date);
        $main = is_string($input['date'] ?? null) ? $input['date'] : '';
        if ($main !== '' && $date >= $main) {
            throw new LocalizedException('errors.reading.previousNotEarlier', ['previous' => $date, 'date' => $main], 'previous not earlier');
        }
        return ['date' => $date, 'counter' => $counter];
    }

    private function createNow(string $utility, array $input): array
    {
        if (empty($input['date'])) throw new \InvalidArgumentException($this->i18n->t('errors.reading.dateMissing'));
        if (!array_key_exists('counter', $input)) throw new \InvalidArgumentException($this->i18n->t('errors.reading.counterMissing'));

        // v3.12.0 — Typen an einer Stelle (Support\Input): eine Liste oder ein Objekt statt
        // Text ergab bisher 500 („Array to string conversion“)
        Input::assertTexts($input, ['meter_id', 'note', 'client_ref', 'attachment_id', 'reported_on', 'source']);
        \Energietracker\Support\TextLimits::assert($input, 'readings');   // v3.13.0 (Paket F) — Notiz bis 2000 Zeichen
        $date = (string)Input::text($input, 'date');
        $this->assertDate($date);
        $counter = $this->parseCounter($input['counter']);
        $price = $this->parsePrice($input['price_cents'] ?? null);
        $estimated = $this->parseFlag($input, 'is_estimated');

        $meterId = Input::text($input, 'meter_id', null) ?? $this->meters->defaultId($utility);
        $meter = $this->meters->get($utility, $meterId);
        if (!$meter) throw new \InvalidArgumentException($this->i18n->t('errors.common.meterNotFound', ['id' => $meterId]));
        self::assertCounterMeter($meter);

        // v3.1.0 (Paket H2, FE-32) — Kennung des Geräts für diese Erfassung: Die
        // Offline-Warteschlange sendet nach, und ein zweiter Versuch (zwei Tabs,
        // Verbindung riss nach dem Speichern ab) darf keine zweite Ablesung anlegen.
        $clientRef = null;
        if (isset($input['client_ref']) && $input['client_ref'] !== '') {
            $clientRef = (string)Input::text($input, 'client_ref');
            if (!preg_match(self::CLIENT_REF, $clientRef)) {
                throw new \InvalidArgumentException($this->i18n->t('errors.reading.clientRefInvalid'));
            }
            foreach ($this->list($utility, (string)$meterId) as $existing) {
                if (($existing['client_ref'] ?? null) === $clientRef) return $existing + ['duplicate' => true];
            }
        }

        // v3.15.0 (#111) — Gerät nach Tag und Stand (am Tauschtag kann es der Endstand des alten sein, MeterService::deviceFor)
        $device = MeterService::deviceFor($meter, $date, $counter);
        if (!$device && $this->meters->backdateFirstDevice($utility, (string)$meterId, $date) !== null) {
            // v2.5.3 — Ablesung vor dem Einbau des ersten Geräts: Einbau
            // vorverlegen (s. MeterService::backdateFirstDevice), sonst kam
            // niemand mit seiner Historie in eine Neuinstallation.
            $meter  = $this->meters->get($utility, (string)$meterId) ?? $meter;
            $device = MeterService::deviceFor($meter, $date, $counter);
        }
        if (!$device) {
            throw new \InvalidArgumentException(
                $this->i18n->t('errors.reading.noDevice', ['date' => $date])
            );
        }

        $reading = [
            'id'           => date('Ymd', strtotime($date) ?: time()) . '-' . bin2hex(random_bytes(4)),
            'meter_id'     => $meterId,
            'device_id'    => $device['id'],
            'date'         => $date,
            'counter'      => $counter,
            'price_cents'  => $price,   // v3.12.0 — „12,5“ ist 12,5 (bisher still 12), „abc“ 400 (bisher 0)
            'note'         => (string)Input::text($input, 'note'),
            'is_estimated' => $estimated,
            'is_future'    => $date > date('Y-m-d'),
        ];
        // v2.6.0 — additiv: Herkunft (für /api/health last_ingest) und
        // Verdacht (fallender Stand im Home-Assistant-Push, s. IngestService).
        // Beide nur, wenn gesetzt — bestehende Datensätze bleiben gleich.
        if (in_array($input['source'] ?? null, self::SOURCES, true)) $reading['source'] = $input['source'];
        // v3.12.0 — Merker als Wahrheitswert (parseFlag): „false“ machte einen Stand bisher verdächtig
        // bzw. zu „nur Abrechnung“ (er fiel dann aus den Monatswerten)
        if ($this->parseFlag($input, 'is_suspect')) $reading['is_suspect'] = true;
        // v3.9.0 (ablesung-pruefen) — ein Stand von der Rechnung, der die Monatswerte nicht prägen soll
        if ($this->parseFlag($input, 'is_billing_only')) $reading['is_billing_only'] = true;
        // v3.11.0 (F1035, A5) — an den Versorger gemeldet am (optional, nur wenn gesetzt)
        if (($rep = $this->reportedOn($input)) !== null) $reading['reported_on'] = $rep;
        if ($clientRef !== null) $reading['client_ref'] = $clientRef;
        // v3.15.0 (B-12, E22) — Uhrzeit des Werts beim Push um Mitternacht (optional, nur wenn gesetzt)
        if (($tod = self::timeOfDay($input)) !== null) $reading['time_of_day'] = $tod;
        // v3.1.0 (Paket H2, MKT-08) — Foto des Zählerstands als Beleg
        if (!empty($input['attachment_id'])) {
            AttachmentService::link($this->store, (string)$input['attachment_id'], 'reading_photo',
                ['type' => 'reading', 'utility' => $utility, 'id' => $reading['id']]);
            $reading['attachment_id'] = (string)$input['attachment_id'];
        }

        $all = \Energietracker\Support\FieldRules::stored($this->store, "$utility/readings.json", 'readings');   // v3.13.0 (K2d) — dasselbe gelesene Array wie die Sicht
        if (!is_array($all)) $all = [];
        $ordered = $this->isOrdered($all);
        $prevLast = self::lastRealDate($all, (string)$meterId, $ordered);   // v3.4.0 (F1024)
        $all[] = $reading;
        $all = self::byDate($all, $ordered);   // v3.13.0 (K2d) — auch neben einem Altwert
        $this->store->write("$utility/readings.json", $all);
        $this->ordered = $all;
        if ($this->activity !== null && empty($reading['is_suspect']) && !$reading['is_future']) {
            $this->activity->readingRecorded($utility, $meter, $date, $prevLast);
        }
        return $reading;
    }

    public function update(string $utility, string $id, array $input): array
    {
        // v3.13.0 — ein Stapel wie create(): Beleg und vorverlegter Einbau nur, wenn alles gelingt
        return $this->store->batch(fn(): array => $this->updateNow($utility, $id, $input));
    }

    private function updateNow(string $utility, string $id, array $input): array
    {
        // v3.12.0 — dieselben Prüfungen wie beim Anlegen: Typen, Datum mit Jahresbereich,
        // Preis mit Dezimalkomma, „geschätzt“ als Wahrheitswert
        Input::assertTexts($input, ['date', 'meter_id', 'note', 'attachment_id', 'reported_on', 'source']);
        \Energietracker\Support\TextLimits::assert($input, 'readings');   // v3.13.0 (Paket F)
        if (array_key_exists('date', $input)) $this->assertDate((string)Input::text($input, 'date'));
        if (array_key_exists('counter', $input)) $input['counter'] = $this->parseCounter($input['counter']);
        if (array_key_exists('price_cents', $input)) $input['price_cents'] = $this->parsePrice($input['price_cents']);
        foreach (['is_estimated', 'is_suspect', 'is_verified', 'is_billing_only'] as $flag) {
            if (array_key_exists($flag, $input)) $input[$flag] = $this->parseFlag($input, $flag);
        }
        if (array_key_exists('note', $input)) $input['note'] = (string)Input::text($input, 'note');
        // v3.1.0 (H3) — umhängen nur auf einen Zähler mit Zählerständen
        // v3.12.0 — und nur auf einen Zähler, den es in dieser Verbrauchsart gibt: Bisher hing
        // ein PATCH die Ablesung auch an einen unbekannten oder artfremden Zähler (200), danach
        // fiel sie aus allen Auswertungen. Dieselbe Prüfung wie beim Anlegen.
        if (array_key_exists('meter_id', $input)) {
            $target = $this->meters->get($utility, (string)Input::text($input, 'meter_id'));
            if ($target === null) {
                throw new \InvalidArgumentException($this->i18n->t('errors.common.meterNotFound', ['id' => (string)Input::text($input, 'meter_id')]));
            }
            self::assertCounterMeter($target);
            $input['meter_id'] = (string)$target['id'];
        }

        $all = \Energietracker\Support\FieldRules::stored($this->store, "$utility/readings.json", 'readings');   // v3.13.0 (K2d) — dasselbe gelesene Array wie die Sicht
        if (!is_array($all)) $all = [];
        $found = null;
        $ordered = $this->isOrdered($all);
        $backdated = null;   // v3.15.0 (#111) — der Zähler, dessen erstes Gerät die Änderung vorverlegt hat
        foreach ($all as $at => $row) {
            if (($row['id'] ?? null) !== $id) continue;
            $r = &$all[$at];   // v3.15.1 (#160) — nur diese Zeile als Verweis, nicht jede davor
            $before = $r;
            $counterChanged = array_key_exists('counter', $input) && (float)$input['counter'] !== (float)($r['counter'] ?? 0);
            foreach (['date', 'counter', 'price_cents', 'note', 'is_estimated', 'meter_id'] as $f) {
                if (!array_key_exists($f, $input)) continue;
                if ($f === 'counter') $r['counter'] = (float)$input['counter'];
                elseif ($f === 'price_cents') $r['price_cents'] = $input['price_cents'];   // parsePrice() oben
                elseif ($f === 'is_estimated') $r['is_estimated'] = $input['is_estimated'] === true;   // oben nach der einen Regel gelesen (parseFlag)
                else $r[$f] = $input[$f];
            }
            // v2.6.0 — Verdacht: ausdrücklich gesetzt oder bestätigt; wer den
            // Stand selbst korrigiert, hat ihn damit ebenfalls geklärt.
            if (array_key_exists('is_suspect', $input)) {
                if (!empty($input['is_suspect'])) $r['is_suspect'] = true; else unset($r['is_suspect']);
            } elseif ($counterChanged) {
                unset($r['is_suspect']);
            }
            if (in_array($input['source'] ?? null, self::SOURCES, true)) $r['source'] = $input['source'];
            // v3.11.0 (F1035, A5) — gemeldet am: setzen, ändern, leer entfernt
            if (array_key_exists('reported_on', $input)) {
                $rep = $this->reportedOn($input);
                if ($rep === null) unset($r['reported_on']); else $r['reported_on'] = $rep;
            }
            // v3.9.0 (ablesung-pruefen) — „Stand ist richtig“ (`is_verified`: die Prüfung fragt
            // nie wieder) und „nur für die Abrechnung“ (`is_billing_only`: Rechnung und Saldo
            // rechnen mit dem Stand, die Monatswerte überspringen ihn). Nur gespeichert, wenn
            // gesetzt. Wer Stand oder Datum ändert, hat die Bestätigung damit überholt.
            $dateChanged = array_key_exists('date', $input) && (string)$input['date'] !== (string)($before['date'] ?? '');
            foreach (['is_verified', 'is_billing_only'] as $flag) {
                if (!array_key_exists($flag, $input)) continue;
                if (!empty($input[$flag])) $r[$flag] = true; else unset($r[$flag]);
            }
            if (!array_key_exists('is_verified', $input) && ($counterChanged || $dateChanged)) unset($r['is_verified']);
            // v3.15.0 (B-12) — die Uhrzeit gehört zum Wert: mitgeschickt setzen (leer entfernt), sonst mit einem anderen Stand
            // oder Tag weg (sonst stünde 00:00 an einem Wert von 14 Uhr)
            if (array_key_exists('time_of_day', $input)) {
                $tod = self::timeOfDay($input);
                if ($tod === null) unset($r['time_of_day']); else $r['time_of_day'] = $tod;
            } elseif ($counterChanged || $dateChanged) {
                unset($r['time_of_day']);
            }
            // v3.1.0 (Paket H2) — Foto setzen, ersetzen oder entfernen
            if (array_key_exists('attachment_id', $input) && ($input['attachment_id'] ?? null) !== ($r['attachment_id'] ?? null)) {
                if (!empty($r['attachment_id'])) AttachmentService::unlinkRef($this->store, 'reading', (string)$r['id']);
                if (!empty($input['attachment_id'])) {
                    AttachmentService::link($this->store, (string)$input['attachment_id'], 'reading_photo',
                        ['type' => 'reading', 'utility' => $utility, 'id' => (string)$r['id']]);
                    $r['attachment_id'] = (string)$input['attachment_id'];
                } else {
                    unset($r['attachment_id']);
                }
            }
            // v3.15.0 (#113, E77) — Jeder Handgriff einer Person an einem Stand aus Home Assistant macht ihn zu ihrem Stand:
            // Merker `edited` (bleibt, auch nach einem weiteren Push am selben Tag), wenn sich ein Feld aus HANDLED ändert.
            // Nicht beim Ingest selbst und den anderen Wegen, die eine Herkunft mitschicken. „Stand ist richtig“ und „Nur für
            // die Abrechnung“ liest editedByPerson direkt (Rückgängig nimmt sie zurück).
            if (($before['source'] ?? null) === 'ingest' && !in_array($input['source'] ?? null, self::SOURCES, true)
                && self::handled($before, $r)) $r['edited'] = true;
            // Recompute device_id from date — v3.15.0 (#111): und am Tauschtag aus dem Stand (MeterService::deviceFor)
            $meter = $this->meters->get($utility, $r['meter_id']);
            if ($meter) {
                $d = MeterService::deviceFor($meter, (string)$r['date'], $r['counter'] ?? null);
                if (!$d && $this->meters->backdateFirstDevice($utility, (string)$r['meter_id'], (string)$r['date']) !== null) {
                    $meter = $this->meters->get($utility, $r['meter_id']) ?? $meter;
                    $d = MeterService::deviceFor($meter, (string)$r['date'], $r['counter'] ?? null);
                    $backdated = $meter;
                }
                $r['device_id'] = $d['id'] ?? $r['device_id'];
            }
            $r['is_future'] = ($r['date'] ?? '') > date('Y-m-d');
            $found = $r;
            break;
        }
        unset($r);
        if (!$found) throw new NotFoundException($this->i18n->t('errors.reading.notFound'));
        // v3.15.0 (#111) — Der vorverlegte Einbau hat die Ablesungen des Zählers neu zugeordnet (backdateFirstDevice); diese
        // Liste ist älter und überdeckte das beim Schreiben. Dieselbe Zuordnung hier (die eben geänderte passt schon).
        if ($backdated !== null) [$all] = MeterService::alignReadings([$backdated], $all);
        // v3.9.0 (ablesung-pruefen, Skeptiker M1) — doppelt eingetragene Stände (derselbe Zähler,
        // Tag und Stand) bekommen „Stand ist richtig“ und „nur für die Abrechnung“ gemeinsam.
        // Sonst rechnet der Zwilling in den Monatswerten weiter, und die Prüfung meldet denselben
        // Tag sofort neu.
        $flags = array_intersect_key($input, ['is_verified' => true, 'is_billing_only' => true]);
        if ($flags !== []) {
            $same = sprintf('%.6f', (float)($found['counter'] ?? 0));
            foreach ($all as &$t) {
                if (($t['id'] ?? null) === $id || ($t['meter_id'] ?? null) !== ($found['meter_id'] ?? null)
                    || ($t['date'] ?? null) !== ($found['date'] ?? null) || sprintf('%.6f', (float)($t['counter'] ?? 0)) !== $same) continue;
                foreach ($flags as $flag => $v) if (!empty($v)) $t[$flag] = true; else unset($t[$flag]);
            }
            unset($t);
        }
        if (!$ordered || array_key_exists('date', $input)) $all = self::byDate($all);   // v3.13.0 (K2d) — auch neben einem Altwert
        $this->store->write("$utility/readings.json", $all);
        $this->ordered = $all;
        return $found;
    }

    /**
     * v2.6.0 — Viele Ablesungen eines Zählers in EINEM Schreibvorgang
     * (CSV-Import). Bisher las, sortierte und schrieb jede Zeile die ganze
     * readings.json: 2.000 Zeilen dauerten 4 s, ein Mehrjahres-Import brach an
     * max_execution_time mittendrin ab. Gleiche Regeln wie create()/update():
     * gleiches Datum → überschreiben, Datum und Stand geprüft, Gerät je Datum.
     * v3.15.1 (#141) — überschrieben wird der Stand, zu dem die Zeile gehört (DaySlots): am Tauschtag der desselben Geräts,
     * neben einem Stand „nur für die Abrechnung“ der eigene. Bis v3.15.0 war es immer der letzte des Tages.
     *
     * @param list<array<string,mixed>> $rows je Zeile date, counter, note?,
     *        is_estimated?, line? (Zeilennummer für die Meldung); seit v3.12/v3.13 price_cents?, is_billing_only?,
     *        is_verified?, reported_on?; v3.15.0 (P6) is_future? (nur true wirkt); v3.15.0 (E44) time_of_day? (`HH:MM`,
     *        leer entfernt sie)
     * @return array{imported:int,overwritten:int,skipped:int,errors:list<string>}
     */
    public function upsertMany(string $utility, string $meterId, array $rows, ?string $source = 'csv'): array
    {
        $meter = $this->meters->get($utility, $meterId);
        if (!$meter) throw new NotFoundException($this->i18n->t('errors.common.meterNotFound', ['id' => $meterId]));
        self::assertCounterMeter($meter);

        // Erstes Gerät ggf. einmal vorverlegen (s. create()).
        $dates = array_filter(array_map(fn($r) => (string)($r['date'] ?? ''), $rows), [Dates::class, 'isIsoDate']);
        if ($dates !== []) {
            $earliest = min($dates);
            if (!$this->meters->deviceOnDate($meter, $earliest)
                && $this->meters->backdateFirstDevice($utility, $meterId, $earliest) !== null) {
                $meter = $this->meters->get($utility, $meterId) ?? $meter;
            }
        }

        $all = \Energietracker\Support\FieldRules::stored($this->store, "$utility/readings.json", 'readings');   // v3.13.0 (K2d) — dasselbe gelesene Array wie die Sicht
        if (!is_array($all)) $all = [];
        $slots = new \Energietracker\Support\DaySlots($meter, array_filter($rows, fn($r) => is_string($r['date'] ?? null)));
        foreach ($all as $idx => $r) {
            // v3.13.0 (K2d) — nur ein Tag als Text ist ein Schlüssel (eine Liste aus einer älteren Version brach den Import)
            if (($r['meter_id'] ?? null) === $meterId && self::dateKey($r) !== '') $slots->put($r, $idx);
        }

        $imported = $overwritten = $skipped = 0;
        $errors = [];
        $today = date('Y-m-d');
        $prevLast = self::lastRealDate($all, $meterId);   // v3.4.0 (F1024)
        $newest = null;
        foreach ($rows as $i => $row) {
            $line = (int)($row['line'] ?? $i + 1);
            try {
                $date = (string)($row['date'] ?? '');
                $this->assertDate($date);
                $counter = $this->parseCounter($row['counter'] ?? null);
                \Energietracker\Support\TextLimits::assert($row, 'readings');   // v3.13.0 (Paket F) — Notiz, auch evcc und Portale
                // v3.13.0 (K2d) — „gemeldet am“ aus dem CSV wie beim Anlegen: ein Tag im Eingabebereich
                if (is_string($row['reported_on'] ?? null) && $row['reported_on'] !== '') $this->assertDate($row['reported_on']);
                $device = MeterService::deviceFor($meter, $date, $counter);   // v3.15.0 (#111) — Tag und Stand
                if (!$device) {
                    throw new \InvalidArgumentException($this->i18n->t('errors.reading.noDevice', ['date' => $date]));
                }
            } catch (\InvalidArgumentException $e) {
                $skipped++;
                $msg = $e instanceof LocalizedException ? $this->i18n->t($e->key, $e->params) : $e->getMessage();
                $errors[] = $this->i18n->t('errors.import.rowError', ['line' => $line, 'message' => $msg]);
                continue;
            }
            $fields = [
                'device_id'    => $device['id'],
                'counter'      => $counter,
                'note'         => is_scalar($row['note'] ?? null) ? (string)$row['note'] : '',
                'is_estimated' => !empty($row['is_estimated']),
                // v3.15.0 (P6, E27) — künftig ist ein Tag nach heute oder eine Zeile, die es sagt (`is_future` true, der
                // Merker der eigenen Datei): Ein vorgemerkter Stand, dessen Tag in der Quelle schon vorbei ist, bleibt
                // ausgeschlossen. Ohne den Schlüssel wie bisher nur der Tag.
                'is_future'    => $date > $today || ($row['is_future'] ?? null) === true,
            ];
            // v3.12.0 — Preis nur, wenn die Zeile einen trägt (CSV mit Preisspalte); sonst bleibt er
            if (isset($row['price_cents']) && is_numeric($row['price_cents'])) $fields['price_cents'] = (float)$row['price_cents'];
            // v3.13.0 (K2d) — Merker aus dem CSV (verlustfreie Rundreise): nur, wenn die Datei die Spalte hat; gesetzt
            // wie beim Anlegen nur, wenn ja (bzw. ein Tag), sonst entfernt
            $marks = array_intersect_key($row, ['is_billing_only' => true, 'is_verified' => true, 'reported_on' => true]);
            // v3.15.0 (E44) — Uhrzeit aus dem CSV (Spalte „Uhrzeit“ des eigenen Exports): nur, wenn die Zeile den Schlüssel
            // trägt; `HH:MM` setzt sie, leer entfernt sie, eine andere Form zählt wie ohne den Schlüssel. Ohne ihn wie bisher
            // (ein anderer Stand nimmt die Uhrzeit weg)
            $tod = array_key_exists('time_of_day', $row) ? (is_string($row['time_of_day']) ? $row['time_of_day'] : '') : null;
            if ($tod !== null && $tod !== '' && preg_match(\Energietracker\Support\FieldRules::TIME_PATTERN, $tod) !== 1) $tod = null;
            $withMarks = function (array $r) use ($marks, $tod): array {
                foreach ($marks as $f => $v) {
                    if ($f === 'reported_on' ? (is_string($v) && $v !== '') : $v === true) $r[$f] = $f === 'reported_on' ? $v : true;
                    else unset($r[$f]);
                }
                if ($tod === '') unset($r['time_of_day']);
                elseif ($tod !== null) $r['time_of_day'] = $tod;
                return $r;
            };
            $at = $slots->get($row);
            if ($at !== null) {
                $r = $all[$at];
                unset($r['is_suspect']);
                // v3.9.0 (ablesung-pruefen) — ein anderer Stand ist nicht mehr der bestätigte
                if ((float)($r['counter'] ?? 0) !== $counter) unset($r['is_verified']);
                // v3.15.0 (B-12) — und nicht mehr der Wert zur gespeicherten Uhrzeit des Pushs
                if ((float)($r['counter'] ?? 0) !== $counter) unset($r['time_of_day']);
                // v3.15.0 (#118) — ein anderer Stand ist der des Imports: dessen Herkunft (ohne Herkunft wie von Hand) und
                // kein Merker eines bearbeiteten Stands aus Home Assistant mehr; derselbe Stand bleibt, wie er ist
                if ((float)($r['counter'] ?? 0) !== $counter) {
                    if (in_array($source, self::SOURCES, true)) $r['source'] = $source; else unset($r['source']);
                    unset($r['edited']);
                }
                $all[$at] = $withMarks(array_merge($r, $fields));
                $slots->put($row, $at);
                $overwritten++;
            } else {
                $new = $withMarks(array_merge(['id' => date('Ymd', strtotime($date) ?: time()) . '-' . bin2hex(random_bytes(4)),
                        'meter_id' => $meterId, 'date' => $date, 'price_cents' => null], $fields));
                if (in_array($source, self::SOURCES, true)) $new['source'] = $source;
                $all[] = $new;
                $slots->put($row, array_key_last($all));
                $imported++;
                // v3.15.0 (P6) — ein vorgemerkter Stand ist keine neue Ablesung (ohne den Merker wie bisher: bis heute)
                if (!$fields['is_future'] && ($newest === null || $date > $newest)) $newest = $date;
            }
        }

        if ($imported + $overwritten > 0) {
            $all = array_values($all);
            usort($all, fn($a, $b) => strcmp(self::dateKey($a), self::dateKey($b)));   // v3.13.0 (K2d) — auch neben einem Altwert
            $this->store->write("$utility/readings.json", $all);
            // v3.4.0 (F1024) — einmal je Import, mit dem neuesten neuen Stand
            if ($this->activity !== null && $newest !== null) $this->activity->readingRecorded($utility, $meter, $newest, $prevLast);
        }
        return ['imported' => $imported, 'overwritten' => $overwritten, 'skipped' => $skipped, 'errors' => $errors];
    }

    public function delete(string $utility, string $id): void
    {
        $all = \Energietracker\Support\FieldRules::stored($this->store, "$utility/readings.json", 'readings');   // v3.13.0 (K2d) — dasselbe gelesene Array wie die Sicht
        if (!is_array($all)) $all = [];
        $kept = array_values(array_filter($all, fn($r) => ($r['id'] ?? null) !== $id));
        if (count($kept) === count($all)) throw new NotFoundException($this->i18n->t('errors.reading.notFound'));
        $this->store->write("$utility/readings.json", $kept);
        // v3.1.0 — ein Foto bleibt 24 h erhalten („Rückgängig"), dann räumt es der Belege-Dienst auf
        AttachmentService::unlinkRef($this->store, 'reading', $id);
    }

    /**
     * v1.6.0 — Aggregat für den zentralen Zählerstand-Erfassungs-View.
     *
     * Liefert ALLE aktiven Zähler der Utilities, die mit kumulativen
     * Zählerständen arbeiten (Gas/Strom/Wasser/Fernwärme), zusammen mit
     * jeweils der letzten realen (nicht-geplanten) Ablesung. Delivery-
     * Utilities (Heizöl/Pellets) sind absichtlich ausgeschlossen — dort
     * gibt es keine Ablesungen, sondern Lieferungen.
     *
     * Designziel: ein einziger Roundtrip, damit die mobile Vor-Ort-
     * Erfassung mit minimalem API-Verkehr startet. Speichern erfolgt
     * danach pro Zeile über die bestehende POST-Route.
     *
     * @param string[] $activeUtilities Whitelist aktiver Utilities aus
     *                                   settings.json. Inaktive werden
     *                                   ohnehin in der UI nicht angezeigt.
     * @return list<array{
     *   utility:string, utility_label:string, utility_icon:string,
     *   consumption_unit:string, color:string,
     *   meter_id:string, meter_name:string, meter_icon:string,
     *   meter_notes:string, active_device_id:?string,
     *   last_reading:?array{date:string, counter:float, is_estimated:bool, id:string, device_id:?string},
     *   expected_next_min:?float, typical_per_day:?float, suspect_count:int,
     *   reading_count:int
     * }>
     */
    public function overview(array $activeUtilities): array
    {
        $rows = [];
        foreach (Utilities::all() as $utility) {
            $key = (string)($utility['key'] ?? '');
            if ($key === '') continue;
            // Nur kumulative Utilities (Zählerstand-Modell)
            if (!Utilities::isCumulative($key)) continue;
            // Nur aktivierte Utilities einbeziehen
            if (!empty($activeUtilities) && !in_array($key, $activeUtilities, true)) continue;

            $meters = $this->meters->list($key);
            foreach ($meters as $m) {
                if (!MeterService::inService($m)) continue;   // v2.9.0: außer Betrieb nicht in der Erfassung

                // Letzte reale Ablesung (geplante is_future ausschließen)
                // v2.6.0 — verdächtige Stände ebenfalls: Ein Home-Assistant-
                // Push mit 0 wäre sonst der „letzte Stand" der Erfassung.
                $readings = $this->list($key, (string)$m['id']);
                $real = array_values(array_filter(
                    $readings,
                    fn($r) => empty($r['is_future']) && empty($r['is_suspect'])
                ));
                $last = !empty($real) ? end($real) : null;
                $suspects = count(array_filter($readings, fn($r) => !empty($r['is_suspect'])));

                $rows[] = [
                    'utility'           => $key,
                    // v2.2.0 — lokalisiert; vorher stand hier das deutsche
                    // SSOT-Label und erschien so in der Zählerstand-Erfassung,
                    // der Haupteingabemaske, auch bei anderer Sprache.
                    'utility_label'     => $this->i18n->utilityLabel($key),
                    'utility_icon'      => (string)($utility['icon']  ?? ''),
                    // v2.4.2 — GitHub #21: Der ZÄHLERSTAND steht in `unit`
                    // (Gas: m³), der VERBRAUCH in `consumption_unit` (Gas:
                    // kWh). Die Erfassungsmaske bekam bisher nur Letzteres
                    // und beschriftete damit das Zählerstand-Feld — Gas
                    // stand als „kWh" da, gespeichert und gerechnet wurde
                    // aber immer in m³.
                    'unit'              => (string)($utility['unit'] ?? ''),
                    'consumption_unit'  => (string)($utility['consumption_unit'] ?? ''),
                    'color'             => (string)($utility['color'] ?? ''),
                    'meter_id'          => (string)$m['id'],
                    'meter_name'        => (string)($m['name'] ?? $m['id']),
                    'meter_icon'        => (string)($m['icon'] ?? ''),
                    'meter_notes'       => (string)($m['notes'] ?? ''),
                    'active_device_id'  => $this->activeDeviceId($m),
                    'last_reading'      => $last !== null ? [
                        'date'         => (string)($last['date'] ?? ''),
                        'counter'      => (float)($last['counter'] ?? 0),
                        'is_estimated' => (bool)($last['is_estimated'] ?? false),
                        // v2.6.0 — additiv: „schon ein Stand heute → ersetzen"
                        // und „anderes Gerät → kein Rückgang"
                        'id'           => (string)($last['id'] ?? ''),
                        'device_id'    => $last['device_id'] ?? null,
                    ] : null,
                    'expected_next_min' => $last !== null ? (float)$last['counter'] : null,
                    // v2.6.0 — für die Rückfrage bei ungewöhnlichem Sprung
                    'typical_per_day'   => $this->typicalPerDay($real),
                    'suspect_count'     => $suspects,
                    // v2.13.0 — Erste-Schritte-Liste: Verbrauch entsteht erst ab zwei Ständen
                    'reading_count'     => count($real),
                    // v3.1.0 (H3, B2/B9) — Erfassungsart, letzter Zeitraum, Rolle (additiv)
                    'capture'           => (string)($m['capture'] ?? 'counter'),
                    'last_period'       => $this->lastPeriod($key, (string)$m['id']),
                    'role'              => Utilities::roleOf($key, $m),
                    // v3.9.0 (L18, additiv) — Beginn der Daten: erste echte Ablesung, sonst der
                    // Einbau des ersten Geräts (Tanks, Zeiträume); für die Jahreswahl des Berichts
                    'first_date'        => !empty($real) ? (string)($real[0]['date'] ?? '') : ((string)($m['devices'][0]['installed_on'] ?? $m['created_at'] ?? '') ?: null),
                ];
            }
        }
        return $rows;
    }

    /** v3.1.0 (H3, B2) — letzter Zeitraum eines Zählers mit Verbrauch je Zeitraum, sonst null. */
    private function lastPeriod(string $utility, string $meterId): ?array
    {
        $last = null;
        // v3.13.0 (K2d) — wie die Rechnung (Support\FieldRules::view): ein unbrauchbarer Zeitraum ist nicht der letzte
        $all = \Energietracker\Support\FieldRules::view($this->store, "$utility/periods.json", 'periods')[0];
        foreach ($all as $p) {
            if (!is_array($p) || ($p['meter_id'] ?? null) !== $meterId) continue;
            if ($last === null || (string)$p['to'] > (string)$last['to']) $last = $p;
        }
        return $last === null ? null : ['id' => (string)$last['id'], 'from' => (string)$last['from'], 'to' => (string)$last['to'],
            'value' => (float)($last['value'] ?? 0), 'value_unit' => (string)($last['value_unit'] ?? 'consumption')];
    }

    /**
     * v2.6.0 — typischer Tagesverbrauch aus den letzten Intervallen desselben
     * Geräts: Median, also robust gegen einen einzelnen Ausreißer. Grundlage
     * der Rückfrage „Das wären 400 kWh/Tag, üblich sind 8" in der Erfassung.
     * Null, solange weniger als zwei Intervalle vorliegen.
     *
     * @param array<int,array<string,mixed>> $readings nach Datum sortiert
     */
    public function typicalPerDay(array $readings): ?float
    {
        $rates = [];
        for ($i = count($readings) - 1; $i > 0 && count($rates) < 10; $i--) {
            $a = $readings[$i - 1];
            $b = $readings[$i];
            if (($a['device_id'] ?? null) !== ($b['device_id'] ?? null)) continue;
            if (!Dates::isIsoDate($a['date'] ?? null) || !Dates::isIsoDate($b['date'] ?? null)) continue;
            $days = (int)round((strtotime($b['date']) - strtotime($a['date'])) / 86400);
            $diff = (float)($b['counter'] ?? 0) - (float)($a['counter'] ?? 0);
            if ($days >= 1 && $diff >= 0) $rates[] = $diff / $days;
        }
        if (count($rates) < 2) return null;
        sort($rates);
        $n = count($rates);
        $median = $n % 2 ? $rates[intdiv($n, 2)] : ($rates[$n / 2 - 1] + $rates[$n / 2]) / 2;
        return round($median, 4);
    }

    /** v3.12.0 (F1037) — Tagesverbrauch über dem Dreifachen des typischen: Rückfrage (wie lib/plausibility.js JUMP_FACTOR). */
    public const JUMP_FACTOR = 3;

    /**
     * v3.12.0 (F1037) — Rückfragen zu einem neuen Stand, dieselbe Regel wie
     * `checkReading()` in public/js/lib/plausibility.js (gemeinsame Probe:
     * tests/fixtures/reading-plausibility.json). Nichts davon blockiert:
     *   lower      kleiner als der vorige Stand (Zählertausch nicht erfasst?)
     *   jump       Tagesverbrauch seit dem vorigen Stand > JUMP_FACTOR × typisch
     *   magnitude  mindestens zehnmal der vorige Stand, solange kein typischer
     *              Tagesverbrauch bekannt ist („Komma vergessen“)
     * v3.12.0 (Skeptiker M7) — dazu:
     *   higher_than_next  größer als der nächste Stand desselben Geräts: Die Verbrauchsrechnung
     *                     ließe den Stand als Ausreißer stillschweigend aus (`$next`, `$nextDeviceChanged`)
     * Ein Gerätetausch zwischen beiden Ständen erklärt Rückgang und Sprung.
     * Datum in der Zukunft und „schon ein Stand an dem Tag“ prüft der Aufrufer.
     *
     * v3.13.0 (#65) — `$expected`: die Erwartung nach dem Wetter für genau diesen Abstand
     * (ReadingCheckService::expectationFor, `from` = Datum des vorigen Stands, `to` = `$date`). Mit
     * `basis` ersetzt sie den typischen Tagesverbrauch: Sprung, wenn die Menge seit dem vorigen Stand
     * über `high` liegt; ist `high` null (kälter als alles bisher, die Höhe offen), nur „Komma
     * vergessen“. Ohne `basis` oder für einen anderen Abstand gilt die alte Regel.
     *
     * @param array{date:string, counter:float|int}|null $prev voriger echter Stand (vor `$date`)
     * @param array{date:string, counter:float|int}|null $next nächster echter Stand (nach `$date`)
     * @param array{basis:?string, from:string, to:string, expected:?float, high:?float}|null $expected
     * @return list<array{type:string, last?:float, per_day?:float, typical?:float, next?:float, amount?:float, expected?:float, basis?:string}>
     */
    public static function plausibilityIssues(float $value, string $date, ?array $prev, ?float $typical, bool $deviceChanged = false,
                                              ?array $next = null, bool $nextDeviceChanged = false, ?array $expected = null): array
    {
        $out = [];
        if ($prev !== null && (string)$prev['date'] < $date && !$deviceChanged) {
            $last = (float)$prev['counter'];
            $days = (int)round((strtotime($date . 'T00:00:00Z') - strtotime((string)$prev['date'] . 'T00:00:00Z')) / 86400);
            $w = $expected !== null && !empty($expected['basis']) && (string)($expected['from'] ?? '') === (string)$prev['date']
                && (string)($expected['to'] ?? '') === $date ? $expected : null;
            if ($value < $last) $out[] = ['type' => 'lower', 'last' => $last];
            elseif ($w !== null) {
                if (isset($w['high']) && is_numeric($w['high'])) {
                    $amount = $value - $last;
                    if ($days >= 1 && $amount > (float)$w['high']) {
                        $e = (float)($w['expected'] ?? 0);
                        $out[] = ['type' => 'jump', 'per_day' => $amount / $days, 'typical' => $e / $days,
                                  'amount' => $amount, 'expected' => $e, 'basis' => (string)$w['basis']];
                    }
                } elseif ($last >= 10 && $value >= $last * 10) {
                    $out[] = ['type' => 'magnitude', 'last' => $last];
                }
            } elseif ($typical !== null && $typical > 0 && $days >= 1 && ($value - $last) / $days > self::JUMP_FACTOR * $typical) {
                $out[] = ['type' => 'jump', 'per_day' => ($value - $last) / $days, 'typical' => $typical];
            } elseif (!($typical !== null && $typical > 0) && $last >= 10 && $value >= $last * 10) {
                $out[] = ['type' => 'magnitude', 'last' => $last];
            }
        }
        if ($next !== null && $date < (string)$next['date'] && !$nextDeviceChanged && $value > (float)$next['counter']) {
            $out[] = ['type' => 'higher_than_next', 'next' => (float)$next['counter']];
        }
        return $out;
    }

    /**
     * v3.12.0 (Skeptiker M7) — Rückfragen zu einem Stand gegen die echten Stände des Zählers:
     * voriger und nächster Stand, Gerätetausch dazwischen, typischer Tagesverbrauch. Für den
     * Vorschlag einer KI und noch einmal beim Übernehmen (ein Vorschlag kann lange warten).
     * v3.13.0 (#65, Paket K1) — mit `$checks` nach dem Wetter wie die Erfassung: die Erwartung für genau den
     * Abstand voriger Stand → `$date` (ReadingCheckService::expectationFor, Stand der Daten `$today`) geht als
     * `$expected` an plausibilityIssues(). Ein Stand am selben Tag (etwa aus derselben Rechnung von Hand
     * erfasst) bestimmt sie nicht mit (Lektion 46). Als Parameter, nicht im Konstruktor: ReadingCheckService
     * hängt selbst an diesem Dienst. Ohne `$checks` die bisherige Regel. `expected`: die Erwartung oder null.
     *
     * @param array<string,mixed> $meter
     * @return array{issues: list<array<string,mixed>>, prev: ?array<string,mixed>, next: ?array<string,mixed>, typical: ?float, device_changed: bool, real: list<array<string,mixed>>, expected: ?array<string,mixed>}
     */
    public function plausibilityFor(string $utility, array $meter, string $date, float $value, ?ReadingCheckService $checks = null, ?string $today = null): array
    {
        $real = array_values(array_filter($this->list($utility, (string)$meter['id']), fn($r) => empty($r['is_future']) && empty($r['is_suspect'])
            && is_numeric($r['counter'] ?? null) && Dates::isIsoDate($r['date'] ?? null)));
        $prev = null; $next = null;
        foreach ($real as $r) {
            if ($r['date'] < $date) $prev = $r;
            elseif ($r['date'] > $date && $next === null) $next = $r;
        }
        // v3.15.0 (#111) — Gerätetausch dazwischen: die beiden Stände gehören verschiedenen Geräten, nach Tag und Stand wie
        // beim Speichern (MeterService::changesDevice). Bis v3.14 hieß das „ein Einbau im Abstand“; der Endstand des
        // alten Zählers am Tauschtag galt damit als neues Gerät, und der erste Stand des neuen fragte „niedriger?“.
        $mine = ['date' => $date, 'counter' => $value];
        $swapped = $prev !== null && MeterService::changesDevice($meter, $prev, $mine);
        $swappedNext = $next !== null && MeterService::changesDevice($meter, $mine, $next);
        $typical = $this->typicalPerDay($real);
        $expected = null;
        if ($checks !== null && $prev !== null && !$swapped) {
            $same = null;
            foreach ($real as $r) if ($r['date'] === $date && (string)($r['id'] ?? '') !== '') { $same = (string)$r['id']; break; }
            $expected = $checks->expectationFor($utility, $meter, (string)$prev['date'], $date, $same, $today);
        }
        return ['issues' => self::plausibilityIssues($value, $date, $prev, $typical, $swapped, $next, $swappedNext, $expected), 'prev' => $prev, 'next' => $next,
                'typical' => $typical, 'device_changed' => $swapped, 'real' => $real, 'expected' => $expected];
    }

    /**
     * v3.15.0 (B-12, E22) — Uhrzeit des Werts (`time_of_day`, `HH:MM` Ortszeit), die der Ingest mit `"day": "midnight"`
     * mitschreibt: Daran wählt er im Fenster um Mitternacht den Push, der ihr am nächsten liegt. Leer: keine; anderes →
     * 400 nach der Regel 'time' (FieldRules).
     */
    private static function timeOfDay(array $input): ?string
    {
        $v = $input['time_of_day'] ?? null;
        if ($v === null || $v === '') return null;
        if (($k = \Energietracker\Support\FieldRules::problem('time', $v)) !== null) {
            throw \Energietracker\Support\FieldRules::error($k, 'time_of_day', $v, 'time');
        }
        return (string)$v;
    }

    /**
     * v3.15.0 (B-12) — Ein Push um Mitternacht vor 0 Uhr legt den Stand des Tags an, der um Mitternacht beginnt; beim
     * Anlegen liegt dieser Tag noch in der Zukunft, `is_future` steht dann auf ja und bliebe so (die Rechnung liest den
     * Merker). Ist sein Tag erreicht, ist er ein gemessener Stand: der nächste Push desselben Zählers nimmt den Merker
     * zurück. Nur Stände aus dem Ingest mit Uhrzeit; ein vorgemerkter Stand von Hand oder aus einer Datei bleibt.
     *
     * @return int Zahl der Stände, die jetzt zählen
     */
    public function settleMidnight(string $utility, string $meterId, ?string $today = null): int
    {
        $today ??= date('Y-m-d');
        $all = \Energietracker\Support\FieldRules::stored($this->store, "$utility/readings.json", 'readings');
        if (!is_array($all)) return 0;
        $n = 0;
        foreach ($all as $i => $r) {
            if (!is_array($r) || ($r['meter_id'] ?? null) !== $meterId || empty($r['is_future']) || ($r['source'] ?? null) !== 'ingest'
                || !is_string($r['time_of_day'] ?? null) || !is_string($r['date'] ?? null) || $r['date'] > $today) continue;
            $all[$i]['is_future'] = false;
            $n++;
        }
        if ($n > 0) $this->store->write("$utility/readings.json", $all);
        return $n;
    }

    /**
     * v3.11.0 (F1035, A5) — Tag, an dem der Stand dem Versorger gemeldet wurde (`reported_on`):
     * JJJJ-MM-TT oder leer (null). Belegt die Meldung für den Hinweis „Schätzung trotz gemeldetem
     * Stand“ (Entscheidung 9b: mit Beleg die starke Formulierung).
     */
    private function reportedOn(array $input): ?string
    {
        $v = trim((string)($input['reported_on'] ?? ''));
        if ($v === '') return null;
        if (!Dates::isIsoDate($v)) throw new \InvalidArgumentException($this->i18n->t('errors.reading.reportedOnInvalid', ['date' => mb_substr($v, 0, 40)]));
        Input::assertDateInRange($v, 'reported_on');
        return $v;
    }

    /**
     * Ablesedatum: Kalendertag JJJJ-MM-TT, seit v3.12.0 auch im Jahresbereich
     * (Dates::MIN_INPUT_YEAR bis MAX_INPUT_YEAR) — eine Ablesung im Jahr 0001 legte
     * Übersicht, „Zu tun“ und Agenda lahm, und das erste Gerät wurde dauerhaft auf
     * 0001-01-01 vorverlegt.
     */
    private function assertDate(string $date): void
    {
        if (!Dates::isIsoDate($date)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.reading.dateInvalid', ['date' => $date]));
        }
        Input::assertDateInRange($date);
    }

    /**
     * v3.12.0 — höchster Zählerstand: ein Zählwerk hat höchstens zwölf Stellen
     * (MeterService, `digits`). `1e308` war bisher gültig; Verbrauch und Kosten
     * wurden unendlich, und die Antwort blieb leer.
     */
    public const MAX_COUNTER = 1e12;

    /** v3.12.0 — höchster Preis je Ablesung in ct je Verbrauchseinheit (1.000 €) */
    public const MAX_PRICE_CENTS = 100000.0;

    /**
     * Zählerstand als Zahl ≥ 0. Zahlen und Zahl-Strings mit Punkt sind gültig;
     * „12,5" nicht — mehrdeutig (Dezimal- oder Tausenderkomma) und bisher still
     * zu 12 abgeschnitten. Das Frontend wandelt Kommas vorher selbst um.
     * v3.13.0 — bewusst so gelassen; die Meldung nennt den Punkt als Dezimaltrenner.
     */
    private function parseCounter(mixed $raw): float
    {
        // v3.13.0 — die eine Regel für Zählerstände (Support\FieldRules::counter): Ablesung, Anfangsstand am Zähler,
        // Zählertausch, Backup-Import und Bestand
        $v = \Energietracker\Support\FieldRules::counter($raw);
        if ($v === null) {
            // v3.13.0 — über der Grenze: die Grenze nennen (errors.common.numberOutOfRange), nicht „eine Zahl ab 0“
            $n = is_numeric($raw) && !is_bool($raw) ? (float)$raw : null;
            if ($n !== null && $n > self::MAX_COUNTER) throw \Energietracker\Support\FieldRules::error('counter', 'counter', $raw, ['number', 0, self::MAX_COUNTER]);
            $shown = is_scalar($raw) ? (string)$raw : gettype($raw);
            throw new \InvalidArgumentException($this->i18n->t('errors.reading.counterInvalid', ['value' => $shown]));
        }
        return $v;
    }

    /**
     * v3.12.0 — Preis je Ablesung (ct je Verbrauchseinheit): leer = kein Preis
     * (null), sonst eine Zahl von 0 bis MAX_PRICE_CENTS. Anders als beim
     * Zählerstand ist ein Komma hier eindeutig der Dezimaltrenner (Support\Input::decimal):
     * „12,5“ ist 12,5 ct. Bisher wurde „12,5“ still 12, „abc“ 0, und −99 ging durch —
     * der Preis fließt in die Monatskosten.
     */
    private function parsePrice(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') return null;
        $v = Input::decimal($raw);
        if ($v === null || $v < 0 || $v > self::MAX_PRICE_CENTS) {
            $shown = is_scalar($raw) ? (string)$raw : gettype($raw);
            throw new LocalizedException('errors.reading.priceInvalid', ['value' => mb_substr($shown, 0, 40)], 'reading price_cents');
        }
        return $v;
    }

    /** v3.12.0 — Merker wie „geschätzt“ als Wahrheitswert; `(bool)"nein"` war bisher true. */
    private function parseFlag(array $input, string $key): bool
    {
        if (!array_key_exists($key, $input)) return false;
        $b = Input::bool($input[$key]);
        if ($b === null) throw new LocalizedException('errors.common.boolExpected', ['field' => $key], "field $key: bool expected");
        return $b;
    }

    /** Aktives (nicht ausgebautes) Device eines Zählers, oder null. */
    private function activeDeviceId(array $meter): ?string
    {
        foreach ($meter['devices'] ?? [] as $d) {
            if (empty($d['removed_on'])) return (string)($d['id'] ?? '');
        }
        return null;
    }
}
