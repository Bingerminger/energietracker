<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Http\Request;
use Energietracker\Http\UploadBody;
use Energietracker\Support\LocalizedException;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1033) — Die Meldung der App über `post_max_size`, ohne Server.
 *
 * Bis PHP 8.5 prüfte das UploadFormAndSizeEndpointTest über den eingebauten Server. Ab 8.6 beantwortet `php -S`
 * solche Anfragen selbst mit 413, die App sieht sie dort nicht. Unter PHP-FPM (Docker-Image) und Apache kommt die
 * Anfrage an, und die App nennt die Grenze (gemessen im Image unter 8.6, 09.12.2026). Diese Regel hält der Test hier
 * unter jeder Version fest: Die angekündigte Länge entscheidet vor dem Körper, roh und als Formular; ein angekündigter,
 * aber leer angekommener Körper heißt ebenso „zu groß“.
 */
final class UploadBodyLimitTest extends TestCase
{
    private array $server = [];
    private array $files = [];

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->files = $_FILES;
        $_FILES = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/api/inbox';
        unset($_SERVER['CONTENT_LENGTH'], $_SERVER['HTTP_CONTENT_LENGTH'], $_SERVER['CONTENT_TYPE'], $_SERVER['HTTP_CONTENT_TYPE']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_FILES = $this->files;
    }

    private static function postMax(): int
    {
        $v = trim((string)ini_get('post_max_size'));
        $n = (int)$v;
        $bytes = match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
        if ($bytes <= 0) self::markTestSkipped('post_max_size ohne Grenze');
        return $bytes;
    }

    /** @return array{key:string, params:array} */
    private static function rejection(string $contentType, int $length): array
    {
        $_SERVER['CONTENT_TYPE'] = $contentType;
        $_SERVER['CONTENT_LENGTH'] = (string)$length;
        try {
            UploadBody::read(new Request());
        } catch (LocalizedException $e) {
            return ['key' => $e->key, 'params' => $e->params];
        }
        self::fail("$contentType mit $length Bytes angenommen");
    }

    public function testABodyOverPostMaxSizeNamesThatLimitAsFormAndRaw(): void
    {
        $max = self::postMax();
        $want = ['key' => 'errors.attachment.size', 'params' => ['max' => max(1, intdiv($max, 1048576))]];
        self::assertSame($want, self::rejection('multipart/form-data; boundary=grenze', $max + 1), 'Formular');
        self::assertSame($want, self::rejection('application/pdf', $max + 1), 'roh');
        self::assertSame($want, self::rejection('application/pdf', $max + 2621440), 'roh, 2,5 MB darüber');
    }

    /** Angekündigt, aber leer angekommen: eine Grenze vor der App, ebenfalls „zu groß“, nicht „falscher Typ“. */
    public function testAnAnnouncedButEmptyRawBodyIsTooLarge(): void
    {
        $max = self::postMax();
        self::assertSame(['key' => 'errors.attachment.size', 'params' => ['max' => max(1, intdiv($max, 1048576))]],
            self::rejection('application/pdf', 4096));
    }

    /** Gegenprobe: an der Grenze selbst und ohne Längenangabe keine Ablehnung wegen der Größe. */
    public function testAtTheLimitAndWithoutLengthNothingIsRejectedForSize(): void
    {
        $max = self::postMax();
        $_SERVER['CONTENT_TYPE'] = 'multipart/form-data; boundary=grenze';
        $_SERVER['CONTENT_LENGTH'] = (string)$max;
        self::assertSame(['', null], UploadBody::read(new Request()), 'Formular genau an der Grenze, ohne Datei');
        unset($_SERVER['CONTENT_LENGTH']);
        $_SERVER['CONTENT_TYPE'] = 'application/pdf';
        self::assertSame(['', null], UploadBody::read(new Request()), 'roh ohne Längenangabe');
    }
}
