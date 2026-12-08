<?php
declare(strict_types=1);

namespace Energietracker\Tests\Storage;

use Energietracker\Storage\MemoryPeak;
use Energietracker\Storage\ResultCache;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (N1006, Paket B1) — Was die Doku über die gemerkten Ergebnisse sagt, hängt an den Konstanten (Lektion 99):
 * Schalter und Werte (docker.md), Wartezeit, Größe und Ordner (webserver.md), welche Ordner nicht zählen
 * (datenmodell.md), die sieben Tage der Speicherspitze; je Deutsch und Englisch.
 */
#[CoversNothing]
final class ResultCacheDocsTest extends TestCase
{
    private static function doc(string $rel): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/docs/' . $rel);
    }

    /** @return string die Zeile der Tabelle zu `$var` */
    private static function row(string $doc, string $var): string
    {
        foreach (explode("\n", $doc) as $l) if (str_starts_with($l, "| `$var` |")) return $l;
        self::fail("$var fehlt in der Tabelle");
    }

    public function testTheSwitchIsDocumentedWithItsValues(): void
    {
        self::assertSame(['off', '0', 'false', 'no'], ResultCache::ENV_OFF);
        foreach (['betrieb/docker.md' => ['Mit `off`', 'Gleichwertig sind `0`, `false` und `no`'],
                  'en/betrieb/docker.md' => ['With `off`', '`0`, `false` and `no` do the same']] as $file => $claims) {
            $row = self::row(self::doc($file), ResultCache::ENV);
            foreach ($claims as $c) self::assertStringContainsString($c, $row, $file);
            self::assertStringContainsString('`' . ResultCache::DIR . '/`', $row, "$file: der Ordner");
        }
    }

    public function testTheWebServerPageNamesTheRulesOfTheCode(): void
    {
        self::assertSame(2.0, ResultCache::SETTLE_SECONDS);
        self::assertSame(256 * 1048576, ResultCache::MAX_BYTES);
        self::assertSame(7, MemoryPeak::KEEP_DAYS);
        $de = self::doc('betrieb/webserver.md');
        $en = self::doc('en/betrieb/webserver.md');
        foreach ([[$de, ['zwei Sekunden lang nichts', 'höchstens 256 MB', 'im Ordner `cache/`', 'letzten sieben Tage', '`ET_CACHE=off`']],
                  [$en, ['nothing for two seconds', 'at most 256 MB', 'in the `cache/` folder', 'last seven days', '`ET_CACHE=off`']]] as [$doc, $claims]) {
            foreach ($claims as $c) self::assertStringContainsString($c, $doc);
        }
    }

    public function testTheDataModelNamesTheFoldersThatDoNotCount(): void
    {
        self::assertSame(['cache', 'intervals', 'attachments', 'logs'], ResultCache::NOT_INPUT);
        foreach (['referenz/datenmodell.md' => 'alle JSON-Dateien außer `cache/`, `intervals/`,
  `attachments/` und `logs/`', 'en/referenz/datenmodell.md' => 'all JSON files except `cache/`, `intervals/`, `attachments/` and
  `logs/`'] as $file => $claim) {
            $doc = self::doc($file);
            self::assertStringContainsString($claim, $doc, $file);
            self::assertStringContainsString('├── cache/', $doc, "$file: im Verzeichnisbaum");
            self::assertStringContainsString('`' . MemoryPeak::FILE . '`', $doc, $file);
        }
    }
}
