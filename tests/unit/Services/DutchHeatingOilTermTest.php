<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 — Niederländisch heißt Heizöl in der Oberfläche wie die Verbrauchsart (`utilityNames.heizoel`,
 * „Huisbrandolie“). Die Grenzen des Eingangs „Home Assistant“ unter „Wege ins Haus“ sagten „Stookolie“.
 */
#[CoversNothing]
final class DutchHeatingOilTermTest extends TestCase
{
    public function testTheHomeAssistantLimitUsesTheUtilityName(): void
    {
        $nl = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/public/locales/nl.json'), true);
        $name = (string)$nl['utilityNames']['heizoel'];
        self::assertSame('Huisbrandolie', $name);
        $limit = (string)$nl['setups']['scene']['homeAssistant']['limit3'];
        self::assertStringStartsWith($name . ' ', $limit);
        self::assertStringNotContainsStringIgnoringCase('stookolie', $limit);
    }
}
