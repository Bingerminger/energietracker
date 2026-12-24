<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Http\HttpStatusException;
use Energietracker\Http\NotFoundException;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;

/**
 * v3.4.0 (F1024) — „Erledigt mit Verlauf": wer hat einen Hinweis wann erledigt.
 *
 * Topf `activity.json` (Schlüssel `activity` im Backup), eine Liste. Kein
 * Schemaschritt (Vorbild `ev_sessions`): Die Datei entsteht beim ersten
 * Eintrag, fehlt sie, gilt []. Ein Eintrag:
 *
 *   id           act_<12 hex>
 *   action       done (von Hand) | auto_done (aus den Daten) | dismissed
 *                (Empfehlung ausgeblendet)
 *   subject      {kind, uid, occurrence} — Art und UID wie in der Agenda;
 *                occurrence = uid@anker, damit ein Haken nur für dieses
 *                Vorkommen gilt (Vertrag: Ende bzw. renewed/open, Tank: letzte
 *                Lieferung, Termin: next_due, Fristen: ihr Datum). Ändert sich
 *                die Quelle (etwa das Vertragsende), ist der Hinweis wieder offen.
 *   ref          {utility, meter_id, contract_id | reminder_id | statement_id …}
 *   title_key    Katalogschlüssel + `params` — in jeder Sprache neu darstellbar
 *   title        Momentaufnahme in der Sprache beim Erledigen
 *   done_on      Tag der Tat (rückdatierbar), `recorded_at` Zeitpunkt des Eintrags
 *   by           {type: person, id, name} | {type: key, name} |
 *                {type: integration, name} | {type: auto, reason}; ohne Anmeldung null
 *   reason       {key, params} — bei auto_done: warum
 *   note, attachment_id   optional
 *   assignee     v3.5.0 (F1028) — beim Termin: wer zuständig war, als
 *                Momentaufnahme {name, id?} bzw. {former: true}
 *   v3.6.0 — `deleted: true` an `by`, `undone.by` oder `assignee`: Die Person
 *                ist gelöscht, ihr Name bleibt („Name (gelöscht)“, markDeleted())
 *   undone       {at, by} — Rückgängig streicht durch, statt zu löschen
 *   revert       was Rückgängig zurückstellt (Termin, Kündigung, Ausblenden)
 *
 * v3.5.0 — `updated` (geänderte Nebenkostenabrechnung) steht nur zum Nachweis
 * im Verlauf und erledigt keinen Hinweis; `bill_expected` (F1029) erledigt
 * sich mit der erfassten Versorgerrechnung (billRecorded) oder von Hand.
 *
 * Namen stehen als Momentaufnahme im Eintrag und damit im Backup; die
 * Zugänge selbst bleiben in auth.json (das Personenverzeichnis people.json mit
 * Nummer und Löschvermerk gehört seit v3.6.0 ins Backup). Beim Löschen einer
 * Person behält der Verlauf ihren Namen mit „(gelöscht)“ (markDeleted()); auf
 * Wunsch ersetzt der Verwalter ihn durch „ehemalige Person" (anonymize()).
 *
 * Geschrieben wird wie überall über den JsonStore — also unter der
 * Schreibsperre der Anfrage (App::lockOrFail()).
 */
final class ActivityService
{
    public const FILE = 'activity.json';
    /** v3.5.0 — `updated`: eine Änderung zum Nachweis (geänderte Nebenkostenabrechnung), erledigt nichts. */
    public const ACTIONS = ['done', 'auto_done', 'dismissed', 'updated'];
    /**
     * Agenda-Arten, die man von Hand abhaken kann (`can_mark_done`); v3.5.0 (F1029) `bill_expected`;
     * v3.9.0 (ablesung-pruefen) `level_shift`: „Nicht jetzt“ beim Hinweis auf die Analyse-Zäsur.
     * v3.11.0 (F1035) `rights`: Befunde „Deine Rechte als Kunde“ (Grundsatz 6: abhakbar).
     * v3.14.0 (#69) `reading_stale`: Stand aus Home Assistant steht, abgehakt für diese Lücke (Urlaub, Gas im Sommer).
     * v3.14.0 (#69, E11) `reading_catchup`: Nachholverbrauch nach der Lücke, abgehakt heißt: die Stände bleiben.
     * v3.15.0 (E40) `price_change_reading`: „Ich lese nicht ab“ beim Stand am Preiswechsel (Grund im Verlauf: nicht abgelesen).
     * v3.15.0 (C1) `new_year_price`: „Preis bleibt gleich“ beim neuen Jahr ohne neuen Preis (gilt für das Jahr).
     */
    public const MANUAL_KINDS = ['reminder', 'cancel_by', 'term_end', 'price_increase', 'tank_reorder', 'bill_expected',
                                 'reading_stale',
                                 'reading_catchup',
                                 'price_change_reading',
                                 'new_year_price',
                                 'climate_normal_sample',   // v3.15.0 (#112, E78) — wer wirklich am Ort der Beispiele wohnt
                                 'objection_deadline', 'co2_claim_deadline', 'level_shift', 'rights'];
    /**
     * v3.15.0 (B1, #83, E75) — was der Haken je Art heißt, wo er nicht einfach „erledigt“ heißt (`done_means` in
     * `GET /api/todo`; Home Assistant zeigt es am Punkt). Alle übrigen Arten aus MANUAL_KINDS: `done`. Dieselben
     * Bedeutungen wie die Gründe im Verlauf (AgendaService::markDone) und die Knöpfe der Oberfläche.
     */
    public const DONE_MEANS = [
        'bill_expected'        => 'bill_without_entry',   // „kam ohne Erfassung“ (activity.reason.billWithout)
        'price_change_reading' => 'not_read',             // „Ich lese nicht ab“ (activity.reason.notRead)
        'new_year_price'       => 'price_unchanged',      // v3.15.0 (C1) — „Preis bleibt gleich“ (activity.reason.priceUnchanged)
        'reading_stale'        => 'standing_ok',          // der Stand steht zu Recht, für diese Lücke
        'reading_catchup'      => 'readings_stay',        // die Stände bleiben
        'level_shift'          => 'not_now',              // „Nicht jetzt“ beim Hinweis auf die Zäsur
    ];

    /** v3.15.0 (B1) — Bedeutung des Hakens für eine Art: aus DONE_MEANS, sonst `done`; null, wenn man sie nicht abhaken kann. */
    public static function doneMeans(string $kind): ?string
    {
        if (!in_array($kind, self::MANUAL_KINDS, true)) return null;
        return self::DONE_MEANS[$kind] ?? 'done';
    }

    public const ID = '/^act_[0-9a-f]{12}$/';
    public const NOTE_MAX = \Energietracker\Support\TextLimits::SHORT_NOTE;   // v3.13.0 — aus der Liste der Grenzen
    public const LIMIT_DEFAULT = 500;
    public const LIMIT_MAX = 5000;
    /** Personen-, Schlüssel- und Integrationsnamen im Eintrag (wie AuthService). */
    private const NAME_MAX = 60;
    /** v3.12.0 (Skeptiker M9) — Länge der Liste der Änderungen einer Übernahme (WriteTools::SUMMARY_MAX) */
    private const CHANGES_MAX = 6000;

    /** @var (callable(): ?array)|null Person bzw. Schlüssel dieser Anfrage (App::actor) */
    private $actor;
    /** Integration, die diese Anfrage stellt (Ingest, evcc) — geht der Anmeldung vor. */
    private ?array $actAs = null;
    private ?ReminderService $reminders = null;
    private ?ContractService $contracts = null;
    private ?RecommendationService $recommendations = null;
    /** @var (callable(string, string): bool)|null Bestand eines Tanks niedrig? (Empfehlung R5) */
    private $tankProbe = null;
    /** @var array<string,array<string,mixed>>|null occurrence → letzter offener Erledigt-Eintrag */
    private ?array $doneIndex = null;
    private int $indexGen = -1;

    /** @param (callable(): ?array)|null $actor */
    public function __construct(
        private JsonStore $store,
        private SettingsService $settings,
        private I18nService $i18n,
        ?callable $actor = null,
    ) {
        $this->actor = $actor;
    }

    /** Dienste, deren Zustand Rückgängig zurückstellt (nachträglich, sie kennen den Verlauf ihrerseits). */
    public function attach(?ReminderService $reminders = null, ?ContractService $contracts = null,
                           ?RecommendationService $recommendations = null): void
    {
        $this->reminders = $reminders ?? $this->reminders;
        $this->contracts = $contracts ?? $this->contracts;
        $this->recommendations = $recommendations ?? $this->recommendations;
    }

    /** @param callable(string, string): bool $probe */
    public function setTankProbe(callable $probe): void
    {
        $this->tankProbe = $probe;
    }

    // ── Wer ──────────────────────────────────────────────────────────────

    /** Für diese Anfrage handelt eine Integration (Home Assistant, evcc). */
    public function actAs(string $integration): void
    {
        $this->actAs = ['type' => 'integration', 'name' => mb_substr($integration, 0, self::NAME_MAX)];
    }

    /**
     * v3.12.0 (F1037) — Für die Dauer von `$fn` handelt `$by` (eine KI über ihren
     * Schlüssel: `{type: key, name, via: mcp}`), danach wieder wie vorher. Die
     * MCP-Anfrage meldet sich nicht über die App an (eigene Schlüsselprüfung),
     * also kennt App::actor() sie nicht.
     *
     * @template T
     * @param array{type:string, name:string, via?:string} $by
     * @param callable(): T $fn
     * @return T
     */
    public function withActor(array $by, callable $fn): mixed
    {
        $prev = $this->actAs;
        $this->actAs = array_filter([
            'type' => (string)$by['type'],
            'name' => mb_substr((string)$by['name'], 0, self::NAME_MAX),
            'via'  => isset($by['via']) ? (string)$by['via'] : null,
            // v3.12.0 (Skeptiker M1) — in der App bestätigt: `{type: person, id, name}` bzw. ohne Anmeldung `{type: app}`
            'confirmed_by' => is_array($by['confirmed_by'] ?? null) ? $by['confirmed_by'] : null,
        ], fn($v) => $v !== null);
        try {
            return $fn();
        } finally {
            $this->actAs = $prev;
        }
    }

    /** Wer handelt: Integration, Person, API-Schlüssel — ohne Anmeldung null. */
    public function actor(): ?array
    {
        if ($this->actAs !== null) return $this->actAs;
        $a = $this->actor === null ? null : ($this->actor)();
        if (!is_array($a) || !in_array($a['type'] ?? null, ['person', 'key'], true)) return null;
        return array_filter([
            'type' => (string)$a['type'],
            'id'   => isset($a['id']) ? (string)$a['id'] : null,
            'name' => mb_substr((string)($a['name'] ?? ''), 0, self::NAME_MAX),
        ], fn($v) => $v !== null);
    }

    // ── Lesen ────────────────────────────────────────────────────────────

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        $all = $this->store->read(self::FILE, []);
        return is_array($all) ? array_values(array_filter($all, fn($e) => is_array($e) && isset($e['id']))) : [];
    }

    public function get(string $id): ?array
    {
        foreach ($this->all() as $e) if ($e['id'] === $id) return $e;
        return null;
    }

    /**
     * Gefiltert, neueste zuerst. Filter: from/to (done_on, JJJJ-MM-TT), by
     * (Personen-ID oder person|key|integration|auto|none), kind (Art,
     * kommagetrennt), ref (Wert eines ref-Felds, etwa eine Vertrags-ID), limit.
     *
     * @param array<string,mixed> $f
     * @return list<array<string,mixed>>
     */
    public function list(array $f = []): array
    {
        foreach (['from', 'to'] as $k) {
            if (isset($f[$k]) && $f[$k] !== '' && !Dates::isIsoDate($f[$k])) {
                throw new HttpStatusException(400, 'errors.activity.dateInvalid', ['value' => (string)$f[$k]]);
            }
        }
        $kinds = isset($f['kind']) && $f['kind'] !== '' ? array_map('trim', explode(',', (string)$f['kind'])) : null;
        $limit = isset($f['limit']) && $f['limit'] !== '' ? (int)$f['limit'] : self::LIMIT_DEFAULT;
        $limit = max(1, min(self::LIMIT_MAX, $limit));
        $out = array_values(array_filter($this->all(), function (array $e) use ($f, $kinds): bool {
            $on = (string)($e['done_on'] ?? '');
            if (!empty($f['from']) && $on < $f['from']) return false;
            if (!empty($f['to']) && $on > $f['to']) return false;
            if ($kinds !== null && !in_array($e['subject']['kind'] ?? '', $kinds, true)) return false;
            if (!empty($f['ref']) && !in_array((string)$f['ref'], array_map('strval', array_filter((array)($e['ref'] ?? []), 'is_scalar')), true)) return false;
            if (!empty($f['by'])) {
                $by = is_array($e['by'] ?? null) ? $e['by'] : null;
                $match = $f['by'] === 'none' ? $by === null
                    : ($by !== null && (($by['id'] ?? null) === $f['by'] || ($by['type'] ?? null) === $f['by']));
                if (!$match) return false;
            }
            return true;
        }));
        usort($out, fn($a, $b) => [(string)($b['done_on'] ?? ''), (string)($b['recorded_at'] ?? '')]
                              <=> [(string)($a['done_on'] ?? ''), (string)($a['recorded_at'] ?? '')]);
        return array_slice($out, 0, $limit);
    }

    /**
     * Offener Erledigt-Eintrag (done oder auto_done, nicht zurückgenommen) zu
     * einem Vorkommen — die Agenda markiert das Ereignis damit als erledigt.
     */
    public function doneEntry(string $occurrence): ?array
    {
        if ($this->doneIndex === null || $this->indexGen !== $this->store->generation()) {
            $idx = [];
            foreach ($this->all() as $e) {
                if (!in_array($e['action'] ?? '', ['done', 'auto_done'], true) || !empty($e['undone'])) continue;
                $occ = (string)($e['subject']['occurrence'] ?? '');
                if ($occ === '') continue;
                if (!isset($idx[$occ]) || (string)$e['recorded_at'] >= (string)$idx[$occ]['recorded_at']) $idx[$occ] = $e;
            }
            $this->doneIndex = $idx;
            $this->indexGen = $this->store->generation();
        }
        return $this->doneIndex[$occurrence] ?? null;
    }

    /** Letzter offener Erledigt-Eintrag mit `ref[$field] === $value` (etwa „zuletzt erledigt" am Termin). */
    public function lastDone(string $field, string $value): ?array
    {
        $best = null;
        foreach ($this->all() as $e) {
            if (!in_array($e['action'] ?? '', ['done', 'auto_done'], true) || !empty($e['undone'])) continue;
            if ((string)($e['ref'][$field] ?? '') !== $value) continue;
            if ($best === null || [(string)$e['done_on'], (string)$e['recorded_at']] >= [(string)$best['done_on'], (string)$best['recorded_at']]) $best = $e;
        }
        return $best;
    }

    /** Vorkommensschlüssel: UID der Agenda @ Anker. */
    public static function occurrence(string $uid, string $anchor): string
    {
        return $uid . '@' . ($anchor !== '' ? $anchor : 'none');
    }

    /**
     * Anker eines Vertrags (Zeile aus contractStatus): sein Ende, bei einem
     * weiterlaufenden Vertrag `renewed`, ohne Ende `open`. Ein geändertes
     * Vertragsende öffnet den Hinweis wieder.
     */
    public static function contractAnchor(array $statusRow): string
    {
        if (!empty($statusRow['renewed'])) return 'renewed';
        return !empty($statusRow['end']) ? (string)$statusRow['end'] : 'open';
    }

    // ── Schreiben ────────────────────────────────────────────────────────

    /**
     * Neuer Eintrag. Pflicht: action, subject {kind, uid, occurrence}; dazu
     * ref, title_key + params, done_on (sonst heute), note, attachment_id,
     * reason, revert und by (sonst die handelnde Person/Integration).
     *
     * @param array<string,mixed> $e
     * @return array<string,mixed>
     */
    public function record(array $e): array
    {
        $action = (string)($e['action'] ?? 'done');
        if (!in_array($action, self::ACTIONS, true)) throw new \LogicException("activity action $action");
        [$doneOn, $note, $attachment] = $this->checkInput($e);
        $params = array_filter((array)($e['params'] ?? []), fn($v) => is_scalar($v) || $v === null);
        $titleKey = isset($e['title_key']) && is_string($e['title_key']) && $e['title_key'] !== '' ? $e['title_key'] : null;

        $entry = [
            'id'          => 'act_' . bin2hex(random_bytes(6)),
            'action'      => $action,
            'subject'     => [
                'kind'       => (string)($e['subject']['kind'] ?? ''),
                'uid'        => (string)($e['subject']['uid'] ?? ''),
                'occurrence' => (string)($e['subject']['occurrence'] ?? ''),
            ],
            'ref'         => array_filter((array)($e['ref'] ?? []), fn($v) => is_scalar($v)),
            'title_key'   => $titleKey,
            'params'      => $params,
            'title'       => $titleKey !== null ? $this->i18n->t($titleKey, $this->display($params)) : (string)($e['title'] ?? ''),
            'done_on'     => $doneOn,
            'recorded_at' => date('c'),
            'by'          => array_key_exists('by', $e) ? $e['by'] : $this->actor(),
            'note'        => $note,
        ];
        if (!empty($e['reason']['key'])) {
            $entry['reason'] = ['key' => (string)$e['reason']['key'], 'params' => array_filter((array)($e['reason']['params'] ?? []), 'is_scalar')];
            // „von selbst erledigt": der Grund steht auch an `by` ({type: auto, reason})
            if (is_array($entry['by']) && ($entry['by']['type'] ?? null) === 'auto') $entry['by']['reason'] = $entry['reason'];
        }
        if ($attachment !== null) $entry['attachment_id'] = $attachment;
        // v3.5.0 (F1028) — Zuständigkeit als Momentaufnahme
        if (is_array($e['assignee'] ?? null)) {
            $a = $e['assignee'];
            $entry['assignee'] = !empty($a['former']) ? ['former' => true] : array_filter([
                'name'    => mb_substr((string)($a['name'] ?? ''), 0, self::NAME_MAX),
                'id'      => isset($a['id']) && is_scalar($a['id']) ? (string)$a['id'] : null,
                'deleted' => !empty($a['deleted']) ? true : null,   // v3.6.0 — Person gelöscht
            ], fn($v) => $v !== null && $v !== '');
            if ($entry['assignee'] === []) unset($entry['assignee']);
        }
        if (!empty($e['revert']) && is_array($e['revert'])) $entry['revert'] = $e['revert'];
        // v3.12.0 (Skeptiker M9) — was eine Übernahme der KI geändert hat, Wortlaut wie bestätigt (Momentaufnahme)
        if (is_string($e['changes'] ?? null) && $e['changes'] !== '') $entry['changes'] = mb_substr($e['changes'], 0, self::CHANGES_MAX);

        $all = $this->all();
        $all[] = $entry;
        [$all, $dropped] = $this->prune($all);
        $this->store->write('activity.json', array_values($all));
        $this->releaseAttachments($dropped);
        if ($attachment !== null) AttachmentService::link($this->store, $attachment, null, ['type' => 'activity', 'id' => $entry['id']]);
        return $entry;
    }

    /**
     * Rückgängig: streicht den Eintrag durch (`undone {at, by}`) und stellt
     * zurück, was er verändert hat — einen Termin, die Kündigung am Vertrag,
     * eine ausgeblendete Empfehlung —, solange niemand es inzwischen anders
     * geändert hat. `reverted` sagt, ob zurückgestellt wurde.
     *
     * @return array<string,mixed>
     */
    public function undo(string $id): array
    {
        $all = $this->all();
        $i = $this->indexOf($all, $id);
        if (!empty($all[$i]['undone'])) return $all[$i] + ['reverted' => false];
        // v3.14.0 (#69, E11) — entfernte stehende Stände zurück nur, wenn an ihren Tagen kein anderer Stand steht
        if (($all[$i]['subject']['kind'] ?? null) === StandingReadingService::KIND && !empty($all[$i]['revert'])) StandingReadingService::assertRestorable($this->store, $all[$i], $this->i18n);
        // v3.13.0 (Paket F) — eine Übernahme der KI mit Rückweg (RecordChanges): zurück auf den Stand davor
        if (($all[$i]['revert']['type'] ?? null) === 'records') return $this->undoRecords($all, $i);
        // v3.12.0 (Skeptiker M9) — eine Übernahme der KI hat Daten geschrieben, die das Durchstreichen nicht
        // zurückholt: Der Eintrag bliebe durchgestrichen stehen, die Daten auch. Löschen geht einzeln in der App.
        // v3.13.0 — gilt nur noch für Übernahmen ohne festgehaltenen Rückweg (vor v3.13.0)
        if (($all[$i]['by']['via'] ?? null) === 'mcp' && empty($all[$i]['revert'])) {
            throw new HttpStatusException(409, 'errors.activity.undoNotPossible', [], [], 'activity: mcp entry without revert');
        }
        $all[$i]['undone'] = ['at' => date('c'), 'by' => $this->actor()];
        $this->store->write('activity.json', $all);
        return $all[$i] + ['reverted' => $this->revert($all[$i]['revert'] ?? null)];
    }

    // ── Rückweg einer Übernahme der KI (v3.13.0, Paket F) ─────────────────

    /** @var (\Closure(array<string,mixed>): void)|null wer erfährt, dass eine Übernahme der KI zurückgenommen wurde */
    private ?\Closure $onUndo = null;

    /** App: Zugriffsprotokoll der KI-Schnittstelle (Mcp\Journal) und der Vorschlag (PendingChanges::markUndone). */
    public function onUndo(callable $fn): void
    {
        $this->onUndo = $fn(...);
    }

    /**
     * Führt `$fn` aus (eine Übernahme, unter der Schreibsperre der Anfrage) und hält fest, was sie an den Töpfen
     * geändert hat (RecordChanges) und welche Verlaufseinträge dabei entstanden sind.
     *
     * @template T
     * @param callable(): T $fn
     * @return array{0: T, 1: list<array<string,mixed>>, 2: list<string>} Ergebnis, Änderungen, neue Einträge
     */
    public function capturing(callable $fn): array
    {
        $before = RecordChanges::capture($this->store);
        $ids = array_column($this->all(), 'id');
        $result = $fn();
        $changes = RecordChanges::since($this->store, $before);
        return [$result, $changes, array_values(array_diff(array_column($this->all(), 'id'), $ids))];
    }

    /**
     * Den Rückweg an die Verlaufseinträge einer Übernahme hängen (`revert: {type: records, changes, also,
     * proposal_id}`); `also`: weitere Einträge, die dabei entstanden (etwa „Ablesung fällig“ erledigt) und
     * mit der Rücknahme durchgestrichen werden.
     *
     * @param list<string> $ids
     * @param list<array<string,mixed>> $changes
     * @param list<string> $created
     */
    public function attachRevert(array $ids, array $changes, array $created, ?string $proposalId = null): void
    {
        if ($ids === [] || $changes === []) return;
        $all = $this->all();
        foreach ($all as $k => $e) {
            if (!in_array($e['id'], $ids, true)) continue;
            $all[$k]['revert'] = array_filter(['type' => 'records', 'changes' => $changes,
                'also' => array_values(array_diff($created, $ids)), 'proposal_id' => $proposalId], fn($v) => $v !== null && $v !== []);
        }
        $this->store->write(self::FILE, $all);
    }

    /**
     * Rücknahme mit Rückweg: nur, wenn jeder berührte Datensatz noch so ist, wie die Übernahme ihn hinterließ
     * (der jüngste Stand); sonst `409 errors.activity.undoChanged`, und nichts ändert sich. Danach steht der
     * Eintrag durchgestrichen da (`undone`), ebenso die Einträge, die die Übernahme mit anlegte.
     *
     * @param list<array<string,mixed>> $all
     * @return array<string,mixed>
     */
    private function undoRecords(array $all, int $i): array
    {
        $rev = (array)$all[$i]['revert'];
        $target = (string)$all[$i]['id'];
        $changes = array_values(array_filter((array)($rev['changes'] ?? []), 'is_array'));
        $conflicts = RecordChanges::conflicts($this->store, $changes);
        if ($conflicts !== []) {
            // v3.14.0 — die geänderten Datensätze im Körper (`detail.changed`, wie api.md es zusagt); bis v3.13 standen
            // sie als Kopfzeile `changed: Array` da (mit „Array to string conversion“ im Protokoll)
            throw new HttpStatusException(409, 'errors.activity.undoChanged', ['n' => (string)count($conflicts)], [],
                'activity: data changed since the apply', ['changed' => array_slice($conflicts, 0, 20)]);
        }
        RecordChanges::restore($this->store, $changes);
        $by = $this->actor();
        $at = date('c');
        $all = $this->all();
        $also = array_map('strval', (array)($rev['also'] ?? []));
        $entry = null;
        foreach ($all as $k => $e) {
            if ($e['id'] === $target || (in_array($e['id'], $also, true) && empty($e['undone']))) {
                $all[$k]['undone'] = ['at' => $at, 'by' => $by];
                if ($e['id'] === $target) $entry = $all[$k];
            }
        }
        if ($entry === null) throw new NotFoundException($this->i18n->t('errors.activity.notFound'));
        $this->store->write(self::FILE, $all);
        if ($this->onUndo !== null) {
            try { ($this->onUndo)($entry); } catch (\Throwable) { /* das Protokoll hält die Rücknahme nie auf */ }
        }
        return $entry + ['reverted' => true];
    }

    /** Notiz ändern (leer = keine). @return array<string,mixed> */
    public function setNote(string $id, mixed $note): array
    {
        $all = $this->all();
        $i = $this->indexOf($all, $id);
        $all[$i]['note'] = self::cleanNote($note);
        $this->store->write('activity.json', $all);
        return $all[$i];
    }

    /**
     * Verlauf leeren (nur Verwalter, s. App::adminOnly): alle Einträge, die vor
     * `$before` erledigt wurden — ohne Datum alle. @return int Anzahl entfernt
     */
    public function clear(?string $before = null): int
    {
        if ($before !== null && $before !== '' && !Dates::isIsoDate($before)) {
            throw new HttpStatusException(400, 'errors.activity.dateInvalid', ['value' => $before]);
        }
        $all = $this->all();
        $keep = $drop = [];
        foreach ($all as $e) {
            if ($before === null || $before === '' || (string)($e['done_on'] ?? '') < $before) $drop[] = $e; else $keep[] = $e;
        }
        if ($drop === []) return 0;
        $this->store->write('activity.json', $keep);
        $this->releaseAttachments($drop);
        return count($drop);
    }

    /**
     * Datenschutz beim Löschen einer Person: Ihr Name im Verlauf wird durch
     * „ehemalige Person" ersetzt (`former: true`, ohne ID und Namen).
     * v3.5.0 (F1028) — ebenso als Zuständige eines Termins (`assignee`).
     */
    public function anonymize(string $personId): int
    {
        $all = $this->all();
        $strip = fn(mixed $by): mixed => is_array($by) && ($by['type'] ?? null) === 'person' && ($by['id'] ?? null) === $personId
            ? ['type' => 'person', 'former' => true] : $by;
        $n = 0;
        foreach ($all as $i => $e) {
            $all[$i]['by'] = $strip($e['by'] ?? null);
            // v3.12.0 (Skeptiker M1) — wer die Übernahme einer KI in der App bestätigt hat
            if (is_array($e['by']['confirmed_by'] ?? null)) $all[$i]['by']['confirmed_by'] = $strip($e['by']['confirmed_by']);
            if (is_array($e['undone'] ?? null)) $all[$i]['undone']['by'] = $strip($e['undone']['by'] ?? null);
            if (is_array($e['assignee'] ?? null) && ($e['assignee']['id'] ?? null) === $personId) $all[$i]['assignee'] = ['former' => true];
            if ($all[$i] !== $e) $n++;
        }
        if ($n > 0) $this->store->write('activity.json', $all);
        return $n;
    }

    /**
     * v3.6.0 — Historisierung beim Löschen einer Person (ohne „ehemalige
     * Person“): Ihr Name bleibt in jedem Eintrag stehen, wo sie gehandelt hat
     * (`by`, `undone.by`) oder zuständig war (`assignee`), mit dem Vermerk
     * `deleted: true` — angezeigt als „Name (gelöscht)“.
     */
    public function markDeleted(string $personId): int
    {
        $all = $this->all();
        $mark = fn(mixed $p): mixed => self::isPerson($p, $personId) ? $p + ['deleted' => true] : $p;
        $n = 0;
        foreach ($all as $i => $e) {
            $all[$i]['by'] = is_array($e['by'] ?? null) && ($e['by']['type'] ?? null) === 'person' ? $mark($e['by']) : ($e['by'] ?? null);
            if (is_array($e['by']['confirmed_by'] ?? null)) $all[$i]['by']['confirmed_by'] = $mark($e['by']['confirmed_by']);
            if (is_array($e['undone'] ?? null) && is_array($e['undone']['by'] ?? null) && ($e['undone']['by']['type'] ?? null) === 'person') {
                $all[$i]['undone']['by'] = $mark($e['undone']['by']);
            }
            if (is_array($e['assignee'] ?? null)) $all[$i]['assignee'] = $mark($e['assignee']);
            if ($all[$i] != $e) $n++;
        }
        if ($n > 0) $this->store->write(self::FILE, $all);
        return $n;
    }

    /** v3.6.0 — Einträge, in denen eine Person vorkommt (handelnd, zurücknehmend oder zuständig). */
    public function mentions(string $personId): int
    {
        $n = 0;
        foreach ($this->all() as $e) {
            if (self::isPerson($e['by'] ?? null, $personId) || self::isPerson($e['undone']['by'] ?? null, $personId)
                || self::isPerson($e['by']['confirmed_by'] ?? null, $personId)
                || self::isPerson($e['assignee'] ?? null, $personId)) $n++;
        }
        return $n;
    }

    /** Diese Person (per ID), nicht schon „ehemalige Person“ und noch ohne Vermerk. */
    private static function isPerson(mixed $p, string $personId): bool
    {
        return is_array($p) && $personId !== '' && ($p['id'] ?? null) === $personId && empty($p['former']) && empty($p['deleted']);
    }

    // ── Automatische Einträge (aus den Daten) ─────────────────────────────

    /**
     * Ablesung erfasst — nur wenn der Hinweis „Ablesung fällig" offen war
     * (letzte Ablesung länger her als `alert_days_since_reading` oder noch
     * keine). Sonst flutete der tägliche Home-Assistant-Ingest den Verlauf.
     *
     * v3.5.0 — `$reason` für den Zeitraum (periodRecorded); Standard: Ablesung.
     *
     * @param array<string,mixed> $meter
     * @param array{key:string, params:array<string,scalar>}|null $reason
     */
    public function readingRecorded(string $utility, array $meter, string $date, ?string $prevLast, ?array $reason = null): ?array
    {
        if (!Utilities::isCumulative($utility) || !MeterService::inService($meter) || !$this->utilityActive($utility)) return null;
        $today = date('Y-m-d');
        if (!Dates::isIsoDate($date) || $date > $today) return null;
        // nachgetragen: Der Hinweis hängt an der letzten Ablesung, nicht an dieser
        if ($prevLast !== null && $date <= $prevLast) return null;
        $alert = max(1, (int)$this->settings->get('alert_days_since_reading', 45));
        if ($prevLast !== null && (int)round((strtotime($today) - strtotime($prevLast)) / 86400) <= $alert) return null;
        $mid = (string)$meter['id'];
        $uid = "reading-$utility-$mid";
        return $this->record([
            'action'    => 'auto_done',
            'subject'   => ['kind' => 'reading_due', 'uid' => $uid, 'occurrence' => self::occurrence($uid, $prevLast ?? 'none')],
            'ref'       => ['utility' => $utility, 'meter_id' => $mid],
            'title_key' => 'calendar.event.readingDue',
            'params'    => ['label' => $this->i18n->utilityLabel($utility), 'meter' => (string)($meter['name'] ?? $mid)],
            'done_on'   => $date,
            'by'        => $this->actor() ?? ['type' => 'auto'],
            'reason'    => $reason ?? ['key' => 'activity.reason.reading', 'params' => ['date' => $date]],
        ]);
    }

    /**
     * v3.5.0 (Nachtrag F1024) — Zähler mit Verbrauch je Zeitraum: Ein neuer
     * Zeitraum erledigt „Zählerstand ablesen“ wie eine Ablesung — nur, wenn
     * der Hinweis offen war (dieselbe Regel, kein Fluten durch Importe). Der
     * Hinweis hängt am Ende des letzten Zeitraums (`$prevLast`).
     *
     * @param array<string,mixed> $meter
     * @param array<string,mixed> $period der neue Zeitraum {from, to}
     */
    public function periodRecorded(string $utility, array $meter, array $period, ?string $prevLast): ?array
    {
        $to = (string)($period['to'] ?? '');
        return $this->readingRecorded($utility, $meter, $to, $prevLast,
            ['key' => 'activity.reason.period', 'params' => ['from' => (string)($period['from'] ?? ''), 'to' => $to]]);
    }

    /** Vor dem Speichern einer Lieferung: war der Bestand niedrig (Empfehlung R5)? */
    public function tankWasLow(string $utility, string $meterId): bool
    {
        if ($this->tankProbe === null || !$this->utilityActive($utility)) return false;
        try {
            return (bool)($this->tankProbe)($utility, $meterId);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Lieferung erfasst — nur wenn der Bestand vorher niedrig war (der Hinweis
     * „Lieferung planen" also offen) und es die neueste Lieferung ist.
     *
     * @param array<string,mixed> $delivery
     */
    public function deliveryRecorded(string $utility, array $meter, array $delivery, ?string $prevLatest, bool $wasLow): ?array
    {
        $date = (string)($delivery['date'] ?? '');
        if (!$wasLow || !empty($delivery['is_planned']) || !Dates::isIsoDate($date) || $date > date('Y-m-d')) return null;
        if ($prevLatest !== null && $date < $prevLatest) return null;
        $mid = (string)$meter['id'];
        $uid = AgendaService::uid('tank_reorder', $utility, $mid);
        return $this->record([
            'action'    => 'auto_done',
            'subject'   => ['kind' => 'tank_reorder', 'uid' => $uid, 'occurrence' => self::occurrence($uid, $prevLatest ?? 'none')],
            'ref'       => ['utility' => $utility, 'meter_id' => $mid, 'delivery_id' => (string)($delivery['id'] ?? '')],
            'title_key' => 'calendar.event.tankReorder',
            'params'    => ['label' => $this->i18n->utilityLabel($utility), 'meter' => (string)($meter['name'] ?? $mid)],
            'done_on'   => $date,
            'by'        => $this->actor() ?? ['type' => 'auto'],
            'reason'    => ['key' => 'activity.reason.delivery', 'params' => ['date' => $date]],
        ]);
    }

    /**
     * Nebenkostenabrechnung erfasst — wenn sie den abgelaufenen Zeitraum
     * abdeckt, für den die Agenda „Nebenkostenabrechnung fällig" führte.
     *
     * @param array<string,mixed>       $tenancy
     * @param array<string,mixed>       $statement die neue Abrechnung
     * @param list<array<string,mixed>> $before    die Abrechnungen davor
     */
    public function statementRecorded(array $tenancy, array $statement, array $before): ?array
    {
        if ($this->settings->get('wohnverhaeltnis', 'eigentum') !== 'miete') return null;
        $today = date('Y-m-d');
        $open = AgendaService::openStatementPeriod($tenancy, $before, $today);
        if ($open === null || AgendaService::openStatementPeriod($tenancy, [...$before, $statement], $today) !== null) return null;
        if (!$this->statementDeadlineKnown($open)) return null;   // v3.15.0 (P2b-F2 b) — nur mit Frist des Lands
        $tid = (string)$tenancy['id'];
        $uid = "tenancy_statement_due-$tid-$open";
        $label = (string)(($tenancy['label'] ?? '') !== '' ? $tenancy['label'] : '—');
        $received = (string)($statement['received_on'] ?? '');
        return $this->record([
            'action'    => 'auto_done',
            'subject'   => ['kind' => 'tenancy_statement_due', 'uid' => $uid, 'occurrence' => self::occurrence($uid, $open)],
            'ref'       => ['tenancy_id' => $tid, 'statement_id' => (string)($statement['id'] ?? '')],
            'title_key' => 'calendar.event.tenancyStatementDue',
            'params'    => ['label' => $label, 'period' => $open],
            'done_on'   => Dates::isIsoDate($received) && $received <= $today ? $received : $today,
            'by'        => $this->actor() ?? ['type' => 'auto'],
            'reason'    => ['key' => 'activity.reason.statement', 'params' => ['date' => (string)($statement['period_to'] ?? '')]],
        ]);
    }

    /**
     * v3.15.0 (N1027, Entscheidung P2b-F2 b) — Kennt das eingestellte Land eine Frist der Nebenkostenabrechnung für den
     * Zeitraum, der am `$periodEnd` endet? Seit P2b steht der Termin „Nebenkostenabrechnung fällig“ nur in Deutschland
     * unter „Zu tun“ (§ 556 Abs. 3 BGB, Country\De\DeRules::tenancyStatementDue); außerhalb gibt es auch keinen Eintrag
     * „erledigt“ im Verlauf, nur „geändert“ beim Ändern.
     */
    private function statementDeadlineKnown(string $periodEnd): bool
    {
        return \Energietracker\Country\Registry::current($this->settings)->deadlines()->tenancyStatementDue($periodEnd) !== null;
    }

    /**
     * v3.5.0 (Nachtrag F1024) — Nebenkostenabrechnung geändert: ein Eintrag
     * „geändert“ (`updated`) zum Nachweis. Schließt erst die Änderung den
     * offenen Zeitraum (etwa ein korrigiertes Ende), ist es die Erledigung wie
     * beim Erfassen (`auto_done`) — nie beides, und nie ein zweites
     * `auto_done` für denselben Zeitraum. Öffnet die Änderung ihn wieder, wird
     * die Erledigung durch diese Abrechnung durchgestrichen.
     *
     * @param array<string,mixed>       $tenancy
     * @param array<string,mixed>       $old    die Abrechnung vorher
     * @param array<string,mixed>       $new    die Abrechnung nachher
     * @param list<array<string,mixed>> $others die übrigen Abrechnungen des Mietverhältnisses
     */
    public function statementChanged(array $tenancy, array $old, array $new, array $others): ?array
    {
        // unverändert gespeichert (Zahlen kommen aus JSON mal als 1250, mal als 1250.0): kein Eintrag
        $strip = fn(array $s) => array_diff_key($s, array_flip(['updated_at']));
        if ($strip($old) == $strip($new)) return null;
        $today = date('Y-m-d');
        $tid = (string)$tenancy['id'];
        $sid = (string)($new['id'] ?? '');
        $label = (string)(($tenancy['label'] ?? '') !== '' ? $tenancy['label'] : '—');
        $miete = $this->settings->get('wohnverhaeltnis', 'eigentum') === 'miete';
        $openBefore = $miete ? AgendaService::openStatementPeriod($tenancy, [...$others, $old], $today) : null;
        $openAfter = $miete ? AgendaService::openStatementPeriod($tenancy, [...$others, $new], $today) : null;

        if ($openBefore !== null && $openAfter === null) {
            $occ = self::occurrence("tenancy_statement_due-$tid-$openBefore", $openBefore);
            $existing = $this->doneEntry($occ);
            // v3.15.0 (P2b-F2 b) — erledigt nur, wo das Land die Frist kennt; sonst „geändert“ wie unten
            if (($existing === null || ($existing['action'] ?? '') !== 'auto_done') && $this->statementDeadlineKnown($openBefore)) {
                $received = (string)($new['received_on'] ?? '');
                return $this->record([
                    'action'    => 'auto_done',
                    'subject'   => ['kind' => 'tenancy_statement_due', 'uid' => "tenancy_statement_due-$tid-$openBefore", 'occurrence' => $occ],
                    'ref'       => ['tenancy_id' => $tid, 'statement_id' => $sid],
                    'title_key' => 'calendar.event.tenancyStatementDue',
                    'params'    => ['label' => $label, 'period' => $openBefore],
                    'done_on'   => Dates::isIsoDate($received) && $received <= $today ? $received : $today,
                    'by'        => $this->actor() ?? ['type' => 'auto'],
                    'reason'    => ['key' => 'activity.reason.statement', 'params' => ['date' => (string)($new['period_to'] ?? '')]],
                ]);
            }
        }
        if ($openAfter !== null && $openBefore === null) {
            // die Änderung öffnet den Zeitraum wieder: Erledigung durch diese Abrechnung zurücknehmen
            $occ = self::occurrence("tenancy_statement_due-$tid-$openAfter", $openAfter);
            $all = $this->all();
            $n = 0;
            foreach ($all as $i => $e) {
                if (($e['action'] ?? '') !== 'auto_done' || !empty($e['undone']) || ($e['subject']['occurrence'] ?? '') !== $occ) continue;
                if (($e['ref']['statement_id'] ?? null) !== $sid) continue;
                $all[$i]['undone'] = ['at' => date('c'), 'by' => ['type' => 'auto']];
                $n++;
            }
            if ($n > 0) $this->store->write(self::FILE, $all);
        }
        $uid = "tenancy_statement-$sid";
        return $this->record([
            'action'    => 'updated',
            'subject'   => ['kind' => 'tenancy_statement', 'uid' => $uid, 'occurrence' => self::occurrence($uid, (string)($new['period_to'] ?? ''))],
            'ref'       => ['tenancy_id' => $tid, 'statement_id' => $sid],
            'title_key' => 'activity.changed.statement',
            'params'    => ['label' => $label, 'from' => (string)($new['period_from'] ?? ''), 'to' => (string)($new['period_to'] ?? '')],
            'done_on'   => $today,
        ]);
    }

    /**
     * Lückenloser Folgevertrag angelegt: Kündigungsstichtag, Vertragsende,
     * Preisgarantie und Preiserhöhung des Vorgängers sind erledigt. Die
     * Agenda erkennt das ohnehin aus den Daten (contractStatus → successor);
     * der Eintrag hält fest, wann und von wem.
     *
     * @param array<string,mixed> $predecessor
     * @param array{contract_id:string, provider:string, start:string, gap_days:int} $successor
     */
    public function successorRecorded(string $utility, array $predecessor, array $successor, bool $renewed): ?array
    {
        $pid = (string)$predecessor['id'];
        $uid = "contract-$pid";
        $occ = self::occurrence($uid, self::contractAnchor(['renewed' => $renewed, 'end' => $predecessor['end'] ?? null]));
        if ($this->doneEntry($occ) !== null) return null;
        return $this->record([
            'action'    => 'auto_done',
            'subject'   => ['kind' => 'contract', 'uid' => $uid, 'occurrence' => $occ],
            'ref'       => array_filter(['utility' => $utility, 'meter_id' => $predecessor['meter_id'] ?? null,
                'meter_group_id' => $predecessor['meter_group_id'] ?? null, 'contract_id' => $pid,
                'successor_id' => $successor['contract_id']], fn($v) => $v !== null && $v !== ''),
            'title_key' => 'calendar.event.termEnd',
            'params'    => ['label' => $this->i18n->utilityLabel($utility),
                            'provider' => (string)(($predecessor['provider'] ?? '') ?: ($predecessor['tariff_name'] ?? '') ?: '—')],
            'done_on'   => date('Y-m-d'),
            'by'        => $this->actor() ?? ['type' => 'auto'],
            'reason'    => ['key' => 'activity.reason.successor', 'params' => ['provider' => $successor['provider'], 'date' => $successor['start']]],
        ]);
    }

    /**
     * Folgevertrag geändert oder gelöscht: Automatische Einträge, deren
     * Vorgänger ihn nicht mehr als lückenlosen Folgevertrag hat, werden
     * durchgestrichen. `$stillValid(predecessorId)` prüft das je Eintrag.
     *
     * @param callable(string): bool $stillValid
     */
    public function successorRevoked(string $successorId, callable $stillValid): int
    {
        $all = $this->all();
        $n = 0;
        foreach ($all as $i => $e) {
            if (($e['action'] ?? '') !== 'auto_done' || !empty($e['undone']) || ($e['ref']['successor_id'] ?? null) !== $successorId) continue;
            if ($stillValid((string)($e['ref']['contract_id'] ?? ''))) continue;
            $all[$i]['undone'] = ['at' => date('c'), 'by' => ['type' => 'auto']];
            $n++;
        }
        if ($n > 0) $this->store->write('activity.json', $all);
        return $n;
    }

    /**
     * Ausblenden einer Empfehlung protokollieren (`dismissed`); Rückgängig
     * blendet wieder ein.
     *
     * @param array<string,mixed> $rec Empfehlung (id, title, evidence)
     */
    public function dismissed(array $rec, string $until): array
    {
        $id = (string)$rec['id'];
        $ev = (array)($rec['evidence'] ?? []);
        return $this->record([
            'action'  => 'dismissed',
            'subject' => ['kind' => 'recommendation', 'uid' => $id, 'occurrence' => self::occurrence($id, $until)],
            'ref'     => array_filter(['recommendation_id' => $id, 'utility' => $ev['utility'] ?? null, 'meter_id' => $ev['meter_id'] ?? null,
                'contract_id' => $ev['contract_id'] ?? null], fn($v) => is_scalar($v) && $v !== ''),
            'title'   => (string)($rec['title'] ?? $id),
            'reason'  => ['key' => 'activity.reason.dismissed', 'params' => ['date' => $until]],
            'revert'  => ['type' => 'recommendation_dismiss', 'id' => $id, 'until' => $until],
        ]);
    }

    /** Eine Empfehlung wurde wieder eingeblendet: offene Ausblende-Einträge durchstreichen. */
    public function dismissalRestored(string $recId): void
    {
        $all = $this->all();
        $n = 0;
        foreach ($all as $i => $e) {
            if (($e['action'] ?? '') !== 'dismissed' || !empty($e['undone']) || ($e['subject']['uid'] ?? null) !== $recId) continue;
            $all[$i]['undone'] = ['at' => date('c'), 'by' => $this->actor()];
            $n++;
        }
        if ($n > 0) $this->store->write('activity.json', $all);
    }

    /**
     * v3.5.0 (F1029) — Eine Versorgerrechnung deckt eine erwartete Abrechnung
     * ab: „Abrechnung erwartet“ ist erledigt (`auto_done`, Grund „Rechnung
     * erfasst“). Die Agenda erkennt das ohnehin aus den Daten; der Eintrag hält
     * fest, wann und von wem. Kein zweites `auto_done` für denselben Zeitraum.
     *
     * @param array<string,mixed> $exp  Erwartung aus BillExpectedService::expected()
     * @param array<string,mixed> $bill die erfasste Rechnung
     */
    public function billRecorded(array $exp, array $bill): ?array
    {
        $uid = (string)$exp['uid'];
        $occ = self::occurrence($uid, (string)$exp['until']);
        $existing = $this->doneEntry($occ);
        if ($existing !== null && ($existing['action'] ?? '') === 'auto_done') return null;
        $today = date('Y-m-d');
        $issued = (string)($bill['issued_on'] ?? '');
        return $this->record([
            'action'    => 'auto_done',
            'subject'   => ['kind' => 'bill_expected', 'uid' => $uid, 'occurrence' => $occ],
            'ref'       => ['utility' => (string)$exp['utility'], 'meter_id' => (string)$exp['target_id'],
                            'contract_id' => (string)$exp['contract_id'], 'bill_id' => (string)($bill['id'] ?? '')],
            'title_key' => BillExpectedService::titleKey($exp, false),
            'params'    => BillExpectedService::params($exp, $this->i18n),
            'done_on'   => Dates::isIsoDate($issued) && $issued <= $today ? $issued : $today,
            'by'        => $this->actor() ?? ['type' => 'auto'],
            'reason'    => ['key' => 'activity.reason.bill', 'params' => ['date' => (string)($bill['period_to'] ?? '')]],
        ]);
    }

    /**
     * v3.5.0 (F1029) — Rechnung gelöscht oder geändert: Erledigungen durch sie
     * werden durchgestrichen, außer `$covered(occurrence)` sagt, dass sie das
     * Vorkommen weiter abdeckt. Die Agenda zeigt den Hinweis dann wieder.
     *
     * @param (callable(string): bool)|null $covered
     */
    public function billRevoked(string $billId, ?callable $covered = null): int
    {
        $all = $this->all();
        $n = 0;
        foreach ($all as $i => $e) {
            if (($e['action'] ?? '') !== 'auto_done' || !empty($e['undone']) || ($e['ref']['bill_id'] ?? null) !== $billId) continue;
            if ($covered !== null && $covered((string)($e['subject']['occurrence'] ?? ''))) continue;
            $all[$i]['undone'] = ['at' => date('c'), 'by' => ['type' => 'auto']];
            $n++;
        }
        if ($n > 0) $this->store->write(self::FILE, $all);
        return $n;
    }

    /**
     * v3.13.0 (Paket vertrag) — Der Gegenstand ist gelöscht (etwa eine Auszahlung der Einspeisung): offene Einträge
     * mit diesem Verweis (`ref[$field] = $value`) werden durchgestrichen, von wem die Anfrage kommt.
     */
    public function refRevoked(string $field, string $value): int
    {
        $all = $this->all();
        $n = 0;
        foreach ($all as $i => $e) {
            if (!empty($e['undone']) || (string)($e['ref'][$field] ?? '') !== $value || $value === '') continue;
            $all[$i]['undone'] = ['at' => date('c'), 'by' => $this->actor()];
            $n++;
        }
        if ($n > 0) $this->store->write(self::FILE, $all);
        return $n;
    }

    /** Integrationen tragen Produktnamen — gleich in jeder Sprache (wie lib/activity.js). */
    private const INTEGRATIONS = ['home_assistant' => 'Home Assistant', 'evcc' => 'evcc'];

    /**
     * v3.12.0 (Skeptiker M1) — „KI (Schlüssel „…“)“, in der App bestätigt mit dem Namen der Person
     * (gelöscht: wie sonst im Verlauf), ohne Anmeldung nur „in der App bestätigt“. Wie byText() in lib/activity.js.
     *
     * @param array<string,mixed> $by
     */
    private function keyActorText(array $by): string
    {
        $name = ['name' => (string)($by['name'] ?? '')];
        if (($by['via'] ?? null) !== 'mcp') return $this->i18n->t('activity.by.key', $name);
        $c = is_array($by['confirmed_by'] ?? null) ? $by['confirmed_by'] : null;
        if ($c === null) return $this->i18n->t('activity.by.mcp', $name);
        if (($c['type'] ?? null) !== 'person') return $this->i18n->t('activity.by.mcpConfirmedApp', $name);
        $person = !empty($c['former']) ? $this->i18n->t('activity.by.former')
            : (!empty($c['deleted']) ? $this->i18n->t('people.deletedName', ['name' => (string)($c['name'] ?? '')]) : (string)($c['name'] ?? ''));
        return $this->i18n->t('activity.by.mcpConfirmed', $name + ['person' => $person]);
    }

    /**
     * v3.5.0 (Nachtrag F1024) — ein Eintrag in Worten, in der Sprache der
     * Anfrage bzw. des Exports: Aktion, Titel (aus `title_key`, sonst die
     * Momentaufnahme), wer, Grund. Für den Verlauf als CSV.
     *
     * @param array<string,mixed> $e
     * @return array{action:string, title:string, by:string, reason:string}
     */
    public function describe(array $e): array
    {
        $text = function (mixed $key, mixed $params): ?string {
            if (!is_string($key) || $key === '') return null;
            $s = $this->i18n->t($key, $this->display(is_array($params) ? $params : []));
            return $s !== $key ? $s : null;
        };
        $by = is_array($e['by'] ?? null) ? $e['by'] : null;
        $who = match ($by['type'] ?? null) {
            'person'      => !empty($by['former']) ? $this->i18n->t('activity.by.former')
                // v3.6.0 — gelöschte Person: der Name vom Erledigen mit „(gelöscht)“
                : (!empty($by['deleted']) ? $this->i18n->t('people.deletedName', ['name' => (string)($by['name'] ?? '')]) : (string)($by['name'] ?? '')),
            // v3.12.0 (F1037) — eine KI über ihren Schlüssel (`via: mcp`); (Skeptiker M1) in der App bestätigt: beides
            'key'         => $this->keyActorText($by),
            'integration' => self::INTEGRATIONS[(string)($by['name'] ?? '')] ?? (string)($by['name'] ?? ''),
            'auto'        => $this->i18n->t('activity.by.auto'),
            default       => '',
        };
        $action = (string)($e['action'] ?? '');
        return [
            'action' => in_array($action, self::ACTIONS, true) ? $this->i18n->t("activity.actionName.$action") : $action,
            'title'  => $text($e['title_key'] ?? null, $e['params'] ?? []) ?? (string)($e['title'] ?? ''),
            'by'     => $who,
            'reason' => $text($e['reason']['key'] ?? null, $e['reason']['params'] ?? []) ?? '',
        ];
    }

    /**
     * Eingaben einer Tat prüfen, bevor etwas geändert wird: `done_on` ein
     * Kalendertag, nicht in der Zukunft (rückdatieren ja); Notiz bis 500
     * Zeichen; Beleg vorhanden. Wirft 400.
     *
     * @param array<string,mixed> $in
     * @return array{0:string, 1:string, 2:?string} done_on, Notiz, Beleg
     */
    public function checkInput(array $in): array
    {
        $today = date('Y-m-d');
        \Energietracker\Support\Input::assertTexts($in, ['attachment_id']);   // v3.13.0 — Liste statt Text: 400 statt 500
        $doneOn = isset($in['done_on']) && $in['done_on'] !== '' && $in['done_on'] !== null ? $in['done_on'] : $today;
        if (!is_string($doneOn) || !Dates::isIsoDate($doneOn) || $doneOn > $today) {
            throw new HttpStatusException(400, 'errors.activity.dateInvalid', ['value' => is_scalar($doneOn) ? (string)$doneOn : '']);
        }
        $attachment = isset($in['attachment_id']) && $in['attachment_id'] !== '' && $in['attachment_id'] !== null ? (string)$in['attachment_id'] : null;
        if ($attachment !== null) $this->assertAttachment($attachment);
        return [$doneOn, self::cleanNote($in['note'] ?? null), $attachment];
    }

    // ── intern ───────────────────────────────────────────────────────────

    /** @param list<array<string,mixed>> $all */
    private function indexOf(array $all, string $id): int
    {
        foreach ($all as $i => $e) if ($e['id'] === $id) return $i;
        throw new NotFoundException($this->i18n->t('errors.activity.notFound'));
    }

    private static function cleanNote(mixed $note): string
    {
        if ($note === null) return '';
        // v3.15.0 (#121) — nur Text, wie „Zuständig“ (ReminderService::assigneeInput): Zahl und Wahrheitswert sind 400;
        // bis v3.14 wurde 5 zu „5“ und true zu „1“ gespeichert
        if (!is_string($note)) throw new HttpStatusException(400, 'errors.activity.noteInvalid', ['max' => self::NOTE_MAX]);
        $note = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$note) ?? '');
        // v3.14.0 — zu lang wie jedes Textfeld (TextLimits): `errors.common.tooLong` mit Feld, Grenze und Länge; bis
        // v3.13 `errors.activity.noteInvalid` ohne diese Angaben. Gezählt wird ohne Steuerzeichen, wie gespeichert wird.
        \Energietracker\Support\TextLimits::assert(['note' => $note], 'activity');
        return $note;
    }

    private function assertAttachment(string $id): void
    {
        if (preg_match(AttachmentService::ID, $id)) {
            foreach ((array)$this->store->read(AttachmentService::INDEX, []) as $a) {
                if (is_array($a) && ($a['id'] ?? null) === $id) return;
            }
        }
        throw new HttpStatusException(400, 'errors.attachment.notFound');
    }

    /** Parameter für die Momentaufnahme: Tage (JJJJ-MM-TT) in der Schreibweise der Sprache. */
    private function display(array $params): array
    {
        return array_map(fn($v) => is_string($v) && Dates::isIsoDate($v) ? $this->i18n->date($v) : $v, $params);
    }

    /**
     * Aufbewahrung (`activity_keep_months`, 0 = unbegrenzt): beim Schreiben
     * fallen Einträge heraus, die länger her sind.
     *
     * @param list<array<string,mixed>> $all
     * @return array{0: list<array<string,mixed>>, 1: list<array<string,mixed>>}
     */
    private function prune(array $all): array
    {
        $months = max(0, (int)$this->settings->get('activity_keep_months', 60));
        if ($months === 0) return [$all, []];
        // über den Monatsersten gerechnet (Lektion 26)
        $now = new \DateTimeImmutable(date('Y-m-d'));
        $first = $now->modify('first day of this month')->sub(new \DateInterval("P{$months}M"));
        $cutoff = $first->setDate((int)$first->format('Y'), (int)$first->format('n'),
            min((int)$now->format('j'), (int)$first->format('t')))->format('Y-m-d');
        $keep = $drop = [];
        foreach ($all as $e) {
            if ((string)($e['done_on'] ?? '') < $cutoff) $drop[] = $e; else $keep[] = $e;
        }
        return [$keep, $drop];
    }

    /** Belege entfernter Einträge lösen (der Belege-Dienst räumt sie nach 24 h auf). */
    private function releaseAttachments(array $entries): void
    {
        foreach ($entries as $e) {
            if (!empty($e['attachment_id'])) AttachmentService::unlinkRef($this->store, 'activity', (string)$e['id']);
        }
    }

    private function utilityActive(string $utility): bool
    {
        return in_array($utility, $this->settings->activeUtilities(), true);   // v3.14.0 (O1) — eine Regel (SettingsService)
    }

    /** @param array<string,mixed>|null $revert */
    private function revert(?array $revert): bool
    {
        if ($revert === null) return false;
        try {
            switch ($revert['type'] ?? null) {
                case 'reminder':
                    if ($this->reminders === null) return false;
                    $cur = null;
                    foreach ($this->reminders->list(true) as $r) if (($r['id'] ?? null) === $revert['id']) $cur = $r;
                    if ($cur === null) return false;
                    // fehlendes `active` heißt aktiv (wie ReminderService::list)
                    $now = ['next_due' => $cur['next_due'] ?? null, 'active' => $cur['active'] ?? true, 'last_done' => $cur['last_done'] ?? null];
                    foreach ((array)$revert['after'] as $k => $v) {
                        if (($now[$k] ?? null) !== $v) return false;   // inzwischen anders geändert
                    }
                    $this->reminders->update((string)$revert['id'], (array)$revert['before']);
                    return true;
                case 'contract_auto_renews':
                    if ($this->contracts === null) return false;
                    $c = $this->contracts->get((string)$revert['utility'], (string)$revert['id']);
                    if ($c === null || ($c['auto_renews'] ?? null) !== $revert['after']) return false;
                    $this->contracts->update((string)$revert['utility'], (string)$revert['id'], ['auto_renews' => $revert['before']]);
                    return true;
                case 'recommendation_dismiss':
                    if ($this->recommendations === null) return false;
                    return $this->recommendations->restoreIfUntil((string)$revert['id'], (string)$revert['until']);
            }
        } catch (NotFoundException) {
            return false;
        }
        return false;
    }
}
