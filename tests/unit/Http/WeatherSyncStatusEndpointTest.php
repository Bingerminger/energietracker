<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.14.0 (Paket C4a) — über HTTP: `GET /api/temperatures/sync-status` sagt der Seite Wetterdaten, ob der Abgleich nach
 * „zu vielen Anfragen“ (429) wartet und bis wann; vor `retry_at` antwortet `POST …/sync-open-meteo` von Hand und
 * automatisch mit `skipped`/`rate_limited`, ohne Anfrage nach außen (Entscheidung W2-1).
 *
 * Der Server läuft immer mit `ET_WEATHER=off`: Ginge die Sperre vor dem Abruf verloren, antwortete er `weather_off`
 * statt `rate_limited`, und nichts erreichte Open-Meteo.
 */
final class WeatherSyncStatusEndpointTest extends HttpServerTestCase
{
    public function testTheStatusAndTheWaitBeforeRetryAt(): void
    {
        $this->startServer(['language' => 'de', 'weather_auto_fill' => true], ['ET_WEATHER' => 'off']);
        $empty = json_decode($this->request('GET', '/api/temperatures/sync-status')['body'], true);
        self::assertSame(['last_sync_at' => null, 'last_sync_date' => null, 'rate_limited' => false, 'retry_at' => null], $empty['data'] ?? null, 'noch kein Abgleich');

        $retry = date('c', time() + 3600);
        file_put_contents($this->dataDir . '/weather_sync.json', json_encode([
            'last_sync_at' => '2026-11-20T09:00:00+01:00', 'last_sync_date' => '2026-11-19',
            'rate_limited' => true, 'retry_at' => $retry,
        ]));
        $r = $this->request('GET', '/api/temperatures/sync-status');
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['last_sync_at' => '2026-11-20T09:00:00+01:00', 'last_sync_date' => '2026-11-19', 'rate_limited' => true, 'retry_at' => $retry],
            json_decode($r['body'], true)['data'] ?? null);
        foreach (['/api/temperatures/sync-open-meteo', '/api/temperatures/sync-open-meteo?auto=1', '/api/temperatures/sync-open-meteo?reload=1'] as $path) {
            $body = json_decode($this->request('POST', $path)['body'], true);
            self::assertSame(['skipped' => true, 'reason' => 'rate_limited', 'retry_at' => $retry, 'rate_limited' => true], $body['data'] ?? null,
                "$path: vor retry_at keine Anfrage");
        }

        // vorbei: es wartet nichts mehr, und mit ET_WEATHER=off ist alles wie in C5
        $past = date('c', time() - 60);
        file_put_contents($this->dataDir . '/weather_sync.json', json_encode(['rate_limited' => true, 'retry_at' => $past]));
        self::assertSame(['last_sync_at' => null, 'last_sync_date' => null, 'rate_limited' => false, 'retry_at' => null],
            json_decode($this->request('GET', '/api/temperatures/sync-status')['body'], true)['data'] ?? null);
        self::assertSame(['skipped' => true, 'reason' => 'weather_off'],
            json_decode($this->request('POST', '/api/temperatures/sync-open-meteo')['body'], true)['data'] ?? null);
    }
}
