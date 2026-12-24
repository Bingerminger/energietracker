<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;

/**
 * v3.1.0 (Paket H, MKT-09) — Fristen und Termine als abonnierbarer Kalender
 * (RFC 5545), ohne Drittdienst: `GET /api/calendar.ics`.
 *
 * Die Ereignisse kommen aus der Agenda (dieselbe Quelle wie „Zu tun" und
 * Home Assistant). Ganztägig, UID je Objekt stabil (`<art>-<id>@<instanz>`):
 * Wird ein Termin erledigt, steht beim nächsten Abruf dasselbe Ereignis am
 * neuen Datum. Texte in der Standardsprache der Installation — Kalender
 * schicken keine Sprache mit.
 *
 * v3.7.0 — `?person=<id>`: nur, was bei dieser Person liegt (eigene oder
 * geerbte Zuständigkeit, ResponsibilityService::belongsTo); der Kalendername
 * nennt die Person. Geerbte Zuständigkeit steht mit „(über den Vertrag)“
 * bzw. „(über den Zähler)“ in DESCRIPTION, v3.11.0 Mietfristen mit „(über das
 * Mietverhältnis)“.
 */
final class CalendarService
{
    /** v3.7.0 — Personen nachschlagen (Filter `person`). */
    private ?ResponsibilityService $responsibility = null;

    public function attachResponsibility(ResponsibilityService $responsibility): void
    {
        $this->responsibility = $responsibility;
    }

    /** Arten mit Vorab-Erinnerung (VALARM) im Kalender. */
    private const ALARM_KINDS = ['reminder', 'cancel_by', 'term_end', 'price_guarantee_end', 'price_increase'];

    /**
     * Vorab-Erinnerung? Die Arten oben; v3.11.0 (integration) dazu ein Befund von „Deine Rechte
     * als Kunde“ mit Frist (`rights`, `ref.deadline`: Sonderkündigung, Gebührenbescheid) — eine
     * Frist wie der Kündigungsstichtag. Hinweise ohne Frist bekommen keine.
     */
    private static function alarms(array $e): bool
    {
        return in_array($e['kind'], self::ALARM_KINDS, true)
            || ($e['kind'] === 'rights' && is_string($e['ref']['deadline'] ?? null) && $e['ref']['deadline'] !== '');
    }
    /** v3.4.0 (F1024) — Vorsatz für erledigte Ereignisse. */
    public const DONE_MARK = '✓ ';

    public function __construct(
        private AgendaService $agenda,
        private SettingsService $settings,
        private InstanceService $instance,
        private I18nService $i18n,
    ) {}

    /**
     * v3.15.0 (B1, #83) — die Einträge des Kalenders, eine Stelle für das Abo (ics()) und den Kalender in Home
     * Assistant: je Ereignis der Agenda (365 Tage, dazu Überfälliges) UID mit Instanz, Art, Tag und Folgetag (ganztägig),
     * Titel ohne Haken, erledigt ja/nein, die Zeilen der Beschreibung (Zuständigkeit, Satz am Termin) und das Ereignis
     * der Agenda. `name`: der Name des Kalenders (mit `?person=` der Person). Haken und Vorab-Erinnerung setzt ics().
     *
     * @param ?string $person v3.7.0 — nur Ereignisse dieser Person (ID aus dem Personenverzeichnis)
     * @return array{name: string, entries: list<array{uid: string, kind: string, date: string, end: string, title: string,
     *               done: bool, description: list<string>, event: array<string,mixed>}>}
     */
    public function entries(?string $today = null, ?string $person = null, int $days = 365): array
    {
        $events = $this->agenda->events($days, $today);
        $instance = $this->instance->id();
        $calName = $this->i18n->t('calendar.name');
        if ($person !== null && $person !== '') {
            $p = $this->responsibility?->person($person);
            $name = is_string($p['name'] ?? null) ? $p['name'] : '';
            $events = array_values(array_filter($events, fn($e) => ResponsibilityService::belongsTo($e, $person, $name)));
            if ($name !== '') $calName = $this->i18n->t('calendar.nameFor', ['name' => $name]);
        }
        $entries = [];
        foreach ($events as $e) {
            // v3.5.0 (F1028) — wer zuständig ist, als Zeile in DESCRIPTION
            // v3.6.0 — gelöschte Person: der Name mit „(gelöscht)“
            $who = is_string($e['assignee'] ?? null) && $e['assignee'] !== ''
                ? (!empty($e['assignee_deleted']) ? $this->i18n->t('people.deletedName', ['name' => $e['assignee']]) : $e['assignee'])
                : (!empty($e['assignee_former']) ? $this->i18n->t('activity.by.former') : null);
            // v3.7.0 — geerbt: „(über den Vertrag)“ bzw. „(über den Zähler)“
            // v3.11.0 (integration) — Mietfristen über das Mietverhältnis: „(über das Mietverhältnis)“
            $key = match ($e['assignee_source'] ?? null) {
                'contract' => 'calendar.assigneeContract',
                'meter'    => 'calendar.assigneeMeter',
                'tenancy'  => 'calendar.assigneeTenancy',
                default    => 'calendar.assignee',
            };
            // v3.15.0 (N4-F5, E63) — Satz am Termin (`hint`, etwa Fristende am Wochenende) als weitere Zeile
            $desc = array_values(array_filter([
                $who !== null ? $this->i18n->t($key, ['name' => $who]) : null,
                is_string($e['hint'] ?? null) && $e['hint'] !== '' ? $e['hint'] : null,
            ]));
            $entries[] = [
                'uid'         => $e['uid'] . '@' . $instance,
                'kind'        => (string)$e['kind'],
                'date'        => (string)$e['date'],
                'end'         => date('Y-m-d', (int)strtotime($e['date'] . ' +1 day')),
                'title'       => (string)$e['title'],
                'done'        => !empty($e['done']),
                'description' => $desc,
                'event'       => $e,
            ];
        }
        return ['name' => $calName, 'entries' => $entries];
    }

    /** @param ?string $person v3.7.0 — nur Ereignisse dieser Person (ID aus dem Personenverzeichnis) */
    public function ics(?string $today = null, ?string $person = null): string
    {
        $cal = $this->entries($today, $person);
        $warn = max(0, (int)$this->settings->get('reminder_warn_days_before', 14));
        $stamp = gmdate('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Energietracker//Kalender//' . strtoupper($this->i18n->locale()),
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::text($cal['name']),
            'REFRESH-INTERVAL;VALUE=DURATION:PT12H',
            'X-PUBLISHED-TTL:PT12H',
        ];
        foreach ($cal['entries'] as $c) {
            $e = $c['event'];
            // v3.4.0 (F1024) — Erledigtes bleibt im Kalender (gleiche UID), mit
            // Haken vor dem Titel und ohne Vorab-Erinnerung
            $done = $c['done'];
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . self::text($c['uid']);
            $lines[] = 'DTSTAMP:' . $stamp;
            $lines[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', $c['date']);
            $lines[] = 'DTEND;VALUE=DATE:' . str_replace('-', '', $c['end']);
            $lines[] = 'SUMMARY:' . self::text(($done ? self::DONE_MARK : '') . (string)$e['title']);
            if ($c['description'] !== []) $lines[] = 'DESCRIPTION:' . self::text(implode("\n", $c['description']));
            $lines[] = 'CATEGORIES:' . strtoupper($c['kind']);
            $lines[] = 'TRANSP:TRANSPARENT';
            if ($warn > 0 && !$done && self::alarms($e)) {
                $lines[] = 'BEGIN:VALARM';
                $lines[] = 'ACTION:DISPLAY';
                $lines[] = 'DESCRIPTION:' . self::text((string)$e['title']);
                $lines[] = "TRIGGER:-P{$warn}D";
                $lines[] = 'END:VALARM';
            }
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    // ── v3.15.0 (B1, #83, E75) — Kalender für Home Assistant: `GET /api/calendar` ─────────────────────────────────

    public const VERSION = 1;
    /** Art der Abschlagstermine (nur im Kalender für Home Assistant, nicht in der Agenda, im Abo oder bei der KI) */
    public const PAYMENT_KIND = 'advance_payment';
    /** Merker an einer Zeile des Plans: Tag aus der Einstellung angenommen (intern, geht in keine Antwort) */
    private const ASSUMED_DAY = '_calendar_assumed_day';

    /** Verträge und Zähler für die Abschläge (optional; ohne sie keine Abschläge). */
    private ?ContractService $contracts = null;

    public function attachContracts(ContractService $contracts): void
    {
        $this->contracts = $contracts;
    }

    /**
     * Antwort von `GET /api/calendar` (Klasse A, `calendar_version` 1; jeder Schlüssel ist immer da):
     *   events    die Einträge des Abos mit eigenem Datum (AgendaService::isDated): Termine, Fristen, Stichtage, die noch
     *             nicht fällige Ablesung; Hinweise auf „heute“ stehen nur in „Zu tun“. Erledigtes bleibt mit `done: true`.
     *   payments  die Abschläge (payments()), ein eigener Kalender in Home Assistant.
     * Zeitraum wie im Abo: heute bis `$days` Tage voraus (Vorgabe 365), dazu Überfälliges.
     *
     * @return array<string,mixed>
     */
    public function json(?string $today = null, int $days = 365): array
    {
        $days = max(0, min(730, $days));
        $cal = $this->entries($today, null, $days);
        $events = [];
        foreach ($cal['entries'] as $c) {
            if (!AgendaService::isDated($c['event'])) continue;
            $events[] = [
                'uid'         => $c['uid'],
                'kind'        => $c['kind'],
                'date'        => $c['date'],
                'end'         => $c['end'],
                'title'       => $c['title'],
                'done'        => $c['done'],
                'description' => $c['description'] !== [] ? implode("\n", $c['description']) : null,
                'href'        => (string)($c['event']['href'] ?? ''),
            ];
        }
        return [
            'calendar_version' => self::VERSION,
            'instance_id'      => $this->instance->id(),
            'generated_at'     => date('c'),
            'days'             => $days,
            'name'             => $cal['name'],
            'events'           => $events,
            'payments_name'    => $this->i18n->t('calendar.payments.name'),
            'payments'         => $this->payments($today, $days),
        ];
    }

    /**
     * v3.15.0 (B1, #83, E75) — Abschläge als Termine, von heute bis `$days` Tage voraus: je Vertrag (auch Gruppenvertrag,
     * ohne Angebote) der Arten mit Abschlägen der Haushalte (Utilities::hasSpecialPayments: nicht die Einspeisung) die
     * Raten seines Plans (ContractService::effectiveAdvanceSchedule, installments): mit Rhythmus oder genannten Terminen an
     * ihrem Tag, bei „ganze Rate am Fälligkeitstag“ an diesem Tag. Beim Standard „tagesanteilig“ hat ein monatlicher Plan
     * keinen Tag; dann gilt der Fälligkeitstag der Einstellung `advance_due_day` (Vorgabe 1), und die Rate trägt
     * `assumed: true` (die Rechnung der App ändert das nicht). Ebenso `assumed` die Raten, die die App nach einem kurzen
     * Plan im Takt annimmt. Eine Rate zählt nur, wenn ihr Vertrag an diesem Tag gilt (ContractService::resolveForDate,
     * auch weiterlaufend), Beträge über 0.
     *
     * @return list<array{uid:string, kind:string, date:string, end:string, title:string, done:bool, description:?string,
     *               amount:float, assumed:bool, utility:string, contract_id:string}>
     */
    public function payments(?string $today = null, int $days = 365): array
    {
        if ($this->contracts === null) return [];
        $today ??= date('Y-m-d');
        $days = max(0, min(730, $days));
        $toExcl = date('Y-m-d', (int)strtotime("$today +" . ($days + 1) . ' days'));
        $instance = $this->instance->id();
        $counted = $this->settings->advanceDueDay();   // null: tagesanteilig (Standard)
        $raw = $this->settings->get('advance_due_day');
        $day = $counted ?? (is_numeric($raw) ? max(1, min(31, (int)$raw)) : 1);
        $out = [];
        foreach ($this->settings->activeUtilities() as $u) {
            if (!Utilities::exists($u) || !Utilities::hasSpecialPayments($u)) continue;
            $label = $this->i18n->utilityLabel($u);
            foreach ($this->contracts->targets($u) as $target) {
                if (!MeterService::inService($target)) continue;
                $real = array_values(array_filter($this->contracts->list($u, (string)$target['id']), fn($c) => empty($c['is_shadow'])));
                foreach ($real as $c) {
                    $plan = $this->contracts->effectiveAdvanceSchedule($c);
                    if ($plan === []) continue;
                    foreach ($plan as &$row) {
                        if (!ContractService::hasRhythm($row)) $row += ['due_day' => $day, self::ASSUMED_DAY => true];
                    }
                    unset($row);
                    $provider = (string)(($c['provider'] ?? '') ?: ($c['tariff_name'] ?? '') ?: '—');
                    foreach (ContractService::installments($plan, $today, $toExcl) as $rate) {
                        $amount = (float)$rate['amount_eur'];
                        if ($amount <= 0) continue;
                        $applies = $this->contracts->resolveForDate($real, $rate['date']);
                        if ((string)($applies['contract']['id'] ?? '') !== (string)($c['id'] ?? '')) continue;
                        $assumedDay = !empty(ContractService::planRowOn($plan, $rate['date'])[self::ASSUMED_DAY]);
                        $assumedRhythm = !empty($rate['assumed']);
                        $desc = array_values(array_filter([
                            $assumedDay ? $this->i18n->t('calendar.payment.assumedDay', ['day' => (string)$day]) : null,
                            $assumedRhythm ? $this->i18n->t('calendar.payment.assumedRhythm') : null,
                        ]));
                        $out[] = [
                            'uid'         => self::PAYMENT_KIND . '-' . (string)$c['id'] . '-' . $rate['date'] . '@' . $instance,
                            'kind'        => self::PAYMENT_KIND,
                            'date'        => $rate['date'],
                            'end'         => date('Y-m-d', (int)strtotime($rate['date'] . ' +1 day')),
                            'title'       => $this->i18n->t('calendar.payment.title',
                                ['label' => $label, 'amount' => $this->i18n->money($amount), 'provider' => $provider]),
                            'done'        => false,
                            'description' => $desc !== [] ? implode("\n", $desc) : null,
                            'amount'      => round($amount, 2),
                            'assumed'     => $assumedDay || $assumedRhythm,
                            'utility'     => $u,
                            'contract_id' => (string)$c['id'],
                        ];
                    }
                }
            }
        }
        usort($out, fn($a, $b) => [$a['date'], $a['utility'], $a['uid']] <=> [$b['date'], $b['utility'], $b['uid']]);
        return $out;
    }

    /** TEXT-Wert nach RFC 5545 §3.3.11: Backslash, Semikolon, Komma, Zeilenumbruch. */
    public static function text(string $s): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', ''], $s);
    }

    /**
     * Zeilen über 75 Oktette falten (CRLF + Leerzeichen), ohne ein UTF-8-Zeichen
     * zu teilen.
     */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) return $line;
        $out = [];
        $limit = 75;
        while (strlen($line) > $limit) {
            $cut = $limit;
            // nicht mitten in eine Mehrbyte-Folge schneiden (Folgebytes 10xxxxxx)
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) $cut--;
            $out[] = substr($line, 0, $cut);
            $line = ' ' . substr($line, $cut);
            $limit = 75;
        }
        $out[] = $line;
        return implode("\r\n", $out);
    }
}
