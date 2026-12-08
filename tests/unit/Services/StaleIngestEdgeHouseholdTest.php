<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AgendaService;
use Energietracker\Services\ReadingService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpReadTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (#69) — Stand aus Home Assistant steht, am Testhaushalt mit eigener Physik (tests/fixtures/edge-household):
 * Die Waschküche in Haus B ist ein Unterzähler Wasser, ihr Stand kommt jeden Abend aus Home Assistant. Im Sommerurlaub
 * steht er wirklich still; vom 27.09. bis 03.10. ist der Sensor ausgefallen, Home Assistant schickt weiter den Stand vom
 * 26.09., am 04.10. kommt der echte Stand mit dem Verbrauch der ganzen Lücke (über ein Monatsende). Die Erwartungen
 * stammen aus der Datei und ihren Parametern, nicht aus dem Code der App.
 */
#[CoversClass(AgendaService::class)]
#[CoversClass(ReadingService::class)]
#[CoversClass(SummaryService::class)]
final class StaleIngestEdgeHouseholdTest extends McpReadTestCase
{
    private const METER = 'm_waschkueche_b';

    /** @var array<string,mixed> */
    private array $h = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->h = $this->edge();
    }

    /** @return list<array<string,mixed>> Stände der Waschküche aus der Datei */
    private function fileReadings(): array
    {
        return array_values(array_filter($this->h['utilities']['wasser']['readings'], fn($r) => $r['meter_id'] === self::METER));
    }

    private function counterOn(string $date): float
    {
        foreach ($this->fileReadings() as $r) if ($r['date'] === $date) return (float)$r['counter'];
        self::fail("kein Stand am $date");
    }

    /** @return array<string,mixed>|null */
    private function hint(string $day): ?array
    {
        foreach ($this->svc(AgendaService::class)->events(120, $day) as $e) {
            if ($e['kind'] === 'reading_stale' && $e['ref']['meter_id'] === self::METER) return $e;
        }
        return null;
    }

    public function testTheLaundryMeterReportsFromHomeAssistantEveryEvening(): void
    {
        $rows = $this->fileReadings();
        $p = $this->h['params'];
        self::assertSame(['ingest'], array_values(array_unique(array_column($rows, 'source'))));
        self::assertSame([$p['WK_FROM'], $p['TO']], [$rows[0]['date'], end($rows)['date']]);
        self::assertCount(175, $rows, 'jeden Tag vom 10.05. bis 31.10.');
        // die Lücke: sieben Abende derselbe Stand wie am 26.09., über das Monatsende
        $stuck = array_values(array_filter($rows, fn($r) => $r['date'] >= $p['WK_STUCK_FROM'] && $r['date'] <= $p['WK_STUCK_TO']));
        self::assertSame([7, [$this->counterOn('2026-09-26')]], [count($stuck), array_values(array_unique(array_column($stuck, 'counter')))]);
        self::assertGreaterThan($this->counterOn('2026-09-26'), $this->counterOn('2026-10-04'));
        $meter = array_column($this->h['utilities']['wasser']['meters'], null, 'id')[self::METER];
        self::assertSame('m_wasser_b', $meter['parent_meter_id'], 'Unterzähler: zählt in keine Summe');
    }

    public function testDuringTheOutageOverTheMonthEndTheHintIsDue(): void
    {
        self::assertNull($this->hint('2026-09-28'), 'zwei Tage nach der letzten Änderung: noch nicht');
        $e = $this->hint('2026-09-29');
        self::assertNotNull($e, 'drei Tage');
        self::assertSame(['2026-09-26', 3, true], [$e['ref']['changed_on'], $e['ref']['days_unchanged'], $e['due_now']]);
        self::assertSame('Wasser: Stand aus Home Assistant seit 26.09.2026 unverändert (Waschküche)', $e['title']);
        $over = $this->hint('2026-10-02');
        self::assertSame([$e['occurrence'], 6], [$over['occurrence'], $over['ref']['days_unchanged']], 'über das Monatsende dieselbe Lücke');
        self::assertNull($this->hint('2026-10-04'), 'der Zähler zählt wieder');
        self::assertNull($this->hint(self::EDGE_TODAY), 'am Ende des Haushalts nichts fällig');
    }

    /** Im Urlaub steht der Zähler wirklich; die App kann das nicht unterscheiden, deshalb ist der Hinweis abhakbar. */
    public function testTheRealStandstillInTheHolidaysLooksTheSame(): void
    {
        $e = $this->hint('2026-08-08');
        self::assertSame(['2026-08-04', 4, true], [$e['ref']['changed_on'] ?? null, $e['ref']['days_unchanged'] ?? null, $e['can_mark_done'] ?? null]);
        self::assertSame($this->counterOn('2026-08-04'), $this->counterOn('2026-08-18'), 'vom 05.08. bis 18.08. kein Verbrauch');
        self::assertNull($this->hint('2026-08-20'));
    }

    /**
     * Über die Lücke bleibt die Summe richtig: Der Sprung am 04.10. trägt den Verbrauch vom 27.09. bis 04.10. (Stand am
     * Abend), wie ihn die Datei als Wahrheit führt. Wie er sich auf September und Oktober verteilt, ändert erst das
     * Entfernen der stehenden Stände (Welle 2).
     */
    public function testTheGapKeepsTheTotal(): void
    {
        $truth = $this->h['truth']['waschkueche_m3'];
        $jump = $this->counterOn('2026-10-04') - $this->counterOn('2026-09-26');
        self::assertGreaterThan(0.05, $jump, 'eine Woche Verbrauch');
        // Tageskonvention der App: der Stand am Tag D gilt zu Beginn von D, also von [01.09., 31.10.) die Differenz der Stände
        $app = (float)$this->consumption->amountBetween('wasser', $this->meters->get('wasser', self::METER), '2026-09-01', '2026-10-31', self::EDGE_TODAY)['kwh'];
        $file = $this->counterOn('2026-10-31') - $this->counterOn('2026-09-01');
        self::assertEqualsWithDelta($file, $app, 0.001, 'über die Lücke geht nichts verloren');
        // Home Assistant schickt den Stand am Ende des Tags: Der Wahrheit für September und Oktober fehlt nur der 01.09.
        $missing = (float)$truth['2026-09'] + (float)$truth['2026-10'] - $file;
        self::assertGreaterThan(0.0, $missing);
        self::assertLessThan(0.08, $missing, 'höchstens ein Tag Verbrauch');
    }

    /** Der Hinweis hat kein eigenes Datum: Der Jahresbericht führt ihn nicht als Termin „heute“ (wie „Ablesung prüfen“). */
    public function testTheAnnualReportListsTheHintNotAsADate(): void
    {
        self::assertNotNull($this->hint('2026-10-02'));
        $rows = $this->svc(ReportModelService::class)->build(2026, ['today' => '2026-10-02'])['agenda']['events'];
        self::assertNotSame([], $rows, 'der Bericht hat Termine');
        self::assertNotContains('reading_stale', array_column($rows, 'kind'));
        self::assertContains('reading_stale', ReportModelService::AGENDA_NOT_DATES);
    }

    public function testTheSummaryAndTheAiNameTheLastChange(): void
    {
        $byId = fn(string $day) => array_column($this->svc(SummaryService::class)->build('wasser', null, $day)['meters'], null, 'meter_id')[self::METER];
        self::assertSame(['2026-09-26', 6], [$byId('2026-10-02')['last_change_date'], $byId('2026-10-02')['days_since_change']]);
        self::assertSame(['2026-10-31', 1], [$byId(self::EDGE_TODAY)['last_change_date'], $byId(self::EDGE_TODAY)['days_since_change']]);
        $ai = array_column($this->callTool('get_overview', ['utility' => 'wasser'], $this->context('mcp', '2026-10-02'))['meters'], null, 'id')[self::METER];
        self::assertSame(['2026-09-26', 6], [$ai['last_change_date'] ?? null, $ai['days_since_change'] ?? null], 'KI: dieselben Werte');
        $deadlines = $this->callTool('get_deadlines', ['days' => 30], $this->context('mcp', '2026-10-02'))['events'];
        self::assertContains('reading_stale', array_column($deadlines, 'kind'), 'KI: der Hinweis unter den Fristen und Hinweisen');
    }
}
