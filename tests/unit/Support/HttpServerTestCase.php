<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * v3.1.0 — Tests über HTTP gegen einen echten PHP-Server (`php -S` mit
 * router.php) auf einem freien Port und einem eigenen Datenverzeichnis.
 * Für Kopfzeilen, Statuscodes und Zugriffsregeln, die ein Service-Test nicht
 * sieht.
 */
abstract class HttpServerTestCase extends TestCase
{
    /** @var resource|null */
    private $proc = null;
    protected string $base = '';
    protected string $dataDir = '';
    /** Fehlerausgabe des Servers, neben (nicht in) dem Datenordner: ein leerer Ordner bleibt leer */
    private string $serverLog = '';
    /** @var array<string,string> v3.12.0 — zusätzliche `-d`-Werte des Testservers (etwa display_errors=1 wie `php -S` von Hand) */
    protected array $serverIni = [];
    /** v3.13.0 — Wartezeit von request() in Sekunden (der Selbsttest der Diagnose wartet kürzer) */
    protected int $requestTimeout = 20;
    /** @var array<string,string> v3.14.0 (Paket E) — Umgebung, mit der der Testserver gestartet ist (für Tests der Vorgaben) */
    protected array $serverEnv = [];
    /**
     * v3.14.0 (Onboarding O1) — Der Erststart legt keine Zähler mehr an. Die Tests über HTTP laufen weiter gegen den
     * Haushalt, den er bis v3.13 anlegte (je kumulativer Art ein Hauptzähler `m_<art>_default`, DefaultMeters): nach dem
     * ersten Aufruf ausdrücklich angelegt. Tests der Einrichtung und des Erststarts schalten das ab.
     */
    protected bool $defaultMeters = true;

    /**
     * @param array<string,mixed> $settings Inhalt von settings.json
     * @param array<string,string> $env      zusätzliche Umgebungsvariablen (ET_AUTH …)
     */
    /**
     * @param bool $firstCall v3.12.0 — nach der Bereitschaftsprobe einmal die Einstellungen abrufen wie
     *        der erste Aufruf der Oberfläche: Der Gesundheitscheck allein legt ein leeres
     *        Datenverzeichnis nicht mehr an. false lässt es leer (Tests des Erststarts).
     */
    protected function startServer(array $settings = ['language' => 'de'], array $env = [], bool $firstCall = true): void
    {
        // v3.14.0 — ein zweiter Start im selben Test (etwa über einen Helfer „neues Haus“) beendet zuerst den Server davor
        $this->stopServer();
        $root = dirname(__DIR__, 3);
        $this->dataDir = sys_get_temp_dir() . '/et-http-' . bin2hex(random_bytes(4));
        mkdir($this->dataDir, 0755, true);
        file_put_contents($this->dataDir . '/settings.json', json_encode($settings));
        $port = TestPorts::free();
        $this->base = "http://127.0.0.1:$port";
        // v3.14.0 (Paket E, E6) — ab Werk ohne Wetterabruf: Kein Testserver fragt Open-Meteo, auch wenn die Runde ohne
        // die Variable läuft. Ein Test kann sie über $env anders setzen; den Weg nach außen prüfen Tests im eigenen
        // Prozess mit einem Transport (new WeatherService($transport)).
        $all = array_merge(getenv(), ['ET_DATA_DIR' => $this->dataDir, 'ET_LOG_DEST' => 'null', 'ET_WEATHER' => 'off'], $env);
        foreach (['ET_AUTH', 'ET_ADMIN_PASSWORD_HASH', 'ET_ALLOWED_HOSTS', 'ET_DEBUG', 'ET_TRUSTED_PROXIES',
                  'ET_PROXY_USER_HEADER', 'ET_LOCK_WAIT_S', 'ET_CA_FILE', 'ET_MCP', 'ET_CACHE'] as $k) {   // v3.14.0 (B1): ET_CACHE
            if (!array_key_exists($k, $env)) unset($all[$k]);
        }
        $this->serverEnv = $all;
        // v3.4.0 — Größengrenzen wie im Docker-Image (docker/php.ini), damit die
        // Grenzen der App greifen und nicht die des Entwicklungs-PHP (8 MB)
        // v3.13.0 — Diagnose für eine ausbleibende Antwort: Eine Rechenschleife bricht nach 12 s Rechenzeit
        // mit Datei und Zeile im Protokoll ab, eine lange C-Funktion spätestens nach 12 + 2 s (harte
        // Grenze von PHP), beides vor der Wartezeit von request(); wartet der Server (Sperre, Netz),
        // schreibt er auf SIGUSR1 seinen Stack (Test-Router vor router.php)
        $ini = ['-d', 'max_execution_time=12'];
        foreach ($this->serverIni as $k => $v) array_push($ini, '-d', "$k=$v");
        $this->proc = proc_open(
            [PHP_BINARY, '-d', 'post_max_size=256M', '-d', 'display_errors=0', '-d', 'display_startup_errors=0',
             ...$ini, '-S', "127.0.0.1:$port", 'tests/fixtures/test-router.php'],
            // Fehlerausgabe in eine Datei: bleibt eine Antwort aus (Status 0), zeigt request() sie an
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $this->serverLog = $this->dataDir . '.log', 'a']],
            $pipes, $root, $all
        );
        self::watch($this->proc, $this->dataDir, $this->serverLog);
        for ($i = 0; $i < 100; $i++) {
            if (@file_get_contents($this->base . '/api/health') !== false) {
                if ($firstCall) @file_get_contents($this->base . '/api/settings', false, stream_context_create(['http' => ['ignore_errors' => true]]));
                // v3.14.0 (O1) — erst nach dem Erststart (sonst gälte das Verzeichnis nicht mehr als neu)
                if ($firstCall && $this->defaultMeters && is_file($this->dataDir . '/meta.json')) DefaultMeters::seedDir($this->dataDir);
                return;
            }
            usleep(50_000);
        }
        self::fail('Testserver startet nicht');
    }

    /**
     * v3.14.0 — Beendet den laufenden Testserver und räumt Datenordner und Protokoll weg, auch mitten im Test.
     * startServer() ruft es zuerst: Bis dahin überschrieb ein zweiter Start im selben Test nur die Merker, der erste
     * Server lief nach dem Ende von PHPUnit weiter. Er hielt dabei offen, was er geerbt hatte: die Ausgabe des Laufs
     * (ein `phpunit | tail` endete nie) und die Sperrdatei von tools/phpunit-parallel.php.
     */
    protected function stopServer(): void
    {
        if (is_resource($this->proc)) { proc_terminate($this->proc); proc_close($this->proc); }
        $this->proc = null;
        if ($this->dataDir !== '') exec('rm -rf ' . escapeshellarg($this->dataDir));
        if ($this->serverLog !== '') @unlink($this->serverLog);
    }

    /** v3.14.0 — Prozessnummer des laufenden Testservers, 0 ohne Server */
    protected function serverPid(): int
    {
        return is_resource($this->proc) ? (int)(proc_get_status($this->proc)['pid'] ?? 0) : 0;
    }

    /** @var list<array{0:resource, 1:string, 2:string}> v3.14.0 — gestartete Testserver dieses Prozesses mit Datenordner und Protokoll */
    private static array $started = [];
    /** v3.14.0 — der Prozess, der die Wache eingerichtet hat (ein abgespaltener Prozess beendet keine fremden Server) */
    private static int $watcher = 0;

    /**
     * v3.14.0 — Wache für das Ende ohne tearDown(): Bricht der Lauf ab (SIGTERM, SIGINT, SIGHUP, ein fataler Fehler,
     * exit), beendet der Prozess seine noch laufenden Testserver selbst. Ein Signal, das der Lauf ignoriert geerbt hat
     * (Start im Hintergrund, nohup), bleibt ignoriert. Gegen SIGKILL hilft nichts: Dann bleibt der Server stehen.
     *
     * @param resource $proc
     */
    private static function watch($proc, string $dataDir, string $log): void
    {
        self::$started = array_values(array_filter(self::$started, static fn(array $s): bool => is_resource($s[0])));
        self::$started[] = [$proc, $dataDir, $log];
        if (self::$watcher === getmypid()) return;
        self::$watcher = (int)getmypid();
        register_shutdown_function(static fn() => self::stopStartedServers());
        if (!function_exists('pcntl_async_signals') || !function_exists('pcntl_signal') || !function_exists('pcntl_signal_get_handler')) return;
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
            if (pcntl_signal_get_handler($signal) !== SIG_DFL) continue;
            // restart_syscalls = false: Sonst liefe eine wartende Anfrage erst zu Ende (bis zu requestTimeout)
            pcntl_signal($signal, static function (int $signal): void {
                self::stopStartedServers();
                // danach endet der Prozess, wie er ohne die Wache geendet wäre: am Signal
                pcntl_signal($signal, SIG_DFL);
                if (function_exists('posix_kill')) posix_kill((int)getmypid(), $signal);
                exit(128 + $signal);
            }, false);
        }
    }

    private static function stopStartedServers(): void
    {
        if (self::$watcher !== getmypid()) return;
        foreach (self::$started as [$proc, $dataDir, $log]) {
            if (!is_resource($proc)) continue;
            proc_terminate($proc);
            proc_close($proc);
            if ($dataDir !== '') exec('rm -rf ' . escapeshellarg($dataDir));
            if ($log !== '') @unlink($log);
        }
        self::$started = [];
    }

    protected function tearDown(): void
    {
        if (is_resource($this->proc)) { proc_terminate($this->proc); proc_close($this->proc); }
        if ($this->dataDir !== '') exec('rm -rf ' . escapeshellarg($this->dataDir));
        if ($this->serverLog !== '') @unlink($this->serverLog);
        parent::tearDown();
    }

    /**
     * @param list<string> $headers
     * @return array{status:int, headers:array<string,string>, body:string}
     */
    protected function request(string $method, string $path, array $headers = [], ?string $body = null): array
    {
        $ctx = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body ?? '',
            'ignore_errors' => true, 'timeout' => $this->requestTimeout,
        ]]);
        $raw = @file_get_contents($this->base . $path, false, $ctx);
        $status = 0; $out = [];
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) { $status = (int)$m[1]; $out = []; continue; }
            [$k, $v] = array_pad(explode(':', $h, 2), 2, '');
            $out[strtolower(trim($k))] = trim($v);
        }
        // v3.12.0 — keine Antwort: Zustand des Servers und Ende seines Protokolls in die Meldung des Tests
        // (McpReadEndpointTest bekam in der CI selten Status 0 bei get_contracts, ohne erkennbaren Grund)
        if ($status === 0 && $raw === false) {
            $err = (string)(error_get_last()['message'] ?? '-');
            $st = is_resource($this->proc) ? proc_get_status($this->proc) : [];
            // v3.13.0 — wo der Server steckt: erst der Zustand aus /proc (Linux; rechnet oder wartet er,
            // welche Dateien des Datenordners hält er offen), dann sein PHP-Stack auf SIGUSR1
            $where = $this->serverWhereabouts((int)($st['pid'] ?? 0), !empty($st['running']));
            $log = $this->serverLog !== '' ? @file_get_contents($this->serverLog) : false;
            $raw = sprintf("[keine Antwort auf %s %s] Server läuft: %s, Signal: %s, Exit: %s, Fehler: %s%s\nProtokoll (Ende):\n%s",
                $method, $path, var_export($st['running'] ?? null, true), (string)($st['termsig'] ?? '-'),
                (string)($st['exitcode'] ?? '-'), $err, $where,
                $log === false ? '(keins)' : substr($log, -4000));
        }
        return ['status' => $status, 'headers' => $out, 'body' => (string)$raw];
    }

    /**
     * v3.13.0 — Zustand des hängenden Testservers für die Meldung: unter Linux Zustand und Wartestelle
     * des Kernels und die offenen Dateien im Datenordner (etwa eine Sperrdatei). Danach SIGUSR1: Der
     * Server schreibt seinen PHP-Stack ins Protokoll (tests/fixtures/test-router.php), request() hängt es an.
     * Die Reihenfolge zählt: Das Signal unterbricht ein blockierendes flock().
     */
    private function serverWhereabouts(int $pid, bool $running): string
    {
        if ($pid <= 0 || !$running) return '';
        $out = '';
        if (is_readable("/proc/$pid/status")) {
            preg_match('/^State:\s*(.+)$/m', (string)@file_get_contents("/proc/$pid/status"), $m);
            $wchan = trim((string)@file_get_contents("/proc/$pid/wchan"));
            $files = [];
            foreach (@scandir("/proc/$pid/fd") ?: [] as $fd) {
                $t = @readlink("/proc/$pid/fd/$fd");
                if (is_string($t) && str_starts_with($t, $this->dataDir . '/')) $files[] = substr($t, strlen($this->dataDir) + 1);
            }
            $out .= sprintf(', Zustand: %s, wartet in: %s, offen im Datenordner: %s',
                $m[1] ?? '-', $wchan !== '' && $wchan !== '0' ? $wchan : '-', $files !== [] ? implode(' ', $files) : '-');
        }
        if (function_exists('posix_kill') && defined('SIGUSR1') && $this->serverLog !== '') {
            @posix_kill($pid, SIGUSR1);
            for ($i = 0; $i < 30 && !str_contains((string)@file_get_contents($this->serverLog), 'ET-TRACE'); $i++) usleep(100_000);
            if (!str_contains((string)@file_get_contents($this->serverLog), 'ET-TRACE')) $out .= ', Stack: keiner (Signal ohne Antwort)';
        } else {
            $out .= ', Stack: keiner (ohne pcntl/posix)';
        }
        return $out;
    }

    /** v3.13.0 — Ende des Serverprotokolls für Meldungen von Tests (etwa „Maximum execution time … on line …“) */
    protected function serverLogTail(int $bytes = 3000): string
    {
        $log = $this->serverLog !== '' ? @file_get_contents($this->serverLog) : false;
        return $log === false ? '(kein Protokoll)' : "Protokoll (Ende):\n" . substr($log, -$bytes);
    }

    /** @return mixed `data` einer JSON-Antwort */
    protected function json(string $method, string $path, mixed $payload = null, array $headers = []): mixed
    {
        $h = array_merge($payload !== null ? ['Content-Type: application/json'] : [], $headers);
        $r = $this->request($method, $path, $h, $payload !== null ? json_encode($payload) : null);
        $d = json_decode($r['body'], true);
        return is_array($d) && array_key_exists('data', $d) ? $d['data'] : $d;
    }
}
