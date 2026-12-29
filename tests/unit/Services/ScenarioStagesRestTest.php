<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AnomalyService;
use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\HeatingPhysics;
use Energietracker\Services\HomeSolar;
use Energietracker\Services\IntervalService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Tests\Support\StagesInvariants;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (K1-2) — Werkstatt in drei Stufen, die Reste der Rechnung: „1 Grad weniger“ mit Wärmepumpe (Gradtagweg), vorhandene
 * Hybridheizung, eigene Sonne am Umschaltpunkt, Leistung der Wärmepumpe, Spanne der Sonne, EEG 2027, Hebel der alten Werkstatt,
 * Balkonkraftwerk nach § 8 Abs. 5a EEG. Jede Zahl auf einem zweiten Weg: aus den Monatszeilen der App von Hand nachgerechnet.
 */
#[CoversClass(ScenarioStages::class)]
final class ScenarioStagesRestTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    private const HP = 'm_strom_waermepumpe';

    private ScenarioService $svc;
    private ScenarioHousehold $hh;
    private ScenarioStages $st;

    private function load(string $persona): void
    {
        $file = $persona === 'showcase' ? __DIR__ . '/../../../demo-data/energietracker-demo-backup.json' : __DIR__ . "/../../../demo-data/personas/$persona.json";
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->services();
    }

    private function services(?\Closure $feedInCapRule = null): void
    {
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $this->svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $this->hh = new ScenarioHousehold($this->svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $this->st = new ScenarioStages($this->hh, $this->svc, $this->consumption, $this->meters, $this->settings, $intervals, $feedInCapRule);
    }

    /** @return array<string,mixed> */
    private function ask(array $in): array
    {
        $r = $this->st->compute($in, self::TODAY);
        if ($r['valid']) StagesInvariants::check($r, (string)json_encode(array_keys($in)));
        return $r;
    }

    private static function carrier(array $stage, string $key): array
    {
        return array_column($stage['by_carrier'], null, 'key')[$key];
    }

    private static function steps(array $r): array
    {
        return array_column(array_filter($r['stairs'], fn($x) => $x['kind'] === 'step'), 'eur_year', 'key');
    }

    /** @return list<array<string,mixed>> */
    private static function values(array $r, string $key): array
    {
        return array_values(array_filter($r['values'], fn($v) => $v['key'] === $key));
    }

    /** Monatszeilen eines Zählers, wie die Werkstatt sie liest (Menge, fest, Preis je kWh). @return array<int,array<string,mixed>> */
    private function rows(string $u, string $id): array
    {
        $w = [];
        return $this->consumption->atDate(self::TODAY, fn() => $this->hh->meterMonths($u, $this->meters->target($u, $id), $w))['m'];
    }

    /** Heizgradtage des Normals je Monat bei einer Heizgrenze. @return array<int,float> */
    private function normals(float $limit): array
    {
        return array_map(fn($x) => (float)$x['mean'], $this->consumption->hddNormals($limit));
    }

    /**
     * Gradtagweg von Hand: Grundlast je Tag = Mittel Juni bis August, Heizung = Rest, die Ersparnis bei −1 Grad = Heizung ×
     * (1 − HGT(14 °C) ÷ HGT(15 °C)) je Monat. @return array{heat:array<int,float>,saved:array<int,float>}
     */
    private function byHand(array $rows, float $limit = 15.0, float $delta = -1.0): array
    {
        $base = 0.0; foreach ([6, 7, 8] as $m) $base += $rows[$m]['qty'] / $rows[$m]['days'] / 3;
        $n0 = $this->normals($limit); $n1 = $this->normals($limit + $delta);
        $heat = []; $saved = [];
        foreach ($rows as $m => $r) { $heat[$m] = max(0.0, $r['qty'] - $base * $r['days']); $saved[$m] = $n0[$m] > 0 ? $heat[$m] * (1 - $n1[$m] / $n0[$m]) : 0.0; }
        return ['heat' => $heat, 'saved' => $saved];
    }

    // ── Lead F4: Subzähler mit eigenem Vertrag zählen in „heute“ ─────────

    /**
     * Schaufenster: Die Hybrid-Wärmepumpe hängt als HT/NT-Gruppe mit eigenem Vertrag hinter dem Hauptzähler, der ihre Menge abzieht.
     * Ihr Geld zählt jetzt in „heute“ (Monat für Monat fest + Preis × Menge ihrer Gruppe), ihr CO₂ steckt im Hauptzähler. Die
     * Haushaltsrechnung zählt dasselbe Geld beim Strom.
     */
    public function testSubmeterWithOwnContractCountsInToday(): void
    {
        $this->load('showcase');
        $r = $this->ask(['heat' => ['utility' => 'gas']]);
        $eur = 0.0; foreach ($this->rows('strom', 'g_strom_wp') as $x) $eur += $x['fixed'] + $x['unit'] * $x['qty'];
        $hp = self::carrier($r['stages']['today'], 'strom_heat_pump');
        self::assertEqualsWithDelta($eur, $hp['eur_year'], 0.02);
        self::assertEqualsWithDelta(316.79, $hp['eur_year'], 0.01, 'rund 790 kWh zu 25 ct und 9,90 € im Monat');
        self::assertSame([0.0, 'heat_pump'], [$hp['co2_kg'], $hp['role']]);
        self::assertSame(['g_strom_wp', 'strom'], [array_column($r['carriers'], null, 'key')['strom_heat_pump']['meter_id'], array_column($r['carriers'], null, 'key')['strom_heat_pump']['behind']]);
        // die Menge rechnet der Hauptzähler nicht (abgezogen), sie bleibt aber seine Messung
        $main = $this->rows('strom', 'm_strom_main');
        self::assertEqualsWithDelta(array_sum(array_column($this->rows('strom', 'g_strom_wp'), 'qty')), array_sum(array_column($main, 'deduct')), 0.5);
        $h = $this->hh->compute(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas_main']], self::TODAY)['totals']['base']['eur_by_carrier'];
        self::assertEqualsWithDelta(self::carrier($r['stages']['today'], 'strom')['eur_year'] + $hp['eur_year'], $h['strom'], 0.03, 'Haushaltsrechnung: dasselbe Geld beim Strom');
        // ohne eigenen Vertrag ist der Subzähler nur eine Messung im Hauptzähler: kein eigenes Geld
        $this->store->write('strom/contracts.json', array_values(array_filter($this->store->read('strom/contracts.json', []), fn($c) => $c['id'] !== 'c_strom_wp')));
        $this->services();
        $plain = $this->ask(['heat' => ['utility' => 'gas']]);
        self::assertNotContains('strom_heat_pump', array_column($plain['carriers'], 'key'));
        self::assertNotContains('g_strom_wp', array_column($plain['uncounted'], 'meter_id'), 'auch nicht als Zähler ohne Preis');
    }

    // ── Punkt 2: vorhandene Hybridheizung ───────────────────────────────

    /**
     * Schaufenster mit Gas und der Hybrid-Wärmepumpe hinter dem Hauptzähler. Das Modell von heute rechnet den gemessenen Strom und
     * das Gas genau nach; eingestellt auf den günstigsten Umschaltpunkt bleibt die Wärme gleich und es wird billiger. Das Geld von
     * Hand: Änderung der Menge × Preis je Monat, Gas und Wärmepumpe; der Hauptzähler zahlt nichts dazu (er zieht ab, was sie braucht).
     */
    public function testExistingHybridSetToTheCheapestSwitchPoint(): void
    {
        $this->load('showcase');
        $r = $this->ask(['heat' => ['utility' => 'gas'], 'saving' => ['hybrid' => 'cheapest']]);
        $x = $r['heating']['existing'];
        $t = $r['stages']['today']; $s = $r['stages']['saved'];
        // heute als Modell = gemessen
        self::assertEqualsWithDelta(self::carrier($t, 'strom_heat_pump')['qty'], $x['power_kwh_today'], 0.15);
        self::assertEqualsWithDelta(self::carrier($t, 'gas')['qty'], $x['fuel_kwh_today'], 0.15);
        self::assertSame(['strom_heat_pump', 'measured', true], [$x['meter_key'], $x['hp_kw_source'], $x['active']]);
        // dieselbe Wärme: Gas × Nutzungsgrad + Wärme der Wärmepumpe, heute wie eingestellt
        $step = array_values(array_filter($r['steps'], fn($p) => $p['key'] === 'hybrid'))[0];
        self::assertEqualsWithDelta($x['fuel_kwh_today'] * 0.9 + $step['values']['hp_heat_kwh_today'], $x['fuel_kwh'] * 0.9 + $step['values']['hp_heat_kwh'], 0.5);
        self::assertGreaterThan($x['share_today'], $x['share']);
        // Geld von Hand
        $gas = $this->rows('gas', 'm_gas_main'); $hp = $this->rows('strom', 'g_strom_wp');
        $eur = 0.0;
        foreach ($t['months'] as $i => $mt) {
            $ms = $s['months'][$i]; $m = $mt['m'];
            $eur += ($ms['by_carrier']['gas']['qty'] - $mt['by_carrier']['gas']['qty']) * $gas[$m]['unit'];
            $eur += ($ms['by_carrier']['strom_heat_pump']['qty'] - $mt['by_carrier']['strom_heat_pump']['qty']) * $hp[$m]['unit'];
        }
        self::assertEqualsWithDelta($eur, self::steps($r)['hybrid'], 0.2);
        self::assertLessThan(-10.0, self::steps($r)['hybrid'], 'eingestellt ist es billiger');
        self::assertSame(self::carrier($t, 'strom')['eur_year'], self::carrier($s, 'strom')['eur_year']);
        self::assertEqualsWithDelta(self::carrier($t, 'strom')['qty'] + $x['power_kwh'] - $x['power_kwh_today'], self::carrier($s, 'strom')['qty'], 0.2, 'gemessen im Hauptzähler');
        // Umschaltpunkt: Strompreis der Wärmepumpe ÷ Gaspreis × 0,9, im Mittel der Monate
        $be = 0.0; foreach ($gas as $m => $g) $be += $hp[$m]['unit'] * 0.9 / $g['unit'] / 12;
        self::assertEqualsWithDelta($be, $x['break_even_cop'], 0.006);
        // Leistung: ohne Eingabe die höchste gemessene; eine größere eingegebene lässt mehr zu
        $big = $this->ask(['heat' => ['utility' => 'gas', 'hp_kw' => 3], 'saving' => ['hybrid' => 'cheapest']])['heating']['existing'];
        self::assertSame(['entered', 3.0], [$big['hp_kw_source'], $big['hp_kw']]);
        self::assertGreaterThan($x['share'], $big['share']);
        self::assertLessThan($x['capped_kwh'], $big['capped_kwh']);
        self::assertSame(['measured', $x['hp_kw']], [self::values($r, 'hp_kw_existing')[0]['origin'], self::values($r, 'hp_kw_existing')[0]['value']]);
        self::assertNotContains('heat_pump_power_limit', $r['not_included']);
        // ohne PV (kein Stundenraster): der Hauptzähler misst die Änderung ebenso, sein Geld bleibt
        $this->store->write('pv_einspeisung/meters.json', []); $this->store->write('pv_erzeugung/meters.json', []);
        $this->services();
        $n = $this->ask(['heat' => ['utility' => 'gas'], 'saving' => ['hybrid' => 'cheapest']]);
        self::assertNull($n['solar']);
        $nx = $n['heating']['existing'];
        self::assertEqualsWithDelta(self::carrier($n['stages']['today'], 'strom')['qty'] + $nx['power_kwh'] - $nx['power_kwh_today'], self::carrier($n['stages']['saved'], 'strom')['qty'], 0.2);
        self::assertSame(self::carrier($n['stages']['today'], 'strom')['eur_year'], self::carrier($n['stages']['saved'], 'strom')['eur_year']);
    }

    /** Teures Gas bleibt nicht billiger: Mit einem sehr günstigen Gaspreis (Vertrag in Stufe 2) läuft fast nur der Kessel. Ohne Hebel bleibt alles. */
    public function testExistingHybridFollowsThePrices(): void
    {
        $this->load('showcase');
        $off = $this->ask(['heat' => ['utility' => 'gas']]);
        self::assertSame($off['stages']['today']['eur_year'], $off['stages']['saved']['eur_year']);
        self::assertFalse($off['heating']['existing']['active']);
        $cheapGas = $this->ask(['heat' => ['utility' => 'gas'], 'saving' => ['hybrid' => 'cheapest', 'tariffs' => ['gas' => ['kind' => 'custom', 'working_price_ct' => 1, 'base_eur_month' => 10]]]]);
        self::assertLessThan(0.05, $cheapGas['heating']['existing']['share']);
        // ohne Wärmepumpe kein Hebel, mit Grund
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['saving' => ['hybrid' => 'cheapest']]);
        self::assertContains(['code' => 'lever_without_meter', 'lever' => 'hybrid'], $r['warnings']);
        self::assertSame([], self::steps($r));
        self::assertNull($r['heating']['existing']);
    }

    // ── Punkt 3: eigene Sonne senkt den Umschaltpunkt ───────────────────

    /**
     * Von Hand: Strom 30 ct, Gas 10 ct, Nutzungsgrad 0,9 → Umschaltpunkt 2,7. Kommt die Hälfte des Stroms aus eigener Sonne, die
     * sonst 8 ct Vergütung brächte: (0,5 × 8 + 0,5 × 30) ÷ 10 × 0,9 = 1,71. Ohne Vergütung (Balkonkraftwerk) 1,35.
     */
    public function testBreakEvenWithSunByHand(): void
    {
        self::assertEqualsWithDelta(2.7, HeatingPhysics::breakEven(0.30, 0.10, 0.9), 1e-12);
        self::assertEqualsWithDelta(1.71, HeatingPhysics::breakEvenWithSun(0.30, 0.10, 0.9, 0.5, 0.08), 1e-12);
        self::assertEqualsWithDelta(1.35, HeatingPhysics::breakEvenWithSun(0.30, 0.10, 0.9, 0.5, 0.0), 1e-12);
        self::assertEqualsWithDelta(2.7, HeatingPhysics::breakEvenWithSun(0.30, 0.10, 0.9, 0.0, 0.08), 1e-12, 'ohne Sonne der Netzpreis');
    }

    /**
     * Im Gas-Haus mit neuem Hybrid („immer das Günstigere“): Eine PV ohne Vergütung liefert ihren Überschuss umsonst, der Umschaltpunkt
     * sinkt und die Wärmepumpe heizt mehr. Eine Vergütung über dem Netzpreis dreht es um. Nur Wärmepumpe und „so oft wie möglich“ fragen
     * nicht nach dem Preis: Dort ändert die Sonne die Aufteilung nicht.
     */
    public function testOwnSunLowersTheSwitchPoint(): void
    {
        $this->load('eigenheim-klassisch');
        $hy = ['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'hybrid', 'pv_yield_per_kwp' => 1000]];
        $g = $this->ask($hy)['heating']['chosen'];
        self::assertSame(['hybrid_cheapest', null], [$g['key'], $g['sun_share']]);
        $free = $hy; $free['invest'] += ['pv_kwp' => 8, 'feed_in_ct' => 0];
        $p = $this->ask($free)['heating']['chosen'];
        self::assertGreaterThan(0.01, $p['sun_share']); self::assertLessThan(1.0, $p['sun_share']);
        self::assertLessThan($g['break_even_cop'], $p['break_even_cop']);
        self::assertGreaterThan($g['power_kwh'], $p['power_kwh'], 'mit eigener Sonne heizt die Wärmepumpe mehr');
        $dear = $hy; $dear['invest'] += ['pv_kwp' => 8, 'feed_in_ct' => 90];
        $d = $this->ask($dear)['heating']['chosen'];
        self::assertGreaterThan($g['break_even_cop'], $d['break_even_cop'], 'Vergütung über dem Netzpreis: Sonne ist teurer als das Netz');
        self::assertLessThan($g['power_kwh'], $d['power_kwh']);
        // die Haushalte ohne „immer das Günstigere“ bleiben, wie sie waren
        foreach ([['heating' => 'heat_pump'], ['heating' => 'hybrid', 'hybrid_mode' => 'max']] as $tech) {
            $a = $this->ask(['heat' => ['surface' => 'old'], 'invest' => $tech]); $b = $this->ask(['heat' => ['surface' => 'old'], 'invest' => $tech + ['plug_kwp' => 0.8, 'pv_yield_per_kwp' => 1000]]);
            self::assertSame(self::carrier($a['stages']['invested'], 'gas')['qty'], self::carrier($b['stages']['invested'], 'gas')['qty']);
        }
    }

    /**
     * Die Suche rechnet jede Kombination aus Hybrid und PV wie die einzelne Rechnung: Mit der Sonne am Umschaltpunkt hängt die Heizung
     * an der Größe der PV, nichts darf von einer anderen Größe gemerkt sein.
     */
    public function testSearchWithSunAtTheSwitchPointMatchesSingleRuns(): void
    {
        $this->load('eigenheim-klassisch');
        $base = ['heat' => ['surface' => 'old'], 'invest' => ['feed_in_ct' => 3, 'pv_yield_per_kwp' => 1000], 'costs' => ScenarioStagesTest::COSTS];
        $s = $this->ask($base + ['search' => ['budget_eur' => 50000, 'allow' => ['hybrid' => true, 'pv' => true, 'pv_max_kwp' => 6]]])['search'];
        $points = array_map(fn($p) => json_encode($p), $s['points']);
        foreach ([3, 4, 5, 6] as $k) {
            $one = $this->ask(['heat' => $base['heat'], 'costs' => $base['costs'], 'invest' => $base['invest'] + ['heating' => 'hybrid', 'pv_kwp' => $k]])['money'];
            self::assertContains(json_encode([$one['net_eur'], $one['saving_eur_year'], $one['plus_eur']]), $points, "Hybrid mit $k kWp");
        }
    }

    /**
     * Dasselbe mit großer Heizfläche und Dach: Die erste Aufteilung (Netzpreis) merkt die Suche je Heizung, Heizfläche und Dach, nicht
     * über sie hinweg (Laufzeit, `s1|`).
     */
    public function testSearchWithSunMatchesSingleRunsOnEverySurfaceAndRoof(): void
    {
        $this->load('eigenheim-klassisch');
        $base = ['heat' => ['surface' => 'old'], 'invest' => ['feed_in_ct' => 3, 'pv_yield_per_kwp' => 1000, 'roof_heat_pct' => 15], 'costs' => ScenarioStagesTest::COSTS];
        $s = $this->ask($base + ['search' => ['budget_eur' => 80000, 'allow' => ['hybrid' => true, 'pv' => true, 'pv_max_kwp' => 5, 'surface' => true, 'roof' => true]]])['search'];
        $points = array_map(fn($p) => json_encode($p), $s['points']);
        foreach ([3, 5] as $k) {
            $one = $this->ask(['heat' => $base['heat'], 'costs' => $base['costs'], 'invest' => $base['invest'] + ['heating' => 'hybrid', 'pv_kwp' => $k, 'surface_new' => 'large']]);
            $m = $one['money'];
            self::assertContains(json_encode([$m['net_eur'], $m['saving_eur_year'], $m['plus_eur']]), $points, "Hybrid, große Heizfläche, Dach, $k kWp");
        }
        // die Vorschläge zeigen Jahr und CO₂ wie die einzelne Rechnung ihrer Wahl (vom Jahr behält die Suche nur das CO₂)
        self::assertNotSame([], $s['proposals']);
        foreach ($s['proposals'] as $p) {
            $c = $p['choice'];
            $inv = ['heating' => $c['heating'], 'pv_kwp' => $c['pv_kwp'], 'battery_kwh' => $c['battery_kwh'], 'roof_heat_pct' => $c['roof'] ? 15 : 0]
                + ($c['hybrid_mode'] !== null ? ['hybrid_mode' => $c['hybrid_mode']] : []) + ($c['surface_new'] !== null ? ['surface_new' => $c['surface_new']] : []);
            $one = $this->ask(['heat' => $base['heat'], 'costs' => $base['costs'], 'invest' => array_replace($base['invest'], $inv)])['stages']['invested'];
            self::assertSame($one['eur_year'], $p['eur_year'], json_encode($c));
            self::assertGreaterThan(1000.0, $p['co2_kg']);
            self::assertEqualsWithDelta($one['co2_kg'], $p['co2_kg'], 0.11, json_encode($c));
        }
    }

    // ── Punkt 5: Spanne der Sonne ───────────────────────────────────────

    /** Tagesgang „tagsüber weg“ von Hand: 8 bis 17 Uhr ein Viertel, also 9 × 0,25 + 15 × 1 = 17,25 Teile. */
    public function testAwayShapeByHand(): void
    {
        $s = HomeSolar::shape('away');
        self::assertEqualsWithDelta(1.0, array_sum($s), 1e-12);
        self::assertEqualsWithDelta([1 / 17.25, 1 / 17.25, 0.25 / 17.25, 0.25 / 17.25, 1 / 17.25], [$s[3], $s[7], $s[8], $s[16], $s[17]], 1e-12);
    }

    /**
     * Ohne eigene Viertelstunden: Die Mitte bleibt das Mittel der zwei Tagesgänge, die Grenze nach unten reicht bis „tagsüber weg“.
     * Mit eigenen Viertelstunden bleibt es bei der Messung (keine Spanne). Lastspitzen unter einer Stunde sind genannt.
     */
    public function testSunRangeIncludesAbsenceButKeepsTheMiddle(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['heat' => ['surface' => 'old'], 'invest' => ['pv_kwp' => 8, 'pv_yield_per_kwp' => 950, 'feed_in_ct' => 7.5]]);
        $s = $r['solar'];
        $p = $s['self_kwh_by_profile'];
        self::assertSame(['even', 'evening', 'away'], array_keys($p));
        self::assertEqualsWithDelta(($p['even'] + $p['evening']) / 2, $s['self_kwh'], 0.06, 'Mitte ohne „tagsüber weg“');
        self::assertSame([min($p), max($p)], [$s['self_kwh_low'], $s['self_kwh_high']]);
        self::assertSame($p['away'], $s['self_kwh_low'], 'wer tagsüber weg ist, nutzt am wenigsten selbst');
        self::assertLessThan(min($p['even'], $p['evening']) - 100, $p['away']);
        self::assertEqualsWithDelta(7600.0, $s['self_kwh'] + $s['feed_kwh'], 0.2);
        self::assertContains('sub_hour_peaks', $r['not_included']);
        self::assertNotContains('sub_hour_peaks', $this->ask(['heat' => ['surface' => 'old']])['not_included'], 'ohne Sonne nicht genannt');
        $this->load('eigenheim-modern');
        $m = $this->ask(['invest' => ['battery_kwh' => 5]]);
        self::assertSame(['measured'], array_keys($m['solar']['self_kwh_by_profile']));
        self::assertSame($m['stages']['invested']['eur_year_low'], $m['stages']['invested']['eur_year_high']);
    }

    // ── Punkt 6: EEG 2027, Grenze der Einspeisung ───────────────────────

    /**
     * Drei Stunden von Hand, Sonne 50 / 30 / 20 % von 10 kWh, Grenze 2,5 kWh je Stunde: Die erste Stunde gibt 2,5 kWh ab, die zweite
     * 0,5 kWh, die dritte nichts (3 kWh abgeregelt, 7 kWh eingespeist). Die Grenze gilt nur für das, was die neue Anlage dazu einspeist.
     */
    public function testFeedCapByHand(): void
    {
        $g = ['m' => [1, 1, 1], 'sun' => [0.5, 0.3, 0.2]];
        $x = HomeSolar::run($g, ['r' => [0.0, 0.0, 0.0], 'e' => [0.0, 0.0, 0.0]], 10.0, 0.0, 2.5);
        self::assertEqualsWithDelta([7.0, 3.0, 0.0], [$x['feed'][1], $x['cut'][1], $x['import'][1]], 1e-12);
        $y = HomeSolar::run($g, ['r' => [0.0, 0.0, 0.0], 'e' => [1.0, 0.0, 0.0]], 10.0, 0.0, 2.5);
        self::assertEqualsWithDelta([8.0, 3.0], [$y['feed'][1], $y['cut'][1]], 1e-12, 'die alte Einspeisung bleibt');
        // ein Speicher lädt vor der Grenze (2 kWh, Leistung 1 kW bei 0,5 C): erste Stunde 5 − 1 = 4, davon 1,5 abgeregelt; zweite
        // Stunde 3 − 1 = 2; dritte Stunde ist er voll, 2 gehen ins Netz
        $z = HomeSolar::run($g, ['r' => [0.0, 0.0, 0.0], 'e' => [0.0, 0.0, 0.0]], 10.0, 2.0, 2.5);
        self::assertEqualsWithDelta([1.5, 6.5], [$z['cut'][1], $z['feed'][1]], 1e-12);
        $free = HomeSolar::run($g, ['r' => [0.0, 0.0, 0.0], 'e' => [0.0, 0.0, 0.0]], 10.0, 0.0);
        self::assertSame([10.0, 0.0], [$free['feed'][1], $free['cut'][1]]);
    }

    /**
     * Gas-Haus mit neuer PV 8 kWp. Rechnung im Juni 2026 (Inbetriebnahme 01.07.2026): altes Recht, keine Grenze, kein Hinweis.
     * Rechnung im Dezember 2026 (Inbetriebnahme 01.01.2027): die Grenze des EEG 2027 mit ihren Werten und der Hinweis auf § 104.
     * Mit erfundener Grenze (Anteil 0,3): ohne Smart Meter abgeregelt in der Mitte, mit Smart Meter nicht, „offen“ nur an der
     * ungünstigen Grenze der Spanne.
     */
    public function testEeg2027FeedCapInTheStages(): void
    {
        $this->load('eigenheim-klassisch');
        $in = ['heat' => ['surface' => 'old'], 'invest' => ['pv_kwp' => 8, 'pv_yield_per_kwp' => 1000, 'feed_in_ct' => 7.5], 'costs' => ScenarioStagesTest::COSTS];
        $pending = $this->ask($in);
        self::assertSame([], array_intersect(['eeg2027_pending', 'eeg2027_state_aid', 'feed_in_capped'], array_column($pending['warnings'], 'code')), 'altes Recht');
        self::assertSame([null, 0.0], [$pending['solar']['feed_cap'], $pending['solar']['cut_kwh']]);
        // das Gesetz, Inbetriebnahme 01.01.2027: ohne Smart Meter 50 % der kWp je Stunde, mit Smart Meter frei
        $dec = fn(string $sm): array => $this->st->compute(array_replace_recursive($in, ['invest' => ['smart_meter' => $sm]]), '2026-12-15');
        $lawNo = $dec('no'); $lawYes = $dec('yes');
        self::assertSame(['always', 0.5, 4.0, 'de.eeg.9.2'], [$lawNo['solar']['feed_cap']['applies'], $lawNo['solar']['feed_cap']['share'],
            $lawNo['solar']['feed_cap']['kwh_per_hour'], $lawNo['solar']['feed_cap']['source']]);
        self::assertNull($lawYes['solar']['feed_cap']);
        $aid = array_values(array_filter($lawYes['warnings'], fn($x) => $x['code'] === 'eeg2027_state_aid'));
        self::assertSame([['code' => 'eeg2027_state_aid', 'source' => 'de.eeg.104', 'commissioned_on' => '2027-01-01']], $aid);
        self::assertNotContains('eeg2027_pending', array_column($lawYes['warnings'], 'code'));
        // ein angekündigtes Gesetz (Länderkern meldet `pending`, über die Naht): nur der Hinweis, keine Grenze, dieselben Zahlen
        $this->services(fn(string $day): array => ['status' => 'pending', 'source' => 'de.eeg.2027', 'changes' => ['feed_in_cap', 'feed_in_rate', 'negative_prices_intraday']]);
        $ann = $this->ask(array_replace_recursive($in, ['invest' => ['smart_meter' => 'no']]));
        $w = array_values(array_filter($ann['warnings'], fn($x) => $x['code'] === 'eeg2027_pending'))[0] ?? null;
        self::assertSame(['de.eeg.2027', true], [$w['source'] ?? null, in_array('feed_in_cap', $w['changes'] ?? [], true)]);
        self::assertSame([null, $pending['stages']], [$ann['solar']['feed_cap'], $ann['stages']]);
        $this->services(fn(string $day): array => ['status' => 'in_force', 'share' => 0.3, 'always_from_kw' => 25.0, 'source' => 'de.eeg.2027']);
        $ask = fn(string $sm) => $this->ask(array_replace_recursive($in, ['invest' => ['smart_meter' => $sm]]));
        $yes = $ask('yes'); $no = $ask('no'); $open = $ask('open');
        self::assertNull($yes['solar']['feed_cap']);
        self::assertSame($pending['stages']['invested']['eur_year'], $yes['stages']['invested']['eur_year'], 'mit Smart Meter wie ohne Grenze');
        self::assertSame(['always', 0.3, 2.4], [$no['solar']['feed_cap']['applies'], $no['solar']['feed_cap']['share'], $no['solar']['feed_cap']['kwh_per_hour']]);
        self::assertGreaterThan(50.0, $no['solar']['cut_kwh']);
        self::assertEqualsWithDelta($pending['solar']['feed_kwh'] - $no['solar']['cut_kwh'], $no['solar']['feed_kwh'], 0.2, 'abgeregelt fehlt in der Einspeisung');
        self::assertLessThan($yes['money']['saving_eur_year'], $no['money']['saving_eur_year']);
        self::assertSame($yes['stages']['invested']['eur_year'], $open['stages']['invested']['eur_year'], 'offen: die Mitte ohne Kappung');
        self::assertSame(0.0, $open['solar']['cut_kwh']); self::assertGreaterThan(50.0, $open['solar']['cut_kwh_high']);
        self::assertGreaterThan($yes['stages']['invested']['eur_year_high'], $open['stages']['invested']['eur_year_high'], 'offen: die ungünstige Grenze mit Kappung');
        self::assertNotContains('eeg2027_pending', array_column($no['warnings'], 'code'));
        $capped = array_values(array_filter($no['warnings'], fn($x) => $x['code'] === 'feed_in_capped'))[0];
        self::assertSame(['always', (int)round($no['solar']['cut_kwh_high'])], [$capped['applies'], $capped['count']]);
        self::assertContains('feed_in_capped', array_column($open['warnings'], 'code'));
        self::assertNotContains('feed_in_capped', array_column($yes['warnings'], 'code'));
    }

    /**
     * v3.15.0 (eeg2, E72, L-EEG2-1) — die Vergütung einer neuen PV als Vorschlag aus dem Länderkern (EEG 2027), am Tag der
     * Inbetriebnahme (erster Tag des Folgemonats). Gerechnet wird mit dem Vorschlag wie mit derselben Zahl von Hand; ein eigener
     * Satz geht vor; ab 20 kWp (Marktwert) und vor 2027 (altes Recht) bleibt der Wert offen. Das Gas-Haus bekommt in der Suche
     * PV ohne eigenen Satz (L-K5b B2).
     */
    public function testTheFeedInRateIsSuggestedFromTheCountryCore(): void
    {
        $this->load('eigenheim-klassisch');
        $in = ['heat' => ['surface' => 'old'], 'invest' => ['pv_kwp' => 8, 'pv_yield_per_kwp' => 1000], 'costs' => ScenarioStagesTest::COSTS];
        $at = fn(array $x, string $day): array => $this->st->compute($x, $day);
        // Rechnung 15.12.2026 → Inbetriebnahme 01.01.2027: 8 ct − 1 ct = 7,00 ct in jedem Jahr
        $r = $at($in, '2026-12-15');
        self::assertTrue($r['valid']);
        $v = self::values($r, 'feed_in_ct')[0];
        self::assertSame([7.0, 7.0, 'source', 'at_commissioning', 'de.eeg.48.2', 'EEG 2027', null], [$v['value'], $v['used'], $v['origin'], $v['basis'], $v['source'], $v['source_name'], $v['hint']]);
        self::assertSame(['2027-01-01', 'feed_in_tariff', 'pending', 0], [$v['detail']['commissioned_on'], $v['detail']['kind'], $v['detail']['state_aid'], $v['detail']['degression_steps']]);
        self::assertSame([7.0, 7.0, 7.0, 7.0], array_column($v['detail']['by_year'], 'ct'));
        self::assertNotContains('feed_in_ct', array_column($r['missing'], 'key'));
        self::assertNotNull($r['money']['saving_eur_year'] ?? null, 'gerechnet, nicht „fehlt“');
        // mit dem Vorschlag wie mit derselben Zahl von Hand (bis auf die Herkunft des Werts)
        $own = $at(array_replace_recursive($in, ['invest' => ['feed_in_ct' => 7.0]]), '2026-12-15');
        self::assertSame([$own['stages'], $own['money']], [$r['stages'], $r['money']]);
        self::assertSame(['entered', 7.0], [self::values($own, 'feed_in_ct')[0]['origin'], self::values($own, 'feed_in_ct')[0]['used']]);
        // ein eigener Satz geht vor
        $eight = $at(array_replace_recursive($in, ['invest' => ['feed_in_ct' => 8.2]]), '2026-12-15');
        self::assertSame([7.0, 8.2, 'entered'], [self::values($eight, 'feed_in_ct')[0]['value'], self::values($eight, 'feed_in_ct')[0]['used'], self::values($eight, 'feed_in_ct')[0]['origin']]);
        self::assertGreaterThan($r['money']['saving_eur_year'], $eight['money']['saving_eur_year']);
        // Rechnung 15.08.2027 → Inbetriebnahme 01.09.2027: einmal gesenkt (§ 49), die Quelle nennt § 49
        $v9 = self::values($at($in, '2027-08-15'), 'feed_in_ct')[0];
        self::assertSame([6.92, 'de.eeg.49', 1, '2027-09-01'], [$v9['value'], $v9['source'], $v9['detail']['degression_steps'], $v9['detail']['commissioned_on']]);
        // ab 20 kWp keine feste Vergütung: offen mit dem Hinweis auf den Marktwert
        $big = $at(array_replace_recursive($in, ['invest' => ['pv_kwp' => 20]]), '2026-12-15');
        $vb = self::values($big, 'feed_in_ct')[0];
        self::assertSame([null, 'open', 'market_value', 'market_value'], [$vb['value'], $vb['origin'], $vb['hint'], $vb['detail']['kind']]);
        self::assertContains('feed_in_ct', array_column($big['missing'], 'key'));
        // Rechnung im Juni 2026 (Inbetriebnahme 2026, altes Recht): offen wie bisher
        $v6 = self::values($this->ask($in), 'feed_in_ct')[0];
        self::assertSame([null, 'open', 'feed_in_rate_at_commissioning', null], [$v6['value'], $v6['origin'], $v6['hint'], $v6['detail']]);
        // Suche im Gas-Haus ohne eigenen Satz: PV ist dabei (bis 10 kWp), vor 2027 nicht (Grund feed_in_open)
        $search = ['heat' => ['surface' => 'old'], 'invest' => ['pv_yield_per_kwp' => 1000], 'costs' => ScenarioStagesTest::COSTS, 'search' => ['budget_eur' => 30000, 'allow' => ['pv' => true, 'pv_max_kwp' => 6]]];
        $sDec = $at($search, '2026-12-15')['search'];
        self::assertNotContains(['key' => 'pv', 'reason_code' => 'feed_in_open'], $sDec['excluded']);
        self::assertNotEmpty(array_filter($sDec['proposals'], fn($p) => $p['choice']['pv_kwp'] > 0), 'Vorschlag mit PV');
        self::assertContains(['key' => 'pv', 'reason_code' => 'feed_in_open'], $this->ask($search)['search']['excluded']);
    }

    /**
     * v3.15.1 (#148) — der Hinweis auf den Satz der Bundesnetzagentur steht nur, wo der Länderkern eine gesetzliche Vergütung kennt
     * (`feed_in_rate`). In einem anderen Land bleibt das Feld offen, ohne Verweis auf eine deutsche Behörde.
     */
    public function testTheFeedInHintNeedsACountryWithSuchARate(): void
    {
        $this->load('eigenheim-klassisch');
        $in = ['heat' => ['surface' => 'old'], 'invest' => ['pv_kwp' => 8, 'pv_yield_per_kwp' => 1000], 'costs' => ScenarioStagesTest::COSTS];
        self::assertSame('feed_in_rate_at_commissioning', self::values($this->st->compute($in, '2026-06-10'), 'feed_in_ct')[0]['hint']);
        $this->settings->set(['country' => 'AT']);
        foreach (['2026-06-10', '2026-12-15'] as $day) {
            $r = $this->st->compute($in, $day); $v = self::values($r, 'feed_in_ct')[0];
            self::assertSame([null, null, 'open', null, null, null], [$v['value'], $v['used'], $v['origin'], $v['hint'], $v['source'], $v['detail']], $day);
            self::assertContains('feed_in_ct', array_column($r['missing'], 'key'), "$day: das Feld bleibt gefragt");
        }
        // der eigene Satz rechnet auch dort
        $own = $this->st->compute(array_replace_recursive($in, ['invest' => ['feed_in_ct' => 6.0]]), '2026-12-15');
        self::assertSame([6.0, 'entered', null], [self::values($own, 'feed_in_ct')[0]['used'], self::values($own, 'feed_in_ct')[0]['origin'], self::values($own, 'feed_in_ct')[0]['hint']]);
    }

    /**
     * v3.15.0 (eeg2, L-EEG2-2 F9 A) — eine Wohnung (`gebaeudetyp` `whg`) hat meist kein eigenes Dach: Die Suche nimmt keine PV
     * (Grund `no_own_roof`), außer mit eigenem Satz oder eigener Wahl; das Balkonkraftwerk bleibt, auch zur Miete. Ein Haus
     * (`efh`) bekommt seine PV-Vorschläge (testTheFeedInRateIsSuggestedFromTheCountryCore).
     */
    public function testAFlatGetsNoPvProposalButKeepsItsBalconyUnit(): void
    {
        $this->load('etw-fernwaerme');
        self::assertSame('whg', $this->settings->get('gebaeudetyp'));
        $day = '2026-12-15';
        $search = ['search' => ['budget_eur' => 30000, 'allow' => ['pv' => true, 'battery' => true, 'plug' => true]], 'costs' => ScenarioStagesTest::COSTS];
        $flat = $this->st->compute($search, $day);
        $s = $flat['search'];
        self::assertContains(['key' => 'pv', 'reason_code' => 'no_own_roof'], $s['excluded']);
        self::assertSame([7.0, null], [self::values($flat, 'feed_in_ct')[0]['value'], self::values($flat, 'feed_in_ct')[0]['used']], 'Vorschlag steht da, gerechnet wird er nicht');
        self::assertNotContains('eeg2027_state_aid', array_column($flat['warnings'], 'code'), 'ohne PV in der Suche kein Hinweis auf § 104');
        self::assertSame([], array_values(array_filter($s['proposals'], fn($p) => $p['choice']['pv_kwp'] > 0)), 'keine PV vorgeschlagen');
        self::assertNotEmpty(array_filter($s['proposals'], fn($p) => $p['choice']['plug']), 'das Balkonkraftwerk bleibt vorgeschlagen');
        // mit eigenem Satz oder eigener Wahl rechnet die Suche PV
        $own = $this->st->compute(array_replace_recursive($search, ['invest' => ['feed_in_ct' => 7.0]]), $day)['search'];
        self::assertNotContains(['key' => 'pv', 'reason_code' => 'no_own_roof'], $own['excluded']);
        $chosen = $this->st->compute(array_replace_recursive($search, ['invest' => ['pv_kwp' => 5]]), $day);
        self::assertNotContains(['key' => 'pv', 'reason_code' => 'no_own_roof'], $chosen['search']['excluded']);
        self::assertNotNull($chosen['solar'], 'die gewählte PV ist gerechnet');
        // zur Miete (Wohnung): das Balkonkraftwerk bleibt der Vorschlag
        $this->load('mieterin');
        $t = $this->st->compute(['invest' => ['plug_kwp' => 0.8], 'costs' => ['plug_eur' => 600], 'search' => ['budget_eur' => 1000, 'tenant' => true, 'allow' => ['plug' => true]]], $day)['search'];
        self::assertNotEmpty(array_filter($t['proposals'], fn($p) => $p['choice']['plug']), 'Mieterin: Balkonkraftwerk vorgeschlagen');
    }

    /**
     * Die Suche rechnet nur die Mitte der Spanne (Laufzeit): Mit verkündeter Grenze muss jede PV-Größe dasselbe Geld zeigen wie die
     * einzelne Rechnung, ohne Smart Meter gekappt, bei „offen“ ohne Kappung (die Kappung steht dort nur an der Grenze der Spanne).
     */
    public function testSearchUnderTheFeedCapMatchesSingleRuns(): void
    {
        $this->load('eigenheim-klassisch');
        $this->services(fn(string $day): array => ['status' => 'in_force', 'share' => 0.3, 'always_from_kw' => 25.0, 'source' => 'de.eeg.2027']);
        foreach (['no', 'open'] as $sm) {
            $base = ['heat' => ['surface' => 'old'], 'invest' => ['feed_in_ct' => 7.5, 'pv_yield_per_kwp' => 1000, 'smart_meter' => $sm], 'costs' => ScenarioStagesTest::COSTS];
            $s = $this->ask($base + ['search' => ['budget_eur' => 50000, 'allow' => ['pv' => true, 'pv_max_kwp' => 8]]])['search'];
            $points = array_map(fn($p) => json_encode($p), $s['points']);
            foreach ([4, 8] as $k) {
                $one = $this->ask(['heat' => $base['heat'], 'costs' => $base['costs'], 'invest' => $base['invest'] + ['pv_kwp' => $k]]);
                self::assertSame($sm === 'no' ? 'always' : 'range', $one['solar']['feed_cap']['applies']);
                $m = $one['money'];
                self::assertContains(json_encode([$m['net_eur'], $m['saving_eur_year'], $m['plus_eur']]), $points, "PV $k kWp, Smart Meter $sm");
            }
        }
    }

    // ── Punkt 7: Hebel der alten Werkstatt mit neuem Platz (L-K3) ───────

    /**
     * Preis von Heizöl und Pellets (Stufe 2, je Liter bzw. kg wie im Tankbuch): je kWh mit dem Heizwert der Einstellungen (10 kWh je
     * Liter, 4,8 kWh je kg), der feste Teil bleibt. Von Hand: Menge × (neuer Preis − alter Preis) je Monat.
     */
    public function testFuelPricesOfHeatingOilAndPellets(): void
    {
        $this->load('showcase');
        $r = $this->ask(['saving' => ['fuel_prices' => ['heizoel' => 1.2, 'pellets' => 0.40]]]);
        $eur = 0.0;
        foreach (['heizoel' => ['m_heizoel_tank', 1.2 / 10.0], 'pellets' => ['m_pellets_lager', 0.40 / 4.8]] as $u => [$id, $p]) {
            foreach ($this->rows($u, $id) as $x) $eur += $x['qty'] * ($p - $x['unit']);
            self::assertEqualsWithDelta(self::carrier($r['stages']['today'], $u)['qty'], self::carrier($r['stages']['saved'], $u)['qty'], 1e-9, 'die Menge bleibt');
        }
        self::assertEqualsWithDelta($eur, self::steps($r)['contract'], 0.02);
        $v = array_column(self::values($r, 'fuel_price_pellets'), null, 'key')['fuel_price_pellets'];
        self::assertSame([0.463, 0.40, 'de.depi.pellet_price', 'EUR/kg'], [$v['value'], $v['used'], $v['source'], $v['unit']]);
        self::assertSame([null, 'EUR/l', 'price_of_last_delivery'], [self::values($r, 'fuel_price_heizoel')[0]['value'], self::values($r, 'fuel_price_heizoel')[0]['unit'], self::values($r, 'fuel_price_heizoel')[0]['hint']]);
        $this->load('eigenheim-klassisch');
        self::assertContains(['code' => 'tariff_without_meter', 'carrier' => 'heizoel'], $this->ask(['saving' => ['fuel_prices' => ['heizoel' => 1.2]]])['warnings']);
    }

    /**
     * Pellets als fünfte Heizung im Gas-Haus: dieselbe Wärme (Gas × 0,9) aus einem Kessel mit 0,9 (Annahme), also so viele kWh Pellets
     * wie Gas; Preis 0,463 €/kg (DEPI, Dezember 2026) ÷ 4,8 kWh/kg. Der Gasanschluss fällt weg. Ohne Länderwert offen.
     */
    public function testPelletsAsFifthHeating(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'pellets']]);
        $gas = self::carrier($r['stages']['reference'], 'gas')['qty'];
        $p = self::carrier($r['stages']['invested'], 'pellets_new');
        self::assertSame('heat', $p['role']);
        self::assertEqualsWithDelta($gas * 0.9 / 0.9, $p['qty'], 0.2);
        self::assertEqualsWithDelta($p['qty'] * 0.463 / 4.8, $p['eur_year'], 0.02);
        self::assertSame([0.0, 0.0], [self::carrier($r['stages']['invested'], 'gas')['eur_year'], self::carrier($r['stages']['invested'], 'gas')['qty']]);
        self::assertSame(['costs_open', [['key' => 'pellets_eur', 'for' => 'pellets']]], [$r['money']['reason_code'], array_values(array_filter($r['missing'], fn($x) => $x['key'] === 'pellets_eur'))]);
        self::assertSame(['de.depi.pellet_price', 0.463], [self::values($r, 'pellet_eur_per_kg')[0]['source'], self::values($r, 'pellet_eur_per_kg')[0]['value']]);
        self::assertSame('pellets', array_column($r['carriers'], null, 'key')['pellets_new']['utility']);
        $line = array_column(array_values(array_filter($r['steps'], fn($x) => $x['key'] === 'heating'))[0]['values']['lines'], null, 'carrier')['gas'];
        self::assertSame(0.0, $line['fixed_after'], 'der Gasanschluss fällt weg');
        // mit eigenem Preis und Anschaffung rechnet auch das Geld; die Suche kennt Pellets
        $own = $this->ask(['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'pellets', 'pellet_eur_per_kg' => 0.30], 'costs' => ['pellets_eur' => 20000]]);
        self::assertEqualsWithDelta(self::carrier($own['stages']['invested'], 'pellets_new')['qty'] * 0.30 / 4.8, self::carrier($own['stages']['invested'], 'pellets_new')['eur_year'], 0.02);
        self::assertNull($own['money']['reason_code']);
        $s = $this->ask(['heat' => ['surface' => 'old'], 'costs' => ['pellets_eur' => 20000], 'search' => ['budget_eur' => 30000, 'allow' => ['pellets' => true]]])['search'];
        self::assertSame(2, $s['evaluated'], 'bleibt oder Pellets');
        $this->settings->set(['country' => 'AT']);
        $at = $this->ask(['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'pellets']]);
        self::assertSame('pellet_price_open', $at['stages']['invested']['reason_code']);
        self::assertContains(['key' => 'pellet_eur_per_kg', 'for' => 'pellets'], $at['missing']);
    }

    /** „Wärmepumpe besser einstellen“ (JAZ 3 → 4): Strom der Wärmepumpe × 3 ÷ 4, von Hand Menge × ¼ × Preis. Ohne Zähler der Wärmepumpe aus. */
    public function testBetterSettingsOfTheHeatPump(): void
    {
        $this->load('eigenheim-modern');
        $r = $this->ask(['saving' => ['hp_jaz_from' => 3, 'hp_jaz_to' => 4]]);
        $eur = 0.0; foreach ($this->rows('strom', self::HP) as $x) $eur += $x['qty'] * 0.25 * $x['unit'];
        self::assertEqualsWithDelta(-$eur, self::steps($r)['hp_jaz'], 0.02);
        self::assertEqualsWithDelta(self::carrier($r['stages']['today'], 'strom_heat_pump')['qty'] * 0.75, self::carrier($r['stages']['saved'], 'strom_heat_pump')['qty'], 0.2);
        $this->load('eigenheim-klassisch');
        self::assertContains(['code' => 'lever_without_meter', 'lever' => 'hp_jaz'], $this->ask(['saving' => ['hp_jaz_from' => 3, 'hp_jaz_to' => 4]])['warnings']);
    }

    /** PV erweitern: Mit der Größe der vorhandenen PV gilt ihr gemessener Ertrag je kWp, die neue Einspeisung zur neuen Vergütung. */
    public function testExtendTheExistingPv(): void
    {
        $this->load('eigenheim-modern');
        $w = [];
        $gen = array_sum(array_map(fn($m) => $m['base']['gen'], $this->consumption->atDate(self::TODAY, fn() => $this->hh->pvYear(self::TODAY, $w))['months']));
        $r = $this->ask(['invest' => ['pv_kwp' => 3, 'pv_kwp_now' => 8, 'feed_in_ct' => 7.5]]);
        self::assertTrue($r['solar']['extends']);
        $v = self::values($r, 'pv_yield_per_kwp')[0];
        self::assertSame(['measured', 'existing_pv'], [$v['origin'], $v['basis']]);
        self::assertEqualsWithDelta(round($gen / 8), $v['value'], 0.6);
        self::assertEqualsWithDelta(3 * $gen / 8, $r['solar']['yield_kwh'], 0.2);
        self::assertSame(8.0, self::values($r, 'pv_kwp_now')[0]['used']);
        // ohne Größe der vorhandenen PV der Ertrag aus der Einstrahlung (wie bisher)
        self::assertSame('radiation_normal', self::values($this->ask(['invest' => ['pv_kwp' => 3, 'feed_in_ct' => 7.5]]), 'pv_yield_per_kwp')[0]['basis']);
    }

    /** Modell der Stufe 1 wie in der Werkstatt je Zähler: „wie letztes Jahr“ ergibt dieselben Beträge, ein unbekanntes Modell wird abgewiesen. */
    public function testModelOfTheFirstStage(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['model' => 'last_year']);
        foreach (['gas' => 'm_gas_haus', 'wasser' => 'm_wasser_haupt', 'strom' => 'm_strom_haus'] as $u => $id) {
            $w = $this->svc->compute(['utility' => $u, 'meter_id' => $id, 'model' => 'last_year'], self::TODAY)['totals']['base'];
            self::assertEqualsWithDelta([$w['cost'], $w['qty']], [self::carrier($r['stages']['today'], $u)['eur_year'], self::carrier($r['stages']['today'], $u)['qty']], 0.11, $u);
        }
        self::assertNotEquals($this->ask([])['stages']['today']['eur_year'], $r['stages']['today']['eur_year']);
        self::assertSame(['last_year', 'standard'], [self::values($r, 'model')[0]['used'], self::values($r, 'model')[0]['value']]);
        $this->expectException(\Energietracker\Support\LocalizedException::class);
        ScenarioStages::normalize(['model' => 'gefühlt']);
    }

    // ── Punkt 9: Balkonkraftwerk nach § 8 Abs. 5a EEG ───────────────────

    /** Wechselrichter von Hand: 2 kWh Sonne auf 50 / 30 / 20 %, je Stunde höchstens 0,8 kWh → 0,2 kWh gekappt, 1,8 kWh genutzt. */
    public function testInverterClipsByHand(): void
    {
        $x = HomeSolar::run(['m' => [1, 1, 1], 'sun' => [0.5, 0.3, 0.2]], ['r' => [1.0, 1.0, 1.0], 'e' => [0.0, 0.0, 0.0]], 2.0, 0.0, null, 0.8);
        self::assertEqualsWithDelta([0.2, 1.2, 0.0], [$x['clipped'][1], $x['import'][1], $x['feed'][1]], 1e-12);
    }

    /**
     * § 8 Abs. 5a EEG aus dem Länderkern: bis 2 kWp Module (2,0 geht, 2,01 nicht), Wechselrichter 800 VA. Mit 2 kWp kappt er in der
     * Mittagssonne; ein Land ohne Zeile rechnet kein Balkonkraftwerk und sagt warum (keine Zahl im Code).
     */
    public function testPlugInSolarWithinTheLegalLimit(): void
    {
        $this->load('mieterin');
        $in = fn(float $kwp) => ['invest' => ['plug_kwp' => $kwp, 'pv_yield_per_kwp' => 1000], 'costs' => ['plug_eur' => 600]];
        $two = $this->ask($in(2.0));
        self::assertSame(800.0, $two['solar']['inverter_va']);
        self::assertGreaterThan(5.0, $two['solar']['clipped_kwh']);
        self::assertEqualsWithDelta(2.0 * 1000 * 0.7 - $two['solar']['clipped_kwh'], $two['solar']['yield_kwh'], 0.15);
        self::assertSame(0.0, $this->ask($in(0.8))['solar']['clipped_kwh'], '0,8 kWp erreicht 800 W hier nie');
        try { $this->ask($in(2.01)); self::fail('2,01 kWp angenommen'); }
        catch (\Energietracker\Support\LocalizedException $e) { self::assertSame(['errors.forecast.paramInvalid', 'invest.plug_kwp', '0…2'], [$e->key, $e->params['param'], $e->params['range']]); }
        $this->settings->set(['country' => 'AT']);
        $at = $this->ask($in(0.8) + ['search' => ['budget_eur' => 1000, 'tenant' => true, 'allow' => ['plug' => true]]]);
        self::assertSame('plug_limit_unknown', $at['stages']['invested']['reason_code']);
        self::assertContains(['key' => 'plug', 'reason_code' => 'plug_limit_unknown'], $at['search']['excluded']);
    }

    // ── Punkt 4: Leistung der Wärmepumpe ────────────────────────────────

    /**
     * Ein Tag von Hand: −5 °C, 100 kWh Raumwärme und 10 kWh Warmwasser, Wärmepumpe mit 2 kW (48 kWh am Tag). Das Warmwasser
     * zuerst, dann 38 kWh Raumwärme; allein liefert der Heizstab die übrigen 62 kWh als Strom, im Hybrid der Kessel.
     */
    public function testPowerLimitOfTheHeatPumpByHand(): void
    {
        $days = ['date' => ['2026-01-15'], 'm' => [1], 't' => [-5.0], 'heat' => [1.0], 'even' => [1.0], 'years' => 1];
        $heat = array_fill(1, 12, 0.0); $water = array_fill(1, 12, 0.0); $heat[1] = 100.0; $water[1] = 10.0;
        $q = 0.45;
        $cr = HeatingPhysics::cop($q, HeatingPhysics::flow('large', -5.0)['flow'], -5.0); $cw = HeatingPhysics::cop($q, 55.0, -5.0);
        $hp = HeatingPhysics::split($days, $heat, $water, 'heat_pump', 'large', $q, 1.0, 20.0, [], 2.0);
        self::assertEqualsWithDelta([62.0, 62.0, 48.0, 1], [$hp['rod'], $hp['capped'], $hp['hp_heat'], $hp['capped_days']], 1e-9);
        self::assertEqualsWithDelta(10 / $cw + 38 / $cr + 62, $hp['power'][1], 1e-9);
        self::assertEqualsWithDelta(0.0, $hp['boiler'][1], 1e-9);
        $hy = HeatingPhysics::split($days, $heat, $water, 'hybrid_max', 'large', $q, 1.0, 20.0, [], 2.0);
        self::assertEqualsWithDelta([0.0, 62.0, 10 / $cw + 38 / $cr], [$hy['rod'], $hy['boiler'][1], $hy['power'][1]], 1e-9);
        // ohne Grenze wie bisher
        $free = HeatingPhysics::split($days, $heat, $water, 'heat_pump', 'large', $q);
        self::assertEqualsWithDelta([0.0, 110.0, 10 / $cw + 100 / $cr], [$free['rod'], $free['hp_heat'], $free['power'][1]], 1e-9);
    }

    /** Im Gas-Haus: eine zu kleine Wärmepumpe allein braucht den Heizstab, das steht da; ohne Eingabe keine Grenze (wie bisher). */
    public function testTooSmallHeatPumpNeedsTheHeatingRod(): void
    {
        $this->load('eigenheim-klassisch');
        $in = ['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'heat_pump']];
        $free = $this->ask($in);
        self::assertContains('heat_pump_power_limit', $free['not_included']);
        $v = self::values($free, 'hp_kw')[0];
        self::assertSame(['measured', null], [$v['origin'], $v['used']]);
        self::assertEqualsWithDelta($free['heating']['load_kw'], $v['value'], 0.6, 'Vorschlag = Heizlast aus dem Verbrauch');
        $in['invest']['hp_kw'] = 3;
        $small = $this->ask($in);
        $w = array_values(array_filter($small['warnings'], fn($x) => $x['code'] === 'heating_rod'))[0];
        self::assertGreaterThan(0, $w['kwh']); self::assertGreaterThan(0, $w['count']);
        self::assertNotContains('heat_pump_power_limit', $small['not_included']);
        $o = array_column($small['heating']['options'], null, 'key')['heat_pump'];
        self::assertEqualsWithDelta($w['kwh'], $o['rod_kwh'], 0.6);
        self::assertGreaterThan(self::carrier($free['stages']['invested'], 'strom')['qty'], self::carrier($small['stages']['invested'], 'strom')['qty'], 'Heizstab braucht mehr Strom');
    }

    // ── Punkt 1: „1 Grad weniger“ mit Wärmepumpe ────────────────────────

    /** Der reine Baustein mit getippten Zahlen: 2 kWh am Tag im Sommer, im Januar 310 kWh, davon 248 kWh Heizung. */
    public function testSummerSplitByHand(): void
    {
        $qty = [1 => 310.0, 2 => 250.0, 3 => 200.0, 4 => 120.0, 5 => 80.0, 6 => 60.0, 7 => 62.0, 8 => 62.0, 9 => 70.0, 10 => 120.0, 11 => 200.0, 12 => 290.0];
        $days = [1 => 31, 2 => 28, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31];
        $s = ScenarioStages::summerSplit($qty, $days, AnomalyService::SUMMER_REF_MONTHS);
        self::assertSame(2.0, $s['base_day']);
        self::assertSame([248.0, 194.0, 138.0, 60.0, 18.0, 0.0, 0.0, 0.0, 10.0, 58.0, 140.0, 228.0], array_values($s['heat']));
        // am Hausanschluss die untere Grenze: Grundlast im Winter bis zum 1,5-Fachen (3 kWh am Tag)
        self::assertSame(310.0 - 93.0, ScenarioStages::summerSplit($qty, $days, AnomalyService::SUMMER_REF_MONTHS, 1.5)['heat'][1]);
    }

    /**
     * Haus mit Wärmepumpe am eigenen Zähler (Prognose ohne Wettermodell): 1 Grad weniger spart die Heizung × (1 − HGT 14 ÷ HGT 15)
     * je Monat, mal Preis je kWh des Monats. Ohne Hebel bleibt alles, wie es war.
     */
    public function testOneDegreeLessWithHeatPumpByHand(): void
    {
        $this->load('eigenheim-modern');
        $rows = $this->rows('strom', self::HP);
        $hand = $this->byHand($rows);
        $eur = 0.0; foreach ($rows as $m => $r) $eur += $hand['saved'][$m] * $r['unit'];
        $r = $this->ask(['saving' => ['room_delta' => -1]]);
        self::assertEqualsWithDelta(-$eur, self::steps($r)['room'], 0.02);
        self::assertGreaterThan(150.0, array_sum($hand['saved']), 'im Beispiel rund 257 kWh');
        self::assertContains(['code' => 'heat_share_from_summer', 'carrier' => 'strom_heat_pump'], $r['warnings']);
        self::assertNotContains('room_temp_unavailable', array_column($r['warnings'], 'code'));
        // Herkunft und Spanne (Heizgrenze ± 1 Grad, Annahme: Arbeitszahl bleibt gleich)
        $v = self::values($r, 'room_effect_pct')[0];
        self::assertSame(['strom_heat_pump', 'degree_days', 'assumption', true], [$v['detail']['carrier'], $v['basis'], $v['origin'], $v['detail']['cop_unchanged']]);
        self::assertEqualsWithDelta(array_sum($hand['saved']), $v['detail']['saved_kwh'], 0.06);
        self::assertLessThan($v['value'], $v['low']); self::assertGreaterThan($v['value'], $v['high']);
        $hi = $this->byHand($rows, 14.0); $lo = $this->byHand($rows, 16.0);
        self::assertEqualsWithDelta([array_sum($lo['saved']), array_sum($hi['saved'])], [$v['detail']['saved_kwh_low'], $v['detail']['saved_kwh_high']], 0.06);
        // ohne Hebel: dieselben Zahlen wie vorher, auf den Cent
        $none = $this->ask([]);
        self::assertSame($none['stages']['today'], ['key' => 'today'] + $r['stages']['today']);
        self::assertSame(781.4, self::carrier($none['stages']['today'], 'strom_heat_pump')['eur_year']);
    }

    /**
     * Lead F3: ein Heizanteil für alle Hebel am Zähler der Wärmepumpe. Weniger Warmwasser senkt nur den Teil ohne Heizung, ein
     * kalter Winter hebt nur die Heizung.
     */
    public function testOneHeatShareForAllLeversOfTheHeatPump(): void
    {
        $this->load('eigenheim-modern');
        $rows = $this->rows('strom', self::HP);
        $hand = $this->byHand($rows);
        $water = 0.0; foreach ($rows as $m => $r) $water += 0.1 * ($r['qty'] - $hand['heat'][$m]) * $r['unit'];
        self::assertEqualsWithDelta(-$water, self::steps($this->ask(['saving' => ['hot_water_pct' => 10]]))['hot_water'], 0.02);
        $cold = $this->ask(['weather' => ['kind' => 'cold']]);
        $pct = $cold['weather']['heat_pct'];
        self::assertGreaterThan(5.0, $pct);
        $more = 0.0; foreach ($rows as $m => $r) $more += $hand['heat'][$m] * $pct / 100 * $r['unit'];
        self::assertEqualsWithDelta(781.4 + $more, self::carrier($cold['stages']['today'], 'strom_heat_pump')['eur_year'], 0.02);
    }

    /**
     * Gegenprobe am Gas-Haus: Dort rechnet „1 Grad weniger“ weiter mit dem Heizmodell. Der Gradtagweg auf denselben Zeilen liegt
     * nahe daran (gemessen −6,4 %, 1.598 gegen 1.708 kWh); er darf höchstens 10 % abweichen.
     */
    public function testDegreeDaysAgainstTheHeatModelAtTheGasHouse(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['heat' => ['surface' => 'old'], 'saving' => ['room_delta' => -1]]);
        $v = array_column(array_map(fn($x) => $x + ['c' => $x['detail']['carrier']], self::values($r, 'room_effect_pct')), null, 'c')['gas'];
        // v3.15.0 (skw, L-SK4) — im Heizmodell mit Spanne (Heizgrenze ± 1 Grad), die Mitte wie bisher (ScenarioStagesTodayTest)
        self::assertSame('heat_model', $v['basis']);
        self::assertLessThan($v['value'], $v['low']); self::assertGreaterThan($v['value'], $v['high']);
        $dd = array_sum($this->byHand($this->rows('gas', 'm_gas_haus'))['saved']);
        $model = $v['detail']['saved_kwh'];
        self::assertEqualsWithDelta(-0.064, $dd / $model - 1, 0.02, 'Gradtagweg gegen Heizmodell');
        // das Heizmodell rechnet wie bisher: dieselbe Ersparnis wie die Werkstatt je Zähler
        $w = $this->svc->compute(['utility' => 'gas', 'meter_id' => 'm_gas_haus', 'room_temp_delta' => -1], self::TODAY)['totals'];
        self::assertEqualsWithDelta(-$w['delta']['qty'], $model, 0.6);
    }

    /** Ohne gemessenen Sommer ist die Grundlast geraten: Der Hebel bleibt an diesem Zähler aus und sagt warum (Lektion 127). */
    public function testWithoutAMeasuredSummerTheLeverStaysOff(): void
    {
        $this->load('eigenheim-modern');
        $all = $this->store->read('strom/readings.json', []);
        $this->store->write('strom/readings.json', array_values(array_filter($all, fn($x) => $x['meter_id'] !== self::HP || !in_array((int)substr((string)$x['date'], 5, 2), [5, 6, 7, 8, 9], true))));
        $this->services();
        $r = $this->ask(['saving' => ['room_delta' => -1]]);
        self::assertContains(['code' => 'summer_base_missing', 'carrier' => 'strom_heat_pump'], $r['warnings']);
        self::assertContains('room_temp_unavailable', array_column($r['warnings'], 'code'));
        self::assertArrayNotHasKey('room', self::steps($r));
    }

    /**
     * Lead F1 B: Heizung mit Strom ohne eigenen Zähler. Der Hausanschluss bekommt den Hebel mit Hinweis; die Spanne reicht nach
     * unten bis zur Grundlast × 1,5 im Winter (Licht zählt mit, eher zu hoch).
     * v3.15.0 (co2w) — „heizt mit Strom“ nach der einen Regel (B-49): Die Mieterin misst ihre Heizwärme; für eine Wohnung, die
     * wirklich mit eigenem Strom heizt, ist die Heizwärme hier nicht genutzt (bis co2w genügte die Angabe allein, s. unten).
     */
    public function testHouseholdMeterWhenTheHouseHeatsWithPower(): void
    {
        $this->load('mieterin');
        self::assertArrayNotHasKey('room', self::steps($this->ask(['saving' => ['room_delta' => -1]])), 'ohne die Angabe kein Hebel');
        $this->settings->set(['waerme_energietraeger' => 'strom', 'active_utilities' => array_values(array_diff((array)$this->settings->get('active_utilities'), ['waerme']))]);
        $this->services();
        $r = $this->ask(['saving' => ['room_delta' => -1]]);
        $w = [];
        $rows = $this->hh->powerData($this->hh->powerMeter(null, $w), null, self::TODAY, $w)['m'];
        $hand = $this->byHand($rows);
        $eur = 0.0; foreach ($rows as $m => $x) $eur += $hand['saved'][$m] * $x['unit'];
        self::assertEqualsWithDelta(-$eur, self::steps($r)['room'], 0.02);
        self::assertContains(['code' => 'heat_share_from_summer_household', 'carrier' => 'strom'], $r['warnings']);
        $v = self::values($r, 'room_effect_pct')[0];
        self::assertSame(['degree_days_household', 'lighting_in_winter'], [$v['basis'], $v['hint']]);
        // untere Grenze von Hand: Grundlast × 1,5 und Heizgrenze 16 °C
        $base = 0.0; foreach ([6, 7, 8] as $m) $base += $rows[$m]['qty'] / $rows[$m]['days'] / 3;
        $n0 = $this->normals(16.0); $n1 = $this->normals(15.0); $low = 0.0;
        foreach ($rows as $m => $x) if ($n0[$m] > 0) $low += max(0.0, $x['qty'] - 1.5 * $base * $x['days']) * (1 - $n1[$m] / $n0[$m]);
        self::assertEqualsWithDelta($low, $v['detail']['saved_kwh_low'], 0.06);
        self::assertLessThan(array_sum($this->byHand($rows, 16.0)['saved']) - 1.0, $v['detail']['saved_kwh_low'], 'breiter nach unten als die Heizgrenze allein');
    }

    /**
     * v3.15.0 (zr, L-ZR1) — powerData() rechnet am Tag, den es bekommt (Lektion 103): ohne äußeres atDate() genau wie mit,
     * und zwei Tage geben zwei verschiedene Jahre der Prognose. Bis zr las die Prognose darin die echte Uhr; der Test oben
     * (Handrechnung aus diesen Zeilen) wurde ab dem 01.02.2027 rot, während die Werkstatt selbst richtig rechnete.
     */
    public function testPowerDataCountsOnTheDayItIsGiven(): void
    {
        $this->load('mieterin');
        $w = [];
        $meter = $this->hh->powerMeter(null, $w);
        self::assertNotNull($meter);
        $out = [];
        foreach ([self::TODAY, '2026-03-10'] as $day) {
            $bare = $this->hh->powerData($meter, null, $day, $w);
            self::assertTrue($bare['known'], "$day: zwölf Monate Prognose");
            self::assertSame($this->consumption->atDate($day, fn() => $this->hh->powerData($meter, null, $day, $w)), $bare, "$day: wie in atDate()");
            $out[$day] = array_column($bare['m'], 'ym');
        }
        self::assertNotSame($out[self::TODAY], $out['2026-03-10'], 'zwei Tage, zwei Jahre der Prognose');
    }

    /**
     * v3.15.0 (zr, L-ZR1) — dasselbe für die vorhandene PV: pvYear() (ScenarioPv::householdYear) und die Werkstatt je Zähler
     * (ScenarioPv::compute) holen die PV-Übersicht am Tag der Rechnung (PvSummaryService::compute($today), additiv). Bis zr las
     * die Übersicht dort die echte Uhr; ohne äußeres atDate() lag das Grundjahr am Schaufenster ein Jahr später.
     */
    public function testPvYearAndThePvLeverCountOnTheDayTheyAreGiven(): void
    {
        $this->load('showcase');
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $lever = new \Energietracker\Services\ScenarioPv($pv, new IntervalService($this->store, $this->settings), $this->meters, $this->settings, $this->consumption);
        $gen = $this->meters->list('pv_erzeugung')[0];
        $s = ScenarioService::normalize(['utility' => 'pv_erzeugung', 'meter_id' => (string)$gen['id']]);
        $years = [];
        foreach (['2026-06-10', '2025-11-15'] as $day) {
            $w = [];
            $bare = $this->hh->pvYear($day, $w);
            $w2 = [];
            $wrapped = $this->consumption->atDate($day, function () use ($day, &$w2): ?array { return $this->hh->pvYear($day, $w2); });
            self::assertNotNull($bare, "$day: ein Grundjahr");
            self::assertSame([$wrapped, $w2], [$bare, $w], "$day: pvYear wie in atDate()");
            $years[$day] = array_column($bare['months'], 'ym');
            self::assertSame($this->consumption->atDate($day, fn() => $pv->compute()), $pv->compute($day), "$day: Übersicht am Tag");
            // als JSON: die Antwort trägt leere Objekte (stdClass), assertSame prüft bei Objekten die Identität
            self::assertSame(json_encode($this->consumption->atDate($day, fn() => $lever->compute($s, 'pv_erzeugung', $gen, $day))),
                json_encode($lever->compute($s, 'pv_erzeugung', $gen, $day)), "$day: Werkstatt je Zähler wie in atDate()");
        }
        self::assertNotSame($years['2026-06-10'], $years['2025-11-15'], 'zwei Tage, zwei Grundjahre');
    }

    /**
     * v3.15.0 (co2w, L-W4c) — eine Regel „heizt mit eigenem Strom“ (UtilityWeather::heatsWithOwnPower, B-49): Ein erfundener
     * Mieterhaushalt mit zentraler Wärmepumpe im Haus und Heizwärmezähler (Rolle Verbrauch) heizt nicht mit dem Strom seiner
     * Wohnung. Der Gradtagweg gibt dem Hausanschluss keinen Heizanteil, wie § 14a (WorkshopPara14a::estimate). Bis 3.15 (K1-2) las
     * die Werkstatt nur `waerme_energietraeger` und rechnete „1 Grad weniger“ am Licht der Wohnung.
     */
    public function testATenantWithAHeatMeterDoesNotHeatWithTheFlatsPower(): void
    {
        // die Mieterin der Beispieldaten: Heizwärme laut Verbrauchsinformation (Zähler ohne Rolle = Verbrauch, Heizwärme genutzt)
        $this->load('mieterin');
        self::assertContains('waerme', (array)$this->settings->get('active_utilities'));
        self::assertSame('consumption', \Energietracker\Config\Utilities::roleOf('waerme', $this->meters->list('waerme')[0]));
        // erfunden: die Wärme kommt aus einer zentralen Wärmepumpe des Hauses, die Angabe sagt „Strom“
        $this->settings->set(['waerme_energietraeger' => 'strom']);
        $this->services();
        $r = $this->ask(['saving' => ['room_delta' => -1]]);
        self::assertTrue($r['valid']);
        self::assertArrayNotHasKey('room', self::steps($r), 'kein Heizanteil am Hausanschluss');
        self::assertNotContains('heat_share_from_summer_household', array_column($r['warnings'], 'code'));
        self::assertSame([], self::values($r, 'room_effect_pct'));
        // Gegenprobe derselben Regel: misst der Zähler die Wärmemenge der eigenen Wärmepumpe, heizt die Wohnung mit Strom
        $m = $this->store->read('waerme/meters.json', []);
        $m[0]['role'] = 'heat_pump_output';
        $this->store->write('waerme/meters.json', $m);
        $this->services();
        $r = $this->ask(['saving' => ['room_delta' => -1]]);
        self::assertArrayHasKey('room', self::steps($r), 'Wärmemenge der eigenen Wärmepumpe spricht nicht dagegen');
        self::assertContains(['code' => 'heat_share_from_summer_household', 'carrier' => 'strom'], $r['warnings']);
    }
}
