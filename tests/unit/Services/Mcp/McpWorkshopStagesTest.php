<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\Mcp\Tools\WorkshopStagesTool;
use Energietracker\Services\ScenarioStages;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (K1-2, Punkt 8, E11: lesend) — `get_workshop_stages`: dieselben Zahlen wie `POST /api/forecast/scenario/stages`
 * (ScenarioStages::compute), jede Zahl mit Herkunft, auch mit einem Schlüssel, der nur lesen darf. Die Heizung darf als Alias
 * oder Kennung genannt sein; ungültige Eingaben sind ein Fehler mit Code, kein stilles Ergebnis.
 */
#[CoversClass(WorkshopStagesTool::class)]
final class McpWorkshopStagesTest extends McpReadTestCase
{
    private const DAY = '2026-06-10';

    private function load(): void
    {
        $this->persona('eigenheim-klassisch');
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testTheFiguresAreThoseOfTheStages(): void
    {
        $this->load();
        $in = ['heat' => ['surface' => 'old'], 'saving' => ['room_delta' => -1, 'hot_water_pct' => 10],
               'invest' => ['heating' => 'hybrid', 'pv_kwp' => 6, 'feed_in_ct' => 7.5], 'costs' => ['hybrid_eur' => 12000]];
        $r = $this->buildService(ScenarioStages::class)->compute($in, self::DAY);
        $out = $this->callTool('get_workshop_stages', $in + ['heat' => ['utility' => 'gas', 'meter' => 'm_gas_haus', 'surface' => 'old']], $this->context('mcp', self::DAY));
        self::assertTrue($out['valid']);
        foreach (['today', 'saved', 'invested'] as $k) {
            self::assertSame(round((float)$r['stages'][$k]['eur_year'], 2), $out['stages'][$k]['cost_year']['value'], $k);
            self::assertSame('estimated', $out['stages'][$k]['cost_year']['basis']);
        }
        $steps = array_column(array_filter($r['stairs'], fn($x) => $x['kind'] === 'step'), 'eur_year', 'key');
        self::assertSame(array_keys($steps), array_column($out['steps'], 'key'));
        self::assertSame(array_values($steps), array_map(fn($x) => $x['change_year']['value'], $out['steps']));
        self::assertSame(round((float)$r['money']['saving_eur_year'], 2), $out['money']['saving_year']['value']);
        self::assertSame((float)round($r['solar']['yield_kwh']), $out['solar']['yield']['value']);
        self::assertSame('hybrid_cheapest', $out['heating']['chosen']['key']);
        $this->assertEveryNumberHasProvenance($out);
        // Werte mit Herkunft: gemessen, eingegeben, angenommen; offene stehen unter `missing`
        self::assertContains('entered', array_column(array_column($out['values'], 'value'), 'basis'));
        self::assertContains('assumed', array_column(array_column($out['values'], 'value'), 'basis'));
        self::assertSame(array_values(array_unique(array_column($r['missing'], 'key'))), $out['missing'] ?? []);
    }

    /**
     * v3.15.0 (eeg2, E72, E11 lesend) — Rechnung am 15.12.2026 (Inbetriebnahme 01.01.2027): Die Vergütung der neuen PV kommt als
     * Wert mit Herkunft „gesetzlich“ und Quelle „EEG 2027“ (7,00 ct), die KI liest den Hinweis auf § 104, die Zahlen sind die der
     * Werkstatt. Ohne PV in der Rechnung steht der Wert nicht in `values` (nicht gerechnet).
     */
    public function testTheFeedInSuggestionOfEeg2027ReachesTheAi(): void
    {
        $this->load();
        $day = '2026-12-15';
        $in = ['heat' => ['surface' => 'old'], 'invest' => ['pv_kwp' => 8, 'pv_yield_per_kwp' => 1000]];
        $r = $this->buildService(ScenarioStages::class)->compute($in, $day);
        $out = $this->callTool('get_workshop_stages', $in + ['heat' => ['utility' => 'gas', 'meter' => 'm_gas_haus', 'surface' => 'old']], $this->context('mcp', $day));
        self::assertTrue($out['valid']);
        $v = array_values(array_filter($out['values'], fn($x) => $x['key'] === 'feed_in_ct'));
        self::assertSame([7.0, 'law', 'EEG 2027'], [$v[0]['value']['value'] ?? null, $v[0]['value']['basis'] ?? null, $v[0]['source'] ?? null]);
        self::assertContains('eeg2027_state_aid', $out['warnings']);
        self::assertSame(round((float)$r['stages']['invested']['eur_year'], 2), $out['stages']['invested']['cost_year']['value']);
        $this->assertEveryNumberHasProvenance($out);
        $none = $this->callTool('get_workshop_stages', ['heat' => ['utility' => 'gas', 'meter' => 'm_gas_haus', 'surface' => 'old']], $this->context('mcp', $day));
        self::assertSame([], array_values(array_filter($none['values'], fn($x) => $x['key'] === 'feed_in_ct')), 'ohne PV nicht gerechnet');
    }

    /**
     * v3.15.0 (W4, Punkt 5) — § 14a: dieselben Zahlen wie die Werkstatt, mit Herkunft. Gas-Haus, neue Wärmepumpe, E-Auto,
     * Netz-Arbeitspreis 9,52 ct eingetragen: Modul 1 = 151,40 € einmal (beim E-Auto), die Wärmepumpe teilt es.
     */
    public function testParagraph14aWithProvenance(): void
    {
        $this->load();
        $in = ['heat' => ['surface' => 'old'], 'ev' => ['km' => 12000, 'kwh_per_100km' => 18], 'invest' => ['heating' => 'heat_pump'], 'p14a' => ['ap_ct' => 9.52]];
        $r = $this->buildService(ScenarioStages::class)->compute($in, self::DAY);
        $out = $this->callTool('get_workshop_stages', $in, $this->context('mcp', self::DAY));
        self::assertSame(['value' => 9.52, 'basis' => 'entered'], array_intersect_key($out['p14a']['ap_ct'], ['value' => 1, 'basis' => 1]));
        $ev = array_values(array_filter($out['p14a']['devices'], fn($d) => $d['device'] === 'new_wallbox'))[0];
        self::assertSame(['reference', 'module1', 151.4, 'estimated'], [$ev['stage'], $ev['module'], $ev['saving_year']['value'], $ev['saving_year']['basis']]);
        $hp = array_values(array_filter($out['p14a']['devices'], fn($d) => $d['device'] === 'new_heat_pump'))[0];
        $row = array_values(array_filter($r['p14a']['invested']['devices'], fn($d) => $d['kind'] === 'heat_pump'))[0];
        self::assertSame([true, 0.0, round((float)$row['kwh'])], [$hp['module1_shared'], $hp['saving_year']['value'], $hp['grid_kwh']['value']]);
        self::assertSame(array_column(array_filter($r['stairs'], fn($x) => $x['kind'] === 'step'), 'key'), array_column($out['steps'], 'key'));
        self::assertContains('p14a_module3', $out['not_included']);
        $this->assertEveryNumberHasProvenance($out);
        // ohne Arbeitspreis: offen unter `missing`
        $open = $this->callTool('get_workshop_stages', array_diff_key($in, ['p14a' => 1]), $this->context('mcp', self::DAY));
        self::assertContains('p14a_ap_ct', $open['missing']);
        self::assertArrayNotHasKey('ap_ct', $open['p14a'] ?? []);
    }

    /** v3.15.1 (#144) — ein Kredit über 20 Jahre hinaus: Die KI liest die Restschuld neben dem Plus, das sie schon abzieht; sonst fehlt sie. */
    public function testTheRemainingDebtOfALongLoan(): void
    {
        $this->load();
        $in = ['invest' => ['pv_kwp' => 6, 'feed_in_ct' => 7.5], 'costs' => ['pv_eur_per_kwp' => 1400], 'money' => ['mode' => 'loan', 'loan_interest_pct' => 4.5, 'loan_years' => 30]];
        $m = $this->buildService(ScenarioStages::class)->compute($in, self::DAY)['money'];
        $out = $this->callTool('get_workshop_stages', $in, $this->context('mcp', self::DAY));
        self::assertGreaterThan(2000.0, $m['rest_debt_eur']);
        self::assertSame([$m['rest_debt_eur'], $m['plus_eur']], [$out['money']['rest_debt']['value'], $out['money']['plus_at_end']['value']]);
        $this->assertEveryNumberHasProvenance($out);
        $in['money']['loan_years'] = 20;
        self::assertArrayNotHasKey('rest_debt', $this->callTool('get_workshop_stages', $in, $this->context('mcp', self::DAY))['money']);
    }

    /**
     * v3.15.0 (co2w, E90, Punkt 5) — CO₂-Preis ab einem Jahr: Wert und Herkunft (aus den Einstellungen, eigener Wert), der Aufschlag
     * je kWh und „davon“ im Jahr wie die Werkstatt. Ohne Preis fehlt das Feld, und die Werte nennen ihn nicht (offen, wahlfrei).
     */
    public function testTheCo2ScenarioWithItsOrigin(): void
    {
        $this->load();
        $in = ['heat' => ['surface' => 'old'], 'invest' => ['heating' => 'heat_pump'], 'costs' => ['heat_pump_eur' => 28000]];
        $off = $this->callTool('get_workshop_stages', $in, $this->context('mcp', self::DAY));
        self::assertArrayNotHasKey('co2_scenario', $off);
        self::assertSame([], array_filter(array_column($off['values'], 'key'), fn($k) => str_starts_with($k, 'co2_scenario')));
        self::assertNotContains('co2_scenario_eur_t', $off['missing'] ?? [], 'wahlfrei, fehlt nicht');
        $this->settings->set(['co2_price_scenario_eur_t' => 150]);
        $r = $this->buildService(ScenarioStages::class)->compute($in, self::DAY);
        $out = $this->callTool('get_workshop_stages', $in, $this->context('mcp', self::DAY));
        $c = $out['co2_scenario'];
        self::assertSame([150.0, 'entered', 2028.0, 'assumed', 'settings', 'default'], [$c['price']['value'], $c['price']['basis'], $c['from']['value'], $c['from']['basis'], $c['origin'], $c['from_origin']]);
        self::assertSame($r['co2_scenario']['ct_per_kwh']['gas'], $c['surcharge']['gas']['value']);
        self::assertSame([$r['money']['co2']['reference_eur_year'], $r['money']['co2']['with_eur_year']], [$c['reference_year']['value'], $c['with_year']['value']]);
        $v = array_column($out['values'], null, 'key');
        self::assertSame([150.0, 'entered'], [$v['co2_scenario_eur_t']['value']['value'], $v['co2_scenario_eur_t']['value']['basis']]);
        $this->assertEveryNumberHasProvenance($out);
        // ein eigener Wert gilt nur für diese Rechnung
        $own = $this->callTool('get_workshop_stages', $in + ['money' => ['co2_scenario_eur_t' => 200, 'co2_scenario_from' => 2030]], $this->context('mcp', self::DAY));
        self::assertSame([200.0, 2030.0, 'entered', 'entered'], [$own['co2_scenario']['price']['value'], $own['co2_scenario']['from']['value'], $own['co2_scenario']['origin'], $own['co2_scenario']['from_origin']]);
        self::assertEquals(150, $this->settings->get('co2_price_scenario_eur_t'));
    }

    public function testSearchProposalsAndBadInput(): void
    {
        $this->load();
        $out = $this->callTool('get_workshop_stages', ['heat' => ['surface' => 'old'], 'invest' => ['feed_in_ct' => 7.5],
            'search' => ['budget_eur' => 25000, 'allow' => ['pv' => true, 'battery' => true, 'pv_max_kwp' => 6]]], $this->context('mcp', self::DAY));
        self::assertNotSame([], $out['proposals']);
        foreach ($out['proposals'] as $p) {
            self::assertNotSame([], $p['tags']);
            self::assertSame('kWp', $p['choice']['pv_kwp']['unit'] ?? 'kWp');
        }
        $this->assertEveryNumberHasProvenance($out);
        self::assertArrayNotHasKey('search_coarse', $out, 'vollständig gesucht: kein Hinweis');
        self::assertNotContains('search_coarse', $out['warnings'] ?? []);
        // v3.15.0 (k7b, L-K7b2) — grob, dann fein gesucht (mehr als 400 Kombinationen): die KI erfährt Schritt, gerechnete und alle
        // möglichen Kombinationen wie die Seite (Satz unter „Womit gerechnet ist“)
        $costs = ['heat_pump_eur' => 28000, 'hybrid_eur' => 12000, 'surface_eur' => 6000, 'roof_eur' => 20000, 'pv_eur_per_kwp' => 1500, 'battery_eur_per_kwh' => 600];
        $big = $this->callTool('get_workshop_stages', ['heat' => ['surface' => 'old'], 'invest' => ['feed_in_ct' => 7.5, 'roof_heat_pct' => 15], 'costs' => $costs,
            'search' => ['budget_eur' => 60000, 'allow' => ['heat_pump' => true, 'hybrid' => true, 'surface' => true, 'pv' => true, 'battery' => true, 'roof' => true, 'pv_max_kwp' => 20]]],
            $this->context('mcp', self::DAY));
        self::assertSame([(float)\Energietracker\Services\ScenarioStages::SEARCH_COARSE_KWP, 'kWp'], [$big['search_coarse']['step']['value'], $big['search_coarse']['step']['unit']]);
        self::assertGreaterThan(400, $big['search_coarse']['of']['value']);
        self::assertLessThan($big['search_coarse']['of']['value'], $big['search_coarse']['calculated']['value']);
        self::assertContains('search_coarse', $big['warnings'], 'Hinweis wie auf der Seite');
        $this->assertEveryNumberHasProvenance($big);
        // zu großes Balkonkraftwerk: Fehler mit Code (§ 8 Abs. 5a EEG aus dem Länderkern)
        $err = $this->callToolError('get_workshop_stages', ['invest' => ['plug_kwp' => 2.5]], $this->context('mcp', self::DAY));
        self::assertSame('errors.forecast.paramInvalid', $err['code'] ?? null, (string)json_encode($err));
    }
}
