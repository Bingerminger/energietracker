<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Http\ErrorHandler;
use Energietracker\Http\HttpStatusException;
use Energietracker\Services\ActivityService;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\ServiceTestCase;

/**
 * v3.14.0 — Was `docs/referenz/api.md` (DE und EN) zu drei Fehlerantworten zusagt, liefert die App:
 *
 *  - Rücknahme nach einer späteren Änderung: `409 errors.activity.undoChanged` mit `detail.changed` (die geänderten
 *    Datensätze) im Körper, ohne zusätzliche Kopfzeilen;
 *  - Notiz im Verlauf und Name der zuständigen Person über der Grenze: `errors.common.tooLong` mit Feld, Grenze und
 *    Länge, die Grenze wie in der Doku.
 *
 * Die Antwort entsteht wie über HTTP aus der Ausnahme (ErrorHandler::describe); den Weg über den Server prüft
 * ErrorDetailEndpointTest.
 */
final class ErrorDetailDocsTest extends ServiceTestCase
{
    /** Absatz der Referenz, der mit `$start` beginnt (bis zur nächsten Leerzeile), in einer Zeile. */
    private static function paragraph(string $lang, string $start): string
    {
        $file = dirname(__DIR__, 3) . ($lang === 'en' ? '/docs/en/referenz/api.md' : '/docs/referenz/api.md');
        $lines = explode("\n", (string)file_get_contents($file));
        $out = [];
        foreach ($lines as $l) {
            if ($out === [] && !str_starts_with($l, $start)) continue;
            if ($out !== [] && trim($l) === '') break;
            $out[] = trim($l);
        }
        self::assertNotSame([], $out, "$lang: Absatz „{$start}“ fehlt");
        return implode(' ', $out);
    }

    /** @return array<string,mixed> Körper der Fehlerantwort, Kopfzeilen */
    private static function answer(callable $fn): array
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            $d = ErrorHandler::describe($e, 'err_test');
            return ['status' => $d['status'], 'code' => $d['payload']['code'], 'detail' => $d['payload']['detail'] ?? null, 'headers' => $d['headers']];
        }
        self::fail('keine Fehlerantwort');
    }

    public function testTheUndoConflictCarriesTheChangedRecordsAsTheDocsSay(): void
    {
        foreach (['de' => '`409` `errors.activity.undoChanged` mit `detail.changed`', 'en' => '`409` `errors.activity.undoChanged` with `detail.changed`'] as $lang => $claim) {
            self::assertStringContainsString($claim, self::paragraph($lang, '**`POST /api/activity/{id}/undo`**'), $lang);
        }
        // eine Übernahme mit Rückweg (wie ProposalApplier), danach von Hand geändert
        $activity = new ActivityService($this->store, $this->settings, $this->i18n);
        [$reading, $changes] = $activity->capturing(fn(): array => $this->readings->create('strom',
            ['meter_id' => 'm_strom_default', 'date' => '2025-11-11', 'counter' => 3110]));
        $entry = $activity->record(['action' => 'updated', 'subject' => ['kind' => 'reading', 'uid' => 'reading:strom:' . $reading['id'],
            'occurrence' => 'reading:strom:' . $reading['id'] . '@mcp'], 'by' => ['type' => 'key', 'name' => 'KI', 'via' => 'mcp']]);
        $activity->attachRevert([(string)$entry['id']], $changes, []);
        $this->readings->update('strom', (string)$reading['id'], ['counter' => 3111]);

        $a = self::answer(fn() => $activity->undo((string)$entry['id']));
        self::assertSame([409, 'errors.activity.undoChanged'], [$a['status'], $a['code']]);
        self::assertSame(['changed' => ['strom/readings.json#' . $reading['id']]], $a['detail']);
        self::assertSame([], $a['headers'], 'keine Kopfzeilen aus der Liste');
        self::assertSame(3111.0, (float)$this->readings->list('strom', 'm_strom_default')[0]['counter'], 'nichts zurückgestellt');
    }

    /** Kopfzeilen bleiben für echte Kopfzeilen: 503 mit `Retry-After`, ohne `detail`. */
    public function testHeadersStayForRealHeaders(): void
    {
        $d = ErrorHandler::describe(new HttpStatusException(503, 'errors.http.busy', [], ['Retry-After' => '5'], 'write lock busy'), 'err_test');
        self::assertSame(['Retry-After' => '5'], $d['headers']);
        self::assertArrayNotHasKey('detail', $d['payload']);
    }

    public function testATooLongNoteAnswersLikeEveryTextFieldAsTheDocsSay(): void
    {
        $activity = new ActivityService($this->store, $this->settings, $this->i18n);
        $entry = $activity->record(['action' => 'done', 'subject' => ['kind' => 'reminder', 'uid' => 'reminder:x', 'occurrence' => 'reminder:x@1']]);
        $a = self::answer(fn() => $activity->setNote((string)$entry['id'], str_repeat('n', 501)));
        self::assertSame([400, 'errors.common.tooLong', ['field' => 'note', 'max' => 500, 'length' => 501]], [$a['status'], $a['code'], $a['detail']]);
        foreach (['de', 'en'] as $lang) {
            $p = self::paragraph($lang, '**`PATCH /api/activity/{id}`**');
            self::assertStringContainsString('`errors.common.tooLong`', $p, $lang);
            self::assertStringContainsString('`detail {field: "note", max: ' . $a['detail']['max'] . ', length}`', $p, "$lang: dieselbe Grenze");
            self::assertStringContainsString('`errors.activity.noteInvalid`', $p, "$lang: kein Text bleibt ein eigener Fehler");
        }
    }

    public function testATooLongAssigneeAnswersLikeEveryTextFieldAsTheDocsSay(): void
    {
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $a = self::answer(fn() => $reminders->create(['title' => 'Rauchmelder prüfen', 'category' => 'custom', 'next_due' => '2026-01-15',
            'recurrence' => 'none', 'assignee' => str_repeat('x', 61)]));
        self::assertSame([400, 'errors.common.tooLong', ['field' => 'assignee', 'max' => 60, 'length' => 61]], [$a['status'], $a['code'], $a['detail']]);
        foreach (['de' => '`GET /api/reminders` liefert alle vier immer', 'en' => '`GET /api/reminders` always returns all four'] as $lang => $start) {
            $p = self::paragraph($lang, $start);
            self::assertStringContainsString('`errors.common.tooLong`', $p, $lang);
            self::assertStringContainsString('`detail {field: "assignee", max: ' . $a['detail']['max'] . ', length}`', $p, "$lang: dieselbe Grenze");
            self::assertStringContainsString('`errors.reminder.assigneeInvalid`', $p, "$lang: Steuerzeichen bleiben ein eigener Fehler");
        }
        $ctrl = self::answer(fn() => $reminders->create(['title' => 'Rauchmelder prüfen', 'category' => 'custom', 'next_due' => '2026-01-15',
            'recurrence' => 'none', 'assignee' => "An\nna"]));
        self::assertSame([400, null], [$ctrl['status'], $ctrl['detail']], 'Steuerzeichen: eigener Fehler ohne Feldangaben');
        self::assertSame([], $this->store->read('reminders.json', []), 'nichts gespeichert');
    }
}
