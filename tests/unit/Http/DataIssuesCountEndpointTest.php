<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Paket N) — Über HTTP, wie die Seiten es lesen:
 *   - Die Zahl im Hinweis der Seite „Diagnose“ (settings-system.js, dataIssueCount: Summe der Funde über die Liste aus
 *     `GET /api/diagnostics`) ist dieselbe wie `data_issues.count` in `/api/health`. Ein Tank mit zwei Funden und ein Tank
 *     ganz ohne Größe: drei Funde in zwei Zeilen. Bis dahin nannte der Hinweis zwei.
 *   - Ein Tag ohne Mitteltemperatur (`avg` fehlt) oder nur mit der Einstrahlung legt die Monatswerte nicht mehr mit einem
 *     Fehler 500 lahm (PHP-Warnung „Undefined array key“), und der Tag zählt wie ein fehlender.
 */
#[CoversNothing]
final class DataIssuesCountEndpointTest extends HttpServerTestCase
{
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => (json_decode($r['body'], true) ?? [])['data'] ?? null];
    }

    public function testTheDiagnosisCountsTheFindingsLikeHealthAndADayWithoutAMeanIsNoError(): void
    {
        $this->startServer(['language' => 'de', 'active_utilities' => ['gas', 'heizoel'], 'weather_auto_fill' => false], ['ET_WEATHER' => 'off']);
        $ids = [];
        foreach (['Erdtank', 'Kellertank'] as $name) {
            $made = $this->call('POST', '/api/utility/heizoel/meters', ['name' => $name, 'capacity' => 3000, 'initial_stock' => 900, 'installed_on' => '2025-01-01']);
            self::assertSame(201, $made['status'], $made['body']);
            $ids[] = (string)$made['data']['id'];
        }
        $file = $this->dataDir . '/heizoel/meters.json';
        $m = json_decode((string)file_get_contents($file), true);
        foreach ($m as $i => $x) {
            if ($x['id'] === $ids[0]) { $m[$i]['capacity'] = -5; $m[$i]['active'] = 'vielleicht'; }   // zwei Funde
            if ($x['id'] === $ids[1]) unset($m[$i]['capacity']);                                       // ganz ohne Größe
        }
        file_put_contents($file, json_encode($m));

        $h = $this->call('GET', '/api/health')['data'];
        $list = array_values(array_filter((array)$this->call('GET', '/api/diagnostics')['data']['data_issues'], fn($i) => $i['pot'] === 'heizoel/meters'));
        self::assertCount(2, $list, json_encode($list));
        $sum = array_sum(array_map(fn($i) => count($i['problems']), $list));
        self::assertSame(3, $sum, json_encode($list));
        self::assertSame($h['data_issues']['count'], $sum, 'die Zahl der Diagnose-Seite ist die von /api/health');
        self::assertSame(['tank_capacity'], $list[1]['problems'], 'ganz ohne Größe: derselbe Hinweis wie Größe 0');

        // Tage ohne Mittel bzw. nur mit Einstrahlung (aus einer Sicherung oder von Hand)
        $gas = (string)$this->call('GET', '/api/utility/gas/meters')['data'][0]['id'];
        foreach ([['2025-10-01', 1000], ['2025-11-01', 1100], ['2025-12-01', 1250]] as [$d, $c]) {
            self::assertSame(201, $this->call('POST', '/api/utility/gas/readings', ['meter_id' => $gas, 'date' => $d, 'counter' => $c])['status']);
        }
        $temps = [];
        for ($t = strtotime('2025-10-01 12:00'); $t <= strtotime('2025-11-30 12:00'); $t += 86400) {
            $temps[date('Y-m-d', $t)] = ['avg' => 5.0, 'min' => 1.0, 'max' => 9.0];
        }
        $temps['2025-11-10'] = ['min' => 1.0, 'max' => 9.0];
        $temps['2025-11-11'] = ['rad' => 1.5];
        file_put_contents($this->dataDir . '/temperatures.json', json_encode($temps));
        $r = $this->call('GET', "/api/utility/gas/meters/$gas/consumption");
        self::assertSame(200, $r['status'], substr($r['body'], 0, 400) . "\n" . $this->serverLogTail());
        $nov = array_values(array_filter((array)($r['data']['monthly'] ?? $r['data']), fn($x) => is_array($x) && ($x['ym'] ?? null) === '2025-11'))[0] ?? null;
        self::assertIsArray($nov, substr($r['body'], 0, 400));
        self::assertSame([28, 280.0], [$nov['temp_days'], (float)$nov['hdd']], 'zwei fehlende Tage: 28 × 10 Gradtage');
    }
}
