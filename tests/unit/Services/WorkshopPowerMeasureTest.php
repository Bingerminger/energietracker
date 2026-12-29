<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ScenarioStages;
use Energietracker\Tests\Support\WorkshopHouseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#147) — eine eigene Maßnahme „x % weniger Strom“ meint den Haushalt. Hängt eine Wärmepumpe mit eigenem Vertrag hinter dem
 * Hauptzähler, zählt ihre Menge dort mit, sie spart aber nicht mit: dieselbe Ersparnis wie mit eigenem Zählpunkt.
 */
#[CoversClass(ScenarioStages::class)]
final class WorkshopPowerMeasureTest extends WorkshopHouseTestCase
{
    /** Haushalt 8 kWh am Tag zu 32 ct, Wärmepumpe 5 kWh am Tag zu 24 ct mit eigenem Vertrag, dahinter oder daneben. */
    private function house(bool $behind): void
    {
        $this->rebuild();
        $this->meter('strom', 'm_haus', $behind ? 13.0 : 8.0);
        $this->meter('strom', 'm_wp', 5.0, 0.0, 1.0, ['role' => 'heat_pump'] + ($behind ? ['parent_meter_id' => 'm_haus'] : []));
        $this->contract('strom', 'm_haus', 32.0, 12.0);
        $this->contract('strom', 'm_wp', 24.0, 8.0);
        $this->wire();
    }

    private static function measure(float $pct): array
    {
        return ['saving' => ['measures' => [['id' => 'm1', 'label' => 'Geräte', 'power_pct' => $pct]]]];
    }

    public function testTheHeatPumpBehindTheMeterDoesNotSaveAlong(): void
    {
        $saved = [];
        foreach ([false, true] as $behind) {
            $this->house($behind);
            $r = $this->ask(self::measure(25));
            $saved[] = self::steps($r)['measures'];
            // die Wärmepumpe bleibt, wie sie ist
            [$a, $b] = [self::carrier($r['stages']['today'], 'strom_heat_pump'), self::carrier($r['stages']['saved'], 'strom_heat_pump')];
            self::assertSame([$a['qty'], $a['eur_year']], [$b['qty'], $b['eur_year']]);
        }
        // Hand: 8 kWh × 365 Tage × 25 % × 32 ct = 233,60 €
        self::assertEqualsWithDelta([-233.60, -233.60], $saved, 0.1, 'eigener Zählpunkt und dahinter');
        // auch 90 % weniger lassen am Hausanschluss mindestens den Strom der Wärmepumpe
        $r = $this->ask(self::measure(90));
        self::assertEqualsWithDelta(365 * (0.8 + 5), self::carrier($r['stages']['saved'], 'strom')['qty'], 1.0);
    }

    /** Dauerverbrauch und Maßnahme zusammen: erst die festen Watt, dann der Anteil, beides am Haushalt. */
    public function testStandbyAndMeasureTogether(): void
    {
        $this->house(true);
        $r = $this->ask(['saving' => ['standby_watt' => 50] + self::measure(20)['saving']]);
        // Hand: Haushalt 8 − 1,2 = 6,8 kWh, davon 80 % = 5,44; mit der Wärmepumpe 10,44 kWh am Tag
        self::assertEqualsWithDelta(365 * 10.44, self::carrier($r['stages']['saved'], 'strom')['qty'], 1.0);
        self::assertEqualsWithDelta(-365 * 2.56 * 0.32, $r['stages']['saved']['eur_year'] - $r['stages']['today']['eur_year'], 0.1);
    }

    /** Mit eigener PV zählt der Verbrauch (Bezug und selbst genutzte Sonne): weniger Bezug und mehr Einspeisung ergeben den Anteil am Haushalt. */
    public function testWithSolarTheShareCountsOnConsumption(): void
    {
        $this->rebuild();
        // Bezug 13 kWh am Tag, dazu die selbst genutzte Sonne: Der Haushalt ohne Wärmepumpe ist Bezug + Sonne − 5
        $this->meter('strom', 'm_haus', 13.0);
        $this->meter('strom', 'm_wp', 5.0, 0.0, 1.0, ['role' => 'heat_pump', 'parent_meter_id' => 'm_haus']);
        $this->contract('strom', 'm_haus', 32.0, 12.0);
        $this->contract('strom', 'm_wp', 24.0, 8.0);
        $this->pv(5.0, 0.6);
        $this->wire();
        $r = $this->ask(self::measure(25));
        $w = []; $pv = $this->hh->pvYear(self::TODAY, $w);
        $use = array_sum(array_map(fn($m) => $m['base']['gen'] - $m['base']['feed'] + $m['base']['import'], $pv['months']));
        $a = $r['stages']['today']; $b = $r['stages']['saved'];
        $less = self::carrier($a, 'strom')['qty'] - self::carrier($b, 'strom')['qty'] + self::carrier($b, 'pv_einspeisung')['qty'] - self::carrier($a, 'pv_einspeisung')['qty'];
        self::assertEqualsWithDelta(0.25 * ($use - 5 * 365), $less, 5.0);
    }
}
