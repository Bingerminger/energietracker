<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use Energietracker\Tests\Support\FeedInPlantFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#136) — Einspeisung mit Abschlagsplan ohne Wettermodell: Die Erwartung zur Abrechnung ist das Mittel der
 * abgelesenen Monate mal den Rest des Jahres. Zu Jahresbeginn ist das nichts oder ein Wintertag, und zwölf Abschläge standen
 * dagegen: „Abschlag zu hoch“, obwohl sie passen. Jetzt nennt die App keinen Betrag und kein Urteil, bis im Abrechnungsjahr
 * mindestens so viele Tage gemessen sind, wie bis zur Abrechnung offen sind (`feed_in_outlook_missing`).
 *
 * Erfundene Anlage: Oktober bis März 4 kWh am Tag, April bis September 20 kWh, 8 ct/kWh, Abschlag 28 €/Monat, Ablesung am
 * Monatsersten seit 01.01.2025. Das ganze Jahr 2027 sind (90 + 92) × 4 + 183 × 20 = 4.388 kWh = 351,04 €, die Abschläge
 * 336,00 €: Es kommen 15,04 € dazu, der Abschlag passt also fast genau.
 */
#[CoversClass(ConsumptionService::class)]
final class FeedInOutlookTest extends McpHouseholdTestCase
{
    use FeedInPlantFixture;

    private function assertNoOutlook(array $r, string $day): void
    {
        self::assertSame('flat_average', $r['projection_method'], $day);
        self::assertTrue($r['feed_in_plan'], $day);
        self::assertNull($r['projected_end_balance'], "$day: kein Betrag aus zu wenigen Tagen");
        self::assertNull($r['verdict'], "$day: kein Urteil über den Abschlag");
        self::assertTrue($r['feed_in_outlook_missing'] ?? false, "$day: sagt, dass noch zu wenig gemessen ist");
        self::assertNull($r['payouts']['open_at_settle'], $day);
        self::assertArrayNotHasKey('projection_missing', $r, "$day: das hieße „ohne Verbrauch“ und nähme den Stand mit");
    }

    /**
     * Noch offen (Vergütung bis zur letzten Ablesung minus Abschläge, die davor gezahlt sind) bleibt stehen, Hand:
     *   01.01.  nichts gemessen, nichts gezahlt: 0,00 €
     *   02.01.  täglich abgelesen, 1 Tag × 4 kWh × 8 ct = 0,32 €
     *   10.01.  täglich abgelesen, 9 Tage: 2,88 €
     *   05.05.  Ablesung 01.05.: (90 × 4 + 30 × 20) kWh × 8 ct = 76,80 € − 3 × 28 € (für Januar bis März) = −7,20 €
     *
     * @return array<string, array{string, bool, float}> Tag, täglich abgelesen, noch offen
     */
    public static function tooEarly(): array
    {
        return [
            '01.01.'                 => ['2027-01-01', false, 0.0],
            '02.01., täglich'        => ['2027-01-02', true, 0.32],
            '10.01., Monatsablesung' => ['2027-01-10', false, 0.0],
            '10.01., täglich'        => ['2027-01-10', true, 2.88],
            '05.05.'                 => ['2027-05-05', false, -7.2],
        ];
    }

    #[DataProvider('tooEarly')]
    public function testNoOutlookUntilAsManyDaysAreMeasuredAsAreLeft(string $day, bool $daily, float $open): void
    {
        $this->home(extraDays: $daily ? self::daily('2026-12-15', $day) : []);
        $r = $this->on($day);
        $this->assertNoOutlook($r, $day);
        self::assertSame($open, (float)$r['current_balance'], "$day: „Noch offen“ bleibt");
        self::assertSame($open, (float)$r['payouts']['open'], $day);
    }

    /**
     * Genug gemessen: Mittel je abgelesenem Monat × Rest ab der Ablesung wie bisher.
     *   31.12.2026, Ablesung 01.12.: (90 × 4 + 183 × 20 + 61 × 4) = 4.264 kWh = 341,12 €; ÷ 11 × 12 = 372,13 €; − 336 € = 36,13 €
     *   05.08.2027, Ablesung 01.08.: (90 × 4 + 122 × 20) = 2.800 kWh = 224,00 €; ÷ 7 × 12 = 384,00 €; − 336 € = 48,00 €
     */
    public function testWithEnoughDaysTheAmountIsBack(): void
    {
        $this->home();
        foreach ([['2026-12-31', 36.13], ['2027-08-05', 48.0]] as [$day, $expected]) {
            $r = $this->on($day);
            self::assertSame('flat_average', $r['projection_method'], $day);
            self::assertEqualsWithDelta($expected, (float)$r['projected_end_balance'], 0.01, "erwartet am $day");
            self::assertSame('payout', $r['verdict'], $day);
            self::assertArrayNotHasKey('feed_in_outlook_missing', $r, $day);
        }
    }

    /** Grenze: 2027 hat 365 Tage. Ablesung am 02.07.: 182 gemessen, 183 offen; am 03.07.: 183 gemessen, 182 offen. */
    public function testTheBoundaryIsHalfOfTheBillingYear(): void
    {
        $this->home(extraDays: ['2027-07-02', '2027-07-03']);
        $this->assertNoOutlook($this->on('2027-07-02'), '2027-07-02');
        $r = $this->on('2027-07-03');
        self::assertIsFloat($r['projected_end_balance']);
        self::assertArrayNotHasKey('feed_in_outlook_missing', $r);
    }

    /** Anlage seit dem 01.10.: 92 Tage bis Jahresende, gezählt ab ihrem Beginn. Am 16.11. sind 46 gemessen und 46 offen. */
    public function testANewPlantCountsFromItsStart(): void
    {
        $this->home('2026-10-01', ['2026-11-15', '2026-11-16'], start: '2026-10-01');
        $this->assertNoOutlook($this->on('2026-11-15'), '2026-11-15');
        self::assertArrayNotHasKey('feed_in_outlook_missing', $this->on('2026-11-16'));
    }

    /**
     * Mit Einstrahlung, aber weniger als 182 Tagen Ablesungen rechnet der Saldo ebenfalls das Mittel: dieselbe Sperre. Mit
     * Ablesungen seit Januar 2025 trägt das Wettermodell, und der Betrag steht das ganze Jahr da, um 15,04 €.
     */
    public function testWithRadiationOnlyShortReadingsAreAffected(): void
    {
        $this->radiation();
        $this->home('2026-10-01');
        $this->assertNoOutlook($this->on('2027-01-20'), '2027-01-20');
        $this->home();
        foreach (['2027-01-01', '2027-01-20', '2027-05-05'] as $day) {
            $r = $this->on($day);
            self::assertSame('forecast', $r['projection_method'], $day);
            self::assertEqualsWithDelta(15.04, (float)$r['projected_end_balance'], 0.6, "$day: nach der Sonne");
            self::assertArrayNotHasKey('feed_in_outlook_missing', $r, $day);
        }
    }

    /** Ohne Plan bleibt die Einspeisung, wie sie war: der Anspruch, auch am 10.01. */
    public function testWithoutAPlanNothingChanges(): void
    {
        $this->home(plan: []);
        foreach ([['2027-01-10', 0.0], ['2027-05-05', 230.4]] as [$day, $expected]) {   // 05.05.: 76,80 € ÷ 4 × 12
            $r = $this->on($day);
            self::assertArrayNotHasKey('feed_in_plan', $r, $day);
            self::assertArrayNotHasKey('feed_in_outlook_missing', $r, $day);
            self::assertEqualsWithDelta($expected, (float)$r['projected_end_balance'], 0.01, $day);
        }
    }

    /** Außerhalb Deutschlands (kein Zahltag im Länderkern, eigener Rechenweg) gilt dieselbe Sperre. */
    public function testOutsideGermanyTheSameRuleHolds(): void
    {
        $this->settings->set(['country' => 'AT']);
        $this->home();
        $this->assertNoOutlook($this->on('2027-01-10'), '2027-01-10');
        self::assertIsFloat($this->on('2027-08-05')['projected_end_balance']);
    }

    /** Doku (12-pv.md 13a, api.md, DE und EN): der Name der Kachel wie im Katalog, die Grenze Anfang Juli und das Feld. */
    public function testTheDocsStateTheRule(): void
    {
        $root = dirname(__DIR__, 3);
        $this->home(extraDays: ['2027-07-01', '2027-07-05']);
        self::assertTrue($this->on('2027-07-01')['feed_in_outlook_missing'] ?? false);
        self::assertArrayNotHasKey('feed_in_outlook_missing', $this->on('2027-07-05'));
        foreach (['de' => ['docs', '„', '“', 'ab Anfang Juli'], 'en' => ['docs/en', '“', '”', 'from early July']] as $lang => [$dir, $q0, $q1, $when]) {
            $flat = static fn(string $s): string => (string)preg_replace('/\s+/', ' ', str_replace('**', '', $s));
            $pv = (string)file_get_contents("$root/$dir/verstehen/12-pv.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: feed-in-outlook \(FeedInOutlookTest\) -->([\s\S]*?)<!-- \/doc-claim -->/', $pv, $m), $lang);
            $cat = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true);
            self::assertStringContainsString($q0 . $cat['utility']['feedInPlan']['noOutlook'] . $q1, $flat($m[1]), $lang);
            self::assertStringContainsString($when, $flat($m[1]), $lang);
            $api = (string)file_get_contents("$root/$dir/referenz/api.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: feed-in-outlook-api \(FeedInOutlookTest\) -->[\s\S]*?feed_in_outlook_missing: true[\s\S]*?<!-- \/doc-claim -->/', $api), $lang);
        }
    }

    /** `/api/summary` (Sensor „Erwartet bei Abrechnung“), KI und Jahresbericht sagen dasselbe; „Noch offen“ bleibt überall. */
    public function testSummaryAiAndReportFollow(): void
    {
        $this->home(extraDays: self::daily('2026-12-15', '2027-01-10'));
        // Strom daneben: Der Bericht zeigt den Abschnitt zu den Kosten nur, wenn es im Jahr welche gibt
        $this->meters('strom', ['m_strom' => 'Wohnung']);
        $this->counters('strom', ['m_strom' => self::monthly('2025-01', '2027-08', 250.0)]);
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => 'm_strom', 'provider' => 'Strom Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 75.0]]]);
        $day = '2027-01-10';
        $s = $this->svc(SummaryService::class)->build(self::FEED, null, $day)['meters'][0]['contract'];
        self::assertSame([null, null, null, null], [$s['projected_end_balance'], $s['projected_end_balance_total'], $s['verdict'], $s['payouts_open_at_settle']]);
        self::assertTrue($s['feed_in_outlook_missing'] ?? false);
        self::assertSame(2.88, (float)$s['balance'], 'der Stand bleibt');
        $ki = $this->tool('get_contracts', ['utility' => self::FEED], $day)['targets'][0]['contracts'][0]['status'];
        self::assertArrayNotHasKey('expected_balance', $ki);
        self::assertArrayNotHasKey('verdict', $ki);
        self::assertTrue($ki['feed_in_outlook_missing'] ?? false);
        self::assertSame(2.88, (float)$ki['balance_today']['value']);
        self::assertNotSame('too_few_readings', $ki['balance_today']['meaning'] ?? null, 'es ist Vergütung gemessen');
        $bal = array_values(array_filter($this->svc(ReportModelService::class)->build(2026, ['today' => $day])['money']['balances'], fn($b) => $b['utility'] === self::FEED))[0] ?? null;
        self::assertNotNull($bal, 'der Vertrag steht im Abschnitt „Abrechnung“');
        self::assertNull($bal['projected_end_balance']);
        self::assertSame('Zur Abrechnung am 31.12.2027: noch kein Betrag. Für eine Erwartung fehlen gemessene Monate.', $bal['text']);

        // genug gemessen: überall wieder mit Betrag, ohne Kennzeichen
        $day = '2027-08-05';
        $s = $this->svc(SummaryService::class)->build(self::FEED, null, $day)['meters'][0]['contract'];
        self::assertSame([48.0, 'payout'], [(float)$s['projected_end_balance_total'], $s['verdict']]);
        self::assertArrayNotHasKey('feed_in_outlook_missing', $s);
        $ki = $this->tool('get_contracts', ['utility' => self::FEED], $day)['targets'][0]['contracts'][0]['status'];
        self::assertSame(48.0, (float)$ki['expected_balance']['value']);
        self::assertArrayNotHasKey('feed_in_outlook_missing', $ki);
    }
}
