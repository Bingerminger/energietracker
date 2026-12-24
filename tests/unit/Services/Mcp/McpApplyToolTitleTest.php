<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (GitHub #121) — Das Werkzeug `apply_proposal` heißt wie der Knopf, mit dem die Person einen Vorschlag in der
 * App übernimmt (`settings.mcp.apply`, Lektion 113: ein Name, eine Fassung). Auf Englisch hieß der Knopf „Take over“,
 * das Werkzeug „Apply a proposal“. Geprüft je Sprache: Titel und Beschreibung enthalten das Wort des Knopfs.
 */
#[CoversNothing]
final class McpApplyToolTitleTest extends TestCase
{
    public function testTheToolIsNamedLikeTheButtonInEveryLanguage(): void
    {
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $l) {
            $cat = json_decode((string)file_get_contents(dirname(__DIR__, 4) . "/public/locales/$l.json"), true, 512, JSON_THROW_ON_ERROR);
            $button = (string)($cat['settings']['mcp']['apply'] ?? '');
            $tool = (array)($cat['mcp']['tools']['apply_proposal'] ?? []);
            self::assertNotSame('', $button, "$l: Knopf fehlt");
            foreach (['title', 'description'] as $f) {
                self::assertNotFalse(mb_stripos((string)($tool[$f] ?? ''), $button), "$l: apply_proposal.$f nennt „{$button}“: " . ($tool[$f] ?? ''));
            }
        }
    }
}
