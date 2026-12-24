<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillService;
use Energietracker\Services\DemoService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1045) — Der Beispielhaushalt „Eigenheim klassisch“ zeigt die Mengenaufteilung: Sein Gasvertrag erhöht den
 * Preis zum 15.10.2023, mitten in einem Ableseabstand (abgelesen am Monatsersten, Generator tools/build-personas.mjs).
 * „Rechnung prüfen“ teilt den Oktober dort nach Gradtagzahlen und berechnet den Stand am 15.10.
 */
#[CoversClass(DemoService::class)]
final class PersonaPriceChangeSplitTest extends ServiceTestCase
{
    public function testTheClassicHouseSplitsItsOctoberAtThePriceChange(): void
    {
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $demo = new DemoService($this->store, new BackupService($this->store, $this->i18n), $this->i18n);
        $demo->attachBills($bills);
        $demo->import(true, '2026-06-15', 'eigenheim-klassisch');
        $meter = $this->meters->list('gas')[0];
        $rows = $this->consumption->billBreakdown('gas', $meter, '2023-10-01', '2023-11-01')['rows'];
        self::assertSame(['2023-10-01', '2023-10-15'], array_column($rows, 'from'));
        self::assertSame('price', $rows[1]['reason']);
        self::assertSame('degree_days', $rows[1]['split']);
        self::assertSame('interpolated', $rows[1]['counter_from_kind']);
        // der zweite Teil des Oktobers ist kälter: mehr als 17 von 31 Tagen der Menge
        $all = (float)$rows[0]['kwh'] + (float)$rows[1]['kwh'];
        self::assertGreaterThan(17 / 31, (float)$rows[1]['kwh'] / $all);
    }
}
