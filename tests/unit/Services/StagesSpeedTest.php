<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Country\Registry;
use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\HeatingPhysics;
use Energietracker\Services\IntervalService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioDelivery;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioMoney;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopPara14a;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (k7b) — Die Werkstatt schnell genug für kleine Server, ohne andere Zahlen: Jede Abkürzung rechnet dieselben Schritte
 * in derselben Reihenfolge und ist hier gegen den langen Weg auf das Bit geprüft.
 *   ScenarioMoney::over      Monat für Monat wie bisher, nur Kosten, Rate und Ersatz einmal je Jahr
 *   HeatingPhysics::dayTable Vorlauf und Arbeitszahlen je Tag, geteilt für alle Größen der PV
 *   ScenarioStages::shared   Haus und Antwort einmal je Anfrage (Bericht, „Wie sicher“), danach vergessen
 *   module2Fixed             Modul 2 gewählt: der erste Durchgang des Hybrids ohne Stundenlauf
 */
#[CoversClass(ScenarioMoney::class)]
#[CoversClass(HeatingPhysics::class)]
#[CoversClass(ScenarioStages::class)]
#[CoversClass(WorkshopPara14a::class)]
final class StagesSpeedTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';

    /**
     * Der lange Weg von ScenarioMoney::over (Stand 052124bb): jeden Monat Kosten, Rate, Ersatz und alle Prüfungen. Das Orakel
     * für die schnelle Fassung, nicht für die Zahlen selbst (die prüfen StagesPhysicsTest und ScenarioStagesCo2Test).
     *
     * @return array<string,mixed>
     */
    private static function overMonthly(array $ref, array $with, float $net, array $f): array
    {
        $inYear = static function (array $byGroup, array $growth, int $y, array $co2): float {
            $t = 0.0;
            foreach ($byGroup as $k => $eur) {
                if ($k === ScenarioMoney::CO2_GROUP) { $t += $eur * ($co2[$y] ?? 0.0); continue; }
                $t += $eur * (1.0 + ($growth[$k] ?? 0.0) / 100.0) ** ($y - 1);
            }
            return $t;
        };
        $cr = $f['co2']['ref'] ?? []; $cw = $f['co2']['with'] ?? []; $hasCo2 = isset($f['co2']);
        $own = match ($f['mode']) { 'loan' => min(0.0, $net), 'mix' => min($net, (float)($f['own_eur'] ?? 0.0)), default => $net };
        $loan = $net - $own;
        $n = $loan > 0.005 ? 12 * (int)$f['loan_years'] : 0;
        $rate = $n > 0 ? ScenarioMoney::annuity($loan, (float)$f['loan_interest_pct'], $n) : 0.0;
        $maint = $f['maintenance_eur_year'] / 12.0;
        $horizon = 12 * $f['years'];
        $span = max($horizon, $n);
        $replace = [];
        foreach ($f['replacements'] as $x) $replace[12 * $x['after_years'] + 1] = ($replace[12 * $x['after_years'] + 1] ?? 0.0) + $x['eur'];
        $sum = -$own; $lastBelow = $sum < -0.005 ? 0 : -1; $paid = null; $relief = null; $dearer = 0;
        $years = [['year' => 0, 'reference_eur' => 0.0, 'with_eur' => 0.0, 'rate_eur' => 0.0, 'maintenance_eur' => 0.0, 'replacement_eur' => 0.0, 'sum_eur' => $sum]
            + ($hasCo2 ? ['co2_reference_eur' => 0.0, 'co2_with_eur' => 0.0] : [])];
        $npv = $f['discount_pct'] !== null ? -$own : null;
        $acc = null; $r = 0.0; $w = 0.0;
        for ($t = 1; $t <= max($span, ScenarioMoney::SEARCH_MONTHS); $t++) {
            $y = intdiv($t - 1, 12) + 1;
            if (($t - 1) % 12 === 0) {
                $r = $inYear($ref, $f['growth'], $y, $cr) / 12.0; $w = $inYear($with, $f['growth'], $y, $cw) / 12.0;
                $acc = ['year' => $y, 'reference_eur' => 12 * $r, 'with_eur' => 12 * $w, 'rate_eur' => 0.0, 'maintenance_eur' => 12 * $maint, 'replacement_eur' => 0.0, 'sum_eur' => 0.0];
                if ($hasCo2) $acc += ['co2_reference_eur' => ($ref[ScenarioMoney::CO2_GROUP] ?? 0.0) * ($cr[$y] ?? 0.0), 'co2_with_eur' => ($with[ScenarioMoney::CO2_GROUP] ?? 0.0) * ($cw[$y] ?? 0.0)];
            }
            $pay = $t <= $n ? $rate : 0.0;
            $once = $replace[$t] ?? 0.0;
            $sum += $r - $w - $pay - $maint - $once;
            $acc['rate_eur'] += $pay; $acc['replacement_eur'] += $once;
            if ($sum < -0.005) $lastBelow = $t;
            if ($relief === null && $w + $pay + $maint < $r - 0.005) $relief = $t;
            if ($t <= $horizon && $w + $pay + $maint > $r + 0.005) $dearer++;
            if ($t % 12 === 0 && $y <= $f['years']) {
                $acc['sum_eur'] = $sum;
                $years[] = $acc;
                if ($npv !== null) $npv += ($acc['reference_eur'] - $acc['with_eur'] - $acc['rate_eur'] - $acc['maintenance_eur'] - $acc['replacement_eur']) / (1.0 + $f['discount_pct'] / 100.0) ** $y;
            }
            if ($t === $horizon) $plus = $sum;
            if ($t >= $span && $sum >= -0.005) { $paid = $lastBelow + 1; break; }
        }
        $last = intdiv(max($span, ScenarioMoney::SEARCH_MONTHS) - 1, 12) + 1;
        $saving = $inYear($ref, [], $last, $cr) - $inYear($with, [], $last, $cw);
        $nothing = $net <= 0.005;
        $never = !$nothing && $paid === null && $saving - $f['maintenance_eur_year'] <= 0.005;
        // v3.15.1 (#144) — Restschuld eines Kredits über den Verlauf hinaus (die Formel prüft WorkshopMoneyRulesTest Monat für Monat)
        $rest = $n > $horizon ? ScenarioMoney::restDebt($rate, (float)$f['loan_interest_pct'], $n, $horizon) : 0.0;
        if ($rest > 0.005) {
            $plus -= $rest; $years[count($years) - 1]['sum_eur'] -= $rest; $years[count($years) - 1]['rest_debt_eur'] = $rest;
            if ($npv !== null) $npv -= $rest / (1.0 + $f['discount_pct'] / 100.0) ** $f['years'];
        }
        return ['own_eur' => $own, 'loan_eur' => $loan, 'rate_eur_month' => $rate, 'loan_months' => $n,
                'paid_month' => $paid === null ? null : ($nothing ? 0 : max(1, $paid)), 'relief_month' => $relief, 'dearer_months' => $dearer, 'never' => $never,
                'beyond_horizon' => !$nothing && !$never && ($paid === null || $paid > $horizon), 'horizon_years' => $f['years'],
                'plus_eur' => $plus ?? $sum, 'npv_eur' => $npv, 'years' => $years] + ($rest > 0.005 ? ['rest_debt_eur' => $rest] : []);
    }

    /** Geld über die Zeit: die schnelle Fassung gleicht dem langen Weg auf das Bit, mit Kredit, Ersatz, Abzinsung und CO₂-Fahrplan. */
    public function testOverEqualsTheMonthlyWay(): void
    {
        mt_srand(15);
        $rnd = fn(float $a, float $b): float => $a + ($b - $a) * mt_rand() / mt_getrandmax();
        $seen = ['paid' => 0, 'never' => 0, 'loan' => 0, 'replace' => 0, 'co2' => 0, 'rest' => 0];
        for ($i = 0; $i < 600; $i++) {
            $ref = ['fuel' => $rnd(0, 3000), 'power' => $rnd(-500, 2500), 'water' => $rnd(0, 600), 'feed_in' => $rnd(-900, 0)];
            if ($i % 3 === 0) unset($ref['water']);
            $with = array_map(fn($x) => $x * $rnd(0.2, 1.1), $ref);
            if ($i % 4 === 0) { $with['power'] = $rnd(500, 4000); unset($with['fuel']); }
            // eine Gruppe nur mit der Technik (Einspeisung einer neuen PV): ihre Preisentwicklung zählt auch
            if ($i % 6 === 1) unset($ref['feed_in']);
            $mode = ['own', 'loan', 'mix'][$i % 3];
            $f = ['mode' => $mode, 'own_eur' => $mode === 'mix' ? $rnd(0, 20000) : null, 'loan_interest_pct' => $rnd(0, 8), 'loan_years' => mt_rand(1, 30),
                  'growth' => $i % 7 === 0 ? [] : ['fuel' => $rnd(-3, 8), 'power' => $rnd(-3, 8), 'water' => $rnd(0, 4), 'feed_in' => $rnd(-2, 2)],
                  'maintenance_eur_year' => $rnd(0, 600), 'discount_pct' => $i % 2 ? $rnd(0, 5) : null, 'years' => mt_rand(1, 30),
                  'replacements' => $i % 2 ? [['key' => 'battery', 'after_years' => mt_rand(5, 25), 'eur' => $rnd(0, 6000)], ['key' => 'x', 'after_years' => mt_rand(1, 30), 'eur' => $rnd(0, 900)]] : []];
            if ($i % 5 === 0) {
                $ref[ScenarioMoney::CO2_GROUP] = $rnd(0, 20000); $with[ScenarioMoney::CO2_GROUP] = $rnd(0, 5000);
                $f['co2'] = ['ref' => [], 'with' => []];
                for ($y = 2; $y <= 31; $y++) { $f['co2']['ref'][$y] = $rnd(0, 0.05); $f['co2']['with'][$y] = $rnd(0, 0.05); }
            }
            $net = $i % 11 === 0 ? 0.0 : $rnd(-2000, 60000);
            $fast = ScenarioMoney::over($ref, $with, $net, $f);
            self::assertSame(serialize(self::overMonthly($ref, $with, $net, $f)), serialize($fast), "Fall $i");
            $seen['paid'] += (int)($fast['paid_month'] !== null); $seen['never'] += (int)$fast['never']; $seen['loan'] += (int)($fast['loan_months'] > 0);
            $seen['replace'] += (int)($f['replacements'] !== []); $seen['co2'] += (int)isset($f['co2']);
            $seen['rest'] += (int)isset($fast['rest_debt_eur']);
        }
        // die Fälle decken alle Wege ab (sonst prüft der Vergleich weniger, als er verspricht)
        foreach ($seen as $k => $n) self::assertGreaterThan(30, $n, $k);
    }

    /** Erfundene Tage: drei Jahre, kalt im Winter, warm im Sommer. @return array<string,mixed> */
    private static function days(): array
    {
        $list = [];
        for ($d = 0; $d < 3 * 365; $d++) $list[] = ['date' => date('Y-m-d', mktime(12, 0, 0, 1, 1 + $d, 2022)), 't' => 9.0 - 11.0 * cos(2 * M_PI * ($d % 365) / 365.0) + 3.0 * sin($d * 0.7)];
        return HeatingPhysics::days($list, 15.0);
    }

    /**
     * Handrechnung eines Frosttags (0 °C) an alten Heizkörpern: Der Vorlauf liegt über HP_FLOW_MAX, der Rücklauf darunter. Im Hybrid
     * hebt die Wärmepumpe vom Rücklauf bis HP_FLOW_MAX (Anteil), mit der Arbeitszahl an dieser Grenze; allein heizt sie alles mit der
     * Arbeitszahl am Vorlauf. Warmwasser mit der Arbeitszahl bei HOT_WATER_FLOW.
     */
    public function testSplitUsesTheCopAtTheHeatPumpLimit(): void
    {
        $d = HeatingPhysics::days([['date' => '2025-01-15', 't' => 0.0]], 15.0);
        $heat = array_fill(1, 12, 0.0); $water = array_fill(1, 12, 0.0);
        $heat[1] = 100.0; $water[1] = 10.0;
        $q = 0.45;
        $f = HeatingPhysics::flow('old', 0.0);
        self::assertGreaterThan(HeatingPhysics::HP_FLOW_MAX, $f['flow']);
        self::assertLessThan(HeatingPhysics::HP_FLOW_MAX, $f['return']);
        self::assertLessThanOrEqual(HeatingPhysics::HP_FLOW_MAX, ScenarioDelivery::HOT_WATER_FLOW);
        $part = (HeatingPhysics::HP_FLOW_MAX - $f['return']) / ($f['flow'] - $f['return']);
        $hy = HeatingPhysics::split($d, $heat, $water, 'hybrid_max', 'old', $q);
        $copMax = HeatingPhysics::cop($q, HeatingPhysics::HP_FLOW_MAX, 0.0);
        $copWater = HeatingPhysics::cop($q, ScenarioDelivery::HOT_WATER_FLOW, 0.0);
        self::assertNotEqualsWithDelta($copMax, HeatingPhysics::cop($q, $f['flow'], 0.0), 1e-6, 'die Grenze zählt');
        self::assertEqualsWithDelta(100.0 * $part / $copMax + 10.0 / $copWater, $hy['power'][1], 1e-9);
        self::assertEqualsWithDelta(100.0 * (1.0 - $part), $hy['boiler'][1], 1e-9);
        $hp = HeatingPhysics::split($d, $heat, $water, 'heat_pump', 'old', $q);
        self::assertEqualsWithDelta(100.0 / HeatingPhysics::cop($q, $f['flow'], 0.0) + 10.0 / $copWater, $hp['power'][1], 1e-9);
    }

    /** Aufteilung mit geteilter Tagestabelle = ohne; eine Tabelle für andere Eingaben wird nicht benutzt, sondern neu gebaut. */
    public function testDayTableGivesTheSameSplit(): void
    {
        $d = self::days();
        $heat = array_fill(1, 12, 0.0); $water = array_fill(1, 12, 150.0);
        foreach ([1 => 2400, 2 => 2000, 3 => 1600, 4 => 900, 5 => 300, 10 => 700, 11 => 1500, 12 => 2200] as $m => $x) $heat[$m] = (float)$x;
        $be = []; foreach ($heat as $m => $_) $be[$m] = 2.2 + 0.1 * $m;
        foreach (['old', 'large', 'floor'] as $surface) foreach (['heat_pump', 'hybrid_cheapest', 'hybrid_max'] as $mode) foreach ([[1.0, 20.0, null], [0.85, 19.0, 6.0]] as [$load, $room, $kw]) {
            $plain = HeatingPhysics::split($d, $heat, $water, $mode, $surface, 0.42, $load, $room, $be, $kw);
            $tab = HeatingPhysics::dayTable($d, $surface, 0.42, $load, $room);
            self::assertSame(serialize($plain), serialize(HeatingPhysics::split($d, $heat, $water, $mode, $surface, 0.42, $load, $room, $be, $kw, $tab)), "$surface $mode $load");
            // falsch geteilt: die Tabelle einer anderen Last, Güte oder anderer Tage gilt nicht
            foreach ([HeatingPhysics::dayTable($d, $surface, 0.42, $load * 0.9, $room), HeatingPhysics::dayTable($d, $surface, 0.40, $load, $room),
                      HeatingPhysics::dayTable(['t' => array_map(fn($t) => $t + 1.0, $d['t'])] + $d, $surface, 0.42, $load, $room)] as $other) {
                self::assertSame(serialize($plain), serialize(HeatingPhysics::split($d, $heat, $water, $mode, $surface, 0.42, $load, $room, $be, $kw, $other)), "$surface $mode fremde Tabelle");
            }
        }
    }

    /**
     * Modul 2 gewählt: Grenzpreis und Wahl hängen nicht am Netzbezug je Stunde (module2Fixed), außer daneben mit PV ohne Preis
     * des Haushalts. Geprüft an WorkshopPara14a::year mit verschiedenem Netzbezug der Wärmepumpe.
     */
    public function testModule2DoesNotNeedTheHours(): void
    {
        $days = [1 => 31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        $ctx = fn(array $in, ?float $ct) => ['year' => 2027, 'module1' => null, 'metering_cap' => 50.0, 'feed_in_ct' => 8.2, 'lever' => [],
            'household' => ['meter_id' => 'm', 'contract_id' => 'c', 'module' => null, 'base_eur_month' => 12.0, 'ct' => $ct],
            'in' => $in + ['ap_ct' => 9.52, 'ap_net' => false, 'module' => 'module2', 'new_point' => 'cascade', 'install_eur' => 900.0]];
        $hp = array_fill(1, 12, 300.0);
        $year = fn(array $c, array $grid, bool $sun) => WorkshopPara14a::year(Registry::current($this->settings)->charges(), $c,
            ['lever' => false, 'qty' => [], 'import' => null, 'ev' => null, 'hp' => $hp, 'hp_grid' => $grid, 'days' => $days, 'sun' => $sun, 'force' => null])['new_module2_ct'] ?? null;
        $grids = [$hp, array_fill(1, 12, 120.0), array_fill(1, 12, 0.0)];
        foreach ([[['new_point' => 'cascade'], 30.0, true], [['new_point' => 'parallel'], 30.0, true], [['new_point' => 'parallel'], null, false], [[], null, true]] as [$in, $ct, $sun]) {
            $c = $ctx($in, $ct);
            self::assertTrue(WorkshopPara14a::module2Fixed($c, $sun));
            $got = array_map(fn($g) => $year($c, $g, $sun), $grids);
            self::assertNotNull($got[0]);
            self::assertSame([$got[0], $got[0], $got[0]], $got, json_encode($in));
        }
        // daneben mit PV ohne Preis des Haushalts: Sonnenstrom macht den Betrag offen, also entscheidet erst der Stundenlauf
        $c = $ctx(['new_point' => 'parallel'], null);
        self::assertFalse(WorkshopPara14a::module2Fixed($c, true));
        self::assertNotSame($year($c, $hp, true), $year($c, $grids[1], true));
        // „am besten“ entscheidet der Betrag, also die Menge
        self::assertFalse(WorkshopPara14a::module2Fixed($ctx(['module' => 'best'], 30.0), true));
    }

    private ScenarioStages $st;

    private function load(string $persona): void
    {
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents(__DIR__ . "/../../../demo-data/personas/$persona.json"), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n));
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $hh = new ScenarioHousehold($svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $this->st = new ScenarioStages($hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals);
    }

    /**
     * Modul 2 gewählt, erster Durchgang des Hybrids: Die erste Aufteilung genügt für „heizt die Wärmepumpe?“ nur, wenn die eigene
     * Sonne den Umschaltpunkt nur senken kann (in jedem Monat billiger als der Netzpreis). Dann heizt sie auch in der zweiten.
     */
    public function testFirstSplitOnlyWhenTheSunCannotRaiseTheSwitchPoint(): void
    {
        $this->load('eigenheim-klassisch');
        $rf = new \ReflectionClass(ScenarioStages::class);
        $call = fn(string $m, mixed ...$a) => $rf->getMethod($m)->invoke($this->st, ...$a);
        $years = function (float $feedCt) use ($call, $rf): array {
            $s = ScenarioStages::normalize(['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'hybrid', 'pv_kwp' => 8, 'feed_in_ct' => $feedCt]]);
            return $this->consumption->atDate(self::TODAY, function () use ($s, $call, $rf): array {
                $h = $call('house', $s, self::TODAY);
                $lv = ['tech' => $call('techOf', $s, $h)] + $rf->getMethod('levers')->invoke(null);
                $f = $call('fuelOf', $h, $h['carriers'][$h['heat_key']], $lv);
                $price = $call('priceOf', $h, $lv);
                return [$call('heatingYear', $h, $lv, $f, $price, true), $call('heatingYear', $h, $lv, $f, $price), $price('strom', 1)];
            });
        };
        [$first, $full, $grid] = $years(7.5);
        self::assertNotNull($first);
        self::assertTrue($first['first_only']);
        self::assertNotNull($full['sun_share'], 'mit eigener Sonne neu aufgeteilt');
        self::assertGreaterThan(0.0, array_sum($first['power']));
        self::assertGreaterThan(0.0, array_sum($full['power']), 'heizt sie in der ersten, heizt sie auch in der zweiten');
        // Sonne teurer als der Netzpreis: die erste Aufteilung sagt nichts, die ganze Rechnung entscheidet
        self::assertGreaterThan(0.075, $grid);
        [$first] = $years(99.0);
        self::assertNull($first);
    }

    /**
     * Eine Anfrage, eine Rechnung: in shared() dieselbe Antwort wie ohne, je Eingabe und Tag getrennt; danach ist nichts mehr
     * gemerkt (eine Änderung der Daten sieht die nächste Rechnung).
     */
    public function testSharedRemembersOnlyWithinOneRequest(): void
    {
        $this->load('eigenheim-klassisch');
        $a = ['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'heat_pump', 'pv_kwp' => 6, 'feed_in_ct' => 7.5],
              'costs' => ['heat_pump_eur' => 28000, 'pv_eur_per_kwp' => 1500]];
        $b = ['weather' => ['kind' => 'cold']] + $a;
        $plain = [$this->st->compute($a, self::TODAY), $this->st->compute($b, self::TODAY), $this->st->compute($a, '2026-06-11')];
        $inside = $this->st->shared(fn() => [$this->st->compute($a, self::TODAY), $this->st->compute($b, self::TODAY), $this->st->compute($a, '2026-06-11'),
            $this->st->compute($a, self::TODAY), $this->st->shared(fn() => $this->st->compute($b, self::TODAY))]);
        self::assertSame($plain, array_slice($inside, 0, 3));
        self::assertSame($plain[0], $inside[3]);
        self::assertSame($plain[1], $inside[4]);
        self::assertNotSame($plain[0]['stages']['today'], $plain[1]['stages']['today'], 'kalter Winter rechnet anders');
        // nach shared(): vergessen. Eine Änderung der Preise sieht die nächste Rechnung
        $r = new \ReflectionProperty(ScenarioStages::class, 'shared');
        self::assertSame([], $r->getValue($this->st));
        $this->st->shared(function () use ($a): void { $this->st->compute($a, self::TODAY); });
        self::assertSame([], $r->getValue($this->st));
    }
}
