<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Storage\JsonStore;
use Energietracker\Storage\Migrator;

/**
 * N1003 — Self-Diagnose-Endpoint für Monitoring (Synology-Healthcheck,
 * uptime-Robots, „bei mir geht nichts"-Triage).
 *
 * Bewusst klein gehalten: kein Aggregations-Aufwand, keine Verbrauchs-
 * Berechnung. Nur die Größen, die ein Operator vor dem Aufmachen der
 * Logs sehen will.
 *
 * v2.6.0 — `status` (ok | degraded | error) und `checks{}`. Bis v2.5.3 kam
 * immer HTTP 200, auch bei schreibgeschütztem Datenverzeichnis oder
 * beschädigten Dateien; der Docker-HEALTHCHECK meldete „healthy". Bei
 * `error` antwortet der Controller jetzt mit 503. Die bisherigen Felder
 * bleiben unverändert erhalten (additiv).
 */
final class HealthCheckService
{
    /** Verwaiste Temp-Dateien älter als das gelten als Rest eines Abbruchs. */
    private const TEMP_MAX_AGE = 3600;

    /**
     * v3.5.0 (N1025) — Dateien im Datenverzeichnis, die nicht der App gehören.
     *
     * Als Home-Assistant-App liegt das Datenverzeichnis in `/data`, und der
     * Supervisor schreibt dort vor jedem Start `options.json` neu: als root,
     * Rechte 0600. Der Entrypoint stellt den Besitz nur beim ersten Start um;
     * ab dem zweiten kann PHP (www-data) die Datei nicht lesen. Als
     * „beschädigt" gezählt, meldete der Healthcheck `error` (503), der
     * Container galt als unhealthy, und der Watchdog von Home Assistant
     * startete die App im Kreis neu.
     */
    private const FOREIGN_FILES = ['options.json'];

    public function __construct(
        private JsonStore $store,
    ) {}

    /**
     * @param bool $withIssues v3.13.0 (K2d) — die Funde im Bestand mitzählen (minimal() braucht sie nicht)
     * @return array<string,mixed>
     */
    public function run(bool $withIssues = true): array
    {
        // VERSION-Datei: einzige Quelle für die App-Version (siehe
        // workflow-Skill, Schritt [2]). Liegt im Projekt-Root.
        $versionFile = __DIR__ . '/../../VERSION';
        $version = is_file($versionFile)
            ? trim((string)file_get_contents($versionFile))
            : '?';

        $checks = [];
        $meta = [];
        try {
            $meta = $this->store->read('meta.json', []);
        } catch (\Throwable) {
            // wird unten bei den Dateien als beschädigt gemeldet
        }
        $migrator = new Migrator($this->store);
        $root = $this->store->rootDir();

        $writable = is_writable($root);
        $checks['data_dir_writable'] = ['ok' => $writable, 'level' => $writable ? 'ok' : 'error'];

        $newer = $this->safe(fn() => $migrator->dataSchemaIsNewer());
        // v3.12.0 — ein leeres Datenverzeichnis wartet auf den ersten Aufruf der Oberfläche (der
        // Gesundheitscheck legt es nicht mehr an, s. App); dort steht keine Migration aus
        // v3.13.0 — und das sagt die Antwort ausdrücklich (`data_initialized`), statt „?“ als Schema zu melden
        $pristine = (bool)$this->safe(fn() => $migrator->isPristine(), false);
        $pending = $this->safe(fn() => $pristine ? 0 : $migrator->pendingSteps(), 0);
        $checks['schema'] = match (true) {
            $newer !== null => ['ok' => false, 'level' => 'error', 'data_schema' => $newer, 'app_schema' => Migrator::SCHEMA_VERSION],
            $pending > 0    => ['ok' => false, 'level' => 'degraded', 'pending_steps' => $pending],
            default         => ['ok' => true, 'level' => 'ok'],
        };

        $corrupt = $this->corruptFiles($root);
        $checks['files'] = ['ok' => $corrupt === [], 'level' => $corrupt === [] ? 'ok' : 'error', 'corrupt' => $corrupt];

        $free = @disk_free_space($root);
        $checks['disk'] = match (true) {
            $free === false            => ['ok' => true, 'level' => 'ok', 'free_mb' => null],
            $free < 5 * 1024 * 1024    => ['ok' => false, 'level' => 'error', 'free_mb' => round($free / 1048576, 1)],
            $free < 50 * 1024 * 1024   => ['ok' => false, 'level' => 'degraded', 'free_mb' => round($free / 1048576, 1)],
            default                    => ['ok' => true, 'level' => 'ok', 'free_mb' => round($free / 1048576)],
        };

        $removed = $this->removeStaleTempFiles($root);
        $checks['temp_files'] = ['ok' => true, 'level' => 'ok', 'removed' => $removed];

        // v3.12.0 — ein Einspielen, das mittendrin endete (Abbruch, Speicher- oder Zeitlimit): Der Haushalt
        // kann aus alten und neuen Dateien bestehen. Gemeldet mit der Sicherung von vorher; zurück geht es
        // über „Sicherung wiederherstellen“ (POST /api/backup/snapshots/{name}/restore) oder erneutes Einspielen.
        $marker = $this->safe(fn() => $this->store->exists(BackupService::RESTORE_MARKER) ? $this->store->read(BackupService::RESTORE_MARKER, []) : null);
        $checks['restore'] = is_array($marker)
            ? ['ok' => false, 'level' => 'degraded', 'interrupted_at' => (string)($marker['started_at'] ?? ''), 'snapshot' => $marker['snapshot'] ?? null]
            : ['ok' => true, 'level' => 'ok'];

        // v3.15.1 (#142) — beschädigte Belege (AttachmentCheck): Sie fehlen in jeder neuen Sicherung. Nur die Größe und die
        // Funde der letzten Sicherung, kein Lesen aller Dateien; nie `error`, sonst startete ein Container neu, dem nichts fehlt
        $damaged = $this->safe(fn() => array_column((new AttachmentCheck($this->store))->damaged(), 'id'), []);
        $checks['attachments'] = $damaged === [] ? ['ok' => true, 'level' => 'ok'] : ['ok' => false, 'level' => 'degraded', 'damaged' => $damaged];

        $levels = array_column($checks, 'level');
        $status = in_array('error', $levels, true) ? 'error'
            : (in_array('degraded', $levels, true) ? 'degraded' : 'ok');

        return [
            'status'             => $status,
            'version'            => $version,
            // v3.13.0 — ein frisches Datenverzeichnis bekommt beim ersten Aufruf genau dieses Schema (initFresh,
            // ohne Migration); bis dahin stand hier „?“, und ein Monitor hielt es für beschädigt
            'schema_version'     => $pristine ? Migrator::SCHEMA_VERSION : (string)($meta['schema_version'] ?? '?'),
            // v3.13.0 (additiv) — false: noch nicht eingerichtet; der erste gewöhnliche Aufruf legt es an
            'data_initialized'   => !$pristine,
            'data_dir_writable'  => $writable,
            // Seit v2.6.0 die Zahl der ausstehenden Stufen (bisher 0/1).
            'migrations_pending' => (int)$pending,
            // Migrator schreibt `created_at` bei initFresh oder `migrated_at`
            // bei einer Migration; beide markieren denselben Punkt (Datenstand
            // ist auf der aktuellen Schema-Version).
            'data_initialized_at' => isset($meta['created_at'])
                ? (string)$meta['created_at']
                : (isset($meta['migrated_at']) ? (string)$meta['migrated_at'] : null),
            'php_version'        => PHP_VERSION,
            'timezone'           => date_default_timezone_get(),
            'last_ingest'        => $this->lastIngest(),
            // v3.13.0 (K2d) — additiv und bewusst nicht unter `checks`: Werte einer älteren Version, die die Schreibwege
            // heute abweisen, mit Anzahl und Art (`date_range`, `setting` …). Die App rechnet ohne sie weiter; der Status
            // bleibt deshalb, wie er ist (kein `degraded`, kein 503), und der HEALTHCHECK im Container kippt nicht.
            // Die Liste mit Topf und Kennung steht in der Diagnose.
            'data_issues'        => $pristine || !$withIssues ? ['count' => 0, 'kinds' => new \stdClass()]
                                    : $this->safe(fn() => (new DataIssues($this->store))->summary(), ['count' => 0, 'kinds' => new \stdClass()]),
            'checks'             => $checks,
        ];
    }

    /** Minimalform für nicht angemeldete Aufrufer bei aktiver Anmeldung. */
    public function minimal(): array
    {
        $full = $this->run(false);
        return ['status' => $full['status'], 'version' => $full['version']];
    }

    private function safe(callable $fn, mixed $fallback = null): mixed
    {
        try { return $fn(); } catch (\Throwable) { return $fallback; }
    }

    /**
     * Alle Datentöpfe auf gültiges JSON prüfen. Liest die Rohdatei, nicht
     * über JsonStore::read(): Das würde bei jedem Healthcheck eine
     * Quarantäne-Kopie anlegen wollen.
     *
     * @return string[] relative Pfade beschädigter Dateien
     */
    private function corruptFiles(string $root): array
    {
        $bad = [];
        $files = array_merge(glob($root . '/*.json') ?: [], glob($root . '/*/*.json') ?: []);
        foreach ($files as $path) {
            $rel = substr($path, strlen($root) + 1);
            if (str_starts_with($rel, 'backups/')) continue;
            // v3.14.0 (N1006, Paket B1) — gemerkte Rechenergebnisse sind kein Datentopf (ResultCache, darf fehlen)
            if (str_starts_with($rel, \Energietracker\Storage\ResultCache::DIR . '/')) continue;
            if (in_array($rel, self::FOREIGN_FILES, true)) continue;
            $raw = @file_get_contents($path);
            if ($raw === false) { $bad[] = $rel; continue; }
            if (trim($raw) === '') continue;
            json_decode($raw);
            if (json_last_error() !== JSON_ERROR_NONE) $bad[] = $rel;
        }
        sort($bad);
        return $bad;
    }

    /**
     * v2.6.0 — Temp-Dateien eines abgebrochenen Schreibvorgangs
     * (`<datei>.tmp.<hex>`) entfernen, sobald sie älter als eine Stunde sind.
     * Sie enthalten vollständige Datensätze und würden sonst liegen bleiben.
     *
     * @return int Anzahl entfernter Dateien
     */
    private function removeStaleTempFiles(string $root): int
    {
        $n = 0;
        $files = array_merge(glob($root . '/*.tmp.*') ?: [], glob($root . '/*/*.tmp.*') ?: []);
        foreach ($files as $path) {
            $age = time() - (int)@filemtime($path);
            if ($age > self::TEMP_MAX_AGE && @unlink($path)) $n++;
        }
        return $n;
    }

    /**
     * Letzte Home-Assistant-Übermittlung je Zähler (Ablesungen mit
     * `source: "ingest"`, ältere mit der Notiz „Home Assistant").
     *
     * @return array<string,string> meter_id → Datum
     */
    private function lastIngest(): array
    {
        $out = [];
        foreach (Utilities::keys() as $u) {
            if (!Utilities::isCumulative($u)) continue;
            $list = $this->safe(fn() => $this->store->read("$u/readings.json", []), []);
            if (!is_array($list)) continue;
            foreach ($list as $r) {
                if (!is_array($r)) continue;
                $isIngest = ($r['source'] ?? null) === 'ingest' || ($r['note'] ?? null) === 'Home Assistant';
                if (!$isIngest) continue;
                // v3.13.0 (K2d) — nur Text oder Zahl: `(string)` auf eine Liste aus einer älteren Version ist eine Warnung (500)
                $id = is_scalar($r['meter_id'] ?? null) ? (string)$r['meter_id'] : '';
                $d  = is_string($r['date'] ?? null) ? $r['date'] : '';
                if ($id !== '' && $d > ($out[$id] ?? '')) $out[$id] = $d;
            }
        }
        ksort($out);
        return $out;
    }
}
