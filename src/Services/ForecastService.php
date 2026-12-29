<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;

/**
 * 12-month forecast per meter.
 *
 * For HGT-relevant utilities (gas): blend of HGT regression (using future
 * seasonal HGT means) and seasonal kWh profile, weighted by regression R².
 *
 * For non-HGT utilities (strom, wasser): pure seasonal profile —
 * the regression step is skipped.
 *
 * Cost projection (F-02, v1.1.0)
 * ------------------------------
 * The monthly cost forecast is no longer "last working price × volume".
 * For every forecast month the contract active in that month is resolved,
 * and the working price / base price / advance payment **valid for that
 * month** are looked up from the contract's price history. A price change
 * pflegt in a contract for a future month is therefore reflected in
 * `cost_estimated`. The projection is buchhalterisch vollständig:
 *
 *   cost_estimated    = Arbeitspreis × Menge + Grundpreis − bekannte Boni
 *   advance_estimated = der für den Monat gültige Abschlag (oder null)
 *   balance_running   = kumulierte (cost_estimated − advance_estimated)
 *
 * Future bonuses are NOT extrapolated — only bonuses explicitly pflegt in
 * the contract with a credit_date in the forecast window count.
 *
 * Wasser: The Schmutzwasser volume of a forecast month is the Trinkwasser
 * volume times the share of the same calendar month in the meter's history
 * (v3.1.0, CALC-20 — garden water in summer, separate meter). Without
 * history the share is 1. Until v3.0 the full Trinkwasser volume was used.
 *
 * v2.8.0 (Review CALC-03, CALC-12, CALC-13)
 * -----------------------------------------
 *   - Heizgradtage der Prognosemonate aus dem Klimanormal (sonst aus der
 *     eigenen Temperaturhistorie), nicht aus den Verbrauchsmonaten. Ein
 *     Kalendermonat ohne eigene Historie hatte bisher 0 HGT und das
 *     Saisonmittel 0 — wer im Mai begann, bekam für Januar 151 statt
 *     2.068 kWh (−54 % im Jahr), und die Wechselentscheidung übernahm das.
 *     Fehlende Monate kommen jetzt aus dem Modell; bei Arten ohne Wetterbezug
 *     aus dem Tagesmittel. `warnings` sagt, wenn die Historie kurz ist.
 *   - Temperaturversatz: ein um δ wärmeres Jahr hat die Heizgradtage der
 *     Heizgrenze − δ (mit dem Klimanormal exakt; vorher linear über alle
 *     Monatstage, auch die ohne Heizbedarf).
 *   - Unsicherheit: Band je Monat und fürs Jahr aus der Streuung der Winter
 *     (Klimanormal) mal Verbrauch je Gradtag, plus Modellrauschen. Breite
 *     über `confidence_band_sigma` (Default 1,28 σ ≈ 80 %).
 *   - Abschläge aus dem effektiven Plan (Sonderzahlungen „mit Auswirkung"),
 *     und nach Vertragsende läuft der letzte Vertrag weiter — Verträge
 *     verlängern sich (§ 309 Nr. 9 BGB), die Monate sind als Annahme markiert.
 */
final class ForecastService
{
    /**
     * v3.7.0 (wirklichkeit-2, Schritt 3, N1) — Mindestzahl an Freiheitsgraden der
     * gepoolten Streuung (Σ(n − 1) über die Kalendermonate) für ein Band ohne
     * Heizmodell. Drei: Drei Kalendermonate mit zwei Jahren Werten sind das
     * Wenigste, bei dem eine Streuung nicht an einem einzigen Monatspaar hängt.
     * Darunter, etwa mit einem Wert je Monat, zeigt die Prognose kein Band.
     */
    public const BAND_MIN_DOF = 3;

    /**
     * v3.9.0 (#38, Rückblick) — ein Kalendermonat ohne eigene Historie kommt aus dem
     * Heizmodell: a × HGT des Klimanormals zur Heizgrenze des Zählers + c × Tage
     * (`heat_model`). Bis v3.8 kam er zuerst aus der Regression der Monatssummen
     * (`regression_only`): nur über Monate mit Heizgradtagen gefittet, ohne Tage, darunter
     * geraten. Das Knickmodell gab jedem Monat unter dem Knick dasselbe Niveau, das der
     * Übergangsmonate (Mai = Juli); an erfundenen Haushalten ohne gemessenen Mai und Juli
     * lag die Prognose Mai bis September so im Mittel 65 bis 96 % zu hoch.
     *
     * Das gilt, wo das Heizmodell so warme Monate selbst gesehen hat: mindestens
     * HEAT_SUPPORT_MIN seiner Punkte mit höchstens HEAT_SUPPORT_MARGIN Gradtagen je Tag mehr
     * als das Normal des Monats. Sonst ist dort die Grundlast c geraten, gefittet nur an Heiz-
     * und Übergangsmonaten. Im unordentlichen Testhaushalt ohne gemessenen Sommer lag sie je
     * nach Heizgrenze bei 0,3 bis 8,9 kWh am Tag statt rund 5. Dann nimmt die Prognose die
     * verteilten Werte desselben Kalendermonats, wenn es sie gibt (`seasonal_interpolated`),
     * sonst doch das Heizmodell.
     */
    public const HEAT_SUPPORT_MIN = 2;
    public const HEAT_SUPPORT_MARGIN = 0.5;
    /**
     * v3.9.0 (#38, Nachmessung) — Mindestanteil der Grundlast c an der mittleren Tagesrate
     * gemessener Sommermonate (Juni bis August, AnomalyService::SUMMER_REF_MONTHS), damit das
     * Heizmodell einen Monat ohne Vorgeschichte trägt (heatTrusted). Dieselbe Hälfte wie die
     * Gütesperre nach unten (AnomalyService::BASE_LOAD_MIN); die prüft aber erst ab zwei
     * Sommermonaten, diese Prüfung schon mit einem. In 160 Rückblicken an erfundenen Haushalten
     * lag c bei bestandener Gütesperre zwischen 0,49 und 1,11 dieser Rate (Median 0,87, nur
     * einmal unter 0,5), bei nicht bestandener höchstens bei 0,46. Mit Mai bis September als
     * Bezug (Heiztage im Mai und September) lagen fünf von 90 guten Modellen unter der Hälfte.
     */
    public const HEAT_BASE_MIN_SHARE = AnomalyService::BASE_LOAD_MIN;

    /**
     * v3.9.0 (#38, Nachmessung 2) — verteilte Werte eines Heiz-Verbrauchs zählen als Ersatz für
     * einen Monat ohne Vorgeschichte nur aus Abständen bis zu so vielen Tagen
     * (`reading_gap_days`, der längste Abstand, aus dem der Monat stammt). Innerhalb eines Abstands
     * wird nach Tagen verteilt, nicht nach Wetter; ein Abstand von zwei Monaten mischt den Monat
     * höchstens mit einem Nachbarmonat, ein längerer trägt Winterverbrauch in den Juli. Beim Melder
     * stammten Mai und Juli aus Abständen über den Winter und lagen beim Vier- bis
     * Viereinhalbfachen des Ist. 62 Tage sind zwei volle Monate (Juli und August); die kurzen
     * Sommerabstände der erfundenen Haushalte liegen bei 48 bis 62 Tagen. Arten ohne Wetterbezug
     * (Strom, Wasser) bleiben wie bisher: Ein Gartenzähler wird im Winter nicht abgelesen.
     */
    public const INTERP_GAP_MAX_DAYS = 62;

    /** v3.14.0 (Paket D3) — so viele Monatszeilen braucht eine Prognose mindestens (sonst `valid: false`, s. forMeter()). */
    public const MIN_MONTHS = 6;

    public function __construct(
        private ConsumptionService $consumption,
        private RegressionService $regression,
        private SettingsService $settings,
        private ContractService $contracts,
        private I18nService $i18n,
    ) {}

    /** v3.1.0 (H6) — für den Wechsel: Gruppenvertrag mit HT/NT als Mischpreis. */
    public function contractView(string $utility, array $meter, array $c, ?string $today = null): array
    {
        return $this->consumption->contractView($utility, $meter, $c, $today);
    }

    public function forMeter(string $utility, array $meter, array $opts = []): array
    {
        // v3.12.0 — `today` (Stichtag des Aufrufers, etwa der Werkstatt): die ganze Prognose an diesem
        // Tag (Monatszeilen, Subzähler), sonst heute
        if (is_string($opts['today'] ?? null)) {
            $today = $opts['today'];
            unset($opts['today']);
            return $this->consumption->atDate($today, fn() => $this->forMeter($utility, $meter, $opts));
        }
        // v3.14.0 (Paket A1, E2) — die Prognose lernt aus den tagesanteiligen Monaten wie bis v3.13: Nach dem Wetter
        // verteilt formt das Heizmodell die Monate, aus denen sie lernte (Zirkelschluss, Lektion 85). `historical` zeigt
        // die Monatswerte wie Tabelle und Auswertung
        if (!$this->consumption->distributionSuspended()) {
            $f = $this->consumption->withoutDistribution(fn() => $this->forMeter($utility, $meter, $opts));
            if (isset($f['historical'])) $f['historical'] = $this->consumption->forMeter($utility, $meter);
            return $f;
        }
        // v3.13.0 (Paket vertrag) — intern: die ungerundete Menge, die der Vertrag je Monat rechnet (memberQuantities);
        // nicht an Subzähler weitergeben
        $sink = ($opts['qty_sink'] ?? null) instanceof \ArrayObject ? $opts['qty_sink'] : null;
        unset($opts['qty_sink']);
        // v3.13.0 (Paket waermepumpe, E2) — intern: der Rest je Monat, den die HT/NT-Gruppe einer Wärmepumpe nach dem
        // Wetter auf ihre Zählwerke verteilt (groupWeatherShare); nicht an Subzähler weitergeben
        $hpRestSink = ($opts['hp_rest_sink'] ?? null) instanceof \ArrayObject ? $opts['hp_rest_sink'] : null;
        unset($opts['hp_rest_sink']);
        $u = Utilities::get($utility);
        $monthly = $this->consumption->forMeter($utility, $meter);
        if (count($monthly) < self::MIN_MONTHS) {
            return ['valid' => false, 'reason' => $this->i18n->t('errors.forecast.tooFewMonths')];
        }

        $valueField = $u['consumption_unit'] === 'kWh' ? 'kwh' : 'm3';
        // v3.1.0 (Review CALC-20) — Schmutzwasser-Anteil je Kalendermonat aus der
        // eigenen Historie (Gartenwasser im Sommer, separater Zähler); ohne Daten 1.
        $sewageShare = $utility === 'wasser' ? self::sewageShareByMonth($monthly) : [];
        $fcMonths   = (int)($opts['forecast_months'] ?? $this->settings->get('forecast_months', 12));
        $minDays    = (int)$this->settings->get('min_days_period', 20);
        $blendMax   = (float)$this->settings->get('blend_max', 0.80);
        $tempOffset = (float)($opts['temp_offset'] ?? 0.0);
        $priceFactor= (float)($opts['price_factor'] ?? 1.0);
        // v3.13.0 (Paket waermepumpe) — Strom nach dem Wetter (UtilityWeather): derselbe Weg wie beim Gas, auf der
        // Menge, die der Vertrag rechnet (`$series`, in der Kaskade der Rest ohne den Haushalt dahinter). Unter dem
        // Mindestmaß oder mit ausgeschaltetem Baustein der alte Weg mit Hinweis (`heat_pump_no_weather`)
        $hpw = $this->consumption->heatPumpWeather($utility, $meter, $monthly, 'forecast');
        $hpOn = (bool)($hpw['on'] ?? false);
        $series = $hpOn ? (array)$hpw['rows'] : $monthly;
        $hpBand = $hpOn && (bool)($this->consumption->heatPumpWeather($utility, $meter, $monthly, 'band')['on'] ?? false);
        // v3.15.0 (#102) — ein Gaszähler nur für Warmwasser rechnet ohne Heizgradtage (Utilities::isHeatingMeter)
        $hgt        = (!empty($u['hgt_relevant']) && Utilities::isHeatingMeter($utility, $meter)) || $hpOn;
        $hddBase    = $this->consumption->hddBaseFor($hpOn ? (array)$hpw['meter'] : $meter);   // v3.7.0 — die Heizgrenze des Zählers
        // v3.13.0 (E2) — das Normal der Wärmepumpe mit dem Trend der Temperatur (Heizgrenze − ΔT des Prognosejahrs);
        // sonst 0. `$hpShift` ist der Versatz des ersten Prognosemonats (Jahresband, Auskunft `normal_shift`)
        $shiftFor   = fn(int $yr): float => $hpOn ? $this->consumption->weatherNormalShift($yr, $hddBase - $tempOffset) : 0.0;
        $hpShift    = 0.0;
        // v3.13.0 (Paket speicher-auto) — Speicher und Wallbox neu im Verlauf: die Monate vor dem Einbau bereinigt
        // (DeviceArrival, Konzept §4.3 B, §4.4 A); nur auf dem alten Weg (nach dem Wetter rechnet die Wärmepumpe auf dem
        // Rest der Kaskade, der weder Speicher noch Wallbox enthält). Dazu bei einer Wallbox die Monate ohne Vorgeschichte
        // (§4.4 B). `historical` bleibt gemessen
        $dev = !$hpOn ? $this->consumption->deviceArrival($utility, $meter, $series) : null;
        if ($dev !== null && $dev['adjusted']) $series = $dev['rows'];
        // v3.13.0 — Gruppe, deren Mitglieder verschieden weit abgelesen sind: Nach dem letzten Monat, den jedes Mitglied
        // gemessen hat, fehlt in der Monatszeile ein Mitglied. Ein solcher Monat lernt nicht mit, wenn derselbe Kalendermonat
        // aus einem vollständigen Jahr bekannt ist; bis dahin zog er dessen Wert (etwa ein September nur mit HT) nach unten.
        // Ist er der einzige Wert seines Kalendermonats, bleibt er: Am Testhaushalt mit fünf Monaten Daten lag der Oktober
        // ohne ihn noch weiter neben der Wahrheit (Mittel der Sommermonate statt Heizbeginn).
        $lastYm = !empty($meter['is_group']) && !$hpOn ? $this->groupLastCommonMonth($utility, $meter) : null;
        if ($lastYm !== null) {
            $complete = [];
            foreach ($series as $m) if ((string)($m['ym'] ?? '') <= $lastYm) $complete[(int)($m['month'] ?? 0)] = true;
            $series = array_values(array_filter($series, fn($m) => (string)($m['ym'] ?? '') <= $lastYm || !isset($complete[(int)($m['month'] ?? 0)])));
        }
        $evm = $this->consumption->wallboxMonths($utility, $meter, $series);

        // Saisonprofil je Kalendermonat als Tagesrate (Teilmonate zählen
        // nicht, 28 und 31 Tage werden vergleichbar).
        $rates = array_fill(1, 12, []);
        $interpRates = array_fill(1, 12, []);   // v3.7.0 (#37)
        $interpAll = array_fill(1, 12, []);     // v3.9.0 — auch aus langen Abständen
        $seasonalHdd = array_fill(1, 12, []);
        $allRates = [];
        foreach ($series as $m) {
            // v1.4.0 — F1011: Monate vor der Zäsur beschreiben ein anderes
            // Gebäude. Sie dürfen weder das Saisonmittel noch die Regression
            // prägen, sonst prognostiziert der Tracker den Zustand vor der
            // Maßnahme weiter.
            if (!empty($m['pre_baseline'])) continue;
            $days = (int)($m['days'] ?? 0);
            if ($days < $minDays) continue;
            $rate = (float)($m[$valueField] ?? 0) / $days;
            $allRates[] = $rate;
            if ($hgt && ($m['hdd'] ?? 0) > 0) {
                $seasonalHdd[(int)$m['month']][] = (float)$m['hdd'];
            }
            // v3.7.0 (#37) — das Saisonprofil aus gemessenen Monaten: Ein verteilter
            // Januar hat die Tagesrate eines ganzen Winters. Nur wo ein Kalendermonat
            // nie gemessen wurde und kein Modell hilft, zählt die Verteilung — sie
            // ist dann immer noch besser als das Mittel des ganzen Jahres (ein
            // Gartenzähler, der im Winter nicht abgelesen wird). Das Tagesmittel
            // aller Monate stimmt auch für verteilte.
            // v3.9.0 (#38, Nachmessung 2) — bei Heizarten zählen als Ersatz zuerst nur verteilte Werte
            // aus kurzen Abständen (INTERP_GAP_MAX_DAYS); die aus langen erst, wenn es kein Heizmodell gibt
            if (!empty($m['interpolated'])) {
                $interpAll[(int)$m['month']][] = $rate;
                if (!$hgt || self::shortGap($m)) $interpRates[(int)$m['month']][] = $rate;
                continue;
            }
            $rates[(int)$m['month']][] = $rate;
        }
        // v3.7.0 (wirklichkeit-2, Schritt 3, N1) — ohne Wetterbezug ab drei Werten der
        // Median (ConsumptionService::seasonalRate); bei Heizarten bleibt es das Mittel
        $avgRate = array_map(fn($arr) => ConsumptionService::seasonalRate($arr, !$hgt), $rates);
        $avgInterp = array_map(fn($arr) => count($arr) ? array_sum($arr) / count($arr) : null, $interpRates);
        $avgInterpAll = array_map(fn($arr) => count($arr) ? array_sum($arr) / count($arr) : null, $interpAll);
        $overallRate = $allRates ? array_sum($allRates) / count($allRates) : 0.0;
        $avgHdd = array_map(fn($arr) => count($arr) ? array_sum($arr) / count($arr) : null, $seasonalHdd);

        // Regression fit (only for HGT-relevant) — v2.8.0: dieselbe
        // Punktauswahl wie Analyse und Bereinigung (eine Stelle).
        $reg = null;
        $regXMin = null;
        if ($hgt) {
            $pts = $this->consumption->regressionPoints($series, $utility);
            $model = (string)($opts['model'] ?? $this->settings->get('forecast_model', 'linear'));
            $reg = $this->regression->fit($model, $pts['x'], $pts['y'], $this->settings);
            // v3.7.0 (wirklichkeit-2) — die Heizkurve kennt nur Monate mit Heizgradtagen
            // über min_hdd_regression; darunter (Sommer) ist sie geraten
            $regXMin = $pts['x'] !== [] ? (float)min($pts['x']) : null;
        }
        // v3.7.0 (#37) — mit dem Zähler: zu wenig gemessene Monate → über die Ablesungsabstände
        $heat = $hpOn ? $hpw['model'] : ($hgt ? $this->consumption->heatModel($utility, $monthly, $meter) : null);
        // v3.7.0 (wirklichkeit-2) — Band und Heizanteil nur bei bestandener Gütesperre:
        // Bei echten Daten traf das 80-%-Band in keinem von fünf Rückblicken, weil das
        // Modell selbst danebenlag; ein Band um ein schlechtes Modell täuscht Sicherheit vor
        $quality = $hgt ? $this->consumption->anomalyQuality($utility, $series, $hpOn) : null;
        // v3.13.0 (Paket waermepumpe) — das Heizmodell mit der Kalibrierung der Saldo-Karte (HeatPumpWeather::CALIBRATE_FORECAST):
        // dieselben Monatsmengen in Prognose, Saldo und Werkstatt; nur mit verlässlichem Modell (sonst wie beim Gas)
        $hpCal = $hpOn && HeatPumpWeather::CALIBRATE_FORECAST ? $this->consumption->heatPumpCalibration($utility, $hpw) : null;
        if ($hpCal !== null && !$hpCal['trusted']) $hpCal = null;
        $poorFit = ($quality['model_quality'] ?? null) === 'poor';
        // v3.7.0 (wirklichkeit-2, Schritt 3, N3) — das Heizmodell steht nur auf den
        // Ablesungsabständen (oder fehlt), oder die Gütesperre kann es nicht prüfen:
        // Ein Band behauptete dann eine Sicherheit, die niemand geprüft hat
        $fewMeasured = $hgt && !Utilities::isDelivery($utility) && (($heat['basis'] ?? null) !== 'months' || $quality === null);
        // v3.9.0 (#38, Nachmessung) — trägt das Heizmodell einen Monat ohne Vorgeschichte? (s. heatTrusted)
        $summerRate = self::summerRate($rates);
        $heatTrusted = $heat !== null && self::heatTrusted($poorFit, (float)$heat['c'], $summerRate);
        // v3.9.0 (#38, Nachmessung 2) — ist das Heizmodell nicht verlässlich und gibt es keine verteilten
        // Werte aus kurzen Abständen, kommt ein Monat ohne Vorgeschichte aus dem Heizmodell mit angehobener
        // Grundlast: a × HGT + max(c, gemessene Sommerrate Juni bis August) × Tage (`heat_model_summer`).
        // Ohne gemessenen Sommer das Heizmodell wie gehabt; ein Jahresmittel ist nie der Ersatz
        $baseEff = $heat !== null && !$heatTrusted && $summerRate !== null ? max((float)$heat['c'], $summerRate) : null;
        // v3.13.0 (Paket sonne) — PV-Erzeugung und Einspeisung nach dem Wetter (PvWeatherModel); null bei anderen
        // Zählern. Option `pv_weather` (true/false) übersteuert den Schalter (Rückrechnung alt gegen neu)
        $pvw = $this->consumption->pvWeatherModel($utility, $meter, $monthly, isset($opts['pv_weather']) ? (bool)$opts['pv_weather'] : null);
        $pvModel = $pvw['model'] ?? null;
        // C2 — die Prognose verlangt das Klimanormal mit Einstrahlung (der Saldo kommt auch mit den eigenen Wetterdaten aus)
        if ($pvModel !== null && !$this->consumption->climate()->hasRadiation()) { $pvw = ['model' => null, 'reason' => 'no_normal']; $pvModel = null; }
        $pvRad12 = 0.0; $pvKRad12 = 0.0;

        // Fallback working price — the last month that carries one. Used only
        // when the active contract has no working price pflegt for a forecast
        // month (or there is no contract at all).
        $fallbackPrice = (self::lastKnownPrice($monthly, $valueField) ?? 0.0) * $priceFactor;

        // Contracts of this meter — for the per-month price/advance lookup.
        // v2.2.0 — Schattenverträge sind reine Was-wäre-wenn-Hypothesen und
        // gehören ausschließlich in den Tarifvergleich (gleiche Filterung wie
        // ConsumptionService::applyContracts/contractStatus). Ohne diesen Filter
        // übernahm ein Schattenvertrag die Preis-/Abschlagsprojektion, sobald der
        // letzte echte Vertrag vor dem Prognosehorizont endete — die Prognose
        // rechnete dann still mit einem Tarif, den es nicht gibt.
        // v3.1.0 (H6) — HT/NT einer Gruppe als Mischpreis
        $rawContracts = $this->rawContractsOf($utility, (string)($meter['id'] ?? ''));
        $contracts = array_values(array_map(fn($c) => $this->consumption->contractView($utility, $meter, $c), $rawContracts));
        // v3.15.0 (L-C1b, L-B4c F6) — Zählwerk im Gruppenvertrag: die Verträge der Gruppe für seine Arbeit (s. groupRegisterContracts)
        $viaGroup = $this->groupRegisterContracts($utility, $meter, $rawContracts);

        // Unsicherheit (v2.8.0): Gewicht der Wetterstreuung = Verbrauch je
        // Gradtag, dazu das Rauschen des Modells.
        $z = (float)$this->settings->get('confidence_band_sigma', 1.28);
        $slope = $heat['a'] ?? (($reg['model'] ?? '') === 'linear' ? (float)($reg['a'] ?? 0) : null);
        if ($hpCal !== null && $slope !== null) $slope *= $hpCal['heat'];   // v3.13.0 — kalibrierter Heizanteil (s. $hpCal)
        $residSd = $heat['resid_sd'] ?? null;
        $fewYears = false;
        $ownSd = [];
        if (!$hgt) {
            // v3.7.0 (wirklichkeit-2, Schritt 3, N1) — gepoolte Streuung je Kalendermonat
            // über die Jahre: Freiheitsgrade Σ(n − 1), nicht (Anzahl − 1). Mit einem Wert
            // je Monat ist jede Abweichung null — das Band hatte bei Wasser die Breite null,
            // bei Strom mit zwei Jahren ±1 bis 2 %. Unter BAND_MIN_DOF kein Band (`few_years`).
            // Dazu die eigene Streuung jedes Kalendermonats: Ein Monat, dessen Jahre sich
            // widersprechen (Urlaub, halber Wert), trägt diesen Widerspruch in sein Band —
            // gepoolt verschwände ein einzelner Ausreißer in den anderen elf Monaten.
            $sq = 0.0; $dof = 0;
            foreach ($rates as $mo => $list) {
                $n = count($list);
                if ($n < 2) continue;
                $mean = array_sum($list) / $n;
                $own = 0.0;
                foreach ($list as $r) $own += ($r - $mean) ** 2;
                $sq += $own;
                $dof += $n - 1;
                $ownSd[$mo] = sqrt($own / ($n - 1));
            }
            $fewYears = $dof < self::BAND_MIN_DOF;
            $residSd = $fewYears ? null : sqrt($sq / $dof);   // je Tag
        }
        // v3.13.0 (Paket sonne) — PV nach dem Wetter: das Band kommt aus dem Modell (PvWeatherModel::month)
        if ($pvModel !== null) $fewYears = false;

        // Build forecast months
        $start = new \DateTime((end($monthly)['ym'] ?? date('Y-m')) . '-01');
        $start->modify('first day of next month');
        $blendW = $reg && ($reg['valid'] ?? false) ? min($blendMax, (float)$reg['r2']) : 0.0;

        // v3.9.0 (F1032, #40) — Subzähler mit eigenem Vertrag: Ihre Prognose rechnet der
        // Vertrag dieses Zählers nicht; Kosten und Abschlag nur auf den Rest
        $deduct = $this->deductionForecast($utility, $meter, $opts, $valueField, clone $start, $fcMonths);
        // v3.13.0 (Paket vertrag, #40) — Gruppe mit HT/NT-Vertrag: die Menge eines Monats ist die Summe der
        // Prognosen ihrer Zählwerke (s. memberQuantities)
        // v3.13.0 (Paket vertrag, §4.5 B) — dazu je Monat die Menge, die der Vertrag je Zählwerk rechnet
        // v3.13.0 (Paket waermepumpe, E2) — die HT/NT-Gruppe einer Wärmepumpe nach dem Wetter rechnet ihr eigenes
        // Wettermodell und verteilt es nach den Anteilen ihrer Zählwerke (registerShares); die Zählwerke nehmen ihren
        // Anteil davon (groupWeatherShare). Gruppe = HT + NT bleibt, ohne dass jedes Zählwerk ein eigenes Modell fittet
        $hpShares = !empty($meter['is_group']) && $hpOn && $this->perRegisterGroup($utility, $meter, $contracts)
            ? $this->consumption->registerShares($utility, $meter) : null;
        ['qty' => $memberQty, 'billed' => $memberBilled] = !empty($meter['is_group']) && $hpShares === null
            ? $this->memberQuantities($utility, $meter, $contracts, $opts, $valueField, $start->format('Y-m'), $fcMonths) : ['qty' => [], 'billed' => []];
        $memberMoney = !empty($meter['is_group']) && $rawContracts === []
            ? $this->memberMoney($utility, $meter, $opts, $valueField, $start->format('Y-m'), $fcMonths) : [];   // v3.15.1 (#145)
        // Das Zählwerk nimmt seinen Anteil auch dann, wenn es für sich unter dem Mindestmaß bleibt (die Gruppe besteht
        // es): sonst wäre die Gruppe die Summe der Anteile, das Zählwerk aber nach dem alten Weg, Gruppe ≠ HT + NT
        $fromGroup = empty($meter['is_group']) && $hpw !== null && ($hpOn || ($hpw['reason'] ?? null) !== 'not_validated')
            ? $this->groupWeatherShare($utility, $meter, $opts) : [];
        // v3.9.0 (auswertung, Zusatzbefund) — ohne Wetterbezug und ohne zwölf gemessene
        // Kalendermonate ist das Profil ein Flickwerk: gemessene Monate aus einem Jahr, verteilte
        // als Mittel aller Jahre. Bei echten Strom-Daten (fast nur verteilt) lag die Prognose im
        // Rückblick durchweg 12 bis 26 % zu tief; im unordentlichen Testhaushalt senkten vier
        // Sommer-Ablesungen die Jahresmenge um gut 5 %, obwohl der Verbrauch derselbe blieb.
        // Die Jahresmenge folgt dann dem Verbrauch der letzten 365 Tage; das Profil verteilt sie
        // nur noch auf die Monate. Zwischen zwei Ablesungen stimmt die Summe auch verteilter Monate.
        $levelK = 1.0; $level = null;
        $coveredMonths = count(array_filter($avgRate, fn($v) => $v !== null));
        if (!$hgt && $coveredMonths < 12 && !Utilities::isDelivery($utility) && !Utilities::isFeedIn($utility)
            && !Utilities::isGenerationOnly($utility)
            // v3.13.0 (Paket speicher-auto) — das Niveau der letzten 365 Tage aus den bereinigten Monaten (s. $dev)
            && ($level = self::lastYearLevel($dev !== null && $dev['adjusted'] ? $series : $monthly, $valueField)) !== null) {
            $profile = 0.0; $fcDays = 0;
            $d = clone $start;
            for ($i = 0; $i < 12; $i++, $d->modify('first day of next month')) {
                $mo = (int)$d->format('n');
                $dim = (int)$d->format('t');
                // v3.13.0 (Paket speicher-auto) — Wallbox: Ladevorgänge vor verteilten Werten, die Annahme vor dem Mittel
                $evS = ($evm['basis'][$mo] ?? null) === 'sessions' ? $evm['rate'][$mo] : null;
                $evA = ($evm['basis'][$mo] ?? null) === 'assumption' ? $evm['rate'][$mo] : null;
                $profile += ($avgRate[$mo] ?? $evS ?? $avgInterp[$mo] ?? $evA ?? $overallRate) * $dim;
                $fcDays += $dim;
            }
            if ($profile > 0) $levelK = $level['per_day'] * $fcDays / $profile;
            else $level = null;
        }

        $forecast = [];
        $runningBalance = 0.0;
        $hddSource = null;
        $missing = [];
        $weatherVar = 0.0; $noiseVar = 0.0; $annualValue = 0.0; $bandMonths = 0; $bandOk = true; $regPart = 0.0;
        $annualDed = 0.0;   // v3.13.0 (Paket waermepumpe) — Abzug der Subzähler in den ersten zwölf Monaten (Rest nach dem Wetter)
        for ($i = 0; $i < $fcMonths; $i++) {
            $ym = $start->format('Y-m');
            $mn = (int)$start->format('n');
            $yr = (int)$start->format('Y');
            $daysInMonth = (int)date('t', mktime(0, 0, 0, $mn, 1, $yr));

            // Heizgradtage des Prognosemonats
            $hdd = null; $hddSd = null;
            if ($hgt) {
                $shift = $shiftFor($yr);
                if ($i === 0) $hpShift = $shift;
                $normal = $this->consumption->hddNormal($mn, $hddBase - $tempOffset - $shift);
                if ($normal !== null) {
                    $hdd = $normal['mean'];
                    $hddSd = $normal['sd'];
                    $hddSource ??= $normal['source'];
                } elseif ($avgHdd[$mn] !== null) {
                    // alter Weg: Mittel der Verbrauchsmonate, Versatz linear
                    $hdd = max(0.0, $avgHdd[$mn] - $tempOffset * $daysInMonth);
                    $hddSource ??= 'consumption_months';
                }
            }

            $seasonalVal = $avgRate[$mn] !== null ? $avgRate[$mn] * $daysInMonth : null;
            // v3.7.0 (#37) — „fehlt“ heißt: kein gemessener Wert (verteilte füllen nur auf)
            if ($seasonalVal === null) $missing[] = $mn;
            $regressionVal = ($reg && ($reg['valid'] ?? false) && $hdd !== null)
                ? $this->regression->predict($reg, $hdd) : null;
            // v3.7.0 (wirklichkeit-2, Punkt 8) — mit gemessenem Saisonwert keine Heizkurve
            //   unter ihren Punkten: Im Sommer lag die Gerade bei einer konvexen
            //     Heizkurve auf null (Achsenabschnitt negativ), mit Gewicht 0,8 fehlte so
            //     fast das ganze Warmwasser — bei echten Daten rund 23 % im Jahr, auch
            //     in der Menge fürs Vergleichsportal
            //   bei nicht bestandener Gütesperre: Der gemessene Monat ist näher als das Modell
            //   v3.9.0 (#38, Rückblick) — und nicht, wo Knick oder Sigmoide flach sind (s. regressionFlat)
            if ($seasonalVal !== null && $regressionVal !== null
                && ($poorFit || ($regXMin !== null && $hdd < $regXMin) || self::regressionFlat($reg, $hdd))) {
                $regressionVal = null;
            }
            $heatVal = ($heat !== null && $hdd !== null)
                ? $heat['a'] * $hdd + $heat['c'] * $daysInMonth : null;
            // v3.13.0 (Paket waermepumpe) — kalibriert (s. $hpCal); die Mischung mit dem Saisonprofil nach R² bleibt,
            // gemischt wird mit dem kalibrierten Heizmodell statt mit der Regression der Monatssummen
            if ($hpCal !== null && $heatVal !== null) {
                $heatVal = $heat['a'] * $hdd * $hpCal['heat'] + $heat['c'] * $daysInMonth * $hpCal['base'];
                if ($regressionVal !== null) $regressionVal = $heatVal;
            }

            if ($seasonalVal !== null && $regressionVal !== null) {
                $blended = $blendW * $regressionVal + (1 - $blendW) * $seasonalVal;
                $method = sprintf('blend(reg=%.2f, seasonal=%.2f)', $blendW, 1 - $blendW);
            } elseif ($seasonalVal !== null) {
                $blended = $seasonalVal;
                $method = 'seasonal_only';
            } elseif ($heatVal !== null && ($avgInterp[$mn] === null || ($heatTrusted && $this->heatKnows($heat, $hdd / $daysInMonth)))) {
                // v3.9.0 (#38, Rückblick) — Kalendermonat ohne eigene Historie: das Heizmodell,
                // a × HGT des Normals zur Heizgrenze des Zählers + c × Tage (s. HEAT_SUPPORT_MIN);
                // ohne verlässliches Modell mit der gemessenen Sommerrate als Grundlast (s. $baseEff)
                if ($baseEff !== null && $baseEff > (float)$heat['c']) {
                    $heatVal = $heat['a'] * $hdd + $baseEff * $daysInMonth;
                    $method = 'heat_model_summer';
                } else {
                    $method = 'heat_model';
                }
                $blended = $heatVal;
            } elseif ($regressionVal !== null && $heatVal === null) {
                // ohne Heizmodell: die Regression allein (bis v3.8 vor dem Heizmodell, s. HEAT_SUPPORT_MIN)
                $blended = $regressionVal;
                $method = 'regression_only';
            } elseif (($evm['basis'][$mn] ?? null) === 'sessions') {
                // v3.13.0 (Paket speicher-auto, §4.4 B) — Wallbox: der Kalendermonat aus ihren Ladevorgängen (evcc)
                $blended = $evm['rate'][$mn] * $daysInMonth;
                $method = 'ev_sessions';
            } elseif ($avgInterp[$mn] !== null) {
                // v3.7.0 (#37) — nur verteilte Werte für diesen Kalendermonat
                $blended = $avgInterp[$mn] * $daysInMonth;
                $method = 'seasonal_interpolated';
            } elseif ($heatVal === null && $avgInterpAll[$mn] !== null) {
                // v3.9.0 — ohne Heizmodell auch aus langen Abständen: immer noch der Kalendermonat
                $blended = $avgInterpAll[$mn] * $daysInMonth;
                $method = 'seasonal_interpolated';
            } elseif (($evm['basis'][$mn] ?? null) === 'assumption') {
                // v3.13.0 (Paket speicher-auto, §4.4 B) — Wallbox ohne Vorgeschichte: nach der Annahme (DeviceArrival::EV_PER_KELVIN)
                $blended = $evm['rate'][$mn] * $daysInMonth;
                $method = 'ev_assumed';
            } else {
                // Ohne Wetterbezug oder ohne Modell: Tagesmittel aller Monate
                $blended = $overallRate * $daysInMonth;
                $method = 'filled';
            }
            $blended *= $levelK;   // v3.9.0 — 1 außer beim Niveau der letzten 365 Tage (s. o.)
            if (isset($memberQty[$ym])) $blended = $memberQty[$ym];   // v3.13.0 (Paket vertrag) — HT + NT
            if (isset($fromGroup[$ym])) $blended = $fromGroup[$ym];   // v3.13.0 (E2) — Anteil am Wettermodell der Gruppe (Rest)

            // Band je Monat
            $bandLow = $bandHigh = null;
            $wSd = ($slope !== null && $hddSd !== null) ? $slope * $hddSd : null;
            // v3.7.0 (Schritt 3, N1) — ohne Heizmodell mindestens die Streuung, unter der auch
            // die Anomalie-Erkennung nichts meldet (10 % des Monats, AnomalyService::noiseFloor):
            // Ein Monat schwankt im Alltag um einige Prozent, auch wenn zwei Jahre gleich waren
            $nSd = $residSd !== null ? ($hgt ? $residSd
                : max(max($residSd, $ownSd[$mn] ?? 0.0) * $daysInMonth, AnomalyService::noiseFloor($blended, 0.0))) : null;
            // v3.13.0 (Paket waermepumpe) — Wärmepumpe nach dem Wetter ohne geprüftes Band: keins (HeatPumpWeather::BAND_ENABLED)
            if ($hpOn && !$hpBand) { $wSd = null; $nSd = null; }
            if (!$poorFit && !$fewMeasured && ($wSd !== null || $nSd !== null)) {
                $half = $z * sqrt(($wSd ?? 0.0) ** 2 + ($nSd ?? 0.0) ** 2);
                $bandLow = round(max(0.0, $blended - $half), 1);
                $bandHigh = round($blended + $half, 1);
            }
            // v3.13.0 (Paket sonne) — PV nach dem Wetter: k(Jahreszeit) × Einstrahlung des Normals, in gemessenen
            // Kalendermonaten gemischt mit dem Saisonprofil (PvWeatherModel::PV_BLEND, wie die Heizkurve bei Gas)
            $pvNormal = $pvModel !== null ? $this->consumption->climate()->radForMonth($mn) : null;
            if ($pvNormal !== null) {
                $p = PvWeatherModel::month($pvModel, $mn, $pvNormal, $daysInMonth, $z, $seasonalVal,
                    PvWeatherModel::blendWeight($utility, !empty($pvNormal['trend'])));   // C2: mit Trend keine Mischung
                [$blended, $bandLow, $bandHigh, $wSd, $nSd] = [$p['value'], $p['low'], $p['high'], $p['w_sd'], $p['n_sd']];
                $method = $p['blended'] ? 'pv_weather_blend' : 'pv_weather';
                if ($i < 12) { $pvRad12 += $pvNormal['mean']; $pvKRad12 += $p['k'] * $pvNormal['mean']; }
            }
            if ($i < 12) {
                $annualValue += $blended;
                // v3.9.0 (L4) — wie viel der Jahresmenge wirklich aus der Heizkurve kommt
                // v3.9.0 (#38, Rückblick) — auch ein Monat aus dem Heizmodell kommt ganz aus der Heizkurve
                $regPart += str_starts_with($method, 'blend(') ? $blendW * (float)$regressionVal
                    : (in_array($method, ['regression_only', 'heat_model', 'heat_model_summer'], true) ? $blended : 0.0);
                $bandMonths++;
                if ($wSd === null && $nSd === null) $bandOk = false;
                $weatherVar += ($wSd ?? 0.0) ** 2;
                $noiseVar += ($nSd ?? 0.0) ** 2;
            }

            // F-02: full contract-aware monthly finance projection.
            // v3.9.0 (F1032) — mit Rest-Abrechnung auf die Restmenge (nie unter null)
            $ded = $deduct[$ym] ?? null;
            // v3.13.0 (Paket waermepumpe) — nach dem Wetter steht $blended für die Menge des Vertrags (in der Kaskade
            // der Rest); gemessen wird am Zähler Rest + Abzug, das Band wandert mit. Nicht bei der HT/NT-Gruppe mit der
            // Summe ihrer Zählwerke (Paket vertrag, $memberQty): Dort ist $blended schon die Messung (jedes Zählwerk
            // rechnet seinen Rest selbst nach dem Wetter, Gruppe = HT + NT). Seit E2 rechnet die HT/NT-Gruppe nach dem
            // Wetter mit registerShares statt der Summe; die Bedingung bleibt als Rückfall. Das Zählwerk mit seinem
            // Anteil an der Gruppe ($fromGroup) bekommt seinen Abzug auch unter dem eigenen Mindestmaß
            if (($hpOn || isset($fromGroup[$ym])) && $ded !== null && !isset($memberQty[$ym])) {
                $blended += $ded['kwh'];
                if ($bandLow !== null) { $bandLow = round($bandLow + $ded['kwh'], 1); $bandHigh = round($bandHigh + $ded['kwh'], 1); }
                if ($i < 12) $annualDed += $ded['kwh'];
            }
            $billedVol = $ded !== null ? max(0.0, $blended - $ded['kwh']) : $blended;
            // v3.13.0 (E2) — HT/NT-Gruppe nach dem Wetter: der Rest (auf 0,1 kWh, wie ihn die Zählwerke übernehmen) nach den
            // Anteilen auf die Zählwerke; die Menge der Gruppe ist die Summe der Zählwerke (je Zeile gerundet wie dort)
            if ($hpShares !== null) {
                $restR = round($billedVol, 1);
                $total = 0.0;
                $memberBilled[$ym] = [];
                foreach ($hpShares['shares'] as $mid => $byMonth) {
                    $part = (float)($byMonth[$mn] ?? 0.0) * $restR;
                    $own = 0.0;
                    foreach ($hpShares['subs'][$mid] ?? [] as $sid) $own += (float)($ded['by'][$sid] ?? 0.0);
                    $total += round($part + $own, 1);
                    $memberBilled[$ym][$mid] = $part;
                }
                $blended = $total;
                $billedVol = $restR;
                if ($hpRestSink !== null) $hpRestSink[$ym] = $restR;
            }
            $fin = $this->projectMonthFinances(
                $utility, $contracts, $yr, $mn, $billedVol, $fallbackPrice, $priceFactor, $sewageShare[$mn] ?? 1.0
            );
            // v3.6.0 (F1031) — die Kosten eines Monats sind linear in der Menge
            // (Arbeitspreis × Menge + Grundpreis − Boni, tagesgenau). Fester Teil
            // und Preis je Einheit lassen die Prognose-Werkstatt andere Mengen
            // mit genau dieser Rechnung bewerten, ohne zweite Formel.
            $fixed = $this->projectMonthFinances($utility, $contracts, $yr, $mn, 0.0, $fallbackPrice, $priceFactor, $sewageShare[$mn] ?? 1.0)['cost'];
            $unit  = $this->projectMonthFinances($utility, $contracts, $yr, $mn, 1.0, $fallbackPrice, $priceFactor, $sewageShare[$mn] ?? 1.0)['cost'] - $fixed;
            // v3.13.0 (Paket vertrag, Konzept §4.5 B) — HT/NT-Gruppe: die Arbeit des Monats je Zählwerk zu seinem Preis
            // (memberEnergyCost) statt Gesamtmenge × Mischpreis der letzten zwölf Monate; Grundpreis, Abschlag und Boni
            // wie bisher aus dem Gruppenvertrag. Der Preis je Einheit ist der des Monats (für die Werkstatt).
            if (isset($memberBilled[$ym])) {
                $billedVol = array_sum($memberBilled[$ym]);
                $energy = $this->memberEnergyCost($utility, $rawContracts, $memberBilled[$ym], $yr, $mn, $fallbackPrice, $priceFactor);
                $fin['cost'] = $fixed + $energy;
                if ($billedVol > 0) {
                    $unit = $energy / $billedVol;
                    $fin['working_price_ct'] = $unit * 100;
                }
            }
            // v3.15.0 (L-C1b, L-B4c F6) — Zählwerk im Gruppenvertrag: an jedem Tag der Vertrag, der für das Zählwerk gilt
            // (eigene und Gruppenverträge wie in den Monatszeilen, ConsumptionService::contractScope). Die Arbeit zu dem Preis,
            // den der Vertrag für dieses Zählwerk und diesen Tag hat, mit derselben Rechnung wie die Gruppe (registerEnergy):
            // datierte Preise tagesgenau, Preise je Monat mit Annahme. Grundpreis, Boni und Abschlag nur aus eigenen Verträgen
            // (die des Gruppenvertrags trägt die Gruppe). So ist je Monat Gruppe = Zählwerke + feste Kosten der Gruppe; an
            // Tagen ohne Preis für das Zählwerk sein letzter bekannter Preis (Lead F1 A). Bis dahin rechnete das Zählwerk nur
            // mit eigenen Verträgen: ohne sie jeden Monat zum letzten bekannten Preis, mit einem abgelaufenen eigenen Vertrag
            // diesen weiter (fortgeschrieben, samt Grundpreis und Abschlag)
            if ($viaGroup !== null) {
                $mid = (string)($meter['id'] ?? '');
                $fin = $this->projectStandardMonth($viaGroup, $yr, $mn, 0.0, $fallbackPrice, $priceFactor, fn(array $c) => empty($c['meter_group_id']));
                $fixed = $fin['cost'];
                $fin['cost'] = $fixed + $this->registerEnergy($utility, $viaGroup, $mid, $billedVol, $yr, $mn, $fallbackPrice, $priceFactor);
                $unit = $this->registerEnergy($utility, $viaGroup, $mid, 1.0, $yr, $mn, $fallbackPrice, $priceFactor);
                $fin['working_price_ct'] = $unit * 100;
            }
            // v3.15.1 (#145) — Gruppe ohne gemeinsamen Vertrag: das Geld aus den Verträgen ihrer Zähler (memberMoney)
            if (isset($memberMoney[$ym])) {
                [$fixed, $unit] = $memberMoney[$ym];
                $fin['cost'] = $fixed + $unit * $billedVol;
                $fin['working_price_ct'] = $unit * 100;
            }
            $runningBalance += $fin['cost'] - ($fin['advance'] ?? 0.0);
            if ($sink !== null) $sink[$ym] = $billedVol;
            // Heizanteil des Monats aus dem Heizmodell (a × HGT gegen Grundlast c × Tage)
            // v3.13.0 (Paket waermepumpe) — Rest nach dem Wetter: Anteil an der Menge des Zählers (Rest + Abzug)
            $heatShare = ($heat !== null && $hdd !== null && $heatVal > 0)
                ? $heat['a'] * $hdd / ($heatVal + ($hpOn && $ded !== null ? $ded['kwh'] : 0.0)) : null;

            $forecast[] = [
                'ym'                => $ym,
                'year'              => $yr,
                'month'             => $mn,
                $valueField         => round($blended, 1),
                'hdd_estimated'     => $hdd !== null ? round($hdd, 1) : 0.0,
                'band_low'          => $bandLow,
                'band_high'         => $bandHigh,
                'cost_estimated'    => round($fin['cost'], 2),
                'advance_estimated' => $fin['advance'] !== null ? round($fin['advance'], 2) : null,
                'balance_running'   => round($runningBalance, 2),
                'working_price_ct'  => $fin['working_price_ct'] !== null
                                       ? round($fin['working_price_ct'], 4) : null,
                'contract_id'       => $fin['contract_id'],
                'contract_assumed'  => $fin['assumed'],
                'method'            => $method,
                'heat_share'        => $heatShare !== null ? round($heatShare, 4) : null,   // v3.6.0 (F1031)
                'fixed_eur'         => round($fixed, 4),                                       // v3.6.0 (F1031)
                'unit_eur'          => round($unit, 6),                                        // v3.6.0 (F1031)
            ];
            // v3.9.0 (F1032) — Rest-Abrechnung (additiv): Menge des Vertrags, Abzug der Subzähler, Hinweis
            if ($ded !== null) {
                $last = array_key_last($forecast);
                $forecast[$last]['billed_kwh'] = round($billedVol, 1);
                $forecast[$last]['deducted_kwh'] = round($ded['kwh'], 1);
                $forecast[$last]['rest_of'] = SubmeterRest::restOf($blended, $ded['by'], $ded['names']);
            }
            $start->modify('first day of next month');
        }
        $forecast = $this->withGroupContract($utility, $meter, $forecast);
        $forecast = $this->withPriceOrigin($utility, $meter, $forecast);   // v3.15.0 (#88, E86)

        // Jahresband: Das Wetter eines Jahres wirkt auf alle Monate zugleich —
        // mit der Jahresstreuung aus dem Klimanormal statt der Monatssumme.
        $annual = null;
        // das Jahr ohne Band (v3.7.0, wirklichkeit-2): Gütesperre, zu wenig gemessen (Schritt 3,
        // N3) oder ohne Heizmodell keine Streuung über die Jahre (N1)
        $withheld = $poorFit ? 'poor_fit' : ($fewMeasured ? 'few_measured' : ($fewYears ? 'few_years' : null));
        // v3.13.0 (Paket sonne) — PV nach dem Wetter mit zu wenigen Abständen für eine Streuung: das Jahr ohne Band
        if ($pvModel !== null && empty($pvModel['band'])) $withheld = 'pv_few_points';
        // v3.13.0 (Paket waermepumpe) — Wärmepumpe nach dem Wetter, Band nicht freigeschaltet (HeatPumpWeather::BAND_ENABLED)
        if ($hpOn && !$hpBand) $withheld ??= 'heat_pump_band';
        if ($bandMonths === 12 && $withheld !== null) {
            $annual = ['value' => round($annualValue + $annualDed, 1), 'low' => null, 'high' => null, 'sigma' => $z, 'level_pct' => null, 'withheld' => $withheld];
        } elseif ($bandMonths === 12 && $bandOk) {
            $yearSd = ($hgt && $slope !== null) ? $this->consumption->hddNormalYearSd($hddBase - $tempOffset - $hpShift) : null;
            $weather = $yearSd !== null ? ($slope * $yearSd) ** 2 : $weatherVar;
            // v3.13.0 (Paket sonne) — PV: die Sonne eines Jahres wirkt auf alle Monate zugleich (Streuung der
            // Jahressumme im Normal × mittleres k der zwölf Monate, nach der Einstrahlung gewichtet)
            $radYearSd = $pvModel !== null ? $this->consumption->climate()->radYearSd() : null;
            if ($radYearSd !== null && $pvRad12 > 0) $weather = ($pvKRad12 / $pvRad12 * $radYearSd) ** 2;
            $half = $z * sqrt($weather + $noiseVar);
            // v3.13.0 (Paket waermepumpe) — `$annualDed` 0 außer beim Rest nach dem Wetter (Band um den Rest, Jahr am Zähler)
            $annual = [
                'value'     => round($annualValue + $annualDed, 1),
                'low'       => round(max(0.0, $annualValue - $half) + $annualDed, 1),
                'high'      => round($annualValue + $half + $annualDed, 1),
                'sigma'     => $z,
                'level_pct' => (int)round((2 * self::normalCdf($z) - 1) * 100),
            ];
        }

        // Hinweise (Lektion 33: nicht stumm)
        $warnings = [];
        // v3.7.0 (#37) — „Verbrauch für N Kalendermonate“ zählt gemessene Kalendermonate:
        // Ohne sie lag die Prognose bei echten Daten ohne Warnung weit daneben
        $covered = $coveredMonths;
        if ($covered < 12) {
            $warnings[] = [
                'code'    => 'history_short',
                'months'  => $covered,
                'missing' => array_values(array_unique($missing)),
            ];
        }
        // v3.9.0 (auswertung, Zusatzbefund) — die Jahresmenge kommt aus den letzten 365 Tagen
        if ($level !== null) {
            $warnings[] = ['code' => 'level_last_year', 'value' => round($level['value'], 1), 'from' => $level['from'], 'to' => $level['to'],
                'factor' => round($levelK, 4)];
        }
        if ($hgt && $hddSource !== 'climate_normal') {
            // v3.7.0 (wirklichkeit-2) — es gibt ein Normal, aber nicht für diese Heizgrenze
            // (gespeichert vor dem Raster ab 6 °C, oder außerhalb des Rasters): sagen, statt
            // still mit der nächsten Rastergrenze zu rechnen
            $climate = $this->consumption->climate();
            $warnings[] = $climate->summary() !== null && !$climate->covers($hddBase - $tempOffset)
                ? ['code' => 'climate_normal_grid', 'base' => round($hddBase - $tempOffset, 1), 'min' => ClimateNormalService::BASE_MIN,
                   'max' => ClimateNormalService::BASE_MAX, 'hdd_source' => $hddSource]
                : ['code' => 'no_climate_normal', 'hdd_source' => $hddSource];
        }
        // v3.7.0 (#37) — verteilte Monate prägen weder Saisonprofil noch Heizkurve;
        // die Prognose sagt, worauf sie stattdessen beruht (Lektion 33: nicht stumm)
        $interp = count(array_filter($monthly, fn($m) => !empty($m['interpolated']) && empty($m['pre_baseline'])));
        if ($interp > 0) {
            $info = $this->consumption->interpolationInfo($utility, $meter, $monthly);
            $warnings[] = ['code' => 'interpolated', 'months' => $interp, 'readings' => $info['readings'] ?? null,
                'heat_basis' => $heat['basis'] ?? null];
        }
        // v3.7.0 (wirklichkeit-2) — Gütesperre: kein Band, Heizanteil unsicher
        if ($poorFit) {
            $warnings[] = ['code' => 'poor_fit', 'ratio' => $quality['ratio'], 'reasons' => $quality['reasons']];
        }
        // v3.7.0 (Schritt 3, N3) — zu wenig gemessen, um das Heizmodell zu prüfen: kein Band
        if ($fewMeasured) {
            $warnings[] = ['code' => 'few_measured', 'heat_basis' => $heat['basis'] ?? null];
        }
        // v3.7.0 (wirklichkeit-2) — die gewählte Heizkurve passt nicht (zu wenig Punkte,
        // R² zu klein, entartet): Die Prognose rechnet dann ohne sie weiter und sagt es
        if ($reg !== null && empty($reg['valid'])) {
            $warnings[] = ['code' => 'regression_invalid', 'model' => (string)($reg['model'] ?? ''), 'reason' => (string)($reg['reason'] ?? 'too_few_points'),
                'n' => (int)($reg['n'] ?? 0), 'r2' => isset($reg['r2']) ? (float)$reg['r2'] : null];
        }
        // v3.13.0 (Paket sonne) — PV ohne Wettermodell: warum das Saisonprofil bleibt (Lektion 33: nicht stumm)
        if ($pvw !== null && $pvModel === null) $warnings[] = ['code' => 'pv_no_weather', 'reason' => $pvw['reason']];
        // v3.13.0 (Paket waermepumpe) — Wärmepumpe ohne Wettermodell: warum das Saisonprofil bleibt (zeigen statt raten)
        if ($hpw !== null && !$hpOn) $warnings[] = ['code' => 'heat_pump_no_weather', 'reason' => $hpw['reason']];
        // v3.13.0 (Paket speicher-auto) — Speicher bzw. Wallbox neu im Verlauf: bereinigt oder warum nicht (mit Zäsur-Vorschlag)
        foreach ($dev['warnings'] ?? [] as $w) $warnings[] = $w;
        // v3.13.0 (Paket speicher-auto, §4.4 B) — Wallbox: welche Kalendermonate aus Ladevorgängen bzw. der Annahme kommen
        $evUsed = fn(string $m) => array_values(array_unique(array_map(fn($f) => (int)$f['month'], array_filter($forecast, fn($f) => $f['method'] === $m))));
        if ($evm !== null && ($evUsed('ev_sessions') !== [] || $evUsed('ev_assumed') !== [])) {
            $warnings[] = ['code' => 'ev_months', 'sessions' => $evUsed('ev_sessions'), 'assumed' => $evUsed('ev_assumed'),
                'per_kelvin_pct' => DeviceArrival::EV_PER_KELVIN * 100, 'temp_ref' => DeviceArrival::EV_TEMP_REF];
        }
        // v3.14.0 (Paket D3) — Gruppe, in der einem Mitglied in Betrieb die eigene Prognose fehlt: Die Gruppe rechnet dann
        // aus ihren Monatszeilen, in denen es vor seinem Beginn fehlt (memberQuantities gibt auf), und kann zu niedrig
        // liegen. Bis dahin ohne Hinweis (Lektion 33: nicht stumm). Die Prognosemonate bleiben, wie sie sind
        if (!empty($meter['is_group']) && ($short = $this->membersWithoutForecast($utility, $meter)) !== []) {
            $warnings[] = ['code' => 'member_no_forecast', 'members' => $short, 'min_months' => self::MIN_MONTHS];
        }

        // v3.1.0 (H4, MKT-26) — CO₂-Preis-Szenario: Mehrkosten ab einem Jahr, wenn der
        // Preis höher läge. Nur Ausweis — cost_estimated bleibt unverändert.
        $co2Scenario = null;
        $scenario = $opts['co2_scenario_eur_t'] ?? $this->settings->get('co2_price_scenario_eur_t');
        if ($scenario !== null && $scenario !== '' && is_numeric($scenario)) {
            $from = (int)($opts['co2_scenario_from'] ?? $this->settings->get('co2_price_scenario_from', 2028));
            $sum12 = 0.0; $deltaCt = null;
            foreach ($forecast as $i => &$f) {
                if ((int)$f['year'] < $from) continue;
                $ct = Co2CostService::scenarioDeltaCtPerKwh($this->settings, $utility, (float)$scenario, (int)$f['year']);
                if ($ct === null) break;
                $deltaCt ??= $ct;
                $f['co2_delta_eur'] = round((float)($f['kwh'] ?? 0) * $ct / 100, 2);
                if ($i < 12) $sum12 += $f['co2_delta_eur'];
            }
            unset($f);
            if ($deltaCt !== null || Co2CostService::factorFor($this->settings, $utility) !== null) {
                // v3.15.1 (#150) — fünf Stellen: Die Seite rundet auf zwei, und zwar nur einmal. Bis v3.15.0 kamen drei an, aus
                // 1,83476 wurden so 1,835 und auf der Seite 1,84
                $co2Scenario = ['eur_t' => (float)$scenario, 'from' => $from,
                    'delta_ct_per_kwh' => $deltaCt !== null ? round($deltaCt, 5) : null, 'delta_cost_12m_eur' => round($sum12, 2)];
            }
        }

        $result = [
            'valid'        => true,
            'utility'      => $u['key'],
            'meter_id'     => $meter['id'],
            // v3.15.0 (N1033) — nur der Platz in der Antwort: Die Monate, aus denen die Prognose lernt ($monthly), rechnet
            // sie ohne die Verteilung nach dem Wetter; forMeter() setzt `historical` danach außen auf die gemessenen
            // Monate wie Tabelle und Auswertung (seit v3.14.0). Verschachtelte Prognosen lesen nur `valid` und `forecast`.
            'historical'   => [],
            'forecast'     => $forecast,
            'regression'   => $reg,
            'blend_weight' => round($blendW, 4),
            // v3.9.0 (L4, additiv) — wirksamer Anteil der Heizkurve an den ersten zwölf
            // Prognosemonaten: Bei nicht bestandener Gütesperre oder im Sommer unter den Punkten
            // rechnet der Monat mit dem Saisonprofil; dann stand „Anteil Heizkurve 80 %“ neben
            // „Saisonprofil“ in jedem Monat
            'blend_effective' => $annualValue > 0 ? round($regPart / $annualValue, 4) : 0.0,
            'last_price_ct'=> round($fallbackPrice, 4),
            'hdd_source'   => $hddSource,
            'annual'       => $annual,
            'warnings'     => $warnings,
            'climate_normal' => $this->consumption->climate()->summary(),
            'co2_scenario' => $co2Scenario,
            // v3.6.0 (F1031) — Heizmodell Verbrauch = a × HGT + c × Tage (oder null)
            // v3.7.0 (#37) — `basis`: months | intervals (Ablesungsabstände)
            'heat_model'   => $heat !== null ? ['a' => round($heat['a'], 6), 'c' => round($heat['c'], 6), 'n' => $heat['n'], 'basis' => $heat['basis'] ?? 'months'] : null,
            'hdd_base'     => $hgt ? $hddBase : null,
            // v3.7.0 (wirklichkeit-2) — Gütesperre des Heizmodells (additiv)
            'fit_quality'  => $quality !== null ? ['model_quality' => $quality['model_quality'], 'ratio' => $quality['ratio'], 'reasons' => $quality['reasons']] : null,
            'options'      => [
                'temp_offset'   => $tempOffset,
                'price_factor'  => $priceFactor,
                'forecast_months' => $fcMonths,
            ],
        ];
        // v3.13.0 (Paket waermepumpe, additiv, nur Strom nach dem Wetter) — wie die Wärmepumpe gerechnet wird:
        // `kind` (UtilityWeather), `on` (Heizmodell und Klimanormal), `reason` (sonst warum nicht), `band`
        // v3.13.0 (E2) — `normal_shift`: um wie viele Kelvin das Normal wärmer gerechnet ist (Trend der Temperatur)
        if ($hpw !== null) $result['heat_pump_weather'] = ['kind' => $hpw['kind'], 'on' => $hpOn, 'reason' => $hpw['reason'], 'band' => $hpBand]
            + ($hpOn ? ['normal_shift' => round($hpShift, 3)] : []);
        // v3.13.0 (Paket sonne, additiv, nur PV-Zähler) — das Wettermodell der PV oder warum es fehlt
        if ($pvw !== null) {
            $normal = $this->consumption->climate()->summary();
            $trend = $this->consumption->climate()->hasRadiationTrend();
            $result['pv_model'] = $pvModel !== null
                ? ['blend' => PvWeatherModel::blendWeight($utility, $trend), 'normal_method' => $trend ? 'linear_annual' : 'flat']
                    + PvWeatherModel::summary($pvModel) + ['normal_period' => $normal['period'] ?? null]
                : ['reason' => $pvw['reason']];
        }
        return $result;
    }

    /**
     * v3.15.0 (GitHub #88, E86) — Vertrag mit Preisen je Monat: Jeder Prognosemonat ohne eigenen Preis sagt, woher er kommt
     * (additiv): `price_assumed` {from, same_month} für künftige Monate, `price_carried` {from, running?} für Monate bis
     * heute, die noch nicht abgelesen sind. Feste Preise bleiben ohne Kennzeichen.
     *
     * @param list<array<string,mixed>> $forecast
     * @return list<array<string,mixed>>
     */
    private function withPriceOrigin(string $utility, array $meter, array $forecast): array
    {
        [$scope, $ctx] = $this->consumption->contractScope($utility, $meter);
        $byId = [];
        foreach ($scope as $c) if (ContractService::hasMonthlyPrices($c)) $byId[(string)($c['id'] ?? '')] = $c;
        if ($byId === []) return $forecast;
        foreach ($forecast as &$r) {
            $c = $byId[(string)($r['contract_id'] ?? '')] ?? null;
            if ($c !== null) $r += ContractService::monthlyPriceNote($c, (string)$r['ym'], $this->consumption->today(), $ctx['member'] ?? null);
        }
        unset($r);
        return $forecast;
    }

    /**
     * v3.13.0 (Paket waermepumpe, E2) — rechnet diese Gruppe je Zählwerk (Vertrag mit Preis je Zählwerk, mindestens
     * zwei Zählwerke in der Summe)? Dieselbe Bedingung wie memberQuantities().
     *
     * @param list<array<string,mixed>> $contracts
     */
    /**
     * v3.13.0 — Ein Zählwerk, das über einen Gruppenvertrag rechnet (ConsumptionService::contractScope): Ein Prognosemonat
     * ohne eigenen Vertrag trägt den Gruppenvertrag, der am Monatsersten gilt (ContractService::resolveForDate, auch
     * weiterlaufend), als `contract_id`. So greift „Preis fehlt“ (ConsumptionService::priceMissingIn) wie an den
     * gemessenen Monaten: Prognose des Zählwerks, `/api/summary` (`forecast_12m.price_missing`), KI und Jahresbericht.
     * Die Beträge bleiben (Arbeit zum Preis des Zählwerks im Gruppenvertrag, seit v3.15.0 tagesgenau, s. registerEnergy;
     * Grundpreis und Abschlag trägt die Prognose der Gruppe). Bis dahin `contract_id: null`: Ohne Arbeitspreis für das
     * Zählwerk nannte `forecast_12m` 0,00 € Kosten ohne Kennzeichen.
     *
     * @param list<array<string,mixed>> $forecast
     * @return list<array<string,mixed>>
     */
    private function withGroupContract(string $utility, array $meter, array $forecast): array
    {
        $gid = (string)($meter['meter_group_id'] ?? '');
        if ($gid === '' || !empty($meter['is_group'])) return $forecast;
        [$scope, $ctx] = $this->consumption->contractScope($utility, $meter);
        if ($ctx === null) return $forecast;
        $group = array_values(array_filter($scope, fn($c) => ($c['meter_group_id'] ?? null) === $gid));
        foreach ($forecast as &$r) {
            if (($r['contract_id'] ?? null) !== null || !preg_match('/^\d{4}-\d{2}$/', (string)($r['ym'] ?? ''))) continue;
            $gc = $this->contracts->resolveForDate($group, $r['ym'] . '-01')['contract'] ?? null;
            if (is_array($gc) && is_string($gc['id'] ?? null)) $r['contract_id'] = $gc['id'];
        }
        unset($r);
        return $forecast;
    }

    private function perRegisterGroup(string $utility, array $group, array $contracts): bool
    {
        if (!array_filter($contracts, fn($c) => !empty($c['working_prices_by_meter']))) return false;
        return count($this->consumption->groupSumMembers($utility, (string)$group['id'])) >= 2;
    }

    /**
     * v3.13.0 (Paket waermepumpe, E2) — Zählwerk einer HT/NT-Gruppe, die nach dem Wetter rechnet: sein Anteil am Rest
     * der Gruppe je Monat (Anteil des Kalendermonats × Rest der Gruppe auf 0,1 kWh), dazu rechnet forMeter() seinen
     * eigenen Abzug. Leer, wenn der Zähler zu keiner solchen Gruppe gehört (dann rechnet er für sich). Bis E2 fittete
     * nach dem Merge von Paket vertrag jedes Zählwerk sein eigenes Modell, und die Gruppe nahm die Summe: am
     * Prüfhaushalt A/V1 nachgerechnet 21,1 % statt 9,3 % mit dem Modell der Gruppe.
     *
     * @return array<string,float> ym → Rest dieses Zählwerks
     */
    private function groupWeatherShare(string $utility, array $meter, array $opts): array
    {
        $gid = (string)($meter['meter_group_id'] ?? '');
        $group = $gid !== '' ? $this->consumption->groupTarget($utility, $gid) : null;
        if ($group === null) return [];
        $gContracts = array_values(array_filter($this->contracts->list($utility, $gid), fn($c) => empty($c['is_shadow'])));
        if (!$this->perRegisterGroup($utility, $group, $gContracts)) return [];
        if (!($this->consumption->heatPumpWeather($utility, $group, $this->consumption->forMeter($utility, $group), 'forecast')['on'] ?? false)) return [];
        $shares = $this->consumption->registerShares($utility, $group)['shares'][(string)$meter['id']] ?? null;
        if ($shares === null) return [];
        $rest = new \ArrayObject();
        $this->forMeter($utility, $group, ['hp_rest_sink' => $rest] + $opts);
        $out = [];
        foreach ($rest->getArrayCopy() as $ym => $r) $out[(string)$ym] = (float)($shares[(int)substr((string)$ym, 5, 2)] ?? 0.0) * (float)$r;
        return $out;
    }

    /**
     * v3.14.0 (Paket D3) — Mitglieder einer Gruppe (in ihrer Summe, in Betrieb) ohne eigene Prognose: weniger als
     * MIN_MONTHS Monatszeilen, dieselbe Schranke wie am Anfang von forMeter(). Ein Mitglied außer Betrieb zählt nicht.
     *
     * @return list<array{meter_id:string,name:string,months:int}>
     */
    private function membersWithoutForecast(string $utility, array $group): array
    {
        $out = [];
        foreach ($this->consumption->groupSumMembers($utility, (string)($group['id'] ?? '')) as $m) {
            if (!MeterService::inService($m)) continue;
            $n = count($this->consumption->forMeter($utility, $m));
            if ($n < self::MIN_MONTHS) $out[] = ['meter_id' => (string)$m['id'], 'name' => (string)($m['name'] ?? $m['id']), 'months' => $n];
        }
        return $out;
    }

    /**
     * v3.13.0 — Der letzte Monat, den jedes Mitglied einer Gruppe mit einer Monatszeile gemessen hat, wenn das nicht bei
     * allen derselbe ist; sonst null. Danach fehlt in der Monatszeile der Gruppe ein Mitglied.
     */
    private function groupLastCommonMonth(string $utility, array $group): ?string
    {
        $last = [];
        foreach ($this->consumption->groupSumMembers($utility, (string)($group['id'] ?? '')) as $m) {
            $rows = $this->consumption->forMeter($utility, $m);
            if ($rows !== []) $last[] = (string)end($rows)['ym'];
        }
        return count($last) >= 2 && min($last) !== max($last) ? (string)min($last) : null;
    }

    /**
     * v3.13.0 (Paket vertrag, #40) — Eine Gruppe, deren Vertrag Arbeitspreise je Zählwerk führt (HT/NT,
     * `working_prices_by_meter`), prognostiziert je Monat die Summe der Prognosen ihrer Mitglieder (ohne
     * Subzähler eines Mitglieds). Aus der Summe der Monate gerechnet wich die Gruppe ab, weil Arten ohne
     * Wetterbezug ab drei Werten je Kalendermonat den Median nehmen (Median der Summe ist nicht die Summe der
     * Mediane): im Beispielhaushalt „Eigenheim klassisch“ HT + NT 3.204,9 kWh, die Gruppe 3.204,6 kWh. Fehlt
     * einem Mitglied die Prognose oder der Monat, rechnet die Gruppe diesen Monat wie bisher selbst.
     *
     * Dazu je Monat die ungerundete Menge, die der Vertrag je Zählwerk rechnet (`billed`: Messung, mit
     * Rest-Abrechnung der Rest HT − HT, NT − NT), für die Arbeit zum Preis des Zählwerks (memberEnergyCost).
     *
     * v3.13.0 — Jedes Mitglied prognostiziert bis zum letzten Monat der Gruppe (`$startYm` + `$months`), auch wenn es
     * früher zuletzt abgelesen ist: Seine Prognose beginnt nach seinem eigenen letzten Stand und reichte sonst Monate vor
     * dem Ende der Gruppe aus. Dort rechnete die Gruppe dann selbst, aus Monatszeilen ohne dieses Mitglied (HT ohne NT).
     *
     * @param list<array<string,mixed>> $contracts Verträge der Gruppe (ohne Schattenverträge)
     * @return array{qty: array<string,float>, billed: array<string,array<string,float>>} ym → Menge bzw. ym → Zählwerk → Menge
     */
    private function memberQuantities(string $utility, array $group, array $contracts, array $opts, string $vf, ?string $startYm = null, int $months = 12): array
    {
        $none = ['qty' => [], 'billed' => []];
        if (!array_filter($contracts, fn($c) => !empty($c['working_prices_by_meter']))) return $none;
        $members = $this->consumption->groupSumMembers($utility, (string)$group['id']);
        if (count($members) < 2) return $none;
        $sum = null; $billed = null;
        foreach ($members as $m) {
            // eine eigene Heizgrenze der Gruppe gilt für ihre Summe (wie ConsumptionService::forMeter)
            if (is_numeric($group['hdd_base_temp'] ?? null)) $m['hdd_base_temp'] = (float)$group['hdd_base_temp'];
            $sink = new \ArrayObject();
            $f = $this->forMeter($utility, $m, ['qty_sink' => $sink] + $this->memberOpts($utility, $m, $opts, $startYm, $months));
            if (empty($f['valid'])) return $none;
            $mid = (string)$m['id'];
            $rows = array_map('floatval', array_column((array)$f['forecast'], $vf, 'ym'));
            $own = array_map(fn($v) => [$mid => (float)$v], $sink->getArrayCopy());
            if ($sum === null) { $sum = $rows; $billed = $own; continue; }
            $sum = array_intersect_key($sum, $rows);
            foreach ($sum as $ym => $v) $sum[$ym] = $v + $rows[$ym];
            $billed = array_intersect_key($billed, $own);
            foreach ($billed as $ym => $v) $billed[$ym] = $v + $own[$ym];
        }
        return ['qty' => $sum ?? [], 'billed' => array_intersect_key($billed ?? [], $sum ?? [])];
    }

    /** v3.13.0 — Optionen für die Prognose eines Mitglieds: so viele Monate mehr, wie sein letzter Stand vor dem der Gruppe liegt. */
    private function memberOpts(string $utility, array $m, array $opts, ?string $startYm, int $months): array
    {
        $ownRows = $this->consumption->forMeter($utility, $m);
        if ($startYm !== null && $ownRows !== []) {
            $mStart = (new \DateTimeImmutable((string)end($ownRows)['ym'] . '-01'))->modify('first day of next month');
            $gap = ((int)substr($startYm, 0, 4) - (int)$mStart->format('Y')) * 12 + (int)substr($startYm, 5, 2) - (int)$mStart->format('n');
            if ($gap > 0) $opts['forecast_months'] = $months + $gap;
        }
        return $opts;
    }

    /**
     * v3.15.1 (#145) — Eine Gruppe ohne gemeinsamen Vertrag, deren Zähler eigene Verträge haben: je Monat der feste Betrag (Summe
     * ihrer Grundpreise samt Boni) und der Preis je Einheit (ihre Preise, gewichtet mit der Menge, die jeder Vertrag rechnet), aus
     * den Prognosen der Zähler. So ist die Gruppe die Summe ihrer Zähler. Bis dahin rechnete sie die Gesamtmenge zum letzten
     * bekannten Preis, ohne jeden Grundpreis. Dazu Subzähler in der Gruppe mit eigenem Vertrag (ihr Geld, der Elternzähler rechnet
     * den Rest). Ein Zähler ohne Prognose zählt zur Tagesrate (dailyRateRows), einer außer Betrieb nicht. Abschläge und
     * `contract_id` bleiben leer: Die Gruppe hat keinen Vertrag. Leer, wenn auch kein Zähler einen hat.
     *
     * @return array<string,array{0:float,1:float}> ym → [fester Betrag, Preis je Einheit] in Euro
     */
    private function memberMoney(string $utility, array $group, array $opts, string $vf, string $startYm, int $months): array
    {
        $members = [];
        foreach ($this->consumption->groupSumMembers($utility, (string)$group['id']) as $m) {
            $members[(string)$m['id']] = $m;
            foreach ($this->consumption->deductingSubmeters($utility, $m) as $s) if (in_array($s['meter']['id'], (array)($group['members'] ?? []), true)) $members[(string)$s['meter']['id']] = $s['meter'];
        }
        $members = array_filter($members, MeterService::inService(...));
        if (array_filter($members, fn($m) => $this->rawContractsOf($utility, (string)$m['id']) !== []) === []) return [];
        $sum = [];
        foreach ($members as $m) {
            $f = $this->forMeter($utility, $m, $this->memberOpts($utility, $m, $opts, $startYm, $months));
            foreach (!empty($f['valid']) ? (array)$f['forecast'] : $this->dailyRateRows($utility, $m, $startYm, $months) as $r) {
                $q = max(0.0, (float)($r['billed_kwh'] ?? $r[$vf] ?? 0.0));
                $x = $sum[(string)$r['ym']] ?? ['n' => 0, 'fixed' => 0.0, 'qty' => 0.0, 'energy' => 0.0, 'unit' => 0.0];
                $sum[(string)$r['ym']] = ['n' => $x['n'] + 1, 'fixed' => $x['fixed'] + (float)$r['fixed_eur'], 'qty' => $x['qty'] + $q,
                    'energy' => $x['energy'] + $q * (float)$r['unit_eur'], 'unit' => $x['unit'] + (float)$r['unit_eur']];
            }
        }
        $out = [];
        // nur Monate, die jeder Zähler rechnet; ohne Menge das einfache Mittel der Preise
        foreach ($sum as $ym => $x) if ($x['n'] === count($members)) $out[$ym] = [$x['fixed'], $x['qty'] > 0 ? $x['energy'] / $x['qty'] : $x['unit'] / $x['n']];
        return $out;
    }

    /**
     * v3.13.0 (Paket vertrag, Konzept §4.5 B) — Arbeit eines Prognosemonats einer HT/NT-Gruppe: je Zählwerk seine
     * Menge zu seinem Arbeitspreis aus `working_prices_by_meter` (tagesgenau wie jeder Monat), auf den Cent je
     * Zählwerk wie dessen eigene Monatszeile. Bis dahin rechnete die Gruppe die Gesamtmenge mit einem Mischpreis,
     * gewichtet mit den letzten zwölf Monaten; verschob sich das Verhältnis HT : NT (Speicher, PV, Wallbox), lag sie
     * im Prüfhaushalt bis 54 € im Jahr neben „Zählwerke + Grundpreis“.
     *
     * @param list<array<string,mixed>> $rawContracts Verträge der Gruppe ohne Mischpreis (vor contractView)
     * @param array<string,float> $billed Zählwerk → Menge des Monats
     */
    private function memberEnergyCost(string $utility, array $rawContracts, array $billed, int $year, int $month, float $fallbackPrice, float $priceFactor): float
    {
        $sum = 0.0;
        foreach ($billed as $mid => $q) {
            $sum += round($this->registerEnergy($utility, $rawContracts, (string)$mid, $q, $year, $month, $fallbackPrice, $priceFactor), 2);
        }
        return $sum;
    }

    /**
     * v3.15.0 (L-C1b) — Die Arbeit eines Zählwerks in einem Prognosemonat nach den Verträgen der Gruppe: seine Menge zu seinem
     * Arbeitspreis aus `working_prices_by_meter` (sonst dem des Vertrags), tagesgenau, ungerundet. Eine Rechnung für die
     * Gruppe (memberEnergyCost, je Zählwerk auf den Cent) und für die Prognose des Zählwerks selbst (forMeter); feste Kosten
     * fallen heraus (Menge minus null).
     *
     * @param list<array<string,mixed>> $rawContracts Verträge der Gruppe ohne Mischpreis (rawContractsOf)
     */
    private function registerEnergy(string $utility, array $rawContracts, string $mid, float $q, int $year, int $month, float $fallbackPrice, float $priceFactor): float
    {
        $own = array_map(fn($c) => ['working_prices' => ContractService::workingPricesFor($c, (string)$mid)] + $c, $rawContracts);
        $full = $this->projectMonthFinances($utility, $own, $year, $month, $q, $fallbackPrice, $priceFactor)['cost'];
        $zero = $this->projectMonthFinances($utility, $own, $year, $month, 0.0, $fallbackPrice, $priceFactor)['cost'];
        return $full - $zero;
    }

    /**
     * Die Verträge, nach denen die Prognose eines Zählers bzw. einer Gruppe rechnet, vor dem Mischpreis (contractView).
     * v2.2.0 — ohne Schattenverträge: Sie sind reine Was-wäre-wenn-Hypothesen und gehören ausschließlich in den
     * Tarifvergleich (gleiche Filterung wie ConsumptionService::applyContracts/contractStatus). Ohne diesen Filter übernahm
     * ein Schattenvertrag die Preis-/Abschlagsprojektion, sobald der letzte echte Vertrag vor dem Prognosehorizont endete.
     * v3.12.0 (Nachprüfung B4) — bis wann jeder rechnet: Ein Bonus zählt an seinem Tag wie im Saldo (ContractService::bonusDay).
     * v3.15.0 (#88, E86) — Preise je Monat: künftige Monate nach demselben Kalendermonat, auch je Zählwerk (registerEnergy).
     * v3.15.0 (L-C1b) — eine Stelle für die Gruppe und die Prognose ihrer Zählwerke (groupRegisterContracts).
     *
     * @return list<array<string,mixed>>
     */
    private function rawContractsOf(string $utility, string $id): array
    {
        $raw = $this->contracts->withRunsUntil(array_values(array_filter(
            $this->contracts->list($utility, $id),
            fn($c) => empty($c['is_shadow'])
        )));
        return array_map(fn($c) => ContractService::withAssumedMonthlyPrices($c, $this->consumption->today()), $raw);
    }

    /**
     * v3.15.0 (L-C1b, L-B4c F6) — Ein Zählwerk, das über einen Gruppenvertrag rechnet (ConsumptionService::contractScope): seine
     * eigenen Verträge und die der Gruppe, wie deren Prognose sie für die Arbeit je Zählwerk nimmt (rawContractsOf). An jedem
     * Tag gilt einer davon (ContractService::segmentsBetween, der spätere Beginn löst ab); ein eigener Vertrag liegt nie im
     * Zeitraum eines Gruppenvertrags (ContractService::assertNoGroupOverlap), meist davor. Sonst null: Der Zähler rechnet mit
     * seinen eigenen Verträgen.
     *
     * @param list<array<string,mixed>> $own eigene Verträge des Zählers (rawContractsOf)
     * @return list<array<string,mixed>>|null
     */
    private function groupRegisterContracts(string $utility, array $meter, array $own): ?array
    {
        $gid = (string)($meter['meter_group_id'] ?? '');
        if ($gid === '' || !empty($meter['is_group'])) return null;
        if ($this->consumption->contractScope($utility, $meter)[1] === null) return null;
        return array_merge($own, $this->rawContractsOf($utility, $gid));
    }

    /**
     * v3.9.0 (F1032, GitHub #40) — Was Subzähler mit eigenem Vertrag in den
     * Prognosemonaten verbrauchen, je Monat nur an den Tagen mit eigenem
     * Vertrag: Diese Menge rechnet der Vertrag dieses Zählers nicht. Je
     * Subzähler seine eigene Prognose mit denselben Optionen; fehlt sie (zu
     * wenig Monate) oder ein Monat, seine mittlere Tagesrate der letzten zwölf
     * Monate.
     *
     * @return array<string,array{kwh:float,by:array<string,float>,names:array<string,string>}> ym → Abzug
     */
    private function deductionForecast(string $utility, array $meter, array $opts, string $vf, \DateTime $start, int $months): array
    {
        $subs = $this->consumption->deductingSubmeters($utility, $meter);
        if ($subs === [] || $months <= 0) return [];
        $out = [];
        foreach ($subs as $s) {
            $sub = $s['meter'];
            $id = (string)$sub['id'];
            $fc = $this->forMeter($utility, $sub, $opts);
            $byYm = [];
            if (!empty($fc['valid'])) foreach ((array)$fc['forecast'] as $f) $byYm[(string)$f['ym']] = (float)($f[$vf] ?? 0.0);
            $rate = SubmeterRest::dailyRate($this->consumption->forMeter($utility, $sub), $vf);   // v3.14.0 (Paket D3) — eine Rechnung mit atDailyRate
            $t = clone $start;
            for ($i = 0; $i < $months; $i++) {
                $ym = $t->format('Y-m');
                $from = $t->format('Y-m-01');
                $next = (clone $t)->modify('first day of next month')->format('Y-m-d');
                $dim = (int)$t->format('t');
                $withContract = 0;
                foreach ($this->contracts->segmentsWithin($s['contracts'], $s['cuts'], $from, $next) as $seg) {
                    if ($seg['contract'] !== null) $withContract += (int)$seg['days'];
                }
                if ($withContract > 0) {
                    $value = ($byYm[$ym] ?? $rate * $dim) * $withContract / $dim;
                    $out[$ym] ??= ['kwh' => 0.0, 'by' => [], 'names' => []];
                    $out[$ym]['kwh'] += $value;
                    $out[$ym]['by'][$id] = ($out[$ym]['by'][$id] ?? 0.0) + $value;
                    $out[$ym]['names'][$id] = (string)($sub['name'] ?? $id);
                }
                $t->modify('first day of next month');
            }
        }
        return $out;
    }

    /**
     * v3.14.0 (Paket D3, E21, W2-28) — Subzähler mit eigenem Vertrag ohne eigene Prognose: Monate in der Form der Prognose
     * zur selben Tagesrate, mit der ihn der Zähler davor abzieht (SubmeterRest::dailyRate, deductionForecast), ab dessen
     * erstem Prognosemonat `$startYm`. Menge = Rate × Monatstage; das Geld rechnet derselbe Weg wie jeder Prognosemonat
     * (projectMonthFinances mit seinen Verträgen, `fixed_eur`, `unit_eur`). `method: daily_rate`, `estimated: true`.
     * Nur für Summen erwarteter Kosten über mehrere Zähler (Jahresbericht); die Prognose des Zählers selbst bleibt
     * `valid: false` (W2-28: Die Tagesrate kennt keine Jahreszeiten). Ohne Ersatzpreis: Tage ohne Vertrag rechnet der
     * Zähler davor (ReportModelService::ownContractCost nimmt nur die Vertragstage).
     *
     * @return list<array<string,mixed>>
     */
    public function atDailyRate(string $utility, array $sub, string $startYm, int $months = 12): array
    {
        // wie forMeter(): die Monatszeilen tagesanteilig, dieselbe Rate wie der Abzug in der Prognose des Zählers davor
        return $this->consumption->distributionSuspended() ? $this->dailyRateRows($utility, $sub, $startYm, $months)
            : $this->consumption->withoutDistribution(fn() => $this->dailyRateRows($utility, $sub, $startYm, $months));
    }

    /**
     * Der letzte bekannte Arbeitspreis der Monatszeilen (ct je Einheit): der letzte Monat mit Arbeitspreis des Vertrags bzw.
     * Preis je Ablesung, sonst Kosten je Einheit des letzten Monats mit Menge; null ohne jeden Preis. Gilt in der Prognose an
     * Tagen ohne Preis (v3.15.0, E17: eine Regel für den Zähler und für den Subzähler zur Tagesrate).
     *
     * @param list<array<string,mixed>> $monthly
     */
    private static function lastKnownPrice(array $monthly, string $valueField): ?float
    {
        $fallbackPrice = null;
        for ($i = count($monthly) - 1; $i >= 0; $i--) {
            if (!empty($monthly[$i]['working_price_ct'])) {
                $fallbackPrice = (float)$monthly[$i]['working_price_ct'];
                break;
            }
            if (!empty($monthly[$i]['price_cents'])) {
                $fallbackPrice = (float)$monthly[$i]['price_cents'];
                break;
            }
        }
        if ($fallbackPrice === null) {
            foreach ($monthly as $m) {
                $costPerUnit = ($m[$valueField] ?? 0) > 0
                    ? ($m['kwh_cost'] ?? $m['cost'] ?? 0) / $m[$valueField] * 100
                    : null;
                if ($costPerUnit !== null) $fallbackPrice = $costPerUnit;
            }
        }
        return $fallbackPrice;
    }

    /** @return list<array<string,mixed>> s. atDailyRate() */
    private function dailyRateRows(string $utility, array $sub, string $startYm, int $months): array
    {
        $vf = Utilities::get($utility)['consumption_unit'] === 'kWh' ? 'kwh' : 'm3';
        $rate = SubmeterRest::dailyRate($this->consumption->forMeter($utility, $sub), $vf);
        // dieselben Verträge wie forMeter(): ohne Schattenverträge, mit bis wann (Bonus an seinem Tag)
        $own = array_values(array_filter($this->contracts->list($utility, (string)($sub['id'] ?? '')), fn($c) => empty($c['is_shadow'])));
        $contracts = array_values(array_map(fn($c) => $this->consumption->contractView($utility, $sub, $c), $this->contracts->withRunsUntil($own)));
        // v3.15.0 (B-03, E17) — Tage ohne Arbeitspreis im Vertrag zum letzten bekannten Preis, wie die Prognose des Zählers
        // (bis 3.14: 0 €, also zu günstig); nur hier in der Prognose, E22 aus 3.14 gilt außerhalb weiter
        $last = self::lastKnownPrice($this->consumption->forMeter($utility, $sub), $vf) ?? 0.0;
        $rows = [];
        $t = new \DateTime($startYm . '-01');
        for ($i = 0; $i < $months; $i++, $t->modify('first day of next month')) {
            $yr = (int)$t->format('Y');
            $mn = (int)$t->format('n');
            $volume = $rate * (int)$t->format('t');
            $fin = $this->projectMonthFinances($utility, $contracts, $yr, $mn, $volume, $last, 1.0);
            $fixed = $this->projectMonthFinances($utility, $contracts, $yr, $mn, 0.0, $last, 1.0)['cost'];
            $unit = $this->projectMonthFinances($utility, $contracts, $yr, $mn, 1.0, $last, 1.0)['cost'] - $fixed;
            $rows[] = [
                'ym' => $t->format('Y-m'), 'year' => $yr, 'month' => $mn, $vf => round($volume, 1),
                'cost_estimated' => round($fin['cost'], 2),
                'advance_estimated' => $fin['advance'] !== null ? round($fin['advance'], 2) : null,
                'working_price_ct' => $fin['working_price_ct'] !== null ? round($fin['working_price_ct'], 4) : null,
                'contract_id' => $fin['contract_id'], 'contract_assumed' => $fin['assumed'], 'method' => 'daily_rate',
                'fixed_eur' => round($fixed, 4), 'unit_eur' => round($unit, 6), 'estimated' => true,
            ];
        }
        return $rows;
    }

    /**
     * v3.9.0 (auswertung, Zusatzbefund) — Verbrauch der letzten 365 Tage aus den Monatswerten.
     * Verteilte zählen mit: Zwischen zwei Ablesungen stimmt ihre Summe. Der älteste Monat geht
     * anteilig nach Tagen ein. Null, wenn die Monate nach der Zäsur keine 365 Tage tragen.
     *
     * @param list<array<string,mixed>> $monthly
     * @return array{value: float, per_day: float, from: string, to: string}|null
     */
    public static function lastYearLevel(array $monthly, string $valueField, int $span = 365): ?array
    {
        $need = $span; $sum = 0.0; $from = null; $to = null;
        for ($i = count($monthly) - 1; $i >= 0 && $need > 0; $i--) {
            $m = $monthly[$i];
            if (!empty($m['pre_baseline'])) return null;
            $days = (int)($m['days'] ?? 0);
            if ($days <= 0) continue;
            $take = min($days, $need);
            $sum += (float)($m[$valueField] ?? 0) * $take / $days;
            $need -= $take;
            $to ??= (string)$m['ym'];
            $from = (string)$m['ym'];
        }
        if ($need > 0 || $sum <= 0) return null;
        return ['value' => $sum, 'per_day' => $sum / $span, 'from' => (string)$from, 'to' => (string)$to];
    }

    /**
     * Project the full monthly finances for one forecast month.
     *
     * Resolves the contract active in (year, month) and looks up the price /
     * base / advance valid for that month. Returns:
     *   cost             — Arbeitspreis × Menge + Grundpreis − bekannte Boni
     *   advance          — der gültige Abschlag, oder null wenn keiner pflegt
     *   working_price_ct — der angesetzte Arbeitspreis (Headline-Tarif)
     *   contract_id      — id des aktiven Vertrags, oder null
     *   assumed          — v2.8.0: kein Vertrag für den Monat, der letzte
     *                      läuft als Annahme weiter
     *
     * @param array<int,array<string,mixed>> $contracts
     * @return array{cost:float,advance:?float,working_price_ct:?float,contract_id:?string,assumed:bool}
     */
    private function projectMonthFinances(
        string $utility,
        array $contracts,
        int $year,
        int $month,
        float $volume,
        float $fallbackPriceCt,
        float $priceFactor,
        float $sewageShare = 1.0
    ): array {
        if ($utility !== 'wasser') {
            return $this->projectStandardMonth($contracts, $year, $month, $volume, $fallbackPriceCt, $priceFactor);
        }
        return $this->projectWaterMonth($contracts, $year, $month, $volume, $fallbackPriceCt, $priceFactor, $sewageShare);
    }

    /**
     * v3.12.0 — Finanzen eines Prognosemonats für Wasser, tagesgenau wie die vergangenen Monate
     * (ConsumptionService::applyWaterContracts) und wie Strom ({@see projectStandardMonth()}): Der Monat wird an
     * Vertrags- und Preisstichtagen der drei Sparten geteilt, die Menge verteilt sich gleichmäßig auf die Tage, die
     * Grundpreise und das Niederschlagswasser gelten tagesanteilig, der Abschlag anteilig nach Vertragstagen.
     * Bis dahin galten Vertrag und Preise des Monatsersten für den ganzen Monat: Ein Preis ab dem 15. wirkte in der
     * Prognose, in der Prognose-Werkstatt und für die KI erst im Folgemonat, ein Vertragswechsel am 15. gar nicht.
     *
     * Schmutzwasser = Menge × Anteil desselben Kalendermonats in der Historie (v3.1.0, sewageShareByMonth).
     * Ohne Folgevertrag läuft der letzte weiter, wenn er sich verlängert (v2.8.0/v2.9.0, ContractService::segmentsBetween).
     *
     * @param array<int,array<string,mixed>> $contracts
     * @return array{cost:float,advance:?float,working_price_ct:?float,contract_id:?string,assumed:bool}
     */
    private function projectWaterMonth(array $contracts, int $year, int $month, float $volume, float $fallbackPriceCt,
        float $priceFactor, float $sewageShare): array
    {
        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $nextMonth  = date('Y-m-d', (int)strtotime($monthStart . ' +1 month'));
        $dim        = (int)date('t', (int)strtotime($monthStart));

        $cost = 0.0; $advance = null; $twCost = 0.0; $twVol = 0.0; $twPriced = false;
        $byContract = [];   // id → [days, assumed, contract, first, from, to]
        foreach ($this->contracts->segmentsBetween($contracts, $monthStart, $nextMonth) as $seg) {
            $vol = $volume * $seg['days'] / $dim;
            $w   = $seg['days'] / $dim;
            $c = $seg['contract'];
            if ($c === null) {
                // Tage ohne Vertrag: letzter bekannter Einheitspreis (wie bisher für den ganzen Monat)
                $cost += $vol * $fallbackPriceCt / 100.0;
                continue;
            }
            $date = ContractService::priceDate($seg);
            $tw = (array)($c['trinkwasser'] ?? []); $sw = (array)($c['schmutzwasser'] ?? []); $nw = (array)($c['niederschlagswasser'] ?? []);
            $twWp = $this->contracts->valueOnDate($tw['working_prices'] ?? [], 'ct_per_m3', $date);
            $twBp = $this->contracts->valueOnDate($tw['base_prices'] ?? [], 'eur_per_month', $date);
            $swWp = $this->contracts->valueOnDate($sw['working_prices'] ?? [], 'ct_per_m3', $date);
            $swBp = $this->contracts->valueOnDate($sw['base_prices'] ?? [], 'eur_per_month', $date);   // v3.9.0 (F1034)
            $nwRate = $this->contracts->valueOnDate($nw['rates'] ?? [], 'eur_per_m2_year', $date);
            $nwArea = $this->contracts->valueOnDate($nw['rates'] ?? [], 'versiegelte_flaeche_m2', $date);
            $twPrice = $twWp !== null ? $twWp * $priceFactor : $fallbackPriceCt;
            if ($twWp !== null) $twPriced = true;
            $cost += $vol * $twPrice / 100.0;
            if ($twWp !== null) { $twCost += $seg['days'] * $twPrice; $twVol += $seg['days']; }   // Preis nach Tagen (Menge je Tag gleich)
            if ($twBp !== null) $cost += $twBp * $w;
            if ($swWp !== null) $cost += $vol * $sewageShare * $swWp * $priceFactor / 100.0;
            if ($swBp !== null) $cost += $swBp * $w;
            if ($nwRate !== null && $nwArea !== null) $cost += $nwRate * $nwArea / 12.0 * $w;
            $id = (string)($c['id'] ?? '');
            $byContract[$id] ??= ['days' => 0, 'assumed' => false, 'contract' => $c, 'first' => $date, 'from' => $seg['from']];
            $byContract[$id]['days'] += $seg['days'];
            $byContract[$id]['to'] = $seg['to'];
            $byContract[$id]['assumed'] = $byContract[$id]['assumed'] || $seg['assumed'];
        }
        if ($byContract === []) {
            // Kein Vertrag — letzter bekannter Einheitspreis
            return ['cost' => $cost, 'advance' => null, 'working_price_ct' => $fallbackPriceCt,
                    'contract_id' => null, 'assumed' => false];
        }
        foreach ($byContract as $b) {
            $c = $b['contract'];
            // v3.12.0 (Nachprüfung B4) — ein Bonus an seinem Tag, auch im fortgeschriebenen Teil (wie der Saldo)
            $cost -= $this->contracts->bonusForMonth($c, $year, $month);
            // v2.8.0 (CALC-12) — der effektive Abschlagsplan; v3.9.0 (F1034) — mit Rhythmus die Raten, die in den
            // Vertragstagen des Monats fällig sind
            $share = min(1.0, $b['days'] / $dim);   // Wasser: Abschlag je Vertrag nach Tagen
            $ap = ContractService::advanceIn($this->contracts->effectiveAdvanceSchedule($c), $b['first'], $b['from'], $b['to'], $share, $dim);
            if ($ap !== null) $advance = ($advance ?? 0.0) + $ap;
        }
        uasort($byContract, fn($x, $z) => [$z['days'], (string)($z['contract']['start'] ?? '')] <=> [$x['days'], (string)($x['contract']['start'] ?? '')]);
        $main = $byContract[array_key_first($byContract)];
        return [
            'cost'             => $cost,
            'advance'          => $advance,
            // Trinkwasserpreis des Monats nach Tagen (die Überschrift der Zeile); ohne Preis am Vertrag null wie bisher
            'working_price_ct' => $twPriced && $twVol > 0 ? $twCost / $twVol : null,
            'contract_id'      => (string)array_key_first($byContract),
            'assumed'          => $main['assumed'],
        ];
    }

    /**
     * v2.9.0 (Review CALC-10) — Finanzen eines Prognosemonats für Gas, Strom,
     * Fernwärme und Einspeisung, tagesgenau wie die Rechnung: Der Monat wird an
     * Vertrags- und Preisstichtagen geteilt, die Menge verteilt sich
     * gleichmäßig auf die Tage, Grundpreis tagesanteilig, Abschlag als
     * Monatsbetrag anteilig nach Vertragstagen. Ein beendeter Vertrag ohne
     * Nachfolger läuft als Annahme weiter, wenn er sich verlängert.
     *
     * v3.15.0 (L-C1b) — `$carriesFixed`: nur Verträge, für die es wahr ist, tragen Grundpreis, Boni und Abschlag (das Zählwerk
     * einer Gruppe: seine eigenen Verträge ja, der Gruppenvertrag nicht, wie ConsumptionService::carriesFixed); ohne alle.
     *
     * @param array<int,array<string,mixed>> $contracts
     * @param (\Closure(array<string,mixed>):bool)|null $carriesFixed
     * @return array{cost:float,advance:?float,working_price_ct:?float,contract_id:?string,assumed:bool}
     */
    private function projectStandardMonth(array $contracts, int $year, int $month, float $volume, float $fallbackPriceCt, float $priceFactor,
        ?\Closure $carriesFixed = null): array
    {
        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $nextMonth  = date('Y-m-d', strtotime($monthStart . ' +1 month'));
        $dim        = (int)date('t', strtotime($monthStart));

        $cost = 0.0; $advance = null; $energyCost = 0.0; $energyVol = 0.0;
        $byContract = [];   // id → [days, assumed, contract, first]
        foreach ($this->contracts->segmentsBetween($contracts, $monthStart, $nextMonth) as $seg) {
            $vol = $volume * $seg['days'] / $dim;
            $c = $seg['contract'];
            if ($c === null) {
                $cost += $vol * $fallbackPriceCt / 100.0;
                continue;
            }
            $date = ContractService::priceDate($seg);
            $wp = $this->contracts->valueOnDate($c['working_prices'] ?? [], 'ct_per_kwh', $date);
            $bp = $this->contracts->fixedPerMonthOn($c, $date);
            if ($carriesFixed !== null && !$carriesFixed($c)) $bp = null;   // v3.15.0 (L-C1b)
            $price = $wp !== null ? $wp * $priceFactor : $fallbackPriceCt;
            $cost += $vol * $price / 100.0 + ($bp !== null ? $bp * $seg['days'] / $dim : 0.0);
            $energyCost += $vol * $price; $energyVol += $vol;
            $byContract[$c['id']] ??= ['days' => 0, 'assumed' => false, 'contract' => $c, 'first' => $date, 'from' => $seg['from']];
            $byContract[$c['id']]['days'] += $seg['days'];
            $byContract[$c['id']]['to'] = $seg['to'];   // v3.9.0 (F1034) — Vertragstage im Monat, für die Raten
            $byContract[$c['id']]['assumed'] = $byContract[$c['id']]['assumed'] || $seg['assumed'];
        }
        if ($byContract === []) {
            // Kein Vertrag — letzter bekannter Einheitspreis
            return ['cost' => $cost, 'advance' => null, 'working_price_ct' => $fallbackPriceCt,
                    'contract_id' => null, 'assumed' => false];
        }
        foreach ($byContract as $b) {
            $c = $b['contract'];
            if ($carriesFixed !== null && !$carriesFixed($c)) continue;   // v3.15.0 (L-C1b) — kein Bonus, kein Abschlag
            // v3.12.0 (Nachprüfung B4) — ein Bonus an seinem Tag, solange der Vertrag rechnet, auch im fortgeschriebenen
            // Teil wie im Saldo (bis dahin nur in der eigentlichen Laufzeit); der effektive
            // Abschlagsplan berücksichtigt „mit Auswirkung" (v2.8.0)
            $cost -= $this->contracts->bonusForMonth($c, $year, $month);
            // v3.9.0 (F1034) — mit Rhythmus die Raten, die in den Vertragstagen des Monats fällig sind
            $ap = ContractService::advanceIn($this->contracts->effectiveAdvanceSchedule($c), $b['first'], $b['from'], $b['to'], min(1.0, $b['days'] / $dim), $dim);
            if ($ap !== null) $advance = ($advance ?? 0.0) + $ap;
        }
        uasort($byContract, fn($x, $z) => [$z['days'], (string)($z['contract']['start'] ?? '')] <=> [$x['days'], (string)($x['contract']['start'] ?? '')]);
        $main = $byContract[array_key_first($byContract)];
        return [
            'cost'             => $cost,
            'advance'          => $advance,
            'working_price_ct' => $energyVol > 0 ? $energyCost / $energyVol : $fallbackPriceCt,
            'contract_id'      => (string)array_key_first($byContract),
            'assumed'          => $main['assumed'],
        ];
    }

    /**
     * v3.9.0 (#38, Rückblick) — Liegt `$x` dort, wo die Regression flach ist? Das Knickmodell
     * gibt unter dem Knick das feste Niveau b, die Sigmoide unter θ₀ die Grundlast D
     * (RegressionService::predict). Gefittet wird b an den Monaten zwischen dem kleinsten Punkt
     * und dem Knick, den Übergangsmonaten; ein Mischmonat darunter bekam so 80 % dieses Niveaus,
     * ob Juni oder September. In der Form 15 °C/0,5 der erfundenen Haushalte lagen Juni, August
     * und September im Mittel 40, 32 und 103 % zu hoch, mit der Geraden 9 % darüber, 8 % darunter,
     * 18 % darüber. Dort gilt wie unter den Punkten der Kurve der gemessene Saisonwert.
     */
    private static function regressionFlat(?array $reg, float $x): bool
    {
        return match ($reg['model'] ?? null) {
            'segmented' => isset($reg['split']) && $x < (float)$reg['split'],
            'sigmoid'   => isset($reg['theta0']) && $x - (float)$reg['theta0'] <= 1e-6,
            default     => false,
        };
    }

    /**
     * v3.9.0 (#38, Nachmessung) — Trägt das Heizmodell einen Monat ohne Vorgeschichte?
     * Nur, wenn es die Gütesperre besteht und seine Grundlast c nicht unter HEAT_BASE_MIN_SHARE
     * der mittleren Tagesrate gemessener Sommermonate (Juni bis August) liegt. Sonst nimmt die
     * Prognose die verteilten Werte des Kalendermonats, wenn es sie gibt.
     *
     * Beim Melder (gekürzter Lauf bis 30.04., Grenze 10 °C) bestand das Modell die Gütesperre nicht
     * (Streuung, Grundlast), c lag bei rund einem Viertel der gemessenen Sommermonate: Mai und Juli
     * kamen auf ein Drittel bzw. ein Viertel des Ist, Mai bis September 24 % zu tief.
     */
    // v3.9.0 (auswertung, Skeptiker M5) — öffentlich: dieselbe Regel für die Saldo-Schätzung (ConsumptionService::volumeEstimator)
    public static function heatTrusted(bool $poorFit, float $c, ?float $warmMean): bool
    {
        return !$poorFit && ($warmMean === null || $c >= self::HEAT_BASE_MIN_SHARE * $warmMean);
    }

    /**
     * v3.9.0 (#38, Nachmessung) — mittlere Tagesrate der gemessenen Sommermonate (Juni bis August)
     * aus den gemessenen Tagesraten je Kalendermonat; null ohne gemessenen Sommermonat.
     *
     * @param array<int,list<float>> $rates
     */
    private static function summerRate(array $rates): ?float
    {
        $summer = [];
        foreach (AnomalyService::SUMMER_REF_MONTHS as $mo) foreach ($rates[$mo] ?? [] as $r) $summer[] = (float)$r;
        return $summer ? array_sum($summer) / count($summer) : null;
    }

    /** v3.9.0 (#38, Nachmessung 2) — Stammt der verteilte Monat aus kurzen Abständen? (INTERP_GAP_MAX_DAYS) */
    private static function shortGap(array $m): bool
    {
        $gap = $m['reading_gap_days'] ?? null;
        return is_numeric($gap) && (int)$gap <= self::INTERP_GAP_MAX_DAYS;
    }

    /** v3.9.0 (#38) — Hat das Heizmodell so warme Monate selbst gesehen? (s. HEAT_SUPPORT_MIN) */
    private function heatKnows(array $heat, float $hddPerDay): bool
    {
        $n = 0;
        foreach ($heat['hdd_per_day'] ?? [] as $v) if ($v <= $hddPerDay + self::HEAT_SUPPORT_MARGIN) $n++;
        return $n >= self::HEAT_SUPPORT_MIN;
    }

    /** Standardnormalverteilung (Abramowitz/Stegun 26.2.17, Fehler < 7,5·10⁻⁸). */
    private static function normalCdf(float $x): float
    {
        $t = 1.0 / (1.0 + 0.2316419 * abs($x));
        $d = 0.3989422804014327 * exp(-$x * $x / 2);
        $p = $d * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));
        return $x >= 0 ? 1.0 - $p : $p;
    }

    /**
     * v3.1.0 (Review CALC-20) — Anteil des Schmutzwassers am Trinkwasser je
     * Kalendermonat, aus den gerechneten Monaten mit Vertrag: Σ Schmutzwasser /
     * Σ Trinkwasser. Monate ohne Daten fehlen (Aufrufer nimmt dann 1).
     *
     * @param array<int,array<string,mixed>> $monthly Zeilen aus ConsumptionService::forMeter
     * @return array<int,float> Monat (1–12) → Anteil 0…1
     */
    public static function sewageShareByMonth(array $monthly): array
    {
        $tw = $sw = [];
        foreach ($monthly as $m) {
            $t = $m['trinkwasser']['m3'] ?? null;
            $s = $m['schmutzwasser']['m3'] ?? null;
            if ($t === null || $s === null || (float)$t <= 0) continue;
            $mn = (int)$m['month'];
            $tw[$mn] = ($tw[$mn] ?? 0.0) + (float)$t;
            $sw[$mn] = ($sw[$mn] ?? 0.0) + (float)$s;
        }
        $out = [];
        foreach ($tw as $mn => $sum) {
            $out[$mn] = round(min(1.0, max(0.0, $sw[$mn] / $sum)), 4);
        }
        return $out;
    }
}
