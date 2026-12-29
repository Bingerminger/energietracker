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

    /** @return array<string,mixed> Rechnungsprüfung Januar bis Juni 2026 */
    private function check(string $id): array
    {
        $target = $this->meters->target('strom', $id);
        self::assertNotNull($target, $id);
        return $this->consumption->atDate(self::STAND, fn() => $this->consumption->billBreakdown('strom', (array)$target, '2026-01-01', '2026-07-01'));
    }

    /** @return array<string,mixed> totals der Rechnungsprüfung */
    private function totals(string $id): array
    {
        return $this->check($id)['totals'];
    }

    public function testEachRegisterNamesItsOwnMonthsAndTheGroupMergesThem(): void
    {
        $this->group();
        self::assertSame(['carried' => [['ym' => '2026-03', 'from' => '2026-02']]], $this->totals('m_ht')['price_months'] ?? null, 'HT: März ohne Preis');
        self::assertArrayNotHasKey('price_months', $this->totals('m_nt'), 'NT: alle Monate mit Preis');
        self::assertSame(['carried' => [['ym' => '2026-03', 'from' => '2026-02']]], $this->totals('g_dt')['price_months'] ?? null, 'die Gruppe: die ihrer Zählwerke');
    }

    /**
     * v3.15.1 (#154) — Die Gruppe zeigt die Zeilen beider Zählwerke, auch wenn einem ein Monatspreis fehlt: je sechs Monate, also 12.
     * Von Hand (31, 28, 31, 30, 31, 30 Tage; Preise ab Januar 2026 HT 29,4 ct und NT 21,4 ct, je Monat 0,1 ct mehr, HT im März wie im
     * Februar): HT 155, 140, 155, 150, 155, 150 kWh = 905, NT 93, 84, 93, 90, 93, 90 kWh = 543, zusammen 1.448 kWh. Arbeitspreis HT
     * 45,57 + 41,30 + 45,73 + 44,55 + 46,19 + 44,85 = 268,19 €, NT 19,90 + 18,06 + 20,09 + 19,53 + 20,27 + 19,71 = 117,56 €; Grundpreis 6 × 9 = 54 €.
     * Bis v3.15.0 waren es 7 Zeilen: die von HT fehlten, dafür stand der Monat ohne eigenen Preis als Zeile ohne Menge da. Die Summen stimmten.
     */
    public function testTheGroupShowsTheRowsOfBothRegisters(): void
    {
        $this->group();
        $g = $this->check('g_dt');
        $months = ['2026-01-01', '2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01', '2026-06-01'];
        $hand = [
            ...array_map(null, array_fill(0, 6, 'm_ht'), $months, [155.0, 140.0, 155.0, 150.0, 155.0, 150.0], [29.4, 29.5, 29.5, 29.7, 29.8, 29.9], [45.57, 41.30, 45.73, 44.55, 46.19, 44.85]),
            ...array_map(null, array_fill(0, 6, 'm_nt'), $months, [93.0, 84.0, 93.0, 90.0, 93.0, 90.0], [21.4, 21.5, 21.6, 21.7, 21.8, 21.9], [19.90, 18.06, 20.09, 19.53, 20.27, 19.71]),
        ];
        self::assertCount(12, $g['rows']);
        self::assertEqualsWithDelta($hand, array_map(fn($r) => [$r['meter_id'] ?? null, $r['from'] ?? null, $r['kwh'] ?? null, $r['ct_per_kwh'] ?? null, $r['energy_cost'] ?? null], $g['rows']), 0.0051);
        self::assertSame(['HT', 'NT'], array_values(array_unique(array_column($g['rows'], 'meter_name'))));
        self::assertEqualsWithDelta([1448.0, 385.75, 54.0, 439.75], [$g['totals']['kwh'], $g['totals']['energy_cost'], $g['totals']['fixed_cost'], $g['totals']['total']], 0.0051, 'Summen wie bisher');
    }
}
