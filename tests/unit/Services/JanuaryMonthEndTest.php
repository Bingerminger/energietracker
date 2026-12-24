<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BackupService;
use Energietracker\Services\BillService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\DraftApplier;
use Energietracker\Services\Inbox\HouseholdDraft;
use Energietracker\Services\Inbox\InvoicePrices;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxDraftService;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\DraftFixture;
use Energietracker\Tests\Support\InboxFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (N4, Lektion 26) — „Monatserster des nächsten Monats“ vom Monatsersten aus gerechnet. PHP `Datum + 1 month`
 * läuft vom 29. bis 31.01. (im Schaltjahr 30. und 31.01.) über den Februar hinaus, der Monatserste danach war der
 * 01.03. statt der 01.02. Zwei Stellen nannten so einen Termin:
 *   - der Platzhalter-Termin des Tarifwechsels ohne gepflegte Frist (TariffSwitchService, „nächster Monatserster“);
 *   - der angenommene Beginn eines neuen Abschlags aus einer Rechnung ohne Datum (InvoicePrices::assumedAdvanceFrom,
 *     genutzt von Proposals und HouseholdDraft): Monatserster des Monats nach dem Tag nach dem Zeitraum.
 * Die Erwartung rechnet der Test selbst (Kalender). Erfundene Werte.
 */
#[CoversClass(TariffSwitchService::class)]
#[CoversClass(InvoicePrices::class)]
#[CoversClass(Proposals::class)]
#[CoversClass(HouseholdDraft::class)]
final class JanuaryMonthEndTest extends ServiceTestCase
{
    private InboxService $inbox;
    private InboxDraftService $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $att = new AttachmentService($this->store, $this->settings, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $proposals = new Proposals($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings);
        $proposals->setToday('2026-03-01');
        $this->inbox = new InboxService($this->store, $this->i18n, $att, new ProviderRegistry($this->settings, InboxFixture::provider()),
            $proposals, new Applier($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings, $this->i18n));
        $this->draft = new InboxDraftService($this->inbox,
            new HouseholdDraft($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings, $this->i18n, $proposals),
            new DraftApplier($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings, $this->i18n));
        $this->draft->attach(new BackupService($this->store, $this->i18n), new ActivityService($this->store, $this->settings, $this->i18n));
    }

    /** Erwartung ohne die App: Monatserster des Monats nach dem Monat von `$date`. */
    private static function firstOfNextMonth(string $date): string
    {
        [$y, $m] = array_map('intval', explode('-', $date));
        return $m === 12 ? sprintf('%04d-01-01', $y + 1) : sprintf('%04d-%02d-01', $y, $m + 1);
    }

    /** @return array<string, array{0:string, 1:string}> Tag → nächster Monatserster */
    public static function januaryDays(): array
    {
        return [
            '29.01. Normaljahr' => ['2026-01-29', '2026-02-01'], '30.01. Normaljahr' => ['2026-01-30', '2026-02-01'],
            '31.01. Normaljahr' => ['2026-01-31', '2026-02-01'], '29.01. Schaltjahr' => ['2028-01-29', '2028-02-01'],
            '30.01. Schaltjahr' => ['2028-01-30', '2028-02-01'], '31.01. Schaltjahr' => ['2028-01-31', '2028-02-01'],
            '31.12.' => ['2026-12-31', '2027-01-01'], '31.03.' => ['2026-03-31', '2026-04-01'], '15.06.' => ['2026-06-15', '2026-07-01'],
        ];
    }

    #[DataProvider('januaryDays')]
    public function testThePlaceholderSwitchDateIsTheNextFirstOfMonth(string $today, string $expected): void
    {
        $switch = new TariffSwitchService(new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n),
            $this->contracts, $this->meters, $this->i18n);
        // Strom 250 kWh je Monat (Stände an jedem Monatsersten), ein Vertrag ohne Ende und ohne Frist: kein Termin laut Vertrag
        $meterId = $this->setMeterDevices('strom', [['id' => 'd_s', 'serial' => null, 'installed_on' => '2023-12-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = []; $counter = 500.0;
        for ($d = new \DateTimeImmutable('2024-01-01'); $d->format('Y-m-d') <= $today; $d = $d->modify('+1 month'), $counter += 250.0) {
            $rows[] = ['date' => $d->format('Y-m-d'), 'counter' => $counter, 'device_id' => 'd_s'];
        }
        $this->setReadings('strom', $meterId, $rows);
        $this->contracts->create('strom', ['meter_id' => $meterId, 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis',
            'start' => '2024-01-01', 'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 31.0]],
            'base_prices' => [['from' => '2024-01-01', 'eur_per_month' => 11.0]]]);
        $r = $switch->analyze('strom', $meterId, ['today' => $today]);
        self::assertSame(['default', $expected], [$r['switch_date_source'], $r['switch_date']], "heute $today");
    }

    /** Der Zeitraum endet am Vortag: Der Tag danach ist der 29., 30. bzw. 31.01. */
    #[DataProvider('januaryDays')]
    public function testTheAssumedAdvanceStartsOnTheFirstAfterTheMonthOfTheNextDay(string $dayAfter, string $expected): void
    {
        $to = (new \DateTimeImmutable($dayAfter))->modify('-1 day')->format('Y-m-d');
        self::assertSame($expected, InvoicePrices::assumedAdvanceFrom($to), "Zeitraum bis $to");
    }

    public function testEveryDayFollowsTheCalendar(): void
    {
        for ($t = strtotime('2020-01-01 12:00 UTC'); $t <= strtotime('2031-12-31 12:00 UTC'); $t += 86400) {
            $to = gmdate('Y-m-d', $t);
            self::assertSame(self::firstOfNextMonth(gmdate('Y-m-d', $t + 86400)), InvoicePrices::assumedAdvanceFrom($to), $to);
        }
        self::assertSame(date('Y-m-01', (int)strtotime('kein Datum +1 day +1 month')), InvoicePrices::assumedAdvanceFrom('kein Datum'), 'Altwert wie bisher');
    }

    private function invoice(string $from, string $to): void
    {
        DraftFixture::add($this->store, fn($b, $n) => $this->inbox->upload($b, $n), 'i1', 'invoice', [
            'utility' => 'strom', 'supplier' => 'Nordlicht Energie GmbH', 'kind' => 'annual',
            'period_from' => $from, 'period_to' => $to, 'consumption' => '1800',
            'total_amount' => '640,00', 'advances_total' => '600,00', 'result_kind' => 'due', 'result_amount' => '40,00',
            'meter_number' => 'STR-1001', 'contract_number' => 'NL-4401', 'advance_new' => '55,00',
        ]);
    }

    /** Entwurf des Haushalts: Rechnung bis 30.01.2026 ohne Beginn des neuen Abschlags → angenommen ab 01.02.2026 (bis v3.14: 01.03.). */
    public function testTheDraftAssumesTheFirstOfFebruary(): void
    {
        $this->invoice('31.01.2025', '30.01.2026');
        $d = $this->draft->draft(null, '2026-02-15');
        $a = array_values(array_filter($d['items'], fn($i) => $i['kind'] === 'advances' && $i['utility'] === 'strom'));
        self::assertCount(1, $a, json_encode(array_column($d['items'], 'kind')));
        $f = $a[0]['fields'][0];
        self::assertSame('ap:2026-02-01', $f['name']);
        self::assertContains('assumed_date', $f['reasons']);
    }

    /** Posteingang mit Vertrag: derselbe angenommene Beginn am Vorschlag „neuer Abschlag“. */
    public function testTheProposalAssumesTheFirstOfFebruary(): void
    {
        $meter = $this->meters->defaultId('strom');
        $this->contracts->create('strom', ['meter_id' => $meter, 'provider' => 'Nordlicht Energie GmbH', 'tariff_name' => 'Basis',
            'start' => '2025-01-31', 'contract_number' => 'NL-4401',
            'working_prices' => [['from' => '2025-01-31', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2025-01-31', 'amount_eur' => 50.0]]]);
        $this->invoice('31.01.2025', '30.01.2026');
        $entry = $this->store->read('inbox.json', [])[0];
        $p = $this->inbox->preview((string)$entry['id']);
        $adv = array_values(array_filter($p['proposals'], fn($x) => $x['kind'] === 'contract_advance'));
        self::assertCount(1, $adv, json_encode(array_column($p['proposals'], 'kind')));
        self::assertSame('2026-02-01', $adv[0]['data']['from'] ?? null, json_encode($adv[0]['data']));
        self::assertSame('date', $adv[0]['assumed'] ?? null);
    }
}
