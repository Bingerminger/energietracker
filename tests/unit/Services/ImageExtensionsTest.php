<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#97) — Ab PHP 8.6 bringt das Basis-Image `php:8.6-fpm-alpine` kein mbstring mehr mit. Der Dependabot-Lauf
 * baute das Image trotzdem: Rot wurde erst der Rauchtest am laufenden Container (`mb_substr()` fehlte beim Ingest).
 * Seitdem prüft der Bau am Ende der Stufe `base` jede PHP-Erweiterung, die der App-Code aufruft, und bricht ab, wenn
 * eine fehlt. Dieser Test hält die Liste am Code:
 *   - jede Erweiterung, deren Funktionen oder Klassen `src/`, `api.php`, `index.php` oder `router.php` aufrufen, steht
 *     in der Liste (erkannt über die Erweiterungen, die der Testlauf geladen hat: was dort fehlt, sieht er nicht);
 *   - jede Erweiterung der Liste, die der Testlauf kennt, ruft der Code auch auf (keine Altlast);
 *   - die Prüfung steht in der Stufe `base` nach dem Bau von mbstring (beide Ziele erben sie);
 *   - die Installationsanleitung (DE/EN) nennt jede Erweiterung der Liste und mbstring nicht mehr „optional“.
 */
#[CoversNothing]
final class ImageExtensionsTest extends TestCase
{
    /** In jedem PHP ab 8.0 fest eingebaut, nicht abschaltbar */
    private const ALWAYS = ['core', 'date', 'hash', 'json', 'pcre', 'random', 'reflection', 'spl', 'standard'];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function file(string $rel): string
    {
        return (string)file_get_contents(self::root() . '/' . $rel);
    }

    /** @return array{0: list<string>, 1: string} Liste der Bauprüfung und die Stufe base */
    private static function buildCheck(): array
    {
        $docker = self::file('Dockerfile');
        self::assertSame(1, preg_match('/^FROM \S+ AS base\n(.*?)(?=^FROM )/ms', $docker, $stage), 'Stufe base');
        self::assertSame(1, preg_match_all(
            '/php -r \'foreach \(\[([^\]]*)\] as \$e\) if \(!extension_loaded\(\$e\)\) \{ fwrite\(STDERR, "PHP-Erweiterung fehlt: \$e\\\\n"\); exit\(1\); \}\'/',
            $docker, $m), 'genau eine Bauprüfung der Erweiterungen im Dockerfile');
        preg_match_all('/"([a-z0-9_]+)"/', $m[1][0], $names);
        return [$names[1], $stage[1]];
    }

    /**
     * Erweiterungen, deren Funktionen der Code aufruft (Funktionsaufruf oder Name als Zeichenkette, etwa für
     * `function_exists`) oder deren Klassen er voll qualifiziert bzw. per `use` nennt. Kommentare zählen nicht.
     *
     * @return array<string, list<string>> Erweiterung => Fundstellen (Name)
     */
    private static function usedExtensions(): array
    {
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if (str_ends_with((string)$f, '.php')) $files[] = (string)$f;
        foreach (['api.php', 'index.php', 'router.php'] as $f) $files[] = self::root() . "/$f";

        $calls = [];
        $classes = [];
        foreach ($files as $path) {
            $tokens = array_values(array_filter(token_get_all((string)file_get_contents($path)),
                fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
            foreach ($tokens as $i => $t) {
                if (!is_array($t)) continue;
                $prev = $tokens[$i - 1] ?? null;
                $next = $tokens[$i + 1] ?? null;
                if ($t[0] === T_CONSTANT_ENCAPSED_STRING && strlen($t[1]) > 4) {
                    $calls[strtolower(substr($t[1], 1, -1))] = true;
                    continue;
                }
                $name = match ($t[0]) {
                    T_STRING => $t[1],
                    T_NAME_FULLY_QUALIFIED => substr_count($t[1], '\\') === 1 ? substr($t[1], 1) : null,
                    default => null,
                };
                if ($name === null) continue;
                $member = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST], true);
                if ($next === '(' && !$member && !(is_array($prev) && $prev[0] === T_NEW)) $calls[strtolower($name)] = true;
                if ($t[0] === T_NAME_FULLY_QUALIFIED || (is_array($prev) && $prev[0] === T_USE)) $classes[strtolower($name)] = true;
            }
        }

        $out = [];
        foreach (get_loaded_extensions() as $ext) {
            $key = strtolower($ext);
            if (in_array($key, self::ALWAYS, true)) continue;
            $hits = [];
            foreach (get_extension_funcs($ext) ?: [] as $fn) if (isset($calls[strtolower($fn)])) $hits[] = $fn;
            foreach ((new \ReflectionExtension($ext))->getClassNames() as $cls) if (isset($classes[strtolower($cls)])) $hits[] = $cls;
            if ($hits) $out[$key] = $hits;
        }
        return $out;
    }

    public function testTheBuildChecksEveryExtensionTheAppCalls(): void
    {
        [$list] = self::buildCheck();
        self::assertContains('mbstring', $list, 'mbstring fehlt im Basis-Image ab 8.6 (#97)');
        $used = self::usedExtensions();
        self::assertArrayHasKey('mbstring', $used, 'die Suche greift nicht mehr (mbstring nicht gefunden)');
        $missing = array_diff(array_keys($used), $list);
        self::assertSame([], array_values($missing), 'Bauprüfung im Dockerfile ohne: ' . json_encode(array_intersect_key($used, array_flip($missing))));
        $loaded = array_map('strtolower', get_loaded_extensions());
        $stale = array_values(array_filter($list, fn($e) => in_array($e, $loaded, true) && !isset($used[$e])));
        self::assertSame([], $stale, 'Bauprüfung nennt Erweiterungen, die der Code nicht aufruft');
        $sorted = $list;
        sort($sorted);
        self::assertSame($sorted, $list, 'Liste alphabetisch');
    }

    public function testTheCheckRunsInTheSharedStageAfterMbstringIsBuilt(): void
    {
        [, $base] = self::buildCheck();
        $install = strpos($base, '&& docker-php-ext-install mbstring');
        $check = strpos($base, 'PHP-Erweiterung fehlt');
        self::assertIsInt($install, 'mbstring wird in der Stufe base gebaut');
        self::assertIsInt($check, 'die Prüfung steht in der Stufe base (Standard und ohne root erben sie)');
        self::assertGreaterThan($install, $check, 'erst bauen, dann prüfen');
        // ein Befehl: die Prüfung ist Teil desselben RUN wie der Bau, nicht abschaltbar über einen Cache-Treffer davor
        $run = substr($base, (int)strrpos(substr($base, 0, $install), 'RUN '), $check - (int)strrpos(substr($base, 0, $install), 'RUN '));
        self::assertDoesNotMatchRegularExpression('/\n\S/', $run, 'Bau und Prüfung in einem RUN');
    }

    public function testTheInstallationGuideNamesTheExtensions(): void
    {
        [$list] = self::buildCheck();
        foreach (['docs/betrieb/installation.md' => 'PHP-Erweiterungen', 'docs/en/betrieb/installation.md' => 'PHP extensions'] as $rel => $label) {
            // Spalten „Mindestens“ und „Empfohlen“; die Spalte „Zweck“ zählt nicht (sie nennt Erweiterungen auch beim Zweck)
            self::assertSame(1, preg_match('/^\| ' . preg_quote($label, '/') . ' \|([^|]*)\|([^|]*)\|/mu', self::file($rel), $row), "$rel: Zeile $label");
            foreach ($list as $ext) self::assertStringContainsString("`$ext`", $row[1] . $row[2], "$rel: $ext");
            self::assertStringContainsString('`mbstring`', $row[1], "$rel: mbstring unter „Mindestens“");
            self::assertDoesNotMatchRegularExpression('/`mbstring` \*\(optional\)\*/u', $row[1], "$rel: mbstring ist Pflicht");
        }
    }

    /**
     * Bis v3.14 sagte die Anleitung, der PDF-Bericht bleibe ohne `iconv` funktionsfähig. Der PDF-Writer ruft `iconv()`
     * aber ohne Prüfung auf; fehlt die Erweiterung, bricht der Aufruf ab (`@` unterdrückt keinen Error). Bekommt der
     * Writer eine Prüfung, muss der Satz in der Anleitung mit.
     */
    public function testTheGuideSaysThePdfNeedsIconv(): void
    {
        $writer = self::file('src/Services/Pdf/PdfWriter.php');
        self::assertStringContainsString("@iconv('UTF-8', 'UTF-16BE//IGNORE'", $writer);
        self::assertStringNotContainsString("function_exists('iconv')", $writer, 'Writer prüft iconv jetzt: Anleitung anpassen');
        foreach (['docs/betrieb/installation.md' => 'ohne `iconv` bricht er ab', 'docs/en/betrieb/installation.md' => 'without `iconv` it stops'] as $rel => $say) {
            $text = (string)preg_replace('/\s+/u', ' ', self::file($rel));
            self::assertStringContainsString($say, $text, $rel);
            self::assertDoesNotMatchRegularExpression('/fehlt es, bleibt der Bericht funktionsfähig|if it is missing, the report stays functional/u', $text, $rel);
        }
    }
}
