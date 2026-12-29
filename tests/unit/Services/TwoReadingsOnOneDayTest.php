<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#152) — Zwei Stände am selben Tag: Kein Verbrauch geht verloren. Es gilt der zuletzt angelegte; ein Stand „nur für
 * die Abrechnung“ gilt für Kosten, Saldo, Abrechnungsjahr und „Rechnung prüfen“, der eigene daneben für die Monatswerte.
 *
 * Erfundener Stromzähler zu 25 ct: 10.04.2025 3.000 · 10.05. 3.270 und 3.282 · 10.06. 3.550. Handrechnung (kWh): zusammen
 * 3.550 − 3.000 = 550, also 137,50 €. Mit 3.282 am 10.05.: 282 in 30 Tagen (9,4 am Tag), dann 268 in 31 Tagen; April 21 × 9,4 =
 * 197,4, Mai 9 × 9,4 + 22 × 268 / 31 = 274,8, Juni 9 × 268 / 31 = 77,8. Mit 3.270: 270 und 280; April 189,0, Mai 279,7, Juni 81,3.
 * Bis v3.15.0 endete der erste Abstand mit dem einen und begann der zweite mit dem anderen Stand: 538 kWh.
 */
#[CoversClass(ConsumptionService::class)]
final class TwoReadingsOnOneDayTest extends ServiceTestCase
{
    private const WITH_3282 = ['2025-04' => 197.4, '2025-05' => 274.8, '2025-06' => 77.8];
    private const WITH_3270 = ['2025-04' => 189.0, '2025-05' => 279.7, '2025-06' => 81.3];

    private string $id = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->id = $this->setMeterDevices('strom', [self::device('d_a', '2024-01-01', 0.0)]);
        $this->contracts->create('strom', ['meter_id' => $this->id, 'provider' => 'Stadtwerk Musterstadt', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 25.0]]]);
    }

    /** @return array<string,mixed> */
    private static function device(string $id, string $on, float $initial, ?string $removed = null, ?float $final = null): array
    {
        return ['id' => $id, 'serial' => null, 'installed_on' => $on, 'initial_counter' => $initial, 'removed_on' => $removed,
                'final_counter' => $final, 'reason' => null];
    }

    /** @param list<array<string,mixed>> $stands je `date`, `counter` und Merker, in der Reihenfolge des Anlegens */
    private function readingsAre(array $stands): void
    {
        $this->store->write('strom/readings.json', []);
        foreach ($stands as $s) $this->readings->create('strom', $s + ['meter_id' => $this->id]);
    }

    /** @param list<array<string,mixed>> $onTheDay die Stände am 10.05. */
    private function household(array $onTheDay): void
    {
        $this->readingsAre([['date' => '2025-04-10', 'counter' => 3000], ...array_map(fn($s) => $s + ['date' => '2025-05-10'], $onTheDay),
            ['date' => '2025-06-10', 'counter' => 3550]]);
    }

    private function meter(): array
    {
        return (array)$this->meters->get('strom', $this->id);
    }

    /** @return array<string,array<string,mixed>> */
    private function rows(): array
    {
        return array_column($this->consumption->forMeter('strom', $this->meter()), null, 'ym');
    }

    /** @return array<string,float> */
    private function months(string $key = 'kwh'): array
    {
        return array_map(fn($r) => round((float)($r[$key] ?? $r['kwh']), 1), $this->rows());
    }

    /** @return array{0:list<float>,1:float,2:float} Mengen der Abschnitte, Summe, Arbeitspreis von „Rechnung prüfen“ 10.04. bis 09.06. */
    private function bill(): array
    {
        $b = $this->consumption->billBreakdown('strom', $this->meter(), '2025-04-10', '2025-06-10');
        return [array_map(fn($r) => (float)$r['kwh'], $b['rows']), (float)$b['totals']['kwh'], (float)$b['totals']['energy_cost']];
    }

    /** @return array{0:float,1:float} Menge und Kosten des Abrechnungsjahrs 2025 */
    private function year(): array
    {
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $periods = (new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills))
            ->forTarget('strom', $this->meter(), false, '2025-12-31')['periods'];
        $p = array_values(array_filter($periods, fn($p) => str_starts_with((string)$p['until'], '2025-12')))[0];
        return [round((float)$p['kwh'], 1), round((float)$p['cost'], 2)];
    }

    private function cost(): float
    {
        return round(array_sum(array_column($this->rows(), 'kwh_cost')), 2);
    }

    /** @return iterable<string, array{0: list<int>, 1: array<string,float>, 2: list<float>}> */
    public static function orders(): iterable
    {
        yield 'der höhere zuletzt' => [[3270, 3282], self::WITH_3282, [282.0, 268.0]];
        yield 'der niedrigere zuletzt' => [[3282, 3270], self::WITH_3270, [270.0, 280.0]];
        yield 'drei Stände' => [[3270, 3275, 3282], self::WITH_3282, [282.0, 268.0]];
    }

    /**
     * @param list<int> $counters
     * @param array<string,float> $months
     * @param list<float> $rows
     */
    #[DataProvider('orders')]
    public function testTheReadingCreatedLastCountsAndNothingIsLost(array $counters, array $months, array $rows): void
    {
        $this->household(array_map(fn($c) => ['counter' => $c], $counters));
        self::assertSame($months, $this->months());
        self::assertSame([$rows, 550.0, 137.5], $this->bill());
        self::assertSame([550.0, 137.5], $this->year());
        self::assertSame(137.5, $this->cost());
        self::assertArrayNotHasKey('billed_kwh', $this->rows()['2025-05'], 'eine Menge, keine zweite daneben');
        self::assertSame([], $this->consumption->readingWarnings('strom', $this->meter()), 'keiner ist ein Ausreißer');
    }

    /** Der eigene Stand 3.270 für die Monatswerte, der der Rechnung 3.282 für die Abrechnung; die Reihenfolge entscheidet nichts. */
    public function testAReadingForBillingOnlyNextToTheOwnOne(): void
    {
        $own = ['counter' => 3270];
        $bill = ['counter' => 3282, 'is_billing_only' => true];
        foreach (['eigener zuerst' => [$own, $bill], 'Rechnung zuerst' => [$bill, $own]] as $label => $stands) {
            $this->household($stands);
            self::assertSame(self::WITH_3270, $this->months(), "$label: Monatswerte nach dem eigenen Stand");
            self::assertSame(self::WITH_3282, $this->months('billed_kwh'), "$label: abgerechnete Menge nach der Rechnung");
            self::assertSame([[282.0, 268.0], 550.0, 137.5], $this->bill(), "$label: Rechnung prüfen");
            self::assertSame([550.0, 137.5], $this->year(), "$label: Abrechnungsjahr");
            self::assertSame(137.5, $this->cost(), "$label: Kosten der Monate");
            self::assertNotContains(true, array_column($this->rows(), 'bridged'), "$label: beide Abstände sind gemessen, nichts ist überbrückt");
        }
    }

    /** Steht nur der Stand „nur für die Abrechnung“ da, überbrücken ihn die Monatswerte wie bisher: 550 in 61 Tagen. */
    public function testAReadingForBillingOnlyAloneIsBridgedAsBefore(): void
    {
        $this->household([['counter' => 3282, 'is_billing_only' => true]]);
        self::assertSame(['2025-04' => 189.3, '2025-05' => 279.5, '2025-06' => 81.1], $this->months());
        self::assertSame(self::WITH_3282, $this->months('billed_kwh'));
        self::assertTrue($this->rows()['2025-05']['bridged']);
    }

    /** Ein Tippfehler am selben Tag (327 statt 3.270) bleibt ein Ausreißer mit Warnung, auch zuletzt angelegt; der richtige Stand gilt. */
    public function testATypoOnTheSameDayStaysAnOutlier(): void
    {
        foreach ([327 => 'dip', 32700 => 'spike'] as $typo => $kind) {
            $this->household([['counter' => 3270], ['counter' => $typo]]);
            self::assertSame(self::WITH_3270, $this->months(), (string)$typo);
            self::assertSame([['outlier', $kind, (float)$typo]], array_map(fn($w) => [$w['type'], $w['kind'], $w['counter']],
                $this->consumption->readingWarnings('strom', $this->meter())));
        }
    }

    /** Ohne Preis im Vertrag trägt der Preis je Ablesung; er bleibt, auch wenn ihn nur der frühere Stand des Tages nennt. */
    public function testThePriceOfTheEarlierReadingStays(): void
    {
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => $this->id, 'provider' => 'Stadtwerk Musterstadt', 'start' => '2024-01-01']);
        $this->readingsAre([['date' => '2025-04-10', 'counter' => 3000, 'price_cents' => 20], ['date' => '2025-05-10', 'counter' => 3270, 'price_cents' => 40],
            ['date' => '2025-05-10', 'counter' => 3282], ['date' => '2025-06-10', 'counter' => 3550]]);
        // 282 × 0,20 + 268 × 0,40 = 56,40 + 107,20
        self::assertEqualsWithDelta(163.6, $this->cost(), 0.02);
        self::assertSame(163.6, $this->bill()[2]);
    }

    /**
     * Tauschtag 10.05.: Endstand 3.290, das neue Gerät beginnt bei 5; am 10.06. steht es bei 261. Hand: 290 + 256 = 546.
     * Ob am Tauschtag kein Stand steht, einer oder beide, genau oder nicht (alt 3.284 am Morgen, neu 5,6 am Abend), und in
     * welcher Reihenfolge sie eingetragen sind: immer 546. Bis v3.15.0 fehlten bei beiden 6,6, umgekehrt eingetragen zählten sie doppelt.
     */
    public function testOnTheDayOfASwapNothingIsLostOrCountedTwice(): void
    {
        $this->setMeterDevices('strom', [self::device('d_a', '2024-01-01', 0.0, '2025-05-10', 3290.0), self::device('d_b', '2025-05-10', 5.0)]);
        foreach (['keiner' => [], 'nur alt' => [3284], 'nur neu' => [5.6], 'beide genau' => [3290, 5], 'beide' => [3284, 5.6], 'umgekehrt' => [5.6, 3284]] as $label => $day) {
            $this->readingsAre([['date' => '2025-04-10', 'counter' => 3000], ...array_map(fn($c) => ['date' => '2025-05-10', 'counter' => $c], $day),
                ['date' => '2025-06-10', 'counter' => 261]]);
            self::assertEqualsWithDelta(546.0, array_sum($this->months()), 0.15, "$label: Monate");
            self::assertEqualsWithDelta([546.0, 136.5], array_slice($this->bill(), 1), 0.02, "$label: Rechnung prüfen");
        }
    }

    /**
     * Gas mit Heizmodell (Monatswerte nach dem Wetter) und zwei vollen Wintern: Mit einem Stand der Rechnung neben dem eigenen
     * am 15.01.2025 sind die Monatswerte dieselben wie ohne ihn, und „Rechnung prüfen“ rechnet, als stünde nur er da.
     */
    public function testTheTwoViewsAreThoseOfTheHouseholdsWithOneReading(): void
    {
        [$own, $only, $both] = $this->gasHouseholds();
        $keep = array_flip(['ym', 'kwh', 'm3', 'measured_share', 'interpolated', 'distributed_by', 'bridged', 'regression_point', 'expected_heat', 'heat_adjusted']);
        $analysis = fn(array $view): array => array_map(fn($m) => array_intersect_key($m, $keep), $view['months']);
        self::assertContains('heat', array_column($own['months'], 'distributed_by'), 'Probe: die Verteilung nach dem Wetter greift');
        self::assertSame($analysis($own), $analysis($both), 'Monatswerte wie ohne den Stand der Rechnung');
        self::assertSame($only['check'], $both['check'], '„Rechnung prüfen“ wie nur mit ihm');
    }

    /**
     * Derselbe Gashaushalt: Kosten und abgerechnete Menge jedes Monats sind die des Haushalts, in dem nur der Stand der Rechnung
     * steht, gleich ob der Vertrag die Menge nach Gradtagzahlen oder nach Tagen teilt.
     */
    #[DataProvider('splits')]
    public function testTheBilledQuantityOfTheMonthsFollowsTheBillAlsoWithTheWeather(string $split): void
    {
        [$own, $only, $both] = $this->gasHouseholds($split);
        $billed = fn(array $view): array => array_column(array_map(fn($m) => [$m['ym'], (float)($m['billed_kwh'] ?? $m['kwh'])], $view['months']), 1, 0);
        self::assertEqualsWithDelta($billed($only), $billed($both), 0.051);
        self::assertGreaterThan(20.0, abs($billed($own)['2024-12'] - $billed($both)['2024-12']), 'Probe: der Stand der Rechnung ändert den Dezember');
        self::assertSame(array_column($only['months'], 'kwh_cost', 'ym'), array_column($both['months'], 'kwh_cost', 'ym'));
    }

    /** @return iterable<string, array{0: string}> */
    public static function splits(): iterable
    {
        yield 'nach Gradtagzahlen' => ['degree_days'];
        yield 'nach Tagen' => ['days'];
    }

    /**
     * Gas, abgelesen am 15. jedes Monats von Januar 2023 bis Juni 2025, dazu am 15.01.2025 der Stand der Rechnung, 9 m³ höher.
     *
     * @return list<array{months:list<array<string,mixed>>, check:array<string,mixed>}> nur eigene Stände, am 15.01. nur der der Rechnung, beide
     */
    private function gasHouseholds(string $split = 'degree_days'): array
    {
        $temp = [1 => 0.0, 1.0, 5.0, 9.0, 14.0, 17.0, 19.0, 18.0, 14.0, 9.0, 4.0, 1.0];
        $this->store->write('settings.json', ['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'hdd_base_temp' => 15.0, 'active_utilities' => ['gas']]);
        $id = $this->setMeterDevices('gas', [self::device('g', '2022-01-01', 0.0)]);
        $this->contracts->create('gas', ['meter_id' => $id, 'provider' => 'Stadtwerk Musterstadt', 'start' => '2022-01-01',
            'quantity_split' => $split, 'working_prices' => [['from' => '2022-01-01', 'ct_per_kwh' => 11.0]]]);
        $temps = []; $rows = []; $c = 500.0;
        for ($t = strtotime('2023-01-15 12:00'); ($d = date('Y-m-d', $t)) <= '2025-06-15'; $t += 86400) {
            // ungleichmäßige Tage (±2 Grad im Wechsel von fünf Tagen), damit „nach Tagen“ und „nach dem Wetter“ verschieden sind; jeder
            // Monat braucht bis zu 15 % mehr oder weniger als die Gerade des Heizmodells, damit es zählt, aus welchen Abständen es lernt
            $avg = $temp[(int)date('n', $t)] + (int)date('z', $t) % 5 - 2;
            $temps[$d] = ['avg' => $avg, 'min' => $avg - 3, 'max' => $avg + 3];
            if (substr($d, 8) === '15') $rows[] = ['date' => $d, 'counter' => round($c, 3), 'device_id' => 'g'];
            $c += (0.8 + 0.35 * max(0.0, 15.0 - $avg)) * (1 + ((int)date('n', $t) * 7 % 3 - 1) * 0.15);
        }
        $this->store->write('temperatures.json', $temps);
        $at = array_search('2025-01-15', array_column($rows, 'date'), true);
        $bill = ['counter' => $rows[$at]['counter'] + 9.0, 'is_billing_only' => true] + $rows[$at];
        $view = function (array $rows) use ($id): array {
            $this->setReadings('gas', $id, $rows);
            $meter = (array)$this->meters->get('gas', $id);
            return ['months' => $this->consumption->forMeter('gas', $meter), 'check' => $this->consumption->billBreakdown('gas', $meter, '2024-07-01', '2025-06-01')];
        };
        $only = $rows;
        $only[$at] = array_diff_key($bill, ['is_billing_only' => true]);
        return [$view($rows), $view($only), $view([...array_slice($rows, 0, $at + 1), $bill, ...array_slice($rows, $at + 1)])];
    }
}
