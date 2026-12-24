<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ContractService;
use Energietracker\Services\MeterService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\SummaryService;

/**
 * v3.15.0 (#128, E99 F1a/F5) — Abschlagsplan der Einspeisung überall gleich: `/api/summary` (Home Assistant) und Jahresbericht
 * lesen denselben Saldo wie die Karte (Vergütung minus Abschläge). Der Bericht nennt ihn in einem Satz, ohne Ampel, ohne Rat
 * zum Abschlag und ohne Verlauf; ohne Plan steht die Einspeisung dort wie bisher nicht.
 */
final class FeedInAdvancePlanReportTest extends McpReadTestCase
{
    private const PV = 'm_pv_einspeisung_main';

    private function row(): array
    {
        $rows = $this->svc(ConsumptionService::class)->contractStatus('pv_einspeisung',
            $this->svc(MeterService::class)->get('pv_einspeisung', self::PV), self::DEMO_TODAY)['contracts'];
        return array_values(array_filter($rows, fn($r) => !empty($r['is_current'])))[0];
    }

    /** @return list<array<string,mixed>> Einträge der Einspeisung unter „Saldo je Vertrag“ */
    private function reportBalances(): array
    {
        $m = $this->svc(ReportModelService::class)->build(2026, ['today' => self::DEMO_TODAY]);
        return array_values(array_filter($m['money']['balances'] ?? [], fn($b) => ($b['utility'] ?? null) === 'pv_einspeisung'));
    }

    private function summaryContract(): array
    {
        $sum = $this->svc(SummaryService::class)->build('pv_einspeisung', null, self::DEMO_TODAY);
        return array_values(array_filter(array_column($sum['meters'] ?? [], 'contract')))[0] ?? [];
    }

    public function testSummaryAndReportReadTheSameBalance(): void
    {
        $this->persona('demo');
        $this->store->write('feed_in_payouts.json', []);
        // das Schaufenster bringt seit 3.15 einen Plan mit (35 € ab 2026): erst ohne
        self::assertCount(1, $this->reportBalances(), 'Schaufenster mit Plan: ein Satz');
        $this->svc(ContractService::class)->update('pv_einspeisung', 'c_pv_eeg_2023', ['advance_payments' => []]);
        self::assertSame([], $this->reportBalances(), 'ohne Plan: keine Einspeisung im Abschnitt (wie bisher)');
        $claim = $this->summaryContract();

        $this->svc(ContractService::class)->update('pv_einspeisung', 'c_pv_eeg_2023', ['advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 40]]]);
        $row = $this->row();
        $c = $this->summaryContract();
        self::assertSame($row['current_balance'], $c['balance'], '/api/summary: der offene Betrag wie die Karte');
        self::assertSame($row['projected_end_balance'], $c['projected_end_balance']);
        self::assertLessThan((float)$claim['projected_end_balance'], (float)$c['projected_end_balance'], 'mit Plan nicht mehr der ganze Anspruch');
        self::assertNull($c['suggested_advance']);
        // „Bereits ausgezahlt“ für Home Assistant wie die Karte (die Abschläge bis heute; additiv, nur mit Plan)
        self::assertSame($row['payouts']['paid_to_date'], $c['payouts_paid_to_date'] ?? null);
        self::assertSame((float)$row['advance_paid'], (float)$c['payouts_paid_to_date']);
        self::assertArrayNotHasKey('payouts_paid_to_date', $claim, 'ohne Plan fehlt das Feld');

        $b = $this->reportBalances();
        self::assertCount(1, $b);
        self::assertSame([true, null, null, [], null], [$b[0]['feed_in'], $b[0]['advance_text'], $b[0]['suggested_advance'], $b[0]['path'], $b[0]['explainer']]);
        self::assertEqualsWithDelta((float)$row['projected_end_balance'], $b[0]['projected_end_balance'], 0.005);
        $v = (float)$row['projected_end_balance'];
        self::assertMatchesRegularExpression($v >= 1 ? '/zu niedrig, .* kommen dazu\./u' : ($v <= -1 ? '/zu hoch, .* fordert der Netzbetreiber zurück\./u' : '/gleichen sich aus/u'), $b[0]['text']);
        self::assertStringStartsWith('Zur Abrechnung am 31.12.2026', $b[0]['text']);
        self::assertDoesNotMatchRegularExpression('/Guthaben|Nachzahlung|fehlen/u', $b[0]['text']);

        // ein Abschlag, der viel zu hoch ist: der Netzbetreiber fordert zurück
        $this->svc(ContractService::class)->update('pv_einspeisung', 'c_pv_eeg_2023', ['advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 400]]]);
        self::assertMatchesRegularExpression('/zu hoch, .* fordert der Netzbetreiber zurück\./u', $this->reportBalances()[0]['text']);
    }
}
