<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Backup\Base64Stream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (Paket res) — base64 in Stücken dekodiert genau wie `base64_decode($text, true)` über den ganzen Text: dieselben
 * Bytes, und ungültig, wo base64_decode false liefert (Leerraum, Füllzeichen in der Mitte, zu viele Füllzeichen, ein Zeichen
 * außerhalb des Alphabets, ein einzelnes Zeichen am Ende), an jeder Stelle geteilt.
 */
#[CoversClass(Base64Stream::class)]
final class BackupBase64StreamTest extends TestCase
{
    /** @param list<string> $pieces @return string|false */
    private static function stream(array $pieces): string|false
    {
        $out = '';
        $s = new Base64Stream(function (string $b) use (&$out): void { $out .= $b; });
        foreach ($pieces as $p) $s->feed($p);
        return $s->finish() ? $out : false;
    }

    /** Alle Texte bis fünf Zeichen aus einem kleinen Alphabet, an jeder Stelle geteilt und Zeichen für Zeichen. */
    public function testEveryShortTextDecodesLikeBase64DecodeWhereverItIsSplit(): void
    {
        $alphabet = ['Q', 'U', 'J', '=', ' ', "\n", "\f", '!'];
        $texts = [''];
        $level = [''];
        for ($len = 1; $len <= 5; $len++) {
            $next = [];
            foreach ($level as $t) foreach ($alphabet as $c) $next[] = $t . $c;
            array_push($texts, ...$next);
            $level = $next;
        }
        $wrong = [];
        foreach ($texts as $t) {
            $want = base64_decode($t, true);
            $cuts = [[$t], str_split($t) ?: ['']];
            for ($k = 1; $k < strlen($t); $k++) $cuts[] = [substr($t, 0, $k), substr($t, $k)];
            foreach ($cuts as $pieces) {
                if (self::stream($pieces) !== $want) { $wrong[] = json_encode($pieces); break; }
            }
            if (count($wrong) >= 10) break;
        }
        self::assertSame([], $wrong);
        self::assertGreaterThan(30000, count($texts));
    }

    /** Echte Dateien als base64, mit Zeilenumbrüchen, ohne Füllzeichen oder verdorben, in zufälligen Stücken. */
    public function testLongTextsInRandomPiecesDecodeLikeBase64Decode(): void
    {
        mt_srand(315);
        for ($i = 0; $i < 300; $i++) {
            $b64 = base64_encode(random_bytes(mt_rand(0, 5000)));
            $variant = match ($i % 5) {
                0 => $b64,
                1 => chunk_split($b64, 76, "\r\n"),
                2 => rtrim($b64, '='),
                3 => $b64 === '' ? '=' : substr_replace($b64, '=', mt_rand(0, strlen($b64) - 1), 0),
                default => $b64 === '' ? '*' : substr_replace($b64, '*', mt_rand(0, strlen($b64) - 1), 1),
            };
            $pieces = [];
            for ($p = 0; $p < strlen($variant);) {
                $n = mt_rand(0, 3) === 0 ? mt_rand(1, 3) : mt_rand(1, 700);
                $pieces[] = substr($variant, $p, $n);
                $p += $n;
            }
            self::assertSame(base64_decode($variant, true), self::stream($pieces), "Fall $i (Art " . ($i % 5) . ')');
        }
    }
}
