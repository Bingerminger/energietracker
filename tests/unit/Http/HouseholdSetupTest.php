<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Onboarding O1, Baustein 2) — `POST /api/household/setup` legt den Haushalt an, den die Einrichtung
 * gewählt hat: je Verbrauchsart ohne Zähler genau einen (übersetzter Standardname), je Lieferart einen Tank (Größe und
 * Anfangsbestand Pflicht wie im Dialog „Neuer Zähler“), und setzt `active_utilities`. Idempotent, alles oder nichts,
 * nur Verwalter, nicht von fremden Seiten.
 */
#[CoversNothing]
final class HouseholdSetupTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:string, data:mixed, code:?string, detail:mixed} */
    private function call(string $method, string $path, mixed $payload = null, array $headers = []): array
    {
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json', "Origin: {$this->base}"], $headers),
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null, 'detail' => $j['detail'] ?? null];
    }

    private static function catalog(string $lang, string $key): string
    {
        $d = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
        foreach (explode('.', $key) as $p) $d = $d[$p] ?? null;
        return (string)$d;
    }

    public function testElectricityWaterAndPelletsGiveTwoMetersAndATank(): void
    {
        $this->startServer(['language' => 'de']);
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['pellets', 'wasser', 'strom'],
            'tanks' => ['pellets' => ['capacity' => '5000', 'initial' => 1200]]], ['X-ET-Language: de']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['strom', 'wasser', 'pellets'], $r['data']['active_utilities'], 'Reihenfolge der Verbrauchsarten');
        self::assertSame(['strom', 'wasser', 'pellets'], array_column($r['data']['created'], 'utility'));
        self::assertSame([], $r['data']['existing']);

        $strom = $this->json('GET', '/api/utility/strom/meters');
        $wasser = $this->json('GET', '/api/utility/wasser/meters');
        $pellets = $this->json('GET', '/api/utility/pellets/meters');
        self::assertSame([1, 1, 1], [count($strom), count($wasser), count($pellets)]);
        self::assertSame(['Hauptzähler', 'Hauptzähler', 'Pelletlager'], [$strom[0]['name'], $wasser[0]['name'], $pellets[0]['name']]);
        self::assertSame([5000.0, 1200.0, 'kg'], [(float)$pellets[0]['capacity'], (float)$pellets[0]['initial_stock'], $pellets[0]['capacity_unit']]);
        self::assertArrayNotHasKey('capacity', $strom[0], 'ein Zähler mit Ständen hat keinen Tank');
        foreach (['gas', 'fernwaerme', 'heizoel', 'pv_einspeisung', 'pv_erzeugung', 'waerme'] as $u) {
            self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), "$u: nicht gewählt, kein Zähler");
        }
        self::assertSame(['strom', 'wasser', 'pellets'], $this->json('GET', '/api/settings')['active_utilities']);
        // die Zähler gehen in die Erfassung (zwei mit Ständen; der Tank über Lieferungen)
        self::assertSame(['strom', 'wasser'], array_column($this->json('GET', '/api/readings-overview')['rows'], 'utility'));
    }

    public function testASecondCallAddsNothingAndKeepsWhatIsThere(): void
    {
        $this->startServer(['language' => 'de']);
        $first = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']]);
        self::assertSame(200, $first['status'], $first['body']);
        $id = (string)$first['data']['created'][0]['id'];
        $this->call('PATCH', "/api/utility/strom/meters/$id", ['name' => 'Haus']);
        $again = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'gas']]);
        self::assertSame(200, $again['status'], $again['body']);
        self::assertSame(['gas'], array_column($again['data']['created'], 'utility'), 'nur die Art ohne Zähler');
        self::assertSame([['utility' => 'strom', 'meters' => 1]], $again['data']['existing']);
        $strom = $this->json('GET', '/api/utility/strom/meters');
        self::assertSame([[$id, 'Haus']], array_map(fn($m) => [$m['id'], $m['name']], $strom), 'der vorhandene Zähler bleibt, wie er ist');
        $same = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'gas']]);
        self::assertSame([], $same['data']['created'], 'derselbe Aufruf noch einmal: nichts Neues');
        self::assertSame(['gas', 'strom'], $same['data']['active_utilities']);
    }

    /**
     * v3.14.0 (O6, E1) — umbenannt (bis dahin …TankWithoutSizeOrStock…): Ein Tank ganz ohne Angaben ist seitdem „später“
     * (testATankLeftOpenIsLaterAndTheArtIsOn); abgewiesen wird nur, was halb oder falsch ausgefüllt ist.
     */
    public function testAHalfOrWronglyFilledTankNamesTheFieldsAndWritesNothing(): void
    {
        $this->startServer(['language' => 'de']);
        $before = $this->json('GET', '/api/settings')['active_utilities'];
        foreach ([['capacity' => 5000], ['initial' => 0], ['capacity' => 0, 'initial' => 10], ['capacity' => 'viel', 'initial' => -1]] as $tank) {
            $r = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'heizoel', 'pellets'],
                'tanks' => ['pellets' => $tank, 'heizoel' => ['capacity' => 3000, 'initial' => 900]]]);
            self::assertSame(400, $r['status'], json_encode($tank) . ' ' . $r['body']);
            self::assertSame('errors.household.tankDetails', $r['code']);
            $want = ['pellets' => array_values(array_filter(['capacity', 'initial'], fn($f) => match ($f) {
                'capacity' => !isset($tank['capacity']) || !is_numeric($tank['capacity']) || $tank['capacity'] <= 0,
                'initial'  => !isset($tank['initial']) || !is_numeric($tank['initial']) || $tank['initial'] < 0,
            }))];
            self::assertSame($want, $r['detail']['missing'] ?? null, json_encode($tank));
            self::assertStringContainsString('Holzpellets', json_decode($r['body'], true)['error'] ?? '', 'die Meldung nennt den Tank');
        }
        foreach (['strom', 'heizoel', 'pellets'] as $u) self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), "$u: nichts angelegt");
        self::assertSame($before, $this->json('GET', '/api/settings')['active_utilities'], 'Verbrauchsarten unverändert');
    }

    /** v3.14.0 (O6, E1) — Größe und Bestand offen gelassen: kein Tank, die Art ist eingeschaltet, die Antwort nennt sie. */
    public function testATankLeftOpenIsLaterAndTheArtIsOn(): void
    {
        $this->startServer(['language' => 'de']);
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'heizoel', 'pellets'],
            'tanks' => ['heizoel' => ['capacity' => 3000, 'initial' => 900]]]);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['strom', 'heizoel'], array_column($r['data']['created'], 'utility'));
        self::assertSame(['pellets'], $r['data']['tank_later']);
        self::assertSame([], $this->json('GET', '/api/utility/pellets/meters'));
        self::assertSame(['strom', 'heizoel', 'pellets'], $this->json('GET', '/api/settings')['active_utilities']);
    }

    /** v3.14.0 (O6) — GET /api/settings: die Arten aufgelöst (leere Wahl = keine) und der Zustand des Hauses. */
    public function testSettingsCarryTheResolvedArtsAndTheStateOfTheHouse(): void
    {
        $this->startServer(['language' => 'de']);
        $s = $this->call('PATCH', '/api/settings', ['active_utilities' => []]);
        self::assertSame(200, $s['status'], $s['body']);
        self::assertSame([], $s['data']['active_utilities'], 'leer angefangen: keine Art (auch in der Antwort auf PATCH)');
        // v3.14.0 — `held`: Stände aus Home Assistant, die im Beispielhaushalt auf das eigene Haus warten
        // v3.14.0 (Tor) — `today`: der Tag, mit dem der Server zählt (die Liste „Erste Schritte“ zählt „wartet“ mit ihm)
        self::assertSame(['state', 'basics_done', 'basics_total', 'set_up', 'connections', 'held', 'today'], array_keys($s['data']['household_state']));
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $s['data']['household_state']['today']);
        $get = $this->json('GET', '/api/settings');
        self::assertSame([], $get['active_utilities']);
        self::assertContains($get['household_state']['state'], \Energietracker\Services\HouseholdService::STATES);
        self::assertSame(['done' => 0, 'total' => 1], ['done' => $get['household_state']['basics_done'], 'total' => $get['household_state']['basics_total']],
            'ein Punkt: erst die Arten wählen');
        $ignored = $this->call('PATCH', '/api/settings', ['household_state' => ['state' => 'ready']]);
        self::assertContains('household_state', $ignored['data']['ignored_keys'] ?? [], 'lesend');
        // aufgelöst: eine leere Wahl mit einem Stromzähler im Haus heißt Strom (die Art mit Zählern bleibt)
        self::assertSame(201, $this->call('POST', '/api/utility/strom/meters', ['name' => 'Haus'])['status']);
        self::assertSame(['strom'], $this->json('GET', '/api/settings')['active_utilities'], 'GET liefert die aufgelöste Liste');
    }

    /** Scheitert ein Zähler an einer Regel von MeterService::create (hier die Größe des Tanks), entsteht keiner. */
    public function testOneMeterFailingWritesNoMeter(): void
    {
        $this->startServer(['language' => 'de']);
        $before = $this->json('GET', '/api/settings')['active_utilities'];
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'wasser', 'pellets'],
            'tanks' => ['pellets' => ['capacity' => 1e15, 'initial' => 0]]]);
        self::assertSame([400, 'errors.common.numberOutOfRange'], [$r['status'], $r['code']], $r['body']);
        foreach (['strom', 'wasser', 'pellets'] as $u) self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), "$u: alles oder nichts");
        self::assertSame($before, $this->json('GET', '/api/settings')['active_utilities'], 'Verbrauchsarten unverändert');
    }

    public function testNamesFollowTheLanguageOfTheRequest(): void
    {
        $this->startServer(['language' => 'de']);
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['gas', 'heizoel'], 'tanks' => ['heizoel' => ['capacity' => 3000, 'initial' => 0]]],
            ['X-ET-Language: fr']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame([self::catalog('fr', 'meterNames.gas'), self::catalog('fr', 'meterNames.heizoel')], array_column($r['data']['created'], 'name'));
        self::assertNotSame(self::catalog('de', 'meterNames.gas'), self::catalog('fr', 'meterNames.gas'), 'die Probe unterscheidet die Sprachen');
    }

    public function testInputThatMakesNoHouseholdIs400(): void
    {
        $this->startServer(['language' => 'de']);
        foreach ([
            [['utilities' => []], 'errors.household.utilitiesRequired'],
            [[], 'errors.household.utilitiesRequired'],
            [['utilities' => 'strom'], 'errors.household.utilitiesRequired'],
            [['utilities' => ['strom' => true]], 'errors.household.utilitiesRequired'],
            [['utilities' => ['kohle']], 'errors.common.unknownUtility'],
            [['utilities' => [['strom']]], 'errors.common.unknownUtility'],
            [['utilities' => ['strom'], 'tanks' => ['strom' => ['capacity' => 1, 'initial' => 0]]], 'errors.household.tankNotChosen'],
            [['utilities' => ['strom'], 'tanks' => ['pellets' => ['capacity' => 1, 'initial' => 0]]], 'errors.household.tankNotChosen'],
            [['utilities' => ['pellets'], 'tanks' => [['capacity' => 1]]], 'errors.common.objectExpected'],
            [['utilities' => ['pellets'], 'tanks' => ['pellets' => 5000]], 'errors.common.objectExpected'],
        ] as [$body, $code]) {
            $r = $this->call('POST', '/api/household/setup', $body);
            self::assertSame([400, $code], [$r['status'], $r['code']], json_encode($body) . ' ' . $r['body']);
        }
        foreach (['strom', 'pellets'] as $u) self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), $u);
    }

    public function testOnlyAdminsAndNotFromAForeignSite(): void
    {
        $this->startServer(['language' => 'de']);
        $foreign = $this->request('POST', '/api/household/setup', ['Content-Type: application/json', 'Origin: https://boese.example', 'Sec-Fetch-Site: cross-site'],
            json_encode(['utilities' => ['strom']]));
        self::assertSame(403, $foreign['status'], 'fremde Seite');
        self::assertSame([], $this->json('GET', '/api/utility/strom/meters'));

        $login = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123']));
        preg_match('/et_session=([^;]+)/', $login['headers']['set-cookie'] ?? '', $m);
        $admin = ['Cookie: et_session=' . ($m[1] ?? '')];
        $this->call('POST', '/api/users', ['name' => 'Anna', 'password' => 'annas-passwort', 'role' => 'member'], $admin);
        $ml = $this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => 'Anna', 'password' => 'annas-passwort']));
        preg_match('/et_session=([^;]+)/', $ml['headers']['set-cookie'] ?? '', $mm);
        $member = ['Cookie: et_session=' . ($mm[1] ?? '')];
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']], $member);
        self::assertSame([403, 'errors.auth.adminOnly'], [$r['status'], $r['code']]);
        self::assertSame(401, $this->call('POST', '/api/household/setup', ['utilities' => ['strom']])['status'], 'ohne Anmeldung');
        self::assertSame(200, $this->call('POST', '/api/household/setup', ['utilities' => ['strom']], $admin)['status'], 'der Verwalter darf');
    }
}
