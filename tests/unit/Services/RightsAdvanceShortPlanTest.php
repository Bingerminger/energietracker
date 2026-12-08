<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ContractService;
use Energietracker\Services\RightsService;
use Energietracker\Services\Rights\ContractChecks;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — „Abschlag deutlich zu hoch“ bei kurzen Plänen: Decken die genannten Termine kein ganzes Jahr
 * (ContractService::shortPlan, Termine × Takt unter zehn Monaten), zählt die Prüfung die Raten je Jahr aus dem Takt
 * (zwölf durch den Takt), wie die übrigen Ansichten. Bisher zählte sie die Termine: Bei fünf Monatsterminen war die
 * Bezugsgröße Jahreskosten ÷ 5 statt ÷ 12, ein zu hoher Abschlag fiel nicht auf. Jahrespläne bleiben bei der Zahl
 * ihrer Termine (elf Monatstermine: elf Raten).
 *
 * Handrechnung (erfundener Haushalt wie RightsAdvanceTest): Strom, Rechnung 2025 über 3.000 kWh in 365 Tagen, 30 ct/kWh,
 * Grundpreis 12 € im Monat → 3.000 × 0,30 + 12 × 12 = 1.044 € im Jahr. Einzug 01.05.2026, Abschlagsplan des
 * Versorgers mit fünf Monatsterminen (05.05. bis 05.09.2026) zu je 110 €. Heute 10.06.2026, nächste Rate 05.07.2026.
 *   neu:     1.044 ÷ 12 = 87 € je Rate; 110 € sind 26 % und 23 € darüber → Befund
 *   bisher:  1.044 ÷ 5 = 208,80 € je Rate; 110 € liegen weit darunter → kein Befund
 */
#[CoversClass(ContractChecks::class)]
final class RightsAdvanceShortPlanTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    private string $meterId = '';
    private RightsService $rights;
    private BillService $bills;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['billing_cycle_anchor_strom' => '01-01', 'country' => 'DE']);
        $this->meterId = $this->setMeterDevices('strom', [['id' => 'd_sp', 'serial' => null, 'installed_on' => '2024-12-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        for ($d = '2024-12-01'; $d <= self::TODAY; $d = date('Y-m-d', (int)strtotime("$d +1 month"))) $rows[] = $d;
        $rows[] = self::TODAY;
        $this->setReadings('strom', $this->meterId, array_map(fn($d) => ['date' => $d, 'device_id' => 'd_sp',
            'counter' => round(3000.0 / 365 * (strtotime($d) - strtotime('2024-12-01')) / 86400, 3)], array_values(array_unique($rows))));
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $this->bills->create('strom', ['meter_id' => $this->meterId, 'kind' => 'annual', 'period_from' => '2025-01-01',
            'period_to' => '2025-12-31', 'issued_on' => '2026-02-20', 'invoice' => ['energy_kwh' => 3000.0, 'amount_eur' => 1044.0]]);
        $periods = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $this->bills);
        $checks = new ContractChecks($this->contracts, $this->meters, $this->consumption, $this->bills, $periods, $this->i18n);
        $this->rights = new RightsService($this->settings, $this->i18n);
        $this->rights->register('advance_high', fn(string $today, string $country): array => $checks->advanceHigh($today, $country));
    }

    /** @param list<string> $dates */
    private static function row(string $from, float $amount, array $dates): array
    {
        return ['from' => $from, 'amount_eur' => $amount, 'due_dates' => $dates];
    }

    /** @return list<string> n Termine im Abstand von `$every` Monaten ab `$first` */
    private static function dates(string $first, int $n, int $every = 1): array
    {
        return array_map(fn($k) => ContractService::addMonthsClamped($first, $k * $every), range(0, $n - 1));
    }

    public function testATooHighAdvanceInAShortPlanIsFound(): void
    {
        $c = $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2026-05-01',
            'working_prices' => [['from' => '2026-05-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2026-05-01', 'eur_per_month' => 12.0]],
            'advance_payments' => [self::row('2026-05-05', 110.0, self::dates('2026-05-05', 5))]]);
        self::assertNotNull(ContractService::shortPlan(self::row('2026-05-05', 110.0, self::dates('2026-05-05', 5))), 'Vorbedingung: kurzer Plan');
        $f = $this->rights->run('advance_high', self::TODAY);
        self::assertCount(1, $f, 'bisher kein Befund (Bezugsgröße 1.044 ÷ 5)');
        $f = $f[0];
        self::assertSame(['strom', $c['id'], 12, '2026-07-05', 87.0, 23.0, 26],
            [$f['utility'], $f['contract_id'], $f['facts']['per_year'], $f['facts']['next_due'], $f['facts']['measure_eur'], $f['amount_eur'], $f['facts']['over_pct']]);
        self::assertSame([1044.0, 87.0, 1], [$f['facts']['annual_cost_eur'], $f['facts']['assessment_eur'], $f['facts']['every_months']]);
    }

    public function testAFittingAdvanceInAShortPlanGivesNoFinding(): void
    {
        // 95 € sind 9 % über 87 €: unter der Schwelle (und kein Fehlalarm durch die neue Bezugsgröße)
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2026-05-01',
            'working_prices' => [['from' => '2026-05-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2026-05-01', 'eur_per_month' => 12.0]],
            'advance_payments' => [self::row('2026-05-05', 95.0, self::dates('2026-05-05', 5))]]);
        self::assertSame([], $this->rights->run('advance_high', self::TODAY));
    }

    /** Raten je Jahr der nächsten Rate: kurz aus dem Takt, Jahrespläne und Rhythmen wie bisher. */
    public function testInstallmentsPerYear(): void
    {
        $per = fn(array $plan, string $today = self::TODAY) => ContractChecks::nextRate($plan, $today)['per_year'] ?? null;
        // kurz: 5 × 1 = 5, 3 × 2 = 6, 3 × 3 = 9 Monate (unter zehn) → 12, 6, 4 (bisher 5, 3, 3)
        self::assertSame(12, $per([self::row('2026-05-05', 110.0, self::dates('2026-05-05', 5))]));
        self::assertSame(6, $per([self::row('2026-05-15', 220.0, self::dates('2026-05-15', 3, 2))]));
        self::assertSame(4, $per([self::row('2026-05-15', 330.0, self::dates('2026-05-15', 3, 3))]));
        // nach dem letzten genannten Termin (die nächste Rate ist angenommen): weiter zwölf
        self::assertSame(['2026-10-05', 12], [ContractChecks::nextRate([self::row('2026-05-05', 110.0, self::dates('2026-05-05', 5))], '2026-09-10')['due'],
            $per([self::row('2026-05-05', 110.0, self::dates('2026-05-05', 5))], '2026-09-10')]);
        // eine kurze Zeile, danach eine neue Zeile: die Raten der kurzen Zeile zählen weiter im Takt (eine Rate deckt einen Monat)
        self::assertSame(12, $per([self::row('2026-05-05', 110.0, self::dates('2026-05-05', 5)), ['from' => '2026-10-05', 'amount_eur' => 95.0]]));
        // Jahrespläne: zehn (Februar bis November), elf Monatstermine, fünf zweimonatliche, vier vierteljährliche
        self::assertSame(10, $per([self::row('2026-02-05', 95.0, self::dates('2026-02-05', 10))]));
        self::assertSame(11, $per([self::row('2026-02-05', 95.0, self::dates('2026-02-05', 11))]));
        self::assertSame(5, $per([self::row('2026-01-15', 200.0, self::dates('2026-01-15', 5, 2))]));
        self::assertSame(4, $per([self::row('2026-02-15', 260.0, self::dates('2026-02-15', 4, 3))]));
        // ungleiche Abstände (kein Takt): die Zahl der Termine
        self::assertSame(3, $per([self::row('2026-05-05', 150.0, ['2026-05-05', '2026-07-05', '2026-08-05'])]));
        // ohne Termine: monatlich 12, alle zwei Monate 6
        self::assertSame(12, $per([['from' => '2026-01-01', 'amount_eur' => 87.0]]));
        self::assertSame(6, $per([['from' => '2026-01-15', 'amount_eur' => 174.0, 'every_months' => 2]]));
    }
}
