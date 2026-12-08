<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

/**
 * v3.14.0 (Paket D3, E20) — die KI erfährt, wenn einer Gruppe in einem Monat ein Mitglied fehlt: `members_missing` mit
 * den Kennungen an der Monatszeile, am Jahr und an der Summe (additiv). Menge, Herkunft und Anteil „gemessen“ bleiben,
 * wie sie waren. Dazu nennt `get_forecast` den Hinweis `member_no_forecast`.
 *
 * Am Testhaushalt mit eigener Physik (tests/fixtures/edge-household): Haus B misst HT bis zum 30.10.2026, NT nur bis zum
 * 28.09.2026. Der Oktober der Gruppe ist darum ohne NT, und NT hat mit fünf Monaten keine eigene Prognose.
 */
final class McpGroupMembersMissingTest extends McpReadTestCase
{
    public function testTheMonthYearAndTotalNameTheMissingRegister(): void
    {
        $this->edge();
        $ctx = $this->context('mcp', self::EDGE_TODAY);
        $rows = $this->consumption->atDate(self::EDGE_TODAY, fn() => array_column(
            $this->consumption->forMeter('strom', (array)$this->meters->groupTarget('strom', 'g_b_dt')), null, 'ym'));
        self::assertSame(['m_b_nt'], $rows['2026-10']['members_missing'] ?? null, 'Voraussetzung: der Oktober ohne NT');

        $month = $this->callTool('get_consumption', ['utility' => 'strom', 'meter' => 'g_b_dt'], $ctx);
        foreach ($month['rows'] as $r) {
            if ($r['period'] === '2026-10') {
                self::assertSame(['m_b_nt'], $r['members_missing'] ?? null);
            } else {
                self::assertArrayNotHasKey('members_missing', $r, $r['period']);
            }
            self::assertEqualsWithDelta((float)$rows[$r['period']]['kwh'], (float)$r['value'], 0.001, "{$r['period']}: dieselbe Menge wie die Zeile");
        }
        self::assertSame(['m_b_nt'], $month['total']['members_missing'] ?? null, 'die Summe ist unvollständig');

        $year = $this->callTool('get_consumption', ['utility' => 'strom', 'meter' => 'g_b_dt', 'granularity' => 'year'], $ctx);
        self::assertSame(['m_b_nt'], array_column($year['rows'], null, 'period')['2026']['members_missing'] ?? null);

        $fc = $this->callTool('get_forecast', ['utility' => 'strom', 'meter' => 'g_b_dt'], $ctx);
        self::assertContains('member_no_forecast', $fc['warnings']);
    }

    /** Eine Gruppe ohne fehlendes Mitglied: kein Feld, in keiner Zeile und nicht an der Summe. */
    public function testACompleteGroupHasNoMarker(): void
    {
        $this->edge();
        $ctx = $this->context('mcp', '2026-10-01');
        // am 01.10. sind HT und NT bis September gelesen: die Gruppe ist in jedem Monat vollständig
        $month = $this->callTool('get_consumption', ['utility' => 'strom', 'meter' => 'g_b_dt', 'to' => '2026-09'], $ctx);
        self::assertNotSame([], $month['rows']);
        foreach ($month['rows'] as $r) self::assertArrayNotHasKey('members_missing', $r, $r['period']);
        self::assertArrayNotHasKey('members_missing', $month['total']);
    }
}
