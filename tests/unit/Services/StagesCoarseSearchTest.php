<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\Para14aService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\ScenarioUncertainty;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopPara14a;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (k7b, Konzept 7b, L-K7b2) — Suche grob, dann fein: ab mehr als 400 Kombinationen rechnet die Werkstatt die PV erst in
 * Schritten von 4 kWp, dann um die Kombinationen der Vorschläge und ihrer Gründe jede Größe. Belegt an allen Beispielhaushalten mit
 * den Anfragen der Laufzeitmessung (dieselben Körper wie das Messwerkzeug): Vorschläge samt Zahlen und „warum nicht anders“ sind
 * dieselben wie mit allen Kombinationen; Liste, Linie und Zähler zeigen die gerechneten, `search.coarse` nennt Schritt und alle
 * möglichen. Ob grob gesucht wird, entscheidet nur die Zahl: 400 vollständig, 401 grob.
 */
#[CoversClass(ScenarioStages::class)]
final class StagesCoarseSearchTest extends ServiceTestCase
{
    private const TODAY = '2026-12-22';
    /** Felder der Suche, die nur die gerechneten Kombinationen zeigen. */
    private const LISTS = ['evaluated', 'within_budget', 'points', 'combos', 'frontier', 'coarse'];

    private ScenarioStages $coarse;
    private ScenarioStages $full;
    private ScenarioUncertainty $unCoarse;
    private ScenarioUncertainty $unFull;

    private function load(string $persona): void
    {
        $file = $persona === 'showcase' ? __DIR__ . '/../../../demo-data/energietracker-demo-backup.json' : __DIR__ . "/../../../demo-data/personas/$persona.json";
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->coarse = $this->stages(null);
        $this->full = $this->stages(PHP_INT_MAX);
        $this->unCoarse = new ScenarioUncertainty($this->coarse, $this->settings, $this->consumption);
        $this->unFull = new ScenarioUncertainty($this->full, $this->settings, $this->consumption);
    }

    /** Die Werkstatt wie bootstrap.php (mit § 14a); `$fullMax` wie der Parameter searchFullMax. */
    private function stages(?int $fullMax): ScenarioStages
    {
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n));
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $hh = new ScenarioHousehold($svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $w = new WorkshopPara14a($this->consumption, $this->meters, $this->settings);
        $p14 = new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, new FlexibilityService($intervals, $this->meters, $this->contracts),
            $intervals, null, fn(array $m, int $y, string $t): ?array => $w->estimate($m, $y, $t));
        return new ScenarioStages($hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals, null, $p14, $fullMax);
    }

    /**
     * Die Anfragen der Laufzeitmessung mit Suche (werkstatt-laufzeit.mjs): Vorgabe mit Preisen, Suche 10, 20, 30 kWp, § 14a Modul 2
     * erzwungen bei 30 kWp.
     *
     * @return array<string,array<string,mixed>>
     */
    private static function bodies(): array
    {
        $vorgabe = ['basis' => 'saved', 'weather' => ['kind' => 'normal'], 'saving' => ['room_delta' => -1, 'hot_water_pct' => 10, 'standby_watt' => 30, 'dryer_loads_week' => 2,
            'water_pct' => 10, 'tariffs' => ['gas' => ['kind' => 'cheapest'], 'strom' => ['kind' => 'cheapest']], 'p14a' => true], 'costs' => [], 'money' => ['mode' => 'own'],
            'search' => ['budget_eur' => 30000, 'tenant' => false, 'allow' => ['heat_pump' => true, 'hybrid' => true, 'surface' => true, 'pv' => true, 'battery' => true]]];
        $offer = ['heat_pump_eur' => 28000, 'hybrid_eur' => 12000, 'surface_eur' => 6000, 'pv_eur_per_kwp' => 1500, 'battery_eur_per_kwh' => 600];
        $costs = ['heat_pump_eur' => 28000, 'hybrid_eur' => 12000, 'district_eur' => 15000, 'surface_eur' => 6000, 'roof_eur' => 20000, 'pv_eur_per_kwp' => 1500,
            'battery_eur_per_kwh' => 600, 'plug_eur' => 600, 'boiler_new_eur' => 11000, 'pellets_eur' => 25000];
        $saving = ['room_delta' => -1, 'hot_water_pct' => 10, 'standby_watt' => 30, 'dryer_loads_week' => 2, 'dryer_kwh_per_load' => 2, 'water_pct' => 10, 'p14a' => true];
        $all = fn(int $max) => ['heat_pump' => true, 'hybrid' => true, 'district' => true, 'surface' => true, 'pv' => true, 'pv_max_kwp' => $max, 'battery' => true, 'roof' => true,
            'pellets' => true, 'plug' => true];
        $body = fn(int $max, ?array $p14a = null) => ['heat' => ['surface' => 'old'], 'saving' => $saving,
            'invest' => ['roof_heat_pct' => 15, 'feed_in_ct' => 7.5, 'district_ct' => 12, 'district_base_eur_month' => 20], 'costs' => $costs,
            'search' => ['budget_eur' => 60000, 'allow' => $all($max)]] + ($p14a !== null ? ['p14a' => $p14a] : []);
        return ['Vorgabe mit Preisen' => ['invest' => ['heating' => 'stay', 'feed_in_ct' => 7.5], 'costs' => $offer] + $vorgabe,
                'Suche 10 kWp' => $body(10), 'Suche 20 kWp' => $body(20), 'Suche 30 kWp' => $body(30),
                '§ 14a Modul 2 erzwungen, 30 kWp' => $body(30, ['ap_ct' => 9.52, 'install_eur' => 900, 'module' => 'module2'])];
    }

    /** @return array<string,array{string}> */
    public static function households(): array
    {
        $out = [];
        foreach (['showcase', 'eigenheim-klassisch', 'eigenheim-modern', 'etw-fernwaerme', 'mieterin', 'wohnung-balkonkraftwerk'] as $p) $out[$p] = [$p];
        return $out;
    }

    /** Ohne die Felder, die nur die gerechneten Kombinationen zeigen. @return array<string,mixed> */
    private static function withoutLists(array $r): array
    {
        foreach (self::LISTS as $k) unset($r['search'][$k]);
        return $r;
    }

    /** grob + fein = vollständig, an jedem Beispielhaushalt und jeder Anfrage der Messung. */
    #[DataProvider('households')]
    public function testCoarseProposesWhatTheFullSearchProposes(string $persona): void
    {
        $this->load($persona);
        $coarseSeen = 0;
        foreach (self::bodies() as $name => $body) {
            $c = $this->coarse->compute($body, self::TODAY);
            self::assertTrue($c['valid'], $name);
            $s = $c['search'];
            if (!isset($s['coarse'])) {
                // vollständig gesucht: dieselbe Rechnung wie ohne Schwelle, auf das Byte
                self::assertSame(json_encode($this->full->compute($body, self::TODAY)), json_encode($c), "$persona $name");
                continue;
            }
            $coarseSeen++;
            $f = $this->full->compute($body, self::TODAY);
            self::assertSame(json_encode(self::withoutLists($f)), json_encode(self::withoutLists($c)), "$persona $name: Vorschläge und Gründe wie vollständig");
            self::assertSame(['step_kwp' => ScenarioStages::SEARCH_COARSE_KWP, 'of' => $s['coarse']['of']], $s['coarse']);
            self::assertGreaterThan(ScenarioStages::SEARCH_FULL_MAX, $s['coarse']['of']);
            self::assertLessThan($f['search']['evaluated'], $s['evaluated'], 'grob rechnet weniger');
            self::assertGreaterThanOrEqual($f['search']['evaluated'], $s['coarse']['of']);
            self::assertSame(count($s['points']), $s['evaluated']);
            self::assertSame(count($s['combos']), $s['evaluated']);
            // jede Wahl der Vorschläge und ihrer Gründe steht in der Liste; die Vorschläge liegen auf der Linie wie vollständig
            $rows = array_map(fn($x) => json_encode(array_slice($x, 0, 7)), $s['combos']);
            $key = fn(array $ch) => json_encode([$ch['heating'], $ch['hybrid_mode'], $ch['surface_new'], $ch['roof'], $ch['pv_kwp'], $ch['battery_kwh'], $ch['plug']]);
            $line = array_map(fn($p) => json_encode($p['choice']), $s['frontier']);
            foreach ($s['proposals'] as $p) {
                self::assertContains($key($p['choice']), $rows);
                foreach ($p['why'] as $w) self::assertContains($key($w['other']), $rows);
                // die Linie enthält die Vorschläge (L-K7b2)
                self::assertContains(json_encode($p['choice']), $line, "$name: Vorschlag auf der Linie");
            }
        }
        // die großen Haushalte suchen bei 20 und 30 kWp grob, die kleinen (nur PV, Speicher, Balkon) vollständig
        if (in_array($persona, ['showcase', 'eigenheim-klassisch', 'etw-fernwaerme'], true)) self::assertSame(3, $coarseSeen, $persona);
    }

    /** @return array<string,array{string,string,int,?float}> Haushalt, Tag, größte PV, eigene Vergütung */
    public static function tightBudgets(): array
    {
        return ['eigenheim-klassisch, altes Recht' => ['eigenheim-klassisch', '2026-06-10', 19, 7.5], 'eigenheim-klassisch, EEG 2027' => ['eigenheim-klassisch', self::TODAY, 19, null],
                'showcase, eigener Satz, bis 30 kWp' => ['showcase', self::TODAY, 30, 7.5],
                'etw-fernwaerme, eigener Satz, bis 30 kWp' => ['etw-fernwaerme', self::TODAY, 30, 7.5]];
    }

    /**
     * v3.15.1 (#147) — knappes Budget mit den Richtpreisen der App: Der Preis je kWp fällt mit der Größe, die beste PV liegt oft
     * zwischen den groben Schritten (3, 7, 11, 15, 19 kWp …). Vorschläge und Gründe sind auch dort die der vollständigen Suche.
     */
    #[DataProvider('tightBudgets')]
    public function testATightBudgetFindsTheSizeBetweenTheSteps(string $persona, string $day, int $max, ?float $feedIn): void
    {
        $this->load($persona);
        $between = 0;
        foreach ([15000, 17500, 20000, 22500, 30000, 40000] as $budget) {
            $body = ['heat' => ['surface' => 'old'], 'saving' => ['room_delta' => -1], 'invest' => ['district_ct' => 12, 'district_base_eur_month' => 20] + ($feedIn !== null ? ['feed_in_ct' => $feedIn] : []),
                'costs' => ['hybrid_eur' => 13000, 'district_eur' => 15000, 'surface_eur' => 5000, 'pellets_eur' => 24000],
                'search' => ['budget_eur' => $budget, 'allow' => ['heat_pump' => true, 'hybrid' => true, 'district' => true, 'surface' => true, 'pv' => true, 'pv_max_kwp' => $max,
                    'battery' => true, 'roof' => true, 'pellets' => true, 'plug' => true]]];
            $c = $this->coarse->compute($body, $day); $f = $this->full->compute($body, $day);
            self::assertArrayHasKey('coarse', $c['search'], "$budget: grob gesucht");
            self::assertNotSame([], $c['search']['proposals'], "$budget: es gibt Vorschläge");
            self::assertSame(json_encode(self::withoutLists($f)), json_encode(self::withoutLists($c)), "$persona, $budget €: Vorschläge und Gründe wie vollständig");
            self::assertLessThan($f['search']['evaluated'], 2 * $c['search']['evaluated'], "$budget: höchstens die Hälfte simuliert");
            foreach ($c['search']['proposals'] as $p) {
                self::assertLessThanOrEqual($budget, $p['net_eur']);
                if ($p['choice']['pv_kwp'] > 0 && ((int)$p['choice']['pv_kwp'] - 3) % ScenarioStages::SEARCH_COARSE_KWP !== 0) $between++;
            }
        }
        self::assertGreaterThanOrEqual(2, $between, 'die Probe hat Vorschläge zwischen den groben Schritten');
    }

    /** „Wie sicher“ nach der Suche: dieselben Varianten und Zahlen wie mit allen Kombinationen (nur `ms` anders). */
    public function testUncertaintyAfterCoarseSearchIsTheSame(): void
    {
        $this->load('eigenheim-klassisch');
        $body = self::bodies()['Suche 30 kWp'];
        self::assertArrayHasKey('coarse', $this->coarse->compute($body, self::TODAY)['search']);
        $a = $this->unCoarse->compute($body, self::TODAY); $b = $this->unFull->compute($body, self::TODAY);
        unset($a['ms'], $b['ms']);
        self::assertTrue($a['valid']);
        self::assertSame(json_encode($b), json_encode($a));
    }

    /** Der Bericht nennt die grobe Suche mit demselben Satz wie die Seite (Schritt, gerechnete, alle möglichen); ohne sie nicht. */
    public function testTheReportNamesTheCoarseSearch(): void
    {
        $this->load('eigenheim-klassisch');
        $report = new \Energietracker\Services\WorkshopReportService($this->coarse, $this->i18n, $this->settings, $this->contracts);
        $r = $this->coarse->compute(self::bodies()['Suche 30 kWp'], self::TODAY);
        $s = $r['search'];
        $line = $this->i18n->t('werkstatt.how.coarse', ['n' => $this->i18n->number((float)$s['evaluated'], 0), 'total' => $this->i18n->number((float)$s['coarse']['of'], 0),
            'step' => $this->i18n->number((float)$s['coarse']['step_kwp'], 0)]);
        self::assertStringContainsString((string)ScenarioStages::SEARCH_COARSE_KWP, $line);
        self::assertStringContainsString(json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), json_encode($report->modelOf($r, null, 'full'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $small = $this->coarse->compute(self::bodies()['Suche 10 kWp'], self::TODAY);
        self::assertStringNotContainsString(mb_substr($line, 0, 12), json_encode($report->modelOf($small, null, 'full'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Die Doku nennt Schwelle und Schritt wie der Code (de, en). */
    public function testTheDocsNameThresholdAndStep(): void
    {
        foreach (['docs/referenz/api.md' => ['mehr als %d möglichen Kombinationen', 'in Schritten von %d kWp'], 'docs/en/referenz/api.md' => ['more than %d possible combinations', 'in steps of %d kWp']] as $f => [$a, $b]) {
            $doc = (string)preg_replace('/\s+/', ' ', (string)file_get_contents(__DIR__ . "/../../../$f"));
            self::assertStringContainsString(sprintf($a, ScenarioStages::SEARCH_FULL_MAX), $doc, $f);
            self::assertStringContainsString(sprintf($b, ScenarioStages::SEARCH_COARSE_KWP), $doc, $f);
        }
    }

    /** Die Schwelle hängt nur an der Zahl: 400 vollständig, 401 grob; an echten Daten genau an der Zahl der Kombinationen. */
    public function testThresholdIsTheCountNotTheClock(): void
    {
        self::assertSame(400, ScenarioStages::SEARCH_FULL_MAX);
        self::assertFalse(ScenarioStages::coarse(400));
        self::assertTrue(ScenarioStages::coarse(401));
        $this->load('eigenheim-klassisch');
        $body = self::bodies()['Vorgabe mit Preisen'];
        $n = $this->stages(0)->compute($body, self::TODAY)['search']['coarse']['of'];
        self::assertGreaterThan(100, $n);
        self::assertArrayNotHasKey('coarse', $this->stages($n)->compute($body, self::TODAY)['search'], "$n Kombinationen bei Grenze $n: vollständig");
        self::assertArrayHasKey('coarse', $this->stages($n - 1)->compute($body, self::TODAY)['search'], "$n Kombinationen bei Grenze " . ($n - 1) . ': grob');
        // auf dem Weg der App (ohne Testhaken): genau 400 Kombinationen vollständig, 406 grob
        $costs = ['heat_pump_eur' => 28000, 'hybrid_eur' => 12000, 'district_eur' => 15000, 'surface_eur' => 6000, 'roof_eur' => 20000, 'pv_eur_per_kwp' => 1500,
            'battery_eur_per_kwh' => 600, 'plug_eur' => 600, 'pellets_eur' => 25000];
        $at = fn(array $allow, float $max) => ['heat' => ['surface' => 'old'], 'invest' => ['roof_heat_pct' => 15, 'feed_in_ct' => 7.5, 'district_ct' => 12, 'district_base_eur_month' => 20],
            'costs' => $costs, 'search' => ['budget_eur' => 60000, 'allow' => $allow + ['pv' => true, 'battery' => true, 'roof' => true, 'plug' => true, 'pv_max_kwp' => $max]]];
        // Heizung bleibt, Wärmepumpe an alten und großen Heizkörpern, Fernwärme (4) × Dach ja/nein (2) × Sonne 1 + 16 × 3 + Balkon (50)
        $b400 = $at(['heat_pump' => true, 'surface' => true, 'district' => true], 18);
        self::assertSame(400, $this->stages(0)->compute($b400, self::TODAY)['search']['coarse']['of']);
        self::assertArrayNotHasKey('coarse', $this->coarse->compute($b400, self::TODAY)['search'], '400: vollständig');
        // dazu Hybrid an beiden Heizflächen und Pellets (7) × 2 × (1 + 9 × 3 + 1): 406
        $b406 = $at(['heat_pump' => true, 'hybrid' => true, 'surface' => true, 'district' => true, 'pellets' => true], 11);
        self::assertSame(['step_kwp' => ScenarioStages::SEARCH_COARSE_KWP, 'of' => 406], $this->coarse->compute($b406, self::TODAY)['search']['coarse'] ?? null, '406: grob');
        // dieselbe Anfrage zweimal: dieselbe Antwort (keine Uhr)
        $big = self::bodies()['Suche 30 kWp'];
        self::assertSame(json_encode($this->coarse->compute($big, self::TODAY)), json_encode($this->coarse->compute($big, self::TODAY)));
    }
}
