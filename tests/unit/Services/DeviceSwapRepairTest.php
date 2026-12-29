<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Services\BackupService;
use Energietracker\Services\I18nService;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use Energietracker\Storage\Migrator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#111) — Reparatur gespeicherter Daten: Ablesungen, die bis v3.14 nach einem nachträglich erfassten
 * Zählertausch beim alten Gerät blieben, bekommen beim Update das richtige (Migrator::repair, ohne Schemaschritt), mit
 * Sicherung davor. Ebenso beim Einspielen einer älteren Sicherung und in der Vorschau des Haushaltsimports.
 *
 * Bestand wie aus v3.14 nach „Ablesungen zuerst“ (erfundener Wasserzähler wie DeviceSwapAfterReadingsTest): alle
 * Stände tragen Gerät A, auch die nach dem Tausch am 08.06.2021. Am Tauschtag stehen der Endstand des alten (1.118)
 * und der Anfangsstand des neuen Zählers (0). Dazu ein Stand ohne Gerät und einer vor dem Einbau (kein Gerät am Tag):
 * beide bleiben, wie sie sind. Zu reparieren: 0 am 08.06., 01.07., 01.09. → Gerät B.
 */
#[CoversClass(Migrator::class)]
#[CoversClass(BackupService::class)]
#[RunClassInSeparateProcess]
final class DeviceSwapRepairTest extends TestCase
{
    private const METER = 'm_wasser_z111';

    private string $dir;
    /** @var list<App> */
    private array $apps = [];
    /** @var array<string,string|false> */
    private array $env = [];

    protected function setUp(): void
    {
        foreach (['ET_CACHE', 'ET_WEATHER', 'ET_LOG_DEST'] as $k) $this->env[$k] = getenv($k);
        putenv('ET_CACHE=off');
        putenv('ET_WEATHER=off');
        putenv('ET_LOG_DEST=null');
        $tmp = sys_get_temp_dir() . '/et-z111-' . bin2hex(random_bytes(5));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
    }

    protected function tearDown(): void
    {
        @chmod($this->dir, 0755);
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $this->apps = [];
        foreach ($this->env as $k => $v) putenv($v === false ? $k : "$k=$v");
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function app(): App
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $level = ob_get_level();
        try {
            $app = new App($this->dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
        return $this->apps[] = $app;
    }

    /** @return list<array<string,mixed>> Gerät A (2020 bis Tausch, 1.000 → 1.118) und B (ab Tausch, ab 0) */
    private static function devices(): array
    {
        return [
            ['id' => 'd_a', 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 1000.0, 'removed_on' => '2021-06-08',
             'final_counter' => 1118.0, 'reason' => null],
            ['id' => 'd_b', 'serial' => null, 'installed_on' => '2021-06-08', 'initial_counter' => 0.0, 'removed_on' => null,
             'final_counter' => null, 'reason' => null],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function meters(): array
    {
        return [['id' => self::METER, 'name' => 'Wasser', 'icon' => '', 'created_at' => '2020-01-01', 'active' => true, 'notes' => '',
                 'parent_meter_id' => null, 'meter_group_id' => null, 'external_id' => null, 'baseline_events' => [], 'devices' => self::devices()]];
    }

    /** @return list<array<string,mixed>> Stände wie aus v3.14 nach „Ablesungen zuerst“ (alle Gerät A) */
    private static function stale(): array
    {
        $rows = [['2019-06-01', 995, 'd_a'], ['2021-01-01', 1050, 'd_a'], ['2021-03-01', 1080, 'd_a'], ['2021-05-20', 1116, 'd_a'],
                 ['2021-06-08', 1118, 'd_a'], ['2021-06-08', 0, 'd_a'], ['2021-07-01', 5, 'd_a'], ['2021-09-01', 20, 'd_a'], ['2021-10-01', 24, null]];
        $out = [];
        foreach ($rows as $i => [$d, $c, $dev]) {
            $out[] = ['id' => sprintf('r_z111_%02d', $i), 'meter_id' => self::METER, 'date' => $d, 'counter' => (float)$c, 'price_cents' => null,
                      'note' => '', 'is_estimated' => false, 'is_future' => false] + ($dev !== null ? ['device_id' => $dev] : []);
        }
        return $out;
    }

    /** Datenordner wie eine Installation mit 3.14 (Schema 1.8.0, ohne Merker der Reparatur). */
    private function legacyInstall(array $readings, string $schema = Migrator::SCHEMA_VERSION): JsonStore
    {
        $store = new JsonStore($this->dir);
        (new Migrator($store))->initFresh();
        $store->write('wasser/meters.json', self::meters());
        $store->write('wasser/readings.json', $readings);
        $store->write('meta.json', ['schema_version' => $schema, 'created_at' => '2025-01-01T00:00:00+01:00']);
        return $store;
    }

    /** @return array<string,string|null> Kennung der Ablesung → Gerät (fehlt: null) */
    private function devicesById(): array
    {
        $rows = json_decode((string)file_get_contents($this->dir . '/wasser/readings.json'), true);
        return array_column(array_map(fn($r) => ['id' => $r['id'], 'd' => $r['device_id'] ?? null], $rows), 'd', 'id');
    }

    /** @return list<string> */
    private function snapshots(): array
    {
        return glob($this->dir . '/backups/*.json') ?: [];
    }

    private const REPAIRED = ['r_z111_00' => 'd_a', 'r_z111_01' => 'd_a', 'r_z111_02' => 'd_a', 'r_z111_03' => 'd_a', 'r_z111_04' => 'd_a',
                              'r_z111_05' => 'd_b', 'r_z111_06' => 'd_b', 'r_z111_07' => 'd_b', 'r_z111_08' => null];

    /**
     * Das Update repariert beim ersten Start: Sicherung vorher (Stand davor), danach die richtigen Geräte, keine Warnung,
     * der Rest des alten Zählers im Mai und Juni (von Hand wie DeviceSwapAfterReadingsTest: Mai 9,8, Juni 5,7 m³). Der
     * zweite Start schreibt nichts mehr und legt keine zweite Sicherung an.
     */
    public function testAnUpdateRepairsStoredReadingsOnceWithASnapshot(): void
    {
        $this->legacyInstall(self::stale());
        $app = $this->app();
        self::assertSame(self::REPAIRED, $this->devicesById());
        self::assertContains(Migrator::REPAIR_READING_DEVICES, $app->store->read('meta.json', [])['repairs'] ?? []);
        $snaps = $this->snapshots();
        self::assertCount(1, $snaps);
        self::assertStringStartsWith('pre-migration-' . Migrator::SCHEMA_VERSION . '_', basename($snaps[0]));
        $snap = json_decode((string)file_get_contents($snaps[0]), true);
        self::assertSame(['d_a'], array_values(array_unique(array_column($snap['utilities']['wasser']['readings'], 'device_id'))), 'die Sicherung hält den Stand davor');

        $meter = $app->meters->get('wasser', self::METER);
        $months = array_column($app->consumption->forMeter('wasser', $meter), 'm3', 'ym');
        self::assertEqualsWithDelta(9.813, (float)$months['2021-05'], 0.051);
        self::assertEqualsWithDelta(5.737, (float)$months['2021-06'], 0.051);
        self::assertSame([], $app->consumption->readingWarnings('wasser', $meter));

        $bytes = (string)file_get_contents($this->dir . '/wasser/readings.json');
        $meta = (string)file_get_contents($this->dir . '/meta.json');
        $this->app();
        self::assertCount(1, $this->snapshots(), 'keine zweite Sicherung');
        self::assertSame($bytes, (string)file_get_contents($this->dir . '/wasser/readings.json'));
        self::assertSame($meta, (string)file_get_contents($this->dir . '/meta.json'), 'der zweite Start schreibt nichts');
    }

    /** Nichts zu reparieren: keine Sicherung, die Ablesungen unberührt, nur der Merker (damit der Start nicht jedes Mal prüft). */
    public function testNothingToRepairNeedsNoSnapshotButIsMarked(): void
    {
        $aligned = self::stale();
        foreach ($aligned as &$r) if (isset($r['device_id'])) $r['device_id'] = self::REPAIRED[$r['id']];
        unset($r);
        $store = $this->legacyInstall($aligned);
        $bytes = (string)file_get_contents($this->dir . '/wasser/readings.json');
        self::assertTrue((new Migrator($store))->needsRepair());
        $calls = 0;
        self::assertNull((new Migrator($store))->runOnStartup(function (string $f) use (&$calls): string { $calls++; return 'x'; }));
        self::assertSame(0, $calls, 'keine Sicherung nötig');
        self::assertSame($bytes, (string)file_get_contents($this->dir . '/wasser/readings.json'));
        self::assertFalse((new Migrator($store))->needsRepair());
        self::assertSame([], $this->snapshots());
    }

    /** Älteres Schema: Die Migration repariert im selben Schritt; die Sicherung vor der Migration deckt beides ab. */
    public function testAMigrationRepairsInTheSameStep(): void
    {
        $store = $this->legacyInstall(self::stale(), '1.4.0');
        $i18n = new I18nService(dirname(__DIR__, 3) . '/public/locales', new SettingsService($store));
        $backups = new BackupService($store, $i18n);
        $calls = 0;
        $res = (new Migrator($store, $i18n))->runOnStartup(function (string $from) use ($backups, &$calls): string {
            $calls++;
            return $backups->saveSnapshot('pre-migration-' . $from . '_');
        });
        self::assertSame('migrated', $res['action']);
        self::assertSame([Migrator::REPAIR_READING_DEVICES => 3], $res['repaired']);
        self::assertSame(1, $calls, 'eine Sicherung');
        self::assertSame(self::REPAIRED, $this->devicesById());
        self::assertFalse((new Migrator($store))->needsRepair());
    }

    /**
     * Fehlender Stempel (meta.json weg, Daten da, keine Stufe offen): Der Start schreibt den Stempel ohne Merker; der
     * nächste Start repariert. Ein leeres Verzeichnis dagegen gilt als repariert (es gibt nichts).
     */
    public function testAMissingStampWithDataIsRepairedOnTheNextStart(): void
    {
        $store = $this->legacyInstall(self::stale());
        // Einstellungen mit den Merkern der Stufen 1.5.0 und 1.6.0, sonst sähe der Start eine Migration
        $store->write('settings.json', ['co2_strom_years' => [], 'gas_conversion_factors' => []]);
        unlink($this->dir . '/meta.json');
        self::assertFalse((new Migrator($store))->needsMigration());
        self::assertSame('fresh', (new Migrator($store))->runOnStartup()['action']);
        self::assertTrue((new Migrator($store))->needsRepair());
        $res = (new Migrator($store))->runOnStartup();
        self::assertSame('repaired', $res['action']);
        self::assertSame([Migrator::REPAIR_READING_DEVICES => 3], $res['repaired']);
        self::assertSame(self::REPAIRED, $this->devicesById());

        $empty = new JsonStore($this->dir . '/leer');
        @mkdir($this->dir . '/leer');
        (new Migrator($empty))->initFresh();
        self::assertFalse((new Migrator($empty))->needsRepair());
    }

    /** Daten einer neueren Version und ein nicht beschreibbares Verzeichnis fasst die Reparatur nicht an. */
    public function testNewerOrReadOnlyDataIsLeftAlone(): void
    {
        $store = $this->legacyInstall(self::stale(), '9.0.0');
        self::assertFalse((new Migrator($store))->needsRepair(), 'neuere Version');
        $store->write('meta.json', ['schema_version' => Migrator::SCHEMA_VERSION]);
        self::assertTrue((new Migrator($store))->needsRepair());
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) self::markTestSkipped('als root ist jedes Verzeichnis beschreibbar');
        chmod($this->dir, 0555);
        clearstatcache();
        self::assertFalse((new Migrator($store))->needsRepair(), 'nicht beschreibbar: kein Warten auf die Sperre bei jeder Anfrage');
    }

    /**
     * Eine ältere Sicherung (Stände nach dem Tausch beim alten Gerät) einspielen: Die Ablesungen bekommen gleich das
     * richtige Gerät, auch ohne `meta` in der Sicherung, und der Merker steht (der nächste Start schreibt nichts).
     */
    public function testRestoringAnOlderBackupAlignsTheReadings(): void
    {
        foreach (['mit meta' => ['meta' => ['schema_version' => Migrator::SCHEMA_VERSION]], 'ohne meta' => []] as $label => $meta) {
            $app = $this->app();
            $app->backups->import($meta + ['backup_version' => BackupService::BACKUP_VERSION,
                'utilities' => ['wasser' => ['meters' => self::meters(), 'readings' => self::stale()]]], false, true);
            self::assertSame(self::REPAIRED, $this->devicesById(), $label);
            self::assertFalse((new Migrator($app->store))->needsRepair(), "$label: nichts mehr zu reparieren");
        }
    }

    /**
     * Vorschau des Haushaltsimports: Nach dem Endstand des alten Zählers am Tauschtag ist der erste Stand des neuen
     * kein Rückgang, und der Endstand ist nicht „höher als der nächste Stand“ des neuen Zählers (Gerätetausch dazwischen
     * nach Tag und Stand, wie die Erfassung). Gespeichert: 20.05. 1.116 (alt) und 15.07. 8 (neu); die Datei bringt
     * 08.06. 1.118 und 01.07. 5.
     */
    public function testTheHouseholdImportPreviewUsesTheSameRule(): void
    {
        $app = $this->app();
        $m = $app->meters->create('wasser', ['name' => 'Garten', 'installed_on' => '2020-01-01', 'initial_counter' => 1000]);
        $app->readings->create('wasser', ['meter_id' => $m['id'], 'date' => '2021-05-20', 'counter' => 1116]);
        $app->meters->replaceDevice('wasser', (string)$m['id'], ['date' => '2021-06-08', 'old_final_counter' => 1118, 'new_initial_counter' => 0]);
        $app->readings->create('wasser', ['meter_id' => $m['id'], 'date' => '2021-07-15', 'counter' => 8]);
        $req = ['csv' => "Datum;W\n2021-06-08;1118\n2021-07-01;5\n", 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
                'series' => [['key' => 'W', 'utility' => 'wasser', 'meter_id' => $m['id']]]];
        $res = $app->householdImport->import($req, true, '2026-11-23');
        self::assertSame(0, $res['series'][0]['flagged']);
        self::assertSame([], array_merge(...array_column($res['series'][0]['rows'], 'issues')));
    }

    /**
     * v3.15.1 (#141) — Tauschtag mit beiden Ständen (Endstand 1.118 am alten, Anfangsstand 0 am neuen Gerät, je mit Notiz):
     * Eine Datei mit dem Endstand trifft den Stand des alten Geräts, Vorschau und Import gleich. Derselbe Wert ändert
     * nichts, ein anderer ersetzt ihn mit seiner Notiz; der Anfangsstand bleibt. Bis v3.15.0 traf jede Zeile des Tages den
     * letzten Stand, also den des neuen Geräts.
     */
    public function testTheHouseholdImportReplacesTheReadingOfTheSameDevice(): void
    {
        $app = $this->app();
        $m = $app->meters->create('wasser', ['name' => 'Garten', 'installed_on' => '2020-01-01', 'initial_counter' => 1000]);
        $app->meters->replaceDevice('wasser', (string)$m['id'], ['date' => '2021-06-08', 'old_final_counter' => 1118, 'new_initial_counter' => 0]);
        foreach ([[1118, 'Endstand'], [0, 'Anfang']] as [$c, $n]) $app->readings->create('wasser', ['meter_id' => $m['id'], 'date' => '2021-06-08', 'counter' => $c, 'note' => $n]);
        $stands = fn(): array => array_map(fn($r) => [(float)$r['counter'], $r['note']], $app->readings->stored('wasser', (string)$m['id']));
        foreach ([['1118', 'same', 'unchanged', 1118.0], ['1117,6', 'overwrite', 'overwritten', 1117.6]] as [$cell, $effect, $count, $counter]) {
            $req = ['csv' => "Datum;W\n2021-06-08;$cell\n", 'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
                    'series' => [['key' => 'W', 'utility' => 'wasser', 'meter_id' => $m['id']]]];
            self::assertSame(1, $app->householdImport->import($req, true, '2026-11-23')['series'][0][$effect], "$cell: Vorschau");
            self::assertSame(1, $app->householdImport->import($req, false, '2026-11-23')['series'][0][$count], "$cell: Import");
            self::assertSame([[$counter, 'Endstand'], [0.0, 'Anfang']], $stands(), $cell);
        }
    }
}
