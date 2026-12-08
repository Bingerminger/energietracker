<?php
declare(strict_types=1);

namespace Energietracker\Tests\Storage;

use Energietracker\Storage\JsonStore;
use Energietracker\Storage\ResultCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — ResultCache::stand(), die Kennung des Stands für den ETag von GET /api/summary: Eben geänderte Eingaben
 * (innerhalb von SETTLE_SECONDS) geben keine Kennung, sonst hätten zwei Änderungen in derselben Sekunde mit gleicher Größe
 * denselben ETag, und der Browser bekäme 304 mit der Antwort von vorher. Später eine Kennung, die sich mit jeder Änderung
 * der Daten ändert. Die Uhr ist injiziert, der Test hängt nicht an der Last der Maschine. Sie geht nach der Uhr der Dateien
 * (wie ResultCacheTest::fileClockOffset): Unter libfaketime ohne stat (tools/zeitreise.sh) lägen sonst alle Dateien weit
 * zurück, und „eben geschrieben“ gäbe schon einen Stand (rot an jedem Stichtag, 02.12.2026).
 */
#[CoversClass(ResultCache::class)]
final class ResultCacheStandTest extends TestCase
{
    private string $dir;
    private string $code;
    private string|false $envCache = false;
    /** Abstand der Uhr der Dateien zur Uhr von PHP (sonst 0, unter einer verstellten Uhr weit davon). */
    private float $fileClock = 0.0;

    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . '/et-stand-' . bin2hex(random_bytes(5));
        mkdir("$base/data/gas", 0755, true);
        mkdir("$base/code/src/Services", 0755, true);
        mkdir("$base/code/public/locales", 0755, true);
        $this->dir = (realpath($base) ?: $base) . '/data';
        $this->code = (realpath($base) ?: $base) . '/code';
        file_put_contents("$this->code/src/Services/X.php", "<?php // eins\n");
        file_put_contents("$this->code/public/locales/de.json", '{"a":"b"}');
        file_put_contents("$this->code/VERSION", "3.14.0\n");
        (new JsonStore($this->dir))->write('settings.json', ['language' => 'de']);
        clearstatcache();
        $this->fileClock = (float)filemtime("$this->dir/settings.json") - time();
        $this->envCache = getenv('ET_CACHE');
        putenv('ET_CACHE');
    }

    protected function tearDown(): void
    {
        putenv($this->envCache === false ? 'ET_CACHE' : 'ET_CACHE=' . $this->envCache);
        exec('rm -rf ' . escapeshellarg(dirname($this->dir)));
    }

    /** Eine Anfrage, deren Uhr `$ahead` Sekunden nach jetzt steht (in der Zeit der Dateien). */
    private function cache(float $ahead): ResultCache
    {
        $shift = $this->fileClock + $ahead;
        return new ResultCache(new JsonStore($this->dir), $this->code, static fn(): float => microtime(true) + $shift);
    }

    public function testJustChangedGivesNoStandLaterOneThatFollowsTheData(): void
    {
        self::assertNull($this->cache(0.0)->stand(), 'eben geschrieben: kein Stand (kein ETag)');
        $a = $this->cache(ResultCache::SETTLE_SECONDS + 3)->stand();
        self::assertIsString($a, 'alt genug: eine Kennung');
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $a);
        self::assertSame($a, $this->cache(ResultCache::SETTLE_SECONDS + 3)->stand(), 'nichts geändert: dieselbe Kennung');

        (new JsonStore($this->dir))->write('gas/readings.json', [['id' => 'r1', 'date' => '2026-01-01', 'counter' => 1.5]]);
        self::assertNull($this->cache(0.0)->stand(), 'nach dem Schreiben sofort: kein Stand');
        $b = $this->cache(ResultCache::SETTLE_SECONDS + 3)->stand();
        self::assertIsString($b);
        self::assertNotSame($a, $b, 'neue Daten: neue Kennung');
    }

    public function testSwitchedOffNoStand(): void
    {
        putenv('ET_CACHE=off');
        self::assertNull($this->cache(ResultCache::SETTLE_SECONDS + 3)->stand());
    }
}
