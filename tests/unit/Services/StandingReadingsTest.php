<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Http\HttpStatusException;
use Energietracker\Http\NotFoundException;
use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\HomeAssistant\Todo;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\StandingReadingService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (#69, E11) — Nachholverbrauch nach einem stehenden Stand aus Home Assistant. Zählt der Zähler nach einer Lücke
 * wieder, in der Home Assistant den letzten Stand weiter geschickt hat, kommt ein Hinweis unter „Zu tun“ mit dem Knopf
 * „Stehende Stände entfernen“: erst die Liste, dann auf Klick löschen, Rückgängig über den Verlauf. Dieselbe Schwelle
 * wie „Stand steht“ (`alert_days_unchanged_ingest`, 0 = aus), nicht nach einer Lücke, für die „Stand steht“ abgehakt
 * ist, abhakbar je Lücke. Feste Tage (außer beim Abhaken, das die Agenda von heute liest).
 */
#[CoversClass(StandingReadingService::class)]
#[CoversClass(AgendaService::class)]
final class StandingReadingsTest extends ServiceTestCase
{
    private ReminderService $reminders;
    private RecommendationService $recs;
    private AgendaService $agenda;
    private ActivityService $activity;
    private StandingReadingService $standing;
    private string $meterId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $this->recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        $this->agenda = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts,
            $this->consumption, $this->reminders, $this->recs, $this->i18n);
        $this->activity = new ActivityService($this->store, $this->settings, $this->i18n, fn(): ?array => null);
        foreach ([$this->readings, $this->reminders, $this->recs, $this->agenda] as $svc) $svc->attachActivity($this->activity);
        $this->activity->attach($this->reminders, $this->contracts, $this->recs);
        $this->standing = new StandingReadingService($this->store, $this->settings, $this->meters, $this->readings, $this->i18n, $this->activity);
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
    }

    /**
     * Strom täglich vom 01.03.2026 an, aus Home Assistant: bis zum 05.03. (1.033,4) zählt er, danach bleibt der Stand
     * bis `$until` gleich, am Tag danach zählt er wieder (1.072,6, der Verbrauch der ganzen Lücke) und noch einen Tag.
     *
     * @param array<string,array<string,mixed>> $extra Datum → zusätzliche Felder
     */
    private function seed(string $until = '2026-03-09', ?string $source = 'ingest', array $extra = []): void
    {
        $counters = ['2026-03-01' => 1000.0, '2026-03-02' => 1008.2, '2026-03-03' => 1016.9, '2026-03-04' => 1025.0, '2026-03-05' => 1033.4];
        for ($d = '2026-03-06'; $d <= $until; $d = date('Y-m-d', (int)strtotime("$d +1 day"))) $counters[$d] = 1033.4;
        $jump = date('Y-m-d', (int)strtotime("$until +1 day"));
        $counters[$jump] = 1072.6;
        $counters[date('Y-m-d', (int)strtotime("$jump +1 day"))] = 1080.1;
        $rows = [];
        foreach ($counters as $date => $c) {
            // die zusätzlichen Felder gehen vor (auch `source: null` = von Hand)
            $rows[] = ($extra[$date] ?? []) + ['id' => 'r_' . str_replace('-', '', $date), 'date' => $date, 'counter' => $c, 'device_id' => 'd1']
                + ($source !== null ? ['source' => $source] : []);
        }
        $this->setReadings('strom', $this->meterId, $rows);
    }

    /** @return list<array<string,mixed>> */
    private function hints(string $today, string $kind = StandingReadingService::KIND): array
    {
        return array_values(array_filter($this->agenda->events(90, $today), fn($e) => $e['kind'] === $kind));
    }

    /** @return list<array<string,mixed>> Ablesungen, wie sie gespeichert sind */
    private function stored(): array
    {
        return (array)$this->store->read('strom/readings.json', []);
    }

    // ── Erkennen ──────────────────────────────────────────────────────────

    public function testAGapIsTheRunBeforeTheJumpFromLastChange(): void
    {
        $this->seed('2026-03-09');
        $gaps = StandingReadingService::gapsIn($this->readings->list('strom', $this->meterId), 3);
        self::assertCount(1, $gaps);
        $g = $gaps[0];
        self::assertSame(['2026-03-05', '2026-03-09', '2026-03-10', 4, 1033.4, 1072.6],
            [$g['changed_on'], $g['last_standing'], $g['resumed_on'], $g['days_unchanged'], $g['counter'], $g['resumed_counter']]);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09'], array_column($g['readings'], 'date'),
            'die stehenden Stände, nicht der Stand am Tag der letzten Änderung und nicht der Sprung');
        self::assertSame(['r_20260306', 'r_20260307', 'r_20260308', 'r_20260309'], array_column($g['readings'], 'id'));
        self::assertSame([1033.4], array_values(array_unique(array_column($g['readings'], 'counter'))));
        // dieselbe Stelle wie „Stand steht“: lastChange am Tag vor dem Sprung
        $c = $this->readings->lastChange('strom', $this->meterId, '2026-03-09');
        self::assertSame([$c['changed_on'], array_column($c['standing'], 'id')], [$g['changed_on'], array_column($g['readings'], 'id')]);
        // vor dem Sprung (Stichtag) gibt es noch keine Lücke, nur „Stand steht“
        self::assertSame([], StandingReadingService::gapsIn($this->readings->list('strom', $this->meterId), 3, '2026-03-09'));
    }

    /** Der Stand am Tag der letzten Änderung bleibt, auch wenn er an diesem Tag zweimal steht. */
    public function testTheReadingOnTheDayOfTheLastChangeStaysEvenTwice(): void
    {
        $this->seed('2026-03-09');
        $rows = $this->stored();
        $rows[] = ['id' => 'r_20260305b', 'meter_id' => $this->meterId, 'date' => '2026-03-05', 'counter' => 1033.4, 'device_id' => 'd1',
            'source' => 'ingest', 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        usort($rows, fn($a, $b) => strcmp($a['date'], $b['date']));
        $this->store->write('strom/readings.json', $rows);
        $g = StandingReadingService::gapsIn($this->readings->list('strom', $this->meterId), 3)[0];
        self::assertSame('2026-03-05', $g['changed_on']);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09'], array_column($g['readings'], 'date'), 'beide Stände vom 05.03. bleiben');
    }

    public function testTheThresholdIsTheOneOfTheStaleHint(): void
    {
        // zwei Tage gleich (bis zum 07.03.): am Tag vor dem Sprung war „Stand steht“ noch nicht fällig
        $this->seed('2026-03-07');
        self::assertSame([], $this->hints('2026-03-07', 'reading_stale'));
        self::assertSame([], $this->hints('2026-03-08'));
        // drei Tage (bis zum 08.03.): fällig am 08.03., also nach dem Sprung ein Hinweis
        $this->seed('2026-03-08');
        self::assertCount(1, $this->hints('2026-03-08', 'reading_stale'));
        self::assertSame([3], array_column(array_column($this->hints('2026-03-09'), 'ref'), 'days_unchanged'));
        $this->settings->set(['alert_days_unchanged_ingest' => 4]);
        self::assertSame([], $this->hints('2026-03-09'), 'die Einstellung gilt für beide');
        $this->settings->set(['alert_days_unchanged_ingest' => 0]);
        self::assertSame([], $this->hints('2026-03-09'), '0 heißt aus, auch hier');
        self::assertSame([], $this->standing->gaps('strom', $this->meterId, '2026-03-09')['gaps']);
        $this->settings->set(['alert_days_unchanged_ingest' => null]);
        self::assertCount(1, $this->hints('2026-03-09'), 'leer: die Vorgabe 3');
    }

    public function testOnlyStandingReadingsFromTheIngestOnTheSameDevice(): void
    {
        foreach ([null, 'csv', 'inbox', 'mcp'] as $source) {
            $this->seed('2026-03-09', $source);
            self::assertSame([], $this->hints('2026-03-10'), 'Quelle ' . var_export($source, true) . ': kein Hinweis');
        }
        // ein Stand von Hand mitten in der Lücke bleibt; der letzte vor dem Sprung kommt aus Home Assistant
        $this->seed('2026-03-09', 'ingest', ['2026-03-07' => ['source' => 'csv'], '2026-03-08' => ['source' => null]]);
        $g = $this->standing->gaps('strom', $this->meterId, '2026-03-10')['gaps'][0];
        self::assertSame(['2026-03-06', '2026-03-09'], array_column($g['readings'], 'date'), 'CSV und von Hand bleiben');
        // der letzte Stand vor dem Sprung von Hand (derselbe Wert): „Stand steht“ war nicht fällig, also keine Lücke
        $this->seed('2026-03-09', 'ingest', ['2026-03-09' => ['source' => null]]);
        self::assertSame([], $this->hints('2026-03-09', 'reading_stale'));
        self::assertSame([], $this->hints('2026-03-10'), 'von Hand bestätigt: echter Stillstand');
        // ein verdächtiger Stand zählt nicht (wie bei der letzten Änderung), ein geplanter auch nicht
        $this->seed('2026-03-09', 'ingest', ['2026-03-07' => ['is_suspect' => true, 'counter' => 0.0], '2026-03-08' => ['is_future' => true, 'counter' => 2000.0]]);
        self::assertSame(['2026-03-06', '2026-03-09'], array_column(StandingReadingService::gapsIn($this->readings->list('strom', $this->meterId), 3)[0]['readings'], 'date'));
    }

    public function testADeviceSwapEndsTheGap(): void
    {
        $this->setMeterDevices('strom', [
            ['id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0, 'removed_on' => '2026-03-10', 'final_counter' => 1033.4, 'reason' => 'swap'],
            ['id' => 'd2', 'serial' => null, 'installed_on' => '2026-03-10', 'initial_counter' => 5.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null],
        ]);
        $this->seed('2026-03-09', 'ingest', ['2026-03-10' => ['device_id' => 'd2', 'counter' => 5.0], '2026-03-11' => ['device_id' => 'd2', 'counter' => 12.5]]);
        self::assertSame([], StandingReadingService::gapsIn($this->readings->list('strom', $this->meterId), 3), 'der alte Zähler stand bis zum Tausch');
        self::assertSame([], $this->hints('2026-03-11'));
    }

    // ── Hinweis unter „Zu tun“ ────────────────────────────────────────────

    public function testTheHintFollowsTheStaleHintAfterTheJump(): void
    {
        $this->seed('2026-03-09');
        self::assertCount(1, $this->hints('2026-03-09', 'reading_stale'), 'am Tag vor dem Sprung: Stand steht');
        self::assertSame([], $this->hints('2026-03-09'));
        self::assertSame([], $this->hints('2026-03-10', 'reading_stale'), 'am Tag des Sprungs: der Zähler zählt wieder');
        $e = $this->hints('2026-03-10');
        self::assertCount(1, $e);
        $e = $e[0];
        $uid = "reading_catchup-strom-{$this->meterId}-2026-03-05";
        self::assertSame([$uid, '2026-03-10', 'due', true, true, "$uid@2026-03-05"],
            [$e['uid'], $e['date'], $e['severity'], $e['due_now'], $e['can_mark_done'], $e['occurrence']]);
        self::assertSame(['utility', 'meter_id', 'changed_on', 'last_standing', 'resumed_on', 'days_unchanged', 'standing', 'counter', 'unit', 'icon'],
            array_keys($e['ref']), 'wie in api.md');
        self::assertSame(['strom', $this->meterId, '2026-03-05', '2026-03-09', '2026-03-10', 4, 4, 1033.4, 'kWh'],
            array_slice(array_values($e['ref']), 0, 9));
        self::assertSame('Strom: Stand aus Home Assistant vom 05.03.2026 bis 09.03.2026 unverändert (Hauptzähler)', $e['title']);
        self::assertSame(['label' => 'Strom', 'meter' => 'Hauptzähler', 'date' => '2026-03-05', 'until' => '2026-03-09'], $e['params']);
        self::assertSame('#/utility/strom?meter=' . rawurlencode($this->meterId), $e['href']);
        self::assertContains(StandingReadingService::KIND, AgendaService::KINDS);
        self::assertContains(StandingReadingService::KIND, ReportModelService::AGENDA_NOT_DATES, 'kein Termin im Jahresbericht');
        // im Sensor „Zu tun“
        $todo = Todo::summary($this->agenda->events(90, '2026-03-10'), 'et_test', '2026-03-10');
        self::assertCount(1, array_filter($todo['items'], fn($i) => $i['kind'] === StandingReadingService::KIND));
    }

    public function testTheHintStaysInTheWindowAfterTheJump(): void
    {
        $this->seed('2026-03-09');
        $last = date('Y-m-d', (int)strtotime('2026-03-10 +' . StandingReadingService::WINDOW_DAYS . ' days'));
        self::assertCount(1, $this->hints($last), 'am letzten Tag des Fensters');
        self::assertSame([], $this->hints(date('Y-m-d', (int)strtotime("$last +1 day"))), 'danach nicht mehr unter „Zu tun“');
        self::assertCount(1, $this->standing->gaps('strom', $this->meterId, date('Y-m-d', (int)strtotime("$last +1 day")))['gaps'],
            'bei den Ablesungen bleibt die Lücke');
    }

    public function testNoHintWhenTheStaleHintWasTickedForThisGap(): void
    {
        $this->seed('2026-03-09');
        $occ = StandingReadingService::staleOccurrence('strom', $this->meterId, '2026-03-05');
        self::assertSame("reading_stale-strom-{$this->meterId}@2026-03-05", $occ, 'das Vorkommen von „Stand steht“');
        $done = $this->activity->record(['action' => 'done', 'subject' => ['kind' => 'reading_stale', 'uid' => "reading_stale-strom-{$this->meterId}", 'occurrence' => $occ],
            'title_key' => 'calendar.event.readingStale', 'params' => [], 'note' => 'Urlaub']);
        self::assertSame([], $this->hints('2026-03-10'), 'echter Stillstand: kein Hinweis');
        self::assertTrue($this->standing->gaps('strom', $this->meterId, '2026-03-10')['gaps'][0]['dismissed']);
        // ein Haken für eine andere Lücke zählt nicht
        $this->activity->undo($done['id']);
        $this->activity->record(['action' => 'done', 'subject' => ['kind' => 'reading_stale', 'uid' => "reading_stale-strom-{$this->meterId}",
            'occurrence' => StandingReadingService::staleOccurrence('strom', $this->meterId, '2026-03-04')]]);
        self::assertCount(1, $this->hints('2026-03-10'), 'Haken zurückgenommen bzw. andere Lücke: Hinweis da');
        self::assertFalse($this->standing->gaps('strom', $this->meterId, '2026-03-10')['gaps'][0]['dismissed']);
    }

    /** Abhaken gilt für diese Lücke (echter Stillstand); eine neue Lücke bringt einen neuen Hinweis. */
    public function testTickingHoldsForThisGapAndANewGapBringsItBack(): void
    {
        $day = fn(int $n): string => date('Y-m-d', (int)strtotime("$n days"));
        $rows = [];
        for ($n = -20; $n <= 0; $n++) {
            // zählt bis −15, steht bis −10, zählt wieder −9, steht bis −2, zählt wieder −1 und heute
            $c = $n <= -15 ? 500.0 + 4.0 * ($n + 20) : ($n <= -10 ? 520.0 : ($n <= -2 ? 560.0 : 600.0 + $n));
            $rows[] = ['id' => 'r' . ($n + 20), 'date' => $day($n), 'counter' => $c, 'device_id' => 'd1', 'source' => 'ingest'];
        }
        $this->setReadings('strom', $this->meterId, $rows);
        $find = fn() => array_column(array_values(array_filter($this->agenda->events(), fn($e) => $e['kind'] === StandingReadingService::KIND)), null, 'uid');
        $open = $find();
        self::assertSame([$day(-15), $day(-9)], array_values(array_map(fn($e) => $e['ref']['changed_on'], $open)), 'zwei Lücken, zwei Hinweise');
        $first = $open["reading_catchup-strom-{$this->meterId}-" . $day(-15)];
        $r = $this->agenda->markDone(['uid' => $first['uid'], 'note' => 'Urlaub']);
        self::assertSame([StandingReadingService::KIND, false], [$r['entry']['subject']['kind'], $r['event']['due_now']]);
        $again = $find();
        self::assertSame([false, true], [$again[$first['uid']]['due_now'], $again["reading_catchup-strom-{$this->meterId}-" . $day(-9)]['due_now']],
            'erledigt nur für diese Lücke');
        self::assertCount(1, array_filter(Todo::due($this->agenda->events()), fn($x) => $x['kind'] === StandingReadingService::KIND));
        self::assertTrue(array_column($this->standing->gaps('strom', $this->meterId)['gaps'], 'dismissed', 'changed_on')[$day(-15)]);
    }

    public function testAMeterOutOfServiceAndAPeriodMeterAreLeftOut(): void
    {
        $this->seed('2026-03-09');
        $meters = (array)$this->store->read('strom/meters.json', []);
        $meters[0]['active'] = false;
        $this->store->write('strom/meters.json', $meters);
        self::assertSame([], $this->hints('2026-03-10'), 'außer Betrieb');
        $meters[0]['active'] = true;
        $this->store->write('strom/meters.json', $meters);
        $this->settings->set(['active_utilities' => ['gas', 'wasser']]);
        self::assertSame([], $this->hints('2026-03-10'), 'Verbrauchsart nicht aktiv');
        $meters[0]['capture'] = 'period';
        $this->store->write('strom/meters.json', $meters);
        $this->expectException(LocalizedException::class);
        $this->standing->gaps('strom', $this->meterId);
    }

    // ── Entfernen ────────────────────────────────────────────────────────

    public function testRemovingDeletesExactlyTheStandingReadingsAndTheHintGoes(): void
    {
        $this->seed('2026-03-09', 'ingest', ['2026-03-07' => ['source' => 'csv']]);
        $before = $this->stored();
        $preview = $this->standing->gaps('strom', $this->meterId, '2026-03-10');
        self::assertSame(['strom', $this->meterId, 'kWh', 3], [$preview['utility'], $preview['meter_id'], $preview['unit'], $preview['threshold']]);
        $ids = array_column($preview['gaps'][0]['readings'], 'id');
        self::assertSame(['r_20260306', 'r_20260308', 'r_20260309'], $ids, 'die Liste vor dem Löschen, ohne den Stand per CSV');

        // Viertelstunden aus Pushes mit Zeitstempel bleiben, wie sie sind (die Anleitung sagt es)
        $samples = ['series' => [], 'samples' => ["strom|{$this->meterId}" => ['ts' => 1772900000, 'counter' => 1072.6, 'device_id' => 'd1']]];
        $this->store->write(\Energietracker\Services\IntervalService::INDEX, $samples);
        $writes = $this->store->diskWrites();
        $res = $this->standing->remove('strom', $this->meterId, ['changed_on' => '2026-03-05', 'ids' => array_reverse($ids)]);
        self::assertSame($samples, $this->store->read(\Energietracker\Services\IntervalService::INDEX, []), 'Viertelstunden unverändert');
        self::assertSame(3, $res['removed']);
        self::assertSame($ids, array_column($res['readings'], 'id'));
        self::assertLessThanOrEqual(3, $this->store->diskWrites() - $writes, 'Ablesungen einmal, Verlauf zweimal (Eintrag, Rückweg)');
        $after = $this->stored();
        self::assertSame(array_values(array_diff(array_column($before, 'id'), $ids)), array_column($after, 'id'), 'genau die stehenden fehlen');
        self::assertSame(array_values(array_filter($before, fn($r) => !in_array($r['id'], $ids, true))), $after, 'alle übrigen unverändert');
        self::assertSame([], $this->hints('2026-03-10'), 'erledigt aus den Daten');
        self::assertSame([], $this->standing->gaps('strom', $this->meterId, '2026-03-10')['gaps']);

        $entry = $this->activity->get($res['activity_id']);
        self::assertSame(['updated', StandingReadingService::KIND, "reading_catchup-strom-{$this->meterId}-2026-03-05@2026-03-05", 'activity.standingRemoved'],
            [$entry['action'], $entry['subject']['kind'], $entry['subject']['occurrence'], $entry['title_key']]);
        self::assertSame(['utility' => 'strom', 'meter_id' => $this->meterId, 'changed_on' => '2026-03-05', 'resumed_on' => '2026-03-10', 'removed' => 3], $entry['ref']);
        self::assertSame('Strom: stehende Stände vom 06.03.2026 bis 09.03.2026 entfernt (Hauptzähler)', $entry['title']);
        self::assertSame('records', $entry['revert']['type']);
        self::assertSame([['strom/readings.json', null]], array_values(array_unique(array_map(fn($c) => [$c['file'], $c['after']], $entry['revert']['changes']), SORT_REGULAR)));
        self::assertNull($this->activity->doneEntry($entry['subject']['occurrence']), 'zum Nachweis, kein Haken');
    }

    public function testRemovingSpreadsTheJumpOverTheGap(): void
    {
        // über ein Monatsende: Stand vom 27.03. an gleich bis zum 03.04., am 04.04. der Sprung
        $rows = [['id' => 'a', 'date' => '2026-03-01', 'counter' => 1000.0], ['id' => 'b', 'date' => '2026-03-27', 'counter' => 1260.0]];
        for ($d = '2026-03-28'; $d <= '2026-04-03'; $d = date('Y-m-d', (int)strtotime("$d +1 day"))) $rows[] = ['id' => "s$d", 'date' => $d, 'counter' => 1260.0];
        $rows[] = ['id' => 'c', 'date' => '2026-04-04', 'counter' => 1340.0];
        $rows[] = ['id' => 'd', 'date' => '2026-05-01', 'counter' => 1610.0];
        $this->setReadings('strom', $this->meterId, array_map(fn($r) => $r + ['device_id' => 'd1', 'source' => 'ingest'], $rows));
        $month = fn(string $from, string $to) => round((float)$this->consumption->amountBetween('strom', $this->meters->get('strom', $this->meterId), $from, $to, '2026-05-02')['kwh'], 6);
        self::assertSame([260.0, 350.0], [$month('2026-03-01', '2026-04-01'), $month('2026-04-01', '2026-05-01')], 'vorher: der Sprung im April');
        $this->standing->remove('strom', $this->meterId, ['changed_on' => '2026-03-27']);
        // von Hand: 80 kWh vom 27.03. bis 04.04. (8 Tage, der Stand am Tag D zählt bis D − 1) gleichmäßig,
        // 5 Tage im März (27. bis 31.), 3 im April; dazu 270 kWh vom 04.04. bis 01.05.
        self::assertSame([round(260.0 + 80.0 * 5 / 8, 6), round(80.0 * 3 / 8 + 270.0, 6)], [$month('2026-03-01', '2026-04-01'), $month('2026-04-01', '2026-05-01')]);
    }

    public function testRemoveChecksItsInputAndChangesNothingOnAConflict(): void
    {
        $this->seed('2026-03-09');
        $before = $this->stored();
        $cases = [
            [['changed_on' => '2026-03-04'], 404, 'errors.reading.standingNotFound'],
            [['changed_on' => '05.03.2026'], 400, 'errors.common.dateInvalid'],
            [[], 400, 'errors.common.dateInvalid'],
            [['changed_on' => '2026-03-05', 'ids' => 'r_20260306'], 400, 'errors.common.listExpected'],
            [['changed_on' => '2026-03-05', 'ids' => ['r_20260306']], 409, 'errors.reading.standingChanged'],
            [['changed_on' => '2026-03-05', 'ids' => ['r_20260306', 'r_20260307', 'r_20260308', 'r_20260309', 'r_20260305']], 409, 'errors.reading.standingChanged'],
        ];
        foreach ($cases as [$in, $status, $key]) {
            try {
                $this->standing->remove('strom', $this->meterId, $in);
                self::fail('erwartet: ' . $key);
            } catch (HttpStatusException $e) {
                self::assertSame([$status, $key], [$e->status, $e->key], json_encode($in));
            }
        }
        try {
            $this->standing->remove('strom', 'm_unbekannt', ['changed_on' => '2026-03-05']);
            self::fail('unbekannter Zähler');
        } catch (NotFoundException) {
        }
        self::assertSame($before, $this->stored(), 'nichts gelöscht');
        self::assertSame([], $this->activity->all(), 'kein Eintrag im Verlauf');
    }

    // ── Rückgängig über den Verlauf ──────────────────────────────────────

    public function testUndoBringsBackEveryRecordAndTheHint(): void
    {
        $this->seed('2026-03-09');
        $before = array_column($this->stored(), null, 'id');
        $month = fn() => round((float)$this->consumption->amountBetween('strom', $this->meters->get('strom', $this->meterId), '2026-03-01', '2026-03-08', '2026-03-12')['kwh'], 6);
        $old = $month();
        $res = $this->standing->remove('strom', $this->meterId, ['changed_on' => '2026-03-05']);
        self::assertNotSame($old, $month(), 'die Rechnung ändert sich');
        $undo = $this->activity->undo($res['activity_id']);
        self::assertTrue($undo['reverted']);
        self::assertNotEmpty($undo['undone']);
        $now = array_column($this->stored(), null, 'id');
        ksort($before);
        ksort($now);
        self::assertSame($before, $now, 'jeder Datensatz wie vorher (je Kennung)');
        self::assertSame($old, $month(), 'die alten Werte');
        self::assertCount(1, $this->hints('2026-03-10'), 'der Hinweis ist wieder da');
    }

    /** Liefert jemand einen Stand an einem entfernten Tag nach, legte das Zurückholen einen zweiten an denselben Tag. */
    public function testUndoRefusesWhenAnotherReadingTookARemovedDay(): void
    {
        $this->seed('2026-03-09');
        $res = $this->standing->remove('strom', $this->meterId, ['changed_on' => '2026-03-05']);
        $this->readings->create('strom', ['meter_id' => $this->meterId, 'date' => '2026-03-08', 'counter' => 1060.0, 'source' => 'ingest']);
        $before = $this->stored();
        try {
            $this->activity->undo($res['activity_id']);
            self::fail('erwartet: 409');
        } catch (HttpStatusException $e) {
            // v3.14.0 — der Tag in der Schreibweise der Sprache (bis dahin hielt der Test das ISO-Datum im Satz fest)
            self::assertSame([409, 'errors.reading.standingTaken', ['date' => '08.03.2026']], [$e->status, $e->key, $e->params]);
        }
        self::assertSame($before, $this->stored(), 'nichts zurückgestellt');
        self::assertArrayNotHasKey('undone', $this->activity->get($res['activity_id']), 'der Eintrag bleibt offen');
        // ist der nachgelieferte Stand wieder weg, geht es
        $id = array_values(array_filter($this->stored(), fn($r) => $r['date'] === '2026-03-08'))[0]['id'];
        $this->readings->delete('strom', $id);
        self::assertTrue($this->activity->undo($res['activity_id'])['reverted']);
        self::assertCount(4, StandingReadingService::gapsIn($this->readings->list('strom', $this->meterId), 3)[0]['readings']);
    }
}
