<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Storage\ResultCache;
use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.14.0 (N1006, Paket B1) — Ergebnisse über Anfragen, am echten Server: Zwei Anfragen teilen die Monatswerte
 * (`data/cache/`), eine schreibende Anfrage macht sie ungültig, die nächste Antwort zeigt den neuen Stand. Mit
 * `ET_CACHE=off` entsteht kein Ordner. Treffer und Rechnungen stehen auf Stufe debug im Protokoll („result cache“).
 */
final class ResultCacheEndpointTest extends HttpServerTestCase
{
    /** @return list<array<string,mixed>> die Zeilen „result cache“ des Protokolls */
    private function cacheLog(): array
    {
        $out = [];
        foreach (explode("\n", (string)@file_get_contents($this->dataDir . '/logs/app.log')) as $line) {
            $l = json_decode($line, true);
            if (is_array($l) && ($l['msg'] ?? null) === 'result cache') $out[] = ['uri' => $l['uri'] ?? ''] + (array)($l['ctx'] ?? []);
        }
        return $out;
    }

    private function readings(string $meter): void
    {
        foreach (['2025-01-01' => 1000, '2025-02-01' => 1310, '2025-03-01' => 1590, '2025-04-01' => 1800] as $d => $c) {
            $r = $this->request('POST', '/api/utility/gas/readings', ['Content-Type: application/json'],
                json_encode(['meter_id' => $meter, 'date' => $d, 'counter' => $c, 'confirm' => true]));
            self::assertSame(201, $r['status'], $r['body']);
        }
    }

    public function testRequestsShareResultsAndAWriteInvalidates(): void
    {
        $this->startServer(['language' => 'de'], ['ET_LOG_DEST' => 'file', 'ET_LOG_LEVEL' => 'debug', 'ET_WEATHER' => 'off']);
        $meter = (string)$this->json('GET', '/api/utility/gas/meters')[0]['id'];
        $this->readings($meter);
        usleep((int)((ResultCache::SETTLE_SECONDS + 1.1) * 1_000_000));   // alt genug, damit gemerkt wird
        $path = "/api/utility/gas/meters/$meter/consumption";
        $first = $this->request('GET', $path)['body'];
        self::assertNotSame([], glob($this->dataDir . '/cache/r*.json') ?: [], 'gemerkt');
        $second = $this->request('GET', $path)['body'];
        self::assertSame($first, $second);
        $log = $this->cacheLog();
        $last = end($log);
        self::assertSame([str_starts_with((string)$last['uri'], $path), 0], [true, $last['misses']], 'zweite Anfrage ohne Rechnung');
        self::assertGreaterThan(0, $last['hits']);

        // eine schreibende Anfrage, sofort danach dieselbe Ansicht: der neue Stand, kein alter Treffer
        $r = $this->request('POST', '/api/utility/gas/readings', ['Content-Type: application/json'],
            json_encode(['meter_id' => $meter, 'date' => '2025-05-01', 'counter' => 2040, 'confirm' => true]));
        self::assertSame(201, $r['status'], $r['body']);
        $after = json_decode($this->request('GET', $path)['body'], true)['data'];
        $rows = $after['monthly'] ?? $after;
        self::assertContains('2025-04', array_column($rows, 'ym'), 'der Monat der neuen Ablesung');
        $log = $this->cacheLog();
        self::assertSame(0, end($log)['hits'], 'nach dem Schreiben kein Treffer');
        self::assertNotSame($first, json_encode($after));
    }

    public function testSwitchedOffNothingIsKept(): void
    {
        $this->startServer(['language' => 'de'], ['ET_CACHE' => 'off', 'ET_LOG_DEST' => 'file', 'ET_LOG_LEVEL' => 'debug', 'ET_WEATHER' => 'off']);
        $meter = (string)$this->json('GET', '/api/utility/gas/meters')[0]['id'];
        $this->readings($meter);
        usleep((int)((ResultCache::SETTLE_SECONDS + 1.1) * 1_000_000));
        $a = $this->request('GET', "/api/utility/gas/meters/$meter/consumption");
        $b = $this->request('GET', "/api/utility/gas/meters/$meter/consumption");
        self::assertSame([200, $a['body']], [$b['status'], $b['body']]);
        // gemerkt wird nichts; die Speicherspitze je Anfrage misst die App weiter (B1-F3, gebaut: Option 1)
        self::assertSame([], glob($this->dataDir . '/cache/r*.json') ?: [], 'ET_CACHE=off: keine Ergebnisse');
        self::assertSame([], array_values(array_diff(@scandir($this->dataDir . '/cache') ?: ['.', '..'], ['.', '..', \Energietracker\Storage\MemoryPeak::FILE])));
        self::assertSame([], $this->cacheLog());
    }
}
