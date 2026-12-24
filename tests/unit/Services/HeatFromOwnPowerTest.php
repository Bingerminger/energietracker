<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\UtilityWeather;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B-49) — „Heizwärme kommt aus: Strom“ zur Miete. Mit „Strom“ als Quelle zählte der einzige Hauptstromzähler
 * als Heizstrom (Hinweis zur Wetterprüfung) und die Liste „Erste Schritte“ empfahl das Messkonzept, auch wenn die Wärme
 * gemessen von außen kommt (zentrale Wärmepumpe im Haus). Jetzt gilt die Ableitung nur ohne aktiven Heizwärme-Zähler
 * mit der Rolle „Verbrauch“. Eine Fixture (`tests/fixtures/heat-from-own-power.json`) für Server und Oberfläche
 * (`tests/onboarding.test.mjs`).
 */
#[CoversClass(UtilityWeather::class)]
final class HeatFromOwnPowerTest extends ServiceTestCase
{
    /** @return list<array<string,mixed>> */
    private static function cases(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/heat-from-own-power.json'), true)['cases'];
    }

    public function testEveryCaseOfTheSharedFixture(): void
    {
        $main = ['id' => 'm_strom_main', 'devices' => []];
        foreach (self::cases() as $c) {
            self::assertSame($c['own_power'], UtilityWeather::heatsWithOwnPower($c['settings'], $c['heat_meters']), $c['name']);
            self::assertSame($c['own_power'] ? UtilityWeather::KIND_HEATING : null,
                UtilityWeather::kind($main, $c['settings'], 'strom', [$main], $c['heat_meters']), $c['name'] . ' (Hauptstromzähler)');
        }
    }

    public function testWithoutHeatMetersTheMainMeterStaysHeatingPowerAsBefore(): void
    {
        $main = ['id' => 'm_strom_main'];
        self::assertSame(UtilityWeather::KIND_HEATING, UtilityWeather::kind($main, ['waerme_energietraeger' => 'strom'], 'strom', [$main]));
    }

    public function testTheAppReadsTheHeatMetersOfTheHousehold(): void
    {
        // der Bestand der Service-Tests: je Art ein Hauptzähler (wie der Erststart bis v3.13), Heizwärme nicht gewählt
        $this->settings->set(['waerme_energietraeger' => 'strom', 'active_utilities' => ['gas', 'strom', 'wasser']]);
        $main = (array)$this->meters->get('strom', 'm_strom_default');
        self::assertNotSame([], $this->meters->list('waerme'), 'Vorbedingung: ein ungenutzter Wärmemengenzähler liegt da');
        self::assertSame(UtilityWeather::KIND_HEATING, $this->consumption->weatherKind('strom', $main), 'ungenutzte Heizwärme: wie bisher');
        $this->settings->set(['active_utilities' => ['strom', 'waerme']]);
        self::assertNull($this->consumption->weatherKind('strom', (array)$this->meters->get('strom', 'm_strom_default')),
            'mit gemessener Heizwärme heizt der eigene Strom nicht');
    }
}
