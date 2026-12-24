<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (b4c, GitHub #88, E86) — Rechnung prüfen an einer HT/NT-Gruppe mit Gruppenvertrag und Preisen je Monat je Zählwerk: Jedes
 * Zählwerk nennt die Monate ohne **seinen** Monatspreis, die Gruppe führt die ihrer Zählwerke zusammen.
 *
 * Erfunden: HT/NT-Gruppe, Ablesung je Zählwerk am Monatsersten 01.01.2024 bis 01.10.2026 (HT 5 kWh, NT 3 kWh je Tag),
 * Gruppenvertrag ab 01.01.2024, Preise je Monat: HT ohne März 2026, NT vollständig. Heute 15.10.2026.
 */
#[CoversClass(ConsumptionService::class)]
final class MonthlyPriceGroupBillTest extends McpHouseholdTestCase
{
    private const STAND = '2026-10-15';

    private function group(): void
    {
        $dev = fn(string $id) => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $meter = fn(string $id, string $name, string $obis) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2020-01-01',
            'active' => true, 'notes' => '', 'obis' => $obis, 'meter_group_id' => 'g_dt', 'devices' => $dev($id)];
        $this->store->write('strom/meters.json', [$meter('m_ht', 'HT', '1.8.1'), $meter('m_nt', 'NT', '1.8.2')]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2020-01-01']]);
        $by = [];
        foreach (['m_ht' => 5.0, 'm_nt' => 3.0] as $id => $perDay) {
            for ($d = new \DateTimeImmutable('2024-01-01'); $d->format('Y-m-d') <= '2026-10-01'; $d = $d->modify('first day of next month')) {
                $by[$id][] = [$d->format('Y-m-d'), $perDay * (int)(new \DateTimeImmutable('2024-01-01'))->diff($d)->days];
            }
        }
        $this->counters('strom', $by);
        $prices = fn(float $ct, array $skip) => array_values(array_filter(array_map(
            fn(int $i) => ['from' => (new \DateTimeImmutable('2024-01-01'))->modify("+$i months")->format('Y-m-d'), 'ct_per_kwh' => $ct + $i / 10],
            range(0, 32)), fn($e) => !in_array(substr($e['from'], 0, 7), $skip, true)));
        $this->contracts->create('strom', ['meter_id' => null, 'meter_group_id' => 'g_dt', 'provider' => 'Musterwerk', 'start' => '2024-01-01',
            'price_model' => 'monthly', 'working_prices' => [],
            'working_prices_by_meter' => ['m_ht' => $prices(27.0, ['2026-03']), 'm_nt' => $prices(19.0, [])],
            'base_prices' => [['from' => '2024-01-01', 'eur_per_month' => 9.0]], 'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 95.0]]]);
    }

    /** @return array<string,mixed> totals der Rechnungsprüfung */
    private function totals(string $id): array
    {
        $target = $this->meters->target('strom', $id);
        self::assertNotNull($target, $id);
        return $this->consumption->atDate(self::STAND, fn() => $this->consumption->billBreakdown('strom', (array)$target, '2026-01-01', '2026-07-01'))['totals'];
    }

    public function testEachRegisterNamesItsOwnMonthsAndTheGroupMergesThem(): void
    {
        $this->group();
        self::assertSame(['carried' => [['ym' => '2026-03', 'from' => '2026-02']]], $this->totals('m_ht')['price_months'] ?? null, 'HT: März ohne Preis');
        self::assertArrayNotHasKey('price_months', $this->totals('m_nt'), 'NT: alle Monate mit Preis');
        self::assertSame(['carried' => [['ym' => '2026-03', 'from' => '2026-02']]], $this->totals('g_dt')['price_months'] ?? null, 'die Gruppe: die ihrer Zählwerke');
    }
}
