<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Controllers\ForecastController;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\Rights\ContractChecks;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;

/**
 * v3.14.0 (Paket D4b, W2-31) — Tage ohne Preis an Vertrag, Abrechnungsjahr, `/api/summary`, Werkstatt und Prognosemonaten,
 * mit Urteil-Stopp wie bei `price_missing`. Der Teilmonat (D4) zählt mit den Kosten der Tage mit Preis; wer den Saldo oder
 * die Periode nennt, nennt jetzt auch die Tage (`price_missing_days`), und kein Urteil rechnet mit den zu günstigen Kosten.
 *
 * Erfunden (Beispiel aus D4-F1): Gas, 10 kWh je m³, 90 m³ = 900 kWh je Monat (Ablesung am Monatsersten), Grundpreis 12 € je
 * Monat, Abschlag 75 €, Arbeitspreis 11 ct ab 15.01.2026, Vertrag ab 01.01.2026; heute 13.11.2026.
 *   Januar: 900 × 17 / 31 = 493,55 kWh × 0,11 € = 54,29 € + 12,00 € = 66,29 €, ohne Preis 01. bis 14. (14 Tage)
 *   Februar bis August je 900 × 0,11 + 12 = 111,00 €; Jahr bis zur Ablesung am 01.09.: 66,29 + 7 × 111,00 = 843,29 €
 *   gemessener Saldo 843,29 − 8 × 75,00 = 243,29 €
 */
final class PriceMissingDaysBalanceTest extends McpHouseholdTestCase
{
    /** @param list<array<string,mixed>> $contracts */
    private function gas(array $contracts, ?array $counters = null, array $settings = []): void
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'active_utilities' => ['gas'], 'country' => 'DE'] + $settings);
        $this->meters('gas', ['m_gas' => 'Heizraum']);
        $this->counters('gas', ['m_gas' => $counters ?? self::monthly('2026-01', '2026-09', 90)]);
        foreach ($contracts as $c) {
            $advance = (float)($c['_advance'] ?? 75.0);
            unset($c['_advance']);
            $this->contracts->create('gas', $c + ['meter_id' => 'm_gas', 'provider' => 'Gaswerk Musterstadt', 'tariff_name' => 'Basis',
                'base_prices' => [['from' => (string)$c['start'], 'eur_per_month' => 12.0]],
                'advance_payments' => [['from' => (string)$c['start'], 'amount_eur' => $advance]]]);
        }
    }

    private function meter(): array
    {
        return (array)$this->meters->get('gas', 'm_gas');
    }

    /** @return array<string,array<string,mixed>> Beginn → Zeile des Vertragsstatus */
    private function contractRows(string $today = self::DAY): array
    {
        $out = [];
        foreach ($this->consumption->contractStatus('gas', $this->meter(), $today)['contracts'] as $r) $out[(string)$r['start']] = $r;
        return $out;
    }

    /** Die Periode, in der `$day` liegt (mit Monatszeilen). */
    private function period(string $day, string $today = self::DAY): array
    {
        foreach ($this->svc(BillingPeriodService::class)->forTarget('gas', $this->meter(), true, $today)['periods'] as $p) {
            if ($p['from'] <= $day && $day <= $p['until']) return $p;
        }
        self::fail("keine Periode um $day");
    }

    private const F1 = ['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]];

    public function testTheContractThePeriodAndTheSummaryNameTheDays(): void
    {
        $this->gas([self::F1]);
        $c = $this->contractRows()['2026-01-01'];
        self::assertSame([false, 14], [$c['price_missing'], $c['price_missing_days'] ?? null]);
        self::assertSame(243.29, $c['balance_measured']['balance'], 'der Betrag bleibt (Kosten der Tage mit Preis)');
        // Abrechnungsjahr 2026 (Stichtag 01.01.): die Periode und ihr Januar
        $p = $this->period('2026-06-01');
        self::assertSame([false, 14, 843.29], [$p['price_missing'], $p['price_missing_days'] ?? null, $p['cost']]);
        self::assertSame(['2026-01', 14, 66.29], [$p['months'][0]['ym'], $p['months'][0]['price_missing_days'] ?? null, $p['months'][0]['cost']]);
        self::assertArrayNotHasKey('price_missing_days', $p['months'][1], 'Februar mit Preis');
        // Fenster aus ganzen Monaten: die Tage der Zeilen
        self::assertSame(['2026-01' => 14], $this->consumption->priceMissingDaysWithin('gas', $this->meter(), '2026-01-01', '2027-01-01'));
        // /api/summary: am Vertrag, Saldo und Urteil wie bisher
        $s = $this->svc(SummaryService::class)->build(null, null, self::DAY)['meters'][0]['contract'];
        self::assertSame([14, false, 'surcharge'], [$s['price_missing_days'] ?? null, isset($s['price_missing']), $s['verdict']]);
        // Werkstatt: neben `price_missing` die Tage
        $w = $this->svc(ScenarioService::class)->compute(['utility' => 'gas', 'meter_id' => 'm_gas', 'saving_pct' => 10.0], self::DAY);
        self::assertTrue($w['valid'] ?? false);
        self::assertSame([false, 14], [$w['billing']['price_missing'] ?? null, $w['billing']['price_missing_days'] ?? null]);
    }

    /** Die KI nennt die Tage am Saldo und am Abrechnungsjahr, der Betrag bleibt unsicher, ein Urteil fehlt wie ohne Preis. */
    public function testTheAiNamesTheDaysAndGivesNoVerdict(): void
    {
        $this->gas([self::F1]);
        $status = $this->tool('get_contracts', ['utility' => 'gas'])['targets'][0]['contracts'][0]['status'];
        self::assertSame(14, $status['price_missing_days'] ?? null);
        self::assertArrayNotHasKey('verdict', $status);
        self::assertContains('price_missing_days', $status['expected_balance']['uncertain'] ?? []);
        self::assertContains('price_missing_days', $status['balance_today']['uncertain'] ?? []);
        self::assertSame(243.29, $status['balance_measured']['value'], 'der Betrag bleibt');
        $bp = self::row($this->tool('get_consumption', ['utility' => 'gas', 'granularity' => 'billing_period'])['rows'], '2026-01-01/2026-12-31');
        self::assertSame([14, 843.29], [$bp['price_missing_days'] ?? null, $bp['cost'] ?? null]);
    }

    /** Jahresbericht: keine Ampel „Abrechnung“, sondern der Grund mit den Tagen. */
    public function testTheYearlyReportGivesNoBillingLight(): void
    {
        $this->gas([self::F1]);
        $model = $this->svc(ReportModelService::class)->build(2026, ['today' => self::DAY]);
        $light = array_values(array_filter($model['headline']['lights'], fn($l) => $l['key'] === 'billing'))[0];
        self::assertSame('none', $light['level']);
        self::assertSame('Gas: Preis fehlt für 14 Tage, darum kein Urteil über die Abschläge.', $light['detail']);
    }

    /**
     * Gegenstück: Arbeitspreis ab 01.01. Kein Teilmonat, kein Feld, Urteil und Ampel wie bisher; KI mit `verdict`.
     */
    public function testWithAPriceFromTheFirstEverythingStaysAsBefore(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 11.0]]]]);
        $c = $this->contractRows()['2026-01-01'];
        self::assertArrayNotHasKey('price_missing_days', $c);
        $p = $this->period('2026-06-01');
        self::assertArrayNotHasKey('price_missing_days', $p);
        foreach ($p['months'] as $m) self::assertArrayNotHasKey('price_missing_days', $m, $m['ym']);
        self::assertSame([], $this->consumption->priceMissingDaysWithin('gas', $this->meter(), '2026-01-01', '2027-01-01'));
        self::assertArrayNotHasKey('price_missing_days', $this->svc(SummaryService::class)->build(null, null, self::DAY)['meters'][0]['contract']);
        $status = $this->tool('get_contracts', ['utility' => 'gas'])['targets'][0]['contracts'][0]['status'];
        self::assertSame('surcharge', $status['verdict'] ?? null);
        self::assertArrayNotHasKey('price_missing_days', $status);
        $model = $this->svc(ReportModelService::class)->build(2026, ['today' => self::DAY]);
        $light = array_values(array_filter($model['headline']['lights'], fn($l) => $l['key'] === 'billing'))[0];
        self::assertStringNotContainsString('Preis fehlt', (string)$light['detail']);
    }

    /**
     * Randmonat: Stichtag 10.01., Vertrag ab 01.01.2025 mit Arbeitspreis erst ab 15.01.2026, Stände ab 01.01.2025. Das
     * Abrechnungsjahr ab 10.01.2026 enthält vom Januar 22 Tage, davon ohne Preis 10. bis 14. (5 Tage); der Januar selbst hat
     * 14. Kosten des Januarteils von Hand (billBreakdown): 900 × 17 / 31 = 493,55 kWh × 0,11 € = 54,29 €, Grundpreis
     * 12 × 22 / 31 = 8,52 €, zusammen 62,81 €; die 900 × 5 / 31 = 145,16 kWh der fünf Tage haben keinen Preis.
     * Der Saldo der Karte rechnet ab demselben Tag: 5 Tage.
     */
    public function testAPeriodFromTheTenthCountsOnlyItsDays(): void
    {
        $this->gas([['start' => '2025-01-01', 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]]],
            self::monthly('2025-01', '2026-09', 90), ['billing_cycle_anchor_gas' => '01-10']);
        $p = $this->period('2026-06-01');
        self::assertSame(['2026-01-10', false, 5], [$p['from'], $p['price_missing'], $p['price_missing_days'] ?? null]);
        $jan = $p['months'][0];
        self::assertSame(['2026-01', 22, 54.29, 8.52, 62.81, 5], [$jan['ym'], $jan['days'], $jan['kwh_cost'], $jan['base_price_eur'], $jan['cost'], $jan['price_missing_days'] ?? null]);
        self::assertSame(['2026-01' => 5], $this->consumption->priceMissingDaysWithin('gas', $this->meter(), '2026-01-10', '2027-01-10'));
        self::assertSame(['2026-01' => 14], $this->consumption->priceMissingDaysWithin('gas', $this->meter(), '2026-01-01', '2026-02-01'));
        $c = $this->contractRows()['2025-01-01'];
        self::assertSame(['2026-01-10', false, 5], [$c['balance_from'], $c['price_missing'], $c['price_missing_days'] ?? null]);
        // nur die Tage dieses Vertrags
        self::assertSame([], $this->consumption->priceMissingDaysWithin('gas', $this->meter(), '2026-01-01', '2026-02-01', 'c_anderer'));
    }

    /**
     * Tage ohne Verbrauch zählen im Fenster nicht (wie countPriceMissingDays): Stand 0 am 01.01. und am 05.01., 90 m³ bis 01.02.,
     * Preis ab 15.01. Ohne Preis mit Verbrauch: 05. bis 14. (10 Tage), nicht der 01. bis 04.
     */
    public function testDaysWithoutConsumptionDoNotCountInTheWindow(): void
    {
        $this->gas([self::F1], [['2026-01-01', 0.0], ['2026-01-05', 0.0], ...array_slice(self::monthly('2026-02', '2026-09', 90, 90.0), 0)]);
        self::assertSame(['2026-01' => 10], $this->consumption->priceMissingDaysWithin('gas', $this->meter(), '2026-01-01', '2027-01-01'));
        self::assertSame(10, $this->contractRows()['2026-01-01']['price_missing_days'] ?? null);
    }

    /**
     * Gruppe mit Gruppenvertrag ab 01.04.2026, Preise je Zählwerk: HT 29 ct und NT 19 ct, beide erst ab 15.04. Je Zählwerk 14
     * Tage im April; die Gruppe nennt je Monat die meisten Tage eines Zählwerks (dieselben Kalendertage): 14, nicht 28.
     */
    public function testAGroupNamesTheMostDaysOfOneRegister(): void
    {
        $this->settings->set(['active_utilities' => ['strom'], 'country' => 'DE']);
        $this->meters('strom', ['m_ht' => 'Hochtarif', 'm_nt' => 'Niedertarif'],
            ['m_ht' => ['meter_group_id' => 'g_duo', 'obis' => '1.8.1'], 'm_nt' => ['meter_group_id' => 'g_duo', 'obis' => '1.8.2']]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_duo', 'name' => 'Doppeltarif', 'created_at' => '2025-12-01']]);
        $this->counters('strom', ['m_ht' => self::monthly('2026-01', '2026-09', 140), 'm_nt' => self::monthly('2026-01', '2026-09', 60)]);
        $this->store->write('strom/contracts.json', [['id' => 'c_duo', 'meter_id' => null, 'meter_group_id' => 'g_duo', 'provider' => 'Stadtwerke Musterstadt',
            'tariff_name' => 'Zwei', 'start' => '2026-04-01', 'end' => null, 'auto_renews' => true, 'notes' => '', 'working_prices' => [],
            'working_prices_by_meter' => ['m_ht' => [['from' => '2026-04-15', 'ct_per_kwh' => 29.0]], 'm_nt' => [['from' => '2026-04-15', 'ct_per_kwh' => 19.0]]],
            'base_prices' => [], 'advance_payments' => [['from' => '2026-04-01', 'amount_eur' => 50.0]], 'bonuses' => [], 'special_payments' => [], 'is_shadow' => false]]);
        $group = (array)$this->meters->groupTarget('strom', 'g_duo');
        self::assertSame(['2026-04' => 14], $this->consumption->priceMissingDaysWithin('strom', $group, '2026-01-01', '2027-01-01'));
        $c = $this->consumption->contractStatus('strom', $group, self::DAY)['contracts'][0];
        self::assertSame([false, 14], [$c['price_missing'], $c['price_missing_days'] ?? null]);
    }

    /**
     * Ein Monat ganz ohne Preis bleibt `price_missing`: Preis ab 15.03., Januar und Februar ohne Preis, März ein Teilmonat. Der
     * Vertrag sagt „Preis fehlt“ ohne Tage (wie bisher); die Monatszeile des März in der Periode nennt ihre 14 Tage.
     */
    public function testAMonthWithoutAnyPriceKeepsPriceMissingWithoutDays(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-03-15', 'ct_per_kwh' => 11.0]]]]);
        $c = $this->contractRows()['2026-01-01'];
        self::assertSame([true, false], [$c['price_missing'], isset($c['price_missing_days'])]);
        $p = $this->period('2026-06-01');
        self::assertSame([true, false], [$p['price_missing'], isset($p['price_missing_days'])]);
        self::assertSame(14, $p['months'][2]['price_missing_days'] ?? null, 'März');
        self::assertArrayNotHasKey('price_missing_days', $this->svc(SummaryService::class)->build(null, null, self::DAY)['meters'][0]['contract']);
    }

    /**
     * Abgeschlossene Periode mit Teilmonat und Abschlägen über dem Doppelten der Kosten: kein `advance_vs_cost` (Urteil aus
     * zu günstigen Kosten). Vertrag 2025 mit 300 € Abschlag, Preis ab 15.01.2025; heute 10.03.2026. Gegenstück ab 01.01.2025.
     */
    public function testNoAdvanceVsCostWhileThePeriodHasDaysWithoutAPrice(): void
    {
        foreach (['2025-01-15' => false, '2025-01-01' => true] as $from => $flag) {
            $this->store->write('gas/contracts.json', []);
            $this->gas([['start' => '2025-01-01', '_advance' => 300.0, 'working_prices' => [['from' => $from, 'ct_per_kwh' => 11.0]]]], self::monthly('2025-01', '2026-03', 90));
            $p = $this->period('2025-06-01', '2026-03-10');
            self::assertSame([$flag ? null : 14, $flag], [$p['price_missing_days'] ?? null, is_array($p['advance_vs_cost'] ?? null)], "Preis ab $from");
        }
    }

    /** Gegenstück: Stichtag 15.01. Der Zeitraum enthält keinen Tag ohne Preis mehr, alles wie vorher. */
    public function testAPeriodFromTheDayThePriceBeginsHasNoDays(): void
    {
        $this->gas([['start' => '2025-01-01', 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]]],
            self::monthly('2025-01', '2026-09', 90), ['billing_cycle_anchor_gas' => '01-15']);
        $p = $this->period('2026-06-01');
        self::assertSame(['2026-01-15', false], [$p['from'], $p['price_missing']]);
        self::assertArrayNotHasKey('price_missing_days', $p);
        foreach ($p['months'] as $m) self::assertArrayNotHasKey('price_missing_days', $m, $m['ym']);
        self::assertArrayNotHasKey('price_missing_days', $this->contractRows()['2025-01-01']);
    }

    /**
     * Eine Abrechnung, zwei Verträge (Tarifwechsel beim selben Versorger zum 01.07.): A ab 01.01. mit Preis ab 15.01. (14 Tage
     * ohne Preis), B ab 01.07. mit Preis ab 10.07. (9 Tage). Jeder Vertrag nennt seine Tage, die Summe der Abrechnung beide:
     * 14 + 9 = 23. `/api/summary` und die KI nennen die Summe wie `projected_end_balance_total`.
     */
    public function testTwoContractsOfOneBillSumTheirDays(): void
    {
        $this->gas([
            ['start' => '2026-01-01', 'end' => '2026-06-30', 'auto_renews' => false, 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]],
            ['start' => '2026-07-01', 'tariff_name' => 'Neu', 'working_prices' => [['from' => '2026-07-10', 'ct_per_kwh' => 12.0]]],
        ]);
        ['2026-01-01' => $a, '2026-07-01' => $b] = $this->contractRows();
        self::assertSame([14, 9], [$a['price_missing_days'] ?? null, $b['price_missing_days'] ?? null]);
        self::assertSame([$a['settle_on'], 23, 23], [$b['settle_on'], $a['settle_price_missing_days'] ?? null, $b['settle_price_missing_days'] ?? null]);
        self::assertArrayNotHasKey('price_missing_days', $b['settle_today'], 'die Geldsummen bleiben unter sich');
        self::assertSame(23, $this->svc(SummaryService::class)->build(null, null, self::DAY)['meters'][0]['contract']['price_missing_days'] ?? null);
        $byStart = [];
        foreach ($this->tool('get_contracts', ['utility' => 'gas', 'include_past' => true])['targets'][0]['contracts'] as $k) $byStart[(string)$k['start']] = $k['status'];
        self::assertSame([23, 23], [$byStart['2026-01-01']['price_missing_days'] ?? null, $byStart['2026-07-01']['price_missing_days'] ?? null]);
        self::assertSame(23, $this->period('2026-06-01')['price_missing_days'] ?? null, 'die Periode ebenso');
        $w = $this->svc(ScenarioService::class)->compute(['utility' => 'gas', 'meter_id' => 'm_gas', 'saving_pct' => 10.0], self::DAY);
        self::assertSame(23, $w['billing']['price_missing_days'] ?? null, 'Werkstatt: über die Verträge summiert');
    }

    /**
     * W2-43 — `settle_gaps` und `settle_price_missing_days` an einer künstlich zusammengefassten Abrechnung (zwei Zeilen mit
     * derselben Periode und demselben Abrechnungstag): die Lücken beider Teile nach `from`, die Tage summiert, an jeder Zeile.
     * Ohne Lücke und ohne Tage fehlen beide Felder. Den Fall gibt es heute nicht (Zähler mit Zeiträumen haben kein
     * Abrechnungsjahr, EstimatedGapsTest); das Feld ist additiv für den Tag, an dem sie eins bekommen.
     */
    public function testSettleGapsAndDaysOfAllParts(): void
    {
        $row = fn(string $from, array $extra): array => $extra + ['contract_id' => "c_$from", 'provider' => 'Werk Musterstadt', 'start' => $from,
            'balance_from' => $from, 'billing_period' => ['from' => '2026-01-01', 'until' => '2026-12-31'], 'settle_on' => '2026-12-31',
            'projected_end_balance' => 10.0, 'current_balance' => 5.0, 'is_current' => $from === '2026-07-01'];
        $june = ['from' => '2026-06-01', 'until' => '2026-06-30', 'days' => 30, 'energy_cost' => 33.0];
        $march = ['from' => '2026-03-01', 'until' => '2026-03-31', 'days' => 31, 'energy_cost' => 34.1];
        $sep = ['from' => '2026-09-01', 'until' => '2026-09-30', 'days' => 30, 'energy_cost' => 30.0];
        $out = ConsumptionService::withSettleTotals([
            $row('2026-01-01', ['estimated_gaps' => [$june, $march], 'price_missing_days' => 14]),
            $row('2026-07-01', ['estimated_gaps' => [$sep], 'price_missing_days' => 9]),
        ]);
        foreach ($out as $r) self::assertSame([[$march, $june, $sep], 23], [$r['settle_gaps'] ?? null, $r['settle_price_missing_days'] ?? null]);
        $plain = ConsumptionService::withSettleTotals([$row('2026-01-01', []), $row('2026-07-01', [])]);
        foreach ($plain as $r) {
            self::assertArrayHasKey('settle_today', $r);
            self::assertArrayNotHasKey('settle_gaps', $r);
            self::assertArrayNotHasKey('settle_price_missing_days', $r);
        }
        // KI: dieselbe Form wie `estimated_gaps`, Betrag geschätzt (über eine Naht: die Schemafunktion kennt das Feld)
        $schema = (new \ReflectionMethod(\Energietracker\Services\Mcp\Tools\ReadTools::class, 'statusSchema'))->invoke(null);
        self::assertSame($schema['properties']['estimated_gaps'], $schema['properties']['settle_gaps'] ?? null);
    }

    /**
     * Prognosemonat mit Preis ab dem 15.: A ab 01.01.2026 mit 11 ct bis 30.11. (ohne Verlängerung), B ab 01.12. mit 12 ct ab
     * 15.12. Der Dezember ist ein Teilmonat (14 Tage) statt „Preis fehlt“ (bis dahin entschied der 01.12.); Januar mit Preis.
     * Die Prognose rechnet die 14 Tage zum letzten bekannten Preis (11 ct, ForecastService): Kosten des Dezembers =
     * Menge × (14 × 0,11 + 17 × 0,12) / 31 + 12 € Grundpreis.
     */
    public function testAForecastMonthWithAPriceFromThe15thIsAPartialMonth(): void
    {
        $this->gas([
            ['start' => '2026-01-01', 'end' => '2026-11-30', 'auto_renews' => false, 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 11.0]]],
            ['start' => '2026-12-01', 'provider' => 'Gas Nord', 'working_prices' => [['from' => '2026-12-15', 'ct_per_kwh' => 12.0]]],
        ]);
        $meter = $this->meter();
        $b = $this->contractRows()['2026-12-01']['contract_id'];
        $rows = [['ym' => '2026-12', 'contract_id' => $b], ['ym' => '2027-01', 'contract_id' => $b]];
        self::assertSame([], $this->consumption->priceMissingIn('gas', $meter, $rows));
        self::assertSame(['2026-12' => 14], $this->consumption->priceMissingDaysIn('gas', $meter, $rows));
        $f = ForecastController::withPriceMissing($this->svc(ForecastService::class)->forMeter('gas', $meter, ['today' => self::DAY]), 'gas', $meter, $this->consumption);
        $dec = array_values(array_filter($f['forecast'], fn($r) => $r['ym'] === '2026-12'))[0];
        self::assertSame([false, 14], [isset($dec['price_missing']), $dec['price_missing_days'] ?? null]);
        $v = (float)$dec['kwh'];
        self::assertEqualsWithDelta(round($v * (14 * 0.11 + 17 * 0.12) / 31 + 12.0, 2), (float)$dec['cost_estimated'], 0.011, 'die 14 Tage zum letzten bekannten Preis');
        foreach ($f['forecast'] as $r) if ($r['ym'] !== '2026-12') self::assertArrayNotHasKey('price_missing_days', $r, $r['ym']);
        // KI: Betrag mit den Tagen; /api/summary: Tage statt „Preis fehlt“
        $fc = $this->tool('get_forecast', ['utility' => 'gas', 'meter' => 'm_gas']);
        $m = array_values(array_filter($fc['months'], fn($r) => $r['ym'] === '2026-12'))[0];
        self::assertSame([true, 14, false], [isset($m['cost']), $m['price_missing_days'] ?? null, isset($m['price_missing'])]);
        self::assertSame([14, false], [$fc['total']['price_missing_days'] ?? null, isset($fc['total']['price_missing'])]);
        $s = $this->svc(SummaryService::class)->build(null, null, self::DAY)['meters'][0]['forecast_12m'];
        self::assertSame([14, false], [$s['price_missing_days'] ?? null, isset($s['price_missing'])]);
        $ov = $this->tool('get_overview')['meters'][0]['forecast_12m'];
        self::assertSame([true, 14, false], [isset($ov['cost']), $ov['price_missing_days'] ?? null, isset($ov['price_missing'])], 'KI-Übersicht');
        // Jahresbericht: die erwarteten Kosten zählen den Dezember mit (bis dahin übersprungen)
        self::assertNotNull($this->svc(ReportModelService::class)->build(2026, ['today' => self::DAY])['money']['forecast'] ?? null);
    }

    /**
     * Kein Kostenvergleich gegen das Vorjahr, solange in einem der beiden Jahre Tage ohne Preis liegen. A 2025 mit 10 ct,
     * B ab 01.01.2026 mit 11 ct ab 15.01.2026; Stände 01.01.2025 bis 01.01.2027, Bericht 2026 am 10.02.2027 (beide Jahre ganz).
     * Gegenstück mit Preis ab 01.01.: Vergleich da.
     */
    public function testNoComparisonWithThePreviousYear(): void
    {
        foreach (['2026-01-15' => null, '2026-01-01' => 'mit'] as $from => $expect) {
            $this->store->write('gas/contracts.json', []);
            $this->gas([
                ['start' => '2025-01-01', 'end' => '2025-12-31', 'auto_renews' => false, 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 10.0]]],
                ['start' => '2026-01-01', 'provider' => 'Gas Nord', 'working_prices' => [['from' => $from, 'ct_per_kwh' => 11.0]]],
            ], self::monthly('2025-01', '2027-01', 90));
            $money = $this->svc(ReportModelService::class)->build(2026, ['today' => '2027-02-10'])['money'];
            if ($expect === null) {
                self::assertSame([null, null], [$money['total']['pct'], $money['total']['prev']], 'kein Vergleich');
                self::assertNull($money['by_utility'][0]['prev']);
                self::assertStringContainsString('Gas 2026: Preis fehlt für 14 Tage.', (string)$money['total']['sentence']);
            } else {
                self::assertNotNull($money['total']['pct'], 'Gegenstück: Vergleich');
                self::assertNotNull($money['by_utility'][0]['prev']);
            }
        }
    }

    /**
     * Die Zeilen der Saldo-Karte für tests/saldo-tage-ohne-preis.test.mjs (ohne Server): F1, zwei Verträge einer Abrechnung
     * (die Karte zeigt B), Gegenstück mit Preis ab 01.01. Verträge mit festen Kennungen. *(Nachtrag W2-50)* In `$summary` je
     * Fall die Zeile `contract` aus `/api/summary`, die die Übersicht „Bekomme ich Geld zurück?“ liest.
     *
     * @param array<string,array<string,mixed>>|null $summary
     * @return array<string,array<string,mixed>>
     */
    private function cardRows(?array &$summary = null): array
    {
        $out = [];
        $summary = [];
        $contract = fn(string $id, string $start, ?string $end, string $price, string $tariff): array => ['id' => $id, 'meter_id' => 'm_gas',
            'meter_group_id' => null, 'provider' => 'Gaswerk Musterstadt', 'tariff_name' => $tariff, 'start' => $start, 'end' => $end,
            'auto_renews' => $end === null, 'notes' => '', 'working_prices' => [['from' => $price, 'ct_per_kwh' => 11.0]],
            'base_prices' => [['from' => $start, 'eur_per_month' => 12.0]], 'advance_payments' => [['from' => $start, 'amount_eur' => 75.0]],
            'bonuses' => [], 'special_payments' => [], 'is_shadow' => false];
        foreach (['f1' => [['c_a', '2026-01-01', null, '2026-01-15', 'Basis']],
                  'settle' => [['c_a', '2026-01-01', '2026-06-30', '2026-01-15', 'Basis'], ['c_b', '2026-07-01', null, '2026-07-10', 'Neu']],
                  'plain' => [['c_a', '2026-01-01', null, '2026-01-01', 'Basis']]] as $name => $list) {
            $this->gas([]);
            $this->store->write('gas/contracts.json', array_map(fn($c) => $contract(...$c), $list));
            $rows = $this->consumption->contractStatus('gas', $this->meter(), self::DAY)['contracts'];
            $out[$name] = end($rows);
            $summary[$name] = $this->svc(SummaryService::class)->build(null, null, self::DAY)['meters'][0]['contract'];
        }
        return $out;
    }

    /** Die Datei der Karte ist der Stand des Servers (Lektion 92: eine Größe, eine Rechnung, eine gemeinsame Probe). */
    public function testTheCardFixtureIsWhatTheServerComputes(): void
    {
        $path = dirname(__DIR__, 2) . '/fixtures/price-missing-days-card.json';
        $fx = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $u = \Energietracker\Config\Utilities::get('gas');
        self::assertSame(['key' => 'gas', 'accounting_kind' => $u['accounting_kind'] ?? null, 'consumption_unit' => $u['consumption_unit']], $fx['utility']);
        $live = $this->cardRows($summary);
        self::assertSame(array_keys($live), array_keys($fx['cases']));
        foreach ($live as $name => $row) self::assertSame(json_decode((string)json_encode($row, JSON_PRESERVE_ZERO_FRACTION), true), $fx['cases'][$name], "Fall $name");
        // Nachtrag W2-50: die Zeilen der Übersicht (`/api/summary`), über eine Abrechnung die Summe und die Tage aller Teile
        foreach ($summary as $name => $row) self::assertSame(json_decode((string)json_encode($row, JSON_PRESERVE_ZERO_FRACTION), true), $fx['summary'][$name] ?? null, "Übersicht $name");
        self::assertSame([14, 23, null], [$fx['summary']['f1']['price_missing_days'] ?? null, $fx['summary']['settle']['price_missing_days'] ?? null,
            $fx['summary']['plain']['price_missing_days'] ?? null]);
        self::assertSame([14, 23, null], [$fx['cases']['f1']['price_missing_days'] ?? null, $fx['cases']['settle']['settle_price_missing_days'] ?? null,
            $fx['cases']['plain']['price_missing_days'] ?? null]);
    }

    /** Ein Abschnitt `<!-- doc-claim: $name … -->` … `<!-- /doc-claim -->` der Referenz in einer Zeile. */
    private static function claim(string $lang, string $name): string
    {
        $md = (string)file_get_contents(dirname(__DIR__, 3) . ($lang === 'en' ? '/docs/en/referenz/api.md' : '/docs/referenz/api.md'));
        self::assertMatchesRegularExpression('/<!-- doc-claim: ' . preg_quote($name, '/') . '[ \-]/', $md, "$lang: $name");
        $part = explode('<!-- /doc-claim -->', (string)preg_split('/<!-- doc-claim: ' . preg_quote($name, '/') . '[^>]*-->/', $md, 2)[1], 2)[0];
        return trim((string)preg_replace('/\s+/u', ' ', $part));
    }

    /**
     * Was die Referenz (DE und EN) zu den Tagen am Saldo, an der Prognose und zu `settle_gaps` zusagt: die Felder, der Hinweis
     * wörtlich wie im Katalog, der Preis der Prognose für die Tage ohne Preis (testAForecastMonth…), das Feld, das heute nicht
     * erscheint (EstimatedGapsTest::testTwoContractsOnAPeriodMeterFormNoBillAndKeepTheirOwnGaps), dieselbe Form (oben).
     */
    public function testTheDocsSayWhatTheCodeDoes(): void
    {
        foreach (['de' => ['zuletzt' => 'letzten bekannten Arbeitspreis', 'nicht' => 'Heute erscheint das Feld nicht'],
                  'en' => ['zuletzt' => 'last known unit price', 'nicht' => 'Today the field does not appear']] as $lang => $w) {
            $b = self::claim($lang, 'price-missing-days-balance');
            foreach (['`balance_from`', '`settle_price_missing_days`', '`price_missing`', '`verdict`'] as $f) self::assertStringContainsString($f, $b, "$lang $f");
            self::assertStringContainsString($this->i18n->t('priceMissing.days.other', ['count' => 'n'], $lang), $b, $lang);
            // Nachtrag W2-50: die Übersicht mit dem Titel ihres Kastens wie im Katalog, Vertragsübersicht und Anhang
            self::assertStringContainsString($this->i18n->t('dashboard.beginner.money.title', [], $lang), $b, $lang);
            self::assertStringContainsString($lang === 'de' ? 'Vertragsübersicht' : 'contracts overview', $b, $lang);
            self::assertStringContainsString($lang === 'de' ? 'Anhang „Abrechnungsjahre“' : 'appendix “Billing years”', $b, $lang);
            // PriceMissingDaysReportTest: weder Aufgabe noch Hinweis noch Erfolg zum Abschlag
            self::assertStringContainsString($lang === 'de' ? 'auch nicht als Aufgabe oder Hinweis im Jahresbericht' : 'not even as a task or note in the yearly report', $b, $lang);
            // Nachtrag 2 (W2-54): der Kasten der Prognose mit seinem Satz aus dem Katalog (browser-render), die Fläche im PDF
            // (PriceMissingDaysReportTest::testThePdfRendersAProvisionalBalance)
            self::assertStringContainsString(rtrim(str_replace('{date}', '…', $this->i18n->t('forecast.balanceCard', [], $lang)), ':'), $b, $lang);
            self::assertStringContainsString($lang === 'de' ? 'ohne rote und grüne Fläche' : 'without red and green area', $b, $lang);
            $f = self::claim($lang, 'forecast-price-missing-days');
            self::assertStringContainsString($w['zuletzt'], $f, $lang);
            foreach (['`cost_estimated`', '`forecast_12m.price_missing_days`', '`get_forecast`'] as $k) self::assertStringContainsString($k, $f, "$lang $k");
            $g = self::claim($lang, 'settle-gaps');
            self::assertStringContainsString($w['nicht'], $g, $lang);
            self::assertStringContainsString('`estimated_gaps`', $g, $lang);
            self::assertStringContainsString('`status.settle_gaps`', $g, $lang);
            // die Karte nennt sie im Satz der Lücken (Anfang des Katalogtexts utility.balance.estimatedGaps)
            self::assertStringContainsString(explode(':', $this->i18n->t('utility.balance.estimatedGaps.one', ['list' => 'x'], $lang))[0] . ': …', $g, $lang);
        }
    }

    /**
     * Rechte-Hinweis „Abschlag zu hoch“ (Strom, ohne Heizmodell): 250 kWh je Monat ab 01.01.2025, A 2025 mit 30 ct
     * (abgerechnetes Jahr aus den Ständen), B ab 01.01.2026 mit 30 ct, 12 € Grundpreis und 300 € Abschlag (Bedarf rund
     * 250 × 0,30 + 12 = 87 € je Monat), heute 10.06.2026. Mit Preis erst ab 15.01. liegen im Saldo 14 Tage ohne Preis: kein
     * Hinweis. Gegenstück mit Preis ab 01.01.: der Hinweis steht da.
     */
    public function testNoAdvanceTooHighHintWhileDaysArePriceless(): void
    {
        $this->settings->set(['active_utilities' => ['strom'], 'country' => 'DE']);
        $this->meters('strom', ['m_strom' => 'Wohnung']);
        $this->counters('strom', ['m_strom' => self::monthly('2025-01', '2026-06', 250)]);
        foreach (['2026-01-15' => 0, '2026-01-01' => 1] as $from => $count) {
            $this->store->write('strom/contracts.json', []);
            foreach ([['2025-01-01', '2025-12-31', '2025-01-01', 75.0], ['2026-01-01', null, $from, 300.0]] as [$start, $end, $price, $adv]) {
                $this->contracts->create('strom', ['meter_id' => 'm_strom', 'provider' => $end === null ? 'Strom Nord' : 'Stadtwerke Musterstadt',
                    'start' => $start, 'end' => $end, 'auto_renews' => $end === null, 'working_prices' => [['from' => $price, 'ct_per_kwh' => 30.0]],
                    'base_prices' => [['from' => $start, 'eur_per_month' => 12.0]], 'advance_payments' => [['from' => $start, 'amount_eur' => $adv]]]);
            }
            $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
            $periods = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
            $checks = new ContractChecks($this->contracts, $this->meters, $this->consumption, $bills, $periods, $this->i18n);
            $b = array_values(array_filter($this->consumption->contractStatus('strom', (array)$this->meters->get('strom', 'm_strom'), '2026-06-10')['contracts'],
                fn($r) => $r['start'] === '2026-01-01'))[0];
            self::assertSame($count === 0 ? 14 : null, $b['price_missing_days'] ?? null, "Preis ab $from");
            self::assertCount($count, $checks->advanceHigh('2026-06-10', 'DE'), "Preis ab $from");
        }
    }
}
