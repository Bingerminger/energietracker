<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (E15) — Teilmengen der Rechnung bei Preiswechsel (`quantity_parts`).
 *
 * Weist die Rechnung den Verbrauch in Teilmengen aus (je Zeile „Arbeitspreis“ mit eigenem Zeitraum, Menge, Preis und
 * Betrag), prüft „Rechnung prüfen“ je Teil: den Preis gegen den Vertrag, Menge × Preis gegen den Betrag, und rechnet
 * die Arbeitskosten mit den Mengen der Rechnung. Die eigene Aufteilung aus den Ablesungen steht je Teil daneben als
 * Schätzung („deine Stände sagen …“); die Menge über den ganzen Zeitraum bleibt deine Messung.
 *
 * Erfundener Haushalt, ohne Temperaturen: Gas 10 kWh/m³, Ablesungen 01.07.2025 = 5.000 m³ und 01.07.2026 = 6.200 m³
 * (1.200 m³ = 12.000 kWh), Vertrag 10,00 ct/kWh, ab 01.01.2026 12,00 ct/kWh, Grundpreis 15 €/Monat. Rechnung
 * 01.07.2025–30.06.2026 mit zwei Teilmengen (brutto), von Hand:
 *   01.07.–31.12.2025: 4.800 kWh × 10,00 ct = 480,00 €
 *   01.01.–30.06.2026: 7.200 kWh × 12,00 ct = 864,00 €
 *   Arbeitspreis 1.344,00 €, Grundpreis 12 × 15 = 180,00 €, zusammen 1.524,00 € = Rechnungsbetrag
 */
#[CoversClass(BillService::class)]
final class BillQuantityPartsTest extends ServiceTestCase
{
    private string $meterId = '';
    private BillService $bills;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $this->meterId = $this->setMeterDevices('gas', [['id' => 'd_g', 'serial' => null, 'installed_on' => '2025-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('gas', $this->meterId, [
            ['date' => '2025-07-01', 'counter' => 5000.0, 'device_id' => 'd_g'],
            ['date' => '2026-07-01', 'counter' => 6200.0, 'device_id' => 'd_g'],
        ]);
        $this->contracts->create('gas', ['meter_id' => $this->meterId, 'provider' => 'Gas Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 10.0], ['from' => '2026-01-01', 'ct_per_kwh' => 12.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 15.0]]]);
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
    }

    /** @return list<array<string,mixed>> zwei Teilmengen wie gedruckt (brutto) */
    private static function parts(float $ct2 = 12.0, float $amount2 = 864.0, float $amount1 = 480.0): array
    {
        return [
            ['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => 4800, 'ct_per_kwh' => 10.0, 'amount_eur' => $amount1, 'basis' => 'gross'],
            ['from' => '2026-01-01', 'to' => '2026-06-30', 'kwh' => 7200, 'ct_per_kwh' => $ct2, 'amount_eur' => $amount2, 'basis' => 'gross'],
        ];
    }

    /** @return array<string,mixed> */
    private function bill(array $extra = []): array
    {
        return $this->bills->create('gas', ['meter_id' => $this->meterId, 'period_from' => '2025-07-01', 'period_to' => '2026-06-30',
            'invoice' => ['energy_kwh' => 12000, 'amount_eur' => 1524.0]] + $extra);
    }

    /** @return array<string,mixed> eigene Rechnung über ein Fenster [von, bis] (bis einschließlich) */
    private function own(string $from, string $to): array
    {
        return $this->consumption->billBreakdown('gas', $this->meters->get('gas', $this->meterId), $from,
            date('Y-m-d', (int)strtotime("$to +1 day")));
    }

    // ── Rechnung prüfen ──────────────────────────────────────────────────

    public function testThePartsOfTheBillCarryTheEnergyCost(): void
    {
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts()])['id']);
        self::assertSame(1344.0, $c['ours']['energy_cost'], 'von Hand: 480,00 € + 864,00 €');
        self::assertSame(180.0, $c['ours']['fixed_cost']);
        self::assertSame(1524.0, $c['ours']['total']);
        self::assertSame(0.0, $c['delta']['eur']);
        self::assertSame('ok', $c['verdict']);
        self::assertContains('quantity_parts', $c['reasons']);
        self::assertNotContains('price_change_inside', $c['reasons'], 'die Aufteilung kommt aus der Rechnung, nicht aus der Schätzung');
        // die Menge über den ganzen Zeitraum bleibt deine Messung
        self::assertSame(12000.0, $c['ours']['kwh']);
        self::assertSame(0.0, $c['delta']['kwh']);
        // daneben die eigene Aufteilung als Schätzung (Summe der eigenen Abschnitte, egal nach welchem Verfahren)
        self::assertSame($this->own('2025-07-01', '2026-06-30')['totals']['energy_cost'], $c['ours']['energy_cost_estimate']);
    }

    public function testEachPartIsCheckedOnItsOwn(): void
    {
        $q = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts()])['id'])['quantity_parts'];
        self::assertTrue($q['covers']);
        self::assertTrue($q['used']);
        self::assertSame(12000.0, $q['sum_kwh']);
        self::assertSame(12000.0, $q['invoice_kwh']);
        self::assertSame(12000.0, $q['ours_kwh']);
        self::assertCount(2, $q['parts']);
        [$p1, $p2] = $q['parts'];
        self::assertSame(['2025-07-01', '2025-12-31', 184], [$p1['from'], $p1['to'], $p1['days']]);
        self::assertSame(['2026-01-01', '2026-06-30', 181], [$p2['from'], $p2['to'], $p2['days']]);
        self::assertSame(10.0, $p1['contract_ct']);
        self::assertSame(12.0, $p2['contract_ct']);
        self::assertSame(480.0, $p1['ours_amount_eur'], '4.800 kWh × 10,00 ct');
        self::assertSame(864.0, $p2['ours_amount_eur'], '7.200 kWh × 12,00 ct');
        self::assertSame(10.0, $p1['gross_ct']);
        self::assertSame(480.0, $p1['gross_amount_eur']);
        foreach ([$p1, $p2] as $p) {
            self::assertTrue($p['price_ok'], "{$p['from']}: Preis wie im Vertrag");
            self::assertTrue($p['amount_ok'], "{$p['from']}: Menge × Preis = Betrag");
            self::assertFalse($p['contract_ct_mixed']);
            // „deine Stände sagen …“: die eigene Rechnung über die Tage des Teils (ohne eigene Ablesung dazwischen geschätzt)
            self::assertSame($this->own($p['from'], $p['to'])['totals']['kwh'], $p['estimate_kwh']);
        }
    }

    public function testAnOwnReadingOnThePartBoundaryGivesTheSameSplit(): void
    {
        // eigener Stand am Preiswechsel: 5.000 + 480 m³ = 4.800 kWh davor — jedes Verfahren der Aufteilung trifft das
        $this->setReadings('gas', $this->meterId, [
            ['date' => '2025-07-01', 'counter' => 5000.0, 'device_id' => 'd_g'],
            ['date' => '2026-01-01', 'counter' => 5480.0, 'device_id' => 'd_g'],
            ['date' => '2026-07-01', 'counter' => 6200.0, 'device_id' => 'd_g'],
        ]);
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts()])['id']);
        self::assertSame([4800.0, 7200.0], array_column($c['quantity_parts']['parts'], 'estimate_kwh'));
        self::assertSame(1344.0, $c['ours']['energy_cost']);
        self::assertSame(1344.0, $c['ours']['energy_cost_estimate'], 'mit dem Stand am Wechsel sagen deine Stände dasselbe');
        self::assertSame('ok', $c['verdict']);
    }

    public function testNetPricesAreComparedGross(): void
    {
        // wie gedruckt netto: 8,4034 ct × 1,19 = 10,0000 ct; 4.800 kWh × 8,4034 ct = 403,36 €
        $parts = self::parts();
        $parts[0] = ['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => 4800, 'ct_per_kwh' => 8.4034, 'amount_eur' => 403.36,
                     'basis' => 'net', 'vat_pct' => 19];
        $p = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => $parts])['id'])['quantity_parts']['parts'][0];
        self::assertEqualsWithDelta(10.0, $p['gross_ct'], 0.0001);
        self::assertEqualsWithDelta(479.9984, $p['gross_amount_eur'], 0.0001);
        self::assertTrue($p['price_ok']);
        self::assertTrue($p['amount_ok'], '4.800 × 8,4034 ct = 403,3632 €, gedruckt 403,36 €');
    }

    public function testANetPriceWithoutRateIsNotCompared(): void
    {
        $parts = self::parts();
        $parts[0]['basis'] = 'net';
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => $parts])['id']);
        $p = $c['quantity_parts']['parts'][0];
        self::assertNull($p['gross_ct'], 'ein Steuersatz wird gelesen, nie vermutet');
        self::assertNull($p['price_ok']);
        self::assertTrue($p['amount_ok'], 'die Rechenprobe gilt in der Basis der Zeile');
        self::assertSame(1344.0, $c['ours']['energy_cost'], 'nachgerechnet wird mit dem Vertragspreis');
    }

    public function testAPriceOtherThanTheContractIsAFinding(): void
    {
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts(12.5, 900.0)])['id']);
        $p2 = $c['quantity_parts']['parts'][1];
        self::assertFalse($p2['price_ok']);
        self::assertTrue($p2['amount_ok'], '7.200 × 12,50 ct = 900,00 €');
        self::assertSame(864.0, $p2['ours_amount_eur'], 'nachgerechnet mit dem Preis des Vertrags');
        self::assertContains('part_price_differs', $c['reasons']);
        // v3.15.0 (E42) — die Abweichung im Teil ist ein Grund, das Urteil folgt der Summe: 1.524,00 € wie nachgerechnet
        self::assertSame(0.0, $c['delta']['eur']);
        self::assertSame('ok', $c['verdict'], 'eine Abweichung in einem Teil ist nur ein Grund');
    }

    public function testTheVerdictFollowsTheSumWhenAPartDiffers(): void
    {
        // v3.15.0 (E42) — derselbe abweichende Preis im zweiten Teil (12,50 ct statt 12,00 ct), einmal mit der Summe der
        // Rechnung, die ihn berechnet (1.560,00 € = 480,00 + 900,00 + 180,00: 36,00 € und 2,36 % über der eigenen Rechnung),
        // einmal mit einer Summe innerhalb von 2 € (1.525,50 €)
        $withSum = fn(float $sum) => $this->bills->compare('gas', (string)$this->bills->create('gas', ['meter_id' => $this->meterId,
            'period_from' => '2025-07-01', 'period_to' => '2026-06-30', 'invoice' => ['energy_kwh' => 12000, 'amount_eur' => $sum],
            'quantity_parts' => self::parts(12.5, 900.0)])['id']);
        $off = $withSum(1560.0);
        self::assertSame(36.0, $off['delta']['eur'], 'von Hand: 1.560,00 € − 1.524,00 €');
        self::assertSame('check', $off['verdict'], 'über 2 € und über 1 %');
        self::assertContains('part_price_differs', $off['reasons']);
        $near = $withSum(1525.5);
        self::assertSame(1.5, $near['delta']['eur']);
        self::assertSame('ok', $near['verdict'], 'innerhalb von 2 €: passt, der Grund bleibt');
        self::assertSame(['part_price_differs'], array_values(array_intersect($near['reasons'], ['part_price_differs', 'part_amount_differs'])));
    }

    public function testAnAmountThatIsNotQuantityTimesPriceIsAFinding(): void
    {
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts(12.0, 864.0, 490.0)])['id']);
        $p1 = $c['quantity_parts']['parts'][0];
        self::assertTrue($p1['price_ok']);
        self::assertFalse($p1['amount_ok'], '4.800 × 10,00 ct = 480,00 €, nicht 490,00 €');
        self::assertContains('part_amount_differs', $c['reasons']);
        self::assertSame('ok', $c['verdict'], 'v3.15.0 (E42): die Summe passt, die Rechenprobe im Teil ist ein Grund');
    }

    public function testAPricePrintedWithTwoDecimalsIsNoFinding(): void
    {
        // intern 12,0035 ct, gedruckt 12,00 ct: 7.200 kWh × 12,0035 ct = 864,25 € — die Rundung des gedruckten Preises
        // (höchstens 0,005 ct je kWh, hier 0,36 €) ist kein Rechenfehler; 0,40 € daneben schon
        $ok = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts(12.0, 864.25)])['id']);
        self::assertTrue($ok['quantity_parts']['parts'][1]['amount_ok']);
        $off = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts(12.0, 864.40)])['id']);
        self::assertFalse($off['quantity_parts']['parts'][1]['amount_ok'], '0,02 € + 7.200 × 0,005 ct = 0,38 €');
    }

    public function testPartsThatDoNotCoverThePeriodAreShownButNotUsed(): void
    {
        $without = $this->bills->compare('gas', (string)$this->bill()['id']);
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => [self::parts()[0]]])['id']);
        self::assertFalse($c['quantity_parts']['covers']);
        self::assertFalse($c['quantity_parts']['used']);
        self::assertContains('parts_incomplete', $c['reasons']);
        self::assertNotContains('quantity_parts', $c['reasons']);
        self::assertSame($without['ours'], $c['ours'], 'die Arbeitskosten bleiben die eigene Rechnung');
        self::assertCount(1, $c['quantity_parts']['parts']);
        self::assertTrue($c['quantity_parts']['parts'][0]['price_ok']);
    }

    public function testOverlappingPartsDoNotCover(): void
    {
        $parts = self::parts();
        $parts[1]['from'] = '2025-12-31';
        $q = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => $parts])['id'])['quantity_parts'];
        self::assertFalse($q['covers']);
        self::assertFalse($q['used']);
    }

    public function testABillWithoutPartsIsUnchanged(): void
    {
        $c = $this->bills->compare('gas', (string)$this->bill()['id']);
        self::assertArrayNotHasKey('quantity_parts', $c);
        self::assertArrayNotHasKey('energy_cost_estimate', $c['ours']);
        $own = $this->own('2025-07-01', '2026-06-30');
        self::assertSame($own['totals']['energy_cost'], $c['ours']['energy_cost']);
        self::assertContains('price_change_inside', $c['reasons']);
        self::assertArrayNotHasKey('quantity_parts', $this->bills->get('gas', (string)$c['bill_id']), 'ohne Angabe fehlt das Feld');
    }

    public function testTheSumOfThePartsStandsInForAMissingTotal(): void
    {
        $b = $this->bills->create('gas', ['meter_id' => $this->meterId, 'period_from' => '2025-07-01', 'period_to' => '2026-06-30',
            'invoice' => ['amount_eur' => 1524.0], 'quantity_parts' => self::parts()]);
        $c = $this->bills->compare('gas', (string)$b['id']);
        self::assertSame(0.0, $c['delta']['kwh'], 'ohne Gesamtmenge auf der Rechnung: die Summe der Teilmengen');
        self::assertNull($c['quantity_parts']['invoice_kwh']);
        self::assertSame('ok', $c['verdict']);
    }

    public function testAReportedEndReadingCutsTheQuantityNotTheParts(): void
    {
        // v3.9.0 — dein gemeldeter Stand vom 20.06.2026 ist der Endstand der Rechnung: die Menge zählt bis dahin;
        // die Arbeitskosten rechnen die Teilmengen der Rechnung, wie sie gedruckt sind
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts(), 'end_reading_on' => '2026-06-20'])['id']);
        self::assertSame('2026-06-20', $c['ours']['quantity_until']);
        $own = $this->consumption->billBreakdown('gas', $this->meters->get('gas', $this->meterId), '2025-07-01', '2026-06-20');
        self::assertSame($own['totals']['kwh'], $c['ours']['kwh']);
        self::assertSame($own['totals']['kwh'], $c['quantity_parts']['ours_kwh']);
        self::assertSame(1344.0, $c['ours']['energy_cost']);
        self::assertSame(1524.0, $c['ours']['total']);
    }

    public function testAContractPriceChangeInsideAPartIsNamed(): void
    {
        // eine Teilmenge über den ganzen Zeitraum: Im Vertrag wechselt der Preis darin
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => [
            ['from' => '2025-07-01', 'to' => '2026-06-30', 'kwh' => 12000, 'ct_per_kwh' => 11.0, 'amount_eur' => 1320.0, 'basis' => 'gross'],
        ]])['id']);
        $p = $c['quantity_parts']['parts'][0];
        self::assertTrue($p['contract_ct_mixed']);
        self::assertNull($p['price_ok'], 'mehrere Preise im Vertrag: kein Vergleich mit einem Preis');
        self::assertTrue($c['quantity_parts']['used']);
        // nachgerechnet mit dem Mittel der eigenen Abschnitte (Kosten ÷ Menge)
        $own = $this->own('2025-07-01', '2026-06-30')['totals'];
        self::assertEqualsWithDelta($own['energy_cost'] / $own['kwh'] * 100, $p['contract_ct'], 0.00005);
        self::assertSame(round(12000 * $p['contract_ct'] / 100, 2), $p['ours_amount_eur']);
    }

    public function testTheMessyHouseholdWithAMeterSwapInsideThePeriod(): void
    {
        // gegen den Zirkelschluss: der unordentliche Testhaushalt (Zählertausch am 14.02.2025, unregelmäßige Ablesungen,
        // Lücke im Sommer 2025), dazu ein Preiswechsel zum 01.01.2025 (11,20 ct → 12,40 ct). Rechnung 01.06.2024–31.05.2025
        // mit zwei Teilmengen, so groß, wie die eigenen Stände sie schätzen (ganze kWh), Preise wie im Vertrag.
        $h = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $c = $this->contracts->list('gas')[0];
        $this->contracts->update('gas', (string)$c['id'], ['working_prices' => [['from' => '2022-11-01', 'ct_per_kwh' => 11.2], ['from' => '2025-01-01', 'ct_per_kwh' => 12.4]]]);
        $meter = $this->meters->get('gas', 'm_gas_messy');
        $own = fn(string $a, string $b) => $this->consumption->billBreakdown('gas', $meter, $a, date('Y-m-d', (int)strtotime("$b +1 day")))['totals'];
        $q1 = round($own('2024-06-01', '2024-12-31')['kwh']);
        $q2 = round($own('2025-01-01', '2025-05-31')['kwh']);
        $whole = $own('2024-06-01', '2025-05-31');
        $b = $this->bills->create('gas', ['meter_id' => 'm_gas_messy', 'period_from' => '2024-06-01', 'period_to' => '2025-05-31',
            'invoice' => ['energy_kwh' => $q1 + $q2], 'quantity_parts' => [
                ['from' => '2024-06-01', 'to' => '2024-12-31', 'kwh' => $q1, 'ct_per_kwh' => 11.2, 'amount_eur' => round($q1 * 0.112, 2)],
                ['from' => '2025-01-01', 'to' => '2025-05-31', 'kwh' => $q2, 'ct_per_kwh' => 12.4, 'amount_eur' => round($q2 * 0.124, 2)],
            ]]);
        $r = $this->bills->compare('gas', (string)$b['id']);
        $q = $r['quantity_parts'];
        self::assertTrue($q['used']);
        self::assertSame([11.2, 12.4], array_column($q['parts'], 'contract_ct'), 'der Preis des Vertrags je Teil, über den Zählertausch hinweg');
        self::assertSame([true, true], array_column($q['parts'], 'price_ok'));
        self::assertSame([true, true], array_column($q['parts'], 'amount_ok'));
        self::assertSame(round(round($q1 * 0.112, 2) + round($q2 * 0.124, 2), 2), $r['ours']['energy_cost'], 'Menge der Rechnung × Preis des Vertrags');
        // die Schätzung je Teil ist die eigene Rechnung über seine Tage; zusammen die Messung über den ganzen Zeitraum
        self::assertEqualsWithDelta($whole['kwh'], array_sum(array_column($q['parts'], 'estimate_kwh')), 0.2);
        self::assertSame($whole['kwh'], $q['ours_kwh']);
        self::assertSame($whole['energy_cost'], $r['ours']['energy_cost_estimate']);
        self::assertLessThan(1.0, abs((float)$r['delta']['kwh']), 'ganze kWh wie auf einer Rechnung');
    }

    // ── Speichern ────────────────────────────────────────────────────────

    public function testPartsAreStoredSortedAndRounded(): void
    {
        $b = $this->bill(['quantity_parts' => array_reverse(self::parts())]);
        self::assertSame(['2025-07-01', '2026-01-01'], array_column($b['quantity_parts'], 'from'));
        self::assertSame(['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => 4800.0, 'ct_per_kwh' => 10.0, 'amount_eur' => 480.0, 'basis' => 'gross'],
            $b['quantity_parts'][0]);
        $got = $this->bills->get('gas', (string)$b['id']);
        self::assertEquals($b['quantity_parts'], $got['quantity_parts'], 'gelesen wie gespeichert (JSON schreibt 10.0 als 10)');
        // leer entfernt den Wert
        $u = $this->bills->update('gas', (string)$b['id'], ['quantity_parts' => null]);
        self::assertNull($u['quantity_parts']);
        $u = $this->bills->update('gas', (string)$b['id'], ['quantity_parts' => []]);
        self::assertNull($u['quantity_parts']);
    }

    public function testCommaNumbersAreReadLikeTheOtherFields(): void
    {
        $b = $this->bill(['quantity_parts' => [['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => '4800,5', 'ct_per_kwh' => '10,25', 'amount_eur' => '492,05']]]);
        self::assertSame(4800.5, $b['quantity_parts'][0]['kwh']);
        self::assertSame(10.25, $b['quantity_parts'][0]['ct_per_kwh']);
        self::assertSame(492.05, $b['quantity_parts'][0]['amount_eur']);
        self::assertArrayNotHasKey('basis', $b['quantity_parts'][0], 'ohne Angabe fehlt die Basis');
    }

    /** @return iterable<string,array{0: mixed, 1: string}> */
    public static function invalidParts(): iterable
    {
        $ok = ['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => 4800];
        yield 'kein Liste' => ['abc', 'errors.common.listExpected'];
        yield 'Objekt statt Liste' => [['from' => '2025-07-01'], 'errors.common.listExpected'];
        yield 'Eintrag kein Objekt' => [[1], 'errors.common.listExpected'];
        yield 'ohne Menge' => [[['from' => '2025-07-01', 'to' => '2025-12-31']], 'errors.bill.amountInvalid'];
        yield 'Menge negativ' => [[['kwh' => -1] + $ok], 'errors.bill.amountInvalid'];
        yield 'Menge Text' => [[['kwh' => 'viel'] + $ok], 'errors.bill.amountInvalid'];
        yield 'ohne Beginn' => [[['from' => ''] + $ok], 'errors.bill.periodInvalid'];
        yield 'Ende vor Beginn' => [[['to' => '2025-06-30'] + $ok], 'errors.bill.periodInvalid'];
        yield 'vor dem Zeitraum' => [[['from' => '2025-06-30'] + $ok], 'errors.bill.periodInvalid'];
        yield 'nach dem Zeitraum' => [[['to' => '2026-07-01'] + $ok], 'errors.bill.periodInvalid'];
        yield 'Tag als Liste' => [[['from' => ['2025-07-01']] + $ok], 'errors.common.textExpected'];
        yield 'Preis negativ' => [[['ct_per_kwh' => -1] + $ok], 'errors.bill.amountInvalid'];
        yield 'Betrag negativ' => [[['amount_eur' => -5] + $ok], 'errors.bill.amountInvalid'];
        yield 'Basis unbekannt' => [[['basis' => 'brutto'] + $ok], 'errors.bill.valueInvalid'];
        yield 'Steuersatz zu hoch' => [[['vat_pct' => 31] + $ok], 'errors.bill.valueInvalid'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidParts')]
    public function testInvalidPartsAreRejected(mixed $parts, string $key): void
    {
        try {
            $this->bill(['quantity_parts' => $parts]);
            self::fail('400 erwartet');
        } catch (LocalizedException $e) {
            self::assertSame($key, $e->key);
        }
    }

    // ── Sicherung, Import, Bestand ───────────────────────────────────────

    public function testPartsSurviveExportAndImport(): void
    {
        $b = $this->bill(['quantity_parts' => self::parts()]);
        $backups = new \Energietracker\Services\BackupService($this->store, $this->i18n);
        $dump = $backups->export();
        $this->store->write('gas/bills.json', []);
        self::assertSame([], $this->bills->list('gas'), 'Vorbedingung');
        $backups->import($dump);
        $back = $this->bills->get('gas', (string)$b['id']);
        self::assertEquals($b['quantity_parts'], $back['quantity_parts'], 'Teilmengen verloren');
        self::assertSame('ok', $this->bills->compare('gas', (string)$b['id'])['verdict'], 'und rechnen wie vorher');
    }

    public function testTheImportReportsPartsInTheWrongForm(): void
    {
        $row = ['id' => 'b_x', 'meter_id' => $this->meterId, 'period_from' => '2025-07-01', 'period_to' => '2026-06-30'];
        self::assertSame([], \Energietracker\Support\FieldRules::problems($row + ['quantity_parts' => self::parts()], 'bills'));
        self::assertContains('list:quantity_parts', \Energietracker\Support\FieldRules::problems($row + ['quantity_parts' => 'abc'], 'bills'));
        self::assertContains('date:quantity_parts.from', \Energietracker\Support\FieldRules::problems($row + ['quantity_parts' => [['from' => '1.7.2025', 'to' => '2025-12-31', 'kwh' => 1]]], 'bills'));
        self::assertContains('number:quantity_parts.kwh', \Energietracker\Support\FieldRules::problems($row + ['quantity_parts' => [['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => -1]]], 'bills'));
        // im Bestand: ein Eintrag ohne brauchbaren Tag fällt weg, die übrigen rechnen weiter
        $usable = \Energietracker\Support\FieldRules::usable($row + ['quantity_parts' => [['from' => 'x', 'to' => '2025-12-31', 'kwh' => 1], self::parts()[1]]], 'bills');
        self::assertCount(1, $usable['quantity_parts']);
        self::assertSame('2026-01-01', $usable['quantity_parts'][0]['from']);
    }

    // ── Doku hält Schritt (Lektion 31) ───────────────────────────────────

    public function testTheReferenceNamesTheFieldTheReasonsAndTheTolerances(): void
    {
        $c = fn(string $n) => (new \ReflectionClassConstant(BillService::class, $n))->getValue();
        foreach (['docs/referenz/api.md' => [',', 'Cent'], 'docs/en/referenz/api.md' => ['.', 'cents']] as $f => [$dec, $cent]) {
            $doc = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . '/' . $f));
            foreach (['`quantity_parts`', '`ours.energy_cost_estimate`', '`parts_incomplete`', '`part_price_differs`', '`part_amount_differs`',
                      '`contract_ct_mixed: true`', '`estimate_kwh`', '`{field: "quantity_parts", reason: "unsure"}`', '`schema_version` 8'] as $k) {
                self::assertStringContainsString($k, $doc, "$f: $k");
            }
            // die Grenzen wie im Code
            self::assertStringContainsString('höchstens ' . str_replace('.', $dec, (string)$c('PART_PRICE_TOL_CT')) . ' ct/kWh', str_replace('at most', 'höchstens', $doc), "$f: Preisgrenze");
            self::assertStringContainsString((int)round($c('PART_AMOUNT_TOL_EUR') * 100) . " $cent", $doc, "$f: Rechenprobe");
            self::assertStringContainsString(str_replace('.', $dec, (string)$c('PART_PRICE_STEP_CT')) . ' ct', $doc, "$f: halber Schritt je kWh");
            // v3.15.0 (E41) — die Rechenprobe bei Gas, Strom, Fernwärme als ein Satz (die Wasserzeile nennt auch „2 Cent“)
            $cents = (int)round($c('PART_AMOUNT_TOL_EUR') * 100);
            $step = str_replace('.', $dec, (string)$c('PART_PRICE_STEP_CT'));
            self::assertStringContainsString($cent === 'Cent' ? "auf $cents Cent plus $step ct je kWh" : "to $cents cents plus $step ct per kWh", $doc, "$f: Rechenprobe je kWh");
        }
        // v3.15.0 (E41) — die Spalte in der Aufzählung der Tabelle (der Absatz zu Wasser nennt sie auch)
        foreach (['docs/anleitungen/jahresabrechnung.md' => '**„Deine Stände sagen“** daneben', 'docs/en/anleitungen/jahresabrechnung.md' => '**“Your readings suggest”** next to it'] as $f => $k) {
            self::assertStringContainsString($k, (string)file_get_contents(dirname(__DIR__, 3) . '/' . $f), "$f: Spalte der Schätzung");
        }
        // die Spalte heißt in der Oberfläche so, wie die Anleitung sie nennt
        self::assertSame('Deine Stände sagen (kWh)', $this->i18n->t('billCheck.parts.col.estimate'));
    }

    // ── v3.15.1 (#154) — ein Teil ohne eigene Ablesung ───────────────────

    /** Ablesungen des Gaszählers (Tag → Stand) statt der aus setUp(). */
    private function stands(array $stands): void
    {
        $this->setReadings('gas', $this->meterId, array_map(fn($d, $c) => ['date' => $d, 'counter' => $c, 'device_id' => 'd_g'], array_keys($stands), $stands));
    }

    /**
     * Abgelesen am 01.07.2025 (5.000 m³) und am Preiswechsel 01.01.2026 (5.480 m³), danach noch nicht wieder. Der Preis ab
     * Januar steht im Vertrag: 480,00 € + 864,00 € + 180,00 € wie mit allen Ständen. Der Versorger verlangt 12,50 statt
     * 12,00 ct (900,00 €): Das fällt auf. Das Urteil bleibt „prüfen“, denn gemessen sind erst 4.800 von 12.000 kWh.
     */
    public function testAPartWithoutAnOwnReadingTakesThePriceOfTheContract(): void
    {
        $this->stands(['2025-07-01' => 5000.0, '2026-01-01' => 5480.0]);
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts(12.5, 900.0)])['id']);
        [$p1, $p2] = $c['quantity_parts']['parts'];
        self::assertSame([10.0, 12.0], [$p1['contract_ct'], $p2['contract_ct']]);
        self::assertSame([true, false], [$p1['price_ok'], $p2['price_ok']]);
        self::assertSame(864.0, $p2['ours_amount_eur'], '7.200 kWh × 12,00 ct');
        self::assertSame([true, 1344.0, 1524.0], [$c['quantity_parts']['used'], $c['ours']['energy_cost'], $c['ours']['total']]);
        self::assertContains('part_price_differs', $c['reasons']);
        self::assertSame([4800.0, null], [$p1['estimate_kwh'], $p2['estimate_kwh']], 'ohne eigene Menge sagen deine Stände nichts, nicht 0');
        self::assertSame('check', $c['verdict']);
    }

    /** Erst seit dem Preiswechsel abgelesen: Teil 1 hat keine eigene Menge, sein Preis steht im Vertrag. */
    public function testTheFirstPartMayBeTheUnmeasuredOne(): void
    {
        $this->stands(['2026-01-01' => 5480.0, '2026-07-01' => 6200.0]);
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts()])['id']);
        self::assertSame([10.0, 12.0], array_column($c['quantity_parts']['parts'], 'contract_ct'));
        self::assertSame([true, 1524.0], [$c['quantity_parts']['used'], $c['ours']['total']]);
    }

    /** Ein neuer Brennwert im Teil ohne Ablesung macht daraus zwei Abschnitte mit einem Preis. */
    public function testAFactorChangeInTheUnmeasuredPartIsNoSecondPrice(): void
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0], ['from' => '2026-04-01', 'kwh_per_m3' => 10.2]]]);
        $this->stands(['2025-07-01' => 5000.0, '2026-01-01' => 5480.0]);
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts()])['id']);
        self::assertCount(2, $this->own('2026-01-01', '2026-06-30')['rows'], 'Probe: zwei Abschnitte');
        self::assertSame(12.0, $c['quantity_parts']['parts'][1]['contract_ct']);
    }

    /** Zwei Preise ohne Menge haben kein Mittel, Tage ohne Vertrag keinen Preis: Beides bleibt leer, die Teilmengen gelten nicht. */
    public function testTwoPricesOrNoContractInTheUnmeasuredPartStayEmpty(): void
    {
        $this->stands(['2025-07-01' => 5000.0, '2026-01-01' => 5480.0]);
        $id = (string)$this->bill(['quantity_parts' => self::parts()])['id'];
        $contract = $this->contracts->list('gas')[0];
        $check = function (array $change) use ($id, $contract): array {
            $this->contracts->update('gas', $contract['id'], $change);
            $q = $this->bills->compare('gas', $id)['quantity_parts'];
            return [$q['parts'][1]['contract_ct'], $q['parts'][1]['contract_ct_mixed'], $q['used']];
        };
        $prices = $contract['working_prices'];
        self::assertSame([null, false, false], $check(['working_prices' => [...$prices, ['from' => '2026-04-01', 'ct_per_kwh' => 13.0]]]), 'zwei Preise');
        self::assertSame([null, false, false], $check(['working_prices' => $prices, 'end' => '2026-03-31', 'auto_renews' => false]), 'Vertrag endet im Teil');
    }

    /** Ohne eine einzige eigene Ablesung im Zeitraum passt der Betrag, die Menge ist aber ungeprüft: „prüfen“, nicht „passt“. */
    public function testWithoutAnyMeasurementTheVerdictIsNotOk(): void
    {
        $this->stands(['2026-07-01' => 6200.0]);
        $c = $this->bills->compare('gas', (string)$this->bill(['quantity_parts' => self::parts()])['id']);
        self::assertSame([true, 1524.0, 0.0], [$c['quantity_parts']['used'], $c['ours']['total'], $c['delta']['eur']]);
        self::assertSame('check', $c['verdict']);
        self::assertContains('gaps', $c['reasons']);
    }

    /** Strom rechnet auf demselben Weg: 3.000 kWh zu 28 ct und 2.000 kWh zu 31 ct = 840,00 € + 620,00 €. */
    public function testElectricityWithoutAReadingAfterThePriceChange(): void
    {
        $id = $this->setMeterDevices('strom', [['id' => 'd_s', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('strom', $id, [['date' => '2025-01-01', 'counter' => 100.0, 'device_id' => 'd_s'], ['date' => '2025-08-01', 'counter' => 3100.0, 'device_id' => 'd_s']]);
        $this->contracts->create('strom', ['meter_id' => $id, 'provider' => 'Strom Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 28.0], ['from' => '2025-08-01', 'ct_per_kwh' => 31.0]]]);
        $b = $this->bills->create('strom', ['meter_id' => $id, 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'invoice' => ['energy_kwh' => 5000, 'amount_eur' => 1460.0], 'quantity_parts' => [
                ['from' => '2025-01-01', 'to' => '2025-07-31', 'kwh' => 3000, 'ct_per_kwh' => 28.0, 'amount_eur' => 840.0],
                ['from' => '2025-08-01', 'to' => '2025-12-31', 'kwh' => 2000, 'ct_per_kwh' => 31.0, 'amount_eur' => 620.0]]]);
        $c = $this->bills->compare('strom', (string)$b['id']);
        self::assertSame([28.0, 31.0], array_column($c['quantity_parts']['parts'], 'contract_ct'));
        self::assertSame([true, 1460.0], [$c['quantity_parts']['used'], $c['ours']['energy_cost']]);
    }

    public function testTheDocsSayThatNoOwnReadingIsNeeded(): void
    {
        $doc = fn(string $f) => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . '/' . $f));
        self::assertStringContainsString('Der Preis laut Vertrag steht auch da, wenn du in diesem Teil noch nicht abgelesen hast', $doc('docs/anleitungen/jahresabrechnung.md'));
        self::assertStringContainsString('even if you have not read the meter in this part yet', $doc('docs/en/anleitungen/jahresabrechnung.md'));
    }

    public function testTheDocsSayTheVerdictFollowsTheSum(): void
    {
        // v3.15.0 (E42) — Referenz und Anleitung sagen, was testTheVerdictFollowsTheSumWhenAPartDiffers prüft
        $doc = fn(string $f) => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . '/' . $f));
        self::assertStringContainsString('nur ein Grund, das Urteil folgt der Summe, 1 % bzw. 2 €', $doc('docs/referenz/api.md'));
        self::assertStringContainsString('a reason only, the verdict follows the total, 1 % or 2 €', $doc('docs/en/referenz/api.md'));
        self::assertStringContainsString('Das Urteil folgt **der Summe** wie ohne Teilmengen', $doc('docs/anleitungen/jahresabrechnung.md'));
        self::assertStringContainsString('The verdict follows **the total** as without partial quantities', $doc('docs/en/anleitungen/jahresabrechnung.md'));
        self::assertStringNotContainsString('auch innerhalb von 1 % bzw. 2 €', $doc('docs/referenz/api.md'));
    }

    public function testEveryNewReasonHasATextInEveryLanguage(): void
    {
        // „Rechnung prüfen“ und check_bill zeigen den Text je Grund (billCheck.reason.<grund>)
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $cat = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
            foreach (['quantity_parts', 'parts_incomplete', 'part_price_differs', 'part_amount_differs'] as $r) {
                $text = $cat['billCheck']['reason'][$r] ?? null;
                self::assertIsString($text, "$lang: $r");
                self::assertGreaterThan(20, mb_strlen(trim($text)), "$lang: Text zu $r");
            }
        }
    }
}
