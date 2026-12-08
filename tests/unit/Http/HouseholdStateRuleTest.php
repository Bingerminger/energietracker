<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Config\Utilities;
use Energietracker\Services\BackupService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — die Regel „eingerichtet“ über HTTP (`household_state` in GET /api/settings, HouseholdService::state):
 * Eingerichtet ist ein Haus, sobald der Assistent fertig ist oder Werte da sind. Ein weiterer Zugang (auch einer, den die
 * Anmeldung über Home Assistant oder einen Proxy beim ersten Öffnen von selbst anlegt) und eine Verbindung, die „Ganz
 * leer“ behält, machen ein leeres Haus nicht dazu: Nach „Ganz leer“ kommt der Assistent wie beim ersten Start. Daten
 * einer Installation aus 3.13 gelten weiter als eingerichtet (kein Assistent).
 */
#[CoversNothing]
final class HouseholdStateRuleTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** Kopfzeilen der App für Home Assistant (Supervisor) für eine Person. @return list<string> */
    private static function ha(string $id, string $name): array
    {
        return ['X-Ingress-Path: /api/hassio_ingress/abc123', "X-Remote-User-Id: $id", 'X-Remote-User-Name: ' . strtolower($name),
            "X-Remote-User-Display-Name: $name"];
    }

    /** @return array<string,mixed> household_state aus GET /api/settings */
    private function state(array $headers = []): array
    {
        return (array)$this->json('GET', '/api/settings', null, $headers)['household_state'];
    }

    private function cookieOf(array $r): array
    {
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        return ['Cookie: et_session=' . ($m[1] ?? '')];
    }

    /** App für Home Assistant: Öffnet eine zweite Person die App, bleibt das leere Haus neu (der Assistent kommt wieder). */
    public function testASecondPersonOpeningTheHomeAssistantAppDoesNotSetUpTheHouse(): void
    {
        $this->startServer(['language' => 'de', 'setup_pending' => true], ['ET_AUTH' => 'proxy', 'ET_TRUSTED_PROXIES' => '127.0.0.1'], false);
        $anna = self::ha('ha-anna', 'Anna');
        self::assertSame('new', $this->state($anna)['state'], 'Anna öffnet zuerst');
        $max = self::ha('ha-max', 'Max');
        self::assertSame(200, $this->request('GET', '/api/settings', $max)['status'], 'Max öffnet die App einmal');
        $s = $this->state($anna);
        self::assertContains('accounts', $s['set_up'], 'Vorbedingung: zwei Zugänge (' . json_encode($s) . ')');
        self::assertSame('new', $s['state'], 'Max richtet nichts ein: ' . json_encode($s));
    }

    /** Anmeldung mit Passwort: ein zweiter Zugang, den die Verwaltung anlegt, richtet ebenso nichts ein. */
    public function testASecondAccountDoesNotSetUpAnEmptyHouse(): void
    {
        $this->startServer(['language' => 'de', 'setup_pending' => true]);
        $admin = $this->cookieOf($this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123'])));
        self::assertSame(201, $this->request('POST', '/api/users', ['Content-Type: application/json', ...$admin],
            json_encode(['name' => 'Mia', 'password' => 'mias-passwort', 'role' => 'member']))['status']);
        $s = $this->state($admin);
        self::assertContains('accounts', $s['set_up']);
        self::assertSame('new', $s['state'], json_encode($s));
    }

    /**
     * „Neu anfangen → Ganz leer“ behält Verbindungen (Token für Home Assistant, evcc) und Zugänge; danach beginnt die
     * Einrichtung wie beim ersten Start: Zustand `new`, `setup_pending`.
     */
    public function testCompletelyEmptyWithKeptConnectionsStartsLikeTheFirstStart(): void
    {
        $this->startServer(['language' => 'de']);
        $post = fn(string $p, array $b): array => $this->request('POST', $p, ['Content-Type: application/json', 'X-ET-Language: de'], json_encode($b));
        self::assertSame(200, $post('/api/household/setup', ['utilities' => ['strom']])['status']);
        self::assertSame(200, $this->request('PATCH', '/api/settings', ['Content-Type: application/json'], json_encode(['setup_pending' => false, 'evcc_endpoint' => 'http://192.168.178.20:7070']))['status']);
        self::assertContains($post('/api/auth/token', [])['status'], [200, 201], 'Token für Home Assistant');
        self::assertNotSame('new', $this->state()['state'], 'Vorbedingung: eingerichtet');
        self::assertSame(200, $post('/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU'])['status']);
        $s = $this->state();
        self::assertSame(['homeassistant', 'evcc'], $s['connections'], 'die Verbindungen sind geblieben');
        self::assertSame('new', $s['state'], 'wie beim ersten Start: ' . json_encode($s));
        self::assertTrue($this->json('GET', '/api/settings')['setup_pending']);
    }

    /**
     * „Neu einrichten“ mit einer neuen Art in einem eingerichteten Haus: Das Haus bleibt „Eingerichtet“ (die Karte nennt
     * den Übergang „Eingerichtet → Eingerichtet“), die neue Art erscheint unter „Zu tun“ (Ablesung fällig). Erst „Zähler
     * und Verträge behalten, Werte löschen“ führt zurück in die Einrichtung.
     */
    public function testExtendingAReadyHouseKeepsItReadyAndTheNewKindShowsUnderToDo(): void
    {
        $this->startServer(['language' => 'de']);
        $post = fn(string $p, array $b): array => json_decode($this->request('POST', $p, ['Content-Type: application/json', 'X-ET-Language: de'], json_encode($b))['body'], true);
        $strom = (string)$post('/api/household/setup', ['utilities' => ['strom']])['data']['created'][0]['id'];
        // der Merker ist keine Einstellung: PATCH setzt ihn nicht
        $this->request('PATCH', '/api/settings', ['Content-Type: application/json'], json_encode(['household_ready' => ['at' => '2026-01-01T00:00:00+01:00'], 'setup_pending' => false]));
        self::assertSame('setup', $this->state()['state'], 'PATCH setzt den Merker nicht');
        foreach (['2025-01-01' => 1000, '2025-03-01' => 1450] as $d => $c) $post('/api/utility/strom/readings', ['meter_id' => $strom, 'date' => $d, 'counter' => $c]);
        $post('/api/utility/strom/contracts', ['meter_id' => $strom, 'provider' => 'Stadtwerk Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30]]]);
        $this->request('PATCH', '/api/settings', ['Content-Type: application/json'], json_encode(['setup_pending' => false]));
        self::assertSame('ready', $this->state()['state'], 'Vorbedingung: eingerichtet');

        $r = $post('/api/household/setup', ['utilities' => ['strom', 'gas']]);
        $gas = (string)($r['data']['created'][0]['id'] ?? '');
        self::assertNotSame('', $gas, json_encode($r));
        $s = $this->state();
        self::assertSame('ready', $s['state'], 'bleibt eingerichtet: ' . json_encode($s));
        $events = (array)$this->json('GET', '/api/agenda')['events'];
        $due = array_filter($events, fn($e): bool => ($e['kind'] ?? null) === 'reading_due' && ($e['ref']['meter_id'] ?? null) === $gas && !empty($e['due_now']));
        self::assertNotEmpty($due, 'die neue Art unter „Zu tun“: ' . json_encode(array_column($events, 'uid')));

        // Rundreise: Sicherung herunterladen und wieder einspielen, der Merker ist dabei (nach „Wieder in Betrieb“ eingerichtet)
        $export = $this->request('GET', '/api/backup/export');
        self::assertSame(200, $export['status']);
        $backup = (array)(json_decode($export['body'], true)['data'] ?? []);
        self::assertArrayHasKey('household_ready', (array)($backup['settings'] ?? []), 'in der Sicherung');
        self::assertSame(200, $this->request('POST', '/api/backup/import', ['Content-Type: application/json', 'X-ET-Language: de'], json_encode($backup))['status']);
        self::assertArrayHasKey('household_ready', (array)json_decode((string)file_get_contents($this->dataDir . '/settings.json'), true));
        $this->request('DELETE', '/api/backup/followup');
        self::assertSame('ready', $this->state()['state'], 'nach dem Einspielen weiter eingerichtet');

        self::assertSame(200, $this->request('POST', '/api/household/reset', ['Content-Type: application/json', 'X-ET-Language: de'],
            json_encode(['mode' => 'keep_structure', 'confirm' => 'NEU']))['status']);
        self::assertSame('setup', $this->state()['state'], 'Werte gelöscht: zurück in die Einrichtung');
    }

    /**
     * Daten aus 3.13: die mitgelieferte Sicherung (`demo-data/energietracker-demo-backup.json`, seit 3.13 unverändert, ohne
     * `setup_pending`) als Datenordner, wie ihn ein Update vorfindet, und eingespielt. Beide Male eingerichtet, kein
     * Assistent von selbst.
     */
    public function testDataFromTheLastReleaseStaysSetUp(): void
    {
        $root = dirname(__DIR__, 3);
        $raw = (string)file_get_contents("$root/demo-data/energietracker-demo-backup.json");
        $payload = json_decode($raw, true);
        self::assertArrayNotHasKey('setup_pending', $payload['settings'], 'Bestand ohne Merker des Assistenten');

        // als Datenordner (ein Update auf 3.14 findet ihn so vor)
        $this->startServer((array)$payload['settings'], [], false);
        foreach (BackupService::TOP_POTS as $pot => $file) {
            if ($pot !== 'settings' && array_key_exists($pot, $payload)) file_put_contents("{$this->dataDir}/$file", json_encode($payload[$pot]));
        }
        file_put_contents("{$this->dataDir}/meta.json", json_encode($payload['meta']));
        foreach (Utilities::keys() as $u) {
            @mkdir("{$this->dataDir}/$u");
            foreach (BackupService::UTILITY_POTS as $pot) {
                if (isset($payload['utilities'][$u][$pot])) file_put_contents("{$this->dataDir}/$u/$pot.json", json_encode($payload['utilities'][$u][$pot]));
            }
        }
        $s = $this->json('GET', '/api/settings');
        self::assertContains($s['household_state']['state'], ['setup', 'ready'], 'Datenordner: ' . json_encode($s['household_state']));
        self::assertNotTrue($s['setup_pending'] ?? null, 'kein Assistent von selbst');

        // eingespielt (wie „Sicherung einspielen“)
        $r = $this->request('POST', '/api/backup/import', ['Content-Type: application/json', 'X-ET-Language: de'], $raw);
        self::assertSame(200, $r['status'], substr($r['body'], 0, 300));
        $s = $this->json('GET', '/api/settings');
        self::assertNotSame('new', $s['household_state']['state'], 'eingespielt: ' . json_encode($s['household_state']));
        self::assertNotTrue($s['setup_pending'] ?? null);
    }
}
