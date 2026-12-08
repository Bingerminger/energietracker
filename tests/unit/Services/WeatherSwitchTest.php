<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\Mcp\Config;
use Energietracker\Services\TemperatureService;
use Energietracker\Services\WeatherService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket C5, E14) — `ET_WEATHER=off` sperrt jeden Weg zu Open-Meteo an einer Stelle
 * (WeatherService::httpGet): Archiv, Vorhersage, Klimanormal und Ortssuche. Das Ergebnis ist `skipped` mit
 * `reason: weather_off`, kein Fehler; der Abgleich schreibt dann nichts, auch kein `last_sync_date`.
 *
 * Ein erfundener Transport ersetzt cURL und zählt die Anfragen, ohne Netz. Die Gegenprobe ohne Sperre zeigt, dass
 * er zählt und jeder Weg durch ihn geht. Die Variable wird je Test gesetzt und danach wiederhergestellt: Ein Lauf mit
 * `ET_WEATHER=off` für alle Suiten ändert hier nichts.
 */
#[CoversClass(WeatherService::class)]
#[CoversClass(TemperatureService::class)]
final class WeatherSwitchTest extends ServiceTestCase
{
    private string|false $envBefore = false;
    /** @var list<string> Adressen, die den Server verlassen hätten */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->envBefore = getenv(WeatherService::ENV);
    }

    protected function tearDown(): void
    {
        putenv($this->envBefore === false ? WeatherService::ENV : WeatherService::ENV . '=' . $this->envBefore);
        parent::tearDown();
    }

    private function weather(): WeatherService
    {
        return new WeatherService(function (string $url, int $timeout): array {
            $this->calls[] = $url;
            return ['ok' => true, 'body' => self::body($url), 'http_code' => 200, 'error' => null];
        });
    }

    /** Antwort in der Form von Open-Meteo: zwei Tage, für die Ortssuche ein Ort. */
    private static function body(string $url): string
    {
        if (str_contains($url, 'geocoding-api.open-meteo.com')) {
            return (string)json_encode(['results' => [['name' => 'Musterstadt', 'latitude' => 50.1, 'longitude' => 8.6]]]);
        }
        return (string)json_encode(['daily' => [
            'time' => ['2025-01-01', '2025-01-02'],
            'temperature_2m_mean' => [1.0, 2.0], 'temperature_2m_min' => [-1.0, 0.0], 'temperature_2m_max' => [3.0, 4.0],
            'shortwave_radiation_sum' => [3.6, 7.2],
        ]]);
    }

    /** @return array<string,array<string,mixed>> die vier Wege zu Open-Meteo */
    private static function everyWay(WeatherService $w): array
    {
        return [
            'archiv'      => $w->fetchArchive(51.34, 12.37, '2025-01-01', '2025-01-02'),
            'vorhersage'  => $w->fetchForecast(51.34, 12.37, 14, 7),
            'klimanormal' => $w->fetchArchiveMeans(51.34, 12.37, '1996-01-01', '2025-12-31'),
            'ortssuche'   => $w->geocode('Musterstadt'),
        ];
    }

    private function temperatures(): TemperatureService
    {
        return new TemperatureService($this->store, $this->settings, $this->weather(), new ClimateNormalService($this->store, $this->settings));
    }

    private function seedReadings(): void
    {
        $meterId = $this->setMeterDevices('gas', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $this->setReadings('gas', $meterId, [
            ['date' => '2025-01-01', 'counter' => 0.0, 'device_id' => 'd1'],
            ['date' => '2025-03-01', 'counter' => 500.0, 'device_id' => 'd1'],
        ]);
    }

    public function testWithTheSwitchNoRequestLeavesTheServer(): void
    {
        putenv('ET_WEATHER=off');
        foreach (self::everyWay($this->weather()) as $way => $res) {
            self::assertSame([], $res['data'], $way);
            self::assertNull($res['error'], "$way: kein Fehler");
            self::assertNull($res['error_code'] ?? null, "$way: kein Fehlercode (sonst stünde dort network)");
            self::assertTrue($res['skipped'] ?? false, "$way: übersprungen");
            self::assertSame(WeatherService::REASON_OFF, $res['reason'] ?? null, $way);
        }
        self::assertSame('weather_off', WeatherService::REASON_OFF, 'der Grund, wie ihn api.md nennt');
        self::assertSame([], $this->calls, 'keine Anfrage nach außen');
    }

    public function testWithoutTheSwitchEveryWayAsksOnce(): void
    {
        putenv(WeatherService::ENV);   // nicht gesetzt
        $res = self::everyWay($this->weather());
        self::assertCount(4, $this->calls, 'jeder Weg fragt genau einmal');
        $hosts = ['archive-api.open-meteo.com/v1/archive?', 'api.open-meteo.com/v1/forecast?', 'archive-api.open-meteo.com/v1/archive?',
                  'geocoding-api.open-meteo.com/v1/search?'];
        foreach ($hosts as $i => $h) self::assertStringStartsWith("https://$h", $this->calls[$i]);
        self::assertSame(['avg' => 1.0, 'min' => -1.0, 'max' => 3.0, 'rad' => 1.0], $res['archiv']['data']['2025-01-01']);
        self::assertSame(['avg' => 2.0, 'min' => 0.0, 'max' => 4.0, 'rad' => 2.0], $res['vorhersage']['data']['2025-01-02']);
        self::assertSame(2.0, $res['klimanormal']['data']['2025-01-02']);
        self::assertSame('Musterstadt', $res['ortssuche']['data'][0]['name']);
        foreach ($res as $way => $r) {
            self::assertArrayNotHasKey('skipped', $r, $way);
            self::assertNull($r['error'], $way);
        }
    }

    /** Dieselben Werte wie bei ET_MCP (off, 0, false, no), Groß- und Kleinschreibung und Leerzeichen egal. */
    public function testTheValuesThatLock(): void
    {
        self::assertSame(Config::ENV_OFF, WeatherService::ENV_OFF, 'dieselbe Liste wie ET_MCP');
        self::assertSame(['off', '0', 'false', 'no'], WeatherService::ENV_OFF, 'die Werte, die docker.md nennt');
        foreach (['off', '0', 'false', 'no', 'OFF', ' Off ', 'No'] as $v) {
            putenv("ET_WEATHER=$v");
            self::assertTrue(WeatherService::off(), "„{$v}“ sperrt");
        }
        foreach (['', 'on', '1', 'true', 'yes', 'aus', 'offline'] as $v) {
            putenv("ET_WEATHER=$v");
            self::assertFalse(WeatherService::off(), "„{$v}“ sperrt nicht");
        }
        putenv(WeatherService::ENV);
        self::assertFalse(WeatherService::off(), 'nicht gesetzt');
    }

    public function testTheSyncSkipsWithoutErrorAndWritesNothing(): void
    {
        $this->seedReadings();
        $temps = $this->store->read('temperatures.json', null);
        putenv('ET_WEATHER=off');
        $svc = $this->temperatures();
        $skipped = ['skipped' => true, 'reason' => 'weather_off'];
        self::assertSame($skipped, $svc->syncOpenMeteo(), 'von Hand');
        self::assertSame($skipped, $svc->syncOpenMeteo(null, null, false, true), 'automatisch');
        self::assertSame($skipped, $svc->syncOpenMeteo('2025-01-01', '2025-01-31', true), 'mit Zeitraum und neu laden');
        self::assertSame([], $this->calls, 'keine Anfrage nach außen');
        self::assertSame([], $svc->meta(), 'kein Stand des Abgleichs, auch kein last_sync_date');
        self::assertFalse(is_file($this->store->path(TemperatureService::META_FILE)), 'weather_sync.json nicht angelegt');
        self::assertSame($temps, $this->store->read('temperatures.json', null), 'Temperaturen unverändert');
        self::assertNull((new ClimateNormalService($this->store, $this->settings))->get(), 'kein Klimanormal');

        // Gegenprobe ohne Sperre: derselbe Abgleich fragt Archiv, Vorhersage und Klimanormal und schreibt seinen Stand
        putenv(WeatherService::ENV);
        $res = $svc->syncOpenMeteo();
        self::assertArrayNotHasKey('skipped', $res);
        // v3.14.0 (Paket C4b) — das Archiv in Stücken je Kalenderjahr (ab der ersten Ablesung 2025), dazu einmal
        // Vorhersage und Klimanormal
        $kinds = array_map(fn(string $u): string => str_contains($u, 'api.open-meteo.com/v1/forecast') ? 'vorhersage'
            : (str_contains($u, 'temperature_2m_min') ? 'archiv' : 'klimanormal'), $this->calls);
        $count = array_count_values($kinds) + ['archiv' => 0, 'klimanormal' => 0, 'vorhersage' => 0];
        ksort($count);
        self::assertSame(['archiv' => (int)date('Y', strtotime('-6 days')) - 2025 + 1, 'klimanormal' => 1, 'vorhersage' => 1],
            $count, 'Archiv, Vorhersage, Klimanormal');
        self::assertSame(date('Y-m-d'), $svc->meta()['last_sync_date'] ?? null);
    }

    /**
     * Die Doku nennt die Werte, den Grund und die Beschriftungen so, wie Code und Katalog sie haben (Lektion 99, 102):
     * die Zeile in der Tabelle der Umgebungsvariablen, der Abschnitt Wetterdaten der Einstellungen, die API-Referenz.
     */
    public function testTheDocsNameTheSwitchAsCodeAndCatalogDo(): void
    {
        $root = dirname(__DIR__, 3);
        $read = static fn(string $rel): string => (string)file_get_contents("$root/$rel");
        $off = WeatherService::ENV_OFF;
        $rows = [
            'docs/betrieb/docker.md' => "| `ET_WEATHER` | *(leer)* | *(v3.14.0)* `{$off[0]}`, `{$off[1]}`, `{$off[2]}` oder `{$off[3]}` (wie bei `ET_MCP`) sperrt jeden Abruf bei Open-Meteo",
            'docs/en/betrieb/docker.md' => "| `ET_WEATHER` | *(empty)* | *(v3.14.0)* `{$off[0]}`, `{$off[1]}`, `{$off[2]}` or `{$off[3]}` (as with `ET_MCP`) locks every request to Open-Meteo",
        ];
        foreach ($rows as $rel => $row) {
            self::assertStringContainsString($row, $read($rel), $rel);
            // die Ortssuche: Status und Code, wie TemperatureController::geocode sie gibt (WeatherSwitchEndpointTest)
            self::assertStringContainsString('(`403`, ' . (str_contains($rel, '/en/') ? 'code' : 'Code') . ' `errors.weather.off`)', $read($rel), $rel);
        }
        $reason = '{"skipped": true, "reason": "' . WeatherService::REASON_OFF . '"}';
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $rel) {
            self::assertStringContainsString("`ET_WEATHER=off`", $read($rel), $rel);
            self::assertStringContainsString($reason, $read($rel), $rel);
            self::assertStringContainsString('403 `errors.weather.off`', $read($rel), "$rel: die Ortssuche bei gesperrtem Abruf");
        }
        foreach (['de' => 'docs/referenz/einstellungen.md', 'en' => 'docs/en/referenz/einstellungen.md'] as $lang => $rel) {
            $text = $read($rel);
            self::assertStringContainsString('`ET_WEATHER=off`', $text, $rel);
            $cat = json_decode($read("public/locales/$lang.json"), true);
            [$q1, $q2] = $lang === 'de' ? ['„', '“'] : ['“', '”'];
            // v3.14.0 (Tor) — der Satz zum gesperrten Abruf selbst: Seit dem Rückzug bei „zu vielen Anfragen“ nennt die Seite den
            // Knopf ein zweites Mal, ein bloßes „kommt vor“ hielt den Satz nicht mehr fest
            $after = $lang === 'de' ? ' meldet dann, dass der Abruf abgeschaltet ist' : ' then reports that the requests are switched off';
            self::assertStringContainsString('- ' . $q1 . $cat['temperatures']['sync'] . $q2 . $after, $text, "$rel nennt temperatures.sync wie der Katalog");
            self::assertStringContainsString($q1 . $cat['errors']['weather']['off'] . $q2, $text, "$rel nennt den Hinweis der Ortssuche wie der Katalog");
        }
        self::assertSame('ET_WEATHER', WeatherService::ENV, 'die Variable, die die Doku nennt');
    }

    /** Ist heute schon abgeglichen, antwortet der automatische Aufruf weiter `already_today`; von Hand `weather_off`. */
    public function testAnEarlierSyncTodayKeepsItsReason(): void
    {
        putenv('ET_WEATHER=off');
        $svc = $this->temperatures();
        for ($try = 0; $try < 2; $try++) {
            $day = date('Y-m-d');
            $this->store->write(TemperatureService::META_FILE, ['last_sync_date' => $day, 'last_sync_at' => $day . 'T00:00:00+00:00']);
            $auto = $svc->syncOpenMeteo(null, null, false, true);
            if (date('Y-m-d') === $day) break;   // Mitternacht dazwischen: noch einmal
        }
        self::assertSame('already_today', $auto['reason'] ?? null);
        self::assertSame('weather_off', $svc->syncOpenMeteo()['reason'] ?? null);
        self::assertSame([], $this->calls);
    }
}
