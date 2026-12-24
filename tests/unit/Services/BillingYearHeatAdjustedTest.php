<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (#92, Paket a12b) — Das Abrechnungsjahr witterungsbereinigt: Jeder Monat einer Abrechnungsperiode trägt
 * `heat_adjusted` aus denselben Monatszeilen wie die Verbrauchsansicht (keine zweite Rechnung, Lektion 128).
 *
 * Haushalt zum Nachrechnen (Gas, Faktor 1, Heizgrenze 15 °C): Verbrauch je Tag = 0,3 × Gradtage + 5 kWh, jedes Jahr
 * dasselbe Klima, außer
 *   - Januar 2025: 1.–14. bei −10 °C (25 Gradtage je Tag, 12,5 kWh), 15.–31. bei 0 °C (15 Gradtage, 9,5 kWh);
 *   - Dezember 2025: −4 °C (19 Gradtage, 10,7 kWh je Tag), letzte Ablesung am 10.12.;
 *   - März 2025: 2 °C statt 5 °C (ein ganzer Monat mit Bereinigung).
 * Ablesung an jedem Monatsersten, dazu am **Stichtag 15.01.2025**; Stichtag der Art 01-15 (Abrechnungsjahr 15.01. bis
 * 14.01.). Der Januar 2025 wird damit geteilt, und seine Hälften verbrauchen je Tag verschieden viel.
 *
 * Handrechnung Januar 2025 (Monatszeile):
 *   gemessen K = 14 × 12,5 + 17 × 9,5 = 175 + 161,5 = 336,5 kWh, Gradtage G = 14 × 25 + 17 × 15 = 605
 *   Normal N = Mittel der Januare (465, 465, 605) = 511,67 → 511,7
 *   bereinigt H = K + 0,3 × (N − G) = 336,5 + 0,3 × (511,7 − 605) = 308,51 → 308,5; Bereinigung H − K = −28,0
 * Teilmonate (gemessene Menge der Tage + Anteil der Bereinigung nach Tagen):
 *   1.–14. (Periode bis 14.01.2025):  175   − 28,0 × 14/31 = 162,35 → 162,4
 *   15.–31. (Periode ab 15.01.2025):  161,5 − 28,0 × 17/31 = 146,15 → 146,1      zusammen 308,5 = H
 * Zum Vergleich, was andere Wege ergäben: H × Tage/31 = 139,3 bzw. 169,2; H × Menge/K = 160,4 bzw. 148,1.
 *
 * Handrechnung Dezember 2025 (letzte Ablesung am 10.: die Zeile hat 9 Tage, die Periode zählt dieselben 9):
 *   K = 9 × 10,7 = 96,3, G = 9 × 19 = 171, N = (434 + 434 + 589) / 3 × 9/31 = 141,0
 *   H = 96,3 + 0,3 × (141,0 − 171) = 87,3; die Periode zählt alle Tage der Zeile → 87,3 (nicht 87,3 × 9/31)
 */
#[CoversClass(BillingPeriodService::class)]
final class BillingYearHeatAdjustedTest extends ServiceTestCase
{
    private const A = 0.3;
    private const C = 5.0;
    /** Monatsmittel der Temperatur in jedem Jahr */
    private const TEMP = [1 => 0.0, 2 => 1.0, 3 => 5.0, 4 => 9.0, 5 => 14.0, 6 => 17.0,
                          7 => 19.0, 8 => 18.0, 9 => 14.0, 10 => 9.0, 11 => 4.0, 12 => 1.0];

    private string $meterId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store->write('settings.json', ['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 1.0]]]);
        $this->settings->set(['billing_cycle_anchor_gas' => '01-15']);
        $this->meterId = $this->setMeterDevices('gas', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2023-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
    }

    /** Tagestemperatur: das Monatsmittel, außer Januar und Dezember 2025 (s. Kopf). */
    private static function temp(string $day): float
    {
        if ($day >= '2025-01-01' && $day <= '2025-01-14') return -10.0;
        if ($day >= '2025-12-01' && $day <= '2025-12-31') return -4.0;
        if ($day >= '2025-03-01' && $day <= '2025-03-31') return 2.0;   // kälter als das Normal: ein ganzer Monat mit Bereinigung
        return self::TEMP[(int)substr($day, 5, 2)];
    }

    /** Temperaturen 2023–2025, Ablesungen an jedem Monatsersten, am 15.01.2025 und zuletzt am $last. */
    private function seed(string $last = '2025-12-10', array $baseline = []): void
    {
        $temps = [];
        $readings = [];
        $counter = 0.0;
        for ($t = strtotime('2023-01-01 12:00'); date('Y-m-d', $t) <= '2025-12-31'; $t += 86400) {
            $day = date('Y-m-d', $t);
            $avg = self::temp($day);
            $temps[$day] = ['avg' => $avg, 'min' => $avg - 3, 'max' => $avg + 3];
            if ($day <= $last && (substr($day, 8, 2) === '01' || $day === '2025-01-15' || $day === $last)) {
                $readings[] = ['date' => $day, 'counter' => round($counter, 4), 'device_id' => 'd1'];
            }
            $counter += self::A * max(0.0, 15.0 - $avg) + self::C;
        }
        $this->store->write('temperatures.json', $temps);
        $this->setReadings('gas', $this->meterId, $readings);
        if ($baseline !== []) {
            $meters = $this->store->read('gas/meters.json', []);
            $meters[0]['baseline_events'] = $baseline;
            $this->store->write('gas/meters.json', $meters);
        }
        $this->contracts->create('gas', [
            'meter_id' => $this->meterId, 'provider' => 'A', 'tariff_name' => 'T', 'start' => '2023-01-01',
            'working_prices'   => [['from' => '2023-01-01', 'ct_per_kwh' => 10.0]],
            'base_prices'      => [['from' => '2023-01-01', 'eur_per_month' => 12.0]],
            'advance_payments' => [['from' => '2023-01-01', 'amount_eur' => 60.0]],
        ]);
    }

    private function service(): BillingPeriodService
    {
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        return new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
    }

    /** @return array<string,mixed> die Periode mit diesem Beginn */
    private static function period(array $r, string $from): array
    {
        foreach ($r['periods'] as $p) if ($p['from'] === $from) return $p;
        self::fail("Periode ab $from fehlt: " . implode(', ', array_column($r['periods'], 'from')));
    }

    /** @return array<string,mixed> der Monat (Teil) einer Periode */
    private static function month(array $p, string $ym): array
    {
        foreach ($p['months'] as $m) if ($m['ym'] === $ym) return $m;
        self::fail("Monat $ym fehlt in der Periode ab {$p['from']}");
    }

    /** @return array<string,array<string,mixed>> Monatszeilen des Zählers wie im Abrechnungsjahr (nach Tagen, am Stichtag) */
    private function rows(string $today): array
    {
        $meter = $this->meters->get('gas', $this->meterId);
        $rows = $this->consumption->withoutDistribution(fn() => $this->consumption->forMeter('gas', $meter, null, $today));
        $out = [];
        foreach ($rows as $row) $out[$row['ym']] = $row;
        return $out;
    }

    public function testStichtagMidMonthSplitsTheAdjustedMonthAndBothPartsGiveTheMonth(): void
    {
        $this->seed();
        $today = '2025-12-20';
        $rows = $this->rows($today);
        // Die Monatszeile selbst (Handrechnung im Kopf): so rechnet das Heizmodell, unverändert
        self::assertEqualsWithDelta(336.5, $rows['2025-01']['kwh'], 0.01);
        self::assertEqualsWithDelta(605.0, $rows['2025-01']['hdd'], 0.01);
        self::assertEqualsWithDelta(511.7, $rows['2025-01']['hdd_normal'], 0.01);
        self::assertEqualsWithDelta(308.5, $rows['2025-01']['heat_adjusted'], 0.01);

        $r = $this->service()->forTarget('gas', $this->meters->get('gas', $this->meterId), true, $today);
        $before = self::month(self::period($r, '2024-01-15'), '2025-01');
        $after  = self::month(self::period($r, '2025-01-15'), '2025-01');
        self::assertSame([14, 17], [$before['days'], $after['days']], 'der Januar geteilt am Stichtag');
        self::assertEqualsWithDelta(175.0, $before['kwh'], 0.05, 'gemessen 1.–14.');
        self::assertEqualsWithDelta(161.5, $after['kwh'], 0.05, 'gemessen 15.–31.');
        self::assertEqualsWithDelta(162.4, $before['heat_adjusted'], 0.01, '175 − 28,0 × 14/31');
        self::assertEqualsWithDelta(146.1, $after['heat_adjusted'], 0.01, '161,5 − 28,0 × 17/31');
        self::assertEqualsWithDelta($rows['2025-01']['heat_adjusted'], $before['heat_adjusted'] + $after['heat_adjusted'], 0.051,
            'beide Teile zusammen = der bereinigte Monat');
    }

    public function testWholeMonthsCarryTheMonthRowAndTheLastMonthItsOwnDays(): void
    {
        $this->seed();
        $today = '2025-12-20';
        $rows = $this->rows($today);
        $r = $this->service()->forTarget('gas', $this->meters->get('gas', $this->meterId), true, $today);
        $running = self::period($r, '2025-01-15');
        $whole = 0;
        foreach ($running['months'] as $m) {
            if ($m['ym'] === '2025-01' || $m['ym'] === '2025-12') continue;
            $whole++;
            self::assertEqualsWithDelta($rows[$m['ym']]['heat_adjusted'], $m['heat_adjusted'], 0.051, "ganzer Monat {$m['ym']} = Monatszeile");
            self::assertEqualsWithDelta($rows[$m['ym']]['heat_adjusted'] - $rows[$m['ym']]['kwh'], $m['heat_adjusted'] - $m['kwh'], 0.051,
                "{$m['ym']}: dieselbe Bereinigung wie die Monatszeile");
        }
        self::assertSame(10, $whole, 'Februar bis November');
        // Sommer: nichts zu bereinigen (unter der Schwelle der Gradtage), bereinigt = gemessen
        $jul = self::month($running, '2025-07');
        self::assertEqualsWithDelta($jul['kwh'], $jul['heat_adjusted'], 0.01);
        // Letzter Monat bis zur Ablesung am 10.12.: die Zeile hat 9 Tage, die Periode dieselben → der ganze Wert der Zeile
        $dec = self::month($running, '2025-12');
        self::assertSame(9, $dec['days']);
        self::assertSame(9, $rows['2025-12']['days']);
        self::assertEqualsWithDelta(96.3, $dec['kwh'], 0.05);
        self::assertEqualsWithDelta(87.3, $rows['2025-12']['heat_adjusted'], 0.01, 'Handrechnung im Kopf');
        self::assertEqualsWithDelta(87.3, $dec['heat_adjusted'], 0.01, 'nicht 87,3 × 9/31: die Zeile zählt nur die 9 Tage');
    }

    public function testBeforeABaselineThereIsNoAdjustedValueAndTheAnchorPeriodIsNull(): void
    {
        // Zäsur am 01.06.2024: Monate davor tragen keinen bereinigten Wert (applyHeatModel überspringt pre_baseline)
        $this->seed('2025-12-10', [['date' => '2024-06-01', 'label' => 'Heizkurve']]);
        $today = '2025-12-20';
        $r = $this->service()->forTarget('gas', $this->meters->get('gas', $this->meterId), true, $today);
        $p = self::period($r, '2024-01-15');
        self::assertNull(self::month($p, '2024-05')['heat_adjusted'], 'vor der Zäsur');
        self::assertNull(self::month($p, '2024-01')['heat_adjusted'], 'Teilmonat vor der Zäsur');
        self::assertNotNull(self::month($p, '2024-06')['heat_adjusted'], 'ab der Zäsur');
        self::assertNotNull(self::month($p, '2025-01')['heat_adjusted']);
    }

    /**
     * Rest-Abrechnung (Subzähler mit eigenem Vertrag, 2 kWh je Tag): Der Vertrag des Hauptzählers rechnet den Rest
     * (`kwh`), bereinigt wird die Messung (`measured_kwh`) wie in der Monatszeile, nicht der Rest.
     */
    public function testRemainderBillingAdjustsTheMeasurementNotTheRest(): void
    {
        $this->seed();
        $meters = $this->store->read('gas/meters.json', []);
        $meters[] = ['id' => 'm_sub', 'name' => 'Werkstatt', 'icon' => '', 'created_at' => '2023-01-01', 'active' => true, 'notes' => '',
            'parent_meter_id' => $this->meterId, 'devices' => [['id' => 'ds', 'serial' => null, 'installed_on' => '2023-01-01',
                'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]];
        $this->store->write('gas/meters.json', $meters);
        $readings = $this->store->read('gas/readings.json', []);
        foreach ($readings as $i => $r) {
            $days = (int)round((strtotime($r['date'] . ' 12:00') - strtotime('2023-01-01 12:00')) / 86400);
            $readings[] = ['id' => "s_$i", 'meter_id' => 'm_sub', 'device_id' => 'ds', 'date' => $r['date'], 'counter' => 2.0 * $days,
                'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write('gas/readings.json', $readings);
        $this->contracts->create('gas', [
            'meter_id' => 'm_sub', 'provider' => 'B', 'tariff_name' => 'S', 'start' => '2023-01-01',
            'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 12.0]],
            'base_prices'    => [['from' => '2023-01-01', 'eur_per_month' => 5.0]],
        ]);
        $today = '2025-12-20';
        $rows = $this->rows($today);
        $r = $this->service()->forTarget('gas', $this->meters->get('gas', $this->meterId), true, $today);
        $mar = self::month(self::period($r, '2025-01-15'), '2025-03');
        self::assertEqualsWithDelta(62.0, $mar['measured_kwh'] - $mar['kwh'], 0.05, 'der Vertrag rechnet den Rest (31 × 2 kWh weniger)');
        self::assertEqualsWithDelta($rows['2025-03']['kwh'], $mar['measured_kwh'], 0.05, 'Messung = Monatswert der Zeile');
        self::assertNotEqualsWithDelta(0.0, $rows['2025-03']['heat_adjusted'] - $rows['2025-03']['kwh'], 0.5, 'März wird bereinigt');
        self::assertEqualsWithDelta($rows['2025-03']['heat_adjusted'], $mar['heat_adjusted'], 0.051, 'bereinigt die Messung, nicht den Rest');
    }

    public function testOnlyForUtilitiesWithWeatherAndTheUtilitySumIsTheMeter(): void
    {
        $this->seed();
        $today = '2025-12-20';
        $svc = $this->service();
        $one = $svc->forTarget('gas', $this->meters->get('gas', $this->meterId), true, $today);
        $all = $svc->forUtility('gas', true, $today);
        $pick = fn(array $r) => array_map(fn($p) => array_map(fn($m) => [$m['ym'], $m['heat_adjusted']], $p['months']), $r['periods']);
        self::assertSame($pick($one), $pick($all), 'Summe der Art mit einem Zähler = der Zähler');
        // Ohne Monate kein Feld an der Periode (die Summen der Periode bleiben, wie sie waren)
        $plain = $svc->forTarget('gas', $this->meters->get('gas', $this->meterId), false, $today);
        foreach ($plain['periods'] as $p) self::assertArrayNotHasKey('heat_adjusted', $p);
        foreach ($one['periods'] as $p) self::assertArrayNotHasKey('heat_adjusted', $p, 'nur an den Monaten, nicht an der Periode');

        // Strom hat keinen Wetterbezug: das Feld fehlt wie an seinen Monatszeilen
        $strom = $this->setMeterDevices('strom', [[
            'id' => 's1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $this->setReadings('strom', $strom, [
            ['date' => '2025-01-01', 'counter' => 0.0, 'device_id' => 's1'],
            ['date' => '2025-03-01', 'counter' => 500.0, 'device_id' => 's1'],
        ]);
        $s = $svc->forTarget('strom', $this->meters->get('strom', $strom), true, $today);
        self::assertNotEmpty($s['periods'][0]['months']);
        foreach ($s['periods'][0]['months'] as $m) self::assertArrayNotHasKey('heat_adjusted', $m);
    }
}
