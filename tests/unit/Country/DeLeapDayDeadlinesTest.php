<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\CalendarService;
use Energietracker\Services\InstanceService;
use Energietracker\Services\Co2CostService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (N4, E34, N4-F1) — Fristen in Monaten nach einem Ereignis enden nach § 186, § 187 Abs. 1, § 188 Abs. 2, 3
 * BGB am Tag mit derselben Zahl, im kürzeren Monat an dessen Letztem. Drei Fristen rechneten bis v3.14 mit PHP
 * `Datum + 12 months` und nannten nach einem 29.02. den 01.03.: Nebenkostenabrechnung fällig (§ 556 Abs. 3 Satz 2
 * BGB), Einwände bis (§ 556 Abs. 3 Satz 5 BGB), Erstattung der CO₂-Kosten (§ 6 Abs. 2 Satz 3 CO2KostAufG).
 * Die Erwartung rechnet der Test selbst (Kalender, nicht die App). Ende am 28.02.: Fristbeginn nach § 187 Abs. 1 BGB
 * wie bisher (Rückfallregel N4-F2), der Tag bleibt.
 */
#[CoversClass(DeRules::class)]
#[CoversClass(AgendaService::class)]
#[CoversClass(Co2CostService::class)]
final class DeLeapDayDeadlinesTest extends ServiceTestCase
{
    /** Erwartung nach § 188 Abs. 2, 3 BGB, ohne die App: gleicher Tag zwölf Monate später, sonst der Monatsletzte. */
    private static function twelveMonthsAfter(string $date): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        $y++;
        while (!checkdate($m, $d, $y)) $d--;
        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    /** @return array<string, callable(string): ?string> */
    private static function deadlines(): array
    {
        $de = Registry::for('DE')->deadlines();
        return [
            'statement' => fn(string $d) => $de->tenancyStatementDue($d),
            'objection' => fn(string $d) => $de->tenancyObjectionDue($d),
            'co2claim'  => fn(string $d) => $de->co2ClaimDue($d),
        ];
    }

    public function testAfterTheTwentyNinthOfFebruaryTheDeadlineEndsOnTheTwentyEighth(): void
    {
        foreach (self::deadlines() as $name => $due) {
            self::assertSame('2025-02-28', $due('2024-02-29'), "$name: 29.02.2024");
            self::assertSame('2029-02-28', $due('2028-02-29'), "$name: 29.02.2028");
        }
    }

    /** Rückfallregel N4-F2: Ende oder Zugang am 28.02. bleibt beim 28.02., auch vor einem Schaltjahr. */
    public function testOnTheTwentyEighthOfFebruaryTheDayStays(): void
    {
        foreach (self::deadlines() as $name => $due) {
            self::assertSame('2024-02-28', $due('2023-02-28'), "$name: 28.02.2023, vor einem Schaltjahr");
            self::assertSame('2025-02-28', $due('2024-02-28'), "$name: 28.02.2024, im Schaltjahr");
            self::assertSame('2028-02-28', $due('2027-02-28'), "$name: 28.02.2027");
        }
    }

    /** Ostersonntag (gregorianisch, Algorithmus nach Gauß/Lichtenberg), unabhängig von der App. */
    private static function easter(int $y): string
    {
        $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31); $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        return sprintf('%04d-%02d-%02d', $y, $month, $day);
    }

    /** Samstag, Sonntag oder einer der neun bundesweiten Feiertage (Rechtsgrundlagen Nr. 61), ohne die App gerechnet. */
    private static function nonWorking(string $d): bool
    {
        $t = strtotime("$d 12:00 UTC");
        if ((int)gmdate('N', $t) >= 6) return true;
        if (in_array(substr($d, 5), ['01-01', '05-01', '10-03', '12-25', '12-26'], true)) return true;
        $off = (int)round(($t - strtotime(self::easter((int)substr($d, 0, 4)) . ' 12:00 UTC')) / 86400);
        return in_array($off, [-2, 1, 39, 50], true);
    }

    /**
     * Jeder Tag 2020 bis 2031: gleich der Erwartung aus dem Kalender und, außer am 29.02., gleich der Rechnung bis v3.14
     * (das früheste Ende, auch am Wochenende, E34/E63). Der Satz am Termin (tenancyStatementDueMayMove) genau dann, wenn
     * das Ende der Abrechnungsfrist auf Samstag, Sonntag oder einen bundesweiten Feiertag fällt.
     */
    public function testEveryDayFollowsTheCalendarAndOnlyTheLeapDayChanges(): void
    {
        $de = Registry::for('DE')->deadlines();
        $changed = [];
        $flagged = 0;
        foreach (self::deadlines() as $name => $due) {
            for ($t = strtotime('2020-01-01 12:00 UTC'); $t <= strtotime('2031-12-31 12:00 UTC'); $t += 86400) {
                $d = gmdate('Y-m-d', $t);
                $got = $due($d);
                self::assertSame(self::twelveMonthsAfter($d), $got, "$name $d");
                if ($got !== date('Y-m-d', (int)strtotime("$d +12 months"))) $changed[$d] = true;
                if ($name === 'statement') {
                    self::assertSame(self::nonWorking($got), $de->tenancyStatementDueMayMove($got), "Satz am Termin $got");
                    if (self::nonWorking($got)) $flagged++;
                }
            }
        }
        self::assertSame(['2020-02-29', '2024-02-29', '2028-02-29'], array_keys($changed), 'nur der 29.02. ändert sich');
        self::assertGreaterThan(1000, $flagged, 'das Ende fällt oft auf einen freien Tag');
    }

    /**
     * v3.15.0 (N4-F5, Entscheidung E63) — Abrechnungsfrist am Wochenende oder bundesweiten Feiertag: Der Termin bleibt
     * beim frühesten Ende, dazu ein Satz (§ 193 BGB nicht abschließend geklärt, Regel `de.bgb.193` Status U, nie zitiert).
     * Die Einwendungsfrist bleibt ebenso. Außerhalb Deutschlands kein Satz.
     */
    public function testTheStatementDeadlineStaysAndOnlyNonWorkingDaysGetTheSentence(): void
    {
        $de = Registry::for('DE')->deadlines();
        foreach (['2027-12-31' => ['2028-12-31', true],    // Sonntag
                  '2021-12-31' => ['2022-12-31', true],    // Samstag
                  '2025-04-03' => ['2026-04-03', true],    // Karfreitag
                  '2025-09-30' => ['2026-09-30', false],   // Mittwoch
                  '2026-09-30' => ['2027-09-30', false]] as $end => [$want, $sentence]) {   // Donnerstag
            self::assertSame($want, $de->tenancyStatementDue($end), "Ende $end");
            self::assertSame($sentence, $de->tenancyStatementDueMayMove($want), "Satz am $want");
        }
        self::assertTrue($de->tenancyStatementDueMayMove('2029-01-01'), 'Neujahr (Montag)');
        self::assertSame('2028-12-31', $de->tenancyObjectionDue('2027-12-31'), 'Einwände: ein Sonntag bleibt');
        self::assertSame(['status' => 'U', 'report' => 63], array_intersect_key(\Energietracker\Country\De\DeRights::RULES['de.bgb.193'], ['status' => 1, 'report' => 1]));
        self::assertFalse(\Energietracker\Config\Rights::citable('DE', 'de.bgb.193'), 'U: nie zitiert');
        foreach (['AT', 'CH', 'XX'] as $code) {
            self::assertFalse(Registry::for($code)->deadlines()->tenancyStatementDueMayMove('2028-12-31'), "$code: kein Satz");
        }
    }

    /** Kein gültiges Datum (Altwert): wie bis v3.14, kein Fehler. */
    public function testAnInvalidDateBehavesAsBefore(): void
    {
        foreach (self::deadlines() as $name => $due) {
            foreach (['2024-02-30', 'kein Datum'] as $d) {
                self::assertSame(date('Y-m-d', (int)strtotime("$d +12 months")), $due($d), "$name: $d");
            }
        }
    }

    public function testTheAgendaNamesTheTwentyEighth(): void
    {
        $this->settings->set(['wohnverhaeltnis' => 'miete']);
        $ten = new TenancyService($this->store, $this->meters, $this->i18n);
        $t = $ten->create(['start' => '2020-01-01', 'billing_anchor' => '03-01', 'label' => 'Wohnung']);
        $agenda = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n),
            new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
                new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
                new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n),
            $this->i18n, $ten);
        $of = fn(string $today, string $kind) => array_values(array_filter($agenda->events(400, $today), fn($e) => $e['kind'] === $kind));

        // Zeitraum 01.03.2023 bis 29.02.2024: Abrechnung spätestens am 28.02.2025 (bis v3.14: 01.03.2025)
        $due = $of('2024-06-01', 'tenancy_statement_due');
        self::assertCount(1, $due);
        self::assertSame('2025-02-28', $due[0]['date']);
        // v3.15.0 — der Titel sagt, wofür die Frist gilt: Am 28.02.2025 endet sie für den Zeitraum bis 29.02.2024. Bis dahin
        // „Nebenkostenabrechnung bis zum 29.02.2024 fällig“, das las sich wie eine seit einem Jahr abgelaufene Frist
        self::assertSame('Letzter Tag der Nebenkostenabrechnung für den Zeitraum bis 29.02.2024: Wohnung', $due[0]['title']);
        // Zeitraum 01.03.2022 bis 28.02.2023: der 28.02.2024 (Rückfallregel N4-F2)
        self::assertSame('2024-02-28', $of('2023-06-01', 'tenancy_statement_due')[0]['date']);

        // Abrechnung am 29.02.2024 erhalten: Einwände bis 28.02.2025 (bis v3.14: 01.03.2025)
        $ten->createStatement($t['id'], ['period_from' => '2022-03-01', 'period_to' => '2023-02-28', 'received_on' => '2024-02-29',
            'total_cost_eur' => 1, 'prepaid_eur' => 1]);
        $obj = $of('2024-06-01', 'objection_deadline');
        self::assertCount(1, $obj);
        self::assertSame('2025-02-28', $obj[0]['date']);
    }

    /**
     * v3.15.0 (N4-F5, E63) — Der Termin „Nebenkostenabrechnung fällig“ für den Zeitraum bis 31.12.2027 steht am Sonntag
     * 31.12.2028 und trägt den Satz (`hint`, `hint_key`), auch im Kalender-Abo (DESCRIPTION); am Werktag kein Satz; im
     * Land ohne Regel gibt es den Termin gar nicht.
     */
    public function testTheEventCarriesTheSentenceOnlyOnANonWorkingDay(): void
    {
        $this->settings->set(['wohnverhaeltnis' => 'miete', 'country' => 'DE']);
        $ten = new TenancyService($this->store, $this->meters, $this->i18n);
        $ten->create(['start' => '2020-01-01', 'billing_anchor' => '01-01', 'label' => 'Wohnung']);
        $agenda = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n),
            new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
                new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
                new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n),
            $this->i18n, $ten);
        $due = fn(string $today) => array_values(array_filter($agenda->events(400, $today), fn($e) => $e['kind'] === 'tenancy_statement_due'));

        $sunday = $due('2028-02-29');
        self::assertCount(1, $sunday);
        self::assertSame('2028-12-31', $sunday[0]['date'], 'frühestes Ende, auch am Sonntag');
        self::assertSame('calendar.hint.statementDueMayMove', $sunday[0]['hint_key'] ?? null);
        self::assertSame($this->i18n->t('calendar.hint.statementDueMayMove'), $sunday[0]['hint']);
        self::assertStringNotContainsString('§', $sunday[0]['hint'], 'die Regel hat Status U: keine Norm im Satz');
        $ics = (new CalendarService($agenda, $this->settings, new InstanceService($this->store), $this->i18n))->ics('2028-02-29');
        self::assertStringContainsString('gerichtlich ist das nicht abschließend', str_replace("\r\n ", '', $ics), 'Satz im Kalender-Abo');

        $thursday = $due('2026-06-01');
        self::assertSame('2026-12-31', $thursday[0]['date']);
        self::assertArrayNotHasKey('hint', $thursday[0], 'Werktag: kein Satz');

        $this->settings->set(['country' => 'AT']);
        self::assertSame([], $due('2028-02-29'), 'Land ohne Regel: kein Termin, also auch kein Satz');
    }

    public function testTheCo2ClaimNamesTheTwentyEighth(): void
    {
        $this->store->write('gas/bills.json', [
            // abgerechnet am 29.02.2024
            ['id' => 'b_a', 'meter_id' => 'm_x', 'period_from' => '2023-01-01', 'period_to' => '2023-12-31', 'issued_on' => '2024-02-29'],
            // ohne Rechnungsdatum gilt der Tag nach dem Zeitraum: Ende 28.02.2025 → 01.03.2025, kein 29.02.
            ['id' => 'b_b', 'meter_id' => 'm_x', 'period_from' => '2024-03-01', 'period_to' => '2025-02-28'],
            // ohne Rechnungsdatum, Ende 28.02.2028 → 29.02.2028 → 28.02.2029
            ['id' => 'b_c', 'meter_id' => 'm_x', 'period_from' => '2027-03-01', 'period_to' => '2028-02-28'],
        ]);
        $co2 = new Co2CostService($this->store, $this->settings, $this->meters, $this->consumption, $this->contracts, $this->i18n);
        self::assertSame('2025-02-28', $co2->claimDeadline(2023), 'bis v3.14: 01.03.2025');
        self::assertSame('2026-03-01', $co2->claimDeadline(2025));
        self::assertSame('2029-02-28', $co2->claimDeadline(2028), 'bis v3.14: 01.03.2029');
    }
}
