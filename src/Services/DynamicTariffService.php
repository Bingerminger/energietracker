<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Country\De\DeData;
use Energietracker\Country\Registry;
use Energietracker\Http\NotFoundException;

/**
 * v3.15.0 (B4, #88, E56) — „Lohnt sich ein dynamischer Tarif?“: jedes dynamische Angebot eines Stromzählers über die
 * letzten zwölf vollen Monate gegen das, was die Rechnung tatsächlich gekostet hat. Ergebnis ist eine **Spanne mit
 * Annahmen**, keine Scheingenauigkeit.
 *
 * Je Monat eine Grundlage (`basis`), in dieser Reihenfolge:
 *   own            eigener Verbrauch je Viertelstunde gegen den Börsenpreis je Viertelstunde (ab 90 % Abdeckung, derselbe
 *                  gewichtete Preis wie im Rückblick: FlexibilityService::weightedSpot). Vor dem 01.10.2025 ist das der
 *                  Stundenpreis in allen vier Viertelstunden (`resolution` 60), danach der Viertelstundenpreis (15);
 *                  der Tag steht im Länderkern (De\DeData::MARKET_PRICES `quarter_hour_from`).
 *   month_mean     Monatsmittel der Börse (Monatsreihe oder Mittel der geladenen Viertelstundenpreise), Annahme
 *                  „gleichmäßig über den Tag“.
 *   previous_year  Monatsmittel desselben Monats eines Vorjahres (bis drei Jahre), Annahme.
 *   missing        kein Börsenpreis: genannt, nicht in der Summe (bis v3.14 still der Vormonat).
 *   no_real        nicht oder nur zum Teil abgerechnet (kein Vertrag, Beginn, Ende oder Lücke im Monat, Preis fehlt):
 *                  genannt, nicht in der Summe (v3.15.1, #134: ComparableMonths::fullyBilled).
 *
 * Was die Spanne treibt:
 *   Tagesverlauf   Monate mit Monatsmittel liegen zwischen kleinstem und größtem eigenem Profilfaktor (eigener gewichteter
 *                  Preis ÷ Börsenmittel des Monats, nur Monate mit Mittel ab 1 ct), immer einschließlich 1 (gleichmäßig).
 *                  Ohne eigene Monate (E80): je Monat der Faktor aus seinen Viertelstundenpreisen unter zwei benannten
 *                  Lastformen, „gleichmäßig“ (1) gegen „abends doppelt“ (`profile` = shapes); ohne Viertelstundenpreise
 *                  kein Band (`profile` = unknown). Kein Standardlastprofil: Die Profile des BDEW sind ohne Lizenz
 *                  veröffentlicht (Lektion 98, Entscheidung E80).
 *   Messsystem     Ein dynamischer Tarif setzt ein intelligentes Messsystem voraus (§ 41a Abs. 2 EnWG). Ohne `imsys` am
 *                  Zähler: unteres Ende 0 €, Vorgabe und oberes Ende die Obergrenze für das intelligente Messsystem
 *                  beim Jahresverbrauch minus die Obergrenze des heutigen Geräts (mME; konventionell/unbekannt 0);
 *                  beim Einbau auf Wunsch einmalig bis METERING_ONE_OFF_EUR im oberen Ende. Ein Betrag am Angebot
 *                  (`dynamic.metering_eur_year`) gilt als Punktwert. Obergrenzen, nicht der echte Preis.
 *   fehlende Monate verkürzen den Zeitraum der Aussage; sie werden genannt.
 *
 * Vorzeichen: `delta_eur` = dynamisch − tatsächlich, positiv heißt „hätte mehr gekostet“ (wie `costChange` der Oberfläche).
 */
final class DynamicTariffService
{
    /** Monate des Rückblicks der Karte (die letzten vollen Monate vor dem Stichtag). */
    public const MONTHS = 12;
    /** Profilfaktoren nur aus Monaten mit einem Börsenmittel ab diesem Wert (ct/kWh): kleine Mittel machen Faktoren wild. */
    public const MIN_MEAN_CT_FOR_FACTOR = 1.0;
    /**
     * E80 — die zweite Lastform ohne eigene Viertelstunden, „abends doppelt“: von 17 bis 21 Uhr Ortszeit zählt jede
     * Viertelstunde doppelt, sonst einfach. Die erste ist „gleichmäßig“ (jede Viertelstunde gleich). Selbst gewählt und an
     * der Karte als Annahme benannt; kein Standardlastprofil.
     */
    public const EVENING_FROM_MINUTE = 17 * 60;
    public const EVENING_TO_MINUTE = 21 * 60;
    public const EVENING_WEIGHT = 2.0;

    public function __construct(
        private ConsumptionService $consumption,
        private ContractService $contracts,
        private MeterService $meters,
        private MarketPriceService $market,
        private FlexibilityService $flex,
        private SettingsService $settings,
    ) {}

    /** @return array<string,mixed> */
    public function check(string $meterId, string $today, string $utility = 'strom'): array
    {
        $quarterFrom = (string)DeData::MARKET_PRICES[0]['value']['quarter_hour_from'];
        $supported = $utility === 'strom';
        $meter = Utilities::exists($utility) ? $this->meters->target($utility, $meterId) : null;
        if (!$meter) throw new NotFoundException('meter');
        $toYm = substr(ContractService::addMonthsClamped(substr($today, 0, 7) . '-01', -1), 0, 7);
        $fromYm = substr(ContractService::addMonthsClamped(substr($today, 0, 7) . '-01', -self::MONTHS), 0, 7);
        // dynamische Tarife gibt es nur für Strom (ContractService: errors.contract.dynamicShadowOnly)
        $monthly = !$supported ? [] : array_values(array_filter($this->consumption->forMeter('strom', $meter, null, $today),
            fn($m) => ($m['ym'] ?? '') >= $fromYm && ($m['ym'] ?? '') <= $toYm));
        $out = [
            'supported' => $supported,
            'meter_id' => $meterId, 'today' => $today,
            'period' => ['from' => $monthly ? $monthly[0]['ym'] : null, 'to' => $monthly ? $monthly[count($monthly) - 1]['ym'] : null,
                         'months' => count($monthly)],
            'quarter_hour_from' => $quarterFrom,
            'attribution' => $this->market->get()['attribution'],
            'offers' => [], 'metering' => null, 'load_months' => [], 'load_for' => null, 'series_missing' => [],
        ];
        if ($monthly === []) return $out;

        // v3.15.1 (#135) — der Lastgang, den der Vertrag dieses Ziels rechnet (ohne Subzähler mit eigenem Vertrag, Gruppe
        // summiert); fehlt dafür eine Reihe, steht hier welche (additiv)
        $out['series_missing'] = $this->flex->missingSeries('strom', $meterId, $fromYm, $toYm);
        $weighted = $this->flex->weightedSpot('strom', $meterId, $fromYm, $toYm);
        $coverage = $this->flex->monthCoverage('strom', $meterId, $fromYm, $toYm);
        // Viertelstundenpreise, die sich zu laden lohnen: eigener Verbrauch da, Preise fehlen
        foreach ($coverage as $ym => $cv) {
            if ($cv['energy_coverage'] >= FlexibilityService::MIN_COVERAGE && $cv['price_coverage'] < FlexibilityService::MIN_COVERAGE) {
                $out['load_months'][] = ['year' => (int)substr($ym, 0, 4), 'month' => (int)substr($ym, 5, 2)];
            }
        }
        // wofür sich das Laden lohnt: eigene Viertelstunden (`own`) oder, ohne sie, die zwei Lastformen (`shapes`)
        if ($out['load_months'] !== []) $out['load_for'] = 'own';
        // Profilfaktoren der eigenen Monate (Band für Monate mit Monatsmittel)
        $factors = [];
        foreach ($weighted as $ym => $w) {
            $mean = $coverage[$ym]['mean_ct'] ?? null;
            if ($mean !== null && $mean >= self::MIN_MEAN_CT_FOR_FACTOR) $factors[$ym] = $w / $mean;
        }
        // gerechnet wird ungerundet; gerundet nur in der Ausgabe (offer)
        $band = $factors ? ['low' => min(1.0, min($factors)), 'high' => max(1.0, max($factors)), 'months' => count($factors)] : null;
        // E80 — ohne eigene Viertelstunden: Faktor je Monat aus den Preisen des Monats unter zwei benannten Lastformen
        // („gleichmäßig“ gegen „abends doppelt“); die Monate ohne Viertelstundenpreise lohnen das Laden
        $shapes = [];
        if ($band === null) {
            $shapePrices = $this->flex->shapePrices(substr(ContractService::addMonthsClamped($fromYm . '-01', -36), 0, 7), $toYm,
                self::EVENING_FROM_MINUTE, self::EVENING_TO_MINUTE, self::EVENING_WEIGHT);
            foreach ($shapePrices as $ym => $s) {
                if ($s['flat_ct'] !== null && $s['flat_ct'] >= self::MIN_MEAN_CT_FOR_FACTOR) $shapes[$ym] = $s['evening_ct'] / $s['flat_ct'];
            }
            if ($weighted === [] && $out['load_months'] === []) {
                foreach ($monthly as $m) {
                    $ym = (string)$m['ym'];
                    if (($shapePrices[$ym]['coverage'] ?? 0.0) < FlexibilityService::MIN_COVERAGE) {
                        $out['load_months'][] = ['year' => (int)substr($ym, 0, 4), 'month' => (int)substr($ym, 5, 2)];
                    }
                }
                if ($out['load_months'] !== []) $out['load_for'] = 'shapes';
            }
        }

        $kwhYear = 0.0;
        foreach ($monthly as $m) $kwhYear += ConsumptionService::billedQuantity($m);
        $kwhYear = $kwhYear / count($monthly) * 12;
        $out['metering'] = $this->metering($meter, $today, $kwhYear);

        // v3.15.1 (#134) — nur Monate, die ganz abgerechnet sind, und dieselben festen Kosten auf beiden Seiten
        $same = new ComparableMonths($this->consumption, $this->contracts, $this->meters);
        $billed = $same->fullyBilled('strom', $meter, $monthly, $today);
        $offers = array_values(array_filter($this->contracts->list('strom', $meterId),
            fn($c) => !empty($c['is_shadow']) && ($c['price_model'] ?? null) === 'dynamic'));
        foreach ($offers as $c) {
            $c = $this->consumption->contractView('strom', $meter, $c);
            $out['offers'][] = $this->offer($c, $monthly, $billed, $same->offerExtras('strom', $meter, $c, array_keys($billed)),
                $weighted, $coverage, $band, $shapes, $out['metering'], $quarterFrom);
        }
        // v3.15.0 (b4c, #88, additiv, nur wenn gesetzt) — ein Börsenpreis der Karte stammt (auch nur zum Teil) aus der
        // Ausweichquelle Energy-Charts: Die Karte nennt dann beide Quellen
        foreach ($out['offers'] as $o) {
            foreach ($o['months'] as $row) if (isset($row['spot_source'])) { $out['energy_charts'] = true; break 2; }
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $monthly
     * @param array<string,true> $billed ganz abgerechnete Monate (ComparableMonths::fullyBilled)
     * @param array<string,float> $extras feste Kosten neben dem Grundpreis je Monat (ComparableMonths::offerExtras)
     * @param array<string,float> $weighted
     * @param array<string,array<string,mixed>> $coverage
     * @param array{low:float,high:float,months:int}|null $band
     * @param array<string,float> $shapes JJJJ-MM → Faktor „abends doppelt“ ÷ „gleichmäßig“ (nur ohne eigenes Band)
     * @param array<string,mixed> $metering
     * @return array<string,mixed>
     */
    private function offer(array $c, array $monthly, array $billed, array $extras, array $weighted, array $coverage, ?array $band, array $shapes, array $metering, string $quarterFrom): array
    {
        $usedShapes = [];
        $d = (array)($c['dynamic'] ?? []);
        $vat = (float)($d['vat_pct'] ?? MarketPriceService::DEFAULT_VAT_PCT) / 100;
        $markup = (float)($d['markup_ct_per_kwh'] ?? 0);
        $base = (float)($d['base_eur_month'] ?? 0);
        // nur ein Wert, den der Schreibweg nähme (0 bis 1 000); die Sicherung prüft `dynamic` nicht
        $entered = isset($d['metering_eur_year']) && is_numeric($d['metering_eur_year'])
            && (float)$d['metering_eur_year'] >= 0 && (float)$d['metering_eur_year'] <= 1000 ? (float)$d['metering_eur_year'] : null;
        $months = []; $t = ['kwh' => 0.0, 'real' => 0.0, 'dyn' => 0.0, 'lo' => 0.0, 'hi' => 0.0];
        $counts = ['own' => 0, 'month_mean' => 0, 'previous_year' => 0, 'missing' => 0, 'no_real' => 0];
        $missing = []; $noReal = [];
        foreach ($monthly as $m) {
            $ym = (string)$m['ym'];
            $kwh = ConsumptionService::billedQuantity($m);
            $row = ['ym' => $ym, 'kwh' => round($kwh, 1)];
            if (isset($weighted[$ym])) {
                $spot = $lo = $hi = (float)$weighted[$ym];
                $mean = $coverage[$ym]['mean_ct'] ?? null;
                $row += ['basis' => 'own', 'resolution' => $ym . '-01' >= $quarterFrom ? 15 : 60,
                         'coverage' => $coverage[$ym]['coverage'] ?? null,
                         'profile_factor' => $mean !== null && $mean >= self::MIN_MEAN_CT_FOR_FACTOR ? round($spot / $mean, 3) : null];
            } else {
                $mc = $this->market->monthCt($ym);
                if ($mc === null) { $counts['missing']++; $missing[] = $ym; $months[] = $row + ['basis' => 'missing']; continue; }
                $spot = (float)$mc['ct'];
                // Band: eigene Monate, sonst die zwei Lastformen dieses Monats (bzw. des Vorjahresmonats, dessen Preis gilt)
                $shape = $band === null ? ($shapes[(string)$mc['from']] ?? null) : null;
                [$lo, $hi] = $spot <= 0 ? [$spot, $spot]
                    : ($band !== null ? [$spot * $band['low'], $spot * $band['high']]
                    : ($shape !== null ? [$spot * min(1.0, $shape), $spot * max(1.0, $shape)] : [$spot, $spot]));
                $row += $mc['assumed'] ? ['basis' => 'previous_year', 'from' => $mc['from']] : ['basis' => 'month_mean'];
                if ($shape !== null && $spot > 0) $row['shape_factor'] = round($shape, 4);
            }
            // ein Vergleichsbetrag braucht einen Vertrag mit Arbeitspreis im ganzen Monat (ohne Vertrag steht dort 0 €, mit
            // einem Teil des Monats die Rechnung dieser Tage; bis v3.15.0 zählte ein solcher Monat gegen das volle Angebot)
            if (!isset($billed[$ym])) {
                $counts['no_real']++; $noReal[] = $ym; $months[] = ['ym' => $ym, 'kwh' => round($kwh, 1), 'basis' => 'no_real']; continue;
            }
            if (isset($row['shape_factor'])) $usedShapes[] = $row['shape_factor'];
            $counts[$row['basis']]++;
            $bonus = $this->contracts->bonusForMonth($c, (int)substr($ym, 0, 4), (int)substr($ym, 5, 2));
            // v3.15.1 (#134) — `cost` der Rechnung ist schon um Modul 1 (§ 14a) gemindert; es bleibt bei jedem Lieferanten
            $fixed = $base + ($extras[$ym] ?? 0.0);
            $cost = fn(float $p): float => $kwh * ($p * (1 + $vat) + $markup) / 100.0 + $fixed - $bonus;
            $dyn = $cost($spot);
            $real = (float)$m['cost'];
            $row += ['spot_ct' => round($spot, 3), 'spot_ct_low' => round($lo, 3), 'spot_ct_high' => round($hi, 3),
                     'dynamic_ct' => round($spot * (1 + $vat) + $markup, 3),
                     'dynamic_eur' => round($dyn, 2), 'dynamic_eur_low' => round($cost($lo), 2), 'dynamic_eur_high' => round($cost($hi), 2),
                     'real_eur' => round($real, 2)];
            // v3.15.0 (b4c, #88, additiv, nur wenn gesetzt) — Herkunft des Börsenpreises: der Monat, dessen Preis gilt (eigener bzw.
            // Vorjahresmonat), hat Werte aus der Ausweichquelle Energy-Charts
            if ($this->market->fromEnergyCharts((string)($row['from'] ?? $ym))) $row['spot_source'] = MarketPriceService::SOURCE_ENERGY_CHARTS;
            $months[] = $row;
            $t['kwh'] += $kwh; $t['real'] += $real; $t['dyn'] += $dyn; $t['lo'] += $cost($lo); $t['hi'] += $cost($hi);
        }
        $n = $counts['own'] + $counts['month_mean'] + $counts['previous_year'];
        // Messsystem für die gerechneten Monate
        if ($entered !== null) {
            $mPoint = $mLo = $mHi = $entered * $n / 12;
            $meteringBasis = 'entered';
        } else {
            $mPoint = $mHi = (float)($metering['extra_eur_year'] ?? 0) * $n / 12;
            $mLo = 0.0;
            $meteringBasis = ($metering['extra_eur_year'] ?? 0) > 0 ? 'cap' : 'none';
        }
        $oneOff = $n > 0 ? (float)($metering['one_off_eur'] ?? 0) : 0.0;
        $label = (string)(($c['shadow_label'] ?? '') ?: ($c['tariff_name'] ?? '') ?: ($c['provider'] ?? '') ?: $c['id']);
        return [
            'contract_id' => (string)$c['id'],
            'label' => $label,
            'inputs' => ['markup_ct_per_kwh' => $markup, 'base_eur_month' => $base, 'vat_pct' => round($vat * 100, 2), 'metering_eur_year' => $entered],
            'months' => $months,
            'counts' => $counts,
            'missing_months' => $missing,
            'no_real_months' => $noReal,
            'profile' => $counts['own'] > 0 && $counts['month_mean'] + $counts['previous_year'] === 0 ? 'own'
                : ($band !== null ? 'own_band' : ($usedShapes !== [] ? 'shapes' : 'unknown')),
            'profile_band' => $band !== null ? ['low' => round($band['low'], 4), 'high' => round($band['high'], 4), 'months' => $band['months']]
                : ($usedShapes !== [] ? ['low' => round(min(1.0, min($usedShapes)), 4), 'high' => round(max(1.0, max($usedShapes)), 4), 'months' => count($usedShapes)] : null),
            'totals' => $n === 0 ? null : [
                'months' => $n,
                'kwh' => round($t['kwh'], 1),
                'real_eur' => round($t['real'], 2),
                'dynamic_eur' => round($t['dyn'], 2),
                'dynamic_eur_low' => round($t['lo'], 2),
                'dynamic_eur_high' => round($t['hi'], 2),
                'metering_basis' => $meteringBasis,
                'metering_eur' => round($mPoint, 2),
                'metering_eur_low' => round($mLo, 2),
                'metering_eur_high' => round($mHi, 2),
                'one_off_eur' => round($oneOff, 2),
                'delta_eur' => round($t['dyn'] + $mPoint - $t['real'], 2),
                'delta_eur_low' => round($t['lo'] + $mLo - $t['real'], 2),
                'delta_eur_high' => round($t['hi'] + $mHi + $oneOff - $t['real'], 2),
            ],
        ];
    }

    /**
     * Mehrkosten des intelligenten Messsystems aus den Obergrenzen im Länderkern (MsbG), je Jahr; dazu der Einmalbetrag
     * beim Einbau auf Wunsch. Hat der Zähler schon ein intelligentes Messsystem, entfällt beides.
     * v3.15.1 (#135) — eine Gruppe hat das Gerät, das alle ihre Zählwerke haben; sonst ist es unbekannt.
     *
     * @param array<string,mixed> $meter
     * @return array<string,mixed>
     */
    private function metering(array $meter, string $today, float $kwhYear): array
    {
        $devices = array_unique(array_map(fn($m) => is_string($m['metering_device'] ?? null) ? $m['metering_device'] : null,
            empty($meter['is_group']) ? [$meter] : $this->meters->groupSumMembers('strom', (string)$meter['id'])), SORT_REGULAR);
        $device = count($devices) === 1 ? reset($devices) : null;
        $base = ['device' => $device, 'kwh_year' => round($kwhYear), 'case' => null, 'cap_eur' => null, 'current_cap_eur' => null,
                 'rule' => null, 'extra_eur_year' => 0.0, 'one_off_eur' => 0.0];
        if ($device === 'imsys') return $base;
        $rights = Registry::current($this->settings)->rights();
        $cap = $rights->meteringCap($today, 'imsys', $kwhYear);
        if ($cap === null || $cap['cap_eur'] === null) return $base;
        $current = $device === 'mme' ? $rights->meteringCap($today, 'mme', $kwhYear) : null;
        $currentEur = $current !== null && $current['cap_eur'] !== null ? (float)$current['cap_eur'] : 0.0;
        $oneOff = $cap['case'] === 'imsys_optional' ? (float)($rights->meteringOneOffEur($today) ?? 0.0) : 0.0;
        return ['case' => $cap['case'], 'cap_eur' => (float)$cap['cap_eur'], 'current_cap_eur' => $currentEur, 'rule' => $cap['rule'],
                'extra_eur_year' => round(max(0.0, (float)$cap['cap_eur'] - $currentEur), 2), 'one_off_eur' => $oneOff] + $base;
    }
}
