<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\StandingReadingService;
use Energietracker\Tests\Services\Mcp\McpReadTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (#69, E11) — Nachholverbrauch am Testhaushalt mit eigener Physik (tests/fixtures/edge-household): Die Waschküche
 * in Haus B bekommt jeden Abend den Stand aus Home Assistant. Vom 27.09. bis 03.10. ist der Sensor ausgefallen, Home
 * Assistant schickt den Stand vom 26.09., am 04.10. kommt der echte Stand mit dem Verbrauch der ganzen Lücke (über das
 * Monatsende). Im Sommerurlaub steht der Zähler wirklich; die App kann das nicht unterscheiden, auch dort kommt der
 * Hinweis (abhakbar). Erwartungen aus den Ständen der Datei, ihren Parametern und der Wahrheit des Generators.
 */
#[CoversClass(StandingReadingService::class)]
#[CoversClass(AgendaService::class)]
final class StandingReadingsEdgeHouseholdTest extends McpReadTestCase
{
    private const METER = 'm_waschkueche_b';

    /** @var array<string,mixed> */
    private array $h = [];
    private ActivityService $activity;
    private StandingReadingService $standing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->h = $this->edge();
        $this->activity = new ActivityService($this->store, $this->settings, $this->i18n, fn(): ?array => null);
        $this->standing = new StandingReadingService($this->store, $this->settings, $this->meters, $this->readings, $this->i18n, $this->activity);
    }

    private function counterOn(string $date): float
    {
        foreach ($this->h['utilities']['wasser']['readings'] as $r) if ($r['meter_id'] === self::METER && $r['date'] === $date) return (float)$r['counter'];
        self::fail("kein Stand am $date");
    }

    /** @return array<string,array<string,mixed>> Hinweise zur Waschküche nach Tag der letzten Änderung */
    private function hints(string $day, string $kind = StandingReadingService::KIND): array
    {
        $out = [];
        foreach ($this->svc(AgendaService::class)->events(120, $day) as $e) {
            if ($e['kind'] === $kind && $e['ref']['meter_id'] === self::METER) $out[(string)$e['ref']['changed_on']] = $e;
        }
        return $out;
    }

    /** Verbrauch zwischen zwei Tagen [von, bis) ungerundet, wie die Monatsrechnung ihn verteilt */
    private function between(string $from, string $toExcl): float
    {
        return (float)$this->consumption->amountBetween('wasser', $this->meters->get('wasser', self::METER), $from, $toExcl, self::EDGE_TODAY)['kwh'];
    }

    /** @return array<string,float> gerundete Monatswerte der Ansicht */
    private function months(): array
    {
        $rows = $this->consumption->atDate(self::EDGE_TODAY, fn() => $this->consumption->forMeter('wasser', $this->meters->get('wasser', self::METER)));
        return array_map(fn($r) => (float)$r['m3'], array_column($rows, null, 'ym'));
    }

    public function testTheOutageAndTheHolidayAreGaps(): void
    {
        $p = $this->h['params'];
        $gaps = array_column($this->standing->gaps('wasser', self::METER, self::EDGE_TODAY)['gaps'], null, 'changed_on');
        self::assertSame(['2026-08-04', '2026-09-26'], array_keys($gaps), 'Urlaub und Ausfall');
        $out = $gaps['2026-09-26'];
        $stuck = [];
        for ($d = $p['WK_STUCK_FROM']; $d <= $p['WK_STUCK_TO']; $d = date('Y-m-d', (int)strtotime("$d +1 day"))) $stuck[] = $d;
        self::assertSame($stuck, array_column($out['readings'], 'date'), 'genau die Tage des Ausfalls');
        self::assertSame(['2026-10-03', '2026-10-04', 7], [$out['last_standing'], $out['resumed_on'], $out['days_unchanged']]);
        self::assertSame([$this->counterOn('2026-09-26')], array_values(array_unique(array_column($out['readings'], 'counter'))));
        self::assertSame($this->counterOn('2026-10-04'), $out['resumed_counter']);
        // im Urlaub stand er wirklich: 05.08. bis 18.08.
        self::assertSame(['2026-08-05', '2026-08-18', '2026-08-19', 14], [$gaps['2026-08-04']['readings'][0]['date'],
            $gaps['2026-08-04']['last_standing'], $gaps['2026-08-04']['resumed_on'], count($gaps['2026-08-04']['readings'])]);
    }

    public function testStaleUntilTheJumpThenTheCatchUpHint(): void
    {
        self::assertArrayHasKey('2026-09-26', $this->hints('2026-10-03', 'reading_stale'), 'am Tag vor dem Sprung: Stand steht');
        self::assertArrayNotHasKey('2026-09-26', $this->hints('2026-10-03'));
        self::assertSame([], $this->hints('2026-10-04', 'reading_stale'), 'der Zähler zählt wieder');
        $e = $this->hints('2026-10-04')['2026-09-26'] ?? null;
        self::assertNotNull($e, 'am Tag des Sprungs: Nachholverbrauch');
        self::assertSame('Wasser: Stand aus Home Assistant vom 26.09.2026 bis 03.10.2026 unverändert (Waschküche)', $e['title']);
        self::assertSame([7, '2026-10-04', true], [$e['ref']['standing'], $e['ref']['resumed_on'], $e['due_now']]);
        self::assertSame(['2026-08-04', '2026-09-26'], array_keys($this->hints(self::EDGE_TODAY)), 'am Ende des Haushalts beide Lücken unter „Zu tun“');
    }

    /** Der Hinweis hat kein eigenes Datum: Der Jahresbericht führt ihn nicht als Termin „heute“. */
    public function testTheAnnualReportListsTheHintNotAsADate(): void
    {
        self::assertNotSame([], $this->hints('2026-10-04'));
        $rows = $this->svc(ReportModelService::class)->build(2026, ['today' => '2026-10-04'])['agenda']['events'];
        self::assertNotSame([], $rows, 'der Bericht hat Termine');
        self::assertNotContains(StandingReadingService::KIND, array_column($rows, 'kind'));
    }

    /**
     * Von Hand: Der Stand am Tag D zählt bis D − 1. Vorher bekommt der September nichts vom 26.09. bis 30.09. und der
     * Oktober den ganzen Sprung vom 04.10.; nachher verteilt sich der Sprung (Stand 04.10. − Stand 26.09.) gleichmäßig auf
     * die 8 Tage vom 26.09. bis 03.10.: 5 im September, 3 im Oktober.
     */
    public function testRemovingBringsBothMonthsCloserToTheTruth(): void
    {
        $truth = $this->h['truth']['waschkueche_m3'];
        $jump = $this->counterOn('2026-10-04') - $this->counterOn('2026-09-26');
        $sepOld = $this->counterOn('2026-09-26') - $this->counterOn('2026-09-01');
        $octOld = $this->counterOn('2026-10-31') - $this->counterOn('2026-10-01');
        self::assertEqualsWithDelta($sepOld, $this->between('2026-09-01', '2026-10-01'), 1e-6, 'vorher September');
        self::assertEqualsWithDelta($octOld, $this->between('2026-10-01', '2026-11-01'), 1e-6, 'vorher Oktober');
        $monthsOld = $this->months();
        self::assertSame([0.6, 0.9, 1.1], [$monthsOld['2026-08'], $monthsOld['2026-09'], $monthsOld['2026-10']]);

        $res = $this->standing->remove('wasser', self::METER, ['changed_on' => '2026-09-26']);
        self::assertSame(7, $res['removed']);
        $sepNew = $sepOld + $jump * 5 / 8;
        $octNew = $jump * 3 / 8 + ($this->counterOn('2026-10-31') - $this->counterOn('2026-10-04'));
        self::assertEqualsWithDelta($sepNew, $this->between('2026-09-01', '2026-10-01'), 1e-6, 'nachher September');
        self::assertEqualsWithDelta($octNew, $this->between('2026-10-01', '2026-11-01'), 1e-6, 'nachher Oktober');
        self::assertEqualsWithDelta($sepOld + $octOld, $sepNew + $octNew, 1e-9, 'über beide Monate geht nichts verloren');
        self::assertLessThan(abs($sepOld - $truth['2026-09']), abs($sepNew - $truth['2026-09']), 'September näher an der Wahrheit');
        self::assertLessThan(abs($octOld - $truth['2026-10']), abs($octNew - $truth['2026-10']), 'Oktober näher an der Wahrheit');
        $monthsNew = $this->months();
        self::assertSame([0.6, 1.0, 1.0], [$monthsNew['2026-08'], $monthsNew['2026-09'], $monthsNew['2026-10']], 'der Urlaub bleibt, wie er ist');
        unset($monthsOld['2026-09'], $monthsOld['2026-10'], $monthsNew['2026-09'], $monthsNew['2026-10']);
        self::assertSame($monthsOld, $monthsNew, 'die übrigen Monate unverändert');
        self::assertSame(['2026-08-04'], array_keys($this->hints(self::EDGE_TODAY)), 'nur noch der Urlaub (abhaken: echter Stillstand)');

        // Rückgängig über den Verlauf: die alten Werte
        self::assertTrue($this->activity->undo($res['activity_id'])['reverted']);
        self::assertEqualsWithDelta($sepOld, $this->between('2026-09-01', '2026-10-01'), 1e-6);
        self::assertEqualsWithDelta($octOld, $this->between('2026-10-01', '2026-11-01'), 1e-6);
        self::assertSame(['2026-08-04', '2026-09-26'], array_keys($this->hints(self::EDGE_TODAY)));
    }
}
