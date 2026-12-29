<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\Co2CostService;
use Energietracker\Services\Co2SplitService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\DegreeDayTable;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#150) — Heizgas hat je Jahr eine Menge: CO₂-Aufteilung (ganzes Jahr und Teiljahr), CO₂ des Abrechnungsjahrs und
 * Menge der Verträge teilen einen Ableseabstand über den Jahreswechsel nach denselben Gradtagzahlen. Bis v3.15.0 rechnete das
 * ganze Jahr in der CO₂-Aufteilung und das CO₂ des Abrechnungsjahrs nach Tagen.
 *
 * Erfundener Haushalt, 68 m² zur Miete, Gas 10 kWh/m³, Stände am 1. Mai: 2024 4.000 m³, 2025 5.300 m³, 2026 6.100 m³ (zwei
 * ungleiche Jahre: 13.000 und 8.000 kWh), Vertrag ab 01.05.2024. Temperaturen aus Support\DegreeDayTable, Σ Gt,m:
 * Januar bis April 615,1 + 579,7 + 602,2 + 357,1 = 2.154,1, Mai bis Dezember 4.519,8 − 2.154,1 = 2.365,7. Von Hand:
 *   2025 bis 30.04.:  13.000 × 2.154,1 / 4.519,8 = 6.195,7 kWh × 0,18139 = 1.123,8 kg
 *   2025 ab 01.05.:    8.000 × 2.365,7 / 4.519,8 = 4.187,3 kWh × 0,18139 =   759,5 kg
 *   ganzes Jahr:                                  10.383,0 kWh           = 1.883,4 kg ÷ 68 = 27,7 → Stufe 5, 40 %
 *   nach Tagen: 13.000 × 120/365 + 8.000 × 245/365 = 9.643,8 kWh         = 1.749,3 kg ÷ 68 = 25,7 → Stufe 4, 30 %
 */
#[CoversClass(Co2CostService::class)]
#[CoversClass(BillingPeriodService::class)]
final class OneAmountPerYearTest extends ServiceTestCase
{
    private const FIRST = 13000 * 2154.1 / DegreeDayTable::YEAR_GTM;
    private const SECOND = 8000 * 2365.7 / DegreeDayTable::YEAR_GTM;

    private string $meterId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'wohnverhaeltnis' => 'miete', 'country' => 'DE']);
        $this->store->write('temperatures.json', DegreeDayTable::temperatures('2024-05-01', '2026-06-01'));
        $this->meterId = $this->setMeterDevices('gas', [['id' => 'd_g', 'serial' => null, 'installed_on' => '2020-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('gas', $this->meterId, [
            ['date' => '2024-05-01', 'counter' => 4000.0, 'device_id' => 'd_g'],
            ['date' => '2025-05-01', 'counter' => 5300.0, 'device_id' => 'd_g'],
            ['date' => '2026-05-01', 'counter' => 6100.0, 'device_id' => 'd_g'],
        ]);
    }

    /** @param array<string,mixed> $extra */
    private function contract(array $extra = []): void
    {
        $this->contracts->create('gas', ['meter_id' => $this->meterId, 'provider' => 'Gas Musterstadt', 'start' => '2024-05-01',
            'working_prices' => [['from' => '2024-05-01', 'ct_per_kwh' => 11.0]]] + $extra);
    }

    /** @param array<string,mixed> $tenancy @return array<string,mixed> */
    private function split(array $tenancy, int $year = 2025): array
    {
        $this->store->write('tenancies.json', []);
        $ten = new TenancyService($this->store, $this->meters, $this->i18n);
        $ten->create($tenancy + ['wohnflaeche_m2' => 68, 'billing_anchor' => '01-01']);
        $costs = new Co2CostService($this->store, $this->settings, $this->meters, $this->consumption, $this->contracts, $this->i18n, $ten);
        return (new Co2SplitService($costs, $ten, $this->settings, $this->i18n))->forYear($year)
            + ['row' => array_values(array_filter($costs->forYear($year)['rows'], fn($r) => $r['utility'] === 'gas'))[0] ?? null];
    }

    /** @return array<string,array<string,mixed>> Perioden nach Beginn */
    private function periods(string $today = '2026-05-10', bool $months = false, ?array $target = null): array
    {
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $svc = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        return array_column($svc->forTarget('gas', $target ?? $this->meters->get('gas', $this->meterId), $months, $today)['periods'], null, 'from');
    }

    public function testAWholeYearIsTheSumOfItsParts(): void
    {
        $this->contract();
        $whole = $this->split(['start' => '2020-01-01']);
        self::assertSame([27.7, 5, 40, 365], [$whole['kg_per_m2'], $whole['stage'], $whole['landlord_share_pct'], $whole['days']]);
        self::assertEqualsWithDelta((self::FIRST + self::SECOND) * 0.18139, $whole['emissions_kg'], 0.051, 'nach Tagen wären es 1.749,3 kg');
        self::assertEqualsWithDelta(self::FIRST + self::SECOND, $whole['row']['kwh'], 0.051);
        self::assertSame([0.18139, 365], [$whole['row']['factor_kg_per_kwh'], $whole['row']['coverage_days']]);
        $before = $this->split(['start' => '2020-01-01', 'end' => '2025-04-30']);
        $after = $this->split(['start' => '2025-05-01']);
        self::assertEqualsWithDelta(self::FIRST * 0.18139, $before['emissions_kg'], 0.051);
        self::assertEqualsWithDelta(self::SECOND * 0.18139, $after['emissions_kg'], 0.051);
        self::assertEqualsWithDelta($whole['emissions_kg'], $before['emissions_kg'] + $after['emissions_kg'], 0.11, 'beide Mietverhältnisse zusammen = das Jahr');
        // ein Einzug am 2. statt am 1. Januar ändert Ausstoß und Stufe nicht sprunghaft: ein Tag Heizgas im Januar
        $second = $this->split(['start' => '2025-01-02']);
        self::assertEqualsWithDelta($whole['emissions_kg'] - 13000 * (615.1 / 31) / DegreeDayTable::YEAR_GTM * 0.18139, $second['emissions_kg'], 0.06);
        self::assertSame($whole['stage'], $second['stage']);
    }

    /** Kosten und Erstattung folgen derselben Menge (55 €/t, 19 %). */
    public function testTheCostFollowsTheSameAmount(): void
    {
        $this->contract();
        $whole = $this->split(['start' => '2020-01-01']);
        self::assertEqualsWithDelta((self::FIRST + self::SECOND) * 0.18139 / 1000 * 55 * 1.19, $whole['co2_cost_eur'], 0.006);
        self::assertSame(round($whole['co2_cost_eur'] * 0.4, 2), $whole['landlord_amount_eur']);
    }

    public function testTheBillingYearsCarryOneFactor(): void
    {
        $this->contract();
        $factor = $this->settings->co2Factor('co2_gas', 2025) / 1000;
        $p = $this->periods('2026-05-10', true);
        self::assertSame(['2024-05-01', '2025-01-01', '2026-01-01'], array_keys($p));
        self::assertEqualsWithDelta(self::FIRST + self::SECOND, $p['2025-01-01']['kwh'], 0.06);
        foreach ($p as $from => $x) {
            self::assertEqualsWithDelta($x['kwh'] * $factor, $x['co2_kg'], 0.6, "$from: CO₂ = Menge der Periode × Faktor");
            self::assertEqualsWithDelta($x['co2_kg'], array_sum(array_column($x['months'], 'co2_kg')), 0.7, "$from: Monate zusammen = Periode");
            foreach ($x['months'] as $m) self::assertEqualsWithDelta($m['kwh'] * $factor, $m['co2_kg'], 0.12, $m['ym']);
        }
    }

    /** Stichtag mitten im Monat: beide Teile des Monats nach ihrer Menge, zusammen die ganze Zeile. */
    public function testAMonthSplitAtTheAnchorFollowsItsAmounts(): void
    {
        $this->contract();
        $this->settings->set(['billing_cycle_anchor_gas' => '06-08']);
        $factor = $this->settings->co2Factor('co2_gas', 2025) / 1000;
        $p = $this->periods('2026-05-10', true);
        $a = array_column($p['2024-06-08']['months'], null, 'ym')['2025-06'];
        $b = array_column($p['2025-06-08']['months'], null, 'ym')['2025-06'];
        self::assertSame([7, 23], [$a['days'], $b['days']]);
        self::assertEqualsWithDelta($a['kwh'] * $factor, $a['co2_kg'], 0.12);
        self::assertEqualsWithDelta($b['kwh'] * $factor, $b['co2_kg'], 0.12);
        self::assertGreaterThan(0.01, abs($a['kwh'] / 7 - $b['kwh'] / 23), 'die Teile sind ungleich, sonst prüfte der Test die Tage');
    }

    /** Hat ein Subzähler einen eigenen Vertrag, bleibt das CO₂ bei der Messung, nicht beim Rest, den der Vertrag rechnet. */
    public function testASubmeterWithItsOwnContractKeepsTheMeasuredCo2(): void
    {
        $this->contract();
        $plain = $this->periods();
        $sub = (string)$this->meters->create('gas', ['name' => 'Nebenzähler', 'installed_on' => '2024-05-01', 'parent_meter_id' => $this->meterId])['id'];
        $rows = $this->store->read('gas/readings.json', []);
        foreach (['2024-05-01' => 0.0, '2025-05-01' => 200.0, '2026-05-01' => 400.0] as $d => $c) {
            $rows[] = ['id' => "s_$d", 'meter_id' => $sub, 'date' => $d, 'counter' => $c, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write('gas/readings.json', $rows);
        $this->contracts->create('gas', ['meter_id' => $sub, 'provider' => 'Neben Musterstadt', 'start' => '2024-05-01', 'working_prices' => [['from' => '2024-05-01', 'ct_per_kwh' => 9.0]]]);
        $rest = $this->periods();
        self::assertLessThan($plain['2025-01-01']['kwh'] - 1000, $rest['2025-01-01']['kwh'], 'der Vertrag rechnet nur den Rest');
        self::assertEqualsWithDelta($plain['2025-01-01']['co2_kg'], $rest['2025-01-01']['co2_kg'], 0.3);
    }

    /** Ohne Gradtagzahlen (kein Vertrag, Aufteilung „nach Tagen“) bleibt jede Zahl, wie sie war. */
    public function testWithoutDegreeDaysNothingChanges(): void
    {
        $days = 13000 * 120 / 365 + 8000 * 245 / 365;
        $r = $this->split(['start' => '2020-01-01']);
        self::assertEqualsWithDelta($days, $r['row']['kwh'], 0.6, 'ohne Vertrag nach Tagen, Summe der gerundeten Zeilen');
        self::assertSame([25.7, 4], [$r['kg_per_m2'], $r['stage']]);
        $this->contract(['quantity_split' => 'days']);
        $r = $this->split(['start' => '2020-01-01']);
        self::assertEqualsWithDelta($days, $r['row']['kwh'], 0.6);
        self::assertSame([25.7, 4], [$r['kg_per_m2'], $r['stage']]);
    }

    /** Ein Jahr ohne Zeile nach Gradtagzahlen rechnet wie bisher, auch wenn ein anderes Jahr desselben Zählers welche hat. */
    public function testTheRuleIsPerYear(): void
    {
        $this->contract();
        $meter = $this->meters->get('gas', $this->meterId);
        $flag = fn(int $y) => array_filter($this->consumption->forMeter('gas', $meter), fn($r) => $r['year'] === $y && ($r['billed_by'] ?? null) === 'degree_days');
        self::assertNotSame([], $flag(2025));
        $this->setReadings('gas', $this->meterId, [
            ['date' => '2024-05-01', 'counter' => 4000.0, 'device_id' => 'd_g'], ['date' => '2025-05-01', 'counter' => 5300.0, 'device_id' => 'd_g'],
            ...array_map(fn($m) => ['date' => sprintf('2026-%02d-01', $m), 'counter' => 6000.0 + 40 * $m, 'device_id' => 'd_g'], range(1, 5)),
        ]);
        self::assertSame([], $flag(2026), 'Stände am Monatsersten: nichts aufzuteilen');
        $sum = array_sum(array_map(fn($r) => $r['year'] === 2026 ? (float)$r['kwh'] : 0.0, $this->consumption->forMeter('gas', $meter)));
        self::assertSame(round($sum, 1), $this->split(['start' => '2020-01-01'], 2026)['row']['kwh']);
    }

    /**
     * Die Regel gilt nur, wo der Vertrag nach Gradtagzahlen teilt. Ohne Vertrag zählt das ganze Jahr weiter die Monatswerte der App,
     * auch wenn sie nach dem Wetter verteilt sind (Stände am 15., Verbrauch je Tag 0,4 m³ und 0,3 m³ je Gradtag, ab Juli 2025 die
     * Hälfte: Gleiche Winter gäben auf beiden Wegen dieselbe Jahressumme).
     */
    public function testMonthlyValuesByTheWeatherStayWithoutAContract(): void
    {
        $temps = DegreeDayTable::means('2024-05-01', '2026-06-01');
        $rows = [];
        $counter = 4000.0;
        foreach ($temps as $day => $t) {
            if (substr($day, 8) === '15') $rows[] = ['date' => $day, 'counter' => round($counter, 2), 'device_id' => 'd_g'];
            $counter += (0.4 + 0.3 * ($t < 15 ? 20 - $t : 0.0)) * ($day < '2025-07-01' ? 1.0 : 0.5);
        }
        $this->setReadings('gas', $this->meterId, $rows);
        $meter = $this->meters->get('gas', $this->meterId);
        $in2025 = array_filter($this->consumption->forMeter('gas', $meter), fn($r) => $r['year'] === 2025);
        self::assertNotSame([], array_filter($in2025, fn($r) => ($r['distributed_by'] ?? null) !== null), 'Vorbedingung: nach dem Wetter verteilt');
        $sum = array_sum(array_column($in2025, 'kwh'));
        self::assertGreaterThan(1.0, abs($sum - $this->consumption->amountBetween('gas', $meter, '2025-01-01', '2026-01-01')['kwh']), 'Vorbedingung: die Wege unterscheiden sich');
        self::assertEqualsWithDelta($sum, $this->split(['start' => '2020-01-01'])['row']['kwh'], 0.06);
    }

    /** Doku: Jahr und Teiljahr nach derselben Menge (DE und EN). */
    public function testTheGuideSaysSo(): void
    {
        $this->contract();
        $r = $this->split(['start' => '2020-01-01']);
        $root = dirname(__DIR__, 3);
        foreach (['docs/anleitungen/co2-aufteilung.md' => [',', 'Stufe 5, 40 %', 'Stufe 4, 30 %'], 'docs/en/anleitungen/co2-aufteilung.md' => ['.', 'stage 5, 40 %', 'stage 4, 30 %']] as $file => [$dec, $now, $then]) {
            $text = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$file"));
            $pos = strpos($text, '<!-- doc-claim: co2-one-amount');
            self::assertNotFalse($pos, "$file: Beispiel fehlt");
            $part = substr($text, $pos, 1100);
            self::assertMatchesRegularExpression('/(?<![\d.,])' . preg_quote(number_format($r['kg_per_m2'], 1, $dec, ''), '/') . '(?![\d])/', $part, $file);
            self::assertStringContainsString($now, $part, $file);
            self::assertStringContainsString($then, $part, $file);
        }
    }
}
