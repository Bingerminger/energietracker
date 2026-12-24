<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\InstanceService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\StromSaldoService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (b4c, GitHub #88, E86) — die Herkunft des Monatspreises auch in Rechnungsprüfung, Jahresbericht (PDF und Druck) und
 * Übersicht, wie Prognose und Saldo sie schon nennen. Nur genannt: Keine Zahl ändert sich.
 *
 * Der Haushalt wie MonthlyPriceContractTest (erfunden): 10 kWh am Tag, Grundpreis 10 €, Preise je Monat 2024 und 2025 bis Mai, März
 * fehlt in beiden Jahren; Stichtag 10.07.2025, abgelesen am Ersten jedes Monats bis 01.07.2025.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(ReportModelService::class)]
#[CoversClass(SummaryService::class)]
#[CoversClass(BillingPeriodService::class)]
final class MonthlyPriceOriginTest extends ServiceTestCase
{
    use ReportFixture;

    private const TODAY = '2025-07-10';

    private const PRICES = [
        '2024-01' => 22, '2024-02' => 24, '2024-04' => 12, '2024-05' => 14, '2024-06' => 16, '2024-07' => 18, '2024-08' => 19,
        '2024-09' => 21, '2024-10' => 23, '2024-11' => 25, '2024-12' => 27,
        '2025-01' => 20, '2025-02' => 40, '2025-04' => 10, '2025-05' => 50,
    ];

    private string $meterId;
    /** @var list<array<string,mixed>> Ablesungen des Haushalts */
    private array $rows = [];

    /** @param array<string,mixed> $extra */
    private function household(array $extra = ['price_model' => 'monthly']): void
    {
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2024-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $rows = [];
        for ($m = 0; $m <= 18; $m++) {
            $day = date('Y-m-d', (int)strtotime("2024-01-01 +$m months"));
            $rows[] = ['date' => $day, 'counter' => 10.0 * (int)round((strtotime("$day UTC") - strtotime('2024-01-01 UTC')) / 86400), 'device_id' => 'd1'];
        }
        $this->setReadings('strom', $this->meterId, $rows);
        $this->rows = $rows;
        $this->contracts->create('strom', $extra + ['meter_id' => $this->meterId, 'provider' => 'A', 'start' => '2024-01-01',
            'working_prices' => array_map(fn($ym, $ct) => ['from' => "$ym-01", 'ct_per_kwh' => (float)$ct], array_keys(self::PRICES), self::PRICES),
            'base_prices' => [['from' => '2024-01-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 100.0]]]);
    }

    /** @return array<string,mixed> */
    private function billCheck(string $from, string $to): array
    {
        return $this->consumption->atDate(self::TODAY,
            fn() => $this->consumption->billBreakdown('strom', (array)$this->meters->get('strom', $this->meterId), $from, $to));
    }

    /**
     * Rechnungsprüfung 01.01. bis 30.06.2025: März und Juni rechnen mit dem Preis davor und sind genannt; die Kosten bleiben.
     * Handrechnung Arbeitspreis: Jan 310 × 0,20 + Feb 280 × 0,40 + Mär 310 × 0,40 + Apr 300 × 0,10 + Mai 310 × 0,50 + Jun 300 × 0,50
     * = 62 + 112 + 124 + 30 + 155 + 150 = 633,00 €.
     */
    public function testTheBillCheckNamesTheCarriedMonths(): void
    {
        $this->household();
        $b = $this->billCheck('2025-01-01', '2025-07-01');
        self::assertSame(['carried' => [['ym' => '2025-03', 'from' => '2025-02'], ['ym' => '2025-06', 'from' => '2025-05']]], $b['totals']['price_months']);
        self::assertEqualsWithDelta(633.0, $b['totals']['energy_cost'], 0.005, 'die Zahl bleibt, nur genannt');
        // bis in den laufenden Monat (abgelesen am 08.07.): Juli „vorläufig“, nicht als Bitte um den Import
        $this->setReadings('strom', $this->meterId, [...$this->rows, ['date' => '2025-07-08', 'counter' => 10.0 * 554, 'device_id' => 'd1']]);
        $b = $this->billCheck('2025-06-01', '2025-07-11');
        self::assertSame(['carried' => [['ym' => '2025-06', 'from' => '2025-05'], ['ym' => '2025-07', 'from' => '2025-05', 'running' => true]]],
            $b['totals']['price_months']);
        // ein Zeitraum nur mit eigenen Preisen und ein Vertrag mit festen Preisen: kein Feld
        self::assertArrayNotHasKey('price_months', $this->billCheck('2025-04-01', '2025-06-01')['totals']);
    }

    /**
     * Die Monate folgen dem Vertrag, der den Monat abrechnet (dieselben Abschnitte wie die Kosten): Ein Nachfolger mit festem Preis
     * ab April beendet die Angabe, obwohl der alte Vertrag kein Ende trägt; ein Vertrag, der über sein Ende hinaus weiterläuft, trägt
     * sie weiter.
     */
    public function testTheBillCheckFollowsTheContractThatBillsTheMonth(): void
    {
        $this->household();
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'B', 'start' => '2025-04-01',
            'working_prices' => [['from' => '2025-04-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-04-01', 'eur_per_month' => 10.0]]]);
        self::assertSame(['carried' => [['ym' => '2025-03', 'from' => '2025-02']]], $this->billCheck('2025-01-01', '2025-07-01')['totals']['price_months'],
            'Juni rechnet der Nachfolger');
    }

    public function testARenewedContractKeepsNamingItsMonths(): void
    {
        $this->household(['price_model' => 'monthly', 'end' => '2025-04-30', 'auto_renews' => true]);
        self::assertSame(['carried' => [['ym' => '2025-03', 'from' => '2025-02'], ['ym' => '2025-06', 'from' => '2025-05']]],
            $this->billCheck('2025-01-01', '2025-07-01')['totals']['price_months'], 'weiterlaufend bis Juni');
    }

    public function testFixedPricesAddNothing(): void
    {
        $this->household([]);
        self::assertArrayNotHasKey('price_months', $this->billCheck('2025-01-01', '2025-07-01')['totals']);
        $s = $this->summary()->build('strom', null, self::TODAY);
        $row = array_values(array_filter($s['meters'], fn($r) => ($r['meter_id'] ?? null) === $this->meterId))[0];
        self::assertArrayNotHasKey('price_months', $row['contract']);
        self::assertArrayNotHasKey('price_assumed', $row['forecast_12m']);
    }

    /**
     * Jahresbericht 2024 (PDF und Druck lesen denselben Satz): Strom 2024, März ohne Monatspreis; die Prognose zählt die Monate mit
     * angenommenem Preis. Prognose ab Juli 2025: Juli läuft (vorläufig, keine Annahme), August bis Juni sind angenommen → 11.
     */
    public function testTheYearlyReportNamesCarriedAndAssumedMonths(): void
    {
        $this->household();
        $m = $this->reportServices()['model']->build(2024, ['today' => self::TODAY]);
        $sentence = (string)$m['money']['total']['sentence'];
        self::assertStringContainsString('Strom 2024: Für März 2024 ist kein Monatspreis eingetragen; gerechnet ist mit dem letzten Preis davor.', $sentence);
        self::assertSame(11, $m['money']['forecast']['price_assumed']);
        self::assertStringContainsString('11 Monate der Prognose rechnen mit angenommenen Preisen', (string)$m['money']['forecast']['text']);
        // 2025 bis heute: März und Juni; der laufende Juli (abgelesen am 08.07., also mit Monatszeile) bleibt ungenannt
        $this->setReadings('strom', $this->meterId, [...$this->rows, ['date' => '2025-07-08', 'counter' => 10.0 * 554, 'device_id' => 'd1']]);
        $july = $this->consumption->atDate(self::TODAY, fn() => array_column(
            $this->consumption->forMeter('strom', (array)$this->meters->get('strom', $this->meterId), null, self::TODAY), null, 'ym')['2025-07'] ?? []);
        self::assertSame(['from' => '2025-05', 'running' => true], $july['price_carried'] ?? null, 'Juli hat eine Zeile und läuft');
        $m = $this->reportServices()['model']->build(2025, ['today' => self::TODAY]);
        self::assertStringContainsString('Strom 2025: Für März 2025, Juni 2025 sind keine Monatspreise eingetragen',
            (string)$m['money']['total']['sentence']);
    }

    /** Übersicht (`/api/summary`): `price_months` am Vertrag, `price_assumed` an `forecast_12m`; dazu die Kachel im Abrechnungsjahr. */
    public function testTheSummaryAndTheBillingTileCarryTheOrigin(): void
    {
        $this->household();
        $s = $this->summary()->build('strom', null, self::TODAY);
        $row = array_values(array_filter($s['meters'], fn($r) => ($r['meter_id'] ?? null) === $this->meterId))[0];
        self::assertSame(11, $row['forecast_12m']['price_assumed']);
        $pm = $row['contract']['price_months'];
        self::assertContains(['ym' => '2025-07', 'from' => '2025-05', 'running' => true], $pm['carried']);
        self::assertNotEmpty($pm['assumed'], 'bis zur Abrechnung angenommen');

        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $periods = (new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills))
            ->forTarget('strom', (array)$this->meters->get('strom', $this->meterId), false, self::TODAY)['periods'];
        $byFrom = array_column($periods, null, 'from');
        self::assertSame([['ym' => '2024-03', 'from' => '2024-02']], $byFrom['2024-01-01']['price_carried_months']);
        self::assertSame(['2025-03', '2025-06'], array_slice(array_column($byFrom['2025-01-01']['price_carried_months'], 'ym'), 0, 2));
    }

    private function summary(): SummaryService
    {
        $f = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $deliveries = new DeliveryService($this->store, $this->meters, $this->i18n);
        $benchmark = new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n);
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings, $benchmark, $deliveries, $this->i18n);
        $agenda = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n);
        return new SummaryService($this->settings, $this->meters, $this->readings, $this->consumption, $f, $deliveries,
            new PvSummaryService($this->consumption, $this->settings), new StromSaldoService($this->consumption), $agenda, new InstanceService($this->store), $this->i18n);
    }
}
