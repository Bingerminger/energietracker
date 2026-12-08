<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\TemperatureService;
use Energietracker\Services\WeatherService;
use Energietracker\Tests\Support\FakeOpenMeteo;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket C4b) — das Archiv in Jahresstücken, der Nachtrag des Klimanormals über Jahressummen.
 *
 * Bis v3.13 holte der Abgleich ab der ersten Lücke alles bis zum Ende in einer Anfrage (bei sechs Jahren rund 150
 * gewichtete Abrufe) und nach einem Fehler beim nächsten Mal wieder alles. Jetzt fragt er je Kalenderjahr höchstens ein
 * Stück, nur für die Tage, die es brauchen, und schreibt nach dem letzten Abruf alles Gelungene; der nächste Abgleich
 * macht beim nächsten Stück weiter. Ein Tag, der erst später ohne Einstrahlung kommt (CSV), bekommt sie mit einem
 * Abruf nur für sich. Das Normal aus Jahresstücken ist byte-gleich zum Abruf am Stück.
 *
 * Ohne Netz (FakeOpenMeteo, Werte je Tag), feste Tage und eine eingestellte Uhr, Zeitzone Europe/Berlin.
 */
#[CoversClass(TemperatureService::class)]
#[CoversClass(ClimateNormalService::class)]
final class WeatherChunksTest extends ServiceTestCase
{
    private string $tzBefore = '';
    private string|false $envBefore = false;
    private int $now = 0;
    private FakeOpenMeteo $fake;
    private ClimateNormalService $climate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tzBefore = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        $this->envBefore = getenv(WeatherService::ENV);
        putenv(WeatherService::ENV);
        $this->now = (int)strtotime('2026-11-20 10:00:00');
        $this->fake = new FakeOpenMeteo($this->now);
        $this->climate = new ClimateNormalService($this->store, $this->settings);
        $this->settings->set(['latitude' => 51.34, 'longitude' => 12.37]);
    }

    protected function tearDown(): void
    {
        putenv($this->envBefore === false ? WeatherService::ENV : WeatherService::ENV . '=' . $this->envBefore);
        date_default_timezone_set($this->tzBefore);
        parent::tearDown();
    }

    private function service(): TemperatureService
    {
        return new TemperatureService($this->store, $this->settings, new WeatherService($this->fake->transport(), fn(): int => $this->now),
            $this->climate, $this->i18n, fn(): int => $this->now);
    }

    private function at(string $time): void
    {
        $this->now = (int)strtotime($time);
        $this->fake->now = $this->now;
    }

    private function readingsFrom(string $date): void
    {
        $meterId = $this->setMeterDevices('gas', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => $date,
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $this->setReadings('gas', $meterId, [
            ['date' => $date, 'counter' => 0.0, 'device_id' => 'd1'],
            ['date' => '2026-11-01', 'counter' => 9000.0, 'device_id' => 'd1'],
        ]);
    }

    /** Bestand wie vor v3.13.0: gemessene Tage ohne Einstrahlung, von bis. */
    private function oldTemperatures(string $from, string $to): void
    {
        $t = [];
        foreach (FakeOpenMeteo::days($from, $to) as $d) {
            $t[$d] = ['avg' => FakeOpenMeteo::mean($d), 'min' => FakeOpenMeteo::mean($d) - 4, 'max' => FakeOpenMeteo::mean($d) + 5, 'source' => 'archive'];
        }
        $this->store->write('temperatures.json', $t);
    }

    /** Ein vollständiges Normal (mit Einstrahlung und Trend), damit der Abgleich nur das Archiv fragt. */
    private function completeNormal(): void
    {
        [$means, $rad] = self::thirtyYears();
        $this->climate->save(ClimateNormalService::compute($means, 51.34, 12.37, ClimateNormalService::period(), $rad));
    }

    /** @return array{0:array<string,float>,1:array<string,float>} Tagesmittel und Einstrahlung der Referenzperiode */
    private static function thirtyYears(): array
    {
        $p = ClimateNormalService::period();
        $means = []; $rad = [];
        foreach (FakeOpenMeteo::days($p['from'], $p['to']) as $d) {
            $means[$d] = FakeOpenMeteo::mean($d);
            $r = WeatherService::radiation(FakeOpenMeteo::radMj($d));
            if ($r !== null) $rad[$d] = $r;
        }
        return [$means, $rad];
    }

    /** @param list<array{0:string,1:string}> $ranges */
    private static function assertYearlyAndContiguous(array $ranges, string $from, string $to): void
    {
        self::assertNotSame([], $ranges);
        self::assertSame($from, $ranges[0][0]);
        self::assertSame($to, $ranges[count($ranges) - 1][1]);
        foreach ($ranges as $i => [$a, $b]) {
            self::assertSame(substr($a, 0, 4), substr($b, 0, 4), "$a..$b: höchstens ein Kalenderjahr");
            if ($i > 0) self::assertSame(date('Y-m-d', (int)strtotime($ranges[$i - 1][1] . ' +1 day')), $a, 'lückenlos');
        }
    }

    // ── Archiv ──────────────────────────────────────────────────────────

    public function testABackfillOfSeveralYearsAsksInYearlyChunksOnly(): void
    {
        $this->readingsFrom('2020-07-23');
        $this->oldTemperatures('2020-07-23', '2026-11-13');
        $this->completeNormal();
        $r = $this->service()->syncOpenMeteo();
        $ranges = $this->fake->ranges('archive');
        self::assertYearlyAndContiguous($ranges, '2020-07-23', '2026-11-14');
        self::assertCount(7, $ranges, '2020 bis 2026: sieben Stücke statt eines über sechs Jahre');
        self::assertSame('2020-07-23..2026-11-14', $r['archive_range']);
        $all = $this->service()->all();
        self::assertSame(round(FakeOpenMeteo::radMj('2023-06-30') / 3.6, 3), $all['2023-06-30']['rad']);
        self::assertSame(FakeOpenMeteo::mean('2023-06-30'), $all['2023-06-30']['avg'], 'Temperatur bleibt (Lektion 36)');
        self::assertSame(['from' => '2020-07-23', 'to' => '2026-11-14'], $this->service()->meta()['radiation_checked']);

        // der nächste Abgleich (einen Tag später) fragt nur die neuen Tage
        $this->at('2026-11-21 10:00');
        $this->fake->calls = [];
        $this->service()->syncOpenMeteo(null, null, false, true);
        self::assertSame([['2026-11-15', '2026-11-15']], $this->fake->ranges('archive'), 'nur der neue Tag (bisher Vorhersage)');
    }

    public function testA429InTheSecondChunkKeepsTheFirstAndTheNextSyncContinuesThere(): void
    {
        $this->readingsFrom('2020-07-23');
        $this->oldTemperatures('2020-07-23', '2026-11-13');
        $this->completeNormal();
        $this->climate->save(['hdd' => []] + (array)$this->climate->get());   // Raster fehlt: das Normal würde neu geholt
        $this->fake->rules[] = static fn(string $url, array $q): ?array => FakeOpenMeteo::kind($url) === 'archive' && $q['start_date'] === '2021-01-01'
            ? FakeOpenMeteo::tooMany(['Retry-After: 600']) : null;
        $svc = $this->service();
        $r = $svc->syncOpenMeteo();
        self::assertSame([['2020-07-23', '2020-12-31'], ['2021-01-01', '2021-12-31']], $this->fake->ranges('archive'), 'nach dem 429 kein Stück mehr');
        self::assertSame([], $this->fake->ranges('means'), 'nach 429 vom Archiv auch kein Klimanormal (derselbe Dienst)');
        self::assertCount(1, array_filter($this->fake->calls, fn($u) => FakeOpenMeteo::kind($u) === 'forecast'), 'die Vorhersage schon');
        self::assertSame(WeatherService::RATE_LIMITED, $r['archive_error_code']);
        self::assertSame(WeatherService::RATE_LIMITED, $r['climate_normal']['error_code']);
        self::assertSame('2026-11-20T10:10:00+01:00', $r['retry_at']);
        $all = $svc->all();
        self::assertArrayHasKey('rad', $all['2020-12-31'], 'das erste Stück bleibt');
        self::assertArrayNotHasKey('rad', $all['2021-01-01']);
        self::assertSame(['from' => '2020-07-23', 'to' => '2020-12-31'], $svc->meta()['radiation_checked']);

        // nach retry_at beim nächsten Stück weiter, nicht von vorn
        $this->at('2026-11-20 10:10');
        $this->fake->rules = [];
        $this->fake->calls = [];
        $svc->syncOpenMeteo(null, null, false, true);
        $ranges = $this->fake->ranges('archive');
        self::assertYearlyAndContiguous($ranges, '2021-01-01', '2026-11-14');
        self::assertSame(['from' => '2020-07-23', 'to' => '2026-11-14'], $svc->meta()['radiation_checked']);
        self::assertSame('2026-11-20', $svc->meta()['last_sync_date']);
    }

    public function testANetworkErrorStopsTheChunksAndTheSyncKeepsWhatItGot(): void
    {
        $this->readingsFrom('2022-01-01');
        $this->oldTemperatures('2022-01-01', '2026-11-13');
        $this->completeNormal();
        $this->fake->rules[] = static fn(string $url, array $q): ?array => FakeOpenMeteo::kind($url) === 'archive' && $q['start_date'] === '2024-01-01'
            ? FakeOpenMeteo::offline() : null;
        $svc = $this->service();
        $r = $svc->syncOpenMeteo();
        self::assertSame([['2022-01-01', '2022-12-31'], ['2023-01-01', '2023-12-31'], ['2024-01-01', '2024-12-31']], $this->fake->ranges('archive'));
        self::assertSame('network', $r['archive_error_code']);
        self::assertSame(730, $r['radiation_rows'], '2022 und 2023 bekamen ihre Einstrahlung');
        self::assertNull($svc->meta()['last_sync_date']);
    }

    /**
     * Ein Stück, für das das Archiv keinen Tag hat (noDays), hält die übrigen nicht auf: Im Abruf am Stück fehlten solche
     * Tage einfach. Ein Fehler ist es erst, wenn kein Stück einen Tag bringt (wie bisher `noDays`).
     */
    public function testAChunkWithoutDaysDoesNotStopTheOthers(): void
    {
        $this->readingsFrom('2022-01-01');
        $this->completeNormal();
        $svc = $this->service();
        $svc->syncOpenMeteo();
        // drei Tage fehlen im Bestand und im Archiv
        $all = $svc->all();
        foreach (['2022-05-10', '2022-05-11', '2022-05-12'] as $d) { unset($all[$d]); $this->fake->noDay[$d] = true; }
        $this->store->write('temperatures.json', $all);
        $this->at('2026-11-21 10:00');
        $this->fake->calls = [];
        $r = $svc->syncOpenMeteo(null, null, false, true);
        self::assertSame([['2022-05-10', '2022-05-12'], ['2026-11-15', '2026-11-15']], $this->fake->ranges('archive'));
        self::assertNull($r['archive_error_code'], 'kein Fehler, solange ein anderes Stück Tage bringt');
        self::assertSame('archive', $svc->all()['2026-11-15']['source'], 'das spätere Stück kam');
        self::assertSame('2026-11-21', $svc->meta()['last_sync_date']);
        // bringt kein Stück einen Tag, meldet der Abgleich wie bisher noDays
        $this->fake->noDay['2026-11-16'] = true;
        $this->at('2026-11-22 10:00');
        $this->fake->calls = [];
        $r = $svc->syncOpenMeteo(null, null, false, true);
        self::assertSame([['2022-05-10', '2022-05-12'], ['2026-11-16', '2026-11-16']], $this->fake->ranges('archive'));
        self::assertSame('noDays', $r['archive_error_code']);
    }

    public function testAtMostTwentyChunksPerSyncAndTheRestFollows(): void
    {
        $this->readingsFrom('2001-01-01');
        $this->oldTemperatures('2001-01-01', '2026-11-13');
        $this->completeNormal();
        $svc = $this->service();
        $svc->syncOpenMeteo();
        $first = $this->fake->ranges('archive');
        self::assertCount(TemperatureService::CHUNKS_PER_SYNC, $first, 'höchstens 20 Stücke je Abgleich');
        self::assertYearlyAndContiguous($first, '2001-01-01', '2020-12-31');
        self::assertSame('2026-11-20', $svc->meta()['last_sync_date'], 'kein Fehler: der Rest kommt beim nächsten Abgleich');
        $this->at('2026-11-21 10:00');
        $this->fake->calls = [];
        $svc->syncOpenMeteo(null, null, false, true);
        self::assertYearlyAndContiguous($this->fake->ranges('archive'), '2021-01-01', '2026-11-15');
        // „neu laden“ ist ein ausdrücklicher Wunsch: der ganze Zeitraum, ohne Grenze
        $this->fake->calls = [];
        $svc->syncOpenMeteo(null, null, true);
        self::assertYearlyAndContiguous($this->fake->ranges('archive'), '2001-01-01', '2026-11-15');
        self::assertCount(26, $this->fake->ranges('archive'));
    }

    public function testADayAddedByCsvInAnAskedRangeGetsItsRadiationWithOneSmallRequest(): void
    {
        $this->readingsFrom('2021-01-01');
        $this->completeNormal();
        $svc = $this->service();
        $svc->syncOpenMeteo();
        self::assertSame(['from' => '2021-01-01', 'to' => '2026-11-14'], $svc->meta()['radiation_checked']);
        // der Tag wird gelöscht und per CSV neu erfasst: gemessen, ohne Einstrahlung, mitten im schon gefragten Zeitraum
        $svc->delete('2023-02-14');
        $svc->importCsv("14.02.2023;1,5;-2,0;4,0\n");
        self::assertArrayNotHasKey('rad', $svc->all()['2023-02-14']);

        $this->at('2026-11-21 10:00');
        $this->fake->calls = [];
        $r = $svc->syncOpenMeteo(null, null, false, true);
        self::assertSame([['2023-02-14', '2023-02-14'], ['2026-11-15', '2026-11-15']], $this->fake->ranges('archive'),
            'ein Abruf nur für den Tag, der schon gefragte Zeitraum nicht noch einmal');
        $day = $svc->all()['2023-02-14'];
        self::assertSame(round(FakeOpenMeteo::radMj('2023-02-14') / 3.6, 3), $day['rad'], 'die Einstrahlung kommt');
        // JSON schreibt 4.0 als 4 (Lektion 90): verglichen wird der Inhalt
        self::assertEquals(['avg' => 1.5, 'min' => -2.0, 'max' => 4.0, 'source' => 'csv'], array_diff_key($day, ['rad' => 1]), 'die Werte der CSV bleiben');
        self::assertSame(1, $r['radiation_rows']);
        self::assertArrayNotHasKey('radiation_missing', $svc->meta());
    }

    public function testADayWithoutRadiationInTheArchiveIsNotAskedAgain(): void
    {
        $this->readingsFrom('2024-01-01');
        $this->completeNormal();
        $this->fake->noRad['2024-05-10'] = true;
        $this->fake->noRad['2024-05-11'] = true;
        $svc = $this->service();
        $svc->syncOpenMeteo();
        self::assertSame([['2024-05-10', '2024-05-11']], $svc->meta()['radiation_missing'], 'gefragt, ohne Einstrahlung');
        $this->at('2026-11-21 10:00');
        $this->fake->calls = [];
        $svc->syncOpenMeteo(null, null, false, true);
        self::assertSame([['2026-11-15', '2026-11-15']], $this->fake->ranges('archive'), 'nicht bei jedem Abgleich wieder');
        self::assertSame([['2024-05-10', '2024-05-11']], $svc->meta()['radiation_missing'], 'bleibt gemerkt');
    }

    /** Ein Stand von v3.13 kennt `radiation_missing` nicht: Tage ohne Einstrahlung im Zeitraum werden einmal gefragt. */
    public function testAStateFromVersion313AsksItsDaysWithoutRadiationOnce(): void
    {
        $this->readingsFrom('2024-01-01');
        $this->completeNormal();
        $svc = $this->service();
        $svc->syncOpenMeteo();
        $all = $svc->all();
        unset($all['2025-03-03']['rad'], $all['2025-03-04']['rad']);
        $this->store->write('temperatures.json', $all);
        $meta = $svc->meta();
        $this->store->write(TemperatureService::META_FILE, array_diff_key($meta, ['rate_limited' => 1, 'retry_at' => 1]));
        $this->at('2026-11-21 10:00');
        $this->fake->calls = [];
        $svc->syncOpenMeteo();
        self::assertSame([['2025-03-03', '2025-03-04'], ['2026-11-15', '2026-11-15']], $this->fake->ranges('archive'));
        self::assertArrayHasKey('rad', $svc->all()['2025-03-04']);
    }

    /**
     * Die Schreibsperre hält nie über einen Abruf (Regel aus v3.4.0), auch über alle Stücke: Archiv in Jahresstücken und
     * Nachtrag des Normals werden ganz abgerufen, erst dann wird gesperrt und geschrieben.
     */
    public function testTheWriteLockNeverHoldsOverAnyChunk(): void
    {
        $this->readingsFrom('2020-07-23');
        $this->oldTemperatures('2020-07-23', '2026-11-13');
        [$means, $rad] = self::thirtyYears();
        $old = ClimateNormalService::compute($means, 51.34, 12.37, ClimateNormalService::period(), $rad);
        unset($old['rad_month_trend']);
        $this->climate->save($old);
        $log = [];
        $this->fake->rules[] = function (string $url) use (&$log): ?array { $log[] = 'fetch:' . FakeOpenMeteo::kind($url); return null; };
        $this->store->setWriteGuard(function () use (&$log): void { $log[] = 'lock'; });
        $this->service()->syncOpenMeteo();
        $this->store->setWriteGuard(null);
        $first = array_search('lock', $log, true);
        self::assertNotFalse($first, 'geschrieben wird');
        $before = array_count_values(array_slice($log, 0, (int)$first));
        self::assertSame(7, $before['fetch:archive'] ?? 0, 'alle sieben Stücke des Archivs vor der Sperre');
        self::assertSame(TemperatureService::CHUNKS_PER_SYNC - 7, $before['fetch:means'] ?? 0, 'alle Jahre des Nachtrags vor der Sperre');
        self::assertSame(1, $before['fetch:forecast'] ?? 0);
        self::assertSame([], array_filter(array_slice($log, (int)$first), fn($e) => str_starts_with($e, 'fetch')), 'kein Abruf, sobald gesperrt ist');
    }

    // ── Klimanormal ─────────────────────────────────────────────────────

    /**
     * Das Normal aus Jahressummen (gespeichert als JSON, wie in `weather_sync.json`) ist byte-gleich zum Abruf am Stück:
     * mit Nachkommastellen wie bei Open-Meteo, Schaltjahren, einem Monat mit einem und einem mit zwei fehlenden Tagen und
     * einem Jahr ohne Einstrahlung.
     */
    public function testTheNormalFromYearlySumsIsByteEqualToTheOnePieceResult(): void
    {
        [$means, $rad] = self::thirtyYears();
        $y0 = (int)substr(array_key_first($means), 0, 4);
        unset($means[($y0 + 3) . '-03-15'], $rad[($y0 + 5) . '-04-10'], $rad[($y0 + 5) . '-04-11']);
        foreach (array_keys($rad) as $d) if (str_starts_with($d, (string)($y0 + 7))) unset($rad[$d]);
        $old = ClimateNormalService::compute($means, 51.34, 12.37, ClimateNormalService::period(), []);
        unset($old['rad_month'], $old['rad_sd'], $old['rad_year_sd'], $old['rad_years'], $old['rad_month_trend'],
            $old['rad_trend_factor'], $old['rad_trend_method'], $old['temp_trend'], $old['temp_trend_years'], $old['temp_trend_method']);

        $whole = ClimateNormalService::withRadiation($old, $rad, $means);
        $years = [];
        foreach (array_unique(array_map(fn($d) => substr($d, 0, 4), array_keys($means))) as $y) {
            $inYear = fn(array $a): array => array_filter($a, fn($d) => str_starts_with((string)$d, $y), ARRAY_FILTER_USE_KEY);
            $years += ClimateNormalService::yearSums($inYear($means), $inYear($rad));
        }
        $years = json_decode((string)json_encode($years), true);   // wie aus weather_sync.json gelesen
        $chunks = ClimateNormalService::withYearSums($old, $years);
        $norm = fn(array $n): string => (string)json_encode(array_diff_key($n, ['rad_fetched_at' => 1]), JSON_PRETTY_PRINT);
        self::assertSame($norm($whole), $norm($chunks));
        self::assertNotNull($chunks['rad_month_trend'], 'mit Trend der Einstrahlung');
        self::assertNotNull($chunks['temp_trend'], 'mit Trend der Temperatur');
        // fehlt nur der Trend und bringen die Stücke keine Einstrahlung, bleibt die vorhandene (wie withRadiation)
        $withRad = ['rad_month' => array_fill(0, 12, 50.0), 'rad_month_trend' => array_fill(0, 12, 51.0)] + $old;
        $noRad = array_map(fn($s) => ['r_sum' => [], 'r_n' => []] + $s, $years);
        self::assertSame($norm(ClimateNormalService::withRadiation($withRad, [], $means)), $norm(ClimateNormalService::withYearSums($withRad, $noRad)));
    }

    /** Über den Abgleich: dreißig Jahre in Stücken über mehrere Abgleiche, das Ergebnis wie am Stück; Gradtage unverändert. */
    public function testTheBackfillThroughTheSyncEqualsTheOnePieceResultAndKeepsTheDegreeDays(): void
    {
        $this->readingsFrom('2026-10-01');
        [$means, $rad] = self::thirtyYears();
        $old = ClimateNormalService::compute($means, 51.34, 12.37, ClimateNormalService::period(), $rad);
        unset($old['rad_month'], $old['rad_sd'], $old['rad_year_sd'], $old['rad_years'], $old['rad_month_trend'],
            $old['rad_trend_factor'], $old['rad_trend_method']);
        $old['hdd']['15.0']['mean'][0] = 123.4;   // erkennbar: bleibt
        $this->climate->save($old);
        $svc = $this->service();
        $statuses = [];
        for ($i = 0; $i < 4 && end($statuses) !== 'fetched'; $i++) {
            $this->at(sprintf('2026-11-%02d 10:00', 20 + $i));
            $r = $svc->syncOpenMeteo(null, null, false, true);
            $statuses[] = $r['climate_normal']['status'];
            if ($r['climate_normal']['status'] === 'in_progress') {
                self::assertSame(ClimateNormalService::YEARS, $r['climate_normal']['years_total']);
                self::assertArrayHasKey('climate_normal_progress', $svc->meta());
            }
        }
        self::assertSame(['in_progress', 'fetched'], $statuses, 'verteilt über zwei Abgleiche (20 Stücke je Abgleich)');
        $p = ClimateNormalService::period();
        self::assertYearlyAndContiguous($this->fake->ranges('means'), $p['from'], $p['to']);
        self::assertCount(ClimateNormalService::YEARS, $this->fake->ranges('means'));
        $norm = fn(?array $n): string => (string)json_encode(array_diff_key((array)$n, ['rad_fetched_at' => 1]), JSON_PRETTY_PRINT);
        self::assertSame($norm(ClimateNormalService::withRadiation($old, $rad, $means)), $norm($this->climate->get()), 'byte-gleich zum Abruf am Stück');
        self::assertSame(123.4, $this->climate->get()['hdd']['15.0']['mean'][0], 'Heizgradtage unverändert');
        self::assertArrayNotHasKey('climate_normal_progress', $svc->meta(), 'nach dem letzten Jahr kein Fortschritt mehr');
        self::assertTrue($this->climate->hasRadiation());
    }

    public function testTheBackfillKeepsItsProgressAfterA429AndStartsAgainAfterAMove(): void
    {
        $this->readingsFrom('2026-10-01');
        [$means, $rad] = self::thirtyYears();
        $old = ClimateNormalService::compute($means, 51.34, 12.37, ClimateNormalService::period(), $rad);
        unset($old['rad_month_trend']);
        $this->climate->save($old);
        $p = ClimateNormalService::period();
        $y0 = (int)substr($p['from'], 0, 4);
        $this->fake->rules[] = static fn(string $url, array $q): ?array => FakeOpenMeteo::kind($url) === 'means' && $q['start_date'] === ($y0 + 5) . '-01-01'
            ? FakeOpenMeteo::tooMany() : null;
        $svc = $this->service();
        $r = $svc->syncOpenMeteo();
        self::assertSame('failed', $r['climate_normal']['status']);
        self::assertSame(5, $r['climate_normal']['years_done'], 'fünf Jahre gesammelt');
        self::assertCount(5, $svc->meta()['climate_normal_progress']['years']);
        self::assertTrue($svc->meta()['rate_limited']);

        $this->at('2026-11-20 11:00');
        $this->fake->rules = [];
        $this->fake->calls = [];
        $svc->syncOpenMeteo();
        self::assertSame([($y0 + 5) . '-01-01', ($y0 + 5) . '-12-31'], $this->fake->ranges('means')[0], 'weiter beim sechsten Jahr');

        // ein Umzug: das Normal ist veraltet und kommt neu, in einem Abruf über dreißig Jahre
        $this->settings->set(['latitude' => 48.21, 'longitude' => 16.37]);
        $this->fake->calls = [];
        $r = $svc->syncOpenMeteo();
        self::assertSame([[$p['from'], $p['to']]], $this->fake->ranges('means'), 'ein neues Normal bleibt ein Abruf');
        self::assertSame('fetched', $r['climate_normal']['status']);
        self::assertArrayNotHasKey('radiation_only', $r['climate_normal']);
        self::assertArrayNotHasKey('climate_normal_progress', $svc->meta());
    }

    /** Ein Jahr ohne Tage (noDays) trägt nichts bei, wie im Abruf am Stück; der Nachtrag läuft weiter. */
    public function testAYearWithoutDaysCountsLikeInTheOnePieceRequest(): void
    {
        $this->readingsFrom('2026-10-01');
        [$means, $rad] = self::thirtyYears();
        $old = ClimateNormalService::compute($means, 51.34, 12.37, ClimateNormalService::period(), $rad);
        unset($old['rad_month_trend']);
        $this->climate->save($old);
        $gap = (int)substr(ClimateNormalService::period()['from'], 0, 4) + 2;
        foreach (FakeOpenMeteo::days("$gap-01-01", "$gap-12-31") as $d) { $this->fake->noDay[$d] = true; unset($means[$d], $rad[$d]); }
        $svc = $this->service();
        for ($i = 0, $r = []; $i < 3 && ($r['climate_normal']['status'] ?? null) !== 'fetched'; $i++) $r = $svc->syncOpenMeteo();
        self::assertSame('fetched', $r['climate_normal']['status'], json_encode($r['climate_normal']));
        $norm = fn(?array $n): string => (string)json_encode(array_diff_key((array)$n, ['rad_fetched_at' => 1]));
        self::assertSame($norm(ClimateNormalService::withRadiation($old, $rad, $means)), $norm($this->climate->get()));
    }

    /** Ein Fortschritt gilt nur für denselben Ort und dieselbe Periode, sonst beginnt der Nachtrag von vorn. */
    public function testTheProgressOfAnotherPlaceIsNotUsed(): void
    {
        $this->readingsFrom('2026-10-01');
        [$means, $rad] = self::thirtyYears();
        $old = ClimateNormalService::compute($means, 51.34, 12.37, ClimateNormalService::period(), $rad);
        unset($old['rad_month_trend']);
        $this->climate->save($old);
        $p = ClimateNormalService::period();
        $y0 = (int)substr($p['from'], 0, 4);
        $years = [];
        for ($y = $y0; $y < $y0 + 10; $y++) $years[$y] = ClimateNormalService::EMPTY_YEAR;
        foreach ([['latitude' => 48.21, 'longitude' => 12.37, 'period' => $p], ['latitude' => 51.34, 'longitude' => 16.37, 'period' => $p],
                  ['latitude' => 51.34, 'longitude' => 12.37, 'period' => ['from' => '1995-01-01', 'to' => '2024-12-31']]] as $other) {
            $this->store->write(TemperatureService::META_FILE, ['climate_normal_progress' => $other + ['years' => $years]]);
            $this->fake->calls = [];
            $this->service()->syncOpenMeteo();
            self::assertSame(["$y0-01-01", "$y0-12-31"], $this->fake->ranges('means')[0] ?? null, json_encode(array_diff_key($other, ['period' => 1])));
        }
        // derselbe Ort, dieselbe Periode: weiter beim elften Jahr
        $this->store->write(TemperatureService::META_FILE, ['climate_normal_progress' => ['latitude' => 51.34, 'longitude' => 12.37, 'period' => $p, 'years' => $years]]);
        $this->fake->calls = [];
        $this->service()->syncOpenMeteo();
        self::assertSame([($y0 + 10) . '-01-01', ($y0 + 10) . '-12-31'], $this->fake->ranges('means')[0] ?? null);
    }

    public function testArchiveChunksMergeCloseDaysAndSplitAtTheNewYear(): void
    {
        self::assertSame([], TemperatureService::archiveChunks([]));
        self::assertSame([['2025-12-20', '2025-12-31'], ['2026-01-01', '2026-01-03']],
            TemperatureService::archiveChunks(['2025-12-20', '2025-12-28', '2026-01-03']), '14 Tage Abstand: ein Lauf, geteilt am Jahreswechsel');
        self::assertSame([['2025-03-01', '2025-03-01'], ['2025-03-16', '2025-03-16']],
            TemperatureService::archiveChunks(['2025-03-01', '2025-03-16']), '15 Tage Abstand: zwei Abrufe');
        self::assertSame([['2025-03-01', '2025-03-15']], TemperatureService::archiveChunks(['2025-03-01', '2025-03-15']));
        self::assertSame([['2025-03-29', '2025-04-02']], TemperatureService::archiveChunks(['2025-03-29', '2025-04-02']), 'über die Zeitumstellung');
    }
}
