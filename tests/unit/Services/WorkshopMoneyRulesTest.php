<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ScenarioMoney;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\WorkshopReportService;
use Energietracker\Tests\Support\WorkshopHouseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#144) — Geldangaben gelten nur, wofür sie gedacht sind: der Ersatz des Speichers nur mit Speicher, die Förderung nur für
 * neue Heizung und Dach (zur Miete für das Balkonkraftwerk), und ein Kredit, der länger läuft als der Verlauf, lässt eine
 * Restschuld, die vom Plus abgeht. Suche, gewählte Lösung und „Wie sicher“ rechnen gleich. Preise der Anschaffung sind erfunden.
 */
#[CoversClass(ScenarioStages::class)]
#[CoversClass(ScenarioMoney::class)]
final class WorkshopMoneyRulesTest extends WorkshopHouseTestCase
{
    private const COSTS = ['heat_pump_eur' => 26000, 'hybrid_eur' => 13000, 'surface_eur' => 5000, 'roof_eur' => 9000, 'pv_eur_per_kwp' => 1400, 'battery_eur_per_kwh' => 500, 'plug_eur' => 450,
        'disconnect_eur' => 900];

    protected function setUp(): void
    {
        parent::setUp();
        $this->meter('gas', 'm_gas', 5.0, 5.0);
        $this->contract('gas', 'm_gas', 9.5, 14.0);
        $this->meter('strom', 'm_strom', 11.0);
        $this->contract('strom', 'm_strom', 34.0, 12.0);
        $this->wire();
    }

    /** @return array<string,mixed> */
    private function money(array $invest, array $costs = [], array $money = [], array $more = []): array
    {
        $r = $this->ask($more + ['heat' => ['surface' => 'old'], 'invest' => $invest + ['feed_in_ct' => 7.0, 'pv_yield_per_kwp' => 950], 'costs' => $costs + self::COSTS, 'money' => $money]);
        self::assertNull($r['money']['reason_code'], (string)$r['money']['reason_code']);
        return $r['money'];
    }

    /** Der eigene Betrag für den Ersatz des Speichers (2.400 € nach 8 Jahren) zählt nur, wenn ein Speicher dabei ist. */
    public function testTheBatteryReplacementNeedsABattery(): void
    {
        $own = ['replacements' => [['key' => 'battery', 'after_years' => 8, 'eur' => 2400]]]; $none = ['replacements' => []];
        foreach ([['pv_kwp' => 6], ['plug_kwp' => 0.8], ['heating' => 'heat_pump']] as $invest) {
            $m = $this->money($invest, [], $own);
            self::assertSame([], $m['replacements']);
            self::assertSame($this->money($invest, [], $none), $m, 'ohne Speicher dasselbe Geld: ' . json_encode($invest));
        }
        $with = $this->money(['pv_kwp' => 6, 'battery_kwh' => 5], [], $own);
        self::assertSame([['key' => 'battery', 'after_years' => 8, 'eur' => 2400.0]], $with['replacements']);
        self::assertEqualsWithDelta($this->money(['pv_kwp' => 6, 'battery_kwh' => 5], [], $none)['plus_eur'] - 2400, $with['plus_eur'], 0.01);
        // die Suche rechnet ebenso: die Vorschläge ohne Speicher sind dieselben wie ohne Ersatz
        $find = fn(array $money) => $this->ask(['invest' => ['feed_in_ct' => 7.0, 'pv_yield_per_kwp' => 950], 'costs' => self::COSTS, 'money' => $money,
            'search' => ['budget_eur' => 20000, 'allow' => ['pv' => true, 'pv_max_kwp' => 6, 'plug' => true]]])['search'];
        self::assertSame($find($none), $find($own));
        // „Wie sicher“ nimmt dasselbe Geld
        $over = fn(array $money) => $this->st->uncertaintyNodes(['invest' => ['pv_kwp' => 6, 'feed_in_ct' => 7.0], 'costs' => self::COSTS, 'money' => $money], [['pv_kwp' => 6]], [[]], self::TODAY)['nodes'][0][0]['over'];
        self::assertSame($over($none), $over($own));
    }

    /**
     * Die Förderung (9.000 €) gilt für neue Heizung und Dach: mit Heizflächen, Abmelden und Umbau für § 14a, höchstens bis zu deren
     * Kosten. Sonne, Speicher und Balkonkraftwerk senkt sie nicht.
     */
    public function testTheSubsidyCountsForHeatingAndRoofOnly(): void
    {
        $sub = ['subsidy_eur' => 9000];
        foreach ([['pv_kwp' => 6], ['pv_kwp' => 6, 'battery_kwh' => 5], ['plug_kwp' => 0.8], ['heating' => 'stay', 'surface_new' => 'large']] as $invest) {
            $m = $this->money($invest, $sub);
            self::assertSame([0.0, $m['cost_eur']], [$m['subsidy_eur'], $m['net_eur']], json_encode($invest));
            self::assertSame($this->money($invest), $m, 'wie ohne Förderung');
        }
        // Hand: Wärmepumpe 26.000 + Heizkörper 5.000 + Abmelden 900 + PV 6 × 1.400 = 40.300 €, davon 9.000 € Förderung
        $m = $this->money(['heating' => 'heat_pump', 'surface_new' => 'large', 'pv_kwp' => 6], $sub);
        self::assertSame([40300.0, 9000.0, 31300.0], [$m['cost_eur'], $m['subsidy_eur'], $m['net_eur']]);
        // höchstens die förderfähigen Kosten: Dach 9.000 €, nicht Dach und PV
        $m = $this->money(['roof' => false, 'roof_heat_pct' => 12, 'pv_kwp' => 6], ['subsidy_eur' => 15000]);
        self::assertSame([17400.0, 9000.0, 8400.0], [$m['cost_eur'], $m['subsidy_eur'], $m['net_eur']]);
        // der Umbau für Modul 2 gehört zur Wärmepumpe
        $m = $this->money(['heating' => 'heat_pump'], ['subsidy_eur' => 30000, 'disconnect_eur' => 0], [], ['p14a' => ['ap_ct' => 9.0, 'module' => 'module2', 'install_eur' => 1200]]);
        self::assertSame([27200.0, 27200.0], [$m['cost_eur'], $m['subsidy_eur']]);
    }

    /** Suche und gewählte Lösung rechnen dieselbe Förderung, im Eigenheim und zur Miete (dort für das Balkonkraftwerk). */
    public function testTheChosenSolutionCostsWhatTheSearchSays(): void
    {
        $base = ['heat' => ['surface' => 'old'], 'costs' => ['subsidy_eur' => 9000] + self::COSTS];
        $run = function (array $base, array $search, array $fast) : array {
            $s = $this->ask($base + ['invest' => ['feed_in_ct' => 7.0, 'pv_yield_per_kwp' => 950], 'search' => $search])['search'];
            self::assertNotSame([], $s['proposals'], (string)$s['reason_code']);
            foreach ($s['proposals'] as $p) {
                $c = $p['choice'];
                $invest = array_filter(['heating' => $c['heating'], 'hybrid_mode' => $c['hybrid_mode'], 'surface_new' => $c['surface_new'], 'pv_kwp' => $c['pv_kwp'], 'battery_kwh' => $c['battery_kwh'],
                    'plug_kwp' => $c['plug'] ? 0.8 : 0.0]) + ['feed_in_ct' => 7.0, 'pv_yield_per_kwp' => 950];
                $m = $this->ask($fast + $base + ['invest' => $invest])['money'];
                self::assertSame([$p['net_eur'], $p['plus_eur'], $p['paid_month']], [$m['net_eur'], $m['plus_eur'], $m['paid_month']], json_encode($c));
            }
            return $s['proposals'];
        };
        $own = $run($base, ['budget_eur' => 20000, 'allow' => ['pv' => true, 'pv_max_kwp' => 6, 'battery' => true, 'plug' => true]], []);
        foreach ($own as $p) self::assertGreaterThan(400.0, $p['net_eur'], 'nichts ist geschenkt');
        // billiger Strom (18 ct), damit sich eine Wärmepumpe trägt: dort zählt die Förderung in beiden gleich
        $heat = $run(['saving' => ['tariffs' => ['strom' => ['kind' => 'custom', 'working_price_ct' => 18]]], 'costs' => ['subsidy_eur' => 9000, 'heat_pump_eur' => 17000] + self::COSTS] + $base,
            ['budget_eur' => 26000, 'allow' => ['heat_pump' => true, 'surface' => true]], []);
        self::assertSame(17000.0 + 900 - 9000, $heat[0]['net_eur']);
        $rent = $run(['costs' => ['plug_eur' => 450, 'subsidy_eur' => 200]], ['budget_eur' => 5000, 'tenant' => true, 'allow' => ['plug' => true]], ['tenant' => true]);
        self::assertSame(250.0, $rent[0]['net_eur'], 'zur Miete zählt der Zuschuss fürs Balkonkraftwerk');
        self::assertSame(450.0, $this->money(['plug_kwp' => 0.8], ['subsidy_eur' => 200])['net_eur'], 'im Eigenheim nicht');
        // der Bericht sagt, wofür die Förderung zählt, nur wenn eine eingetragen ist
        $says = fn(array $costs) => str_contains((string)json_encode((new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts))
            ->model(['invest' => ['pv_kwp' => 6, 'feed_in_ct' => 7.0], 'costs' => $costs + self::COSTS], 'short', self::TODAY)['chapters'], JSON_UNESCAPED_UNICODE), $this->i18n->t('werkstatt.values.subsidyFor'));
        self::assertSame([true, false], [$says(['subsidy_eur' => 9000]), $says([])]);
        // die geprüfte Anfrage trägt die Angabe weiter; ohne sie bleibt sie weg
        self::assertTrue(ScenarioStages::normalize(['tenant' => true])['tenant']);
        self::assertArrayNotHasKey('tenant', ScenarioStages::normalize([]));
    }

    /** Restschuld von Hand: 12.000 € zu 4,5 % über 25 Jahre, Monat für Monat getilgt, nach 20 Jahren sind 60 Raten offen. */
    public function testTheRemainingDebtByHand(): void
    {
        $rate = ScenarioMoney::annuity(12000.0, 4.5, 300);
        self::assertEqualsWithDelta(66.70, $rate, 0.005);
        $left = 12000.0;
        for ($t = 1; $t <= 300; $t++) {
            $left = $left * (1 + 0.045 / 12) - $rate;
            if ($t === 240) self::assertEqualsWithDelta($left, ScenarioMoney::restDebt($rate, 4.5, 300, 240), 0.001);
        }
        self::assertEqualsWithDelta(0.0, $left, 1e-6, 'nach der letzten Rate nichts mehr');
        // 66,70 € × (1 − 1,00375^−60) ÷ 0,00375
        self::assertEqualsWithDelta(3577.74,ScenarioMoney::restDebt($rate, 4.5, 300, 240), 0.01);
        self::assertSame([0.0, 0.0], [ScenarioMoney::restDebt($rate, 4.5, 300, 300), ScenarioMoney::restDebt(0.0, 4.5, 0, 240)]);
        self::assertEqualsWithDelta(60 * 40.0, ScenarioMoney::restDebt(40.0, 0.0, 300, 240), 1e-9, 'ohne Zins die restlichen Raten');
    }

    /** Ein Kredit über 20 Jahre hinaus: Plus und Kapitalwert ohne die Restschuld, sie steht dabei; länger ist nie besser. */
    public function testALongerLoanIsNeverBetter(): void
    {
        $invest = ['pv_kwp' => 6, 'battery_kwh' => 5]; $plus = [];
        foreach ([10, 15, 20, 25, 30] as $years) {
            $m = $this->money($invest, [], ['mode' => 'loan', 'loan_interest_pct' => 4.5, 'loan_years' => $years, 'discount_pct' => 2, 'replacements' => []]);
            $plus[$years] = $m['plus_eur'];
            $rest = ScenarioMoney::restDebt(ScenarioMoney::annuity($m['net_eur'], 4.5, 12 * $years), 4.5, 12 * $years, 240);
            // Hand: 20 × (Ersparnis − Wartung) − gezahlte Raten − Restschuld
            $hand = 20 * ($m['saving_eur_year'] - $m['maintenance_eur_year']) - min(240, 12 * $years) * ScenarioMoney::annuity($m['net_eur'], 4.5, 12 * $years) - $rest;
            self::assertEqualsWithDelta($hand, $m['plus_eur'], 0.2, "$years Jahre");
            if ($years <= 20) { self::assertArrayNotHasKey('rest_debt_eur', $m); continue; }
            self::assertEqualsWithDelta($rest, $m['rest_debt_eur'], 0.01);
            self::assertSame([$m['rest_debt_eur'], $m['plus_eur']], [end($m['years'])['rest_debt_eur'], end($m['years'])['sum_eur']], 'der Verlauf endet beim Plus');
            self::assertArrayNotHasKey('rest_debt_eur', $m['years'][19]);
            $npv = 0.0;
            foreach ($m['years'] as $y) if ($y['year'] > 0) $npv += ($y['reference_eur'] - $y['with_eur'] - $y['rate_eur'] - $y['maintenance_eur'] - ($y['rest_debt_eur'] ?? 0.0)) / 1.02 ** $y['year'];
            self::assertEqualsWithDelta($npv, $m['npv_eur'], 0.3, 'Kapitalwert');
        }
        $sorted = $plus; rsort($sorted);
        self::assertSame($sorted, array_values($plus), 'je länger, desto mehr Zinsen: ' . json_encode($plus));
        // „Wie sicher“ rechnet mit demselben Plus, der Bericht nennt die Restschuld
        $in = ['invest' => $invest + ['feed_in_ct' => 7.0], 'costs' => self::COSTS, 'money' => ['mode' => 'loan', 'loan_interest_pct' => 4.5, 'loan_years' => 30]];
        $m = $this->ask($in)['money'];
        $o = $this->st->uncertaintyNodes($in, [$invest], [[]], self::TODAY)['nodes'][0][0]['over'];
        self::assertSame($m['plus_eur'], round(ScenarioMoney::over(...$o)['plus_eur'], 2));
        $r = (new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts))->model($in, 'full', self::TODAY);
        $f = array_column($r['figures'], 'value', 'key');
        self::assertSame((int)round($m['rest_debt_eur']), $f['money.rest_debt_eur']);
        self::assertSame((int)round($m['rest_debt_eur']), $f['result.rest'], 'im Absatz oben');
    }

    /**
     * Der Rechenweg „wann es sich trägt“ lässt sich nachrechnen: Aus den Zahlen seines Satzes (Erspartes, Ersparnis je Energie mit
     * Preisentwicklung, Rate, Wartung, Ersatz) kommt genau der genannte Monat heraus.
     */
    public function testTheCalculationPathGivesTheMonthItNames(): void
    {
        $cases = [
            'Speicher mit Richtwert' => [['pv_kwp' => 8, 'battery_kwh' => 5], ['pv_eur_per_kwp' => 900, 'battery_eur_per_kwh' => 300], []],
            'Preisentwicklung' => [['pv_kwp' => 6], [], ['power_pct_year' => 3, 'feed_in_pct_year' => -1]],
            'beides, eigener Ersatz' => [['pv_kwp' => 8, 'battery_kwh' => 5], ['pv_eur_per_kwp' => 900], ['power_pct_year' => 2, 'replacements' => [['key' => 'battery', 'after_years' => 9, 'eur' => 1300]]]],
            'Wärmepumpe mit Kredit' => [['heating' => 'heat_pump'], ['heat_pump_eur' => 9000, 'disconnect_eur' => null], ['mode' => 'mix', 'own_eur' => 2000, 'loan_interest_pct' => 3, 'loan_years' => 8, 'fuel_pct_year' => 5]],
            'schlicht' => [['pv_kwp' => 6], [], []],
        ];
        foreach ($cases as $name => [$invest, $costs, $money]) {
            $r = $this->ask(['heat' => ['surface' => 'large'], 'invest' => $invest + ['feed_in_ct' => 7.0, 'pv_yield_per_kwp' => 950], 'costs' => array_filter($costs + self::COSTS, fn($x) => $x !== null), 'money' => $money]);
            $s = array_column(array_filter($r['steps'], fn($x) => $x['for'] === 'money'), null, 'key');
            $v = $s['paid']['values'];
            self::assertNotNull($s['paid']['result']['paid_month'], $name);
            self::assertSame($name === 'schlicht' ? [] : ['mehr'], array_intersect_key($v, ['replacements' => 1, 'growth' => 1]) === [] ? [] : ['mehr'], "$name: Zusätze nur, wenn sie zählen");
            $parts = $v['growth'] ?? [['saving_eur_year' => $v['saving_eur_year'], 'pct_year' => 0.0]];
            self::assertEqualsWithDelta($v['saving_eur_year'], array_sum(array_column($parts, 'saving_eur_year')), 0.02, "$name: Teile ergeben die Ersparnis");
            $sum = -$v['own_eur']; $below = 0;
            for ($t = 1; $t <= 360; $t++) {
                foreach ($parts as $p) $sum += $p['saving_eur_year'] / 12 * (1 + $p['pct_year'] / 100) ** intdiv($t - 1, 12);
                $sum -= $v['maintenance_eur_year'] / 12 + ($t <= ($s['rate']['values']['months'] ?? 0) ? $v['rate_eur_month'] : 0.0);
                foreach ($v['replacements'] ?? [] as $x) if ($t === 12 * $x['after_years'] + 1) $sum -= $x['eur'];
                if ($sum < -0.005) $below = $t;
            }
            self::assertSame($s['paid']['result']['paid_month'], $below + 1, $name);
        }
    }

    /** Der Bericht schreibt im Rechenweg aus, was die Rechnung noch bewegt: Ersatz, Preisentwicklung je Energie, Restschuld. */
    public function testTheReportSpellsOutTheCalculationPath(): void
    {
        $text = fn(array $money): string => (string)json_encode((new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts))->model(
            ['invest' => ['pv_kwp' => 8, 'battery_kwh' => 5, 'feed_in_ct' => 7.0, 'pv_yield_per_kwp' => 950], 'costs' => self::COSTS, 'money' => $money], 'full', self::TODAY), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $all = $text(['mode' => 'loan', 'loan_interest_pct' => 4, 'loan_years' => 25, 'power_pct_year' => 2.5, 'replacements' => [['key' => 'battery', 'after_years' => 12, 'eur' => 1300]]]);
        foreach (['Dazu geht ab: Ersatz Speicher nach 12 Jahren 1.300,00', 'Im ersten Jahr besteht sie aus: Strompreis, Änderung im Jahr 2,50 %: ', '; Vergütung, Änderung im Jahr 0 %: '] as $says) {
            self::assertStringContainsString($says, str_replace("\u{00A0}", ' ', $all));
        }
        self::assertSame(1, preg_match_all('/noch \*\*[\d.]+,\d\d.€\*\* vom Kredit offen/u', $all), 'im Rechenweg auf den Cent, oben gerundet');
        $plain = $text(['replacements' => []]);
        foreach (['Dazu geht ab', 'Im ersten Jahr besteht sie aus', 'vom Kredit offen'] as $not) self::assertStringNotContainsString($not, $plain);
    }
}
