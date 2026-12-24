<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Country\Registry;
use Energietracker\Services\WorkshopPara14a;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (W4) — die reine Rechnung von § 14a in der Werkstatt (WorkshopPara14a::context, ::year) an erfundenen Zahlen, von Hand.
 *
 * Jahr 2027, Netz-Arbeitspreis 9,52 ct brutto: Modul 1 = 80 + 750 × 0,0952 = **151,40 €**; d = 5,712 ct; Umlagen
 * (0,451 + 1,143) × 1,19 = 1,89686 ct (nur Wärmepumpe mit neuem Zählpunkt); K = 12 × 12 € + 50 € = **194 €**.
 */
#[CoversClass(WorkshopPara14a::class)]
final class WorkshopPara14aYearTest extends ServiceTestCase
{
    private const DAYS = [1 => 31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

    /** @param array<string,mixed> $in @param array<string,mixed> $over */
    private static function ctx(array $in = [], array $over = []): array
    {
        return array_replace(['year' => 2027, 'module1' => null,
            'household' => ['meter_id' => 'm_haus', 'contract_id' => 'c_haus', 'module' => null, 'base_eur_month' => 12.0, 'ct' => 30.0],
            'metering_cap' => 50.0, 'feed_in_ct' => 8.2, 'lever' => [],
            'in' => $in + ['ap_ct' => 9.52, 'ap_net' => false, 'module' => 'best', 'new_point' => 'cascade', 'install_eur' => null]], $over);
    }

    /** @param array<string,mixed> $over */
    private static function y(array $over): array
    {
        return $over + ['lever' => false, 'qty' => [], 'import' => null, 'ev' => null, 'hp' => null, 'days' => self::DAYS, 'sun' => false, 'force' => null];
    }

    private function year(array $ctx, array $y): array
    {
        return WorkshopPara14a::year(Registry::current($this->settings)->charges(), $ctx, $y);
    }

    private static function flat(float $kwh): array
    {
        return array_fill(1, 12, $kwh);
    }

    /** Modul 1 gilt je Marktlokation: Hat der Hausanschluss es schon, bringt die neue Wallbox nichts dazu. */
    public function testModule1AlreadyAtTheGridConnection(): void
    {
        $r = $this->year(self::ctx([], ['household' => ['module' => 1] + self::ctx()['household']]), self::y(['ev' => self::flat(200.0)]));
        self::assertSame(['module1', true, 0.0, 0.0], [$r['devices'][0]['module'], $r['devices'][0]['module1_shared'], $r['devices'][0]['amount_eur'], $r['total']]);
        $r = $this->year(self::ctx(), self::y(['ev' => self::flat(200.0)]));
        self::assertSame(['module1', false, 151.4, 151.4], [$r['devices'][0]['module'], $r['devices'][0]['module1_shared'], $r['devices'][0]['amount_eur'], $r['total']]);
        // je Monat nach Tagen: Januar 151,40 × 31 / 365
        self::assertEqualsWithDelta(151.4 * 31 / 365, $r['eur'][1], 1e-9);
    }

    /** Ein eingetragener Arbeitspreis geht vor dem Modul-1-Betrag eines Vertrags; ohne beides fehlt er. */
    public function testEnteredPriceWinsOverTheContract(): void
    {
        $m1 = ['module1' => ['value' => 152.4, 'from' => '2024-04-01', 'contract_id' => 'c_wp']];
        self::assertSame(151.4, $this->year(self::ctx([], $m1), self::y(['ev' => self::flat(200.0)]))['devices'][0]['module1_eur']);
        self::assertSame(152.4, $this->year(self::ctx(['ap_ct' => null], $m1), self::y(['ev' => self::flat(200.0)]))['devices'][0]['module1_eur']);
        $open = $this->year(self::ctx(['ap_ct' => null]), self::y(['ev' => self::flat(200.0)]));
        self::assertSame([[['key' => 'p14a_ap_ct', 'for' => 'p14a']], null, []], [$open['missing'], $open['eur'], $open['devices']]);
        self::assertNull(WorkshopPara14a::year(Registry::current($this->settings)->charges(), self::ctx(), self::y([])), 'ohne Gerät nichts');
    }

    /**
     * Neue Wärmepumpe 600 kWh je Monat (7.200 kWh), mit PV: Bezug am Hausanschluss im März nur 300 kWh, die Sonne deckt
     * zuerst den Haushalt → Netzbezug 7.200 − 300 = **6.900 kWh**.
     *   Kaskade: 0,0760886 × 6.900 − 194 = 525,01134 − 194 = **331,01 €** > 151,40 → mit Umbau Modul 2; März
     *   0,0760886 × 300 − 194 × 31 / 365 = 22,82658 − 16,47671 = 6,34987 €
     *   daneben: 0,0760886 × 7.200 − 194 − 300 × (30 − 8,2) / 100 = 547,83792 − 194 − 65,40 = **288,44 €**
     *   ohne Umbau: Modul 1, Modul 2 brächte 331,01 − 151,40 = **179,61 €** mehr (`install_open`)
     */
    public function testNewHeatPumpGridDrawSunFirstAndParallel(): void
    {
        $import = self::flat(800.0); $import[3] = 300.0;
        $y = self::y(['hp' => self::flat(600.0), 'import' => $import, 'sun' => true]);
        $r = $this->year(self::ctx(['install_eur' => 900.0]), $y);
        $d = $r['devices'][0];
        self::assertSame(['module2', 6900.0, 331.01, 900.0], [$d['module'], $d['kwh'], $d['amount_eur'], $r['install_eur']]);
        // die Monate verteilen d + u aus dem gerundeten Betrag, (331,01 + 194) ÷ 6.900 = 0,0760886 €/kWh, und ergeben genau 331,01 €;
        // der zweite Durchgang des Hybrids bekommt den Grenzpreis aus den Sätzen der Antwort, 5,712 + 1,897 = 7,609 ct, in jeder
        // Kombination derselbe
        self::assertSame(0.07609, $r['new_module2_ct']);
        self::assertEqualsWithDelta(6.34987, $r['eur'][3], 1e-3);
        self::assertSame(331.01, $r['total']);
        $p = $this->year(self::ctx(['install_eur' => 900.0, 'new_point' => 'parallel']), $y)['devices'][0];
        self::assertSame(['module2', 7200.0, 65.4, 288.44], [$p['module'], $p['kwh'], $p['result']['self_use_loss_eur'], $p['amount_eur']]);
        $open = $this->year(self::ctx(), $y)['devices'][0];
        self::assertSame(['module1', 151.4, 179.61, 'install_open', false], [$open['module'], $open['amount_eur'], $open['module2_more_eur'], $open['reason_code'], $open['module2_counted']]);
        // Modul 2 als Wahl ohne Umbau: gerechnet, der Umbau fehlt
        $forced = $this->year(self::ctx(['module' => 'module2']), $y);
        self::assertSame(['module2', [['key' => 'p14a_install_eur', 'for' => 'p14a']]], [$forced['devices'][0]['module'], $forced['missing']]);
        // zweiter Durchgang des Hybrids: Modul 2 erzwungen, auch wenn Modul 1 mehr brächte
        $small = self::y(['hp' => self::flat(100.0), 'import' => self::flat(800.0), 'sun' => true, 'force' => 'module2']);
        self::assertSame('module2', $this->year(self::ctx(), $small)['devices'][0]['module']);
    }

    /**
     * Stufe 2, Wallbox hinter dem Haushaltszähler, 8.000 kWh: Modul 2 brächte 0,05712 × 8.000 − 194 = 262,96 €, zählt aber nie
     * (neuer Zählpunkt, F4 A): Modul 1 = 151,40 €, mehr 111,56 €, mit Umbau 900 € zurück nach 900 ÷ 111,56 = 8,07 → **8,1 Jahren**.
     * Eine Wärmepumpe an ihrem eigenen Zählpunkt (6.000 kWh in der Werkstatt): Modul 2 = 0,05712 × 6.000 = **342,72 €** (ohne K und
     * Umlagen, die gelten dort in beiden Modulen) > 151,40 → Modul 2.
     */
    public function testLeverBehindTheHouseholdAndAtAnOwnPoint(): void
    {
        $wb = ['id' => 'm_wb', 'name' => 'Wallbox', 'role' => 'ev_charger', 'own_point' => false, 'estimated' => false, 'carrier' => null, 'share' => 1.0,
               'kwh' => 8000.0, 'kwh_basis' => 'measured', 'kwh_year' => 2025];
        $r = $this->year(self::ctx(['install_eur' => 900.0], ['lever' => [$wb]]), self::y(['lever' => true]))['devices'][0];
        self::assertSame(['module1', 151.4, 262.96, 111.56, 'new_point_needed', 8.1], [$r['module'], $r['amount_eur'], $r['module2_eur'], $r['module2_more_eur'], $r['reason_code'], $r['payback_years']]);
        $hp = ['id' => 'm_wp', 'name' => 'Wärmepumpe', 'role' => 'heat_pump', 'own_point' => true, 'estimated' => false, 'carrier' => 'strom_heat_pump', 'share' => 1.0,
               'kwh' => 5000.0, 'kwh_basis' => 'measured', 'kwh_year' => 2025];
        $r = $this->year(self::ctx([], ['lever' => [$hp]]), self::y(['lever' => true, 'qty' => ['strom_heat_pump' => self::flat(500.0)]]))['devices'][0];
        self::assertSame(['module2', 6000.0, 'model', 342.72, 0.0], [$r['module'], $r['kwh'], $r['kwh_basis'], $r['amount_eur'], (float)$r['result']['extra_cost_eur']]);
        // Modul 1 am eigenen Zählpunkt ist eine eigene Marktlokation: der Haushalt danach bekommt es noch
        $both = $this->year(self::ctx([], ['lever' => [$hp, $wb]]), self::y(['lever' => true, 'qty' => ['strom_heat_pump' => self::flat(10.0)]]));
        self::assertSame([false, false], array_column($both['devices'], 'module1_shared'));
    }

    /** Die Geräte für den Hebel: ohne Modul am eigenen Zählpunkt bzw. am Elternzähler, mit Energieträger und Anteil des Netzbezugs. */
    public function testContextPicksDevicesWithoutAModule(): void
    {
        $basis = ['year' => 2027, 'module1' => null, 'household' => [], 'metering_cap' => 50.0, 'feed_in_ct' => null, 'devices' => [
            ['id' => 'a', 'name' => 'A', 'role' => 'ev_charger', 'own_point' => false, 'module' => null, 'parent_module' => 1, 'kwh' => ['value' => 2000.0, 'year' => 2025]],
            ['id' => 'b', 'name' => 'B', 'role' => 'heat_pump', 'own_point' => true, 'module' => 1, 'parent_module' => null, 'kwh' => ['value' => 3000.0, 'year' => 2025]],
            ['id' => 'c', 'name' => 'C', 'role' => 'ev_charger', 'own_point' => false, 'module' => null, 'parent_module' => null,
             'kwh' => ['value' => 2148.0, 'year' => 2025, 'basis' => 'intervals', 'consumption_kwh' => 2685.0, 'grid_kwh' => 2148.0]],
            ['id' => 'g', 'name' => 'G', 'role' => 'heat_pump', 'own_point' => true, 'module' => null, 'parent_module' => null, 'kwh' => ['value' => null, 'reason' => 'no_full_year']],
        ]];
        $carriers = ['strom_heat_pump' => ['role' => 'heat_pump', 'meter' => ['id' => 'g']], 'strom' => ['role' => 'power', 'meter' => ['id' => 'm_haus']]];
        $c = WorkshopPara14a::context($basis, ['ap_ct' => null], $carriers);
        self::assertSame(['c', 'g'], array_column($c['lever'], 'id'));
        self::assertSame([0.8, null, 'intervals'], [$c['lever'][0]['share'], $c['lever'][0]['carrier'], $c['lever'][0]['kwh_basis']]);
        self::assertSame(['strom_heat_pump', 1.0, null], [$c['lever'][1]['carrier'], $c['lever'][1]['share'], $c['lever'][1]['kwh']]);
    }
}
