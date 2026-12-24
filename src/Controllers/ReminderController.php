<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\HttpStatusException;
use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\ActivityService;
use Energietracker\Services\ReminderService;

/**
 * v1.3.0 — Termin-/Wartungserinnerungen.
 *   GET    /api/reminders
 *   POST   /api/reminders
 *   PATCH  /api/reminders/{id}
 *   DELETE /api/reminders/{id}
 *   POST   /api/reminders/{id}/done   {done_date?, note?, attachment_id?}
 *          v3.4.0 (F1024) — mit Verlaufseintrag, Antwort zusätzlich `activity_id`
 */
final class ReminderController
{
    public function __construct(private ReminderService $reminders) {}

    public function index(Request $req): never
    {
        Response::json($this->reminders->listWithStatus());
    }

    public function create(Request $req): never
    {
        Response::json($this->reminders->create((array)$req->body), 201);
    }

    public function update(Request $req): never
    {
        Response::json($this->reminders->update($req->param('id'), (array)$req->body));
    }

    public function destroy(Request $req): never
    {
        $this->reminders->delete($req->param('id'));
        Response::json(['deleted' => true]);
    }

    public function done(Request $req): never
    {
        $b = is_array($req->body) ? $req->body : [];
        $str = fn(string $k): ?string => isset($b[$k]) && is_scalar($b[$k]) && $b[$k] !== '' ? (string)$b[$k] : null;
        // v3.15.0 (#121) — die Notiz kommt in den Verlauf und ist dort nur Text (ActivityService::cleanNote): Zahl,
        // Wahrheitswert und Liste sind 400. Bis v3.14 wurde 5 hier zu „5“, true zu „1“, eine Liste fiel still weg
        $note = $b['note'] ?? null;
        if ($note !== null && !is_string($note)) throw new HttpStatusException(400, 'errors.activity.noteInvalid', ['max' => ActivityService::NOTE_MAX]);
        Response::json($this->reminders->markDone($req->param('id'), $str('done_date'), $note === '' ? null : $note, $str('attachment_id')));
    }
}
