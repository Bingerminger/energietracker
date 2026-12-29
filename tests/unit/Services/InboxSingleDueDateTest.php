<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ContractService;
use Energietracker\Services\Inbox\Gist;
use Energietracker\Services\Inbox\InvoicePrices;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Rights\ContractChecks;
use Energietracker\Tests\Support\InboxReadCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#139) — Nennt die Rechnung den neuen Abschlag mit nur einem Fälligkeitstag („110 € monatlich, erstmals fällig am
 * 01.05.“), ist er der Beginn und nicht der einzige Termin im Jahr. Bis 3.15.0 zählte die App danach eine Rate im Jahr:
 * Der Saldo zeigte eine hohe Nachzahlung, die Empfehlung war ein Vielfaches zu hoch.
 *
 * Haushalt (erfunden): bis April 70 € im Monat, ab Mai 110 €. Handrechnung der gezahlten Abschläge im Jahr 2026:
 *   monatlich            4 × 70 € + 8 × 110 € = 1.160 €
 *   alle zwei Monate     4 × 70 € + 4 × 110 € = 720 €  (Mai, Juli, September, November)
 *   vierteljährlich      4 × 70 € + 3 × 110 € = 610 €  (Mai, August, November)
 * Mit einer Rate im Jahr waren es 390 €.
 */
#[CoversClass(InvoicePrices::class)]
#[CoversClass(Proposals::class)]
#[CoversClass(ContractService::class)]
#[CoversClass(ContractChecks::class)]
#[CoversClass(Gist::class)]
final class InboxSingleDueDateTest extends InboxReadCase
{
    /** @param list<string> $dates Termine wie gedruckt; `!` davor: das Zitat steht nicht im Dokument (unsicher) */
    private static function entry(?string $from, ?string $every, array $dates): array
    {
        $f = fn($v, string $status = 'ok') => ['value' => $v, 'quote' => 'x', 'status' => $status, 'reasons' => $status === 'check' ? ['quote_not_found'] : []];
        return ['extraction' => ['fields' => [
            'advance_new' => $f(110.0),
            'advance_new_from' => $from === null ? ['value' => null, 'status' => 'empty', 'reasons' => []] : $f(ltrim($from, '!'), $from[0] === '!' ? 'check' : 'ok'),
            'advance_new_every' => $f($every),
            'advance_new_dates' => ['value' => null, 'status' => 'ok', 'items' => array_map(fn($d) => ['value' => ['date' => ltrim($d, '!')], 'quote' => 'x',
                'status' => $d[0] === '!' ? 'check' : 'ok', 'reasons' => []], $dates)]]]];
    }

    /** ab, Rhythmus laut Rechnung, Termine → Zeile des Abschlagsplans */
    public static function plans(): array
    {
        $row = fn(string $from, array $more = []) => ['from' => $from, 'amount_eur' => 110.0] + $more;
        return [
            'monatlich' => ['2026-05-01', 'monthly', ['2026-05-01'], $row('2026-05-01')],
            'alle zwei Monate' => ['2026-05-01', 'bimonthly', ['2026-05-01'], $row('2026-05-01', ['every_months' => 2])],
            'vierteljährlich' => ['2026-05-01', 'quarterly', ['2026-05-01'], $row('2026-05-01', ['every_months' => 3])],
            'kein Rhythmus: monatlich wie ohne Termin' => ['2026-05-01', null, ['2026-05-01'], $row('2026-05-01')],
            'ohne „ab“ beginnt der Plan am Termin' => [null, 'monthly', ['2026-05-15'], $row('2026-05-15')],
            'ohne „ab“, alle zwei Monate' => [null, 'bimonthly', ['2026-05-15'], $row('2026-05-15', ['every_months' => 2])],
            // „ab 01.05., fällig am 15.05.“: der Mai hat eine ganze Rate
            'Termin nach dem „ab“ im selben Monat' => ['2026-05-01', 'monthly', ['2026-05-15'], $row('2026-05-01')],
            'Termin in einem späteren Monat' => ['2026-05-01', 'monthly', ['2026-07-02'], $row('2026-07-02')],
            'alle zwei Monate, Termin nach dem „ab“' => ['2026-05-01', 'bimonthly', ['2026-05-15'], $row('2026-05-01', ['every_months' => 2, 'due_dates' => ['2026-05-15']])],
            'Termin vor dem „ab“: der frühere gilt' => ['2026-06-01', 'monthly', ['2026-05-15'], $row('2026-05-15')],
            'nur einer von dreien sicher' => [null, 'bimonthly', ['!2026-05-15', '2026-07-15', '!2026-09-15'], $row('2026-07-15', ['every_months' => 2])],
            'unsicheres „ab“, sicherer Termin' => ['!2025-05-01', 'monthly', ['2026-05-01'], $row('2026-05-01')],
        ];
    }

    #[DataProvider('plans')]
    public function testOneDueDateIsTheStart(?string $from, ?string $every, array $dates, array $expected): void
    {
        $plan = InvoicePrices::advancePlan(self::entry($from, $every, $dates));
        self::assertTrue($plan['start_from_date'] ?? null);
        unset($plan['start_from_date']);
        self::assertSame($expected, $plan);
    }

    /** Zwei und mehr Termine bleiben, wie sie waren. */
    public function testTwoDatesStayDates(): void
    {
        self::assertSame(['from' => '2026-05-01', 'amount_eur' => 110.0, 'every_months' => 2, 'due_dates' => ['2026-05-01', '2026-07-01']],
            InvoicePrices::advancePlan(self::entry('2026-05-01', 'bimonthly', ['2026-05-01', '2026-07-01'])));
    }

    /** @return array{0: list<string>, 1: array<string,mixed>} Rechnung mit neuem Abschlag */
    private static function bill(string $sentence, ?string $from, ?string $every, array $dates): array
    {
        [$text, $answer] = self::head('strom', '3.400', '1.020,00');
        $answer['advance_new'] = self::f('110,00', $sentence);
        if ($from !== null) $answer['advance_new_from'] = self::f($from, $sentence);
        if ($every !== null) $answer['advance_new_every'] = self::f($every, $sentence);
        if ($dates !== []) $answer['advance_new_dates'] = ['value' => array_map(fn($d) => ['date' => $d, 'quote' => $sentence, 'page' => 1], $dates)];
        return [[...$text, $sentence], $answer];
    }

    /** Satz der Rechnung, „ab“, Rhythmus, Termine, gezahlt im Jahr 2026 (Handrechnung im Kopf der Klasse) */
    public static function bills(): array
    {
        $s = fn(string $how, string $day = '01.05.2026') => "Neuer Abschlag ab 01.05.2026: 110,00 € $how, erstmals fällig am $day";
        return [
            'monatlich' => [$s('monatlich'), '01.05.2026', 'monthly', ['01.05.2026'], 1160.0],
            'alle zwei Monate' => [$s('alle zwei Monate'), '01.05.2026', 'bimonthly', ['01.05.2026'], 720.0],
            'vierteljährlich' => [$s('vierteljährlich'), '01.05.2026', 'quarterly', ['01.05.2026'], 610.0],
            'kein Rhythmus gelesen' => [$s('je Rate'), '01.05.2026', null, ['01.05.2026'], 1160.0],
            'monatlich, fällig am 15.' => [$s('monatlich', '15.05.2026'), '01.05.2026', 'monthly', ['15.05.2026'], 1160.0],
            'alle zwei Monate, fällig am 15.' => [$s('alle zwei Monate', '15.05.2026'), '01.05.2026', 'bimonthly', ['15.05.2026'], 720.0],
            'monatlich ohne „ab“' => ['Neuer Abschlag 110,00 € monatlich, erstmals fällig am 01.05.2026', null, 'monthly', ['01.05.2026'], 1160.0],
        ];
    }

    /** Laufender Vertrag, Vorschlag vorab angehakt, übernehmen: Saldo-Karte und Kernaussage zählen jede Rate. */
    #[DataProvider('bills')]
    public function testTheBalanceCountsEveryRate(string $sentence, ?string $from, ?string $every, array $dates, float $paid): void
    {
        $m = $this->meter('strom', ['2025-01-01' => 1000, '2026-01-01' => 4400, '2026-12-01' => 7511]);
        $this->contracts->create('strom', ['meter_id' => $m, 'provider' => 'Testwerke Nordau', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 70.0]]]);
        [$lines, $answer] = self::bill($sentence, $from, $every, $dates);
        [$s, $id, $pv] = $this->read('rate', $lines, $answer);
        self::assertTrue(self::kind($pv, 'contract_advance')[0]['checked']);
        $this->applyChecked($s, $id);
        $status = $this->consumption->contractStatus('strom', $this->meters->get('strom', $m), '2026-12-31');
        self::assertEqualsWithDelta($paid, $status['contracts'][0]['advance_paid'], 0.005);
    }

    public static function rhythms(): array
    {
        return ['monatlich' => ['monatlich', 'monthly', 1], 'alle zwei Monate' => ['alle zwei Monate', 'bimonthly', 2], 'vierteljährlich' => ['vierteljährlich', 'quarterly', 3]];
    }

    /** Die Kernaussage empfiehlt mit und ohne Fälligkeitstag denselben Betrag je Rate, in der Größe der Kosten (1.020 € im Jahr). */
    #[DataProvider('rhythms')]
    public function testTheVerdictIsTheSameWithAndWithoutTheDueDate(string $word, string $every, int $months): void
    {
        $m = $this->meter('strom', ['2025-01-01' => 1000, '2026-01-01' => 4400, '2026-12-01' => 7511]);
        $c = $this->contracts->create('strom', ['meter_id' => $m, 'provider' => 'Testwerke Nordau', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 70.0]]]);
        $recommended = [];
        foreach ([[], ['01.05.2026']] as $dates) {
            [$lines, $answer] = self::bill("Neuer Abschlag ab 01.05.2026: 110,00 € $word", '01.05.2026', $every, $dates);
            [, , $pv] = $this->read('kern' . count($dates), $lines, $answer);
            $gist = (new Gist($this->meters, $this->contracts, $this->consumption, $this->bills, $this->readings))
                ->describe($pv['entry'], ['utility' => 'strom', 'meter_id' => $m, 'contract_id' => $c['id']], $pv['proposals'], self::TODAY);
            $verdict = array_values(array_filter($gist['details'], fn($d) => str_starts_with($d['key'], 'inbox.gist.advance.')))[0];
            $recommended[] = $verdict['params']['recommended'];
        }
        self::assertSame($recommended[0], $recommended[1]);
        // rund 1.020 € minus vier Monate zu 70 €, verteilt auf die Raten ab Mai
        self::assertEqualsWithDelta((1020 - 280) / intdiv(12 - 4 + $months - 1, $months), $recommended[1], 12.0 * $months);
    }

    /** Neuer Vertrag aus der Rechnung: der Abschlag kommt mit, auch wenn nur der Termin den Beginn nennt. */
    public function testAContractFromTheBillKeepsTheAdvance(): void
    {
        [$lines, $answer] = self::bill('Neuer Abschlag 110,00 € monatlich, erstmals fällig am 01.05.2026', null, 'monthly', ['01.05.2026']);
        [, , $pv] = $this->read('neu', $lines, $answer);
        $p = self::kind($pv, 'contract_create')[0];
        self::assertEquals([['from' => '2026-05-01', 'amount_eur' => 110.0]], $p['data']['advance_payments']);
        self::assertNotContains('advance_new', array_column($p['open'], 'field'));
        $dates = array_column(ContractService::installments([['due_day' => 1] + $p['data']['advance_payments'][0]], '2026-01-01', '2027-01-01'), 'date');
        self::assertCount(8, $dates, 'acht Raten von Mai bis Dezember');
    }

    // ── gespeicherte Pläne alle zwei oder drei Monate ────────────────────

    public function testAStoredRowWithOneDateGoesOnInItsRhythm(): void
    {
        foreach (json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/advance-plans.json'), true)['single_dates'] as $c) {
            $row = ['from' => $c['from'], 'amount_eur' => 90.0, 'due_dates' => [$c['date']]] + ($c['every_months'] > 1 ? ['every_months' => $c['every_months']] : []);
            self::assertSame($c['rates'], array_column(ContractService::installments([$row], $c['from'], $c['until']), 'date'), $c['name']);
            self::assertSame($c['goes_on'] ? $c['date'] : null, ContractService::anchorDate($row), $c['name']);
        }
    }

    /** Eine Sonderzahlung „mit Auswirkung“ führt dieselben Termine weiter: 15.02., 15.05., danach mit neuem Betrag 15.08., 15.11. */
    public function testASpecialPaymentKeepsTheDates(): void
    {
        $c = $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0]],
            'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 200.0, 'every_months' => 3, 'due_dates' => ['2026-02-15']]],
            'special_payments' => [['date' => '2026-07-01', 'kind' => 'nachzahlung_mit', 'amount_eur' => 40.0, 'new_advance_eur' => 230.0, 'advance_from' => '2026-07-01']]]);
        $rates = ContractService::installments($this->contracts->effectiveAdvanceSchedule($c), '2026-01-01', '2027-03-01');
        self::assertSame([['2026-02-15', 200.0], ['2026-05-15', 200.0], ['2026-08-15', 230.0], ['2026-11-15', 230.0], ['2027-02-15', 230.0]],
            array_map(fn($r) => [$r['date'], $r['amount_eur']], $rates));
    }

    /** Eine neue Zeile erbt Rhythmus und nächsten Termin der Reihe, nicht denselben Tag ein Jahr später (bis 3.15.0 nur der 15.02.2027). */
    public function testANewRowGoesOnWithTheSeries(): void
    {
        $plan = ['from' => '2026-01-01', 'amount_eur' => 200.0, 'every_months' => 3, 'due_dates' => ['2026-02-15']];
        $rows = ContractService::inheritAdvanceDates([$plan, ['from' => '2026-07-01', 'amount_eur' => 230.0]], ['2026-01-01' => true]);
        self::assertSame(['from' => '2026-07-01', 'amount_eur' => 230.0, 'every_months' => 3, 'due_dates' => ['2026-08-15']], $rows[1]);
        self::assertSame(['2026-02-15', '2026-05-15', '2026-08-15', '2026-11-15', '2027-02-15'],
            array_column(ContractService::installments($rows, '2026-01-01', '2027-03-01'), 'date'), 'vier Raten im Jahr, keine doppelt');
        // der nächste Termin ist der Beginn der Zeile: nur der Rhythmus
        $on = ContractService::inheritAdvanceDates([$plan, ['from' => '2026-08-15', 'amount_eur' => 230.0]], ['2026-01-01' => true]);
        self::assertSame(['from' => '2026-08-15', 'amount_eur' => 230.0, 'every_months' => 3], $on[1]);
        // ein ausdrücklich anderer Rhythmus erbt nichts
        $monthly = ContractService::inheritAdvanceDates([$plan, ['from' => '2026-07-01', 'amount_eur' => 80.0]], ['2026-01-01' => true], ['2026-07-01' => 1]);
        self::assertSame(['from' => '2026-07-01', 'amount_eur' => 80.0], $monthly[1]);
    }

    /** „Rechte als Kunde“ bemisst die Rate am Jahr: alle zwei Monate sechs Raten, nicht eine. */
    public function testTheRightsCheckCountsTheRatesOfTheYear(): void
    {
        $plan = [['from' => '2026-01-01', 'amount_eur' => 180.0, 'every_months' => 2, 'due_dates' => ['2026-02-15']]];
        $next = ContractChecks::nextRate($plan, '2026-05-01');
        self::assertSame(['2026-06-15', 6, 2], [$next['due'], $next['per_year'], $next['every_months']]);
    }
}
