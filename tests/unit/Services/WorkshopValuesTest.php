<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Country\De\DeRules;
use Energietracker\Services\WorkshopValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (K2) — Vorschläge der Werkstatt aus den Richtwerten, von Hand gerechnet (Zahlen getippt, nicht aus dem Code).
 * Haus A: Einfamilienhaus, 140 m², Baujahr 1965 (Klasse 1958 bis 1968), Gradtagzahl 3.500 Kd, gemessene Heizwärme 14.000 kWh.
 */
#[CoversClass(WorkshopValues::class)]
final class WorkshopValuesTest extends TestCase
{
    private static function data(): array
    {
        return (new DeRules())->workshopData('2026-12-21');
    }

    public function testPricesBySizeIncludingTheClassEdges(): void
    {
        $pv = self::data()['PV_EUR_PER_KWP']['bands'];
        self::assertSame([null, 2090.0, 2090.0, 1820.0, 1520.0, 1410.0, 1290.0, 1220.0, 1010.0, 1010.0, null],
            array_map(fn($k) => WorkshopValues::band($pv, $k), [3.9, 4.0, 6.0, 6.01, 8.5, 10.0, 11.0, 16.0, 16.01, 30.0, 30.01]));
        $b = self::data()['BATTERY_EUR_PER_KWH']['bands'];
        self::assertSame([null, 510.0, 480.0, 410.0, 360.0, null], array_map(fn($k) => WorkshopValues::band($b, $k), [3.0, 5.0, 7.0, 10.0, 16.0, 17.0]));
    }

    public function testBestRoofYieldBetweenTheSitesOfTheSource(): void
    {
        $p = self::data()['PV_OPERATION']['optimal_yield'];
        self::assertSame(935.0, WorkshopValues::optimalYield($p, 950.0));
        self::assertEqualsWithDelta(1105.0, WorkshopValues::optimalYield($p, 1120.0), 1e-9);
        self::assertEqualsWithDelta(1020.0, WorkshopValues::optimalYield($p, 1035.0), 1e-9, 'Mitte zwischen Norden und Mitte: (935 + 1105) / 2');
        self::assertEqualsWithDelta(1400.0 * 1280.0 / 1300.0, WorkshopValues::optimalYield($p, 1400.0), 1e-9, 'jenseits des Südens mit dem Verhältnis des Südens');
    }

    public function testAgeClassesAndInsulationThickness(): void
    {
        $c = self::data()['U_BEFORE']['age_classes'];
        self::assertSame([0, 0, 1, 3, 3, 7, 8, 8], array_map(fn($y) => WorkshopValues::ageIndex($c, $y), [1890, 1918, 1919, 1958, 1968, 2001, 2002, 2030]));
        // 0,04 · (1/0,24 − 1/0,70) = 0,04 · 2,738095 = 0,1095238 m
        self::assertEqualsWithDelta(10.95238, WorkshopValues::thicknessCm(0.70, 0.24, 0.04), 1e-5);
        self::assertSame(0.0, WorkshopValues::thicknessCm(0.20, 0.24, 0.04), 'schon besser als der Höchstwert: keine Dämmung');
    }

    public function testDegreeDaysAreHeatingDegreeDaysPlusFiveKelvinPerHeatingDay(): void
    {
        $at15 = array_fill(1, 12, 100.0); $below = array_fill(1, 12, 95.0); $above = array_fill(1, 12, 115.0);
        // je Monat 100 + 5 · (115 − 95) = 200
        self::assertSame(2400.0, WorkshopValues::degreeDays($at15, $below, $above));
        self::assertNull(WorkshopValues::degreeDays([1 => 1.0], $below, $above), 'ohne zwölf Monate keine Zahl');
    }

    /** Oberste Geschossdecke, Haus A, von Hand (Werte in der Klasse 1958–1968: massiv 2,1, Holzbalken 0,70). */
    public function testTopFloorOfHouseAByHand(): void
    {
        $x = WorkshopValues::insulation(self::data(), 'top_floor', 140.0, 'efh', 1965, 3500.0, 14000.0);
        self::assertSame(3, $x['age_class']);
        self::assertSame([0.70, 0.70, 2.1], $x['u_before']);
        self::assertSame(0.24, $x['u_after']);
        // 1,33 · 140 / 2 = 93,1 m² (zwei Geschosse); ein Geschoss 186,2 m²
        self::assertEqualsWithDelta([93.1, 93.1, 186.2], $x['area_m2'], 1e-9);
        // 93,1 · 0,46 · 3.500 · 24 / 1000 = 3.597,384 kWh; oben 186,2 · 1,86 · 84 = 29.091,888 kWh
        self::assertEqualsWithDelta([3597.384, 3597.384, 29091.888], $x['saving_kwh'], 1e-6);
        // 3.597,384 / 14.000 = 25,70 %; oben über 100 % der Heizwärme → auf 80 % begrenzt
        self::assertEqualsWithDelta([25.6956, 25.6956, 80.0], $x['heat_pct'], 1e-4);
        self::assertTrue($x['capped']);
        // Preisindex 145,6 / ((124,8 + 126,7 + 127,7 + 128,5) / 4) = 145,6 / 126,925
        self::assertEqualsWithDelta(1.1471341, $x['price_factor'], 1e-7);
        // begehbar: 93,1 · (46,72 + 2,97 · 10,95238) · 1,1471341 = 8.463,60 €; nicht begehbar 93,1 · (6,20 + 1,77 · 10,95238) · f = 2.732,51 €;
        // oben 186,2 · (46,72 + 2,97 · 14,7619) · f = 19.343,90 €
        self::assertEqualsWithDelta([8463.60, 2732.51, 19343.90], $x['eur'], 0.05);
        self::assertTrue($x['needed']);
    }

    /** Außenwand, Haus A: Fläche nach dem Flächenschätzverfahren, U zwischen Massivholz (0,50) und Hochlochziegel (1,4). */
    public function testWallOfHouseAByHand(): void
    {
        $x = WorkshopValues::insulation(self::data(), 'wall', 140.0, 'efh', 1965, 3500.0, 14000.0);
        self::assertSame([0.5, 0.5, 1.4], $x['u_before']);
        // 2 · (0,66 · 70 + 50) − 0,20 · 140 = 164,4; 1 Geschoss kompakt 114,4; 2 Geschosse gestreckt 2 · (0,80 · 70 + 50) − 28 = 184
        self::assertEqualsWithDelta([164.4, 114.4, 184.0], $x['area_m2'], 1e-9);
    }

    /**
     * Abgleich mit der Messung, Haus A: Bauteile nach Tabelle 93,1 · 0,70 + 164,4 · 0,50 + 93,1 · 0,80 = 221,85 W/K; gemessen
     * 14.000 kWh / (3.500 Kd · 24 h) = 166,667 W/K → Faktor 0,7512585. Dach vorher 0,70 · 0,7512585 = 0,525881 W/(m²·K):
     * 93,1 · 0,285881 · 84 = 2.235,70 kWh = 15,969 % der Heizwärme. Die obere Grenze bleibt die Tabelle.
     */
    public function testCalibrationAgainstTheMeasuredHouseByHand(): void
    {
        $k = WorkshopValues::calibration(self::data(), 140.0, 'efh', 1965, 3500.0, 14000.0);
        self::assertEqualsWithDelta(0.7512585, $k, 1e-6);
        $x = WorkshopValues::insulation(self::data(), 'top_floor', 140.0, 'efh', 1965, 3500.0, 14000.0, $k);
        self::assertEqualsWithDelta([0.525881, 0.525881, 2.1], $x['u_before'], 1e-6);
        self::assertSame([0.70, 2.1], $x['u_table']);
        self::assertEqualsWithDelta(2235.70, $x['saving_kwh'][0], 0.01);
        self::assertEqualsWithDelta(15.9693, $x['heat_pct'][0], 1e-4);
        self::assertEqualsWithDelta(29091.888, $x['saving_kwh'][2], 1e-6, 'oben ohne Abgleich');
        // ein Haus, das mehr verliert als die Tabelle sagt, bekommt keinen Zuschlag (höchstens 1)
        self::assertSame(1.0, WorkshopValues::calibration(self::data(), 140.0, 'efh', 1965, 3500.0, 40000.0));
        self::assertNull(WorkshopValues::calibration(self::data(), 140.0, 'efh', 1965, 3500.0, null), 'ohne Heizwärme kein Abgleich');
    }

    public function testFlatsAndApartmentBlocksAreNotEstimated(): void
    {
        foreach (['whg', 'mfh'] as $t) self::assertNull(WorkshopValues::insulation(self::data(), 'top_floor', 70.0, $t, 1965, 3500.0, 9000.0), $t);
        self::assertNull(WorkshopValues::insulation([], 'top_floor', 140.0, 'efh', 1965, 3500.0, 14000.0), 'ohne Länderwerte offen');
        $rh = WorkshopValues::insulation(self::data(), 'wall', 120.0, 'rh', 1965, 3500.0, 12000.0);
        // Reihenhaus: Vorschlag mit zwei Nachbarn: 2 · (0,66 · 60 + 10) − 24 = 75,2
        self::assertEqualsWithDelta(75.2, $rh['area_m2'][0], 1e-9);
    }

    public function testANewHouseNeedsNoInsulation(): void
    {
        $x = WorkshopValues::insulation(self::data(), 'top_floor', 140.0, 'efh', 2010, 3500.0, 14000.0);
        self::assertSame([0.20, 0.20, 0.20], $x['u_before']);
        self::assertFalse($x['needed']);
        self::assertSame([0.0, 0.0, 0.0], $x['saving_kwh']);
        self::assertSame([0.0, 0.0, 0.0], $x['eur']);
    }
}
