<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\ReadingService;
use Energietracker\Services\StandingReadingService;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (#69, E11) — Was die Doku über „Stehende Stände entfernen“ sagt, hängt am Code und am Katalog: die Art in der
 * Agenda-Tabelle mit ihren Feldern und dem Fenster, die beiden Routen, der Rückweg im Verlauf und das Beispiel des Titels
 * in der Anleitung (DE und EN).
 */
final class StandingReadingsDocsTest extends TestCase
{
    private static function file(string $rel): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
    }

    /** @return array<string,mixed> */
    private static function catalog(string $lang): array
    {
        return json_decode(self::file("public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheApiDocumentsKindRoutesAndUndo(): void
    {
        self::assertContains(StandingReadingService::KIND, AgendaService::KINDS);
        self::assertContains(StandingReadingService::KIND, ActivityService::MANUAL_KINDS, 'abhakbar, wie die Doku sagt');
        $window = StandingReadingService::WINDOW_DAYS;
        foreach (['de' => ['docs/referenz/api.md', "höchstens $window Tage"], 'en' => ['docs/en/referenz/api.md', "at most $window days"]] as [$rel, $span]) {
            $doc = self::file($rel);
            self::assertMatchesRegularExpression('/^\| `reading_catchup` \*\(v3\.14\.0, GitHub #69\)\* \|.*' . preg_quote($span, '/') . '/m', $doc, "$rel: Art und Fenster");
            self::assertMatchesRegularExpression('/^\| `reading_catchup` .*`\{utility, meter_id, changed_on, last_standing, resumed_on, days_unchanged, standing, counter, unit, icon\}`/m',
                $doc, "$rel: ref wie im Code");
            self::assertMatchesRegularExpression('/^\| GET \| `\/api\/utility\/\{u\}\/meters\/\{id\}\/standing-readings` \|/m', $doc, "$rel: Liste");
            self::assertMatchesRegularExpression('/^\| POST \| `\/api\/utility\/\{u\}\/meters\/\{id\}\/standing-readings\/remove` \|/m', $doc, "$rel: Löschen");
            foreach (['errors.reading.standingNotFound', 'errors.reading.standingChanged', 'errors.reading.standingTaken', 'activity.standingRemoved'] as $code) {
                self::assertStringContainsString("`$code`", $doc, "$rel: $code");
            }
        }
    }

    /** Die Einstellung nennt, dass dieselbe Schwelle auch den Hinweis nach der Lücke und den Knopf steuert (0 = aus). */
    public function testTheSettingNamesBothHintsAndTheGuideTheQuarterHours(): void
    {
        foreach (['de' => ['docs/referenz/einstellungen.md', 'Dieselbe Schwelle gilt für den Hinweis nach der Lücke und den Knopf „%s“; 0 schaltet auch sie aus',
                           'docs/anleitungen/home-assistant.md', 'Viertelstunden aus Pushes mit Zeitstempel bleiben, wie sie sind.'],
                  'en' => ['docs/en/referenz/einstellungen.md', 'The same threshold applies to the note after the gap and the button “%s”; 0 switches them off, too',
                           'docs/en/anleitungen/home-assistant.md', 'Quarter hours from pushes with a timestamp stay as they are.']]
                 as $lang => [$settings, $sentence, $guide, $quarter]) {
            $row = '';
            foreach (explode("\n", self::file($settings)) as $line) if (str_starts_with($line, '| `alert_days_unchanged_ingest`')) $row = $line;
            self::assertStringContainsString(sprintf($sentence, self::catalog($lang)['standing']['remove']), $row, "$settings: Zeile der Einstellung");
            self::assertStringContainsString($quarter, (string)preg_replace('/\s+/u', ' ', self::file($guide)), "$guide: Viertelstunden");
        }
    }

    /**
     * v3.15.0 (#113) — Die Referenz nennt die Felder, an denen ein bearbeiteter Stand aus Home Assistant zum eigenen wird
     * (geprüft in StandingReadingsEditedTest), und die Anleitung den Knopf „Stand ist richtig“ wie der Katalog. Der Satz
     * unter der Liste im Dialog sagt dasselbe mit demselben Namen.
     */
    public function testEditedReadingsFromHomeAssistantStayAsTheDocsSay(): void
    {
        foreach (['de' => ['docs/referenz/api.md', 'docs/anleitungen/home-assistant.md', '„%s“'],
                  'en' => ['docs/en/referenz/api.md', 'docs/en/anleitungen/home-assistant.md', '“%s”']] as $lang => [$api, $guide, $quote]) {
            $md = self::file($api);
            $start = strpos($md, '<!-- doc-claim: edited-ingest-stays -->');
            self::assertNotFalse($start, "$api: doc-claim fehlt");
            $claim = substr($md, $start, (int)strpos($md, '<!-- /doc-claim -->', $start) - $start);
            foreach (['`edited`', '`is_verified`', '`is_billing_only`', '`reading_stale`', '`ingest`', 'GitHub #113'] as $w) {
                self::assertStringContainsString($w, $claim, "$api: $w");
            }
            self::assertStringContainsString($lang === 'de' ? '### Ablesungen: `edited` *(v3.15.0, additiv)*' : '### Readings: `edited` *(v3.15.0, additive)*', $md);
            // E77 — der Abschnitt nennt jedes Feld, das den Merker setzt (ReadingService::HANDLED)
            $section = substr($md, (int)strpos($md, $lang === 'de' ? '### Ablesungen: `edited`' : '### Readings: `edited`'), 1600);
            foreach (ReadingService::HANDLED as $f) self::assertStringContainsString("`$f`", $section, "$api: $f");
            $c = self::catalog($lang);
            $verify = sprintf($quote, $c['readingCheck']['verify']['one']);
            $flat = (string)preg_replace('/\s+/u', ' ', self::file($guide));
            self::assertStringContainsString($verify, $flat, "$guide: Knopf wie im Katalog");
            // die Handgriffe der Anleitung heißen wie in der Oberfläche
            foreach ([$c['utility']['photo']['add'], $c['readingsEntry']['row']['estimated'], $c['readingsEntry']['row']['reported'],
                      $c['utility']['readingModal']['billingOnly']] as $label) {
                self::assertStringContainsString(sprintf($quote, $label), $flat, "$guide: „{$label}“");
            }
            self::assertStringContainsString($verify, $c['standing']['dialog']['kept'], "$lang: Satz im Dialog mit demselben Namen");
        }
    }

    /** Das Beispiel in der Anleitung ist der Titel aus dem Katalog, mit den Tagen in der Schreibweise der Sprache. */
    public function testTheGuideShowsTheTitleAsTheAppWritesIt(): void
    {
        $window = StandingReadingService::WINDOW_DAYS;
        foreach (['de' => ['docs/anleitungen/home-assistant.md', 'Wasser', '26.09.2026', '03.10.2026', 'Waschküche', "bis $window Tage", 'Stehende Stände entfernen'],
                  'en' => ['docs/en/anleitungen/home-assistant.md', 'Water', '26/09/2026', '03/10/2026', 'Laundry room', "up to $window days", 'Remove unchanged readings']]
                 as $lang => [$rel, $label, $from, $until, $meter, $span, $button]) {
            $c = self::catalog($lang);
            $title = strtr($c['calendar']['event']['readingCatchUp'], ['{label}' => $label, '{date}' => $from, '{until}' => $until, '{meter}' => $meter]);
            $flat = (string)preg_replace('/\s+/u', ' ', self::file($rel));
            self::assertStringContainsString($title, $flat, "$rel: Beispiel wie im Katalog");
            self::assertStringContainsString('`reading_catchup`', $flat);
            self::assertSame($button, $c['standing']['remove'], "$lang: Knopf wie in der Anleitung");
            self::assertStringContainsString($lang === 'de' ? "Knopf „{$button}“" : "Button “{$button}”", $flat);
            self::assertStringContainsString($span, $flat, "$rel: Fenster wie im Code");
        }
    }
}
