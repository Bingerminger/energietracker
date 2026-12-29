<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;

/**
 * v3.3.0 (F1021) — Flexibilität bewerten: Was hat das Verschieben gebracht?
 *
 * Gesteuert wird außerhalb (evcc, Home Assistant, der Speicher selbst); hier
 * wird nachgerechnet, mit Verbrauch und Börsenpreis je Viertelstunde
 * (IntervalService). Gerechnet wird nur über Viertelstunden, für die beides
 * vorliegt; die Abdeckung steht dabei.
 *
 *   meters    je Stromzähler mit Viertelstunden und Monat: kWh, davon in
 *             günstigen Viertelstunden (Preis unter dem Monatsmittel) und bei
 *             negativem Preis; eigener Durchschnittspreis (nach Verbrauch
 *             gewichtet) gegen das Börsenmittel, Profilfaktor = eigener ÷
 *             Börsenmittel (unter 1: mehr in günstigen Zeiten), Vorteil =
 *             (Börsenmittel − eigener) × kWh — nur der Börsenanteil, ohne
 *             Steuern, Umlagen und Netzentgelte.
 *   battery   Speicher (Zähler mit Rolle Laden/Entladen): geladen zu welchem
 *             Börsenpreis, entladen zu welchem — der Wert der Verschiebung.
 *   module3   § 14a Modul 3: zeitvariables Netzentgelt aus den Zeitfenstern am
 *             Vertrag (`grid_tou`) — Ersparnis gegen den Standardtarif.
 *
 * weightedSpot() liefert den Dynamik-Check mit eigenem Lastgang: je Monat das
 * nach Verbrauch gewichtete Börsenmittel statt des einfachen Monatsmittels.
 * v3.15.1 (#135) — Lastgang ist der Verbrauch, den der Vertrag des Ziels rechnet
 * (billedSeries()): ohne Subzähler mit eigenem Vertrag, bei einer Gruppe die
 * Summe ihrer Zählwerke. Bis v3.15.0 meinte die Menge den Rest und der
 * Börsenpreis das ganze Haus.
 */
final class FlexibilityService
{
    /** Stromrollen, deren Verbrauch sich verschieben lässt (Speicher: eigene Karte, Zähler bei PV-Erzeugung). */
    public const CONTROLLABLE = ['ev_charger', 'heat_pump'];
    /** Ab dieser Abdeckung (Viertelstunden mit Verbrauch und Preis) gilt ein Monat. */
    public const MIN_COVERAGE = 0.9;

    public function __construct(
        private IntervalService $intervals,
        private MeterService $meters,
        private ContractService $contracts,
        private ?ConsumptionService $consumption = null,   // v3.15.1 (#135) — Subzähler mit eigenem Vertrag
    ) {}

    /** @return array<string,mixed> */
    public function analyze(int $year): array
    {
        $prices = $this->intervals->prices($year);
        $clock = $this->intervals->localClock($year);
        $n = $this->intervals->slots($year);
        $priceFilled = $prices === null ? 0 : count(array_filter($prices, fn($v) => $v !== null));
        $out = [
            'year' => $year,
            'prices' => ['available' => $prices !== null, 'coverage' => $n > 0 ? round($priceFilled / $n, 4) : 0.0, 'area' => IntervalService::AREA],
            'meters' => [], 'battery' => null, 'module3' => [],
        ];
        // v3.15.0 (b4c, #88, additiv, nur wenn gesetzt) — Tage des Jahres mit Preisen aus der Ausweichquelle Energy-Charts:
        // Seite und Jahresbericht nennen dann beide Quellen
        $ecDays = count((array)($this->intervals->priceSourceDays($year)[MarketPriceService::SOURCE_ENERGY_CHARTS] ?? []));
        if ($ecDays > 0) $out['prices']['energy_charts_days'] = $ecDays;
        $meters = $this->meters->list('strom');
        $series = [];
        foreach ($meters as $m) {
            $e = $this->intervals->energy('strom', (string)$m['id'], $year);
            if ($e !== null) $series[(string)$m['id']] = $e;
        }
        $monthMean = $prices !== null ? $this->monthMeans($prices, $clock['month']) : [];

        foreach ($meters as $m) {
            $id = (string)$m['id'];
            if (!isset($series[$id])) continue;
            $role = Utilities::roleOf('strom', $m);
            $row = ['meter_id' => $id, 'name' => (string)($m['name'] ?? $id), 'role' => $role,
                    'controllable' => in_array($role, self::CONTROLLABLE, true),
                    'coverage' => round(count(array_filter($series[$id], fn($v) => $v !== null)) / max(1, $n), 4),
                    'months' => [], 'total' => null];
            if ($prices !== null) [$row['months'], $row['total']] = $this->shift($series[$id], $prices, $clock['month'], $monthMean);
            $out['meters'][] = $row;

            // § 14a Modul 3 — Zeitfenster am Vertrag dieses Zählers
            $m3 = $this->module3($id, $series[$id], $clock, $year);
            if ($m3 !== null) $out['module3'][] = ['meter_id' => $id, 'name' => $row['name']] + $m3;
        }

        // Speicher: Laden und Entladen als zwei Zähler bei PV-Erzeugung (Rollen wie F1015)
        $charge = $discharge = null;
        foreach (Utilities::exists('pv_erzeugung') ? $this->meters->list('pv_erzeugung') : [] as $m) {
            $role = Utilities::roleOf('pv_erzeugung', $m);
            $e = $this->intervals->energy('pv_erzeugung', (string)$m['id'], $year);
            if ($e === null) continue;
            if ($role === 'battery_charge') $charge = $e;
            if ($role === 'battery_discharge') $discharge = $e;
        }
        if ($prices !== null && $charge !== null && $discharge !== null) {
            $out['battery'] = $this->battery($charge, $discharge, $prices, $clock['month']);
        }
        return $out;
    }

    /**
     * Börsenmittel je Monat, nach eigenem Verbrauch gewichtet, für Monate mit
     * ausreichender Abdeckung (Dynamik-Check mit echtem Lastgang).
     *
     * @return array<string,float> JJJJ-MM → ct/kWh (ohne Steuern)
     */
    public function weightedSpot(string $utility, string $meterId, string $fromYm, string $toYm): array
    {
        $out = [];
        for ($y = (int)substr($fromYm, 0, 4); $y <= (int)substr($toYm, 0, 4); $y++) {
            $e = $this->billedSeries($utility, $meterId, $y);
            $p = $this->intervals->prices($y);
            if ($e === null || $p === null) continue;
            $month = $this->intervals->localClock($y)['month'];
            $slots = array_count_values($month);
            $acc = [];
            foreach ($month as $i => $mo) {
                if ($e[$i] === null || $p[$i] === null) continue;
                $acc[$mo]['e'] = ($acc[$mo]['e'] ?? 0.0) + $e[$i];
                $acc[$mo]['ep'] = ($acc[$mo]['ep'] ?? 0.0) + $e[$i] * $p[$i];
                $acc[$mo]['n'] = ($acc[$mo]['n'] ?? 0) + 1;
            }
            foreach ($acc as $mo => $a) {
                $ym = sprintf('%04d-%02d', $y, $mo);
                if ($ym < $fromYm || $ym > $toYm || $a['e'] <= 0) continue;
                if ($a['n'] / $slots[$mo] < self::MIN_COVERAGE) continue;
                $out[$ym] = round($a['ep'] / $a['e'], 4);
            }
        }
        return $out;
    }

    /**
     * v3.15.0 (B4, E56) — je Monat, was „Lohnt sich ein dynamischer Tarif?“ über die Viertelstunden wissen muss: Anteil
     * der Viertelstunden mit eigenem Verbrauch (`energy_coverage`), mit Preis (`price_coverage`), mit beidem (`coverage`)
     * und das einfache Börsenmittel über alle Viertelstunden mit Preis (`mean_ct`, Grundlage des Profilfaktors). Den nach
     * Verbrauch gewichteten Preis liefert weiter weightedSpot() (eine Rechnung für Rückblick und Karte).
     *
     * @return array<string, array{energy_coverage: float, price_coverage: float, coverage: float, mean_ct: ?float}>
     */
    public function monthCoverage(string $utility, string $meterId, string $fromYm, string $toYm): array
    {
        $out = [];
        for ($y = (int)substr($fromYm, 0, 4); $y <= (int)substr($toYm, 0, 4); $y++) {
            $e = $this->billedSeries($utility, $meterId, $y);
            if ($e === null) continue;
            $p = $this->intervals->prices($y);
            $month = $this->intervals->localClock($y)['month'];
            $acc = [];
            foreach ($month as $i => $mo) {
                $a = &$acc[$mo];
                $a ??= ['slots' => 0, 'e' => 0, 'p' => 0, 'both' => 0, 'sum' => 0.0];
                $a['slots']++;
                $hasE = $e[$i] !== null;
                $hasP = $p !== null && $p[$i] !== null;
                if ($hasE) $a['e']++;
                if ($hasP) { $a['p']++; $a['sum'] += $p[$i]; }
                if ($hasE && $hasP) $a['both']++;
                unset($a);
            }
            foreach ($acc as $mo => $a) {
                $ym = sprintf('%04d-%02d', $y, $mo);
                if ($ym < $fromYm || $ym > $toYm || $a['e'] === 0) continue;
                $out[$ym] = ['energy_coverage' => round($a['e'] / $a['slots'], 4), 'price_coverage' => round($a['p'] / $a['slots'], 4),
                             'coverage' => round($a['both'] / $a['slots'], 4), 'mean_ct' => $a['p'] > 0 ? round($a['sum'] / $a['p'], 4) : null];
            }
        }
        return $out;
    }

    /**
     * v3.15.0 (B4, E80) — Börsenpreis eines Monats unter zwei benannten Lastformen, für Haushalte ohne eigene
     * Viertelstunden: „gleichmäßig“ (jede Viertelstunde gleich viel, einfaches Mittel) und „abends doppelt“ (Viertelstunden
     * mit Ortszeit von `$fromMinute` bis vor `$toMinute` zählen `$weight`-fach). Je Monat des Zeitraums die Abdeckung mit
     * Preisen (`coverage`); die Preise nur ab MIN_COVERAGE. Selbst gewählte Formen, kein Standardlastprofil (Lektion 98).
     *
     * @return array<string, array{coverage: float, flat_ct: ?float, evening_ct: ?float}>
     */
    public function shapePrices(string $fromYm, string $toYm, int $fromMinute, int $toMinute, float $weight): array
    {
        $out = [];
        for ($y = (int)substr($fromYm, 0, 4); $y <= (int)substr($toYm, 0, 4); $y++) {
            $p = $this->intervals->prices($y);
            $clock = $p === null ? null : $this->intervals->localClock($y);
            $acc = [];
            if ($clock !== null) {
                foreach ($clock['month'] as $i => $mo) {
                    $a = &$acc[$mo];
                    $a ??= ['slots' => 0, 'n' => 0, 'sum' => 0.0, 'w' => 0.0, 'wsum' => 0.0];
                    $a['slots']++;
                    if ($p[$i] !== null) {
                        $w = $clock['minute'][$i] >= $fromMinute && $clock['minute'][$i] < $toMinute ? $weight : 1.0;
                        $a['n']++; $a['sum'] += $p[$i]; $a['w'] += $w; $a['wsum'] += $w * $p[$i];
                    }
                    unset($a);
                }
            }
            for ($mo = 1; $mo <= 12; $mo++) {
                $ym = sprintf('%04d-%02d', $y, $mo);
                if ($ym < $fromYm || $ym > $toYm) continue;
                $a = $acc[$mo] ?? null;
                $cov = $a !== null && $a['slots'] > 0 ? $a['n'] / $a['slots'] : 0.0;
                $ok = $cov >= self::MIN_COVERAGE;
                $out[$ym] = ['coverage' => round($cov, 4), 'flat_ct' => $ok ? round($a['sum'] / $a['n'], 4) : null,
                             'evening_ct' => $ok ? round($a['wsum'] / $a['w'], 4) : null];
            }
        }
        return $out;
    }

    /**
     * v3.15.1 (#135) — Zähler, deren Viertelstunden für den Lastgang des Ziels fehlen, obwohl andere da sind: ein Subzähler
     * mit eigenem Vertrag oder ein Zählwerk der Gruppe ohne eine Reihe im Zeitraum. Dann rechnet der Monat mit dem
     * Monatsmittel, und die Karte nennt sie.
     *
     * @return list<array{id:string,name:string}>
     */
    public function missingSeries(string $utility, string $targetId, string $fromYm, string $toYm): array
    {
        [$own, $subs] = $this->billedMeters($utility, $targetId);
        if ($subs === [] && count($own) < 2) return [];
        $has = function (array $m) use ($utility, $fromYm, $toYm): bool {
            for ($y = (int)substr($fromYm, 0, 4); $y <= (int)substr($toYm, 0, 4); $y++) {
                if ($this->intervals->energy($utility, (string)$m['id'], $y) !== null) return true;
            }
            return false;
        };
        if (array_filter($own, $has) === []) return [];
        // ein Subzähler nur, wenn sein Vertrag im Zeitraum rechnet
        $until = date('Y-m-d', (int)strtotime("$toYm-01 +1 month"));
        $subs = array_filter($subs ?? [], fn($s) => array_filter($this->contracts->segmentsWithin($s['contracts'], $s['cuts'], "$fromYm-01", $until),
            fn($seg) => $seg['contract'] !== null) !== []);
        $out = [];
        foreach ([...$own, ...array_column($subs, 'meter')] as $m) {
            if (!$has($m)) $out[] = ['id' => (string)$m['id'], 'name' => (string)(($m['name'] ?? '') ?: $m['id'])];
        }
        return $out;
    }

    // ── intern ───────────────────────────────────────────────────────────

    /**
     * v3.15.1 (#135) — die Zähler hinter der Menge eines Ziels: der Zähler bzw. die Zählwerke der Gruppe, die zählen, und die
     * Subzähler, die nach eigenem Vertrag rechnen (die eine Regel: ConsumptionService::deductingSubmeters).
     *
     * @return array{0:list<array<string,mixed>>,1:?list<array<string,mixed>>} Subzähler null: nicht bekannt
     */
    private function billedMeters(string $utility, string $targetId): array
    {
        $target = $this->meters->target($utility, $targetId);
        if ($target === null) return [[['id' => $targetId]], []];
        $own = empty($target['is_group']) ? [$target] : $this->meters->groupSumMembers($utility, $targetId);
        $ids = array_map(fn($m) => (string)$m['id'], $own);
        $behind = array_filter($this->meters->list($utility), fn($m) => in_array((string)($m['parent_meter_id'] ?? ''), $ids, true));
        if ($behind === []) return [$own, []];
        return [$own, $this->consumption?->deductingSubmeters($utility, $target)];
    }

    /**
     * v3.15.1 (#135) — Viertelstunden, die der Vertrag des Ziels rechnet, passend zur Menge der Monatszeile
     * (ConsumptionService::billedQuantity): die Reihe des Zählers, bei einer Gruppe die Summe ihrer Zählwerke, minus die
     * Subzähler an den Tagen, an denen sie nach eigenem Vertrag rechnen; je Viertelstunde nicht unter 0. Fehlt einer der
     * nötigen Werte, ist die Viertelstunde nicht bekannt (null), und der Monat fällt unter MIN_COVERAGE auf das Monatsmittel.
     * Ein Zähler ohne Subzähler: genau seine Reihe.
     *
     * @return list<?float>|null
     */
    private function billedSeries(string $utility, string $targetId, int $year): ?array
    {
        [$own, $subs] = $this->billedMeters($utility, $targetId);
        if ($subs === null || $own === []) return null;
        if ($subs === [] && count($own) === 1) return $this->intervals->energy($utility, (string)$own[0]['id'], $year);
        // Preis und Abdeckung lesen dieselbe Reihe: einmal je Anfrage zusammensetzen
        $gen = $this->intervals->generation();
        if ($this->billedMemo['gen'] !== $gen) $this->billedMemo = ['gen' => $gen, 'series' => []];
        $key = "$utility|$targetId|$year";
        if (!array_key_exists($key, $this->billedMemo['series'])) $this->billedMemo['series'][$key] = $this->composeSeries($utility, $own, $subs, $year);
        return $this->billedMemo['series'][$key];
    }

    /** @var array{gen:int,series:array<string,?list<?float>>} zusammengesetzte Reihen einer Schreibgeneration */
    private array $billedMemo = ['gen' => -1, 'series' => []];

    /**
     * @param list<array<string,mixed>> $own  Zähler bzw. Zählwerke
     * @param list<array<string,mixed>> $subs Subzähler mit eigenem Vertrag (ConsumptionService::deductingSubmeters)
     * @return list<?float>|null
     */
    private function composeSeries(string $utility, array $own, array $subs, int $year): ?array
    {
        $out = $this->intervals->energy($utility, (string)$own[0]['id'], $year);
        foreach (array_slice($own, 1) as $m) {
            $e = $out === null ? null : $this->intervals->energy($utility, (string)$m['id'], $year);
            if ($e === null) return null;
            foreach ($out as $i => $v) $out[$i] = $v === null || $e[$i] === null ? null : $v + $e[$i];
        }
        if ($out === null || $subs === []) return $out;
        $day = $this->intervals->localClock($year)['day'];
        $touched = false;
        foreach ($subs as $s) {
            // Tage mit eigenem Vertrag je Abschnitt, nicht je Viertelstunde
            $on = [];
            foreach ($this->contracts->segmentsWithin($s['contracts'], $s['cuts'], "$year-01-01", ($year + 1) . '-01-01') as $seg) {
                if ($seg['contract'] === null) continue;
                $from = (int)date('z', (int)strtotime($seg['from']));
                for ($d = $from; $d < $from + $seg['days']; $d++) $on[$d] = true;
            }
            if ($on === []) continue;
            $touched = true;
            $e = $this->intervals->energy($utility, (string)$s['meter']['id'], $year);
            foreach ($out as $i => $v) {
                if ($v === null || !isset($on[$day[$i]])) continue;
                $out[$i] = ($e[$i] ?? null) === null ? null : $v - $e[$i];
            }
        }
        // erst nach allen Subzählern: Rest unter 0 zählt nicht (wie die Rest-Abrechnung)
        return $touched ? array_map(fn($v) => $v === null ? null : max(0.0, $v), $out) : $out;
    }

    /** @return array<int,float> Monat → einfaches Börsenmittel */
    private function monthMeans(array $prices, array $month): array
    {
        $sum = []; $cnt = [];
        foreach ($month as $i => $mo) {
            if ($prices[$i] === null) continue;
            $sum[$mo] = ($sum[$mo] ?? 0.0) + $prices[$i];
            $cnt[$mo] = ($cnt[$mo] ?? 0) + 1;
        }
        $out = [];
        foreach ($sum as $mo => $s) $out[$mo] = $s / $cnt[$mo];
        return $out;
    }

    /** @return array{0: list<array<string,mixed>>, 1: ?array<string,mixed>} */
    private function shift(array $e, array $p, array $month, array $mean): array
    {
        $acc = [];
        $slots = array_count_values($month);
        foreach ($month as $i => $mo) {
            if ($e[$i] === null) continue;
            $a = &$acc[$mo];
            $a['kwh_all'] = ($a['kwh_all'] ?? 0.0) + $e[$i];
            $a['n_energy'] = ($a['n_energy'] ?? 0) + 1;
            if ($p[$i] === null) { unset($a); continue; }
            $a['kwh'] = ($a['kwh'] ?? 0.0) + $e[$i];
            $a['ep'] = ($a['ep'] ?? 0.0) + $e[$i] * $p[$i];
            $a['n'] = ($a['n'] ?? 0) + 1;
            if (isset($mean[$mo]) && $p[$i] < $mean[$mo]) $a['cheap'] = ($a['cheap'] ?? 0.0) + $e[$i];
            if ($p[$i] < 0) $a['neg'] = ($a['neg'] ?? 0.0) + $e[$i];
            unset($a);
        }
        $rows = []; $t = ['kwh' => 0.0, 'ep' => 0.0, 'cheap' => 0.0, 'neg' => 0.0, 'market' => 0.0];
        ksort($acc);
        foreach ($acc as $mo => $a) {
            $kwh = (float)($a['kwh'] ?? 0.0);
            $own = $kwh > 0 ? $a['ep'] / $kwh : null;
            $market = $mean[$mo] ?? null;
            $rows[] = [
                'month' => $mo,
                'kwh' => round((float)$a['kwh_all'], 2),
                'coverage' => round(($a['n'] ?? 0) / max(1, $slots[$mo]), 4),
                'priced_kwh' => round($kwh, 2),
                'cheap_kwh' => round((float)($a['cheap'] ?? 0.0), 2),
                'negative_kwh' => round((float)($a['neg'] ?? 0.0), 2),
                'own_ct' => $own !== null ? round($own, 3) : null,
                'market_ct' => $market !== null ? round($market, 3) : null,
                'profile_factor' => $own !== null && $market !== null && abs($market) > 0.01 ? round($own / $market, 3) : null,
                'advantage_eur' => $own !== null && $market !== null ? round(($market - $own) * $kwh / 100, 2) : null,
            ];
            if ($own !== null && $market !== null) {
                $t['kwh'] += $kwh; $t['ep'] += $a['ep']; $t['cheap'] += (float)($a['cheap'] ?? 0.0);
                $t['neg'] += (float)($a['neg'] ?? 0.0); $t['market'] += $market * $kwh;
            }
        }
        $total = $t['kwh'] > 0 ? [
            'priced_kwh' => round($t['kwh'], 2),
            'cheap_kwh' => round($t['cheap'], 2),
            'cheap_share' => round($t['cheap'] / $t['kwh'], 4),
            'negative_kwh' => round($t['neg'], 2),
            'own_ct' => round($t['ep'] / $t['kwh'], 3),
            'market_ct' => round($t['market'] / $t['kwh'], 3),
            'profile_factor' => abs($t['market']) > 0.01 ? round($t['ep'] / $t['market'], 3) : null,
            'advantage_eur' => round(($t['market'] - $t['ep']) / 100, 2),
        ] : null;
        return [$rows, $total];
    }

    /** @return array<string,mixed> */
    private function battery(array $charge, array $discharge, array $p, array $month): array
    {
        $acc = []; $t = ['in' => 0.0, 'out' => 0.0, 'cin' => 0.0, 'cout' => 0.0];
        foreach ($month as $i => $mo) {
            if ($p[$i] === null) continue;
            if ($charge[$i] !== null) { $acc[$mo]['in'] = ($acc[$mo]['in'] ?? 0.0) + $charge[$i]; $acc[$mo]['cin'] = ($acc[$mo]['cin'] ?? 0.0) + $charge[$i] * $p[$i]; }
            if ($discharge[$i] !== null) { $acc[$mo]['out'] = ($acc[$mo]['out'] ?? 0.0) + $discharge[$i]; $acc[$mo]['cout'] = ($acc[$mo]['cout'] ?? 0.0) + $discharge[$i] * $p[$i]; }
        }
        ksort($acc);
        $rows = [];
        foreach ($acc as $mo => $a) {
            foreach (['in', 'out', 'cin', 'cout'] as $k) { $a[$k] = (float)($a[$k] ?? 0.0); $t[$k] += $a[$k]; }
            $rows[] = $this->batteryRow($a) + ['month' => $mo];
        }
        return ['months' => $rows, 'total' => $this->batteryRow($t)];
    }

    /** @param array{in:float,out:float,cin:float,cout:float} $a */
    private function batteryRow(array $a): array
    {
        return [
            'charged_kwh' => round($a['in'], 2),
            'discharged_kwh' => round($a['out'], 2),
            'charge_ct' => $a['in'] > 0 ? round($a['cin'] / $a['in'], 3) : null,
            'discharge_ct' => $a['out'] > 0 ? round($a['cout'] / $a['out'], 3) : null,
            // Wert der Verschiebung zum Börsenpreis: entladen minus geladen
            'value_eur' => round(($a['cout'] - $a['cin']) / 100, 2),
        ];
    }

    /**
     * § 14a Modul 3: Ersparnis gegen den Standardtarif des Netzentgelts aus
     * den Zeitfenstern des Vertrags, der am Monatsersten gilt.
     *
     * @return array<string,mixed>|null
     */
    private function module3(string $meterId, array $e, array $clock, int $year): ?array
    {
        $byMonth = $this->gridTouByMonth($meterId, $year);
        if ($byMonth === []) return null;
        return self::module3With($byMonth, $e, $clock);
    }

    /**
     * v3.15.0 (b3b, #89, b3b-F5) — § 14a Modul 3 angenommen: die Ersparnis, wenn die Zeitfenster `$gridTou` (eines
     * Schattenvertrags) im ganzen Jahr am Zähler gegolten hätten, gleich wann der Schatten beginnt oder endet (wie die
     * Angebote der dynamischen Prüfung). Eigener Weg: analyze(), gridTouByMonth() und alle, die `module3` lesen
     * (Hebel, Bericht, Übersicht), bleiben ohne Schatten.
     *
     * @param array<string,mixed> $gridTou normalisiert (ContractService::normalizeGridTou)
     * @return array<string,mixed>|null wie ein Eintrag in `module3`, dazu `coverage`; null ohne Viertelstunden im Jahr
     */
    public function module3Assumed(string $meterId, int $year, array $gridTou): ?array
    {
        $e = $this->intervals->energy('strom', $meterId, $year);
        if ($e === null) return null;
        if (!empty($gridTou['net'])) $gridTou = self::grossTou($gridTou, MarketPriceService::vatPctOf($this->contracts->list('strom')));
        $byMonth = array_fill(1, 12, $gridTou);
        $n = $this->intervals->slots($year);
        return self::module3With($byMonth, $e, $this->intervals->localClock($year))
            + ['coverage' => round(count(array_filter($e, fn($v) => $v !== null)) / max(1, $n), 4)];
    }

    /**
     * v3.15.0 (b3b, #89, b3b-F6) — Börsenanteil eines Lastgangs: dieselbe Rechnung wie je Zähler in analyze() (`total`:
     * gewichteter Börsenpreis gegen Monatsmittel, Vorteil in €, ohne Steuern, Umlagen und Netzentgelte), hier für eine
     * Reihe, die es nicht als Zähler gibt (Netzbezug eines Geräts). Null ohne Börsenpreise oder unter MIN_COVERAGE
     * (Viertelstunden mit Verbrauch und Preis über die Viertelstunden mit Verbrauch).
     *
     * @param list<?float> $series kWh je Viertelstunde des Jahres (IntervalService)
     * @return array<string,mixed>|null `total` aus shift() und `coverage`
     */
    public function profileValue(array $series, int $year): ?array
    {
        $prices = $this->intervals->prices($year);
        if ($prices === null) return null;
        $month = $this->intervals->localClock($year)['month'];
        $withE = 0; $both = 0;
        foreach ($month as $i => $_) {
            if (($series[$i] ?? null) === null) continue;
            $withE++;
            if ($prices[$i] !== null) $both++;
        }
        if ($withE === 0 || $both / $withE < self::MIN_COVERAGE) return null;
        $e = [];
        foreach ($month as $i => $_) $e[$i] = $series[$i] ?? null;
        [, $total] = $this->shift($e, $prices, $month, $this->monthMeans($prices, $month));
        return $total === null ? null : $total + ['coverage' => round($both / $withE, 4)];
    }

    /**
     * Modul 3 aus Zeitfenstern je Monat (Monat → grid_tou, brutto) über eine Reihe.
     *
     * @param array<int,array<string,mixed>> $byMonth
     * @param array<string, list<int>> $clock IntervalService::localClock (`month`, `minute`)
     * @return array<string,mixed>
     */
    private static function module3With(array $byMonth, array $e, array $clock): array
    {
        $acc = [];
        foreach ($clock['month'] as $i => $mo) {
            if ($e[$i] === null || !isset($byMonth[$mo])) continue;
            $tou = $byMonth[$mo];
            $std = (float)$tou['standard_ct'];
            $ct = self::touCt($tou, $mo, $clock['minute'][$i]);
            $band = $ct < $std ? 'low' : ($ct > $std ? 'high' : 'standard');
            $acc[$mo][$band] = ($acc[$mo][$band] ?? 0.0) + $e[$i];
            $acc[$mo]['saving'] = ($acc[$mo]['saving'] ?? 0.0) + $e[$i] * ($std - $ct);
        }
        ksort($acc);
        $rows = []; $t = ['low' => 0.0, 'high' => 0.0, 'standard' => 0.0, 'saving' => 0.0];
        foreach ($acc as $mo => $a) {
            $row = ['month' => $mo];
            foreach ($t as $k => $_) { $v = (float)($a[$k] ?? 0.0); $t[$k] += $v; $row[$k === 'saving' ? 'saving_eur' : $k . '_kwh'] = round($k === 'saving' ? $v / 100 : $v, 2); }
            $rows[] = $row;
        }
        // v3.7.0 — additiv: am Vertrag netto eingetragen und mit welcher USt auf brutto gerechnet
        $net = array_values(array_filter($byMonth, fn($x) => !empty($x['net'])));
        return ['months' => $rows, 'total' => [
            'low_kwh' => round($t['low'], 2), 'high_kwh' => round($t['high'], 2), 'standard_kwh' => round($t['standard'], 2),
            'saving_eur' => round($t['saving'] / 100, 2),
        ], 'prices_net' => $net !== [], 'vat_pct' => $net !== [] ? (float)$net[0]['vat_pct'] : null];
    }

    /**
     * Zeitfenster für Modul 3 je Monat: `grid_tou` des echten Vertrags, der am
     * Monatsersten gilt (Schattenverträge zählen nicht). v3.6.0 — öffentlich,
     * damit Ampel und Hebel (FlexibilityInsightService) dieselben Fenster lesen.
     * v3.15.1 (#149) — für ein Zählwerk (HT, NT) auch der Vertrag seiner Gruppe, nach
     * der Regel der Abrechnung (ConsumptionService::contractScope). Bis v3.15.0 fand die
     * Suche nur Verträge am Zähler selbst; Modul 3 am Gruppenvertrag galt als nicht da.
     *
     * @return array<int,array<string,mixed>> Monat (1–12) → grid_tou
     */
    public function gridTouByMonth(string $meterId, int $year): array
    {
        $list = $this->consumption !== null
            ? $this->consumption->contractScope('strom', $this->meters->get('strom', $meterId) ?? ['id' => $meterId])[0]
            : array_values(array_filter($this->contracts->list('strom', $meterId), fn($c) => empty($c['is_shadow'])));
        if ($list === []) return [];
        $byMonth = [];
        $vat = null;
        for ($mo = 1; $mo <= 12; $mo++) {
            $c = $this->contracts->resolveForDate($list, sprintf('%04d-%02d-01', $year, $mo))['contract'] ?? null;
            if (!is_array($c['grid_tou'] ?? null)) continue;
            $tou = $c['grid_tou'];
            // v3.7.0 — am Vertrag netto eingetragen (`net`): mit dem Umsatzsteuersatz
            // der App (MarketPriceService::vatPctOf, wie die Börsen-Hebel) auf brutto;
            // sonst wie eingetragen (brutto, wie auf der Rechnung)
            if (!empty($tou['net'])) {
                $vat ??= MarketPriceService::vatPctOf($this->contracts->list('strom'));
                $tou = self::grossTou($tou, $vat);
            }
            $byMonth[$mo] = $tou;
        }
        return $byMonth;
    }

    /**
     * v3.7.0 — Zeitfenster für Modul 3 von netto auf brutto: Standardtarif und
     * jedes Fenster × (1 + USt/100); `vat_pct` hält fest, womit gerechnet wurde.
     *
     * @param array<string,mixed> $tou
     * @return array<string,mixed>
     */
    public static function grossTou(array $tou, float $vatPct): array
    {
        $f = 1 + $vatPct / 100;
        $tou['standard_ct'] = round((float)$tou['standard_ct'] * $f, 4);
        foreach ((array)($tou['windows'] ?? []) as $i => $w) $tou['windows'][$i]['ct'] = round((float)$w['ct'] * $f, 4);
        $tou['vat_pct'] = $vatPct;
        return $tou;
    }

    /** Netzentgelt (ct/kWh) zu einer Minute des Tages in einem Monat laut Zeitfenstern. */
    public static function touCt(array $tou, int $month, int $minute): float
    {
        $q = intdiv($month - 1, 3) + 1;
        foreach ((array)($tou['windows'] ?? []) as $w) {
            if (!in_array($q, (array)($w['quarters'] ?? []), true)) continue;
            $from = self::minutes((string)$w['from']); $to = self::minutes((string)$w['to']);
            if ($minute >= $from && $minute < $to) return (float)$w['ct'];
        }
        return (float)$tou['standard_ct'];
    }

    public static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);
        return $h * 60 + $m;
    }
}
