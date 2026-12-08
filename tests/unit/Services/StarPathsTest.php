<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (S) — Sterne auf allen Wegen.
 *
 * Der Marketplace (ehemals HACS) zeigt die Sterne des Repositorys der
 * Integration, nicht die des Energietrackers. README und Projektseite nennen
 * deshalb beide Repositorys. Was das README über die App sagt (Stern und Herz
 * unten in der Seitenleiste), muss zur Fußzeile in index.php passen. Die
 * Projektseite nennt keine Zahl von Sternen (wie `site/tools/build.mjs --check`,
 * hier zusätzlich in der CI).
 */
final class StarPathsTest extends TestCase
{
    private const REPO = 'https://github.com/Bingerminger/energietracker';
    private const INTEGRATION = 'https://github.com/Bingerminger/energietracker-integration';
    private const SUPPORT = 'https://buymeacoffee.com/bingerminger';

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** Abschnitt eines README von der Überschrift bis zur nächsten, ohne Zeilenumbrüche */
    private static function section(string $file, string $heading): string
    {
        $src = (string)file_get_contents(self::root() . '/' . $file);
        self::assertSame(1, preg_match('/^' . preg_quote($heading, '/') . '\n(.*?)(?=^## )/ms', $src, $m), "$file: Abschnitt $heading fehlt");
        return (string)preg_replace('/\s+/', ' ', $m[1]);
    }

    /** @return array<string,string> */
    private static function readmes(): array
    {
        return [
            'README.md' => self::section('README.md', '## Support'),
            'README.de.md' => self::section('README.de.md', '## Unterstützen'),
        ];
    }

    public function testReadmesLinkBothRepositoriesWithTheReason(): void
    {
        $reason = ['README.md' => 'the Marketplace (formerly HACS) shows its stars', 'README.de.md' => 'der Marketplace (ehemals HACS) zeigt deren Sterne'];
        foreach (self::readmes() as $file => $text) {
            self::assertStringContainsString('](' . self::REPO . ')', $text, "$file: Stern ohne Link auf das Repository");
            self::assertStringContainsString('](' . self::INTEGRATION . ')', $text, "$file: Stern ohne Link auf die Integration");
            self::assertStringContainsString($reason[$file], $text, "$file: Grund für den Stern der Integration fehlt");
        }
    }

    /** Das README beschreibt die Fußzeile, wie sie ist: Stern zum Repository, Herz zum Kaffee, neben Hilfe. */
    public function testReadmesDescribeTheFooterAsItIs(): void
    {
        $texts = self::readmes();
        self::assertStringContainsString('the star at the bottom of the sidebar next to Help leads to this repository, the heart next to it to the coffee (on the iPhone under “More”)', $texts['README.md']);
        self::assertStringContainsString('führt der Stern unten in der Seitenleiste neben „Hilfe“ zu diesem Repository, das Herz daneben zum Kaffee (am iPhone unter „Mehr“)', $texts['README.de.md']);

        $shell = (string)file_get_contents(self::root() . '/index.php');
        self::assertSame(1, preg_match('#<div class="sidebar__footer">(.*?)</div>#s', $shell, $m), 'Fußzeile fehlt');
        self::assertStringContainsString('href="#/help"', $m[1]);
        self::assertMatchesRegularExpression('#data-role="footer-star" href="' . preg_quote(self::REPO, '#') . '"#', $m[1]);
        self::assertMatchesRegularExpression('#data-role="footer-heart" href="' . preg_quote(self::SUPPORT, '#') . '"#', $m[1]);
        foreach (self::readmes() as $file => $text) {
            self::assertStringContainsString('](' . self::SUPPORT . ')', $text, "$file: Kaffee ohne Link");
        }
    }

    /** @return array<string,string> */
    private static function pages(): array
    {
        $out = [];
        foreach (['de' => 'site/index.html', 'en' => 'site/en/index.html'] as $lang => $f) {
            $out[$lang] = (string)file_get_contents(self::root() . '/' . $f);
        }
        return $out;
    }

    private static function between(string $html, string $start, string $end): string
    {
        $a = strpos($html, $start);
        self::assertIsInt($a, "Abschnitt $start fehlt");
        $b = strpos($html, $end, $a);
        self::assertIsInt($b, "Ende von $start fehlt");
        return substr($html, $a, $b - $a);
    }

    public function testProjectPageAsksForTheIntegrationStar(): void
    {
        foreach (self::pages() as $lang => $html) {
            // „Mitmachen und unterstützen“: der Eintrag mit dem Stern verlinkt Hauptrepo und Integration
            $mit = self::between($html, 'id="mitmachen"', '</section>');
            self::assertSame(1, preg_match('#<li[^>]*>\s*<svg[^>]*><use href="\#i-stern"/></svg>(.*?)</li>#s', $mit, $star), "$lang: Eintrag mit dem Stern fehlt");
            self::assertStringContainsString('href="' . self::INTEGRATION . '"', $star[1], "$lang: Stern-Eintrag ohne Integration");
            self::assertStringContainsString('href="' . self::REPO . '"', $star[1], "$lang: Stern-Eintrag ohne Hauptrepo");

            // „Mit Home Assistant“: die Infobox nennt das Repository der Integration
            $ha = self::between($html, 'id="home-assistant"', '</section>');
            self::assertSame(1, preg_match('#<div class="infobox infobox--info"[^>]*>(.*?)</div>#s', $ha, $box), "$lang: Infobox fehlt");
            self::assertStringContainsString('href="' . self::INTEGRATION . '"', $box[1], "$lang: Infobox ohne Repository der Integration");
        }
    }

    /** Keine Zahl von Sternen oder Downloads auf der Projektseite (Teil der Regel R4 der Seite) */
    public function testProjectPageShowsNoStarCount(): void
    {
        foreach (self::pages() as $lang => $html) {
            $text = html_entity_decode(strip_tags((string)preg_replace('#<(script|style)\b.*?</\1>#s', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            self::assertSame(0, preg_match('/\d[\d.,]*\s*(?:Sterne|Stars?|Downloads?)\b/iu', $text, $hit), "$lang: Zahl im Text: " . ($hit[0] ?? ''));
        }
    }
}
