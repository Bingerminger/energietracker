<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — „Rechnung prüfen“ zählt die Abschläge ab Beginn des Rechnungszeitraums, wie den Grundpreis, nicht erst ab der
 * ersten Ablesung. Die Jahresrechnung verrechnet die Abschläge ihres eigenen Zeitraums; bis v3.13 fehlten die Monate vor
 * der ersten Ablesung, die Nachzahlung erschien zu hoch. Ein Abschlag nach dem Ende des Zeitraums, aber vor dem
 * Rechnungsdatum (die Rechnung nennt ihn oft schon), zählt nicht mit und ist kein Fehler.
 *
 * Erfundener Haushalt, von Hand: Strom, Vertrag ab 01.01.2025 mit 30 ct/kWh, 10 € Grundpreis im Monat; erste Ablesung am
 * 01.04.2025, dann jeden Monatsersten bis 01.01.2026, je 100 kWh. Jahresrechnung 01.01.–31.12.2025.
 *   monatlich 50 €          12 × 50 € = 600 €   (bis v3.13 nur April bis Dezember: 9 × 50 € = 450 €)
 *   Beginn am 10.02.        50 € × 19/28 + 50 € + 9 × 50 € = 533,93 €
 *   alle drei Monate 150 €  15.01., 15.04., 15.07., 15.10. = 600 €   (bis v3.13: 450 €, ohne den 15.01.)
 */
#[CoversClass(BillService::class)]
final class BillAdvancesFromStartTest extends ServiceTestCase
{
    private string $meterId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->readFrom('2025-04-01');
    }

    /** Zähler mit Ständen ab `$first` an jedem Monatsersten bis `$last`, je 100 kWh. */
    private function readFrom(string $first, string $last = '2026-01-01'): string
    {
        $id = $this->setMeterDevices('strom', [['id' => 'd_b1', 'serial' => null, 'installed_on' => $first,
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        for ($d = new \DateTimeImmutable($first), $i = 0; $d->format('Y-m-d') <= $last; $d = $d->modify('+1 month'), $i++) {
            $rows[] = ['date' => $d->format('Y-m-d'), 'counter' => 100.0 * $i, 'device_id' => 'd_b1'];
        }
        $this->setReadings('strom', $id, $rows);
        return $id;
    }

    private function bills(): BillService
    {
        return new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
    }

    /** @param array<string,mixed> $advance */
    private function contract(array $advance): void
    {
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2025-01-01'] + $advance]]);
    }

    /** @param array<string,mixed> $invoice */
    private function compare(string $from, string $to, array $invoice = [], string $issued = '2026-01-20'): array
    {
        $b = $this->bills()->create('strom', ['meter_id' => $this->meterId, 'period_from' => $from, 'period_to' => $to, 'issued_on' => $issued,
            'invoice' => $invoice + ['energy_kwh' => 900.0, 'amount_eur' => 390.0, 'advances_paid_eur' => 600.0]]);
        return $this->bills()->compare('strom', (string)$b['id']);
    }

    public function testTheAdvancesCountFromTheStartOfTheBillLikeTheBasePrice(): void
    {
        $this->contract(['amount_eur' => 50.0]);
        $c = $this->compare('2025-01-01', '2025-12-31');
        self::assertEqualsWithDelta(600.0, (float)$c['ours']['advances'], 0.005, '12 × 50 € (bis v3.13: 450 €)');
        self::assertEqualsWithDelta(120.0, (float)$c['ours']['fixed_cost'], 0.005, 'der Grundpreis zählt ebenso ab Rechnungsbeginn: 12 × 10 €');
    }

    public function testABillStartingMidMonthBeforeTheFirstReading(): void
    {
        $this->contract(['amount_eur' => 50.0]);
        $c = $this->compare('2025-02-10', '2025-12-31');
        self::assertEqualsWithDelta(50.0 * 19 / 28 + 50.0 + 9 * 50.0, (float)$c['ours']['advances'], 0.005);
    }

    public function testRatesWithARhythmBeforeTheFirstReadingCountOnTheirDay(): void
    {
        $this->contract(['amount_eur' => 150.0, 'every_months' => 3, 'due_dates' => ['2025-01-15', '2025-04-15', '2025-07-15', '2025-10-15']]);
        $c = $this->compare('2025-01-01', '2025-12-31');
        self::assertEqualsWithDelta(600.0, (float)$c['ours']['advances'], 0.005, 'vier Raten, auch die vom 15.01. (bis v3.13: 450 €)');
    }

    public function testMonthsAfterTheLastReadingCountFromThePlanToo(): void
    {
        // letzte Ablesung am 01.10.2025: Oktober bis Dezember ohne Monatszeile, wie der Grundpreis bis zum Ende gezählt
        $this->meterId = $this->readFrom('2025-04-01', '2025-10-01');
        $this->contract(['amount_eur' => 50.0]);
        $c = $this->compare('2025-01-01', '2025-12-31');
        self::assertEqualsWithDelta(600.0, (float)$c['ours']['advances'], 0.005, '12 × 50 € (bis v3.13: April bis September, 300 €)');
        self::assertEqualsWithDelta(120.0, (float)$c['ours']['fixed_cost'], 0.005);
    }

    public function testMonthsWithReadingsCountAsBefore(): void
    {
        $this->contract(['amount_eur' => 50.0]);
        // ganz in den abgelesenen Monaten: April bis Dezember wie bisher aus den Monatszeilen
        self::assertEqualsWithDelta(450.0, (float)$this->compare('2025-04-01', '2025-12-31')['ours']['advances'], 0.005);
        // ohne Vertrag vor der ersten Ablesung: nichts dazu
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2025-04-01',
            'working_prices' => [['from' => '2025-04-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2025-04-01', 'amount_eur' => 50.0]]]);
        self::assertEqualsWithDelta(450.0, (float)$this->compare('2025-01-01', '2025-12-31')['ours']['advances'], 0.005);
    }

    public function testARateAfterThePeriodButBeforeTheBillIsNoError(): void
    {
        // Stände ab 01.01.2025: Die Rechnung deckt sich mit der App, nur die Abschläge der Rechnung nennen den 15.01.2026 mit
        $this->meterId = $this->readFrom('2025-01-01');
        $this->contract(['amount_eur' => 150.0, 'every_months' => 3, 'due_dates' => ['2025-01-15', '2025-04-15', '2025-07-15', '2025-10-15']]);
        // 1.200 kWh × 0,30 € + 12 × 10 € = 480 €
        $invoice = ['energy_kwh' => 1200.0, 'amount_eur' => 480.0];
        $exact = $this->compare('2025-01-01', '2025-12-31', $invoice + ['advances_paid_eur' => 600.0, 'result_eur' => -120.0]);
        $more = $this->compare('2025-01-01', '2025-12-31', $invoice + ['advances_paid_eur' => 750.0, 'result_eur' => -270.0], '2026-01-20');
        self::assertSame('ok', $exact['verdict'], json_encode([$exact['ours'], $exact['delta'], $exact['reasons']]));
        self::assertSame([$exact['verdict'], $exact['reasons'], $exact['delta']], [$more['verdict'], $more['reasons'], $more['delta']],
            'die Rate vom 15.01.2026 vor dem Rechnungsdatum ändert weder Urteil noch Gründe');
        self::assertEqualsWithDelta(600.0, (float)$more['ours']['advances'], 0.005, 'gezählt werden die Abschläge des Zeitraums');
    }
}
