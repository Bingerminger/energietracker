<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

/**
 * v3.15.0 (N1033) — Wache für Prozesse, die ein Test selbst startet (Testserver mit `php -S`, Helfer).
 *
 * Bis v3.14.0 stand sie nur in {@see HttpServerTestCase}. Tests mit eigenem `proc_open` (Anmeldung, Erststart, Sprache
 * je Gerät, nachgebautes Home Assistant …) beendeten ihren Server nur in tearDown(); brach der Lauf ab (SIGTERM, Strg+C,
 * ein fataler Fehler), lief der Server weiter. Wer einen Prozess startet, meldet ihn hier an: Endet der PHPUnit-Prozess
 * auf einem dieser Wege, beendet er die noch laufenden Prozesse selbst und räumt ihre Ordner und Dateien weg. Ein
 * Signal, das der Lauf ignoriert geerbt hat (Start im Hintergrund, nohup), bleibt ignoriert. Gegen SIGKILL hilft nichts.
 */
final class ServerWatch
{
    /** @var list<array{0:resource, 1:list<string>}> gestartete Prozesse dieses PHPUnit-Prozesses mit ihren Pfaden */
    private static array $started = [];
    /** der Prozess, der die Wache eingerichtet hat (ein abgespaltener Prozess beendet keine fremden Server) */
    private static int $watcher = 0;

    /**
     * @param resource|false $proc  Ergebnis von proc_open()
     * @param string ...$paths       Ordner und Dateien, die mit dem Prozess verschwinden (Datenordner, Protokoll)
     */
    public static function add($proc, string ...$paths): void
    {
        if (!is_resource($proc)) return;
        self::$started = array_values(array_filter(self::$started, static fn(array $s): bool => is_resource($s[0])));
        self::$started[] = [$proc, array_values(array_filter($paths, static fn(string $p): bool => $p !== ''))];
        if (self::$watcher === getmypid()) return;
        self::$watcher = (int)getmypid();
        register_shutdown_function(static fn() => self::stopAll());
        if (!function_exists('pcntl_async_signals') || !function_exists('pcntl_signal') || !function_exists('pcntl_signal_get_handler')) return;
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
            if (pcntl_signal_get_handler($signal) !== SIG_DFL) continue;
            // restart_syscalls = false: Sonst liefe eine wartende Anfrage erst zu Ende (bis zu ihrer Wartezeit)
            pcntl_signal($signal, static function (int $signal): void {
                self::stopAll();
                // danach endet der Prozess, wie er ohne die Wache geendet wäre: am Signal
                pcntl_signal($signal, SIG_DFL);
                if (function_exists('posix_kill')) posix_kill((int)getmypid(), $signal);
                exit(128 + $signal);
            }, false);
        }
    }

    /** Beendet alle angemeldeten, noch laufenden Prozesse dieses PHPUnit-Prozesses und räumt ihre Pfade weg. */
    public static function stopAll(): void
    {
        if (self::$watcher !== getmypid()) return;
        foreach (self::$started as [$proc, $paths]) {
            if (!is_resource($proc)) continue;
            proc_terminate($proc);
            proc_close($proc);
            foreach ($paths as $p) is_dir($p) ? exec('rm -rf ' . escapeshellarg($p)) : @unlink($p);
        }
        self::$started = [];
    }
}
