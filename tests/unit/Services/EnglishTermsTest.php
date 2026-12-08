<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Englisch: je deutschem Begriff eine englische Form, in Katalog, Handbuch, Funktionsliste und README.
 * Sonderkündigungsrecht = „special right to terminate“, Wallbox = „wallbox“, Tankbuch = „tank ledger“ (wie die
 * Funktionsliste), Handbuch = „Handbook“, der Knopf „Übernehmen“ = „Take over“ (Posteingang, Entwurf, evcc, Umzug und
 * die Vorschläge der KI gleich). Zeilenumbrüche zählen wie Leerzeichen.
 */
#[CoversNothing]
final class EnglishTermsTest extends TestCase
{
    /** Abgelöste Formen. */
    private const OLD = [
        'right to cancel' => '/\bright to cancel\b/i',
        'wall box' => '/\bwall ?> ?box(es)?\b|\bwall box(es)?\b/i',
        'tank log / tank book' => '/\btank (log|book)\b/i',
    ];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, string> */
    private static function flatten(array $a, string $p = ''): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            $q = $p === '' ? (string)$k : "$p.$k";
            if (is_array($v)) $out += self::flatten($v, $q);
            elseif (is_string($v)) $out[$q] = $v;
        }
        return $out;
    }

    /** @return array<string, string> Ort → Text (Leerraum zu einem Leerzeichen) */
    private static function texts(): array
    {
        $root = self::root();
        $out = [];
        foreach (self::flatten(json_decode((string)file_get_contents("$root/public/locales/en.json"), true)) as $k => $v) {
            $out["en.json $k"] = $v;
        }
        $f = json_decode((string)file_get_contents("$root/docs/referenz/funktionen.json"), true);
        foreach (self::flatten($f) as $k => $v) {
            if (str_ends_with($k, '.en')) $out["funktionen.json $k"] = $v;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/docs/en", \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'md') continue;
            $out[substr($file->getPathname(), strlen($root) + 1)] = (string)file_get_contents($file->getPathname());
        }
        foreach (['README.md', 'demo-data/README.md'] as $rel) $out[$rel] = (string)file_get_contents("$root/$rel");
        return array_map(static fn(string $s): string => (string)preg_replace('/\s+/u', ' ', $s), $out);
    }

    public function testNoReplacedEnglishTermIsLeft(): void
    {
        $hits = [];
        foreach (self::texts() as $where => $text) {
            foreach (self::OLD as $name => $re) {
                if (preg_match($re, $text, $m)) $hits[] = "$where: „{$m[0]}“ ($name)";
            }
        }
        self::assertSame([], $hits);
    }

    public function testOneEnglishFormPerTerm(): void
    {
        $en = self::flatten(json_decode((string)file_get_contents(self::root() . '/public/locales/en.json'), true));
        // Knopf „Übernehmen“: Vorschläge der KI wie Posteingang, evcc und Umzug
        foreach (['settings.mcp.apply', 'inbox.gist.action.apply', 'evcc.preview.apply', 'move.importButton'] as $k) {
            self::assertSame('Take over', $en[$k] ?? null, $k);
        }
        self::assertSame('Take over the proposal?', $en['settings.mcp.applyTitle'] ?? null);
        self::assertStringContainsString('“Take over”', $en['settings.mcp.proposalsHintApp'] ?? '');
        // Handbuch: Hilfe und Lesestoff der KI gleich
        self::assertSame($en['help.links.handbook'] ?? null, $en['mcp.resources.hilfe.title'] ?? '');
        self::assertSame('Handbook', $en['help.links.handbook'] ?? null);
        // Tankbuch wie die Funktionsliste
        self::assertSame('Tank ledger', $en['glossary.tankBook.term'] ?? null);
        self::assertStringContainsString('**Tank ledger**', (string)file_get_contents(self::root() . '/docs/en/verstehen/09-glossar.md'));
    }
}
