<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#136) — Wasser ohne Abschlag: Ist im Abrechnungsjahr noch kein Tag gemessen, war die Erwartung das Mittel aus null
 * Monaten, 0,00 € und „ausgeglichen“, vom 01.01. bis zur ersten Ablesung. Jetzt sagt die App „Noch zu wenig Ablesungen“
 * (`projection_missing`), wie bei einem neuen Vertrag ohne gemessenen Verbrauch. Ab dem ersten gemessenen Tag rechnet sie wie bisher.
 *
 * Erfunden: 0,3 m³ am Tag, Trinkwasser 2 € und Schmutzwasser 3 € je m³ (1,50 € am Tag), kein Grundpreis, Ablesung am Monatsersten.
 */
#[CoversClass(ConsumptionService::class)]
final class WaterWithoutAdvanceTest extends McpHouseholdTestCase
{
    /** @param list<string> $skip Ablesungen, die fehlen */
    private function home(array $skip = []): void
    {
        $rows = [];
        for ($d = '2025-01-01'; $d <= '2027-02-01'; $d = date('Y-m-d', (int)strtotime("$d +1 month"))) {
            if (!in_array($d, $skip, true)) $rows[] = [$d, 0.3 * (new \DateTimeImmutable('2025-01-01'))->diff(new \DateTimeImmutable($d))->days];
        }
        $this->meters('wasser', ['m_haus' => 'Hauptzähler']);
        $this->counters('wasser', ['m_haus' => $rows]);
        $this->store->write('wasser/contracts.json', []);
        $this->contracts->create('wasser', ['meter_id' => 'm_haus', 'provider' => 'Wasserwerk Musterstadt', 'start' => '2025-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 200]]],
            'schmutzwasser' => ['basis' => 'trinkwasser', 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 300]]]]);
    }

    /** @return array<string,mixed> laufender Vertrag am Tag */
    private function on(string $utility, string $meter, string $day): array
    {
        $rows = $this->consumption->contractStatus($utility, $this->meters->get($utility, $meter), $day)['contracts'];
        return array_values(array_filter($rows, fn($r) => !empty($r['is_current'])))[0];
    }

    /**
     * 31.12.2026, Ablesung 01.12.: 334 Tage × 1,50 € = 501,00 € in elf Monaten, × 12 ÷ 11 = 546,55 €.
     * 02.02.2027, der Tag nach der ersten Ablesung im neuen Jahr (01.02.): 31 × 1,50 € = 46,50 € im Monat, × 12 = 558,00 €.
     */
    public function testFromTheFirstMeasuredDayTheAmountStaysAsItWas(): void
    {
        $this->home();
        foreach ([['2026-12-31', 501.0, 546.55], ['2027-02-02', 46.5, 558.0]] as [$day, $now, $expected]) {
            $r = $this->on('wasser', 'm_haus', $day);
            self::assertSame('flat_average', $r['projection_method'], $day);
            self::assertEqualsWithDelta($now, (float)$r['current_balance'], 0.01, $day);
            self::assertEqualsWithDelta($expected, (float)$r['projected_end_balance'], 0.01, $day);
            self::assertSame('surcharge', $r['verdict'], $day);
            self::assertArrayNotHasKey('projection_missing', $r, $day);
        }
    }

    /** @return array<string, array{string, list<string>}> Tag, fehlende Ablesungen */
    public static function nothingMeasured(): array
    {
        return [
            '01.01., an dem Tag abgelesen' => ['2027-01-01', []],
            '02.01.'                       => ['2027-01-02', []],
            '10.01., letzte Ablesung 01.12.' => ['2027-01-10', ['2027-01-01']],
            '31.01.'                       => ['2027-01-31', []],
        ];
    }

    #[DataProvider('nothingMeasured')]
    public function testWithoutAMeasuredDayInTheBillingYearThereIsNoAmount(string $day, array $skip): void
    {
        $this->home($skip);
        $r = $this->on('wasser', 'm_haus', $day);
        self::assertSame('2027-01-01', $r['balance_from']);
        self::assertNull($r['projected_end_balance'], "$day: nicht 0,00 €");
        self::assertNull($r['verdict'], "$day: nicht „ausgeglichen“");
        self::assertSame('too_few_readings', $r['projection_missing'] ?? null, $day);
    }

    /** `/api/summary`, KI und Jahresbericht: kein Saldo, kein „ausgeglichen“. Der Bericht nennt Wasser ohne Abschlag ohnehin nicht. */
    public function testSummaryAiAndReportFollow(): void
    {
        $this->home();
        $day = '2027-01-10';
        $s = $this->svc(SummaryService::class)->build('wasser', null, $day)['meters'][0]['contract'];
        self::assertSame([null, null, null, null, 'too_few_readings'],
            [$s['balance'], $s['projected_end_balance'], $s['projected_end_balance_total'], $s['verdict'], $s['projection_missing'] ?? null]);
        $ki = $this->tool('get_contracts', ['utility' => 'wasser'], $day)['targets'][0]['contracts'][0]['status'];
        self::assertArrayNotHasKey('expected_balance', $ki);
        self::assertArrayNotHasKey('verdict', $ki);
        self::assertSame('too_few_readings', $ki['balance_today']['meaning'] ?? null);
        foreach ([$day, '2027-02-02'] as $d) {
            $m = $this->svc(ReportModelService::class)->build(2026, ['today' => $d]);
            self::assertSame([], array_values(array_filter($m['money']['balances'] ?? [], fn($b) => $b['utility'] === 'wasser')), $d);
        }
    }

    /** Doku (03-wasser.md, DE und EN): der Name wie im Katalog. */
    public function testTheDocsNameWhatTheCardSays(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['de' => ['docs', '„', '“'], 'en' => ['docs/en', '“', '”']] as $lang => [$dir, $q0, $q1]) {
            $text = (string)preg_replace('/\s+/', ' ', (string)file_get_contents("$root/$dir/verstehen/03-wasser.md"));
            self::assertStringContainsString($q0 . $this->i18n->t('utility.balance.tooFewReadings', [], $lang) . $q1, $text, $lang);
        }
    }

    /**
     * Strom, Gas und Fernwärme ohne Abschlag sind nicht betroffen: Sie rechnen mit dem Verbrauch des Vorjahrs, auch wenn im neuen Jahr
     * noch nichts gemessen ist. Die Zahlen sind die ganzen Kosten (`advance_missing`), nie 0,00 €: 10 kWh am Tag zu 30 ct, 1.095,00 €.
     */
    public function testElectricityGasAndDistrictHeatingNameTheirCosts(): void
    {
        foreach (['strom', 'gas', 'fernwaerme'] as $u) {
            $factor = $u === 'gas' ? 10.0 : 1.0;
            if ($u === 'gas') $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
            $rows = [];
            for ($d = '2025-01-01'; $d <= '2027-01-01'; $d = date('Y-m-d', (int)strtotime("$d +1 month"))) {
                $rows[] = [$d, 10.0 / $factor * (new \DateTimeImmutable('2025-01-01'))->diff(new \DateTimeImmutable($d))->days];
            }
            $this->meters($u, ["m_$u" => 'Wohnung']);
            $this->counters($u, ["m_$u" => $rows]);
            $this->store->write("$u/contracts.json", []);
            $this->contracts->create($u, ['meter_id' => "m_$u", 'provider' => 'Werk Musterstadt', 'start' => '2025-01-01', 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]]]);
            foreach (['2027-01-01', '2027-01-10'] as $day) {
                $r = $this->on($u, "m_$u", $day);
                self::assertTrue($r['advance_missing'] ?? false, "$u $day");
                self::assertEqualsWithDelta(1095.0, (float)$r['projected_end_balance'], 0.5, "$u $day: die Kosten des Jahres");
                self::assertNotSame('balanced', $r['verdict'], "$u $day");
            }
        }
    }
}
