<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\DemoService;
use Energietracker\Services\I18nService;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket C5, E15) — Die Beispieldaten bringen ein Klimanormal mit (`demo-data/climate_normal.json`):
 * dreißig Jahre Tagesmittel und Einstrahlung von Open-Meteo für Leipzig (1996–2025, CC BY 4.0), einmal von Hand
 * geholt und mit ClimateNormalService::compute gerechnet. Ohne es holte der erste Wetterabgleich jeder frischen
 * Demo-, Test- oder Farm-Instanz die dreißig Jahre selbst (rund 780 gewichtete Abrufe an Open-Meteo).
 *
 * - „Mit Beispieldaten ausprobieren“ (DemoService::import) übernimmt es, kein neuer Topf im Backup.
 * - Ein Normal für denselben Ort, das mindestens so neu ist, bleibt; sonst kommt das der Beispieldaten.
 * - Die Kopie von demo-data/ als Datenverzeichnis (Tests, Farm) liest es unverändert.
 *
 * Jahre fest (2026 als Jahr der Referenzperiode), nie vom heutigen Tag abhängig.
 */
#[CoversClass(DemoService::class)]
final class DemoClimateNormalTest extends TestCase
{
    private const TODAY = '2026-05-31';
    private string $dir;
    private JsonStore $store;
    private I18nService $i18n;

    protected function setUp(): void
    {
        $base = realpath(sys_get_temp_dir()) ?: sys_get_temp_dir();
        $this->dir = $base . '/et_demo_normal_' . uniqid();
        mkdir($this->dir, 0777, true);
        $this->store = new JsonStore($this->dir);
        $this->i18n = new I18nService(self::root() . '/public/locales', new SettingsService($this->store));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private function demo(): DemoService
    {
        return new DemoService($this->store, new BackupService($this->store, $this->i18n), $this->i18n);
    }

    private function climate(): ClimateNormalService
    {
        return new ClimateNormalService($this->store, new SettingsService($this->store));
    }

    /** @return array<string,mixed> */
    private static function sample(): array
    {
        $n = json_decode((string)file_get_contents(self::root() . '/demo-data/climate_normal.json'), true);
        self::assertIsArray($n, 'demo-data/climate_normal.json lesbar');
        return $n;
    }

    public function testTheSampleNormalCoversThirtyFullYearsWithRadiation(): void
    {
        $n = self::sample();
        self::assertSame(ClimateNormalService::period(2026), $n['period'], 'Referenzperiode 1996 bis 2025');
        self::assertSame(10958, $n['days'], 'jeder Tag der dreißig Jahre');
        self::assertSame([51.34, 12.37], [$n['latitude'], $n['longitude']], 'Leipzig, auf rund 1 km gerundet wie jeder Abruf');
        for ($b = ClimateNormalService::BASE_MIN; $b <= ClimateNormalService::BASE_MAX + 1e-9; $b += ClimateNormalService::BASE_STEP) {
            $k = number_format($b, 1, '.', '');
            self::assertSame(30, $n['hdd'][$k]['years'] ?? null, "Heizgrenze $k: dreißig volle Jahre");
            self::assertCount(12, $n['hdd'][$k]['mean'], $k);
        }
        self::assertCount(12, $n['rad_month'], 'Einstrahlung je Monat');
        self::assertSame(30, $n['rad_years']);
        self::assertCount(12, $n['rad_month_trend'], 'Trend der Einstrahlung');
        self::assertIsFloat($n['temp_trend'], 'Trend der Temperatur');
        self::assertCount(366, $n['doy_avg']);
        // die Rechnung der App liest es so, wie ein Abgleich es geschrieben hätte
        $store = new JsonStore(self::root() . '/demo-data');
        $c = new ClimateNormalService($store, new SettingsService($store));
        self::assertFalse($c->isStale(51.34, 12.37, 2026), 'im Jahr 2026 aktuell, kein Abruf');
        self::assertFalse($c->lacksOnlyRadiation(51.34, 12.37, 2026), 'keine Nachlieferung der Einstrahlung');
        self::assertTrue($c->hasRadiation());
        self::assertTrue($c->hasRadiationTrend());
        self::assertTrue($c->isStale(51.34, 12.37, 2027), 'ClimateNormalService::outdated gilt weiter: 2027 veraltet, jährlich erneuern');
        // Plausibel für Leipzig: Januar bei Heizgrenze 15 °C rund 430 Heizgradtage, Einstrahlung rund 1.100 kWh/m² im Jahr
        self::assertEqualsWithDelta(430.0, $c->hddForMonth(1, 15.0)['mean'], 30.0);
        self::assertEqualsWithDelta(1120.0, array_sum($n['rad_month']), 120.0);
    }

    /**
     * Die README der Beispieldaten sagt: Die erfundenen Temperaturen sind kälter als das Normal, witterungsbereinigt
     * liegt die Heizung deshalb unter dem gemessenen Verbrauch. Jedes volle Jahr hat mehr Heizgradtage als das Normal.
     */
    public function testTheInventedTemperaturesAreColderThanTheNormal(): void
    {
        $temps = json_decode((string)file_get_contents(self::root() . '/demo-data/temperatures.json'), true);
        $hdd = []; $days = [];
        foreach ($temps as $d => $t) {
            $y = (int)substr((string)$d, 0, 4);
            $hdd[$y] = ($hdd[$y] ?? 0.0) + max(0.0, 15.0 - (float)$t['avg']);
            $days[$y] = ($days[$y] ?? 0) + 1;
        }
        $normal = array_sum(self::sample()['hdd']['15.0']['mean']);
        $full = array_keys(array_filter($days, fn(int $n, int $y) => $n === (int)date('L', mktime(0, 0, 0, 1, 1, $y)) + 365, ARRAY_FILTER_USE_BOTH));
        self::assertSame([2023, 2024, 2025], $full, 'volle Jahre der Beispieltemperaturen');
        foreach ($full as $y) self::assertGreaterThan($normal, $hdd[$y], "$y kälter als das Normal (Heizgrenze 15 °C)");
    }

    public function testEveryHouseholdLiesWhereTheSampleNormalWasFetched(): void
    {
        $tmp = new JsonStore($this->dir);
        $tmp->write(ClimateNormalService::FILE, self::sample());
        $c = new ClimateNormalService($tmp, new SettingsService($tmp));
        $files = ['demo-data/settings.json' => null, 'demo-data/energietracker-demo-backup.json' => 'settings'];
        foreach (SettingsService::PERSONAS as $p) if ($p !== 'showcase') $files["demo-data/personas/$p.json"] = 'settings';
        foreach ($files as $rel => $key) {
            $d = json_decode((string)file_get_contents(self::root() . "/$rel"), true);
            $s = $key === null ? $d : $d[$key];
            self::assertFalse($c->isStale(round((float)$s['latitude'], 2), round((float)$s['longitude'], 2), 2026), "$rel: Ort des Normals");
        }
    }

    public function testImportBringsTheNormalForEveryHousehold(): void
    {
        foreach (SettingsService::PERSONAS as $p) {
            $this->store->delete(ClimateNormalService::FILE);
            $this->demo()->import(true, self::TODAY, $p === 'showcase' ? null : $p);
            self::assertSame(self::sample(), $this->climate()->get(), "$p: das Normal der Beispieldaten");
            self::assertFalse($this->climate()->isStale(51.34, 12.37, 2026), "$p: kein Abruf der dreißig Jahre");
        }
    }

    public function testANormalAsNewForThePlaceStaysAndAnyOtherIsReplaced(): void
    {
        $sample = self::sample();
        // dasselbe Normal ein Jahr neuer (1997–2026): bleibt
        $newer = ['period' => ['from' => '1997-01-01', 'to' => '2026-12-31'], 'fetched_at' => '2027-01-05T08:00:00+01:00'] + $sample;
        $this->store->write(ClimateNormalService::FILE, $newer);
        $this->demo()->import(true, self::TODAY);
        self::assertSame($newer['period'], $this->climate()->get()['period'] ?? null, 'neueres Normal am selben Ort bleibt');

        // anderer Ort (Wien): das der Beispieldaten
        $this->store->write(ClimateNormalService::FILE, ['latitude' => 48.21, 'longitude' => 16.37] + $sample);
        $this->demo()->import(true, self::TODAY);
        self::assertSame($sample, $this->climate()->get(), 'Normal eines anderen Orts ersetzt');

        // älter (1995–2024): das der Beispieldaten
        $this->store->write(ClimateNormalService::FILE, ['period' => ['from' => '1995-01-01', 'to' => '2024-12-31']] + $sample);
        $this->demo()->import(true, self::TODAY);
        self::assertSame($sample['period'], $this->climate()->get()['period'] ?? null, 'älteres Normal ersetzt');

        // von vor v3.13.0 (ohne Einstrahlung samt Trend): das der Beispieldaten
        $old = $sample;
        unset($old[ClimateNormalService::RAD_MARKER]);
        $this->store->write(ClimateNormalService::FILE, $old);
        $this->demo()->import(true, self::TODAY);
        self::assertSame($sample, $this->climate()->get(), 'Normal ohne Einstrahlung ersetzt');
    }

    public function testTheNormalIsNoPotOfTheBackup(): void
    {
        self::assertNotContains(ClimateNormalService::FILE, BackupService::TOP_POTS, 'kein Topf im Backup (Backup-Format 3.0 bleibt)');
        $backup = json_decode((string)file_get_contents(self::root() . '/demo-data/energietracker-demo-backup.json'), true);
        self::assertArrayNotHasKey('climate_normal', $backup);
    }

    /** Ohne die Ausnahme fehlte das Normal im Image, und jede Farm-Instanz holte die dreißig Jahre still selbst. */
    public function testTheDockerImageShipsTheNormal(): void
    {
        $lines = array_map('trim', file(self::root() . '/.dockerignore') ?: []);
        $ignore = array_search('demo-data', $lines, true);
        $ship = array_search('!demo-data/climate_normal.json', $lines, true);
        self::assertNotFalse($ignore);
        self::assertNotFalse($ship, '.dockerignore nimmt demo-data/climate_normal.json aus');
        self::assertGreaterThan($ignore, $ship, 'die Ausnahme steht nach dem Ausschluss');
    }

    /** CC BY 4.0: Quelle und Datei in CREDITS.md, englisch und deutsch; die Beispieldaten nennen es. */
    public function testTheSourceIsCredited(): void
    {
        $credits = (string)file_get_contents(self::root() . '/CREDITS.md');
        [$en, $de] = explode('<a id="deutsch"></a>', $credits, 2) + [1 => ''];
        foreach (['en' => $en, 'de' => $de] as $lang => $text) {
            self::assertStringContainsString('`demo-data/climate_normal.json`', $text, $lang);
            self::assertMatchesRegularExpression('/climate_normal\.json`[^#]{0,400}1996[^#]{0,40}2025/s', $text, "$lang: Zeitraum");
            self::assertStringContainsString('CC BY 4.0', $text, $lang);
        }
        $readme = (string)file_get_contents(self::root() . '/demo-data/README.md');
        self::assertSame(2, substr_count($readme, '`climate_normal.json`'), 'README der Beispieldaten, deutsch und englisch');
    }
}
