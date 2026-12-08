<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\HomeAssistant\NotifyConfig;
use Energietracker\Services\HomeAssistant\NotifyTransport;
use Energietracker\Services\HomeAssistant\Todo;
use Energietracker\Services\HomeAssistantNotifyService;
use Energietracker\Services\InstanceService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ReadingService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\StromSaldoService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (#69) — Stand aus Home Assistant steht. Fällt ein Sensor aus, schickt Home Assistant weiter jeden Tag den
 * letzten bekannten Stand; „Ablesung fällig“ schlägt dann nie an. Ein Hinweis unter „Zu tun“ kommt, wenn der letzte echte
 * Stand vom Ingest stammt und sich seit `alert_days_unchanged_ingest` Tagen (Vorgabe 3) nicht geändert hat, gezählt ab
 * der letzten Änderung. Er ist abhakbar je Lücke und kommt über die Agenda auch im Sensor „Zu tun“ und in den
 * Benachrichtigungen an. Feste Tage (außer beim Abhaken, das die Agenda von heute liest).
 */
#[CoversClass(ReadingService::class)]
#[CoversClass(AgendaService::class)]
#[CoversClass(SummaryService::class)]
final class StaleIngestReadingTest extends ServiceTestCase
{
    private RecommendationService $recs;
    private ReminderService $reminders;
    private AgendaService $agenda;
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
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
    }

    /**
     * Strom täglich vom 01.03.2026 an; nach dem 05.03. (1.033,4) bleibt der Stand gleich bis `$until`.
     *
     * @param array<string,array<string,mixed>> $extra Datum → zusätzliche Felder
     */
    private function seed(string $until = '2026-03-08', ?string $source = 'ingest', array $extra = []): void
    {
        $counters = ['2026-03-01' => 1000.0, '2026-03-02' => 1008.2, '2026-03-03' => 1016.9, '2026-03-04' => 1025.0, '2026-03-05' => 1033.4];
        for ($d = '2026-03-06'; $d <= $until; $d = date('Y-m-d', (int)strtotime("$d +1 day"))) $counters[$d] = 1033.4;
        $rows = [];
        foreach ($counters as $date => $c) {
            $rows[] = ['date' => $date, 'counter' => $c, 'device_id' => 'd1'] + ($source !== null ? ['source' => $source] : []) + ($extra[$date] ?? []);
        }
        $this->setReadings('strom', $this->meterId, $rows);
    }

    /** @return list<array<string,mixed>> */
    private function stale(string $today): array
    {
        return array_values(array_filter($this->agenda->events(90, $today), fn($e) => $e['kind'] === 'reading_stale'));
    }

    // ── Die eine Stelle: letzte Änderung ──────────────────────────────────

    public function testTheLastChangeIsTheFirstReadingWithTheCurrentCounter(): void
    {
        $this->seed('2026-03-08');
        $c = $this->readings->lastChange('strom', $this->meterId);
        self::assertSame(['2026-03-05', '2026-03-08', 1033.4, 'd1', 'ingest'],
            [$c['changed_on'], $c['last_date'], $c['counter'], $c['device_id'], $c['source']]);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08'], array_column($c['standing'], 'date'), 'die stehenden Stände danach');
        self::assertSame(['ingest'], array_values(array_unique(array_column($c['standing'], 'source'))));
        // Stand am Stichtag: spätere Ablesungen zählen nicht
        self::assertSame(['2026-03-05', '2026-03-06', 1], (fn($x) => [$x['changed_on'], $x['last_date'], count($x['standing'])])(
            $this->readings->lastChange('strom', $this->meterId, '2026-03-06')));
        self::assertSame('2026-03-04', $this->readings->lastChange('strom', $this->meterId, '2026-03-04')['changed_on']);
        self::assertNull($this->readings->lastChange('strom', $this->meterId, '2026-02-28'), 'ohne Ablesung bis dahin');
    }

    public function testSuspectAndPlannedReadingsDoNotCountAndADeviceSwapEndsTheRun(): void
    {
        $rows = [
            ['id' => 'a', 'date' => '2026-03-01', 'counter' => 100.0, 'device_id' => 'd1'],
            ['id' => 'b', 'date' => '2026-03-02', 'counter' => 105.0, 'device_id' => 'd1'],
            ['id' => 'c', 'date' => '2026-03-03', 'counter' => 105.0, 'device_id' => 'd2'],   // neues Gerät mit derselben Zahl
            ['id' => 'd', 'date' => '2026-03-04', 'counter' => 105.0, 'device_id' => 'd2'],
            ['id' => 'e', 'date' => '2026-03-05', 'counter' => 0.0, 'device_id' => 'd2', 'is_suspect' => true],
            ['id' => 'f', 'date' => '2026-03-09', 'counter' => 300.0, 'device_id' => 'd2', 'is_future' => true],
        ];
        $c = ReadingService::lastChangeIn($rows);
        self::assertSame(['2026-03-03', '2026-03-04', ['d']], [$c['changed_on'], $c['last_date'], array_column($c['standing'], 'id')]);
        self::assertSame('2026-03-02', ReadingService::lastChangeIn(array_slice($rows, 0, 2))['changed_on']);
        self::assertSame('2026-03-01', ReadingService::lastChangeIn([['date' => '2026-03-01', 'counter' => 7.0]])['changed_on'], 'ein Stand: sein Tag');
        self::assertNull(ReadingService::lastChangeIn([]));
        self::assertNull(ReadingService::lastChangeIn([$rows[4], $rows[5]]), 'nur verdächtig und geplant: keine echte Ablesung');
    }

    // ── Hinweis unter „Zu tun“ ────────────────────────────────────────────

    public function testAReadingFromHomeAssistantUnchangedForThreeDaysIsDue(): void
    {
        $this->seed('2026-03-08');
        self::assertSame([], $this->stale('2026-03-07'), 'zwei Tage: noch nicht');
        $e = $this->stale('2026-03-08');
        self::assertCount(1, $e, 'drei Tage seit der letzten Änderung (Vorgabe 3)');
        $e = $e[0];
        self::assertSame(["reading_stale-strom-{$this->meterId}", '2026-03-08', 'due', true, true],
            [$e['uid'], $e['date'], $e['severity'], $e['due_now'], $e['can_mark_done']]);
        self::assertSame("reading_stale-strom-{$this->meterId}@2026-03-05", $e['occurrence'], 'Vorkommen am Tag der letzten Änderung');
        self::assertSame(['2026-03-05', '2026-03-08', 3, 1033.4, 'kWh'],
            [$e['ref']['changed_on'], $e['ref']['last_reading'], $e['ref']['days_unchanged'], $e['ref']['counter'], $e['ref']['unit']]);
        self::assertSame(['utility', 'meter_id', 'changed_on', 'last_reading', 'days_unchanged', 'counter', 'unit', 'icon'], array_keys($e['ref']),
            'wie in api.md (StaleIngestDocsTest)');
        self::assertSame('Strom: Stand aus Home Assistant seit 05.03.2026 unverändert (Hauptzähler)', $e['title'], 'Tag in der Schreibweise der Sprache');
        self::assertSame(['label' => 'Strom', 'meter' => 'Hauptzähler', 'date' => '2026-03-05'], $e['params']);
        self::assertSame('#/utility/strom?meter=' . rawurlencode($this->meterId), $e['href']);
        // ein Tag später derselbe Hinweis (dasselbe Vorkommen), vier Tage
        $later = $this->stale('2026-03-09')[0];
        self::assertSame([$e['occurrence'], 4], [$later['occurrence'], $later['ref']['days_unchanged']], 'auch ein ausbleibender Push zählt');
    }

    public function testOnlyTheLastRealReadingFromTheIngestCounts(): void
    {
        foreach ([null, 'csv', 'inbox', 'mcp'] as $source) {
            $this->seed('2026-03-12', $source);
            self::assertSame([], $this->stale('2026-03-12'), 'Quelle ' . var_export($source, true) . ': kein Hinweis');
        }
        // von Hand am 05.03., danach derselbe Stand aus Home Assistant: gezählt ab dem 05.03.
        $this->seed('2026-03-08', 'ingest', ['2026-03-05' => ['source' => null]]);
        $rows = (array)$this->store->read('strom/readings.json', []);
        foreach ($rows as $i => $r) if ($r['date'] === '2026-03-05') unset($rows[$i]['source']);
        $this->store->write('strom/readings.json', array_values($rows));
        self::assertSame('2026-03-05', $this->stale('2026-03-08')[0]['ref']['changed_on'] ?? null);
        // ein verdächtiger Stand aus Home Assistant zählt nicht; der letzte echte ist von Hand: kein Hinweis
        $this->seed('2026-03-08', null, ['2026-03-08' => ['source' => 'ingest', 'is_suspect' => true, 'counter' => 0.0]]);
        self::assertSame([], $this->stale('2026-03-08'));
    }

    public function testTheSettingSetsTheDaysAndZeroSwitchesItOff(): void
    {
        $this->seed('2026-03-12');
        $this->settings->set(['alert_days_unchanged_ingest' => 5]);
        self::assertSame([], $this->stale('2026-03-09'));
        self::assertSame(5, $this->stale('2026-03-10')[0]['ref']['days_unchanged'] ?? null);
        $this->settings->set(['alert_days_unchanged_ingest' => 0]);
        self::assertSame([], $this->stale('2026-03-12'), '0 heißt aus');
        foreach ([-1, 1.5, 3651, 'drei'] as $bad) {
            try {
                $this->settings->set(['alert_days_unchanged_ingest' => $bad]);
                self::fail('ungültig: ' . var_export($bad, true));
            } catch (\InvalidArgumentException) {
                self::assertSame(0, $this->settings->get('alert_days_unchanged_ingest'), 'nichts geschrieben');
            }
        }
        $this->settings->set(['alert_days_unchanged_ingest' => null]);
        self::assertSame(3, $this->stale('2026-03-08')[0]['ref']['days_unchanged'] ?? null, 'leer: die Vorgabe 3');
    }

    public function testAMeterOutOfServiceAndAnInactiveUtilityAreLeftOut(): void
    {
        $this->seed('2026-03-10');
        self::assertCount(1, $this->stale('2026-03-10'));
        $meters = (array)$this->store->read('strom/meters.json', []);
        $meters[0]['active'] = false;
        $this->store->write('strom/meters.json', $meters);
        self::assertSame([], $this->stale('2026-03-10'), 'außer Betrieb');
        $meters[0]['active'] = true;
        $this->store->write('strom/meters.json', $meters);
        $this->settings->set(['active_utilities' => ['gas', 'wasser']]);
        self::assertSame([], $this->stale('2026-03-10'), 'Verbrauchsart nicht aktiv');
    }

    /** Abgehakt gilt der Hinweis für diese Lücke; ändert sich der Stand und steht dann wieder, kommt er wieder. */
    public function testMarkedDoneHoldsForThisGapAndANewGapBringsItBack(): void
    {
        $activity = new ActivityService($this->store, $this->settings, $this->i18n, fn(): ?array => null);
        foreach ([$this->readings, $this->reminders, $this->recs, $this->agenda] as $svc) $svc->attachActivity($activity);
        $activity->attach($this->reminders, $this->contracts, $this->recs);
        $day = fn(int $n): string => date('Y-m-d', (int)strtotime("$n days"));
        $rows = [];
        for ($n = -14; $n <= 0; $n++) {
            $rows[] = ['date' => $day($n), 'counter' => 500.0 + 4.0 * min($n, -8), 'device_id' => 'd1', 'source' => 'ingest'];
        }
        $this->setReadings('strom', $this->meterId, $rows);
        $find = fn() => array_values(array_filter($this->agenda->events(), fn($e) => $e['kind'] === 'reading_stale'))[0] ?? null;
        $e = $find();
        self::assertSame($day(-8), $e['ref']['changed_on'] ?? null);
        $r = $this->agenda->markDone(['uid' => $e['uid'], 'note' => 'Urlaub']);
        self::assertSame(['reading_stale', false], [$r['entry']['subject']['kind'], $r['event']['due_now']]);
        $again = $find();
        self::assertSame([false, false, 'upcoming'], [$again['due_now'], $again['can_mark_done'], $again['severity']], 'erledigt für diese Lücke');
        self::assertSame([], array_values(array_filter(Todo::due($this->agenda->events()), fn($x) => $x['kind'] === 'reading_stale')), 'nicht mehr im Sensor');
        // ein weiterer stehender Push: dieselbe Lücke, bleibt erledigt (Push von heute ersetzt)
        $rows[] = ['date' => $day(0), 'counter' => 468.0, 'device_id' => 'd1', 'source' => 'ingest'];
        array_splice($rows, -2, 1);
        $this->setReadings('strom', $this->meterId, $rows);
        self::assertFalse($find()['due_now']);
        // der Zähler zählt wieder (vor vier Tagen) und steht danach: eine neue Lücke, der Hinweis ist wieder da
        foreach ($rows as $i => $row) if ($row['date'] >= $day(-4)) $rows[$i]['counter'] = 471.5;
        $this->setReadings('strom', $this->meterId, $rows);
        $new = $find();
        self::assertSame([$day(-4), true, true], [$new['ref']['changed_on'], $new['due_now'], $new['can_mark_done']]);
        self::assertNotSame($e['occurrence'], $new['occurrence']);
    }

    // ── Sensor „Zu tun“ und Benachrichtigungen nehmen jede Art ───────────

    public function testTheHintReachesTheToDoSensorAndOneNotificationPerGap(): void
    {
        $this->seed('2026-03-08');
        $todo = Todo::summary($this->agenda->events(90, '2026-03-08'), 'et_test', '2026-03-08');
        $items = array_values(array_filter($todo['items'], fn($i) => $i['kind'] === 'reading_stale'));
        self::assertCount(1, $items, '/api/todo zählt die Art mit');
        self::assertSame(['Strom: Stand aus Home Assistant seit 05.03.2026 unverändert (Hauptzähler)', 'due'], [$items[0]['title'], $items[0]['severity']]);

        $calls = [];
        $now = mktime(9, 30, 0, 3, 8, 2026);
        $transport = new NotifyTransport(function (string $url, string $json, array $headers, int $timeout, ?string $ip) use (&$calls): array {
            $calls[] = json_decode($json, true);
            return ['ok' => true, 'http_code' => 200, 'error_code' => null];
        }, fn(string $h): array => ['homeassistant.local' => ['192.168.178.10']][$h] ?? []);
        $notify = new HomeAssistantNotifyService(new NotifyConfig($this->settings, $this->store, fn(string $k) => false), $transport, $this->store,
            $this->i18n, new InstanceService($this->store), fn(int $days, string $today): array => $this->agenda->events($days, $today),
            fn(): array => [], fn(): array => [], function () use (&$now): int { return $now; });
        $notify->update(['target' => 'webhook', 'url' => 'http://homeassistant.local:8123', 'webhook_id' => 'Energietracker-Hook_42', 'enabled' => true]);
        $notify->tick($now);
        $stale = array_values(array_filter($calls, fn($c) => ($c['kind'] ?? '') === 'reading_stale'));
        self::assertCount(1, $stale, 'eine Nachricht');
        self::assertStringContainsString('seit 05.03.2026 unverändert', $stale[0]['message']);
        // am nächsten Tag ein weiterer stehender Push: dieselbe Lücke, keine zweite Nachricht
        $this->seed('2026-03-09');
        $now += 86400;
        $calls = [];
        $notify->tick($now);
        self::assertSame([], array_values(array_filter($calls, fn($c) => ($c['kind'] ?? '') === 'reading_stale')));
        // der Zähler zählt wieder am 10.03. und steht bis zum 13.03.: eine neue Lücke, eine neue Nachricht
        $rows = (array)$this->store->read('strom/readings.json', []);
        foreach (['2026-03-10', '2026-03-11', '2026-03-12', '2026-03-13'] as $d) {
            $rows[] = ['id' => "r_$d", 'meter_id' => $this->meterId, 'date' => $d, 'counter' => 1040.0, 'device_id' => 'd1', 'source' => 'ingest'];
        }
        $this->store->write('strom/readings.json', $rows);
        $now = mktime(9, 30, 0, 3, 13, 2026);
        $calls = [];
        $notify->tick($now);
        $stale = array_values(array_filter($calls, fn($c) => ($c['kind'] ?? '') === 'reading_stale'));
        self::assertCount(1, $stale);
        self::assertStringContainsString('seit 10.03.2026 unverändert', $stale[0]['message']);
    }

    // ── /api/summary (additiv) ────────────────────────────────────────────

    public function testTheSummaryCarriesTheLastChange(): void
    {
        $this->seed('2026-03-08');
        $summary = new SummaryService($this->settings, $this->meters, $this->readings, $this->consumption,
            new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n),
            new PvSummaryService($this->consumption), new StromSaldoService($this->consumption), $this->agenda,
            new InstanceService($this->store));
        $m = array_column($summary->build(null, null, '2026-03-08')['meters'], null, 'meter_id');
        self::assertSame(['2026-03-05', 3, '2026-03-08', 0], [$m[$this->meterId]['last_change_date'], $m[$this->meterId]['days_since_change'],
            $m[$this->meterId]['last_reading_date'], $m[$this->meterId]['days_since_reading']]);
        $gas = array_values(array_filter($m, fn($x) => $x['utility'] === 'gas'))[0];
        self::assertSame([null, null], [$gas['last_change_date'], $gas['days_since_change']], 'ohne Ablesung');
        self::assertSame(2, array_column($summary->build(null, null, '2026-03-07')['meters'], null, 'meter_id')[$this->meterId]['days_since_change'],
            'am Stichtag');
    }
}
