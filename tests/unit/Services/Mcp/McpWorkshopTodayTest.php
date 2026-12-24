<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\Mcp\Tools\WorkshopStagesTool;
use Energietracker\Services\ScenarioStages;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (skw, L-SK4) — `get_workshop_stages` nennt die Heizlast des Hauses, wie es ist: mit den Hebeln von Stufe 2 dieselbe
 * Zahl wie ohne, und dieselbe wie die Werkstatt ohne Eingabe und der Vorschlag für die Leistung der neuen Wärmepumpe.
 */
#[CoversClass(WorkshopStagesTool::class)]
final class McpWorkshopTodayTest extends McpReadTestCase
{
    private const DAY = '2026-06-10';

    public function testTheHeatLoadDoesNotMoveWithTheLevers(): void
    {
        $this->persona('eigenheim-klassisch');
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $none = $this->buildService(ScenarioStages::class)->compute([], self::DAY);
        $plain = $this->callTool('get_workshop_stages', [], $this->context('mcp', self::DAY));
        $levers = $this->callTool('get_workshop_stages', ['saving' => ['room_delta' => -1, 'hot_water_pct' => 10, 'contract' => true]], $this->context('mcp', self::DAY));
        self::assertSame($none['heating']['load_kw'], $plain['heating']['load_kw']['value']);
        self::assertSame($plain['heating']['load_kw'], $levers['heating']['load_kw'], 'Heizlast ohne Hebel');
        self::assertLessThan($plain['stages']['saved']['cost_year']['value'], $levers['stages']['saved']['cost_year']['value'], 'die Hebel wirken in Stufe 2');
        $hp = array_values(array_filter($none['values'], fn($v) => $v['key'] === 'hp_kw'))[0];
        self::assertSame($hp['value'], $levers['heating']['load_kw']['value'], 'Vorschlag der Leistung = Heizlast');
    }
}
