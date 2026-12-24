<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\CalendarService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\InstanceService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B1, #83, E75) — Abschläge im Kalender für Home Assistant (`GET /api/calendar` → `payments`).
 *
 * Erfundener Haushalt: Gas, Vertrag ab 01.07.2026 („Gas Musterstadt“), Abschlag 100 €, ab 01.04.2027 120 €. Stichtag
 * 10.01.2027, 120 Tage voraus (bis einschließlich 10.05.2027). Erwartungen von Hand:
 * - tagesanteilig (Standard): am Fälligkeitstag der Einstellung (Vorgabe 1.) und als „angenommen“: 01.02. 100, 01.03. 100,
 *   01.04. 120, 01.05. 120 (der 01.01. liegt vor dem Stichtag);
 * - Fälligkeitstag 31 tagesanteilig: 31.01., 28.02., 31.03. je 100, 30.04. 120 (am Monatsende geklemmt);
 * - „ganze Rate am Fälligkeitstag“ (15.): 15.01., 15.02., 15.03. je 100, 15.04. 120, nicht angenommen;
 * - alle drei Monate 300 € ab 01.07.2026: nur der 01.04.2027 im Fenster, nicht angenommen.
 */
#[CoversClass(CalendarService::class)]
final class CalendarPaymentsTest extends ServiceTestCase
{
    private const TODAY = '2027-01-10';

    private function calendar(): CalendarService
    {
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        $agenda = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n,
            new TenancyService($this->store, $this->meters, $this->i18n));
        $cal = new CalendarService($agenda, $this->settings, new InstanceService($this->store), $this->i18n);
        $cal->attachContracts($this->contracts);
        return $cal;
    }

    /** @param list<array<string,mixed>> $plan */
    private function gasContract(array $plan, array $more = []): string
    {
        return (string)$this->contracts->create('gas', $more + ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt',
            'start' => '2026-07-01', 'working_prices' => [['from' => '2026-07-01', 'ct_per_kwh' => 10.0]],
            'advance_payments' => $plan])['id'];
    }

    /** @return list<array{0:string, 1:float, 2:bool}> Tag, Betrag, angenommen */
    private function rates(int $days = 120): array
    {
        return array_map(fn($p) => [$p['date'], $p['amount'], $p['assumed']], $this->calendar()->payments(self::TODAY, $days));
    }

    private const PLAN = [['from' => '2026-07-01', 'amount_eur' => 100.0], ['from' => '2027-04-01', 'amount_eur' => 120.0]];

    public function testProRataUsesTheDueDayOfTheSettingsAsAssumed(): void
    {
        $id = $this->gasContract(self::PLAN);
        self::assertSame([['2027-02-01', 100.0, true], ['2027-03-01', 100.0, true], ['2027-04-01', 120.0, true], ['2027-05-01', 120.0, true]],
            $this->rates());
        $p = $this->calendar()->payments(self::TODAY, 120)[0];
        self::assertSame(['uid', 'kind', 'date', 'end', 'title', 'done', 'description', 'amount', 'assumed', 'utility', 'contract_id'], array_keys($p));
        self::assertSame("advance_payment-$id-2027-02-01@" . (new InstanceService($this->store))->id(), $p['uid']);
        self::assertSame(['advance_payment', '2027-02-02', false, 'gas', $id], [$p['kind'], $p['end'], $p['done'], $p['utility'], $p['contract_id']]);
        self::assertSame('Gas: Abschlag 100,00 € (Gas Musterstadt)', $p['title']);
        self::assertSame('Tag angenommen: der 1. im Monat aus den Einstellungen (Fälligkeitstag).', $p['description']);
    }

    public function testTheDueDayIsClampedToTheEndOfTheMonth(): void
    {
        $this->gasContract(self::PLAN);
        $this->settings->set(['advance_due_day' => 31]);
        self::assertSame([['2027-01-31', 100.0, true], ['2027-02-28', 100.0, true], ['2027-03-31', 100.0, true], ['2027-04-30', 120.0, true]],
            $this->rates());
    }

    public function testFullPaymentOnTheDueDayIsNotAssumed(): void
    {
        $this->gasContract(self::PLAN);
        $this->settings->set(['advance_counting' => 'due_day', 'advance_due_day' => 15]);
        self::assertSame([['2027-01-15', 100.0, false], ['2027-02-15', 100.0, false], ['2027-03-15', 100.0, false], ['2027-04-15', 120.0, false]],
            $this->rates());
        self::assertNull($this->calendar()->payments(self::TODAY, 120)[0]['description']);
    }

    public function testARhythmKeepsItsOwnDays(): void
    {
        $this->gasContract([['from' => '2026-07-01', 'amount_eur' => 300.0, 'every_months' => 3]]);
        self::assertSame([['2027-04-01', 300.0, false]], $this->rates());
    }

    public function testNamedDatesOfAYearlyPlanRepeatAndAreNotAssumed(): void
    {
        // vier Termine im Jahr (alle drei Monate, ein ganzes Jahr): im Fenster der 01.02. und der 01.05.2027
        $this->gasContract([['from' => '2026-07-01', 'amount_eur' => 210.0,
            'due_dates' => ['2026-08-01', '2026-11-01', '2027-02-01', '2027-05-01']]]);
        self::assertSame([['2027-02-01', 210.0, false], ['2027-05-01', 210.0, false]], $this->rates());
    }

    public function testAShortPlanGoesOnInItsRhythmAsAssumed(): void
    {
        // zwei Termine nach einem Einzug (monatlich, kein ganzes Jahr): danach nimmt die App die Raten im Takt an
        $this->gasContract([['from' => '2026-11-01', 'amount_eur' => 95.0, 'due_dates' => ['2026-11-15', '2026-12-15']]],
            ['start' => '2026-11-01']);
        $all = $this->calendar()->payments(self::TODAY, 120);
        self::assertSame([['2027-01-15', 95.0, true], ['2027-02-15', 95.0, true], ['2027-03-15', 95.0, true], ['2027-04-15', 95.0, true]],
            array_map(fn($p) => [$p['date'], $p['amount'], $p['assumed']], $all));
        self::assertSame('Im Takt des Plans angenommen, bis der neue Plan aus der Rechnung eingetragen ist.', $all[0]['description']);
    }

    public function testAGroupContractCountsOnce(): void
    {
        $ht = (string)$this->meters->create('strom', ['name' => 'HT', 'installed_on' => '2025-01-01'])['id'];
        $nt = (string)$this->meters->create('strom', ['name' => 'NT', 'installed_on' => '2025-01-01'])['id'];
        $gid = (string)$this->meters->createGroup('strom', ['name' => 'Doppeltarif'])['id'];
        foreach ([$ht, $nt] as $m) $this->meters->update('strom', $m, ['meter_group_id' => $gid]);
        $id = (string)$this->contracts->create('strom', ['meter_group_id' => $gid, 'provider' => 'Strom Musterstadt', 'start' => '2026-07-01',
            'working_prices' => [['from' => '2026-07-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2026-07-01', 'amount_eur' => 80.0]]])['id'];
        $all = $this->calendar()->payments(self::TODAY, 120);
        self::assertSame(['2027-02-01', '2027-03-01', '2027-04-01', '2027-05-01'], array_column($all, 'date'), 'je Tag einmal, nicht je Zählwerk');
        self::assertSame([$id], array_values(array_unique(array_column($all, 'contract_id'))));
        self::assertSame('Strom: Abschlag 80,00 € (Strom Musterstadt)', $all[0]['title']);
    }

    public function testOnlyWhileTheContractAppliesThenTheSuccessor(): void
    {
        $this->gasContract(self::PLAN, ['end' => '2027-02-28', 'auto_renews' => false]);
        self::assertSame([['2027-02-01', 100.0, true]], $this->rates(), 'beendet, ohne Folgevertrag: danach nichts');
        $next = (string)$this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gas Nachbarort',
            'start' => '2027-03-01', 'working_prices' => [['from' => '2027-03-01', 'ct_per_kwh' => 11.0]],
            'advance_payments' => [['from' => '2027-03-01', 'amount_eur' => 90.0]]])['id'];
        $all = $this->calendar()->payments(self::TODAY, 120);
        self::assertSame([['2027-02-01', 100.0], ['2027-03-01', 90.0], ['2027-04-01', 90.0], ['2027-05-01', 90.0]],
            array_map(fn($p) => [$p['date'], $p['amount']], $all));
        self::assertSame($next, $all[1]['contract_id']);
        self::assertSame('Gas: Abschlag 90,00 € (Gas Nachbarort)', $all[1]['title']);
    }

    public function testAContractThatRunsOnKeepsItsPayments(): void
    {
        // Ende gespeichert, verlängert sich aber (Vorgabe): die Raten laufen weiter wie in Saldo und Prognose
        $this->gasContract(self::PLAN, ['end' => '2027-02-28']);
        self::assertCount(4, $this->rates());
    }

    public function testNoOffersNoFeedInNoZeroAndTheWindow(): void
    {
        $this->settings->set(['active_utilities' => ['gas', 'strom', 'pv_einspeisung']]);
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Strom Musterstadt', 'start' => '2026-07-01',
            'working_prices' => [['from' => '2026-07-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2026-07-01', 'amount_eur' => 0.0]]]);
        $this->gasContract(self::PLAN, ['is_shadow' => true, 'provider' => 'Angebot']);
        $feed = (string)$this->meters->create('pv_einspeisung', ['name' => 'Einspeisezähler', 'installed_on' => '2024-01-01', 'initial_counter' => 0.0])['id'];
        $this->contracts->create('pv_einspeisung', ['meter_id' => $feed, 'provider' => 'Netz Musterstadt',
            'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 8.0]]]);
        // Die Schreibwege nehmen an der Einspeisung keinen Abschlag an; eine von Hand geänderte Datei oder ältere Sicherung
        // könnte einen tragen. Auch dann kein Abschlag im Kalender (die Einspeisung zahlt der Haushalt nicht).
        $feedIn = $this->store->read('pv_einspeisung/contracts.json', []);
        $feedIn[0]['advance_payments'] = [['from' => '2026-01-01', 'amount_eur' => 40.0]];
        $this->store->write('pv_einspeisung/contracts.json', $feedIn);
        self::assertNotSame([], $this->contracts->effectiveAdvanceSchedule($this->contracts->list('pv_einspeisung')[0]), 'Plan liegt vor');
        self::assertSame([], $this->rates(), 'Angebot, Einspeisung und 0 € nicht');
        $this->gasContract(self::PLAN, ['provider' => 'Gas Musterstadt']);
        self::assertSame([], $this->rates(0), 'heute ist kein Fälligkeitstag');
        self::assertSame([['2027-02-01', 100.0, true]], $this->rates(22), 'bis einschließlich des letzten Tags des Fensters');
        self::assertSame([], $this->rates(21));
        // eine nicht aktive Verbrauchsart zählt nicht
        $this->settings->set(['active_utilities' => ['strom']]);
        self::assertSame([], $this->rates());
    }

    public function testPaymentsStayOutOfTheAgendaTheSubscriptionAndTheAi(): void
    {
        $this->gasContract(self::PLAN);
        $cal = $this->calendar();
        self::assertNotContains(CalendarService::PAYMENT_KIND, AgendaService::KINDS);
        self::assertSame([], array_filter($cal->entries(self::TODAY)['entries'], fn($e) => $e['kind'] === CalendarService::PAYMENT_KIND));
        self::assertStringNotContainsStringIgnoringCase('advance_payment', $cal->ics(self::TODAY));
        self::assertStringNotContainsString('Abschlag 100', $cal->ics(self::TODAY));
        // KI (E11, lesend): get_deadlines liest die Agenda, nicht den Kalender
        $tools = (string)file_get_contents(dirname(__DIR__, 3) . '/src/Services/Mcp/Tools/ReadTools.php');
        self::assertStringNotContainsString('payments(', $tools);
        self::assertStringNotContainsString('CalendarService', $tools);
        $json = $cal->json(self::TODAY, 120);
        self::assertCount(4, $json['payments']);
        self::assertSame('Energietracker: Abschläge', $json['payments_name']);
    }

    /**
     * Am unordentlichen Haushalt (tests/fixtures/messy-household): Gas 150 € ab 01.11.2022, Strom 75 € ab 01.01.2023,
     * weiterlaufend, tagesanteilig. Stichtag 20.01.2026, 60 Tage (bis 21.03.2026). Von Hand: am 01.02. und 01.03. je
     * Gas 150 und Strom 75, angenommen; Einspeisung und PV-Erzeugung (aktiv) ohne Abschläge.
     */
    public function testTheMessyHousehold(): void
    {
        $dir = __DIR__ . '/../../fixtures/messy-household/';
        $h = json_decode((string)file_get_contents($dir . 'household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $got = array_map(fn($p) => [$p['date'], $p['utility'], $p['amount'], $p['assumed']], $this->calendar()->payments('2026-01-20', 60));
        self::assertSame([['2026-02-01', 'gas', 150.0, true], ['2026-02-01', 'strom', 75.0, true],
                          ['2026-03-01', 'gas', 150.0, true], ['2026-03-01', 'strom', 75.0, true]], $got);
    }

    public function testWithoutContractsAttachedThereAreNoPayments(): void
    {
        $this->gasContract(self::PLAN);
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        $agenda = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n);
        self::assertSame([], (new CalendarService($agenda, $this->settings, new InstanceService($this->store), $this->i18n))->payments(self::TODAY));
    }
}
