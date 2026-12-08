<?php
declare(strict_types=1);

namespace Energietracker\Tests\Storage;

use Energietracker\Storage\MemoryPeak;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket B1, Bau-7, W2-6) — die höchste Speicherspitze einer Anfrage der letzten sieben Tage, gespeichert in
 * `data/cache/memory-peak.dat` (MemoryPeak::FILE), geschrieben nur bei einem neuen Höchstwert des Tages.
 */
#[CoversClass(MemoryPeak::class)]
final class MemoryPeakTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/et-peak-' . bin2hex(random_bytes(5));
        mkdir($this->dir, 0755, true);
        file_put_contents($this->dir . '/meta.json', '{"schema_version":"1.8.0"}');   // ein eingerichteter Datenordner
    }

    /** In einen schreibgeschützten Datenordner schreibt die Messung nichts, auch nicht in eine vorhandene Datei. */
    public function testAReadOnlyDataDirectoryIsNotWritten(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) self::markTestSkipped('als root greift der Schreibschutz nicht');
        MemoryPeak::record($this->dir, '2026-11-20', 10 * self::MB, 8 * self::MB, '128M');
        $file = $this->dir . '/cache/' . MemoryPeak::FILE;
        $before = (string)file_get_contents($file);
        chmod($this->dir, 0555);
        try {
            MemoryPeak::record($this->dir, '2026-11-20', 50 * self::MB, 40 * self::MB, '128M');
        } finally {
            chmod($this->dir, 0755);
        }
        self::assertSame($before, (string)file_get_contents($file));
    }

    /** Ein Datenordner ohne meta.json (vor dem ersten Start) bleibt leer, auch wenn eine Anfrage misst. */
    public function testAnEmptyDataDirectoryStaysEmpty(): void
    {
        $empty = $this->dir . '/leer';
        mkdir($empty);
        MemoryPeak::record($empty, '2026-11-20', 10 * self::MB, 8 * self::MB);
        self::assertSame(['.', '..'], scandir($empty));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private const MB = 1048576;

    public function testTheHighestPeakOfTheLastSevenDaysCounts(): void
    {
        self::assertNull(MemoryPeak::highest($this->dir, '2026-11-20'), 'noch nichts gemessen');
        MemoryPeak::record($this->dir, '2026-11-13', 120 * self::MB, 100 * self::MB, '128M');   // acht Tage vor dem 20.
        MemoryPeak::record($this->dir, '2026-11-14', 90 * self::MB, 70 * self::MB, '128M');
        MemoryPeak::record($this->dir, '2026-11-20', 60 * self::MB, 50 * self::MB, '128M');
        $file = $this->dir . '/cache/' . MemoryPeak::FILE;
        $mtime = filemtime($file);
        $size = filesize($file);
        MemoryPeak::record($this->dir, '2026-11-20', 40 * self::MB, 30 * self::MB, '128M');   // kleiner: nichts geschrieben
        clearstatcache();
        self::assertSame([$mtime, $size], [filemtime($file), filesize($file)]);
        self::assertSame(60 * self::MB, json_decode((string)file_get_contents($file), true)['2026-11-20']['peak'], 'die größere Spitze des Tages bleibt');
        self::assertSame(['peak_mb' => 90.0, 'used_mb' => 70.0, 'limit_mb' => 128.0, 'day' => '2026-11-14', 'days' => 7],
            MemoryPeak::highest($this->dir, '2026-11-20'), 'der 13. liegt außerhalb der sieben Tage');
        self::assertSame(['2026-11-14', '2026-11-20'], array_keys(json_decode((string)file_get_contents($file), true)), 'älter als sieben Tage: geräumt');
        MemoryPeak::record($this->dir, '2026-11-21', 95 * self::MB, 80 * self::MB, '-1');
        self::assertSame(['peak_mb' => 95.0, 'used_mb' => 80.0, 'limit_mb' => null, 'day' => '2026-11-21', 'days' => 7],
            MemoryPeak::highest($this->dir, '2026-11-21'), 'ohne Grenze');
        // ein Tag vor den sieben in der Datei (etwa geschrieben, bevor eine Woche lang keine Anfrage kam): zählt nicht
        $days = json_decode((string)file_get_contents($file), true);
        $days['2026-11-01'] = ['peak' => 500 * self::MB, 'used' => 400 * self::MB, 'limit' => '1G'];
        file_put_contents($file, json_encode($days));
        self::assertSame('2026-11-21', MemoryPeak::highest($this->dir, '2026-11-21')['day']);
    }

    public function testAnUnreadableFileIsLikeNoMeasurement(): void
    {
        mkdir($this->dir . '/cache');
        file_put_contents($this->dir . '/cache/' . MemoryPeak::FILE, '{kaputt');
        self::assertNull(MemoryPeak::highest($this->dir, '2026-11-20'));
        MemoryPeak::record($this->dir, '2026-11-20', 10 * self::MB, 8 * self::MB);
        self::assertSame(10.0, MemoryPeak::highest($this->dir, '2026-11-20')['peak_mb']);
        // der Ordner lässt sich nicht anlegen: still
        $other = $this->dir . '/datei';
        file_put_contents($other, 'x');
        MemoryPeak::record($other, '2026-11-20');
        self::assertNull(MemoryPeak::highest($other, '2026-11-20'));
    }

    public function testTheLimitIsReadLikePhpDoes(): void
    {
        self::assertSame([134217728, 524288, 2147483648, 1000, null, null, null],
            [MemoryPeak::bytes('128M'), MemoryPeak::bytes('512k'), MemoryPeak::bytes('2G'), MemoryPeak::bytes('1000'), MemoryPeak::bytes('-1'),
             MemoryPeak::bytes(''), MemoryPeak::bytes('viel')]);
    }
}
