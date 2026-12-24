<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\BillingPeriodService;

/**
 * v3.15.0 (#92, Paket a12b, E11) — Das Abrechnungsjahr der Ansicht ist witterungsbereinigt (`heat_adjusted` je Monat der
 * Periode). Die KI-Schnittstelle bleibt lesend und unverändert: Ihre Abrechnungsjahre haben keine Monate und kein
 * `heat_adjusted`, bereinigte Kalendermonate gibt es wie bisher mit `heat_adjusted: true`. Haushalt: der unordentliche
 * (Gas mit Temperaturen).
 */
final class McpBillingYearAdjustedTest extends McpHouseholdTestCase
{
    public function testTheAiReadsAdjustedMonthsButItsBillingYearsStayAsTheyWere(): void
    {
        $this->messy();
        $gas = (array)$this->store->read('gas/readings.json', []);
        $today = (string)end($gas)['date'];
        $meter = $this->meters->list('gas')[0];
        // die Ansicht bekommt bereinigte Periodenmonate …
        $bp = $this->svc(BillingPeriodService::class)->forTarget('gas', $meter, true, $today);
        $adjusted = array_filter(array_merge(...array_map(fn($p) => $p['months'] ?? [], $bp['periods'])), fn($m) => ($m['heat_adjusted'] ?? null) !== null);
        self::assertNotEmpty($adjusted, 'Voraussetzung: das Abrechnungsjahr trägt bereinigte Monate');

        // … die KI: Abrechnungsjahre ohne bereinigten Wert, auch auf Wunsch; Kalendermonate mit
        $args = ['utility' => 'gas', 'meter' => (string)$meter['id'], 'heat_adjusted' => true];
        foreach ([$args, ['utility' => 'gas', 'heat_adjusted' => true]] as $a) {
            $years = $this->tool('get_consumption', $a + ['granularity' => 'billing_period'], $today);
            self::assertNotEmpty($years['rows']);
            foreach ($years['rows'] as $r) {
                self::assertArrayNotHasKey('heat_adjusted', $r, (string)($r['from'] ?? ''));
                self::assertArrayNotHasKey('months', $r);
            }
        }
        $months = $this->tool('get_consumption', $args + ['granularity' => 'month'], $today);
        self::assertNotEmpty(array_filter($months['rows'], fn($r) => ($r['heat_adjusted'] ?? null) !== null), 'Kalendermonate bereinigt wie bisher');
    }
}
