<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Http\NotFoundException;
use Energietracker\Support\Dates;
use Energietracker\Support\Encoding;
use Energietracker\Support\LocalizedException;

/**
 * v3.1.0 (Paket H8, MKT-19) — Zeitreihen aus Portalen (Netzbetreiber,
 * Messstellenbetreiber, Wechselrichter, Wärmepumpe) mit Spaltenzuordnung
 * einlesen und zu Tageswerten verdichten. Keine eigenen Protokolle — eine
 * Datei, die man im Portal herunterlädt.
 *
 * mapping (Spalten 0-basiert):
 *   delimiter       ';' | ',' | "\t" (leer = erkennen)
 *   skip_rows       Zeilen vor den Daten (Kopf), Standard 0
 *   date_col        Spalte mit Datum oder Datum und Uhrzeit
 *   time_col        Spalte mit der Uhrzeit, wenn getrennt (sonst null)
 *   tz              Zeitzone der Stempel ohne Angabe (Standard die der Installation)
 *   value_col       Spalte mit dem Wert
 *   value_kind      counter (Zählerstand: letzter Wert je Tag) |
 *                   consumption (Verbrauch je Intervall: Summe je Tag)
 *   unit_factor     Faktor auf die Werte, z. B. 0,001 für Wh → kWh (Standard 1)
 *   interval_stamp  start | end — ein Intervall, das um 00:00 endet, gehört zum Vortag
 *   start_counter   Stand zu Beginn des ersten Tages (nur consumption auf Zählerständen)
 *
 * Ergebnis:
 *   counter                       → Ablesungen je Tag (Überschreiben je Datum)
 *   consumption, Zeitraum-Zähler  → Tageszeiträume (wie der Zeitraum-Import)
 *   consumption, Zählerstände     → Stände, aufsummiert ab einem Anker: einer
 *     Ablesung am ersten Tag oder `start_counter`. Der Stand am Ende eines
 *     Tages steht am Folgetag (00:00). Ohne Anker 400 errors.import.anchorMissing.
 */
final class SeriesImportService
{
    public function __construct(
        private ReadingImportService $import,
        private ReadingService $readings,
        private MeterService $meters,
        private PeriodService $periods,
        private SettingsService $settings,
        private I18nService $i18n,
        private ?IntervalService $intervals = null,   // v3.3.0 (F1021)
    ) {}

    /**
     * v3.3.0 (F1021) — Werte feiner als eine Stunde als Viertelstunden: der
     * häufigste Abstand der Stempel ist der Takt (15, 30 oder 60 Minuten); ein
     * Verbrauch je Intervall verteilt sich gleichmäßig auf seine
     * Viertelstunden, bei Zählerständen die Differenz zum vorigen Stand. Gröber
     * (Tageswerte): null.
     *
     * @param array<int,float> $points UTC-Stempel → Wert
     * @return array{step:int, slots: array<int,float>}|null
     */
    private function intervalSlots(array $points, string $kind, string $stamp): ?array
    {
        if (count($points) < 2) return null;
        ksort($points);
        $ts = array_keys($points);
        $diffs = [];
        for ($i = 1; $i < count($ts); $i++) $diffs[] = $ts[$i] - $ts[$i - 1];
        $freq = array_count_values($diffs);
        arsort($freq);
        $step = (int)array_key_first($freq);
        if (!in_array($step, [900, 1800, 3600], true)) return null;
        $q = IntervalService::STEP;
        $slots = [];
        if ($kind === 'consumption') {
            foreach ($points as $t => $v) {
                $start = $stamp === 'end' ? $t - $step : $t;
                for ($s = $start; $s < $start + $step; $s += $q) $slots[intdiv($s, $q) * $q] = $v * $q / $step;
            }
        } else {
            $prevT = null; $prevV = null;
            foreach ($points as $t => $v) {
                if ($prevT !== null && $t - $prevT === $step && $v >= $prevV) {
                    for ($s = $prevT; $s < $t; $s += $q) $slots[intdiv($s, $q) * $q] = ($v - $prevV) * $q / $step;
                }
                $prevT = $t; $prevV = $v;
            }
        }
        return $slots === [] ? null : ['step' => $step, 'slots' => $slots];
    }

    /** @return array<string,mixed> */
    public function import(string $utility, string $meterId, string $csv, array $mapping, bool $dryRun = false): array
    {
        if (!Utilities::exists($utility) || !Utilities::isCumulative($utility)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.common.unknownUtility', ['utility' => $utility]));
        }
        $meter = $this->meters->get($utility, $meterId)
            ?? throw new NotFoundException($this->i18n->t('errors.common.meterNotFound', ['id' => $meterId]));
        if (trim($csv) === '') throw new \InvalidArgumentException($this->i18n->t('errors.import.emptyCsv'));
        $m = $this->mapping($mapping);
        [$csv] = Encoding::normalizeCsv($csv);
        $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];
        $tz = new \DateTimeZone($m['tz']);

        $acc = self::emptyDays(); $skipped = 0; $errors = [];
        foreach ($lines as $no => $raw) {
            if ($no < $m['skip_rows'] || trim($raw) === '') continue;
            $sep = $m['delimiter'] ?? (str_contains($raw, ';') ? ';' : (str_contains($raw, "\t") ? "\t" : ','));
            $cells = str_getcsv($raw, $sep, '"', '');
            if (!self::addCells($acc, $cells, $m['value_col'], $m, $tz)) {
                $skipped++;
                if (count($errors) < 20) $errors[] = $this->i18n->t('errors.import.seriesRow', ['line' => $no + 1, 'value' => mb_substr(trim($raw), 0, 60)]);
                continue;
            }
        }
        ['days' => $days, 'points' => $points, 'read' => $read] = $acc;
        // v3.3.0 (F1021) — Takt 15, 30 oder 60 Minuten: auch je Viertelstunde aufbewahren
        $intervals = $this->intervalSlots($points, $m['value_kind'], $m['interval_stamp']);
        if ($days === []) throw new LocalizedException('errors.import.mappingInvalid', [], 'no rows');
        ksort($days);
        $result = ['rows_read' => $read, 'skipped' => $skipped, 'errors' => $errors, 'days' => count($days),
                   'from' => array_key_first($days), 'to' => array_key_last($days),
                   'total' => $m['value_kind'] === 'consumption' ? round(array_sum($days), 3) : null,
                   'value_kind' => $m['value_kind'],
                   'intervals' => $intervals === null ? null : ['step' => $intervals['step'], 'slots' => count($intervals['slots'])],
                   'preview' => array_map(fn($d, $v) => ['date' => $d, 'value' => round($v, 3)], array_slice(array_keys($days), 0, 10), array_slice(array_values($days), 0, 10))];
        $keepIntervals = function () use ($dryRun, $intervals, $utility, $meterId): void {
            if (!$dryRun && $intervals !== null && $this->intervals !== null) {
                $this->intervals->mergeEnergy($utility, $meterId, $intervals['slots'], 'import');
            }
        };

        // Zeitraum-Zähler: Tageszeiträume über den Zeitraum-Import
        if (($meter['capture'] ?? 'counter') === 'period') {
            if ($m['value_kind'] !== 'consumption') throw new LocalizedException('errors.import.mappingInvalid', [], 'counter on period meter');
            $text = implode("\n", array_map(fn($d, $v) => "$d;$d;" . round($v, 4), array_keys($days), array_values($days)));
            $r = $this->periods->importCsv($utility, $meterId, $text, $dryRun);
            $keepIntervals();
            return $result + ['target' => 'periods', 'result' => $r];
        }

        // Zählerstände
        if ($m['value_kind'] === 'counter') {
            $rows = self::readingRows($days, $m, null);
        } else {
            $first = (string)array_key_first($days);
            $anchor = $m['start_counter'];
            if ($anchor === null) {
                foreach ($this->readings->list($utility, $meterId) as $r) {
                    if (($r['date'] ?? '') === $first && empty($r['is_future'])) $anchor = (float)$r['counter'];
                }
            }
            if ($anchor === null) throw new LocalizedException('errors.import.anchorMissing', ['date' => $first], 'anchor missing');
            $rows = self::readingRows($days, $m, $anchor);
        }
        if ($dryRun) return $result + ['target' => 'readings', 'readings' => count($rows), 'dry_run' => true];
        $imported = $this->import->importRows($utility, $meterId, $rows);
        $keepIntervals();
        return $result + ['target' => 'readings', 'readings' => count($rows), 'result' => $imported];
    }

    /**
     * v3.14.0 (Paket B3) — Verdichtung je Tag, herausgelöst aus import(): eine Regel für den Zeitreihen-Import und den
     * Umzug aus einer anderen App (HouseholdImportService). Ein Sammler je Reihe: `days` (Tag → letzter Stand bzw.
     * Summe der Intervalle), `points` (UTC-Stempel → Wert, für die Viertelstunden), `read` (gelesene Werte).
     *
     * @return array{days: array<string,float>, points: array<int,float>, read: int}
     */
    public static function emptyDays(): array
    {
        return ['days' => [], 'points' => [], 'read' => 0];
    }

    /**
     * v3.14.0 (Paket B3) — eine Zeile in den Sammler: Stempel aus `date_col` (und `time_col`), Wert aus der Spalte
     * `$valueCol`, mal `unit_factor`. Den Tag bildet der Stempel in `$tz`; ein Intervall mit Endstempel
     * (`interval_stamp` end) gehört eine Sekunde früher, also endet 00:00 den Vortag. Zählerstände: der letzte Wert des
     * Tages; Verbrauch: die Summe. false: Datum oder Wert unlesbar (der Aufrufer zählt und meldet die Zeile).
     * `$keepPoints` false: ohne die Stempel (der Umzug schreibt keine Viertelstunden; die Tage hängen nicht daran).
     *
     * @param list<string|null> $cells
     * @param array<string,mixed> $m geprüfte Zuordnung (mapping())
     * @param array{days: array<string,float>, points: array<int,float>, read: int} $acc
     */
    public static function addCells(array &$acc, array $cells, int $valueCol, array $m, \DateTimeZone $tz, bool $keepPoints = true): bool
    {
        $stampAt = self::stampOf((string)($cells[$m['date_col']] ?? ''), $m['time_col'] !== null ? (string)($cells[$m['time_col']] ?? '') : '', $tz);
        $date = $stampAt === null ? null : ($m['interval_stamp'] === 'end' ? $stampAt->modify('-1 second') : $stampAt)->format('Y-m-d');
        $value = ReadingImportService::parseNum(trim((string)($cells[$valueCol] ?? '')));
        if ($date === null || $value === null) return false;
        $value *= $m['unit_factor'];
        $acc['read']++;
        if ($keepPoints) {
            $points = &$acc['points'];
            $ts = $stampAt->getTimestamp();
            // Herbst, Stempel ohne Zeitzone: die doppelte Stunde steht zweimal mit
            // derselben Ortszeit da, PHP liest beide als Winterzeit. Das erste
            // Vorkommen war die Sommerzeit — eine Stunde früher.
            if (isset($points[$ts]) && !isset($points[$ts - 3600])
                && $stampAt->setTimestamp($ts - 3600)->format('Y-m-d H:i') === $stampAt->format('Y-m-d H:i')) {
                $points[$ts - 3600] = $points[$ts];
            }
            $points[$ts] = $value;
        }
        if ($m['value_kind'] === 'counter') $acc['days'][$date] = $value;                   // letzter Wert des Tages
        else $acc['days'][$date] = ($acc['days'][$date] ?? 0.0) + $value;                   // Summe der Intervalle
        return true;
    }

    /**
     * v3.14.0 (Paket B3) — Ablesungen aus den Tageswerten, herausgelöst aus import(): Zählerstände je Tag wie gelesen;
     * Verbrauch aufsummiert ab `$anchor`, der Stand am Ende eines Tages steht am Folgetag (00:00), mit `start_counter`
     * dazu der Anker am ersten Tag.
     *
     * @param array<string,float> $days nach Tag sortiert
     * @param array<string,mixed> $m geprüfte Zuordnung (mapping())
     * @return list<array{date:string, counter:float, note:string, is_estimated:bool}>
     */
    public static function readingRows(array $days, array $m, ?float $anchor): array
    {
        if ($m['value_kind'] === 'counter') {
            return array_map(fn($d, $v) => ['date' => $d, 'counter' => round($v, 4), 'note' => '', 'is_estimated' => false],
                array_keys($days), array_values($days));
        }
        $first = (string)array_key_first($days);
        $rows = []; $cum = $anchor;
        foreach ($days as $d => $v) {
            $cum += $v;
            $rows[] = ['date' => date('Y-m-d', (int)strtotime("$d +1 day")), 'counter' => round($cum, 4), 'note' => '', 'is_estimated' => false];
        }
        if ($m['start_counter'] !== null) array_unshift($rows, ['date' => $first, 'counter' => round($anchor, 4), 'note' => '', 'is_estimated' => false]);
        return $rows;
    }

    /**
     * @return array<string,mixed> geprüfte Zuordnung
     * v3.14.0 (Paket B3) — öffentlich: Der Umzug prüft seine gemeinsamen Felder nach derselben Regel.
     */
    public function mapping(array $in): array
    {
        $int = function (string $k, ?int $def) use ($in): ?int {
            $v = $in[$k] ?? $def;
            if ($v === null || $v === '') return $def;
            if (!is_numeric($v) || (int)$v < 0 || (int)$v > 200) throw new LocalizedException('errors.import.mappingInvalid', ['field' => $k], "mapping $k");
            return (int)$v;
        };
        $date = $int('date_col', 0);
        $value = $int('value_col', null);
        if ($value === null) throw new LocalizedException('errors.import.mappingInvalid', ['field' => 'value_col'], 'mapping value_col');
        $kind = (string)($in['value_kind'] ?? 'consumption');
        $stamp = (string)($in['interval_stamp'] ?? 'start');
        $factor = $in['unit_factor'] ?? 1;
        $factor = is_string($factor) ? ReadingImportService::parseNum($factor) : (is_numeric($factor) ? (float)$factor : null);
        $tz = (string)($in['tz'] ?? '') ?: (string)$this->settings->get('timezone', 'Europe/Berlin');
        $delim = $in['delimiter'] ?? null;
        $start = $in['start_counter'] ?? null;
        $start = $start === null || $start === '' ? null : (is_string($start) ? ReadingImportService::parseNum($start) : (is_numeric($start) ? (float)$start : null));
        if (!in_array($kind, ['counter', 'consumption'], true) || !in_array($stamp, ['start', 'end'], true)
            || $factor === null || $factor <= 0 || !in_array($tz, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)
            || ($delim !== null && $delim !== '' && !in_array($delim, [';', ',', "\t"], true))
            || (($in['start_counter'] ?? null) !== null && ($in['start_counter'] ?? '') !== '' && $start === null)) {
            throw new LocalizedException('errors.import.mappingInvalid', [], 'mapping');
        }
        return ['skip_rows' => $int('skip_rows', 0), 'date_col' => $date, 'time_col' => $int('time_col', null), 'value_col' => $value,
                'value_kind' => $kind, 'interval_stamp' => $stamp, 'unit_factor' => $factor, 'tz' => $tz,
                'delimiter' => $delim === '' ? null : $delim, 'start_counter' => $start];
    }

    /**
     * Zeitpunkt eines Stempels in der Zeitzone der Installation. Akzeptiert
     * `TT.MM.JJJJ[ HH:MM[:SS]]`, `JJJJ-MM-TT[ HH:MM]` und ISO 8601 mit Offset
     * (`2025-03-30T01:00:00+01:00`, `…Z`). Den Tag bildet der Aufrufer: Ein
     * Intervall mit Endstempel 00:00 gehört zum Vortag.
     * v3.14.0 (Paket B3) — statisch, für addCells() (unverändert).
     * v3.14.0 — Kalenderprüfung in beiden Zweigen (Dates::isIsoDate, isClock): Einen Stempel, den es nicht gibt
     * (30.02., 31.04., 24:30), rollte PHP still auf einen anderen Tag; jetzt null wie ein unlesbares Datum.
     */
    public static function stampOf(string $dateCell, string $timeCell, \DateTimeZone $tz): ?\DateTimeImmutable
    {
        $s = trim($dateCell . ($timeCell !== '' ? ' ' . trim($timeCell) : ''));
        if ($s === '') return null;
        $dt = null;
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{1,2}:\d{2}(?::\d{2})?)(?:\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $s, $x)) {
            if (!Dates::isIsoDate($x[1]) || !self::isClock($x[2])) return null;
            try { $dt = (new \DateTimeImmutable("$x[1]T$x[2]$x[3]"))->setTimezone($tz); } catch (\Exception) { return null; }
        } else {
            $parts = preg_split('/[ T]+/', $s, 2) ?: [];
            $iso = Dates::parseUserDate((string)($parts[0] ?? ''), $err);
            if ($iso === null) return null;
            $time = (string)($parts[1] ?? '00:00');
            if (!self::isClock($time)) return null;
            try { $dt = new \DateTimeImmutable("$iso $time", $tz); } catch (\Exception) { return null; }
        }
        return $dt;
    }

    /**
     * v3.14.0 — eine Uhrzeit `H:MM` oder `H:MM:SS`, die es gibt: 0:00 bis 23:59:59. Dazu genau 24:00 (auch 24:00:00)
     * als Ende des Tages, also 0:00 des Folgetags, wie bisher; so schreiben manche Portale das Ende eines Intervalls.
     * Minuten ab 60 weist schon DateTimeImmutable ab; Stunden ab 24 und Sekunde 60 rollte es weiter.
     */
    private static function isClock(string $time): bool
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/D', $time, $c)) return false;
        [$h, $m, $sec] = [(int)$c[1], (int)$c[2], (int)($c[3] ?? 0)];
        if ($h === 24) return $m === 0 && $sec === 0;
        return $h <= 23 && $sec <= 59;
    }
}
