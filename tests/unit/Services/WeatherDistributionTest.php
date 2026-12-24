<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioPv;
use Energietracker\Services\WeatherDistribution;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket A1, Entscheidung E2) — die Monatswerte nach dem Wetter (WeatherDistribution).
 *
 * Der Testhaushalt verbraucht genau nach dem Heizmodell der App: 7 kWh Grundlast am Tag und 3,5 kWh je Gradtag zur
 * Heizgrenze 15 °C, Temperatur je Kalendermonat fest (November 4, Dezember 1, Januar 0 °C). An solchen Daten
 * ergibt die Verteilung die wahren Monate, die Handrechnung steht je Test. Ob die Verteilung auch an Häusern mit
 * eigener Physik besser ist als gleichmäßig, prüft der letzte Test (Orakel, tools/rueckrechnung.php).
 * Alle Zahlen erfunden, feste Tage.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(WeatherDistribution::class)]
#[CoversClass(PvSummaryService::class)]
#[CoversClass(ScenarioPv::class)]
final class WeatherDistributionTest extends ServiceTestCase
{
    use ReportFixture;

    private const TEMP = [1 => 0.0, 2 => 1.0, 3 => 5.0, 4 => 9.0, 5 => 14.0, 6 => 17.0,
                          7 => 19.0, 8 => 18.0, 9 => 14.0, 10 => 9.0, 11 => 4.0, 12 => 1.0];
    /** Einstrahlung je Tag nach Kalendermonat (kWh/m²), erfunden. */
    private const RAD = [1 => 0.8, 2 => 1.5, 3 => 2.6, 4 => 3.9, 5 => 4.9, 6 => 5.4, 7 => 5.2, 8 => 4.4, 9 => 3.1, 10 => 1.8, 11 => 0.9, 12 => 0.6];
    private const FIX = __DIR__ . '/../../fixtures/';

    private static function heatDay(string $d): float
    {
        return 7.0 + 3.5 * max(0.0, 15.0 - self::TEMP[(int)substr($d, 5, 2)]);
    }

    /** Temperaturen (und Einstrahlung) je Tag nach den Monatstabellen. */
    private function weather(string $from, string $to): void
    {
        $temps = [];
        for ($t = strtotime("$from 12:00"); date('Y-m-d', $t) <= $to; $t += 86400) {
            $m = (int)date('n', $t);
            $a = self::TEMP[$m];
            $temps[date('Y-m-d', $t)] = ['avg' => $a, 'min' => $a - 3, 'max' => $a + 3, 'rad' => self::RAD[$m]];
        }
        $this->store->write('temperatures.json', $temps);
    }

    /**
     * Zähler mit Ständen an `$dates`, Stand = Verbrauch aller Tage davor (`$day`, Verbrauchseinheit); Gas mit 10 kWh je m³.
     *
     * @param list<string> $dates
     * @param callable(string):float $day
     */
    private function meter(string $utility, array $dates, callable $day, array $extra = []): array
    {
        $this->store->write('settings.json', ['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'hdd_base_temp' => 15.0,
            'active_utilities' => ['gas', 'strom', 'wasser', 'pv_einspeisung', 'pv_erzeugung']]);
        sort($dates);
        $from = $dates[0];
        $id = $this->setMeterDevices($utility, [['id' => 'd1', 'serial' => null, 'installed_on' => $from, 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        if ($extra !== []) {
            $all = $this->store->read("$utility/meters.json", []);
            $all[0] = $extra + $all[0];
            $this->store->write("$utility/meters.json", $all);
        }
        $per = $utility === 'gas' ? 10.0 : 1.0;
        $want = array_flip($dates);
        $rows = []; $c = 0.0;
        for ($t = strtotime("$from 12:00"); date('Y-m-d', $t) <= end($dates); $t += 86400) {
            $d = date('Y-m-d', $t);
            if (isset($want[$d])) $rows[] = ['id' => 'r_' . $d, 'date' => $d, 'counter' => round($c, 3), 'device_id' => 'd1'];
            $c += $day($d) / $per;
        }
        $this->setReadings($utility, $id, $rows);
        return $this->meters->list($utility)[0];
    }

    /** Ablesungen am 15. jedes Monats von `$from` bis `$to` (JJJJ-MM), ohne `$skip`. */
    private static function fifteenths(string $from, string $to, array $skip = []): array
    {
        $out = [];
        for ($t = strtotime("$from-15"); date('Y-m', $t) <= $to; $t = strtotime(date('Y-m-15', $t) . ' +1 month')) {
            if (!in_array(date('Y-m-d', $t), $skip, true)) $out[] = date('Y-m-d', $t);
        }
        return $out;
    }

    private function gasHouse(array $skip = []): array
    {
        $this->weather('2023-01-01', '2025-07-31');
        return $this->meter('gas', self::fifteenths('2023-01', '2025-06', $skip), [self::class, 'heatDay']);
    }

    /** @return array<string,array<string,mixed>> */
    private function rows(string $utility, array $meter, ?bool $on = null): array
    {
        $this->consumption->setWeatherDistribution($on, $on, $on);
        $rows = array_column($this->consumption->atDate('2025-07-01', fn() => $this->consumption->forMeter($utility, $meter)), null, 'ym');
        $this->consumption->setWeatherDistribution(null, null, null);
        return $rows;
    }

    /**
     * Abgelesen am 15.: Der Dezember 2024 kommt aus zwei Abständen. Von Hand: 15.11.–15.12. sind 16 × 45,5 + 14 × 56
     * = 1.512 kWh in 30 Tagen, 15.12.–15.01. sind 17 × 56 + 14 × 59,5 = 1.785 kWh in 31 Tagen. Gleichmäßig verteilt
     * bekäme der Dezember 14 × 1.512 ÷ 30 + 17 × 1.785 ÷ 31 = 705,6 + 978,9 = 1.684,5 kWh, nach den Gradtagen seine
     * 31 × 56 = 1.736 kWh. Die Verträge rechnen weiter mit 1.684,5 (`billed_kwh`); m³ = kWh ÷ 10.
     */
    public function testTheMonthsFollowTheDegreeDaysAndTheContractsTheDays(): void
    {
        $meter = $this->gasHouse();
        $dec = $this->rows('gas', $meter)['2024-12'];
        self::assertEqualsWithDelta(1736.0, $dec['kwh'], 0.05);
        self::assertEqualsWithDelta(173.6, $dec['m3'], 0.05);
        self::assertEqualsWithDelta(14 * 1512 / 30 + 17 * 1785 / 31, $dec['billed_kwh'], 0.05);
        self::assertSame('heat', $dec['distributed_by']);
        self::assertEqualsWithDelta(1736.0 / 31, $dec['kwh_per_day'], 0.01);
        // eine andere Heizgrenze zum Ausprobieren (Analyse, Gruppe) ändert die Gradtage der Zeilen, nicht die Mengen:
        // verteilt wird mit der Heizgrenze des Zählers
        $other = array_column($this->consumption->atDate('2025-07-01', fn() => $this->consumption->forMeter('gas', $meter, 12.0)), null, 'ym');
        $mine = $this->rows('gas', $meter);
        self::assertSame(array_map(fn($r) => [$r['kwh'], $r['m3']], $mine), array_map(fn($r) => [$r['kwh'], $r['m3']], $other));
        self::assertNotEquals($mine['2024-12']['hdd'], $other['2024-12']['hdd'], 'Vorbedingung: andere Gradtage');
        // Juli: beide Abstände ohne Gradtage, die Gewichte sind gleich, nichts ändert sich, nichts ist gekennzeichnet
        $jul = $this->rows('gas', $meter)['2024-07'];
        self::assertArrayNotHasKey('distributed_by', $jul);
        self::assertArrayNotHasKey('billed_kwh', $jul);
        // der Abstand bleibt in der Summe gleich: über alle vollen Abstände gleich viel wie gleichmäßig
        $old = $this->rows('gas', $meter, false);
        $sum = fn(array $rows) => array_sum(array_map(fn($r) => (float)$r['kwh'], array_filter($rows, fn($r) => $r['ym'] >= '2023-02' && $r['ym'] <= '2025-05')))
            + (float)$rows['2023-01']['kwh'] + (float)$rows['2025-06']['kwh'];
        self::assertEqualsWithDelta($sum($old), $sum($this->rows('gas', $meter)), 0.5);
        self::assertEqualsWithDelta(1684.5, $old['2024-12']['kwh'], 0.05, 'gleichmäßig wie bis v3.13');
        self::assertArrayNotHasKey('distributed_by', $old['2024-12']);
        self::assertArrayNotHasKey('billed_kwh', $old['2024-12']);
    }

    /** Am Ersten abgelesen ändert sich kein Monat: Jeder Abstand liegt in einem Monat. Ebenso tägliche Stände. */
    public function testReadingsOnTheFirstOrDailyChangeNothing(): void
    {
        $this->weather('2023-01-01', '2025-07-31');
        $firsts = [];
        for ($t = strtotime('2023-01-01'); date('Y-m', $t) <= '2025-06'; $t = strtotime(date('Y-m-01', $t) . ' +1 month')) $firsts[] = date('Y-m-d', $t);
        $meter = $this->meter('gas', $firsts, [self::class, 'heatDay']);
        self::assertSame($this->rows('gas', $meter, false), $this->rows('gas', $meter));
        $days = [];
        for ($t = strtotime('2024-09-01 12:00'); date('Y-m-d', $t) <= '2025-03-31'; $t += 86400) $days[] = date('Y-m-d', $t);
        $meter = $this->meter('gas', $days, [self::class, 'heatDay']);
        self::assertSame($this->rows('gas', $meter, false), $this->rows('gas', $meter));
    }

    /**
     * Ein Gasfaktor, der mitten im Monat wechselt (15.12.), und ein Abstand in diesem Monat (01.12.–01.01.): Die
     * Verteilung verschöbe m³ zwischen den beiden Faktoren und damit die kWh des Monats. Sie greift nur über eine
     * Monatsgrenze, der Monat bleibt, wie er war, auch wenn das Wetter im Monat wechselt.
     */
    public function testAFactorChangeWithinAMonthChangesNothing(): void
    {
        $this->weather('2023-01-01', '2025-07-31');
        $temps = $this->store->read('temperatures.json', []);
        for ($d = 15; $d <= 31; $d++) $temps["2024-12-$d"] = ['avg' => -6.0, 'min' => -9.0, 'max' => -3.0, 'rad' => 0.6];
        $this->store->write('temperatures.json', $temps);
        $firsts = [];
        for ($t = strtotime('2023-01-01'); date('Y-m', $t) <= '2025-06'; $t = strtotime(date('Y-m-01', $t) . ' +1 month')) $firsts[] = date('Y-m-d', $t);
        $meter = $this->meter('gas', $firsts, [self::class, 'heatDay']);
        $this->store->write('settings.json', ['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0], ['from' => '2024-12-15', 'kwh_per_m3' => 11.0]],
            'hdd_base_temp' => 15.0, 'active_utilities' => ['gas']]);
        self::assertSame($this->rows('gas', $meter, false), $this->rows('gas', $meter));
    }

    /**
     * Saldo, Abrechnungsjahr und Kosten folgen nicht der Verteilung nach dem Wetter: Byte für Byte wie gleichmäßig, nur die
     * Menge der Monate ändert sich. v3.15.0 (F1045) — hieß `testBalanceBillingYearAndCostsStayByDays`: Seit der
     * Mengenaufteilung teilt die Abrechnung Heizgas nach Gradtagzahlen, nicht mehr nach Tagen. Der Vertrag hier wählt
     * „nach Tagen“, damit die Beträge von Hand nachrechenbar bleiben; dieselbe Gleichheit mit der Vorgabe am Ende.
     */
    public function testBalanceBillingYearAndCostsDoNotFollowTheWeatherDistribution(): void
    {
        $meter = $this->gasHouse();
        $created = $this->contracts->create('gas', ['meter_id' => $meter['id'], 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => '2023-01-01', 'end' => null,
            'quantity_split' => 'days',
            'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 10.0]], 'base_prices' => [['from' => '2023-01-01', 'eur_per_month' => 12.0]],
            'advance_payments' => [['from' => '2023-01-01', 'amount_eur' => 150.0]]]);
        $meter = $this->meters->list('gas')[0];
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $state = function (?bool $on) use ($meter, $billing): array {
            $this->consumption->setWeatherDistribution($on, $on, $on);
            // erst die Monatswerte (wie die Ansicht), dann Karte und Abrechnungsjahr in derselben Anfrage
            $this->consumption->atDate('2025-07-01', fn() => $this->consumption->forMeter('gas', $meter));
            $out = [$this->consumption->contractStatus('gas', $meter, '2025-07-01'), $billing->forTarget('gas', $meter, false, '2025-07-01')];
            $this->consumption->setWeatherDistribution(null, null, null);
            return $out;
        };
        [$statusOld, $billingOld] = $state(false);
        [$statusNew, $billingNew] = $state(null);
        self::assertSame($statusOld, $statusNew, 'Saldo-Karte, Schätzung und Abschlagsvorschlag nach Tagen');
        self::assertSame($billingOld, $billingNew, 'Abrechnungsjahr nach Tagen');
        $old = $this->rows('gas', $meter, false);
        $new = $this->rows('gas', $meter);
        foreach ($old as $ym => $r) {
            foreach (['cost', 'kwh_cost', 'base_price_eur', 'advance_eur', 'monthly_balance', 'cumulative_balance', 'working_price_ct'] as $k) {
                self::assertSame($r[$k] ?? null, $new[$ym][$k] ?? null, "$ym $k");
            }
        }
        // 1.684,5 kWh × 10 ct = 168,45 € im Dezember, nicht 1.736 × 10 ct
        self::assertEqualsWithDelta(168.45, $new['2024-12']['kwh_cost'], 0.01);
        self::assertNotEquals($old['2024-12']['kwh'], $new['2024-12']['kwh']);
        // die Monatsmengen der Karte (Werkstatt-Ausgangsfall) ebenso nach Tagen
        $yms = ['2025-07', '2025-08', '2025-12'];
        $this->consumption->setWeatherDistribution(false, false, false);
        $estOld = $this->consumption->atDate('2025-07-01', fn() => $this->consumption->estimatedMonths('gas', $meter, $yms));
        $this->consumption->setWeatherDistribution(null, null, null);
        $this->rows('gas', $meter);
        self::assertSame($estOld, $this->consumption->atDate('2025-07-01', fn() => $this->consumption->estimatedMonths('gas', $meter, $yms)));
        // Jahresbericht: der Arbeitspreis je kWh auf der Menge der Verträge, 10 ct (2023 beginnt am 15.01., der
        // Dezember 2023 gibt nach dem Wetter 27 kWh an den Januar 2024 ab, die Monatswerte von 2023 sind kleiner)
        $model = $this->reportServices()['model'];
        $yd = $this->consumption->atDate('2025-07-01', fn() => (new \ReflectionMethod($model, 'yearData'))->invoke($model, 'gas', 2023));
        self::assertEqualsWithDelta(10.0, $yd['kwh_cost'] / $yd['value_priced'] * 100, 0.0005, 'Arbeitspreis im Bericht');
        self::assertLessThan($yd['value_priced'] - 20.0, $yd['value'], 'Monatswerte 2023 nach dem Wetter');
        // v3.15.0 (F1045) — mit der Vorgabe (Gradtagzahlen) ebenso: Die Verteilung nach dem Wetter ändert die Abrechnung nicht
        $this->contracts->update('gas', (string)$created['id'], ['quantity_split' => null]);
        $meter = $this->meters->list('gas')[0];
        [$statusOld, $billingOld] = $state(false);
        [$statusNew, $billingNew] = $state(null);
        self::assertSame($statusOld, $statusNew, 'mit Gradtagzahlen: Saldo-Karte');
        self::assertSame($billingOld, $billingNew, 'mit Gradtagzahlen: Abrechnungsjahr');
    }

    /**
     * Ein Abstand über drei Monate (15.09.–15.12.2024): Oktober und November bleiben „verteilt, nicht gemessen“, auch
     * nach dem Wetter. Die Kennung kommt aus den Ablesungen, nicht aus der Verteilung; kein Monat wechselt hinein oder
     * hinaus, das Heizmodell sieht dieselben Monate.
     */
    public function testTheInterpolatedMarkerIsTheOneOfTheReadings(): void
    {
        $meter = $this->gasHouse(['2024-10-15', '2024-11-15']);
        $old = $this->rows('gas', $meter, false);
        $new = $this->rows('gas', $meter);
        foreach ($old as $ym => $r) {
            foreach (['interpolated', 'measured_share', 'measured_day_share', 'reading_gap_days', 'reading_gap_estimated', 'regression_point'] as $k) {
                self::assertSame($r[$k] ?? null, $new[$ym][$k] ?? null, "$ym $k");
            }
        }
        self::assertTrue($new['2024-10']['interpolated'] && $new['2024-11']['interpolated']);
        // nach dem Wetter: der November (11 Gradtage je Tag) bekommt mehr als der Oktober (6)
        self::assertEqualsWithDelta(30 * 45.5, $new['2024-11']['kwh'], 0.05);
        self::assertEqualsWithDelta(31 * 28.0, $new['2024-10']['kwh'], 0.05);
        self::assertGreaterThan(0.0, $old['2024-10']['kwh'] - $new['2024-10']['kwh'], 'gleichmäßig bekam der Oktober zu viel');
        // dieselben Monate im Heizmodell (`regression_point` oben): die verteilten nicht
        self::assertFalse($new['2024-10']['regression_point'] || $new['2024-11']['regression_point']);
    }

    /** Strom (auch der einer Wärmepumpe, E1), Wasser und Zähler mit Verbrauch je Zeitraum bleiben gleichmäßig. */
    public function testOtherKindsStayEven(): void
    {
        $this->weather('2023-01-01', '2025-07-31');
        $dates = self::fifteenths('2023-01', '2025-06');
        foreach ([['strom', []], ['strom', ['role' => 'heat_pump', 'heat_source' => true]], ['wasser', []]] as [$u, $extra]) {
            $meter = $this->meter($u, $dates, [self::class, 'heatDay'], $extra);
            self::assertNull(WeatherDistribution::kind($u, $meter), $u);
            self::assertSame($this->rows($u, $meter, false), $this->rows($u, $meter), $u . json_encode($extra));
        }
        self::assertNull(WeatherDistribution::kind('gas', ['id' => 'm', 'capture' => 'period']), 'Verbrauch je Zeitraum');
        self::assertNull(WeatherDistribution::kind('heizoel', ['id' => 'm']), 'Lieferart');
        self::assertNull(WeatherDistribution::kind('gas', ['id' => 'g', 'is_group' => true]), 'Gruppe: Summe der Mitglieder');
        self::assertSame('heat', WeatherDistribution::kind('fernwaerme', ['id' => 'm']));
        self::assertSame('heat', WeatherDistribution::kind('waerme', ['id' => 'm']));
        self::assertSame('sun', WeatherDistribution::kind('pv_einspeisung', ['id' => 'm']));
    }

    /**
     * Ohne tragendes Heizmodell gleichmäßig: zu wenige Abstände (unter acht). Und die Grundlast der Verteilung: c des
     * Modells, wenn es mindestens die Hälfte des gemessenen Sommers trägt, sonst die Sommerrate; ohne Heizsignal oder
     * ganz ohne Grundlast keine Verteilung.
     */
    public function testWithoutAHeatModelThatHoldsItStaysEven(): void
    {
        $this->weather('2024-01-01', '2025-07-31');
        $meter = $this->meter('gas', self::fifteenths('2024-09', '2025-02'), [self::class, 'heatDay']);
        self::assertSame($this->rows('gas', $meter, false), $this->rows('gas', $meter), 'fünf Abstände');
        $summer = [[0.0, 30.0, 180.0], [10.0, 31.0, 186.0], [0.0, 31.0, 200.0]];   // [Gradtage, Tage, Verbrauch]: 6,0 / 6,0 / 6,45 kWh am Tag
        self::assertSame(6.0, WeatherDistribution::heatBase(['a' => 5.0, 'c' => 0.0], $summer), 'c = 0: die Sommerrate');
        self::assertSame(6.0, WeatherDistribution::heatBase(['a' => 5.0, 'c' => 2.9], $summer), 'unter der Hälfte: die Sommerrate');
        self::assertSame(3.0, WeatherDistribution::heatBase(['a' => 5.0, 'c' => 3.0], $summer), 'die Hälfte: c');
        self::assertSame(7.5, WeatherDistribution::heatBase(['a' => 5.0, 'c' => 7.5], $summer));
        self::assertNull(WeatherDistribution::heatBase(['a' => 0.0, 'c' => 7.0], $summer), 'kein Heizsignal');
        self::assertNull(WeatherDistribution::heatBase(['a' => 5.0, 'c' => 0.0], [[300.0, 30.0, 1500.0]]), 'kein Sommer, keine Grundlast');
        self::assertSame(2.0, WeatherDistribution::heatBase(['a' => 5.0, 'c' => 2.0], [[300.0, 30.0, 1500.0]]), 'kein Sommer: c');
        self::assertTrue(WeatherDistribution::crossesMonth('2024-11-15', '2024-12-15'));
        self::assertFalse(WeatherDistribution::crossesMonth('2024-11-01', '2024-12-01'), 'bis 30.11.');
        self::assertFalse(WeatherDistribution::crossesMonth('2024-11-30', '2024-12-01'));
        self::assertTrue(WeatherDistribution::crossesMonth('2024-11-30', '2024-12-02'));
    }

    /**
     * PV nach der Einstrahlung: Einspeisung von 16.06. bis 16.08.2024, je Tag 2 kWh je kWh/m². Von Hand: Juni 15 × 5,4,
     * Juli 31 × 5,2, August 15 × 4,4 = 81 + 161,2 + 66 = 308,2 kWh/m², also 162, 322,4 und 132 kWh (zusammen 616,4).
     * Gleichmäßig wären es 616,4 ÷ 61 je Tag: 151,6, 313,3 und 151,6 kWh. Der Erlös bleibt nach Tagen; die
     * PV-Übersicht nennt die Menge dazu (`feed_in_billed_kwh`), die Werkstatt rechnet die Vergütung je kWh damit.
     */
    public function testPvFollowsTheIrradiance(): void
    {
        $this->weather('2024-01-01', '2024-12-31');
        $day = fn(string $d): float => 2.0 * self::RAD[(int)substr($d, 5, 2)];
        $meter = $this->meter('pv_einspeisung', ['2024-06-16', '2024-08-16'], $day);
        $rows = $this->rows('pv_einspeisung', $meter);
        self::assertEqualsWithDelta(162.0, $rows['2024-06']['kwh'], 0.05);
        self::assertEqualsWithDelta(322.4, $rows['2024-07']['kwh'], 0.05);
        self::assertEqualsWithDelta(132.0, $rows['2024-08']['kwh'], 0.05);
        self::assertSame('sun', $rows['2024-07']['distributed_by']);
        self::assertEqualsWithDelta(616.4 * 15 / 61, $rows['2024-06']['billed_kwh'], 0.05);
        $old = $this->rows('pv_einspeisung', $meter, false);
        self::assertEqualsWithDelta(616.4 * 31 / 61, $old['2024-07']['kwh'], 0.05);
        // die Erzeugung ebenso (ohne Faktor je Jahreszeit, solange die Abstände keine 182 Tage tragen)
        $gen = $this->meter('pv_erzeugung', ['2024-06-16', '2024-08-16'], $day);
        $g = $this->rows('pv_erzeugung', $gen);
        self::assertSame('sun', $g['2024-06']['distributed_by']);
        self::assertEqualsWithDelta(162.0, $g['2024-06']['kwh'], 0.05);
        self::assertArrayNotHasKey('billed_kwh', $g['2024-06'], 'ohne Verträge keine abgerechnete Menge (keine Spalte „Abgerechnet“)');
        // ohne Einstrahlung (Ort ohne Abgleich) gleichmäßig
        $temps = $this->store->read('temperatures.json', []);
        $this->store->write('temperatures.json', array_map(fn($t) => array_diff_key($t, ['rad' => 1]), $temps));
        self::assertSame($this->rows('pv_einspeisung', $meter, false), $this->rows('pv_einspeisung', $meter));
        // ebenso, wenn mehr als ein Zehntel der Tage des Abstands keine Einstrahlung hat (14 von 61, das Normal aus den
        // eigenen Tagen gäbe es): lieber gleichmäßig als zu einem Viertel geraten
        $gap = $temps;
        foreach (['2024-06-24', '2024-06-25', '2024-06-26', '2024-06-27', '2024-06-28', '2024-06-29', '2024-06-30',
                  '2024-07-01', '2024-07-02', '2024-07-03', '2024-07-04', '2024-07-05', '2024-07-06', '2024-07-07'] as $d) unset($gap[$d]['rad']);
        $this->store->write('temperatures.json', $gap);
        self::assertSame($this->rows('pv_einspeisung', $meter, false), $this->rows('pv_einspeisung', $meter));
        $this->store->write('temperatures.json', $temps);

        // PV-Übersicht und Werkstatt: Vergütung je kWh aus dem Erlös und der Menge nach Tagen
        $pv = (new PvSummaryService($this->consumption, $this->settings))->compute();
        $june = array_column($pv['monthly'], null, 'ym')['2024-06'];
        self::assertEqualsWithDelta(162.0, $june['einspeisung_kwh'], 0.05);
        self::assertEqualsWithDelta(151.6, $june['feed_in_billed_kwh'], 0.05);
        $byYm = ['2024-06' => ['einspeisung_kwh' => 162.0, 'feed_in_billed_kwh' => 151.6, 'feed_in_revenue_eur' => 12.13]];
        [, $feed] = ScenarioPv::prices([['ym' => '2024-06']], $byYm);
        self::assertEqualsWithDelta(12.13 / 151.6 * 100, $feed['2024-06'], 1e-9, '8,0 ct, nicht 12,13 ÷ 162 = 7,49 ct');
    }

    /**
     * Jahresbericht: die Vergütung je kWh auf der Menge, auf die der Erlös rechnet. Ein Abstand 16.11.2024–16.02.2025:
     * Nach der Einstrahlung bekommt der Dezember (0,6 kWh/m²) weniger als gleichmäßig, das Jahr 2024 also weniger
     * Monatswert als Erlösmenge. 8 ct bleiben 8 ct.
     */
    public function testTheReportPricesTheFeedInByTheBilledAmount(): void
    {
        $this->weather('2024-01-01', '2025-12-31');
        $meter = $this->meter('pv_einspeisung', ['2024-11-16', '2025-02-16'], fn(string $d): float => 2.0 * self::RAD[(int)substr($d, 5, 2)]);
        $this->contracts->create('pv_einspeisung', ['meter_id' => $meter['id'], 'provider' => 'Netz Musterstadt', 'tariff_name' => 'Vergütung',
            'start' => '2024-01-01', 'end' => null, 'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 8.0]]]);
        $rows = $this->rows('pv_einspeisung', $this->meters->list('pv_einspeisung')[0]);
        self::assertLessThan($rows['2024-12']['billed_kwh'], $rows['2024-12']['kwh'], 'Vorbedingung: Dezember nach der Sonne kleiner');
        $model = $this->reportServices()['model'];
        (new \ReflectionProperty($model, 'year'))->setValue($model, 2024);
        [, $feed] = $this->consumption->atDate('2025-07-01', fn() => (new \ReflectionMethod($model, 'gridAndFeedCt'))->invoke($model));
        // auf die Monatswerte gerechnet wären es 6,35 € ÷ 64,2 kWh = 9,9 ct; Rest: Rundung je Monat auf Cent und 0,1 kWh
        self::assertEqualsWithDelta(8.0, $feed, 0.01);
    }

    /** Die Heizgrenze-Vorschläge rechnen auf den tagesanteiligen Monaten (die Verteilung setzt die eingestellte Grenze voraus). */
    public function testTheHeatLimitSuggestionUsesTheMonthsByDays(): void
    {
        $this->loadPlain('messy-household');
        $meter = $this->meters->list('gas')[0];
        $this->consumption->setWeatherDistribution(false, false, false);
        $even = $this->consumption->heatLimitSuggestion('gas', $meter);
        $this->consumption->setWeatherDistribution(null, null, null);
        self::assertSame($even, $this->consumption->heatLimitSuggestion('gas', $meter));
        self::assertNotNull($even);
    }

    private function loadPlain(string $dir): array
    {
        $h = json_decode((string)file_get_contents(self::FIX . "$dir/household.json"), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        return $h;
    }

    /**
     * Das Orakel (Rückfallregel des Pakets): Häuser mit eigener Physik, mittlerer Fehler je voller Monat gegen die
     * Wahrheit. Nach dem Wetter verteilt ist er kleiner als gleichmäßig: Gas am unordentlichen Haushalt (abgestimmt)
     * und am Rand-Haushalt (geurteilt), PV-Erzeugung und Einspeisung am Prüfhaushalt A/V2 (geurteilt). Gemessen mit
     * tools/rueckrechnung.php --block verteilung, so wie die Schalter entschieden sind.
     */
    public function testTheOracleHouseholdsAreCloserToTheTruth(): void
    {
        $json = $this->dataDir . '/verteilung.json';
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__, 3) . '/tools/rueckrechnung.php', '--block', 'verteilung',
            '--runs', 'A/V2', '--gas', 'messy,edge', '--json', $json, '--quiet'])) . ' 2>&1', $out, $rc);
        self::assertSame(0, $rc, implode("\n", $out));
        $r = json_decode((string)file_get_contents($json), true, 512, JSON_THROW_ON_ERROR);
        $cases = ['A/V2 PV' => $r['runs'][0]['verteilung']['pv'], 'A/V2 Einspeisung' => $r['runs'][0]['verteilung']['feed_in'],
                  'unordentlich Gas' => $r['verteilung_gas']['messy'], 'Rand Gas' => $r['verteilung_gas']['edge']];
        foreach ($cases as $name => $x) {
            self::assertTrue($x['valid'], $name);
            self::assertGreaterThanOrEqual(30, $x['months'], $name);
            self::assertTrue($x['better'], "$name: " . json_encode([$x['gleichmaessig'], $x['wetter']]));
            // deutlich, nicht knapp: höchstens 60 % des Fehlers von gleichmäßig
            self::assertLessThan(0.6 * $x['gleichmaessig']['mae'], $x['wetter']['mae'], $name);
        }
        // die Tabelle der Grundlagen (DE und EN) nennt genau diese Zahlen
        $de = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/verstehen/00-overview.md');
        $en = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/en/verstehen/00-overview.md');
        $m3 = fn(array $x, string $dec) => number_format($x['gleichmaessig']['mae'], 1, $dec, '') . ' → ' . number_format($x['wetter']['mae'], 1, $dec, '') . ' m³';
        $kwh = fn(array $x) => round($x['gleichmaessig']['mae']) . ' → ' . round($x['wetter']['mae']) . ' kWh';
        foreach ([[$de, ','], [$en, '.']] as [$doc, $dec]) {
            self::assertStringContainsString('| Gas | ' . $m3($cases['Rand Gas'], $dec) . ' |', $doc);
            self::assertStringContainsString('| Gas | ' . $kwh($cases['unordentlich Gas']) . ' |', $doc);
            self::assertStringContainsString(' | ' . $kwh($cases['A/V2 PV']) . ' |', $doc);
            self::assertStringContainsString(' | ' . $kwh($cases['A/V2 Einspeisung']) . ' |', $doc);
        }
    }

    /** Das Rechenbeispiel der Grundlagen (DE und EN) ist, was die App rechnet (erster Test). */
    public function testTheDocumentedExampleIsWhatTheAppComputes(): void
    {
        $meter = $this->gasHouse();
        $dec = $this->rows('gas', $meter)['2024-12'];
        $de = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/verstehen/00-overview.md');
        $en = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/en/verstehen/00-overview.md');
        self::assertStringContainsString('<!-- doc-claim: weather-distribution (WeatherDistributionTest) -->', $de);
        self::assertStringContainsString('<!-- doc-claim: weather-distribution (WeatherDistributionTest) -->', $en);
        self::assertStringContainsString('= ' . number_format($dec['billed_kwh'], 1, ',', '.') . ' kWh   (billed_kwh)', $de);
        self::assertStringContainsString('= ' . number_format($dec['kwh'], 1, ',', '.') . ' kWh   (Monatswert)', $de);
        self::assertStringContainsString('= ' . number_format($dec['billed_kwh'], 1, '.', ',') . ' kWh   (billed_kwh)', $en);
        self::assertStringContainsString('= ' . number_format($dec['kwh'], 1, '.', ',') . ' kWh   (monthly value)', $en);
    }
}
