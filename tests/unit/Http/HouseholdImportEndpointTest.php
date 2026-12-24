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
        // v3.15.0 (Paket P6) — das Format erkennen ebenso nur für Verwalter
        $res = $this->request('POST', '/api/household/import-format', array_merge(['Content-Type: application/json'], $member), json_encode(['csv' => "a;b\n"]));
        self::assertSame([403, 'errors.auth.adminOnly'], [$res['status'], json_decode($res['body'], true)['code'] ?? null]);
    }

    /** @return array<string,string> Pfad → Prüfsumme aller Dateien im Datenordner (ohne Protokolle) */
    private function hashes(): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dataDir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $rel = substr((string)$f->getPathname(), strlen($this->dataDir));
            if ($f->isFile() && !str_starts_with($rel, '/logs/')) $out[$rel] = (string)md5_file((string)$f->getPathname());
        }
        ksort($out);
        return $out;
    }

    /**
     * v3.15.0 (Paket P6) — POST /api/household/import-format: Der eigene Export dieser Version (über die API geholt)
     * ist erkannt, samt vorbelegter Zuordnung; eine fremde Datei passt zu keiner Vorlage (200, `format` null). Die
     * Erkennung schreibt nichts, auch keine Sicherung. Leere oder falsch geformte Eingaben: 400.
     */
    public function testTheFormatOfTheOwnExportIsRecognisedWithoutWriting(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        $h = ['Content-Type: application/json'];
        $meter = (string)$this->json('GET', '/api/utility/strom/meters')[0]['id'];
        foreach (['2025-01-01' => 1000, '2025-02-01' => 1310.5] as $d => $c) {
            $r = $this->request('POST', '/api/utility/strom/readings', $h, json_encode(['meter_id' => $meter, 'date' => $d, 'counter' => $c, 'confirm' => true]));
            self::assertSame(201, $r['status'], $r['body']);
        }
        $csv = $this->request('GET', '/api/export/strom/readings.csv')['body'];
        $before = $this->hashes();
        $r = $this->request('POST', '/api/household/import-format', $h, json_encode(['csv' => $csv]));
        self::assertSame(200, $r['status'], $r['body']);
        $f = json_decode($r['body'], true)['data']['format'];
        self::assertSame(['own-readings-csv1-13', 'Ablesungen aus dem Energietracker (CSV-Format 1)', 1, 4],
            [$f['id'], $f['name'], $f['mapping']['meter_col'], $f['mapping']['value_col']]);
        $r = $this->request('POST', '/api/household/import-format', $h, json_encode(['csv' => "Datum;Strom\n01.03.2026;1000,5\n"]));
        self::assertSame([200, ['format' => null]], [$r['status'], json_decode($r['body'], true)['data']]);
        self::assertSame($before, $this->hashes(), 'nichts geschrieben');
        foreach ([['csv' => ''], ['csv' => ['a']], []] as $bad) {
            $r = $this->request('POST', '/api/household/import-format', $h, json_encode($bad));
            self::assertSame(400, $r['status'], json_encode($bad) . ' ' . $r['body']);
        }
    }
}
