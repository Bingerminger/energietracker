<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\HouseholdService;

/**
 * v3.14.0 (Onboarding O1) — der Haushalt als Ganzes (HouseholdService):
 *   POST /api/household/setup   {utilities, tanks?}   nur Verwalter (App::adminOnly)
 *   POST /api/household/reset   {mode, confirm}       nur Verwalter, kein Werkzeug der KI
 *   GET    /api/utility/{utility}/meters/{id}/dependents
 *   DELETE /api/utility/{utility}/meters/{id}?with_data=1   (ohne with_data: MeterController::destroy, unverändert)
 */
final class HouseholdController
{
    public function __construct(private HouseholdService $household) {}

    public function setup(Request $req): never
    {
        Response::json($this->household->setup(is_array($req->body) ? $req->body : []));
    }

    public function reset(Request $req): never
    {
        Response::json($this->household->reset($req->input('mode'), $req->input('confirm')));
    }

    public function dependents(Request $req): never
    {
        Response::json($this->household->dependents((string)$req->param('utility'), (string)$req->param('id')));
    }

    public function deleteMeter(Request $req): never
    {
        Response::json($this->household->deleteMeter((string)$req->param('utility'), (string)$req->param('id')));
    }
}
