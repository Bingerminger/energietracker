<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\DynamicTariffService;
use Energietracker\Services\TariffComparisonService;

/**
 * v1.3.0 — Tarifvergleich (echt vs. Schattenverträge).
 * GET /api/utility/{utility}/meters/{id}/tariff-comparison?year=YYYY
 * GET /api/utility/{utility}/meters/{id}/dynamic-tariff-check   v3.15.0 (B4, E56) — Lohnt sich ein dynamischer Tarif?
 */
final class TariffComparisonController
{
    public function __construct(private TariffComparisonService $tariffs, private ?DynamicTariffService $dynamic = null) {}

    public function compare(Request $req): never
    {
        $year = $req->queryParam('year');
        Response::json($this->tariffs->compare(
            $req->param('utility'),
            $req->param('id'),
            $year !== null ? (int)$year : null
        ));
    }

    /**
     * v3.15.0 (B4, E56) — die letzten zwölf vollen Monate bis heute (Stichtag des Servers). Dynamische Tarife gibt es nur
     * für Strom; jede andere Art antwortet `supported: false` (Form wie bei Strom, ohne Angebote).
     */
    public function dynamicCheck(Request $req): never
    {
        Response::json($this->dynamic?->check($req->param('id'), date('Y-m-d'), $req->param('utility')) ?? []);
    }
}
