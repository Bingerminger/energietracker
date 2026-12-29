<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\Co2CostService;
use Energietracker\Services\Co2SplitService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#151) — Zwei Gasrechnungen in einem Jahr, zwei Fristen für die Erstattung der CO₂-Kosten: Die App nennt die nächste, die
 * noch offen ist. Bis v3.15.0 galt nur die der letzten Rechnung; mit ihr verschwand die frühere aus „Zu tun“.
 *
 * Erfundener Haushalt, 72 m² zur Miete: Rechnung bis 30.04.2025 vom 12.06.2025 → Frist 12.06.2026; Rechnung bis 31.12.2025 vom
 * 03.02.2026 → Frist 03.02.2027 (Rechnungsdatum + 12 Monate, wie bisher). Am Tag der Frist ist sie offen, am Tag danach nicht mehr.
 */
#[CoversClass(Co2CostService::class)]
#[CoversClass(AgendaService::class)]
final class Co2ClaimDeadlinesTest extends ServiceTestCase
{
    private TenancyService $ten;
    private Co2CostService $costs;
    private Co2SplitService $split;
    private ActivityService $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['wohnverhaeltnis' => 'miete', 'country' => 'DE', 'gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $this->ten = new TenancyService($this->store, $this->meters, $this->i18n);
        $this->costs = new Co2CostService($this->store, $this->settings, $this->meters, $this->consumption, $this->contracts, $this->i18n, $this->ten);
        $this->split = new Co2SplitService($this->costs, $this->ten, $this->settings, $this->i18n);
        $this->activity = new ActivityService($this->store, $this->settings, $this->i18n);
        $gas = (string)$this->meters->defaultId('gas');
        $this->setReadings('gas', $gas, [['date' => '2025-01-01', 'counter' => 0.0], ['date' => '2025-05-01', 'counter' => 620.0], ['date' => '2026-01-01', 'counter' => 1150.0]]);
        $this->store->write('gas/bills.json', [
            ['id' => 'b_a', 'meter_id' => $gas, 'period_from' => '2025-01-01', 'period_to' => '2025-04-30', 'issued_on' => '2025-06-12'],
            ['id' => 'b_b', 'meter_id' => $gas, 'period_from' => '2025-05-01', 'period_to' => '2025-12-31', 'issued_on' => '2026-02-03'],
        ]);
    }

    private function tenancy(array $t = ['start' => '2020-01-01']): void
    {
        $this->store->write('tenancies.json', []);
        $this->ten->create($t + ['wohnflaeche_m2' => 72, 'billing_anchor' => '01-01']);
    }

    private function agenda(): AgendaService
    {
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n), new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        $a = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n, $this->ten, $this->split);
        $a->attachActivity($this->activity);
        return $a;
    }

    /** @return list<array<string,mixed>> */
    private function claims(string $today, int $days = 365): array
    {
        return array_values(array_filter($this->agenda()->events($days, $today), fn($e) => $e['kind'] === 'co2_claim_deadline' && $e['ref']['year'] === 2025));
    }

    /** @return array<string,array{string,string,?string}> heute, Frist der Karte, Eintrag der Agenda */
    public static function days(): array
    {
        return [
            'beide offen'                 => ['2026-03-01', '2026-06-12', '2026-06-12'],
            'am Tag der ersten Frist'     => ['2026-06-12', '2026-06-12', '2026-06-12'],
            'am Tag danach'               => ['2026-06-13', '2027-02-03', '2027-02-03'],
            'am Tag der zweiten Frist'    => ['2027-02-03', '2027-02-03', '2027-02-03'],
            'beide verstrichen'           => ['2027-02-04', '2027-02-03', null],
        ];
    }

    #[DataProvider('days')]
    public function testTheNextOpenDeadlineCounts(string $today, string $card, ?string $entry): void
    {
        $this->tenancy();
        self::assertSame(['2026-06-12', '2027-02-03'], $this->split->claimDeadlines(2025));
        self::assertSame($card, $this->split->claimDeadline(2025, $today));
        self::assertSame($card, $this->consumption->atDate($today, fn() => $this->split->forYear(2025))['deadline'], 'die Karte und die API');
        self::assertSame($entry === null ? [] : [$entry], array_column($this->claims($today), 'date'), '„Zu tun“ und Kalender: ein Eintrag je Jahr');
    }

    /** Der Haken gilt der Frist, an der er gesetzt ist: Danach steht die nächste offene da, mit „Rückgängig“ wieder die erste. */
    public function testADoneDeadlineMakesRoomForTheNext(): void
    {
        $this->tenancy();
        $uid = 'co2_claim_deadline-2025';
        $id = $this->mark('2026-06-12');
        [$e] = $this->claims('2026-05-20');
        self::assertSame([$uid, '2027-02-03', null], [$e['uid'], $e['date'], $e['done']]);
        self::assertSame(['2026-06-12'], array_column($this->claims('2026-05-20', 90), 'date'), 'liegt die nächste außerhalb des Fensters, bleibt die erledigte sichtbar');
        self::assertNotNull($this->claims('2026-05-20', 90)[0]['done']);
        $this->mark('2027-02-03');
        [$e] = $this->claims('2026-05-20');
        self::assertSame('2027-02-03', $e['date']);
        self::assertNotNull($e['done'], 'beide erledigt');
        $this->activity->undo($id);
        self::assertSame(['2026-06-12', null], [$this->claims('2026-05-20')[0]['date'], $this->claims('2026-05-20')[0]['done']]);
    }

    /** Die Rechnung einer früheren Wohnung im selben Jahr gehört nicht zu diesem Mietverhältnis. */
    public function testOnlyBillsWithinTheTenancyCount(): void
    {
        $this->tenancy(['start' => '2025-05-01']);
        self::assertSame(['2027-02-03'], $this->split->claimDeadlines(2025));
        self::assertSame('2027-02-03', $this->split->claimDeadline(2025, '2026-03-01'));
        $this->tenancy(['start' => '2020-01-01', 'end' => '2025-04-30']);
        self::assertSame(['2026-06-12'], $this->split->claimDeadlines(2025));
        $this->tenancy(['start' => '2025-04-30']);
        self::assertSame(['2026-06-12', '2027-02-03'], $this->split->claimDeadlines(2025), 'ein Tag genügt');
    }

    public function testWithoutABillThereIsNoDeadline(): void
    {
        $this->tenancy();
        self::assertSame([], $this->split->claimDeadlines(2024));
        self::assertNull($this->split->claimDeadline(2024, '2026-03-01'));
    }

    /** Doku (Anleitung und API, DE und EN) nennt die Regel. */
    public function testTheDocsNameTheRule(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['docs/anleitungen/co2-aufteilung.md' => 'die nächste, die noch offen ist', 'docs/en/anleitungen/co2-aufteilung.md' => 'the next one that is still open',
                  'docs/referenz/api.md' => 'die nächste noch offene', 'docs/en/referenz/api.md' => 'the next one still open'] as $file => $needle) {
            self::assertStringContainsString($needle, (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$file")), $file);
        }
    }

    private function mark(string $date): string
    {
        $uid = 'co2_claim_deadline-2025';
        return (string)$this->activity->record(['action' => 'done', 'title_key' => 'calendar.event.co2ClaimDeadline', 'params' => ['year' => 2025, 'amount' => ''], 'subject' => ['kind' => 'co2_claim_deadline', 'uid' => $uid,
            'occurrence' => ActivityService::occurrence($uid, $date)]])['id'];
    }
}
