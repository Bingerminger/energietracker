<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 — Die Monatsreihe eines Gaszählers aus Issue #38 (`tests/fixtures/heat-curve-38/`, mit Zustimmung des Melders
 * unter der Lizenz des Repos) als Prüfhaushalt von außen. Zwei Fragen, zwei Punktmengen:
 *
 *   1  Die Zahlen des Melders vom 20.11. auf seiner Auswahl (alle 35 Zeilen, Teilmonate mit ihren Tagen): Die
 *      Fit-Funktion der App (ConsumptionService::fitHeatPoints) findet sie wieder: Heizgrenze 12 °C, n = 35, Grundlast
 *      6,23 kWh/Tag, ein Jahr ausgelassen −3,7 / +3,5 / −0,4 %, in der Stichprobe höchstens ± 2,5 % je Jahr, größter
 *      Monatsfehler 34,5 % (2025-05). Das ist **nicht** die Punktmenge, auf der die App rechnet.
 *   2  v3.15.0 (E66, Lektion 114) — die Punktmenge der App: die Reihe als Haushalt (Ablesungen, Zählertausch, Wetter),
 *      gerechnet über den Weg der Prognose (ForecastService::forMeter, darin withoutDistribution und
 *      ConsumptionService::heatModel). `min_days_period` kommt aus den Einstellungen (Vorgabe 20); Monate mit
 *      `device_swap`, `pre_baseline` oder `interpolated` und Monate ohne Temperaturen für 90 % der Tage fallen heraus.
 *      Auf der Reihe, wie sie gepostet ist, sind das **33 Punkte**: Januar 2024 mit 21 Tagen zählt, September 2024 mit
 *      dem Zählertausch und November 2026 mit 18 Tagen fallen heraus. Ab `min_days_period` 22 sind es 32, die Menge
 *      ohne den Januar. Geprüft werden die Zahl der Punkte, a und c; eine Änderung an der Vorgabe oder an der
 *      Behandlung der Teilmonate wird so ein roter Test statt still anderer Koeffizienten.
 *
 * Die Zahlen vom 10.12. in #38 (n = 34) gelten für einen späteren Stand mit vollständigem November 2026, der nicht in der
 * Fixture steht (README). Die Ablesungen liegen auf dem Monatsersten: Die Verteilung nach dem Wetter ändert dann keinen
 * Monat (WeatherDistributionTest::testReadingsOnTheFirstOrDailyChangeNothing). Dass die Prognose ohne sie rechnet, prüft
 * deshalb eine Abwandlung mit einer Ablesung am 07.11.2024 (Lektion 110).
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(ForecastService::class)]
final class HeatCurveSeriesTest extends ServiceTestCase
{
    private const DIR = __DIR__ . '/../../fixtures/heat-curve-38/';
    /** Tag der letzten Ablesung (Ende der Reihe); die Prognose rechnet an diesem Tag, nie am heutigen. */
    private const TODAY = '2026-11-19';
    /** Nur der Monat des Zählertauschs ist bekannt (#38); der Tag ist gewählt, ohne Ablesung an diesem Tag. */
    private const SWAP_DAY = '2024-09-16';
    /** Monate, die die App auf dieser Reihe mit der Vorgabe auslässt: Zählertausch, 18-Tage-November. */
    private const APP_DROPS = ['2024-09', '2026-11'];

    // ── Hilfen ──────────────────────────────────────────────────────────

    /** @return list<array<string,float|string|int>> */
    private static function rows(): array
    {
        $lines = file(self::DIR . 'series.csv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $head = str_getcsv(array_shift($lines), ',', '"', '');
        $out = [];
        foreach ($lines as $l) {
            $x = array_combine($head, str_getcsv($l, ',', '"', ''));
            foreach ($x as $k => $v) if ($k !== 'ym' && $k !== 'mark') $x[$k] = (float)$v;
            $x['year'] = (int)substr((string)$x['ym'], 0, 4);
            $out[] = $x;
        }
        return $out;
    }

    /** @param list<array<string,mixed>> $rows */
    private static function fit(array $rows): array
    {
        return ConsumptionService::fitHeatPoints(array_map(fn($x) => [$x['hgt12'], $x['days'], $x['kwh'], 1.0], $rows));
    }

    /** @param list<array<string,mixed>> $rows */
    private static function annualErrPct(array $model, array $rows): float
    {
        $p = $t = 0.0;
        foreach ($rows as $x) { $p += $model['a'] * $x['hgt12'] + $model['c'] * $x['days']; $t += $x['kwh']; }
        return ($p - $t) / $t * 100;
    }

    /**
     * Die Reihe als Haushalt, wie ihn die App sieht: ein Gaszähler mit Ablesungen auf jedem Monatsersten (die erste am
     * 11.01.2024, die letzte am 19.11.2026, so haben die Teilmonate ihre 21 und 18 Tage), Zählerstand in kWh
     * (Umrechnung 1), ein Zählertausch im Monat, den die Fixture als `device_swap` markiert, Heizgrenze 12 °C. Das
     * Wetter: je Monat eine Tagesmitteltemperatur für jeden Verbrauchstag, so dass die Gradtage unter 12 °C genau
     * `hgt12` sind (die Reihe kennt nur Monatssummen).
     *
     * Abwandlungen, je eine Regel des Wegs: `baseline` (Zäsur an diesem Tag), `skip_reading` (diese Ablesung fehlt),
     * `shift_reading` [Ablesung, um so viele Tage später], `temp_gap` [erster Tag, Zahl der Tage ohne Temperatur],
     * `settings` (zusätzliche Einstellungen).
     *
     * @param array{baseline?:string,skip_reading?:string,shift_reading?:array{0:string,1:int},temp_gap?:array{0:string,1:int},settings?:array<string,mixed>} $v
     * @return array<string,mixed> der Zähler
     */
    private function household(array $v = []): array
    {
        $rows = self::rows();
        $this->store->write('settings.json', ($v['settings'] ?? []) + [
            'gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 1.0]],
            'hdd_base_temp'          => 12.0,
        ]);
        $swaps = array_values(array_filter($rows, fn($x) => $x['mark'] === 'device_swap'));
        $total = 0.0; $atSwap = null; $points = []; $temps = [];
        foreach ($rows as $i => $x) {
            $dim = (int)date('t', strtotime($x['ym'] . '-01'));
            $first = $i === 0 ? $dim - (int)$x['days'] + 1 : 1;   // der erste Monat ab Vertragsbeginn bis zum Monatsende, jeder weitere ab dem Ersten
            $date = sprintf('%s-%02d', $x['ym'], $first);
            if (($v['shift_reading'][0] ?? null) === $date) {
                // die Ablesung k Tage später: Stand mit dem Verbrauch dieser Tage (gleichmäßig im Monat)
                $k = (int)$v['shift_reading'][1];
                $points[] = [date('Y-m-d', strtotime("$date +$k day")), $total + $x['kwh'] * $k / $x['days']];
            } else {
                $points[] = [$date, $total];
            }
            if ($x['mark'] === 'device_swap') {
                // Verbrauch bis zum Tauschtag tagesanteilig, der Rest auf dem neuen Gerät
                $atSwap = round($total + $x['kwh'] * ((int)substr(self::SWAP_DAY, 8, 2) - 1) / $x['days'], 1);
            }
            $avg = $x['hgt12'] > 0 ? 12.0 - $x['hgt12'] / $x['days'] : 16.0;
            for ($d = $first; $d < $first + (int)$x['days']; $d++) {
                $temps[sprintf('%s-%02d', $x['ym'], $d)] = ['avg' => $avg, 'min' => $avg - 3.0, 'max' => $avg + 3.0];
            }
            $total += $x['kwh'];
            if ($i === count($rows) - 1) $points[] = [sprintf('%s-%02d', $x['ym'], $first + (int)$x['days']), $total];
        }
        self::assertCount(1, $swaps, 'die Fixture markiert genau einen Zählertausch');
        self::assertSame(substr(self::SWAP_DAY, 0, 7), $swaps[0]['ym']);
        if (isset($v['temp_gap'])) {
            [$from, $n] = $v['temp_gap'];
            for ($k = 0; $k < $n; $k++) unset($temps[date('Y-m-d', strtotime("$from +$k day"))]);
        }
        $this->store->write('temperatures.json', $temps);
        $meter = ['id' => 'm_gas_38', 'name' => 'Gas', 'icon' => '', 'created_at' => '2024-01-11', 'active' => true, 'notes' => '',
            'devices' => [
                ['id' => 'd1', 'serial' => null, 'installed_on' => $points[0][0], 'initial_counter' => 0.0,
                 'removed_on' => self::SWAP_DAY, 'final_counter' => $atSwap, 'reason' => 'swap'],
                ['id' => 'd2', 'serial' => null, 'installed_on' => self::SWAP_DAY, 'initial_counter' => 0.0,
                 'removed_on' => null, 'final_counter' => null, 'reason' => null],
            ]];
        if (isset($v['baseline'])) $meter['baseline_events'] = [['date' => $v['baseline'], 'label' => 'Test']];
        $this->store->write('gas/meters.json', [$meter]);
        $this->store->write('gas/contracts.json', []);
        $readings = [];
        foreach ($points as [$date, $c]) {
            if ($date === ($v['skip_reading'] ?? null)) continue;
            $readings[] = $date < self::SWAP_DAY
                ? ['date' => $date, 'counter' => round($c, 1), 'device_id' => 'd1']
                : ['date' => $date, 'counter' => round($c - $atSwap, 1), 'device_id' => 'd2'];
        }
        $this->setReadings('gas', 'm_gas_38', $readings);
        return $this->meters->list('gas')[0];
    }

    /** Das Heizmodell der Prognose (`heat_model`): derselbe Dienst wie GET /api/utility/gas/meters/{id}/forecast (ForecastController). */
    private function forecastModel(array $meter): array
    {
        $fc = (new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n))
            ->forMeter('gas', $meter, ['today' => self::TODAY]);
        self::assertIsArray($fc['heat_model'] ?? null, 'die Prognose hat ein Heizmodell');
        return $fc['heat_model'];
    }

    /** Die Monatszeilen, aus denen die Prognose lernt (ohne die Verteilung nach dem Wetter, am Tag der Prognose). */
    private function forecastRows(array $meter): array
    {
        $rows = $this->consumption->atDate(self::TODAY, fn() => $this->consumption->withoutDistribution(
            fn() => $this->consumption->forMeter('gas', $meter)));
        return array_column($rows, null, 'ym');
    }

    /**
     * Die erwartete Punktmenge ausdrücklich: die Zeilen der Fixture ohne die genannten Monate, mit derselben Fit-Funktion,
     * gerundet wie `heat_model`. `n` zählt die Punkte nach dem Robustheitsschritt, `dropped` die dort verworfenen.
     * `$kwh` ersetzt die Menge einzelner Monate (Abwandlung mit verschobener Ablesung).
     *
     * @param list<string> $yms
     * @param array<string,float> $kwh
     * @return array{a:float,c:float,n:int,dropped:int}
     */
    private static function fitWithout(array $yms, array $kwh = []): array
    {
        $rows = array_map(fn($x) => isset($kwh[$x['ym']]) ? ['kwh' => $kwh[$x['ym']]] + $x : $x, self::rows());
        $fit = self::fit(array_values(array_filter($rows, fn($x) => !in_array($x['ym'], $yms, true))));
        return ['a' => round($fit['a'], 6), 'c' => round($fit['c'], 6), 'n' => $fit['n'], 'dropped' => count($fit['dropped'])];
    }

    // ── 1  Die Fixture und die Zahlen des Melders vom 20.11. ─────────────

    public function testTheFixtureIsTheSeriesAsPosted(): void
    {
        $rows = self::rows();
        self::assertCount(35, $rows);
        self::assertSame(['2024-01', '2026-11'], [$rows[0]['ym'], $rows[34]['ym']]);
        self::assertSame([21.0, 18.0], [$rows[0]['days'], $rows[34]['days']], 'die beiden Teilmonate bleiben mit ihren Tagen');
        self::assertSame(33, count(array_filter($rows, fn($x) => (int)$x['days'] === (int)date('t', strtotime($x['ym'] . '-01')))));
        // v3.15.0 (E66) — die Teilmonate ausdrücklich markiert, in der Datenzeile und im README; dazu der Zählertausch
        $partial = array_values(array_map(fn($x) => $x['ym'], array_filter($rows, fn($x) => $x['mark'] === 'partial')));
        $short = array_values(array_map(fn($x) => $x['ym'], array_filter($rows,
            fn($x) => (int)$x['days'] < (int)date('t', strtotime($x['ym'] . '-01')))));
        self::assertSame(['2024-01', '2026-11'], $partial, 'markiert sind genau die Monate mit weniger Tagen als der Kalendermonat');
        self::assertSame($short, $partial);
        self::assertSame(['2024-09'], array_values(array_map(fn($x) => $x['ym'], array_filter($rows, fn($x) => $x['mark'] === 'device_swap'))));
        $marks = array_values(array_unique(array_column($rows, 'mark')));
        sort($marks);
        self::assertSame(['', 'device_swap', 'partial'], $marks, 'nur diese Marken');
        $readme = (string)file_get_contents(self::DIR . 'README.md');
        self::assertStringContainsString('southern Germany, ~470 m', $readme);
        self::assertStringContainsString('`WegoW`', $readme);
        self::assertStringContainsString('| 2024-01 | `partial` | 21 of 31 days', $readme);
        self::assertStringContainsString('| 2026-11 | `partial` | 18 of 30 days', $readme);
        self::assertStringContainsString('| 2024-09 | `device_swap` |', $readme);
    }

    public function testTheAppFindsTheFiguresOfTheReporter(): void
    {
        $rows = self::rows();
        $all = self::fit($rows);
        // seine Auswahl vom 20.11.: alle 35 Zeilen; die App rechnet auf weniger (testTheForecastFitsOnThePointSetOfTheApp)
        self::assertSame(35, $all['n'], 'alle Zeilen, wie gepostet');
        self::assertSame([], $all['dropped'], 'kein Monat fällt als Ausreißer heraus');
        self::assertEqualsWithDelta(6.23, $all['c'], 0.005, 'Grundlast des Melders');
        $expect = [2024 => -3.7, 2025 => 3.5, 2026 => -0.4];
        foreach ($expect as $y => $pct) {
            $train = array_values(array_filter($rows, fn($x) => $x['year'] !== $y));
            $test = array_values(array_filter($rows, fn($x) => $x['year'] === $y));
            self::assertEqualsWithDelta($pct, self::annualErrPct(self::fit($train), $test), 0.05, "$y ausgelassen");
            self::assertLessThanOrEqual(2.5, round(abs(self::annualErrPct($all, $test)), 1), "$y in der Stichprobe (gerundet wie im Issue)");
        }
        $worst = null; $max = 0.0;
        foreach ($rows as $x) {
            $e = abs($all['a'] * $x['hgt12'] + $all['c'] * $x['days'] - $x['kwh']) / $x['kwh'] * 100;
            if ($e > $max) { $max = $e; $worst = $x['ym']; }
        }
        self::assertSame('2025-05', $worst);
        self::assertEqualsWithDelta(34.5, $max, 0.05);
    }

    // ── 2  Die Punktmenge der App (E66) ──────────────────────────────────

    /** Der Haushalt hat die Monate der Reihe: dieselben Tage, Mengen und Gradtage, Temperaturen für jeden Tag. */
    public function testTheHouseholdHasTheMonthsOfTheSeries(): void
    {
        $got = $this->forecastRows($this->household());
        $rows = self::rows();
        self::assertSame(array_column($rows, 'ym'), array_keys($got));
        foreach ($rows as $x) {
            $m = $got[$x['ym']];
            self::assertSame((int)$x['days'], (int)$m['days'], "{$x['ym']} Tage");
            self::assertEqualsWithDelta($x['kwh'], (float)$m['kwh'], 0.001, "{$x['ym']} kWh");
            self::assertEqualsWithDelta($x['hgt12'], (float)$m['hdd'], 0.001, "{$x['ym']} Gradtage unter 12 °C");
            self::assertSame((int)$x['days'], (int)$m['temp_days'], "{$x['ym']} Temperatur für jeden Tag");
            self::assertSame($x['mark'] === 'device_swap', (bool)$m['device_swap'], "{$x['ym']} Zählertausch");
            self::assertFalse((bool)($m['pre_baseline'] ?? false), "{$x['ym']} keine Zäsur");
            self::assertFalse((bool)($m['interpolated'] ?? false), "{$x['ym']} gemessen, nicht verteilt");
        }
    }

    /**
     * Die Prognose rechnet auf 33 Punkten: Januar 2024 (21 Tage) zählt mit der Vorgabe 20, September 2024 (Tausch) und
     * November 2026 (18 Tage) fallen heraus. a und c sind die der ausdrücklich genannten Menge.
     */
    public function testTheForecastFitsOnThePointSetOfTheApp(): void
    {
        self::assertSame(20, SettingsService::defaultFor('min_days_period'), 'Vorgabe der Einstellung');
        $meter = $this->household();
        self::assertSame(20, $this->settings->get('min_days_period'), 'der Haushalt rechnet mit der Vorgabe');
        $model = $this->forecastModel($meter);
        self::assertSame('months', $model['basis']);
        self::assertSame(33, $model['n'], 'Punktmenge der App: 35 Zeilen ohne Zählertausch und ohne den 18-Tage-November');
        self::assertSame(7.44758, $model['a']);
        self::assertSame(6.415832, $model['c']);
        self::assertSame(['a' => $model['a'], 'c' => $model['c'], 'n' => $model['n'], 'dropped' => 0], self::fitWithout(self::APP_DROPS),
            'dieselbe Menge, ausdrücklich genannt; kein Monat fällt als Ausreißer heraus');
        self::assertStringContainsString(self::readmeRow('`min_days_period` 20 (default) or 21', $model, self::APP_DROPS),
            (string)file_get_contents(self::DIR . 'README.md'), 'README nennt die Punktmenge, wie die App sie rechnet');
    }

    /** @return array<string,array{0:int,1:list<string>,2:float,3:float,4:string}> */
    public static function partialMonthBoundary(): array
    {
        return [
            '21: Januar zählt noch' => [21, [], 7.44758, 6.415832, '`min_days_period` 20 (default) or 21'],
            '22: ohne Januar'       => [22, ['2024-01'], 7.397301, 6.498044, '`min_days_period` 22'],
        ];
    }

    /** Die Zeile der Tabelle „The point set of the app“ im README, aus den Zahlen der App. */
    private static function readmeRow(string $label, array $model, array $left): string
    {
        sort($left);
        return sprintf('| %s | **%d** | %s | %.6f | %.6f |', $label, $model['n'], implode(', ', $left), $model['a'], $model['c']);
    }

    /**
     * Zahlgrenze der Teilmonate (Lektion 120): Mit 21 zählt der Januar noch (33 Punkte), ab 22 nicht mehr. Ohne ihn sind
     * es 32 Punkte, die Menge, zu der die Tabelle vom 09.12. in #38 passt.
     *
     * @param list<string> $alsoDropped
     */
    #[DataProvider('partialMonthBoundary')]
    public function testThePartialMonthFollowsTheSetting(int $minDays, array $alsoDropped, float $a, float $c, string $label): void
    {
        $model = $this->forecastModel($this->household(['settings' => ['min_days_period' => $minDays]]));
        self::assertSame($minDays, $this->settings->get('min_days_period'));
        self::assertSame(33 - count($alsoDropped), $model['n']);
        self::assertSame([$a, $c], [$model['a'], $model['c']]);
        self::assertSame(['a' => $a, 'c' => $c, 'n' => $model['n'], 'dropped' => 0], self::fitWithout([...self::APP_DROPS, ...$alsoDropped]));
        self::assertStringContainsString(self::readmeRow($label, $model, [...self::APP_DROPS, ...$alsoDropped]),
            (string)file_get_contents(self::DIR . 'README.md'), 'README nennt die Punktmenge, wie die App sie rechnet');
    }

    /** @return array<string,array{0:array<string,mixed>,1:list<string>,2:string}> */
    public static function rulesOfThePath(): array
    {
        return [
            // Zäsur am 01.01.2025: das Jahr 2024 beschreibt ein anderes Gebäude (der Tauschmonat fällt ohnehin heraus)
            'pre_baseline'  => [['baseline' => '2025-01-01'],
                ['2024-01', '2024-02', '2024-03', '2024-04', '2024-05', '2024-06', '2024-07', '2024-08', '2024-10', '2024-11', '2024-12'],
                'pre_baseline'],
            // die Ablesung vom 01.07.2025 fehlt: Juni und Juli stammen aus einem Abstand von 61 Tagen
            'interpolated'  => [['skip_reading' => '2025-07-01'], ['2025-06', '2025-07'], 'interpolated'],
            // vier Tage ohne Temperatur im Februar 2025: 24 von 28 Tagen, unter 90 %
            'Temperaturen'  => [['temp_gap' => ['2025-02-01', 4]], ['2025-02'], 'temp_days'],
        ];
    }

    /**
     * Jede Regel der Auswahl wirkt auf dieser Reihe: Die Fixture selbst hat keine Zäsur, keinen verteilten Monat und
     * Temperaturen für jeden Tag; je eine Abwandlung des Haushalts zeigt, dass der Weg der Prognose ihre Monate auslässt.
     *
     * @param array<string,mixed> $variant
     * @param list<string> $alsoDropped
     */
    #[DataProvider('rulesOfThePath')]
    public function testEachRuleOfThePathDropsItsMonths(array $variant, array $alsoDropped, string $field): void
    {
        $meter = $this->household($variant);
        $rows = $this->forecastRows($meter);
        foreach ($alsoDropped as $ym) {
            if ($field === 'temp_days') {
                self::assertLessThan((int)floor($rows[$ym]['days'] * 0.9), (int)$rows[$ym]['temp_days'], "$ym ohne Temperaturen");
            } else {
                self::assertTrue((bool)$rows[$ym][$field], "$ym $field");
            }
        }
        $model = $this->forecastModel($meter);
        $expect = self::fitWithout([...self::APP_DROPS, ...$alsoDropped]);
        self::assertSame(0, $expect['dropped'], 'der Robustheitsschritt verwirft hier keinen Monat, n zählt die Monate');
        self::assertSame(33 - count($alsoDropped), $model['n']);
        self::assertSame([$expect['a'], $expect['c'], $expect['n']], [$model['a'], $model['c'], $model['n']]);
    }

    /**
     * Ohne Verteilung nach dem Wetter (withoutDistribution): Mit den Ablesungen auf dem Monatsersten ändert die Verteilung
     * keinen Monat. Hier liegt eine Ablesung sechs Tage später (07.11.2024): Der Abstand 01.10. bis 06.11. (37 Tage)
     * fällt in zwei Monate. Die Prognose teilt ihn nach Tagen, die Ansicht nach dem Wetter; die Prognose lernt aus den
     * Monaten nach Tagen (Zirkelschluss, Lektion 85).
     */
    public function testTheForecastLearnsFromTheMonthsByDays(): void
    {
        $meter = $this->household(['shift_reading' => ['2024-11-01', 6]]);
        $csv = array_column(self::rows(), null, 'ym');
        $span = $csv['2024-10']['kwh'] + $csv['2024-11']['kwh'] * 6 / 30;
        $byDays = ['2024-10' => round($span * 31 / 37, 1), '2024-11' => round($span * 6 / 37 + $csv['2024-11']['kwh'] * 24 / 30, 1)];
        $rows = $this->forecastRows($meter);
        $shown = array_column($this->consumption->atDate(self::TODAY, fn() => $this->consumption->forMeter('gas', $meter)), null, 'ym');
        foreach ($byDays as $ym => $kwh) {
            self::assertFalse((bool)$rows[$ym]['interpolated'], "$ym gemessen, nicht verteilt");
            self::assertEqualsWithDelta($kwh, (float)$rows[$ym]['kwh'], 0.001, "$ym nach Tagen");
            // sonst unterschiede die Abwandlung die Wege nicht
            self::assertGreaterThan(50.0, abs((float)$shown[$ym]['kwh'] - $kwh), "$ym in der Ansicht nach dem Wetter");
        }
        $model = $this->forecastModel($meter);
        $expect = self::fitWithout(self::APP_DROPS, $byDays);
        self::assertSame([$expect['a'], $expect['c'], $expect['n']], [$model['a'], $model['c'], $model['n']]);
        self::assertStringContainsString('moves the reading of 2024-11-01 to 2024-11-07', (string)file_get_contents(self::DIR . 'README.md'));
    }
}
