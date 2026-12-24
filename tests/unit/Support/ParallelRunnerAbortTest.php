<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1033) — Abbruch des parallelen Läufers (tools/phpunit-parallel.php), als Test im Repo.
 *
 * Der Läufer startet eine Vorlage, die einen Testserver hochfährt und wartet (tests/fixtures/test-server-abort).
 * - SIGTERM: Der Läufer beendet seine PHPUnit-Prozesse, diese ihre Testserver; der Block der Ports ist danach frei.
 * - SIGKILL: Der Läufer kann nichts mehr tun, seine Prozesse laufen weiter. Der Block ist trotzdem sofort frei: Seit
 *   v3.15.0 erbt kein gestarteter Prozess die Sperre (close-on-exec). Bis v3.14.0 hielt ein überlebender Testserver sie,
 *   bis jemand ihn fand.
 * Laufen schon alle Blöcke (andere Läufe auf demselben Rechner), wird der Test übersprungen.
 */
#[CoversNothing]
final class ParallelRunnerAbortTest extends TestCase
{
    /** @var resource|null */
    private $runner = null;
    private string $note = '';
    private string $out = '';
    /** @var list<int> Prozesse, die der Test am Ende sicher beendet (Server, PHPUnit-Prozess der Vorlage) */
    private array $kill = [];

    protected function tearDown(): void
    {
        if (is_resource($this->runner)) { proc_terminate($this->runner, 9); proc_close($this->runner); }
        foreach ($this->kill as $pid) if ($pid > 0 && self::alive($pid)) exec('kill -9 ' . $pid);
        foreach ([$this->note, $this->out] as $f) if ($f !== '') @unlink($f);
        parent::tearDown();
    }

    private static function alive(int $pid): bool
    {
        if (function_exists('posix_kill')) return posix_kill($pid, 0);
        exec('kill -0 ' . $pid . ' 2>/dev/null', $o, $exit);
        return $exit === 0;
    }

    private static function lockFile(int $block): string
    {
        return sys_get_temp_dir() . "/et-phpunit-parallel-$block.lock";
    }

    /** Inhalt der Sperrdatei, wenn jemand den Block hält; null, wenn er frei ist. */
    private static function heldBy(int $block): ?string
    {
        $h = fopen(self::lockFile($block), 'ce');
        if ($h === false) return null;
        if (flock($h, LOCK_EX | LOCK_NB)) { flock($h, LOCK_UN); fclose($h); return null; }
        fclose($h);
        return trim((string)@file_get_contents(self::lockFile($block)));
    }

    /** @return array{0:int, 1:int, 2:int, 3:string} Prozessnummer des Läufers, sein Block, Server und Ordner der Vorlage */
    private function startRunner(): array
    {
        ServerWatchTest::requirePcntl();
        $root = dirname(__DIR__, 3);
        $this->note = sys_get_temp_dir() . '/et-runner-note-' . bin2hex(random_bytes(6));
        $this->out = $this->note . '.out';
        $this->runner = proc_open(
            [PHP_BINARY, "$root/tools/phpunit-parallel.php", '-j', '1', '--', "$root/tests/fixtures/test-server-abort/WaitsWithAServerTest.php"],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $this->out, 'w'], 2 => ['file', $this->out, 'a']],
            $pipes, $root, array_merge(getenv(), ['ET_TEST_SERVER_NOTE' => $this->note])
        );
        self::assertIsResource($this->runner);
        $pid = (int)proc_get_status($this->runner)['pid'];
        for ($i = 0; $i < 600 && !is_file($this->note) && proc_get_status($this->runner)['running']; $i++) usleep(100_000);
        if (!is_file($this->note)) {
            $st = proc_get_status($this->runner);
            $log = (string)@file_get_contents($this->out);
            if (!$st['running'] && $st['exitcode'] === 2 && str_contains($log, 'Läufe gleichzeitig')) self::markTestSkipped('alle Blöcke belegt');
            self::fail("die Vorlage startet nicht: $log");
        }
        usleep(100_000);
        [$server, $dir] = array_pad(explode("\n", (string)file_get_contents($this->note)), 2, '');
        $this->kill[] = (int)$server;
        $block = -1;
        for ($k = 0; $k < 5; $k++) if (str_starts_with((string)@file_get_contents(self::lockFile($k)), "$pid ")) $block = $k;
        self::assertGreaterThanOrEqual(0, $block, 'der Läufer nennt sich in der Sperrdatei seines Blocks');
        self::assertTrue(self::alive((int)$server), 'der Server der Vorlage läuft');
        return [$pid, $block, (int)$server, $dir];
    }

    public function testSigtermEndsTheRunnerItsProcessesAndTheirServers(): void
    {
        [$pid, $block, $server, $dir] = $this->startRunner();
        self::assertStringStartsWith("$pid ", (string)self::heldBy($block), 'der Block ist belegt, solange der Läufer läuft');

        proc_terminate($this->runner, 15);
        for ($i = 0; $i < 150 && proc_get_status($this->runner)['running']; $i++) usleep(100_000);
        $st = proc_get_status($this->runner);
        self::assertFalse($st['running'], 'der Läufer endet');
        self::assertSame(143, $st['exitcode'], 'am Signal (128 + 15)');
        for ($i = 0; $i < 50 && self::alive($server); $i++) usleep(100_000);
        self::assertFalse(self::alive($server), 'der Testserver der Vorlage läuft nicht weiter');
        clearstatcache();
        self::assertDirectoryDoesNotExist($dir, 'sein Datenordner ist weg');
        $held = self::heldBy($block);
        self::assertTrue($held === null || !str_starts_with($held, "$pid "), "der Block ist frei (oder von einem anderen Lauf): $held");
        self::assertStringContainsString('Abgebrochen (Signal 15)', (string)file_get_contents($this->out));
    }

    public function testAfterSigkillTheBlockIsFreeAlthoughItsProcessesStillRun(): void
    {
        [$pid, $block, $server] = $this->startRunner();
        exec('ps -o ppid= -p ' . $server, $pp);
        $phpunit = (int)trim((string)($pp[0] ?? '0'));
        $this->kill[] = $phpunit;
        self::assertGreaterThan(1, $phpunit, 'der PHPUnit-Prozess der Vorlage');

        proc_terminate($this->runner, 9);
        for ($i = 0; $i < 50 && proc_get_status($this->runner)['running']; $i++) usleep(100_000);
        self::assertFalse(proc_get_status($this->runner)['running'], 'der Läufer ist weg');
        self::assertTrue(self::alive($server), 'sein Testserver läuft weiter (der Läufer konnte nichts mehr tun)');
        $held = self::heldBy($block);
        self::assertTrue($held === null || !str_starts_with($held, "$pid "), "der Block ist trotzdem frei: kein Prozess erbt die Sperre ($held)");

        // aufräumen wie ein Abbruch von Hand: SIGTERM an den PHPUnit-Prozess, er nimmt seinen Server mit
        exec('kill -TERM ' . $phpunit);
        for ($i = 0; $i < 100 && self::alive($server); $i++) usleep(100_000);
        self::assertFalse(self::alive($server), 'mit dem PHPUnit-Prozess endet sein Server');
    }
}
