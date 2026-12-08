<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Storage\ResultCache;
use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.14.0 (Paket B3) — Umzug aus einer anderen App am echten Server: nur Verwalter (auch der Trockenlauf), der
 * Trockenlauf fragt die gemerkten Ergebnisse (B1) weder ab noch füllt er sie, die nächste Anfrage zeigt dasselbe wie
 * davor; der echte Lauf schreibt Stände und einen Snapshot und macht die gemerkten Ergebnisse ungültig.
 */
final class HouseholdImportEndpointTest extends HttpServerTestCase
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

    private static function move(string $meter): string
    {
        return json_encode(['csv' => "Datum;Gas\n01.05.2025;2040\n01.06.2025;2105,5\n01.07.2025;2160\n",
            'mapping' => ['form' => 'wide', 'skip_rows' => 1, 'date_col' => 0, 'value_cols' => [1]],
            'series' => [['key' => 'Gas', 'utility' => 'gas', 'meter_id' => $meter]]]);
    }

    public function testTheDryRunLeavesTheResultCacheAloneAndTheRealRunInvalidatesIt(): void
    {
        $this->startServer(['language' => 'de'], ['ET_LOG_DEST' => 'file', 'ET_LOG_LEVEL' => 'debug', 'ET_WEATHER' => 'off']);
        $h = ['Content-Type: application/json'];
        $meter = (string)$this->json('GET', '/api/utility/gas/meters')[0]['id'];
        foreach (['2025-01-01' => 1000, '2025-02-01' => 1310, '2025-03-01' => 1590, '2025-04-01' => 1800] as $d => $c) {
            $r = $this->request('POST', '/api/utility/gas/readings', $h, json_encode(['meter_id' => $meter, 'date' => $d, 'counter' => $c, 'confirm' => true]));
            self::assertSame(201, $r['status'], $r['body']);
        }
        usleep((int)((ResultCache::SETTLE_SECONDS + 1.1) * 1_000_000));
        $path = "/api/utility/gas/meters/$meter/consumption";
        $warm = $this->request('GET', $path)['body'];
        self::assertNotSame([], glob($this->dataDir . '/cache/r*.json') ?: [], 'gemerkt');
        $files = glob($this->dataDir . '/cache/r*.json') ?: [];

        $dry = $this->request('POST', '/api/household/import-csv?dry_run=1', $h, self::move($meter));
        self::assertSame(200, $dry['status'], $dry['body']);
        self::assertSame(3, json_decode($dry['body'], true)['data']['totals']['readings']);
        $log = $this->cacheLog();
        self::assertSame(['hits' => 0, 'misses' => 0, 'stored' => 0], array_intersect_key(end($log), ['hits' => 0, 'misses' => 0, 'stored' => 0]),
            'Trockenlauf: weder gelesen noch gerechnet noch gemerkt');
        self::assertSame($files, glob($this->dataDir . '/cache/r*.json') ?: []);
        $after = $this->request('GET', $path)['body'];
        self::assertSame($warm, $after, 'die nächste Anfrage: dasselbe wie davor');
        $log = $this->cacheLog();
        self::assertGreaterThan(0, end($log)['hits']);

        // der echte Lauf: Stände und Snapshot geschrieben, die nächste Ansicht rechnet neu
        $real = $this->request('POST', '/api/household/import-csv', $h, self::move($meter));
        self::assertSame(200, $real['status'], $real['body']);
        $data = json_decode($real['body'], true)['data'];
        self::assertStringStartsWith('pre-import-', $data['snapshot']);
        self::assertFileExists($this->dataDir . '/backups/' . $data['snapshot']);
        $new = json_decode($this->request('GET', $path)['body'], true)['data'];
        $rows = $new['monthly'] ?? $new;
        self::assertContains('2025-06', array_column($rows, 'ym'), 'der Monat der umgezogenen Stände');
        $log = $this->cacheLog();
        self::assertSame(0, end($log)['hits'], 'nach dem Umzug kein alter Treffer');
        // der Snapshot steht in der Liste mit seinem Anlass
        $snaps = array_column($this->json('GET', '/api/backup/snapshots'), 'reason', 'name');
        self::assertSame('import', $snaps[$data['snapshot']] ?? null);
    }

    public function testOnlyAdminsMove(): void
    {
        $this->startServer();
        $r = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'Verwalter-Probe-7']));
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        $admin = ['Cookie: et_session=' . ($m[1] ?? '')];
        $this->json('POST', '/api/users', ['name' => 'Kim', 'password' => 'kims-passwort-4', 'role' => 'member'], $admin);
        $l = $this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => 'Kim', 'password' => 'kims-passwort-4']));
        preg_match('/et_session=([^;]+)/', $l['headers']['set-cookie'] ?? '', $mm);
        $member = ['Cookie: et_session=' . ($mm[1] ?? '')];
        $meter = (string)$this->json('GET', '/api/utility/gas/meters', null, $admin)[0]['id'];
        foreach (['?dry_run=1', ''] as $q) {
            $res = $this->request('POST', "/api/household/import-csv$q", array_merge(['Content-Type: application/json'], $member), self::move($meter));
            self::assertSame([403, 'errors.auth.adminOnly'], [$res['status'], json_decode($res['body'], true)['code'] ?? null], $q);
        }
        $res = $this->request('POST', '/api/household/import-csv?dry_run=1', array_merge(['Content-Type: application/json'], $admin), self::move($meter));
        self::assertSame(200, $res['status'], $res['body']);
    }
}
