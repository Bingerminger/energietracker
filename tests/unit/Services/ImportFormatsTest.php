<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Config\ImportFormats;
use Energietracker\Services\HouseholdImportService;
use Energietracker\Services\Mcp\ToolRegistry;
use Energietracker\Support\Csv;
use Energietracker\Support\Encoding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (Paket P6, E14) — Erkennung am Kopf der Datei für den Umzug (Config\ImportFormats).
 *
 * - Die eigene Datei (Ablesungen im CSV-Format 1) in drei Generationen: neun Spalten bis v3.12 (Fixture = die
 *   Vergleichsdatei des Formats am Tag v3.12.0, Byte für Byte), zwölf Spalten in v3.13 und v3.14 (Fixture = die
 *   Vergleichsdatei am Tag v3.14.0, Byte für Byte), dreizehn seit v3.15 (E44, Uhrzeit) aus dem Export dieser Version.
 *   Hängt ein Paket eine Spalte an den Export, wird dieser Test rot: Die neue Generation braucht eine eigene Signatur.
 * - Rundreise: Export → Erkennung → Umzug mit der vorbelegten Zuordnung ergibt dieselben Stände, auch mit einer
 *   mehrzeiligen Notiz (Support\Csv::streamRecords).
 * - Kreuztest: Keine Vorlage greift bei fremden Dateien (Verlauf aus Home Assistant, die übrigen Exporte im Format 1,
 *   die Tabelle in jeder Sprache, die Dateien der Umzugstests); ein abgewandelter Kopf greift nicht.
 * - Mechanik mit Vorlagen nur für den Test: Vorspann, Tabulator, Uhrzeit in eigener Spalte, anderer Dialog.
 * - KI-Schnittstelle: Die Erkennung gehört zum Umzug und ist dort nicht vorhanden (weder lesen noch vorschlagen).
 */
#[CoversClass(ImportFormats::class)]
#[CoversClass(HouseholdImportService::class)]
#[CoversClass(Csv::class)]
#[CoversClass(\Energietracker\Services\ReadingImportService::class)]
#[CoversClass(\Energietracker\Services\ReadingService::class)]
#[RunClassInSeparateProcess]
final class ImportFormatsTest extends TestCase
{
    private const TODAY = '2026-12-09';
    private const ROOT = __DIR__ . '/../../..';
    private const FIX = __DIR__ . '/../../fixtures/';

    private string $dir;
    /** @var list<App> */
    private array $apps = [];
    /** @var array<string,string|false> */
    private array $env = [];

    protected function setUp(): void
    {
        foreach (['ET_CACHE', 'ET_WEATHER', 'ET_LOG_DEST'] as $k) $this->env[$k] = getenv($k);
        putenv('ET_CACHE=off');
        putenv('ET_WEATHER=off');
        putenv('ET_LOG_DEST=null');
        $tmp = sys_get_temp_dir() . '/et-p6f-' . bin2hex(random_bytes(5));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
    }

    protected function tearDown(): void
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $this->apps = [];
        foreach ($this->env as $k => $v) putenv($v === false ? $k : "$k=$v");
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** Ein frischer Haushalt in einem eigenen Ordner, mit je einem Hauptzähler für Strom, Gas und Wasser. */
    private function app(string $name): App
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $dir = $this->dir . '/' . $name;
        mkdir($dir, 0755, true);
        $level = ob_get_level();
        try {
            $app = new App($dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
        \Energietracker\Tests\Support\DefaultMeters::seed($app->store, $app->i18n);
        $this->apps[] = $app;
        return $app;
    }

    private static function detect(string $csv, ?array $formats = null, string $dialog = 'move'): ?array
    {
        return ImportFormats::detect(Encoding::normalizeCsv($csv)[0], $dialog, $formats);
    }

    /** Ein Stand, wie ihn readings.json speichert. */
    private static function reading(string $id, string $meter, string $device, string $date, float $counter, array $extra = []): array
    {
        return $extra + ['id' => $id, 'meter_id' => $meter, 'device_id' => $device, 'date' => $date, 'counter' => $counter,
                         'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
    }

    /**
     * Ein Haushalt mit zwei Stromzählern (Hauptzähler und Wallbox, beide eingebaut am ersten Stand) und allen Merkern,
     * die der Export trägt: mehrzeilige Notiz mit Semikolon, Notiz wie eine Formel, geschätzt, Preis, nur für die
     * Abrechnung, bestätigt mit Meldetag und ein vorgemerkter Stand, dessen Tag vorbei ist (in der Quelle ausgeschlossen).
     *
     * @return array{0: string, 1: \Energietracker\App, 2: array{main: array<string,mixed>, box: array<string,mixed>}}
     */
    private function ownExport(): array
    {
        $src = $this->app('quelle');
        $main = $src->meters->create('strom', ['name' => $src->i18n->defaultMeterName('strom'), 'installed_on' => '2025-01-01']);
        $box = $src->meters->create('strom', ['name' => 'Wallbox', 'installed_on' => '2025-01-01']);
        [$m, $md] = [(string)$main['id'], (string)$main['devices'][0]['id']];
        [$b, $bd] = [(string)$box['id'], (string)$box['devices'][0]['id']];
        $src->store->write('strom/readings.json', [
            self::reading('r_001', $m, $md, '2025-01-01', 1000.0),
            self::reading('r_002', $m, $md, '2025-02-01', 1310.5, ['note' => "Zeile eins\nZeile zwei; mit Semikolon", 'is_estimated' => true]),
            self::reading('r_003', $b, $bd, '2025-01-01', 10.0, ['is_verified' => true, 'reported_on' => '2025-01-03']),
            self::reading('r_004', $m, $md, '2025-03-01', 1590.25, ['price_cents' => 31.5, 'time_of_day' => '00:04']),   // E44 — Uhrzeit des Werts
            self::reading('r_005', $b, $bd, '2025-02-01', 95.25, ['note' => '=1+1']),
            self::reading('r_006', $m, $md, '2025-02-15', 1450.0, ['is_billing_only' => true]),
            self::reading('r_007', $b, $bd, '2025-03-01', 900.0, ['is_future' => true, 'note' => 'geplant']),
            self::reading('r_008', $b, $bd, '2025-04-01', 150.0),
        ]);
        return [$src->csvExport->readings('strom'), $src, ['main' => $main, 'box' => $box]];
    }

    /** @return array<string, array<string,mixed>> Tag → Stand und alle Merker, in einer Form für den Vergleich */
    private static function withFlags(array $readings): array
    {
        $out = [];
        foreach ($readings as $r) {
            $out[(string)$r['date']] = ['counter' => (float)$r['counter'], 'note' => (string)($r['note'] ?? ''), 'is_estimated' => !empty($r['is_estimated']),
                'price_cents' => isset($r['price_cents']) ? (float)$r['price_cents'] : null, 'is_billing_only' => !empty($r['is_billing_only']),
                'is_verified' => !empty($r['is_verified']), 'reported_on' => ($r['reported_on'] ?? '') === '' ? null : (string)$r['reported_on'],
                'is_future' => !empty($r['is_future']), 'time_of_day' => is_string($r['time_of_day'] ?? null) ? $r['time_of_day'] : null];
        }
        return $out;
    }

    /** @return array<string,float> Monat → Verbrauch eines Zählers (kWh) */
    private static function monthly(\Energietracker\App $app, array $meter): array
    {
        $out = [];
        foreach ($app->consumption->forMeter('strom', $app->meters->get('strom', (string)$meter['id'])) as $row) {
            if (is_array($row) && isset($row['ym'])) $out[(string)$row['ym']] = round((float)($row['kwh'] ?? 0), 6);
        }
        return $out;
    }

    // ── die eigene Datei ────────────────────────────────────────────────

    public function testTheExportOfThisVersionIsRecognisedAndMovesBackUnchanged(): void
    {
        [$csv, $src, $srcMeters] = $this->ownExport();
        $head = explode("\r\n", substr($csv, 3), 2)[0];
        self::assertSame(implode(';', ImportFormats::FORMATS['own-readings-csv1-13']['header']), $head,
            'der Export dieser Version hat den Kopf der neuesten Signatur (eine angehängte Spalte braucht eine neue Signatur)');
        self::assertSame('own-readings-csv1-13', array_key_last(ImportFormats::FORMATS), 'die neueste Generation steht zuletzt');
        self::assertStringContainsString("\"Zeile eins\nZeile zwei; mit Semikolon\"", $csv, 'die Notiz steht mehrzeilig in der Datei');
        $mainName = (string)$srcMeters['main']['name'];

        $app = $this->app('ziel');
        $box = $app->meters->create('strom', ['name' => 'Wallbox', 'installed_on' => '2024-06-01']);
        $f = $app->householdImport->detect(['csv' => $csv]);
        self::assertSame('own-readings-csv1-13', $f['format']['id'] ?? null);
        self::assertSame('Ablesungen aus dem Energietracker (CSV-Format 1)', $f['format']['name']);
        self::assertSame(['delimiter' => ';', 'skip_rows' => 1, 'form' => 'long', 'date_col' => 3, 'time_col' => null, 'meter_col' => 1,
                          'value_col' => 4, 'value_kind' => 'counter', 'interval_stamp' => 'start',
                          'field_cols' => ['price_cents' => 5, 'note' => 6, 'is_estimated' => 7, 'is_future' => 8, 'is_billing_only' => 9,
                                           'reported_on' => 10, 'is_verified' => 11, 'time_of_day' => 12]], $f['format']['mapping']);
        self::assertSame(['from' => '3.15.0', 'until' => null, 'checked' => '2026-12-10'], $f['format']['evidence']);

        // „Datei prüfen“ mit der vorbelegten Zuordnung: zwei Reihen nach Namen, keine unlesbare Zeile
        $found = $app->householdImport->import(['csv' => $csv, 'mapping' => $f['format']['mapping']], true, self::TODAY);
        $byKey = array_column($found['series'], null, 'key');
        self::assertSame([$mainName, 'Wallbox'], array_keys($byKey), 'eine Reihe je Zähler, die Folgezeile der Notiz ist keine');
        self::assertSame([0, []], [$found['skipped'], $found['errors']]);
        self::assertSame(['utility' => 'strom', 'meter_id' => (string)$box['id']], $byKey['Wallbox']['suggestion'],
            'ein Zähler dieses Namens: Vorschlag ist er');
        $sameName = array_filter($app->meters->list('gas'), fn($m) => $m['name'] === $mainName);
        self::assertNotSame([], $sameName, 'Vorbedingung: Gas und Strom heißen beide so');
        self::assertNull($byKey[$mainName]['suggestion'], 'mehrere Zähler dieses Namens (jede Art): kein Vorschlag statt der ersten Art');

        $series = [['key' => $mainName, 'utility' => 'strom', 'meter_id' => (string)$app->meters->defaultId('strom')],
                   ['key' => 'Wallbox', 'utility' => 'strom', 'name' => 'Wallbox neu']];
        $in = ['csv' => $csv, 'mapping' => $f['format']['mapping'], 'series' => $series];
        $dry = $app->householdImport->import($in, true, self::TODAY);
        self::assertSame([8, 0, 1], [$dry['totals']['readings'], $dry['totals']['invalid'], $dry['totals']['meters_new']]);
        // E27 — die Vorschau zählt die Merker aus der Datei je Reihe und gesamt
        $dryBy = array_column($dry['series'], null, 'key');
        self::assertSame(['price_cents' => 1, 'note' => 1, 'is_estimated' => 1, 'is_future' => 0, 'is_billing_only' => 1, 'reported_on' => 0, 'is_verified' => 0,
                          'time_of_day' => 1], $dryBy[$mainName]['flags']);
        self::assertSame(['price_cents' => 0, 'note' => 2, 'is_estimated' => 0, 'is_future' => 1, 'is_billing_only' => 0, 'reported_on' => 1, 'is_verified' => 1,
                          'time_of_day' => 0], $dryBy['Wallbox']['flags']);
        self::assertSame(['price_cents' => 1, 'note' => 3, 'is_estimated' => 1, 'is_future' => 1, 'is_billing_only' => 1, 'reported_on' => 1, 'is_verified' => 1,
                          'time_of_day' => 1], $dry['totals']['flags']);
        // der vorgemerkte Stand (900 am 01.03.) ist kein voriger Stand: Der Stand danach (150 am 01.04.) fragt nicht
        self::assertSame([], array_values(array_filter($dryBy['Wallbox']['rows'], fn($r) => $r['issues'] !== [])), 'keine Rückfrage');
        $real = $app->householdImport->import($in, false, self::TODAY);
        self::assertSame([false, true], array_column($real['series'], 'created'));
        $tgt = array_column($real['series'], 'meter_id', 'key');

        // E27 — Rundreise: dieselben Stände mit denselben Merkern wie in der Quelle, auch der vorgemerkte mit vergangenem Tag
        foreach (['main' => $mainName, 'box' => 'Wallbox'] as $k => $key) {
            self::assertSame(self::withFlags($src->readings->list('strom', (string)$srcMeters[$k]['id'])),
                self::withFlags($app->readings->list('strom', $tgt[$key])), "$key: Stände und Merker");
        }
        self::assertSame("Zeile eins\nZeile zwei; mit Semikolon", self::withFlags($app->readings->list('strom', $tgt[$mainName]))['2025-02-01']['note']);
        self::assertSame('00:04', self::withFlags($app->readings->list('strom', $tgt[$mainName]))['2025-03-01']['time_of_day'], 'E44: die Uhrzeit kommt mit');
        self::assertSame('=1+1', self::withFlags($app->readings->list('strom', $tgt['Wallbox']))['2025-02-01']['note'], 'das Schutz-Apostroph des Exports fällt weg');
        // … und dieselben Summen: Verbrauch je Monat wie in der Quelle (der vorgemerkte Stand zählt in beiden nicht)
        foreach (['main' => $mainName, 'box' => 'Wallbox'] as $k => $key) {
            $want = self::monthly($src, $srcMeters[$k]);
            self::assertNotSame([], $want, "$key: Vorbedingung");
            self::assertSame($want, self::monthly($app, $app->meters->get('strom', $tgt[$key])), "$key: Verbrauch je Monat");
        }
        // Handrechnung: 150 − 10 = 140 kWh über drei Monate (Monatsanteile gerundet); mit dem Stand 900 wären es über 890
        self::assertEqualsWithDelta(140.0, array_sum(self::monthly($app, $app->meters->get('strom', $tgt['Wallbox']))), 0.5, 'Wallbox ohne den Stand 900');
    }

    /** E27 — in einen Zähler mit Ständen: Ein anderer Stand nimmt die Merker der Datei, eine leere Notiz lässt die alte. */
    public function testOverwrittenReadingsTakeTheFlagsOfTheFile(): void
    {
        $csv = (string)file_get_contents(self::FIX . 'import-formats/own-readings-csv1-9.csv');
        $app = $this->app('ersetzen');
        $id = (string)$app->meters->defaultId('strom');
        $app->readings->upsertMany('strom', $id, [['date' => '2025-02-01', 'counter' => 300.0, 'note' => 'alt-2'],
                                                  ['date' => '2025-03-01', 'counter' => 590.25, 'note' => 'alt-3', 'is_estimated' => true],
                                                  ['date' => '2025-04-01', 'counter' => 1000.0, 'note' => 'alt-4']], 'manual');
        $f = self::detect($csv);
        $app->householdImport->import(['csv' => $csv, 'mapping' => $f['mapping'], 'series' => [['key' => 'Hauptzähler', 'utility' => 'strom', 'meter_id' => $id]]],
            false, self::TODAY);
        $got = self::withFlags($app->readings->list('strom', $id));
        self::assertSame(['=HYPERLINK("x")', true], [$got['2025-02-01']['note'], $got['2025-02-01']['is_estimated']], 'anderer Stand: Notiz und Merker der Datei');
        self::assertSame(['alt-3', true, null], [$got['2025-03-01']['note'], $got['2025-03-01']['is_estimated'], $got['2025-03-01']['price_cents']],
            'derselbe Stand bleibt, wie er war, mit seinen Merkern');
        self::assertSame(['alt-4', true], [$got['2025-04-01']['note'], $got['2025-04-01']['is_future']], 'leere Notiz der Datei: die alte bleibt; vorgemerkt aus der Datei');
    }

    /** E27 — unlesbare Merker verwerfen die Zeile mit Grund; die übrigen Zeilen kommen. */
    public function testAnUnreadableFlagIsAnInvalidRowWithItsReason(): void
    {
        [$csv] = $this->ownExport();
        $lines = explode("\r\n", $csv);
        $edit = function (int $i, int $col, string $v) use (&$lines): void {
            $c = str_getcsv($lines[$i], ';', '"', '');
            $c[$col] = $v;
            $lines[$i] = implode(';', array_map(fn($x) => str_contains((string)$x, ';') || str_contains((string)$x, "\n") ? '"' . str_replace('"', '""', (string)$x) . '"' : (string)$x, $c));
        };
        // Zeilen des Exports (nach Tag sortiert, ohne die mehrzeilige Notiz): Preis, Wahrheitswert, Meldetag
        $idx = array_keys(array_filter($lines, fn($l) => str_contains($l, ';2025-03-01;1590,25;')))[0];
        $edit($idx, 5, 'zwölf');
        $idx = array_keys(array_filter($lines, fn($l) => str_contains($l, ';2025-04-01;150;')))[0];
        $edit($idx, 7, 'vielleicht');
        $idx = array_keys(array_filter($lines, fn($l) => str_contains($l, ';2025-01-01;10;')))[0];
        $edit($idx, 10, '31.02.2025');
        $app = $this->app('kaputt');
        $f = $app->householdImport->detect(['csv' => implode("\r\n", $lines)]);
        $series = [['key' => 'Hauptzähler', 'utility' => 'strom', 'name' => 'H'], ['key' => 'Wallbox', 'utility' => 'strom', 'name' => 'W']];
        $dry = $app->householdImport->import(['csv' => implode("\r\n", $lines), 'mapping' => $f['format']['mapping'], 'series' => $series], true, self::TODAY);
        self::assertSame([5, 3], [$dry['totals']['readings'], $dry['totals']['invalid']]);
        $errors = implode(' | ', $dry['errors']);
        self::assertStringContainsString('Preis ist keine Zahl (zwölf)', $errors);
        self::assertStringContainsString('„is_estimated“ erwartet ja oder nein', $errors);
        self::assertStringContainsString('31.02.2025', $errors);
    }

    /** E27 — Merkerspalten nur in der langen Form mit Ständen, nur bekannte Felder, keine Spalte doppelt. */
    public function testTheFlagColumnsOfAMappingAreChecked(): void
    {
        $app = $this->app('zuordnung');
        $csv = "Zähler;Datum;Stand;Notiz\nHaus;01.03.2026;1000;a\n";
        $base = ['form' => 'long', 'skip_rows' => 1, 'meter_col' => 0, 'date_col' => 1, 'value_col' => 2];
        foreach (['breite Form' => ['form' => 'wide', 'value_cols' => [2], 'field_cols' => ['note' => 3]] + $base,
                  'Verbrauch' => $base + ['value_kind' => 'consumption', 'field_cols' => ['note' => 3]],
                  'unbekanntes Feld' => $base + ['field_cols' => ['counter' => 3]],
                  'Liste statt Zuordnung' => $base + ['field_cols' => [3]],
                  'Spalte des Stands' => $base + ['field_cols' => ['note' => 2]],
                  'Spalte keine Zahl' => $base + ['field_cols' => ['note' => 'x']]] as $what => $mapping) {
            try {
                $app->householdImport->import(['csv' => $csv, 'mapping' => $mapping], true, self::TODAY);
                self::fail("angenommen: $what");
            } catch (\Energietracker\Support\LocalizedException $e) {
                self::assertSame('errors.import.mappingInvalid', $e->key, $what);
            }
        }
        // Gegenprobe: dieselbe Datei mit der Notiz als Merker
        $ok = $app->householdImport->import(['csv' => $csv, 'mapping' => $base + ['field_cols' => ['note' => 3]],
            'series' => [['key' => 'Haus', 'utility' => 'strom', 'name' => 'Haus']]], true, self::TODAY);
        self::assertSame(['note' => 1], $ok['series'][0]['flags']);
        // ohne Merkerspalten keine Zählung (andere Wege bleiben, wie sie waren)
        $plain = $app->householdImport->import(['csv' => $csv, 'mapping' => $base, 'series' => [['key' => 'Haus', 'utility' => 'strom', 'name' => 'Haus']]], true, self::TODAY);
        self::assertArrayNotHasKey('flags', $plain['series'][0]);
        self::assertArrayNotHasKey('flags', $plain['totals']);
    }

    /** E27 (Nebenbefund) — der CSV-Import am Zähler liest „Zukunft“: Ein vorgemerkter Stand bleibt vorgemerkt. */
    public function testTheCsvImportOnTheMeterKeepsAPlannedReading(): void
    {
        $app = $this->app('csv');
        $id = (string)$app->meters->defaultId('strom');
        // die Vergleichsdatei des Formats: 2025-04-01 trägt „Zukunft = ja“, der Tag liegt zurück
        $app->readingImport->importCsv('strom', $id, (string)file_get_contents(self::FIX . 'csv-format-1/readings-strom.csv'));
        $byDate = self::withFlags($app->readings->list('strom', $id));
        self::assertSame([false, false, false, true], array_column(array_values($byDate), 'is_future'));
        // ohne die Spalte wie bisher: der Tag entscheidet
        $app2 = $this->app('csv2');
        $id2 = (string)$app2->meters->defaultId('strom');
        $app2->readingImport->importCsv('strom', $id2, "Datum;Zaehlerstand\n2025-04-01;1234,5\n");
        self::assertFalse(self::withFlags($app2->readings->list('strom', $id2))['2025-04-01']['is_future']);
    }

    public function testTheExportUpToVersion312IsRecognised(): void
    {
        $csv = (string)file_get_contents(self::FIX . 'import-formats/own-readings-csv1-9.csv');
        $f = self::detect($csv);
        self::assertSame('own-readings-csv1-9', $f['id'] ?? null);
        self::assertSame(['from' => '1.1.0', 'until' => '3.12.0', 'checked' => '2026-12-09'], $f['evidence']);
        $app = $this->app('alt');
        $in = ['csv' => $csv, 'mapping' => $f['mapping'], 'series' => [['key' => 'Hauptzähler', 'utility' => 'strom', 'name' => 'Alt']]];
        $app->householdImport->import($in, false, self::TODAY);
        $alt = array_values(array_filter($app->meters->list('strom'), fn($m) => $m['name'] === 'Alt'))[0];
        self::assertSame(['2025-01-01' => 0.0, '2025-02-01' => 310.5, '2025-03-01' => 590.25, '2025-04-01' => 1234.5678],
            array_map('floatval', array_column($app->readings->list('strom', $alt['id']), 'counter', 'date')));
        // E27 — die Merker der neun Spalten: Notiz (ohne Schutz-Apostroph), geschätzt, Preis, Zukunft (Tag vorbei, bleibt vorgemerkt)
        $got = self::withFlags($app->readings->list('strom', $alt['id']));
        self::assertSame(['=HYPERLINK("x")', true], [$got['2025-02-01']['note'], $got['2025-02-01']['is_estimated']]);
        self::assertSame(['Notiz; mit "Zeichen"', 31.5], [$got['2025-03-01']['note'], $got['2025-03-01']['price_cents']]);
        self::assertSame([false, false, false, true], array_column(array_values($got), 'is_future'));
    }

    public function testTheTwoGenerationsAreOneFormatThatOnlyGrewAtTheEnd(): void
    {
        // v3.15.0 (E44) — drei Generationen: 9 ⊂ 12 ⊂ 13 Spalten, jede wächst nur hinten
        $nine = ImportFormats::FORMATS['own-readings-csv1-9'];
        $twelve = ImportFormats::FORMATS['own-readings-csv1-12'];
        $thirteen = ImportFormats::FORMATS['own-readings-csv1-13'];
        self::assertSame($nine['header'], array_slice($twelve['header'], 0, 9), 'Format 1: neue Spalten nur hinten');
        self::assertSame($twelve['header'], array_slice($thirteen['header'], 0, 12), 'Format 1: neue Spalten nur hinten (3.15)');
        $fields9 = $nine['mapping']['field_cols'];
        $fields12 = $twelve['mapping']['field_cols'];
        $fields13 = $thirteen['mapping']['field_cols'];
        unset($nine['mapping']['field_cols'], $twelve['mapping']['field_cols'], $thirteen['mapping']['field_cols']);
        self::assertSame($nine['mapping'], $twelve['mapping']);
        self::assertSame($twelve['mapping'], $thirteen['mapping']);
        self::assertSame($fields9, array_intersect_key($fields12, $fields9), 'die Merker der neun Spalten an derselben Stelle');
        self::assertSame($fields12, array_intersect_key($fields13, $fields12), 'die Merker der zwölf Spalten an derselben Stelle');
        self::assertSame(['time_of_day' => 12], array_diff_key($fields13, $fields12), 'neu: die Uhrzeit');
        foreach ([$fields9, $fields12, $fields13] as $fc) {
            self::assertSame([], array_diff(array_keys($fc), \Energietracker\Services\HouseholdImportService::FIELD_COLS), 'nur erlaubte Felder');
        }
        self::assertSame(\Energietracker\Services\HouseholdImportService::FIELD_COLS, array_values(array_intersect(\Energietracker\Services\HouseholdImportService::FIELD_COLS, array_keys($fields13))),
            'die neueste Generation trägt jedes Feld, das der Umzug lesen kann');
        // jede Merkerspalte trägt im Kopf den Namen des Felds (wie der CSV-Import am Zähler sie liest)
        $names = ['price_cents' => 'Preis (ct)', 'note' => 'Notiz', 'is_estimated' => 'Geschaetzt', 'is_future' => 'Zukunft',
                  'is_billing_only' => 'Nur-Abrechnung', 'reported_on' => 'Gemeldet-am', 'is_verified' => 'Bestaetigt', 'time_of_day' => 'Uhrzeit'];
        foreach ($fields13 as $f => $c) self::assertSame($names[$f], $thirteen['header'][$c], $f);
        // die Vergleichsdatei des Formats (heute) ist die dreizehnspaltige Generation, die von v3.14.0 die zwölfspaltige
        self::assertSame('own-readings-csv1-13', self::detect((string)file_get_contents(self::FIX . 'csv-format-1/readings-strom.csv'))['id'] ?? null);
        self::assertSame('own-readings-csv1-12', self::detect((string)file_get_contents(self::FIX . 'import-formats/own-readings-csv1-12.csv'))['id'] ?? null);
        self::assertSame(['from' => '3.13.0', 'until' => '3.14.0'], array_intersect_key($twelve['evidence'], ['from' => 1, 'until' => 1]));
    }

    /**
     * v3.15.0 (E44) — Umzug einer Datei von v3.14 (zwölf Spalten, ohne Uhrzeit) in einen Zähler mit Uhrzeit am Stand: ein
     * anderer Stand nimmt die Uhrzeit weg (wie bisher), und die Datei von heute bringt sie wieder mit (Rundreise).
     */
    public function testTheTwelveColumnFileOfVersion314MovesAndTheTimeTravels(): void
    {
        $app = $this->app('uhrzeit');
        $id = (string)$app->meters->defaultId('strom');
        $app->readings->upsertMany('strom', $id, [['date' => '2025-02-01', 'counter' => 300.0, 'time_of_day' => '23:57'],
                                                  ['date' => '2025-03-01', 'counter' => 590.25, 'time_of_day' => '00:02']], 'manual');
        self::assertSame(['2025-02-01' => '23:57', '2025-03-01' => '00:02'], array_column($app->readings->list('strom', $id), 'time_of_day', 'date'),
            'upsertMany speichert die Uhrzeit der Zeile');
        $twelve = (string)file_get_contents(self::FIX . 'import-formats/own-readings-csv1-12.csv');
        $f = self::detect($twelve);
        self::assertSame('own-readings-csv1-12', $f['id'] ?? null);
        $app->householdImport->import(['csv' => $twelve, 'mapping' => $f['mapping'], 'series' => [['key' => 'Hauptzähler', 'utility' => 'strom', 'meter_id' => $id]]],
            false, self::TODAY);
        $got = self::withFlags($app->readings->list('strom', $id));
        self::assertSame([null, '00:02'], [$got['2025-02-01']['time_of_day'], $got['2025-03-01']['time_of_day']],
            'anderer Stand (310,5 statt 300): ohne Uhrzeit; derselbe Stand bleibt, wie er war');
        // Rundreise: Export → Import am Zähler und Umzug in einen leeren Zähler, Uhrzeit wie gespeichert
        $csv = $app->csvExport->readings('strom');
        self::assertStringContainsString(";nein;;nein;00:02\r\n", $csv);
        $back = $this->app('zurueck');
        $bid = (string)$back->meters->defaultId('strom');
        $back->readingImport->importCsv('strom', $bid, $csv);
        self::assertSame('00:02', self::withFlags($back->readings->list('strom', $bid))['2025-03-01']['time_of_day'], 'CSV-Import am Zähler');
        self::assertNull(self::withFlags($back->readings->list('strom', $bid))['2025-02-01']['time_of_day']);
        // im Format „local“ (Kopf aus csvLocal.readings.timeOfDay) liest der Import die Spalte in jeder Sprache
        foreach (['en', 'fr', 'nl'] as $lang) {
            $local = $app->csvExport->readings('strom', 'local', $lang);
            $tgt = $this->app("lokal-$lang");
            $tid = (string)$tgt->meters->defaultId('strom');
            $tgt->readingImport->importCsv('strom', $tid, $local);
            self::assertSame('00:02', self::withFlags($tgt->readings->list('strom', $tid))['2025-03-01']['time_of_day'], $lang);
        }
    }

    /**
     * v3.15.0 (E44) — Die Uhrzeit ist ein Zusatz: `H:MM` und `HH:MM:SS` liest der Import als `HH:MM`, leer heißt keine, eine
     * Zelle, die keine Uhrzeit ist, lässt er weg und nimmt den Stand trotzdem. Gelesen wird sie nur aus dem eigenen Export
     * (Spalte Zähler-ID): Eine fremde Datei „Datum;Uhrzeit;Zählerstand“ meint die Uhrzeit der Ablesung, nicht die des Pushs
     * um Mitternacht, und bleibt wie bis 3.14. Ein Stand, den die Datei nicht ändert, bleibt nur mit derselben Uhrzeit
     * unberührt.
     */
    public function testTheTimeColumnIsReadLeniently(): void
    {
        self::assertSame(['08:05', '00:00', '23:59', '07:30', '', null, null, null, null],
            array_map([\Energietracker\Services\ReadingImportService::class, 'parseClock'], ['8:05', '00:00', '23:59:59', ' 07:30:00 ', '', '24:00', '8.15', '08:15 Uhr', '12:60']));
        $app = $this->app('fremd');
        $id = (string)$app->meters->defaultId('strom');
        // fremde Datei ohne Zähler-ID: die Stände kommen, die Uhrzeit nicht (wie bis 3.14)
        $r = $app->readingImport->importCsv('strom', $id, "Datum;Uhrzeit;Zählerstand\n01.02.2026;22:40;90\n");
        self::assertSame([1, 0, []], [$r['imported'], $r['skipped'], $r['errors']]);
        self::assertNull(self::withFlags($app->readings->list('strom', $id))['2026-02-01']['time_of_day'], 'fremde Datei: keine Uhrzeit');
        // der eigene Export (Spalte Zähler-ID)
        $own = fn(string $rows) => "Zaehler-ID;Datum;Uhrzeit;Zaehlerstand\n" . preg_replace('/^/m', "$id;", $rows);
        $r = $app->readingImport->importCsv('strom', $id, $own("01.03.2026;8:15;100\n02.03.2026;8.15 Uhr;101\n03.03.2026;;102"));
        self::assertSame([3, 0, []], [$r['imported'], $r['skipped'], $r['errors']]);
        self::assertSame(['2026-03-01' => '08:15'], array_filter(array_column(array_map(fn($x) => $x + ['time_of_day' => null], $app->readings->list('strom', $id)), 'time_of_day', 'date')));
        // derselbe Stand mit anderer Uhrzeit ist eine Änderung, mit derselben keine
        $same = $app->readingImport->importCsv('strom', $id, $own('01.03.2026;08:15;100'), true);
        self::assertSame(1, $same['unchanged']);
        $app->readingImport->importCsv('strom', $id, $own('01.03.2026;00:01;100'));
        self::assertSame('00:01', self::withFlags($app->readings->list('strom', $id))['2026-03-01']['time_of_day']);
        $app->readingImport->importCsv('strom', $id, $own('01.03.2026;;100'));
        self::assertNull(self::withFlags($app->readings->list('strom', $id))['2026-03-01']['time_of_day'], 'leer entfernt sie');
        // ReadingService::upsertMany speichert nur `HH:MM` nach der Regel der Ablesung (FieldRules 'time'); eine andere Form
        // zählt wie ohne den Schlüssel (derselbe Stand behält seine Uhrzeit, ein anderer verliert sie)
        $app->readings->upsertMany('strom', $id, [['date' => '2026-03-04', 'counter' => 103.0, 'time_of_day' => '00:07'],
                                                  ['date' => '2026-03-05', 'counter' => 104.0, 'time_of_day' => '24:00'],
                                                  ['date' => '2026-03-06', 'counter' => 105.0, 'time_of_day' => ['00:01']]]);
        $got = self::withFlags($app->readings->list('strom', $id));
        self::assertSame(['00:07', null, null], [$got['2026-03-04']['time_of_day'], $got['2026-03-05']['time_of_day'], $got['2026-03-06']['time_of_day']]);
        $app->readings->upsertMany('strom', $id, [['date' => '2026-03-04', 'counter' => 103.0, 'time_of_day' => '7:00']]);
        self::assertSame('00:07', self::withFlags($app->readings->list('strom', $id))['2026-03-04']['time_of_day'], 'unlesbar: bleibt');
    }

    // ── Kreuztest ───────────────────────────────────────────────────────

    public function testOtherFilesMatchNoTemplate(): void
    {
        $files = [];
        foreach (['household-import/ha-verlauf-mit-statistik.csv', 'household-import/ha-verlauf-recorder.csv', 'csv-format-1/deliveries-heizoel.csv',
                  'csv-format-1/monthly-strom-de.csv', 'csv-format-1/monthly-strom-en.csv', 'csv-format-1/temperatures.csv'] as $f) {
            $files[$f] = (string)file_get_contents(self::FIX . $f);
        }
        $files['lang'] = "Datum;Zähler;Stand\n01.03.2026;Strom;1000,5\n";
        $files['breit'] = "Datum;Strom;Wasser\n01.03.2026;1000,5;50,1\n";
        $files['portal'] = "Zeitstempel;Wirkenergie Bezug (Wh)\n01.01.2025 00:00;250,0\n";
        // die eigene Tabelle in jeder Sprache (Format „local“) und die übrigen Exporte im Format 1
        [$csv] = $this->ownExport();
        $src = $this->apps[0];
        foreach (array_keys(json_decode((string)file_get_contents(self::ROOT . '/public/locales/languages.json'), true)) as $lang) {
            $files["local-$lang"] = $src->csvExport->readings('strom', 'local', (string)$lang);
        }
        $files['periods'] = $src->csvExport->periods('strom', [['from' => '2025-01-01', 'to' => '2025-01-31', 'value' => 100.0, 'meter_id' => 'm_strom_default']]);
        self::assertGreaterThanOrEqual(7, count(array_filter(array_keys($files), fn($k) => str_starts_with($k, 'local-'))));
        foreach ($files as $name => $text) self::assertNull(self::detect($text), $name);
        self::assertNotNull(self::detect($csv), 'Gegenprobe: die eigene Datei');
    }

    public function testAChangedHeadMatchesNoTemplate(): void
    {
        $csv = substr((string)file_get_contents(self::FIX . 'csv-format-1/readings-strom.csv'), 3);
        self::assertSame('own-readings-csv1-13', self::detect($csv)['id'] ?? null);
        [$head, $rest] = explode("\r\n", $csv, 2);
        $first = explode("\r\n", $rest)[0];
        // v3.15.0 (E44) — ohne die letzte Spalte ist die Datei die Generation davor (v3.13/v3.14), keine fremde
        self::assertSame('own-readings-csv1-12', self::detect(substr($head, 0, (int)strrpos($head, ';')) . "\r\n"
            . preg_replace('/;[^;\r\n]*\r\n/', "\r\n", $rest))['id'] ?? null, 'letzte Spalte entfernt');
        $drop = fn(string $line): string => implode(';', array_values(array_diff_key(str_getcsv($line, ';', '"', ''), [2 => true])));
        $variants = [
            'Spalte umbenannt'        => str_replace('Zaehlerstand', 'Stand', $head) . "\r\n" . $rest,
            'Spalte angehängt'        => $head . ";Uhrzeit\r\n" . preg_replace('/\r\n/', ";08:00\r\n", $rest),
            'Spalte entfernt'         => $drop($head) . "\r\n" . $drop($first) . "\r\n",
            'klein geschrieben'       => strtolower($head) . "\r\n" . $rest,
            'Komma als Trenner'       => str_replace(';', ',', $head) . "\r\n" . str_replace(';', ',', $first) . "\r\n",
            'Vorspann davor'          => "Export;2026-12-09\r\n" . $csv,
            'Datum TT.MM.JJJJ'        => $head . "\r\n" . str_replace('2025-01-01', '01.01.2025', $first) . "\r\n",
            'Datum ohne Kalendertag'  => $head . "\r\n" . str_replace('2025-01-01', '2025-02-30', $first) . "\r\n",
            'Stand keine Zahl'        => $head . "\r\n" . str_replace(';d1;2025-01-01;0;', ';d1;2025-01-01;x;', $first) . "\r\n",
            'nur der Kopf'            => $head . "\r\n",
            'Zelle fehlt'             => $head . "\r\n" . substr($first, 0, (int)strrpos($first, ';')) . "\r\n",
        ];
        foreach ($variants as $what => $text) self::assertNull(self::detect($text), $what);
        // Gegenproben: dieselbe Datei mit BOM, nur LF, mit Leerzeilen vor der ersten Datenzeile
        self::assertSame('own-readings-csv1-13', self::detect("\xEF\xBB\xBF" . $csv)['id'] ?? null, 'BOM');
        self::assertSame('own-readings-csv1-13', self::detect(str_replace("\r\n", "\n", $csv))['id'] ?? null, 'LF');
        self::assertSame('own-readings-csv1-13', self::detect($head . "\r\n\r\n" . $rest)['id'] ?? null, 'Leerzeile');
    }

    public function testEachTemplateMatchesOnlyItsOwnFile(): void
    {
        $own = ['own-readings-csv1-9' => (string)file_get_contents(self::FIX . 'import-formats/own-readings-csv1-9.csv'),
                'own-readings-csv1-12' => (string)file_get_contents(self::FIX . 'import-formats/own-readings-csv1-12.csv'),   // v3.15.0 — Vergleichsdatei am Tag v3.14.0
                'own-readings-csv1-13' => (string)file_get_contents(self::FIX . 'csv-format-1/readings-strom.csv')];
        self::assertSame(array_keys(ImportFormats::FORMATS), array_keys($own), 'jede Vorlage hat ihre Datei');
        foreach (ImportFormats::FORMATS as $id => $f) {
            foreach ($own as $file => $text) {
                $hit = self::detect($text, [$id => $f]);
                self::assertSame($id === $file, $hit !== null, "Vorlage $id auf Datei $file");
            }
            self::assertSame('move', $f['dialog'], $id);
            self::assertMatchesRegularExpression('/^[a-z0-9-]+$/', $id, 'neutrale Kennung');
        }
    }

    // ── Mechanik mit Vorlagen nur für den Test ──────────────────────────

    public function testPreambleSeparatorTimeColumnAndDialogWithTestTemplates(): void
    {
        $formats = [
            // Datei je Zähler mit zwei Zeilen Vorspann (Name und Datum des Exports, eine leere Zeile aus Trennern)
            'test-vorspann' => ['dialog' => 'move', 'name' => 'move.format.ownReadings', 'delimiter' => ';',
                'preamble' => ['/^[^;]+;\d{2}\.\d{2}\.\d{4};$/', '/^;;$/'], 'header' => ['Datum', 'Zeit', 'Zählerstand'],
                'date' => '/^\d{2}\.\d{2}\.\d{4}$/', 'time' => '/^\d{1,2}:\d{2}$/',
                'mapping' => ['form' => 'wide', 'date_col' => 0, 'time_col' => 1, 'value_cols' => [2], 'value_kind' => 'counter', 'interval_stamp' => 'start'],
                'evidence' => ['from' => '0', 'until' => null, 'checked' => '2026-12-09']],
            'test-tab' => ['dialog' => 'move', 'name' => 'move.format.ownReadings', 'delimiter' => "\t", 'preamble' => [],
                'header' => ['date', 'meter', 'value'], 'date' => '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', 'time' => null,
                'mapping' => ['form' => 'long', 'date_col' => 0, 'time_col' => null, 'meter_col' => 1, 'value_col' => 2, 'value_kind' => 'counter', 'interval_stamp' => 'start'],
                'evidence' => ['from' => '0', 'until' => null, 'checked' => '2026-12-09']],
            'test-reihe' => ['dialog' => 'series', 'name' => 'move.format.ownReadings', 'delimiter' => ';', 'preamble' => [],
                'header' => ['Datum', 'Zeit', 'Zählerstand'], 'date' => '/^\d{2}\.\d{2}\.\d{4}$/', 'time' => null,
                'mapping' => ['form' => 'wide', 'date_col' => 0, 'time_col' => 1, 'value_cols' => [2], 'value_kind' => 'counter', 'interval_stamp' => 'start'],
                'evidence' => ['from' => '0', 'until' => null, 'checked' => '2026-12-09']],
        ];
        // neueste Zeile zuerst: Am 01.03. zählt 21:15 (erfundene Werte)
        $file = "Keller;09.12.2026;\n;;\nDatum;Zeit;Zählerstand\n02.03.2026;06:40;1012,5\n01.03.2026;21:15;1008,25\n01.03.2026;07:05;1001\n";
        $f = self::detect($file, $formats);
        self::assertSame('test-vorspann', $f['id'] ?? null);
        self::assertSame(['delimiter' => ';', 'skip_rows' => 3], array_intersect_key($f['mapping'], ['delimiter' => 0, 'skip_rows' => 0]));
        self::assertNull(self::detect(str_replace(";;\n", "x;;\n", $file), $formats), 'Vorspann passt nicht');
        self::assertNull(self::detect(str_replace('06:40', '6.40', $file), $formats), 'Uhrzeit unlesbar');
        self::assertNull(self::detect(str_replace('06:40', '06:40:00', $file), $formats), 'Uhrzeit lesbar, aber nicht im Muster der Vorlage');
        $app = $this->app('vorspann');
        $in = ['csv' => $file, 'mapping' => $f['mapping'], 'series' => [['key' => 'Zählerstand', 'utility' => 'strom', 'name' => 'Keller']]];
        $dry = $app->householdImport->import($in, true, self::TODAY);
        self::assertSame([[], 2], [$dry['errors'], $dry['totals']['readings']]);
        $app->householdImport->import($in, false, self::TODAY);
        $keller = array_values(array_filter($app->meters->list('strom'), fn($m) => $m['name'] === 'Keller'))[0];
        self::assertSame(['2026-03-01' => 1008.25, '2026-03-02' => 1012.5],
            array_map('floatval', array_column($app->readings->list('strom', $keller['id']), 'counter', 'date')));

        $tab = "date\tmeter\tvalue\n2026-03-01T06:00:00Z\tKeller\t1001\n";
        self::assertSame(['test-tab', "\t"], [self::detect($tab, $formats)['id'] ?? null, self::detect($tab, $formats)['mapping']['delimiter'] ?? null]);
        // eine Vorlage für den Zeitreihen-Import greift im Umzug nicht und umgekehrt
        $series = "Datum;Zeit;Zählerstand\n01.03.2026;07:05;1001\n";
        self::assertNull(self::detect($series, $formats));
        self::assertSame('test-reihe', self::detect($series, $formats, 'series')['id'] ?? null);
    }

    public function testTheDetectionReadsOnlyTheHead(): void
    {
        $csv = (string)file_get_contents(self::FIX . 'csv-format-1/readings-strom.csv');
        // nach dem Kopf beliebig viel Unlesbares: Die Erkennung liest höchstens HEAD_RECORDS Datensätze
        $tail = str_repeat("kaputt;\"offen\n", 5000);
        self::assertSame('own-readings-csv1-13', self::detect($csv . $tail)['id'] ?? null);
        // erst nach HEAD_RECORDS Leerzeilen eine Datenzeile: keine Vorlage
        [$head, $rest] = explode("\r\n", substr($csv, 3), 2);
        self::assertNull(self::detect($head . str_repeat("\r\n", ImportFormats::HEAD_RECORDS) . $rest));
    }

    public function testAnEmptyFileIsRefusedAndNothingIsWritten(): void
    {
        $app = $this->app('leer');
        $before = $app->store->read('strom/readings.json', []);
        try {
            $app->householdImport->detect(['csv' => " \n "]);
            self::fail('leere Datei');
        } catch (\InvalidArgumentException $e) {
            self::assertSame($app->i18n->t('errors.import.emptyCsv'), $e->getMessage());
        }
        self::assertSame(['format' => null], $app->householdImport->detect(['csv' => "Datum;Strom\n01.03.2026;1000\n"]));
        self::assertSame($before, $app->store->read('strom/readings.json', []));
        self::assertSame([], glob($app->store->rootDir() . '/backups/pre-import-*') ?: [], 'keine Sicherung');
    }

    // ── Datensätze Zeile für Zeile ──────────────────────────────────────

    public function testStreamedRecordsAreTheRecordsOfTheWholeFile(): void
    {
        [$csv] = $this->ownExport();
        $files = [
            'eigener Export' => substr($csv, 3),
            'ohne Anführungszeichen' => "a;b\n\nc;d\r\ne;f\rg;h\n",
            'Anführungszeichen mitten im Feld' => "Zoll;5\" Rohr\nx;\"y\"\"z\"\n",
            'mitten im Feld, ein späteres schließt nichts' => "Zoll;5\" Rohr\nb;c\"\nd;e\n",
            'Leerzeile und mehrzeilige Zelle' => "k;v\n\n1;\"a\r\nb\"\n2;c\n3;\"x\"\"\ny\"\n4;z",
        ];
        foreach ($files as $what => $text) {
            $want = [];
            foreach (Csv::records($text) as $r) $want[$r['line'] - 1] = $r['text'];
            $got = iterator_to_array(Csv::streamRecords($text), true);
            // records() lässt Leerzeilen als eigene Datensätze stehen, wie streamRecords()
            self::assertSame($want, $got, $what);
        }
        // offen bis zum Ende: ab dem offenen Datensatz jede Zeile für sich, davor bleibt der vollständige Datensatz
        $open = "k;v\n1;\"a\nb\"\n2;\"offen\n3;x\n";
        self::assertSame([0 => 'k;v', 1 => "1;\"a\nb\"", 3 => '2;"offen', 4 => '3;x'], iterator_to_array(Csv::streamRecords($open), true));
    }

    // ── KI-Schnittstelle ────────────────────────────────────────────────

    public function testTheDetectionIsNotOfferedOverTheAiInterface(): void
    {
        // Entscheidung je neuer Funktion „lesen oder vorschlagen über MCP?“: weder noch. Die Erkennung arbeitet auf einer
        // Datei, die ein Verwalter im Dialog wählt; der Umzug ist an der KI-Schnittstelle nicht vorhanden.
        foreach (ToolRegistry::GROUPS as $class) {
            $src = (string)file_get_contents((string)(new \ReflectionClass($class))->getFileName());
            foreach (['ImportFormats', 'householdImport', 'HouseholdImportService', 'import-format'] as $needle) {
                self::assertStringNotContainsString($needle, $src, "$class: $needle");
            }
        }
        $list = json_decode((string)file_get_contents(self::ROOT . '/docs/referenz/funktionen.json'), true, 512, JSON_THROW_ON_ERROR);
        $umzug = null;
        foreach ($list['gruppen'] as $g) foreach ($g['funktionen'] as $f) if (($f['id'] ?? null) === 'erfassen-umzug') $umzug = $f;
        self::assertIsArray($umzug, 'Funktion „Umzug aus einer anderen App“ in der Funktionsliste');
        self::assertSame(['nein', [], 'bewusst'], [$umzug['mcp']['stufe'] ?? null, $umzug['mcp']['werkzeuge'] ?? null, $umzug['mcp']['luecke'] ?? null],
            'der Umzug bewusst ohne KI-Schnittstelle');
    }

    /**
     * v3.15.0 (E11/B-61 für E44 und P4b-F7) — Die Uhrzeit im CSV und die Meldung „nur Werte von heute“ gehören zu Export,
     * CSV-Import und Zeitreihen-Import, die an der KI-Schnittstelle nicht angeboten werden: weder lesen noch vorschlagen.
     * (Der Preis am Abzugszähler, E45, ist lesend: EnergyPriceTest::testAGardenMeterGetsTheDrinkingWaterPriceOfTheMainMeter.)
     */
    public function testTheTimeColumnAndOnlyTodayAreNotOfferedOverTheAiInterface(): void
    {
        foreach (ToolRegistry::GROUPS as $class) {
            $src = (string)file_get_contents((string)(new \ReflectionClass($class))->getFileName());
            foreach (['csvExport', 'CsvExportService', 'readingImport', 'ReadingImportService', 'seriesImport', 'SeriesImportService', 'parseClock', 'onlyToday'] as $needle) {
                self::assertStringNotContainsString($needle, $src, "$class: $needle");
            }
        }
        $list = json_decode((string)file_get_contents(self::ROOT . '/docs/referenz/funktionen.json'), true, 512, JSON_THROW_ON_ERROR);
        $found = [];
        foreach ($list['gruppen'] as $g) foreach ($g['funktionen'] as $f) {
            if (in_array($f['id'] ?? null, ['erfassen-csv', 'erfassen-zeitreihe', 'einst-export'], true)) $found[$f['id']] = [$f['mcp']['stufe'] ?? null, $f['mcp']['werkzeuge'] ?? null];
        }
        ksort($found);
        self::assertSame(['einst-export' => ['nein', []], 'erfassen-csv' => ['nein', []], 'erfassen-zeitreihe' => ['nein', []]], $found);
    }
}
