<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Services\HouseholdImportService;
use Energietracker\Services\SeriesImportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (Paket P6) — Mehrere Stände an einem Tag: Es zählt der Stand mit der spätesten Uhrzeit, nicht die letzte
 * Zeile der Datei. Bis v3.14 gewann in einer absteigend sortierten Datei (neueste Zeile zuerst) der früheste Stand des
 * Tages; der Tag bekam einen zu kleinen Stand, der Verbrauch rutschte in den Folgetag. Betroffen waren der
 * Zeitreihen-Import und der Umzug, beide verdichten über SeriesImportService::addCells.
 *
 * Je Fall dieselbe Datei auf- und absteigend; die Erwartung steht als Handrechnung im Test. Stempel ohne Uhrzeit (nur
 * das Datum) sind gleich spät: Dann gewinnt wie bisher die spätere Zeile.
 */
#[CoversClass(SeriesImportService::class)]
#[CoversClass(HouseholdImportService::class)]
#[RunClassInSeparateProcess]
final class LatestReadingOfTheDayTest extends TestCase
{
    private const TODAY = '2026-12-09';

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
        $tmp = sys_get_temp_dir() . '/et-p6-' . bin2hex(random_bytes(5));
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

    /** Ein frischer Haushalt je Aufruf, mit je einem Hauptzähler für Strom, Gas und Wasser. */
    private function app(): App
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        exec('rm -rf ' . escapeshellarg($this->dir) . '/*');
        $level = ob_get_level();
        try {
            $app = new App($this->dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
        \Energietracker\Tests\Support\DefaultMeters::seed($app->store, $app->i18n);
        $this->apps[] = $app;
        return $app;
    }

    /** Kopf und Zeilen; `$desc`: die Zeilen in umgekehrter Reihenfolge (neueste zuerst). */
    private static function file(string $head, array $rows, bool $desc): string
    {
        return $head . "\n" . implode("\n", $desc ? array_reverse($rows) : $rows) . "\n";
    }

    /** @return array<string,float> Tag → gespeicherter Stand des Hauptzählers */
    private static function stored(App $app, string $utility): array
    {
        return array_map('floatval', array_column($app->readings->list($utility), 'counter', 'date'));
    }

    // ── Zeitreihen-Import ───────────────────────────────────────────────

    public function testTheSeriesImportTakesTheLatestClockInBothOrders(): void
    {
        // Handrechnung, einzelne Stände (E46: keine dichte Reihe, fünf Werte): der Stand mit der spätesten Uhrzeit des Tags,
        // auf diesem Tag. 01.01. um 08:00 100,5 und um 23:45 101,5 → 101,5; 02.01. um 12:00 104 und um 06:30 103 → 104;
        // 03.01. um 00:00 104,6 → 104,6. (P4b rechnete hier mit dem Stand um 0 Uhr: 02.01. 101,5, 03.01. 104,6.)
        $rows = ['2025-01-01T08:00:00+01:00;100,5', '2025-01-01T23:45:00+01:00;101,5', '2025-01-02T06:30:00+01:00;103', '2025-01-02T12:00:00+01:00;104',
                 '2025-01-03T00:00:00+01:00;104,6'];
        $want = ['2025-01-01' => 101.5, '2025-01-02' => 104.0, '2025-01-03' => 104.6];
        foreach ([false, true] as $desc) {
            $app = $this->app();
            $id = (string)$app->meters->defaultId('strom');
            $map = ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1, 'value_kind' => 'counter'];
            $dry = $app->seriesImport->import('strom', $id, self::file('Zeitpunkt;Stand', $rows, $desc), $map, true, self::TODAY);
            self::assertSame([['date' => '2025-01-01', 'value' => 101.5], ['date' => '2025-01-02', 'value' => 104.0], ['date' => '2025-01-03', 'value' => 104.6]],
                $dry['preview'], $desc ? 'absteigend' : 'aufsteigend');
            $app->seriesImport->import('strom', $id, self::file('Zeitpunkt;Stand', $rows, $desc), $map, false, self::TODAY);
            self::assertSame($want, self::stored($app, 'strom'), $desc ? 'absteigend' : 'aufsteigend');
        }
    }

    public function testATimeInItsOwnColumnAndAnEndStampCountTheSame(): void
    {
        // Datum und Uhrzeit getrennt, Stempel = Ende des Intervalls, einzelne Stände (E46): 00:00 am 02.01. ist das Ende des
        // 01.01. und damit sein spätester Stand (102), später als 18:00 (101,2). Am 02.01. zählt 03.01. 00:00 (106, Ende des
        // 02.01.) vor 21:15 (105,5) und 07:00 (103,4).
        $rows = ['01.01.2025;18:00;101,2', '02.01.2025;00:00;102', '02.01.2025;07:00;103,4', '02.01.2025;21:15;105,5', '03.01.2025;00:00;106'];
        foreach ([false, true] as $desc) {
            $app = $this->app();
            $id = (string)$app->meters->defaultId('strom');
            $map = ['skip_rows' => 1, 'date_col' => 0, 'time_col' => 1, 'value_col' => 2, 'value_kind' => 'counter', 'interval_stamp' => 'end'];
            $app->seriesImport->import('strom', $id, self::file('Datum;Zeit;Stand', $rows, $desc), $map, false, self::TODAY);
            self::assertSame(['2025-01-01' => 102.0, '2025-01-02' => 106.0], self::stored($app, 'strom'), $desc ? 'absteigend' : 'aufsteigend');
        }
    }

    /**
     * v3.15.0 (E46) — Eine dichte Reihe (Werte alle 15 Minuten) liest der Zeitreihen-Import als Stand um 0 Uhr, in beiden
     * Reihenfolgen, mit Datum und Uhrzeit in einer Zelle oder getrennt und mit Beginn- oder Endstempel gleich. Handrechnung:
     * Werte ab 01.01.2025 00:00 bis 02.01.2025 23:45, je Viertelstunde +0,25 ab 1000. Stand des 01.01. = der Wert um 00:00
     * (1000); des 02.01. = der Wert um 00:00 am 02.01. (1000 + 96 × 0,25 = 1024); des 03.01. = der letzte Wert (23:45 am
     * 02.01., 1000 + 191 × 0,25 = 1047,75). Mit der Regel der einzelnen Stände wären es 01.01. 1023,75 und 02.01. 1047,75.
     */
    public function testADenseSeriesIsReadAsTheReadingAtMidnight(): void
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $rows = []; $split = [];
        $t = new \DateTimeImmutable('2025-01-01 00:00', $tz);
        for ($i = 0; $i < 192; $i++) {
            $rows[] = $t->format('d.m.Y H:i') . ';' . str_replace('.', ',', (string)(1000 + $i * 0.25));
            $split[] = $t->format('d.m.Y') . ';' . $t->format('H:i') . ';' . str_replace('.', ',', (string)(1000 + $i * 0.25));
            $t = $t->modify('+15 minutes');
        }
        $want = ['2025-01-01' => 1000.0, '2025-01-02' => 1024.0, '2025-01-03' => 1047.75];
        foreach ([false, true] as $desc) {
            foreach (['start', 'end'] as $stamp) {
                $what = ($desc ? 'absteigend' : 'aufsteigend') . ", $stamp";
                $app = $this->app();
                $id = (string)$app->meters->defaultId('strom');
                $app->seriesImport->import('strom', $id, self::file('Zeit;Stand', $rows, $desc),
                    ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1, 'value_kind' => 'counter', 'interval_stamp' => $stamp], false, self::TODAY);
                self::assertSame($want, self::stored($app, 'strom'), $what);
                $app = $this->app();
                $id = (string)$app->meters->defaultId('strom');
                $app->seriesImport->import('strom', $id, self::file('Datum;Zeit;Stand', $split, $desc),
                    ['skip_rows' => 1, 'date_col' => 0, 'time_col' => 1, 'value_col' => 2, 'value_kind' => 'counter', 'interval_stamp' => $stamp], false, self::TODAY);
                self::assertSame($want, self::stored($app, 'strom'), "$what, Uhrzeit getrennt");
            }
        }
    }

    public function testStampsWithoutAClockAreEquallyLateAndTheLaterRowWins(): void
    {
        // nur das Datum: kein Stempel ist später, die spätere Zeile gewinnt (Regel bis v3.14, unverändert)
        $app = $this->app();
        $id = (string)$app->meters->defaultId('strom');
        $map = ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1, 'value_kind' => 'counter'];
        $app->seriesImport->import('strom', $id, "Datum;Stand\n01.01.2025;100\n01.01.2025;100,7\n02.01.2025;103\n", $map);
        self::assertSame(['2025-01-01' => 100.7, '2025-01-02' => 103.0], self::stored($app, 'strom'));
    }

    public function testConsumptionPerIntervalIsTheSumInBothOrders(): void
    {
        // Verbrauch je Intervall: die Summe hängt nicht an der Reihenfolge (Gegenstück, schon bis v3.14 richtig)
        $rows = ['01.01.2025 00:00;1,5', '01.01.2025 12:00;2', '02.01.2025 00:00;0,5'];
        $out = [];
        foreach ([false, true] as $desc) {
            $app = $this->app();
            $id = (string)$app->meters->defaultId('strom');
            $map = ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1, 'value_kind' => 'consumption', 'start_counter' => 10];
            $out[] = $app->seriesImport->import('strom', $id, self::file('Zeit;kWh', $rows, $desc), $map, true)['preview'];
        }
        self::assertSame($out[0], $out[1]);
        self::assertSame([['date' => '2025-01-01', 'value' => 3.5], ['date' => '2025-01-02', 'value' => 0.5]], $out[0]);
    }

    // ── Umzug ───────────────────────────────────────────────────────────

    public function testTheMoveTakesTheLatestClockInBothOrdersAndBothForms(): void
    {
        // lang: zwei Zähler in einer Datei, Datum und Uhrzeit in einer Zelle. Handrechnung je Zähler und Tag:
        //   Strom 01.03.: 07:10 1000,5 / 22:40 1008,2 → 1008,2; 02.03.: 09:00 1011 → 1011
        //   Wasser 01.03.: 06:00 50,1 / 21:00 50,4 → 50,4
        $long = ['01.03.2026 07:10;Strom;1000,5', '01.03.2026 06:00;Wasser;50,1', '01.03.2026 21:00;Wasser;50,4',
                 '01.03.2026 22:40;Strom;1008,2', '02.03.2026 09:00;Strom;1011'];
        // breit: eine Spalte je Zähler, Uhrzeit in eigener Spalte
        $wide = ['01.03.2026;07:10;1000,5;50,1', '01.03.2026;22:40;1008,2;50,4', '02.03.2026;09:00;1011;'];
        $cases = [
            'lang'  => ["Zeit;Zähler;Stand", $long, ['form' => 'long', 'skip_rows' => 1, 'date_col' => 0, 'meter_col' => 1, 'value_col' => 2]],
            'breit' => ["Datum;Uhrzeit;Strom;Wasser", $wide, ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'time_col' => 1, 'value_cols' => [2, 3]]],
        ];
        foreach ($cases as $form => [$head, $rows, $mapping]) {
            foreach ([false, true] as $desc) {
                $app = $this->app();
                $series = [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => (string)$app->meters->defaultId('strom')],
                           ['key' => 'Wasser', 'utility' => 'wasser', 'meter_id' => (string)$app->meters->defaultId('wasser')]];
                $in = ['csv' => self::file($head, $rows, $desc), 'mapping' => $mapping, 'series' => $series];
                $dry = $app->householdImport->import($in, true, self::TODAY);
                self::assertSame([3, 0], [$dry['totals']['readings'], $dry['totals']['flagged']], "$form, " . ($desc ? 'absteigend' : 'aufsteigend'));
                $app->householdImport->import($in, false, self::TODAY);
                $what = "$form, " . ($desc ? 'absteigend' : 'aufsteigend');
                self::assertSame(['2026-03-01' => 1008.2, '2026-03-02' => 1011.0], self::stored($app, 'strom'), $what);
                self::assertSame(['2026-03-01' => 50.4], self::stored($app, 'wasser'), $what);
            }
        }
    }

    // ── Doku ────────────────────────────────────────────────────────────

    /** @return array<string, array{0:string}> */
    public static function docs(): array
    {
        return ['Umzug de' => ['docs/anleitungen/umzug.md'], 'Umzug en' => ['docs/en/anleitungen/umzug.md']];
    }

    private static function claim(string $rel, string $name): string
    {
        $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
        $start = strpos($md, "<!-- doc-claim: $name -->");
        self::assertNotFalse($start, "$rel: doc-claim $name fehlt");
        $claim = substr($md, $start, (int)strpos($md, '<!-- /doc-claim -->', $start) - $start);
        self::assertStringContainsString('v3.15.0', $claim);
        return $claim;
    }

    /**
     * Das Beispiel der Anleitung zum Umzug aus einer anderen App (zwei Uhrzeiten in der Klammer, die spätere zählt) rechnet
     * der Umzug nach, absteigend. v3.15.0 (B-12): Die Portale (Zeitreihen-Import) lesen Zählerstände als Stand um 0 Uhr, der
     * Satz dort steht unter `counter-midnight`.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('docs')]
    public function testTheGuidesSayWhatTheImportDoes(string $rel): void
    {
        $claim = self::claim($rel, 'latest-clock-per-day');
        self::assertSame(1, preg_match('/\((?:von|of) (\d{2}:\d{2}) (?:und|and) (\d{2}:\d{2})[^)]*?(\d{2}:\d{2})\)/', $claim, $x), "$rel: Beispiel in Klammern");
        [, $early, $late, $said] = $x;
        self::assertSame($late, $said, "$rel: die spätere Uhrzeit zählt");
        $app = $this->app();
        $series = [['key' => 'Strom', 'utility' => 'strom', 'meter_id' => (string)$app->meters->defaultId('strom')]];
        $csv = "Datum;Uhrzeit;Strom\n01.03.2026;$late;20\n01.03.2026;$early;10\n";   // neueste Zeile zuerst
        $app->householdImport->import(['csv' => $csv, 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'time_col' => 1, 'value_cols' => [2]],
            'series' => $series], false, self::TODAY);
        self::assertSame(['2026-03-01' => 20.0], self::stored($app, 'strom'), $rel);
    }

    /**
     * v3.15.1 (#159) — Die API-Referenz nennt beim Umzug aus Home Assistant dieselbe Regel wie die Anleitung. Von Hand: stündliche
     * Werte ab 14.04.2026 00:00 (2.500, je Stunde + 0,4) bis 16.04. 00:00, Zeit in UTC. Der Wert um 00:00 gehört zu dem Tag, der
     * dann beginnt: 14.04. 2.500, 15.04. 2.500 + 24 × 0,4 = 2.509,6, 16.04. 2.519,2 (nach der alten Regel lägen sie am 13., 14. und 15.).
     */
    public function testTheApiReferenceStatesTheMidnightRuleOfTheMove(): void
    {
        $csv = "entity_id,state,last_changed\n";
        $t = (new \DateTimeImmutable('2026-04-14 00:00', new \DateTimeZone('Europe/Berlin')))->setTimezone(new \DateTimeZone('UTC'));
        for ($i = 0; $i <= 48; $i++) $csv .= sprintf("sensor.strom,%.1f,%s\n", 2500 + $i * 0.4, $t->modify("+$i hours")->format('Y-m-d\TH:i:s.000\Z'));
        $app = $this->app();
        $series = [['key' => 'sensor.strom', 'utility' => 'strom', 'meter_id' => (string)$app->meters->defaultId('strom')]];
        $app->householdImport->import(['csv' => $csv, 'preset' => 'home_assistant', 'series' => $series], false, self::TODAY);
        self::assertSame(['2026-04-14' => 2500.0, '2026-04-15' => 2509.6, '2026-04-16' => 2519.2], self::stored($app, 'strom'));
        foreach (['docs/referenz/api.md' => ['ein Stand genau um 00:00 Ortszeit gehört zu dem Tag, der dann beginnt', 'Stand um 0 Uhr', 'ist der Stand am Ende des Vortags'],
                  'docs/en/referenz/api.md' => ['a value at exactly 00:00 local time belongs to the day that begins then', 'reading at midnight', 'reading at the end of the day before']]
                 as $rel => [$rule, $name, $old]) {
            $md = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel));
            $a = strpos($md, '### ' . (str_contains($rel, '/en/') ? 'Move from another app' : 'Umzug aus einer anderen App'));
            self::assertNotFalse($a, "$rel: Abschnitt fehlt");
            $part = substr($md, $a, (int)strpos($md, ' ### ', $a + 10) - $a);
            self::assertStringContainsString($rule, $part, $rel);
            self::assertStringContainsString($name, $part, $rel);
            self::assertStringNotContainsString($old, $part, $rel);
        }
    }

    /** @return array<string, array{0:string}> */
    public static function portalDocs(): array
    {
        return ['Portale de' => ['docs/anleitungen/daten-aus-portalen.md'], 'Portale en' => ['docs/en/anleitungen/daten-aus-portalen.md']];
    }

    /**
     * v3.15.0 (B-12, E46) — Die Portale (`counter-midnight`): Die Schwelle der dichten Reihe (24 Werte, 60 Minuten) ist die des
     * Codes; das Beispiel der einzelnen Stände „07:10 und 22:40 am 01.03.: der Stand des 01.03. ist der von 22:40“ rechnet der
     * Zeitreihen-Import nach, absteigend; dazu der Satz zum Verlauf aus Home Assistant (`ha-history-midnight`). Die dichte Reihe
     * rechnet testADenseSeriesIsReadAsTheReadingAtMidnight nach.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('portalDocs')]
    public function testThePortalGuideSaysTheReadingAtMidnight(string $rel): void
    {
        $claim = self::claim($rel, 'counter-midnight');
        $en = str_contains($rel, '/en/');
        self::assertStringContainsString(sprintf($en ? 'at least %d values, on average at most %d minutes apart' : 'mindestens %d Werte, im Mittel höchstens %d Minuten',
            SeriesImportService::DENSE_MIN_POINTS, intdiv(SeriesImportService::DENSE_MAX_GAP, 60)), preg_replace('/\s+/', ' ', $claim), "$rel: Schwelle der dichten Reihe");
        self::assertStringContainsString($en ? '**reading at midnight**' : '**Stand um 0 Uhr**', $claim);
        self::assertSame(1, preg_match('/\((\d{2}:\d{2}) (?:und|and) (\d{2}:\d{2}) (?:am|on) (\d{2})\.(\d{2})\.: [^)]*?(\d{2})\.(\d{2})\.[^)]*?(\d{2}:\d{2})\)/', $claim, $x),
            "$rel: Beispiel in Klammern");
        [, $early, $late, $d, $mo, $d2, $mo2, $said] = $x;
        self::assertSame($late, $said, "$rel: die spätere Uhrzeit zählt");
        $app = $this->app();
        $id = (string)$app->meters->defaultId('strom');
        $csv = "Datum;Uhrzeit;Stand\n$d.$mo.2026;$late;20\n$d.$mo.2026;$early;10\n";   // neueste Zeile zuerst
        $app->seriesImport->import('strom', $id, $csv, ['skip_rows' => 1, 'date_col' => 0, 'time_col' => 1, 'value_col' => 2, 'value_kind' => 'counter'],
            false, self::TODAY);
        self::assertSame(["2026-$mo2-$d2" => 20.0], self::stored($app, 'strom'), $rel);
        foreach (['docs/anleitungen/umzug.md', 'docs/en/anleitungen/umzug.md'] as $guide) {
            self::assertStringContainsString('00:00', self::claim($guide, 'ha-history-midnight'), $guide);
        }
    }

    // ── Zeitumstellung im Herbst ────────────────────────────────────────

    public function testTheDoubledAutumnHourKeepsItsOrderInADescendingFile(): void
    {
        // Viertelstunden ohne Zeitzone am 26.10.2025 (Ende der Sommerzeit, 02:00 bis 02:59 zweimal). Die Werte steigen
        // je Viertelstunde um 1, damit ein Tausch der doppelten Stunde auffällt. Auf- und absteigend dieselben Punkte.
        $tz = new \DateTimeZone('Europe/Berlin');
        $start = (new \DateTimeImmutable('2025-10-26 00:00', $tz))->getTimestamp();
        $stop = (new \DateTimeImmutable('2025-10-26 06:00', $tz))->getTimestamp();
        $rows = [];
        $v = 100;
        for ($ts = $start; $ts < $stop; $ts += 900) {
            $rows[] = [(new \DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('d.m.Y H:i'), (string)$v++];
        }
        self::assertCount(28, $rows, '7 Stunden zu je vier Viertelstunden');
        $m = ['date_col' => 0, 'time_col' => null, 'value_kind' => 'counter', 'interval_stamp' => 'start', 'unit_factor' => 1.0];
        $points = [];
        foreach (['auf' => $rows, 'ab' => array_reverse($rows)] as $k => $list) {
            $acc = SeriesImportService::emptyDays();
            foreach ($list as $cells) self::assertTrue(SeriesImportService::addCells($acc, $cells, 1, $m, $tz));
            ksort($acc['points']);
            $points[$k] = $acc['points'];
            self::assertSame(['2025-10-26' => 127.0], $acc['days'], "$k: der Stand um 05:45");
        }
        self::assertCount(28, $points['auf']);
        self::assertSame(range(100.0, 127.0), array_values($points['auf']), 'aufsteigend: jeder Wert an seiner Stelle');
        self::assertSame($points['auf'], $points['ab'], 'absteigend: dieselben Punkte, die doppelte Stunde nicht vertauscht');
    }
}
