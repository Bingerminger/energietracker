<?php
declare(strict_types=1);

namespace Energietracker\Tests\Fixtures\TestIsolation;

use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Vorlage für tests/unit/Support/TestIsolationTest.php, läuft nach LeavesStateBehindTest: Nach dem Ende
 * jener Klasse ist ihr Zwischenspeicher wieder auf dem Vorgabewert.
 */
final class NextClassStartsCleanTest extends TestCase
{
    public function testTheCacheOfTheClassBeforeIsGone(): void
    {
        self::assertTrue(Witness::$ran, 'LeavesStateBehindTest lief vorher');
        self::assertSame([], LeavesStateBehindTest::$cache, 'der Zwischenspeicher der vorigen Klasse ist leer');
    }
}
