<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Rights;
use Energietracker\Country\De\DeData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1027, Welle 4, Entscheidung P2-F3 a) — Die Seite „Länderkern Deutschland“ hängt am Code (Lektion 31, 99):
 * Jede Tabelle in De\DeData::META steht in `docs/entwicklung/laenderkern-de.md` (und im EN-Spiegel) in genau einer Zeile
 * `| \`NAME\` <!-- doc-claim: de-data NAME --> | Inhalt | Wert | Einheit | Gültig | \`quelle\`: Norm | Stand | Termin |`
 * mit demselben Wert, derselben Gültigkeit, Quelle, Stand und Termin der nächsten Prüfung; keine Zeile ohne Tabelle.
 */
#[CoversClass(DeData::class)]
final class DeDataDocTest extends TestCase
{
    private const PAGES = ['de' => 'docs/entwicklung/laenderkern-de.md', 'en' => 'docs/en/entwicklung/laenderkern-de.md'];
    private const WORDS = [
        'de' => ['yes' => 'ja', 'no' => 'nein', 'list' => 'Liste', 'open' => 'offen', 'year' => 'je Jahr', 'to' => ' bis '],
        'en' => ['yes' => 'yes', 'no' => 'no', 'list' => 'list', 'open' => 'open', 'year' => 'per year', 'to' => ' to '],
    ];

    /** @return array<string, array{0:string}> */
    public static function langs(): array
    {
        return ['de' => ['de'], 'en' => ['en']];
    }

    private static function fmt(mixed $v, string $lang): string
    {
        if (is_bool($v)) return self::WORDS[$lang][$v ? 'yes' : 'no'];
        if (is_int($v)) return (string)$v;
        if (is_float($v)) {
            $s = rtrim(rtrim(sprintf('%.6F', $v), '0'), '.');
            return $lang === 'de' ? str_replace('.', ',', $s) : $s;
        }
        return (string)$v;
    }

    /** Wert und Gültigkeit einer Tabelle, wie die Seite sie schreibt. @return array{0:string, 1:string} */
    private static function cells(mixed $v, string $lang): array
    {
        $w = self::WORDS[$lang];
        $isYear = is_array($v) && $v !== [] && !array_is_list($v) && array_filter(array_keys($v), 'is_int') === array_keys($v);
        $isDated = is_array($v) && array_is_list($v) && is_array($v[0] ?? null) && array_key_exists('valid_from', $v[0]);
        if ($isYear) {
            [$a, $b] = [min(array_keys($v)), max(array_keys($v))];
            return [$a === $b ? (string)$a : $a . '–' . $b, $w['year']];
        }
        if ($isDated) {
            $value = count($v) === 1 && is_scalar($v[0]['value']) ? self::fmt($v[0]['value'], $lang) : $w['list'];
            $open = array_filter($v, fn($r) => $r['valid_from'] !== null || $r['valid_to'] !== null) === [];
            return [$value, $open ? $w['open']
                : implode('; ', array_map(fn($r) => ($r['valid_from'] ?? '…') . $w['to'] . ($r['valid_to'] ?? '…'), $v))];
        }
        if (is_int($v) || is_float($v)) return [self::fmt($v, $lang), '–'];
        return [$w['list'], '–'];
    }

    /** @return array<string, list<string>> Tabelle → Zellen der Zeile */
    private static function rows(string $lang): array
    {
        $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . self::PAGES[$lang]);
        $rows = [];
        foreach (explode("\n", $md) as $line) {
            if (!preg_match('/^\| `([A-Z0-9_]+)` <!-- doc-claim: de-data ([A-Z0-9_]+) --> \|(.*)\|$/u', $line, $m)) continue;
            self::assertSame($m[1], $m[2], "Name und Marke verschieden: $line");
            self::assertArrayNotHasKey($m[1], $rows, "$lang: {$m[1]} doppelt");
            $rows[$m[1]] = array_map('trim', explode(' | ', ' ' . $m[3] . ' '));
        }
        return $rows;
    }

    #[DataProvider('langs')]
    public function testEveryTableOfTheModuleHasExactlyOneRowWithTheSameDetails(string $lang): void
    {
        $rows = self::rows($lang);
        self::assertSame(array_keys(DeData::META), array_keys($rows), "$lang: dieselben Tabellen in derselben Reihenfolge wie META");
        foreach (DeData::META as $table => $meta) {
            self::assertCount(7, $rows[$table], "$lang $table: sieben Spalten nach dem Namen");
            [$content, $value, $unit, $valid, $source, $checked, $next] = $rows[$table];
            self::assertNotSame('', $content, "$lang $table: Inhalt");
            [$v, $g] = self::cells(constant(DeData::class . '::' . $table), $lang);
            self::assertSame($v, $value, "$lang $table: Wert");
            self::assertSame($meta['unit'], $unit, "$lang $table: Einheit");
            self::assertSame($g, $valid, "$lang $table: Gültig");
            $norm = DeData::SOURCES[$meta['source']]['norm'] ?? Rights::rule('DE', $meta['source'])['norm'] ?? null;
            self::assertNotNull($norm, "$table: Quelle {$meta['source']} unbekannt");
            self::assertSame("`{$meta['source']}`: $norm", $source, "$lang $table: Quelle");
            self::assertSame($meta['checked_on'] ?? '–', $checked, "$lang $table: Stand");
            self::assertSame($meta['next_review'] ?? '–', $next, "$lang $table: nächste Prüfung");
        }
    }

    public function testThePageExplainsThePlaceholderAndTheTwoOpenPlacesOfGermanLaw(): void
    {
        foreach (self::PAGES as $lang => $rel) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
            self::assertStringContainsString('CO2_PRICE_PENDING', $md, $lang);
            self::assertStringContainsString('@leak N1027', $md, $lang);
            self::assertStringContainsString('(../referenz/rechtsgrundlagen.md)', $md, $lang);
        }
    }
}
