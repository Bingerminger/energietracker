<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\I18nService;
use Energietracker\Services\MarketPriceService;
use Energietracker\Support\LocalizedException;

/**
 * v3.1.0 (Paket H6, B7/MKT-12) — Großhandelspreise Strom: lesen, aus einer
 * Datei übernehmen, auf Knopfdruck von SMARD holen.
 */
final class MarketPriceController
{
    public function __construct(private MarketPriceService $prices, private I18nService $i18n) {}

    public function index(Request $req): never
    {
        Response::json($this->prices->get());
    }

    public function importCsv(Request $req): never
    {
        Response::json($this->prices->importCsv((string)$req->rawBody, $req->flag('dry_run')));
    }

    /**
     * Antwortet SMARD nicht oder unbrauchbar, ist das ein 502 (Fehler auf der
     * anderen Seite) wie bei der Texterkennung — keine falsche Eingabe.
     */
    public function syncSmard(Request $req): never
    {
        try {
            $r = $this->prices->syncSmard();
        } catch (LocalizedException $e) {
            self::fail($this->i18n, $e, 'errors.marketPrices.syncFailed');
        }
        Response::json($r);
    }

    /**
     * Fehler eines Abrufs als Antwort: die Quelle antwortet nicht (`$failedKey`) → 502; v3.15.0 (b4c) Pause nach 429
     * (MarketPriceService::RATE_LIMITED) → 429 mit `detail.retry_at`, damit die Oberfläche bis dahin wartet; Abruf gesperrt
     * (`ET_MARKET_PRICES=off`) → 403 wie `errors.weather.off` (ET_WEATHER). Alles andere wirft weiter.
     */
    public static function fail(I18nService $i18n, LocalizedException $e, string $failedKey): never
    {
        $msg = $i18n->t($e->key, $e->params);
        if ($e->key === MarketPriceService::RATE_LIMITED) {
            Response::error($msg, 429, ['retry_at' => (string)($e->params['retry_at'] ?? ''), 'source' => (string)($e->params['source'] ?? ''),
                'time' => (string)($e->params['time'] ?? '')], $e->key, true);
        }
        if ($e->key === MarketPriceService::OFF) Response::error($msg, 403, null, $e->key);
        if ($e->key !== $failedKey) throw $e;
        Response::error($msg, 502, null, $e->key);
    }
}
