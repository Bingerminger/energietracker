<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\Mcp\PendingChanges;
use Energietracker\Services\WorkshopLimits;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (W5, E61) — Was API-Referenz und Anleitung zum Vorschlag für die Werkstatt zusagen (Lektion 31, 113): Gültigkeit,
 * Art, Quelle der Grenzen, Fehlercodes und Felder aus dem Code; die Namen der Karte, der Knöpfe, des Wegs, des Schalters und
 * des Beispielhaushalts aus den Katalogen. Gerechnet und geprüft wird in McpWorkshopProposalTest, die Karte in
 * tests/werkstatt-ki.test.mjs.
 */
#[CoversNothing]
final class McpWorkshopProposalDocsTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 4);
    }

    private static function catalog(string $lang, string $key): string
    {
        $node = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true);
        foreach (explode('.', $key) as $k) $node = is_array($node) ? ($node[$k] ?? null) : null;
        self::assertIsString($node, "$lang: $key");
        return $node;
    }

    /** Name des Beispielhaushalts „Schaufenster“ (…persona.showcase, der Text neben den anderen Haushalten). */
    private static function showcaseName(string $lang): string
    {
        $found = null;
        $walk = function (array $n, array $path) use (&$walk, &$found): void {
            foreach ($n as $k => $v) {
                if (is_array($v)) $walk($v, [...$path, $k]);
                elseif ($k === 'showcase' && end($path) === 'persona' && isset($n['houseClassic'])) $found = $v;
            }
        };
        $walk(json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true), []);
        self::assertIsString($found, "$lang: persona.showcase");
        return $found;
    }

    private static function claim(string $rel, string $id): string
    {
        $md = (string)file_get_contents(self::root() . "/$rel");
        self::assertSame(1, preg_match('/<!-- doc-claim: ' . preg_quote($id, '/') . ' \(McpWorkshopProposalDocsTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), "$rel: $id");
        return (string)preg_replace('/\s+/', ' ', str_replace('**', '', $m[1]));
    }

    public function testTheApiReferenceStatesTheRulesOfTheCode(): void
    {
        $hours = intdiv(PendingChanges::TTL_APP_SECONDS, 3600);
        self::assertSame(24, $hours);
        $tool = (string)file_get_contents(self::root() . '/src/Services/Mcp/Tools/WorkshopProposalTool.php');
        preg_match_all("/'(errors\\.mcp\\.workshop\\.[a-zA-Z]+)'/", $tool, $codes);
        self::assertContains('errors.mcp.workshop.subsidy', $codes[1]);
        foreach (['de' => ['docs/referenz/api.md', "$hours Stunden"], 'en' => ['docs/en/referenz/api.md', "$hours hours"]] as $lang => [$rel, $valid]) {
            $text = self::claim($rel, 'mcp-workshop-proposal');
            self::assertStringContainsString($valid, $text, "$rel: Gültigkeit");
            self::assertStringContainsString('kind: "' . PendingChanges::KIND_WORKSHOP . '"', $text, "$rel: Art");
            self::assertStringContainsString(WorkshopLimits::FILE, $text, "$rel: eine Quelle der Grenzen");
            self::assertStringContainsString('`status: "awaiting_confirmation"`', $text, "$rel: nie über apply_proposal");
            foreach (['errors.mcp.workshop.subsidy', 'errors.mcp.workshop.step', 'errors.mcp.workshop.combination', 'errors.mcp.workshop.nothing'] as $code) {
                self::assertContains($code, $codes[1], "$code wirft der Code");
                self::assertStringContainsString("`$code`", $text, "$rel: $code");
                self::catalog($lang, $code);
            }
            foreach (['today_month', 'month', 'purchase', 'rate_month', 'paid_after_months'] as $f) {
                self::assertStringContainsString("'$f'", $tool, "Feld $f gibt es");
                self::assertStringContainsString("`$f`", $text, "$rel: Feld $f");
            }
        }
    }

    public function testTheGuideNamesTheCardAsBuilt(): void
    {
        $hours = intdiv(PendingChanges::TTL_APP_SECONDS, 3600);
        foreach ([
            'de' => ['docs/anleitungen/ki-assistent.md', '„', '“', "$hours Stunden"],
            'en' => ['docs/en/anleitungen/ki-assistent.md', '“', '”', "$hours hours"],
        ] as $lang => [$rel, $open, $close, $valid]) {
            $text = self::claim($rel, 'ki-workshop-proposal');
            foreach (['werkstatt.ki.title', 'werkstatt.ki.view', 'werkstatt.ki.adopt', 'werkstatt.ki.drop', 'werkstatt.ki.example.badge'] as $k) {
                self::assertStringContainsString(self::catalog($lang, $k), $text, "$rel: $k");
            }
            // der Weg zur Karte wie WorkshopProposalTool::path, der Schalter und der Beispielhaushalt in Anführungszeichen
            $path = implode(' → ', [self::catalog($lang, 'nav.forecast'), self::catalog($lang, 'werkstatt.title'), self::catalog($lang, 'werkstatt.ki.title')]);
            self::assertStringContainsString($path, $text, "$rel: Weg");
            self::assertStringContainsString($open . self::catalog($lang, 'settings.mcp.applyInApp') . $close, $text, "$rel: Schalter");
            self::assertStringContainsString($open . self::showcaseName($lang) . $close, $text, "$rel: Schaufenster");
            self::assertStringContainsString($valid, $text, "$rel: Gültigkeit");
            self::assertStringContainsString('`workshop_proposal`', $text, "$rel: Prompt");
        }
    }
}
