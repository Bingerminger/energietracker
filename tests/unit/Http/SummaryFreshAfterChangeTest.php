<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Storage\ResultCache;
use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.14.0 — `GET /api/summary` nie aus einem alten Stand des Browsers. Bis v3.14.0 antwortete die Zusammenfassung mit
 * `Cache-Control: private, max-age=300` (seit v3.1.0 für Home Assistant): Der Browser nahm nach „Beispielhaushalt laden“,
 * „Sicherung einspielen“, „Neu anfangen“ oder „Verlassen“ bis zu fünf Minuten lang die Antwort von vorher, auch nach dem
 * Neuladen; die Übersicht sagte „Noch kein Vertrag mit Abschlag erfasst“, obwohl Verträge da waren.
 *
 * Jetzt `private, no-cache` mit einem ETag aus dem Stand der Daten und des Codes (ResultCache::stand) samt Sprache und
 * Auswahl der Anfrage: Der Browser fragt vor jeder Anzeige nach; ohne Änderung 304 ohne Rechnung, nach jeder Änderung die
 * neue Antwort. Ohne nutzbaren Stand (eben geändert, ET_CACHE=off) kein ETag, also immer frisch.
 */
final class SummaryFreshAfterChangeTest extends HttpServerTestCase
{
    /** @return array{status:int, body:string, headers:array<string,string>} */
    private function post(string $path, mixed $payload): array
    {
        return $this->request('POST', $path, ['Content-Type: application/json', "Origin: {$this->base}"], is_string($payload) ? $payload : json_encode($payload));
    }

    private function settle(): void
    {
        usleep((int)((ResultCache::SETTLE_SECONDS + 1.1) * 1_000_000));
    }

    /** Zusammenfassung mit dem ETag der letzten Antwort (wie der Browser sie nachfragt). */
    private function summary(?string $etag = null, array $headers = []): array
    {
        return $this->request('GET', '/api/summary', array_merge($etag !== null ? ["If-None-Match: $etag"] : [], $headers));
    }

    /** @return list<string> Verbrauchsarten mit einem Vertrag in der Zusammenfassung */
    private static function withContract(string $body): array
    {
        $meters = json_decode($body, true)['data']['meters'] ?? [];
        return array_values(array_unique(array_map(fn($m) => $m['utility'], array_filter($meters, fn($m) => !empty($m['contract'])))));
    }

    public function testTheBrowserAsksBeforeEveryViewAndGetsTheNewStateAfterEachWay(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        $first = $this->summary();
        self::assertSame(200, $first['status'], $first['body']);
        self::assertSame('private, no-cache', $first['headers']['cache-control'] ?? null, 'kein max-age: der Browser fragt vor jeder Anzeige nach');
        self::assertStringNotContainsString('max-age', $first['headers']['cache-control'] ?? '');

        $this->settle();
        $a = $this->summary();
        $etag = $a['headers']['etag'] ?? null;
        self::assertIsString($etag, 'Stand der Daten nutzbar: mit ETag');
        $same = $this->summary($etag);
        self::assertSame([304, ''], [$same['status'], $same['body']], 'nichts geändert: 304 ohne Körper');
        self::assertSame($etag, $same['headers']['etag'] ?? null);
        self::assertSame('private, no-cache', $same['headers']['cache-control'] ?? null);
        self::assertSame([], self::withContract($a['body']), 'leeres Haus: kein Vertrag');

        // Beispielhaushalt laden: sofort danach (auch innerhalb von Sekunden) die neue Antwort mit den Verträgen
        $imp = $this->post('/api/demo/import', ['force' => true, 'persona' => 'eigenheim-modern']);
        self::assertSame(200, $imp['status'], $imp['body']);
        $b = $this->summary($etag);
        self::assertSame(200, $b['status'], 'nach dem Laden kein 304');
        self::assertContains('strom', self::withContract($b['body']), 'die Verträge des Beispielhaushalts');
        $this->settle();
        $b2 = $this->summary($etag);
        self::assertSame(200, $b2['status']);
        $etagDemo = $b2['headers']['etag'] ?? null;
        self::assertIsString($etagDemo);
        self::assertNotSame($etag, $etagDemo);

        // Verlassen (zum Stand davor): wieder das leere Haus
        $leave = $this->post('/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $leave['status'], $leave['body']);
        $c = $this->summary($etagDemo);
        self::assertSame([200, []], [$c['status'], self::withContract($c['body'])], 'nach dem Verlassen nicht die Antwort des Beispiels');

        // Sicherung einspielen (eine Sicherung des Beispiels): wieder mit Verträgen
        $this->post('/api/demo/import', ['force' => true, 'persona' => 'eigenheim-modern']);
        $backup = $this->request('GET', '/api/backup/export')['body'];
        $this->post('/api/demo/leave', ['to' => 'before']);
        $this->settle();
        $empty = $this->summary();
        $etagEmpty = $empty['headers']['etag'] ?? null;
        self::assertIsString($etagEmpty);
        $restore = $this->request('POST', '/api/backup/import?allow_without_snapshot=1', ['Content-Type: application/json', "Origin: {$this->base}"], $backup);
        self::assertSame(200, $restore['status'], substr($restore['body'], 0, 400));
        $d = $this->summary($etagEmpty);
        self::assertSame(200, $d['status'], 'nach dem Einspielen kein 304');
        self::assertContains('strom', self::withContract($d['body']));

        // Neu anfangen, ganz leer: wieder ohne Verträge
        $this->settle();
        $etagRestored = $this->summary()['headers']['etag'] ?? null;
        self::assertIsString($etagRestored);
        $reset = $this->post('/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU']);
        self::assertSame(200, $reset['status'], $reset['body']);
        $e = $this->summary($etagRestored);
        self::assertSame([200, []], [$e['status'], self::withContract($e['body'])], 'nach „Ganz leer“ nicht die Antwort von vorher');
    }

    public function testTheLanguageAndTheSelectionArePartOfTheTag(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        $this->settle();
        $de = $this->summary(null, ['X-ET-Language: de'])['headers']['etag'] ?? null;
        $en = $this->summary(null, ['X-ET-Language: en'])['headers']['etag'] ?? null;
        $gas = $this->request('GET', '/api/summary?utility=gas', ['X-ET-Language: de'])['headers']['etag'] ?? null;
        self::assertIsString($de);
        self::assertCount(3, array_unique([$de, $en, $gas]), 'Sprache und Auswahl ändern die Antwort, also den ETag');
        self::assertSame(200, $this->summary($de, ['X-ET-Language: en'])['status'], 'der ETag einer anderen Sprache gilt nicht');
    }

    public function testWithoutTheCacheNoTagAndAlwaysFresh(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off', 'ET_CACHE' => 'off']);
        $this->settle();
        $a = $this->summary();
        self::assertSame([200, 'private, no-cache'], [$a['status'], $a['headers']['cache-control'] ?? null]);
        self::assertArrayNotHasKey('etag', $a['headers'], 'ohne Stand kein ETag');
        self::assertSame(200, $this->summary('"irgendwas"')['status']);
    }
}
