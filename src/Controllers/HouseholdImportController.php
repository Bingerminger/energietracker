<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\HouseholdImportService;

/**
 * v3.14.0 (Paket B3, E7 bis E10) — Umzug aus einer anderen App: POST /api/household/import-csv[?dry_run=1],
 * Körper {csv, preset?, mapping?, series?}. Nur Verwalter (App::adminOnly).
 */
final class HouseholdImportController
{
    public function __construct(private HouseholdImportService $import) {}

    public function import(Request $req): never
    {
        $body = (array)$req->body;
        if (isset($body['mapping']) && !is_array($body['mapping'])) throw \Energietracker\Support\Input::objectExpected('mapping');
        Response::json($this->import->import($body, $req->flag('dry_run')));
    }

    /** v3.15.0 (Paket P6) — POST /api/household/import-format {csv}: bekanntes Format und vorbelegte Zuordnung, schreibt nichts. */
    public function detect(Request $req): never
    {
        Response::json($this->import->detect((array)$req->body));
    }
}
