<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ScenarioStages;
use Energietracker\Tests\Support\WorkshopHouseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#145) — Zähler einer Gruppe rechnen in der Werkstatt wie ein einzelner Zähler mit demselben Verbrauch: der Grundpreis
 * des gemeinsamen Vertrags zählt in „heute“, und eine neue Heizung ersetzt die ganze Gruppe.
 */
#[CoversClass(ScenarioStages::class)]
final class WorkshopGroupTest extends WorkshopHouseTestCase
{
    /** Gas 9,5 ct und 14 € im Monat, Strom 33 ct und 11 €; das Gas an einem Zähler oder 60/40 an zwei Zählwerken einer Gruppe. */
    private function gasHouse(bool $grouped): void
    {
        if ($grouped) {
            $this->group('gas', 'g_gas', 'Gas im Haus');
            $this->meter('gas', 'm_gas_a', 5.0, 5.0, 0.6, ['meter_group_id' => 'g_gas']);
            $this->meter('gas', 'm_gas_b', 5.0, 5.0, 0.4, ['meter_group_id' => 'g_gas']);
        } else $this->meter('gas', 'm_gas', 5.0, 5.0);
        $this->contract('gas', $grouped ? 'g_gas' : 'm_gas', 9.5, 14.0);
        $this->meter('strom', 'm_strom', 9.0);
        $this->contract('strom', 'm_strom', 33.0, 11.0);
        $this->wire();
    }

    private const DISTRICT = ['invest' => ['heating' => 'district', 'district_ct' => 13, 'district_base_eur_month' => 25], 'costs' => ['district_eur' => 12000]];

    public function testAGasGroupIsOneMeterTodayWithANewHeatingAndInTheSearch(): void
    {
        $search = ['search' => ['budget_eur' => 40000, 'allow' => ['heat_pump' => true, 'hybrid' => true, 'district' => true, 'pv' => true, 'pv_max_kwp' => 5]],
            'costs' => ['heat_pump_eur' => 24000, 'hybrid_eur' => 11000, 'district_eur' => 12000], 'invest' => ['district_ct' => 7, 'district_base_eur_month' => 10, 'feed_in_ct' => 7.5]];
        $r = [];
        foreach ([false, true] as $grouped) {
            $this->rebuild(); $this->gasHouse($grouped);
            $r[] = [$this->ask([]), $this->ask(self::DISTRICT), $this->ask($search)];
        }
        [[$one, $newOne, $foundOne], [$two, $newTwo, $foundTwo]] = $r;
        // heute: ein Energieträger mit dem Namen der Gruppe, Menge × 9,5 ct + 12 × 14 €
        self::assertSame(['gas', 'strom'], array_column($two['carriers'], 'key'));
        self::assertSame(['g_gas', 'Gas im Haus'], [$two['carriers'][0]['meter_id'], $two['carriers'][0]['name']]);
        $gas = self::carrier($two['stages']['today'], 'gas');
        self::assertEqualsWithDelta($gas['qty'] * 0.095 + 12 * 14, $gas['eur_year'], 0.05);
        self::assertEqualsWithDelta(self::carrier($one['stages']['today'], 'gas')['eur_year'], $gas['eur_year'], 0.2, 'heute wie ein Zähler');
        // neue Heizung: das ganze Gas fällt weg, Geld wie an einem Zähler
        self::assertSame(0.0, self::carrier($newTwo['stages']['invested'], 'gas')['qty']);
        self::assertEqualsWithDelta($newOne['stages']['invested']['eur_year'], $newTwo['stages']['invested']['eur_year'], 0.3);
        self::assertEqualsWithDelta($newOne['money']['plus_eur'], $newTwo['money']['plus_eur'], 6.0, 'Plus nach 20 Jahren');
        // Suche: dieselben Vorschläge, dieselben Beträge
        self::assertNotSame([], $foundOne['search']['proposals']);
        self::assertSame(array_column($foundOne['search']['proposals'], 'choice'), array_column($foundTwo['search']['proposals'], 'choice'));
        foreach ($foundOne['search']['proposals'] as $i => $p) self::assertEqualsWithDelta($p['plus_eur'], $foundTwo['search']['proposals'][$i]['plus_eur'], 6.0);
        self::assertEqualsWithDelta($one['heating']['load_kw'], $two['heating']['load_kw'], 0.1, 'Heizlast des ganzen Hauses');
    }

    /** Wärmepumpe mit HT und NT am eigenen Zählpunkt: einmal, mit dem Grundpreis der Gruppe und je Zählwerk seinem Preis. */
    public function testAHeatPumpWithTwoRegistersKeepsItsBasePrice(): void
    {
        $this->meter('strom', 'm_haus', 9.0);
        $this->contract('strom', 'm_haus', 33.0, 11.0);
        $this->group('strom', 'g_wp', 'Wärmepumpe');
        foreach (['m_wp_ht' => 0.7, 'm_wp_nt' => 0.3] as $id => $share) $this->meter('strom', $id, 2.0, 1.5, $share, ['meter_group_id' => 'g_wp', 'role' => 'heat_pump']);
        $this->contract('strom', 'g_wp', 25.0, 8.0, ['working_prices_by_meter' => ['m_wp_ht' => [['from' => '2023-06-01', 'ct_per_kwh' => 26.0]], 'm_wp_nt' => [['from' => '2023-06-01', 'ct_per_kwh' => 21.0]]]]);
        $this->wire();
        $r = $this->ask(['saving' => ['p14a' => true, 'hot_water_pct' => 10], 'p14a' => ['ap_ct' => 9.0]]);
        self::assertSame(['strom', 'strom_heat_pump', 'strom_p14a'], array_column($r['carriers'], 'key'), 'ein Energieträger statt zweier Zählwerke');
        self::assertSame([], $r['uncounted']);
        $c = self::carrier($r['stages']['today'], 'strom_heat_pump');
        // Hand: 0,7 × 26 + 0,3 × 21 = 24,5 ct, dazu 12 × 8 €
        self::assertEqualsWithDelta($c['qty'] * 0.245 + 12 * 8, $c['eur_year'], 0.1);
        // § 14a: das Gerät ist die Gruppe, seine Menge die der Werkstatt nach dem Sparen
        $d = $r['p14a']['saved']['devices'][0];
        self::assertSame(['g_wp', 'heat_pump', true, 'model'], [$d['id'], $d['role'], $d['own_point'], $d['kwh_basis']]);
        self::assertEqualsWithDelta(self::carrier($r['stages']['saved'], 'strom_heat_pump')['qty'], $d['kwh'], 0.2);
    }

    /** Zählwerke mit verschiedenen Aufgaben bleiben getrennt; der gemeinsame Grundpreis zählt genau einmal. */
    public function testAContractSharedByDifferentDevicesCountsItsBasePriceOnce(): void
    {
        $this->group('strom', 'g_alles');
        $this->meter('strom', 'm_haus', 9.0, 0.0, 1.0, ['meter_group_id' => 'g_alles']);
        $this->meter('strom', 'm_auto', 5.0, 0.0, 1.0, ['meter_group_id' => 'g_alles', 'role' => 'ev_charger']);
        $this->contract('strom', 'g_alles', 30.0, 10.0);
        $this->wire();
        $t = $this->ask([])['stages']['today'];
        self::assertSame(['strom', 'strom_ev_charger'], array_column($t['by_carrier'], 'key'));
        self::assertEqualsWithDelta(array_sum(array_column($t['by_carrier'], 'qty')) * 0.30 + 12 * 10, $t['eur_year'], 0.1);
    }

    /**
     * Eine Gruppe ohne gemeinsamen Vertrag: jeder Zähler hat seinen eigenen. Hand: 9 kWh × 31 ct + 4 kWh × 36 ct am Tag, dazu
     * 12 × (10 + 7) €. Die Prognose der Gruppe ist die Summe der Prognosen ihrer Zähler, „heute“ der Werkstatt ebenso.
     */
    public function testAGroupWithoutASharedContractIsTheSumOfItsMeters(): void
    {
        $this->group('strom', 'g_strom');
        $this->meter('strom', 'm_eg', 9.0, 0.0, 1.0, ['meter_group_id' => 'g_strom']);
        $this->meter('strom', 'm_og', 4.0, 0.0, 1.0, ['meter_group_id' => 'g_strom']);
        $this->contract('strom', 'm_eg', 31.0, 10.0);
        $this->contract('strom', 'm_og', 36.0, 7.0);
        $this->wire();
        $hand = 365 * (9 * 0.31 + 4 * 0.36) + 12 * 17;
        $sum = fn(string $id) => array_sum(array_column($this->consumption->atDate(self::TODAY, fn() => $this->forecast->forMeter('strom', $this->meters->target('strom', $id), ['forecast_months' => 12]))['forecast'], 'cost_estimated'));
        self::assertEqualsWithDelta($hand, $sum('g_strom'), 0.5, 'Prognose der Gruppe');
        self::assertEqualsWithDelta($sum('m_eg') + $sum('m_og'), $sum('g_strom'), 0.1, 'Gruppe = Summe der Zähler');
        $t = $this->ask([])['stages']['today'];
        self::assertSame(['strom'], array_column($t['by_carrier'], 'key'));
        self::assertEqualsWithDelta($hand, $t['eur_year'], 0.5, 'Werkstatt heute');
        $w = $this->svc->compute(['utility' => 'strom', 'meter_id' => 'g_strom'], self::TODAY)['totals']['base'];
        self::assertEqualsWithDelta($t['eur_year'], $w['cost'], 0.05, 'Werkstatt je Zähler');
    }

    /** Dahinter dasselbe: HT und NT einer Wärmepumpe hinter dem Hausanschluss, je Zählwerk ein eigener Vertrag. */
    public function testSubmetersOfAGroupWithTheirOwnContractsKeepTheirBasePrices(): void
    {
        $this->group('strom', 'g_wp');
        $this->meter('strom', 'm_haus', 15.0);
        $this->meter('strom', 'm_wp_ht', 4.0, 0.0, 1.0, ['meter_group_id' => 'g_wp', 'role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        $this->meter('strom', 'm_wp_nt', 2.0, 0.0, 1.0, ['meter_group_id' => 'g_wp', 'role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        $this->contract('strom', 'm_haus', 33.0, 11.0);
        $this->contract('strom', 'm_wp_ht', 26.0, 6.0);
        $this->contract('strom', 'm_wp_nt', 20.0, 5.0);
        $this->wire();
        $t = $this->ask([])['stages']['today'];
        // Hand: Haus (15 − 6) × 33 ct + 12 × 11 €, Wärmepumpe 4 × 26 ct + 2 × 20 ct + 12 × 11 €
        self::assertEqualsWithDelta(365 * 9 * 0.33 + 132, self::carrier($t, 'strom')['eur_year'], 0.5);
        self::assertEqualsWithDelta(365 * (4 * 0.26 + 2 * 0.20) + 132, self::carrier($t, 'strom_heat_pump')['eur_year'], 0.5);
    }

    /**
     * Hauptzähler und Subzähler in einer Gruppe, je eigener Vertrag: Der Hauptzähler rechnet den Rest, der Subzähler seine Menge.
     * Hand: (15 − 6) kWh × 33 ct + 6 kWh × 26 ct am Tag, dazu 12 × (11 + 6) €.
     */
    public function testAGroupWithAMainMeterAndItsSubmeterCountsBothContracts(): void
    {
        $this->group('strom', 'g_alles');
        $this->meter('strom', 'm_haus', 15.0, 0.0, 1.0, ['meter_group_id' => 'g_alles']);
        $this->meter('strom', 'm_wp', 6.0, 0.0, 1.0, ['meter_group_id' => 'g_alles', 'role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        $this->contract('strom', 'm_haus', 33.0, 11.0);
        $this->contract('strom', 'm_wp', 26.0, 6.0);
        $this->wire();
        $sum = fn(string $id) => array_sum(array_column($this->consumption->atDate(self::TODAY, fn() => $this->forecast->forMeter('strom', $this->meters->target('strom', $id), ['forecast_months' => 12]))['forecast'], 'cost_estimated'));
        self::assertEqualsWithDelta(365 * (9 * 0.33 + 6 * 0.26) + 12 * 17, $sum('g_alles'), 0.5, 'Prognose der Gruppe');
        self::assertEqualsWithDelta($sum('m_haus') + $sum('m_wp'), $sum('g_alles'), 0.1, 'Gruppe = Summe der Zähler');
    }

    /** Der Hausanschluss mit HT und NT neben einer Einliegerwohnung: gewählt wird die Gruppe, nicht nur ihr erstes Zählwerk. */
    public function testTheHouseConnectionIsTheGroupNextToAnotherFlat(): void
    {
        $this->group('strom', 'g_haus', 'Haus');
        $this->meter('strom', 'm_ht', 9.0, 0.0, 0.7, ['meter_group_id' => 'g_haus']);
        $this->meter('strom', 'm_nt', 9.0, 0.0, 0.3, ['meter_group_id' => 'g_haus']);
        $this->meter('strom', 'm_einlieger', 4.0);
        $this->contract('strom', 'g_haus', 32.0, 12.0);
        $this->contract('strom', 'm_einlieger', 34.0, 9.0);
        $this->wire();
        $r = $this->ask([]);
        $c = self::carrier($r['stages']['today'], 'strom');
        self::assertEqualsWithDelta(9 * 365, $c['qty'], 5.0);
        self::assertEqualsWithDelta($c['qty'] * 0.32 + 12 * 12, $c['eur_year'], 0.1);
        self::assertSame(['m_einlieger'], array_column($r['uncounted'], 'meter_id'));
    }
}
