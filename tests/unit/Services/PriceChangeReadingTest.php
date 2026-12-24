<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\CalendarService;
use Energietracker\Services\InstanceService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1045, P3-F9 b) — „Stand am Preiswechsel ablesen“ unter „Zu tun“. Ohne Stand am Tag eines neuen
 * Arbeitspreises teilt die App die Menge des Ableseabstands (Heizgas nach Gradtagzahlen), der Versorger nach seinem
 * Verfahren; ein Stand an diesem Tag macht beides überflüssig (G 685: die Zwischenablesung geht vor). Erfundener
 * Haushalt: Gas, Vertrag ab 01.07.2026, neuer Preis ab 01.01.2027, letzte Ablesung 01.12.2026.
 */
#[CoversClass(AgendaService::class)]
final class PriceChangeReadingTest extends ServiceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->setReadings('gas', 'm_gas_default', [
            ['date' => '2026-07-01', 'counter' => 1000.0], ['date' => '2026-12-01', 'counter' => 1500.0],
        ]);
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt', 'start' => '2026-07-01',
            'working_prices' => [['from' => '2026-07-01', 'ct_per_kwh' => 10.0], ['from' => '2027-01-01', 'ct_per_kwh' => 12.0]]]);
    }

    private function agenda(): AgendaService
    {
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        return new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n,
            new TenancyService($this->store, $this->meters, $this->i18n));
    }

    /** @return list<array<string,mixed>> */
    private function events(string $today): array
    {
        return array_values(array_filter($this->agenda()->events(90, $today), fn($e) => $e['kind'] === 'price_change_reading'));
    }

    /**
     * Name aus E40 (fällig bis eine Woche danach). v3.15.0 (st27, E104): fällig von drei Tagen davor bis drei Tage danach
     * (eine Woche um den Tag), vorher angekündigt, danach weg.
     */
    public function testTheReminderIsAnnouncedThenDueAndEndsAWeekLater(): void
    {
        $before = $this->events('2026-12-20');
        self::assertCount(1, $before);
        self::assertSame('2027-01-01', $before[0]['date']);
        self::assertSame('upcoming', $before[0]['severity']);
        self::assertSame('#/zaehlerstaende?meter=m_gas_default', $before[0]['href']);
        self::assertSame(['upcoming', false], [$this->events('2026-12-28')[0]['severity'] ?? null, $this->events('2026-12-28')[0]['due_now'] ?? null],
            'vier Tage davor: angekündigt');
        self::assertSame('due', $this->events('2026-12-29')[0]['severity'] ?? null, 'drei Tage davor: fällig (vor Silvester)');
        $on = $this->events('2027-01-01');
        self::assertSame('due', $on[0]['severity'] ?? null, 'am Tag des neuen Preises');
        self::assertSame(['price', '2026-12-29', '2027-01-04'], [$on[0]['ref']['trigger'] ?? null, $on[0]['ref']['near_from'] ?? null, $on[0]['ref']['near_until'] ?? null]);
        self::assertSame('due', $this->events('2027-01-04')[0]['severity'] ?? null, 'drei Tage danach noch');
        self::assertSame([], $this->events('2027-01-05'), 'danach nicht mehr');
        self::assertContains('price_change_reading', AgendaService::KINDS);
    }

    /** v3.15.0 (st27, E104) — ein Stand von drei Tagen davor bis drei Tage danach erledigt es; vier Tage nicht (E40: ein Tag). */
    public function testAReadingAroundTheDayDoesIt(): void
    {
        foreach (['2026-12-29', '2026-12-31', '2027-01-01', '2027-01-02', '2027-01-04'] as $d) {
            $this->setReadings('gas', 'm_gas_default', [
                ['date' => '2026-07-01', 'counter' => 1000.0], ['date' => '2026-12-01', 'counter' => 1500.0], ['date' => $d, 'counter' => 1600.0],
            ]);
            self::assertSame([], $this->events('2027-01-01'), "Stand am $d");
        }
        $this->setReadings('gas', 'm_gas_default', [
            ['date' => '2026-07-01', 'counter' => 1000.0], ['date' => '2026-12-01', 'counter' => 1500.0], ['date' => '2026-12-28', 'counter' => 1590.0],
        ]);
        self::assertCount(1, $this->events('2027-01-01'), 'vier Tage davor zählt nicht');
        $this->setReadings('gas', 'm_gas_default', [
            ['date' => '2026-07-01', 'counter' => 1000.0], ['date' => '2026-12-01', 'counter' => 1500.0], ['date' => '2027-01-05', 'counter' => 1610.0],
        ]);
        self::assertCount(1, $this->events('2027-01-04'), 'vier Tage danach zählt nicht');
    }

    /**
     * v3.15.0 (E40) — „Ich lese nicht ab“: abhakbar ohne Stand (`can_mark_done`), der Verlauf nennt den Grund „nicht abgelesen“,
     * danach drängt die Erinnerung nicht mehr; Rückgängig holt sie zurück. Das Abhaken sucht das Ereignis in der Agenda von heute
     * (AgendaService::markDone), darum liegen die Tage hier relativ zu heute: neuer Preis vor zwei Tagen (fällig bis eine Woche
     * danach, Puffer gegen Mitternacht), letzter Stand vor 60 Tagen, Vertrag seit 200 Tagen.
     */
    public function testIWontTakeAReadingTicksItOffWithAReasonAndUndo(): void
    {
        $day = fn(int $n): string => date('Y-m-d', (int)strtotime("$n days"));
        $this->store->write('gas/contracts.json', []);
        $this->setReadings('gas', 'm_gas_default', [['date' => $day(-200), 'counter' => 1000.0], ['date' => $day(-60), 'counter' => 1500.0]]);
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt', 'start' => $day(-200),
            'working_prices' => [['from' => $day(-200), 'ct_per_kwh' => 10.0], ['from' => $day(-2), 'ct_per_kwh' => 12.0]]]);
        $agenda = $this->agenda();
        $activity = new ActivityService($this->store, $this->settings, $this->i18n);
        $agenda->attachActivity($activity);
        $pick = fn(): ?array => array_values(array_filter($agenda->events(90), fn($e) => $e['kind'] === 'price_change_reading'))[0] ?? null;
        $ev = $pick();
        self::assertNotNull($ev);
        self::assertSame([true, true, 'due'], [$ev['due_now'], $ev['can_mark_done'], $ev['severity']]);
        self::assertContains('price_change_reading', ActivityService::MANUAL_KINDS);

        $r = $agenda->markDone(['uid' => $ev['uid'], 'occurrence' => $ev['occurrence']]);
        self::assertSame(['done', 'price_change_reading', 'activity.reason.notRead'], [$r['entry']['action'], $r['entry']['subject']['kind'],
            $r['entry']['reason']['key']]);
        self::assertSame('calendar.event.priceChangeReading', $r['entry']['title_key'], 'Titel im Verlauf wie in „Zu tun“');
        $after = $pick();
        self::assertSame([false, false, 'upcoming'], [$after['due_now'], $after['can_mark_done'], $after['severity']], 'abgehakt: drängt nicht mehr');
        self::assertSame(true, $agenda->markDone(['uid' => $ev['uid'], 'occurrence' => $ev['occurrence']])['duplicate'] ?? null, 'zweiter Klick: kein zweiter Eintrag');

        $activity->undo((string)$r['activity_id']);
        self::assertSame([true, true], [$pick()['due_now'], $pick()['can_mark_done']], 'Rückgängig: wieder offen');
    }

    /**
     * v3.15.0 (E40, Nachtrag) — weiterlaufender Vertrag (`auto_renews`, der Normalfall): Ein neuer Preis nach dem gespeicherten
     * Ende gilt (der Vertrag läuft weiter wie in der Vertragsauswahl, ContractService::resolveForDate), also kommt die
     * Erinnerung, unter „Zu tun“ (fällig, abhakbar) und im Kalender. Erfunden: Gas, Vertrag 01.01. bis 31.12.2026, neuer Preis
     * ab 01.03.2027, Stände 01.01.2026 und 10.01.2027 (keiner am Preiswechsel).
     */
    private function contractUntilEnd(bool $renews, ?array $successor = null): void
    {
        $this->store->write('gas/contracts.json', []);
        $this->setReadings('gas', 'm_gas_default', [['date' => '2026-01-01', 'counter' => 1000.0], ['date' => '2027-01-10', 'counter' => 2100.0]]);
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt', 'start' => '2026-01-01', 'end' => '2026-12-31',
            'auto_renews' => $renews, 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0], ['from' => '2027-03-01', 'ct_per_kwh' => 12.0]]]);
        if ($successor !== null) $this->contracts->create('gas', $successor + ['meter_id' => 'm_gas_default', 'provider' => 'Gas Nachbarstadt']);
    }

    public function testARunningContractRemindsForAPriceAfterItsStoredEnd(): void
    {
        $this->contractUntilEnd(true);
        $ev = $this->events('2027-03-01');
        self::assertCount(1, $ev, 'Preis nach dem gespeicherten Ende, Vertrag läuft weiter');
        self::assertSame(['2027-03-01', 'due', true, true], [$ev[0]['date'], $ev[0]['severity'], $ev[0]['due_now'], $ev[0]['can_mark_done']], '„Zu tun“');
        self::assertSame('2027-03-01', $this->events('2027-02-20')[0]['date'] ?? null, 'angekündigt');
        $ics = (new CalendarService($this->agenda(), $this->settings, new InstanceService($this->store), $this->i18n))->ics('2027-03-01');
        self::assertStringContainsString('CATEGORIES:PRICE_CHANGE_READING', $ics, 'Kalender');
    }

    public function testAnEndedContractDoesNotRemindAfterItsEnd(): void
    {
        $this->contractUntilEnd(false);
        self::assertSame([], $this->events('2027-03-01'), 'beendet (ohne Verlängerung): kein Preis nach dem Ende');
        // am 28.12.2026 läuft der Vertrag noch, der Preis ab 01.03.2027 liegt im Fenster der Agenda, aber nach seinem Ende
        self::assertSame([], $this->events('2026-12-28'), 'noch laufend, Preis nach dem Ende: keine Ankündigung');
        $this->contractUntilEnd(true);
        self::assertSame('upcoming', $this->events('2026-12-28')[0]['severity'] ?? null, 'weiterlaufend: angekündigt');
    }

    /** Ein Folgevertrag ab 01.02.2027 löst den weiterlaufenden ab: Dessen Preis ab 01.03. gilt nicht mehr, keine Erinnerung. */
    public function testASuccessorEndsTheRunningContract(): void
    {
        $this->contractUntilEnd(true, ['start' => '2027-02-01', 'working_prices' => [['from' => '2027-02-01', 'ct_per_kwh' => 11.0]]]);
        self::assertSame([], $this->events('2027-03-01'));
        // am 20.01.2027 läuft der alte Vertrag noch weiter (Folgevertrag ab 01.02.), sein Preis ab 01.03. gilt aber nicht mehr
        self::assertSame([], $this->events('2027-01-20'), 'keine Ankündigung für einen Preis nach dem Folgevertrag');
    }

    /** Ein Angebot zum Vergleich (Schattenvertrag) rechnet nicht ab und löst nichts ab: Die Erinnerung bleibt. */
    public function testAShadowOfferDoesNotEndTheRunningContract(): void
    {
        $this->contractUntilEnd(true, ['start' => '2027-02-01', 'is_shadow' => true, 'working_prices' => [['from' => '2027-02-01', 'ct_per_kwh' => 9.0]]]);
        self::assertSame(1, count(array_filter($this->contracts->list('gas'), fn($c) => !empty($c['is_shadow']))), 'Angebot gespeichert');
        self::assertCount(1, $this->events('2027-03-01'));
    }

    /**
     * KI-Schnittstelle (E11, in 3.15 lesend): Abhaken bleibt ein Schritt in der App. Kein Werkzeug der KI ruft
     * AgendaService::markDone oder `POST /api/agenda/done`; `get_deadlines` liest die Erinnerung weiter mit (ohne `can_mark_done`).
     */
    public function testTheAiInterfaceOnlyReadsTheReminder(): void
    {
        $dir = dirname(__DIR__, 3) . '/src/Services/Mcp';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        $n = 0;
        foreach ($files as $f) {
            if (!str_ends_with((string)$f, '.php')) continue;
            $src = (string)file_get_contents((string)$f);
            self::assertStringNotContainsString('markDone', $src, (string)$f);
            self::assertStringNotContainsString('agenda/done', $src, (string)$f);
            $n++;
        }
        self::assertGreaterThan(10, $n, 'die Werkzeuge der KI liegen unter src/Services/Mcp');
        $read = (string)file_get_contents($dir . '/Tools/ReadTools.php');
        self::assertStringContainsString("new Tool('get_deadlines', Tool::READ", $read);
    }

    /** Die Doku sagt „Ich lese nicht ab“ in beiden Sprachen, je an ihrer Marke (der Test darüber rechnet es nach). */
    public function testTheDocsStateTheSkip(): void
    {
        $want = [
            ['docs/verstehen/00-overview.md', ['„Ich lese nicht ab“', 'ohne Dialog', '„nicht abgelesen“', '„Rückgängig“']],
            ['docs/en/verstehen/00-overview.md', ['“I won’t take a reading”', 'without a dialog', '“no reading taken”', '“Undo”']],
        ];
        foreach ($want as [$rel, $phrases]) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: price-change-skip \(PriceChangeReadingTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $rel);
            $text = (string)preg_replace('/\s+/', ' ', str_replace('**', '', $m[1]));
            foreach ($phrases as $p) self::assertStringContainsString($p, $text, $rel);
        }
        foreach (['docs/referenz/api.md' => 'gilt nach seinem gespeicherten Ende weiter, bis', 'docs/en/referenz/api.md' => 'keeps applying after its stored end until'] as $rel => $running) {
            $md = (string)preg_replace('/\s+/', ' ', (string)file_get_contents(dirname(__DIR__, 3) . "/$rel"));
            self::assertStringContainsString('`activity.reason.notRead`', $md, $rel);
            self::assertStringContainsString($running, $md, "$rel: weiterlaufender Vertrag");
        }
    }

    public function testTheStartOfAContractIsNoPriceChange(): void
    {
        // ohne Stand am Beginn: Der erste Preis des Vertrags ist kein Preiswechsel
        $this->setReadings('gas', 'm_gas_default', [['date' => '2026-05-01', 'counter' => 900.0], ['date' => '2026-12-01', 'counter' => 1500.0]]);
        self::assertSame([], $this->events('2026-07-01'));
    }
}
