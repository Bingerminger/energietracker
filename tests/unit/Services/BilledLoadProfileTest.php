<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\DynamicTariffService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\MarketPriceService;
use Energietracker\Services\TariffComparisonService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#135) — Der Lastgang eines dynamischen Angebots ist der Verbrauch, den der Vertrag rechnet: ohne die Subzähler mit
 * eigenem Vertrag, bei einer Gruppe die Summe ihrer Zählwerke. Zusage: Dieselbe Last an einem einzelnen Zähler ergibt dasselbe.
 *
 * Erfunden, je Tag (Dezember 2025 bis Februar 2026, ohne Zeitumstellung): Haushalt 10 kWh (8 bis 16 Uhr 0,5 kWh je Stunde, 17 bis 21 Uhr 1,5 kWh je Stunde),
 * Wärmepumpe 15 kWh (0 bis 6 Uhr 2,5 kWh je Stunde). Börse 3 ct (0 bis 6 Uhr), 21 ct (17 bis 21 Uhr), sonst 12 ct.
 *   Haushalt allein   (4 × 12 + 6 × 21) ÷ 10  = 17,4 ct
 *   Wärmepumpe allein                           =  3 ct
 *   ganzes Haus       (174 + 15 × 3) ÷ 25      =  8,76 ct
 *   Monatsmittel      (6 × 3 + 4 × 21 + 14 × 12) ÷ 24 = 11,25 ct
 */
#[CoversClass(FlexibilityService::class)]
#[CoversClass(DynamicTariffService::class)]
#[CoversClass(TariffComparisonService::class)]
final class BilledLoadProfileTest extends ServiceTestCase
{
    private const TODAY = '2026-03-10';
    private const MONTHS = ['2025-12', '2026-01', '2026-02'];

    private IntervalService $intervals;
    private MarketPriceService $market;
    private FlexibilityService $flex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->intervals = new IntervalService($this->store, $this->settings);
        $this->market = new MarketPriceService($this->store, $this->i18n, null, $this->intervals);
        $this->flex = new FlexibilityService($this->intervals, $this->meters, $this->contracts, $this->consumption);
        $this->intervals->mergePrices($this->slots(fn(int $h): float => $h < 6 ? 3.0 : ($h >= 17 && $h < 21 ? 21.0 : 12.0)), 'smard');
        $this->market->importCsv(implode("\n", array_map(fn($ym) => "$ym;112,5", self::MONTHS)));
        $this->store->write('strom/meters.json', []);
        $this->store->write('strom/readings.json', []);
    }

    private static function house(int $h): float { return $h >= 17 && $h < 21 ? 1.5 : ($h >= 8 && $h < 16 ? 0.5 : 0.0); }
    private static function pump(int $h): float { return $h < 6 ? 2.5 : 0.0; }

    /** @return array<int,float> Viertelstunden von Dezember bis Februar nach der Stunde der Ortszeit */
    private function slots(callable $perHour, float $factor = 1.0): array
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $out = [];
        $end = (new \DateTimeImmutable('2026-03-01 00:00', $tz))->getTimestamp();
        for ($t = (new \DateTimeImmutable('2025-12-01 00:00', $tz))->getTimestamp(); $t < $end; $t += 900) {
            $out[$t] = $perHour((int)(new \DateTimeImmutable('@' . $t))->setTimezone($tz)->format('G')) * $factor;
        }
        return $out;
    }

    /**
     * Ein Stromzähler mit gleicher Menge je Tag, abgelesen am Monatsersten, auf Wunsch mit Viertelstunden.
     *
     * @param array<string,mixed> $more Felder des Zählers
     */
    private function meter(string $id, float $perDay, ?callable $perHour, array $more = []): string
    {
        $all = $this->store->read('strom/meters.json', []);
        $all[] = $more + ['id' => $id, 'name' => ucfirst(substr($id, 2)), 'icon' => '', 'created_at' => '2025-12-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2025-12-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]];
        $this->store->write('strom/meters.json', $all);
        $rows = $this->store->read('strom/readings.json', []);
        foreach (['2025-12-01' => 0, '2026-01-01' => 31, '2026-02-01' => 62, '2026-03-01' => 90] as $d => $days) {
            $rows[] = ['id' => "r_{$id}_$days", 'meter_id' => $id, 'date' => $d, 'counter' => $perDay * $days, 'device_id' => "d_$id",
                'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write('strom/readings.json', $rows);
        // je Viertelstunde ein Viertel der Stunde
        if ($perHour !== null) $this->intervals->mergeEnergy('strom', $id, $this->slots($perHour, 0.25), 'test');
        return $id;
    }

    /** @param array<string,mixed> $target `meter_id` oder `meter_group_id` */
    private function contract(array $target, string $start = '2025-12-01', array $more = []): void
    {
        $this->contracts->create('strom', $more + $target + ['provider' => 'Muster', 'start' => $start,
            'working_prices' => [['from' => $start, 'ct_per_kwh' => 32.0]], 'base_prices' => [['from' => $start, 'eur_per_month' => 9.0]]]);
    }

    private function dynamic(array $target): void
    {
        $this->contracts->create('strom', $target + ['provider' => 'Muster', 'start' => '2025-12-01', 'is_shadow' => true, 'shadow_label' => 'Dynamisch',
            'price_model' => 'dynamic', 'dynamic' => ['markup_ct_per_kwh' => 13, 'base_eur_month' => 11, 'vat_pct' => 19, 'metering_eur_year' => 0]]);
    }

    private function check(string $id, ?FlexibilityService $flex = null): array
    {
        return (new DynamicTariffService($this->consumption, $this->contracts, $this->meters, $this->market, $flex ?? $this->flex, $this->settings))->check($id, self::TODAY);
    }

    private function retro(string $id): array
    {
        $rows = (new TariffComparisonService($this->consumption, $this->contracts, $this->meters, $this->i18n, $this->market, $this->flex))->compare('strom', $id)['rows'];
        return array_values(array_filter($rows, fn($r) => $r['is_shadow']))[0];
    }

    /** @return array<string,float> Börsenpreis je Monat laut Karte */
    private function spots(array $check): array
    {
        return array_column($check['offers'][0]['months'], 'spot_ct', 'ym');
    }

    /** Karte und Rückblick des Ziels wie die eines einzelnen Zählers mit derselben Last. */
    private function assertLikeASingleMeter(string $target, string $single): void
    {
        $a = $this->check($target)['offers'][0]; $b = $this->check($single)['offers'][0];
        self::assertSame(3, $a['counts']['own']);
        self::assertSame($b['profile'], $a['profile']);
        foreach (['months', 'kwh', 'real_eur', 'dynamic_eur', 'delta_eur', 'delta_eur_low', 'delta_eur_high'] as $k) {
            self::assertEqualsWithDelta($b['totals'][$k], $a['totals'][$k], 0.05, "Karte $k");
        }
        $a = $this->retro($target); $b = $this->retro($single);
        self::assertSame(3, $a['dynamic_profile_months']);
        foreach (['consumption', 'total_eur', 'vs_real_eur'] as $k) self::assertEqualsWithDelta($b[$k], $a[$k], 0.05, "Rückblick $k");
    }

    /** Die Doku verspricht genau das, was hier gerechnet wird (Marke `billed-load-profile`, DE und EN). */
    public function testTheDocsPromiseTheSame(): void
    {
        foreach (['docs/' => ['den der Vertrag rechnet', 'an den Tagen, an denen dieser Vertrag gilt', 'Fehlen sie am Subzähler, rechnet der Monat mit dem Monatsmittel', 'zählt die Summe ihrer Viertelstunden'],
                  'docs/en/' => ['the contract bills', 'on the days that contract applies', 'If the sub-meter has none, the month uses the monthly average', 'the sum of their quarter hours counts']] as $dir => $claims) {
            $md = (string)file_get_contents(__DIR__ . "/../../../{$dir}anleitungen/flexibilitaet.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: billed-load-profile \(BilledLoadProfileTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $dir);
            $text = str_replace('**', '', (string)preg_replace('/\s+/u', ' ', $m[1]));
            foreach ($claims as $c) self::assertStringContainsString($c, $text, $dir);
        }
    }

    // ── Subzähler mit eigenem Vertrag ───────────────────────────────────

    /** Von Hand: 90 Tage × 10 kWh = 900 kWh × (17,4 × 1,19 + 13) ct + 33 € = 336,35 €; Rechnung 315 €: kostet 21,35 € mehr. */
    public function testHouseholdWithAHeatPumpBehindIt(): void
    {
        $this->meter('m_haus', 25.0, fn($h) => self::house($h) + self::pump($h));
        $this->meter('m_wp', 15.0, self::pump(...), ['role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        $this->meter('m_allein', 10.0, self::house(...));
        foreach (['m_haus', 'm_wp', 'm_allein'] as $id) $this->contract(['meter_id' => $id]);
        foreach (['m_haus', 'm_allein'] as $id) $this->dynamic(['meter_id' => $id]);
        self::assertSame(array_fill_keys(self::MONTHS, 17.4), $this->spots($this->check('m_haus')));
        $t = $this->check('m_haus')['offers'][0]['totals'];
        self::assertEqualsWithDelta(336.35, $t['dynamic_eur'], 0.02);
        self::assertEqualsWithDelta(21.35, $t['delta_eur'], 0.02);
        $this->assertLikeASingleMeter('m_haus', 'm_allein');
    }

    /** Kaskade: Der vordere Zähler misst alles, der Haushalt dahinter hat seinen eigenen Vertrag, der vordere rechnet die Wärmepumpe. */
    public function testCascadeWithTheHeatPumpInFront(): void
    {
        $this->meter('m_vorn', 25.0, fn($h) => self::house($h) + self::pump($h), ['role' => 'heat_pump']);
        $this->meter('m_haushalt', 10.0, self::house(...), ['parent_meter_id' => 'm_vorn']);
        $this->meter('m_allein', 15.0, self::pump(...));
        foreach (['m_vorn', 'm_haushalt', 'm_allein'] as $id) $this->contract(['meter_id' => $id]);
        foreach (['m_vorn', 'm_allein'] as $id) $this->dynamic(['meter_id' => $id]);
        self::assertSame(array_fill_keys(self::MONTHS, 3.0), $this->spots($this->check('m_vorn')));
        $this->assertLikeASingleMeter('m_vorn', 'm_allein');
    }

    /**
     * Ohne Viertelstunden der Wärmepumpe ist der Lastgang des Haushalts nicht bekannt: Monatsmittel mit Spanne statt des
     * Tagesverlaufs vom ganzen Haus, und die Karte nennt den Zähler, der fehlt.
     */
    public function testSubmeterWithoutQuarterHoursGivesTheMonthlyMeanWithARange(): void
    {
        $this->meter('m_haus', 25.0, fn($h) => self::house($h) + self::pump($h));
        $this->meter('m_wp', 15.0, null, ['role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        foreach (['m_haus', 'm_wp'] as $id) $this->contract(['meter_id' => $id]);
        $this->dynamic(['meter_id' => 'm_haus']);
        $r = $this->check('m_haus');
        $o = $r['offers'][0];
        self::assertSame(['own' => 0, 'month_mean' => 3, 'previous_year' => 0, 'missing' => 0, 'no_real' => 0], $o['counts']);
        self::assertSame(array_fill_keys(self::MONTHS, 11.25), $this->spots($r));
        self::assertSame('shapes', $o['profile']);
        self::assertGreaterThan($o['totals']['delta_eur_low'], $o['totals']['delta_eur_high'], 'eine Spanne');
        self::assertSame([['id' => 'm_wp', 'name' => 'Wp']], $r['series_missing']);
        self::assertSame([], $r['load_months'], 'Preise laden hilft hier nicht');
        self::assertSame(0, $this->retro('m_haus')['dynamic_profile_months']);
    }

    /**
     * Der Subzähler rechnet erst ab dem 17.01. nach eigenem Vertrag: Dezember das ganze Haus, Februar der Rest, im Januar 16
     * Tage so und 15 Tage so: (16 × 219 + 15 × 174) ÷ (16 × 25 + 15 × 10) = 6.114 ÷ 550 = 11,1164 ct.
     */
    public function testTheContractOfTheSubmeterBeginsWithinTheYear(): void
    {
        $this->meter('m_haus', 25.0, fn($h) => self::house($h) + self::pump($h));
        $this->meter('m_wp', 15.0, self::pump(...), ['role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        $this->contract(['meter_id' => 'm_haus']);
        $this->contract(['meter_id' => 'm_wp'], '2026-01-17');
        $this->dynamic(['meter_id' => 'm_haus']);
        $r = $this->check('m_haus');
        self::assertEqualsWithDelta(8.76, $this->spots($r)['2025-12'], 0.001);
        self::assertEqualsWithDelta(11.116, $this->spots($r)['2026-01'], 0.001);
        self::assertEqualsWithDelta(17.4, $this->spots($r)['2026-02'], 0.001);
        self::assertEqualsWithDelta(550.0, array_column($r['offers'][0]['months'], 'kwh', 'ym')['2026-01'], 0.05, 'dieselbe Menge wie die Rechnung');
    }

    /** Fehlt die Reihe des Subzählers, zählt sie nur dort, wo sein Vertrag gilt: Der Dezember bleibt der eigene Lastgang. */
    public function testAMissingSeriesMattersOnlyWhileTheContractRuns(): void
    {
        $this->meter('m_haus', 25.0, fn($h) => self::house($h) + self::pump($h));
        $this->meter('m_wp', 15.0, null, ['role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        $this->contract(['meter_id' => 'm_haus']);
        $this->contract(['meter_id' => 'm_wp'], '2026-01-17');
        $this->dynamic(['meter_id' => 'm_haus']);
        $by = array_column($this->check('m_haus')['offers'][0]['months'], 'basis', 'ym');
        self::assertSame(['2025-12' => 'own', '2026-01' => 'month_mean', '2026-02' => 'month_mean'], $by);
    }

    /** Ohne eigenen Vertrag schlüsselt ein Subzähler nur auf: Der Vertrag rechnet alles, auch im Lastgang. */
    public function testASubmeterWithoutAContractChangesNothing(): void
    {
        $this->meter('m_haus', 25.0, fn($h) => self::house($h) + self::pump($h));
        $this->meter('m_wp', 15.0, null, ['role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        $this->contract(['meter_id' => 'm_haus']);
        $this->dynamic(['meter_id' => 'm_haus']);
        self::assertSame(array_fill_keys(self::MONTHS, 8.76), $this->spots($this->check('m_haus')));
        self::assertSame([], $this->check('m_haus')['series_missing']);
    }

    /** Mit Sonne misst der Hausanschluss mittags weniger als der Subzähler: die Viertelstunde zählt 0, nie weniger. */
    public function testAQuarterHourNeverCountsBelowZero(): void
    {
        // Haushalt 8 bis 16 Uhr aus der Sonne: am Hausanschluss 0, die Wärmepumpe läuft mittags mit 0,25 kWh je Stunde
        $this->meter('m_haus', 6.0, fn($h) => $h >= 17 && $h < 21 ? 1.0 : ($h < 4 ? 0.5 : 0.0));
        $this->meter('m_wp', 3.0, fn($h) => $h < 4 ? 0.25 : ($h >= 10 && $h < 18 ? 0.25 : 0.0), ['parent_meter_id' => 'm_haus']);
        foreach (['m_haus', 'm_wp'] as $id) $this->contract(['meter_id' => $id]);
        $this->dynamic(['meter_id' => 'm_haus']);
        // Hand: 0 bis 4 Uhr 4 × 0,25 kWh × 3 ct; 17 bis 18 Uhr 0,75 und 18 bis 21 Uhr 3 kWh × 21 ct; mittags 0
        self::assertEqualsWithDelta((1.0 * 3 + 3.75 * 21) / 4.75, $this->spots($this->check('m_haus'))['2026-02'], 0.001);
    }

    // ── Gruppe (HT und NT) ──────────────────────────────────────────────

    private function registers(bool $ntSeries = true): string
    {
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2025-12-01']]);
        $this->meter('m_ht', 10.0, self::house(...), ['meter_group_id' => 'g_dt', 'metering_device' => 'imsys']);
        $this->meter('m_nt', 15.0, $ntSeries ? self::pump(...) : null, ['meter_group_id' => 'g_dt', 'metering_device' => 'imsys']);
        $this->contract(['meter_group_id' => 'g_dt']);
        $this->contracts->create('strom', ['meter_group_id' => 'g_dt', 'provider' => 'Muster', 'start' => '2025-12-01', 'is_shadow' => true, 'shadow_label' => 'Dynamisch',
            'price_model' => 'dynamic', 'dynamic' => ['markup_ct_per_kwh' => 13, 'base_eur_month' => 11, 'vat_pct' => 19]]);
        return 'g_dt';
    }

    /** Die Viertelstunden stehen je Zählwerk, der Vertrag an der Gruppe: Ihr Lastgang ist die Summe. */
    public function testAGroupUsesTheQuarterHoursOfItsRegisters(): void
    {
        $g = $this->registers();
        $this->meter('m_allein', 25.0, fn($h) => self::house($h) + self::pump($h), ['metering_device' => 'imsys']);
        $this->contract(['meter_id' => 'm_allein']);
        $this->contracts->create('strom', ['meter_id' => 'm_allein', 'provider' => 'Muster', 'start' => '2025-12-01', 'is_shadow' => true, 'shadow_label' => 'Dynamisch',
            'price_model' => 'dynamic', 'dynamic' => ['markup_ct_per_kwh' => 13, 'base_eur_month' => 11, 'vat_pct' => 19]]);
        self::assertSame(array_fill_keys(self::MONTHS, 8.76), $this->spots($this->check($g)));
        $this->assertLikeASingleMeter($g, 'm_allein');
        // dasselbe Gerät an allen Zählwerken ist das Gerät der Gruppe: kein Messsystem dazu
        $m = $this->check($g)['metering'];
        self::assertSame(['imsys', 0.0, 0.0], [$m['device'], $m['extra_eur_year'], $m['one_off_eur']]);
    }

    /** Fehlt einem Zählwerk die Reihe, ist der Lastgang der Gruppe nicht bekannt. */
    public function testAGroupNeedsEveryRegister(): void
    {
        $r = $this->check($this->registers(false));
        self::assertSame(3, $r['offers'][0]['counts']['month_mean']);
        self::assertSame([['id' => 'm_nt', 'name' => 'Nt']], $r['series_missing']);
    }

    /** Verschiedene Geräte an den Zählwerken: unbekannt wie bisher, mit der Obergrenze für das intelligente Messsystem. */
    public function testAGroupWithDifferentDevicesStaysUnknown(): void
    {
        $g = $this->registers();
        $this->meters->update('strom', 'm_nt', ['metering_device' => 'mme']);
        $m = $this->check($g)['metering'];
        self::assertNull($m['device']);
        self::assertGreaterThan(0.0, $m['extra_eur_year']);
    }

    /** Hinter der Gruppe hängt eine Wallbox mit eigenem Vertrag: Auch die Gruppe rechnet nur den Rest. */
    public function testAGroupWithASubmeterBehindARegister(): void
    {
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2025-12-01']]);
        $this->meter('m_ht', 10.0, self::house(...), ['meter_group_id' => 'g_dt']);
        $this->meter('m_nt', 30.0, fn($h) => 2 * self::pump($h), ['meter_group_id' => 'g_dt']);
        $this->meter('m_wallbox', 15.0, self::pump(...), ['role' => 'ev_charger', 'parent_meter_id' => 'm_nt']);
        $this->contract(['meter_group_id' => 'g_dt']);
        $this->contract(['meter_id' => 'm_wallbox']);
        $this->dynamic(['meter_group_id' => 'g_dt']);
        $r = $this->check('g_dt');
        self::assertSame(array_fill_keys(self::MONTHS, 8.76), $this->spots($r), 'Hand: Haushalt 10 kWh und nachts 30 − 15 kWh');
        self::assertEqualsWithDelta(90 * 25.0, $r['offers'][0]['totals']['kwh'], 0.1);
    }

    /** Ohne den Dienst, der die Verträge der Subzähler kennt, lieber kein Lastgang als der des ganzen Hauses. */
    public function testWithoutTheConsumptionServiceThereIsNoProfileRatherThanAWrongOne(): void
    {
        $this->meter('m_haus', 25.0, fn($h) => self::house($h) + self::pump($h));
        $this->meter('m_wp', 15.0, self::pump(...), ['parent_meter_id' => 'm_haus']);
        $bare = new FlexibilityService($this->intervals, $this->meters, $this->contracts);
        self::assertSame([], $bare->weightedSpot('strom', 'm_haus', '2025-12', '2026-02'));
        self::assertSame(array_fill_keys(self::MONTHS, 3.0), $bare->weightedSpot('strom', 'm_wp', '2025-12', '2026-02'), 'ein einzelner Zähler braucht ihn nicht');
    }
}
