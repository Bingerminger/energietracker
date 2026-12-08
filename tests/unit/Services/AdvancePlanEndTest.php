<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ContractService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — Abschläge nach dem letzten genannten Termin. Decken die Termine eines Plans kein ganzes Jahr (der erste Plan
 * nach einem Einzug), schreibt die App die Raten im Takt des Plans fort und markiert sie als „angenommen“; am Vertrag, an
 * der Saldo-Karte und in „Zu tun“ steht „Abschlagsplan endet am …“. Ein Jahresplan bleibt wie bisher (danach jährlich zu
 * denselben Tagen), ein Plan mit elf Terminen bekommt keinen zwölften. Dazu genannte Termine ohne Rhythmus (etwa vier im
 * Jahr, einer am Wochenende verschoben): Der Betrag gilt je Termin, die Werkstatt verschiebt ihn je Rate.
 *
 * Erfundener Haushalt: Einzug am 10.07.2026, Strom 100 kWh je Monat, 30 ct/kWh, 10 € Grundpreis, Abrechnungsjahr ab
 * 01.01. Plan der Einzugsrechnung: 60 € am 15.07., 15.08., 15.09., 15.10. und 15.11.2026. Alle Erwartungen mit der Hand
 * gerechnet, im Kommentar daneben.
 */
#[CoversClass(ContractService::class)]
final class AdvancePlanEndTest extends ServiceTestCase
{
    use ReportFixture;

    private const DATES = ['2026-07-15', '2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15'];
    private string $meterId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->setMeterDevices('strom', [['id' => 'd_e1', 'serial' => null, 'installed_on' => '2026-07-10',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->settings->set(['billing_cycle_anchor_strom' => '01-01']);
        // Einzug am 10.07., dann am Monatsersten bis 01.03.2027, je 100 kWh
        $rows = [['date' => '2026-07-10', 'counter' => 0.0, 'device_id' => 'd_e1']];
        for ($i = 1; $i <= 8; $i++) {
            $rows[] = ['date' => date('Y-m-d', (int)strtotime("2026-07-01 +$i months")), 'counter' => 100.0 * $i, 'device_id' => 'd_e1'];
        }
        $this->setReadings('strom', $this->meterId, $rows);
    }

    /** @param list<array<string,mixed>> $plan */
    private function contract(array $plan, array $extra = []): array
    {
        return $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2026-07-10',
            'working_prices' => [['from' => '2026-07-10', 'ct_per_kwh' => 30.0]],
            'base_prices' => [['from' => '2026-07-10', 'eur_per_month' => 10.0]],
            'advance_payments' => $plan] + $extra);
    }

    private function card(string $today): array
    {
        return $this->consumption->contractStatus('strom', $this->meters->get('strom', $this->meterId), $today)['contracts'][0];
    }

    private function agenda(): AgendaService
    {
        $deliveries = new DeliveryService($this->store, $this->meters, $this->i18n);
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n), $deliveries, $this->i18n);
        return new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n,
            new TenancyService($this->store, $this->meters, $this->i18n));
    }

    /** @return list<array<string,mixed>> */
    private function planEndEvents(string $today): array
    {
        return array_values(array_filter($this->agenda()->events(90, $today), fn($e) => $e['kind'] === 'advance_plan_end'));
    }

    // ── Die Regel ─────────────────────────────────────────────────────────

    public function testAShortPlanGoesOnAtItsPaceAndTheRatesAfterItAreAssumed(): void
    {
        $plan = [['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => self::DATES]];
        $rates = ContractService::installments($plan, '2026-07-01', '2027-08-01');
        // fünf genannte Termine, danach monatlich am 15.: 15.12.2026 bis 15.07.2027 = acht angenommene Raten
        self::assertSame([...self::DATES, '2026-12-15', '2027-01-15', '2027-02-15', '2027-03-15', '2027-04-15', '2027-05-15', '2027-06-15', '2027-07-15'],
            array_column($rates, 'date'));
        foreach ($rates as $r) {
            self::assertSame(60.0, $r['amount_eur']);
            self::assertSame($r['date'] > '2026-11-15', !empty($r['assumed']), $r['date'] . ': angenommen genau nach dem letzten Termin');
        }
        self::assertArrayNotHasKey('assumed', $rates[0], 'eine genannte Rate trägt kein Kennzeichen (auch nicht false)');
        self::assertSame(['every' => 1, 'end' => '2026-11-15', 'day' => 15], ContractService::shortPlan($plan[0]));
        self::assertSame(['end' => '2026-11-15', 'assumed_from' => '2026-12-15'], ContractService::planEnd($plan));
        // ein neuer Plan (aus der Rechnung) beendet die Annahme ganz: dazwischen gilt wie bisher nur, was genannt ist
        $next = [...$plan, ['from' => '2027-02-01', 'amount_eur' => 70.0]];
        $rates = ContractService::installments($next, '2026-07-01', '2027-08-01');
        self::assertSame(self::DATES, array_column($rates, 'date'));
        self::assertSame([], array_filter($rates, fn($r) => array_key_exists('assumed', $r)));
        self::assertNull(ContractService::planEnd($next));
    }

    public function testThePaidAdvancesOfABillGetNoAssumedRate(): void
    {
        // Posteingang (InvoicePrices::paidPlan): die laut Einzugsrechnung 10.07. bis 31.12. gezahlten Abschläge als Zeile mit
        // ihren Terminen, danach 0 € ab dem Tag nach dem Zeitraum. Im abgerechneten Zeitraum zählen genau die vier
        // gezahlten Raten, kein angenommener 15.12.
        $paid = [['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => ['2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15']],
                 ['from' => '2027-01-01', 'amount_eur' => 0.0]];
        self::assertSame(['2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15'],
            array_column(ContractService::installments($paid, '2026-07-01', '2027-01-01'), 'date'));
        self::assertNull(ContractService::planEnd($paid));
        // ebenso mit dem neuen Plan ab dem Tag nach dem Zeitraum statt der 0-€-Zeile
        $paid[1] = ['from' => '2027-01-01', 'amount_eur' => 70.0];
        self::assertSame(4, count(ContractService::installments($paid, '2026-07-01', '2027-01-01')));
    }

    public function testElevenMonthlyDatesAndOtherYearlyPlansStayAsBefore(): void
    {
        // elf Termine (Februar bis Dezember): die Rechnung kommt im Januar, danach jährlich dieselben Tage, kein 15.01.
        $eleven = array_map(fn($m) => sprintf('2026-%02d-15', $m), range(2, 12));
        $plan = [['from' => '2026-02-01', 'amount_eur' => 80.0, 'due_dates' => $eleven]];
        $rates = ContractService::installments($plan, '2026-01-01', '2028-01-01');
        self::assertSame([...$eleven, ...array_map(fn($m) => sprintf('2027-%02d-15', $m), range(2, 12))], array_column($rates, 'date'));
        self::assertSame([], array_filter($rates, fn($r) => array_key_exists('assumed', $r)), 'kein Kennzeichen am Jahresplan');
        self::assertNull(ContractService::planEnd($plan));
        // Jahrespläne: zwölf monatliche, zehn (Februar bis November), fünf zweimonatliche (die sechste Rate ist die
        // Rechnung), vier vierteljährliche
        foreach ([array_map(fn($m) => sprintf('2026-%02d-01', $m), range(1, 12)), array_map(fn($m) => sprintf('2026-%02d-15', $m), range(2, 11)),
                  ['2026-05-15', '2026-07-15', '2026-09-15', '2026-11-15', '2027-01-15'],
                  ['2026-02-15', '2026-05-15', '2026-08-15', '2026-11-15']] as $dates) {
            self::assertNull(ContractService::shortPlan(['from' => $dates[0], 'amount_eur' => 1.0, 'due_dates' => $dates]), implode(',', $dates));
        }
        // kurz: neun monatliche, vier zweimonatliche, drei vierteljährliche
        foreach ([[array_map(fn($m) => sprintf('2026-%02d-15', $m), range(4, 12)), 1], [['2026-05-15', '2026-07-15', '2026-09-15', '2026-11-15'], 2],
                  [['2026-05-15', '2026-08-15', '2026-11-15'], 3]] as [$dates, $every]) {
            self::assertSame($every, ContractService::shortPlan(['from' => $dates[0], 'amount_eur' => 1.0, 'due_dates' => $dates])['every'] ?? null, implode(',', $dates));
        }
    }

    /** Dieselben Fälle wie die Oberfläche (shortPlanEvery in advance-rhythm.js, tests/abschlaege.test.mjs). */
    public function testTheRuleMatchesTheSharedCases(): void
    {
        $cases = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/advance-plans.json'), true, 512, JSON_THROW_ON_ERROR)['cases'];
        self::assertGreaterThanOrEqual(10, count($cases));
        foreach ($cases as $c) {
            self::assertSame($c['every'], ContractService::shortPlan(['from' => '2026-01-01', 'amount_eur' => 1.0, 'due_dates' => $c['dates']])['every'] ?? null, $c['name']);
        }
        // die Grenze steht auf beiden Seiten gleich
        self::assertStringContainsString('export const YEAR_PLAN_MONTHS = ' . ContractService::YEAR_PLAN_MONTHS . ';',
            (string)file_get_contents(dirname(__DIR__, 3) . '/public/js/lib/advance-rhythm.js'));
    }

    public function testThePaceNeedsEqualGapsOfOneToThreeMonths(): void
    {
        $short = fn(array $dates): ?array => ContractService::shortPlan(['from' => $dates[0], 'amount_eur' => 50.0, 'due_dates' => $dates]);
        self::assertNull($short(['2026-07-15', '2026-08-15', '2026-10-15']), 'ungleiche Abstände: wie bisher jährlich');
        self::assertNull($short(['2026-07-15', '2026-11-15']), 'vier Monate: kein Takt des Plans');
        self::assertNull($short(['2026-07-15']), 'ein Termin: kein Takt');
        // ein Termin am Wochenende verschoben: Der Takt zählt in Kalendermonaten, weiter am Tag des letzten Termins
        $plan = [['from' => '2026-07-01', 'amount_eur' => 50.0, 'due_dates' => ['2026-07-15', '2026-08-17', '2026-09-15']]];
        self::assertSame(['2026-07-15', '2026-08-17', '2026-09-15', '2026-10-15', '2026-11-15'],
            array_column(ContractService::installments($plan, '2026-07-01', '2026-12-01'), 'date'));
        // ungleiche Abstände: unverändert jährlich (der 15.07.2027 ist der erste Termin danach)
        $odd = [['from' => '2026-07-01', 'amount_eur' => 50.0, 'due_dates' => ['2026-07-15', '2026-08-15', '2026-10-15']]];
        self::assertSame(['2026-07-15', '2026-08-15', '2026-10-15', '2027-07-15'], array_column(ContractService::installments($odd, '2026-07-01', '2027-08-01'), 'date'));
    }

    public function testAMonthEndPlanStaysAtTheMonthEnd(): void
    {
        // vom Monatsersten aus gezählt und geklemmt, nie verkettet: 31.12., 31.01., 28.02.2027, 31.03.
        $plan = [['from' => '2026-07-01', 'amount_eur' => 50.0, 'due_dates' => ['2026-07-31', '2026-08-31', '2026-09-30', '2026-10-31', '2026-11-30']]];
        self::assertSame(['2026-12-31', '2027-01-31', '2027-02-28', '2027-03-31'],
            array_column(ContractService::installments($plan, '2026-12-01', '2027-04-01'), 'date'));
        // zweimonatlich ab dem letzten Termin: 15.11. → 15.01. → 15.03.
        $bi = [['from' => '2026-07-01', 'amount_eur' => 90.0, 'every_months' => 2, 'due_dates' => ['2026-07-15', '2026-09-15', '2026-11-15']]];
        self::assertSame(['2026-07-15', '2026-09-15', '2026-11-15', '2027-01-15', '2027-03-15'],
            array_column(ContractService::installments($bi, '2026-07-01', '2027-04-01'), 'date'));
    }

    public function testASpecialPaymentWithEffectKeepsAYearlyPlanYearly(): void
    {
        // die Zeile einer Sonderzahlung „mit Auswirkung“ erbt die Termine (effectiveAdvanceSchedule): ab Juli nur noch
        // sechs davon, der Plan bleibt aber ein Jahresplan mit elf Terminen. Wie bisher: die Termine ab Juli, ein Jahr
        // später dieselben; nichts angenommen, kein 15.01.2027
        $eleven = array_map(fn($m) => sprintf('2026-%02d-15', $m), range(2, 12));
        $plan = [['from' => '2026-02-01', 'amount_eur' => 80.0, 'due_dates' => $eleven], ['from' => '2026-07-01', 'amount_eur' => 95.0, 'due_dates' => $eleven]];
        $rates = ContractService::installments($plan, '2026-07-01', '2027-08-01');
        self::assertSame(['2026-07-15', '2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15', '2026-12-15', '2027-07-15'], array_column($rates, 'date'));
        self::assertSame([], array_filter($rates, fn($r) => array_key_exists('assumed', $r)));
        self::assertNull(ContractService::planEnd($plan));
        // ein kurzer Plan mit neuem Betrag ab Januar (nach seinem letzten Termin): Die letzte Zeile geht im Takt weiter,
        // mit dem neuen Betrag; die Zeile davor nimmt nichts an (nicht die letzte)
        $short = [['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => self::DATES], ['from' => '2027-01-01', 'amount_eur' => 75.0, 'due_dates' => self::DATES]];
        self::assertSame([['date' => '2027-01-15', 'amount_eur' => 75.0, 'assumed' => true], ['date' => '2027-02-15', 'amount_eur' => 75.0, 'assumed' => true]],
            ContractService::installments($short, '2026-12-01', '2027-03-01'));
        self::assertSame(['end' => '2026-11-15', 'assumed_from' => '2027-01-15'], ContractService::planEnd($short));
    }

    // ── Saldo-Karte, Vertrag, „Zu tun“ ────────────────────────────────────

    public function testTheBalanceCountsTheAssumedRatesAndNamesThePlanEnd(): void
    {
        $c = $this->contract([['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => self::DATES]]);
        $row = $this->card('2027-03-01');
        // Abrechnungsjahr 2027 seit 01.01.: bezahlt 15.01. und 15.02. = 120 €; offen bis 31.12.: 15.03. bis 15.12. = 10 × 60 €
        // (bis v3.13 jährlich: 0 € bezahlt, offen nur 15.07. bis 15.11.2027 = 300 €)
        self::assertSame('2027-01-01', $row['balance_from']);
        self::assertEqualsWithDelta(120.0, (float)$row['advance_paid'], 0.001);
        self::assertEqualsWithDelta(600.0, (float)$row['advance_remaining'], 0.001);
        self::assertSame(['2027-03-15', '2027-04-15', '2027-05-15', '2027-06-15', '2027-07-15', '2027-08-15'], $row['next_advance_dates']);
        self::assertSame(['2026-11-15', '2026-12-15'], [$row['advance_plan_end'], $row['advance_assumed_from']]);
        self::assertSame(1, $row['current_advance_every_months']);
        self::assertArrayNotHasKey('current_advance_dates_per_year', $row, 'monatlich: „im Monat“ bleibt');
        // Monatszeilen: die Rate vom 15.12. ist angenommen, die vom 15.11. genannt (ohne Kennzeichen)
        $months = array_column($this->consumption->atDate('2027-03-01', fn() => $this->consumption->forMeter('strom', $this->meters->get('strom', $this->meterId))), null, 'ym');
        self::assertSame([['date' => '2026-12-15', 'amount_eur' => 60.0, 'assumed' => true, 'contract_id' => (string)$c['id']]], $months['2026-12']['advance_dates']);
        self::assertSame([['date' => '2026-11-15', 'amount_eur' => 60.0, 'contract_id' => (string)$c['id']]], $months['2026-11']['advance_dates']);
        self::assertEqualsWithDelta(60.0, (float)$months['2026-12']['advance_eur'], 0.001);
        // am Vertrag (values_on) dasselbe Ende
        $v = $this->contracts->valuesOn($c, '2027-03-01');
        self::assertSame(['2026-11-15', '2026-12-15'], [$v['advance_plan_end'], $v['advance_assumed_from']]);
        // mit dem neuen Plan aus der Rechnung ist nichts mehr angenommen
        $this->contracts->update('strom', $c['id'], ['advance_payments' => [['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => self::DATES],
            ['from' => '2027-01-15', 'amount_eur' => 70.0]]]);
        $row = $this->card('2027-03-01');
        self::assertArrayNotHasKey('advance_plan_end', $row);
        self::assertArrayNotHasKey('advance_plan_end', $this->contracts->valuesOn($this->contracts->get('strom', $c['id']), '2027-03-01'));
    }

    public function testAContractEndingBeforeTheFirstAssumedRateNamesNoPlanEnd(): void
    {
        $c = $this->contract([['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => self::DATES]], ['end' => '2026-11-30', 'auto_renews' => false]);
        self::assertArrayNotHasKey('advance_plan_end', $this->contracts->valuesOn($c, '2026-10-01'));
        self::assertArrayNotHasKey('advance_plan_end', $this->card('2026-10-01'));
    }

    public function testToDoNamesThePlanEndAfterItsLastDate(): void
    {
        $c = $this->contract([['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => self::DATES]]);
        // vor dem letzten Termin: angekündigt, nicht fällig
        $before = $this->planEndEvents('2026-10-01');
        self::assertCount(1, $before);
        self::assertSame(['2026-11-15', false, 'upcoming'], [$before[0]['date'], $before[0]['due_now'], $before[0]['severity']]);
        // danach fällig, mit Datum und Versorger im Titel, Sprung zu den Verträgen
        $after = $this->planEndEvents('2027-03-01');
        self::assertCount(1, $after);
        self::assertSame(['2026-11-15', true, 'due', 'calendar.event.advancePlanEnd', '#/utility/strom/contracts'],
            [$after[0]['date'], $after[0]['due_now'], $after[0]['severity'], $after[0]['title_key'], $after[0]['href']]);
        self::assertSame(['2026-11-15', '2026-12-15', (string)$c['id']], [$after[0]['ref']['plan_end'], $after[0]['ref']['assumed_from'], $after[0]['ref']['contract_id']]);
        self::assertStringContainsString($this->i18n->date('2026-11-15'), $after[0]['title']);
        self::assertStringContainsString('Stadtwerke Musterstadt', $after[0]['title']);
        self::assertFalse($after[0]['can_mark_done'], 'erledigt aus den Daten: mit dem neuen Plan');
        self::assertContains('advance_plan_end', AgendaService::KINDS, 'die Art steht in der Liste (Schema der KI, Kalender)');
        $this->contracts->update('strom', $c['id'], ['advance_payments' => [['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => self::DATES],
            ['from' => '2027-01-15', 'amount_eur' => 70.0]]]);
        self::assertSame([], $this->planEndEvents('2027-03-01'));
    }

    public function testAYearlyPlanBringsNoNewFieldAndNoToDo(): void
    {
        // elf monatliche Termine von August bis Juni: ein Jahresplan (die Rechnung im Juli)
        $eleven = [...array_map(fn($m) => sprintf('2026-%02d-15', $m), range(8, 12)), ...array_map(fn($m) => sprintf('2027-%02d-15', $m), range(1, 6))];
        $this->contract([['from' => '2026-07-10', 'amount_eur' => 60.0, 'due_dates' => $eleven]]);
        $row = $this->card('2027-03-01');
        self::assertArrayNotHasKey('advance_plan_end', $row);
        self::assertArrayNotHasKey('advance_assumed_from', $row);
        self::assertSame([], $this->planEndEvents('2027-03-01'));
    }

    // ── Genannte Termine ohne Rhythmus: je Termin ─────────────────────────

    public function testDatesWithoutARhythmArePerDateAndTheWorkshopShiftsPerRate(): void
    {
        // vier Termine im Jahr, einer am Wochenende verschoben: kein Rhythmus ableitbar (`every_months` fehlt)
        $dates = ['2026-08-17', '2026-11-16', '2027-02-15', '2027-05-17'];
        $c = $this->contract([['from' => '2026-07-10', 'amount_eur' => 150.0, 'due_dates' => $dates]]);
        self::assertArrayNotHasKey('every_months', $c['advance_payments'][0]);
        self::assertSame(4, ContractService::datesPerYear($c['advance_payments'][0]));
        self::assertNull(ContractService::shortPlan($c['advance_payments'][0]), 'vier vierteljährliche Termine: ein Jahresplan');
        $row = $this->card('2026-10-01');
        self::assertSame([1, 4], [$row['current_advance_every_months'], $row['current_advance_dates_per_year']]);
        self::assertSame(4, $this->contracts->valuesOn($c, '2026-10-01')['advance_dates_per_year']);
        // monatliche Termine und ein Rhythmus brauchen das Feld nicht
        self::assertNull(ContractService::datesPerYear(['due_dates' => array_map(fn($m) => sprintf('2026-%02d-15', $m), range(2, 12))]));
        self::assertNull(ContractService::datesPerYear(['every_months' => 3, 'due_dates' => ['2026-02-15', '2026-05-15']]));
        self::assertNull(ContractService::datesPerYear(['from' => '2026-01-01', 'amount_eur' => 1.0]));
        // ein kurzer Plan alle zwei Monate ohne ableitbaren Rhythmus: sechs Raten im Jahr
        self::assertSame(6, ContractService::datesPerYear(['due_dates' => ['2026-07-15', '2026-09-16', '2026-11-16']]));

        // Werkstatt: 10 € mehr Kosten je Monat verschieben den laufenden Abschlag je Rate um 12 ÷ 4 = 3 Monate = 30 €
        // (bis v3.13 um einen Monat, 10 €)
        $months = array_fill(0, 12, ['advance' => 150.0]);
        $billing = ['source' => 'contract_status', 'current_advance' => 150.0, 'months_left' => 6, 'advance_ongoing' => 140.0,
            'advance_every_months' => 1, 'advance_dates_per_year' => 4, 'scen_end_balance' => 60.0, 'base_end_balance' => 0.0,
            'suggested_advance' => 150.0, 'suggestion_withheld' => null];
        $a = ScenarioService::advance($months, array_fill(0, 12, 100.0), array_fill(0, 12, 110.0), $billing);
        self::assertSame([140.0, 170.0, 1, 4], [$a['base_ongoing'], $a['scen_ongoing'], $a['every_months'], $a['dates_per_year']]);
        $plain = ScenarioService::advance($months, array_fill(0, 12, 100.0), array_fill(0, 12, 110.0), array_diff_key($billing, ['advance_dates_per_year' => 1]));
        self::assertSame(150.0, $plain['scen_ongoing'], 'monatlich: um 10 €');
        self::assertArrayNotHasKey('dates_per_year', $plain);

        // die ganze Werkstatt: die Raten je Jahr kommen aus dem Vertragsstatus, 10 % sparen senkt den laufenden Abschlag
        // je Rate um drei Monate Minderkosten statt um einen
        $f = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $ws = new ScenarioService($f, $this->consumption, $this->contracts, $this->meters, $this->settings,
            new TariffSwitchService($f, $this->contracts, $this->meters, $this->i18n),
            new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills));
        $r = $ws->compute(['utility' => 'strom', 'meter_id' => $this->meterId, 'saving_pct' => 10.0], '2027-03-01');
        self::assertSame([1, 4, 4], [$r['advance']['every_months'] ?? null, $r['advance']['dates_per_year'] ?? null, $r['billing']['advance_dates_per_year'] ?? null],
            json_encode(array_intersect_key($r, ['computable' => 1, 'warnings' => 1, 'capabilities' => 1])));
        $n = min(12, count($r['months']));
        $perMonth = (array_sum(array_slice(array_column($r['months'], 'scen_cost'), 0, $n)) - array_sum(array_slice(array_column($r['months'], 'base_cost'), 0, $n))) / $n;
        self::assertLessThan(-1.0, $perMonth, 'sparen senkt die Kosten');
        // (Monatszeilen auf den Cent gerundet, der Abschlag auf den Euro: bis 1 € Rand)
        self::assertEqualsWithDelta((float)$r['advance']['base_ongoing'] + 3 * $perMonth, (float)$r['advance']['scen_ongoing'], 1.0);
        self::assertGreaterThan(1.5, abs((float)$r['advance']['scen_ongoing'] - ((float)$r['advance']['base_ongoing'] + $perMonth)), 'nicht nur ein Monat');
    }

    /** Die Doku nennt die Regel und den Hinweis, wie Code und Katalog sie haben. */
    public function testTheDocsNameTheRuleAndTheHintAsTheAppDoes(): void
    {
        $read = fn(string $f): string => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . "/docs/$f"));
        self::assertSame(10, ContractService::YEAR_PLAN_MONTHS);
        self::assertStringContainsString('Ein Jahresplan sind zehn bis zwölf monatliche, fünf zweimonatliche oder vier vierteljährliche Termine', $read('verstehen/03-wasser.md'));
        self::assertStringContainsString('A yearly plan is ten to twelve monthly, five two-monthly or four quarterly dates', $read('en/verstehen/03-wasser.md'));
        self::assertStringContainsString('Takt) mindestens zehn Monate: zehn bis zwölf monatliche, fünf zweimonatliche oder vier vierteljährliche Termine', $read('referenz/api.md'));
        self::assertStringContainsString('(number × pace): ten to twelve monthly, five two-monthly or four quarterly dates', $read('en/referenz/api.md'));
        // der Hinweis wörtlich wie im Katalog (de, en), das Datum als „…“
        $hint = fn(string $locale): string => $this->i18n->t('contracts.card.advancePlanEnd', ['date' => '…'], $locale);
        self::assertSame('Abschlagsplan endet am …: Trag den neuen Plan aus der Rechnung ein.', $hint('de'));
        self::assertStringContainsString('„' . $hint('de') . '“', $read('verstehen/03-wasser.md'));
        self::assertStringContainsString('“' . $hint('en') . '”', $read('en/verstehen/03-wasser.md'));
    }

    public function testTheAnnualReportNamesTheAmountPerDate(): void
    {
        // sechs Termine ohne gleichen Abstand, 400 € je Termin, Abrechnung bis 30.06.2027: 2.400 € gegen knapp 12 Monate ×
        // 40 € Kosten, ein großes Guthaben; am 02.01.2027 stehen noch drei Raten aus (15.02., 15.04., 17.05.)
        $this->settings->set(['billing_cycle_anchor_strom' => '07-01']);
        $this->contract([['from' => '2026-07-10', 'amount_eur' => 400.0,
            'due_dates' => ['2026-08-17', '2026-10-15', '2026-11-16', '2027-02-15', '2027-04-15', '2027-05-17']]]);
        self::assertSame(6, $this->card('2027-01-02')['current_advance_dates_per_year']);
        $model = $this->reportServices()['model']->build(2026, ['today' => '2027-01-02']);
        $advance = array_values(array_filter($model['tasks'], fn($t) => ($t['rule'] ?? '') === 'advance'));
        self::assertCount(1, $advance, json_encode(array_column($model['tasks'], 'rule')));
        $plain = (string)preg_replace('/\h/u', ' ', $advance[0]['reason']);
        self::assertStringContainsString('400 € je Termin', $plain);
        self::assertStringNotContainsString('im Monat', $plain);
    }
}
