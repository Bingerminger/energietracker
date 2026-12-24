<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ContractService;
use Energietracker\Services\AnomalyService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\MeterService;
use Energietracker\Services\RegressionService;
use Energietracker\Services\SettingsService;
use Energietracker\Config\Utilities;
use Energietracker\Services\I18nService;

/**
 * Verbrauchs-Endpoints. Drei Granularitäten:
 *   - utility-weit aggregiert (`/consumption`)
 *   - pro Zähler mit Anomalien und Regressionsmodellen (`/meters/{id}/consumption`)
 *   - pro Vertrag mit Saldo-Aggregation (`/meters/{id}/contract-status`)
 */
final class ConsumptionController
{
    public function __construct(
        private ConsumptionService $consumption,
        private AnomalyService $anomalies,
        private MeterService $meters,
        private RegressionService $regression,
        private SettingsService $settings,
        private I18nService $i18n,
        private ?ContractService $contracts = null,   // v3.4.0 (N1021) — Phase je Vertrag
        private ?BillingPeriodService $billing = null, // v3.6.0 (F1030) — Abrechnungsperioden
        private ?BillService $bills = null,            // v3.15.0 (E33, B-07) — Abschläge aus dem Plan je Monat ohne Zeitraum
    ) {}

    /**
     * v3.6.0 (F1030, #33): GET /api/utility/{u}/meters/{id}/billing-periods[?months=1]
     * (auch meter-groups/{id}) — Abrechnungsperioden aus Rechnungen und Stichtag
     * mit Menge, Kosten, Abschlägen, Sonderzahlungen, Saldo; auf Wunsch je
     * Periode die Monatsreihe (erster und letzter Monat als Teilmonat).
     */
    public function billingPeriods(Request $req): never
    {
        $utility = (string)$req->param('utility');
        $this->assertBilling($utility);
        $target = $this->meters->target($utility, (string)$req->param('id'));
        if (!$target) Response::error($this->i18n->t('errors.meter.notFound'), 404);
        Response::json($this->billing->forTarget($utility, $target, $req->queryParam('months') === '1'));
    }

    /** v3.6.0 (F1030): GET /api/utility/{u}/billing-periods[?months=1] — die ganze Art (ohne Subzähler). */
    public function utilityBillingPeriods(Request $req): never
    {
        $utility = (string)$req->param('utility');
        $this->assertBilling($utility);
        Response::json($this->billing->forUtility($utility, $req->queryParam('months') === '1'));
    }

    private function assertBilling(string $utility): void
    {
        if ($this->billing === null || !Utilities::supportsBillCheck($utility)) {
            Response::error($this->i18n->t('errors.billCheck.unsupportedUtility', ['utility' => $utility]), 400, null, 'errors.billCheck.unsupportedUtility');
        }
    }

    /** GET /api/utility/{utility}/consumption — all meters + totals */
    public function utility(Request $req): never
    {
        $hddBase = $req->queryParam('hdd_base');
        Response::json($this->consumption->forUtility(
            $req->param('utility'),
            $hddBase !== null ? (float)$hddBase : null
        ));
    }

    /** GET /api/utility/{utility}/meters/{id}/consumption */
    public function meter(Request $req): never
    {
        $meterId = $req->param('id');
        $utility = $req->param('utility');
        $hddBase = $req->queryParam('hdd_base');
        $meter = $this->meters->target($utility, $meterId);   // v3.1.0 (H6): auch Gruppe
        if (!$meter) Response::error($this->i18n->t('errors.meter.notFound'), 404);
        $monthly = $this->consumption->forMeter($utility, $meter, $hddBase !== null ? (float)$hddBase : null);

        // For HGT-relevant utilities, fit all five regression models so the
        // analysis view can compare them. For non-HGT utilities this stays
        // empty and the frontend falls back to a seasonal profile.
        $regressions = [];
        // v2.8.0 (Review FE-18) — Lieferarten ohne Heizkurve: Ihre Monatswerte
        // sind selbst nach Gradtagen verteilt, jedes Modell „erklärte" sie mit
        // R² = 1,000. Die Oberfläche zeigt stattdessen einen Hinweis.
        $isDelivery = Utilities::isDelivery($utility);
        // v3.15.0 (#102) — ein Gaszähler nur für Warmwasser bekommt keine Heizkurve (die Analyse zeigt das Jahresprofil)
        if (Utilities::isHeatingMeter($utility, $meter) && !$isDelivery) {
            // v1.4.0 — F1011: Monate vor der Zäsur beschreiben ein anderes
            // Gebäude und gehören nicht in den Fit. Sie bleiben im `monthly`
            // und werden im Chart ausgegraut dargestellt — ausgeschlossen wird
            // aus dem Modell, nicht aus der Anzeige. Welche Monate das sind,
            // entscheidet der ConsumptionService an einer Stelle für alle.
            $pts = $this->consumption->regressionPoints($monthly, $utility);
            // v2.8.0 — die Kurvenpunkte kommen mit; das Frontend rechnet
            // RegressionService::predict nicht mehr nach.
            $xMax = 0.0;
            foreach ($monthly as $m) $xMax = max($xMax, (float)($m['hdd'] ?? 0));
            $xMax = $xMax > 0 ? $xMax : 1.0;
            foreach (['linear', 'polynomial', 'robust', 'segmented', 'sigmoid'] as $model) {
                $reg = $this->regression->fit($model, $pts['x'], $pts['y'], $this->settings);
                if ($reg['valid'] ?? false) {
                    $steps = in_array($model, ['linear', 'robust'], true) ? 2 : 50;
                    $reg['curve'] = [];
                    for ($i = 0; $i <= $steps; $i++) {
                        $x = $xMax * $i / $steps;
                        $reg['curve'][] = ['x' => round($x, 2), 'y' => round($this->regression->predict($reg, $x), 2)];
                    }
                }
                $regressions[$model] = $reg;
            }
        }

        $out = [
            'meter'       => $meter,
            'monthly'     => $monthly,
            'anomalies'   => $this->anomalies->detect($utility, $monthly),
            'regressions' => $regressions,
            // v2.8.0 — warum eine Heizkurve fehlt (nur bei Lieferarten)
            'regressions_note' => $isDelivery && Utilities::isHgtRelevant($utility) ? 'delivery_modelled' : null,
            // v1.4.0 — F1011: Zustand der Zäsur + warum ggf. etwas fehlt,
            // und der Vorher/Nachher-Vergleich der Heizkurve.
            'baseline'    => $this->consumption->baselineInfo($utility, $meter, $monthly),
            'baseline_comparison' => $this->consumption->baselineComparison($utility, $meter, $monthly),
            // v2.6.0 — Ablesungen, die die Rechnung übergangen hat, und warum
            'warnings'    => $this->consumption->readingWarnings($utility, $meter),
            // v3.7.0 (#37, #39) — wie viele Monatswerte verteilt sind, auf wie vielen Ablesungen
            'interpolation' => $this->consumption->interpolationInfo($utility, $meter, $monthly),
            // v3.7.0 (#38) — Gütesperre: passt das Heizmodell, ab welcher Abweichung die Tabelle sieht
            'anomaly_quality' => $this->anomalies->quality($utility, $monthly),
            // v3.7.0 (wirklichkeit-2) — Heizgrenze-Vorschlag, nur auf Anfrage (?heat_limit=1,
            // die Analyse): jede Grenze des Rasters rechnet den Zähler einmal durch
            'heat_limit' => $req->queryParam('heat_limit') === '1' && $hddBase === null
                ? $this->consumption->heatLimitSuggestion($utility, $meter) : null,
        ];
        // v3.15.0 (E33, B-07) — additiv, nur bei einem Zähler mit Verbrauch je Zeitraum (sonst fehlt der Schlüssel): Abschläge
        // aus dem Plan für Monate ohne Zeitraum zwischen dem ersten und dem letzten, für die Kachel „Abschläge“
        $plan = $this->bills?->planAdvancesByMonth((string)$utility, $meter, $monthly);
        if ($plan !== null) $out['plan_advances'] = $plan;
        Response::json($out);
    }

    /** GET /api/utility/{utility}/meters/{id}/contract-status */
    public function contractStatus(Request $req): never
    {
        $meterId = $req->param('id');
        $utility = $req->param('utility');
        $meter = $this->meters->target($utility, $meterId);   // v3.1.0 (H6): auch Gruppe
        if (!$meter) Response::error($this->i18n->t('errors.meter.notFound'), 404);
        Response::json($this->withPhases((string)$utility, $this->consumption->contractStatus($utility, $meter)));
    }

    /**
     * v3.9.0 (#38): GET /api/utility/{u}/meters/{id}/heat-limit (auch meter-groups/{id}) —
     * der Heizgrenze-Vorschlag mit Raster und Vorher/Nachher, dazu mit Vorschlag die
     * Wirkung auf erwarteten Saldo und Abschlag des laufenden Vertrags (`effect`).
     * `heat_limit` ist null ohne Heizmodell oder mit zu wenig gemessenen Monaten.
     */
    public function heatLimit(Request $req): never
    {
        $utility = (string)$req->param('utility');
        $target = $this->meters->target($utility, (string)$req->param('id'));
        if (!$target) Response::error($this->i18n->t('errors.meter.notFound'), 404);
        $h = $this->consumption->heatLimitSuggestion($utility, $target);
        if ($h !== null) {
            $h['effect'] = !empty($h['suggest']) && $h['best'] !== null
                ? $this->consumption->heatLimitEffect($utility, $target, (float)$h['best']) : null;
        }
        Response::json(['heat_limit' => $h]);
    }

    /**
     * v3.4.0 (N1021) — additiv `phase` je Vertrag, aus derselben Quelle wie
     * `GET …/contracts` ({@see ContractService::phase()}). Die Tabelle
     * „Verträge & Abschläge“ liest den Status nur noch daraus. v3.12.0 — die
     * Rechnung steht in ContractService::withPhases (auch für `get_contracts`).
     */
    private function withPhases(string $utility, array $status): array
    {
        return $this->contracts === null ? $status : $this->contracts->withPhases($utility, $status);
    }

    /**
     * v2.5.0 — F1012: GET /api/utility/gas/meters/{id}/bill-check?from=&to=
     * Die Gasrechnung nachgerechnet: Abschnitte an jeder Ablesung und jedem
     * Faktorwechsel, je Abschnitt m³ · Zustandszahl · Brennwert = kWh.
     */
    public function billCheck(Request $req): never
    {
        $meterId = $req->param('id');
        $utility = $req->param('utility');
        // v3.1.0 (Paket H5, MKT-17) — alle Arten mit Zählerständen und Verträgen;
        // errors.billCheck.gasOnly bleibt im Katalog (deprecated), der neue Code
        // heißt errors.billCheck.unsupportedUtility
        if (!\Energietracker\Config\Utilities::supportsBillCheck((string)$utility)) {
            Response::error($this->i18n->t('errors.billCheck.unsupportedUtility', ['utility' => (string)$utility]), 400, null, 'errors.billCheck.unsupportedUtility');
        }
        $meter = $this->meters->target($utility, $meterId);   // v3.1.0 (H6): auch Gruppe
        if (!$meter) Response::error($this->i18n->t('errors.meter.notFound'), 404);

        $from = (string)($req->queryParam('from') ?? '');
        $to   = (string)($req->queryParam('to') ?? '');
        $iso  = '/^\d{4}-\d{2}-\d{2}$/';
        if (!preg_match($iso, $from) || !preg_match($iso, $to) || $from >= $to) {
            Response::error($this->i18n->t('errors.billCheck.invalidRange'), 400);
        }
        Response::json($this->consumption->billBreakdown((string)$utility, $meter, $from, $to));
    }
}
