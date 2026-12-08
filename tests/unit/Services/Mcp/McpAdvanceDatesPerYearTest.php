<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

/**
 * v3.14.0 — KI `get_contracts`: Genannte Termine ohne Rhythmus (ungleiche Abstände) nennen die Raten je Jahr
 * (`prices.advance_dates_per_year`, additiv, wie `current_advance_dates_per_year` am Vertragsstatus). Bis dahin las die KI
 * nur `advance_every_months` und rechnete bei vier ungleichen Terminen mit „monatlich“.
 *
 * Erfunden: Strom, ein Zähler, heute 01.10.2026, Vertrag ab 10.07.2026 mit 150 € je Termin.
 */
final class McpAdvanceDatesPerYearTest extends McpHouseholdTestCase
{
    private const STAND = '2026-10-01';

    /** @param list<string>|null $dates Termine des Abschlags (null: monatlich ohne Termine) */
    private function prices(?array $dates): array
    {
        $this->meters('strom', ['m1' => 'Wohnung']);
        $this->counters('strom', ['m1' => self::monthly('2026-07', '2026-10', 250.0, 1000.0)]);
        $this->contracts->create('strom', ['meter_id' => 'm1', 'provider' => 'Stadtwerk Nord', 'start' => '2026-07-10',
            'working_prices' => [['from' => '2026-07-10', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2026-07-10', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2026-07-10', 'amount_eur' => 150.0] + ($dates !== null ? ['due_dates' => $dates] : [])]]);
        $out = $this->tool('get_contracts', ['utility' => 'strom'], self::STAND);
        return $out['targets'][0]['contracts'][0]['prices'];
    }

    public function testDatesWithoutARhythmNameTheRatesPerYear(): void
    {
        // vier Termine im Jahr, einer am Wochenende verschoben: kein Rhythmus
        $p = $this->prices(['2026-08-17', '2026-11-16', '2027-02-15', '2027-05-17']);
        self::assertSame(['value' => 4.0, 'unit' => 'dates/year', 'basis' => 'entered'],
            array_intersect_key($p['advance_dates_per_year'] ?? [], array_flip(['value', 'unit', 'basis'])));
        self::assertSame(150.0, $p['advance']['value'], 'der Betrag gilt je Termin');
        self::assertArrayNotHasKey('advance_every_months', $p, 'kein Rhythmus');
    }

    /** Gegenprobe: monatlich ohne Termine bleibt die Antwort ohne das Feld. */
    public function testAMonthlyPlanBringsNoNewField(): void
    {
        $p = $this->prices(null);
        self::assertArrayNotHasKey('advance_dates_per_year', $p);
        self::assertArrayNotHasKey('advance_every_months', $p);
    }
}
