<?php
declare(strict_types=1);

namespace Energietracker\Services\Mcp\Tools;

use Energietracker\Services\HeatingPhysics;
use Energietracker\Services\Mcp\McpContext;
use Energietracker\Services\Mcp\Num;
use Energietracker\Services\Mcp\Tool;
use Energietracker\Services\Mcp\ToolGroup;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioMoney;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\Para14aService;
use Energietracker\Services\WorkshopPara14a;

/**
 * v3.15.0 (K1-2, Punkt 8, E11: lesend) — `get_workshop_stages`: die Werkstatt in drei Stufen wie
 * `POST /api/forecast/scenario/stages` (ScenarioStages::compute, schreibt nichts). Eingaben wie ScenarioStages::normalize (Grenzen
 * dort, das Schema hier sagt sie der KI vorab); die Heizung darf auch als Gruppe oder Alias genannt sein (`heat.meter`). Alles in
 * der Antwort ist geschätzt; Werte der Rechnung stehen mit Herkunft unter `values` (gemessen, eingegeben, angenommen), was fehlt
 * unter `missing`. Sparen in Stufe 2 ohne Verträge und eigene Maßnahmen (dafür `run_scenario`).
 */
final class WorkshopStagesTool extends ToolGroup
{
    use ReadSupport;

    /** Herkunft eines Werts der Werkstatt im Vokabular der Schnittstelle (Provenance::BASES); `open` steht unter `missing`. */
    private const ORIGIN_BASIS = ['measured' => 'measured', 'entered' => 'entered', 'house' => 'entered', 'source' => 'assumed', 'assumption' => 'assumed', 'default' => 'assumed',
        // v3.15.0 (co2w) — aus den Einstellungen (CO₂-Preis ab einem Jahr): vom Haushalt eingetragen
        'settings' => 'entered'];
    private const COST_KEYS = ['heat_pump_eur', 'hybrid_eur', 'district_eur', 'pellets_eur', 'surface_eur', 'roof_eur', 'pv_eur_per_kwp', 'battery_eur_per_kwh',
        'plug_eur', 'boiler_new_eur', 'disconnect_eur', 'subsidy_eur'];

    public function tools(): array
    {
        $n = fn(float $min, float $max): array => ['type' => 'number', 'minimum' => $min, 'maximum' => $max];
        $int = fn(int $min, int $max): array => ['type' => 'integer', 'minimum' => $min, 'maximum' => $max];
        $allow = array_fill_keys(['heat_pump', 'hybrid', 'district', 'pellets', 'surface', 'pv', 'battery', 'roof', 'plug'], self::bool()) + ['pv_max_kwp' => $n(1, 30)];
        return [new Tool('get_workshop_stages', Tool::READ, self::obj([
            'basis'      => self::str(ScenarioStages::BASES),
            'model'      => self::str(ScenarioService::MODELS),
            'regression' => self::str(ScenarioService::REGRESSION_MODELS),
            'weather'    => self::obj(['kind' => self::str(ScenarioStages::WEATHER), 'year' => $int(1950, 2100)], ['kind']),
            'heat'       => self::obj(['utility' => self::str(ScenarioStages::HEAT_UTILITIES), 'meter' => self::meterArg(), 'efficiency' => $n(0.5, 1.1),
                'surface' => self::str(array_keys(HeatingPhysics::SURFACES)), 'hp_kw' => $n(0.5, 100)]),
            'saving'     => self::obj(['room_delta' => $n(-5, 5), 'hot_water_pct' => $n(0, 80), 'standby_watt' => $n(0, 2000), 'dryer_loads_week' => $n(0, 50),
                'dryer_kwh_per_load' => $n(0.1, 10), 'water_pct' => $n(0, 80), 'hybrid' => self::str(ScenarioStages::HYBRID_SETTINGS),
                'fuel_prices' => self::obj(['heizoel' => $n(0.01, 20), 'pellets' => $n(0.01, 20)]), 'hp_jaz_from' => $n(1, 8), 'hp_jaz_to' => $n(1, 8),
                // v3.15.0 (W4) — „§ 14a anmelden“ für eine vorhandene Wärmepumpe oder Wallbox ohne Modul
                'p14a' => self::bool(),
                // v3.15.0 (W5, Lead F4) — Hebel „günstigerer Vertrag“ wie auf der Seite (WorkshopProposalTool::body)
                'contract' => self::bool()]),
            // v3.15.0 (W4) — § 14a: Netz-Arbeitspreis, Modul der neuen Wärmepumpe, Aufbau des neuen Zählpunkts mit PV, Umbau für Modul 2
            'p14a'       => self::obj(['ap_ct' => $n(0, 100), 'ap_net' => self::bool(), 'module' => self::str(WorkshopPara14a::MODULES),
                'new_point' => self::str(Para14aService::NEW_POINTS), 'install_eur' => $n(0, 100000)]),
            'ev'         => self::obj(['km' => $n(0, 100000), 'kwh_per_100km' => $n(5, 60), 'charging' => self::str(array_keys(ScenarioHousehold::EV_CHARGING)),
                'fuel_saved_eur_year' => $n(0, 20000), 'invest_eur' => $n(0, 1000000)]),
            'invest'     => self::obj(['heating' => self::str(ScenarioStages::HEATINGS), 'hybrid_mode' => self::str(ScenarioStages::HYBRID_MODES),
                'surface_new' => self::str(['large', 'floor']), 'jaz' => $n(1, 8), 'hp_kw' => $n(0.5, 100), 'roof' => self::bool(), 'roof_heat_pct' => $n(0, 80),
                'pv_kwp' => $n(0, 100), 'pv_kwp_now' => $n(0.1, 1000), 'pv_yield_per_kwp' => $n(200, 2000), 'feed_in_ct' => $n(0, 100),
                'smart_meter' => self::str(ScenarioHousehold::SMART_METER), 'battery_kwh' => $n(0, 100), 'plug_kwp' => $n(0, 100),
                'district_ct' => $n(0, 100), 'district_base_eur_month' => $n(0, 1000), 'pellet_eur_per_kg' => $n(0.01, 5)]),
            'costs'      => self::obj(array_fill_keys(self::COST_KEYS, $n(0, 1000000))),
            'boiler_due' => self::bool(),
            'money'      => self::obj(['mode' => self::str(ScenarioMoney::MODES), 'own_eur' => $n(0, 10000000), 'loan_interest_pct' => $n(0, 20),
                'loan_years' => $int(1, 30), 'power_pct_year' => $n(-10, 20), 'fuel_pct_year' => $n(-10, 20), 'years' => $int(1, 30),
                // v3.15.0 (co2w, E90) — CO₂-Preis je Tonne ab einem Jahr; ohne Angabe der aus den Einstellungen (Prognose)
                'co2_scenario_eur_t' => $n(0, 1000), 'co2_scenario_from' => $int(2021, 2100)]),
            'search'     => self::obj(['budget_eur' => $n(0, 10000000), 'tenant' => self::bool(), 'allow' => self::obj($allow)], ['budget_eur']),
        ]), fn(array $a, McpContext $c): array => $this->stages($a, $c), self::outputSchema(), ['readOnlyHint' => true, 'idempotentHint' => true])];
    }

    /** @return array<string,mixed> */
    private function stages(array $args, McpContext $ctx): array
    {
        $in = $args;
        if (isset($in['heat']['meter'])) {
            $in['heat']['meter_id'] = (string)$this->target((string)($in['heat']['utility'] ?? 'gas'), (string)$in['heat']['meter'])['id'];
            unset($in['heat']['meter']);
        }
        // v3.15.0 (W5, Lead F4) — „günstigerer Vertrag“: das günstigste Angebot je Vertrag des Hebels, wie die Seite
        if (array_key_exists('contract', $in['saving'] ?? [])) {
            if ($in['saving']['contract'] === true) {
                $in['saving']['tariffs'] = array_fill_keys(WorkshopProposalTool::carriersOf($this->services->get(\Energietracker\Services\SettingsService::class)), ['kind' => 'cheapest']);
            }
            unset($in['saving']['contract']);
        }
        $r = $this->services->get(ScenarioStages::class)->compute($in, $ctx->today);
        $cur = $this->currency();
        $head = ['form' => ScenarioStages::FORM, 'as_of' => $ctx->today, 'currency' => $cur];
        if (empty($r['valid'])) return $head + ['valid' => false, 'reason' => (string)($r['reason_code'] ?? '')];
        $eur = fn(?float $v, array $o = []): ?array => $v === null ? null : Num::money($v, $cur, 'estimated', $o);
        $rg = static fn(?float $lo, ?float $hi): array => $lo !== null && $hi !== null && abs($hi - $lo) > 0.005 ? ['range' => [min($lo, $hi), max($lo, $hi)]] : [];
        $stages = [];
        foreach ($r['stages'] as $k => $s) {
            $stages[$k] = self::compact([
                'cost_year'  => $eur($s['eur_year'], $rg($s['eur_year_low'], $s['eur_year_high'])),
                'cost_month' => $s['eur_month'] !== null ? Num::money((int)$s['eur_month'], $cur, 'estimated', ['derived' => true, 'decimals' => 0]) : null,
                'co2_kg'     => $s['co2_kg'] !== null ? Num::of((float)$s['co2_kg'], 'kg', 'estimated', ['decimals' => 0]) : null,
                'reason'     => $s['reason_code'],
            ]);
        }
        $steps = array_values(array_map(fn(array $x): array => ['key' => (string)$x['key'], 'stage' => (string)$x['stage'],
            'change_year' => Num::money((float)$x['eur_year'], $cur, 'estimated', ['derived' => true])], array_filter($r['stairs'], fn($x) => $x['kind'] === 'step')));
        $h = $r['heating'];
        $factor = fn(?float $v): ?array => $v === null ? null : Num::of($v, 'factor', 'estimated', ['decimals' => 2]);
        $heating = $h === null ? null : self::compact([
            'load_kw'        => $h['load_kw'] !== null ? Num::of((float)$h['load_kw'], 'kW', 'estimated', ['decimals' => 1]) : null,
            'break_even_cop' => $factor($h['break_even_cop']),
            'switch_c'       => $h['switch_c'] !== null ? Num::of((float)$h['switch_c'], '°C', 'estimated', ['decimals' => 1]) : null,
            'chosen'         => $h['chosen'] !== null ? self::compact(['key' => (string)$h['chosen']['key'], 'jaz' => $factor($h['chosen']['jaz']),
                'sun_share' => $h['chosen']['sun_share'] !== null ? Num::of(100 * (float)$h['chosen']['sun_share'], '%', 'estimated', ['decimals' => 0]) : null,
                'heating_rod_kwh' => (float)$h['chosen']['rod_kwh'] > 0 ? Num::of((float)$h['chosen']['rod_kwh'], 'kWh', 'estimated', ['decimals' => 0]) : null]) : null,
            'existing_hybrid' => $h['existing'] !== null ? self::compact(['set_cheapest' => (bool)$h['existing']['active'],
                'hp_kw' => Num::of((float)$h['existing']['hp_kw'], 'kW', $h['existing']['hp_kw_source'] === 'entered' ? 'entered' : 'estimated', ['decimals' => 1]),
                'share_today' => Num::of(100 * (float)$h['existing']['share_today'], '%', 'estimated', ['decimals' => 0]),
                'share_cheapest' => Num::of(100 * (float)$h['existing']['share'], '%', 'estimated', ['decimals' => 0]),
                'switch_c' => $h['existing']['switch_c'] !== null ? Num::of((float)$h['existing']['switch_c'], '°C', 'estimated', ['decimals' => 1]) : null]) : null,
        ]);
        $s = $r['solar'];
        $kwh = fn(?float $v, array $o = []): ?array => $v === null ? null : Num::of($v, 'kWh', 'estimated', ['decimals' => 0] + $o);
        $solar = $s === null || $s['reason_code'] !== null ? null : self::compact([
            'yield' => $kwh($s['yield_kwh']), 'self_use' => $kwh($s['self_kwh'], $rg($s['self_kwh_low'], $s['self_kwh_high'])), 'feed_in' => $kwh($s['feed_kwh']),
            'extends_existing' => $s['extends'] ?: null, 'curtailed' => (float)$s['cut_kwh_high'] > 0 ? $kwh($s['cut_kwh'], $rg($s['cut_kwh'], $s['cut_kwh_high'])) : null,
            'inverter_clipped' => (float)$s['clipped_kwh'] > 0 ? $kwh($s['clipped_kwh']) : null, 'daily_pattern' => (string)$s['profile'],
        ]);
        $m = $r['money'];
        $money = $m === null ? null : self::compact([
            'reason' => $m['reason_code'], 'purchase' => Num::money((float)$m['net_eur'], $cur, 'estimated'),
            'saving_year' => $eur($m['saving_eur_year'], ['derived' => true]),
            'rate_month' => (float)($m['rate_eur_month'] ?? 0) > 0 ? $eur($m['rate_eur_month']) : null,
            'paid_after_months' => $m['paid_month'] !== null ? Num::of((int)$m['paid_month'], 'months', 'estimated', ['decimals' => 0, 'derived' => true]) : null,
            'plus_at_end' => $eur($m['plus_eur'], ['derived' => true]), 'never' => $m['never'] ?: null,
            // v3.15.1 (#144) — was von einem Kredit am Ende noch offen ist; `plus_at_end` zieht es schon ab
            'rest_debt' => isset($m['rest_debt_eur']) ? $eur((float)$m['rest_debt_eur'], ['derived' => true]) : null,
        ]);
        $choice = fn(array $c): array => self::compact(['heating' => (string)$c['heating'], 'hybrid_mode' => $c['hybrid_mode'], 'surface_new' => $c['surface_new'],
            'roof' => $c['roof'] ?: null, 'plug' => $c['plug'] ?: null,
            'pv_kwp' => (float)$c['pv_kwp'] > 0 ? Num::of((float)$c['pv_kwp'], 'kWp', 'estimated', ['decimals' => 1]) : null,
            'battery_kwh' => (float)$c['battery_kwh'] > 0 ? Num::of((float)$c['battery_kwh'], 'kWh', 'estimated', ['decimals' => 1]) : null]);
        $proposals = $r['search'] === null ? null : array_map(fn(array $p): array => self::compact(['tags' => $p['tags'], 'choice' => $choice($p['choice']),
            'purchase' => Num::money((float)$p['net_eur'], $cur, 'estimated'), 'saving_year' => $eur($p['saving_eur_year'], ['derived' => true]),
            'paid_after_months' => $p['paid_month'] !== null ? Num::of((int)$p['paid_month'], 'months', 'estimated', ['decimals' => 0, 'derived' => true]) : null]), $r['search']['proposals']);
        // v3.15.0 (k7b, L-K7b2) — grob, dann fein gesucht: Schritt der PV, gerechnete und alle möglichen Kombinationen (wie der Satz
        // der Seite unter „Womit gerechnet ist“); ohne grobe Suche fehlt das Feld
        $sc = $r['search']['coarse'] ?? null;
        $count = fn(int $n): array => Num::of($n, 'combinations', 'estimated', ['decimals' => 0, 'derived' => true]);
        $coarse = $sc === null ? null : ['step' => Num::of((int)$sc['step_kwp'], 'kWp', 'assumed', ['decimals' => 0]), 'calculated' => $count((int)$r['search']['evaluated']),
            'of' => $count((int)$sc['of'])];
        // Werte, mit denen gerechnet ist, mit Herkunft; offene stehen unter `missing`
        $values = [];
        foreach ($r['values'] as $v) {
            $used = $v['used'] ?? null;
            $basis = self::ORIGIN_BASIS[(string)$v['origin']] ?? null;
            // v3.15.0 (eeg2, E72) — die Vergütung neuer PV aus dem Gesetz (EEG 2027, Länderkern) ist gesetzlich, nicht angenommen
            if ($v['key'] === 'feed_in_ct' && $v['origin'] === 'source' && ($v['basis'] ?? null) === 'at_commissioning') $basis = 'law';
            if ($basis === null || !is_int($used) && !is_float($used)) continue;
            $values[] = self::compact(['key' => (string)$v['key'] . (isset($v['detail']['carrier']) ? ':' . $v['detail']['carrier'] : ''),
                'value' => Num::of((float)$used, (string)($v['unit'] ?? 'factor') ?: 'factor', $basis, ['decimals' => 2]), 'source' => $v['source_name'] ?? null]);
        }
        // v3.15.0 (W4) — § 14a je Stufe: Gerät, Modul, Netzbezug und Betrag; Arbeitspreis mit Herkunft
        $p = $r['p14a'] ?? null;
        $p14 = null;
        if ($p !== null) {
            $devices = [];
            foreach (['saved', 'reference', 'invested'] as $stage) foreach ($p[$stage]['devices'] ?? [] as $d) {
                if ($d['module'] === null) continue;
                $devices[] = self::compact(['stage' => $stage, 'device' => ['lever' => 'existing', 'ev' => 'new_wallbox', 'heat_pump' => 'new_heat_pump'][$d['kind']] ?? (string)$d['kind'],
                    'role' => (string)$d['role'], 'module' => (string)$d['module'], 'saving_year' => $eur((float)$d['amount_eur']),
                    'grid_kwh' => $d['kwh'] !== null ? $kwh((float)$d['kwh']) : null, 'module1_shared' => $d['module1_shared'] ?: null,
                    'module2_more_year' => $d['module2_more_eur'] !== null ? $eur((float)$d['module2_more_eur']) : null]);
            }
            $p14 = self::compact(['ap_ct' => $p['ap_ct'] !== null ? Num::of((float)$p['ap_ct'], 'ct/kWh', self::ORIGIN_BASIS[(string)$p['ap_origin']] ?? 'assumed', ['decimals' => 3]) : null,
                'lever' => $p['lever_devices'] !== [] ? true : null, 'devices' => $devices]);
        }
        // v3.15.0 (co2w, E90) — CO₂-Preis ab einem Jahr, mit dem gerechnet ist: Preis und Jahr mit Herkunft, Aufschlag je kWh im
        // ersten Jahr, „davon“ im vollen Jahr für den Vergleich und mit der Wahl. Nur mit Preis (ohne Eintrag dieselbe Antwort wie bisher)
        $c = $r['co2_scenario'] ?? null;
        $co2 = $c === null ? null : self::compact([
            'price' => Num::of((float)$c['eur_t'], $cur . '/t', self::ORIGIN_BASIS[(string)$c['origin']] ?? 'entered', ['decimals' => 2]),
            'from' => Num::of((int)$c['from'], 'year', self::ORIGIN_BASIS[(string)$c['from_origin']] ?? 'assumed', ['decimals' => 0]),
            'origin' => (string)$c['origin'], 'from_origin' => (string)$c['from_origin'],
            'surcharge' => $c['ct_per_kwh'] !== [] ? array_map(fn($x) => Num::of((float)$x, 'ct/kWh', 'estimated', ['decimals' => 3]), $c['ct_per_kwh']) : null,
            'reference_year' => isset($m['co2']) ? $eur((float)$m['co2']['reference_eur_year'], ['derived' => true]) : null,
            'with_year' => isset($m['co2']) ? $eur((float)$m['co2']['with_eur_year'], ['derived' => true]) : null,
        ]);
        return $head + [
            'valid'        => true,
            'stages'       => $stages,
            'steps'        => $steps,
        ] + self::compact([
            'heating' => $heating, 'solar' => $solar, 'money' => $money, 'proposals' => $proposals, 'search_coarse' => $coarse, 'p14a' => $p14, 'co2_scenario' => $co2,
            'values' => $values,
            'missing' => array_values(array_unique(array_map(fn($x) => (string)$x['key'], (array)$r['missing']))),
            'not_included' => array_values(array_map('strval', (array)$r['not_included'])),
            // v3.15.0 (k7b) — die grobe Suche als Hinweis wie auf der Seite (dort unter „Hinweise“), die Zahlen in `search_coarse`
            'warnings' => array_values(array_unique([...array_map(fn($w) => (string)($w['code'] ?? ''), (array)$r['warnings']), ...($coarse !== null ? ['search_coarse'] : [])])),
        ]);
    }

    private static function outputSchema(): array
    {
        $num = Num::schema();
        $stage = self::obj(['cost_year' => $num, 'cost_month' => $num, 'co2_kg' => $num, 'reason' => self::str()]);
        return self::obj([
            'form' => self::str([ScenarioStages::FORM]), 'as_of' => self::date(), 'currency' => self::str(), 'valid' => self::bool(), 'reason' => self::str(),
            'stages' => self::obj(['today' => $stage, 'saved' => $stage, 'reference' => $stage, 'invested' => $stage]),
            'steps' => self::arr(self::obj(['key' => self::str(), 'stage' => self::str(), 'change_year' => $num], ['key', 'stage', 'change_year'])),
            'heating' => self::obj(['load_kw' => $num, 'break_even_cop' => $num, 'switch_c' => $num,
                'chosen' => self::obj(['key' => self::str(), 'jaz' => $num, 'sun_share' => $num, 'heating_rod_kwh' => $num]),
                'existing_hybrid' => self::obj(['set_cheapest' => self::bool(), 'hp_kw' => $num, 'share_today' => $num, 'share_cheapest' => $num, 'switch_c' => $num])]),
            'solar' => self::obj(['yield' => $num, 'self_use' => $num, 'feed_in' => $num, 'extends_existing' => self::bool(), 'curtailed' => $num, 'inverter_clipped' => $num,
                'daily_pattern' => self::str(['measured', 'shapes'])]),
            'money' => self::obj(['reason' => self::str(), 'purchase' => $num, 'saving_year' => $num, 'rate_month' => $num, 'paid_after_months' => $num, 'plus_at_end' => $num,
                'never' => self::bool(), 'rest_debt' => $num]),
            'proposals' => self::arr(self::obj(['tags' => self::arr(self::str()), 'choice' => self::obj(['heating' => self::str(ScenarioStages::HEATINGS),
                'hybrid_mode' => self::str(ScenarioStages::HYBRID_MODES), 'surface_new' => self::str(['large', 'floor']), 'roof' => self::bool(), 'plug' => self::bool(),
                'pv_kwp' => $num, 'battery_kwh' => $num], ['heating']), 'purchase' => $num, 'saving_year' => $num,
                'paid_after_months' => $num], ['tags', 'choice'])),
            // v3.15.0 (k7b) — grob, dann fein gesucht (nur dann)
            'search_coarse' => self::obj(['step' => $num, 'calculated' => $num, 'of' => $num], ['step', 'calculated', 'of']),
            'values' => self::arr(self::obj(['key' => self::str(), 'value' => $num, 'source' => self::str()], ['key', 'value'])),
            // v3.15.0 (W4) — § 14a in der Werkstatt
            'p14a' => self::obj(['ap_ct' => $num, 'lever' => self::bool(), 'devices' => self::arr(self::obj(['stage' => self::str(['saved', 'reference', 'invested']),
                'device' => self::str(['existing', 'new_wallbox', 'new_heat_pump']), 'role' => self::str(Para14aService::DEVICES), 'module' => self::str(['module1', 'module2']),
                'saving_year' => $num, 'grid_kwh' => $num, 'module1_shared' => self::bool(), 'module2_more_year' => $num], ['stage', 'device', 'module', 'saving_year']))]),
            // v3.15.0 (co2w) — CO₂-Preis ab einem Jahr (nur mit Preis)
            'co2_scenario' => self::obj(['price' => $num, 'from' => $num, 'origin' => self::str(['settings', 'entered']),
                'from_origin' => self::str(['settings', 'entered', 'default']), 'surcharge' => self::obj(array_fill_keys(array_keys(\Energietracker\Config\Countries::CO2_BEHG_FACTORS), $num)),
                'reference_year' => $num, 'with_year' => $num], ['price', 'from', 'origin']),
            'missing' => self::arr(self::str()), 'not_included' => self::arr(self::str()), 'warnings' => self::arr(self::str()),
        ], ['form', 'as_of', 'currency', 'valid']);
    }
}
