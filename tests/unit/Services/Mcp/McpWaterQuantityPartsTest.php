<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Tests\Support\InboxFixture;

/**
 * v3.15.0 (E41) — Teilmengen einer Wasserrechnung über die KI-Schnittstelle (lesend, E11): `list_bills` und `check_bill`
 * nennen die Sparte, die Menge in m³ und den Preis in ct je m³ (dieselben Zahlen wie „Rechnung prüfen“); der Satz, den
 * die Person vor dem Übernehmen eines Vorschlags bestätigt, nennt jede Teilmenge mit ihrer Sparte. Erfundene Rechnung
 * InboxFixture::invoiceWaterParts… (netto, 7 % bzw. 19 %), Vertrag mit denselben Bruttopreisen.
 */
final class McpWaterQuantityPartsTest extends McpInboxTestCase
{
    /** list_bills und check_bill brauchen den Rechnungsdienst (wie McpReadTestCase). */
    protected function buildService(string $class): ?object
    {
        return $class === \Energietracker\Services\BillService::class ? $this->bills : parent::buildService($class);
    }

    private function waterHousehold(): void
    {
        $this->settings->set(['active_utilities' => ['gas', 'strom', 'wasser', 'fernwaerme']]);
        $this->setMeterDevices('wasser', [['id' => 'd_w', 'serial' => InboxFixture::METER, 'installed_on' => '2024-12-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('wasser', 'm_wasser_default', [
            ['date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => 'd_w'],
            ['date' => '2026-01-01', 'counter' => 1100.0, 'device_id' => 'd_w'],
        ]);
        $this->contracts->create('wasser', ['meter_id' => 'm_wasser_default', 'provider' => 'Wasserversorgung Musterstadt GmbH', 'start' => '2025-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 200.0], ['from' => '2025-07-01', 'ct_per_m3' => 220.0]],
                              'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 5.0]]],
            'schmutzwasser' => ['basis' => 'trinkwasser', 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 300.0], ['from' => '2025-07-01', 'ct_per_m3' => 330.0]]],
            'niederschlagswasser' => ['rates' => [['from' => '2025-01-01', 'eur_per_m2_year' => 0.6, 'versiegelte_flaeche_m2' => 100]]]]);
    }

    public function testTheSummaryNamesEachPartWithItsSection(): void
    {
        $this->waterHousehold();
        $id = (string)$this->inbox->upload(InboxFixture::pdf('mcp-wasser'), 'Wasserrechnung.pdf')['id'];
        $doc = $this->callTool('read_document', ['document_id' => $id, 'type' => 'invoice', 'pages' => InboxFixture::invoiceWaterPartsPages(),
            'fields' => InboxFixture::invoiceWaterPartsAnswer()], $this->writer());
        $bill = array_values(array_filter($doc['proposals'], fn($p) => $p['kind'] === 'bill'))[0];
        $prop = $this->callTool('propose_document', ['document_id' => $id, 'proposals' => [$bill['id']]], $this->writer());
        self::assertStringContainsString('Trinkwasser Teilmenge 01.01.2025 bis 30.06.2025: 45 m³ × 186,92 ct/m³ = 84,11', $prop['summary']);
        self::assertStringContainsString('Abwasser Teilmenge 01.07.2025 bis 31.12.2025: 55 m³ × 277,31 ct/m³ = 152,52', $prop['summary']);
        $r = $this->callTool('apply_proposal', ['proposal_id' => $prop['proposal_id'], 'summary' => $prop['summary']], $this->writer());
        self::assertSame([], $r['failed']);
        $saved = $this->bills->list('wasser', 'm_wasser_default');
        self::assertSame(['trinkwasser', 'trinkwasser', 'schmutzwasser', 'schmutzwasser'], array_column($saved[0]['quantity_parts'], 'section'));
    }

    public function testListAndCheckBillNameSectionAndCubicMetresWithTheNumbersOfTheApp(): void
    {
        $this->waterHousehold();
        $part = fn(string $s, string $a, string $b, float $m3, float $ct) => ['section' => $s, 'from' => $a, 'to' => $b, 'm3' => $m3, 'ct_per_m3' => $ct, 'amount_eur' => round($m3 * $ct / 100, 2)];
        $b = $this->bills->create('wasser', ['meter_id' => 'm_wasser_default', 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'invoice' => ['volume_m3' => 100], 'quantity_parts' => [
                $part('trinkwasser', '2025-01-01', '2025-06-30', 45, 200.0), $part('trinkwasser', '2025-07-01', '2025-12-31', 55, 220.0),
            ]]);
        $reader = $this->context('mcp', self::TODAY);
        $p = $this->callTool('list_bills', ['utility' => 'wasser'], $reader)['bills'][0]['quantity_parts'][1];
        self::assertSame('trinkwasser', $p['section']);
        self::assertSame(['m³', 'ct/m³'], [$p['quantity']['unit'], $p['price']['unit']]);
        self::assertEquals([55, 220], [$p['quantity']['value'], $p['price']['value']]);
        $tool = $this->callTool('check_bill', ['utility' => 'wasser', 'bill_id' => (string)$b['id']], $reader);
        $app = $this->bills->compare('wasser', (string)$b['id']);
        $q = $tool['quantity_parts'];
        self::assertSame([false, false, ['schmutzwasser']], [$q['covers'], $q['used'], $q['missing_sections']], 'das Schmutzwasser fehlt');
        self::assertEquals(100, $q['sum']['value']);
        self::assertEquals($app['quantity_parts']['ours_m3'], $q['measured']['value']);
        foreach ($q['parts'] as $i => $x) {
            $a = $app['quantity_parts']['parts'][$i];
            self::assertSame('trinkwasser', $x['invoice']['section']);
            self::assertEquals($a['contract_ct'], $x['contract_price']['value']);
            self::assertSame('ct/m³', $x['contract_price']['unit']);
            self::assertEquals($a['estimate_m3'], $x['estimate']['value']);
            self::assertSame('distributed', $x['estimate']['basis']);
        }
        self::assertContains('parts_section_missing', array_column($tool['reasons'], 'code'));
        self::assertNotSame('', array_column($tool['reasons'], 'text', 'code')['parts_section_missing'], 'der Grund hat einen Text');
    }
}
