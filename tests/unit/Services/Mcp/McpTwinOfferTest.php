<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\ContractService;
use Energietracker\Services\Mcp\Tools\ScenarioTool;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#134) — `run_scenario`: Ein Preis in Höhe des heutigen Vertrags kostet genauso viel wie heute, auch bei Fernwärme mit
 * Leistungs- und Messpreis (Beispielhaushalt „Wohnung mit Fernwärme“). Der eigene Grundpreis ersetzt nur den Grundpreis.
 */
#[CoversClass(ScenarioTool::class)]
final class McpTwinOfferTest extends McpReadTestCase
{
    public function testTheSamePriceCostsTheSame(): void
    {
        $this->persona('etw-fernwaerme');
        $svc = $this->svc(ContractService::class);
        $c = $svc->resolveForDate($svc->list('fernwaerme', 'm_fernwaerme_wohnung'), self::DEMO_TODAY)['contract'];
        $base = $svc->valueOnDate($c['base_prices'], 'eur_per_month', self::DEMO_TODAY);
        $ask = fn(float $b) => $this->callTool('run_scenario', ['utility' => 'fernwaerme', 'meter' => 'm_fernwaerme_wohnung', 'tariff' => ['kind' => 'custom',
            'working_price_ct' => $svc->valueOnDate($c['working_prices'], 'ct_per_kwh', self::DEMO_TODAY), 'base_eur_month' => $b]], $this->context(today: self::DEMO_TODAY))['totals']['delta']['cost']['value'];
        self::assertGreaterThan(300.0, 12 * $svc->comparableExtrasPerMonthOn([], $c, self::DEMO_TODAY), 'Leistungs- und Messpreis im Jahr');
        self::assertEqualsWithDelta(0.0, $ask($base), 0.02);
        self::assertEqualsWithDelta(24.0, $ask($base + 2), 0.02, 'zwei Euro Grundpreis mehr im Monat');
    }
}
