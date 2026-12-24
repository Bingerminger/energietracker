<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\BillService;
use Energietracker\Services\Mcp\Tools\WriteTools;

/**
 * v3.15.0 (E15) — Die KI-Schnittstelle liest die Teilmengen der Rechnung (lesend, Entscheidung E11): `list_bills` wie
 * eingetragen, `check_bill` je Teil geprüft, mit denselben Zahlen wie „Rechnung prüfen“ (BillService::compare).
 * Vorschlagen geht wie bisher nur über den Posteingang; kein Werkzeug schreibt Teilmengen.
 *
 * Erfundener Haushalt wie BillQuantityPartsTest: Gas 10 kWh/m³, 01.07.2025 = 5.000 m³, 01.07.2026 = 6.200 m³, Vertrag
 * 10,00 ct und ab 01.01.2026 12,00 ct, 15 €/Monat. Rechnung mit 4.800 kWh × 10,00 ct = 480,00 € und
 * 7.200 kWh × 12,50 ct = 900,00 € (der zweite Preis weicht vom Vertrag ab).
 */
final class McpQuantityPartsTest extends McpReadTestCase
{
    private function call(string $tool, array $args = []): array
    {
        return $this->callTool($tool, $args, $this->context('mcp', self::TODAY));
    }

    /** @return array<string,mixed> die Rechnung */
    private function bill(): array
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'active_utilities' => ['gas', 'strom', 'wasser', 'fernwaerme']]);
        $this->setMeterDevices('gas', [['id' => 'd_g', 'serial' => 'GZ-0001', 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('gas', 'm_gas_default', [
            ['date' => '2025-07-01', 'counter' => 5000.0, 'device_id' => 'd_g'],
            ['date' => '2026-07-01', 'counter' => 6200.0, 'device_id' => 'd_g'],
        ]);
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gaswerk Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 10.0], ['from' => '2026-01-01', 'ct_per_kwh' => 12.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 15.0]]]);
        return $this->svc(BillService::class)->create('gas', ['meter_id' => 'm_gas_default', 'period_from' => '2025-07-01', 'period_to' => '2026-06-30',
            'invoice' => ['energy_kwh' => 12000, 'amount_eur' => 1560.0], 'quantity_parts' => [
                ['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => 4800, 'ct_per_kwh' => 10.0, 'amount_eur' => 480.0, 'basis' => 'gross'],
                ['from' => '2026-01-01', 'to' => '2026-06-30', 'kwh' => 7200, 'ct_per_kwh' => 12.5, 'amount_eur' => 900.0, 'basis' => 'gross'],
            ]]);
    }

    public function testListBillsNamesThePartsAsEntered(): void
    {
        $this->bill();
        $b = $this->call('list_bills', ['utility' => 'gas'])['bills'][0];
        self::assertCount(2, $b['quantity_parts']);
        $p = $b['quantity_parts'][1];
        self::assertSame(['2026-01-01', '2026-06-30', 'gross'], [$p['from'], $p['to'], $p['basis']]);
        self::assertEquals(7200, $p['quantity']['value']);
        self::assertSame(['kWh', 'entered'], [$p['quantity']['unit'], $p['quantity']['basis']]);
        self::assertEquals(12.5, $p['price']['value']);
        self::assertEquals(900.0, $p['amount']['value']);
    }

    public function testCheckBillChecksEachPartWithTheNumbersOfTheApp(): void
    {
        $id = (string)$this->bill()['id'];
        $tool = $this->call('check_bill', ['utility' => 'gas', 'bill_id' => $id]);
        $app = $this->svc(BillService::class)->compare('gas', $id);
        $q = $tool['quantity_parts'];
        self::assertSame([true, true], [$q['covers'], $q['used']]);
        self::assertEquals(12000, $q['sum']['value']);
        self::assertEquals($app['quantity_parts']['ours_kwh'], $q['measured']['value']);
        foreach ($q['parts'] as $i => $p) {
            $a = $app['quantity_parts']['parts'][$i];
            self::assertEquals($a['contract_ct'], $p['contract_price']['value'], 'gleiche Zahl wie die Oberfläche');
            self::assertEquals($a['ours_amount_eur'], $p['recalculated']['value']);
            self::assertEquals($a['estimate_kwh'], $p['estimate']['value']);
            self::assertSame('distributed', $p['estimate']['basis'], 'zwischen den Ablesungen verteilt: eine Schätzung');
            self::assertSame($a['price_ok'], $p['price_ok']);
        }
        // von Hand: 12,00 ct im Vertrag, 12,50 ct auf der Rechnung; nachgerechnet 7.200 × 12,00 ct = 864,00 €
        self::assertSame([false, true], [$q['parts'][1]['price_ok'], $q['parts'][1]['amount_ok']]);
        self::assertEquals(864.0, $q['parts'][1]['recalculated']['value']);
        self::assertEquals(1344.0, $tool['ours']['energy_cost']['value'], '480,00 € + 864,00 €');
        self::assertContains('part_price_differs', array_column($tool['reasons'], 'code'));
        self::assertSame('check', $tool['verdict']);
    }

    public function testABillWithoutPartsHasNoPartsInTheTools(): void
    {
        $this->bill();
        $plain = $this->svc(BillService::class)->create('gas', ['meter_id' => 'm_gas_default', 'period_from' => '2024-07-01', 'period_to' => '2025-06-30',
            'invoice' => ['energy_kwh' => 100]]);
        $list = array_values(array_filter($this->call('list_bills', ['utility' => 'gas'])['bills'], fn($b) => $b['id'] === $plain['id']));
        self::assertArrayNotHasKey('quantity_parts', $list[0]);
        self::assertArrayNotHasKey('quantity_parts', $this->call('check_bill', ['utility' => 'gas', 'bill_id' => (string)$plain['id']]));
    }

    public function testNoToolWritesParts(): void
    {
        // lesend (E11): Die Übernahme aus dem Posteingang kennt die Art „Rechnung“, keine eigene für Teilmengen
        self::assertNotContains('quantity_parts', WriteTools::KINDS);
        self::assertContains('bill', WriteTools::KINDS);
    }
}
