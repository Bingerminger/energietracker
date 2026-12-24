<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BenchmarkService;
use Energietracker\Services\BillExpectedService;
use Energietracker\Services\BillService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\MarketPriceService;
use Energietracker\Services\PeriodService;
use Energietracker\Services\ReadingCheckService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (zr2, L-ZR2) — Der Jahresbericht rechnet am Tag, den er mitbekommt (`today`, wie das KI-Werkzeug), auch in den
 * Diensten, die bis v3.14 die echte Uhr lasen: Regel der Effizienzkennzahl und Bezugsjahr der Empfehlung R7
 * (BenchmarkService), ausgeblendete Empfehlungen und „Sonderkündigung prüfen“ (RecommendationService), Termine
 * (ReminderService), dazu die Zäsur in Ablesungsprüfung, „Rechnung erwartet“ und Vorher/Nachher sowie der Tarifwechsel.
 *
 * Jede Probe nimmt zwei feste Tage, zwischen denen der Dienst kippt. An der echten Uhr wäre an jedem Kalendertag
 * mindestens eine der beiden Erwartungen falsch; die Proben hängen also nicht davon ab, wann sie laufen. Ohne Tag
 * rechnet der Bericht wie mit dem Tag von heute (die Zeitreise prüft das an jedem Stichtag unter verstellter Uhr).
 */
#[CoversClass(ReportModelService::class)]
#[CoversClass(BenchmarkService::class)]
#[CoversClass(RecommendationService::class)]
#[CoversClass(ReminderService::class)]
final class ReportOnTheGivenDayTest extends ServiceTestCase
{
    use ReportFixture;

    /** Ohne Tag = mit dem Tag von heute: Modell und Daten (GET /api/reports/yearly). */
    public function testWithoutADayTheReportIsTheReportOfToday(): void
    {
        $this->importPersona('eigenheim-klassisch');
        $this->reminder('2026-06-20');
        $svc = $this->reportServices();
        // Mitternacht zwischen den beiden Rechnungen: einmal neu (dann liegen beide am selben Tag)
        for ($try = 0; $try < 2; $try++) {
            $day = date('Y-m-d');
            $without = [$svc['model']->build(2025), $svc['pdf']->yearlyData(2025)];
            $with = [$svc['model']->build(2025, ['today' => $day]), $svc['pdf']->yearlyData(2025, ['today' => $day])];
            if (date('Y-m-d') === $day) break;
        }
        self::assertSame($day, $with[0]['today']);
        self::assertSame($with[0], $without[0], 'Modell');
        self::assertSame($with[1], $without[1], 'Daten');
    }

    /**
     * BenchmarkService: Die Regel der energieausweis-nahen Kennzahl gilt ab dem Tag des Berichts (geg2024 bis 31.12.2026,
     * gmodg2027 ab 01.01.2027), die Vorschau nur davor. Im Modell steht die Kennzahl nicht, wohl in den Daten.
     */
    public function testTheEfficiencyRuleIsTheRuleOfTheReportDay(): void
    {
        $this->importPersona('eigenheim-klassisch');
        $pdf = $this->reportServices()['pdf'];
        $before = $pdf->yearlyData(2025, ['today' => '2026-06-15'])['efficiency']['certificate'];
        $after = $pdf->yearlyData(2025, ['today' => '2027-06-15'])['efficiency']['certificate'];
        self::assertSame(['geg2024', '2027-01-01'], [$before['rules'], $before['upcoming']['from'] ?? null]);
        self::assertSame(['gmodg2027', null], [$after['rules'], $after['upcoming']]);
    }

    /** R7 nimmt als Bezugsjahr das Jahr vor dem Tag des Berichts (2026 ist bei den Beispieldaten noch unvollständig). */
    public function testTheEfficiencyRecommendationTakesTheYearBeforeTheReportDay(): void
    {
        $this->importPersona('eigenheim-klassisch');
        $pdf = $this->reportServices()['pdf'];
        $r7 = RecommendationService::ruleId('r7', ['efficiency', 'gas', '2025']);
        $ids = fn(string $day): array => array_column($pdf->yearlyData(2025, ['today' => $day])['recommendations'], 'id');
        self::assertContains($r7, $ids('2026-06-15'), 'Klasse E für 2025');
        self::assertNotContains($r7, $ids('2027-06-15'), 'ab 2027 zählt 2026');
    }

    /** Die Monatszeilen der Kennzahl rechnen am mitgegebenen Tag, auch ohne äußeres atDate. */
    public function testTheEfficiencyCountsTheMonthsOfItsDay(): void
    {
        $this->importPersona('eigenheim-klassisch');
        $b = new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n);
        $onDay = $b->efficiency(2026, '2026-03-01');
        self::assertSame($this->consumption->atDate('2026-03-01', fn() => $b->efficiency(2026, '2026-03-01')), $onDay);
        self::assertLessThan($b->efficiency(2026)['per_source'][0]['kwh'], $onDay['per_source'][0]['kwh'], 'März bis Mai fehlen am 01.03.');
    }

    /** GET /api/reports/yearly mit Tag: auch Summen und Monatszeilen neben dem Modell rechnen an ihm (Daten bis Ende Mai 2026). */
    public function testTheReportDataCountTheMonthsOfItsDay(): void
    {
        $this->importPersona('eigenheim-klassisch');
        $pdf = $this->reportServices()['pdf'];
        $gas = fn(array $d): array => array_values(array_filter($d['meters'], fn($m) => $m['utility'] === 'gas'))[0];
        $onDay = $pdf->yearlyData(2026, ['today' => '2026-03-01']);
        $later = $pdf->yearlyData(2026, ['today' => '2026-06-15']);
        self::assertSame(['2026-01', '2026-02'], array_column($gas($onDay)['months'], 'ym'), 'am 01.03. bis Februar');
        self::assertContains('2026-05', array_column($gas($later)['months'], 'ym'));
        $sum = fn(array $d): float => (float)array_values(array_filter($d['utilities'], fn($u) => $u['utility'] === 'gas'))[0]['consumption'];
        self::assertLessThan($sum($later), $sum($onDay));
    }

    /** RecommendationService, Zeile „ausgeblendet bis“: Am Tag des Berichts zählt, ob die Frist schon vorbei ist. */
    public function testADismissedRecommendationReturnsAfterItsDayOfTheReport(): void
    {
        $this->priceIncrease();
        $pdf = $this->reportServices()['pdf'];
        $id = $this->priceIncreaseIds($pdf, '2026-06-25')[0] ?? null;
        self::assertNotNull($id, 'Erhöhung zum 01.07. angekündigt');
        $this->store->write('recommendations_dismissed.json', [$id => '2026-06-20']);
        self::assertSame([], $this->priceIncreaseIds($pdf, '2026-06-10'), 'bis 20.06. ausgeblendet');
        self::assertSame([$id], $this->priceIncreaseIds($pdf, '2026-06-25'), 'danach wieder da');
    }

    /** RecommendationService, „Sonderkündigung prüfen“: nur bis zum Tag der Erhöhung, gemessen am Tag des Berichts. */
    public function testThePriceIncreaseRecommendationEndsWhenTheIncreaseStarts(): void
    {
        $this->priceIncrease();
        $pdf = $this->reportServices()['pdf'];
        self::assertCount(1, $this->priceIncreaseIds($pdf, '2026-06-10'));
        self::assertSame([], $this->priceIncreaseIds($pdf, '2026-07-15'));
    }

    /** ReminderService über die Agenda: Der Termin ist am Tag des Berichts bald fällig, einen Monat später überfällig. */
    public function testARemindersStatusIsTheStatusOfTheReportDay(): void
    {
        $this->reminder('2026-06-20');
        $model = $this->reportServices()['model'];
        $row = fn(string $day): array => array_values(array_filter($model->build(2025, ['today' => $day])['agenda']['events'],
            fn($e) => $e['kind'] === 'reminder'))[0];
        self::assertSame(['upcoming', 5], [$row('2026-06-15')['severity'], $row('2026-06-15')['days']]);
        self::assertSame(['overdue', -25], [$row('2026-07-15')['severity'], $row('2026-07-15')['days']]);
        $status = fn(string $day): string => (new ReminderService($this->store, $this->settings, $this->i18n))->listWithStatus($day)[0]['status'];
        self::assertSame(['due_soon', 'overdue'], [$status('2026-06-15'), $status('2026-07-15')]);
    }

    /** Tarifwechsel im Bericht: der erwartete Jahresverbrauch („für ein Vergleichsportal“) am Tag des Berichts. */
    public function testTheSwitchAdviceExpectsTheConsumptionOfTheReportDay(): void
    {
        $this->edge();
        $day = '2026-02-01';
        $forecasts = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecasts, $this->contracts, $this->meters, $this->i18n,
            new MarketPriceService($this->store, $this->i18n, null, new IntervalService($this->store, $this->settings)));
        $steps = implode(' | ', array_merge(...array_map(fn($t) => (array)($t['steps'] ?? []),
            $this->reportServices()['model']->build(2025, ['today' => $day])['tasks'])));
        $seen = 0;
        foreach (['gas', 'strom'] as $u) {
            foreach ($this->consumption->contractTargets($u) as $t) {
                $onDay = $switch->analyze($u, (string)$t['id'], ['today' => $day])['expected_consumption'] ?? null;
                $now = $switch->analyze($u, (string)$t['id'])['expected_consumption'] ?? null;
                if ($onDay === null || $now === null) continue;
                [$a, $b] = [$this->i18n->number((float)$onDay, 0), $this->i18n->number((float)$now, 0)];
                if ($a === $b || (!str_contains($steps, "rund $a ") && !str_contains($steps, "rund $b "))) continue;
                self::assertStringContainsString("rund $a ", $steps, "$u: am $day");
                self::assertStringNotContainsString("rund $b ", $steps, "$u: nicht am Tag der Uhr");
                $seen++;
            }
        }
        self::assertGreaterThan(0, $seen, 'mindestens ein Vertrag mit Rat zum Wechsel');
    }

    /** Ablesungsprüfung: Eine Zäsur nach dem Tag der Prüfung ändert die Prüfung an diesem Tag nicht. */
    public function testAReadingCheckIgnoresABaselineAfterItsDay(): void
    {
        $this->messy();
        $day = '2026-02-10';
        $checks = fn() => new ReadingCheckService($this->store, $this->meters, $this->readings, $this->consumption, $this->settings);
        $meter = $this->meters->list('gas')[0];
        $before = $checks()->forMeter('gas', $meter, $day);
        $expBefore = $checks()->expectationFor('gas', $meter, '2026-01-01', '2026-01-31', null, $day);
        self::assertNotNull($before['basis'], 'die Prüfung hat ein Heizmodell');
        self::assertNotNull($expBefore['basis']);
        $this->meters->update('gas', (string)$meter['id'], ['baseline_events' => [['date' => '2026-03-01', 'label' => 'Neue Heizung']]]);
        $meter = $this->meters->get('gas', (string)$meter['id']);
        self::assertSame($before, $checks()->forMeter('gas', $meter, $day));
        self::assertSame($expBefore, $checks()->expectationFor('gas', $meter, '2026-01-01', '2026-01-31', null, $day));
    }

    /** „Rechnung erwartet“: Eine Zäsur nach dem Tag der Prüfung nimmt die Erwartung an diesem Tag nicht weg. */
    public function testAnExpectedBillIgnoresABaselineAfterItsDay(): void
    {
        $id = $this->setMeterDevices('strom', [['id' => 'd1', 'serial' => null, 'installed_on' => '2024-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('strom', $id, [['date' => '2024-01-01', 'counter' => 0.0, 'device_id' => 'd1'],
            ['date' => '2025-12-31', 'counter' => 7000.0, 'device_id' => 'd1']]);
        $this->contracts->create('strom', ['meter_id' => $id, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 30]], 'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 80]]]);
        $this->settings->set(['billing_cycle_anchor_strom' => '01-01']);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $expected = new BillExpectedService($this->settings, $this->meters, $this->contracts, $this->readings,
            new PeriodService($this->store, $this->meters, $this->i18n), $bills);
        $before = $expected->expected('2026-02-15');
        self::assertContains('2025-12-31', array_column($before, 'until'), 'Periode 2025 ohne Rechnung');
        $this->meters->update('strom', $id, ['baseline_events' => [['date' => '2026-03-01', 'label' => 'Neuer Zähler']]]);
        self::assertSame($before, $expected->expected('2026-02-15'));
    }

    /** Vorher/Nachher (F1011): Eine Zäsur gilt erst ab ihrem Tag, gemessen am Stichtag der Rechnung. */
    public function testTheBaselineComparisonStartsOnTheDayOfTheBaseline(): void
    {
        $id = $this->meters->defaultId('gas');
        $this->meters->update('gas', $id, ['baseline_events' => [['date' => '2026-03-01', 'label' => 'Dämmung']]]);
        $meter = $this->meters->get('gas', $id);
        $rows = [];
        foreach (range(0, 15) as $i) {
            $hdd = 100.0 + 25.0 * ($i % 8);
            $rows[] = ['ym' => sprintf('%04d-%02d', 2024 + intdiv($i, 12), $i % 12 + 1), 'days' => 30, 'temp_days' => 30, 'hdd' => $hdd,
                       'kwh' => ($i < 8 ? 10.0 : 7.0) * $hdd + 300.0, 'pre_baseline' => $i < 8];
        }
        $at = fn(string $day) => $this->consumption->atDate($day, fn() => $this->consumption->baselineComparison('gas', $meter, $rows));
        self::assertNull($at('2026-02-01'), 'am 01.02. wirkt die Zäsur noch nicht');
        self::assertSame(-30.0, $at('2026-04-01')['delta_pct']);
    }

    // ── Haushalte ─────────────────────────────────────────────────────────

    /** Ein Termin ohne Wiederholung. */
    private function reminder(string $due): void
    {
        $this->store->write('reminders.json', [['id' => 'rem_zr2', 'title' => 'Wartung Heizung', 'category' => 'heizung_wartung',
            'next_due' => $due, 'recurrence' => 'none', 'recurrence_months' => null, 'last_done' => null, 'notes' => '', 'active' => true]]);
    }

    /** Stromvertrag mit Erhöhung zum 01.07.2026, angekündigt am 06.06.2026 (Sonderkündigungsrecht, § 41 Abs. 5 EnWG). */
    private function priceIncrease(): void
    {
        $this->contracts->create('strom', ['meter_id' => $this->meters->defaultId('strom'), 'provider' => 'Stadtwerke Musterstadt',
            'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0],
                ['from' => '2026-07-01', 'ct_per_kwh' => 36.0, 'announced_on' => '2026-06-06']]]);
    }

    /** @return list<string> Kennungen „Sonderkündigung prüfen“ in den Daten des Berichts am Tag `$day` */
    private function priceIncreaseIds(object $pdf, string $day): array
    {
        return array_values(array_filter(array_column($pdf->yearlyData(2026, ['today' => $day])['recommendations'], 'id'),
            fn($id) => str_starts_with((string)$id, 'r_price_increase_')));
    }

    /** Der unordentliche Testhaushalt wie McpReadTestCase::messy(). */
    private function messy(): void
    {
        $h = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
    }

    /** Der Testhaushalt mit Verträgen, die nicht glatt laufen, wie McpReadTestCase::edge(). */
    private function edge(): void
    {
        $h = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/edge-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $this->store->write('tenancies.json', $h['tenancies']);
    }
}
