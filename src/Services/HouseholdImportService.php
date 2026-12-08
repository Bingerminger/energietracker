<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Http\NotFoundException;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;
use Energietracker\Support\Encoding;
use Energietracker\Support\FieldRules;
use Energietracker\Support\Input;
use Energietracker\Support\LocalizedException;
use Energietracker\Support\TextLimits;

/**
 * v3.14.0 (Paket B3, E7 bis E10) — Umzug aus einer anderen App: eine Datei mit den Ständen mehrerer Zähler zusätzlich
 * in den bestehenden Haushalt (E8). Zähler und Stände (E9); Preise kennt keine der Quellen, also entsteht kein Vertrag.
 *
 * Zwei Formen (W2-7):
 *   lang   eine Zeile je Stand, eine Spalte nennt den Zähler (`meter_col`), eine den Wert (`value_col`);
 *   breit  eine Spalte je Zähler (`value_cols`), die Kopfzeile nennt die Zähler.
 * Gemeinsam mit dem Zeitreihen-Import (SeriesImportService::mapping): Trenner, Kopfzeilen (`skip_rows`), Datum und
 * Uhrzeit, Zeitzone, Art des Werts (Stand oder Verbrauch), Stempel (Beginn oder Ende), Faktor der Einheit.
 * Die Verdichtung je Tag ist dieselbe (SeriesImportService::addCells, readingRows): bei Ständen der letzte Wert des
 * Ortstags, bei Verbrauch die Summe ab einem Anker.
 *
 * Voreinstellung „Verlauf aus Home Assistant“ (W2-9): der CSV-Download des Verlaufs, Spalten fest
 * `entity_id,state,last_changed`, Zeit in UTC, ohne Einheit. Eine Reihe je `entity_id`. Ein Stand gilt ab seinem
 * Zeitpunkt; ein Stand genau um 00:00 Ortszeit ist der Stand am Ende des Vortags (`interval_stamp` end, wie die
 * stündliche Langzeitstatistik, deren Zeilen das Ende der Stunde tragen). Die erste Zeile eines Zeitraums ist der
 * Startzustand des Servers: der Wert, der zu Beginn des Zeitraums galt. Sie zählt wie jeder andere Wert zu diesem
 * Zeitpunkt; beginnt der Zeitraum um 00:00, ist sie der Stand am Ende des Vortags. Nicht zählbare Zustände
 * (`unavailable`, `unknown` und jeder andere Text ohne Zahl) fallen heraus und stehen gezählt in der Vorschau.
 *
 * Zuordnung je Reihe (`series`): ein vorhandener Zähler (`utility`, `meter_id`), ein neuer (`utility`, `name`) oder
 * `skip`. Dazu je Reihe `unit_factor` (die Datei aus Home Assistant nennt keine Einheit) und bei Verbrauch
 * `start_counter`. Ein Stand an einem Tag, für den schon einer gespeichert ist, ersetzt ihn (Regel des CSV-Imports).
 *
 * Trockenlauf (`dry_run`): Zähler, Zahl der Stände, Zeitraum, was ersetzt wird, Rückfragen. Jede Zeile wird beurteilt,
 * als wären die früheren Zeilen der Datei schon gespeichert (judge()), mit derselben Regel wie beim Eintippen
 * (ReadingService::plausibilityIssues), ohne Grenze der Zahl der Abstände und auch für einen leeren oder neuen Zähler.
 * Wie beim CSV-Import nennt die Vorschau die Zeilen mit Rückfrage; mit der Bestätigung werden sie gespeichert (W2-8).
 * Der Trockenlauf liest nur und rechnet im Speicher.
 *
 * Echter Lauf: alles geprüft, dann ein Snapshot (`pre-import-…`), dann ein Stapel über alle Zähler mit dem Eintrag im
 * Verlauf (`household_import`, nennt den Snapshot). Umgezogene Stände tragen `source: csv` wie der CSV-Import (W2-30).
 */
final class HouseholdImportService
{
    public const PRESET_HOME_ASSISTANT = 'home_assistant';
    /** Kopf des CSV-Downloads aus dem Verlauf von Home Assistant (belegt an 2026.11.1). */
    public const HA_HEADER = ['entity_id', 'state', 'last_changed'];
    /**
     * Seit dieser Version enthält der Download die Langzeitstatistik vor den Zuständen (Quelltext des Frontends,
     * `ha-panel-history.ts::_downloadHistory`, Tag 20240207.0 in Home Assistant 2024.2.0); davor gab es keinen Download.
     */
    public const HA_STATISTICS_SINCE = '2024.2';
    /** Seit dieser Version tragen die Statistikzeilen das Ende der Stunde (`lc: e.end`), davor den Beginn (`e.start`). */
    public const HA_STATISTICS_END_SINCE = '2025.11';
    /** so viele Reihen (Zähler) nimmt eine Datei */
    public const MAX_SERIES = 50;
    /** so viele Zeilen mit Rückfrage oder Ersetzen nennt die Vorschau je Reihe; der Rest als Zahl */
    public const ROWS_SHOWN = 200;
    /**
     * Die Erwartung nach dem Wetter rechnet mit einer Vorgeschichte, die je MODEL_DAYS Tage der Datei nachwächst
     * (Abweichung von „der Reihe nach“: Zeilen eines Jahres sehen das Modell vom Beginn dieses Jahres).
     */
    public const MODEL_DAYS = 365;
    public const SNAPSHOT_PREFIX = 'pre-import-';
    /** Art des Eintrags im Verlauf */
    public const KIND = 'household_import';
    private const KEY_MAX = 60;
    private const STATE_MAX = 40;
    private const ERRORS_MAX = 20;

    public function __construct(
        private JsonStore $store,
        private SeriesImportService $series,
        private ReadingService $readings,
        private MeterService $meters,
        private ReadingCheckService $checks,
        private BackupService $backups,
        private ActivityService $activity,
        private I18nService $i18n,
    ) {}

    /**
     * @param array<string,mixed> $in {csv, preset?, mapping?, series?}
     * @param string|null $today Stand der Daten (Rückfragen „Zukunft“, Erwartung); sonst heute
     * @return array<string,mixed>
     */
    public function import(array $in, bool $dryRun, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        Input::assertTexts($in, ['csv', 'preset']);
        $csv = (string)($in['csv'] ?? '');
        if (trim($csv) === '') throw new \InvalidArgumentException($this->i18n->t('errors.import.emptyCsv'));
        $preset = (string)($in['preset'] ?? '');
        if ($preset !== '' && $preset !== self::PRESET_HOME_ASSISTANT) {
            throw new LocalizedException('errors.import.mappingInvalid', ['field' => 'preset'], 'preset');
        }
        if (isset($in['mapping']) && !is_array($in['mapping'])) throw Input::objectExpected('mapping');
        [$csv] = Encoding::normalizeCsv($csv);
        $map = $preset === self::PRESET_HOME_ASSISTANT ? $this->haMapping($csv) : $this->mapping((array)($in['mapping'] ?? []));
        $assign = $this->assignments($in['series'] ?? null);
        $parsed = $this->parse($csv, $map, $assign);
        if ($parsed['series'] === []) throw new \InvalidArgumentException($this->i18n->t('errors.import.noRows'));

        $plan = $this->plan($parsed, $map, $assign);
        if ($dryRun) return $this->preview($parsed, $plan, $preset, $map, $today);
        return $this->write($plan);
    }

    // ── Zuordnung ───────────────────────────────────────────────────────

    /**
     * Voreinstellung „Verlauf aus Home Assistant“: Kopf prüfen, Spalten fest; Zeit in UTC, Ortstag in der Zeitzone
     * des Haushalts; ein Stand um 00:00 Ortszeit gehört zum Vortag.
     *
     * @return array<string,mixed>
     */
    private function haMapping(string $csv): array
    {
        $first = '';
        foreach (self::lines($csv) as $raw) {
            if (trim($raw) !== '') { $first = $raw; break; }
        }
        $head = array_map(fn($c) => mb_strtolower(trim((string)$c, " \t\"'\u{FEFF}")), array_slice(str_getcsv($first, ',', '"', ''), 0, 3));
        if ($head !== self::HA_HEADER) throw new LocalizedException('errors.import.haHeader', ['header' => implode(',', self::HA_HEADER)], 'ha header');
        $m = $this->series->mapping(['delimiter' => ',', 'skip_rows' => 1, 'date_col' => 2, 'value_col' => 1,
                                     'value_kind' => 'counter', 'interval_stamp' => 'end']);
        return $m + ['form' => 'long', 'meter_col' => 0, 'value_cols' => null];
    }

    /**
     * Allgemeiner Weg: die gemeinsamen Felder nach der Regel des Zeitreihen-Imports, dazu die Form und ihre Spalten.
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    private function mapping(array $in): array
    {
        $bad = fn(string $f) => new LocalizedException('errors.import.mappingInvalid', ['field' => $f], "mapping $f");
        $col = function (mixed $v, string $f) use ($bad): int {
            if (!is_int($v) && !(is_string($v) && ctype_digit($v))) throw $bad($f);
            if ((int)$v > 200) throw $bad($f);
            return (int)$v;
        };
        $form = $in['form'] ?? 'long';
        if (!in_array($form, ['long', 'wide'], true)) throw $bad('form');
        $meterCol = null; $valueCols = null;
        if ($form === 'long') {
            $meterCol = $col($in['meter_col'] ?? null, 'meter_col');
            $valueCol = $col($in['value_col'] ?? null, 'value_col');
        } else {
            $list = $in['value_cols'] ?? null;
            if (!is_array($list) || !array_is_list($list) || $list === [] || count($list) > self::MAX_SERIES) throw $bad('value_cols');
            $valueCols = array_map(fn($v) => $col($v, 'value_cols'), $list);
            if (count(array_unique($valueCols)) !== count($valueCols)) throw $bad('value_cols');
            $valueCol = $valueCols[0];
        }
        $common = array_intersect_key($in, array_flip(['delimiter', 'skip_rows', 'date_col', 'time_col', 'tz', 'value_kind', 'interval_stamp', 'unit_factor']));
        // ohne Angabe Zählerstände (der Zeitreihen-Import nimmt Verbrauch an: Portale liefern Mengen je Intervall)
        $m = $this->series->mapping($common + ['value_col' => $valueCol, 'value_kind' => 'counter']);
        // keine Spalte doppelt: Datum, Uhrzeit, Zähler und Werte
        $used = array_merge([$m['date_col']], $m['time_col'] !== null ? [$m['time_col']] : [], $meterCol !== null ? [$meterCol] : [], $valueCols ?? [$valueCol]);
        if (count(array_unique($used)) !== count($used)) throw $bad('columns');
        return $m + ['form' => $form, 'meter_col' => $meterCol, 'value_cols' => $valueCols];
    }

    /**
     * Zuordnung je Reihe, geprüft auf die Form der Felder.
     *
     * @return array<string, array{utility:?string, meter_id:?string, name:?string, unit_factor:?float, start_counter:?float, skip:bool}>
     */
    private function assignments(mixed $raw): array
    {
        if ($raw === null) return [];
        if (!is_array($raw) || !array_is_list($raw)) throw new LocalizedException('errors.common.listExpected', ['field' => 'series'], 'series list');
        $out = [];
        foreach ($raw as $a) {
            if (!is_array($a)) throw Input::objectExpected('series');
            Input::assertTexts($a, ['key', 'utility', 'meter_id', 'name']);
            $key = trim((string)($a['key'] ?? ''));
            if ($key === '') throw new LocalizedException('errors.import.mappingInvalid', ['field' => 'series.key'], 'series key');
            $num = function (string $f, bool $positive) use ($a): ?float {
                $v = $a[$f] ?? null;
                if ($v === null || $v === '') return null;
                $n = Input::decimal($v);
                if ($n === null || !is_finite($n) || ($positive ? $n <= 0 : $n < 0)) {
                    throw new LocalizedException('errors.import.mappingInvalid', ['field' => "series.$f"], "series $f");
                }
                return $n;
            };
            $out[$key] = [
                'utility'       => ($a['utility'] ?? '') === '' ? null : (string)$a['utility'],
                'meter_id'      => ($a['meter_id'] ?? '') === '' ? null : (string)$a['meter_id'],
                'name'          => isset($a['name']) ? trim((string)$a['name']) : null,
                'unit_factor'   => $num('unit_factor', true),
                'start_counter' => $num('start_counter', false),
                'skip'          => Input::flag($a['skip'] ?? false, 'series.skip'),
            ];
        }
        return $out;
    }

    // ── Lesen ───────────────────────────────────────────────────────────

    /**
     * Zeilen wie preg_split('/\r\n|\r|\n/') im Zeitreihen-Import, ohne die ganze Datei als Liste zu halten.
     *
     * @return \Generator<int,string>
     */
    private static function lines(string $csv): \Generator
    {
        $len = strlen($csv);
        $pos = 0; $no = 0;
        while ($pos < $len) {
            $n = strcspn($csv, "\r\n", $pos);
            yield $no++ => substr($csv, $pos, $n);
            $pos += $n;
            if ($pos >= $len) break;
            $pos += ($csv[$pos] === "\r" && ($csv[$pos + 1] ?? '') === "\n") ? 2 : 1;
        }
    }

    /**
     * Die Datei lesen und je Reihe zu Tagen verdichten.
     *
     * @param array<string,mixed> $map
     * @param array<string,array<string,mixed>> $assign
     * @return array{series: array<string, array<string,mixed>>, skipped:int, errors:list<string>, read:int, not_countable: array{total:int, states: array<string,int>}}
     */
    private function parse(string $csv, array $map, array $assign): array
    {
        $tz = new \DateTimeZone($map['tz']);
        $series = []; $skipped = 0; $errors = []; $read = 0;
        $nc = ['total' => 0, 'states' => []];
        $header = null; $wideKeys = null; $maps = [];
        $error = function (int $no, string $raw) use (&$skipped, &$errors): void {
            $skipped++;
            if (count($errors) < self::ERRORS_MAX) $errors[] = $this->i18n->t('errors.import.seriesRow', ['line' => $no + 1, 'value' => mb_substr(trim($raw), 0, 60)]);
        };
        foreach (self::lines($csv) as $no => $raw) {
            if ($no < $map['skip_rows']) {
                if ($no === $map['skip_rows'] - 1) $header = $raw;
                continue;
            }
            if (trim($raw) === '') continue;
            $sep = $map['delimiter'] ?? (str_contains($raw, ';') ? ';' : (str_contains($raw, "\t") ? "\t" : ','));
            $cells = str_getcsv($raw, $sep, '"', '');
            if ($map['form'] === 'long') {
                $key = mb_substr(trim((string)($cells[$map['meter_col']] ?? '')), 0, self::KEY_MAX);
                if ($key === '') { $error($no, $raw); continue; }
                $targets = [[$key, $map['value_col']]];
            } else {
                $wideKeys ??= $this->wideKeys($header, $map['value_cols'], $sep);
                $targets = array_map(null, $wideKeys, $map['value_cols']);
            }
            $rowOk = false; $rowBad = false; $rowEmpty = true;
            foreach ($targets as [$key, $col]) {
                if (!isset($series[$key])) {
                    if (count($series) >= self::MAX_SERIES) throw new LocalizedException('errors.import.tooManySeries', ['max' => self::MAX_SERIES], 'too many series');
                    $series[$key] = ['acc' => SeriesImportService::emptyDays(), 'rows' => 0, 'not_countable' => ['total' => 0, 'states' => []]];
                }
                $cell = trim((string)($cells[$col] ?? ''));
                // breit: an diesem Tag kein Wert für diesen Zähler
                if ($cell === '' && $map['form'] === 'wide') continue;
                $rowEmpty = false;
                if ($cell !== '' && ReadingImportService::parseNum($cell) === null) {
                    // nicht zählbarer Zustand (Home Assistant: unavailable, unknown): ausgelassen und gezählt
                    $state = mb_substr(mb_strtolower($cell), 0, self::STATE_MAX);
                    $series[$key]['not_countable']['total']++;
                    $series[$key]['not_countable']['states'][$state] = ($series[$key]['not_countable']['states'][$state] ?? 0) + 1;
                    $nc['total']++;
                    $nc['states'][$state] = ($nc['states'][$state] ?? 0) + 1;
                    $rowOk = true;
                    continue;
                }
                $maps[$key] ??= $this->mapFor($map, $assign[$key] ?? null);
                if (!SeriesImportService::addCells($series[$key]['acc'], $cells, $col, $maps[$key], $tz, false)) { $rowBad = true; continue; }
                $series[$key]['rows']++;
                $read++;
                $rowOk = true;
            }
            // breit: eine Zeile ganz ohne Werte ist kein Fehler (an diesem Tag nichts abgelesen)
            if ($rowBad || (!$rowOk && !($rowEmpty && $map['form'] === 'wide'))) $error($no, $raw);
        }
        foreach ($series as $key => &$s) {
            ksort($s['acc']['days']);
            $s['map'] = $maps[$key] ?? $this->mapFor($map, $assign[$key] ?? null);
        }
        unset($s);
        return ['series' => array_filter($series, fn($s) => $s['acc']['days'] !== [] || $s['not_countable']['total'] > 0),
                'skipped' => $skipped, 'errors' => $errors, 'read' => $read, 'not_countable' => $nc];
    }

    /**
     * Namen der Reihen in der breiten Form: aus der Kopfzeile (die letzte Zeile vor den Daten), sonst „#Spalte“.
     *
     * @param list<int> $cols
     * @return list<string>
     */
    private function wideKeys(?string $header, array $cols, string $sep): array
    {
        $cells = $header === null ? [] : str_getcsv($header, $sep, '"', '');
        $out = [];
        foreach ($cols as $c) {
            $name = mb_substr(trim((string)($cells[$c] ?? ''), " \t\"'\u{FEFF}"), 0, self::KEY_MAX);
            if ($name === '' || in_array($name, $out, true)) $name = '#' . ($c + 1);
            $out[] = $name;
        }
        return $out;
    }

    /** @param array<string,mixed>|null $a @return array<string,mixed> Zuordnung einer Reihe: Faktor und Anker */
    private function mapFor(array $map, ?array $a): array
    {
        return array_merge($map, [
            'unit_factor'   => $a['unit_factor'] ?? $map['unit_factor'],
            'start_counter' => $a['start_counter'] ?? null,
        ]);
    }

    // ── Plan ────────────────────────────────────────────────────────────

    /**
     * Je Reihe Ziel, Ablesungen und was fehlt. Wirft, was der Haushalt nicht annimmt (unbekannter Zähler, kein
     * Zähler mit Ständen, zwei Reihen auf einem Zähler, ein zweiter Zähler, wo die Art nur einen erlaubt).
     *
     * @return list<array<string,mixed>>
     */
    private function plan(array $parsed, array $map, array $assign): array
    {
        $plan = []; $usedMeters = []; $newPerUtility = [];
        foreach ($parsed['series'] as $key => $s) {
            $a = $assign[$key] ?? null;
            $days = $s['acc']['days'];
            $p = ['key' => (string)$key, 'rows_read' => $s['rows'], 'not_countable' => $s['not_countable'], 'days' => count($days),
                  'from' => $days === [] ? null : (string)array_key_first($days), 'to' => $days === [] ? null : (string)array_key_last($days),
                  'unit_factor' => (float)$s['map']['unit_factor'], 'status' => 'ok', 'utility' => null, 'meter' => null, 'new' => false,
                  'name' => null, 'rows' => [], 'invalid' => [], 'suggestion' => null];
            if ($a === null) {
                $p['status'] = 'unassigned';
                $p['suggestion'] = $this->suggestion((string)$key);
                $plan[] = $p;
                continue;
            }
            if ($a['skip']) { $p['status'] = 'skip'; $plan[] = $p; continue; }
            $utility = (string)($a['utility'] ?? '');
            if (!Utilities::exists($utility)) {
                throw new \InvalidArgumentException($this->i18n->t('errors.common.unknownUtility', ['utility' => mb_substr($utility, 0, 40)]));
            }
            if (!Utilities::isCumulative($utility)) {
                throw new LocalizedException('errors.import.notCounterMeter', ['name' => $this->i18n->utilityLabel($utility)], 'not a counter utility');
            }
            if ($a['meter_id'] !== null) {
                $meter = $this->meters->get($utility, $a['meter_id'])
                    ?? throw new NotFoundException($this->i18n->t('errors.common.meterNotFound', ['id' => mb_substr($a['meter_id'], 0, 40)]));
                if (($meter['capture'] ?? 'counter') === 'period') {
                    throw new LocalizedException('errors.import.notCounterMeter', ['name' => (string)($meter['name'] ?? $meter['id'])], 'period meter');
                }
                if (isset($usedMeters[$meter['id']])) {
                    throw new LocalizedException('errors.import.seriesSameMeter', ['name' => (string)($meter['name'] ?? $meter['id'])], 'same meter twice');
                }
                $usedMeters[$meter['id']] = true;
                $p['name'] = (string)($meter['name'] ?? '');
            } else {
                $name = ($a['name'] ?? '') !== '' ? (string)$a['name'] : (string)$key;
                TextLimits::assert(['name' => $name], 'meters');
                $newPerUtility[$utility] = ($newPerUtility[$utility] ?? 0) + 1;
                if (empty(Utilities::get($utility)['allow_multiple_meters'])
                    && ($newPerUtility[$utility] > 1 || $this->meters->list($utility) !== [])) {
                    throw new \InvalidArgumentException($this->i18n->t('errors.meter.multipleMeters', ['utility' => $this->i18n->utilityLabel($utility)]));
                }
                $first = (string)array_key_first($days ?: ['' => 0]);
                // der neue Zähler, wie er angelegt würde: ein Gerät ab dem ersten Tag der Reihe
                $meter = ['id' => 'import-' . count($plan), 'name' => $name, 'active' => true, 'baseline_events' => [],
                          'devices' => [['id' => 'd_import', 'installed_on' => $first !== '' ? $first : date('Y-m-d'), 'initial_counter' => 0.0,
                                         'removed_on' => null, 'final_counter' => null]]];
                $p['new'] = true;
                $p['name'] = $name;
            }
            $p['utility'] = $utility;
            $p['meter'] = $meter;
            if ($days === []) { $p['status'] = 'empty'; $plan[] = $p; continue; }
            $m = $s['map'];
            $anchor = null;
            if ($m['value_kind'] === 'consumption') {
                $anchor = $m['start_counter'];
                if ($anchor === null && !$p['new']) {
                    foreach ($this->readings->list($utility, (string)$meter['id']) as $r) {
                        if (($r['date'] ?? '') === $p['from'] && empty($r['is_future'])) $anchor = (float)$r['counter'];
                    }
                }
                if ($anchor === null) { $p['status'] = 'anchor_missing'; $plan[] = $p; continue; }
            }
            $p['rows'] = SeriesImportService::readingRows($days, $m, $anchor);
            // v3.14.0 — eine Regel für Vorschau und Übernehmen: weiter nur mit den Zeilen, die das Speichern annimmt. Der
            // Zeitraum ist der dieser Stände; ohne eine gültige Zeile entsteht kein Zähler (`empty`).
            [$p['rows'], $p['invalid']] = $this->validRows($p['rows']);
            $p['from'] = $p['rows'] === [] ? null : (string)$p['rows'][0]['date'];
            $p['to'] = $p['rows'] === [] ? null : (string)$p['rows'][count($p['rows']) - 1]['date'];
            if ($p['rows'] === []) { $p['status'] = 'empty'; $plan[] = $p; continue; }
            if (!$p['new']) $p['meter'] = $this->backdated($meter, (string)$p['rows'][0]['date']);
            $plan[] = $p;
        }
        return $plan;
    }

    /**
     * Der Zähler, wie ReadingService::upsertMany ihn beim Speichern sieht: Liegt der erste Stand vor jedem Gerät, legt
     * MeterService::backdateFirstDevice den Einbau des ersten Geräts auf diesen Tag (der Erststart baut „heute“ ein).
     * Der Trockenlauf rechnet mit derselben Annahme, ohne zu schreiben.
     *
     * @param array<string,mixed> $meter
     * @return array<string,mixed>
     */
    private function backdated(array $meter, string $date): array
    {
        if ($this->meters->deviceOnDate($meter, $date) !== null || !Dates::isInputDate($date)) return $meter;
        $first = null;
        foreach ((array)($meter['devices'] ?? []) as $i => $d) {
            // das erste Gerät: frühester Einbau, bei gleichem Tag das frühere im Array (MeterService::isFirstDevice)
            if ($first === null || (string)($d['installed_on'] ?? '') < (string)($meter['devices'][$first]['installed_on'] ?? '')) $first = $i;
        }
        if ($first !== null && $date < (string)($meter['devices'][$first]['installed_on'] ?? '')) $meter['devices'][$first]['installed_on'] = $date;
        return $meter;
    }

    /** Vorschlag für eine Reihe: der Zähler, dessen Kennung für Home Assistant (`external_id`) oder Name sie nennt. */
    private function suggestion(string $key): ?array
    {
        $byName = null;
        foreach (Utilities::keys() as $u) {
            if (!Utilities::isCumulative($u)) continue;
            foreach ($this->meters->list($u) as $mt) {
                if (($mt['capture'] ?? 'counter') === 'period') continue;
                if (($mt['external_id'] ?? null) === $key) return ['utility' => $u, 'meter_id' => (string)$mt['id']];
                if ($byName === null && mb_strtolower(trim((string)($mt['name'] ?? ''))) === mb_strtolower($key)) $byName = ['utility' => $u, 'meter_id' => (string)$mt['id']];
            }
        }
        return $byName;
    }

    // ── Trockenlauf ─────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function preview(array $parsed, array $plan, string $preset, array $map, string $today): array
    {
        $series = []; $totals = ['readings' => 0, 'new' => 0, 'overwrite' => 0, 'same' => 0, 'flagged' => 0, 'invalid' => 0, 'meters_new' => 0];
        $errors = $parsed['errors'];
        foreach ($plan as $p) {
            $out = ['key' => $p['key'], 'status' => $p['status'], 'rows_read' => $p['rows_read'], 'not_countable' => $p['not_countable'],
                    'days' => $p['days'], 'from' => $p['from'], 'to' => $p['to'], 'unit_factor' => $p['unit_factor'],
                    'target' => $p['utility'] === null ? null : ['utility' => $p['utility'], 'meter_id' => $p['new'] ? null : (string)$p['meter']['id'],
                                                                 'name' => $p['name'], 'new' => $p['new']],
                    'suggestion' => $p['suggestion'], 'readings' => 0, 'new' => 0, 'overwrite' => 0, 'same' => 0, 'flagged' => 0, 'invalid' => 0,
                    'rows' => [], 'more_rows' => 0];
            // verworfene Zeilen (plan(), validRows) mit ihrem Grund, auch bei einer Reihe ohne gültige Zeile
            foreach ($p['invalid'] as $msg) if (count($errors) < self::ERRORS_MAX) $errors[] = $msg;
            $out['invalid'] = count($p['invalid']);
            $totals['invalid'] += $out['invalid'];
            if ($p['status'] === 'ok' && $p['rows'] !== []) {
                $j = $this->judge($p['utility'], $p['meter'], $p['new'], $p['rows'], $today);
                $out = array_merge($out, $j, ['readings' => count($p['rows'])]);
                foreach (['readings', 'new', 'overwrite', 'same', 'flagged'] as $k) $totals[$k] += $out[$k];
                if ($p['new']) $totals['meters_new']++;
            }
            $series[] = $out;
        }
        return ['dry_run' => true, 'preset' => $preset === '' ? null : $preset, 'form' => $map['form'], 'value_kind' => $map['value_kind'],
                'rows_read' => $parsed['read'], 'skipped' => $parsed['skipped'], 'errors' => array_slice($errors, 0, self::ERRORS_MAX),
                'not_countable' => $parsed['not_countable'], 'series' => $series, 'totals' => $totals];
    }

    /**
     * Zeilen, die das Speichern annähme, wie ReadingService::upsertMany: erst das Datum (Kalendertag im Eingabebereich),
     * dann der Stand nach der Regel der Ablesung. Die übrigen zählen als `invalid`, je eine Meldung mit ihrem Grund.
     * v3.14.0 — ein Tag außerhalb von MIN_INPUT_YEAR bis MAX_INPUT_YEAR meldet das Datum wie beim Eintippen
     * (errors.common.dateOutOfRange), nicht mehr einen ungültigen Zählerstand; Tage in der Schreibweise der Sprache.
     *
     * @param list<array<string,mixed>> $rows
     * @return array{0: list<array<string,mixed>>, 1: list<string>} gültige Zeilen, Meldungen der übrigen
     */
    private function validRows(array $rows): array
    {
        $ok = []; $bad = [];
        foreach ($rows as $r) {
            $date = (string)$r['date'];
            if (!Dates::isIsoDate($date)) {
                $bad[] = $this->i18n->t('errors.common.dateInvalid', ['date' => mb_substr($date, 0, 40)]);
            } elseif (!Dates::inInputRange($date)) {
                $bad[] = $this->i18n->t('errors.common.dateOutOfRange', ['field' => 'date', 'date' => $this->i18n->date($date),
                    'min' => (string)Dates::MIN_INPUT_YEAR, 'max' => (string)Dates::MAX_INPUT_YEAR]);
            } elseif (FieldRules::counter($r['counter']) === null) {
                $bad[] = $this->i18n->t('errors.reading.counterInvalid', ['value' => (string)$r['counter']]) . ' (' . $this->i18n->date($date) . ')';
            } else {
                $ok[] = $r;
            }
        }
        return [$ok, $bad];
    }

    /**
     * Rückfragen je Zeile, als wären die früheren Zeilen der Datei schon gespeichert (Risiko 4): voriger Stand aus den
     * gespeicherten und den früheren Zeilen, nächster Stand aus den gespeicherten (spätere Zeilen gibt es noch nicht),
     * typischer Tagesverbrauch aus beiden (ReadingService::typicalPerDay), Gerätetausch dazwischen, bei Heizarten die
     * Erwartung nach dem Wetter (ReadingCheckService::expectationsFor mit der Vorgeschichte als Liste). Ein gespeicherter
     * Stand an einem Tag der Datei wird ersetzt und zählt ab dem Tag nicht mehr. Ein Durchgang über die Zeilen, die
     * Vorgeschichte des Modells wächst je MODEL_DAYS Tage nach (die eine Abweichung von „der Reihe nach“).
     *
     * @param list<array{date:string, counter:float}> $rows nach Datum
     * @return array{new:int, overwrite:int, same:int, flagged:int, rows: list<array<string,mixed>>, more_rows:int}
     */
    private function judge(string $utility, array $meter, bool $isNew, array $rows, string $today): array
    {
        $stored = $isNew ? [] : $this->readings->list($utility, (string)$meter['id']);
        $byDate = [];
        foreach ($stored as $r) if (Dates::isIsoDate($r['date'] ?? null)) $byDate[$r['date']] = $r;   // ersetzt wird der letzte des Tages
        $real = array_values(array_filter($stored, fn($r) => empty($r['is_future']) && empty($r['is_suspect'])
            && is_numeric($r['counter'] ?? null) && Dates::isIsoDate($r['date'] ?? null)));
        $fileDates = array_flip(array_column($rows, 'date'));
        $virtual = [];
        foreach ($rows as $i => $r) {
            $virtual[] = ['id' => 'import-' . $i, 'meter_id' => (string)$meter['id'], 'date' => (string)$r['date'], 'counter' => (float)$r['counter'],
                          'device_id' => $this->meters->deviceOnDate($meter, (string)$r['date'])['id'] ?? null];
        }
        $changed = static function (string $from, string $to) use ($meter): bool {
            foreach ((array)($meter['devices'] ?? []) as $d) {
                $on = is_array($d) ? (string)($d['installed_on'] ?? '') : '';
                if ($on !== '' && $on > $from && $on <= $to) return true;
            }
            return false;
        };

        // 1. voriger und nächster Stand, typischer Tagesverbrauch (hängen nicht an den Rückfragen)
        $m = count($real);
        $before = []; $p = 0; $ctx = [];
        foreach ($virtual as $i => $v) {
            $d = $v['date'];
            while ($p < $m && $real[$p]['date'] < $d) {
                if (!isset($fileDates[$real[$p]['date']])) $before[] = $real[$p];
                $p++;
            }
            $after = $p;
            while ($after < $m && $real[$after]['date'] === $d) $after++;   // am selben Tag: wird ersetzt
            $prev = $before === [] ? null : $before[count($before) - 1];
            $ctx[$i] = ['prev' => $prev, 'next' => $after < $m ? $real[$after] : null, 'typical' => $this->typicalOf($before, $real, $after)];
            $before[] = $v;
        }

        // 2. Erwartung nach dem Wetter: je Jahr der Datei eine Vorgeschichte aus den gespeicherten Ständen (ohne die
        //    ersetzten) und den Zeilen davor
        $keep = array_values(array_filter($stored, fn($r) => !isset($fileDates[(string)($r['date'] ?? '')])));
        $expect = [];
        $n = count($virtual);
        for ($s = 0; $s < $n;) {
            $start = self::dayNo($virtual[$s]['date']);
            $e = $s;
            while ($e < $n && self::dayNo($virtual[$e]['date']) - $start < self::MODEL_DAYS) $e++;
            $pairs = [];
            for ($i = $s; $i < $e; $i++) {
                $prev = $ctx[$i]['prev'];
                if ($prev !== null && $prev['date'] < $virtual[$i]['date'] && !$changed($prev['date'], $virtual[$i]['date'])) {
                    $pairs[$prev['date'] . '|' . $virtual[$i]['date']] = [$prev['date'], $virtual[$i]['date']];
                }
            }
            if ($pairs !== []) {
                $history = array_merge($keep, array_slice($virtual, 0, $s));
                usort($history, fn($a, $b) => strcmp((string)$a['date'], (string)$b['date']));
                $res = $this->checks->expectationsFor($utility, $meter, array_values($pairs), null, $today, $history);
                foreach ($res as $x) if (!empty($x['basis'])) $expect[$x['from'] . '|' . $x['to']] = $x;
            }
            $s = $e;
        }

        // 3. Rückfragen wie beim Eintippen, Wirkung wie beim CSV-Import
        $count = ['new' => 0, 'overwrite' => 0, 'same' => 0, 'flagged' => 0];
        $shown = []; $more = 0;
        foreach ($virtual as $i => $v) {
            $d = $v['date'];
            ['prev' => $prev, 'next' => $next, 'typical' => $typical] = $ctx[$i];
            $swapped = $prev !== null && $changed((string)$prev['date'], $d);
            $swappedNext = $next !== null && $changed($d, (string)$next['date']);
            $exp = $prev !== null && !$swapped ? ($expect[$prev['date'] . '|' . $d] ?? null) : null;
            $issues = ReadingService::plausibilityIssues($v['counter'], $d, $prev, $typical, $swapped, $next, $swappedNext, $exp);
            if ($d > $today) array_unshift($issues, ['type' => 'future']);
            $old = $byDate[$d] ?? null;
            $effect = $old === null ? 'new' : ((float)($old['counter'] ?? 0) === $v['counter'] ? 'same' : 'overwrite');
            $count[$effect]++;
            if ($issues !== []) $count['flagged']++;
            if ($issues === [] && $effect !== 'overwrite') continue;
            if (count($shown) >= self::ROWS_SHOWN) { $more++; continue; }
            $row = ['date' => $d, 'counter' => $v['counter'], 'effect' => $effect, 'issues' => $issues];
            if ($effect === 'overwrite') $row['old_counter'] = (float)$old['counter'];
            $shown[] = $row;
        }
        return $count + ['rows' => $shown, 'more_rows' => $more];
    }

    /**
     * Typischer Tagesverbrauch der Stände `$before` ⧺ `$real[$after…]` (nach Datum) mit derselben Regel wie die
     * Erfassung (ReadingService::typicalPerDay): Sie liest höchstens zehn Abstände vom Ende; mehr als diese Abstände
     * braucht sie nicht, also nur das Ende der Folge.
     *
     * @param list<array<string,mixed>> $before
     * @param list<array<string,mixed>> $real
     */
    private function typicalOf(array $before, array $real, int $after): ?float
    {
        $nb = count($before);
        $total = $nb + count($real) - $after;
        $tail = []; $rates = 0; $later = null;
        for ($k = $total - 1; $k >= 0; $k--) {
            $r = $k < $nb ? $before[$k] : $real[$after + $k - $nb];
            $tail[] = $r;
            if ($later !== null && ($r['device_id'] ?? null) === ($later['device_id'] ?? null)
                && (int)round((strtotime((string)$later['date']) - strtotime((string)$r['date'])) / 86400) >= 1
                && (float)($later['counter'] ?? 0) - (float)($r['counter'] ?? 0) >= 0 && ++$rates >= 10) break;
            $later = $r;
        }
        return $this->readings->typicalPerDay(array_reverse($tail));
    }

    /** Tagesnummer eines Tages (UTC, ohne Zeitumstellung). */
    private static function dayNo(string $date): int
    {
        return intdiv((int)strtotime($date . 'T00:00:00Z'), 86400);
    }

    // ── Echter Lauf ─────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function write(array $plan): array
    {
        $todo = [];
        foreach ($plan as $p) {
            if ($p['status'] === 'skip' || $p['status'] === 'empty') continue;
            if ($p['status'] === 'unassigned') throw new LocalizedException('errors.import.seriesUnassigned', ['name' => $p['key']], 'series unassigned');
            if ($p['status'] === 'anchor_missing') throw new LocalizedException('errors.import.anchorMissing', ['date' => (string)$p['from']], 'anchor missing');
            if ($p['rows'] !== []) $todo[] = $p;
        }
        if ($todo === []) throw new \InvalidArgumentException($this->i18n->t('errors.import.noRows'));

        // alles geprüft: erst der Snapshot (der Rückweg), dann ein Stapel über alle Zähler samt Eintrag im Verlauf
        $snapshot = $this->backups->saveSnapshot(self::SNAPSHOT_PREFIX);
        [$series, $entry] = $this->store->batch(function () use ($todo, $snapshot): array {
            $out = [];
            $sum = ['readings' => 0, 'imported' => 0, 'overwritten' => 0, 'unchanged' => 0, 'skipped' => 0, 'meters_new' => 0];
            $from = null; $to = null;
            foreach ($todo as $p) {
                $meter = $p['meter'];
                $rows = $p['rows'];
                $unchanged = 0;
                if ($p['new']) {
                    $meter = $this->meters->create($p['utility'], ['name' => $p['name'], 'installed_on' => (string)$rows[0]['date']]);
                    $sum['meters_new']++;
                } else {
                    // Gespeicherte Stände an Tagen der Datei: Derselbe Wert bleibt unberührt (Notiz, „geschätzt“, Herkunft;
                    // die Vorschau sagt „unverändert“). Ein anderer Wert ersetzt den Stand wie beim CSV-Import; seine Notiz
                    // bleibt, die Datei hat keine. Ohne das leerte upsertMany beides auch an unveränderten Tagen.
                    $byDate = [];
                    foreach ($this->readings->list($p['utility'], (string)$meter['id']) as $old) {
                        if (is_string($old['date'] ?? null)) $byDate[$old['date']] = $old;
                    }
                    $write = [];
                    foreach ($rows as $row) {
                        $old = $byDate[$row['date']] ?? null;
                        if ($old !== null && (float)($old['counter'] ?? 0) === (float)$row['counter']) { $unchanged++; continue; }
                        if ($old !== null && is_string($old['note'] ?? null) && $old['note'] !== '') $row['note'] = $old['note'];
                        $write[] = $row;
                    }
                    $rows = $write;
                }
                $r = $rows === [] ? ['imported' => 0, 'overwritten' => 0, 'skipped' => 0, 'errors' => []]
                    : $this->readings->upsertMany($p['utility'], (string)$meter['id'], $rows, 'csv');
                // v3.14.0 — die in plan() verworfenen Zeilen zählen wie bisher als übersprungen, mit ihrem Grund
                $skipped = $r['skipped'] + count($p['invalid']);
                $out[] = ['key' => $p['key'], 'utility' => $p['utility'], 'meter_id' => (string)$meter['id'], 'name' => (string)($meter['name'] ?? ''),
                          'created' => $p['new'], 'imported' => $r['imported'], 'overwritten' => $r['overwritten'], 'unchanged' => $unchanged,
                          'skipped' => $skipped, 'errors' => array_slice(array_merge($p['invalid'], $r['errors']), 0, 5)];
                $sum['imported'] += $r['imported']; $sum['overwritten'] += $r['overwritten']; $sum['unchanged'] += $unchanged; $sum['skipped'] += $skipped;
                $first = (string)$p['rows'][0]['date']; $last = (string)$p['rows'][count($p['rows']) - 1]['date'];
                $from = $from === null || $first < $from ? $first : $from;
                $to = $to === null || $last > $to ? $last : $to;
            }
            $sum['readings'] = $sum['imported'] + $sum['overwritten'];
            $uid = self::KIND . '-' . basename($snapshot, '.json');
            $entry = $this->activity->record([
                'action'    => 'updated',
                'subject'   => ['kind' => self::KIND, 'uid' => $uid, 'occurrence' => ActivityService::occurrence($uid, (string)$to)],
                'ref'       => ['snapshot' => $snapshot, 'meters' => count($out), 'meters_new' => $sum['meters_new'], 'readings' => $sum['readings']],
                'title_key' => 'activity.householdImport',
                'params'    => ['readings' => $sum['readings'], 'meters' => count($out), 'from' => (string)$from, 'to' => (string)$to, 'file' => $snapshot],
            ]);
            return [['series' => $out, 'totals' => $sum], $entry];
        });
        return ['dry_run' => false, 'snapshot' => $snapshot, 'activity_id' => (string)$entry['id']] + $series;
    }
}
