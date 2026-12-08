<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Wortlaut der Fehler zu Texten über HTTP, in der Sprache der Anfrage (`X-ET-Language`), Status, Code und
 * `detail` unverändert:
 *  - zu lang: `errors.common.tooLong` nennt das Feld mit seiner Bezeichnung aus dem Formular („„Titel“ ist zu lang …“),
 *    `detail.field` bleibt der Schlüssel;
 *  - `errors.activity.noteInvalid` kommt nur noch ohne Text (Liste statt Text, `PATCH` ohne `note`) und sagt das;
 *  - `errors.reminder.assigneeInvalid` kommt nur noch ohne Text oder mit Steuerzeichen (Zeilenumbruch) und sagt das.
 * Bis dahin nannte `tooLong` den Schlüssel („„title“ …“) und die zwei anderen redeten von der Länge.
 */
#[CoversNothing]
final class ErrorWordingEndpointTest extends HttpServerTestCase
{
    /** @return array{0:int, 1:?string, 2:string, 3:mixed} Status, Code, Text, detail */
    private function send(string $method, string $path, mixed $payload, string $lang): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", "X-ET-Language: $lang"],
            (string)json_encode($payload));
        $b = (array)json_decode($r['body'], true);
        return [$r['status'], $b['code'] ?? null, (string)($b['error'] ?? ''), $b['detail'] ?? null];
    }

    public function testTheMessagesNameTheFieldAndTheirOccasionInTheLanguageOfTheRequest(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        $base = ['title' => 'Rauchmelder prüfen', 'category' => 'custom', 'next_due' => '2026-01-15', 'recurrence' => 'none'];
        $created = $this->send('POST', '/api/reminders', $base, 'de');
        self::assertContains($created[0], [200, 201]);
        $rid = (string)$this->json('GET', '/api/reminders')[0]['id'];
        self::assertSame(200, $this->send('POST', "/api/reminders/$rid/done", ['note' => 'erledigt'], 'de')[0]);
        $act = (string)$this->json('GET', '/api/activity')[0]['id'];

        $cases = [
            'Titel 301' => ['POST', '/api/reminders', ['title' => str_repeat('t', 301)] + $base, 'errors.common.tooLong', ['field' => 'title', 'max' => 300, 'length' => 301],
                '„Titel“ ist zu lang: 301 Zeichen, erlaubt sind höchstens 300.', '“Title” is too long: 301 characters, at most 300 are allowed.'],
            'Zuständig 61' => ['PATCH', "/api/reminders/$rid", ['assignee' => str_repeat('x', 61)], 'errors.common.tooLong', ['field' => 'assignee', 'max' => 60, 'length' => 61],
                '„Zuständig“ ist zu lang: 61 Zeichen, erlaubt sind höchstens 60.', '“Responsible” is too long: 61 characters, at most 60 are allowed.'],
            'Notiz 501' => ['PATCH', "/api/activity/$act", ['note' => str_repeat('n', 501)], 'errors.common.tooLong', ['field' => 'note', 'max' => 500, 'length' => 501],
                '„Notiz“ ist zu lang: 501 Zeichen, erlaubt sind höchstens 500.', '“Note” is too long: 501 characters, at most 500 are allowed.'],
            'Zuständig mit Zeilenumbruch' => ['PATCH', "/api/reminders/$rid", ['assignee' => "An\nna"], 'errors.reminder.assigneeInvalid', null,
                '„Zuständig“ muss ein Text in einer Zeile sein, ohne Steuerzeichen.', '“Responsible” must be text on one line, without control characters.'],
            'Zuständig als Liste' => ['PATCH', "/api/reminders/$rid", ['assignee' => ['Anna']], 'errors.reminder.assigneeInvalid', null,
                '„Zuständig“ muss ein Text in einer Zeile sein, ohne Steuerzeichen.', '“Responsible” must be text on one line, without control characters.'],
            'Notiz als Liste' => ['PATCH', "/api/activity/$act", ['note' => ['x']], 'errors.activity.noteInvalid', null,
                'Die Notiz muss ein Text sein.', 'The note must be text.'],
            'ohne Notiz' => ['PATCH', "/api/activity/$act", ['other' => 1], 'errors.activity.noteInvalid', null,
                'Die Notiz muss ein Text sein.', 'The note must be text.'],
        ];
        foreach ($cases as $name => [$method, $path, $body, $code, $detail, $de, $en]) {
            self::assertSame([400, $code, $de, $detail], $this->send($method, $path, $body, 'de'), "$name (de)");
            self::assertSame([400, $code, $en, $detail], $this->send($method, $path, $body, 'en'), "$name (en)");
        }
        self::assertSame('erledigt', $this->json('GET', '/api/activity')[0]['note'], 'nichts geändert');
    }
}
