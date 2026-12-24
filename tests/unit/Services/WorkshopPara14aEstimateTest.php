<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\FlexibilityService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\Para14aService;
use Energietracker\Services\WorkshopPara14a;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (W4, Punkt 6) — die Naht aus b3b (Para14aService::$heatPumpEstimate) mit der Schätzung von K1-2: Wärmepumpe ohne
 * eigenen Zähler in einem Haus mit „Heizung mit Strom“, Heizanteil am Hausanschluss aus dem Sommer (L-K12 F1 B), von Hand.
 *
 * Erfundener Haushalt, Stichtag 15.12.2026, gemessenes Jahr 2025, Ablesungen am Monatsersten. Verbrauch je Monat
 * (Bezug + selbst genutzte Sonne): 900, 800, 700, 500, 350, 300, 310, 310, 330, 500, 700, 850 kWh.
 *   Grundlast je Tag = Mittel aus Juni bis August = (300/30 + 310/31 + 310/31) / 3 = 10 kWh
 *   Wärmepumpe je Monat = Verbrauch − 10 × Tage: 590, 520, 390, 200, 40, 0, 0, 0, 30, 190, 400, 540 → **2.900 kWh**
 *   untere Grenze (Grundlast × 1,5 = 15 kWh je Tag): 435, 380, 235, 50, 0, 0, 0, 0, 0, 35, 250, 385 → **1.770 kWh**
 * Karte, neuer Zählpunkt ohne PV (wie b3b, Punkt 3): 0,0760886 × 2.900 − 194 − 151,40 = 220,65694 − 345,40 = **−124,74 €**.
 *
 * Mit PV: Sonne selbst genutzt 40, 70, 500, 150, 180, 190, 190, 180, 140, 110, 60, 35 kWh (Erzeugung − Einspeisung), Bezug
 * 860, 730, 200, 350, 170, 110, 120, 130, 190, 390, 640, 815 kWh (Summe gleich wie oben).
 *   Netzbezug oben, Sonne zuerst für den Haushalt: Σ min(Wärmepumpe, Bezug) = 2.900 − 390 + min(390, 200) = **2.710 kWh**
 *   Netzbezug unten, alle Sonne für die Wärmepumpe: Σ max(0, untere Grenze − Sonne) = 395 + 310 + 0 + … + 190 + 350 = **1.245 kWh**
 *   Kaskade: 0,0760886 × 2.710 − 194 − 151,40 = 206,200106 − 345,40 = **−139,20 €**
 *   daneben: ganzer Strom 2.900 kWh, Sonne 190 kWh × (30 − 8,2) ct = 41,42 €; 220,65694 − 194 − 41,42 − 151,40 = **−166,16 €**
 */
#[CoversClass(WorkshopPara14a::class)]
#[CoversClass(Para14aService::class)]
final class WorkshopPara14aEstimateTest extends ServiceTestCase
{
    private const TODAY = '2026-12-15';
    private const USE = [900, 800, 700, 500, 350, 300, 310, 310, 330, 500, 700, 850];
    private const SUN = [40, 70, 500, 150, 180, 190, 190, 180, 140, 110, 60, 35];
    private const FEED = [10, 30, 80, 150, 220, 260, 260, 220, 160, 90, 20, 5];

    private static function meter(string $id, ?string $role): array
    {
        return ['id' => $id, 'name' => $id, 'icon' => '', 'created_at' => '2024-01-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => "d_$id", 'serial' => "S-$id", 'installed_on' => '2024-01-01', 'initial_counter' => 1000.0,
                           'removed_on' => null, 'final_counter' => null, 'reason' => null]]] + ($role !== null ? ['role' => $role] : []);
    }

    /** Ablesungen am Monatsersten 2025 und am 01.01.2026 aus den Mengen je Monat. @param list<float|int> $months */
    private function monthly(string $utility, string $id, array $months): void
    {
        $rows = []; $c = 1000.0;
        foreach ($months as $i => $q) {
            $rows[] = ['id' => "r_{$id}_$i", 'meter_id' => $id, 'date' => sprintf('2025-%02d-01', $i + 1), 'counter' => $c, 'device_id' => "d_$id"];
            $c += $q;
        }
        $rows[] = ['id' => "r_{$id}_12", 'meter_id' => $id, 'date' => '2026-01-01', 'counter' => $c, 'device_id' => "d_$id"];
        $this->store->write("$utility/readings.json", $rows);
    }

    private function house(bool $pv): void
    {
        $this->settings->set(['active_utilities' => $pv ? ['strom', 'pv_einspeisung', 'pv_erzeugung'] : ['strom'],
            'waerme_energietraeger' => 'strom', 'setup_equipment' => ['heat_pump']]);
        $this->store->write('strom/meters.json', [self::meter('m_haus', null)]);
        $grid = $pv ? array_map(fn($u, $s) => $u - $s, self::USE, self::SUN) : self::USE;
        $this->monthly('strom', 'm_haus', $grid);
        $this->contracts->create('strom', ['meter_id' => 'm_haus', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]],
            'grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 151.4]]]);
        if (!$pv) return;
        $this->store->write('pv_erzeugung/meters.json', [self::meter('m_gen', null)]);
        $this->monthly('pv_erzeugung', 'm_gen', array_map(fn($s, $f) => $s + $f, self::SUN, self::FEED));
        $this->store->write('pv_einspeisung/meters.json', [self::meter('m_feed', null)]);
        $this->monthly('pv_einspeisung', 'm_feed', self::FEED);
        $this->contracts->create('pv_einspeisung', ['meter_id' => 'm_feed', 'provider' => 'Netzbetrieb Musterstadt', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 8.2]]]);
    }

    private function estimator(): WorkshopPara14a
    {
        return new WorkshopPara14a($this->consumption, $this->meters, $this->settings);
    }

    private function card(): Para14aService
    {
        $iv = new IntervalService($this->store, $this->settings);
        $w = $this->estimator();
        return new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, new FlexibilityService($iv, $this->meters, $this->contracts),
            $iv, null, fn(array $m, int $y, string $t): ?array => $w->estimate($m, $y, $t));
    }

    public function testHeatShareFromTheSummerByHand(): void
    {
        $this->house(false);
        $e = $this->estimator()->estimate($this->meters->list('strom')[0], 2025, self::TODAY);
        self::assertSame(['value' => 2900.0, 'low' => 1770.0, 'high' => 2900.0, 'grid' => null], $e);
    }

    public function testTheCardWithTheEstimateByHand(): void
    {
        $this->house(false);
        $r = $this->card()->evaluate([], self::TODAY);
        $d = $r['devices'][0];
        self::assertSame(['estimate:m_haus', true, false], [$d['id'], $d['estimated'], $d['own_point']]);
        self::assertSame(['value' => 2900.0, 'low' => 1770.0, 'high' => 2900.0, 'year' => 2025, 'basis' => 'estimate'], $r['prefill']['kwh']);
        self::assertSame([2900.0, -124.74], [$r['inputs']['kwh'], $r['result']['advantage_eur']]);
    }

    public function testWithPvTheGridDrawAsARangeSunFirstForTheHousehold(): void
    {
        $this->house(true);
        $e = $this->estimator()->estimate($this->meters->list('strom')[0], 2025, self::TODAY);
        self::assertSame(['value' => 2900.0, 'low' => 1770.0, 'high' => 2900.0, 'grid' => ['value' => 2710.0, 'low' => 1245.0, 'high' => 2710.0]], $e);
        // Kaskade (Vorgabe): Netzbezug mit Spanne, die Sonne deckte 190 kWh
        $r = $this->card()->evaluate([], self::TODAY);
        self::assertSame(['value' => 2710.0, 'low' => 1245.0, 'high' => 2710.0, 'year' => 2025, 'basis' => 'estimate_grid', 'consumption_kwh' => 2900.0,
            'grid_kwh' => 2710.0, 'solar_kwh' => 190.0], $r['prefill']['kwh']);
        self::assertSame([2710.0, -139.2], [$r['inputs']['kwh'], $r['result']['advantage_eur']]);
        // daneben: der ganze Strom, dazu der verlorene Eigenverbrauch
        $p = $this->card()->evaluate(['new_point' => 'parallel'], self::TODAY);
        self::assertSame(['estimate', 2900.0, 190.0], [$p['prefill']['kwh']['basis'], $p['inputs']['kwh'], $p['inputs']['solar_kwh']]);
        // der Sonnenstrom der Schätzung trägt seine Herkunft (die Karte sagt dann nicht „aus den Viertelstunden“)
        self::assertSame(['value' => 190.0, 'year' => 2025, 'basis' => 'estimate'], $p['prefill']['solar_kwh']);
        self::assertSame([41.42, -166.16], [$p['result']['self_use_loss_eur'], $p['result']['advantage_eur']]);
    }

    /** Lead F8 A: nur mit Wärmepumpe in der Einrichtung und Heizung mit eigenem Strom; ohne gemessenen Sommer nichts. */
    public function testOnlyAHeatPumpHeatingWithOwnPowerWithAMeasuredSummer(): void
    {
        $this->house(false);
        $m = $this->meters->list('strom')[0];
        $this->settings->set(['waerme_energietraeger' => 'gas']);
        self::assertNull($this->estimator()->estimate($m, 2025, self::TODAY), 'Gasheizung');
        self::assertSame('no_device', $this->card()->evaluate([], self::TODAY)['reason']);
        $this->settings->set(['waerme_energietraeger' => 'strom', 'setup_equipment' => []]);
        self::assertSame('no_device', $this->card()->evaluate([], self::TODAY)['reason'], 'Direktheizung ohne Wärmepumpe in der Einrichtung');
        $this->settings->set(['setup_equipment' => ['heat_pump']]);
        self::assertSame(2900.0, $this->estimator()->estimate($m, 2025, self::TODAY)['value']);
        // Sommer nur verteilt: keine Ablesung am 01.07. und 01.08. (Juni bis August aus einem Abschnitt über drei Monate)
        $this->monthly('strom', 'm_haus', self::USE);
        $rows = $this->store->read('strom/readings.json');
        $this->store->write('strom/readings.json', array_values(array_filter($rows, fn($r) => !in_array($r['date'], ['2025-07-01', '2025-08-01'], true))));
        $this->consumption = $this->freshConsumption();
        self::assertNull($this->estimator()->estimate($m, 2025, self::TODAY), 'ohne gemessenen Sommer keine Grundlast');
        // zwei Ablesungen im Jahr: alles verteilt
        $this->store->write('strom/readings.json', [['id' => 'a', 'meter_id' => 'm_haus', 'date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => 'd_m_haus'],
            ['id' => 'b', 'meter_id' => 'm_haus', 'date' => '2026-01-01', 'counter' => 7550.0, 'device_id' => 'd_m_haus']]);
        $this->consumption = $this->freshConsumption();
        self::assertNull($this->estimator()->estimate($m, 2025, self::TODAY));
        // ein Tag ohne Wert (Ablesungen erst ab Februar)
        $this->monthly('strom', 'm_haus', self::USE);
        $rows = $this->store->read('strom/readings.json');
        $this->store->write('strom/readings.json', array_values(array_filter($rows, fn($r) => $r['date'] !== '2025-01-01')));
        $this->consumption = $this->freshConsumption();
        self::assertNull($this->estimator()->estimate($m, 2025, self::TODAY), 'Januar offen');
    }

    /** Mit PV ohne Erzeugungszähler ist die selbst genutzte Sonne unbekannt: keine Schätzung. */
    public function testPvWithoutGenerationMeterGivesNoEstimate(): void
    {
        $this->house(true);
        $this->store->write('pv_erzeugung/meters.json', []);
        $this->consumption = $this->freshConsumption();
        self::assertNull($this->estimator()->estimate($this->meters->list('strom')[0], 2025, self::TODAY));
    }

    private function freshConsumption(): \Energietracker\Services\ConsumptionService
    {
        return new \Energietracker\Services\ConsumptionService($this->store, $this->meters, $this->readings, $this->contracts, $this->settings, $this->i18n,
            $this->regression, $this->deliveryConsumption);
    }
}
