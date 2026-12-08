<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Fehlerantworten über HTTP mit der Verdrahtung aus src/bootstrap.php:
 *
 *  - Zu lange Texte melden sich überall gleich: `400 errors.common.tooLong` mit `detail {field, max, length}`, auch die
 *    Notiz im Verlauf (bis 500 Zeichen) und der Name der zuständigen Person an einem Termin (bis 60). Bis v3.13 kamen
 *    dort `errors.activity.noteInvalid` bzw. `errors.reminder.assigneeInvalid` ohne `detail`. Kein Text und
 *    Steuerzeichen im Namen bleiben eigene Fehler.
 *  - Die Rücknahme einer Übernahme, deren Daten sich seitdem geändert haben (`409 errors.activity.undoChanged`), nennt
 *    die geänderten Datensätze im Körper (`detail.changed`), wie `docs/referenz/api.md` es zusagt. Bis v3.13 standen sie
 *    als Kopfzeile `changed: Array` da, und das Protokoll hatte die Warnung „Array to string conversion“.
 */
#[CoversNothing]
final class ErrorDetailEndpointTest extends HttpServerTestCase
{
    private string $key = '';

    /** @return array{status:int, headers:array<string,string>, body:array<string,mixed>} */
    private function send(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? '{}' : (string)json_encode($payload));
        return ['status' => $r['status'], 'headers' => $r['headers'], 'body' => (array)json_decode($r['body'], true)];
    }

    /** @return array<string,mixed> `result` der Antwort */
    private function tool(string $name, array $args): array
    {
        $msg = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object)$args]];
        $r = $this->request('POST', '/api/mcp', ['Content-Type: application/json', 'Accept: application/json, text/event-stream',
            "Authorization: Bearer {$this->key}"], (string)json_encode($msg));
        self::assertSame(200, $r['status'], $r['body']);
        return (array)(json_decode($r['body'], true)['result'] ?? []);
    }

    /** @param array<string,mixed> $r */
    private static function answer(array $r): array
    {
        return [$r['status'], $r['body']['code'] ?? null, $r['body']['detail'] ?? null];
    }

    public function testTooLongTextsAnswerWithFieldLimitAndLength(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        $base = ['title' => 'Rauchmelder prüfen', 'category' => 'custom', 'next_due' => '2026-01-15', 'recurrence' => 'none'];

        // Name der zuständigen Person: 60 gehen, 61 nicht, beim Anlegen und beim Ändern; gespeichert wird nichts
        $created = $this->send('POST', '/api/reminders', $base + ['assignee' => str_repeat('x', 60)]);
        self::assertContains($created['status'], [200, 201], json_encode($created['body']));
        $rid = (string)$created['body']['data']['id'];
        self::assertSame([400, 'errors.common.tooLong', ['field' => 'assignee', 'max' => 60, 'length' => 61]],
            self::answer($this->send('POST', '/api/reminders', $base + ['assignee' => str_repeat('x', 61)])));
        self::assertCount(1, (array)$this->json('GET', '/api/reminders'), 'kein zweiter Termin');
        self::assertSame([400, 'errors.common.tooLong', ['field' => 'assignee', 'max' => 60, 'length' => 61]],
            self::answer($this->send('PATCH', "/api/reminders/$rid", ['assignee' => str_repeat('y', 61)])));
        self::assertSame(str_repeat('x', 60), $this->json('GET', '/api/reminders')[0]['assignee'], 'unverändert');
        // gezählt wird ohne Leerraum am Rand, wie gespeichert wird
        self::assertSame(200, $this->send('PATCH', "/api/reminders/$rid", ['assignee' => '  ' . str_repeat('z', 60) . '  '])['status']);
        // Steuerzeichen und kein Text bleiben eigene Fehler, ohne Feldangaben
        self::assertSame([400, 'errors.reminder.assigneeInvalid', null], self::answer($this->send('PATCH', "/api/reminders/$rid", ['assignee' => "An\nna"])));
        self::assertSame([400, 'errors.reminder.assigneeInvalid', null], self::answer($this->send('PATCH', "/api/reminders/$rid", ['assignee' => ['Anna']])));
        // so war es schon: der Titel über 300 Zeichen
        self::assertSame([400, 'errors.common.tooLong', ['field' => 'title', 'max' => 300, 'length' => 301]],
            self::answer($this->send('POST', '/api/reminders', ['title' => str_repeat('t', 301)] + $base)));

        // Notiz im Verlauf: beim Erledigen und beim Ändern bis 500 Zeichen
        self::assertSame([400, 'errors.common.tooLong', ['field' => 'note', 'max' => 500, 'length' => 501]],
            self::answer($this->send('POST', "/api/reminders/$rid/done", ['note' => str_repeat('n', 501)])));
        self::assertSame([], (array)$this->json('GET', '/api/activity'), 'nichts erledigt');
        $done = $this->send('POST', "/api/reminders/$rid/done", ['note' => 'erledigt']);
        self::assertSame(200, $done['status'], json_encode($done['body']));
        $act = (string)$this->json('GET', '/api/activity')[0]['id'];
        self::assertSame([400, 'errors.common.tooLong', ['field' => 'note', 'max' => 500, 'length' => 501]],
            self::answer($this->send('PATCH', "/api/activity/$act", ['note' => str_repeat('n', 501)])));
        self::assertSame('erledigt', $this->json('GET', '/api/activity')[0]['note'], 'unverändert');
        // Steuerzeichen werden entfernt, bevor gezählt wird: 500 Zeichen und ein Klingelzeichen gehen durch
        self::assertSame(200, $this->send('PATCH', "/api/activity/$act", ['note' => str_repeat('n', 250) . "\x07" . str_repeat('n', 250)])['status']);
        self::assertSame(500, mb_strlen((string)$this->json('GET', '/api/activity')[0]['note']));
        // kein Text oder keine Notiz bleiben `errors.activity.noteInvalid`
        self::assertSame([400, 'errors.activity.noteInvalid', null], self::answer($this->send('PATCH', "/api/activity/$act", ['note' => ['x']])));
        self::assertSame([400, 'errors.activity.noteInvalid', null], self::answer($this->send('PATCH', "/api/activity/$act", ['other' => 1])));
    }

    /**
     * Stand 3.000 kWh am 01.11., die KI schlägt 3.110 kWh am 11.11. vor, die Person übernimmt in der App, ändert die
     * Ablesung danach von Hand auf 3.111 und drückt „Rückgängig“ am Eintrag der Übernahme. Tage in 2025: Die KI darf
     * keinen Stand in der Zukunft vorschlagen, der Test hängt so nicht am heutigen Tag.
     */
    public function testAnUndoAfterAChangeNamesTheChangedRecordsInTheBody(): void
    {
        $this->startServer(['language' => 'de', 'mcp_enabled' => true], ['ET_WEATHER' => 'off']);
        $this->key = (string)$this->json('POST', '/api/auth/keys', ['name' => 'KI', 'scope' => 'mcp_write'])['key'];
        $meter = (string)$this->json('GET', '/api/utility/strom/meters')[0]['id'];
        self::assertContains($this->send('POST', '/api/utility/strom/readings', ['meter_id' => $meter, 'date' => '2025-11-01', 'counter' => 3000])['status'], [200, 201]);

        $p = $this->tool('propose_reading', ['utility' => 'strom', 'date' => '2025-11-11', 'counter' => 3110])['structuredContent'];
        $applied = $this->send('POST', '/api/mcp/proposals/' . $p['proposal_id'] . '/apply');
        self::assertSame(200, $applied['status'], json_encode($applied['body']));
        $act = (string)array_values(array_filter((array)$this->json('GET', '/api/activity'), fn($e) => ($e['title_key'] ?? '') === 'activity.mcp.reading'))[0]['id'];
        $reading = array_values(array_filter((array)$this->json('GET', '/api/utility/strom/readings'), fn($r) => $r['date'] === '2025-11-11'))[0];
        self::assertSame(200, $this->send('PATCH', "/api/utility/strom/readings/{$reading['id']}", ['counter' => 3111])['status']);

        $u = $this->send('POST', "/api/activity/$act/undo");
        self::assertSame([409, 'errors.activity.undoChanged'], [$u['status'], $u['body']['code'] ?? null]);
        self::assertSame(['changed' => ['strom/readings.json#' . $reading['id']]], $u['body']['detail'] ?? null, 'die Liste steht im Körper');
        self::assertArrayNotHasKey('changed', $u['headers'], 'keine Kopfzeile aus der Liste');
        self::assertStringNotContainsString('Array to string conversion', $this->serverLogTail(20000));

        // nichts zurückgestellt, nicht durchgestrichen
        $now = array_values(array_filter((array)$this->json('GET', '/api/utility/strom/readings'), fn($r) => $r['date'] === '2025-11-11'))[0];
        self::assertEquals(3111, $now['counter']);
        $e = array_values(array_filter((array)$this->json('GET', '/api/activity'), fn($x) => $x['id'] === $act))[0];
        self::assertArrayNotHasKey('undone', $e);
    }
}
