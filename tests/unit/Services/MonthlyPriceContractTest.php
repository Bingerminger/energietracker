<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ContractService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (GitHub #88, E86) — ein echter Vertrag mit Preisen je Monat (`price_model: monthly`, Monatspreis-Import), dem
 * Monate fehlen.
 *
 * Bis v3.14 galt still der Preis des Vormonats, nach dem letzten Eintrag für alle weiteren Monate, auch in Prognose und
 * erwartetem Saldo. Jetzt: bis zum laufenden Monat dieselbe Rechnung, aber genannt (`price_carried`); danach derselbe
 * Kalendermonat des jüngsten Jahres mit Preis, sonst der letzte Preis, als Annahme genannt (`price_assumed`).
 *
 * Der Haushalt: 10 kWh am Tag, Grundpreis 10 €, Stichtag 10.07.2025, gemessen bis 30.06.2025.
 */
#[CoversClass(ContractService::class)]
#[CoversClass(ConsumptionService::class)]
#[CoversClass(ForecastService::class)]
#[CoversClass(TariffSwitchService::class)]
final class MonthlyPriceContractTest extends ServiceTestCase
{
    private const TODAY = '2025-07-10';

    /** März fehlt in beiden Jahren, ab Juni 2025 fehlt alles. */
    private const PRICES = [
        '2024-01' => 22, '2024-02' => 24, '2024-04' => 12, '2024-05' => 14, '2024-06' => 16, '2024-07' => 18, '2024-08' => 19,
        '2024-09' => 21, '2024-10' => 23, '2024-11' => 25, '2024-12' => 27,
        '2025-01' => 20, '2025-02' => 40, '2025-04' => 10, '2025-05' => 50,
    ];

    private string $meterId;
    private string $contractId;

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
        $this->contractId = (string)$this->contracts->create('strom', $extra + ['meter_id' => $this->meterId, 'provider' => 'A', 'start' => '2024-01-01',
            'working_prices' => array_map(fn($ym, $ct) => ['from' => "$ym-01", 'ct_per_kwh' => (float)$ct], array_keys(self::PRICES), self::PRICES),
            'base_prices' => [['from' => '2024-01-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 100.0]]])['id'];
    }

    private function forecastService(): ForecastService
    {
        return new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
    }

    /** @return array<string,array<string,mixed>> ym → Prognosemonat */
    private function forecast(): array
    {
        $f = $this->forecastService()->forMeter('strom', (array)$this->meters->get('strom', $this->meterId), ['today' => self::TODAY]);
        return array_column($f['forecast'], null, 'ym');
    }

    /** @return array<string,array<string,mixed>> ym → gemessener Monat */
    private function months(): array
    {
        return array_column($this->consumption->forMeter('strom', (array)$this->meters->get('strom', $this->meterId), null, self::TODAY), null, 'ym');
    }

    /** @return array<string,mixed> */
    private function contractRow(): array
    {
        $rows = $this->consumption->contractStatus('strom', (array)$this->meters->get('strom', $this->meterId), self::TODAY);
        return array_values(array_filter($rows['contracts'] ?? $rows, fn($r) => ($r['contract_id'] ?? null) === $this->contractId))[0];
    }

    /**
     * Handrechnung: Juli 2025 (laufend) 310 kWh zum Mai-Preis 50 ct; danach der Kalendermonat des jüngsten Jahres mit Preis:
     * August bis Dezember und Juni aus 2024, Januar, Februar, April und Mai aus 2025 (nicht 2024); März hat in keinem Jahr
     * einen Preis → der letzte Preis, 50 ct (nicht die 40 ct, die für den Februar angenommen sind).
     * 155 + 58,90 + 63 + 71,30 + 75 + 83,70 + 62 + 112 + 155 + 30 + 155 + 48 = 1 068,90 €, dazu 12 × 10 € = 1 188,90 €.
     * Bis v3.14 rechneten alle zwölf Monate mit 50 ct: 3 650 kWh × 0,50 + 120 = 1 945 €.
     */
    public function testForecastUsesTheSameCalendarMonthOfTheLatestYearWithAPrice(): void
    {
        $this->household();
        $rows = array_slice($this->forecast(), 0, 12, true);
        $ct = ['2025-07' => 50.0, '2025-08' => 19.0, '2025-09' => 21.0, '2025-10' => 23.0, '2025-11' => 25.0, '2025-12' => 27.0,
               '2026-01' => 20.0, '2026-02' => 40.0, '2026-03' => 50.0, '2026-04' => 10.0, '2026-05' => 50.0, '2026-06' => 16.0];
        self::assertSame(array_keys($ct), array_keys($rows));
        foreach ($ct as $ym => $price) self::assertEqualsWithDelta($price, $rows[$ym]['working_price_ct'], 0.0001, $ym);
        self::assertEqualsWithDelta(68.90, $rows['2025-08']['cost_estimated'], 0.005, '310 kWh × 0,19 + 10');
        self::assertEqualsWithDelta(1188.90, array_sum(array_column($rows, 'cost_estimated')), 0.01);
    }

    /** Jeder angenommene Monat sagt, woher sein Preis kommt; der laufende Monat ist übernommen, nicht angenommen. */
    public function testForecastNamesTheOriginOfEveryPrice(): void
    {
        $this->household();
        $rows = $this->forecast();
        self::assertSame(['from' => '2025-05', 'running' => true], $rows['2025-07']['price_carried'] ?? null);
        self::assertArrayNotHasKey('price_assumed', $rows['2025-07']);
        self::assertSame(['from' => '2024-08', 'same_month' => true], $rows['2025-08']['price_assumed'] ?? null);
        self::assertSame(['from' => '2025-01', 'same_month' => true], $rows['2026-01']['price_assumed'] ?? null);
        self::assertSame(['from' => '2025-05', 'same_month' => false], $rows['2026-03']['price_assumed'] ?? null);
        self::assertArrayNotHasKey('price_carried', $rows['2025-08']);
    }

    /** Vergangene Monate rechnen wie bisher mit dem letzten Preis und nennen ihn; Monate mit Preis nennen nichts. */
    public function testPastMonthsKeepTheirNumbersAndNameTheCarriedPrice(): void
    {
        $this->household();
        $rows = $this->months();
        self::assertEqualsWithDelta(310 * 0.40 + 10, $rows['2025-03']['cost'], 0.005, 'März 2025 zum Februar-Preis, wie bisher');
        self::assertSame(['from' => '2025-02'], $rows['2025-03']['price_carried'] ?? null);
        self::assertSame(['from' => '2024-02'], $rows['2024-03']['price_carried'] ?? null);
        self::assertEqualsWithDelta(300 * 0.50 + 10, $rows['2025-06']['cost'], 0.005);
        self::assertSame(['from' => '2025-05'], $rows['2025-06']['price_carried'] ?? null);
        self::assertSame(['2024-03', '2025-03', '2025-06'], array_keys(array_filter($rows, fn($r) => isset($r['price_carried']))));
    }

    /**
     * Erwarteter Saldo, Abrechnungsjahr 2025: Arbeit vom 10.07. bis 31.12. je Tag zum Preis seines Monats:
     * Juli 22 Tage × 10 × 0,50 = 110, August 58,90, September 63, Oktober 71,30, November 75, Dezember 83,70 = 461,90 €;
     * Grundpreis 22 / 31 × 10 + 50 = 57,10 €. Zusammen 519,00 €. Bis v3.14: 175 Tage × 10 × 0,50 + 57,10 = 932,10 €.
     */
    public function testExpectedBalanceUsesTheSameAssumption(): void
    {
        $this->household();
        $row = $this->contractRow();
        self::assertSame('2025-12-31', $row['settle_on']);
        self::assertEqualsWithDelta(519.00, $row['estimated_cost_remaining'], 0.02);
        self::assertSame([['ym' => '2025-03', 'from' => '2025-02'], ['ym' => '2025-06', 'from' => '2025-05'],
            ['ym' => '2025-07', 'from' => '2025-05', 'running' => true]], $row['price_months']['carried'] ?? null);
        self::assertSame(['2025-08', '2025-09', '2025-10', '2025-11', '2025-12'], array_column($row['price_months']['assumed'] ?? [], 'ym'));
    }

    /**
     * Wechsel prüfen: Die Referenz (der laufende Vertrag) rechnet jeden Monat beider Vergleichsjahre nach derselben Regel.
     * Das zweite Jahr liegt ganz in der Zukunft und kostet so viel wie das erste ab dem zweiten Monat.
     */
    public function testTariffSwitchPricesBothYearsMonthByMonth(): void
    {
        $this->household();
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'B', 'start' => '2025-08-01', 'is_shadow' => true,
            'shadow_label' => 'Fest', 'working_prices' => [['from' => '2025-08-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-08-01', 'eur_per_month' => 10.0]]]);
        $r = (new TariffSwitchService($this->forecastService(), $this->contracts, $this->meters, $this->i18n))
            ->analyze('strom', $this->meterId, ['today' => self::TODAY, 'switch_date' => '2025-08-01']);
        // August 2025 bis Juli 2026: 58,90 + 63 + 71,30 + 75 + 83,70 + 62 + 112 + 155 + 30 + 155 + 48 + Juli 310 × 0,18 = 55,80
        $ref = array_values(array_filter($r['candidates'], fn($x) => ($x['contract_id'] ?? null) === $this->contractId))[0];
        self::assertEqualsWithDelta(969.70 + 120, $ref['year1_eur'], 0.5);
        self::assertEqualsWithDelta(969.70 + 120, $ref['year2_eur'], 0.5);
    }

    /** Summe der Art und Abrechnungsjahr nennen den übernommenen Preis wie der Monat selbst. */
    public function testTotalsAndBillingYearCarryTheNote(): void
    {
        $this->household();
        $total = $this->consumption->atDate(self::TODAY, fn() => array_column($this->consumption->forUtility('strom')['monthly_total'], null, 'ym'));
        self::assertSame(['from' => '2025-02'], $total['2025-03']['price_carried'] ?? null);
        self::assertArrayNotHasKey('price_carried', $total['2025-02']);
        $bills = new \Energietracker\Services\BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $periods = (new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills))
            ->forTarget('strom', (array)$this->meters->get('strom', $this->meterId), true, self::TODAY);
        $months = array_column(array_merge(...array_column($periods['periods'], 'months')), null, 'ym');
        self::assertSame(['from' => '2025-05'], $months['2025-06']['price_carried'] ?? null);
        self::assertArrayNotHasKey('price_carried', $months['2025-05']);
    }

    /** Feste Preise: „gilt bis zum nächsten Eintrag“ bleibt richtig, keine Zahl und kein Feld ändert sich. */
    public function testFixedPricesKeepTheLastEntry(): void
    {
        $this->household([]);
        $rows = array_slice($this->forecast(), 0, 12, true);
        foreach ($rows as $ym => $r) {
            self::assertEqualsWithDelta(50.0, $r['working_price_ct'], 0.0001, $ym);
            self::assertArrayNotHasKey('price_assumed', $r);
            self::assertArrayNotHasKey('price_carried', $r);
        }
        self::assertEqualsWithDelta(1945.00, array_sum(array_column($rows, 'cost_estimated')), 0.01);
        self::assertSame([], array_filter($this->months(), fn($r) => isset($r['price_carried'])));
        self::assertArrayNotHasKey('price_months', $this->contractRow());
        self::assertEqualsWithDelta(932.10, $this->contractRow()['estimated_cost_remaining'], 0.02);
    }

    /** Die Annahme steht nie im gespeicherten Vertrag und nie in der Liste der Verträge. */
    public function testAssumedPricesNeverReachTheContract(): void
    {
        $this->household();
        $this->forecast();
        $c = (array)$this->contracts->get('strom', $this->contractId);
        self::assertCount(count(self::PRICES), $c['working_prices']);
        self::assertSame([], array_filter($c['working_prices'], fn($e) => isset($e['assumed_from'])));
    }

    /** Ein Monat mit eigenem künftigen Preis behält ihn; ein Angebot (Schattenvertrag) bleibt ein Preisblatt. */
    public function testOwnFuturePriceWinsAndOffersStayUnchanged(): void
    {
        $c = ['price_model' => 'monthly', 'working_prices' => [['from' => '2024-08-01', 'ct_per_kwh' => 19.0],
            ['from' => '2025-07-01', 'ct_per_kwh' => 30.0], ['from' => '2025-08-01', 'ct_per_kwh' => 33.0]]];
        self::assertNull(ContractService::monthlyPriceOrigin($c['working_prices'], '2025-08', '2025-07'));
        self::assertSame(['kind' => 'assumed', 'from' => '2025-08', 'ct' => 33.0, 'same_month' => true],
            ContractService::monthlyPriceOrigin($c['working_prices'], '2026-08', '2025-07'), 'das jüngste Jahr mit Preis, nicht 2024');
        self::assertNull(ContractService::monthlyPriceOrigin($c['working_prices'], '2024-07', '2025-07'), 'vor dem ersten Preis fehlt er (price_missing)');
        self::assertSame($c + ['is_shadow' => true], ContractService::withAssumedMonthlyPrices($c + ['is_shadow' => true], '2025-07-10'));
        $view = ContractService::withAssumedMonthlyPrices($c, '2025-07-10');
        self::assertSame($view, ContractService::withAssumedMonthlyPrices($view, '2025-07-10'), 'zweimal angewendet dasselbe');
    }
}
