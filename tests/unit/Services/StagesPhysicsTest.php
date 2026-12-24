<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\HeatingPhysics;
use Energietracker\Services\HomeSolar;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioMoney;
use Energietracker\Services\ScenarioPv;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (K1) — Werkstatt in drei Stufen, die reinen Bausteine von Hand gerechnet: Heizflächen und Arbeitszahl, Sonne und
 * Speicher je Stunde, Geld über die Jahre. Erwartungen sind getippt, der Rechenweg steht im Kommentar.
 */
#[CoversClass(HeatingPhysics::class)]
#[CoversClass(HomeSolar::class)]
#[CoversClass(ScenarioMoney::class)]
final class StagesPhysicsTest extends TestCase
{
    // ── Heizung ─────────────────────────────────────────────────────────

    /**
     * Alte Heizkörper 75/65 bei −12 °C, Raum 20 °C, Exponent 1,3: mittlere Übertemperatur 50 K, halbe Spreizung 5 K.
     *   +7 °C: φ = 13/32 = 0,40625; 50 × 0,40625^(1/1,3) = 25,0; Vorlauf 20 + 25,0 + 2,0 = 47,0
     *   +2 °C: φ = 0,5625 → 54,9 · −2 °C: φ = 0,6875 → 60,9 (Rücklauf 54,0)
     */
    public function testFlowOfOldRadiators(): void
    {
        foreach ([[7.0, 47.0], [2.0, 54.9], [-2.0, 60.9], [-12.0, 75.0]] as [$t, $flow]) self::assertEqualsWithDelta($flow, HeatingPhysics::flow('old', $t)['flow'], 0.05, "$t °C");
        self::assertEqualsWithDelta(65.0, HeatingPhysics::flow('old', -12.0)['return'], 1e-9, 'Auslegung');
        self::assertEqualsWithDelta(54.0, HeatingPhysics::flow('old', -2.0)['return'], 0.05);
        self::assertEqualsWithDelta(20.0, HeatingPhysics::flow('old', 20.0)['flow'], 1e-9, 'ohne Last die Raumtemperatur');
        self::assertEqualsWithDelta([55.0, 35.0], [HeatingPhysics::flow('large', -12.0)['flow'], HeatingPhysics::flow('floor', -12.0)['flow']], 1e-9);
        // gedämmt: dieselben Heizkörper brauchen weniger Vorlauf; kühlere Räume ebenso
        self::assertLessThan(HeatingPhysics::flow('old', 0.0)['flow'], HeatingPhysics::flow('old', 0.0, 0.85)['flow']);
        self::assertLessThan(HeatingPhysics::flow('old', 0.0)['flow'], HeatingPhysics::flow('old', 0.0, 1.0, 19.0)['flow']);
    }

    /** Umschaltpunkt: 29,4 ct ÷ (9,4 ct ÷ 0,9) = 2,81. Heizlast: 13.500 kWh ÷ (2.500 Kd × 24 h) × 27 K = 6,075 kW. */
    public function testBreakEvenAndHeatLoad(): void
    {
        self::assertEqualsWithDelta(2.815, HeatingPhysics::breakEven(0.294, 0.094, 0.9), 0.001);
        self::assertEqualsWithDelta(6.075, HeatingPhysics::heatLoadKw(13500.0, 2500.0, 15.0), 1e-9);
        self::assertNull(HeatingPhysics::heatLoadKw(13500.0, 0.0, 15.0));
    }

    /** Vier Tage im Januar: 10, 2, 0 und −8 °C, Grenze 15: Heizgradtage 5 + 13 + 15 + 23 = 56. */
    private static function days(): array
    {
        $list = [];
        foreach ([10.0, 2.0, 0.0, -8.0] as $i => $t) $list[] = ['date' => sprintf('2025-01-%02d', $i + 1), 't' => $t];
        return HeatingPhysics::days($list, 15.0);
    }

    public function testDaysShareTheMonthByDegreeDays(): void
    {
        $d = self::days();
        self::assertEqualsWithDelta([5 / 56, 13 / 56, 15 / 56, 23 / 56], $d['heat'], 1e-12);
        self::assertEqualsWithDelta([0.25, 0.25, 0.25, 0.25], $d['even'], 1e-12);
    }

    /**
     * 5.600 kWh Heizwärme (500, 1.300, 1.500, 2.300 je Tag), 400 kWh Warmwasser (100 je Tag), alte Heizkörper.
     *   nur Wärmepumpe  alles aus der Wärmepumpe
     *   so oft wie möglich  10 und 2 °C ganz (Vorlauf unter 55). 0 °C: φ = 0,625, Vorlauf 57,95, Rücklauf 51,70; die
     *                   Wärmepumpe hebt von 51,70 auf 55, der Kessel den Rest: Anteil 3,30 ÷ 6,25 = 0,53. −8 °C: Rücklauf
     *                   60,9, über 55, also nichts. Warmwasser (55 °C) ganz. Zusammen 500 + 1.300 + 0,53 × 1.500 + 400
     *   immer das Günstigere  mit einem hohen Umschaltpunkt nur der milde Tag
     */
    public function testHybridPerDay(): void
    {
        $d = self::days();
        $heat = [1 => 5600.0] + array_fill(1, 12, 0.0); $water = [1 => 400.0] + array_fill(1, 12, 0.0);
        $hp = HeatingPhysics::split($d, $heat, $water, 'heat_pump', 'old', 0.38);
        self::assertEqualsWithDelta(6000.0, $hp['hp_heat'], 1e-6);
        self::assertEqualsWithDelta(0.0, $hp['boiler'][1], 1e-9);
        self::assertEqualsWithDelta($hp['hp_heat'] / $hp['power'][1], $hp['jaz'], 1e-9);

        $max = HeatingPhysics::split($d, $heat, $water, 'hybrid_max', 'old', 0.38);
        $f = HeatingPhysics::flow('old', 0.0);
        self::assertEqualsWithDelta([57.95, 51.70], [$f['flow'], $f['return']], 0.01);
        $part = (55.0 - $f['return']) / ($f['flow'] - $f['return']);
        self::assertEqualsWithDelta(0.528, $part, 0.002);
        self::assertEqualsWithDelta(500 + 1300 + $part * 1500 + 400, $max['hp_heat'], 1e-6);
        self::assertEqualsWithDelta(6000.0, $max['hp_heat'] + $max['boiler'][1], 1e-6, 'Wärmepumpe und Kessel ergeben die Wärme');
        self::assertGreaterThan($hp['jaz'], $max['jaz'], 'ohne die kalten Tage eine bessere Arbeitszahl');

        // Arbeitszahlen bei Güte 0,38: 10 °C mit Vorlauf 41,9 → 3,75; Warmwasser bei 10 °C → 2,77; bei 2 °C 54,9 → 2,36
        $low = HeatingPhysics::split($d, $heat, $water, 'hybrid_cheapest', 'old', 0.38, 1.0, 20.0, array_fill(1, 12, 3.0));
        self::assertEqualsWithDelta(500.0, $low['hp_heat'], 1e-6, 'nur der milde Tag ist ab 3,0 günstiger');
        self::assertEqualsWithDelta(3.75, $low['jaz'], 0.01);
        $all = HeatingPhysics::split($d, $heat, $water, 'hybrid_cheapest', 'old', 0.38, 1.0, 20.0, array_fill(1, 12, 1.0));
        self::assertEqualsWithDelta($max['hp_heat'], $all['hp_heat'], 1e-6, 'ist Strom immer günstiger, ist es dasselbe wie so oft wie möglich');
        self::assertSame(0.0, HeatingPhysics::split($d, $heat, $water, 'hybrid_cheapest', 'old', 0.38, 1.0, 20.0, array_fill(1, 12, INF))['hp_heat']);
    }

    /** Die Güte ist so geeicht, dass größere Heizkörper die vorgegebene Jahresarbeitszahl ergeben. */
    public function testQualityMeetsTheReference(): void
    {
        $d = self::days();
        $heat = [1 => 5600.0] + array_fill(1, 12, 0.0); $water = [1 => 400.0] + array_fill(1, 12, 0.0);
        $q = HeatingPhysics::quality($d, $heat, $water, 3.0);
        self::assertEqualsWithDelta(3.0, HeatingPhysics::split($d, $heat, $water, 'heat_pump', 'large', $q)['jaz'], 1e-9);
        self::assertLessThan(3.0, HeatingPhysics::split($d, $heat, $water, 'heat_pump', 'old', $q)['jaz']);
        self::assertGreaterThan(3.0, HeatingPhysics::split($d, $heat, $water, 'heat_pump', 'floor', $q)['jaz']);
        $t = HeatingPhysics::switchTemperature('old', $q, 2.81);
        self::assertGreaterThanOrEqual(2.81, HeatingPhysics::cop($q, HeatingPhysics::flow('old', $t)['flow'], $t));
        self::assertLessThan(2.81, HeatingPhysics::cop($q, HeatingPhysics::flow('old', $t - 0.5)['flow'], $t - 0.5));
        self::assertNull(HeatingPhysics::switchTemperature('old', $q, 99.0));
    }

    // ── Sonne ───────────────────────────────────────────────────────────

    /** Raster aus `$n` Stunden im Januar. */
    private static function grid(array $r, array $e, array $sun, ?array $cons = null): array
    {
        $n = count($r);
        return ['m' => array_fill(0, $n, 1), 'd' => array_map(fn($t) => intdiv($t, 24), range(0, $n - 1)), 'r' => $r, 'e' => $e, 'c' => $cons ?? $r, 'sun' => $sun,
                'hw' => array_fill(0, $n, 1 / 24), 'ew' => array_fill(0, $n, 1 / 24), 'hours' => array_fill(0, intdiv($n + 23, 24), min(24, $n)), 'days_in' => [1 => 1]];
    }

    /**
     * Vier Stunden, Bedarf je 1 kWh, 6 kWh Sonne zur Hälfte in Stunde 1 und 2, Speicher 2 kWh (je Stunde höchstens 1 kWh):
     *   ohne Speicher  Bezug Stunde 0 und 3 = 2 kWh, eingespeist 2 + 2 = 4 kWh
     *   mit Speicher   Stunde 1 und 2 laden je 1 kWh; Stunde 3 entlädt min(1, 1, 2 × 0,9) = 1 kWh → Bezug 1, eingespeist 2
     */
    public function testSunAndBatteryByHand(): void
    {
        $g = self::grid([1.0, 1.0, 1.0, 1.0], [0.0, 0.0, 0.0, 0.0], [0.0, 0.5, 0.5, 0.0]);
        $re = ['r' => $g['r'], 'e' => $g['e']];
        $x = HomeSolar::run($g, $re, 6.0, 0.0);
        self::assertEqualsWithDelta([2.0, 4.0], [$x['import'][1], $x['feed'][1]], 1e-12);
        $b = HomeSolar::run($g, $re, 6.0, 2.0);
        self::assertEqualsWithDelta([1.0, 2.0], [$b['import'][1], $b['feed'][1]], 1e-12);
        // alle Sonne in Stunde 1: In einer Stunde lädt er höchstens 1 kWh; Stunde 2 bekommt 0,9 davon → Bezug 1 + 0,1 + 1
        $one = HomeSolar::run(['sun' => [0.0, 1.0, 0.0, 0.0]] + $g, $re, 6.0, 2.0);
        self::assertEqualsWithDelta([2.1, 4.0], [$one['import'][1], $one['feed'][1]], 1e-12);
        $no = HomeSolar::run($g, $re, 0.0, 2.0);
        self::assertEqualsWithDelta([4.0, 0.0], [$no['import'][1], $no['feed'][1]], 1e-12, 'ein Speicher ohne Sonne bringt nichts');
    }

    /** Weniger Verbrauch senkt erst den Bezug, der Rest geht ins Netz; neue Last nimmt erst die Einspeisung. */
    public function testLessUseAndNewLoad(): void
    {
        // Stunde 0: 1 kWh Bezug, 1 verbraucht; Stunde 1: 3 kWh aus der eigenen Sonne verbraucht, 2 eingespeist
        $g = self::grid([1.0, 0.0], [0.0, 2.0], [0.0, 0.0], [1.0, 3.0]);
        $x = HomeSolar::residual($g, array_fill(1, 12, 0.9), null, null, null);
        self::assertEqualsWithDelta([0.9, 0.0], $x['r'], 1e-12);
        self::assertEqualsWithDelta([0.0, 2.3], $x['e'], 1e-12);
        // 4,8 kWh Laden am Tag, je Stunde ein Vierundzwanzigstel = 0,2 kWh
        $x = HomeSolar::residual($g, array_fill(1, 12, 1.0), null, null, array_fill(1, 12, 4.8));
        self::assertEqualsWithDelta([1.2, 0.0], $x['r'], 1e-12);
        self::assertEqualsWithDelta([0.0, 1.8], $x['e'], 1e-12);
    }

    /** Dieselbe Regel wie die PV-Werkstatt: Auf denselben Plätzen ergibt sich dasselbe (dort je Viertelstunde ¼ der Leistung). */
    public function testTheSameAsTheQuarterHourModel(): void
    {
        $n = 24 * 31; $r = $e = $gen = $sun = [];
        for ($t = 0; $t < $n; $t++) { $h = $t % 24; $gen[$t] = max(0.0, sin(M_PI * ($h - 6) / 12)) * (1 + $t % 5) / 3; $use = 0.4 + (($t * 7) % 11) / 10; $r[$t] = max(0.0, $use - $gen[$t]); $e[$t] = max(0.0, $gen[$t] - $use); }
        $sum = array_sum($gen);
        $g = self::grid($r, $e, array_map(fn($x) => $x / $sum, $gen));
        $x = ['year' => 2025, 'gen' => $gen, 'feed' => $e, 'import' => $r, 'charge' => array_fill(0, $n, 0.0), 'discharge' => array_fill(0, $n, 0.0), 'month' => $g['m'], 'day' => $g['d']];
        $lv = ScenarioPv::levers(['pv_size_pct' => 60, 'battery_kwh' => 5]);
        $lv['rate'] *= 4.0;   // Plätze von einer Stunde statt einer Viertelstunde
        $a = ScenarioPv::simulateSlots($x, $lv)[0];
        $b = HomeSolar::run($g, ['r' => $r, 'e' => $e], 0.6 * $sum, 5.0);
        self::assertEqualsWithDelta([$a['import'], $a['feed']], [$b['import'][1], $b['feed'][1]], 1e-9);
    }

    public function testShapesAndSunHours(): void
    {
        self::assertEqualsWithDelta(array_fill(0, 24, 1 / 24), HomeSolar::shape('even'), 1e-12);
        // abends doppelt: 20 Stunden einfach, 4 doppelt = 28 Teile
        $s = HomeSolar::shape('evening');
        self::assertEqualsWithDelta([1 / 28, 2 / 28, 2 / 28, 1 / 28], [$s[16], $s[17], $s[20], $s[21]], 1e-12);
        $june = HomeSolar::sunHours(172, 51.3, 12.4, true); $dec = HomeSolar::sunHours(355, 51.3, 12.4, false);
        self::assertEqualsWithDelta(1.0, array_sum($june), 1e-12);
        $lit = fn(array $x) => count(array_filter($x, fn($v) => $v > 0));
        self::assertGreaterThanOrEqual(16, $lit($june)); self::assertLessThanOrEqual(8, $lit($dec));
        self::assertSame(13, array_search(max($june), $june, true), 'Sommerzeit: am höchsten kurz nach 13 Uhr');
        self::assertSame(12, array_search(max($dec), $dec, true));
    }

    // ── Geld ────────────────────────────────────────────────────────────

    private static function money(float $ref, float $with, float $net, array $f = []): array
    {
        return ScenarioMoney::over(['power' => $ref], ['power' => $with], $net, $f + ['mode' => 'own', 'own_eur' => null, 'loan_interest_pct' => null, 'loan_years' => null, 'growth' => [],
            'maintenance_eur_year' => 0.0, 'replacements' => [], 'discount_pct' => null, 'years' => 20]);
    }

    /** 10.000 € zu 4 % über 10 Jahre: 101,25 € im Monat (10.000 × 0,0033333 ÷ (1 − 1,0033333^−120)). */
    public function testAnnuity(): void
    {
        self::assertEqualsWithDelta(101.25, ScenarioMoney::annuity(10000.0, 4.0, 120), 0.005);
        self::assertEqualsWithDelta(100.0, ScenarioMoney::annuity(12000.0, 0.0, 120), 1e-9);
        self::assertSame(0.0, ScenarioMoney::annuity(0.0, 4.0, 120));
    }

    /** 7.500 € aus Erspartem, 676,88 € im Jahr gespart: 7.500 ÷ 56,407 = 132,96 → Monat 133 = 11 Jahre und 1 Monat. */
    public function testPaidFromSavings(): void
    {
        $m = self::money(2644.92, 1968.04, 7500.0);
        self::assertSame(133, $m['paid_month']);
        self::assertSame([11, 1], ScenarioMoney::yearsAndMonths($m['paid_month']));
        self::assertEqualsWithDelta(20 * 676.88 - 7500, $m['plus_eur'], 1e-6);
        self::assertCount(21, $m['years']);
        self::assertSame(1, $m['relief_month']);
        self::assertFalse($m['never'] || $m['beyond_horizon']);
        // länger als der Verlauf: der Monat steht trotzdem da; nie: nur, wenn nichts gespart wird
        $late = self::money(1000.0, 500.0, 11000.0);
        self::assertSame([264, true, false], [$late['paid_month'], $late['beyond_horizon'], $late['never']]);
        self::assertSame([null, true], [self::money(1000.0, 1010.0, 100.0)['paid_month'], self::money(1000.0, 1010.0, 100.0)['never']]);
        self::assertSame(0, self::money(1000.0, 1000.0, 0.0)['paid_month'], 'nichts angeschafft, nichts zu bezahlen');
    }

    /**
     * Kredit 12.000 € ohne Zins über 10 Jahre = 100 € im Monat, gespart 50 € im Monat: zehn Jahre lang 50 € mehr im Monat,
     * nach 120 Monaten 6.000 € im Minus, danach 50 € weniger: bezahlt nach weiteren 120 Monaten.
     */
    public function testLoan(): void
    {
        $m = self::money(1200.0, 600.0, 12000.0, ['mode' => 'loan', 'loan_interest_pct' => 0.0, 'loan_years' => 10]);
        self::assertEqualsWithDelta([0.0, 12000.0, 100.0], [$m['own_eur'], $m['loan_eur'], $m['rate_eur_month']], 1e-9);
        self::assertSame([240, 121, 120], [$m['paid_month'], $m['relief_month'], $m['dearer_months']]);
        self::assertEqualsWithDelta(-6000.0, $m['years'][10]['sum_eur'], 1e-6);
        // gemischt: 3.000 € Erspartes, der Rest Kredit
        $x = self::money(1200.0, 600.0, 12000.0, ['mode' => 'mix', 'own_eur' => 3000.0, 'loan_interest_pct' => 0.0, 'loan_years' => 10]);
        self::assertEqualsWithDelta([3000.0, 9000.0, 75.0], [$x['own_eur'], $x['loan_eur'], $x['rate_eur_month']], 1e-9);
        self::assertSame(240, $x['paid_month'], 'ohne Zins derselbe Monat');
        // mit Zins später
        self::assertGreaterThan(240, self::money(1200.0, 600.0, 12000.0, ['mode' => 'loan', 'loan_interest_pct' => 4.0, 'loan_years' => 10])['paid_month']);
    }

    /** Wartung 120 € im Jahr halbiert hier die Ersparnis; ein Ersatz im 11. Jahr zieht die Summe noch einmal unter null. */
    public function testMaintenanceAndReplacement(): void
    {
        self::assertSame(120, self::money(1000.0, 760.0, 1200.0, ['maintenance_eur_year' => 120.0])['paid_month']);
        $m = self::money(1000.0, 880.0, 600.0, ['replacements' => [['key' => 'battery', 'after_years' => 10, 'eur' => 900.0]]]);
        // nach 5 Jahren +0, nach 10 Jahren +600, Ersatz −900: −290 nach 121 Monaten; wieder null nach 150 Monaten
        self::assertSame(150, $m['paid_month']);
        self::assertEqualsWithDelta(120 * 20 - 600 - 900, $m['plus_eur'], 1e-6);
        self::assertEqualsWithDelta(900.0, $m['years'][11]['replacement_eur'], 1e-9);
    }

    /** Preisentwicklung und Zins: derselbe Kapitalwert wie die Haushaltsrechnung. */
    public function testPresentValueLikeTheHousehold(): void
    {
        $m = self::money(1200.0, 844.9, 3000.0, ['growth' => ['power' => 2.0], 'discount_pct' => 3.0]);
        $p = ScenarioHousehold::payback(3000.0, -355.10, null, null, 2.0, 20, 3.0);
        self::assertEqualsWithDelta($p['npv_eur'], $m['npv_eur'], 0.01);
        self::assertSame($p['years'], (int)ceil($m['paid_month'] / 12));
        self::assertEqualsWithDelta(end($p['curve'])['eur'], $m['plus_eur'], 0.01);
    }
}
