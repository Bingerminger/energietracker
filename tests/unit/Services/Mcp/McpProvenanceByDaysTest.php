<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

/**
 * v3.14.0 — Herkunft einer Summe nach Tagen (KI): Der erste und der letzte Monat eines Fensters zählen mit dem Anteil ihrer
 * Tage im Fenster, nicht als ganzer Monat. Die Summe der Art läuft wie jede Summe über Provenance::normalize, und die Summe
 * über Abrechnungsjahre rechnet mit dem ungerundeten gemessenen Anteil der Zeilen (gerundet wird erst in der Ausgabe).
 *
 * Bis dahin wog ein geschätzter Rest nach dem Ende eines Fensters wie der ganze Monat, die Summe der Art führte winzige
 * Anteile ohne Untergrenze, und ein gerundeter Anteil (0,998 → 1,0) konnte die Summe stärker machen als ihre Zeilen.
 */
final class McpProvenanceByDaysTest extends McpHouseholdTestCase
{
    /** Private Hilfe der Werkzeuge (ReadSupport bzw. ConsumptionTools) direkt. */
    private static function call(string $method, mixed ...$args): mixed
    {
        return (new \ReflectionMethod(\Energietracker\Services\Mcp\Tools\ConsumptionTools::class, $method))->invoke(null, ...$args);
    }

    /**
     * Die Regel an erfundenen Zeilen (Menge 31 bzw. 10 je Zeile): ganz im Fenster unverändert; die letzte angebrochene
     * Zeile einer Reihe liegt ab dem Monatsersten (10 Tage, Fenster bis zum 5.: 4 Tage, 4/10); die erste angebrochene bis
     * zum Monatsende (10 Tage, 22. bis 31., Fenster ab dem 25.: 7/10); eine Zeile ohne Tag im Fenster fällt weg.
     */
    public function testRowsCountWithTheShareOfTheirDaysInTheWindow(): void
    {
        $full = ['ym' => '2026-03', 'kwh' => 31.0, 'days' => 31, 'meter_id' => 'm1'];
        $last = ['ym' => '2026-05', 'kwh' => 10.0, 'days' => 10, 'meter_id' => 'm1'];
        $first = ['ym' => '2026-01', 'kwh' => 10.0, 'days' => 10, 'meter_id' => 'm1'];
        $all = [$first, $full, $last];
        self::assertSame([$full], self::call('rowsInWindow', [$full], $all, '2026-03-01', '2026-04-01', 'kwh'));
        $cut = self::call('rowsInWindow', [$last], $all, '2026-05-01', '2026-05-05', 'kwh');
        self::assertSame([4.0, 4], [$cut[0]['kwh'], $cut[0]['days']], 'Fenster bis 04.05. (ausschließlich 05.05.)');
        $head = self::call('rowsInWindow', [$first], $all, '2026-01-25', '2026-02-01', 'kwh');
        self::assertSame([7.0, 7], [$head[0]['kwh'], $head[0]['days']]);
        self::assertSame([], self::call('rowsInWindow', [$last], $all, '2026-05-20', '2026-06-01', 'kwh'), 'die Tage der Zeile liegen davor');
    }

    /**
     * Am Rand-Haushalt (tests/fixtures/edge-household): Das laufende Abrechnungsjahr Wasser (Einzug 10.05.2026) zählt bis
     * zur Ablesung am 03.10. (`as_of` 02.10.), der Oktober heißt wegen der geschätzten Ablesung danach geschätzt. Nach Tagen
     * zählt er nur mit seinen zwei Tagen im Fenster: gemessen 0,985 (bis v3.13 mit dem ganzen Monat 0,817). Die Herkunft
     * der Zeile bleibt die schwächste ihrer Monate.
     */
    public function testTheEdgeHouseholdCountsTheEstimatedOctoberByDays(): void
    {
        $this->edge();
        $out = $this->tool('get_consumption', ['utility' => 'wasser', 'granularity' => 'billing_period'], self::EDGE_TODAY);
        $row = $out['rows'][0];
        self::assertSame(['2026-05-10', '2026-10-02', 'estimated', 0.985], [$row['from'], $row['as_of'], $row['basis'], $row['measured_share']], json_encode($row));
    }

    /**
     * Die Summe über Zeilen rechnet mit dem ungerundeten Anteil: Eine verteilte Zeile mit 0,9996 gemessen (gerundet 1,0)
     * bleibt in der Summe sichtbar, mit dem kleinsten gezeigten Anteil (normalize), nicht als 0.
     */
    public function testTheSumOverRowsUsesTheUnroundedShare(): void
    {
        $rows = [['value' => 1000.0, 'basis' => 'distributed', 'measured_share' => 1.0, '_measured_share' => 0.9996],
                 ['value' => 1000.0, 'basis' => 'measured', 'measured_share' => 1.0]];
        $parts = self::call('partsOfRows', $rows, 'value', 'basis');
        self::assertArrayHasKey('distributed', $parts, 'die schwächere Herkunft bleibt');
        self::assertGreaterThanOrEqual(0.005, $parts['distributed']);
        self::assertEqualsWithDelta(1.0, array_sum($parts), 1e-9);
    }

    /** Stand (kWh) nach `$perDay` kWh je Tag seit `$from`. */
    private static function stand(string $from, string $d, float $perDay): float
    {
        return $perDay * (int)(new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($d))->days;
    }

    /**
     * Erfunden: Strom, Stichtag 03.10., heute 15.01.2026, 5 kWh je Tag. Ablesungen am 3. jedes Monats vom 03.10.2024 bis
     * 03.10.2025, ein geschätzter Stand am 31.12.2025 und eine Ablesung am 10.01.2026. Der Oktober 2025 kommt zu 2 Tagen
     * aus einem gemessenen Abstand (03.09. bis 03.10.) und zu 29 Tagen aus dem Abstand zur geschätzten Ablesung: Die Zeile
     * heißt als Ganzes geschätzt. Das Abrechnungsjahr 03.10.2024 bis 02.10.2025 enthält davon nur den 1. und 2. Oktober.
     *
     * Handrechnung (Gewicht = Menge, je Tag gleich): bisher Oktober 2024 mit 29 Tagen (ab der ersten Ablesung), November
     * bis September 334 Tage, Oktober 2025 ganz mit 31 Tagen: geschätzt 31 / 394 = 0,0787, gemessen 363 / 394 = 0,921.
     * Nach Tagen zählt der Oktober 2025 mit seinen 2 Tagen im Fenster: geschätzt 2 / 365 = 0,0055, gemessen 363 / 365 = 0,995.
     * Die Herkunft der Zeile bleibt geschätzt: Die schwächste Herkunft fällt nie weg (Provenance::normalize), und welche
     * Tage der Zeile geschätzt sind, sagt die Monatszeile nicht.
     */
    public function testAnEstimatedRestAfterTheEndOfABillingYearCountsWithItsDays(): void
    {
        $this->settings->set(['billing_cycle_anchor_strom' => '10-03']);
        $this->meters('strom', ['m1' => 'Wohnung']);
        $rows = [];
        for ($d = new \DateTimeImmutable('2024-10-03'); $d->format('Y-m-d') <= '2025-10-03'; $d = $d->modify('+1 month')) {
            $rows[] = [$d->format('Y-m-d'), self::stand('2024-10-03', $d->format('Y-m-d'), 5.0)];
        }
        $rows[] = ['2025-12-31', self::stand('2024-10-03', '2025-12-31', 5.0), true];
        $rows[] = ['2026-01-10', self::stand('2024-10-03', '2026-01-10', 5.0)];
        $this->counters('strom', ['m1' => $rows]);
        $this->contracts->create('strom', ['meter_id' => 'm1', 'provider' => 'Stadtwerk Nord', 'start' => '2024-10-03',
            'working_prices' => [['from' => '2024-10-03', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2024-10-03', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2024-10-03', 'amount_eur' => 50.0]]]);
        $out = $this->tool('get_consumption', ['utility' => 'strom', 'meter' => 'm1', 'granularity' => 'billing_period'], '2026-01-15');
        $year = null;
        foreach ($out['rows'] as $r) if ($r['from'] === '2024-10-03') $year = $r;
        self::assertNotNull($year, json_encode(array_column($out['rows'], 'period')));
        $oct = self::row($this->tool('get_consumption', ['utility' => 'strom', 'meter' => 'm1'], '2026-01-15')['rows'], '2025-10');
        self::assertSame('estimated', $oct['basis'], 'Voraussetzung: der Oktober heißt geschätzt');
        self::assertSame(['2025-10-02', 1825.0], [$year['as_of'], $year['value']], '365 Tage × 5 kWh');
        self::assertSame('estimated', $year['basis'], 'die schwächste Herkunft bleibt');
        self::assertSame(0.995, $year['measured_share'], 'nach Tagen 363 / 365 (bisher 0,921)');
    }

    /**
     * Erfunden: Strom, Stichtag 01.01., heute 15.10.2026. Zähler A (4 kWh je Tag) mit Vertrag 01.01.2025 bis 02.01.2026 ohne
     * Folgevertrag, Ablesung am Monatsersten bis 01.01.2026, dann am 23.03.2026; Zähler B (6 kWh je Tag) mit Vertrag ab
     * 01.01.2025, Ablesung am Monatsersten bis 01.10.2026. Im Abrechnungsjahr 2026 der Art zählt A zwei Tage (8 kWh,
     * verteilt zwischen 01.01. und 23.03.), B 273 Tage (1.638 kWh, gemessen).
     *
     * Handrechnung: verteilt 8 / 1.646 = 0,0049, unter der Untergrenze von 0,005; normalize behält die schwächste Herkunft
     * mit dem kleinsten gezeigten Anteil (0,006), gemessen 0,994. Bisher zählte A mit dem ganzen Januar (124 kWh):
     * verteilt 124 / 1.762 = 0,070, gemessen 0,930. Die Summe über die Jahre ist nie stärker als die Zeile: verteilt mit
     * Anteil (gerundet 0,01), auch wo der gerundete Anteil der Zeile fast 1 ist.
     */
    public function testTheUtilitySumOfTwoMetersWithDifferentEndsIsNormalizedByDays(): void
    {
        $this->meters('strom', ['m_a' => 'Wohnung alt', 'm_b' => 'Wohnung neu']);
        $a = []; $b = [];
        for ($d = new \DateTimeImmutable('2025-01-01'); $d->format('Y-m-d') <= '2026-10-01'; $d = $d->modify('first day of next month')) {
            if ($d->format('Y-m-d') <= '2026-01-01') $a[] = [$d->format('Y-m-d'), self::stand('2025-01-01', $d->format('Y-m-d'), 4.0)];
            $b[] = [$d->format('Y-m-d'), self::stand('2025-01-01', $d->format('Y-m-d'), 6.0)];
        }
        $a[] = ['2026-03-23', self::stand('2025-01-01', '2026-03-23', 4.0)];
        $this->counters('strom', ['m_a' => $a, 'm_b' => $b]);
        $this->contracts->create('strom', ['meter_id' => 'm_a', 'provider' => 'Stadtwerk Nord', 'start' => '2025-01-01', 'end' => '2026-01-02',
            'auto_renews' => false, 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 40.0]]]);
        $this->contracts->create('strom', ['meter_id' => 'm_b', 'provider' => 'Stadtwerk Nord', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 60.0]]]);
        $out = $this->tool('get_consumption', ['utility' => 'strom', 'granularity' => 'billing_period'], '2026-10-15');
        $year = null;
        foreach ($out['rows'] as $r) if (str_starts_with($r['from'], '2026')) $year = $r;
        self::assertNotNull($year);
        self::assertSame('distributed', $year['basis'], 'A endet mitten in einem langen Abstand');
        self::assertSame(0.994, $year['measured_share'], 'nach Tagen und über normalize (bisher 0,930)');
        $q = $out['total']['quantity'];
        self::assertSame('distributed', $q['basis'], 'die Summe nie stärker als ihre schwächste Zeile');
        self::assertSame(0.01, $q['parts']['distributed'] ?? null, 'der kleinste gezeigte Anteil, nicht 0');
        self::assertArrayNotHasKey('_measured_share', $year, 'der ungerundete Anteil bleibt intern');
    }
}
