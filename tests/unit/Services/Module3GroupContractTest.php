<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\FlexibilityInsightService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\Para14aService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#149) — § 14a Modul 3 am Vertrag einer Zählergruppe (HT und NT): Jedes Zählwerk rechnet mit den Zeitfenstern des
 * Gruppenvertrags. Zusage: Zusammen ergibt es dasselbe wie ein einzelner Zähler mit derselben Last.
 *
 * Von Hand (2025, je Viertelstunde 0,1 kWh; Standard 8 ct, 0 bis 6 Uhr 2 ct, 17 bis 20 Uhr 12 ct), NT 0 bis 6 Uhr, HT sonst:
 *   NT je Tag 24 × 0,1 × (8 − 2) ct = 14,4 ct → 52,56 €; HT je Tag 12 × 0,1 × (8 − 12) ct = −4,8 ct → −17,52 €; zusammen 35,04 €
 *   (die Zeitumstellung nimmt im März vier Nachtplätze weg und gibt sie im Oktober zurück).
 */
#[CoversClass(FlexibilityService::class)]
#[CoversClass(FlexibilityInsightService::class)]
#[CoversClass(Para14aService::class)]
final class Module3GroupContractTest extends ServiceTestCase
{
    private const TODAY = '2026-12-15';
    private const TOU = ['standard_ct' => 8, 'windows' => [
        ['quarters' => [1, 2, 3, 4], 'from' => '00:00', 'to' => '06:00', 'ct' => 2],
        ['quarters' => [1, 2, 3, 4], 'from' => '17:00', 'to' => '20:00', 'ct' => 12],
    ]];

    private IntervalService $iv;
    private FlexibilityService $flex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->iv = new IntervalService($this->store, $this->settings);
        $this->flex = new FlexibilityService($this->iv, $this->meters, $this->contracts, $this->consumption);
        $this->store->write('strom/meters.json', []);
        $this->store->write('strom/readings.json', []);
    }

    private function meter(string $id, float $kwh, ?\Closure $kwhAtHour, array $more = []): void
    {
        $all = $this->store->read('strom/meters.json', []);
        $all[] = $more + ['id' => $id, 'name' => $id, 'icon' => '', 'created_at' => '2024-01-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2024-01-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]];
        $this->store->write('strom/meters.json', $all);
        $rows = $this->store->read('strom/readings.json', []);
        foreach (['2025-01-01' => 0.0, '2026-01-01' => $kwh] as $d => $c) $rows[] = ['id' => "r_{$id}_$d", 'meter_id' => $id, 'date' => $d, 'counter' => $c, 'device_id' => "d_$id"];
        $this->store->write('strom/readings.json', $rows);
        if ($kwhAtHour === null) return;
        $start = $this->iv->yearStart(2025); $e = [];
        foreach ($this->iv->localClock(2025)['minute'] as $i => $min) $e[$start + $i * IntervalService::STEP] = $kwhAtHour(intdiv($min, 60));
        $this->iv->mergeEnergy('strom', $id, $e, 'test');
    }

    /** HT und NT einer Gruppe; NT misst nur von 0 bis 6 Uhr. */
    private function registers(string $prefix, string $group, array $more = [], bool $ntSeries = true): void
    {
        $groups = $this->store->read('strom/meter_groups.json', []);
        $groups[] = ['id' => $group, 'name' => $group, 'created_at' => '2024-01-01'];
        $this->store->write('strom/meter_groups.json', $groups);
        $this->meter("{$prefix}_ht", 2628.0, fn(int $h): float => $h >= 6 ? 0.1 : 0.0, ['meter_group_id' => $group] + $more);
        $this->meter("{$prefix}_nt", 876.0, $ntSeries ? fn(int $h): float => $h < 6 ? 0.1 : 0.0 : null, ['meter_group_id' => $group] + $more);
    }

    private function contract(array $target, array $more = [], string $start = '2025-01-01'): void
    {
        $this->contracts->create('strom', $more + $target + ['provider' => 'Netzbetrieb Musterstadt', 'start' => $start,
            'working_prices' => [['from' => $start, 'ct_per_kwh' => 30.0]], 'grid_reduction' => [['from' => $start, 'eur_per_year' => 151.4]]]);
    }

    /** @return array<string,float> Ersparnis je Zählwerk */
    private function savings(): array
    {
        return array_map(fn($r) => (float)$r['total']['saving_eur'], array_column($this->flex->analyze(2025)['module3'], null, 'meter_id'));
    }

    private function card(string $device): array
    {
        return (new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, $this->flex, $this->iv))->evaluate(['device_id' => $device], self::TODAY);
    }

    public function testEachRegisterUsesTheWindowsOfTheGroupContract(): void
    {
        $this->registers('m', 'g_dt');
        $this->contract(['meter_group_id' => 'g_dt'], ['grid_tou' => self::TOU]);
        self::assertEqualsWithDelta(['m_ht' => -17.52, 'm_nt' => 52.56], $this->savings(), 0.005);
        // derselbe Verbrauch an einem Zähler
        $this->meter('m_eins', 3504.0, fn(int $h): float => 0.1);
        $this->contract(['meter_id' => 'm_eins'], ['grid_tou' => self::TOU]);
        self::assertEqualsWithDelta(35.04, $this->savings()['m_eins'], 0.005);
    }

    /** Ein eigener Vertrag des Zählwerks bis Juni, danach der Gruppenvertrag: je Monat gilt der, der am Monatsersten rechnet. */
    public function testTheContractOfTheMonthDecides(): void
    {
        $this->registers('m', 'g_dt');
        $this->contract(['meter_id' => 'm_nt'], ['end' => '2025-06-30', 'auto_renews' => false]);
        $this->contract(['meter_group_id' => 'g_dt'], ['grid_tou' => self::TOU], '2025-07-01');
        self::assertSame(range(7, 12), array_keys($this->flex->gridTouByMonth('m_nt', 2025)));
        self::assertSame([], $this->flex->gridTouByMonth('m_unbekannt', 2025));
    }

    /** Ein Angebot an der Gruppe zählt nicht. */
    public function testAnOfferAtTheGroupDoesNotCount(): void
    {
        $this->registers('m', 'g_dt');
        $this->contract(['meter_group_id' => 'g_dt']);
        $this->contract(['meter_group_id' => 'g_dt'], ['is_shadow' => true, 'shadow_label' => 'Angebot', 'grid_tou' => self::TOU]);
        self::assertSame([], $this->savings());
    }

    /** Die Seite Flexibilität: Zeitfenster als Signal, Hebel je Zählwerk, und „Tarif fehlt“ steht nicht mehr da. */
    public function testTheFlexibilityPageKnowsTheTariff(): void
    {
        $this->registers('m', 'g_wp', ['role' => 'heat_pump']);
        $this->contract(['meter_group_id' => 'g_wp'], ['grid_tou' => self::TOU]);
        $insight = new FlexibilityInsightService($this->iv, $this->meters, $this->contracts, $this->flex, $this->settings);
        $r = $insight->insights(2025, $this->flex->analyze(2025), self::TODAY);
        self::assertNotContains('tariff', $r['missing']);
        self::assertSame('tou', $r['signal']);
        self::assertSame(['m_ht'], array_values(array_unique(array_column(array_filter($r['levers'], fn($l) => $l['signal'] === 'tou'), 'meter_id'))),
            'NT läuft schon ganz im günstigen Fenster, verschieben lässt sich nur HT');
    }

    /** Karte „Modul 1 oder 2?“ am eigenen Zählpunkt der Gruppe: Modul 1 und 3 zusammen 151,40 + 35,04 = 186,44 €. */
    public function testTheCardCountsBothRegistersOfTheDevice(): void
    {
        $this->registers('m', 'g_wp', ['role' => 'heat_pump']);
        $this->contract(['meter_group_id' => 'g_wp'], ['grid_tou' => self::TOU]);
        $r = $this->card('g_wp');
        self::assertSame(['value' => 35.04, 'year' => 2025], $r['prefill']['module3_eur']);
        self::assertSame(186.44, $r['result']['module1_total_eur']);
    }

    /** Hängt die Wallbox hinter HT des Hausanschlusses, zählt der ganze Hausanschluss, nicht nur dieses Zählwerk. */
    public function testBehindAHouseholdGroupBothRegistersCount(): void
    {
        $this->registers('m', 'g_haus');
        $this->meter('m_wb', 500.0, null, ['role' => 'ev_charger', 'parent_meter_id' => 'm_ht']);
        $this->contract(['meter_group_id' => 'g_haus'], ['grid_tou' => self::TOU]);
        self::assertSame(['value' => 35.04, 'year' => 2025], $this->card('m_wb')['prefill']['module3_eur']);
        // angenommen per Schattenvertrag an der Gruppe: dieselben Zählwerke
        $this->contract(['meter_group_id' => 'g_haus'], ['is_shadow' => true, 'shadow_label' => 'Preisblatt', 'grid_tou' => self::TOU]);
        self::assertSame(35.04, $this->card('m_wb')['module3_assumed']['value']);
    }

    /** Fehlen einem Zählwerk die Viertelstunden, gibt es keinen Betrag statt eines halben. */
    public function testWithoutTheSeriesOfOneRegisterThereIsNoHalfAmount(): void
    {
        $this->registers('m', 'g_wp', ['role' => 'heat_pump'], false);
        $this->contract(['meter_group_id' => 'g_wp'], ['grid_tou' => self::TOU]);
        self::assertNull($this->card('g_wp')['prefill']['module3_eur']);
    }
}
