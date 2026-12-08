<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — „Was die App exportiert, spielt sie wieder ein.“ Ein Bestand mit Lieferungen, deren Tank es nicht mehr gibt
 * (aus einer frühen Version: Lieferungen an einem längst ersetzten Tank oder ganz ohne Tank), lief ohne Fehler, die
 * Diagnose nannte die Einträge unter System. Seine eigene Sicherung wies der Import aber ab (seit 3.13.0: 400
 * `errors.backup.invalid` mit `reference:meter_id`), ebenso einen Snapshot davon und damit auch „Beispielhaushalt
 * verlassen → Zum Stand davor“.
 *
 * Jetzt übernimmt der Import solche Einträge wie gesichert (nichts gelöscht, nichts verändert). Die Vorschau
 * (`dry_run`) nennt sie als Hinweis unter `unlinked` (Anzahl je Verbrauchsart und Topf), nicht als Problem; danach
 * nennt sie die Diagnose wie vorher, mit der Wirkung `notice`.
 */
#[CoversNothing]
final class BackupUnlinkedEntriesTest extends HttpServerTestCase
{
    /** Routen ohne Bezug zum Haushalt oder mit Abruf nach außen (wie LegacyValuesAfterUpdateTest) */
    private const SKIP = ['/api/geocode', '/api/update-check', '/api/inbox/cloud/models', '/api/inbox/local/check', '/api/docs/asset'];

    /** @return array{status:int, body:string, data:mixed, code:?string, detail:mixed} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => is_array($j) ? ($j['data'] ?? null) : null,
            'code' => is_array($j) ? ($j['code'] ?? null) : null, 'detail' => is_array($j) ? ($j['detail'] ?? null) : null];
    }

    private function file(string $rel): mixed
    {
        return json_decode((string)@file_get_contents("{$this->dataDir}/$rel"), true);
    }

    private function put(string $rel, array $data): void
    {
        file_put_contents("{$this->dataDir}/$rel", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Ein Haus mit Heizöl und Pellets, je ein Tank mit einer Lieferung über die API; dazu, wie aus einer frühen Version,
     * Lieferungen ohne ihren Tank direkt in den Dateien: zwei an einem Tank, den es nicht mehr gibt, eine ganz ohne Tank.
     *
     * @return array{heizoel: list<array<string,mixed>>, pellets: list<array<string,mixed>>} die Lieferungen, wie gespeichert
     */
    private function stockWithDeliveriesWithoutTank(): array
    {
        $this->startServer(['language' => 'de', 'active_utilities' => ['strom', 'heizoel', 'pellets']]);
        foreach (['heizoel' => ['Erdtank', 4000, 1200, 1500], 'pellets' => ['Lagerraum', 6000, 2000, 3000]] as $u => [$name, $cap, $stock, $qty]) {
            $made = $this->call('POST', "/api/utility/$u/meters", ['name' => $name, 'capacity' => $cap, 'initial_stock' => $stock, 'installed_on' => '2024-01-01']);
            self::assertSame(201, $made['status'], $made['body']);
            $d = $this->call('POST', "/api/utility/$u/deliveries", ['meter_id' => (string)$made['data']['id'], 'date' => '2024-10-07', 'quantity' => $qty, 'total_eur' => 1400]);
            self::assertSame(201, $d['status'], $d['body']);
        }
        $oil = (array)$this->file('heizoel/deliveries.json');
        $oil[] = ['id' => 'del_frueh_1', 'meter_id' => 'm_heizoel_frueher', 'date' => '2019-03-12', 'quantity' => 2100, 'total_eur' => 1390.5, 'supplier' => 'Brennstoffe Muster'];
        $oil[] = ['id' => 'del_frueh_2', 'meter_id' => 'm_heizoel_frueher', 'date' => '2019-11-04', 'quantity' => 1800, 'total_eur' => 1215];
        $oil[] = ['id' => 'del_frueh_3', 'date' => '2020-05-20', 'quantity' => 900];   // ganz ohne Tank
        $this->put('heizoel/deliveries.json', $oil);
        $pel = (array)$this->file('pellets/deliveries.json');
        $pel[] = ['id' => 'del_frueh_4', 'meter_id' => 'm_pellets_frueher', 'date' => '2019-09-30', 'quantity' => 4000, 'total_eur' => 1080];
        $this->put('pellets/deliveries.json', $pel);
        return ['heizoel' => $oil, 'pellets' => $pel];
    }

    /** @return array<string,int> Arten der Funde des Bestands (/api/health) */
    private function stockKinds(): array
    {
        $h = $this->call('GET', '/api/health')['data'];
        return (array)($h['data_issues']['kinds'] ?? []);
    }

    /** @return list<string> GET-Routen aus bootstrap.php, Platzhalter ersetzt (wie LegacyValuesAfterUpdateTest) */
    private function getRoutes(): array
    {
        $metersByUtility = [];
        foreach (['strom', 'heizoel', 'pellets'] as $u) $metersByUtility[$u] = array_column((array)$this->call('GET', "/api/utility/$u/meters")['data'], 'id');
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

    public function testABackupWithDeliveriesWithoutTheirTankRestoresAsSaved(): void
    {
        $saved = $this->stockWithDeliveriesWithoutTank();
        self::assertSame(4, $this->stockKinds()['reference'] ?? null, 'Vorbedingung: die Diagnose nennt die vier Lieferungen ohne Tank');

        $export = $this->call('GET', '/api/backup/export');
        self::assertSame(200, $export['status']);
        $dry = $this->call('POST', '/api/backup/import?dry_run=1', $export['data']);
        self::assertSame(200, $dry['status'], 'die eigene Sicherung spielt sich ein: ' . substr($dry['body'], 0, 600));
        self::assertSame([], $dry['data']['problems'] ?? null);
        self::assertSame(['heizoel' => ['deliveries' => 3], 'pellets' => ['deliveries' => 1]], $dry['data']['unlinked'] ?? null,
            'die Vorschau nennt die Einträge ohne Tank je Verbrauchsart und Topf');

        $imp = $this->call('POST', '/api/backup/import', $export['data']);
        self::assertSame(200, $imp['status'], substr($imp['body'], 0, 600));
        self::assertSame(['heizoel' => ['deliveries' => 3], 'pellets' => ['deliveries' => 1]], $imp['data']['unlinked'] ?? null);
        self::assertSame($saved['heizoel'], $this->file('heizoel/deliveries.json'), 'Heizöl: wie gesichert, nichts gelöscht, nichts verändert');
        self::assertSame($saved['pellets'], $this->file('pellets/deliveries.json'), 'Pellets: wie gesichert');

        // danach wie vorher unter System: vier Verweise, als Hinweis (die Sicherung davon spielt sich ein)
        self::assertSame(4, $this->stockKinds()['reference'] ?? null);
        $diag = array_values(array_filter((array)$this->call('GET', '/api/diagnostics')['data']['data_issues'], fn($i) => str_ends_with((string)$i['pot'], '/deliveries')));
        self::assertSame(['heizoel/deliveries' => 3, 'pellets/deliveries' => 1], array_count_values(array_column($diag, 'pot')), json_encode($diag));
        foreach ($diag as $i) self::assertSame([['reference:meter_id'], 'notice'], [$i['problems'], $i['effect']], json_encode($i));

        // die App rechnet weiter: keine Leseroute antwortet mit einem Serverfehler
        foreach ($this->getRoutes() as $path) {
            $r = $this->call('GET', $path);
            self::assertLessThan(500, $r['status'], "$path: " . substr($r['body'], 0, 300) . "\n" . $this->serverLogTail());
        }
    }

    /** Ein Snapshot geht denselben Weg: Er kommt samt den Lieferungen ohne Tank zurück. */
    public function testASnapshotWithSuchEntriesComesBack(): void
    {
        $saved = $this->stockWithDeliveriesWithoutTank();
        $snap = $this->call('POST', '/api/backup/snapshot');
        self::assertSame(200, $snap['status'], $snap['body']);
        $name = (string)$snap['data']['file'];
        // danach geändert: eine Lieferung weniger
        $this->put('heizoel/deliveries.json', array_slice($saved['heizoel'], 0, 1));
        $r = $this->call('POST', '/api/backup/snapshots/' . rawurlencode($name) . '/restore');
        self::assertSame(200, $r['status'], substr($r['body'], 0, 600));
        self::assertSame($saved['heizoel'], $this->file('heizoel/deliveries.json'));
        self::assertSame($saved['pellets'], $this->file('pellets/deliveries.json'));
    }

    /**
     * „Beispielhaushalt verlassen → Zum Stand davor“ spielt den Snapshot von vor dem Beispiel ein. Bisher scheiterte das an
     * den Lieferungen ohne Tank, und das Haus blieb das Beispiel.
     */
    public function testLeavingTheSampleHouseholdBringsSuchEntriesBack(): void
    {
        $saved = $this->stockWithDeliveriesWithoutTank();
        $load = $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin']);
        self::assertSame(200, $load['status'], substr($load['body'], 0, 400));
        self::assertNotSame($saved['heizoel'], $this->file('heizoel/deliveries.json') ?? [], 'Vorbedingung: das Beispiel ersetzt den Haushalt');
        $r = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $r['status'], substr($r['body'], 0, 600));
        self::assertSame($saved['heizoel'], $this->file('heizoel/deliveries.json'));
        self::assertSame($saved['pellets'], $this->file('pellets/deliveries.json'));
        self::assertNull($this->call('GET', '/api/settings')['data']['demo_household'] ?? null, 'kein Beispiel mehr');
    }
}
