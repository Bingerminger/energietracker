<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ReportModelService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#155) — Ersparnis und Amortisation der PV nennen, worauf sie rechnen: Ein Monat ohne Strompreis ist unbekannt,
 * nicht 0 €. Er fehlt im Nutzen je Jahr (`months` = Zahl der Monate dahinter) und wird gezählt (`months_without_price`);
 * ebenso die Monate, bevor der Stromzähler abgelesen wurde (`months_without_readings`).
 *
 * Zahlen von Hand: Balkonkraftwerk 700 €, seit 01.03.2025, 60 % selbst genutzt, 35 ct/kWh → 0,21 € je erzeugte kWh.
 */
#[CoversClass(PvSummaryService::class)]
#[CoversClass(ReportModelService::class)]
final class PaybackMonthsTest extends ServiceTestCase
{
    use ReportFixture;

    /** Erzeugung je Kalendermonat (kWh), im Jahr 530 kWh → 111,30 € */
    private const GEN = [1 => 10, 20, 40, 60, 70, 80, 80, 70, 50, 30, 15, 5];
    private const EUR_PER_KWH = 0.6 * 0.35;

    private string $strom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store->write('pv_einspeisung/meters.json', []);
        $this->settings->set(['pv_assumed_self_consumption_pct' => 60, 'active_utilities' => ['strom', 'pv_erzeugung', 'pv_einspeisung']]);
        $this->strom = (string)$this->meters->defaultId('strom');
    }

    /** @param callable(int):float $perMonth Kalendermonat → Menge */
    private function read(string $u, string $meterId, string $from, int $months, callable $perMonth): void
    {
        $dev = $this->meters->get($u, $meterId)['devices'][0]['id'];
        $all = array_values(array_filter((array)$this->store->read("$u/readings.json", []), fn($r) => ($r['meter_id'] ?? null) !== $meterId));
        $c = 0.0;
        for ($i = 0; $i <= $months; $i++) {
            $d = date('Y-m-d', (int)strtotime("$from +$i months"));
            $all[] = ['id' => "r_{$meterId}_$i", 'meter_id' => $meterId, 'device_id' => $dev, 'date' => $d, 'counter' => $c,
                      'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            $c += $perMonth((int)substr($d, 5, 2));
        }
        $this->store->write("$u/readings.json", $all);
    }

    /** Balkonkraftwerk seit 01.03.2025, monatlich abgelesen; der Stromzähler ab $stromFrom bis zum selben Tag. */
    private function balcony(int $months, string $stromFrom = '2025-03-01'): string
    {
        $gen = (string)$this->meters->create('pv_erzeugung', ['name' => 'Balkon', 'installed_on' => '2025-01-01', 'plug_in' => true,
            'investment_eur' => '700', 'commissioned_on' => '2025-03-01'])['id'];
        $this->read('pv_erzeugung', $gen, '2025-03-01', $months, fn(int $m) => (float)self::GEN[$m]);
        $skip = ((int)substr($stromFrom, 0, 4) - 2025) * 12 + (int)substr($stromFrom, 5, 2) - 3;
        $this->read('strom', $this->strom, $stromFrom, $months - $skip, fn(int $m) => 150.0);
        return $gen;
    }

    /** @param list<array{from:string,ct_per_kwh:float}> $prices */
    private function contract(string $start, array $prices, ?string $end = null): void
    {
        $this->contracts->create('strom', ['meter_id' => $this->strom, 'provider' => 'Musterwerk', 'start' => $start, 'working_prices' => $prices]
            + ($end !== null ? ['end' => $end, 'auto_renews' => false] : []));
    }

    private function pv(): array
    {
        return (new PvSummaryService($this->consumption, $this->settings))->compute();
    }

    /** Euro der Kalendermonate, von Hand: Menge × 60 % × 35 ct */
    private static function eur(int ...$calendarMonths): float
    {
        return array_sum(array_map(fn(int $m) => self::GEN[$m] * self::EUR_PER_KWH, $calendarMonths));
    }

    public function testWithoutGapsTheYearIsTheLastTwelveMonths(): void
    {
        $this->balcony(18);
        $this->contract('2025-01-01', [['from' => '2025-01-01', 'ct_per_kwh' => 35.0]]);
        $p = $this->pv()['payback'];
        self::assertSame(12, $p['months']);
        self::assertSame([0, 0], [$p['months_without_price'], $p['months_without_readings']]);
        self::assertEqualsWithDelta(111.30, $p['avg_benefit_12m_eur'], 0.02);
        // März 2025 bis August 2026: ein Jahr und noch einmal März bis August (400 kWh)
        self::assertEqualsWithDelta(111.30 + 84.00, $p['benefit_to_date_eur'], 0.03);
    }

    /** Mit einer Preiserhöhung am 01.03.2026: Je Kalendermonat gilt der jüngste, nicht der erste. */
    public function testTheLatestMonthOfEachKindCounts(): void
    {
        $this->balcony(18);
        $this->contract('2025-01-01', [['from' => '2025-01-01', 'ct_per_kwh' => 35.0], ['from' => '2026-03-01', 'ct_per_kwh' => 40.0]]);
        // September bis Februar 130 kWh × 60 % × 35 ct = 27,30 €, März bis August 2026 400 kWh × 60 % × 40 ct = 96,00 €
        self::assertEqualsWithDelta(27.30 + 96.00, $this->pv()['payback']['avg_benefit_12m_eur'], 0.03);
    }

    /** Fünf Monate ab März: aufs Jahr hochgerechnet wie bisher, jetzt mit der Zahl der Monate. */
    public function testFewMonthsAreProjectedAndTheirNumberIsNamed(): void
    {
        $this->balcony(5);
        $this->contract('2025-01-01', [['from' => '2025-01-01', 'ct_per_kwh' => 35.0]]);
        $p = $this->pv()['payback'];
        self::assertSame(5, $p['months']);
        self::assertEqualsWithDelta(self::eur(3, 4, 5, 6, 7) * 12 / 5, $p['avg_benefit_12m_eur'], 0.03);   // 330 kWh → 69,30 € → 166,32 €
        self::assertSame(0, $p['months_without_price']);
    }

    /** Nur der laufende Vertrag ist eingetragen (ab 01.11.2025): acht Monate davor ohne Preis. */
    public function testMonthsBeforeTheContractDoNotLowerTheAverage(): void
    {
        $this->balcony(18);
        $this->contract('2025-11-01', [['from' => '2025-11-01', 'ct_per_kwh' => 35.0]]);
        $this->assertEightMonthsWithoutPrice($this->pv());
    }

    /** Der Vertrag läuft seit 2025, sein Arbeitspreis steht erst ab 01.11.2025: dasselbe, und das Jahr 2025 kennt die Lücke. */
    public function testMonthsBeforeThePriceDoNotLowerTheAverage(): void
    {
        $this->balcony(18);
        $this->contract('2025-01-01', [['from' => '2025-11-01', 'ct_per_kwh' => 35.0]]);
        $out = $this->pv();
        $this->assertEightMonthsWithoutPrice($out);
        $june = array_column($out['monthly'], null, 'ym')['2025-06'];
        self::assertNull($june['bezug_price_ct'], 'ohne Arbeitspreis kein Preis, nicht 0 ct');
        self::assertNull($june['savings_eur'], 'unbekannt, nicht 0 €');
    }

    private function assertEightMonthsWithoutPrice(array $out): void
    {
        $p = $out['payback'];
        self::assertSame(8, $p['months_without_price'], 'März bis Oktober 2025');
        self::assertSame(0, $p['months_without_readings']);
        // mit Preis: November 2025 bis August 2026, zehn Monate: 450 kWh → 94,50 €, aufs Jahr 113,40 €
        self::assertSame(10, $p['months']);
        self::assertEqualsWithDelta(94.50, $p['benefit_to_date_eur'], 0.03);
        self::assertEqualsWithDelta(113.40, $p['avg_benefit_12m_eur'], 0.04);
        self::assertSame(6.2, $p['years_to_break_even'], '700 € / 113,40 €');
        // 605,50 € / 9,45 € im Monat = 64,1 → 65 Monate nach August 2026
        self::assertSame('2032-01', $p['break_even_ym']);
        $years = array_column($out['yearly'], null, 'year');
        self::assertSame([8, 0], [$years[2025]['months_without_price'], $years[2026]['months_without_price']]);
        self::assertEqualsWithDelta(self::eur(11, 12), $years[2025]['savings_eur'], 0.02);
    }

    /** Vertrag und Preis lückenlos, der Stromzähler erst ab 01.11.2025 abgelesen: Es fehlt die Ablesung, nicht der Preis. */
    public function testMonthsBeforeTheFirstReadingAreNamedAsSuch(): void
    {
        $this->balcony(18, '2025-11-01');
        $this->contract('2025-01-01', [['from' => '2025-01-01', 'ct_per_kwh' => 35.0]]);
        $p = $this->pv()['payback'];
        self::assertSame([10, 0, 8], [$p['months'], $p['months_without_price'], $p['months_without_readings']]);
        self::assertEqualsWithDelta(113.40, $p['avg_benefit_12m_eur'], 0.04);
    }

    /** Der Strom ist noch nicht abgelesen, die Erzeugung schon (Messsteckdose): kein Hinweis, der Durchschnitt sinkt nicht. */
    public function testTheMonthsAfterTheLastReadingAreNotAGap(): void
    {
        $gen = $this->balcony(18);
        $this->contract('2025-01-01', [['from' => '2025-01-01', 'ct_per_kwh' => 35.0]]);
        $before = $this->pv()['payback'];
        $this->read('pv_erzeugung', $gen, '2025-03-01', 20, fn(int $m) => (float)self::GEN[$m]);
        $p = $this->pv()['payback'];
        self::assertSame($before['avg_benefit_12m_eur'], $p['avg_benefit_12m_eur']);
        self::assertSame($before['benefit_to_date_eur'], $p['benefit_to_date_eur']);
        self::assertSame([12, 0, 0], [$p['months'], $p['months_without_price'], $p['months_without_readings']]);
    }

    /** Ohne Stromvertrag ist nichts bekannt: kein Nutzen je Jahr, kein Datum, alle Monate genannt. */
    public function testWithoutAContractNothingIsProjected(): void
    {
        $this->balcony(14);
        $p = $this->pv()['payback'];
        self::assertSame([0, 14, 0], [$p['months'], $p['months_without_price'], $p['months_without_readings']]);
        self::assertNull($p['avg_benefit_12m_eur']);
        self::assertNull($p['years_to_break_even']);
        self::assertNull($p['break_even_ym']);
        self::assertFalse($p['break_even_projected']);
        self::assertSame(0.0, $p['benefit_to_date_eur'], 'bleibt eine Zahl (Schnittstelle)');
    }

    /**
     * Lücke in der Mitte (Vertrag bis 31.12.2025, der nächste ab 01.06.2026): Für Januar bis Mai 2026 fehlt der Preis und
     * es gibt keinen älteren Wert, für die übrigen Kalendermonate gilt der jüngste bekannte.
     */
    public function testAGapInTheMiddleTakesTheLatestKnownMonthOfEachKind(): void
    {
        $this->balcony(18);
        $this->contract('2025-01-01', [['from' => '2025-01-01', 'ct_per_kwh' => 35.0]], '2025-12-31');
        $this->contract('2026-06-01', [['from' => '2026-06-01', 'ct_per_kwh' => 35.0]]);
        $p = $this->pv()['payback'];
        self::assertSame(5, $p['months_without_price']);
        // bekannt: März bis Dezember (März bis Mai und September bis Dezember aus 2025, Juni bis August aus 2026), 500 kWh
        self::assertSame(10, $p['months']);
        self::assertEqualsWithDelta(500 * self::EUR_PER_KWH * 12 / 10, $p['avg_benefit_12m_eur'], 0.04);
    }

    /** Beginnt der Preis mitten im Monat, zählen dessen Tage mit Preis in der Summe, der halbe Monat aber nicht als Monat. */
    public function testAMonthWithAPriceForSomeDaysIsNotAWholeMonth(): void
    {
        $this->balcony(6);
        $this->contract('2025-01-01', [['from' => '2025-04-16', 'ct_per_kwh' => 35.0]]);
        $p = $this->pv()['payback'];
        self::assertSame(1, $p['months_without_price'], 'nur der März fehlt ganz');
        self::assertSame(4, $p['months'], 'Mai bis August');
        self::assertEqualsWithDelta(self::eur(5, 6, 7, 8) * 12 / 4, $p['avg_benefit_12m_eur'], 0.03);
        self::assertEqualsWithDelta(self::eur(5, 6, 7, 8) + self::eur(4) / 2, $p['benefit_to_date_eur'], 0.03);
    }

    /** Das Beispiel in der Doku (12-pv.md, §9, DE und EN) ist die Rechnung der App. */
    public function testTheExampleInTheDocsIsTheCalculationOfTheApp(): void
    {
        $this->balcony(18);
        $this->contract('2025-11-01', [['from' => '2025-11-01', 'ct_per_kwh' => 35.0]]);
        $p = $this->pv()['payback'];
        $docs = dirname(__DIR__, 3) . '/docs';
        foreach (['verstehen/12-pv.md' => ['de', fn(float $v) => number_format($v, 2, ',', '.') . ' €'],
                  'en/verstehen/12-pv.md' => ['en', fn(float $v) => '€' . number_format($v, 2, '.', ',')]] as $file => [$locale, $money]) {
            self::assertSame(1, preg_match('/<!-- doc-claim: payback-gaps .*?-->(.*?)<!-- \/doc-claim -->/s', (string)file_get_contents("$docs/$file"), $m), $file);
            $text = (string)preg_replace('/\s*\n>\s*/', ' ', $m[1]);
            foreach ([$money((float)$p['benefit_to_date_eur']), '**' . $money((float)$p['avg_benefit_12m_eur']) . '**'] as $s) {
                self::assertStringContainsString($s, $text, $file);
            }
            $note = $this->i18n->tp('pv.payback.withoutPrice', $p['months_without_price'], ['count' => $p['months_without_price']], $locale);
            self::assertStringContainsString($note, $text, $file);
        }
    }

    /** Jahresbericht (Ansicht, Druck, PDF): der Text zur Amortisation nennt beides, das Jahr 2025 seine Lücke. */
    public function testTheReportNamesTheMonthsBehindThePayback(): void
    {
        $this->balcony(18);
        $this->contract('2025-11-01', [['from' => '2025-11-01', 'ct_per_kwh' => 35.0]]);
        $services = $this->reportServices();
        $pv = $services['model']->build(2025, ['today' => '2026-09-05'])['topics']['pv'];
        self::assertStringEndsWith('Aus 10 Monaten hochgerechnet. Ohne 8 Monate: Strompreis fehlt.', $pv['payback']['text']);
        self::assertContains('Nutzen ohne 8 Monate: Strompreis fehlt.', $pv['notes']);
        $pv = $services['model']->build(2026, ['today' => '2026-09-05'])['topics']['pv'];
        self::assertSame([], array_values(array_filter($pv['notes'], fn($n) => str_contains($n, 'Strompreis'))), '2026 ist vollständig');
    }

    public function testTheReportStaysAsItWasWithoutAGap(): void
    {
        $this->balcony(18);
        $this->contract('2025-01-01', [['from' => '2025-01-01', 'ct_per_kwh' => 35.0]]);
        $pv = $this->reportServices()['model']->build(2026, ['today' => '2026-09-05'])['topics']['pv'];
        self::assertStringEndsWith('(Stand heute).', $pv['payback']['text']);
    }

    /** Dachanlage mit Einspeisung: Ohne Strompreis fehlt nur der vermiedene Bezug, der Erlös zählt weiter. */
    public function testTheFeedInRevenueKeepsCountingWithoutAPrice(): void
    {
        $gen = (string)$this->meters->create('pv_erzeugung', ['name' => 'Dach', 'installed_on' => '2025-01-01',
            'investment_eur' => '9000', 'commissioned_on' => '2025-03-01'])['id'];
        $feed = (string)$this->meters->create('pv_einspeisung', ['name' => 'Einspeisung', 'installed_on' => '2025-01-01'])['id'];
        $this->read('pv_erzeugung', $gen, '2025-03-01', 12, fn(int $m) => 500.0);
        $this->read('pv_einspeisung', $feed, '2025-03-01', 12, fn(int $m) => 300.0);
        $this->read('strom', $this->strom, '2025-03-01', 12, fn(int $m) => 150.0);
        $this->contracts->create('pv_einspeisung', ['meter_id' => $feed, 'provider' => 'Netz', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 8.0]]]);
        // Strompreis erst ab 01.09.2025: sechs Monate mit, sechs ohne
        $this->contract('2025-09-01', [['from' => '2025-09-01', 'ct_per_kwh' => 35.0]]);
        $p = $this->pv()['payback'];
        self::assertSame([6, 6], [$p['months'], $p['months_without_price']]);
        // Erlös 12 × 24 € = 288 €; Ersparnis 200 kWh × 35 ct = 70 € im Monat, sechs Monate bekannt
        self::assertEqualsWithDelta(288 + 6 * 70, $p['benefit_to_date_eur'], 0.05);
        self::assertEqualsWithDelta(288 + 12 * 70, $p['avg_benefit_12m_eur'], 0.05);
    }
}
