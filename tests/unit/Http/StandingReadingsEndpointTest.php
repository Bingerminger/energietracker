<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.14.0 (#69, E11) — „Stehende Stände entfernen“ über HTTP: die Liste (`GET …/standing-readings`), das Löschen
 * (`POST …/standing-readings/remove`), der Hinweis in der Agenda und Rückgängig über den Verlauf. Rechte wie beim
 * Löschen einer Ablesung: Verwalter und Mitglied ja, ein Schlüssel nur zum Lesen nur lesen.
 */
final class StandingReadingsEndpointTest extends HttpServerTestCase
{
    private string $meterId = '';

    private function send(string $method, string $path, ?array $payload = null, array $headers = []): array
    {
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json'], $headers), $payload === null ? null : json_encode($payload));
        $r['json'] = json_decode($r['body'], true);
        return $r;
    }

    private function cookieFrom(array $r): array
    {
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        return ['Cookie: et_session=' . ($m[1] ?? '')];
    }

    private function day(int $n): string
    {
        return $this->appToday($n);
    }

    /** Strom aus Home Assistant: zählt bis vor 12 Tagen, steht bis vor 4 Tagen, zählt wieder ab vor 3 Tagen. */
    private function seed(): void
    {
        $meters = json_decode((string)file_get_contents($this->dataDir . '/strom/meters.json'), true);
        $this->meterId = (string)$meters[0]['id'];
        $device = (string)$meters[0]['devices'][0]['id'];
        $rows = [];
        for ($n = -16; $n <= 0; $n++) {
            $c = $n <= -12 ? 1000.0 + 8.0 * ($n + 16) : ($n <= -4 ? 1032.0 : 1080.0 + $n);
            $rows[] = ['id' => 'r' . ($n + 16), 'meter_id' => $this->meterId, 'device_id' => $device, 'date' => $this->day($n), 'counter' => $c,
                'price_cents' => null, 'note' => 'Home Assistant', 'is_estimated' => false, 'is_future' => false, 'source' => 'ingest'];
        }
        file_put_contents($this->dataDir . '/strom/readings.json', json_encode($rows));
    }

    private function path(string $tail = ''): string
    {
        return '/api/utility/strom/meters/' . rawurlencode($this->meterId) . '/standing-readings' . $tail;
    }

    public function testListRemoveAndUndoWithoutLogin(): void
    {
        $this->startServer();
        $this->seed();
        $list = $this->json('GET', $this->path());
        self::assertSame(['strom', $this->meterId, 'kWh', 3], [$list['utility'], $list['meter_id'], $list['unit'], $list['threshold']]);
        self::assertCount(1, $list['gaps']);
        $gap = $list['gaps'][0];
        self::assertSame([$this->day(-12), $this->day(-4), $this->day(-3), 8, false], [$gap['changed_on'], $gap['last_standing'], $gap['resumed_on'],
            $gap['days_unchanged'], $gap['dismissed']]);
        // v3.15.0 (#113) — dazu Notiz und „Stand ist richtig“ für den Dialog (additiv)
        self::assertSame(['id', 'date', 'counter', 'note', 'is_verified'], array_keys($gap['readings'][0]));
        self::assertCount(8, $gap['readings']);

        $events = array_values(array_filter($this->json('GET', '/api/agenda?days=30')['events'], fn($e) => $e['kind'] === 'reading_catchup'));
        self::assertCount(1, $events, 'Hinweis unter „Zu tun“');
        self::assertTrue($events[0]['due_now'] && $events[0]['can_mark_done']);
        $todo = $this->json('GET', '/api/todo');
        self::assertContains('reading_catchup', array_column($todo['items'] ?? [], 'kind'), 'im Sensor „Zu tun“');

        $bad = $this->send('POST', $this->path('/remove'), ['changed_on' => $gap['changed_on'], 'ids' => ['r1']]);
        self::assertSame([409, 'errors.reading.standingChanged'], [$bad['status'], $bad['json']['code'] ?? null]);
        self::assertSame([404, 'errors.reading.standingNotFound'], (fn($r) => [$r['status'], $r['json']['code'] ?? null])(
            $this->send('POST', $this->path('/remove'), ['changed_on' => '2020-01-01'])));
        self::assertSame(400, $this->send('POST', $this->path('/remove'), ['changed_on' => 'gestern'])['status']);

        $res = $this->send('POST', $this->path('/remove'), ['changed_on' => $gap['changed_on'], 'ids' => array_column($gap['readings'], 'id')]);
        self::assertSame(200, $res['status']);
        self::assertSame(8, $res['json']['data']['removed']);
        $id = $res['json']['data']['activity_id'];
        self::assertSame([], $this->json('GET', $this->path())['gaps']);
        self::assertCount(9, $this->json('GET', '/api/utility/strom/readings?meter_id=' . rawurlencode($this->meterId)));
        $entry = array_values(array_filter($this->json('GET', '/api/activity'), fn($e) => $e['id'] === $id))[0];
        self::assertSame(['updated', 'reading_catchup', 'records'], [$entry['action'], $entry['subject']['kind'], $entry['revert']['type']]);

        // ein Stand an einem entfernten Tag: Rückgängig ändert nichts
        $created = $this->json('POST', '/api/utility/strom/readings', ['meter_id' => $this->meterId, 'date' => $this->day(-6), 'counter' => 1050.0]);
        $taken = $this->send('POST', "/api/activity/$id/undo");
        self::assertSame([409, 'errors.reading.standingTaken'], [$taken['status'], $taken['json']['code'] ?? null]);
        self::assertSame(200, $this->send('DELETE', '/api/utility/strom/readings/' . $created['id'])['status']);
        $undo = $this->send('POST', "/api/activity/$id/undo");
        self::assertSame([200, true], [$undo['status'], $undo['json']['data']['reverted'] ?? null]);
        self::assertCount(17, $this->json('GET', '/api/utility/strom/readings?meter_id=' . rawurlencode($this->meterId)), 'alle wieder da');
        self::assertCount(1, $this->json('GET', $this->path())['gaps']);
    }

    /**
     * v3.14.0 — Beide Meldungen mit Tag nennen ihn in der Schreibweise der Sprache wie jede andere Meldung (de TT.MM.JJJJ,
     * en TT/MM/JJJJ), nicht als JJJJ-MM-TT im Satz.
     */
    public function testTheMessagesNameTheDayInTheFormatOfTheLanguage(): void
    {
        $this->startServer();
        $this->seed();
        $de = $this->send('POST', $this->path('/remove'), ['changed_on' => '2021-03-07']);
        $en = $this->send('POST', $this->path('/remove'), ['changed_on' => '2021-03-07'], ['X-ET-Language: en']);
        self::assertSame([404, 'Für diesen Zähler gibt es keine stehenden Stände nach dem 07.03.2021.'], [$de['status'], $de['json']['error'] ?? null]);
        self::assertSame([404, 'This meter has no unchanged readings after 07/03/2021.'], [$en['status'], $en['json']['error'] ?? null]);

        $gap = $this->json('GET', $this->path())['gaps'][0];
        $id = $this->send('POST', $this->path('/remove'), ['changed_on' => $gap['changed_on']])['json']['data']['activity_id'];
        $this->json('POST', '/api/utility/strom/readings', ['meter_id' => $this->meterId, 'date' => $this->day(-7), 'counter' => 1044.0]);
        [$y, $m, $d] = explode('-', $this->day(-7));
        $taken = $this->send('POST', "/api/activity/$id/undo");
        $takenEn = $this->send('POST', "/api/activity/$id/undo", null, ['X-ET-Language: en']);
        self::assertSame([409, "Rückgängig geht nicht: Am $d.$m.$y steht inzwischen ein anderer Stand dieses Zählers."], [$taken['status'], $taken['json']['error'] ?? null]);
        self::assertSame([409, "Cannot undo: there is now another reading of this meter on $d/$m/$y."], [$takenEn['status'], $takenEn['json']['error'] ?? null]);
    }

    public function testRolesLikeDeletingAReading(): void
    {
        $this->startServer();
        $this->seed();
        $admin = $this->cookieFrom($this->send('POST', '/api/session/password', ['password' => 'geheim-123']));
        $this->json('POST', '/api/users', ['name' => 'Anna', 'password' => 'annas-passwort', 'role' => 'member'], $admin);
        $member = $this->cookieFrom($this->send('POST', '/api/session', ['name' => 'Anna', 'password' => 'annas-passwort']));
        $read = ['Authorization: Bearer ' . $this->json('POST', '/api/auth/keys', ['name' => 'Anzeige', 'scope' => 'read'], $admin)['key']];

        self::assertSame(401, $this->send('GET', $this->path())['status'], 'ohne Anmeldung nichts');
        $list = $this->send('GET', $this->path(), null, $read);
        self::assertSame(200, $list['status'], 'lesen darf der Lese-Schlüssel');
        $changed = $list['json']['data']['gaps'][0]['changed_on'];
        $ro = $this->send('POST', $this->path('/remove'), ['changed_on' => $changed], $read);
        self::assertSame([403, 'errors.auth.readOnlyKey'], [$ro['status'], $ro['json']['code'] ?? null]);
        self::assertCount(1, $this->json('GET', $this->path(), null, $admin)['gaps'], 'nichts gelöscht');

        $byMember = $this->send('POST', $this->path('/remove'), ['changed_on' => $changed], $member);
        self::assertSame(200, $byMember['status'], 'Mitglied darf wie beim Löschen einer Ablesung');
        $entry = $byMember['json']['data']['entry'];
        self::assertSame(['type' => 'person', 'name' => 'Anna'], array_intersect_key($entry['by'], ['type' => 1, 'name' => 1]), 'im Verlauf mit Namen');
        self::assertSame(200, $this->send('POST', '/api/activity/' . $entry['id'] . '/undo', null, $member)['status'], 'Rückgängig auch als Mitglied');
    }
}
