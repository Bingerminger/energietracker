<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Http\NotFoundException;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\LocalizedException;

/**
 * v3.1.0 (Paket H2, B1) — Belege: Fotos von Zählerständen, PDFs von
 * Abrechnungen.
 *
 * Dateien liegen unter `data/attachments/<id>.<ext>` (das Datenverzeichnis ist
 * für den Webserver gesperrt; ausgeliefert wird nur über die API), der Index
 * im Topf `attachments.json`:
 *   {id, kind, mime, size, sha256, created_at, ref: {type, utility?, id}|null, original_name?, label? (v3.15.0)}
 *
 * Geprüft wird der Inhalt, nicht die Endung: JPEG, PNG, WebP oder PDF anhand
 * der ersten Bytes; SVG und HTML werden nie angenommen. Grenzen: Foto 3 MB,
 * PDF 10 MB, insgesamt `attachments_max_mb` (Standard 500). Ein Upload ohne
 * Speichern wird nach 24 Stunden aufgeräumt. v3.15.0 (#124) — was einmal an einem
 * Datensatz hing, bleibt nach dessen Löschen unter „Dokumente“ (ohne Bezug).
 */
final class AttachmentService
{
    /** v3.7.0 — `inbox_pdf`: Versorgerpost im Posteingang (InboxService) */
    public const KINDS = ['reading_photo', 'bill_pdf', 'statement_pdf', 'inbox_pdf', 'other'];
    public const INDEX = 'attachments.json';
    public const ID = '/^att_[0-9a-f]{16}$/';
    private const IMAGE_MAX = 3 * 1024 * 1024;
    /** v3.7.0 (Paket betrieb) — öffentlich: dieselbe Grenze gilt für den überwachten Ordner (Inbox\FolderIntake) */
    public const PDF_MAX = 10 * 1024 * 1024;
    private const ORPHAN_AFTER = 86400;
    private const EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function __construct(
        private JsonStore $store,
        private SettingsService $settings,
        private I18nService $i18n,
    ) {}

    /**
     * v3.13.0 — Art eines Belegs aus der Liste KINDS, sonst 400 `errors.common.valueInvalid` (Feld `kind`, mit den
     * erlaubten Arten in `detail.allowed`). Bisher wurde eine unbekannte Art still `other`; ein Beleg mit `kind=rechnung`
     * (statt `bill_pdf`) passte danach zu keiner Rechnung.
     */
    public static function assertKind(string $kind): void
    {
        if (in_array($kind, self::KINDS, true)) return;
        throw new LocalizedException('errors.common.valueInvalid',
            ['field' => 'kind', 'value' => mb_substr($kind, 0, 40), 'allowed' => implode(', ', self::KINDS)], 'attachment kind');
    }

    /** MIME-Typ aus den ersten Bytes, sonst null. */
    public static function sniff(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8\xFF")                                       => 'image/jpeg',
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n")                                 => 'image/png',
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP'           => 'image/webp',
            str_starts_with($bytes, '%PDF-')                                             => 'application/pdf',
            default                                                                       => null,
        };
    }

    /** Textfelder eines Eintrags, die jemand liest (Name, Zeitpunkte, Art) */
    private const TEXTS = ['kind', 'mime', 'sha256', 'created_at', 'original_name', 'label', 'unlinked_at', 'unlinked_from', 'unlinked_id'];

    /**
     * Die Belege zum Lesen. v3.15.1 (#142) — eine Liste in einem Textfeld gilt als nicht eingetragen (Input::withUsableTexts);
     * bis dahin antworteten „Dokumente“ und Posteingang mit 500. Schreibwege nehmen rows(): Der gespeicherte Wert bleibt.
     *
     * @return list<array<string,mixed>>
     */
    public function list(): array
    {
        return array_map(fn(array $a): array => \Energietracker\Support\Input::withUsableTexts($a, self::TEXTS), $this->rows());
    }

    /** @return list<array<string,mixed>> wie gespeichert */
    private function rows(): array
    {
        $idx = $this->store->read(self::INDEX, []);
        return is_array($idx) ? array_values(array_filter($idx, 'is_array')) : [];
    }

    /** @return array<string,mixed>|null */
    public function get(string $id): ?array
    {
        if (!preg_match(self::ID, $id)) return null;
        foreach ($this->list() as $a) if (($a['id'] ?? '') === $id) return $a;
        return null;
    }

    /** Absoluter Pfad der Datei eines Belegs (für das Ausliefern). */
    public function path(string $id): string
    {
        $a = $this->get($id) ?? throw new NotFoundException($this->i18n->t('errors.attachment.notFound'));
        $path = $this->store->path('attachments/' . $id . '.' . (self::EXT[$a['mime']] ?? 'bin'));
        if (!is_file($path)) throw new NotFoundException($this->i18n->t('errors.attachment.notFound'));
        return $path;
    }

    /**
     * Legt einen Beleg an.
     *
     * @return array<string,mixed> Indexeintrag
     */
    public function store(string $bytes, string $kind, ?string $originalName = null): array
    {
        self::assertKind($kind);   // v3.13.0 — bisher still „other“
        $mime = self::sniff($bytes);
        if ($mime === null) {
            throw new LocalizedException('errors.attachment.type', [], 'Attachment: unsupported content');
        }
        $limit = self::maxBytes($mime);
        if (strlen($bytes) > $limit) {
            throw new LocalizedException('errors.attachment.size', ['max' => (int)($limit / 1048576)], 'Attachment too large');
        }
        $this->cleanupOrphans();
        $usage = $this->usage();
        if ($usage['bytes'] + strlen($bytes) > $usage['max_bytes']) {
            throw new LocalizedException('errors.attachment.quota', ['max' => (int)round($usage['max_bytes'] / 1048576)], 'Attachment quota exceeded');
        }
        $id = 'att_' . bin2hex(random_bytes(8));
        $this->store->writeBinary('attachments/' . $id . '.' . self::EXT[$mime], $bytes);
        $entry = [
            'id'         => $id,
            'kind'       => $kind,
            'mime'       => $mime,
            'size'       => strlen($bytes),
            'sha256'     => hash('sha256', $bytes),
            'created_at' => date('c'),
            'ref'        => null,
        ];
        $name = self::fileName((string)$originalName);
        if ($name !== '') $entry['original_name'] = $name;
        $all = $this->rows();
        $all[] = $entry;
        $this->store->write(self::INDEX, $all);
        return $entry;
    }

    /**
     * v3.13.0 — Dateiname eines Belegs (und damit eines Dokuments im Posteingang), höchstens TextLimits::NAME Zeichen.
     * Ein Dateiname ist keine Eingabe in ein Feld: Ist er länger, kürzt die App den Stamm und behält die Endung
     * („…-Seite-2.pdf“ bleibt eine PDF). Bisher fiel die Endung beim Kürzen auf 120 Zeichen weg. Als Endung gilt ein
     * Punkt mit 1 bis 10 Buchstaben oder Ziffern am Ende hinter einem Stamm; sonst wird der ganze Name gekürzt.
     */
    public static function fileName(string $name): string
    {
        $name = trim(basename(trim($name)));
        $max = \Energietracker\Support\TextLimits::NAME;
        if (mb_strlen($name) <= $max) return $name;
        if (preg_match('/^(.+?)(\.[\p{L}\p{N}]{1,10})$/u', $name, $m)) {
            return rtrim(mb_substr($m[1], 0, $max - mb_strlen($m[2])), " .") . $m[2];
        }
        return rtrim(mb_substr($name, 0, $max));
    }

    /**
     * Löscht Datei und Indexeintrag; der Verweis im Datensatz verschwindet mit.
     * v3.15.0 (#123) — Hängt der Beleg an mehr als einer Stelle (Vertrag und Rechnung, Posteingang), nimmt das Löschen ihn
     * nicht still überall weg: ohne `$confirmed` 409 `errors.inbox.linked` mit der Liste. Bestätigt verschwindet jeder
     * Verweis (bis v3.14 nur der eine aus dem Index, die anderen zeigten ins Leere).
     */
    public function delete(string $id, bool $confirmed = false): void
    {
        $a = $this->get($id) ?? throw new NotFoundException($this->i18n->t('errors.attachment.notFound'));
        if (!$confirmed) {
            $links = DocumentLinks::ofFile($this->store, $id);
            foreach ((array)$this->store->read(InboxService::FILE, []) as $e) {
                if (is_array($e) && ($e['attachment_id'] ?? null) === $id) $links[] = ['type' => 'inbox', 'id' => (string)($e['id'] ?? ''), 'keeps_file' => true, 'name' => (string)($e['name'] ?? '')];
            }
            if (count($links) > 1) throw self::linked($links, (string)($a['original_name'] ?? ''));
        }
        DocumentLinks::detachFile($this->store, $id);
        @unlink($this->store->path('attachments/' . $id . '.' . (self::EXT[$a['mime']] ?? 'bin')));
        $this->store->write(self::INDEX, array_values(array_filter($this->rows(), fn($x) => ($x['id'] ?? '') !== $id)));
    }

    /** v3.15.0 (#124) — Name von Hand (`label`); leer nimmt ihn zurück. Der Dateiname bleibt. */
    public function setLabel(string $id, string $label): void
    {
        $all = $this->rows();
        foreach ($all as $i => $a) {
            if (($a['id'] ?? '') !== $id) continue;
            if ($label === '') unset($all[$i]['label']); else $all[$i]['label'] = $label;
            $this->store->write(self::INDEX, $all);
            return;
        }
        throw new NotFoundException($this->i18n->t('errors.attachment.notFound'));
    }

    /** v3.15.0 (#123) — 409 „hängt an …“ mit der Liste unter `detail.links` (Posteingang und Belege, dieselbe Antwort). */
    public static function linked(array $links, string $name): \Energietracker\Http\HttpStatusException
    {
        return new \Energietracker\Http\HttpStatusException(409, 'errors.inbox.linked', ['name' => $name], [],
            'document is linked', ['links' => $links]);
    }

    /**
     * v3.7.0 (Posteingang) — Belege, auf die ein Datensatz zeigt, auch wenn ihr Verweis woandershin ging oder gelöst
     * wurde: Ein Dokument kann an Eintrag im Posteingang, Vertrag und Rechnung zugleich hängen, der Index kennt nur
     * einen Verweis. Diese räumt das Aufräumen nicht weg.
     * v3.15.0 (#123) — alle Datensätze mit Belegen (DocumentLinks), auch Mietabrechnung, Ablesung, Zeitraum und Verlauf:
     * Ein PDF an Mietabrechnung und Rechnung ging 24 Stunden nach dem Löschen der Rechnung verloren.
     *
     * @return array<string,true>
     */
    private static function referenced(JsonStore $store): array
    {
        try {
            return DocumentLinks::referenced($store);
        } catch (\Throwable) {
            // eine beschädigte Datei: lieber nichts als zu viel aufräumen
            return ['*' => true];
        }
    }

    /** @return array{count:int, bytes:int, max_bytes:int} */
    public function usage(): array
    {
        $list = $this->list();
        $max = max(1, (int)$this->settings->get('attachments_max_mb', 500)) * 1048576;
        return ['count' => count($list), 'bytes' => array_sum(array_map(fn($a) => (int)($a['size'] ?? 0), $list)), 'max_bytes' => $max];
    }

    /**
     * Belege ohne Verweis, älter als 24 Stunden, und Dateien ohne Indexeintrag
     * entfernen.
     */
    public function cleanupOrphans(?int $now = null): int
    {
        return self::sweep($this->store, $now);
    }

    /** Wie cleanupOrphans(), statisch für den Backup-Dienst (läuft beim Rotieren der Snapshots). */
    public static function sweep(JsonStore $store, ?int $now = null): int
    {
        $now ??= time();
        $keep = []; $removed = 0;
        $idx = $store->read(self::INDEX, []);
        $referenced = null;   // v3.7.0 — erst nachsehen, wenn ein Beleg verwaist aussieht
        foreach (is_array($idx) ? array_filter($idx, 'is_array') : [] as $stored) {
            // v3.15.1 (#142) — ein unlesbarer Zeitpunkt (Liste, leer, kein Datum): nichts wegräumen. Eine Liste in
            // `created_at` ließ bis dahin jede Sicherung scheitern, und ein leerer Text zählte als „vor 1970“
            $a = \Energietracker\Support\Input::withUsableTexts($stored, self::TEXTS);
            $since = strtotime((string)($a['unlinked_at'] ?? $a['created_at'] ?? ''));
            $orphan = empty($a['ref']) && $since !== false && $since < $now - self::ORPHAN_AFTER;
            // v3.15.0 (#124) — was einmal an einem Datensatz hing (`unlinked_from`), verschwindet nicht von selbst: Es steht unter
            // „Dokumente“ ohne Bezug, bis jemand es löscht. Nur ein nie gespeicherter Upload geht nach 24 Stunden.
            if ($orphan && !empty($a['unlinked_from'])) $orphan = false;
            if ($orphan) {
                $referenced ??= self::referenced($store);
                if (isset($referenced['*']) || isset($referenced[(string)($a['id'] ?? '')])) $orphan = false;
            }
            if ($orphan && preg_match(self::ID, (string)($a['id'] ?? ''))) {
                @unlink($store->path('attachments/' . $a['id'] . '.' . (self::EXT[$a['mime'] ?? ''] ?? 'bin')));
                $removed++;
                continue;
            }
            $keep[] = $stored;
        }
        if ($removed > 0) $store->write(self::INDEX, $keep);
        $known = array_flip(array_map(fn($a) => ($a['id'] ?? '') . '.' . (self::EXT[is_string($a['mime'] ?? null) ? $a['mime'] : ''] ?? 'bin'), $keep));
        foreach (glob($store->path('attachments') . '/att_*') ?: [] as $file) {
            $base = basename($file);
            if (str_contains($base, '.tmp.')) continue;
            if (!isset($known[$base]) && filemtime($file) < $now - self::ORPHAN_AFTER) { @unlink($file); $removed++; }
        }
        return $removed;
    }

    /**
     * Verknüpft einen Beleg mit seinem Datensatz (oder löst ihn mit `$ref = null`).
     * Statisch, damit Dienste ohne eigene AttachmentService-Instanz (ReadingService)
     * es nutzen können. Prüft Existenz und Art.
     *
     * @param array{type:string, utility?:string, id:string}|null $ref
     */
    public static function link(JsonStore $store, string $id, ?string $kind, ?array $ref): void
    {
        $all = $store->read(self::INDEX, []);
        if (!is_array($all)) $all = [];
        foreach ($all as $i => $a) {
            if (!is_array($a) || ($a['id'] ?? '') !== $id) continue;
            if ($kind !== null && ($a['kind'] ?? '') !== $kind) {
                throw new LocalizedException('errors.attachment.wrongKind', ['kind' => $kind], "Attachment $id is not $kind");
            }
            $all[$i]['ref'] = $ref;
            unset($all[$i]['unlinked_at'], $all[$i]['unlinked_from'], $all[$i]['unlinked_id']);
            $store->write(self::INDEX, array_values($all));
            return;
        }
        throw new LocalizedException('errors.attachment.notFound', [], "Attachment $id not found");
    }

    /** Belege eines Datensatzes lösen (z. B. beim Löschen einer Ablesung). */
    public static function unlinkRef(JsonStore $store, string $type, string $refId): void
    {
        $all = $store->read(self::INDEX, []);
        if (!is_array($all)) return;
        $changed = false;
        foreach ($all as $i => $a) {
            if (is_array($a) && ($a['ref']['type'] ?? null) === $type && ($a['ref']['id'] ?? null) === $refId) {
                $all[$i]['ref'] = null;
                $all[$i]['unlinked_at'] = date('c');
                $all[$i]['unlinked_from'] = $type;   // v3.15.0 (#124) — Grund unter „Ohne Bezug“; bis v3.14 ging der Beleg nach 24 h
                $all[$i]['unlinked_id'] = $refId;    // gibt es den Datensatz noch, wurde nur gelöst (DocumentArchive)
                $changed = true;
            }
        }
        if ($changed) $store->write(self::INDEX, array_values($all));
    }

    /** v3.15.0 (Paket res) — größter Beleg je Art, eine Regel für Ablegen (store) und Einspielen einer Sicherung. */
    public static function maxBytes(string $mime): int
    {
        return $mime === 'application/pdf' ? self::PDF_MAX : self::IMAGE_MAX;
    }

    /** Datei-Endung je MIME-Typ (für Backup/Restore). */
    public static function extension(string $mime): string
    {
        return self::EXT[$mime] ?? 'bin';
    }
}
