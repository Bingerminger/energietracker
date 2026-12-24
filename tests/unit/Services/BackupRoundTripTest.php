<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupInvalidException;
use Energietracker\Services\BackupService;
use Energietracker\Tests\Services\Mcp\McpReadTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.13.0 — Der eigene Export lässt sich unverändert wieder einspielen: an jedem Beispielhaushalt (Schaufenster und vier
 * Personas) und an beiden Testhaushalten (unordentlich, mit Verträgen, die nicht glatt laufen). Die Testhaushalte kommen
 * hier wie in ihren eigenen Tests direkt in die Dateien, nicht über den Import; der Trockenlauf des eigenen Exports
 * meldet trotzdem nichts, das Einspielen ändert nichts, und ein zweiter Export ist derselbe.
 */
#[CoversClass(BackupService::class)]
final class BackupRoundTripTest extends McpReadTestCase
{
    /** @return array<string, array{0:string}> */
    public static function households(): array
    {
        return ['Schaufenster' => ['demo'], 'Eigenheim klassisch' => ['eigenheim-klassisch'], 'Eigenheim modern' => ['eigenheim-modern'],
            'ETW Fernwärme' => ['etw-fernwaerme'], 'Mieterin' => ['mieterin'], 'Wohnung mit Balkonkraftwerk' => ['wohnung-balkonkraftwerk'], 'unordentlicher Testhaushalt' => ['messy'],
            'Testhaushalt mit Verträgen, die nicht glatt laufen' => ['edge']];
    }

    #[DataProvider('households')]
    public function testTheOwnExportImportsUnchanged(string $id): void
    {
        match ($id) {
            'messy' => $this->messy(),
            'edge'  => $this->edge(),
            default => $this->persona($id),
        };
        $backup = new BackupService($this->store, $this->i18n);
        $first = $backup->export(true);
        try {
            $report = $backup->import($first, true);
        } catch (BackupInvalidException $e) {
            self::fail("$id: eigener Export abgewiesen: " . json_encode($e->problems, JSON_UNESCAPED_UNICODE));
        }
        self::assertSame([], $report['problems']);
        $backup->import($first);
        $second = $backup->export(true);
        unset($first['exported_at'], $second['exported_at']);
        foreach (array_keys($first) as $k) self::assertSame($first[$k], $second[$k], "$id: Topf $k nach der Rundreise anders");
        self::assertSame(array_keys($first), array_keys($second));
    }

    /**
     * v3.15.0 (Paket res) — dieselbe Rundreise gestreamt, mit Belegen jeder Art (Foto, Rechnung, Abrechnung, Posteingang,
     * Sonstiges) und jedes Typs (JPEG, PNG, WebP, PDF): Der Trockenlauf des gestreamten Exports berichtet wie der des
     * Arrays, und eine gespeicherte Sicherung bringt nach dem Löschen aller Belegdateien jeden Topf und jedes Byte zurück.
     */
    #[DataProvider('households')]
    public function testTheStreamedRoundTripBringsEveryPotAndEveryFileBack(string $id): void
    {
        match ($id) {
            'messy' => $this->messy(),
            'edge'  => $this->edge(),
            default => $this->persona($id),
        };
        $att = new \Energietracker\Services\AttachmentService($this->store, $this->settings, $this->i18n);
        $png = "\x89PNG\r\n\x1A\n" . random_bytes(200);
        $webp = 'RIFF' . "\0\0\0\0" . 'WEBPVP8 ' . random_bytes(200);
        foreach ([['reading_photo', AttachmentServiceTest::JPEG], ['reading_photo', $png], ['other', $webp], ['bill_pdf', AttachmentServiceTest::PDF],
                  ['statement_pdf', "%PDF-1.7\n" . random_bytes(1500000)], ['inbox_pdf', "%PDF-1.4\n" . random_bytes(300)]] as [$kind, $bytes]) {
            $att->store($bytes, $kind);
        }
        $backup = new BackupService($this->store, $this->i18n);
        $first = $backup->export(true);
        $out = '';
        $backup->streamExport(function (string $s) use (&$out): void { $out .= $s; });
        $fp = fopen('php://temp', 'w+b');
        fwrite($fp, $out);
        rewind($fp);
        self::assertEquals($backup->import($first, true), $backup->importStream($fp, true), "$id: Trockenlauf gestreamt wie das Array");

        $name = $backup->saveSnapshot();
        foreach (glob($this->dataDir . '/attachments/*') ?: [] as $f) unlink($f);
        $backup->restoreSnapshot($name);
        $second = $backup->export(true);
        unset($first['exported_at'], $second['exported_at']);
        self::assertGreaterThanOrEqual(6, count($first['attachment_files']));
        foreach (array_keys($first) as $k) self::assertSame($first[$k], $second[$k], "$id: Topf $k nach der gestreamten Rundreise anders");
    }
}
