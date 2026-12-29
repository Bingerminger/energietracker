<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ReportAdviceService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#137) — Ein eingetragener Abschlag, der erst später im Abrechnungszeitraum beginnt, zählt: Beginnt ein Vertrag am
 * 01.01. und der erste Abschlag am 01.02., stand den ganzen Januar „Kein Abschlag eingetragen“ da und als Kosten nur der Rest nach
 * Abzug der künftigen Abschläge. Jetzt sagt die App ab dem ersten Tag, was sie im Februar ohnehin sagt. Der Jahresbericht rät ohne
 * jeden Abschlag nicht, ihn anzupassen, und nennt vor dem ersten Abschlag nicht „0 € im Monat“.
 *
 * Erfunden: Strom, 10 kWh am Tag, Ablesung am Monatsersten seit 01.01.2025, 30 ct/kWh und 12 € Grundpreis im Monat. Das ganze Jahr
 * 2027 kostet 365 × 10 × 0,30 + 12 × 12 = 1.239,00 €. „Neu“ beginnt am 01.01.2027.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(ReportAdviceService::class)]
#[CoversClass(ReportModelService::class)]
final class FutureAdvanceTest extends McpHouseholdTestCase
{
    /** @param list<array<string,mixed>> $plan Abschläge von „Neu“; @param list<string> $extraDays weitere Ablesungen */
    private function home(array $plan, array $extraDays = []): void
    {
        $days = $extraDays;
        for ($d = '2025-01-01'; $d <= '2027-03-01'; $d = date('Y-m-d', (int)strtotime("$d +1 month"))) $days[] = $d;
        $days = array_values(array_unique($days));
        sort($days);
        $this->meters('strom', ['m_haus' => 'Wohnung']);
        $this->counters('strom', ['m_haus' => array_map(fn(string $d): array =>
            [$d, 10.0 * (new \DateTimeImmutable('2025-01-01'))->diff(new \DateTimeImmutable($d))->days], $days)]);
        $this->store->write('strom/contracts.json', []);
        foreach ([['Alt', '2025-01-01', '2026-12-31', [['from' => '2025-01-01', 'amount_eur' => 105.0]]], ['Neu', '2027-01-01', null, $plan]] as [$p, $s, $e, $adv]) {
            $this->contracts->create('strom', ['meter_id' => 'm_haus', 'provider' => $p, 'start' => $s] + ($e ? ['end' => $e] : []) + [
                'working_prices' => [['from' => $s, 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => $s, 'eur_per_month' => 12.0]]]
                + ($adv ? ['advance_payments' => $adv] : []));
        }
    }

    /** @return array<string,mixed> laufender Vertrag am Tag */
    private function on(string $day): array
    {
        $rows = $this->consumption->contractStatus('strom', $this->meters->get('strom', 'm_haus'), $day)['contracts'];
        return array_values(array_filter($rows, fn($r) => !empty($r['is_current'])))[0];
    }

    /** @return array<string, array{string, bool}> Tag, täglich abgelesen */
    public static function january(): array
    {
        return ['01.01.' => ['2027-01-01', false], '02.01., täglich' => ['2027-01-02', true], '10.01.' => ['2027-01-10', false], '31.01.' => ['2027-01-31', false]];
    }

    /** 1.239,00 € − 11 × 100 € = 139,00 € fehlen, an jedem Tag im Januar wie am 02.02. */
    #[DataProvider('january')]
    public function testTheFirstAdvanceInFebruaryCountsFromTheFirstDay(string $day, bool $daily): void
    {
        $this->home([['from' => '2027-02-01', 'amount_eur' => 100.0]], $daily ? ['2026-12-30', '2026-12-31', '2027-01-02'] : []);
        $r = $this->on($day);
        self::assertSame('Neu', $r['provider']);
        self::assertArrayNotHasKey('advance_missing', $r, "$day: der Abschlag ab Februar ist eingetragen");
        self::assertEqualsWithDelta(139.0, (float)$r['projected_end_balance'], 0.02, $day);
        self::assertEqualsWithDelta((float)$this->on('2027-02-02')['projected_end_balance'], (float)$r['projected_end_balance'], 0.02, "$day: dieselbe Zahl wie im Februar");
        self::assertSame('surcharge', $r['verdict']);
        self::assertNull($r['current_advance_amount'], 'heute gilt noch keiner');
        self::assertSame(['from' => '2027-02-01', 'amount_eur' => 100.0], $r['next_advance'] ?? null, 'die Karte nennt den nächsten');
        self::assertArrayNotHasKey('next_advance', $this->on('2027-02-02'), 'danach ist er der laufende');
    }

    /** Am 31.12. läuft noch „Alt“ mit seinem Abschlag; der Plan von „Neu“ ändert daran nichts. */
    public function testNewYearsEveStillShowsTheOldContract(): void
    {
        $this->home([['from' => '2027-02-01', 'amount_eur' => 100.0]]);
        $r = $this->on('2026-12-31');
        self::assertSame(['Alt', 105.0], [$r['provider'], (float)$r['current_advance_amount']]);
        self::assertArrayNotHasKey('advance_missing', $r);
        self::assertArrayNotHasKey('next_advance', $r);
        // 2026: 1.239,00 € − 12 × 105 € = −21,00 €
        self::assertEqualsWithDelta(-21.0, (float)$r['projected_end_balance'], 0.02);
    }

    /** Erst nach dem Abrechnungstag eingetragen, oder über 0 €: weiter kein Abschlag, die Zahlen sind die ganzen Kosten. */
    public function testAnAdvanceAfterTheSettlementDayIsNone(): void
    {
        foreach ([[['from' => '2028-01-01', 'amount_eur' => 100.0]], [['from' => '2027-03-01', 'amount_eur' => 0.0]], []] as $plan) {
            $this->home($plan);
            $r = $this->on('2027-01-10');
            self::assertTrue($r['advance_missing'] ?? false);
            self::assertArrayNotHasKey('next_advance', $r);
            self::assertEqualsWithDelta(1239.0, (float)$r['projected_end_balance'], 0.02, 'voraussichtliche Kosten ohne Abzug');
        }
    }

    /** Rhythmus alle zwei Monate ab 01.02.: sechs Raten zu 200 €; der nächste Abschlag nennt ihn. */
    public function testTheNextAdvanceNamesItsRhythm(): void
    {
        $this->home([['from' => '2027-02-01', 'amount_eur' => 200.0, 'every_months' => 2]]);
        $r = $this->on('2027-01-10');
        self::assertSame(['from' => '2027-02-01', 'amount_eur' => 200.0, 'every_months' => 2], $r['next_advance'] ?? null);
        self::assertEqualsWithDelta(39.0, (float)$r['projected_end_balance'], 0.02, '1.239 € − 6 × 200 €');
    }

    /** Doku-Behauptung (DE und EN): die Regel gilt bis zum Abrechnungstag, `next_advance` nennt den künftigen Abschlag. */
    public function testTheApiReferenceStatesTheRule(): void
    {
        foreach (['docs' => 'bis `settle_on`', 'docs/en' => 'to `settle_on`'] as $dir => $until) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . "/$dir/referenz/api.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: next-advance \(FutureAdvanceTest\) -->([\s\S]*?)<!-- \/doc-claim -->/', $text, $m), $dir);
            foreach ([$until, '`next_advance`', '`advance_missing`'] as $s) self::assertStringContainsString($s, (string)preg_replace('/\s+/', ' ', $m[1]), $dir);
        }
    }

    /**
     * Ein Abschlag ab dem 15.01. gilt als laufender erst ab dem nächsten Monatsersten (ContractService::valueValidOn). Bis dahin
     * nennen Karte und Bericht ihn trotzdem, nicht „kein Abschlag eingetragen“ und nicht „0 € im Monat“. Ebenso, wenn der Vertrag
     * selbst am 15.01. beginnt.
     */
    public function testAnAdvanceFromTheMiddleOfTheMonthIsNamedAtOnce(): void
    {
        $this->home([['from' => '2027-01-15', 'amount_eur' => 100.0]]);
        foreach (['2027-01-10', '2027-01-20', '2027-01-31'] as $day) {
            $r = $this->on($day);
            self::assertNull($r['current_advance_amount'], $day);
            self::assertSame(['from' => '2027-01-15', 'amount_eur' => 100.0], $r['next_advance'] ?? null, $day);
        }
        self::assertArrayNotHasKey('next_advance', $this->on('2027-02-01'));
        [$m, , , $bal] = $this->report('2027-01-20');
        self::assertSame(100.0, (float)$bal['current_advance']);
        self::assertDoesNotMatchRegularExpression('/(?<![\d.,])0\s€ im Monat/u', (string)json_encode($m, JSON_UNESCAPED_UNICODE));
    }

    /** `/api/summary` und KI folgen derselben Zeile: mit Urteil und Prognose über den Abschlag. */
    public function testSummaryAndAiFollow(): void
    {
        $this->home([['from' => '2027-02-01', 'amount_eur' => 100.0]]);
        $s = $this->svc(SummaryService::class)->build('strom', null, '2027-01-10')['meters'][0]['contract'];
        self::assertArrayNotHasKey('advance_missing', $s);
        self::assertSame('surcharge', $s['verdict']);
        $ki = $this->tool('get_contracts', ['utility' => 'strom'], '2027-01-10')['targets'][0]['contracts'][0]['status'];
        self::assertArrayNotHasKey('advance_missing', $ki);
        self::assertStringContainsString('Abschlag reicht voraussichtlich nicht', (string)$ki['expected_balance']['text']);
    }

    /** @return array{0:array<string,mixed>, 1:list<string>, 2:array<string,mixed>, 3:array<string,mixed>} Bericht, Regeln zum Abschlag, Ampel, Saldo */
    private function report(string $day): array
    {
        $m = $this->svc(ReportModelService::class)->build(2026, ['today' => $day]);
        $rules = [];
        foreach (['tasks', 'infos', 'successes'] as $k) foreach ($m[$k] ?? [] as $x) if (str_starts_with((string)($x['rule'] ?? ''), 'advance')) $rules[] = (string)$x['rule'];
        $light = array_values(array_filter($m['headline']['lights'], fn($l) => $l['key'] === 'billing'))[0];
        return [$m, $rules, $light, $m['money']['balances'][0]];
    }

    /** Ohne jeden Abschlag keine Aufgabe und kein Hinweis zum Abschlag; Ampel und Kapitel Geld sagen „kein Abschlag eingetragen“. */
    public function testTheReportDoesNotAdviseAdjustingAnAdvanceThatDoesNotExist(): void
    {
        $this->home([]);
        [$m, $rules, $light, $bal] = $this->report('2027-01-10');
        self::assertSame([], $rules);
        self::assertStringNotContainsString('Abschlag anpassen', (string)json_encode($m, JSON_UNESCAPED_UNICODE));
        self::assertSame('none', $light['level']);
        self::assertStringContainsString('kein Abschlag eingetragen', (string)$bal['text']);
    }

    /** Vor dem ersten Abschlag nennt der Bericht den nächsten eingetragenen, nie „0 € im Monat“; die Ampel urteilt wie im Februar. */
    public function testTheReportUsesTheNextAdvance(): void
    {
        $this->home([['from' => '2027-02-01', 'amount_eur' => 100.0]]);
        [$m, $rules, $light, $bal] = $this->report('2027-01-10');
        self::assertSame(['advance'], $rules, '139 € fehlen: mehr als ein Abschlag');
        $task = array_values(array_filter($m['tasks'], fn($x) => $x['rule'] === 'advance'))[0];
        self::assertMatchesRegularExpression('/über den Abschlägen von 100\s€ im Monat/u', (string)$task['reason']);
        self::assertSame(100.0, (float)$bal['current_advance']);
        self::assertDoesNotMatchRegularExpression('/(?<![\d.,])0\s€ im Monat/u', (string)json_encode($m, JSON_UNESCAPED_UNICODE));
        [, $feb, $febLight] = $this->report('2027-02-02');
        self::assertSame([$feb, $febLight['level']], [$rules, $light['level']], 'dieselbe Aussage wie am 02.02.');
        // zu hoch (200 €: 1.239 − 11 × 200 = −961 €): ohne „die gezahlten Abschläge reichen schon“, gezahlt ist noch keiner
        $this->home([['from' => '2027-02-01', 'amount_eur' => 200.0]]);
        [$m, $rules] = $this->report('2027-01-10');
        self::assertSame(['advance'], $rules);
        self::assertStringNotContainsString('Einen Betrag nennt der Bericht nicht', (string)json_encode($m, JSON_UNESCAPED_UNICODE));
        // ein passender Abschlag (112 €: 1.239 − 11 × 112 = 7 € fehlen): keine Aufgabe
        $this->home([['from' => '2027-02-01', 'amount_eur' => 112.0]]);
        [, $rules, $light] = $this->report('2027-01-10');
        self::assertNotContains('advance', $rules);
        self::assertSame('ok', $light['level']);
    }
}
