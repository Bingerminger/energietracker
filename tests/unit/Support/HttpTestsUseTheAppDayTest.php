<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (zr, L-ZR1) — Tests über HTTP nehmen Tag, Monat und Jahr „ab heute“ von HttpServerTestCase::appToday() bzw.
 * appYear(), nie von der Uhr des Testprozesses. Der rechnet in der Zeitzone seiner php.ini (meist UTC), der Testserver in
 * der Zeitzone der App (Europe/Berlin): Zwischen Mitternacht und 01:00 (im Sommer 02:00) liegen beide einen Tag auseinander.
 * Die Zeitreise läuft mittags und sah das nur zu Silvester (Para14aEndpointTest) und an den Grenzen des Fensters
 * „neues Jahr ohne neuen Preis“ (NewYearPriceEndpointTest am 01.12. und 01.02.); in der CI kippt so ein Test nachts.
 * Erlaubt bleiben Zeitpunkte (`time()`, `date('c')`) und Rechnungen von festen Tagen aus.
 */
#[CoversNothing]
final class HttpTestsUseTheAppDayTest extends TestCase
{
    /** Kalendertag aus der Uhr des Testprozesses */
    private const PATTERNS = [
        'date() ohne Zeitstempel'  => '/\bdate\(\s*([\'"])[^\'"]*[YymndjDlNSwzWFMtLo][^\'"]*\1\s*\)/',
        'strtotime() ab jetzt'     => '/\bstrtotime\(\s*([\'"])\s*(?:[+-]|\$\w+\s+(?:day|week|month|year)|(?:now|today|tomorrow|yesterday|midnight)\b)[^\'"]*\1\s*\)/i',
        'DateTime für jetzt'       => '/new\s+\\\\?DateTime(?:Immutable)?\(\s*(?:\)|([\'"])(?:now|today)\1)/i',
    ];

    public function testHttpTestsTakeTheDayOfTheApp(): void
    {
        $root = dirname(__DIR__);
        $files = 0;
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!$f instanceof \SplFileInfo || $f->getExtension() !== 'php') continue;
            $src = (string)file_get_contents($f->getPathname());
            if (!preg_match('/\bextends\s+HttpServerTestCase\b/', $src)) continue;
            $files++;
            foreach (explode("\n", $src) as $i => $line) {
                foreach (self::PATTERNS as $what => $re) {
                    if (preg_match($re, $line) === 1) $found[] = substr($f->getPathname(), strlen($root) + 1) . ':' . ($i + 1) . " ($what): " . trim($line);
                }
            }
        }
        self::assertGreaterThan(50, $files, 'die Tests über HTTP gefunden');
        self::assertSame([], $found, "Den Tag der App über appToday() bzw. appYear() (HttpServerTestCase) nehmen:\n" . implode("\n", $found));
    }

    /** Die Muster greifen (sonst prüfte der Test oben nichts) und lassen Zeitpunkte und Rechnungen von festen Tagen zu. */
    public function testThePatternsFindTheDayOfTheTestProcess(): void
    {
        $bad = ["date('Y-m-d')", "date('Y')", 'date("Y-m-01")', "date('Y-m-d', strtotime('+5 days'))", 'strtotime("$n days")',
            "strtotime('-1 day')", "strtotime('today')", 'new \DateTimeImmutable()', "new \\DateTimeImmutable('now', new \\DateTimeZone('Europe/Berlin'))"];
        $ok = ["date('c')", "date('c', time() - 60)", 'date(\'Y-m-d\', $t)', 'strtotime("$start +$i months")', "strtotime('2025-03-12T00:00:00+01:00')",
            '$this->appToday(-1)', 'strtotime((string)$m[\'at\'])', 'time() + 3600', "strtotime('2021-01-01 +3 days')"];
        $hit = fn(string $s): bool => array_filter(self::PATTERNS, fn(string $re): bool => preg_match($re, $s) === 1) !== [];
        foreach ($bad as $s) self::assertTrue($hit($s), "erkannt: $s");
        foreach ($ok as $s) self::assertFalse($hit($s), "erlaubt: $s");
    }
}
