<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioMoney;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\ScenarioUncertainty;
use Energietracker\Services\Sobol;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (K4, Konzept 7b) — „Wie sicher ist das?“ an Beispielhäusern und am unordentlichen Haushalt. Die Belege des
 * Auftrags: Streuung 0 ist die Seite auf den Cent, fester Startwert auf das Byte, Handrechnung je Größe, Eichung der Preise
 * an einem Zufallspfad, Copula, Fehler der Interpolation, die feste Form für den Bericht (K5).
 */
#[CoversClass(ScenarioUncertainty::class)]
final class ScenarioUncertaintyTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    private const ZERO = ['fuel_growth' => 0, 'jaz' => 0, 'pv_yield' => 0, 'power_growth' => 0, 'maintenance' => 0, 'interest' => 0, 'heat' => 0];

    private ScenarioStages $st;
    private ScenarioUncertainty $un;

    private function load(string $persona): void
    {
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents(__DIR__ . "/../../../demo-data/personas/$persona.json"), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->services();
    }

    private function services(): void
    {
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $hh = new ScenarioHousehold($svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        // v3.15.0 (W4) — mit § 14a wie bootstrap.php (die Stützstellen rechnen den Betrag mit, Gruppe Strom)
        $w = new \Energietracker\Services\WorkshopPara14a($this->consumption, $this->meters, $this->settings);
        $p14 = new \Energietracker\Services\Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings,
            new \Energietracker\Services\FlexibilityService($intervals, $this->meters, $this->contracts), $intervals, null, fn(array $m, int $y, string $t): ?array => $w->estimate($m, $y, $t));
        $this->st = new ScenarioStages($hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals, null, $p14);
        $this->un = new ScenarioUncertainty($this->st, $this->settings, $this->consumption);
    }

    /** Der unordentliche Haushalt (Töpfe direkt, wie ScenarioStagesTest). */
    private function loadMessy(): void
    {
        $h = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $this->services();
    }

    /** Anfrage einer Fixture der drei Stufen (dieselben Beispiele wie Oberfläche und Bericht). @return array{0:string,1:array<string,mixed>} */
    private static function fixture(string $name): array
    {
        $f = json_decode((string)file_get_contents(__DIR__ . "/../../fixtures/scenario-stages/$name.json"), true, 512, JSON_THROW_ON_ERROR);
        return [$f['persona'], $f['request']];
    }

    /** Plus der Seite je Schlüssel: die Wahl und die Vorschläge der Suche. @return array<string,array<string,mixed>> */
    private static function pageOf(array $page): array
    {
        $out = $page['money'] !== null ? ['chosen' => $page['money']] : [];
        foreach ($page['search']['proposals'] ?? [] as $p) foreach ($p['tags'] as $t) $out[ScenarioUncertainty::TAGS[$t]] ??= $p;
        return $out;
    }

    /** @return iterable<string,array{string}> */
    public static function examples(): iterable
    {
        yield 'Gas-Haus, PV und Vorschläge' => ['answer'];
        yield 'Gas-Haus, Wärmepumpe, Kredit' => ['answer-heat-pump'];
        // der Vorschlag Balkonkraftwerk geht durch den Nachbau der Wahl (plug → plug_kwp)
        yield 'Mietwohnung, Balkonkraftwerk' => ['answer-tenant'];
        yield 'Haus mit Viertelstunden, Speicher' => ['answer-modern'];
        yield 'unordentlicher Haushalt, Hybrid' => ['answer-messy'];
    }

    /** Beleg 1: Streuung 0 ist die einfache Rechnung, jede Zahl auf den Cent die der Seite (Konzept 7b, E70). */
    #[DataProvider('examples')]
    public function testZeroSpreadIsThePageToTheCent(string $name): void
    {
        [$persona, $in] = self::fixture($name);
        $day = self::TODAY;
        if ($persona === 'messy-household') { $this->loadMessy(); $day = '2025-11-15'; } else $this->load($persona);
        $r = $this->un->compute($in + ['uncertainty' => ['sd' => self::ZERO]], $day);
        $page = $this->st->compute($in, $day);
        self::assertTrue($r['valid']);
        $want = self::pageOf($page);
        self::assertSame(array_keys($want), array_values(array_intersect(ScenarioUncertainty::VARIANTS, array_column($r['variants'], 'key'))));
        foreach ($r['variants'] as $v) {
            $m = $want[$v['key']];
            $plus = $m['plus_eur'];
            foreach (['p10', 'p25', 'p50', 'p75', 'p90', 'mean'] as $k) self::assertSame($plus, $v['saving_eur'][$k], "{$v['key']} $k");
            self::assertSame(0.0, $v['saving_eur']['err']);
            $pays = $m['paid_month'] !== null && $plus > 0.005 ? 1.0 : 0.0;
            self::assertSame(['share' => $pays, 'lo' => $pays, 'hi' => $pays], $v['pays_off']);
            if ($m['paid_month'] !== null && $m['paid_month'] <= 12 * $r['horizon_years']) self::assertSame(intdiv($m['paid_month'], 12), $v['paid_year']['p50']);
            if ($v['key'] === 'chosen') {
                // der Fächer ist die Durststrecke der Seite, Jahr für Jahr
                self::assertSame(array_column($m['years'], 'sum_eur'), array_column($v['fan'], 'p50'));
                self::assertSame(array_column($m['years'], 'sum_eur'), array_column($v['fan'], 'p90'));
                if ($name === 'answer') self::assertSame(round($m['with_eur_year'] / 12, 2), $v['month_eur']['p50'], 'ohne Preisentwicklung');
            }
        }
        self::assertSame([], $r['tornado']);
        foreach ($r['dims'] as $d) self::assertSame([0.0, 'entered'], [$d['sd'], $d['origin']['origin']], $d['key']);
    }

    /**
     * Seite und Bericht zeigen dieselben Zahlen (Konzept 10): Die Seite fragt nur mit der Wahl, der Bericht mit der Suche;
     * die Wahl hat in beiden Antworten dieselben Kennzahlen, auf das Byte.
     */
    public function testTheChoiceHasTheSameNumbersWithAndWithoutSearch(): void
    {
        [$persona, $in] = self::fixture('answer');
        $this->load($persona);
        $with = $this->un->compute($in, self::TODAY);
        $without = $in; unset($without['search']);
        $alone = $this->un->compute($without, self::TODAY);
        self::assertGreaterThan(1, count($with['variants']));
        self::assertSame(['chosen'], array_column($alone['variants'], 'key'));
        $a = $with['variants'][0]; $b = $alone['variants'][0];
        foreach (['saving_eur', 'pays_off', 'paid_year', 'month_eur', 'fan'] as $k) self::assertSame(json_encode($a[$k]), json_encode($b[$k]), $k);
        self::assertSame(json_encode($with['tornado']), json_encode($alone['tornado']));
    }

    /** Beleg 3: fester Startwert, zwei Läufe sind auf das Byte gleich (bis auf die Laufzeit). */
    public function testAFixedSeedGivesTheSameAnswer(): void
    {
        [$persona, $in] = self::fixture('answer-heat-pump');
        $this->load($persona);
        $a = $this->un->compute($in, self::TODAY); $b = $this->un->compute($in, self::TODAY);
        unset($a['ms'], $b['ms']);
        self::assertSame(json_encode($a), json_encode($b));
        self::assertSame([1024, 8, 1], [$a['n'], $a['r'], $a['seed']]);
    }

    /**
     * Eichung der Preise (Lead F2): Eine feste Rate je Lauf mit τ = σ · rateFactor(n) streut in der Summe der Kosten über
     * 20 Jahre so wie ein Zufallspfad mit der Jahresstreuung σ (Toleranz 5 %), für Strom und Erdgas der Preisgeschichte.
     */
    public function testTheRateIsCalibratedOnARandomPath(): void
    {
        self::assertSame(0.2616, round(ScenarioUncertainty::rateFactor(20), 4));
        self::assertGreaterThan(1 / sqrt(20), ScenarioUncertainty::rateFactor(20), 'breiter als σ ÷ √n');
        // die genaue Eichung stimmt für kleine σ mit der ersten Ordnung überein
        self::assertEqualsWithDelta(ScenarioUncertainty::rateFactor(20), ScenarioUncertainty::rateSigma(1.0, 20) / 1.0, 0.003);
        $n = 20; $runs = 20000;
        // alle Streuungen der Preisgeschichte (Strom, Fernwärme, Erdgas, Pellets, Heizöl)
        foreach ([5.34, 7.88, 12.25, 19.97, 25.39] as $sigma) {
            $tau = ScenarioUncertainty::rateSigma($sigma, $n);
            mt_srand(7);
            $normal = function (): float { $u = (mt_rand() + 1) / (mt_getrandmax() + 2); $v = (mt_rand() + 1) / (mt_getrandmax() + 2); return sqrt(-2 * log($u)) * cos(2 * M_PI * $v); };
            $path = []; $fix = [];
            for ($i = 0; $i < $runs; $i++) {
                $p = 1.0; $s = 1.0;
                for ($y = 2; $y <= $n; $y++) { $p *= exp($sigma / 100 * $normal()); $s += $p; }
                $path[] = $s;
                $g = $tau * $normal();
                $t = 0.0; for ($y = 1; $y <= $n; $y++) $t += ScenarioMoney::inYear(['x' => 1.0], ['x' => $g], $y);
                $fix[] = $t;
            }
            $sd = function (array $l): float { $m = array_sum($l) / count($l); $v = 0.0; foreach ($l as $x) $v += ($x - $m) ** 2; return sqrt($v / (count($l) - 1)); };
            self::assertEqualsWithDelta(1.0, $sd($fix) / $sd($path), 0.05, "σ = $sigma %");
        }
    }

    /** Normal-Copula: Brennstoff und Strom wie die Preisgeschichte korreliert, Mittel und Streuung wie angegeben. */
    public function testTheCopulaGivesTheCorrelation(): void
    {
        [$persona, $in] = self::fixture('answer-heat-pump');
        $this->load($persona);
        $r = $this->un->compute($in, self::TODAY);
        $d = array_column($r['dims'], null, 'key');
        self::assertSame(['with' => 'fuel_growth', 'rho' => 0.73, 'method' => 'normal_copula'], $d['power_growth']['corr']);
        $centre = ['gp' => $d['power_growth']['mean'], 'gf' => $d['fuel_growth']['mean'], 'zq' => 0.0, 'zw' => 0.0, 'zy' => 0.0, 'mf' => 1.0, 'ir' => $d['interest']['mean']];
        $gp = []; $gf = [];
        foreach (Sobol::points(1024, count(ScenarioUncertainty::DIMS), 1, 0) as $u) {
            $p = ScenarioUncertainty::params($d, $centre, array_map(Sobol::normalInv(...), $u));
            $gp[] = $p['gp']; $gf[] = $p['gf'];
        }
        $m = fn(array $l) => array_sum($l) / count($l);
        $sd = fn(array $l) => sqrt(array_sum(array_map(fn($x) => ($x - $m($l)) ** 2, $l)) / (count($l) - 1));
        $cov = 0.0; foreach ($gp as $i => $x) $cov += ($x - $m($gp)) * ($gf[$i] - $m($gf));
        self::assertEqualsWithDelta(0.73, $cov / (count($gp) - 1) / $sd($gp) / $sd($gf), 0.02);
        self::assertEqualsWithDelta($d['fuel_growth']['sd'], $sd($gf), 0.02 * $d['fuel_growth']['sd']);
        self::assertEqualsWithDelta($d['power_growth']['sd'], $sd($gp), 0.02 * $d['power_growth']['sd']);
        self::assertEqualsWithDelta(3.0, $m($gf), 0.01, 'Mitte ist die Seite (3 %/Jahr)');
        self::assertEqualsWithDelta(2.0, $m($gp), 0.01);
    }

    /**
     * Beleg 4, Handrechnung der Größen, die nur aufs Geld wirken, am Gas-Haus mit PV (Erspartes):
     *   Plus(g) = −Anschaffung + Σ_{y=1}^{20} Σ_Gruppe (Vergleich − mit Technik) · (1 + g/100)^(y−1) − Wartung · 20 − Ersatz
     * mit den Beträgen der Seite je Energieträger (auf den Cent gerundet, daher 1 € Toleranz).
     */
    public function testHandCalculationOfTheMoneyQuantities(): void
    {
        [$persona, $in] = self::fixture('answer');
        $this->load($persona);
        $r = $this->un->compute($in, self::TODAY);
        $page = $this->st->compute($in, self::TODAY);
        $m = $page['money'];
        $group = fn(string $k) => str_starts_with($k, 'wasser') ? 'water' : ($k === 'pv_einspeisung' ? 'feed_in' : (str_starts_with($k, 'strom') ? 'power' : 'fuel'));
        $diff = [];
        foreach ([['reference', 1], ['invested', -1]] as [$st, $sign]) foreach ($page['stages'][$st]['by_carrier'] as $c) $diff[$group($c['key'])] = ($diff[$group($c['key'])] ?? 0.0) + $sign * $c['eur_year'];
        $repl = array_sum(array_column($m['replacements'], 'eur'));
        $plus = function (array $g) use ($diff, $m, $repl): float {
            $t = -$m['net_eur'];
            for ($y = 1; $y <= 20; $y++) foreach ($diff as $k => $d) $t += $d * (1 + ($g[$k] ?? 0.0) / 100) ** ($y - 1);
            return $t - 20 * $m['maintenance_eur_year'] - $repl;
        };
        self::assertEqualsWithDelta($m['plus_eur'], $plus([]), 1.0, 'die Handrechnung trifft die Seite');
        $t = array_column($r['tornado'], null, 'key');
        $d = array_column($r['dims'], null, 'key');
        $s = $d['power_growth']['sd'];
        self::assertEqualsWithDelta($plus(['power' => $s]), $t['power_growth']['high']['saving_eur'], 1.0);
        self::assertEqualsWithDelta($plus(['power' => -$s]), $t['power_growth']['low']['saving_eur'], 1.0);
        self::assertSame(round($s, 4), $t['power_growth']['high']['at']);
        // Wartung: e^σ mal so teuer, 20 Jahre lang
        $f = exp($d['maintenance']['sd']);
        self::assertEqualsWithDelta($m['plus_eur'] - 20 * $m['maintenance_eur_year'] * ($f - 1), $t['maintenance']['high']['saving_eur'], 0.02);
        // Brennstoffe wirken bei reiner PV nicht: auf beiden Seiten dieselben Kosten, die Spanne ist 0
        self::assertSame(0.0, $t['fuel_growth']['span_eur']);
        self::assertFalse($d['jaz']['active']);
        self::assertFalse($d['interest']['active'], 'kein Kredit');
    }

    /** Handrechnung des Zinses: andere Rate, 15 Jahre lang (Annuität L · i ÷ (1 − (1 + i)^−n), i je Monat). */
    public function testHandCalculationOfTheInterest(): void
    {
        [$persona, $in] = self::fixture('answer-heat-pump');
        $this->load($persona);
        $r = $this->un->compute($in, self::TODAY);
        $m = $this->st->compute($in, self::TODAY)['money'];
        $t = array_column($r['tornado'], null, 'key')['interest'];
        $rate = fn(float $pct) => $m['loan_eur'] * ($pct / 1200) / (1 - (1 + $pct / 1200) ** -$m['loan_months']);
        self::assertEqualsWithDelta($m['rate_eur_month'], $rate(4.0), 0.01);
        $at = $t['high']['at'];
        self::assertEqualsWithDelta($m['plus_eur'] - ($rate($at) - $rate(4.0)) * $m['loan_months'], $t['high']['saving_eur'], 0.02);
    }

    /**
     * Die Mengen an den Stützstellen sind die echte Rechnung: Heizbedarf bei + 1 σ = „kalter Winter“ der Seite, wenn σ so
     * gewählt ist; Ertrag bei + 1 σ = die Seite mit diesem Ertrag je kWp. Auf den Cent.
     */
    public function testTheNodesAreTheRealCalculation(): void
    {
        [$persona, $in] = self::fixture('answer');
        $this->load($persona);
        $page = $this->st->compute($in, self::TODAY);
        $cold = $page['weather']['options']['cold_pct'];
        // der Winter der Stützstelle wirkt: Brennstoffe des Vergleichs wie /stages im kalten Winter (Beträge auf den Cent)
        $node = $this->st->uncertaintyNodes($in, [$in['invest']], [['winter_pct' => $cold]], self::TODAY)['nodes'][0][0]['over'][0];
        $coldPage = $this->st->compute(['weather' => ['kind' => 'cold']] + $in, self::TODAY);
        $fuel = array_sum(array_map(fn($c) => $c['eur_year'], array_filter($coldPage['stages']['reference']['by_carrier'], fn($c) => !str_starts_with($c['key'], 'strom') && !str_starts_with($c['key'], 'wasser') && $c['key'] !== 'pv_einspeisung')));
        self::assertEqualsWithDelta($fuel, $node['fuel'], 0.02);
        self::assertGreaterThan($this->st->uncertaintyNodes($in, [$in['invest']], [[]], self::TODAY)['nodes'][0][0]['over'][0]['fuel'], $node['fuel'], 'kälter heißt mehr Gas');
        $r = $this->un->compute($in + ['uncertainty' => ['sd' => ['heat' => $cold] + self::ZERO]], self::TODAY);
        $t = array_column($r['tornado'], null, 'key');
        self::assertSame($this->st->compute(['weather' => ['kind' => 'cold']] + $in, self::TODAY)['money']['plus_eur'], $t['heat']['high']['saving_eur']);
        $y = array_column($page['values'], null, 'key')['pv_yield_per_kwp']['used'];
        $r = $this->un->compute($in + ['uncertainty' => ['sd' => ['pv_yield' => 100] + self::ZERO]], self::TODAY);
        $t = array_column($r['tornado'], null, 'key');
        $in2 = $in; $in2['invest']['pv_yield_per_kwp'] = $y + 100;
        self::assertSame($this->st->compute($in2, self::TODAY)['money']['plus_eur'], $t['pv_yield']['high']['saving_eur']);
    }

    /**
     * Stützstelle der Arbeitszahl: Faktor 0,8 auf die Güte gibt eine um 20 % kleinere Arbeitszahl (HeatingPhysics::cop ist
     * linear in der Güte) und mehr Strom; das Haus „heute“ (Vergleich) bleibt gleich. Ohne Technik keine Zeile.
     */
    public function testTheHeatPumpNodeScalesTheCoefficient(): void
    {
        [$persona, $in] = self::fixture('answer-heat-pump');
        $this->load($persona);
        $choice = $in['invest'];
        $n = $this->st->uncertaintyNodes($in, [$choice, ['heating' => 'stay']], [[], ['quality' => 0.8]], self::TODAY);
        self::assertTrue($n['valid']);
        [$a, $b] = [$n['nodes'][0][0], $n['nodes'][1][0]];
        self::assertEqualsWithDelta(0.8 * $a['jaz'], $b['jaz'], 0.02 * $a['jaz']);
        self::assertGreaterThan($a['over'][1]['power'], $b['over'][1]['power'], 'mehr Strom für dieselbe Wärme');
        self::assertSame($a['over'][0], $b['over'][0], 'der Vergleich ohne Technik bleibt');
        self::assertArrayNotHasKey(1, $n['nodes'][0], 'ohne Technik keine Zeile');
        // die Mitte ist die Seite: dieselben Eingaben wie /stages, also dasselbe Plus
        self::assertSame($this->st->compute($in, self::TODAY)['money']['plus_eur'], round(ScenarioMoney::over(...$a['over'])['plus_eur'], 2));
    }

    /** Der Fehler der Interpolation bleibt klein gegen die Spanne (gemessen an vollen Rechnungen, Bericht K4). */
    public function testTheInterpolationStaysClose(): void
    {
        [$persona, $in] = self::fixture('answer-heat-pump');
        $this->load($persona);
        $c = $this->un->interpolationCheck($in, 32, self::TODAY);
        self::assertCount(32, $c['points']);
        $r = $this->un->compute($in, self::TODAY);
        $span = $r['variants'][0]['saving_eur']['p90'] - $r['variants'][0]['saving_eur']['p10'];
        $max = max(array_map(fn($p) => abs($p['interpolated'] - $p['full']), $c['points']));
        self::assertLessThan(0.005 * $span, $max, "größter Fehler $max € bei einer Spanne von $span €");
        // die Arbeitszahl allein: linear in 1 ÷ Arbeitszahl fast genau (gemessen 0,04 % der Spanne, linear in z 1,75 %)
        $only = ['uncertainty' => ['sd' => ['fuel_growth' => 0, 'pv_yield' => 0, 'power_growth' => 0, 'maintenance' => 0, 'interest' => 0, 'heat' => 0]]];
        $c = $this->un->interpolationCheck($in + $only, 32, self::TODAY);
        $r = $this->un->compute($in + $only, self::TODAY);
        $span = $r['variants'][0]['saving_eur']['p90'] - $r['variants'][0]['saving_eur']['p10'];
        $max = max(array_map(fn($p) => abs($p['interpolated'] - $p['full']), $c['points']));
        self::assertLessThan(0.002 * $span, $max, "nur Arbeitszahl: größter Fehler $max € bei einer Spanne von $span €");
        // ohne Streuung der Arbeitszahl ist die Wärmepumpe-Mitte genau
        $c = $this->un->interpolationCheck($in + ['uncertainty' => ['sd' => ['jaz' => 0, 'heat' => 0, 'pv_yield' => 0]]], 4, self::TODAY);
        foreach ($c['points'] as $p) self::assertSame($p['full'], $p['interpolated']);
    }

    /** Die feste Form für den Bericht (K5) und die Schlüssel der Vorschläge. */
    public function testTheFixedFormAndTheKeys(): void
    {
        [$persona, $in] = self::fixture('answer');
        $this->load($persona);
        $r = $this->un->compute($in, self::TODAY);
        self::assertSame(['form', 'as_of', 'n', 'r', 'seed', 'valid', 'reason_code', 'ms', 'horizon_years', 'dims', 'variants', 'tornado', 'tornado_for', 'not_included'], array_keys($r));
        self::assertSame(ScenarioUncertainty::DIMS, array_column($r['dims'], 'key'));
        self::assertSame(range(1, count(ScenarioUncertainty::DIMS)), array_column($r['dims'], 'coord'));
        foreach ($r['dims'] as $d) foreach (['dist', 'mean', 'sd', 'unit', 'origin', 'active'] as $k) self::assertArrayHasKey($k, $d, $d['key']);
        $keys = array_column($r['variants'], 'key');
        self::assertSame('chosen', $keys[0]);
        $v = array_column($r['variants'], null, 'key');
        foreach ($v as $x) {
            self::assertSame(['key', 'choice', 'tags', 'same_as', 'reason_code', 'jaz', 'yield_kwh', 'saving_eur', 'pays_off', 'paid_year', 'month_eur', 'fan'], array_keys($x));
            $s = $x['saving_eur'];
            self::assertTrue($s['p10'] <= $s['p25'] && $s['p25'] <= $s['p50'] && $s['p50'] <= $s['p75'] && $s['p75'] <= $s['p90'], $x['key']);
            self::assertTrue($x['pays_off']['lo'] <= $x['pays_off']['share'] && $x['pays_off']['share'] <= $x['pays_off']['hi']);
            self::assertEqualsWithDelta(1.0, array_sum($x['paid_year']['hist']), 0.001);
            self::assertArrayHasKey('beyond', $x['paid_year']['hist']);
            self::assertStringStartsWith('{', (string)json_encode($x['paid_year']['hist']), 'ein Objekt, keine Liste');
            self::assertCount($r['horizon_years'] + 1, $x['fan']);
        }
        // derselbe Vorschlag unter zwei Schlüsseln: dieselben Zahlen, der zweite sagt es
        if (isset($v['fastest'], $v['smallest']) && $v['fastest']['choice'] === $v['smallest']['choice']) {
            self::assertSame('smallest', $v['fastest']['same_as']);
            self::assertSame($v['smallest']['saving_eur'], $v['fastest']['saving_eur']);
        }
        self::assertSame('chosen', $r['tornado_for']);
        $spans = array_column($r['tornado'], 'span_eur');
        $sorted = $spans; rsort($sorted);
        self::assertSame($sorted, $spans, 'nach der Spanne sortiert');
        self::assertContains('climate_trend', $r['not_included']);
    }

    /** @return iterable<string,array{string,string}> */
    public static function fixtureCases(): iterable
    {
        yield 'answer' => ['answer', 'answer'];
        yield 'answer-heat-pump' => ['answer-heat-pump', 'answer-heat-pump'];
    }

    /** Form ohne die Jahre des Histogramms (sie hängen an den Zahlen) und ohne Laufzeit. */
    private static function shape(array $r): mixed
    {
        unset($r['ms']);
        foreach ($r['variants'] as &$v) if (is_array($v['paid_year'] ?? null)) $v['paid_year']['hist'] = ['beyond' => $v['paid_year']['hist']['beyond']];
        unset($v);
        return \Energietracker\Tests\Support\StagesInvariants::shape($r);
    }

    /**
     * Fixtures der Antwort für Oberfläche und Bericht (K5, Kapitel 6) unter `tests/fixtures/scenario-uncertainty/`, dieselben
     * Anfragen wie die gleichnamigen Fixtures der drei Stufen.
     * Neu schreiben: `ET_WRITE_FIXTURE=1 vendor/bin/phpunit --filter testTheUncertaintyFixtures` (Laufzeit dort 0).
     */
    #[DataProvider('fixtureCases')]
    public function testTheUncertaintyFixtures(string $name, string $from): void
    {
        [$persona, $in] = self::fixture($from);
        $this->load($persona);
        $r = $this->un->compute($in, self::TODAY);
        $file = __DIR__ . "/../../fixtures/scenario-uncertainty/$name.json";
        if (getenv('ET_WRITE_FIXTURE') === '1') {
            file_put_contents($file, json_encode(['persona' => $persona, 'request' => $in, 'as_of' => self::TODAY, 'response' => array_replace($r, ['ms' => 0])],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
        }
        $f = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(self::shape($r), self::shape($f['response']), 'Fixture neu schreiben (ET_WRITE_FIXTURE=1)');
    }

    /** Beleg 5: der unordentliche Haushalt (Lücken, Zählertausch, eigene Physik) rechnet ohne Ausnahme oder sagt, warum nicht. */
    public function testTheMessyHouseholdStaysHonest(): void
    {
        $h = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $this->services();
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-messy.json'), true, 512, JSON_THROW_ON_ERROR);
        $r = $this->un->compute($f['request'], $f['as_of']);
        self::assertTrue($r['valid'], (string)$r['reason_code']);
        $v = $r['variants'][0];
        self::assertSame('chosen', $v['key']);
        if ($v['reason_code'] === null) {
            self::assertNotNull($v['saving_eur']['p50']);
            self::assertNotNull($v['jaz'], 'Hybrid: die Arbeitszahl wirkt');
            self::assertTrue(array_column($r['dims'], null, 'key')['jaz']['active']);
        } else {
            self::assertNull($v['saving_eur']);
        }
        // ohne neue PV wirkt der Ertrag nicht; ohne Kredit der Zins nicht
        $d = array_column($r['dims'], null, 'key');
        self::assertFalse($d['pv_yield']['active']);
        self::assertFalse($d['interest']['active']);
        // ohne Anschaffung auf der Seite und ohne Suche gibt es nichts zu sagen
        self::assertSame([false, 'nothing_chosen'], [($x = $this->un->compute([], $f['as_of']))['valid'], $x['reason_code']]);
    }
}
