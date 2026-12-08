<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\StandingReadingService;

/**
 * v3.14.0 (#69, E11) — „Stehende Stände entfernen“ (StandingReadingService).
 *
 * `GET  /api/utility/{u}/meters/{id}/standing-readings`        die Lücken des Zählers mit der Liste der Stände
 * `POST /api/utility/{u}/meters/{id}/standing-readings/remove` `{changed_on, ids?}` die Stände einer Lücke löschen
 *
 * Rechte wie beim Löschen einer Ablesung: Verwalter und Mitglieder, ein Schlüssel nur zum Lesen nur lesen.
 */
final class StandingReadingController
{
    public function __construct(private StandingReadingService $standing) {}

    public function index(Request $req): never
    {
        Response::json($this->standing->gaps((string)$req->param('utility'), (string)$req->param('id')));
    }

    public function remove(Request $req): never
    {
        Response::json($this->standing->remove((string)$req->param('utility'), (string)$req->param('id'), is_array($req->body) ? $req->body : []));
    }
}
