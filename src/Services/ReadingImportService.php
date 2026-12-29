<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Support\Csv;
use Energietracker\Support\Dates;
use Energietracker\Support\DaySlots;
use Energietracker\Support\FieldRules;
use Energietracker\Http\NotFoundException;
use Energietracker\Support\Encoding;

/**
 * Bulk import of meter readings (F-06, v1.1.0).
 *
 * Two layers:
 *
 *   importCsv()  — parses a delimited text body and hands the rows to
 *                  importRows(). This is the layer the CSV upload uses.
 *
 *   importRows() — source-agnostic core. Takes already-parsed rows
 *                  ([{date, counter, note?, is_estimated?}, …]) and writes
 *                  them to a meter, overwriting any existing reading on the
 *                  same date. A future smart-meter sync (push / pull) can
 *                  reuse importRows() directly without touching CSV parsing.
 *
 * Overwrite semantics: if a reading already exists for (meter, date) it is
 * updated in place; otherwise a new reading is created. The result report
 * counts `imported` (new), `overwritten` (updated) and `skipped` (rows that
 * could not be parsed), plus a per-row `errors` list.
 *
 * CSV format (header row optional, auto-detected):
 *   datum;zählerstand;notiz;geschätzt
 *   01.01.2023;12345.6;Jahresanfang;false
 *   2023-03-01;12567,8;;
 *
 * - Separator: ';' preferred, ',' as fallback.
 * - Date:      DD.MM.YYYY or ISO YYYY-MM-DD.
 * - Counter:   German decimal comma accepted.
 * - geschätzt: true/false/1/0/ja/nein/x/'' (empty = false).
 */
final class ReadingImportService
{
    public function __construct(
        private ReadingService $readings,
        private MeterService $meters,
        private I18nService $i18n,
    ) {}

    /**
     * Parse a CSV body and import it into the given meter.
     *
     * v2.12.0 (Review UI-23) — `$dryRun`: nur lesen, nichts schreiben. Die
     * Antwort trägt dann zusätzlich `rows` (die gelesenen Zeilen) und
     * `dry_run: true`; die Oberfläche zeigt daraus eine Vorschau mit
     * Rückgang, Sprung, Zukunft und Überschreiben, bevor importiert wird.
     *
     * @return array{imported:int,overwritten:int,skipped:int,errors:string[]}
     */
    public function importCsv(string $utility, string $meterId, string $csv, bool $dryRun = false): array
    {
        if (!Utilities::exists($utility)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.common.unknownUtility', ['utility' => $utility]));
        }
        if (trim($csv) === '') {
            throw new \InvalidArgumentException($this->i18n->t('errors.import.emptyCsv'));
        }
        // v2.6.0 — BOM und Windows-1252 (Excel unter deutschem Windows)
        [$csv, $convertedFrom] = Encoding::normalizeCsv($csv);

        // v3.12.0 — Datensätze statt Zeilen (Support\Csv::records): Eine mehrzeilige Notiz des eigenen
        // Exports steht in Anführungszeichen und gehört zu einem Datensatz. Bisher zerfiel sie, die
        // Notiz endete nach der ersten Zeile, und „Geschätzt“ kippte auf nein.
        $rows = [];
        $has = [];
        $errors = [];
        $skipped = 0;
        $otherMeter = 0;
        // Positionen: Datum, Stand, Notiz, geschätzt — oder aus der Kopfzeile.
        $cols = ['date' => 0, 'counter' => 1, 'note' => 2, 'estimated' => 3, 'meter' => null, 'price' => null,
                 'billing_only' => null, 'reported_on' => null, 'verified' => null, 'future' => null, 'time' => null];
        $sep = null;
        $first = true;

        foreach (Csv::records($csv) as ['line' => $lineNum, 'text' => $raw]) {
            $lineNo = $lineNum - 1;   // Meldungen zählen wie bisher ab 1 ($lineNo + 1)
            // v3.12.0 — nur das Zeilenende weg, nicht den Leerraum der letzten Zelle (Notiz): Die Rundreise
            // Export → Import kürzte „  Notiz  “ bisher auf „Notiz“
            $line = rtrim($raw, "\r\n");
            if (trim($line) === '') continue;
            $sep ??= str_contains($line, ';') ? ';' : ',';
            // str_getcsv statt explode: Der eigene Export setzt Zellen mit
            // Semikolon in Anführungszeichen (Notizen).
            $parts = str_getcsv($line, $sep, '"', '');

            // Kopfzeile auf der ersten nicht leeren Zeile: Spalten per Name.
            // v2.6.0 — so passt auch der eigene readings.csv-Export
            // (Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;…), der sich
            // bisher nicht wieder einlesen ließ.
            // v3.1.0 (Review I18N-11) — Kopf ist, was nicht mit Datum oder Zahl
            // beginnt; die Spaltennamen kennt der Import aus allen Sprachkatalogen.
            if ($first) {
                $first = false;
                if ($this->isHeader($parts)) {
                    $cols = $this->columnsFromHeader($parts) ?? $cols;
                    continue;
                }
            }

            if (count($parts) < 2) {
                $skipped++;
                $errors[] = $this->i18n->t('errors.import.tooFewColumns', ['line' => $lineNo + 1]);
                continue;
            }
            // Export mehrerer Zähler: nur die Zeilen dieses Zählers übernehmen.
            if ($cols['meter'] !== null && trim((string)($parts[$cols['meter']] ?? '')) !== $meterId) {
                $otherMeter++;
                continue;
            }

            $iso = Dates::parseUserDate(trim((string)($parts[$cols['date']] ?? '')), $dateError);
            if ($iso === null) {
                $skipped++;
                $errors[] = $this->i18n->t($dateError === 'monthFirst' ? 'errors.import.dateMonthFirst' : 'errors.import.dateUnrecognized',
                    ['line' => $lineNo + 1, 'value' => trim((string)($parts[$cols['date']] ?? ''))]);
                continue;
            }

            $counter = $this->parseNum(trim((string)($parts[$cols['counter']] ?? '')));
            if ($counter === null) {
                $skipped++;
                $errors[] = $this->i18n->t('errors.import.counterNotNumeric',
                    ['line' => $lineNo + 1, 'value' => trim((string)($parts[$cols['counter']] ?? ''))]);
                continue;
            }

            $row = [
                'line'         => $lineNo + 1,
                'date'         => $iso,
                'counter'      => $counter,
                // v3.12.0 — das Schutz-Apostroph des Exports fällt wieder weg (Support\Csv::unguard)
                'note'         => $cols['note'] !== null && isset($parts[$cols['note']]) ? Csv::unguard((string)$parts[$cols['note']]) : '',   // v3.12.0 — ohne trim
                'is_estimated' => $cols['estimated'] !== null && isset($parts[$cols['estimated']])
                    ? $this->parseBool(trim((string)$parts[$cols['estimated']])) : false,
            ];
            // v3.12.0 — Preis je Ablesung, wenn die Kopfzeile ihn nennt (der eigene Export: „Preis (ct)“);
            // ein leeres Feld lässt den Preis, wie er ist
            $priceCell = $cols['price'] !== null ? trim((string)($parts[$cols['price']] ?? '')) : '';
            if ($priceCell !== '') {
                $price = $this->parseNum($priceCell);
                if ($price === null || $price < 0) {
                    $skipped++;
                    $errors[] = $this->i18n->t('errors.import.priceNotNumeric', ['line' => $lineNo + 1, 'value' => $priceCell]);
                    continue;
                }
                $row['price_cents'] = $price;
            }
            // v3.13.0 (K2d) — Merker aus den Spalten des eigenen Exports: „nur für die Abrechnung“, „Stand ist
            // richtig“ (ja in jeder Sprache wie „Geschätzt“), „gemeldet am“ (leer = nicht gemeldet). Nur, wenn die
            // Datei die Spalte hat; sonst bleiben die Merker eines vorhandenen Stands, wie sie sind.
            foreach (['billing_only' => 'is_billing_only', 'verified' => 'is_verified'] as $col => $field) {
                if ($cols[$col] !== null) $row[$field] = $this->parseBool(trim((string)($parts[$cols[$col]] ?? '')));
            }
            // v3.15.0 (P6, E27) — „Zukunft“ des eigenen Exports: Ein vorgemerkter Stand bleibt auch nach seinem Tag
            // vorgemerkt (ReadingService::upsertMany); bis v3.14 kam er als gewöhnlicher Stand zurück
            if ($cols['future'] !== null && $this->parseBool(trim((string)($parts[$cols['future']] ?? '')))) $row['is_future'] = true;
            if ($cols['reported_on'] !== null) {
                $cell = trim((string)($parts[$cols['reported_on']] ?? ''));
                $rep = $cell === '' ? '' : Dates::parseUserDate($cell);
                if ($rep === null) {
                    $skipped++;
                    $errors[] = $this->i18n->t('errors.import.dateUnrecognized', ['line' => $lineNo + 1, 'value' => $cell]);
                    continue;
                }
                $row['reported_on'] = $rep;
            }
            // v3.15.0 (E44) — „Uhrzeit“ des eigenen Exports (die Uhrzeit des Werts, `time_of_day`, die der Push um
            // Mitternacht schreibt), nur mit Spalte und nur im eigenen Export (Spalte Zähler-ID): Eine fremde Datei
            // „Datum;Uhrzeit;Zählerstand“ meint die Uhrzeit der Ablesung, nicht die des Pushs, und bleibt wie bis 3.14. Leer
            // entfernt sie; eine Uhrzeit, die die App nicht lesen kann, lässt sie weg (der Stand kommt)
            if ($cols['time'] !== null && $cols['meter'] !== null
                && ($tod = self::parseClock((string)($parts[$cols['time']] ?? ''))) !== null) $row['time_of_day'] = $tod;
            // v3.13.0 (Paket F) — Notiz über der Grenze: Zeile mit Meldung (auch im Trockenlauf), nie gekürzt
            $noteMax = \Energietracker\Support\TextLimits::of('readings', 'note');
            if (($noteLen = \Energietracker\Support\TextLimits::length($row['note'])) > $noteMax) {
                $skipped++;
                $errors[] = $this->i18n->t('errors.import.noteTooLong', ['line' => $lineNo + 1, 'max' => $noteMax, 'length' => $noteLen]);
                continue;
            }
            // v3.15.0 — welche Spalten die Datei für diese Zeile hat (Notiz, „geschätzt“): ohne Spalte bleibt der
            // gespeicherte Wert eines ersetzten Stands (protectStored)
            $has[count($rows)] = [
                'note'      => $cols['note'] !== null && isset($parts[$cols['note']]),
                'estimated' => $cols['estimated'] !== null && isset($parts[$cols['estimated']]),
            ];
            $rows[] = $row;
        }
        // v3.12.0 — keine Zeile erkannt und nichts gemeldet (etwa JSON statt CSV): 400 statt „0 übernommen“
        if ($rows === [] && $errors === [] && $skipped === 0 && $otherMeter === 0) {
            throw new \InvalidArgumentException($this->i18n->t('errors.import.noRows'));
        }
        $meter = $this->meters->get($utility, $meterId);
        if (!$meter) {
            throw new NotFoundException($this->i18n->t('errors.common.meterNotFound', ['id' => $meterId]));
        }
        // v3.15.0 — gespeicherte Stände schützen, wie der Umzug seit v3.14 (im Trockenlauf dieselbe Rechnung)
        [$write, $unchanged, $effects] = $this->protectStored($utility, $meter, $rows, $has);

        if ($dryRun) {
            $report = [
                'imported'    => 0,
                'overwritten' => 0,
                'skipped'     => $skipped,
                'errors'      => $errors,
                'dry_run'     => true,
                // v3.15.1 (#141) — additiv je Zeile: die Wirkung, die der Import hat, und der Stand, den sie trifft
                'rows'        => array_map(fn(array $row, array $e): array => $row + $e, $rows, $effects),
                'unchanged'   => $unchanged,   // v3.15.0 — additiv: Zeilen, die einen gleichen Stand nicht anfassen
            ];
            if ($convertedFrom !== null) $report['encoding_converted_from'] = $convertedFrom;
            if ($otherMeter > 0) $report['other_meter_rows'] = $otherMeter;
            return $report;
        }

        $report = $write === [] ? ['imported' => 0, 'overwritten' => 0, 'skipped' => 0, 'errors' => []]
            : $this->importRows($utility, $meterId, $write);
        $report['unchanged'] = $unchanged;   // v3.15.0 — additiv
        $report['skipped'] += $skipped;
        $report['errors']   = array_merge($errors, $report['errors']);
        if ($convertedFrom !== null) $report['encoding_converted_from'] = $convertedFrom;
        if ($otherMeter > 0) $report['other_meter_rows'] = $otherMeter;
        return $report;
    }

    /**
     * Spaltenpositionen aus einer Kopfzeile. Null, wenn Datum oder Stand
     * fehlen — dann gelten die festen Positionen.
     *
     * @param list<string|null> $header
     * @return array{date:int,counter:int,note:?int,estimated:?int,meter:?int}|null
     */
    private function columnsFromHeader(array $header): ?array
    {
        // v3.1.0 — dazu die Namen aus csvLocal.readings.* aller Sprachen
        $find = function (array $names, string $localKey) use ($header): ?int {
            $names = array_merge($names, array_map([self::class, 'fold'], array_values($this->i18n->valuesInAllLanguages($localKey))));
            foreach ($header as $i => $h) {
                if (in_array(self::fold((string)$h), $names, true)) return $i;
            }
            return null;
        };
        $date    = $find(['datum', 'date'], 'csvLocal.readings.date');
        $counter = $find(['zaehlerstand', 'zahlerstand', 'stand', 'counter', 'value', 'wert'], 'csvLocal.readings.reading');
        if ($date === null || $counter === null) return null;
        return [
            'date'      => $date,
            'counter'   => $counter,
            'note'      => $find(['notiz', 'note', 'bemerkung'], 'csvLocal.readings.note'),
            'estimated' => $find(['geschaetzt', 'geschatzt', 'estimated'], 'csvLocal.readings.estimated'),
            'meter'     => $find(['zaehler-id', 'meter_id', 'meter-id'], 'csvLocal.readings.meterId'),
            'price'     => $find(['preis', 'price', 'price_cents'], 'csvLocal.readings.price'),   // v3.12.0
            // v3.13.0 (K2d) — die Merker des eigenen Exports (verlustfreie Rundreise); fehlt die Spalte, bleiben sie
            'billing_only' => $find(['nur-abrechnung', 'is_billing_only', 'billing_only'], 'csvLocal.readings.billingOnly'),
            'reported_on'  => $find(['gemeldet-am', 'reported_on'], 'csvLocal.readings.reportedOn'),
            'verified'     => $find(['bestaetigt', 'is_verified', 'verified'], 'csvLocal.readings.verified'),
            'future'       => $find(['zukunft', 'is_future', 'future'], 'csvLocal.readings.future'),   // v3.15.0 (P6, E27)
            'time'         => $find(['uhrzeit', 'time_of_day'], 'csvLocal.readings.timeOfDay'),   // v3.15.0 (E44)
        ];
    }

    /**
     * v3.15.0 (E44) — Uhrzeit einer Zelle als `HH:MM` (Regel 'time' der Ablesung, 00:00 bis 23:59), auch `H:MM` und mit
     * Sekunden (sie fallen weg; so speichert eine Tabellenkalkulation die Zelle oft). Leer: '' (keine Uhrzeit). Null: nicht
     * lesbar.
     */
    public static function parseClock(string $s): ?string
    {
        $s = trim($s, " \t\"'");
        if ($s === '') return '';
        if (preg_match('/^(\d{1,2}):([0-5]\d)(?::[0-5]\d)?$/D', $s, $c) !== 1) return null;
        $hm = sprintf('%02d:%s', (int)$c[1], $c[2]);
        return preg_match(\Energietracker\Support\FieldRules::TIME_PATTERN, $hm) === 1 ? $hm : null;
    }

    /**
     * v3.15.0 — Gespeicherte Stände an Tagen der Datei schützen, wie der Umzug seit v3.14 (HouseholdImportService):
     *  - Was die Datei für einen gespeicherten Stand nicht nennt, bleibt: seine Notiz, wenn die Zeile keine hat (keine
     *    Spalte oder leere Zelle; eine leere Zelle löscht nichts, wie beim Preis), „geschätzt“, wenn die Datei keine
     *    Spalte dafür hat. Mit Spalte gilt die Datei (verlustfreie Rundreise des eigenen Exports, v3.13.0 K2d).
     *  - Ändert die Zeile danach nichts (derselbe Stand, dieselbe Notiz, dieselben Merker), bleibt der gespeicherte
     *    Stand unberührt, samt Herkunft und Prüfmarke; er zählt als `unchanged`, nicht mehr als überschrieben.
     * Bis v3.14 leerte der Import Notiz und „geschätzt“, auch an unveränderten Tagen.
     * Nur für den CSV-Import je Zähler: evcc und Zeitreihen schreiben über importRows() wie bisher.
     *
     * v3.15.1 (#141) — Hat die Datei mehrere Zeilen für denselben Stand (DaySlots: Tag, am Tauschtag Tag und Gerät), gilt
     * die letzte, wie die Vorschau sagt. Erst sie bestimmen, dann mit dem Bestand vergleichen: Verglichen je Zeile, entfiel
     * die letzte als unverändert, die frühere blieb übrig und überschrieb den Stand. Die abgelösten Zeilen ändern nichts und
     * zählen als `unchanged`. Eine Zeile, deren Stand das Speichern nicht annimmt, löst keine ab.
     *
     * @param array<string,mixed> $meter
     * @param list<array<string,mixed>> $rows
     * @param array<int,array{note:bool,estimated:bool}> $has Spalten der Datei je Zeile
     * @return array{0:list<array<string,mixed>>,1:int,2:list<array{effect:string,replaces:?string}>}
     *         [zu schreibende Zeilen, unveränderte, Wirkung je Zeile: new, overwrite, same, superseded]
     */
    private function protectStored(string $utility, array $meter, array $rows, array $has): array
    {
        $slots = new DaySlots($meter, $rows);
        foreach ($this->readings->list($utility, (string)$meter['id']) as $old) {
            if (is_string($old['date'] ?? null)) $slots->put($old, $old);
        }
        $last = [];
        $price = [];   // der Preis bleibt, wenn ihn nur eine abgelöste Zeile nennt (ein leeres Feld lässt ihn, wie er ist)
        foreach ($rows as $i => $row) {
            if (FieldRules::counter($row['counter']) === null) continue;
            $last[$slots->key($row)] = $i;
            if (isset($row['price_cents'])) $price[$slots->key($row)] = $row['price_cents'];
        }
        $write = [];
        $effects = [];
        $unchanged = 0;
        foreach ($rows as $i => $row) {
            $key = $slots->key($row);
            if (isset($last[$key]) && $last[$key] !== $i && FieldRules::counter($row['counter']) !== null) {
                $effects[$i] = ['effect' => 'superseded', 'replaces' => null];
                $unchanged++;
                continue;
            }
            if (isset($price[$key])) $row['price_cents'] ??= $price[$key];
            $old = $slots->get($row);
            $effects[$i] = ['effect' => $old === null ? 'new' : 'same', 'replaces' => isset($old['id']) ? (string)$old['id'] : null];
            if ($old !== null) {
                $noteInFile = ($has[$i]['note'] ?? false) && (string)($row['note'] ?? '') !== '';
                if (!$noteInFile) $row['note'] = is_string($old['note'] ?? null) ? $old['note'] : '';
                if (!($has[$i]['estimated'] ?? false)) $row['is_estimated'] = !empty($old['is_estimated']);
                if (self::changesNothing($old, $row)) { $unchanged++; continue; }
                $effects[$i]['effect'] = 'overwrite';
            }
            $write[] = $row;
        }
        return [$write, $unchanged, $effects];
    }

    /**
     * v3.15.0 — Schriebe ReadingService::upsertMany die Zeile über den gespeicherten Stand, ohne etwas zu ändern?
     * Verglichen wird, was die Zeile schreibt: Stand, Notiz, „geschätzt“, Preis (nur mit Preis) und die Merker der
     * Datei (nur mit Spalte; gesetzt heißt ja bzw. ein Tag).
     *
     * @param array<string,mixed> $old
     * @param array<string,mixed> $row
     */
    private static function changesNothing(array $old, array $row): bool
    {
        if (!is_numeric($old['counter'] ?? null) || (float)$old['counter'] !== (float)$row['counter']) return false;
        if ((string)($old['note'] ?? '') !== (string)($row['note'] ?? '')) return false;
        if (!empty($old['is_estimated']) !== !empty($row['is_estimated'])) return false;
        if (array_key_exists('price_cents', $row) && !(is_numeric($old['price_cents'] ?? null)
            && (float)$old['price_cents'] === (float)$row['price_cents'])) return false;
        foreach (['is_billing_only', 'is_verified'] as $f) {
            if (array_key_exists($f, $row) && ($row[$f] === true) !== (($old[$f] ?? false) === true)) return false;
        }
        if (array_key_exists('reported_on', $row)) {
            $new = is_string($row['reported_on']) ? $row['reported_on'] : '';
            if ($new !== (is_string($old['reported_on'] ?? null) ? $old['reported_on'] : '')) return false;
        }
        // v3.15.0 (E44) — die Uhrzeit nur mit Spalte (leer heißt keine)
        if (array_key_exists('time_of_day', $row)
            && (string)$row['time_of_day'] !== (is_string($old['time_of_day'] ?? null) ? $old['time_of_day'] : '')) return false;
        return true;
    }

    /**
     * Source-agnostic import core. Writes already-parsed rows to a meter,
     * overwriting any existing reading on the same date.
     *
     * Each row: ['date' => 'YYYY-MM-DD', 'counter' => float,
     *            'note' => ?string, 'is_estimated' => ?bool]
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array{imported:int,overwritten:int,skipped:int,errors:string[]}
     */
    public function importRows(string $utility, string $meterId, array $rows): array
    {
        $meter = $this->meters->get($utility, $meterId);
        if (!$meter) {
            throw new NotFoundException($this->i18n->t('errors.common.meterNotFound', ['id' => $meterId]));
        }

        $valid = [];
        $skipped = 0;
        $errors = [];
        foreach ($rows as $i => $row) {
            if ((string)($row['date'] ?? '') === '' || !array_key_exists('counter', $row)) {
                $skipped++;
                $errors[] = $this->i18n->t('errors.import.rowIncomplete', ['line' => (int)($row['line'] ?? $i + 1)]);
                continue;
            }
            $valid[] = $row + ['line' => $i + 1];
        }

        // v2.6.0 — ein Lese- und ein Schreibvorgang statt je Zeile (linear).
        $report = $this->readings->upsertMany($utility, $meterId, $valid);
        $report['skipped'] += $skipped;
        $report['errors']   = array_merge($errors, $report['errors']);
        return $report;
    }

    /**
     * v3.1.0 — Spaltenname zum Vergleich: klein, ohne Akzente und Umlaute, ohne
     * Einheit in Klammern („Prix (ct)" → „prix", „Zählerstand" → „zaehlerstand").
     */
    public static function fold(string $s): string
    {
        $s = mb_strtolower(trim($s, " \t\"'\u{FEFF}"));
        $s = (string)preg_replace('/\s*\(.*\)\s*$/u', '', $s);
        return strtr($s, [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u',
        ]);
    }

    /** @param list<string|null> $parts */
    private function isHeader(array $parts): bool
    {
        $first = trim((string)($parts[0] ?? ''), " \t\"'");
        return preg_match('/\p{L}/u', implode('', array_map('strval', $parts))) === 1
            && Dates::parseUserDate($first) === null && $this->parseNum($first) === null;
    }

    public static function parseNum(string $s): ?float
    {
        // Accept "12345.6", "12345,6", "12.345,6", "12,345.6", quoted or spaced.
        $raw = trim($s, " \t\"'");
        // v2.12.0 — Leerzeichen und Apostroph als Tausendertrenner
        // („1 395,2" in Frankreich, „1'395.2" in der Schweiz)
        $raw = str_replace([' ', "\u{00A0}", "\u{202F}", "'", '’'], '', $raw);
        if ($raw === '') return null;
        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            // The rightmost separator is the decimal separator.
            if (strrpos($raw, ',') > strrpos($raw, '.')) {
                $raw = str_replace('.', '', $raw);   // '.' = thousands
                $raw = str_replace(',', '.', $raw);  // ',' = decimal
            } else {
                $raw = str_replace(',', '', $raw);   // ',' = thousands
            }
        } elseif (str_contains($raw, ',')) {
            $raw = str_replace(',', '.', $raw);
        }
        return is_numeric($raw) ? (float)$raw : null;
    }

    /** v3.1.0 — „ja" in jeder Sprache des Katalogs (oui, sì, sí, sim …), „geschätzt" ebenso. */
    private function parseBool(string $s): bool
    {
        $yes = array_map([self::class, 'fold'], array_merge(
            ['1', 'true', 'ja', 'yes', 'x', 'wahr', 'geschätzt'],
            array_values($this->i18n->valuesInAllLanguages('common.yes')),
            array_values($this->i18n->valuesInAllLanguages('csvLocal.readings.estimated')),
        ));
        return in_array(self::fold($s), $yes, true);
    }
}
