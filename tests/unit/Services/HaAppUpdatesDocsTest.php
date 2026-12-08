<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — App für Home Assistant: Nach der Installation ist „In Seitenleiste anzeigen“ auf der Info-Seite der App aus,
 * „Automatische Updates“ ist empfohlen (Wortlaute in Home Assistant 2026.12, englisch „Show in sidebar“ und „Auto update“),
 * und in der App ersetzt dieser Hinweis „Auf neue Versionen hinweisen“. Die App ist nicht mehr experimentell (die
 * Kennzeichnung „experimentell“ der Cloud-KI bleibt). Gehalten gegen Anleitung, Installation, Einstellungen, Katalog
 * (Wegweiser), Projektseite und Code, je DE und EN.
 */
#[CoversNothing]
final class HaAppUpdatesDocsTest extends TestCase
{
    /** Wortlaute von Home Assistant 2026.12 (Info-Seite einer App). */
    private const SIDEBAR = ['de' => 'In Seitenleiste anzeigen', 'en' => 'Show in sidebar'];
    private const AUTO = ['de' => 'Automatische Updates', 'en' => 'Auto update'];
    private const Q = ['de' => ['„', '“'], 'en' => ['“', '”']];

    /** @return array<string, array{0:string, 1:string}> */
    public static function langs(): array
    {
        return ['de' => ['de', 'docs'], 'en' => ['en', 'docs/en']];
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function flat(string $rel): string
    {
        return (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(self::root() . "/$rel"));
    }

    private static function value(string $lang, string $key): string
    {
        $n = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
        foreach (explode('.', $key) as $k) $n = is_array($n) ? ($n[$k] ?? null) : null;
        self::assertIsString($n, "$lang: $key");
        return $n;
    }

    private static function q(string $lang, string $s): string
    {
        return self::Q[$lang][0] . $s . self::Q[$lang][1];
    }

    /** Der Abschnitt „Als App in Home Assistant OS“ bis zur nächsten Überschrift zweiter Ebene. */
    private static function appSection(string $lang, string $prefix): string
    {
        $md = (string)file_get_contents(self::root() . "/$prefix/anleitungen/home-assistant.md");
        $head = $lang === 'de' ? "\n## Als App in Home Assistant OS\n" : "\n## As an app in Home Assistant OS\n";
        $at = strpos($md, $head);
        self::assertNotFalse($at, "$lang: Abschnitt der App");
        $end = strpos($md, "\n## ", $at + strlen($head));
        return (string)preg_replace('/\s+/u', ' ', substr($md, $at, ($end === false ? strlen($md) : $end) - $at));
    }

    public function testTheCatalogUsesTheWordsOfHomeAssistant(): void
    {
        self::assertSame(self::AUTO['de'], self::value('de', 'settings.haApp.autoUpdateName'));
        self::assertSame(self::AUTO['en'], self::value('en', 'settings.haApp.autoUpdateName'));
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $l) {
            self::assertStringContainsString('{name}', self::value($l, 'settings.haApp.autoUpdate'), "$l: Name aus dem Katalog");
        }
    }

    #[DataProvider('langs')]
    public function testTheGuideNamesSidebarAndAutoUpdateAfterInstallingAndNoLongerExperimental(string $lang, string $prefix): void
    {
        $sec = self::appSection($lang, $prefix);
        // Schritt 3: Seitenleiste einschalten (ab Werk aus), dazu „Automatische Updates“; Schritt 4: dann erscheint der Eintrag
        $step = $lang === 'de' ? '/3\. Auf der Info-Seite der App \*\*„In Seitenleiste anzeigen“\*\* einschalten: Nach der Installation ist der Schalter aus\..*\*\*„Automatische Updates“\*\*.*4\. In der Seitenleiste erscheint/u'
            : '/3\. On the app’s info page, switch on \*\*“Show in sidebar”\*\*: after installing, the switch is off\..*\*\*“Auto update”\*\*.*4\. \*\*Energietracker\*\* appears in the sidebar/u';
        self::assertMatchesRegularExpression($step, $sec, "$lang: Schritte 3 und 4");
        self::assertStringContainsString(self::q($lang, self::value($lang, 'settings.field.update_check.label')), $sec, "$lang: welche Einstellung ersetzt wird");
        self::assertDoesNotMatchRegularExpression($lang === 'de' ? '/vorerst als \*?experimentell/u' : '/marked \*?experimental\*? for now/u', $sec, "$lang: nicht mehr experimentell");
        self::assertStringContainsString(self::q($lang, self::AUTO[$lang]), $sec, "$lang: Tabelle Updates");
    }

    #[DataProvider('langs')]
    public function testInstallationAndSettingsReference(string $lang, string $prefix): void
    {
        $inst = self::flat("$prefix/betrieb/installation.md");
        self::assertStringContainsString('**' . self::q($lang, self::AUTO[$lang]) . '**', $inst, "$lang: Installation empfiehlt „Automatische Updates“");
        self::assertStringContainsString('**' . self::q($lang, self::SIDEBAR[$lang]) . '**', $inst, "$lang: Installation nennt die Seitenleiste");
        self::assertDoesNotMatchRegularExpression($lang === 'de' ? '/App ist neu und vorerst als experimentell/u' : '/app is new and marked experimental/u', $inst);
        $set = self::flat("$prefix/referenz/einstellungen.md");
        self::assertMatchesRegularExpression('/\| `update_check` \|[^|]*\|[^|]*\|[^|]*' . preg_quote(self::q($lang, self::AUTO[$lang]), '/') . '/u', $set, "$lang: Zeile update_check");
    }

    #[DataProvider('langs')]
    public function testTheProjectSiteAndTheGuideInTheApp(string $lang, string $prefix): void
    {
        $site = self::flat('site/src/texte.mjs');
        foreach ([self::SIDEBAR[$lang], self::AUTO[$lang]] as $w) self::assertStringContainsString(self::q($lang, $w), $site, "$lang: Projektseite nennt „{$w}“");
        self::assertStringNotContainsString($lang === 'de' ? 'Die App ist als experimentell markiert' : 'the app is marked experimental', $site);
        self::assertStringNotContainsString($lang === 'de' ? '(experimentell)' : '(experimental)', self::value($lang, 'setups.scene.homeAssistant.software'), "$lang: Wegweiser");
        self::assertStringNotContainsString($lang === 'de' ? 'OS (experimentell)' : 'OS (experimental)', self::flat("$prefix/einstieg/wegweiser.md"), "$lang: Wegweiser im Handbuch");
    }

    /** v3.14.0 — die Anleitung verweist im Abschnitt der Integration auf deren Dashboard-Vorlage (nur das Vorhandensein). */
    #[DataProvider('langs')]
    public function testTheGuideLinksTheDashboardTemplateOfTheIntegration(string $lang, string $prefix): void
    {
        $md = (string)file_get_contents(self::root() . "/$prefix/anleitungen/home-assistant.md");
        $head = $lang === 'de' ? "\n## Integration aus dem Marketplace" : "\n## Integration from the Marketplace";
        $at = strpos($md, $head);
        self::assertNotFalse($at, "$lang: Abschnitt der Integration");
        $end = strpos($md, "\n## ", $at + 5);
        $sec = substr($md, $at, ($end === false ? strlen($md) : $end) - $at);
        self::assertStringContainsString('](https://github.com/Bingerminger/energietracker-integration/blob/main/examples/dashboard.yaml)', $sec,
            "$lang: Verweis auf die Dashboard-Vorlage");
    }

    /** Was die Doku sagt, tut der Code: Hinweis statt Schalter nur in der App, Link über die Weiterleitung „My“, kein Supervisor. */
    public function testTheCodeDoesWhatTheDocsSay(): void
    {
        $fields = (string)file_get_contents(self::root() . '/public/js/views/settings-fields.js');
        self::assertStringContainsString("{ gkey: 'updates', page: 'display', icon: 'neu', haApp: 'autoUpdate', fields: [", $fields);
        self::assertStringContainsString("if (g.haApp === 'autoUpdate' && ingressHost()) return haAutoUpdateCard(g);", $fields);
        self::assertStringContainsString('target="_top"', $fields);
        $snippet = (string)file_get_contents(self::root() . '/public/js/lib/ha-snippet.js');
        self::assertStringContainsString('/_my_redirect/supervisor_addon?addon=', $snippet);
        foreach (['public/js/views/settings-fields.js', 'public/js/lib/release-notice.js'] as $f) {
            $src = strtolower((string)file_get_contents(self::root() . "/$f"));
            self::assertStringNotContainsString('/api/hassio', $src, "$f: kein Aufruf der Supervisor-API");
            self::assertStringNotContainsString('supervisor/', $src, "$f: kein Aufruf der Supervisor-API");
        }
        // die Adresse der Info-Seite entsteht nur aus dem Hostnamen (kein fetch in haAppSlug/haAppInfoUrl)
        $fn = substr($snippet, (int)strpos($snippet, 'export function haAppSlug'), (int)strpos($snippet, 'export function haBaseUrl') - (int)strpos($snippet, 'export function haAppSlug'));
        self::assertStringNotContainsString('fetch(', $fn);
    }
}
