<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\ComparableMonths;
use Energietracker\Services\DynamicTariffService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\MarketPriceService;
use Energietracker\Services\TariffComparisonService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#134) — „Zwilling“: Ein Angebot mit den Preisen des heutigen Vertrags kostet in jedem Vergleich gleich viel, also
 * 0 € Unterschied in der Karte „Lohnt sich ein dynamischer Tarif?“, im Rückblick und bei „Wechsel prüfen“.
 *
 * Haushalt (erfunden): 300 kWh je Monat von Januar 2025 bis Februar 2026, 30 ct und 12 € im Monat, also 102 € je Monat.
 * Stichtag 10.03.2026, die Karte rechnet März 2025 bis Februar 2026. Dynamischer Zwilling: Börse 10 ct × 1,19 + 18,1 ct
 * Aufschlag = 30 ct, 12 € im Monat, Messsystem 0 €.
 */
#[CoversClass(ComparableMonths::class)]
#[CoversClass(DynamicTariffService::class)]
#[CoversClass(TariffComparisonService::class)]
#[CoversClass(TariffSwitchService::class)]
final class SameSidesComparisonTest extends ServiceTestCase
{
    private const TODAY = '2026-03-10';
    /** Monatszeilen sind auf Cent und 0,1 kWh gerundet: je Monat höchstens so viel Rest. */
    private const PER_MONTH = 0.02;

    private const PRICES = ['working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]],
                            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]]];

    private MarketPriceService $market;
    private FlexibilityService $flex;
    private string $power = '';

    protected function setUp(): void
    {
        parent::setUp();
        $intervals = new IntervalService($this->store, $this->settings);
        $this->market = new MarketPriceService($this->store, $this->i18n, null, $intervals);
        $this->flex = new FlexibilityService($intervals, $this->meters, $this->contracts);
        $yms = [];
        for ($i = 0; $i < 15; $i++) $yms[] = date('Y-m', (int)strtotime("2025-01-01 +$i months"));
        $this->market->importCsv(implode("\n", array_map(fn($ym) => "$ym;100", $yms)));
        $this->power = $this->household('strom', 300.0);
    }

    /** Ein Zähler mit gleicher Menge je Monat, abgelesen am Monatsersten, ab `$from`. */
    private function household(string $utility, float $perMonth, string $from = '2025-01-01'): string
    {
        $id = $this->setMeterDevices($utility, [['id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        for ($m = 0; $m <= 14; $m++) {
            $d = date('Y-m-d', (int)strtotime("2025-01-01 +$m months"));
            if ($d >= substr($from, 0, 7) . '-01') $rows[] = ['date' => max($d, $from), 'counter' => 1000 + $perMonth * $m, 'device_id' => 'd1'];
        }
        $this->setReadings($utility, $id, $rows);
        return $id;
    }

    private function contract(array $c, string $utility = 'strom'): array
    {
        return $this->contracts->create($utility, $c + ['meter_id' => $utility === 'strom' ? $this->power : null, 'provider' => 'Heute', 'start' => '2025-01-01'] + self::PRICES);
    }

    /** Beide Zwillinge: dieselben Preise fest und dynamisch, ohne Angabe von Modul 1 (davon weiß ein Angebot nichts). */
    private function twins(array $target = [], float $ct = 30.0): void
    {
        $target = $target ?: ['meter_id' => $this->power];
        $this->contracts->create('strom', $target + ['is_shadow' => true, 'shadow_label' => 'Fest', 'provider' => 'Zwilling', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => $ct]], 'base_prices' => self::PRICES['base_prices']]);
        $this->contracts->create('strom', $target + ['is_shadow' => true, 'shadow_label' => 'Dynamisch', 'provider' => 'Zwilling', 'start' => '2025-01-01',
            'price_model' => 'dynamic', 'dynamic' => ['markup_ct_per_kwh' => $ct - 11.9, 'base_eur_month' => 12, 'vat_pct' => 19, 'metering_eur_year' => 0]]);
    }

    private function card(?string $id = null): array
    {
        return (new DynamicTariffService($this->consumption, $this->contracts, $this->meters, $this->market, $this->flex, $this->settings))
            ->check($id ?? $this->power, self::TODAY)['offers'][0];
    }

    /** @return array<string,array<string,mixed>> Zeilen des Rückblicks nach Name */
    private function retro(?string $id = null, string $utility = 'strom', ?int $year = null): array
    {
        return array_column((new TariffComparisonService($this->consumption, $this->contracts, $this->meters, $this->i18n, $this->market, $this->flex))
            ->compare($utility, $id ?? $this->power, $year)['rows'], null, 'label');
    }

    /** @return array<string,array<string,mixed>> Kandidaten von „Wechsel prüfen“ nach Name, die Referenz unter `heute` */
    private function switch(?string $id = null, string $utility = 'strom'): array
    {
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $r = (new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n, $this->market))->analyze($utility, $id ?? $this->power, ['today' => self::TODAY]);
        $out = [];
        foreach ($r['candidates'] as $c) $out[$c['is_reference'] ? 'heute' : $c['label']] = $c;
        return $out;
    }

    /**
     * Karte und Rückblick: 0 € über genau `$months` bzw. `$retroMonths` voll abgerechnete Monate.
     *
     * @param list<string> $without Monate der Karte ohne vollen Vergleichsbetrag
     */
    private function assertTwinIsEven(int $months, int $retroMonths, array $without = [], ?string $id = null): void
    {
        $o = $this->card($id);
        self::assertSame($without, $o['no_real_months']);
        self::assertSame($months, $o['totals']['months']);
        self::assertEqualsWithDelta(0.0, $o['totals']['delta_eur'], self::PER_MONTH * $months, 'Karte');
        $rows = $this->retro($id);
        foreach (['Fest', 'Dynamisch'] as $l) {
            self::assertEqualsWithDelta(0.0, $rows[$l]['vs_real_eur'], self::PER_MONTH * $retroMonths, "Rückblick $l");
            self::assertSame($retroMonths, $rows[$l]['vs_real_months'], "Rückblick $l");
            self::assertSame(14, $rows[$l]['months_covered'], 'das Angebot gilt weiter für den ganzen Zeitraum');
        }
    }

    private function assertSwitchIsEven(?string $id = null, string $utility = 'strom', array $labels = ['Fest', 'Dynamisch']): void
    {
        $c = $this->switch($id, $utility);
        foreach ($labels as $l) {
            self::assertEqualsWithDelta(0.0, $c[$l]['vs_reference_year1_eur'], 0.05, "Wechsel prüfen $l, Jahr 1");
            self::assertEqualsWithDelta(0.0, $c[$l]['vs_reference_year2_eur'], 0.05, "Wechsel prüfen $l, Jahr 2");
        }
    }

    /** Die Doku verspricht genau das, was hier gerechnet wird (Marke `same-sides`, DE und EN). */
    public function testTheDocsPromiseTheSame(): void
    {
        foreach (['docs/' => ['auf beiden Seiten gleich', 'kostet deshalb überall gleich viel', 'am Angebot musst du Modul 1 nicht eintragen'],
                  'docs/en/' => ['equally on both sides', 'therefore costs the same everywhere', 'you do not have to enter module 1 on the offer']] as $dir => $claims) {
            $md = (string)file_get_contents(__DIR__ . "/../../../{$dir}verstehen/02-strom.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: same-sides \(SameSidesComparisonTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $dir);
            $text = str_replace('**', '', (string)preg_replace('/\s+/u', ' ', $m[1]));
            foreach ($claims as $c) self::assertStringContainsString($c, $text, $dir);
        }
    }

    // ── Modul 1 (§ 14a) ─────────────────────────────────────────────────

    /** Von Hand: 14 × 102 − 14 × 12,50 = 1.253 €; Angebot gleich. Bis v3.15.0 stand es 175 € (Karte: 150 €) teurer da. */
    public function testWithModule1(): void
    {
        $this->contract(['grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 150.0]]]);
        $this->twins();
        $this->assertTwinIsEven(12, 14);
        $this->assertSwitchIsEven();
        self::assertEqualsWithDelta(1253.0, $this->retro()['Fest']['total_eur'], 0.1);
        $t = $this->card()['totals'];
        self::assertEqualsWithDelta(1074.0, $t['real_eur'], 0.1, 'Hand: 12 × 89,50 €');
        self::assertEqualsWithDelta(1074.0, $t['dynamic_eur'], 0.1);
        // zwölf Monate ab dem Wechsel: 3.600 kWh × 30 ct + 144 − 150
        self::assertEqualsWithDelta(1074.0, $this->switch()['heute']['year1_eur'], 15.0);
    }

    /** 2 ct je kWh billiger bleibt billiger: 14 × 300 × 2 ct = 84 € im Rückblick, auch mit Modul 1. */
    public function testACheaperOfferStaysCheaperWithModule1(): void
    {
        $this->contract(['grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 150.0]]]);
        $this->twins([], 28.0);
        self::assertEqualsWithDelta(-84.0, $this->retro()['Fest']['vs_real_eur'], 0.1);
        self::assertEqualsWithDelta(-72.0, $this->card()['totals']['delta_eur'], 0.1, 'Hand: 12 × 6 €');
        $s = $this->switch();
        self::assertEqualsWithDelta(-0.02 * $s['Fest']['consumption'], $s['Fest']['vs_reference_year1_eur'], 0.1);
    }

    /** Modul 1 ab dem 16.09. mitten im Monat: beide Seiten bekommen dieselben 15 Tage. */
    public function testModule1BeginsWithinAMonth(): void
    {
        $this->contract(['grid_reduction' => [['from' => '2025-09-16', 'eur_per_year' => 144.0]]]);
        $this->twins();
        $this->assertTwinIsEven(12, 14);
        // Hand: Oktober bis Februar 5 × 12 € und im September 12 € × 15/30 = 66 €
        self::assertEqualsWithDelta(14 * 102.0 - 66.0, $this->retro()['Fest']['total_eur'], 0.1);
    }

    // ── Beginn, Ende, Lücke, Monate ohne Vertrag ────────────────────────

    /** Vertrag ab dem 16.04.: Januar bis März ohne, April nur zum Teil; mit Modul 1 zeigte die Karte bis v3.15.0 +144 €. */
    public function testContractBeginsWithinAMonth(): void
    {
        $this->contract(['start' => '2025-04-16', 'grid_reduction' => [['from' => '2025-04-16', 'eur_per_year' => 144.0]]]);
        $this->twins();
        $this->assertTwinIsEven(10, 10, ['2025-03', '2025-04']);
        $this->assertSwitchIsEven();
        // Summe wie bisher über den ganzen Zeitraum: 14 × 102 €, Modul 1 ab dem Vertragsbeginn 10 × 12 € + 12 € × 15/30
        self::assertEqualsWithDelta(14 * 102.0 - 126.0, $this->retro()['Fest']['total_eur'], 0.1);
    }

    /** Einzug: Auch die Ablesungen beginnen am 16.04. */
    public function testMovingInWithinAMonth(): void
    {
        $this->household('strom', 300.0, '2025-04-16');
        $this->contract(['start' => '2025-04-16']);
        $this->twins();
        $o = $this->card();
        self::assertSame(['2025-04'], $o['no_real_months']);
        self::assertSame(10, $o['totals']['months']);
        self::assertEqualsWithDelta(0.0, $o['totals']['delta_eur'], 0.2);
        self::assertSame(10, $this->retro()['Fest']['vs_real_months']);
        self::assertEqualsWithDelta(0.0, $this->retro()['Fest']['vs_real_eur'], 0.2);
    }

    /** Vertragsende am 19.10. ohne Verlängerung und ohne Folge: Oktober bis Februar zählen nicht. */
    public function testContractEndsWithinAMonth(): void
    {
        $this->contract(['end' => '2025-10-19', 'auto_renews' => false]);
        $this->twins();
        $this->assertTwinIsEven(7, 9, ['2025-10', '2025-11', '2025-12', '2026-01', '2026-02']);
    }

    /** Zehn Tage ohne Vertrag zwischen zweien: Die Zeile nennt keinen Vertragstag, die Tage stehen in den Teilen. */
    public function testGapBetweenTwoContracts(): void
    {
        $this->contract(['end' => '2025-08-10', 'auto_renews' => false]);
        $this->contract(['start' => '2025-08-21']);
        $this->twins();
        $this->assertTwinIsEven(11, 13, ['2025-08']);
    }

    /** Ohne Lücke gewechselt: Der Monat mit beiden Verträgen ist ganz abgerechnet und zählt. */
    public function testChangeOfContractWithoutAGapCounts(): void
    {
        $this->contract(['end' => '2025-08-10', 'auto_renews' => false]);
        $this->contract(['start' => '2025-08-11', 'grid_reduction' => [['from' => '2025-08-11', 'eur_per_year' => 120.0]]]);
        $this->twins();
        $this->assertTwinIsEven(12, 14);
    }

    /** Ein beendeter Vertrag, der ohne Kündigung weiterläuft, rechnet weiter: Alle Monate zählen. */
    public function testARenewedContractCounts(): void
    {
        $this->contract(['end' => '2025-10-19']);
        $this->twins();
        $this->assertTwinIsEven(12, 14);
    }

    /**
     * Ablesungen ab Januar, Vertrag erst ab dem 01.06.: Der Rückblick stellte die fünf Monate davor mit 0 € Rechnung gegen
     * das volle Angebot, 5 × 102 = 510 € „teurer“.
     */
    public function testMonthsWithoutAContract(): void
    {
        $this->contract(['start' => '2025-06-01']);
        $this->twins();
        $this->assertTwinIsEven(9, 9, ['2025-03', '2025-04', '2025-05']);
        $row = $this->retro()['Fest'];
        self::assertEqualsWithDelta(14 * 102.0, $row['total_eur'], 0.1, 'die Summe bleibt der ganze Zeitraum');
        self::assertEqualsWithDelta(0.0, $row['vs_real_pct'], 0.05);
    }

    /** Ganz ohne Vertrag: kein Unterschied statt eines falschen, die Zeile bleibt mit ihrer Summe stehen. */
    public function testWithoutAnyContractThereIsNoDifference(): void
    {
        $this->twins();
        $row = $this->retro()['Fest'];
        self::assertNull($row['vs_real_eur']);
        self::assertNull($row['vs_real_pct']);
        self::assertSame(0, $row['vs_real_months']);
        self::assertEqualsWithDelta(14 * 102.0, $row['total_eur'], 0.1);
        self::assertNull($this->card()['totals']);
        self::assertSame(12, $this->card()['counts']['no_real']);
    }

    /** Fehlt an einem Teil der Tage der Arbeitspreis, ist der Monat nicht ganz abgerechnet. */
    public function testAMonthWithAPriceForOnlySomeDaysDoesNotCount(): void
    {
        $this->contract(['working_prices' => [['from' => '2025-05-11', 'ct_per_kwh' => 30.0]]]);
        $this->twins();
        $this->assertTwinIsEven(9, 9, ['2025-03', '2025-04', '2025-05']);
    }

    /** Die Zeile eines echten Vertrags vergleicht sich mit sich selbst, über alle ihre Monate. */
    public function testTheRowOfTheContractItself(): void
    {
        $this->contract(['start' => '2025-04-16', 'tariff_name' => 'Basis']);
        $row = $this->retro()['Heute Basis'];
        self::assertSame(0.0, $row['vs_real_eur']);
        self::assertSame($row['months_covered'], $row['vs_real_months']);
    }

    // ── Gruppen (HT und NT) ─────────────────────────────────────────────

    /** Zwei Zählwerke, je Monat 200 und 100 kWh; `$group` false: ohne Gruppenvertrag. */
    private function registers(): string
    {
        $meters = []; $rows = [];
        foreach (['m_ht' => 200.0, 'm_nt' => 100.0] as $id => $q) {
            $meters[] = ['id' => $id, 'name' => strtoupper(substr($id, 2)), 'icon' => '', 'created_at' => '2025-01-01', 'active' => true, 'notes' => '',
                'meter_group_id' => 'g_dt', 'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
                    'removed_on' => null, 'final_counter' => null, 'reason' => null]]];
            for ($m = 0; $m <= 14; $m++) {
                $rows[] = ['id' => "r_{$id}_$m", 'meter_id' => $id, 'date' => date('Y-m-d', (int)strtotime("2025-01-01 +$m months")), 'counter' => $q * $m,
                    'device_id' => "d_$id", 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            }
        }
        $this->store->write('strom/meters.json', $meters);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2025-01-01']]);
        $this->store->write('strom/readings.json', $rows);
        return 'g_dt';
    }

    /** HT 33 ct und NT 24 ct, 2 : 1 gemischt 30 ct; Grundpreis und Modul 1 zählen einmal, nicht je Zählwerk. */
    public function testGroupContractWithModule1(): void
    {
        $g = $this->registers();
        $byMeter = ['m_ht' => [['from' => '2025-01-01', 'ct_per_kwh' => 33.0]], 'm_nt' => [['from' => '2025-01-01', 'ct_per_kwh' => 24.0]]];
        $this->contracts->create('strom', ['meter_group_id' => $g, 'provider' => 'Heute', 'start' => '2025-01-01', 'working_prices_by_meter' => $byMeter,
            'grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 150.0]]] + self::PRICES);
        $this->twins(['meter_group_id' => $g]);
        $this->assertTwinIsEven(12, 14, [], $g);
        $this->assertSwitchIsEven($g);
        self::assertEqualsWithDelta(14 * 89.5, $this->retro($g)['Fest']['total_eur'], 0.2);
    }

    /** Beginn mitten im Monat und zehn Tage Lücke: Die Tage der Teile einer Gruppe sagen nichts, es zählen die Verträge. */
    public function testGroupContractWithAGapAndAPartialMonth(): void
    {
        $g = $this->registers();
        $c = ['meter_group_id' => $g, 'provider' => 'Heute'] + self::PRICES;
        $this->contracts->create('strom', ['start' => '2025-04-16', 'end' => '2025-08-10', 'auto_renews' => false] + $c);
        $this->contracts->create('strom', ['start' => '2025-08-21'] + $c);
        $this->twins(['meter_group_id' => $g]);
        $this->assertTwinIsEven(9, 9, ['2025-03', '2025-04', '2025-08'], $g);
    }

    /**
     * Jedes Zählwerk mit eigenem Vertrag, das zweite erst ab dem 16.06.: Der Juni ist nur zur Hälfte abgerechnet, obwohl
     * beide Teile zusammen mehr Tage nennen, als der Monat hat. Modul 1 steht am zweiten Vertrag.
     */
    public function testGroupOfTwoContractsNeedsBothRegisters(): void
    {
        $g = $this->registers();
        $this->contracts->create('strom', ['meter_id' => 'm_ht', 'provider' => 'Heute', 'start' => '2025-01-01', 'working_prices' => self::PRICES['working_prices'],
            'base_prices' => self::PRICES['base_prices']]);
        $this->contracts->create('strom', ['meter_id' => 'm_nt', 'provider' => 'Heute', 'start' => '2025-06-16', 'working_prices' => self::PRICES['working_prices'],
            'grid_reduction' => [['from' => '2025-06-16', 'eur_per_year' => 120.0]]]);
        $this->twins(['meter_group_id' => $g]);
        $this->assertTwinIsEven(8, 8, ['2025-03', '2025-04', '2025-05', '2025-06'], $g);
    }

    /** Angebot nur für NT: Grundpreis und Modul 1 des Gruppenvertrags stehen in der Rechnung bei HT, also nicht am Angebot. */
    public function testAnOfferForTheSecondRegisterCarriesNoSharedFixedCosts(): void
    {
        $g = $this->registers();
        $this->contracts->create('strom', ['meter_group_id' => $g, 'provider' => 'Heute', 'start' => '2025-01-01',
            'grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 150.0]]] + self::PRICES);
        $this->contracts->create('strom', ['meter_id' => 'm_nt', 'is_shadow' => true, 'shadow_label' => 'NT', 'provider' => 'Zwilling', 'start' => '2025-01-01',
            'working_prices' => self::PRICES['working_prices']]);
        $row = $this->retro('m_nt')['NT'];
        self::assertSame(14, $row['vs_real_months']);
        self::assertEqualsWithDelta(0.0, $row['vs_real_eur'], 0.2);
        self::assertEqualsWithDelta(14 * 30.0, $row['total_eur'], 0.2);
    }

    // ── Fernwärme: Leistungs- und Messpreis ─────────────────────────────

    /**
     * 900 kWh je Monat, 11 ct, 6 €, 8 kW × 45 €, Messpreis 84 €: 99 + 6 + 30 + 7 = 142 € je Monat. Ein Angebot mit denselben
     * Preisen kostet gleich viel, auch wenn es Leistungs- und Messpreis nicht nennt (bis v3.15.0: 37 € je Monat billiger).
     */
    public function testDistrictHeatingWithCapacityAndMeteringPrice(): void
    {
        $id = $this->household('fernwaerme', 900.0);
        $basis = ['meter_id' => $id, 'start' => '2025-01-01', 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 11.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 6.0]]];
        $fixed = ['capacity_kw' => 8, 'capacity_prices' => [['from' => '2025-01-01', 'eur_per_kw_year' => 45.0]],
            'metering_prices' => [['from' => '2025-01-01', 'eur_per_year' => 84.0]]];
        $this->contracts->create('fernwaerme', ['provider' => 'Heute'] + $basis + $fixed);
        $offer = ['is_shadow' => true, 'provider' => 'Angebot'];
        $this->contracts->create('fernwaerme', $offer + ['shadow_label' => 'Gleich'] + $basis + $fixed);
        $this->contracts->create('fernwaerme', $offer + ['shadow_label' => 'Ohne Angabe'] + $basis);
        $this->contracts->create('fernwaerme', $offer + ['shadow_label' => 'Doppelt', 'capacity_prices' => [['from' => '2025-01-01', 'eur_per_kw_year' => 90.0]]] + $basis + $fixed);

        $rows = $this->retro($id, 'fernwaerme');
        foreach (['Gleich', 'Ohne Angabe'] as $l) {
            self::assertEqualsWithDelta(0.0, $rows[$l]['vs_real_eur'], 0.2, "Rückblick $l");
            self::assertEqualsWithDelta(14 * 142.0, $rows[$l]['total_eur'], 0.2, "Rückblick $l");
        }
        self::assertEqualsWithDelta(14 * 30.0, $rows['Doppelt']['vs_real_eur'], 0.2, 'Hand: 8 kW × 45 € mehr im Jahr = 30 € je Monat');

        $this->assertSwitchIsEven($id, 'fernwaerme', ['Gleich', 'Ohne Angabe']);
        $s = $this->switch($id, 'fernwaerme');
        self::assertEqualsWithDelta($s['heute']['consumption'] * 0.11 + 12 * 43.0, $s['heute']['year1_eur'], 0.1, 'Leistungs- und Messpreis stehen auf beiden Seiten');
        self::assertEqualsWithDelta(360.0, $s['Doppelt']['vs_reference_year1_eur'], 0.05);
        self::assertEqualsWithDelta(360.0, $s['Doppelt']['vs_reference_year2_eur'], 0.05);
        self::assertEqualsWithDelta(12 * 43.0 + 0.9 * $s['heute']['consumption'] * 0.11, $s['heute']['sensitivity']['low'], 0.2, 'feste Kosten hängen nicht am Verbrauch');
    }

    /** @return array<string,array{0:string}> Beispielhaushalte und die zwei unordentlichen Haushalte der Tests */
    public static function households(): array
    {
        $root = __DIR__ . '/../../../';
        $out = [];
        foreach ([...(glob($root . 'demo-data/personas/*.json') ?: []), $root . 'demo-data/energietracker-demo-backup.json', $root . 'demo-data/demohaus/energietracker.json',
                  $root . 'tests/fixtures/messy-household/household.json', $root . 'tests/fixtures/edge-household/household.json'] as $f) {
            $out[basename($f) === 'household.json' ? basename(dirname($f)) : basename($f, '.json')] = [$f];
        }
        return $out;
    }

    /**
     * Jeder Vertrag, der ein Kalenderjahr allein abrechnet, als Angebot mit denselben Preisen: 0 € im Rückblick dieses Jahrs; der
     * heutige Vertrag dazu 0 € bei „Wechsel prüfen“. Ohne Verträge mit einer Preisstufe mitten im Monat (die Rechnung teilt sie
     * nach Tagen, der Rückblick nimmt für ein Angebot den Preis des Monatsersten) und mit Preisen je Zählwerk (Mischpreis).
     */
    #[DataProvider('households')]
    public function testEveryContractOfTheExampleHouseholdsAsAnOffer(string $file): void
    {
        $data = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (isset($data['backup_version'])) {
            (new BackupService($this->store, $this->i18n))->import($data, false, true);
        } else {
            $this->store->write('settings.json', $data['settings']);
            foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
            foreach ($data['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        }
        $years = 0;
        foreach (['strom', 'gas', 'fernwaerme', 'pv_einspeisung'] as $u) {
            $targets = $this->meters->list($u);
            foreach ($this->meters->listGroups($u) as $g) $targets[] = $this->meters->groupTarget($u, (string)$g['id']);
            foreach ($targets as $m) {
                $id = (string)$m['id'];
                $rows = $this->consumption->forMeter($u, $m);
                $real = array_values(array_filter($this->contracts->list($u, $id), fn($c) => empty($c['is_shadow']) && empty($c['working_prices_by_meter'])
                    && array_filter([...array_column((array)($c['working_prices'] ?? []), 'from'), ...array_column((array)($c['base_prices'] ?? []), 'from')],
                        fn($d) => substr((string)$d, 8) !== '01' && $d !== $c['start']) === []));
                foreach ($real as $c) {
                    $by = [];
                    foreach ($rows as $r) $by[$r['year']][] = ($r['contract_id'] ?? null) === $c['id'] && empty($r['contract_parts']) && empty($r['contract_from']) && empty($r['price_missing']) && empty($r['price_missing_days']);
                    $own = array_keys(array_filter($by, fn($l) => !in_array(false, $l, true)));
                    if ($own === []) continue;
                    // ohne Modul 1 am Angebot: davon weiß es nichts
                    $twin = ['id' => 'c_zwilling', 'is_shadow' => true, 'shadow_label' => 'Zwilling'] + array_diff_key($c, ['grid_reduction' => 1]);
                    $before = $this->store->read("$u/contracts.json", []);
                    $this->store->write("$u/contracts.json", [...$before, $twin]);
                    foreach ($own as $y) {
                        $row = $this->retro($id, $u, (int)$y)['Zwilling'];
                        self::assertSame(count($by[$y]), $row['vs_real_months'], "$u $id $y");
                        self::assertEqualsWithDelta(0.0, $row['vs_real_eur'], 0.03 * count($by[$y]), "$u $id $y");
                        $years++;
                    }
                    $s = $this->switch($id, $u);
                    if (isset($s['heute'], $s['Zwilling']) && $s['heute']['contract_id'] === $c['id'] && ($s['heute']['chain_length'] ?? 0) === 1) {
                        self::assertEqualsWithDelta(0.0, $s['Zwilling']['vs_reference_year2_eur'], 0.05, "Wechsel prüfen $u $id");
                    }
                    $this->store->write("$u/contracts.json", $before);
                }
            }
        }
        self::assertGreaterThan(0, $years, 'mindestens ein Jahr verglichen');
    }

    /** „Wechsel prüfen“ mit Folgevertrag: Je Monat gelten die festen Kosten des Vertrags, der dann läuft, auf beiden Seiten. */
    public function testSwitchFollowsTheContractThatRunsInEachMonth(): void
    {
        $id = $this->household('fernwaerme', 900.0);
        $basis = ['meter_id' => $id, 'provider' => 'Heute', 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 11.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 6.0]]];
        $met = fn(float $eur) => ['metering_prices' => [['from' => '2025-01-01', 'eur_per_year' => $eur]]];
        $this->contracts->create('fernwaerme', ['start' => '2025-01-01', 'end' => '2026-06-15'] + $basis + $met(120.0));
        $this->contracts->create('fernwaerme', ['start' => '2026-06-16', 'end' => '2027-06-30'] + $basis + $met(240.0));
        $this->contracts->create('fernwaerme', ['start' => '2025-01-01', 'is_shadow' => true, 'shadow_label' => 'Ohne Angabe'] + $basis);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $r = (new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n))
            ->analyze('fernwaerme', $id, ['today' => self::TODAY, 'switch_date' => '2026-06-01']);
        [$now, $offer] = $r['candidates'];
        self::assertEqualsWithDelta(0.0, $offer['vs_reference_year1_eur'], 0.05);
        $june = $now['monthly'][0];
        self::assertSame('2026-06', $june['ym']);
        self::assertEqualsWithDelta($june['consumption'] * 0.11 + 6 + 15.0, $june['cost'], 0.02, 'Hand: 15 Tage 10 €, 15 Tage 20 € im Monat = 15 €');
        self::assertEqualsWithDelta($june['cost'], $offer['monthly'][0]['cost'], 0.011);
    }
}
