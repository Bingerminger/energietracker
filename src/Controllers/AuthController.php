<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\AuthService;
use Energietracker\Services\I18nService;

/**
 * F1009 — Verwaltung des API-Tokens für externe Schreibzugriffe (HA-Ingest).
 *
 * Routen:
 *   GET    /api/auth/token   → Status { enabled, created_at }  (nie der Token)
 *   POST   /api/auth/token   → erzeugt/erneuert, gibt EINMALIG den Klartext zurück
 *   DELETE /api/auth/token   → widerruft (API wieder offen)
 */
final class AuthController
{
    public function __construct(
        private AuthService $auth,
        private I18nService $i18n,
        private ?\Energietracker\Services\HomeAssistant\ReadMarker $haReads = null,
    ) {}

    /**
     * Stand des Tokens; v3.14.0 dazu `last_read_at` (zuletzt von Home Assistant gelesen) und `connected` (die eine Regel:
     * Token angelegt oder in den letzten 7 Tagen gelesen, Services\HomeAssistant\ReadMarker).
     */
    public function status(Request $req): never
    {
        $token = $this->auth->status();
        Response::json($this->haReads?->status($token) ?? $token);
    }

    public function generate(Request $req): never
    {
        $token = $this->auth->generate();
        // Der Klartext-Token wird hier zum EINZIGEN Mal ausgeliefert.
        Response::json([
            'token'      => $token,
            'created_at' => date('c'),
            'hint'       => $this->i18n->t('auth.tokenOnce'),
        ], 201);
    }

    public function revoke(Request $req): never
    {
        $this->auth->revoke();
        Response::json(['enabled' => false]);
    }
}
