<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Balkonkraftwerk im Einrichtungsassistenten (#100). Was „PV verstehen“ §8 (`doc-claim: balcony-wizard`), die
 * Einrichtung und die Referenz der Ansichten darüber sagen, hält dieser Test gegen Katalog und Code, je DE und EN: die Namen
 * (Station, Frage, Wahl, Knopf, Liste, Punkt) stehen so in der Sprache der Seite; die Wahl steht im Assistenten
 * (EXTRAS), legt nur die PV-Erzeugung mit `plug_in` an (utilitiesFor, finishSetup, HouseholdService), und die Liste kennt den
 * Punkt mit dem Sprung zum Feld des angenommenen Eigenverbrauchs.
 */
#[CoversNothing]
final class BalconyWizardDocsTest extends TestCase
{
    /** @return array<string, array{0:string, 1:string}> Sprache → [Sprache, Doku-Präfix] */
    public static function langs(): array
    {
        return ['de' => ['de', 'docs'], 'en' => ['en', 'docs/en']];
    }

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
        return (string)preg_replace('/\s+/u', ' ', $s);
    }

    private static function file(string $rel): string
    {
        return (string)file_get_contents(self::root() . "/$rel");
    }

    /** Der Absatz unter dem Marker bis zur nächsten Zeile, die mit „1.“ beginnt (die Schritte von Hand). */
    private static function claim(string $prefix): string
    {
        $doc = self::file("$prefix/verstehen/12-pv.md");
        $at = strpos($doc, '<!-- doc-claim: balcony-wizard -->');
        self::assertNotFalse($at, "$prefix: Marker balcony-wizard in 12-pv.md");
        $end = strpos($doc, "\n1. ", $at);
        self::assertNotFalse($end);
        $before = substr($doc, 0, $at);
        $heading = substr($before, (int)strrpos($before, "\n## ") + 1, 6);
        self::assertSame('## 8. ', $heading, "$prefix: der Absatz steht in §8");
        return self::flat(substr($doc, $at, $end - $at));
    }

    #[DataProvider('langs')]
    public function testPvSection8NamesTheWayThroughTheAssistant(string $lang, string $prefix): void
    {
        $c = self::claim($prefix);
        foreach (['setup.station.home', 'setup.utilities.extras', 'setup.extra.balcony', 'setup.extra.pv', 'setup.apply',
            'help.setup.title', 'onboarding.item.selfConsumption.title'] as $key) {
            self::assertStringContainsString(self::value($lang, $key), $c, "$lang: §8 nennt „" . self::value($lang, $key) . "“ ($key)");
        }
        self::assertStringContainsString($lang === 'de' ? 'PV-Erzeugung' : 'PV generation', $c, "$lang: nur der Zähler der Erzeugung");
        self::assertStringContainsString($lang === 'de' ? 'keinen Einspeisezähler' : 'no feed-in meter', $c, "$lang: kein Einspeisezähler");
        self::assertStringContainsString('ⓘ', $c, "$lang: die Zäsur steht hinter ⓘ am Punkt");
    }

    #[DataProvider('langs')]
    public function testSetupAndViewsReferenceListTheChoice(string $lang, string $prefix): void
    {
        $name = self::value($lang, 'setup.extra.balcony');
        $setup = self::flat(self::file("$prefix/einstieg/einrichtung.md"));
        self::assertStringContainsString($lang === 'de' ? "**„{$name}“**" : "**“{$name}”**", $setup, "$lang: Einrichtung nennt die Wahl");
        self::assertStringContainsString($lang === 'de' ? '12-pv.md#8-balkonkraftwerk-v310' : '12-pv.md#8-plug-in-solar-v310', $setup, "$lang: Verweis auf §8");
        // „Erste Schritte“: der Punkt steht in der Zeile seiner Gruppe (Erfahren), Name aus dem Katalog
        [$o, $c] = $lang === 'de' ? ['„', '“'] : ['“', '”'];
        $row = array_values(array_filter(explode("\n", self::file("$prefix/einstieg/erste-schritte.md")),
            fn(string $l): bool => str_starts_with($l, '| **' . self::value($lang, 'onboarding.group.advanced.title') . '** |')))[0] ?? '';
        self::assertStringContainsString($o . self::value($lang, 'onboarding.item.selfConsumption.title') . $c, $row, "$lang: Erste Schritte, Zeile Erfahren");
        $views = self::flat(self::file("$prefix/referenz/ansichten.md"));
        self::assertStringContainsString($lang === 'de' ? 'Photovoltaik, Balkonkraftwerk, Speicher' : 'solar, plug-in solar, battery', $views, "$lang: Ansichten zählen die Wahl auf");
    }

    /** API-Referenz: das Feld `plug_in` von `household/setup` mit dem Fehler, den der Server wirft und der Katalog kennt. */
    #[DataProvider('langs')]
    public function testApiReferenceNamesTheField(string $lang, string $prefix): void
    {
        $api = self::file("$prefix/referenz/api.md");
        self::assertMatchesRegularExpression('/^\| `plug_in` \| \*\(v3\.14\.0\)\*[^\n]*`errors\.household\.plugInNotChosen`[^\n]*`errors\.common\.boolExpected`/mu', $api, "$lang: Zeile plug_in");
        self::assertStringContainsString('`{utilities, tanks?, plug_in?}`', $api, "$lang: Body");
        self::assertStringContainsString("'errors.household.plugInNotChosen'", self::file('src/Services/HouseholdService.php'));
        self::value($lang, 'errors.household.plugInNotChosen');
    }

    /** Was die Doku sagt, tut der Code: die Wahl, nur die Erzeugung mit Haken, der Punkt der Liste mit dem Sprung zum Feld. */
    public function testTheCodeDoesWhatTheDocsSay(): void
    {
        $wizard = self::file('public/js/components/setup-wizard.js');
        self::assertStringContainsString("export const EXTRAS = ['pv', 'balcony', 'battery', 'ev'];", $wizard);
        self::assertStringContainsString("else if (a.balcony) out.add('pv_erzeugung');", $wizard, 'Balkonkraftwerk: nur die Erzeugung');
        self::assertStringContainsString('body.plug_in = true', $wizard, 'der Schluss sendet den Haken');
        self::assertStringContainsString("if (\$plugIn && \$u === 'pv_erzeugung') \$input['plug_in'] = true;", self::file('src/Services/HouseholdService.php'));
        $steps = self::file('public/js/lib/onboarding-steps.js');
        self::assertStringContainsString("id: 'selfConsumption'", $steps);
        self::assertStringContainsString("href: '#/household/utilities?field=pv_assumed_self_consumption_pct'", $steps);
        self::assertStringContainsString("'pv_assumed_self_consumption_pct'", self::file('src/Services/SettingsService.php'));
    }
}
