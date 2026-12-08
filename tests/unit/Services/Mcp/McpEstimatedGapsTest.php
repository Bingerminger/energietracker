<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

/**
 * v3.14.0 (Paket Z, W2-12) — KI: Die Lücken zwischen Zeiträumen, die der Saldo schätzt, stehen im Stand eines Vertrags
 * (`status.estimated_gaps`, additiv) wie am Vertragsstatus: erster und letzter Tag (einschließlich), Tage, Arbeitskosten als
 * Betrag mit Herkunft „geschätzt“. Das `outputSchema` von `get_contracts` und `get_overview` kennt das Feld (callTool prüft es).
 *
 * Erfunden wie EstimatedGapsTest: Fernwärme, Zeiträume als ganze Monate 2026, April fehlt (Mittel 11 kWh am Tag), 10 ct/kWh,
 * Abschlag 30 €, heute 20.11.2026: Lücke 30 Tage × 11 kWh × 0,10 € = 33,00 €.
 */
final class McpEstimatedGapsTest extends McpHouseholdTestCase
{
    private const STAND = '2026-11-20';

    /** @param list<int|null> $months kWh je Monat 2026, null = fehlt */
    private function home(array $months): void
    {
        $this->meters('fernwaerme', ['m_fw' => 'Laut Portal'], ['m_fw' => ['capture' => 'period']]);
        $this->settings->set(['billing_cycle_anchor_fernwaerme' => '01-01', 'weather_auto_fill' => false]);
        $rows = [];
        foreach ($months as $i => $v) {
            if ($v === null) continue;
            $first = sprintf('2026-%02d-01', $i + 1);
            $rows[] = ['id' => sprintf('p_fw_%03d', $i + 1), 'meter_id' => 'm_fw', 'from' => $first, 'to' => date('Y-m-t', (int)strtotime($first)),
                'value' => (float)$v, 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write('fernwaerme/periods.json', $rows);
        $this->contracts->create('fernwaerme', ['meter_id' => 'm_fw', 'provider' => 'Werk Musterstadt', 'start' => '2026-01-01', 'auto_renews' => true,
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]], 'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 30.0]]]);
    }

    /** @return array<string,mixed> Stand des einen Vertrags */
    private function contractState(): array
    {
        $out = $this->tool('get_contracts', ['utility' => 'fernwaerme'], self::STAND);
        $this->assertEveryNumberHasProvenance($out, self::EXEMPT);
        return $out['targets'][0]['contracts'][0]['status'];
    }

    public function testTheGapStandsInTheStatusAsAnEstimatedAmount(): void
    {
        $this->home([620, 560, 465, null, 310, 150, 155, 155, 240, 341]);
        $s = $this->contractState();
        self::assertSame([['from' => '2026-04-01', 'until' => '2026-04-30', 'days' => 30,
            'energy_cost' => ['value' => 33.0, 'unit' => 'EUR', 'basis' => 'estimated']]], $s['estimated_gaps']);
        self::assertSame(23.5, $s['balance_today']['value'], 'der Saldo bleibt');
        // dieselbe Zeile in der Übersicht (gleiches Schema des Stands)
        $ov = $this->tool('get_overview', ['utility' => 'fernwaerme'], self::STAND);
        self::assertSame($s['estimated_gaps'], $ov['meters'][0]['contract']['status']['estimated_gaps']);
    }

    public function testWithoutAGapTheFieldIsMissing(): void
    {
        $this->home([620, 560, 465, 360, 310, 150, 155, 155, 240, 341]);
        self::assertArrayNotHasKey('estimated_gaps', $this->contractState());
    }
}
