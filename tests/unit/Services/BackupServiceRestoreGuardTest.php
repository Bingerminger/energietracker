<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Services\BackupService;
use Energietracker\Storage\Migrator;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * N1004 — Restore-Sicherungen, die in v1.7.1 ergänzt wurden:
 *  - Schema-Version aus dem Backup darf nicht NEUER sein als App-Schema.
 *  - Vor jedem Restore wird automatisch ein Snapshot der aktuellen Daten
 *    unter `data/backups/pre-restore-<ts>.json` abgelegt.
 */
#[CoversClass(BackupService::class)]
final class BackupServiceRestoreGuardTest extends ServiceTestCase
{
    public function testRestoreRejectsBackupWithNewerSchema(): void
    {
        $svc = new BackupService($this->store, $this->i18n);
        $payload = $svc->export();
        // Backup-Schema künstlich hochsetzen — simuliert ein Backup aus
        // einer noch nicht ausgerollten App-Version.
        $payload['meta']['schema_version'] = '99.0.0';

        $this->expectException(\InvalidArgumentException::class);
        // v3.14.0 — die Meldung sagt „Sicherung“ wie die Oberfläche („Das Schema 99.0.0 der Sicherung ist neuer …“)
        $this->expectExceptionMessageMatches('/Schema 99\.0\.0 der Sicherung ist neuer/');
        $svc->import($payload);
    }

    public function testRestoreAcceptsBackupWithSameSchema(): void
    {
        $svc = new BackupService($this->store, $this->i18n);
        $payload = $svc->export();
        // Schema-Version ist die aktuelle der App.
        self::assertSame(Migrator::SCHEMA_VERSION, $payload['meta']['schema_version']);

        $report = $svc->import($payload);
        self::assertArrayHasKey('utilities', $report);
        self::assertArrayHasKey('auto_snapshot_before_restore', $report,
            'Jeder Restore muss einen Auto-Snapshot-Hinweis im Report tragen');
    }

    public function testRestoreCreatesAutoSnapshotInBackupsDir(): void
    {
        // Erst etwas Inhalt anlegen, damit der Pre-Restore-Snapshot
        // erkennbar ist.
        $this->meters->create('strom', [
            'name' => 'Vor-Restore-Zähler',
            'installed_on' => '2024-01-01', 'initial_counter' => 0.0,
        ]);

        $svc = new BackupService($this->store, $this->i18n);
        $payload = $svc->export();
        $svc->import($payload);

        $backupsDir = $this->dataDir . '/backups';
        self::assertTrue(is_dir($backupsDir), 'backups/-Verzeichnis muss existieren');
        $snapshots = array_values(array_filter(
            scandir($backupsDir) ?: [],
            fn($f) => str_starts_with($f, 'pre-restore-') && str_ends_with($f, '.json')
        ));
        self::assertNotEmpty($snapshots,
            'Vor jedem Restore muss ein pre-restore-Snapshot abgelegt werden');
    }

    /**
     * v2.1.2 — Regression: export()/import() müssen ALLE persistenten
     * Datentöpfe sichern. Vorher fielen deliveries (Heizöl/Pellets),
     * meter_groups (F1006) und reminders still aus dem Backup → Datenverlust.
     */
    public function testRoundtripPreservesDeliveriesGroupsAndReminders(): void
    {
        // In die bisher ignorierten Töpfe schreiben.
        // v3.13.0 (K2d) — die Lieferung hängt an einem Tank, den es gibt: Der Import prüft den Verweis wie der
        // Schreibweg (bisher stand hier eine Lieferung an einem Tank, den der Haushalt nicht hatte)
        $this->store->write('heizoel/meters.json', [
            ['id' => 'm_heizoel_tank', 'name' => 'Tank', 'active' => true, 'capacity' => 3000.0, 'initial_stock' => 500.0,
             'devices' => [['id' => 'd_tank', 'installed_on' => '2024-01-01', 'initial_counter' => 0.0]]],
        ]);
        $this->store->write('heizoel/deliveries.json', [
            ['id' => 'd_t1', 'meter_id' => 'm_heizoel_tank', 'date' => '2024-09-01', 'quantity' => 1000.0],
        ]);
        $this->store->write('strom/meter_groups.json', [
            ['id' => 'g_t1', 'name' => 'Testgruppe', 'created_at' => '2024-01-01'],
        ]);
        $this->store->write('reminders.json', [
            ['id' => 'r_t1', 'title' => 'Heizungswartung'],
        ]);

        $svc = new BackupService($this->store, $this->i18n);
        $payload = $svc->export();

        // Export trägt die neuen Töpfe.
        self::assertCount(1, $payload['utilities']['heizoel']['deliveries'] ?? [],
            'export() muss deliveries enthalten');
        self::assertCount(1, $payload['utilities']['strom']['meter_groups'] ?? [],
            'export() muss meter_groups enthalten');
        self::assertCount(1, $payload['reminders'] ?? [],
            'export() muss reminders enthalten');

        // Töpfe leeren und aus dem Backup wiederherstellen.
        $this->store->write('heizoel/deliveries.json', []);
        $this->store->write('strom/meter_groups.json', []);
        $this->store->write('reminders.json', []);
        $svc->import($payload);

        self::assertCount(1, $this->store->read('heizoel/deliveries.json', []),
            'Lieferungen müssen den Backup-Roundtrip überleben');
        self::assertCount(1, $this->store->read('strom/meter_groups.json', []),
            'Zählergruppen müssen den Backup-Roundtrip überleben');
        self::assertCount(1, $this->store->read('reminders.json', []),
            'Reminders müssen den Backup-Roundtrip überleben');
    }
}
