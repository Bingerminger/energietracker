<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\App;
use Energietracker\Controllers\BackupController;
use Energietracker\Http\HttpStatusException;
use Energietracker\Http\Request;
use Energietracker\Services\BackupService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (Paket res) — Eine Sicherung über `post_max_size` kommt bei PHP leer an. Bis v3.14 hieß das „Kein
 * backup_version-Feld“; jetzt 413 mit Größe, Grenze und dem Weg über die Datei auf dem Server, bevor ein Byte gelesen ist
 * (ohne Server geprüft: `php -S` beantwortet solche Anfragen ab PHP 8.6 selbst, PHP-FPM und Apache reichen sie durch).
 * Die Oberfläche kennt dieselbe Grenze vorher (App::backupUploadMax, `GET /api/attachments` → `backup.upload_max_bytes`).
 */
#[CoversClass(BackupController::class)]
final class BackupUploadTooLargeTest extends ServiceTestCase
{
    private array $server = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/api/backup/import';
        $_SERVER['CONTENT_TYPE'] = 'application/json';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        parent::tearDown();
    }

    private static function postMax(): int
    {
        $v = trim((string)ini_get('post_max_size'));
        $n = (int)$v;
        $bytes = match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
        if ($bytes <= 0) self::markTestSkipped('post_max_size ohne Grenze');
        return $bytes;
    }

    public function testABackupOverPostMaxSizeNamesBothSizesAndTheWayOverTheServer(): void
    {
        $max = self::postMax();
        $_SERVER['CONTENT_LENGTH'] = (string)($max + 5 * 1048576);
        try {
            (new BackupController(new BackupService($this->store, $this->i18n)))->import(new Request());
            self::fail('angenommen');
        } catch (HttpStatusException $e) {
            self::assertSame(413, $e->status);
            self::assertSame('errors.backup.uploadTooLarge', $e->key);
            self::assertSame(['size' => (int)ceil(($max + 5 * 1048576) / 1048576), 'max' => max(1, intdiv($max, 1048576))], $e->params);
        }
        $text = $this->i18n->t('errors.backup.uploadTooLarge', ['size' => 700, 'max' => 256]);
        self::assertStringContainsString('data/backups/', $text);
        // der Beispielname im Text ist ein gültiger Name einer gespeicherten Sicherung (sonst stünde sie nicht in der Liste)
        self::assertSame(1, preg_match('/backup_\d{4}-\d{2}-\d{2}_\d{6}\.json/', $text, $m));
        self::assertSame(1, preg_match(BackupService::SNAPSHOT_NAME, $m[0]));
        self::assertSame('manual', BackupService::reasonOf($m[0]));
        self::assertDirectoryDoesNotExist($this->dataDir . '/backups', 'nichts angefangen');
    }

    /** Die Grenze, die die Oberfläche vorher kennt: die der App oder post_max_size, wenn kleiner. */
    public function testTheUploadLimitIsTheSmallerOfAppAndPhp(): void
    {
        $max = self::postMax();
        self::assertSame(min(App::BODY_BACKUP, $max), App::backupUploadMax());
        self::assertSame(1024 * 1048576, App::BODY_BACKUP);
    }
}
