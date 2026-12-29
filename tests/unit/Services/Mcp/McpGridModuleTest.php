<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\Mcp\Tools\ContractTools;
use Energietracker\Services\Mcp\Tools\WriteTools;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B3, E11, E55) — KI-Schnittstelle zu § 14a EnWG am Vertrag: lesend. `get_contracts` nennt das Modul
 * (`grid_module`: `module1` mit Netzentgelt-Rabatt, `module2` mit der Kennung eines eigenen Zählpunkts), wie die Prüfung des Messentgelts
 * es liest (ContractService::gridModuleOf). Vorschlagen kann die KI nichts dazu: Keine Art der Vorschläge setzt das Feld.
 * Erfundener Haushalt: Strom, Tarif „Wärmepumpe“ ab 01.01.2026.
 */
#[CoversClass(ContractTools::class)]
final class McpGridModuleTest extends McpReadTestCase
{
    private function modules(): array
    {
        $out = $this->callTool('get_contracts', ['utility' => 'strom'], $this->context('mcp', '2026-06-01'));
        return array_map(fn($c) => $c['grid_module'] ?? null, $out['targets'][0]['contracts'] ?? []);
    }

    public function testGetContractsNamesTheModule(): void
    {
        $base = ['meter_id' => 'm_strom_default', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Wärmepumpe', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 24.0]]];
        $id = (string)$this->contracts->create('strom', $base)['id'];
        self::assertSame([null], $this->modules());
        $this->contracts->update('strom', $id, ['grid_module2' => true]);
        self::assertSame(['module2'], $this->modules());
        $this->contracts->update('strom', $id, ['grid_module2' => false, 'grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 151.4]]]);
        self::assertSame(['module1'], $this->modules());
    }

    /** v3.15.1 (#149) — das Modul am Tag (Stichtag 01.06.2026): ab 2027 noch nicht, mit 0 € beendet nicht mehr. */
    public function testTheModuleFollowsItsDay(): void
    {
        $base = ['meter_id' => 'm_strom_default', 'provider' => 'Stadtwerke Musterstadt', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 24.0]]];
        $id = (string)$this->contracts->create('strom', $base + ['grid_reduction' => [['from' => '2027-01-01', 'eur_per_year' => 151.4]]])['id'];
        self::assertSame([null], $this->modules());
        $this->contracts->update('strom', $id, ['grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 151.4], ['from' => '2026-05-01', 'eur_per_year' => 0.0]]]);
        self::assertSame([null], $this->modules());
        // der Folgevertrag ab 2027 hat Modul 1 von seinem ersten Tag an
        $this->contracts->update('strom', $id, ['end' => '2026-12-31', 'grid_reduction' => []]);
        $this->contracts->create('strom', ['start' => '2027-01-01', 'grid_reduction' => [['from' => '2027-01-01', 'eur_per_year' => 151.4]],
            'working_prices' => [['from' => '2027-01-01', 'ct_per_kwh' => 24.0]]] + $base);
        self::assertEqualsCanonicalizing([null, 'module1'], $this->modules());
    }

    /** Ein Vertrag, der nach seinem Ende weiterläuft, zählt heute, nicht an seinem eingetragenen Ende. */
    public function testARenewedContractIsAskedToday(): void
    {
        $base = ['meter_id' => 'm_strom_default', 'provider' => 'Stadtwerke Musterstadt', 'start' => '2026-01-01', 'end' => '2026-03-31',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 24.0]]];
        $id = (string)$this->contracts->create('strom', $base + ['grid_reduction' => [['from' => '2026-05-01', 'eur_per_year' => 151.4]]])['id'];
        self::assertSame(['module1'], $this->modules());
        $this->contracts->update('strom', $id, ['grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 151.4], ['from' => '2026-05-01', 'eur_per_year' => 0.0]]]);
        self::assertSame([null], $this->modules());
    }

    public function testNoProposalKindSetsTheModule(): void
    {
        $src = (string)file_get_contents((new \ReflectionClass(WriteTools::class))->getFileName());
        self::assertStringNotContainsString('grid_module', $src, 'lesend in 3.15 (E11): kein Vorschlag setzt das Feld');
    }
}
