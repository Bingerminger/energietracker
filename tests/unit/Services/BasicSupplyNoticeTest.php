<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ContractService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\InstanceService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\StromSaldoService;
use Energietracker\Services\SummaryService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\ReportModelService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — Grundversorgung: immer zwei Wochen zu jedem Tag, auch vor dem Ende und ohne Ende, egal was bei Frist, Art
 * und Ende eingetragen ist. § 20 Abs. 1 Satz 1 StromGVV und GasGVV: „Der Grundversorgungsvertrag kann mit einer Frist von
 * zwei Wochen gekündigt werden.“ Bis v3.13 galt das nur nach dem Ende; davor rechnete die App mit der eingetragenen Frist
 * (zum Laufzeitende bzw. zum Monatsende), ohne Frist nannte sie keinen Termin.
 *
 * Handrechnung nach §§ 187 Abs. 1, 188 Abs. 2 BGB (der Tag des Zugangs zählt nicht mit, die Frist endet mit dem Ablauf
 * des Tages der zweiten Woche, der durch seine Benennung dem Zugangstag entspricht), Kündigung heute:
 *   Fr 20.11.2026 → endet Fr 04.12.2026, Wechsel 05.12.2026
 *   Sa 31.01.2026 (Monatsende) → endet Sa 14.02.2026, Wechsel 15.02.2026
 *   So 20.12.2026 (Jahreswechsel) → endet So 03.01.2027, Wechsel 04.01.2027
 *   Di 15.02.2028 (Schaltjahr) → endet Di 29.02.2028, Wechsel 01.03.2028; Mo 15.02.2027 → endet Mo 01.03.2027
 *   So 20.02.2028 → endet So 05.03.2028 (der 29.02. zählt mit), Wechsel 06.03.2028
 * Erfundene Verträge („Stadtwerke Musterstadt“).
 */
#[CoversClass(ContractService::class)]
#[CoversClass(ConsumptionService::class)]
#[CoversClass(AgendaService::class)]
#[CoversClass(TariffSwitchService::class)]
#[CoversClass(SummaryService::class)]
#[CoversClass(ReportModelService::class)]
final class BasicSupplyNoticeTest extends ServiceTestCase
{
    use ReportFixture;

    private const TODAY = '2026-11-20';

    /** @return list<mixed> switch_date, cancel_by, days_to_cancel, basis */
    private function timing(array $c, string $today = self::TODAY, string $u = 'gas', ?string $country = 'DE', bool $renewed = false, ?string $until = null): array
    {
        $t = $this->contracts->switchTiming($c + ['id' => 'c-test', 'start' => '2024-01-01'], $today, $renewed, $u, $country, $until);
        return [$t['switch_date'], $t['cancel_by'], $t['days_to_cancel'], $t['basis']];
    }

    private const BASIC = ['2026-12-05', null, null, 'basic_supply'];

    public function testWithAnEnteredNoticeTheTwoWeeksCount(): void
    {
        foreach (['gas', 'strom'] as $u) {
            // bisher: zum Laufzeitende 31.12.2026, kündigen bis 30.11.2026
            self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic', 'end' => '2026-12-31', 'notice_period_months' => 1], self::TODAY, $u), $u);
            // auch mit Frist in Tagen und „zum Laufzeitende“
            self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic', 'end' => '2027-06-30', 'notice_period_days' => 42, 'notice_mode' => 'term_end'], self::TODAY, $u), $u);
            // bisher: ohne Ende jederzeit zum Monatsende, heute + 1 Monat = 20.12. → 31.12.2026, Wechsel 01.01.2027
            self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic', 'notice_period_months' => 1, 'notice_mode' => 'month_end'], self::TODAY, $u), $u);
            // bisher: eingetragene Mindestlaufzeit bis 31.03.2027
            self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic', 'notice_period_months' => 1, 'min_term_end' => '2027-03-31'], self::TODAY, $u), $u);
        }
    }

    public function testWithAnEndOnlyTheTwoWeeksCount(): void
    {
        // bisher: Wechsel 01.01.2027 ohne Stichtag
        self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic', 'end' => '2026-12-31']));
    }

    /**
     * v3.14.0 — Ein eingetragenes Ende vor Ablauf der zwei Wochen (§ 20 Abs. 1 Satz 1 StromGVV und GasGVV: „mit einer Frist
     * von zwei Wochen“) begrenzt den Wechseltag: Die zwei Wochen sind die längste Wartezeit ab heute, nicht die kürzeste.
     * Frühestes Ende (Wechseltag − 1) und Wechseltag liegen nie nach dem eingetragenen Ende, auch wenn sich der Vertrag sonst
     * verlängern würde (Standard). Bis dahin nannte die App immer heute + 15 Tage, auch neun Tage nach dem Ende.
     * Von Hand, heute Fr 20.11.2026, letzter Tag der zwei Wochen Fr 04.12.2026:
     *   Ende 30.11.2026 (heute + 10) → Wechsel 01.12.2026
     *   Ende 03.12.2026 (heute + 13) → Wechsel 04.12.2026
     *   Ende 04.12.2026 (heute + 14) → Wechsel 05.12.2026, wie ohne Ende
     *   Ende 05.12.2026 (heute + 15) → Wechsel 05.12.2026, die zwei Wochen enden vorher
     *   Ende heute 20.11.2026        → Wechsel 21.11.2026
     */
    public function testAnEnteredEndBeforeTheTwoWeeksLimitsTheSwitch(): void
    {
        foreach (['gas', 'strom'] as $u) {
            foreach (['2026-11-30' => '2026-12-01', '2026-12-03' => '2026-12-04', '2026-12-04' => '2026-12-05', '2026-12-05' => '2026-12-05',
                      self::TODAY => '2026-11-21'] as $end => $switch) {
                self::assertSame([$switch, null, null, 'basic_supply'], $this->timing(['supply_kind' => 'basic', 'end' => $end], self::TODAY, $u), "$u, Ende $end");
                // eine eingetragene Frist ändert daran nichts (die Grundversorgung kennt nur die zwei Wochen)
                self::assertSame([$switch, null, null, 'basic_supply'], $this->timing(['supply_kind' => 'basic', 'end' => $end, 'notice_period_months' => 1], self::TODAY, $u), "$u, Ende $end, Frist");
            }
        }
        // das Beispiel im Überblick (DE und EN) rechnet die App so (Lektion 99)
        foreach (['docs/verstehen/00-overview.md' => 'Ende Mo 30.11.2026, Wechsel Di 01.12.2026', 'docs/en/verstehen/00-overview.md' => 'end Mon 30.11.2026, switch Tue 01.12.2026'] as $file => $w) {
            $md = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file));
            $pos = strpos($md, '<!-- doc-claim: basic-supply-notice -->');
            self::assertNotFalse($pos, $file);
            self::assertStringContainsString($w, substr($md, $pos, 3000), $file);
        }
    }

    /** Vertragsstatus und „Wechsel prüfen“ nennen bei einem Ende in sechs Tagen denselben Tag nach dem Ende, die Agenda das Ende. */
    public function testStatusTariffSwitchAndAgendaAgreeOnTheEnd(): void
    {
        [$meterId, $c] = $this->household(['end' => '2026-11-26']);
        $row = $this->statusRow($meterId, (string)$c['id']);
        // bisher: Wechsel 05.12.2026, neun Tage nach dem Ende
        self::assertSame(['basic_supply', '2026-11-27', '2026-11-26', 6], [$row['notice_basis'], $row['switch_date'], $row['cancel_end'], $row['days_until_end']]);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $sw = (new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n, null, $this->settings))->analyze('gas', $meterId, ['today' => self::TODAY]);
        self::assertSame(['basic_supply', '2026-11-27'], [$sw['current']['basis'], $sw['switch_date']]);
        $kinds = array_column(array_filter($this->agenda()->events(90, self::TODAY), fn($e) => ($e['ref']['contract_id'] ?? null) === $c['id']), 'date', 'kind');
        self::assertSame('2026-11-26', $kinds['term_end'] ?? null, 'das eingetragene Ende bleibt ein Termin');
        self::assertArrayNotHasKey('cancel_by', $kinds);
    }

    public function testWithoutEndAndNoticeTheTwoWeeksCount(): void
    {
        // bisher: kein Termin (`unknown`)
        self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic']));
        self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic', 'notice_mode' => 'any_day']));
    }

    public function testMonthEndYearEndAndLeapDayByHand(): void
    {
        $basic = ['supply_kind' => 'basic', 'notice_period_months' => 3];
        self::assertSame(['2026-02-15', null, null, 'basic_supply'], $this->timing($basic, '2026-01-31'), 'Monatsende: kein Monatsende der Frist');
        self::assertSame(['2027-01-04', null, null, 'basic_supply'], $this->timing($basic, '2026-12-20'), 'über den Jahreswechsel');
        self::assertSame(['2028-03-01', null, null, 'basic_supply'], $this->timing($basic, '2028-02-15'), 'endet am Schalttag');
        self::assertSame(['2027-03-02', null, null, 'basic_supply'], $this->timing($basic, '2027-02-15'), 'ohne Schalttag: endet am 01.03.');
        self::assertSame(['2028-03-06', null, null, 'basic_supply'], $this->timing($basic, '2028-02-20'), 'der 29.02. zählt mit');
    }

    public function testOtherContractsKeepTheirRule(): void
    {
        $c = ['end' => '2026-12-31', 'notice_period_months' => 1];
        $fixed = ['2027-01-01', '2026-11-30', 10, 'fixed_end'];
        foreach (['special', null, '', 'unbekannt'] as $kind) {
            self::assertSame($fixed, $this->timing($c + ['supply_kind' => $kind]), 'Art ' . var_export($kind, true));
        }
        self::assertSame($fixed, $this->timing($c + ['supply_kind' => 'basic'], self::TODAY, 'gas', 'AT'), 'Land ohne Regeln');
        self::assertSame($fixed, $this->timing($c + ['supply_kind' => 'basic'], self::TODAY, 'gas', null), 'ohne Land');
        self::assertSame($fixed, $this->timing($c + ['supply_kind' => 'basic'], self::TODAY, 'wasser'), 'Wasser');
        // eingetragene Frist von sieben Tagen zu jedem Tag: 20.11. + 7 = 27.11., Wechsel 28.11.
        self::assertSame(['2026-11-28', '2026-11-20', 0, 'open_ended'],
            $this->timing(['supply_kind' => 'basic', 'notice_period_days' => 7, 'notice_mode' => 'any_day'], self::TODAY, 'fernwaerme'), 'Fernwärme');
        $heat = $this->contracts->switchTiming(['start' => '2017-01-01', 'end' => '2026-12-31', 'supply_kind' => 'basic'], self::TODAY, false, 'fernwaerme', 'DE');
        self::assertSame(['2032-01-01', '2026-03-31', 'fixed_end'], [$heat['switch_date'], $heat['cancel_by'], $heat['basis']], 'Fernwärme nach § 32 AVBFernwärmeV bleibt');
    }

    public function testAContractThatDoesNotRunTodayKeepsItsRule(): void
    {
        // vorbei: Ende vor heute, ohne Verlängerung (etwa abgelöst)
        self::assertSame(['2026-01-01', null, null, 'fixed_end'], $this->timing(['supply_kind' => 'basic', 'end' => '2025-12-31', 'auto_renews' => false]));
        // beginnt erst
        self::assertSame([null, null, null, 'unknown'], $this->timing(['supply_kind' => 'basic', 'start' => '2027-01-01']));
        self::assertSame(['2028-01-01', null, null, 'fixed_end'], $this->timing(['supply_kind' => 'basic', 'start' => '2027-01-01', 'end' => '2027-12-31']));
        // verlängert sich nicht und endet vor Ablauf der zwei Wochen: endet ohnehin zu seinem Ende
        self::assertSame(['2026-12-01', null, null, 'fixed_end'], $this->timing(['supply_kind' => 'basic', 'end' => '2026-11-30', 'auto_renews' => false]));
        // … endet er erst danach, gelten die zwei Wochen
        self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic', 'end' => '2026-12-31', 'auto_renews' => false]));
        self::assertSame(self::BASIC, $this->timing(['supply_kind' => 'basic', 'end' => '2026-12-04', 'auto_renews' => false]), 'Ende = letzter Tag der Frist');
    }

    public function testRenewedItStaysAsBeforeAndASuccessorStillCounts(): void
    {
        $c = ['supply_kind' => 'basic', 'end' => '2025-12-31', 'notice_period_months' => 1];
        self::assertSame(self::BASIC, $this->timing($c, self::TODAY, 'strom', 'DE', true));
        // verlängert bis zum Folgevertrag ab 01.02.2027: dessen Beginn, wie bisher
        self::assertSame(['2027-02-01', null, null, 'renewed'], $this->timing($c, self::TODAY, 'strom', 'DE', true, '2027-01-31'));
    }

    /** Ein Gaszähler mit Ablesungen 2025/2026 und ein Grundversorgungsvertrag; @return array{0:string,1:array<string,mixed>} */
    private function household(array $contract): array
    {
        $this->settings->set(['active_utilities' => ['gas', 'strom'], 'gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $meterId = $this->setMeterDevices('gas', [['id' => 'd_g', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        for ($i = 0, $t = strtotime('2025-01-01'); date('Y-m-d', $t) <= '2026-11-01'; $t = strtotime('+1 month', $t), $i++) {
            $rows[] = ['date' => date('Y-m-d', $t), 'counter' => 100.0 * $i, 'device_id' => 'd_g'];
        }
        $this->setReadings('gas', $meterId, $rows);
        $c = $this->contracts->create('gas', $contract + ['meter_id' => $meterId, 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Grundversorgung',
            'start' => '2025-01-01', 'supply_kind' => 'basic', 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 12.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 120.0]]]);
        return [$meterId, $c];
    }

    private function statusRow(string $meterId, string $cid): array
    {
        return array_column($this->consumption->contractStatus('gas', $this->meters->get('gas', $meterId), self::TODAY)['contracts'], null, 'contract_id')[$cid];
    }

    private function agenda(): AgendaService
    {
        $recs = (new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n));
        return new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n);
    }

    /** Vertragsstatus, Erinnerung, Agenda und Home Assistant: kein „Kündigen bis …“, das Vertragsende bleibt ein Termin. */
    public function testStatusRemindersAgendaAndSummaryShowNoDeadline(): void
    {
        [$meterId, $c] = $this->household(['end' => '2026-12-31', 'notice_period_months' => 1]);
        $row = $this->statusRow($meterId, (string)$c['id']);
        // bisher: fixed_end, kündigen bis 30.11.2026 (10 Tage), Erinnerung Stufe 2 zum Stichtag, Wechsel 01.01.2027
        self::assertSame(['basic_supply', '2026-12-05', null, null, false, false],
            [$row['notice_basis'], $row['switch_date'], $row['cancel_by'], $row['days_to_cancel'], $row['renewed'], $row['cancel_missed']]);
        // jederzeit kündbar mit Ende: erinnert ans Ende (41 Tage, Stufe 1 bis 90 Tage), wie jeder jederzeit kündbare befristete Vertrag
        self::assertSame(['end', 41, 1, true], [$row['remind_basis'], $row['days_until_end'], $row['remind_stage'], $row['should_remind']]);

        $kinds = array_column(array_filter($this->agenda()->events(90, self::TODAY), fn($e) => ($e['ref']['contract_id'] ?? null) === $c['id']), 'date', 'kind');
        self::assertArrayNotHasKey('cancel_by', $kinds, 'bisher „Kündigen bis 30.11.2026“');
        self::assertSame('2026-12-31', $kinds['term_end'] ?? null, 'das eingetragene Ende bleibt ein Termin');

        $agenda = $this->agenda();
        $deliveries = new DeliveryService($this->store, $this->meters, $this->i18n);
        $summary = new SummaryService($this->settings, $this->meters, $this->readings, $this->consumption,
            new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n),
            $deliveries, new PvSummaryService($this->consumption), new StromSaldoService($this->consumption), $agenda, new InstanceService($this->store));
        $m = array_values(array_filter($summary->build('gas', null, self::TODAY)['meters'], fn($x) => $x['meter_id'] === $meterId))[0];
        self::assertSame([null, null], [$m['contract']['cancel_by'], $m['contract']['days_to_cancel']], 'Home Assistant: kein Stichtag');
    }

    public function testAMissedEnteredDeadlineIsNoLongerMissed(): void
    {
        // drei Monate Frist zum 31.12.2026: bisher Stichtag 30.09.2026 verpasst („Kündigungsfrist verstrichen“)
        [$meterId, $c] = $this->household(['end' => '2026-12-31', 'notice_period_months' => 3]);
        $row = $this->statusRow($meterId, (string)$c['id']);
        self::assertSame([false, null, 'basic_supply', '2026-12-05'], [$row['cancel_missed'], $row['cancel_by'], $row['notice_basis'], $row['switch_date']]);
    }

    public function testWithoutEndAndNoticeTheStatusNamesTheTwoWeeks(): void
    {
        [$meterId, $c] = $this->household([]);
        $row = $this->statusRow($meterId, (string)$c['id']);
        // bisher: `unknown` ohne Termin
        self::assertSame(['basic_supply', '2026-12-05', null, null, true],
            [$row['notice_basis'], $row['switch_date'], $row['cancel_by'], $row['remind_basis'], $row['is_open_ended']]);
    }

    /** Jahresbericht: der Satz unter dem Vertrag und das Bild der Druckansicht wie Vertragskarte und Zeitstrahl. */
    public function testTheYearlyReportNamesTheTwoWeeks(): void
    {
        $timeline = function (): array {
            $m = $this->reportServices()['model']->build(2026, ['today' => self::TODAY]);
            $rows = array_values(array_filter($m['agenda']['timelines'] ?? [], fn($t) => $t['utility'] === 'gas'));
            self::assertCount(1, $rows, 'ein laufender Gasvertrag');
            return $rows[0];
        };
        [, $c] = $this->household(['end' => '2026-12-31', 'notice_period_months' => 1]);
        $t = $timeline();
        // bisher: „Vertrag seit 01.01.2025. Damit er zum 31.12.2026 endet, muss die Kündigung bis 30.11.2026 beim Anbieter sein.“
        self::assertSame('Vertrag seit 01.01.2025. In der Grundversorgung ist er jederzeit mit zwei Wochen Frist kündbar. Heute gekündigt, endet er frühestens am 04.12.2026.',
            $t['sentence']);
        self::assertSame(['basic_supply', false, null, '2026-12-05'],
            [$t['explainer']['notice_basis'] ?? null, $t['explainer']['renewed'] ?? null, $t['explainer']['cancel_by'], $t['explainer']['switch_date']]);
        $cancel = $this->i18n->t('report.timeline.cancel');
        self::assertNotContains($cancel, array_column($t['points'], 'label'), 'kein Stichtag im Bild des PDF');

        // Gegenstück: derselbe Vertrag als Sondervertrag nennt den Stichtag wie bisher und trägt kein `notice_basis`
        $this->contracts->update('gas', (string)$c['id'], ['supply_kind' => 'special']);
        $s = $timeline();
        self::assertStringContainsString('Kündigung bis 30.11.2026', $s['sentence']);
        self::assertContains($cancel, array_column($s['points'], 'label'), 'das Gegenstück zeigt den Stichtag (sonst prüfte die Zeile oben nichts)');
        self::assertArrayNotHasKey('notice_basis', $s['explainer']);
        self::assertArrayNotHasKey('renewed', $s['explainer']);
    }

    /** Das Beispiel im Überblick (DE und EN) rechnet die App so; Wortlaut, Quelle und Hinweis stehen dabei. */
    public function testTheOverviewExampleIsWhatTheAppComputes(): void
    {
        $t = $this->contracts->switchTiming(['start' => '2024-01-01', 'end' => '2026-12-31', 'supply_kind' => 'basic', 'notice_period_months' => 1], '2026-11-20', false, 'strom', 'DE');
        self::assertSame('2026-12-05', $t['switch_date']);
        $earliest = date('d.m.Y', (int)strtotime($t['switch_date'] . ' -1 day'));
        foreach (['docs/verstehen/00-overview.md' => ['Fr 20.11.2026', 'Sa 05.12.2026', 'Hinweis, keine Rechtsberatung', 'heute + 15 Tage'],
                  'docs/en/verstehen/00-overview.md' => ['Fri 20.11.2026', 'Sat 05.12.2026', 'Note, not legal advice', 'today + 15 days']] as $file => $words) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file);
            $pos = strpos($md, '<!-- doc-claim: basic-supply-notice -->');
            self::assertNotFalse($pos, "$file: Abschnitt fehlt");
            $part = (string)preg_replace('/\s+/u', ' ', substr($md, $pos, 2600));
            foreach ([...$words, $earliest, '„Der Grundversorgungsvertrag kann mit einer Frist von zwei Wochen gekündigt werden.“', 'StromGVV', 'GasGVV', '187', '188'] as $w) {
                self::assertStringContainsString($w, $part, "$file: „{$w}“");
            }
        }
        // die API-Referenz nennt die Grundlage auch vor dem Ende
        foreach (['docs/referenz/api.md' => 'auch vor dem Ende', 'docs/en/referenz/api.md' => 'also before the end'] as $file => $w) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file);
            self::assertSame(1, preg_match('/^\|[^\n]*<!-- doc-claim: contract-status-notice-basis -->[^\n]*$/m', $md, $m));
            self::assertStringContainsString($w, $m[0], $file);
            self::assertStringNotContainsString('nach dem Ende: zwei Wochen', $m[0], $file);
        }
        // … und der Abschnitt zur KI: `assumed` in der Grundversorgung auch mit eingetragener Frist (wie der Test in
        // McpRightsFieldsTest), nicht mehr „ohne eingetragene Frist“ für beide Fälle
        foreach (['docs/referenz/api.md' => ['- **Frist:** `notice_source`', 'immer, auch mit eingetragener Frist'],
                  'docs/en/referenz/api.md' => ['- **Deadline:** `notice_source`', 'always, also with an entered notice period']] as $file => [$head, $w]) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file);
            $pos = strpos($md, $head);
            self::assertNotFalse($pos, $file);
            $part = (string)preg_replace('/\s+/u', ' ', substr($md, $pos, (int)strpos($md, "\n- **", $pos + 5) - $pos));
            self::assertStringContainsString($w, $part, $file);
        }
    }

    /** „Wechsel prüfen“: Wechsel zwei Wochen nach heute statt zum Laufzeitende bzw. zum nächsten Monatsersten. */
    public function testTheTariffSwitchStartsAfterTwoWeeks(): void
    {
        $meterId = $this->setMeterDevices('strom', [['id' => 'd1', 'serial' => null, 'installed_on' => '2024-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        for ($i = 0, $t = strtotime('2024-01-01'); date('Y-m', $t) <= '2025-07'; $t = strtotime('+1 month', $t), $i++) {
            $rows[] = ['date' => date('Y-m-d', $t), 'counter' => 100.0 * $i, 'device_id' => 'd1'];
        }
        $this->setReadings('strom', $meterId, $rows);
        $c = $this->contracts->create('strom', ['meter_id' => $meterId, 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Grundversorgung',
            'start' => '2024-01-01', 'end' => '2025-12-31', 'notice_period_months' => 1, 'supply_kind' => 'basic',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0]]]);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $with = (new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n, null, $this->settings))->analyze('strom', $meterId, ['today' => '2025-07-10']);
        // Do 10.07.2025 + 14 Tage = Do 24.07.2025 (letzter Tag), Wechsel 25.07.2025; bisher 01.01.2026, kündigen bis 30.11.2025
        self::assertSame(['basic_supply', '2025-07-25', 'contract', null, false],
            [$with['current']['basis'], $with['switch_date'], $with['switch_date_source'], $with['current']['cancel_by'], $with['current']['renewed']]);
        // ohne Land (keine Regeln) wie bisher zum Laufzeitende
        $without = (new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n))->analyze('strom', $meterId, ['today' => '2025-07-10']);
        self::assertSame(['fixed_end', '2026-01-01', '2025-11-30'], [$without['current']['basis'], $without['switch_date'], $without['current']['cancel_by']]);
        // ohne Ende und ohne Frist: bisher der Platzhalter (nächster Monatserste 01.08.2025)
        $this->contracts->update('strom', (string)$c['id'], ['end' => null, 'notice_period_months' => null]);
        $open = (new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n, null, $this->settings))->analyze('strom', $meterId, ['today' => '2025-07-10']);
        self::assertSame(['basic_supply', '2025-07-25', 'contract'], [$open['current']['basis'], $open['switch_date'], $open['switch_date_source']]);
    }
}
