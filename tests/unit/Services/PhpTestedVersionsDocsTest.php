<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (GitHub #121) — Mit welchen PHP-Versionen die App geprüft ist, sagen README, Webserver-Anleitung und
 * API-Referenz (DE und EN) mit derselben Spanne „8.4 bis 8.6“. Bis v3.14 stand in der Anleitung „8.4 und 8.5“, obwohl
 * die App lokal schon unter 8.6 lief. Der Test hält:
 *   - jede Stelle nennt eine Spanne, alle dieselbe;
 *   - die untere Grenze ist die Mindestversion aus `composer.json` (wie PhpMinimumVersionTest);
 *   - die obere liegt nicht unter der höchsten Version, die die CI prüft (`.github/workflows/ci.yml`); kommt 8.6 in die
 *     Matrix, bleibt er grün, fällt eine geprüfte Version aus der Doku, wird er rot;
 *   - die alte Angabe „8.4 und 8.5“ steht nirgends mehr;
 *   - die API-Referenz sagt, dass `php -S` ab 8.6 einen zu großen Körper selbst mit 413 beantwortet
 *     (UploadFormAndSizeEndpointTest prüft das Verhalten).
 */
#[CoversNothing]
final class PhpTestedVersionsDocsTest extends TestCase
{
    /** Datei => Muster mit zwei Gruppen (untere, obere Grenze), mindestens einmal vorhanden */
    private const SPOTS = [
        'README.md'                    => 'tested with (\d+\.\d+) to (\d+\.\d+)',
        'README.de.md'                 => 'geprüft mit (\d+\.\d+) bis (\d+\.\d+)',
        'docs/betrieb/webserver.md'    => 'geprüft mit (\d+\.\d+) bis (\d+\.\d+)',
        'docs/en/betrieb/webserver.md' => 'tested with (\d+\.\d+) to (\d+\.\d+)',
        'docs/referenz/api.md'         => 'geprüft mit (\d+\.\d+) bis (\d+\.\d+)',
        'docs/en/referenz/api.md'      => 'tested with (\d+\.\d+) to (\d+\.\d+)',
    ];

    private static function text(string $rel): string
    {
        return (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel));
    }

    /** @return list<string> alle PHP-Versionen der CI (Matrix `php: [...]` und feste `php-version: "x.y"`) */
    private static function ciVersions(): array
    {
        $yml = (string)file_get_contents(dirname(__DIR__, 3) . '/.github/workflows/ci.yml');
        preg_match_all('/^\s*php:\s*\[([^\]]*)\]/m', $yml, $lists);
        preg_match_all('/php-version:\s*"(\d+\.\d+)"/', $yml, $fixed);
        $out = $fixed[1];
        foreach ($lists[1] as $l) {
            preg_match_all('/"(\d+\.\d+)"/', $l, $v);
            $out = [...$out, ...$v[1]];
        }
        return array_values(array_unique($out));
    }

    public function testEverySpotNamesTheSameTestedRange(): void
    {
        $composer = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/composer.json'), true);
        self::assertSame(1, preg_match('/^>=(\d+\.\d+)$/', (string)($composer['require']['php'] ?? ''), $m));
        $min = $m[1];
        $ci = self::ciVersions();
        self::assertNotEmpty($ci, 'ci.yml: keine PHP-Version gefunden (Suche greift nicht mehr)');

        $ranges = [];
        foreach (self::SPOTS as $rel => $pattern) {
            $n = preg_match_all('/' . $pattern . '/u', self::text($rel), $found, PREG_SET_ORDER);
            self::assertGreaterThan(0, $n, "$rel: „{$pattern}“ fehlt");
            foreach ($found as $f) $ranges["$rel: {$f[0]}"] = [$f[1], $f[2]];
        }
        $distinct = array_values(array_unique(array_map(fn($r) => implode('-', $r), $ranges)));
        self::assertCount(1, $distinct, 'verschiedene Spannen: ' . json_encode($ranges, JSON_UNESCAPED_UNICODE));
        [$low, $high] = explode('-', $distinct[0]);
        self::assertSame($min, $low, 'untere Grenze = Mindestversion aus composer.json');
        foreach ($ci as $v) {
            self::assertTrue(version_compare($high, $v, '>='), "die CI prüft $v, die Doku nennt nur bis $high");
            self::assertTrue(version_compare($v, $min, '>='), "die CI prüft $v unter der Mindestversion $min");
        }
    }

    public function testTheOldRangeIsGone(): void
    {
        foreach (array_keys(self::SPOTS) as $rel) {
            self::assertDoesNotMatchRegularExpression('/(geprüft mit|tested with) \d+\.\d+ (und|and) \d+\.\d+/u', self::text($rel), "$rel: alte Angabe");
        }
    }

    public function testTheApiReferenceNamesTheOwn413OfTheDevelopmentServer(): void
    {
        foreach (['docs/referenz/api.md' => 'Ab PHP 8.6 antwortet', 'docs/en/referenz/api.md' => 'from PHP 8.6 on it answers'] as $rel => $phrase) {
            $text = self::text($rel);
            self::assertSame(1, preg_match('/^.*\| (Größe|Size) \|(.*)$/mu', (string)file_get_contents(dirname(__DIR__, 3) . "/$rel"), $row), "$rel: Zeile Größe");
            $cell = (string)preg_replace('/\s+/u', ' ', $row[2]);
            foreach (['`php -S`', $phrase, '`413`', '`post_max_size`', 'errors.attachment.size'] as $want) {
                self::assertStringContainsString($want, $cell, "$rel (Größe): $want");
            }
            self::assertMatchesRegularExpression('/^\| `413` \|(?=.*`php -S`)(?=.*PHP 8\.6).*$/mu', (string)file_get_contents(dirname(__DIR__, 3) . "/$rel"), "$rel: Statuszeile 413");
            self::assertMatchesRegularExpression('/`errors\.attachment\.size`; (unter|under) `php -S` (ab PHP 8\.6|from PHP 8\.6 on)/u', $text, "$rel: Zeile 400 verweist auf den 413");
        }
    }
}
