<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Countries;
use Energietracker\Config\Rights;
use Energietracker\Config\Utilities;
use Energietracker\Country\De\DeData;
use Energietracker\Country\Registry;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;

/**
 * v3.1.0 (Paket H4, B4/CALC-27) — Der CO₂-Preis im Brennstoff.
 *
 * Seit 2021 steckt im Preis für Gas und Heizöl der CO₂-Preis des
 * Brennstoffemissionshandels (BEHG). Dieser Dienst weist ihn aus: je
 * Verbrauchsart und Jahr die Emissionen nach den Standardfaktoren des BEHG
 * (nicht den BAFA-Faktoren der CO₂-Bilanz mit Vorkette), der maßgebliche Preis
 * in €/t und daraus der Betrag — netto und mit Umsatzsteuer. Das ist ein Ausweis,
 * kein Aufschlag: Der Betrag steckt schon im Arbeitspreis.
 *
 * Quellen der Emissionen, in dieser Reihenfolge:
 *   bill      die Versorgerrechnung (`<art>/bills.json`, Feld co2), Paket H5; v3.15.1 (#151) — Tage des Jahres ohne eine
 *             solche Rechnung aus dem Verbrauch (besideBills)
 *   contract  der Netz-Emissionsfaktor aus dem Fernwärmevertrag (co2_g_per_kwh, CALC-31)
 *   computed  Verbrauch × Standardfaktor (Gas je kWh Brennwert, Heizöl je kWh Heizwert)
 * Fernwärme ohne Angabe des Versorgers erscheint nicht (es gibt keinen
 * Standardfaktor), Pellets und Strom nie (nicht im BEHG). Heizwärme rechnet mit
 * dem Faktor ihres Energieträgers als Näherung (`approx`).
 * v3.15.0 (co2) — Fernwärme aus Anlagen im EU-ETS 1 (Angabe `co2_heat_ets1` am Vertrag): Preis je Jahr der
 * Rechnungsstellung (heatEts1Price); ohne Angabe der BEHG-Preis mit Spanne (`range_eur_gross`).
 *
 * Dazu die Stufe nach CO2KostAufG (Anlage zu §§ 5–7): kg CO₂ je m² Wohnfläche
 * und Jahr, auf eine Nachkommastelle gerundet, zehn Stufen; Grundlage der
 * Aufteilung zwischen Mieter und Vermieter (Co2SplitService).
 *
 * Nur in Ländern mit Schema (`Countries::co2Scheme`, heute DE: behg).
 */
final class Co2CostService
{
    /**
     * Obergrenze (exklusiv) in kg CO₂/(m²·a) → Anteil des Vermieters in %. Anlage CO2KostAufG.
     * v3.15.0 (N1027) — Alias auf den Länderkern (De\DeData::CO2_SPLIT_STAGES); gilt, solange die Liste eine Zeile hat.
     */
    public const CO2KOSTAUFG_STAGES = DeData::CO2_SPLIT_STAGES[0]['value'];

    /** Verbrauchsarten, die einen CO₂-Preis tragen können. */
    public const UTILITIES = ['gas', 'heizoel', 'fernwaerme', 'waerme'];

    /**
     * v3.15.1 (#151) — So viele Tage dürfen die Rechnungen mit CO₂-Angaben neben dem Zeitraum liegen, ohne dass die App es nennt: Der
     * Ablesetag des Versorgers schwankt von Jahr zu Jahr, zwei Wochen sind üblich.
     */
    public const BILL_DAYS_TOLERANCE = 14;

    public function __construct(
        private JsonStore $store,
        private SettingsService $settings,
        private MeterService $meters,
        private ConsumptionService $consumption,
        private ContractService $contracts,
        private I18nService $i18n,
        private ?TenancyService $tenancies = null,
    ) {}

    /**
     * @param array{from:string,to:string,days:int}|null $window v3.13.0 — nur die Tage [from, to] des Jahres (Mietzeitraum,
     *        periodOf()); null oder das ganze Jahr: wie bisher
     * @return array<string,mixed>
     */
    public function forYear(int $year, ?array $window = null): array
    {
        $country = (string)$this->settings->get('country', 'DE');
        $scheme = Countries::co2Scheme($country);
        if ($scheme === null) {
            return ['supported' => false, 'scheme' => null, 'year' => $year, 'rows' => [], 'total' => null, 'per_m2' => null,
                    'price' => null, 'note' => $this->i18n->t('co2cost.notSupported')];
        }
        if ($window !== null && self::isWholeYear($window, $year)) $window = null;
        $price = self::priceForYear($this->settings, $year);
        $vat = Countries::CO2_VAT[$scheme] ?? 0.0;
        $rows = [];
        foreach (self::UTILITIES as $u) {
            if (!Utilities::exists($u)) continue;
            $row = $this->row($u, $year, $price['eur_t'], $scheme, $window);
            if ($row !== null) $rows[] = $row;
        }
        $total = null;
        if ($rows !== []) {
            $total = [
                'emissions_kg'   => round(array_sum(array_column($rows, 'emissions_kg')), 1),
                'cost_eur_net'   => round(array_sum(array_column($rows, 'cost_eur_net')), 2),
                'cost_eur_gross' => round(array_sum(array_column($rows, 'cost_eur_gross')), 2),
            ];
        }
        [$area, $assumed] = $this->area($year);
        $perM2 = null;
        if ($total !== null && $area > 0) {
            // v3.12.0 — Teiljahr (Einzug oder Auszug im Jahr): Grenzen anteilig gekürzt wie in der Aufteilung.
            // v3.13.0 — und die Emissionen über dieselben Tage (§ 5 Abs. 1 Satz 5 CO2KostAufG): Die Kennzahl je m² rechnet
            // mit dem Ausstoß im Mietzeitraum, wie die Aufteilung. Bis v3.12 stand der Ausstoß des ganzen Jahres gegen
            // die gekürzten Grenzen. Zeilen und Summe dieser Seite bleiben das ganze Jahr.
            $period = self::periodOf($this->tenancyOf($year), $year);
            $emissions = $window === null && !self::isWholeYear($period, $year)
                ? (float)($this->forYear($year, $period)['total']['emissions_kg'] ?? 0.0) : (float)$total['emissions_kg'];
            $kg = round($emissions / $area, 1);
            $days = $period['days'];
            [$stage, $share] = self::stage($kg, $days);
            // v3.6.0 — area_assumed: weder im Mietverhältnis noch in den Einstellungen eingetragen
            $perM2 = ['kg' => $kg, 'area_m2' => $area, 'area_assumed' => $assumed, 'stage' => $stage, 'landlord_share_pct' => $share, 'days' => $days];
            // v3.13.0 (additiv) — im Teiljahr: der Ausstoß im Mietzeitraum, aus dem `kg` stammt
            if (!self::isWholeYear($period, $year)) $perM2 += ['emissions_kg' => round($emissions, 1), 'from' => $period['from'], 'to' => $period['to']];
        }
        return ['supported' => true, 'scheme' => $scheme, 'year' => $year, 'rows' => $rows, 'total' => $total,
                'per_m2' => $perM2, 'price' => $price, 'vat' => $vat, 'note' => null];
    }

    /**
     * Stufe (1–10) und Vermieteranteil in % für kg CO₂ je m² und Jahr. Der Wert
     * wird vorher auf eine Nachkommastelle gerundet; ist der Zeitraum kürzer als
     * ein Jahr, werden die Grenzen anteilig gekürzt (§ 5 Abs. 1).
     *
     * @return array{0:int, 1:int}
     */
    public static function stage(float $kgPerM2, int $days = 365): array
    {
        $kg = round($kgPerM2, 1);
        $scale = $days > 0 && $days < 365 ? $days / 365 : 1.0;
        foreach (self::CO2KOSTAUFG_STAGES as $i => [$upper, $share]) {
            if ($kg < $upper * $scale) return [$i + 1, $share];
        }
        return [10, 95];
    }

    /**
     * v3.12.0 — Tage des Jahres, über die die Stufe gilt: bei Miete die Tage des Mietverhältnisses im Kalenderjahr
     * (Einzug bzw. Auszug im Jahr ergibt ein Teiljahr, § 5 Abs. 3 Satz 4 mit Abs. 1 CO2KostAufG: Grenzen anteilig
     * kürzen), sonst das ganze Jahr. Eine Regel für die Kennzahl je m² und die Aufteilung (Co2SplitService).
     */
    public static function periodDays(?array $tenancy, int $year): int
    {
        return self::periodOf($tenancy, $year)['days'];
    }

    /**
     * v3.13.0 — Der Zeitraum des Jahres, über den Grenzen und Ausstoß gelten: bei Miete die Tage des Mietverhältnisses im
     * Kalenderjahr [from, to] (beide eingeschlossen), sonst das ganze Jahr. Eine Regel für die Grenzen (periodDays) und
     * die Emissionen und Kosten (forYear mit Zeitraum): § 5 Abs. 1 Satz 4 und 5, Abs. 3 Satz 4 CO2KostAufG.
     *
     * @return array{from:string, to:string, days:int}
     */
    public static function periodOf(?array $tenancy, int $year): array
    {
        $whole = ['from' => "$year-01-01", 'to' => "$year-12-31",
                  'days' => (new \DateTimeImmutable("$year-01-01"))->diff(new \DateTimeImmutable("$year-12-31"))->days + 1];
        if ($tenancy === null) return $whole;
        $from = max("$year-01-01", (string)($tenancy['start'] ?? "$year-01-01"));
        $to = min("$year-12-31", (string)(($tenancy['end'] ?? null) ?: "$year-12-31"));
        if ($to < $from) return $whole;
        return ['from' => $from, 'to' => $to, 'days' => min($whole['days'], (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days + 1)];
    }

    /** @param array{from:string,to:string} $period */
    private static function isWholeYear(array $period, int $year): bool
    {
        return $period['from'] <= "$year-01-01" && $period['to'] >= "$year-12-31";
    }

    /** v3.12.0 — das Mietverhältnis eines Jahres wie für die Fläche (area()): nur bei Miete, sonst null. */
    private function tenancyOf(int $year): ?array
    {
        if ($this->tenancies === null || $this->settings->get('wohnverhaeltnis', 'eigentum') !== 'miete') return null;
        $any = null;
        foreach ($this->tenancies->list() as $t) {
            if ((string)$t['start'] > "$year-12-31" || (!empty($t['end']) && (string)$t['end'] < "$year-01-01")) continue;
            if (!empty($t['wohnflaeche_m2'])) return $t;
            $any ??= $t;
        }
        return $any;
    }

    /**
     * Maßgeblicher Preis eines Jahres: Einstellung co2_price_eur_t_years, sonst
     * das Länderprofil, sonst der letzte bekannte Wert als Annahme.
     *
     * @return array{eur_t: ?float, assumed: bool}
     */
    public static function priceForYear(SettingsService $settings, int $year): array
    {
        $own = (array)$settings->get('co2_price_eur_t_years', []);
        if (isset($own[$year]) && is_numeric($own[$year])) return ['eur_t' => (float)$own[$year], 'assumed' => false];
        $profile = (array)(Countries::get((string)$settings->get('country', 'DE'))['co2_price_years'] ?? []);
        $all = $own + $profile;
        if (isset($all[$year]) && is_numeric($all[$year])) return ['eur_t' => (float)$all[$year], 'assumed' => false];
        ksort($all);
        $best = null;
        foreach ($all as $y => $p) if ((int)$y < $year && is_numeric($p)) $best = (float)$p;
        return ['eur_t' => $best, 'assumed' => $best !== null];
    }

    /**
     * Standardfaktor einer Verbrauchsart in kg CO₂ je kWh, wie sie gerechnet
     * wird; Heizwärme über ihren Energieträger. Null = kein Standardfaktor.
     */
    public static function factorFor(SettingsService $settings, string $utility): ?float
    {
        if ($utility === 'waerme') {
            $src = (string)$settings->get('waerme_energietraeger', '');
            return Countries::CO2_BEHG_FACTORS[$src] ?? null;
        }
        return Countries::CO2_BEHG_FACTORS[$utility] ?? null;
    }

    /**
     * v3.1.0 (MKT-26) — Mehrkosten je kWh, wenn der CO₂-Preis `$scenario` statt
     * des Preises von `$year` gälte, in ct (mit Umsatzsteuer). Null ohne
     * Faktor oder ohne Schema.
     */
    public static function scenarioDeltaCtPerKwh(SettingsService $settings, string $utility, float $scenario, int $year): ?float
    {
        $scheme = Countries::co2Scheme((string)$settings->get('country', 'DE'));
        $factor = self::factorFor($settings, $utility);
        $price = self::priceForYear($settings, $year)['eur_t'];
        if ($scheme === null || $factor === null || $price === null) return null;
        return ($scenario - $price) * $factor / 10 * (1 + (Countries::CO2_VAT[$scheme] ?? 0.0));
    }

    // ── intern ───────────────────────────────────────────────────────────

    /**
     * @param array{from:string,to:string,days:int}|null $window v3.13.0 — nur diese Tage des Jahres (Mietzeitraum): Menge
     *        tagesgenau aus denselben Tagesabschnitten wie die Monatszeilen (ConsumptionService::amountBetween), Rechnungen
     *        anteilig (fromBills)
     * @return array<string,mixed>|null
     */
    private function row(string $u, int $year, ?float $priceEurT, string $scheme, ?array $window = null): ?array
    {
        $kwh = 0.0; $days = []; $kwhByMonth = [];
        $meters = array_filter($this->meters->list($u), fn($m) => MeterService::countsInTotals($m)
            && ($u !== 'waerme' || Utilities::roleOf('waerme', $m) === 'consumption'));
        foreach ($meters as $meter) {
            $inYear = $window !== null ? [] : array_filter($this->consumption->forMeter($u, $meter), fn($m) => (int)($m['year'] ?? 0) === $year);
            // v3.15.1 (#150) — teilt der Vertrag dieses Jahr nach Gradtagzahlen, zählt auch das ganze Jahr die Menge aus den
            // Tagesabschnitten wie ein Teiljahr und das Abrechnungsjahr; bis v3.15.0 die Monatswerte (nach Tagen oder Wetter),
            // ein Einzug am 2. statt am 1. Januar konnte so die Stufe ändern
            $span = $window ?? (BillingSplit::appliedIn($inYear) ? self::periodOf(null, $year) : null);
            if ($span !== null) {
                // je Monat der Teil im Zeitraum [from, to]
                for ($mo = 1; $mo <= 12; $mo++) {
                    $a = max(sprintf('%04d-%02d-01', $year, $mo), $span['from']);
                    $last = date('Y-m-t', (int)strtotime(sprintf('%04d-%02d-01', $year, $mo)));
                    $b = min($last, $span['to']);
                    if ($b < $a) continue;
                    $part = $this->consumption->amountBetween($u, $meter, $a, date('Y-m-d', (int)strtotime("$b +1 day")));
                    $covered = Rights::daysBetween($a, $b) + 1 - $part['open'];
                    if ($covered <= 0) continue;
                    $kwh += $part['kwh'];
                    $kwhByMonth[$mo] = ($kwhByMonth[$mo] ?? 0.0) + $part['kwh'];
                    $days[$mo] = max($days[$mo] ?? 0, $covered);
                }
                continue;
            }
            foreach ($inYear as $m) {
                $kwh += (float)($m['kwh'] ?? 0);
                $kwhByMonth[(int)$m['month']] = ($kwhByMonth[(int)$m['month']] ?? 0.0) + (float)($m['kwh'] ?? 0);
                $days[(int)$m['month']] = max($days[(int)$m['month']] ?? 0, (int)($m['days'] ?? 0));
            }
        }
        // v3.2.0 — Umsatzsteuer je Monat (7 % auf Gas und Fernwärme 10/2022–3/2024),
        // für das Jahr nach Verbrauch gewichtet; ohne Verbrauch das Mittel der Monate
        // Heizwärme: der Satz des Energieträgers dahinter (Gas, Fernwärme …)
        $vatUtility = $u === 'waerme' ? (string)($this->settings->get('waerme_energietraeger') ?? '') : $u;
        $vatOf = fn(int $m) => Countries::co2Vat($scheme, $vatUtility, sprintf('%04d-%02d', $year, $m));
        $vat = $kwh > 0
            ? array_sum(array_map(fn($m, $k) => $vatOf((int)$m) * $k, array_keys($kwhByMonth), $kwhByMonth)) / $kwh
            : array_sum(array_map($vatOf, range(1, 12))) / 12;
        $bill = $this->fromBills($u, $year, $window);
        $source = 'computed';
        $factor = $u === 'fernwaerme' ? $this->contractFactor($year) : self::factorFor($this->settings, $u);
        $emissionDays = null;
        if ($bill !== null) {
            $source = 'bill';
            $billGross = $bill['cost_eur'];
            $open = $bill['open'];
            // v3.15.1 (#151) — die Tage ohne Rechnung mit CO₂-Angaben aus dem Verbrauch, geschätzt wie ein Jahr ohne Rechnung; bis
            // v3.15.0 galt der Ausstoß einer einzigen Rechnung als der des ganzen Jahres
            $beside = $this->besideBills($u, $year, array_values($meters), $bill['bills'], $window, $factor !== null);
            $rest = $beside['kwh'] * ($factor ?? 0.0);
            if ($rest > 0) $open[] = ['kg' => $rest, 'invoice_year' => $year + 1];
            $emissions = $bill['emissions_kg'] + $rest;
            $emissionDays = $beside['days'];
            $factor = null;   // die Zeile nennt Ausstoß ÷ Verbrauch
        } else {
            if ($factor === null || $kwh <= 0) return null;
            $emissions = $kwh * $factor;
            if ($u === 'fernwaerme') $source = 'contract';
            // v3.15.0 (co2) — ohne Rechnung: die Jahresabrechnung kommt im Jahr nach dem Verbrauch (Entscheidung L-CO2)
            $billGross = 0.0;
            $open = [['kg' => $emissions, 'invoice_year' => $year + 1]];
        }
        if ($emissions <= 0 || $priceEurT === null) return null;
        // v3.2.0 — Die Rechnung weist den CO₂-Preisbestandteil „zuzüglich einer
        // auf diesen Betrag anfallenden Umsatzsteuer“ aus (CO2KostAufG § 3 Abs. 3),
        // also brutto. Bis v3.1 wurde er als netto gelesen und die Steuer ein
        // zweites Mal aufgeschlagen.
        // v3.15.0 (co2) — Rechnungen mit Betrag zählen mit ihrem Betrag, nur der Rest (`open`: Rechnungen ohne Betrag oder
        // der gerechnete Verbrauch) wird geschätzt: Emissionen × Preis, dazu die Umsatzsteuer. Bis v3.14 fiel der Betrag
        // aller Rechnungen eines Jahres weg, sobald einer fehlte. Fernwärme aus Anlagen im EU-ETS 1 (Angabe am Vertrag):
        // der Preis für Rechnungen des Jahres (§ 3 Abs. 4 Nr. 4 b CO2KostAufG); „weiß nicht“ rechnet wie bisher mit dem
        // BEHG-Preis und nennt die Spanne bis zum Preis für EU-ETS-1-Wärme.
        $ets1 = $u === 'fernwaerme' ? $this->heatEts1Flag($year) : null;
        $behg = fn(array $o): float => $priceEurT;
        $etsPrice = $open !== [] && $ets1 !== null && $ets1 !== 'no' ? self::heatEts1Price($this->settings, max(array_column($open, 'invoice_year'))) : null;
        $ets = fn(array $o): float => self::heatEts1Price($this->settings, $o['invoice_year'])['eur_t'] ?? $priceEurT;
        $estNet = self::estimateNet($open, $ets1 === 'yes' && ($etsPrice['eur_t'] ?? null) !== null ? $ets : $behg);
        $gross = $billGross + $estNet * (1 + $vat);
        $net = $billGross / (1 + $vat) + $estNet;
        $rowPrice = $ets1 === 'yes' && ($etsPrice['eur_t'] ?? null) !== null ? $etsPrice['eur_t'] : $priceEurT;
        $extra = [];
        if ($source === 'bill' && $open !== []) $extra['estimated_emissions_kg'] = round(array_sum(array_column($open, 'kg')), 1);
        if ($emissionDays !== null) $extra['emission_days'] = $emissionDays;   // v3.15.1 (#151)
        if ($ets1 !== null) {
            $extra['heat_ets1'] = $ets1;
            if (($etsPrice['eur_t'] ?? null) !== null) $extra['ets1_price'] = $etsPrice;
            if ($ets1 === 'unknown' && ($etsPrice['eur_t'] ?? null) !== null) {
                $alt = $billGross + self::estimateNet($open, $ets) * (1 + $vat);
                $extra['range_eur_gross'] = [round(min($gross, $alt), 2), round(max($gross, $alt), 2)];
            }
        }
        return [
            'utility'           => $u,
            'kwh'               => round($kwh, 1),
            'factor_kg_per_kwh' => $factor !== null ? round($factor, 5) : ($kwh > 0 ? round($emissions / $kwh, 5) : null),
            'emissions_kg'      => round($emissions, 1),
            'price_eur_t'       => $rowPrice,
            'cost_eur_net'      => round($net, 2),
            'cost_eur_gross'    => round($gross, 2),
            'ct_per_kwh'        => $kwh > 0 ? round($gross / $kwh * 100, 3) : null,
            'source'            => $source,
            'vat'               => round($vat, 4),   // v3.2.0 — angewandte Umsatzsteuer (7 % für Gas/Fernwärme 10/2022–3/2024)
            'approx'            => $u === 'waerme' && $source === 'computed',
            'coverage_days'     => array_sum($days),
        ] + $extra;   // v3.15.0 (co2) — additiv: estimated_emissions_kg, heat_ets1, ets1_price, range_eur_gross
    }

    /**
     * v3.15.0 (co2) — Netto-Betrag der Teile ohne Betrag auf der Rechnung: je Preis die Emissionen gesammelt, dann
     * Emissionen ÷ 1000 × Preis (ein Preis, ein Teil: genau die Rechnung bis v3.14).
     *
     * @param list<array{kg: float, invoice_year: int}> $open
     * @param callable(array{kg: float, invoice_year: int}): float $priceOf
     */
    private static function estimateNet(array $open, callable $priceOf): float
    {
        $byPrice = [];
        foreach ($open as $o) {
            $p = $priceOf($o);
            $k = sprintf('%.6F', $p);
            $byPrice[$k] = ['p' => $p, 'kg' => ($byPrice[$k]['kg'] ?? 0.0) + $o['kg']];
        }
        $net = 0.0;
        foreach ($byPrice as $g) $net += $g['kg'] / 1000 * $g['p'];
        return $net;
    }

    /**
     * v3.15.0 (co2) — CO₂-Preis für Wärme aus Anlagen im EU-ETS 1 für Rechnungen eines Jahres (§ 3 Abs. 4 Nr. 4 b
     * CO2KostAufG; Länderkern Charges::co2HeatEts1PriceYears): der Wert des Jahres, sonst der letzte davor als Annahme;
     * null ohne früheren Wert oder ohne Regel im Land.
     *
     * @return array{eur_t: ?float, invoice_year: int, assumed: bool}
     */
    public static function heatEts1Price(SettingsService $settings, int $invoiceYear): array
    {
        $years = Registry::current($settings)->charges()->co2HeatEts1PriceYears();
        if (isset($years[$invoiceYear])) return ['eur_t' => (float)$years[$invoiceYear], 'invoice_year' => $invoiceYear, 'assumed' => false];
        ksort($years);
        $best = null;
        foreach ($years as $y => $p) if ((int)$y < $invoiceYear) $best = (float)$p;
        return ['eur_t' => $best, 'invoice_year' => $invoiceYear, 'assumed' => $best !== null];
    }

    /**
     * v3.15.0 (co2) — Kommt die Fernwärme aus einer Anlage im EU-ETS 1? Angabe `co2_heat_ets1` (yes, no) am Fernwärmevertrag,
     * der im Jahr gilt; ohne Angabe „unknown“ (Entscheidung L-CO2: viele Netze hängen an solchen Anlagen, ein stilles
     * Nein wäre die falsche Annahme).
     */
    private function heatEts1Flag(int $year): string
    {
        foreach ($this->meters->list('fernwaerme') as $meter) {
            foreach ($this->contracts->list('fernwaerme', (string)$meter['id']) as $c) {
                if (!empty($c['is_shadow'])) continue;
                if ((string)($c['start'] ?? '') > "$year-12-31") continue;
                if (!empty($c['end']) && (string)$c['end'] < "$year-01-01") continue;
                $v = $c['co2_heat_ets1'] ?? null;
                if ($v === 'yes' || $v === 'no') return $v;
            }
        }
        return 'unknown';
    }

    /**
     * v3.15.0 (co2) — Jahr der Rechnungsstellung einer Rechnung: das Rechnungsdatum, sonst der Tag nach dem Zeitraum (wie
     * claimDeadline); bei einer Jahresrechnung also das Jahr nach dem Verbrauch.
     *
     * @param array<string,mixed> $b
     */
    private static function invoiceYearOf(array $b): int
    {
        $issued = $b['issued_on'] ?? null;
        if (is_string($issued) && Dates::isIsoDate($issued)) return (int)substr($issued, 0, 4);
        $to = (string)($b['period_to'] ?? '');
        if (Dates::isIsoDate($to)) return (int)(new \DateTimeImmutable($to))->modify('+1 day')->format('Y');
        return (int)substr($to, 0, 4) + 1;
    }

    /**
     * Emissionen und Kosten laut Versorgerrechnungen, deren Zeitraum im Jahr endet (H5).
     * v3.13.0 — mit Zeitraum (Mietzeitraum): je Rechnung nur der Teil in [from, to] (§ 5 Abs. 1 Satz 5 CO2KostAufG: die
     * ausgewiesenen Emissionen auf den Zeitraum umrechnen), nach der Menge des Zählers in beiden Zeiträumen; ohne Menge
     * nach Tagen. Eine Rechnung ganz im Zeitraum zählt ganz, eine ganz außerhalb nicht.
     */
    private function fromBills(string $u, int $year, ?array $window = null): ?array
    {
        $bills = \Energietracker\Support\FieldRules::view($this->store, "$u/bills.json", 'bills')[0];   // v3.13.0 (K2d) — Sicht der Rechnung
        // v3.15.0 (co2) — `open`: Rechnungen ohne CO₂-Betrag (Emissionen und Jahr der Rechnungsstellung); ihr Betrag wird
        // geschätzt, die Beträge der anderen bleiben (bis v3.14 fielen dann alle weg)
        $em = 0.0; $cost = 0.0; $found = false; $open = []; $counted = [];
        foreach (is_array($bills) ? $bills : [] as $b) {
            if (!is_array($b) || (int)substr((string)($b['period_to'] ?? ''), 0, 4) !== $year) continue;
            if (!isset($b['co2']['emissions_kg']) || !is_numeric($b['co2']['emissions_kg'])) continue;
            $share = $window === null ? 1.0 : $this->billShare($u, $b, $window);
            if ($share <= 0.0) continue;
            $found = true;
            $counted[] = $b;   // v3.15.1 (#151)
            $kg = (float)$b['co2']['emissions_kg'] * $share;
            $em += $kg;
            if (isset($b['co2']['cost_eur']) && is_numeric($b['co2']['cost_eur'])) $cost += (float)$b['co2']['cost_eur'] * $share;
            else $open[] = ['kg' => $kg, 'invoice_year' => self::invoiceYearOf($b)];
        }
        if (!$found) return null;
        return ['emissions_kg' => $em, 'cost_eur' => $cost, 'open' => $open, 'bills' => $counted];
    }

    /**
     * v3.15.1 (#151) — Was die Rechnungen mit CO₂-Angaben vom Zeitraum offen lassen, je Zähler. Bis v3.15.0 schaltete eine einzige
     * den gemessenen Verbrauch ganz ab: Nach einem Lieferantenwechsel galten vier Monate als ganzes Jahr, die Stufe war zu niedrig.
     *
     * `kwh`: der Verbrauch an den Tagen ohne eine solche Rechnung (ConsumptionService::amountBetween), wo er eindeutig ist. Nicht, wenn
     *   - eine Rechnung vor dem Jahr beginnt: Sie zählt ganz zu dem Jahr, in dem sie endet, auch mit den Tagen davor. Im Teiljahr
     *     (`$window`) zählt sie nur mit ihren Tagen darin (billShare), dort ist der Rest eindeutig;
     *   - eine Rechnung mit CO₂-Angaben, die in einem anderen Jahr endet, diese Tage schon trägt (sonst zählten sie doppelt);
     *   - eine Rechnung zu keinem der Zähler gehört, die in die Summe eingehen (Subzähler, mehrere Zähler und eine unbekannte Nummer).
     * `days`: für wie viele Tage der Ausstoß steht (Rechnungen und Rest), nur wenn es mehr als BILL_DAYS_TOLERANCE neben dem Zeitraum
     * sind, sonst null; bei mehreren Zählern der mit der größten Abweichung. Fehlende Tage erst, wenn der Zeitraum vorbei ist.
     *
     * @param list<array<string,mixed>> $meters die Zähler der Summe
     * @param list<array<string,mixed>> $counted die gezählten Rechnungen (fromBills)
     * @param array{from:string,to:string,days:int}|null $window
     * @return array{kwh: float, days: ?int}
     */
    private function besideBills(string $u, int $year, array $meters, array $counted, ?array $window, bool $hasFactor): array
    {
        $p = $window ?? self::periodOf(null, $year);
        $next = fn(string $d): string => date('Y-m-d', (int)strtotime("$d +1 day"));
        // je Rechnung ihre Tage [von, bis), im Teiljahr nur die darin; ohne gültigen Zeitraum bleibt die Frage offen
        $spanOf = function (array $b) use ($window, $next): ?array {
            $f = (string)($b['period_from'] ?? ''); $t = (string)($b['period_to'] ?? '');
            if (!Dates::isIsoDate($f) || !Dates::isIsoDate($t) || $t < $f) return null;
            return $window === null ? [$f, $next($t)] : [max($f, $window['from']), $next(min($t, $window['to']))];
        };
        $ids = array_map(fn($m) => (string)$m['id'], $meters);
        $meterOf = function (array $b) use ($u, $ids): ?string {
            $id = (string)($b['meter_id'] ?? '');
            if (in_array($id, $ids, true)) return $id;
            return count($ids) === 1 && $this->meters->get($u, $id) === null ? $ids[0] : null;
        };
        $spans = [];
        foreach ($counted as $b) {
            $span = $spanOf($b);
            if ($span === null) return ['kwh' => 0.0, 'days' => null];
            $spans[$meterOf($b) ?? ''][] = $span;
        }
        $elsewhere = [];
        foreach (\Energietracker\Support\FieldRules::view($this->store, "$u/bills.json", 'bills')[0] as $b) {
            if (!is_array($b) || !is_numeric($b['co2']['emissions_kg'] ?? null) || (int)substr((string)($b['period_to'] ?? ''), 0, 4) === $year) continue;
            if (($span = $spanOf($b)) !== null) $elsewhere[$meterOf($b) ?? ''][] = $span;
        }
        $over = $p['to'] < $this->consumption->today();
        $kwh = 0.0; $off = 0;
        $note = function (int $n) use (&$off, $over): void {
            if (($n > 0 || $over) && abs($n) > abs($off)) $off = $n;
        };
        $days = fn(array $list): int => array_sum(array_map(fn($s) => Rights::daysBetween($s[0], $s[1]), $list));
        if (isset($spans[''])) {
            $note($days(self::unionOf(array_merge(...array_values($spans)))) - $p['days']);
        } else {
            foreach ($meters as $m) {
                $own = $spans[(string)$m['id']] ?? [];
                $gaps = self::gapsIn(self::unionOf($own), $p['from'], $next($p['to']));
                $clear = $hasFactor;
                foreach ($own as $s) if ($s[0] < $p['from']) $clear = false;
                $held = array_merge($elsewhere[(string)$m['id']] ?? [], $elsewhere[''] ?? []);
                foreach ($gaps as $g) foreach ($held as $s) if ($s[0] < $g[1] && $s[1] > $g[0]) $clear = false;
                $filled = 0;
                foreach ($clear ? $gaps : [] as $g) {
                    $part = $this->consumption->amountBetween($u, $m, $g[0], $g[1]);
                    $kwh += $part['kwh'];
                    $filled += Rights::daysBetween($g[0], $g[1]) - $part['open'];
                }
                // ein Zähler ohne Rechnung rechnet wie ein Jahr ohne Rechnung: Tage ohne Stände nennt dort `coverage_days`
                if ($own !== []) $note($days($own) + $filled - $p['days']);
            }
        }
        return ['kwh' => $kwh, 'days' => abs($off) > self::BILL_DAYS_TOLERANCE ? $p['days'] + $off : null];
    }

    /**
     * Zeiträume [von, bis) zusammengelegt, aufsteigend.
     *
     * @param list<array{0:string,1:string}> $spans
     * @return list<array{0:string,1:string}>
     */
    private static function unionOf(array $spans): array
    {
        sort($spans);
        $out = [];
        foreach ($spans as $s) {
            $i = count($out) - 1;
            if ($i >= 0 && $s[0] <= $out[$i][1]) $out[$i][1] = max($out[$i][1], $s[1]);
            else $out[] = $s;
        }
        return $out;
    }

    /**
     * Die Lücken in [from, toExcl) zwischen zusammengelegten Zeiträumen.
     *
     * @param list<array{0:string,1:string}> $union
     * @return list<array{0:string,1:string}>
     */
    private static function gapsIn(array $union, string $from, string $toExcl): array
    {
        $out = [];
        foreach ($union as [$a, $b]) {
            if ($a > $from) $out[] = [$from, min($a, $toExcl)];
            $from = max($from, $b);
        }
        if ($from < $toExcl) $out[] = [$from, $toExcl];
        return $out;
    }

    /**
     * v3.13.0 — Anteil einer Rechnung am Zeitraum [from, to]: Menge des Zählers im gemeinsamen Teil ÷ Menge im ganzen
     * Rechnungszeitraum; ohne Menge (keine Ablesungen) nach Kalendertagen.
     *
     * @param array<string,mixed> $b
     * @param array{from:string,to:string} $window
     */
    private function billShare(string $u, array $b, array $window): float
    {
        $bf = (string)($b['period_from'] ?? ''); $bt = (string)($b['period_to'] ?? '');
        if (!Dates::isIsoDate($bf) || !Dates::isIsoDate($bt) || $bt < $bf) return 0.0;
        $a = max($bf, $window['from']); $z = min($bt, $window['to']);
        if ($z < $a) return 0.0;
        if ($a === $bf && $z === $bt) return 1.0;
        $meter = $this->meters->get($u, (string)($b['meter_id'] ?? ''));
        if ($meter !== null) {
            $next = fn(string $d) => date('Y-m-d', (int)strtotime("$d +1 day"));
            $all = $this->consumption->amountBetween($u, $meter, $bf, $next($bt));
            $part = $this->consumption->amountBetween($u, $meter, $a, $next($z));
            if ($all['open'] === 0 && $all['kwh'] > 0) return $part['kwh'] / $all['kwh'];
        }
        return (Rights::daysBetween($a, $z) + 1) / (Rights::daysBetween($bf, $bt) + 1);
    }

    /**
     * Frist für die Erstattung bei Etagenheizung (CO2KostAufG § 6 Abs. 2): zwölf
     * Monate, nachdem der Lieferant abgerechnet hat (Rechnungsdatum der
     * Gasrechnung, deren Zeitraum im Jahr endet). Ohne
     * Rechnungsdatum gilt der Tag nach dem Zeitraum. Null ohne Rechnung (H5).
     * v3.15.0 (N1027) — die Frist aus dem Länderkern (De\DeRules::co2ClaimDue); wie bisher ohne Land: Jeder Aufrufer
     * steht hinter dem CO₂-Schema (AgendaService über den Fall der Aufteilung, Co2SplitService nur mit Schema).
     * v3.15.1 (#151) — bei mehreren Rechnungen die nächste Frist, die am Tag `$today` noch offen ist (am Tag der Frist ist sie es),
     * sonst die letzte. Bis v3.15.0 galt nur die der letzten Rechnung, die frühere verschwand mit ihr.
     */
    public function claimDeadline(int $year, ?string $today = null): ?string
    {
        $today ??= $this->consumption->today();
        $all = $this->claimDeadlines($year);
        foreach ($all as $d) if ($d >= $today) return $d;
        return $all === [] ? null : $all[count($all) - 1];
    }

    /**
     * v3.15.1 (#151) — Die Fristen aller Gasrechnungen, deren Zeitraum im Jahr endet, aufsteigend und je Tag einmal (claimDeadline).
     * Zur Miete nur Rechnungen mit mindestens einem Tag im Mietverhältnis: Die der früheren Wohnung gehört nicht zu dieser Erstattung.
     *
     * @return list<string>
     */
    public function claimDeadlines(int $year): array
    {
        $period = self::periodOf($this->tenancyOf($year), $year);
        $out = [];
        // v3.13.0 (K2d) — Sicht der Rechnung: ein Rechnungsdatum als Liste aus einer älteren Version brach bisher die Frist (500)
        foreach (\Energietracker\Support\FieldRules::view($this->store, 'gas/bills.json', 'bills')[0] as $b) {
            if (!is_array($b) || (int)substr((string)($b['period_to'] ?? ''), 0, 4) !== $year) continue;
            if ((string)$b['period_to'] < $period['from'] || (string)($b['period_from'] ?? '') > $period['to']) continue;
            $got = (string)($b['issued_on'] ?? '') ?: date('Y-m-d', (int)strtotime((string)$b['period_to'] . ' +1 day'));
            $due = Registry::for(Countries::DEFAULT)->deadlines()->co2ClaimDue($got);
            if ($due !== null) $out[$due] = $due;
        }
        sort($out);
        return $out;
    }

    /** Netz-Emissionsfaktor aus einem Fernwärmevertrag, der im Jahr gilt (CALC-31, H5). */
    private function contractFactor(int $year): ?float
    {
        foreach ($this->meters->list('fernwaerme') as $meter) {
            foreach ($this->contracts->list('fernwaerme', (string)$meter['id']) as $c) {
                if (!empty($c['is_shadow']) || !isset($c['co2_g_per_kwh']) || !is_numeric($c['co2_g_per_kwh'])) continue;
                if ((string)($c['start'] ?? '') > "$year-12-31") continue;
                if (!empty($c['end']) && (string)$c['end'] < "$year-01-01") continue;
                return (float)$c['co2_g_per_kwh'] / 1000;
            }
        }
        return null;
    }

    /**
     * Wohnfläche: aus dem Mietverhältnis des Jahres, sonst die Einstellung.
     * v3.6.0 — dazu, ob sie nur angenommen ist (Default, nirgends eingetragen).
     *
     * @return array{0:float, 1:bool}
     */
    private function area(int $year): array
    {
        if ($this->tenancies !== null && $this->settings->get('wohnverhaeltnis', 'eigentum') === 'miete') {
            foreach ($this->tenancies->list() as $t) {
                if ((string)$t['start'] > "$year-12-31" || (!empty($t['end']) && (string)$t['end'] < "$year-01-01")) continue;
                if (!empty($t['wohnflaeche_m2'])) return [(float)$t['wohnflaeche_m2'], false];
            }
        }
        $area = (float)$this->settings->get('wohnflaeche_m2', 0);
        return [$area, $area > 0 && !$this->settings->isEntered('wohnflaeche_m2')];
    }
}
