<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (E33, B-07) — Kachel „Abschläge“ eines Zählers mit Verbrauch je Zeitraum: Monatszeilen gibt es dort nur für Monate mit
 * Zeitraum. Ein Monat ohne Zeitraum zwischen zwei Zeiträumen fehlte in der Summe der Abschläge, obwohl der Abschlag gezahlt ist.
 * Der Server liefert dafür die Abschläge aus dem Plan je Monat (`plan_advances`, BillService::planAdvancesByMonth), nach derselben
 * Regel wie „Rechnung prüfen“ und das Abrechnungsjahr (planAdvances). Monate vom ersten Zeitraum bis zum Stichtag (heute);
 * vor dem ersten Zeitraum zählt nichts, wie bei Ständen vor der ersten Ablesung. Nachtrag (E60): auch nach dem letzten
 * Zeitraum bis heute, damit ein ganzes Jahr ohne Zeitraum in der Kachel erscheint.
 *
 * Alle Daten erfunden, alle Tage fest und vergangen (Stichtag als Argument), kein Wetter. Fernwärme, 10 ct/kWh, Abschlag 80 €
 * im Monat.
 * **Von Hand:** Vertrag ab 01.02.2026; Zeiträume März, April, Mai, Juli, August 2026 (Juni fehlt), Stichtag 31.08.2026.
 *   Monatszeilen      März, April, Mai, Juli, August     5 × 80 € = 400 €
 *   aus dem Plan      Juni                              1 × 80 € =  80 €   (Februar: vor dem ersten Zeitraum, zählt nicht)
 *   zusammen                                                       480 € = Abschläge der Saldo-Karte (`balance_measured`)
 */
#[CoversClass(BillService::class)]
final class PeriodPlanAdvancesTest extends ServiceTestCase
{
    private string $u = 'fernwaerme';
    private BillService $bills;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['active_utilities' => ['fernwaerme', 'strom'], 'weather_auto_fill' => false]);
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
    }

    /** Zähler mit Zeiträumen als ganze Monate (JJJJ-MM => kWh) direkt im Topf. */
    private function periodMeter(array $months): array
    {
        $m = $this->meters->create($this->u, ['name' => 'Laut Portal', 'capture' => 'period', 'installed_on' => '2025-01-01']);
        $rows = [];
        $i = 0;
        foreach ($months as $ym => $v) {
            $first = "$ym-01";
            $rows[] = ['id' => sprintf('p_b07_%03d', ++$i), 'meter_id' => $m['id'], 'from' => $first, 'to' => date('Y-m-t', (int)strtotime($first)),
                'value' => (float)$v, 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write("{$this->u}/periods.json", $rows);
        return $this->meters->get($this->u, (string)$m['id']);
    }

    private function contract(array $meter, string $start, float $advance = 80.0, ?string $end = null): void
    {
        $this->contracts->create($this->u, ['meter_id' => $meter['id'], 'provider' => 'Werk Musterstadt', 'start' => $start, 'end' => $end,
            'auto_renews' => $end === null, 'working_prices' => [['from' => $start, 'ct_per_kwh' => 10.0]],
            'advance_payments' => [['from' => $start, 'amount_eur' => $advance]]]);
    }

    private function plan(array $meter, string $today): ?array
    {
        return $this->bills->planAdvancesByMonth($this->u, $meter, $this->consumption->forMeter($this->u, $meter), $today);
    }

    public function testAMonthWithoutPeriodBetweenTwoPeriodsCountsItsPlannedAdvance(): void
    {
        $p = $this->periodMeter(['2026-03' => 465, '2026-04' => 360, '2026-05' => 310, '2026-07' => 155, '2026-08' => 155]);
        $this->contract($p, '2026-02-01');
        self::assertSame([['ym' => '2026-06', 'advance_eur' => 80.0]], $this->plan($p, '2026-08-31'), 'Juni aus dem Plan, Februar nicht');
        $rows = array_sum(array_map(fn($m) => (float)($m['advance_eur'] ?? 0), $this->consumption->forMeter($this->u, $p)));
        self::assertSame(400.0, round($rows, 2), 'Monatszeilen: fünf Monate');
        // Ansicht gegen Ansicht: Monatszeilen und Plan bis zum Ende des letzten Zeitraums ergeben die Abschläge der Saldo-Karte
        $card = $this->consumption->contractStatus($this->u, $p, '2026-09-20')['contracts'][0]['balance_measured'];
        self::assertSame(['2026-03-01', '2026-09-01', 480.0], [$card['from'], $card['until'], $card['advance']]);
        self::assertSame($card['advance'], round($rows + array_sum(array_column($this->plan($p, '2026-08-31'), 'advance_eur')), 2));
        // am 20.09.: dazu der September bis heute, 80 € × 20/30 = 53,33 € (nach dem letzten Zeitraum, gezahlt bis heute)
        self::assertSame([['ym' => '2026-06', 'advance_eur' => 80.0], ['ym' => '2026-09', 'advance_eur' => 53.33]], $this->plan($p, '2026-09-20'));
    }

    /**
     * Nachtrag (E60) — nach dem letzten Zeitraum zählen die Monate bis heute: Ein ganzes Jahr ohne Zeitraum erscheint so in der
     * Kachel. Vertrag ab 01.01.2024, Zeiträume November und Dezember 2024, Stichtag 15.03.2026: 2025 ganz (12 × 80 €), Januar
     * und Februar 2026 je 80 €, März bis heute 80 € × 15/31 = 38,71 €. Nichts nach heute.
     */
    public function testAfterTheLastPeriodTheMonthsUpToTodayCount(): void
    {
        $p = $this->periodMeter(['2024-11' => 900, '2024-12' => 1100]);
        $this->contract($p, '2024-01-01');
        $plan = $this->plan($p, '2026-03-15');
        self::assertSame(array_merge(array_map(fn($m) => sprintf('2025-%02d', $m), range(1, 12)), ['2026-01', '2026-02', '2026-03']), array_column($plan, 'ym'));
        self::assertSame(960.0, round(array_sum(array_column(array_slice($plan, 0, 12), 'advance_eur')), 2), 'ganzes Jahr 2025');
        self::assertSame([80.0, 80.0, 38.71], array_column(array_slice($plan, 12), 'advance_eur'), 'bis heute, nicht darüber hinaus');
    }

    /** Ein Vertrag ohne Verlängerung, beendet am 30.06.2025: danach kein Plan, also nur Januar bis Juni 2025. */
    public function testAfterAnEndedContractNothingCounts(): void
    {
        $p = $this->periodMeter(['2024-11' => 900, '2024-12' => 1100]);
        $this->contract($p, '2024-01-01', 80.0, '2025-06-30');   // mit Ende: auto_renews false (contract())
        self::assertSame(array_map(fn($m) => sprintf('2025-%02d', $m), range(1, 6)), array_column($this->plan($p, '2026-03-15'), 'ym'));
    }

    /** Lücke über den Jahreswechsel (Karte seit dem Vorjahr): November, Dezember, Januar; Februar 2025 liegt vor dem ersten Zeitraum. */
    public function testAGapAcrossTheTurnOfTheYear(): void
    {
        $months = [];
        foreach (['2025-03', '2025-04', '2025-05', '2025-06', '2025-07', '2025-08', '2025-09', '2025-10', '2026-02', '2026-03'] as $ym) $months[$ym] = 300;
        $p = $this->periodMeter($months);
        $this->contract($p, '2025-02-01');
        self::assertSame([['ym' => '2025-11', 'advance_eur' => 80.0], ['ym' => '2025-12', 'advance_eur' => 80.0], ['ym' => '2026-01', 'advance_eur' => 80.0]],
            $this->plan($p, '2026-03-31'));
    }

    /**
     * Ein Vertragswechsel in der Lücke rechnet je Vertrag nach Tagen, wie die Monatszeile und „Rechnung prüfen“: Juni 2026 hat
     * 30 Tage, alter Vertrag bis 15.06. (80 €), neuer ab 16.06. (100 €): 80 × 15/30 + 100 × 15/30 = 90 €.
     */
    public function testAContractChangeInTheGapSplitsByDays(): void
    {
        $p = $this->periodMeter(['2026-05' => 310, '2026-07' => 155]);
        $this->contract($p, '2026-01-01', 80.0, '2026-06-15');
        $this->contract($p, '2026-06-16', 100.0);
        self::assertSame([['ym' => '2026-06', 'advance_eur' => 90.0]], $this->plan($p, '2026-07-31'));
        // dieselbe Regel wie planAdvances (Abrechnungsjahr, Rechnung prüfen) über den ganzen Monat
        self::assertSame(90.0, round((float)$this->bills->planAdvances($this->u, $p, '2026-06-01', '2026-07-01', ['2026-05' => true, '2026-07' => true]), 2));
    }

    public function testWithoutGapWithoutPlanAndForOtherMetersNothing(): void
    {
        $p = $this->periodMeter(['2026-03' => 465, '2026-04' => 360]);
        $this->contract($p, '2026-02-01');
        self::assertSame([], $this->plan($p, '2026-04-30'), 'keine Lücke bis heute: leere Liste');
        $q = $this->periodMeter(['2026-03' => 465, '2026-05' => 310]);
        self::assertSame([], $this->plan($q, '2026-07-31'), 'ohne Vertrag kein Plan: die Monate fehlen');
        self::assertSame([], $this->bills->planAdvancesByMonth($this->u, $q, [], '2026-07-31'), 'ohne Zeiträume');
        // Zähler mit Ständen und Gruppen: kein Feld (dort verteilt die Rechnung jeden Abstand auf Monatszeilen)
        $counter = $this->meters->create('strom', ['name' => 'Hauptzähler', 'installed_on' => '2025-01-01']);
        self::assertNull($this->bills->planAdvancesByMonth('strom', $this->meters->get('strom', (string)$counter['id']), []));
        self::assertNull($this->bills->planAdvancesByMonth($this->u, ['id' => 'g_x', 'is_group' => true, 'capture' => 'period'], []));
    }

    /** Die Doku sagt die Regel in beiden Sprachen, je an ihrer Marke (die Tests oben rechnen sie nach). */
    public function testTheDocsStateTheRule(): void
    {
        $want = [
            ['docs/referenz/api.md', 'plan-advances', ['`plan_advances`', 'nur bei einem Zähler mit Verbrauch je Zeitraum',
                'vom ersten Zeitraum bis heute', 'Vor dem ersten Zeitraum zählt nichts', 'nach heute nichts', 'fehlt der Schlüssel',
                'ein Jahr ganz ohne Zeitraum bekommt so einen Jahresknopf']],
            ['docs/en/referenz/api.md', 'plan-advances', ['`plan_advances`', 'only for a meter with consumption per period',
                'from the first period up to today', 'Before the first period nothing counts', 'after today nothing', 'the key is missing',
                'a year without any period thus gets its year button']],
            ['docs/verstehen/15-waerme.md', 'plan-advances-tile', ['zählt die Kachel „Abschläge“ die Abschläge', 'bis heute', 'Für n Monate fehlt der Verbrauch',
                'siehe Saldo-Karte', 'Ein Jahr ganz ohne Zeitraum bekommt seinen Jahresknopf']],
            ['docs/en/verstehen/15-waerme.md', 'plan-advances-tile', ['the “Advances” tile counts the advances', 'up to today', 'the consumption is missing for n months',
                'see the balance card', 'A year without any period gets its year button']],
        ];
        foreach ($want as [$rel, $claim, $phrases]) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: ' . $claim . ' \(PeriodPlanAdvancesTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), "$rel: $claim");
            $text = (string)preg_replace('/\s+/', ' ', str_replace('**', '', $m[1]));
            foreach ($phrases as $p) self::assertStringContainsString($p, $text, $rel);
        }
    }
}
