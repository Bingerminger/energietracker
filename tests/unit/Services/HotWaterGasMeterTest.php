<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Config\Utilities;
use Energietracker\Services\ForecastService;
use Energietracker\Services\MeterService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ScenarioProfile;
use Energietracker\Services\WeatherDistribution;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (#102) — Gaszähler „nur Warmwasser“ (Rolle `hot_water`, Standard `heating`). Sein Verbrauch folgt nicht dem
 * Wetter: kein Heizanteil im Modell (a = 0, „witterungsbereinigt“ = gemessen, Begründung `hot_water`), kein
 * Heizgrenze-Vorschlag, keine Heizkurve, gleichmäßige Verteilung, Prognose ohne Heizgradtage, keine Sommer-Heizung-
 * Empfehlung, und die Werkstatt sagt es (`hot_water_only`). Er zählt in Summen wie jeder Gaszähler.
 *
 * Erfundener Haushalt, eigene Physik (nicht das App-Modell): Tagesmittel je Monat fest (AVG), Heizgrenze 15 °C.
 * Heizgas 0,05 m³ je Heizgradtag + 0,6 m³/Tag; Warmwasser 0,5 m³/Tag, im Dezember bis Februar 10 % mehr (kälteres
 * Leitungswasser). Diese kleine Jahreszeit korreliert mit den Heizgradtagen: Mit der Rolle Heizung „bereinigte“ die App
 * sie als Wetter, mit der Rolle Warmwasser nicht.
 */
#[CoversClass(Utilities::class)]
#[CoversClass(MeterService::class)]
#[CoversClass(WeatherDistribution::class)]
#[CoversClass(ScenarioProfile::class)]
final class HotWaterGasMeterTest extends ServiceTestCase
{
    private const AVG = [1 => -1.0, 2 => 0.5, 3 => 4.0, 4 => 9.0, 5 => 14.0, 6 => 17.0, 7 => 19.0, 8 => 18.5, 9 => 14.5, 10 => 9.5, 11 => 4.5, 12 => 1.0];
    private const YEAR_SHIFT = [2023 => 1.5, 2024 => -2.0, 2025 => 0.5];
    private const FROM = '2023-01-01';
    private const TO = '2025-12-01';

    protected function setUp(): void
    {
        parent::setUp();
        $temps = [];
        for ($t = strtotime(self::FROM); $t < strtotime(self::TO); $t += 86400) {
            // die Jahre verschieden kalt (2024 kälter), damit das Normal nicht dem einzelnen Jahr gleicht
            $avg = self::AVG[(int)date('n', $t)] + self::YEAR_SHIFT[(int)date('Y', $t)];
            $temps[date('Y-m-d', $t)] = ['avg' => $avg, 'min' => $avg - 3.0, 'max' => $avg + 3.0];
        }
        $this->store->write('temperatures.json', $temps);
        $this->store->write('gas/meters.json', []);
        $this->store->write('gas/readings.json', []);
        $this->settings->set(['hdd_base_temp' => 15]);
    }

    private static function heatingPerDay(int $month, int $year = 2025): float
    {
        return 0.05 * max(0.0, 15.0 - self::AVG[$month] - self::YEAR_SHIFT[$year]) + 0.6;
    }

    private static function hotWaterPerDay(int $month): float
    {
        return 0.5 * (in_array($month, [12, 1, 2], true) ? 1.1 : 1.0);
    }

    /** Ein Gaszähler mit Monatsablesungen nach der Physik oben. */
    private function meter(string $name, ?string $role, callable $perDay, ?string $parent = null): array
    {
        $m = $this->meters->create('gas', array_filter(['name' => $name, 'role' => $role, 'installed_on' => self::FROM,
            'initial_counter' => 0, 'parent_meter_id' => $parent], fn($v) => $v !== null));
        $counter = 0.0;
        for ($t = strtotime(self::FROM); $t <= strtotime(self::TO); $t = strtotime('+1 month', $t)) {
            $this->readings->create('gas', ['meter_id' => $m['id'], 'date' => date('Y-m-d', $t), 'counter' => round($counter, 3)]);
            $counter += $perDay((int)date('n', $t), (int)date('Y', $t)) * (int)date('t', $t);
        }
        return (array)$this->meters->get('gas', $m['id']);
    }

    private function hotWater(?string $parent = null): array
    {
        return $this->meter('Warmwasser', 'hot_water', fn(int $mo) => self::hotWaterPerDay($mo), $parent);
    }

    public function testTheRoleIsStoredLikeTheOtherRoles(): void
    {
        self::assertSame(['heating', 'hot_water'], Utilities::meterRoles('gas'));
        $hw = $this->meters->create('gas', ['name' => 'Warmwasser', 'role' => 'hot_water']);
        self::assertSame('hot_water', $this->meters->get('gas', $hw['id'])['role'] ?? null);
        $heat = $this->meters->create('gas', ['name' => 'Heizung', 'role' => 'heating']);
        self::assertArrayNotHasKey('role', (array)$this->meters->get('gas', $heat['id']), 'der Standard wird nicht gespeichert');
        self::assertSame('heating', Utilities::roleOf('gas', (array)$this->meters->get('gas', $heat['id'])));
        $this->expectException(LocalizedException::class);
        $this->meters->create('gas', ['name' => 'X', 'role' => 'heat_pump']);
    }

    public function testThePredicateIsTheOneQuestion(): void
    {
        self::assertTrue(Utilities::isHeatingMeter('gas', []));
        self::assertTrue(Utilities::isHeatingMeter('gas', ['role' => 'heating']));
        self::assertFalse(Utilities::isHeatingMeter('gas', ['role' => 'hot_water']));
        self::assertTrue(Utilities::isHeatingMeter('gas', ['role' => 'etwas']), 'unbekannte Rolle = Standard');
        self::assertTrue(Utilities::isHeatingMeter('fernwaerme', ['role' => 'hot_water']), 'nur Gas kennt die Rolle');
        self::assertTrue(Utilities::isHeatingMeter('heizoel', []));
        self::assertFalse(Utilities::isHeatingMeter('strom', []));
        self::assertNotContains('hot_water', MeterService::ROLES_OUTSIDE_TOTALS, 'Warmwasser zählt in Summen');
    }

    public function testNoWeatherAdjustmentAndTheReasonSaysWhy(): void
    {
        $hw = $this->hotWater();
        $rows = $this->consumption->forMeter('gas', $hw, null, '2025-12-15');
        $checked = 0;
        foreach ($rows as $m) {
            if (($m['hdd_normal'] ?? null) === null || ($m['heat_adjusted'] ?? null) === null) continue;
            self::assertSame(round((float)$m['kwh'], 1), (float)$m['heat_adjusted'], $m['ym'] . ': bereinigt = gemessen');
            self::assertSame('hot_water', $m['heat_adjusted_basis'], $m['ym']);
            $checked++;
        }
        self::assertGreaterThan(20, $checked, json_encode(array_slice($rows, 10, 1)));
        // Gegenprobe: derselbe Zähler als Heizgas „bereinigt“ die Jahreszeit des Warmwassers als Wetter
        $asHeating = $hw;
        unset($asHeating['role']);
        $diff = 0.0;
        foreach ($this->consumption->forMeter('gas', $asHeating, null, '2025-12-15') as $m) {
            if (($m['heat_adjusted'] ?? null) !== null) $diff = max($diff, abs((float)$m['heat_adjusted'] - (float)$m['kwh']));
        }
        self::assertGreaterThan(1.0, $diff, 'als Heizung würde die App bereinigen (hier bis 2 kWh im Monat)');
    }

    public function testNoHeatLimitNoHeatingCurveEvenDistributionForecastWithoutDegreeDays(): void
    {
        $hw = $this->hotWater();
        $heat = $this->meter('Heizung', null, fn(int $mo, int $yr) => self::heatingPerDay($mo, $yr));
        self::assertNull($this->consumption->heatLimitSuggestion('gas', $hw));
        self::assertNull(WeatherDistribution::kind('gas', $hw));
        self::assertSame('heat', WeatherDistribution::kind('gas', $heat));
        $forecasts = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $fc = $forecasts->forMeter('gas', $hw, ['today' => '2025-12-15']);
        self::assertNull($fc['heat_model'], 'Prognose ohne Heizmodell');
        $fcHeat = $forecasts->forMeter('gas', $heat, ['today' => '2025-12-15']);
        self::assertNotNull($fcHeat['heat_model'], 'Gegenprobe: das Heizgas rechnet mit Heizgradtagen');
        self::assertEqualsWithDelta(0.05, $fcHeat['heat_model']['a'] / $this->kwhPerM3(), 0.005, 'eigene Physik wiedergefunden');
        $profile = ScenarioProfile::build('gas', $hw, ['heat' => false]);
        self::assertTrue($profile['hot_water_only']);
        self::assertFalse($profile['no_heat_model'], 'nicht „noch kein Heizmodell“');
        self::assertFalse(ScenarioProfile::build('gas', $heat, ['heat' => false])['hot_water_only']);
    }

    public function testNoSummerHeatingNoticeForHotWater(): void
    {
        $hw = $this->hotWater();
        $rules = function (): array {
            $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
                new \Energietracker\Services\BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
                new \Energietracker\Services\DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
            return array_map(fn($r) => strstr((string)$r['id'], '_', true), $recs->allAt('2025-12-15'));
        };
        self::assertNotContains('r3', $rules(), 'Juli wie Januar ist beim Warmwasser richtig');
        // Gegenprobe: derselbe Zähler als Heizgas bekommt die Sommer-Empfehlung
        $all = $this->store->read('gas/meters.json', []);
        unset($all[0]['role']);
        $this->store->write('gas/meters.json', $all);
        self::assertContains('r3', $rules());
    }

    public function testItCountsInTotalsAndAsSubMeterTheMainKeepsTheHeating(): void
    {
        $heat = $this->meter('Haus', null, fn(int $mo, int $yr) => self::heatingPerDay($mo, $yr) + self::hotWaterPerDay($mo));
        $adjusted = fn() => array_column($this->consumption->forMeter('gas', (array)$this->meters->get('gas', $heat['id']), null, '2025-12-15'), 'heat_adjusted', 'ym');
        $before = $adjusted();
        $hw = $this->hotWater($heat['id']);
        // Doku (verstehen/00-overview § 5): Als Subzähler ändert Warmwasser das Heizmodell des Hauptzählers nicht
        self::assertSame($before, $adjusted(), 'bereinigt am Hauptzähler wie ohne den Warmwasserzähler');
        self::assertNotSame([], array_filter($before, fn($v) => $v !== null));
        $sum = fn(array $rows) => array_sum(array_map(fn($m) => (float)$m['kwh'], array_filter($rows, fn($m) => str_starts_with((string)$m['ym'], '2024'))));
        $util = $this->consumption->forUtility('gas');
        $total = $sum($util['monthly_total'] ?? []);
        $house = $sum($this->consumption->forMeter('gas', $heat, null, '2025-12-15'));
        self::assertEqualsWithDelta($house, $total, 0.5, 'Unterzähler: nicht doppelt, die Summe ist der Hauptzähler');
        // ohne Elternzähler zählt Warmwasser zur Summe dazu
        $alone = $this->hotWater();
        $total2 = $sum($this->consumption->forUtility('gas')['monthly_total'] ?? []);
        self::assertEqualsWithDelta($total + $sum($this->consumption->forMeter('gas', $alone, null, '2025-12-15')), $total2, 0.5);
    }

    private function kwhPerM3(): float
    {
        return (float)$this->consumption->forMeter('gas', $this->hotWater(), null, '2025-12-15')[13]['kwh']
            / (float)$this->consumption->forMeter('gas', $this->hotWater(), null, '2025-12-15')[13]['m3'];
    }
}
