<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (E76 R6) — Vermerk „ausgeglichen am …“ an einem beendeten Vertrag, den eine Rück- oder Nachzahlung von Hand
 * ausgleicht. Seit #114 (E74 F4) zählen Rück- und Nachzahlungen im Saldo nie; die Karte zeigt das Ergebnis wie das
 * Abrechnungsjahr. Wer die Schlussrechnung nicht erfasst, sondern ihr Ergebnis als Zahlung eingetragen hat, sieht neben der
 * Zahl den Vermerk (`settled_by_hand`). Die Zahl bleibt.
 *
 * Erfundener Haushalt wie SwitchBalanceByHandTest: Strom, 10 kWh am Tag, Ablesung am Monatsersten ab 01.01.2025,
 * 30 ct/kWh, Grundpreis 12 €/Monat; heute 15.10.2026. Vertrag „Alt“ 2025, Folgevertrag ab 01.01.2026.
 * Von Hand: 365 × 10 × 0,30 = 1.095,00 € + 12 × 12 = 144,00 € = 1.239,00 €. Abschlag 130 €: 1.560,00 € bezahlt, −321,00 €
 * (Guthaben, Rückzahlung erwartet). Abschlag 90 €: 1.080,00 € bezahlt, +159,00 € (Nachzahlung).
 */
#[CoversClass(ConsumptionService::class)]
final class SettledByHandNoteTest extends McpHouseholdTestCase
{
    private const STAND = '2026-10-15';

    /** Zähler, Stände und die beiden Verträge; `$payments` am alten Vertrag. */
    private function byHandHome(float $advance, array $payments = []): void
    {
        $this->meters('strom', ['m_hand' => 'Wohnung']);
        $rows = [];
        for ($d = '2025-01-01'; $d <= '2026-10-01'; $d = date('Y-m-d', (int)strtotime("$d +1 month"))) {
            $rows[] = [$d, 10.0 * (int)round((strtotime("$d 12:00") - strtotime('2025-01-01 12:00')) / 86400)];
        }
        $this->counters('strom', ['m_hand' => $rows]);
        $this->store->write('strom/contracts.json', []);
        foreach ([['Alt', '2025-01-01', '2025-12-31', $payments], ['Neu', '2026-01-01', null, []]] as [$p, $s, $e, $sp]) {
            $this->contracts->create('strom', ['meter_id' => 'm_hand', 'provider' => $p, 'start' => $s] + ($e ? ['end' => $e] : []) + [
                'working_prices' => [['from' => $s, 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => $s, 'eur_per_month' => 12.0]],
                'advance_payments' => [['from' => $s, 'amount_eur' => $advance]]] + ($sp ? ['special_payments' => $sp] : []));
        }
    }

    /** @return array<string,mixed> Zeile des Vertrags im Vertragsstatus */
    private function statusOf(string $provider): array
    {
        $rows = $this->consumption->contractStatus('strom', $this->meters->get('strom', 'm_hand'), self::STAND)['contracts'];
        return array_column($rows, null, 'provider')[$provider];
    }

    /** KI (Frühere Verträge eingeschlossen): Status des Vertrags. */
    private function kiOf(string $start): array
    {
        $out = $this->tool('get_contracts', ['utility' => 'strom', 'include_past' => true], self::STAND);
        foreach ($out['targets'] as $t) foreach ($t['contracts'] as $x) {
            if (($x['start'] ?? '') === $start) return $x['status'];
        }
        self::fail("KI kennt den Vertrag ab $start nicht");
    }

    private static function payment(string $date, string $kind, float $amount): array
    {
        return ['date' => $date, 'kind' => $kind, 'amount_eur' => $amount];
    }

    /**
     * Ganz ausgeglichen, beide Vorzeichen, auch in zwei Zahlungen (Tag der letzten).
     *
     * @return array<string, array{float, list<array<string,mixed>>, float, string, string}>
     */
    public static function full(): array
    {
        return [
            'Rückzahlung 321,00 € bei Guthaben' => [130.0, [self::payment('2026-02-10', 'rueckzahlung_ohne', 321.0)], -321.0, 'refund', '2026-02-10'],
            'Nachzahlung 159,00 € bei Nachzahlung' => [90.0, [self::payment('2026-03-02', 'nachzahlung_mit', 159.0)], 159.0, 'surcharge', '2026-03-02'],
            'zwei Rückzahlungen 300,00 € + 21,00 €' => [130.0, [self::payment('2026-03-20', 'rueckzahlung_ohne', 21.0),
                self::payment('2026-02-10', 'rueckzahlung_mit', 300.0)], -321.0, 'refund', '2026-03-20'],
        ];
    }

    #[DataProvider('full')]
    public function testAPaymentOfTheResultIsNotedAndTheNumberStays(float $advance, array $payments, float $balance, string $kind, string $date): void
    {
        $this->byHandHome($advance, $payments);
        $r = $this->statusOf('Alt');
        self::assertSame($balance, $r['current_balance'], 'die Zahl bleibt wie im Abrechnungsjahr');
        self::assertSame($balance, $r['projected_end_balance']);
        self::assertSame($balance < 0 ? 'refund' : 'surcharge', $r['verdict']);
        self::assertSame(['date' => $date, 'kind' => $kind, 'amount' => abs($balance), 'of' => abs($balance), 'full' => true], $r['settled_by_hand'] ?? null);
        self::assertArrayNotHasKey('settled_until', $r);
        // die KI liest den Vermerk mit
        $ki = $this->kiOf('2025-01-01');
        self::assertSame([$date, $kind, true], [$ki['settled_by_hand']['date'] ?? null, $ki['settled_by_hand']['kind'] ?? null, $ki['settled_by_hand']['full'] ?? null]);
        self::assertEqualsWithDelta(abs($balance), (float)$ki['settled_by_hand']['amount']['value'], 0.001);
        self::assertEqualsWithDelta(abs($balance), (float)$ki['settled_by_hand']['of']['value'], 0.001);
        self::assertEqualsWithDelta($balance, (float)$ki['balance_today']['value'], 0.005, 'KI: die Zahl bleibt');
    }

    /**
     * Teilweise: weniger oder mehr als das Ergebnis, auch um einen Cent. Die Zahl bleibt.
     *
     * @return array<string, array{float, float}>
     */
    public static function partial(): array
    {
        return [
            '50,00 € von 321,00 €' => [50.0, 321.0],
            '320,99 € von 321,00 €' => [320.99, 321.0],
            '400,00 € von 321,00 €' => [400.0, 321.0],
        ];
    }

    #[DataProvider('partial')]
    public function testAnotherAmountIsNotedAsPartial(float $amount, float $of): void
    {
        $this->byHandHome(130.0, [self::payment('2026-02-10', 'rueckzahlung_ohne', $amount)]);
        $r = $this->statusOf('Alt');
        self::assertSame(-321.0, $r['current_balance']);
        self::assertSame(['date' => '2026-02-10', 'kind' => 'refund', 'amount' => $amount, 'of' => $of, 'full' => false], $r['settled_by_hand'] ?? null);
        self::assertFalse($this->kiOf('2025-01-01')['settled_by_hand']['full']);
    }

    /**
     * Kein Vermerk: Zahlung mit dem anderen Vorzeichen, Zahlung vor dem Ende, laufender Vertrag.
     *
     * @return array<string, array{float, list<array<string,mixed>>, string}>
     */
    public static function none(): array
    {
        return [
            'Nachzahlung bei Guthaben' => [130.0, [self::payment('2026-02-10', 'nachzahlung_ohne', 321.0)], 'Alt'],
            'Rückzahlung bei Nachzahlung' => [90.0, [self::payment('2026-02-10', 'rueckzahlung_ohne', 159.0)], 'Alt'],
            'Rückzahlung in der Laufzeit' => [130.0, [self::payment('2025-06-15', 'rueckzahlung_ohne', 321.0)], 'Alt'],
            'Rückzahlung am letzten Tag' => [130.0, [self::payment('2025-12-31', 'rueckzahlung_ohne', 321.0)], 'Alt'],
            'zusätzliche Abschlagszahlung nach dem Ende' => [130.0, [self::payment('2026-02-10', 'abschlagszahlung', 321.0)], 'Alt'],
            'laufender Vertrag' => [130.0, [self::payment('2026-02-10', 'rueckzahlung_ohne', 321.0)], 'Neu'],
        ];
    }

    #[DataProvider('none')]
    public function testNoNoteWithoutAMatchingPaymentAfterTheEnd(float $advance, array $payments, string $provider): void
    {
        $this->byHandHome($advance, $payments);
        self::assertArrayNotHasKey('settled_by_hand', $this->statusOf($provider));
        if ($provider === 'Alt') self::assertArrayNotHasKey('settled_by_hand', $this->kiOf('2025-01-01'));
    }

    /** Erfasste und gebuchte Schlussrechnung: abgerechnet (0,00 €, `settled_until`) wie bisher, kein Vermerk daneben. */
    public function testABookedFinalBillSettlesWithoutTheNote(): void
    {
        $this->byHandHome(130.0, [self::payment('2026-02-10', 'rueckzahlung_ohne', 321.0)]);
        $alt = array_values(array_filter($this->contracts->list('strom', 'm_hand'), fn($c) => $c['provider'] === 'Alt'))[0];
        $bills = $this->svc(BillService::class);
        $b = $bills->create('strom', ['meter_id' => 'm_hand', 'contract_id' => (string)$alt['id'], 'kind' => 'final', 'period_from' => '2025-01-01',
            'period_to' => '2025-12-31', 'issued_on' => '2026-02-01', 'invoice' => ['result_eur' => -321.0]]);
        $bills->book('strom', (string)$b['id']);
        $r = $this->statusOf('Alt');
        self::assertSame('2025-12-31', $r['settled_until'] ?? null);
        self::assertArrayNotHasKey('settled_by_hand', $r);
    }

    /**
     * Die Zahlung einer erfassten Rechnung (gebucht, Halbjahr 2025, Guthaben 100,00 €, erhalten nach dem Ende) gleicht diese
     * Rechnung aus, nicht das Ergebnis danach: kein Vermerk, obwohl eine Rückzahlung nach dem Ende im Vertrag steht.
     */
    public function testThePaymentOfACapturedBillIsNoNote(): void
    {
        $this->byHandHome(130.0);
        $alt = array_values(array_filter($this->contracts->list('strom', 'm_hand'), fn($c) => $c['provider'] === 'Alt'))[0];
        $bills = $this->svc(BillService::class);
        $b = $bills->create('strom', ['meter_id' => 'm_hand', 'contract_id' => (string)$alt['id'], 'kind' => 'interim', 'period_from' => '2025-01-01',
            'period_to' => '2025-06-30', 'issued_on' => '2026-02-01', 'invoice' => ['result_eur' => -100.0]]);
        $bills->book('strom', (string)$b['id']);
        $stored = array_values(array_filter($this->contracts->list('strom', 'm_hand'), fn($c) => $c['provider'] === 'Alt'))[0];
        $after = array_filter((array)($stored['special_payments'] ?? []), fn($sp) => str_starts_with((string)$sp['kind'], 'rueckzahlung') && $sp['date'] > '2025-12-31');
        self::assertNotEmpty($after, 'Voraussetzung: die Buchung legt eine Rückzahlung nach dem Ende an');
        $r = $this->statusOf('Alt');
        self::assertArrayNotHasKey('settled_until', $r, 'die Rechnung deckt das Ende nicht');
        self::assertLessThan(0.0, (float)$r['current_balance']);
        self::assertArrayNotHasKey('settled_by_hand', $r);
    }

    /**
     * Ohne Abrechnungsjahr (Zähler mit Verbrauch je Zeitraum, L-T1 F1) zählen Rück- und Nachzahlungen im Saldo weiter: Die
     * Rückzahlung von 50,00 € steckt schon in der Zahl, ein Vermerk daneben wäre doppelt.
     */
    public function testWithoutABillingYearThePaymentCountsAndNoNote(): void
    {
        $this->meters('strom', ['m_portal' => 'Laut Portal'], ['m_portal' => ['capture' => 'period']]);
        $rows = [];
        for ($d = new \DateTimeImmutable('2025-01-01'), $i = 0; $d->format('Y-m-d') <= '2025-12-01'; $d = $d->modify('first day of next month'), $i++) {
            $rows[] = ['id' => sprintf('p_a4_%02d', $i), 'meter_id' => 'm_portal', 'from' => $d->format('Y-m-d'), 'to' => $d->format('Y-m-t'),
                'value' => 10.0 * (int)$d->format('t'), 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write('strom/periods.json', $rows);
        $this->counters('strom', []);
        $this->store->write('strom/contracts.json', []);
        foreach ([['Alt', '2025-01-01', '2025-12-31', [self::payment('2026-02-10', 'rueckzahlung_ohne', 50.0)]], ['Neu', '2026-01-01', null, []]] as [$p, $s, $e, $sp]) {
            $this->contracts->create('strom', ['meter_id' => 'm_portal', 'provider' => $p, 'start' => $s] + ($e ? ['end' => $e] : []) + [
                'working_prices' => [['from' => $s, 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => $s, 'eur_per_month' => 12.0]],
                'advance_payments' => [['from' => $s, 'amount_eur' => 130.0]]] + ($sp ? ['special_payments' => $sp] : []));
        }
        $rows = $this->consumption->contractStatus('strom', $this->meters->get('strom', 'm_portal'), self::STAND)['contracts'];
        $r = array_column($rows, null, 'provider')['Alt'];
        self::assertSame(-271.0, $r['current_balance'], 'die Rückzahlung zählt im Saldo (−321,00 + 50,00)');
        self::assertArrayNotHasKey('settled_by_hand', $r);
    }

    /** Doku-Behauptung: die Regel steht in der API-Referenz (DE und EN) mit Verweis auf diesen Test. */
    public function testTheApiReferenceStatesTheRule(): void
    {
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $doc) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $doc);
            self::assertSame(1, preg_match('/doc-claim: settled-by-hand \(SettledByHandNoteTest\)[\s\S]*?settled_by_hand[\s\S]*?\/doc-claim/', $text), $doc);
        }
    }
}
