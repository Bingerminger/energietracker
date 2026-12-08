<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ContractService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — Sonderzahlung „mit Auswirkung“ in einem Jahresplan mit genannten Terminen. Ihre Zeile erbt die Termine des
 * Plans (effectiveAdvanceSchedule). Im Jahr der Sonderzahlung gilt der neue Betrag an den Terminen ab ihrem Stichtag,
 * danach an allen Terminen des Plans, jährlich zu denselben Tagen, bis eine neue Zeile kommt. Bis v3.13 wiederholte die
 * Zeile nur die Termine ab ihrem Stichtag: Mit einem neuen Betrag ab Juli fehlten im Jahr danach die Raten von Februar bis
 * Juni, und nach dem letzten Termin zählte sie monatlich ab dem Stichtag. Kurze Pläne (D1) und gespeicherte Zeilen bleiben,
 * wie sie sind.
 *
 * Erfundener Haushalt: Strom ab 01.01.2026, 100 kWh je Monat, 30 ct/kWh, 10 € Grundpreis (40 € Kosten im Monat),
 * Abrechnungsjahr ab 01.01. Alle Erwartungen mit der Hand gerechnet, im Kommentar daneben.
 */
#[CoversClass(ContractService::class)]
final class SpecialPaymentPlanDatesTest extends ServiceTestCase
{
    /** elf Termine, 15.02. bis 15.12.2026 (die Rechnung kommt im Januar) */
    private const ELEVEN = ['2026-02-15', '2026-03-15', '2026-04-15', '2026-05-15', '2026-06-15', '2026-07-15', '2026-08-15',
        '2026-09-15', '2026-10-15', '2026-11-15', '2026-12-15'];
    private string $meterId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->setMeterDevices('strom', [['id' => 'd_s1', 'serial' => null, 'installed_on' => '2026-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->settings->set(['billing_cycle_anchor_strom' => '01-01']);
        // am Monatsersten vom 01.01.2026 bis 01.06.2027, je 100 kWh
        $rows = [];
        for ($i = 0; $i <= 17; $i++) {
            $rows[] = ['date' => date('Y-m-d', (int)strtotime("2026-01-01 +$i months")), 'counter' => 100.0 * $i, 'device_id' => 'd_s1'];
        }
        $this->setReadings('strom', $this->meterId, $rows);
    }

    /**
     * @param list<array<string,mixed>> $plan
     * @param list<array{0:float,1:string}> $specials [neuer Abschlag, ab]
     */
    private function contract(array $plan, array $specials, string $start = '2026-01-01'): array
    {
        $sp = [];
        foreach ($specials as $n => [$amount, $from]) {
            $sp[] = ['date' => ContractService::addMonthsClamped($from, -1), 'kind' => $n % 2 === 0 ? 'nachzahlung_mit' : 'rueckzahlung_mit',
                'amount_eur' => 50.0, 'new_advance_eur' => $amount, 'advance_from' => $from];
        }
        return $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Stadtwerke Musterstadt', 'start' => $start,
            'working_prices' => [['from' => $start, 'ct_per_kwh' => 30.0]],
            'base_prices' => [['from' => $start, 'eur_per_month' => 10.0]],
            'advance_payments' => $plan, 'special_payments' => $sp]);
    }

    /** @return list<array{date:string, amount_eur:float}> */
    private function rates(array $contract, string $from, string $toExcl): array
    {
        return ContractService::installments($this->contracts->effectiveAdvanceSchedule($contract), $from, $toExcl);
    }

    /** @param list<array{date:string, amount_eur:float}> $rates */
    private static function sum(array $rates): float
    {
        return round(array_sum(array_column($rates, 'amount_eur')), 2);
    }

    private function card(string $today): array
    {
        return $this->consumption->contractStatus('strom', $this->meters->get('strom', $this->meterId), $today)['contracts'][0];
    }

    // ── Die Regel ─────────────────────────────────────────────────────────

    public function testTheRowOfASpecialPaymentRepeatsAllDatesOfThePlanInTheFollowingYear(): void
    {
        // elf Termine zu 80 €, ab 01.07.2026 95 €: zwischen dem 01.07.2026 und dem 01.08.2027 die sechs Termine ab Juli 2026
        // und alle Termine bis Juli 2027, zwölf Raten zu 95 € = 1.140 € (bis v3.13: 15.07. bis 15.12.2026 und 15.07.2027,
        // sieben Raten = 665 €; vom 15.02. bis 15.06.2027 fehlten fünf)
        $c = $this->contract([['from' => '2026-01-01', 'amount_eur' => 80.0, 'due_dates' => self::ELEVEN]], [[95.0, '2026-07-01']]);
        $rates = $this->rates($c, '2026-07-01', '2027-08-01');
        self::assertSame(['2026-07-15', '2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15', '2026-12-15',
            '2027-02-15', '2027-03-15', '2027-04-15', '2027-05-15', '2027-06-15', '2027-07-15'], array_column($rates, 'date'));
        self::assertSame([95.0], array_values(array_unique(array_column($rates, 'amount_eur'))));
        self::assertSame(1140.0, self::sum($rates));
        self::assertSame([], array_filter($rates, fn($r) => array_key_exists('assumed', $r)), 'ein Jahresplan nimmt nichts an');
        // Orakel: die Termine sind die des Plans ohne Sonderzahlung, nur der Betrag ist neu
        $plain = ContractService::installments([['from' => '2026-01-01', 'amount_eur' => 80.0, 'due_dates' => self::ELEVEN]], '2026-07-01', '2027-08-01');
        self::assertSame(array_column($plain, 'date'), array_column($rates, 'date'));
        // das Jahr der Sonderzahlung wie bisher: 15.02. bis 15.06. zu 80 €, 15.07. bis 15.12. zu 95 € = 400 + 570 = 970 €
        $year = $this->rates($c, '2026-01-01', '2027-01-01');
        self::assertSame(self::ELEVEN, array_column($year, 'date'));
        self::assertSame([80.0, 80.0, 80.0, 80.0, 80.0, 95.0, 95.0, 95.0, 95.0, 95.0, 95.0], array_column($year, 'amount_eur'));
        self::assertSame(970.0, self::sum($year));
        // aus einem Jahresplan wird kein kurzer
        $row = ContractService::planRowOn($this->contracts->effectiveAdvanceSchedule($c), '2026-07-01');
        self::assertNull(ContractService::shortPlan($row));
        self::assertNull(ContractService::planEnd($this->contracts->effectiveAdvanceSchedule($c)));
    }

    public function testTheBalanceInTheFollowingYearCountsTheRatesBeforeTheStart(): void
    {
        $this->contract([['from' => '2026-01-01', 'amount_eur' => 80.0, 'due_dates' => self::ELEVEN]], [[95.0, '2026-07-01']]);
        $row = $this->card('2027-03-01');
        // Abrechnungsjahr 2027, Stand 01.03.: Kosten Januar und Februar 2 × 40 € = 80 €, bezahlt 15.02. = 95 €, Saldo −15 €
        // (bis v3.13: 0 € bezahlt, Saldo +80 €); offen 15.03. bis 15.12. = 10 × 95 € = 950 € (bis v3.13: Juli bis Dezember,
        // 570 €); erwartet 12 × 40 € − 11 × 95 € = 480 − 1.045 = −565 € (bis v3.13: 480 − 570 = −90 €); Vorschlag
        // (400 € Kosten bis Dezember − 15 € Guthaben) ÷ 10 Raten = 38,50 € → 39 € (bis v3.13: 480 ÷ 6 = 80 €)
        self::assertSame('2027-01-01', $row['balance_from']);
        self::assertEqualsWithDelta(95.0, (float)$row['advance_paid'], 0.001);
        self::assertEqualsWithDelta(-15.0, (float)$row['current_balance'], 0.001);
        self::assertEqualsWithDelta(950.0, (float)$row['advance_remaining'], 0.001);
        self::assertEqualsWithDelta(-565.0, (float)$row['projected_end_balance'], 0.001);
        self::assertSame(10, $row['months_left']);
        self::assertEqualsWithDelta(39.0, (float)$row['suggested_advance'], 0.001);
        self::assertSame(['2027-03-15', '2027-04-15', '2027-05-15', '2027-06-15', '2027-07-15', '2027-08-15'], $row['next_advance_dates']);
        self::assertArrayNotHasKey('advance_plan_end', $row, 'ein Jahresplan endet nicht');
        // dasselbe im Abrechnungsjahr 2027
        $periods = $this->periods()->forTarget('strom', $this->meters->get('strom', $this->meterId), false, '2027-03-01')['periods'];
        $p2027 = array_values(array_filter($periods, fn($p) => ($p['from'] ?? '') === '2027-01-01'))[0] ?? null;
        self::assertNotNull($p2027, json_encode(array_column($periods, 'from')));
        self::assertEqualsWithDelta(95.0, (float)$p2027['advances'], 0.001);
        self::assertEqualsWithDelta(-15.0, (float)$p2027['balance'], 0.001);
    }

    public function testFourQuarterlyDatesWithANewAmountFromTheThird(): void
    {
        // 15.02., 15.05., 15.08., 15.11.2026 zu 300 €, ab 01.08.2026 250 € (ab dem dritten Termin)
        $c = $this->contract([['from' => '2026-01-01', 'amount_eur' => 300.0, 'due_dates' => ['2026-02-15', '2026-05-15', '2026-08-15', '2026-11-15']]],
            [[250.0, '2026-08-01']]);
        // 2026 wie bisher: 300 + 300 + 250 + 250 = 1.100 €
        $y2026 = $this->rates($c, '2026-01-01', '2027-01-01');
        self::assertSame([['2026-02-15', 300.0], ['2026-05-15', 300.0], ['2026-08-15', 250.0], ['2026-11-15', 250.0]],
            array_map(fn($r) => [$r['date'], $r['amount_eur']], $y2026));
        // 2027 alle vier Termine zu 250 € = 1.000 € (bis v3.13: nur 15.08. und 15.11.2027 = 500 €)
        $y2027 = $this->rates($c, '2027-01-01', '2028-01-01');
        self::assertSame(['2027-02-15', '2027-05-15', '2027-08-15', '2027-11-15'], array_column($y2027, 'date'));
        self::assertSame(1000.0, self::sum($y2027));
        // Saldo am 01.03.2027: Kosten 80 €, bezahlt 250 €, Saldo −170 €; offen 15.05., 15.08., 15.11. = 750 €; erwartet
        // 480 − 1.000 = −520 € (bis v3.13: 480 − 500 = −20 €); Vorschlag (400 − 170) ÷ 3 = 76,67 € → 77 € je Termin
        $row = $this->card('2027-03-01');
        self::assertEqualsWithDelta(250.0, (float)$row['advance_paid'], 0.001);
        self::assertEqualsWithDelta(-170.0, (float)$row['current_balance'], 0.001);
        self::assertEqualsWithDelta(750.0, (float)$row['advance_remaining'], 0.001);
        self::assertEqualsWithDelta(-520.0, (float)$row['projected_end_balance'], 0.001);
        self::assertEqualsWithDelta(77.0, (float)$row['suggested_advance'], 0.001);
        self::assertSame(3, $row['current_advance_every_months']);
    }

    public function testADateAtTheMonthEndIsClampedInTheFollowingYear(): void
    {
        // zwölf Termine am Monatsende, 31.03.2027 bis 29.02.2028 (Schaltjahr), ab 01.10.2027 neuer Betrag 70 €: im Jahr
        // danach 31.03.2028 bis 31.01.2029 und 28.02.2029 (auf das Monatsende geklemmt, kein 01.03.2029)
        $ends = ['2027-03-31', '2027-04-30', '2027-05-31', '2027-06-30', '2027-07-31', '2027-08-31', '2027-09-30', '2027-10-31',
            '2027-11-30', '2027-12-31', '2028-01-31', '2028-02-29'];
        $c = $this->contract([['from' => '2027-03-01', 'amount_eur' => 60.0, 'due_dates' => $ends]], [[70.0, '2027-10-01']], '2027-03-01');
        $rates = $this->rates($c, '2028-03-01', '2029-03-01');
        self::assertSame(['2028-03-31', '2028-04-30', '2028-05-31', '2028-06-30', '2028-07-31', '2028-08-31', '2028-09-30', '2028-10-31',
            '2028-11-30', '2028-12-31', '2029-01-31', '2029-02-28'], array_column($rates, 'date'));
        self::assertSame([70.0], array_values(array_unique(array_column($rates, 'amount_eur'))));
        // Orakel: dieselben Tage wie der Plan ohne Sonderzahlung
        $plain = ContractService::installments([['from' => '2027-03-01', 'amount_eur' => 60.0, 'due_dates' => $ends]], '2028-03-01', '2029-03-01');
        self::assertSame(array_column($plain, 'date'), array_column($rates, 'date'));
    }

    public function testASecondSpecialPaymentInTheFollowingYear(): void
    {
        // 95 € ab 01.07.2026, 110 € ab 01.03.2027. 2027: 15.02. zu 95 € (die erste Zeile bis zum 01.03.), 15.03. bis 15.12. zu
        // 110 € = 95 + 1.100 = 1.195 € (bis v3.13: kein 15.02., dafür 01.03. bis 01.12.2027 zu 110 € monatlich ab dem
        // Stichtag = 1.100 €, alle am Ersten)
        $c = $this->contract([['from' => '2026-01-01', 'amount_eur' => 80.0, 'due_dates' => self::ELEVEN]], [[95.0, '2026-07-01'], [110.0, '2027-03-01']]);
        $y2027 = $this->rates($c, '2027-01-01', '2028-01-01');
        self::assertSame([['2027-02-15', 95.0], ['2027-03-15', 110.0], ['2027-04-15', 110.0], ['2027-05-15', 110.0], ['2027-06-15', 110.0],
            ['2027-07-15', 110.0], ['2027-08-15', 110.0], ['2027-09-15', 110.0], ['2027-10-15', 110.0], ['2027-11-15', 110.0], ['2027-12-15', 110.0]],
            array_map(fn($r) => [$r['date'], $r['amount_eur']], $y2027));
        self::assertSame(1195.0, self::sum($y2027));
        // 2026 unverändert: 5 × 80 + 6 × 95 = 970 €
        self::assertSame(970.0, self::sum($this->rates($c, '2026-01-01', '2027-01-01')));
    }

    public function testASpecialPaymentAfterTheLastDateTakesTheDatesOfThePlan(): void
    {
        // die Rechnung im Januar, neuer Abschlag 95 € ab 01.02.2027: 2027 die elf Termine des Plans, 15.02. bis 15.12. =
        // 1.045 € (bis v3.13: monatlich am Ersten ab dem Stichtag, 01.02. bis 01.12.2027 und 01.01.2028, zwölf Raten im Jahr)
        $c = $this->contract([['from' => '2026-01-01', 'amount_eur' => 80.0, 'due_dates' => self::ELEVEN]], [[95.0, '2027-02-01']]);
        $y2027 = $this->rates($c, '2027-01-01', '2028-01-01');
        self::assertSame(array_map(fn($d) => '2027' . substr($d, 4), self::ELEVEN), array_column($y2027, 'date'));
        self::assertSame(1045.0, self::sum($y2027));
        // im Januar 2028 keine Rate, danach wieder ab dem 15.02.
        self::assertSame(['2028-02-15'], array_column($this->rates($c, '2028-01-01', '2028-03-01'), 'date'));
        // die Rechte-Prüfung sieht dieselbe Rate und dieselbe Zahl je Jahr
        $next = \Energietracker\Services\Rights\ContractChecks::nextRate($this->contracts->effectiveAdvanceSchedule($c), '2027-03-01');
        self::assertSame(['2027-03-15', 95.0, 11], [$next['due'], $next['amount_eur'], $next['per_year']]);
    }

    // ── Was bleibt, wie es ist ────────────────────────────────────────────

    public function testAShortPlanWithASpecialPaymentStaysAsBefore(): void
    {
        // kurzer Plan nach einem Einzug: 60 € am 15.07. bis 15.11.2026, ab 01.09.2026 75 €. Die Zeile der Sonderzahlung ist
        // die letzte: die genannten Termine ab ihrem Stichtag, danach im Takt des Plans angenommen (D1)
        $plan = [['from' => '2026-07-01', 'amount_eur' => 60.0, 'due_dates' => ['2026-07-15', '2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15']]];
        $c = $this->contract($plan, [[75.0, '2026-09-01']], '2026-07-01');
        $rates = $this->rates($c, '2026-07-01', '2027-03-01');
        self::assertSame([['2026-07-15', 60.0, false], ['2026-08-15', 60.0, false], ['2026-09-15', 75.0, false], ['2026-10-15', 75.0, false],
            ['2026-11-15', 75.0, false], ['2026-12-15', 75.0, true], ['2027-01-15', 75.0, true], ['2027-02-15', 75.0, true]],
            array_map(fn($r) => [$r['date'], $r['amount_eur'], !empty($r['assumed'])], $rates));
        self::assertSame(['end' => '2026-11-15', 'assumed_from' => '2026-12-15'], ContractService::planEnd($this->contracts->effectiveAdvanceSchedule($c)));
        // mit einem neuen Plan ab 01.09.2027 ist sie eine mittlere Zeile: wie bisher nur die genannten Termine ab ihrem
        // Stichtag, nichts angenommen, und im Jahr danach kein 15.07. oder 15.08.2027 (die Termine vor ihrem Stichtag)
        $c = $this->contracts->update('strom', $c['id'], ['advance_payments' => [...$plan, ['from' => '2027-09-01', 'amount_eur' => 70.0]]]);
        $rates = $this->rates($c, '2026-07-01', '2027-09-01');
        self::assertSame(['2026-07-15', '2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15'], array_column($rates, 'date'));
        self::assertSame([], array_filter($rates, fn($r) => array_key_exists('assumed', $r)));
    }

    public function testAStoredRowWithDatesBeforeItsStartStaysAsBefore(): void
    {
        // Eine gespeicherte Zeile mit Terminen vor ihrem Beginn (an der Prüfung vorbei, etwa aus einem Backup) ist keine
        // Sonderzahlung: Sie wiederholt wie bisher nur die Termine ab ihrem Beginn (15.07.2027, kein 15.02. bis 15.06.)
        $c = $this->contract([['from' => '2026-01-01', 'amount_eur' => 80.0, 'due_dates' => self::ELEVEN]], []);
        $all = $this->store->read('strom/contracts.json', []);
        $all[0]['advance_payments'][] = ['from' => '2026-07-01', 'amount_eur' => 95.0, 'due_dates' => self::ELEVEN];
        $this->store->write('strom/contracts.json', $all);
        $plan = $this->contracts->effectiveAdvanceSchedule($this->contracts->get('strom', (string)$c['id']));
        self::assertSame([], array_filter($plan, fn($r) => array_key_exists(ContractService::INHERITED_DATES, $r)), 'kein Merker');
        self::assertSame(['2026-07-15', '2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15', '2026-12-15', '2027-07-15'],
            array_column(ContractService::installments($plan, '2026-07-01', '2027-08-01'), 'date'));
    }

    public function testOnlyTheRowOfASpecialPaymentWithDatesCarriesTheMarker(): void
    {
        // monatlich ohne Termine und alle zwei Monate ohne Termine: Die Zeile der Sonderzahlung bleibt Feld für Feld wie bisher
        $c = $this->contract([['from' => '2026-01-01', 'amount_eur' => 150.0, 'every_months' => 2]], [[170.0, '2026-07-01']]);
        self::assertSame([['from' => '2026-01-01', 'amount_eur' => 150.0, 'every_months' => 2], ['from' => '2026-07-01', 'amount_eur' => 170.0, 'every_months' => 2]],
            $this->contracts->effectiveAdvanceSchedule($c));
        $c = $this->contracts->update('strom', $c['id'], ['advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 80.0]]]);
        self::assertSame([['from' => '2026-01-01', 'amount_eur' => 80.0], ['from' => '2026-07-01', 'amount_eur' => 170.0]],
            $this->contracts->effectiveAdvanceSchedule($c));
        // mit Terminen: der Merker an der Zeile der Sonderzahlung, nie an einer gespeicherten Zeile
        $c = $this->contracts->update('strom', $c['id'], ['advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 80.0, 'due_dates' => self::ELEVEN]]]);
        $plan = $this->contracts->effectiveAdvanceSchedule($c);
        self::assertSame([false, true], array_map(fn($r) => !empty($r[ContractService::INHERITED_DATES]), $plan));
        self::assertSame(self::ELEVEN, $plan[1]['due_dates']);
    }

    // ── Gemeinsame Fälle und Doku ─────────────────────────────────────────

    /** Dieselben Fälle wie die Oberfläche (tests/abschlaege.test.mjs): Takt der geerbten Zeile und ihre Raten. */
    public function testTheSharedCasesOfSpecialPayments(): void
    {
        $cases = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/advance-plans.json'), true, 512, JSON_THROW_ON_ERROR)['special_payments'];
        self::assertGreaterThanOrEqual(4, count($cases));
        foreach ($cases as $i => $case) {
            $this->store->write('strom/contracts.json', []);
            $c = $this->contract([['from' => $case['from'], 'amount_eur' => 80.0, 'due_dates' => $case['dates']]], [[95.0, $case['advance_from']]], $case['from']);
            $plan = $this->contracts->effectiveAdvanceSchedule($c);
            self::assertSame($case['every'], ContractService::shortPlan(ContractService::planRowOn($plan, $case['advance_from']))['every'] ?? null, $case['name']);
            self::assertSame($case['rates'], array_column(ContractService::installments($plan, $case['rates_from'], $case['rates_to']), 'date'), $case['name']);
        }
    }

    /** Die Doku nennt die Regel, wie die App rechnet (der Fall aus dem ersten Test). */
    public function testTheDocsNameTheRuleAsTheAppDoes(): void
    {
        $read = fn(string $f): string => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . "/docs/$f"));
        foreach (['verstehen/10-sonderzahlungen.md', 'referenz/datenmodell.md', 'anleitungen/jahresabrechnung.md'] as $f) {
            self::assertStringContainsString('Jahr danach an allen Terminen des Plans', $read($f), $f);
        }
        foreach (['en/verstehen/10-sonderzahlungen.md', 'en/referenz/datenmodell.md', 'en/anleitungen/jahresabrechnung.md'] as $f) {
            self::assertStringContainsString('year after on all dates of the plan', $read($f), $f);
        }
        // das Beispiel: neuer Abschlag ab Juli, im Jahr danach auch die Raten vom 15.02. bis 15.06.
        self::assertStringContainsString('auch die vom 15.02. bis 15.06.', $read('verstehen/10-sonderzahlungen.md'));
        self::assertStringContainsString('those from 15 Feb to 15 Jun', $read('en/verstehen/10-sonderzahlungen.md'));
        $c = $this->contract([['from' => '2026-01-01', 'amount_eur' => 80.0, 'due_dates' => self::ELEVEN]], [[95.0, '2026-07-01']]);
        self::assertSame(['2027-02-15', '2027-03-15', '2027-04-15', '2027-05-15', '2027-06-15'], array_column($this->rates($c, '2027-01-01', '2027-07-01'), 'date'));
    }

    private function periods(): \Energietracker\Services\BillingPeriodService
    {
        $bills = new \Energietracker\Services\BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        return new \Energietracker\Services\BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
    }
}
