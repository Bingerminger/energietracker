<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\TemperatureService;
use Energietracker\Services\I18nService;
use Energietracker\Services\SettingsService;
use Energietracker\Support\Dates;

/**
 * Tagestemperaturen: Read (als Map), Upsert pro Tag, CSV-Bulk-Import,
 * Open-Meteo-Sync. Wird sowohl von der Temperaturen-View als auch
 * indirekt vom ConsumptionService (HGT-Berechnung) konsumiert.
 */
final class TemperatureController
{
    public function __construct(
        private TemperatureService $temps,
        private I18nService $i18n,
        private SettingsService $settings,
    ) {}

    public function index(Request $req): never
    {
        Response::json($this->temps->all());
    }

    public function upsert(Request $req): never
    {
        $body = (array)$req->body;
        if (empty($body['date'])) Response::error($this->i18n->t('errors.temperature.dateMissing'));
        \Energietracker\Support\Input::assertTexts($body, ['date']);   // v3.12.0 — Liste statt Text: 400
        // v2.5.3 — kalendergültig; ein ungültiger Schlüssel in
        // temperatures.json bräche sonst die Heizgradtag-Rechnung.
        if (!Dates::isIsoDate((string)$body['date'])) {
            Response::error($this->i18n->t('errors.common.dateInvalid', ['date' => (string)$body['date']]));
        }
        \Energietracker\Support\Input::assertDateInRange((string)$body['date']);   // v3.12.0
        // v2.6.0 — fehlende Werte wurden zu 0 °C (Lektion 24) und verfälschten
        // die Heizgradtage. Wie beim CSV-Import sind alle drei Pflicht.
        foreach (['avg', 'min', 'max'] as $k) {
            // v3.13.0 — gelesen wie jede Zahl der Schreibwege (Input::decimal): „4,2“ ist 4,2 (bisher 400)
            $n = isset($body[$k]) ? \Energietracker\Support\Input::decimal($body[$k]) : null;
            if ($n === null) {
                Response::error($this->i18n->t('errors.temperature.valuesMissing'));
            }
            // v3.12.0 — eine Lufttemperatur zwischen −90 und 60 °C; 10³⁰⁸ ging bisher durch
            if ($n < -90 || $n > 60) {
                Response::error($this->i18n->t('errors.common.valueInvalid', ['field' => $k, 'value' => (string)$body[$k]]), 400,
                    ['field' => $k, 'value' => (string)$body[$k]], 'errors.common.valueInvalid', true);
            }
            $body[$k] = $n;
        }
        $this->temps->upsert((string)$body['date'], (float)$body['avg'], (float)$body['min'], (float)$body['max']);
        Response::json(['ok' => true]);
    }

    public function importCsv(Request $req): never
    {
        $csv = $req->rawBody;
        if ($csv === '') Response::error($this->i18n->t('errors.temperature.emptyCsv'));
        Response::json($this->temps->importCsv($csv));
    }

    public function syncOpenMeteo(Request $req): never
    {
        $start = $req->queryParam('start');
        $end   = $req->queryParam('end');
        // v2.6.0 — ungeprüft landeten beide in der Open-Meteo-URL.
        foreach (['start' => $start, 'end' => $end] as $v) {
            if ($v !== null && $v !== '' && !Dates::isIsoDate($v)) {
                Response::error($this->i18n->t('errors.common.dateInvalid', ['date' => $v]));
            }
        }
        $start = $start ?: null;
        $end   = $end ?: null;
        if ($start !== null && $end !== null && $start > $end) {
            Response::error($this->i18n->t('errors.temperature.rangeInvalid', ['start' => $start, 'end' => $end]));
        }
        // v2.8.0 — `reload=1`: auch Einträge von vor v2.8.0 (ohne Quelle) durch
        // Archivwerte ersetzen. `auto=1`: Aufruf beim App-Start — nur mit
        // eingeschaltetem `weather_auto_fill` und höchstens einmal am Tag.
        $reload = in_array($req->queryParam('reload'), ['1', 'true'], true);
        $auto   = in_array($req->queryParam('auto'), ['1', 'true'], true);
        if ($auto && !$this->settings->get('weather_auto_fill', true)) {
            Response::json(['skipped' => true, 'reason' => 'auto_fill_off']);
        }
        Response::json($this->temps->syncOpenMeteo($start, $end, $reload, $auto));
    }

    /**
     * v3.14.0 (Paket C4a) — GET /api/temperatures/sync-status: Wartet der Abgleich nach „zu vielen Anfragen“ (429), und
     * bis wann? Für die Seite Wetterdaten (Klasse C). Fragt Open-Meteo nicht.
     */
    public function syncStatus(Request $req): never
    {
        Response::json($this->temps->syncStatus());
    }

    /**
     * v2.12.0 — GET /api/geocode?q=… : Orte zu Name oder Postleitzahl
     * (Open-Meteo Geocoding). Klasse C (für die eigene Oberfläche).
     */
    public function geocode(Request $req): never
    {
        $q = trim((string)($req->queryParam('q') ?? ''));
        $len = mb_strlen($q);
        if ($len < 2 || $len > 80) {
            Response::error($this->i18n->t('errors.temperature.geocodeQuery'), 400, null, 'errors.temperature.geocodeQuery');
        }
        $res = $this->temps->geocode($q, $this->i18n->locale());
        // v3.14.0 (Paket C5) — die Quelle ist gesperrt (ET_WEATHER=off, WeatherService::off): 403 mit eigenem Code wie
        // bei ET_MCP, damit die Seite einen Hinweis statt „Kein Ort gefunden“ zeigt. Entschieden wird am Code.
        if (!empty($res['skipped'])) {
            Response::error($this->i18n->t('errors.weather.off'), 403, null, 'errors.weather.off');
        }
        if ($res['error'] !== null) {
            Response::error($this->i18n->t('errors.temperature.geocodeFailed'), 502, null, 'errors.temperature.geocodeFailed');
        }
        Response::json($res['data']);
    }

    public function delete(Request $req): never
    {
        if (!$this->temps->delete((string)$req->param('date'))) {
            Response::error($this->i18n->t('errors.temperature.notFound', ['date' => mb_substr((string)$req->param('date'), 0, 40)]), 404, null, 'errors.temperature.notFound');
        }
        Response::json(['deleted' => true]);
    }
}
