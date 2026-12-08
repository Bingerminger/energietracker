<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Ein Tank mit Größe 0 (aus einer älteren Sicherung; der Import nimmt ihn an): Übersicht, Jahresbericht,
 * Empfehlungen und „Zu tun“ rechnen ohne Fehler weiter (kein Teilen durch 0), `/api/health` zählt den Hinweis unter
 * `data_issues` (Status bleibt `ok`), und die Diagnose nennt ihn mit der Wirkung `notice`.
 */
#[CoversNothing]
final class TankWithoutSizeEndpointTest extends HttpServerTestCase
{
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => (json_decode($r['body'], true) ?? [])['data'] ?? null];
    }

    public function testTheAppKeepsWorkingAndReportsTheNotice(): void
    {
        $this->startServer(['language' => 'de', 'active_utilities' => ['strom', 'heizoel']], ['ET_WEATHER' => 'off']);
        $made = $this->call('POST', '/api/utility/heizoel/meters', ['name' => 'Erdtank', 'capacity' => 3000, 'initial_stock' => 900, 'installed_on' => '2025-01-01']);
        self::assertSame(201, $made['status'], $made['body']);
        $tank = (string)$made['data']['id'];
        self::assertSame(201, $this->call('POST', '/api/utility/heizoel/deliveries', ['meter_id' => $tank, 'date' => '2025-03-03', 'quantity' => 1500,
            'total_eur' => 1450, 'fill_to_full' => true])['status']);
        $file = $this->dataDir . '/heizoel/meters.json';
        $m = json_decode((string)file_get_contents($file), true);
        foreach ($m as $i => $x) if ($x['id'] === $tank) $m[$i]['capacity'] = 0;
        file_put_contents($file, json_encode($m));

        foreach (['/api/summary', '/api/reports/yearly?year=2025', '/api/recommendations', '/api/todo', "/api/utility/heizoel/meters"] as $path) {
            $r = $this->call('GET', $path);
            self::assertSame(200, $r['status'], "$path: " . substr($r['body'], 0, 400) . "\n" . $this->serverLogTail());
        }
        $h = $this->call('GET', '/api/health')['data'];
        self::assertSame('ok', $h['status'] ?? null, json_encode($h));
        self::assertSame(1, $h['data_issues']['kinds']['tank_capacity'] ?? null, json_encode($h['data_issues'] ?? null));
        self::assertSame(array_sum((array)$h['data_issues']['kinds']), $h['data_issues']['count']);
        $diag = array_values(array_filter((array)$this->call('GET', '/api/diagnostics')['data']['data_issues'], fn($i) => $i['pot'] === 'heizoel/meters'));
        self::assertSame([['tank_capacity'], 'notice', $tank], [$diag[0]['problems'] ?? null, $diag[0]['effect'] ?? null, $diag[0]['id'] ?? null], json_encode($diag));
    }
}
