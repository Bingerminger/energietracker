<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (E41) — Teilmengen einer Wasserrechnung je Sparte (`quantity_parts` mit `section`, `m3`, `ct_per_m3`).
 *
 * Aufbau wie eine echte Wasserrechnung eines privatrechtlichen Versorgers bei einer Preisänderung: je Sparte
 * (Trinkwasser, Schmutzwasser) zwei Zeilen „Zeitraum, Menge in m³, Preis je m³, Betrag“, getrennt am Tag der
 * Preisänderung, beide Sparten mit denselben Teilmengen an einem geschätzten Stand. Das Niederschlagswasser rechnet nach
 * Fläche und hat keine Teilmengen. Werte erfunden.
 *
 * Haushalt: Ablesungen 01.01.2025 = 1.000 m³ und 01.01.2026 = 1.100 m³ (100 m³ in 365 Tagen). Vertrag: Trinkwasser
 * 200 ct/m³, ab 01.07.2025 220 ct/m³, Grundpreis 5 €/Monat; Schmutzwasser (Basis Trinkwasser) 300 ct/m³, ab 01.07.2025
 * 330 ct/m³, Grundpreis 3 €/Monat; Niederschlagswasser 100 m² × 0,60 € je m² und Jahr. Rechnung 01.01.–31.12.2025, die
 * Rechnung teilt am geschätzten Stand 45 m³ / 55 m³ (die eigenen Stände nach Tagen: 181 bzw. 184 von 365 Tagen). Von Hand:
 *   Trinkwasser    45 m³ × 2,00 € = 90,00 €     55 m³ × 2,20 € = 121,00 €
 *   Schmutzwasser  45 m³ × 3,00 € = 135,00 €    55 m³ × 3,30 € = 181,50 €
 *   Arbeitspreis 527,50 €; Grundpreise 12 × (5 + 3) = 96,00 €; Niederschlagswasser 60,00 €; zusammen 683,50 €
 */
#[CoversClass(BillService::class)]
final class BillWaterQuantityPartsTest extends ServiceTestCase
{
    private string $meterId = '';
    private BillService $bills;

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->setMeterDevices('wasser', [['id' => 'd_w', 'serial' => null, 'installed_on' => '2024-12-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('wasser', $this->meterId, [
            ['date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => 'd_w'],
            ['date' => '2026-01-01', 'counter' => 1100.0, 'device_id' => 'd_w'],
        ]);
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
    }

    /** @param array<string,mixed> $sw Block Schmutzwasser */
    private function contract(string $change = '2025-07-01', ?array $sw = null): void
    {
        $this->contracts->create('wasser', ['meter_id' => $this->meterId, 'provider' => 'Wasser Musterstadt', 'start' => '2025-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 200.0], ['from' => $change, 'ct_per_m3' => 220.0]],
                              'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 5.0]]],
            'schmutzwasser' => $sw ?? ['basis' => 'trinkwasser', 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 300.0], ['from' => $change, 'ct_per_m3' => 330.0]],
                              'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 3.0]]],
            'niederschlagswasser' => ['rates' => [['from' => '2025-01-01', 'eur_per_m2_year' => 0.6, 'versiegelte_flaeche_m2' => 100]]]]);
    }

    /** @return list<array<string,mixed>> vier Teilmengen wie gedruckt (brutto): je Sparte vor und nach der Preisänderung */
    private static function parts(float $tw2 = 220.0, float $tw2Amount = 121.0): array
    {
        return [
            ['section' => 'schmutzwasser', 'from' => '2025-07-01', 'to' => '2025-12-31', 'm3' => 55, 'ct_per_m3' => 330.0, 'amount_eur' => 181.5],
            ['section' => 'trinkwasser', 'from' => '2025-07-01', 'to' => '2025-12-31', 'm3' => 55, 'ct_per_m3' => $tw2, 'amount_eur' => $tw2Amount],
            ['section' => 'schmutzwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45, 'ct_per_m3' => 300.0, 'amount_eur' => 135.0],
            ['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45, 'ct_per_m3' => 200.0, 'amount_eur' => 90.0],
        ];
    }

    /** @return array<string,mixed> */
    private function bill(array $extra = [], array $invoice = ['volume_m3' => 100, 'amount_eur' => 683.5]): array
    {
        return $this->bills->create('wasser', ['meter_id' => $this->meterId, 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'invoice' => $invoice] + $extra);
    }

    /** @return array<string,mixed> eigene Rechnung über [von, bis] (bis einschließlich) */
    private function own(string $from, string $to): array
    {
        return $this->consumption->billBreakdown('wasser', $this->meters->get('wasser', $this->meterId), $from,
            date('Y-m-d', (int)strtotime("$to +1 day")));
    }

    // ── Rechnung prüfen ──────────────────────────────────────────────────

    public function testThePartsOfBothSectionsCarryTheWorkingCost(): void
    {
        $this->contract();
        $without = $this->bills->compare('wasser', (string)$this->bill()['id']);
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => self::parts()])['id']);
        self::assertSame(527.5, $c['ours']['energy_cost'], 'von Hand: 90,00 + 121,00 + 135,00 + 181,50');
        self::assertSame(156.0, $c['ours']['fixed_cost'], 'Grundpreise und Niederschlagswasser wie ohne Teilmengen');
        self::assertSame($without['ours']['fixed_cost'], $c['ours']['fixed_cost']);
        self::assertSame(683.5, $c['ours']['total']);
        self::assertSame(0.0, $c['delta']['eur']);
        self::assertSame('ok', $c['verdict']);
        self::assertContains('quantity_parts', $c['reasons']);
        self::assertContains('price_change_inside', $without['reasons'], 'Vorbedingung: ohne Teilmengen teilt die App nach Tagen');
        self::assertNotContains('price_change_inside', $c['reasons'], 'die Aufteilung kommt aus der Rechnung');
        // die Menge bleibt deine Messung, die eigene Aufteilung steht als Schätzung daneben
        self::assertSame(100.0, $c['ours']['m3']);
        self::assertSame($without['ours']['energy_cost'], $c['ours']['energy_cost_estimate']);
        self::assertSame($this->own('2025-01-01', '2025-12-31')['totals']['energy_cost'], $c['ours']['energy_cost_estimate']);
        $q = $c['quantity_parts'];
        self::assertSame([true, true, []], [$q['covers'], $q['used'], $q['missing_sections']]);
        self::assertSame(100.0, $q['sum_m3'], 'Summe der Teile Trinkwasser');
        self::assertSame(100.0, $q['invoice_m3']);
        self::assertSame(100.0, $q['ours_m3']);
        self::assertArrayNotHasKey('sum_kwh', $q, 'Wasser nennt Mengen in m³');
    }

    public function testEachPartIsCheckedAgainstThePriceOfItsSection(): void
    {
        $this->contract();
        $q = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => self::parts()])['id'])['quantity_parts'];
        self::assertSame(['trinkwasser', 'trinkwasser', 'schmutzwasser', 'schmutzwasser'], array_column($q['parts'], 'section'), 'nach Sparte, dann nach Tag');
        self::assertSame(['2025-01-01', '2025-07-01', '2025-01-01', '2025-07-01'], array_column($q['parts'], 'from'));
        self::assertSame([181, 184, 181, 184], array_column($q['parts'], 'days'));
        self::assertSame([200.0, 220.0, 300.0, 330.0], array_column($q['parts'], 'contract_ct'), 'der Preis der Sparte an den Tagen des Teils');
        self::assertSame([90.0, 121.0, 135.0, 181.5], array_column($q['parts'], 'ours_amount_eur'));
        self::assertSame([true, true, true, true], array_column($q['parts'], 'price_ok'));
        self::assertSame([true, true, true, true], array_column($q['parts'], 'amount_ok'));
        self::assertSame([false, false, false, false], array_column($q['parts'], 'contract_ct_mixed'));
        // „deine Stände sagen“: nach Tagen geteilt (181/365 und 184/365 von 100 m³, auf 0,01 m³ wie die Abschnitte),
        // Schmutzwasser mit Basis Trinkwasser gleich
        self::assertSame([49.59, 50.41, 49.59, 50.41], array_column($q['parts'], 'estimate_m3'));
        self::assertSame($this->own('2025-01-01', '2025-06-30')['totals']['m3'], $q['parts'][0]['estimate_m3']);
    }

    public function testNetPricesWithAnotherRatePerSectionAreComparedGross(): void
    {
        // die Umsatzsteuer ist je Sparte verschieden: Trinkwasser 7 %, Schmutzwasser 19 % (erfunden); netto gedruckt
        // 1,8692 €/m³ × 1,07 = 2,0000 €, 2,5210 €/m³ × 1,19 = 3,0000 €; 45 m³ × 1,8692 € = 84,11 €, 45 × 2,5210 = 113,45 €
        $this->contract();
        $parts = self::parts();
        $parts[2] = ['section' => 'schmutzwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45, 'ct_per_m3' => 252.10, 'amount_eur' => 113.45, 'basis' => 'net', 'vat_pct' => 19];
        $parts[3] = ['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45, 'ct_per_m3' => 186.92, 'amount_eur' => 84.11, 'basis' => 'net', 'vat_pct' => 7];
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => $parts])['id']);
        [$tw1, , $sw1] = $c['quantity_parts']['parts'];
        self::assertEqualsWithDelta(200.0044, $tw1['gross_ct'], 0.00005);
        self::assertEqualsWithDelta(299.999, $sw1['gross_ct'], 0.00005);
        self::assertTrue($tw1['price_ok']);
        self::assertTrue($sw1['price_ok']);
        self::assertTrue($tw1['amount_ok'], '45 × 1,8692 € = 84,114 €, gedruckt 84,11 €');
        self::assertTrue($sw1['amount_ok']);
        self::assertSame(527.5, $c['ours']['energy_cost'], 'nachgerechnet mit den Bruttopreisen des Vertrags');
        // ohne Satz kein Preisvergleich (ein Satz wird gelesen, nie vermutet)
        unset($parts[3]['vat_pct']);
        $p = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => $parts])['id'])['quantity_parts']['parts'][0];
        self::assertNull($p['gross_ct']);
        self::assertNull($p['price_ok']);
    }

    public function testAMissingSectionKeepsTheOwnCalculationAndSaysSo(): void
    {
        $this->contract();
        $without = $this->bills->compare('wasser', (string)$this->bill()['id']);
        $tw = array_values(array_filter(self::parts(), fn($p) => $p['section'] === 'trinkwasser'));
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => $tw])['id']);
        $q = $c['quantity_parts'];
        self::assertFalse($q['covers']);
        self::assertFalse($q['used']);
        self::assertSame(['schmutzwasser'], $q['missing_sections']);
        self::assertContains('parts_section_missing', $c['reasons']);
        self::assertNotContains('parts_incomplete', $c['reasons'], 'Trinkwasser deckt den Zeitraum lückenlos');
        self::assertNotContains('quantity_parts', $c['reasons']);
        self::assertSame($without['ours'], $c['ours'], 'die Arbeitskosten bleiben die eigene Rechnung');
        self::assertSame([true, true], array_column($q['parts'], 'price_ok'), 'die Teile sind trotzdem geprüft');
    }

    public function testWithoutSchmutzwasserInTheContractTheTrinkwasserPartsAreEnough(): void
    {
        // eine Rechnung nur über Trinkwasser (das Schmutzwasser rechnet jemand anders ab): Der Vertrag hat keinen Preis dafür
        $this->contract('2025-07-01', ['basis' => 'trinkwasser', 'working_prices' => []]);
        $tw = array_values(array_filter(self::parts(), fn($p) => $p['section'] === 'trinkwasser'));
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => $tw], ['volume_m3' => 100])['id']);
        self::assertTrue($c['quantity_parts']['used']);
        self::assertSame([], $c['quantity_parts']['missing_sections']);
        self::assertSame(211.0, $c['ours']['energy_cost'], 'von Hand: 90,00 + 121,00');
    }

    public function testTrinkwasserWithAQuantityAlwaysNeedsItsParts(): void
    {
        // ohne Trinkwasserpreis im Vertrag (die eigene Rechnung nennt ihn fehlend oder nimmt den Preis je Ablesung) und
        // nur mit Teilmengen Schmutzwasser: Sie ersetzen nicht die ganzen Arbeitskosten
        $this->contracts->create('wasser', ['meter_id' => $this->meterId, 'provider' => 'Wasser Musterstadt', 'start' => '2025-01-01',
            'trinkwasser' => ['working_prices' => []],
            'schmutzwasser' => ['basis' => 'trinkwasser', 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 300.0], ['from' => '2025-07-01', 'ct_per_m3' => 330.0]]]]);
        $sw = array_values(array_filter(self::parts(), fn($p) => $p['section'] === 'schmutzwasser'));
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => $sw], ['volume_m3' => 100])['id']);
        self::assertSame(['trinkwasser'], $c['quantity_parts']['missing_sections']);
        self::assertFalse($c['quantity_parts']['used']);
        self::assertContains('parts_section_missing', $c['reasons']);
        self::assertArrayNotHasKey('energy_cost_estimate', $c['ours'], 'die eigene Rechnung bleibt');
    }

    public function testAGapInOneSectionIsIncomplete(): void
    {
        $this->contract();
        $parts = self::parts();
        $parts[0]['from'] = '2025-07-02';   // Schmutzwasser: der 01.07. fehlt
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => $parts])['id']);
        self::assertFalse($c['quantity_parts']['covers']);
        self::assertFalse($c['quantity_parts']['used']);
        self::assertContains('parts_incomplete', $c['reasons']);
        self::assertNotContains('parts_section_missing', $c['reasons']);
    }

    public function testAPriceChangeOnTheFifteenthIsCutByTheDay(): void
    {
        // Wasser rechnet in „Rechnung prüfen“ tagesgenau (v3.12.0): Ein Preis ab 15.07. gilt ab dem 15.07., nicht ab dem
        // Monatsersten. Mit einem eigenen Stand am Tag der Preisänderung (1.050 m³) sagen die eigenen Stände genau die
        // Teilmengen der Rechnung; ihre Arbeitskosten sind dann die der eigenen Rechnung: 50 × 2,00 + 50 × 2,20 + 50 × 3,00
        // + 50 × 3,30 = 525,00 €
        $this->setReadings('wasser', $this->meterId, [
            ['date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => 'd_w'],
            ['date' => '2025-07-15', 'counter' => 1050.0, 'device_id' => 'd_w'],
            ['date' => '2026-01-01', 'counter' => 1100.0, 'device_id' => 'd_w'],
        ]);
        $this->contract('2025-07-15');
        $own = fn(string $s, string $a, string $b, float $ct) => ['section' => $s, 'from' => $a, 'to' => $b, 'm3' => 50, 'ct_per_m3' => $ct, 'amount_eur' => round(50 * $ct / 100, 2)];
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => [
            $own('trinkwasser', '2025-01-01', '2025-07-14', 200.0), $own('trinkwasser', '2025-07-15', '2025-12-31', 220.0),
            $own('schmutzwasser', '2025-01-01', '2025-07-14', 300.0), $own('schmutzwasser', '2025-07-15', '2025-12-31', 330.0),
        ]], ['volume_m3' => 100])['id']);
        self::assertSame([200.0, 220.0, 300.0, 330.0], array_column($c['quantity_parts']['parts'], 'contract_ct'), 'kein Mittel: der Preis gilt ab dem Tag');
        self::assertSame([50.0, 50.0, 50.0, 50.0], array_column($c['quantity_parts']['parts'], 'estimate_m3'));
        self::assertSame(525.0, $c['ours']['energy_cost']);
        self::assertSame(525.0, $c['ours']['energy_cost_estimate'], 'die eigenen Abschnitte rechnen dasselbe');
        self::assertSame($this->own('2025-01-01', '2025-12-31')['totals']['energy_cost'], $c['ours']['energy_cost']);
    }

    public function testAContractPriceChangeInsideAPartIsNamed(): void
    {
        $this->contract();
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => [
            ['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-12-31', 'm3' => 100, 'ct_per_m3' => 210.0, 'amount_eur' => 210.0],
            ['section' => 'schmutzwasser', 'from' => '2025-01-01', 'to' => '2025-12-31', 'm3' => 100, 'ct_per_m3' => 315.0, 'amount_eur' => 315.0],
        ]])['id']);
        $p = $c['quantity_parts']['parts'][0];
        self::assertTrue($p['contract_ct_mixed']);
        self::assertNull($p['price_ok'], 'zwei Preise im Vertrag: kein Vergleich mit einem');
        // das Mittel nach Menge: (49,59 m³ × 200 + 50,41 m³ × 220) ÷ 100 m³
        $rows = $this->own('2025-01-01', '2025-12-31')['rows'];
        $mean = array_sum(array_map(fn($r) => (float)$r['tw_m3'] * ($r['from'] < '2025-07-01' ? 200 : 220), $rows)) / array_sum(array_column($rows, 'tw_m3'));
        self::assertEqualsWithDelta($mean, $p['contract_ct'], 0.00005);
        self::assertSame(round(100 * $p['contract_ct'] / 100, 2), $p['ours_amount_eur']);
        self::assertTrue($c['quantity_parts']['used']);
    }

    public function testAPriceOtherThanTheContractIsOnlyAReason(): void
    {
        // v3.15.0 (E42) — Trinkwasser ab 01.07. laut Rechnung 2,30 € statt 2,20 €: ein Grund, das Urteil folgt der Summe
        $this->contract();
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => self::parts(230.0, 126.5)])['id']);
        self::assertFalse($c['quantity_parts']['parts'][1]['price_ok']);
        self::assertSame(121.0, $c['quantity_parts']['parts'][1]['ours_amount_eur'], 'nachgerechnet mit dem Preis des Vertrags');
        self::assertContains('part_price_differs', $c['reasons']);
        self::assertSame('ok', $c['verdict']);
    }

    public function testTheAmountCheckAllowsTheRoundingOfAPricePrintedInEuro(): void
    {
        // intern 2,2049 €/m³, gedruckt 2,20 €: 55 m³ × 2,2049 € = 121,27 € — die Rundung des gedruckten Preises (höchstens
        // 0,5 ct je m³, hier 0,275 €, dazu 2 Cent) ist kein Rechenfehler; 121,40 € schon
        $this->contract();
        $ok = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => self::parts(220.0, 121.27)])['id']);
        self::assertTrue($ok['quantity_parts']['parts'][1]['amount_ok']);
        $off = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => self::parts(220.0, 121.40)])['id']);
        self::assertFalse($off['quantity_parts']['parts'][1]['amount_ok'], '0,02 € + 55 × 0,5 ct = 0,295 €');
        self::assertContains('part_amount_differs', $off['reasons']);
    }

    public function testTheSumOfTheTrinkwasserPartsStandsInForAMissingVolume(): void
    {
        $this->contract();
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => self::parts()], ['amount_eur' => 683.5])['id']);
        self::assertNull($c['quantity_parts']['invoice_m3']);
        self::assertSame(0.0, $c['delta']['m3'], 'ohne Menge auf der Rechnung: die Summe der Teile Trinkwasser (100 m³), nicht beider Sparten');
        self::assertSame('ok', $c['verdict']);
    }

    public function testABillWithoutPartsIsUnchanged(): void
    {
        $this->contract();
        $c = $this->bills->compare('wasser', (string)$this->bill()['id']);
        self::assertArrayNotHasKey('quantity_parts', $c);
        self::assertArrayNotHasKey('energy_cost_estimate', $c['ours']);
        self::assertSame($this->own('2025-01-01', '2025-12-31')['totals']['energy_cost'], $c['ours']['energy_cost']);
        self::assertArrayNotHasKey('quantity_parts', $this->bills->get('wasser', (string)$c['bill_id']));
    }

    public function testAnUntidyHouseholdWithAMeterSwapAndAGardenMeter(): void
    {
        // gegen den Zirkelschluss (der unordentliche Testhaushalt hat kein Wasser): Zählertausch am 20.05.2025, Ablesungen
        // unregelmäßig und eine geschätzt, ein Gartenzähler, den das Schmutzwasser abzieht. Teilmengen so groß, wie die
        // eigenen Stände sie schätzen (auf 0,01 m³), Preise wie im Vertrag; Schmutzwasser kleiner als Trinkwasser.
        $this->setMeterDevices('wasser', [
            ['id' => 'd_alt', 'serial' => null, 'installed_on' => '2024-12-01', 'initial_counter' => 0.0, 'removed_on' => '2025-05-20', 'final_counter' => 1032.0, 'reason' => 'swap'],
            ['id' => 'd_neu', 'serial' => null, 'installed_on' => '2025-05-20', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null],
        ], $this->meterId);
        $this->setReadings('wasser', $this->meterId, [
            ['date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => 'd_alt'],
            ['date' => '2025-03-17', 'counter' => 1019.5, 'device_id' => 'd_alt', 'is_estimated' => true],
            ['date' => '2025-09-02', 'counter' => 41.3, 'device_id' => 'd_neu'],
            ['date' => '2026-01-01', 'counter' => 77.0, 'device_id' => 'd_neu'],
        ]);
        $all = $this->store->read('wasser/meters.json', []);
        $all[] = ['id' => 'm_beet', 'name' => 'Beet', 'icon' => '', 'created_at' => '2024-12-01', 'active' => true, 'notes' => '', 'role' => 'garden',
            'parent_meter_id' => $this->meterId, 'devices' => [['id' => 'd_beet', 'serial' => null, 'installed_on' => '2024-12-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]];
        $this->store->write('wasser/meters.json', $all);
        $rows = $this->store->read('wasser/readings.json', []);
        foreach ([['2025-01-01', 0.0], ['2025-06-10', 3.2], ['2025-10-01', 11.8], ['2026-01-01', 12.0]] as $i => [$d, $v]) {
            $rows[] = ['id' => "r_beet$i", 'meter_id' => 'm_beet', 'device_id' => 'd_beet', 'date' => $d, 'counter' => $v,
                'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write('wasser/readings.json', $rows);
        $this->contract('2025-07-01', ['basis' => 'trinkwasser_minus_abzug', 'abzug_meter_ids' => ['m_beet'],
            'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 300.0], ['from' => '2025-07-01', 'ct_per_m3' => 330.0]]]);
        $meter = $this->meters->get('wasser', $this->meterId);
        $win = fn(string $a, string $b) => $this->consumption->billBreakdown('wasser', $meter, $a, date('Y-m-d', (int)strtotime("$b +1 day")));
        $sw = fn(array $bd) => round(array_sum(array_map(fn($r) => (float)($r['sw_m3'] ?? 0), $bd['rows'])), 2);
        [$h1, $h2] = [$win('2025-01-01', '2025-06-30'), $win('2025-07-01', '2025-12-31')];
        $line = fn(string $s, string $a, string $b, float $m3, float $ct) => ['section' => $s, 'from' => $a, 'to' => $b, 'm3' => $m3, 'ct_per_m3' => $ct, 'amount_eur' => round($m3 * $ct / 100, 2)];
        $parts = [
            $line('trinkwasser', '2025-01-01', '2025-06-30', round((float)$h1['totals']['m3'], 2), 200.0),
            $line('trinkwasser', '2025-07-01', '2025-12-31', round((float)$h2['totals']['m3'], 2), 220.0),
            $line('schmutzwasser', '2025-01-01', '2025-06-30', $sw($h1), 300.0),
            $line('schmutzwasser', '2025-07-01', '2025-12-31', $sw($h2), 330.0),
        ];
        $whole = $win('2025-01-01', '2025-12-31');
        $b = $this->bills->create('wasser', ['meter_id' => $this->meterId, 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'invoice' => ['volume_m3' => $parts[0]['m3'] + $parts[1]['m3']], 'quantity_parts' => $parts]);
        $r = $this->bills->compare('wasser', (string)$b['id']);
        $q = $r['quantity_parts'];
        self::assertTrue($q['used']);
        self::assertSame([200.0, 220.0, 300.0, 330.0], array_column($q['parts'], 'contract_ct'), 'über den Zählertausch hinweg');
        self::assertSame([true, true, true, true], array_column($q['parts'], 'price_ok'));
        self::assertSame([true, true, true, true], array_column($q['parts'], 'amount_ok'));
        self::assertLessThan($parts[0]['m3'] + $parts[1]['m3'], $parts[2]['m3'] + $parts[3]['m3'], 'Vorbedingung: der Garten zieht ab');
        self::assertSame(array_column($parts, 'm3'), array_column($q['parts'], 'estimate_m3'), 'die eigenen Stände sagen dasselbe (auf 0,01 m³)');
        self::assertSame(round(array_sum(array_column($parts, 'amount_eur')), 2), $r['ours']['energy_cost']);
        self::assertEqualsWithDelta($whole['totals']['energy_cost'], $r['ours']['energy_cost'], 0.1, 'nur die Rundung auf 0,01 m³ und Cent dazwischen');
        self::assertSame($whole['totals']['energy_cost'], $r['ours']['energy_cost_estimate']);
    }

    // ── Doku und Texte (Lektion 31) ──────────────────────────────────────

    public function testTheReferenceAndTheGuideSayWhatTheCheckDoes(): void
    {
        $step = (new \ReflectionClassConstant(BillService::class, 'PART_WATER_PRICE_STEP_CT'))->getValue();
        $flat = fn(string $f) => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . "/$f"));
        foreach (['docs/referenz/api.md' => [',', 'je m³'], 'docs/en/referenz/api.md' => ['.', 'per m³']] as $f => [$dec, $per]) {
            $doc = $flat($f);
            foreach (['`section`', '`trinkwasser`', '`schmutzwasser`', '`ct_per_m3`', '`parts_section_missing`', '`missing_sections`', '`sum_m3`', '`estimate_m3`',
                      '`{section, from, to, m3, eur_per_m3, amount, basis, vat_pct}`', '`{section, from, to, m3, ct_per_m3?, amount_eur?, basis?, vat_pct?}`'] as $k) {
                self::assertStringContainsString($k, $doc, "$f: $k");
            }
            self::assertStringContainsString(str_replace('.', $dec, (string)$step) . " ct $per", $doc, "$f: halber Schritt je m³ wie im Code");
        }
        self::assertStringContainsString('§ 24 Abs. 2 AVBWasserV', $flat('docs/anleitungen/jahresabrechnung.md'));
        self::assertStringContainsString('§ 24(2) AVBWasserV', $flat('docs/en/anleitungen/jahresabrechnung.md'));
        self::assertStringContainsString('**jede Sparte**', $flat('docs/anleitungen/jahresabrechnung.md'));
        self::assertStringContainsString('**every section**', $flat('docs/en/anleitungen/jahresabrechnung.md'));
        self::assertSame(['trinkwasser', 'schmutzwasser'], BillService::WATER_PART_SECTIONS, 'die Doku nennt genau diese Sparten');
    }

    public function testTheNewReasonHasATextInEveryLanguage(): void
    {
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $cat = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
            self::assertGreaterThan(20, mb_strlen(trim((string)($cat['billCheck']['reason']['parts_section_missing'] ?? ''))), "$lang: parts_section_missing");
        }
    }

    // ── Speichern, Sicherung, Import ─────────────────────────────────────

    public function testWaterPartsAreStoredWithTheirSectionAndSorted(): void
    {
        $this->contract();
        $b = $this->bill(['quantity_parts' => self::parts()]);
        self::assertSame(['trinkwasser', 'trinkwasser', 'schmutzwasser', 'schmutzwasser'], array_column($b['quantity_parts'], 'section'));
        self::assertSame(['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45.0, 'ct_per_m3' => 200.0, 'amount_eur' => 90.0],
            $b['quantity_parts'][0]);
        self::assertEquals($b['quantity_parts'], $this->bills->get('wasser', (string)$b['id'])['quantity_parts']);
        $b2 = $this->bill(['quantity_parts' => [['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-12-31', 'm3' => '100,5',
            'ct_per_m3' => '210,25', 'amount_eur' => '211,30', 'basis' => 'net', 'vat_pct' => '7']]]);
        self::assertSame(['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-12-31', 'm3' => 100.5, 'ct_per_m3' => 210.25,
            'amount_eur' => 211.3, 'basis' => 'net', 'vat_pct' => 7.0], $b2['quantity_parts'][0], 'Komma wie in den übrigen Feldern');
        self::assertNull($this->bills->update('wasser', (string)$b['id'], ['quantity_parts' => []])['quantity_parts']);
    }

    /** @return iterable<string,array{0: mixed, 1: string}> */
    public static function invalidWaterParts(): iterable
    {
        $ok = ['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45];
        yield 'ohne Sparte' => [[['section' => null] + $ok], 'errors.bill.valueInvalid'];
        yield 'Niederschlagswasser (nach Fläche)' => [[['section' => 'niederschlagswasser'] + $ok], 'errors.bill.valueInvalid'];
        yield 'Sparte unbekannt' => [[['section' => 'abwasser'] + $ok], 'errors.bill.valueInvalid'];
        yield 'Menge in kWh statt m³' => [[['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'kwh' => 45]], 'errors.bill.amountInvalid'];
        yield 'Menge negativ' => [[['m3' => -1] + $ok], 'errors.bill.amountInvalid'];
        yield 'Menge zu groß' => [[['m3' => 1e8] + $ok], 'errors.bill.amountInvalid'];
        yield 'Preis negativ' => [[['ct_per_m3' => -1] + $ok], 'errors.bill.amountInvalid'];
        yield 'vor dem Zeitraum' => [[['from' => '2024-12-31'] + $ok], 'errors.bill.periodInvalid'];
        yield 'nach dem Zeitraum' => [[['to' => '2026-01-01'] + $ok], 'errors.bill.periodInvalid'];
        yield 'Ende vor Beginn' => [[['to' => '2024-12-01'] + $ok], 'errors.bill.periodInvalid'];
        yield 'Sparte als Liste' => [[['section' => ['trinkwasser']] + $ok], 'errors.common.textExpected'];
        yield 'Basis unbekannt' => [[['basis' => 'brutto'] + $ok], 'errors.bill.valueInvalid'];
        yield 'Steuersatz zu hoch' => [[['vat_pct' => 31] + $ok], 'errors.bill.valueInvalid'];
        yield 'Eintrag kein Objekt' => [['x'], 'errors.common.listExpected'];
    }

    #[DataProvider('invalidWaterParts')]
    public function testInvalidWaterPartsAreRejected(mixed $parts, string $key): void
    {
        try {
            $this->bill(['quantity_parts' => $parts]);
            self::fail('400 erwartet');
        } catch (LocalizedException $e) {
            self::assertSame($key, $e->key);
        }
    }

    /**
     * v3.15.1 (#154) — Letzter eigener Stand am Preiswechsel 01.07.2025 (1.045 m³): Die Preise ab Juli stehen im Vertrag, je Sparte.
     * 527,50 € wie mit allen Ständen; der Versorger verlangt beim Trinkwasser 240 statt 220 ct (132,00 €), das fällt auf.
     */
    public function testAPartWithoutAnOwnReadingTakesThePriceOfEachSection(): void
    {
        $this->contract();
        $this->setReadings('wasser', $this->meterId, [['date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => 'd_w'], ['date' => '2025-07-01', 'counter' => 1045.0, 'device_id' => 'd_w']]);
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => self::parts(240.0, 132.0)])['id']);
        $q = $c['quantity_parts'];
        self::assertSame([200.0, 220.0, 300.0, 330.0], array_column($q['parts'], 'contract_ct'));
        self::assertSame([true, false, true, true], array_column($q['parts'], 'price_ok'));
        self::assertSame([45.0, null, 45.0, null], array_column($q['parts'], 'estimate_m3'), 'ohne eigene Menge nichts, nicht 0');
        self::assertSame([true, [], 527.5], [$q['used'], $q['missing_sections'], $c['ours']['energy_cost']]);
        self::assertSame('check', $c['verdict'], 'gemessen sind erst 45 von 100 m³');
    }

    /** v3.15.1 (#154) — Ohne jede Messung fehlt eine Sparte weiter: Das Schmutzwasser steht im Vertrag, die Rechnung hat dafür keine Teile. */
    public function testAMissingSectionIsNamedWithoutAnyMeasurement(): void
    {
        $this->contract();
        $this->setReadings('wasser', $this->meterId, [['date' => '2026-01-01', 'counter' => 1100.0, 'device_id' => 'd_w']]);
        $tw = array_values(array_filter(self::parts(), fn($p) => $p['section'] === 'trinkwasser'));
        $c = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => $tw])['id']);
        self::assertSame([['schmutzwasser'], false], [$c['quantity_parts']['missing_sections'], $c['quantity_parts']['used']]);
        self::assertSame([200.0, 220.0], array_column($c['quantity_parts']['parts'], 'contract_ct'));
        $all = $this->bills->compare('wasser', (string)$this->bill(['quantity_parts' => self::parts()])['id']);
        self::assertSame([true, 683.5, 'check'], [$all['quantity_parts']['used'], $all['ours']['total'], $all['verdict']], 'der Betrag passt, die Menge ist ungeprüft');
    }

    public function testWaterPartsSurviveExportAndImport(): void
    {
        $this->contract();
        $b = $this->bill(['quantity_parts' => self::parts()]);
        $backups = new \Energietracker\Services\BackupService($this->store, $this->i18n);
        $dump = $backups->export();
        $this->store->write('wasser/bills.json', []);
        self::assertSame([], $this->bills->list('wasser'), 'Vorbedingung');
        $backups->import($dump);
        $back = $this->bills->get('wasser', (string)$b['id']);
        self::assertEquals($b['quantity_parts'], $back['quantity_parts'], 'Teilmengen mit Sparte verloren');
        self::assertSame(527.5, $this->bills->compare('wasser', (string)$b['id'])['ours']['energy_cost'], 'und rechnen wie vorher');
    }

    public function testTheImportReportsWaterPartsInTheWrongForm(): void
    {
        $row = ['id' => 'b_w', 'meter_id' => $this->meterId, 'period_from' => '2025-01-01', 'period_to' => '2025-12-31'];
        self::assertSame([], \Energietracker\Support\FieldRules::problems($row + ['quantity_parts' => self::parts()], 'bills'));
        self::assertContains('number:quantity_parts.m3', \Energietracker\Support\FieldRules::problems($row + ['quantity_parts' => [['m3' => -1] + self::parts()[0]]], 'bills'));
        self::assertContains('number:quantity_parts.ct_per_m3', \Energietracker\Support\FieldRules::problems($row + ['quantity_parts' => [['ct_per_m3' => 'teuer'] + self::parts()[0]]], 'bills'));
        self::assertContains('text:quantity_parts.section', \Energietracker\Support\FieldRules::problems($row + ['quantity_parts' => [['section' => ['x']] + self::parts()[0]]], 'bills'));
    }
}
