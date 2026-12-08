<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;

/**
 * v3.14.0 (E22) — Teilmonat ohne Preis: Ein Monat, in dem der Arbeitspreis nur an einem Teil der Tage mit Verbrauch fehlt,
 * nennt die Kosten der Tage mit Preis (samt Grundpreis) und `price_missing_days: n` (additiv). `price_missing: true` ohne
 * Betrag bleibt für Monate ganz ohne Preis. Summen zählen den Teilmonat mit. Bis dahin hieß ein Monat schon „Preis fehlt“,
 * wenn nur sein erster Vertragstag keinen Arbeitspreis hatte.
 *
 * Erfunden: Gas, 10 kWh je m³, 90 m³ = 900 kWh je Monat (Ablesung am Monatsersten von Januar bis September 2026), heute
 * 13.11.2026. Grundpreis 12 € je Monat.
 */
final class PriceMissingDaysTest extends McpHouseholdTestCase
{
    /** @param list<array<string,mixed>> $contracts */
    private function gas(array $contracts, ?array $counters = null): void
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'active_utilities' => ['gas']]);
        $this->meters('gas', ['m_gas' => 'Heizraum']);
        $this->counters('gas', ['m_gas' => $counters ?? self::monthly('2026-01', '2026-09', 90)]);
        foreach ($contracts as $c) {
            $this->contracts->create('gas', $c + ['meter_id' => 'm_gas', 'provider' => 'Gaswerk Musterstadt', 'tariff_name' => 'Basis',
                'base_prices' => [['from' => (string)$c['start'], 'eur_per_month' => 12.0]], 'advance_payments' => [['from' => (string)$c['start'], 'amount_eur' => 75.0]]]);
        }
    }

    /** @return array<string,array<string,mixed>> ym → REST-Monatszeile */
    private function months(): array
    {
        $out = [];
        foreach ($this->consumption->forMeter('gas', $this->meters->get('gas', 'm_gas'), null, self::DAY) as $r) $out[$r['ym']] = $r;
        return $out;
    }

    /**
     * Arbeitspreis 11 ct ab 15.03.2026. März: 900 kWh auf 31 Tage, ohne Preis 01. bis 14. (14 Tage), mit Preis 15. bis 31.
     * (17 Tage): 900 × 17 / 31 = 493,55 kWh × 0,11 € = 54,29 €, dazu 12,00 € Grundpreis = 66,29 €. Januar und Februar
     * ganz ohne Preis: wie bisher `price_missing` (nur der Grundpreis, 12 €). April 900 × 0,11 + 12 = 111,00 €.
     */
    public function testAPriceFromThe15thCountsTheDaysWithAPrice(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-03-15', 'ct_per_kwh' => 11.0]]]]);
        $m = $this->months();
        self::assertSame([true, 12.0], [$m['2026-01']['price_missing'] ?? false, (float)$m['2026-01']['cost']], 'Januar ganz ohne Preis');
        self::assertArrayNotHasKey('price_missing_days', $m['2026-01']);
        self::assertArrayNotHasKey('price_missing', $m['2026-03'], 'März: ein Teilmonat');
        self::assertSame(14, $m['2026-03']['price_missing_days'] ?? null);
        self::assertSame([54.29, 66.29], [(float)$m['2026-03']['kwh_cost'], (float)$m['2026-03']['cost']]);
        self::assertSame(111.0, (float)$m['2026-04']['cost']);
        self::assertArrayNotHasKey('price_missing_days', $m['2026-04']);
        // die Summe der Art trägt Kennzeichen und Betrag weiter
        $tot = [];
        foreach ($this->consumption->atDate(self::DAY, fn() => $this->consumption->forUtility('gas'))['monthly_total'] as $r) $tot[$r['ym']] = $r;
        self::assertSame([14, 66.29], [$tot['2026-03']['price_missing_days'] ?? null, round((float)$tot['2026-03']['cost'], 2)]);
        self::assertArrayNotHasKey('price_missing', $tot['2026-03']);
        self::assertTrue($tot['2026-01']['price_missing'] ?? false);
    }

    /**
     * Vertrag A mit 11 ct bis 15.03.2026 (ohne Verlängerung), Vertrag B ab 16.03. ohne Arbeitspreis: Der Preis endet am 15.
     * März: A 15 Tage, 900 × 15 / 31 = 435,48 kWh × 0,11 € = 47,90 €; ohne Preis 16. bis 31. (16 Tage). Grundpreis beider
     * nach Tagen: 12 × 15 / 31 + 12 × 16 / 31 = 12,00 €. Kosten 59,90 €. Ab April ganz ohne Preis: `price_missing`.
     */
    public function testAPriceThatEndsOnThe15thCountsTheDaysAfter(): void
    {
        $this->gas([
            ['start' => '2026-01-01', 'end' => '2026-03-15', 'auto_renews' => false, 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 11.0]]],
            ['start' => '2026-03-16', 'provider' => 'Gas Nord', 'working_prices' => []],
        ]);
        $m = $this->months();
        self::assertArrayNotHasKey('price_missing', $m['2026-03']);
        self::assertSame(16, $m['2026-03']['price_missing_days'] ?? null);
        self::assertSame([47.9, 59.9], [(float)$m['2026-03']['kwh_cost'], (float)$m['2026-03']['cost']]);
        self::assertTrue($m['2026-04']['price_missing'] ?? false, 'April ganz ohne Preis');
        self::assertArrayNotHasKey('price_missing_days', $m['2026-04']);
        self::assertArrayNotHasKey('price_missing_days', $m['2026-02'], 'Februar ganz mit Preis');
    }

    /**
     * Der letzte Monat ist nur bis zum 5. gemessen (Ablesung am 06.08.), der Preis von Vertrag B beginnt am 15.08.: An allen
     * Tagen mit Verbrauch fehlt der Preis, der Monat bleibt `price_missing` ohne Betrag (wie bisher), obwohl der Vertrag
     * später im Monat einen Preis hat.
     */
    public function testAMonthMeasuredOnlyBeforeThePriceStaysWithoutAmount(): void
    {
        $this->gas([
            ['start' => '2026-01-01', 'end' => '2026-07-31', 'auto_renews' => false, 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 11.0]]],
            ['start' => '2026-08-01', 'provider' => 'Gas Nord', 'working_prices' => [['from' => '2026-08-15', 'ct_per_kwh' => 12.0]]],
        ], [...self::monthly('2026-01', '2026-08', 90), ['2026-08-06', 735.0]]);
        $m = $this->months();
        self::assertSame([true, 5], [$m['2026-08']['price_missing'] ?? false, (int)$m['2026-08']['days']]);
        self::assertArrayNotHasKey('price_missing_days', $m['2026-08']);
    }

    /**
     * Die erste Ablesung liegt am 20.03., der Preis beginnt am 15.03.: Alle Tage mit Verbrauch haben einen Preis. Kein
     * Kennzeichen mehr (bis dahin „Preis fehlt“, weil der Vertrag am 01.03. ohne Preis begann).
     */
    public function testAPriceBeforeTheFirstReadingLeavesNoMark(): void
    {
        $readings = [['2026-03-20', 0.0], ['2026-04-01', 36.0], ['2026-05-01', 126.0]];
        $this->gas([['start' => '2026-03-01', 'working_prices' => [['from' => '2026-03-15', 'ct_per_kwh' => 11.0]]]], $readings);
        $m = $this->months();
        self::assertArrayNotHasKey('price_missing', $m['2026-03']);
        self::assertArrayNotHasKey('price_missing_days', $m['2026-03']);
        // 36 m³ = 360 kWh × 0,11 € = 39,60 € und der Grundpreis des ganzen März (Vertrag ab 01.03.)
        self::assertSame(39.6, (float)$m['2026-03']['kwh_cost']);
    }

    /**
     * Summen zählen den Teilmonat mit und tragen die Tage weiter. Arbeitspreis 11 ct ab 15.01.2026, Vertrag ab 01.01.:
     * Januar 900 × 17 / 31 × 0,11 + 12 = 66,29 € mit 14 Tagen ohne Preis, Februar bis August je 900 × 0,11 + 12 = 111,00 €.
     * Jahr 2026: 66,29 + 7 × 111,00 = 843,29 €. KI: Monat, Jahr, Summe und Jahresbericht nennen den Betrag und
     * `price_missing_days: 14`; der Bericht der App nennt „Gas 2026: Preis fehlt für 14 Tage.“
     */
    public function testSumsCountThePartialMonthAndCarryItsDays(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]]]);
        $jan = self::row($this->tool('get_consumption', ['utility' => 'gas', 'meter' => 'm_gas'])['rows'], '2026-01');
        self::assertSame([66.29, 14], [$jan['cost'] ?? null, $jan['price_missing_days'] ?? null]);
        self::assertArrayNotHasKey('price_missing', $jan);
        $year = $this->tool('get_consumption', ['utility' => 'gas', 'granularity' => 'year']);
        $y = self::row($year['rows'], '2026');
        self::assertSame([843.29, 14], [$y['cost'] ?? null, $y['price_missing_days'] ?? null]);
        self::assertArrayNotHasKey('price_missing', $y);
        self::assertSame([843.29, 14], [$year['total']['cost']['value'] ?? null, $year['total']['price_missing_days'] ?? null]);
        $report = $this->tool('get_yearly_report', ['year' => 2026]);
        self::assertSame([843.29, 14], [$report['utilities'][0]['cost']['value'] ?? null, $report['utilities'][0]['price_missing_days'] ?? null]);
        self::assertSame(14, $report['meters'][0]['months'][0]['price_missing_days'] ?? null);
        self::assertArrayNotHasKey('price_missing_days', $report['meters'][0]['months'][1], 'Februar mit Preis');
        // der Jahresbericht der App: Betrag mit Satz zu den Tagen
        $money = $this->svc(\Energietracker\Services\ReportModelService::class)->build(2026, ['today' => self::DAY])['money'] ?? null;
        self::assertIsArray($money);
        self::assertStringContainsString('Gas 2026: Preis fehlt für 14 Tage. Die Kosten zählen nur die Tage mit Preis.', (string)$money['total']['sentence']);
        self::assertSame(843.29, round((float)$money['total']['cost'], 2));
    }

    /**
     * Zwei Zähler derselben Art, beide mit Preis erst ab 15.01.: Die Summe nennt je Monat die meisten Tage eines Zählers
     * (14), nicht die Summe über die Zähler (28); es sind dieselben Kalendertage.
     */
    public function testTwoMetersWithTheSameMissingDaysCountTheDaysOnce(): void
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'active_utilities' => ['gas']]);
        $this->meters('gas', ['m_a' => 'Haus', 'm_b' => 'Werkstatt']);
        $this->counters('gas', ['m_a' => self::monthly('2026-01', '2026-09', 90), 'm_b' => self::monthly('2026-01', '2026-09', 30)]);
        foreach (['m_a', 'm_b'] as $id) {
            $this->contracts->create('gas', ['meter_id' => $id, 'provider' => 'Gaswerk Musterstadt', 'start' => '2026-01-01',
                'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.0]],
                'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 75.0]]]);
        }
        $report = $this->tool('get_yearly_report', ['year' => 2026]);
        self::assertSame(14, $report['utilities'][0]['price_missing_days'] ?? null);
        self::assertSame(14, self::row($this->tool('get_consumption', ['utility' => 'gas', 'granularity' => 'year'])['rows'], '2026')['price_missing_days'] ?? null);
    }

    /** Gegenprobe: ein Jahr mit einem Monat ganz ohne Preis bleibt ohne Betrag (`price_missing`, keine Tage). */
    public function testAYearWithAMonthWithoutAnyPriceStaysWithoutAmount(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-03-15', 'ct_per_kwh' => 11.0]]]]);
        $y = self::row($this->tool('get_consumption', ['utility' => 'gas', 'granularity' => 'year'])['rows'], '2026');
        self::assertSame([true, false, false], [$y['price_missing'] ?? false, isset($y['cost']), isset($y['price_missing_days'])]);
    }

    /**
     * Tage ohne Verbrauch fehlt kein Betrag: Stand 0 am 01.03. und am 15.03., dann 90 m³ bis 01.04.; Preis ab 15.03.
     * Der Verbrauch fällt nur an Tagen mit Preis an: kein Kennzeichen (900 kWh × 0,11 € = 99,00 € plus Grundpreis).
     */
    public function testDaysWithoutConsumptionMissNoAmount(): void
    {
        $this->gas([['start' => '2026-03-01', 'working_prices' => [['from' => '2026-03-15', 'ct_per_kwh' => 11.0]]]],
            [['2026-03-01', 0.0], ['2026-03-15', 0.0], ['2026-04-01', 90.0], ['2026-05-01', 180.0]]);
        $m = $this->months();
        self::assertArrayNotHasKey('price_missing', $m['2026-03']);
        self::assertArrayNotHasKey('price_missing_days', $m['2026-03']);
        self::assertSame(99.0, (float)$m['2026-03']['kwh_cost']);
    }

    /**
     * Tage ohne Vertrag zählen nicht als „Preis fehlt“: Vertrag ohne Arbeitspreis bis 15.03. ohne Verlängerung, danach
     * keiner. An allen Vertragstagen mit Verbrauch fehlt der Preis: `price_missing` wie bisher, keine Tage.
     */
    public function testDaysWithoutAContractDoNotCount(): void
    {
        $this->gas([['start' => '2026-01-01', 'end' => '2026-03-15', 'auto_renews' => false, 'working_prices' => []]]);
        $m = $this->months();
        self::assertTrue($m['2026-03']['price_missing'] ?? false);
        self::assertArrayNotHasKey('price_missing_days', $m['2026-03']);
    }

    /**
     * Gruppenvertrag mit Preisen je Zählwerk: HT 29 ct ab 01.01., NT 19 ct erst ab 15.04.2026 (kein allgemeiner Preis).
     * April: NT ohne Preis 01. bis 14. (14 Tage), HT ganz mit Preis. Das Zählwerk NT und die Gruppe nennen 14 Tage; die
     * Gruppe zählt den Monat mit: HT 140 × 0,29 + NT 60 × 16 / 30 × 0,19 = 40,60 + 6,08 = 46,68 €.
     */
    public function testAGroupMemberWithAPriceFromThe15th(): void
    {
        $this->meters('strom', ['m_ht' => 'Hochtarif', 'm_nt' => 'Niedertarif'],
            ['m_ht' => ['meter_group_id' => 'g_duo', 'obis' => '1.8.1'], 'm_nt' => ['meter_group_id' => 'g_duo', 'obis' => '1.8.2']]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_duo', 'name' => 'Doppeltarif', 'created_at' => '2025-12-01']]);
        $this->counters('strom', ['m_ht' => self::monthly('2026-01', '2026-09', 140), 'm_nt' => self::monthly('2026-01', '2026-09', 60)]);
        $this->store->write('strom/contracts.json', [['id' => 'c_duo', 'meter_id' => null, 'meter_group_id' => 'g_duo', 'provider' => 'Stadtwerke Musterstadt',
            'tariff_name' => 'Zwei', 'start' => '2026-01-01', 'end' => null, 'auto_renews' => true, 'notes' => '', 'working_prices' => [],
            'working_prices_by_meter' => ['m_ht' => [['from' => '2026-01-01', 'ct_per_kwh' => 29.0]], 'm_nt' => [['from' => '2026-04-15', 'ct_per_kwh' => 19.0]]],
            'base_prices' => [], 'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 50.0]], 'bonuses' => [], 'special_payments' => [], 'is_shadow' => false]]);
        $nt = [];
        foreach ($this->consumption->forMeter('strom', $this->meters->get('strom', 'm_nt'), null, self::DAY) as $r) $nt[$r['ym']] = $r;
        self::assertSame(14, $nt['2026-04']['price_missing_days'] ?? null, 'Zählwerk NT: Preis je Mitglied');
        self::assertTrue($nt['2026-03']['price_missing'] ?? false, 'März ganz ohne NT-Preis');
        $g = [];
        foreach ($this->consumption->forMeter('strom', $this->meters->groupTarget('strom', 'g_duo'), null, self::DAY) as $r) $g[$r['ym']] = $r;
        self::assertSame([14, 46.68], [$g['2026-04']['price_missing_days'] ?? null, round((float)$g['2026-04']['cost'], 2)]);
        self::assertArrayNotHasKey('price_missing', $g['2026-04']);
    }

    /** Ein Preis ab dem Ersten: kein Feld, wie bisher. */
    public function testAPriceFromTheFirstLeavesNoField(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 11.0]]]]);
        foreach ($this->months() as $ym => $r) {
            self::assertArrayNotHasKey('price_missing', $r, $ym);
            self::assertArrayNotHasKey('price_missing_days', $r, $ym);
        }
    }

    /**
     * Wasser wie Strom und Gas: Trinkwasser 2,00 € je m³ ab 15.06.2026; 9 m³ je Monat. Juni: ohne Preis 01. bis 14.
     * (14 Tage), 9 × 16 / 30 = 4,8 m³ × 2,00 € = 9,60 € Trinkwasser.
     */
    public function testWaterCountsTheDaysToo(): void
    {
        $this->meters('wasser', ['m_w' => 'Keller']);
        $this->counters('wasser', ['m_w' => self::monthly('2026-01', '2026-09', 9)]);
        $this->contracts->create('wasser', ['meter_id' => 'm_w', 'provider' => 'Wasserwerk Musterstadt', 'start' => '2026-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2026-06-15', 'ct_per_m3' => 200.0]], 'base_prices' => []],
            'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 20.0]]]);
        $m = [];
        foreach ($this->consumption->forMeter('wasser', $this->meters->get('wasser', 'm_w'), null, self::DAY) as $r) $m[$r['ym']] = $r;
        self::assertTrue($m['2026-05']['price_missing'] ?? false);
        self::assertArrayNotHasKey('price_missing', $m['2026-06']);
        self::assertSame(14, $m['2026-06']['price_missing_days'] ?? null);
        self::assertEqualsWithDelta(9.6, (float)$m['2026-06']['cost'], 0.005);
    }
}
