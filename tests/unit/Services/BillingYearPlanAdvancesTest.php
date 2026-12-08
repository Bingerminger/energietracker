<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket D2, Bau-5, Entscheidung W2-2) — Das Abrechnungsjahr zählt die Abschläge über dieselben Tage wie Grundpreis
 * und Menge. Monate dieser Spanne ohne Monatszeile, etwa vor der ersten Ablesung in einer erfassten Rechnung, die früher
 * beginnt, zählen die Abschläge aus dem Plan, mit derselben Hilfe wie „Rechnung prüfen“ (BillService::planAdvances). Bis
 * v3.13 fehlten sie: Die Periode zählte dort Grundpreis, aber keinen Abschlag. „Rechnung prüfen“ bleibt beim ganzen Zeitraum
 * der Rechnung.
 *
 * Erfunden, von Hand: Strom, Vertrag ab 01.01.2025, 30 ct/kWh, 10 € Grundpreis, 50 € Abschlag im Monat; Ablesungen an jedem
 * Monatsersten vom 01.03. bis 01.10.2025, je 100 kWh. Jahresrechnung 01.01. bis 31.12.2025. Heute 13.11.2026.
 *   Abrechnungsjahr 2025 (aus der Rechnung, gerechnet bis zur letzten Ablesung: 01.01. bis 30.09.)
 *     Grundpreis  Januar bis September 9 × 10 €                                  =  90,00 €
 *     Abschläge   Januar und Februar aus dem Plan 2 × 50 € + März bis September   = 450,00 €   (bis v3.13: 350,00 €)
 *   „Rechnung prüfen“ (ganzer Zeitraum): 12 × 50 € = 600,00 € Abschläge, 120,00 € Grundpreis (unverändert)
 */
#[CoversClass(BillingPeriodService::class)]
#[CoversClass(BillService::class)]
final class BillingYearPlanAdvancesTest extends McpHouseholdTestCase
{
    private const STAND = '2026-11-13';

    /** @param array<string,mixed> $advance */
    private function home(array $advance = ['amount_eur' => 50.0]): array
    {
        $this->meters('strom', ['m_b' => 'Wohnung']);
        $this->counters('strom', ['m_b' => self::monthly('2025-03', '2025-10', 100.0)]);
        $this->contracts->create('strom', ['meter_id' => 'm_b', 'provider' => 'Stadtwerke Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2025-01-01'] + $advance]]);
        return $this->meters->get('strom', 'm_b');
    }

    private function bill(string $meterId, string $from = '2025-01-01', string $to = '2025-12-31'): array
    {
        return $this->svc(BillService::class)->create('strom', ['meter_id' => $meterId, 'period_from' => $from, 'period_to' => $to, 'issued_on' => '2026-01-20',
            'invoice' => ['energy_kwh' => 700.0, 'amount_eur' => 330.0, 'advances_paid_eur' => 600.0]]);
    }

    /** @return array<string,mixed> die Periode, die an `$from` beginnt */
    private function period(array $target, string $from, bool $months = false): array
    {
        $p = array_column($this->svc(BillingPeriodService::class)->forTarget('strom', $target, $months, self::STAND)['periods'], null, 'from');
        self::assertArrayHasKey($from, $p, 'Perioden: ' . implode(', ', array_keys($p)));
        return $p[$from];
    }

    public function testTheAdvancesCountOverTheSameDaysAsTheBasePrice(): void
    {
        $m = $this->home();
        $this->bill('m_b');
        $p = $this->period($m, '2025-01-01', true);
        self::assertSame(['bill', '2025-09-30'], [$p['source'], $p['as_of']], 'Periode aus der Rechnung, gerechnet bis zur letzten Ablesung');
        self::assertSame(90.0, (float)$p['fixed_cost'], 'Grundpreis Januar bis September');
        self::assertSame(450.0, (float)$p['advances'], 'Abschläge über dieselben Tage (bis v3.13: 350 €; bis zum Ende der Periode wären es 600 €)');
        self::assertSame(round((float)$p['cost'] - 450.0, 2), (float)$p['balance'], 'der Saldo der Periode zählt sie');
        // die Monate der Periode: Januar und Februar mit Abschlag und Grundpreis, September der letzte
        $months = array_column($p['months'], null, 'ym');
        self::assertSame([50.0, 10.0], [(float)$months['2025-01']['advance_eur'], (float)$months['2025-01']['base_price_eur']], 'Januar');
        self::assertSame([50.0, 10.0], [(float)$months['2025-02']['advance_eur'], (float)$months['2025-02']['base_price_eur']], 'Februar');
        self::assertSame('2025-09', array_key_last($months), 'Abschläge und Grundpreis enden am selben Tag');
        self::assertSame((float)$p['advances'], round(array_sum(array_map('floatval', array_column($p['months'], 'advance_eur'))), 2), 'Monate = Periode');
    }

    /** „Rechnung prüfen“ zählt weiter den ganzen Zeitraum der Rechnung (D1, W2-2): 600 € Abschläge, 120 € Grundpreis. */
    public function testCheckABillKeepsTheWholePeriodOfTheBill(): void
    {
        $this->home();
        $b = $this->bill('m_b');
        $c = $this->svc(BillService::class)->compare('strom', (string)$b['id']);
        self::assertSame([600.0, 120.0], [(float)$c['ours']['advances'], (float)$c['ours']['fixed_cost']]);
    }

    /** Ohne Rechnung beginnt die Periode an der ersten Ablesung: Jeder Monat hat eine Zeile, alles bleibt (350 €, 70 €). */
    public function testWithoutABillEveryMonthHasARowAndNothingChanges(): void
    {
        $m = $this->home();
        $p = $this->period($m, '2025-03-01');
        self::assertSame([350.0, 70.0], [(float)$p['advances'], (float)$p['fixed_cost']]);
    }

    /** Rechnung ab 10.02.2025: Februar 50 € × 19/28 + März bis September 7 × 50 € = 383,93 €; Grundpreis 10 € × 19/28 + 70 € = 76,79 €. */
    public function testABillStartingMidMonthCountsThePartOfTheMonth(): void
    {
        $m = $this->home();
        $this->bill('m_b', '2025-02-10');
        $p = $this->period($m, '2025-02-10');
        self::assertSame([383.93, 76.79], [(float)$p['advances'], (float)$p['fixed_cost']]);
    }

    /** Alle drei Monate 150 € am 15.01., 15.04., 15.07., 15.10.: bis 30.09. drei Raten, auch die vom 15.01. (bis v3.13: 300 €). */
    public function testRatesWithARhythmCountOnTheirDay(): void
    {
        $m = $this->home(['amount_eur' => 150.0, 'every_months' => 3, 'due_dates' => ['2025-01-15', '2025-04-15', '2025-07-15', '2025-10-15']]);
        $this->bill('m_b');
        self::assertSame(450.0, (float)$this->period($m, '2025-01-01')['advances']);
    }

    /**
     * Gruppe: HT und NT je 50 kWh im Monat ab 01.03.2025, Gruppenvertrag ab 01.01.2025 (50 € Abschlag), Rechnung am HT
     * erfasst. Der Plan zählt den Abschlag des Gruppenvertrags einmal: 450 €, nicht 550 € (bis v3.13: 350 €).
     */
    public function testAGroupContractCountsTheAdvanceOnce(): void
    {
        $meter = fn(string $id, string $name, string $obis) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2024-01-01',
            'active' => true, 'notes' => '', 'obis' => $obis, 'meter_group_id' => 'g_dt',
            'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2024-01-01', 'initial_counter' => 0.0, 'removed_on' => null,
                'final_counter' => null, 'reason' => null]]];
        $this->store->write('strom/meters.json', [$meter('m_ht', 'HT', '1.8.1'), $meter('m_nt', 'NT', '1.8.2')]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2024-01-01']]);
        $this->counters('strom', ['m_ht' => self::monthly('2025-03', '2025-10', 50.0), 'm_nt' => self::monthly('2025-03', '2025-10', 50.0)]);
        $this->contracts->create('strom', ['meter_id' => null, 'meter_group_id' => 'g_dt', 'provider' => 'Stadtwerke Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 50.0]]]);
        $this->bill('m_ht');
        $p = $this->period($this->meters->groupTarget('strom', 'g_dt'), '2025-01-01');
        self::assertSame([450.0, 90.0], [(float)$p['advances'], (float)$p['fixed_cost']]);
    }

    /**
     * Summe der Art: Die Periode beginnt am frühesten Zähler. Zähler 1 ab 01.01.2025 abgelesen (10 € Grundpreis, 50 €
     * Abschlag), Zähler 2 erst ab 01.03.2025 (Vertrag ab 01.01., 8 € Grundpreis, 25 € Abschlag), beide bis Oktober 2026.
     * Der Grundpreis von Zähler 2 zählt schon ab Januar (12 × 10 € + 12 × 8 € = 216 €), jetzt auch seine Abschläge:
     * 12 × 50 € + 12 × 25 € = 900 € (bis v3.13: 850 €, Januar und Februar von Zähler 2 fehlten); Januar 75 € statt 50 €.
     */
    public function testInTheSumOfTheUtilityAMeterReadLaterCountsOverTheSameDaysToo(): void
    {
        $this->meters('strom', ['m_1' => 'Wohnung', 'm_2' => 'Werkstatt']);
        $this->counters('strom', ['m_1' => self::monthly('2025-01', '2026-10', 100.0), 'm_2' => self::monthly('2025-03', '2026-10', 50.0)]);
        foreach ([['m_1', 10.0, 50.0], ['m_2', 8.0, 25.0]] as [$id, $base, $adv]) {
            $this->contracts->create('strom', ['meter_id' => $id, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2025-01-01',
                'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => $base]],
                'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => $adv]]]);
        }
        $p = array_column($this->svc(BillingPeriodService::class)->forUtility('strom', true, self::STAND)['periods'], null, 'from')['2025-01-01'];
        self::assertSame([216.0, 900.0], [(float)$p['fixed_cost'], (float)$p['advances']], 'Grundpreis und Abschläge über dieselben Tage');
        $months = array_column($p['months'], null, 'ym');
        self::assertSame([18.0, 75.0], [(float)$months['2025-01']['base_price_eur'], (float)$months['2025-01']['advance_eur']], 'Januar');
    }

    /** Die API-Referenz (DE und EN) sagt es bei `periods[].advances`. */
    public function testTheApiReferenceStatesTheRule(): void
    {
        $root = dirname(__DIR__, 3);
        $de = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/docs/referenz/api.md"));
        $en = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/docs/en/referenz/api.md"));
        foreach (['Monate der Spanne ohne Monatszeile zählen aus dem Plan, über dieselben Tage wie Grundpreis und Menge',
                  '„Rechnung prüfen“ zählt den ganzen Zeitraum der Rechnung'] as $s) self::assertTrue(str_contains($de, $s), "DE: $s");
        foreach (['months of the span without a monthly row count from the plan, over the same days as standing charge and quantity',
                  '“Check a bill” counts the whole period of the bill'] as $s) self::assertTrue(str_contains($en, $s), "EN: $s");
        // die Anleitung zur Jahresabrechnung sagt dasselbe
        $flat = fn(string $rel) => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$rel"));
        self::assertTrue(str_contains($flat('docs/anleitungen/jahresabrechnung.md'), '**Abschläge über dieselben Tage wie den Grundpreis**'), 'Anleitung DE');
        self::assertTrue(str_contains($flat('docs/en/anleitungen/jahresabrechnung.md'), '**advance payments over the same days as the standing charge**'), 'Anleitung EN');
    }
}
