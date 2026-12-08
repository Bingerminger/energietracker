<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\Mcp\ToolRegistry;

/**
 * v3.14.0 (Onboarding O3, Baustein 8) — Die KI kann „Neu anfangen“, „Beispielhaushalt verlassen“ und „Zähler samt
 * Daten löschen“ nicht auslösen: Es gibt kein Werkzeug dafür. Sie verweist auf den Weg in der App, und zwar in dem, was
 * sie zuerst liest (Server-Anweisungen; beim Beispielhaushalt zusätzlich die Notiz in `get_overview`). Der Weg steht in
 * jeder Sprache mit dem Namen der Seite, wie ihn die Oberfläche zeigt (`settings.page.data.title`).
 */
final class McpStartOverTest extends McpTestCase
{
    private const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    /** @return array<string,mixed> */
    private static function catalog(string $lang): array
    {
        return (array)json_decode((string)file_get_contents(dirname(__DIR__, 4) . "/public/locales/$lang.json"), true);
    }

    public function testNoToolStartsOverLeavesTheSampleOrDeletesAMeter(): void
    {
        $names = array_map(fn($t) => $t->name, (new ToolRegistry($this->mcpServices()))->all());
        self::assertNotEmpty($names);
        foreach ($names as $n) {
            self::assertDoesNotMatchRegularExpression('/reset|start_over|leave|delete|remove|demo/i', $n, "Werkzeug $n");
        }
    }

    public function testTheInstructionsAndTheSampleNoteNameThePathInTheApp(): void
    {
        foreach (self::LANGS as $l) {
            $c = self::catalog($l);
            $page = (string)$c['settings']['page']['data']['title'];
            $settings = (string)$c['nav']['settings'];
            self::assertStringContainsString("$settings → $page", (string)$c['mcp']['instructions'], "$l: Server-Anweisungen nennen den Weg");
            self::assertStringContainsString("$settings → $page", (string)$c['mcp']['demoHousehold'], "$l: Notiz zum Beispielhaushalt nennt den Weg");
        }
    }
}
