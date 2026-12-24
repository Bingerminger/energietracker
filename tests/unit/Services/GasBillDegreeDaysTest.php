<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingSplit;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\DegreeDayTable;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1045) — „Rechnung prüfen“, Monatszeilen und Mengen im Teil eines Ableseabstands teilen Heizgas nach
 * modifizierten Gradtagzahlen (DVGW G 685), nicht mehr gleichmäßig nach Tagen.
 *
 * Erfundener Haushalt mit Jahresablesung (Vorklärung P3 §4.2, Fall A aus §4.1): Gas 10 kWh/m³, Ablesungen 01.07.2022 =
 * 10.000 m³ und 01.07.2023 = 11.500 m³ (1.500 m³ = 15.000 kWh), Arbeitspreis 10,0 ct bis 31.12.2022, 12,0 ct ab
 * 01.01.2023. Temperaturen aus der veröffentlichten Tabelle (Support\DegreeDayTable): Σ Gt,m Juli bis Dezember 1.885,6,
 * Januar bis Juni 2.634,2, zusammen 4.519,8. Von Hand:
 *   01.07.–31.12.2022: 15.000 × 1.885,6 / 4.519,8 = 6.257,8 kWh (625,78 m³) × 10 ct = 625,78 €
 *   01.01.–30.06.2023: 15.000 × 2.634,2 / 4.519,8 = 8.742,2 kWh (874,22 m³) × 12 ct = 1.049,06 €
 *   Stand am 01.01.2023: 10.000 + 625,78 = 10.625,8 m³ (berechnet)
 * Nach Tagen waren es 7.561,6 und 7.438,4 kWh, zusammen 1.648,77 € statt 1.674,84 € (§4.1 ungerundet: 26,08 € bei 2 ct).
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(BillingSplit::class)]
final class GasBillDegreeDaysTest extends ServiceTestCase
{
    use ReportFixture;

    private string $meterId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $this->store->write('temperatures.json', DegreeDayTable::temperatures('2022-07-01', '2023-07-01'));
        $this->meterId = $this->setMeterDevices('gas', [['id' => 'd_g', 'serial' => null, 'installed_on' => '2022-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('gas', $this->meterId, [
            ['date' => '2022-07-01', 'counter' => 10000.0, 'device_id' => 'd_g'],
            ['date' => '2023-07-01', 'counter' => 11500.0, 'device_id' => 'd_g'],
        ]);
    }

    /** @param array<string,mixed> $extra */
    private function contract(array $extra = []): string
    {
        return (string)$this->contracts->create('gas', ['meter_id' => $this->meterId, 'provider' => 'Gas Musterstadt', 'start' => '2022-07-01',
            'working_prices' => [['from' => '2022-07-01', 'ct_per_kwh' => 10.0], ['from' => '2023-01-01', 'ct_per_kwh' => 12.0]],
            'base_prices' => [['from' => '2022-07-01', 'eur_per_month' => 10.0]]] + $extra)['id'];
    }

    /** @return array<string,mixed> */
    private function check(string $from = '2022-07-01', string $to = '2023-07-01'): array
    {
        return $this->consumption->billBreakdown('gas', $this->meters->get('gas', $this->meterId), $from, $to);
    }

    public function testTheRowsAtThePriceChangeFollowTheHandCalculation(): void
    {
        $this->contract();
        $b = $this->check();
        $rows = $b['rows'];
        self::assertSame(['2022-07-01', '2023-01-01'], array_column($rows, 'from'));
        self::assertSame(6257.8, $rows[0]['kwh']);
        self::assertSame(8742.2, $rows[1]['kwh']);
        self::assertSame(625.8, $rows[0]['m3']);
        self::assertSame(874.2, $rows[1]['m3']);
        self::assertSame(10625.8, $rows[1]['counter_from'], 'Stand am Preiswechsel nach Gradtagzahlen, von Hand 10.000 + 625,78');
        self::assertSame('interpolated', $rows[1]['counter_from_kind']);
        self::assertSame('degree_days', $rows[0]['split']);
        self::assertSame('degree_days', $rows[1]['split']);
        self::assertArrayNotHasKey('split_reason', $rows[1]);
        self::assertSame(625.78, $rows[0]['energy_cost']);
        self::assertSame(1049.06, $rows[1]['energy_cost']);
        // die Summe über den ganzen Ableseabstand bleibt, wie sie war
        self::assertSame(15000.0, $b['totals']['kwh']);
        self::assertSame(1674.84, $b['totals']['energy_cost']);
    }

    public function testAContractByDaysKeepsTheOldRowsAndHasNoMark(): void
    {
        $this->contract(['quantity_split' => 'days']);
        $rows = $this->check()['rows'];
        self::assertSame(7561.6, $rows[0]['kwh'], 'nach Tagen: 15.000 × 184 / 365');
        self::assertSame(7438.4, $rows[1]['kwh']);
        self::assertSame(10756.2, $rows[1]['counter_from'], '10.000 + 184 × 1.500 / 365');
        self::assertArrayNotHasKey('split', $rows[0]);
        self::assertArrayNotHasKey('split', $rows[1]);
        self::assertSame(1648.77, $this->check()['totals']['energy_cost'], 'je Zeile die gerundete Menge × Preis: 756,16 + 892,61');
    }

    public function testHotWaterOnlyGasSplitsByDays(): void
    {
        $meters = $this->store->read('gas/meters.json', []);
        $meters[0]['role'] = 'hot_water';
        $this->store->write('gas/meters.json', $meters);
        $this->contract();
        $rows = $this->check()['rows'];
        self::assertSame(7561.6, $rows[0]['kwh']);
        self::assertArrayNotHasKey('split', $rows[1]);
    }

    public function testWithoutTemperaturesTheRowsSplitByDaysAndSaySo(): void
    {
        $this->store->write('temperatures.json', []);
        $this->contract();
        $rows = $this->check()['rows'];
        self::assertSame(7561.6, $rows[0]['kwh']);
        self::assertSame('days', $rows[1]['split']);
        self::assertSame('no_temperatures', $rows[1]['split_reason']);
    }

    public function testAFewMissingDaysTakeTheMeanAndMoreThanATenthSplitByDays(): void
    {
        $t = DegreeDayTable::temperatures('2022-07-01', '2023-07-01');
        // 36 Tage im Juli fehlen: unter einem Zehntel von 365, es bleibt bei Gradtagzahlen
        $few = $t;
        foreach (array_slice(array_keys($few), 0, 36) as $d) unset($few[$d]);
        $this->store->write('temperatures.json', $few);
        $this->contract();
        self::assertSame('degree_days', $this->check()['rows'][1]['split']);
        // 37 Tage: mehr als ein Zehntel, nach Tagen mit Kennzeichen
        $many = $t;
        foreach (array_slice(array_keys($many), 0, 37) as $d) unset($many[$d]);
        $this->store->write('temperatures.json', $many);
        $this->consumption = new ConsumptionService($this->store, $this->meters, $this->readings, $this->contracts, $this->settings,
            $this->i18n, $this->regression, $this->deliveryConsumption);
        self::assertSame('no_temperatures', $this->check()['rows'][1]['split_reason'] ?? null);
    }

    public function testABoundaryOfTheBillingYearWithoutAReadingSplitsTheSameWay(): void
    {
        $this->contract();
        // Grenze ohne Ablesung am Stichtag (Abrechnungsjahr ab 01.10.): dieselbe Teilung wie an der Preisgrenze
        $part = $this->check('2022-10-01', '2023-07-01');
        $first = $this->check('2022-07-01', '2022-10-01');
        $q3 = 15000 * (52.7 + 63.0 + 192.5 + 2 * 92) / DegreeDayTable::YEAR_GTM;   // Juli bis September von Hand
        self::assertEqualsWithDelta($q3, $first['totals']['kwh'], 0.05);
        self::assertEqualsWithDelta(15000 - $q3, $part['totals']['kwh'], 0.06);
        self::assertSame('degree_days', $first['rows'][0]['split']);
    }

    public function testMonthRowsBillTheSameQuantityAndTheMonthValuesStay(): void
    {
        $this->contract();
        $meter = $this->meters->get('gas', $this->meterId);
        $rows = [];
        foreach ($this->consumption->forMeter('gas', $meter) as $r) $rows[$r['ym']] = $r;
        // Januar 2023 von Hand: 15.000 × (553,1 + 2 × 31) / 4.519,8
        self::assertEqualsWithDelta(15000 * 615.1 / DegreeDayTable::YEAR_GTM, $rows['2023-01']['billed_kwh'], 0.051);
        self::assertSame('degree_days', $rows['2023-01']['billed_by']);
        // der Monatswert bleibt nach Tagen (Anzeige, Heizmodell): 15.000 × 31 / 365
        self::assertSame(1274.0, $rows['2023-01']['kwh']);
        // Summe der abgerechneten Mengen Juli bis Dezember = die Zeile von „Rechnung prüfen“ bis zum Preiswechsel
        $h2 = 0.0;
        foreach (['2022-07', '2022-08', '2022-09', '2022-10', '2022-11', '2022-12'] as $ym) $h2 += (float)($rows[$ym]['billed_kwh'] ?? $rows[$ym]['kwh']);
        self::assertEqualsWithDelta(6257.8, $h2, 0.3);
        // dieselbe Menge aus den Tagesabschnitten (Saldo-Fenster, CO₂-Aufteilung, Jahressumme)
        self::assertEqualsWithDelta(6257.8, $this->consumption->amountBetween('gas', $meter, '2022-07-01', '2023-01-01')['kwh'], 0.05);
        self::assertEqualsWithDelta(15000.0, $this->consumption->amountBetween('gas', $meter, '2022-07-01', '2023-07-01')['kwh'], 1e-6);
        // die Kosten der Verträge folgen der Teilung: Januar 2023 zum neuen Preis
        self::assertEqualsWithDelta(15000 * 615.1 / DegreeDayTable::YEAR_GTM * 0.12, (float)$rows['2023-01']['kwh_cost'], 0.006);
    }

    public function testTheHeatModelDoesNotLearnFromTheSplit(): void
    {
        $id = $this->contract();
        $meter = $this->meters->get('gas', $this->meterId);
        $byDegreeDays = $this->consumption->forMeter('gas', $meter);
        $this->contracts->update('gas', $id, ['quantity_split' => 'days']);
        $this->consumption = new ConsumptionService($this->store, $this->meters, $this->readings, $this->contracts, $this->settings,
            $this->i18n, $this->regression, $this->deliveryConsumption);
        $byDays = $this->consumption->forMeter('gas', $meter);
        foreach (['kwh', 'raw', 'm3', 'hdd', 'expected_heat', 'heat_adjusted', 'kwh_per_day'] as $k) {
            self::assertSame(array_column($byDays, $k), array_column($byDegreeDays, $k), $k);
        }
        self::assertNotSame(array_column($byDays, 'kwh_cost'), array_column($byDegreeDays, 'kwh_cost'), 'nur die Kosten ändern sich');
    }

    public function testASummerIntervalIsTheOldLinearRow(): void
    {
        // ganz im Sommer (alle Tage ab 15 °C): jeder Tag 2, also nach Tagen, und der bisherige Ausdruck gilt unverändert
        $this->store->write('temperatures.json', array_fill_keys(array_map(fn($i) => date('Y-m-d', strtotime("2024-06-01 +$i days")), range(0, 91)),
            ['avg' => 19.0, 'min' => 14.0, 'max' => 24.0]));
        $this->setReadings('gas', $this->meterId, [
            ['date' => '2024-06-01', 'counter' => 20000.0, 'device_id' => 'd_g'],
            ['date' => '2024-09-01', 'counter' => 20092.0, 'device_id' => 'd_g'],
        ]);
        $this->contracts->create('gas', ['meter_id' => $this->meterId, 'start' => '2024-06-01',
            'working_prices' => [['from' => '2024-06-01', 'ct_per_kwh' => 10.0], ['from' => '2024-08-01', 'ct_per_kwh' => 12.0]]]);
        $rows = $this->consumption->billBreakdown('gas', $this->meters->get('gas', $this->meterId), '2024-06-01', '2024-09-01')['rows'];
        self::assertSame(610.0, $rows[0]['kwh'], '61 Tage × 1 m³ × 10');
        self::assertArrayNotHasKey('split', $rows[0]);
    }

    public function testDistrictHeatingSplitsByDegreeDaysOnlyWhenTheContractSaysSo(): void
    {
        $fw = $this->setMeterDevices('fernwaerme', [['id' => 'd_f', 'serial' => null, 'installed_on' => '2022-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('fernwaerme', $fw, [
            ['date' => '2022-07-01', 'counter' => 50000.0, 'device_id' => 'd_f'],
            ['date' => '2023-07-01', 'counter' => 65000.0, 'device_id' => 'd_f'],
        ]);
        $id = (string)$this->contracts->create('fernwaerme', ['meter_id' => $fw, 'start' => '2022-07-01',
            'working_prices' => [['from' => '2022-07-01', 'ct_per_kwh' => 10.0], ['from' => '2023-01-01', 'ct_per_kwh' => 12.0]]])['id'];
        $rows = fn() => $this->consumption->billBreakdown('fernwaerme', $this->meters->get('fernwaerme', $fw), '2022-07-01', '2023-07-01')['rows'];
        self::assertSame(7561.6, $rows()[0]['kwh'], 'Vorgabe Fernwärme: nach Tagen (P3-F4)');
        $this->contracts->update('fernwaerme', $id, ['quantity_split' => 'degree_days']);
        $this->consumption = new ConsumptionService($this->store, $this->meters, $this->readings, $this->contracts, $this->settings,
            $this->i18n, $this->regression, $this->deliveryConsumption);
        self::assertSame(6257.8, $rows()[0]['kwh'], 'am Vertrag gewählt: nach Gradtagzahlen');
        self::assertSame('degree_days', $rows()[0]['split']);
    }

    /** Das Rechenbeispiel der Grundlagen (DE und EN, Abschnitt 10) ist, was die App rechnet. */
    public function testTheDocumentedExampleIsWhatTheAppComputes(): void
    {
        $this->contract();
        $rows = $this->check()['rows'];
        $root = dirname(__DIR__, 3);
        $de = (string)file_get_contents("$root/docs/verstehen/00-overview.md");
        $en = (string)file_get_contents("$root/docs/en/verstehen/00-overview.md");
        foreach ([$de, $en] as $doc) self::assertStringContainsString('<!-- doc-claim: quantity-split (GasBillDegreeDaysTest) -->', $doc);
        foreach ($rows as $r) {
            self::assertStringContainsString('= ' . number_format((float)$r['kwh'], 1, ',', '.') . ' kWh', $de);
            self::assertStringContainsString('= ' . number_format((float)$r['kwh'], 1, '.', ',') . ' kWh', $en);
        }
        self::assertStringContainsString('= ' . number_format((float)$rows[1]['counter_from'], 1, ',', '.') . ' m³', $de);
        self::assertStringContainsString('= ' . number_format((float)$rows[1]['counter_from'], 1, '.', ',') . ' m³', $en);
        // die Grenze „mehr als ein Zehntel der Tage“ und die Woche der Erinnerung stehen so in der Doku
        self::assertSame(0.1, BillingSplit::MAX_MISSING_SHARE);
        // v3.15.0 (st27, E104) — fällig und erledigt von drei Tagen davor bis drei Tage danach (ersetzt E40: bis eine Woche danach)
        self::assertSame([3, 3, 3], [\Energietracker\Services\AgendaService::PRICE_CHANGE_READING_BEFORE,
            \Energietracker\Services\AgendaService::PRICE_CHANGE_READING_DAYS, \Energietracker\Services\AgendaService::PRICE_CHANGE_READING_NEAR]);
        self::assertStringContainsString('fällig von drei Tagen davor bis drei Tage danach', (string)preg_replace('/\s+/u', ' ', $de));
        self::assertStringContainsString('due from three days before to three days after', (string)preg_replace('/\s+/u', ' ', $en));
        self::assertStringContainsString('mehr als ein Zehntel der Tage', $de);
        self::assertStringContainsString('more than a tenth of the days', $en);
    }

    /** Der Jahresbericht nimmt den Preis je kWh auf die Menge der Verträge (`billed_by`), nicht auf den Monatswert */
    public function testTheReportPricesTheBilledQuantity(): void
    {
        $this->contract();
        $model = $this->reportServices()['model'];
        $yd = $this->consumption->atDate('2023-08-01', fn() => (new \ReflectionMethod($model, 'yearData'))->invoke($model, 'gas', 2022));
        // Juli bis Dezember 2022 ganz zu 10 ct: nach Tagen wären es 7.561,6 kWh gegen Kosten für 6.257,8 kWh (8,28 ct)
        self::assertEqualsWithDelta(10.0, $yd['kwh_cost'] / $yd['value_priced'] * 100, 0.0005);
    }

    public function testOnlyGasAndDistrictHeatingContractsTakeTheField(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'start' => '2022-07-01', 'quantity_split' => 'degree_days',
            'working_prices' => [['from' => '2022-07-01', 'ct_per_kwh' => 30.0]]]);
    }

    public function testAnUnknownValueIsRejectedAndEmptyMeansTheDefault(): void
    {
        $id = $this->contract(['quantity_split' => 'days']);
        self::assertSame('days', $this->contracts->get('gas', $id)['quantity_split']);
        $this->contracts->update('gas', $id, ['quantity_split' => '']);
        self::assertArrayNotHasKey('quantity_split', $this->contracts->get('gas', $id), 'leer = Vorgabe, das Feld entfällt');
        $this->expectException(\InvalidArgumentException::class);
        $this->contracts->update('gas', $id, ['quantity_split' => 'profile']);
    }
}
