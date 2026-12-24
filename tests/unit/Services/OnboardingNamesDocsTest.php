<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Onboarding O4, #94) — App, Hilfe, README und Projektseite sagen dasselbe mit denselben Namen.
 *
 * Bis 3.13 hießen dieselben Wege an vier Stellen verschieden: „Mit Beispieldaten ausprobieren“ (Übersicht, README,
 * Projektseite), „Demo-Daten laden“ (Einstellungen, Doku), „Mit Beispieldaten ansehen“ (Assistent) und
 * „Einrichtungsassistent starten“ (Doku, als der Knopf längst anders hieß); README und Projektseite versprachen
 * „eigene Daten gehen dabei nicht verloren“, die Einrichtung sagte „ersetzt den ganzen Haushalt“.
 *
 * Dieser Test liest die Namen aus den Katalogen der App (`public/locales/de.json`, `en.json`) und sucht sie in den
 * Tutorials des Einstiegs, im Mittelpunkt „Erste Schritte“, in der Einrichtung, im README und auf der Projektseite.
 * Ändert jemand einen Knopf in der App, wird der Test rot, bis die Doku nachzieht. Die Liste ist der Kern der
 * Begriffsliste des Pakets (Schlüssel → Orte). Platzhalter wie `{utility}` stehen für ein beliebiges Wort.
 */
final class OnboardingNamesDocsTest extends TestCase
{
    /** Die Tutorials des Einstiegs (Diátaxis), je unter docs/einstieg/ und docs/en/einstieg/. */
    private const T1 = 'tutorial-haus-einrichten.md';   // U1 leeres Haus: Strom, Wasser, Pellets
    private const T3 = 'tutorial-zur-miete.md';         // U3 zur Miete
    private const T5 = 'tutorial-waermepumpe-pv.md';    // U5 Wärmepumpe und PV bis zum Messkonzept
    private const T8 = 'tutorial-home-assistant.md';    // U8 Home Assistant
    private const T9 = 'tutorial-neu-anfangen.md';      // U9 neu anfangen
    private const HUB = 'erste-schritte.md';            // Ziel von „Hilfe: Erste Schritte“ (lib/empty.js)
    private const SETUP = 'einrichtung.md';

    /** Katalogschlüssel → Seiten unter docs/einstieg/ (Deutsch) bzw. docs/en/einstieg/ (Englisch). */
    private const TERMS = [
        // Startbildschirm
        'start.title'                              => [self::HUB, self::SETUP, self::T1, self::T9],
        'start.setup.title'                        => [self::HUB, self::SETUP, self::T1, self::T3, self::T5, self::T8],
        'start.empty.title'                        => [self::HUB, self::SETUP, self::T9],
        'start.demo.title'                         => [self::HUB, self::SETUP, self::T9],
        'start.restore'                            => [self::HUB, self::SETUP, self::T9],
        // Assistent: sechs Stationen (v3.14.0, O6–O8), ihre Fragen und die Karte „So richtest du ein“
        'setup.station.language'                   => [self::HUB, self::SETUP, self::T1, self::T3, self::T5],
        'setup.station.home'                       => [self::HUB, self::SETUP, self::T1, self::T3, self::T5],
        'setup.station.look'                       => [self::HUB, self::SETUP, self::T1, self::T3, self::T5, self::T8],
        'setup.station.data'                       => [self::HUB, self::SETUP, self::T1, self::T3, self::T5, self::T8],
        'setup.station.level'                      => [self::HUB, self::SETUP, self::T1, self::T3, self::T5],
        'setup.station.done'                       => [self::HUB, self::SETUP, self::T1, self::T3, self::T5, self::T8],
        'setup.language.title'                     => [self::HUB, self::SETUP, self::T1],
        'setup.home.title'                         => [self::HUB, self::SETUP, self::T1, self::T3, self::T5],
        'setup.utilities.title'                    => [self::HUB, self::T1],
        'setup.source.title'                       => [self::HUB, self::SETUP, self::T1, self::T8],
        'setup.values.title'                       => [self::HUB, self::SETUP, self::T1, self::T8],
        'setup.level.title'                        => [self::HUB],
        'setup.done.title'                         => [self::HUB, self::T1],
        'setup.laterKeep'                          => [self::HUB, self::SETUP, self::T1],
        'onboarding.map.title'                     => [self::HUB, self::SETUP, self::T1, self::T3, self::T5, self::T8, self::T9],
        'setup.values.hand'                        => [self::SETUP, self::T1, self::T3, self::T5],
        'setup.values.ha'                          => [self::SETUP, self::T8],
        'setup.apply'                              => [self::SETUP, self::T1],
        // Neu einrichten (Assistent, Werte bleiben) und Neu anfangen (löschen, mit Sicherung)
        'setup.restart'                            => [self::HUB, self::SETUP, self::T9],
        'start.reset.title'                        => [self::HUB, self::SETUP, self::T9],
        'start.leaveMine'                          => [self::SETUP, self::T9],
        // Hauszustand und „Wieder in Betrieb“ (v3.14.0, O6b, O7b): „Wo bin ich?“ öffnet die Karte
        'householdState.where'                     => [self::HUB],
        'onboarding.restore.group.title'           => [self::HUB, self::SETUP, self::T9],
        'household.reset.mode.empty.title'         => [self::T9],
        'household.reset.mode.keep_structure.title' => [self::T9],
        'household.reset.confirmWord'              => [self::T9],
        'household.delete.withData'                => [self::T9],
        'settings.page.data.title'                 => [self::HUB, self::SETUP, self::T9],
        // Zielseite von „Sicherung einspielen“: die Karte und ihr Knopf zum Herunterladen (v3.14.0, ein Name: Sicherung)
        'settings.backup.title'                    => [self::HUB, self::SETUP],
        'settings.backup.download'                 => [self::HUB],
        // Beispielhaushalt
        'demoBanner.leave'                         => [self::HUB, self::SETUP, self::T9],
        'demoBanner.to.before.title'               => [self::SETUP, self::T9],
        'demoBanner.to.empty.title'                => [self::SETUP, self::T9],
        // Liste „Erste Schritte“ und Kopf-Hinweis
        'help.setup.title'                         => [self::HUB, self::T1],
        'onboarding.group.basics.title'            => [self::HUB, self::T1, self::T3],
        'onboarding.group.advanced.title'          => [self::HUB, self::T3],
        'onboarding.group.expert.title'            => [self::HUB, self::T5],
        'onboarding.group.ways.title'              => [self::HUB, self::T8],
        'onboarding.status.next'                   => [self::HUB, self::T1],
        'onboarding.status.blocked'                => [self::HUB, self::T5],
        'onboarding.status.waiting'                => [self::HUB, self::T1],   // v3.14.0 (Tor) — „wartet“
        'readingsEntry.bill.legend'                => [self::HUB, self::T1, self::T3],   // v3.14.0 (Tor) — Stand von der letzten Rechnung
        'onboarding.chip'                          => [self::HUB, self::T1],
        'onboarding.item.household.title'          => [self::HUB, self::T1],
        'onboarding.item.firstReading.title'       => [self::HUB, self::T1, self::T3],
        'onboarding.item.delivery.title'           => [self::HUB, self::T1],
        'onboarding.item.secondReading.title'      => [self::HUB, self::T1],
        'onboarding.item.contract.title'           => [self::HUB, self::T1, self::T3],
        'onboarding.item.tenancy.title'            => [self::HUB, self::T3],
        'onboarding.item.concept.title'            => [self::HUB, self::T5],
        'onboarding.item.homeAssistant.title'      => [self::HUB, self::T8],
        // Seiten und Knöpfe auf dem Weg
        'concept.title'                            => [self::T5],
        'connections.ha.tab.meters'                => [self::T8],
        'settings.ha.generate'                     => [self::T8],
    ];

    /**
     * Schnellstart im README und Schritt 3 „Docker“ der Projektseite: die Wege an der Station „Ansehen oder einrichten“;
     * seit O8 dazu der Abschnitt Einstieg mit der Karte („So richtest du ein“) und den drei Stufen.
     */
    private const README_TERMS = ['start.setup.title', 'start.empty.title', 'start.demo.title', 'help.setup.title', 'onboarding.map.title',
                                  'start.demoPick.title', 'start.demoHome.title'];
    private const SITE_TERMS = ['start.setup.title', 'start.empty.title', 'start.demo.title', 'onboarding.map.title', 'start.demoPick.title',
                                'start.demoHome.title'];

    /** Namen, die es in der App nicht mehr gibt, und Aussagen, die nicht mehr stimmen. */
    private const RETIRED = [
        'de' => ['Mit Beispieldaten ausprobieren', 'Mit Beispieldaten ansehen', 'Demo-Daten laden', 'Einrichtungsassistent starten',
                 'Von Hand anlegen', 'gehen dabei nicht verloren', 'Standard-Zähler für', 'Verbrauchsarten & Abrechnung',
                 'Eigenheim mit Gas, Öl oder Pellets', 'drei oder vier Wege', 'ersetzt den ganzen Haushalt',
                 // v3.14.0 — die Sicherung hieß auf ihrer Karte „Backup“, auf dem Startbildschirm „Sicherung“
                 'Backup & Wiederherstellung', 'JSON-Backup herunterladen', 'Backup importieren', 'Backup einspielen',
                 // v3.14.0 (O8) — der Assistent hat sechs Stationen, „Wie möchtest du anfangen?“ ist Station 3
                 'fünf kurze Schritte', 'Schritt 1 von 5', 'Auf dem Startbildschirm „Mein Haus einrichten“'],
        'en' => ['Try with sample data', 'View with sample data', 'Load demo data', 'Start the setup assistant',
                 'Create by hand', 'your own data is not lost', 'default meters for', 'Utilities & billing',
                 'Own house with gas, oil or pellets', 'three or four ways', 'replaces the whole household',
                 'Backup & restore', 'Download JSON backup', 'Import backup',
                 'five short steps', 'Step 1 of 5', 'On the start screen “Set up my home”'],
    ];

    /**
     * v3.14.0 — ein Name für die Sicherung je Sprache: Startbildschirm („Sicherung einspielen“), Karte, Knöpfe, Vorschau
     * und Meldungen sagen dasselbe Wort und dasselbe Verb. Bis 3.14 hieß dieselbe Datei auf dem Startbildschirm
     * „Sicherung“ und „einspielen“, auf ihrer Karte „Backup“ und „importieren“ (Englisch „restore“ gegen „import“).
     */
    private const BACKUP_NOUN = ['de' => '/Sicherung/', 'en' => '/backup/i', 'fr' => '/sauvegarde/i', 'it' => '/backup/i',
                                 'es' => '/copia de seguridad/i', 'pt' => '/cópia de segurança/i', 'nl' => '/back-up/i'];
    private const BACKUP_VERB = ['de' => '/einspiel|eingespielt/i', 'en' => '/restor/i', 'fr' => '/restaur/i', 'it' => '/ripristin/i',
                                 'es' => '/restaur/i', 'pt' => '/restaur/i', 'nl' => '/terug/i'];
    /** Schlüssel mit dem Wort (Nomen) bzw. mit dem Verb des Einspielens. */
    private const BACKUP_NOUN_KEYS = ['start.restore', 'settings.backup.title', 'settings.backup.download', 'settings.backup.import',
                                      'settings.backup.previewTitle', 'settings.backup.imported', 'settings.backup.importedSnap',
                                      'settings.backup.problemsTitle', 'settings.backup.noSnapshotTitle'];
    private const BACKUP_VERB_KEYS = ['start.restore', 'settings.backup.import', 'settings.backup.importConfirmBtn',
                                      'settings.backup.previewTitle', 'settings.backup.imported', 'settings.backup.importedSnap',
                                      'settings.backup.problemsTitle', 'settings.backup.noSnapshotBtn'];
    private const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    /** Wo die alten Namen nicht mehr stehen dürfen (CHANGELOG und Lessons zitieren sie zu Recht). */
    private const RETIRED_FILES = [
        'de' => ['README.de.md', 'INSTALL.de.md', 'docs/betrieb/fehlersuche.md', 'docs/betrieb/docker.md', 'docs/betrieb/installation.md',
                 'docs/betrieb/sicherheit.md', 'docs/anleitungen/anwendungsfaelle.md', 'docs/anleitungen/flexibilitaet.md',
                 'docs/anleitungen/haushalt-aus-dokumenten.md', 'docs/anleitungen/umzug.md', 'docs/referenz/ansichten.md',
                 'docs/referenz/stufen.md', 'docs/verstehen/01-gas.md'],
        'en' => ['README.md', 'INSTALL.md', 'docs/en/betrieb/fehlersuche.md', 'docs/en/betrieb/docker.md', 'docs/en/betrieb/installation.md',
                 'docs/en/betrieb/sicherheit.md', 'docs/en/anleitungen/anwendungsfaelle.md', 'docs/en/anleitungen/flexibilitaet.md',
                 'docs/en/anleitungen/haushalt-aus-dokumenten.md', 'docs/en/anleitungen/umzug.md', 'docs/en/referenz/ansichten.md',
                 'docs/en/referenz/stufen.md', 'docs/en/verstehen/01-gas.md'],
    ];

    /** Gliederung jedes Tutorials: Ziel, Schritte, Ergebnis. */
    private const HEADS = ['de' => ['## Ziel', '## Schritte', '## Ergebnis'], 'en' => ['## Goal', '## Steps', '## Result']];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function read(string $rel): string
    {
        $path = self::root() . '/' . $rel;
        self::assertFileExists($path, "$rel fehlt");
        return (string)file_get_contents($path);
    }

    /** Text ohne Auszeichnung, Leerraum (auch Zeilenumbrüche im Satz) zu einem Leerzeichen. */
    private static function flat(string $text): string
    {
        return (string)preg_replace('/\s+/u', ' ', str_replace(['**', '`'], '', $text));
    }

    /** @return array<string, mixed> Katalog einer Sprache */
    private static function catalog(string $lang): array
    {
        static $cache = [];
        return $cache[$lang] ??= json_decode(self::read("public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function value(string $lang, string $key): string
    {
        $node = self::catalog($lang);
        foreach (explode('.', $key) as $part) {
            self::assertIsArray($node, "$lang: $key");
            self::assertArrayHasKey($part, $node, "$lang: Schlüssel $key fehlt im Katalog");
            $node = $node[$part];
        }
        self::assertIsString($node, "$lang: $key ist kein Text");
        return $node;
    }

    /** Muster für einen Katalogwert: Auszeichnung weg, Platzhalter `{x}` für ein Wort, Rest wörtlich. */
    private static function pattern(string $value): string
    {
        $parts = preg_split('/\{[a-zA-Z]+\}/', self::flat($value)) ?: [];
        return '/' . implode('\S+', array_map(fn($p) => preg_quote($p, '/'), $parts)) . '/u';
    }

    private static function dir(string $lang): string
    {
        return $lang === 'en' ? 'docs/en/einstieg/' : 'docs/einstieg/';
    }

    /**
     * v3.14.0 — Tutorial U1: Nach den ersten Ständen (Abschnitt 4) sagt es, dass „Zweiter Stand“ *wartet* und schon zählt;
     * in „Tank und erste Lieferung“ (Abschnitt 5) wartet der Punkt des Tanks. Bis hier fand die Liste TERMS das Wort „wartet“
     * irgendwo in der Datei: Fehlte es in Abschnitt 4, blieb der Test grün (Abschnitt 5 nennt es auch).
     */
    public function testTutorialU1SaysTheSecondReadingWaitsAfterTheFirstReadings(): void
    {
        foreach (['de', 'en'] as $lang) {
            $md = self::read(self::dir($lang) . self::T1);
            $sections = preg_split('/\n(?=### \d+\. )/u', $md) ?: [];
            $in = fn(string $n): string => self::flat((string)(array_values(array_filter($sections, fn(string $s): bool => str_starts_with($s, "### $n. ")))[0] ?? ''));
            [$o, $c] = $lang === 'en' ? ['“', '”'] : ['„', '“'];
            $item = $o . self::value($lang, 'onboarding.item.secondReading.title') . $c;
            $wait = self::value($lang, 'onboarding.status.waiting');
            $rule = '/' . preg_quote($item, '/') . ($lang === 'en' ? ' is' : '') . ' \*' . preg_quote($wait, '/') . '\*[^.]*?(zählt schon|already counts)/u';
            self::assertMatchesRegularExpression($rule, $in('4'), "$lang: Abschnitt 4 sagt „{$item} {$wait}“ und dass er schon zählt");
            self::assertMatchesRegularExpression('/' . preg_quote($wait, '/') . '/u', $in('5'), "$lang: Abschnitt 5: der Tank wartet");
        }
    }

    public function testTheTutorialsAndTheGuideUseTheNamesOfTheApp(): void
    {
        $missing = [];
        foreach (['de', 'en'] as $lang) {
            foreach (self::TERMS as $key => $pages) {
                $re = self::pattern(self::value($lang, $key));
                foreach ($pages as $page) {
                    $rel = self::dir($lang) . $page;
                    if (!preg_match($re, self::flat(self::read($rel)))) $missing[] = "$rel: „" . self::value($lang, $key) . "“ ($key)";
                }
            }
        }
        self::assertSame([], $missing, "Name der App fehlt in der Doku:\n" . implode("\n", $missing));
    }

    /**
     * README und Projektseite nennen den Knopf in Anführungszeichen wie in Fließtext üblich („…“ bzw. “…”). So zählt
     * „Im Beispielhaushalt ansehen“ (Knopf der Fälle auf der Projektseite) nicht als „Beispielhaushalt ansehen“.
     */
    private static function quoted(string $lang, string $value): string
    {
        [$open, $close] = $lang === 'en' ? ['“', '”'] : ['„', '“'];
        return '/' . preg_quote($open . self::flat($value) . $close, '/') . '/u';
    }

    /**
     * v3.14.0 (Tor) — der Absatz „Am ersten Tag“ im Mittelpunkt (DE/EN) nennt, was die App tut, mit ihren Namen: „Zweiter
     * Stand“ wartet, die Erinnerung über „Zu tun“ nach den Tagen aus „Warnung nach“ (Vorgabe aus SettingsService::DEFAULTS,
     * dieselbe Vorgabe in lib/onboarding-steps.js readingDueOn), die eigene unter „Termine“, das Feld „Stand von der letzten
     * Rechnung“ auf „Zählerstände“ (nur an einem Zähler ohne Stand: views/readings-entry.js billOffered). Und die API
     * beschreibt `previous` mit den Fehlercodes, die der Server wirft (ReadingService::previousOf).
     */
    public function testTheGuideSaysWhenTheSecondReadingWaitsAndHowToSkipTheWait(): void
    {
        $days = (string)(new \ReflectionClassConstant(\Energietracker\Services\SettingsService::class, 'DEFAULTS'))->getValue()['alert_days_since_reading'];
        self::assertStringContainsString("Number.isFinite(v) ? v : $days", self::read('public/js/lib/onboarding-steps.js'), 'Vorgabe wie der Server');
        self::assertStringContainsString('!r.last_reading && !r.last_period && !(Number(r.reading_count) > 0)', self::read('public/js/views/readings-entry.js'));
        foreach (['de' => '**Nach dem ersten Stand:**', 'en' => '**After the first reading:**'] as $lang => $start) {
            $doc = self::read(self::dir($lang) . self::HUB);
            $at = strpos($doc, $start);
            self::assertNotFalse($at, "$lang: Absatz fehlt");
            $para = self::flat(substr($doc, $at, (strpos($doc, "\n\n", $at) ?: strlen($doc)) - $at));
            foreach (['onboarding.item.secondReading.title', 'onboarding.status.waiting', 'nav.todo', 'nav.reminders', 'nav.readings',
                      'settings.field.alert_days_since_reading.label', 'readingsEntry.bill.legend', 'onboarding.status.next'] as $key) {
                self::assertMatchesRegularExpression(self::pattern(self::value($lang, $key)), $para, "$lang: $key");
            }
            self::assertMatchesRegularExpression("/\\b$days\\b/", $para, "$lang: Vorgabe $days Tage");
            // v3.14.0 (Tor) — er wartet bis zur fälligen Ablesung: „Als Nächstes“ steht im selben Satz wie „Zu tun“
            // (dann meldet „Zu tun“ die Ablesung), nicht mehr „am nächsten Tag“
            $together = array_filter(preg_split('/(?<=\.)\s+/u', $para) ?: [], fn(string $s): bool =>
                str_contains($s, self::value($lang, 'onboarding.status.next')) && str_contains($s, self::value($lang, 'nav.todo')));
            self::assertNotEmpty($together, "$lang: „Als Nächstes“ zusammen mit „Zu tun“");
            self::assertDoesNotMatchRegularExpression('/am nächsten Tag|on the next day/iu', $para, "$lang: kein Rückfall am Tag danach");
            // v3.15.0 (#117, E74 F5) — und danach auch nicht: Der Absatz sagt, dass das Haus „Eingerichtet“ bleibt
            self::assertMatchesRegularExpression(self::pattern(self::value($lang, 'householdState.ready')), $para, "$lang: bleibt „Eingerichtet“");
            // die Karte „So richtest du ein“ (erzeugt aus lib/onboarding-map.js) sagt es an der Liste „Erste Schritte“ auch
            $map = self::flat(self::read(self::dir($lang) . 'so-richtest-du-ein.md'));
            // v3.15.0 — in Zeichen geschnitten: Ein Schnitt mitten in einem Zeichen (Bytes) machte den Text für preg /u ungültig
            $list = mb_substr($map, (int)mb_strpos($map, '### ' . self::value($lang, 'help.setup.title')), 600);
            self::assertMatchesRegularExpression(self::pattern(self::value($lang, 'onboarding.status.waiting')), $list, "$lang: Karte nennt „wartet“");
            $api = self::flat(self::read(($lang === 'en' ? 'docs/en/' : 'docs/') . 'referenz/api.md'));
            foreach (['errors.reading.previousNotEarlier', 'errors.reading.previousInvalid'] as $code) {
                self::assertStringContainsString($code, $api, "$lang: API nennt $code");
                self::assertStringContainsString("'$code'", self::read('src/Services/ReadingService.php'), "Server wirft $code");
            }
        }
    }

    /** Ziele der Punkte (Route ohne Abfrage) → wie die Doku die Seite nennt, gefolgt vom Namen der Art aus `art`. */
    private const TARGET_PAGES = ['#/household/meters' => ['de' => 'Zählerseite von', 'en' => 'meters page of']];

    /**
     * v3.14.0 — der Punkt „Messkonzept“ der Liste „Erste Schritte“ mit Eintrag und Ziel wie im Code: Der Mittelpunkt
     * nennt ihn in der Zeile seiner Gruppe und sagt, wohin er führt (lib/onboarding-steps.js deriveSteps: Gruppe und
     * `href`; `concept=1` öffnet auf der Zählerseite den Assistenten, views/meters.js). Bis dahin suchte TERMS nur das
     * Wort, das dort dreimal steht: Der Punkt in einer anderen Zeile oder ein anderes Ziel im Code blieb grün.
     */
    public function testTheGuideNamesTheConceptItemInItsGroupWithItsTarget(): void
    {
        self::assertSame(1, preg_match_all("/add\\('(\\w+)', \\{ id: 'concept',[^\\n]*?href: '([^']+)'/", self::read('public/js/lib/onboarding-steps.js'), $m),
            'Punkt „Messkonzept“ in lib/onboarding-steps.js');
        [$group, $href] = [$m[1][0], $m[2][0]];
        [$route, $query] = array_pad(explode('?', $href, 2), 2, '');
        parse_str($query, $q);
        self::assertArrayHasKey($route, self::TARGET_PAGES, "Ziel $href: Seite ohne Namen in TARGET_PAGES");
        self::assertSame('1', $q['concept'] ?? null, "Ziel $href öffnet den Assistenten nicht (concept=1)");
        self::assertStringContainsString("q?.get('concept')", self::read('public/js/views/meters.js'), 'Zählerseite öffnet den Assistenten mit concept=1');
        $wrong = [];
        foreach (['de', 'en'] as $lang) {
            [$open, $close] = $lang === 'en' ? ['“', '”'] : ['„', '“'];
            $item = $open . self::value($lang, 'onboarding.item.concept.title') . $close;
            $rel = self::dir($lang) . self::HUB;
            $md = self::read($rel);
            $rows = array_values(array_filter(explode("\n", $md), fn(string $l): bool => str_starts_with($l, '| **') && str_contains($l, $item)));
            $head = '| **' . self::value($lang, "onboarding.group.$group.title") . '** |';
            if (count($rows) !== 1 || !str_starts_with($rows[0], $head)) $wrong[] = "$rel: $item nicht genau einmal in der Zeile „{$head}“: " . implode(' / ', $rows);
            $target = '/' . preg_quote($item, '/') . '[^.]*?' . preg_quote($open . self::flat(self::value($lang, 'concept.title')) . $close, '/')
                . '[^.]*?' . preg_quote(self::TARGET_PAGES[$route][$lang] . ' ' . self::value($lang, 'utilityNames.' . ($q['art'] ?? '')), '/') . '/iu';
            if (!preg_match($target, self::flat($md))) $wrong[] = "$rel: kein Satz, der $item mit seinem Ziel nennt ($target)";
        }
        self::assertSame([], $wrong, "Punkt „Messkonzept“ in „Erste Schritte“:\n" . implode("\n", $wrong));
    }

    public function testTheReadmesAndTheProjectSiteNameTheThreeWaysOfTheStartScreen(): void
    {
        $site = self::flat(self::read('site/src/texte.mjs'));
        foreach (['de' => 'README.de.md', 'en' => 'README.md'] as $lang => $readme) {
            $md = self::flat(self::read($readme));
            foreach (self::README_TERMS as $key) {
                self::assertMatchesRegularExpression(self::quoted($lang, self::value($lang, $key)), $md, "$readme: „" . self::value($lang, $key) . "“ ($key)");
            }
            foreach (self::SITE_TERMS as $key) {
                self::assertMatchesRegularExpression(self::quoted($lang, self::value($lang, $key)), $site, "site/src/texte.mjs ($lang): „" . self::value($lang, $key) . "“ ($key)");
            }
        }
    }

    public function testRetiredNamesAndClaimsAreGone(): void
    {
        $hits = [];
        foreach (['de', 'en'] as $lang) {
            $files = self::RETIRED_FILES[$lang];
            foreach (glob(self::root() . '/' . self::dir($lang) . '*.md') ?: [] as $abs) $files[] = substr($abs, strlen(self::root()) + 1);
            if ($lang === 'de') $files[] = 'site/src/texte.mjs';
            foreach ($files as $rel) {
                $text = self::flat(self::read($rel));
                foreach (self::RETIRED[$lang] as $old) {
                    if (str_contains($text, $old)) $hits[] = "$rel: „{$old}“";
                }
            }
        }
        self::assertSame([], $hits, "Alte Namen oder Aussagen:\n" . implode("\n", $hits));
    }

    public function testEveryTutorialHasGoalStepsAndResultAndTheGuideLinksIt(): void
    {
        foreach (['de', 'en'] as $lang) {
            $hub = self::read(self::dir($lang) . self::HUB);
            foreach ([self::T1, self::T3, self::T5, self::T8, self::T9] as $page) {
                $md = self::read(self::dir($lang) . $page);
                $at = -1;
                foreach (self::HEADS[$lang] as $head) {
                    $pos = strpos($md, "\n$head\n");
                    self::assertNotFalse($pos, self::dir($lang) . "$page: Abschnitt „{$head}“ fehlt");
                    self::assertGreaterThan($at, $pos, self::dir($lang) . "$page: „{$head}“ steht nicht in der Reihenfolge Ziel, Schritte, Ergebnis");
                    $at = $pos;
                }
                self::assertStringContainsString("]($page)", $hub, self::dir($lang) . self::HUB . " verlinkt $page nicht");
            }
        }
    }

    /**
     * v3.14.0 — „Sicherung einspielen“ auf dem Startbildschirm führt zur Karte „Sicherung und Wiederherstellung“; ihr
     * Knopf heißt genauso (mit „…“, weil er erst die Datei wählt), in allen sieben Sprachen. Vorschau, Meldungen und
     * Rückfragen sagen dasselbe Wort und dasselbe Verb.
     */
    public function testTheStartScreenAndTheBackupCardUseOneName(): void
    {
        $wrong = [];
        foreach (self::LANGS as $lang) {
            $start = self::value($lang, 'start.restore');
            $button = rtrim(self::value($lang, 'settings.backup.import'), " …\u{00A0}");
            if ($button !== $start) $wrong[] = "$lang: Startbildschirm „{$start}“, Knopf der Karte „{$button}…“";
            foreach (self::BACKUP_NOUN_KEYS as $key) {
                if (!preg_match(self::BACKUP_NOUN[$lang], self::value($lang, $key))) $wrong[] = "$lang: $key ohne das Wort der Sicherung: „" . self::value($lang, $key) . "“";
            }
            foreach (self::BACKUP_VERB_KEYS as $key) {
                if (!preg_match(self::BACKUP_VERB[$lang], self::value($lang, $key))) $wrong[] = "$lang: $key ohne das Verb des Einspielens: „" . self::value($lang, $key) . "“";
            }
        }
        self::assertSame([], $wrong, "Sicherung mit verschiedenen Namen:\n" . implode("\n", $wrong));
    }

    /**
     * v3.14.0 (Nacharbeit Merge O4+O5) — die Referenz der Ansichten beschreibt die Karte der Sicherung mit den Namen der
     * App, auch den Satz, den Mitglieder statt „Sicherung einspielen …“ lesen; das Datenmodell nennt die Ausstattung aus
     * „Womit?“ und die Liste der ungewählten Vorgaben.
     */
    public function testTheReferenceDescribesTheBackupCardAndTheSetupAnswers(): void
    {
        $missing = [];
        foreach (['de' => 'docs/referenz/', 'en' => 'docs/en/referenz/'] as $lang => $dir) {
            $views = self::flat(self::read($dir . 'ansichten.md'));
            foreach (['settings.backup.title', 'settings.backup.download', 'settings.backup.snapshot', 'settings.backup.import',
                      'settings.backup.adminOnly', 'settings.backup.previewTitle'] as $key) {
                if (!str_contains($views, self::flat(self::value($lang, $key)))) $missing[] = "{$dir}ansichten.md: „" . self::value($lang, $key) . "“ ($key)";
            }
            $model = self::read($dir . 'datenmodell.md');
            foreach (['| `setup_equipment` |', '`default_keys`'] as $needle) {
                if (!str_contains($model, $needle)) $missing[] = "{$dir}datenmodell.md: $needle";
            }
        }
        self::assertSame([], $missing, "Referenz ohne Namen der App:\n" . implode("\n", $missing));
    }

    /**
     * v3.14.0 — im Deutschen heißt sie überall „Sicherung“, im Englischen überall „backup“: kein Katalogtext der App sagt
     * „Backup“ (außer dem Feldnamen `backup_version` und dem Ordner `data/backups/`), keiner „safety copy“ oder
     * „import (the) backup“.
     */
    public function testTheCatalogsSayOneWordForTheBackup(): void
    {
        $hits = [];
        $walk = function (array $node, string $path, string $lang, string $re) use (&$walk, &$hits): void {
            foreach ($node as $k => $v) {
                $key = $path === '' ? (string)$k : "$path.$k";
                if (is_array($v)) { $walk($v, $key, $lang, $re); continue; }
                if (!is_string($v)) continue;
                // v3.15.0 (Paket res) — auch der Name einer gespeicherten Sicherung als Beispiel (`backup_2026-12-21_120000.json`)
                $text = preg_replace('/backup_\d{4}-\d{2}-\d{2}_\d{6}\.json/', '', str_replace(['backup_version', 'data/backups/'], '', $v));
                if (preg_match($re, $text)) $hits[] = "$lang: $key „{$v}“";
            }
        };
        $walk(self::catalog('de'), '', 'de', '/backup/i');
        $walk(self::catalog('en'), '', 'en', '/safety copy|import(?:ed|ing)? (?:a |the )?(?:JSON )?backup|backup (?:not )?imported/i');
        self::assertSame([], $hits, "Andere Namen für die Sicherung:\n" . implode("\n", $hits));
    }
}
