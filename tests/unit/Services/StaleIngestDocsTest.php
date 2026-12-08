<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\SettingsService;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (#69) — Was die Doku über „Stand aus Home Assistant steht“ sagt, hängt am Code und am Katalog: Schlüssel und
 * Vorgabe der Einstellung, ihre Beschriftung, die Art in der Agenda-Tabelle, die neuen Felder von /api/summary und das
 * Beispiel des Titels in der Anleitung (DE und EN).
 */
final class StaleIngestDocsTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function file(string $rel): string
    {
        return (string)file_get_contents(self::root() . '/' . $rel);
    }

    /** @return array<string,mixed> */
    private static function catalog(string $lang): array
    {
        return json_decode(self::file("public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheSettingIsDocumentedWithItsDefaultAndLabel(): void
    {
        $default = (new \ReflectionClassConstant(SettingsService::class, 'DEFAULTS'))->getValue()['alert_days_unchanged_ingest'];
        self::assertSame(3, $default, 'Vorgabe 3 Tage (Entscheidung des Maintainers)');
        self::assertSame([0, 3650, true], SettingsService::NUMBER_LIMITS['alert_days_unchanged_ingest'], '0 heißt aus');
        foreach (['de' => 'docs/referenz/einstellungen.md', 'en' => 'docs/en/referenz/einstellungen.md'] as $lang => $rel) {
            $c = self::catalog($lang);
            $label = $c['settings']['field']['alert_days_unchanged_ingest']['label'] . ' … ' . $c['settings']['unit']['daysUnchanged'];
            self::assertMatchesRegularExpression('/^\| `alert_days_unchanged_ingest` \*\(v3\.14\.0\)\* \| ' . $default . ' \| ' . preg_quote($label, '/') . ' \|/m',
                self::file($rel), "$rel: Schlüssel, Vorgabe und Beschriftung wie im Katalog");
            self::assertStringContainsString($lang === 'de' ? '**0 schaltet den Hinweis aus.**' : '**0 switches the note off.**', self::file($rel));
        }
        foreach (['docs/referenz/datenmodell.md', 'docs/en/referenz/datenmodell.md'] as $rel) {
            self::assertMatchesRegularExpression('/^\| `alert_days_unchanged_ingest` \| ' . $default . ' \|/m', self::file($rel), $rel);
        }
    }

    public function testTheApiDocumentsTheKindAndTheSummaryFields(): void
    {
        self::assertContains('reading_stale', AgendaService::KINDS);
        self::assertContains('reading_stale', ActivityService::MANUAL_KINDS, 'abhakbar, wie die Doku sagt');
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $rel) {
            $doc = self::file($rel);
            self::assertMatchesRegularExpression('/^\| `reading_stale` \*\(v3\.14\.0, GitHub #69\)\* \|.*`source: ingest`.*`alert_days_unchanged_ingest`/m', $doc, "$rel: Art in der Tabelle");
            self::assertMatchesRegularExpression('/^\| `reading_stale` .*`\{utility, meter_id, changed_on, last_reading, days_unchanged, counter, unit, icon\}`/m', $doc, "$rel: ref wie im Code");
            self::assertMatchesRegularExpression('/^\| `last_change_date`, `days_since_change` \|/m', $doc, "$rel: Felder von /api/summary");
        }
    }

    /** Das Beispiel in der Anleitung ist der Titel aus dem Katalog, mit dem Tag in der Schreibweise der Sprache. */
    public function testTheGuideShowsTheTitleAsTheAppWritesIt(): void
    {
        foreach (['de' => ['docs/anleitungen/home-assistant.md', 'Wasser', '26.09.2026', 'Waschküche'],
                  'en' => ['docs/en/anleitungen/home-assistant.md', 'Water', '26/09/2026', 'Laundry room']] as $lang => [$rel, $label, $date, $meter]) {
            $title = strtr(self::catalog($lang)['calendar']['event']['readingStale'], ['{label}' => $label, '{date}' => $date, '{meter}' => $meter]);
            $flat = (string)preg_replace('/\s+/u', ' ', self::file($rel));
            self::assertStringContainsString($title, $flat, "$rel: Beispiel wie im Katalog");
            self::assertStringContainsString('`reading_stale`', $flat);
            self::assertStringContainsString($lang === 'de' ? 'seit **3 Tagen** unverändert' : 'has not changed for **3 days**', $flat, "$rel: die Vorgabe");
        }
    }
}
