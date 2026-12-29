<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Country\Registry;

/**
 * F1005 — PV-Eigenverbrauch und Autarkiequote.
 *
 * Definitionen (Branchenstandard):
 *   eigenverbrauch_kwh   = pv_erzeugung − pv_einspeisung
 *                          (was die Anlage produzierte UND ich selbst verbrauchte)
 *   eigenverbrauchsquote = eigenverbrauch_kwh / pv_erzeugung_kwh
 *                          (Anteil der Produktion, der nicht ins Netz ging)
 *   autarkiequote        = 1 − Netzstrom im Haus / Hausverbrauch
 *                          (Anteil meines Stroms, der nicht aus dem Netz kam;
 *                          seit v3.4.0 aus dem Energiefluss, s. flows() —
 *                          ohne Speicher dasselbe wie bisher
 *                          eigenverbrauch_kwh / (eigenverbrauch_kwh + bezug_kwh))
 *
 * Eigenverbrauchs- und Autarkiequote sind nur sinnvoll definiert, wenn
 * sowohl pv_erzeugung als auch pv_einspeisung Daten haben. Ohne
 * Erzeugungszähler kann die App den Eigenverbrauch nicht berechnen —
 * in diesem Fall liefert der Service die Aggregate, die er hat, und
 * setzt die abgeleiteten Quoten auf null.
 */
final class PvSummaryService
{
    /**
     * v3.9.0 (V4) — Derselbe Zeitraum: Eine Reihe, die in einem Monat weniger
     * als 90 % der Tage der längsten Reihe erfasst, ist mit ihr nicht
     * vergleichbar (Erzeugung bis zum 15., Einspeisung der ganze Monat: der
     * Eigenverbrauch wäre ein halber Monat Sonne gegen einen ganzen Monat
     * Einspeisung). 90 %: Ein Zähler, der am 3. eines Monats beginnt, fehlt zwei
     * Tage (29 von 31) und zählt noch; ab vier fehlenden Tagen nicht mehr.
     */
    public const SAME_SPAN_SHARE = 0.9;

    /**
     * v3.9.0 (V4) — Gemessene Einspeisung über der Erzeugung um mehr als
     * diese Menge (kWh, Rundung der Monatswerte auf eine Stelle): Der Monat
     * ist widersprüchlich. Meist ist die Erzeugung aus einem langen
     * Ablesungsabstand verteilt (im Juni weniger, als die Anlage wirklich
     * erzeugt hat), sonst ein Ablesefehler.
     */
    public const FEED_ABOVE_GEN_KWH = 0.5;

    public function __construct(
        private ConsumptionService $consumption,
        private ?SettingsService $settings = null,   // v3.1.0 (H7)
    ) {}

    /**
     * @return array{
     *   monthly: array<int,array<string,mixed>>,
     *   yearly:  array<int,array<string,mixed>>,
     *   has_generation_meter: bool
     * }
     */
    public function compute(?string $today = null): array
    {
        // v3.15.0 (zr, L-ZR1) — additiv: mit `$today` am Stichtag (consumption->atDate, Lektion 103), ohne wie bisher am Stand
        // des Aufrufers. ScenarioPv reicht seinen Tag durch; bis zr las die Übersicht dort die echte Uhr.
        return $this->consumption->atDate($today, fn(): array => $this->computeOn());
    }

    /** @return array<string,mixed> compute() am Stand der Rechnung */
    private function computeOn(): array
    {
        $strom      = $this->consumption->forUtility('strom');
        $einspeisung = $this->consumption->forUtility('pv_einspeisung');
        $erzeugung  = $this->consumption->forUtility('pv_erzeugung');

        $hasErz = !empty($erzeugung['meters'] ?? []);

        // v2.10.0 (Review CALC-18) — welche Zähler haben in welchem Monat Daten
        $seen = [];
        $byYm = [];
        $interp = [];   // v3.7.0 (#39) — ym → Reihen, deren Monatswert verteilt ist
        $spanDays = []; // v3.9.0 (V4) — ym → Reihe → erfasste Tage
        $collect = function (array $util, string $field) use (&$byYm, &$seen, &$interp, &$spanDays): void {
            foreach ($util['monthly_total'] ?? [] as $m) {
                $ym = (string)($m['ym'] ?? '');
                if ($ym === '') continue;
                if (!isset($byYm[$ym])) $byYm[$ym] = $this->emptyRow($ym);
                $byYm[$ym][$field] = (float)($m['kwh'] ?? 0);
                if ((int)($m['days'] ?? 0) > 0) { $seen[$ym][$field] = true; $spanDays[$ym][$field] = (int)$m['days']; }
                if (!empty($m['interpolated'])) $interp[$ym][$field] = true;
                if ($field === 'einspeisung_kwh') $byYm[$ym]['_revenue'] = (float)($m['cost'] ?? 0);
            }
        };
        $collect($strom,       'bezug_kwh');
        $collect($einspeisung, 'einspeisung_kwh');
        $collect($erzeugung,   'erzeugung_kwh');
        // v3.14.0 (Paket A1) — die Menge, auf die der Erlös rechnet (nach Tagen, `billed_kwh`): Die Monatswerte der
        // Einspeisung verteilen nach der Sonne, der Erlös bleibt tagesanteilig (Werkstatt: Vergütung je kWh)
        foreach ($einspeisung['meters'] ?? [] as $pm) {
            if (!MeterService::countsInTotals((array)($pm['meter'] ?? []))) continue;
            foreach ($pm['monthly'] ?? [] as $m) {
                $ym = (string)($m['ym'] ?? '');
                if (isset($byYm[$ym])) $byYm[$ym]['_feed_billed'] = ($byYm[$ym]['_feed_billed'] ?? 0.0) + ConsumptionService::billedQuantity($m);
            }
        }
        $prices = $this->bezugPrices($strom);
        // v3.15.1 (#155) — Monate, in denen der Arbeitspreis erst an einem späteren Tag beginnt (nur die Tage mit Preis zählen)
        $priceDays = array_filter(array_column($strom['monthly_total'] ?? [], 'price_missing_days', 'ym'));
        // v3.1.0 (H7, CALC-29) — Balkonkraftwerk ohne Einspeisezähler: Eigenverbrauch
        // nach der Einstellung pv_assumed_self_consumption_pct (leer = wie bisher)
        $genMeters = array_map(fn($pm) => $pm['meter'] ?? [], $erzeugung['meters'] ?? []);
        $pct = $this->settings?->get('pv_assumed_self_consumption_pct');
        // v3.15.0 (F1052, #100) — der Fall „Balkonkraftwerk“: ein Zähler der Erzeugung mit Haken, kein Einspeisezähler
        $plugInMeters = array_values(array_filter($genMeters, fn($m) => !empty($m['plug_in'])));
        $plugInCase = $plugInMeters !== [] && empty($einspeisung['meters'] ?? []);
        $plugInPct = is_numeric($pct) && $plugInCase ? (float)$pct : null;
        // v3.4.0 (F1026) — je Monat Speicher und die Verbraucher Wärmepumpe und
        // Wallbox (Rollen der Stromzähler): Grundlage für den Energiefluss
        $battery = $this->roleKwhByMonth($erzeugung, 'pv_erzeugung', ['battery_charge', 'battery_discharge']);
        // v3.10.0 (#40) — Einspeisung in der Kaskade: Sonnenstrom je Strang aus den Einspeise-Zählwerken
        $cascade = CascadeFeed::compute($strom, $einspeisung, $erzeugung);
        $devices = $this->deviceKwhByMonth($strom, $cascade);

        foreach ($byYm as $ym => &$row) {
            // Quoten nur, wo alle drei Zähler Daten haben: Ein Erzeugungszähler
            // ab Juli ergab bis v2.9 für das Jahr „Eigenverbrauch 0, Autarkie 0"
            $assumed = $plugInPct !== null && !empty($seen[$ym]['erzeugung_kwh']) && !empty($seen[$ym]['bezug_kwh']);
            // v3.9.0 (V4) — und über denselben Zeitraum: Erfasst eine Reihe den
            // Monat nur zum Teil (Erzeugung bis zum 15.), fehlen ihm Eigenverbrauch
            // und Autarkie; bisher stand dort „0 % selbst genutzt“
            $row['partial_series'] = self::partialSeries($spanDays[$ym] ?? []);
            $row['covered'] = ($assumed || count($seen[$ym] ?? []) === 3) && $row['partial_series'] === [];
            $this->enrichRow($row);
            // v3.9.0 (V4) — mehr eingespeist als erzeugt: widersprüchlich, gekennzeichnet
            // statt die gemessene Einspeisung auf die (meist verteilte) Erzeugung zu kappen
            $row['feed_above_generation'] = $row['covered'] && !$assumed
                && $row['einspeisung_kwh'] > $row['erzeugung_kwh'] + self::FEED_ABOVE_GEN_KWH;
            if ($assumed) {
                $eigen = round($row['erzeugung_kwh'] * $plugInPct / 100, 1);
                $row['eigenverbrauch_kwh'] = $eigen;
                $row['eigenverbrauchsquote'] = $row['erzeugung_kwh'] > 0.1 ? round($plugInPct / 100, 4) : null;
                $row['autarkiequote'] = ($eigen + $row['bezug_kwh']) > 0.1 ? round($eigen / ($eigen + $row['bezug_kwh']), 4) : null;
                $row['self_consumption_assumed'] = true;
            }
            $row['battery'] = $battery['has'] ? [
                'charged_kwh'    => round($battery['kwh'][$ym]['battery_charge'] ?? 0.0, 1),
                'discharged_kwh' => round($battery['kwh'][$ym]['battery_discharge'] ?? 0.0, 1),
            ] : null;
            foreach (['heat_pump', 'ev_charger'] as $role) {
                $row[$role . '_kwh'] = isset($devices['roles'][$role]) ? round($devices['kwh'][$ym][$role] ?? 0.0, 1) : null;
            }
            $row['flow'] = null;
            if ($row['covered']) {
                // Eingespeist ist die gemessene Einspeisung — beim Balkonkraftwerk
                // ohne Einspeisezähler die Annahme (was nicht selbst genutzt wurde).
                // v3.9.0 (V4): bis v3.7 „Erzeugung − Eigenverbrauch“, das kappte die
                // gemessene Einspeisung an der Erzeugung (Juni 196 → 172 kWh)
                $row['flow'] = $this->withDevices(self::flows(
                    (float)$row['erzeugung_kwh'],
                    $assumed ? (float)$row['erzeugung_kwh'] - (float)$row['eigenverbrauch_kwh'] : (float)$row['einspeisung_kwh'],
                    (float)$row['bezug_kwh'],
                    (float)($row['battery']['charged_kwh'] ?? 0.0),
                    (float)($row['battery']['discharged_kwh'] ?? 0.0),
                ), $row);
                $row['autarkiequote'] = $row['flow']['autarky'];
            }
            if (!$row['covered']) {
                $row['eigenverbrauch_kwh'] = null;
                $row['eigenverbrauchsquote'] = null;
                $row['autarkiequote'] = null;
            }
            $this->addValue($row, $prices[$ym] ?? null);
            if (isset($priceDays[$ym]) && $row['savings_eur'] !== null) $row['price_missing_days'] = (int)$priceDays[$ym];
            // v3.7.0 (#39) — geschätzt, wenn eine der Reihen dieses Monats aus einem
            // längeren Ablesungsabstand verteilt ist: Dann ist die Aufteilung auf
            // die Monate (Eigenverbrauch, Autarkie, Ersparnis) eine Schätzung
            $row['interpolated'] = !empty($interp[$ym]);
            $row['interpolated_series'] = array_keys($interp[$ym] ?? []);
            // v3.10.0 (#40) — selbst genutzter Sonnenstrom je Strang der Kaskade (additiv, sonst null)
            $row['cascade'] = $row['covered'] ? self::cascadeRow($cascade, $ym) : null;
        }
        unset($row);
        ksort($byYm);
        $monthly = array_values($byYm);

        // Jährliche Aggregation — Quoten auf Jahresbasis sind die
        // belastbare Größe (Monatsquoten schwanken stark mit den
        // Jahreszeiten, Jahresquote ist die PV-Performance-KPI). Seit v2.10.0
        // nur über die Monate, in denen alle drei Zähler Daten haben.
        $yearly = [];
        foreach ($monthly as $row) {
            $yr = (int)$row['year'];
            if (!isset($yearly[$yr])) {
                $yearly[$yr] = [
                    'year' => $yr,
                    'bezug_kwh' => 0.0, 'einspeisung_kwh' => 0.0, 'erzeugung_kwh' => 0.0,
                    'months_with_data' => 0, 'months_covered' => 0,
                    '_ev' => 0.0, '_erz' => 0.0, '_bez' => 0.0, '_flow' => null,
                    'savings_eur' => null, 'feed_in_revenue_eur' => 0.0,
                    'heat_pump_kwh' => null, 'ev_charger_kwh' => null,
                    'cascade' => null,            // v3.10.0 (#40)
                    'months_interpolated' => 0,   // v3.7.0 (#39)
                    'months_without_price' => 0,  // v3.15.1 (#155) — fehlen in `savings_eur`
                    '_period' => ['from' => null, 'to' => null, 'interpolated_months' => 0, 'interpolated_series' => [],
                                  'feed_above_generation' => [], 'partial' => [], 'generation_kwh' => 0.0],
                ];
            }
            $y = &$yearly[$yr];
            if ($row['interpolated']) $y['months_interpolated']++;
            if (self::lacksPrice($row)) $y['months_without_price']++;
            // v3.9.0 (V4) — Zeitraum des Energieflusses: die Monate mit Daten aller Reihen
            if ($row['partial_series'] !== []) $y['_period']['partial'][] = $row['ym'];
            if ($row['covered']) {
                $p = &$y['_period'];
                $p['from'] ??= $row['ym'];
                $p['to'] = $row['ym'];
                $p['generation_kwh'] += (float)$row['erzeugung_kwh'];
                if ($row['interpolated']) {
                    $p['interpolated_months']++;
                    $p['interpolated_series'] = array_values(array_unique(array_merge($p['interpolated_series'], $row['interpolated_series'])));
                }
                if ($row['feed_above_generation']) $p['feed_above_generation'][] = $row['ym'];
                unset($p);
            }
            $y['bezug_kwh']        += $row['bezug_kwh'];
            $y['einspeisung_kwh']  += $row['einspeisung_kwh'];
            $y['erzeugung_kwh']    += $row['erzeugung_kwh'];
            $y['months_with_data']++;
            $y['feed_in_revenue_eur'] += (float)$row['feed_in_revenue_eur'];
            if ($row['cascade'] !== null) $y['cascade'] = self::addCascade($y['cascade'], $row['cascade'], (string)$row['ym'], (array)($cascade['monthly'][$row['ym']] ?? []));
            foreach (['heat_pump_kwh', 'ev_charger_kwh'] as $k) {
                if ($row[$k] !== null) $y[$k] = ($y[$k] ?? 0.0) + $row[$k];
            }
            // v3.10.0 — Jahressumme über eine Lücke genau: in verteilten Monaten der unbegrenzte
            // Sonnenstrom des Strangs statt des auf null begrenzten der Monatszeile
            foreach (['heat_pump', 'ev_charger'] as $role) {
                $a = (float)($devices['sum_adj'][$row['ym']][$role] ?? 0.0);
                if ($a === 0.0) continue;
                if ($row[$role . '_kwh'] !== null) $y[$role . '_kwh'] += $a;
                if ($row['covered'] && $row['flow'] !== null) $y['_flow_adj'][$role] = ($y['_flow_adj'][$role] ?? 0.0) + $a;
            }
            if ($row['covered']) {
                $y['months_covered']++;
                $y['_ev']  += (float)$row['eigenverbrauch_kwh'];
                $y['_erz'] += $row['erzeugung_kwh'];
                $y['_bez'] += $row['bezug_kwh'];
                if ($row['savings_eur'] !== null) $y['savings_eur'] = ($y['savings_eur'] ?? 0.0) + $row['savings_eur'];
                // v3.4.0 (F1026) — der Fluss des Jahres ist die Summe der
                // Monatsflüsse: Netzladung im Winter verschwindet nicht hinter
                // dem Überschuss im Sommer
                $y['_flow'] = self::addFlows($y['_flow'], $row['flow']);
            }
            unset($y);
        }
        $battery = $this->batteryByYear($erzeugung);
        foreach ($yearly as &$y) {
            $y['battery'] = $battery[$y['year']] ?? null;   // v3.1.0 (H7) — Speicher, nur mit Speicherrollen
            $covered = $y['months_covered'] > 0;
            $y['eigenverbrauch_kwh']   = $covered ? round($y['_ev'], 1) : null;
            // v3.4.0 (F1026) — Autarkie aus dem Energiefluss derselben Monate wie
            // das Schaubild; Speicherverluste zählen nicht als selbst genutzt
            $y['flow'] = $covered && $y['_flow'] !== null ? self::finishFlow($y['_flow'], $y['months_covered']) : null;
            foreach ((array)($y['_flow_adj'] ?? []) as $role => $a) {
                if ($y['flow'] !== null && ($y['flow'][$role] ?? null) !== null) $y['flow'][$role] = round(max(0.0, (float)$y['flow'][$role] + $a), 1);
            }
            // v3.10.0 — die Jahressumme eines Strangs nie unter null (sie ist über eine Lücke genau)
            if ($y['cascade'] !== null) foreach ($y['cascade']['strands'] as &$st) $st['kwh'] = round(max(0.0, (float)$st['kwh']), 1);
            unset($st);
            // v3.9.0 (V4) — Eigenverbrauchsquote gegen die Sonne des Bildes (selbst
            // genutzt + eingespeist): ohne Widerspruch dieselbe Erzeugung wie bisher, in
            // einem Monat mit mehr Einspeisung als Erzeugung mindestens die Einspeisung
            $genFlow = $y['flow'] !== null ? (float)$y['flow']['pv_house'] + (float)$y['flow']['pv_battery'] + (float)$y['flow']['pv_grid'] : $y['_erz'];
            $y['eigenverbrauchsquote'] = $covered && $genFlow > 0.1 ? round($y['_ev'] / $genFlow, 4) : null;
            $y['autarkiequote'] = $y['flow']['autarky'] ?? null;
            foreach (['bezug_kwh', 'einspeisung_kwh', 'erzeugung_kwh'] as $k) $y[$k] = round($y[$k], 1);
            foreach (['heat_pump_kwh', 'ev_charger_kwh'] as $k) $y[$k] = $y[$k] !== null ? round(max(0.0, $y[$k]), 1) : null;
            $y['feed_in_revenue_eur'] = round($y['feed_in_revenue_eur'], 2);
            $y['savings_eur'] = $y['savings_eur'] !== null ? round($y['savings_eur'], 2) : null;
            $y['pv_benefit_eur'] = $y['savings_eur'] !== null ? round($y['savings_eur'] + $y['feed_in_revenue_eur'], 2) : null;
            // v3.9.0 (V4, V5) — worüber der Energiefluss des Jahres rechnet (additiv):
            // erster und letzter Monat mit Daten aller Reihen, davon verteilt (mit
            // den Reihen), Monate mit mehr Einspeisung als Erzeugung und Monate, die
            // eine Reihe nur zum Teil erfasst; die (verteilte) Erzeugung dieser Monate
            $p = $y['_period'];
            $y['flow_period'] = $covered ? [
                'from' => $p['from'], 'to' => $p['to'], 'months' => $y['months_covered'],
                'interpolated_months' => $p['interpolated_months'], 'interpolated_series' => $p['interpolated_series'],
                'feed_above_generation' => $p['feed_above_generation'], 'partial' => $p['partial'],
                'generation_kwh' => round($p['generation_kwh'], 1),
            ] : null;
            unset($y['_ev'], $y['_erz'], $y['_bez'], $y['_flow'], $y['_period'], $y['_flow_adj']);
        }
        unset($y);
        ksort($yearly);

        $payback = $this->payback($genMeters, $monthly, $seen);
        $since = $payback['commissioned_on'] ?? null;
        foreach ($genMeters as $m) if (!empty($m['commissioned_on']) && ($since === null || $m['commissioned_on'] < $since)) $since = $m['commissioned_on'];
        // v3.15.0 (F1052) — nicht beim Balkonkraftwerk ohne Einspeisezähler: ohne Vergütung fällt bei negativen Preisen nichts weg;
        // v3.15.0 (N1027) — der Stichtag 25.02.2025 (§ 51 EEG) aus dem Länderkern (De\DeData::NEGATIVE_PRICE_RULE)
        $hints = !$plugInCase && $since !== null && Registry::for((string)($this->settings?->get('country', 'DE') ?? 'DE'))->charges()->negativePriceRule($since)
            && Registry::for((string)($this->settings?->get('country', 'DE') ?? 'DE'))->has('negative_price_hint') ? ['negative_prices'] : [];   // v3.15.0 (N1027)
        $interpolation = $this->interpolation(['bezug_kwh' => $strom, 'einspeisung_kwh' => $einspeisung, 'erzeugung_kwh' => $erzeugung], $monthly);
        if ($interpolation !== null) $hints[] = 'interpolated';   // v3.7.0 (#39)
        return [
            'monthly'              => $monthly,
            'yearly'               => array_values($yearly),
            'has_generation_meter' => $hasErz,
            // v3.1.0 (H7, CALC-29) — additiv
            'payback'              => $payback,
            'self_consumption_assumed_pct' => $plugInPct,
            'hints'                => $hints,
            // v3.7.0 (#39) — null, wenn kein Monat verteilt ist
            'interpolation'        => $interpolation,
        ] + ($plugInCase ? ['plug_in' => self::plugInFacts($plugInMeters, $payback)] : []);
    }

    /**
     * v3.15.0 (F1052, #100) — der Fall „Balkonkraftwerk ohne Einspeisezähler“ (additiv, nur in diesem Fall): der Zähler,
     * an dem der Anschaffungspreis steht bzw. fehlt (Link „Anschaffungspreis eintragen“), und ob er fehlt. Die Zahlen
     * stehen wie bei jeder PV in `payback`, `yearly` und `self_consumption_assumed_pct`; hier wird nichts gerechnet.
     *
     * @param list<array<string,mixed>> $plugInMeters Zähler der Erzeugung mit Haken „Balkonkraftwerk“
     * @return array{meter_id: string, investment_missing: bool}
     */
    private static function plugInFacts(array $plugInMeters, ?array $payback): array
    {
        $without = array_values(array_filter($plugInMeters, fn($m) => !is_numeric($m['investment_eur'] ?? null)));
        $active = array_values(array_filter($without ?: $plugInMeters, fn($m) => ($m['active'] ?? true) !== false));
        $meter = ($active ?: ($without ?: $plugInMeters))[0];
        return ['meter_id' => (string)($meter['id'] ?? ''), 'investment_missing' => $payback === null];
    }

    /**
     * v3.7.0 (GitHub #39) — Hinweis „nur N Ablesungen, Monatswerte verteilt“:
     * die Reihe mit den meisten verteilten Monaten (bei Gleichstand die
     * Erzeugung), ihre echten Ablesungen über alle Zähler, die in die Summe
     * zählen, und der Zeitraum ihrer Monatswerte. Eigenverbrauch, Ersparnis und
     * Amortisation hängen an der Aufteilung auf die Monate und sind dann
     * Schätzungen; bekannt ist nur die Summe zwischen den Ablesungen.
     *
     * @param array<string,array<string,mixed>> $series  Feld → Ergebnis von forUtility()
     * @return array<string,mixed>|null
     */
    private function interpolation(array $series, array $monthly): ?array
    {
        $months = array_values(array_filter($monthly, fn($r) => !empty($r['interpolated'])));
        if ($months === []) return null;
        // Welche Reihe zählt: nur über die Monate, für die es Eigenverbrauch und
        // Autarkie gibt (alle drei Reihen, `covered`) — ein Strombezug, der vor der
        // Anlage jahresweise abgelesen wurde, ist nicht der Grund des Hinweises
        $pool = array_values(array_filter($months, fn($r) => !empty($r['covered']))) ?: $months;
        $count = [];
        foreach ($pool as $r) foreach ($r['interpolated_series'] as $f) $count[$f] = ($count[$f] ?? 0) + 1;
        $order = ['erzeugung_kwh' => 0, 'einspeisung_kwh' => 1, 'bezug_kwh' => 2];
        uksort($count, fn($a, $b) => [$count[$b], $order[$a] ?? 9] <=> [$count[$a], $order[$b] ?? 9]);
        $field = (string)array_key_first($count);
        $util = $series[$field] ?? [];
        $readings = 0; $from = null; $to = null;
        foreach ($util['meters'] ?? [] as $pm) {
            if (!MeterService::countsInTotals($pm['meter'] ?? [])) continue;
            $info = $this->consumption->interpolationInfo((string)($util['utility']['key'] ?? ''), $pm['meter'], $pm['monthly'] ?? []);
            if ($info === null) continue;
            $readings += (int)$info['readings'];
            $from = $from === null || $info['from'] < $from ? $info['from'] : $from;
            $to = $to === null || $info['to'] > $to ? $info['to'] : $to;
        }
        return [
            'utility'             => (string)($util['utility']['key'] ?? ''),
            'readings'            => $readings,
            'from'                => $from,
            'to'                  => $to,
            'months'              => count($monthly),
            'interpolated_months' => count($months),
        ];
    }

    /**
     * v3.4.0 (F1026) — Energiefluss eines Zeitraums aus Mengen (kWh). Eine
     * Rechnung für die Kennzahl `autarkiequote` und das Schaubild „Energiefluss
     * im Haus“; dieselbe Formel steht in `public/js/lib/energy-flow.js`
     * (`flowsFromTotals`), `tests/fixtures/energy-flows.json` prüft beide.
     *
     * Reihenfolge wie Home Assistant: Die Sonne lädt zuerst den Speicher, den
     * Rest der Ladung lieferte das Netz; eingespeist wird nur Sonnenstrom.
     *
     *   PV→Netz        = Einspeisung
     *   PV→Speicher    = min(geladen, Erzeugung − Einspeisung)
     *   Netz→Speicher  = geladen − PV→Speicher
     *   PV→Haus        = Erzeugung − Einspeisung − PV→Speicher
     *   Speicher→Haus  = entladen
     *   Netz→Haus      = max(0, Bezug − Netz→Speicher)
     *   Haus           = PV→Haus + Speicher→Haus + Netz→Haus
     *   Netzstrom im Haus = min(Bezug, Netz→Haus + min(Netz→Speicher, Speicher→Haus))
     *   Autarkie       = 1 − Netzstrom im Haus / Haus
     *
     * Speicherverluste (geladen − entladen) erreichen das Haus nicht und zählen
     * deshalb nicht als selbst genutzt. Aus dem Netz geladener Strom zählt auch
     * nach dem Umweg über den Speicher als Netzstrom. Ohne Speicher ergibt das
     * die bisherige Formel Eigenverbrauch / (Eigenverbrauch + Bezug).
     *
     * v3.9.0 (V4) — Die gemessene Einspeisung wird nie gekappt: Liegt sie über
     * der Erzeugung (widersprüchlich, meist eine verteilte Erzeugung), fließt
     * sie ganz ins Netz und nichts ins Haus; die Sonne im Bild zeigt dann
     * mindestens die Einspeisung. Bis v3.7 galt PV→Netz = min(Einspeisung,
     * Erzeugung), und die Jahressumme im Bild lag unter der gemessenen.
     *
     * v3.5.0 (F1027) — `$decimals`: Der Tagesfilm rechnet je Viertelstunde mit
     * Mengen unter 0,1 kWh und rundet deshalb feiner; Monat und Jahr bleiben bei
     * einer Stelle.
     *
     * @return array{pv_house:float,pv_battery:float,pv_grid:float,grid_house:float,grid_battery:float,battery_house:float,house:float,grid_in_house:float,autarky:?float}
     */
    public static function flows(float $gen, float $feed, float $grid, float $charged = 0.0, float $discharged = 0.0, int $decimals = 1): array
    {
        [$gen, $feed, $grid, $charged, $discharged] = array_map(fn($v) => max(0.0, $v), [$gen, $feed, $grid, $charged, $discharged]);
        $pvAvail = max(0.0, $gen - $feed);
        $pvBat = min($charged, $pvAvail);
        $gridBat = $charged - $pvBat;
        $f = [
            'pv_house'      => $pvAvail - $pvBat,
            'pv_battery'    => $pvBat,
            'pv_grid'       => $feed,
            'grid_house'    => max(0.0, $grid - $gridBat),
            'grid_battery'  => $gridBat,
            'battery_house' => $discharged,
        ];
        $f['house'] = $f['pv_house'] + $f['battery_house'] + $f['grid_house'];
        $f['grid_in_house'] = min($grid, $f['grid_house'] + min($gridBat, $discharged));
        return self::finishFlow($f, null, $decimals);
    }

    /** Rundet einen Fluss und rechnet die Autarkie aus seinen Summen. */
    private static function finishFlow(array $f, ?int $months = null, int $decimals = 1): array
    {
        foreach ($f as $k => $v) if (is_float($v) || is_int($v)) $f[$k] = round((float)$v, $decimals);
        $f['autarky'] = $f['house'] > 0.1 ? round(1 - $f['grid_in_house'] / $f['house'], 4) : null;
        if ($months !== null) $f['months'] = $months;
        return $f;
    }

    /** Summe zweier Flüsse (Jahr = Summe der Monate); Verbraucher null, solange keiner da ist. */
    private static function addFlows(?array $acc, ?array $f): ?array
    {
        if ($f === null) return $acc;
        if ($acc === null) { unset($f['autarky']); return $f; }
        foreach ($f as $k => $v) {
            if ($k === 'autarky' || $v === null) continue;
            $acc[$k] = ($acc[$k] ?? 0.0) + $v;
        }
        return $acc;
    }

    /**
     * v3.9.0 (V4) — Reihen, die einen Monat nur zum Teil erfassen: weniger als
     * SAME_SPAN_SHARE der Tage der längsten Reihe.
     *
     * @param array<string,int> $days Reihe → erfasste Tage
     * @return list<string>
     */
    public static function partialSeries(array $days): array
    {
        if (count($days) < 2) return [];
        $max = max($days);
        return array_values(array_keys(array_filter($days, fn($d) => $d < self::SAME_SPAN_SHARE * $max)));
    }

    /**
     * v3.10.0 (#40) — Sonnenstrom je Strang eines Monats für die API: Einspeisung an Z2,
     * je Strang (dahinter, vorn) Rolle, Name, Zähler und selbst genutzte kWh. Null ohne
     * Kaskade oder ohne alle drei Reihen in diesem Monat.
     *
     * @param array<string,mixed>|null $cascade CascadeFeed::compute()
     * @return array<string,mixed>|null
     */
    private static function cascadeRow(?array $cascade, string $ym): ?array
    {
        $m = $cascade['monthly'][$ym] ?? null;
        if ($m === null || empty($m['covered'])) return null;
        $strands = [];
        foreach (['behind' => 'behind_kwh', 'front' => 'front_kwh'] as $pos => $field) {
            $strands[] = ['position' => $pos, 'role' => $cascade[$pos]['role'], 'name' => $cascade[$pos]['name'],
                          'meter_ids' => $cascade[$pos]['meter_ids'], 'kwh' => (float)$m[$field],
                          'estimated' => (bool)$m[$pos . '_estimated']];   // v3.10.0 (Skeptiker M5)
        }
        return ['feed_kwh' => (float)$m['feed_kwh'], 'strands' => $strands, 'inconsistent' => (bool)$m['inconsistent'],
                'interpolated' => (bool)$m['interpolated'], 'clamped' => (bool)$m['clamped']];   // v3.10.0 (Skeptiker M5)
    }

    /**
     * v3.10.0 (#40) — Strangwerte eines Jahres: Summe der Monate mit allen Reihen. Summiert wird
     * der Wert für Jahressummen aus CascadeFeed (`$m`, verteilt unbegrenzt), damit die Summe über
     * eine Lücke genau stimmt; die Monatszeile zeigt weiter den begrenzten.
     */
    private static function addCascade(?array $acc, array $c, string $ym, array $m = []): array
    {
        if ($acc === null) {
            $acc = ['months' => 0, 'feed_kwh' => 0.0,
                    'strands' => array_map(fn($s) => ['kwh' => 0.0, 'estimated_months' => 0] + array_diff_key($s, ['estimated' => 1]), $c['strands']),
                    'inconsistent_months' => [], 'interpolated_months' => 0];
        }
        $acc['months']++;
        $acc['feed_kwh'] = round($acc['feed_kwh'] + $c['feed_kwh'], 1);
        foreach ($c['strands'] as $i => $s) {
            $add = (float)($m[$s['position'] . '_sum_kwh'] ?? $s['kwh']);
            $acc['strands'][$i]['kwh'] = round((float)$acc['strands'][$i]['kwh'] + $add, 1);
            // v3.10.0 (Skeptiker M5) — Monate, in denen dieser Strang geschätzt ist (≈ an der Karte)
            if (!empty($s['estimated'])) $acc['strands'][$i]['estimated_months']++;
        }
        if ($c['inconsistent']) $acc['inconsistent_months'][] = $ym;
        if ($c['interpolated']) $acc['interpolated_months']++;
        return $acc;
    }

    /**
     * v3.10.0 (#40) — Wärmepumpe und Wallbox je Monat für den Energiefluss: der eigene
     * Verbrauch (ein Zähler vorn in der Kaskade misst den Strang dahinter mit; bis v3.9 stand
     * dort die ganze Messung von Z1) und, mit Einspeise-Zählwerken in der Kaskade, der
     * Sonnenstrom ihres Strangs. Ohne Kaskade wie bisher.
     *
     * v3.10.0 — `sum_adj`: je Monat und Rolle, was die Jahressumme statt des begrenzten Werts
     * zählt (verteilte Monate unbegrenzt, s. CascadeFeed::compute()).
     *
     * @param array<string,mixed>|null $cascade
     * @return array{has:bool,roles:array<string,bool>,kwh:array<string,array<string,float>>,sum_adj:array<string,array<string,float>>}
     */
    private function deviceKwhByMonth(array $strom, ?array $cascade): array
    {
        $roles = ['heat_pump', 'ev_charger'];
        $out = $this->roleKwhByMonth($strom, 'strom', $roles);
        foreach ($strom['meters'] ?? [] as $pm) {
            $role = \Energietracker\Config\Utilities::roleOf('strom', $pm['meter'] ?? []);
            $id = (string)($pm['meter']['id'] ?? '');
            if (!in_array($role, $roles, true) || $id === '') continue;
            foreach ($strom['meters'] as $sub) {
                if ((string)($sub['meter']['parent_meter_id'] ?? '') !== $id) continue;
                foreach ($sub['monthly'] ?? [] as $m) {
                    $ym = (string)($m['ym'] ?? '');
                    if (isset($out['kwh'][$ym][$role])) $out['kwh'][$ym][$role] = max(0.0, $out['kwh'][$ym][$role] - (float)($m['kwh'] ?? 0));
                }
            }
        }
        if ($cascade !== null) {
            foreach (['front', 'behind'] as $pos) {
                $role = $cascade[$pos]['role'];
                if (!isset($out['roles'][$role])) continue;
                $sum = CascadeFeed::shareFor($cascade, $cascade[$pos]['meter_ids'], true);
                foreach (CascadeFeed::shareFor($cascade, $cascade[$pos]['meter_ids']) as $ym => $kwh) {
                    $out['kwh'][$ym][$role] = ($out['kwh'][$ym][$role] ?? 0.0) + $kwh;
                    $d = (float)($sum[$ym] ?? $kwh) - $kwh;
                    if (abs($d) > 1e-9) $out['sum_adj'][$ym][$role] = ($out['sum_adj'][$ym][$role] ?? 0.0) + $d;
                }
            }
        }
        $out['sum_adj'] ??= [];
        return $out;
    }

    /** Wärmepumpe und Wallbox eines Monats am Fluss (null ohne Zähler dieser Rolle). */
    private function withDevices(array $flow, array $row): array
    {
        $flow['heat_pump']  = $row['heat_pump_kwh'];
        $flow['ev_charger'] = $row['ev_charger_kwh'];
        return $flow;
    }

    /**
     * v3.4.0 (F1026) — kWh je Monat der Zähler einer Art mit bestimmten Rollen
     * (Speicher bei PV-Erzeugung, Wärmepumpe und Wallbox beim Strom). Zähler
     * mit einer dieser Rollen zählen, auch als Subzähler: Sie schlüsseln auf,
     * was das Haus verbrauchte bzw. der Speicher bewegte.
     *
     * @return array{has:bool,roles:array<string,bool>,kwh:array<string,array<string,float>>}
     */
    private function roleKwhByMonth(array $util, string $utility, array $roles): array
    {
        $out = ['has' => false, 'roles' => [], 'kwh' => []];
        foreach ($util['meters'] ?? [] as $pm) {
            $role = \Energietracker\Config\Utilities::roleOf($utility, $pm['meter'] ?? []);
            if (!in_array($role, $roles, true)) continue;
            $out['has'] = true;
            $out['roles'][$role] = true;
            foreach ($pm['monthly'] ?? [] as $m) {
                $ym = (string)($m['ym'] ?? '');
                if ($ym === '') continue;
                $out['kwh'][$ym][$role] = ($out['kwh'][$ym][$role] ?? 0.0) + (float)($m['kwh'] ?? 0);
            }
        }
        return $out;
    }

    /**
     * v3.1.0 (H7, CALC-29) — Speicher je Jahr aus den Zählern mit den Rollen
     * battery_charge und battery_discharge: geladen, entladen, Verluste,
     * Wirkungsgrad, Vollzyklen (nur mit battery_capacity_kwh am Ladezähler).
     * Die Quoten für Eigenverbrauch und Autarkie ändern sich dadurch nicht.
     *
     * @return array<int,array<string,mixed>>
     */
    private function batteryByYear(array $erzeugung): array
    {
        $acc = []; $capacity = 0.0;
        foreach ($erzeugung['meters'] ?? [] as $pm) {
            $role = \Energietracker\Config\Utilities::roleOf('pv_erzeugung', $pm['meter'] ?? []);
            if (!in_array($role, ['battery_charge', 'battery_discharge'], true)) continue;
            if ($role === 'battery_charge') $capacity += (float)($pm['meter']['battery_capacity_kwh'] ?? 0);
            foreach ($pm['monthly'] ?? [] as $m) {
                $yr = (int)($m['year'] ?? 0);
                $acc[$yr][$role] = ($acc[$yr][$role] ?? 0.0) + (float)($m['kwh'] ?? 0);
            }
        }
        $out = [];
        foreach ($acc as $yr => $v) {
            $in = (float)($v['battery_charge'] ?? 0); $outKwh = (float)($v['battery_discharge'] ?? 0);
            $out[$yr] = [
                'charged_kwh'    => round($in, 1),
                'discharged_kwh' => round($outKwh, 1),
                'losses_kwh'     => $in > 0 && $outKwh > 0 ? round($in - $outKwh, 1) : null,
                'efficiency_pct' => $in > 0 && $outKwh > 0 ? round($outKwh / $in * 100, 1) : null,
                'full_cycles'    => $capacity > 0 ? round($in / $capacity, 1) : null,
            ];
        }
        return $out;
    }

    /**
     * v3.1.0 (H7, CALC-29) — Amortisation, wenn am Erzeugungszähler eine
     * Investition steht: Nutzen = vermiedener Bezug + Einspeiseerlös seit der
     * Inbetriebnahme; ist die Investition noch nicht zurück, die Hochrechnung mit
     * dem Nutzen der letzten zwölf Monate. Ohne Investition null.
     *
     * v3.15.1 (#155) — ein Monat, dessen Ersparnis unbekannt ist, zählt nicht mehr als 0 €: Für den Nutzen je Jahr gilt je
     * Kalendermonat der jüngste bekannte (ohne Lücken sind das die letzten zwölf). Ersparnis und Einspeiseerlös haben je
     * ihr eigenes Mittel, denn der Erlös braucht keinen Strompreis. Additiv dazu:
     *   months                   Kalendermonate hinter dem Nutzen je Jahr, unter 12 ist er hochgerechnet
     *   months_without_price     Monate mit Eigenverbrauch, aber ohne Arbeitspreis des Stroms
     *   months_without_readings  Monate mit Erzeugung, bevor der Strom abgelesen wurde. Monate nach der letzten Ablesung sind
     *                            keine Lücke (die Ablesung kommt noch).
     * In `benefit_to_date_eur` fehlen diese Monate, das Datum liegt dann eher zu spät.
     *
     * @param array<string,array<string,bool>> $seen ym → Reihen mit Daten in diesem Monat
     * @return array<string,mixed>|null
     */
    private function payback(array $genMeters, array $monthly, array $seen): ?array
    {
        $inv = 0.0; $since = null;
        foreach ($genMeters as $m) {
            if (!isset($m['investment_eur']) || !is_numeric($m['investment_eur'])) continue;
            $inv += (float)$m['investment_eur'];
            $c = (string)($m['commissioned_on'] ?? '');
            if ($c !== '' && ($since === null || $c < $since)) $since = $c;
        }
        if ($inv <= 0) return null;
        $sinceYm = $since !== null ? substr($since, 0, 7) : null;
        $cum = 0.0; $breakEven = null;
        $saved = []; $revenue = [];   // Kalendermonat → jüngster bekannter Betrag
        $withoutPrice = 0; $withoutReading = []; $lastReading = null;
        foreach ($monthly as $row) {
            $ym = (string)$row['ym'];
            if ($sinceYm !== null && $ym < $sinceYm) continue;
            $feedIn = (float)($row['feed_in_revenue_eur'] ?? 0);
            $cum += (float)($row['savings_eur'] ?? 0) + $feedIn;
            if ($breakEven === null && $cum >= $inv) $breakEven = $ym;
            $month = (int)$row['month'];
            if ($row['savings_eur'] !== null && !isset($row['price_missing_days'])) $saved[$month] = (float)$row['savings_eur'];
            if (self::lacksPrice($row)) $withoutPrice++;
            if ($feedIn !== 0.0 || !empty($seen[$ym]['einspeisung_kwh'])) $revenue[$month] = $feedIn;
            if (!empty($seen[$ym]['bezug_kwh'])) $lastReading = $ym;
            elseif (!empty($seen[$ym]['erzeugung_kwh'])) $withoutReading[] = $ym;
        }
        if ($lastReading !== null) $withoutReading = array_filter($withoutReading, fn($ym) => $ym < $lastReading);
        $parts = array_filter([$saved, $revenue]);
        $perYear = $parts !== [] ? array_sum(array_map(fn($p) => array_sum($p) * 12 / count($p), $parts)) : null;
        $projected = false;
        if ($breakEven === null && $perYear !== null && $perYear > 0 && $monthly !== []) {
            $left = (int)ceil(($inv - $cum) / ($perYear / 12));
            $breakEven = date('Y-m', (int)strtotime(end($monthly)['ym'] . "-01 +$left months"));
            $projected = true;
        }
        return [
            'investment_eur'      => round($inv, 2),
            'commissioned_on'     => $since,
            'benefit_to_date_eur' => round($cum, 2),
            'avg_benefit_12m_eur' => $perYear !== null ? round($perYear, 2) : null,
            'years_to_break_even' => $perYear !== null && $perYear > 0 ? round($inv / $perYear, 1) : null,
            'break_even_ym'       => $breakEven,
            'break_even_projected' => $projected,
            'months'               => $parts !== [] ? min(array_map('count', $parts)) : 0,
            'months_without_price' => $withoutPrice,
            'months_without_readings' => count($withoutReading),
        ];
    }

    /** v3.15.1 (#155) — Eigenverbrauch bekannt, Arbeitspreis des Stroms nicht: Die Ersparnis des Monats ist unbekannt. */
    private static function lacksPrice(array $row): bool
    {
        return $row['covered'] && $row['bezug_price_ct'] === null && (float)($row['eigenverbrauch_kwh'] ?? 0) > 0;
    }

    /**
     * v2.10.0 (CALC-18) — Bezugsarbeitspreis je Monat (ct/kWh), mengengewichtet
     * über die Stromzähler, die in Summen zählen. Grundpreis gehört nicht dazu:
     * Eigenverbrauch spart nur den Arbeitspreis.
     *
     * @return array<string,float>
     */
    private function bezugPrices(array $strom): array
    {
        $acc = [];
        foreach ($strom['meters'] ?? [] as $pm) {
            // v3.9.0 (F1032) — mit Rest-Abrechnung je Vertrag gewichtet mit seiner Menge, Subzähler
            // mit eigenem Vertrag eingeschlossen (sonst stünde der Restpreis für die ganze Messung)
            if (!MeterService::countsInTotals($pm['meter'] ?? []) && !$this->consumption->isDeductingSubmeter('strom', $pm['meter'] ?? [])) continue;
            foreach ($pm['monthly'] ?? [] as $m) {
                $wp = $m['working_price_ct'] ?? null;
                // v3.15.1 (#155) — ein Vertrag ohne Arbeitspreis in diesem Monat: Die Zeile trägt 0 ct, bekannt ist nichts
                if ($wp === null || !empty($m['price_missing'])) continue;
                $k = max(0.0, ConsumptionService::billedQuantity($m));
                $ym = (string)$m['ym'];
                $acc[$ym][0] = ($acc[$ym][0] ?? 0.0) + (float)$wp * ($k > 0 ? $k : 1.0);
                $acc[$ym][1] = ($acc[$ym][1] ?? 0.0) + ($k > 0 ? $k : 1.0);
            }
        }
        return array_map(fn($a) => $a[0] / $a[1], $acc);
    }

    /** Wert der PV im Monat: vermiedener Bezug (Eigenverbrauch × Arbeitspreis) und Einspeiseerlös. */
    private function addValue(array &$row, ?float $priceCt): void
    {
        $row['feed_in_revenue_eur'] = round((float)($row['_revenue'] ?? 0.0), 2);
        unset($row['_revenue']);
        // v3.14.0 (Paket A1, additiv) — weicht die Menge des Erlöses vom Monatswert ab (nach der Sonne verteilt): sie
        if (isset($row['_feed_billed'])) {
            $billed = round((float)$row['_feed_billed'], 1);
            if ($billed !== round((float)$row['einspeisung_kwh'], 1)) $row['feed_in_billed_kwh'] = $billed;
            unset($row['_feed_billed']);
        }
        $row['bezug_price_ct'] = $priceCt !== null ? round($priceCt, 4) : null;
        $row['savings_eur'] = $row['covered'] && $priceCt !== null && $row['eigenverbrauch_kwh'] !== null
            ? round($row['eigenverbrauch_kwh'] * $priceCt / 100.0, 2) : null;
    }

    /**
     * Setzt die abgeleiteten Felder eigenverbrauch_kwh, eigenverbrauchsquote
     * und autarkiequote. Quoten sind null, wenn der Nenner nicht ≥ 0.1 kWh
     * ist (vermeidet sinnlose 0/0-Anzeigen in Wintermonaten ohne Erzeugung).
     */
    private function enrichRow(array &$row): void
    {
        $erz  = (float)$row['erzeugung_kwh'];
        $eins = (float)$row['einspeisung_kwh'];
        $bez  = (float)$row['bezug_kwh'];

        // Eigenverbrauch kann nie negativ sein (Erzeugungszähler ≥
        // Einspeisezähler). Bei Datenfehlern auf 0 klemmen.
        $eigen = max(0.0, $erz - $eins);
        $row['eigenverbrauch_kwh'] = round($eigen, 1);

        $row['eigenverbrauchsquote'] = $erz > 0.1
            ? round($eigen / $erz, 4)
            : null;
        $row['autarkiequote'] = ($eigen + $bez) > 0.1
            ? round($eigen / ($eigen + $bez), 4)
            : null;

        // Anzeige-Rundung der Roh-kWh-Werte (mehrere Aufrufer schreiben rein).
        $row['bezug_kwh']        = round($bez,  1);
        $row['einspeisung_kwh']  = round($eins, 1);
        $row['erzeugung_kwh']    = round($erz,  1);
    }

    /** @return array{ym:string,year:int,month:int,bezug_kwh:float,einspeisung_kwh:float,erzeugung_kwh:float} */
    private function emptyRow(string $ym): array
    {
        [$yr, $mn] = array_map('intval', explode('-', $ym));
        return [
            'ym' => $ym, 'year' => $yr, 'month' => $mn,
            'bezug_kwh' => 0.0, 'einspeisung_kwh' => 0.0, 'erzeugung_kwh' => 0.0,
        ];
    }
}
