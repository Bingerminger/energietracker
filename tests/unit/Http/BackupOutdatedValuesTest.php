<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.14.0 — „Was die App exportiert, spielt sie wieder ein“ auch für Werte, die eine ältere Version gespeichert hat und
 * die die Schreibwege heute abweisen (ein Stand im Jahr 0150, ein Wahrheitswert „womöglich“, eine Notiz als Objekt, ein
 * Fälligkeitstag 40, eine Temperatur „warm“ …). Der Bestand liest sie seit 3.13.0 ohne Fehler (FieldRules::view) und
 * nennt sie in der Diagnose; seine eigene Sicherung wies der Import bis 3.13 aber ab, ebenso jeden Snapshot davon und
 * damit „Beispielhaushalt verlassen → Zum Stand davor“ (das Haus blieb das Beispiel).
 *
 * Jetzt übernimmt der Import jeden Wert, den der Bestand meldet (DataIssues::findingsOf), wie gesichert und zählt die
 * Einträge unter `outdated` (Topf → Anzahl); die Vorschau nennt sie als Hinweis. Schutz: je Art ein Haus mit genau diesem
 * Fund → Export → Einspielen → jede GET-Route ohne Serverfehler. Abgewiesen bleiben Fehler der Form (Eintrag kein Objekt,
 * fehlender Pflichtteil, doppelte Kennung).
 */
#[CoversNothing]
final class BackupOutdatedValuesTest extends HttpServerTestCase
{
    /** Routen ohne Bezug zum Haushalt oder mit Abruf nach außen (wie LegacyValuesAfterUpdateTest) */
    private const SKIP = ['/api/geocode', '/api/update-check', '/api/inbox/cloud/models', '/api/inbox/local/check', '/api/docs/asset'];

    /** @return array{status:int, body:string, data:mixed} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => is_array($j) ? ($j['data'] ?? null) : null];
    }

    private function ok(string $method, string $path, mixed $payload = null, int $status = 200): mixed
    {
        $r = $this->call($method, $path, $payload);
        self::assertSame($status, $r['status'], "$method $path: " . substr($r['body'], 0, 500));
        return $r['data'];
    }

    private function file(string $rel): mixed
    {
        return json_decode((string)@file_get_contents("{$this->dataDir}/$rel"), true);
    }

    private function put(string $rel, mixed $data): void
    {
        file_put_contents("{$this->dataDir}/$rel", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** Ein Haus über die API: Strom mit zwei Ständen und Vertrag, ein Tank mit Lieferung, ein Termin, Temperaturen. */
    private function household(): void
    {
        $this->startServer(['language' => 'de', 'active_utilities' => ['strom', 'heizoel']]);
        $strom = (string)$this->ok('GET', '/api/utility/strom/meters')[0]['id'];
        foreach (['2024-01-02' => 18000, '2024-07-01' => 19650] as $d => $c) {
            $this->ok('POST', '/api/utility/strom/readings', ['meter_id' => $strom, 'date' => $d, 'counter' => $c], 201);
        }
        $this->ok('POST', '/api/utility/strom/contracts', ['meter_id' => $strom, 'provider' => 'Stadtwerk Muster', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 30]], 'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 80]]], 201);
        $tank = (string)$this->ok('POST', '/api/utility/heizoel/meters', ['name' => 'Erdtank', 'capacity' => 4000, 'initial_stock' => 900, 'installed_on' => '2024-01-01'], 201)['id'];
        $this->ok('POST', '/api/utility/heizoel/deliveries', ['meter_id' => $tank, 'date' => '2024-10-07', 'quantity' => 1500, 'total_eur' => 1400], 201);
        $this->ok('POST', '/api/reminders', ['title' => 'Wartung Therme', 'next_due' => '2027-03-01'], 201);
        $this->put('temperatures.json', ['2024-01-10' => ['avg' => 1.5, 'min' => -2, 'max' => 4], '2024-01-11' => ['avg' => 2.5, 'min' => -1, 'max' => 5]]);
        $this->ok('PATCH', '/api/settings', ['setup_pending' => false]);
    }

    /**
     * Jeder Topf je Verbrauchsart, die Temperaturen, Termine und ausgeblendeten Empfehlungen stehen nach dem Einspielen
     * genau so da wie in der Sicherung (wie JSON sie schreibt). Ein Topf, der nur Werte nach älteren Regeln trägt, darf
     * nicht ausgelassen werden (sonst bliebe still der Stand davor oder ein leerer Topf).
     *
     * @param array<string,mixed> $export
     */
    private function assertRestoredAsSaved(array $export): void
    {
        $json = fn(mixed $v): mixed => json_decode((string)json_encode($v), true);
        foreach ((array)$export['utilities'] as $u => $pots) {
            foreach ((array)$pots as $pot => $rows) self::assertSame($json($rows), $this->file("$u/$pot.json") ?? [], "$u/$pot wie gesichert");
        }
        foreach (['temperatures', 'reminders', 'recommendations_dismissed'] as $top) {
            if (array_key_exists($top, $export)) self::assertSame($json($export[$top]), $this->file("$top.json") ?? [], "$top wie gesichert");
        }
    }

    /** @param callable(array): array $f eine Datei des Datenordners ändern, wie es eine ältere Version gespeichert hätte */
    private function change(string $rel, callable $f): void
    {
        $this->put($rel, $f((array)$this->file($rel)));
    }

    /**
     * Fall → [Datei, Änderung, Topf im Bericht, Art im Bestand]. Je Art, die der Bestand an gespeicherten Daten melden
     * kann (BackupUnlinkedKindsTest prüft, dass jede einen Fall hat).
     *
     * @return array<string, array{0:string, 1:callable(array): array, 2:string, 3:string}>
     */
    public static function kinds(): array
    {
        $row = fn(int $i, array $set) => function (array $rows) use ($i, $set): array { $rows[$i] = array_merge($rows[$i], $set); return $rows; };
        return [
            'bool: Wahrheitswert „womöglich“'         => ['strom/readings.json', $row(0, ['is_estimated' => 'womöglich']), 'strom/readings', 'bool'],
            'date: Vertragsende „31.12.2024“'          => ['strom/contracts.json', $row(0, ['end' => '31.12.2024']), 'strom/contracts', 'date'],
            'date_range: Stand im Jahr 0150'           => ['strom/readings.json', $row(0, ['date' => '0150-01-02']), 'strom/readings', 'date_range'],
            'counter: Stand „elf“'                     => ['strom/readings.json', $row(1, ['counter' => 'elf']), 'strom/readings', 'counter'],
            'number: Lieferung mit negativem Betrag'   => ['heizoel/deliveries.json', $row(0, ['total_eur' => -7.5]), 'heizoel/deliveries', 'number'],
            'number: Tankbestand 10^300'               => ['heizoel/meters.json', $row(0, ['initial_stock' => 1e300]), 'heizoel/meters', 'number'],
            'text: Notiz als Objekt'                   => ['strom/readings.json', $row(0, ['note' => ['text' => 'alt']]), 'strom/readings', 'text'],
            'list: Preisliste als Text'                => ['strom/contracts.json', $row(0, ['working_prices' => 'x']), 'strom/contracts', 'list'],
            'list: Geräte des Zählers als Text'        => ['strom/meters.json', $row(0, ['devices' => 'x']), 'strom/meters', 'list'],
            'object: Wasserblock als Liste'            => ['strom/contracts.json', $row(0, ['trinkwasser' => [1, 2]]), 'strom/contracts', 'object'],
            // v3.15.0 (B-12) — Uhrzeit des Pushs um Mitternacht
            'time: Uhrzeit „24:00“'                    => ['strom/readings.json', $row(0, ['time_of_day' => '24:00']), 'strom/readings', 'time'],
            'too_long: Notiz über 2.000 Zeichen'       => ['strom/readings.json', $row(0, ['note' => str_repeat('Keller, Regal links. ', 100)]), 'strom/readings', 'too_long'],
            'text: Termintitel als Liste'              => ['reminders.json', $row(0, ['title' => ['Kamin']]), 'reminders', 'text'],
            'setting: Fälligkeitstag 40'               => ['settings.json', fn(array $s) => ['advance_due_day' => 40] + $s, 'settings', 'setting'],
            'setting: Prognosemodell als Liste'        => ['settings.json', fn(array $s) => ['forecast_model' => []] + $s, 'settings', 'setting'],
            'entry: Temperatur am Tag 2024-13-01'      => ['temperatures.json', fn(array $t) => $t + ['2024-13-01' => ['avg' => 1, 'min' => 0, 'max' => 2]], 'temperatures', 'entry'],
            'value: Temperatur „warm“'                 => ['temperatures.json', fn(array $t) => array_merge($t, ['2024-01-10' => ['avg' => 'warm', 'min' => 0, 'max' => 2]]), 'temperatures', 'value'],
            'value: Einstrahlung „hell“ (zwei Tage)'   => ['temperatures.json', fn(array $t) => ['2024-01-10' => $t['2024-01-10'] + ['rad' => 'hell'], '2024-01-11' => $t['2024-01-11'] + ['rad' => 'hell']], 'temperatures', 'value'],
            'date: zwei ausgeblendete Empfehlungen bis „bald“' => ['recommendations_dismissed.json', fn(array $r) => ['rec_t8' => 'bald', 'rec_t9' => 'nie'], 'recommendations_dismissed', 'date'],
        ];
    }

    /** Jede Art, die der Import wie gesichert übernimmt (BackupUnlinkedKindsTest::stockKinds), hat oben einen Fall mit Lesewegen. */
    public function testEveryKindTheImportTakesAsSavedHasACaseWithTheReadRoutes(): void
    {
        $asSaved = [];
        foreach (\Energietracker\Tests\Services\BackupUnlinkedKindsTest::stockKinds() as [, $kind, $outcome]) {
            if ($outcome === 'imports' && !in_array($kind, ['reference', 'tank_capacity'], true)) $asSaved[$kind] = true;
        }
        $here = [];
        foreach (self::kinds() as [, , , $kind]) $here[$kind] = true;
        ksort($asSaved);
        ksort($here);
        // Verweise und Tankgröße prüfen BackupUnlinkedEntriesTest und TankWithoutSizeEndpointTest über alle Lesewege
        self::assertSame(array_keys($asSaved), array_keys($here));
    }

    #[DataProvider('kinds')]
    public function testAHouseWithThisValueRestoresItsOwnBackupAndNoReadBreaks(string $rel, callable $f, string $pot, string $kind): void
    {
        $this->household();
        $this->change($rel, $f);
        $saved = $this->file($rel);
        $before = $this->ok('GET', '/api/health')['data_issues'];
        self::assertGreaterThanOrEqual(1, $before['kinds'][$kind] ?? 0, "Vorbedingung: der Bestand meldet $kind " . json_encode($before));

        $export = $this->ok('GET', '/api/backup/export');
        // in ein leeres Haus („Neu anfangen → Ganz leer“): Jeder Topf muss aus der Sicherung kommen, nicht stehen geblieben sein
        $this->ok('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU']);
        self::assertSame(0, $this->ok('GET', '/api/health')['data_issues']['count'] ?? null, 'Vorbedingung: leeres Haus ohne Fund');
        $dry = $this->call('POST', '/api/backup/import?dry_run=1', $export);
        self::assertSame(200, $dry['status'], 'die eigene Sicherung spielt sich ein: ' . substr($dry['body'], 0, 600));
        // zwei Tage mit unbrauchbarer Einstrahlung, zwei ausgeblendete Empfehlungen zählen zwei (bis 3.13 endete die Prüfung
        // nach dem ersten)
        $rows = ($pot === 'temperatures' && isset($saved['2024-01-11']['rad'])) || $pot === 'recommendations_dismissed' ? 2 : 1;
        self::assertSame([$pot => $rows], $dry['data']['outdated'] ?? null, 'die Vorschau zählt den Eintrag');
        $imp = $this->ok('POST', '/api/backup/import', $export);
        self::assertSame([$pot => $rows], $imp['outdated'] ?? null);
        $this->assertRestoredAsSaved($export);
        if ($rel !== 'settings.json') self::assertSame($saved, $this->file($rel), 'wie gesichert');
        else foreach (array_intersect_key((array)$saved, ['advance_due_day' => 1, 'forecast_model' => 1]) as $k => $v) self::assertSame($v, $this->file($rel)[$k] ?? null, "Einstellung $k wie gesichert");
        self::assertSame($before, $this->ok('GET', '/api/health')['data_issues'], 'danach dieselben Funde unter System');

        // Schutz: keine Leseroute antwortet mit einem Serverfehler
        $broken = [];
        foreach ($this->getRoutes() as $path) {
            $r = $this->call('GET', $path);
            if ($r['status'] === 0 || $r['status'] >= 500) $broken[] = "$path → {$r['status']} " . substr($r['body'], 0, 200);
        }
        self::assertSame([], $broken, $this->serverLogTail());
    }

    /** Fehler der Form bleiben abgewiesen: Eintrag kein Objekt, fehlender Pflichtteil, doppelte Kennung. */
    public function testStructuralErrorsStayRejected(): void
    {
        $this->household();
        $export = $this->ok('GET', '/api/backup/export');
        foreach ([
            'not_an_object' => function (array $d): array { $d['utilities']['strom']['readings'][] = 'kaputt'; return $d; },
            'missing'       => function (array $d): array { unset($d['utilities']['heizoel']['deliveries'][0]['quantity']); return $d; },
            'duplicate_id'  => function (array $d): array { $d['utilities']['strom']['readings'][1]['id'] = $d['utilities']['strom']['readings'][0]['id']; return $d; },
        ] as $kind => $f) {
            $r = $this->call('POST', '/api/backup/import?dry_run=1', $f($export));
            self::assertSame(400, $r['status'], "$kind: " . substr($r['body'], 0, 300));
            $kinds = array_map(fn($p) => explode(':', (string)$p['problem'], 2)[0], (array)(json_decode($r['body'], true)['detail']['problems'] ?? []));
            self::assertContains($kind, $kinds, $r['body']);
        }
    }

    /**
     * „Beispielhaushalt verlassen → Zum Stand davor“ mit einem Stand aus einer älteren Version (Jahr 0150): bisher 400, das
     * Haus blieb das Beispiel. Jetzt kommt das eigene Haus zurück, mit dem Stand, wie er gespeichert war.
     */
    public function testLeavingTheSampleBringsBackAHouseWithAnOldValue(): void
    {
        $this->household();
        $this->change('strom/readings.json', function (array $r): array { $r[0]['date'] = '0150-01-02'; return $r; });
        $saved = $this->file('strom/readings.json');
        $this->ok('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin']);
        self::assertNotSame($saved, $this->file('strom/readings.json'), 'Vorbedingung: das Beispiel ersetzt den Haushalt');
        $r = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $r['status'], substr($r['body'], 0, 600));
        self::assertSame($saved, $this->file('strom/readings.json'), 'das eigene Haus ist zurück, der Stand wie gespeichert');
        self::assertNull($this->ok('GET', '/api/settings')['demo_household'] ?? null, 'kein Beispiel mehr');
    }

    /** @return list<string> GET-Routen aus bootstrap.php, Platzhalter ersetzt (wie LegacyValuesAfterUpdateTest) */
    private function getRoutes(): array
    {
        $metersByUtility = [];
        foreach (['gas', 'strom', 'wasser', 'heizoel'] as $u) $metersByUtility[$u] = array_column((array)$this->call('GET', "/api/utility/$u/meters")['data'], 'id');
        preg_match_all("/\\\$r->get\\('([^']+)'/", (string)file_get_contents(dirname(__DIR__, 3) . '/src/bootstrap.php'), $m);
        $out = [];
        foreach ($m[1] as $route) {
            if (in_array($route, self::SKIP, true)) continue;
            $params = preg_match_all('/\{([a-z]+)\}/', $route, $pm) ? $pm[1] : [];
            if (array_diff($params, ['utility', 'id']) !== []) continue;
            if (in_array('id', $params, true) && !str_contains($route, '/meters/{id}')) continue;
            if ($params === []) { $out[] = $route; continue; }
            foreach ($metersByUtility as $u => $ids) {
                $r = str_replace('{utility}', $u, $route);
                if (!str_contains($r, '{id}')) { $out[] = $r; continue; }
                foreach ($ids as $id) $out[] = str_replace('{id}', (string)$id, $r);
            }
        }
        return array_values(array_unique($out));
    }
}
