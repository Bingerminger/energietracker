<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Co2CostService;
use Energietracker\Services\Co2SplitService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#151) — Zwei Gasrechnungen in einem Jahr (Lieferantenwechsel mitten im Jahr). Bis v3.15.0 schaltete eine einzige
 * Rechnung mit CO₂-Angaben den gemessenen Verbrauch ganz ab: Ihre Monate zählten als ganzes Jahr, Stufe und Erstattung
 * fielen zu niedrig aus.
 *
 * Erfundener Haushalt, 72 m² zur Miete, Gas 10 kWh/m³, Preis 2025 55 €/t, 19 %. Stände 01.01.2025 0 m³, 01.05. 620 m³,
 * 01.01.2026 1.150 m³. Rechnung A 01.01. bis 30.04.: 1.124,6 kg, 73,61 €; Rechnung B 01.05. bis 31.12.: 961,4 kg, 62,92 €.
 * Von Hand:
 *   Rest ab 01.05.: 530 m³ = 5.300 kWh × 0,18139 = 961,4 kg × 55 €/t × 1,19 = 62,92 €
 *   Jahr: 2.086,0 kg ÷ 72 m² = 29,0 → Stufe 5, 40 %; 136,53 € × 40 % = 54,61 €
 *   nur A als ganzes Jahr: 1.124,6 ÷ 72 = 15,6 → Stufe 2, 10 %, 7,36 €
 */
#[CoversClass(Co2CostService::class)]
#[CoversClass(Co2SplitService::class)]
final class Co2TwoBillsInAYearTest extends ServiceTestCase
{
    private const NEXT_YEAR = '2026-03-01';

    private TenancyService $ten;
    private string $meterId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->ten = new TenancyService($this->store, $this->meters, $this->i18n);
        $this->settings->set(['wohnverhaeltnis' => 'miete', 'country' => 'DE', 'gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $this->meterId = (string)$this->meters->defaultId('gas');
        $this->readings(['2025-01-01' => 0.0, '2025-05-01' => 620.0, '2026-01-01' => 1150.0]);
    }

    /** @param array<string,float> $counters */
    private function readings(array $counters): void
    {
        $this->setReadings('gas', $this->meterId, array_map(fn($d, $c) => ['date' => $d, 'counter' => $c], array_keys($counters), $counters));
    }

    /** @return array<string,mixed> */
    private function bill(string $from, string $to, ?float $kg, ?float $eur = null, ?string $meterId = null): array
    {
        return ['id' => 'b_' . $from, 'meter_id' => $meterId ?? $this->meterId, 'period_from' => $from, 'period_to' => $to]
            + ($kg !== null ? ['co2' => ['emissions_kg' => $kg] + ($eur !== null ? ['cost_eur' => $eur] : [])] : []);
    }

    /** @param list<array<string,mixed>> $bills */
    private function bills(array $bills): void
    {
        $this->store->write('gas/bills.json', $bills);
    }

    private function costs(): Co2CostService
    {
        return new Co2CostService($this->store, $this->settings, $this->meters, $this->consumption, $this->contracts, $this->i18n, $this->ten);
    }

    /** @return array<string,mixed> */
    private function split(int $year = 2025, string $today = self::NEXT_YEAR, array $tenancy = ['start' => '2020-01-01']): array
    {
        $this->store->write('tenancies.json', []);
        $this->ten->create($tenancy + ['wohnflaeche_m2' => 72, 'billing_anchor' => '01-01']);
        return $this->consumption->atDate($today, fn() => (new Co2SplitService($this->costs(), $this->ten, $this->settings, $this->i18n))->forYear($year));
    }

    /** @return array<string,mixed> */
    private function row(int $year = 2025, string $today = self::NEXT_YEAR, string $utility = 'gas'): array
    {
        return $this->consumption->atDate($today, fn() => array_values(array_filter($this->costs()->forYear($year)['rows'], fn($r) => $r['utility'] === $utility))[0]);
    }

    /** @return array<string,array{list<array{0:string,1:string,2:?float,3?:?float}>, ?float}> Rechnungen, davon gerechnet (kg) */
    public static function recorded(): array
    {
        $a = ['2025-01-01', '2025-04-30', 1124.6, 73.61];
        return [
            'nur die erste'                 => [[$a], 961.4],
            'die zweite ohne CO₂-Angaben'   => [[$a, ['2025-05-01', '2025-12-31', null]], 961.4],
            'die zweite ohne CO₂-Betrag'    => [[$a, ['2025-05-01', '2025-12-31', 961.4]], 961.4],
            'beide mit CO₂-Angaben'         => [[$a, ['2025-05-01', '2025-12-31', 961.4, 62.92]], null],
        ];
    }

    #[DataProvider('recorded')]
    public function testTheRestOfTheYearComesFromTheConsumption(array $bills, ?float $estimated): void
    {
        $this->bills(array_map(fn($b) => $this->bill(...$b), $bills));
        $r = $this->split();
        self::assertSame([29.0, 5, 40, 54.61], [$r['kg_per_m2'], $r['stage'], $r['landlord_share_pct'], $r['landlord_amount_eur']]);
        self::assertSame([2086.0, 136.53, [], 'bill'], [$r['emissions_kg'], $r['co2_cost_eur'], $r['checks'], $r['source']]);
        self::assertSame($estimated, $r['estimated_emissions_kg'] ?? null);
        self::assertArrayNotHasKey('emission_days', $r);
        $row = $this->row();
        self::assertSame($estimated, $row['estimated_emissions_kg'] ?? null);
        self::assertSame(0.18139, $row['factor_kg_per_kwh'], 'Ausstoß und Verbrauch über dieselben Tage');
    }

    /** Die Regel „zählt ganz zu dem Jahr, in dem sie endet“ bleibt: Eine Jahresrechnung quer zum Jahr ist ein Jahr, kein Hinweis. */
    public function testAnAnnualBillAcrossTheYearStaysAsItIs(): void
    {
        $this->bills([$this->bill('2024-10-01', '2025-09-30', 1813.9, 118.72)]);
        $r = $this->split();
        self::assertSame([1813.9, 25.2, 4, []], [$r['emissions_kg'], $r['kg_per_m2'], $r['stage'], $r['checks']]);
        self::assertArrayNotHasKey('estimated_emissions_kg', $r);
    }

    /** Dazu die Schlussrechnung bis Dezember: 365 + 92 Tage Ausstoß gegen die Grenzen eines Jahres, die App sagt es. */
    public function testMoreThanAYearIsNamed(): void
    {
        $this->bills([$this->bill('2024-10-01', '2025-09-30', 1813.9, 118.72), $this->bill('2025-10-01', '2025-12-31', 707.4, 46.30)]);
        $r = $this->split();
        self::assertSame([['bill_days'], 457, 365], [$r['checks'], $r['emission_days'], $r['days']]);
        self::assertSame(2521.3, $r['emissions_kg'], 'gerechnet wird wie bisher');
        self::assertSame(457, $this->row()['emission_days']);
        $text = $this->i18n->t('co2split.check.bill_days', ['days' => 457, 'of' => 365]);
        self::assertStringContainsString('457', $text);
        self::assertStringNotContainsString('{', $text);
        $pdf = $this->consumption->atDate(self::NEXT_YEAR, fn() => (new Co2SplitService($this->costs(), $this->ten, $this->settings, $this->i18n))->letterPdf(2025));
        self::assertStringContainsString('457', $pdf, 'auch im Anschreiben');
    }

    /**
     * Rechnet der neue Lieferant erst nach zwölf Monaten ab, zählt seine Rechnung ganz zum nächsten Jahr. Der Rest des Jahres steckt
     * dann schon dort und wird nicht noch einmal gerechnet; die App nennt die fehlenden Tage.
     */
    public function testARestBilledWithTheNextYearIsNotCountedTwice(): void
    {
        $this->bills([$this->bill('2025-01-01', '2025-04-30', 1124.6, 73.61), $this->bill('2025-05-01', '2026-04-30', 2000.0, 140.0)]);
        $r = $this->split(2025, '2026-06-01');
        self::assertSame([1124.6, ['bill_days'], 120], [$r['emissions_kg'], $r['checks'], $r['emission_days']]);
        self::assertSame([2000.0, []], [$this->split(2026, '2026-06-01')['emissions_kg'], $this->split(2026, '2026-06-01')['checks']]);
        // ohne CO₂-Angaben sagt sie nichts über den Ausstoß: der Rest kommt aus dem Verbrauch
        $this->bills([$this->bill('2025-01-01', '2025-04-30', 1124.6, 73.61), $this->bill('2025-05-01', '2026-04-30', null)]);
        self::assertSame([2086.0, []], [$this->split(2025, '2026-06-01')['emissions_kg'], $this->split(2025, '2026-06-01')['checks']]);
    }

    /** Ohne Stände nach der ersten Rechnung bleibt der Rest unbekannt; im laufenden Jahr ist das kein Fehler. */
    public function testDaysWithoutReadingsAreNamedOnceTheYearIsOver(): void
    {
        $this->readings(['2025-01-01' => 0.0, '2025-05-01' => 620.0]);
        $this->bills([$this->bill('2025-01-01', '2025-04-30', 1124.6, 73.61)]);
        $r = $this->split();
        self::assertSame([1124.6, ['bill_days'], 120], [$r['emissions_kg'], $r['checks'], $r['emission_days']]);
        self::assertSame([], $this->split(2025, '2025-12-31')['checks']);
        // Stände bis zum 1. Oktober: die Tage bis dahin zählen mit, 92 fehlen
        $this->readings(['2025-01-01' => 0.0, '2025-05-01' => 620.0, '2025-10-01' => 780.0]);
        $r = $this->split();
        self::assertEqualsWithDelta(1124.6 + 1600 * 0.18139, $r['emissions_kg'], 0.051);
        self::assertSame([['bill_days'], 273], [$r['checks'], $r['emission_days']]);
    }

    /** Der Ablesetag schwankt: bis zu zwei Wochen neben dem Jahr sind kein Hinweis. */
    public function testTwoWeeksAreTheUsualSpread(): void
    {
        self::assertSame(14, Co2CostService::BILL_DAYS_TOLERANCE);
        $this->readings([]);
        foreach (['2025-12-17' => [], '2025-12-16' => ['bill_days']] as $to => $checks) {
            $this->bills([$this->bill('2025-01-01', $to, 2000.0, 130.0)]);
            self::assertSame($checks, $this->split()['checks'], "Rechnung bis $to");
        }
        foreach (['2024-12-18' => [], '2024-12-17' => ['bill_days']] as $from => $checks) {
            $this->bills([$this->bill($from, '2025-12-31', 2000.0, 130.0)]);
            self::assertSame($checks, $this->split()['checks'], "Rechnung ab $from");
        }
    }

    /**
     * Teiljahr: Einzug am 01.03., Rechnung A anteilig (61 von 120 Tagen gleichmäßigen Verbrauchs) 1.124,6 × 61/120 = 571,7 kg,
     * dazu der Rest ab 01.05. mit 961,4 kg. Auszug am 30.11. nach einer Rechnung bis 30.09.: Oktober und November aus dem Verbrauch.
     */
    public function testAPartOfTheYearIsFilledTheSameWay(): void
    {
        $this->bills([$this->bill('2025-01-01', '2025-04-30', 1124.6, 73.61)]);
        $r = $this->split(2025, self::NEXT_YEAR, ['start' => '2025-03-01']);
        self::assertEqualsWithDelta(1124.6 * 61 / 120 + 5300 * 0.18139, $r['emissions_kg'], 0.051);
        self::assertSame([306, [], 961.4], [$r['days'], $r['checks'], $r['estimated_emissions_kg']]);

        $this->readings(['2024-10-01' => 0.0, '2025-10-01' => 1000.0, '2025-12-01' => 1300.0]);
        $this->bills([$this->bill('2024-10-01', '2025-09-30', 1813.9, 118.72)]);
        $r = $this->split(2025, self::NEXT_YEAR, ['start' => '2020-01-01', 'end' => '2025-11-30']);
        self::assertEqualsWithDelta(1813.9 * 273 / 365 + 3000 * 0.18139, $r['emissions_kg'], 0.051, 'die Rechnung zählt nur im Mietzeitraum');
        self::assertSame([334, []], [$r['days'], $r['checks']]);
    }

    /** Zwei Gaszähler, nur einer mit Rechnung: Der andere zählt mit seinem Verbrauch (bis v3.15.0 gar nicht). */
    public function testASecondMeterWithoutABillCounts(): void
    {
        $second = $this->secondMeter([]);
        $this->bills([$this->bill('2025-01-01', '2025-12-31', 2086.0, 136.53)]);
        $r = $this->row();
        self::assertEqualsWithDelta(2086.0 + 900 * 0.18139, $r['emissions_kg'], 0.051);
        self::assertEqualsWithDelta(900 * 0.18139, $r['estimated_emissions_kg'], 0.051);
        self::assertArrayNotHasKey('emission_days', $r);
        // seine fehlenden Tage nennt kein Hinweis zu den Rechnungen: Er rechnet wie ein Jahr ohne Rechnung
        $rows = $this->store->read('gas/readings.json', []);
        $this->store->write('gas/readings.json', array_values(array_filter($rows, fn($x) => $x['id'] !== 'z_2026-01-01')));
        self::assertEqualsWithDelta(300 * 0.18139, $this->row()['estimated_emissions_kg'], 0.051);
        self::assertArrayNotHasKey('emission_days', $this->row());
        $this->store->write('gas/readings.json', $rows);
        // beide mit Rechnung: nichts gerechnet
        $this->bills([$this->bill('2025-01-01', '2025-12-31', 2086.0, 136.53), $this->bill('2025-01-01', '2025-12-31', 163.3, 10.69, $second)]);
        self::assertSame(2249.3, $this->row()['emissions_kg']);
        self::assertArrayNotHasKey('estimated_emissions_kg', $this->row());
    }

    /** Eine Rechnung am Subzähler deckt nur einen Teil des Hauptzählers: nicht eindeutig, also kein Auffüllen, sondern der Hinweis. */
    public function testABillOnASubmeterIsNotFilledUp(): void
    {
        $sub = $this->secondMeter(['parent_meter_id' => $this->meterId]);
        $this->bills([$this->bill('2025-01-01', '2025-04-30', 54.4, 3.56, $sub)]);
        $r = $this->row();
        self::assertSame([54.4, 120], [$r['emissions_kg'], $r['emission_days']]);
    }

    /** Die Nummer des Zählers fehlt oder ist unbekannt (alte Daten): Bei einem einzigen Zähler ist sie eindeutig. */
    public function testABillWithoutAKnownMeterBelongsToTheOnlyOne(): void
    {
        $this->bills([$this->bill('2025-01-01', '2025-04-30', 1124.6, 73.61, 'm_weg')]);
        self::assertSame(2086.0, $this->row()['emissions_kg']);
        $this->secondMeter([]);
        $r = $this->row();
        self::assertSame([1124.6, 120], [$r['emissions_kg'], $r['emission_days']]);
    }

    /** Fernwärme ohne Netzfaktor hat keinen Faktor für den Rest: Er bleibt offen und steht als Tage in der Antwort. */
    public function testDistrictHeatingWithoutAFactorStaysOpen(): void
    {
        $fw = (string)$this->meters->defaultId('fernwaerme');
        $this->setReadings('fernwaerme', $fw, [['date' => '2025-01-01', 'counter' => 0.0], ['date' => '2025-07-01', 'counter' => 4000.0], ['date' => '2026-01-01', 'counter' => 7000.0]]);
        $this->store->write('fernwaerme/bills.json', [$this->bill('2025-01-01', '2025-06-30', 800.0, 60.0, $fw)]);
        $r = $this->row(2025, self::NEXT_YEAR, 'fernwaerme');
        self::assertSame([800.0, 60.0, 181], [$r['emissions_kg'], $r['cost_eur_gross'], $r['emission_days']]);
        $this->contracts->create('fernwaerme', ['meter_id' => $fw, 'provider' => 'Wärme Musterstadt', 'start' => '2025-01-01', 'co2_g_per_kwh' => 200.0,
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 12.0]]]);
        $r = $this->row(2025, self::NEXT_YEAR, 'fernwaerme');
        self::assertSame([1400.0, 600.0], [$r['emissions_kg'], $r['estimated_emissions_kg']], '3.000 kWh × 0,2 kg');
        self::assertArrayNotHasKey('emission_days', $r);
    }

    /** Doku (DE und EN): das Beispiel rechnet die App, an Zahlgrenzen gesucht; der Hinweis steht mit den Worten der Karte da. */
    public function testTheGuideShowsTheseNumbers(): void
    {
        $this->bills([$this->bill('2025-01-01', '2025-04-30', 1124.6, 73.61)]);
        $r = $this->split();
        $old = Co2CostService::stage(round(1124.6 / 72, 1));
        $root = dirname(__DIR__, 3);
        foreach (['docs/anleitungen/co2-aufteilung.md' => [',', 'Stufe', 'de'], 'docs/en/anleitungen/co2-aufteilung.md' => ['.', 'stage', 'en']] as $file => [$dec, $stage, $lang]) {
            $text = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$file"));
            $pos = strpos($text, '<!-- doc-claim: co2-two-bills');
            self::assertNotFalse($pos, "$file: Beispiel fehlt");
            $part = substr($text, $pos, strpos($text, '<!-- /doc-claim -->', $pos) - $pos);
            foreach ([[$r['kg_per_m2'], 1], [$r['landlord_amount_eur'], 2], [round(1124.6 / 72, 1), 1], [round(73.61 * $old[1] / 100, 2), 2]] as [$n, $d]) {
                self::assertMatchesRegularExpression('/(?<![\d.,])' . preg_quote(number_format((float)$n, $d, $dec, ''), '/') . '(?!\d)/', $part, $file);
            }
            self::assertStringContainsString("$stage {$r['stage']}, {$r['landlord_share_pct']} %", $part, $file);
            self::assertStringContainsString("$stage {$old[0]}, {$old[1]} %", $part, $file);
            $catalog = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true)['co2split']['check']['bill_days'];
            self::assertStringContainsString(explode('{days}', $catalog)[0] . '…', $part, "$file: Wortlaut der Karte");
        }
    }

    /** @param array<string,mixed> $extra zweiter Gaszähler mit 90 m³ im Jahr 2025 */
    private function secondMeter(array $extra): string
    {
        $id = (string)$this->meters->create('gas', ['name' => 'Zweiter Zähler', 'installed_on' => '2025-01-01'] + $extra)['id'];
        $rows = $this->store->read('gas/readings.json', []);
        foreach (['2025-01-01' => 0.0, '2025-05-01' => 30.0, '2026-01-01' => 90.0] as $d => $c) {
            $rows[] = ['id' => "z_$d", 'meter_id' => $id, 'date' => $d, 'counter' => $c, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write('gas/readings.json', $rows);
        return $id;
    }
}
