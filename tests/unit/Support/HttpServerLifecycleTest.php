<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Kein Testserver überlebt seinen Lauf ({@see HttpServerTestCase}).
 *
 * Zwei Wege ließen bis dahin einen `php -S` stehen:
 * - Ein Test startete zweimal (über einen Helfer). Der zweite Start überschrieb nur die Merker, der erste Server lief
 *   nach dem Ende von PHPUnit weiter, sein Datenordner blieb im Temp-Verzeichnis. Der verwaiste Server hielt offen,
 *   was er geerbt hatte: die Ausgabe des Laufs (`phpunit | tail` endete nie) und die Sperrdatei des parallelen Läufers.
 * - Der Lauf wurde abgebrochen (SIGTERM): tearDown() lief nicht mehr.
 */
#[CoversNothing]
final class HttpServerLifecycleTest extends HttpServerTestCase
{
    /** @var resource|null der eigene PHPUnit-Prozess des Abbruch-Tests */
    private $child = null;
    private int $foreignServer = 0;
    private string $foreignDir = '';
    private string $note = '';

    protected function tearDown(): void
    {
        if (is_resource($this->child)) { proc_terminate($this->child, 9); proc_close($this->child); }
        if ($this->foreignServer > 0 && self::alive($this->foreignServer)) exec('kill ' . $this->foreignServer);
        if ($this->foreignDir !== '' && is_dir($this->foreignDir)) exec('rm -rf ' . escapeshellarg($this->foreignDir) . ' ' . escapeshellarg($this->foreignDir . '.log'));
        if ($this->note !== '') @unlink($this->note);
        parent::tearDown();
    }

    private static function alive(int $pid): bool
    {
        if (function_exists('posix_kill')) return posix_kill($pid, 0);
        exec('kill -0 ' . $pid . ' 2>/dev/null', $out, $exit);
        return $exit === 0;
    }

    public function testASecondStartInOneTestStopsTheFirstServer(): void
    {
        $this->startServer();
        $first = $this->serverPid();
        $dir = $this->dataDir;
        self::assertGreaterThan(0, $first);
        self::assertTrue(self::alive($first), 'der erste Server läuft');
        self::assertDirectoryExists($dir);

        $this->startServer();
        self::assertNotSame($first, $this->serverPid(), 'ein neuer Server');
        self::assertNotSame($dir, $this->dataDir, 'mit eigenem Datenordner');
        self::assertFalse(self::alive($first), 'der erste Server ist beendet, nicht nur vergessen');
        clearstatcache();   // entfernt per `rm -rf`: PHP merkt sich sonst die Antwort von oben
        self::assertDirectoryDoesNotExist($dir, 'sein Datenordner ist weg');
        self::assertFileDoesNotExist($dir . '.log', 'sein Protokoll ebenso');
        self::assertSame(200, $this->request('GET', '/api/health')['status'], 'der zweite antwortet');

        $second = $this->serverPid();
        $this->stopServer();
        self::assertSame(0, $this->serverPid());
        self::assertFalse(self::alive($second), 'stopServer() beendet auch mitten im Test');
    }

    /** Ein abgebrochener Lauf (SIGTERM an PHPUnit) nimmt seinen Testserver und dessen Datenordner mit. */
    public function testAnAbortedRunTakesItsServerAlong(): void
    {
        ServerWatchTest::requirePcntl();   // v3.15.0 — in der CI Pflicht statt übersprungen
        $root = dirname(__DIR__, 3);
        $this->note = sys_get_temp_dir() . '/et-server-note-' . bin2hex(random_bytes(6));
        $this->child = proc_open(
            [PHP_BINARY, "$root/vendor/bin/phpunit", '--no-coverage', '--do-not-cache-result', '--colors=never',
             "$root/tests/fixtures/test-server-abort/WaitsWithAServerTest.php"],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes, $root, array_merge(getenv(), ['ET_TEST_SERVER_NOTE' => $this->note])
        );
        self::assertIsResource($this->child);
        for ($i = 0; $i < 300 && !is_file($this->note); $i++) usleep(100_000);
        self::assertFileExists($this->note, 'die Vorlage hat ihren Server gestartet');
        usleep(100_000);
        [$pid, $dir] = array_pad(explode("\n", (string)file_get_contents($this->note)), 2, '');
        $this->foreignServer = (int)$pid;
        $this->foreignDir = str_starts_with($dir, sys_get_temp_dir() . '/et-http-') ? $dir : '';
        self::assertGreaterThan(0, $this->foreignServer);
        self::assertTrue(self::alive($this->foreignServer), 'der Server der Vorlage läuft');
        self::assertDirectoryExists($dir);

        proc_terminate($this->child, 15);
        for ($i = 0; $i < 100 && proc_get_status($this->child)['running']; $i++) usleep(100_000);
        self::assertFalse(proc_get_status($this->child)['running'], 'der abgebrochene Lauf endet');
        for ($i = 0; $i < 50 && self::alive($this->foreignServer); $i++) usleep(100_000);
        self::assertFalse(self::alive($this->foreignServer), 'sein Testserver läuft nicht weiter');
        clearstatcache();   // den Ordner hat ein anderer Prozess entfernt: PHP merkt sich sonst die Antwort von oben
        self::assertDirectoryDoesNotExist($dir, 'der Datenordner ist weg');
    }

    /**
     * v3.15.0 (zr, L-ZR1) — appToday() ist der Tag des Servers (GET /api/rights nennt `today`), auch in der Zeitzone einer
     * anderen Installation. Die beiden Inseln liegen 25 Stunden auseinander: Der Tag des Testprozesses gleicht nie beiden,
     * ein appToday() aus der Uhr des Testprozesses fiele zu jeder Stunde auf.
     */
    public function testAppTodayIsTheDayOfTheServer(): void
    {
        $days = [];
        foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago', 'Europe/Berlin'] as $tz) {
            $this->startServer();
            // nach dem Erststart (er schreibt settings.json neu) wie in den Einstellungen
            self::assertSame($tz, $this->json('PATCH', '/api/settings', ['timezone' => $tz])['timezone'] ?? null, $this->serverLogTail());
            $days[$tz] = $this->json('GET', '/api/rights')['today'] ?? null;
            self::assertSame($days[$tz], $this->appToday(), $tz . ' ' . $this->serverLogTail());
            self::assertSame((int)substr((string)$days[$tz], 0, 4), $this->appYear(), $tz);
        }
        self::assertNotSame($days['Pacific/Kiritimati'], $days['Pacific/Pago_Pago'], 'der Server rechnet in der eingestellten Zone');
        self::assertSame(date('Y-m-d', (int)strtotime($this->appToday() . ' +3 days')), $this->appToday(3), 'verschoben um Kalendertage');
    }
}
