<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.2.0 (F1023) — Verwalter und Mitglieder über HTTP: Anmeldung mit Namen,
 * eigene Einstellungen, und was nur Verwalter dürfen (Personen, Schlüssel,
 * Backups einspielen, Netzadressen).
 */
final class HouseholdAccessTest extends HttpServerTestCase
{
    private function cookieFrom(array $r): array
    {
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        return ['Cookie: et_session=' . ($m[1] ?? '')];
    }

    private function post(string $path, array $payload, array $headers = []): array
    {
        return $this->request('POST', $path, array_merge(['Content-Type: application/json'], $headers), json_encode($payload));
    }

    /**
     * v3.12.0 (M3) — die Vorgabe für Sprache, Land, Währung und Zeitzone ändern nur Verwalter. Ein Mitglied wird
     * abgewiesen und nichts ist gespeichert; ohne Anmeldung gibt es keinen Unterschied, die eigene Sprache bleibt frei.
     */
    public function testOnlyAdminsChangeTheDefaultsForEveryone(): void
    {
        $this->startServer();
        // Ohne Anmeldung: kein Rollenunterschied
        self::assertSame('en', $this->json('PATCH', '/api/settings', ['language' => 'en'])['language']);
        self::assertSame('AT', $this->json('POST', '/api/settings/country', ['country' => 'AT', 'profile' => false])['country']);

        // Verwalter: alle vier
        $admin = $this->cookieFrom($this->post('/api/session/password', ['password' => 'geheim-123']));
        foreach (['language' => 'fr', 'currency' => 'CHF', 'timezone' => 'Europe/Vienna'] as $k => $v) {
            self::assertSame($v, $this->json('PATCH', '/api/settings', [$k => $v], $admin)[$k], $k);
        }
        self::assertSame('CH', $this->json('POST', '/api/settings/country', ['country' => 'CH', 'profile' => false], $admin)['country']);

        // Mitglied: abgewiesen, nichts gespeichert, auch nicht das erlaubte Feld daneben
        $this->json('POST', '/api/users', ['name' => 'Anna', 'password' => 'annas-passwort', 'role' => 'member'], $admin);
        $member = $this->cookieFrom($this->post('/api/session', ['name' => 'Anna', 'password' => 'annas-passwort']));
        $before = $this->json('GET', '/api/settings', null, $admin);
        foreach ([['language' => 'it'], ['country' => 'DE'], ['currency' => 'EUR'], ['timezone' => 'Europe/Berlin'],
                  ['wohnflaeche_m2' => 81, 'language' => 'it']] as $patch) {
            $r = $this->request('PATCH', '/api/settings', array_merge(['Content-Type: application/json'], $member), json_encode($patch));
            self::assertSame(403, $r['status'], json_encode($patch));
        }
        self::assertSame(403, $this->post('/api/settings/country', ['country' => 'DE', 'profile' => true], $member)['status']);
        self::assertSame($before, $this->json('GET', '/api/settings', null, $admin), 'nichts gespeichert');

        // Mitglied: unverändert mitgeschickt ist keine Änderung, die eigene Sprache bleibt frei und die Vorgabe unberührt
        self::assertSame(200, $this->request('PATCH', '/api/settings', array_merge(['Content-Type: application/json'], $member), json_encode(['language' => 'fr', 'wohnflaeche_m2' => 82]))['status']);
        self::assertSame('it', $this->json('PATCH', '/api/session/me', ['language' => 'it'], $member)['prefs']['language']);
        self::assertSame('fr', $this->json('GET', '/api/settings', null, $admin)['language']);
    }

    public function testMembersRecordAndAdminsManageAccess(): void
    {
        $this->startServer();
        $admin = $this->cookieFrom($this->post('/api/session/password', ['password' => 'geheim-123']));
        self::assertFalse($this->json('GET', '/api/session')['named_login'], 'noch keine Personen: nur Passwort');

        $anna = $this->json('POST', '/api/users', ['name' => 'Anna', 'password' => 'annas-passwort', 'role' => 'member'], $admin);
        self::assertSame('member', $anna['role']);
        self::assertTrue($this->json('GET', '/api/session')['named_login'], 'jetzt fragt die Anmeldung nach dem Namen');

        $login = $this->post('/api/session', ['name' => 'Anna', 'password' => 'annas-passwort']);
        self::assertSame(200, $login['status']);
        self::assertMatchesRegularExpression('/et_session=\d+\.u_[0-9a-f]+\.[0-9a-f]{64}/', $login['headers']['set-cookie'] ?? '');
        $member = $this->cookieFrom($login);

        $me = $this->json('GET', '/api/session', null, $member);
        self::assertSame(['Anna', 'member'], [$me['user']['name'], $me['role']]);

        // Mitglieder erfassen und ändern Haushaltsdaten …
        self::assertSame(200, $this->request('PATCH', '/api/settings', array_merge(['Content-Type: application/json'], $member), json_encode(['wohnflaeche_m2' => 80]))['status']);
        // … und ihre eigene Stufe, ohne die der Installation zu ändern (v3.14.0: die Installation mit gewählter Stufe, sonst
        // gälte im neuen Haus ohne Wahl ohnehin „Einsteiger“)
        self::assertSame(200, $this->request('PATCH', '/api/settings', array_merge(['Content-Type: application/json'], $admin), json_encode(['ui_level' => 'expert']))['status']);
        $prefs = $this->json('PATCH', '/api/session/me', ['ui_level' => 'beginner'], $member);
        self::assertSame('beginner', $prefs['prefs']['ui_level']);
        self::assertSame('expert', $this->json('GET', '/api/settings', null, $admin)['ui_level']);

        // Nur Verwalter: Personen, Schlüssel, Backups einspielen, Netzadressen
        foreach ([
            ['GET', '/api/users', null],
            ['POST', '/api/auth/keys', ['name' => 'x', 'scope' => 'read']],
            ['POST', '/api/backup/import', ['backup_version' => '3.0']],
            ['POST', '/api/demo/import', ['force' => true]],
            ['PATCH', '/api/settings', ['ocr_endpoint' => 'http://192.168.178.20:11434']],
            ['PATCH', '/api/settings', ['evcc_endpoint' => 'http://192.168.178.30:7070']],
            ['DELETE', '/api/session/password', ['current' => 'annas-passwort']],
            // v3.4.0 (N1020) — Snapshots löschen (darunter der Rückweg vor einem Import) und die Hostliste
            ['DELETE', '/api/backup/snapshots/pre-restore-2026-01-01_000000.json', null],
            ['PATCH', '/api/settings', ['allowed_hosts' => 'nas.local']],
        ] as [$method, $path, $body]) {
            $r = $this->request($method, $path, array_merge(['Content-Type: application/json'], $member), $body === null ? null : json_encode($body));
            self::assertSame(403, $r['status'], "$method $path");
            self::assertSame('errors.auth.adminOnly', json_decode($r['body'], true)['code'] ?? null, "$method $path");
        }
        self::assertSame(200, $this->request('GET', '/api/users', $admin)['status'], 'der Verwalter darf');
        // Die Seite „Experte“ schickt alle Felder mit — unveränderte Adressen sperren das Speichern nicht
        self::assertSame(200, $this->request('PATCH', '/api/settings', array_merge(['Content-Type: application/json'], $member),
            json_encode(['ocr_endpoint' => '', 'evcc_endpoint' => '', 'allowed_hosts' => '', 'anomaly_threshold' => 2.5]))['status']);

        // Eigenes Passwort ändern: mit dem bisherigen
        self::assertSame(401, $this->post('/api/session/me/password', ['current' => 'falsch', 'password' => 'neues-passwort'], $member)['status']);
        self::assertSame(200, $this->post('/api/session/me/password', ['current' => 'annas-passwort', 'password' => 'neues-passwort'], $member)['status']);
        self::assertSame(200, $this->post('/api/session', ['name' => 'anna', 'password' => 'neues-passwort'])['status']);
    }
}
