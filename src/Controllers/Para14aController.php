<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\Para14aService;

/**
 * v3.15.0 (B3, E54) — „§ 14a: Modul 1 oder 2?“ für eine Wärmepumpe oder Wallbox.
 * GET /api/para14a?device_id=…&year=…&ap_ct=…&ap_net=…&module1_eur=…&module1_net=…&own_point=…&kwh=…&module3_eur=…
 *     &supplier_base_eur_month=…&metering_eur=…&install_eur=…
 *
 * Ohne Parameter: Vorbelegung aus den eigenen Daten und die Rechnung damit; jeder Parameter überschreibt seinen Wert.
 * Liest nur, speichert nichts (E54: Eingaben werden nicht gespeichert). Antwortform: docs/referenz/api.md.
 */
final class Para14aController
{
    public function __construct(private Para14aService $para14a) {}

    public function evaluate(Request $req): never
    {
        Response::json($this->para14a->evaluate($req->query, date('Y-m-d')));
    }
}
