<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\Para14aService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopPara14a;

/**
 * v3.15.1 — ein erfundenes Haus für die Werkstatt, Zähler für Zähler gebaut: drei Jahre Monatsstände mit eigener Physik (Tage und
 * Gradtage), Verträge mit glatten Preisen. Damit lässt sich dasselbe Haus zweimal bauen (ein Zähler oder zwei Zählwerke,
 * eigener Zählpunkt oder dahinter) und von Hand nachrechnen.
 */
abstract class WorkshopHouseTestCase extends ServiceTestCase
{
    protected const TODAY = '2026-06-10';
    private const FROM = '2023-06-01';
    private const UNTIL = '2026-06-01';

    protected ForecastService $forecast;
    protected ScenarioService $svc;
    protected ScenarioHousehold $hh;
    protected ScenarioStages $st;

    /** Monatsmittel der Außentemperatur des erfundenen Orts (°C). */
    private const TEMP = [1 => 0.5, 2 => 1.5, 3 => 5.0, 4 => 9.0, 5 => 13.5, 6 => 17.0, 7 => 18.5, 8 => 18.0, 9 => 14.0, 10 => 9.5, 11 => 4.5, 12 => 1.5];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['gas', 'strom', 'wasser', 'fernwaerme'] as $u) foreach (['meters', 'readings', 'contracts', 'meter_groups'] as $pot) $this->store->write("$u/$pot.json", []);
        $temps = [];
        for ($t = mktime(12, 0, 0, 6, 1, 2022); date('Y-m-d', $t) < self::UNTIL; $t += 86400) {
            $avg = self::TEMP[(int)date('n', $t)] + 3.0 * sin((int)date('z', $t) * 1.7);   // Tage schwanken um das Monatsmittel
            $temps[date('Y-m-d', $t)] = ['avg' => round($avg, 1), 'min' => round($avg - 4, 1), 'max' => round($avg + 4, 1)];
        }
        $this->store->write('temperatures.json', $temps);
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write('settings.json', ['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 1.0]], 'country' => 'DE'] + (array)$this->store->read('settings.json', []));
        $this->wire();
    }

    /** Die Dienste wie src/bootstrap.php; nach jeder Änderung an Zählern oder Verträgen neu (nichts ist gemerkt). */
    protected function wire(): void
    {
        $intervals = new IntervalService($this->store, $this->settings);
        $this->forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($this->forecast, $this->contracts, $this->meters, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n));
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $this->svc = new ScenarioService($this->forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $this->hh = new ScenarioHousehold($this->svc, $this->forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $w = new WorkshopPara14a($this->consumption, $this->meters, $this->settings);
        $p14 = new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, new FlexibilityService($intervals, $this->meters, $this->contracts),
            $intervals, null, fn(array $m, int $y, string $t): ?array => $w->estimate($m, $y, $t));
        $this->st = new ScenarioStages($this->hh, $this->svc, $this->consumption, $this->meters, $this->settings, $intervals, null, $p14);
    }

    /** Heizgradtage (Grenze 15 °C) der Tage [a, b) am erfundenen Ort. */
    private function hdd(string $a, string $b): float
    {
        static $temps = null;
        $temps = $this->store->read('temperatures.json', []);
        $s = 0.0;
        foreach ($temps as $d => $t) if ($d >= $a && $d < $b) $s += max(0.0, 15.0 - (float)$t['avg']);
        return $s;
    }

    /**
     * Ein Zähler mit Monatsständen: je Tag `$perDay` und je Gradtag `$perHdd` (Einheit der Art), mal `$share` (Anteil eines
     * Zählwerks). `$more` sind Felder des Zählers (role, parent_meter_id, meter_group_id, name).
     */
    protected function meter(string $u, string $id, float $perDay, float $perHdd = 0.0, float $share = 1.0, array $more = []): void
    {
        $meters = (array)$this->store->read("$u/meters.json", []);
        $meters[] = $more + ['id' => $id, 'name' => "Zähler $id", 'icon' => '', 'created_at' => self::FROM, 'active' => true, 'notes' => '',
            'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => self::FROM, 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]];
        $this->store->write("$u/meters.json", $meters);
        $rows = (array)$this->store->read("$u/readings.json", []);
        $c = 0.0; $a = self::FROM;
        while (true) {
            $rows[] = ['id' => 'r_' . $id . '_' . str_replace('-', '', $a), 'meter_id' => $id, 'date' => $a, 'counter' => round($c, 4), 'device_id' => "d_$id", 'price_cents' => null,
                'note' => '', 'is_estimated' => false, 'is_future' => false];
            if ($a >= self::UNTIL) break;
            $b = date('Y-m-d', (int)strtotime("$a +1 month"));
            $c += $share * ($perDay * (int)round((strtotime($b) - strtotime($a)) / 86400) + ($perHdd > 0 ? $perHdd * $this->hdd($a, $b) : 0.0));
            $a = $b;
        }
        $this->store->write("$u/readings.json", $rows);
    }

    /** Eine PV aus Monatsständen: `$kwp` × erfundener Ertrag je Monat, davon `$fed` ins Netz (7 ct je kWh). */
    protected function pv(float $kwp, float $fed): void
    {
        $sun = [1 => 25, 2 => 45, 3 => 85, 4 => 115, 5 => 130, 6 => 130, 7 => 130, 8 => 115, 9 => 85, 10 => 50, 11 => 25, 12 => 15];
        foreach (['pv_erzeugung' => 1.0, 'pv_einspeisung' => $fed] as $u => $share) {
            $this->store->write("$u/meters.json", []); $this->store->write("$u/readings.json", []);
            $this->meter($u, "m_$u", 0.0);
            $rows = (array)$this->store->read("$u/readings.json", []); $c = 0.0;
            foreach ($rows as $i => $r) { $rows[$i]['counter'] = round($c, 3); $c += $kwp * $sun[(int)substr((string)$r['date'], 5, 2)] * $share; }
            $this->store->write("$u/readings.json", $rows);
        }
        $this->store->write('pv_einspeisung/contracts.json', [['id' => 'c_pv', 'meter_id' => 'm_pv_einspeisung', 'provider' => 'Netz Musterstadt', 'tariff_name' => 'Vergütung', 'start' => self::FROM,
            'end' => null, 'is_shadow' => false, 'working_prices' => [['from' => self::FROM, 'ct_per_kwh' => 7.0]], 'base_prices' => [], 'advance_payments' => []]]);
    }

    protected function group(string $u, string $id, string $name = 'Gruppe'): void
    {
        $this->store->write("$u/meter_groups.json", [...(array)$this->store->read("$u/meter_groups.json", []), ['id' => $id, 'name' => $name, 'created_at' => self::FROM]]);
    }

    /** Ein Vertrag ab 2024 ohne Ende (wahlfrei `$more`, etwa grid_reduction, is_shadow); Ziel ist ein Zähler oder eine Gruppe (`g_…`). */
    protected function contract(string $u, string $target, float $ct, float $base, array $more = []): string
    {
        $all = (array)$this->store->read("$u/contracts.json", []);
        $id = $more['id'] ?? 'c_' . $u . '_' . (count($all) + 1);
        $all[] = $more + ['id' => $id, 'meter_id' => str_starts_with($target, 'g_') ? null : $target, 'meter_group_id' => str_starts_with($target, 'g_') ? $target : null,
            'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => '2023-06-01', 'end' => null, 'auto_renews' => true, 'is_shadow' => false,
            'working_prices' => [['from' => '2023-06-01', 'ct_per_kwh' => $ct]], 'base_prices' => [['from' => '2023-06-01', 'eur_per_month' => $base]], 'advance_payments' => []];
        $this->store->write("$u/contracts.json", $all);
        return $id;
    }

    /** @return array<string,mixed> */
    protected function ask(array $in): array
    {
        $r = $this->st->compute($in, self::TODAY);
        if ($r['valid']) StagesInvariants::check($r, (string)json_encode(array_keys($in)));
        return $r;
    }

    /** @return array<string,mixed> */
    protected static function carrier(array $stage, string $key): array
    {
        return array_column($stage['by_carrier'], null, 'key')[$key];
    }

    /** Schritte der Treppe: Schlüssel → Euro im Jahr. @return array<string,float> */
    protected static function steps(array $r): array
    {
        return array_column(array_filter($r['stairs'], fn($x) => $x['kind'] === 'step'), 'eur_year', 'key');
    }

    /** Alles leeren und neu beginnen (dasselbe Haus ein zweites Mal bauen). */
    protected function rebuild(): void
    {
        $this->tearDown();
        $this->setUp();
    }
}
