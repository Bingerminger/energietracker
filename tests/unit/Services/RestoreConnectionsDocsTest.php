<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Tor) — Was die Doku über „Verbindungen prüfen“ nach dem Einspielen einer Sicherung sagt, hält dieser Test gegen
 * Code und Katalog, je DE und EN: Der Punkt nennt nur Verbindungen mit eigener Seite unter „Verbindungen“ (die Namen aus
 * dem Katalog `onboarding.restore.conn.*`, genau die aus RESTORE_CONNECTIONS in lib/onboarding-steps.js), Öffnen genügt
 * (der Satz am Punkt sagt es, components/household-state.js hört auf den Bereich `connections`), Abschalten nimmt den
 * Punkt weg, und der Wetter-Ort löst keinen aus. Orte: Erste Schritte (Absatz „Nach dem Einspielen einer Sicherung“),
 * UI-Referenz (Sicherung und Wiederherstellung), Docker (Wiederherstellen).
 */
#[CoversNothing]
final class RestoreConnectionsDocsTest extends TestCase
{
    /** @return array<string, array{0:string, 1:string}> Sprache → [Sprache, Doku-Präfix] */
    public static function langs(): array
    {
        return ['de' => ['de', 'docs'], 'en' => ['en', 'docs/en']];
    }

    private const PARAGRAPH = ['de' => '**Nach dem Einspielen einer Sicherung**', 'en' => '**After restoring a backup**'];
    private const OPENING = ['de' => 'Schon das Öffnen', 'en' => 'Just opening'];
    private const WEATHER = ['de' => 'Der Wetter-Ort kommt unverändert mit', 'en' => 'The weather location comes along unchanged'];
    private const NO_ITEM = ['de' => 'löst keinen Punkt aus', 'en' => 'does not add an item'];
    private const SWITCH_OFF = ['de' => 'Schaltest du diese Verbindungen ab, verschwindet der Punkt', 'en' => 'If you switch these connections off, the item disappears'];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string,mixed> */
    private static function cat(string $lang): array
    {
        return json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function value(string $lang, string $key): string
    {
        $n = self::cat($lang);
        foreach (explode('.', $key) as $k) $n = is_array($n) ? ($n[$k] ?? null) : null;
        self::assertIsString($n, "$lang: $key im Katalog");
        return $n;
    }

    private static function flat(string $s): string
    {
        return (string)preg_replace('/\s+/u', ' ', $s);
    }

    private static function doc(string $rel): string
    {
        return self::flat((string)file_get_contents(self::root() . "/$rel"));
    }

    /** @return list<string> RESTORE_CONNECTIONS aus lib/onboarding-steps.js */
    private static function restoreConnections(): array
    {
        $js = (string)file_get_contents(self::root() . '/public/js/lib/onboarding-steps.js');
        self::assertSame(1, preg_match("/export const RESTORE_CONNECTIONS = \[([^\]]*)\];/", $js, $m), 'RESTORE_CONNECTIONS gefunden');
        preg_match_all("/'([a-z]+)'/", $m[1], $ids);
        return $ids[1];
    }

    /** Ein Absatz der Doku, beginnend mit seinem fetten Anfang, bis zur Leerzeile. */
    private static function paragraph(string $rel, string $start): string
    {
        $raw = (string)file_get_contents(self::root() . "/$rel");
        $at = mb_strpos($raw, $start);
        self::assertNotFalse($at, "$rel: Absatz „{$start}“ fehlt");
        $end = mb_strpos($raw, "\n\n", $at);
        return self::flat(mb_substr($raw, $at, $end === false ? null : $end - $at));
    }

    public function testOnlyConnectionsWithTheirOwnPageAreChecked(): void
    {
        $ids = self::restoreConnections();
        self::assertSame(['evcc', 'reading', 'notifications'], $ids, 'Auslesen der Post, evcc, Benachrichtigungen; der Wetter-Ort nicht');
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $conn = self::cat($lang)['onboarding']['restore']['conn'] ?? [];
            self::assertSame($ids, array_keys($conn), "$lang: Namen genau für diese Verbindungen (kein Wetter-Ort)");
        }
    }

    #[DataProvider('langs')]
    public function testTheItemSaysThatOpeningIsEnough(string $lang): void
    {
        $text = self::value($lang, 'onboarding.restore.item.connections.text');
        $page = self::value($lang, 'nav.connections');
        self::assertStringContainsString($page, $text, "$lang: der Satz nennt die Seite „{$page}“");
        self::assertMatchesRegularExpression($lang === 'de' ? '/Öffnen hakt den Punkt ab/u' : '/Opening it already ticks off this item/u', $text);
        $hook = (string)file_get_contents(self::root() . '/public/js/components/household-state.js');
        self::assertStringContainsString("ev.detail?.section === 'connections') connectionsOpened()", $hook, 'Öffnen der Seite oder einer Unterseite erledigt den Punkt');
    }

    #[DataProvider('langs')]
    public function testGettingStartedDescribesTheItem(string $lang, string $prefix): void
    {
        $p = self::paragraph("$prefix/einstieg/erste-schritte.md", self::PARAGRAPH[$lang]);
        foreach (['onboarding.restore.group.title', 'onboarding.restore.item.connections.title', 'nav.connections', 'onboarding.restore.done', 'householdState.ready'] as $key) {
            self::assertStringContainsString(self::value($lang, $key), $p, "$lang: „" . self::value($lang, $key) . "“ ($key)");
        }
        foreach (self::restoreConnections() as $id) {
            self::assertStringContainsString(self::value($lang, "onboarding.restore.conn.$id"), $p, "$lang: Verbindung $id");
        }
        foreach ([self::OPENING, self::WEATHER, self::NO_ITEM, self::SWITCH_OFF] as $claim) {
            self::assertStringContainsString($claim[$lang], $p, "$lang: {$claim[$lang]}");
        }
    }

    #[DataProvider('langs')]
    public function testViewsReferenceAndDockerNameTheRule(string $lang, string $prefix): void
    {
        $group = self::value($lang, 'onboarding.restore.group.title');
        $item = self::value($lang, 'onboarding.restore.item.connections.title');
        $page = self::value($lang, 'nav.connections');
        foreach (["$prefix/referenz/ansichten.md", "$prefix/betrieb/docker.md"] as $rel) {
            $d = self::doc($rel);
            $at = mb_strpos($d, "„{$item}“") !== false ? mb_strpos($d, "„{$item}“") : mb_strpos($d, "“{$item}”");
            self::assertNotFalse($at, "$rel: „{$item}“ fehlt");
            $around = mb_substr($d, max(0, $at - 300), 600);
            self::assertStringContainsString($group, $around, "$rel: im Zusammenhang „{$group}“");
            self::assertStringContainsString($page, $around, "$rel: die Seite „{$page}“");
            self::assertMatchesRegularExpression($lang === 'de' ? '/hakt\s+sich ab, sobald/u' : '/ticks itself off as soon as/u', $around, "$rel: Öffnen genügt");
            self::assertStringContainsString($lang === 'de' ? 'Wetter-Ort kommt unverändert mit' : 'weather location comes along unchanged', $around, "$rel: der Wetter-Ort");
        }
    }
}
