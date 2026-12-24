<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\BillService;
use Energietracker\Services\Mcp\Tools\BillTools;
use Energietracker\Services\Mcp\Tools\WriteTools;
use Energietracker\Tests\Support\DegreeDayTable;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1045, E11) — KI-Schnittstelle zur Mengenaufteilung: lesend. „Rechnung prüfen“ nennt je Teil eines
 * Ableseabstands, wie die App geteilt hat (`quantity_split`: nach Gradtagzahlen oder, ohne Temperaturen, nach Tagen), der
 * Grund „Preis ändert sich“ sagt es im Text, `get_contracts` nennt die Wahl am Vertrag. Vorschlagen kann die KI nichts
 * dazu: Keine Art der Vorschläge setzt das Feld.
 */
#[CoversClass(BillTools::class)]
final class McpQuantitySplitTest extends McpReadTestCase
{
    private const DAY = '2023-08-15';

    private function call(string $tool, array $args = []): array
    {
        return $this->callTool($tool, $args, $this->context('mcp', self::DAY));
    }

    private function house(array $contractExtra = []): string
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'country' => 'DE']);
        $this->store->write('temperatures.json', DegreeDayTable::temperatures('2022-07-01', '2023-07-01'));
        $this->store->write('gas/readings.json', [
            ['id' => 'r1', 'meter_id' => 'm_gas_default', 'date' => '2022-07-01', 'counter' => 10000.0],
            ['id' => 'r2', 'meter_id' => 'm_gas_default', 'date' => '2023-07-01', 'counter' => 11500.0],
        ]);
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'start' => '2022-07-01',
            'working_prices' => [['from' => '2022-07-01', 'ct_per_kwh' => 10.0], ['from' => '2023-01-01', 'ct_per_kwh' => 12.0]]] + $contractExtra);
        $bills = $this->svc(BillService::class);
        return (string)$bills->create('gas', ['meter_id' => 'm_gas_default', 'period_from' => '2022-07-01', 'period_to' => '2023-06-30',
            'invoice' => ['energy_kwh' => 15000.0, 'amount_eur' => 1700.0]])['id'];
    }

    public function testCheckBillSaysHowTheIntervalWasSplit(): void
    {
        $id = $this->house();
        $out = $this->call('check_bill', ['utility' => 'gas', 'bill_id' => $id]);
        self::assertSame([['from' => '2022-07-01', 'until' => '2022-12-31', 'method' => 'degree_days'],
            ['from' => '2023-01-01', 'until' => '2023-06-30', 'method' => 'degree_days']], $out['quantity_split'] ?? null);
        $reason = array_column($out['reasons'], 'text', 'code')['price_change_inside'] ?? '';
        self::assertSame($this->i18n->t('billCheck.reason.price_change_inside_split'), $reason);
        self::assertStringContainsString('G 685', $reason);
    }

    public function testByDaysThereIsNoSplitFieldAndTheOldReasonText(): void
    {
        $id = $this->house(['quantity_split' => 'days']);
        $out = $this->call('check_bill', ['utility' => 'gas', 'bill_id' => $id]);
        self::assertArrayNotHasKey('quantity_split', $out);
        self::assertSame($this->i18n->t('billCheck.reason.price_change_inside'), array_column($out['reasons'], 'text', 'code')['price_change_inside'] ?? '');
        $contracts = $this->call('get_contracts', ['utility' => 'gas', 'include_past' => true]);
        self::assertSame(['days'], array_column($contracts['targets'][0]['contracts'] ?? [], 'quantity_split'));
    }

    public function testNoProposalKindSetsTheSplit(): void
    {
        $src = (string)file_get_contents((new \ReflectionClass(WriteTools::class))->getFileName());
        self::assertStringNotContainsString('quantity_split', $src, 'lesend in 3.15 (E11): kein Vorschlag setzt das Feld');
        foreach (WriteTools::KINDS as $k) self::assertStringNotContainsString('split', $k);
    }
}
