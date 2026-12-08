<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — `PATCH` eines Vertrags mit einer Zähler-Kennung, die keinen Zähler meint, ist `400`
 * `errors.common.meterNotFound`, dieselbe Antwort wie bei `null` und `''`: auch `0`, `"0"` und `0.0`, auch am Vertrag
 * einer Gruppe. Bisher übersprang die Prüfung diese drei Schreibweisen (`!empty`), der Vertrag hing danach am Zähler „0“,
 * den es nicht gibt: Er fiel aus Saldo und Vertragsübersicht, und der eigene Export spielte sich nicht mehr ein.
 */
#[CoversNothing]
final class ContractMeterIdEndpointTest extends HttpServerTestCase
{
    /** Körper unverändert senden: `json_encode(0.0)` ergäbe `0`, gefragt ist auch die Schreibweise `0.0`. */
    private function raw(string $method, string $path, string $body): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'], $body);
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'code' => is_array($j) ? ($j['code'] ?? null) : null, 'data' => is_array($j) ? ($j['data'] ?? null) : null];
    }

    /** @return array<string,string> Schreibweise → Körper */
    private static function noMeter(): array
    {
        return ['"0"' => '{"meter_id": "0"}', '0' => '{"meter_id": 0}', '0.0' => '{"meter_id": 0.0}', '-0.0' => '{"meter_id": -0.0}',
                'null' => '{"meter_id": null}', '""' => '{"meter_id": ""}'];
    }

    public function testEveryIdThatMeansNoMeterIsRejectedLikeNull(): void
    {
        $this->startServer();
        $gas = (string)$this->json('GET', '/api/utility/gas/meters')[0]['id'];
        $made = $this->raw('POST', '/api/utility/gas/contracts', (string)json_encode(['meter_id' => $gas, 'provider' => 'Gaswerk Probe',
            'start' => '2024-01-01', 'end' => '2029-12-31', 'auto_renews' => false, 'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 10.5]]]));
        self::assertSame(201, $made['status'], json_encode($made));
        $c = (string)$made['data']['id'];
        foreach (self::noMeter() as $what => $body) {
            $r = $this->raw('PATCH', "/api/utility/gas/contracts/$c", $body);
            self::assertSame([400, 'errors.common.meterNotFound'], [$r['status'], $r['code']], "meter_id $what: " . json_encode($r));
            $r = $this->raw('PATCH', "/api/utility/gas/contracts/$c", substr($body, 0, -1) . ', "notes": "neu"}');
            self::assertSame([400, 'errors.common.meterNotFound'], [$r['status'], $r['code']], "meter_id $what mit Notiz: " . json_encode($r));
        }
        // der Vertrag hängt unverändert am Zähler, und der eigene Export spielt sich ein
        $stored = json_decode((string)file_get_contents($this->dataDir . '/gas/contracts.json'), true);
        self::assertSame([$gas, ''], [$stored[0]['meter_id'] ?? null, (string)($stored[0]['notes'] ?? '')], 'nichts gespeichert');
        self::assertSame([$c], array_column((array)$this->json('GET', "/api/utility/gas/contracts?meter_id=$gas"), 'id'));
        $export = $this->request('GET', '/api/backup/export?attachments=0', ["Origin: {$this->base}"]);
        self::assertSame(200, $export['status']);
        $dry = $this->raw('POST', '/api/backup/import?dry_run=1', $export['body']);
        self::assertSame(200, $dry['status'], 'eigener Export spielt sich ein: ' . json_encode($dry));

        // ein Zähler, den es gibt, geht weiter (auch eine Zahl als Kennung wird Text)
        $second = (string)$this->raw('POST', '/api/utility/gas/meters', '{"name": "Anbau", "installed_on": "2024-01-01"}')['data']['id'];
        $moved = $this->raw('PATCH', "/api/utility/gas/contracts/$c", (string)json_encode(['meter_id' => $second]));
        self::assertSame([200, $second], [$moved['status'], $moved['data']['meter_id'] ?? null], json_encode($moved));
    }

    /** Am Vertrag einer Gruppe darf der Zähler leer bleiben (null, ''), „0“ meint aber einen Zähler und ist 400. */
    public function testAGroupContractTakesNullButNotZero(): void
    {
        $this->startServer();
        $gas = (string)$this->json('GET', '/api/utility/gas/meters')[0]['id'];
        $second = (string)$this->raw('POST', '/api/utility/gas/meters', '{"name": "Anbau", "installed_on": "2024-01-01"}')['data']['id'];
        $g = (string)$this->raw('POST', '/api/utility/gas/meter-groups/merge', (string)json_encode(['meter_ids' => [$gas, $second], 'name' => 'Haus']))['data']['group']['id'];
        $gc = $this->raw('POST', '/api/utility/gas/contracts', (string)json_encode(['meter_group_id' => $g, 'provider' => 'Gaswerk Probe',
            'start' => '2030-01-01', 'working_prices' => [['from' => '2030-01-01', 'ct_per_kwh' => 10.5]]]));
        self::assertSame(201, $gc['status'], json_encode($gc));
        $id = (string)$gc['data']['id'];
        foreach (['"0"' => '{"meter_id": "0"}', '0' => '{"meter_id": 0}', '0.0' => '{"meter_id": 0.0}'] as $what => $body) {
            $r = $this->raw('PATCH', "/api/utility/gas/contracts/$id", $body);
            self::assertSame([400, 'errors.common.meterNotFound'], [$r['status'], $r['code']], "Gruppe, meter_id $what: " . json_encode($r));
        }
        $stored = array_values(array_filter((array)json_decode((string)file_get_contents($this->dataDir . '/gas/contracts.json'), true), fn($x) => ($x['id'] ?? '') === $id))[0];
        self::assertSame([$g, null], [$stored['meter_group_id'] ?? null, $stored['meter_id'] ?? null], 'der Gruppenvertrag bleibt, wie er war');
        $ok = $this->raw('PATCH', "/api/utility/gas/contracts/$id", '{"meter_id": null, "notes": "Gruppe"}');
        self::assertSame([200, $g], [$ok['status'], $ok['data']['meter_group_id'] ?? null], json_encode($ok));
    }
}
