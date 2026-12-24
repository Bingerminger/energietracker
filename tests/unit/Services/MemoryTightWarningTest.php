<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\DiagnosticsService;
use Energietracker\Storage\MemoryPeak;
use Energietracker\Storage\ResultCache;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B-64) — Warnung der Diagnose bei knappem `memory_limit`: gemessen, nicht geschätzt. Erreicht die höchste
 * Spitze einer Anfrage der letzten Tage (MemoryPeak, v3.14.0) drei Viertel der heutigen Grenze, steht `memory_tight`
 * in `GET /api/diagnostics` (sonst null), und die Diagnose zeigt eine Warnung. Eine angehobene Grenze beendet sie, ohne
 * Grenze (`-1`) und ohne Messung gibt es keine. Die Schwelle in der Doku hängt an der Konstante.
 */
#[CoversClass(MemoryPeak::class)]
#[CoversClass(DiagnosticsService::class)]
final class MemoryTightWarningTest extends ServiceTestCase
{
    public function testTheRuleAtTheThreshold(): void
    {
        $peak = fn(float $mb) => ['peak_mb' => $mb];
        self::assertSame(0.75, MemoryPeak::WARN_SHARE);
        self::assertNull(MemoryPeak::tight($peak(95.9), '128M'), '74,9 %');
        self::assertSame(['peak_mb' => 96.0, 'limit_mb' => 128.0, 'share_pct' => 75, 'warn_pct' => 75], MemoryPeak::tight($peak(96.0), '128M'));
        self::assertSame(98, MemoryPeak::tight($peak(126.0), '128M')['share_pct']);
        self::assertNull(MemoryPeak::tight($peak(126.0), '768M'), 'angehobene Grenze beendet die Warnung');
        self::assertNull(MemoryPeak::tight($peak(500.0), '-1'), 'ohne Grenze');
        self::assertNull(MemoryPeak::tight(null, '128M'), 'ohne Messung');
        self::assertSame(1024.0, MemoryPeak::tight($peak(900.0), '1G')['limit_mb']);
    }

    public function testTheDiagnosticsCarryItFromTheMeasuredPeak(): void
    {
        $dir = $this->dataDir . '/' . ResultCache::DIR;
        @mkdir($dir, 0755, true);
        file_put_contents("$dir/" . MemoryPeak::FILE, json_encode([date('Y-m-d') => ['peak' => 104857600, 'used' => 90000000, 'limit' => '128M']]));
        $diag = fn(string $limit) => (new DiagnosticsService($this->store, $this->settings, null, null, $limit))->run();
        self::assertSame(['peak_mb' => 100.0, 'limit_mb' => 128.0, 'share_pct' => 78, 'warn_pct' => 75], $diag('128M')['memory_tight']);
        self::assertNull($diag('256M')['memory_tight']);
        self::assertSame(100.0, $diag('256M')['memory_peak']['peak_mb'], 'die Zeile mit der Zahl bleibt');
    }

    public function testDocsAndCatalogNameTheThresholdOfTheCode(): void
    {
        $root = dirname(__DIR__, 3);
        $pct = (int)round(MemoryPeak::WARN_SHARE * 100) . ' %';
        foreach (['docs/entwicklung/messung-grosse-daten.md', 'docs/en/entwicklung/messung-grosse-daten.md'] as $rel) {
            $md = (string)file_get_contents("$root/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: memory-tight -->(.*?)<!-- \/doc-claim -->/u', $md, $m), $rel);
            self::assertSame($pct, $m[1], $rel);
        }
        foreach (['docs/betrieb/installation.md', 'docs/en/betrieb/installation.md'] as $rel) {
            self::assertStringContainsString(str_replace(' %', ' %', $pct), str_replace("\n", ' ', (string)file_get_contents("$root/$rel")), $rel);
        }
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $text = (string)(json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true)['settings']['diag']['memoryTight'] ?? '');
            foreach (['{peak}', '{limit}', '{pct}', '`memory_limit`'] as $p) self::assertStringContainsString($p, $text, "$lang $p");
        }
    }
}
