<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1033) — Kein Testserver überlebt seinen Lauf, auch nicht der eines Tests mit eigenem `proc_open`
 * ({@see ServerWatch}). Bis v3.14.0 räumte nur HttpServerTestCase bei einem Abbruch auf; die übrigen Tests (Anmeldung,
 * Erststart, Sprache je Gerät, nachgebaute Dienste) ließen ihren `php -S` stehen.
 */
#[CoversNothing]
final class ServerWatchTest extends TestCase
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
        if ($this->foreignDir !== '' && is_dir($this->foreignDir)) exec('rm -rf ' . escapeshellarg($this->foreignDir));
        if ($this->note !== '') @unlink($this->note);
        parent::tearDown();
    }

    private static function alive(int $pid): bool
    {
        if (function_exists('posix_kill')) return posix_kill($pid, 0);
        exec('kill -0 ' . $pid . ' 2>/dev/null', $out, $exit);
        return $exit === 0;
    }

    /** Ohne pcntl gibt es keine Wache für Signale. In der CI ist das ein Fehler, sonst wird der Test übersprungen. */
    public static function requirePcntl(): void
    {
        if (function_exists('pcntl_signal')) return;
        if (getenv('CI') === 'true') self::fail('pcntl fehlt in der CI: Die Wache für abgebrochene Läufe bliebe ungeprüft');
        self::markTestSkipped('pcntl fehlt');
    }

    /** Jeder Test, der selbst einen Server startet (`proc_open` mit `-S`), meldet ihn bei der Wache an. */
    public function testEveryTestThatStartsAServerRegistersIt(): void
    {
        $root = dirname(__DIR__, 3);
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/tests/unit", \FilesystemIterator::SKIP_DOTS));
        $starters = [];
        $missing = [];
        foreach ($it as $f) {
            if ($f->getExtension() !== 'php') continue;
            $src = (string)file_get_contents($f->getPathname());
            if (!preg_match('/proc_open\(\s*\[[^\]]*\'-S\'/s', $src)) continue;
            $rel = substr($f->getPathname(), strlen($root) + 1);
            $starters[] = $rel;
            if (!str_contains($src, 'ServerWatch::add(')) $missing[] = $rel;
        }
        self::assertGreaterThanOrEqual(10, count($starters), 'die Suche findet die Tests mit eigenem Server');
        self::assertSame([], $missing, 'Server ohne Wache: ServerWatch::add($proc) nach proc_open');
    }

    /**
     * Dasselbe für die Node-Suiten: Jeder `spawn('php', ['-S', …])` meldet seinen Server bei guardServer
     * (tests/server-guard.mjs) an, sonst überlebt er eine abgebrochene Suite.
     */
    public function testEveryNodeSuiteThatStartsAServerGuardsIt(): void
    {
        $root = dirname(__DIR__, 3);
        $suites = 0;
        $missing = [];
        foreach (glob("$root/tests/*.mjs") ?: [] as $f) {
            $src = (string)file_get_contents($f);
            $spawns = preg_match_all("/spawn\\('php', \\['-S'/", $src);
            if ($spawns === 0) continue;
            $suites++;
            $guarded = preg_match_all('/^\s*guardServer\(\w+\);/m', $src);
            $imports = str_contains($src, "import { guardServer } from './server-guard.mjs';");
            if ($guarded < $spawns || !$imports) $missing[] = basename($f) . " ($spawns Server, $guarded angemeldet)";
        }
        self::assertGreaterThanOrEqual(15, $suites, 'die Suche findet die Suiten mit eigenem Server');
        self::assertSame([], $missing, 'Server ohne guardServer(proc) nach spawn');
    }

    /** @return array<string, array{string, ?int}> Art des Endes → Signal an Node (null: die Suite endet selbst) */
    public static function nodeEnds(): array
    {
        return ['SIGTERM von außen' => ['warten', 15], 'Strg+C' => ['warten', 2], 'Ausnahme in der Suite' => ['ausnahme', null]];
    }

    /** Eine Node-Suite, die abbricht oder abgebrochen wird, nimmt ihren angemeldeten Server mit (tests/server-guard.mjs). */
    #[\PHPUnit\Framework\Attributes\DataProvider('nodeEnds')]
    public function testANodeSuiteTakesItsServerAlong(string $mode, ?int $signal): void
    {
        exec('command -v node', $o, $exit);
        if ($exit !== 0) self::markTestSkipped('node fehlt');
        $root = dirname(__DIR__, 3);
        $this->note = sys_get_temp_dir() . '/et-node-guard-note-' . bin2hex(random_bytes(6));
        $this->child = proc_open(['node', "$root/tests/fixtures/test-server-abort/node-guard.mjs", $mode],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes, $root, array_merge(getenv(), ['ET_TEST_SERVER_NOTE' => $this->note]));
        for ($i = 0; $i < 200 && !is_file($this->note); $i++) usleep(50_000);
        self::assertFileExists($this->note, 'die Vorlage hat ihren Server gestartet');
        usleep(100_000);
        [$pid, $dir] = array_pad(explode("\n", (string)file_get_contents($this->note)), 2, '');
        $this->foreignServer = (int)$pid;
        $this->foreignDir = str_starts_with($dir, sys_get_temp_dir()) && str_contains($dir, 'et-node-guard-') ? $dir : '';
        self::assertGreaterThan(0, $this->foreignServer);
        if ($signal !== null) {
            self::assertTrue(self::alive($this->foreignServer), 'der Server der Vorlage läuft');
            proc_terminate($this->child, $signal);
        }
        for ($i = 0; $i < 100 && proc_get_status($this->child)['running']; $i++) usleep(50_000);
        self::assertFalse(proc_get_status($this->child)['running'], 'die Suite endet');
        for ($i = 0; $i < 60 && self::alive($this->foreignServer); $i++) usleep(50_000);
        self::assertFalse(self::alive($this->foreignServer), "$mode: der Server läuft nicht weiter");
    }

    /** Ein abgebrochener Lauf (SIGTERM an PHPUnit) nimmt den Server eines Tests ohne HttpServerTestCase mit. */
    public function testAnAbortedRunTakesAServerOfItsOwnAlong(): void
    {
        self::requirePcntl();
        $root = dirname(__DIR__, 3);
        $this->note = sys_get_temp_dir() . '/et-own-server-note-' . bin2hex(random_bytes(6));
        $this->child = proc_open(
            [PHP_BINARY, "$root/vendor/bin/phpunit", '--no-coverage', '--do-not-cache-result', '--colors=never',
             "$root/tests/fixtures/test-server-abort/WaitsWithOwnServerTest.php"],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes, $root, array_merge(getenv(), ['ET_TEST_SERVER_NOTE' => $this->note])
        );
        self::assertIsResource($this->child);
        for ($i = 0; $i < 300 && !is_file($this->note); $i++) usleep(100_000);
        self::assertFileExists($this->note, 'die Vorlage hat ihren Server gestartet');
        usleep(100_000);
        [$pid, $dir] = array_pad(explode("\n", (string)file_get_contents($this->note)), 2, '');
        $this->foreignServer = (int)$pid;
        $this->foreignDir = str_starts_with($dir, sys_get_temp_dir() . '/et-own-server-') ? $dir : '';
        self::assertGreaterThan(0, $this->foreignServer);
        self::assertTrue(self::alive($this->foreignServer), 'der Server der Vorlage läuft');
        self::assertDirectoryExists($dir);

        proc_terminate($this->child, 15);
        for ($i = 0; $i < 100 && proc_get_status($this->child)['running']; $i++) usleep(100_000);
        self::assertFalse(proc_get_status($this->child)['running'], 'der abgebrochene Lauf endet');
        for ($i = 0; $i < 50 && self::alive($this->foreignServer); $i++) usleep(100_000);
        self::assertFalse(self::alive($this->foreignServer), 'sein Server läuft nicht weiter');
        clearstatcache();   // den Ordner hat ein anderer Prozess entfernt
        self::assertDirectoryDoesNotExist($dir, 'der angemeldete Ordner ist weg');
    }
}
