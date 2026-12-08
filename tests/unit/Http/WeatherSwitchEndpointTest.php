<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.14.0 (Paket C5, E14) — `ET_WEATHER=off` über HTTP: Der Abgleich antwortet `200` mit
 * `{"skipped": true, "reason": "weather_off"}` (von Hand, automatisch, mit `reload`) und schreibt nichts. So meldet
 * der Auto-Abgleich der Oberfläche (`app.js`, ignoriert `skipped`) nichts Rotes. Die Ortssuche antwortet `403` mit
 * dem Code `errors.weather.off` (wie `errors.mcp.lockedByEnv` bei ET_MCP); die Seite zeigt den Text grau.
 *
 * Der Testserver bekommt die Variable immer ausdrücklich: Ohne sie ginge eine echte Anfrage an Open-Meteo.
 */
final class WeatherSwitchEndpointTest extends HttpServerTestCase
{
    public function testTheSyncSkipsAndThePlaceSearchSaysItIsOff(): void
    {
        $this->startServer(['language' => 'de', 'weather_auto_fill' => true], ['ET_WEATHER' => 'off']);
        foreach (['/api/temperatures/sync-open-meteo', '/api/temperatures/sync-open-meteo?auto=1',
                  '/api/temperatures/sync-open-meteo?reload=1&start=2025-01-01&end=2025-01-31'] as $path) {
            $r = $this->request('POST', $path);
            self::assertSame(200, $r['status'], "$path: " . $r['body']);
            $body = json_decode($r['body'], true);
            self::assertTrue($body['success'] ?? null, $path);
            self::assertSame(['skipped' => true, 'reason' => 'weather_off'], $body['data'] ?? null, $path);
        }
        self::assertFileDoesNotExist($this->dataDir . '/weather_sync.json', 'kein Stand des Abgleichs, auch kein last_sync_date');
        self::assertFileDoesNotExist($this->dataDir . '/climate_normal.json');
        $temps = json_decode((string)@file_get_contents($this->dataDir . '/temperatures.json'), true);
        self::assertSame([], is_array($temps) ? $temps : [], 'keine Temperaturen geschrieben');

        // Ortssuche (Entscheidung des Maintainers, 20.11.): 403 mit eigenem Code wie bei ET_MCP, damit die Seite einen
        // Hinweis zeigt statt „Kein Ort gefunden“; die Meldung in der Sprache der Anfrage
        $cat = static fn(string $lang): array => json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
        foreach (['de' => [], 'en' => ['X-ET-Language: en']] as $lang => $headers) {
            $r = $this->request('GET', '/api/geocode?q=Musterstadt', $headers);
            self::assertSame(403, $r['status'], $r['body']);
            self::assertSame(['success' => false, 'error' => $cat($lang)['errors']['weather']['off'], 'code' => 'errors.weather.off'],
                json_decode($r['body'], true), "$lang: gesperrt, kein leeres Ergebnis");
        }
        // Eine zu kurze Suche bleibt ein Eingabefehler: Erst wird die Eingabe geprüft, dann die Quelle gefragt
        $r = $this->request('GET', '/api/geocode?q=M');
        self::assertSame([400, 'errors.temperature.geocodeQuery'], [$r['status'], json_decode($r['body'], true)['code'] ?? null]);
    }

    /** Ausgeschaltetes automatisches Füllen bleibt der erste Grund (der Server fragt gar nicht erst). */
    public function testAutoFillOffStaysTheReasonOfTheAutomaticCall(): void
    {
        $this->startServer(['language' => 'de', 'weather_auto_fill' => false], ['ET_WEATHER' => 'off']);
        $body = json_decode($this->request('POST', '/api/temperatures/sync-open-meteo?auto=1')['body'], true);
        self::assertSame(['skipped' => true, 'reason' => 'auto_fill_off'], $body['data'] ?? null);
        $body = json_decode($this->request('POST', '/api/temperatures/sync-open-meteo')['body'], true);
        self::assertSame(['skipped' => true, 'reason' => 'weather_off'], $body['data'] ?? null, 'von Hand: gesperrt');
    }
}
