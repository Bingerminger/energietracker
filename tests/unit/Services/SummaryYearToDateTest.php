<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ContractService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use Energietracker\Tests\Support\DegreeDayTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.13.0 — `/api/summary` `year_to_date`: die Summe der ungerundeten Tagesabschnitte, erst am Ende gerundet (wie das
 * Messentgelt nach dem Jahresverbrauch). Bis dahin summierte sie die je Monat auf 0,1 gerundeten Monatszeilen; zwei
 * Stände mit glattem Abstand ergaben einen Wert daneben. Die KI liest dieselbe Zahl (`get_overview`).
 *
 * Erfunden, von Hand (Tageskonvention: eine Ablesung am Tag D zählt bis D − 1):
 *  - Strom 500 am 01.01.2026, 2.300 am 20.06.2026: 1.800 kWh, ganz im Jahr
 *  - Wasser 40 m³ am 01.01.2026, 127,3 m³ am 11.08.2026: 87,3 m³
 *  - am Jahreswechsel: Strom 1.000 am 20.12.2025, 1.530 am 10.02.2026 (52 Tage): 2026 sind es 40 Tage, 530 × 40/52 = 407,692 kWh
 *  - v3.15.1 (#150) — Heizgas mit Vertrag, 5.300 m³ am 01.05.2025, 6.100 m³ am 01.05.2026 (8.000 kWh): 2026 nach Gradtagzahlen
 *    8.000 × 2.154,1 / 4.519,8 = 3.812,74 kWh (Σ Gt,m Januar bis April, Support\DegreeDayTable), nach Tagen wären es 2.630,14
 */
#[CoversClass(SummaryService::class)]
final class SummaryYearToDateTest extends McpHouseholdTestCase
{
    /** @return array<string, array{string, list<array{0:string,1:float}>, string, float}> */
    public static function cases(): array
    {
        return [
            'Strom, glatter Abstand'    => ['strom', [['2026-01-01', 500.0], ['2026-06-20', 2300.0]], '2026-08-01', 1800.0],
            'Wasser, glatter Abstand'   => ['wasser', [['2026-01-01', 40.0], ['2026-08-11', 127.3]], '2026-09-01', 87.3],
            'Strom am Jahreswechsel'    => ['strom', [['2025-12-20', 1000.0], ['2026-02-10', 1530.0]], '2026-03-01', 407.692],
        ];
    }

    #[DataProvider('cases')]
    public function testTheYearIsTheSumOfTheDaysNotOfRoundedMonths(string $u, array $readings, string $day, float $expected): void
    {
        $this->meters($u, ["m_$u" => 'Probe']);
        $this->counters($u, ["m_$u" => $readings]);
        $row = $this->svc(SummaryService::class)->build($u, null, $day)['meters'][0];
        self::assertEqualsWithDelta($expected, $row['year_to_date']['value'], 0.0005, 'Jahr bis heute = Stand minus Stand (Anteil im Jahr)');
        $ki = $this->tool('get_overview', [], $day);
        $m = array_values(array_filter($ki['meters'] ?? [], fn($x) => ($x['utility'] ?? '') === $u))[0] ?? null;
        self::assertNotNull($m);
        self::assertEqualsWithDelta($expected, (float)$m['year_to_date']['value'], 0.0005, 'KI dieselbe Zahl');
    }

    /** @return array<string, array{bool, ?string, float}> letzter Stand geschätzt, Aufteilung am Vertrag, Jahr bis heute */
    public static function heating(): array
    {
        return [
            'nach Gradtagzahlen'                          => [false, null, 8000 * 2154.1 / DegreeDayTable::YEAR_GTM],
            'nach Gradtagzahlen, letzter Stand geschätzt' => [true, null, 8000 * 2154.1 / DegreeDayTable::YEAR_GTM],
            'am Vertrag nach Tagen'                       => [false, 'days', 8000 * 120 / 365],
        ];
    }

    /** v3.15.1 (#150) — die Jahressumme folgt der Aufteilung des Vertrags und ist die Menge des laufenden Abrechnungsjahrs. */
    #[DataProvider('heating')]
    public function testHeatingGasFollowsTheSplitOfTheContract(bool $estimated, ?string $split, float $expected): void
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $this->store->write('temperatures.json', DegreeDayTable::temperatures('2025-05-01', '2026-06-01'));
        $this->meters('gas', ['m_gas' => 'Probe']);
        $this->counters('gas', ['m_gas' => [['2025-05-01', 5300.0], ['2026-05-01', 6100.0, $estimated]]]);
        $this->svc(ContractService::class)->create('gas', ['meter_id' => 'm_gas', 'provider' => 'Gas Musterstadt', 'start' => '2025-05-01',
            'working_prices' => [['from' => '2025-05-01', 'ct_per_kwh' => 11.0]]] + ($split !== null ? ['quantity_split' => $split] : []));
        $day = '2026-05-10';
        $row = $this->svc(SummaryService::class)->build('gas', null, $day)['meters'][0];
        self::assertEqualsWithDelta($expected, $row['year_to_date']['value'], 0.0005);
        $m = array_values(array_filter($this->tool('get_overview', [], $day)['meters'] ?? [], fn($x) => ($x['utility'] ?? '') === 'gas'))[0];
        self::assertEqualsWithDelta($expected, (float)$m['year_to_date']['value'], 0.0005, 'KI dieselbe Zahl');
        $meter = $this->store->read('gas/meters.json', [])[0];
        self::assertEqualsWithDelta($expected, $this->svc(ConsumptionService::class)->amountBetween('gas', $meter, '2026-01-01', '2027-01-01', $day)['kwh'], 0.0005);
        if (!$estimated) {
            $p = array_column($this->svc(BillingPeriodService::class)->forTarget('gas', $meter, false, $day)['periods'], null, 'from');
            self::assertEqualsWithDelta($expected, $p['2026-01-01']['kwh'], 0.051, 'das laufende Abrechnungsjahr');
        }
    }
}
