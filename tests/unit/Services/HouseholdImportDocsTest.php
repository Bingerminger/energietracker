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
                  'nav.settings', 'move.check', 'import.series.previewButton', 'move.series.skip',
                  // v3.15.0 (Paket P6) — Erkennung am Kopf
                  'move.preset.general', 'move.format.none', 'move.format.ownReadings', 'meterNames.strom', 'utility.readingModal.billingOnly'] as $k) {
            $label = $get($k);
            self::assertIsString($label, $k);
            self::assertStringContainsString($label, $md, "$guide: „{$label}“ ($k)");
        }
        // „Erkannt:“ — der hervorgehobene Anfang des Hinweises
        self::assertSame(1, preg_match('/^\*\*(.+?)\*\*/', (string)$get('move.format.detected'), $m));
        self::assertStringContainsString($m[1], $md, "$guide: „{$m[1]}“");
    }

    /**
     * v3.15.0 (Paket P6, E27) — Die Anleitung nennt jeden Merker, den der Umzug aus Spalten liest, mit der Bezeichnung der
     * Vorschau; die Liste der Vorschau (FLAG_LABELS im Dialog) ist genau HouseholdImportService::FIELD_COLS.
     */
    #[DataProvider('docs')]
    public function testTheGuideNamesEveryFlagOfTheMove(string $lang, string $api, string $guide): void
    {
        $cat = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true);
        $get = fn(string $path) => array_reduce(explode('.', $path), fn($o, $k) => is_array($o) ? ($o[$k] ?? null) : null, $cat);
        $t = self::claim($guide, 'move-flags');
        $prefix = trim((string)strstr((string)$get('move.preview.flags'), '{list}', true));
        self::assertNotSame('', $prefix);
        self::assertStringContainsString($prefix, preg_replace('/\s+/', ' ', $t), "$guide: Satz der Vorschau");
        $js = (string)file_get_contents(self::root() . '/public/js/components/household-import.js');
        self::assertSame(1, preg_match('/export const FLAG_LABELS = \{(.*?)\};/s', $js, $m));
        preg_match_all("/(\w+): '(move\.preview\.flag\.\w+)'/", $m[1], $pairs, PREG_SET_ORDER);
        $fields = array_column($pairs, 1);
        sort($fields);
        $want = HouseholdImportService::FIELD_COLS;
        sort($want);
        self::assertSame($want, $fields, 'die Vorschau nennt jedes Feld');
        foreach ($pairs as [, $field, $key]) {
            self::assertIsString($get($key), $key);
            self::assertStringContainsString($get($key) . ' (', preg_replace('/\s+/', ' ', $t), "$guide: $field");
        }
    }

    /**
     * v3.15.0 (Paket P6, E14) — Die Tabelle „Erkannte Formate“ ist die Liste der Vorlagen: je Vorlage eine Zeile in
     * derselben Reihenfolge mit dem Namen der Oberfläche, der Kopfzeile wörtlich, den Versionen und dem Tag des Belegs.
     */
    #[DataProvider('docs')]
    public function testTheRecognisedFormatsOfTheGuideAreTheTemplates(string $lang, string $api, string $guide): void
    {
        $cat = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true);
        $get = fn(string $path) => array_reduce(explode('.', $path), fn($o, $k) => is_array($o) ? ($o[$k] ?? null) : null, $cat);
        $rows = array_values(array_filter(explode("\n", self::claim($guide, 'import-formats')),
            fn($l) => str_starts_with($l, '| ') && str_contains($l, '`')));
        $formats = array_values(\Energietracker\Config\ImportFormats::FORMATS);
        self::assertCount(count($formats), $rows, "$guide: eine Zeile je Vorlage");
        foreach ($formats as $i => $f) {
            $row = $rows[$i];
            self::assertStringStartsWith('| ' . $get($f['name']) . ' |', $row, "$guide: Name");
            self::assertStringContainsString('| `' . implode(';', $f['header']) . '` |', $row, "$guide: Kopfzeile");
            self::assertMatchesRegularExpression('/\b' . preg_quote($f['evidence']['from'], '/') . '\b/', $row, "$guide: ab Version");
            if ($f['evidence']['until'] !== null) self::assertMatchesRegularExpression('/\b' . preg_quote($f['evidence']['until'], '/') . '\b/', $row, "$guide: bis Version");
            $checked = $lang === 'de' ? date('d.m.Y', (int)strtotime($f['evidence']['checked'])) : $f['evidence']['checked'];
            self::assertStringContainsString($checked, $row, "$guide: Stand");
        }
        // die API-Referenz nennt, wie viel vom Kopf die Erkennung liest
        self::assertMatchesRegularExpression('/\b(ersten|first) ' . \Energietracker\Config\ImportFormats::HEAD_RECORDS . '\b/',
            (string)file_get_contents(self::root() . '/' . $api), "$api: Datensätze der Erkennung");
    }
}
