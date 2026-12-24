<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\DiagnosticsService;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use Energietracker\Storage\MemoryPeak;
use Energietracker\Tests\Support\TestPorts;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket B1, Bau-7) — Die Spitze einer Anfrage wird auch dann festgehalten, wenn sie am Speicher scheitert
 * (Fehler 500): gegen einen echten `php -S` mit `memory_limit=24M` (tests/fixtures/memory-peak-request.php). Danach
 * nennt die Diagnose sie als eine Zeile (`memory_peak`). Auf der Kommandozeile (Tests, Werkzeuge) misst die App nicht.
 */
final class MemoryPeakEndpointTest extends TestCase
{
    /** @var resource|null */
    private $server = null;
    private string $dir = '';
    private string $base = '';

    protected function setUp(): void
    {
        $tmp = sys_get_temp_dir() . '/et-peak-http-' . bin2hex(random_bytes(5));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
        (new \Energietracker\Storage\Migrator(new JsonStore($this->dir)))->initFresh();
        $port = TestPorts::free();
        $this->base = "http://127.0.0.1:$port";
        $env = getenv();
        unset($env['PHP_CLI_SERVER_WORKERS'], $env['ET_DEBUG']);
        $env['ET_DATA_DIR'] = $this->dir;
        $env['ET_LOG_DEST'] = 'null';
        $this->server = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'memory_limit=24M', '-S', "127.0.0.1:$port",
            dirname(__DIR__, 2) . '/fixtures/memory-peak-request.php'],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, dirname(__DIR__, 2) . '/fixtures', $env);
        \Energietracker\Tests\Support\ServerWatch::add($this->server);   // v3.15.0 — endet auch bei einem Abbruch
        for ($i = 0; $i < 100; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($fp) { fclose($fp); return; }
            usleep(50_000);
        }
        self::fail('Testserver startet nicht');
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) { proc_terminate($this->server); proc_close($this->server); }
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function get(string $mode): int
    {
        @file_get_contents($this->base . '/?mode=' . $mode, false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 20]]));
        foreach ($http_response_header ?? [] as $h) if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) return (int)$m[1];
        return 0;
    }

    /** Der Tag, unter dem der Server zuletzt gemessen hat (seine Zeitzone, nicht die des Testprozesses). */
    private function serverDay(): string
    {
        $days = json_decode((string)@file_get_contents($this->dir . '/cache/' . MemoryPeak::FILE), true);
        self::assertIsArray($days, 'jede Anfrage misst');
        return (string)array_key_last($days);
    }

    public function testThePeakOfARequestThatRanOutOfMemoryIsKept(): void
    {
        self::assertSame(200, $this->get('small'));
        $small = MemoryPeak::highest($this->dir, $this->serverDay());
        self::assertNotNull($small, 'jede Anfrage misst');
        self::assertSame(24.0, $small['limit_mb']);
        self::assertSame(500, $this->get('oom'), 'am Speicher gescheitert');
        $peak = MemoryPeak::highest($this->dir, $this->serverDay());
        self::assertNotNull($peak);
        self::assertGreaterThanOrEqual(24.0 * 0.9, $peak['peak_mb'], 'die Spitze des Abbruchs, nicht die der kleinen Anfrage');
        self::assertGreaterThan($small['peak_mb'], $peak['peak_mb']);
        self::assertSame(200, $this->get('small'));
        self::assertSame($peak, MemoryPeak::highest($this->dir, $this->serverDay()), 'eine kleinere Anfrage danach ändert nichts');

        // die Diagnose nennt sie (in der Zeitzone des Servers, wie dort)
        $tz = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        try {
            $store = new JsonStore($this->dir);
            $diag = (new DiagnosticsService($store, new SettingsService($store)))->run();
            self::assertSame(MemoryPeak::highest($this->dir), $diag['memory_peak']);
            self::assertSame($peak['peak_mb'], $diag['memory_peak']['peak_mb'] ?? null);
        } finally {
            date_default_timezone_set($tz);
        }
    }

    /** Auf der Kommandozeile (Tests, Werkzeuge, dieser Prozess) legt die App keine Messung an. */
    public function testOnTheCommandLineNothingIsMeasured(): void
    {
        // eine App auf der Kommandozeile (der Prozess aus ResultCacheProcessTest)
        $p = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/fixtures/result-cache-runner.php', $this->dir, 'gas', 'm_gas_default'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['ET_LOG_DEST' => 'null'] + getenv());
        $out = stream_get_contents($pipes[1]);
        proc_close($p);
        self::assertStringContainsString('"kwh"', (string)$out, 'die App lief');
        self::assertFileDoesNotExist($this->dir . '/cache/' . MemoryPeak::FILE);
    }
}
