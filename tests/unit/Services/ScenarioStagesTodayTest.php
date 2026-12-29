<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\HeatingPhysics;
use Energietracker\Services\IntervalService;
use Energietracker\Services\Para14aService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopPara14a;
use Energietracker\Services\WorkshopReportService;
use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Tests\Support\StagesInvariants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (skw, L-SK4) — Stufe 1 „Heute“ zeigt das Haus, wie es ist: Heizlast, Wärme für die Räume, Warmwasser, die Arbeitszahl,
 * ab der eine Wärmepumpe günstiger wäre, und die Heizkurve hängen nicht an den Hebeln von Stufe 2 und nicht an der Wahl von
 * Stufe 3. Die Seite schickt die Hebel beim ersten Aufruf vorbelegt mit, darum rechnet der Test mit genau diesem Körper. Seite,
 * Bericht und KI nennen eine Heizlast: die aus dem Verbrauch, dieselbe wie der Vorschlag für die Leistung der neuen Wärmepumpe.
 *
 * „1 Grad weniger“ im Heizmodell: dieselbe Mitte wie bisher (a × ΔHGT), dazu eine Spanne wie im Gradtagweg (Heizgrenze ± 1 Grad,
 * dieselbe Heizwärme). Handrechnung aus den Monatszeilen und dem Klimanormal der App.
 */
#[CoversClass(ScenarioStages::class)]
#[CoversClass(WorkshopReportService::class)]
final class ScenarioStagesTodayTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    /** Felder von `heating`, die Stufe 1 „Heute“ (Seite und Kapitel 2 des Berichts) zeigt. */
    private const TODAY_FIELDS = ['fuel_kwh', 'room_heat_kwh', 'hot_water_kwh', 'load_kw', 'break_even_cop_today', 'curve', 'design_c', 'limit_c', 'surface', 'quality', 'days'];

    private ScenarioStages $st;
    private ScenarioHousehold $hh;

    private function load(string $persona): void
    {
        $file = $persona === 'showcase' ? __DIR__ . '/../../../demo-data/energietracker-demo-backup.json' : __DIR__ . "/../../../demo-data/personas/$persona.json";
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        // wie bootstrap.php: mit § 14a
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $this->hh = new ScenarioHousehold($svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $w = new WorkshopPara14a($this->consumption, $this->meters, $this->settings);
        $p14 = new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, new FlexibilityService($intervals, $this->meters, $this->contracts), $intervals,
            null, fn(array $m, int $y, string $t): ?array => $w->estimate($m, $y, $t));
        $this->st = new ScenarioStages($this->hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals, null, $p14);
    }

    /** @return array<string,mixed> */
    private function ask(array $in): array
    {
        $r = $this->st->compute($in, self::TODAY);
        self::assertTrue($r['valid'], (string)($r['reason_code'] ?? ''));
        StagesInvariants::check($r, (string)json_encode(array_keys($in)));
        return $r;
    }

    /** Die Hebel, die die Seite beim ersten Aufruf mitschickt (lib/werkstatt.js initialState, stagesBody), ohne Suche. */
    private function firstVisit(): array
    {
        $tariffs = [];
        foreach (['gas', 'strom', 'fernwaerme'] as $u) if ($this->meters->list($u) !== []) $tariffs[$u] = ['kind' => 'cheapest'];
        return ['basis' => 'saved', 'weather' => ['kind' => 'normal'],
                'saving' => ['room_delta' => -1, 'hot_water_pct' => 10, 'standby_watt' => 30, 'dryer_loads_week' => 0, 'water_pct' => 10, 'tariffs' => $tariffs, 'p14a' => true],
                'invest' => ['heating' => 'stay']];
    }

    /** @return iterable<string,array{string}> */
    public static function houses(): iterable
    {
        yield 'Gas-Haus' => ['eigenheim-klassisch'];
        yield 'Wohnung mit Fernwärme' => ['etw-fernwaerme'];
        yield 'Schaufenster' => ['showcase'];
    }

    /**
     * „Heute“ bleibt, was die Hebel auch tun: mit den Hebeln des ersten Aufrufs, mit stärkeren Hebeln und eigener Maßnahme, mit
     * gewählter neuer Heizung und Heizfläche, mit „ohne Sparen“ (basis today) dieselben Felder wie ohne jede Eingabe.
     */
    #[DataProvider('houses')]
    public function testTodayIsTheHouseAsItIs(string $persona): void
    {
        $this->load($persona);
        $none = $this->ask([]);
        self::assertNotNull($none['heating'], 'Haus mit Heizung');
        $first = $this->firstVisit();
        $bodies = [
            'erster Aufruf' => $first,
            'starke Hebel' => ['saving' => ['room_delta' => -2, 'hot_water_pct' => 30, 'measures' => [['id' => 'm1', 'kind' => 'other', 'label' => 'Fenster', 'heat_pct' => 15, 'base_pct' => 0,
                'power_pct' => 0, 'cost_eur' => null, 'active' => true]], 'tariffs' => $first['saving']['tariffs']]],
            'neue Heizung' => ['saving' => ['room_delta' => -1], 'invest' => ['heating' => 'heat_pump', 'surface_new' => 'floor']],
            'ohne Sparen' => ['basis' => 'today'] + $first,
            // v3.15.1 (#147) — die Arbeitszahl aus dem Angebot gilt nur für die neue Wärmepumpe
            'Arbeitszahl aus dem Angebot' => ['invest' => ['heating' => 'heat_pump', 'jaz' => 3.7]],
        ];
        $want = array_intersect_key($none['heating'], array_flip(self::TODAY_FIELDS));
        self::assertCount(count(self::TODAY_FIELDS), $want, 'jedes Feld von Heute ist da');
        foreach ($bodies as $name => $b) {
            $r = $this->ask($b);
            self::assertSame($want, array_intersect_key($r['heating'], $want), "$persona, $name: Heute ohne Hebel");
            self::assertSame($none['stages']['today'], $r['stages']['today'], "$persona, $name: Stufe 1 wie ohne Eingabe");
        }
        // die Hebel wirken weiter, erst ab Stufe 2: Stufe 2 billiger, der Vergleich der Heizungen rechnet nach dem Sparen
        $r = $this->ask($first);
        self::assertLessThan($none['stages']['saved']['eur_year'], $r['stages']['saved']['eur_year'], 'Stufe 2 spart');
        $opt = fn(array $x) => array_column($x['heating']['options'], 'fuel_kwh', 'key')['stay'];
        self::assertLessThan($opt($none), $opt($r), 'Vergleich der Heizungen nach dem Sparen');
    }

    /**
     * v3.15.1 (#147) — die eingetragene Arbeitszahl gehört der neuen Wärmepumpe: Die vorhandene Hybridheizung im Schaufenster
     * rechnet weiter mit ihrer eigenen (Arbeitszahl, Menge, Ersparnis des Hebels), die neue trifft genau die Eingabe, und der
     * Umschaltpunkt einer neuen Hybridheizung folgt ihr. „Wie sicher“ streut weiter um den eingetragenen Wert.
     */
    public function testAnEnteredPerformanceFactorBelongsToTheNewHeatPump(): void
    {
        $this->load('showcase');
        $in = ['saving' => ['hybrid' => 'cheapest'], 'invest' => ['heating' => 'heat_pump']];
        $a = $this->ask($in); $b = $this->ask(array_replace_recursive($in, ['invest' => ['jaz' => 3.7]]));
        self::assertNotNull($a['heating']['existing'], 'vorhandene Hybridheizung');
        self::assertSame($a['heating']['existing'], $b['heating']['existing']);
        self::assertSame($a['stages']['saved'], $b['stages']['saved']);
        self::assertEqualsWithDelta(3.7, $b['heating']['chosen']['jaz'], 0.011);
        self::assertGreaterThan(0.05, abs(3.7 - $a['heating']['chosen']['jaz']), 'ohne Eingabe eine andere');
        self::assertLessThan($a['heating']['switch_c'], $b['heating']['switch_c'], 'bessere Wärmepumpe: der Kessel übernimmt erst, wenn es kälter ist');
        $u = $this->st->uncertaintyNodes($in + [], [['heating' => 'heat_pump']], [['quality' => 1.0], ['quality' => 1.1]], self::TODAY);
        $v = $this->st->uncertaintyNodes(array_replace_recursive($in, ['invest' => ['jaz' => 3.7]]), [['heating' => 'heat_pump']], [['quality' => 1.0], ['quality' => 1.1]], self::TODAY);
        foreach ([$u, $v] as $x) self::assertEqualsWithDelta(1.1, $x['nodes'][1][0]['jaz'] / $x['nodes'][0][0]['jaz'], 0.02, 'die Streuung wirkt auf die neue Heizung');
        self::assertEqualsWithDelta(3.7, $v['nodes'][0][0]['jaz'], 0.011);
    }

    /** Eine Heizlast: `heating.load_kw` ist genau der Vorschlag für die Leistung der neuen Wärmepumpe, in jedem Winter, mit jedem Hebel. */
    public function testOneHeatLoad(): void
    {
        $this->load('eigenheim-klassisch');
        $loads = [];
        foreach ([[], ['weather' => ['kind' => 'cold']], ['weather' => ['kind' => 'mild']], ['weather' => ['kind' => 'year', 'year' => 2024]], $this->firstVisit(),
                  ['saving' => ['room_delta' => -3], 'invest' => ['heating' => 'heat_pump']]] as $b) {
            $r = $this->ask($b);
            $hp = array_values(array_filter($r['values'], fn($v) => $v['key'] === 'hp_kw'))[0];
            self::assertSame($hp['value'], $r['heating']['load_kw'], (string)json_encode($b));
            $loads[] = $r['heating']['load_kw'];
        }
        self::assertCount(1, array_unique($loads), 'dieselbe Heizlast in jedem Fall');
    }

    /**
     * Die Heizlast von Hand, mit den Hebeln des ersten Aufrufs: Heizwärme des Normaljahrs ohne Hebel ÷ (24 h × HGT des Normals) ×
     * (Heizgrenze − (−12 °C)). Die Heizwärme ist je Monat der Heizanteil der Prognose (`heat_share`: a × HGT gegen Grundlast
     * c × Tage) × Menge, mal Nutzungsgrad 0,9. Würde „1 Grad weniger“ die Heizlast mitnehmen, wären es nach dieser Formel mit
     * gleicher Gebäudehülle (Heizgrenze 14 statt 15 °C) 26/27, nach der Norm (19 − (−12)) ÷ (20 − (−12)) = 31/32, je gut 3 %,
     * nie 12 % wie bis v3.15 (Bau), als die Heizlast aus der gesparten Wärme mit unveränderten Heizgradtagen entstand.
     */
    public function testTheHeatLoadByHand(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask($this->firstVisit());
        $w = [];
        $d = $this->consumption->atDate(self::TODAY, fn() => $this->hh->meterMonths('gas', $this->meters->target('gas', 'm_gas_haus'), $w));
        $b = (float)$d['hdd_base'];
        $hdd = array_sum(array_map(fn($x) => (float)$x['mean'], $this->consumption->hddNormals($b)));
        $heat = 0.0; $water = 0.0;
        foreach ($d['m'] as $x) { $heat += (float)$x['qty'] * (float)$x['heat_share'] * 0.9; $water += (float)$x['qty'] * (1 - (float)$x['heat_share']) * 0.9; }
        self::assertSame([15.0, 0.9], [$b, array_column($r['values'], 'value', 'key')['efficiency']], 'Heizgrenze 15 °C, Nutzungsgrad 0,9');
        self::assertEqualsWithDelta([$heat, $water], [$r['heating']['room_heat_kwh'], $r['heating']['hot_water_kwh']], 0.06, 'Heizwärme und Warmwasser ohne Hebel');
        self::assertSame(round($heat / (24 * $hdd) * ($b - HeatingPhysics::DESIGN), 1), $r['heating']['load_kw']);
    }

    /**
     * „1 Grad weniger“ im Heizmodell: Die Mitte bleibt a × (HGT(b − 1) − HGT(b)). Bezogen auf die Heizwärme sind das
     * 1 − HGT(b − 1) ÷ HGT(b), das folgt aus dem Modell (die Heizgrenze wandert mit der Raumtemperatur). Spanne wie im Gradtagweg:
     * dieselbe Heizwärme a × HGT(b) je Monat, das Verhältnis der Heizgradtage bei der Heizgrenze b − 1 und b + 1.
     */
    public function testOneDegreeLessInTheHeatModelWithARange(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['heat' => ['surface' => 'old'], 'saving' => ['room_delta' => -1]]);
        $v = array_values(array_filter($r['values'], fn($x) => $x['key'] === 'room_effect_pct' && $x['detail']['carrier'] === 'gas'))[0];
        $w = [];
        $d = $this->consumption->atDate(self::TODAY, fn() => $this->hh->meterMonths('gas', $this->meters->target('gas', 'm_gas_haus'), $w));
        $a = (float)$d['heat_a']; $b = (float)$d['hdd_base'];
        $n = fn(float $l): array => array_map(fn($x) => (float)$x['mean'], $this->consumption->hddNormals($l));
        $qty = array_sum(array_map(fn($x) => (float)$x['qty'], $d['m']));
        $mid = 0.0; foreach ($n($b) as $m => $x) $mid += $a * ($x - $n($b - 1)[$m]);
        $at = function (float $l) use ($a, $b, $n): float {
            $s = 0.0; $now = $n($l); $new = $n($l - 1); $heat = $n($b);
            foreach ($heat as $m => $x) $s += $now[$m] > 0 ? $a * $x * (1 - $new[$m] / $now[$m]) : 0.0;
            return $s;
        };
        self::assertSame('heat_model', $v['basis']);
        self::assertEqualsWithDelta(round($mid, 1), $v['detail']['saved_kwh'], 1e-9, 'Mitte wie bisher');
        self::assertEqualsWithDelta(round(100 * $mid / $qty, 1), $v['value'], 1e-9);
        // Anteil an der Heizwärme = 1 − HGT(b − 1) ÷ HGT(b): kein Rechenfehler, das Modell
        $share = 1 - array_sum($n($b - 1)) / array_sum($n($b));
        self::assertEqualsWithDelta($share, $mid / ($a * array_sum($n($b))), 1e-12);
        self::assertGreaterThan(0.11, $share, 'mit Heizgrenze 15 °C rund 12 % der Heizwärme');
        // Spanne mit der Heizgrenze ± 1 Grad
        $all = [$at($b - 1), $mid, $at($b + 1)];
        self::assertEqualsWithDelta([round(min($all), 1), round(max($all), 1)], [$v['detail']['saved_kwh_low'], $v['detail']['saved_kwh_high']], 1e-9);
        self::assertEqualsWithDelta([round(100 * min($all) / $qty, 1), round(100 * max($all) / $qty, 1)], [$v['low'], $v['high']], 1e-9);
        self::assertLessThan($v['value'], $v['low']); self::assertGreaterThan($v['value'], $v['high']);
        self::assertSame(ScenarioStages::ROOM_LIMIT_SPREAD, $v['detail']['limit_spread_c']);
        // die Treppe rechnet weiter mit der Mitte
        $steps = array_column(array_filter($r['stairs'], fn($x) => $x['kind'] === 'step'), 'eur_year', 'key');
        self::assertArrayHasKey('room', $steps);
    }

    /**
     * v3.15.0 (skw, L-SK5) — „Euer Haus heute“, Schaufenster: Die Wärmepumpe mit eigenem Vertrag hinter dem Hausanschluss zählt mit
     * ihrem Geld; ihre Menge und ihr CO₂ stecken schon in „Strom“. Die Antwort sagt das je Zeile (`by_carrier[].behind`), der
     * Bericht nennt die Menge mit „davon“, setzt kein „0 kg“ und sagt es unter der Tabelle. Mengen, Geld und Summen bleiben.
     */
    public function testAHeatPumpBehindTheHouseMeterCountsOnce(): void
    {
        $this->load('showcase');
        $this->settings->set(['language' => 'de']);
        $this->i18n->setLocale('de');
        $r = $this->ask([]);
        $list = $r['stages']['today']['by_carrier'];
        $i = array_search('strom_heat_pump', array_column($list, 'key'), true);
        self::assertIsInt($i, 'Schaufenster mit Wärmepumpe hinter dem Hausanschluss');
        self::assertSame('strom', $list[$i]['behind'] ?? false);
        $power = array_column($list, null, 'key')['strom'];
        self::assertArrayHasKey('behind', $power);
        self::assertNull($power['behind'], 'der Hausanschluss selbst steht hinter nichts');
        self::assertSame(array_column($r['carriers'], 'behind', 'key')['strom_heat_pump'], $list[$i]['behind']);
        $model = (new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts, null))->modelOf($r, null, 'short');
        $house = array_values(array_filter($model['chapters'], fn($c) => $c['key'] === 'house'))[0];
        $table = array_values(array_filter($house['blocks'], fn($b) => $b['t'] === 'table'))[0];
        $row = $table['rows'][$i];
        self::assertStringStartsWith('davon ', $row[1], 'Menge als „davon“');
        self::assertSame('–', $row[4], 'kein „0 kg“');
        self::assertStringNotContainsString('davon', $table['rows'][array_search('strom', array_column($list, 'key'), true)][1]);
        $note = implode(' ', array_column(array_filter($house['blocks'], fn($b) => $b['t'] === 'p'), 'text'));
        self::assertStringContainsString('„' . $row[0] . '“ stecken schon in „Strom“', $note);
    }

    /**
     * Der Bericht nennt eine Heizlast: Kapitel 2 (Euer Haus heute), die Liste für den Fachbetrieb und der Vorschlag für die Leistung
     * der neuen Wärmepumpe sagen dieselbe Zahl, mit den Hebeln des ersten Aufrufs und einer neuen Wärmepumpe.
     */
    public function testTheReportNamesOneHeatLoad(): void
    {
        $this->load('eigenheim-klassisch');
        $this->settings->set(['language' => 'de']);
        $this->i18n->setLocale('de');
        $none = $this->ask([]);
        $b = $this->firstVisit();
        $b['invest'] = ['heating' => 'heat_pump', 'pv_kwp' => 8, 'battery_kwh' => 5, 'feed_in_ct' => 7.5];
        // ein eigener Gaspreis in Stufe 2: die Arbeitszahl-Grenze nach dem Sparen ist eine andere als heute
        $b['saving']['tariffs']['gas'] = ['kind' => 'custom', 'working_price_ct' => 8.5, 'base_eur_month' => 12];
        $r = $this->ask($b);
        self::assertNotSame($r['heating']['break_even_cop'], $r['heating']['break_even_cop_today'], 'Grenze nach dem Sparen anders als heute');
        self::assertSame($none['heating']['break_even_cop_today'], $r['heating']['break_even_cop_today'], 'Grenze heute ohne Hebel');
        $model = (new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts, null))->modelOf($r, null, 'full');
        $found = [];
        $walk = function (mixed $x) use (&$walk, &$found): void {
            if (!is_array($x)) return;
            $strings = array_filter($x, 'is_string');
            $line = implode(' | ', $strings);
            if (str_contains($line, 'Heizlast') && preg_match_all('/(\d+(?:,\d+)?) kW\b/u', $line, $m)) foreach ($m[1] as $k) $found[] = round((float)str_replace(',', '.', $k), 1);
            foreach ($x as $y) if (is_array($y)) $walk($y);
        };
        $walk($model['chapters']);
        self::assertGreaterThanOrEqual(3, count($found), 'Kapitel 2, Fachbetrieb und Vorschlag der Leistung');
        self::assertSame([(float)$none['heating']['load_kw']], array_values(array_unique($found)), 'eine Heizlast im Bericht');
        $house = array_values(array_filter($model['chapters'], fn($c) => $c['key'] === 'house'))[0];
        self::assertStringContainsString((string)json_encode($this->i18n->t('werkstatt.x.todayTitle'), JSON_UNESCAPED_UNICODE), (string)json_encode($house, JSON_UNESCAPED_UNICODE));
        // Kapitel 2: die Arbeitszahl-Grenze von heute (eine Nachkommastelle wie auf der Seite)
        $kv = array_merge(...array_column(array_filter($house['blocks'], fn($x) => $x['t'] === 'kv'), 'rows'));
        $be = array_column($kv, 1, 0)[$this->i18n->t('werkstatt.x.breakEven')] ?? null;
        self::assertSame(number_format((float)$r['heating']['break_even_cop_today'], 1, ',', '.'), $be, 'Kapitel 2 mit der Grenze von heute');
    }
}
