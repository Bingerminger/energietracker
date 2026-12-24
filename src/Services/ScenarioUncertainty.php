<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Country\Registry;
use Energietracker\Support\LocalizedException;

/**
 * v3.15.0 (K4, E76 R1, E83, Konzept 7b) — „Wie sicher ist das?“ (`POST /api/forecast/scenario/stages/uncertainty`). Liest nur.
 * Keine Optimierung, sondern Fortpflanzung der Unsicherheit für die gewählte Lösung und die drei Vorschläge der Suche,
 * jeweils gegen „heute“ nach Stufe 2 (die Investition zählt gegen Stufe 2, E83). Eingabe ist derselbe Körper wie `/stages`,
 * dazu wahlfrei `uncertainty.sd` (eigene Streuung je Größe, Einheit wie `dims[].sd`).
 *
 * ── Stichproben ─────────────────────────────────────────────────────────
 * Sobol mit Owen-Verwürfelung (Sobol), n = N Punkte, R unabhängige Verwürfelungen, fester Startwert SEED. Dieselben Punkte
 * für alle Varianten; jede Größe hat ihre feste Koordinate (DIMS), auch wenn sie in einem Haus nicht wirkt.
 *
 * ── Schnell genug: Mengen an Stützstellen, Geld je Punkt ─────────────────
 * Preise, Preisentwicklung, Zins und Wartung wirken nur aufs Geld: je Punkt ScenarioMoney::over mit den Gruppen der Variante.
 * Winter, Arbeitszahl und Ertrag wirken auf die Mengen: ScenarioStages::uncertaintyNodes rechnet sie je Variante an den
 * Stützstellen z = −2, −1, 0, 1, 2 (z in Standardabweichungen), dazwischen linear, außen die äußere Strecke verlängert. Die
 * drei Änderungen werden addiert (Wechselwirkungen fehlen, `not_included` quantity_interactions; der Fehler steht im Bericht).
 *
 * ── Die Größen (`dims`) ─────────────────────────────────────────────────
 * Mitte ist immer der Wert der Seite. Normal: `mean` ist die Mitte. Lognormal (Faktoren): `mean` ist der Median (1 = wie
 * die Seite), `sd` die Streuung des Logarithmus, `center` sagt „median“.
 *   power_growth  Preisentwicklung Strom %/Jahr, fuel_growth Brennstoffe samt CO₂ %/Jahr (Heizung des Hauses), über eine
 *                 Normal-Copula korreliert (Korrelation der jährlichen Änderungen, DeWorkshop::PRICE_HISTORY; der CO₂-Preis
 *                 ab 2028 steckt nur über die Geschichte der Gaspreise darin, `not_included`; v3.15.0 (co2w) mit einem CO₂-Szenario
 *                 zählt sein Aufschlag in jedem Punkt als fester Pfad ohne Streuung, die Menge folgt dem Winter). Eine feste Rate je
 *                 Lauf, ihre Streuung τ so geeicht, dass die Summe der Kosten über n Jahre so streut wie bei einem
 *                 Zufallspfad mit der Jahresstreuung σ der Preisgeschichte (Jahr 1 ohne Änderung):
 *                   Var(Σ Pfad) = σ² · Σ_{k<n} k² = σ² (n − 1) n (2n − 1) / 6,  Var(Σ feste Rate) = τ² · (n (n − 1) / 2)²
 *                   → τ = σ · √(2 (2n − 1) / (3 n (n − 1)))   (n = 20: τ = 0,262 σ, 1,17-mal σ ÷ √20)
 *                 Das ist die erste Ordnung; gerechnet wird mit der genauen Varianz des Pfads mit Zinseszins (rateSigma),
 *                 bei Heizöl (σ 25,4 %) 6,90 statt 6,64 Prozentpunkte, sonst wäre die Summe 7 % zu schmal.
 *   jaz           Faktor auf die Güte der Wärmepumpe (die Arbeitszahl folgt ihm), lognormal, σ = ln(max ÷ min) ÷ 4 aus
 *                 dem Feldtest (Spanne zwischen Anlagen, hier als Unsicherheit für ein Haus)
 *   heat          Heizbedarf als Mittel über den Zeitraum: Winter in % gegen das Normal, normal um den Winter der Seite,
 *                 σ = Streuung der Jahressumme der Heizgradtage ÷ ihr Mittel ÷ √Jahre (Klimanormal; Jahre etwa unabhängig)
 *   pv_yield      Ertrag je kWp der neuen PV, normal, σ so, dass das beste Dach (Fraunhofer ISE) das obere Zehntel ist
 *   maintenance   Faktor auf die Wartung, lognormal, σ = MAINTENANCE_SIGMA (Annahme, die Quelle nennt keine Spanne)
 *   interest      Zins des Kredits, normal, σ = (höchster − niedrigster Wert der Bundesbank) ÷ 4, nur bei Kredit
 *
 * ── Die Antwort (fest, K5 baut Kapitel 6 dagegen) ───────────────────────
 *   saving_eur  `money.plus_eur` der Seite: das Plus nach dem Zeitraum der Seite (`money.years`), nach Anschaffung, Rate,
 *               Wartung und Ersatz, gegen „heute“ nach Stufe 2. Perzentile p10 … p90 und Mittel je Lauf, dann über die R
 *               Läufe gemittelt. `err` ist der größte Standardfehler dieser Werte (Streuung der R Läufe ÷ √R), `err_by` je Wert.
 *               Bei Streuung 0 ist jeder Wert genau `money.plus_eur` (auf den Cent).
 *   pays_off    Anteil der Punkte mit `paid_month` gesetzt und Plus > 0 (die Regel der Suche). `lo`/`hi` = Anteil ± 1,96 ×
 *               Standardfehler, in [0, 1].
 *   paid_year   volle Jahre bis „bezahlt“ wie `paid_years` der Seite; `hist` Anteil je Jahr und `beyond` (nach dem Zeitraum
 *               oder nie); `p50` aus dem gemittelten Histogramm, null, wenn mehr als die Hälfte `beyond` ist.
 *   month_eur   Energiekosten im Monat mit der Investition, gemittelt über den Zeitraum (mit Preisentwicklung, ohne Rate und
 *               Wartung); bei 0 %/Jahr und ohne CO₂-Szenario gleich `with_eur_year ÷ 12` der Seite.
 *   fan         je Jahr 0 … Zeitraum die Perzentile der aufgelaufenen Ersparnis (`money.years[].sum_eur`), für den Fächer.
 * Varianten: `chosen` (die Anschaffung der Seite), `smallest` (Suche: smallest oder lowest), `fastest`, `largest` (most).
 * Derselbe Vorschlag unter zwei Schlüsseln steht zweimal mit denselben Zahlen, beim zweiten `same_as`. Nicht rechenbar:
 * `reason_code` und alle Zahlen null.
 * Tornado: je Größe für sich auf Mitte ± 1 Standardabweichung (lognormal: Median · e^±σ), die übrigen in der Mitte, für
 * `tornado_for` (die gewählte Lösung, sonst die erste rechenbare Variante); sortiert nach der Spanne der Ersparnis.
 * `ms` ist die Laufzeit; alles andere ist bei festem Startwert auf das Byte gleich.
 */
final class ScenarioUncertainty
{
    public const FORM = 'stages_uncertainty';
    public const N = 1024;
    public const R = 8;
    public const SEED = 1;
    /**
     * Größen in der Reihenfolge der Sobol-Koordinaten (Koordinate 1 zuerst): die wichtigsten vorn (Notiz W3, Folgerung 4),
     * nach dem Tornado am Gas-Haus mit Wärmepumpe und PV (Fixture answer-heat-pump): Brennstoffe 28.253 €, Arbeitszahl
     * 9.179 €, Ertrag 2.748 €, Strom 1.615 €, Wartung 731 €, Zins 628 €, Heizbedarf 429 € (Spanne der Ersparnis bei ± 1 σ).
     * Damit weicht die Reihenfolge vom Auftrag ab (dort Strom, Brennstoffe, Arbeitszahl, Heizbedarf, Ertrag).
     */
    public const DIMS = ['fuel_growth', 'jaz', 'pv_yield', 'power_growth', 'maintenance', 'interest', 'heat'];
    public const VARIANTS = ['chosen', 'smallest', 'fastest', 'largest'];
    /** Namen der Suche → Schlüssel hier. */
    public const TAGS = ['smallest' => 'smallest', 'lowest' => 'smallest', 'fastest' => 'fastest', 'most' => 'largest'];
    /** Annahme der App: Streuung des Logarithmus der Wartung (ISE nennt 26 €/kWp ohne Spanne). */
    public const MAINTENANCE_SIGMA = 0.30;
    public const QUANTILES = ['p10' => 0.10, 'p25' => 0.25, 'p50' => 0.50, 'p75' => 0.75, 'p90' => 0.90];
    /** Stützstellen in Standardabweichungen (0 ist die Seite). */
    public const NODES_Z = [-2.0, -1.5, -1.0, -0.5, 0.5, 1.0, 1.5, 2.0];
    /** Was die Rechnung nicht enthält (Lead F1, F2): Klimatrend, eigener CO₂-Pfad ab 2028, Wasserpreis, Vergütung (EEG fest), Wechselwirkungen der Mengen. */
    public const NOT_INCLUDED = ['climate_trend', 'co2_path_after_2027', 'water_price', 'feed_in_rate', 'quantity_interactions'];
    /** Obergrenzen einer eigenen Streuung (`uncertainty.sd`), Einheit wie `dims[].sd`. */
    public const SD_MAX = ['power_growth' => 20.0, 'fuel_growth' => 20.0, 'jaz' => 1.0, 'heat' => 50.0, 'pv_yield' => 1000.0, 'maintenance' => 2.0, 'interest' => 10.0];
    private const Z90 = 1.2815515655446004;

    public function __construct(
        private ScenarioStages $stages,
        private SettingsService $settings,
        private ConsumptionService $consumption,
    ) {}

    /**
     * `uncertainty` der Anfrage prüfen (der Rest wie ScenarioStages::normalize).
     *
     * @param array<string,mixed> $in
     * @return array{sd:array<string,float>}
     */
    public static function normalize(array $in): array
    {
        $bad = static function (string $field, mixed $value, string $range): never {
            $v = is_scalar($value) ? (string)$value : (is_array($value) ? '[…]' : '');
            throw new LocalizedException('errors.forecast.paramInvalid', ['param' => $field, 'value' => mb_substr($v, 0, 40), 'range' => $range], "uncertainty $field");
        };
        $u = $in['uncertainty'] ?? [];
        if (!is_array($u) || ($u !== [] && array_is_list($u))) $bad('uncertainty', $u, 'object');
        $sd = $u['sd'] ?? [];
        if (!is_array($sd) || ($sd !== [] && array_is_list($sd))) $bad('uncertainty.sd', $sd, 'object');
        $out = [];
        foreach ($sd as $k => $v) {
            if (!isset(self::SD_MAX[$k])) $bad('uncertainty.sd', $k, implode(', ', self::DIMS));
            $f = is_bool($v) || !is_numeric($v) ? NAN : (float)$v;
            if (!is_finite($f) || $f < 0 || $f > self::SD_MAX[$k]) $bad("uncertainty.sd.$k", $v, '0…' . self::SD_MAX[$k]);
            $out[$k] = $f;
        }
        return ['sd' => $out];
    }

    /**
     * v3.15.0 (k7b) — Stufen, Stützstellen und Stichprobe in einer Rechnung der Werkstatt (ScenarioStages::shared): Haus und
     * Antwort der Stufen nur einmal.
     *
     * @return array<string,mixed>
     */
    public function compute(array $in, ?string $today = null): array
    {
        return $this->stages->shared(fn(): array => $this->computeShared($in, $today));
    }

    /** @return array<string,mixed> */
    private function computeShared(array $in, ?string $today): array
    {
        $t0 = hrtime(true);
        $s = ScenarioStages::normalize($in);
        $day = $today ?? date('Y-m-d');
        $years = (int)$s['money']['years'];
        $head = ['form' => self::FORM, 'as_of' => $day, 'n' => self::N, 'r' => self::R, 'seed' => self::SEED];
        $x = $this->prepare($in, $today);
        if (is_string($x) || $x === null) {
            return $head + ['valid' => false, 'reason_code' => $x, 'ms' => self::ms($t0), 'horizon_years' => $years, 'dims' => [], 'variants' => [],
                            'tornado' => [], 'tornado_for' => null, 'not_included' => self::NOT_INCLUDED];
        }
        ['dims' => $dims, 'list' => $list, 'base' => $base, 'ok' => $ok, 'eval' => $eval, 'centre' => $centre, 'co2' => $co2] = $x;
        $runs = [];
        for ($r = 0; $r < self::R; $r++) {
            $acc = [];
            foreach (Sobol::points(self::N, count(self::DIMS), self::SEED, $r) as $u) {
                $p = self::params($dims, $centre, array_map(Sobol::normalInv(...), $u));
                foreach ($ok as $c) {
                    $m = $eval($c, $p);
                    $acc[$c]['plus'][] = $m['plus_eur'];
                    $acc[$c]['pays'][] = $m['paid_month'] !== null && $m['plus_eur'] > 0.005;
                    $acc[$c]['year'][] = $m['paid_month'] !== null && $m['paid_month'] <= 12 * $years ? intdiv($m['paid_month'], 12) : 'beyond';
                    $w = 0.0; for ($y = 1; $y <= $years; $y++) $w += $m['years'][$y]['with_eur'];
                    $acc[$c]['month'][] = $w / (12 * $years);
                    foreach ($m['years'] as $y => $row) $acc[$c]['fan'][$y][] = $row['sum_eur'];
                }
            }
            foreach ($acc as $c => $a) $runs[$c][] = self::runStats($a);
        }

        // ── Antwort ──
        $out = [];
        foreach ($list as $v) {
            $c = $v['c']; $b = $base[$c];
            $row = ['key' => $v['key'], 'choice' => $v['choice'], 'tags' => $v['tags'], 'same_as' => $v['same_as'], 'reason_code' => $b['reason_code'],
                    'jaz' => isset($b['jaz']) ? round($b['jaz'], 2) : null, 'yield_kwh' => isset($b['yield']) ? round($b['yield'], 1) : null];
            $out[] = $row + ($b['reason_code'] === null ? self::combine($runs[$c]) : ['saving_eur' => null, 'pays_off' => null, 'paid_year' => null, 'month_eur' => null, 'fan' => null]);
        }
        $for = null;
        foreach ($list as $v) if ($base[$v['c']]['reason_code'] === null) { $for = $v; break; }
        $tornado = $for !== null ? $this->tornado($for['c'], $dims, $centre, $eval) : [];
        return $head + ['valid' => true, 'reason_code' => null, 'ms' => self::ms($t0), 'horizon_years' => $years,
            'dims' => array_values(array_map(fn($k) => ['key' => $k] + $dims[$k] + ['coord' => array_search($k, self::DIMS, true) + 1], self::DIMS)),
            'variants' => $out, 'tornado' => $tornado, 'tornado_for' => $for['key'] ?? null, 'not_included' => self::NOT_INCLUDED]
            // v3.15.0 (co2w, E90) — mit CO₂-Szenario rechnet jeder Punkt den festen Pfad der Seite mit (ScenarioMoney, Fahrplan in `f`),
            // ohne Streuung; Preis und Jahr für den Satz unter „nicht enthalten“ (nur mit Szenario, additiv)
            + ($co2 !== null ? ['co2_scenario' => $co2] : []);
    }

    /**
     * Der Fehler der Interpolation (Auftrag K4, für den Bericht und einen Test): an den ersten `$k` Punkten des ersten
     * Laufs je Variante das Plus aus den Stützstellen und aus einer vollen Rechnung (Winter, Güte und Ertrag zugleich gesetzt,
     * ScenarioStages::uncertaintyNodes), dazu die Zeit einer vollen Rechnung.
     *
     * @return array{valid:bool,reason_code:?string,points:list<array{variant:string,z:array<string,float>,interpolated:float,full:float}>,ms_full:float}
     */
    public function interpolationCheck(array $in, int $k = 32, ?string $today = null): array
    {
        return $this->stages->shared(fn(): array => $this->interpolationCheckShared($in, $k, $today));
    }

    /** @return array<string,mixed> */
    private function interpolationCheckShared(array $in, int $k, ?string $today): array
    {
        $x = $this->prepare($in, $today);
        if (is_string($x) || $x === null) return ['valid' => false, 'reason_code' => $x, 'points' => [], 'ms_full' => 0.0];
        ['dims' => $dims, 'list' => $list, 'choices' => $choices, 'base' => $base, 'ok' => $ok, 'eval' => $eval, 'money' => $money, 'centre' => $centre] = $x;
        $pts = array_slice(Sobol::points(max(32, 1 << (int)ceil(log(max(2, $k), 2))), count(self::DIMS), self::SEED, 0), 0, $k);
        $nodes = []; $ps = [];
        foreach ($pts as $u) {
            $p = self::params($dims, $centre, array_map(Sobol::normalInv(...), $u));
            $ps[] = $p;
            $node = [];
            if ($p['zw'] != 0.0) $node['winter_pct'] = $dims['heat']['mean'] + $p['zw'] * $dims['heat']['sd'];
            if ($p['zq'] != 0.0) $node['quality'] = exp($p['zq'] * $dims['jaz']['sd']);
            if ($p['zy'] != 0.0) $node['yield'] = $dims['pv_yield']['mean'] + $p['zy'] * $dims['pv_yield']['sd'];
            $nodes[] = $node + ['only' => $ok];
        }
        $t = hrtime(true);
        $full = $this->stages->uncertaintyNodes($in, $choices, $nodes, $today);
        $ms = (hrtime(true) - $t) / 1e6 / max(1, count($nodes));
        $out = [];
        foreach ($list as $v) {
            $c = $v['c'];
            if ($v['same_as'] !== null || $base[$c]['reason_code'] !== null) continue;
            foreach ($ps as $i => $p) {
                $o = $full['nodes'][$i][$c]['over'] ?? null;
                if ($o === null) continue;
                // dieselben Geldangaben wie die Stichprobe, nur die Mengen aus der vollen Rechnung
                $out[] = ['variant' => $v['key'], 'z' => ['heat' => $p['zw'], 'jaz' => $p['zq'], 'pv_yield' => $p['zy']],
                          'interpolated' => $eval($c, $p)['plus_eur'], 'full' => ScenarioMoney::over($o[0], $o[1], $o[2], $money($c, $p))['plus_eur']];
            }
        }
        return ['valid' => true, 'reason_code' => null, 'points' => $out, 'ms_full' => $ms];
    }

    /**
     * Alles bis auf die Stichprobe: Seite, Varianten, Größen, Stützstellen und die Rechnung je Punkt. Ein Text ist der Grund,
     * warum nichts zu rechnen ist.
     *
     * @return array<string,mixed>|string|null
     */
    private function prepare(array $in, ?string $today): array|string|null
    {
        $own = self::normalize($in);
        $s = ScenarioStages::normalize($in);
        $day = $today ?? date('Y-m-d');
        $years = (int)$s['money']['years'];
        $page = $this->stages->compute($in, $today);
        if (!$page['valid']) return $page['reason_code'] ?? 'not_computable';

        // ── Varianten: die Wahl der Seite und die Vorschläge der Suche, gleiche Technik nur einmal ──
        [$choices, $list] = self::variantsOf($s, $page);
        if ($list === []) return 'nothing_chosen';
        $dims = $this->dims($s, $page, $own['sd'], $day, $years);
        $act = fn(string $k): bool => $dims[$k]['active'] && $dims[$k]['sd'] > 0.0;

        // ── Stützstellen: Basis und Winter für alle, dann Arbeitszahl und Ertrag nur, wo sie wirken ──
        $nodes = [[]];
        if ($act('heat')) foreach (self::NODES_Z as $z) $nodes[] = ['winter_pct' => $dims['heat']['mean'] + $z * $dims['heat']['sd']];
        $a = $this->stages->uncertaintyNodes($in, $choices, $nodes, $today);
        if (!$a['valid']) return $a['reason_code'] ?? 'not_computable';
        $base = []; $interp = [];
        foreach ($choices as $c => $_) {
            $x = $a['nodes'][0][$c] ?? null;   // ohne Zeile: keine Technik gewählt
            if ($x === null || $x['over'] === null) { $base[$c] = ['reason_code' => $x === null ? 'nothing_chosen' : ($x['reason_code'] ?? 'not_computable')]; continue; }
            [$ref, $with, $net, $f] = $x['over'];
            $base[$c] = ['reason_code' => null, 'ref' => $ref, 'with' => $with, 'net' => $net, 'f' => $f, 'jaz' => $x['jaz'], 'yield' => $x['yield'],
                         'page' => ScenarioMoney::over($ref, $with, $net, $f)];
            if ($act('heat')) $interp[$c]['heat'] = self::table($a['nodes'], $c, true);
        }
        $ok = array_keys(array_filter($base, fn($b) => $b['reason_code'] === null));
        $hp = array_values(array_filter($ok, fn($c) => $base[$c]['jaz'] !== null));
        $sun = array_values(array_filter($ok, fn($c) => ($base[$c]['yield'] ?? 0.0) > 0.0));
        $dims['jaz']['active'] = $dims['jaz']['active'] && $hp !== [];
        $dims['pv_yield']['active'] = $dims['pv_yield']['active'] && $sun !== [];
        $dims['maintenance']['active'] = array_filter($ok, fn($c) => $base[$c]['f']['maintenance_eur_year'] > 0.0) !== [];
        $dims['interest']['active'] = $dims['interest']['active'] && array_filter($ok, fn($c) => $base[$c]['page']['loan_eur'] > 0.005) !== [];
        $dims['fuel_growth']['active'] = array_filter($ok, fn($c) => abs($base[$c]['ref']['fuel'] ?? 0.0) + abs($base[$c]['with']['fuel'] ?? 0.0) > 0.005) !== [];
        $dims['power_growth']['active'] = array_filter($ok, fn($c) => abs($base[$c]['ref']['power'] ?? 0.0) + abs($base[$c]['with']['power'] ?? 0.0) > 0.005) !== [];
        $more = [];
        $n = count(self::NODES_Z);
        if ($act('jaz')) foreach (self::NODES_Z as $z) $more[] = ['quality' => exp($z * $dims['jaz']['sd']), 'only' => $hp];
        if ($act('pv_yield')) foreach (self::NODES_Z as $z) $more[] = ['yield' => $dims['pv_yield']['mean'] + $z * $dims['pv_yield']['sd'], 'only' => $sun];
        // Arbeitszahl × Heizbedarf wirken zusammen (Strom der Wärmepumpe = Wärme ÷ Arbeitszahl): vier Ecken bei ± 1
        $cross = $act('jaz') && $act('heat') ? [[-1.0, -1.0], [-1.0, 1.0], [1.0, -1.0], [1.0, 1.0]] : [];
        foreach ($cross as [$zq, $zw]) $more[] = ['quality' => exp($zq * $dims['jaz']['sd']), 'winter_pct' => $dims['heat']['mean'] + $zw * $dims['heat']['sd'], 'only' => $hp];
        if ($more !== []) {
            // die Mitte ist Knoten 0 des ersten Aufrufs (dieselbe Rechnung)
            $b = $this->stages->uncertaintyNodes($in, $choices, $more, $today);
            foreach (['jaz' => $hp, 'pv_yield' => $sun] as $k => $set) {
                if (!$act($k)) continue;
                $from = $k === 'pv_yield' && $act('jaz') ? $n : 0;
                foreach ($set as $c) $interp[$c][$k] = self::table([$a['nodes'][0], ...array_slice($b['nodes'], $from, $n)], $c, false);
            }
            if ($cross !== []) {
                $at = ($act('jaz') ? $n : 0) + ($act('pv_yield') ? $n : 0);
                $sq = $dims['jaz']['sd'];
                $dx = exp(-$sq) - exp($sq);   // Abstand der Ecken in e^(−σ·z), wie lerp()
                foreach ($hp as $c) {
                    $g4 = array_map(fn($i) => $b['nodes'][$at + $i][$c]['over'][1] ?? null, [0, 1, 2, 3]);
                    if (in_array(null, $g4, true)) continue;
                    // gemischte Ableitung: (G(+,+) − G(+,−) − G(−,+) + G(−,−)) ÷ (Δx · Δw)
                    foreach ($g4[0] as $g => $_) $interp[$c]['cross'][$g] = ($g4[3][$g] - $g4[2][$g] - $g4[1][$g] + $g4[0][$g]) / ($dx * 2.0);
                }
            }
        }

        // ── Die Rechnung je Punkt: Mengen aus den Stützstellen, Geld mit ScenarioMoney::over ──
        $centre = ['gp' => $dims['power_growth']['mean'], 'gf' => $dims['fuel_growth']['mean'], 'zq' => 0.0, 'zw' => 0.0, 'zy' => 0.0, 'mf' => 1.0, 'ir' => $dims['interest']['mean']];
        $money = function (int $c, array $p) use ($base, $dims): array {
            $b = $base[$c]; $f = $b['f'];
            $f['growth']['power'] = $p['gp']; $f['growth']['fuel'] = $p['gf'];
            if ($p['mf'] != 1.0) $f['maintenance_eur_year'] *= $p['mf'];
            if ($dims['interest']['active'] && $b['page']['loan_eur'] > 0.005) $f['loan_interest_pct'] = max(0.0, $p['ir']);
            return $f;
        };
        $eval = function (int $c, array $p) use ($base, $interp, $money, $dims): array {
            $b = $base[$c]; $ref = $b['ref']; $with = $b['with'];
            foreach (['heat' => 'zw', 'jaz' => 'zq', 'pv_yield' => 'zy'] as $k => $z) {
                if ($p[$z] == 0.0 || !isset($interp[$c][$k])) continue;
                $sigma = $k === 'jaz' ? $dims['jaz']['sd'] : null;
                foreach (self::lerp($interp[$c][$k]['ref'], $p[$z], $sigma) as $g => $d) $ref[$g] += $d;
                foreach (self::lerp($interp[$c][$k]['with'], $p[$z], $sigma) as $g => $d) $with[$g] += $d;
            }
            if (isset($interp[$c]['cross']) && $p['zq'] != 0.0 && $p['zw'] != 0.0) {
                $u = (exp(-$dims['jaz']['sd'] * $p['zq']) - 1.0) * $p['zw'];
                foreach ($interp[$c]['cross'] as $g => $k) $with[$g] += $k * $u;
            }
            return ScenarioMoney::over($ref, $with, $b['net'], $money($c, $p));
        };
        // nur, wo das Szenario wirkt (Gas oder Heizöl im Haus, Land mit CO₂-Preis); sonst bleibt der bisherige Satz
        $co2 = ($page['co2_scenario']['ct_per_kwh'] ?? []) !== [] ? ['eur_t' => $page['co2_scenario']['eur_t'], 'from' => $page['co2_scenario']['from']] : null;
        return ['dims' => $dims, 'list' => $list, 'choices' => $choices, 'base' => $base, 'ok' => $ok, 'eval' => $eval, 'money' => $money, 'centre' => $centre, 'co2' => $co2];
    }

    /**
     * Eichung der festen Rate auf einen Zufallspfad (Lead F2): τ = σ · rateFactor(n), so dass die Summe der Kosten über n
     * Jahre (Jahr 1 ohne Änderung) gleich streut: Var(Σ Pfad) = σ² (n − 1) n (2n − 1) / 6, Var(Σ feste Rate) = τ² (n (n − 1) / 2)².
     * n = 20: 0,2616 (σ ÷ √20 wäre 0,2236, also 1,17-mal so viel).
     */
    public static function rateFactor(int $years): float
    {
        return $years > 1 ? sqrt(2.0 * (2 * $years - 1) / (3.0 * $years * ($years - 1))) : 1.0;
    }

    /**
     * Die Eichung genau statt in erster Ordnung (rateFactor gilt für kleine σ; bei Heizöl, σ 25 %, wäre die Summe 7 % zu
     * schmal): τ so, dass die Varianz der Summe über n Jahre gleich ist, ohne Drift gerechnet.
     *   Zufallspfad, P_a = e^(σ·(ε₁ + … + ε_a)), a = 0 … n − 1:  E[P_a] = e^(aσ²/2), E[P_a P_b] = e^((3·min + max)·σ²/2)
     *   feste Rate, (1 + g)^k mit g ~ N(0, τ²):  E[(1 + g)^m] = Σ_{i gerade} C(m, i) · τ^i · (i − 1)!!
     * Bisektion auf τ (die Varianz wächst mit τ). σ und τ in Prozent je Jahr.
     */
    public static function rateSigma(float $sigmaPct, int $years): float
    {
        if ($years < 2 || $sigmaPct <= 0.0) return $sigmaPct;
        $s2 = ($sigmaPct / 100) ** 2;
        $mean = 0.0; $sq = 0.0;
        for ($a = 0; $a < $years; $a++) {
            $mean += exp($a * $s2 / 2);
            for ($b = 0; $b < $years; $b++) $sq += exp((3 * min($a, $b) + max($a, $b)) * $s2 / 2);
        }
        $target = $sq - $mean * $mean;
        $fixed = function (float $t) use ($years): float {
            $mom = [];   // E[(1 + g)^m]
            for ($m = 0; $m <= 2 * ($years - 1); $m++) {
                $e = 0.0; $c = 1.0; $df = 1.0;
                for ($i = 0; $i <= $m; $i++) {
                    if ($i > 0) $c *= ($m - $i + 1) / $i;
                    if ($i % 2 === 1) continue;
                    if ($i >= 2) $df *= $i - 1;
                    $e += $c * $t ** $i * $df;
                }
                $mom[$m] = $e;
            }
            $mean = 0.0; $sq = 0.0;
            for ($j = 0; $j < $years; $j++) { $mean += $mom[$j]; for ($k = 0; $k < $years; $k++) $sq += $mom[$j + $k]; }
            return $sq - $mean * $mean;
        };
        $lo = 0.0; $hi = 3.0 * $sigmaPct / 100;
        for ($i = 0; $i < 60; $i++) { $mid = ($lo + $hi) / 2; if ($fixed($mid) < $target) $lo = $mid; else $hi = $mid; }
        return 100 * ($lo + $hi) / 2;
    }

    /**
     * Parameter eines Punkts aus z (Standardnormal, Reihenfolge DIMS). Brennstoffe und Strom über eine Normal-Copula
     * (Cholesky): der Brennstoff auf seiner Koordinate, der Strom aus ihr und seiner eigenen,
     *   g_Brennstoff = μ_B + τ_B · z_B,  g_Strom = μ_S + τ_S · (ρ · z_B + √(1 − ρ²) · z_S).
     * Eine Größe, die nicht wirkt, bleibt in der Mitte.
     *
     * @param list<float> $z
     * @return array<string,float>
     */
    public static function params(array $dims, array $centre, array $z): array
    {
        $q = array_combine(self::DIMS, $z);
        $on = fn(string $k): bool => $dims[$k]['active'] && $dims[$k]['sd'] > 0.0;
        // die Copula unabhängig davon, ob der Brennstoff bei diesen Varianten wirkt: Dieselbe Wahl hat mit und ohne Suche
        // dieselben Zahlen (Seite und Bericht, Konzept 10)
        $rho = $dims['fuel_growth']['sd'] > 0.0 ? (float)($dims['power_growth']['corr']['rho'] ?? 0.0) : 0.0;
        $p = $centre;
        if ($on('fuel_growth')) $p['gf'] += $dims['fuel_growth']['sd'] * $q['fuel_growth'];
        if ($on('power_growth')) $p['gp'] += $dims['power_growth']['sd'] * ($rho * $q['fuel_growth'] + sqrt(1.0 - $rho * $rho) * $q['power_growth']);
        if ($on('jaz')) $p['zq'] = $q['jaz'];
        if ($on('heat')) $p['zw'] = $q['heat'];
        if ($on('pv_yield')) $p['zy'] = $q['pv_yield'];
        if ($on('maintenance')) $p['mf'] = exp($dims['maintenance']['sd'] * $q['maintenance']);
        if ($on('interest')) $p['ir'] += $dims['interest']['sd'] * $q['interest'];
        return $p;
    }

    private static function ms(int $t0): int
    {
        return (int)round((hrtime(true) - $t0) / 1e6);
    }

    /**
     * Varianten und die Auswahlen dahinter (gleiche Technik nur einmal). Eine Auswahl hat die Form der Suche (`choice`),
     * gerechnet wird mit der Anfrage, in der nur die Technik ersetzt ist; neue Felder der Suche gehen unverändert durch.
     *
     * @return array{0:list<array<string,mixed>>,1:list<array{key:string,c:int,choice:array<string,mixed>,tags:?list<string>,same_as:?string}>}
     */
    private static function variantsOf(array $s, array $page): array
    {
        $inv = $s['invest'];
        $choices = []; $ids = []; $found = [];
        $take = function (string $key, array $choice, ?array $tags) use ($inv, &$choices, &$ids, &$found): void {
            if (isset($found[$key])) return;
            $plug = !empty($choice['plug']);
            $tech = array_replace($inv, array_diff_key($choice, ['roof' => 1, 'plug' => 1]), [
                'roof' => (bool)($choice['roof'] ?? false), 'roof_heat_pct' => !empty($choice['roof']) ? $inv['roof_heat_pct'] : 0.0,
                'plug_kwp' => $plug ? ((float)$inv['plug_kwp'] > 0 ? $inv['plug_kwp'] : HomeSolar::PLUG_KWP) : 0.0]);
            $id = json_encode($choice);
            if (!isset($ids[$id])) { $ids[$id] = count($choices); $choices[] = $tech; }
            $found[$key] = ['key' => $key, 'c' => $ids[$id], 'choice' => $choice, 'tags' => $tags];
        };
        if ($page['money'] !== null) {
            $t = $inv['heating'];
            $take('chosen', ['heating' => $t, 'hybrid_mode' => $t === 'hybrid' ? $inv['hybrid_mode'] : null, 'surface_new' => $inv['surface_new'],
                'roof' => $inv['roof'] || $inv['roof_heat_pct'] > 0, 'pv_kwp' => (float)$inv['pv_kwp'], 'battery_kwh' => (float)$inv['battery_kwh'], 'plug' => $inv['plug_kwp'] > 0], null);
        }
        foreach ($page['search']['proposals'] ?? [] as $p) foreach ($p['tags'] as $tag) if (isset(self::TAGS[$tag])) $take(self::TAGS[$tag], $p['choice'], $p['tags']);
        $list = []; $seen = [];
        foreach (self::VARIANTS as $k) {
            if (!isset($found[$k])) continue;
            $v = $found[$k];
            $list[] = $v + ['same_as' => $seen[$v['c']] ?? null];
            $seen[$v['c']] ??= $k;
        }
        return [$choices, $list];
    }

    /**
     * Die Größen mit Mitte, Streuung und Herkunft. `active` sagt vorläufig, ob es die Größe hier gibt; compute() schärft es
     * an den Varianten nach.
     *
     * @param array<string,float> $sd eigene Streuungen
     * @return array<string,array<string,mixed>>
     */
    private function dims(array $s, array $page, array $sd, string $day, int $years): array
    {
        $country = Registry::current($this->settings);
        $wd = $country->workshopData($day);
        $src = $wd['sources'] ?? [];
        $origin = function (string $kind, ?string $basis, ?string $source, ?array $detail = null, bool $derived = false) use ($src): array {
            $q = $source !== null ? ($src[$source] ?? null) : null;
            return ['origin' => $kind, 'basis' => $basis, 'source' => $source, 'source_name' => $q['name'] ?? null, 'source_url' => $q['url'] ?? null,
                    'as_of' => $q['as_of'] ?? null, 'checked_on' => $q['checked_on'] ?? null, 'source_status' => $q['status'] ?? null, 'derived' => $derived, 'detail' => $detail];
        };
        $d = [];
        $put = function (string $k, string $dist, float $mean, ?float $sigma, string $unit, array $origin, bool $active, array $more = []) use (&$d, $sd): void {
            $own = $sd[$k] ?? null;
            $d[$k] = ['dist' => $dist, 'mean' => round($mean, 4), 'sd' => round($own ?? $sigma ?? 0.0, 4), 'unit' => $unit, 'center' => $dist === 'lognormal' ? 'median' : 'mean',
                      'active' => $active && ($own ?? $sigma) !== null, 'origin' => $own !== null ? ['origin' => 'entered'] + array_fill_keys(array_keys($origin), null) + ['derived' => false] : $origin] + $more;
            if ($own === null && $sigma === null) $d[$k]['origin']['origin'] = 'open';
        };
        // ── Preise: Zufallspfad geeicht auf eine feste Rate (Lead F2) ──
        $ph = $wd['PRICE_HISTORY'] ?? null;
        $heat = null;
        foreach ($page['carriers'] as $c) if ($c['role'] === 'heat') { $heat = $c['utility']; break; }
        $fuel = $ph !== null && isset($ph['sigma_year_pct'][$heat ?? '']) ? $heat : 'gas';
        $sig = fn(?string $u) => $ph !== null && $u !== null && isset($ph['sigma_year_pct'][$u]) ? round(self::rateSigma((float)$ph['sigma_year_pct'][$u], $years), 4) : null;
        $pd = fn(string $u) => $ph !== null ? ['sigma_year_pct' => (float)$ph['sigma_year_pct'][$u], 'years' => $ph['years'][$u] ?? null, 'horizon_years' => $years,
                                               'calibration' => round(self::rateSigma((float)$ph['sigma_year_pct'][$u], $years) / (float)$ph['sigma_year_pct'][$u], 4), 'carrier' => $u] : null;
        $rho = $ph !== null ? (float)($ph['rho_power'][$fuel] ?? 0.0) : 0.0;
        $put('power_growth', 'normal', (float)$s['money']['power_pct_year'], $sig('strom'), 'pct_year', $origin('source', 'price_history_random_walk', $ph['source'] ?? null, $pd('strom'), true), true,
             ['corr' => ['with' => 'fuel_growth', 'rho' => $rho, 'method' => 'normal_copula']]);
        // v3.15.0 (K3b, Befund Lead) — additiv `carrier`: die Preisreihe der ersten Heizung des Hauses; Seite und Bericht nennen sie
        $put('fuel_growth', 'normal', (float)$s['money']['fuel_pct_year'], $sig($fuel), 'pct_year', $origin('source', 'price_history_random_walk', $ph['source'] ?? null, $pd($fuel), true), true,
             ['carrier' => $fuel]);
        // ── Arbeitszahl: Spanne des Feldtests als ± 2 Standardabweichungen des Logarithmus ──
        $field = $country->heatPumpFieldJaz($day);
        $put('jaz', 'lognormal', 1.0, $field !== null && $field['min'] > 0 ? log((float)$field['max'] / (float)$field['min']) / 4.0 : null, 'factor',
             $origin('assumption', 'field_test_range_as_4_sd', $field['source'] ?? null, $field !== null ? ['min' => (float)$field['min'], 'max' => (float)$field['max'], 'mean' => (float)$field['mean'], 'systems' => (int)$field['systems']] : null), true);
        // ── Heizbedarf: Mittel über den Zeitraum (Lead F1) ──
        $limit = (float)($page['heating']['limit_c'] ?? $this->settings->get('hdd_base_temp', 15.0));
        $normal = array_sum(array_map(fn($x) => (float)$x['mean'], $this->consumption->hddNormals($limit)));
        $ysd = $this->consumption->hddNormalYearSd($limit);
        $one = $ysd !== null && $normal > 0 ? 100.0 * $ysd / $normal : null;
        $put('heat', 'normal', (float)($page['weather']['heat_pct'] ?? 0.0), $one !== null ? $one / sqrt(max(1, $years)) : null, 'pct',
             $origin('house', 'climate_normal_mean_over_horizon', null, $one !== null ? ['year_sd_pct' => round($one, 2), 'limit_c' => $limit, 'horizon_years' => $years] : null, true),
             ($page['weather']['options'] ?? null) !== null);
        // ── Ertrag: bestes Dach (Fraunhofer ISE) als oberes Zehntel ──
        $row = array_column($page['values'], null, 'key')['pv_yield_per_kwp'] ?? null;
        $y = $row['used'] ?? null; $sugg = $row['value'] ?? null; $best = $row['high'] ?? null;
        $rel = $sugg !== null && $best !== null && $sugg > 0 && $best > $sugg ? ($best / $sugg - 1.0) / self::Z90 : null;
        $put('pv_yield', 'normal', (float)($y ?? 0.0), $rel !== null && $y !== null ? $rel * (float)$y : null, 'kwh_per_kwp',
             $origin('assumption', 'best_roof_as_p90', $row['source'] ?? null, $best !== null ? ['best_kwh_per_kwp' => (float)$best, 'suggested_kwh_per_kwp' => $sugg] : null), $y !== null);
        // ── Wartung und Zins ──
        $put('maintenance', 'lognormal', 1.0, self::MAINTENANCE_SIGMA, 'factor', $origin('assumption', 'app', null), true);
        $li = $wd['LOAN_INTEREST_PCT'] ?? null;
        $used = array_column($page['values'], null, 'key')['loan_interest_pct']['used'] ?? null;
        $put('interest', 'normal', (float)($used ?? 0.0), $li !== null ? ((float)$li['high'] - (float)$li['low']) / 4.0 : null, 'pct',
             $origin('source', 'range_as_4_sd', $li['source'] ?? null, $li !== null ? ['low' => (float)$li['low'], 'high' => (float)$li['high'], 'period' => (string)$li['period']] : null), $used !== null);
        return $d;
    }

    /**
     * Werte einer Auswahl an den Stützstellen in der Reihenfolge z = −2, −1, 0, 1, 2 (Knoten 0 ist die Seite, dann
     * NODES_Z). `ref` nur beim Winter (Arbeitszahl und Ertrag ändern nur die neue Technik).
     *
     * @param list<array<int,array<string,mixed>>> $nodes
     * @return array{ref:list<array<string,float>>,with:list<array<string,float>>}
     */
    private static function table(array $nodes, int $c, bool $withRef): array
    {
        // Knoten 0 ist die Mitte, dann NODES_Z aufsteigend: in die Reihenfolge von zs()
        $neg = count(array_filter(self::NODES_Z, fn($z) => $z < 0));
        $at = [...range(1, $neg), 0, ...range($neg + 1, count(self::NODES_Z))];
        $out = ['ref' => [], 'with' => []];
        foreach ($at as $i) {
            $o = $nodes[$i][$c]['over'] ?? $nodes[0][$c]['over'];
            $out['ref'][] = $withRef ? $o[0] : $nodes[0][$c]['over'][0];
            $out['with'][] = $o[1];
        }
        return $out;
    }

    /**
     * Änderung gegen die Mitte bei z (Standardabweichungen), linear zwischen den Stützstellen −2 … 2, außen verlängert.
     * Mit `$sigma` linear in e^(−σ·z) statt in z: Bei der Arbeitszahl ist der Strom der Wärmepumpe proportional zu
     * 1 ÷ Arbeitszahl, also gerade in dieser Größe (linear in z überschätzte die Kosten, gemessen im Bericht).
     *
     * @param list<array<string,float>> $t Werte bei z = −2, −1, 0, 1, 2
     * @return array<string,float>
     */
    private static function lerp(array $t, float $z, ?float $sigma = null): array
    {
        $zs = self::zs();
        $k = 0;
        while ($k < count($zs) - 2 && $z > $zs[$k + 1]) $k++;
        $x = fn(float $v): float => $sigma === null ? $v : exp(-$sigma * $v);
        $w = ($x($z) - $x($zs[$k])) / ($x($zs[$k + 1]) - $x($zs[$k]));
        $mid = $t[array_search(0.0, $zs, true)];
        $out = [];
        foreach ($mid as $g => $m) $out[$g] = $t[$k][$g] + $w * ($t[$k + 1][$g] - $t[$k][$g]) - $m;
        return $out;
    }

    /** Alle Stützstellen in z, aufsteigend, mit der Mitte 0. @return list<float> */
    private static function zs(): array
    {
        $z = [...self::NODES_Z, 0.0];
        sort($z);
        return $z;
    }

    /** Quantil nach Hyndman und Fan, Typ 7 (linear zwischen den Rängen), sortierte Liste. */
    public static function quantile(array $sorted, float $p): float
    {
        $h = (count($sorted) - 1) * $p; $lo = (int)floor($h);
        return $lo + 1 < count($sorted) ? $sorted[$lo] + ($h - $lo) * ($sorted[$lo + 1] - $sorted[$lo]) : $sorted[$lo];
    }

    /** Kennzahlen eines Laufs. @return array<string,mixed> */
    private static function runStats(array $x): array
    {
        $n = count($x['plus']);
        sort($x['plus']); sort($x['month']);
        $q = fn(array $l) => array_map(fn($p) => self::quantile($l, $p), self::QUANTILES);
        $hist = [];
        foreach ($x['year'] as $y) $hist[(string)$y] = ($hist[(string)$y] ?? 0) + 1;
        $fan = [];
        foreach ($x['fan'] as $y => $l) { sort($l); $fan[$y] = $q($l); }
        return ['saving' => $q($x['plus']) + ['mean' => array_sum($x['plus']) / $n], 'share' => count(array_filter($x['pays'])) / $n,
                'hist' => array_map(fn($k) => $k / $n, $hist), 'month' => $q($x['month']), 'fan' => $fan];
    }

    /** Mittel über die Läufe; bei gleichen Werten genau dieser Wert. */
    private static function avg(array $l): float
    {
        return min($l) === max($l) ? $l[0] : array_sum($l) / count($l);
    }

    /** Standardfehler des Mittels der Läufe. */
    private static function se(array $l): float
    {
        $n = count($l);
        if ($n < 2) return 0.0;
        $m = array_sum($l) / $n; $v = 0.0;
        foreach ($l as $x) $v += ($x - $m) ** 2;
        return sqrt($v / ($n - 1) / $n);
    }

    /** Die R Läufe einer Variante zur Antwort. @param list<array<string,mixed>> $runs @return array<string,mixed> */
    private static function combine(array $runs): array
    {
        $col = fn(string $a, string $b) => array_map(fn($r) => $r[$a][$b], $runs);
        $saving = []; $errBy = [];
        foreach ([...array_keys(self::QUANTILES), 'mean'] as $k) { $saving[$k] = round(self::avg($col('saving', $k)), 2); $errBy[$k] = round(self::se($col('saving', $k)), 2); }
        $shares = array_map(fn($r) => $r['share'], $runs);
        $share = self::avg($shares); $se = self::se($shares);
        $keys = [];
        foreach ($runs as $r) foreach (array_keys($r['hist']) as $k) $keys[(string)$k] = true;
        $num = array_filter(array_keys($keys), fn($k) => $k !== 'beyond');
        sort($num);
        $hist = [];
        foreach ([...$num, 'beyond'] as $k) $hist[(string)$k] = round(self::avg(array_map(fn($r) => $r['hist'][(string)$k] ?? 0.0, $runs)), 4);
        $cum = 0.0; $p50 = null;
        foreach ($num as $k) { $cum += $hist[(string)$k]; if ($cum >= 0.5 - 1e-9) { $p50 = (int)$k; break; } }
        $month = [];
        foreach (['p10', 'p50', 'p90'] as $k) $month[$k] = round(self::avg($col('month', $k)), 2);
        $fan = [];
        foreach (array_keys($runs[0]['fan']) as $y) {
            $row = ['year' => (int)$y];
            foreach (array_keys(self::QUANTILES) as $k) $row[$k] = round(self::avg(array_map(fn($r) => $r['fan'][$y][$k], $runs)), 2);
            $fan[] = $row;
        }
        return ['saving_eur' => $saving + ['err' => max($errBy), 'err_by' => $errBy],
                'pays_off' => ['share' => round($share, 4), 'lo' => round(max(0.0, $share - 1.96 * $se), 4), 'hi' => round(min(1.0, $share + 1.96 * $se), 4)],
                'paid_year' => ['p50' => $p50, 'hist' => $hist], 'month_eur' => $month, 'fan' => $fan];
    }

    /**
     * Tornado: je Größe für sich auf Mitte ± 1 Standardabweichung, die übrigen in der Mitte.
     *
     * @param array<string,array<string,mixed>> $dims
     * @return list<array<string,mixed>>
     */
    private function tornado(int $c, array $dims, array $centre, \Closure $eval): array
    {
        $out = [];
        foreach (self::DIMS as $k) {
            $d = $dims[$k];
            if (!$d['active'] || $d['sd'] <= 0.0) continue;
            $at = []; $eur = [];
            foreach ([-1.0, 1.0] as $z) {
                $p = $centre;
                // Wert der Größe (Einheit wie dims[].sd) und der Parameter der Rechnung
                $v = $d['dist'] === 'lognormal' ? exp($z * $d['sd']) : $d['mean'] + $z * $d['sd'];
                switch ($k) {
                    case 'power_growth': $p['gp'] = $v; break;
                    case 'fuel_growth': $p['gf'] = $v; break;
                    case 'jaz': $p['zq'] = $z; break;
                    case 'heat': $p['zw'] = $z; break;
                    case 'pv_yield': $p['zy'] = $z; break;
                    case 'maintenance': $p['mf'] = $v; break;
                    case 'interest': $p['ir'] = $v; break;
                }
                $at[] = round($v, 4);
                $eur[] = round($eval($c, $p)['plus_eur'], 2);
            }
            $out[] = ['key' => $k, 'low' => ['at' => $at[0], 'saving_eur' => $eur[0]], 'high' => ['at' => $at[1], 'saving_eur' => $eur[1]], 'span_eur' => round(abs($eur[1] - $eur[0]), 2)];
        }
        usort($out, fn($a, $b) => $b['span_eur'] <=> $a['span_eur']);
        return $out;
    }
}
