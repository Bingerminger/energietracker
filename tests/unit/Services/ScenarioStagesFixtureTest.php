<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Tests\Support\StagesInvariants;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (K1) — Die Fixtures der Werkstatt in drei Stufen (`tests/fixtures/scenario-stages/`): Gegen sie bauen die
 * Oberfläche und der Bericht, also müssen sie in sich aufgehen wie eine echte Antwort.
 */
#[CoversNothing]
final class ScenarioStagesFixtureTest extends TestCase
{
    private const DIR = __DIR__ . '/../../fixtures/scenario-stages';

    /** @return iterable<string,array{string}> */
    public static function files(): iterable
    {
        foreach (glob(self::DIR . '/*.json') ?: [] as $f) yield basename($f, '.json') => [$f];
    }

    #[DataProvider('files')]
    public function testTheFixtureAddsUp(string $file): void
    {
        $f = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($f['response']['valid']);
        StagesInvariants::check($f['response'], basename($file));
    }
}
