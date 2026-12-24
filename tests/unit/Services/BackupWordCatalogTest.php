<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#119) — Ein Wort je Sprache für die Sicherung: Auf der Karte „Sicherung und Wiederherstellung“ und in den
 * Meldungen hieß derselbe Stand bis v3.14 in 25 deutschen und englischen Texten noch „Snapshot“. Kein Text der
 * Oberfläche nennt das Wort mehr, auch nicht in einem zusammengesetzten Wort; die übrigen fünf Sprachen hält die
 * Termbase (tests/fixtures/termbase.json, Begriff `backup`, CatalogStyleTest::testTermbase). Schlüssel, Fehlercodes und
 * die Endpunkte der API (`backup/snapshots`) bleiben, wie sie sind.
 */
#[CoversNothing]
final class BackupWordCatalogTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string,string> Schlüssel mit Punkten → Text */
    private static function flat(string $lang): array
    {
        $out = [];
        $walk = function (mixed $node, string $path) use (&$walk, &$out): void {
            if (is_string($node)) { $out[$path] = $node; return; }
            if (is_array($node)) foreach ($node as $k => $v) $walk($v, $path === '' ? (string)$k : "$path.$k");
        };
        $walk(json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true), '');
        return $out;
    }

    public function testNoInterfaceTextInGermanOrEnglishSaysSnapshot(): void
    {
        $hits = [];
        foreach (['de', 'en'] as $lang) {
            foreach (self::flat($lang) as $key => $text) if (stripos($text, 'snapshot') !== false) $hits[] = "$lang $key: $text";
        }
        self::assertSame([], $hits, "„Snapshot“ in Texten der Oberfläche:\n" . implode("\n", $hits));
    }

    /**
     * Die Doku zitiert die Oberfläche mit den neuen Namen: Die alten Namen der Karte stehen nur noch als Rückblick
     * („bis v3.14 …“). Die Endpunkte der API (`backup/snapshots`) und technische Stellen in `data/backups/` bleiben.
     */
    public function testTheDocsQuoteTheNewNames(): void
    {
        $old = ['Snapshot speichern', 'Gespeicherte Snapshots', 'gespeicherten Snapshots', 'Save snapshot', 'Stored snapshots', 'stored snapshots'];
        $hits = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/docs', \FilesystemIterator::SKIP_DOTS));
        foreach ([...iterator_to_array($files, false), new \SplFileInfo(self::root() . '/INSTALL.md'), new \SplFileInfo(self::root() . '/INSTALL.de.md')] as $f) {
            if (!str_ends_with($f->getPathname(), '.md') || str_contains($f->getPathname(), '/entwicklung/')) continue;
            $text = (string)file_get_contents($f->getPathname());
            foreach ($old as $label) {
                $at = 0;
                while (($at = strpos($text, $label, $at)) !== false) {
                    $before = substr($text, max(0, $at - 30), min(30, $at));
                    if (!preg_match('/(bis|up\s+to)\s+v3\.14/u', $before)) $hits[] = substr($f->getPathname(), strlen(self::root()) + 1) . ": „{$label}“";
                    $at += strlen($label);
                }
            }
        }
        self::assertSame([], $hits, "Doku mit dem alten Namen der Oberfläche:\n" . implode("\n", $hits));
    }

    /** Die Karte nennt die gespeicherten Sicherungen mit dem Wort ihrer Sprache (dasselbe wie für die Sicherung als Datei). */
    public function testTheBackupCardUsesTheWordOfItsLanguage(): void
    {
        $base = json_decode((string)file_get_contents(self::root() . '/tests/fixtures/termbase.json'), true);
        $term = array_values(array_filter($base['terms'], fn(array $t): bool => ($t['id'] ?? '') === 'backup'))[0] ?? null;
        self::assertIsArray($term, 'Begriff `backup` in der Termbase');
        self::assertCount(7, $term['use'], 'je Sprache ein Wort');
        self::assertCount(7, $term['avoid'], 'je Sprache das alte Wort, das nicht mehr vorkommt');
        foreach ($term['use'] as $lang => $use) {
            $word = explode(' ', $use)[0];   // „copia de seguridad“ → „copia“ (auch in der Mehrzahl „Copias de seguridad“)
            $cat = self::flat($lang);
            foreach (['settings.backup.title', 'settings.backup.snapshot', 'settings.backup.snapshotsTitle', 'settings.backup.snapRestoreTitle',
                      'household.reset.effect.snapshots'] as $key) {
                self::assertStringContainsStringIgnoringCase($word, $cat[$key] ?? '', "$lang $key");
            }
        }
    }
}
