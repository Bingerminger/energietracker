<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ReportModelService;
use Energietracker\Services\TenancyBudgetService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (GitHub #116) — Das Budget eines Mietverhältnisses und der Jahresbericht „Zur Miete“ rechnen Wasser mit den
 * ungerundeten Mengen. Bis v3.14 rechneten sie mit den Monatszeilen, die auf 0,1 m³ gerundet sind: Die Wasserkosten lagen um
 * die Rundung jedes Monats neben der Rechnung aus den Ständen.
 *
 * Erfunden, von Hand: Kaltwasser 3,44 m³ und Warmwasser 1,26 m³ je Monat, Ablesung an jedem Monatsersten von 01.01.2026
 * bis 01.01.2027; Kaltwasser 4,50 €/m³, Warmwasser 9,00 €/m³; Vorauszahlung Betriebskosten 30 € im Monat; Periode 2026.
 *   Kaltwasser 12 × 3,44 = 41,28 m³ × 4,50 € = 185,76 €   (bis v3.14: 12 × 3,4 = 40,8 m³ → 183,60 €)
 *   Warmwasser 12 × 1,26 = 15,12 m³ × 9,00 € = 136,08 €   (bis v3.14: 12 × 1,3 = 15,6 m³ → 140,40 €)
 *   Wasser 321,84 € (bis v3.14 324,00 €), vorausgezahlt 360,00 €, Ergebnis −38,16 € (bis v3.14 −36,00 €)
 */
#[CoversClass(TenancyBudgetService::class)]
#[CoversClass(ReportModelService::class)]
final class TenancyBudgetWaterUnroundedTest extends ServiceTestCase
{
    use ReportFixture;

    private const COLD = 3.44;
    private const WARM = 1.26;

    /** @return array<string,mixed> das Mietverhältnis; Ablesungen am Ersten von 01.01.2026 an, `$months` Monate lang */
    private function household(int $months = 12): array
    {
        $this->settings->set(['active_utilities' => ['strom', 'wasser']]);
        $meter = fn(string $id) => ['id' => $id, 'name' => $id, 'icon' => '', 'created_at' => '2025-12-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2025-12-01', 'initial_counter' => 0.0, 'removed_on' => null,
                'final_counter' => null, 'reason' => null]]];
        $this->store->write('wasser/meters.json', [$meter('m_kalt'), $meter('m_warm')]);
        $rows = [];
        for ($i = 0; $i <= $months; $i++) {
            $d = date('Y-m-d', (int)strtotime("2026-01-01 +$i months"));
            $base = ['price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false, 'date' => $d];
            $rows[] = $base + ['id' => "k$i", 'meter_id' => 'm_kalt', 'device_id' => 'd_m_kalt', 'counter' => round(self::COLD * $i, 2)];
            $rows[] = $base + ['id' => "w$i", 'meter_id' => 'm_warm', 'device_id' => 'd_m_warm', 'counter' => round(self::WARM * $i, 2)];
        }
        $this->store->write('wasser/readings.json', $rows);
        return (new TenancyService($this->store, $this->meters, $this->i18n))->create(['start' => '2025-01-01', 'billing_anchor' => '01-01',
            'prepayments' => [['from' => '2025-01-01', 'heating_eur_month' => 0, 'operating_eur_month' => 30]],
            'prices' => [['from' => '2025-01-01', 'cold_water_eur_per_m3' => 4.50, 'warm_water_eur_per_m3' => 9.00]],
            'meter_ids' => ['cold_water' => ['m_kalt'], 'warm_water' => ['m_warm']]]);
    }

    /** @return array<string,mixed> */
    private function budget(array $t, string $asOf = '2026-12-31', string $dataUntil = '2027-01-15'): array
    {
        return (new TenancyBudgetService(new TenancyService($this->store, $this->meters, $this->i18n), $this->meters, $this->consumption, $this->i18n))
            ->budget((string)$t['id'], $asOf, $dataUntil);
    }

    /**
     * Geschätzte Monate aus dem Vorjahresmonat: Periode 2027, Stände bis 01.03.2027. Januar und Februar gemessen, März bis
     * Dezember je der Monat aus 2026 (gleich viele Tage): 12 × 3,44 = 41,28 m³ → 185,76 €, 12 × 1,26 = 15,12 m³ → 136,08 €
     * (bis v3.14 aus 3,4 und 1,3 m³: 183,60 € und 140,40 €).
     */
    public function testEstimatedMonthsFromThePreviousYearAreUnrounded(): void
    {
        $b = $this->budget($this->household(14), '2027-12-31', '2027-03-15');
        self::assertSame(10, $b['months_estimated'], 'März bis Dezember geschätzt');
        $k = $b['components'];
        self::assertSame([41.28, 15.12, 185.76, 136.08], [$k['cold_water_m3'], $k['warm_water_m3'], $k['cold_water_eur'], $k['warm_water_eur']]);
    }

    /**
     * Geschätzte Monate aus dem Tagesmittel (kein Vorjahresmonat): Periode 2026, Stände bis 01.07.2026. Januar bis Juni gemessen
     * (181 Tage), Juli bis Dezember (184 Tage) mit dem Mittel je Tag:
     *   Kaltwasser 6 × 3,44 = 20,64 m³ × 365/181 = 41,62 m³ → 187,30 €   (bis v3.14 aus 20,4 m³: 41,14 m³ → 185,12 €)
     *   Warmwasser 6 × 1,26 =  7,56 m³ × 365/181 = 15,25 m³ → 137,21 €   (bis v3.14 aus  7,8 m³: 15,73 m³ → 141,56 €)
     */
    public function testEstimatedMonthsFromTheDailyMeanAreUnrounded(): void
    {
        $b = $this->budget($this->household(6), '2026-12-31', '2026-07-15');
        self::assertSame(6, $b['months_estimated'], 'Juli bis Dezember geschätzt');
        $k = $b['components'];
        self::assertSame([round(20.64 * 365 / 181, 2), round(7.56 * 365 / 181, 2)], [$k['cold_water_m3'], $k['warm_water_m3']]);
        self::assertSame([187.30, 137.21], [$k['cold_water_eur'], $k['warm_water_eur']]);
    }

    /** Menge × Preis aus den Ständen selbst (letzter minus erster Stand der Periode). */
    private function fromReadings(string $meterId, float $price): float
    {
        $c = [];
        foreach ($this->store->read('wasser/readings.json', []) as $r) if ($r['meter_id'] === $meterId) $c[$r['date']] = (float)$r['counter'];
        return round(($c['2027-01-01'] - $c['2026-01-01']) * $price, 2);
    }

    public function testTheBudgetCountsWaterFromTheReadings(): void
    {
        $b = $this->budget($this->household());
        self::assertSame(0, $b['months_estimated'], 'alle Monate gemessen');
        $k = $b['components'];
        self::assertSame([41.28, 15.12], [$k['cold_water_m3'], $k['warm_water_m3']], 'von Hand: 12 × 3,44 und 12 × 1,26 m³ (bis v3.14: 40,8 und 15,6)');
        self::assertSame([185.76, 136.08], [$k['cold_water_eur'], $k['warm_water_eur']], 'von Hand (bis v3.14: 183,60 € und 140,40 €)');
        self::assertSame($this->fromReadings('m_kalt', 4.50), $k['cold_water_eur'], 'Kaltwasser = Rechnung aus den Ständen');
        self::assertSame($this->fromReadings('m_warm', 9.00), $k['warm_water_eur'], 'Warmwasser = Rechnung aus den Ständen');
        self::assertSame([321.84, 360.0, -38.16], [$b['expected_eur'], $b['prepaid_eur'], $b['projected_result_eur']], 'bis v3.14: 324,00 € und −36,00 €');
    }

    public function testEachMonthCarriesItsUnroundedAmount(): void
    {
        $b = $this->budget($this->household());
        foreach ($b['months'] as $m) {
            self::assertSame([self::COLD, self::WARM], [$m['cold_water_m3'], $m['warm_water_m3']], $m['ym'] . ' (bis v3.14: 3,4 und 1,3 m³)');
            self::assertSame(26.82, $m['expected_eur'], $m['ym'] . ': 3,44 × 4,50 + 1,26 × 9,00');
        }
    }

    /**
     * Ein Kaltwasserzähler mit Verbrauch je Zeitraum (typisch zur Miete: Werte aus der Verbrauchsinfo), 3,44 m³ je Monat
     * 2026: 41,28 m³ × 4,50 € = 185,76 € (bis v3.14 183,60 €). Die Tage kommen hier aus den Zeiträumen, nicht aus Ständen.
     */
    public function testAMeterWithConsumptionPerPeriodIsUnroundedToo(): void
    {
        $this->settings->set(['active_utilities' => ['strom', 'wasser']]);
        $ten = new TenancyService($this->store, $this->meters, $this->i18n);
        $periods = new \Energietracker\Services\PeriodService($this->store, $this->meters, $this->i18n);
        $m = (string)$this->meters->create('wasser', ['name' => 'Kaltwasser Wohnung', 'capture' => 'period', 'installed_on' => '2026-01-01'])['id'];
        for ($mo = 1; $mo <= 12; $mo++) $periods->create('wasser', ['meter_id' => $m, 'month' => sprintf('2026-%02d', $mo), 'value' => self::COLD]);
        $t = $ten->create(['start' => '2025-01-01', 'billing_anchor' => '01-01',
            'prepayments' => [['from' => '2025-01-01', 'heating_eur_month' => 0, 'operating_eur_month' => 30]],
            'prices' => [['from' => '2025-01-01', 'cold_water_eur_per_m3' => 4.50]], 'meter_ids' => ['cold_water' => [$m]]]);
        $b = $this->budget($t);
        self::assertSame(0, $b['months_estimated']);
        self::assertSame([41.28, 185.76], [$b['components']['cold_water_m3'], $b['components']['cold_water_eur']]);
    }

    /** Lektion 31 — die Zusage der API-Referenz (DE und EN). */
    public function testTheDocsStateIt(): void
    {
        foreach (['docs/referenz/api.md' => ['**ungerundeten Menge**', 'auch in der Schätzung aus Vorjahresmonat und Tagesmittel'],
                  'docs/en/referenz/api.md' => ['**unrounded amount**', 'also in the estimate from the same month last year and from the daily mean']] as $rel => $want) {
            $doc = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
            $a = strpos($doc, '<!-- doc-claim: tenancy-water-unrounded');
            self::assertNotFalse($a, "$rel: Markierung fehlt");
            $block = (string)preg_replace('/\s+/', ' ', substr($doc, $a, (int)strpos($doc, '<!-- /doc-claim -->', $a) - $a));
            foreach ($want as $s) self::assertStringContainsString($s, $block, "$rel: $s");
        }
    }

    /** Dasselbe Budget zweimal, dazwischen andere Stände (Kaltwasser 4,00 m³ je Monat): Die Mengen kommen neu, 48,00 m³. */
    public function testStaleAmountsDoNotSurviveANewReading(): void
    {
        $t = $this->household();
        $svc = new TenancyBudgetService(new TenancyService($this->store, $this->meters, $this->i18n), $this->meters, $this->consumption, $this->i18n);
        self::assertSame(41.28, $svc->budget((string)$t['id'], '2026-12-31', '2027-01-15')['components']['cold_water_m3']);
        $rows = $this->store->read('wasser/readings.json', []);
        foreach ($rows as &$r) if ($r['meter_id'] === 'm_kalt') $r['counter'] = 4.0 * (int)substr((string)$r['id'], 1);
        unset($r);
        $this->store->write('wasser/readings.json', $rows);
        self::assertSame(48.0, $svc->budget((string)$t['id'], '2026-12-31', '2027-01-15')['components']['cold_water_m3']);
    }

    /** Der Jahresbericht 2026 („Zur Miete“) nennt dieselben Wasserkosten: 321,84 € (bis v3.14 324,00 €). */
    public function testTheYearReportForTenantsShowsTheSameWaterCost(): void
    {
        $this->household();
        $r = $this->reportServices()['model']->build(2026, ['today' => '2027-01-15']);
        $water = array_values(array_filter($r['pages'], fn($p) => ($p['utility'] ?? '') === 'wasser'))[0]['cost'];
        self::assertSame(['tenancy', 321.84], [$water['basis'], $water['value']]);
    }
}
