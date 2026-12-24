<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Services\BackupService;
use Energietracker\Services\HouseholdImportService;
use Energietracker\Services\ReadingService;
use Energietracker\Storage\ResultCache;
use Energietracker\Support\LocalizedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket B3, E7 bis E10, W2-7, W2-8, W2-9, W2-30) — Umzug aus einer anderen App.
 *
 * - Der Verlauf aus Home Assistant (CSV-Download, Home Assistant 2026.11.1, erfundene Sensoren) unverändert als Fixture:
 *   Recorder allein und mit Langzeitstatistik. Die Erwartungen rechnet der Test selbst aus der Datei nach.
 * - Elf Jahre täglich für drei Zähler mit eigener Physik (fester Startwert), mit einem Tippfehler, einem leeren Zähler
 *   und einem Stand am Tag eines gespeicherten.
 * Feste Tage, `today` ist der 23.11.2026 (der Tag des Downloads).
 */
#[CoversClass(HouseholdImportService::class)]
#[RunClassInSeparateProcess]
final class HouseholdImportTest extends TestCase
{
    private const TODAY = '2026-11-23';
    private const FIX = __DIR__ . '/../../fixtures/household-import/';
    private const HA_KEYS = ['sensor.test_stromzaehler' => 'strom', 'sensor.test_gaszaehler' => 'gas', 'sensor.test_wasserzaehler' => 'wasser'];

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
        $tmp = sys_get_temp_dir() . '/et-b3-' . bin2hex(random_bytes(5));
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

    private function app(): App
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $level = ob_get_level();
        $fresh = !is_file($this->dir . '/meta.json');
        try {
            $app = new App($this->dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
        // v3.14.0 (O1) — der Erststart legt keine Zähler mehr an; der Umzug geht hier in den Haushalt mit je einem
        // Hauptzähler für Strom, Gas und Wasser, den er bis v3.13 anlegte (DefaultMeters)
        if ($fresh) \Energietracker\Tests\Support\DefaultMeters::seed($app->store, $app->i18n);
        $this->apps[] = $app;
        return $app;
    }

    /** @return array<string,string> Art → ID des Hauptzählers (bis v3.13 aus dem Erststart, seit O1 aus DefaultMeters) */
    private static function defaults(App $app): array
    {
        $out = [];
        foreach (['strom', 'gas', 'wasser'] as $u) $out[$u] = (string)$app->meters->list($u)[0]['id'];
        return $out;
    }

    /** @return list<array<string,mixed>> Zuordnung der drei Sensoren auf die Zähler aus dem Erststart */
    private static function haSeries(App $app): array
    {
        $ids = self::defaults($app);
        return array_map(fn($k, $u) => ['key' => $k, 'utility' => $u, 'meter_id' => $ids[$u]], array_keys(self::HA_KEYS), self::HA_KEYS);
    }

    private static function ha(string $file): string
    {
        return (string)file_get_contents(self::FIX . $file);
    }

    /**
     * Handrechnung aus der Datei, unabhängig vom Import: je Sensor und Ortstag (Europe/Berlin) der letzte Wert mit einem
     * Stempel in (Tag 00:00, Folgetag 00:00], Zustände ohne Zahl ausgelassen; dazu die Zahl der Zeilen je Ortstag.
     *
     * @return array{values: array<string, array<string,float>>, rows: array<string, array<string,int>>}
     */
    private static function handDays(string $csv): array
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $values = []; $rows = []; $max = [];
        foreach (array_slice(explode("\n", trim($csv)), 1) as $line) {
            [$id, $state, $at] = explode(',', $line);
            // v3.15.0 (B-12) — der Stand gehört zur Mitternacht, die ihm folgt oder auf die er fällt: Stand zu Beginn des Tags
            $local = (new \DateTimeImmutable($at))->setTimezone($tz);
            $day = (new \DateTimeImmutable($local->modify('-1 second')->format('Y-m-d')))->modify('+1 day')->format('Y-m-d');
            $rows[$id][$day] = ($rows[$id][$day] ?? 0) + 1;
            if (!is_numeric($state)) continue;
            $values[$id][$day] = (float)$state;   // aufsteigende Zeit je Sensor: der letzte vor Mitternacht gewinnt
            $max[$id] = $local->getTimestamp();
        }
        // ein letzter Tag nach heute nur, wenn die Daten seine Mitternacht erreichen (sonst wäre es ein Stand für morgen)
        foreach ($values as $id => $days) {
            $last = (string)array_key_last($days);
            if ($last > self::TODAY && $max[$id] < (new \DateTimeImmutable("$last 00:00:00", $tz))->getTimestamp()) unset($values[$id][$last]);
        }
        return ['values' => $values, 'rows' => $rows];
    }

    /** @return array<string, array<string,mixed>> Reihen der Antwort nach Schlüssel */
    private static function byKey(array $res): array
    {
        return array_column($res['series'], null, 'key');
    }

    // ── Verlauf aus Home Assistant ──────────────────────────────────────

    public function testTheDownloadWithStatisticsIsReadAsHomeAssistantWritesIt(): void
    {
        $app = $this->app();
        $res = $app->householdImport->import(['csv' => self::ha('ha-verlauf-mit-statistik.csv'), 'preset' => 'home_assistant'], true, self::TODAY);
        $s = self::byKey($res);
        self::assertSame(array_keys(self::HA_KEYS), array_keys($s), 'eine Reihe je entity_id, in der Reihenfolge der Datei');
        // Zeilen ohne Kopf wie im README der Fixture: Strom 1648, Gas 1122, Wasser 394; davon nicht zählbar 1, 2, 2
        self::assertSame([1647, 1120, 392], array_column($res['series'], 'rows_read'));
        self::assertSame([1, 2, 2], array_column(array_column($res['series'], 'not_countable'), 'total'));
        self::assertSame(['total' => 5, 'states' => ['unavailable' => 3, 'unknown' => 2]], $res['not_countable']);
        // v3.15.0 (B-12) — Stand um 0 Uhr: Der 14.10. hat keinen Wert um 00:00 (die erste Zeile endet 01:00), der 24.11. ist
        // nicht erreicht; bis 3.14 41 Tage vom 14.10. bis 23.11., je um einen Tag zu früh
        foreach ($s as $x) {
            self::assertSame(['unassigned', 40, '2026-10-15', '2026-11-23'], [$x['status'], $x['days'], $x['from'], $x['to']], $x['key']);
        }
        self::assertSame([0, []], [$res['skipped'], $res['errors']]);
    }

    public function testEachLocalDayTakesTheLastValueAndTheClockChangeDayHas25Hours(): void
    {
        $csv = self::ha('ha-verlauf-mit-statistik.csv');
        $hand = self::handDays($csv);
        // 25.10.2026: Ende der Sommerzeit, 25 Statistikzeilen bei Strom und Gas (Handrechnung aus der Datei). v3.15.0 (B-12):
        // Die Zeilen des 25.10. (bis 26.10. 00:00) bilden den Stand zu Beginn des 26.10.
        self::assertSame(25, $hand['rows']['sensor.test_gaszaehler']['2026-10-26']);
        self::assertSame(25, $hand['rows']['sensor.test_stromzaehler']['2026-10-26']);
        self::assertSame(24, $hand['rows']['sensor.test_gaszaehler']['2026-10-25']);

        $app = $this->app();
        $app->householdImport->import(['csv' => $csv, 'preset' => 'home_assistant', 'series' => self::haSeries($app)], false, self::TODAY);
        foreach (self::HA_KEYS as $key => $u) {
            $stored = array_column($app->readings->list($u), 'counter', 'date');
            self::assertCount(40, $stored, $key);
            self::assertSame(array_keys($hand['values'][$key]), array_keys($stored), "$key: dieselben Tage");
            foreach ($hand['values'][$key] as $day => $v) self::assertSame($v, (float)$stored[$day], "$key am $day");
        }
        // die Stelle selbst: Gas am 25.10. = Stand 2026-10-24T22:00Z (00:00 Sommerzeit, Beginn des 25.10.), am 26.10. =
        // 2026-10-25T23:00Z (00:00 Winterzeit); bis 3.14 standen dieselben Werte am 24.10. und 25.10.
        $gas = array_column($app->readings->list('gas'), 'counter', 'date');
        self::assertSame([2043.96, 2048.39], [(float)$gas['2026-10-25'], (float)$gas['2026-10-26']]);
    }

    public function testTheFirstRowOfTheWindowIsTheStandAtItsBeginning(): void
    {
        // Recorder allein, Zeitraum ab 14.11. 00:00 Ortszeit: Die erste Zeile je Sensor ist der Startzustand des Servers
        // (2026-11-13T23:00:00.000Z). Sie zählt als Stand zu diesem Zeitpunkt; v3.15.0 (B-12): um 00:00 ist das der Stand zu
        // Beginn des 14.11. (bis 3.14 der Stand am Ende des 13.11., einen Tag zu früh). Der 24.11. ist nicht erreicht.
        $csv = self::ha('ha-verlauf-recorder.csv');
        $app = $this->app();
        $res = $app->householdImport->import(['csv' => $csv, 'preset' => 'home_assistant', 'series' => self::haSeries($app)], true, self::TODAY);
        foreach (self::byKey($res) as $x) self::assertSame(['2026-11-14', '2026-11-23', 10], [$x['from'], $x['to'], $x['days']], $x['key']);
        $app->householdImport->import(['csv' => $csv, 'preset' => 'home_assistant', 'series' => self::haSeries($app)], false, self::TODAY);
        $first = ['strom' => 7241.357, 'gas' => 2139.49, 'wasser' => 311.674];   // die Startzeilen der Datei
        foreach ($first as $u => $v) {
            $r = $app->readings->list($u);
            self::assertSame(['2026-11-14', $v], [$r[0]['date'], (float)$r[0]['counter']], $u);
        }
        // derselbe Stand wie in der Datei mit Statistik zu Beginn des 14.11.: Statistik und Recorder passen aneinander
        $hand = self::handDays(self::ha('ha-verlauf-mit-statistik.csv'));
        self::assertSame(7241.357, $hand['values']['sensor.test_stromzaehler']['2026-11-14']);
    }

    /**
     * v3.15.0 (B-12) — Werte nur von heute bilden den Stand von morgen, und der kommt erst nach seiner Mitternacht: Die Datei
     * hat noch keinen Tag, die App sagt „keine Zeile mit Datum und Stand“ (`errors.import.noRows`; die Anleitung erklärt es,
     * eigene Meldung: Frage P4b-F7). Mit einem Wert genau um 00:00 von heute ist heute da.
     */
    public function testValuesFromTodayOnlyGiveNoReadingYet(): void
    {
        $today = "entity_id,state,last_changed\nsensor.heute,10.5,2026-11-23T07:00:00.000Z\nsensor.heute,11.25,2026-11-23T12:00:00.000Z\n";
        $app = $this->app();
        $req = fn(string $csv) => ['csv' => $csv, 'preset' => 'home_assistant', 'series' => [['key' => 'sensor.heute', 'utility' => 'strom', 'meter_id' => self::defaults($app)['strom']]]];
        // v3.15.0 (P4b-F7) — eine eigene Meldung „nur Werte von heute“ statt „Keine Zeile mit Datum und Stand erkannt“, auch
        // beim Übernehmen. Die 0-Uhr-Regel gilt hier für jede Datei aus Home Assistant, auch mit zwei Werten (E24, nicht nur
        // dichte Reihen wie im Zeitreihen-Import)
        foreach ([true, false] as $dry) {
            try {
                $app->householdImport->import($req($today), $dry, self::TODAY);
                self::fail('kein Stand für den 24.11. erwartet');
            } catch (\Energietracker\Support\LocalizedException $e) {
                self::assertSame('errors.import.onlyToday', $e->key, $dry ? 'Trockenlauf' : 'Übernehmen');
            }
        }
        self::assertSame([], $app->readings->list('strom'), 'nichts geschrieben');
        // eine Datei nur mit dem Kopf bleibt bei der bisherigen Meldung
        try {
            $app->householdImport->import($req("entity_id,state,last_changed\n"), true, self::TODAY);
            self::fail('angenommen');
        } catch (\InvalidArgumentException $e) {
            self::assertNotInstanceOf(\Energietracker\Support\LocalizedException::class, $e);
            self::assertSame($app->i18n->t('errors.import.noRows'), $e->getMessage());
        }
        $mitMitternacht = "entity_id,state,last_changed\nsensor.heute,10,2026-11-22T23:00:00.000Z\n" . substr($today, strlen("entity_id,state,last_changed\n"));
        $dry = $app->householdImport->import($req($mitMitternacht), true, self::TODAY);
        self::assertSame(['2026-11-23', '2026-11-23', 1], [$dry['series'][0]['from'], $dry['series'][0]['to'], $dry['series'][0]['days']],
            'der Stand um 00:00 von heute');
        // die Regel selbst, mit Tag der Daten
        $acc = ['days' => ['2026-11-24' => 11.25], 'max' => strtotime('2026-11-23T12:00:00Z')];
        $m = ['day_rule' => 'midnight', 'value_kind' => 'counter'];
        $tz = new \DateTimeZone('Europe/Berlin');
        self::assertSame([], \Energietracker\Services\SeriesImportService::reachedDays($acc, $m, $tz, '2026-11-23'));
        self::assertSame(['2026-11-24' => 11.25], \Energietracker\Services\SeriesImportService::reachedDays($acc, $m, $tz, '2026-11-24'), 'am 24.11. ist er da');
    }

    public function testStatesWithoutANumberAreLeftOutAndCounted(): void
    {
        $csv = self::ha('ha-verlauf-recorder.csv');
        $app = $this->app();
        $res = $app->householdImport->import(['csv' => $csv, 'preset' => 'home_assistant', 'series' => self::haSeries($app)], true, self::TODAY);
        self::assertSame(['total' => 5, 'states' => ['unavailable' => 3, 'unknown' => 2]], $res['not_countable']);
        self::assertSame(['unknown' => 1, 'unavailable' => 1], self::byKey($res)['sensor.test_gaszaehler']['not_countable']['states']);
        // Strom fällt am 17.11. 03:12 aus und meldet sich 05:40 zurück: Der Tag nimmt den letzten Wert mit Zahl
        $app->householdImport->import(['csv' => $csv, 'preset' => 'home_assistant', 'series' => self::haSeries($app)], false, self::TODAY);
        $hand = self::handDays($csv);
        $strom = array_column($app->readings->list('strom'), 'counter', 'date');
        self::assertSame($hand['values']['sensor.test_stromzaehler']['2026-11-17'], (float)$strom['2026-11-17']);
        foreach (['strom', 'gas', 'wasser'] as $u) {
            foreach ($app->readings->list($u) as $r) self::assertIsNumeric($r['counter']);
        }
    }

    public function testAnotherFileIsNotAHomeAssistantDownload(): void
    {
        $app = $this->app();
        try {
            $app->householdImport->import(['csv' => "datum;stand\n2026-01-01;10\n", 'preset' => 'home_assistant'], true, self::TODAY);
            self::fail('kein Kopf entity_id,state,last_changed');
        } catch (LocalizedException $e) {
            self::assertSame('errors.import.haHeader', $e->key);
        }
    }

    // ── Formen und Zuordnung ────────────────────────────────────────────

    public function testLongAndWideFormGiveTheSameReadings(): void
    {
        $long = "Datum;Zähler;Stand\n01.03.2026;Strom;1000,5\n01.03.2026;Wasser;50,1\n02.03.2026;Strom;1008,7\n03.03.2026;Strom;1017,2\n03.03.2026;Wasser;50,4\n";
        $wide = "Datum;Strom;Wasser\n01.03.2026;1000,5;50,1\n02.03.2026;1008,7;\n03.03.2026;1017,2;50,4\n";
        $out = [];
        foreach (['long' => [$long, ['form' => 'long', 'skip_rows' => 1, 'date_col' => 0, 'meter_col' => 1, 'value_col' => 2]],
                  'wide' => [$wide, ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1, 2]]]] as $form => [$csv, $mapping]) {
            exec('rm -rf ' . escapeshellarg($this->dir) . '/*');
            $app = $this->app();
            $ids = self::defaults($app);
            $series = [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => $ids['strom']], ['key' => 'Wasser', 'utility' => 'wasser', 'meter_id' => $ids['wasser']]];
            $dry = $app->householdImport->import(['csv' => $csv, 'mapping' => $mapping, 'series' => $series], true, self::TODAY);
            self::assertSame([0, 5], [$dry['skipped'], $dry['totals']['readings']], $form);
            $app->householdImport->import(['csv' => $csv, 'mapping' => $mapping, 'series' => $series], false, self::TODAY);
            $out[$form] = [array_column($app->readings->list('strom'), 'counter', 'date'), array_column($app->readings->list('wasser'), 'counter', 'date')];
        }
        self::assertSame($out['long'], $out['wide']);
        self::assertSame(['2026-03-01' => 1000.5, '2026-03-02' => 1008.7, '2026-03-03' => 1017.2], $out['wide'][0]);
    }

    public function testNewMetersAreCreatedWithTheirFirstDay(): void
    {
        $csv = "Datum;Wallbox\n05.01.2026;10\n06.01.2026;25,5\n";
        $app = $this->app();
        $series = [['key' => 'Wallbox', 'utility' => 'strom', 'name' => 'Wallbox']];
        $dry = $app->householdImport->import(['csv' => $csv, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]], 'series' => $series], true, self::TODAY);
        self::assertSame(['utility' => 'strom', 'meter_id' => null, 'name' => 'Wallbox', 'new' => true], $dry['series'][0]['target']);
        self::assertSame(1, $dry['totals']['meters_new']);
        self::assertCount(1, $app->meters->list('strom'), 'der Trockenlauf legt nichts an');
        $real = $app->householdImport->import(['csv' => $csv, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]], 'series' => $series], false, self::TODAY);
        self::assertTrue($real['series'][0]['created']);
        $m = $app->meters->get('strom', $real['series'][0]['meter_id']);
        self::assertSame(['Wallbox', '2026-01-05'], [$m['name'], $m['devices'][0]['installed_on']]);
        self::assertSame([10.0, 25.5], array_map('floatval', array_column($app->readings->list('strom', $m['id']), 'counter')));
    }

    public function testWhatTheHouseholdDoesNotTakeIsRefused(): void
    {
        $app = $this->app();
        $ids = self::defaults($app);
        $period = $app->meters->create('wasser', ['name' => 'Zeitraum', 'capture' => 'period']);
        $csv = "Datum;A;B\n01.03.2026;1;2\n";
        $wide = ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1, 2]];
        $cases = [
            'errors.import.seriesUnassigned' => [[['key' => 'A', 'utility' => 'strom', 'meter_id' => $ids['strom']]], false],
            'errors.import.seriesSameMeter'  => [[['key' => 'A', 'utility' => 'strom', 'meter_id' => $ids['strom']], ['key' => 'B', 'utility' => 'strom', 'meter_id' => $ids['strom']]], true],
            'errors.import.notCounterMeter'  => [[['key' => 'A', 'utility' => 'wasser', 'meter_id' => $period['id']], ['key' => 'B', 'skip' => true]], true],
            'errors.import.notCounterMeter ' => [[['key' => 'A', 'utility' => 'heizoel', 'name' => 'Tank'], ['key' => 'B', 'skip' => true]], true],
        ];
        foreach ($cases as $key => [$series, $dry]) {
            try {
                $app->householdImport->import(['csv' => $csv, 'mapping' => $wide, 'series' => $series], $dry, self::TODAY);
                self::fail("$key erwartet");
            } catch (LocalizedException $e) {
                self::assertSame(trim($key), $e->key);
            }
        }
        foreach ([['value_cols' => '1'] + $wide, ['form' => 'quer'] + $wide, ['value_cols' => [1, 1]] + $wide, ['value_cols' => [0]] + $wide] as $bad) {
            try {
                $app->householdImport->import(['csv' => $csv, 'mapping' => $bad], true, self::TODAY);
                self::fail('Zuordnung ungültig: ' . json_encode($bad));
            } catch (LocalizedException $e) {
                self::assertSame('errors.import.mappingInvalid', $e->key);
            }
        }
        try {
            $app->householdImport->import(['csv' => $csv, 'mapping' => $wide, 'series' => ['key' => 'A']], true, self::TODAY);
            self::fail('series als Objekt');
        } catch (LocalizedException $e) {
            self::assertSame('errors.common.listExpected', $e->key);
        }
        $many = 'Datum;' . implode(';', range(1, 51)) . "\n01.03.2026;" . implode(';', range(1, 51)) . "\n";
        try {
            $app->householdImport->import(['csv' => $many, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => range(1, 50)]], true, self::TODAY);
            $app->householdImport->import(['csv' => "D;Z;W\n" . implode("\n", array_map(fn($i) => "01.03.2026;z$i;$i", range(1, 51))), 'mapping' => ['form' => 'long', 'skip_rows' => 1, 'date_col' => 0, 'meter_col' => 1, 'value_col' => 2]], true, self::TODAY);
            self::fail('mehr als 50 Zähler');
        } catch (LocalizedException $e) {
            self::assertSame('errors.import.tooManySeries', $e->key);
        }
        self::assertSame([], $app->readings->list('strom'), 'nichts geschrieben');
    }

    // ── Elf Jahre täglich ───────────────────────────────────────────────

    /**
     * Elf Jahre täglich vom 01.10.2014 bis 30.09.2025 (4.018 Tage), breit: Strom (kWh), Gas (m³), Wasser (m³), Stand am
     * Ende des Tages, Dezimalkomma. Eigene Physik mit festem Startwert: Temperatur als Sinus über das Jahr, Gas aus
     * Warmwasser und Gradtagen unter 15 °C, Strom mit Winterspitze, Wasser mit Garten im Sommer. Optional ein Tippfehler
     * (Komma vergessen: Stand × 10) am Tag `$typo` beim Gas.
     *
     * @return array{csv:string, truth: array<string, array<string,float>>, temps: array<string,array<string,mixed>>}
     */
    private static function elevenYears(?string $typo = null): array
    {
        mt_srand(3141);
        $c = ['strom' => 21000.0, 'gas' => 8000.0, 'wasser' => 400.0];
        $truth = []; $temps = [];
        $csv = "Datum;Strom (kWh);Gas (m³);Wasser (m³)\n";
        for ($t = strtotime('2014-10-01T12:00:00Z'); $t <= strtotime('2025-09-30T12:00:00Z'); $t += 86400) {
            $day = gmdate('Y-m-d', $t);
            $doy = (int)gmdate('z', $t);
            $avg = 9.5 - 9.0 * cos(2 * M_PI * ($doy - 15) / 365.25);
            $temps[$day] = ['avg' => round($avg, 1), 'min' => round($avg - 4, 1), 'max' => round($avg + 4, 1), 'source' => 'csv'];
            $noise = fn(float $w): float => 1 + $w * (mt_rand(-1000, 1000) / 1000);
            $c['strom'] += round((8.5 + 2.0 * cos(2 * M_PI * ($doy - 15) / 365.25)) * $noise(0.08), 3);
            $c['gas']   += round((0.35 + 0.30 * max(0.0, 15.0 - $avg)) * $noise(0.05), 3);
            $summer = $doy > 140 && $doy < 250 ? 0.10 : 0.0;   // Garten im Sommer
            $c['wasser'] += round((0.12 + $summer) * $noise(0.1), 3);
            foreach ($c as $u => $v) $truth[$u][$day] = round($v, 3);
            $gas = $day === $typo ? $truth['gas'][$day] * 10 : $truth['gas'][$day];
            $csv .= gmdate('d.m.Y', $t) . ';' . implode(';', array_map(fn($v) => number_format($v, 3, ',', ''), [$truth['strom'][$day], $gas, $truth['wasser'][$day]])) . "\n";
        }
        return ['csv' => $csv, 'truth' => $truth, 'temps' => $temps];
    }

    private const WIDE = ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1, 2, 3]];

    /** @return list<array<string,mixed>> */
    private static function wideSeries(App $app): array
    {
        $ids = self::defaults($app);
        return [['key' => 'Strom (kWh)', 'utility' => 'strom', 'meter_id' => $ids['strom']],
                ['key' => 'Gas (m³)', 'utility' => 'gas', 'meter_id' => $ids['gas']],
                ['key' => 'Wasser (m³)', 'utility' => 'wasser', 'meter_id' => $ids['wasser']]];
    }

    public function testATypoIsAskedAboutWithoutStoredReadingsAndBeyond4000Intervals(): void
    {
        // der Tippfehler nach dem 4.000. Abstand: Die Vorschau eines CSV-Imports prüfte dort nach der alten Regel
        $typo = '2025-08-20';
        $f = self::elevenYears($typo);
        $app = $this->app();
        $app->store->write('temperatures.json', $f['temps']);
        $t0 = microtime(true);
        $res = $app->householdImport->import(['csv' => $f['csv'], 'mapping' => self::WIDE, 'series' => self::wideSeries($app)], true, self::TODAY);
        $dryTime = microtime(true) - $t0;
        $gas = self::byKey($res)['Gas (m³)'];
        self::assertSame(4018, $gas['readings']);
        self::assertGreaterThan(4000, $gas['readings'] - 1, 'mehr Abstände als die Sammelabfrage der CSV-Vorschau nimmt');
        self::assertSame([], $app->readings->list('gas'), 'der Gaszähler ist leer');
        $flagged = array_column(array_filter($gas['rows'], fn($r) => $r['issues'] !== []), null, 'date');
        // der Tippfehler fragt (Sprung bzw. Größenordnung), der Tag danach ist „kleiner als der vorige Stand“ — wie beim
        // Eintippen der Reihe nach; sonst fragt bei dieser Physik keine Zeile
        self::assertSame([$typo, '2025-08-21'], array_keys($flagged));
        self::assertContains($flagged[$typo]['issues'][0]['type'], ['jump', 'magnitude']);
        self::assertSame('lower', $flagged['2025-08-21']['issues'][0]['type']);
        self::assertSame(2, $gas['flagged']);
        self::assertSame(0, self::byKey($res)['Strom (kWh)']['flagged']);
        self::assertSame(0, self::byKey($res)['Wasser (m³)']['flagged']);
        self::assertLessThan(30.0, $dryTime, 'Trockenlauf der großen Datei');
    }

    public function testTheMonthsAfterTheMoveAreTheFileMonths(): void
    {
        $f = self::elevenYears();
        $app = $this->app();
        $ids = self::defaults($app);
        // ein Stand am Tag eines vorhandenen: Die Datei ersetzt ihn, die Vorschau zeigt es; derselbe Wert bleibt „unverändert“
        $app->readings->create('strom', ['meter_id' => $ids['strom'], 'date' => '2020-06-15', 'counter' => 50000.0]);
        $app->readings->create('strom', ['meter_id' => $ids['strom'], 'date' => '2021-01-10', 'counter' => $f['truth']['strom']['2021-01-10']]);
        $dry = $app->householdImport->import(['csv' => $f['csv'], 'mapping' => self::WIDE, 'series' => self::wideSeries($app)], true, self::TODAY);
        $strom = self::byKey($dry)['Strom (kWh)'];
        self::assertSame([1, 1, 4016], [$strom['overwrite'], $strom['same'], $strom['new']]);
        // der ersetzte Stand zählt ab seinem Tag nicht mehr: Der Tag danach fragt nicht („kleiner als 50.000“)
        self::assertSame(0, $strom['flagged']);
        $row = array_values(array_filter($strom['rows'], fn($r) => $r['effect'] === 'overwrite'))[0];
        self::assertSame(['2020-06-15', $f['truth']['strom']['2020-06-15'], 50000.0], [$row['date'], $row['counter'], $row['old_counter']]);
        $t0 = microtime(true);
        $real = $app->householdImport->import(['csv' => $f['csv'], 'mapping' => self::WIDE, 'series' => self::wideSeries($app)], false, self::TODAY);
        self::assertLessThan(30.0, microtime(true) - $t0, 'echter Lauf der großen Datei');
        // der unveränderte Tag wird nicht geschrieben (er bleibt mit Notiz und Kennzeichen, wie er ist)
        self::assertSame(['readings' => 3 * 4018 - 1, 'imported' => 3 * 4018 - 2, 'overwritten' => 1, 'unchanged' => 1, 'skipped' => 0, 'meters_new' => 0], $real['totals']);

        // Handrechnung: Ein Stand am Tag D ist der Stand am Ende von D (wie Home Assistant um 23:55 und der
        // Zeitreihen-Import). Der Monat M zählt damit vom Stand am 1. von M bis zum Stand am 1. des Folgemonats.
        // Ungerundet über dieselben Tagesabschnitte wie die Monatszeilen (amountBetween); die Zeile selbst gerundet.
        foreach (['strom' => 'kwh', 'wasser' => 'm3'] as $u => $field) {
            $meter = $app->meters->get($u, $ids[$u]);
            $rows = array_column($app->consumption->forMeter($u, $meter, null, '2025-10-01'), null, 'ym');
            foreach (['2015-02', '2018-07', '2020-06', '2024-02', '2025-08'] as $ym) {
                $next = date('Y-m', (int)strtotime("$ym-01 +1 month"));
                $hand = $f['truth'][$u]["$next-01"] - $f['truth'][$u]["$ym-01"];
                $exact = $app->consumption->amountBetween($u, $meter, "$ym-01", "$next-01", '2025-10-01');
                self::assertSame(0, $exact['open'], "$u $ym ohne Lücke");
                self::assertEqualsWithDelta($hand, $exact['kwh'], 1e-6, "$u $ym");
                self::assertEqualsWithDelta($hand, (float)($rows[$ym][$field] ?? $rows[$ym]['kwh']), 0.05, "$u $ym (Zeile, gerundet)");
            }
        }
    }

    public function testAMoveIntoAFullYearSeesTheHeatingStartThroughTheModel(): void
    {
        // Gas wöchentlich: Im ersten Jahr der Datei gibt es kein Heizmodell (leerer Zähler), der erste kalte Abstand nach
        // dem Sommer fragt nach der alten Regel. Ab dem zweiten Jahr rechnet die Erwartung nach dem Wetter mit den
        // früheren Zeilen der Datei, als wären sie gespeichert: Der Heizbeginn fragt nicht mehr.
        $f = self::elevenYears();
        $app = $this->app();
        $app->store->write('temperatures.json', $f['temps']);
        $weekly = "Datum;Gas\n";
        foreach ($f['truth']['gas'] as $day => $v) {
            if ($day < '2015-04-01' || $day > '2018-03-31' || (int)date('N', (int)strtotime($day)) !== 1) continue;
            $weekly .= date('d.m.Y', (int)strtotime($day)) . ';' . number_format($v, 3, ',', '') . "\n";
        }
        $ids = self::defaults($app);
        $res = $app->householdImport->import(['csv' => $weekly, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
            'series' => [['key' => 'Gas', 'utility' => 'gas', 'meter_id' => $ids['gas']]]], true, self::TODAY);
        $flagged = array_column(array_filter($res['series'][0]['rows'], fn($r) => $r['issues'] !== []), 'date');
        $year1 = array_filter($flagged, fn($d) => $d < '2016-04-01');
        $later = array_filter($flagged, fn($d) => $d >= '2016-04-01');
        self::assertNotSame([], $year1, 'ohne Modell fragt der Heizbeginn im ersten Jahr');
        self::assertSame([], array_values($later), 'mit dem Modell aus den früheren Zeilen fragt keiner');
    }

    public function testEachRowIsJudgedAsIfTheEarlierRowsWereStored(): void
    {
        // Strom (keine Heizart): Die Rückfragen der Vorschau sind genau die, die das Eintippen der Reihe nach brächte
        // (ReadingService::plausibilityFor nach jedem gespeicherten Stand). Mit einem gespeicherten Stand davor und
        // einem danach, einem Tippfehler und einem Stand, der kleiner ist als der danach gespeicherte.
        $days = []; $v = 1000.0;
        for ($i = 0; $i < 30; $i++) { $v += 8.0 + ($i % 4); $days[date('Y-m-d', (int)strtotime("2026-02-01 +$i day"))] = $v; }
        $days['2026-02-12'] = $days['2026-02-12'] * 10;   // Tippfehler
        $days['2026-03-02'] = 1290.0;                      // größer als der gespeicherte Stand am 03.03.
        $csv = "Datum;Strom\n" . implode('', array_map(fn($d, $x) => "$d;" . number_format($x, 1, '.', '') . "\n", array_keys($days), $days));
        $app = $this->app();
        $id = self::defaults($app)['strom'];
        $app->readings->create('strom', ['meter_id' => $id, 'date' => '2026-01-25', 'counter' => 950.0]);
        $app->readings->create('strom', ['meter_id' => $id, 'date' => '2026-03-03', 'counter' => 1280.0]);
        $series = [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => $id]];
        $map = ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]];
        $res = $app->householdImport->import(['csv' => $csv, 'mapping' => $map, 'series' => $series], true, self::TODAY);
        $preview = array_column(array_map(fn($r) => ['date' => $r['date'], 'issues' => $r['issues']], $res['series'][0]['rows']), 'issues', 'date');

        $manual = [];
        foreach ($days as $d => $x) {
            $meter = $app->meters->get('strom', $id);
            $p = $app->readings->plausibilityFor('strom', $meter, $d, $x, $app->readingChecks, self::TODAY);
            if ($p['issues'] !== []) $manual[$d] = $p['issues'];
            $app->readings->upsertMany('strom', $id, [['date' => $d, 'counter' => $x]], 'csv');
        }
        self::assertSame(['2026-02-12', '2026-02-13', '2026-03-02'], array_keys($manual), 'Probe: so fragt das Eintippen');
        self::assertEquals($manual, $preview);
    }

    public function testWhatIsAlreadyThereStays(): void
    {
        // Ein gespeicherter Stand mit Notiz und „geschätzt“ an einem Tag der Datei: Bei gleichem Wert bleibt er, wie er ist
        // (die Vorschau sagt „unverändert“); bei anderem Wert ersetzt die Datei den Stand (Regel des CSV-Imports), seine
        // Notiz bleibt (die Datei hat keine), „geschätzt“ gilt für den neuen Wert nicht mehr.
        $app = $this->app();
        $id = self::defaults($app)['strom'];
        $app->readings->create('strom', ['meter_id' => $id, 'date' => '2026-03-02', 'counter' => 108.0, 'note' => 'Foto im Ordner', 'is_estimated' => true]);
        $app->readings->create('strom', ['meter_id' => $id, 'date' => '2026-03-03', 'counter' => 115.0, 'note' => 'vom Versorger geschätzt', 'is_estimated' => true]);
        $csv = "Datum;Strom\n2026-03-01;100\n2026-03-02;108\n2026-03-03;116\n";
        $req = ['csv' => $csv, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
                'series' => [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => $id]]];
        $dry = $app->householdImport->import($req, true, self::TODAY);
        self::assertSame([1, 1, 1], [$dry['series'][0]['new'], $dry['series'][0]['same'], $dry['series'][0]['overwrite']]);
        $real = $app->householdImport->import($req, false, self::TODAY);
        self::assertSame([1, 1, 1], [$real['series'][0]['imported'], $real['series'][0]['unchanged'], $real['series'][0]['overwritten']]);
        self::assertSame(2, $real['totals']['readings'], 'geschrieben: neu und ersetzt');
        $by = array_column($app->readings->list('strom', $id), null, 'date');
        self::assertSame([108.0, 'Foto im Ordner', true], [(float)$by['2026-03-02']['counter'], $by['2026-03-02']['note'], (bool)$by['2026-03-02']['is_estimated']]);
        self::assertArrayNotHasKey('source', $by['2026-03-02'], 'unverändert: auch die Herkunft bleibt');
        self::assertSame([116.0, 'vom Versorger geschätzt', false], [(float)$by['2026-03-03']['counter'], $by['2026-03-03']['note'], (bool)$by['2026-03-03']['is_estimated']]);
    }

    public function testARowAfterTodayAsksAboutTheFuture(): void
    {
        $app = $this->app();
        $id = self::defaults($app)['strom'];
        $csv = "Datum;Strom\n2026-11-22;100\n2026-11-23;108\n2026-11-24;116\n";
        $res = $app->householdImport->import(['csv' => $csv, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
            'series' => [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => $id]]], true, self::TODAY);
        $rows = array_column($res['series'][0]['rows'], 'issues', 'date');
        self::assertSame(['2026-11-24'], array_keys($rows));
        self::assertSame('future', $rows['2026-11-24'][0]['type']);
    }

    public function testTheDryRunSeesTheFirstDeviceAsTheSaveWill(): void
    {
        // Das Gerät ist ab dem 15.03. eingebaut, die Datei beginnt am 01.03.: Beim Speichern verlegt die App den Einbau
        // des ersten Geräts auf den 01.03. (MeterService::backdateFirstDevice). Der Trockenlauf rechnet schon so; sonst
        // erklärte „Gerätetausch am 15.03.“ den Tippfehler an diesem Tag.
        $app = $this->app();
        $m = $app->meters->create('strom', ['name' => 'Werkstatt', 'installed_on' => '2026-03-15']);
        $days = []; $v = 500.0;
        for ($i = 0; $i < 20; $i++) { $v += 6.0 + ($i % 3); $days[sprintf('2026-03-%02d', $i + 1)] = $v; }
        $days['2026-03-15'] *= 10;
        $csv = "Datum;W\n" . implode('', array_map(fn($d, $x) => "$d;$x\n", array_keys($days), $days));
        $req = ['csv' => $csv, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
                'series' => [['key' => 'W', 'utility' => 'strom', 'meter_id' => $m['id']]]];
        $res = $app->householdImport->import($req, true, self::TODAY);
        self::assertSame(['2026-03-15', '2026-03-16'], array_column($res['series'][0]['rows'], 'date'));
        $app->householdImport->import($req, false, self::TODAY);
        self::assertSame('2026-03-01', $app->meters->get('strom', $m['id'])['devices'][0]['installed_on']);
    }

    public function testTheTypicalDayEqualsTheRuleOfTheEntry(): void
    {
        // typicalOf liest nur das Ende der Folge: dasselbe Ergebnis wie typicalPerDay über alles (zufällige Folgen mit
        // Rückgängen, Gerätewechseln und Lücken)
        $app = $this->app();
        $m = new \ReflectionMethod(HouseholdImportService::class, 'typicalOf');
        mt_srand(77);
        for ($run = 0; $run < 200; $run++) {
            $seq = []; $c = 100.0; $day = strtotime('2026-01-01');
            for ($i = 0, $n = mt_rand(0, 40); $i < $n; $i++) {
                $day += 86400 * mt_rand(1, 3);
                $c += mt_rand(0, 9) === 0 ? -mt_rand(1, 50) : mt_rand(0, 300) / 10;
                $seq[] = ['date' => date('Y-m-d', $day), 'counter' => $c, 'device_id' => mt_rand(0, 12) === 0 ? 'd2' : 'd1'];
            }
            $cut = mt_rand(0, count($seq));
            $after = mt_rand(0, 3);
            $before = array_slice($seq, 0, $cut);
            $real = array_merge(array_fill(0, $after, ['date' => '0000', 'counter' => 0]), array_slice($seq, $cut));
            self::assertSame($app->readings->typicalPerDay($seq), $m->invoke($app->householdImport, $before, $real, $after), "Folge $run");
        }
    }

    // ── Zeilen, die das Speichern nicht annimmt (v3.14.0) ───────────────

    /** Meldung der Prüfung für einen Tag außerhalb des Eingabebereichs, mit dem Tag in der Schreibweise der Sprache. */
    private static function outOfRange(App $app, string $shown): string
    {
        return $app->i18n->t('errors.common.dateOutOfRange', ['field' => 'date', 'date' => $shown, 'min' => '1900', 'max' => '2100']);
    }

    public function testADayOutsideTheInputYearsIsNamedAsADateAndTheRangeIsThatOfTheValidRows(): void
    {
        // Ränder des Eingabebereichs: 31.12.1899 und 01.01.2101 fallen heraus, 01.01.1900 und 31.12.2100 bleiben. Die
        // Zahlen sind gültige Stände; die Meldung nennt das Jahr, nicht den Zählerstand. Der Zeitraum der Vorschau ist der
        // der übernommenen Stände (Handrechnung: 01.01.1900 bis 31.12.2100, drei Stände, zwei verworfen).
        $app = $this->app();
        $id = self::defaults($app)['strom'];
        $csv = "Datum;Strom\n31.12.1899;100\n01.01.1900;110\n01.03.2026;1000\n31.12.2100;5000\n01.01.2101;5100\n";
        $res = $app->householdImport->import(['csv' => $csv, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
            'series' => [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => $id]]], true, self::TODAY);
        $s = $res['series'][0];
        self::assertSame(['ok', 5, 3, 2, '1900-01-01', '2100-12-31'], [$s['status'], $s['days'], $s['readings'], $s['invalid'], $s['from'], $s['to']]);
        self::assertSame([self::outOfRange($app, '31.12.1899'), self::outOfRange($app, '01.01.2101')], $res['errors']);
        self::assertSame([0, 2], [$res['skipped'], $res['totals']['invalid']]);
        foreach ($res['errors'] as $e) self::assertStringNotContainsString('Zählerstand', $e, 'der Grund ist das Datum');
    }

    public function testANewMeterStartsAtItsFirstValidDayAndTheHistoryNamesOnlyValidDays(): void
    {
        // Verlauf aus Home Assistant, neuer Zähler: Die erste Zeile liegt 1899 (v3.15.0: Stand zu Beginn des 31.12.1899). Der
        // Zähler wird am ersten gültigen Tag eingebaut, nicht 1899 (bis 3.14 brach das Übernehmen dort ab); die Zeile
        // steht als verworfen in der Antwort, der Verlauf nennt die übernommenen Tage. v3.15.0 (B-12): Ein Stand um 08:00 UTC
        // ist der Stand zu Beginn des Folgetags (die Zeile 1899 deshalb am 30.12.: Stand des 31.12.1899).
        $csv = "entity_id,state,last_changed\nsensor.alt,7.5,1899-12-30T12:00:00.000Z\nsensor.alt,8.25,2026-02-10T08:00:00.000Z\n"
            . "sensor.alt,9.5,2026-02-11T08:00:00.000Z\n";
        $req = ['csv' => $csv, 'preset' => 'home_assistant', 'series' => [['key' => 'sensor.alt', 'utility' => 'gas', 'name' => 'Altbau']]];
        $app = $this->app();
        $dry = $app->householdImport->import($req, true, self::TODAY);
        self::assertSame(['ok', 2, 1, '2026-02-11', '2026-02-12', 1], [$dry['series'][0]['status'], $dry['series'][0]['readings'],
            $dry['series'][0]['invalid'], $dry['series'][0]['from'], $dry['series'][0]['to'], $dry['totals']['meters_new']]);
        $real = $app->householdImport->import($req, false, self::TODAY);
        $s = $real['series'][0];
        self::assertSame([true, 2, 1], [$s['created'], $s['imported'], $s['skipped']]);
        self::assertSame([self::outOfRange($app, '31.12.1899')], $s['errors']);
        $m = $app->meters->get('gas', $s['meter_id']);
        self::assertSame(['Altbau', '2026-02-11'], [$m['name'], $m['devices'][0]['installed_on']]);
        self::assertSame(['2026-02-11' => 8.25, '2026-02-12' => 9.5], array_map('floatval', array_column($app->readings->list('gas', $m['id']), 'counter', 'date')));
        $entry = $app->activity->list(['kind' => HouseholdImportService::KIND])[0];
        self::assertSame(['2026-02-11', '2026-02-12', 2], [$entry['params']['from'], $entry['params']['to'], $entry['ref']['readings']]);
    }

    public function testASeriesWithoutAValidRowCreatesNoMeter(): void
    {
        // Zwei Reihen: „Haupt“ mit zwei gültigen Ständen auf den Stromzähler, „Kaputt“ nur mit negativen Werten auf einen
        // neuen Gaszähler. Die Vorschau sagt `empty` und zählt den Zähler nicht als neu; das Übernehmen legt ihn nicht an.
        $csv = "Datum;Zähler;Stand\n01.03.2026;Haupt;1000,5\n01.03.2026;Kaputt;-3,5\n02.03.2026;Haupt;1004\n02.03.2026;Kaputt;-2\n";
        $map = ['form' => 'long', 'skip_rows' => 1, 'date_col' => 0, 'meter_col' => 1, 'value_col' => 2];
        $app = $this->app();
        $ids = self::defaults($app);
        $series = [['key' => 'Haupt', 'utility' => 'strom', 'meter_id' => $ids['strom']], ['key' => 'Kaputt', 'utility' => 'gas', 'name' => 'Kaputt']];
        $dry = $app->householdImport->import(['csv' => $csv, 'mapping' => $map, 'series' => $series], true, self::TODAY);
        $by = self::byKey($dry);
        self::assertSame(['empty', 0, 2, null, null, true], [$by['Kaputt']['status'], $by['Kaputt']['readings'], $by['Kaputt']['invalid'],
            $by['Kaputt']['from'], $by['Kaputt']['to'], $by['Kaputt']['target']['new']]);
        self::assertSame(['ok', 2], [$by['Haupt']['status'], $by['Haupt']['readings']]);
        self::assertSame([2, 2, 0], [$dry['totals']['readings'], $dry['totals']['invalid'], $dry['totals']['meters_new']]);
        self::assertSame([
            $app->i18n->t('errors.reading.counterInvalid', ['value' => '-3.5']) . ' (01.03.2026)',
            $app->i18n->t('errors.reading.counterInvalid', ['value' => '-2']) . ' (02.03.2026)',
        ], $dry['errors']);
        $real = $app->householdImport->import(['csv' => $csv, 'mapping' => $map, 'series' => $series], false, self::TODAY);
        self::assertSame(['Haupt'], array_column($real['series'], 'key'));
        self::assertSame([0, 2], [$real['totals']['meters_new'], $real['totals']['readings']]);
        self::assertSame([$ids['gas']], array_column($app->meters->list('gas'), 'id'), 'kein neuer Gaszähler');
    }

    public function testATimestampThatDoesNotExistIsAnUnreadableRowNotAnotherDay(): void
    {
        // Verlauf aus Home Assistant, von Hand bearbeitet: 29.02.2026 (kein Schaltjahr), 31.09. und 24:15 gibt es nicht.
        // Die Zeilen zählen wie in der Tabelle als „kein Datum oder Wert erkannt“; bis 3.14 landeten die Stände still am
        // 01.03., 01.10. und 11.10.
        // v3.15.0 (B-12): ein Stand um 09:00 UTC ist der Stand zu Beginn des Folgetags (26.02. → 27.02., 12.10. → 13.10.)
        $csv = "entity_id,state,last_changed\nsensor.y,20.5,2026-02-26T09:00:00.000Z\nsensor.y,21,2026-02-29T09:00:00.000Z\n"
            . "sensor.y,22,2026-09-31T09:00:00.000Z\nsensor.y,23,2026-10-10T24:15:00.000Z\nsensor.y,24,2026-10-12T09:00:00.000Z\n";
        $app = $this->app();
        $req = ['csv' => $csv, 'preset' => 'home_assistant', 'series' => [['key' => 'sensor.y', 'utility' => 'strom', 'meter_id' => self::defaults($app)['strom']]]];
        $dry = $app->householdImport->import($req, true, self::TODAY);
        self::assertSame(3, $dry['skipped']);
        self::assertSame(array_map(fn(int $line, string $raw) => $app->i18n->t('errors.import.seriesRow', ['line' => $line, 'value' => $raw]),
            [3, 4, 5], ['sensor.y,21,2026-02-29T09:00:00.000Z', 'sensor.y,22,2026-09-31T09:00:00.000Z', 'sensor.y,23,2026-10-10T24:15:00.000Z']), $dry['errors']);
        self::assertSame([2, 2, '2026-02-27', '2026-10-13'], [$dry['series'][0]['days'], $dry['series'][0]['readings'], $dry['series'][0]['from'], $dry['series'][0]['to']]);
        $app->householdImport->import($req, false, self::TODAY);
        self::assertSame(['2026-02-27', '2026-10-13'], array_column($app->readings->list('strom'), 'date'));
    }

    public function testAFileWithoutAnyValidRowChangesNothing(): void
    {
        // nur die ungültige Reihe: kein Zähler, keine Sicherung, kein Eintrag im Verlauf, 400 errors.import.noRows
        $csv = "Datum;Zähler;Stand\n01.03.2026;Kaputt;-3,5\n02.03.2026;Kaputt;-2\n";
        $req = ['csv' => $csv, 'mapping' => ['form' => 'long', 'skip_rows' => 1, 'date_col' => 0, 'meter_col' => 1, 'value_col' => 2],
                'series' => [['key' => 'Kaputt', 'utility' => 'gas', 'name' => 'Kaputt']]];
        $app = $this->app();
        $gas = array_column($app->meters->list('gas'), 'id');
        $snaps = array_column($app->backups->listSnapshots(), 'name');
        $dry = $app->householdImport->import($req, true, self::TODAY);
        self::assertSame(['empty', 0, 0], [$dry['series'][0]['status'], $dry['totals']['readings'], $dry['totals']['meters_new']]);
        try {
            $app->householdImport->import($req, false, self::TODAY);
            self::fail('errors.import.noRows erwartet');
        } catch (\InvalidArgumentException $e) {
            self::assertSame($app->i18n->t('errors.import.noRows'), $e->getMessage());
        }
        self::assertSame($gas, array_column($app->meters->list('gas'), 'id'));
        self::assertSame($snaps, array_column($app->backups->listSnapshots(), 'name'), 'keine Sicherung');
        self::assertSame([], $app->activity->list(['kind' => HouseholdImportService::KIND]), 'kein Eintrag im Verlauf');
    }

    // ── Snapshot, Verlauf, Herkunft, Cache ──────────────────────────────

    public function testOnlyTheRealRunSavesASnapshotAndNamesItInTheHistory(): void
    {
        $csv = self::ha('ha-verlauf-recorder.csv');
        $app = $this->app();
        $snaps = fn(): array => array_column($app->backups->listSnapshots(), 'name');
        $before = $snaps();
        $app->householdImport->import(['csv' => $csv, 'preset' => 'home_assistant', 'series' => self::haSeries($app)], true, self::TODAY);
        self::assertSame($before, $snaps(), 'Trockenlauf: kein Snapshot');
        self::assertSame([], $app->activity->list(['kind' => HouseholdImportService::KIND]));
        $real = $app->householdImport->import(['csv' => $csv, 'preset' => 'home_assistant', 'series' => self::haSeries($app)], false, self::TODAY);
        $new = array_values(array_diff($snaps(), $before));
        self::assertSame([$real['snapshot']], $new);
        self::assertStringStartsWith(HouseholdImportService::SNAPSHOT_PREFIX, $real['snapshot']);
        self::assertSame('import', BackupService::reasonOf($real['snapshot']));
        // der Snapshot hält den Stand davor: ohne die umgezogenen Stände
        $snap = json_decode((string)file_get_contents($app->backups->snapshotPath($real['snapshot'])), true);
        self::assertSame([], array_values(array_filter((array)($snap['data']['strom']['readings'] ?? $snap['strom']['readings'] ?? []))));
        $entries = $app->activity->list(['kind' => HouseholdImportService::KIND]);
        self::assertCount(1, $entries);
        // v3.15.0 (B-12) — je Sensor 10 Tage vom 14.11. an (Stand um 0 Uhr), bis 3.14 11 ab dem 13.11.
        self::assertSame(['updated', $real['activity_id'], $real['snapshot'], 30], [$entries[0]['action'], $entries[0]['id'], $entries[0]['ref']['snapshot'], $entries[0]['ref']['readings']]);
        self::assertSame(['2026-11-14', '2026-11-23'], [$entries[0]['params']['from'], $entries[0]['params']['to']]);
    }

    public function testMovedReadingsComeFromCsvAndTheHintsForHomeAssistantLeaveThemAlone(): void
    {
        // zehn Tage derselbe Stand, dann zählt der Zähler wieder: aus Home Assistant (ingest) wäre das eine Lücke mit
        // Hinweis (C1, C2); umgezogen (csv) nicht
        $rows = ['2026-03-01' => 100.0, '2026-03-02' => 108.0];
        for ($d = 3; $d <= 12; $d++) $rows[sprintf('2026-03-%02d', $d)] = 108.0;
        $rows['2026-03-13'] = 190.0;
        $csv = "Datum;Strom\n" . implode('', array_map(fn($d, $x) => "$d;$x\n", array_keys($rows), $rows));
        $map = ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]];
        $app = $this->app();
        $id = self::defaults($app)['strom'];
        // ein Stand aus Home Assistant am 13.03.: Die Datei ersetzt den Wert und gibt ihm ihre Herkunft. v3.15.0 (#118):
        // bis v3.14 behielt er `ingest`, entgegen der Doku („Umgezogene Stände tragen `source: "csv"`“)
        $app->readings->upsertMany('strom', $id, [['date' => '2026-03-13', 'counter' => 189.0]], 'ingest');
        $app->householdImport->import(['csv' => $csv, 'mapping' => $map, 'series' => [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => $id]]], false, self::TODAY);
        $src = array_column($app->readings->list('strom', $id), 'source', 'date');
        self::assertSame(['csv'], array_values(array_unique(array_values($src))), 'jeder umgezogene Stand, auch der ersetzte');
        self::assertCount(count($rows), $src);
        self::assertSame([], $app->standingReadings->gaps('strom', $id, '2026-03-20')['gaps']);
        $kinds = array_column($app->agenda->events(90, '2026-03-12'), 'kind');
        self::assertNotContains('reading_stale', $kinds);
        self::assertNotContains('reading_catchup', array_column($app->agenda->events(90, '2026-03-20'), 'kind'));
        // Probe: dieselben Stände aus Home Assistant brächten beides
        $app->readings->upsertMany('wasser', self::defaults($app)['wasser'], array_map(fn($d, $x) => ['date' => $d, 'counter' => $x], array_keys($rows), $rows), 'ingest');
        self::assertNotSame([], $app->standingReadings->gaps('wasser', self::defaults($app)['wasser'], '2026-03-20')['gaps']);
        self::assertContains('reading_stale', array_column($app->agenda->events(90, '2026-03-12'), 'kind'));
    }

    /**
     * v3.15.0 (#118) — Die Zusage der Referenz („Umgezogene Stände tragen `source: "csv"`“) durch den echten Umzug, DE und
     * EN: neu und ersetzt `csv`, derselbe Wert behält seine Herkunft. Ein ersetzter Stand aus Home Assistant gerät danach
     * nicht mehr in „Stehende Stände entfernen“ (vorher ein falscher Wert, die Datei bringt den stehenden).
     */
    public function testMovedReadingsCarryCsvAsTheReferenceSays(): void
    {
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $rel) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
            $start = strpos($md, '<!-- doc-claim: moved-readings-source -->');
            self::assertNotFalse($start, "$rel: doc-claim fehlt");
            $claim = (string)preg_replace('/\s+/u', ' ', substr($md, $start, (int)strpos($md, '<!-- /doc-claim -->', $start) - $start));
            self::assertStringContainsString('`source: "csv"`', $claim, $rel);
            self::assertStringContainsString('#118', $claim, $rel);
        }
        $app = $this->app();
        $id = self::defaults($app)['strom'];
        // aus Home Assistant: zählt bis 02.03., steht bis 09.03. (am 06.03. ein falscher Wert), zählt am 10.03. wieder
        $ha = ['2026-03-01' => 100.0, '2026-03-02' => 108.0];
        for ($d = 3; $d <= 9; $d++) $ha[sprintf('2026-03-%02d', $d)] = 108.0;
        $ha['2026-03-06'] = 150.0;
        $ha['2026-03-10'] = 190.0;
        $app->readings->upsertMany('strom', $id, array_map(fn($d, $x) => ['date' => $d, 'counter' => $x], array_keys($ha), $ha), 'ingest');
        // die Datei: 06.03. mit dem stehenden Wert (ersetzt), 08.03. derselbe Wert (unverändert), 11.03. neu
        $csv = "Datum;Strom\n2026-03-06;108\n2026-03-08;108\n2026-03-11;195\n";
        $res = $app->householdImport->import(['csv' => $csv, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
            'series' => [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => $id]]], false, self::TODAY);
        self::assertSame([1, 1, 1], [$res['series'][0]['imported'], $res['series'][0]['overwritten'], $res['series'][0]['unchanged']]);
        $src = array_column($app->readings->list('strom', $id), 'source', 'date');
        self::assertSame(['csv', 'ingest', 'csv'], [$src['2026-03-06'], $src['2026-03-08'], $src['2026-03-11']], 'ersetzt, unverändert, neu');
        $gaps = $app->standingReadings->gaps('strom', $id, '2026-03-20')['gaps'];
        self::assertCount(1, $gaps);
        self::assertSame(['2026-03-03', '2026-03-04', '2026-03-05', '2026-03-07', '2026-03-08', '2026-03-09'], array_column($gaps[0]['readings'], 'date'),
            'der umgezogene Stand vom 06.03. bleibt stehen');
    }

    public function testTheDryRunNeitherReadsNorFillsTheResultCache(): void
    {
        // Ergebnisse über Anfragen (B1): Der Trockenlauf rechnet mit Ständen, die nicht auf der Platte stehen. Mit warmem
        // Cache dieselbe Vorschau wie ohne; danach dieselben Monatswerte wie ohne Cache; der Cache sah weder Treffer noch
        // Rechnung noch Speichern.
        $f = self::elevenYears('2016-01-10');
        $app = $this->app();
        $ids = self::defaults($app);
        $app->store->write('temperatures.json', $f['temps']);
        foreach (['2014-06-01' => 7000.0, '2014-07-01' => 7010.0, '2014-08-01' => 7020.0, '2014-09-01' => 7050.0] as $d => $c) {
            $app->readings->create('gas', ['meter_id' => $ids['gas'], 'date' => $d, 'counter' => $c]);
        }
        $series = self::wideSeries($app);
        $plain = $app->householdImport->import(['csv' => $f['csv'], 'mapping' => self::WIDE, 'series' => $series], true, self::TODAY);
        $gas = fn(App $a) => $a->consumption->forMeter('gas', $a->meters->get('gas', $ids['gas']), null, '2025-10-01');
        $noCache = $gas($app);

        putenv('ET_CACHE');   // der Cache an (tearDown stellt die Umgebung wieder her)
        $warm = $this->app();
        $cache = new ResultCache($warm->store, dirname(__DIR__, 3), static fn(): float => microtime(true) + 10.0);
        $warm->consumption->attachResultCache($cache);
        $gas($warm);                                  // füllt
        $files = glob($this->dir . '/cache/r*.json') ?: [];
        self::assertNotSame([], $files, 'der Cache ist warm');
        $stats = $cache->stats();
        $withCache = $warm->householdImport->import(['csv' => $f['csv'], 'mapping' => self::WIDE, 'series' => self::wideSeries($warm)], true, self::TODAY);
        self::assertSame($stats, $cache->stats(), 'der Trockenlauf fragt den Cache nicht');
        self::assertSame($files, glob($this->dir . '/cache/r*.json') ?: []);
        self::assertSame(json_encode($plain), json_encode($withCache));
        // die nächste Anfrage (ein neuer Prozess): ein Treffer, dieselben Monatswerte wie ohne Cache
        $next = $this->app();
        $cache2 = new ResultCache($next->store, dirname(__DIR__, 3), static fn(): float => microtime(true) + 10.0);
        $next->consumption->attachResultCache($cache2);
        self::assertSame(json_encode($noCache), json_encode($gas($next)), 'die nächste Anfrage wie ohne Cache');
        self::assertSame([1, 0], [$cache2->stats()['hits'], $cache2->stats()['misses']]);
    }
}
