<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B-10) — Nachstellrezept aus dem Wirklichkeitsabgleich 3.14: Vertrag A läuft nach seinem Ende weiter
 * (`auto_renews`, Ende im Vorjahr), Vertrag B desselben Zählers beginnt mitten in As Verlängerung; einmal ohne, einmal mit
 * gebuchter Rechnung über As Ende hinaus. Der Saldo von A beginnt nie nach seinem letzten Tag: `balance_from` ≤
 * `effective_end`, sonst ist der Saldo ausgeglichen. Erfundener Haushalt: Strom, 10 kWh am Tag.
 */
#[CoversClass(ConsumptionService::class)]
final class BalanceFromAfterEndTest extends ServiceTestCase
{
    private string $a = '';

    protected function setUp(): void
    {
        parent::setUp();
        $rows = [];
        for ($t = strtotime('2024-01-01 12:00'), $i = 0; date('Y-m-d', $t) <= '2025-10-01'; $t = strtotime(date('Y-m-01', $t) . ' +1 month 12:00'), $i++) {
            $rows[] = ['date' => date('Y-m-01', $t), 'counter' => 1000.0 + 10.0 * (int)round(($t - strtotime('2024-01-01 12:00')) / 86400)];
        }
        $this->setReadings('strom', 'm_strom_default', $rows);
        $this->a = (string)$this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Anbieter A', 'start' => '2024-01-01',
            'end' => '2024-12-31', 'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0]],
            'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 90.0]]])['id'];
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Anbieter B', 'start' => '2025-06-01',
            'working_prices' => [['from' => '2025-06-01', 'ct_per_kwh' => 28.0]], 'advance_payments' => [['from' => '2025-06-01', 'amount_eur' => 85.0]]]);
    }

    /** @return array<string,mixed> */
    private function statusOfA(string $today): array
    {
        $s = $this->consumption->contractStatus('strom', $this->meters->get('strom', 'm_strom_default'), $today);
        foreach ($s['contracts'] as $c) if ($c['contract_id'] === $this->a) return $c;
        self::fail('Vertrag A fehlt');
    }

    private static function assertBalanceStartsBeforeTheEnd(array $c, string $ctx): void
    {
        $from = $c['balance_from'] ?? null;
        $end = $c['effective_end'] ?? null;
        if ($from === null || $end === null) return;
        self::assertLessThanOrEqual($end, $from, "$ctx: Saldo von A beginnt nach seinem letzten Tag");
        // der Abrechnungstag eines abgelösten Vertrags ist sein letzter Tag (eingetragen oder weitergelaufen), nicht der Tag davor
        if (!empty($c['is_past'])) self::assertSame($end, $c['settle_on'] ?? null, "$ctx: Abrechnungstag = letzter Tag");
    }

    public function testWithoutABillTheBalanceOfTheRenewedContractStartsInItsTime(): void
    {
        foreach (['2025-03-01', '2025-07-15', '2025-10-01'] as $today) self::assertBalanceStartsBeforeTheEnd($this->statusOfA($today), $today);
    }

    public function testWithABillBeyondItsEndTheBalanceDoesNotStartAfterIt(): void
    {
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $bills->create('strom', ['meter_id' => 'm_strom_default', 'period_from' => '2024-01-01', 'period_to' => '2025-05-31',
            'invoice' => ['energy_kwh' => 5170.0, 'amount_eur' => 1551.0]]);
        foreach (['2025-07-15', '2025-10-01'] as $today) self::assertBalanceStartsBeforeTheEnd($this->statusOfA($today), "$today mit Rechnung");
    }
}
