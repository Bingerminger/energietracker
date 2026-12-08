<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Was die UI-Referenz (Abschnitt Hilfe und „Handbuch in der App“) über die Hilfe im neuen Stil sagt, hält
 * dieser Test gegen Code und Katalog, je DE und EN: die sechs Abschnitte der Startseite und die sechs Kacheln mit den
 * Namen aus dem Katalog, „beim Öffnen zugeklappt“, die Schwellen der Regel für kurze Seiten (lib/blocks.js) und der
 * Suche über das Handbuch (views/help.js), die Namen der Knöpfe „Alle auf-/zuklappen“, Druck offen (print.css).
 * Das Verhalten selbst prüfen tests/help-blocks.test.mjs und tests/help-layout.test.mjs.
 */
#[CoversNothing]
final class HelpFoldsDocsTest extends TestCase
{
    /** @return array<string, array{0:string, 1:string}> Sprache → [Sprache, Datei] */
    public static function langs(): array
    {
        return ['de' => ['de', 'docs/referenz/ansichten.md'], 'en' => ['en', 'docs/en/referenz/ansichten.md']];
    }

    private const CLOSED = ['de' => 'Beim Öffnen der Seite sind alle zugeklappt', 'en' => 'When the page opens, all of them are collapsed'];
    private const TWO_CHARS = ['de' => 'ab zwei Zeichen', 'en' => 'from two characters on'];
    private const SHORT = [
        'de' => 'Seiten mit weniger als zwei Abschnitten oder weniger als 1500 Zeichen Text in den Abschnitten bleiben offen',
        'en' => 'Pages with fewer than two sections or fewer than 1500 characters of text in the sections stay open',
    ];
    private const PAPER = ['de' => 'Auf Papier steht alles offen', 'en' => 'On paper everything is open'];
    private const TILE_LABEL = ['de' => 'Kacheln mit Summen:', 'en' => 'Tiles with totals:'];
    private const TOC = ['de' => 'Seit v3.14.0 ist es beim Öffnen der Seite zugeklappt', 'en' => 'Since v3.14.0 it is collapsed when the page opens'];
    private const SECTIONS = ['help.setup.title', 'help.docs.title', 'help.cases.title', 'help.glossary.title', 'help.support.title', 'help.privacy.title'];
    private const TILES = ['help.setup.title', 'functions.title', 'setups.title', 'onboarding.map.title', 'help.doc.handbook', 'help.cases.title', 'help.glossary.title'];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function value(string $lang, string $key): string
    {
        $n = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
        foreach (explode('.', $key) as $k) $n = is_array($n) ? ($n[$k] ?? null) : null;
        self::assertIsString($n, "$lang: $key im Katalog");
        return $n;
    }

    private static function flat(string $s): string
    {
        return (string)preg_replace('/\s+/u', ' ', str_replace('**', '', $s));
    }

    private static function file(string $rel): string
    {
        return (string)file_get_contents(self::root() . "/$rel");
    }

    #[DataProvider('langs')]
    public function testTheHelpPageIsDescribedWithItsSectionsAndTilesAsTheCatalogNamesThem(string $lang, string $doc): void
    {
        $text = self::flat(self::file($doc));
        self::assertStringContainsString('doc-claim: help-folds', $text);
        $claim = substr($text, (int)strpos($text, 'doc-claim: help-folds'), 3200);
        $sections = implode(', ', array_map(fn($k) => self::value($lang, $k), self::SECTIONS));
        self::assertStringContainsString($sections . '.', $claim, "$lang: die sechs Abschnitte in der Reihenfolge der Seite");
        // die Kacheln in der Reihenfolge der Seite (ihr Absatz beginnt mit dem Wort für „Kacheln“)
        $start = strpos($claim, self::TILE_LABEL[$lang]);
        self::assertNotFalse($start, "$lang: Absatz der Kacheln");
        $tiles = substr($claim, (int)$start, 260);
        $last = -1;
        foreach (self::TILES as $key) {
            $pos = strpos($tiles, self::value($lang, $key), $last + 1);
            self::assertNotFalse($pos, "$lang: Kachel $key steht im Absatz, nach der vorigen");
            $last = (int)$pos;
        }
        self::assertStringContainsString(self::CLOSED[$lang], $claim);
        self::assertStringContainsString(self::TWO_CHARS[$lang], $claim);
        self::assertStringContainsString('#/help?term=hdd', $claim);
        self::assertStringContainsString(self::value($lang, 'blocks.openAll'), $claim);
        self::assertStringContainsString(self::value($lang, 'blocks.closeAll'), $claim);
        self::assertStringContainsString(self::value($lang, 'setups.block.detail'), $claim);
    }

    #[DataProvider('langs')]
    public function testTheHandbookPageIsDescribedWithTheRuleForShortPagesAndPrint(string $lang, string $doc): void
    {
        $text = self::flat(self::file($doc));
        $overview = [
            'de' => 'Folgen vor der ersten Überschrift auf den ersten Absatz noch 1500 Zeichen Text oder mehr, stehen sie in einem eigenen Abschnitt „' . self::value('de', 'blocks.overview') . '“',
            'en' => 'before the first heading, 1500 characters of text or more follow the first paragraph, they sit in a section of their own, “' . self::value('en', 'blocks.overview') . '”',
        ];
        foreach ([self::CLOSED[$lang], self::SHORT[$lang], self::PAPER[$lang], self::TOC[$lang], $overview[$lang]] as $claim) {
            self::assertStringContainsString($claim, $text, $lang);
        }
        self::assertSame(2, substr_count($text, self::CLOSED[$lang]), "$lang: einmal für die Hilfe, einmal für das Handbuch");
    }

    public function testTheNumbersInTheDocsAreTheOnesInTheCode(): void
    {
        $blocks = self::file('public/js/lib/blocks.js');
        self::assertMatchesRegularExpression('/export function foldByHeading\(container, \{ level = 2, min = 2, minText = 1500, introText = 1500 \} = \{\}\)/', $blocks,
            'zweite Ebene, ab zwei Abschnitten, ab 1500 Zeichen; „Überblick“ ab 1500 Zeichen Vortext');
        self::assertMatchesRegularExpression('/const MIN_QUERY = 2;/', $blocks, 'die Seite sucht ab zwei Zeichen');
        $help = self::file('public/js/views/help.js');
        self::assertMatchesRegularExpression('/const HANDBOOK_MIN = 2;/', $help, 'Handbuch ab zwei Zeichen');
        self::assertStringContainsString('if (q.length < HANDBOOK_MIN)', $help);
    }

    public function testTheSectionsAndTilesOfTheHelpPageAreTheOnesTheDocsName(): void
    {
        $help = self::file('public/js/views/help.js');
        preg_match_all("/foldHtml\(\{ id: '[a-z-]+', icon: '[a-z0-9]+', title: t\('([a-zA-Z.]+)'\)/", $help, $m);
        self::assertSame(self::SECTIONS, $m[1], 'Abschnitte der Startseite in dieser Reihenfolge');
        self::assertStringNotContainsString('open: true', $help, 'kein Abschnitt der Startseite ist beim Öffnen aufgeklappt');
        preg_match_all("/[tT]ile(?:Html)?\(\{ icon: '[a-z0-9]+', title: t\('([a-zA-Z.]+)'\)/", $help, $t);
        self::assertSame(self::TILES, $t[1], 'Kacheln in dieser Reihenfolge');
    }

    public function testEveryPartOfTheHelpUsesTheSameBlocksAndPaperShowsEverything(): void
    {
        foreach (['help.js', 'help-doc.js', 'help-map.js', 'help-setups.js'] as $view) {
            $src = self::file("public/js/views/$view");
            self::assertStringContainsString("from '../lib/blocks.js'", $src, $view);
            self::assertStringContainsString('wireBlocks(', $src, $view);
            self::assertStringContainsString('blocks.destroy()', $src, "$view räumt beim Verlassen ab");
        }
        self::assertStringContainsString('foldByHeading(', self::file('public/js/views/help-doc.js'));
        self::assertStringNotContainsString(' open', (string)preg_replace('/\/\/.*$/m', '', (string)(preg_match('/return `<details class="guide-detail"[^>]*>/', self::file('public/js/views/help-setups.js'), $d) ? $d[0] : ' open')),
            '„Im Detail“ kommt zugeklappt');
        $print = self::file('public/css/print.css');
        self::assertMatchesRegularExpression('/@media print \{[^@]*\.fold > \.fold__body \{ display: block !important; content-visibility: visible !important;/s', $print);
        self::assertMatchesRegularExpression('/@media print \{[^@]*\.fold__btn \{ display: flex !important;/s', $print, 'die Überschrift bleibt auf Papier');
    }
}
