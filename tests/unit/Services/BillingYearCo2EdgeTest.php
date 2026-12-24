<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (Paket a12b, Befund) — CO₂ im Abrechnungsjahr an Randmonaten. Die Monatszeile trägt das CO₂ ihrer gemessenen
 * Tage; das Abrechnungsjahr teilte es bis dahin noch einmal nach den Tagen des Kalendermonats (`co2_kg × Tage/Monatstage`).
 * Jetzt zählt die Zeile ganz, wenn alle ihre Tage in der Spanne liegen, sonst nach dem Anteil der Menge in der Spanne
 * (CO₂ folgt der Menge, wie die Zeile selbst: Menge × Faktor).
 *
 * Erfundener Strom, 344 g/kWh (2025, Länderkern), 30 ct/kWh, 10 €/Monat, Abschlag 90 €/Monat.
 *
 * A — Ränder der Ablesungen: 10 kWh je Tag, erste Ablesung am 17.03.2025, dann Monatserste, letzte am 10.12.2025;
 *     Stichtag 01-01. Abrechnungsjahr 17.03. bis 09.12.: 268 Tage, 2.680 kWh.
 *       März (15 Tage):    150 kWh × 0,344 = 51,6 kg   (bis dahin 51,6 × 15/31 = 25,0)
 *       Dezember (9 Tage):  90 kWh × 0,344 = 31,0 kg   (bis dahin 31,0 × 9/31 = 9,0)
 *       Periode: 2.680 kWh × 0,344 = 921,9 kg (Summe der gerundeten Zeilen 921,8; bis dahin 873,2)
 *     Kosten und Abschläge der Randmonate stimmten schon (Tage in der Periode): März Grundpreis 10 × 15/31 = 4,84 €,
 *     Arbeitspreis 45,00 €, Abschlag 90 × 15/31 = 43,55 €; Dezember 2,90 €, 27,00 €, 26,13 €.
 *
 * B — Stichtag mitten im Monat mit Ablesung am Stichtag (15.02.), ungleiche Hälften: Januar und März 10 kWh je Tag,
 *     1.–14.02. 20 kWh je Tag (280), 15.–28.02. 5 kWh je Tag (70); Stichtag 02-15.
 *       Februar-Zeile 350 kWh, 120,4 kg
 *       1.–14.02. (Periode bis 14.02.):  280 kWh × 0,344 = 96,3 kg   (nach Tagen wären es 60,2)
 *       15.–28.02. (Periode ab 15.02.):   70 kWh × 0,344 = 24,1 kg   (nach Tagen 60,2)
 *       Perioden: (310 + 280) × 0,344 = 203,0 kg und (70 + 310) × 0,344 = 130,7 kg
 */
#[CoversClass(BillingPeriodService::class)]
final class BillingYearCo2EdgeTest extends ServiceTestCase
{
    private function service(): BillingPeriodService
    {
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        return new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
    }

    /** @param array<string,float> $counters Datum → Stand */
    private function strom(array $counters): string
    {
        $id = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $rows = [];
        foreach ($counters as $d => $c) $rows[] = ['date' => $d, 'counter' => $c, 'device_id' => 'd1'];
        $this->setReadings('strom', $id, $rows);
        $this->contracts->create('strom', ['meter_id' => $id, 'provider' => 'A', 'tariff_name' => 'T', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 90.0]]]);
        return $id;
    }

    /** @return array<string,mixed> */
    private static function month(array $p, string $ym): array
    {
        foreach ($p['months'] as $m) if ($m['ym'] === $ym) return $m;
        self::fail("Monat $ym fehlt in der Periode ab {$p['from']}");
    }

    public function testEdgeMonthsOfTheReadingsCountTheirRowOnce(): void
    {
        $c = ['2025-03-17' => 0.0];
        $n = 0.0;
        foreach (['2025-04-01' => 15, '2025-05-01' => 30, '2025-06-01' => 31, '2025-07-01' => 30, '2025-08-01' => 31, '2025-09-01' => 31,
                  '2025-10-01' => 30, '2025-11-01' => 31, '2025-12-01' => 30, '2025-12-10' => 9] as $d => $days) {
            $n += 10 * $days;
            $c[$d] = $n;
        }
        $id = $this->strom($c);
        $r = $this->service()->forTarget('strom', $this->meters->get('strom', $id), true, '2025-12-20');
        self::assertCount(1, $r['periods']);
        $p = $r['periods'][0];
        self::assertSame(['2025-03-17', 268], [$p['from'], $p['days']]);
        self::assertEqualsWithDelta(2680.0, $p['kwh'], 0.05);
        self::assertEqualsWithDelta(2680 * 0.344, $p['co2_kg'], 0.2, 'Periode: Menge × Faktor (bis dahin 873,2)');
        $mar = self::month($p, '2025-03');
        $dec = self::month($p, '2025-12');
        self::assertEqualsWithDelta(51.6, $mar['co2_kg'], 0.05, 'März: 150 kWh × 0,344, die Zeile ganz (bis dahin 25,0)');
        self::assertEqualsWithDelta(31.0, $dec['co2_kg'], 0.05, 'Dezember: 90 kWh × 0,344 (bis dahin 9,0)');
        self::assertEqualsWithDelta($p['co2_kg'], array_sum(array_column($p['months'], 'co2_kg')), 0.15, 'Monate zusammen = Periode');
        // Kosten und Abschläge der Randmonate: die Tage in der Periode (stimmten schon, unverändert)
        self::assertSame([4.84, 45.0, 43.55], [$mar['base_price_eur'], $mar['kwh_cost'], $mar['advance_eur']]);
        self::assertSame([2.9, 27.0, 26.13], [$dec['base_price_eur'], $dec['kwh_cost'], $dec['advance_eur']]);
    }

    public function testASplitMonthFollowsTheQuantityOfItsParts(): void
    {
        $this->settings->set(['billing_cycle_anchor_strom' => '02-15']);
        $id = $this->strom(['2025-01-01' => 0.0, '2025-02-01' => 310.0, '2025-02-15' => 590.0, '2025-03-01' => 660.0, '2025-04-01' => 970.0]);
        $r = $this->service()->forTarget('strom', $this->meters->get('strom', $id), true, '2025-04-20');
        [$p1, $p2] = $r['periods'];
        self::assertSame(['2025-01-01', '2025-02-15'], [$p1['from'], $p2['from']]);
        $a = self::month($p1, '2025-02');
        $b = self::month($p2, '2025-02');
        self::assertSame([280.0, 70.0], [$a['kwh'], $b['kwh']]);
        self::assertEqualsWithDelta(96.3, $a['co2_kg'], 0.05, '280 kWh × 0,344 (nach Tagen 60,2)');
        self::assertEqualsWithDelta(24.1, $b['co2_kg'], 0.05, '70 kWh × 0,344');
        self::assertEqualsWithDelta(120.4, $a['co2_kg'] + $b['co2_kg'], 0.05, 'beide Teile = die Februar-Zeile');
        // die Perioden selbst: (310 + 280) × 0,344 = 203,0 und (70 + 310) × 0,344 = 130,7
        self::assertEqualsWithDelta(590.0, $p1['kwh'], 0.05);
        self::assertEqualsWithDelta(590 * 0.344, $p1['co2_kg'], 0.1, 'Periode bis 14.02.: Januar ganz, vom Februar die Menge bis zum 14.');
        self::assertEqualsWithDelta(380 * 0.344, $p2['co2_kg'], 0.1, 'Periode ab 15.02.: vom Februar die Menge ab dem 15., März ganz');
    }
}
