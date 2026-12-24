<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Countries;
use Energietracker\Config\Utilities;
use Energietracker\Country\De\DeData;

/**
 * v1.3.0 / v1.4.0 — Effizienz-Benchmark.
 *
 * Berechnet den spezifischen Heizenergiebedarf in kWh/m²·a und ordnet ihn
 * einer Effizienzklasse A+..H zu (Bandgrenzen aus den Settings, Standard =
 * GModG Anlage 10, siehe unten).
 *
 * v1.4.0: Ausweisung **pro Heizquelle getrennt** (`per_source`) statt nur
 * summiert. Ein Haus heizt real meist mit einer Quelle; mehrere
 * gleichzeitig aktive Heizarten würden summiert eine unsinnige Klasse
 * ergeben. Zusätzlich bleibt eine kombinierte Sicht (`combined`) für den
 * legitimen Fall mehrerer kombinierter Heizquellen (z. B. Pellets-
 * Grundlast + Gas-Spitzenlast) erhalten.
 *
 * Heizenergie-Verbrauchsarten: Gas, Fernwärme, Heizöl, Pellets — und seit
 * v2.10.0 Stromzähler, die als Heizquelle markiert sind (Wärmepumpe,
 * `heat_source`). NICHT Wasser.
 *
 * Die Default-Bandgrenzen sind die der Anlage 10 GModG (bis Juli 2026 GEG)
 * „Energieeffizienzklassen von Wohngebäuden“: A+ bis 30, A bis 50, B bis 75,
 * C bis 100, D bis 130, E bis 160, F bis 200, G bis 250, H darüber
 * (kWh/(m²·a) Endenergie). v3.5.0 geprüft: BGBl. 2026 I Nr. 226, Art. 2 Nr. 54
 * ändert ab 01.01.2027 nur Überschrift („zu § 86 Absatz 1“) und Spaltenkopf,
 * nicht die Grenzen — „um die Effizienzklassen unverändert zu lassen, bis eine
 * Anpassung der Anlage 10 erfolgt“ (Begründung, BT-Drs. 21/6278, S. 122).
 * Abweichende Grenzen liest der Service aus den Settings, kein Hardcoding.
 *
 * v2.7.0 — Die Klassen gibt es nur, wo das Land eine Skala hat (Feld
 * `scale`, heute nur `geg` für Deutschland). Eine österreichische oder
 * französische Wohnung bekam vorher eine Klasse nach deutschem Recht; jetzt
 * steht die Kennzahl kWh/m²·a ohne Klasse, und `scale` ist null.
 *
 * v2.10.0 (Review CALC-07) — **zwei Zahlen**:
 *   1. die Hauskennzahl wie bisher (Verbrauch je m² Wohnfläche, wie gemessen),
 *   2. `certificate`: energieausweis-nah — witterungsbereinigt, bezogen auf
 *      die Gebäudenutzfläche AN (1,2 × Wohnfläche, 1,35 bei Ein-/Zweifamilien-
 *      haus mit beheiztem Keller, § 82 Abs. 2), Warmwasser-Zuschlag bei
 *      dezentraler Bereitung; Brennstoffbasis, Zuschlag und Datenzeitraum seit
 *      v3.5.0 nach dem Verfahren, das am Rechentag gilt (CERT_RULES).
 * Klassen nur für vollständige Jahre (≥ 360 Tage): Ein Nutzer, der im Juni
 * anfing, bekam bisher für sein halbes Jahr „A". Die Grenzen gelten „bis
 * einschließlich" (GEG Anlage 10: „bis 30", „bis 50" …).
 */
final class BenchmarkService
{
    /** Heizenergie-Verbrauchsarten — nur diese zählen für kWh/m². */
    // v3.1.0 (H3, B8) — dazu Heizwärme (Zähler mit Rolle consumption; die
    // Wärmemenge einer Wärmepumpe zählt nicht, sonst stünde sie neben dem WP-Strom doppelt)
    private const HEAT_UTILITIES = ['gas', 'fernwaerme', 'heizoel', 'pellets', 'waerme'];

    /** Mindestabdeckung eines Bezugsjahrs in Tagen, damit es eine Klasse gibt. */
    public const MIN_COVERAGE_DAYS = 360;

    /**
     * Erdgas Brennwert → Heizwert (BAFA-Infoblatt CO₂-Faktoren v3.4, Tabelle 3).
     * v3.15.0 (N1027) — Alias auf den Länderkern (De\DeData::GAS_HS_TO_HI); gilt, solange die Liste eine Zeile hat.
     */
    public const GAS_HS_TO_HI = DeData::GAS_HS_TO_HI[0]['value'];

    /**
     * Warmwasser-Zuschlag bei dezentraler Bereitung, kWh/(m²·a) AN, nach
     * § 82 Abs. 2 GEG bis 31.12.2026 (Regel geg2024; ab 2027: CERT_RULES).
     * v3.15.0 (N1027) — Alias auf die Regel geg2024 im Länderkern.
     */
    public const DHW_SURCHARGE = DeData::EFFICIENCY_CERT_RULES['geg2024']['dhw'];

    /**
     * v3.5.0 — Regeln der energieausweis-nahen Kennzahl je Rechtsstand des
     * Verbrauchsausweises. Es gilt die Regel des Rechentags („als würde der
     * Ausweis heute ausgestellt“), für jedes Bezugsjahr: Das Verfahren hängt am
     * Ausstellungsdatum, nicht am Zeitraum der Daten — § 112 Abs. 3 GModG n. F.
     * führt Ausweise, die „vor dem 1. Januar 2027 ausgestellt“ wurden, als
     * „Energieverbrauchsausweis nach § 82 in der bis einschließlich 31. Dezember
     * 2026 geltenden Fassung“.
     *
     *  geg2024    § 82 GEG in der bis 31.12.2026 geltenden Fassung mit der
     *             Bekanntmachung der Regeln für Energieverbrauchswerte im
     *             Wohngebäudebestand vom 29.03.2021 (BAnz AT 16.04.2021 B1),
     *             Abschnitt 2: Brennstoffe nach Heizwert Hi (Brennwert-Angaben
     *             sind umzurechnen); Warmwasser-Zuschlag 20 kWh/(m²·a)
     *             (§ 82 Abs. 2); Abrechnungen über 36 Monate (§ 82 Abs. 4).
     *  gmodg2027  § 82 GModG n. F. (BGBl. 2026 I Nr. 226, Art. 2 Nr. 32; in Kraft
     *             am 01.01.2027 nach Art. 9 Abs. 2): „Brennstoffe sind mit ihrem
     *             Brennwert zu berücksichtigen“ (Abs. 2 Satz 2); Warmwasser-
     *             Zuschlag 16 kWh/(m²·a) Nutzfläche (Abs. 2 Satz 3); Verbrauch
     *             „jährlich über einen Zeitraum von zwei Jahren“ (Abs. 1 Satz 2).
     *
     * Näherungen in beiden Regeln: Die Kennzahl rechnet ein Bezugsjahr, nicht
     * den Mittelwert des ganzen Zeitraums; die Witterungsbereinigung nutzt das
     * Klimanormal statt der Klimafaktoren des DWD; die Normalisierung auf die
     * Nutzungsrandbedingungen nach DIN/TS 18599-10: 2025-10 Tabelle 5
     * (§ 82 Abs. 3 n. F.) bildet die App nicht nach. Heizöl und Pellets zählt
     * die App nach Heizwert; den Faktor zum Brennwert nennt die Bekanntmachung
     * nur über DIN V 18599-1 Tabelle B.1 (nicht frei zugänglich). Unter
     * gmodg2027 bleiben sie deshalb beim Heizwert und stehen in
     * `fuel_basis_approx` — keine erfundene Zahl.
     * Die Klassengrenzen (Anlage 10) sind in beiden Regeln dieselben.
     * v3.15.0 (N1027) — Alias auf den Länderkern (De\DeData::EFFICIENCY_CERT_RULES), Form und Reihenfolge wie bisher.
     */
    public const CERT_RULES = DeData::EFFICIENCY_CERT_RULES;

    /**
     * Brennstoffe und die Basis, nach der die App sie zählt: Gas wie die
     * Rechnung nach Brennwert (Zustandszahl × Brennwert), Heizöl und Pellets
     * nach Heizwert (kWh je Liter bzw. kg). Fernwärme, Heizwärme und Strom
     * sind keine Brennstoffe und werden nie umgerechnet.
     */
    private const FUEL_BASIS = ['gas' => 'hs', 'heizoel' => 'hi', 'pellets' => 'hi'];

    private ?ClimateNormalService $climate;

    /**
     * @param string|null $today Rechentag JJJJ-MM-TT (Tests); null = heute.
     *                           Bestimmt das Standard-Bezugsjahr und die Regel
     *                           der energieausweis-nahen Kennzahl.
     */
    public function __construct(
        private ConsumptionService $consumption,
        private MeterService $meters,
        private SettingsService $settings,
        private I18nService $i18n,
        ?ClimateNormalService $climate = null,
        private ?string $today = null,
    ) {
        $this->climate = $climate;
    }

    /** Regel der energieausweis-nahen Kennzahl, die an `$today` gilt. */
    public static function certRules(string $today): string
    {
        $key = '';
        foreach (self::CERT_RULES as $k => $r) {
            if ($r['from'] === null || $r['from'] <= $today) $key = $k;
        }
        return $key;
    }

    /** Die nächste Regel nach `$today` (noch nicht in Kraft), sonst null. */
    public static function nextCertRules(string $today): ?string
    {
        foreach (self::CERT_RULES as $k => $r) {
            if ($r['from'] !== null && $r['from'] > $today) return $k;
        }
        return null;
    }

    private function today(): string
    {
        return $this->today ?? date('Y-m-d');
    }

    /**
     * Effizienz-Kennzahl für ein Bezugsjahr (Default: letztes
     * vollständiges Kalenderjahr mit Daten).
     *
     * @return array{
     *   year: int,
     *   wohnflaeche_m2: float,
     *   area_assumed: bool,
     *   per_source: array<int, array{utility:string, label:string, kwh:float, kwh_per_m2:float, class:string|null, coverage_days:int, complete:bool}>,
     *   combined: array{kwh:float, kwh_per_m2:float|null, class:string|null},
     *   primary: array{utility:string, label:string, kwh:float, kwh_per_m2:float, class:string|null}|null,
     *   certificate: array<string,mixed>|null,
     *   thresholds: array<string,int>,
     *   scale: string|null,
     *   scale_note: string|null,
     *   note: string|null,
     *   // Rückwärtskompatible Aliase (≤ v1.3.0-Konsumenten):
     *   total_kwh: float, kwh_per_m2: float|null, class: string|null,
     *   breakdown: array<string,float>
     * }
     *
     * v3.15.0 (zr2, L-ZR2) — `$today` (additiv): der Tag der Rechnung eines Aufrufers mit Stichtag (Jahresbericht,
     * Empfehlungen). Er bestimmt das Standard-Bezugsjahr und die Regel der energieausweis-nahen Kennzahl, und die
     * Monatszeilen rechnen an ihm (atDate). Ohne Tag wie bisher: der Tag des Konstruktors, sonst heute. Bis v3.14 las
     * der Jahresbericht die Regel an der echten Uhr, auch wenn er an einem anderen Tag rechnete.
     */
    public function efficiency(?int $year = null, ?string $today = null): array
    {
        if ($today === null) return $this->efficiencyOn($year, $this->today());
        return $this->consumption->atDate($today, fn() => $this->efficiencyOn($year, $today));
    }

    /** @return array<string,mixed> efficiency() am Tag `$today` */
    private function efficiencyOn(?int $year, string $today): array
    {
        $wohnflaeche = (float)$this->settings->get('wohnflaeche_m2', 100);
        $thresholds  = $this->settings->get('efficiency_class_thresholds', []);
        if (!is_array($thresholds) || empty($thresholds)) {
            $thresholds = ['A+'=>30,'A'=>50,'B'=>75,'C'=>100,'D'=>130,'E'=>160,'F'=>200,'G'=>250];
        }

        if ($year === null) {
            $year = (int)substr($today, 0, 4) - 1; // letztes abgeschlossenes Jahr
        }

        $country = (string)$this->settings->get('country', Countries::DEFAULT);
        $scale   = Countries::efficiencyScale($country);

        // Pro Heizquelle einzeln
        $perSource = [];
        $breakdown = [];
        $sources   = [];
        $combinedKwh = 0.0;
        foreach (array_merge(self::HEAT_UTILITIES, ['strom']) as $utility) {
            if (!Utilities::exists($utility)) continue;
            $d = $this->yearData($utility, $year);
            $sum = $d['kwh'];
            if ($sum <= 0) continue;
            $sources[$utility] = $d;
            $breakdown[$utility] = round($sum, 1);
            $combinedKwh += $sum;
            $complete = $d['coverage_days'] >= self::MIN_COVERAGE_DAYS;
            $entry = [
                'utility' => $utility,
                // v2.2.0 — lokalisiert; vorher stand hier das deutsche
                // SSOT-Label und schlug in die Effizienzkarte des Dashboards
                // durch, auch bei englischer Oberfläche.
                'label'   => $this->i18n->utilityLabel($utility),
                'kwh'     => round($sum, 1),
                // v2.10.0 — wie viele Tage des Jahres gemessen sind
                'coverage_days' => $d['coverage_days'],
                'complete'      => $complete,
            ];
            // v3.10.0 (Skeptiker N10) — Wärmepumpe vorn in der Kaskade: nur Strom aus dem Netz (additiv)
            if ($utility === 'strom' && $this->heatPumpGridOnly()) $entry['grid_only'] = true;
            if ($wohnflaeche > 0) {
                $entry['kwh_per_m2'] = round($sum / $wohnflaeche, 1);
                $entry['class']      = $scale !== null && $complete ? $this->classify($entry['kwh_per_m2'], $thresholds) : null;
            } else {
                $entry['kwh_per_m2'] = null;
                $entry['class']      = null;
            }
            $perSource[] = $entry;
        }

        // Primäre Heizquelle = die mit dem höchsten Verbrauch
        $primary = null;
        foreach ($perSource as $s) {
            if ($primary === null || $s['kwh'] > $primary['kwh']) $primary = $s;
        }
        $allComplete = $perSource !== [] && !in_array(false, array_column($perSource, 'complete'), true);

        $note = null;
        $combinedPerM2 = null;
        $combinedClass = null;
        if ($wohnflaeche <= 0) {
            $note = $this->i18n->t('errors.benchmark.noLivingArea');
        } elseif ($combinedKwh <= 0) {
            $note = $this->i18n->t('errors.benchmark.noHeatData', ['year' => $year]);
        } else {
            $combinedPerM2 = round($combinedKwh / $wohnflaeche, 1);
            $combinedClass = $scale !== null && $allComplete ? $this->classify($combinedPerM2, $thresholds) : null;
            if (!$allComplete) {
                $note = $this->i18n->t('errors.benchmark.incompleteYear', ['year' => $year]);
            } elseif (count($perSource) > 1) {
                $note = $this->i18n->t('errors.benchmark.multipleSources');
            }
        }

        return [
            'year'           => $year,
            'wohnflaeche_m2' => $wohnflaeche,
            // v3.6.0 — die Fläche ist nur der Default (niemand hat sie eingetragen):
            // Kennzahl und Klasse rechnen weiter damit, die Oberfläche bittet ums Eintragen
            'area_assumed'   => $wohnflaeche > 0 && !$this->settings->isEntered('wohnflaeche_m2'),
            'per_source'     => $perSource,
            'primary'        => $primary,
            'combined'       => [
                'kwh'        => round($combinedKwh, 1),
                'kwh_per_m2' => $combinedPerM2,
                'class'      => $combinedClass,
            ],
            'certificate'    => $wohnflaeche > 0 && $sources !== []
                ? $this->certificate($sources, $year, $wohnflaeche, $scale, $thresholds, $today) : null,
            'thresholds'     => $thresholds,
            'scale'          => $scale,
            'scale_note'     => $scale === null
                ? $this->i18n->t('errors.benchmark.noScale', ['country' => $this->i18n->t('countries.' . $country)])
                : null,
            'note'           => $note,
            // ── Rückwärtskompatible Aliase: ≤ v1.3.0-Konsumenten lasen
            //    class/kwh_per_m2/total_kwh als Top-Level. Wir mappen sie
            //    jetzt auf die PRIMÄRE Heizquelle (nicht mehr die Summe),
            //    weil das die sinnvollere Einzelaussage ist.
            'total_kwh'      => $primary ? $primary['kwh'] : round($combinedKwh, 1),
            'kwh_per_m2'     => $primary['kwh_per_m2'] ?? $combinedPerM2,
            'class'          => $primary['class'] ?? $combinedClass,
            'breakdown'      => $breakdown,
        ];
    }

    /**
     * v2.10.0 — Energieausweis-nahe Kennzahl (Review CALC-07), seit v3.5.0
     * nach der Regel des Rechentags (CERT_RULES):
     *
     *   AN       = Wohnfläche × 1,2 (× 1,35 bei EFH/Reihenhaus mit beheiztem Keller)
     *   E        = Σ Quellen: witterungsbereinigter Verbrauch
     *              geg2024:   Gas × 0,906 (Brennwert → Heizwert)
     *              gmodg2027: Gas wie gezählt (Brennwert); Heizöl/Pellets
     *                         nach Heizwert als Näherung
     *   Kennzahl = E / AN (+ Warmwasser-Zuschlag 20 bzw. 16 kWh/m²·a bei
     *              dezentralem Warmwasser)
     *
     * Kein Energieausweis: Der rechnet den ganzen Zeitraum (36 Monate bzw. zwei
     * Jahre) mit den Klimafaktoren des DWD am Standort; hier bereinigt das
     * Klimanormal (Open-Meteo, 30 Jahre) ein Bezugsjahr.
     *
     * Vor dem Inkrafttreten einer neuen Regel steht in `upcoming`, welche Zahl
     * sie ergäbe (additiv, v3.5.0).
     *
     * @param array<string,array{kwh:float,adjusted:float,coverage_days:int,weather_adjusted:bool}> $sources
     * @return array<string,mixed>
     */
    private function certificate(array $sources, int $year, float $wohnflaeche, ?string $scale, array $thresholds, string $today): array
    {
        $type = (string)$this->settings->get('gebaeudetyp', 'efh');
        $cellar = (bool)$this->settings->get('beheizter_keller', false);
        $smallHouse = in_array($type, ['efh', 'rh', 'reihenhaus'], true);
        $factor = $smallHouse && $cellar ? 1.35 : 1.2;
        $area = $wohnflaeche * $factor;

        $complete = true;
        $weatherAdjusted = true;
        $months = [];   // ym → true, im längsten Fenster aller Regeln
        foreach ($sources as $utility => $d) {
            $complete = $complete && $d['coverage_days'] >= self::MIN_COVERAGE_DAYS;
            $weatherAdjusted = $weatherAdjusted && $d['weather_adjusted'];
            $months += $this->monthsWithData($utility, $year);
        }
        $dezentral = (bool)$this->settings->get('warmwasser_dezentral', false);

        // Kennzahl und Fenster nach einer Regel
        $calc = function (string $rules) use ($sources, $area, $dezentral, $months, $year, $complete, $scale, $thresholds): array {
            $r = self::CERT_RULES[$rules];
            $energy = 0.0;
            $approx = [];
            foreach ($sources as $utility => $d) {
                $energy += $d['adjusted'] * self::fuelFactor($utility, $r['fuel_basis'], $approx);
            }
            $dhw = $dezentral ? (float)$r['dhw'] : 0.0;
            $perM2 = round($energy / $area + $dhw, 1);
            return [
                'kwh'               => round($energy, 0),
                'kwh_per_m2'        => $perM2,
                'dhw_surcharge'     => $dhw,
                'class'             => $scale !== null && $complete ? $this->classify($perM2, $thresholds) : null,
                'rules'             => $rules,
                'fuel_basis'        => $r['fuel_basis'],
                'fuel_basis_approx' => $approx,
                'dhw_rule'          => (float)$r['dhw'],
                'months_required'   => (int)$r['months'],
                'months_in_window'  => self::countInWindow($months, $year, (int)$r['months']),
            ];
        };
        $now = $calc(self::certRules($today));   // v3.15.0 (zr2) — am Tag der Rechnung (efficiency)
        $next = self::nextCertRules($today);

        return [
            'area_m2'           => round($area, 1),
            'area_factor'       => $factor,
            'kwh'               => $now['kwh'],
            'kwh_per_m2'        => $now['kwh_per_m2'],
            'dhw_surcharge'     => $now['dhw_surcharge'],
            'weather_adjusted'  => $weatherAdjusted,
            'complete'          => $complete,
            'class'             => $now['class'],
            // Monate mit Heizdaten in den 36 Monaten bis Ende des Bezugsjahrs
            // (§ 82 Abs. 4 GEG bis 2026); Bedeutung seit v2.10.0 unverändert
            'months_36'         => self::countInWindow($months, $year, 36),
            // v3.5.0 — Regel des Rechentags und ihr Datenzeitraum
            'rules'             => $now['rules'],
            'fuel_basis'        => $now['fuel_basis'],
            'fuel_basis_approx' => $now['fuel_basis_approx'],
            'dhw_rule'          => $now['dhw_rule'],
            'months_required'   => $now['months_required'],
            'months_in_window'  => $now['months_in_window'],
            // Die Vorschau nennt deutsches Recht (GModG) — nur mit der deutschen Skala
            'upcoming'          => $next === null || $scale !== 'geg' ? null
                : ['from' => (string)self::CERT_RULES[$next]['from']] + $calc($next),
        ];
    }

    /**
     * Umrechnungsfaktor eines Brennstoffs auf die Basis der Regel. Ohne belegten
     * Faktor (Heizwert → Brennwert bei Heizöl und Pellets) bleibt der Wert, und
     * die Verbrauchsart landet in `$approx`.
     *
     * @param list<string> $approx
     */
    private static function fuelFactor(string $utility, string $basis, array &$approx): float
    {
        $own = self::FUEL_BASIS[$utility] ?? null;
        if ($own === null || $own === $basis) return 1.0;
        if ($own === 'hs' && $basis === 'hi' && $utility === 'gas') return self::GAS_HS_TO_HI;
        $approx[] = $utility;
        return 1.0;
    }

    /**
     * Monate mit Daten in den letzten `$months` Monaten bis Ende des
     * Bezugsjahrs (36 → Bezugsjahr und zwei Vorjahre, 24 → und ein Vorjahr).
     *
     * @param array<string,bool> $ymSet ym → true
     */
    private static function countInWindow(array $ymSet, int $year, int $months): int
    {
        $first = $year - intdiv($months, 12) + 1;
        return count(array_filter(array_keys($ymSet), fn($ym) => (int)substr((string)$ym, 0, 4) >= $first));
    }

    /**
     * Summe, witterungsbereinigte Summe und Abdeckung einer Heizquelle im
     * Kalenderjahr — über alle Zähler, die in Summen zählen; bei Strom nur
     * die als Heizquelle markierten (Wärmepumpe).
     *
     * Bereinigung: Gas und Fernwärme monatlich mit dem Heizmodell
     * (`heat_adjusted`, v2.8.0); Heizöl, Pellets und Wärmepumpe über das
     * Jahr mit dem Klimanormal — nur der Heizanteil (1 − Grundlastanteil)
     * wird mit HGT_normal / HGT_ist umgerechnet (VDI 3807 für Jahreswerte).
     *
     * @return array{kwh:float,adjusted:float,coverage_days:int,weather_adjusted:bool}
     */
    private function yearData(string $utility, int $year): array
    {
        $sum = 0.0; $adjusted = 0.0; $daysByMonth = []; $hdd = 0.0; $hddNormal = 0.0;
        $monthly = true; $normalOk = true;
        foreach ($this->meters->list($utility) as $meter) {
            // v2.1.3 — F1006: Subzähler überspringen (im Eltern-Brutto bereits
            // enthalten), sonst Doppelzählung → zu hohe kWh/m²·a-Effizienzklasse.
            // v2.9.0 (CALC-15) — ein Zähler außer Betrieb zählt mit seiner
            // Historie: Das Jahr, in dem er noch lief, hatte diesen Verbrauch.
            // v3.9.0 (F1032) — Strom nach Rolle mit dem eigenen Verbrauch (heatRows)
            $rows = $this->heatRows($utility, $meter);
            if ($rows === null) continue;
            foreach ($rows as $m) {
                if ((int)($m['year'] ?? 0) !== $year) continue;
                $k = (float)($m['kwh'] ?? 0);
                $sum += $k;
                $mn = (int)($m['month'] ?? 0);
                $daysByMonth[$mn] = max($daysByMonth[$mn] ?? 0, (int)($m['days'] ?? 0));
                if (isset($m['heat_adjusted']) && $m['heat_adjusted'] !== null) {
                    $adjusted += (float)$m['heat_adjusted'];
                } else {
                    $adjusted += $k;
                    $monthly = false;
                }
                $hdd += (float)($m['hdd'] ?? 0);
                $n = $this->climate?->hddForMonth($mn);
                if ($n === null) $normalOk = false;
                else $hddNormal += (float)$n['mean'] * ((int)($m['days'] ?? 0)) / max(1, (int)date('t', mktime(0, 0, 0, $mn, 1, $year)));
            }
        }
        if ($monthly && $sum > 0) {
            $weatherAdjusted = true;            // jeder Monat aus dem Heizmodell
        } elseif ($normalOk && $hdd > 0 && $sum > 0) {
            // Jahreswert: nur der Heizanteil wird mit dem Gradtagsverhältnis umgerechnet
            $s = max(0.0, min(1.0, (float)$this->settings->get('delivery_baseload_share', 0.15)));
            $adjusted = $sum * ($s + (1.0 - $s) * $hddNormal / $hdd);
            $weatherAdjusted = true;
        } else {
            $adjusted = $sum;                   // ohne Klimanormal: wie gemessen, und so gekennzeichnet
            $weatherAdjusted = false;
        }
        return [
            'kwh'              => $sum,
            'adjusted'         => $adjusted,
            'coverage_days'    => array_sum($daysByMonth),
            'weather_adjusted' => $weatherAdjusted,
        ];
    }

    /**
     * Monate mit Heizdaten im längsten Datenzeitraum der Regeln (36 Monate)
     * bis Ende des Bezugsjahrs; kürzere Fenster zählt countInWindow().
     *
     * @return array<string,bool> ym → true
     */
    private function monthsWithData(string $utility, int $year): array
    {
        $first = $year - intdiv(max(36, ...array_column(self::CERT_RULES, 'months')), 12) + 1;   // 36: months_36
        $out = [];
        foreach ($this->meters->list($utility) as $meter) {
            $rows = $this->heatRows($utility, $meter);
            if ($rows === null) continue;
            foreach ($rows as $m) {
                $y = (int)($m['year'] ?? 0);
                if ($y >= $first && $y <= $year && (float)($m['kwh'] ?? 0) > 0) $out[(string)$m['ym']] = true;
            }
        }
        return $out;
    }

    /**
     * v3.10.0 (Skeptiker N10) — Hat die Wärmepumpe vorn in der Kaskade ein Einspeisezählwerk an Z2
     * dahinter, zählen Jahresarbeitszahl und Energiefluss den Sonnenstrom ihres Strangs mit. Die
     * Effizienz bleibt beim Strom aus dem Netz (dem Rest an Z1) und sagt es (`grid_only`).
     */
    private function heatPumpGridOnly(): bool
    {
        if (!Utilities::exists('pv_einspeisung')) return false;
        foreach ($this->meters->list('pv_einspeisung') as $f) {
            $link = (string)($f['cascade_meter_id'] ?? '');
            if ($link === '') continue;
            $z2 = $this->meters->get('strom', $link);
            $front = $z2 !== null && !empty($z2['parent_meter_id']) ? $this->meters->get('strom', (string)$z2['parent_meter_id']) : null;
            if ($front !== null && Utilities::roleOf('strom', $front) === 'heat_pump' && MeterService::countsInTotals($front)) return true;
        }
        return false;
    }

    /**
     * v3.9.0 (F1032, #40) — Monatszeilen eines Zählers, die als Heizenergie zählen, oder null.
     * Wie bisher Zähler, die in Summen zählen, mit der Heizrolle (countsAsHeat). Bei Strom
     * nach Rolle mit dem eigenen Verbrauch (ConsumptionService::ownMonthly): ein
     * Wärmepumpenzähler vorn in der Kaskade ohne den Haushalt dahinter, und ein
     * Wärmepumpen-Subzähler hinter dem Haushaltszähler (Modul 2) zählt selbst. Bis v3.7
     * fehlte er in der Effizienz, obwohl die Doku (Anwendungsfall C) ihn dort nannte.
     *
     * @return list<array<string,mixed>>|null
     */
    private function heatRows(string $utility, array $meter): ?array
    {
        if (!self::countsAsHeat($utility, $meter)) return null;
        if ($utility === 'strom') {
            if (MeterService::countsInTotals($meter)) return $this->consumption->ownMonthly('strom', $meter);
            return !empty($meter['parent_meter_id']) ? $this->consumption->forMeter('strom', $meter) : null;
        }
        return MeterService::countsInTotals($meter) ? $this->consumption->forMeter($utility, $meter) : null;
    }

    /**
     * v3.1.0 (B9) — zählt der Zähler als Heizenergie? Strom nur mit Rolle
     * heat_pump (früher heat_source), Heizwärme nur mit Rolle consumption.
     */
    private static function countsAsHeat(string $utility, array $meter): bool
    {
        return match ($utility) {
            'strom'  => Utilities::roleOf('strom', $meter) === 'heat_pump',
            'waerme' => Utilities::roleOf('waerme', $meter) === 'consumption',
            default  => true,
        };
    }

    /**
     * kWh/m² in eine Klasse einordnen. thresholds ist eine aufsteigend
     * sortierte Map Klasse→Obergrenze; alles über der letzten Grenze
     * fällt in die Auffangklasse 'H'. v2.10.0: Grenzen „bis einschließlich"
     * wie GEG Anlage 10 (bis v2.9 „unter").
     */
    private function classify(float $kwhPerM2, array $thresholds): string
    {
        // sicherstellen, dass aufsteigend nach Grenze sortiert
        asort($thresholds);
        foreach ($thresholds as $class => $upper) {
            if ($kwhPerM2 <= (float)$upper) {
                return (string)$class;
            }
        }
        return 'H';
    }

}
