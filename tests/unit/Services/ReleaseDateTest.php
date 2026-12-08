<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Das Datum der aktuellen Version steht überall gleich: Kopf des CHANGELOG (DE und EN), Zeile der Version in
 * der Roadmap (DE und EN) und „erschienen am“ in der Planung. Wandert das Release, wandern alle Stellen mit (3.14.0 stand
 * nach einer Verschiebung noch mit dem alten Plantermin in der Planung).
 */
#[CoversNothing]
final class ReleaseDateTest extends TestCase
{
    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    private static function read(string $rel): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
    }

    public function testTheCurrentReleaseHasOneDateEverywhere(): void
    {
        $v = trim(self::read('VERSION'));
        $q = preg_quote($v, '/');
        self::assertSame(1, preg_match("/^## \\[$q\\] — (\\d{4}-\\d{2}-\\d{2}) — /m", self::read('CHANGELOG.md'), $de), 'CHANGELOG.md');
        $date = $de[1];
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        self::assertSame(1, preg_match("/^## \\[$q\\] — (\\d{4}-\\d{2}-\\d{2}) — /m", self::read('CHANGELOG.en.md'), $en), 'CHANGELOG.en.md');
        self::assertSame($date, $en[1], 'CHANGELOG.en.md');
        $deDate = sprintf('%02d.%02d.%04d', $d, $m, $y);
        $enDate = sprintf('%d %s %04d', $d, self::MONTHS[$m - 1], $y);
        self::assertSame(1, preg_match("/^\\| v$q \\| ([^|]+) \\|/m", self::read('roadmap.md'), $r), 'roadmap.md');
        self::assertSame($deDate, trim($r[1]), 'roadmap.md');
        self::assertSame(1, preg_match("/^\\| v$q \\| ([^|]+) \\|/m", self::read('roadmap.en.md'), $r), 'roadmap.en.md');
        self::assertSame($enDate, trim($r[1]), 'roadmap.en.md');
        if (preg_match("/^### v$q — .*\\(erschienen am ([0-9.]+)\\)/m", self::read('roadmap-planung.md'), $p)) {
            self::assertSame($deDate, $p[1], 'roadmap-planung.md');
        }
    }
}
