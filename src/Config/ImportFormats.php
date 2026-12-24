<?php
declare(strict_types=1);

namespace Energietracker\Config;

use Energietracker\Services\ReadingImportService;
use Energietracker\Services\SeriesImportService;
use Energietracker\Support\Csv;

/**
 * v3.15.0 (Paket P6, E14) — Bekannte Dateiformate für den Umzug: Erkennung am Kopf der Datei, vorbelegte Zuordnung.
 *
 * Eine Vorlage ist eine Signatur und eine Zuordnung. Die Signatur prüft den Kopf der Datei: Trennzeichen, die Zeilen
 * vor der Kopfzeile (Vorspann, je Zeile ein Muster), die Kopfzeile wörtlich (Zellen ohne Leerraum und Anführungszeichen)
 * und die erste Datenzeile (so viele Zellen wie der Kopf, das Datum im Muster der Vorlage und lesbar wie im Umzug, der
 * Wert eine Zahl). Passt sie, schlägt die App die Zuordnung vor; der Nutzer sieht sie im Dialog und kann jede Spalte
 * ändern. Die Erkennung schreibt nichts und wendet nichts an: Den Umzug startet erst die Zuordnung, die der Dialog
 * schickt, und die Vorschau bleibt Pflicht.
 *
 * Regeln für neue Vorlagen (Tor P6-F1, Vorklärung P6 §5):
 *  - nur mit einer echten Exportdatei an einer benannten Version, je Sprache bzw. Region eine eigene Signatur;
 *  - neutral benannt nach Aufbau und Spalten (E9), keine Namen von Apps, Geräten oder Portalen;
 *  - Varianten als eigene Signatur, nie eine Signatur so weit lockern, dass sie fremde Dateien trifft (Kreuztest);
 *  - `evidence` nennt Versionen und Tag des Belegs; die Anleitung Umzug zeigt beides (doc-claim import-formats).
 * `dialog` sagt, wohin eine Vorlage gehört: `move` (Umzug); Vorlagen für den Zeitreihen-Import (Netzportale, P6-F6)
 * bekämen `series`.
 *
 * Erstes Format ist die eigene Datei: Ablesungen im CSV-Format 1 (CsvExportService::readings), in drei Generationen
 * (neun Spalten bis 3.12, zwölf in 3.13 und 3.14, dreizehn seit 3.15 mit der Uhrzeit).
 * Zählerspalte ist der Name des Zählers (Spalte „Zaehler“): Daran erkennt der Umzug einen vorhandenen Zähler gleichen
 * Namens, und ein neuer Zähler heißt wie in der Quelle. Tragen zwei Zähler einer Datei denselben Namen, wählt der
 * Nutzer die Spalte „Zaehler-ID“.
 */
final class ImportFormats
{
    /** so viele Datensätze liest die Erkennung höchstens vom Anfang der Datei */
    public const HEAD_RECORDS = 64;

    /** Kopf der Ablesungen im CSV-Format 1 bis v3.12 (neun Spalten; Tag v1.1.0 bis v3.12.0, CsvExportService::readings). */
    private const OWN_READINGS_9 = ['Zaehler-ID', 'Zaehler', 'Geraet-ID', 'Datum', 'Zaehlerstand', 'Preis (ct)', 'Notiz', 'Geschaetzt', 'Zukunft'];

    /** Zuordnung beider Generationen: eine Zeile je Stand, Zähler aus „Zaehler“, Datum aus „Datum“, Stand aus „Zaehlerstand“. */
    private const OWN_READINGS_MAPPING = ['form' => 'long', 'date_col' => 3, 'time_col' => null, 'meter_col' => 1, 'value_col' => 4,
                                          'value_kind' => 'counter', 'interval_stamp' => 'start'];

    /**
     * v3.15.0 (P6, E27) — die Merker der Ablesung aus den Spalten der eigenen Datei (`field_cols`: Feld der Ablesung →
     * Spalte, HouseholdImportService::FIELD_COLS): Preis, Notiz, geschätzt, Zukunft; seit 3.13 dazu Nur-Abrechnung,
     * gemeldet am, bestätigt. Eine weitere Spalte des Exports (etwa die Uhrzeit einer Ablesung) kommt hier und in
     * FIELD_COLS additiv dazu, in einer neuen Generation.
     */
    private const OWN_READINGS_FIELDS_9 = ['price_cents' => 5, 'note' => 6, 'is_estimated' => 7, 'is_future' => 8];
    private const OWN_READINGS_FIELDS_12 = self::OWN_READINGS_FIELDS_9 + ['is_billing_only' => 9, 'reported_on' => 10, 'is_verified' => 11];
    /** v3.15.0 (E44) — dazu die Uhrzeit des Werts (Spalte „Uhrzeit“, `time_of_day`). */
    private const OWN_READINGS_FIELDS_13 = self::OWN_READINGS_FIELDS_12 + ['time_of_day' => 12];

    /**
     * Die Vorlagen. `delimiter` und die Zahl der Zeilen bis zu den Daten (`skip_rows` = Vorspann + Kopf) ergänzt
     * detect() in der Zuordnung.
     *
     * `evidence`: belegt von Version `from` bis `until` (null: bis heute, ein Test vergleicht mit dem Export dieser
     * Version), geprüft am Tag `checked`.
     *
     * @var array<string, array{dialog:string, name:string, delimiter:string, preamble:list<string>, header:list<string>,
     *      date:string, time:?string, mapping:array<string,mixed>, evidence:array{from:string, until:?string, checked:string}}>
     */
    public const FORMATS = [
        'own-readings-csv1-9' => [
            'dialog' => 'move', 'name' => 'move.format.ownReadings',
            'delimiter' => ';', 'preamble' => [], 'header' => self::OWN_READINGS_9,
            'date' => '/^\d{4}-\d{2}-\d{2}$/D', 'time' => null,
            'mapping' => self::OWN_READINGS_MAPPING + ['field_cols' => self::OWN_READINGS_FIELDS_9],
            'evidence' => ['from' => '1.1.0', 'until' => '3.12.0', 'checked' => '2026-12-09'],
        ],
        'own-readings-csv1-12' => [
            'dialog' => 'move', 'name' => 'move.format.ownReadings',
            'delimiter' => ';', 'preamble' => [], 'header' => [...self::OWN_READINGS_9, 'Nur-Abrechnung', 'Gemeldet-am', 'Bestaetigt'],
            'date' => '/^\d{4}-\d{2}-\d{2}$/D', 'time' => null,
            'mapping' => self::OWN_READINGS_MAPPING + ['field_cols' => self::OWN_READINGS_FIELDS_12],
            'evidence' => ['from' => '3.13.0', 'until' => '3.14.0', 'checked' => '2026-12-10'],
        ],
        // v3.15.0 (E44) — dreizehn Spalten: die Uhrzeit des Werts hinten an (CsvExportService::readings)
        'own-readings-csv1-13' => [
            'dialog' => 'move', 'name' => 'move.format.ownReadings',
            'delimiter' => ';', 'preamble' => [], 'header' => [...self::OWN_READINGS_9, 'Nur-Abrechnung', 'Gemeldet-am', 'Bestaetigt', 'Uhrzeit'],
            'date' => '/^\d{4}-\d{2}-\d{2}$/D', 'time' => null,
            'mapping' => self::OWN_READINGS_MAPPING + ['field_cols' => self::OWN_READINGS_FIELDS_13],
            'evidence' => ['from' => '3.15.0', 'until' => null, 'checked' => '2026-12-10'],
        ],
    ];

    /**
     * Die Vorlage, zu der der Kopf der Datei passt, oder null. Bei mehreren Treffern die erste der Liste (die Tests
     * halten, dass sich die Signaturen nicht überschneiden).
     *
     * @param string $csv Text nach Encoding::normalizeCsv (ohne BOM, UTF-8)
     * @param array<string, array<string,mixed>>|null $formats nur für Tests: eine andere Liste
     * @return array{id:string, name:string, mapping:array<string,mixed>, evidence:array<string,string>}|null
     */
    public static function detect(string $csv, string $dialog, ?array $formats = null): ?array
    {
        $head = [];
        foreach (Csv::streamRecords($csv) as $no => $text) {
            $head[$no] = $text;
            if (count($head) >= self::HEAD_RECORDS) break;
        }
        foreach ($formats ?? self::FORMATS as $id => $f) {
            if (($f['dialog'] ?? null) !== $dialog) continue;
            $mapping = self::matches($head, $f);
            if ($mapping !== null) return ['id' => (string)$id, 'name' => (string)$f['name'], 'mapping' => $mapping, 'evidence' => $f['evidence']];
        }
        return null;
    }

    /**
     * Die Zuordnung einer Vorlage, wenn ihre Signatur auf den Kopf passt; sonst null.
     *
     * @param array<int,string> $head Datensätze vom Anfang, nach Nummer der Zeile, in der sie beginnen
     * @param array<string,mixed> $f
     * @return array<string,mixed>|null
     */
    private static function matches(array $head, array $f): ?array
    {
        $sep = (string)$f['delimiter'];
        $pre = (array)$f['preamble'];
        $at = count($pre);   // Zeile der Kopfzeile
        foreach ($pre as $i => $re) {
            if (!isset($head[$i]) || preg_match((string)$re, $head[$i]) !== 1) return null;
        }
        if (!isset($head[$at]) || self::cells($head[$at], $sep) !== $f['header']) return null;
        $data = null;
        foreach ($head as $no => $text) {
            if ($no > $at && trim($text) !== '') { $data = str_getcsv($text, $sep, '"', ''); break; }
        }
        if ($data === null || count($data) !== count($f['header'])) return null;
        $m = $f['mapping'];
        $date = trim((string)($data[$m['date_col']] ?? ''));
        $time = $m['time_col'] !== null ? trim((string)($data[$m['time_col']] ?? '')) : '';
        if (preg_match((string)$f['date'], $date) !== 1) return null;
        if ($f['time'] !== null && preg_match((string)$f['time'], $time) !== 1) return null;
        if (SeriesImportService::stampOf($date, $time, new \DateTimeZone('UTC')) === null) return null;
        // der Wert eine Zahl; in der breiten Form mindestens einer (ein Zähler darf an einem Tag fehlen)
        $numbers = 0;
        foreach ($m['form'] === 'wide' ? (array)$m['value_cols'] : [$m['value_col']] as $col) {
            if (ReadingImportService::parseNum(trim((string)($data[$col] ?? ''))) !== null) $numbers++;
            elseif ($m['form'] !== 'wide') return null;
        }
        if ($numbers === 0) return null;
        return ['delimiter' => $sep, 'skip_rows' => $at + 1] + $m;
    }

    /** @return list<string> Zellen einer Zeile ohne Leerraum, Anführungszeichen und BOM */
    private static function cells(string $line, string $sep): array
    {
        return array_map(fn($c) => trim((string)$c, " \t\"\u{FEFF}"), str_getcsv($line, $sep, '"', ''));
    }
}
