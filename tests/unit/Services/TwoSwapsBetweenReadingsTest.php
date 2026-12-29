<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#152) — Zwei Zählertausche zwischen zwei Ablesungen: Der Verbrauch des Geräts dazwischen steht in seinem End- und
 * Anfangsstand und zählt mit.
 *
 * Erfundener Stromzähler, einmal im Jahr abgelesen: 01.01.2025 5.100 · 15.03. Tausch (alt 5.460, neu ab 10) · 20.08. Tausch
 * (alt 730, neu ab 2) · 01.01.2026 962. Handrechnung (kWh): 5.460 − 5.100 = 360, 730 − 10 = 720, 962 − 2 = 960, zusammen
 * 2.040; zu 30 ct 612,00 €. Bis v3.15.0 fehlte das mittlere Gerät: 1.320 kWh.
 */
#[CoversClass(ConsumptionService::class)]
final class TwoSwapsBetweenReadingsTest extends ServiceTestCase
{
    private const FROM = '2025-01-01';
    private const TO = '2026-01-01';

    /** @return array<string,mixed> */
    private static function device(string $id, string $on, mixed $initial, ?string $removed, mixed $final, ?int $digits = null): array
    {
        return ['id' => $id, 'serial' => null, 'installed_on' => $on, 'initial_counter' => $initial, 'removed_on' => $removed,
                'final_counter' => $final, 'reason' => null] + ($digits !== null ? ['digits' => $digits] : []);
    }

    /** @return list<array<string,mixed>> */
    private static function chain(): array
    {
        return [self::device('d_a', '2020-01-01', 0.0, '2025-03-15', 5460.0), self::device('d_b', '2025-03-15', 10.0, '2025-08-20', 730.0),
                self::device('d_c', '2025-08-20', 2.0, null, null)];
    }

    /**
     * @param list<array<string,mixed>> $devices
     * @param list<array{0:string,1:float}> $extra weitere Ablesungen
     * @return array{months:float, bill:float, year:float, cost:float}
     */
    private function sums(array $devices, array $extra = []): array
    {
        $id = $this->setMeterDevices('strom', $devices);
        $this->store->write('strom/readings.json', []);
        foreach ([[self::FROM, 5100.0], ...$extra, [self::TO, 962.0]] as [$d, $c]) $this->readings->create('strom', ['meter_id' => $id, 'date' => $d, 'counter' => $c]);
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => $id, 'provider' => 'Stadtwerk Musterstadt', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0]]]);
        $meter = (array)$this->meters->get('strom', $id);
        $bill = $this->consumption->billBreakdown('strom', $meter, self::FROM, self::TO)['totals'];
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $periods = (new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills))
            ->forTarget('strom', $meter, false, '2026-06-30')['periods'];
        $year = array_values(array_filter($periods, fn($p) => $p['from'] === self::FROM))[0]['kwh'] ?? 0.0;
        return ['months' => round(array_sum(array_column($this->consumption->forMeter('strom', $meter), 'kwh'))), 'bill' => (float)$bill['kwh'],
                'year' => round((float)$year, 1), 'cost' => (float)$bill['energy_cost']];
    }

    private const HAND = ['months' => 2040.0, 'bill' => 2040.0, 'year' => 2040.0, 'cost' => 612.0];

    public function testTheDeviceInBetweenCounts(): void
    {
        self::assertEqualsWithDelta(self::HAND, $this->sums(self::chain()), 0.01);
    }

    /** Dieselbe Menge wie mit einem Stand am mittleren Gerät (01.06.: 400). */
    public function testAReadingOnTheDeviceInBetweenGivesTheSameSum(): void
    {
        self::assertEqualsWithDelta(self::HAND, $this->sums(self::chain(), [['2025-06-01', 400.0]]), 0.01);
    }

    /** Die Reihenfolge der Geräte in der Datei entscheidet nichts, nur Ein- und Ausbau. */
    public function testTheOrderOfTheDevicesDoesNotMatter(): void
    {
        [$a, $b, $c] = self::chain();
        self::assertEqualsWithDelta(self::HAND, $this->sums([$c, $a, $b]), 0.01);
    }

    /** Drei Tausche, einer davon am selben Tag rückgängig gemacht (Ersatzgerät ohne Verbrauch), dazu ein Gerät vor und eines nach der Zeit. */
    public function testOnlyDevicesBetweenTheTwoReadingsCount(): void
    {
        [$a, $b, $c] = self::chain();
        $a['installed_on'] = '2022-01-01';
        $c['removed_on'] = '2026-04-01';
        $c['final_counter'] = 1300.0;
        self::assertEqualsWithDelta(self::HAND, $this->sums([self::device('d_0', '2015-01-01', 0.0, '2022-01-01', 48000.0), $a,
            self::device('d_x', '2025-03-15', 7.0, '2025-03-15', 7.0), $b, $c, self::device('d_9', '2026-04-01', 0.0, null, null)]), 0.01);
    }

    /** Das mittlere Gerät läuft über: 99.500 bis 220 bei fünf Stellen sind 720. */
    public function testTheDeviceInBetweenMayRollOver(): void
    {
        [$a, , $c] = self::chain();
        self::assertEqualsWithDelta(self::HAND, $this->sums([$a, self::device('d_b', '2025-03-15', 99500.0, '2025-08-20', 220.0, 5), $c]), 0.01);
    }

    /**
     * Ohne Endstand (nur aus alten Daten möglich) oder mit einem Endstand unter dem Anfangsstand ist die Menge unbekannt:
     * Der Abstand zählt nicht, wie beim einfachen Tausch ohne Endstand, statt eine zu kleine Menge als gemessen zu zeigen.
     */
    public function testWithoutAUsableFinalReadingInBetweenTheIntervalIsUnknown(): void
    {
        [$a, , $c] = self::chain();
        foreach (['ohne Endstand' => null, 'Endstand unter dem Anfangsstand' => 5.0] as $label => $final) {
            $got = $this->sums([$a, self::device('d_b', '2025-03-15', 10.0, '2025-08-20', $final), $c]);
            self::assertSame([0.0, 0.0], [$got['months'], $got['bill']], $label);
        }
    }
}
