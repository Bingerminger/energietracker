<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\HttpStatusException;
use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\AgendaService;
use Energietracker\Services\HomeAssistant\Todo;
use Energietracker\Services\HomeAssistantNotifyService;
use Energietracker\Services\I18nService;
use Energietracker\Services\InstanceService;
use Energietracker\Services\SettingsService;
use Energietracker\Support\Input;

/**
 * v3.9.0 (F1033, GitHub #36) — Home Assistant: Sensor „Zu tun“ und
 * Benachrichtigungen.
 *
 *   GET   /api/todo                       fällige Punkte aus „Zu tun“: Anzahl,
 *                                         überfällig, nächster Punkt, Liste (Klasse A);
 *                                         v3.10.0 bald fällig und nächster Termin;
 *                                         v3.15.0 je Punkt, ob und wie man ihn abhakt
 *   POST  /api/todo/done                  v3.15.0 (B1, #83) — einen Punkt abhaken {uid, occurrence}
 *                                         (Klasse A; Schlüssel `read_todo` oder mit Schreibrecht)
 *   GET   /api/homeassistant/notify       Stand der Benachrichtigungen, nie
 *                                         Webhook-ID oder Token (`has_webhook`, `has_token`)
 *   PATCH /api/homeassistant/notify       speichern, nur Verwalter (App::adminOnly)
 *   POST  /api/homeassistant/notify/test  Testnachricht, nur Verwalter
 */
final class HomeAssistantController
{
    public function __construct(
        private HomeAssistantNotifyService $notify,
        private AgendaService $agenda,
        private InstanceService $instance,
        private SettingsService $settings,
        private ?I18nService $i18n = null,   // v3.15.0 (B1) — Satz am Punkt, was der Haken heißt
    ) {}

    public function todo(Request $req): never
    {
        // v3.10.0 (#36) — dazu `soon` im Vorlauf „bald fällig“ und `next_upcoming`
        $today = date('Y-m-d');
        Response::json(Todo::summary($this->agenda->events(HomeAssistantNotifyService::HORIZON_DAYS, $today), $this->instance->id(),
            $today, (int)$this->settings->get('reminder_warn_days_before', 14), $this->i18n));
    }

    /**
     * v3.15.0 (B1, #83, E75) — einen Punkt aus „Zu tun“ abhaken, wie in der App (AgendaService::markDone: nur Arten aus
     * ActivityService::MANUAL_KINDS, sonst 422; anderes Vorkommen 409; unbekannt 404), mit Eintrag im Verlauf und
     * Rückgängig in der App. Heute erledigt, ohne Notiz und ohne Beleg; den Kündigungsstichtag nie „gekündigt“ (das
     * entscheidet man in der App). `occurrence` ist Pflicht (400 `errors.todo.occurrenceMissing`), damit ein
     * wiederholter Aufruf nie ein späteres Vorkommen abhakt. 201 mit dem Eintrag, schon erledigt 200 mit `duplicate: true`.
     */
    public function done(Request $req): never
    {
        $in = is_array($req->body) ? $req->body : [];
        Input::assertTexts($in, ['uid', 'occurrence']);
        // Das Vorkommen ist Pflicht: Ohne es hakte ein wiederholter Aufruf bei einem Termin das nächste Vorkommen ab
        if (!is_string($in['occurrence'] ?? null) || $in['occurrence'] === '') {
            throw new HttpStatusException(400, 'errors.todo.occurrenceMissing');
        }
        $r = $this->agenda->markDone(['uid' => $in['uid'] ?? null, 'occurrence' => $in['occurrence']]);
        $duplicate = !empty($r['duplicate']);
        Response::json([
            'todo_version' => Todo::VERSION,
            'uid'          => (string)$r['event']['uid'],
            'occurrence'   => (string)$r['event']['occurrence'],
            'activity_id'  => $r['activity_id'],
            'duplicate'    => $duplicate,
        ], $duplicate ? 200 : 201);
    }

    public function show(Request $req): never
    {
        Response::json($this->notify->status());
    }

    public function update(Request $req): never
    {
        Response::json($this->notify->update(is_array($req->body) ? $req->body : []));
    }

    public function test(Request $req): never
    {
        Response::json($this->notify->sendTest());
    }
}
