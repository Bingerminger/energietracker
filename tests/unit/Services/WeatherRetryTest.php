<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\TemperatureService;
use Energietracker\Services\WeatherService;
use Energietracker\Tests\Support\FakeOpenMeteo;
use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Tests\Support\TestPorts;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket C4a) — Rückzug nach HTTP 429 „Too Many Requests“ von Open-Meteo.
 *
 * Bis v3.13 meldete der Abgleich einen 429 als gewöhnlichen HTTP-Fehler, schrieb trotzdem `last_sync_date` und fragte
 * am nächsten Tag wieder alles ab. Jetzt: eigener Code `rate_limited` mit `retry_at` aus `Retry-After` (Sekunden oder
 * HTTP-Datum, sonst die nächste volle Stunde), auf jedem Weg (cURL, Stream, Transport). Vor `retry_at` fragt weder der
 * automatische Abgleich noch der Knopf (Entscheidung W2-1); nach einem anderen Fehler wartet nur der automatische, eine
 * Stunde und bei weiteren Fehlern doppelt so lang. `last_sync_date` steht nur nach Erfolg.
 *
 * Kein Abruf nach außen: Die Wetterquelle ist ein Transport ohne Netz (FakeOpenMeteo), der Stream-Weg spricht mit
 * einem eigenen `php -S` auf 127.0.0.1. Feste Tage und eine eingestellte Uhr, Zeitzone Europe/Berlin.
 */
#[CoversClass(WeatherService::class)]
#[CoversClass(TemperatureService::class)]
final class WeatherRetryTest extends ServiceTestCase
{
    private string $tzBefore = '';
    private string|false $envBefore = false;
    private int $now = 0;
    private FakeOpenMeteo $fake;
    /** @var resource|null */
    private $proc = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tzBefore = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        // die Quelle ist erfunden; die Sperre aus C5 darf hier nicht greifen
        $this->envBefore = getenv(WeatherService::ENV);
        putenv(WeatherService::ENV);
        $this->now = (int)strtotime('2026-03-15 13:17:20');
        $this->fake = new FakeOpenMeteo($this->now);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->proc)) { proc_terminate($this->proc); proc_close($this->proc); }
        putenv($this->envBefore === false ? WeatherService::ENV : WeatherService::ENV . '=' . $this->envBefore);
        date_default_timezone_set($this->tzBefore);
        parent::tearDown();
    }

    private function weather(): WeatherService
    {
        return new WeatherService($this->fake->transport(), fn(): int => $this->now);
    }

    private function service(): TemperatureService
    {
        return new TemperatureService($this->store, $this->settings, $this->weather(),
            new ClimateNormalService($this->store, $this->settings), $this->i18n, fn(): int => $this->now);
    }

    /** Ablesungen ab dem 01.01.2026, Temperaturen bis vor einer Woche gemessen, Klimanormal vorhanden. */
    private function household(): void
    {
        $meterId = $this->setMeterDevices('gas', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2026-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $this->setReadings('gas', $meterId, [
            ['date' => '2026-01-01', 'counter' => 0.0, 'device_id' => 'd1'],
            ['date' => '2026-03-01', 'counter' => 500.0, 'device_id' => 'd1'],
        ]);
        $period = ClimateNormalService::period();
        $means = []; $rad = [];
        foreach (FakeOpenMeteo::days($period['from'], $period['to']) as $d) { $means[$d] = FakeOpenMeteo::mean($d); $rad[$d] = 2.0; }
        (new ClimateNormalService($this->store, $this->settings))->save(ClimateNormalService::compute($means, 51.34, 12.37, $period, $rad));
        $this->settings->set(['latitude' => 51.34, 'longitude' => 12.37]);
    }

    private function at(string $time): void
    {
        $this->now = (int)strtotime($time);
        $this->fake->now = $this->now;
    }

    // ── Retry-After ─────────────────────────────────────────────────────

    public function testRetryAfterInSecondsAsAnHttpDateOrMissing(): void
    {
        $now = $this->now;   // 13:17:20 MEZ
        $r = static fn(array $h): string => WeatherService::retryAt(array_merge(['HTTP/1.1 429 Too Many Requests'], $h), $now);
        self::assertSame('2026-03-15T13:20:00+01:00', $r(['Retry-After: 120']), 'Sekunden, aufgerundet auf die Minute');
        self::assertSame('2026-03-15T13:19:00+01:00', $r(['retry-after:   60 ']), 'Groß- und Kleinschreibung, Leerzeichen');
        self::assertSame('2026-03-15T15:30:00+01:00', $r(['Retry-After: Sun, 15 Mar 2026 14:30:00 GMT']), 'HTTP-Datum (UTC)');
        self::assertSame('2026-03-15T14:00:00+01:00', $r([]), 'ohne Kopfzeile: die nächste volle Stunde');
        self::assertSame('2026-03-15T14:00:00+01:00', $r(['Retry-After: 0']), 'jetzt sofort gilt nicht');
        self::assertSame('2026-03-15T14:00:00+01:00', $r(['Retry-After: Sun, 15 Mar 2026 11:00:00 GMT']), 'Datum in der Vergangenheit');
        self::assertSame('2026-03-15T14:00:00+01:00', $r(['Retry-After: bald']), 'unlesbar');
        self::assertSame('2026-03-16T13:18:00+01:00', $r(['Retry-After: 999999']), 'höchstens RETRY_AFTER_MAX (24 Stunden)');
        self::assertSame('2026-03-16T13:18:00+01:00', $r(['Retry-After: Fri, 20 Mar 2026 10:00:00 GMT']), 'auch als Datum');
        self::assertSame(86400, WeatherService::RETRY_AFTER_MAX);
        // nach einer Weiterleitung zählt nur die letzte Antwort
        self::assertSame('2026-03-15T14:00:00+01:00', WeatherService::retryAt(
            ['HTTP/1.1 302 Found', 'Retry-After: 120', 'HTTP/1.1 429 Too Many Requests'], $now));
        // die volle Stunde nach UTC, angezeigt in der Zeitzone der Installation
        date_default_timezone_set('Asia/Kolkata');
        self::assertSame('2026-03-15T18:30:00+05:30', WeatherService::retryAt([], $now));
    }

    public function testEveryWayReportsRateLimitedWithRetryAt(): void
    {
        $this->fake->rules[] = static fn(): array => FakeOpenMeteo::tooMany(['Retry-After: 300']);
        $w = $this->weather();
        $ways = [
            'archiv'      => $w->fetchArchive(51.34, 12.37, '2025-01-01', '2025-01-31'),
            'vorhersage'  => $w->fetchForecast(51.34, 12.37, 14, 7),
            'klimanormal' => $w->fetchArchiveMeans(51.34, 12.37, '1996-01-01', '1996-12-31'),
            'ortssuche'   => $w->geocode('Musterstadt'),
        ];
        foreach ($ways as $way => $res) {
            self::assertSame([], $res['data'], $way);
            self::assertSame(WeatherService::RATE_LIMITED, $res['error_code'] ?? null, "$way: eigener Code statt http");
            self::assertSame('2026-03-15T13:23:00+01:00', $res['retry_at'] ?? null, $way);
            self::assertSame(429, $res['http_code'] ?? null, $way);
        }
        // ein anderer HTTP-Fehler bleibt `http`, ohne retry_at
        $this->fake->rules = [static fn(): array => ['ok' => false, 'body' => null, 'http_code' => 503, 'error' => 'HTTP 503', 'error_code' => 'http']];
        $res = $this->weather()->fetchArchive(51.34, 12.37, '2025-01-01', '2025-01-31');
        self::assertSame('http', $res['error_code']);
        self::assertArrayNotHasKey('retry_at', $res);
    }

    /** Ohne cURL: Der Stream-Wrapper liefert mit `ignore_errors` auch einen 429 als Text; erkannt an der Statuszeile. */
    public function testTheStreamWayReadsTheStatusLineAndRetryAfter(): void
    {
        $port = TestPorts::free();
        $this->proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", dirname(__DIR__, 2) . '/fixtures/fake-open-meteo.php'],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, dirname(__DIR__, 3));
        \Energietracker\Tests\Support\ServerWatch::add($this->proc);   // v3.15.0 — endet auch bei einem Abbruch
        for ($i = 0; $i < 100 && @fsockopen('127.0.0.1', $port) === false; $i++) usleep(50_000);
        $stream = new \ReflectionMethod(WeatherService::class, 'viaStream');
        $w = new WeatherService(null, fn(): int => $this->now);

        $res = $stream->invoke($w, "http://127.0.0.1:$port/?status=429&retry_after=120", 5);
        self::assertSame(WeatherService::RATE_LIMITED, $res['error_code'] ?? null, json_encode($res));
        self::assertSame('2026-03-15T13:20:00+01:00', $res['retry_at'] ?? null);
        $res = $stream->invoke($w, "http://127.0.0.1:$port/?status=429", 5);
        self::assertSame('2026-03-15T14:00:00+01:00', $res['retry_at'] ?? null, 'ohne Kopfzeile');
        $res = $stream->invoke($w, "http://127.0.0.1:$port/?status=200", 5);
        self::assertTrue($res['ok']);
        self::assertStringContainsString('"daily"', (string)$res['body']);
        self::assertSame(429, WeatherService::statusOf(['HTTP/1.0 302 Found', 'Location: x', 'HTTP/1.1 429 Too Many Requests']));
        self::assertNull(WeatherService::statusOf([]));
    }

    /**
     * Der cURL-Weg sammelt die Kopfzeilen (CURLOPT_HEADERFUNCTION) und prüft 429 vor jedem anderen Status. Gegen einen
     * Server lässt er sich hier nicht prüfen (nur HTTPS, Support\Outbound); geprüft werden der Sammler und die Stelle.
     */
    public function testTheCurlWayCollectsTheHeadersAndChecks429First(): void
    {
        $lines = [];
        $collect = WeatherService::headerCollector($lines);
        foreach (["HTTP/2 429\r\n", "retry-after: 90\r\n", "\r\n"] as $chunk) self::assertSame(strlen($chunk), $collect(null, $chunk));
        self::assertSame(['HTTP/2 429', 'retry-after: 90', ''], $lines);
        self::assertSame('2026-03-15T13:19:00+01:00', WeatherService::retryAt($lines, $this->now));

        $src = (string)file_get_contents(dirname(__DIR__, 3) . '/src/Services/WeatherService.php');
        $curl = substr($src, (int)strpos($src, 'private function viaCurl('), 2500);
        self::assertStringContainsString('CURLOPT_HEADERFUNCTION => self::headerCollector($headers),', $curl);
        self::assertMatchesRegularExpression('/if \(\$code === 429\) return \$this->rateLimited\(\$headers\);\s*if \(\$code !== 200\)/', $curl);
    }

    // ── Abgleich ────────────────────────────────────────────────────────

    public function testAfter429NeitherTheAutoSyncNorTheButtonAsksBeforeRetryAt(): void
    {
        $this->household();
        $svc = $this->service();
        $this->fake->rules[] = static fn(string $url): ?array => FakeOpenMeteo::kind($url) === 'archive' ? FakeOpenMeteo::tooMany(['Retry-After: 1800']) : null;
        $r = $svc->syncOpenMeteo(null, null, false, true);
        self::assertTrue($r['rate_limited']);
        self::assertSame('2026-03-15T13:48:00+01:00', $r['retry_at']);
        self::assertSame(WeatherService::RATE_LIMITED, $r['archive_error_code']);
        self::assertSame($this->i18n->t('errors.weather.rate_limited'), $r['archive_error'], 'in der Sprache der Anfrage');
        $meta = $svc->meta();
        self::assertTrue($meta['rate_limited']);
        self::assertSame('2026-03-15T13:48:00+01:00', $meta['retry_at']);
        self::assertNull($meta['last_sync_date'], 'kein last_sync_date nach einem Fehler');
        self::assertSame(['archive', 'forecast'], array_map(FakeOpenMeteo::kind(...), $this->fake->calls),
            'nach 429 kein weiteres Stück des Archivs; die Vorhersage (anderer Dienst) schon');

        $asked = count($this->fake->calls);
        $this->fake->rules = [];
        foreach (['13:20', '13:30', '13:47:59'] as $t) {
            $this->at("2026-03-15 $t");
            $auto = $svc->syncOpenMeteo(null, null, false, true);
            self::assertSame(['skipped' => true, 'reason' => 'rate_limited', 'retry_at' => '2026-03-15T13:48:00+01:00', 'rate_limited' => true], $auto, "automatisch um $t");
            $button = $svc->syncOpenMeteo();
            self::assertSame('rate_limited', $button['reason'] ?? null, "Knopf um $t (W2-1)");
            self::assertSame('rate_limited', $svc->syncOpenMeteo(null, null, true)['reason'] ?? null, 'auch mit „neu laden“');
        }
        self::assertCount($asked, $this->fake->calls, 'vor retry_at keine Anfrage');
        self::assertSame(['last_sync_at' => '2026-03-15T13:17:20+01:00', 'last_sync_date' => null, 'rate_limited' => true,
                          'retry_at' => '2026-03-15T13:48:00+01:00'], $svc->syncStatus());

        $this->at('2026-03-15 13:48');
        self::assertSame(['last_sync_at' => '2026-03-15T13:17:20+01:00', 'last_sync_date' => null, 'rate_limited' => false,
                          'retry_at' => null], $svc->syncStatus(), 'ab retry_at wartet nichts mehr');
        $r = $svc->syncOpenMeteo(null, null, false, true);
        self::assertArrayNotHasKey('skipped', $r);
        self::assertGreaterThan($asked, count($this->fake->calls), 'ab retry_at fragt er wieder');
        self::assertFalse($r['rate_limited']);
        self::assertNull($r['retry_at']);
        $meta = $svc->meta();
        self::assertSame('2026-03-15', $meta['last_sync_date'], 'nach Erfolg');
        self::assertFalse($meta['rate_limited']);
        self::assertNull($meta['retry_at']);
        self::assertArrayNotHasKey('failed_syncs', $meta);
        self::assertSame('already_today', $svc->syncOpenMeteo(null, null, false, true)['reason'] ?? null);
    }

    public function testAfterAnotherErrorOnlyTheAutoSyncWaitsAndTheWaitDoubles(): void
    {
        $this->household();
        $svc = $this->service();
        $this->fake->rules[] = static fn(): array => FakeOpenMeteo::offline();
        $r = $svc->syncOpenMeteo(null, null, false, true);
        self::assertSame('network', $r['archive_error_code']);
        self::assertFalse($r['rate_limited']);
        self::assertSame('2026-03-15T14:18:00+01:00', $r['retry_at'], 'eine Stunde (BACKOFF_FIRST)');
        self::assertNull($svc->meta()['last_sync_date']);
        self::assertSame(1, $svc->meta()['failed_syncs']);

        // Die App wird in der Stunde oft geöffnet: kein Abruf je Öffnen
        $asked = count($this->fake->calls);
        foreach (['13:20', '13:40', '14:00', '14:17:59'] as $t) {
            $this->at("2026-03-15 $t");
            self::assertSame(['skipped' => true, 'reason' => 'after_error', 'retry_at' => '2026-03-15T14:18:00+01:00'],
                $svc->syncOpenMeteo(null, null, false, true), "automatisch um $t");
        }
        self::assertCount($asked, $this->fake->calls, 'nach einem Netzfehler kein Abruf je Öffnen');
        self::assertSame(['last_sync_at' => '2026-03-15T13:17:20+01:00', 'last_sync_date' => null, 'rate_limited' => false,
                          'retry_at' => '2026-03-15T14:18:00+01:00'], $svc->syncStatus(), 'die Seite zeigt nichts (kein 429)');

        // Der Knopf fragt trotzdem; scheitert er wieder, wartet der automatische doppelt so lang
        $this->at('2026-03-15 14:00');
        $r = $svc->syncOpenMeteo();
        self::assertGreaterThan($asked, count($this->fake->calls), 'der Knopf fragt');
        self::assertSame('2026-03-15T16:00:00+01:00', $r['retry_at'], 'zwei Stunden');
        self::assertSame(2, $svc->meta()['failed_syncs']);
        for ($i = 3; $i <= 8; $i++) $svc->syncOpenMeteo();
        self::assertSame('2026-03-16T14:00:00+01:00', $svc->meta()['retry_at'], 'höchstens einen Tag (BACKOFF_MAX)');

        // wieder erreichbar: einmal fragen, dann wie bisher einmal am Tag
        $this->fake->rules = [];
        $this->at('2026-03-16 14:00');
        $r = $svc->syncOpenMeteo(null, null, false, true);
        self::assertNull($r['archive_error_code']);
        self::assertNull($r['retry_at']);
        self::assertSame('2026-03-16', $svc->meta()['last_sync_date']);
        self::assertArrayNotHasKey('failed_syncs', $svc->meta());
    }

    public function testTheLatestRetryAtWinsAndAnErrorKeepsTheLastGoodDay(): void
    {
        $this->household();
        $svc = $this->service();
        self::assertNull($svc->syncOpenMeteo()['retry_at']);
        self::assertSame('2026-03-15', $svc->meta()['last_sync_date']);
        // Klimanormal fehlt: Vorhersage 429 mit kurzer, Klimanormal 429 mit langer Wartezeit
        $this->store->delete(ClimateNormalService::FILE);
        $this->fake->rules[] = static fn(string $url): ?array => match (FakeOpenMeteo::kind($url)) {
            'forecast' => FakeOpenMeteo::tooMany(['Retry-After: 60']),
            'means'    => FakeOpenMeteo::tooMany(['Retry-After: 7200']),
            default    => null,
        };
        $this->at('2026-03-15 18:00');
        $r = $svc->syncOpenMeteo();
        self::assertSame('2026-03-15T20:00:00+01:00', $r['retry_at'], 'der späteste Zeitpunkt');
        self::assertSame('failed', $r['climate_normal']['status']);
        self::assertSame(WeatherService::RATE_LIMITED, $r['climate_normal']['error_code']);
        self::assertSame('2026-03-15', $svc->meta()['last_sync_date'], 'der letzte gute Tag bleibt');
    }

    // ── Doku und Katalog ────────────────────────────────────────────────

    /** Die Doku nennt Codes, Gründe, Felder und Grenzen so, wie Code und Katalog sie haben (Lektion 99). */
    public function testTheDocsNameCodesReasonsAndLimitsAsTheCodeDoes(): void
    {
        $root = dirname(__DIR__, 3);
        $read = static fn(string $rel): string => (string)file_get_contents("$root/$rel");
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $rel) {
            $api = $read($rel);
            self::assertStringContainsString('| `' . WeatherService::RATE_LIMITED . '` |', $api, "$rel: Code in der Tabelle");
            self::assertStringContainsString('{"skipped": true, "reason": "rate_limited", "retry_at": ', $api, $rel);
            self::assertStringContainsString('{"skipped": true, "reason": "after_error", "retry_at": ', $api, $rel);
            self::assertStringContainsString('| GET | `/api/temperatures/sync-status` |', $api, "$rel: Routentabelle");
            self::assertStringContainsString('### `GET /api/temperatures/sync-status` *(v3.14.0)*', $api, $rel);
            self::assertStringContainsString('`in_progress`', $api, "$rel: Nachtrag des Klimanormals");
            self::assertStringContainsString('`rate_limited`, `retry_at`', $api, "$rel: Felder der Antwort");
        }
        $limits = ['de' => ['docs/referenz/einstellungen.md', TemperatureService::CHUNKS_PER_SYNC . ' Jahresstücke', 'eine Stunde', '24 Stunden', 'einen Tag'],
                   'en' => ['docs/en/referenz/einstellungen.md', TemperatureService::CHUNKS_PER_SYNC . ' yearly chunks', 'one hour', '24 hours', 'one day']];
        foreach ($limits as $lang => [$rel, $chunks, $hour, $retryMax, $backoffMax]) {
            $text = $read($rel);
            self::assertStringContainsString($chunks, $text, $rel);
            self::assertStringContainsString($hour, $text, $rel);
            self::assertStringContainsString($retryMax, $text, "$rel: Obergrenze von Retry-After");
            self::assertStringContainsString($backoffMax, $text, "$rel: längste Wartezeit nach anderen Fehlern");
            $cat = json_decode($read("public/locales/$lang.json"), true);
            self::assertStringContainsString($cat['settings']['field']['weather_auto_fill']['hint'], $text, "$rel: Hinweis wie im Katalog");
        }
        // `auto=1` fragt einmal am Tag nur nach Erfolg (bis v3.13 „höchstens einmal am Tag“, auch nach Fehlern)
        foreach (['docs/referenz/api.md' => 'einmal am Tag nach einem Abgleich ohne Fehler', 'docs/en/referenz/api.md' => 'once a day after a sync without errors',
                  'docs/referenz/api-beispiele.md' => 'einmal am Tag nach einem Abgleich ohne Fehler', 'docs/en/referenz/api-beispiele.md' => "once\na day after a sync without errors"] as $rel => $phrase) {
            self::assertStringContainsString($phrase, $read($rel), $rel);
        }
        foreach (['docs/referenz/api-beispiele.md', 'docs/en/referenz/api-beispiele.md'] as $rel) {
            self::assertStringContainsString('{ "skipped": true, "reason": "rate_limited", "retry_at": ', $read($rel), $rel);
            self::assertStringContainsString('(api.md#get-apitemperaturessync-status-v3140)', $read($rel), $rel);
        }
        self::assertSame(3600, TemperatureService::BACKOFF_FIRST, 'eine Stunde');
        self::assertSame(86400, TemperatureService::BACKOFF_MAX, 'ein Tag');
        foreach (['docs/referenz/datenmodell.md', 'docs/en/referenz/datenmodell.md'] as $rel) {
            foreach (['`rate_limited`', '`retry_at`', '`radiation_missing`', '`climate_normal_progress`', '`failed_syncs`'] as $field) {
                self::assertStringContainsString($field, $read($rel), "$rel nennt $field");
            }
        }
    }
}
