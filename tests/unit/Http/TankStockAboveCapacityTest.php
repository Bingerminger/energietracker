<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\MeterService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Ein Tank, dessen Bestand größer ist als der Tank (vertauschte Felder: Größe 1000, Bestand 5000), ist ein
 * Tippfehler und ergäbe einen Füllstand über 100 %. Abgewiesen an jeder Tür, die einen Tank anlegt oder ändert: die
 * Einrichtung (`POST /api/household/setup`, 400 `errors.household.tankAboveCapacity`, `detail.above_capacity`) und der
 * Zähler (`POST`/`PATCH …/meters`, 400 `errors.meter.initialStockAboveCapacity`). Wie bei Peilständen gelten 2 % darüber
 * als Ablesegenauigkeit (MeterService::TANK_TOLERANCE). Alles oder nichts: Nichts entsteht.
 */
#[CoversNothing]
final class TankStockAboveCapacityTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    private const LANGUAGES = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    /** @return array{status:int, body:string, data:mixed, code:?string, detail:mixed, error:?string} */
    private function call(string $method, string $path, mixed $payload = null, array $headers = []): array
    {
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json', "Origin: {$this->base}"], $headers),
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null,
            'detail' => $j['detail'] ?? null, 'error' => $j['error'] ?? null];
    }

    private static function catalog(string $lang, string $key): string
    {
        $d = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
        foreach (explode('.', $key) as $p) $d = $d[$p] ?? null;
        return (string)$d;
    }

    public function testTheSetupRejectsAStockAboveTheTankAndWritesNothing(): void
    {
        $this->startServer(['language' => 'de']);
        $before = $this->json('GET', '/api/settings')['active_utilities'];
        foreach ([['heizoel', 1000, 5000], ['pellets', '100', '900'], ['heizoel', '1000', '1020,5']] as [$u, $cap, $init]) {
            $r = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', $u], 'tanks' => [$u => ['capacity' => $cap, 'initial' => $init]]]);
            self::assertSame(400, $r['status'], "$u $cap/$init " . $r['body']);
            self::assertSame('errors.household.tankAboveCapacity', $r['code']);
            self::assertSame([$u], $r['detail']['above_capacity'] ?? null);
        }
        foreach (['strom', 'heizoel', 'pellets'] as $u) self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), "$u: nichts angelegt");
        self::assertSame($before, $this->json('GET', '/api/settings')['active_utilities'], 'Verbrauchsarten unverändert');

        // die Meldung in jeder Sprache aus dem Katalog, mit dem Namen des Tanks
        foreach (self::LANGUAGES as $lang) {
            $r = $this->call('POST', '/api/household/setup', ['utilities' => ['heizoel'], 'tanks' => ['heizoel' => ['capacity' => 1000, 'initial' => 5000]]],
                ["X-ET-Language: $lang"]);
            $label = (string)json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true)['utilityNames']['heizoel'];
            self::assertSame(str_replace('{labels}', $label, self::catalog($lang, 'errors.household.tankAboveCapacity')), $r['error'], $lang);
        }

        // voll (gleich groß) und bis 2 % darüber (Ablesegenauigkeit wie bei Peilständen): angelegt
        $ok = $this->call('POST', '/api/household/setup', ['utilities' => ['heizoel'], 'tanks' => ['heizoel' => ['capacity' => 1000, 'initial' => 1020]]]);
        self::assertSame(200, $ok['status'], $ok['body']);
        $tank = $this->json('GET', '/api/utility/heizoel/meters')[0];
        self::assertSame([1000.0, 1020.0], [(float)$tank['capacity'], (float)$tank['initial_stock']]);
        self::assertSame(1.02, MeterService::TANK_TOLERANCE);
    }

    public function testTheMeterDialogRejectsAStockAboveTheTank(): void
    {
        $this->startServer(['language' => 'de']);
        $new = $this->call('POST', '/api/utility/pellets/meters', ['name' => 'Lager', 'capacity' => 100, 'initial_stock' => 900]);
        self::assertSame(400, $new['status'], $new['body']);
        self::assertSame(str_replace(['{label}', '{stock}', '{capacity}'], ['Holzpellets', '900', '100'],
            self::catalog('de', 'errors.meter.initialStockAboveCapacity')), $new['error']);
        self::assertSame([], $this->json('GET', '/api/utility/pellets/meters'), 'nichts angelegt');

        $ok = $this->call('POST', '/api/utility/pellets/meters', ['name' => 'Lager', 'capacity' => 1000, 'initial_stock' => 900]);
        self::assertSame(201, $ok['status'], $ok['body']);
        $id = (string)$ok['data']['id'];
        // Ändern: gegen das Paar nach dem Zusammenführen, auch wenn nur die Größe sinkt
        foreach ([['capacity' => 500], ['initial_stock' => 2000], ['capacity' => 100, 'initial_stock' => 900]] as $patch) {
            $r = $this->call('PATCH', "/api/utility/pellets/meters/$id", $patch);
            self::assertSame(400, $r['status'], json_encode($patch) . ' ' . $r['body']);
        }
        $m = $this->json('GET', "/api/utility/pellets/meters/$id");
        self::assertSame([1000.0, 900.0], [(float)$m['capacity'], (float)$m['initial_stock']], 'unverändert');
        // passt: Größe und Bestand zusammen getauscht zurück; nur der Name: kein Grund zur Prüfung
        self::assertSame(200, $this->call('PATCH', "/api/utility/pellets/meters/$id", ['capacity' => 2000, 'initial_stock' => 1500])['status']);
        self::assertSame(200, $this->call('PATCH', "/api/utility/pellets/meters/$id", ['name' => 'Pelletlager'])['status']);
    }

    /** Bestand aus der Zeit vor der Regel (über der Größe gespeichert): ein Name ändert sich weiter, ohne Zwang zur Korrektur. */
    public function testAnOlderTankAboveItsSizeKeepsWorkingForOtherFields(): void
    {
        $this->startServer(['language' => 'de']);
        file_put_contents($this->dataDir . '/pellets/meters.json', json_encode([[
            'id' => 'm_alt', 'name' => 'Alt', 'icon' => '', 'active' => true, 'capacity' => 100, 'capacity_unit' => 'kg', 'initial_stock' => 900,
            'devices' => [['id' => 'd_alt', 'serial' => '', 'installed_on' => '2020-01-01', 'removed_on' => null]],
        ]]));
        $r = $this->call('PATCH', '/api/utility/pellets/meters/m_alt', ['name' => 'Lager']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame('Lager', $this->json('GET', '/api/utility/pellets/meters/m_alt')['name']);
        // der Dialog „Zähler bearbeiten“ schickt Größe und Bestand immer mit: unverändert ist kein Grund zur Prüfung
        $d = $this->call('PATCH', '/api/utility/pellets/meters/m_alt', ['name' => 'Keller', 'capacity' => 100, 'initial_stock' => 900]);
        self::assertSame(200, $d['status'], $d['body']);
        // geändert schon: dann muss das Paar passen
        self::assertSame(400, $this->call('PATCH', '/api/utility/pellets/meters/m_alt', ['capacity' => 100, 'initial_stock' => 800])['status']);
    }
}
