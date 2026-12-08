<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\RestoreFollowup;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Onboarding O6b, D18) — Merker „Wieder in Betrieb“ nach dem Einspielen einer Sicherung (RestoreFollowup).
 *  - eine Datei (`POST /api/backup/import`) und ein Snapshot (`…/snapshots/{name}/restore`) setzen ihn: `{at, source,
 *    done: []}` in settings.json, lesend in `GET /api/settings` (`restore_followup`), PATCH ändert ihn nicht;
 *  - der Trockenlauf, eine abgewiesene Sicherung, der Beispielhaushalt und sein Verlassen setzen keinen;
 *  - ein Merker aus der Sicherung selbst wird ersetzt, eine Sicherung ohne Einstellungen lässt die vorhandenen stehen;
 *  - `POST /api/backup/followup {done}` erledigt einen Punkt von Hand, `DELETE` nimmt ihn weg; nur Verwalter.
 */
#[CoversNothing]
final class RestoreFollowupTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:string, data:mixed, code:?string} */
    private function call(string $method, string $path, mixed $payload = null, array $headers = []): array
    {
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'], $headers),
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null];
    }

    /** @return array<string,mixed> settings.json, wie es auf der Platte steht */
    private function settingsFile(): array
    {
        return (array)json_decode((string)file_get_contents($this->dataDir . '/settings.json'), true);
    }

    private function followup(): mixed
    {
        $s = $this->json('GET', '/api/settings');
        self::assertArrayHasKey('restore_followup', $s, 'GET /api/settings nennt den Merker immer (null = keiner)');
        return $s['restore_followup'];
    }

    /** Ein kleiner Haushalt mit zwei Ständen, daraus die Sicherung (wie „Sicherung herunterladen“). */
    private function ownBackup(): array
    {
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $id = (string)$setup['data']['created'][0]['id'];
        foreach (['2025-01-01' => 1000, '2025-03-01' => 1450] as $d => $c) {
            self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $id, 'date' => $d, 'counter' => $c])['status']);
        }
        $this->call('PATCH', '/api/settings', ['setup_pending' => false, 'wohnflaeche_m2' => 77]);
        $export = $this->call('GET', '/api/backup/export');
        self::assertSame(200, $export['status']);
        return (array)$export['data'];
    }

    public function testAFileSetsTheMarkerTheDryRunDoesNot(): void
    {
        $this->startServer(['language' => 'de']);
        $backup = $this->ownBackup();
        self::assertNull($this->followup(), 'vorher keiner');

        $dry = $this->call('POST', '/api/backup/import?dry_run=1', $backup);
        self::assertSame(200, $dry['status'], $dry['body']);
        self::assertNull($this->followup(), 'Trockenlauf: kein Merker');
        self::assertArrayNotHasKey(RestoreFollowup::KEY, $this->settingsFile());

        $t0 = time();
        $r = $this->call('POST', '/api/backup/import', $backup);
        self::assertSame(200, $r['status'], $r['body']);
        $m = $this->followup();
        self::assertSame(['file', []], [$m['source'] ?? null, $m['done'] ?? null], json_encode($m));
        self::assertGreaterThanOrEqual($t0 - 2, strtotime((string)$m['at']));
        self::assertSame($m, $this->settingsFile()[RestoreFollowup::KEY], 'steht in settings.json');
        self::assertSame(77, $this->json('GET', '/api/settings')['wohnflaeche_m2'], 'die Einstellungen der Sicherung sind da');

        // lesend: PATCH /api/settings ändert ihn nicht (wie die Markierung des Beispielhaushalts)
        $p = $this->call('PATCH', '/api/settings', [RestoreFollowup::KEY => null, 'wohnflaeche_m2' => 80]);
        self::assertSame(200, $p['status'], $p['body']);
        self::assertContains(RestoreFollowup::KEY, $p['data']['ignored_keys'] ?? []);
        self::assertSame($m, $p['data'][RestoreFollowup::KEY], 'auch die Antwort von PATCH zeigt ihn');
        self::assertSame($m, $this->followup(), 'Merker bleibt');
    }

    public function testASnapshotSetsTheMarkerWithItsSource(): void
    {
        $this->startServer(['language' => 'de']);
        $this->ownBackup();
        $snap = $this->call('POST', '/api/backup/snapshot');
        self::assertSame(200, $snap['status'], $snap['body']);
        $name = basename((string)$snap['data']['file']);
        $r = $this->call('POST', '/api/backup/snapshots/' . rawurlencode($name) . '/restore');
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['snapshot', []], [$this->followup()['source'] ?? null, $this->followup()['done'] ?? null]);
    }

    public function testTheSampleHouseholdAndLeavingItSetNoMarker(): void
    {
        $this->startServer(['language' => 'de']);
        $this->ownBackup();
        $load = $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin']);
        self::assertSame(200, $load['status'], substr($load['body'], 0, 300));
        self::assertNull($this->followup(), 'Beispielhaushalt: kein Merker');
        $leave = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $leave['status'], $leave['body']);
        self::assertSame('before', $leave['data']['to']);
        self::assertNull($this->followup(), 'Verlassen spielt den Stand davor ein (ein Snapshot), setzt aber keinen Merker');
        self::assertArrayNotHasKey(RestoreFollowup::KEY, $this->settingsFile());
    }

    public function testARejectedBackupSetsNoMarkerAndAStaleOneIsReplaced(): void
    {
        $this->startServer(['language' => 'de']);
        $backup = $this->ownBackup();
        $bad = $backup;
        $bad['utilities']['strom']['meters'] = [1, 2];
        $r = $this->call('POST', '/api/backup/import', $bad);
        self::assertSame([400, 'errors.backup.invalid'], [$r['status'], $r['code']], $r['body']);
        self::assertNull($this->followup(), 'abgewiesen: kein Merker');

        // eine Sicherung, die entstand, während ein Merker stand: der Merker kommt frisch, ohne die erledigten Punkte
        $stale = $backup;
        $stale['settings'][RestoreFollowup::KEY] = ['at' => '2020-01-01T00:00:00+00:00', 'source' => 'snapshot', 'done' => ['access', 'aiKey']];
        self::assertSame(200, $this->call('POST', '/api/backup/import', $stale)['status']);
        $m = $this->followup();
        self::assertSame(['file', []], [$m['source'], $m['done']]);
        self::assertNotSame('2020-01-01T00:00:00+00:00', $m['at']);

        // ohne Einstellungen in der Sicherung: die vorhandenen bekommen den Merker und bleiben sonst, wie sie sind
        $this->call('DELETE', '/api/backup/followup');
        $before = $this->settingsFile();
        $noSettings = $backup;
        unset($noSettings['settings']);
        self::assertSame(200, $this->call('POST', '/api/backup/import', $noSettings)['status']);
        $after = $this->settingsFile();
        self::assertSame('file', $after[RestoreFollowup::KEY]['source'] ?? null);
        unset($after[RestoreFollowup::KEY]);
        self::assertSame($before, $after, 'sonst unverändert');
    }

    public function testDoneByHandAndClear(): void
    {
        $this->startServer(['language' => 'de']);
        $nothing = $this->call('POST', '/api/backup/followup', ['done' => 'connections']);
        self::assertSame([200, null], [$nothing['status'], $nothing['data']['restore_followup']], 'ohne Merker: nichts');
        self::assertArrayNotHasKey(RestoreFollowup::KEY, $this->settingsFile());

        self::assertSame(200, $this->call('POST', '/api/backup/import', $this->ownBackup())['status']);
        $d = $this->call('POST', '/api/backup/followup', ['done' => 'connections']);
        self::assertSame(200, $d['status'], $d['body']);
        self::assertSame(['connections'], $d['data']['restore_followup']['done']);
        $this->call('POST', '/api/backup/followup', ['done' => 'access']);
        $again = $this->call('POST', '/api/backup/followup', ['done' => 'connections']);
        self::assertSame(['access', 'connections'], $again['data']['restore_followup']['done'], 'je Punkt einmal, in fester Reihenfolge');
        self::assertSame(['access', 'connections'], $this->followup()['done']);
        foreach (['xyz', null, ['access'], 1] as $bad) {
            $x = $this->call('POST', '/api/backup/followup', ['done' => $bad]);
            self::assertSame([400, 'errors.settings.valueInvalid'], [$x['status'], $x['code']], json_encode($bad));
        }
        $c = $this->call('DELETE', '/api/backup/followup');
        self::assertSame([200, null], [$c['status'], $c['data']['restore_followup']]);
        self::assertNull($this->followup());
        self::assertArrayNotHasKey(RestoreFollowup::KEY, $this->settingsFile());
        self::assertSame(200, $this->call('DELETE', '/api/backup/followup')['status'], 'zweimal: nichts zu tun');
    }

    public function testABrokenMarkerReadsAsNone(): void
    {
        $this->startServer(['language' => 'de', RestoreFollowup::KEY => ['at' => 'gestern', 'source' => 'file']]);
        self::assertNull($this->followup(), 'kein Zeitpunkt');
        self::assertNull(RestoreFollowup::of(['at' => '2026-11-29T10:00:00+01:00', 'source' => 'cloud']), 'unbekannte Quelle');
        self::assertSame(['at' => '2026-11-29T10:00:00+01:00', 'source' => 'file', 'done' => ['haToken']],
            RestoreFollowup::of(['at' => '2026-11-29T10:00:00+01:00', 'source' => 'file', 'done' => ['xyz', 'haToken', 'haToken']]), 'nur bekannte Punkte, je einmal');
    }

    public function testOnlyAdminsChangeTheMarker(): void
    {
        $this->startServer(['language' => 'de']);
        $login = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123']));
        preg_match('/et_session=([^;]+)/', $login['headers']['set-cookie'] ?? '', $m);
        $admin = ['Cookie: et_session=' . ($m[1] ?? '')];
        $this->call('POST', '/api/users', ['name' => 'Anna', 'password' => 'annas-passwort', 'role' => 'member'], $admin);
        $ml = $this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => 'Anna', 'password' => 'annas-passwort']));
        preg_match('/et_session=([^;]+)/', $ml['headers']['set-cookie'] ?? '', $mm);
        $member = ['Cookie: et_session=' . ($mm[1] ?? '')];
        foreach ([['POST', ['done' => 'access']], ['DELETE', null]] as [$method, $body]) {
            $r = $this->call($method, '/api/backup/followup', $body, $member);
            self::assertSame([403, 'errors.auth.adminOnly'], [$r['status'], $r['code']], $method);
        }
        self::assertSame(200, $this->call('DELETE', '/api/backup/followup', null, $admin)['status']);
    }
}
