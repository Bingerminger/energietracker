<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Storage\JsonStore;
use Energietracker\Storage\Migrator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v1.9.1 — Frisch-Install-Erkennung.
 *
 * Ein komplett leeres Datenverzeichnis (echter Erststart, z. B. frischer
 * Docker-Container) muss per `initFresh()` angelegt werden, NICHT per
 * `migrate()` (das ohne Altdaten keine Grundtöpfe anlegte). `isPristine()`
 * unterscheidet die Fälle.
 *
 * v3.14.0 (Onboarding O1) — `initFresh()` legt keine Standard-Zähler mehr an (bis v3.13 je kumulativer Art einen
 * „Hauptzähler“, auch für Arten, die das Haus nicht hat). Der Test hieß bis dahin
 * `testInitFreshCreatesDefaultMetersAndIsNoLongerPristine` und verlangte je einen Zähler für Gas, Strom und Wasser;
 * er verlangt jetzt leere Zählertöpfe für jede Art. Dass die Töpfe da sind, bleibt wichtig: Daran erkennt
 * isPristine(), dass der Erststart gelaufen ist.
 *
 * Eigener Temp-Store statt ServiceTestCase, weil hier gerade der
 * uninitialisierte Zustand getestet wird.
 */
#[CoversClass(Migrator::class)]
final class PristineInitTest extends TestCase
{
    private string $dir;
    private JsonStore $store;

    protected function setUp(): void
    {
        $tmp = sys_get_temp_dir() . '/et-pristine-' . bin2hex(random_bytes(6));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
        $this->store = new JsonStore($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (\Energietracker\Config\Utilities::keys() as $u) {
            @array_map('unlink', glob("$this->dir/$u/*") ?: []);
            @rmdir("$this->dir/$u");
        }
        @array_map('unlink', glob("$this->dir/*") ?: []);
        @rmdir($this->dir);
    }

    public function testEmptyDirIsPristine(): void
    {
        $m = new Migrator($this->store);
        self::assertTrue($m->isPristine());
    }

    public function testDirWithMetaIsNotPristine(): void
    {
        $this->store->write('meta.json', ['schema_version' => '1.0.0']);
        self::assertFalse((new Migrator($this->store))->isPristine());
    }

    public function testDirWithV09FileIsNotPristine(): void
    {
        $this->store->write('gas.json', []);
        self::assertFalse((new Migrator($this->store))->isPristine());
    }

    public function testDirWithUtilityMetersIsNotPristine(): void
    {
        $this->store->write('strom/meters.json', []);
        self::assertFalse((new Migrator($this->store))->isPristine());
    }

    public function testInitFreshCreatesEmptyMeterPotsAndIsNoLongerPristine(): void
    {
        $m = new Migrator($this->store);
        self::assertTrue($m->isPristine());
        $m->initFresh();

        self::assertFalse($m->isPristine());
        self::assertTrue($m->isAlreadyMigrated());
        // v3.14.0 — jede Art mit leerem Zählertopf, keine ungefragten Zähler
        foreach (\Energietracker\Config\Utilities::keys() as $u) {
            self::assertTrue($this->store->exists("$u/meters.json"), "$u: Zählertopf fehlt");
            self::assertSame([], $this->store->read("$u/meters.json", null), "$u: kein Zähler nach dem Erststart");
        }
    }
}
