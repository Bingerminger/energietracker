<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ContractService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B-06, P3-F11 a) — Eine Abschlagsänderung als neue Zeile erbt die Termine des Plans. Bis 3.14 rechnete eine
 * neue Zeile ohne Termine monatlich, obwohl der Plan vierteljährlich zu festen Tagen lief. Jetzt übernimmt sie beim
 * Anlegen die Termine der Zeile davor (im Jahrestakt ab ihrem Beginn) und deren Rhythmus; vorhandene Zeilen bleiben.
 * Erfundener Plan: 50 € am 15.02., 15.05., 15.08. und 15.11.2026; neuer Abschlag 60 € ab 01.09.2026.
 */
#[CoversClass(ContractService::class)]
final class AdvanceDatesInheritTest extends ServiceTestCase
{
    private function plan(): array
    {
        return ['from' => '2026-01-01', 'amount_eur' => 50.0, 'due_dates' => ['2026-02-15', '2026-05-15', '2026-08-15', '2026-11-15']];
    }

    private function create(array $rows): string
    {
        return (string)$this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]], 'advance_payments' => $rows])['id'];
    }

    public function testANewRowTakesTheDatesOfThePlanBeforeIt(): void
    {
        $id = $this->create([$this->plan()]);
        $this->contracts->update('gas', $id, ['advance_payments' => [$this->plan(), ['from' => '2026-09-01', 'amount_eur' => 60.0]]]);
        $rows = $this->contracts->get('gas', $id)['advance_payments'];
        self::assertSame(['2026-02-15', '2026-05-15', '2026-08-15', '2026-11-15'], $rows[0]['due_dates'], 'die Zeile davor bleibt');
        self::assertSame(['2026-11-15', '2027-02-15', '2027-05-15', '2027-08-15'], $rows[1]['due_dates']);
        self::assertSame(3, $rows[1]['every_months']);
        // die Raten der neuen Zeile an den Terminen des Plans, nicht monatlich
        $inst = ContractService::installments($this->contracts->effectiveAdvanceSchedule($this->contracts->get('gas', $id)), '2026-09-01', '2027-03-01');
        self::assertSame(['2026-11-15', '2027-02-15'], array_column($inst, 'date'));
    }

    public function testAnExistingRowWithoutDatesStaysAsItIs(): void
    {
        $id = $this->create([$this->plan(), ['from' => '2026-09-01', 'amount_eur' => 60.0, 'every_months' => 3, 'due_dates' => ['2026-09-15']]]);
        // ohne Termine gespeichert (älterer Stand): ein weiteres Speichern ändert sie nicht
        $all = $this->store->read('gas/contracts.json', []);
        unset($all[0]['advance_payments'][1]['due_dates'], $all[0]['advance_payments'][1]['every_months']);
        $this->store->write('gas/contracts.json', $all);
        $this->contracts->update('gas', $id, ['advance_payments' => $this->contracts->get('gas', $id)['advance_payments']]);
        self::assertArrayNotHasKey('due_dates', $this->contracts->get('gas', $id)['advance_payments'][1]);
    }

    /** Wer „monatlich“ ausdrücklich wählt (der Dialog schickt `every_months: 1`), bekommt keine Termine des Plans */
    public function testAnExplicitMonthlyRhythmIsNotOverridden(): void
    {
        $id = $this->create([$this->plan()]);
        $this->contracts->update('gas', $id, ['advance_payments' => [$this->plan(), ['from' => '2026-09-01', 'amount_eur' => 60.0, 'every_months' => 1]]]);
        $row = $this->contracts->get('gas', $id)['advance_payments'][1];
        self::assertArrayNotHasKey('due_dates', $row);
        self::assertArrayNotHasKey('every_months', $row, 'monatlich wird wie bisher nicht gespeichert');
        // derselbe Rhythmus ausdrücklich: die Termine kommen mit
        $this->contracts->update('gas', $id, ['advance_payments' => [$this->plan(), ['from' => '2026-10-01', 'amount_eur' => 60.0, 'every_months' => 3]]]);
        self::assertSame(['2026-11-15', '2027-02-15', '2027-05-15', '2027-08-15'], $this->contracts->get('gas', $id)['advance_payments'][1]['due_dates'] ?? null);
    }

    public function testAnotherRhythmOrOwnDatesAreKept(): void
    {
        $id = $this->create([$this->plan(), ['from' => '2026-09-01', 'amount_eur' => 60.0, 'every_months' => 2]]);
        $rows = $this->contracts->get('gas', $id)['advance_payments'];
        self::assertArrayNotHasKey('due_dates', $rows[1], 'anderer Rhythmus: nichts geerbt');
        self::assertSame(2, $rows[1]['every_months']);
        $id2 = $this->create([$this->plan(), ['from' => '2026-09-01', 'amount_eur' => 60.0, 'due_dates' => ['2026-10-01']]]);
        self::assertSame(['2026-10-01'], $this->contracts->get('gas', $id2)['advance_payments'][1]['due_dates']);
    }
}
