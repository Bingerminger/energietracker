<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\NotFoundException;
use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\I18nService;
use Energietracker\Services\WorkshopReportModel;
use Energietracker\Services\WorkshopReportService;

/**
 * v3.15.0 (K5, E87) — `POST /api/forecast/scenario/stages/report.pdf`: der Bericht der Werkstatt als PDF.
 *
 * Körper wie `POST /api/forecast/scenario/stages`, dazu `detail`: `short` (Kapitel 1 bis 5) oder `full` (Vorgabe, alles).
 * Schreibt nichts (auch mit einem Lese-Schlüssel erlaubt, App::READ_ONLY_POST). Wie der Jahresbericht: `lang` in der
 * Adresse wählt die Sprache, `inline=1` zeigt das PDF im Browser statt es herunterzuladen; eine Sprache, die die
 * PDF-Schriften nicht setzen können, bekommt 422 `errors.report.pdfUnsupportedLanguage`. Ungültige Eingaben 400, ein
 * unbekannter Zähler 404 (wie `/stages`).
 */
final class WorkshopReportController
{
    public function __construct(private WorkshopReportService $reports, private I18nService $i18n) {}

    public function pdf(Request $req): never
    {
        $body = $req->body;
        if (ScenarioController::notAnObject($req, $body)) {
            Response::error($this->i18n->t('errors.forecast.paramInvalid', ['param' => 'body', 'value' => '', 'range' => 'object']), 400, null, 'errors.forecast.paramInvalid');
        }
        $detail = $body['detail'] ?? 'full';
        if (!is_string($detail) || !in_array($detail, WorkshopReportModel::DETAILS, true)) {
            Response::error($this->i18n->t('errors.forecast.paramInvalid', ['param' => 'detail', 'value' => is_scalar($detail) ? mb_substr((string)$detail, 0, 40) : '',
                'range' => implode(', ', WorkshopReportModel::DETAILS)]), 400, null, 'errors.forecast.paramInvalid');
        }
        unset($body['detail']);
        $lang = $this->i18n->normalize($req->queryParam('lang'));
        if ($lang !== null) $this->i18n->setLocale($lang);
        if (!$this->i18n->pdfSupported()) {
            Response::error($this->i18n->t('errors.report.pdfUnsupportedLanguage'), 422, null, 'errors.report.pdfUnsupportedLanguage');
        }
        try {
            $pdf = $this->reports->build($body, $detail);
        } catch (NotFoundException) {
            Response::error($this->i18n->t('errors.meter.notFound'), 404, null, 'errors.meter.notFound');
        }
        header('Content-Type: application/pdf');
        $disposition = $req->queryParam('inline') === '1' ? 'inline' : 'attachment';
        header('Content-Disposition: ' . $disposition . '; filename="energietracker-werkstatt-' . date('Y-m-d') . ($detail === 'short' ? '-kurz' : '') . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
}
