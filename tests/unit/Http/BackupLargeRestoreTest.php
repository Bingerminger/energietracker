<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (Paket res) — Eine Sicherung, die größer ist als der Speicher von PHP, lässt sich einspielen: hochgeladen und
 * als gespeicherte Sicherung auf dem Server. Bis v3.14 brauchte das Einspielen rund das Zweieinhalbfache der Sicherung
 * im Speicher (gemessen 692 MB für 280 MB) und brach mit der PHP-Vorgabe 128 MB schon ab rund 35 MB ab.
 *
 * Hier: sechs PDFs zu 9 MiB (Sicherung rund 72 MB) mit `memory_limit = 32M`. Dazu „Sicherung herunterladen“ als Datei
 * (`?download=1`), kaputtes JSON (400 wie bisher), und `GET /api/attachments` nennt Größe und Grenze fürs Hochladen.
 */
#[CoversNothing]
final class BackupLargeRestoreTest extends HttpServerTestCase
{
    private const FILES = 6;
    private const SIZE = 9 * 1048576;

    /** @var array<string,string> Kennung → sha256 */
    private array $pdfs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->serverIni = ['memory_limit' => '32M'];
        $this->requestTimeout = 60;
        $this->startServer();
        // erfundene PDFs, an einem Vertrag (sonst räumt die Aufräumung sie nach 24 Stunden als verwaist ab)
        mkdir($this->dataDir . '/attachments', 0755, true);
        $index = [];
        for ($i = 0; $i < self::FILES; $i++) {
            $id = 'att_' . bin2hex(random_bytes(8));
            $bytes = "%PDF-1.4\n" . random_bytes(self::SIZE - 9);
            file_put_contents($this->dataDir . "/attachments/$id.pdf", $bytes);
            $this->pdfs[$id] = hash('sha256', $bytes);
            $index[] = ['id' => $id, 'kind' => 'bill_pdf', 'mime' => 'application/pdf', 'size' => strlen($bytes), 'sha256' => $this->pdfs[$id],
                'created_at' => date('c'), 'ref' => ['type' => 'contract', 'utility' => 'strom', 'id' => 'c_probe'], 'original_name' => "Rechnung-$i.pdf"];
        }
        file_put_contents($this->dataDir . '/attachments.json', json_encode($index));
    }

    private function deleteFiles(): void
    {
        foreach (array_keys($this->pdfs) as $id) unlink($this->dataDir . "/attachments/$id.pdf");
    }

    private function assertFilesBack(string $label): void
    {
        foreach ($this->pdfs as $id => $sha) self::assertSame($sha, @hash_file('sha256', $this->dataDir . "/attachments/$id.pdf") ?: null, "$label: $id");
        self::assertSame([], glob($this->dataDir . '/attachments/*.tmp.*') ?: [], "$label: keine Temp-Datei");
    }

    /** POST mit einer Datei als Körper, gestreamt (der Test hält sie nicht im Speicher). @return array{status:int, data:mixed, code:?string, body:string} */
    private function postFile(string $path, string $file): array
    {
        $u = parse_url($this->base);
        $s = stream_socket_client("tcp://{$u['host']}:{$u['port']}", $errno, $errstr, 10);
        self::assertNotFalse($s, $errstr);
        fwrite($s, "POST $path HTTP/1.1\r\nHost: {$u['host']}:{$u['port']}\r\nContent-Type: application/json\r\nContent-Length: " . filesize($file)
            . "\r\nOrigin: {$this->base}\r\nX-ET-Language: de\r\nConnection: close\r\n\r\n");
        $fp = fopen($file, 'rb');
        stream_copy_to_stream($fp, $s);
        fclose($fp);
        stream_set_timeout($s, 60);
        $raw = (string)stream_get_contents($s);
        fclose($s);
        [$head, $body] = array_pad(explode("\r\n\r\n", $raw, 2), 2, '');
        preg_match('#^HTTP/\S+\s+(\d+)#', $head, $m);
        $j = json_decode($body, true);
        return ['status' => (int)($m[1] ?? 0), 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null, 'body' => substr($body, 0, 500) . ' ' . $this->serverLogTail(800)];
    }

    public function testABackupLargerThanTheMemoryLimitRestoresByUploadAndFromTheServer(): void
    {
        // vorher: die Seite kennt Größe und Grenze
        $att = $this->json('GET', '/api/attachments');
        self::assertGreaterThan(self::FILES * self::SIZE * 4 / 3, $att['backup']['size_bytes']);
        self::assertSame(256 * 1048576, $att['backup']['upload_max_bytes'], 'post_max_size des Testservers (256M) unter der App-Grenze (1 GB)');

        $snap = $this->json('POST', '/api/backup/snapshot', []);
        self::assertIsString($snap['file'] ?? null, json_encode($snap));

        // „Sicherung herunterladen“: eine Datei ohne Hülle, gestreamt
        $file = $this->dataDir . '.backup.json';
        $in = fopen($this->base . '/api/backup/export?download=1', 'rb');
        $headers = implode("\n", $http_response_header ?? []);
        $out = fopen($file, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        try {
            self::assertMatchesRegularExpression('/^Content-Disposition: attachment; filename="energietracker-backup-\d{4}-\d{2}-\d{2}\.json"/mi', $headers);
            self::assertSame('{"backup_version":"3.0"', (string)file_get_contents($file, false, null, 0, 23), 'ohne Hülle');
            self::assertGreaterThan(70 * 1048576, filesize($file), 'größer als der Speicher von PHP (32 MB)');
            self::assertEqualsWithDelta(filesize($file), $att['backup']['size_bytes'], 8192, 'geschätzte Größe');

            // hochladen: Trockenlauf und Einspielen, die Belege fehlen vorher
            $this->deleteFiles();
            $dry = $this->postFile('/api/backup/import?dry_run=1', $file);
            self::assertSame(200, $dry['status'], $dry['body']);
            self::assertSame(self::FILES, $dry['data']['attachment_files']);
            self::assertFileDoesNotExist($this->dataDir . '/attachments/' . array_key_first($this->pdfs) . '.pdf', 'der Trockenlauf schreibt nichts');
            $r = $this->postFile('/api/backup/import', $file);
            self::assertSame(200, $r['status'], $r['body']);
            $this->assertFilesBack('hochgeladen');

            // gespeicherte Sicherung auf dem Server
            $this->deleteFiles();
            $r = $this->request('POST', '/api/backup/snapshots/' . rawurlencode($snap['file']) . '/restore', ['Content-Type: application/json', "Origin: {$this->base}"], '{}');
            self::assertSame(200, $r['status'], substr($r['body'], 0, 500) . $this->serverLogTail(800));
            $this->assertFilesBack('vom Server');
        } finally {
            @unlink($file);
        }
    }

    /** Kaputtes JSON: 400 mit demselben Schlüssel wie bisher die Pipeline, auch ohne JSON-Typ; nichts eingespielt. */
    public function testBrokenJsonIsStillABadRequest(): void
    {
        foreach (['application/json', 'text/plain'] as $type) {
            $r = $this->request('POST', '/api/backup/import', ["Content-Type: $type", "Origin: {$this->base}"], '{"backup_version":"3.0","settings":{');
            self::assertSame(400, $r['status'], "$type: " . $r['body']);
            self::assertSame('errors.http.bodyInvalid', json_decode($r['body'], true)['code'] ?? null, $type);
        }
        $r = $this->request('POST', '/api/backup/import', ['Content-Type: application/json', "Origin: {$this->base}"], '');
        self::assertSame(400, $r['status'], 'leer: wie bisher „Kein backup_version-Feld“');
        self::assertDirectoryDoesNotExist($this->dataDir . '/backups');
    }
}
