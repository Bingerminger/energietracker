<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (GitHub #121) — Die Notiz im Verlauf nimmt nur Text oder `null`, wie „Zuständig“. Bis v3.14 nahm
 * ActivityService::cleanNote jeden Skalar: 5 wurde „5“, true wurde „1“. Beim Erledigen eines Termins
 * (`POST /api/reminders/{id}/done`) wandelte schon der Controller Zahl und Wahrheitswert in Text und ließ eine Liste
 * still fallen. Jetzt antworten alle drei Wege mit 400 `errors.activity.noteInvalid` (derselbe Code wie bisher bei
 * einer Liste) und ändern nichts; eine Sicherung mit einer solchen Notiz spielt der Import nicht ein (Lektion 121).
 */
#[CoversNothing]
final class ActivityNoteTextOnlyEndpointTest extends HttpServerTestCase
{
    /** @return array{status:int, code:?string, data:mixed, detail:mixed} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : (string)json_encode($payload));
        $b = (array)json_decode($r['body'], true);
        return ['status' => $r['status'], 'code' => $b['code'] ?? null, 'data' => $b['data'] ?? null, 'detail' => $b['detail'] ?? null];
    }

    /** Fälliger Termin (gestern), jährlich; @return array{0:string,1:string} Termin-ID, Agenda-UID */
    private function dueReminder(string $title): array
    {
        $r = $this->call('POST', '/api/reminders', ['title' => $title, 'category' => 'custom',
            'next_due' => $this->appToday(-1), 'recurrence' => 'yearly']);
        self::assertContains($r['status'], [200, 201]);
        return [(string)$r['data']['id'], 'reminder-' . $r['data']['id']];
    }

    public function testEveryWayIntoTheHistoryTakesTextOnly(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        [$rid, $uid] = $this->dueReminder('Rauchmelder prüfen');
        self::assertSame(200, $this->call('POST', "/api/reminders/$rid/done", ['note' => 'erledigt'])['status']);
        $act = (string)$this->json('GET', '/api/activity')[0]['id'];
        $noText = ['Zahl' => 5, 'Kommazahl' => 1.5, 'wahr' => true, 'falsch' => false, 'Liste' => ['x']];

        // 1. Notiz ändern
        foreach ($noText as $what => $note) {
            $r = $this->call('PATCH', "/api/activity/$act", ['note' => $note]);
            self::assertSame([400, 'errors.activity.noteInvalid'], [$r['status'], $r['code']], "PATCH, $what");
        }
        self::assertSame('erledigt', $this->json('GET', '/api/activity')[0]['note'], 'nichts geändert');
        self::assertSame('neu', $this->call('PATCH', "/api/activity/$act", ['note' => 'neu'])['data']['note'] ?? null, 'Text bleibt erlaubt');
        self::assertSame('', $this->call('PATCH', "/api/activity/$act", ['note' => null])['data']['note'] ?? null, 'null heißt keine Notiz');

        // 2. Termin erledigen (Controller der Termine)
        [$rid2, $uid2] = $this->dueReminder('Filter wechseln');
        $before = count($this->json('GET', '/api/activity'));
        foreach ($noText as $what => $note) {
            $r = $this->call('POST', "/api/reminders/$rid2/done", ['note' => $note]);
            self::assertSame([400, 'errors.activity.noteInvalid'], [$r['status'], $r['code']], "Termin erledigt, $what");
        }
        self::assertCount($before, $this->json('GET', '/api/activity'), 'kein Eintrag im Verlauf');
        // 3. Abhaken in der Agenda (derselbe Termin, über AgendaService)
        $events = array_values(array_filter($this->json('GET', '/api/agenda?days=30')['events'], fn($e) => $e['uid'] === $uid2));
        self::assertCount(1, $events, 'der Termin ist noch offen');
        foreach ($noText as $what => $note) {
            $r = $this->call('POST', '/api/agenda/done', ['uid' => $uid2, 'occurrence' => $events[0]['occurrence'], 'note' => $note]);
            self::assertSame([400, 'errors.activity.noteInvalid'], [$r['status'], $r['code']], "Agenda, $what");
        }
        self::assertCount($before, $this->json('GET', '/api/activity'), 'kein Eintrag im Verlauf');
        // Gegenstück: mit Text geht beides wie bisher
        $done = $this->call('POST', '/api/agenda/done', ['uid' => $uid2, 'occurrence' => $events[0]['occurrence'], 'note' => '5']);
        self::assertSame([201, '5'], [$done['status'], $done['data']['entry']['note'] ?? null], 'Text „5“ bleibt erlaubt');
        self::assertSame(200, $this->call('POST', "/api/reminders/$rid/done", ['note' => 'zweimal'])['status']);
        self::assertContains($uid, array_column(array_column($this->json('GET', '/api/activity'), 'subject'), 'uid'));
    }

    /** Eine Sicherung nimmt nur, was die Schreibwege nähmen: Notiz als Zahl → Problem `note`, nichts eingespielt. */
    public function testABackupWithANoteThatIsNoTextIsRejected(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        [$rid] = $this->dueReminder('Rauchmelder prüfen');
        self::assertSame(200, $this->call('POST', "/api/reminders/$rid/done", ['note' => 'erledigt'])['status']);
        $export = $this->json('GET', '/api/backup/export');
        self::assertSame('erledigt', $export['activity'][0]['note'] ?? null);

        foreach ([5, true] as $note) {
            $bad = $export;
            $bad['activity'][0]['note'] = $note;
            $r = $this->call('POST', '/api/backup/import?dry_run=1', $bad);
            self::assertSame(400, $r['status'], json_encode($r));
            self::assertContains(['pot' => 'activity', 'index' => 0, 'problem' => 'note'], (array)($r['detail']['problems'] ?? []), json_encode($r['detail']));
        }
        // Gegenstück: die Sicherung, wie sie ist, geht durch (sonst prüfte die Schleife oben nichts)
        self::assertSame(200, $this->call('POST', '/api/backup/import?dry_run=1', $export)['status']);
    }

    /** Die Referenz sagt, was die Tests oben halten (Marke `activity-note-text`, DE und EN). */
    public function testTheApiReferenceSaysSo(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $file) {
            $md = (string)file_get_contents("$root/$file");
            self::assertSame(1, preg_match('/<!-- doc-claim: activity-note-text -->(.*?)<!-- \/doc-claim -->/su', $md, $m), "$file: Marke fehlt");
            $claim = (string)preg_replace('/\s+/u', ' ', $m[1]);
            foreach (['*(v3.15.0)*', '`400` `errors.activity.noteInvalid`', '`POST /api/agenda/done`', '`POST /api/reminders/{id}/done`',
                      '`note` in `detail.problems`'] as $want) {
                self::assertStringContainsString($want, $claim, "$file: $want");
            }
        }
    }
}
