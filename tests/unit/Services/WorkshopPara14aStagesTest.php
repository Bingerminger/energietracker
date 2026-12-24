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
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopPara14a;
use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Tests\Support\StagesInvariants;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (W4) — § 14a in der Werkstatt in drei Stufen, von Hand (Lead 22.12., F1 bis F8 wie empfohlen).
 *
 * Grundlage wie b3: Arbeitspreis 9,52 ct brutto → Modul 1 = 80 + 3.750 × 0,0952 × 0,2 = **151,40 €**; d = 0,6 × 9,52 = 5,712 ct,
 * Umlagen 2027 brutto (0,451 + 1,143) × 1,19 = 1,89686 ct (nur Wärmepumpe mit neuem Zählpunkt); d + u = 0,0760886 €/kWh.
 * Modul 2 an einem neuen Zählpunkt = (d + u) × Netzbezug − K, K = 12 × Grundpreis des Haushalts + Obergrenze Messentgelt 50 €.
 * In „Eigenheim modern“ steht am Vertrag der Wärmepumpe Modul 1 mit 152,40 € (daraus 9,653 ct), die Wallbox am Haushalt hat
 * keins: „§ 14a anmelden“ bringt dort Modul 1 = **152,40 €** (Netzbezug 2025 aus den Viertelstunden 2.148,2 kWh wie die Karte).
 */
#[CoversClass(WorkshopPara14a::class)]
#[CoversClass(ScenarioStages::class)]
final class WorkshopPara14aStagesTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    private const GAS = ['heat' => ['surface' => 'old']];
    private const AP = ['p14a' => ['ap_ct' => 9.52]];
    private const DPU = 0.0760886;

    private ScenarioStages $st;
    private Para14aService $p14;

    private function load(string $persona, array $settings = []): void
    {
        // „showcase“: der Beispielhaushalt der Demo (Wärmepumpe HT/NT mit eigenem Vertrag ohne Modul)
        $file = $persona === 'showcase' ? __DIR__ . '/../../../demo-data/energietracker-demo-backup.json' : __DIR__ . "/../../../demo-data/personas/$persona.json";
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        if ($settings !== []) $this->settings->set($settings);
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $hh = new ScenarioHousehold($svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $w = new WorkshopPara14a($this->consumption, $this->meters, $this->settings);
        $this->p14 = new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, new FlexibilityService($intervals, $this->meters, $this->contracts),
            $intervals, null, fn(array $m, int $y, string $t): ?array => $w->estimate($m, $y, $t));
        $this->st = new ScenarioStages($hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals, null, $this->p14);
    }

    private function ask(array $in): array
    {
        $r = $this->st->compute($in, self::TODAY);
        self::assertTrue($r['valid'], (string)($r['reason_code'] ?? ''));
        StagesInvariants::check($r, (string)json_encode(array_keys($in)));
        return $r;
    }

    /** @return array<string,array<string,mixed>> Schritt → Eintrag der Treppe */
    private static function steps(array $r): array
    {
        return array_column(array_filter($r['stairs'], fn($x) => $x['kind'] === 'step'), null, 'key');
    }

    private static function row(array $r, string $stage, string $kind): array
    {
        return array_values(array_filter($r['p14a'][$stage]['devices'], fn($d) => $d['kind'] === $kind))[0];
    }

    /** Neue Wärmepumpe im Gas-Haus: Modul 1 = 151,40 €, eigener Schritt der Treppe, Modul 2 nur zum Vergleich (Umbau fehlt). */
    public function testNewHeatPumpModule1ByHand(): void
    {
        $this->load('eigenheim-klassisch');
        $in = self::GAS + ['invest' => ['heating' => 'heat_pump', 'surface_new' => 'large']];
        $without = $this->ask($in);
        self::assertSame(['p14a_ap_ct', 'p14a'], [$without['missing'][0]['key'], $without['missing'][0]['for']], 'ohne Arbeitspreis offen (F1 A)');
        self::assertNull($without['p14a']['invested']['total_eur']);
        $r = $this->ask($in + self::AP);
        self::assertEqualsWithDelta(-151.40, $r['stages']['invested']['eur_year'] - $without['stages']['invested']['eur_year'], 0.005);
        self::assertSame(-151.4, self::steps($r)['p14a_new']['eur_year']);
        self::assertSame('invested', self::steps($r)['p14a_new']['stage']);
        $hp = self::row($r, 'invested', 'heat_pump');
        self::assertSame(['module1', 151.4, false, 'install_open'], [$hp['module'], $hp['amount_eur'], $hp['module2_counted'], $hp['reason_code']]);
        // Modul 2 von Hand: (d + u) × Netzbezug − K (ohne PV: der ganze Strom der Wärmepumpe)
        $k = (float)$hp['result']['extra_cost_eur'];
        self::assertEqualsWithDelta(round(self::DPU * $hp['kwh'] - $k, 2), $hp['module2_eur'], 0.01);
        self::assertEqualsWithDelta(round($hp['module2_eur'] - 151.40, 2), $hp['module2_more_eur'], 0.001);
        self::assertContains('p14a_module3', $r['not_included'], 'Modul 3 für ein neues Gerät nicht enthalten (F5 B)');
        self::assertSame(['key' => 'strom_p14a', 'role' => 'p14a', 'utility' => 'strom'],
            array_intersect_key(array_column($r['carriers'], null, 'key')['strom_p14a'], ['key' => 1, 'role' => 1, 'utility' => 1]));
        // Herkunft des Arbeitspreises (K2): eingegeben; ohne Eingabe offen
        $v = array_column($r['values'], null, 'key');
        self::assertSame(['entered', 9.52], [$v['p14a_ap_ct']['origin'], $v['p14a_ap_ct']['used']]);
        self::assertSame('open', array_column($without['values'], null, 'key')['p14a_ap_ct']['origin']);
    }

    /**
     * Neue Wärmepumpe mit neuer PV: Netzbezug aus dem Stundenraster der Werkstatt, Lauf mit ihr minus Lauf ohne sie (die Sonne
     * deckt zuerst den Haushalt, L-B3b F1). Kleiner als ihr Strom, nie größer; ohne PV ihr ganzer Strom.
     */
    public function testNewHeatPumpGridDrawFromTheHourlyGrid(): void
    {
        $this->load('eigenheim-klassisch');
        $pv = self::GAS + self::AP + ['invest' => ['heating' => 'heat_pump', 'surface_new' => 'large', 'pv_kwp' => 8, 'feed_in_ct' => 7.5], 'costs' => ScenarioStagesTest::COSTS];
        $r = $this->ask($pv);
        $hp = self::row($r, 'invested', 'heat_pump');
        $power = array_values(array_filter($r['steps'], fn($s) => $s['key'] === 'heating'))[0]['values']['hp_power_kwh'];
        self::assertSame('workshop_hours', $hp['kwh_basis']);
        self::assertLessThan($power - 100.0, $hp['kwh'], 'die Sonne deckt einen Teil');
        self::assertGreaterThan($power * 0.5, $hp['kwh']);
        $no = self::row($this->ask(array_replace_recursive($pv, ['invest' => ['pv_kwp' => 0]])), 'invested', 'heat_pump');
        self::assertSame('workshop', $no['kwh_basis']);
    }

    /** F2 C: Modul 2 zählt mit eingetragenem Umbau (Posten der Anschaffung); als Wahl ohne Umbau ist das Geld offen. */
    public function testModule2OnlyWithTheInstallation(): void
    {
        $this->load('eigenheim-klassisch');
        $in = self::GAS + ['invest' => ['heating' => 'heat_pump', 'surface_new' => 'large'], 'costs' => ScenarioStagesTest::COSTS];
        $m1 = $this->ask($in + self::AP);
        $r = $this->ask($in + ['p14a' => ['ap_ct' => 9.52, 'install_eur' => 900]]);
        $hp = self::row($r, 'invested', 'heat_pump');
        self::assertSame(['module2', true, 900.0], [$hp['module'], $hp['module2_counted'], $hp['install_eur']]);
        self::assertGreaterThan(151.40, $hp['amount_eur']);
        self::assertEqualsWithDelta(-$hp['amount_eur'], $r['stages']['invested']['eur_year'] - $m1['stages']['invested']['eur_year'] - 151.40, 0.01);
        self::assertContains(['key' => 'p14a', 'eur' => 900.0], $r['money']['items']);
        self::assertSame(round($m1['money']['net_eur'] + 900, 2), $r['money']['net_eur']);
        // Modul 1 als Wahl trotz Umbau
        $forced = $this->ask($in + ['p14a' => ['ap_ct' => 9.52, 'install_eur' => 900, 'module' => 'module1']]);
        self::assertSame($m1['stages']['invested']['eur_year'], $forced['stages']['invested']['eur_year']);
        self::assertNotContains('p14a', array_column($forced['money']['items'], 'key'));
        // Modul 2 als Wahl ohne Umbau: gerechnet, aber das Geld ist offen
        $open = $this->ask($in + ['p14a' => ['ap_ct' => 9.52, 'module' => 'module2']]);
        self::assertSame($r['stages']['invested']['eur_year'], $open['stages']['invested']['eur_year']);
        self::assertSame('costs_open', $open['money']['reason_code']);
        self::assertContains('p14a_install_eur', array_column($open['missing'], 'key'));
    }

    /** F3 A: Modul 1 gilt je Marktlokation — E-Auto (Schritt „E-Auto“) und neue Wärmepumpe zusammen bekommen 151,40 € nur einmal. */
    public function testModule1OncePerMarketLocation(): void
    {
        $this->load('eigenheim-klassisch');
        $car = ['ev' => ['km' => 12000, 'kwh_per_100km' => 18]];
        $in = self::GAS + $car + ['invest' => ['heating' => 'heat_pump', 'surface_new' => 'large']];
        $without = $this->ask($in);
        $r = $this->ask($in + self::AP);
        self::assertSame(151.4, self::row($r, 'reference', 'ev')['amount_eur']);
        self::assertEqualsWithDelta(-151.40, $r['stages']['reference']['eur_year'] - $without['stages']['reference']['eur_year'], 0.005);
        $hp = self::row($r, 'invested', 'heat_pump');
        self::assertSame([true, 0.0, 'module1'], [$hp['module1_shared'], $hp['amount_eur'], $hp['module']]);
        self::assertEqualsWithDelta(-151.40, $r['stages']['invested']['eur_year'] - $without['stages']['invested']['eur_year'], 0.005, 'nur einmal');
        self::assertArrayNotHasKey('p14a_new', self::steps($r), 'kein Schritt ohne Betrag');
    }

    /**
     * F4 A: „§ 14a anmelden“ in Stufe 2 für die Wallbox in „Eigenheim modern“: Modul 1 = 152,40 €, dieselben Zahlen wie die Karte
     * (Netzbezug aus den Viertelstunden, Modul 2 in der Kaskade nur zum Vergleich). Standardmäßig aus auf dem Server, an in der Seite.
     */
    public function testLeverSameNumbersAsTheCard(): void
    {
        $this->load('eigenheim-modern');
        $off = $this->ask(['saving' => ['standby_watt' => 30]]);
        self::assertArrayNotHasKey('p14a', self::steps($off));
        self::assertSame([['id' => 'm_strom_wallbox', 'role' => 'ev_charger', 'own_point' => false, 'estimated' => false]],
            array_map(fn($d) => array_intersect_key($d, ['id' => 1, 'role' => 1, 'own_point' => 1, 'estimated' => 1]), $off['p14a']['lever_devices']));
        $r = $this->ask(['saving' => ['standby_watt' => 30, 'p14a' => true]]);
        self::assertSame(-152.4, self::steps($r)['p14a']['eur_year']);
        self::assertEqualsWithDelta(-152.40, $r['stages']['saved']['eur_year'] - $off['stages']['saved']['eur_year'], 0.005);
        $w = self::row($r, 'saved', 'lever');
        $card = $this->p14->evaluate(['device_id' => 'm_strom_wallbox'], self::TODAY)['result'];
        self::assertSame(['module1', 152.4, $card['module1_total_eur'], 2148.2, $card['kwh'], $card['module2_total_eur'], 'intervals'],
            [$w['module'], $w['amount_eur'], $w['module1_eur'], $w['kwh'], $w['result']['kwh'], $w['module2_eur'], $w['kwh_basis']]);
        self::assertSame($card['ap_ct'], $r['p14a']['ap_ct']);
        self::assertSame('house', $r['p14a']['ap_origin']);
        $v = array_column($r['values'], null, 'key')['p14a_ap_ct'];
        self::assertSame(['house', 9.653, 152.4], [$v['origin'], $v['value'], $v['detail']['module1_eur']]);
        // Lead F6: woher der Preis kommt, mit dem Namen des Vertrags (erfunden, Beispielhaushalt), auf der Seite und im Rechenweg
        self::assertSame('Nordring Wärme 24', $r['p14a']['module1_contract']['label']);
        $way = array_column($r['steps'], null, 'key')['p14a']['values']['p14a'][0];
        self::assertSame(['module1', 'Nordring Wärme 24', 'Wärmepumpe'], [$way['ap_source'], $way['ap_contract'], $way['ap_meter']]);
        // Lead W4 Runde 2: Modul 3 und der dynamische Tarif nur für das Gerät stehen auch beim Hebel unter „nicht enthalten“
        self::assertContains('p14a_module3', $r['not_included']);
        self::assertContains('p14a_dynamic', $r['not_included']);
        self::assertNotContains('p14a_dynamic', $off['not_included'], 'ohne Hebel kein Satz');
        // der Posten zählt in der Gruppe Strom (Preisentwicklung wie Strom, K4 „Wie sicher ist das?“)
        self::assertStringStartsWith('strom', ScenarioStages::P14A_KEY);
        // die Wärmepumpe hat schon Modul 1 am eigenen Zählpunkt: kein Hebel für sie
        self::assertNotContains('m_strom_waermepumpe', array_column($r['p14a']['lever_devices'], 'id'));
    }

    /**
     * Lead Runde 2 A: Modul 1 an einem eigenen Zählpunkt mit wenig Netzbezug (Tenor 1.c, Netzentgelt nicht unter 0) zählt wie die
     * Karte voll; der Rechenweg trägt den Hinweis der Karte (`module1_floor_possible`), Seite und Bericht nennen ihn.
     * Schaufenster: Wärmepumpe am eigenen Zählpunkt, 793,1 kWh im Normaljahr, 9,52 ct × 793,1 = 75,50 € < 151,40 €.
     */
    public function testModule1FloorAtASmallOwnPointLikeTheCard(): void
    {
        $this->load('showcase');
        $r = $this->ask(['heat' => ['utility' => 'gas'], 'saving' => ['p14a' => true]] + self::AP);
        $own = array_values(array_filter(array_column($r['steps'], null, 'key')['p14a']['values']['p14a'], fn($d) => $d['own_point']))[0];
        self::assertSame(['module1', 151.4, 793.1], [$own['module'], $own['amount_eur'], $own['kwh']]);
        self::assertContains('module1_floor_possible', $own['flags']);
        self::assertLessThan(151.4, 0.0952 * $own['kwh'], 'Arbeitspreis × Netzbezug liegt unter dem Betrag von Modul 1');
    }

    /** Punkt 6 in der Werkstatt: die geschätzte Wärmepumpe (Heizung mit Strom, kein Zähler) trägt den Hebel; Modul 1 am Haushalt. */
    public function testLeverForAnEstimatedHeatPump(): void
    {
        $this->load('mieterin', ['waerme_energietraeger' => 'strom', 'setup_equipment' => ['heat_pump'], 'active_utilities' => ['strom', 'wasser']]);
        $off = $this->ask(['saving' => ['room_delta' => -1]]);
        $r = $this->ask(['saving' => ['room_delta' => -1, 'p14a' => true]] + self::AP);
        $d = self::row($r, 'saved', 'lever');
        self::assertSame(['estimate:m_strom_wohnung', 'estimate', 'module1', 151.4], [$d['id'], $d['kwh_basis'], $d['module'], $d['amount_eur']]);
        self::assertEqualsWithDelta(-151.40, $r['stages']['saved']['eur_year'] - $off['stages']['saved']['eur_year'], 0.005);
    }

    /** Lead F6 A: Mit Modul 2 schaltet ein neuer Hybrid „immer das Günstigere“ mit dem billigeren Strom öfter auf die Wärmepumpe. */
    public function testHybridSwitchesEarlierWithModule2(): void
    {
        $this->load('eigenheim-klassisch');
        $in = self::GAS + ['invest' => ['heating' => 'hybrid', 'hybrid_mode' => 'cheapest'], 'costs' => ScenarioStagesTest::COSTS];
        $m1 = self::row($this->ask($in + ['p14a' => ['ap_ct' => 9.52, 'module' => 'module1']]), 'invested', 'heat_pump');
        $m2r = $this->ask($in + ['p14a' => ['ap_ct' => 9.52, 'module' => 'module2', 'install_eur' => 900]]);
        $m2 = self::row($m2r, 'invested', 'heat_pump');
        self::assertSame('module2', $m2['module']);
        self::assertGreaterThan($m1['kwh'] + 1.0, $m2['kwh'], 'mehr Strom der Wärmepumpe, weniger Gas');
        // der Betrag rechnet mit dem Strom des zweiten Durchgangs: (d + u) × Netzbezug − K
        self::assertEqualsWithDelta(round(self::DPU * $m2['kwh'] - (float)$m2['result']['extra_cost_eur'], 2), $m2['amount_eur'], 0.01);
        // v3.15.0 (tf) — Modul 2 nicht gewählt, sondern nach dem Betrag (`best`): Erst der erste Durchgang sagt, dass Modul 2
        // gewinnt, der zweite läuft danach (ScenarioStages::yearOf nach p14aYear). Gewählt geht er seit k7b früher
        // (module2Again), der Weg nach dem Betrag war ungeprüft. Erfundener hoher Netz-Arbeitspreis 60 ct, damit Modul 2 im
        // ersten Durchgang klar gewinnt (2.261 kWh: rund 122 € vor Modul 1, Grenze bei rund 1.940 kWh; bei 40 ct wären es 0,81 €)
        $big = self::GAS + ['invest' => ['heating' => 'hybrid', 'hybrid_mode' => 'cheapest', 'surface_new' => 'large'], 'costs' => ScenarioStagesTest::COSTS];
        $first = self::row($this->ask($big + ['p14a' => ['ap_ct' => 60.0, 'install_eur' => 900, 'module' => 'module1']]), 'invested', 'heat_pump');
        $best = self::row($this->ask($big + ['p14a' => ['ap_ct' => 60.0, 'install_eur' => 900]]), 'invested', 'heat_pump');
        $chosen = self::row($this->ask($big + ['p14a' => ['ap_ct' => 60.0, 'install_eur' => 900, 'module' => 'module2']]), 'invested', 'heat_pump');
        self::assertGreaterThan(50.0, $first['module2_more_eur'], 'Vorbedingung: Modul 2 gewinnt den ersten Durchgang mit Abstand');
        self::assertSame('module2', $best['module'], 'nach dem Betrag gewinnt Modul 2');
        self::assertGreaterThan($first['kwh'] + 1.0, $best['kwh'], 'nach dem Betrag: mehr Strom der Wärmepumpe (zweiter Durchgang)');
        self::assertSame([$chosen['kwh'], $chosen['amount_eur']], [$best['kwh'], $best['amount_eur']], 'derselbe zweite Durchgang wie mit Modul 2 gewählt');
    }

    /**
     * Punkt 1: In der Suche zählt § 14a wie jede Ersparnis, und `why[]` sagt, wenn er die Wahl entschieden hat. Alte Heizkörper
     * (eingetragen, nicht aus dem Baujahr): Die Wärmepumpe allein kostet im Jahr mehr als Gas, der Hybrid „immer das Günstigere“
     * spart etwas. Erfundene Preise: Wärmepumpe 4.500 €, Hybrid 500 €, Netz-Arbeitspreis 20 ct (hoch, damit Modul 2 für die viel
     * Strom brauchende Wärmepumpe lohnt; der Hybrid bleibt bei Modul 1, also ohne zweiten Durchgang).
     *   ohne § 14a: nur der Hybrid macht sich bezahlt → „most“ = Hybrid
     *   mit § 14a: Wärmepumpe Modul 2 (viel Strom), Hybrid Modul 1 (230 €) → „most“ = Wärmepumpe, `why[]` gegen den Hybrid mit `p14a`
     */
    public function testTheSearchSaysWhenParagraph14aDecided(): void
    {
        $this->load('eigenheim-klassisch');
        $costs = ['heat_pump_eur' => 4500.0, 'hybrid_eur' => 500.0] + ScenarioStagesTest::COSTS;
        $p14 = ['p14a' => ['ap_ct' => 20.0, 'install_eur' => 0]];
        $q = self::GAS + ['costs' => $costs, 'search' => ['budget_eur' => 60000, 'allow' => ['heat_pump' => true, 'hybrid' => true]]];
        $most = fn(array $r): array => array_values(array_filter($r['search']['proposals'], fn($p) => in_array('most', $p['tags'], true)))[0];
        $without = $most($this->ask($q));
        self::assertSame('hybrid', $without['choice']['heating']);
        foreach ($without['why'] as $w) self::assertArrayNotHasKey('p14a', $w, 'ohne § 14a kein Feld');
        $r = $this->ask($q + $p14);
        $with = $most($r);
        self::assertSame('heat_pump', $with['choice']['heating'], '§ 14a dreht die Wahl');
        $why = array_values(array_filter($with['why'], fn($w) => $w['criterion'] === 'most' && $w['group'] === 'heating' && $w['other']['heating'] === 'hybrid'))[0];
        self::assertSame(['less_plus', true], [$why['reason_code'], $why['p14a'] ?? false]);
        // die Beträge der Suche sind die der einzelnen Rechnung (dieselbe Kombination)
        $single = $this->ask(self::GAS + $p14 + ['invest' => ['heating' => 'heat_pump'], 'costs' => $costs]);
        self::assertSame($single['money']['plus_eur'], $with['plus_eur']);
        self::assertSame('module2', self::row($single, 'invested', 'heat_pump')['module']);
    }

    /** K4 „Wie sicher ist das?“ rechnet § 14a mit: in den Stützstellen in der Gruppe Strom (Preisentwicklung wie Strom). */
    public function testTheUncertaintyNodesCarryParagraph14aAsPower(): void
    {
        $this->load('eigenheim-klassisch');
        $in = self::GAS + ['costs' => ScenarioStagesTest::COSTS];
        $choice = [['heating' => 'heat_pump', 'surface_new' => 'large']];
        $over = fn(array $more): array => $this->st->uncertaintyNodes($in + $more, $choice, [[]], self::TODAY)['nodes'][0][0]['over'];
        $a = $over([]); $b = $over(self::AP);
        self::assertEqualsWithDelta(-151.40, $b[1]['power'] - $a[1]['power'], 0.005);
        self::assertSame([$a[1]['fuel'], $a[1]['water'], $a[0]], [$b[1]['fuel'], $b[1]['water'], $b[0]]);
    }

    /** Ohne Wärmepumpe oder Wallbox ändert § 14a nichts (Auftrag „Beleg“). */
    public function testNothingChangesWithoutHeatPumpOrWallbox(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(self::GAS + self::AP + ['saving' => ['room_delta' => -1, 'p14a' => true], 'invest' => ['pv_kwp' => 5, 'feed_in_ct' => 7.5]]);
        self::assertNull($r['p14a']);
        self::assertNotContains('strom_p14a', array_column($r['carriers'], 'key'));
        // der Hebel wirkt nur, wo es geht, ohne Hinweis (die Seite schickt ihn mit seiner Vorgabe „an“ für jedes Haus)
        self::assertNotContains('lever_without_meter', array_column($r['warnings'], 'code'));
        self::assertSame($this->ask(self::GAS + ['saving' => ['room_delta' => -1], 'invest' => ['pv_kwp' => 5, 'feed_in_ct' => 7.5]])['stages'], $r['stages']);
    }
}
