<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;

/**
 * v3.15.0 (#128, E99) — Abschlagsplan der PV-Einspeisung. Der Netzbetreiber zahlt auf die erwartete Vergütung monatliche
 * Abschläge, jeweils zum 15. für den Vormonat, und gleicht sie mit der Endabrechnung des Kalenderjahres aus (§ 26 Abs. 1 EEG).
 * Bis v3.14 verwarf die App einen Plan an der Einspeisung beim Speichern. Jetzt steht er in denselben Zeilen
 * `advance_payments` wie bei Strom; Saldo, Monatszeilen und Prognose holen ihn aus `effectiveAdvanceSchedule()`.
 * Der Abschlag zählt für den Monat, für den er gezahlt wird: Der vom 15.01. ist der für Dezember und gehört ins alte Jahr.
 */
final class FeedInAdvancePlanTest extends ServiceTestCase
{
    use ReportFixture;

    private const U = 'pv_einspeisung';
    private const PV = 'm_pv_einspeisung_main';
    private const CID = 'c_pv_eeg_2023';
    private const TODAY = '2026-06-15';   // Stand der Beispieldaten 31.05.2026, Abrechnungsjahr ab 01.01.
    /** das Beispiel aus #126: ein alter Abschlag im Januar, danach elf neue */
    private const PLAN = [['from' => '2025-01-01', 'amount_eur' => 90.0], ['from' => '2026-02-01', 'amount_eur' => 100.0]];

    /** Das Schaufenster ohne seinen Abschlagsplan (35 € ab 2026) und ohne Auszahlung: Die Tests legen eigene an. */
    private function showcaseWithoutPlan(): void
    {
        $this->importPersona('demo');
        $this->store->write('feed_in_payouts.json', []);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => []]);
    }

    private function row(string $today = self::TODAY): array
    {
        $rows = $this->consumption->contractStatus(self::U, $this->meters->get(self::U, self::PV), $today)['contracts'];
        return array_values(array_filter($rows, fn($r) => !empty($r['is_current'])))[0];
    }

    private function stored(string $id): array
    {
        return array_values(array_filter($this->store->read(self::U . '/contracts.json', []), fn($c) => ($c['id'] ?? null) === $id))[0];
    }

    public function testThePlanIsSavedOnCreateAndUpdateButNoBasePrice(): void
    {
        $this->showcaseWithoutPlan();
        $this->contracts->update(self::U, self::CID, ['advance_payments' => self::PLAN, 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 5]]]);
        $c = $this->stored(self::CID);
        self::assertSame(self::PLAN, self::rows($c['advance_payments']));
        self::assertSame([], $c['base_prices'] ?? [], 'Einspeisung: kein Grundpreis');

        // anlegen: Abschlag mit Rhythmus bleibt, Grundpreis und Sonderzahlungen nicht
        $new = $this->contracts->create(self::U, ['meter_id' => self::PV, 'provider' => 'Netzbetreiber', 'start' => '2043-04-01',
            'working_prices' => [['from' => '2043-04-01', 'ct_per_kwh' => 7.5]],
            'base_prices' => [['from' => '2043-04-01', 'eur_per_month' => 3]],
            'advance_payments' => [['from' => '2043-04-01', 'amount_eur' => 45, 'every_months' => 1]],
            'special_payments' => [['date' => '2043-05-01', 'kind' => 'nachzahlung', 'amount_eur' => 10]]]);
        $s = $this->stored((string)$new['id']);
        self::assertSame([['from' => '2043-04-01', 'amount_eur' => 45.0]], self::rows($s['advance_payments']));
        // ein Abschlag ab einem Tag mitten im Monat: gespeichert, mit Hinweis (Monatszeilen zählen ab dem nächsten Ersten)
        self::assertArrayNotHasKey('warnings', $new);
        $mid = $this->contracts->update(self::U, (string)$new['id'], ['advance_payments' => [['from' => '2043-04-15', 'amount_eur' => 45]]]);
        self::assertSame(['feed_in_advance_mid_month'], $mid['warnings'] ?? null);
        self::assertSame([['from' => '2043-04-15', 'amount_eur' => 45.0]], self::rows($this->stored((string)$new['id'])['advance_payments']));
        // bei Strom nicht (dort gilt der Monatserste ebenso, aber der Versorger nennt seine Termine selbst)
        self::assertSame([], \Energietracker\Services\ContractService::warnings(['advance_payments' => [['from' => '2043-04-15', 'amount_eur' => 45]]], 'strom', 'DE'));
        // eine Zeile mit Rhythmus oder Terminen zählt ihre Raten an ihrem Tag: dort fehlt kein Monat, keine Warnung
        $rhythm = $this->contracts->update(self::U, (string)$new['id'], ['advance_payments' => [['from' => '2043-04-15', 'amount_eur' => 90, 'every_months' => 2]]]);
        self::assertArrayNotHasKey('warnings', $rhythm);
        self::assertSame([], \Energietracker\Services\ContractService::warnings(['advance_payments' => [['from' => '2043-04-15', 'amount_eur' => 45,
            'due_dates' => ['2043-04-15', '2043-05-15']]]], self::U, 'DE'));
    }

    /** @return list<array{from:string, amount_eur:float}> Tag und Betrag je Zeile (JSON speichert 90.0 als 90) */
    private static function rows(array $plan): array
    {
        return array_map(fn($r) => ['from' => (string)$r['from'], 'amount_eur' => (float)$r['amount_eur']], $plan);
        self::assertSame([], $s['base_prices']);
        self::assertSame([], $s['special_payments']);
    }

    /**
     * Handrechnung (Abrechnungsjahr 2026, Stand 15.06.): Abschläge 90 € für Januar + 11 × 100 € = 1.190 €, so viele rechnet
     * die Endabrechnung nach § 26 gegen die Vergütung. Bis heute gezahlt sind Januar bis Mai (zum 15. für den Vormonat, der für
     * Mai kommt am 15.06.; v3.15.0, L-SK1): 90 + 4 × 100 = 490 €; Juni bis Dezember 700 €. Bis dahin zählte der laufende
     * Monat wie bei Strom ab Monatsbeginn (590 €). Die Vergütung ändert sich durch den Plan nicht: erwartet mit Plan = erwartet
     * ohne Plan − 1.190 €, Stand mit Plan = Stand ohne Plan − 490 €.
     */
    public function testHandCalculationOneOldAndElevenNewAdvances(): void
    {
        $this->showcaseWithoutPlan();
        $this->consumption->setPvWeather(null, null, true);
        $without = $this->row();
        self::assertSame(0.0, (float)$without['advance_paid']);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => self::PLAN]);
        $with = $this->row();

        self::assertSame('forecast', $with['projection_method']);
        self::assertSame(['2026-01-01', '2026-12-31'], [$with['balance_from'], $with['settle_on']]);
        self::assertSame(490.0, (float)$with['advance_paid']);
        self::assertSame(700.0, (float)$with['advance_remaining']);
        self::assertSame(1190.0, (float)$with['advance_paid'] + (float)$with['advance_remaining']);
        self::assertSame(100.0, (float)$with['current_advance_amount']);
        self::assertEqualsWithDelta((float)$without['current_balance'] - 490.0, (float)$with['current_balance'], 0.005);
        self::assertEqualsWithDelta((float)$without['projected_end_balance'] - 1190.0, (float)$with['projected_end_balance'], 0.005);
        // Vorzeichen der Einspeisung: positiv schuldet der Netzbetreiber noch, negativ hat er zu viel gezahlt
        $p = (float)$with['projected_end_balance'];
        self::assertSame($p > 5 ? 'payout' : ($p < -5 ? 'reclaim' : 'balanced'), $with['verdict']);

        // Monatszeilen: der Abschlag des Monats, für den er gilt; Saldo des Monats = Vergütung − Abschlag
        $months = array_values(array_filter($this->consumption->forMeter(self::U, $this->meters->get(self::U, self::PV)),
            fn($m) => str_starts_with((string)$m['ym'], '2026-')));
        self::assertSame([90.0, 100.0, 100.0, 100.0], array_map(fn($m) => (float)$m['advance_eur'], array_slice($months, 0, 4)));
        foreach (array_slice($months, 0, 4) as $m) {
            self::assertEqualsWithDelta((float)$m['cost'] - (float)$m['advance_eur'], (float)$m['monthly_balance'], 0.005, $m['ym']);
        }
    }

    /**
     * Grenztag: Der Abschlag, der am 15.01.2027 kommt, ist der für Dezember 2026 und zählt im Abrechnungsjahr 2026. Am
     * 15.01.2027 ist im neuen Jahr noch nichts gezahlt; der für Januar 2027 kommt am 15.02.2027 (v3.15.0, L-SK1; bis dahin
     * zählte er schon ab dem 01.01.).
     */
    public function testTheAdvanceForDecemberBelongsToTheOldYear(): void
    {
        $this->showcaseWithoutPlan();
        $this->contracts->update(self::U, self::CID, ['advance_payments' => self::PLAN]);
        $dec = $this->row('2026-12-31');
        self::assertSame('2026-12-31', $dec['settle_on']);
        self::assertSame(1190.0, (float)$dec['advance_paid'] + (float)($dec['advance_remaining'] ?? 0.0));
        self::assertSame(1090.0, (float)$dec['advance_paid'], 'am 31.12. gezahlt: Januar bis November');
        $jan = $this->row('2027-01-15');
        self::assertSame(['2027-01-01', '2027-12-31'], [$jan['balance_from'], $jan['settle_on']]);
        self::assertSame(0.0, (float)$jan['advance_paid']);
        self::assertSame(100.0, (float)$this->row('2027-02-15')['advance_paid']);
    }

    /**
     * E99 F1a/F4: Mit Plan trägt die laufende Zeile `feed_in_plan` (die eine Regel für Karte, Bericht und KI) und keinen
     * Abschlagsvorschlag (den Abschlag setzt der Netzbetreiber). Ohne Plan fehlt das Feld, und es gibt kein `advance_missing`.
     */
    public function testThePlanFlagAndNoSuggestion(): void
    {
        $this->showcaseWithoutPlan();
        $this->consumption->setPvWeather(null, null, true);
        $without = $this->row();
        self::assertArrayNotHasKey('feed_in_plan', $without);
        self::assertArrayNotHasKey('advance_missing', $without, 'Einspeisung ohne Plan: kein „Kein Abschlag eingetragen“ wie bei Strom');
        $this->contracts->update(self::U, self::CID, ['advance_payments' => self::PLAN]);
        $with = $this->row();
        self::assertTrue($with['feed_in_plan']);
        self::assertNull($with['suggested_advance']);
        self::assertNull($with['advance_ongoing']);
        self::assertNull($with['suggestion_withheld']);
        // ohne Wettermodell (Mittel der abgelesenen Monate): Flag ja, Vorschlag gibt es auf diesem Weg ohnehin nicht
        $this->consumption->setPvWeather(null, null, false);
        $flat = $this->row();
        self::assertSame('flat_average', $flat['projection_method']);
        self::assertTrue($flat['feed_in_plan']);
        // ein Plan, der erst nach dem laufenden Abrechnungsjahr beginnt, zählt dort nicht
        $this->contracts->update(self::U, self::CID, ['advance_payments' => [['from' => '2027-01-01', 'amount_eur' => 50]]]);
        self::assertArrayNotHasKey('feed_in_plan', $this->row());
    }

    /**
     * E99 F1b A: Ab dem Beginn des Plans zählt der Plan. Eine Auszahlung mit Zeitraum zählt nur mit ihren Tagen davor, eine
     * ohne Zeitraum gilt als Abschlag des Vormonats (L-ABS2, § 26 Abs. 1 EEG) und zählt nur, wenn der Plan diesen Monat nicht
     * deckt; die übrigen bleiben in der Liste und heißen `in_plan`. So zählt ein Abschlag, der bis 3.14 als Auszahlung
     * eingetragen war (Antwort auf #126), nicht doppelt. Plan hier ab 01.03.2026.
     */
    public function testPayoutsInTheMonthsOfThePlanDoNotCountTwice(): void
    {
        $this->showcaseWithoutPlan();
        $this->store->write('feed_in_payouts.json', []);
        $svc = new \Energietracker\Services\FeedInPayoutService($this->store, $this->meters, $this->i18n);
        $this->consumption->attachFeedInPayouts($svc);
        $this->consumption->setPvWeather(null, null, true);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => [['from' => '2026-03-01', 'amount_eur' => 40]]]);
        $plain = $this->row();
        self::assertSame(['received' => 0.0, 'count' => 0], array_intersect_key($plain['payouts'], array_flip(['received', 'count'])));
        self::assertArrayNotHasKey('in_plan', $plain['payouts']);
        self::assertSame($plain['current_balance'], $plain['payouts']['open'], 'offen = Vergütung − Abschläge');

        // vor dem Plan: Januar und Februar je einzeln, ohne Zeitraum, am 15. des Folgemonats (beide zählen: der vom 15.03. ist Februar)
        $svc->create(['meter_id' => self::PV, 'date' => '2026-02-15', 'amount' => 35]);
        $svc->create(['meter_id' => self::PV, 'date' => '2026-03-15', 'amount' => 35]);
        // im Plan: die Abschläge für März und April, wie bis 3.14 empfohlen einzeln eingetragen
        $svc->create(['meter_id' => self::PV, 'date' => '2026-04-15', 'amount' => 40]);
        $svc->create(['meter_id' => self::PV, 'date' => '2026-05-15', 'amount' => 40]);
        // mit Zeitraum über den Beginn: 01.02. bis 31.03. (59 Tage), davon vor dem Plan 28 Tage → 59,00 € × 28/59 = 28,00 €
        $svc->create(['meter_id' => self::PV, 'date' => '2026-04-01', 'amount' => 59, 'period_from' => '2026-02-01', 'period_until' => '2026-03-31']);
        // die Endabrechnung des Vorjahres mit Zeitraum: zählt für 2025, nicht hier (wie seit 3.13)
        $svc->create(['meter_id' => self::PV, 'date' => '2026-02-20', 'amount' => 85, 'period_from' => '2025-01-01', 'period_until' => '2025-12-31']);

        $row = $this->row();
        self::assertSame($plain['current_balance'], $row['current_balance'], 'der Saldo selbst ändert sich durch Auszahlungen nicht');
        self::assertSame(['received' => 98.0, 'count' => 3, 'in_plan' => 2],
            array_intersect_key($row['payouts'], array_flip(['received', 'count', 'in_plan'])), '35 + 35 + 28; im Plan: 15.04. (März), 15.05. (April)');
        self::assertEqualsWithDelta((float)$row['current_balance'] - 98.0, (float)$row['payouts']['open'], 0.005);
        self::assertEqualsWithDelta((float)$row['projected_end_balance'] - 98.0, (float)$row['payouts']['open_at_settle'], 0.005);
        // „Bereits ausgezahlt“ wie die Karte: Abschläge März bis Mai, gezahlt am 15.04., 15.05. und 15.06. (3 × 40 €; L-SK1), plus
        // die 98 € außerhalb des Plans
        self::assertSame(120.0, (float)$row['advance_paid']);
        self::assertSame(218.0, $row['payouts']['paid_to_date']);
        self::assertSame(120.0, (float)$plain['payouts']['paid_to_date'], 'ohne Auszahlung: nur die Abschläge');

        // ohne Plan zählen dieselben Auszahlungen wie bis 3.14 (am Tag bzw. anteilig), ohne `in_plan`
        $this->contracts->update(self::U, self::CID, ['advance_payments' => []]);
        $old = $this->row()['payouts'];
        self::assertSame(['received' => 209.0, 'count' => 5], array_intersect_key($old, array_flip(['received', 'count'])));
        self::assertArrayNotHasKey('in_plan', $old);
        self::assertArrayNotHasKey('paid_to_date', $old, 'ohne Plan wie bis 3.14');
    }

    /**
     * L-ABS2 (F-ABS2-1 A), Handrechnung: Der Netzbetreiber zahlt 35 € im Monat. Januar und Februar sind wie bis 3.15 empfohlen
     * als Auszahlungen ohne Zeitraum eingetragen (15.02., 15.03.), danach der Plan „Gültig ab 01.03.2026“. Die Auszahlung vom
     * 15.03. ist der Abschlag für Februar und zählt: 2 × 35 € + Plan März bis Dezember 10 × 35 € = 420,00 € = 12 × 35 €. Bis zur
     * Korrektur galt sie als „im Plan“, und Februar fehlte (385,00 €).
     */
    public function testAPayoutWithoutPeriodIsTheAdvanceForThePreviousMonth(): void
    {
        $this->showcaseWithoutPlan();
        $svc = new \Energietracker\Services\FeedInPayoutService($this->store, $this->meters, $this->i18n);
        $this->consumption->attachFeedInPayouts($svc);
        $this->consumption->setPvWeather(null, null, true);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => [['from' => '2026-03-01', 'amount_eur' => 35]]]);
        $svc->create(['meter_id' => self::PV, 'date' => '2026-02-15', 'amount' => 35]);   // Januar
        $svc->create(['meter_id' => self::PV, 'date' => '2026-03-15', 'amount' => 35]);   // Februar
        $r = $this->row();
        self::assertSame(['received' => 70.0, 'count' => 2], array_intersect_key($r['payouts'], array_flip(['received', 'count'])));
        self::assertArrayNotHasKey('in_plan', $r['payouts'], 'keine der beiden liegt im Plan');
        self::assertSame(420.0, (float)$r['payouts']['received'] + (float)$r['advance_paid'] + (float)$r['advance_remaining'], '12 × 35 €');
        // die Abschläge danach als Auszahlung: der vom 15.04. ist der für März und liegt im Plan
        $svc->create(['meter_id' => self::PV, 'date' => '2026-04-15', 'amount' => 35]);
        self::assertSame(['received' => 70.0, 'count' => 2, 'in_plan' => 1],
            array_intersect_key($this->row()['payouts'], array_flip(['received', 'count', 'in_plan'])));
    }

    /**
     * Ein Plan, der mit einer Zeile über 0 € endet (der Netzbetreiber zahlt ab April keinen Abschlag mehr): Ab da zählen
     * Auszahlungen wieder (dieselbe Regel wie ContractService::planRowOn und `advance_missing`: ein Abschlag über 0 €).
     */
    public function testAfterAZeroRowPayoutsCountAgain(): void
    {
        $this->showcaseWithoutPlan();
        $svc = new \Energietracker\Services\FeedInPayoutService($this->store, $this->meters, $this->i18n);
        $this->consumption->attachFeedInPayouts($svc);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 40], ['from' => '2026-04-01', 'amount_eur' => 0]]]);
        $svc->create(['meter_id' => self::PV, 'date' => '2026-03-15', 'amount' => 40]);   // im Plan
        $svc->create(['meter_id' => self::PV, 'date' => '2026-05-15', 'amount' => 55]);   // nach dem Ende des Plans
        self::assertSame(['received' => 55.0, 'count' => 1, 'in_plan' => 1],
            array_intersect_key($this->row()['payouts'], array_flip(['received', 'count', 'in_plan'])));
    }

    /**
     * Lektion 99/113: Das Beispiel der Doku (12-pv.md, 13a) rechnet die App nach, DE und EN, und die Namen der Karte stehen dort
     * wie in den Katalogen.
     */
    public function testTheDocumentedExampleHolds(): void
    {
        $this->showcaseWithoutPlan();
        $this->consumption->setPvWeather(null, null, true);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => self::PLAN]);
        $r = $this->row();
        $paid = (float)$r['advance_paid']; $rest = (float)$r['advance_remaining'];
        $root = dirname(__DIR__, 3);
        foreach ([
            'de' => ['docs/verstehen/12-pv.md', fn(float $v) => number_format($v, 2, ',', '.') . ' €', ['„', '“']],
            'en' => ['docs/en/verstehen/12-pv.md', fn(float $v) => '€' . number_format($v, 2, '.', ','), ['“', '”']],
        ] as $lang => [$file, $money, $q]) {
            $text = (string)file_get_contents("$root/$file");
            self::assertSame(1, preg_match('/<!-- doc-claim: feed-in-advance-plan \(FeedInAdvancePlanTest\) -->([\s\S]*?)<!-- \/doc-claim -->/', $text, $m), $file);
            $claim = preg_replace('/\s+/', ' ', str_replace(['**', '> '], '', $m[1]));
            foreach ([$paid + $rest, $paid, $rest] as $v) self::assertStringContainsString($money($v), $claim, "$file: " . $money($v));
            $cat = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true);
            $section = substr($text, (int)strpos($text, '## 13a.'), 4000);
            $section = preg_replace('/\s+/', ' ', str_replace('**', '', $section));
            foreach ([$cat['utility']['feedInPlan']['verdict']['payout'], $cat['utility']['feedInPlan']['verdict']['reclaim'],
                      $cat['utility']['balance']['colOpenFeedIn'], $cat['utility']['balance']['verdictLabel'], $cat['contracts']['row']['validFrom']] as $name) {
                self::assertStringContainsString($q[0] . $name . $q[1], $section, "$file: $name");
            }
        }
    }

    /** Lektion 18: Sicherung und Import kennen die Zeilen am Einspeisevertrag (kein neuer Topf). */
    public function testBackupRoundTripKeepsThePlan(): void
    {
        $this->showcaseWithoutPlan();
        $this->contracts->update(self::U, self::CID, ['advance_payments' => self::PLAN]);
        $before = $this->stored(self::CID)['advance_payments'];
        $backup = new BackupService($this->store, $this->i18n);
        $payload = $backup->export(false);
        $this->contracts->update(self::U, self::CID, ['advance_payments' => []]);
        self::assertSame([], $this->stored(self::CID)['advance_payments']);
        $backup->import($payload, false, true);
        self::assertSame($before, $this->stored(self::CID)['advance_payments']);
    }
}
