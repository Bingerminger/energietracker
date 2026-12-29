<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\AuthService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#157) — „Anmeldung einschalten“ heißt: Mit dem neuen Passwort kommt man hinein. Ist die Person „admin“ gelöscht,
 * legt die App sie dabei wieder an; der Browser, der einschaltet, bleibt angemeldet. Bei eingeschalteter Anmeldung legt
 * nichts sie an, und an den Rollen ändert sich nichts.
 */
#[CoversClass(AuthService::class)]
final class LoginOnWithoutAdminTest extends HttpServerTestCase
{
    private const NEW = 'neues-tor-2026';

    private function send(string $method, string $path, array $payload = [], array $headers = []): array
    {
        return $this->request($method, $path, ['Content-Type: application/json', ...$headers], json_encode((object)$payload));
    }

    private function cookieFrom(array $r): array
    {
        self::assertSame(200, $r['status'], $r['body']);
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        return ['Cookie: et_session=' . ($m[1] ?? '')];
    }

    private function login(string $name, string $password): int
    {
        return $this->send('POST', '/api/session', ['name' => $name, 'password' => $password])['status'];
    }

    /** @return array{0:mixed, 1:mixed} Name und Rolle der Sitzung */
    private function who(array $cookie): array
    {
        $s = $this->json('GET', '/api/session', null, $cookie);
        return [$s['user']['name'] ?? null, $s['role'] ?? null];
    }

    /**
     * Haushalt mit einer Person, die verwaltet, und einem Mitglied „Till“; „admin“ ist gelöscht, die Anmeldung an.
     *
     * @return array{0:array, 1:array} Sitzungen: Verwaltung, Mitglied
     */
    private function householdWithoutAdmin(string $manager = 'Nora', string $member = 'Till'): array
    {
        $admin = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => 'erstes-tor-2025']));
        // Heißt jemand „admin“, trägt die Person den Namen erst nach dem Löschen
        $ids = [];
        foreach (['Nora' => 'admin', 'Till' => 'member'] as $name => $role) {
            $ids[$name] = $this->json('POST', '/api/users', ['name' => $name, 'password' => strtolower($name) . '-passwort', 'role' => $role], $admin)['id'];
        }
        $nora = $this->cookieFrom($this->send('POST', '/api/session', ['name' => 'Nora', 'password' => 'nora-passwort']));
        self::assertSame(200, $this->send('DELETE', '/api/users/u_admin', [], $nora)['status']);
        foreach (['Nora' => $manager, 'Till' => $member] as $old => $new) {
            if ($old !== $new) self::assertSame(200, $this->send('PATCH', '/api/users/' . $ids[$old], ['name' => $new], $nora)['status']);
        }
        return [$nora, $this->cookieFrom($this->send('POST', '/api/session', ['name' => $member, 'password' => 'till-passwort']))];
    }

    private function turnOff(array $manager): void
    {
        self::assertSame(200, $this->send('DELETE', '/api/session/password', ['current' => 'nora-passwort'], $manager)['status']);
    }

    /** @return list<array{0:string, 1:string}> Name und Rolle je Person */
    private function people(array $cookie): array
    {
        $out = array_map(fn($u) => [$u['name'], $u['role']], $this->json('GET', '/api/users', null, $cookie));
        sort($out);
        return $out;
    }

    public function testTheNewPasswordLogsInAndTheBrowserStaysLoggedIn(): void
    {
        $this->startServer();
        [$nora] = $this->householdWithoutAdmin();
        $this->turnOff($nora);
        $browser = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => self::NEW]));

        self::assertSame(['admin', 'admin'], $this->who($browser), 'dieser Browser bleibt angemeldet');
        self::assertSame(200, $this->request('GET', '/api/settings', $browser)['status']);
        self::assertSame(200, $this->login('admin', self::NEW));
        self::assertSame(200, $this->login('Nora', 'nora-passwort'), 'die anderen behalten ihr Passwort');
        self::assertSame(401, $this->login('Nora', self::NEW));
        self::assertSame(401, $this->login('admin', 'erstes-tor-2025'), 'das alte Passwort von „admin“ gilt nicht wieder');
        self::assertSame([['Nora', 'admin'], ['Till', 'member'], ['admin', 'admin']], $this->people($browser));
        self::assertSame(['Till', 'member'], $this->who($this->cookieFrom($this->send('POST', '/api/session', ['name' => 'Till', 'password' => 'till-passwort']))));
        self::assertContains('admin', array_column($this->json('GET', '/api/people', null, $browser), 'name'), 'steht wieder zur Wahl');
    }

    /** Der Ausweg aus der Doku (Passwort vergessen): am Server `"mode": "off"`, dann in den Einstellungen ein neues Passwort. */
    public function testTheDocumentedWayOutLeadsIn(): void
    {
        $this->startServer();
        $this->householdWithoutAdmin();
        $file = $this->dataDir . '/auth.json';
        $auth = json_decode((string)file_get_contents($file), true);
        self::assertSame('password', $auth['mode']);
        file_put_contents($file, json_encode(['mode' => 'off'] + $auth));
        $browser = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => self::NEW]));
        self::assertSame(['admin', 'admin'], $this->who($browser));
        self::assertSame(200, $this->login('admin', self::NEW));
    }

    /** Derselbe Ausweg im Container: mit ET_AUTH=off starten, Passwort setzen, ohne die Variable neu starten. */
    public function testTheWayOutWithTheEnvironmentVariable(): void
    {
        $this->startServer();
        $this->householdWithoutAdmin();
        $auth = (string)file_get_contents($this->dataDir . '/auth.json');
        $this->startServer(['language' => 'de'], ['ET_AUTH' => 'off']);
        file_put_contents($this->dataDir . '/auth.json', $auth);
        self::assertSame(200, $this->send('POST', '/api/session/password', ['password' => self::NEW])['status']);
        $auth = (string)file_get_contents($this->dataDir . '/auth.json');
        $this->startServer();
        file_put_contents($this->dataDir . '/auth.json', $auth);
        self::assertSame(401, $this->request('GET', '/api/settings')['status'], 'die Anmeldung ist wieder an');
        self::assertSame(200, $this->login('admin', self::NEW));
    }

    /** Verwaltet schon jemand unter dem Namen „admin“, gilt das neue Passwort für diese Person; keine zweite kommt dazu. */
    public function testSomeoneWhoManagesAsAdminGetsTheNewPassword(): void
    {
        $this->startServer();
        [$nora] = $this->householdWithoutAdmin('Admin');
        $this->turnOff($nora);
        $browser = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => self::NEW]));
        self::assertSame(['Admin', 'admin'], $this->who($browser));
        self::assertSame(200, $this->login('admin', self::NEW));
        self::assertSame(401, $this->login('admin', 'nora-passwort'));
        self::assertSame([['Admin', 'admin'], ['Till', 'member']], $this->people($browser));
    }

    /** Ein Mitglied, das „admin“ heißt, bleibt Mitglied mit seinem Passwort; die Verwaltung bekommt einen freien Namen. */
    public function testAMemberCalledAdminStaysAMember(): void
    {
        $this->startServer();
        [$nora] = $this->householdWithoutAdmin('Nora', 'Admin');
        $this->turnOff($nora);
        $browser = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => self::NEW]));
        self::assertSame(['admin 2', 'admin'], $this->who($browser));
        self::assertSame(200, $this->login('admin 2', self::NEW));
        self::assertSame(401, $this->login('admin', self::NEW), 'das neue Passwort öffnet nicht das Konto des Mitglieds');
        self::assertSame(['Admin', 'member'], $this->who($this->cookieFrom($this->send('POST', '/api/session', ['name' => 'admin', 'password' => 'till-passwort']))));
    }

    /** Bei eingeschalteter Anmeldung: Mitglied, Schlüssel „Lesen“ und ohne Sitzung kommen nicht hin, und niemand legt „admin“ an. */
    public function testWhileLoginIsOnNobodyBringsTheAdminBack(): void
    {
        $this->startServer();
        [$nora, $till] = $this->householdWithoutAdmin();
        $key = fn(string $scope): array => ['Authorization: Bearer ' . $this->json('POST', '/api/auth/keys', ['name' => $scope, 'scope' => $scope], $nora)['key']];
        [$read, $manage] = [$key('read'), $key('admin')];
        foreach (['ohne Sitzung' => [[], 401], 'Mitglied' => [$till, 403], 'Schlüssel Lesen' => [$read, 403]] as $what => [$headers, $status]) {
            self::assertSame($status, $this->send('POST', '/api/session/password', ['password' => self::NEW], $headers)['status'], $what);
            self::assertSame($status, $this->send('DELETE', '/api/session/password', ['current' => 'till-passwort'], $headers)['status'], $what);
        }
        self::assertSame(['Till', 'member'], $this->who($till), 'die Sitzungen bleiben');
        // Verwaltung und Schlüssel „Verwalten“ dürfen die Route, „admin“ entsteht trotzdem nicht: Einschalten ist es nicht
        foreach ([$nora, $manage] as $headers) {
            $this->send('POST', '/api/session/password', ['password' => self::NEW], $headers);
            self::assertSame([['Nora', 'admin'], ['Till', 'member']], $this->people($manage));
            self::assertSame(401, $this->login('admin', self::NEW));
        }
    }

    /** Wurde das Passwort von „admin“ schon einmal neu gesetzt, blieb der Browser beim Einschalten nicht angemeldet. */
    public function testTheBrowserStaysLoggedInAfterAnEarlierReset(): void
    {
        $this->startServer();
        $admin = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => 'erstes-tor-2025']));
        $this->json('POST', '/api/users', ['name' => 'Till', 'password' => 'till-passwort', 'role' => 'member'], $admin);
        self::assertSame(200, $this->send('PATCH', '/api/users/u_admin', ['password' => 'zweites-tor-2025'], $admin)['status']);
        $admin = $this->cookieFrom($this->send('POST', '/api/session', ['name' => 'admin', 'password' => 'zweites-tor-2025']));
        self::assertSame(200, $this->send('DELETE', '/api/session/password', ['current' => 'zweites-tor-2025'], $admin)['status']);
        $browser = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => self::NEW]));
        self::assertSame(['admin', 'admin'], $this->who($browser));
    }
}
