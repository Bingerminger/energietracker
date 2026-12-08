<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\CsvExportService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\TemperatureService;
use Energietracker\Services\WeatherService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Korrektur vor dem Release) — Eine Analyse-Zäsur trennt Auswertung und Heizmodell, nicht das Geld: Auch die
 * Abrechnungsjahre (Ansicht der Verbrauchsart, Anhang des Jahresberichts, CSV, KI) beginnen am Stichtag bzw. an der ersten
 * Ablesung und rechnen Kosten, Abschläge und Saldo wie die Saldo-Karte. Frühere Abrechnungsjahre bleiben. Bis dahin begann
 * das Abrechnungsjahr an der Zäsur, die Karte am Stichtag, und die Jahre davor fehlten.
 *
 * Fall, von Hand (erfunden): Gas, 10 kWh je m³, Stichtag 01.07., Stände am Monatsersten 01.07.2025 bis 01.11.2026, je Monat
 * 18 m³ = 180 kWh; Vertrag ab 01.07.2025: 24 ct/kWh, 10 €/Monat, Abschlag 55 €/Monat; Zäsur „Dämmung“ am 01.09.2026.
 * Tageskonvention: Eine Ablesung am Tag D zählt bis D − 1.
 *   2025/26 (01.07.2025–30.06.2026): 12 × 180 = 2.160 kWh × 0,24 € = 518,40 € + 12 × 10 € = 638,40 €; Abschläge 660,00 €;
 *     Saldo −21,60 € (Guthaben)
 *   2026/27 bis 31.10.2026: 4 × 180 = 720 kWh × 0,24 € = 172,80 € + 40,00 € = 212,80 €; Abschläge 220,00 €; Saldo −7,20 €
 *   bisher ab der Zäsur 01.09.2026: 360 kWh, 86,40 € + 20,00 € = 106,40 €; Abschläge 110,00 €; Saldo −3,60 €, 2025/26 fehlte
 */
#[CoversClass(BillingPeriodService::class)]
final class CutInRunningYearMoneyTest extends McpHouseholdTestCase
{
    private function house(): array
    {
        $this->settings->set(['billing_cycle_anchor_gas' => '07-01', 'gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $this->meters('gas', ['m_gas' => 'Heizraum'], ['m_gas' => ['baseline_events' => [['date' => '2026-09-01', 'label' => 'Dämmung']]]]);
        $this->counters('gas', ['m_gas' => self::monthly('2025-07', '2026-11', 18.0)]);
        $this->contracts->create('gas', ['meter_id' => 'm_gas', 'provider' => 'Gaswerk Musterstadt', 'start' => '2025-07-01',
            'working_prices' => [['from' => '2025-07-01', 'ct_per_kwh' => 24.0]], 'base_prices' => [['from' => '2025-07-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2025-07-01', 'amount_eur' => 55.0]]]);
        return $this->meters->get('gas', 'm_gas');
    }

    /** @return array{0:string,1:float,2:float,3:float} Zeitraum, Kosten, Abschläge, Saldo */
    private static function money(array $p): array
    {
        return [$p['from'] . '..' . $p['until'], (float)$p['cost'], (float)$p['advances'], (float)$p['balance']];
    }

    public function testTheBillingYearsStartAtTheAnchorAndEqualTheCard(): void
    {
        $m = $this->house();
        $bp = $this->svc(BillingPeriodService::class);
        foreach (['Zähler' => $bp->forTarget('gas', $m, true, self::DAY), 'Art' => $bp->forUtility('gas', true, self::DAY)] as $what => $r) {
            self::assertSame('2025-07-01', $r['data_from'], "$what: Daten ab der ersten Ablesung, nicht ab der Zäsur");
            self::assertSame([['2025-07-01..2026-06-30', 638.40, 660.00, -21.60], ['2026-07-01..2027-06-30', 212.80, 220.00, -7.20]],
                array_map(self::money(...), $r['periods']), "$what: das frühere Jahr bleibt, das laufende beginnt am Stichtag");
            self::assertSame('2026-10-31', $r['periods'][1]['as_of'], $what);
        }
        // dieselben Zahlen wie die Saldo-Karte
        $card = array_values(array_filter($this->consumption->contractStatus('gas', $m, self::DAY)['contracts'], fn($c) => !empty($c['is_current'])))[0];
        self::assertSame(['2026-07-01', 212.80, 220.00, -7.20], [$card['balance_measured']['from'], (float)$card['balance_measured']['cost'],
            (float)$card['balance_measured']['advance'], (float)$card['balance_measured']['balance']], 'Karte');
        // die Auswertung bleibt an der Zäsur getrennt: Monate davor tragen `pre_baseline`
        $rows = array_column($this->consumption->forMeter('gas', $m, null, self::DAY), 'pre_baseline', 'ym');
        self::assertSame([true, false], [$rows['2026-08'] ?? null, $rows['2026-09'] ?? null], 'Monate vor und nach der Zäsur');
    }

    public function testTheAiTheCsvAndTheReportListTheEarlierYear(): void
    {
        $this->house();
        $ki = $this->tool('get_consumption', ['utility' => 'gas', 'granularity' => 'billing_period'])['rows'];
        self::assertSame(['2025-07-01/2026-06-30', '2026-07-01/2027-06-30'], array_column($ki, 'period'), 'KI');
        // CSV „Abrechnungsjahr“: das abgeschlossene Jahr 2025/26 mit seinen Tagen und seiner Menge (unabhängig vom heutigen Tag)
        $csv = new CsvExportService($this->consumption, $this->readings, $this->meters,
            new TemperatureService($this->store, $this->settings, new WeatherService()), new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        $csv->attachBillingPeriods($this->svc(BillingPeriodService::class));
        $lines = array_values(array_filter(explode("\n", str_replace("\r", '', ltrim($csv->billingPeriods('gas'), "\u{FEFF}")))));
        self::assertStringStartsWith('2025-07-01;2026-06-30;Stichtag;365;2160;', $lines[1] ?? '', 'CSV');
        // Anhang „Abrechnungsjahre“ des Jahresberichts 2026: das Jahr, das 2026 endet
        $model = $this->svc(ReportModelService::class)->build(2026, ['billing' => true, 'today' => self::DAY]);
        $gas = array_values(array_filter($model['billing'] ?? [], fn($t) => $t['utility'] === 'gas'));
        self::assertSame(['2025/26'], array_column($gas[0]['rows'] ?? [], 0), 'Jahresbericht');
    }
}
