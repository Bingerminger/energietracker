<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (#104, Discussion #103, W2-92) — „Technik und Anbindungen zeigen“ (`ui_tech`) und „Posteingang ausblenden“
 * (`inbox_hidden`) über HTTP:
 *  - `ui_tech`: ohne Wahl `null` (die Oberfläche leitet die Vorgabe aus der Stufe ab, Bestand ohne Migration), sonst ein
 *    Wahrheitswert; `null` oder leer nimmt die Wahl zurück. Wie die Stufe: mit Anmeldung je Person (`PATCH
 *    /api/session/me`), Mitglieder ändern die Einstellung der Installation ebenso (App::MEMBER_SETTINGS).
 *  - `inbox_hidden`: für den Haushalt, nur Verwalter (App::ADMIN_SETTINGS); `/api/inbox` bleibt lesend und schreibend.
 *  - Beide wandern mit der Sicherung (Topf `settings`) und kommen beim Einspielen zurück.
 */
final class TechAndInboxSettingsTest extends HttpServerTestCase
{
    private function cookieFrom(array $r): array
    {
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        return ['Cookie: et_session=' . ($m[1] ?? '')];
    }

    /** @return array<string,mixed>|null gespeicherte Datei im Datenordner des Testservers */
    private function file(string $name): ?array
    {
        $raw = @file_get_contents($this->dataDir . '/' . $name);
        $d = $raw === false ? null : json_decode($raw, true);
        return is_array($d) ? $d : null;
    }

    private function send(string $method, string $path, array $payload, array $headers = []): array
    {
        return $this->request($method, $path, array_merge(['Content-Type: application/json'], $headers), json_encode($payload));
    }

    public function testTheSwitchIsUnsetUntilSomeoneChoosesAndAcceptsOnlyBooleans(): void
    {
        $this->startServer();
        $s = $this->json('GET', '/api/settings');
        self::assertNull($s['ui_tech'], 'ohne Wahl: null (Vorgabe aus der Stufe, nichts gespeichert)');
        self::assertFalse($s['inbox_hidden'], 'Posteingang ab Werk sichtbar');
        self::assertArrayNotHasKey('ui_tech', $this->file('settings.json') ?? [], 'nichts festgeschrieben');

        self::assertTrue($this->json('PATCH', '/api/settings', ['ui_tech' => true])['ui_tech']);
        self::assertFalse($this->json('PATCH', '/api/settings', ['ui_tech' => false])['ui_tech'], 'aus ist eine Wahl, nicht die Vorgabe');
        self::assertFalse($this->file('settings.json')['ui_tech'] ?? null);
        self::assertTrue($this->json('PATCH', '/api/settings', ['ui_tech' => 'ja'])['ui_tech'], 'Schalter nach Support\Input::bool');
        self::assertNull($this->json('PATCH', '/api/settings', ['ui_tech' => null])['ui_tech'], 'null nimmt die Wahl zurück');
        self::assertArrayNotHasKey('ui_tech', $this->file('settings.json') ?? [], '… und entfernt den Schlüssel');
        self::assertTrue($this->json('PATCH', '/api/settings', ['ui_tech' => true])['ui_tech']);
        self::assertNull($this->json('PATCH', '/api/settings', ['ui_tech' => ''])['ui_tech'], 'leer wie null');
        foreach (['vielleicht', ['a'], 2] as $bad) {
            $r = $this->send('PATCH', '/api/settings', ['ui_tech' => $bad]);
            self::assertSame(400, $r['status'], json_encode($bad));
        }

        self::assertTrue($this->json('PATCH', '/api/settings', ['inbox_hidden' => true])['inbox_hidden']);
        self::assertFalse($this->json('PATCH', '/api/settings', ['inbox_hidden' => 'nein'])['inbox_hidden']);
        self::assertSame(400, $this->send('PATCH', '/api/settings', ['inbox_hidden' => 'vielleicht'])['status']);
    }

    public function testThePersonChoosesForThemselvesAndOnlyAdminsHideTheInbox(): void
    {
        $this->startServer();
        $admin = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => 'geheim-123']));
        $this->json('POST', '/api/users', ['name' => 'Anna', 'password' => 'annas-passwort', 'role' => 'member'], $admin);
        $member = $this->cookieFrom($this->send('POST', '/api/session', ['name' => 'Anna', 'password' => 'annas-passwort']));

        // die eigene Wahl: in den Einstellungen der Person, die der Installation bleibt unberührt
        $me = $this->json('PATCH', '/api/session/me', ['ui_tech' => true], $member);
        self::assertTrue($me['prefs']['ui_tech']);
        self::assertNull($this->json('GET', '/api/settings', null, $admin)['ui_tech']);
        self::assertTrue($this->json('GET', '/api/session', null, $member)['user']['prefs']['ui_tech'], 'die Sitzung trägt die Wahl (lib/levels.js resolveTech)');
        self::assertFalse($this->json('PATCH', '/api/session/me', ['ui_tech' => false], $member)['prefs']['ui_tech']);
        self::assertArrayNotHasKey('ui_tech', $this->json('PATCH', '/api/session/me', ['ui_tech' => null], $member)['prefs'], 'null nimmt die eigene Wahl zurück');
        $r = $this->send('PATCH', '/api/session/me', ['ui_tech' => 'vielleicht'], $member);
        self::assertSame(400, $r['status']);
        self::assertSame('errors.settings.valueInvalid', json_decode($r['body'], true)['code'] ?? null);

        // die Vorgabe der Installation ändern auch Mitglieder (wie `ui_level`), den Posteingang blenden nur Verwalter aus
        self::assertSame(200, $this->send('PATCH', '/api/settings', ['ui_tech' => false], $member)['status']);
        self::assertSame(403, $this->send('PATCH', '/api/settings', ['inbox_hidden' => true], $member)['status']);
        self::assertFalse($this->json('GET', '/api/settings', null, $admin)['inbox_hidden'], 'nichts gespeichert');
        self::assertTrue($this->json('PATCH', '/api/settings', ['inbox_hidden' => true], $admin)['inbox_hidden']);

        // die Schnittstelle des Posteingangs bleibt, auch ausgeblendet
        $r = $this->request('GET', '/api/inbox', $admin);
        self::assertSame(200, $r['status']);
        self::assertArrayHasKey('entries', json_decode($r['body'], true)['data'] ?? []);
    }

    public function testBothTravelWithTheBackup(): void
    {
        $this->startServer();
        $this->json('PATCH', '/api/settings', ['ui_tech' => false, 'inbox_hidden' => true]);
        $export = $this->json('GET', '/api/backup/export');
        self::assertSame([false, true], [$export['settings']['ui_tech'] ?? null, $export['settings']['inbox_hidden'] ?? null], 'im Topf `settings`');
        $this->json('PATCH', '/api/settings', ['ui_tech' => null, 'inbox_hidden' => false]);
        $this->json('POST', '/api/backup/import', $export);
        $s = $this->json('GET', '/api/settings');
        self::assertSame([false, true], [$s['ui_tech'], $s['inbox_hidden']], 'nach dem Einspielen wie gesichert');
    }
}
