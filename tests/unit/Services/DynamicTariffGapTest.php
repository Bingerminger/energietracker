<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\MarketPriceService;
use Energietracker\Services\TariffComparisonService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B4, E56) — ein Monat ohne Börsenpreis nimmt nicht still den Preis eines anderen Monats.
 *
 * Bis v3.14 ließ `MarketPriceService::expand()` einen Monat ohne Lastgang und ohne Monatsmittel (auch nicht in den drei
 * Vorjahren) aus; der Rückblick fand dann über `valueValidOn` den Preis des Vormonats, vor dem ersten Eintrag über
 * `firstValue` den eines späteren Monats. Wechsel prüfen tat dasselbe über `priceOnDay`. Jetzt: nicht rechenbar,
 * genannt, nicht in der Summe.
 */
#[CoversClass(TariffComparisonService::class)]
#[CoversClass(TariffSwitchService::class)]
#[CoversClass(MarketPriceService::class)]
final class DynamicTariffGapTest extends ServiceTestCase
{
    private string $meterId;
    private string $dynId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $rows = [];
        for ($m = 0; $m <= 12; $m++) {
            $rows[] = ['date' => date('Y-m-d', (int)strtotime("2025-01-01 +$m months")), 'counter' => 250.0 * $m, 'device_id' => 'd1'];
        }
        $this->setReadings('strom', $this->meterId, $rows);
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'A', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]]]);
        $this->dynId = (string)$this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'B', 'start' => '2025-01-01',
            'is_shadow' => true, 'shadow_label' => 'Dynamisch', 'price_model' => 'dynamic',
            'dynamic' => ['markup_ct_per_kwh' => '15', 'base_eur_month' => 10, 'vat_pct' => 19]])['id'];
    }

    private function market(): MarketPriceService
    {
        return new MarketPriceService($this->store, $this->i18n);
    }

    /** @param list<int> $months Monate 2025 mit Monatsmittel 100 €/MWh */
    private function importMonths(array $months): void
    {
        $this->market()->importCsv(implode("\n", array_map(fn($m) => sprintf('2025-%02d;100', $m), $months)));
    }

    /** @return array<string,mixed> */
    private function dynRow(): array
    {
        $r = (new TariffComparisonService($this->consumption, $this->contracts, $this->meters, $this->i18n, $this->market()))
            ->compare('strom', $this->meterId, 2025);
        return array_values(array_filter($r['rows'], fn($x) => $x['contract_id'] === $this->dynId))[0];
    }

    /**
     * Handrechnung: 250 kWh je Monat, Börse 10 ct, USt 19 %, Aufschlag 15 ct → 26,9 ct; je Monat 250 × 0,269 + 10 € =
     * 77,25 €. Juli ohne Preis: elf Monate, 11 × 77,25 = 849,75 € (bis v3.14: zwölf Monate, 927 €, Juli mit dem Juni-Preis).
     */
    public function testAMonthWithoutPriceInTheMiddleIsNamedAndNotCounted(): void
    {
        $this->importMonths([1, 2, 3, 4, 5, 6, 8, 9, 10, 11, 12]);
        $row = $this->dynRow();
        self::assertSame(11, $row['months_covered']);
        self::assertEqualsWithDelta(849.75, $row['total_eur'], 0.005);
        self::assertEqualsWithDelta(2750.0, $row['consumption'], 0.05, 'die Menge des Juli fehlt auch in der Menge');
        self::assertSame(['2025-07'], $row['dynamic_missing_months']);
        self::assertFalse($row['covers_full_period']);
    }

    /** Vor dem ersten Monat mit Preis: Januar und Februar nahmen bis v3.14 den März-Preis (`firstValue`). */
    public function testMonthsBeforeTheFirstPriceAreNamedAndNotCounted(): void
    {
        $this->importMonths(range(3, 12));
        $row = $this->dynRow();
        self::assertSame(10, $row['months_covered']);
        self::assertEqualsWithDelta(772.5, $row['total_eur'], 0.005, '10 × 77,25 €');
        self::assertSame(['2025-01', '2025-02'], $row['dynamic_missing_months']);
    }

    /**
     * Beide Speicher: Fehlt das Monatsmittel des Juli, sind aber seine Viertelstundenpreise geladen (Seite Flexibilität),
     * gilt deren Mittel (hier 10 ct) — der Juli ist rechenbar, 927 €. Unter 90 % Abdeckung gilt er weiter als ohne Preis.
     */
    public function testQuarterHourPricesFillAMonthWithoutMonthlyMean(): void
    {
        $this->importMonths([1, 2, 3, 4, 5, 6, 8, 9, 10, 11, 12]);
        $intervals = new IntervalService($this->store, $this->settings);
        $tz = new \DateTimeZone('Europe/Berlin');
        $from = (new \DateTimeImmutable('2025-07-01 00:00', $tz))->getTimestamp();
        $to = (new \DateTimeImmutable('2025-08-01 00:00', $tz))->getTimestamp();
        $slots = [];
        for ($t = $from; $t < $to; $t += 900) $slots[$t] = 10.0;
        // erst 80 % der Viertelstunden: nicht genug
        $intervals->mergePrices(array_slice($slots, 0, (int)(count($slots) * 0.8), true), 'smard');
        $market = new MarketPriceService($this->store, $this->i18n, null, $intervals);
        self::assertNull($market->intervalMonthCt('2025-07'));
        $intervals->mergePrices($slots, 'smard');
        $market = new MarketPriceService($this->store, $this->i18n, null, $intervals);
        self::assertSame(['ct' => 10.0, 'assumed' => false, 'from' => '2025-07'], $market->monthCt('2025-07'));
        $r = (new TariffComparisonService($this->consumption, $this->contracts, $this->meters, $this->i18n, $market))
            ->compare('strom', $this->meterId, 2025);
        $row = array_values(array_filter($r['rows'], fn($x) => $x['contract_id'] === $this->dynId))[0];
        self::assertSame(12, $row['months_covered']);
        self::assertEqualsWithDelta(927.0, $row['total_eur'], 0.005);
        self::assertSame([], $row['dynamic_missing_months']);
    }

    /** Ohne Lücke ändert sich nichts: zwölf Monate, 927 €, keine fehlenden Monate. */
    public function testWithoutGapNothingChanges(): void
    {
        $this->importMonths(range(1, 12));
        $row = $this->dynRow();
        self::assertSame(12, $row['months_covered']);
        self::assertEqualsWithDelta(927.0, $row['total_eur'], 0.005);
        self::assertSame([], $row['dynamic_missing_months']);
    }

    /**
     * Wechsel prüfen: Juli 2026 hat keinen Preis (auch Juli 2025 bis 2023 nicht). Das Angebot ist nicht rechenbar und
     * nennt den Monat; bis v3.14 rechnete es den Juli mit dem Preis des Juni.
     */
    public function testSwitchNamesTheMissingMonthInsteadOfTakingThePreviousOne(): void
    {
        $this->importMonths([1, 2, 3, 4, 5, 6, 8, 9, 10, 11, 12]);
        $switch = (new TariffSwitchService(new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n),
            $this->contracts, $this->meters, $this->i18n, $this->market()))->analyze('strom', $this->meterId, ['today' => '2026-01-15']);
        $cand = array_values(array_filter($switch['candidates'], fn($c) => ($c['contract_id'] ?? null) === $this->dynId))[0];
        self::assertFalse($cand['computable']);
        self::assertContains('2026-07', $cand['dynamic_missing_months']);
        self::assertNull($cand['year1_eur']);
        self::assertStringNotContainsString('{', (string)$cand['note']);
    }

    /** @param list<int> $years Monatsmittel je Jahr: Monat m kostet m ct (Januar 1 ct … Dezember 12 ct), in jedem Jahr gleich */
    private function importRisingYears(array $years): void
    {
        foreach ($years as $y) $this->market()->importCsv(implode("\n", array_map(fn($m) => sprintf('%d-%02d;%d', $y, $m, 10 * $m), range(1, 12))));
    }

    /** @return array<string,mixed> der dynamische Kandidat in Wechsel prüfen bei gewähltem Wechseltag */
    private function switchCandidate(string $switchDate): array
    {
        $r = (new TariffSwitchService(new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n),
            $this->contracts, $this->meters, $this->i18n, $this->market()))->analyze('strom', $this->meterId, ['today' => '2026-01-15', 'switch_date' => $switchDate]);
        return array_values(array_filter($r['candidates'], fn($c) => ($c['contract_id'] ?? null) === $this->dynId))[0];
    }

    /**
     * Wechsel weit in der Zukunft (lange Bindung, gewählter Termin): Jahr 2 reicht über heute + 36 Monate hinaus. Bis v3.14
     * galt dort still der letzte angelegte Preis. Monat m kostet in jedem Jahr m ct, also kosten beide Jahre gleich viel.
     * Handrechnung: 250 kWh je Monat, (m × 1,19 + 15) ct, 10 € im Monat; Summe m = 78
     *   → 2,5 × (78 × 1,19 + 12 × 15) + 120 = 2,5 × 272,82 + 120 = 802,05 €.
     * Mit dem Dezemberpreis für alle zwölf Monate wären es 2,5 × (144 × 1,19 + 180) + 120 = 998,40 € (so rechnete Jahr 2 bei
     * Wechsel am 01.12.2028 und heute im Dezember 2026), mit nur dem Januar 2030 zum Dezemberpreis 834,78 €.
     */
    public function testAFarSwitchPricesTheSecondYearMonthByMonth(): void
    {
        $this->importRisingYears([2025, 2026, 2027]);
        foreach (['2026-03-01', '2028-02-01', '2028-12-01'] as $switchDate) {
            $c = $this->switchCandidate($switchDate);
            self::assertTrue($c['computable'], $switchDate);
            self::assertEqualsWithDelta(802.05, $c['year1_eur'], 0.005, "$switchDate, Jahr 1");
            self::assertEqualsWithDelta(802.05, $c['year2_eur'], 0.005, "$switchDate, Jahr 2");
        }
    }

    /**
     * Ohne Preise für 2027 liegen Januar bis November 2030 mehr als drei Jahre hinter dem letzten Wert. Für künftige Monate gilt das
     * jüngste Jahr mit Preis, so weit es auch zurückliegt, gezählt als Annahme: alle 24 Monate, beide Jahre 802,05 €.
     */
    public function testAFarSwitchUsesTheLatestYearWithAPriceAndCountsIt(): void
    {
        $this->importRisingYears([2025, 2026]);
        foreach (['2028-12-01', '2035-06-01'] as $switchDate) {
            $c = $this->switchCandidate($switchDate);
            self::assertTrue($c['computable'], $switchDate);
            self::assertEqualsWithDelta(802.05, $c['year1_eur'], 0.005, $switchDate);
            self::assertEqualsWithDelta(802.05, $c['year2_eur'], 0.005, $switchDate);
            self::assertSame(24, $c['dynamic_assumed_months'], $switchDate);
        }
        // das jüngste Jahr, nicht das erste: 2026 kostet überall 5 ct → 2,5 × 12 × (5 × 1,19 + 15) + 120 = 748,50 €
        $this->market()->importCsv(implode("\n", array_map(fn($m) => sprintf('2026-%02d;50', $m), range(1, 12))));
        self::assertEqualsWithDelta(748.50, $this->switchCandidate('2035-06-01')['year2_eur'], 0.005);
    }

    /** Vergangene Monate nehmen einen alten Preis weiter nur aus den drei Vorjahren; ein Monat, den kein Jahr kennt, fehlt. */
    public function testPastMonthsStayWithinThreeYears(): void
    {
        $this->importRisingYears([2020]);
        self::assertNull($this->market()->monthCt('2025-03', '2026-01-15'));
        self::assertSame('2020-03', $this->market()->monthCt('2026-03', '2026-01-15')['from']);
        self::assertSame('2020-03', $this->market()->monthCt('2023-03', '2026-01-15')['from']);
        self::assertNull($this->market()->monthCt('2019-03', '2026-01-15'));
    }

    /** Unteres Ende: Wechseltag weit in der Vergangenheit, vor dem ersten geladenen Monat. Bis v3.14 galt still der erste Preis. */
    public function testASwitchBeforeTheFirstPriceNamesTheMonths(): void
    {
        $this->importRisingYears([2023, 2024, 2025]);
        $c = $this->switchCandidate('2022-01-01');
        self::assertFalse($c['computable']);
        self::assertSame(array_map(fn($m) => sprintf('2022-%02d', $m), range(1, 12)), $c['dynamic_missing_months']);
    }

    /** Mit allen Monaten bleibt das Angebot in Wechsel prüfen rechenbar. */
    public function testSwitchWithAllMonthsStaysComputable(): void
    {
        $this->importMonths(range(1, 12));
        $switch = (new TariffSwitchService(new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n),
            $this->contracts, $this->meters, $this->i18n, $this->market()))->analyze('strom', $this->meterId, ['today' => '2026-01-15']);
        $cand = array_values(array_filter($switch['candidates'], fn($c) => ($c['contract_id'] ?? null) === $this->dynId))[0];
        self::assertTrue($cand['computable']);
        self::assertArrayNotHasKey('dynamic_missing_months', $cand);
    }

    /**
     * v3.15.0 — Die API-Referenz beschreibt den Rückblick so, wie er rechnet (testPastMonthsStayWithinThreeYears): Ein Monat
     * ohne Börsenpreis nimmt denselben Monat eines der drei Vorjahre an (`dynamic_assumed_months`); nur ohne ein solches Jahr
     * steht er in `dynamic_missing_months` und zählt nicht. Bis dahin sagte die Zeile der Tabelle nur das Zweite und widersprach
     * dem Abschnitt „Dynamik-Check“.
     */
    public function testTheApiTableDescribesTheAssumptionFromAPreviousYear(): void
    {
        foreach (['docs/referenz/api.md' => '/Vorjahr/', 'docs/en/referenz/api.md' => '/previous year/'] as $doc => $word) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $doc);
            self::assertSame(1, preg_match('/^\| GET \| `\/api\/utility\/\{u\}\/meters\/\{id\}\/tariff-comparison` \|.*$/m', $md, $m), $doc);
            self::assertStringContainsString('dynamic_assumed_months', $m[0], "$doc: angenommene Monate");
            self::assertMatchesRegularExpression($word, $m[0], "$doc: aus einem Vorjahr");
            self::assertStringContainsString('dynamic_missing_months', $m[0], "$doc: nur ohne ein solches Jahr fehlend");
        }
    }
}
