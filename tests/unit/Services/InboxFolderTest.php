<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AttachmentService;
use Energietracker\Services\BillService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\FolderIntake;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\InboxFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.7.0 (Paket betrieb) — überwachter Ordner `posteingang/`: PDFs wandern in
 * den Posteingang und danach nach `übernommen/`, Abgelehntes nach `fehler/`.
 * Sicherheitsfälle: Inhalt statt Endung, Größengrenze, keine Symlinks (Datei,
 * Ordner, Ablage), keine versteckten Dateien, nichts außerhalb, frisch
 * geschriebene Dateien warten.
 */
#[CoversClass(FolderIntake::class)]
final class InboxFolderTest extends ServiceTestCase
{
    private InboxService $inbox;
    private FolderIntake $folder;
    private string $dir;
    private string $outside;
    /** @var list<string> Ordner ohne Schreibrecht, tearDown gibt es zurück */
    private array $locked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $att = new AttachmentService($this->store, $this->settings, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $this->inbox = new InboxService($this->store, $this->i18n, $att, new ProviderRegistry($this->settings, InboxFixture::provider()),
            new Proposals($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings),
            new Applier($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings, $this->i18n));
        $this->folder = new FolderIntake($this->store, $this->inbox);
        $this->dir = $this->dataDir . '/' . FolderIntake::DIR;
        $this->outside = sys_get_temp_dir() . '/et-outside-' . bin2hex(random_bytes(4));
        mkdir($this->outside);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->locked) as $d) @chmod($d, 0775);
        foreach (glob($this->outside . '/*') ?: [] as $f) @unlink($f);
        @rmdir($this->outside);
        parent::tearDown();
    }

    /** Datei in den Ordner legen, „vor einer Minute“ geschrieben. */
    private function drop(string $name, string $bytes, int $age = 60): string
    {
        if (!is_dir($this->dir)) mkdir($this->dir, 0775, true);
        $path = $this->dir . '/' . $name;
        file_put_contents($path, $bytes);
        touch($path, time() - $age);
        return $path;
    }

    public function testCreatesTheFolderOnFirstScan(): void
    {
        self::assertDirectoryDoesNotExist($this->dir);
        $r = $this->folder->scan();
        self::assertDirectoryExists($this->dir, 'damit man ihn in der Freigabe findet');
        self::assertSame([], $r['imported']);
        self::assertSame(['dir' => 'posteingang', 'present' => true, 'pending' => 0, 'writable' => true], $this->folder->status());
    }

    public function testImportsPdfsAndMovesThemToTheTakenOverFolder(): void
    {
        $this->drop('Abrechnung 2025.pdf', InboxFixture::pdf('f1'));
        $this->drop('zweite.PDF', InboxFixture::pdf('f2'));
        self::assertSame(2, $this->folder->status()['pending']);
        $r = $this->folder->scan();
        self::assertSame(['Abrechnung 2025.pdf', 'zweite.PDF'], array_column($r['imported'], 'name'));
        self::assertSame('übernommen/Abrechnung 2025.pdf', $r['imported'][0]['moved']);
        self::assertFileExists($this->dir . '/übernommen/Abrechnung 2025.pdf');
        self::assertFileDoesNotExist($this->dir . '/Abrechnung 2025.pdf');
        $names = array_column($this->inbox->list(), 'name');
        sort($names);
        self::assertSame(['Abrechnung 2025.pdf', 'zweite.PDF'], $names);
        self::assertSame([], $this->folder->scan()['imported'], 'ein zweiter Lauf findet nichts mehr');
    }

    public function testADuplicateIsTakenOverWithoutASecondEntryAndKeepsBothFiles(): void
    {
        $this->drop('a.pdf', InboxFixture::pdf('dup'));
        $this->folder->scan();
        $this->drop('a.pdf', InboxFixture::pdf('dup'));
        $r = $this->folder->scan();
        self::assertCount(1, $r['duplicates']);
        self::assertSame('übernommen/a (2).pdf', $r['duplicates'][0]['moved'], 'gleicher Name: keine Datei wird überschrieben');
        self::assertCount(1, $this->inbox->list());
    }

    public function testOnlyPdfByContentAndWithinTheUploadLimit(): void
    {
        $this->drop('foto.pdf', "\xFF\xD8\xFF\xE0 kein pdf");
        $big = $this->drop('gross.pdf', '');
        $fp = fopen($big, 'r+');
        fwrite($fp, '%PDF-1.4');
        ftruncate($fp, AttachmentService::PDF_MAX + 1);
        fclose($fp);
        touch($big, time() - 60);
        $r = $this->folder->scan();
        $failed = array_column($r['failed'], 'reason', 'name');
        self::assertSame(['foto.pdf' => 'type', 'gross.pdf' => 'size'], $failed);
        self::assertFileExists($this->dir . '/fehler/foto.pdf');
        self::assertFileExists($this->dir . '/fehler/gross.pdf');
        self::assertSame([], $this->inbox->list());
    }

    public function testSymlinksHiddenFilesAndFoldersAreNeverRead(): void
    {
        file_put_contents($this->outside . '/geheim.pdf', InboxFixture::pdf('outside'));
        $this->drop('echt.pdf', InboxFixture::pdf('real'));
        symlink($this->outside . '/geheim.pdf', $this->dir . '/link.pdf');
        $this->drop('.versteckt.pdf', InboxFixture::pdf('hidden'));
        $this->drop('._echt.pdf', "\x00\x05\x16\x07 AppleDouble");
        mkdir($this->dir . '/unterordner');
        file_put_contents($this->dir . '/unterordner/tief.pdf', InboxFixture::pdf('deep'));
        $r = $this->folder->scan();
        self::assertSame(['echt.pdf'], array_column($r['imported'], 'name'));
        self::assertSame(['link.pdf' => 'symlink', 'unterordner' => 'not_a_file'], array_column($r['skipped'], 'reason', 'name'));
        self::assertTrue(is_link($this->dir . '/link.pdf'), 'der Link bleibt unangetastet liegen');
        self::assertFileExists($this->outside . '/geheim.pdf');
        self::assertFileExists($this->dir . '/.versteckt.pdf');
        self::assertCount(1, $this->inbox->list());
    }

    public function testASymlinkedFolderOrStoreIsRefused(): void
    {
        file_put_contents($this->outside . '/x.pdf', InboxFixture::pdf('lnk'));
        touch($this->outside . '/x.pdf', time() - 60);
        symlink($this->outside, $this->dir);
        $r = $this->folder->scan();
        self::assertSame([['name' => 'posteingang', 'reason' => 'symlink']], $r['skipped']);
        self::assertSame([], $this->inbox->list());
        unlink($this->dir);

        // Ablage als Link nach draußen: eingelesen ja, verschoben nicht
        $this->drop('y.pdf', InboxFixture::pdf('store'));
        symlink($this->outside, $this->dir . '/' . FolderIntake::DONE);
        $r = $this->folder->scan();
        self::assertCount(1, $r['imported']);
        self::assertNull($r['imported'][0]['moved']);
        self::assertFileDoesNotExist($this->outside . '/y.pdf');
        unlink($this->dir . '/' . FolderIntake::DONE);
    }

    public function testAFileStillBeingCopiedWaits(): void
    {
        $this->drop('frisch.pdf', InboxFixture::pdf('fresh'), 0);
        $r = $this->folder->scan();
        self::assertSame(1, $r['waiting']);
        self::assertSame([], $r['imported']);
        self::assertSame(1, count($this->folder->scan(time() + FolderIntake::SETTLE_SECONDS + 1)['imported']));
    }

    public function testAtMostAFixedNumberPerRun(): void
    {
        for ($i = 0; $i <= FolderIntake::MAX_PER_RUN; $i++) $this->drop(sprintf('d%02d.pdf', $i), InboxFixture::pdf("n$i"));
        $r = $this->folder->scan();
        self::assertCount(FolderIntake::MAX_PER_RUN, $r['imported']);
        self::assertTrue($r['more']);
        self::assertCount(1, $this->folder->scan()['imported']);
    }

    /**
     * v3.9.0 (F1033) — nach einer beliebigen Anfrage höchstens alle fünf
     * Minuten (App::afterResponse): ein abgelegtes PDF kommt ohne Öffnen der
     * App in den Posteingang. Ohne Ordner kostet es nur ein `stat`.
     */
    public function testTheTickReadsTheFolderAtMostEveryFiveMinutes(): void
    {
        self::assertFalse($this->folder->tickDue(), 'ohne Ordner nichts zu tun');
        self::assertNull($this->folder->tick());
        $this->drop('a.pdf', InboxFixture::pdf('t1'));
        $now = time();
        self::assertTrue($this->folder->tickDue($now));
        self::assertSame(['a.pdf'], array_column($this->folder->tick($now)['imported'], 'name'));
        $this->drop('b.pdf', InboxFixture::pdf('t2'));
        self::assertFalse($this->folder->tickDue($now + 60), 'erst nach fünf Minuten wieder');
        self::assertNull($this->folder->tick($now + 60));
        self::assertFileExists($this->dir . '/b.pdf');
        $later = $now + FolderIntake::TICK_SECONDS + 1;
        self::assertSame(['b.pdf'], array_column($this->folder->tick($later)['imported'], 'name'));
        self::assertNull($this->folder->tick($later + FolderIntake::TICK_SECONDS + 1), 'nichts wartet: kein Lauf');
    }

    /**
     * v3.9.0 (F1033) — eigener Ordner aus `ET_INBOX_DIR` (App für Home
     * Assistant: `/share/energietracker/posteingang`), auch außerhalb des
     * Datenverzeichnisses; die Oberfläche nennt den vollen Pfad.
     */
    public function testAFolderFromTheEnvironmentMayLieOutsideTheDataDirectory(): void
    {
        $share = $this->outside . '/energietracker/posteingang';
        $folder = new FolderIntake($this->store, $this->inbox, fn() => $share . '/');
        self::assertSame($share, $folder->folder());
        $folder->scan();
        self::assertDirectoryExists($share, 'auch mit Unterordnern angelegt');
        file_put_contents("$share/brief.pdf", InboxFixture::pdf('share'));
        touch("$share/brief.pdf", time() - 60);
        self::assertSame(['dir' => $share, 'present' => true, 'pending' => 1, 'writable' => true], $folder->status());
        $r = $folder->scan();
        self::assertSame($share, $r['dir']);
        self::assertSame(['brief.pdf'], array_column($r['imported'], 'name'));
        self::assertFileExists("$share/übernommen/brief.pdf");
        // ein relativer Pfad gilt nicht: dann der Ordner im Datenverzeichnis
        self::assertSame($this->dir, (new FolderIntake($this->store, $this->inbox, fn() => 'share/posteingang'))->folder());
        @unlink("$share/übernommen/brief.pdf");
        @rmdir("$share/übernommen");
        @rmdir($share);
        @rmdir(dirname($share));
    }

    private function lock(string $dir): void
    {
        chmod($dir, 0555);
        $this->locked[] = $dir;
        clearstatcache();
    }

    private function skipAsRoot(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) self::markTestSkipped('als root greift der Schreibschutz nicht');
    }

    /**
     * v3.14.0 (Paket C6) — `writable`: Ohne Ordner und bei einem symbolischen Link
     * nichts zum Schreiben (false), am beschreibbaren Ordner true.
     */
    public function testWritableIsFalseWithoutAFolderAndForASymlink(): void
    {
        self::assertSame(['dir' => 'posteingang', 'present' => false, 'pending' => 0, 'writable' => false], $this->folder->status());
        // ein Link auf einen beschreibbaren Ordner zählt nicht: die App liest ihn nie (scan: skipped symlink)
        symlink($this->outside, $this->dir);
        self::assertTrue(is_writable($this->dir), 'das Ziel des Links ist beschreibbar');
        self::assertSame(['present' => false, 'writable' => false], array_intersect_key($this->folder->status(), ['present' => 0, 'writable' => 0]));
        unlink($this->dir);
        mkdir($this->dir);
        self::assertTrue($this->folder->status()['writable']);
    }

    private function unlock(string $dir): void
    {
        chmod($dir, 0775);
        clearstatcache();
    }

    /** Ergebnis eines Laufs, der wegen fehlenden Schreibrechts nichts einliest. */
    private static function blocked(string $dir): array
    {
        return ['dir' => $dir, 'imported' => [], 'duplicates' => [], 'failed' => [], 'skipped' => [], 'waiting' => 0, 'more' => false, 'blocked' => 'not_writable'];
    }

    /**
     * v3.14.0 (Paket C6, W2-42) — Ordner ohne Schreibrecht (etwa nach einem Wechsel des Besitzers): `writable` false,
     * und kein Weg liest ein (scan wie POST /api/inbox/folder, tick nach einer Anfrage). Die Datei bleibt liegen, es
     * entsteht kein Dokument, also auch keine Benachrichtigung und kein Doppel. Darf die App wieder schreiben, liest
     * der nächste Lauf ganz normal ein und verschiebt.
     */
    public function testWithoutWriteAccessNothingIsReadUntilTheAppMayWriteAgain(): void
    {
        $this->skipAsRoot();
        $arrived = [];
        $this->inbox->onUpload(function (array $e) use (&$arrived): void { $arrived[] = $e['name']; });
        $this->drop('brief.pdf', InboxFixture::pdf('ro'));
        $this->lock($this->dir);
        self::assertSame(['dir' => 'posteingang', 'present' => true, 'pending' => 1, 'writable' => false], $this->folder->status());

        self::assertSame(self::blocked('posteingang'), $this->folder->scan());
        self::assertSame(self::blocked('posteingang'), $this->folder->scan(), 'jeder weitere Lauf: dasselbe, kein Doppel');
        $now = time();
        self::assertTrue($this->folder->tickDue($now));
        self::assertSame(self::blocked('posteingang'), $this->folder->tick($now), 'der Lauf nach einer Anfrage ebenso');
        self::assertFileExists($this->dir . '/brief.pdf', 'bleibt liegen');
        self::assertSame([[], []], [$this->inbox->list(), $arrived], 'kein Dokument, keine Benachrichtigung');

        $this->unlock($this->dir);
        self::assertTrue($this->folder->status()['writable']);
        $r = $this->folder->scan();
        self::assertArrayNotHasKey('blocked', $r);
        self::assertSame([['name' => 'brief.pdf', 'moved' => 'übernommen/brief.pdf']], array_map(fn($x) => ['name' => $x['name'], 'moved' => $x['moved']], $r['imported']));
        self::assertSame(['brief.pdf'], $arrived);
        self::assertFileDoesNotExist($this->dir . '/brief.pdf');
    }

    public function testAStoreWithoutWriteAccessMakesTheFolderNotWritable(): void
    {
        $this->skipAsRoot();
        $this->drop('a.pdf', InboxFixture::pdf('store-ro'));
        foreach ([FolderIntake::DONE, FolderIntake::FAILED] as $sub) {
            mkdir($this->dir . '/' . $sub);
            self::assertTrue($this->folder->status()['writable'], "$sub beschreibbar");
            $this->lock($this->dir . '/' . $sub);
            self::assertFalse($this->folder->status()['writable'], "$sub ohne Schreibrecht");
            // die Ablage ohne Schreibrecht hält das Einlesen an wie der Ordner selbst
            self::assertSame(self::blocked('posteingang'), $this->folder->scan(), "$sub ohne Schreibrecht: nichts eingelesen");
            self::assertSame([], $this->inbox->list());
            $this->unlock($this->dir . '/' . $sub);
        }
        self::assertSame(['übernommen/a.pdf'], array_column($this->folder->scan()['imported'], 'moved'), 'wieder beschreibbar: normal eingelesen');
    }

    /** v3.14.0 (Paket C6, W2-42) — ein eigener Ordner aus `ET_INBOX_DIR` (etwa /share) verhält sich gleich. */
    public function testAFolderFromTheEnvironmentWithoutWriteAccessIsNotReadEither(): void
    {
        $this->skipAsRoot();
        $share = $this->outside . '/posteingang';
        mkdir($share);
        file_put_contents("$share/brief.pdf", InboxFixture::pdf('share-ro'));
        touch("$share/brief.pdf", time() - 60);
        $folder = new FolderIntake($this->store, $this->inbox, fn() => $share);
        $this->lock($share);
        self::assertSame(['dir' => $share, 'present' => true, 'pending' => 1, 'writable' => false], $folder->status());
        self::assertSame(self::blocked($share), $folder->scan());
        self::assertSame([], $this->inbox->list());
        $this->unlock($share);
        self::assertSame(['übernommen/brief.pdf'], array_column($folder->scan()['imported'], 'moved'));
        @unlink("$share/übernommen/brief.pdf");
        @rmdir("$share/übernommen");
        @rmdir($share);
    }
}
