<?php
declare(strict_types=1);

namespace Energietracker\Services\HomeAssistant;

use Energietracker\Services\ActivityService;
use Energietracker\Services\I18nService;

/**
 * v3.9.0 (F1033) — die Liste „Zu tun“ für Home Assistant (`GET /api/todo`,
 * Sensor „Zu tun“, HACS-Integration, Benachrichtigungen).
 *
 * Quelle sind die Ereignisse der Agenda mit `due_now` — dieselben, aus denen
 * die Übersicht „Zu tun“ baut. Gezählt wird jedes fällige Ereignis, gleich
 * welcher Art: Eine neue Art (etwa „Heizgrenze anpassen“) zählt mit, ohne
 * dass hier etwas nachgezogen werden muss. Drei fällige Ablesungen sind drei
 * Punkte (die Übersicht fasst sie in einer Zeile zusammen).
 *
 * Reihenfolge: überfällig, dringend, fällig; dann nach Datum, dann nach Art
 * und UID (stabil). „Nächster Punkt“ ist der erste dieser Reihenfolge.
 */
final class Todo
{
    public const VERSION = 1;
    public const MAX_ITEMS = 50;
    /** v3.15.0 (B1) — Satz je Bedeutung des Hakens (ActivityService::doneMeans), als Katalogschlüssel ausgeschrieben (Lektion 73). */
    public const HINTS = [
        'done'               => 'todo.doneMeans.done',
        'bill_without_entry' => 'todo.doneMeans.billWithoutEntry',
        'not_read'           => 'todo.doneMeans.notRead',
        'standing_ok'        => 'todo.doneMeans.standingOk',
        'readings_stay'      => 'todo.doneMeans.readingsStay',
        'not_now'            => 'todo.doneMeans.notNow',
        'price_unchanged'    => 'todo.doneMeans.priceUnchanged',   // v3.15.0 (C1) — neues Jahr ohne neuen Preis
    ];
    private const RANK = ['overdue' => 0, 'urgent' => 1, 'due' => 2, 'upcoming' => 3];

    /**
     * @param list<array<string,mixed>> $events aus AgendaService::events()
     * @return list<array<string,mixed>> fällige Punkte, sortiert
     */
    public static function due(array $events): array
    {
        $due = array_values(array_filter($events, fn($e) => is_array($e) && !empty($e['due_now']) && empty($e['done'])));
        usort($due, fn($a, $b) => [self::RANK[$a['severity'] ?? 'due'] ?? 2, (string)($a['date'] ?? ''), (string)($a['kind'] ?? ''), (string)($a['uid'] ?? '')]
            <=> [self::RANK[$b['severity'] ?? 'due'] ?? 2, (string)($b['date'] ?? ''), (string)($b['kind'] ?? ''), (string)($b['uid'] ?? '')]);
        return $due;
    }

    /**
     * v3.10.0 (#36) — was noch nicht fällig ist, aber kommt: nicht `due_now`,
     * nicht erledigt, Datum ab heute; nach Datum, dann Art und UID.
     *
     * @param list<array<string,mixed>> $events
     * @return list<array<string,mixed>>
     */
    public static function upcoming(array $events, string $today): array
    {
        $coming = array_values(array_filter($events, fn($e) => is_array($e) && empty($e['due_now']) && empty($e['done'])
            && (string)($e['date'] ?? '') >= $today));
        usort($coming, fn($a, $b) => [(string)$a['date'], (string)($a['kind'] ?? ''), (string)($a['uid'] ?? '')]
            <=> [(string)$b['date'], (string)($b['kind'] ?? ''), (string)($b['uid'] ?? '')]);
        return $coming;
    }

    /**
     * Antwort von `GET /api/todo` (Klasse A: Schlüssel bleiben, neue kommen dazu).
     *
     * v3.10.0 (#36) — dazu `soon` (Zahl der Ereignisse, die in den nächsten
     * `$soonDays` Tagen fällig werden, Einstellung `reminder_warn_days_before`)
     * und `next_upcoming` (das nächste noch nicht fällige Ereignis, auch
     * jenseits des Vorlaufs). `count` bleibt die Zahl der fälligen Punkte.
     *
     * @param list<array<string,mixed>> $events
     * @return array<string,mixed>
     */
    public static function summary(array $events, string $instanceId = '', ?string $today = null, int $soonDays = 14,
                                   ?I18nService $i18n = null): array
    {
        $today ??= date('Y-m-d');
        $due = self::due($events);
        $items = array_map(self::item(...), array_slice($due, 0, self::MAX_ITEMS));
        $coming = self::upcoming($events, $today);
        $soonUntil = date('Y-m-d', (int)strtotime($today . ' +' . max(0, $soonDays) . ' days'));
        return [
            'todo_version' => self::VERSION,
            'instance_id'  => $instanceId,
            'generated_at' => date('c'),
            'count'        => count($due),
            'overdue'      => count(array_filter($due, fn($e) => in_array($e['severity'] ?? '', ['overdue', 'urgent'], true))),
            'next'         => $items[0] ?? null,
            // v3.15.0 (B1, #83) — je Punkt dazu, ob und wie man ihn abhakt (Aufgabenlisten in Home Assistant)
            'items'        => array_map(fn(array $e) => self::item($e) + self::tick($e, $i18n), array_slice($due, 0, self::MAX_ITEMS)),
            'soon'         => count(array_filter($coming, fn($e) => (string)$e['date'] <= $soonUntil)),
            'next_upcoming' => $coming !== [] ? self::item($coming[0]) : null,
        ];
    }

    /**
     * v3.15.0 (B1, #83, E75) — Abhaken aus Home Assistant: `occurrence` (das Vorkommen, für das der Haken gilt; geht mit
     * `POST /api/todo/done` zurück), `can_mark_done` (wie in der App, ActivityService::MANUAL_KINDS), `done_means` (was
     * der Haken heißt, ActivityService::doneMeans; null, wenn man ihn nicht abhaken kann) und `done_hint` (derselbe Satz
     * in Worten, in der Sprache der Anfrage). Der Kündigungsstichtag wird aus Home Assistant nur „erledigt“, nie
     * „gekündigt“: sein Satz sagt das.
     *
     * @param array<string,mixed> $e
     * @return array{occurrence:string, can_mark_done:bool, done_means:?string, done_hint:?string}
     */
    public static function tick(array $e, ?I18nService $i18n = null): array
    {
        $kind = (string)($e['kind'] ?? '');
        $can = !empty($e['can_mark_done']);
        $means = $can ? ActivityService::doneMeans($kind) : null;
        $key = $means === null ? 'todo.doneMeans.fromData'
            : ($kind === 'cancel_by' ? 'todo.doneMeans.cancelBy' : self::HINTS[$means]);
        return [
            'occurrence'    => (string)($e['occurrence'] ?? ''),
            'can_mark_done' => $can,
            'done_means'    => $means,
            'done_hint'     => $i18n?->t($key),
        ];
    }

    /** @return array{uid:string, kind:string, title:string, date:string, severity:string, href:string} */
    public static function item(array $e): array
    {
        return [
            'uid'      => (string)($e['uid'] ?? ''),
            'kind'     => (string)($e['kind'] ?? ''),
            'title'    => (string)($e['title'] ?? ''),
            'date'     => (string)($e['date'] ?? ''),
            'severity' => (string)($e['severity'] ?? 'due'),
            'href'     => (string)($e['href'] ?? ''),
        ];
    }
}
