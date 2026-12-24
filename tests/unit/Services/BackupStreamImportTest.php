<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Http\HttpStatusException;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\Backup\StreamReader;
use Energietracker\Services\Backup\SyntaxException;
use Energietracker\Services\BackupInvalidException;
use Energietracker\Services\BackupService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (Paket res) — Eine Sicherung aus einem Strom (Upload, gespeicherte Sicherung) spielt sich ein wie dieselbe
 * Sicherung als Array: derselbe Bericht, dieselben Funde, dieselben Bytes. Das Format bleibt 3.0 in jeder Form, die
 * json_decode annimmt (eingerückt, Hülle, beliebige Reihenfolge, Escapes im base64, doppelte Schlüssel). Dazu: dieselben
 * Prüfungen gegen eine präparierte Sicherung (Pfad, Art, Größe), alles oder nichts bei einem Abbruch, Durchgang 2 prüft
 * die Bytes noch einmal, die Grenze des Körpers gilt beim Lesen, die Rotation löscht die eingespielte Sicherung nicht.
 */
#[CoversClass(BackupService::class)]
#[CoversClass(StreamReader::class)]
final class BackupStreamImportTest extends ServiceTestCase
{
    private BackupService $backups;
    private AttachmentService $att;
    /** @var list<array<string,mixed>> */
    private array $docs = [];
    private string $bigPdf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backups = new BackupService($this->store, $this->i18n);
        $this->att = new AttachmentService($this->store, $this->settings, $this->i18n);
        $meter = (string)$this->meters->list('strom')[0]['id'];
        $this->readings->create('strom', ['meter_id' => $meter, 'date' => '2025-01-01', 'counter' => 1000, 'note' => 'Zähler im Keller / „links“']);
        $this->readings->create('strom', ['meter_id' => $meter, 'date' => '2025-02-01', 'counter' => 1250]);
        // ein PDF über mehrere Stücke des Lesers (1 MiB) und des Schreibers (768 KiB), ein Foto, ein kleines PDF
        $this->bigPdf = "%PDF-1.4\n" . random_bytes(2621440);
        $this->docs = [
            $this->att->store($this->bigPdf, 'bill_pdf'),
            $this->att->store(AttachmentServiceTest::JPEG, 'reading_photo'),
            $this->att->store(AttachmentServiceTest::PDF, 'bill_pdf'),
        ];
    }

    /** @return resource */
    private static function stream(string $json): mixed
    {
        $fp = fopen('php://temp', 'w+b');
        fwrite($fp, $json);
        rewind($fp);
        return $fp;
    }

    /** Alle Dateien des Datenordners (ohne Snapshots) mit Prüfsumme: der Bestand vor und nach einem Versuch. */
    private function stock(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dataDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr((string)$f, strlen($this->dataDir) + 1);
            if (str_starts_with($rel, 'backups/')) continue;
            $out[$rel] = hash_file('sha256', (string)$f);
        }
        ksort($out);
        return $out;
    }

    private function deleteFiles(): void
    {
        foreach ($this->docs as $d) @unlink($this->att->path($d['id']));
    }

    private function assertFilesBack(): void
    {
        self::assertSame(hash('sha256', $this->bigPdf), hash_file('sha256', $this->att->path($this->docs[0]['id'])));
        self::assertSame(AttachmentServiceTest::JPEG, file_get_contents($this->att->path($this->docs[1]['id'])));
        self::assertSame(AttachmentServiceTest::PDF, file_get_contents($this->att->path($this->docs[2]['id'])));
        self::assertSame([], glob($this->dataDir . '/attachments/*.tmp.*') ?: [], 'keine Temp-Dateien');
    }

    /** @return array<string, array{0: \Closure(array): array{0: array, 1: string}}> Sicherung → [Array, JSON-Text] */
    public static function forms(): array
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        return [
            'wie writeBackup' => [fn(array $b) => [$b, json_encode($b, $flags)]],
            'Escapes (\\/, \\u)' => [fn(array $b) => [$b, json_encode($b)]],
            'eingerückt wie die Oberfläche bis 3.14' => [fn(array $b) => [$b, json_encode($b, $flags | JSON_PRETTY_PRINT)]],
            'Hülle von GET /api/backup/export' => [fn(array $b) => [['success' => true, 'data' => $b], json_encode(['success' => true, 'data' => $b], $flags)]],
            'Belege vor dem Index' => [function (array $b) use ($flags): array {
                $r = ['attachment_files' => $b['attachment_files']] + $b;
                return [$r, json_encode($r, $flags)];
            }],
            'base64 mit Zeilenumbrüchen' => [function (array $b) use ($flags): array {
                $b['attachment_files'] = array_map(fn($s) => chunk_split($s, 76, "\n"), $b['attachment_files']);
                return [$b, json_encode($b, $flags)];
            }],
        ];
    }

    #[DataProvider('forms')]
    public function testEveryFormReportsAndRestoresLikeTheArray(\Closure $form): void
    {
        [$array, $json] = $form($this->backups->export());
        $want = $this->backups->import($array, true);
        self::assertSame(3, $want['attachment_files']);
        self::assertEquals($want, $this->backups->importStream(self::stream($json), true), 'Trockenlauf: derselbe Bericht');

        $this->deleteFiles();
        $r = $this->backups->importStream(self::stream($json));
        self::assertSame(3, $r['attachment_files']);
        $this->assertFilesBack();
        self::assertSame('Zähler im Keller / „links“', $this->readings->list('strom')[0]['note']);
    }

    /**
     * Große Töpfe (über mehrere Stücke des Lesers) mit Escapes in Texten liest der Leser wie json_decode, auch wenn eine
     * Grenze des Stücks mitten in einen Text, ein Escape oder einen Beleg fällt (verschobene Anfänge).
     */
    public function testLargePotsWithEscapesReadLikeJsonDecodeAcrossChunks(): void
    {
        $rows = [];
        for ($i = 0; $i < 9000; $i++) {
            $rows[] = ['id' => "r-$i", 'note' => "Zähler \"$i\" \\ Keller/links \u{00e4}\t" . str_repeat('x', $i % 97), 'n' => $i * 1.5, 'ok' => $i % 2 === 0, 'l' => [$i, null]];
        }
        $pdf = "%PDF-1.4\n" . random_bytes(1500000);
        // der letzte Durchgang ohne PCRE-JIT mit winziger Grenze: Der Leser fällt auf den Weg Stück für Stück zurück
        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');
        try {
        foreach ([0, 1, 7, 333, 'ohne PCRE'] as $shift) {
            if ($shift === 'ohne PCRE') {
                ini_set('pcre.jit', '0');
                ini_set('pcre.backtrack_limit', '10');
                $shift = 5;
                self::assertFalse(@preg_match('/(?:[^"\[\]{}]++|"(?:[^"\\\\]++|\\\\.)*+")++/A', str_repeat('"a":1,', 100)), 'Grenze greift');
            }
            $doc = ['backup_version' => '3.0', 'pad' => str_repeat('p', $shift), 'utilities' => ['strom' => ['readings' => $rows]],
                'attachment_files' => ['att_00000000000000ab' => base64_encode($pdf)], 'tail' => ['a' => "\\\"/"]];
            foreach ([0, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, JSON_PRETTY_PRINT] as $flags) {
                $json = json_encode($doc, $flags);
                $got = StreamReader::read(self::stream($json));
                $entry = $got['attachment_files']['att_00000000000000ab'];
                self::assertSame(hash('sha256', $pdf), $entry->sha256, "Beleg, Versatz $shift, Schalter $flags");
                $got['attachment_files']['att_00000000000000ab'] = $doc['attachment_files']['att_00000000000000ab'];
                self::assertSame(json_decode($json, true), $got, "Versatz $shift, Schalter $flags");
            }
        }
        } finally {
            ini_set('pcre.jit', (string)$jit);
            ini_set('pcre.backtrack_limit', (string)$limit);
        }
    }

    /** Wie json_decode gilt der letzte von zwei gleichen Schlüsseln, auch bei einem Beleg. */
    public function testDuplicateKeysCountLikeJsonDecode(): void
    {
        $b = $this->backups->export();
        $id = $this->docs[2]['id'];
        $good = json_encode($b, JSON_UNESCAPED_SLASHES);
        $pair = '"' . $id . '":"' . $b['attachment_files'][$id] . '"';
        self::assertStringContainsString($pair, $good);
        $lastGood = str_replace($pair, '"' . $id . '":"QUJD",' . $pair, $good);
        $lastBad = str_replace($pair, $pair . ',"' . $id . '":"QUJD"', $good);
        // derselbe Behälter zweimal: der zweite gilt ganz (dort ist der Beleg keine Zeichenkette)
        $secondBox = substr($good, 0, -1) . ',"attachment_files":{"' . $id . '":123}}';
        // derselbe Beleg zweimal, der letzte Wert ist kein Text: er gilt (Fund), nicht der Text davor
        $lastNumber = str_replace($pair, $pair . ',"' . $id . '":123', $good);
        foreach (['der letzte gilt (gut)' => $lastGood, 'der letzte gilt (falsch)' => $lastBad, 'der zweite Behälter gilt' => $secondBox,
                  'der letzte ist kein Text' => $lastNumber] as $label => $json) {
            $array = json_decode($json, true);
            try { $want = $this->backups->import($array, true); } catch (BackupInvalidException $e) { $want = $e->problems; }
            try { $got = $this->backups->importStream(self::stream($json), true); } catch (BackupInvalidException $e) { $got = $e->problems; }
            self::assertEquals($want, $got, $label);
        }
        self::assertSame([], $this->backups->importStream(self::stream($lastGood), true)['problems']);
        try {
            $this->backups->importStream(self::stream($lastNumber), true);
            self::fail('der letzte Wert (keine Zeichenkette) übergangen');
        } catch (BackupInvalidException $e) {
            self::assertSame("sha256:$id", $e->problems[0]['problem']);
        }
    }

    /** Kaputt oder abgeschnitten: kein gültiges JSON wie bei json_decode, nichts geschrieben. */
    public function testBrokenAndTruncatedFilesAreRejectedLikeJsonDecode(): void
    {
        $json = json_encode($this->backups->export(), JSON_UNESCAPED_SLASHES);
        $b64 = $this->backups->export()['attachment_files'][$this->docs[0]['id']];
        $at = strpos($json, $b64);
        $cases = [
            'mitten im Beleg abgeschnitten' => substr($json, 0, $at + 100000),
            'am Ende abgeschnitten' => substr($json, 0, -3),
            'mitten in einem Schlüssel' => substr($json, 0, strpos($json, '"readings"') + 4),
            'unbekanntes Escape im Beleg' => substr_replace($json, '\\x', $at + 2000000, 0),
            'Steuerzeichen im Beleg' => substr_replace($json, "\x01", $at + 5, 0),
            'kaputtes \\u im Beleg' => substr_replace($json, '\\u12G4', $at + 5, 0),
        ];
        $before = $this->stock();
        foreach ($cases as $label => $broken) {
            self::assertNull(json_decode($broken, true), "$label: auch json_decode lehnt ab");
            try {
                $this->backups->importStream(self::stream($broken));
                self::fail("$label: angenommen");
            } catch (SyntaxException) {
                self::assertSame($before, $this->stock(), "$label: nichts geschrieben");
            }
        }
        // ein Zeichen über ASCII ist gültiges JSON, aber kein base64: der Beleg ist ungültig (wie bisher)
        $umlaut = substr_replace($json, 'ä', $at + 5, 0);
        try {
            $this->backups->importStream(self::stream($umlaut));
            self::fail('Umlaut im Beleg angenommen');
        } catch (BackupInvalidException $e) {
            self::assertSame('sha256:' . $this->docs[0]['id'], $e->problems[0]['problem']);
        }
        self::assertSame($before, $this->stock());
        self::assertFalse($this->store->exists(BackupService::RESTORE_MARKER));
    }

    /** @return array<string, array{0: \Closure(array): array, 1: string}> präparierte Sicherung → erwarteter Fund */
    public static function prepared(): array
    {
        $exe = "MZ\x90\x00" . str_repeat("\x00", 60);
        $big = "%PDF-1.4\n" . str_repeat('x', AttachmentService::PDF_MAX - 8);
        $entry = fn(string $id, string $bytes, string $mime) => ['id' => $id, 'kind' => 'bill_pdf', 'mime' => $mime,
            'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'created_at' => '2026-12-01T10:00:00+01:00', 'ref' => null];
        return [
            'Pfad mit .. als Kennung des Belegs' => [function (array $b): array {
                $b['attachment_files']['../../evil'] = base64_encode("%PDF-1.4\nevil");
                return $b;
            }, 'unknown:../../evil'],
            'Pfad mit .. in Index und Beleg' => [function (array $b) use ($entry): array {
                $b['attachments'][] = $entry('../x', "%PDF-1.4\nx", 'application/pdf');
                $b['attachment_files']['../x'] = base64_encode("%PDF-1.4\nx");
                return $b;
            }, 'id'],
            'falsche Art: Programm als PDF' => [function (array $b) use ($entry, $exe): array {
                $b['attachments'][] = $entry('att_00000000000000aa', $exe, 'application/pdf');
                $b['attachment_files']['att_00000000000000aa'] = base64_encode($exe);
                return $b;
            }, 'mime:att_00000000000000aa'],
            'falsche Art: PDF als Bild' => [function (array $b) use ($entry): array {
                $b['attachments'][] = $entry('att_00000000000000bb', "%PDF-1.4\nb", 'image/png');
                $b['attachment_files']['att_00000000000000bb'] = base64_encode("%PDF-1.4\nb");
                return $b;
            }, 'mime:att_00000000000000bb'],
            'zu groß: PDF über 10 MB' => [function (array $b) use ($entry, $big): array {
                $b['attachments'][] = $entry('att_00000000000000cc', $big, 'application/pdf');
                $b['attachment_files']['att_00000000000000cc'] = base64_encode($big);
                return $b;
            }, 'size:att_00000000000000cc'],
        ];
    }

    /** Eine Sicherung aus fremder Hand: dieselben Prüfungen auf beiden Wegen, vor dem ersten Schreiben. */
    #[DataProvider('prepared')]
    public function testAPreparedBackupIsRejectedBeforeAnythingIsWritten(\Closure $prepare, string $problem): void
    {
        $bad = $prepare($this->backups->export());
        $before = $this->stock();
        foreach (['Array' => fn() => $this->backups->import($bad), 'Strom' => fn() => $this->backups->importStream(self::stream(json_encode($bad)))] as $way => $run) {
            try {
                $run();
                self::fail("$way: angenommen");
            } catch (BackupInvalidException $e) {
                self::assertContains($problem, array_column($e->problems, 'problem'), "$way: " . json_encode($e->problems));
            }
            self::assertSame($before, $this->stock(), "$way: nichts geschrieben");
            self::assertDirectoryDoesNotExist($this->dataDir . '/backups', "$way: kein Snapshot");
        }
        self::assertSame([], glob(dirname($this->dataDir) . '/evil*') ?: []);
        self::assertSame([], glob($this->dataDir . '/{evil,x}*', GLOB_BRACE) ?: []);
    }

    /** Die Grenze des Körpers gilt beim Lesen, auch ohne angekündigte Länge (413), vor dem ersten Schreiben. */
    public function testTheBodyLimitHoldsWhileReading(): void
    {
        $json = json_encode($this->backups->export(), JSON_UNESCAPED_SLASHES);
        $before = $this->stock();
        try {
            $this->backups->importStream(self::stream($json), false, false, null, strlen($json) - 1,
                static fn(int $max) => new HttpStatusException(413, 'errors.http.tooLarge', ['max' => 1]));
            self::fail('über der Grenze angenommen');
        } catch (HttpStatusException $e) {
            self::assertSame(413, $e->status);
        }
        self::assertSame($before, $this->stock());
        $r = $this->backups->importStream(self::stream($json), true, false, null, strlen($json));
        self::assertSame([], $r['problems'], 'genau an der Grenze geht es');
    }

    /** @return array<string, array{0:int}> */
    public static function abortPoints(): array
    {
        return ['beim ersten Beleg' => [1], 'beim zweiten Beleg' => [2], 'bei den Töpfen' => [5], 'spät bei den Töpfen' => [12]];
    }

    /** Endet das Schreiben mittendrin (Platte voll), steht der alte Bestand; keine Temp-Datei, kein Merker. */
    #[DataProvider('abortPoints')]
    public function testAnAbortMidWriteLeavesTheOldStock(int $at): void
    {
        $json = json_encode($this->backups->export(), JSON_UNESCAPED_SLASHES);
        $this->deleteFiles();
        $this->readings->create('strom', ['meter_id' => (string)$this->meters->list('strom')[0]['id'], 'date' => '2025-03-01', 'counter' => 1500]);
        $before = $this->stock();
        $n = 0;
        $this->store->setWriteGuard(function () use (&$n, $at): void {
            if ($this->store->exists(BackupService::RESTORE_MARKER) && ++$n === $at) throw new \RuntimeException('Platte voll (Probe)');
        });
        try {
            $this->backups->importStream(self::stream($json));
            self::fail('kein Abbruch');
        } catch (\RuntimeException $e) {
            self::assertSame('Platte voll (Probe)', $e->getMessage());
        } finally {
            $this->store->setWriteGuard(null);
        }
        self::assertSame($before, $this->stock(), 'der alte Bestand, Datei für Datei');
        self::assertCount(3, $this->readings->list('strom'));
    }

    /** Durchgang 2 liest jeden Beleg noch einmal und schreibt nur, was genau so geprüft wurde; sonst gilt nichts. */
    public function testTheSecondPassChecksEveryFileAgain(): void
    {
        $b = $this->backups->export();
        $json = json_encode($b, JSON_UNESCAPED_SLASHES);
        $fp = self::stream($json);
        $this->deleteFiles();
        $before = $this->stock();
        $changed = false;
        $this->store->setWriteGuard(function () use ($fp, $b, $json, &$changed): void {
            if ($changed || !$this->store->exists(BackupService::RESTORE_MARKER)) return;
            // zwischen Prüfung und Schreiben ändert sich die Quelle: in jedem Beleg ein Zeichen
            foreach ($b['attachment_files'] as $b64) {
                $pos = strpos($json, $b64) + 4;
                fseek($fp, $pos);
                fwrite($fp, $b64[4] === 'A' ? 'B' : 'A');
            }
            $changed = true;
        });
        try {
            $this->backups->importStream($fp);
            self::fail('geänderte Quelle geschrieben');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('changed between check and write', $e->getMessage());
        } finally {
            $this->store->setWriteGuard(null);
        }
        self::assertSame($before, $this->stock());
        self::assertFalse($this->store->exists(BackupService::RESTORE_MARKER));
    }

    /** „Zurück auf den Stand von …“: gestreamt, mit allen Belegen; die Rotation davor löscht die eingespielte Sicherung nicht. */
    public function testRestoringAnOldSnapshotKeepsItThroughTheRotation(): void
    {
        $name = $this->backups->saveSnapshot();
        $dir = $this->dataDir . '/backups';
        touch("$dir/$name", time() - 86400 * 400);
        for ($i = 1; $i <= 10; $i++) copy("$dir/$name", sprintf('%s/backup_2030-01-%02d_000000.json', $dir, $i));
        $this->deleteFiles();
        $this->backups->restoreSnapshot($name);
        $this->assertFilesBack();
        self::assertFileExists("$dir/$name", 'die eingespielte Sicherung bleibt');
        // die Einstellungen eines Snapshots (Beispielhaushalt verlassen), gestreamt, die Belege überlesen
        self::assertSame(json_decode((string)file_get_contents("$dir/$name"), true)['settings'], $this->backups->snapshotSettings($name));
    }

    /** Der Snapshot schreibt große Belege in Stücken, aneinandergehängt genau base64_encode der Datei. */
    public function testTheSnapshotWritesLargeFilesInPiecesThatJoinUp(): void
    {
        $name = $this->backups->saveSnapshot();
        $raw = json_decode((string)file_get_contents($this->backups->snapshotPath($name)), true);
        self::assertSame(base64_encode($this->bigPdf), $raw['attachment_files'][$this->docs[0]['id']]);
        self::assertEqualsWithDelta(filesize($this->backups->snapshotPath($name)), $this->backups->estimatedSize(), 4096,
            'die geschätzte Größe trifft die Sicherung');
    }
}
