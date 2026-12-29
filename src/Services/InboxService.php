<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Http\HttpStatusException;
use Energietracker\Http\NotFoundException;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\DuplicateDocumentException;
use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\ExtractionProvider;
use Energietracker\Services\Inbox\Gist;
use Energietracker\Services\Inbox\InboxSchema;
use Energietracker\Services\Inbox\LocalProvider;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\Inbox\TextPrep;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;
use Energietracker\Support\LocalizedException;

/**
 * v3.7.0 (Posteingang) — Versorgerpost ablegen, auslesen, prüfen, übernehmen.
 *
 * Topf `inbox.json` (Schlüssel `inbox` im Backup), eine Liste. Kein
 * Schemaschritt (Vorbild `activity`): Die Datei entsteht beim ersten Dokument.
 * Ein Eintrag:
 *
 *   id             inb_<12 hex>
 *   attachment_id  das PDF im Belegspeicher (AttachmentService, Art inbox_pdf)
 *   sha256, size, name, pages, created_at, updated_at
 *   status         new | queued | read | failed | done | filed
 *                  (filed: abgelegt ohne Übernahme — auch Mahnung, Widerruf, Sonstiges)
 *   type           Dokumentart (InboxSchema::TYPES), type_confidence
 *   extraction     {provider, model, schema_version, type, fields (geprüft,
 *                  s. Inbox\Evidence), flags, seconds, extracted_at, text}
 *   cache          je „Anbieter|Modell|Schema-Version“ die Rohantworten
 *                  (Art, Felder je Art) — der Zwischenspeicher je Prüfsumme
 *   assignment     {utility, meter_id, contract_id} — vom Nutzer gesetzt;
 *                  ohne gilt die Vorbelegung (Proposals::suggest). `auto`: beim Übernehmen oder
 *                  Ablegen festgehalten, was die App vorbelegt zeigte (v3.15.0, keepAssignment)
 *   edits          vom Nutzer bestätigte oder korrigierte Feldwerte
 *   applied        [{id, kind, key, ref, at}] — was übernommen wurde
 *   error          {key, params, at} beim letzten Fehlschlag
 *
 * Die Textebene liest der Browser (pdf.js) und schickt sie mit jedem Auslesen;
 * gespeichert wird sie nicht — sie steckt im PDF, und das liegt im Backup.
 *
 * Ohne KI bleibt der Posteingang ein Ablageort mit Zuordnung; „Von Hand
 * erfassen“ öffnet das passende Formular neben dem Dokument (Oberfläche).
 *
 * Schreiben erst nach der Antwort des Anbieters: Die Schreibsperre gilt bis
 * zum Ende der Anfrage, und ein Auslesen dauert lokal rund eine Minute
 * (App::LOCK_LATE).
 */
final class InboxService
{
    public const FILE = 'inbox.json';
    public const ID = '/^inb_[0-9a-f]{12}$/';
    public const STATUSES = ['new', 'queued', 'read', 'failed', 'done', 'filed'];
    private const CACHE_KEEP = 3;
    private const NOTE_MAX = \Energietracker\Support\TextLimits::SHORT_NOTE;   // v3.13.0 — aus der Liste der Grenzen
    /** v3.13.0 (Paket F) — korrigierter Text eines Felds (Versorger, Nummer, Tarif); bisher still auf 200 gekürzt */
    private const EDIT_TEXT_MAX = \Energietracker\Support\TextLimits::DOC_VALUE;

    private ?ActivityService $activity = null;

    public function __construct(
        private JsonStore $store,
        private I18nService $i18n,
        private AttachmentService $attachments,
        private ProviderRegistry $providers,
        private Proposals $proposals,
        private Applier $applier,
    ) {
        // v3.7.0 (treffsicher, Nachbesserung 2) — die Dokumente am Vertrag (nach Anhang) für
        // „gleicher Preis, anderer Steuersatz“; gelesen erst, wenn ein Preis nicht passt
        $this->proposals->attachDocuments(fn(array $ids): array => array_values(array_filter($this->all(),
            fn(array $e) => in_array((string)($e['attachment_id'] ?? ''), $ids, true))));
    }

    public function attachActivity(ActivityService $activity): void
    {
        $this->activity = $activity;
    }

    /**
     * v3.7.0 (Paket betrieb) — Kernaussage je Dokument (Inbox\Gist). Gespeichert
     * als `gist` nach jedem Schreiben am Eintrag (Auslesen, Zuordnung, Übernehmen,
     * Termin), damit die Liste nicht für jedes Dokument Prognose und
     * Rechnungsprüfung rechnet; die Vorschau rechnet sie frisch.
     */
    private ?Gist $gist = null;

    public function attachGist(Gist $gist): void
    {
        $this->gist = $gist;
    }

    /** v3.9.0 (F1033) — wer erfährt, dass ein Dokument abgelegt wurde (Benachrichtigung an Home Assistant). */
    private ?\Closure $onUpload = null;

    public function onUpload(callable $fn): void
    {
        $this->onUpload = $fn(...);
    }

    public function providers(): ProviderRegistry
    {
        return $this->providers;
    }

    // ── Lesen ────────────────────────────────────────────────────────────

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return array_map(self::readable(...), $this->rows());
    }

    /** Textfelder eines Eintrags, die jemand liest */
    private const TEXTS = ['attachment_id', 'sha256', 'name', 'created_at', 'updated_at', 'queued_at', 'type', 'unlinked_reason'];

    /** v3.15.1 (#142) — eine Liste in einem Textfeld gilt als nicht eingetragen (wie AttachmentService::list). */
    private static function readable(array $e): array
    {
        return \Energietracker\Support\Input::withUsableTexts($e, self::TEXTS);
    }

    /** Wie gespeichert, für die Schreibwege: Was ein Schreiben nicht berührt, bleibt. @return list<array<string,mixed>> */
    private function rows(): array
    {
        $all = $this->store->read(self::FILE, []);
        return is_array($all) ? array_values(array_filter($all, fn($e) => is_array($e) && isset($e['id']))) : [];
    }

    /** @return array<string,mixed> */
    public function get(string $id): array
    {
        foreach ($this->all() as $e) if ($e['id'] === $id) return $e;
        throw new NotFoundException($this->i18n->t('errors.inbox.notFound'));
    }

    /**
     * Liste für die Oberfläche, neueste zuerst — ohne Felder und Zwischenspeicher.
     *
     * @return list<array<string,mixed>>
     */
    public function list(): array
    {
        // v3.7.0 (treffsicher) — Marken nach dem heutigen Bestand (Zahl „N Felder prüfen“)
        // und das ältere inhaltsgleiche Dokument (`duplicate_of`); (Paket betrieb) ohne
        // gespeicherte Kernaussage (etwa Beispieldaten) frisch gerechnet
        $all = $this->all();
        $labels = array_column($this->attachments->list(), 'label', 'id');
        $out = [];
        foreach ($all as $e) {
            $s = self::summary(($e['status'] ?? '') === 'read' ? $this->effective($e) : $e);
            $s['duplicate_of'] = $this->olderDuplicateOf($e, $all);
            $s['title'] = $this->title($e, $labels);   // v3.15.0 (#124)
            if ($s['gist'] === null && !empty($e['type'])) $s['gist'] = $this->gistOf($e);
            $out[] = $s;
        }
        usort($out, fn($a, $b) => strcmp((string)$b['created_at'], (string)$a['created_at']));
        return $out;
    }

    /** v3.15.0 (#124) — lesbarer Name: von Hand vergeben, sonst Art, Anbieter und Datum (DocumentArchive). */
    public function title(array $e, ?array $labels = null): string
    {
        $labels ??= array_column($this->attachments->list(), 'label', 'id');
        return DocumentArchive::titleOf($this->i18n, $e, $labels[(string)($e['attachment_id'] ?? '')] ?? null);
    }

    /** @return array<string,mixed> */
    public static function summary(array $e): array
    {
        return [
            'id' => $e['id'], 'attachment_id' => $e['attachment_id'] ?? null, 'name' => $e['name'] ?? '',
            'size' => $e['size'] ?? 0, 'pages' => $e['pages'] ?? null, 'sha256' => $e['sha256'] ?? '',
            'created_at' => $e['created_at'] ?? '', 'updated_at' => $e['updated_at'] ?? null,
            'status' => $e['status'] ?? 'new', 'queued_at' => $e['queued_at'] ?? null,
            'type' => $e['type'] ?? null, 'type_confidence' => $e['type_confidence'] ?? null,
            'flags' => $e['extraction']['flags'] ?? null, 'utility' => $e['assignment']['utility'] ?? null,
            'applied' => count((array)($e['applied'] ?? [])), 'error' => $e['error'] ?? null,
            'provider' => $e['extraction']['provider'] ?? null, 'model' => $e['extraction']['model'] ?? null,
            // v3.7.0 (Paket betrieb) — Kernaussage und Zuordnung für Liste und Akte
            'gist' => is_array($e['gist'] ?? null) ? $e['gist'] : null,
            'source' => $e['source'] ?? null,   // v3.12.0 (Skeptiker M8) — woher, wenn nicht die Oberfläche
            'meter_id' => $e['assignment']['meter_id'] ?? null, 'contract_id' => $e['assignment']['contract_id'] ?? null,
        ];
    }

    /**
     * Anbieter laut Einstellung, für Hinweis und Zustimmung. `available`: Der
     * Anbieter sendet wirklich (lokal: Adresse eingetragen; Cloud: eingeschaltet,
     * gewählt, mit Schlüssel — `enabled()` des Anschlusses). `destination` und
     * `notice` (Paket cloud) zeigt der Dialog „Dieses Dokument geht an …“: Ziel
     * und was der Dienst zu sehen bekommt, in der Sprache der Anfrage.
     */
    public function providerInfo(): array
    {
        $id = $this->providers->activeId();
        $known = $this->providers->has($id);
        $p = $known ? $this->providers->get($id) : null;
        $str = static fn(string $m): ?string => $p !== null && method_exists($p, $m) ? (string)$p->{$m}() : null;
        return [
            'id' => $id,
            'known' => $known,
            'label' => $p?->label() ?? $id,
            'local' => $id === ProviderRegistry::DEFAULT,
            'available' => $known && (!method_exists($p, 'enabled') || $p->enabled()),
            'model' => $str('model'),
            'destination' => $str('destination'),
            'notice' => $str('notice'),
            'pdf' => $p?->supportsPdf() ?? false,
            // v3.7.0 (Karte „Auslesen“) — jeder Cloud-Weg, auch Claude: noch nicht mit echten Rückmeldungen geprüft
            'experimental' => $id !== ProviderRegistry::DEFAULT,
            'recommended_model' => LocalProvider::RECOMMENDED_MODEL,
        ];
    }

    /** Zähler je Status und der nächste Eintrag der Warteschlange. */
    public function queueState(): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        $next = null;
        $queued = array_values(array_filter($this->all(), fn($e) => ($e['status'] ?? '') === 'queued'));
        usort($queued, fn($a, $b) => strcmp((string)($a['queued_at'] ?? ''), (string)($b['queued_at'] ?? '')));
        foreach ($this->all() as $e) $counts[$e['status'] ?? 'new'] = ($counts[$e['status'] ?? 'new'] ?? 0) + 1;
        if ($queued !== []) $next = $queued[0]['id'];
        return ['counts' => $counts, 'queued' => $counts['queued'], 'next' => $next];
    }

    // ── Ablegen ──────────────────────────────────────────────────────────

    /**
     * PDF ablegen. Gleiche Prüfsumme wie ein vorhandener Eintrag → Fehler mit
     * dem vorhandenen (DuplicateDocumentException).
     *
     * @return array<string,mixed>
     */
    public function upload(string $bytes, ?string $name = null, ?string $source = null): array
    {
        if (AttachmentService::sniff($bytes) !== 'application/pdf') {
            throw new LocalizedException('errors.inbox.pdfOnly', [], 'inbox: not a pdf');
        }
        $sha = hash('sha256', $bytes);
        foreach ($this->all() as $e) {
            if (($e['sha256'] ?? '') === $sha) throw new DuplicateDocumentException(self::summary($e));
        }
        // v3.7.0 (Paket betrieb) — ohne Namen (Kurzbefehl, E-Mail ohne Dateinamen) ein erkennbarer
        if (trim((string)$name) === '') $name = $this->i18n->t('inbox.defaultName', ['date' => date('Y-m-d H.i')]) . '.pdf';
        $att = $this->attachments->store($bytes, 'inbox_pdf', $name);
        $id = 'inb_' . bin2hex(random_bytes(6));
        $entry = [
            'id' => $id, 'attachment_id' => $att['id'], 'sha256' => $sha, 'size' => strlen($bytes),
            'name' => (string)($att['original_name'] ?? ''), 'pages' => null,
            'created_at' => date('c'), 'updated_at' => date('c'),
            'status' => 'new', 'type' => null, 'type_confidence' => null,
            'extraction' => null, 'cache' => [], 'assignment' => null, 'edits' => [], 'applied' => [], 'error' => null,
        ] + ($source !== null ? ['source' => $source] : []);   // v3.12.0 (Skeptiker M8) — `mcp`: mit einem KI-Schlüssel abgelegt
        $all = $this->rows();
        $all[] = $entry;
        $this->store->write('inbox.json', $all);
        AttachmentService::link($this->store, (string)$att['id'], 'inbox_pdf', ['type' => 'inbox', 'id' => $id]);
        if ($this->onUpload !== null) ($this->onUpload)($entry);
        return $entry;
    }

    /**
     * Zuordnung, Korrekturen, Art, Status oder Notiz ändern.
     *
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    public function update(string $id, array $patch): array
    {
        return $this->storeGist($this->persistMarks($this->mutate($id, function (array $e) use ($patch): array {
            if (array_key_exists('assignment', $patch)) $e['assignment'] = $this->assignment($patch['assignment']);
            if (array_key_exists('type', $patch)) {
                $type = (string)$patch['type'];
                if (!InboxSchema::isType($type)) throw new LocalizedException('errors.inbox.typeInvalid', ['type' => $type], 'inbox type');
                if ($type !== ($e['type'] ?? null)) {
                    // v3.15.0 (#123) — legt die neue Art das Dokument ab, bleibt der gezeigte Bezug; er stand in der Auslesung
                    if (!InboxSchema::extracts($type)) $e = $this->keepAssignment($e);
                    $e['type'] = $type;
                    $e['type_confidence'] = null;
                    $e['extraction'] = null;
                    $e['edits'] = [];
                    unset($e['item_edits']);   // v3.13.0 (Paket F)
                    $e['status'] = InboxSchema::extracts($type) ? 'new' : 'filed';
                }
            }
            // v3.13.0 (Paket F) — Listenfelder je Eintrag: bestätigen, korrigieren, verwerfen (null: wie gelesen)
            if (array_key_exists('item_edits', $patch)) {
                $ie = \Energietracker\Services\Inbox\ItemEdits::patch($e, $patch['item_edits']);
                if ($ie === []) unset($e['item_edits']); else $e['item_edits'] = $ie;
            }
            if (array_key_exists('edits', $patch)) {
                if (!is_array($patch['edits'])) throw new LocalizedException('errors.inbox.editInvalid', ['field' => '', 'value' => ''], 'edits');
                foreach ($patch['edits'] as $field => $value) {
                    $field = (string)$field;
                    if ($value === null) { unset($e['edits'][$field]); continue; }
                    $e['edits'][$field] = $this->editValue((string)($e['type'] ?? ''), $field, $value);
                }
            }
            // v3.12.0 — der Browser meldet ein PDF, das pdf.js nicht lesen kann (Kopf „%PDF-“, Inhalt kaputt): dann
            // „fehlgeschlagen“ mit eigener Meldung wie beim Scan ohne Textebene; nur mit diesem Grund, und ein
            // erledigtes oder abgelegtes Dokument bleibt (wie fail())
            if (($patch['status'] ?? null) === 'failed') {
                if (($patch['reason'] ?? null) !== 'pdf_unreadable') throw new LocalizedException('errors.inbox.statusInvalid', ['status' => 'failed'], 'status');
                if (!in_array($e['status'] ?? '', ['done', 'filed'], true)) {
                    $e['status'] = 'failed';
                    $e['error'] = ['key' => 'errors.inbox.pdfUnreadable', 'params' => [], 'at' => date('c')];
                }
                unset($patch['status']);
            }
            if (array_key_exists('status', $patch)) {
                $s = (string)$patch['status'];
                if (!in_array($s, ['new', 'filed'], true)) throw new LocalizedException('errors.inbox.statusInvalid', ['status' => $s], 'status');
                $e['status'] = $s === 'new' ? ($e['extraction'] !== null ? 'read' : 'new') : 'filed';
                // v3.12.0 (Nachprüfung C1) — eine Person hat es abgelegt (anders als das Abheften nach dem Erkennen, classify())
                if ($s === 'filed') $e['filed_by_person'] = true; else unset($e['filed_by_person']);
                if ($s === 'filed') $e = $this->keepAssignment($e);   // v3.15.0 (#123)
            }
            // v3.13.0 (Paket F) — zu lang ist ein Fehler mit Feld und Grenze (bisher still gekürzt)
            if (array_key_exists('note', $patch)) {
                \Energietracker\Support\Input::assertTexts($patch, ['note']);
                \Energietracker\Support\TextLimits::assert($patch, 'inbox');
                $e['note'] = trim((string)$patch['note']);
            }
            return $e;
        })));
    }

    /**
     * Löschen: der Eintrag und sein PDF. Hängt das Dokument irgendwo (links()), geht das nur bestätigt, sonst 409
     * `errors.inbox.linked` mit der Liste: Bis v3.14 war das PDF eines Dokuments, das in der Akte eines Vertrags oder
     * Zählers stand, danach ohne Rückfrage endgültig weg (#123). Nennt ein Datensatz die Datei selbst als Beleg
     * (Rechnung, Vertrag: `keeps_file`), bleibt sie dort auch nach dem bestätigten Löschen.
     */
    public function delete(string $id, bool $confirmed = false): void
    {
        $e = $this->get($id);
        if (!$confirmed && ($links = $this->links($id)) !== []) throw AttachmentService::linked($links, $this->title($e));
        $this->store->write('inbox.json', array_values(array_filter($this->rows(), fn($x) => $x['id'] !== $id)));
        $att = (string)($e['attachment_id'] ?? '');
        $a = $att !== '' ? $this->attachments->get($att) : null;
        if ($a === null) return;
        $kept = DocumentLinks::ofFile($this->store, $att);
        if ($kept === []) {
            $this->attachments->delete($att, true);
        } elseif (($a['ref']['type'] ?? null) === 'inbox') {
            AttachmentService::link($this->store, $att, null, array_intersect_key($kept[0], ['type' => 1, 'utility' => 1, 'id' => 1]));
        }
    }

    /** v3.15.0 (#123) — woran das Dokument hängt (DocumentLinks::ofEntry). @return list<array<string,mixed>> */
    public function links(string $id): array
    {
        return DocumentLinks::ofEntry($this->store, $this->get($id));
    }

    // ── Auslesen ─────────────────────────────────────────────────────────

    /**
     * Schritt 1: Art erkennen. Zwischengespeichert je Anbieter, Modell und
     * Schema-Version. Nur erkannte Arten (Mahnung, Widerruf, Sonstiges) sind
     * danach abgelegt.
     *
     * @param list<string> $pages Textebene je Seite (Browser)
     * @return array<string,mixed> Eintrag
     */
    public function classify(string $id, array $pages, bool $consent = false, bool $fresh = false): array
    {
        $e = $this->get($id);
        $p = $this->provider($consent);
        $prep = $this->prepared($e, $pages, $p);
        $key = self::cacheKey($p);
        $cached = $fresh ? null : ($e['cache'][$key]['classify'] ?? null);
        try {
            $r = $cached ?? $p->classify(TextPrep::prepare($pages, TextPrep::CLASSIFY_CHARS)['text'], $prep['pdf']);
        } catch (\Throwable $ex) {
            $this->fail($id, $ex);
            throw $ex;
        }
        if (!InboxSchema::isType((string)($r['type'] ?? ''))) {
            $ex = new LocalizedException('errors.inbox.badAnswer', [], 'classify: invalid type');
            $this->fail($id, $ex);
            throw $ex;
        }
        return $this->storeGist($this->mutate($id, function (array $x) use ($r, $key, $pages, $cached): array {
            $x['type'] = (string)$r['type'];
            $x['type_confidence'] = $r['confidence'] ?? null;
            $x['pages'] = count($pages);
            if ($cached === null) $x['cache'] = self::remember((array)($x['cache'] ?? []), $key, ['classify' => $r]);
            if (!InboxSchema::extracts($x['type'])) {
                $x = $this->keepAssignment($x);   // v3.15.0 (#123) — vor der neuen, leeren Auslesung
                $x['status'] = 'filed';
                $x['extraction'] = ['provider' => self::providerOfKey($key), 'model' => (string)($r['model'] ?? ''), 'schema_version' => InboxSchema::VERSION,
                    'type' => $x['type'], 'fields' => [], 'flags' => 0, 'seconds' => ['classify' => $r['seconds'] ?? null], 'extracted_at' => date('c')];
            }
            $x['error'] = null;
            return $x;
        }));
    }

    /**
     * Schritt 2: die Felder der Art (ohne Art erst Schritt 1), geprüft gegen die
     * Textebene (Inbox\Evidence).
     *
     * @param list<string> $pages
     * @return array<string,mixed> Eintrag
     */
    public function extract(string $id, array $pages, bool $consent = false, bool $fresh = false): array
    {
        $e = $this->get($id);
        if (empty($e['type'])) $e = $this->classify($id, $pages, $consent, $fresh);
        $type = (string)$e['type'];
        if (!InboxSchema::extracts($type)) return $e;
        $p = $this->provider($consent);
        $prep = $this->prepared($e, $pages, $p);
        $key = self::cacheKey($p);
        $cached = $fresh ? null : ($e['cache'][$key]['extract'][$type] ?? null);
        try {
            $r = $cached ?? $p->extract($type, InboxSchema::forProvider($type), $prep['text']['text'], $prep['pdf']);
        } catch (\Throwable $ex) {
            $this->fail($id, $ex);
            throw $ex;
        }
        $fields = Evidence::check($type, (array)($r['fields'] ?? []), $pages);
        // v3.7.0 (treffsicher) — gespeichert werden die Marken nach dem Bestand (Proposals::marks)
        $probe = ['type' => $type, 'extraction' => ['fields' => $fields], 'edits' => [], 'item_edits' => [], 'assignment' => $e['assignment'] ?? null] + $e;
        $probe = $this->proposals->marks($probe, is_array($e['assignment'] ?? null) ? $e['assignment'] : $this->proposals->suggest($probe));
        $fields = $probe['extraction']['fields'];
        $flags = Evidence::flagCount($fields);
        return $this->storeGist($this->mutate($id, function (array $x) use ($r, $key, $type, $fields, $flags, $prep, $cached, $pages): array {
            if ($cached === null) {
                $c = (array)($x['cache'][$key] ?? []);
                $c['extract'][$type] = ['fields' => $r['fields'] ?? [], 'model' => $r['model'] ?? '', 'seconds' => $r['seconds'] ?? null];
                $x['cache'] = self::remember((array)($x['cache'] ?? []), $key, $c);
            }
            $x['pages'] = count($pages);
            $x['extraction'] = [
                'provider' => self::providerOfKey($key), 'model' => (string)($r['model'] ?? ''), 'schema_version' => InboxSchema::VERSION,
                'type' => $type, 'fields' => $fields, 'flags' => $flags,
                'seconds' => ['classify' => $x['cache'][$key]['classify']['seconds'] ?? null, 'extract' => $r['seconds'] ?? null],
                'cached' => $cached !== null, 'extracted_at' => date('c'),
                'text' => ['chars' => $prep['text']['chars'], 'kept' => $prep['text']['kept'], 'dropped' => $prep['text']['dropped'], 'truncated' => $prep['text']['truncated']],
            ];
            $x['edits'] = [];
            unset($x['item_edits']);   // v3.13.0 (Paket F) — neue Auslesung, neue Stellen: Entscheidungen je Eintrag gelten nicht mehr
            if (!in_array($x['status'] ?? 'new', ['done'], true)) $x['status'] = 'read';
            $x['error'] = null;
            return $x;
        }));
    }

    /** v3.12.0 (F1037) — `extraction.provider`, wenn die KI selbst ausgelesen hat (read_document). */
    public const CLIENT_PROVIDER = 'mcp_client';

    /**
     * v3.12.0 (F1037) — Auslesen durch die KI selbst („Client als Ausleser“,
     * Konzept §3.3, Entscheidung 10a): Art, Textebene je Seite und Felder mit
     * Zitat und Seite kommen vom MCP-Client und werden geprüft wie die Antwort
     * eines Anbieters (Inbox\Evidence, Marken nach dem Bestand). Es fragt keinen
     * Anbieter, gibt nie eine Zustimmung für die Cloud und lässt den
     * Zwischenspeicher der Anbieter unberührt. Die Zitate prüft Evidence gegen den
     * Text, den die KI mitschickt; Schutz bleibt die Bestätigung beim Übernehmen.
     *
     * Die Schreibsperre kommt vor dem Lesen: /api/mcp holt sie nicht vorab
     * (App::LOCK_LATE), und mutate() liest und schreibt die ganze Liste.
     *
     * @param list<string> $pages Textebene je Seite, wie die KI sie gelesen hat
     * @param array<string,mixed> $fields Feld → {value, quote, page}; Listen: value = Einträge
     * @param string $model Name des Clients (nur Anzeige: „ausgelesen mit …“)
     * @return array<string,mixed> Eintrag
     */
    public function extractFromClient(string $id, string $type, array $pages, array $fields, string $model): array
    {
        $this->store->lock();
        $e = $this->get($id);
        if (!InboxSchema::isType($type)) throw new LocalizedException('errors.inbox.badAnswer', [], 'client: invalid type');
        // v3.12.0 (Skeptiker H3) — was eine Person korrigiert hat und was übernommen ist, ersetzt keine KI:
        // Bis dahin setzte ein zweites Auslesen einen geprüften Betrag still zurück. Prüfmarken ohne Korrektur zählen nicht.
        // v3.12.0 (Nachprüfung C1) — auch nicht, was eine Person abgelegt hat: `read_document` machte daraus wieder `read`, `next: propose_document`.
        // Von früher ohne Kennung: abgelegt, obwohl die Art ausgelesen wird, kann nur eine Person gewesen sein. Nur erkannt (Mahnung, Sonstiges) bleibt offen.
        $filed = ($e['status'] ?? '') === 'filed' && (!empty($e['filed_by_person']) || InboxSchema::extracts((string)($e['type'] ?? '')));
        // v3.13.0 (Paket F) — ebenso Entscheidungen je Eintrag einer Liste (bestätigt, korrigiert, verworfen)
        if ($filed || (array)($e['edits'] ?? []) !== [] || (array)($e['item_edits'] ?? []) !== [] || ($e['status'] ?? '') === 'done'
            || (array)($e['applied'] ?? []) !== []) {
            throw new LocalizedException('errors.mcp.document.alreadyChecked', ['id' => $id], 'client: already checked');
        }
        $model = mb_substr(trim($model), 0, 80);
        $extraction = ['provider' => self::CLIENT_PROVIDER, 'model' => $model !== '' ? $model : 'MCP', 'schema_version' => InboxSchema::VERSION,
            'type' => $type, 'fields' => [], 'flags' => 0, 'extracted_at' => date('c'),
            'text' => ['chars' => array_sum(array_map(fn($p) => mb_strlen((string)$p), $pages))]];
        if (InboxSchema::extracts($type)) {
            $checked = Evidence::check($type, $fields, $pages);
            // wie extract(): gespeichert werden die Marken nach dem Bestand
            $probe = ['type' => $type, 'extraction' => ['fields' => $checked], 'edits' => [], 'item_edits' => [], 'assignment' => $e['assignment'] ?? null] + $e;
            $probe = $this->proposals->marks($probe, is_array($e['assignment'] ?? null) ? $e['assignment'] : $this->proposals->suggest($probe));
            $extraction['fields'] = $probe['extraction']['fields'];
            $extraction['flags'] = Evidence::flagCount($extraction['fields']);
        }
        return $this->storeGist($this->mutate($id, function (array $x) use ($type, $pages, $extraction): array {
            if (!InboxSchema::extracts($type)) $x = $this->keepAssignment($x);   // v3.15.0 (#123)
            $x['type'] = $type;
            $x['type_confidence'] = null;
            $x['pages'] = count($pages);
            $x['extraction'] = $extraction;
            $x['edits'] = [];
            unset($x['item_edits']);   // v3.13.0 (Paket F)
            // nur erkannt (Mahnung, Widerruf, Sonstiges): abgelegt wie nach classify()
            $x['status'] = InboxSchema::extracts($type) ? 'read' : 'filed';
            $x['error'] = null;
            return $x;
        }));
    }

    /**
     * v3.12.0 (Skeptiker H1) — alle Einträge mit Auslesung, für die Stelle, die Kennnummern
     * aus Fremdtext nimmt (Mcp\IdentifierMask). Nicht für Antworten.
     *
     * @return list<array<string,mixed>>
     */
    public function rawEntries(): array
    {
        return array_values($this->all());
    }

    private function provider(bool $consent): ExtractionProvider
    {
        $id = $this->providers->activeId();
        $p = $this->providers->get($id);
        if ($p instanceof LocalProvider && !$p->enabled()) throw new LocalizedException('errors.inbox.off', [], 'inbox: off');
        // Ohne ausdrückliche Zustimmung verlässt kein Dokument das Heimnetz
        if ($id !== ProviderRegistry::DEFAULT && !$consent) {
            throw new HttpStatusException(409, 'errors.inbox.consentRequired', ['provider' => $p->label()], [], 'inbox: consent required');
        }
        return $p;
    }

    /**
     * Text (und PDF, wenn der Anbieter es nimmt) für einen Anbieter.
     *
     * @return array{text: array<string,mixed>, pdf: ?string}
     */
    private function prepared(array $e, array $pages, ExtractionProvider $p): array
    {
        $pdf = null;
        if ($p->supportsPdf() && !empty($e['attachment_id'])) {
            $pdf = base64_encode((string)file_get_contents($this->attachments->path((string)$e['attachment_id'])));
        }
        if (!TextPrep::hasText($pages) && $pdf === null) {
            $ex = new LocalizedException('errors.inbox.noText', [], 'inbox: no text layer');
            $this->fail((string)$e['id'], $ex);
            throw $ex;
        }
        return ['text' => TextPrep::prepare($pages), 'pdf' => $pdf];
    }

    /** Schlüssel des Zwischenspeichers: Anbieter|Modell|Schema-Version (je Eintrag = je Prüfsumme). */
    public static function cacheKey(ExtractionProvider $p): string
    {
        $model = method_exists($p, 'model') ? (string)$p->model() : '';
        return $p->id() . '|' . $model . '|' . InboxSchema::VERSION;
    }

    private static function providerOfKey(string $key): string
    {
        return explode('|', $key)[0];
    }

    /** Ein Modell ohne bekannten Namen (Anbieter ohne model()) speichert nichts zwischen. */
    private static function remember(array $cache, string $key, array $value): array
    {
        if (explode('|', $key)[1] === '') return $cache;
        unset($cache[$key]);
        $cache[$key] = $value;
        return array_slice($cache, -self::CACHE_KEEP, null, true);
    }

    private function fail(string $id, \Throwable $ex): void
    {
        try {
            $this->mutate($id, function (array $x) use ($ex): array {
                $x['status'] = in_array($x['status'] ?? '', ['done', 'filed'], true) ? $x['status'] : 'failed';
                $x['error'] = ['key' => $ex instanceof LocalizedException || $ex instanceof HttpStatusException ? $ex->key : 'errors.inbox.failed',
                               'params' => $ex instanceof LocalizedException || $ex instanceof HttpStatusException ? $ex->params : [], 'at' => date('c')];
                return $x;
            });
        } catch (\Throwable) {
            // der Fehler des Anbieters zählt, nicht der beim Vermerken
        }
    }

    // ── Vorschau und Übernehmen ──────────────────────────────────────────

    /**
     * Vorschau: Auslesung, Zuordnung (gespeichert oder vorbelegt) und die
     * vorgeschlagenen Änderungen mit Abgleich.
     *
     * @return array<string,mixed>
     */
    public function preview(string $id): array
    {
        $e = $this->get($id);
        $suggested = $this->proposals->suggest($e);
        $as = is_array($e['assignment'] ?? null) ? $e['assignment'] : $suggested;
        $e = $this->proposals->marks($e, $as);   // v3.7.0 (treffsicher) — Marken nach dem heutigen Bestand
        $dups = $this->duplicatesOf($e);
        $type = (string)($e['type'] ?? '');
        $schema = [];
        foreach (InboxSchema::fields($type) as $name => $f) {
            $schema[$name] = array_filter(['kind' => $f['kind'], 'core' => !empty($f['core']), 'review' => !empty($f['review']), 'aux' => !empty($f['aux']),
                'options' => $f['options'] ?? null, 'items' => isset($f['items']) ? array_map(fn($i) => $i['kind'], $f['items']) : null,
                // v3.13.0 (Paket F) — Auswahlwerte der Unterfelder, für das Korrigieren eines Eintrags (additiv)
                'item_options' => isset($f['items']) ? (array_filter(array_map(fn($i) => $i['options'] ?? null, $f['items'])) ?: null) : null],
                fn($v) => $v !== null);
        }
        // v3.13.0 (Paket F) — Einträge der Listen mit Entscheidung und Herkunft (die Vorschläge rechnen ohne Verworfene)
        $entry = \Energietracker\Services\Inbox\ItemEdits::annotate($e);
        unset($entry['cache']);
        $entry['title'] = $this->title($e);   // v3.15.0 (#124)
        $proposals = $this->proposals->build($this->withDuplicates($e, $dups), $as);
        return [
            'entry' => $entry,
            'assignment' => ['utility' => $as['utility'] ?? null, 'meter_id' => $as['meter_id'] ?? null, 'contract_id' => $as['contract_id'] ?? null],
            'assignment_saved' => is_array($e['assignment'] ?? null) && empty($e['assignment']['auto']),
            // v3.9.0 (Skeptiker N9) — beim Übernehmen festgehalten (additiv)
            'assignment_applied' => is_array($e['assignment'] ?? null) && !empty($e['assignment']['auto']),
            'suggested' => $suggested,
            'proposals' => $proposals,
            // v3.7.0 (Paket betrieb) — Kernaussage und nächster Schritt, frisch gerechnet
            // (treffsicher: kennt Doppel, offene Punkte und „keine Preise“)
            'gist' => $this->gistOf($e, $as, $proposals, $dups),
            'schema' => $schema,
            'review_all' => in_array($type, InboxSchema::REVIEW_ALL, true),
            'recognize_only' => $type !== '' && !InboxSchema::extracts($type),
        // v3.15.0 (#82, additiv) — Erkennung an echten Dokumenten noch nicht geprüft; nur bei diesen Arten in der Antwort
        ] + (in_array($type, InboxSchema::EXPERIMENTAL, true) ? ['experimental' => true] : []) + [
            // v3.7.0 (treffsicher) — wohl dasselbe Dokument (nach Inhalt, nicht nach Prüfsumme); nichts wird gelöscht
            'duplicates' => array_map(fn($d) => ['id' => $d['id'], 'name' => $d['name'] ?? '', 'created_at' => $d['created_at'] ?? '',
                'status' => $d['status'] ?? 'new'], $dups),
        ];
    }

    /**
     * Angehakte Vorschläge übernehmen. Die IDs stammen aus der Vorschau; ist
     * eine darunter, die es nicht mehr gibt (Auslesung oder Bestand haben sich
     * geändert), passiert nichts.
     *
     * @param list<string> $ids
     * @param string|null $changes v3.12.0 (Skeptiker M9) — die bestätigte Liste der Änderungen, für den Verlauf (KI)
     * @return array<string,mixed>
     */
    public function apply(string $id, array $ids, ?string $changes = null): array
    {
        $e = $this->get($id);
        if (!is_array($e['extraction']['fields'] ?? null) || !InboxSchema::extracts((string)($e['type'] ?? ''))) {
            throw new LocalizedException('errors.inbox.notRead', [], 'apply without extraction');
        }
        $as = is_array($e['assignment'] ?? null) ? $e['assignment'] : $this->proposals->suggest($e);
        if (empty($as['utility'])) throw new LocalizedException('errors.inbox.assignmentMissing', [], 'apply without utility');
        $all = $this->proposals->build($this->withDuplicates($e, $this->duplicatesOf($e)), $as);
        $byId = array_column($all, null, 'id');
        $selected = [];
        foreach (array_values(array_unique(array_map('strval', $ids))) as $pid) {
            if (!isset($byId[$pid])) throw new LocalizedException('errors.inbox.proposalStale', [], "stale proposal $pid");
            $selected[] = $byId[$pid];
        }
        $res = $this->applier->apply((string)$as['utility'], $selected, $e);
        $now = date('c');
        // v3.9.0 (Skeptiker N9) — der Vertrag, den diese Rechnung eben angelegt hat: Zuordnung danach an ihm
        $created = null;
        foreach ($res['applied'] as $a) {
            if (($a['kind'] ?? '') === 'contract_create' && !empty($byId[$a['id']]['data']['for_bill']) && is_string($a['ref']['id'] ?? null)) $created = $a['ref']['id'];
        }
        $entry = $this->persistMarks($this->mutate($id, function (array $x) use ($res, $as, $now, $created): array {
            // v3.11.0 (Nachprüfung NP5) — die Warnung zum geschätzten Endstand gilt der Antwort, nicht dem Eintrag
            foreach ($res['applied'] as $a) $x['applied'][] = array_diff_key($a, ['warnings' => 1, 'estimated_reading_neighbor' => 1]) + ['at' => $now];
            // (beim Übernehmen festgehalten, nicht von dir gewählt: `auto`)
            if (!is_array($x['assignment'] ?? null)) $x['assignment'] = ['utility' => $as['utility'], 'meter_id' => $as['meter_id'] ?? null, 'contract_id' => $as['contract_id'] ?? null, 'auto' => true];
            if ($created !== null && empty($x['assignment']['contract_id'])) $x['assignment']['contract_id'] = $created;
            if ($res['failed'] === [] && ($res['applied'] !== [] || $res['skipped'] !== [])) $x['status'] = 'done';
            return $x;
        }));
        // v3.7.0 (Paket betrieb) — danach die Kernaussage; bei einer Rechnung läuft
        // damit „Rechnung prüfen“ (BillService::compare) gleich mit
        $entry = $this->storeGist($entry);
        $activityId = null;   // v3.12.0 (F1037) — Verlaufseintrag dieser Übernahme (additiv in der Antwort)
        if ($res['applied'] !== [] && $this->activity !== null) {
            try {
                $activityId = $this->activity->record([
                    'action' => 'updated',
                    'subject' => ['kind' => 'inbox', 'uid' => 'inbox:' . $id, 'occurrence' => 'inbox:' . $id . '@' . $now],
                    'ref' => array_filter(['inbox_id' => $id, 'utility' => (string)$as['utility'], 'meter_id' => $as['meter_id'] ?? null,
                                           'contract_id' => $as['contract_id'] ?? null], fn($v) => is_string($v) && $v !== ''),
                    'title_key' => 'activity.inbox.applied',
                    'params' => ['name' => (string)($e['name'] ?? ''), 'count' => count($res['applied'])],
                ] + ($changes !== null ? ['changes' => $changes] : []))['id'];
            } catch (\Throwable) {
                // der Verlauf darf das Übernehmen nie verhindern
            }
        }
        return $res + ['entry' => self::summary($entry), 'proposals' => $this->proposals->build($this->withDuplicates($entry, $this->duplicatesOf($entry)), $as),
            'gist' => $entry['gist'] ?? null, 'activity_id' => $activityId];
    }

    /**
     * v3.7.0 (Paket betrieb) — Termin zu einem Dokument, das nur abgelegt wird
     * (Mahnung: „bis wann klären“), am zugeordneten Zähler und bei der
     * zuständigen Person. Das Dokument ist danach abgelegt.
     *
     * @return array<string,mixed> Eintrag
     */
    public function remind(string $id, mixed $due): array
    {
        $e = $this->get($id);
        if (!is_string($due) || !Dates::isIsoDate($due)) throw new LocalizedException('errors.reminder.dueRequired', [], 'inbox remind: due');
        $as = is_array($e['assignment'] ?? null) ? $e['assignment'] : $this->proposals->suggest($e);
        $label = ($e['type'] ?? '') === 'dunning' ? 'dunning' : 'document';
        $ref = $this->applier->documentReminder(
            $this->proposals->documentReminderData($e, $as, $label, $due, ['name' => (string)($e['name'] ?? '')]), $e);
        $entry = $this->mutate($id, function (array $x) use ($ref, $label, $due): array {
            $x = $this->keepAssignment($x);   // v3.15.0 (#123) — der Termin hängt am Zähler, das Dokument auch
            $x['applied'][] = ['id' => 'p_' . substr(sha1("reminder|$label|$due"), 0, 12), 'kind' => 'reminder', 'ref' => $ref, 'key' => "$label@$due", 'at' => date('c')];
            if (($x['status'] ?? '') !== 'done') $x['status'] = 'filed';
            return $x;
        });
        return $this->storeGist($entry);
    }

    /**
     * v3.7.0 (Paket betrieb) — Kernaussage rechnen (Zuordnung und Vorschläge wie
     * in der Vorschau); ein Fehler darf nichts anderes aufhalten.
     *
     * @param array<string,mixed> $e
     * @return array<string,mixed>|null
     */
    private function gistOf(array $e, ?array $as = null, ?array $proposals = null, ?array $dups = null): ?array
    {
        if ($this->gist === null) return null;
        try {
            $as ??= is_array($e['assignment'] ?? null) ? $e['assignment'] : $this->proposals->suggest($e);
            // v3.7.0 (treffsicher) — inhaltsgleiche Dokumente: an der Kernaussage als Hinweis,
            // und was sie übernommen haben, zählt beim Abgleich der Vorschläge
            $dups ??= $this->duplicatesOf($e);
            $proposals ??= $this->proposals->build($this->withDuplicates($e, $dups), $as);
            $e['duplicates'] = array_map(fn($d) => ['id' => $d['id'], 'name' => $d['name'] ?? '', 'created_at' => $d['created_at'] ?? '',
                'status' => $d['status'] ?? 'new'], $dups);
            // v3.13.0 (Paket F) — die Kernaussage rechnet wie die Vorschläge mit den Entscheidungen je Listeneintrag
            // (Summe der Abschläge, Vorzeichen des Ergebnisses)
            return $this->gist->describe(\Energietracker\Services\Inbox\ItemEdits::apply($e), $as, $proposals);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Kernaussage am Eintrag speichern (nach jedem Schreiben am Eintrag). */
    private function storeGist(array $entry): array
    {
        if ($this->gist === null) return $entry;
        $g = $this->gistOf($entry);
        if ($g === null && !array_key_exists('gist', $entry)) return $entry;
        try {
            return $this->mutate((string)$entry['id'], function (array $x) use ($g): array {
                $x['gist'] = $g;
                return $x;
            });
        } catch (\Throwable) {
            return $entry;
        }
    }

    /**
     * v3.7.0 (Haushalt aus Dokumenten) — nach dem Übernehmen eines Entwurfs
     * (InboxDraftService): je Dokument das Übernommene vermerken, die Zuordnung
     * setzen, wo keine gespeichert ist, und den Stand (`done`: vom Entwurf
     * vollständig abgedeckt; `filed`: wohl doppelt, das Original ist
     * übernommen — `duplicate_of` rechnet die Liste). Ein Schreibvorgang für
     * alle; danach wie apply() je Eintrag Marken und Kernaussage.
     *
     * @param array<string,array{applied?: list<array<string,mixed>>, assignment?: array<string,mixed>, status?: string, suggest?: bool, unlinked_reason?: string}> $updates
     */
    public function settle(array $updates): void
    {
        if ($updates === []) return;
        $now = date('c');
        $all = $this->rows();
        foreach ($all as $i => $e) {
            $u = $updates[$e['id']] ?? null;
            if ($u === null) continue;
            $all[$i] = self::readable($e);   // v3.15.1 (#142)
            foreach ((array)($u['applied'] ?? []) as $a) $all[$i]['applied'][] = $a + ['at' => $now];
            if (!is_array($e['assignment'] ?? null) && is_array($u['assignment'] ?? null)) $all[$i]['assignment'] = $this->assignment($u['assignment']);
            if (in_array($u['status'] ?? null, ['done', 'filed'], true)) $all[$i]['status'] = $u['status'];
            // v3.15.0 (#124) — Bezug aus der Vorbelegung, wo der Entwurf ihn für eindeutig hält, und der Grund für „Ohne Bezug“
            if (!empty($u['suggest'])) $all[$i] = $this->keepAssignment($all[$i]);
            if (isset($u['unlinked_reason'])) $all[$i]['unlinked_reason'] = (string)$u['unlinked_reason']; else unset($all[$i]['unlinked_reason']);
            $all[$i]['updated_at'] = $now;
        }
        $this->store->write(self::FILE, $all);
        // wie apply(): Marken nach dem Bestand und die Kernaussage nach dem Übernehmen
        foreach ($all as $e) if (isset($updates[$e['id']])) $this->storeGist($this->persistMarks($e));
    }

    // ── Warteschlange ────────────────────────────────────────────────────

    /**
     * Dokumente zum Auslesen vormerken: die angegebenen, sonst alle neuen und
     * fehlgeschlagenen. Abgearbeitet wird Schritt für Schritt, angestoßen von
     * der geöffneten Seite (der Browser liest die Textebene und ruft
     * classify/extract) — ohne Cron. Ein abgebrochener Lauf setzt dort fort,
     * wo er stand: Vorgemerkt bleibt, was noch nicht ausgelesen ist.
     *
     * @param list<string>|null $ids
     */
    public function queue(?array $ids = null): array
    {
        $now = date('c');
        $all = $this->rows();
        $n = 0;
        foreach ($all as $i => $e) {
            if ($ids !== null && !in_array($e['id'], $ids, true)) continue;
            if (!in_array($e['status'] ?? 'new', ['new', 'failed'], true) || empty($e['attachment_id'])) continue;
            $all[$i]['status'] = 'queued';
            $all[$i]['queued_at'] = $now . sprintf('#%05d', $n);   // Reihenfolge der Liste
            $n++;
        }
        if ($n > 0) $this->store->write('inbox.json', $all);
        return $this->queueState() + ['added' => $n];
    }

    /** Warteschlange abbrechen: Vorgemerktes ist wieder neu. */
    public function cancelQueue(): array
    {
        $all = $this->rows();
        $n = 0;
        foreach ($all as $i => $e) {
            if (($e['status'] ?? '') !== 'queued') continue;
            $all[$i]['status'] = $e['extraction'] !== null ? 'read' : 'new';
            unset($all[$i]['queued_at']);
            $n++;
        }
        if ($n > 0) $this->store->write('inbox.json', $all);
        return $this->queueState() + ['cancelled' => $n];
    }

    /**
     * Prüfliste: nur die markierten Felder aller ausgelesenen, noch nicht
     * übernommenen Dokumente (nach der Massenverarbeitung).
     *
     * @return list<array<string,mixed>>
     */
    public function review(): array
    {
        $out = [];
        foreach ($this->all() as $e) {
            if (($e['status'] ?? '') !== 'read' || !is_array($e['extraction']['fields'] ?? null)) continue;
            $e = $this->effective($e);   // v3.7.0 (treffsicher) — Marken nach dem heutigen Bestand
            foreach ($e['extraction']['fields'] as $name => $f) {
                if (array_key_exists($name, (array)($e['edits'] ?? []))) continue;
                $rows = !empty($f['items']) ? $f['items'] : [$f];
                foreach ($rows as $i => $row) {
                    if (($row['status'] ?? '') !== 'check') continue;
                    // v3.13.0 (Paket F) — schon entschieden (bestätigt, korrigiert, verworfen)
                    if (!empty($f['items']) && \Energietracker\Services\Inbox\ItemEdits::decided($e, (string)$name, (int)$i)) continue;
                    $out[] = ['entry_id' => $e['id'], 'name' => $e['name'] ?? '', 'type' => $e['type'], 'field' => $name,
                              'item' => !empty($f['items']) ? $i : null, 'value' => $row['value'] ?? null,
                              'quote' => $row['quote'] ?? null, 'page' => $row['page'] ?? null, 'reasons' => $row['reasons'] ?? []];
                }
            }
        }
        return $out;
    }

    // ── Dubletten nach Inhalt (v3.7.0, treffsicher) ──────────────────────

    /**
     * Felder, an denen ein Dokument zu erkennen ist (Zeitraum bzw. Stichtag
     * zuerst, dann Nummern und Beträge). Die Prüfsumme erkennt nur dieselbe
     * Datei; im Nutzentest lagen 8 inhaltsgleiche Dokumente in verschiedenen
     * Dateien.
     */
    private const IDENTITY = [
        'invoice' => ['period_from', 'period_to', 'total_amount', 'result_amount', 'consumption', 'reading_new', 'contract_number', 'customer_number', 'meter_number'],
        'contract_confirmation' => ['supply_start', 'working_price', 'base_price', 'advance', 'tariff_name', 'contract_number', 'customer_number', 'meter_number'],
        'price_change' => ['valid_from', 'working_price_new', 'base_price_new', 'contract_number', 'customer_number', 'advance_new'],   // v3.11.0 — Abschlag im Schreiben
        'cancellation' => ['supply_end', 'cancel_kind', 'contract_number', 'customer_number', 'meter_number'],
        'supply_start' => ['supply_start', 'meter_number', 'reading_start', 'contract_number', 'customer_number'],
        'meter_change' => ['change_date', 'old_meter_number', 'new_meter_number', 'old_reading', 'new_reading'],
        'reading_request' => ['requested_by', 'meter_number'],
        'advance_change' => ['valid_from', 'advance_new', 'contract_number', 'customer_number'],
        'feed_in_credit' => ['period_from', 'period_to', 'result_kind', 'total_amount', 'result_amount', 'feed_in_kwh', 'contract_number', 'customer_number', 'meter_number'],   // v3.15.0 (#82)
    ];

    /**
     * Wohl dasselbe Dokument? Gleiche Art, gleicher Zeitraum bzw. Stichtag (das
     * erste Feld der Liste), und jedes weitere Feld, das beide nennen, stimmt
     * überein — mindestens zwei weitere. Nummern ohne Leerraum und Satzzeichen,
     * Beträge auf den Cent.
     */
    public static function sameContent(array $a, array $b): bool
    {
        $type = (string)($a['type'] ?? '');
        $fields = self::IDENTITY[$type] ?? null;
        if ($fields === null || $type !== (string)($b['type'] ?? '') || !is_array($a['extraction']['fields'] ?? null) || !is_array($b['extraction']['fields'] ?? null)) return false;
        $both = 0;
        foreach ($fields as $i => $f) {
            $x = Proposals::value($a, $f);
            $y = Proposals::value($b, $f);
            if ($x === null || $x === '' || $y === null || $y === '') {
                if ($i === 0) return false;
                continue;
            }
            $same = is_numeric($x) && is_numeric($y) ? abs((float)$x - (float)$y) < 0.005
                : (is_string($x) && is_string($y) && (Proposals::sameId($x, $y) || mb_strtolower(trim($x)) === mb_strtolower(trim($y))));
            if (!$same) return false;
            if ($i > 0) $both++;
        }
        return $both >= 2;
    }

    /**
     * Die anderen Einträge mit demselben Inhalt, älteste zuerst.
     *
     * @return list<array<string,mixed>>
     */
    private function duplicatesOf(array $e): array
    {
        $out = array_values(array_filter($this->all(), fn($x) => $x['id'] !== $e['id'] && self::sameContent($e, $x)));
        usort($out, fn($a, $b) => strcmp((string)($a['created_at'] ?? ''), (string)($b['created_at'] ?? '')));
        return $out;
    }

    /**
     * Das ältere inhaltsgleiche Dokument (ID) oder null — für Liste und Akte. Bei
     * gleicher Sekunde gilt die Reihenfolge des Ablegens.
     *
     * @param list<array<string,mixed>>|null $all
     */
    public function olderDuplicateOf(array $e, ?array $all = null): ?string
    {
        $all ??= $this->all();
        $pos = array_flip(array_column($all, 'id'));
        $rank = fn(array $x): string => (string)($x['created_at'] ?? '') . '|' . sprintf('%06d', $pos[$x['id']] ?? 0);
        foreach ($all as $o) {
            if ($o['id'] !== $e['id'] && $rank($o) < $rank($e) && self::sameContent($e, $o)) return (string)$o['id'];
        }
        return null;
    }

    /** Eintrag mit dem, was inhaltsgleiche Dokumente schon übernommen haben (Termine erkennt Proposals daran). */
    private function withDuplicates(array $e, array $dups): array
    {
        $e['duplicates_applied'] = array_merge(...array_map(fn($d) => array_values((array)($d['applied'] ?? [])), [[], ...$dups]));
        // v3.10.0 — Rechnungskorrektur (Proposals::correctionOf): Datum und Rechnungsnummer der anderen
        // ausgelesenen Rechnungen je Beleg, damit eine erfasste Rechnung ihre Fassung kennt
        $origins = [];
        foreach ($this->all() as $x) {
            $att = (string)($x['attachment_id'] ?? '');
            if (($x['id'] ?? null) === ($e['id'] ?? null) || $att === '' || ($x['type'] ?? '') !== 'invoice' || !is_array($x['extraction']['fields'] ?? null)) continue;
            $origins[$att] = ['document_date' => Proposals::value($x, 'document_date'), 'invoice_number' => Proposals::value($x, 'invoice_number')];
        }
        $e['bill_origins'] = $origins;
        return $e;
    }

    // ── intern ───────────────────────────────────────────────────────────

    /**
     * v3.7.0 (treffsicher) — Eintrag mit den Marken nach dem heutigen Bestand
     * (ohne zu schreiben). Vorschau, Liste und Prüfliste rechnen so bei jedem
     * Abruf, auch für Dokumente, die eine ältere Version ausgelesen hat.
     * Gespeichert werden die Marken beim Auslesen, Ändern (auch ein leeres
     * PATCH) und Übernehmen (persistMarks).
     */
    private function effective(array $e): array
    {
        if (!is_array($e['extraction']['fields'] ?? null) || !InboxSchema::extracts((string)($e['type'] ?? ''))) return $e;
        return $this->proposals->marks($e, is_array($e['assignment'] ?? null) ? $e['assignment'] : $this->proposals->suggest($e));
    }

    /** Marken nach dem Bestand speichern, wenn sie sich geändert haben. */
    private function persistMarks(array $e): array
    {
        $x = $this->effective($e);
        if (($x['extraction'] ?? null) === ($e['extraction'] ?? null)) return $e;
        return $this->mutate((string)$e['id'], function (array $y) use ($x): array {
            if (!is_array($y['extraction']['fields'] ?? null)) return $y;
            $y['extraction']['fields'] = $x['extraction']['fields'];
            $y['extraction']['flags'] = $x['extraction']['flags'];
            return $y;
        });
    }

    /**
     * Frisch lesen, ändern, schreiben — nach einem langen Aufruf darf kein
     * zwischenzeitlich geschriebener Eintrag verloren gehen.
     *
     * @param callable(array<string,mixed>): array<string,mixed> $fn
     * @return array<string,mixed>
     */
    private function mutate(string $id, callable $fn): array
    {
        $all = $this->rows();
        foreach ($all as $i => $e) {
            if ($e['id'] !== $id) continue;
            $all[$i] = $fn(self::readable($e));
            $all[$i]['updated_at'] = date('c');
            $this->store->write('inbox.json', $all);
            return $all[$i];
        }
        throw new NotFoundException($this->i18n->t('errors.inbox.notFound'));
    }

    /**
     * v3.15.0 (#123) — Ablegen behält den Bezug: Ohne gespeicherte Zuordnung hält die App fest, was sie vorbelegt zeigt
     * (Proposals::suggest), gekennzeichnet wie beim Übernehmen (`auto`). Bis v3.14 speicherte sie ihn nur beim Übernehmen;
     * ein Dokument, dessen Werte schon im Vertrag standen, fehlte danach in dessen Akte. Eine Wahl der Person gilt, auch
     * „kein Vertrag“; ohne Anhaltspunkt entsteht nichts (ein leerer Bezug verdeckte jede spätere Vorbelegung).
     */
    private function keepAssignment(array $e): array
    {
        if (is_array($e['assignment'] ?? null)) return $e;
        $s = $this->proposals->suggest($e);
        if (empty($s['utility'])) return $e;
        $e['assignment'] = ['utility' => $s['utility'], 'meter_id' => $s['meter_id'] ?? null, 'contract_id' => $s['contract_id'] ?? null, 'auto' => true];
        return $e;
    }

    /** @return array{utility: ?string, meter_id: ?string, contract_id: ?string}|null */
    private function assignment(mixed $in): ?array
    {
        if ($in === null) return null;
        if (!is_array($in)) throw new LocalizedException('errors.inbox.assignmentInvalid', [], 'assignment');
        $u = $in['utility'] ?? null;
        if ($u !== null && $u !== '' && !Utilities::exists((string)$u)) {
            throw new LocalizedException('errors.common.unknownUtility', ['utility' => (string)$u], 'assignment utility');
        }
        $u = $u === '' ? null : $u;
        $mid = isset($in['meter_id']) && $in['meter_id'] !== '' ? (string)$in['meter_id'] : null;
        $cid = isset($in['contract_id']) && $in['contract_id'] !== '' ? (string)$in['contract_id'] : null;
        if ($u === null && ($mid !== null || $cid !== null)) throw new LocalizedException('errors.inbox.assignmentInvalid', [], 'assignment without utility');
        return ['utility' => $u, 'meter_id' => $mid, 'contract_id' => $cid];
    }

    /** Korrektur eines Felds nach dessen Art (Datum, Zahl, Auswahl, Text). */
    private function editValue(string $type, string $field, mixed $value): mixed
    {
        $def = InboxSchema::fields($type)[$field] ?? null;
        $bad = fn() => new LocalizedException('errors.inbox.editInvalid', ['field' => $field, 'value' => is_scalar($value) ? (string)$value : ''], 'edit');
        if ($def === null || $def['kind'] === 'list') throw $bad();
        switch ($def['kind']) {
            case 'date':
                $v = is_string($value) && Dates::isIsoDate($value) ? $value : Evidence::dateValue($value);
                if ($v === null) throw $bad();
                return $v;
            case 'number': case 'money': case 'price_ct':
                // Text wie im Dokument (deutsch, Tausenderpunkt zuerst); die Oberfläche schickt Zahlen
                $n = is_string($value) ? (Evidence::valueReadings($value)[0] ?? null) : (is_int($value) || is_float($value) ? (float)$value : null);
                if ($n === null || !is_finite($n) || $n < 0) throw $bad();
                return round($n, 6);
            case 'enum':
                if (!in_array($value, $def['options'], true)) throw $bad();
                return $value;
            default:
                $v = is_scalar($value) ? trim((string)$value) : '';
                if ($v === '') throw $bad();
                // v3.13.0 (Paket F) — zu lang: Fehler mit Grenze statt still gekürzt
                // v3.14.0 — die Meldung nennt das Feld mit seiner Bezeichnung im Posteingang
                if (mb_strlen($v) > self::EDIT_TEXT_MAX) throw \Energietracker\Support\TextLimits::tooLong($field, self::EDIT_TEXT_MAX, mb_strlen($v),
                    \Energietracker\Support\TextLimits::INBOX_LABELS);
                return $v;
        }
    }
}
