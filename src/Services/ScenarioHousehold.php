<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Country\Registry;
use Energietracker\Http\NotFoundException;
use Energietracker\Support\LocalizedException;

/**
 * v3.15.0 (W1, E58/E59) — Werkstatt „Haushaltsrechnung“: Heizung, Strom und PV eines Hauses zusammen gerechnet
 * (`POST /api/forecast/scenario/household`). Liest nur, schreibt nichts. Die Werkstatt je Zähler (ScenarioService)
 * bleibt, wie sie ist.
 *
 * ── Eine Basis ──────────────────────────────────────────────────────────
 * Ein Normaljahr Januar bis Dezember (`basis: normal_year`). Je Energieträger kommen Menge und Preis aus derselben
 * Prognose wie in der Werkstatt je Zähler (ForecastService, Mengen wie die Saldo-Karte über estimatedMonths): zwölf
 * Monate ab dem nächsten, je Kalendermonat einer, mit den Preisen der laufenden Verträge in diesen Monaten (fester Teil
 * + Preis je kWh). Die PV kommt aus ihrem Grundjahr auf normaler Sonne (ScenarioPv::householdYear) und liefert nur
 * Änderungen: zusätzlicher Netzbezug und weniger Einspeisung. Der Netzbezug heute bleibt die Prognose des
 * Hausanschlusses.
 *
 * ── Rechenweg je Monat m ────────────────────────────────────────────────
 *   Brennstoff  B = Menge der Heizung nach den Maßnahmen (ScenarioService::quantities)
 *   Wärme       W = B × Nutzungsgrad alt; Strom der Wärmepumpe S = W ÷ JAZ_m (ScenarioDelivery::replacement, die
 *               Arbeitszahl je Monat aus copShape, im Jahr genau die eingegebene JAZ)
 *   Neue Last   L = S + E-Auto (km × kWh je 100 km, gleichmäßig je Tag)
 *   PV          mit Viertelstunden: L je Tag nach den Heizgradtagen des Normals, im Tag die Heizung nach dem
 *               Tagesgang der Temperatur und das E-Auto im Ladefenster (Stufe 3, slotWeights), dann je Platz
 *               (ScenarioPv::simulateSlots mit Last); ohne Viertelstunden eine Spanne (ScenarioPv::monthEdge mit Last:
 *               unten deckt die PV nichts, oben höchstens die Einspeisung des Monats); ohne PV ganz aus dem Netz
 *   Kosten      Heizung fester Teil + Preis × Menge, nach dem Tausch nur der feste Teil (Gas) oder nichts (Gas
 *               abgemeldet, Heizöl, Pellets); Strom fester Teil + Preis × (Netzbezug + zusätzlicher Bezug);
 *               Einspeisung als Erlös (negative Kosten) × Vergütung
 *   CO₂         Brennstoff × Faktor wie in der Verbrauchsansicht, Netzbezug × Strommix des Jahres, Einspeisung ohne
 *               Gutschrift
 * Fehlt ein Preis, den die Rechnung braucht, bleiben die Beträge null (mit Warnung); nichts wird still zu null.
 *
 * ── Jahre ───────────────────────────────────────────────────────────────
 * Anschaffung I = Wärmepumpe + PV + Speicher + Abmeldung − Zuschuss. Ersparnis im Jahr y = Ersparnis × (1 + p)^(y−1)
 * mit dem Regler p (Standard 0: Preise wie heute). Die Ersparnis zählt gegen das Haus mit allem, was nichts kostet, nicht
 * gegen heute (K1, paybackReference). Bezahlt gemacht im ersten Jahr, in dem die Summe I erreicht. Stufe 3:
 * Kapitalwert mit Zins i (Standard 3 %), jedes Jahr ÷ (1 + i)^y, und das abgezinste Jahr (payback); mit Budget zwei
 * Vorschläge aus allen Posten mit Kosten (budget).
 *
 * ── Form für später ─────────────────────────────────────────────────────
 * `inputs` der Antwort ist die geprüfte Anfrage mit allen Voreinstellungen: Wieder gesendet, ergibt sie dieselbe
 * Antwort (`form: household`). So kann ein Vorschlag gespeichert und in die Werkstatt geladen werden.
 */
final class ScenarioHousehold
{
    public const FORM = 'household';
    /** Heizungen, die die Rechnung tauscht. */
    public const HEAT_UTILITIES = ['gas', 'heizoel', 'pellets'];
    public const TARGETS = ['heat_pump'];
    /**
     * Woher der Strom der Wärmepumpe oder Wallbox kommt: Haushalt (gerechnet), § 14a Modul 1 oder ein eigener Zählpunkt
     * (Modul 2). Die beiden letzten nimmt die Anfrage an; gerechnet werden sie erst mit der Rechnung aus B3 (W4), bis
     * dahin ist die Antwort ungültig mit `supply_pending`.
     */
    public const SUPPLIES = ['household', 'p14a_m1', 'p14a_m2'];
    public const YEARS = 20;
    public const YEARS_MAX = 30;
    /** Empfindlichkeit: Strom- und Brennstoffpreis ± %, Arbeitszahl ± (Vorklärung § 5, D4). */
    public const SENSITIVITY_PRICE_PCT = 20.0;
    public const SENSITIVITY_JAZ = 0.5;
    /** Herkunft einer Annahme. */
    public const ORIGINS = ['measured', 'entered', 'example', 'country', 'settings'];
    /** Was die Rechnung nicht enthält (steht in jeder Antwort). */
    public const NOT_INCLUDED = ['maintenance', 'chimney_sweep', 'financing', 'tax', 'pv_ageing'];
    /**
     * Stufe 2 — Ausrichtung der neuen PV laut Angebot. Nur zur Angabe: Der Jahresertrag des Angebots kennt sie schon,
     * die Monate verteilen sich nach der Einstrahlung des Normals (genannte Annahme).
     */
    public const ORIENTATIONS = ['south', 'south_east', 'south_west', 'east_west', 'east', 'west', 'north', 'other'];
    /**
     * E72 (EEG 2027) — hat die neue PV ein Smart Meter mit Steuerung (eingebaut und getestet)? `open` (Vorgabe): nicht
     * bekannt. Wirkt erst, wenn der Länderkern die Grenze der Einspeisung als verkündet meldet (Charges::newPvFeedInCap).
     */
    public const SMART_METER = ['yes', 'no', 'open'];
    /** Stufe 2 — Empfindlichkeit des Ertrags der neuen PV ± % (Vorklärung § 5, D4). */
    public const SENSITIVITY_YIELD_PCT = 10.0;
    /**
     * Stufe 3 (E65, S3-F1 A) — wann das E-Auto lädt, je Tag in Minuten des Tages [von, bis): abends und nachts 18 bis 6
     * Uhr (Vorgabe), tagsüber 9 bis 16 Uhr, gleichmäßig. Wirkt nur mit Viertelstunden der vorhandenen PV.
     */
    public const EV_CHARGING = ['night' => [[0, 360], [1080, 1440]], 'day' => [[540, 960]], 'even' => [[0, 1440]]];
    /** Stufe 3 (S3-F1 A) — Tagesgang der Temperatur: am wärmsten um 15 Uhr, am kältesten zwölf Stunden davor (Annahme). */
    public const WARMEST_HOUR = 15;
    /** Stufe 3 (E65, S3-F2) — Zins für den Kapitalwert, Vorgabe 3 %, Regler 0 bis 10 %. */
    public const INTEREST_PCT = 3.0;
    public const INTEREST_MAX = 10.0;
    /** Stufe 3 (E65, S3-F3) — Budget über alle Zähler: höchstens so viele Posten mit Kosten (2¹⁰ Kombinationen). */
    public const BUDGET_MAX_CANDIDATES = 10;

    public function __construct(
        private ScenarioService $scenarios,
        private ForecastService $forecast,
        private ConsumptionService $consumption,
        private MeterService $meters,
        private SettingsService $settings,
        private ?PvSummaryService $pvSummary = null,
        private ?IntervalService $intervals = null,
        /**
         * E72 — woher die Grenze der Einspeisung einer neuen PV kommt: fn(string $on): ?array in der Form von
         * Charges::newPvFeedInCap. null (Vorgabe) = der Länderkern des eingestellten Lands. Tests setzen hier „Schalter
         * an“ mit erfundenen Werten, ohne Werte in den Länderkern zu schreiben (die kommen erst nach der Verkündung).
         */
        private ?\Closure $feedInCapRule = null,
    ) {}

    // ══ Eingaben ═══════════════════════════════════════════════════════════

    /**
     * Anfrage prüfen und mit Voreinstellungen auffüllen. Ungültiges → 400 (errors.forecast.paramInvalid mit dem Pfad
     * des Felds und dem erlaubten Bereich). Das Ergebnis ist wieder eine gültige Anfrage (dieselbe Form).
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    public static function normalize(array $in): array
    {
        $bad = static function (string $field, mixed $value, string $range): never {
            $v = is_scalar($value) ? (string)$value : (is_array($value) ? '[…]' : '');
            throw new LocalizedException('errors.forecast.paramInvalid',
                ['param' => $field, 'value' => mb_substr($v, 0, 40), 'range' => $range], "household $field");
        };
        $num = static function (array $src, string $key, float $min, float $max, ?float $default, string $field) use ($bad): ?float {
            if (!array_key_exists($key, $src) || $src[$key] === null || $src[$key] === '') return $default;
            $v = $src[$key];
            if (is_bool($v) || !is_numeric($v)) $bad($field, $v, self::range($min, $max));
            $f = (float)$v;
            if (!is_finite($f) || $f < $min || $f > $max) $bad($field, $v, self::range($min, $max));
            return $f;
        };
        $obj = static function (array $src, string $key, string $field) use ($bad): ?array {
            if (!array_key_exists($key, $src) || $src[$key] === null) return null;
            if (!is_array($src[$key]) || ($src[$key] !== [] && array_is_list($src[$key]))) $bad($field, $src[$key], 'object');
            return $src[$key];
        };
        $id = static function (mixed $v, string $field) use ($bad): string {
            if (!is_string($v) || $v === '' || strlen($v) > 80) $bad($field, $v, 'id');
            return $v;
        };

        $heat = null;
        $h = $obj($in, 'heat', 'heat');
        if ($h !== null) {
            $u = $h['utility'] ?? null;
            if (!is_string($u) || !in_array($u, self::HEAT_UTILITIES, true)) $bad('heat.utility', $u, implode(', ', self::HEAT_UTILITIES));
            $mid = $id($h['meter_id'] ?? null, 'heat.meter_id');
            // Maßnahmen mit derselben Prüfung wie die Werkstatt je Zähler, der Pfad mit „heat.“ davor
            try {
                $measures = ScenarioService::normalize(['utility' => $u, 'meter_id' => $mid, 'measures' => $h['measures'] ?? []])['measures'];
            } catch (LocalizedException $e) {
                throw new LocalizedException($e->key, ['param' => 'heat.' . (string)($e->params['param'] ?? '')] + $e->params, $e->getMessage());
            }
            $replace = null;
            $rep = $obj($h, 'replace', 'heat.replace');
            if ($rep !== null) {
                $to = $rep['to'] ?? null;
                if (!is_string($to) || !in_array($to, self::TARGETS, true)) $bad('heat.replace.to', $to, implode(', ', self::TARGETS));
                $disc = $rep['gas_disconnect'] ?? false;
                if (!is_bool($disc)) $bad('heat.replace.gas_disconnect', $disc, 'true, false');
                if ($disc && $u !== 'gas') $bad('heat.replace.gas_disconnect', true, 'gas');
                $replace = [
                    'to'             => $to,
                    'jaz'            => $num($rep, 'jaz', 1, 8, null, 'heat.replace.jaz'),
                    'efficiency_old' => $num($rep, 'efficiency_old', 0.5, 1.0, null, 'heat.replace.efficiency_old'),
                    'invest_eur'     => $num($rep, 'invest_eur', 0, 10000000, null, 'heat.replace.invest_eur'),
                    'subsidy_eur'    => $num($rep, 'subsidy_eur', 0, 10000000, null, 'heat.replace.subsidy_eur'),
                    'gas_disconnect' => $disc,
                    'disconnect_eur' => $num($rep, 'disconnect_eur', 0, 100000, null, 'heat.replace.disconnect_eur'),
                ];
            }
            $heat = ['utility' => $u, 'meter_id' => $mid, 'measures' => $measures, 'replace' => $replace];
        }

        $p = $obj($in, 'power', 'power') ?? [];
        $pmid = array_key_exists('meter_id', $p) && $p['meter_id'] !== null ? $id($p['meter_id'], 'power.meter_id') : null;
        $supply = $p['supply'] ?? 'household';
        if (!is_string($supply) || !in_array($supply, self::SUPPLIES, true)) $bad('power.supply', $supply, implode(', ', self::SUPPLIES));
        $charging = $p['ev_charging'] ?? 'night';
        if (!is_string($charging) || !isset(self::EV_CHARGING[$charging])) $bad('power.ev_charging', $charging, implode(', ', array_keys(self::EV_CHARGING)));
        $power = [
            'meter_id'         => $pmid,
            'working_price_ct' => $num($p, 'working_price_ct', 0, 200, null, 'power.working_price_ct'),
            'ev_km'            => $num($p, 'ev_km', 0, 100000, 0.0, 'power.ev_km'),
            'ev_kwh_per_100km' => $num($p, 'ev_kwh_per_100km', 5, 60, null, 'power.ev_kwh_per_100km'),
            'ev_charging'      => $charging,   // Stufe 3 (S3-F1)
            'supply'           => $supply,
        ];
        if ($power['ev_km'] > 0 && $power['ev_kwh_per_100km'] === null) $bad('power.ev_kwh_per_100km', '', self::range(5, 60));

        $v = $obj($in, 'pv', 'pv') ?? [];
        $pv = [
            'size_pct'     => $num($v, 'size_pct', 0, 300, 0.0, 'pv.size_pct'),
            'self_use_pct' => $num($v, 'self_use_pct', -50, 50, 0.0, 'pv.self_use_pct'),
            'feed_in_ct'   => $num($v, 'feed_in_ct', 0, 100, null, 'pv.feed_in_ct'),
            'invest_eur'   => $num($v, 'invest_eur', 0, 10000000, null, 'pv.invest_eur'),
            'new'          => null,
        ];
        // Stufe 2 (H3, H4) — neue PV aus einem Angebot: Jahresertrag und Eigenverbrauch nur aus dem Angebot, ohne Vorgabe
        $nw = $obj($v, 'new', 'pv.new');
        if ($nw !== null) {
            $yield = $num($nw, 'yield_kwh', 1, 1000000, null, 'pv.new.yield_kwh');
            if ($yield === null) $bad('pv.new.yield_kwh', '', self::range(1, 1000000));
            $lo = $num($nw, 'self_use_pct_low', 0, 100, null, 'pv.new.self_use_pct_low');
            $hi = $num($nw, 'self_use_pct_high', 0, 100, null, 'pv.new.self_use_pct_high');
            if (($lo === null) !== ($hi === null)) $bad($lo === null ? 'pv.new.self_use_pct_low' : 'pv.new.self_use_pct_high', '', self::range(0, 100));
            if ($lo !== null && $lo > $hi) $bad('pv.new.self_use_pct_low', $lo, self::range(0, (float)$hi));
            $orient = $nw['orientation'] ?? null;
            if ($orient !== null && (!is_string($orient) || !in_array($orient, self::ORIENTATIONS, true))) {
                $bad('pv.new.orientation', $orient, implode(', ', self::ORIENTATIONS));
            }
            // E72 — Smart Meter ja, nein, offen (Vorgabe offen; ohne Angabe ist nichts eingegeben)
            $meter = $nw['smart_meter'] ?? 'open';
            if (!is_string($meter) || !in_array($meter, self::SMART_METER, true)) $bad('pv.new.smart_meter', $meter, implode(', ', self::SMART_METER));
            $pv['new'] = [
                'yield_kwh'         => $yield,
                'kwp'               => $num($nw, 'kwp', 0.1, 1000, null, 'pv.new.kwp'),
                'orientation'       => $orient,
                'self_use_pct_low'  => $lo,
                'self_use_pct_high' => $hi,
                'feed_in_ct'        => $num($nw, 'feed_in_ct', 0, 100, null, 'pv.new.feed_in_ct'),
                'invest_eur'        => $num($nw, 'invest_eur', 0, 10000000, null, 'pv.new.invest_eur'),
                'smart_meter'       => $meter,
            ];
        }
        $b = $obj($in, 'battery', 'battery') ?? [];
        $battery = ['kwh' => $num($b, 'kwh', 0, 100, 0.0, 'battery.kwh'), 'invest_eur' => $num($b, 'invest_eur', 0, 10000000, null, 'battery.invest_eur')];
        $pr = $obj($in, 'prices', 'prices') ?? [];
        $prices = ['change_pct_year' => $num($pr, 'change_pct_year', -10, 20, 0.0, 'prices.change_pct_year'),
                   // Stufe 3 (S3-F2) — Zins für den Kapitalwert
                   'interest_pct'    => $num($pr, 'interest_pct', 0, self::INTEREST_MAX, self::INTEREST_PCT, 'prices.interest_pct')];
        $years = $num($in, 'years', 1, self::YEARS_MAX, (float)self::YEARS, 'years');
        if ($years != floor((float)$years)) $bad('years', $years, self::range(1, self::YEARS_MAX));
        return ['heat' => $heat, 'power' => $power, 'pv' => $pv, 'battery' => $battery, 'prices' => $prices, 'years' => (int)$years,
                // Stufe 3 (S3-F3) — Budget über alle Zähler (null: kein Vorschlag)
                'budget_eur' => $num($in, 'budget_eur', 0, 10000000, null, 'budget_eur')];
    }

    private static function range(float $min, float $max): string
    {
        $f = static fn(float $v): string => str_replace('-', '−', $v == (int)$v ? (string)(int)$v : (string)$v);
        return $f($min) . '…' . $f($max);
    }

    // ══ Rechnung ═══════════════════════════════════════════════════════════

    /**
     * @param array<string,mixed> $in Rohdaten der Anfrage (werden geprüft)
     * @return array<string,mixed>
     */
    public function compute(array $in, ?string $today = null): array
    {
        $s = self::normalize($in);
        $day = $today ?? date('Y-m-d');
        return $this->consumption->atDate($today, fn() => $this->computeOn($s, $day));
    }

    /** @return array<string,mixed> */
    private function computeOn(array $s, string $today): array
    {
        $head = ['form' => self::FORM, 'basis' => 'normal_year', 'as_of' => $today, 'inputs' => $s];
        if ($s['power']['supply'] !== 'household') {
            // vorbereitet für W4 (§ 14a in der Werkstatt): angenommen, aber noch nicht gerechnet
            return $head + ['valid' => false, 'reason_code' => 'supply_pending'];
        }
        $warnings = [];

        // ── Heizung ─────────────────────────────────────────────────────
        $heat = null;
        if ($s['heat'] !== null) {
            $hm = $this->meters->target($s['heat']['utility'], $s['heat']['meter_id']);
            if ($hm === null) throw new NotFoundException('meter not found');   // der Controller meldet es übersetzt
            $heat = $this->heatData($s['heat']['utility'], $hm, $s['heat']['replace'] !== null, $warnings);
            if ($heat === null) return $head + ['valid' => false, 'reason_code' => 'too_few_months', 'carrier' => $s['heat']['utility']];
            if (!$heat['has_heat'] && array_filter($s['heat']['measures'], fn($m) => $m['active'] && $m['heat_pct'] > 0) !== []) {
                $warnings[] = ['code' => 'no_heat_model'];
            }
        }

        // ── Strom am Hausanschluss ──────────────────────────────────────
        $pm = $this->powerMeter($s['power']['meter_id'], $warnings);
        $power = $this->powerData($pm, $s['power']['working_price_ct'], $today, $warnings);

        // Tage je Kalendermonat: aus den Prognosemonaten, sonst aus dem kommenden Jahr
        $days = [];
        for ($m = 1; $m <= 12; $m++) {
            $days[$m] = (int)($power['m'][$m]['days'] ?? $heat['m'][$m]['days'] ?? (int)date('t', mktime(12, 0, 0, $m, 1, (int)substr($today, 0, 4) + 1)));
        }

        // ── PV ──────────────────────────────────────────────────────────
        $hddBase = $heat !== null ? $heat['hdd_base'] : (float)$this->settings->get('hdd_base_temp', 15.0);
        $pv = $this->pvData($today, $heat, $hddBase, $warnings);
        $new = $s['pv']['new'];
        // ein Speicher wirkt auch mit einer neuen PV allein
        $pvLevers = $s['pv']['size_pct'] != 0.0 || $s['pv']['self_use_pct'] != 0.0 || ($s['battery']['kwh'] > 0 && $new === null);
        if ($pv === null && $pvLevers) $warnings[] = ['code' => 'pv_levers_without_pv'];

        // Stufe 2 — neue PV: die Monate nach der Einstrahlung des Normals; ohne sie keine Rechnung (nichts erfunden)
        $shape = null;
        $cap = null;
        if ($new !== null) {
            $shape = self::radiationShape(fn(int $m): ?float => $this->consumption->climate()->radPerDay($m), $days);
            if ($shape === null) return $head + ['valid' => false, 'reason_code' => 'pv_new_no_radiation'];
            if ($new['self_use_pct_low'] === null) $warnings[] = ['code' => 'pv_new_self_use_bounds'];
            // Stufe 3 (offener Punkt) — ohne Prognose des Hausanschlusses ist der Bedarf nur die neue Last: Die neue PV
            // deckt dann rechnerisch weniger, als sie im Haus wohl deckte (vorsichtig, und so gesagt)
            if (!$power['known']) $warnings[] = ['code' => 'pv_new_demand_unknown'];
            // § 51 EEG (Länderkern): bei negativen Börsenpreisen keine Vergütung, das rechnet die Werkstatt nicht
            if (Registry::current($this->settings)->negativePriceRule($today)) $warnings[] = ['code' => 'pv_new_negative_prices', 'source' => 'de.eeg.51'];
            // E72 — EEG 2027 (Länderkern): bis zur Verkündung nur der Hinweis, was sich ändern wird; danach die Grenze
            // der Einspeisung ohne Smart Meter (withNewPv). v3.15.0 (eeg2, L-EEG2-1 F2 A) — gefragt am Tag der Inbetriebnahme
            // der neuen PV (erster Tag des Folgemonats, newPvCommissioning): § 100 Abs. 1, vorher gilt das alte Recht
            $on = self::newPvCommissioning($today);
            $rule = $this->feedInCapRule !== null ? ($this->feedInCapRule)($on)
                : Registry::current($this->settings)->charges()->newPvFeedInCap($on);
            if (($rule['status'] ?? null) === 'pending') {
                $warnings[] = ['code' => 'eeg2027_pending', 'source' => (string)$rule['source'], 'changes' => $rule['changes'] ?? []];
            } elseif (($rule['status'] ?? null) === 'in_force') {
                $cap = ['share' => (float)$rule['share'], 'always_from_kw' => (float)$rule['always_from_kw'],
                        'always_below_kw' => $rule['always_below_kw'] ?? null, 'source' => (string)$rule['source']];
            }
            // v3.15.0 (eeg2, L-EEG2-1 F1 A, F5 A) — Vorbelegung der Vergütung gibt es hier nicht (laut Angebot); der Vorbehalt
            // des § 104 betrifft sie trotzdem: der Hinweis, solange die Genehmigung der EU-Kommission fehlt
            $aid = self::stateAidWarning(Registry::current($this->settings)->charges()->newPvFeedIn($on, $new['kwp']));
            if ($aid !== null) $warnings[] = $aid;
        }

        $d = ['days' => $days, 'heat' => $heat, 'power' => $power, 'pv' => $pv, 'pv_new_shape' => $shape, 'pv_new_cap' => $cap,
              'cache' => new \ArrayObject()];
        $v = self::variant($s);
        $run = self::run($d, $v);
        if ($run['missing'] !== []) foreach ($run['missing'] as $code) $warnings[] = ['code' => $code];

        // ── Anschaffung und Jahre ───────────────────────────────────────
        $invest = self::invest($s);
        if ($invest['subsidy_above'] ?? false) $warnings[] = ['code' => 'subsidy_above_invest'];
        unset($invest['subsidy_above']);
        $p = (float)$s['prices']['change_pct_year'];
        $interest = (float)$s['prices']['interest_pct'];
        // K1 — die Anschaffung zählt gegen das Haus mit allem, was nichts kostet, nicht gegen heute
        $refV = self::paybackReference($s, $pv !== null, $invest['total_eur']);
        $against = self::against($run['delta'], $refV !== null ? self::run($d, $refV)['delta'] : null);
        $payback = self::payback($invest['total_eur'], $against['mid'], $against['low'], $against['high'], $p, $s['years'], $interest);

        // ── Empfindlichkeit: dieselben Daten, der Kern noch einmal ──────
        $winter = $heat !== null && $heat['has_heat'] ? $this->scenarios->winterPresets($hddBase) : null;
        $sensitivity = self::sensitivity($d, $v, $invest['total_eur'], $p, $s['years'], $winter, $refV);
        // Stufe 3 (S3-F3) — Vorschläge unter dem Budget (null ohne Budget)
        $budget = $s['budget_eur'] !== null ? self::budget($d, $s) : null;

        $notIncluded = self::NOT_INCLUDED;
        if ($s['power']['ev_km'] > 0) $notIncluded[] = 'car_fuel';
        if ($new !== null) $notIncluded[] = 'negative_price_hours';
        return $head + [
            'valid'         => true,
            'carriers'      => self::carriers($s, $heat, $pm, $pv),
            'pv'            => $pv === null ? null : ['source' => $pv['source'], 'year' => $pv['year'], 'normal_sun' => $pv['normal']],
            // Stufe 2 — neue PV aus dem Angebot (null ohne): Angaben und die Verteilung auf die Monate
            'pv_new'        => $new === null ? null : ['yield_kwh' => $new['yield_kwh'], 'kwp' => $new['kwp'], 'orientation' => $new['orientation'],
                                                       'months_from' => 'radiation_normal',
                                                       'month_share' => array_values(array_map(fn($x) => round($x, 4), $shape)),
                                                       // E72 — Grenze der Einspeisung, null bis zur Verkündung
                                                       'feed_in_cap' => self::capOut($cap, $new, $run)],
            'months'        => self::monthsOut($run, $d),
            'totals'        => self::totalsOut($run),
            'load'          => self::loadOut($run),
            'invest'        => $invest,
            'payback'       => $payback,
            'sensitivity'   => $sensitivity,
            'budget'        => $budget,
            'assumptions'   => $this->assumptions($s, $heat, $power, $pv, $today, $cap),
            'not_included'  => $notIncluded,
            'warnings'      => $warnings,
        ];
    }

    /**
     * E72 — die Grenze der Einspeisung in der Antwort: null, solange der Länderkern keine verkündete Grenze meldet; sonst
     * ob sie gilt (capApplies), Anteil, Leistung, ab der sie immer gilt, Quelle und die im schlimmsten Fall abgeschnittene
     * Einspeisung im Jahr (ungünstige Grenze; die günstige schneidet nichts ab).
     *
     * @param array{share:float, always_from_kw:float, source:string}|null $cap
     * @return array<string,mixed>|null
     */
    private static function capOut(?array $cap, array $new, array $run): ?array
    {
        if ($cap === null) return null;
        return ['applies' => self::capApplies((string)$new['smart_meter'], $new['kwp'], $cap), 'share' => $cap['share'],
                'always_from_kw' => $cap['always_from_kw'], 'always_below_kw' => $cap['always_below_kw'] ?? null, 'source' => $cap['source'],
                'curtailed_kwh_max' => self::r(array_sum(array_column($run['months'], 'pv_new_cut')), 1)];
    }

    // ══ Reiner Kern (testbar ohne Daten) ═══════════════════════════════════

    /**
     * Stellschrauben einer Rechnung aus der geprüften Anfrage. Die Empfindlichkeit ändert nur `power_f`, `fuel_f`,
     * `jaz_delta` und `winter_pct`.
     *
     * @return array<string,mixed>
     */
    public static function variant(array $s): array
    {
        $rep = $s['heat']['replace'] ?? null;
        return [
            'measures'    => array_values(array_filter($s['heat']['measures'] ?? [], fn($m) => $m['active'])),
            'replace'     => $rep === null ? null : [
                'jaz'            => $rep['jaz'] ?? ScenarioDelivery::ASSUMED['jaz'],
                'efficiency_old' => $rep['efficiency_old'] ?? ScenarioDelivery::ASSUMED['efficiency_old'],
                'disconnect'     => (bool)$rep['gas_disconnect'],
            ],
            'ev_kwh_year' => (float)$s['power']['ev_km'] * (float)($s['power']['ev_kwh_per_100km'] ?? 0.0) / 100.0,
            'ev_charging' => (string)($s['power']['ev_charging'] ?? 'night'),   // Stufe 3 (S3-F1)
            'pv'          => ScenarioPv::levers(['pv_size_pct' => $s['pv']['size_pct'], 'self_use_pct' => $s['pv']['self_use_pct'],
                                                 'battery_kwh' => $s['battery']['kwh'], 'feed_in_ct' => $s['pv']['feed_in_ct']]),
            // Stufe 2 — neue PV: Eigenverbrauch als Spanne laut Angebot, ohne Angabe die Grenzen 0 bis „alles, was der
            // Bedarf des Monats aufnimmt“
            'pv_new'      => ($n = $s['pv']['new'] ?? null) === null ? null : [
                'yield'   => (float)$n['yield_kwh'],
                'e_low'   => $n['self_use_pct_low'] !== null ? (float)$n['self_use_pct_low'] / 100.0 : 0.0,
                'e_high'  => $n['self_use_pct_high'] !== null ? (float)$n['self_use_pct_high'] / 100.0 : 1.0,
                'feed_ct' => $n['feed_in_ct'],
                'battery' => (float)$s['battery']['kwh'],
                // E72 — für die Grenze der Einspeisung (wirkt erst, wenn der Länderkern sie als verkündet meldet)
                'smart_meter' => (string)($n['smart_meter'] ?? 'open'),
                'kwp'     => $n['kwp'] ?? null,
            ],
            'power_f'     => 1.0,
            'fuel_f'      => 1.0,
            'jaz_delta'   => 0.0,
            'winter_pct'  => 0.0,
            'pv_new_f'    => 1.0,
        ];
    }

    /**
     * Eine Rechnung über das Normaljahr. `$d`: je Kalendermonat 1 bis 12 die Tage (`days`), die Heizung (`heat`, null
     * ohne), der Strom am Hausanschluss (`power`) und die PV (`pv`, null ohne). `$v`: die Stellschrauben (variant()).
     * Liefert je Monat Ausgangsfall und Szenario je Energieträger (kWh, €, CO₂), die neue Last, und die Differenz im
     * Jahr (Szenario − heute) als Mitte, untere und obere Grenze; `missing` nennt fehlende Preise (dann sind die
     * Beträge null).
     *
     * @param array<string,mixed> $d
     * @param array<string,mixed> $v
     * @return array<string,mixed>
     */
    public static function run(array $d, array $v): array
    {
        $heat = $d['heat'];
        $power = $d['power'];
        $pv = $d['pv'];
        $days = $d['days'];
        $missing = [];

        // ── Heizung: Brennstoff vorher und nachher, Strom der Wärmepumpe ──
        $fuelBase = $fuelScen = $hp = $heatKwh = array_fill(1, 12, 0.0);
        $jazMonths = null;
        if ($heat !== null) {
            $ms = array_values($heat['m']);
            $q = array_map(fn($m) => (float)$m['qty'], $ms);
            $w = (float)$v['winter_pct'];
            $base = $w != 0.0 ? ScenarioService::quantities($ms, $q, ['winter_pct' => $w]) : $q;
            $scen = ScenarioService::quantities($ms, $q, ['winter_pct' => $w, 'measures' => $v['measures']]);
            $rep = $v['replace'];
            if ($rep !== null) {
                $jaz = max(1.0, (float)$rep['jaz'] + (float)$v['jaz_delta']);
                $r = ScenarioDelivery::replacement($scen, ['to' => 'heat_pump', 'efficiency_old' => $rep['efficiency_old'], 'jaz' => $jaz,
                    'power_ct' => 0.0], 0.0, $heat['shape']);
                $jazMonths = $r['jaz_months'] !== null ? array_combine(range(1, 12), $r['jaz_months']) : array_fill(1, 12, $jaz);
            }
            foreach (range(1, 12) as $i => $m) {
                $fuelBase[$m] = (float)$base[$i];
                $fuelScen[$m] = $rep !== null ? 0.0 : (float)$scen[$i];
                if ($rep !== null) { $hp[$m] = (float)$r['energy'][$i]; $heatKwh[$m] = (float)$r['heat'][$i]; }
            }
        }
        $ev = [];
        foreach ($days as $m => $n) $ev[$m] = (float)$v['ev_kwh_year'] * $n / 365.0;
        $load = [];
        foreach ($days as $m => $_) $load[$m] = $hp[$m] + $ev[$m];

        // ── PV: zusätzlicher Netzbezug und Einspeisung, als Mitte und Grenzen ──
        $edges = self::pvEdges($pv, $v['pv'], $load, $hp, $ev, $days, (string)($v['ev_charging'] ?? 'night'),
            ($d['cache'] ?? null) instanceof \ArrayObject ? $d['cache'] : null);
        // Stufe 2 — neue PV aus dem Angebot darauf: deckt den Bedarf nach allem anderen
        if (($v['pv_new'] ?? null) !== null) $edges = self::withNewPv($edges, $d, $v, $load);

        // ── Kosten je Energieträger ─────────────────────────────────────
        // Eine Regel für Grenzen: `low` ist die günstigere Differenz (die PV deckt am meisten, `pv_max`), `high` die
        // ungünstigere (die PV deckt nichts von der neuen Last, `pv_min`); mit Viertelstunden oder ohne PV sind alle gleich.
        $out = [];
        foreach (['mid' => 'mid', 'low' => 'pv_max', 'high' => 'pv_min'] as $k => $edge) {
            $out[$k] = self::costsFor($d, $v, $fuelBase, $fuelScen, $edges[$edge], $missing);
        }
        $months = [];
        foreach (range(1, 12) as $m) {
            $months[$m] = [
                'mid' => $out['mid']['m'][$m], 'low' => $out['low']['m'][$m], 'high' => $out['high']['m'][$m],
                'hp' => $hp[$m], 'ev' => $ev[$m], 'load' => $load[$m], 'heat' => $heatKwh[$m], 'jaz' => $jazMonths[$m] ?? null,
                'from_pv' => $edges['mid']['from_pv'][$m], 'from_pv_low' => $edges['pv_max']['from_pv'][$m], 'from_pv_high' => $edges['pv_min']['from_pv'][$m],
                // Stufe 2 — neue PV: Erzeugung und selbst genutzt (Mitte, günstige und ungünstige Variante)
                'pv_new' => (float)($edges['mid']['gen_new'][$m] ?? 0.0), 'pv_new_su' => (float)($edges['mid']['su_new'][$m] ?? 0.0),
                'pv_new_su_low' => (float)($edges['pv_max']['su_new'][$m] ?? 0.0), 'pv_new_su_high' => (float)($edges['pv_min']['su_new'][$m] ?? 0.0),
                // E72 — von der Grenze abgeschnittene Einspeisung der neuen PV im schlimmsten Fall (0 ohne Grenze)
                'pv_new_cut' => (float)($edges['pv_min']['cut_new'][$m] ?? 0.0),
            ];
        }
        $delta = [];
        $co2 = [];
        foreach (['mid', 'low', 'high'] as $k) { $delta[$k] = $out[$k]['delta_eur']; $co2[$k] = $out[$k]['delta_co2']; }
        // Sicherung der Regel (ein Speicher kann oben nur sparen): die kleinere Zahl unten
        if ($delta['low'] !== null && $delta['high'] !== null && $delta['low'] > $delta['high']) [$delta['low'], $delta['high']] = [$delta['high'], $delta['low']];
        if ($co2['low'] !== null && $co2['high'] !== null && $co2['low'] > $co2['high']) [$co2['low'], $co2['high']] = [$co2['high'], $co2['low']];
        return ['months' => $months, 'totals' => $out['mid']['totals'], 'delta' => $delta, 'co2' => $co2,
                'range' => $edges['range'], 'missing' => array_values(array_unique($missing)),
                'carrier_keys' => $out['mid']['keys']];
    }

    /**
     * Netzbezug und Einspeisung im Szenario gegen heute, je Monat: Mitte, `pv_min` (die PV deckt nichts von der neuen
     * Last, ein Speicher bleibt leer) und `pv_max` (sie deckt höchstens die Einspeisung des Monats). Mit Viertelstunden
     * oder ohne PV sind alle drei gleich. Dazu, wie viel der neuen Last die PV deckt (`from_pv` = Last − zusätzlicher
     * Netzbezug durch die Last).
     *
     * @return array<string,mixed>
     */
    private static function pvEdges(?array $pv, array $lv, array $load, array $hp, array $ev, array $days, string $charging = 'night',
        ?\ArrayObject $cache = null): array
    {
        $zero = array_fill(1, 12, 0.0);
        if ($pv === null) {
            $e = ['imp' => $load, 'feed' => $zero, 'from_pv' => $zero, 'feed_base' => $zero];
            return ['mid' => $e, 'pv_min' => $e, 'pv_max' => $e, 'range' => false];
        }
        $base = $pv['months'];
        if ($pv['source'] === 'intervals') {
            $x = $pv['series'];
            // Stufe 3 (S3-F3) — dieselbe Simulation nur einmal je Rechnung (das Budget rechnet viele Kombinationen)
            $sim = static function (?callable $slots, string $key) use ($x, $lv, $cache): array {
                if ($cache === null) return ScenarioPv::simulateSlots($x, $lv, $slots !== null ? $slots() : null);
                $k = md5(serialize($lv) . $key);
                if (!isset($cache[$k])) $cache[$k] = ScenarioPv::simulateSlots($x, $lv, $slots !== null ? $slots() : null);
                return $cache[$k];
            };
            $evW = $pv['ev_w'][$charging] ?? $pv['ev_w']['even'];
            // die Last je Platz erst, wenn die Simulation gerechnet wird (nicht für eine gemerkte)
            $slots = array_sum($load) > 0 ? static function () use ($x, $hp, $ev, $pv, $evW): array {
                $out = [];
                foreach ($x['month'] as $t => $mo) $out[$t] = $hp[$mo] * $pv['hp_w'][$t] + $ev[$mo] * $evW[$t];
                return $out;
            } : null;
            $with = $sim($slots, $slots === null ? '' : serialize([$hp, $ev, $charging]));
            $without = $slots === null ? $with : $sim(null, '');
            $e = ['imp' => [], 'feed' => [], 'from_pv' => [], 'feed_base' => []];
            foreach (range(1, 12) as $m) {
                $b = $base[$m]['base'];
                $e['imp'][$m] = $with[$m - 1]['import'] - $b['import'];
                $e['feed'][$m] = $with[$m - 1]['feed'] - $b['feed'];
                $e['from_pv'][$m] = $load[$m] - ($with[$m - 1]['import'] - $without[$m - 1]['import']);
                $e['feed_base'][$m] = $b['feed'];
            }
            return ['mid' => $e, 'pv_min' => $e, 'pv_max' => $e, 'range' => false];
        }
        // ohne Viertelstunden: die Spanne aus monthEdge, Ausgangsfall ist dasselbe Modell ohne Stellschrauben
        $none = ['k' => 1.0, 'shift' => 0.0, 'battery' => 0.0, 'feed_ct' => null] + $lv;
        $low = $high = ['imp' => [], 'feed' => [], 'from_pv' => [], 'feed_base' => []];
        foreach (range(1, 12) as $m) {
            $b = $base[$m]['base'];
            $n = (int)$base[$m]['days'];
            $ref = ScenarioPv::monthEdge($b, $n, $none, false);
            foreach ([false, true] as $hi) {
                $with = ScenarioPv::monthEdge($b, $n, $lv, $hi, $load[$m]);
                $without = ScenarioPv::monthEdge($b, $n, $lv, $hi);
                $row = ['imp' => $with['import'] - $ref['import'], 'feed' => $with['feed'] - $ref['feed'],
                        'from_pv' => $load[$m] - ($with['import'] - $without['import'])];
                foreach ($row as $k => $val) { if ($hi) $high[$k][$m] = $val; else $low[$k][$m] = $val; }
            }
            $low['feed_base'][$m] = $high['feed_base'][$m] = $ref['feed'];
        }
        $mid = ['imp' => [], 'feed' => [], 'from_pv' => [], 'feed_base' => $low['feed_base']];
        foreach (['imp', 'feed', 'from_pv'] as $k) foreach (range(1, 12) as $m) $mid[$k][$m] = ($low[$k][$m] + $high[$k][$m]) / 2;
        return ['mid' => $mid, 'pv_min' => $low, 'pv_max' => $high, 'range' => true];
    }

    /**
     * Stufe 2 — Anteil jedes Kalendermonats am Jahresertrag einer neuen PV: Einstrahlung des Normals je Tag × Tage des
     * Monats, geteilt durch die Summe. Null, wenn dem Normal ein Monat fehlt.
     *
     * @param callable(int):?float $radPerDay ClimateNormalService::radPerDay
     * @param array<int,int> $days Tage je Kalendermonat
     * @return array<int,float>|null
     */
    public static function radiationShape(callable $radPerDay, array $days): ?array
    {
        $raw = [];
        foreach (range(1, 12) as $m) {
            $r = $radPerDay($m);
            if ($r === null || $r < 0) return null;
            $raw[$m] = (float)$r * (int)($days[$m] ?? 30);
        }
        $sum = array_sum($raw);
        return $sum > 0 ? array_map(fn($x) => $x / $sum, $raw) : null;
    }

    /**
     * Stufe 2 (H3, H4) — eine neue PV aus dem Angebot, je Monat auf dem Bedarf nach allem anderen (Netzbezug heute plus
     * zusätzlicher Bezug der Variante):
     *
     *   Erzeugung G = Jahresertrag laut Angebot × Anteil des Monats an der Einstrahlung des Normals
     *   selbst genutzt SU = min(e × G, Bedarf), e die Spanne laut Angebot (`pv_min` die untere, `pv_max` die obere),
     *                  ohne Angabe 0 und 1 (alles, was der Bedarf aufnimmt)
     *   Speicher (nur ohne vorhandene PV, sonst rechnet ihn deren Modell): oben lädt er einmal am Tag aus dem Rest,
     *                  höchstens Kapazität × Tage, entlädt η × Ladung in den Bedarf; unten bleibt er leer
     *   Netzbezug −(SU + η × Ladung), Einspeisung G − SU − Ladung (eigener Preis laut Angebot)
     *
     * Wie viel davon die neue Last deckt, zählt nach ihrem Anteil am Bedarf (genannte Annahme). Die Mitte ist der
     * Mittelwert der beiden Grenzen.
     *
     * E72 (EEG 2027) — meldet der Länderkern die Grenze der Einspeisung als verkündet (`$d['pv_new_cap']`) und gilt sie
     * für diese Anlage (capApplies ≠ none), speist die ungünstige Grenze höchstens cappedFeed() ein; die günstige bleibt
     * ohne Verlust (Frage F1 A). Ohne verkündete Grenze ändert sich nichts.
     *
     * @return array<string,mixed>
     */
    private static function withNewPv(array $edges, array $d, array $v, array $load): array
    {
        $nv = $v['pv_new'];
        $shape = $d['pv_new_shape'];
        $power = $d['power'];
        $battery = $d['pv'] === null ? (float)$nv['battery'] : 0.0;
        $eta = ScenarioPv::BATTERY_EFFICIENCY;
        $cap = $d['pv_new_cap'] ?? null;
        $capped = $cap !== null && self::capApplies((string)($nv['smart_meter'] ?? 'open'), $nv['kwp'] ?? null, $cap) !== 'none';
        foreach (['pv_min' => $nv['e_low'], 'pv_max' => $nv['e_high']] as $k => $e) {
            $x = $edges[$k];
            foreach (range(1, 12) as $m) {
                $g = (float)$nv['yield'] * (float)$v['pv_new_f'] * (float)$shape[$m];
                $imp = (float)$x['imp'][$m];
                $demand = max(0.0, ($power['known'] ? (float)$power['m'][$m]['qty'] : 0.0) + $imp);
                $su = max(0.0, min((float)$e * $g, $demand, $g));
                $charge = $k === 'pv_max' && $battery > 0
                    ? max(0.0, min($battery * (int)$d['days'][$m], $g - $su, ($demand - $su) / $eta)) : 0.0;
                $cover = $su + $eta * $charge;
                $x['imp'][$m] = $imp - $cover;
                $x['feed_new'][$m] = $g - $su - $charge;
                $x['cut_new'][$m] = 0.0;
                if ($capped && $k === 'pv_min') {
                    $fed = self::cappedFeed($x['feed_new'][$m], (float)$cap['share']);
                    $x['cut_new'][$m] = $x['feed_new'][$m] - $fed;
                    $x['feed_new'][$m] = $fed;
                }
                $x['gen_new'][$m] = $g;
                $x['su_new'][$m] = $su;
                $x['from_pv'][$m] = (float)$x['from_pv'][$m] + ($demand > 0 ? $cover * min(1.0, (float)$load[$m] / $demand) : 0.0);
            }
            $edges[$k] = $x;
        }
        $mid = $edges['mid'];
        foreach (['imp', 'feed', 'from_pv', 'feed_new', 'gen_new', 'su_new'] as $f) {
            foreach (range(1, 12) as $m) $mid[$f][$m] = ((float)$edges['pv_min'][$f][$m] + (float)$edges['pv_max'][$f][$m]) / 2;
        }
        $edges['mid'] = $mid;
        $edges['range'] = true;
        return $edges;
    }

    /**
     * E72 — gilt die verkündete Grenze der Einspeisung für diese neue PV?
     *   always  ohne Smart Meter (`no`) oder ab der Leistung, ab der sie immer gilt (`always_from_kw`)
     *   none    mit Smart Meter (`yes`) und bekannter Leistung darunter
     *   range   sonst: `open`, oder `yes` ohne kWp (dann ist offen, ob die Leistung die Grenze erreicht; Frage F2 A)
     *
     * @param array{share:float, always_from_kw:float} $cap
     */
    public static function capApplies(string $smartMeter, ?float $kwp, array $cap): string
    {
        // v3.15.0 (eeg2) — die Regel steht im Länderkern (Charges::feedInCapApplies, mit der oberen Grenze und Steckersolar)
        return Registry::base()->charges()->feedInCapApplies($cap, $smartMeter, $kwp);
    }

    /**
     * v3.15.0 (eeg2, L-EEG2-1 F2 A) — Tag, an dem die Werkstatt eine neue PV in Betrieb nimmt: der erste Tag des Monats nach
     * dem Tag der Rechnung (eine Annahme der App, am Wert genannt). An ihm fragen Grenze und Vergütung den Länderkern.
     */
    public static function newPvCommissioning(string $today): string
    {
        return (new \DateTimeImmutable(substr($today, 0, 7) . '-01'))->modify('+1 month')->format('Y-m-d');
    }

    /**
     * v3.15.0 (eeg2, L-EEG2-1 F1 A) — Hinweis `eeg2027_state_aid` aus der Vergütung des Länderkerns (Charges::newPvFeedIn):
     * nur, wenn sie verkündet ist und unter dem Vorbehalt der EU-Genehmigung steht (§ 104 EEG 2027); sonst null.
     *
     * @param array<string,mixed>|null $feedIn
     * @return array<string,mixed>|null
     */
    public static function stateAidWarning(?array $feedIn): ?array
    {
        if (($feedIn['status'] ?? null) !== 'in_force' || ($feedIn['state_aid'] ?? null) !== 'pending') return null;
        return ['code' => 'eeg2027_state_aid', 'source' => (string)$feedIn['state_aid_source'], 'commissioned_on' => (string)$feedIn['commissioned_on']];
    }

    /**
     * E72 (Frage F1 A) — Einspeisung einer Anlage unter der Grenze, im schlimmsten Fall. Die Grenze gilt für die Leistung
     * am Netzanschluss (höchstens Anteil × installierte Leistung); die Rechnung kennt nur Energie je Monat. Weil die
     * eingespeiste Leistung nie über der installierten liegt, kommt in jedem Augenblick mindestens der Anteil dessen durch,
     * was ohne Grenze eingespeist würde: eingespeist ≥ Anteil × Einspeisung (gleich, wenn jede kWh bei voller Leistung
     * käme). Das ist die ungünstige Grenze der Spanne; die günstige bleibt ohne Verlust. Kein erfundener Faktor.
     */
    public static function cappedFeed(float $feed, float $share): float
    {
        return max(0.0, $feed) * max(0.0, min(1.0, $share));
    }

    /**
     * Kosten, Mengen und CO₂ je Monat und Energieträger für eine Variante der PV (Mitte oder Grenze).
     *
     * @param array<int,float> $fuelBase
     * @param array<int,float> $fuelScen
     * @param array<string,array<int,float>> $e pvEdges() einer Variante
     * @param list<string> $missing fehlende Preise (Codes)
     * @return array<string,mixed>
     */
    private static function costsFor(array $d, array $v, array $fuelBase, array $fuelScen, array $e, array &$missing): array
    {
        $heat = $d['heat'];
        $power = $d['power'];
        $pv = $d['pv'];
        $hk = $heat['utility'] ?? null;
        $nv = $v['pv_new'] ?? null;
        $keys = array_values(array_filter([$hk, 'strom', $pv !== null || $nv !== null ? 'pv_einspeisung' : null]));
        $rep = $v['replace'];
        $m = [];
        $sum = fn() => ['eur' => array_fill_keys($keys, 0.0), 'kwh' => array_fill_keys($keys, 0.0), 'co2' => 0.0];
        $tb = $sum(); $ts = $sum();
        $dEur = array_fill_keys($keys, 0.0);
        $dCo2 = 0.0;
        $nullAdd = static fn(?float $acc, ?float $x): ?float => $acc === null || $x === null ? null : $acc + $x;
        foreach (range(1, 12) as $mo) {
            $b = ['eur' => [], 'kwh' => [], 'co2' => 0.0];
            $s = ['eur' => [], 'kwh' => [], 'co2' => 0.0];
            $de = [];
            // Heizung
            if ($heat !== null) {
                $h = $heat['m'][$mo];
                $unit = (float)$h['unit'] * (float)$v['fuel_f'];
                $priced = (float)$h['unit'] > 0 || $fuelBase[$mo] <= 0.0;
                if (!$priced) $missing[] = 'no_fuel_price';
                $fixed = (float)$h['fixed'];
                $cost = fn(float $q) => $fixed + $unit * max(0.0, $q - (float)$h['deduct']);
                $b['eur'][$hk] = $priced ? $cost($fuelBase[$mo]) : null;
                $s['eur'][$hk] = $priced ? ($rep !== null ? ($heat['delivery'] || $rep['disconnect'] ? 0.0 : $fixed) : $cost($fuelScen[$mo])) : null;
                $b['kwh'][$hk] = $fuelBase[$mo];
                $s['kwh'][$hk] = $fuelScen[$mo];
                $de[$hk] = $priced ? $s['eur'][$hk] - $b['eur'][$hk] : null;
                $f = $heat['co2'];
                $b['co2'] = $f !== null ? $fuelBase[$mo] * $f : null;
                $s['co2'] = $f !== null ? $fuelScen[$mo] * $f : null;
                $dc = $f !== null ? ($fuelScen[$mo] - $fuelBase[$mo]) * $f : null;
            } else {
                $dc = 0.0;
            }
            // Strom am Hausanschluss: heute aus der Prognose, dazu der zusätzliche Bezug
            $p = $power['m'][$mo];
            $imp = (float)$e['imp'][$mo];
            $unit = $p['unit'] !== null ? (float)$p['unit'] * (float)$v['power_f'] : null;
            if ($unit === null && (abs($imp) > 1e-9 || $power['known'])) $missing[] = 'no_power_price';
            $fp = (float)$d['power']['co2'][$mo];
            if ($power['known']) {
                $q0 = (float)$p['qty'];
                $q1 = max(0.0, $q0 + $imp);
                // v3.15.0 (K1-2, Lead F4) — dazu das Geld der Subzähler mit eigenem Vertrag (deductingSubmeters), in beiden Rechnungen
                $c = fn(float $q) => (float)$p['fixed'] + (float)($p['sub_eur'] ?? 0.0) + (float)$unit * max(0.0, $q - (float)$p['deduct']);
                $b['eur']['strom'] = $unit !== null ? $c($q0) : null;
                $s['eur']['strom'] = $unit !== null ? $c($q1) : null;
                $b['kwh']['strom'] = $q0;
                $s['kwh']['strom'] = $q1;
                $de['strom'] = $unit !== null ? $s['eur']['strom'] - $b['eur']['strom'] : null;
                $b['co2'] = $b['co2'] !== null ? $b['co2'] + $q0 * $fp : null;
                $s['co2'] = $s['co2'] !== null ? $s['co2'] + $q1 * $fp : null;
            } else {
                // heute unbekannt (zu wenig gemessen oder kein Zähler): nur die Änderung, Preis × zusätzlicher Bezug
                $b['eur']['strom'] = $s['eur']['strom'] = null;
                $b['kwh']['strom'] = $s['kwh']['strom'] = null;
                $de['strom'] = $unit !== null ? $unit * $imp : (abs($imp) > 1e-9 ? null : 0.0);
                $b['co2'] = $s['co2'] = null;
            }
            $dc = $dc !== null ? $dc + $imp * $fp : null;
            // Einspeisung als Erlös (negative Kosten); Stufe 2 — dazu die neue PV zur Vergütung laut Angebot
            if ($pv !== null || $nv !== null) {
                $f0 = $pv !== null ? (float)$e['feed_base'][$mo] : 0.0;
                $f1 = $pv !== null ? max(0.0, $f0 + (float)$e['feed'][$mo]) : 0.0;
                $ctBase = $pv !== null ? ($pv['feed_ct'][$mo] ?? $v['pv']['feed_ct']) : null;
                $ctScen = $pv !== null ? ($v['pv']['feed_ct'] ?? $pv['feed_ct'][$mo]) : null;
                if (($ctBase === null && $f0 > 1e-9) || ($ctScen === null && $f1 > 1e-9)) $missing[] = 'no_feed_price';
                $fn = max(0.0, (float)($e['feed_new'][$mo] ?? 0.0));
                $ctNew = $nv['feed_ct'] ?? null;
                if ($ctNew === null && $fn > 1e-9) $missing[] = 'no_feed_price_new';
                $old = $ctScen !== null ? -$f1 * $ctScen / 100.0 : ($f1 > 1e-9 ? null : 0.0);
                $new = $ctNew !== null ? -$fn * $ctNew / 100.0 : ($fn > 1e-9 ? null : 0.0);
                $b['eur']['pv_einspeisung'] = $ctBase !== null ? -$f0 * $ctBase / 100.0 : ($f0 > 1e-9 ? null : 0.0);
                $s['eur']['pv_einspeisung'] = $old !== null && $new !== null ? $old + $new : null;
                $b['kwh']['pv_einspeisung'] = $f0;
                $s['kwh']['pv_einspeisung'] = $f1 + $fn;
                $de['pv_einspeisung'] = $b['eur']['pv_einspeisung'] !== null && $s['eur']['pv_einspeisung'] !== null
                    ? $s['eur']['pv_einspeisung'] - $b['eur']['pv_einspeisung'] : null;
            }
            foreach ($keys as $k) {
                $tb['eur'][$k] = $nullAdd($tb['eur'][$k], $b['eur'][$k]);
                $ts['eur'][$k] = $nullAdd($ts['eur'][$k], $s['eur'][$k]);
                $tb['kwh'][$k] = $nullAdd($tb['kwh'][$k], $b['kwh'][$k]);
                $ts['kwh'][$k] = $nullAdd($ts['kwh'][$k], $s['kwh'][$k]);
                $dEur[$k] = $nullAdd($dEur[$k], $de[$k]);
            }
            $tb['co2'] = $nullAdd($tb['co2'], $b['co2']);
            $ts['co2'] = $nullAdd($ts['co2'], $s['co2']);
            $dCo2 = $nullAdd($dCo2, $dc);
            $m[$mo] = ['base' => $b, 'scen' => $s, 'delta' => $de];
        }
        $total = static function (array $byKey): ?float {
            $t = 0.0;
            foreach ($byKey as $x) { if ($x === null) return null; $t += $x; }
            return $t;
        };
        return ['m' => $m, 'keys' => $keys, 'totals' => ['base' => $tb, 'scen' => $ts, 'delta_by_carrier' => $dEur],
                'delta_eur' => $total($dEur), 'delta_co2' => $dCo2];
    }

    /**
     * Anschaffung: Wärmepumpe + PV + Speicher + Abmeldung + Maßnahmen mit Kosten − Zuschuss. Die Maßnahmen zählen mit,
     * weil ihre Ersparnis im Szenario steckt. Null, wenn nichts eingetragen ist (dann gibt es kein „bezahlt gemacht“).
     * Ein Zuschuss über der Summe zählt nur bis zu ihr (Warnung).
     *
     * @return array<string,mixed>
     */
    public static function invest(array $s): array
    {
        $rep = $s['heat']['replace'] ?? null;
        $costs = array_filter(array_map(fn($m) => $m['active'] ? $m['cost_eur'] : null, $s['heat']['measures'] ?? []), fn($c) => $c !== null);
        $items = [
            'heat_pump'  => $rep['invest_eur'] ?? null,
            'pv'         => $s['pv']['invest_eur'],
            'battery'    => $s['battery']['invest_eur'],
            'disconnect' => $rep !== null && $rep['gas_disconnect'] ? $rep['disconnect_eur'] : null,
            'measures'   => $costs === [] ? null : (float)array_sum($costs),
            'pv_new'     => $s['pv']['new']['invest_eur'] ?? null,   // Stufe 2 — neue PV laut Angebot
        ];
        $sub = $rep['subsidy_eur'] ?? null;
        $given = array_filter($items, fn($x) => $x !== null);
        $sum = array_sum($given);
        $total = $given === [] ? null : max(0.0, $sum - (float)($sub ?? 0.0));
        return ['items' => $items, 'subsidy_eur' => $sub, 'total_eur' => $total !== null ? round($total, 2) : null,
                'subsidy_above' => $given !== [] && $sub !== null && $sub > $sum];
    }

    /**
     * v3.15.0 (K1, E83) — wogegen eine Anschaffung zählt: die Anfrage ohne jeden Posten mit Kosten (budgetCandidates,
     * withOnly, dieselbe Regel wie das Budget). Was nichts kostet (eine Maßnahme ohne Kosten, Verlagern, eine andere
     * Vergütung) oder auf beiden Seiten gleich kostet (E-Auto), zahlt keine Anschaffung zurück: Dreht jemand die
     * Gasheizung 1 Grad herunter, ist die PV davon nicht früher bezahlt. Ein Posten ohne eingetragene Anschaffung
     * (Wärmepumpe, deren Preis noch fehlt) steht ebenfalls auf beiden Seiten, sonst zahlte seine Ersparnis für die anderen.
     *
     * Null heißt gegen heute: ohne Anschaffung, oder wenn die Anfrage nichts davon enthält (dann ist es dasselbe).
     *
     * @return array<string,mixed>|null Stellschrauben der Vergleichsrechnung (variant())
     */
    public static function paybackReference(array $s, bool $hasPv, ?float $invest): ?array
    {
        if ($invest === null || $invest <= 0.0) return null;
        $v = self::variant(self::withOnly($s, self::budgetCandidates($s, $hasPv)[0], []));
        $neutral = $v['measures'] === [] && $v['replace'] === null && $v['pv_new'] === null && $v['ev_kwh_year'] == 0.0
            && $v['pv'] === ScenarioPv::levers([]);
        return $neutral ? null : $v;
    }

    /**
     * Differenz im Jahr gegen die Vergleichsrechnung (paybackReference) statt gegen heute: Mitte gegen Mitte und jede
     * Grenze gegen dieselbe Grenze, denn wann die Sonne scheint, ist in beiden Rechnungen gleich unbekannt. `low` bleibt
     * die kleinere Zahl. Ohne Vergleichsrechnung unverändert.
     *
     * @param array{mid:?float,low:?float,high:?float} $delta
     * @param array{mid:?float,low:?float,high:?float}|null $ref
     * @return array{mid:?float,low:?float,high:?float}
     */
    public static function against(array $delta, ?array $ref): array
    {
        if ($ref === null) return $delta;
        $out = [];
        foreach (['mid', 'low', 'high'] as $k) $out[$k] = $delta[$k] === null || $ref[$k] === null ? null : $delta[$k] - $ref[$k];
        if ($out['low'] !== null && $out['high'] !== null && $out['low'] > $out['high']) [$out['low'], $out['high']] = [$out['high'], $out['low']];
        return $out;
    }

    /**
     * Bezahlt gemacht: Ersparnis im Jahr y = −Differenz × (1 + p)^(y−1), Summe ab −Anschaffung; das erste Jahr, in dem
     * sie null erreicht. `years_low` aus der günstigsten Differenz (am schnellsten), `years_high` aus der ungünstigsten.
     * Null, wenn nichts angeschafft wird, die Rechnung nichts spart (`never`) oder es länger dauert als der Verlauf
     * (`beyond_horizon`).
     *
     * Stufe 3 (E65, S3-F2) — mit Zins i: die Ersparnis des Jahres y zählt ÷ (1 + i)^y (am Jahresende), die Anschaffung
     * am Anfang. Kapitalwert `npv_eur` = Summe nach dem Horizont, `years_discounted` das erste Jahr, in dem die abgezinste
     * Summe null erreicht; der Verlauf trägt beide Summen. Mit 0 % sind beide gleich der einfachen Rechnung. Grenzen
     * nach der einen Regel: `*_low` die kleinere Zahl (Kapitalwert aus der ungünstigeren Differenz, Jahre aus der
     * günstigeren), `*_high` die größere.
     *
     * @return array<string,mixed>
     */
    public static function payback(?float $invest, ?float $delta, ?float $low, ?float $high, float $changePct, int $years, float $interestPct = 0.0): array
    {
        $g = 1.0 + $changePct / 100.0;
        $q = 1.0 + $interestPct / 100.0;
        $i0 = (float)($invest ?? 0.0);
        $sum = static function (?float $d, int $y, bool $disc) use ($g, $q, $i0): ?float {
            if ($d === null) return null;
            $s = -$d;
            $t = -$i0;
            for ($k = 1; $k <= $y; $k++) $t += $s * $g ** ($k - 1) / ($disc ? $q ** $k : 1.0);
            return $t;
        };
        $when = static function (?float $d, bool $disc) use ($sum, $years, $invest): ?int {
            if ($invest === null || $d === null) return null;
            if ($invest <= 0.0) return 0;
            for ($y = 1; $y <= $years; $y++) if ($sum($d, $y, $disc) >= -1e-6) return $y;
            return null;
        };
        $lo = static fn(?float $a, ?float $b): ?float => $a === null || $b === null ? null : min($a, $b);
        $hi = static fn(?float $a, ?float $b): ?float => $a === null || $b === null ? null : max($a, $b);
        $curve = [];
        for ($y = 0; $y <= $years; $y++) {
            $row = ['year' => $y];
            foreach (['eur' => false, 'disc_eur' => true] as $k => $disc) {
                $a = $sum($low, $y, $disc); $b = $sum($high, $y, $disc);
                $row[$k] = self::r($sum($delta, $y, $disc), 2);
                $row[$k . '_low'] = self::r($lo($a, $b), 2);
                $row[$k . '_high'] = self::r($hi($a, $b), 2);
            }
            $curve[] = $row;
        }
        $yrs = $when($delta, false);
        $npvA = $sum($low, $years, true); $npvB = $sum($high, $years, true);
        return [
            'invest_eur'      => self::r($invest, 2),
            'saving_eur_year' => $delta !== null ? self::r(-$delta, 2) : null,
            'years'           => $yrs,
            'years_low'       => $when($low, false),
            'years_high'      => $when($high, false),
            'never'           => $delta !== null && -$delta <= 0.005 && $invest !== null && $invest > 0,
            'beyond_horizon'  => $invest !== null && $invest > 0 && $delta !== null && -$delta > 0.005 && $yrs === null,
            'horizon_years'   => $years,
            'change_pct_year' => $changePct,
            'interest_pct'    => $interestPct,
            'npv_eur'         => self::r($sum($delta, $years, true), 2),
            'npv_eur_low'     => self::r($lo($npvA, $npvB), 2),
            'npv_eur_high'    => self::r($hi($npvA, $npvB), 2),
            'years_discounted'      => $when($delta, true),
            'years_discounted_low'  => $when($low, true),
            'years_discounted_high' => $when($high, true),
            'curve'           => $curve,
        ];
    }

    /**
     * Empfindlichkeit: je Größe eine kleinere und eine größere Annahme, dieselben Daten, der Kern noch einmal.
     * Strom- und Brennstoffpreis ± SENSITIVITY_PRICE_PCT (der Preis je kWh, nicht der feste Teil, heute und im
     * Szenario), Arbeitszahl ± SENSITIVITY_JAZ (nur mit Tausch), milder und kalter Winter aus dem Klimanormal (heute und
     * im Szenario, nur mit Heizmodell). Je Fall die Differenz im Jahr (Mitte) und das Jahr „bezahlt gemacht“.
     *
     * K1 — das Jahr zählt wie „bezahlt gemacht“ gegen die Vergleichsrechnung (`$refV`, paybackReference), je Fall mit
     * derselben Annahme gerechnet; die Differenz bleibt die gegen heute.
     *
     * @param array{cold_pct:float,mild_pct:float}|null $winter
     * @param array<string,mixed>|null $refV
     * @return list<array<string,mixed>>
     */
    public static function sensitivity(array $d, array $v, ?float $invest, float $p, int $years, ?array $winter, ?array $refV = null): array
    {
        $case = static function (array $patch) use ($d, $v, $invest, $p, $years, $refV): array {
            $delta = self::run($d, $patch + $v)['delta'];
            $saving = self::against($delta, $refV !== null ? self::run($d, $patch + $refV)['delta'] : null);
            return ['delta_eur' => self::r($delta['mid'], 2),
                    'payback_years' => self::payback($invest, $saving['mid'], null, null, $p, $years)['years']];
        };
        $pct = self::SENSITIVITY_PRICE_PCT;
        $out = [['key' => 'power_price', 'unit' => '%',
                 'low' => ['change' => -$pct] + $case(['power_f' => 1 - $pct / 100]),
                 'high' => ['change' => $pct] + $case(['power_f' => 1 + $pct / 100])]];
        if ($d['heat'] !== null) {
            $out[] = ['key' => 'fuel_price', 'unit' => '%',
                      'low' => ['change' => -$pct] + $case(['fuel_f' => 1 - $pct / 100]),
                      'high' => ['change' => $pct] + $case(['fuel_f' => 1 + $pct / 100])];
        }
        if ($v['replace'] !== null) {
            $j = self::SENSITIVITY_JAZ;
            $out[] = ['key' => 'jaz', 'unit' => 'factor',
                      'low' => ['change' => -$j] + $case(['jaz_delta' => -$j]), 'high' => ['change' => $j] + $case(['jaz_delta' => $j])];
        }
        if (($v['pv_new'] ?? null) !== null) {
            $y = self::SENSITIVITY_YIELD_PCT;
            $out[] = ['key' => 'pv_yield', 'unit' => '%',
                      'low' => ['change' => -$y] + $case(['pv_new_f' => 1 - $y / 100]), 'high' => ['change' => $y] + $case(['pv_new_f' => 1 + $y / 100])];
        }
        if ($d['heat'] !== null && $winter !== null) {
            $out[] = ['key' => 'winter', 'unit' => '%',
                      'low' => ['change' => (float)$winter['mild_pct']] + $case(['winter_pct' => (float)$winter['mild_pct']]),
                      'high' => ['change' => (float)$winter['cold_pct']] + $case(['winter_pct' => (float)$winter['cold_pct']])];
        }
        return $out;
    }

    /**
     * Stufe 3 (E65, S3-F3) — Budget über alle Zähler: Welche Posten mit Kosten passen zusammen unter das Budget?
     *
     * Kandidaten sind die Posten der Anfrage mit Kosten über 0: aktive Maßnahmen (`cost_eur`), die Wärmepumpe (Anschaffung
     * + Abmeldung − Zuschuss, also netto), die größere PV (`pv.invest_eur`), die neue PV und der Speicher. Posten ohne
     * Kosten bleiben in jeder Kombination dabei (`fixed`), ebenso E-Auto, Verlagern und Vergütung. Höchstens
     * BUDGET_MAX_CANDIDATES Kandidaten, sonst kein Vorschlag (`too_many_candidates`).
     *
     * Jede Kombination rechnet der Kern ganz (Wechselwirkungen eingeschlossen); ihre Ersparnis im Jahr zählt gegen die
     * Anfrage ohne jeden Kandidaten (nicht gegen heute: ein E-Auto kostet in jeder Kombination gleich). Zwei Vorschläge:
     *   `max_saving`      die größte Ersparnis unter dem Budget, bei Gleichstand die billigere, dann die kleinere
     *                     (dieselbe Regel wie die Werkstatt je Zähler, ScenarioService::bestUnderBudget)
     *   `fastest_payback` das kleinste Verhältnis Kosten ÷ Ersparnis (am schnellsten bezahlt, bei jeder Preisentwicklung
     *                     dieselbe Reihenfolge wie das Jahr), bei Gleichstand die größere Ersparnis, dann die billigere
     * Sind beide dieselbe Kombination, steht nur `max_saving` da und `same` ist true.
     *
     * @return array<string,mixed>
     */
    public static function budget(array $d, array $s): array
    {
        $budget = (float)$s['budget_eur'];
        [$cands, $fixed] = self::budgetCandidates($s, $d['pv'] !== null);
        $out = ['budget_eur' => self::r($budget, 2), 'reason_code' => null, 'candidates' => [], 'fixed' => $fixed, 'evaluated' => 0,
                'max_saving' => null, 'fastest_payback' => null, 'same' => false];
        $list = array_map(fn($c) => ['kind' => $c['kind'], 'id' => $c['id'], 'cost_eur' => self::r($c['cost_eur'], 2), 'saving_eur_year' => null], $cands);
        if ($cands === []) return array_replace($out, ['reason_code' => 'no_candidates']);
        if (count($cands) > self::BUDGET_MAX_CANDIDATES) return array_replace($out, ['reason_code' => 'too_many_candidates', 'candidates' => $list]);
        $memo = [];
        $deltaOf = static function (array $keys) use ($d, $s, $cands, &$memo): ?float {
            sort($keys);
            $k = implode("\n", $keys);
            if (!array_key_exists($k, $memo)) $memo[$k] = [$keys, self::run($d, self::variant(self::withOnly($s, $cands, $keys)))['delta']['mid']];
            return $memo[$k][1];
        };
        $ref = $deltaOf([]);
        if ($ref === null) return array_replace($out, ['reason_code' => 'no_price', 'candidates' => $list]);
        $saving = static fn(?float $delta): ?float => $delta === null ? null : $ref - $delta;
        $single = [];
        foreach ($cands as $i => $c) {
            $single[$c['key']] = $saving($deltaOf([$c['key']])) ?? 0.0;
            $list[$i]['saving_eur_year'] = self::r($saving($deltaOf([$c['key']])), 2);
        }
        $best = ScenarioService::bestUnderBudget(array_map(fn($c) => ['id' => $c['key'], 'cost_eur' => $c['cost_eur']], $cands), $budget, $single,
            static fn(array $subset): float => $saving($deltaOf(array_column($subset, 'id'))) ?? -INF);
        $costOf = array_column($cands, 'cost_eur', 'key');
        $fast = null;
        foreach ($memo as [$keys, $delta]) {
            $sv = $saving($delta);
            if ($keys === [] || $sv === null || $sv <= 0.005) continue;
            $cost = array_sum(array_map(fn($k) => (float)$costOf[$k], $keys));
            if ($cost > $budget + 1e-9) continue;
            $ratio = $cost / $sv;
            if ($fast === null || $ratio < $fast['ratio'] - 1e-9 || (abs($ratio - $fast['ratio']) <= 1e-9
                && ($sv > $fast['saving'] + 0.005 || (abs($sv - $fast['saving']) <= 0.005
                    && ($cost < $fast['cost'] - 1e-9 || (abs($cost - $fast['cost']) <= 1e-9 && count($keys) < count($fast['keys']))))))) {
                $fast = ['keys' => $keys, 'saving' => $sv, 'cost' => $cost, 'ratio' => $ratio];
            }
        }
        $p = (float)$s['prices']['change_pct_year'];
        $interest = (float)$s['prices']['interest_pct'];
        $proposal = static function (array $keys, float $sv, float $cost) use ($cands, $p, $interest, $s): array {
            $pb = self::payback($cost, -$sv, null, null, $p, $s['years'], $interest);
            $chosen = array_values(array_map(fn($c) => ['kind' => $c['kind'], 'id' => $c['id']], array_filter($cands, fn($c) => in_array($c['key'], $keys, true))));
            return ['chosen' => $chosen, 'cost_eur' => self::r($cost, 2), 'saving_eur_year' => self::r($sv, 2), 'years' => $pb['years'],
                    'years_discounted' => $pb['years_discounted'], 'npv_eur' => $pb['npv_eur']];
        };
        $maxKeys = $best['chosen'];
        sort($maxKeys);
        $max = $maxKeys === [] ? null : $proposal($maxKeys, (float)$saving($deltaOf($maxKeys)), array_sum(array_map(fn($k) => (float)$costOf[$k], $maxKeys)));
        $same = $max !== null && $fast !== null && $fast['keys'] === $maxKeys;
        return array_replace($out, ['candidates' => $list, 'evaluated' => (int)$best['evaluated'], 'max_saving' => $max,
                'fastest_payback' => $fast === null || $same ? null : $proposal($fast['keys'], $fast['saving'], $fast['cost']), 'same' => $same]);
    }

    /**
     * Kandidaten und feste Posten des Budgets (s. budget()).
     *
     * @return array{0:list<array{key:string,kind:string,id:?string,cost_eur:float}>,1:list<array{kind:string,id:?string}>}
     */
    private static function budgetCandidates(array $s, bool $hasPv): array
    {
        $cands = []; $fixed = [];
        $add = static function (string $kind, ?string $id, ?float $cost) use (&$cands, &$fixed): void {
            if ($cost !== null && $cost > 0.0) $cands[] = ['key' => $kind . ($id !== null ? ':' . $id : ''), 'kind' => $kind, 'id' => $id, 'cost_eur' => $cost];
            else $fixed[] = ['kind' => $kind, 'id' => $id];
        };
        foreach ($s['heat']['measures'] ?? [] as $m) if ($m['active']) $add('measure', (string)$m['id'], $m['cost_eur']);
        $rep = $s['heat']['replace'] ?? null;
        if ($rep !== null) {
            $add('heat_pump', null, $rep['invest_eur'] === null ? null
                : max(0.0, (float)$rep['invest_eur'] + ($rep['gas_disconnect'] ? (float)($rep['disconnect_eur'] ?? 0.0) : 0.0) - (float)($rep['subsidy_eur'] ?? 0.0)));
        }
        if ($s['pv']['size_pct'] > 0 && $hasPv) $add('pv_size', null, $s['pv']['invest_eur']);
        if ($s['pv']['new'] !== null) $add('pv_new', null, $s['pv']['new']['invest_eur']);
        if ($s['battery']['kwh'] > 0) $add('battery', null, $s['battery']['invest_eur']);
        return [$cands, $fixed];
    }

    /** Die geprüfte Anfrage nur mit den gewählten Kandidaten; die anderen aus, feste Posten bleiben. */
    private static function withOnly(array $s, array $cands, array $keys): array
    {
        $on = array_flip($keys);
        foreach ($cands as $c) {
            if (isset($on[$c['key']])) continue;
            if ($c['kind'] === 'measure') {
                foreach ($s['heat']['measures'] as $i => $m) if ((string)$m['id'] === $c['id']) $s['heat']['measures'][$i]['active'] = false;
            } elseif ($c['kind'] === 'heat_pump') {
                $s['heat']['replace'] = null;
            } elseif ($c['kind'] === 'pv_size') {
                $s['pv']['size_pct'] = 0.0;
            } elseif ($c['kind'] === 'pv_new') {
                $s['pv']['new'] = null;
            } elseif ($c['kind'] === 'battery') {
                $s['battery']['kwh'] = 0.0;
            }
        }
        return $s;
    }

    // ══ Antwort ════════════════════════════════════════════════════════════

    /** @return array<string,mixed> */
    private static function carriers(array $s, ?array $heat, ?array $pm, ?array $pv): array
    {
        return [
            'heat'    => $heat === null ? null : ['utility' => $heat['utility'], 'meter_id' => $s['heat']['meter_id'], 'unit' => 'kWh'],
            'power'   => ['utility' => 'strom', 'meter_id' => $pm !== null ? (string)$pm['id'] : null, 'unit' => 'kWh'],
            'feed_in' => $pv === null && ($s['pv']['new'] ?? null) === null ? null : ['utility' => 'pv_einspeisung', 'unit' => 'kWh'],
        ];
    }

    /** Gerundet; −0 wird 0 (JSON schriebe sonst „-0“). */
    private static function r(?float $x, int $dec): ?float
    {
        if ($x === null) return null;
        $v = round($x, $dec);
        return $v == 0.0 ? 0.0 : $v;
    }

    /** @return array<string,?float> */
    private static function rounded(array $byKey, int $dec): array
    {
        return array_map(fn($x) => self::r($x, $dec), $byKey);
    }

    /** @return list<array<string,mixed>> */
    private static function monthsOut(array $run, array $d): array
    {
        $out = [];
        foreach ($run['months'] as $m => $x) {
            $side = fn(array $c) => ['eur_by_carrier' => self::rounded($c['eur'], 2), 'kwh_by_carrier' => self::rounded($c['kwh'], 1),
                                     'co2_kg' => self::r($c['co2'], 1)];
            $scen = $side($x['mid']['scen']) + [
                'hp_kwh' => self::r($x['hp'], 1), 'ev_kwh' => self::r($x['ev'], 1), 'heat_kwh' => self::r($x['heat'], 1),
                'jaz' => self::r($x['jaz'], 2),
                'load_kwh' => self::r($x['load'], 1), 'load_from_pv_kwh' => self::r($x['from_pv'], 1),
                'load_from_grid_kwh' => self::r($x['load'] - $x['from_pv'], 1),
                // Anteil der Wärmepumpe an der PV für die Last (nach ihrem Anteil an der Last)
                'pv_to_hp_kwh' => self::r($x['load'] > 0 ? $x['from_pv'] * $x['hp'] / $x['load'] : 0.0, 1),
                // Stufe 2 — neue PV aus dem Angebot (0 ohne)
                'pv_new_kwh' => self::r($x['pv_new'], 1), 'pv_new_self_use_kwh' => self::r($x['pv_new_su'], 1),
            ];
            $out[] = [
                'm'         => $m,
                'days'      => (int)$d['days'][$m],
                'base'      => $side($x['mid']['base']),
                'scen'      => $scen,
                'scen_low'  => $run['range'] ? $side($x['low']['scen']) + ['load_from_pv_kwh' => self::r($x['from_pv_low'], 1)] : null,
                'scen_high' => $run['range'] ? $side($x['high']['scen']) + ['load_from_pv_kwh' => self::r($x['from_pv_high'], 1)] : null,
                'delta_eur' => self::r(self::sumOrNull($x['mid']['delta']), 2),
            ];
        }
        return $out;
    }

    private static function sumOrNull(array $xs): ?float
    {
        $t = 0.0;
        foreach ($xs as $x) { if ($x === null) return null; $t += $x; }
        return $t;
    }

    /** @return array<string,mixed> */
    private static function totalsOut(array $run): array
    {
        $t = $run['totals'];
        $side = fn(array $c) => ['eur' => self::r(self::sumOrNull($c['eur']), 2), 'eur_by_carrier' => self::rounded($c['eur'], 2),
                                 'kwh_by_carrier' => self::rounded($c['kwh'], 1), 'co2_kg' => self::r($c['co2'], 1)];
        return [
            'base'  => $side($t['base']),
            'scen'  => $side($t['scen']),
            'delta' => [
                'eur' => self::r($run['delta']['mid'], 2), 'eur_low' => self::r($run['delta']['low'], 2), 'eur_high' => self::r($run['delta']['high'], 2),
                'eur_by_carrier' => self::rounded($t['delta_by_carrier'], 2),
                'co2_kg' => self::r($run['co2']['mid'], 1), 'co2_kg_low' => self::r($run['co2']['low'], 1), 'co2_kg_high' => self::r($run['co2']['high'], 1),
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function loadOut(array $run): array
    {
        $sum = fn(string $k) => array_sum(array_column($run['months'], $k));
        $hp = $sum('hp'); $heat = $sum('heat');
        $lo = $sum('from_pv_low'); $hi = $sum('from_pv_high');
        return [
            'heat_kwh' => self::r($heat, 1), 'hp_kwh' => self::r($hp, 1), 'ev_kwh' => self::r($sum('ev'), 1), 'load_kwh' => self::r($sum('load'), 1),
            'from_pv_kwh' => self::r($sum('from_pv'), 1), 'from_pv_kwh_low' => self::r(min($lo, $hi), 1), 'from_pv_kwh_high' => self::r(max($lo, $hi), 1),
            'from_grid_kwh' => self::r($sum('load') - $sum('from_pv'), 1),
            'jaz_year' => $hp > 0 ? round($heat / $hp, 2) : null,
            // Stufe 2 — neue PV: Erzeugung und selbst genutzt im Jahr (mit Spanne)
            'pv_new_kwh' => self::r($sum('pv_new'), 1), 'pv_new_self_use_kwh' => self::r($sum('pv_new_su'), 1),
            'pv_new_self_use_kwh_low' => self::r(min($sum('pv_new_su_low'), $sum('pv_new_su_high')), 1),
            'pv_new_self_use_kwh_high' => self::r(max($sum('pv_new_su_low'), $sum('pv_new_su_high')), 1),
        ];
    }

    // ══ Daten ══════════════════════════════════════════════════════════════

    /**
     * Die Heizung je Kalendermonat aus der Prognose wie in der Werkstatt je Zähler: Gas (Zählerstände und Vertrag) mit den
     * Mengen der Saldo-Karte (estimatedMonths), Heizöl und Pellets mit dem Heizanteil aus dem Tankbuch. Null ohne gültige
     * Prognose über zwölf Monate.
     *
     * @param list<array<string,mixed>> $warnings
     * @return array<string,mixed>|null
     */
    private function heatData(string $utility, array $meter, bool $replace, array &$warnings, string $model = 'standard', ?string $regression = null): ?array
    {
        $delivery = Utilities::isDelivery($utility);
        $fc = $this->forecast->forMeter($utility, $meter, ['forecast_months' => 12] + ($regression !== null ? ['model' => $regression] : []));
        $rows = $fc['forecast'] ?? [];
        if (empty($fc['valid']) || count($rows) < 12) return null;
        $rows = array_slice($rows, 0, 12);
        $vf = $delivery || ((Utilities::get($utility)['consumption_unit'] ?? 'kWh') === 'kWh') ? 'kwh' : 'm3';
        foreach ($fc['warnings'] ?? [] as $w) {
            if (($w['code'] ?? '') === 'interpolated') $warnings[] = ['code' => 'interpolated', 'carrier' => $utility, 'months' => (int)($w['months'] ?? 0)];
            if (($w['code'] ?? '') === 'few_measured') $warnings[] = ['code' => 'few_measured', 'carrier' => $utility];
        }
        if (($fc['fit_quality']['model_quality'] ?? null) === 'poor') $warnings[] = ['code' => 'poor_fit', 'carrier' => $utility, 'ratio' => (float)$fc['fit_quality']['ratio']];
        $cal = null;
        if ($delivery) {
            $tank = $this->consumption->tankSeries($utility, $meter);
            $cal = $tank['calibration'] ?? [];
        }
        $perHdd = (float)($cal['per_hdd'] ?? 0.0);
        $perDay = (float)($cal['base_per_day'] ?? 0.0);
        $hasHeat = $delivery
            ? empty($cal['flat']) && ($cal['source'] ?? 'none') !== 'none' && $perHdd > 0
            : $fc['heat_model'] !== null && array_filter($rows, fn($r) => $r['heat_share'] !== null) !== [];
        $byMonth = [];
        foreach ($rows as $r) {
            $ym = (string)$r['ym'];
            $days = (int)date('t', (int)strtotime($ym . '-01'));
            $share = $r['heat_share'] ?? null;
            if ($delivery) {
                $h = $perHdd * (float)($r['hdd_estimated'] ?? 0.0);
                $b = $perDay * $days;
                $share = $hasHeat && $h + $b > 0 ? round($h / ($h + $b), 4) : null;
            }
            $byMonth[(int)$r['month']] = ['ym' => $ym, 'month' => (int)$r['month'], 'days' => $days, 'qty' => (float)($r[$vf] ?? 0.0),
                'heat_share' => $share, 'fixed' => (float)$r['fixed_eur'], 'unit' => (float)$r['unit_eur'],
                'deduct' => (float)($r['deducted_kwh'] ?? 0.0), 'hdd_delta' => 0.0];
        }
        if (count($byMonth) !== 12) return null;
        ksort($byMonth);
        $partial = self::partialPriceMonths($rows, $fc['last_price_ct'] ?? null);
        if ($partial !== []) $warnings[] = ['code' => 'price_partial', 'carrier' => $utility, 'months' => $partial];
        if (!$delivery) {
            // wie die Werkstatt je Zähler: die Monatsmengen der Saldo-Karte
            $card = $this->consumption->estimatedMonths($utility, $meter, array_column($byMonth, 'ym'));
            if ($card !== null) foreach ($byMonth as $m => $row) if (isset($card[$row['ym']])) $byMonth[$m]['qty'] = (float)$card[$row['ym']];
        }
        $byMonth = self::withModel($byMonth, $fc['historical'] ?? [], $vf, $model, (int)$this->settings->get('min_days_period', 20), $utility, $warnings);
        $shape = $replace ? $this->scenarios->copShape(array_values($byMonth)) : null;
        return [
            'utility'      => $utility,
            'delivery'     => $delivery,
            'm'            => $byMonth,
            'has_heat'     => $hasHeat,
            'co2'          => ScenarioService::co2Factor($fc['historical'] ?? [], $vf),
            'shape'        => $shape['shape'] ?? null,
            'shape_source' => $shape['source'] ?? null,
            'hdd_base'     => (float)($fc['hdd_base'] ?? $this->consumption->hddBaseFor($meter)),
            // K1 — Menge je Heizgradtag (in der Einheit der Zeile) für „1 Grad weniger“, wie die Werkstatt je Zähler
            'heat_a'       => $delivery ? ($hasHeat ? $perHdd * ScenarioDelivery::kwhPerUnit($this->settings, $utility) : 0.0) : (float)($fc['heat_model']['a'] ?? 0.0),
        ];
    }

    /**
     * Der Stromzähler am Hausanschluss: der genannte (Zähler oder Gruppe), sonst der eine Stromzähler ohne Elternzähler
     * mit der Rolle Haushalt, der in Summen zählt (wie FlexibilityInsightService und ScenarioPv); sind es mehrere, die
     * Gruppe genau dieser Zähler, sonst der erste mit Warnung. Weitere Stromzähler mit eigenem Zählpunkt (etwa eine
     * Wärmepumpe mit eigenem Vertrag) rechnet der Haushalt nicht mit (Warnung).
     *
     * @param list<array<string,mixed>> $warnings
     * @return array<string,mixed>|null
     */
    public function powerMeter(?string $id, array &$warnings): ?array
    {
        if (!Utilities::exists('strom')) return null;
        $list = array_values(array_filter($this->meters->list('strom'), fn($m) => MeterService::countsInTotals($m) && MeterService::inService($m)));
        $roots = array_values(array_filter($list, fn($m) => Utilities::roleOf('strom', $m) === 'household'));
        $other = count($list) - count($roots);
        if ($other > 0) $warnings[] = ['code' => 'other_power_meters', 'count' => $other];
        if ($id !== null) {
            $m = $this->meters->target('strom', $id);
            if ($m === null) throw new NotFoundException('meter not found');
            return $m;
        }
        if (count($roots) === 1) return $roots[0];
        if ($roots === []) { $warnings[] = ['code' => 'power_meter_missing']; return null; }
        $ids = array_map(fn($m) => (string)$m['id'], $roots);
        sort($ids);
        foreach ($this->meters->listGroups('strom') as $g) {
            $mem = array_map(fn($m) => (string)$m['id'], $this->meters->groupSumMembers('strom', (string)$g['id']));
            sort($mem);
            if ($mem === $ids) return $this->meters->groupTarget('strom', (string)$g['id']);
        }
        $warnings[] = ['code' => 'power_meter_ambiguous', 'count' => count($roots)];
        return $this->billedAs('strom', $roots[0]);   // v3.15.1 (#145) — HT und NT mit gemeinsamem Vertrag: die Gruppe, nicht nur HT
    }

    /**
     * v3.15.1 (#145) — womit die Werkstatt für diesen Zähler rechnet: Zähler einer Gruppe mit gemeinsamem Vertrag (HT und NT, zwei
     * Gaszähler; ConsumptionService::contractScope) sind ein Zähler, denn ihr Grundpreis steht nur an der Gruppe. Einzeln
     * gerechnet fehlte er, und eine neue Heizung ersetzte nur das erste Zählwerk. Zähler verschiedener Aufgaben (Haushalt und
     * Wallbox in einem Vertrag) und Subzähler bleiben einzeln, sonst der Zähler selbst.
     *
     * @param array<string,mixed> $meter
     * @return array<string,mixed> Zähler oder Gruppe (MeterService::groupTarget)
     */
    public function billedAs(string $utility, array $meter): array
    {
        $gid = (string)($meter['meter_group_id'] ?? '');
        if ($gid === '' || !empty($meter['is_group']) || !Utilities::hasAdvancePaymentContracts($utility)) return $meter;
        if ($this->consumption->contractScope($utility, $meter)[1] === null) return $meter;
        foreach ($this->meters->groupSumMembers($utility, $gid) as $x) {
            if (!MeterService::countsInTotals($x) || ($utility === 'strom' && Utilities::roleOf($utility, $x) !== Utilities::roleOf($utility, $meter))) return $meter;
        }
        return $this->meters->groupTarget($utility, $gid) ?? $meter;
    }

    /**
     * Strom am Hausanschluss je Kalendermonat aus der Prognose (Menge der Saldo-Karte, fester Teil, Preis je kWh). Ohne
     * gültige Prognose ist die Menge heute unbekannt (`known` false); der Preis kommt dann aus der Eingabe. Ein Monat ohne
     * Arbeitspreis nimmt die Eingabe, sonst bleibt er null. CO₂ je kWh: Strommix des Jahres (Einstellungen).
     *
     * @param list<array<string,mixed>> $warnings
     * @return array<string,mixed>
     */
    public function powerData(?array $meter, ?float $inputCt, string $today, array &$warnings, string $model = 'standard', ?string $regression = null): array
    {
        // v3.15.0 (zr, L-ZR1) — die Prognose am Tag der Rechnung, nicht an der echten Uhr (Lektion 103). Bis zr rechnete
        // forecast->forMeter() hier mit dem Stand des Aufrufers: Werkstatt und Haushaltsrechnung rechnen ohnehin in atDate(),
        // ein Aufruf ohne (wie in den Tests der Stufen) nahm die echte Uhr, und das Jahr der Prognose rückte mit dem Monat weiter.
        return $this->consumption->atDate($today, function () use ($meter, $inputCt, $today, &$warnings, $model, $regression): array {
            return $this->powerDataOn($meter, $inputCt, $today, $warnings, $model, $regression);
        });
    }

    /**
     * powerData() innerhalb von consumption->atDate($today).
     *
     * @param list<array<string,mixed>> $warnings
     * @return array<string,mixed>
     */
    private function powerDataOn(?array $meter, ?float $inputCt, string $today, array &$warnings, string $model, ?string $regression): array
    {
        $months = [];
        $known = false;
        $fc = $meter !== null ? $this->forecast->forMeter('strom', $meter, ['forecast_months' => 12] + ($regression !== null ? ['model' => $regression] : [])) : null;
        $rows = $fc !== null && !empty($fc['valid']) ? array_slice($fc['forecast'] ?? [], 0, 12) : [];
        if ($meter !== null && count($rows) < 12) $warnings[] = ['code' => 'power_too_few_months'];
        if (count($rows) === 12) {
            foreach ($rows as $r) {
                $ym = (string)$r['ym'];
                $months[(int)$r['month']] = ['ym' => $ym, 'days' => (int)date('t', (int)strtotime($ym . '-01')), 'qty' => (float)($r['kwh'] ?? 0.0),
                    'fixed' => (float)$r['fixed_eur'], 'unit' => (float)$r['unit_eur'] > 0 ? (float)$r['unit_eur'] : null,
                    'deduct' => (float)($r['deducted_kwh'] ?? 0.0),
                    // ein Vertrag, der ohne Eintrag weiterläuft (resolveForDate), trägt angenommene Preise
                    'origin' => (float)$r['unit_eur'] > 0 ? (!empty($r['contract_assumed']) ? 'contract_assumed' : 'contract') : null];
            }
            $known = count($months) === 12;
            $partial = self::partialPriceMonths($rows, $fc['last_price_ct'] ?? null);
            if ($partial !== []) $warnings[] = ['code' => 'price_partial', 'carrier' => 'strom', 'months' => $partial];
            if ($known) {
                ksort($months);
                $card = $this->consumption->estimatedMonths('strom', $meter, array_column($months, 'ym'));
                if ($card !== null) foreach ($months as $m => $row) if (isset($card[$row['ym']])) $months[$m]['qty'] = (float)$card[$row['ym']];
                // v3.15.0 (K1-2, Punkt 7) — Modell der Werkstatt je Zähler (Stufe 1)
                $months = self::withModel($months, $fc['historical'] ?? [], 'kwh', $model, (int)$this->settings->get('min_days_period', 20), 'strom', $warnings);
            } else {
                $months = [];
            }
        }
        $year = (int)substr($today, 0, 4) + 1;
        $co2 = [];
        // v3.15.0 (K1-2, Lead F4) — Subzähler mit eigenem Vertrag hinter dem Anschluss: ihr Geld je Monat (`sub_eur`)
        $subs = $meter !== null ? $this->deductingSubmeters($meter, $warnings, $model, $regression) : [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] ??= ['ym' => null, 'days' => null, 'qty' => null, 'fixed' => 0.0, 'unit' => null, 'deduct' => 0.0, 'origin' => null];
            if ($months[$m]['unit'] === null && $inputCt !== null) { $months[$m]['unit'] = $inputCt / 100.0; $months[$m]['origin'] = 'entered'; }
            $y = $months[$m]['ym'] !== null ? (int)substr((string)$months[$m]['ym'], 0, 4) : $year;
            $co2[$m] = $this->settings->co2Factor('co2_strom', $y) / 1000.0;
            $months[$m]['sub_eur'] = 0.0;
            foreach ($subs as $x) { $r = $x['d']['m'][$m]; $months[$m]['sub_eur'] += (float)$r['fixed'] + (float)$r['unit'] * max(0.0, (float)$r['qty'] - (float)$r['deduct']); }
        }
        ksort($months);
        return ['known' => $known, 'm' => $months, 'co2' => $co2, 'subs' => $subs];
    }

    /**
     * v3.15.0 (K1-2, Lead F4) — Subzähler mit eigenem Vertrag hinter diesem Stromzähler (ConsumptionService::isDeductingSubmeter,
     * dieselbe Regel wie die Summen der App seit v3.9.0): Ihre Menge steckt im Anschluss und rechnet dessen Vertrag nicht
     * (`deduct`), ihr Geld zählt nach ihrem eigenen Vertrag. Bisher fehlte es in „heute“ der Werkstatt und der Haushaltsrechnung.
     * Zählwerke einer Gruppe (HT/NT) einmal als Gruppe. Je Eintrag Zähler, Rolle und die Monatszeilen wie meterMonths; einer ohne
     * Prognose fehlt mit Warnung.
     *
     * @param list<array<string,mixed>> $warnings
     * @return list<array{meter:array<string,mixed>,role:string,d:array<string,mixed>}>
     */
    public function deductingSubmeters(array $meter, array &$warnings, string $model = 'standard', ?string $regression = null): array
    {
        $parents = [(string)$meter['id'] => true];
        if (!empty($meter['is_group'])) foreach ($this->meters->groupSumMembers('strom', (string)$meter['id']) as $x) $parents[(string)$x['id']] = true;
        $out = []; $seen = [];
        foreach ($this->meters->list('strom') as $m) {
            if (!isset($parents[(string)($m['parent_meter_id'] ?? '')]) || !MeterService::inService($m) || !$this->consumption->isDeductingSubmeter('strom', $m)) continue;
            $g = $m['meter_group_id'] ?? null;
            $target = $g !== null ? $this->meters->groupTarget('strom', (string)$g) : $m;
            if ($target === null || isset($seen[(string)$target['id']])) continue;
            $seen[(string)$target['id']] = true;
            $d = $this->heatData('strom', $target, false, $warnings, $model, $regression);
            if ($d === null) { $warnings[] = ['code' => 'submeter_too_few_months', 'meter_id' => (string)$target['id']]; continue; }
            $out[] = ['meter' => $target, 'role' => (string)(Utilities::roleOf('strom', $m) ?? 'household'), 'd' => $d];
        }
        return $out;
    }

    /**
     * Stufe 3 (offener Punkt aus Stufe 2) — Monate, deren Preis je kWh nur einen Teil der Tage trägt: Der Vertrag
     * beginnt mitten im Monat, und davor kennt die Prognose keinen Preis (Ausweichpreis `last_price_ct` 0). Der Preis je
     * kWh des Monats (`unit_eur`) mittelt dann über alle Tage, die Tage davor mit 0; der Preis der Vertragstage
     * (`working_price_ct`) liegt darüber. Die Haushaltsrechnung rechnet wie die Werkstatt je Zähler und die Saldo-Karte
     * damit und sagt es. Ist vorher ein Preis bekannt, gilt er an den Tagen davor (E17), der Preis ist nicht verdünnt.
     *
     * @param list<array<string,mixed>> $rows Prognosemonate
     * @return list<int> Kalendermonate
     */
    public static function partialPriceMonths(array $rows, mixed $lastPriceCt): array
    {
        if (!is_numeric($lastPriceCt) || (float)$lastPriceCt > 0.0) return [];
        $out = [];
        foreach ($rows as $r) {
            $wp = $r['working_price_ct'] ?? null;
            $u = (float)($r['unit_eur'] ?? 0.0) * 100.0;
            if (is_numeric($wp) && $u > 0.0 && $u < (float)$wp * 0.995) $out[] = (int)$r['month'];
        }
        sort($out);
        return $out;
    }

    /**
     * Die PV des Hauses: das Grundjahr (ScenarioPv::householdYear) und, mit Viertelstunden, je Platz die Anteile der
     * neuen Last (slotWeights): Wärmepumpe je Tag nach den Heizgradtagen des Normals (Heizanteil des Monats, der Rest
     * gleichmäßig), im Tag nach dem Tagesgang der Temperatur; E-Auto gleichmäßig je Tag, im Tag je Ladefenster. Null
     * ohne PV-Zähler oder ohne Grundjahr (Warnung).
     *
     * @param list<array<string,mixed>> $warnings
     * @return array<string,mixed>|null
     */
    private function pvData(string $today, ?array $heat, float $hddBase, array &$warnings): ?array
    {
        $y = $this->pvYear($today, $warnings);
        if ($y === null) return null;
        $out = $y + ['hp_w' => null, 'ev_w' => null, 'hp_days' => 'even', 'curve_days' => 0, 'heat_days' => 0, 'in_day' => false];
        if ($y['source'] !== 'intervals') return $out;
        $x = $y['series'];
        $year = (int)$x['year'];
        $climate = $this->consumption->climate();
        // Stufe 3 (S3-F1 A) — Minute je Platz aus derselben Uhr wie Monat und Tag; Tagesgang aus Tiefst- und Höchstwert
        // der gemessenen Wetterdaten des Grundjahrs um das Tagesmittel des Normals
        $minute = $this->intervals?->localClock($year)['minute'] ?? null;
        if ($minute !== null && count($minute) !== count($x['month'])) $minute = null;
        $measured = $this->consumption->dayTemperatures();
        $hdd = []; $curve = [];
        foreach (array_unique($x['day']) as $di) {
            $date = date('Y-m-d', mktime(12, 0, 0, 1, 1 + (int)$di, $year));
            $avg = $climate->dayAvg($date);
            $hdd[(int)$di] = $avg !== null ? max(0.0, $hddBase - $avg) : null;
            $t = $measured[$date] ?? null;
            if ($avg !== null && is_array($t) && isset($t['min'], $t['max']) && (float)$t['max'] >= (float)$t['min']) {
                $curve[(int)$di] = ['avg' => (float)$avg, 'amp' => ((float)$t['max'] - (float)$t['min']) / 2.0];
            }
        }
        $share = [];
        for ($m = 1; $m <= 12; $m++) $share[$m] = $heat !== null ? (float)($heat['m'][$m]['heat_share'] ?? 0.0) : 0.0;
        $w = self::slotWeights($x['month'], $x['day'], $hdd, $share, $minute, $curve, $hddBase);
        return ['hp_w' => $w['hp'], 'ev_w' => $w['ev'], 'hp_days' => $w['by_hdd'] ? 'heating_degree_days' : 'even',
                'curve_days' => $w['curve_days'], 'heat_days' => $w['heat_days'], 'in_day' => $minute !== null] + $out;
    }

    /**
     * v3.15.0 (K1) — das Grundjahr der vorhandenen PV (ScenarioPv::householdYear) mit seinen Warnungen, dasselbe für die
     * Haushaltsrechnung und die Werkstatt in drei Stufen (ScenarioStages). Null ohne PV oder ohne volles Jahr (Warnung).
     *
     * @param list<array<string,mixed>> $warnings
     * @return array<string,mixed>|null
     */
    public function pvYear(string $today, array &$warnings): ?array
    {
        if (!Utilities::exists('pv_einspeisung') || $this->meters->list('pv_einspeisung') === [] || $this->meters->list('pv_erzeugung') === []) return null;
        $pvs = new ScenarioPv($this->pvSummary ?? new PvSummaryService($this->consumption, $this->settings), $this->intervals, $this->meters,
            $this->settings, $this->consumption);
        $y = $pvs->householdYear($today);
        if ($y === null || count($y['months']) !== 12) { $warnings[] = ['code' => 'pv_incomplete']; return null; }
        foreach ($y['warnings'] as $w) $warnings[] = $w;
        if ($y['source'] === 'months') $warnings[] = ['code' => 'pv_range'];
        return $y;
    }

    /**
     * v3.15.0 (K1) — die zwölf Monate eines Zählers für die Werkstatt in drei Stufen: Menge, Heizanteil, fester Betrag und
     * Preis je Einheit, genau wie die Haushaltsrechnung sie für die Heizung nimmt (heatData, ohne Tausch), auch für Wasser
     * und eine Wärmepumpe mit eigenem Zähler.
     *
     * @param list<array<string,mixed>> $warnings
     * @return array<string,mixed>|null
     */
    public function meterMonths(string $utility, array $meter, array &$warnings, string $model = 'standard', ?string $regression = null): ?array
    {
        return $this->heatData($utility, $meter, false, $warnings, $model, $regression);
    }

    /**
     * v3.15.0 (K1-2, Punkt 7, L-K3) — die Mengen je Monat nach einem anderen Modell der Werkstatt je Zähler (ScenarioService::
     * modelQuantities): `last_year` die gemessenen Monate des Vorjahrs, `trend` dazu die Veränderung zum Jahr davor. Ohne Daten
     * bleibt die Prognose, mit Hinweis wie dort (`<modell>_unavailable`, `model_filled`). `standard` ändert nichts.
     *
     * @param array<int,array<string,mixed>> $byMonth Kalendermonat → Zeile mit `ym`, `days`, `qty`
     * @param list<array<string,mixed>> $warnings
     * @return array<int,array<string,mixed>>
     */
    public static function withModel(array $byMonth, array $history, string $vf, string $model, int $minDays, string $carrier, array &$warnings): array
    {
        if ($model === 'standard') return $byMonth;
        $keys = array_keys($byMonth);
        $q = ScenarioService::modelQuantities(array_values($byMonth), $history, $vf, $minDays);
        if ($q[$model] === null) { $warnings[] = ['code' => $model . '_unavailable', 'carrier' => $carrier]; return $byMonth; }
        foreach ($keys as $i => $m) $byMonth[$m]['qty'] = (float)$q[$model][$i];
        if (($q['filled'][$model] ?? 0) > 0) $warnings[] = ['code' => 'model_filled', 'model' => $model, 'months' => (int)$q['filled'][$model], 'carrier' => $carrier];
        return $byMonth;
    }

    /**
     * Anteile der neuen Last je Viertelstunde (Annahme, genannt in `assumptions`). Je Monat ergeben die Anteile 1.
     *
     * Wärmepumpe je Tag nach den Heizgradtagen des Normals: der Heizanteil des Monats nach Gradtagen, der Rest
     * (Warmwasser) gleichmäßig auf die Tage. Fehlt für einen Tag das Normal, verteilt sich alles gleichmäßig (`by_hdd`
     * false). Stufe 3 (E65, S3-F1 A) — im Tag der Heizteil nach Heizgradstunden eines Tagesgangs der Temperatur:
     *   T(t) = Tagesmittel des Normals + halbe Spanne × cos(2π × (Stunde der Platzmitte − WARMEST_HOUR) ÷ 24)
     *   halbe Spanne = (Höchst- − Tiefstwert) ÷ 2 des gemessenen Tags im PV-Grundjahr, Gewicht max(0, Heizgrenze − T(t))
     * Ohne Minute je Platz, ohne gemessenen Tag oder ohne Heizgradstunde gleichmäßig; das Warmwasser immer gleichmäßig.
     * `heat_days` zählt die Tage mit Heizteil, `curve_days` die davon, die dem Tagesgang folgen.
     *
     * E-Auto gleichmäßig je Tag, im Tag in seinem Ladefenster (EV_CHARGING: `night`, `day`, `even`); ein Tag ohne Platz im
     * Fenster lädt gleichmäßig. Ohne Minute je Platz sind alle Fenster gleichmäßig.
     *
     * @param list<int> $month Monat je Platz (1 bis 12)
     * @param list<int> $day   Tag je Platz (fortlaufend, wie IntervalService::localClock)
     * @param array<int,?float> $hddByDay Heizgradtage je Tag (Normal)
     * @param array<int,float> $share Heizanteil je Monat
     * @param list<int>|null $minute Minute des Tages je Platz (IntervalService::localClock); null: im Tag gleichmäßig
     * @param array<int,array{avg:float,amp:float}> $curve je Tag Mittel (Normal) und halbe Spanne (gemessen)
     * @return array{hp:list<float>,ev:array<string,list<float>>,by_hdd:bool,curve_days:int,heat_days:int}
     */
    public static function slotWeights(array $month, array $day, array $hddByDay, array $share, ?array $minute = null,
        array $curve = [], float $hddBase = 15.0): array
    {
        $perDay = []; $monthOf = [];
        foreach ($day as $t => $di) { $perDay[$di] = ($perDay[$di] ?? 0) + 1; $monthOf[$di] = (int)$month[$t]; }
        $sumHdd = array_fill(1, 12, 0.0); $daysIn = array_fill(1, 12, 0); $known = true;
        foreach ($monthOf as $di => $mo) {
            $h = $hddByDay[$di] ?? null;
            if ($h === null) $known = false;
            $sumHdd[$mo] += (float)$h;
            $daysIn[$mo]++;
        }
        // im Tag: Heizgradstunden je Platz und ihre Summe je Tag; Plätze im Ladefenster je Tag
        $hdh = []; $hdhDay = [];
        $inWin = []; $winDay = [];
        if ($minute !== null) {
            foreach ($day as $t => $di) {
                $min = (int)($minute[$t] ?? 0);
                if (isset($curve[$di])) {
                    $hour = ($min + 7.5) / 60.0;
                    $temp = (float)$curve[$di]['avg'] + (float)$curve[$di]['amp'] * cos(2 * M_PI * ($hour - self::WARMEST_HOUR) / 24.0);
                    $hdh[$t] = max(0.0, $hddBase - $temp);
                    $hdhDay[$di] = ($hdhDay[$di] ?? 0.0) + $hdh[$t];
                }
                foreach (self::EV_CHARGING as $w => $ranges) {
                    $in = false;
                    foreach ($ranges as [$a, $b]) if ($min >= $a && $min < $b) { $in = true; break; }
                    $inWin[$w][$t] = $in;
                    if ($in) $winDay[$w][$di] = ($winDay[$w][$di] ?? 0) + 1;
                }
            }
        }
        $hp = []; $ev = array_fill_keys(array_keys(self::EV_CHARGING), []);
        $curveDays = []; $heatDays = [];
        foreach ($day as $t => $di) {
            $mo = (int)$month[$t];
            $n = max(1, $daysIn[$mo]);
            $s = max(0.0, min(1.0, (float)($share[$mo] ?? 0.0)));
            [$heatDay, $restDay] = $known && $sumHdd[$mo] > 0 ? [$s * (float)$hddByDay[$di] / $sumHdd[$mo], (1.0 - $s) / $n] : [0.0, 1.0 / $n];
            $even = 1.0 / $perDay[$di];
            $byCurve = $heatDay > 0.0 && isset($hdh[$t]) && ($hdhDay[$di] ?? 0.0) > 0.0;
            if ($byCurve) $curveDays[$di] = true;
            if ($heatDay > 0.0) $heatDays[$di] = true;
            $hp[$t] = $heatDay * ($byCurve ? $hdh[$t] / $hdhDay[$di] : $even) + $restDay * $even;
            foreach (self::EV_CHARGING as $w => $_) {
                $cnt = $winDay[$w][$di] ?? 0;
                $ev[$w][$t] = ($minute !== null && $cnt > 0 ? ($inWin[$w][$t] ? 1.0 / $cnt : 0.0) : $even) / $n;
            }
        }
        return ['hp' => $hp, 'ev' => $ev, 'by_hdd' => $known, 'curve_days' => count($curveDays), 'heat_days' => count($heatDays)];
    }

    /**
     * Annahmen mit Wert und Herkunft (`measured`, `entered`, `example`, `country`, `settings`).
     *
     * @return list<array<string,mixed>>
     */
    private function assumptions(array $s, ?array $heat, array $power, ?array $pv, string $today, ?array $cap = null): array
    {
        $out = [];
        $add = function (string $key, mixed $value, string $origin, array $extra = []) use (&$out): void {
            $out[] = ['key' => $key, 'value' => $value, 'origin' => $origin] + $extra;
        };
        $rep = $s['heat']['replace'] ?? null;
        if ($rep !== null) {
            $add('efficiency_old', $rep['efficiency_old'] ?? ScenarioDelivery::ASSUMED['efficiency_old'], $rep['efficiency_old'] !== null ? 'entered' : 'example');
            $add('jaz', $rep['jaz'] ?? ScenarioDelivery::ASSUMED['jaz'], $rep['jaz'] !== null ? 'entered' : 'example');
            $add('jaz_months', $heat['shape_source'] ?? 'flat', ($heat['shape_source'] ?? null) === 'measured' ? 'measured' : 'example');
            $field = Registry::current($this->settings)->heatPumpFieldJaz($today);
            if ($field !== null) {
                $src = (string)$field['source'];
                unset($field['source']);
                $add('jaz_field_test', $field, 'country', ['source' => $src]);
            }
        }
        if ($heat !== null) {
            $add('fuel_co2_kg_per_kwh', $heat['co2'] !== null ? round($heat['co2'], 4) : null, 'settings');
        }
        $prices = array_filter(array_column($power['m'], 'unit'), fn($x) => $x !== null);
        $origins = array_values(array_unique(array_filter(array_column($power['m'], 'origin'))));
        // Preise aus dem Vertrag und aus der Eingabe sind beide eingetragen; `from` sagt, woher (contract, entered)
        if ($prices !== []) $add('power_price_ct', round(array_sum($prices) / count($prices) * 100.0, 2), 'entered', ['from' => $origins]);
        $add('power_co2_kg_per_kwh', round(array_sum($power['co2']) / 12, 4), 'settings');
        if ($pv !== null) {
            $feed = array_filter($pv['feed_ct'], fn($x) => $x !== null);
            if ($feed !== [] || $s['pv']['feed_in_ct'] !== null) {
                $add('feed_in_ct', $s['pv']['feed_in_ct'] ?? round(array_sum($feed) / count($feed), 2), 'entered');
            }
            $add('pv_year', $pv['source'], 'measured', ['normal_sun' => $pv['normal']]);
            $add('load_days', $pv['hp_days'], 'example');
            if ($pv['source'] === 'intervals') {
                // Stufe 3 (S3-F1 A) — im Tag: die Wärmepumpe nach dem Tagesgang der Temperatur, das E-Auto im Ladefenster
                if ($rep !== null) {
                    $add('hp_in_day', $pv['curve_days'] > 0 ? 'temperature_curve' : 'even', 'example',
                        ['warmest_hour' => self::WARMEST_HOUR, 'days_with_curve' => $pv['curve_days'], 'heating_days' => $pv['heat_days']]);
                }
                if ($s['power']['ev_km'] > 0) {
                    $add('ev_in_day', $pv['in_day'] ? $s['power']['ev_charging'] : 'even', $s['power']['ev_charging'] === 'night' ? 'example' : 'entered');
                }
            } else {
                // ohne Viertelstunden deckt die Spanne jeden Tagesgang (unten nichts aus der PV, oben so viel, wie eingespeist wird)
                $add('load_in_day', 'range', 'example');
            }
            if ($s['battery']['kwh'] > 0) {
                $add('battery_efficiency', ScenarioPv::BATTERY_EFFICIENCY, 'example');
                if ($pv['source'] === 'intervals') $add('battery_c_rate', ScenarioPv::BATTERY_C_RATE, 'example');
            }
        }
        if ($s['power']['ev_km'] > 0) $add('ev_load', 'even', 'example');
        // Stufe 2 — neue PV: Ertrag und Eigenverbrauch nur aus dem Angebot, die Monate nach der Einstrahlung des Normals
        $new = $s['pv']['new'];
        if ($new !== null) {
            $add('pv_new_yield_kwh', $new['yield_kwh'], 'entered');
            $add('pv_new_months', 'radiation_normal', 'measured');
            $bounds = $new['self_use_pct_low'] === null;
            $add('pv_new_self_use_pct', $bounds ? ['low' => 0.0, 'high' => 100.0] : ['low' => $new['self_use_pct_low'], 'high' => $new['self_use_pct_high']],
                $bounds ? 'example' : 'entered');
            if ($new['feed_in_ct'] !== null) $add('pv_new_feed_in_ct', $new['feed_in_ct'], 'entered');
            $add('pv_new_share_of_load', 'by_demand', 'example');
            // E72 — die verkündete Grenze der Einspeisung aus dem Länderkern (erst nach der Verkündung)
            if ($cap !== null) {
                $add('pv_new_feed_in_cap', $cap['share'], 'country', ['source' => $cap['source'],
                    'applies' => self::capApplies((string)$new['smart_meter'], $new['kwp'], $cap)]);
            }
            if ($pv === null && $s['battery']['kwh'] > 0) $add('battery_efficiency', ScenarioPv::BATTERY_EFFICIENCY, 'example');
        }
        // die Vorgabe gilt als Beispielwert, auch wenn sie mitgeschickt wird (die geprüfte Anfrage trägt sie immer)
        $add('price_change_pct_year', $s['prices']['change_pct_year'], $s['prices']['change_pct_year'] == 0.0 ? 'example' : 'entered');
        // Stufe 3 (S3-F2) — Zins des Kapitalwerts: 3 % ist eine Vorgabe der App (üblicher Kalkulationszins), kein Messwert
        $add('interest_pct', $s['prices']['interest_pct'], $s['prices']['interest_pct'] == self::INTEREST_PCT ? 'example' : 'entered');
        $add('years', $s['years'], $s['years'] === self::YEARS ? 'example' : 'entered');
        return $out;
    }
}
