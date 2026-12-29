<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AttachmentCheck;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BackupService;
use Energietracker\Services\HealthCheckService;
use Energietracker\Services\IntervalService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#142) — „Was die App exportiert, spielt sie wieder ein“, auch mit einer beschädigten Datei auf der Platte und
 * mit Schreibern daneben. Bis v3.15.0 schrieb die Sicherung einen beschädigten Beleg mit hinein, ohne es zu sagen, und der
 * Import wies danach die ganze Sicherung ab; ebenso, wenn während des Schreibens ein Beleg verschwand oder die erste
 * Viertelstunde einer Reihe ankam.
 */
#[CoversClass(BackupService::class)]
#[CoversClass(AttachmentCheck::class)]
final class BackupDamagedAttachmentTest extends ServiceTestCase
{
    private BackupService $backups;
    private AttachmentService $att;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backups = new BackupService($this->store, $this->i18n);
        $this->att = new AttachmentService($this->store, $this->settings, $this->i18n);
    }

    private static function pdf(string $text): string
    {
        return "%PDF-1.4\n$text\n%%EOF\n";
    }

    private function file(string $id, string $ext = 'pdf'): string
    {
        return $this->dataDir . "/attachments/$id.$ext";
    }

    /** @return array<string,mixed> die Sicherung, wie sie der Export schreibt */
    private function stream(?\Closure $during = null): array
    {
        $out = '';
        $n = 0;
        $this->backups->streamExport(function (string $s) use (&$out, &$n, $during): void {
            if ($during !== null) $during($n++);
            $out .= $s;
        });
        $doc = json_decode($out, true);
        self::assertIsArray($doc, 'gültiges JSON');
        return $doc;
    }

    /** @return array<string, array{0:string}> */
    public static function damage(): array
    {
        return ['abgeschnitten' => ['short'], 'gleiche Größe, anderer Inhalt' => ['same-size'], 'leer' => ['empty']];
    }

    private function damageFile(string $path, string $how): void
    {
        $bytes = (string)file_get_contents($path);
        file_put_contents($path, match ($how) {
            'short' => substr($bytes, 0, 12),
            'empty' => '',
            default => str_repeat("\0", strlen($bytes)),
        });
    }

    #[DataProvider('damage')]
    public function testADamagedAttachmentStaysOutIsNamedAndTheBackupRestores(string $how): void
    {
        $good = $this->att->store(self::pdf('heil'), 'bill_pdf', 'heil.pdf');
        $bad = $this->att->store(self::pdf('Vertrag, später beschädigt'), 'other', 'vertrag.pdf');
        $this->readings->create('strom', ['date' => '2026-01-01', 'counter' => 100]);
        $this->damageFile($this->file($bad['id']), $how);

        $name = $this->backups->saveSnapshot();
        self::assertSame([['id' => $bad['id'], 'name' => 'vertrag.pdf']], $this->backups->leftOut(), 'genannt');
        $snap = json_decode((string)file_get_contents($this->backups->snapshotPath($name)), true);
        self::assertSame([$good['id']], array_column($snap['attachments'], 'id'), 'der Eintrag fehlt');
        self::assertSame([$good['id']], array_keys($snap['attachment_files']), 'die Datei fehlt');
        self::assertSame([['id' => $bad['id'], 'name' => 'vertrag.pdf']], $snap[BackupService::LEFT_OUT] ?? null, 'auch die Datei sagt es');

        $this->readings->create('strom', ['date' => '2026-02-01', 'counter' => 200]);
        $this->backups->restoreSnapshot($name);
        self::assertSame(['2026-01-01'], array_column($this->readings->list('strom'), 'date'), 'eingespielt');
        self::assertSame(self::pdf('heil'), file_get_contents($this->file($good['id'])));
    }

    #[DataProvider('damage')]
    public function testDownloadAndArrayExportFollowTheSameRule(string $how): void
    {
        $this->att->store(self::pdf('heil'), 'bill_pdf');
        $bad = $this->att->store(self::pdf('beschädigt'), 'other', 'x.pdf');
        $this->damageFile($this->file($bad['id']), $how);
        $streamed = $this->stream();
        $array = $this->backups->export();
        self::assertSame(array_keys($array), array_keys($streamed));
        unset($streamed['exported_at'], $array['exported_at']);
        self::assertEquals($array, $streamed);
        self::assertSame([], $this->backups->import($streamed, dryRun: true)['problems']);
        self::assertCount(2, $this->att->list(), 'der Index der Installation bleibt, wie er ist');
    }

    /** Ohne Schaden ändert sich die Datei nicht: Töpfe roh, keine neuen Schlüssel, kein Merker im Datenordner. */
    public function testAnUndamagedBackupIsWrittenAsBefore(): void
    {
        $a = $this->att->store(self::pdf('eins'), 'bill_pdf');
        $raw = (string)file_get_contents($this->dataDir . '/' . AttachmentService::INDEX);
        $out = '';
        $this->backups->streamExport(function (string $s) use (&$out): void { $out .= $s; });
        self::assertStringContainsString('"attachments":' . $raw . ',"tenancies"', $out, 'der Index roh, Zeichen für Zeichen');
        self::assertStringContainsString('"attachment_files":{"' . $a['id'] . '":"' . base64_encode(self::pdf('eins')) . '"},"interval_files":{}}', $out);
        self::assertSame([], $this->backups->leftOut());
        self::assertFileDoesNotExist($this->dataDir . '/' . AttachmentCheck::FILE);
    }

    /** Eine Sicherung ohne Dateien (`?attachments=0`) eingespielt: Die Einträge sind da, die Dateien nicht. Kein Schaden, wie bisher. */
    public function testAMissingFileIsNoDamageAndItsEntryStays(): void
    {
        $a = $this->att->store(self::pdf('nur der Eintrag'), 'other');
        unlink($this->file($a['id']));
        $doc = $this->stream();
        self::assertSame([$a['id']], array_column($doc['attachments'], 'id'));
        self::assertSame([], $doc['attachment_files']);
        self::assertSame([], $this->backups->leftOut());
        self::assertSame([], (new AttachmentCheck($this->store))->damaged());
        self::assertSame([], $this->backups->import($doc, dryRun: true)['problems']);
    }

    public function testAGoodOlderBackupHealsTheFileAndLeavesTheOthersAlone(): void
    {
        $good = $this->att->store(self::pdf('heil'), 'bill_pdf');
        $bad = $this->att->store(self::pdf('wird beschädigt'), 'other');
        $name = $this->backups->saveSnapshot();
        foreach (['short', 'same-size'] as $how) {
            $this->damageFile($this->file($bad['id']), $how);
            $inode = fileinode($this->file($good['id']));
            $report = $this->backups->restoreSnapshot($name);
            clearstatcache();
            self::assertSame(self::pdf('wird beschädigt'), file_get_contents($this->file($bad['id'])), "$how: geheilt");
            self::assertSame($inode, fileinode($this->file($good['id'])), 'die heile Datei ist nicht neu geschrieben');
            self::assertSame([$bad['id']], array_column($report[BackupService::LEFT_OUT] ?? [], 'id'), 'die Sicherung davor ließ ihn aus');
            self::assertSame([], glob($this->dataDir . '/attachments/*.tmp.*') ?: [], 'nichts bleibt liegen');
            self::assertSame([], (new AttachmentCheck($this->store))->damaged(), 'nichts mehr zu melden');
        }
    }

    /** Scheitert das Einspielen nach dem Ersetzen, liegt wieder genau die alte Datei da. */
    public function testAFailedRestorePutsTheReplacedFileBack(): void
    {
        $bad = $this->att->store(self::pdf('wird beschädigt'), 'other');
        $backup = $this->backups->export();
        $this->damageFile($this->file($bad['id']), 'short');
        $damaged = file_get_contents($this->file($bad['id']));
        $this->store->setWriteGuard(function () use ($bad): void {
            if ($this->store->exists(BackupService::RESTORE_MARKER) && file_get_contents($this->file($bad['id'])) === self::pdf('wird beschädigt')) {
                $this->store->setWriteGuard(null);
                throw new \RuntimeException('Platte voll (Probe)');
            }
        });
        try {
            // der Wächter läuft vor jedem Schreiben; der Beleg selbst ist dann noch der alte
            set_error_handler(static fn(): bool => true);
            $this->backups->import($backup);
            self::fail('das Einspielen sollte scheitern');
        } catch (\RuntimeException $e) {
            self::assertSame('Platte voll (Probe)', $e->getMessage());
        } finally {
            restore_error_handler();
        }
        self::assertSame($damaged, file_get_contents($this->file($bad['id'])));
        self::assertCount(1, glob($this->dataDir . '/attachments/*') ?: []);
    }

    /**
     * Schreiber daneben: An jeder Stelle, an der die Sicherung ein Stück ausgibt, verschwindet ein Beleg, wird einer durch
     * eine beschädigte Datei ersetzt und entsteht die erste Viertelstundenreihe eines Zählers. Jede dieser Sicherungen
     * lässt sich einspielen.
     */
    public function testWithAWriterAlongsideEveryBackupRestores(): void
    {
        $iv = new IntervalService($this->store, $this->settings);
        $steps = null;
        for ($at = 0; $steps === null || $at < $steps; $at++) {
            $this->store->write(AttachmentService::INDEX, []);
            array_map('unlink', glob($this->dataDir . '/attachments/*') ?: []);
            foreach ($iv->list() as $s) $iv->delete($s['id']);
            $iv->mergeEnergy('strom', 'm_strom_default', [1767225600 => 0.25], 'test');
            $gone = $this->att->store(self::pdf('verschwindet'), 'other');
            $hurt = $this->att->store(self::pdf('wird beschädigt'), 'other');
            $this->att->store(self::pdf('bleibt'), 'other');
            $calls = 0;
            $doc = $this->stream(function (int $n) use ($at, $gone, $hurt, $iv, &$calls): void {
                $calls++;
                if ($n !== $at) return;
                $this->att->delete($gone['id'], true);
                file_put_contents($this->file($hurt['id']) . '.tmp.x', 'kaputt');
                rename($this->file($hurt['id']) . '.tmp.x', $this->file($hurt['id']));
                $iv->mergeEnergy('gas', 'm_gas_default', [1767225600 => 0.5], 'test');
            });
            $steps ??= $calls;
            self::assertSame([], $this->backups->import($doc, dryRun: true)['problems'], "Änderung an Stelle $at von $steps");
        }
        self::assertGreaterThan(60, $steps, 'Vorbedingung: viele Stellen geprüft');
    }

    /** Eine beschädigte Reihe fehlt in der Sicherung, statt sie unbrauchbar zu machen; den Schaden meldet `files`. */
    public function testADamagedQuarterHourSeriesDoesNotSpoilTheBackup(): void
    {
        $iv = new IntervalService($this->store, $this->settings);
        $iv->mergeEnergy('strom', 'm_strom_default', [1767225600 => 0.25], 'test');
        $iv->mergeEnergy('gas', 'm_gas_default', [1767225600 => 0.5], 'test');
        $bad = IntervalService::energyId('strom', 'm_strom_default', 2026);
        file_put_contents($this->dataDir . '/' . IntervalService::DIR . "/$bad.json", '{"id":"');
        $doc = $this->stream();
        self::assertSame([IntervalService::energyId('gas', 'm_gas_default', 2026)], array_keys($doc['interval_files']));
        self::assertSame([], $this->backups->import($doc, dryRun: true)['problems']);
        self::assertEquals($doc['interval_files'], $this->backups->export()['interval_files']);
        self::assertSame([IntervalService::DIR . "/$bad.json"], (new HealthCheckService($this->store))->run()['checks']['files']['corrupt']);
    }

    /** Gesundheitscheck: `degraded`, nie `error`; die Größe fällt sofort auf, ein anderer Inhalt nach der nächsten Sicherung. */
    public function testHealthNamesTheDamageUntilItIsGone(): void
    {
        $health = fn(): array => (new HealthCheckService($this->store))->run();
        $a = $this->att->store(self::pdf('eins'), 'other');
        $b = $this->att->store(self::pdf('zwei'), 'other');
        self::assertSame(['ok' => true, 'level' => 'ok'], $health()['checks']['attachments']);

        $this->damageFile($this->file($a['id']), 'short');
        self::assertSame(['degraded', ['ok' => false, 'level' => 'degraded', 'damaged' => [$a['id']]]],
            [$health()['status'], $health()['checks']['attachments']]);

        $this->damageFile($this->file($b['id']), 'same-size');
        self::assertSame([$a['id']], $health()['checks']['attachments']['damaged'], 'der Gesundheitscheck liest nicht jede Datei');
        $this->stream();
        self::assertSame([$a['id'], $b['id']], $health()['checks']['attachments']['damaged'], 'die Sicherung hat ihn gefunden');

        file_put_contents($this->file($b['id']), self::pdf('zwei'));
        self::assertSame([$a['id']], $health()['checks']['attachments']['damaged'], 'geheilt fällt er von selbst heraus');
        $this->att->delete($a['id']);
        self::assertSame(['ok' => true, 'level' => 'ok'], $health()['checks']['attachments']);
        self::assertSame('ok', $health()['status']);
        $this->stream();
        self::assertFileDoesNotExist($this->dataDir . '/' . AttachmentCheck::FILE, 'ohne Schaden kein Merker');
    }

    public function testAnUnreadableFileCountsAsDamaged(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) self::markTestSkipped('root liest alles');
        $a = $this->att->store(self::pdf('ohne Leserecht'), 'other', 'zu.pdf');
        chmod($this->file($a['id']), 0);
        try {
            self::assertSame([], $this->backups->import($this->stream(), dryRun: true)['problems']);
            self::assertSame([['id' => $a['id'], 'name' => 'zu.pdf']], $this->backups->leftOut());
            self::assertSame([$a['id']], array_column((new AttachmentCheck($this->store))->damaged(), 'id'));
        } finally {
            chmod($this->file($a['id']), 0644);
        }
    }
}
