<?php
declare(strict_types=1);

namespace Energietracker\Tests\Fixtures\TestIsolation;

use Energietracker\Storage\JsonStore;
use Energietracker\Storage\Migrator;
use Energietracker\Support\FieldRules;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Vorlage für tests/unit/Support/TestIsolationTest.php, nicht Teil der Runde (liegt außerhalb von
 * tests/unit). Läuft dort in einem eigenen PHPUnit-Prozess mit der Konfiguration der Runde.
 *
 * Der erste Test hinterlässt, was eine Anfrage nie überlebt: eine Sicht im statischen Merker von FieldRules, einen
 * Zyklus, den nur der Zyklensammler freigibt, und einen Zwischenspeicher der Klasse. Der zweite verlangt, dass er wie
 * eine neue Anfrage beginnt; nur der Zwischenspeicher der Klasse bleibt, solange die Klasse läuft.
 */
final class LeavesStateBehindTest extends TestCase
{
    /** Zwischenspeicher der Klasse, wie ihn manche Testklassen für Beispielhaushalte halten. */
    public static array $cache = [];

    public function testLeavesAViewACycleAndACacheBehind(): void
    {
        $dir = sys_get_temp_dir() . '/et-isolation-' . bin2hex(random_bytes(6));
        mkdir($dir, 0755, true);
        $store = new JsonStore(realpath($dir) ?: $dir);
        (new Migrator($store))->initFresh();
        $store->write('strom/meters.json', [['id' => 'm_strom', 'name' => 'Test', 'devices' => []]]);
        FieldRules::view($store, 'strom/meters.json', 'meters');
        self::assertCount(1, self::views(), 'die Sicht ist gemerkt');

        $cycle = new \stdClass();
        $cycle->self = $cycle;
        $cycle->payload = str_repeat('x', 1 << 20);
        Witness::$cycle = \WeakReference::create($cycle);
        unset($cycle);
        // assertTrue statt assertNotNull: Ein Fehler soll nicht ein Megabyte Nutzlast ausgeben
        self::assertTrue(Witness::$cycle->get() !== null, 'der Zyklus lebt, bis ihn der Zyklensammler holt');

        self::$cache = ['haushalt' => str_repeat('y', 1 << 10)];
        Witness::$ran = true;

        foreach (glob("$dir/*/*") ?: [] as $f) @unlink($f);
        foreach (glob("$dir/*") ?: [] as $f) is_dir($f) ? @rmdir($f) : @unlink($f);
        @rmdir($dir);
    }

    #[Depends('testLeavesAViewACycleAndACacheBehind')]
    public function testTheNextTestStartsLikeAFreshRequest(): void
    {
        self::assertSame([], self::views(), 'FieldRules hat die Sichten des vorigen Tests vergessen');
        self::assertTrue(Witness::$cycle !== null && Witness::$cycle->get() === null, 'der Zyklus des vorigen Tests ist freigegeben');
        self::assertNotSame([], self::$cache, 'innerhalb der Klasse bleibt ihr Zwischenspeicher');
    }

    /** @return array<string,mixed> der statische Merker von FieldRules */
    private static function views(): array
    {
        return (new \ReflectionProperty(FieldRules::class, 'views'))->getValue();
    }
}

/** Zeuge über die Klassen hinweg: keine Testklasse, also setzt die Erweiterung ihn nicht zurück. */
final class Witness
{
    public static ?\WeakReference $cycle = null;
    public static bool $ran = false;
}
