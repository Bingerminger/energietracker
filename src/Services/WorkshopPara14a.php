<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Country\Charges;

/**
 * v3.15.0 (W4) — § 14a EnWG in der Werkstatt und die Schätzung für eine Wärmepumpe ohne eigenen Zähler. Liest nur.
 *
 * ── Schätzung (Naht aus b3b-F7, Para14aService::$heatPumpEstimate) ─────────────
 * Heizt das Haus mit eigenem Strom (UtilityWeather::heatsWithOwnPower) und hat die Wärmepumpe keinen eigenen Zähler, schätzt
 * estimate() ihren Strom wie K1-2 den Heizanteil am Hausanschluss (L-K12 F1 B, ScenarioStages::summerSplit): im gemessenen
 * Kalenderjahr der Karte je Monat Verbrauch = Bezug am Hausanschluss + selbst genutzte Sonne (Erzeugung − Einspeisung);
 * Grundlast je Tag = Mittel der Sommermonate (AnomalyService::SUMMER_REF_MONTHS), was ein Monat darüber braucht, ist die
 * Wärmepumpe. Licht im Winter zählt mit (eher zu hoch), Warmwasser steckt im Sommer (eher zu niedrig). Untere Grenze: Grundlast
 * im Winter bis zum ScenarioStages::WINTER_BASE_MAX-fachen.
 *
 * Mit PV (Hinweis aus b3b § 2, L-B3b F1: die Sonne deckt zuerst den Haushalt) dazu der Netzbezug der Wärmepumpe als Spanne aus
 * den Monaten, ohne eigene Viertelstunden:
 *   oben   Σ min(H_m, Bezug_m): die Sonne deckt zuerst den Rest des Haushalts, die Wärmepumpe bekommt nur, was übrig bleibt
 *          (je Viertelstunde gerechnet läge der Netzbezug darunter: die Summe der Minima ist höchstens das Minimum der Summen)
 *   unten  Σ max(0, H_low_m − Sonne_m): alle selbst genutzte Sonne des Monats ginge an die Wärmepumpe (untere Grenze der Menge)
 * Die Karte nimmt die obere Grenze (Regel der App: Sonne zuerst für den Haushalt) und nennt die Spanne.
 *
 * ── § 14a in der Werkstatt (W4, Lead 22.12. F1 bis F8 alle wie empfohlen) ──────────────
 * Reine Rechnung je Jahr der Werkstatt (year()), mit der Rechnung des Länderkerns (Charges::gridModules) und denselben
 * Vorbelegungen wie die Karte (Para14aService::workshopBasis, einmal je Anfrage). Geräte in fester Reihenfolge:
 *   1. Stufe 2 „§ 14a anmelden“ (`saving.p14a`): vorhandene Wärmepumpe oder Wallbox ohne Modul. Hinter dem Haushaltszähler
 *      Modul 1; an einem schon vorhandenen eigenen Zählpunkt das Bessere aus Modul 1 und 2. Modul 2 mit neuem Zählpunkt nur
 *      zum Vergleich (Umbau, „zurück nach“), nie gezählt: Stufe 2 kostet nichts (F4 A). Netzbezug: Menge der Werkstatt
 *      (Normaljahr, nach den übrigen Hebeln) × Anteil des Netzbezugs wie die Karte (Modell gegen Modell), ohne Zähler in
 *      der Werkstatt der Netzbezug der Karte.
 *   2. Neue Wallbox (E-Auto, Schritt „E-Auto“ auf beiden Seiten, F3 A): Modul 1.
 *   3. Neue Wärmepumpe (Stufe 3, Pflicht seit 2024, BK6-22-300; ohne Wahl Modul 1): `p14a.module` best | module1 | module2.
 *      „Das Bessere“ nach dem Betrag im Jahr; Modul 2 zählt nur mit eingetragenem Umbau (`p14a.install_eur`, dann ein Posten
 *      der Anschaffung), sonst Modul 1 und `module2_more_eur` (F2 C). Mit PV Aufbau Kaskade (Vorgabe) oder daneben.
 * **Modul 1 gilt je Marktlokation, gleich wie viele Geräte** (BK8-22/010-A Tenor 1, Rn. 88 bis 92; Vorklärung B3 § 1): Hat der
 * Hausanschluss schon Modul 1 oder bekam ein Gerät davor es, bringt es dem nächsten Gerät dahinter nichts mehr (`module1_shared`).
 * Netzbezug eines neuen Geräts mit PV je Monat min(Gerät, Bezug am Hausanschluss): Die Sonne deckt zuerst den Haushalt (L-B3b F1),
 * eine Obergrenze. Modul 3 für neue Geräte ist nicht enthalten (F5 B, `not_included` p14a_module3). Ohne Arbeitspreis (kein
 * Modul-1-Betrag an einem Vertrag, nichts eingetragen) kein Betrag, `missing` p14a_ap_ct (F1 A).
 */
final class WorkshopPara14a
{
    /** Wahl des Moduls für ein neues Gerät (Stufe 3). */
    public const MODULES = ['best', 'module1', 'module2'];

    public function __construct(
        private ConsumptionService $consumption,
        private MeterService $meters,
        private SettingsService $settings,
    ) {}

    /**
     * Strom der Wärmepumpe ohne eigenen Zähler im Kalenderjahr `$year`, geschätzt am Hausanschluss `$meter`. Null, wenn das
     * Haus nicht mit eigenem Strom heizt, wenn ein Tag des Jahres ohne Wert ist (Hausanschluss oder PV), wenn kein Sommermonat
     * des Jahres gemessen ist oder wenn nichts über der Grundlast liegt.
     *
     * @param array<string,mixed> $meter Hausanschluss (Rolle Haushalt, ohne Elternzähler)
     * @return array{value:float,low:float,high:float,grid:?array{value:float,low:float,high:float}}|null
     */
    public function estimate(array $meter, int $year, string $today): ?array
    {
        $heatMeters = Utilities::exists('waerme') ? $this->meters->list('waerme') : [];
        if (!UtilityWeather::heatsWithOwnPower($this->settings->all(), $heatMeters)) return null;
        $months = $this->months('strom', [$meter], $year, $today);
        if ($months === null || !$this->summerMeasured($meter, $year, $today)) return null;
        // selbst genutzte Sonne je Monat: Erzeugung − Einspeisung (wie ScenarioStages::house am Hausanschluss)
        $sun = array_fill(1, 12, 0.0);
        $pv = $this->pvMeters();
        if ($pv !== null) {
            // eine Anlage ohne Erzeugungszähler: die selbst genutzte Sonne ist unbekannt, kein Schätzwert
            if ($pv['gen'] === []) return null;
            $gen = $this->months('pv_erzeugung', $pv['gen'], $year, $today);
            $feed = $this->months('pv_einspeisung', $pv['feed'], $year, $today);
            if ($gen === null || $feed === null) return null;
            for ($m = 1; $m <= 12; $m++) $sun[$m] = max(0.0, $gen['kwh'][$m] - $feed['kwh'][$m]);
        }
        $use = [];
        for ($m = 1; $m <= 12; $m++) $use[$m] = $months['kwh'][$m] + $sun[$m];
        $mid = ScenarioStages::summerSplit($use, $months['days'], AnomalyService::SUMMER_REF_MONTHS)['heat'];
        $low = ScenarioStages::summerSplit($use, $months['days'], AnomalyService::SUMMER_REF_MONTHS, ScenarioStages::WINTER_BASE_MAX)['heat'];
        $value = array_sum($mid);
        if ($value <= 0.0) return null;
        $grid = null;
        if ($pv !== null) {
            $hi = 0.0; $lo = 0.0;
            for ($m = 1; $m <= 12; $m++) { $hi += min($mid[$m], $months['kwh'][$m]); $lo += max(0.0, $low[$m] - $sun[$m]); }
            $grid = ['value' => round($hi, 1), 'low' => round(min($lo, $hi), 1), 'high' => round($hi, 1)];
        }
        return ['value' => round($value, 1), 'low' => round(array_sum($low), 1), 'high' => round($value, 1), 'grid' => $grid];
    }

    /**
     * Menge je Kalendermonat eines Jahres über mehrere Zähler (ConsumptionService::amountBetween), dazu die Tage; null, wenn
     * einem Zähler ein Tag fehlt.
     *
     * @param list<array<string,mixed>> $meters
     * @return array{kwh:array<int,float>,days:array<int,int>}|null
     */
    private function months(string $utility, array $meters, int $year, string $today): ?array
    {
        $kwh = array_fill(1, 12, 0.0); $days = [];
        for ($m = 1; $m <= 12; $m++) {
            $from = sprintf('%04d-%02d-01', $year, $m);
            $to = $m === 12 ? sprintf('%04d-01-01', $year + 1) : sprintf('%04d-%02d-01', $year, $m + 1);
            $days[$m] = (int)round((strtotime($to . ' 12:00:00') - strtotime($from . ' 12:00:00')) / 86400);
            foreach ($meters as $x) {
                $a = $this->consumption->amountBetween($utility, $x, $from, $to, $today);
                if ($a['open'] > 0) return null;
                $kwh[$m] += (float)$a['kwh'];
            }
        }
        return ['kwh' => $kwh, 'days' => $days];
    }

    /**
     * Ist im Jahr ein Sommermonat gemessen (nicht verteilt, nach einer Zäsur, mit `min_days_period` Tagen)? Dieselbe Regel wie
     * ScenarioStages::summerMeasured, nur für das Jahr der Karte: sonst wäre die Grundlast geraten.
     */
    private function summerMeasured(array $meter, int $year, string $today): bool
    {
        $min = (int)$this->settings->get('min_days_period', 20);
        foreach ($this->consumption->forMeter('strom', $meter, null, $today) as $r) {
            if ((int)($r['year'] ?? 0) === $year && in_array((int)($r['month'] ?? 0), AnomalyService::SUMMER_REF_MONTHS, true)
                && empty($r['interpolated']) && empty($r['pre_baseline']) && (int)($r['days'] ?? 0) >= $min) return true;
        }
        return false;
    }

    /**
     * Zähler einer PV-Anlage in Summen: Erzeugung (Rolle Erzeugung oder ohne) und Einspeisung einer eingeschalteten Art.
     * Null ohne PV; `gen` leer, wenn nur eine Einspeisung gezählt wird.
     *
     * @return array{gen:list<array<string,mixed>>,feed:list<array<string,mixed>>}|null
     */
    private function pvMeters(): ?array
    {
        $active = $this->settings->activeUtilities();
        $pick = function (string $u): array {
            if (!Utilities::exists($u)) return [];
            return array_values(array_filter($this->meters->list($u), fn($m) => MeterService::inService($m) && MeterService::countsInTotals($m)
                && in_array(Utilities::roleOf($u, $m), [null, 'generation'], true)));
        };
        $gen = in_array('pv_erzeugung', $active, true) ? $pick('pv_erzeugung') : [];
        $feed = in_array('pv_einspeisung', $active, true) ? $pick('pv_einspeisung') : [];
        return $gen === [] && $feed === [] ? null : ['gen' => $gen, 'feed' => $feed];
    }

    // ══ Werkstatt ══════════════════════════════════════════════════════════

    /**
     * Einmal je Anfrage: Vorbelegung (Para14aService::workshopBasis), Eingaben (`p14a` der Anfrage) und die Geräte für den Hebel
     * der Stufe 2 mit ihrem Energieträger in der Werkstatt (Zähler mit eigenem Vertrag) und dem Anteil des Netzbezugs wie die
     * Karte (mit PV aus den Viertelstunden bzw. der Schätzung, sonst 1).
     *
     * @param array<string,mixed> $basis
     * @param array<string,mixed> $in normalisiert (ScenarioStages::normalize, `p14a`)
     * @param array<string,array<string,mixed>> $carriers
     * @return array<string,mixed>
     */
    public static function context(array $basis, array $in, array $carriers): array
    {
        $byMeter = [];
        foreach ($carriers as $k => $c) if (in_array($c['role'], Para14aService::DEVICES, true)) $byMeter[(string)$c['meter']['id']] = $k;
        $lever = [];
        foreach ($basis['devices'] as $d) {
            // ohne Modul: am eigenen Zählpunkt der eigene Vertrag, hinter dem Haushaltszähler der des Elternzählers
            if ($d['module'] !== null || (!$d['own_point'] && $d['parent_module'] !== null)) continue;
            $k = (array)$d['kwh'];
            $share = (float)($k['consumption_kwh'] ?? 0.0) > 0 && isset($k['grid_kwh']) ? (float)$k['grid_kwh'] / (float)$k['consumption_kwh'] : 1.0;
            $lever[] = ['id' => (string)$d['id'], 'name' => (string)$d['name'], 'role' => (string)$d['role'], 'own_point' => (bool)$d['own_point'],
                        'estimated' => !empty($d['estimated']), 'carrier' => $byMeter[(string)$d['id']] ?? null, 'share' => $share,
                        'kwh' => isset($k['value']) ? (float)$k['value'] : null, 'kwh_basis' => $k['basis'] ?? (isset($k['value']) ? 'measured' : null),
                        'kwh_year' => $k['year'] ?? null];
        }
        return ['year' => $basis['year'], 'module1' => $basis['module1'], 'household' => $basis['household'], 'metering_cap' => $basis['metering_cap'],
                'feed_in_ct' => $basis['feed_in_ct'], 'in' => $in, 'lever' => $lever];
    }

    /**
     * v3.15.0 (k7b) — Steht ohne den Stundenlauf fest, ob die neue Wärmepumpe Modul 2 bekommt und mit welchem Grenzpreis d + u
     * (`new_module2_ct` von year())? Ja, wenn Modul 2 gewählt ist: Dann zählt es, sobald sein Betrag rechenbar ist, und d + u hängt
     * nicht an der Menge (Charges::gridModules). Nicht rechenbar ist der Betrag nur bei einem neuen Zählpunkt daneben mit PV ohne
     * Arbeitspreis des Haushalts, wenn bisher Sonne die Wärmepumpe deckte (das sagt erst der Stundenlauf). Bei `best` entscheidet
     * der Betrag, also die Menge: nein. Die Werkstatt spart sich damit den ersten Durchgang des Hybrids (ScenarioStages::yearOf).
     *
     * @param array<string,mixed> $ctx context()
     */
    public static function module2Fixed(array $ctx, bool $sun): bool
    {
        $ct = $ctx['household']['ct'] ?? null;
        return $ctx['in']['module'] === 'module2' && !($ctx['in']['new_point'] === 'parallel' && $sun && !is_int($ct) && !is_float($ct));
    }

    /** Netz-Arbeitspreis aus dem Modul-1-Betrag eines Vertrags (Rückrechnung des Länderkerns), ct/kWh brutto; null ohne. */
    public static function apFromContract(Charges $rules, array $ctx): ?float
    {
        if ($ctx['module1'] === null) return null;
        $r = $rules->gridModules(['year' => $ctx['year'], 'module1_eur' => (float)$ctx['module1']['value']]);
        return isset($r['ap_ct']) ? (float)$r['ap_ct'] : null;
    }

    /**
     * § 14a in einem Jahr der Werkstatt: Betrag je Monat (positiv = gespart) und je Gerät der Rechenweg. Null, wenn kein Gerät zu
     * rechnen ist.
     *
     * @param array<string,mixed> $ctx context()
     * @param array<string,mixed> $y  lever (bool), qty (Energieträger → Monat → kWh), import (Monat → Bezug am Hausanschluss oder
     *                                null), ev und hp (Monat → kWh des neuen Geräts oder null), hp_grid (wahlfrei: Netzbezug der
     *                                neuen Wärmepumpe je Monat aus dem Stundenraster), days (Monat → Tage), sun (PV im Haus), force
     *                                (null oder module2: zweiter Durchgang des Hybrids, F6)
     * @return array<string,mixed>|null
     */
    public static function year(Charges $rules, array $ctx, array $y): ?array
    {
        $todo = [];
        if ($y['lever']) foreach ($ctx['lever'] as $d) $todo[] = ['kind' => 'lever'] + $d;
        if ($y['ev'] !== null && array_sum($y['ev']) > 0) $todo[] = ['kind' => 'ev', 'id' => 'ev', 'name' => null, 'role' => 'ev_charger', 'own_point' => false];
        if ($y['hp'] !== null && array_sum($y['hp']) > 0) $todo[] = ['kind' => 'heat_pump', 'id' => 'heat_pump', 'name' => null, 'role' => 'heat_pump', 'own_point' => false];
        if ($todo === []) return null;
        $in = $ctx['in'];
        $out = ['eur' => null, 'total' => null, 'devices' => [], 'missing' => [], 'install_eur' => null, 'new_module2_ct' => null, 'ap_ct' => null, 'ap_source' => null];
        $base = ['year' => $ctx['year'], 'pv' => (bool)$y['sun'], 'new_point' => $in['new_point'],
                 'supplier_base_eur_month' => $ctx['household']['base_eur_month'], 'metering_eur' => $ctx['metering_cap'],
                 'household_ct' => $ctx['household']['ct'], 'feed_in_ct' => $ctx['feed_in_ct']];
        // ein eingetragener Arbeitspreis geht vor; sonst der Modul-1-Betrag eines Vertrags (Rückrechnung wie die Karte)
        if ($in['ap_ct'] !== null) $base += ['ap_ct' => $in['ap_ct'], 'ap_net' => $in['ap_net']];
        elseif ($ctx['module1'] !== null) $base['module1_eur'] = (float)$ctx['module1']['value'];
        else { $out['missing'][] = ['key' => 'p14a_ap_ct', 'for' => 'p14a']; return $out; }

        $days = $y['days']; $nDays = (float)array_sum($days);
        $eur = array_fill(1, 12, 0.0);
        // Modul 1 gilt je Marktlokation: schon da am Hausanschluss, oder ein Gerät davor bekam es
        $m1Used = ($ctx['household']['module'] ?? null) === 1;
        foreach ($todo as $d) {
            $em = null; $solar = null;
            if ($d['kind'] === 'lever') {
                if ($d['carrier'] !== null && isset($y['qty'][$d['carrier']])) {
                    $em = []; foreach ($days as $m => $_) $em[$m] = (float)$y['qty'][$d['carrier']][$m] * $d['share'];
                    $kwh = array_sum($em); $basis = 'model';
                } else { $kwh = $d['kwh']; $basis = $d['kwh_basis']; }
            } else {
                // neues Gerät: Netzbezug je Monat, die Sonne deckt zuerst den Haushalt. Die Wärmepumpe aus dem Stundenraster der
                // Werkstatt (`hp_grid`: Lauf mit ihr minus Lauf ohne sie, mit Speicher); sonst, und für das E-Auto (nur Modul 1, der
                // Netzbezug ist dort nur Vergleich), je Monat min(Gerät, Bezug am Hausanschluss), eine Obergrenze
                $dev = $d['kind'] === 'ev' ? $y['ev'] : $y['hp'];
                $grid = $d['kind'] === 'heat_pump' ? ($y['hp_grid'] ?? null) : null;
                $em = []; $solar = [];
                foreach ($days as $m => $_) {
                    $em[$m] = $grid !== null ? max(0.0, min((float)$dev[$m], (float)$grid[$m]))
                        : ($y['import'] !== null ? max(0.0, min((float)$dev[$m], (float)$y['import'][$m])) : (float)$dev[$m]);
                    $solar[$m] = max(0.0, (float)$dev[$m] - $em[$m]);
                }
                $basis = $grid !== null ? 'workshop_hours' : 'workshop';
                // daneben bekommt die neue Wärmepumpe keine Sonne mehr: ihr ganzer Strom aus dem Netz, dazu der verlorene Eigenverbrauch
                if ($d['kind'] === 'heat_pump' && $y['sun'] && $in['new_point'] === 'parallel') { foreach ($days as $m => $_) $em[$m] = (float)$dev[$m]; }
                $kwh = array_sum($em);
            }
            $q = $base + ['device' => $d['role'] === 'ev_charger' ? 'ev_charger' : 'heat_pump', 'own_point' => $d['own_point'], 'kwh' => $kwh];
            if ($solar !== null && $d['kind'] === 'heat_pump' && $y['sun'] && $in['new_point'] === 'parallel') $q['solar_kwh'] = array_sum($solar);
            $r = $rules->gridModules($q);
            $row = ['kind' => $d['kind'], 'id' => $d['id'], 'name' => $d['name'], 'role' => $d['role'], 'own_point' => $d['own_point'],
                    'kwh' => $kwh !== null ? round($kwh, 1) : null, 'kwh_basis' => $basis, 'module' => null, 'amount_eur' => 0.0, 'module1_eur' => null,
                    'module1_shared' => false, 'module2_eur' => null, 'module2_counted' => false, 'module2_more_eur' => null, 'install_eur' => null,
                    'payback_years' => null, 'reason_code' => null, 'result' => $r];
            if ($r === null || $r['status'] !== 'ok') { $row['reason_code'] = $r === null ? 'not_supported' : 'need_price'; $out['devices'][] = $row; continue; }
            $out['ap_ct'] ??= (float)$r['ap_ct']; $out['ap_source'] ??= $r['ap_source'];
            $shared = !$d['own_point'] && $m1Used;
            $m1 = $shared ? 0.0 : (float)$r['module1_total_eur'];
            $m2 = $r['module2_total_eur'] !== null ? (float)$r['module2_total_eur'] : null;
            $setting = $d['kind'] === 'heat_pump' ? ($y['force'] ?? $in['module']) : 'best';
            $install = $d['kind'] === 'heat_pump' ? $in['install_eur'] : null;
            // Modul 2 zählt am eigenen Zählpunkt (Stufe 2, ohne Umbau) und für die neue Wärmepumpe mit eingetragenem Umbau oder als Wahl
            $m2Allowed = $m2 !== null && match ($d['kind']) {
                'lever' => $d['own_point'],
                'heat_pump' => $setting === 'module2' || ($setting === 'best' && $install !== null),
                default => false,
            };
            $use2 = $m2Allowed && ($setting === 'module2' || $m2 > $m1);
            $row['module1_eur'] = round($m1, 2); $row['module1_shared'] = $shared; $row['module2_eur'] = $m2;
            if ($use2) {
                $row['module'] = 'module2'; $row['module2_counted'] = true; $row['amount_eur'] = $m2;
                $k = (float)$r['extra_cost_eur']; $l = (float)($r['self_use_loss_eur'] ?? 0.0);
                // d + u je kWh aus dem Betrag zurück (die Antwort rundet d und u auf 0,001 ct): die Monate ergeben genau den Betrag
                $dpu = (float)$kwh > 0 ? ($m2 + $k + $l) / (float)$kwh : ((float)$r['module2_saving_ct'] + (float)$r['levy_ct']) / 100.0;
                $sSum = $solar !== null ? array_sum($solar) : 0.0;
                foreach ($days as $m => $n) {
                    $e = $em !== null ? $em[$m] : (float)$kwh * $n / $nDays;
                    $eur[$m] += $dpu * $e - $k * $n / $nDays - ($sSum > 0 ? $l * $solar[$m] / $sSum : $l * $n / $nDays);
                }
                if ($d['kind'] === 'heat_pump') {
                    // der Grenzpreis d + u (€/kWh) für den zweiten Durchgang des Hybrids: aus den gerundeten Sätzen der Antwort,
                    // in einer Suche für jede Kombination derselbe (sonst je Kombination ein eigener Schlüssel im Gedächtnis
                    // der Heizung und der Simulation, gemessen: Schaufenster 30 kWp mit Modul 2 über 128 MB)
                    $out['new_module2_ct'] = round(((float)$r['module2_saving_ct'] + (float)$r['levy_ct']) / 100.0, 5);
                    if ($install === null) $out['missing'][] = ['key' => 'p14a_install_eur', 'for' => 'p14a'];
                    else $out['install_eur'] = $install;
                    $row['install_eur'] = $install;
                }
            } else {
                $row['module'] = 'module1'; $row['amount_eur'] = $m1;
                foreach ($days as $m => $n) $eur[$m] += $m1 * $n / $nDays;
                if (!$d['own_point']) $m1Used = true;
                if ($m2 !== null && $m2 > $m1) {
                    $row['module2_more_eur'] = round($m2 - $m1, 2);
                    if ($d['kind'] === 'lever' && !$d['own_point']) {
                        $row['reason_code'] = 'new_point_needed';
                        $row['install_eur'] = $in['install_eur'];
                        $row['payback_years'] = $in['install_eur'] !== null && $in['install_eur'] > 0 ? round($in['install_eur'] / ($m2 - $m1), 1) : null;
                    } elseif ($d['kind'] === 'heat_pump' && $install === null) $row['reason_code'] = 'install_open';
                }
            }
            $row['amount_eur'] = round($row['amount_eur'], 2);
            $out['devices'][] = $row;
        }
        $out['eur'] = $eur;
        $out['total'] = round(array_sum($eur), 2);
        return $out;
    }
}
