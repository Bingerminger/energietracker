<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\FeedInPayoutService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use Energietracker\Tests\Support\FeedInPlantFixture;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#136) — Einspeisung mit Abschlagsplan: Abschläge und Vergütung zählen ab demselben Tag, dem Beginn des
 * Abrechnungsjahrs oder der ersten Ablesung, wenn sie später liegt (wie bei Strom und Gas). Bis dahin zählten die Abschläge
 * aller Monate seit Januar gegen eine Vergütung, die erst mit der ersten Ablesung beginnt: „Abschlag zu hoch“. Ohne Plan bleibt
 * alles: Der Anspruch und die Auszahlungen zählen weiter ab dem Beginn des Abrechnungsjahrs.
 *
 * Erfundene Anlage (FeedInPlantFixture): Vertrag und Abschlag 28 €/Monat seit 01.01.2025, 8 ct/kWh, Oktober bis März 4 kWh am
 * Tag, April bis September 20 kWh; die App kennt sie erst seit einer Ablesung im Jahr 2026.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(FeedInPayoutService::class)]
final class FeedInPlanStartTest extends McpHouseholdTestCase
{
    use FeedInPlantFixture;

    private const DEC = '2026-12-29';

    /**
     * Ohne Wettermodell, erste Ablesung 01.10., letzte 01.12.: Vergütung 61 Tage × 4 kWh × 8 ct = 19,52 €. Vor dem 01.12. gezahlt
     * ist der Abschlag für Oktober (15.11.), 28 €: noch offen −8,48 €. Bis heute gezahlt sind Oktober und November, 56 €.
     * Erwartet: 19,52 € ÷ 2 Monate × 3 − 3 × 28 € = −54,72 € (nur das Winterquartal). Bis dahin zehn Abschläge vor der Ablesung
     * und zwölf in der Erwartung: −260,48 € und −306,72 €.
     */
    public function testWithoutTheWeatherModelBothSidesStartAtTheFirstReading(): void
    {
        $this->home('2026-10-01');
        $r = $this->on(self::DEC);
        self::assertSame('flat_average', $r['projection_method']);
        self::assertSame(['2026-10-01', '2026-12-31'], [$r['balance_from'], $r['settle_on']]);
        self::assertSame(['2026-01-01', '2026-10-01'], [$r['billing_period']['from'], $r['billing_period']['open_from']]);
        self::assertSame(19.52, (float)$r['actual_cost']);
        self::assertSame(28.0, (float)$r['advance_paid']);
        self::assertSame(-8.48, (float)$r['current_balance']);
        self::assertSame(56.0, (float)$r['payouts']['paid_to_date'], '„Bereits ausgezahlt“ ab demselben Tag');
        self::assertSame(-54.72, (float)$r['projected_end_balance']);
    }

    /**
     * Mit Wettermodell, erste Ablesung 01.04.: Vergütung April bis Dezember 183 × 20 + 92 × 4 = 4.028 kWh = 322,24 €, neun
     * Abschläge 252 €: Es kommen 70,24 € dazu. Bis dahin zwölf Abschläge: −13,76 €, „Abschlag zu hoch“.
     */
    public function testWithTheWeatherModel(): void
    {
        $this->radiation();
        $this->home('2026-04-01');
        $r = $this->on(self::DEC);
        self::assertSame('forecast', $r['projection_method']);
        self::assertSame('2026-04-01', $r['balance_from']);
        self::assertSame(252.0, round((float)$r['advance_paid'] + (float)$r['advance_remaining'], 2), 'neun Abschläge');
        self::assertEqualsWithDelta(70.24, (float)$r['projected_end_balance'], 0.6);
        self::assertSame('payout', $r['verdict']);
    }

    /** Erste Ablesung mitten im Monat (10.05.): der Abschlag für Mai nach Tagen, 28 × 22/31 + 7 × 28 = 215,87 €, wie bei Strom. */
    public function testAFirstReadingWithinAMonthCountsLikeElectricity(): void
    {
        $this->radiation();
        $this->home('2026-05-10');
        $this->meters('strom', ['m_strom' => 'Wohnung']);
        $this->counters('strom', ['m_strom' => [['2026-05-10', 0.0], ...array_slice(self::monthly('2026-05', '2026-12', 250.0), 1)]]);
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => 'm_strom', 'provider' => 'Strom Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 28.0]]]);
        $s = array_values(array_filter($this->consumption->contractStatus('strom', $this->meters->get('strom', 'm_strom'), self::DEC)['contracts'], fn($x) => !empty($x['is_current'])))[0];
        $r = $this->on(self::DEC);
        foreach (['Einspeisung' => $r, 'Strom' => $s] as $name => $x) {
            self::assertSame('2026-05-10', $x['balance_from'], $name);
            self::assertSame(215.87, round((float)$x['advance_paid'] + (float)$x['advance_remaining'], 2), $name);
        }
    }

    /** Im nächsten Abrechnungsjahr beginnt der Saldo wieder am Stichtag; Ablesungen davor verschieben nichts. */
    public function testTheNextBillingYearStartsAtItsAnchorAgain(): void
    {
        $this->home('2026-10-01');
        foreach (['2027-01-01', '2027-01-02', '2027-01-10', '2027-08-05'] as $day) self::assertSame('2027-01-01', $this->on($day)['balance_from'], $day);
        $this->home('2025-01-01');
        self::assertSame('2026-01-01', $this->on(self::DEC)['balance_from'], 'Ablesungen seit dem Vorjahr: der Stichtag');
    }

    /**
     * Auszahlungen im selben Fenster: Plan ab 01.07., erste Ablesung 01.06. Vom 15.03. (für Februar) zählt nichts, dafür ist auch
     * keine Vergütung gemessen; vom 15.07. (für Juni, vor dem Plan) alles; eine für Januar bis Juni (181 Tage, 181 €) mit den 30
     * Tagen im Juni: 28 + 30 = 58 €.
     */
    public function testPayoutsBeforeTheFirstReadingDoNotCountWithAPlan(): void
    {
        $this->home('2026-06-01', plan: [['from' => '2026-07-01', 'amount_eur' => 28.0]]);
        $this->payouts();
        $r = $this->on(self::DEC);
        self::assertSame('2026-06-01', $r['payouts']['from']);
        self::assertSame(['received' => 58.0, 'count' => 2], array_intersect_key($r['payouts'], array_flip(['received', 'count'])));
        self::assertEqualsWithDelta((float)$r['projected_end_balance'] - 58.0, (float)$r['payouts']['open_at_settle'], 0.005);
    }

    /** Ohne Plan bleibt alles: ab dem 01.01., alle drei Auszahlungen zählen (50 + 28 + 181 €). */
    public function testWithoutAPlanTheClaimAndThePayoutsKeepTheBillingYear(): void
    {
        $this->home('2026-06-01', plan: []);
        $this->payouts();
        $r = $this->on(self::DEC);
        self::assertSame(['2026-01-01', '2026-01-01'], [$r['balance_from'], $r['payouts']['from']]);
        self::assertSame(259.0, (float)$r['payouts']['received']);
        // ein Plan erst ab dem nächsten Jahr ist im laufenden keiner
        $this->home('2026-06-01', plan: [['from' => '2027-01-01', 'amount_eur' => 28.0]]);
        self::assertSame('2026-01-01', $this->on(self::DEC)['balance_from']);
    }

    private function payouts(): void
    {
        $svc = new FeedInPayoutService($this->store, $this->meters, $this->i18n);
        $svc->create(['meter_id' => self::FEED_METER, 'date' => '2026-03-15', 'amount' => 50]);
        $svc->create(['meter_id' => self::FEED_METER, 'date' => '2026-07-15', 'amount' => 28]);
        $svc->create(['meter_id' => self::FEED_METER, 'date' => '2026-07-20', 'amount' => 181, 'period_from' => '2026-01-01', 'period_until' => '2026-06-30']);
    }

    /**
     * Neuer Satz beim selben Netzbetreiber im Jahr der ersten Ablesung: Der alte Vertrag endet am 31.03., vor der ersten Ablesung am
     * 01.06. Er hat keinen gemessenen Tag, also keinen Saldo (wie ein Stromvertrag vor der ersten Ablesung), und seine Abschläge
     * zählen auch nicht in der Summe der Abrechnung. Endet er danach (31.08.), beginnt er an der ersten Ablesung.
     */
    public function testAnOldContractOfTheSameYear(): void
    {
        foreach ([['2026-03-31', '2026-04-01', null], ['2026-08-31', '2026-09-01', '2026-06-01']] as [$end, $next, $from]) {
            $this->home('2026-06-01');
            $old = $this->contracts->list(self::FEED, self::FEED_METER)[0];
            $this->contracts->update(self::FEED, (string)$old['id'], ['end' => $end]);
            $this->contracts->create(self::FEED, ['meter_id' => self::FEED_METER, 'provider' => 'Netz Musterstadt', 'start' => $next,
                'working_prices' => [['from' => $next, 'ct_per_kwh' => 7.0]], 'advance_payments' => [['from' => $next, 'amount_eur' => 28.0]]]);
            $rows = array_column($this->consumption->contractStatus(self::FEED, $this->meters->get(self::FEED, self::FEED_METER), self::DEC)['contracts'], null, 'start');
            [$a, $b] = [$rows['2025-01-01'], $rows[$next]];
            if ($from === null) {
                self::assertSame([null, null, null], [$a['current_balance'], $a['projected_end_balance'], $a['verdict']], "Ende $end: kein gemessener Tag, kein Saldo");
                self::assertArrayNotHasKey('settle_balance', $b, 'die Abrechnung zählt nur den gemessenen Vertrag');
                self::assertSame('2026-06-01', $b['balance_from']);
            } else {
                self::assertSame([$from, $next], [$a['balance_from'], $b['balance_from']], "Ende $end");
                self::assertSame(84.0, (float)$a['advance_paid'], 'Juni bis August');
            }
        }
    }

    /** Doku (12-pv.md 13a, DE und EN): das Beispiel mit 28 € seit Januar und der ersten Ablesung am 01.04. */
    public function testTheDocumentedExampleHolds(): void
    {
        $this->radiation();
        $this->home('2026-04-01');
        $r = $this->on(self::DEC);
        $sum = round((float)$r['advance_paid'] + (float)$r['advance_remaining'], 2);
        foreach (['docs' => number_format($sum, 2, ',', '.') . ' €', 'docs/en' => '€' . number_format($sum, 2, '.', ',')] as $dir => $money) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . "/$dir/verstehen/12-pv.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: feed-in-plan-start \(FeedInPlanStartTest\) -->([\s\S]*?)<!-- \/doc-claim -->/', $text, $m), $dir);
            self::assertStringContainsString("**$money**", $m[1], $dir);
        }
    }

    /** Noch keine Ablesung: kein Fehler, nichts gezählt, keine Erwartung. */
    public function testWithoutAnyReading(): void
    {
        $this->home();
        $this->store->write(self::FEED . '/readings.json', []);
        $r = $this->on(self::DEC);
        self::assertSame([0.0, null, true], [(float)$r['current_balance'], $r['projected_end_balance'], $r['feed_in_outlook_missing'] ?? null]);
    }
}
