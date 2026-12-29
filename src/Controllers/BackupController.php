<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\HttpStatusException;
use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Http\UploadBody;
use Energietracker\Services\Backup\SyntaxException;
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
    /**
     * v3.15.0 (Paket res) — Zeitgrenze von PHP für das Einspielen (bis 1 GB, Datei für Datei: zweimal lesen, Snapshot davor,
     * schreiben). Im Image mit einem Kern gemessen 11 bis 26 s für 700 MB; auf einem langsamen NAS ein Vielfaches. nginx wartet
     * auf `/api/backup/import` 310 s (NginxReadTimeoutTest).
     */
    public const RESTORE_TIME_LIMIT_S = 300;

    public function __construct(private BackupService $backups) {}

    public function export(Request $req): never
    {
        // v3.1.0 — gestreamt, in der gewohnten Hülle {success, data};
        // `?attachments=0` lässt die Belegdateien weg (der Index bleibt).
        $withFiles = ($req->queryParam('attachments') ?? '1') !== '0';
        // v3.15.0 (Paket res) — `?download=1`: als Datei zum Speichern, ohne Hülle (dieselbe Datei wie bisher „Sicherung
        // herunterladen“ der Oberfläche, die sie dafür ganz im Browser hielt)
        $download = $req->flag('download');
        $w = function (string $s): void { echo $s; };
        $started = false;
        $this->backups->streamExport(function (string $s) use ($w, &$started, $download): void {
            if (!$started) {
                while (ob_get_level() > 0) ob_end_clean();
                if (!headers_sent()) {
                    http_response_code(200);
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-cache, no-store, must-revalidate');
                    header('X-Content-Type-Options: nosniff');
                    if ($download) header('Content-Disposition: attachment; filename="energietracker-backup-' . date('Y-m-d') . '.json"');
                }
                if (!$download) $w('{"success":true,"data":');
                $started = true;
            }
            $w($s);
        }, $withFiles);
        if (!$download) $w('}');
        exit;
    }

    public function import(Request $req): never
    {
        // v3.15.0 (Paket res) — über `post_max_size` liest PHP den Körper nicht, er kommt leer an; bis v3.14 hieß das
        // „Kein backup_version-Feld“. Jetzt „zu groß“ mit beiden Größen und dem Weg über die Datei auf dem Server.
        $length = Request::declaredLength();
        $postMax = UploadBody::iniBytes((string)ini_get('post_max_size'));
        if ($length !== null && $postMax > 0 && $length > $postMax) {
            throw new HttpStatusException(413, 'errors.backup.uploadTooLarge',
                ['size' => (int)ceil($length / 1048576), 'max' => max(1, (int)floor($postMax / 1048576))], [], 'backup over post_max_size');
        }
        // v3.15.0 (Paket res) — gestreamt: Der Körper wird nie ganz gelesen (BackupService::importStream). Die Grenze des
        // Körpers (App::bodyLimit) gilt beim Lesen, auch ohne Content-Length.
        if (function_exists('set_time_limit')) @set_time_limit(self::RESTORE_TIME_LIMIT_S);
        $in = $req->bodyStream();
        try {
            // v3.14.0 (O6b) — eingespielt (nicht im Trockenlauf): Merker „Wieder in Betrieb“ (RestoreFollowup)
            $report = $this->backups->importStream(
                $in,
                self::flag($req, 'dry_run'),
                self::flag($req, 'allow_without_snapshot'),
                'file',
                $req->bodyLimitBytes(),
                static fn(int $max): HttpStatusException => Request::tooLargeException($max),
            );
        } catch (BackupInvalidException $e) {
            // Die Problemliste ist fachlicher Inhalt, kein Debug-Detail.
            Response::error($e->getMessage(), 400, ['problems' => $e->problems], null, true);
        } catch (SyntaxException $e) {
            // wie bisher die Pipeline (App, errors.http.bodyInvalid), die den Körper dieser Route nicht mehr vorab liest
            throw new HttpStatusException(400, 'errors.http.bodyInvalid', [], [], $e->getMessage());
        } finally {
            if (is_resource($in)) fclose($in);
        }
        Response::json($report);
    }

    public function snapshot(Request $req): never
    {
        // v3.15.1 (#142) — `attachments_damaged`: Belege, die wegen einer beschädigten Datei fehlen (nur, wenn es welche gibt)
        $file = $this->backups->saveSnapshot();
        $leftOut = $this->backups->leftOut();
        Response::json(['file' => $file] + ($leftOut !== [] ? [BackupService::LEFT_OUT => $leftOut] : []));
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
        if (function_exists('set_time_limit')) @set_time_limit(self::RESTORE_TIME_LIMIT_S);   // v3.15.0 (Paket res)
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
