<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\Co2CostService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioMoney;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\ScenarioUncertainty;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Tests\Support\StagesInvariants;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (co2w, E90) — Die Werkstatt rechnet mit dem CO₂-Szenario der Prognose (`co2_price_scenario_eur_t` / `_from`, leer = aus).
 * Lead F1 bis F6 A: Die Stufenkarten bleiben zu heutigen Preisen; der Aufschlag zählt in jedem Jahr des Zeitraums ab dem
 * Szenariojahr (je Monat nach dem Kalendermonat der Prognose), ohne Preisentwicklung, in „bezahlt nach“, im Plus, in der Suche und
 * in „Wie sicher ist das?“. Jede Zahl auf einem zweiten Weg: der Aufschlag je kWh gegen die Prognose, die Beträge je Jahr von Hand
 * aus den Monatsmengen der Antwort. Kosten der Anschaffung erfunden (wie ScenarioStagesTest).
 */
#[CoversClass(ScenarioStages::class)]
#[CoversClass(ScenarioMoney::class)]
final class ScenarioStagesCo2Test extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    /** Gas-Haus, Wärmepumpe mit größeren Heizkörpern, Kessel ohnehin fällig, Zuschuss (erfunden wie ScenarioStagesTest). */
    private const GAS_HP = ['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'heat_pump', 'surface_new' => 'large'], 'costs' => ScenarioStagesTest::COSTS + ['subsidy_eur' => 9000],
        'boiler_due' => true];
    /** BEHG-Faktor Erdgas (De\DeData::CO2_BEHG_FACTORS) und Umsatzsteuer, von Hand. */
    private const GAS_FACTOR = 0.18139;

    private ScenarioStages $st;
    private ForecastService $forecast;

    private function load(string $persona): void
    {
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents(__DIR__ . "/../../../demo-data/personas/$persona.json"), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->services();
    }

    private function services(): void
    {
        $intervals = new IntervalService($this->store, $this->settings);
        $this->forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($this->forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $svc = new ScenarioService($this->forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $hh = new ScenarioHousehold($svc, $this->forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $this->st = new ScenarioStages($hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals);
    }

    /** @return array<string,mixed> */
    private function ask(array $in, string $day = self::TODAY): array
    {
        $r = $this->st->compute($in, $day);
        if ($r['valid']) StagesInvariants::check($r, (string)json_encode(array_keys($in)));
        return $r;
    }

    private function scenario(?float $eur, int $from = 2028): void
    {
        $this->settings->set(['co2_price_scenario_eur_t' => $eur, 'co2_price_scenario_from' => $from]);
        $this->services();
    }

    /** @return array<string,array<string,mixed>> */
    private static function values(array $r): array
    {
        return array_column($r['values'], null, 'key');
    }

    /** Aufschlag je kWh Gas von Hand: (Szenario − Preis des Jahres) × Faktor ÷ 10 × 1,19 (ct, mit Umsatzsteuer). */
    private static function gasCt(float $scenario, float $price): float
    {
        return ($scenario - $price) * self::GAS_FACTOR / 10 * 1.19;
    }

    /** Monatsmengen Gas einer Stufe (Kalendermonat → kWh) und die Kalendermonate des Normaljahrs (`ym` der Prognose). @return array{0:array<int,float>,1:array<int,string>} */
    private function gasMonths(array $r, string $stage): array
    {
        $q = [];
        foreach ($r['stages'][$stage]['months'] as $m) $q[(int)$m['m']] = (float)($m['by_carrier']['gas']['qty'] ?? 0.0);
        $w = [];
        $fc = $this->forecast->forMeter('gas', $this->meters->target('gas', 'm_gas_haus'), ['forecast_months' => 12]);
        $ym = [];
        foreach (array_slice($fc['forecast'], 0, 12) as $row) $ym[(int)$row['month']] = (string)$row['ym'];
        return [$q, $ym];
    }

    // ── ohne Eintrag ─────────────────────────────────────────────────────

    /** Ohne Preis ändert sich kein Betrag; die Werte nennen, womit die App weiterrechnet (Lead F5 A, F6 A). */
    public function testWithoutAPriceNothingChanges(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(self::GAS_HP);
        self::assertArrayNotHasKey('co2_scenario', $r);
        self::assertArrayNotHasKey('co2', $r['money']);
        foreach ($r['money']['years'] as $y) self::assertArrayNotHasKey('co2_reference_eur', $y);
        self::assertNotContains('co2', array_column($r['steps'], 'key'));
        $v = self::values($r);
        // offen (wahlfrei): ab dem ersten Jahr ohne veröffentlichten Preis der letzte bekannte (2027: 65 €, Länderkern)
        self::assertSame(['open', null, null, 'EUR/t'], [$v['co2_scenario_eur_t']['origin'], $v['co2_scenario_eur_t']['value'], $v['co2_scenario_eur_t']['used'], $v['co2_scenario_eur_t']['unit']]);
        self::assertSame(['assumed_from' => 2028, 'assumed_eur_t' => 65.0], $v['co2_scenario_eur_t']['detail']);
        self::assertSame(['default', 2028, null, 'year'], [$v['co2_scenario_from']['origin'], $v['co2_scenario_from']['value'], $v['co2_scenario_from']['used'], $v['co2_scenario_from']['unit']]);
        // die geprüfte Anfrage ergibt dieselbe Antwort (Echo mit den beiden leeren Feldern)
        self::assertSame([null, null], [$r['inputs']['money']['co2_scenario_eur_t'], $r['inputs']['money']['co2_scenario_from']]);
        self::assertSame(json_encode($r), json_encode($this->ask(json_decode((string)json_encode($r['inputs'], JSON_PRESERVE_ZERO_FRACTION), true))));
    }

    /** Ein Land ohne CO₂-Preis kennt die Werte nicht, und ein Preis in den Einstellungen ändert dort nichts. */
    public function testACountryWithoutACo2PriceIgnoresIt(): void
    {
        $this->load('eigenheim-klassisch');
        $this->settings->set(['country' => 'AT']);
        $base = $this->ask(self::GAS_HP);
        $this->scenario(150.0);
        $this->settings->set(['country' => 'AT']);
        $r = $this->ask(self::GAS_HP);
        self::assertArrayNotHasKey('co2_scenario_eur_t', self::values($r));
        self::assertSame([], $r['co2_scenario']['ct_per_kwh']);
        self::assertSame($base['money'], $r['money']);
    }

    /**
     * Ein Haus ohne Gas und Heizöl (Wärmepumpe, Eigenheim modern): Das Szenario steht als Wert da, ändert aber nichts; kein
     * `money.co2`, keine Zeilen, und „Wie sicher ist das?“ nennt den Preis nicht (der bisherige Satz bleibt).
     */
    public function testAHouseWithoutGasOrOilIsNotChanged(): void
    {
        $this->load('eigenheim-modern');
        $in = ['invest' => ['battery_kwh' => 5], 'costs' => ScenarioStagesTest::COSTS];
        $base = $this->ask($in);
        $this->scenario(150.0);
        $r = $this->ask($in);
        self::assertSame([], $r['co2_scenario']['ct_per_kwh']);
        self::assertNotNull($r['money']);
        self::assertArrayNotHasKey('co2', $r['money']);
        self::assertNotContains('co2', array_column($r['steps'], 'key'));
        self::assertSame($base['money'], $r['money']);
        self::assertSame('settings', self::values($r)['co2_scenario_eur_t']['origin']);
        $u = (new ScenarioUncertainty($this->st, $this->settings, $this->consumption))->compute($in, self::TODAY);
        self::assertTrue($u['valid']);
        self::assertArrayNotHasKey('co2_scenario', $u);
    }

    // ── dieselbe Funktion wie die Prognose ───────────────────────────────

    /**
     * Werkstatt und Prognose liefern für dasselbe Jahr denselben Mehrpreis je kWh (Co2CostService::scenarioDeltaCtPerKwh), auch mit
     * einem eigenen Jahreswert (2029: 100 €/t), und dieselbe Zahl wie von Hand.
     */
    public function testTheSameSurchargePerKwhAsTheForecast(): void
    {
        $this->load('eigenheim-klassisch');
        $this->settings->set(['co2_price_eur_t_years' => [2029 => 100]]);
        $gas = $this->meters->target('gas', 'm_gas_haus');
        foreach ([2027 => 65.0, 2028 => 65.0, 2029 => 100.0, 2030 => 100.0] as $year => $price) {
            $this->scenario(150.0, $year);
            $this->settings->set(['co2_price_eur_t_years' => [2029 => 100]]);
            $fc = $this->consumption->atDate(self::TODAY, fn() => $this->forecast->forMeter('gas', $gas, ['forecast_months' => 60]));
            $r = $this->ask(self::GAS_HP);
            // v3.15.1 (#150) — die Prognose nennt fünf Stellen, die Werkstatt weiter drei (so steht der Aufschlag im Bericht)
            self::assertSame(round($fc['co2_scenario']['delta_ct_per_kwh'], 3), $r['co2_scenario']['ct_per_kwh']['gas'], "$year");
            self::assertEqualsWithDelta(self::gasCt(150.0, $price), $r['co2_scenario']['ct_per_kwh']['gas'], 0.0005, "$year von Hand");
            self::assertSame(['settings', 'settings'], [$r['co2_scenario']['origin'], $r['co2_scenario']['from_origin']]);
            // die Zeilen des Rechenwegs: je Kalenderjahr der Aufschlag dieses Jahres
            $way = array_column($r['steps'], null, 'key')['co2']['values']['lines'];
            foreach ($way as $l) foreach ($l['parts'] as $p) {
                self::assertSame(round(Co2CostService::scenarioDeltaCtPerKwh($this->settings, 'gas', 150.0, $p['cal_year']), 3), $p['ct'], "{$p['cal_year']}");
            }
        }
    }

    // ── Handrechnung am Gas-Haus ─────────────────────────────────────────

    /**
     * Handrechnung (Auftrag, Beleg): Gas-Haus, Wärmepumpe statt Gas, 150 €/t ab 2028. Je Jahr des Zeitraums zählen die Monate,
     * deren Kalendermonat (Normaljahr ab der Prognose, p − 1 Jahre später) im Jahr 2028 oder später liegt: Menge × Aufschlag. Die
     * Stufenkarten bleiben gleich; Vergleich und Plus wachsen um genau diese Beträge; „bezahlt nach“ kommt nicht später.
     */
    public function testHandCalculationGasHouseWithHeatPump(): void
    {
        $this->load('eigenheim-klassisch');
        $before = $this->ask(self::GAS_HP);
        $this->scenario(150.0);
        $r = $this->ask(self::GAS_HP);
        // Stufenkarten zu heutigen Preisen (Lead F1 A)
        self::assertSame($before['stages'], $r['stages']);
        self::assertSame($before['stairs'], $r['stairs']);
        $ct = self::gasCt(150.0, 65.0);
        [$q, $ym] = $this->gasMonths($r, 'reference');
        $m = $r['money']; $m0 = $before['money'];
        $plus = 0.0;
        foreach ($m['years'] as $i => $y) {
            if ($y['year'] === 0) { self::assertSame([0.0, 0.0], [$y['co2_reference_eur'], $y['co2_with_eur']]); continue; }
            $hand = 0.0;
            foreach ($q as $mo => $kwh) if ((int)substr($ym[$mo], 0, 4) + $y['year'] - 1 >= 2028) $hand += $kwh * $ct / 100;
            self::assertEqualsWithDelta($hand, $y['co2_reference_eur'], 0.06, "Jahr {$y['year']}");
            self::assertSame(0.0, $y['co2_with_eur'], 'die Wärmepumpe verbrennt kein Gas');
            self::assertEqualsWithDelta($m0['years'][$i]['reference_eur'] + $y['co2_reference_eur'], $y['reference_eur'], 0.011, "Vergleich Jahr {$y['year']}");
            self::assertSame($m0['years'][$i]['with_eur'], $y['with_eur']);
            $plus += $y['co2_reference_eur'] - $y['co2_with_eur'];
        }
        // die Jahre sind auf den Cent gerundet: höchstens 0,5 Cent je Jahr Abstand
        self::assertEqualsWithDelta($m0['plus_eur'] + $plus, $m['plus_eur'], 0.005 * count($m['years']) + 0.01, 'Plus wächst um den Aufschlag');
        // ein volles Jahr ab 2028 („davon CO₂-Preis … im Jahr“)
        self::assertEqualsWithDelta(array_sum($q) * $ct / 100, $m['co2']['reference_eur_year'], 0.06);
        self::assertSame(['eur_t' => 150.0, 'from' => 2028], array_intersect_key($m['co2'], ['eur_t' => 0, 'from' => 0]));
        self::assertSame(0.0, $m['co2']['with_eur_year']);
        self::assertNotNull($m['paid_month']);
        self::assertLessThanOrEqual($m0['paid_month'] ?? PHP_INT_MAX, $m['paid_month'], 'mit CO₂-Preis nicht später bezahlt');
        // Ersparnis des Normaljahrs bleibt (Stufenkarten); der Rechenweg hat eine Zeile je Jahr ab dem ersten mit Aufschlag
        self::assertSame($m0['saving_eur_year'], $m['saving_eur_year']);
        $way = array_column($r['steps'], null, 'key')['co2'];
        $years = array_column($way['values']['lines'], 'year');
        $first = min(array_column(array_filter($m['years'], fn($y) => $y['co2_reference_eur'] > 0.005), 'year'));
        self::assertSame(range($first, $m['horizon_years']), $years);
        $byYear = array_column($m['years'], null, 'year');
        foreach ($way['values']['lines'] as $l) {
            self::assertSame([$byYear[$l['year']]['co2_reference_eur'], $byYear[$l['year']]['co2_with_eur']], [$l['reference_eur'], $l['with_eur']]);
            $sum = 0.0; foreach ($l['parts'] as $p) $sum += $p['kwh_ref'] * $p['ct'] / 100;
            self::assertEqualsWithDelta($l['reference_eur'], $sum, 0.05, "Zeile Jahr {$l['year']} geht auf");
        }
        // der Schritt steht vor „bezahlt“ (das ihn enthält)
        $keys = array_column(array_filter($r['steps'], fn($s) => $s['for'] === 'money'), 'key');
        self::assertSame(array_search('co2', $keys, true) + 1, array_search('paid', $keys, true));
    }

    /** Der Aufschlag wächst nicht mit der Preisentwicklung der Brennstoffe (Lead F3 A): fester Preis je Tonne. */
    public function testTheSurchargeDoesNotGrowWithTheFuelPrice(): void
    {
        $this->load('eigenheim-klassisch');
        $in = self::GAS_HP + ['money' => ['fuel_pct_year' => 3]];
        $before = $this->ask($in);
        $this->scenario(150.0);
        $r = $this->ask($in);
        $last = end($r['money']['years']);
        self::assertEqualsWithDelta($r['money']['co2']['reference_eur_year'], $last['co2_reference_eur'], 0.011, 'im letzten Jahr derselbe Betrag wie ab 2028');
        self::assertEqualsWithDelta(end($before['money']['years'])['reference_eur'] + $last['co2_reference_eur'], $last['reference_eur'], 0.011);
    }

    /** Jahr 1 des Zeitraums: Szenario vor dem Normaljahr (alle Monate), mitten im Zeitraum, nach dem Zeitraum (nichts im Plus). */
    public function testTheYearOfTheScenarioAgainstThePeriod(): void
    {
        $this->load('eigenheim-klassisch');
        $base = $this->ask(self::GAS_HP)['money'];
        $this->scenario(150.0, 2021);
        $r = $this->ask(self::GAS_HP);
        [$q, $ym] = $this->gasMonths($r, 'reference');
        $hand = 0.0;
        foreach ($q as $mo => $kwh) $hand += $kwh * Co2CostService::scenarioDeltaCtPerKwh($this->settings, 'gas', 150.0, (int)substr($ym[$mo], 0, 4)) / 100;
        self::assertEqualsWithDelta($hand, $r['money']['years'][1]['co2_reference_eur'], 0.06, 'Jahr 1 voll, je Monat mit dem Preis seines Jahres');
        // nach dem Zeitraum (20 Jahre) und nach der Suche (30 Jahre): kein Betrag ändert sich
        $this->scenario(150.0, 2070);
        $r = $this->ask(self::GAS_HP)['money'];
        foreach (['plus_eur', 'paid_month', 'npv_eur', 'never', 'beyond_horizon'] as $k) self::assertSame($base[$k], $r[$k], $k);
        self::assertGreaterThan(0.0, $r['co2']['reference_eur_year'], 'das volle Jahr ab 2070 ist genannt');
        foreach ($r['years'] as $y) self::assertSame(0.0, $y['co2_reference_eur'], "Jahr {$y['year']}");
    }

    /**
     * ScenarioMoney rein: Die Gruppe der Menge kostet je Jahr den Fahrplan, ohne Preisentwicklung; ohne Fahrplan zählt sie nicht.
     * „Nie“ schaut auf das letzte gerechnete Jahr mit Aufschlag: Spart es erst ab Jahr 2 (CO₂), ist es nicht „nie“, sondern nach
     * dem Zeitraum.
     */
    public function testTheMoneyBlockCountsTheGroupOnlyWithItsSchedule(): void
    {
        $f = ['mode' => 'own', 'own_eur' => null, 'loan_interest_pct' => null, 'loan_years' => null, 'growth' => ['fuel' => 5.0], 'maintenance_eur_year' => 0.0,
              'replacements' => [], 'discount_pct' => null, 'years' => 20];
        $ref = ['fuel' => 1000.0, ScenarioMoney::CO2_GROUP => 10000.0]; $with = ['fuel' => 1000.0, ScenarioMoney::CO2_GROUP => 0.0];
        self::assertSame(1000.0, ScenarioMoney::inYear($ref, [], 1), 'ohne Fahrplan zählt die Menge nicht');
        self::assertEqualsWithDelta(1000.0 * 1.05 ** 2 + 10000.0 * 0.02, ScenarioMoney::inYear($ref, ['fuel' => 5.0], 3, [3 => 0.02]), 1e-9, 'Aufschlag ohne Preisentwicklung');
        // ohne Fahrplan: dieselben Zahlen wie vorher (und ohne die Felder co2_* in years)
        $plain = ScenarioMoney::over(['fuel' => 1000.0], ['fuel' => 1000.0], 1.0e6, $f);
        self::assertTrue($plain['never']);
        self::assertArrayNotHasKey('co2_reference_eur', $plain['years'][1]);
        $co2 = ScenarioMoney::over($ref, $with, 1.0e6, $f + ['co2' => ['ref' => array_fill(2, 29, 0.0183476), 'with' => []]]);
        self::assertNull($co2['paid_month'], 'eine Million kommt in 30 Jahren nicht herein');
        self::assertFalse($co2['never'], 'ab Jahr 2 spart es den Aufschlag: nicht „nie“');
        self::assertTrue($co2['beyond_horizon']);
        self::assertSame([0.0, 0.0], [$co2['years'][1]['co2_reference_eur'], $co2['years'][1]['co2_with_eur']]);
        self::assertEqualsWithDelta(183.476, $co2['years'][2]['co2_reference_eur'], 1e-9);
        self::assertEqualsWithDelta($co2['years'][2]['co2_reference_eur'] + 1000.0 * 1.05, $co2['years'][2]['reference_eur'], 1e-9);
    }

    // ── eigener Wert, Suche, Sicherheit ──────────────────────────────────

    /** Ein eigener Wert gilt nur für diese Rechnung, markiert; die Werkstatt schreibt nichts (Lead F4 A: kein eigenes „aus“). */
    public function testAnEnteredValueCountsOnlyHereAndWritesNothing(): void
    {
        $this->load('eigenheim-klassisch');
        $this->scenario(150.0);
        $settings = $this->store->read('settings.json', []);
        $r = $this->ask(self::GAS_HP + ['money' => ['co2_scenario_eur_t' => 200, 'co2_scenario_from' => 2030]]);
        self::assertSame($settings, $this->store->read('settings.json', []));
        self::assertSame(['eur_t' => 200.0, 'from' => 2030, 'origin' => 'entered', 'from_origin' => 'entered'], array_diff_key($r['co2_scenario'], ['ct_per_kwh' => 0]));
        $v = self::values($r);
        self::assertSame(['entered', 150.0, 200.0, 'settings'], [$v['co2_scenario_eur_t']['origin'], $v['co2_scenario_eur_t']['value'], $v['co2_scenario_eur_t']['used'], $v['co2_scenario_eur_t']['suggested_from']]);
        self::assertSame(['entered', 2028, 2030], [$v['co2_scenario_from']['origin'], $v['co2_scenario_from']['value'], $v['co2_scenario_from']['used']]);
        // aus den Einstellungen: Herkunft settings, das gespeicherte Jahr ebenso
        $r = $this->ask(self::GAS_HP);
        $v = self::values($r);
        self::assertSame(['settings', 150.0], [$v['co2_scenario_eur_t']['origin'], $v['co2_scenario_eur_t']['used']]);
        self::assertSame(['settings', 2028], [$v['co2_scenario_from']['origin'], $v['co2_scenario_from']['used']]);
        // 0 €/t ist ein Wert (Minderkosten), kein „aus“
        $r = $this->ask(self::GAS_HP + ['money' => ['co2_scenario_eur_t' => 0]]);
        self::assertLessThan(0.0, $r['money']['co2']['reference_eur_year']);
        foreach ([['co2_scenario_eur_t' => 1001], ['co2_scenario_eur_t' => -1], ['co2_scenario_from' => 2020], ['co2_scenario_from' => 2028.5], ['co2_scenario_eur_t' => 'viel']] as $bad) {
            try { $this->st->compute(self::GAS_HP + ['money' => $bad], self::TODAY); self::fail((string)json_encode($bad)); }
            catch (\Energietracker\Support\LocalizedException $e) { self::assertSame(['errors.forecast.paramInvalid', 'money.' . array_key_first($bad)], [$e->key, $e->params['param']]); }
        }
    }

    /**
     * Die Suche rechnet mit dem Aufschlag: Je Vorschlag wächst das Plus um die Summe seiner Jahre (Vergleich − mit), ein Hybrid
     * behält Gas und damit einen Teil des Aufschlags.
     */
    public function testTheSearchCountsTheSurcharge(): void
    {
        $this->load('eigenheim-klassisch');
        $in = ['heat' => ['surface' => 'old'], 'costs' => ScenarioStagesTest::COSTS + ['subsidy_eur' => 9000], 'boiler_due' => true,
               'search' => ['budget_eur' => 40000, 'allow' => ['heat_pump' => true, 'hybrid' => true]]];
        $before = $this->ask($in)['search'];
        $this->scenario(150.0);
        $r = $this->ask($in);
        $s = $r['search'];
        self::assertSame($before['evaluated'], $s['evaluated']);
        self::assertNotSame([], $s['proposals'], 'mit Zuschuss und fälligem Kessel trägt sich etwas (sonst prüfte die Schleife nichts)');
        foreach ($s['proposals'] as $p) {
            self::assertArrayHasKey('co2_scenario_eur_year', $p);
            // dieselbe Wahl als schnelle Anfrage: dieselben Zahlen (eine Rechnung)
            $one = $this->ask(['invest' => array_filter(['heating' => $p['choice']['heating'], 'hybrid_mode' => $p['choice']['hybrid_mode'], 'surface_new' => $p['choice']['surface_new']])]
                + array_diff_key($in, ['search' => 0]));
            self::assertSame([$one['money']['plus_eur'], $one['money']['paid_month'], $one['money']['co2']['with_eur_year']], [$p['plus_eur'], $p['paid_month'], $p['co2_scenario_eur_year']]);
            if ($p['choice']['heating'] === 'hybrid') self::assertGreaterThan(0.0, $p['co2_scenario_eur_year'], 'der Hybrid verbrennt noch Gas');
            if ($p['choice']['heating'] === 'heat_pump') self::assertSame(0.0, $p['co2_scenario_eur_year']);
        }
        // jede Kombination: Plus mit Szenario ≥ ohne (Gas wird nur weniger)
        foreach ($s['points'] as $i => $pt) self::assertGreaterThanOrEqual($before['points'][$i][2] - 0.01, $pt[2]);
    }

    /**
     * „Wie sicher ist das?“ (K4): Streuung 0 ist die Seite mit Szenario auf den Cent; der Aufschlag folgt an den Stützstellen dem
     * Winter (Gruppe der Menge, nicht fest in Euro); die Antwort nennt Preis und Jahr.
     */
    public function testUncertaintyTakesTheFixedPath(): void
    {
        $this->load('eigenheim-klassisch');
        $this->scenario(150.0);
        $un = new ScenarioUncertainty($this->st, $this->settings, $this->consumption);
        $zero = ['fuel_growth' => 0, 'jaz' => 0, 'pv_yield' => 0, 'power_growth' => 0, 'maintenance' => 0, 'interest' => 0, 'heat' => 0];
        $u = $un->compute(self::GAS_HP + ['uncertainty' => ['sd' => $zero]], self::TODAY);
        $page = $this->ask(self::GAS_HP);
        self::assertSame(['eur_t' => 150.0, 'from' => 2028], $u['co2_scenario']);
        self::assertSame($page['money']['plus_eur'], $u['variants'][0]['saving_eur']['p50']);
        self::assertSame(array_column($page['money']['years'], 'sum_eur'), array_column($u['variants'][0]['fan'], 'p50'));
        // Stützstelle kalter Winter: mehr Gas, also mehr Aufschlag, derselbe Fahrplan je kWh
        $cold = $page['weather']['options']['cold_pct'];
        $n = $this->st->uncertaintyNodes(self::GAS_HP, [self::GAS_HP['invest']], [[], ['winter_pct' => $cold]], self::TODAY)['nodes'];
        self::assertGreaterThan($n[0][0]['over'][0][ScenarioMoney::CO2_GROUP], $n[1][0]['over'][0][ScenarioMoney::CO2_GROUP]);
        // in vollen Jahren hängt der Aufschlag je kWh nicht vom Winter ab; im ersten Jahr mit Szenario (Januar bis Juni) wiegen die
        // Wintermonate im kalten Winter mehr (der Anteil folgt der Menge je Monat)
        $a = $n[0][0]['over'][3]['co2']['ref']; $b = $n[1][0]['over'][3]['co2']['ref'];
        self::assertSame(array_keys($a), array_keys($b));
        foreach ($a as $y => $x) if ($y > array_key_first($a)) self::assertEqualsWithDelta($x, $b[$y], 1e-12, "Jahr $y");
        self::assertGreaterThan($a[array_key_first($a)], $b[array_key_first($b)], 'kalter Winter: mehr Gas im Januar bis Juni');
        // die Menge der Stützstelle ist das Gas des Vergleichs im kalten Winter der Seite (die Güte der Wärmepumpe bleibt an der
        // Stützstelle am Normaljahr geeicht, darum nur der Vergleich)
        $coldPage = $this->ask(['weather' => ['kind' => 'cold']] + self::GAS_HP);
        [$qCold] = $this->gasMonths($coldPage, 'reference');
        self::assertEqualsWithDelta(array_sum($qCold), $n[1][0]['over'][0][ScenarioMoney::CO2_GROUP], 0.6);
        self::assertEqualsWithDelta($coldPage['money']['years'][3]['co2_reference_eur'], $n[1][0]['over'][0][ScenarioMoney::CO2_GROUP] * $b[3], 0.006);
        // die Interpolation bleibt so nah wie ohne Szenario (Bericht K4)
        $c = $un->interpolationCheck(self::GAS_HP, 16, self::TODAY);
        $r = $un->compute(self::GAS_HP, self::TODAY);
        $span = $r['variants'][0]['saving_eur']['p90'] - $r['variants'][0]['saving_eur']['p10'];
        $max = max(array_map(fn($p) => abs($p['interpolated'] - $p['full']), $c['points']));
        self::assertLessThan(0.005 * $span, $max, "größter Fehler $max € bei einer Spanne von $span €");
        // ohne Szenario fehlt das Feld (dieselbe Form wie bisher)
        $this->scenario(null);
        self::assertArrayNotHasKey('co2_scenario', $un->compute(self::GAS_HP, self::TODAY));
    }
}
