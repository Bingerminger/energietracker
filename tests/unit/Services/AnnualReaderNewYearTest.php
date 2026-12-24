<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingSplit;
use Energietracker\Tests\Support\DegreeDayTable;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1045, P3-F12 a) — Zeitreise über den 01.01. für einen Jahresableser mit Preiswechsel zum 01.01.2027. Bis zur
 * nächsten Ablesung schätzt die Saldo-Karte die Tage nach dem eigenen Modell; mit der Ablesung teilt die App den Abstand
 * nach Gradtagzahlen, und der Saldo springt (so entschieden, P3-F12 a). Gemessen am 31.12., 01.01., 15.01., am Tag vor
 * und am Tag der Ablesung, mit festen Stichtagen (keine Abhängigkeit vom heutigen Datum). Erfundener Haushalt: Gas
 * 10 kWh/m³, Ablesungen jeweils am 15.09. (2025, 2026, 2027), 1.500 m³ je Jahr, 10 ct bis 31.12.2026, 12 ct ab 01.01.2027,
 * Abschlag 140 € im Monat; Temperaturen aus der veröffentlichten Tabelle (DegreeDayTable).
 */
#[CoversClass(BillingSplit::class)]
final class AnnualReaderNewYearTest extends ServiceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'billing_cycle_anchor_gas' => '09-15']);
        $this->store->write('temperatures.json', DegreeDayTable::temperatures('2025-09-15', '2027-09-15'));
        $id = $this->setMeterDevices('gas', [['id' => 'd_g', 'serial' => null, 'installed_on' => '2025-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('gas', $id, [
            ['date' => '2025-09-15', 'counter' => 10000.0, 'device_id' => 'd_g'], ['date' => '2026-09-15', 'counter' => 11500.0, 'device_id' => 'd_g'],
            ['date' => '2027-09-15', 'counter' => 13000.0, 'device_id' => 'd_g'],
        ]);
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt', 'start' => '2025-09-15',
            'working_prices' => [['from' => '2025-09-15', 'ct_per_kwh' => 10.0], ['from' => '2027-01-01', 'ct_per_kwh' => 12.0]],
            'advance_payments' => [['from' => '2025-09-15', 'amount_eur' => 140.0]]]);
    }

    private function balance(string $today): ?float
    {
        $s = $this->consumption->contractStatus('gas', $this->meters->get('gas', 'm_gas_default'), $today);
        $c = $s['contracts'][0] ?? [];
        return is_numeric($c['current_balance'] ?? null) ? (float)$c['current_balance'] : null;
    }

    public function testTheBalanceAcrossNewYearAndItsJumpAtTheReading(): void
    {
        $days = [];
        foreach (['2026-12-31', '2027-01-01', '2027-01-15', '2027-09-14', '2027-09-15'] as $d) $days[$d] = $this->balance($d);
        foreach ($days as $d => $v) self::assertNotNull($v, "Saldo am $d");
        // vor der Ablesung: geschätzt, nach dem eigenen Modell; über Neujahr nur die Januarrate (140 €) und ein Tag Kosten
        self::assertEqualsWithDelta(-140.0, $days['2027-01-01'] - $days['2026-12-31'], 10.0, 'über Neujahr kein Sprung aus der Aufteilung');
        // mit der Ablesung: „Rechnung prüfen“ über das Jahr 15.09.2026–14.09.2027 rechnet mit dem Stand und teilt am
        // Preiswechsel nach Gradtagzahlen; am Tag davor schätzte die Karte dasselbe Jahr nach dem eigenen Modell. Der Unterschied
        // ist der Sprung (P3-F12 a: so lassen, messen); er bleibt unter einem Viertel der Arbeitskosten eines Jahres.
        $at = fn(callable $fn) => $this->consumption->atDate('2027-09-16', $fn);   // Stichtag nach der Ablesung, nie das echte Heute
        $year = $at(fn() => $this->consumption->billBreakdown('gas', $this->meters->get('gas', 'm_gas_default'), '2026-09-15', '2027-09-15'))['totals'];
        $after = (float)$year['total'] - 12 * 140.0;
        $jump = $after - $days['2027-09-14'];
        self::assertLessThan(0.25 * 15000 * 0.11, abs($jump), sprintf('Sprung mit der Ablesung: %.2f € (Karte am 14.09. %.2f €, mit dem Stand %.2f €)', $jump, $days['2027-09-14'], $after));
        // nach der Ablesung: Rechnung prüfen über den Abstand teilt nach Gradtagzahlen am Preiswechsel
        $rows = $at(fn() => $this->consumption->billBreakdown('gas', $this->meters->get('gas', 'm_gas_default'), '2026-09-15', '2027-09-15'))['rows'];
        self::assertSame(['2026-09-15', '2027-01-01'], array_column($rows, 'from'));
        self::assertSame('degree_days', $rows[1]['split']);
        // von Hand: 15.09.–31.12. sind 108 Tage; Σ Gt = 16/30 × 192,5 + 253,0 + 465,8 + 490,6, dazu 2 × 108; das ganze Jahr 4.519,8
        self::assertEqualsWithDelta(15000 * (192.5 * 16 / 30 + 253.0 + 465.8 + 490.6 + 2 * 108) / DegreeDayTable::YEAR_GTM, (float)$rows[0]['kwh'], 0.05);
        self::assertGreaterThan(15000 * 108 / 365, (float)$rows[0]['kwh'], 'der Herbst bis Neujahr bekommt mehr als nach Tagen');
    }
}
