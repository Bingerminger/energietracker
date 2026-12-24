<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\Mcp\Tool;
use Energietracker\Services\Mcp\ToolRegistry;
use Energietracker\Services\ScenarioHousehold;

/**
 * v3.15.0 (W1, E11: lesend) — `run_house_scenario`: die KI liest die Haushaltsrechnung. Das Werkzeug ist lesend,
 * ändert keine Datei und nennt dieselben Zahlen wie `POST /api/forecast/scenario/household` am selben Tag.
 */
final class McpHouseholdScenarioTest extends McpReadTestCase
{
    /** Alle Dateien des Datenordners mit Prüfsumme (ein lesendes Werkzeug ändert keine). @return array<string,string> */
    private function files(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dataDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $out[substr($f->getPathname(), strlen($this->dataDir))] = (string)md5_file($f->getPathname());
        ksort($out);
        return $out;
    }

    public function testTheAiReadsTheWholeHouseAndChangesNothing(): void
    {
        $this->persona('eigenheim-klassisch');
        $gas = null;
        foreach ($this->meters->list('gas') as $m) if ($this->readings->list('gas', (string)$m['id']) !== []) { $gas = (string)$m['id']; break; }
        self::assertNotNull($gas, 'Gas-Haus mit Ablesungen');
        $args = ['heat' => ['utility' => 'gas', 'meter' => $gas, 'replace' => ['to' => 'heat_pump', 'invest_eur' => 24000, 'subsidy_eur' => 12000]]];

        $tool = (new ToolRegistry($this->mcpServices()))->get('run_house_scenario');
        self::assertNotNull($tool);
        self::assertSame(Tool::READ, $tool->scope);
        self::assertTrue($tool->annotations['readOnlyHint']);

        $before = $this->files();
        $ctx = $this->context('mcp', self::DEMO_TODAY);
        $out = $this->callTool('run_house_scenario', $args, $ctx);
        self::assertSame($before, $this->files(), 'lesend: keine Datei geändert');

        self::assertSame([true, 'household', 'normal_year'], [$out['valid'], $out['form'], $out['basis']]);
        $svc = $this->svc(ScenarioHousehold::class)->compute(['heat' => ['utility' => 'gas', 'meter_id' => $gas] + ['replace' => $args['heat']['replace']]],
            self::DEMO_TODAY);
        self::assertSame($svc['totals']['delta']['eur'], $out['totals']['delta']['cost']['value'], 'dieselbe Differenz wie der Endpunkt');
        self::assertSame($svc['load']['hp_kwh'], $out['load']['heat_pump']['value']);
        self::assertSame(['gas', 'strom'], array_slice(array_column($out['carriers'], 'utility'), 0, 2));
        self::assertSame('entered', $out['invest']['basis']);
        self::assertSame(12000.0, $out['invest']['value']);
        // Annahmen: Beispielwerte heißen „assumed“, der Feldtest kommt mit Quelle
        $a = array_column($out['assumptions'], null, 'key');
        self::assertSame(['example', 'assumed'], [$a['jaz']['origin'], $a['jaz']['basis']]);
        self::assertSame([3.4, [2.6, 4.9]], [$a['jaz_field_test']['value']['value'], $a['jaz_field_test']['value']['range']]);
        self::assertSame('de.ise.wp_qs_bestand', $a['jaz_field_test']['source']);
        $this->assertEveryNumberHasProvenance($out, self::EXEMPT);

        // Stufe 2 — neue PV aus dem Angebot: ohne Einstrahlung im Normal ein Grund, mit dem Normal der Beispieldaten gerechnet
        $pvNew = $args + ['pv' => ['new' => ['yield_kwh' => 6000, 'self_use_pct_low' => 25, 'self_use_pct_high' => 40, 'feed_in_ct' => 7]]];
        self::assertSame('pv_new_no_radiation', $this->callTool('run_house_scenario', $pvNew, $ctx)['reason']);
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $o = $this->callTool('run_house_scenario', $pvNew, $ctx);
        self::assertTrue($o['valid']);
        self::assertSame(['value' => 6000.0, 'basis' => 'entered'], array_intersect_key($o['load']['pv_new'], ['value' => 1, 'basis' => 1]));
        self::assertCount(2, $o['load']['pv_new_self_use']['range'] ?? []);
        self::assertContains('pv_yield', array_column($o['sensitivity'], 'key'));
        self::assertContains('pv_new_negative_prices', $o['warnings']);
        $this->assertEveryNumberHasProvenance($o, self::EXEMPT);

        // § 14a ist vorbereitet, aber noch nicht gerechnet; ungültige Eingaben sind ein Fehler der Werkzeug-Eingabe
        $p = $this->callTool('run_house_scenario', $args + ['power' => ['supply' => 'p14a_m2']], $ctx);
        self::assertSame([false, 'supply_pending'], [$p['valid'], $p['reason']]);
        $args['heat']['replace']['jaz'] = 12;
        self::assertSame('errors.mcp.invalidArguments', $this->callToolError('run_house_scenario', $args, $ctx)['code']);
        self::assertSame('errors.mcp.meterNotFound', $this->callToolError('run_house_scenario',
            ['heat' => ['utility' => 'gas', 'meter' => 'gibtsnicht']], $ctx)['code']);
    }

    /**
     * E72 (EEG 2027, E11: lesend) — die KI gibt die Wahl „Smart Meter“ der neuen PV mit (`yes`, `no`, `open`). Vor 2027 in
     * Betrieb (Rechnung im Juni 2026: Inbetriebnahme am 01.07.2026) gilt das alte Recht: dieselben Zahlen für jede Wahl, kein
     * Hinweis. Ab Inbetriebnahme 2027 (Rechnung im Dezember 2026) wirkt die Grenze ohne Smart Meter, und die KI liest den
     * Hinweis `eeg2027_state_aid` (§ 104). Eine andere Wahl ist ein Fehler der Werkzeug-Eingabe. Das Werkzeug bleibt lesend.
     */
    public function testTheSmartMeterChoiceReachesTheHouseholdCalculation(): void
    {
        $this->persona('eigenheim-klassisch');
        $gas = null;
        foreach ($this->meters->list('gas') as $m) if ($this->readings->list('gas', (string)$m['id']) !== []) { $gas = (string)$m['id']; break; }
        self::assertNotNull($gas);
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $ctx = $this->context('mcp', self::DEMO_TODAY);
        $args = fn(array $extra): array => ['heat' => ['utility' => 'gas', 'meter' => $gas, 'replace' => ['to' => 'heat_pump', 'invest_eur' => 24000]],
            'pv' => ['new' => ['yield_kwh' => 6000, 'kwp' => 7, 'self_use_pct_low' => 25, 'self_use_pct_high' => 40, 'feed_in_ct' => 7] + $extra]];
        $tool = (new ToolRegistry($this->mcpServices()))->get('run_house_scenario');
        self::assertSame(['yes', 'no', 'open'], $tool->inputSchema['properties']['pv']['properties']['new']['properties']['smart_meter']['enum'] ?? null);

        $before = $this->files();
        $plain = $this->callTool('run_house_scenario', $args([]), $ctx);
        self::assertTrue($plain['valid']);
        self::assertNotContains('eeg2027_pending', $plain['warnings']);
        self::assertNotContains('eeg2027_state_aid', $plain['warnings']);
        foreach (['yes', 'no', 'open'] as $sm) {
            $o = $this->callTool('run_house_scenario', $args(['smart_meter' => $sm]), $ctx);
            self::assertSame($plain, $o, "$sm: Inbetriebnahme 2026, altes Recht: dieselbe Antwort");
        }
        // Inbetriebnahme 01.01.2027: die Grenze ohne Smart Meter wirkt, mit Smart Meter (7 kWp) nicht; der Hinweis auf § 104
        $dec = $this->context('mcp', '2026-12-15');
        $yes = $this->callTool('run_house_scenario', $args(['smart_meter' => 'yes']), $dec);
        $no = $this->callTool('run_house_scenario', $args(['smart_meter' => 'no']), $dec);
        self::assertTrue($yes['valid'] && $no['valid']);
        self::assertContains('eeg2027_state_aid', $yes['warnings']);
        self::assertNotSame($yes, $no, 'ohne Smart Meter gekappt');
        // Paket eeg F9: die Grenze mit `applies` und dem im schlimmsten Fall abgeschnittenen Wert, mit Herkunft
        self::assertSame(['always', 0.5, 'law', 'de.eeg.9.2'], [$no['feed_in_cap']['applies'], $no['feed_in_cap']['share']['value'],
            $no['feed_in_cap']['share']['basis'], $no['feed_in_cap']['source']]);
        self::assertGreaterThan(0.0, $no['feed_in_cap']['curtailed_max']['value']);
        self::assertSame(['none', 0.0], [$yes['feed_in_cap']['applies'], $yes['feed_in_cap']['curtailed_max']['value']]);
        self::assertArrayNotHasKey('feed_in_cap', $plain, 'Inbetriebnahme 2026: keine Grenze, kein Feld');
        self::assertSame($before, $this->files(), 'lesend: keine Datei geändert');
        self::assertSame('errors.mcp.invalidArguments', $this->callToolError('run_house_scenario', $args(['smart_meter' => 'maybe']), $ctx)['code']);
    }

    /**
     * Ohne jede Anschaffung (kein `invest_eur` an Heizung, PV oder Speicher) ist `invest` null, und die Antwort erfüllt
     * ihr `outputSchema` (callTool prüft beide Fassungen). Bis v3.15 (Bau) verlangte das Schema dort ein Zahl-Objekt.
     */
    public function testWithoutAnyPurchaseTheAnswerFitsItsSchema(): void
    {
        $this->persona('eigenheim-klassisch');
        $gas = null;
        foreach ($this->meters->list('gas') as $m) if ($this->readings->list('gas', (string)$m['id']) !== []) { $gas = (string)$m['id']; break; }
        self::assertNotNull($gas);
        $ctx = $this->context('mcp', self::DEMO_TODAY);
        foreach ([[], ['heat' => ['utility' => 'gas', 'meter' => $gas, 'replace' => ['to' => 'heat_pump']]],
                  ['power' => ['ev_km' => 12000, 'ev_kwh_per_100km' => 18]]] as $args) {
            $out = $this->callTool('run_house_scenario', $args, $ctx);
            self::assertTrue($out['valid'], json_encode($args) ?: '');
            self::assertArrayHasKey('invest', $out);
            self::assertNull($out['invest'], 'keine Anschaffung: null, kein erfundener Betrag');
            self::assertNull($out['payback']['years'] ?? null, 'ohne Anschaffung nichts bezahlt zu machen');
        }
        $tool = (new ToolRegistry($this->mcpServices()))->get('run_house_scenario');
        self::assertSame(['object', 'null'], $tool->outputSchema['properties']['invest']['type']);
        self::assertSame('object', $tool->outputSchema['properties']['totals']['properties']['delta']['properties']['cost']['type'],
            'die übrigen Zahl-Objekte bleiben Pflicht-Objekte');
    }

    /**
     * Eine Rechnung für die PV (Lektion 92): Die Haushaltsrechnung nimmt dasselbe Grundjahr wie die PV-Werkstatt
     * (Viertelstunden, normale Sonne), und ein Speicher ändert den Netzbezug hier wie dort.
     */
    public function testThePvYearIsThePvWorkshopsYear(): void
    {
        $this->persona('eigenheim-modern');
        $intervals = new \Energietracker\Services\IntervalService($this->store, $this->settings);
        $pvs = new \Energietracker\Services\ScenarioPv($this->svc(\Energietracker\Services\PvSummaryService::class), $intervals, $this->meters,
            $this->settings, $this->consumption);
        $feed = $this->meters->list('pv_einspeisung')[0];
        $workshop = fn(array $in) => $this->consumption->atDate(self::DEMO_TODAY, fn() => $pvs->compute(
            \Energietracker\Services\ScenarioService::normalize(['utility' => 'pv_einspeisung', 'meter_id' => (string)$feed['id']] + $in),
            'pv_einspeisung', $feed, self::DEMO_TODAY));
        $hh = $this->svc(ScenarioHousehold::class);

        $w = $workshop([]);
        $h = $hh->compute([], self::DEMO_TODAY);
        self::assertSame($w['pv']['source'], $h['pv']['source']);
        self::assertSame($w['pv']['normal'] !== null, $h['pv']['normal_sun']);
        self::assertEqualsWithDelta($w['pv']['base']['feed_in'], $h['totals']['base']['kwh_by_carrier']['pv_einspeisung'], 0.2);

        $w5 = $workshop(['battery_kwh' => 5]);
        $h5 = $hh->compute(['battery' => ['kwh' => 5]], self::DEMO_TODAY);
        self::assertLessThan(0.0, $w5['pv']['scenario']['import'] - $w5['pv']['base']['import'], 'der Speicher spart Netzbezug');
        self::assertEqualsWithDelta($w5['pv']['scenario']['import'] - $w5['pv']['base']['import'],
            $h5['totals']['scen']['kwh_by_carrier']['strom'] - $h5['totals']['base']['kwh_by_carrier']['strom'], 0.5);
        self::assertEqualsWithDelta($w5['pv']['scenario']['feed_in'], $h5['totals']['scen']['kwh_by_carrier']['pv_einspeisung'], 0.2);
    }

    /**
     * Stufe 3 (E65, S3-F2, S3-F3) — Zins, Kapitalwert und Budget für die KI: Der Zins der Vorgabe (3 %) heißt
     * angenommen, ein genannter eingetragen; der Kapitalwert ist derselbe wie am Endpunkt; Budget und Kosten der
     * Vorschläge sind eingetragen, ihre Ersparnis geschätzt.
     */
    public function testInterestAndBudgetForTheAi(): void
    {
        $this->persona('eigenheim-klassisch');
        $gas = null;
        foreach ($this->meters->list('gas') as $m) if ($this->readings->list('gas', (string)$m['id']) !== []) { $gas = (string)$m['id']; break; }
        self::assertNotNull($gas);
        $heat = ['utility' => 'gas', 'measures' => [['id' => 'dach', 'heat_pct' => 10, 'cost_eur' => 9000]],
                 'replace' => ['to' => 'heat_pump', 'invest_eur' => 24000, 'subsidy_eur' => 12000]];
        $ctx = $this->context('mcp', self::DEMO_TODAY);
        $out = $this->callTool('run_house_scenario', ['heat' => $heat + ['meter' => $gas], 'budget_eur' => 15000], $ctx);
        $svc = $this->svc(ScenarioHousehold::class)->compute(['heat' => $heat + ['meter_id' => $gas], 'budget_eur' => 15000], self::DEMO_TODAY);
        self::assertSame(['assumed', 3.0], [$out['payback']['interest']['basis'], (float)$out['payback']['interest']['value']]);
        self::assertEqualsWithDelta($svc['payback']['npv_eur'], $out['payback']['npv']['value'], 0.01);
        self::assertSame('example', array_column($svc['assumptions'], null, 'key')['interest_pct']['origin']);
        self::assertSame('entered', $out['budget']['limit']['basis']);
        self::assertSame([['kind' => 'measure', 'id' => 'dach'], ['kind' => 'heat_pump']],
            array_map(fn($c) => array_intersect_key($c, ['kind' => 1, 'id' => 1]), $out['budget']['candidates']));
        $best = $svc['budget']['max_saving'];
        self::assertNotNull($best, 'Wärmepumpe netto 12.000 € oder Dach 9.000 € passen ins Budget');
        self::assertSame('entered', $out['budget']['max_saving']['cost']['basis']);
        self::assertSame('estimated', $out['budget']['max_saving']['saving']['basis']);
        self::assertEqualsWithDelta($best['saving_eur_year'], $out['budget']['max_saving']['saving']['value'], 0.01);
        self::assertSame(array_map(fn($c) => $c['id'] !== null ? $c['kind'] . ':' . $c['id'] : $c['kind'], $best['chosen']), $out['budget']['max_saving']['chosen']);
        $five = $this->callTool('run_house_scenario', ['heat' => $heat + ['meter' => $gas], 'prices' => ['interest_pct' => 5]], $ctx);
        self::assertSame(['entered', 5.0], [$five['payback']['interest']['basis'], (float)$five['payback']['interest']['value']]);
        self::assertArrayNotHasKey('budget', $five, 'ohne Budget kein Teil budget');
        self::assertSame('entered', array_column($this->svc(ScenarioHousehold::class)->compute(['heat' => $heat + ['meter_id' => $gas],
            'prices' => ['interest_pct' => 5]], self::DEMO_TODAY)['assumptions'], null, 'key')['interest_pct']['origin']);
    }

    /**
     * Stufe 3 (E65, S3-F1 A) — der Tagesgang an einem Haus mit Viertelstunden (Persona eigenheim-modern). E-Auto: tagsüber
     * geladen deckt die PV mehr als gleichmäßig, gleichmäßig mehr als abends und nachts. Wärmepumpe: Das Haus hat keine
     * Heizung zum Tauschen, deshalb die Gewichte direkt (pvData über Reflexion, Heizanteil 0,8): Sie folgen an den
     * meisten Tagen den gemessenen Tiefst- und Höchstwerten, im Januar trägt die Nacht mehr als der Nachmittag, und
     * jeder Monat ergibt 1.
     */
    public function testTheDayProfileOnQuarterHours(): void
    {
        $this->persona('eigenheim-modern');
        $hh = $this->svc(ScenarioHousehold::class);
        $fromPv = [];
        foreach (['night', 'even', 'day'] as $win) {
            $r = $hh->compute(['power' => ['ev_km' => 12000, 'ev_kwh_per_100km' => 18, 'ev_charging' => $win]], self::DEMO_TODAY);
            self::assertSame('intervals', $r['pv']['source']);
            $fromPv[$win] = $r['load']['from_pv_kwh'];
            self::assertSame($win, array_column($r['assumptions'], null, 'key')['ev_in_day']['value']);
        }
        self::assertGreaterThan($fromPv['even'], $fromPv['day']);
        self::assertGreaterThan($fromPv['night'], $fromPv['even']);

        // die Gradtage je Tag kommen aus dem Klimanormal (das der Beispieldaten)
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $warnings = [];
        $args = [self::DEMO_TODAY, ['m' => array_fill(1, 12, ['heat_share' => 0.8])], 15.0, &$warnings];
        $x = $this->consumption->atDate(self::DEMO_TODAY, fn() => (new \ReflectionMethod($hh, 'pvData'))->invokeArgs($hh, $args));
        self::assertTrue($x['in_day']);
        self::assertGreaterThan(200, $x['heat_days'], 'Heiztage nach dem Normal');
        self::assertGreaterThan(0.9 * $x['heat_days'], $x['curve_days'], 'die meisten Heiztage mit gemessenem Tiefst- und Höchstwert');
        $clock = (new \Energietracker\Services\IntervalService($this->store, $this->settings))->localClock((int)$x['year']);
        $night = $afternoon = 0.0; $sum = array_fill(1, 12, 0.0);
        foreach ($x['hp_w'] as $t => $w) {
            $sum[$clock['month'][$t]] += $w;
            if ($clock['month'][$t] !== 1) continue;
            if ($clock['minute'][$t] < 360) $night += $w;
            elseif ($clock['minute'][$t] >= 720 && $clock['minute'][$t] < 1080) $afternoon += $w;
        }
        self::assertGreaterThan($afternoon, $night, 'Januar: nachts kälter, mehr Wärme');
        foreach ($sum as $m => $s) self::assertEqualsWithDelta(1.0, $s, 1e-9, "Monat $m");
    }

    /**
     * Stufe 3 (S3-F1 A) — der Tagesgang durch die ganze Rechnung: Das Haus mit Viertelstunden bekommt eine erfundene
     * Gasheizung, deren Verbrauch dem gemessenen Wetter folgt (3 kWh je Heizgradtag unter 15 °C, 8 kWh je Tag Warmwasser,
     * monatlich am Ersten in m³ abgelesen, 10 kWh je m³, 10 ct). Der Tausch gegen eine Wärmepumpe rechnet dann im Tag nach
     * dem Tagesgang.
     */
    public function testTheHeatPumpCurveRunsThroughTheCalculation(): void
    {
        $this->persona('eigenheim-modern');
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $active = (array)$this->settings->get('active_utilities', []);
        $this->settings->set(['active_utilities' => array_values(array_unique([...$active, 'gas'])),
            'gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $start = (new \DateTimeImmutable(substr(self::DEMO_TODAY, 0, 7) . '-01 -36 months'))->format('Y-m-d');
        $this->store->write('gas/meters.json', [['id' => 'm_gas_test', 'name' => 'Heizraum', 'icon' => '', 'created_at' => $start, 'active' => true,
            'notes' => '', 'devices' => [['id' => 'd1', 'serial' => null, 'installed_on' => $start, 'initial_counter' => 0.0, 'removed_on' => null,
            'final_counter' => null, 'reason' => null]]]]);
        $temps = $this->consumption->dayTemperatures();
        $rows = [['id' => 'r_000', 'meter_id' => 'm_gas_test', 'date' => $start, 'counter' => 0.0, 'device_id' => 'd1', 'price_cents' => null, 'note' => '',
                  'is_estimated' => false, 'is_future' => false]];
        $c = 0.0; $i = 0;
        for ($d = new \DateTimeImmutable($start); $d < new \DateTimeImmutable(substr(self::DEMO_TODAY, 0, 7) . '-01'); $d = $d->modify('+1 day')) {
            $avg = (float)($temps[$d->format('Y-m-d')]['avg'] ?? 10.0);
            $c += 3.0 * max(0.0, 15.0 - $avg) + 8.0;
            if ($d->modify('+1 day')->format('d') === '01') {
                $i++;
                $rows[] = ['id' => sprintf('r_%03d', $i), 'meter_id' => 'm_gas_test', 'date' => $d->modify('+1 day')->format('Y-m-d'), 'counter' => round($c / 10.0, 3),
                           'device_id' => 'd1', 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            }
        }
        $this->store->write('gas/readings.json', $rows);
        $this->contracts->create('gas', ['meter_id' => 'm_gas_test', 'provider' => 'Gaswerk Musterstadt', 'tariff_name' => 'Basis', 'start' => $start, 'end' => null,
            'working_prices' => [['from' => $start, 'ct_per_kwh' => 10.0]], 'base_prices' => [['from' => $start, 'eur_per_month' => 10.0]]]);

        $r = $this->svc(ScenarioHousehold::class)->compute(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas_test', 'replace' => ['to' => 'heat_pump']]],
            self::DEMO_TODAY);
        self::assertTrue($r['valid'], (string)($r['reason_code'] ?? ''));
        self::assertSame('intervals', $r['pv']['source']);
        self::assertGreaterThan(0.0, $r['load']['hp_kwh']);
        $a = array_column($r['assumptions'], null, 'key');
        self::assertSame('temperature_curve', $a['hp_in_day']['value'] ?? null);
        self::assertSame(15, $a['hp_in_day']['warmest_hour']);
        self::assertGreaterThan(0.9 * $a['hp_in_day']['heating_days'], $a['hp_in_day']['days_with_curve']);
    }
}
