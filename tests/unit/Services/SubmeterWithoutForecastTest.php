<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ForecastService;
use Energietracker\Services\ReportModelService;
use Energietracker\Services\SubmeterRest;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpReadTestCase;

/**
 * v3.14.0 (Paket D3, E21, W2-28) — Subzähler mit eigenem Vertrag und zu wenig Monaten für eine eigene Prognose. Der Zähler
 * davor zieht ihn zu seiner mittleren Tagesrate ab (ForecastService::deductionForecast); bis v3.13 fehlte sein Geld in den
 * erwarteten Kosten des Jahresberichts, die Summe war kleiner als ihre Teile. Jetzt zählt es zur selben Tagesrate,
 * gekennzeichnet als geschätzt (`estimated_cost`, `estimated_meters`, ein Satz). Die Prognose des Subzählers selbst bleibt
 * leer: `valid: false`, kein `forecast_12m` in `/api/summary` (W2-28).
 *
 * Erfundener Haushalt (eigene Physik, kein Modell der App), Stichtag 15.01.2026, Prognose 2026 mit 365 Tagen:
 * Hauptzähler „Haus“ 10 kWh am Tag (mit dem Subzähler), Ablesung am Monatsersten seit 2023; Subzähler „Werkstatt“ 3 kWh
 * am Tag, erst seit September 2025 abgelesen (vier Monate). Hauptvertrag 30 ct und 10 € im Monat.
 */
final class SubmeterWithoutForecastTest extends McpReadTestCase
{
    private const DAY = '2026-01-15';

    /**
     * @param list<string>              $subDates Ablesetage der Werkstatt (3 kWh am Tag)
     * @param array<string,mixed>|null  $sub      Vertrag der Werkstatt oder null
     * @param list<array<string,mixed>> $houseWp  Arbeitspreise des Hauses
     */
    private function workshop(array $subDates, ?array $sub, array $houseWp = [['from' => '2023-01-01', 'ct_per_kwh' => 30.0]]): void
    {
        $dev = fn(string $id) => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2023-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $meter = fn(string $id, string $name, array $extra = []) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2023-01-01',
            'active' => true, 'notes' => '', 'devices' => $dev($id)] + $extra;
        $this->store->write('strom/meters.json', [$meter('m_strom_haus', 'Haus'), $meter('m_strom_werkstatt', 'Werkstatt', ['parent_meter_id' => 'm_strom_haus'])]);
        $this->store->write('strom/meter_groups.json', []);
        $rows = [];
        $house = [];
        for ($d = new \DateTimeImmutable('2023-01-01'); $d <= new \DateTimeImmutable('2026-01-01'); $d = $d->modify('first day of next month')) $house[] = $d->format('Y-m-d');
        foreach (['m_strom_haus' => [10.0, $house], 'm_strom_werkstatt' => [3.0, $subDates]] as $id => [$rate, $dates]) {
            foreach ($dates as $i => $date) {
                $days = (int)(new \DateTimeImmutable($dates[0]))->diff(new \DateTimeImmutable($date))->days;
                $rows[] = ['id' => sprintf('r_%s_%03d', $id, $i), 'meter_id' => $id, 'date' => $date, 'counter' => $rate * $days,
                    'device_id' => "d_$id", 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            }
        }
        $this->store->write('strom/readings.json', $rows);
        $base = ['provider' => 'Musterwerk', 'start' => '2023-01-01', 'end' => null, 'auto_renews' => false, 'notes' => '',
                 'base_prices' => [], 'advance_payments' => [], 'bonuses' => [], 'special_payments' => [], 'is_shadow' => false];
        $contracts = [['id' => 'c_strom_haus', 'meter_id' => 'm_strom_haus', 'tariff_name' => 'Haus', 'working_prices' => $houseWp,
            'base_prices' => [['from' => '2023-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2023-01-01', 'amount_eur' => 100.0]]] + $base];
        if ($sub !== null) $contracts[] = $sub + ['id' => 'c_strom_werkstatt', 'meter_id' => 'm_strom_werkstatt', 'tariff_name' => 'Werkstatt'] + $base;
        $this->store->write('strom/contracts.json', $contracts);
    }

    /** @return list<string> Monatserste von … bis … */
    private static function firsts(string $from, string $to): array
    {
        $out = [];
        for ($d = new \DateTimeImmutable($from); $d <= new \DateTimeImmutable($to); $d = $d->modify('first day of next month')) $out[] = $d->format('Y-m-d');
        return $out;
    }

    /** @return array<string,mixed> „Erwartete Kosten“ des Jahresberichts 2025 am Stichtag */
    private function expected(): array
    {
        $model = $this->svc(ReportModelService::class)->build(2025, ['today' => self::DAY, 'utilities' => ['strom']]);
        return (array)($model['money']['forecast'] ?? []);
    }

    private function forecastOf(string $id): array
    {
        $fc = $this->svc(ForecastService::class);
        return $this->consumption->atDate(self::DAY, fn() => $fc->forMeter('strom', (array)$this->meters->get('strom', $id)));
    }

    /**
     * Von Hand: Werkstatt 25 ct und 5 € im Monat, seit September 2025 abgelesen (vier Monate, keine eigene Prognose).
     *   Tagesrate 3 kWh (366 kWh in 122 Tagen); Abzug am Haus 2026: 1.095 kWh
     *   Werkstatt: 1.095 kWh × 25 ct = 273,75 € + 12 × 5 € = 333,75 € (geschätzt)
     *   Haus:      3.650 kWh − 1.095 kWh = 2.555 kWh × 30 ct = 766,50 € + 120,00 € = 886,50 €
     *   erwartet:  1.220,25 € (bis v3.13: 886,50 €)
     */
    public function testHandCalculatedMoneyAtTheDailyRate(): void
    {
        $this->workshop(self::firsts('2025-09-01', '2026-01-01'), ['working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 25.0]],
            'base_prices' => [['from' => '2023-01-01', 'eur_per_month' => 5.0]]]);
        self::assertFalse((bool)($this->forecastOf('m_strom_werkstatt')['valid'] ?? true), 'Voraussetzung: keine eigene Prognose');
        $main = array_sum(array_map(fn($r) => (float)$r['cost_estimated'], array_slice($this->forecastOf('m_strom_haus')['forecast'], 0, 12)));
        self::assertEqualsWithDelta(886.50, $main, 0.05, 'Haus rechnet den Rest (wie bisher)');
        $f = $this->expected();
        self::assertEqualsWithDelta(1220.25, (float)$f['cost'], 0.05, 'Haus 886,50 € + Werkstatt 333,75 €');
        self::assertEqualsWithDelta(333.75, (float)($f['estimated_cost'] ?? 0), 0.05, 'geschätzt: das Geld der Werkstatt');
        self::assertEqualsWithDelta(886.50, (float)$f['cost'] - (float)$f['estimated_cost'], 0.05, 'ohne den geschätzten Teil die Summe bis v3.13');
        self::assertSame(['Werkstatt'], $f['estimated_meters'] ?? null);
        self::assertStringContainsString('Werkstatt', (string)$f['text'], 'der Satz nennt den Zähler');
    }

    /** Zum selben Preis ohne Grundpreis: dieselben Kosten wie ohne Vertrag der Werkstatt (Teile = Ganzes). */
    public function testSamePriceCostsTheSameAsWithoutOwnContract(): void
    {
        $dates = self::firsts('2025-09-01', '2026-01-01');
        $this->workshop($dates, null);
        $without = (float)$this->expected()['cost'];
        self::assertEqualsWithDelta(1215.00, $without, 0.05, '3.650 kWh × 30 ct + 120 €');
        $this->workshop($dates, ['working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 30.0]]]);
        self::assertEqualsWithDelta($without, (float)$this->expected()['cost'], 0.05);
    }

    /**
     * Werkstatt an anderen Tagen abgelesen als das Haus (am Zehnten, zuletzt am 10.01.2026): Ihr Geld zählt in den
     * Monaten, in denen das Haus sie abzieht (Januar bis Dezember 2026), nicht in ihrem eigenen Fenster (Februar 2026
     * bis Januar 2027). Beide Verträge kosten ab 2027 40 ct: Im falschen Fenster stünde der Januar 2027 mit
     * 93 kWh × 10 ct = 9,30 € zu viel da.
     */
    public function testTheMoneyFollowsTheMonthsOfTheDeduction(): void
    {
        $dates = ['2025-09-10', '2025-10-10', '2025-11-10', '2025-12-10', '2026-01-10'];
        $wp = [['from' => '2023-01-01', 'ct_per_kwh' => 30.0], ['from' => '2027-01-01', 'ct_per_kwh' => 40.0]];
        $this->workshop($dates, null, $wp);
        $without = (float)$this->expected()['cost'];
        self::assertEqualsWithDelta(1215.00, $without, 0.05);
        $this->workshop($dates, ['working_prices' => $wp], $wp);
        self::assertFalse((bool)($this->forecastOf('m_strom_werkstatt')['valid'] ?? true), 'Voraussetzung: fünf Monate, keine eigene Prognose');
        self::assertEqualsWithDelta($without, (float)$this->expected()['cost'], 0.05, 'dieselben Monate wie der Abzug');
    }

    /** Mit eigener Prognose rechnet die Werkstatt wie bisher (ownContractCost), ohne Kennzeichen „geschätzt“. */
    public function testASubmeterWithItsOwnForecastStaysUnchanged(): void
    {
        $this->workshop(self::firsts('2023-01-01', '2026-01-01'), ['working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 25.0]],
            'base_prices' => [['from' => '2023-01-01', 'eur_per_month' => 5.0]], 'end' => '2026-03-15']);
        $f = $this->expected();
        // dieselbe Handrechnung wie ReportSubmeterOwnContractTest (Haus 1.148,40 € + Werkstatt 67,92 €)
        self::assertEqualsWithDelta(1216.32, (float)$f['cost'], 0.05);
        self::assertArrayNotHasKey('estimated_cost', $f);
        self::assertArrayNotHasKey('estimated_meters', $f);
    }

    /** W2-28: je Zähler bleibt es bei „zu wenig Daten“ — kein `forecast_12m` der Werkstatt in `/api/summary`. */
    public function testThePerMeterForecastStaysEmpty(): void
    {
        $this->workshop(self::firsts('2025-09-01', '2026-01-01'), ['working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 25.0]]]);
        $meters = array_column($this->svc(SummaryService::class)->build('strom', null, self::DAY)['meters'], null, 'meter_id');
        self::assertArrayHasKey('m_strom_werkstatt', $meters);
        self::assertNull($meters['m_strom_werkstatt']['forecast_12m'], 'Werkstatt ohne Prognose');
        self::assertNotNull($meters['m_strom_haus']['forecast_12m'], 'Haus mit Prognose');
    }

    /**
     * Elternzähler ist Mitglied einer Gruppe mit Gruppenvertrag: Doppeltarif HT 4 und NT 2 kWh am Tag seit 2023 (HT 30 ct,
     * NT 20 ct, 10 € im Monat), dahinter am HT eine Wallbox mit 1 kWh am Tag seit September 2025 und eigenem Vertrag
     * zu 30 ct. Die Gruppe zieht sie ab, ihr Geld zählt einmal:
     *   ohne eigenen Vertrag:  1.460 × 30 ct + 730 × 20 ct + 120 € = 704,00 €
     *   mit eigenem Vertrag:   Gruppe (1.460 − 365) × 30 ct + 146 € + 120 € = 594,50 €, Wallbox 365 × 30 ct = 109,50 €
     * zusammen wieder 704,00 € (doppelt gezählt wären es 813,50 €, ohne das Geld der Wallbox 594,50 €)
     */
    public function testASubmeterBehindAGroupMemberCountsOnce(): void
    {
        $dev = fn(string $id) => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2023-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $meter = fn(string $id, string $name, array $extra = []) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2023-01-01',
            'active' => true, 'notes' => '', 'devices' => $dev($id)] + $extra;
        $this->store->write('strom/meters.json', [$meter('m_strom_ht', 'HT', ['meter_group_id' => 'g_strom_dt', 'obis' => '1.8.1']),
            $meter('m_strom_nt', 'NT', ['meter_group_id' => 'g_strom_dt', 'obis' => '1.8.2']), $meter('m_strom_wb', 'Wallbox', ['parent_meter_id' => 'm_strom_ht'])]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_strom_dt', 'name' => 'Doppeltarif', 'created_at' => '2023-01-01']]);
        $rows = [];
        foreach (['m_strom_ht' => [4.0, '2023-01-01'], 'm_strom_nt' => [2.0, '2023-01-01'], 'm_strom_wb' => [1.0, '2025-09-01']] as $id => [$rate, $from]) {
            foreach (self::firsts($from, '2026-01-01') as $i => $date) {
                $rows[] = ['id' => sprintf('r_%s_%03d', $id, $i), 'meter_id' => $id, 'date' => $date,
                    'counter' => $rate * (int)(new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($date))->days,
                    'device_id' => "d_$id", 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            }
        }
        $this->store->write('strom/readings.json', $rows);
        $base = ['provider' => 'Musterwerk', 'start' => '2023-01-01', 'end' => null, 'auto_renews' => false, 'notes' => '',
                 'base_prices' => [], 'advance_payments' => [], 'bonuses' => [], 'special_payments' => [], 'is_shadow' => false];
        $group = ['id' => 'c_strom_dt', 'meter_id' => null, 'meter_group_id' => 'g_strom_dt', 'tariff_name' => 'Duo',
            'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 30.0]],
            'working_prices_by_meter' => ['m_strom_ht' => [['from' => '2023-01-01', 'ct_per_kwh' => 30.0]], 'm_strom_nt' => [['from' => '2023-01-01', 'ct_per_kwh' => 20.0]]],
            'base_prices' => [['from' => '2023-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2023-01-01', 'amount_eur' => 60.0]]] + $base;
        $this->store->write('strom/contracts.json', [$group]);
        $without = (float)$this->expected()['cost'];
        self::assertEqualsWithDelta(704.00, $without, 0.05, 'ohne Vertrag der Wallbox');
        $this->store->write('strom/contracts.json', [$group, ['id' => 'c_strom_wb', 'meter_id' => 'm_strom_wb', 'tariff_name' => 'Wallbox',
            'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 30.0]]] + $base]);
        self::assertFalse((bool)($this->forecastOf('m_strom_wb')['valid'] ?? true), 'Voraussetzung: keine eigene Prognose');
        $f = $this->expected();
        self::assertEqualsWithDelta(704.00, (float)$f['cost'], 0.05, 'Gruppe (Rest) + Wallbox = alles, einmal');
        self::assertEqualsWithDelta(109.50, (float)($f['estimated_cost'] ?? 0), 0.05, 'geschätzt: die Wallbox');
        self::assertEqualsWithDelta(594.50, (float)$f['cost'] - (float)$f['estimated_cost'], 0.05, 'ohne den geschätzten Teil die Summe bis v3.13 (Gruppe)');
        self::assertSame(['Wallbox'], $f['estimated_meters'] ?? null);
    }

    /** Hat auch der Zähler davor keine Prognose (vier Monate), zieht niemand ab: Das Geld der Werkstatt zählt nicht (wie bisher). */
    public function testWithoutAForecastBeforeItNothingCounts(): void
    {
        $this->workshop(self::firsts('2025-09-01', '2026-01-01'), ['working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 25.0]]]);
        $rows = $this->store->read('strom/readings.json');
        $this->store->write('strom/readings.json', array_values(array_filter($rows, fn($r) => $r['meter_id'] !== 'm_strom_haus' || $r['date'] >= '2025-09-01')));
        self::assertFalse((bool)($this->forecastOf('m_strom_haus')['valid'] ?? true), 'Voraussetzung: Haus ohne Prognose');
        self::assertSame([], $this->expected(), 'keine erwarteten Kosten');
    }

    /**
     * Der Zähler davor ist die Gruppe, und sie ist weiter abgelesen als ihr Zählwerk HT (NT zuletzt am 10.01.2026): Die
     * Gruppe zieht die Wallbox in ihren Monaten ab (Februar 2026 bis Januar 2027), ihr Geld zählt in denselben. Mit
     * einem Preis ab 2027 (Wallbox und HT 40 ct) wäre das Fenster des Zählwerks HT (Januar bis Dezember 2026) um
     * 31 kWh × 10 ct = 3,10 € daneben; zum selben Preis kostet es dasselbe wie ohne eigenen Vertrag.
     */
    public function testBehindAGroupTheMoneyFollowsTheMonthsOfTheGroup(): void
    {
        $dev = fn(string $id) => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2023-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $meter = fn(string $id, string $name, array $extra = []) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2023-01-01',
            'active' => true, 'notes' => '', 'devices' => $dev($id)] + $extra;
        $this->store->write('strom/meters.json', [$meter('m_strom_ht', 'HT', ['meter_group_id' => 'g_strom_dt', 'obis' => '1.8.1']),
            $meter('m_strom_nt', 'NT', ['meter_group_id' => 'g_strom_dt', 'obis' => '1.8.2']), $meter('m_strom_wb', 'Wallbox', ['parent_meter_id' => 'm_strom_ht'])]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_strom_dt', 'name' => 'Doppeltarif', 'created_at' => '2023-01-01']]);
        $rows = [];
        foreach (['m_strom_ht' => [4.0, self::firsts('2023-01-01', '2026-01-01')], 'm_strom_nt' => [2.0, [...self::firsts('2023-01-01', '2026-01-01'), '2026-01-10']],
                  'm_strom_wb' => [1.0, self::firsts('2025-09-01', '2026-01-01')]] as $id => [$rate, $dates]) {
            foreach ($dates as $i => $date) {
                $rows[] = ['id' => sprintf('r_%s_%03d', $id, $i), 'meter_id' => $id, 'date' => $date,
                    'counter' => $rate * (int)(new \DateTimeImmutable($dates[0]))->diff(new \DateTimeImmutable($date))->days,
                    'device_id' => "d_$id", 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            }
        }
        $this->store->write('strom/readings.json', $rows);
        $step = fn(float $a) => [['from' => '2023-01-01', 'ct_per_kwh' => $a], ['from' => '2027-01-01', 'ct_per_kwh' => $a + 10.0]];
        $base = ['provider' => 'Musterwerk', 'start' => '2023-01-01', 'end' => null, 'auto_renews' => false, 'notes' => '',
                 'base_prices' => [], 'advance_payments' => [], 'bonuses' => [], 'special_payments' => [], 'is_shadow' => false];
        $group = ['id' => 'c_strom_dt', 'meter_id' => null, 'meter_group_id' => 'g_strom_dt', 'tariff_name' => 'Duo', 'working_prices' => $step(30.0),
            'working_prices_by_meter' => ['m_strom_ht' => $step(30.0), 'm_strom_nt' => [['from' => '2023-01-01', 'ct_per_kwh' => 20.0]]],
            'base_prices' => [['from' => '2023-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2023-01-01', 'amount_eur' => 60.0]]] + $base;
        $this->store->write('strom/contracts.json', [$group]);
        $without = (float)$this->expected()['cost'];
        $this->store->write('strom/contracts.json', [$group, ['id' => 'c_strom_wb', 'meter_id' => 'm_strom_wb', 'tariff_name' => 'Wallbox', 'working_prices' => $step(30.0)] + $base]);
        $fc = $this->svc(ForecastService::class);
        $g = $this->consumption->atDate(self::DAY, fn() => $fc->forMeter('strom', (array)$this->meters->groupTarget('strom', 'g_strom_dt')));
        self::assertSame('2026-02', $g['forecast'][0]['ym'] ?? null, 'Voraussetzung: die Gruppe beginnt im Februar');
        $f = $this->expected();
        self::assertGreaterThan(0.0, (float)($f['estimated_cost'] ?? 0), 'die Wallbox zählt geschätzt');
        self::assertEqualsWithDelta($without, (float)$f['cost'], 0.05, 'dieselben Monate wie der Abzug der Gruppe');
    }

    /**
     * v3.14.0 (nach D4b) — Teilmonat ohne Arbeitspreis in den Monaten zur Tagesrate: Die Werkstatt rechnet bis 14.06.2026 zu
     * 25 ct, vom 15. bis 30.06. nach einem Vertrag ohne Arbeitspreis, ab Juli wieder zu 25 ct. Der Juni ist ein Teilmonat
     * (`priceMissingDaysIn`: 16 Tage), kein „Preis fehlt“ (`priceMissingIn` leer), die Werkstatt zählt also mit. Ihr Geld
     * sind die Kosten der Tage mit Preis (E22): (365 − 16) Tage × 3 kWh × 25 ct = 261,75 €; der Abzug am Haus bleibt 1.095 kWh
     * (an allen Vertragstagen). Haus 886,50 € + Werkstatt 261,75 € = 1.148,25 €.
     *
     * v3.15.0 (B-03, E17) — hieß `testAPartialMonthWithoutPriceCountsOnlyTheDaysWithPrice`: Eine Regel für die Prognose, die
     * Tage ohne Preis zum letzten bekannten Preis (25 ct) wie beim Zähler selbst; E22 gilt außerhalb der Prognose weiter.
     * 365 Tage × 3 kWh × 25 ct = 273,75 €, Haus 886,50 € + Werkstatt 273,75 € = 1.160,25 € (⚠ +12,00 €).
     */
    public function testAPartialMonthWithoutPriceCountsAtTheLastKnownPrice(): void
    {
        $this->workshop(self::firsts('2025-09-01', '2026-01-01'), null);
        $base = ['meter_id' => 'm_strom_werkstatt', 'provider' => 'Musterwerk', 'tariff_name' => 'Werkstatt', 'auto_renews' => false, 'notes' => '',
                 'base_prices' => [], 'advance_payments' => [], 'bonuses' => [], 'special_payments' => [], 'is_shadow' => false];
        $contracts = $this->store->read('strom/contracts.json');
        $contracts[] = ['id' => 'c_ws_1', 'start' => '2023-01-01', 'end' => '2026-06-14', 'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 25.0]]] + $base;
        $contracts[] = ['id' => 'c_ws_2', 'start' => '2026-06-15', 'end' => '2026-06-30', 'working_prices' => []] + $base;
        $contracts[] = ['id' => 'c_ws_3', 'start' => '2026-07-01', 'end' => null, 'working_prices' => [['from' => '2026-07-01', 'ct_per_kwh' => 25.0]]] + $base;
        $this->store->write('strom/contracts.json', $contracts);
        $sub = (array)$this->meters->get('strom', 'm_strom_werkstatt');
        $rows = $this->consumption->atDate(self::DAY, fn() => $this->svc(ForecastService::class)->atDailyRate('strom', $sub, '2026-01'));
        self::assertSame([], $this->consumption->priceMissingIn('strom', $sub, $rows), 'kein ganzer Monat ohne Preis');
        self::assertSame(['2026-06' => 16], $this->consumption->priceMissingDaysIn('strom', $sub, $rows), 'Juni: 16 Tage ohne Preis');
        $f = $this->expected();
        self::assertEqualsWithDelta(273.75, (float)($f['estimated_cost'] ?? 0), 0.05, 'die Tage ohne Preis zum letzten bekannten Preis');
        self::assertEqualsWithDelta(1160.25, (float)$f['cost'], 0.05, 'Haus 886,50 € + Werkstatt 273,75 €');
        // der Jahresbericht sagt es (E17): 16 Tage zum letzten bekannten Preis
        self::assertSame(16, $f['price_missing_days'] ?? null);
        self::assertStringContainsString('16 Tage', (string)$f['text']);
    }

    /** Eine Rechnung, zwei Abnehmer: Die Rate des Geldes ist die Rate des Abzugs (3 kWh am Tag, ungerundet). */
    public function testTheRateIsTheRateOfTheDeduction(): void
    {
        $this->workshop(['2025-09-10', '2025-10-10', '2025-11-10', '2025-12-10', '2026-01-10'], ['working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 25.0]]]);
        $rows = $this->consumption->atDate(self::DAY, fn() => $this->consumption->forMeter('strom', (array)$this->meters->get('strom', 'm_strom_werkstatt')));
        self::assertEqualsWithDelta(3.0, SubmeterRest::dailyRate($rows, 'kwh'), 1e-9);
        $house = $this->forecastOf('m_strom_haus')['forecast'];
        $at = $this->consumption->atDate(self::DAY, fn() => $this->svc(ForecastService::class)->atDailyRate('strom',
            (array)$this->meters->get('strom', 'm_strom_werkstatt'), (string)$house[0]['ym']));
        self::assertCount(12, $at);
        foreach (array_slice($house, 0, 12) as $i => $h) {
            self::assertSame($h['ym'], $at[$i]['ym']);
            self::assertEqualsWithDelta((float)$h['deducted_kwh'], (float)$at[$i]['kwh'], 0.05, "{$h['ym']}: Geld zur Menge des Abzugs");
            self::assertTrue($at[$i]['estimated']);
        }
    }
}
