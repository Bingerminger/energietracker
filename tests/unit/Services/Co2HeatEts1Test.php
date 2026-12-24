<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Country\De\DeData;
use Energietracker\Services\Co2CostService;
use Energietracker\Services\ContractService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (co2) — CO₂-Preis der Fernwärme aus Anlagen im EU-ETS 1 (§ 3 Abs. 4 Nr. 4 b CO2KostAufG): für diesen Anteil gilt
 * der Durchschnittspreis der Versteigerungen im Kalenderjahr vor der Rechnungsstellung, nicht der BEHG-Preis. Angabe am
 * Fernwärmevertrag (`co2_heat_ets1`: yes, no; leer = unknown, Entscheidung L-CO2). Dazu: Rechnungen mit CO₂-Betrag zählen
 * mit ihrem Betrag, auch wenn eine andere Rechnung des Jahres keinen hat.
 *
 * Handrechnung (Netz 200 g/kWh; Stände 0 und 10.000 kWh, die Monate des Jahres 2025 zählen 9.999,8 kWh = 1.999,96 kg;
 * Umsatzsteuer 19 %):
 *   BEHG 2025:               1,99996 t × 55,00 € = 110,00 € netto (109,998), 130,90 € brutto (130,8976)
 *   EU-ETS 1, Rechnung 2026: 1,99996 t × 73,86 € = 147,72 € netto (147,717), 175,78 € brutto (175,7835)
 * Verbrauch nur in vergangenen Jahren: Stände nach dem heutigen Tag rechnet die App nicht (kein Test hängt am Datum).
 */
#[CoversClass(Co2CostService::class)]
#[CoversClass(ContractService::class)]
final class Co2HeatEts1Test extends ServiceTestCase
{
    private function costs(): Co2CostService
    {
        return new Co2CostService($this->store, $this->settings, $this->meters, $this->consumption, $this->contracts, $this->i18n,
            new TenancyService($this->store, $this->meters, $this->i18n));
    }

    /** Fernwärme 2025: 10.000 kWh, Vertrag ab 2025 mit Netzfaktor 200 g/kWh und der Angabe zum EU-ETS 1. */
    private function districtHeat(?string $ets1, int $year = 2025): void
    {
        $mid = $this->setMeterDevices('fernwaerme', [['id' => 'f1', 'serial' => null, 'installed_on' => "$year-01-01",
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('fernwaerme', $mid, [
            ['date' => "$year-01-01", 'counter' => 0.0, 'device_id' => 'f1'],
            ['date' => ($year + 1) . '-01-01', 'counter' => 10000.0, 'device_id' => 'f1'],
        ]);
        $this->contracts->create('fernwaerme', ['meter_id' => $mid, 'provider' => 'W', 'tariff_name' => 'T', 'start' => "$year-01-01",
            'working_prices' => [['from' => "$year-01-01", 'ct_per_kwh' => 12.0]], 'co2_g_per_kwh' => 200]
            + ($ets1 === null ? [] : ['co2_heat_ets1' => $ets1]));
    }

    /** @return array<string,mixed> */
    private function row(string $u, int $year): array
    {
        return array_values(array_filter($this->costs()->forYear($year)['rows'], fn($r) => $r['utility'] === $u))[0];
    }

    public function testTheValuesPerYearOfInvoicingFromTheDehst(): void
    {
        self::assertSame([2023 => 80.40, 2024 => 83.68, 2025 => 65.01, 2026 => 73.86, 2027 => 80.63], DeData::CO2_PRICE_HEAT_ETS1_EUR_T);
        self::assertSame(['eur_t' => 80.63, 'invoice_year' => 2027, 'assumed' => false], Co2CostService::heatEts1Price($this->settings, 2027));
        self::assertSame(['eur_t' => 80.63, 'invoice_year' => 2028, 'assumed' => true], Co2CostService::heatEts1Price($this->settings, 2028),
            'noch nicht veröffentlicht: der letzte Wert als Annahme');
        self::assertSame(['eur_t' => null, 'invoice_year' => 2022, 'assumed' => false], Co2CostService::heatEts1Price($this->settings, 2022),
            'vor dem Gesetz kein Wert');
        $this->settings->set(['country' => 'AT']);
        self::assertNull(Co2CostService::heatEts1Price($this->settings, 2027)['eur_t'], 'Land ohne Regel');
    }

    public function testNoStaysWithTheBehgPriceAsBefore(): void
    {
        $this->districtHeat('no');
        $r = $this->row('fernwaerme', 2025);
        self::assertSame('contract', $r['source']);
        self::assertEqualsWithDelta(2000.0, $r['emissions_kg'], 0.1);
        self::assertSame(55.0, $r['price_eur_t']);
        self::assertSame([110.0, 130.9], [$r['cost_eur_net'], $r['cost_eur_gross']]);
        self::assertSame('no', $r['heat_ets1']);
        self::assertArrayNotHasKey('ets1_price', $r);
        self::assertArrayNotHasKey('range_eur_gross', $r);
    }

    public function testYesUsesThePriceForBillsOfTheFollowingYear(): void
    {
        $this->districtHeat('yes');
        $r = $this->row('fernwaerme', 2025);
        self::assertSame(73.86, $r['price_eur_t']);
        self::assertSame(['eur_t' => 73.86, 'invoice_year' => 2026, 'assumed' => false], $r['ets1_price']);
        self::assertSame([147.72, 175.78], [$r['cost_eur_net'], $r['cost_eur_gross']]);
        self::assertArrayNotHasKey('range_eur_gross', $r);
    }

    /** Eine Rechnung, die erst 2028 gestellt wird: Der Preis dafür ist noch nicht veröffentlicht, der letzte gilt als Annahme. */
    public function testYesForABillWhosePriceIsNotPublishedIsAnAssumption(): void
    {
        $this->districtHeat('yes');
        $this->store->write('fernwaerme/bills.json', [['id' => 'b1', 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'issued_on' => '2028-02-01', 'co2' => ['emissions_kg' => 1500]]]);
        $r = $this->row('fernwaerme', 2025);
        self::assertSame(['eur_t' => 80.63, 'invoice_year' => 2028, 'assumed' => true], $r['ets1_price']);
    }

    /** Ohne Angabe: Betrag wie bisher mit dem BEHG-Preis, dazu die Spanne bis zum Preis für EU-ETS-1-Wärme. */
    public function testWithoutAnAnswerTheAmountStaysAndARangeIsNamed(): void
    {
        $this->districtHeat(null);
        $r = $this->row('fernwaerme', 2025);
        self::assertSame('unknown', $r['heat_ets1']);
        self::assertSame(55.0, $r['price_eur_t']);
        self::assertSame([110.0, 130.9], [$r['cost_eur_net'], $r['cost_eur_gross']]);
        self::assertSame([130.9, 175.78], $r['range_eur_gross']);
        self::assertSame(2026, $r['ets1_price']['invoice_year']);
        // ausdrücklich „weiß nicht“ wie leer
        $c = $this->contracts->list('fernwaerme', (string)$this->meters->defaultId('fernwaerme'))[0];
        $this->contracts->update('fernwaerme', (string)$c['id'], ['co2_heat_ets1' => 'unknown']);
        self::assertSame([130.9, 175.78], $this->row('fernwaerme', 2025)['range_eur_gross']);
    }

    /** Die Rechnung mit CO₂-Betrag geht vor; ohne Betrag zählt ihr Rechnungsdatum für den Preis. */
    public function testTheBillAmountWinsAndTheIssueDateChoosesThePrice(): void
    {
        $this->districtHeat('yes', 2025);
        $this->store->write('fernwaerme/bills.json', [['id' => 'b1', 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'co2' => ['emissions_kg' => 1500, 'cost_eur' => 140.0]]]);
        $r = $this->row('fernwaerme', 2025);
        self::assertSame(['bill', 140.0], [$r['source'], $r['cost_eur_gross']]);
        self::assertArrayNotHasKey('estimated_emissions_kg', $r);
        self::assertArrayNotHasKey('ets1_price', $r, 'nichts geschätzt');

        // ohne Betrag, Rechnungsdatum 2026: 1,5 t × 73,86 € = 110,79 € netto, 131,84 € brutto
        $this->store->write('fernwaerme/bills.json', [['id' => 'b1', 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'issued_on' => '2026-03-15', 'co2' => ['emissions_kg' => 1500]]]);
        $r = $this->row('fernwaerme', 2025);
        self::assertSame(73.86, $r['price_eur_t']);
        self::assertEqualsWithDelta(131.84, $r['cost_eur_gross'], 0.005);
        self::assertSame(1500.0, $r['estimated_emissions_kg']);

        // spät gestellt (2027): der Preis für Rechnungen 2027, 1,5 t × 80,63 € = 120,945 € netto
        $this->store->write('fernwaerme/bills.json', [['id' => 'b1', 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'issued_on' => '2027-01-10', 'co2' => ['emissions_kg' => 1500]]]);
        $r = $this->row('fernwaerme', 2025);
        self::assertSame(['eur_t' => 80.63, 'invoice_year' => 2027, 'assumed' => false], $r['ets1_price']);
        self::assertEqualsWithDelta(120.945 * 1.19, $r['cost_eur_gross'], 0.006);

        // ohne Rechnungsdatum: der Tag nach dem Zeitraum (wie die Frist der Erstattung), hier der 01.07.2025
        $this->store->write('fernwaerme/bills.json', [['id' => 'b1', 'period_from' => '2024-07-01', 'period_to' => '2025-06-30',
            'co2' => ['emissions_kg' => 1500]]]);
        self::assertSame(2025, $this->row('fernwaerme', 2025)['ets1_price']['invoice_year']);
    }

    /**
     * Zusatz L-CO2: Ein Jahr aus zwei Rechnungen, eine mit, eine ohne CO₂-Betrag. Bis v3.14 fiel der Betrag der ersten weg,
     * und das ganze Jahr wurde gerechnet: 1,9 t × 55 € × 1,19 = 124,35 € (Gleitkomma, 124,355). Jetzt: 59,00 € laut Rechnung + 1 t × 55 € × 1,19
     * (65,45 €) = 124,45 € brutto; netto 59 ÷ 1,19 + 55 = 104,58 €.
     */
    public function testABillWithoutAmountDoesNotDropTheAmountOfTheOther(): void
    {
        $f = (new \Energietracker\Services\ConversionFactorService($this->settings, $this->i18n))->factorOn('gas', '2025-06-01');
        $this->setReadings('gas', (string)$this->meters->defaultId('gas'), [
            ['date' => '2025-01-01', 'counter' => 1000], ['date' => '2026-01-01', 'counter' => 1000 + 10000 / $f]]);
        $this->store->write('gas/bills.json', [
            ['id' => 'b1', 'period_from' => '2025-01-01', 'period_to' => '2025-06-30', 'co2' => ['emissions_kg' => 900, 'cost_eur' => 59.0]],
            ['id' => 'b2', 'period_from' => '2025-07-01', 'period_to' => '2025-12-31', 'co2' => ['emissions_kg' => 1000]],
        ]);
        $r = $this->row('gas', 2025);
        self::assertSame(['bill', 1900.0, 1000.0], [$r['source'], $r['emissions_kg'], $r['estimated_emissions_kg']]);
        self::assertSame(124.45, $r['cost_eur_gross']);
        self::assertSame(104.58, $r['cost_eur_net']);
        self::assertSame(55.0, $r['price_eur_t']);
        self::assertArrayNotHasKey('heat_ets1', $r, 'nur Fernwärme');
    }

    public function testGasRowsWithoutBillsKeepTheirFields(): void
    {
        $this->setReadings('gas', (string)$this->meters->defaultId('gas'), [
            ['date' => '2025-01-01', 'counter' => 1000], ['date' => '2026-01-01', 'counter' => 2000]]);
        self::assertSame(['utility', 'kwh', 'factor_kg_per_kwh', 'emissions_kg', 'price_eur_t', 'cost_eur_net', 'cost_eur_gross',
            'ct_per_kwh', 'source', 'vat', 'approx', 'coverage_days'], array_keys($this->row('gas', 2025)));
    }

    /** Verträge reisen als Ganzes mit dem Backup; die Angabe auch (Rundreise wie SwitchFieldsBackupTest). */
    public function testTheAnswerSurvivesTheBackup(): void
    {
        $this->districtHeat('yes');
        $backups = new \Energietracker\Services\BackupService($this->store, $this->i18n);
        $dump = $backups->export();
        $this->store->write('fernwaerme/contracts.json', []);
        $backups->import($dump);
        self::assertSame('yes', $this->contracts->list('fernwaerme', (string)$this->meters->defaultId('fernwaerme'))[0]['co2_heat_ets1'] ?? null);
    }

    /**
     * Die Seite „CO₂-Preis im Brennstoff“ (DE und EN) nennt dieselben Werte wie der Länderkern: Preis je Jahr bis 2027 und
     * der Preis für EU-ETS-1-Wärme je Jahr der Rechnung (Doku-Behauptungen brauchen Tests).
     */
    public function testTheExplainerPageNamesTheValuesOfTheCountryCore(): void
    {
        $num = fn(float $v, string $lang): string => $lang === 'de' ? str_replace('.', ',', sprintf('%.2f', $v)) : sprintf('%.2f', $v);
        foreach (['de' => 'docs/verstehen/16-co2-preis.md', 'en' => 'docs/en/verstehen/16-co2-preis.md'] as $lang => $rel) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            $years = implode(' | ', array_keys(DeData::CO2_PRICE_EUR_T));
            $prices = implode(' | ', array_map(fn($v) => (string)(int)$v, DeData::CO2_PRICE_EUR_T));
            self::assertStringContainsString("| $years |", $md, "$rel: Jahre des CO₂-Preises");
            self::assertStringContainsString("| $prices |", $md, "$rel: CO₂-Preis je Jahr");
            $heatYears = implode(' | ', array_keys(DeData::CO2_PRICE_HEAT_ETS1_EUR_T));
            $heat = implode(' | ', array_map(fn($v) => $num($v, $lang), DeData::CO2_PRICE_HEAT_ETS1_EUR_T));
            self::assertStringContainsString("| $heatYears |", $md, "$rel: Jahre der Rechnung");
            self::assertStringContainsString("| $heat |", $md, "$rel: Preis für EU-ETS-1-Wärme");
        }
    }

    public function testTheContractKeepsOnlyKnownAnswers(): void
    {
        $mid = (string)$this->meters->defaultId('fernwaerme');
        $base = ['meter_id' => $mid, 'provider' => 'W', 'tariff_name' => 'T', 'start' => '2026-01-01',
                 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 12.0]]];
        self::assertSame('yes', $this->contracts->create('fernwaerme', $base + ['co2_heat_ets1' => 'yes'])['co2_heat_ets1']);
        self::assertNull($this->contracts->create('fernwaerme', ['start' => '2027-01-01'] + $base + ['co2_heat_ets1' => ''])['co2_heat_ets1']);
        try {
            $this->contracts->create('fernwaerme', ['start' => '2028-01-01'] + $base + ['co2_heat_ets1' => 'maybe']);
            self::fail('unbekannter Wert');
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        $gas = $this->contracts->create('gas', ['meter_id' => (string)$this->meters->defaultId('gas')] + $base + ['co2_heat_ets1' => 'yes']);
        self::assertArrayNotHasKey('co2_heat_ets1', $gas, 'nur am Fernwärmevertrag');
    }
}
