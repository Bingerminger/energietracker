<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\HouseholdImportService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket B3) — Zusagen der Doku zum Umzug aus einer anderen App hält ein Test (Lektion 31), DE und EN:
 *   - die Grenzen in der API-Referenz (Zeilen der Vorschau, Vorgeschichte des Modells, Zahl der Zähler);
 *   - die Versionen von Home Assistant in der Anleitung (Statistik im Download, Ende der Stunde);
 *   - die Wege der Anleitung mit den Bezeichnungen der Oberfläche in derselben Sprache (Lektion 102).
 */
#[CoversNothing]
final class HouseholdImportDocsTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function claim(string $rel, string $name): string
    {
        $md = (string)file_get_contents(self::root() . '/' . $rel);
        $start = strpos($md, "<!-- doc-claim: $name -->");
        self::assertNotFalse($start, "$rel: doc-claim $name fehlt");
        $end = strpos($md, '<!-- /doc-claim -->', $start);
        self::assertNotFalse($end, "$rel: Ende von $name fehlt");
        return substr($md, $start, $end - $start);
    }

    /** @return array<string, array{0:string, 1:string, 2:string}> Sprache, API-Referenz, Anleitung */
    public static function docs(): array
    {
        return ['de' => ['de', 'docs/referenz/api.md', 'docs/anleitungen/umzug.md'],
                'en' => ['en', 'docs/en/referenz/api.md', 'docs/en/anleitungen/umzug.md']];
    }

    #[DataProvider('docs')]
    public function testTheLimitsOfTheReferenceAreTheService(string $lang, string $api, string $guide): void
    {
        $t = self::claim($api, 'household-import-limits');
        foreach ([HouseholdImportService::ROWS_SHOWN, HouseholdImportService::MODEL_DAYS, HouseholdImportService::MAX_SERIES] as $n) {
            self::assertMatchesRegularExpression('/\b' . $n . '\b/', $t, "$api: $n");
        }
        self::assertStringContainsString((string)HouseholdImportService::MAX_SERIES, (string)file_get_contents(self::root() . '/' . $guide));
    }

    #[DataProvider('docs')]
    public function testTheHomeAssistantVersionsOfTheGuide(string $lang, string $api, string $guide): void
    {
        $t = self::claim($guide, 'ha-statistics-version');
        self::assertStringContainsString('Home Assistant ' . HouseholdImportService::HA_STATISTICS_SINCE, $t);
        self::assertStringContainsString('Home Assistant ' . HouseholdImportService::HA_STATISTICS_END_SINCE, $t);
        self::assertStringContainsString(implode(',', HouseholdImportService::HA_HEADER), (string)file_get_contents(self::root() . '/' . $guide));
    }

    #[DataProvider('docs')]
    public function testTheWaysOfTheGuideUseTheLabelsOfTheApp(string $lang, string $api, string $guide): void
    {
        $cat = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true);
        $get = fn(string $path) => array_reduce(explode('.', $path), fn($o, $k) => is_array($o) ? ($o[$k] ?? null) : null, $cat);
        $md = (string)file_get_contents(self::root() . '/' . $guide);
        foreach (['move.title', 'move.entry.button', 'setup.values.move', 'settings.backup.reason.import', 'settings.page.data.title',
                  'nav.settings', 'move.check', 'import.series.previewButton', 'move.series.skip'] as $k) {
            $label = $get($k);
            self::assertIsString($label, $k);
            self::assertStringContainsString($label, $md, "$guide: „{$label}“ ($k)");
        }
    }
}
