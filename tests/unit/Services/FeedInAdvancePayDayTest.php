<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\FeedInPayoutService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;

/**
 * v3.15.0 (#128) — Wann ein Abschlag der Einspeisung gezahlt ist. Der Netzbetreiber zahlt „monatlich jeweils zum 15.
 * Kalendertag für den Vormonat“ (§ 26 Abs. 1 EEG): Der Abschlag für Januar kommt am 15. Februar. „Bereits ausgezahlt“,
 * der Saldo bis heute („Noch offen“) und alles, was diese Zahlen liest (`/api/summary`, KI), zählen einen Abschlag erst ab
 * diesem Tag. Die Erwartung zur Abrechnung rechnet weiter alle zwölf Abschläge des Kalenderjahres; der für Dezember kommt
 * am 15. Januar und gehört ins alte Jahr. Bis dahin zählte der Abschlag des laufenden Monats schon ab seinem Ersten.
 *
 * Handrechnung am Schaufenster (Plan 35 € ab 01.01.2026, Abrechnungsjahr 01.01. bis 31.12.): gezahlt bis zum Tag sind so
 * viele Abschläge, wie 15. seit dem 15.02.2026 vergangen sind (der Tag selbst zählt mit).
 */
final class FeedInAdvancePayDayTest extends ServiceTestCase
{
    use ReportFixture;

    private const U = 'pv_einspeisung';
    private const PV = 'm_pv_einspeisung_main';
    private const CID = 'c_pv_eeg_2023';

    private function showcase(): void
    {
        $this->importPersona('demo');
        $this->store->write('feed_in_payouts.json', []);
        $this->consumption->attachFeedInPayouts(new FeedInPayoutService($this->store, $this->meters, $this->i18n));
        $plan = array_map(fn($r) => [(string)$r['from'], (float)$r['amount_eur']],
            array_values(array_filter($this->store->read(self::U . '/contracts.json', []), fn($c) => ($c['id'] ?? null) === self::CID))[0]['advance_payments']);
        self::assertSame([['2026-01-01', 35.0]], $plan, 'Vorbedingung: der Plan des Schaufensters');
    }

    private function row(string $today): array
    {
        $rows = $this->consumption->contractStatus(self::U, $this->meters->get(self::U, self::PV), $today)['contracts'];
        return array_values(array_filter($rows, fn($r) => !empty($r['is_current'])))[0];
    }

    /** @return list<array{string, float}> Stichtag, gezahlt bis dahin */
    private static function days(): array
    {
        return [
            ['2026-01-20', 0.0],     // Januar kommt erst am 15.02.
            ['2026-02-14', 0.0],
            ['2026-02-15', 35.0],    // Januar, am Zahltag selbst
            ['2026-02-16', 35.0],
            ['2026-06-14', 140.0],   // Januar bis April
            ['2026-06-20', 175.0],   // Januar bis Mai
            ['2026-12-23', 385.0],   // Januar bis November; Dezember kommt am 15.01.2027
        ];
    }

    /** Mit Wettermodell (Saldo nach Kalender): „Bereits ausgezahlt“, Abschläge bis heute und „Noch offen“. */
    public function testAnAdvanceCountsAsPaidFromThe15thOfTheFollowingMonth(): void
    {
        $this->showcase();
        $this->consumption->setPvWeather(null, null, true);
        foreach (self::days() as [$day, $paid]) {
            $r = $this->row($day);
            self::assertSame('forecast', $r['projection_method'], $day);
            self::assertTrue($r['feed_in_plan'], $day);
            self::assertSame($paid, (float)$r['payouts']['paid_to_date'], "Bereits ausgezahlt am $day");
            self::assertSame($paid, (float)$r['advance_paid'], "Abschläge bis heute am $day");
            // Noch offen = Vergütung bis heute − gezahlte Abschläge (die Einspeisung hat keine Sonderzahlungen)
            self::assertEqualsWithDelta((float)$r['cost_to_date'] - $paid, (float)$r['current_balance'], 0.005, "Saldo am $day");
            self::assertEqualsWithDelta((float)$r['current_balance'], (float)$r['payouts']['open'], 0.005, "offen am $day");
            // die Erwartung zur Abrechnung: alle zwölf Abschläge des Jahres, gleich an jedem Tag
            self::assertSame(420.0, round((float)$r['advance_paid'] + (float)$r['advance_remaining'], 2), "zwölf Abschläge am $day");
            // „Saldo am ‹Ablesung›“ (KI): die Abschläge, die vor dem Ablesetag gezahlt sind
            $m = $r['balance_measured'] ?? null;
            if (is_array($m)) {
                $before = 0;
                for ($p = new \DateTimeImmutable('2026-02-15'); $p->format('Y-m-d') < (string)$m['until']; $p = $p->modify('+1 month')) $before++;
                self::assertSame(35.0 * $before, (float)$m['advance'], "Saldo am {$m['until']} (Stand $day)");
                $measured = ($measured ?? 0) + 1;
            }
        }
        self::assertGreaterThan(0, $measured ?? 0, 'mindestens ein Tag mit „Saldo am ‹Ablesung›“');
    }

    /**
     * Die Erwartung zur Abrechnung hängt nicht davon ab, wann ein Abschlag gezahlt ist: Vergütung des Jahres (Erwartung
     * ohne Plan) minus zwölf Abschläge, an jedem Tag, vor und nach dem 15. Das Urteil („Abschlag zu niedrig/zu hoch“) folgt ihr.
     */
    public function testTheOutlookToTheBillCountsAllTwelveAdvances(): void
    {
        $this->showcase();
        $this->consumption->setPvWeather(null, null, true);
        $with = [];
        foreach (['2026-01-20', '2026-06-14', '2026-06-16', '2026-12-23'] as $day) $with[$day] = $this->row($day);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => []]);
        foreach ($with as $day => $r) {
            $without = $this->row($day);
            self::assertArrayNotHasKey('feed_in_plan', $without, $day);
            self::assertEqualsWithDelta((float)$without['projected_end_balance'] - 420.0, (float)$r['projected_end_balance'], 0.005, "erwartet am $day");
            $p = (float)$r['projected_end_balance'];
            self::assertSame($p > 5 ? 'payout' : ($p < -5 ? 'reclaim' : 'balanced'), $r['verdict'], $day);
            // Noch offen ohne Plan: der ganze Anspruch bis heute; mit Plan dieser minus die gezahlten Abschläge
            self::assertEqualsWithDelta((float)$without['current_balance'] - (float)$r['payouts']['paid_to_date'], (float)$r['current_balance'], 0.005, "Saldo am $day");
        }
    }

    /**
     * Jahreswechsel: Der Abschlag für Dezember 2026 kommt am 15.01.2027 und gehört zum Abrechnungsjahr 2026. Im neuen Jahr ist
     * bis zum 14.02.2027 noch nichts gezahlt; am 15.02.2027 kommt der für Januar.
     */
    public function testTheTurnOfTheYear(): void
    {
        $this->showcase();
        $this->consumption->setPvWeather(null, null, true);
        foreach ([['2027-01-15', 0.0], ['2027-02-14', 0.0], ['2027-02-15', 35.0]] as [$day, $paid]) {
            $r = $this->row($day);
            self::assertSame(['2027-01-01', '2027-12-31'], [$r['balance_from'], $r['settle_on']], $day);
            self::assertSame($paid, (float)$r['payouts']['paid_to_date'], "Bereits ausgezahlt am $day");
            self::assertSame($paid, (float)$r['advance_paid'], "Abschläge bis heute am $day");
        }
    }

    /** Länderkern: in DE der 15. des Folgemonats (§ 26 Abs. 1 EEG), am Jahreswechsel im neuen Jahr; ohne eigenes Modul null. */
    public function testThePayDayComesFromTheCountryCore(): void
    {
        $de = \Energietracker\Country\Registry::for('DE')->deadlines();
        self::assertSame('2026-02-15', $de->feedInAdvancePaidOn('2026-01'));
        self::assertSame('2027-01-15', $de->feedInAdvancePaidOn('2026-12'));
        self::assertSame('2028-03-15', $de->feedInAdvancePaidOn('2028-02'));
        self::assertNull($de->feedInAdvancePaidOn('2026-13'));
        self::assertNull($de->feedInAdvancePaidOn('2026-01-01'));
        self::assertNull(\Energietracker\Country\Registry::for('AT')->deadlines()->feedInAdvancePaidOn('2026-01'));
    }

    /** Außerhalb Deutschlands (kein Zahltag im Länderkern) zählt ein Abschlag wie bis dahin ab dem Ersten seines Monats. */
    public function testOutsideGermanyAnAdvanceCountsFromTheFirstOfItsMonth(): void
    {
        $this->showcase();
        $this->consumption->setPvWeather(null, null, true);
        $this->settings->set(['country' => 'AT']);
        foreach ([['2026-01-20', 35.0], ['2026-02-14', 70.0], ['2026-06-20', 210.0]] as [$day, $paid]) {
            self::assertSame($paid, (float)$this->row($day)['advance_paid'], $day);
        }
    }

    /**
     * L-SK3 F-SK1-2: Nennt der Plan eigene Termine (oder einen Rhythmus), zählt jede Rate an ihrem Termin, nicht noch einmal
     * verschoben. Die Einstellung „Abschlag zählen: ganze Rate am Fälligkeitstag“ gilt für alle Verträge und ist kein Zahltag
     * des Netzbetreibers: Die Rate für Januar ist auch dann erst am 15. Februar gezahlt.
     */
    public function testOwnDatesOfThePlanAndTheDueDaySetting(): void
    {
        $this->showcase();
        $this->consumption->setPvWeather(null, null, true);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => [
            ['from' => '2026-01-01', 'amount_eur' => 35, 'due_dates' => ['2026-01-10', '2026-02-10', '2026-03-10', '2026-04-10', '2026-05-10',
                '2026-06-10', '2026-07-10', '2026-08-10', '2026-09-10', '2026-10-10', '2026-11-10', '2026-12-10']]]]);
        foreach ([['2026-01-09', 0.0], ['2026-01-10', 35.0], ['2026-02-14', 70.0]] as [$day, $paid]) {
            self::assertSame($paid, (float)$this->row($day)['advance_paid'], "eigene Termine am $day");
        }
        $this->contracts->update(self::U, self::CID, ['advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 105, 'every_months' => 3]]]);
        foreach ([['2026-01-01', 105.0], ['2026-03-31', 105.0], ['2026-04-01', 210.0]] as [$day, $paid]) {
            self::assertSame($paid, (float)$this->row($day)['advance_paid'], "Rhythmus am $day");
        }
        $this->contracts->update(self::U, self::CID, ['advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 35]]]);
        $this->settings->set(['advance_counting' => 'due_day', 'advance_due_day' => 1]);
        foreach (self::days() as [$day, $paid]) {
            $r = $this->row($day);
            self::assertSame($paid, (float)$r['advance_paid'], "Fälligkeitstag 1 am $day");
            self::assertSame(420.0, round((float)$r['advance_paid'] + (float)$r['advance_remaining'], 2), "zwölf Abschläge am $day");
        }
    }

    /**
     * Ein Einspeisevertrag, der mitten im Jahr endet (Folgevertrag ab 01.07.): Der Abschlag für Juni kommt am 15.07., nach
     * seinem Ende. Verglichen wird mit dem echten Heute, nicht mit dem letzten Tag des Vertrags: Am 20.07. ist er gezahlt.
     */
    public function testAContractThatEndsInTheMiddleOfTheYear(): void
    {
        $this->showcase();
        $this->consumption->setPvWeather(null, null, true);
        $this->contracts->update(self::U, self::CID, ['end' => '2026-06-30']);
        $this->contracts->create(self::U, ['meter_id' => self::PV, 'provider' => 'Netzbetreiber', 'start' => '2026-07-01',
            'working_prices' => [['from' => '2026-07-01', 'ct_per_kwh' => 7.5]], 'advance_payments' => [['from' => '2026-07-01', 'amount_eur' => 35]]]);
        $old = fn(string $day) => array_values(array_filter($this->consumption->contractStatus(self::U, $this->meters->get(self::U, self::PV), $day)['contracts'],
            fn($r) => ($r['contract_id'] ?? null) === self::CID))[0];
        foreach ([['2026-07-10', 175.0], ['2026-07-15', 210.0], ['2026-12-23', 210.0]] as [$day, $paid]) {
            $r = $old($day);
            self::assertTrue($r['is_past'], $day);
            self::assertSame($paid, (float)$r['advance_paid'], "alter Vertrag am $day");
            self::assertSame(210.0, round((float)$r['advance_paid'] + (float)($r['advance_remaining'] ?? 0.0), 2), "sechs Abschläge am $day");
        }
    }

    /**
     * Ohne Wettermodell (Mittel der abgelesenen Monate) reicht die Vergütung nur bis zur letzten Ablesung. „Bereits
     * ausgezahlt“ ist trotzdem das Geld auf dem Konto bis heute, dieselbe Regel (L-SK2: einheitlich für jedes Modell).
     * „Noch offen“ rechnet über dasselbe Fenster wie die Vergütung: die Abschläge, die vor dem Ablesetag gezahlt sind
     * (L-SK3 F-SK1-3). Liegt die Ablesung vor heute, nennt `feed_in_window` beide; die Erwartung zählt alle zwölf Abschläge.
     * v3.15.1 (#136) — sind im Abrechnungsjahr weniger Tage gemessen als offen, gibt es keine Erwartung (FeedInOutlookTest).
     */
    public function testAlreadyPaidWithoutTheWeatherModel(): void
    {
        $this->showcase();
        $this->consumption->setPvWeather(null, null, false);
        // v3.15.1 (#136) — zwei Ablesungen nach dem Stand der Beispieldaten (31.05.), damit es Tage mit Erwartung gibt
        $readings = $this->store->read(self::U . '/readings.json', []);
        $last = array_values(array_filter($readings, fn($r) => ($r['meter_id'] ?? null) === self::PV));
        $last = end($last);
        foreach ([['2026-08-01', 900.0], ['2026-12-01', 1700.0]] as [$date, $more]) {
            $readings[] = ['id' => "r_test_$date", 'date' => $date, 'counter' => (float)$last['counter'] + $more] + $last;
        }
        $this->store->write(self::U . '/readings.json', $readings);
        $windows = 0; $withOutlook = 0; $withoutOutlook = 0;
        foreach ([...self::days(), ['2026-08-20', 245.0]] as [$day, $paid]) {   // 20.08.: Januar bis Juli gezahlt
            $r = $this->row($day);
            self::assertSame('flat_average', $r['projection_method'], $day);
            self::assertSame($paid, (float)$r['payouts']['paid_to_date'], "Bereits ausgezahlt am $day");
            $win = $r['feed_in_window'] ?? null;
            if ($win === null) {
                self::assertSame($paid, (float)$r['advance_paid'], "ein Fenster am $day");
                continue;
            }
            $windows++;
            self::assertLessThan($day, $win['until'], $day);
            self::assertSame($paid, (float)$win['advance_paid_today'], $day);
            // gezahlt vor dem Ablesetag: je 35 € für jeden 15. seit dem 15.02.2026 vor `until`
            $before = 0;
            for ($m = new \DateTimeImmutable('2026-02-15'); $m->format('Y-m-d') < $win['until']; $m = $m->modify('+1 month')) $before++;
            self::assertSame(35.0 * $before, (float)$r['advance_paid'], "Abschläge bis zur Ablesung am $day");
            self::assertEqualsWithDelta((float)$r['actual_cost'] - 35.0 * $before, (float)$r['current_balance'], 0.005, "Noch offen bis zur Ablesung am $day");
            self::assertEqualsWithDelta((float)$r['current_balance'], (float)$r['payouts']['open'], 0.005, $day);
            // v3.15.1 (#136) — weniger Tage gemessen (01.01. bis zur Ablesung) als offen (bis 31.12.): kein Betrag
            $days = fn(string $a, string $b): int => (int)(new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($b))->days;
            if ($days('2026-01-01', max('2026-01-01', $win['until'])) < $days(max('2026-01-01', $win['until']), '2027-01-01')) {
                $withoutOutlook++;
                self::assertSame([null, null, true], [$r['projected_end_balance'], $r['verdict'], $r['feed_in_outlook_missing'] ?? null], "keine Erwartung am $day");
                continue;
            }
            $withOutlook++;
            // Erwartung: Vergütung der abgelesenen Monate + Mittel je Monat × Rest ab der Ablesung (tagesgenau) − zwölf Abschläge
            $rest = 0.0;
            for ($m = new \DateTimeImmutable(substr($win['until'], 0, 7) . '-01'); $m->format('Y') === '2026'; $m = $m->modify('+1 month')) {
                $from = max($win['until'], $m->format('Y-m-d'));
                $rest += (new \DateTimeImmutable($from))->diff($m->modify('+1 month'))->days / (int)$m->format('t');
            }
            $avg = (int)$r['months_actual'] > 0 ? (float)$r['actual_cost'] / (int)$r['months_actual'] : 0.0;
            self::assertEqualsWithDelta((float)$r['actual_cost'] + $avg * $rest - 420.0, (float)$r['projected_end_balance'], 0.02, "erwartet am $day");
        }
        self::assertGreaterThan(0, $windows, 'mindestens ein Tag mit Ablesung vor heute');
        self::assertGreaterThan(1, $withOutlook, 'mindestens zwei Tage mit Erwartung nachgerechnet');
        self::assertGreaterThan(1, $withoutOutlook, 'mindestens zwei Tage ohne');
    }
}
