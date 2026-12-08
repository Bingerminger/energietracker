<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Die Vorschau „Sicherung einspielen?“ nennt jeden Topf mit Namen (views/settings-data.js, confirmImport):
 * je Verbrauchsart `settings.backup.pot.<topf>`, auf oberster Ebene `settings.backup.top.<topf>`, auch in der Liste
 * „Bleibt unverändert, weil nicht in der Sicherung“. Bis v3.14.0 kannten die Kataloge nur die Töpfe von v2; Rechnungen,
 * Zeiträume, Mietverhältnis, Viertelstunden und alle späteren erschienen als roher Schlüssel.
 *
 * Die Liste der Töpfe kommt aus BackupService (TOP_POTS, UTILITY_POTS), nicht aus diesem Test: Ein neuer Topf braucht
 * seinen Namen in allen sieben Sprachen, sonst wird dieser Test rot.
 */
final class BackupPotNamesTest extends TestCase
{
    private const LANGUAGES = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    /** @return array<string,mixed> */
    private static function catalog(string $lang): array
    {
        $data = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
        self::assertIsArray($data, "$lang.json");
        return $data;
    }

    private static function text(array $catalog, string $key): ?string
    {
        $node = $catalog;
        foreach (explode('.', $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) return null;
            $node = $node[$part];
        }
        return is_string($node) ? $node : null;
    }

    /** @return list<string> */
    private static function potKeys(): array
    {
        return array_merge(
            array_map(fn(string $k): string => "settings.backup.top.$k", array_keys(BackupService::TOP_POTS)),
            array_map(fn(string $p): string => "settings.backup.pot.$p", BackupService::UTILITY_POTS),
        );
    }

    public function testEveryPotOfTheBackupHasANameInEveryLanguage(): void
    {
        $missing = [];
        foreach (self::LANGUAGES as $lang) {
            $cat = self::catalog($lang);
            foreach (self::potKeys() as $key) {
                $v = self::text($cat, $key);
                if ($v === null || trim($v) === '' || str_contains($v, 'settings.backup.')) $missing[] = "$lang: $key";
            }
        }
        self::assertSame([], $missing, 'Topf ohne Namen in der Vorschau „Sicherung einspielen?“');
    }

    /** Die Vorschau bildet die Namen genau aus diesen Präfixen (sonst prüfte der Test oben die falschen Schlüssel). */
    public function testThePreviewComposesTheNamesFromThesePrefixes(): void
    {
        $js = (string)file_get_contents(dirname(__DIR__, 3) . '/public/js/views/settings-data.js');
        self::assertStringContainsString("t('settings.backup.pot.' + pot)", $js);
        self::assertStringContainsString("t('settings.backup.top.' + u)", $js);
        self::assertStringContainsString("t('settings.backup.top.' + key)", $js);
    }
}
