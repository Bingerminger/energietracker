<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ContractService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#134) — feste Kosten eines Angebots neben dem Grundpreis. Zusage: Ein Angebot mit den heutigen Preisen trägt
 * genau dieselben festen Kosten wie der heutige Vertrag, auch mit Modul 1 (§ 14a), Leistungs- und Messpreis.
 */
#[CoversClass(ContractService::class)]
final class ComparableExtrasTest extends ServiceTestCase
{
    private const DAY = '2026-05-10';

    private function power(array $more = []): array
    {
        return $more + ['id' => 'c1', 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]],
            'grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 144.0]]];
    }

    private function heat(array $more = []): array
    {
        return $more + ['id' => 'c2', 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 6.0]], 'capacity_kw' => 9.0,
            'capacity_prices' => [['from' => '2025-01-01', 'eur_per_kw_year' => 40.0]], 'metering_prices' => [['from' => '2025-01-01', 'eur_per_year' => 60.0]]];
    }

    private function total(array $offer, ?array $current): float
    {
        return (float)$this->contracts->valueOnDate($offer['base_prices'], 'eur_per_month', self::DAY)
            + $this->contracts->comparableExtrasPerMonthOn($offer, $current, self::DAY);
    }

    public function testTheCurrentContractItselfKeepsItsFixedCosts(): void
    {
        foreach ([$this->power(), $this->heat()] as $c) {
            self::assertEqualsWithDelta($this->contracts->fixedPerMonthOn($c, self::DAY), $this->total($c, $c), 1e-9);
        }
    }

    public function testAnOfferWithTheSamePricesCostsTheSame(): void
    {
        // Strom: das Angebot weiß nichts von Modul 1, der Netzbetreiber zahlt es trotzdem
        $now = $this->power();
        self::assertEqualsWithDelta(0.0, $this->total(['id' => 'x', 'base_prices' => $now['base_prices']], $now), 1e-9, 'Hand: 12 − 144/12 = 0 €');
        // Fernwärme: 6 + 9 × 40/12 + 60/12 = 41 €
        $heat = $this->heat();
        self::assertEqualsWithDelta(41.0, $this->total(['id' => 'x'] + $heat, $heat), 1e-9);
        self::assertEqualsWithDelta(41.0, $this->total(['id' => 'x', 'base_prices' => $heat['base_prices']], $heat), 1e-9, 'ohne Angabe gelten Leistungs- und Messpreis von heute');
    }

    public function testTheOffersOwnReductionNeverCounts(): void
    {
        $offer = $this->power(['id' => 'x', 'grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 999.0]]]);
        self::assertEqualsWithDelta(0.0, $this->total($offer, $this->power()), 1e-9);
        self::assertEqualsWithDelta(12.0, $this->total($offer, $this->power(['grid_reduction' => []])), 1e-9, 'heute ohne Modul 1');
        self::assertEqualsWithDelta(12.0, $this->total($offer, null), 1e-9, 'ohne heutigen Vertrag');
    }

    public function testAnOfferWithItsOwnCapacityAndMeteringPrice(): void
    {
        $offer = ['id' => 'x', 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 6.0]],
            'capacity_prices' => [['from' => '2025-01-01', 'eur_per_kw_year' => 80.0]], 'metering_prices' => [['from' => '2025-01-01', 'eur_per_year' => 0.0]]];
        self::assertEqualsWithDelta(66.0, $this->total($offer, $this->heat()), 1e-9, 'Hand: 6 + 9 × 80/12 + 0, Leistung von heute');
        self::assertEqualsWithDelta(6 + 5 * 80 / 12, $this->total(['capacity_kw' => 5.0] + $offer, $this->heat()), 1e-9, 'eigene Anschlussleistung');
    }

    public function testBeforeTheFirstEntryOfTheOfferItsFirstPriceCounts(): void
    {
        $offer = ['id' => 'x', 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 6.0]], 'capacity_prices' => [
            ['from' => '2027-06-01', 'eur_per_kw_year' => 90.0], ['from' => '2027-01-01', 'eur_per_kw_year' => 80.0]]];
        self::assertEqualsWithDelta(6 + 60 + 5, $this->total($offer, $this->heat()), 1e-9, 'erster Eintrag nach Datum, nicht nach Reihenfolge');
    }

    public function testChangesOfTheCurrentContractFollowTheirDay(): void
    {
        $now = $this->power(['grid_reduction' => [['from' => '2026-05-11', 'eur_per_year' => 144.0]]]);
        $offer = ['id' => 'x', 'base_prices' => $now['base_prices']];
        self::assertEqualsWithDelta(0.0, $this->contracts->comparableExtrasPerMonthOn($offer, $now, '2026-05-10'), 1e-9);
        self::assertEqualsWithDelta(-12.0, $this->contracts->comparableExtrasPerMonthOn($offer, $now, '2026-05-11'), 1e-9);
    }
}
