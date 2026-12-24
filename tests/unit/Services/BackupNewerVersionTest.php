<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 — Eine Sicherung aus einer neueren Version (`backup_version` über BackupService::BACKUP_VERSION) weist die App
 * ab, bevor sie etwas schreibt: Sie kennt Töpfe und Felder nicht, die eine spätere Version mitbringt, und verlöre sie beim
 * Einspielen still. Bis v3.14 nahm sie die Sicherung an. Format 3.0 (und die Hülle der Antwort) bleibt, wie es war.
 */
#[CoversClass(BackupService::class)]
final class BackupNewerVersionTest extends ServiceTestCase
{
    private BackupService $backups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backups = new BackupService($this->store, $this->i18n);
    }

    /** @return array<string,array{string}> */
    public static function newer(): array
    {
        return ['Nebenversion' => ['3.1'], 'Hauptversion' => ['4.0'], 'Patch' => ['3.0.1'], 'ferne Zukunft' => ['99']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('newer')]
    public function testABackupFromANewerVersionIsRejectedBeforeAnythingIsWritten(string $ver): void
    {
        $before = $this->store->read('gas/meters.json', []);
        $backup = $this->backups->export();
        $backup['backup_version'] = $ver;
        $backup['settings'] = ['language' => 'en'];
        $backup['utilities']['gas']['meters'] = [];
        foreach ([false, true] as $dry) {
            try {
                $this->backups->import($backup, dryRun: $dry);
                self::fail("Format $ver wurde angenommen" . ($dry ? ' (Trockenlauf)' : ''));
            } catch (LocalizedException $e) {
                self::assertSame('errors.backup.versionNewer', $e->key);
                self::assertSame($ver, $e->params['ver']);
                self::assertSame(BackupService::BACKUP_VERSION, $e->params['appVer']);
            }
        }
        self::assertSame($before, $this->store->read('gas/meters.json', []), 'nichts geschrieben');
        self::assertNotSame('en', $this->store->read('settings.json', [])['language'] ?? null);
        self::assertSame([], glob($this->dataDir . '/backups/*.json') ?: [], 'kein Snapshot davor');
    }

    public function testTheCurrentFormatAndTheEnvelopeStillWork(): void
    {
        $backup = $this->backups->export();
        self::assertSame(BackupService::BACKUP_VERSION, $backup['backup_version']);
        self::assertSame([], $this->backups->import($backup, dryRun: true)['problems']);
        self::assertArrayHasKey('utilities', $this->backups->import(['success' => true, 'data' => $backup]));
    }

    public function testTheMessageSaysItIsFromANewerVersionInEveryLanguage(): void
    {
        $root = dirname(__DIR__, 3) . '/public/locales';
        foreach (['de' => 'neueren Version', 'en' => 'newer version'] as $lang => $words) {
            $cat = json_decode((string)file_get_contents("$root/$lang.json"), true);
            self::assertStringContainsString($words, (string)$cat['errors']['backup']['versionNewer'], $lang);
        }
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $cat = json_decode((string)file_get_contents("$root/$lang.json"), true);
            $text = (string)($cat['errors']['backup']['versionNewer'] ?? '');
            self::assertStringContainsString('{ver}', $text, $lang);
            self::assertStringContainsString('{appVer}', $text, $lang);
        }
    }
}
