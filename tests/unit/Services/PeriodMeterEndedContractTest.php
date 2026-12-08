<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket N, K1-F3) — Ein beendeter Vertrag an einem Zähler mit Verbrauch je Zeitraum bekommt seinen Saldo wie ein
 * beendeter Vertrag an einem Zähler mit Ständen. Der früheste Zeitraum gilt dabei wie die erste Ablesung
 * (ConsumptionService::periodStart, Gegenstück zu periodBoundary). Seit v3.13 hielt die Karte einen solchen Vertrag für
 * „ganz vor der ersten Ablesung“ (BillingPeriodService::firstReading kennt nur Stände) und zeigte keinen Saldo
 * (`projection_missing: too_few_readings`).
 *
 * Alle Daten erfunden, alle Tage fest, kein Wetter. Fernwärme, Abrechnung zum 01.01., 10 ct/kWh, kein Grundpreis, Abschlag
 * 30 € im Monat. Januar bis Oktober 2026: 310, 280, 310, 300, 310, 300, 310, 310, 300, 310 kWh. Heute 20.11.2026.
 *
 * **Fall A, Vertrag 01.01. bis 30.09.2026** (ohne Verlängerung):
 *   gemessen   Januar bis September 2.730 kWh × 0,10 €          = 273,00 €
 *   Abschläge  9 × 30,00 €                                        = 270,00 €
 *   Saldo      273,00 − 270,00                                    =   3,00 € (ausgeglichen), bis v3.13 kein Saldo
 * **Fall B, Vertrag 01.10.2025 bis 30.09.2026:** Der Saldo beginnt am ersten Zeitraum (01.01.2026) wie an der ersten
 *   Ablesung: dieselben 3,00 €. Ohne diese Regel zählten die Abschläge ab Oktober 2025 gegen einen Verbrauch von null
 *   (12 × 30 € = 360 €).
 * **Laufender Vertrag** (W2-10, Maintainer): dieselbe Regel, auch er rechnet ab dem ersten Zeitraum (Tests unten).
 */
#[CoversClass(ConsumptionService::class)]
final class PeriodMeterEndedContractTest extends ServiceTestCase
{
    private const FW = [310, 280, 310, 300, 310, 300, 310, 310, 300, 310];

    /** Die Felder der Saldo-Karte, die Zeiträume und Stände gleich rechnen müssen (wie PeriodMeterBalanceTest). */
    private const CARD = ['actual_kwh', 'actual_cost', 'months_actual', 'measured_until', 'reading_until', 'cost_to_date', 'energy_cost_to_date',
        'base_to_date', 'estimated_cost_to_date', 'estimated_cost_remaining', 'advance_paid', 'advance_remaining', 'current_balance',
        'projected_end_balance', 'verdict', 'suggested_advance', 'months_left', 'advance_ongoing', 'suggestion_withheld', 'projection_method',
        'projection_factor', 'projection_uncertain', 'projection_band', 'balance_measured', 'balance_path', 'balance_from', 'projection_missing'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['active_utilities' => ['fernwaerme'], 'billing_cycle_anchor_fernwaerme' => '01-01', 'weather_auto_fill' => false]);
    }

    private function periodMeter(array $values, int $year = 2026): array
    {
        $m = $this->meters->create('fernwaerme', ['name' => 'Laut Portal', 'capture' => 'period', 'installed_on' => "$year-01-01"]);
        $rows = [];
        foreach ($values as $i => $v) {
            $first = sprintf('%04d-%02d-01', $year, $i + 1);
            $rows[] = ['id' => sprintf('p_n_%03d', $i + 1), 'meter_id' => $m['id'], 'from' => $first, 'to' => date('Y-m-t', (int)strtotime($first)),
                'value' => (float)$v, 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write('fernwaerme/periods.json', array_merge((array)$this->store->read('fernwaerme/periods.json', []), $rows));
        return $this->meters->get('fernwaerme', (string)$m['id']);
    }

    private function counterMeter(array $values): array
    {
        $m = $this->meters->create('fernwaerme', ['name' => 'Stände', 'installed_on' => '2026-01-01']);
        $dev = (string)$m['devices'][0]['id'];
        $rows = []; $c = 0.0;
        foreach (array_merge([0], $values) as $i => $v) {
            $c += (float)$v;
            $rows[] = ['id' => sprintf('r_n_%03d', $i), 'meter_id' => $m['id'], 'date' => sprintf('2026-%02d-01', $i + 1), 'counter' => $c,
                'device_id' => $dev, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write('fernwaerme/readings.json', array_merge((array)$this->store->read('fernwaerme/readings.json', []), $rows));
        return $this->meters->get('fernwaerme', (string)$m['id']);
    }

    private function contract(array $meter, string $start, ?string $end): void
    {
        $this->contracts->create('fernwaerme', ['meter_id' => $meter['id'], 'provider' => 'Werk Musterstadt', 'start' => $start, 'end' => $end,
            'auto_renews' => $end === null, 'working_prices' => [['from' => $start, 'ct_per_kwh' => 10.0]],
            'advance_payments' => [['from' => $start, 'amount_eur' => 30.0]]]);
    }

    private function card(array $meter): array
    {
        return $this->consumption->contractStatus('fernwaerme', $meter, '2026-11-20')['contracts'][0];
    }

    public function testAnEndedContractGetsItsBalanceLikeWithReadings(): void
    {
        $p = $this->periodMeter(self::FW);
        $s = $this->counterMeter(self::FW);
        $this->contract($p, '2026-01-01', '2026-09-30');
        $this->contract($s, '2026-01-01', '2026-09-30');
        $cp = $this->card($p);
        $cs = $this->card($s);
        self::assertTrue($cp['is_past']);
        self::assertSame([273.0, 270.0, 3.0, 3.0, 'balanced'], [$cp['actual_cost'], $cp['advance_paid'], $cp['current_balance'],
            $cp['projected_end_balance'], $cp['verdict']], 'Handrechnung Fall A');
        self::assertArrayNotHasKey('projection_missing', $cp, 'bis v3.13: too_few_readings, kein Saldo');
        self::assertSame(3.0, $cp['balance_measured']['balance']);
        foreach (self::CARD as $k) self::assertSame($cs[$k] ?? null, $cp[$k] ?? null, $k);
    }

    public function testAnEndedContractThatBeganBeforeTheFirstPeriodStartsAtIt(): void
    {
        $p = $this->periodMeter(self::FW);
        $s = $this->counterMeter(self::FW);
        $this->contract($p, '2025-10-01', '2026-09-30');
        $this->contract($s, '2025-10-01', '2026-09-30');
        $cp = $this->card($p);
        self::assertSame(['2026-01-01', 270.0, 3.0], [$cp['balance_from'], $cp['advance_paid'], $cp['current_balance']],
            'Saldo ab dem ersten Zeitraum, nicht ab Oktober 2025 (dann 12 × 30 € gegen null)');
        $cs = $this->card($s);
        foreach (self::CARD as $k) self::assertSame($cs[$k] ?? null, $cp[$k] ?? null, $k);
    }

    /** Ganz vor dem ersten Zeitraum (wie ganz vor der ersten Ablesung): kein gemessener Tag, kein Saldo. */
    public function testAnEndedContractEntirelyBeforeTheFirstPeriodHasNoBalance(): void
    {
        $p = $this->periodMeter(self::FW);
        $this->contract($p, '2025-01-01', '2025-12-31');
        $c = $this->card($p);
        self::assertSame(['too_few_readings', null, null], [$c['projection_missing'] ?? null, $c['current_balance'], $c['balance_measured']]);
    }

    /**
     * v3.14.0 (W2-10, Maintainer) — Auch ein laufender Vertrag, der vor dem ersten Zeitraum beginnt, rechnet seinen Saldo ab dem
     * ersten Zeitraum, wie mit Ständen ab der ersten Ablesung (Vertrag ab 01.10.2025, Zeiträume ab Januar 2026):
     *   gemessen 304,00 €, geschätzt 01.11. bis 19.11. 19,00 €, Abschläge Januar bis November 11 × 30 € = 330,00 €
     *   Saldo heute −7,00 €, erwartet −7,00 + 42,00 − 30,00 = 5,00 € (ausgeglichen)
     * Bis dahin zählte der Saldo ab Vertragsbeginn: Abschläge Oktober 2025 bis November 2026 14 × 30 € = 420,00 €,
     * Saldo −97,00 €, erwartet −85,00 € (Rückzahlung), Abschläge der Monate davor gegen einen Verbrauch von null.
     */
    public function testARunningContractThatBeganBeforeTheFirstPeriodStartsAtItLikeWithReadings(): void
    {
        $p = $this->periodMeter(self::FW);
        $s = $this->counterMeter(self::FW);
        $this->contract($p, '2025-10-01', null);
        $this->contract($s, '2025-10-01', null);
        $cp = $this->card($p);
        self::assertSame(['2026-01-01', 330.0, -7.0, 5.0, 'balanced'], [$cp['balance_from'], $cp['advance_paid'], $cp['current_balance'],
            $cp['projected_end_balance'], $cp['verdict']], 'Handrechnung');
        $cs = $this->card($s);
        foreach (self::CARD as $k) self::assertSame($cs[$k] ?? null, $cp[$k] ?? null, $k);
    }

    /**
     * Derselbe Fall mit Abschlagsvorschlag: Strom, Vertrag ab 01.10.2025, 30 ct/kWh, Abschlag 40 €, Januar bis April 2026 je
     * 5 kWh am Tag (600 kWh), heute 20.05.2026.
     *   gemessen 180,00 €, geschätzt 01.05. bis 19.05. 28,50 €, Abschläge Januar bis Mai 200,00 €: Saldo 8,50 €
     *   Rest 226 Tage × 1,50 € = 339,00 €, Abschläge Juni bis Dezember 280,00 €: erwartet 67,50 €; Vorschlag 40 + 67,50 ÷ 7 → 50 €
     * Bis dahin ab 01.10.2025: Abschläge 8 × 40 € = 320,00 €, Saldo −111,50 €, erwartet −52,50 €, Vorschlag 33 €.
     */
    public function testARunningContractBeforeTheFirstPeriodSuggestsTheAdvanceOfReadings(): void
    {
        $this->settings->set(['active_utilities' => ['strom'], 'billing_cycle_anchor_strom' => '01-01']);
        $m = $this->meters->create('strom', ['name' => 'Laut Portal', 'capture' => 'period', 'installed_on' => '2026-01-01']);
        $rows = [];
        foreach ([155, 140, 155, 150] as $i => $v) {
            $first = sprintf('2026-%02d-01', $i + 1);
            $rows[] = ['id' => sprintf('p_n_s%02d', $i), 'meter_id' => $m['id'], 'from' => $first, 'to' => date('Y-m-t', (int)strtotime($first)),
                'value' => (float)$v, 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write('strom/periods.json', $rows);
        $this->contracts->create('strom', ['meter_id' => $m['id'], 'provider' => 'Werk Musterstadt', 'start' => '2025-10-01',
            'working_prices' => [['from' => '2025-10-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2025-10-01', 'amount_eur' => 40.0]]]);
        $c = $this->consumption->contractStatus('strom', $this->meters->get('strom', (string)$m['id']), '2026-05-20')['contracts'][0];
        self::assertSame(['2026-01-01', 200.0, 8.5, 67.5, 50.0], [$c['balance_from'], $c['advance_paid'], $c['current_balance'],
            $c['projected_end_balance'], $c['suggested_advance']]);
    }
}
