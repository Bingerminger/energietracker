<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\BackupInvalidException;
use Energietracker\Services\BackupService;

/**
 * Backup-Endpoints: Export als JSON, Import (nur Format 3.0+),
 * Snapshot-Erzeugung im Datenverzeichnis. v0.9.0-Backups liest seit
 * v3.4.0 keine Version mehr ein (Weg: v3.3.0 installieren, dort migrieren,
 * dann aktualisieren).
 *
 * v2.6.0 — Import mit `?dry_run=1` (nur prüfen) und
 * `?allow_without_snapshot=1` (auch wenn der Sicherungs-Snapshot scheitert,
 * sonst 409). Snapshots: auflisten, laden, einspielen, löschen.
 */
final class BackupController
{
    public function __construct(private BackupService $backups) {}

    public function export(Request $req): never
    {
        // v3.1.0 — gestreamt, in der gewohnten Hülle {success, data};
        // `?attachments=0` lässt die Belegdateien weg (der Index bleibt).
        $withFiles = ($req->queryParam('attachments') ?? '1') !== '0';
        $w = function (string $s): void { echo $s; };
        $started = false;
        $this->backups->streamExport(function (string $s) use ($w, &$started): void {
            if (!$started) {
                while (ob_get_level() > 0) ob_end_clean();
                if (!headers_sent()) {
                    http_response_code(200);
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-cache, no-store, must-revalidate');
                    header('X-Content-Type-Options: nosniff');
                }
                $w('{"success":true,"data":');
                $started = true;
            }
            $w($s);
        }, $withFiles);
        $w('}');
        exit;
    }

    public function import(Request $req): never
    {
        try {
            // v3.14.0 (O6b) — eingespielt (nicht im Trockenlauf): Merker „Wieder in Betrieb“ (RestoreFollowup)
            $report = $this->backups->import(
                (array)$req->body,
                self::flag($req, 'dry_run'),
                self::flag($req, 'allow_without_snapshot'),
                followup: 'file',
            );
        } catch (BackupInvalidException $e) {
            // Die Problemliste ist fachlicher Inhalt, kein Debug-Detail.
            Response::error($e->getMessage(), 400, ['problems' => $e->problems], null, true);
        }
        Response::json($report);
    }

    public function snapshot(Request $req): never
    {
        Response::json(['file' => $this->backups->saveSnapshot()]);
    }

    public function listSnapshots(Request $req): never
    {
        Response::json($this->backups->listSnapshots());
    }

    /** Download als Datei — gestreamt, ohne den Inhalt zu dekodieren. */
    public function downloadSnapshot(Request $req): never
    {
        $name = (string)$req->param('name');
        $path = $this->backups->snapshotPath($name);
        while (ob_get_level() > 0) ob_end_clean();
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . (string)filesize($path));
            header('Cache-Control: no-store');
        }
        readfile($path);
        exit;
    }

    public function restoreSnapshot(Request $req): never
    {
        try {
            $report = $this->backups->restoreSnapshot((string)$req->param('name'), self::flag($req, 'allow_without_snapshot'), 'snapshot');
        } catch (BackupInvalidException $e) {
            Response::error($e->getMessage(), 400, ['problems' => $e->problems], null, true);
        }
        Response::json($report);
    }

    public function deleteSnapshot(Request $req): never
    {
        $this->backups->deleteSnapshot((string)$req->param('name'));
        Response::json(['deleted' => true]);
    }

    /**
     * v3.14.0 (O6b) — POST /api/backup/followup {done}: einen Punkt der Liste „Wieder in Betrieb“ von Hand erledigen
     * (RestoreFollowup::ITEMS). Antwort: der Merker danach, ohne Merker null (nichts geändert).
     */
    public function followupDone(Request $req): never
    {
        Response::json(['restore_followup' => $this->backups->followup()->markDone(is_array($req->body) ? ($req->body['done'] ?? null) : null)]);
    }

    /** v3.14.0 (O6b) — DELETE /api/backup/followup: der Merker geht (alles erledigt oder ausgeblendet). */
    public function followupClear(Request $req): never
    {
        $this->backups->followup()->clear();
        Response::json(['restore_followup' => null]);
    }

    /**
     * v3.13.0 — Schalter in der Adresse nach der einen Regel (Input::flag): `dry_run=ja` spielte bisher wirklich ein,
     * Unlesbares ist jetzt 400 statt still „nein“.
     */
    private static function flag(Request $req, string $name): bool
    {
        return $req->flag($name);
    }
}
