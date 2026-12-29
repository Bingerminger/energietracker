<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Countries;
use Energietracker\Config\Utilities;
use Energietracker\Country\Registry;
use Energietracker\Http\NotFoundException;
use Energietracker\Support\LocalizedException;

/**
 * v3.15.0 (K1, E83, E87) — Werkstatt in drei Stufen: das Haus heute, nach dem Sparen, nach der Investition
 * (`POST /api/forecast/scenario/stages`). Liest nur. Eine Rechnung für Seite, Expertenansicht, Bericht und KI; die Seite
 * rechnet nichts nach.
 *
 * ── Grundlage ───────────────────────────────────────────────────────────
 * Ein Normaljahr Januar bis Dezember, je Zähler Menge, fester Betrag und Preis je Einheit aus derselben Prognose wie die
 * Werkstatt je Zähler und die Haushaltsrechnung (ScenarioHousehold::meterMonths, powerData, pvData). Alle Zähler mit einem
 * Preis zählen mit, auch eine Wärmepumpe mit eigenem Zähler; Zähler ohne Preis nennt `uncounted`.
 *
 * ── Stufen ──────────────────────────────────────────────────────────────
 *   today      nichts geändert
 *   saved      Verhalten und Verträge (`saving`), zusammen gerechnet
 *   reference  wogegen die Investition zählt: `saved` (oder `today`, `basis`) und ein E-Auto, das auf beiden Seiten gleich
 *              kostet
 *   invested   `reference` mit der neuen Technik (`invest`)
 * Die Treppe (`stairs`) schaltet die Änderungen in fester Reihenfolge nacheinander ein; jeder Schritt ist die Differenz
 * zweier ganzer Rechnungen. Gerundet geht sie genau auf (größte Reste).
 *
 * ── Technik ─────────────────────────────────────────────────────────────
 * Heizung: HeatingPhysics (Heizflächen, Arbeitszahl, Hybrid je Tag). Sonne, Speicher, Balkonkraftwerk: HomeSolar, Stunde für
 * Stunde auf den eigenen Viertelstunden, sonst mit zwei Tagesgängen als Spanne. Gezählt wird die Änderung gegen dasselbe
 * Raster ohne Änderung, darum bleibt „heute“ genau die Prognose. Geld: ScenarioMoney. Suche: alle erlaubten Kombinationen.
 *
 * `null` heißt „nicht rechenbar“ mit Grund, nie 0. Was fehlt, steht in `missing`; Werte mit Herkunft in `values`.
 */
final class ScenarioStages
{
    public const FORM = 'stages';
    public const WEATHER = ['normal', 'cold', 'mild', 'year'];
    public const BASES = ['saved', 'today'];
    public const HEAT_UTILITIES = ['gas', 'heizoel', 'pellets', 'fernwaerme'];
    /** v3.15.0 (K1-2, Punkt 7, L-K3) — dazu `pellets` als fünfte Heizung (Kessel mit Annahme zum Nutzungsgrad, Preis aus dem Länderkern). */
    public const HEATINGS = ['stay', 'heat_pump', 'hybrid', 'district', 'pellets'];
    /** Neue Heizungen mit eigenem Energieträger in der Antwort: Schlüssel → Verbrauchsart. */
    private const NEW_HEAT = ['district' => 'fernwaerme', 'pellets_new' => 'pellets'];
    /** v3.15.0 (W4) — Posten ohne Zähler in der Antwort: § 14a (Betrag, Menge 0), Gruppe Strom. */
    public const P14A_KEY = 'strom_p14a';
    public const HYBRID_MODES = ['cheapest', 'max'];
    /** v3.15.0 (K1-2, Punkt 2) — vorhandene Hybridheizung: wie heute oder auf den günstigsten Umschaltpunkt eingestellt. */
    public const HYBRID_SETTINGS = ['current', 'cheapest'];
    /**
     * Reihenfolge der Schritte: Stufe 2, dann Stufe 3. v3.15.0 (W4) `p14a` „§ 14a anmelden“ (Stufe 2); in Stufe 3 folgt nach
     * INVEST_STEPS der Schritt `p14a_new` (§ 14a der neuen Wärmepumpe, WorkshopPara14a).
     */
    public const SAVING_STEPS = ['room', 'hot_water', 'standby', 'dryer', 'water', 'measures', 'hybrid', 'hp_jaz', 'p14a', 'contract'];
    public const INVEST_STEPS = ['roof', 'heating', 'pv', 'battery', 'plug'];
    /** Suche: kleinste PV und Speichergrößen (kWp, kWh), die Schritte der Suche, keine Empfehlung. */
    public const SEARCH_PV_FROM = 3;
    public const SEARCH_BATTERIES = [0, 5, 10];
    /**
     * v3.15.0 (k7b, Konzept 7b, L-K7b2) — Bis zu so vielen Kombinationen rechnet die Suche alle (Vorgabe der Seite und Suche bis
     * 10 kWp bleiben vollständig). Darüber erst grob, dann fein: PV in Schritten von SEARCH_COARSE_KWP kWp, dann die besten Größen
     * dazwischen und ihre Nachbarn (v3.15.1, #147). Zum Vergleich: 30 kWp mit allen Heizungen sind über 1.200 Kombinationen, die
     * Vorgabe der Seite rund 130.
     */
    public const SEARCH_FULL_MAX = 400;
    public const SEARCH_COARSE_KWP = 4;
    /**
     * v3.15.0 (K1-2, L-K1 F4) — „1 Grad weniger“ an einer Heizung ohne Heizmodell der App (Gradtagweg): Spanne der Heizgrenze
     * ± so viele Grad (Annahme, Lead F2). Am Hausanschluss (Heizung mit Strom ohne eigenen Zähler) darf der Grundverbrauch im
     * Winter bis zum WINTER_BASE_MAX-fachen des Sommers steigen (Licht, Kochen; Annahme der App, untere Grenze der Spanne).
     */
    public const ROOM_LIMIT_SPREAD = 1.0;
    public const WINTER_BASE_MAX = 1.5;
    /** Gemessene Jahre für die Verteilung der Wärme auf die Tage. */
    private const DAY_YEARS = 3;
    private const FULL_YEAR = 360;
    /**
     * Herkunft eines Werts: gemessen, aus den Hausangaben, eingegeben, geprüfte Quelle, Annahme der App, offen; v3.15.0 (K2,
     * L-K2) `default`: eine Vorgabe der App, keine Tatsache und kein Richtwert (Kreditlaufzeit); v3.15.0 (co2w, E90) `settings`:
     * aus den Einstellungen der App (CO₂-Preis ab einem Jahr, dieselbe Quelle wie die Prognose).
     */
    public const ORIGINS = ['measured', 'house', 'entered', 'source', 'assumption', 'open', 'default', 'settings'];
    public const NOT_INCLUDED = ['tax', 'pv_ageing', 'negative_price_hours', 'norm_heat_load', 'hydraulic_balance', 'heat_pump_power_limit'];
    private const COSTS = ['heat_pump_eur', 'hybrid_eur', 'district_eur', 'surface_eur', 'roof_eur', 'pv_eur_per_kwp', 'battery_eur_per_kwh',
        'plug_eur', 'boiler_new_eur', 'disconnect_eur', 'subsidy_eur', 'pellets_eur'];
    /** v3.15.0 (K1-2, Punkt 7) — Brennstoffe mit Preis je Liter bzw. kg wie im Tankbuch (Stufe 2, `saving.fuel_prices`). */
    public const FUEL_PRICE_UTILITIES = ['heizoel', 'pellets'];

    public function __construct(
        private ScenarioHousehold $household,
        private ScenarioService $scenarios,
        private ConsumptionService $consumption,
        private MeterService $meters,
        private SettingsService $settings,
        private ?IntervalService $intervals = null,
        /**
         * v3.15.0 (K1-2, Punkt 6) — woher die Grenze der Einspeisung einer neuen PV kommt (EEG 2027): fn(string $on): ?array in der
         * Form von Charges::newPvFeedInCap. null (Vorgabe) = der Länderkern des eingestellten Lands. Tests setzen hier „Schalter an“
         * mit erfundenen Werten, wie in ScenarioHousehold (die Werte kommen erst nach der Verkündung).
         */
        private ?\Closure $feedInCapRule = null,
        /** v3.15.0 (W4) — § 14a in der Werkstatt (WorkshopPara14a, Vorbelegung wie die Karte); null: ohne § 14a. */
        private ?Para14aService $para14a = null,
        /**
         * v3.15.0 (k7b) — ab wie vielen Kombinationen grob gesucht wird; null (Vorgabe) = SEARCH_FULL_MAX. Nur Tests setzen es höher,
         * um die grobe Suche gegen die vollständige zu prüfen.
         */
        private ?int $searchFullMax = null,
    ) {}

    // ══ Eingaben ═══════════════════════════════════════════════════════════

    /**
     * Anfrage prüfen und auffüllen; das Ergebnis ist wieder eine gültige Anfrage mit derselben Antwort.
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public static function normalize(array $in): array
    {
        $bad = static function (string $field, mixed $value, string $range): never {
            $v = is_scalar($value) ? (string)$value : (is_array($value) ? '[…]' : '');
            throw new LocalizedException('errors.forecast.paramInvalid', ['param' => $field, 'value' => mb_substr($v, 0, 40), 'range' => $range], "stages $field");
        };
        $obj = static function (array $src, string $key, string $field) use ($bad): array {
            if (!isset($src[$key])) return [];
            if (!is_array($src[$key]) || ($src[$key] !== [] && array_is_list($src[$key]))) $bad($field, $src[$key], 'object');
            return $src[$key];
        };
        $num = static function (array $src, string $path, float $min, float $max, ?float $default = null) use ($bad): ?float {
            $key = substr($path, (int)strrpos('.' . $path, '.'));
            $v = $src[$key] ?? null;
            if ($v === null || $v === '') return $default;
            // v3.15.0 — Zahlen wie an jedem Endpunkt (Input::decimal): „1,5“ gilt wie 1.5; bis dahin nur mit Punkt
            $f = \Energietracker\Support\Input::decimal($v) ?? NAN;
            if (!is_finite($f) || $f < $min || $f > $max) $bad($path, $v, $min . '…' . $max);
            return $f;
        };
        $pick = static function (array $src, string $path, array $of, ?string $default) use ($bad): ?string {
            $key = substr($path, (int)strrpos('.' . $path, '.'));
            $v = $src[$key] ?? $default;
            if ($v !== null && (!is_string($v) || !in_array($v, $of, true))) $bad($path, $v, implode(', ', $of));
            return $v;
        };
        $id = static function (array $src, string $path) use ($bad): ?string {
            $v = $src[substr($path, (int)strrpos('.' . $path, '.'))] ?? null;
            if ($v !== null && (!is_string($v) || $v === '' || strlen($v) > 80)) $bad($path, $v, 'id');
            return $v;
        };
        $flag = static function (array $src, string $path, bool $default = false) use ($bad): bool {
            $v = $src[substr($path, (int)strrpos('.' . $path, '.'))] ?? $default;
            if (!is_bool($v)) $bad($path, $v, 'true, false');
            return $v;
        };

        $w = $obj($in, 'weather', 'weather'); $h = $obj($in, 'heat', 'heat'); $s = $obj($in, 'saving', 'saving');
        $ev = $obj($in, 'ev', 'ev'); $i = $obj($in, 'invest', 'invest'); $c = $obj($in, 'costs', 'costs'); $m = $obj($in, 'money', 'money');
        $p14 = $obj($in, 'p14a', 'p14a');   // v3.15.0 (W4)
        $weather = ['kind' => $pick($w, 'weather.kind', self::WEATHER, 'normal'), 'year' => ($y = $num($w, 'weather.year', 1950, 2100)) !== null ? (int)$y : null];
        if ($weather['kind'] === 'year' && $weather['year'] === null) $bad('weather.year', '', '1950…2100');

        $tariffs = [];
        foreach ($obj($s, 'tariffs', 'saving.tariffs') as $u => $t) {
            if (!in_array($u, ['gas', 'strom', 'fernwaerme'], true) || !is_array($t)) $bad('saving.tariffs', $u, 'gas, strom, fernwaerme');
            $tariffs[$u] = ScenarioService::normalize(['utility' => $u, 'meter_id' => 'x', 'tariff' => $t])['tariff'];
            // v3.15.1 (#146) — ein Preis von Hand ohne Grundpreis: offen (null), er bleibt wie heute. Eine eingetragene 0 bleibt 0 (die
            // Rechnung je Zähler nimmt ohne Angabe weiter 0)
            if ($tariffs[$u]['kind'] === 'custom' && in_array($t['base_eur_month'] ?? null, [null, ''], true)) $tariffs[$u]['base_eur_month'] = null;
        }
        // v3.15.0 (K1-2, Punkt 7) — Preis von Heizöl (€/l) und Pellets (€/kg) wie im Tankbuch
        $fuelPrices = [];
        foreach ($obj($s, 'fuel_prices', 'saving.fuel_prices') as $u => $v) {
            if (!in_array($u, self::FUEL_PRICE_UTILITIES, true)) $bad('saving.fuel_prices', $u, implode(', ', self::FUEL_PRICE_UTILITIES));
            $fuelPrices[$u] = $num([$u => $v], "saving.fuel_prices.$u", 0.01, 20);
        }
        $measures = $s['measures'] ?? [];
        if (!is_array($measures) || !array_is_list($measures)) $bad('saving.measures', $measures, 'list');
        $power = array_map(fn($x) => is_array($x) ? $num($x, 'saving.measures.power_pct', 0, 90, 0.0) : 0.0, $measures);
        // v3.15.0 — Meldungen mit dem Pfad wie die übrigen (`saving.measures[0].id`)
        $measures = ScenarioService::normalize(['utility' => 'gas', 'meter_id' => 'x', 'measures' => $measures], 'saving.')['measures'];
        foreach ($measures as $k => $x) $measures[$k] = ['id' => $x['id'], 'kind' => $x['kind'], 'label' => $x['label'], 'heat_pct' => $x['heat_pct'],
            'base_pct' => $x['base_pct'], 'power_pct' => $power[$k], 'active' => $x['active']];

        // v3.15.0 (K2, L-K2 F3) — ohne Angabe null: Dann rechnet die Werkstatt mit dem Richtwert (Speicherersatz), [] heißt „keiner“
        $repl = $m['replacements'] ?? null;
        if ($repl !== null && (!is_array($repl) || !array_is_list($repl) || count($repl) > 10)) $bad('money.replacements', $repl, '0–10');
        foreach ($repl ?? [] as $k => $x) {
            if (!is_array($x) || !is_string($x['key'] ?? null) || !preg_match('/^[a-z_]{1,30}$/', $x['key'])) $bad("money.replacements[$k].key", $x['key'] ?? '', 'a–z _');
            $repl[$k] = ['key' => $x['key'], 'after_years' => (int)($num($x, 'after_years', 1, 40) ?? $bad("money.replacements[$k].after_years", '', '1…40')),
                         'eur' => $num($x, 'eur', 0, 1000000) ?? $bad("money.replacements[$k].eur", '', '0…1000000')];
        }
        $out = [
            'basis'   => $pick($in, 'basis', self::BASES, 'saved'),
            // v3.15.0 (K1-2, Punkt 7, L-K3) — Stufe 1: Modell der Prognose wie in der Werkstatt je Zähler (Namen von ScenarioService)
            'model'      => $pick($in, 'model', ScenarioService::MODELS, 'standard'),
            'regression' => $pick($in, 'regression', ScenarioService::REGRESSION_MODELS, null),
            'weather' => $weather,
            'heat'    => ['utility' => $pick($h, 'heat.utility', self::HEAT_UTILITIES, null), 'meter_id' => $id($h, 'heat.meter_id'),
                          'efficiency' => $num($h, 'heat.efficiency', 0.5, 1.1), 'surface' => $pick($h, 'heat.surface', array_keys(HeatingPhysics::SURFACES), null),
                          // v3.15.0 (K1-2, Punkt 2 und 4) — Wärmeleistung der vorhandenen Wärmepumpe in kW (sonst aus dem Monat mit der meisten Wärme)
                          'hp_kw' => $num($h, 'heat.hp_kw', 0.5, 100)],
            'power'   => ['meter_id' => $id($obj($in, 'power', 'power'), 'power.meter_id')],
            'water'   => ['meter_id' => $id($obj($in, 'water', 'water'), 'water.meter_id')],
            'saving'  => ['room_delta' => $num($s, 'saving.room_delta', -5, 5, 0.0), 'hot_water_pct' => $num($s, 'saving.hot_water_pct', 0, 80, 0.0),
                          'standby_watt' => $num($s, 'saving.standby_watt', 0, 2000, 0.0), 'dryer_loads_week' => $num($s, 'saving.dryer_loads_week', 0, 50, 0.0),
                          'dryer_kwh_per_load' => $num($s, 'saving.dryer_kwh_per_load', 0.1, 10), 'water_pct' => $num($s, 'saving.water_pct', 0, 80, 0.0),
                          'tariffs' => $tariffs, 'measures' => $measures,
                          // v3.15.0 (K1-2, Punkt 2) — vorhandene Hybridheizung auf den günstigsten Umschaltpunkt einstellen
                          'hybrid' => $pick($s, 'saving.hybrid', self::HYBRID_SETTINGS, 'current'),
                          // v3.15.0 (K1-2, Punkt 7) — Brennstoffpreise und „Wärmepumpe besser einstellen“ (Jahresarbeitszahl von, bis)
                          'fuel_prices' => array_filter($fuelPrices, fn($x) => $x !== null),
                          'hp_jaz_from' => $num($s, 'saving.hp_jaz_from', 1, 8), 'hp_jaz_to' => $num($s, 'saving.hp_jaz_to', 1, 8),
                          // v3.15.0 (W4) — „§ 14a anmelden“ für eine vorhandene Wärmepumpe oder Wallbox ohne Modul
                          'p14a' => $flag($s, 'saving.p14a')],
            'ev'      => ['km' => $num($ev, 'ev.km', 0, 100000, 0.0), 'kwh_per_100km' => $num($ev, 'ev.kwh_per_100km', 5, 60),
                          'charging' => $pick($ev, 'ev.charging', array_keys(ScenarioHousehold::EV_CHARGING), 'night'),
                          'fuel_saved_eur_year' => $num($ev, 'ev.fuel_saved_eur_year', 0, 20000), 'invest_eur' => $num($ev, 'ev.invest_eur', 0, 1000000)],
            'invest'  => ['heating' => $pick($i, 'invest.heating', self::HEATINGS, 'stay'), 'hybrid_mode' => $pick($i, 'invest.hybrid_mode', self::HYBRID_MODES, 'cheapest'),
                          'surface_new' => $pick($i, 'invest.surface_new', ['large', 'floor'], null), 'jaz' => $num($i, 'invest.jaz', 1, 8),
                          // v3.15.0 (K1-2, Punkt 4) — Wärmeleistung der neuen Wärmepumpe in kW bei der Auslegung; ohne Angabe keine Grenze
                          'hp_kw' => $num($i, 'invest.hp_kw', 0.5, 100),
                          // v3.15.0 (K1-2, Punkt 6) — hat die neue PV ein Smart Meter mit Steuerung? (EEG 2027, wie ScenarioHousehold::SMART_METER)
                          'smart_meter' => $pick($i, 'invest.smart_meter', ScenarioHousehold::SMART_METER, 'open'),
                          // v3.15.0 (K1-2, Punkt 7) — Pellets als neue Heizung (Preis je kg), PV erweitern (Größe der vorhandenen PV)
                          'pellet_eur_per_kg' => $num($i, 'invest.pellet_eur_per_kg', 0.01, 5), 'pv_kwp_now' => $num($i, 'invest.pv_kwp_now', 0.1, 1000),
                          'roof_heat_pct' => $num($i, 'invest.roof_heat_pct', 0, 80, 0.0), 'pv_kwp' => $num($i, 'invest.pv_kwp', 0, 100, 0.0),
                          'pv_yield_per_kwp' => $num($i, 'invest.pv_yield_per_kwp', 200, 2000), 'feed_in_ct' => $num($i, 'invest.feed_in_ct', 0, 100),
                          // v3.15.0 (K1-2, Punkt 9) — die Grenze eines Balkonkraftwerks kommt aus dem Länderkern (compute), hier nur die Form
                          'battery_kwh' => $num($i, 'invest.battery_kwh', 0, 100, 0.0), 'plug_kwp' => $num($i, 'invest.plug_kwp', 0, 100, 0.0),
                          'district_ct' => $num($i, 'invest.district_ct', 0, 100), 'district_base_eur_month' => $num($i, 'invest.district_base_eur_month', 0, 1000),
                          // v3.15.0 (K2, F12) — „Dach dämmen“ gewählt, Anteil aus dem Vorschlag der Dämmung, wenn keiner eingegeben ist
                          'roof' => $flag($i, 'invest.roof')],
            // v3.15.0 (W4) — § 14a: Netz-Arbeitspreis (brutto, oder netto mit `ap_net`), Modul der neuen Wärmepumpe, Aufbau eines neuen
            // Zählpunkts mit PV, Umbau für Modul 2 (einmalig)
            'p14a'    => ['ap_ct' => $num($p14, 'p14a.ap_ct', 0, 100), 'ap_net' => $flag($p14, 'p14a.ap_net'),
                          'module' => $pick($p14, 'p14a.module', WorkshopPara14a::MODULES, 'best'), 'new_point' => $pick($p14, 'p14a.new_point', Para14aService::NEW_POINTS, 'cascade'),
                          'install_eur' => $num($p14, 'p14a.install_eur', 0, 100000)],
            'costs'   => array_combine(self::COSTS, array_map(fn($k) => $num($c, "costs.$k", 0, 1000000), self::COSTS)),
            'boiler_due' => $flag($in, 'boiler_due'),
            'money'   => ['mode' => $pick($m, 'money.mode', ScenarioMoney::MODES, 'own'), 'own_eur' => $num($m, 'money.own_eur', 0, 10000000),
                          'loan_interest_pct' => $num($m, 'money.loan_interest_pct', 0, 20), 'loan_years' => ($y = $num($m, 'money.loan_years', 1, 30)) !== null ? (int)$y : null,
                          'power_pct_year' => $num($m, 'money.power_pct_year', -10, 20, 0.0), 'fuel_pct_year' => $num($m, 'money.fuel_pct_year', -10, 20, 0.0),
                          'water_pct_year' => $num($m, 'money.water_pct_year', -10, 20, 0.0), 'feed_in_pct_year' => $num($m, 'money.feed_in_pct_year', -10, 20, 0.0),
                          'discount_pct' => $num($m, 'money.discount_pct', 0, 10), 'maintenance_eur_year' => $num($m, 'money.maintenance_eur_year', 0, 100000),
                          'replacements' => $repl, 'years' => (int)$num($m, 'money.years', 1, 30, 20.0),
                          // v3.15.0 (co2w, E90) — CO₂-Preis ab einem Jahr (Szenario der Prognose, Grenzen wie ForecastController); ohne
                          // Angabe die Einstellungen co2_price_scenario_eur_t / _from (co2Scenario)
                          'co2_scenario_eur_t' => $num($m, 'money.co2_scenario_eur_t', 0, 1000),
                          'co2_scenario_from' => ($y = $num($m, 'money.co2_scenario_from', 2021, 2100)) !== null ? ($y == floor($y) ? (int)$y : $bad('money.co2_scenario_from', $m['co2_scenario_from'], '2021…2100')) : null],
            'search'  => null,
        ];
        if ($out['ev']['km'] > 0 && $out['ev']['kwh_per_100km'] === null) $bad('ev.kwh_per_100km', '', '5…60');
        if (($out['saving']['hp_jaz_from'] === null) !== ($out['saving']['hp_jaz_to'] === null)) $bad($out['saving']['hp_jaz_from'] === null ? 'saving.hp_jaz_from' : 'saving.hp_jaz_to', '', '1…8');
        if ($out['invest']['plug_kwp'] > 0 && $out['invest']['pv_kwp'] > 0) $bad('invest.plug_kwp', $out['invest']['plug_kwp'], 'pv_kwp = 0');
        if (isset($in['search'])) {
            $q = $obj($in, 'search', 'search'); $a = $obj($q, 'allow', 'search.allow');
            $allow = [];
            foreach (['heat_pump', 'hybrid', 'district', 'surface', 'pv', 'battery', 'roof', 'plug', 'pellets'] as $k) $allow[$k] = $flag($a, "search.allow.$k");
            $out['search'] = ['budget_eur' => $num($q, 'search.budget_eur', 0, 10000000) ?? $bad('search.budget_eur', '', '0…10000000'),
                              'tenant' => $flag($q, 'search.tenant'), 'allow' => $allow + ['pv_max_kwp' => $num($a, 'search.allow.pv_max_kwp', 1, 30, 10.0)]];
            // v3.15.0 (K3b, B1) — eigener Anteil „Dach dämmen“ nur für die Suche; Stufe 3 bleibt bei der Wahl (`invest`). Nur gesetzt,
            // wenn angegeben: Anfragen ohne ihn bleiben byte-gleich
            if (($rp = $num($q, 'search.roof_heat_pct', 0, 80)) !== null) $out['search']['roof_heat_pct'] = $rp;
        }
        // v3.15.1 (#144) — zur Miete, für Anfragen ohne Suche (die Förderung zählt dort für das Balkonkraftwerk); nur gesetzt, wenn wahr
        if ($flag($in, 'tenant')) $out['tenant'] = true;
        return $out;
    }

    // ══ Rechnung ═══════════════════════════════════════════════════════════

    /** @return array<string,mixed> */
    public function compute(array $in, ?string $today = null): array
    {
        $s = self::normalize($in);
        $day = $today ?? date('Y-m-d');
        $key = $this->sharedKey($s, $day, $today);
        if ($key !== null && isset($this->shared["c|$key"])) return $this->shared["c|$key"];
        $out = $this->consumption->atDate($today, fn() => $this->computeOn($s, $day, $key));
        if ($key !== null) $this->shared["c|$key"] = $out;
        return $out;
    }

    /** v3.15.0 (k7b) — Tiefe von shared() und was darin gemerkt ist (Antwort und Haus je Eingabe und Tag). */
    private int $sharedDepth = 0;
    /** @var array<string,array<string,mixed>> */
    private array $shared = [];

    /**
     * v3.15.0 (k7b) — Eine Anfrage, eine Rechnung: Innerhalb von `$fn` rechnen compute() und uncertaintyNodes() das Haus und die
     * Antwort für dieselbe Eingabe am selben Tag nur einmal (der Bericht rechnet die Stufen und „Wie sicher“, das wieder die
     * Stufen). Nach `$fn` ist alles vergessen: Ändern sich die Daten danach, rechnet die nächste Anfrage neu. Außerhalb merkt
     * sich nichts.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function shared(callable $fn): mixed
    {
        $this->sharedDepth++;
        try {
            return $fn();
        } finally {
            if (--$this->sharedDepth === 0) $this->shared = [];
        }
    }

    /** Schlüssel in shared(): die geprüfte Eingabe, der Tag und ob er gesetzt war (atDate); null außerhalb. */
    private function sharedKey(array $s, string $day, ?string $today): ?string
    {
        return $this->sharedDepth > 0 ? md5(serialize([$s, $day, $today])) : null;
    }

    /** Das Haus, in shared() einmal je Schlüssel (house() liest nur). @return array<string,mixed> */
    private function houseOf(array $s, string $day, ?string $key): array
    {
        if ($key === null) return $this->house($s, $day);
        return $this->shared["h|$key"] ??= $this->house($s, $day);
    }

    /** @return array<string,mixed> */
    private function computeOn(array $s, string $today, ?string $key = null): array
    {
        $head = ['form' => self::FORM, 'basis' => 'normal_year', 'as_of' => $today];
        // v3.15.0 (K1-2, Punkt 9, L-K2b F8) — Balkonkraftwerk nach § 8 Abs. 5a EEG: Modulleistung höchstens bis zur Grenze des Länderkerns
        $lim = Registry::current($this->settings)->workshopData($today)['PLUG_IN_LIMITS'] ?? null;
        if ($lim !== null && $s['invest']['plug_kwp'] > (float)$lim['kwp'] + 1e-9) {
            throw new LocalizedException('errors.forecast.paramInvalid', ['param' => 'invest.plug_kwp', 'value' => (string)$s['invest']['plug_kwp'], 'range' => '0…' . (float)$lim['kwp']], 'stages invest.plug_kwp');
        }
        $h = $this->houseOf($s, $today, $key);
        if ($h['carriers'] === []) return $head + ['valid' => false, 'reason_code' => 'no_priced_meter', 'inputs' => $s, 'uncounted' => $h['uncounted'], 'warnings' => $h['warnings']];

        // ── Stufen und Treppe ───────────────────────────────────────────
        $none = self::levers();
        $saving = $this->savingLevers($s, $h);
        $base = $s['basis'] === 'today' ? $none : $saving;
        $evKwh = $s['ev']['km'] * (float)($s['ev']['kwh_per_100km'] ?? 0.0) / 100.0;
        $tech = $this->techOf($s, $h);
        // gewählt, aber ohne Schätzung (Hausangaben fehlen): offen mit Grund; eine schon gute Decke braucht nichts
        if ($s['invest']['roof'] && $tech['roof'] <= 0 && ($h['insulation']['parts']['top_floor'] ?? null) === null) $h['missing'][] = ['key' => 'roof_heat_pct', 'for' => 'roof'];
        $year = fn(array $lv): array => $this->yearOf($h, $lv);
        $today_ = $year($none); $saved = $year($saving); $refLv = ['ev' => $evKwh] + $base; $ref = $year($refLv);
        $invLv = ['tech' => $tech] + $refLv;
        $inv = $tech === self::tech([]) ? $ref : $year($invLv);

        $path = [['level', 'today', $today_, $none]];
        if ($s['basis'] !== 'today') {
            $lv = $none;
            foreach (self::SAVING_STEPS as $k) {
                if ($saving[$k] === $none[$k]) continue;
                $lv[$k] = $saving[$k];
                $path[] = ['step', $k, $year($lv), $lv, 'saved'];
            }
            $path[] = ['level', 'saved', $saved, $saving];
        }
        if ($evKwh > 0) { $path[] = ['step', 'ev', $ref, $refLv, 'reference']; $path[] = ['level', 'reference', $ref, $refLv]; }
        $t = self::tech([]);
        // v3.15.0 (W4) — § 14a der neuen Wärmepumpe als eigener Schritt nach der Technik (`p14a_new`)
        $p14Step = array_filter($inv['p14a']['devices'] ?? [], fn($d) => $d['kind'] === 'heat_pump' && abs((float)$d['amount_eur']) >= 0.005) !== [];
        foreach (self::INVEST_STEPS as $k) {
            $part = array_intersect_key($tech, array_flip(self::STEP_FIELDS[$k]));
            if (array_intersect_key($t, $part) === $part) continue;
            $t = $part + $t;
            $lv = ['tech' => $t] + ($p14Step ? ['p14a_new' => false] : []) + $refLv;
            $path[] = ['step', $k, $year($lv), $lv, 'invested'];
        }
        if ($p14Step) $path[] = ['step', 'p14a_new', $inv, $invLv, 'invested'];
        if ($inv !== $ref || count($path) > 1) $path[] = ['level', 'invested', $inv, $invLv];

        $money = $inv === $ref && $tech === self::tech([]) ? null : $this->money($s, $h, $ref, $inv, $tech);
        $missing = $h['missing'];
        // v3.15.0 (co2w) — Rechenweg des CO₂-Szenarios je Jahr (aus `years` und dem Fahrplan, vor dem Entfernen von `over`)
        $co2Way = isset($money['co2']) && $money['reason_code'] === null ? $this->co2Way($h, $ref, $inv, $money) : null;
        $paidWay = self::paidWay($money);   // v3.15.1 (#144) — ebenso Ersatz, Preisentwicklung und Restschuld für „wann es sich trägt“
        // v3.15.0 (W4) — offene Werte von § 14a auch aus Stufe 2 (Hebel), wenn gegen heute investiert wird
        foreach ([$saved['missing'] ?? [], $inv['missing'] ?? [], $money['missing'] ?? []] as $list) foreach ($list as $x) $missing[] = $x;
        unset($money['missing'], $money['over']);
        $search = $s['search'] !== null ? $this->search($s, $h, $refLv, $ref) : null;
        $heating = $this->heatingOut($s, $h, $refLv, $ref, $inv, $today_);
        // v3.15.0 (K1-2, Punkt 4) — reicht die neue Wärmepumpe allein nicht, heizt der Heizstab: genannt, mit Menge und Tagen
        if (($inv['heating']['rod_kwh'] ?? 0.0) > 0.05) $h['warnings'][] = ['code' => 'heating_rod', 'kwh' => (int)round($inv['heating']['rod_kwh']), 'count' => (int)$inv['heating']['capped_days']];
        // v3.15.0 (K1-2, Punkt 6) — EEG 2027 vor der Verkündung: für eine neue PV der Hinweis, was sich ändern wird (wie die Haushaltsrechnung)
        $rule = $h['feed_cap'];
        if (($rule['status'] ?? null) === 'pending' && ($tech['pv'] > 0 || ($s['search']['allow']['pv'] ?? false))) {
            $h['warnings'][] = ['code' => 'eeg2027_pending', 'source' => (string)$rule['source'], 'changes' => $rule['changes'] ?? []];
        }
        // v3.15.0 (eeg2, L-EEG2-1 F1 A) — verkündet, aber die Zahlungen warten auf die EU-Genehmigung (§ 104): der Hinweis, wo eine
        // neue PV gerechnet oder gesucht wird (in einer Wohnung ohne eigene Wahl nicht, L-EEG2-2)
        if ($tech['pv'] > 0 || (($s['search']['allow']['pv'] ?? false) && !$this->noOwnRoof($s))) {
            $aid = ScenarioHousehold::stateAidWarning($this->feedInFor($h, $tech['pv'] > 0 ? $tech['pv'] : (float)self::SEARCH_PV_FROM));
            if ($aid !== null) $h['warnings'][] = $aid;
        }
        $limited = $s['invest']['hp_kw'] !== null || $saving['hybrid'] !== null;
        $ni = $limited ? array_values(array_diff(self::NOT_INCLUDED, ['heat_pump_power_limit'])) : self::NOT_INCLUDED;
        $solar = $this->solarOut($h, $tech, $ref, $inv, $refLv);
        // v3.15.0 (K1-2, Punkt 6) — mit verkündeter Grenze: was die neue PV abregelt (höchstens, bei „offen“ die ungünstige Grenze)
        if (($solar['feed_cap'] ?? null) !== null && ($solar['cut_kwh_high'] ?? 0.0) > 0.05) {
            $h['warnings'][] = ['code' => 'feed_in_capped', 'count' => (int)round((float)$solar['cut_kwh_high']), 'applies' => $solar['feed_cap']['applies']];
        }
        // v3.15.0 (K1-2, Punkt 5) — Sonne je Stunde: Lastspitzen unter einer Stunde nimmt der Netzbezug, die Rechnung sieht sie nicht
        if ($solar !== null || $h['pv'] !== null) $ni[] = 'sub_hour_peaks';
        // v3.15.0 (W4, Lead F5 B) — Modul 3 für ein Gerät, das § 14a hier neu bekommt (neu oder „§ 14a anmelden“), rechnet die
        // Werkstatt nicht; ein angenommenes per Schattenvertrag bleibt auf der Karte (`module3_assumed`)
        // dazu (Lead W4 Runde 2) der dynamische Tarif nur für das Gerät (BK8-22/010-A Rn. 118): die Karte rechnet ihn, die Werkstatt nicht
        foreach ([$saved, $ref, $inv] as $y) if (($y['p14a']['devices'] ?? []) !== []) { $ni[] = 'p14a_module3'; $ni[] = 'p14a_dynamic'; }
        $ni = array_values(array_unique($ni));

        return $head + [
            'valid' => true, 'reason_code' => null, 'inputs' => $s,
            'weather' => ['kind' => $s['weather']['kind'], 'heat_pct' => $h['winter_pct'], 'options' => $h['winter']],
            'carriers' => $this->carriersOut($h, $inv),
            'uncounted' => $h['uncounted'],
            'stages' => ['today' => $this->stageOut('today', $h, $today_), 'saved' => $this->stageOut('saved', $h, $saved),
                         'reference' => $this->stageOut('reference', $h, $ref), 'invested' => $this->stageOut('invested', $h, $inv)],
            'stairs' => $this->stairs($path),
            'heating' => $heating,
            'ev' => $evKwh > 0 ? $this->evOut($s, $base === $saving ? $saved : $today_, $ref, $evKwh) : null,
            'solar' => $solar,
            'money' => $money,
            'search' => $search,
            'values' => $this->values($s, $h),
            'steps' => $this->steps($h, $path, $money, $co2Way, $paidWay),
            'missing' => array_values(array_unique($missing, SORT_REGULAR)),
            // v3.15.0 (K1-2, Punkt 4) — die Leistungsgrenze ist drin, sobald eine Leistung gilt (eingegeben oder die vorhandene)
            'not_included' => $ni,
            'warnings' => array_values(array_unique($h['warnings'], SORT_REGULAR)),
            // v3.15.0 (W4) — § 14a je Stufe mit Rechenweg (WorkshopPara14a::year), null ohne Gerät
            'p14a' => $this->p14aOut($h, $saved, $ref, $inv),
        ] + ($h['co2s'] !== null ? ['co2_scenario' => $this->co2Out($h)] : []);
    }

    /**
     * v3.15.0 (co2w, E90) — das CO₂-Szenario, mit dem gerechnet ist (nur mit Preis, additiv): Preis und Jahr mit Herkunft
     * (`settings` aus den Einstellungen, `entered` eigener Wert der Anfrage, beim Jahr auch `default`), dazu der Aufschlag je kWh
     * im ersten Jahr des Szenarios je Energieträger, gerundet wie `co2_scenario.delta_ct_per_kwh` der Prognose. Leer ohne Gas und
     * Heizöl im Haus oder in einem Land ohne CO₂-Preis.
     *
     * @return array<string,mixed>
     */
    private function co2Out(array $h): array
    {
        $cs = $h['co2s'];
        $ct = [];
        foreach ($cs['ct'] as $u => $years) if ($years !== []) $ct[$u] = round($years[array_key_first($years)], 3);
        return ['eur_t' => $cs['eur_t'], 'from' => $cs['from'], 'origin' => $cs['origin'], 'from_origin' => $cs['from_origin'], 'ct_per_kwh' => $ct];
    }

    /**
     * v3.15.0 (co2w, E90) — Rechenweg des CO₂-Szenarios: eine Zeile je Jahr des Zeitraums ab dem ersten mit Aufschlag, je
     * Energieträger und Kalenderjahr Monate, Menge und Aufschlag je kWh, für den Vergleich und mit der Investition. Die Beträge sind
     * die von `money.years[].co2_reference_eur` / `co2_with_eur` (dieselben Zahlen wie die Seite).
     *
     * @return array<string,mixed>
     */
    private function co2Way(array $h, array $ref, array $inv, array $money): array
    {
        $a = $this->co2Plan($h, $ref); $b = $this->co2Plan($h, $inv);
        $byYear = array_column($money['years'], null, 'year');
        $lines = [];
        for ($p = 1; $p <= (int)$money['horizon_years']; $p++) {
            $parts = [];
            foreach ([['kwh_ref', $a['parts'][$p] ?? []], ['kwh_with', $b['parts'][$p] ?? []]] as [$side, $list]) {
                foreach ($list as $x) {
                    $k = $x['carrier'] . '|' . $x['cal_year'];
                    $parts[$k] ??= ['carrier' => $x['carrier'], 'cal_year' => $x['cal_year'], 'months' => $x['months'], 'ct' => round($x['ct'], 3), 'kwh_ref' => 0.0, 'kwh_with' => 0.0];
                    $parts[$k][$side] = self::r($x['kwh'], 1);
                }
            }
            $y = $byYear[$p] ?? null;
            if ($parts === [] || $y === null || (abs((float)$y['co2_reference_eur']) < 0.005 && abs((float)$y['co2_with_eur']) < 0.005)) continue;
            usort($parts, fn($x, $z) => [$x['cal_year'], $x['carrier']] <=> [$z['cal_year'], $z['carrier']]);
            $lines[] = ['year' => $p, 'parts' => $parts, 'reference_eur' => $y['co2_reference_eur'], 'with_eur' => $y['co2_with_eur']];
        }
        return ['eur_t' => $h['co2s']['eur_t'], 'from' => $h['co2s']['from'], 'reference_eur_year' => $money['co2']['reference_eur_year'],
                'with_eur_year' => $money['co2']['with_eur_year'], 'lines' => $lines];
    }

    /**
     * v3.15.0 (W4) — § 14a für Antwort, Experte und KI: Jahr der Rechnung, Arbeitspreis mit Herkunft, Hausanschluss (Modul heute),
     * je Stufe die Geräte mit Modul, Betrag und Rechenweg (`result` wie die Karte). Null ohne § 14a im Haus.
     *
     * @return array<string,mixed>|null
     */
    private function p14aOut(array $h, array $saved, array $ref, array $inv): ?array
    {
        $c = $h['p14a'];
        // auch ohne Rechnung, wenn ein Gerät den Hebel der Stufe 2 trägt (die Seite zeigt ihn dann)
        if ($c === null || ($c['lever'] === [] && ($saved['p14a'] ?? $ref['p14a'] ?? $inv['p14a'] ?? null) === null)) return null;
        $stage = fn(array $y): ?array => isset($y['p14a']) ? ['total_eur' => $y['p14a']['total'], 'devices' => $y['p14a']['devices'], 'missing' => $y['p14a']['missing']] : null;
        $ap = $inv['p14a']['ap_ct'] ?? $ref['p14a']['ap_ct'] ?? $saved['p14a']['ap_ct'] ?? null;
        return ['year' => $c['year'], 'ap_ct' => $ap, 'ap_origin' => $c['in']['ap_ct'] !== null ? 'entered' : ($c['module1'] !== null ? 'house' : 'open'),
                'module1_contract' => $c['module1'], 'household' => ['meter_id' => $c['household']['meter_id'], 'module' => $c['household']['module']],
                'module' => $c['in']['module'], 'new_point' => $c['in']['new_point'], 'install_eur' => $c['in']['install_eur'],
                'lever_devices' => array_map(fn($d) => ['id' => $d['id'], 'name' => $d['name'], 'role' => $d['role'], 'own_point' => $d['own_point'], 'estimated' => $d['estimated']], $c['lever']),
                'saved' => $stage($saved), 'reference' => $stage($ref), 'invested' => $stage($inv)];
    }

    /** v3.15.0 (K3b) — Spalten von `search.combos[]` (sortierbare Liste aller Kombinationen im Experten). */
    public const COMBO_KEYS = ['heating', 'hybrid_mode', 'surface_new', 'roof', 'pv_kwp', 'battery_kwh', 'plug', 'paid_month'];

    /** Felder der Technik je Schritt der Treppe. */
    private const STEP_FIELDS = ['roof' => ['roof'], 'heating' => ['heating', 'mode', 'surface'], 'pv' => ['pv'], 'battery' => ['battery'], 'plug' => ['plug']];

    /** Stellschrauben ohne Änderung. @return array<string,mixed> */
    private static function levers(): array
    {
        // v3.15.0 (W4) — `p14a`: Hebel „§ 14a anmelden“ (Stufe 2); `p14a_new`: § 14a der neuen Wärmepumpe (Pflicht, nur für den Schritt der
        // Treppe aus)
        return ['room' => 0.0, 'hot_water' => 0.0, 'standby' => 0.0, 'dryer' => 0.0, 'water' => 0.0, 'measures' => [], 'hybrid' => null, 'hp_jaz' => 1.0, 'p14a' => false, 'contract' => [],
                'ev' => 0.0, 'tech' => self::tech([]), 'p14a_new' => true];
    }

    /**
     * v3.15.0 (K2, F12) — die Technik der Anfrage: `invest.roof` wählt „Dach dämmen“ mit dem Vorschlag der Dämmung, solange
     * kein Anteil eingegeben ist; ohne Vorschlag bleibt das Dach offen (0, wie ohne Wahl).
     *
     * @return array<string,mixed>
     */
    private function techOf(array $s, array $h): array
    {
        $t = self::tech($s['invest']);
        if ($s['invest']['roof'] && $t['roof'] <= 0) $t['roof'] = $this->roofPct($h);
        return $t;
    }

    /** Technik einer Auswahl in einer festen Form. @return array<string,mixed> */
    private static function tech(array $i): array
    {
        $heating = $i['heating'] ?? 'stay';
        return ['heating' => $heating, 'mode' => $heating === 'hybrid' ? ($i['hybrid_mode'] ?? 'cheapest') : null, 'surface' => $i['surface_new'] ?? null,
                'roof' => (float)($i['roof_heat_pct'] ?? 0.0), 'pv' => (float)($i['pv_kwp'] ?? 0.0), 'battery' => (float)($i['battery_kwh'] ?? 0.0), 'plug' => (float)($i['plug_kwp'] ?? 0.0)];
    }

    /** Stufe 2 aus der Anfrage; was nicht rechenbar ist, bleibt aus und steht in `missing`. @return array<string,mixed> */
    private function savingLevers(array $s, array &$h): array
    {
        $x = $s['saving']; $lv = self::levers();
        $lv['room'] = $h['room_ok'] ? $x['room_delta'] : 0.0;
        if ($x['room_delta'] != 0.0 && !$h['room_ok']) $h['warnings'][] = ['code' => 'room_temp_unavailable'];
        // ein Hebel ohne seinen Zähler bleibt aus, mit Hinweis
        $roles = array_column($h['carriers'], 'role');
        $has = ['hot_water' => array_intersect(['heat', 'heat_pump'], $roles) !== [], 'standby' => in_array('power', $roles, true), 'water' => in_array('water', $roles, true)];
        foreach (['hot_water' => 'hot_water_pct', 'standby' => 'standby_watt', 'water' => 'water_pct'] as $k => $field) {
            if ($has[$k]) $lv[$k] = $x[$field]; elseif ($x[$field] > 0) $h['warnings'][] = ['code' => 'lever_without_meter', 'lever' => $k];
        }
        if ($x['dryer_loads_week'] > 0 && $has['standby']) {
            if ($x['dryer_kwh_per_load'] === null) $h['missing'][] = ['key' => 'dryer_kwh_per_load', 'for' => 'dryer'];
            else $lv['dryer'] = $x['dryer_loads_week'] * $x['dryer_kwh_per_load'];
        }
        $lv['measures'] = array_values(array_filter($x['measures'], fn($m) => $m['active'] && ($m['heat_pct'] > 0 || $m['base_pct'] > 0 || $m['power_pct'] > 0)));
        // v3.15.0 (K1-2, Punkt 2) — die vorhandene Hybridheizung einstellen: nur mit Brennstoff und Zähler der Wärmepumpe
        if ($x['hybrid'] === 'cheapest') {
            if ($h['hybrid'] !== null) $lv['hybrid'] = 'cheapest'; else $h['warnings'][] = ['code' => 'lever_without_meter', 'lever' => 'hybrid'];
        }
        // v3.15.0 (K1-2, Punkt 7, L-K3) — „Wärmepumpe besser einstellen“: Strom des Zählers der Wärmepumpe × JAZ von ÷ JAZ bis (wie die
        // Werkstatt je Zähler, nur mit eigenem Zähler)
        if ($x['hp_jaz_from'] !== null && $x['hp_jaz_from'] != $x['hp_jaz_to']) {
            if (in_array('heat_pump', $roles, true)) $lv['hp_jaz'] = $x['hp_jaz_from'] / $x['hp_jaz_to'];
            else $h['warnings'][] = ['code' => 'lever_without_meter', 'lever' => 'hp_jaz'];
        }
        // v3.15.0 (W4, Lead F4 A) — „§ 14a anmelden“, wo es geht: nur mit einer vorhandenen Wärmepumpe oder Wallbox ohne Modul
        // (WorkshopPara14a). Ohne ein solches Gerät wirkt er nicht, ohne Hinweis: Die Seite schickt ihn wie seine Vorgabe (an) mit,
        // welche Geräte ihn tragen, steht in `p14a.lever_devices`
        if ($x['p14a'] && ($h['p14a']['lever'] ?? []) !== []) $lv['p14a'] = true;
        // v3.15.0 (K1-2, Punkt 7, Lead F7 A) — Preis von Heizöl (€/l) und Pellets (€/kg) wie im Tankbuch, je kWh mit dem Heizwert der
        // Einstellungen; gerechnet wie ein anderer Vertrag (fester Teil bleibt), Schritt „Vertrag“
        foreach ($x['fuel_prices'] as $u => $eur) {
            $keys = array_keys(array_filter($h['carriers'], fn($c) => $c['utility'] === $u && $c['role'] === 'heat'));
            if ($keys === []) { $h['warnings'][] = ['code' => 'tariff_without_meter', 'carrier' => $u]; continue; }
            $ct = $eur * 100.0 / ScenarioDelivery::kwhPerUnit($this->settings, $u);
            foreach ($keys as $k) $lv['contract'][$k] = ['contract_id' => null, 'kind' => 'fuel_price', 'rows' => array_map(fn($r) => ['wp' => $ct, 'bp' => (float)$r['fixed']], $h['carriers'][$k]['rows'])];
        }
        // Verträge: dieselben Monatspreise wie die Werkstatt je Zähler (Angebot aus „Wechsel prüfen“, eigener Preis)
        foreach ($x['tariffs'] as $u => $t) {
            $c = $h['carriers'][$u] ?? null;
            if ($t['kind'] === 'current') continue;
            if ($c === null) { $h['warnings'][] = ['code' => 'tariff_without_meter', 'carrier' => $u]; continue; }
            // das günstigste Angebot für die Menge nach dem übrigen Sparen
            $qty = $this->yearOf($h, $lv)['qty'][$u];
            $r = $this->scenarios->tariffRows($u, $c['meter'], array_values($c['rows']), array_values($qty), $t);
            if ($r['rows'] === null) { $h['warnings'][] = ['code' => $r['reason_code'], 'carrier' => $u]; continue; }
            $lv['contract'][$u] = ['contract_id' => $r['contract_id'], 'kind' => $t['kind'], 'rows' => array_combine(array_keys($c['rows']), $r['rows'])];
        }
        return $lv;
    }

    // ══ Haus ═══════════════════════════════════════════════════════════════

    /**
     * Alles, was die Rechnung vom Haus braucht, einmal gelesen.
     *
     * @return array<string,mixed>
     */
    private function house(array $s, string $today): array
    {
        $warnings = []; $uncounted = []; $carriers = []; $days = [];
        $ok = fn(?array $rows): bool => $rows !== null && array_filter($rows, fn($r) => $r['unit'] !== null && $r['unit'] > 0) !== [];
        $roots = fn(string $u) => Utilities::exists($u) ? array_values(array_filter($this->meters->list($u), fn($m) => MeterService::countsInTotals($m) && MeterService::inService($m))) : [];
        // v3.15.1 (#145) — Zähler einer Gruppe mit gemeinsamem Vertrag einmal als Gruppe (ScenarioHousehold::billedAs)
        $units = function (string $u, array $list): array {
            $out = [];
            foreach ($list as $m) { $x = $this->household->billedAs($u, $m); $out[(string)$x['id']] ??= $x; }
            return array_values($out);
        };
        // v3.15.0 (wkf, L-WKF2) — ein nicht gezählter Zähler mit seinem Namen (additiv `name`, null ohne Namen oder ohne eigenen Zähler),
        // wie `carriers[].name`: Die Seite zeigte bisher die Kennung („m_strom_einlieger_ht“)
        $unc = fn(string $key, string $u, ?array $meter, string $code): array => ['key' => $key, 'utility' => $u, 'meter_id' => $meter !== null ? (string)$meter['id'] : null,
            'name' => $meter !== null && trim((string)($meter['name'] ?? '')) !== '' ? trim((string)$meter['name']) : null, 'reason_code' => $code];
        $add = function (string $key, string $role, string $u, array $meter, ?array $d) use (&$carriers, &$uncounted, $ok, $unc): void {
            if ($d === null) { $uncounted[] = $unc($key, $u, $meter, 'too_few_months'); return; }
            if (!$ok($d['m'])) { $uncounted[] = $unc($key, $u, $meter, 'no_price'); return; }
            $carriers[$key] = ['key' => $key, 'role' => $role, 'utility' => $u, 'meter' => $meter, 'rows' => $d['m'], 'co2' => $d['co2'],
                'heat_a' => $d['heat_a'] ?? 0.0, 'has_heat' => $d['has_heat'] ?? false, 'hdd_base' => $d['hdd_base'] ?? null, 'delivery' => $d['delivery'] ?? false];
        };

        // ── Heizung mit Brennstoff oder Fernwärme ───────────────────────
        $found = false;
        foreach (self::HEAT_UTILITIES as $u) {
            if ($s['heat']['utility'] !== null && $s['heat']['utility'] !== $u) continue;
            $list = $s['heat']['meter_id'] !== null ? array_filter([$this->meters->target($u, $s['heat']['meter_id'])]) : $units($u, $roots($u));
            if ($list !== []) $found = true;
            foreach (array_values($list) as $i => $m) $add($u . ($i > 0 ? '_' . ($i + 1) : ''), 'heat', $u, $m, $this->household->meterMonths($u, $m, $warnings, $s['model'], $s['regression']));
        }
        if ($s['heat']['meter_id'] !== null && !$found) throw new NotFoundException('meter not found');
        // ── Strom: Hausanschluss, dazu eigene Zählpunkte (Wärmepumpe, Wallbox) mit ihrem Vertrag ──
        $w = [];
        $pm = $this->household->powerMeter($s['power']['meter_id'], $w);
        foreach ($w as $x) if ($x['code'] !== 'other_power_meters') $warnings[] = $x;
        $power = $this->household->powerData($pm, null, $today, $warnings, $s['model'], $s['regression']);
        if ($pm !== null) $add('strom', 'power', 'strom', $pm, $power['known'] ? ['m' => $power['m'], 'co2' => $power['co2']] : null);
        // v3.15.0 (K1-2, Lead F4) — Subzähler mit eigenem Vertrag hinter dem Anschluss (etwa eine Wärmepumpe mit HT/NT): ihr Geld
        // zählt, ihre Menge steckt im Anschluss; darum kein CO₂ (zählt dort) und `behind`
        foreach (($pm !== null && $power['known'] ? $power['subs'] : []) as $x) {
            $key = 'strom_' . $x['role'];
            for ($i = 2; isset($carriers[$key]); $i++) $key = 'strom_' . $x['role'] . '_' . $i;
            $add($key, $x['role'], 'strom', $x['meter'], ['co2' => 0.0] + $x['d']);
            if (isset($carriers[$key])) $carriers[$key]['behind'] = 'strom';
        }
        $seen = [];
        foreach ($roots('strom') as $m) {
            $role = (string)Utilities::roleOf('strom', $m);
            if ($pm !== null && ((string)$m['id'] === (string)$pm['id'] || (!empty($pm['is_group']) && ($m['meter_group_id'] ?? null) === $pm['id']))) continue;
            // weitere Haushaltszähler (Einliegerwohnung, Garten) gehören nicht zu diesem Anschluss: genannt, nicht gezählt
            if ($role === 'household') { $uncounted[] = $unc('strom', 'strom', $m, 'other_household_meter'); continue; }
            $m = $this->household->billedAs('strom', $m);   // v3.15.1 (#145) — HT und NT einer Wärmepumpe: die Gruppe, einmal
            if (isset($seen[(string)$m['id']])) continue;
            $seen[(string)$m['id']] = true;
            $d = $this->household->meterMonths('strom', $m, $warnings, $s['model'], $s['regression']);
            if ($d !== null) $d['co2'] = $power['co2'];
            $key = 'strom_' . $role;
            for ($i = 2; isset($carriers[$key]); $i++) $key = 'strom_' . $role . '_' . $i;
            $add($key, $role, 'strom', $m, $d);
        }
        // ── Wasser ──────────────────────────────────────────────────────
        $list = $s['water']['meter_id'] !== null ? [$this->meters->target('wasser', $s['water']['meter_id'])] : $roots('wasser');
        if ($list === [null]) throw new NotFoundException('meter not found');
        foreach ($list as $m) $add(isset($carriers['wasser']) ? 'wasser_' . count($carriers) : 'wasser', 'water', 'wasser', $m, $this->household->meterMonths('wasser', $m, $warnings, $s['model'], $s['regression']));
        // v3.15.1 (#145) — ein gemeinsamer Vertrag über Zähler mit verschiedenen Aufgaben (Haushalt und Wallbox): Sie bleiben einzeln, sein
        // fester Betrag zählt einmal, am ersten gezählten Zähler (wie ConsumptionService::contractScope, `primary`)
        $shared = [];
        foreach ($carriers as $k => $c) {
            $gid = (string)($c['meter']['meter_group_id'] ?? '');
            if ($gid === '' || isset($shared[$gid]) || $this->consumption->contractScope($c['utility'], $c['meter'])[1] === null) continue;
            $shared[$gid] = true; $w = [];
            $g = $this->household->meterMonths($c['utility'], $this->meters->groupTarget($c['utility'], $gid) ?? $c['meter'], $w, $s['model'], $s['regression']);
            foreach ($c['rows'] as $m => $_) $carriers[$k]['rows'][$m]['fixed'] += (float)($g['m'][$m]['fixed'] ?? 0.0);
            $carriers[$k]['meter']['shared_contract'] = $gid;   // ein Angebot vergleicht seine festen Kosten mit diesem Vertrag (#134)
        }

        for ($m = 1; $m <= 12; $m++) {
            foreach ($carriers as $c) $days[$m] ??= (int)$c['rows'][$m]['days'];
            $days[$m] ??= (int)date('t', mktime(12, 0, 0, $m, 1, (int)substr($today, 0, 4) + 1));
        }
        $heatKey = array_key_first(array_filter($carriers, fn($c) => $c['role'] === 'heat'));
        $warm = array_filter($carriers, fn($c) => $c['has_heat']);
        $limit = (float)($warm !== [] ? reset($warm)['hdd_base'] : $this->settings->get('hdd_base_temp', 15.0));
        $dd = $this->degreeDayCarriers($carriers, $heatKey, $warnings);
        $roomOk = ($warm !== [] || $dd !== []) && count($this->consumption->hddNormals($limit)) === 12;

        // ── Winter ──────────────────────────────────────────────────────
        $winter = $warm !== [] || $dd !== [] ? $this->scenarios->winterPresets($limit) : null;
        $pct = match ($s['weather']['kind']) { 'cold' => $winter['cold_pct'] ?? null, 'mild' => $winter['mild_pct'] ?? null,
            'year' => $this->yearWinter((int)$s['weather']['year'], $limit), default => 0.0 };
        if ($pct === null) $warnings[] = ['code' => 'weather_unavailable'];

        // ── PV: das vorhandene Grundjahr ────────────────────────────────
        $pv = $this->household->pvYear($today, $warnings);
        $priced = $pv !== null && array_filter($pv['feed_ct'], fn($x) => $x !== null) !== [];
        if ($pv !== null) {
            if (!$priced) $uncounted[] = $unc('pv_einspeisung', 'pv_einspeisung', null, 'no_price');
        }
        // v3.15.0 (K1-2, L-K1 F4, Lead F3) — Heizanteil aus dem Sommer: am eigenen Zähler der Wärmepumpe eine Regel für alle
        // Hebel (Heizanteil je Monat in den Zeilen), am Hausanschluss nur gemerkt (yearOf, Faktor des Stroms). Am Hausanschluss mit
        // eigener PV zählt die selbst genutzte Sonne zum Verbrauch, wie im Raster.
        foreach ($dd as $k => $src) {
            $c = $carriers[$k];
            $use = [];
            foreach ($c['rows'] as $m => $r) $use[$m] = (float)$r['qty'] + ($src === 'household' && $pv !== null ? max(0.0, (float)$pv['months'][$m]['base']['gen'] - (float)$pv['months'][$m]['base']['feed']) : 0.0);
            $split = self::summerSplit($use, $days, AnomalyService::SUMMER_REF_MONTHS);
            $carriers[$k]['dd'] = ['source' => $src, 'limit' => (float)($c['hdd_base'] ?? $this->consumption->hddBaseFor($c['meter'])), 'use' => $use] + $split;
            if ($src === 'own_meter') foreach ($c['rows'] as $m => $r) $carriers[$k]['rows'][$m]['heat_share'] = (float)$r['qty'] > 0 ? $split['heat'][$m] / (float)$r['qty'] : 0.0;
        }
        $heatLevers = $s['saving']['room_delta'] != 0.0 || $s['weather']['kind'] !== 'normal' || $s['invest']['roof'] || $s['invest']['roof_heat_pct'] > 0
            || array_filter($s['saving']['measures'], fn($x) => $x['active'] && $x['heat_pct'] > 0) !== [];
        if ($heatLevers) foreach ($dd as $k => $src) $warnings[] = ['code' => $src === 'household' ? 'heat_share_from_summer_household' : 'heat_share_from_summer', 'carrier' => $k];
        $days_ = $this->measuredDays($today, $limit);
        $eff = $s['heat']['efficiency'] ?? ($heatKey === 'fernwaerme' ? 1.0 : ScenarioDelivery::ASSUMED['efficiency_old']);
        $h = ['s' => $s, 'today' => $today, 'days' => $days, 'carriers' => $carriers, 'uncounted' => $uncounted, 'warnings' => $warnings, 'missing' => [], 'heat_key' => $heatKey,
              'limit' => $limit, 'room_ok' => $roomOk, 'winter' => $winter, 'winter_pct' => (float)($pct ?? 0.0), 'pv' => $pv, 'feed_priced' => $priced, 'power_meter' => $pm, 'efficiency' => $eff,
              'surface' => $s['heat']['surface'] ?? $this->surfaceFromYear(), 'phys' => $days_, 'memo' => new \ArrayObject(), 'power_co2' => $power['co2'],
              'wd' => Registry::current($this->settings)->workshopData($today)];
        // v3.15.0 (K1-2, Punkt 6) — EEG 2027 (Länderkern): bis zur Verkündung nur der Hinweis, danach die Grenze der Einspeisung.
        // v3.15.0 (eeg2, L-EEG2-1 F2 A) — Grenze und Vergütung am Tag der Inbetriebnahme der neuen PV (erster Tag des Folgemonats)
        $h['commissioning'] = ScenarioHousehold::newPvCommissioning($today);
        $h['feed_cap'] = $this->feedInCapRule !== null ? ($this->feedInCapRule)($h['commissioning'])
            : Registry::current($this->settings)->charges()->newPvFeedInCap($h['commissioning']);
        // v3.15.0 (K2) — Dämmung aus der Physik, begrenzt auf die gemessene Heizwärme im Normaljahr (der gewählte Winter
        // ändert den Vorschlag nicht; die Gradtagzahl ist auch die des Normals)
        $heatKwh = null;
        if ($heatKey !== null) {
            $q0 = $this->fuelOf(['winter_pct' => 0.0] + $h, $carriers[$heatKey], self::levers());
            $heatKwh = array_sum($q0['heat']) * $eff;
        }
        $h['insulation'] = $this->insulationOf($h, $heatKwh);
        // Güte der Wärmepumpe: an dem Haus geeicht, wie es heute ist
        if ($heatKey !== null && $days_ !== null) {
            $q = $this->fuelOf($h, $carriers[$heatKey], self::levers());
            $h['quality'] = HeatingPhysics::quality($days_['days'], array_map(fn($x) => $x * $eff, $q['heat']), array_map(fn($x) => $x * $eff, $q['base']), ScenarioDelivery::ASSUMED['jaz']);
            // v3.15.1 (#147) — die Güte der neuen Wärmepumpe (`quality_new`) getrennt: Die Arbeitszahl aus einem Angebot ändert weder die
            // Heizkurve von heute noch eine vorhandene Hybridheizung
            $h['quality_new'] = $h['quality'];
            $jaz = $s['invest']['jaz'];
            if ($jaz !== null) {
                // eine eingegebene Jahresarbeitszahl gilt für die gewählte Heizfläche, nur Wärmepumpe
                for ($i = 0; $i < 3; $i++) {
                    $got = HeatingPhysics::split($days_['days'], array_map(fn($x) => $x * $eff, $q['heat']), array_map(fn($x) => $x * $eff, $q['base']), 'heat_pump', $s['invest']['surface_new'] ?? $h['surface'], $h['quality_new'])['jaz'];
                    if ($got > 0) $h['quality_new'] *= $jaz / $got;
                }
            }
        }
        // v3.15.0 (K1-2, Punkt 2) — vorhandene Hybridheizung: Heizung mit Brennstoff und ein Zähler der Wärmepumpe (eigener
        // Zählpunkt oder Subzähler mit eigenem Vertrag); rechenbar nur mit Tagen und Güte
        $pumps = array_keys(array_filter($carriers, fn($c) => $c['role'] === 'heat_pump'));
        $h['hybrid'] = $heatKey !== null && $pumps !== [] && isset($h['quality']) && $h['quality'] > 0 ? ['key' => $pumps[0]] : null;
        // v3.15.0 (W4) — § 14a: Vorbelegung wie die Karte, einmal je Anfrage (null ohne Para14aService oder außerhalb des Länderkerns)
        $basis = $this->para14a !== null && $pm !== null ? $this->para14a->workshopBasis($today, (string)$pm['id'], !empty($pm['is_group'])) : null;
        $h['p14a'] = $basis !== null ? WorkshopPara14a::context($basis, $s['p14a'], $carriers) : null;
        // v3.15.0 (co2w, E90) — CO₂-Preis ab einem Jahr: einmal je Anfrage, mit dem Aufschlag je kWh und Jahr der Brennstoffe
        $h['co2s'] = $this->co2Scenario($s, $carriers);
        return $h;
    }

    /**
     * v3.15.0 (co2w, E90) — das CO₂-Szenario der Prognose für die Werkstatt. Preis je Tonne und erstes Jahr aus der Anfrage
     * (`money.co2_scenario_eur_t`, `money.co2_scenario_from`; ein eigener Wert gilt nur für diese Rechnung), sonst aus den
     * Einstellungen `co2_price_scenario_eur_t` / `co2_price_scenario_from`: dieselbe Quelle wie die Karte „Was wäre wenn“ der
     * Prognose (ForecastService, leer = aus). Null ohne Preis.
     *
     * `ct` ist der Aufschlag je kWh mit Umsatzsteuer je Energieträger und Kalenderjahr ab `from`, aus
     * Co2CostService::scenarioDeltaCtPerKwh: dieselbe Funktion, dieselben Energieträger und Faktoren wie die Prognose (Szenario
     * gegen den Preis des Jahres, ab dem letzten veröffentlichten Preis dieser als Annahme). Energieträger ohne Faktor (Strom,
     * Fernwärme, Pellets, Wasser) oder ein Land ohne CO₂-Preis fehlen in `ct`; dann ändert das Szenario nichts.
     *
     * @param array<string,array<string,mixed>> $carriers
     * @return array{eur_t:float,from:int,origin:string,from_origin:string,ct:array<string,array<int,float>>}|null
     */
    private function co2Scenario(array $s, array $carriers): ?array
    {
        $own = $s['money']['co2_scenario_eur_t'];
        $set = $this->settings->get('co2_price_scenario_eur_t');
        $eur = $own ?? (is_numeric($set) ? (float)$set : null);
        if ($eur === null) return null;
        $ownFrom = $s['money']['co2_scenario_from'];
        $from = $ownFrom ?? (int)$this->settings->get('co2_price_scenario_from', 2028);
        $ct = [];
        foreach ($carriers as $c) {
            $u = (string)$c['utility'];
            if (isset($ct[$u]) || Co2CostService::factorFor($this->settings, $u) === null) continue;
            // Kalenderjahre der Monatszeilen bis zum letzten Jahr des längsten Verlaufs (ScenarioMoney::SEARCH_MONTHS), dazu `from`
            // selbst („+x € im Jahr“); ohne Preis oder Schema (null) zählt der Energieträger nicht
            $first = min(array_map(fn($r) => (int)substr((string)$r['ym'], 0, 4), $c['rows']));
            $years = [];
            for ($y = max($from, $first); $y <= max($from, $first + intdiv(ScenarioMoney::SEARCH_MONTHS, 12) + 1); $y++) {
                $x = Co2CostService::scenarioDeltaCtPerKwh($this->settings, $u, $eur, $y);
                if ($x === null) { $years = null; break; }
                $years[$y] = $x;
            }
            if ($years !== null) $ct[$u] = $years;
        }
        return ['eur_t' => $eur, 'from' => $from, 'origin' => $own !== null ? 'entered' : 'settings',
                'from_origin' => $ownFrom !== null ? 'entered' : ($this->settings->isStored('co2_price_scenario_from') ? 'settings' : 'default'), 'ct' => $ct];
    }

    /**
     * v3.15.0 (co2w, E90) — der Aufschlag des CO₂-Szenarios in einem Jahr der Werkstatt (`yearOf`) über den Zeitraum. Jeder Monat
     * des Normaljahrs hat seinen Kalendermonat (`ym` der Prognose seines Zählers, Lead F2 A); Jahr p des Zeitraums sind dieselben
     * Monate p − 1 Jahre später. Ein Monat kostet Menge × Aufschlag seines Kalenderjahrs, ab Januar des Szenariojahrs (wie die
     * Prognose je Monat). `kwh` ist die Menge der Brennstoffe mit Aufschlag im Jahr (Gruppe ScenarioMoney::CO2_GROUP), `rate` je
     * Jahr des Zeitraums Euro je kWh dieser Menge (Summe ÷ Menge, damit die Gruppe in „Wie sicher ist das?“ mit dem Winter geht),
     * `parts` die Zeilen des Rechenwegs (Jahr, Energieträger, Kalenderjahr, Monate, kWh, ct).
     *
     * @return array{kwh:float,rate:array<int,float>,eur:array<int,float>,parts:array<int,list<array<string,mixed>>>,full:float}
     */
    private function co2Plan(array $h, array $y): array
    {
        $cs = $h['co2s']; $kwh = 0.0; $eur = []; $parts = []; $full = 0.0;
        $last = intdiv(ScenarioMoney::SEARCH_MONTHS, 12);
        foreach ($h['carriers'] as $k => $c) {
            $u = (string)$c['utility'];
            if (!isset($cs['ct'][$u])) continue;
            foreach ($c['rows'] as $m => $row) {
                $q = (float)($y['qty'][$k][$m] ?? 0.0);
                $kwh += $q;
                $cal0 = (int)substr((string)$row['ym'], 0, 4);
                // ein volles Jahr ab dem Szenario („+x € im Jahr“): jeder Monat mit dem Aufschlag des ersten Jahres mit Szenario
                $full += $q * ($cs['ct'][$u][max($cs['from'], $cal0)] ?? 0.0) / 100.0;
                for ($p = 1; $p <= $last; $p++) {
                    $ct = $cs['ct'][$u][$cal0 + $p - 1] ?? null;
                    if ($ct === null) continue;
                    $eur[$p] = ($eur[$p] ?? 0.0) + $q * $ct / 100.0;
                    $pk = $k . '|' . ($cal0 + $p - 1);
                    $parts[$p][$pk] ??= ['carrier' => $k, 'utility' => $u, 'cal_year' => $cal0 + $p - 1, 'months' => 0, 'kwh' => 0.0, 'ct' => $ct];
                    $parts[$p][$pk]['months']++; $parts[$p][$pk]['kwh'] += $q;
                }
            }
        }
        $rate = [];
        if ($kwh > 0) foreach ($eur as $p => $e) $rate[$p] = $e / $kwh;
        return ['kwh' => $kwh, 'rate' => $rate, 'eur' => $eur, 'parts' => array_map('array_values', $parts), 'full' => $full];
    }

    /** Heizfläche aus dem Baujahr (Annahme): ab 2009 Fußbodenheizung, ab 1995 größere Heizkörper, sonst alte. */
    private function surfaceFromYear(): string
    {
        $y = $this->settings->get('baujahr');
        return !is_numeric($y) ? 'old' : ((int)$y >= 2009 ? 'floor' : ((int)$y >= 1995 ? 'large' : 'old'));
    }

    /**
     * v3.15.0 (K1-2, L-K1 F4, Lead F1) — Heizungen, für die die App kein Heizmodell hat und die der Gradtagweg rechnet:
     *   own_meter  eine Wärmepumpe mit eigenem Zähler (auch Gruppe), solange die Prognose sie ohne Wetter rechnet
     *   household  der Hausanschluss, wenn das Haus mit eigenem Strom heizt und es weder eine Heizung mit Brennstoff noch einen
     *              Zähler der Wärmepumpe gibt (Licht im Winter zählt mit: eher zu hoch, s. roomEffect). v3.15.0 (co2w, L-W4c) —
     *              „mit eigenem Strom“ ist die eine Regel UtilityWeather::heatsWithOwnPower (B-49): Misst ein Heizwärme-Zähler
     *              die Wärme (Miete mit zentraler Wärmepumpe), heizt der Strom des Haushalts nicht, wie bei § 14a
     * Ohne gemessenen Sommer (summerMeasured) bleibt der Zähler draußen, mit Hinweis. Eine Wärmepumpe mit Wettermodell und Gas
     * mit Heizmodell rechnen weiter mit dem Modell der App.
     *
     * @param array<string,array<string,mixed>> $carriers
     * @param list<array<string,mixed>> $warnings
     * @return array<string,string> Schlüssel → Quelle
     */
    private function degreeDayCarriers(array $carriers, ?string $heatKey, array &$warnings): array
    {
        $out = [];
        $pumps = in_array('heat_pump', array_column($carriers, 'role'), true);
        $ownPower = fn(): bool => UtilityWeather::heatsWithOwnPower($this->settings->all(), Utilities::exists('waerme') ? $this->meters->list('waerme') : []);
        foreach ($carriers as $k => $c) {
            if ($c['has_heat']) continue;
            $src = match (true) {
                $c['role'] === 'heat_pump' => 'own_meter',
                $k === 'strom' && $heatKey === null && !$pumps && $ownPower() => 'household',
                default => null,
            };
            if ($src === null) continue;
            if (!$this->summerMeasured($c['utility'], $c['meter'])) { $warnings[] = ['code' => 'summer_base_missing', 'carrier' => $k]; continue; }
            $out[$k] = $src;
        }
        return $out;
    }

    /**
     * Hat der Zähler einen gemessenen Sommer? Mindestens ein Monat aus AnomalyService::SUMMER_REF_MONTHS, gemessen (nicht
     * verteilt), nach einer Zäsur und mit genug Tagen (`min_days_period`, wie die Prognose). Sonst wäre die Grundlast geraten.
     */
    private function summerMeasured(string $utility, array $meter): bool
    {
        $min = (int)$this->settings->get('min_days_period', 20);
        foreach ($this->consumption->forMeter($utility, $meter) as $r) {
            if (in_array((int)($r['month'] ?? 0), AnomalyService::SUMMER_REF_MONTHS, true) && empty($r['interpolated']) && empty($r['pre_baseline'])
                && (int)($r['days'] ?? 0) >= $min) return true;
        }
        return false;
    }

    /**
     * Gradtagweg, Teil 1 (rein): Grundlast je Tag = Mittel der Tagesmengen der Sommermonate; was ein Monat darüber braucht, ist
     * Heizung. `$winterBase` hebt die Grundlast an (untere Grenze am Hausanschluss).
     *
     * @param array<int,float> $qty   Menge je Monat
     * @param array<int,int> $days    Tage je Monat
     * @param list<int> $summer       Sommermonate
     * @return array{base_day:float,heat:array<int,float>}
     */
    public static function summerSplit(array $qty, array $days, array $summer, float $winterBase = 1.0): array
    {
        $rates = array_map(fn(int $m) => $days[$m] > 0 ? $qty[$m] / $days[$m] : 0.0, $summer);
        $base = array_sum($rates) / max(1, count($rates));
        $heat = [];
        foreach ($qty as $m => $q) $heat[$m] = max(0.0, $q - $base * $winterBase * $days[$m]);
        return ['base_day' => $base, 'heat' => $heat];
    }

    /** Gradtagweg, Teil 2: Verhältnis der Heizgradtage des Normals im Monat bei der verschobenen Heizgrenze (1 ohne Heizgradtage). */
    private function roomRatio(float $limit, float $delta, int $month): float
    {
        $now = $this->hdd($month, $limit);
        return $now > 0 ? $this->hdd($month, $limit + $delta) / $now : 1.0;
    }

    /** Änderung der Heizung im Hausanschluss in einem Monat (kWh, negativ = weniger): Raum, Winter, Maßnahmen, Dach. */
    private function householdHeatChange(array $h, array $dd, array $lv, int $m): float
    {
        $f = 1.0 + ($h['winter_pct'] ?? 0.0) / 100.0;
        foreach ($lv['measures'] as $x) $f *= 1.0 - (float)($x['heat_pct'] ?? 0.0) / 100.0;
        if ($lv['tech']['roof'] > 0) $f *= 1.0 - $lv['tech']['roof'] / 100.0;
        $r = $lv['room'] != 0.0 ? $this->roomRatio($dd['limit'], $lv['room'], $m) : 1.0;
        return $dd['heat'][$m] * ($r * $f - 1.0);
    }

    /**
     * Was „Raumtemperatur ± Grad“ an einem Energieträger spart (kWh im Jahr, ohne andere Hebel), für `values`. Heizmodell: a ×
     * ΔHGT, Spanne (v3.15.0 skw) mit der Heizwärme a × HGT und der Heizgrenze ± ROOM_LIMIT_SPREAD wie der Gradtagweg. Gradtagweg: Mitte mit der Heizgrenze des Zählers, Spanne mit der Grenze ± ROOM_LIMIT_SPREAD; am Hausanschluss reicht
     * die untere Grenze bis zur Grundlast × WINTER_BASE_MAX. Annahme beider: Die Arbeitszahl bleibt gleich.
     *
     * @return array{method:string,kwh:float,low:?float,high:?float,qty:float,limit:float,base_day:?float,heat_kwh:?float}|null
     */
    private function roomEffect(array $c, float $delta, float $limit): ?array
    {
        $qty = array_sum(array_map(fn($r) => (float)$r['qty'], $c['rows']));
        $saved = function (array $heat, float $at) use ($delta): float {
            $s = 0.0;
            foreach ($heat as $m => $x) $s += $x * (1.0 - $this->roomRatio($at, $delta, $m));
            return $s;
        };
        if ($c['has_heat']) {
            $b = (float)($c['hdd_base'] ?? $limit); $s = 0.0;
            for ($m = 1; $m <= 12; $m++) $s += (float)$c['heat_a'] * ($this->hdd($m, $b + $delta) - $this->hdd($m, $b));
            // v3.15.0 (skw, L-SK4) — Spanne wie im Gradtagweg: dieselbe Heizwärme a × HGT(b) je Monat, das Verhältnis der
            // Heizgradtage bei der Heizgrenze b ± ROOM_LIMIT_SPREAD; die Mitte bleibt a × ΔHGT
            $heat = [];
            for ($m = 1; $m <= 12; $m++) $heat[$m] = (float)$c['heat_a'] * $this->hdd($m, $b);
            $all = [-$s, $saved($heat, $b - self::ROOM_LIMIT_SPREAD), $saved($heat, $b + self::ROOM_LIMIT_SPREAD)];
            return ['method' => 'heat_model', 'kwh' => -$s, 'low' => min($all), 'high' => max($all), 'qty' => $qty, 'limit' => $b, 'base_day' => null, 'heat_kwh' => array_sum($heat)];
        }
        $dd = $c['dd'] ?? null;
        if ($dd === null) return null;
        $all = [];
        foreach ([-self::ROOM_LIMIT_SPREAD, 0.0, self::ROOM_LIMIT_SPREAD] as $d) $all[] = $saved($dd['heat'], $dd['limit'] + $d);
        if ($dd['source'] === 'household') {
            $low = self::summerSplit($dd['use'], array_map(fn($r) => (int)$r['days'], $c['rows']), AnomalyService::SUMMER_REF_MONTHS, self::WINTER_BASE_MAX)['heat'];
            foreach ([-self::ROOM_LIMIT_SPREAD, 0.0, self::ROOM_LIMIT_SPREAD] as $d) $all[] = $saved($low, $dd['limit'] + $d);
        }
        return ['method' => $dd['source'] === 'household' ? 'degree_days_household' : 'degree_days', 'kwh' => $all[1], 'low' => min($all), 'high' => max($all),
                'qty' => array_sum($dd['use']), 'limit' => $dd['limit'], 'base_day' => $dd['base_day'], 'heat_kwh' => array_sum($dd['heat'])];
    }

    /** Heizgradtage eines gemessenen Jahres gegen das Normal in %; null ohne volles Jahr. */
    private function yearWinter(int $year, float $limit): ?float
    {
        $sum = 0.0; $n = 0;
        foreach ($this->consumption->dayTemperatures() as $d => $t) if (str_starts_with((string)$d, $year . '-') && isset($t['avg'])) { $sum += max(0.0, $limit - (float)$t['avg']); $n++; }
        $normal = array_sum(array_map(fn($x) => (float)$x['mean'], $this->consumption->hddNormals($limit)));
        return $n >= self::FULL_YEAR && $normal > 0 ? round(($sum / $normal - 1.0) * 100.0, 1) : null;
    }

    /**
     * Gemessene Tage voller Jahre vor heute (höchstens DAY_YEARS), sonst die Tage des Normals (geglättet, `normal`).
     *
     * @return array{source:string,years:list<int>,days:array<string,mixed>,raw:array<string,array<string,mixed>>}|null
     */
    private function measuredDays(string $today, float $limit): ?array
    {
        $temps = $this->consumption->dayTemperatures();
        $y0 = (int)substr($today, 0, 4) - 1;
        $list = []; $years = [];
        for ($y = $y0; $y > $y0 - 10 && count($years) < self::DAY_YEARS; $y--) {
            $one = [];
            foreach ($temps as $d => $t) if (str_starts_with((string)$d, $y . '-') && isset($t['avg'])) $one[] = ['date' => (string)$d, 't' => (float)$t['avg']];
            if (count($one) >= self::FULL_YEAR) { $list = array_merge($one, $list); $years[] = $y; }
            elseif ($years !== []) break;
        }
        if ($years !== []) return ['source' => 'measured', 'years' => array_reverse($years), 'days' => HeatingPhysics::days($list, $limit), 'raw' => $temps];
        $climate = $this->consumption->climate();
        for ($ts = mktime(12, 0, 0, 1, 1, $y0); (int)date('Y', $ts) === $y0; $ts += 86400) {
            $a = $climate->dayAvg(date('Y-m-d', $ts));
            if ($a === null) return null;
            $list[] = ['date' => date('Y-m-d', $ts), 't' => (float)$a];
        }
        return ['source' => 'climate_normal', 'years' => [$y0], 'days' => HeatingPhysics::days($list, $limit), 'raw' => $temps];
    }

    /**
     * Das Stundenraster des Hauses für HomeSolar. Quelle des Tagesgangs (`profile`):
     *   measured  Viertelstunden: mit PV das Grundjahr der Haushaltsrechnung, ohne PV der eigene Netzbezug
     *   shapes    sonst die zwei Tagesgänge, also zwei Raster (`even`, `evening`)
     * Null ohne Hausanschluss mit Preis.
     *
     * @return array{use:array<int,float>,profile:string,year:int,grids:array<string,array<string,mixed>>,base:array<string,array<string,mixed>>,sun:bool}|null
     */
    private function gridOf(array $h): ?array
    {
        $memo = $h['memo'];
        // erst bauen, wenn eine Rechnung die Sonne braucht (ohne PV kostet „heute“ und Sparen keine Simulation)
        if (!$memo->offsetExists('grid')) $memo['grid'] = $this->grid($h);
        return $memo['grid'];
    }

    /** Baut das Raster, s. gridOf(). @return array<string,mixed>|null */
    private function grid(array $h): ?array
    {
        $c = $h['carriers']['strom'] ?? null;
        if ($c === null) return null;
        $pv = $h['pv'];
        $series = $pv !== null && $pv['source'] === 'intervals' ? $pv['series'] : null;
        $own = $series === null && $pv === null ? $this->ownLoad($h) : null;
        $known = $h['phys']['years'] ?? [];
        $year = (int)($series['year'] ?? $own['year'] ?? ($known !== [] ? $known[count($known) - 1] : (int)substr($h['today'], 0, 4) - 1));
        $clock = $this->clock($year);
        $n = count($clock['m']);
        $sum = fn(array $x) => array_map(fn($i) => $x[4 * $i] + $x[4 * $i + 1] + $x[4 * $i + 2] + $x[4 * $i + 3], range(0, $n - 1));

        // Sonne je Stunde: Monate nach dem Normal, Tage nach der gemessenen Einstrahlung, im Tag nach dem Sonnenstand; mit
        // eigener PV nach ihrer gemessenen Erzeugung
        $sun = null;
        $rad = ScenarioHousehold::radiationShape(fn(int $m): ?float => $this->consumption->climate()->radPerDay($m), $h['days']);
        $raw = $h['phys']['raw'] ?? [];
        $lat = (float)$this->settings->get('latitude', 51.0); $lon = (float)$this->settings->get('longitude', 10.0);
        $dayRad = []; $monthRad = array_fill(1, 12, 0.0); $hasRad = array_fill(1, 12, true); $doy = [];
        $hours = []; $firstM = [];
        foreach ($clock['d'] as $t => $d) { $hours[$d] = ($hours[$d] ?? 0) + 1; $firstM[$d] = $clock['m'][$t]; }
        $daysIn = array_count_values($firstM); ksort($daysIn);
        foreach ($firstM as $d => $m) {
            $date = $doy[$d] = date('Y-m-d', mktime(12, 0, 0, 1, 1 + $d, $year));
            $v = $raw[$date]['rad'] ?? null;
            if (!is_numeric($v)) $hasRad[$m] = false; else { $dayRad[$d] = max(0.0, (float)$v); $monthRad[$m] += $dayRad[$d]; }
        }
        if ($series !== null) {
            $gen = $sum($series['gen']); $total = array_sum($gen);
            if ($total > 0) $sun = array_map(fn($x) => $x / $total, $gen);
        } elseif ($rad !== null || !in_array(false, $hasRad, true)) {
            if ($rad === null) { $all = array_sum($monthRad); $rad = $all > 0 ? array_map(fn($x) => $x / $all, $monthRad) : null; }
            if ($rad !== null) {
                $sun = []; $of = [];
                foreach ($clock['d'] as $t => $d) {
                    $m = $clock['m'][$t];
                    $of[$d] ??= HomeSolar::sunHours($d + 1, $lat, $lon, date('I', mktime(12, 0, 0, 1, 1 + $d, $year)) === '1');
                    $share = $hasRad[$m] && $monthRad[$m] > 0 ? $dayRad[$d] / $monthRad[$m] : 1.0 / $daysIn[$m];
                    $sun[$t] = $rad[$m] * $share * $of[$d][$clock['h'][$t]];
                }
            }
        }
        // Gewichte im Tag: Heizen nach Heizgradstunden (Tagesgang der Temperatur), Laden im Ladefenster
        $hw = []; $ew = []; $hd = []; $wd = []; $cntW = [];
        foreach ($clock['d'] as $t => $d) {
            $x = $raw[$doy[$d]] ?? null; $hour = $clock['h'][$t];
            $hd[$t] = isset($x['avg'], $x['min'], $x['max'])
                ? max(0.0, $h['limit'] - ((float)$x['avg'] + ((float)$x['max'] - (float)$x['min']) / 2.0 * cos(2 * M_PI * ($hour + 0.5 - ScenarioHousehold::WARMEST_HOUR) / 24.0))) : 1.0;
            $wd[$d] = ($wd[$d] ?? 0.0) + $hd[$t];
            $in = false;
            foreach (ScenarioHousehold::EV_CHARGING[$h['s']['ev']['charging']] as [$a, $b]) if ($hour * 60 >= $a && $hour * 60 < $b) { $in = true; break; }
            $ew[$t] = $in ? 1.0 : 0.0; $cntW[$d] = ($cntW[$d] ?? 0) + ($in ? 1 : 0);
        }
        foreach ($clock['d'] as $t => $d) {
            $hw[$t] = $wd[$d] > 0 ? $hd[$t] / $wd[$d] : 1.0 / $hours[$d];
            $ew[$t] = $cntW[$d] > 0 ? $ew[$t] / $cntW[$d] : 1.0 / $hours[$d];
        }
        $common = ['m' => $clock['m'], 'd' => $clock['d'], 'hours' => $hours, 'days_in' => $daysIn, 'hw' => $hw, 'ew' => $ew, 'sun' => $sun ?? array_fill(0, $n, 0.0), 'date' => $doy];
        $grids = [];
        if ($series !== null) {
            $r = $sum($series['import']); $e = $sum($series['feed']); $ch = $sum($series['charge']); $dis = $sum($series['discharge']);
            $cons = [];
            foreach ($r as $t => $v) $cons[$t] = max(0.0, $gen[$t] - $e[$t] + $v + $dis[$t] - $ch[$t]);
            $grids['measured'] = $common + ['r' => $r, 'e' => $e, 'c' => $cons];
        } elseif ($own !== null) {
            $r = $sum($own['load']); $mo = array_fill(1, 12, 0.0);
            foreach ($r as $t => $v) $mo[$clock['m'][$t]] += $v;
            foreach ($r as $t => $v) { $m = $clock['m'][$t]; $r[$t] = $mo[$m] > 0 ? $v * $c['rows'][$m]['qty'] / $mo[$m] : 0.0; }
            $grids['measured'] = $common + ['r' => $r, 'e' => array_fill(0, $n, 0.0), 'c' => $r];
        } else {
            // v3.15.0 (K1-2, Punkt 5) — dazu die Tagesgänge nur für die Grenzen (HomeSolar::EDGE_SHAPES); die Mitte bleibt bei SHAPES
            foreach ([...HomeSolar::SHAPES, ...HomeSolar::EDGE_SHAPES] as $name) {
                $shape = HomeSolar::shape($name); $cons = $r = $e = [];
                foreach ($clock['m'] as $t => $m) {
                    $b = $pv['months'][$m]['base'] ?? null;
                    $use = $b !== null ? max(0.0, $b['gen'] - $b['feed'] + $b['import']) : (float)$c['rows'][$m]['qty'];
                    $g = $b !== null && $sun !== null && $rad !== null && $rad[$m] > 0 ? $b['gen'] * $sun[$t] / $rad[$m] : 0.0;
                    $x = $use / $daysIn[$m] * $shape[$clock['h'][$t]] * 24.0 / $hours[$clock['d'][$t]];
                    $cons[$t] = $x; $r[$t] = max(0.0, $x - $g); $e[$t] = max(0.0, $g - $x);
                }
                $grids[$name] = $common + ['r' => $r, 'e' => $e, 'c' => $cons];
            }
        }
        $base = array_map(fn($g) => HomeSolar::run($g, ['r' => $g['r'], 'e' => $g['e']], 0.0, 0.0), $grids);
        $use = array_fill(1, 12, 0.0);
        foreach (reset($grids)['c'] as $t => $v) $use[$clock['m'][$t]] += $v;
        return ['use' => $use, 'profile' => isset($grids['measured']) ? 'measured' : 'shapes', 'year' => $year, 'grids' => $grids, 'base' => $base, 'sun' => $sun !== null];
    }

    /** Netzbezug des Hausanschlusses in Viertelstunden aus dem jüngsten vollen Jahr (Haus ohne PV). @return array{year:int,load:list<float>}|null */
    private function ownLoad(array $h): ?array
    {
        if ($this->intervals === null || $h['power_meter'] === null || !empty($h['power_meter']['is_group'])) return null;
        $y0 = (int)substr($h['today'], 0, 4) - 1;
        for ($y = $y0; $y > $y0 - 3; $y--) {
            $v = $this->intervals->energy('strom', (string)$h['power_meter']['id'], $y);
            if ($v === null) continue;
            $month = $this->intervals->localClock($y)['month'];
            $have = $all = array_fill(1, 12, 0);
            foreach ($month as $t => $m) { $all[$m]++; if (($v[$t] ?? null) !== null) $have[$m]++; }
            foreach ($all as $m => $n) if ($have[$m] < ScenarioPv::SLOT_SHARE * $n) continue 2;
            return ['year' => $y, 'load' => array_map(fn($x) => (float)($x ?? 0.0), array_slice(array_pad($v, count($month), null), 0, count($month)))];
        }
        return null;
    }

    /** Ortszeit je Stunde eines Jahres: Monat, Tag (ab 0), Stunde. @return array{m:list<int>,d:list<int>,h:list<int>} */
    private function clock(int $year): array
    {
        $out = ['m' => [], 'd' => [], 'h' => []];
        if ($this->intervals !== null) {
            $c = $this->intervals->localClock($year);
            for ($t = 0, $n = count($c['month']); $t + 3 < $n; $t += 4) { $out['m'][] = $c['month'][$t]; $out['d'][] = $c['day'][$t]; $out['h'][] = intdiv($c['minute'][$t], 60); }
            return $out;
        }
        for ($d = 0, $ts = mktime(12, 0, 0, 1, 1, $year); (int)date('Y', $ts) === $year; $d++, $ts += 86400) {
            for ($h = 0; $h < 24; $h++) { $out['m'][] = (int)date('n', $ts); $out['d'][] = $d; $out['h'][] = $h; }
        }
        return $out;
    }

    // ══ Ein Jahr mit Stellschrauben ════════════════════════════════════════

    /** Menge eines Zählers mit Heizanteil nach Wetter und Sparen, getrennt in Heizung und Rest. @return array{heat:array<int,float>,base:array<int,float>} */
    private function fuelOf(array $h, array $c, array $lv): array
    {
        $rows = array_values($c['rows']);
        // v3.15.0 (K1-2, L-K1 F4) — ohne Heizmodell der Gradtagweg: Heizung × Verhältnis der Heizgradtage, als Änderung in kWh
        // (heat_a 1), damit ScenarioService::quantities dieselbe Formel rechnet wie mit dem Heizmodell (a × ΔHGT)
        $dd = ($c['dd'] ?? null) !== null && $c['dd']['source'] === 'own_meter' ? $c['dd'] : null;
        if ($dd !== null) $c = ['has_heat' => true, 'heat_a' => 1.0] + $c;
        if ($lv['room'] != 0.0 && $c['has_heat']) {
            foreach ($rows as $i => $r) {
                if ($dd !== null) { $rows[$i]['hdd_delta'] = (float)$r['qty'] * (float)($r['heat_share'] ?? 0.0) * ($this->roomRatio($dd['limit'], $lv['room'], $i + 1) - 1.0); continue; }
                $b = (float)($c['hdd_base'] ?? $h['limit']);
                $now = $this->hdd($i + 1, $b); $new = $this->hdd($i + 1, $b + $lv['room']);
                $rows[$i]['hdd_delta'] = $new - $now;
            }
        }
        $measures = $lv['measures'];
        if ($lv['tech']['roof'] > 0) $measures[] = ['heat_pct' => $lv['tech']['roof'], 'base_pct' => 0.0];
        $qty = array_map(fn($r) => (float)$r['qty'], $rows);
        $l = ['hdd' => true, 'heat_a' => $c['heat_a'], 'winter_pct' => $c['has_heat'] ? $h['winter_pct'] : 0.0, 'baseload_pct' => -$lv['hot_water'], 'measures' => $measures];
        $all = ScenarioService::quantities($rows, $qty, $l);
        $rest = ScenarioService::quantities($rows, $qty, ['measures' => [...$measures, ['heat_pct' => 100.0, 'base_pct' => 0.0]]] + $l);
        $out = ['heat' => [], 'base' => []];
        foreach ($all as $i => $q) { $out['base'][$i + 1] = $rest[$i]; $out['heat'][$i + 1] = max(0.0, $q - $rest[$i]); }
        return $out;
    }

    private function hdd(int $month, float $base): float
    {
        return (float)($this->consumption->hddNormal($month, $base)['mean'] ?? 0.0);
    }

    /**
     * Ein Jahr des Hauses mit Stellschrauben: je Energieträger Menge und Euro je Monat, als Mitte und Grenzen.
     *
     * @return array<string,mixed> `qty`, `eur` (key → Monat → Wert), `low`, `high` (Euro im Jahr), `total`, `co2`, `missing`, `reason_code`, Technik
     */
    private function yearOf(array $h, array $lv): array
    {
        $mk = md5(serialize($lv));
        if (isset($h['memo'][$mk])) return $h['memo'][$mk];
        $out = ['qty' => [], 'eur' => [], 'co2' => [], 'missing' => [], 'reason_code' => null, 'heating' => null, 'sun' => null];
        $tech = $lv['tech']; $days = $h['days'];
        // v3.15.0 (k7b) — erster Durchgang des Hybrids „immer das Günstigere“ mit Modul 2 gewählt (module2Again)
        $m2 = $tech['heating'] === 'hybrid' && $tech['mode'] === 'cheapest' && empty($lv['p14a_ct']) && ($h['p14a'] ?? null) !== null
            && WorkshopPara14a::module2Fixed($h['p14a'], $h['pv'] !== null || $tech['pv'] > 0 || $tech['plug'] > 0);
        $hpDay = null; $hpPower = array_fill(1, 12, 0.0);
        // v3.15.0 (K1-2) — Änderung der Menge von Subzählern hinter dem Anschluss (`behind`): steckt im Anschluss und in seinem Abzug
        $behind = array_fill(1, 12, 0.0);
        $price = $this->priceOf($h, $lv);
        $cost = function (string $k, int $m, float $q, float $less = 0.0) use ($h, $lv, $price): ?float {
            $r = $h['carriers'][$k]['rows'][$m]; $u = $price($k, $m);
            if ($u === null) return $q > 0 ? null : (float)$r['fixed'];
            $fixed = isset($lv['contract'][$k]) ? (float)$lv['contract'][$k]['rows'][$m]['bp'] : (float)$r['fixed'];
            return $fixed + $u * max(0.0, $q - (float)$r['deduct'] - $less);
        };
        $fail = function (string $code, ?string $missing = null) use (&$out, $tech): void {
            $out['reason_code'] ??= $code;
            if ($missing !== null) $out['missing'][] = ['key' => $missing, 'for' => $tech['heating'] === 'district' && str_starts_with($missing, 'district') ? 'district' : (str_starts_with($missing, 'pellet') ? 'pellets' : 'solar')];
        };

        foreach ($h['carriers'] as $k => $c) {
            if ($k === 'strom') continue;
            $q = match ($c['role']) {
                'water' => array_map(fn($r) => (float)$r['qty'] * (1.0 - $lv['water'] / 100.0), $c['rows']),
                'heat', 'heat_pump' => null,
                default => array_map(fn($r) => (float)$r['qty'], $c['rows']),
            };
            $drop = false;
            if ($q === null) {
                $f = $this->fuelOf($h, $c, $lv);
                $q = []; foreach ($days as $m => $_) $q[$m] = $f['heat'][$m] + $f['base'][$m];
                // v3.15.0 (K1-2, Punkt 2) — vorhandene Hybridheizung eingestellt: Modell gegen Modell, die Änderung auf die Mengen
                if ($lv['hybrid'] !== null && $tech['heating'] === 'stay' && ($k === $h['heat_key'] || $k === $h['hybrid']['key'])) {
                    $x = $h['memo']['eh|' . md5(serialize([$lv['room'], $lv['hot_water'], $lv['measures'], $lv['contract'], $tech['roof']]))] ??= $this->existingHybrid($h, $lv, $price);
                    $out['existing'] = $x;
                    foreach ($days as $m => $_) $q[$m] = max(0.0, $q[$m] + ($k === $h['heat_key'] ? $x['fuel_change'][$m] : $x['power_change'][$m]));
                }
                // v3.15.0 (K1-2, Punkt 7) — „Wärmepumpe besser einstellen“: ihr Strom × JAZ von ÷ JAZ bis (nach allen anderen Hebeln)
                if ($c['role'] === 'heat_pump' && $lv['hp_jaz'] != 1.0) foreach ($days as $m => $_) $q[$m] *= $lv['hp_jaz'];
                if ($k === $h['heat_key'] && $tech['heating'] !== 'stay') {
                    // v3.15.0 (k7b) — Modul 2 gewählt: Reicht die erste Aufteilung für die Frage, ob die Wärmepumpe heizt (heatingYear
                    // mit `$firstOnly`), braucht der erste Durchgang weder die zweite Aufteilung noch einen Stundenlauf
                    if ($m2 && !isset($h['memo']['h|' . self::heatKey($lv)]) && ($first = $this->heatingYear($h, $lv, $f, $price, true)) !== null
                        && ($again = $this->module2Again($h, $lv, $first, $out['qty'], $first['power'])) !== null) {
                        return empty($lv['mid_only']) ? ($h['memo'][$mk] = $again) : $again;
                    }
                    $x = $h['memo'][$hk = 'h|' . self::heatKey($lv)] ?? $this->heatingYear($h, $lv, $f, $price);
                    // v3.15.0 (K1-2) — in der Suche hängt „immer das Günstigere“ an der Größe der PV: jede Kombination kommt nur einmal,
                    // gemerkt hielte sie nur Speicher (Tage der Aufteilung je Kombination)
                    if (empty($lv['mid_only']) || $tech['mode'] !== 'cheapest') $h['memo'][$hk] = $x;
                    if ($x['reason_code'] !== null) { $fail($x['reason_code'], $x['missing'] ?? null); }
                    else {
                        $q = $x['fuel']; $hpPower = $x['power']; $hpDay = $x['raw_days'] ?? null; $drop = $tech['heating'] !== 'hybrid';
                        if ($x['district'] !== null) { $out['qty']['district'] = $x['district']['qty']; $out['eur']['district'] = $x['district']['eur']; $out['co2']['district'] = $x['district']['co2']; }
                        if (($x['pellets_new'] ?? null) !== null) { $out['qty']['pellets_new'] = $x['pellets_new']['qty']; $out['eur']['pellets_new'] = $x['pellets_new']['eur']; $out['co2']['pellets_new'] = $x['pellets_new']['co2']; }
                    }
                    $out['heating'] = $x;
                } elseif ($k === $h['heat_key']) $out['heating'] = ['fuel_before' => $q, 'fuel' => $q, 'jaz' => null, 'share' => 0.0, 'split' => $f];
            }
            foreach ($days as $m => $_) {
                $out['qty'][$k][$m] = $drop ? 0.0 : $q[$m];
                // nur Wärmepumpe oder Fernwärme: der Anschluss ist abgemeldet, der Grundpreis fällt weg
                $out['eur'][$k][$m] = $drop ? 0.0 : $cost($k, $m, $q[$m]);
                $f = is_array($c['co2']) ? $c['co2'][$m] : $c['co2'];
                $out['co2'][$k][$m] = $f !== null ? $out['qty'][$k][$m] * $f : 0.0;
                if (($c['behind'] ?? null) !== null && abs($d = $out['qty'][$k][$m] - (float)$c['rows'][$m]['qty']) > 1e-9) $behind[$m] += $d;
            }
        }

        // v3.15.0 (k7b) — Modul 2 gewählt: Ob der Hybrid „immer das Günstigere“ den zweiten Durchgang braucht und mit welchem
        // Grenzpreis, steht schon nach der Heizung fest (WorkshopPara14a::module2Fixed); der erste Durchgang braucht dann keinen
        // Stundenlauf. Dieselbe Rechnung von § 14a wie unten, nur ohne Netzbezug je Stunde (der hier nichts entscheidet)
        if ($m2 && ($again = $this->module2Again($h, $lv, $out['heating'], $out['qty'], $hpPower)) !== null) {
            return empty($lv['mid_only']) ? ($h['memo'][$mk] = $again) : $again;
        }

        // ── Strom am Hausanschluss und Sonne ────────────────────────────
        $sun = null; $evMonths = null;
        if (isset($h['carriers']['strom'])) {
            $rows = $h['carriers']['strom']['rows'];
            [$factor, $ev] = $this->powerFactors($h, $lv);
            if ($lv['ev'] > 0) $evMonths = $ev;   // v3.15.0 (W4) — für § 14a der neuen Wallbox
            $direct = [];
            foreach ($days as $m => $_) $direct[$m] = (float)$rows[$m]['qty'] * $factor[$m] + $ev[$m] + $hpPower[$m] + $behind[$m];
            $kwp = $tech['pv'] + ($tech['plug'] > 0 ? $tech['plug'] * HomeSolar::PLUG_FACTOR : 0.0);
            $yield = $this->newYield($h, $tech);
            if ($kwp > 0) {
                if ($yield === null) { $fail('pv_yield_open', 'pv_yield_per_kwp'); $yield = 0.0; }
                if ($tech['pv'] > 0 && $this->newFeedCt($h, $tech['pv']) === null) $fail('feed_in_open', 'feed_in_ct');
            }
            // v3.15.0 (K1-2, Punkt 9) — Balkonkraftwerk: Der Wechselrichter (Länderkern, 800 VA, Annahme 800 W) begrenzt die Erzeugung je
            // Stunde; ohne Grenze im Länderkern ist es nicht rechenbar (Lead F9 A, keine Zahl im Code)
            $genCap = null;
            if ($tech['plug'] > 0) {
                $pl = $h['wd']['PLUG_IN_LIMITS'] ?? null;
                if ($pl === null) $fail('plug_limit_unknown'); else $genCap = (float)$pl['inverter_va'] / 1000.0;
            }
            $needsGrid = $h['pv'] !== null || $yield > 0;
            $edges = ['flat' => ['import' => $direct, 'feed' => array_fill(1, 12, 0.0)]];
            // v3.15.0 (K1-2, Punkt 6) — EEG 2027: Gilt die verkündete Grenze für die neue PV (ScenarioHousehold::capApplies), kappt sie die
            // zusätzliche Einspeisung je Stunde bei Anteil × kWp; „offen“ rechnet beides, gekappt nur als Grenze der Spanne (`~cap`)
            $rule = $h['feed_cap'] ?? null;
            $capMode = $tech['pv'] > 0 && ($rule['status'] ?? null) === 'in_force' ? ScenarioHousehold::capApplies($h['s']['invest']['smart_meter'], $tech['pv'], $rule) : 'none';
            $capKwh = $capMode !== 'none' ? (float)$rule['share'] * $tech['pv'] : null;
            $out['feed_cap'] = $capMode !== 'none' ? ['applies' => $capMode, 'share' => (float)$rule['share'], 'kwh_per_hour' => $capKwh, 'source' => (string)$rule['source']] : null;
            if ($needsGrid) {
                $edges = [];
                foreach ($this->gridOf($h)['grids'] as $name => $g) {
                    // die Suche braucht nur die Mitte (Geld): die Rechenwege nur für die Grenzen spart sie sich (dieselbe Mitte)
                    if (!empty($lv['mid_only']) && self::edgeOnly($name)) continue;
                    $b = $this->gridOf($h)['base'][$name];
                    foreach ($capMode === 'range' && empty($lv['mid_only']) ? [null, $capKwh] : [$capMode === 'always' ? $capKwh : null] as $cap) {
                        $one = $this->simulate($h, $name, $factor, $hpDay, $lv['ev'] > 0 ? $ev : null, $yield, $tech['battery'], md5(serialize([$factor, $lv['ev'], $hpDay === null ? null : self::heatKey($lv)])),
                            $hpDay === null || $tech['mode'] !== 'cheapest', $cap, $genCap);
                        $e = ['import' => [], 'feed' => [], 'cut' => $one['cut'], 'clipped' => $one['clipped']];
                        foreach ($days as $m => $_) {
                            $e['import'][$m] = max(0.0, (float)$rows[$m]['qty'] + $one['import'][$m] - $b['import'][$m] + $behind[$m]);
                            $e['feed'][$m] = $one['feed'][$m] - $b['feed'][$m];
                        }
                        // v3.15.0 (W4) — Netzbezug der neuen Wärmepumpe für § 14a: derselbe Lauf ohne sie (Stunde für Stunde, mit Speicher);
                        // die Wärmepumpe kommt zuletzt dazu, die Sonne deckt zuerst den Haushalt (L-B3b F1). Ohne sie ist es der Lauf von
                        // „Heizung bleibt“ (gemerkt, in der Suche einmal je Größe der PV)
                        if ($hpDay !== null && ($h['p14a'] ?? null) !== null) {
                            $no = $this->simulate($h, $name, $factor, null, $lv['ev'] > 0 ? $ev : null, $yield, $tech['battery'], md5(serialize([$factor, $lv['ev'], null])), true, $cap, $genCap);
                            foreach ($days as $m => $_) $e['hp_grid'][$m] = max(0.0, $one['import'][$m] - $no['import'][$m]);
                        }
                        $edges[$capMode === 'range' && $cap !== null ? $name . '~cap' : $name] = $e;
                    }
                }
            } elseif ($tech['battery'] > 0) $out['battery_idle'] = true;   // ein Speicher ohne Sonne bringt nichts

            $ctNew = $tech['plug'] > 0 ? 0.0 : ($tech['pv'] > 0 ? $this->newFeedCt($h, $tech['pv']) : null);
            $tot = [];
            foreach ($edges as $name => $e) {
                $sum = 0.0;
                foreach ($days as $m => $_) {
                    $p = $cost('strom', $m, $e['import'][$m], $behind[$m]);
                    $fBase = $h['pv'] !== null ? (float)$h['pv']['months'][$m]['base']['feed'] : 0.0;
                    $ctOld = $h['pv'] !== null ? $h['pv']['feed_ct'][$m] : null;
                    $d = $e['feed'][$m];
                    // mehr Einspeisung einer neuen Anlage zu ihrer Vergütung, sonst zu der des Vertrags
                    $ct = $d > 0 && $kwp > 0 ? ($ctNew ?? 0.0) : ($ctOld ?? 0.0);
                    $f = -($fBase * ($ctOld ?? 0.0) + $d * $ct) / 100.0;
                    $tot[$name]['strom'][$m] = $p; $tot[$name]['feed'][$m] = $f; $tot[$name]['kwh'][$m] = $e['import'][$m]; $tot[$name]['fed'][$m] = $fBase + $d;
                    $sum = $p === null ? null : ($sum === null ? null : $sum + $p + $f);
                }
                $tot[$name]['sum'] = $sum;
                $tot[$name]['cut'] = array_sum($e['cut'] ?? [0.0]); $tot[$name]['clipped'] = array_sum($e['clipped'] ?? [0.0]);
                if (isset($e['hp_grid'])) $tot[$name]['hp_grid'] = $e['hp_grid'];   // v3.15.0 (W4)
            }
            // v3.15.0 (K1-2, Punkt 5) — die Mitte aus den Tagesgängen der Mitte, die Grenzen aus allen (EDGE_SHAPES nur dort)
            $midTot = array_filter($tot, fn($n) => !self::edgeOnly($n), ARRAY_FILTER_USE_KEY);
            $avg = function (string $k, int $m) use ($midTot): ?float { $s = 0.0; foreach ($midTot as $x) { if ($x[$k][$m] === null) return null; $s += $x[$k][$m]; } return $s / count($midTot); };
            // v3.15.0 (W4) — Netzbezug der neuen Wärmepumpe als Mitte der Tagesgänge wie die Menge am Hausanschluss
            if ($midTot !== [] && isset(reset($midTot)['hp_grid'])) foreach ($days as $m => $_) $out['hp_grid'][$m] = $avg('hp_grid', $m);
            foreach ($days as $m => $_) {
                $out['qty']['strom'][$m] = $avg('kwh', $m); $out['eur']['strom'][$m] = $avg('strom', $m);
                $out['co2']['strom'][$m] = $out['qty']['strom'][$m] * (float)$h['power_co2'][$m];
                // eine Einspeisung ohne bekannte Vergütung steht in `uncounted`, nicht mit 0 € in der Rechnung
                if (($h['pv'] !== null && $h['feed_priced']) || $yield > 0) { $out['qty']['pv_einspeisung'][$m] = $avg('fed', $m); $out['eur']['pv_einspeisung'][$m] = $avg('feed', $m); $out['co2']['pv_einspeisung'][$m] = 0.0; }
            }
            $sums = array_column($tot, 'sum');
            $mid = in_array(null, $sums, true) ? null : array_sum(array_column($midTot, 'sum')) / count($midTot);
            $out['low'] = $mid !== null ? min($sums) - $mid : 0.0; $out['high'] = $mid !== null ? max($sums) - $mid : 0.0;
            $out['sun'] = ['yield' => $yield, 'edges' => array_map(fn($x) => ['import' => array_sum($x['kwh']), 'feed' => array_sum($x['fed']), 'cut' => $x['cut'], 'clipped' => $x['clipped']], $tot),
                           'inverter_kwh' => $genCap];
        } elseif ($tech['heating'] === 'heat_pump' || $tech['heating'] === 'hybrid' || $tech['pv'] > 0 || $tech['plug'] > 0) $fail('no_power_price');

        // v3.15.0 (W4) — § 14a: eigener Posten `strom_p14a`; mit Modul 2 schaltet ein neuer Hybrid „immer das Günstigere“ mit dem um
        // d + u billigeren Strom um (Lead F6 A, ein zweiter Durchgang)
        if (($h['p14a'] ?? null) !== null) {
            $this->p14aYear($h, $lv, $out, $hpPower, $evMonths);
            if (($out['p14a']['new_module2_ct'] ?? null) !== null && $tech['heating'] === 'hybrid' && $tech['mode'] === 'cheapest' && empty($lv['p14a_ct'])) {
                $again = $this->yearOf($h, ['p14a_ct' => (float)$out['p14a']['new_module2_ct'], 'p14a_force' => 'module2'] + $lv);
                return empty($lv['mid_only']) ? ($h['memo'][$mk] = $again) : $again;
            }
        }

        // das Jahr ist die Summe der gezeigten Beträge je Energieträger: Ein unveränderter bleibt in jeder Stufe auf den Cent gleich
        $total = 0.0;
        foreach ($out['eur'] as $k => $list) { if (in_array(null, $list, true)) { $out['reason_code'] ??= 'no_price'; continue; } $total += round(array_sum($list), 2); }
        $out['total'] = $out['reason_code'] === null ? $total : null;
        $out['low'] = $out['total'] !== null ? $total + ($out['low'] ?? 0.0) : null;
        $out['high'] = $out['total'] !== null ? $total + ($out['high'] ?? 0.0) : null;
        // v3.15.0 (K1-2) — die Suche fragt jede Kombination nur einmal: nichts zu merken (Speicher)
        if (!empty($lv['mid_only'])) return $out;
        return $h['memo'][$mk] = $out;
    }

    /**
     * v3.15.0 (k7b) — Modul 2 gewählt (WorkshopPara14a::module2Fixed): Ob der Hybrid „immer das Günstigere“ den zweiten Durchgang mit
     * dem billigeren Strom braucht und mit welchem Grenzpreis, hängt nur daran, ob die Wärmepumpe heizt. Dieselbe Rechnung von § 14a
     * wie im ersten Durchgang (p14aYear), nur ohne Netzbezug je Stunde, der hier nichts entscheidet. Null: kein zweiter Durchgang.
     *
     * @param array<string,mixed> $heating heatingYear() @param array<string,mixed> $qty Mengen bis hier @param array<int,float> $power Strom der Wärmepumpe
     * @return array<string,mixed>|null das Jahr aus dem zweiten Durchgang
     */
    private function module2Again(array $h, array $lv, array $heating, array $qty, array $power): ?array
    {
        $probe = ['heating' => $heating, 'qty' => $qty, 'hp_grid' => $power, 'missing' => []];
        $this->p14aYear($h, $lv, $probe, $power, null);
        $ct = $probe['p14a']['new_module2_ct'] ?? null;
        return $ct === null ? null : $this->yearOf($h, ['p14a_ct' => (float)$ct, 'p14a_force' => 'module2'] + $lv);
    }

    /**
     * v3.15.0 (W4) — § 14a in einem Jahr (WorkshopPara14a::year): der Betrag als eigener Posten `strom_p14a` (negativ = gespart,
     * Menge und CO₂ 0, Gruppe Strom), Rechenweg in `p14a`, offene Werte in `missing`. Neue Wärmepumpe nur mit `p14a_new` (der
     * Schritt `p14a_new` der Treppe schaltet ihn ein) und nur, wenn ihre Heizung rechenbar ist.
     *
     * @param array<int,float> $hpPower Strom der neuen Wärmepumpe je Monat
     * @param array<int,float>|null $ev Strom des neuen E-Autos je Monat
     */
    private function p14aYear(array $h, array $lv, array &$out, array $hpPower, ?array $ev): void
    {
        $t = $lv['tech'];
        $hp = $lv['p14a_new'] && in_array($t['heating'], ['heat_pump', 'hybrid'], true) && ($out['heating']['reason_code'] ?? null) === null ? $hpPower : null;
        $y = WorkshopPara14a::year(Registry::current($this->settings)->charges(), $h['p14a'], ['lever' => $lv['p14a'], 'qty' => $out['qty'],
            'import' => $out['qty']['strom'] ?? null, 'ev' => $ev, 'hp' => $hp, 'hp_grid' => $out['hp_grid'] ?? null, 'days' => $h['days'], 'sun' => $h['pv'] !== null || $t['pv'] > 0 || $t['plug'] > 0,
            'force' => $lv['p14a_force'] ?? null]);
        if ($y === null) return;
        foreach ($y['missing'] as $x) $out['missing'][] = $x;
        if (array_filter($y['devices'], fn($d) => abs((float)$d['amount_eur']) >= 0.005) !== []) {
            $k = self::P14A_KEY;
            foreach ($h['days'] as $m => $_) { $out['eur'][$k][$m] = -$y['eur'][$m]; $out['qty'][$k][$m] = 0.0; $out['co2'][$k][$m] = 0.0; }
        }
        unset($y['eur']);
        $out['p14a'] = $y;
    }

    /**
     * Wovon die neue Heizung abhängt: ihre Technik, das Dach und alles, was die Wärme oder die Preise ändert. Ohne `$withSun` der
     * Schlüssel der ersten Aufteilung nach dem Netzpreis, die an der Sonne nicht hängt.
     */
    private static function heatKey(array $lv, bool $withSun = true): string
    {
        $t = $lv['tech'];
        // v3.15.0 (K1-2, Punkt 3) — „immer das Günstigere“ hängt über die eigene Sonne auch an PV, Speicher und dem übrigen Strom
        $sun = $withSun && $t['mode'] === 'cheapest' ? [$t['pv'], $t['battery'], $t['plug'], $lv['standby'], $lv['dryer'], $lv['ev']] : null;
        // v3.15.0 (W4) — mit Modul 2 ein billigerer Strom der neuen Wärmepumpe (`p14a_ct`)
        return md5(serialize([$t['heating'], $t['mode'], $t['surface'], $t['roof'], $lv['room'], $lv['hot_water'], $lv['measures'], $lv['contract'], $sun, $lv['p14a_ct'] ?? 0.0]));
    }

    /** Simulation eines Rasters, gleiche Läufe nur einmal. */
    private function simulate(array $h, string $name, array $factor, ?array $hp, ?array $ev, float $yield, float $battery, string $key, bool $keep = true, ?float $feedCap = null,
        ?float $genCap = null): array
    {
        $rk = "r|$name|$key";
        $sk = "$rk|$yield|$battery|$feedCap|$genCap";
        if (isset($h['memo'][$sk])) return $h['memo'][$sk];
        // v3.15.0 (K1-2) — ein Raster nach den Lasten (8.760 Stunden) wird nur gemerkt, wenn andere Größen von PV und Speicher es
        // wieder brauchen (`$keep`); hängt die Last selbst an der Sonne (Umschaltpunkt, Punkt 3), wäre es Speicher ohne Nutzen
        $re = $h['memo'][$rk] ?? null;
        if ($re === null) {
            $day = $hp !== null ? ($h['memo']['d|' . $key] ??= $this->gridDays($h, $hp)) : null;
            $re = HomeSolar::residual($this->gridOf($h)['grids'][$name], $factor, $day['heat'] ?? null, $day['water'] ?? null, $ev);
            if ($keep) $h['memo'][$rk] = $re;
        }
        return $h['memo'][$sk] = HomeSolar::run($this->gridOf($h)['grids'][$name], $re, $yield, $battery, $feedCap, $genCap);
    }

    /** Ein Rechenweg der Sonne nur für die Grenzen der Spanne, nicht für die Mitte: EDGE_SHAPES und die Kappung bei „offen“ (`~cap`). */
    private static function edgeOnly(string $name): bool
    {
        return str_ends_with($name, '~cap') || in_array($name, HomeSolar::EDGE_SHAPES, true);
    }

    /**
     * Strom am Hausanschluss je Monat: Anteil des Verbrauchs, der nach dem Sparen bleibt (Dauerverbrauch, Trockner, Heizung im
     * Anschluss, Maßnahmen), und das Laden des E-Autos. @return array{0:array<int,float>,1:array<int,float>}
     */
    private function powerFactors(array $h, array $lv): array
    {
        $rows = $h['carriers']['strom']['rows']; $days = $h['days'];
        $powerF = 1.0; foreach ($lv['measures'] as $x) $powerF *= 1.0 - ($x['power_pct'] ?? 0.0) / 100.0;
        $factor = []; $ev = [];
        $ddHouse = $h['carriers']['strom']['dd'] ?? null;
        foreach ($days as $m => $n) {
            // mit eigener PV der Verbrauch im Raster (Bezug und selbst genutzte Sonne), sonst der Netzbezug
            $use = $h['pv'] !== null ? $this->gridOf($h)['use'][$m] : (float)$rows[$m]['qty'];
            $cut = $lv['standby'] * 24.0 * $n / 1000.0 + $lv['dryer'] * $n / 7.0;
            // v3.15.0 (K1-2, L-K1 F4, Lead F1 B) — Heizung im Hausanschluss (Gradtagweg): Raum, Winter, Maßnahmen und Dach auf
            // ihren Anteil; gleichmäßig über die Stunden des Monats verteilt (wie Dauerverbrauch und Trockner)
            if ($ddHouse !== null) $cut -= $this->householdHeatChange($h, $ddHouse, $lv, $m);
            // v3.15.1 (#147) — „Strom“ meint den Haushalt: Was ein Subzähler mit eigenem Vertrag misst (`deduct`, etwa eine Wärmepumpe),
            // steckt in dieser Menge, spart aber nicht mit (wie am eigenen Zählpunkt); darunter fällt der Hausanschluss nie
            $sub = min($use, (float)$rows[$m]['deduct']);
            $factor[$m] = $use <= 0 ? 1.0 : ($sub > 0 ? ($sub + max(0.0, $use - $sub - $cut) * $powerF) / $use : max(0.0, 1.0 - $cut / $use) * $powerF);
            $ev[$m] = $lv['ev'] * $n / array_sum($days);
        }
        return [$factor, $ev];
    }

    /** Ertrag der neuen Sonne im Jahr (kWh): PV und Balkonkraftwerk; 0 ohne, null ohne Ertrag je kWp oder Sonnenstand. */
    private function newYield(array $h, array $tech): ?float
    {
        $kwp = $tech['pv'] + ($tech['plug'] > 0 ? $tech['plug'] * HomeSolar::PLUG_FACTOR : 0.0);
        if ($kwp <= 0) return 0.0;
        $per = $this->yieldPerKwp($h);
        return $per === null || !$this->gridOf($h)['sun'] ? null : $kwp * $per;
    }

    /**
     * v3.15.0 (K1-2, Punkt 3) — welcher Anteil des Stroms einer neuen Wärmepumpe im Monat aus eigener Sonne kommt (vorhandene und
     * neue PV, Balkonkraftwerk, Speicher): Bezug mit ihr − Bezug ohne sie, gegen ihren Strom, Stunde für Stunde im Raster, Mittel
     * der Tagesgänge. Null ohne Raster oder ohne Sonne.
     *
     * @param array<string,mixed> $r HeatingPhysics::split
     * @return array<int,float>|null
     */
    private function sunShare(array $h, array $lv, array $r): ?array
    {
        if (!isset($h['carriers']['strom']) || $this->gridOf($h) === null) return null;
        $yield = $this->newYield($h, $lv['tech']) ?? 0.0;
        if ($h['pv'] === null && $yield <= 0) return null;
        [$factor, $ev] = $this->powerFactors($h, $lv);
        $hp = ['day_heat' => $r['day_heat'], 'day_water' => $r['day_water']];
        $cov = array_fill(1, 12, 0.0); $n = 0;
        foreach (array_diff_key($this->gridOf($h)['grids'], array_flip(HomeSolar::EDGE_SHAPES)) as $name => $_) {
            // die erste Aufteilung (Netzpreis) ist für alle Größen der PV dieselbe: das Raster mit ihrer Last bleibt gemerkt
            $with = $this->simulate($h, $name, $factor, $hp, $lv['ev'] > 0 ? $ev : null, $yield, $lv['tech']['battery'], md5(serialize([$factor, $lv['ev'], 'sun', $r['power']])));
            $without = $this->simulate($h, $name, $factor, null, $lv['ev'] > 0 ? $ev : null, $yield, $lv['tech']['battery'], md5(serialize([$factor, $lv['ev'], null])));
            foreach ($cov as $m => $_x) {
                $p = $r['power'][$m];
                $cov[$m] += $p > 1e-9 ? max(0.0, min(1.0, 1.0 - ($with['import'][$m] - $without['import'][$m]) / $p)) : 0.0;
            }
            $n++;
        }
        return array_map(fn($x) => $x / max(1, $n), $cov);
    }

    /**
     * Was eine kWh aus eigener Sonne kostet, die die Wärmepumpe statt der Einspeisung nimmt: die entgangene Vergütung (ct), je Monat.
     * Neue PV: ihre Vergütung; nur ein Balkonkraftwerk: 0; nur die vorhandene PV: ihre Vergütung. Null, wenn sie nicht bekannt ist.
     *
     * @return array<int,float>|null
     */
    private function sunCt(array $h, array $tech): ?array
    {
        if ($tech['pv'] > 0) { $ct = $this->newFeedCt($h, $tech['pv']); return $ct === null ? null : array_fill(1, 12, (float)$ct); }
        if ($tech['plug'] > 0 && $h['pv'] === null) return array_fill(1, 12, 0.0);
        if ($h['pv'] === null || !$h['feed_priced']) return null;
        $out = [];
        foreach ($h['days'] as $m => $_) { $c = $h['pv']['feed_ct'][$m] ?? null; if ($c === null) return null; $out[$m] = (float)$c; }
        return $out;
    }

    /**
     * v3.15.0 (eeg2, L-EEG2-2 F9 A) — eine Wohnung hat in der Regel kein eigenes Dach: dort sucht die Werkstatt keine PV, außer mit
     * eigener Wahl (`invest.pv_kwp`) oder eigenem Satz; das Balkonkraftwerk bleibt (eigene Gruppe `plug`). Eine Stelle für Suche und
     * Werte.
     */
    private function noOwnRoof(array $s): bool
    {
        return $this->settings->get('gebaeudetyp') === 'whg' && $s['invest']['feed_in_ct'] === null && (float)$s['invest']['pv_kwp'] <= 0;
    }

    /**
     * v3.15.0 (eeg2, E72) — Vergütung der neuen PV mit `$kwp` laut Länderkern am Tag ihrer Inbetriebnahme (`$h['commissioning']`,
     * Charges::newPvFeedIn); gemerkt je Leistung. Null außerhalb eines Lands mit Werten oder vor dem Inkrafttreten.
     *
     * @return array<string,mixed>|null
     */
    private function feedInFor(array $h, float $kwp): ?array
    {
        $k = 'feed_in|' . $kwp;
        if (!isset($h['memo'][$k])) $h['memo'][$k] = [Registry::current($this->settings)->charges()->newPvFeedIn($h['commissioning'], $kwp)];
        return $h['memo'][$k][0];
    }

    /**
     * v3.15.0 (eeg2, E72) — womit eine neue PV gerechnet wird (ct/kWh): der eigene Satz, sonst der Vorschlag des Länderkerns
     * (feste Vergütung im Jahr der Inbetriebnahme; ab 20 kW Marktwert ohne Zahl → null). Eine Stelle für Rechnung, Suche und
     * „Preise und Werte“.
     */
    private function newFeedCt(array $h, float $kwp): ?float
    {
        $own = $h['s']['invest']['feed_in_ct'];
        if ($own !== null) return (float)$own;
        $f = $this->feedInFor($h, $kwp);
        return ($f['kind'] ?? null) === 'feed_in_tariff' ? (float)$f['ct'] : null;
    }

    private function yieldPerKwp(array $h): ?float
    {
        $own = $h['s']['invest']['pv_yield_per_kwp'];
        if ($own !== null) return $own;
        // v3.15.0 (K1-2, Punkt 7, L-K3) — PV erweitern: Mit der Größe der vorhandenen PV gilt ihr gemessener Ertrag je kWp (dasselbe Dach)
        $measured = $this->measuredYield($h);
        if ($measured !== null) return $measured;
        $sum = 0.0;
        foreach ($h['days'] as $m => $n) { $r = $this->consumption->climate()->radPerDay($m); if ($r === null) return null; $sum += $r * $n; }
        return $sum > 0 ? $sum * HomeSolar::YIELD_PER_RADIATION : null;
    }

    /**
     * Die Heizung eines Jahres mit neuer Technik: Brennstoff, Strom und Arbeitszahl.
     *
     * @param array{heat:array<int,float>,base:array<int,float>} $f Brennstoff nach Wetter, Sparen und Dämmung
     * @return array<string,mixed>
     */
    private function heatingYear(array $h, array $lv, array $f, callable $price, bool $firstOnly = false): ?array
    {
        $t = $lv['tech']; $eff = $h['efficiency']; $surface = $t['surface'] ?? $h['surface'];
        $heat = array_map(fn($x) => $x * $eff, $f['heat']); $water = array_map(fn($x) => $x * $eff, $f['base']);
        $before = []; foreach ($heat as $m => $_) $before[$m] = $f['heat'][$m] + $f['base'][$m];
        $out = ['reason_code' => null, 'fuel_before' => $before, 'split' => $f, 'surface' => $surface, 'district' => null, 'raw_days' => null, 'jaz' => null, 'share' => 0.0,
                'power' => array_fill(1, 12, 0.0), 'fuel' => array_fill(1, 12, 0.0), 'break_even' => null];
        if ($t['heating'] === 'district') {
            $ct = $h['s']['invest']['district_ct']; $base = $h['s']['invest']['district_base_eur_month'];
            if ($ct === null || $base === null) return ['reason_code' => 'district_price_open', 'missing' => $ct === null ? 'district_ct' : 'district_base_eur_month'] + $out;
            $co2 = (float)$this->settings->get('co2_fernwaerme', 0.0) / 1000.0;
            $out['district'] = ['qty' => [], 'eur' => [], 'co2' => []];
            foreach ($heat as $m => $x) { $q = $x + $water[$m]; $out['district']['qty'][$m] = $q; $out['district']['eur'][$m] = $q * $ct / 100.0 + $base; $out['district']['co2'][$m] = $q * $co2; }
            return $out;
        }
        // v3.15.0 (K1-2, Punkt 7, Lead F8 A) — Pellets als neue Heizung: Wärme ÷ Nutzungsgrad des Kessels (Annahme der App, wie in der
        // Werkstatt je Zähler) = Pellets in kWh, Preis je kg ÷ Heizwert je kg (Einstellungen); ohne Preis nicht rechenbar
        if ($t['heating'] === 'pellets') {
            $ct = $this->pelletCt($h);
            if ($ct === null) return ['reason_code' => 'pellet_price_open', 'missing' => 'pellet_eur_per_kg'] + $out;
            $effNew = ScenarioDelivery::ASSUMED['efficiency_new'];
            $co2 = (float)$this->settings->get('co2_pellets', 0.0) / 1000.0;
            $out['pellets_new'] = ['qty' => [], 'eur' => [], 'co2' => []];
            foreach ($heat as $m => $x) { $q = ($x + $water[$m]) / $effNew; $out['pellets_new']['qty'][$m] = $q; $out['pellets_new']['eur'][$m] = $q * $ct / 100.0; $out['pellets_new']['co2'][$m] = $q * $co2; }
            return $out;
        }
        if (!isset($h['carriers']['strom'])) return ['reason_code' => 'no_power_price'] + $out;
        if (!isset($h['quality_new']) || $h['quality_new'] <= 0) return ['reason_code' => 'no_day_temperatures'] + $out;
        $quality = $h['quality_new'];   // v3.15.1 (#147)
        $be = [];
        // v3.15.0 (W4, Lead F6 A) — mit Modul 2 kostet der Strom der Wärmepumpe d + u weniger (zweiter Durchgang, `p14a_ct` in €/kWh)
        $less = (float)($lv['p14a_ct'] ?? 0.0);
        foreach ($heat as $m => $_) $be[$m] = HeatingPhysics::breakEven((float)($price('strom', $m) ?? 0.0) - $less, (float)($price($h['heat_key'], $m) ?? 0.0), $eff);
        $mode = $t['heating'] === 'heat_pump' ? 'heat_pump' : 'hybrid_' . $t['mode'];
        $d = $h['phys']['days'];
        // v3.15.0 (K1-2, Punkt 4) — mit eingegebener Leistung: im Hybrid übernimmt der Kessel, allein der Heizstab. Die Aufteilung nach
        // dem Netzpreis hängt nicht an der Sonne: in der Suche einmal je Heizung und Dach, nicht je Größe der PV (Laufzeit)
        // v3.15.0 (k7b) — Vorlauf und Arbeitszahlen je Tag einmal je Heizfläche, Dach und Raum (für alle Größen der PV dieselben)
        $tab = $h['memo']['dt|' . md5(serialize([$surface, $quality, $t['roof'], $lv['room']]))]
            ??= HeatingPhysics::dayTable($d, $surface, $quality, 1.0 - $t['roof'] / 100.0, HeatingPhysics::ROOM + $lv['room']);
        $r = $h['memo']['s1|' . self::heatKey($lv, false)] ??= HeatingPhysics::split($d, $heat, $water, $mode, $surface, $quality, 1.0 - $t['roof'] / 100.0,
            HeatingPhysics::ROOM + $lv['room'], $be, $h['s']['invest']['hp_kw'], $tab);
        // v3.15.0 (k7b) — `$firstOnly` (nur für die Frage „heizt die Wärmepumpe überhaupt?“, Modul 2 in yearOf): Der Strom der ersten
        // Aufteilung reicht, wenn die zweite nicht nötig ist (ohne Preis der Sonne) oder den Umschaltpunkt nur senken kann (eigene Sonne
        // in jedem Monat billiger als der Netzpreis): Dann heizt die Wärmepumpe an jedem Tag der ersten Aufteilung auch in der zweiten.
        // Sonst null, und die ganze Rechnung entscheidet
        if ($firstOnly) {
            if ($mode !== 'hybrid_cheapest') return null;
            $ct = $this->sunCt($h, $t);
            if ($ct !== null) {
                if (array_sum($r['power']) <= 0.0) return null;
                foreach ($be as $m => $_) if (!($ct[$m] / 100.0 < (float)($price('strom', $m) ?? 0.0) - $less)) return null;
            }
            return ['first_only' => true, 'power' => $r['power']] + $out;
        }
        // v3.15.0 (K1-2, Punkt 3) — eigene Sonne senkt den Umschaltpunkt: Strom aus ihr kostet die entgangene Vergütung, nicht den
        // Netzpreis. Ein Durchgang: Anteil der Sonne am Strom der Wärmepumpe aus der ersten Aufteilung, dann neu aufgeteilt
        $out['sun_share'] = null;
        if ($mode === 'hybrid_cheapest' && ($ct = $this->sunCt($h, $t)) !== null && ($cov = $this->sunShare($h, $lv, $r)) !== null) {
            foreach ($be as $m => $_) $be[$m] = HeatingPhysics::breakEvenWithSun((float)($price('strom', $m) ?? 0.0) - $less, (float)($price($h['heat_key'], $m) ?? 0.0), $eff, $cov[$m], $ct[$m] / 100.0);
            $r = HeatingPhysics::split($d, $heat, $water, $mode, $surface, $quality, 1.0 - $t['roof'] / 100.0, HeatingPhysics::ROOM + $lv['room'], $be, $h['s']['invest']['hp_kw'], $tab);
            $out['sun_share'] = $cov;
        }
        $out['power'] = $r['power']; $out['fuel'] = array_map(fn($x) => $x / $eff, $r['boiler']); $out['jaz'] = $r['jaz']; $out['share'] = $r['share']; $out['break_even'] = $be;
        $out['rod_kwh'] = $r['rod']; $out['capped_kwh'] = $r['capped']; $out['capped_days'] = $r['capped_days'];
        $out['raw_days'] = ['day_heat' => $r['day_heat'], 'day_water' => $r['day_water']];
        return $out;
    }

    /** v3.15.0 (K1-2, Punkt 7) — Preis von Pellets für eine neue Heizung in ct je kWh: eingegeben je kg, sonst der Länderkern; null ohne. */
    private function pelletCt(array $h): ?float
    {
        $eur = $h['s']['invest']['pellet_eur_per_kg'] ?? ($h['wd']['PELLET_PRICE']['eur_per_kg'] ?? null);
        return $eur === null ? null : (float)$eur * 100.0 / ScenarioDelivery::kwhPerUnit($this->settings, 'pellets');
    }

    /** Preis je Einheit eines Energieträgers im Monat (Euro): aus dem gewählten Vertrag der Stufe 2, sonst aus der Prognose. */
    private function priceOf(array $h, array $lv): \Closure
    {
        return fn(string $k, int $m): ?float => isset($lv['contract'][$k]) ? $lv['contract'][$k]['rows'][$m]['wp'] / 100.0 : ($h['carriers'][$k]['rows'][$m]['unit'] ?? null);
    }

    /**
     * v3.15.0 (K1-2, Punkt 2, Lead F4 A) — die vorhandene Hybridheizung auf den günstigsten Umschaltpunkt eingestellt, Modell gegen
     * Modell. Ohne Wärmezähler kennt die App die Wärme der Wärmepumpe nicht; Annahmen, genannt in `heating.existing`:
     *   heute      die Wärmepumpe liefert an jedem Tag eines Monats denselben Anteil seiner Wärme, höchstens bis HP_FLOW_MAX; ihre
     *              Arbeitszahl je Monat ist das nach der Wärme gewichtete Mittel der Tage (Physik des Hauses, Güte geeicht). So rechnet
     *              das Modell von heute genau den gemessenen Strom und Brennstoff nach.
     *   eingestellt  dieselbe Wärme je Tag neu verteilt („immer das Günstigere“, HeatingPhysics::split), Umschaltpunkt je Monat aus dem
     *              Preis ihres Stroms und des Brennstoffs; Leistung eingegeben (`heat.hp_kw`) oder die höchste gemessene (existingKw).
     * Die Änderung (eingestellt − heute) geht auf die Mengen nach den übrigen Hebeln.
     *
     * @return array<string,mixed>
     */
    private function existingHybrid(array $h, array $lv, callable $price): array
    {
        $hk = $h['heat_key']; $pk = $h['hybrid']['key']; $eff = $h['efficiency'];
        $f = $this->fuelOf($h, $h['carriers'][$hk], $lv);
        $e = $this->fuelOf($h, $h['carriers'][$pk], $lv);
        $load = 1.0 - $lv['tech']['roof'] / 100.0; $room = HeatingPhysics::ROOM + $lv['room'];
        $j = $this->existingJaz($h, $load, $room);
        $qr = $qw = $todayP = [];
        foreach ($h['days'] as $m => $_) {
            [$er, $ew] = self::powerParts($e, $f, $m);
            $qr[$m] = $f['heat'][$m] * $eff + $er * $j['room'][$m];
            $qw[$m] = $f['base'][$m] * $eff + $ew * $j['water'][$m];
        }
        // heute als Modell: je Tag derselbe Anteil (s. oben), Strom = Wärme ÷ Arbeitszahl des Tages
        $d = $h['phys']['days'];
        $todayP = $todayF = array_fill(1, 12, 0.0); $hpToday = 0.0;
        foreach ($d['t'] as $i => $t) {
            $m = $d['m'][$i];
            [$er, $ew] = self::powerParts($e, $f, $m);
            foreach ([[$er * $j['room'][$m], $qr[$m], $d['heat'][$i], $j['cop_room'][$i]], [$ew * $j['water'][$m], $qw[$m], $d['even'][$i], $j['cop_water'][$i]]] as [$hp, $all, $w, $cop]) {
                $x = $hp * $w; $todayP[$m] += $x / $cop; $todayF[$m] += ($all - $hp) * $w / $eff; $hpToday += $x;
            }
        }
        $kw = $h['s']['heat']['hp_kw'] ?? $this->existingKw($h);
        $be = [];
        foreach ($h['days'] as $m => $_) $be[$m] = HeatingPhysics::breakEven((float)($price($pk, $m) ?? 0.0), (float)($price($hk, $m) ?? 0.0), $eff);
        $r = HeatingPhysics::split($d, $qr, $qw, 'hybrid_cheapest', $h['surface'], $h['quality'], $load, $room, $be, $kw);
        $out = ['meter_key' => $pk, 'hp_kw' => $kw, 'hp_kw_source' => $h['s']['heat']['hp_kw'] !== null ? 'entered' : 'measured', 'break_even' => $be,
                'fuel_today' => $todayF, 'power_today' => $todayP, 'fuel' => [], 'power' => $r['power'], 'fuel_change' => [], 'power_change' => [],
                'heat_kwh' => array_sum($qr) + array_sum($qw), 'hp_heat_today' => $hpToday, 'hp_heat' => $r['hp_heat'],
                'jaz_today' => array_sum($todayP) > 0 ? $hpToday / array_sum($todayP) : null, 'jaz' => $r['jaz'], 'capped_kwh' => $r['capped'], 'capped_days' => $r['capped_days']];
        foreach ($h['days'] as $m => $_) {
            $out['fuel'][$m] = $r['boiler'][$m] / $eff;
            $out['fuel_change'][$m] = $out['fuel'][$m] - $todayF[$m];
            $out['power_change'][$m] = $r['power'][$m] - $todayP[$m];
        }
        return $out;
    }

    /**
     * Strom der vorhandenen Wärmepumpe je Monat, getrennt in Raumwärme und Warmwasser: nach ihrem Heizanteil aus dem Sommer
     * (Gradtagweg); ohne ihn im Verhältnis von Heizung und Rest des Brennstoffs. @return array{0:float,1:float}
     */
    private static function powerParts(array $e, array $f, int $m): array
    {
        $all = $e['heat'][$m] + $e['base'][$m];
        if ($e['heat'][$m] > 0.0 || $all <= 0.0) return [$e['heat'][$m], $e['base'][$m]];
        $fa = $f['heat'][$m] + $f['base'][$m];
        $s = $fa > 0 ? $f['heat'][$m] / $fa : 0.0;
        return [$all * $s, $all * (1.0 - $s)];
    }

    /**
     * Arbeitszahl der vorhandenen Wärmepumpe je Tag (Raumwärme bis HP_FLOW_MAX, Warmwasser) und je Monat als das nach der Wärme
     * gewichtete Mittel (Wärme ÷ Strom). @return array{room:array<int,float>,water:array<int,float>,cop_room:list<float>,cop_water:list<float>}
     */
    private function existingJaz(array $h, float $load, float $room): array
    {
        $d = $h['phys']['days'];
        $w = $ws = $v = $vs = array_fill(1, 12, 0.0); $cr = $cw = [];
        foreach ($d['t'] as $i => $t) {
            $m = $d['m'][$i];
            $cr[$i] = HeatingPhysics::cop($h['quality'], min(HeatingPhysics::flow($h['surface'], $t, $load, $room)['flow'], HeatingPhysics::HP_FLOW_MAX), $t);
            $cw[$i] = HeatingPhysics::cop($h['quality'], ScenarioDelivery::HOT_WATER_FLOW, $t);
            $w[$m] += $d['heat'][$i]; $v[$m] += $d['heat'][$i] / $cr[$i];
            $ws[$m] += $d['even'][$i]; $vs[$m] += $d['even'][$i] / $cw[$i];
        }
        $room_ = $water = [];
        for ($m = 1; $m <= 12; $m++) { $room_[$m] = $v[$m] > 0 ? $w[$m] / $v[$m] : 1.0; $water[$m] = $vs[$m] > 0 ? $ws[$m] / $vs[$m] : 1.0; }
        return ['room' => $room_, 'water' => $water, 'cop_room' => $cr, 'cop_water' => $cw];
    }

    /**
     * Leistung der vorhandenen Wärmepumpe ohne Eingabe (Lead F4 A, Annahme): der Monat mit der meisten Wärme je Tag (heute, Winter
     * normal, ohne Hebel) ÷ 24 h. Sie kann mehr, als sie im Mittel dieses Monats geliefert hat; die Grenze ist vorsichtig.
     */
    private function existingKw(array $h): float
    {
        $memo = $h['memo'];
        if ($memo->offsetExists('ekw')) return $memo['ekw'];
        $h0 = ['winter_pct' => 0.0] + $h;
        $f = $this->fuelOf($h0, $h['carriers'][$h['heat_key']], self::levers());
        $e = $this->fuelOf($h0, $h['carriers'][$h['hybrid']['key']], self::levers());
        $j = $this->existingJaz($h, 1.0, HeatingPhysics::ROOM);
        $max = 0.0;
        foreach ($h['days'] as $m => $n) { [$er, $ew] = self::powerParts($e, $f, $m); $max = max($max, ($er * $j['room'][$m] + $ew * $j['water'][$m]) / $n / 24.0); }
        return $memo['ekw'] = round($max, 2);
    }

    /** Strom der Wärmepumpe je Tag des Rasterjahrs: wie an denselben gemessenen Tagen, je Monat auf die Summe aller Jahre gebracht. */
    private function gridDays(array $h, array $r): ?array
    {
        if ($this->gridOf($h) === null) return null;
        $g = reset($this->gridOf($h)['grids']); $d = $h['phys']['days'];
        // v3.15.0 (k7b) — welcher gemessene Tag zu welchem Tag des Rasters gehört, hängt nur am Haus: einmal je Anfrage
        [$at, $monthOf] = $h['memo']['gd'] ??= (function () use ($g, $d): array {
            $monthOf = []; foreach ($g['d'] as $t => $day) $monthOf[$day] = $g['m'][$t];
            return [array_flip($d['date']), $monthOf];
        })();
        $sum = ['heat' => array_fill(1, 12, 0.0), 'water' => array_fill(1, 12, 0.0)]; $want = $sum; $one = ['heat' => [], 'water' => []];
        foreach ($d['m'] as $i => $m) { $want['heat'][$m] += $r['day_heat'][$i]; $want['water'][$m] += $r['day_water'][$i]; }
        foreach ($monthOf as $day => $m) {
            $i = $at[$g['date'][$day]] ?? null;
            $one['heat'][$day] = $i !== null ? $r['day_heat'][$i] : 0.0; $one['water'][$day] = $i !== null ? $r['day_water'][$i] : 0.0;
            $sum['heat'][$m] += $one['heat'][$day]; $sum['water'][$m] += $one['water'][$day];
        }
        foreach (['heat', 'water'] as $k) foreach ($monthOf as $day => $m) {
            $one[$k][$day] = $sum[$k][$m] > 0 ? $one[$k][$day] * $want[$k][$m] / $sum[$k][$m] : $want[$k][$m] / $g['days_in'][$m];
        }
        return $one;
    }

    // ══ Geld und Suche ═════════════════════════════════════════════════════

    /** Anschaffung einer Auswahl nach Posten; `missing` nennt fehlende Kosten. @return array{items:list<array{key:string,eur:float}>,missing:list<array<string,string>>} */
    private static function items(array $costs, array $tech, string $surfaceNow): array
    {
        $items = []; $missing = [];
        $add = static function (string $key, string $cost, float $times = 1.0) use ($costs, &$items, &$missing): void {
            if ($costs[$cost] === null) $missing[] = ['key' => $cost, 'for' => $key];
            else $items[] = ['key' => $key, 'eur' => $costs[$cost] * $times];
        };
        if ($tech['roof'] > 0) $add('roof', 'roof_eur');
        if ($tech['heating'] !== 'stay') $add($tech['heating'], $tech['heating'] . '_eur');
        if ($tech['heating'] !== 'stay' && $tech['heating'] !== 'hybrid' && $costs['disconnect_eur'] !== null) $items[] = ['key' => 'disconnect', 'eur' => $costs['disconnect_eur']];
        if ($tech['surface'] !== null && $tech['surface'] !== $surfaceNow) $add('surface', 'surface_eur');
        if ($tech['pv'] > 0) $add('pv', 'pv_eur_per_kwp', $tech['pv']);
        if ($tech['battery'] > 0) $add('battery', 'battery_eur_per_kwh', $tech['battery']);
        if ($tech['plug'] > 0) $add('plug', 'plug_eur');
        return ['items' => $items, 'missing' => $missing];
    }

    /** Jahreskosten je Gruppe mit eigener Preisentwicklung. @return array<string,float> */
    private static function groups(array $year): array
    {
        $g = ['fuel' => 0.0, 'power' => 0.0, 'water' => 0.0, 'feed_in' => 0.0];
        foreach ($year['eur'] as $k => $list) $g[str_starts_with($k, 'wasser') ? 'water' : ($k === 'pv_einspeisung' ? 'feed_in' : (str_starts_with($k, 'strom') ? 'power' : 'fuel'))] += array_sum($list);
        return $g;
    }

    // ── v3.15.0 (K2) — Richtwerte: eingegeben geht vor, sonst der Länderkern, sonst offen ──────────────

    /**
     * Kosten einer Auswahl mit Richtwerten: PV und Speicher nach Größe, Wärmepumpe, Balkonkraftwerk, Dach aus der Dämmung.
     * Was weder eingegeben noch belegt ist, bleibt null (offen). Die Förderung nie (E83 K-3).
     *
     * @return array<string,?float>
     */
    private function costsFor(array $h, array $tech): array
    {
        $c = $h['s']['costs']; $wd = $h['wd'];
        if ($c['pv_eur_per_kwp'] === null && $tech['pv'] > 0 && isset($wd['PV_EUR_PER_KWP'])) $c['pv_eur_per_kwp'] = WorkshopValues::band($wd['PV_EUR_PER_KWP']['bands'], (float)$tech['pv']);
        if ($c['battery_eur_per_kwh'] === null && $tech['battery'] > 0 && isset($wd['BATTERY_EUR_PER_KWH'])) $c['battery_eur_per_kwh'] = WorkshopValues::band($wd['BATTERY_EUR_PER_KWH']['bands'], (float)$tech['battery']);
        $c['heat_pump_eur'] ??= isset($wd['HEAT_PUMP_EUR']) ? (float)$wd['HEAT_PUMP_EUR']['eur'] : null;
        $c['plug_eur'] ??= isset($wd['PLUG_IN_SOLAR']) ? (float)$wd['PLUG_IN_SOLAR']['eur'] : null;
        $roof = $h['insulation']['parts']['top_floor'] ?? null;
        if ($c['roof_eur'] === null && $roof !== null && $roof['needed']) $c['roof_eur'] = round($roof['eur'][0], 2);
        return $c;
    }

    /** Gibt es für eine Kostenposition einen eingegebenen Wert oder einen Richtwert (für die Suche, vor der Größe)? */
    private function costKnown(array $h, string $key): bool
    {
        if ($h['s']['costs'][$key] !== null) return true;
        $roof = $h['insulation']['parts']['top_floor'] ?? null;
        return match ($key) {
            'pv_eur_per_kwp' => isset($h['wd']['PV_EUR_PER_KWP']), 'battery_eur_per_kwh' => isset($h['wd']['BATTERY_EUR_PER_KWH']),
            'heat_pump_eur' => isset($h['wd']['HEAT_PUMP_EUR']), 'plug_eur' => isset($h['wd']['PLUG_IN_SOLAR']),
            'roof_eur' => $roof !== null && $roof['needed'],
            default => false,
        };
    }

    /** Anteil der Heizwärme, den „Dach dämmen“ spart: eingegeben, sonst aus der Dämmung (0 = offen). */
    private function roofPct(array $h): float
    {
        $own = (float)$h['s']['invest']['roof_heat_pct'];
        $roof = $h['insulation']['parts']['top_floor'] ?? null;
        return $own > 0 ? $own : (float)(($roof !== null && $roof['needed'] ? $roof['heat_pct'][0] ?? null : null) ?? 0.0);
    }

    /**
     * Geldangaben einer Auswahl mit Richtwerten (L-K2 F3): Wartung der PV je kWp, Ersatz des Speichers nach seiner
     * Lebensdauer zu einem Anteil seines Preises. Eingegebenes geht vor; ohne Richtwert bleibt die Wartung 0 und der Ersatz
     * leer (wie bisher). Zins und Laufzeit setzt money() nur, wenn geliehen wird.
     *
     * @param list<array{key:string,eur:float}> $items
     * @return array<string,mixed>
     */
    private function moneyFor(array $h, array $tech, array $items): array
    {
        $m = $h['s']['money']; $wd = $h['wd'];
        $m['maintenance_eur_year'] ??= $tech['pv'] > 0 && isset($wd['PV_OPERATION']) ? round($tech['pv'] * (float)$wd['PV_OPERATION']['eur_per_kwp_year'], 2) : 0.0;
        if ($m['replacements'] === null) {
            $m['replacements'] = [];
            $battery = array_values(array_filter($items, fn($i) => $i['key'] === 'battery'))[0]['eur'] ?? null;
            if ($battery !== null && isset($wd['BATTERY'])) {
                $m['replacements'][] = ['key' => 'battery', 'after_years' => (int)$wd['BATTERY']['life_years'], 'eur' => round($battery * (float)$wd['BATTERY']['replacement_share'], 2)];
            }
        } elseif ($tech['battery'] <= 0) {
            // v3.15.1 (#144) — auch der eigene Betrag für den Speicher zählt nur mit einem Speicher (wie der Richtwert)
            $m['replacements'] = array_values(array_filter($m['replacements'], fn($x) => $x['key'] !== 'battery'));
        }
        return $m;
    }

    /**
     * Dämmung je Bauteil aus Hausangaben, Länderkern und gemessener Heizwärme (WorkshopValues::insulation). `ask` nennt
     * fehlende Hausangaben; die App fragt danach, statt still 100 m² anzunehmen (Konzept 4).
     *
     * @return array{ask:list<string>,reason_code:?string,parts:array<string,?array<string,mixed>>,degree_days:?float,heat_kwh:?float}
     */
    private function insulationOf(array $h, ?float $heatKwh): array
    {
        $ask = [];
        $living = $this->settings->isEntered('wohnflaeche_m2') ? (float)$this->settings->get('wohnflaeche_m2') : null;
        if ($living === null) $ask[] = 'wohnflaeche_m2';
        $type = $this->settings->isStored('gebaeudetyp') ? (string)$this->settings->get('gebaeudetyp') : null;
        if ($type === null) $ask[] = 'gebaeudetyp';
        $year = is_numeric($this->settings->get('baujahr')) ? (int)$this->settings->get('baujahr') : null;
        if ($year === null) $ask[] = 'baujahr';
        $out = ['ask' => $ask, 'reason_code' => null, 'parts' => [], 'degree_days' => null, 'heat_kwh' => $heatKwh];
        $reason = match (true) {
            $h['wd'] === [] => 'no_country_values',
            $ask !== [] => 'house_data_missing',
            !isset(WorkshopValues::NEIGHBOURS[$type]) => 'not_estimated_for_type',
            default => null,
        };
        if ($reason !== null) return ['reason_code' => $reason] + $out;
        $n = fn(float $b): array => array_map(fn($x) => (float)$x['mean'], $this->consumption->hddNormals($b));
        $g = WorkshopValues::degreeDays($n(WorkshopValues::G_LIMIT), $n(WorkshopValues::G_LIMIT - 0.5), $n(WorkshopValues::G_LIMIT + 0.5));
        if ($g === null) return ['reason_code' => 'no_degree_days'] + $out;
        // gemessen vor Tabelle: verliert das Haus weniger, als die Pauschalwerte sagen, sind seine Bauteile besser
        $basement = $this->settings->get('beheizter_keller') ? 1 : 0;
        $k = WorkshopValues::calibration($h['wd'], (float)$living, (string)$type, (int)$year, $g, $heatKwh, $basement) ?? 1.0;
        foreach (WorkshopValues::PARTS as $p) $out['parts'][$p] = WorkshopValues::insulation($h['wd'], $p, (float)$living, (string)$type, (int)$year, $g, $heatKwh, $k, $basement);
        return ['degree_days' => $g, 'heated_basement' => $basement === 1] + $out;
    }

    /**
     * v3.15.1 (#144) — wofür die eingetragene Förderung höchstens zählt: neue Heizung mit allem, was dazugehört (Heizflächen, Abmelden
     * des Gasanschlusses, Umbau für § 14a), und das Dach; zur Miete das Balkonkraftwerk. Nicht für PV, Speicher und, im
     * Eigenheim, das Balkonkraftwerk: Eine Zusage für die Wärmepumpe machte sonst eine kleine PV zum Geschenk. Eine Regel für
     * Suche, gewählte Lösung und „Wie sicher“.
     *
     * @param list<array{key:string,eur:float}> $items
     */
    private static function fundable(array $items, array $tech, bool $tenant): float
    {
        $keys = [...($tech['heating'] !== 'stay' ? [$tech['heating'], 'surface', 'disconnect', 'p14a'] : []), 'roof', ...($tenant ? ['plug'] : [])];
        return (float)array_sum(array_column(array_filter($items, fn($i) => in_array($i['key'], $keys, true)), 'eur'));
    }

    /** Geld einer Auswahl gegen den Vergleich; `reason_code`, wenn etwas fehlt. @return array<string,mixed> */
    private function money(array $s, array $h, array $ref, array $inv, array $tech): array
    {
        $x = self::items($this->costsFor($h, $tech), $tech, $h['surface']); $missing = $x['missing'];
        // v3.15.0 (W4, Lead F2 C) — Modul 2 der neuen Wärmepumpe: der Umbau (zweiter Zählpunkt) ist ein Posten der Anschaffung; als Wahl
        // ohne Umbau fehlt er
        if (($inv['p14a']['install_eur'] ?? null) !== null) $x['items'][] = ['key' => 'p14a', 'eur' => (float)$inv['p14a']['install_eur']];
        foreach ($inv['p14a']['missing'] ?? [] as $o) if ($o['key'] === 'p14a_install_eur') $missing[] = $o;
        $m = $this->moneyFor($h, $tech, $x['items']);
        $cost = array_sum(array_column($x['items'], 'eur'));
        $subsidy = min(self::fundable($x['items'], $tech, !empty($s['tenant']) || !empty($s['search']['tenant'])), (float)($s['costs']['subsidy_eur'] ?? 0.0));
        $avoided = 0.0;
        // „Heizung ohnehin fällig“: gegen einen neuen Kessel, nicht gegen nichts
        if ($s['boiler_due'] && $tech['heating'] !== 'stay' && $tech['heating'] !== 'hybrid') {
            if ($s['costs']['boiler_new_eur'] === null) $missing[] = ['key' => 'boiler_new_eur', 'for' => 'boiler_due']; else $avoided = $s['costs']['boiler_new_eur'];
        }
        $net = $cost - $subsidy - $avoided;
        $reason = $inv['total'] === null ? ($inv['reason_code'] ?? 'no_price') : ($missing !== [] ? 'costs_open' : null);
        $loans = $m['mode'] === 'loan' || ($m['mode'] === 'mix' && $net > (float)($m['own_eur'] ?? 0.0));
        // v3.15.0 (K2, L-K2) — nur wenn geliehen wird: Zins aus dem Länderkern, Laufzeit als Vorgabe der App
        if ($loans) {
            $m['loan_interest_pct'] ??= isset($h['wd']['LOAN_INTEREST_PCT']) ? (float)$h['wd']['LOAN_INTEREST_PCT']['pct'] : null;
            $m['loan_years'] ??= WorkshopValues::LOAN_YEARS_DEFAULT;
        }
        if ($loans) foreach (['loan_interest_pct', 'loan_years'] as $k) if ($m[$k] === null) { $missing[] = ['key' => $k, 'for' => 'loan']; $reason ??= 'loan_open'; }
        $growth = ['fuel' => $m['fuel_pct_year'], 'power' => $m['power_pct_year'], 'water' => $m['water_pct_year'], 'feed_in' => $m['feed_in_pct_year']];
        $out = ['against' => $s['basis'], 'mode' => $m['mode'], 'items' => array_map(fn($i) => ['key' => $i['key'], 'eur' => round($i['eur'], 2)], $x['items']),
                'cost_eur' => round($cost, 2), 'subsidy_eur' => round($subsidy, 2), 'avoided_eur' => round($avoided, 2), 'net_eur' => round($net, 2), 'reason_code' => $reason,
                'reference_eur_year' => self::r($ref['total'], 2), 'with_eur_year' => self::r($inv['total'], 2),
                'saving_eur_year' => $inv['total'] !== null && $ref['total'] !== null ? self::r(round($ref['total'], 2) - round($inv['total'], 2), 2) : null,
                'prices' => ['power_pct_year' => $m['power_pct_year'], 'fuel_pct_year' => $m['fuel_pct_year'], 'water_pct_year' => $m['water_pct_year'], 'feed_in_pct_year' => $m['feed_in_pct_year']],
                'loan_interest_pct' => $m['loan_interest_pct'], 'maintenance_eur_year' => $m['maintenance_eur_year'], 'replacements' => $m['replacements'],
                'discount_pct' => $m['discount_pct'], 'missing' => $missing];
        // v3.15.0 (K4) — dieselben Eingaben nimmt „Wie sicher ist das?“ (`over`, nur intern: computeOn entfernt sie)
        $over = $reason === null ? [self::groups($ref), self::groups($inv), $net, ['growth' => $growth] + $m] : null;
        // v3.15.0 (co2w, E90) — CO₂-Szenario: die Menge als Gruppe, der Aufschlag je Jahr als Fahrplan (ScenarioMoney::CO2_GROUP);
        // ohne Szenario oder ohne Gas und Heizöl im Haus fehlen beide (dieselben Bytes wie vorher)
        $co2 = null;
        if (($h['co2s']['ct'] ?? []) !== []) {
            $a = $this->co2Plan($h, $ref); $b = $this->co2Plan($h, $inv);
            $co2 = ['eur_t' => $h['co2s']['eur_t'], 'from' => $h['co2s']['from'], 'reference_eur_year' => self::r($a['full'], 2), 'with_eur_year' => self::r($b['full'], 2)];
            if ($over !== null) {
                $over[0][ScenarioMoney::CO2_GROUP] = $a['kwh']; $over[1][ScenarioMoney::CO2_GROUP] = $b['kwh'];
                $over[3]['co2'] = ['ref' => $a['rate'], 'with' => $b['rate']];
            }
        }
        $f = $over !== null ? ScenarioMoney::over(...$over) : null;
        [$py, $pm] = ScenarioMoney::yearsAndMonths($f['paid_month'] ?? null);
        if ($co2 !== null) $out['co2'] = $co2;
        return $out + [
            'own_eur' => self::r($f['own_eur'] ?? null, 2), 'loan_eur' => self::r($f['loan_eur'] ?? null, 2), 'rate_eur_month' => self::r($f['rate_eur_month'] ?? null, 2),
            'loan_months' => $f['loan_months'] ?? null, 'paid_month' => $f['paid_month'] ?? null, 'paid_years' => $py, 'paid_rest_months' => $pm, 'relief_month' => $f['relief_month'] ?? null,
            'dearer_months' => $f['dearer_months'] ?? null, 'never' => $f['never'] ?? false, 'beyond_horizon' => $f['beyond_horizon'] ?? false, 'horizon_years' => $m['years'],
            'plus_eur' => self::r($f['plus_eur'] ?? null, 2), 'npv_eur' => self::r($f['npv_eur'] ?? null, 2),
            'years' => array_map(fn($y) => array_map(fn($v) => is_float($v) ? self::r($v, 2) : $v, $y), $f['years'] ?? []),
            'over' => $over,
            // v3.15.1 (#144, E125) — was von einem Kredit nach dem Verlauf noch offen ist, vom Plus schon abgezogen (nur dann das Feld)
        ] + (isset($f['rest_debt_eur']) ? ['rest_debt_eur' => self::r($f['rest_debt_eur'], 2)] : []);
    }

    /**
     * Alle erlaubten Kombinationen, nichts geschätzt: Heizung (mit Heizflächen und Betriebsweise) × PV × Speicher × Dach.
     * Je Gruppe gilt genau eine Wahl. Drei Vorschläge im Budget (nur was sich bezahlt macht):
     *   smallest (Erspartes) die kleinste Anschaffung · lowest (Kredit) die kleinste Belastung im Monat
     *   fastest  am frühesten bezahlt                  · most   das größte Plus am Ende des Verlaufs
     * Bei Gleichstand die billigere, dann die mit dem größeren Plus.
     *
     * @return array<string,mixed>
     */
    private function search(array $s, array $h, array $refLv, array $ref): array
    {
        $q = $s['search']; $a = $q['allow']; $excluded = [];
        // v3.15.0 (K2) — eine Kostenposition ist bekannt, wenn eingegeben oder belegt (Richtwert); Größen ohne Richtwert
        // (etwa PV unter 4 kWp) fallen danach je Kombination mit `costs_open` heraus
        $open = function (string $group, array $costs, ?string $reason = null) use ($a, $h, $q, &$excluded): bool {
            if ($q['tenant'] && $group !== 'plug') $reason = 'tenant';
            elseif (!$a[$group]) $reason = 'not_allowed';
            elseif ($reason === null) foreach ($costs as $k) if (!$this->costKnown($h, $k)) { $reason = 'cost_open'; break; }
            if ($reason !== null) $excluded[] = ['key' => $group, 'reason_code' => $reason];
            return $reason === null;
        };
        $fuel = $h['heat_key'] !== null ? null : 'no_fuel_heating';
        $noSun = $this->gridOf($h) === null ? 'no_power_price' : ($this->yieldPerKwp($h) === null || !$this->gridOf($h)['sun'] ? 'pv_yield_open' : null);
        $phys = $fuel ?? (isset($h['quality']) ? null : 'no_day_temperatures');
        $surfaces = [null];
        if ($open('surface', ['surface_eur'], $fuel ?? ($h['surface'] !== 'old' ? 'already_suitable' : null))) $surfaces[] = 'large';
        $heat = [['heating' => 'stay']];
        if ($open('heat_pump', ['heat_pump_eur'], $phys)) foreach ($surfaces as $x) $heat[] = ['heating' => 'heat_pump', 'surface_new' => $x];
        if ($open('hybrid', ['hybrid_eur'], $phys)) foreach ($surfaces as $x) $heat[] = ['heating' => 'hybrid', 'hybrid_mode' => $s['invest']['hybrid_mode'], 'surface_new' => $x];
        if ($open('district', ['district_eur'], $fuel ?? ($s['invest']['district_ct'] === null || $s['invest']['district_base_eur_month'] === null ? 'district_price_open' : null))) $heat[] = ['heating' => 'district'];
        // v3.15.0 (K1-2, Punkt 7) — Pellets als fünfte Heizung, mit Preis (eingegeben oder Länderkern) und eingegebener Anschaffung
        if ($open('pellets', ['pellets_eur'], $fuel ?? ($this->pelletCt($h) === null ? 'pellet_price_open' : null))) $heat[] = ['heating' => 'pellets'];
        $solar = [[0.0, 0.0, 0.0]];
        $batt = $open('battery', ['battery_eur_per_kwh'], $noSun);
        // v3.15.0 (eeg2) — mit Vorschlag des Länderkerns auch ohne eigenen Satz; Größen ohne Vergütung (ab 20 kWp: Marktwert)
        // fallen in der Rechnung je Kombination mit `feed_in_open` heraus
        $pvFrom = (float)min(self::SEARCH_PV_FROM, (int)$a['pv_max_kwp']);
        $noRoof = $this->noOwnRoof($s) ? 'no_own_roof' : null;
        if ($open('pv', ['pv_eur_per_kwp'], $noSun ?? $noRoof ?? ($this->newFeedCt($h, $pvFrom) === null ? 'feed_in_open' : null))) {
            for ($k = min(self::SEARCH_PV_FROM, (int)$a['pv_max_kwp']); $k <= $a['pv_max_kwp']; $k++) foreach ($batt ? self::SEARCH_BATTERIES : [0] as $b) $solar[] = [(float)$k, (float)$b, 0.0];
        }
        if ($batt && $h['pv'] !== null) foreach (array_slice(self::SEARCH_BATTERIES, 1) as $b) $solar[] = [0.0, (float)$b, 0.0];
        // v3.15.0 (K1-2, Punkt 9) — ohne Grenze im Länderkern kein Balkonkraftwerk (Lead F9 A)
        if ($open('plug', ['plug_eur'], $noSun ?? ($h['pv'] !== null ? 'has_pv' : (!isset($h['wd']['PLUG_IN_LIMITS']) ? 'plug_limit_unknown' : null)))) $solar[] = [0.0, 0.0, $s['invest']['plug_kwp'] ?: HomeSolar::PLUG_KWP];
        $roofs = [0.0];
        $roofPct = ($q['roof_heat_pct'] ?? 0.0) > 0 ? (float)$q['roof_heat_pct'] : $this->roofPct($h);
        // v3.15.0 (K3b) — ein Dach, das schon so gut gedämmt ist wie das Ziel (needed: false), hat einen eigenen Grund statt „Wirkung offen“
        $roofPart = $h['insulation']['parts']['top_floor'] ?? null;
        $roofDone = $roofPct <= 0 && $roofPart !== null && !$roofPart['needed'] ? 'roof_insulated' : null;
        if ($open('roof', ['roof_eur'], $roofDone ?? ($roofPct > 0 ? null : 'roof_effect_open'))) $roofs[] = $roofPct;

        // Kombinationen in fester Reihenfolge (Heizung, Dach, Sonne); bei Gleichstand gewinnt die frühere
        $cand = [];
        foreach ($heat as $x) foreach ($roofs as $roof) foreach ($solar as [$pv, $b, $plug]) $cand[] = [$x, $roof, $pv, $b, $plug];
        $techOf = function (int $i) use ($cand): array {
            [$x, $roof, $pv, $b, $plug] = $cand[$i];
            return self::tech($x + ['roof_heat_pct' => $roof, 'pv_kwp' => $pv, 'battery_kwh' => $b, 'plug_kwp' => $plug]);
        };
        $coarse = $this->searchFullMax !== null ? count($cand) > $this->searchFullMax : self::coarse(count($cand));
        $done = [];
        $run = function (array $idx) use ($techOf, $h, $refLv, $s, $ref, $coarse, &$done): void {
            foreach ($idx as $i) {
                if (isset($done[$i])) continue;
                $tech = $techOf($i);
                // nur die Mitte: Geld und Vorschläge brauchen keine Grenzen der Spanne (Laufzeit, Punkt 5)
                $inv = $this->yearOf($h, ['tech' => $tech, 'mid_only' => true] + $refLv);
                if ($inv['total'] === null) { $done[$i] = false; continue; }
                $m = $this->money($s, $h, $ref, $inv, $tech);
                if ($m['reason_code'] !== null) { $done[$i] = $m['reason_code']; continue; }
                // vom Jahr bleibt nur, was die Vorschläge zeigen (CO₂): nicht die Tage der Heizung je Kombination (Speicher)
                $done[$i] = ['i' => $i, 'tech' => $tech, 'm' => $m, 'inv' => ['co2' => $inv['co2']], 'none' => $tech === self::tech([])] + self::p14aPart($inv)
                    + ($coarse ? ['sum' => $this->yearSum($h, $inv)] : []);
            }
        };
        // die gerechneten Kombinationen in der festen Reihenfolge
        $collect = function () use (&$done): array { ksort($done); return array_values(array_filter($done, 'is_array')); };
        $choice = fn(array $x) => ['heating' => $x['tech']['heating'], 'hybrid_mode' => $x['tech']['mode'], 'surface_new' => $x['tech']['surface'], 'roof' => $x['tech']['roof'] > 0,
                                   'pv_kwp' => $x['tech']['pv'], 'battery_kwh' => $x['tech']['battery'], 'plug' => $x['tech']['plug'] > 0];
        $inBudget = fn(array $x): bool => $x['m']['net_eur'] <= $q['budget_eur'] + 0.005;
        $pays = fn(array $x): bool => !$x['none'] && $x['m']['paid_month'] !== null && $x['m']['plus_eur'] > 0.005;
        $score = [
            $s['money']['mode'] === 'own' ? 'smallest' : 'lowest' => $s['money']['mode'] === 'own' ? fn($x) => $x['m']['net_eur'] : fn($x) => $x['m']['with_eur_year'] / 12 + $x['m']['rate_eur_month'],
            'fastest' => fn($x) => (float)$x['m']['paid_month'],
            'most' => fn($x) => -$x['m']['plus_eur'],
        ];
        $best = static function (array $list, callable $f): ?array {
            $b = null;
            foreach ($list as $x) if ($b === null || [round($f($x), 2), $x['m']['net_eur'], -$x['m']['plus_eur']] < [round($f($b), 2), $b['m']['net_eur'], -$b['m']['plus_eur']]) $b = $x;
            return $b;
        };
        // die Vorschläge und je Vorschlag „warum nicht anders“; `$refs` sammelt jede Kombination, die darin steht
        $select = function (array $all, array &$refs) use ($score, $best, $pays, $inBudget, $choice): array {
            $good = array_values(array_filter($all, fn($x) => $inBudget($x) && $pays($x)));
            $props = [];
            foreach ($score as $tag => $f) {
                $x = $best($good, $f);
                if ($x === null) continue;
                $refs[] = $x['i'];
                $k = md5(serialize($x['tech']));
                $props[$k] ??= ['tags' => [], 'x' => $x, 'why' => []];
                $props[$k]['tags'][] = $tag;
                // warum nicht anders: je Heizung und mit oder ohne PV, Speicher, Dach die beste andere Kombination, auch über dem Budget
                $others = [];
                foreach (self::HEATINGS as $w) if ($w !== $x['tech']['heating']) $others[] = ['heating', fn($y) => $y['tech']['heating'] === $w];
                foreach (['pv', 'battery', 'roof'] as $g) $others[] = [$g, fn($y) => ($y['tech'][$g] > 0) !== ($x['tech'][$g] > 0)];
                foreach ($others as [$g, $is]) {
                    $list = array_values(array_filter($all, fn($y) => !$y['none'] && $is($y)));
                    if ($list === []) continue;
                    $o = $best(array_values(array_filter($list, fn($y) => $pays($y) && $inBudget($y))), $f);
                    $reason = $o !== null ? ['smallest' => 'costs_more', 'lowest' => 'dearer_month', 'fastest' => 'pays_later', 'most' => 'less_plus'][$tag] : null;
                    if ($o === null) { $o = $best(array_values(array_filter($list, $pays)), $f); $reason = $o !== null ? 'over_budget' : 'never_pays'; }
                    $o ??= $best($list, fn($y) => -$y['m']['plus_eur']);
                    $refs[] = $o['i'];
                    $props[$k]['why'][] = ['criterion' => $tag, 'group' => $g, 'other' => $choice($o), 'reason_code' => $reason, 'diff_eur' => self::r($x['m']['plus_eur'] - $o['m']['plus_eur'], 2),
                        'net_eur' => $o['m']['net_eur'], 'paid_month' => $o['m']['paid_month'], 'plus_eur' => $o['m']['plus_eur'], 'saving_eur_year' => $o['m']['saving_eur_year']]
                        // v3.15.0 (W4) — § 14a hat entschieden: ohne seinen Betrag wäre die andere besser (nur dann das Feld)
                        + (!in_array($reason, ['over_budget', 'never_pays'], true) && $this->p14aDecided($x, $o, $tag) ? ['p14a' => true] : []);
                }
            }
            return $props;
        };

        // v3.15.0 (k7b, Konzept 7b, L-K7b2) — bis SEARCH_FULL_MAX Kombinationen alle. Darüber erst grob, dann fein: die Größen der
        // PV in Schritten von SEARCH_COARSE_KWP (dazu die größte), dann die Größen, die in den Vorschlägen und ihren Gründen stehen
        // (v3.15.1 geschätzt, s. unten), mit ihren Nachbarn, bis keine neue mehr dazukommt. Ob grob gesucht wird, hängt
        // nur an der Zahl, nie an der Uhr: Jeder Rechner schlägt für dasselbe Haus dasselbe vor
        if (!$coarse) $run(array_keys($cand));
        else {
            $step = self::SEARCH_COARSE_KWP;
            $from = min(self::SEARCH_PV_FROM, (int)$a['pv_max_kwp']);
            // Reihe: dieselbe Heizung, dasselbe Dach, derselbe Speicher, die PV wächst
            $fam = []; $pos = [];
            foreach ($cand as $i => [$x, $roof, $pv, $b, $plug]) {
                if ($pv <= 0.0) continue;
                $f = md5(serialize([$x, $roof, $b, $plug])); $j = (int)round($pv) - $from;
                $fam[$f][$j] = $i; $pos[$i] = [$f, $j];
            }
            $next = [];
            foreach ($cand as $i => $_) if (!isset($pos[$i])) $next[] = $i;
            foreach ($fam as $row) array_push($next, ...$this->pivots($h, array_map($techOf, $row), $row, $step));
            // v3.15.1 (#147) — dazwischen schätzt die Suche, statt zu simulieren: Mengen und Kosten zwischen den gerechneten Nachbarn der
            // Reihe, Anschaffung, Ersatz und Wartung genau. Die Auswahl läuft über Gerechnete und Geschätzte zugleich; was
            // sie nennt, wird gerechnet, dazu seine Nachbarn, bis sie nur noch Gerechnete nennt. Bis dahin nahm sie nur die groben
            // Schritte: Wo der Preis je kWp in Stufen fällt oder das Budget knapp ist, fehlte die beste Größe
            $guess = [];
            while ($next !== []) {
                $run(array_unique($next));
                $list = $done;
                foreach ($fam as $row) {
                    $at = array_keys(array_filter($row, fn($i) => is_array($done[$i] ?? null)));
                    for ($n = 1; $n < count($at); $n++) for ($j = $at[$n - 1] + 1; $j < $at[$n]; $j++) {
                        $i = $row[$j];
                        if (isset($done[$i])) continue;
                        if (($guess[$i]['between'] ?? null) !== [$at[$n - 1], $at[$n]]) $guess[$i] = ['between' => [$at[$n - 1], $at[$n]]]
                            + ($this->between($s, $h, $ref, $done[$row[$at[$n - 1]]], $done[$row[$at[$n]]], $techOf($i)) ?? []);
                        if (isset($guess[$i]['m'])) $list[$i] = ['i' => $i] + $guess[$i];
                    }
                }
                ksort($list);
                $refs = []; $select(array_values(array_filter($list, 'is_array')), $refs);
                $refs = array_unique($refs);
                $next = array_values(array_filter($refs, fn($i) => !isset($done[$i])));
                if ($next === []) foreach ($refs as $i) if (isset($pos[$i])) foreach ([-1, 1] as $d) {
                    $n = $fam[$pos[$i][0]][$pos[$i][1] + $d] ?? null;
                    if ($n !== null && !isset($done[$n])) $next[] = $n;
                }
            }
        }
        $all = $collect();
        $refs = [];
        $props = $select($all, $refs);
        $within = array_values(array_filter($all, $inBudget));
        // der Grund, wenn nichts zu wählen ist: der der letzten Kombination ohne Geld (feste Reihenfolge)
        $reason = null;
        foreach ($done as $v) if (is_string($v)) $reason = $v;
        // Linie der besten Lösungen: mehr Anschaffung nur, wenn sie im Jahr mehr spart
        usort($all, fn($x, $y) => [$x['m']['net_eur'], -$x['m']['saving_eur_year']] <=> [$y['m']['net_eur'], -$y['m']['saving_eur_year']]);
        $line = []; $top = null; $prev = null;
        foreach ($all as $x) {
            if ($top !== null && $x['m']['saving_eur_year'] <= $top + 0.005) continue;
            $top = $x['m']['saving_eur_year'];
            $dn = $prev !== null ? $x['m']['net_eur'] - $prev['net_eur'] : 0.0;
            $line[] = $prev = ['net_eur' => $x['m']['net_eur'], 'saving_eur_year' => $top, 'plus_eur' => $x['m']['plus_eur'],
                'extra_eur_year_per_1000' => $dn > 0.005 ? self::r(($top - $prev['saving_eur_year']) / $dn * 1000.0, 2) : null, 'choice' => $choice($x)];
        }
        $out = [];
        foreach ($props as $p) {
            $x = $p['x']; $co2 = 0.0; foreach ($x['inv']['co2'] as $l) $co2 += array_sum($l);
            $out[] = ['tags' => $p['tags'], 'choice' => $choice($x), 'net_eur' => $x['m']['net_eur'], 'eur_month' => (int)round($x['m']['with_eur_year'] / 12), 'eur_year' => $x['m']['with_eur_year'],
                'rate_eur_month' => $x['m']['rate_eur_month'], 'saving_eur_year' => $x['m']['saving_eur_year'], 'paid_month' => $x['m']['paid_month'], 'paid_years' => $x['m']['paid_years'],
                'paid_rest_months' => $x['m']['paid_rest_months'], 'plus_eur' => $x['m']['plus_eur'], 'co2_kg' => self::r($co2, 1), 'why' => $p['why']]
                // v3.15.0 (co2w) — „davon CO₂-Preis“ dieser Wahl in einem vollen Jahr ab dem Szenario (nur mit Szenario)
                + (isset($x['m']['co2']) ? ['co2_scenario_eur_year' => $x['m']['co2']['with_eur_year']] : []);
        }
        return ['reason_code' => $out !== [] ? null : (count($all) <= 1 ? ($reason ?? 'nothing_to_choose') : 'nothing_pays'), 'budget_eur' => $q['budget_eur'], 'evaluated' => count($all),
                'within_budget' => count($within), 'excluded' => $excluded, 'proposals' => $out, 'frontier' => $line,
                'points' => array_map(fn($x) => [$x['m']['net_eur'], $x['m']['saving_eur_year'], $x['m']['plus_eur']], $all),
                // v3.15.0 (K3b, Lead F6 A) — je Punkt (gleiche Reihenfolge) die Wahl und der Monat „bezahlt“, knapp als Liste nach `combo_keys`
                'combo_keys' => self::COMBO_KEYS,
                'combos' => array_map(fn($x) => [$x['tech']['heating'], $x['tech']['mode'], $x['tech']['surface'], $x['tech']['roof'] > 0, $x['tech']['pv'], $x['tech']['battery'],
                    $x['tech']['plug'] > 0, $x['m']['paid_month']], $all)]
                // v3.15.0 (k7b, L-K7b2) — grob gesucht: Schritt der PV in kWp und Zahl aller möglichen Kombinationen (`evaluated` sind die
                // gerechneten; Liste, Linie und Zähler zeigen nur sie). Nur dann das Feld: Antworten ohne grobe Suche bleiben gleich
                + ($coarse ? ['coarse' => ['step_kwp' => self::SEARCH_COARSE_KWP, 'of' => count($cand)]] : []);
    }

    /**
     * v3.15.1 (#147) — Stützstellen einer Reihe der groben Suche: jeder grobe Schritt (`$step`) und die größte Größe, dazu die
     * kleinste und größte mit bekanntem Preis und bekannter Vergütung (außerhalb ist nichts zu schätzen).
     *
     * @param array<int,array<string,mixed>> $techs Stelle in der Reihe → Technik, die PV wächst
     * @param array<int,int> $row Stelle → Nummer der Kombination
     * @return list<int> Nummern der Kombinationen
     */
    private function pivots(array $h, array $techs, array $row, int $step): array
    {
        $known = array_keys(array_filter($techs, fn($t) => self::items($this->costsFor($h, $t), $t, $h['surface'])['missing'] === [] && $this->newFeedCt($h, $t['pv']) !== null));
        $ends = [array_key_last($row), ...($known !== [] ? [$known[0], $known[count($known) - 1]] : [])];
        return array_values(array_filter($row, fn($j) => $j % $step === 0 || in_array($j, $ends, true), ARRAY_FILTER_USE_KEY));
    }

    /**
     * v3.15.1 (#147) — was die grobe Suche von einem Jahr behält, um die Größen dazwischen zu schätzen (between): Euro im Jahr je
     * Energieträger, die Monatsmengen der Brennstoffe mit CO₂-Szenario und § 14a der neuen Wärmepumpe.
     *
     * @return array<string,mixed>
     */
    private function yearSum(array $h, array $inv): array
    {
        $co2 = array_keys(array_filter($h['carriers'], fn($c) => isset($h['co2s']['ct'][$c['utility']])));
        return ['eur' => array_map(array_sum(...), $inv['eur']), 'qty' => array_intersect_key($inv['qty'], array_flip($co2)),
                'co2' => $inv['co2'], 'install_eur' => $inv['p14a']['install_eur'] ?? null];
    }

    /**
     * v3.15.1 (#147) — eine Kombination zwischen zwei gerechneten Größen der PV, ohne Stundenlauf geschätzt: Kosten und Mengen je
     * Energieträger liegen auf der Geraden zwischen den Nachbarn (die Vergütung je kWh hängt nicht an der Größe, sie endet nur an
     * einer: pivots); Anschaffung, Wartung, Ersatz, Kredit und der Verlauf sind genau (money). Nur zum Aussuchen: Was gewählt
     * wird, rechnet die Suche.
     *
     * @param array<string,mixed> $a gerechnet (kleinere PV) @param array<string,mixed> $b gerechnet (größere PV)
     * @return array<string,mixed>|null wie ein gerechneter Eintrag, null ohne Geld
     */
    private function between(array $s, array $h, array $ref, array $a, array $b, array $tech): ?array
    {
        $w = ($tech['pv'] - $a['tech']['pv']) / ($b['tech']['pv'] - $a['tech']['pv']);
        $mix = fn(float $x, float $y): float => $x + ($y - $x) * $w;
        $eur = [];
        foreach ($a['sum']['eur'] + $b['sum']['eur'] as $k => $_) $eur[$k] = $mix($a['sum']['eur'][$k] ?? 0.0, $b['sum']['eur'][$k] ?? 0.0);
        $qty = [];
        foreach ($a['sum']['qty'] as $k => $list) foreach ($list as $m => $q) $qty[$k][$m] = $mix($q, $b['sum']['qty'][$k][$m] ?? 0.0);
        $inv = ['total' => array_sum($eur), 'reason_code' => null, 'eur' => array_map(fn($x) => [1 => $x], $eur), 'qty' => $qty, 'p14a' => ['install_eur' => $a['sum']['install_eur'], 'missing' => []]];
        $m = $this->money($s, $h, $ref, $inv, $tech);
        if ($m['reason_code'] !== null) return null;
        return ['tech' => $tech, 'm' => $m, 'inv' => ['co2' => $a['sum']['co2']], 'none' => false, 'p14a' => $mix($a['p14a'], $b['p14a']), 'p14a_install' => $a['p14a_install']];
    }

    /** v3.15.0 (k7b, L-K7b2) — Sucht die Werkstatt bei so vielen Kombinationen erst grob? Nur die Zahl entscheidet, nie die Uhr. */
    public static function coarse(int $combinations): bool
    {
        return $combinations > self::SEARCH_FULL_MAX;
    }

    /**
     * v3.15.0 (W4) — der Teil von § 14a, der an einer Kombination hängt: der Betrag der neuen Wärmepumpe im Jahr und ein Umbau für
     * Modul 2 (Stufe 2 und das E-Auto sind in jeder Kombination gleich).
     *
     * @return array{p14a:float,p14a_install:float}
     */
    private static function p14aPart(array $inv): array
    {
        $eur = 0.0;
        foreach ($inv['p14a']['devices'] ?? [] as $d) if ($d['kind'] === 'heat_pump') $eur += (float)$d['amount_eur'];
        return ['p14a' => $eur, 'p14a_install' => (float)($inv['p14a']['install_eur'] ?? 0.0)];
    }

    /**
     * v3.15.0 (W4) — Hat § 14a die Wahl entschieden? Ohne den Betrag der neuen Wärmepumpe (und ohne ihren Umbau) wäre die andere
     * Kombination nach demselben Kriterium besser (Auftrag W4, Punkt 1: „In why[] steht, wenn § 14a die Wahl entschieden hat“).
     */
    private function p14aDecided(array $x, array $o, string $tag): bool
    {
        if (abs($x['p14a'] ?? 0.0) < 0.005 && abs($o['p14a'] ?? 0.0) < 0.005) return false;
        $without = static function (array $y): ?array {
            $ov = $y['m']['over'] ?? null;
            if ($ov === null) return null;
            $ov[1]['power'] += $y['p14a']; $ov[2] -= $y['p14a_install'];
            $f = ScenarioMoney::over(...$ov);
            return ['smallest' => $y['m']['net_eur'] - $y['p14a_install'], 'lowest' => ($y['m']['with_eur_year'] + $y['p14a']) / 12 + (float)($f['rate_eur_month'] ?? 0.0),
                    'fastest' => ($f['paid_month'] ?? null) !== null ? (float)$f['paid_month'] : INF, 'most' => -(float)($f['plus_eur'] ?? 0.0)];
        };
        $a = $without($x); $b = $without($o);
        return $a !== null && $b !== null && round($b[$tag], 2) < round($a[$tag], 2);
    }

    // ══ Antwort ════════════════════════════════════════════════════════════

    /** Anteil eigener Sonne am Strom der Wärmepumpe im Jahr (nach Strom gewichtet), null ohne. */
    private static function sunPart(?array $x): ?float
    {
        if (($x['sun_share'] ?? null) === null) return null;
        $p = array_sum($x['power']);
        $s = 0.0; foreach ($x['power'] as $m => $v) $s += $v * $x['sun_share'][$m];
        return $p > 0 ? self::r($s / $p, 4) : null;
    }

    /** Gerundet; −0 wird 0. */
    private static function r(?float $x, int $dec): ?float
    {
        if ($x === null) return null;
        $v = round($x, $dec);
        return $v == 0.0 ? 0.0 : $v;
    }

    /**
     * Teile auf ganze Schritte von `$unit` runden, sodass ihre Summe genau `$total` ergibt: abrunden, dann bekommen die größten
     * Reste je einen Schritt dazu.
     *
     * @param array<array-key,float> $parts
     * @return array<array-key,float>
     */
    public static function splitRounded(array $parts, float $total, float $unit = 1.0): array
    {
        $out = []; $rest = [];
        foreach ($parts as $k => $p) { $out[$k] = (int)floor($p / $unit + 1e-9); $rest[$k] = $p / $unit - $out[$k]; }
        $left = (int)round($total / $unit) - array_sum($out);
        arsort($rest);
        $keys = array_keys($rest);
        for ($i = 0; $left > 0 && $keys !== []; $i++, $left--) $out[$keys[$i % count($keys)]]++;
        for ($i = count($keys) - 1; $left < 0 && $keys !== []; $i = $i > 0 ? $i - 1 : count($keys) - 1, $left++) $out[$keys[$i]]--;
        return array_map(fn($x) => $x == 0 ? 0.0 : round($x * $unit, 2), $out);
    }

    /** @return array<string,mixed> */
    private function stageOut(string $key, array $h, array $y): array
    {
        if ($y['total'] === null) return ['key' => $key, 'eur_year' => null, 'eur_year_low' => null, 'eur_year_high' => null, 'eur_month' => null, 'co2_kg' => null, 'by_carrier' => [], 'months' => [], 'reason_code' => $y['reason_code']];
        $sum = array_map(array_sum(...), $y['eur']);
        $eur = array_map(fn($x) => self::r($x, 2), $sum);
        $month = self::splitRounded(array_map(fn($x) => $x / 12, $sum), round($y['total'] / 12));
        $list = []; $co2 = 0.0;
        foreach ($this->order($y) as $k) {
            $c = $h['carriers'][$k] ?? null; $kg = array_sum($y['co2'][$k]); $co2 += $kg;
            $list[] = ['key' => $k, 'role' => $c['role'] ?? ($k === self::P14A_KEY ? 'p14a' : (isset(self::NEW_HEAT[$k]) ? 'heat' : 'feed_in')), 'unit' => str_starts_with($k, 'wasser') ? 'm3' : 'kWh', 'eur_year' => $eur[$k], 'eur_month' => (int)$month[$k],
                       'qty' => self::r(array_sum($y['qty'][$k]), 1), 'co2_kg' => self::r($kg, 1),
                       // v3.15.0 (skw, L-SK5) — Subzähler mit eigenem Vertrag: Menge und CO₂ stecken schon im Zähler davor (wie `carriers[].behind`)
                       'behind' => $c['behind'] ?? null];
        }
        $months = [];
        foreach ($h['days'] as $m => $_) {
            $by = []; $s = 0.0; $kg = 0.0;
            foreach ($this->order($y) as $k) { $by[$k] = ['eur' => self::r($y['eur'][$k][$m], 2), 'qty' => self::r($y['qty'][$k][$m], 1)]; $s += $y['eur'][$k][$m]; $kg += $y['co2'][$k][$m]; }
            $months[] = ['m' => $m, 'eur' => self::r($s, 2), 'co2_kg' => self::r($kg, 1), 'by_carrier' => $by];
        }
        return ['key' => $key, 'eur_year' => self::r($y['total'], 2), 'eur_year_low' => self::r($y['low'], 2), 'eur_year_high' => self::r($y['high'], 2), 'eur_month' => (int)round($y['total'] / 12),
                'co2_kg' => self::r($co2, 1), 'by_carrier' => $list, 'months' => $months, 'reason_code' => null];
    }

    /** Reihenfolge der Energieträger: Heizung, Fernwärme, Strom, eigene Zählpunkte, Wasser, Einspeisung. @return list<string> */
    private function order(array $y): array
    {
        $rank = fn(string $k): int => match (true) { isset(self::NEW_HEAT[$k]) => 1, $k === 'strom' => 2, str_starts_with($k, 'strom') => 3, str_starts_with($k, 'wasser') => 4, $k === 'pv_einspeisung' => 5, default => 0 };
        $keys = array_keys($y['eur']);
        usort($keys, fn($a, $b) => [$rank($a), $a] <=> [$rank($b), $b]);
        return $keys;
    }

    /** @return list<array<string,mixed>> */
    private function carriersOut(array $h, array $inv): array
    {
        $out = [];
        foreach ($this->order($inv + ['eur' => []]) as $k) {
            $c = $h['carriers'][$k] ?? null;
            $out[] = ['key' => $k, 'role' => $c['role'] ?? ($k === self::P14A_KEY ? 'p14a' : (isset(self::NEW_HEAT[$k]) ? 'heat' : 'feed_in')),
                      'utility' => $c['utility'] ?? ($k === self::P14A_KEY ? 'strom' : (self::NEW_HEAT[$k] ?? 'pv_einspeisung')),
                      'meter_id' => $c !== null ? (string)$c['meter']['id'] : null, 'name' => $c !== null ? (string)($c['meter']['name'] ?? '') : null, 'unit' => str_starts_with($k, 'wasser') ? 'm3' : 'kWh',
                      // v3.15.0 (K1-2) — hinter welchem Zähler gemessen (Subzähler mit eigenem Vertrag): Geld zählt, Menge und CO₂ dort
                      'behind' => $c['behind'] ?? null,
                      // v3.15.1 (#146) — der Grundpreis von heute je Monat, für das leere Feld „Preis von Hand“
                      'base_eur_month' => $c !== null ? $this->baseToday($c, $h['today']) : null];
        }
        return $out;
    }

    /** v3.15.1 (#146) — Grundpreis je Monat des Vertrags, der heute gilt (ohne die festen Kosten daneben); null ohne Vertrag oder Grundpreis. */
    private function baseToday(array $c, string $today): ?float
    {
        if (!Utilities::hasAdvancePaymentContracts($c['utility'])) return null;
        $svc = $this->consumption->contractService();
        $list = array_values(array_filter($svc->list($c['utility'], (string)($c['meter']['shared_contract'] ?? $c['meter']['id'])), fn($x) => empty($x['is_shadow'])));
        $now = $svc->resolveForDate($list, $today)['contract'] ?? null;
        return $now !== null ? $svc->valueOnDate((array)($now['base_prices'] ?? []), 'eur_per_month', $today) : null;
    }

    /**
     * v3.15.0 (skw, L-SK5) — Unterschied zweier Jahresbeträge im Monat, in ganzen Euro: (bis − von) ÷ 12 aus den Beträgen auf den
     * Cent, dann gerundet (halb weg von null), in ganzen Cent gerechnet, damit Seite (lib/werkstatt.js monthDelta) und Bericht
     * an der Grenze dasselbe sagen. Nicht der Unterschied zweier gerundeter Monatsbeträge: 4.182,31 € gegen 4.096,49 € im Jahr
     * sind 85,82 € ÷ 12 = 7 € im Monat, die gerundeten Monate 349 € und 341 € lägen 8 € auseinander.
     */
    public static function monthDelta(float $fromYear, float $toYear): int
    {
        $d = (int)round(round($toYear, 2) * 100) - (int)round(round($fromYear, 2) * 100);
        return ($d <=> 0) * intdiv(abs($d) + 600, 1200);
    }

    /**
     * Die Treppe: Stufen und Schritte; zwischen zwei Stufen ergeben die gerundeten Schritte genau deren Differenz (im Monat seit
     * v3.15.0 skw den Unterschied der Jahresbeträge ÷ 12, gerundet: monthDelta). Ist eine Stufe nicht rechenbar, endet die
     * Treppe davor.
     *
     * @param list<array<int,mixed>> $path
     * @return list<array<string,mixed>>
     */
    private function stairs(array $path): array
    {
        $out = []; $steps = []; $from = null; $last = null;
        foreach ($path as $p) {
            if ($p[2]['total'] === null) break;
            if ($p[0] === 'step') { $steps[$p[1]] = [$p[2]['total'] - $last, $p[4]]; $last = $p[2]['total']; continue; }
            if ($from !== null) {
                $d = array_map(fn($x) => $x[0], $steps);
                $year = self::splitRounded($d, round($p[2]['total'], 2) - round($from, 2), 0.01);
                // v3.15.0 (skw, L-SK5) — die Schritte ergeben den Unterschied der Jahresbeträge ÷ 12, gerundet (monthDelta), nicht
                // den Unterschied der gerundeten Monate (349 − 341 = 8 statt 85,82 € ÷ 12 = 7)
                $month = self::splitRounded(array_map(fn($x) => $x / 12, $d), (float)self::monthDelta($from, $p[2]['total']));
                foreach ($steps as $k => $x) $out[] = ['key' => $k, 'kind' => 'step', 'stage' => $x[1], 'eur_month' => (int)$month[$k], 'eur_year' => $year[$k]];
            }
            $out[] = ['key' => $p[1], 'kind' => 'level', 'stage' => $p[1], 'eur_month' => (int)round($p[2]['total'] / 12), 'eur_year' => self::r($p[2]['total'], 2)];
            $from = $last = $p[2]['total']; $steps = [];
        }
        return $out;
    }

    /**
     * Heizflächen, Vorlauf, Umschaltpunkt und alle Heizungen im Vergleich; null ohne Heizung mit Brennstoff.
     * v3.15.0 (skw, L-SK4) — was Stufe 1 „Heute“ zeigt, ist das Haus ohne Hebel (`$now`, die Stufe „today“): Menge, Wärme für die
     * Räume, Warmwasser, Heizlast (heatLoad, derselbe Wert wie der Vorschlag `values.hp_kw`), `break_even_cop_today` mit den
     * heutigen Preisen und die Heizkurve der heutigen Heizflächen bei 20 °C. Nach dem Sparen (Stufe 2) und mit der Wahl von Stufe 3
     * rechnen weiter der Vergleich `options`, `break_even_cop` und `switch_c` (Umschaltpunkt einer neuen Hybridheizung).
     *
     * @return array<string,mixed>|null
     */
    private function heatingOut(array $s, array $h, array $refLv, array $ref, ?array $inv = null, ?array $now = null): ?array
    {
        $k = $h['heat_key'];
        if ($k === null) return null;
        $now ??= $ref;
        $f = $now['heating']['split']; $eff = $h['efficiency'];
        $heat = array_sum($f['heat']) * $eff; $water = array_sum($f['base']) * $eff;
        $room = HeatingPhysics::ROOM + $refLv['room']; $surface = $s['invest']['surface_new'] ?? $h['surface'];
        $price = fn(string $c, bool $today = false) => !$today && isset($refLv['contract'][$c]) ? array_sum(array_column($refLv['contract'][$c]['rows'], 'wp')) / 1200.0
            : (isset($h['carriers'][$c]) ? array_sum(array_map(fn($r) => (float)($r['unit'] ?? 0.0), $h['carriers'][$c]['rows'])) / 12.0 : 0.0);
        $be = isset($h['carriers']['strom']) ? HeatingPhysics::breakEven($price('strom'), $price($k), $eff) : null;
        $beNow = isset($h['carriers']['strom']) ? HeatingPhysics::breakEven($price('strom', true), $price($k, true), $eff) : null;
        $curve = [];
        if (isset($h['quality'])) for ($t = -12; $t <= 14; $t += 2) {
            $x = HeatingPhysics::flow($h['surface'], (float)$t, 1.0, HeatingPhysics::ROOM);
            $curve[] = ['t' => $t, 'flow' => self::r($x['flow'], 1), 'return' => self::r($x['return'], 1), 'cop' => self::r(HeatingPhysics::cop($h['quality'], $x['flow'], (float)$t), 2)];
        }
        $options = []; $fuel = array_sum($ref['qty'][$k]);
        $surfaces = array_values(array_unique([$h['surface'], $s['invest']['surface_new'] ?? ($h['surface'] === 'old' ? 'large' : $h['surface'])]));
        foreach ([['stay', null], ['heat_pump', null], ['hybrid', 'cheapest'], ['hybrid', 'max'], ['district', null], ['pellets', null]] as [$hk, $mode]) {
            foreach ($hk === 'stay' || $hk === 'district' || $hk === 'pellets' ? [null] : $surfaces as $sf) {
                $y = $hk === 'stay' ? $ref : $this->yearOf($h, ['tech' => self::tech(['heating' => $hk, 'hybrid_mode' => $mode, 'surface_new' => $sf === $h['surface'] ? null : $sf])] + $refLv);
                $x = $y['heating'];
                $options[] = ['key' => $hk . ($mode !== null ? '_' . $mode : ''), 'surface' => $sf ?? $h['surface'], 'jaz' => self::r($x['jaz'] ?? null, 2), 'hp_share' => self::r($x['share'] ?? 0.0, 4),
                    'fuel_kwh' => $y['total'] !== null ? self::r(array_sum($y['qty'][$k]), 1) : null, 'power_kwh' => $y['total'] !== null ? self::r(array_sum($x['power'] ?? [0.0]), 1) : null,
                    'fuel_saved_pct' => $y['total'] !== null && $fuel > 0 ? self::r(100.0 * (1.0 - array_sum($y['qty'][$k]) / $fuel), 1) : null,
                    'eur_year' => self::r($y['total'], 2), 'delta_eur_year' => $y['total'] !== null && $ref['total'] !== null ? self::r($y['total'] - $ref['total'], 2) : null, 'reason_code' => $y['reason_code'],
                    // v3.15.0 (K1-2, Punkt 4) — mit eingegebener Leistung: Strom des Heizstabs (nur Wärmepumpe allein)
                    'rod_kwh' => self::r($x['rod_kwh'] ?? 0.0, 1),
                    // v3.15.0 (K1-2, Punkt 3) — Anteil eigener Sonne am Strom der Wärmepumpe und der Umschaltpunkt damit (nur „immer das Günstigere“)
                    'sun_share' => self::sunPart($x), 'break_even_cop' => isset($x['break_even']) && is_finite($a = array_sum($x['break_even']) / 12.0) ? self::r($a, 2) : null];
            }
        }
        // v3.15.0 (K1-2, Punkt 2) — vorhandene Hybridheizung: wie heute gegen den günstigsten Umschaltpunkt (nach dem Sparen)
        $existing = null;
        if ($h['hybrid'] !== null) {
            $lv = ['hybrid' => 'cheapest', 'tech' => self::tech([])] + $refLv;
            $x = $this->existingHybrid($h, $lv, $this->priceOf($h, $lv));
            $avg = array_sum($x['break_even']) / 12.0;
            $existing = ['meter_key' => $x['meter_key'], 'hp_kw' => $x['hp_kw'], 'hp_kw_source' => $x['hp_kw_source'], 'heat_kwh' => self::r($x['heat_kwh'], 1),
                'jaz_today' => self::r($x['jaz_today'], 2), 'jaz' => self::r($x['jaz'], 2), 'share_today' => $x['heat_kwh'] > 0 ? self::r($x['hp_heat_today'] / $x['heat_kwh'], 4) : null,
                'share' => $x['heat_kwh'] > 0 ? self::r($x['hp_heat'] / $x['heat_kwh'], 4) : null,
                'fuel_kwh_today' => self::r(array_sum($x['fuel_today']), 1), 'fuel_kwh' => self::r(array_sum($x['fuel']), 1),
                'power_kwh_today' => self::r(array_sum($x['power_today']), 1), 'power_kwh' => self::r(array_sum($x['power']), 1),
                'break_even_cop' => is_finite($avg) ? self::r($avg, 2) : null,
                'switch_c' => is_finite($avg) ? HeatingPhysics::switchTemperature($h['surface'], $h['quality'], $avg, 1.0 - $refLv['tech']['roof'] / 100.0, $room) : null,
                'capped_kwh' => self::r($x['capped_kwh'], 1), 'capped_days' => $x['capped_days'], 'active' => $refLv['hybrid'] !== null];
        }
        return ['fuel_kwh' => self::r(array_sum($now['qty'][$k]), 1), 'room_heat_kwh' => self::r($heat, 1), 'hot_water_kwh' => self::r($water, 1),
            'load_kw' => self::r($this->heatLoad($h), 1), 'design_c' => HeatingPhysics::DESIGN, 'limit_c' => $h['limit'],
            'surface' => $h['surface'], 'surface_new' => $s['invest']['surface_new'], 'quality' => self::r($h['quality'] ?? null, 4), 'break_even_cop' => $be !== null && is_finite($be) ? self::r($be, 2) : null,
            'break_even_cop_today' => $beNow !== null && is_finite($beNow) ? self::r($beNow, 2) : null,
            'switch_c' => $be !== null && isset($h['quality_new']) ? HeatingPhysics::switchTemperature($surface, $h['quality_new'], $be, 1.0, $room) : null,
            'days' => $h['phys'] !== null ? ['source' => $h['phys']['source'], 'years' => $h['phys']['years']] : null, 'curve' => $curve, 'options' => $options, 'existing' => $existing,
            // v3.15.0 (K1-2, Punkte 3 und 4) — die gewählte neue Heizung mit allem, was dazu gewählt ist (Sonne, Speicher, Leistung)
            'chosen' => ($x = $inv['heating'] ?? null) !== null && ($x['jaz'] ?? null) !== null ? ['key' => $s['invest']['heating'] . ($s['invest']['heating'] === 'hybrid' ? '_' . $s['invest']['hybrid_mode'] : ''),
                'jaz' => self::r($x['jaz'], 2), 'hp_share' => self::r($x['share'], 4), 'power_kwh' => self::r(array_sum($x['power']), 1), 'fuel_kwh' => self::r(array_sum($x['fuel']), 1),
                'rod_kwh' => self::r($x['rod_kwh'] ?? 0.0, 1), 'sun_share' => self::sunPart($x), 'break_even_cop' => is_finite($a = array_sum($x['break_even']) / 12.0) ? self::r($a, 2) : null] : null];
    }

    /**
     * v3.15.0 (skw, L-SK4) — die eine Heizlast des Hauses in kW bei der Auslegungstemperatur: Heizwärme des Normaljahrs ohne
     * Hebel (`insulation.heat_kwh`, Winter des Normals) ÷ (24 h × Heizgradtage des Normals) × (Heizgrenze − Auslegung). Stufe 1
     * „Heute“ (`heating.load_kw`), Bericht, KI und der Vorschlag für die Leistung der neuen Wärmepumpe (`values.hp_kw`) lesen sie
     * hier. „1 Grad weniger“ ändert sie nicht: Die Heizlast beschreibt das Haus (nach der Norm wären es 31/32, rund 3 % weniger).
     */
    private function heatLoad(array $h): ?float
    {
        $heatKwh = $h['insulation']['heat_kwh'] ?? null;
        if ($heatKwh === null) return null;
        $hddYear = array_sum(array_map(fn($x) => (float)$x['mean'], $this->consumption->hddNormals($h['limit'])));
        return HeatingPhysics::heatLoadKw($heatKwh, $hddYear, $h['limit']);
    }

    /** E-Auto: Strom im Jahr gegen gesparten Kraftstoff. Ohne Angabe zum Kraftstoff bleibt „bezahlt gemacht“ offen. @return array<string,mixed> */
    private function evOut(array $s, array $before, array $ref, float $kwh): array
    {
        $eur = $before['total'] !== null && $ref['total'] !== null ? $ref['total'] - $before['total'] : null;
        $fuel = $s['ev']['fuel_saved_eur_year']; $inv = $s['ev']['invest_eur'];
        $net = $eur !== null && $fuel !== null ? $fuel - $eur : null;
        $month = $net !== null && $net > 0.005 && $inv !== null ? (int)ceil($inv / ($net / 12.0) - 1e-9) : null;
        [$y, $m] = ScenarioMoney::yearsAndMonths($month);
        return ['kwh' => self::r($kwh, 1), 'eur_year' => self::r($eur, 2), 'fuel_saved_eur_year' => $fuel, 'net_eur_year' => self::r($net, 2), 'invest_eur' => $inv, 'paid_month' => $month, 'paid_years' => $y,
                'paid_rest_months' => $m, 'reason_code' => $eur === null ? 'no_price' : ($fuel === null ? 'car_fuel_open' : ($inv === null ? 'car_cost_open' : ($month === null ? 'never_pays' : null)))];
    }

    /** Sonne der Auswahl: Ertrag, selbst genutzt (weniger Netzbezug durch PV und Speicher), eingespeist. @return array<string,mixed>|null */
    private function solarOut(array $h, array $tech, array $ref, array $inv, array $refLv): ?array
    {
        if ($tech['pv'] <= 0 && $tech['battery'] <= 0 && $tech['plug'] <= 0) return null;
        $head = ['kwp' => $tech['plug'] > 0 ? $tech['plug'] : $tech['pv'], 'plug' => $tech['plug'] > 0, 'battery_kwh' => $tech['battery'], 'profile' => $this->gridOf($h)['profile'] ?? null, 'year' => $this->gridOf($h)['year'] ?? null,
                 // v3.15.0 (K1-2, Punkt 7) — neue PV neben einer vorhandenen: „PV erweitern“ (die neue Einspeisung zur neuen Vergütung)
                 'extends' => $h['pv'] !== null && $tech['pv'] > 0];
        $no = ['yield_kwh' => null, 'yield_per_kwp' => null, 'self_kwh' => null, 'self_kwh_low' => null, 'self_kwh_high' => null, 'self_pct' => null, 'feed_kwh' => null, 'autarky_pct' => null];
        if ($inv['total'] === null) return $head + $no + ['reason_code' => $inv['reason_code']];
        // derselbe Haushalt mit neuer Heizung, aber ohne neue Sonne und Speicher
        $dark = $this->yearOf($h, ['tech' => ['pv' => 0.0, 'battery' => 0.0, 'plug' => 0.0] + $tech] + $refLv);
        $y = $inv['sun']['yield']; $self = []; $feed = []; $selfMid = []; $feedMid = []; $cut = []; $cutMid = []; $clipMid = [];
        foreach ($inv['sun']['edges'] as $name => $e) {
            $d = $dark['sun']['edges'][$name] ?? $dark['sun']['edges'][explode('~', $name)[0]] ?? $dark['sun']['edges']['flat'];
            $self[] = $d['import'] - $e['import']; $feed[] = $e['feed'] - $d['feed']; $cut[] = $e['cut'] ?? 0.0;
            // v3.15.0 (K1-2, Punkte 5 und 6) — die Mitte ohne die Rechenwege nur für die Grenzen (edgeOnly)
            if (!self::edgeOnly($name)) { $selfMid[] = end($self); $feedMid[] = end($feed); $cutMid[] = end($cut); $clipMid[] = $e['clipped'] ?? 0.0; }
        }
        $mid = array_sum($selfMid) / count($selfMid); $feed = $feedMid;
        // v3.15.0 (K1-2, Punkt 9) — Balkonkraftwerk: der Ertrag nach dem Wechselrichter (was er über 800 VA nicht abgibt, fehlt)
        $clip = $clipMid !== [] ? array_sum($clipMid) / count($clipMid) : 0.0;
        $y -= $clip;
        $load = array_sum($dark['qty']['strom']) + ($h['pv'] !== null ? array_sum(array_map(fn($m) => $m['base']['gen'] - $m['base']['feed'], $h['pv']['months'])) : 0.0);
        $own = $h['pv'] !== null ? array_sum(array_map(fn($m) => $m['base']['gen'] - $m['base']['feed'], $h['pv']['months'])) : 0.0;
        return $head + ['yield_kwh' => self::r($y, 1), 'yield_per_kwp' => $head['kwp'] > 0 ? self::r($y / $head['kwp'], 1) : null, 'self_kwh' => self::r($mid, 1), 'self_kwh_low' => self::r(min($self), 1),
            'self_kwh_high' => self::r(max($self), 1), 'self_pct' => $y > 0 ? self::r(100.0 * $mid / $y, 1) : null, 'feed_kwh' => self::r(array_sum($feed) / count($feed), 1),
            'autarky_pct' => $load > 0 ? self::r(100.0 * ($own + $mid) / $load, 1) : null, 'reason_code' => null,
            // v3.15.0 (K1-2, Punkt 5) — selbst genutzt je Tagesgang (Mitte aus SHAPES, Grenzen auch aus EDGE_SHAPES)
            'self_kwh_by_profile' => array_map(fn($x) => self::r($x, 1), array_combine(array_keys($inv['sun']['edges']), $self)),
            // v3.15.0 (K1-2, Punkt 6) — EEG 2027: abgeregelte Sonne im Jahr (Mitte, höchstens) und die Grenze, wenn sie gilt
            'cut_kwh' => self::r(array_sum($cutMid) / count($cutMid), 1), 'cut_kwh_high' => self::r(max($cut), 1), 'feed_cap' => $inv['feed_cap'] ?? null,
            // v3.15.0 (K1-2, Punkt 9) — Wechselrichter des Balkonkraftwerks (Länderkern) und was er kappt
            'inverter_va' => ($inv['sun']['inverter_kwh'] ?? null) !== null ? $inv['sun']['inverter_kwh'] * 1000.0 : null, 'clipped_kwh' => self::r($clip, 1)];
    }

    /**
     * Werte mit Herkunft (Konzept 4). `value` ist der Vorschlag der App, `used` der gerechnete Wert. Kosten und alles, wofür
     * keine geprüfte Quelle vorliegt, ist `open`, bis jemand es einträgt.
     *
     * v3.15.0 (K2) — die Richtwerte aus dem Länderkern (CountryRules::workshopData), additiv je Eintrag:
     *   low, high        Spanne (null, wo die Quelle keine nennt)
     *   source           Schlüssel der Quelle; source_name (kurzer Name, wie die Stelle heißt, unübersetzt), source_url,
     *                    as_of (Stand der Quelle, JJJJ-MM-TT oder JJJJ-MM), checked_on (Tag des Abrufs), source_status (W
     *                    Primärstelle, S Testinstitut oder Sekundärquelle)
     *   derived          true, wenn die Zahl aus Angaben der Quelle gebildet ist (Mitte einer Spanne)
     *   hint             Code für den Hinweis an einem offenen Feld (wo man den Wert erfährt)
     *   detail           wahlfrei: Größenklassen, Rechenweg der Dämmung, fehlende Hausangaben (`ask`)
     * Ein Wert mit `basis` `comparison_only` steht neben der Rechnung, nicht in ihr. Die Förderung bleibt immer offen.
     *
     * @return list<array<string,mixed>>
     */
    private function values(array $s, array $h): array
    {
        $out = []; $wd = $h['wd']; $src = $wd['sources'] ?? [];
        $add = function (string $key, mixed $value, mixed $entered, ?string $unit, string $origin, ?string $basis = null, ?string $source = null, array $more = []) use (&$out, $src): void {
            $q = $source !== null ? ($src[$source] ?? null) : null;
            $row = ['key' => $key, 'value' => $value, 'used' => $entered ?? $value, 'unit' => $unit, 'origin' => $entered !== null ? 'entered' : ($value === null ? 'open' : $origin), 'suggested_from' => $value === null ? null : $origin,
                    'basis' => $basis, 'source' => $source, 'as_of' => $q['as_of'] ?? null,
                    'low' => null, 'high' => null, 'source_name' => $q['name'] ?? null, 'source_url' => $q['url'] ?? null, 'checked_on' => $q['checked_on'] ?? null,
                    'source_status' => $q['status'] ?? null, 'derived' => false, 'hint' => null, 'detail' => null];
            $out[] = array_replace($row, array_intersect_key($more, $row));
        };
        $r = fn(?float $x, int $d = 2): ?float => $x === null ? null : round($x, $d);
        if ($h['heat_key'] !== null) {
            $built = is_numeric($this->settings->get('baujahr'));
            $add('surface', $this->surfaceFromYear(), $s['heat']['surface'], null, $built ? 'house' : 'assumption', $built ? 'year_built' : 'cautious');
            $add('efficiency', $h['heat_key'] === 'fernwaerme' ? 1.0 : ScenarioDelivery::ASSUMED['efficiency_old'], $s['heat']['efficiency'], 'factor', 'assumption', 'app');
            $add('jaz_reference', ScenarioDelivery::ASSUMED['jaz'], null, 'factor', 'assumption', 'surface_' . HeatingPhysics::REFERENCE_SURFACE);
            $add('jaz', null, $s['invest']['jaz'], 'factor', 'assumption');
            $field = Registry::current($this->settings)->heatPumpFieldJaz($h['today']);
            if ($field !== null) $add('jaz_field_test', (float)$field['mean'], null, 'factor', 'source', 'comparison_only', (string)$field['source'],
                ['used' => null, 'as_of' => (string)$field['period'], 'low' => (float)$field['min'], 'high' => (float)$field['max']]);
            $add('hp_flow_max', HeatingPhysics::HP_FLOW_MAX, null, '°C', 'assumption', 'app');
            $add('design_temperature', HeatingPhysics::DESIGN, null, '°C', 'assumption', 'app');
            // v3.15.0 (K1-2, Punkt 4) — Leistung der neuen Wärmepumpe: Vorschlag die Heizlast aus dem Verbrauch, gerechnet nur mit Eingabe
            // v3.15.0 (skw, L-SK4) — dieselbe Heizlast wie `heating.load_kw` (heatLoad, eine Rechnung)
            $kw = $this->heatLoad($h);
            $add('hp_kw', $kw !== null ? round($kw, 1) : null, $s['invest']['hp_kw'], 'kW', 'measured', 'heat_load_from_consumption', null, ['used' => $s['invest']['hp_kw']]);
            // v3.15.0 (K1-2, Punkt 2) — Leistung der vorhandenen Wärmepumpe: eingegeben, sonst der Monat mit der meisten Wärme
            if ($h['hybrid'] !== null) $add('hp_kw_existing', $this->existingKw($h), $s['heat']['hp_kw'], 'kW', 'measured', 'busiest_month');
            // v3.15.0 (K1-2, Punkt 7, Lead F8 A) — Pellets als neue Heizung: Preis aus dem Länderkern (DEPI), Nutzungsgrad als Annahme
            $pp = $wd['PELLET_PRICE'] ?? null;
            $add('pellet_eur_per_kg', $pp !== null ? (float)$pp['eur_per_kg'] : null, $s['invest']['pellet_eur_per_kg'], 'EUR/kg', 'source', 'monthly_average', $pp['source'] ?? null,
                ['detail' => $pp !== null ? ['period' => (string)$pp['period'], 'kwh_per_kg' => ScenarioDelivery::kwhPerUnit($this->settings, 'pellets')] : null]);
            $add('pellets_efficiency', ScenarioDelivery::ASSUMED['efficiency_new'], null, 'factor', 'assumption', 'app');
        }
        // v3.15.0 (K1-2, Punkt 7, Lead F7 A) — Preis je Liter bzw. kg der vorhandenen Heizung (Stufe 2): Pellets mit Vorschlag, Heizöl offen
        foreach (['heizoel' => 'fuel_price_heizoel', 'pellets' => 'fuel_price_pellets'] as $u => $key) {
            if (array_filter($h['carriers'], fn($c) => $c['utility'] === $u && $c['role'] === 'heat') === []) continue;
            $pp = $u === 'pellets' ? ($wd['PELLET_PRICE'] ?? null) : null;
            $add($key, $pp !== null ? (float)$pp['eur_per_kg'] : null, $s['saving']['fuel_prices'][$u] ?? null, $u === 'pellets' ? 'EUR/kg' : 'EUR/l', 'source',
                $pp !== null ? 'monthly_average' : null, $pp['source'] ?? null, ['hint' => $pp === null ? 'price_of_last_delivery' : null]);
        }
        // v3.15.0 (K1-2, Punkt 7, L-K3) — Modell der Prognose (Stufe 1), wie in der Werkstatt je Zähler
        $add('model', 'standard', $s['model'] !== 'standard' ? $s['model'] : null, null, 'default', 'app');
        $add('regression', 'auto', $s['regression'], null, 'default', 'app');

        // ── v3.15.0 (K1-2, L-K1 F4) — „1 Grad weniger“ je Energieträger: Anteil an seiner Menge, Vorschlag für −1 Grad, gerechnet
        // mit der Eingabe; der Weg (Heizmodell oder Gradtage) und seine Spanne stehen in `detail`
        if ($h['room_ok']) foreach ($h['carriers'] as $k => $c) {
            $one = $this->roomEffect($c, -1.0, $h['limit']);
            if ($one === null || $one['qty'] <= 0) continue;
            $d = $s['saving']['room_delta'];
            $used = $d != 0.0 ? $this->roomEffect($c, $d, $h['limit']) : null;
            $pct = fn(?float $x) => $x === null ? null : round(100.0 * $x / $one['qty'], 1);
            $add('room_effect_pct', $pct($one['kwh']), null, '%', 'assumption', $one['method'], null,
                ['used' => $used !== null ? $pct($used['kwh']) : null, 'low' => $pct($one['low']), 'high' => $pct($one['high']),
                 'hint' => $one['method'] === 'degree_days_household' ? 'lighting_in_winter' : null,
                 'detail' => ['carrier' => $k, 'room_delta' => $d != 0.0 ? $d : -1.0, 'limit_c' => $one['limit'], 'limit_spread_c' => self::ROOM_LIMIT_SPREAD,
                              'saved_kwh' => round($one['kwh'], 1), 'saved_kwh_low' => $one['low'] !== null ? round($one['low'], 1) : null, 'saved_kwh_high' => $one['high'] !== null ? round($one['high'], 1) : null,
                              'qty_kwh' => round($one['qty'], 1), 'heat_kwh' => $one['heat_kwh'] !== null ? round($one['heat_kwh'], 1) : null,
                              'base_kwh_day' => $one['base_day'] !== null ? round($one['base_day'], 2) : null, 'summer_months' => $one['method'] === 'heat_model' ? null : AnomalyService::SUMMER_REF_MONTHS,
                              'cop_unchanged' => $c['role'] !== 'heat']]);
        }

        // ── Sonne, Speicher, Balkonkraftwerk ──
        $y = $this->yieldFromRadiation($h);
        $op = $wd['PV_OPERATION'] ?? null;
        $best = $y !== null && $op !== null ? WorkshopValues::optimalYield($op['optimal_yield'], $y / HomeSolar::YIELD_PER_RADIATION) : null;
        $meas = $this->measuredYield($h);
        // v3.15.0 (K1-2, Punkt 7) — PV erweitern: mit der Größe der vorhandenen PV ihr gemessener Ertrag je kWp als Vorschlag
        if ($meas !== null) $add('pv_yield_per_kwp', $r($meas, 0), $s['invest']['pv_yield_per_kwp'], 'kWh/kWp', 'measured', 'existing_pv', null, ['high' => $r($best, 0)]);
        else $add('pv_yield_per_kwp', $r($y, 0), $s['invest']['pv_yield_per_kwp'], 'kWh/kWp', 'assumption', 'radiation_normal', $best !== null ? $op['source'] : null, ['high' => $r($best, 0)]);
        if ($h['pv'] !== null) $add('pv_kwp_now', null, $s['invest']['pv_kwp_now'], 'kWp', 'entered', 'existing_pv', null, ['hint' => 'size_of_existing_pv']);
        $profile = isset($h['carriers']['strom']) ? (($h['pv']['source'] ?? null) === 'intervals' || ($h['pv'] === null && $this->ownLoad($h) !== null) ? 'measured' : 'shapes') : null;
        $add('load_profile', $profile, null, null, $profile === 'measured' ? 'measured' : 'assumption', $profile === 'measured' ? 'quarter_hours' : 'two_shapes');
        $bat = $wd['BATTERY'] ?? null;
        $belegt = $bat !== null && abs((float)$bat['efficiency'] - ScenarioPv::BATTERY_EFFICIENCY) < 1e-9;
        $add('battery_efficiency', ScenarioPv::BATTERY_EFFICIENCY, null, 'factor', $belegt ? 'source' : 'assumption', 'app', $belegt ? $bat['source'] : null);
        $repl = $s['money']['replacements'];
        $add('battery_replacement_share', $bat !== null ? (float)$bat['replacement_share'] : null, null, 'factor', 'source', 'after_life_years', $bat['source'] ?? null,
            ['used' => $repl === null && $bat !== null ? (float)$bat['replacement_share'] : null, 'origin' => $repl !== null ? 'entered' : ($bat !== null ? 'source' : 'open'),
             'low' => $bat['replacement_low'] ?? null, 'high' => $bat['replacement_high'] ?? null, 'derived' => $bat !== null,
             'detail' => $bat !== null ? ['life_years' => (int)$bat['life_years']] : null]);
        $pv = (float)$s['invest']['pv_kwp'];
        $maint = $op !== null && $pv > 0 ? round($pv * (float)$op['eur_per_kwp_year'], 2) : null;
        $add('maintenance_eur_year', $maint, $s['money']['maintenance_eur_year'], 'EUR/year', 'source', 'pv_per_kwp', $op !== null ? $op['source'] : null,
            ['used' => $s['money']['maintenance_eur_year'] ?? $maint ?? 0.0, 'detail' => $op !== null ? ['eur_per_kwp_year' => (float)$op['eur_per_kwp_year'], 'life_years' => (int)$op['life_years']] : null]);
        $add('plug_factor', HomeSolar::PLUG_FACTOR, null, 'factor', 'assumption', 'app');
        if (isset($wd['PLUG_IN_SOLAR'])) $add('plug_yield_per_kwp', (float)$wd['PLUG_IN_SOLAR']['yield_per_kwp_vertical_south'], null, 'kWh/kWp', 'source', 'comparison_only', $wd['PLUG_IN_SOLAR']['source'], ['used' => null, 'derived' => true]);
        if (isset($wd['PLUG_IN_LIMITS'])) $add('plug_kwp_max', (float)$wd['PLUG_IN_LIMITS']['kwp'], null, 'kWp', 'source', 'legal_limit', $wd['PLUG_IN_LIMITS']['source'],
            ['used' => null, 'detail' => ['inverter_va' => (float)$wd['PLUG_IN_LIMITS']['inverter_va']]]);

        // ── Preise, die nur der Versorger kennt (L-K2 F1: Einspeisung gehört dem Paket EEG) ──
        // v3.15.0 (eeg2, E72, L-EEG2-1) — Vergütung der neuen PV aus dem Länderkern (EEG 2027), nach Größe und Tag der
        // Inbetriebnahme (erster Tag des Folgemonats, `detail.commissioned_on`); ab 20 kW oder ab Inbetriebnahme 2031 der Marktwert
        // ohne Zahl (`hint` market_value); vor 2027 (altes Recht) offen wie bisher
        $fi = $this->feedInFor($h, (float)$s['invest']['pv_kwp'] > 0 ? (float)$s['invest']['pv_kwp'] : (float)self::SEARCH_PV_FROM);
        $kind = $fi['kind'] ?? null;
        $tariff = $kind === 'feed_in_tariff';
        // gerechnet wird der Vorschlag nur, wo eine neue PV gerechnet oder gesucht wird (sonst `used` null wie beim E-Auto)
        $pvInCalc = (float)$s['invest']['pv_kwp'] > 0 || (($s['search']['allow']['pv'] ?? false) && !$this->noOwnRoof($s));
        $add('feed_in_ct', $tariff ? (float)$fi['ct'] : null, $s['invest']['feed_in_ct'], 'ct/kWh', 'source', $tariff ? 'at_commissioning' : null,
            $tariff ? ((int)$fi['degression_steps'] > 0 ? 'de.eeg.49' : 'de.eeg.48.2') : null,
            // v3.15.1 (#148) — der Hinweis nennt den Satz der Bundesnetzagentur: nur in einem Land, dessen Kern eine Vergütung kennt
            ($kind === 'market_value' ? ['hint' => 'market_value'] : ['hint' => !$tariff && Registry::current($this->settings)->has('feed_in_rate') ? 'feed_in_rate_at_commissioning' : null]) +
            ['used' => $s['invest']['feed_in_ct'] ?? ($pvInCalc && $tariff ? (float)$fi['ct'] : null),
             'detail' => ($fi['status'] ?? null) === 'in_force' ? ['commissioned_on' => (string)$fi['commissioned_on'], 'kind' => $kind,
                 'kw_below' => $fi['kw_below'] ?? null, 'state_aid' => (string)$fi['state_aid'], 'degression_steps' => $fi['degression_steps'] ?? null,
                 'by_year' => $fi['by_year'] ?? null, 'sources' => $fi['sources'] ?? []] : null]);
        $dh = isset($wd['DISTRICT_PRICE_HINT']) ? $wd['DISTRICT_PRICE_HINT']['source'] : null;
        foreach (['district_ct' => 'ct/kWh', 'district_base_eur_month' => 'EUR/Monat'] as $k => $u) $add($k, null, $s['invest'][$k], $u, 'source', null, $dh, ['hint' => $dh !== null ? 'published_by_supplier' : null]);

        // ── Dämmung: „Dach dämmen“ ist die oberste Geschossdecke; Außenwand und Kellerdecke nur zum Vergleich ──
        $ins = $h['insulation'];
        $part = fn(string $p) => $ins['parts'][$p] ?? null;
        $why = $ins['reason_code'] ?? ($h['heat_key'] === null ? 'no_heat_meter' : null);
        $insDetail = fn(?array $x) => $x === null ? ['ask' => $ins['ask'], 'reason_code' => $why] : [
            'area_m2' => array_map(fn($v) => round($v, 1), $x['area_m2']), 'u_before' => array_map(fn($v) => round($v, 3), $x['u_before']),
            'u_table' => $x['u_table'], 'calibration' => round($x['calibration'], 3), 'u_after' => $x['u_after'],
            'thickness_cm' => array_map(fn($v) => round($v, 1), $x['thickness_cm']), 'saving_kwh' => array_map(fn($v) => round($v, 0), $x['saving_kwh']),
            'heat_kwh' => $ins['heat_kwh'] !== null ? round($ins['heat_kwh'], 0) : null, 'degree_days' => round((float)$x['degree_days'], 0), 'price_factor' => round($x['price_factor'], 4),
            'capped' => $x['capped'], 'needed' => $x['needed'], 'floors_assumed' => WorkshopValues::FLOORS, 'ask' => [], 'reason_code' => null,
            'sources' => ['de.banz.datenaufnahme_wg_2020', 'de.gmodg.anlage7', 'de.iwu.kurzverfahren_2005', 'de.iwu.kostenfunktionen_2024', 'de.destatis.bpi_maintenance']];
        $roof = $part('top_floor');
        $roofPct = $roof !== null && $roof['heat_pct'] !== null ? $roof['heat_pct'] : null;
        $ownRoof = $s['invest']['roof_heat_pct'] > 0 ? $s['invest']['roof_heat_pct'] : null;
        // gerechnet wird das Dach nur, wenn es gewählt ist (eigener Anteil oder `invest.roof`), sonst ist `used` null
        $add('roof_heat_pct', $roofPct !== null ? round($roofPct[0], 1) : null, $ownRoof, '%', 'house', 'insulation_physics',
            $roofPct !== null ? 'de.banz.datenaufnahme_wg_2020' : null,
            ['used' => $ownRoof ?? ($s['invest']['roof'] && $roofPct !== null ? round($this->roofPct($h), 1) : null),
             'low' => $roofPct !== null ? round($roofPct[1], 1) : null, 'high' => $roofPct !== null ? round($roofPct[2], 1) : null, 'detail' => $insDetail($roof)]);
        foreach (['wall', 'cellar'] as $p) {
            $x = $part($p);
            $pct = $x !== null && $x['heat_pct'] !== null ? $x['heat_pct'] : null;
            $add($p . '_heat_pct', $pct !== null ? round($pct[0], 1) : null, null, '%', 'house', 'comparison_only', $pct !== null ? 'de.banz.datenaufnahme_wg_2020' : null,
                ['used' => null, 'low' => $pct !== null ? round($pct[1], 1) : null, 'high' => $pct !== null ? round($pct[2], 1) : null,
                 'detail' => $x === null && $p === 'cellar' && ($ins['heated_basement'] ?? false) ? ['ask' => [], 'reason_code' => 'heated_basement'] : $insDetail($x)]);
            $add($p . '_eur', $x !== null && $x['needed'] ? round($x['eur'][0], 0) : null, null, 'EUR', 'house', 'comparison_only', $x !== null ? 'de.iwu.kostenfunktionen_2024' : null,
                ['used' => null, 'low' => $x !== null && $x['needed'] ? round($x['eur'][1], 0) : null, 'high' => $x !== null && $x['needed'] ? round($x['eur'][2], 0) : null]);
        }
        $add('dryer_kwh_per_load', null, $s['saving']['dryer_kwh_per_load'], 'kWh', 'source');

        // ── Kosten: Richtwert nach der gewählten Größe; die Förderung nie (E83 K-3) ──
        $tech = $this->techOf($s, $h);
        $sug = $this->costsFor(['s' => ['costs' => array_fill_keys(self::COSTS, null)] + $s] + $h, $tech);
        foreach ($s['costs'] as $k => $v) {
            $unit = $k === 'pv_eur_per_kwp' ? 'EUR/kWp' : ($k === 'battery_eur_per_kwh' ? 'EUR/kWh' : 'EUR');
            $table = ['pv_eur_per_kwp' => 'PV_EUR_PER_KWP', 'battery_eur_per_kwh' => 'BATTERY_EUR_PER_KWH', 'heat_pump_eur' => 'HEAT_PUMP_EUR', 'plug_eur' => 'PLUG_IN_SOLAR'][$k] ?? null;
            $t = $table !== null ? ($wd[$table] ?? null) : null;
            $more = [];
            if ($k === 'subsidy_eur') { $add($k, null, $v, $unit, 'source', 'depends_on_household', null, ['hint' => 'subsidy_by_application']); continue; }
            if ($k === 'roof_eur') {
                $more = $roof !== null && $roof['needed'] ? ['low' => round($roof['eur'][1], 0), 'high' => round($roof['eur'][2], 0)] : [];
                $add($k, $roof !== null && $roof['needed'] ? round($roof['eur'][0], 0) : null, $v, $unit, 'house', 'insulation_physics', $roof !== null ? 'de.iwu.kostenfunktionen_2024' : null, $more + ['detail' => $insDetail($roof)]);
                continue;
            }
            if ($t !== null) {
                $more = ['low' => isset($t['low']) ? (float)$t['low'] : null, 'high' => isset($t['high']) ? (float)$t['high'] : null, 'derived' => in_array('eur', $t['derived'] ?? [], true)];
                if (isset($t['bands'])) $more['detail'] = ['bands' => $t['bands'], 'range_source' => $t['range_source'] ?? null];
            }
            $add($k, $t !== null ? $sug[$k] : null, $v, $unit, 'source', isset($t['bands']) ? 'by_size' : null, $t['source'] ?? null, $more);
        }

        // ── Geld: Zins belegt, Laufzeit eine Vorgabe der App (L-K2) ──
        $li = $wd['LOAN_INTEREST_PCT'] ?? null;
        $add('loan_interest_pct', $li !== null ? (float)$li['pct'] : null, $s['money']['loan_interest_pct'], '%', 'source', 'new_housing_loans', $li['source'] ?? null,
            ['low' => $li !== null ? (float)$li['low'] : null, 'high' => $li !== null ? (float)$li['high'] : null, 'detail' => $li !== null ? ['period' => (string)$li['period']] : null]);
        $add('loan_years', WorkshopValues::LOAN_YEARS_DEFAULT, $s['money']['loan_years'], 'years', 'default', 'app');
        // Preisentwicklung: neutral vorbelegt (E87 Abschnitt 11), eine Vorgabe der App, keine Prognose
        foreach (['power_pct_year', 'fuel_pct_year', 'water_pct_year', 'feed_in_pct_year'] as $k) {
            $add($k, 0.0, (float)$s['money'][$k] !== 0.0 ? (float)$s['money'][$k] : null, '%/year', 'default', 'neutral');
        }
        // v3.15.0 (co2w, E90, Lead F5 A) — CO₂-Preis ab einem Jahr (Szenario der Prognose): Vorschlag aus den Einstellungen, ein eigener
        // Wert gilt nur für diese Rechnung. Ohne Preis leer (wahlfrei) mit dem, womit die App weiterrechnet: ab dem ersten Jahr ohne
        // veröffentlichten Preis der letzte bekannte (Co2CostService::priceForYear, `detail`). Nur in Ländern mit CO₂-Preis.
        if (Countries::co2Scheme((string)$this->settings->get('country', 'DE')) !== null) {
            $set = $this->settings->get('co2_price_scenario_eur_t');
            $cs = $h['co2s'];
            $assumed = null;
            for ($y = (int)substr($h['today'], 0, 4), $end = $y + 50; $y <= $end; $y++) {
                $p = Co2CostService::priceForYear($this->settings, $y);
                if ($p['eur_t'] === null) break;
                if ($p['assumed']) { $assumed = ['year' => $y, 'eur_t' => $p['eur_t']]; break; }
            }
            $add('co2_scenario_eur_t', is_numeric($set) ? (float)$set : null, $s['money']['co2_scenario_eur_t'], 'EUR/t', 'settings', 'forecast_scenario', null,
                ['used' => $cs['eur_t'] ?? null, 'detail' => $assumed !== null ? ['assumed_from' => $assumed['year'], 'assumed_eur_t' => $assumed['eur_t']] : null]);
            $add('co2_scenario_from', (int)$this->settings->get('co2_price_scenario_from', 2028), $s['money']['co2_scenario_from'], 'year',
                $this->settings->isStored('co2_price_scenario_from') ? 'settings' : 'default', 'forecast_scenario', null, ['used' => $cs['from'] ?? null]);
        }

        // ── E-Auto: Vorschlag fürs Feld, gerechnet wird erst mit eingegebenen Kilometern ──
        $km = $s['ev']['km'] > 0 ? $s['ev']['km'] : null;
        $ek = $wd['EV_KM_YEAR'] ?? null;
        $add('ev_km', $ek !== null ? (float)$ek['km'] : null, $km, 'km/year', 'source', 'battery_electric_average', $ek['source'] ?? null, ['used' => $km, 'detail' => $ek !== null ? ['year' => (int)$ek['year']] : null]);
        $ec = $wd['EV_KWH_PER_100KM'] ?? null;
        $add('ev_kwh_per_100km', null, $s['ev']['kwh_per_100km'], 'kWh/100km', 'source', 'test_range_only', $ec['source'] ?? null,
            ['low' => $ec !== null ? (float)$ec['low'] : null, 'high' => $ec !== null ? (float)$ec['high'] : null, 'hint' => 'vehicle_data_sheet']);

        // ── v3.15.0 (W4, Lead F1 A) — § 14a: Netz-Arbeitspreis aus dem Modul-1-Betrag eines Vertrags (wie die Karte), sonst offen; der
        // Umbau für Modul 2 wahlfrei. Nur, wo § 14a zählt: Gerät für den Hebel, neue Wärmepumpe (gewählt oder in der Suche), E-Auto
        $c = $h['p14a'] ?? null;
        $newHp = in_array($s['invest']['heating'], ['heat_pump', 'hybrid'], true) || ($s['search']['allow']['heat_pump'] ?? false) || ($s['search']['allow']['hybrid'] ?? false);
        if ($c !== null && ($c['lever'] !== [] || $newHp || $s['ev']['km'] > 0)) {
            $m1 = $c['module1'];
            $add('p14a_ap_ct', WorkshopPara14a::apFromContract(Registry::current($this->settings)->charges(), $c), $s['p14a']['ap_ct'], 'ct/kWh', 'house', 'module1_amount', null,
                ['hint' => 'grid_price_sheet', 'detail' => ['module1_eur' => $m1['value'] ?? null, 'from' => $m1['from'] ?? null, 'net' => $s['p14a']['ap_net']]]);
            $add('p14a_install_eur', null, $s['p14a']['install_eur'], 'EUR', 'open', null, null, ['hint' => 'second_metering_point']);
        }
        return $out;
    }

    private function yieldFromRadiation(array $h): ?float
    {
        $h['s']['invest']['pv_yield_per_kwp'] = null; $h['s']['invest']['pv_kwp_now'] = null;
        return $this->yieldPerKwp($h);
    }

    /** Ertrag je kWp der vorhandenen PV im Grundjahr (Erzeugung ÷ eingegebene Größe); null ohne PV oder ohne Größe. */
    private function measuredYield(array $h): ?float
    {
        $now = $h['s']['invest']['pv_kwp_now'];
        if ($now === null || $h['pv'] === null) return null;
        $gen = array_sum(array_map(fn($m) => (float)$m['base']['gen'], $h['pv']['months']));
        return $gen > 0 ? $gen / $now : null;
    }

    /**
     * Der Rechenweg: je Schritt der Treppe und fürs Geld die eingesetzten Zahlen als Schlüssel und Werte. Preis je Einheit
     * ist der mittlere der gerechneten Menge (Euro der Änderung ÷ Menge der Änderung), damit die Zeile aufgeht.
     *
     * @return list<array<string,mixed>>
     */
    private function steps(array $h, array $path, ?array $money, ?array $co2Way = null, array $paidWay = []): array
    {
        $out = []; $prev = null;
        foreach ($path as $p) {
            if ($p[2]['total'] === null) break;
            if ($p[0] === 'step') {
                $lines = [];
                foreach ($this->order($p[2]) as $k) {
                    $q0 = array_sum($prev['qty'][$k] ?? [0.0]); $q1 = array_sum($p[2]['qty'][$k]); $e0 = array_sum($prev['eur'][$k] ?? [0.0]); $e1 = array_sum($p[2]['eur'][$k]);
                    if (abs($q1 - $q0) < 0.05 && abs($e1 - $e0) < 0.005) continue;
                    $fixed0 = $this->fixedOf($h, $prevLv, $k, $prev); $fixed1 = $this->fixedOf($h, $p[3], $k, $p[2]);
                    $lines[] = ['carrier' => $k, 'qty_before' => self::r($q0, 1), 'qty_after' => self::r($q1, 1),
                        'ct_before' => $q0 > 0 ? self::r(($e0 - $fixed0) / $q0 * 100.0, 2) : null, 'ct_after' => $q1 > 0 ? self::r(($e1 - $fixed1) / $q1 * 100.0, 2) : null,
                        'fixed_before' => self::r($fixed0, 2), 'fixed_after' => self::r($fixed1, 2), 'eur_before' => self::r($e0, 2), 'eur_after' => self::r($e1, 2)];
                }
                $x = $p[2]['heating'] ?? null; $extra = [];
                if ($p[1] === 'heating' && ($x['jaz'] ?? null) !== null) $extra = ['heat_kwh' => self::r((array_sum($x['split']['heat']) + array_sum($x['split']['base'])) * $h['efficiency'], 1), 'efficiency' => $h['efficiency'],
                    'hp_heat_kwh' => self::r((array_sum($x['power']) - ($x['rod_kwh'] ?? 0.0)) * $x['jaz'], 1), 'jaz' => self::r($x['jaz'], 2), 'hp_power_kwh' => self::r(array_sum($x['power']), 1), 'surface' => $x['surface'],
                    'rod_kwh' => self::r($x['rod_kwh'] ?? 0.0, 1), 'sun_share' => self::sunPart($x),
                    'break_even_cop' => isset($x['break_even']) && is_finite($a = array_sum($x['break_even']) / 12.0) ? self::r($a, 2) : null];
                // v3.15.0 (K1-2, Punkt 2) — vorhandene Hybridheizung: Wärme, Leistung, Arbeitszahl heute und eingestellt
                if ($p[1] === 'hybrid' && ($e = $p[2]['existing'] ?? null) !== null) $extra = ['heat_kwh' => self::r($e['heat_kwh'], 1), 'hp_kw' => $e['hp_kw'], 'hp_kw_source' => $e['hp_kw_source'],
                    'jaz_today' => self::r($e['jaz_today'], 2), 'jaz' => self::r($e['jaz'], 2), 'hp_heat_kwh_today' => self::r($e['hp_heat_today'], 1), 'hp_heat_kwh' => self::r($e['hp_heat'], 1)];
                if (in_array($p[1], ['pv', 'plug'], true)) $extra = ['kwp' => $p[1] === 'pv' ? $p[3]['tech']['pv'] : $p[3]['tech']['plug'], 'yield_kwh' => self::r($p[2]['sun']['yield'], 1)];
                if ($p[1] === 'battery') $extra = ['battery_kwh' => $p[3]['tech']['battery']];
                // v3.15.0 (W4) — § 14a: je Gerät des Schritts Modul, Netzbezug, Arbeitspreis und Betrag (Hebel, neue Wärmepumpe, E-Auto)
                $kind = ['p14a' => 'lever', 'p14a_new' => 'heat_pump', 'ev' => 'ev'][$p[1]] ?? null;
                if ($kind !== null && ($way = self::p14aWay($p[2], $kind, $h['p14a'] ?? null)) !== []) $extra['p14a'] = $way;
                $out[] = ['for' => $p[4], 'key' => $p[1], 'values' => $extra + ['lines' => $lines], 'result' => ['eur_year' => self::r($p[2]['total'] - $prev['total'], 2)]];
            }
            $prev = $p[2]; $prevLv = $p[3];
        }
        if ($money !== null && $money['reason_code'] === null) {
            $out[] = ['for' => 'money', 'key' => 'net', 'values' => ['items' => $money['items'], 'subsidy_eur' => $money['subsidy_eur'], 'avoided_eur' => $money['avoided_eur']], 'result' => ['net_eur' => $money['net_eur']]];
            if ($money['loan_eur'] > 0) $out[] = ['for' => 'money', 'key' => 'rate', 'values' => ['loan_eur' => $money['loan_eur'], 'interest_pct' => $money['loan_interest_pct'], 'months' => $money['loan_months']], 'result' => ['rate_eur_month' => $money['rate_eur_month']]];
            // v3.15.0 (co2w, E90) — CO₂-Preis ab einem Jahr: je Jahr des Zeitraums der Aufschlag beider Seiten (vor „bezahlt“, das ihn enthält)
            if ($co2Way !== null) $out[] = ['for' => 'money', 'key' => 'co2', 'values' => ['eur_t' => $co2Way['eur_t'], 'from' => $co2Way['from'], 'lines' => $co2Way['lines']],
                'result' => ['reference_eur_year' => $co2Way['reference_eur_year'], 'with_eur_year' => $co2Way['with_eur_year']]];
            $out[] = ['for' => 'money', 'key' => 'paid', 'values' => ['own_eur' => $money['own_eur'], 'saving_eur_year' => $money['saving_eur_year'], 'rate_eur_month' => $money['rate_eur_month'], 'maintenance_eur_year' => $money['maintenance_eur_year']] + $paidWay, 'result' => ['paid_month' => $money['paid_month']]];
        }
        return $out;
    }

    /**
     * v3.15.1 (#144) — was der Satz „wann es sich trägt“ sonst noch braucht, damit er sich nachrechnen lässt (`steps[key=paid].values`),
     * jedes Feld nur, wenn es zählt:
     *   replacements  Ersatz mit Jahr und Betrag, im ersten Monat nach so vielen Jahren abgezogen
     *   growth        je Energie die Ersparnis im ersten Jahr und ihre Preisentwicklung in % im Jahr (nur mit einer Preisentwicklung)
     *   rest_debt_eur, horizon_years  Restschuld nach dem Verlauf, vom Plus abgezogen
     *
     * @return array<string,mixed>
     */
    private static function paidWay(?array $money): array
    {
        $over = $money['over'] ?? null;
        if ($over === null) return [];
        [$ref, $with, , $f] = $over;
        $growth = [];
        foreach (array_keys($f['growth']) as $k) {
            $d = (float)($ref[$k] ?? 0.0) - (float)($with[$k] ?? 0.0);
            if (abs($d) >= 0.005) $growth[] = ['key' => $k, 'saving_eur_year' => self::r($d, 2), 'pct_year' => (float)$f['growth'][$k]];
        }
        if (array_filter($growth, fn($g) => $g['pct_year'] != 0.0) === []) $growth = [];
        return ($f['replacements'] !== [] ? ['replacements' => $f['replacements']] : []) + ($growth !== [] ? ['growth' => $growth] : [])
            + (isset($money['rest_debt_eur']) ? ['rest_debt_eur' => $money['rest_debt_eur'], 'horizon_years' => $money['horizon_years']] : []);
    }

    /**
     * v3.15.0 (W4) — Rechenweg von § 14a für einen Schritt: die Geräte einer Art mit den eingesetzten Zahlen (wie die Karte:
     * Modul 1 = Pauschale + 750 kWh × Arbeitspreis, Modul 2 = (d + u) × Netzbezug − K − L), dazu woher der Netz-Arbeitspreis
     * kommt (`ap_source` input oder module1 mit dem Namen des Vertrags, Lead F6: wie die Karte der erste Vertrag mit Rabatt).
     *
     * @return list<array<string,mixed>>
     */
    private static function p14aWay(array $y, string $kind, ?array $ctx = null): array
    {
        $out = [];
        foreach ($y['p14a']['devices'] ?? [] as $d) {
            if ($d['kind'] !== $kind || $d['module'] === null) continue;
            $r = $d['result'];
            $out[] = ['kind' => $d['kind'], 'id' => $d['id'], 'name' => $d['name'], 'role' => $d['role'], 'own_point' => $d['own_point'], 'module' => $d['module'],
                      'amount_eur' => $d['amount_eur'], 'kwh' => $d['kwh'], 'kwh_basis' => $d['kwh_basis'], 'ap_ct' => $r['ap_ct'], 'flat_eur' => $r['flat_eur'],
                      'ap_kwh' => round((float)$r['ref_kwh'] * (float)$r['stability'], 1), 'module1_eur' => $d['module1_eur'], 'module1_shared' => $d['module1_shared'],
                      'module2_eur' => $d['module2_eur'], 'module2_counted' => $d['module2_counted'], 'module2_more_eur' => $d['module2_more_eur'], 'd_ct' => $r['module2_saving_ct'],
                      'u_ct' => $r['levy_ct'], 'k_eur' => $r['extra_cost_eur'], 'l_eur' => $r['self_use_loss_eur'] ?? null, 'new_point' => $r['new_point'] ?? null,
                      'install_eur' => $d['install_eur'], 'payback_years' => $d['payback_years'], 'reason_code' => $d['reason_code'],
                      'ap_source' => $r['ap_source'], 'ap_contract' => $r['ap_source'] === 'module1' ? ($ctx['module1']['label'] ?? null) : null,
                      'ap_meter' => $r['ap_source'] === 'module1' ? ($ctx['module1']['meter'] ?? null) : null,
                      'flags' => $r['flags'] ?? []];
        }
        return $out;
    }

    /** Fester Betrag eines Energieträgers im Jahr in einer Rechnung. */
    private function fixedOf(array $h, array $lv, string $k, array $y): float
    {
        if ($k === 'district') return isset($y['eur']['district']) ? 12.0 * (float)$h['s']['invest']['district_base_eur_month'] : 0.0;
        $c = $h['carriers'][$k] ?? null;
        if ($c === null || ($k === $h['heat_key'] && in_array($lv['tech']['heating'], ['heat_pump', 'district', 'pellets'], true))) return 0.0;
        return isset($lv['contract'][$k]) ? array_sum(array_column($lv['contract'][$k]['rows'], 'bp')) : array_sum(array_map(fn($r) => (float)$r['fixed'], $c['rows']));
    }

    // ══ v3.15.0 (K4) — Stützstellen für „Wie sicher ist das?“ ═══════════════

    /**
     * Stützstellen für ScenarioUncertainty: das Haus einmal gelesen, je Stützstelle und je Auswahl der Technik die
     * ungerundeten Eingaben von ScenarioMoney::over, genau so, wie money() sie bildet (eine Regel, kein Nachbau).
     *
     * Eine Stützstelle ändert nur, was die Mengen bewegt; alles andere bleibt wie auf der Seite:
     *   winter_pct  Winter in % gegen das Normal (statt des Winters der Seite)
     *   quality     Faktor auf die Güte der Wärmepumpe (die Arbeitszahl folgt ihm, HeatingPhysics::cop ist linear darin)
     *   yield       Ertrag je kWp der neuen PV in kWh (statt des Werts der Seite)
     *   only        wahlfrei: nur diese Auswahlen (Indizes in `$choices`)
     * Jede Stützstelle rechnet mit frischem Gedächtnis: yearOf() und simulate() merken sich nur die Stellschrauben, nicht
     * Winter, Güte oder Ertrag. Nur das Stundenraster wird geteilt, es hängt an keiner der drei Größen.
     *
     * @param list<array<string,mixed>> $choices Technik wie `invest` (heating, hybrid_mode, surface_new, roof, roof_heat_pct, pv_kwp, battery_kwh, plug_kwp)
     * @param list<array{winter_pct?:float,quality?:float,yield?:float,only?:list<int>}> $nodes
     * @return array{valid:bool,reason_code:?string,winter_pct:float,yield_per_kwp:?float,nodes:list<array<int,array{reason_code:?string,over:?array,jaz:?float,yield:?float}>>}
     */
    public function uncertaintyNodes(array $in, array $choices, array $nodes, ?string $today = null): array
    {
        $s = self::normalize($in);
        $day = $today ?? date('Y-m-d');
        $key = $this->sharedKey($s, $day, $today);
        return $this->consumption->atDate($today, function () use ($s, $day, $choices, $nodes, $key): array {
            // v3.15.0 (k7b) — in shared() dasselbe Haus wie die Stufen; je Stützstelle bleibt das Gedächtnis frisch (nur das Raster geteilt)
            $h = $this->houseOf($s, $day, $key);
            if ($h['carriers'] === []) return ['valid' => false, 'reason_code' => 'no_priced_meter', 'winter_pct' => 0.0, 'yield_per_kwp' => null, 'nodes' => []];
            $evKwh = $s['ev']['km'] * (float)($s['ev']['kwh_per_100km'] ?? 0.0) / 100.0;
            $out = [];
            foreach ($nodes as $node) {
                $hn = $h;
                $hn['memo'] = new \ArrayObject();
                if ($h['memo']->offsetExists('grid')) $hn['memo']['grid'] = $h['memo']['grid'];
                if (isset($node['winter_pct'])) $hn['winter_pct'] = (float)$node['winter_pct'];
                // v3.15.1 (#147) — beide Güten: die neue Wärmepumpe und eine vorhandene Hybridheizung
                if (isset($node['quality'], $h['quality'])) { $hn['quality'] = $h['quality'] * (float)$node['quality']; $hn['quality_new'] = $h['quality_new'] * (float)$node['quality']; }
                if (isset($node['yield'])) $hn['s']['invest']['pv_yield_per_kwp'] = (float)$node['yield'];
                $saving = $this->savingLevers($s, $hn);
                $refLv = ['ev' => $evKwh] + ($s['basis'] === 'today' ? self::levers() : $saving);
                $ref = $this->yearOf($hn, $refLv);
                $row = [];
                foreach ($choices as $i => $c) {
                    if (isset($node['only']) && !in_array($i, $node['only'], true)) continue;
                    $tech = self::tech($c);
                    if (!empty($c['roof']) && $tech['roof'] <= 0) $tech['roof'] = $this->roofPct($hn);
                    if ($tech === self::tech([])) continue;   // keine Technik: keine Zeile, nichts abzuschätzen
                    $inv = $this->yearOf($hn, ['tech' => $tech] + $refLv);
                    $m = $this->money($s, $hn, $ref, $inv, $tech);
                    $row[$i] = ['reason_code' => $m['reason_code'], 'over' => $m['over'], 'jaz' => $inv['heating']['jaz'] ?? null, 'yield' => $inv['sun']['yield'] ?? null];
                }
                if (!$h['memo']->offsetExists('grid') && $hn['memo']->offsetExists('grid')) $h['memo']['grid'] = $hn['memo']['grid'];
                $out[] = $row;
            }
            return ['valid' => true, 'reason_code' => null, 'winter_pct' => $h['winter_pct'], 'yield_per_kwp' => $this->yieldPerKwp($h), 'nodes' => $out];
        });
    }
}
