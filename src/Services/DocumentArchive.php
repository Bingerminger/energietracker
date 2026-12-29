<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Http\NotFoundException;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Input;
use Energietracker\Support\LocalizedException;
use Energietracker\Support\TextLimits;

/**
 * v3.15.0 (#124) — Alle Dokumente der Installation an einer Stelle, der Posteingang ist die Sicht auf die offenen. Ein
 * Dokument steht einmal da und nennt jede Stelle, an der es hängt (DocumentLinks). Kein eigener Topf: Grundlage sind der
 * Index der Belege (`attachments.json`) und der Posteingang; gespeichert wird nur ein von Hand geänderter Name
 * (`label` am Beleg).
 *
 * Ein Dokument: {id, attachment_id, inbox_id, title, label, file_name, type, photo, mime, size, added, date, provider,
 * utilities, status: open|filed|done|null, links, unlinked_reason}. `id` ist die Kennung des Belegs, ohne Datei die des
 * Eintrags im Posteingang.
 *
 * `title` in der Sprache der Anfrage: Art, Anbieter und Datum des Dokuments, ohne Auslese Art und Eingangsdatum, nie der
 * Dateiname. Der steht in `file_name`.
 */
final class DocumentArchive
{
    /** Stellen, an die sich ein Dokument von Hand hängen lässt (und dort lösen). */
    public const LINKABLE = ['contract', 'meter', 'bill'];

    public function __construct(
        private JsonStore $store,
        private InboxService $inbox,
        private AttachmentService $attachments,
        private ContractService $contracts,
        private BillService $bills,
        private MeterService $meters,
        private I18nService $i18n,
    ) {}

    /** @return list<array<string,mixed>> neueste zuerst */
    public function list(): array
    {
        $records = DocumentLinks::load($this->store);
        $entries = $this->inbox->all();
        $byFile = [];
        foreach ($entries as $e) if (!empty($e['attachment_id'])) $byFile[(string)$e['attachment_id']] = $e;
        $out = [];
        $seen = [];
        foreach ($this->attachments->list() as $a) {
            $id = (string)($a['id'] ?? '');
            $e = $byFile[$id] ?? null;
            if ($e !== null) $seen[(string)$e['id']] = true;
            $out[] = $this->describe($a, $e, $records);
        }
        // Einträge ohne Datei im Index (Beispieldaten): auch sie sind Dokumente
        foreach ($entries as $e) if (!isset($seen[(string)$e['id']])) $out[] = $this->describe(null, $e, $records);
        usort($out, fn($x, $y) => [$y['date'], $y['added'], $y['id']] <=> [$x['date'], $x['added'], $x['id']]);
        return $out;
    }

    /** @return array<string,string> Beleg → lesbarer Name (für die Akte) */
    public function titles(): array
    {
        return array_column(array_filter($this->list(), fn($d) => $d['attachment_id'] !== null), 'title', 'attachment_id');
    }

    /** Verträge (auch beendete), Zähler und Rechnungen zum Filtern und Anhängen. @return list<array<string,mixed>> */
    public function targets(): array
    {
        return DocumentLinks::targets(DocumentLinks::load($this->store));
    }

    /** Gibt es etwas im Archiv? (Menüpunkt bei ausgeblendetem Posteingang) */
    public function count(): int
    {
        return count($this->attachments->list()) ?: count($this->inbox->all());
    }

    /** @return array<string,mixed> */
    public function get(string $id): array
    {
        foreach ($this->list() as $d) if ($d['id'] === $id) return $d;
        throw new NotFoundException($this->i18n->t('errors.attachment.notFound'));
    }

    /** Name von Hand; leer = wieder der gebildete. @return array<string,mixed> */
    public function rename(string $id, mixed $label): array
    {
        $patch = ['label' => $label];
        Input::assertTexts($patch, ['label']);
        $label = trim((string)$label);
        if (mb_strlen($label) > TextLimits::NAME) throw TextLimits::tooLong('label', TextLimits::NAME, mb_strlen($label));
        $this->attachments->setLabel($id, $label);
        return $this->get($id);
    }

    /**
     * Dokument an eine weitere Stelle hängen. Vertrag und Rechnung nennen die Datei danach selbst als Beleg
     * (`attachment_ids`), der Zähler steht in der Zuordnung des Dokuments und nur, solange dort keiner steht.
     *
     * @return array<string,mixed>
     */
    public function attach(string $id, string $type, string $utility, string $target): array
    {
        $d = $this->get($id);
        $att = $this->fileOf($d);
        $ids = $this->target($type, $utility, $target);
        if ($type === 'meter') {
            $e = $d['inbox_id'] !== null ? $this->inbox->get($d['inbox_id']) : null;
            if ($e === null || !empty($e['assignment']['meter_id'])) throw $this->notLinkable($type);
            $same = ($e['assignment']['utility'] ?? $utility) === $utility;
            // v3.15.1 (#143) — die Zuordnung kennt nur eine Verbrauchsart: Vor dem Wechsel bekommt der bisherige Vertrag die Datei
            // als Beleg, derselbe Weg wie „Auch hier ablegen“ am Vertrag. Bis dahin verlor er das Dokument, ohne dass jemand es sagte
            if (!$same) $this->keepAtContract((string)$e['assignment']['utility'], $e['assignment']['contract_id'] ?? null, $att);
            $this->inbox->update($d['inbox_id'], ['assignment' => ['utility' => $utility, 'meter_id' => $target, 'contract_id' => $same ? ($e['assignment']['contract_id'] ?? null) : null]]);
        } elseif (!in_array($att, $ids, true)) {
            $this->setReceipts($type, $utility, $target, [...$ids, $att]);
        }
        return $this->get($id);
    }

    /** Dokument an einer Stelle lösen; die Datei bleibt. @return array<string,mixed> */
    public function detach(string $id, string $type, string $utility, string $target): array
    {
        $d = $this->get($id);
        $att = $this->fileOf($d);
        $ids = $this->target($type, $utility, $target);
        foreach ($d['links'] as $l) {
            if ([$l['type'], $l['utility'] ?? null, $l['id']] === [$type, $utility, $target] && !empty($l['taken_over'])) {
                throw new LocalizedException('errors.document.takenOver', [], 'document link: taken over');
            }
        }
        if (in_array($att, $ids, true)) $this->setReceipts($type, $utility, $target, array_values(array_diff($ids, [$att])));
        if ($d['inbox_id'] !== null && $type !== 'bill') {
            $as = $this->inbox->get($d['inbox_id'])['assignment'] ?? null;
            $field = $type . '_id';
            // gelöst ist eine Wahl der Person: Die Vorbelegung darf ihn nicht wiederbringen
            if (is_array($as) && ($as['utility'] ?? null) === $utility && ($as[$field] ?? null) === $target) {
                $this->inbox->update($d['inbox_id'], ['assignment' => [$field => null] + array_diff_key($as, ['auto' => 1])]);
            }
        }
        return $this->get($id);
    }

    // ── intern ───────────────────────────────────────────────────────────

    /** @return list<string> Belege des Ziels (Zähler: keine) */
    private function target(string $type, string $utility, string $id): array
    {
        if (!in_array($type, self::LINKABLE, true)) throw $this->notLinkable($type);
        if (!Utilities::exists($utility)) throw new LocalizedException('errors.common.unknownUtility', ['utility' => $utility], 'document link');
        $row = match ($type) {
            'contract' => Utilities::hasContracts($utility) ? $this->contracts->get($utility, $id) : null,
            'bill'     => Utilities::supportsBillCheck($utility) ? $this->bills->get($utility, $id) : null,
            default    => $this->meters->get($utility, $id),
        };
        if ($row === null) throw new NotFoundException($this->i18n->t('errors.document.targetMissing'));
        return array_values(array_filter((array)($row['attachment_ids'] ?? []), 'is_string'));
    }

    /** v3.15.1 (#143) — die Datei an einem Vertrag als Beleg eintragen, wenn es ihn noch gibt und er sie nicht schon nennt. */
    private function keepAtContract(string $utility, mixed $contract, string $att): void
    {
        if (!is_string($contract) || $contract === '' || !Utilities::exists($utility)) return;
        $c = $this->contracts->get($utility, $contract);
        if ($c === null) return;
        $ids = array_values(array_filter((array)($c['attachment_ids'] ?? []), 'is_string'));
        if (!in_array($att, $ids, true)) $this->setReceipts('contract', $utility, $contract, [...$ids, $att]);
    }

    private function setReceipts(string $type, string $utility, string $id, array $ids): void
    {
        $type === 'bill' ? $this->bills->update($utility, $id, ['attachment_ids' => $ids]) : $this->contracts->update($utility, $id, ['attachment_ids' => $ids]);
    }

    private function fileOf(array $d): string
    {
        return $d['attachment_id'] ?? throw new NotFoundException($this->i18n->t('errors.attachment.notFound'));
    }

    private function notLinkable(string $type): LocalizedException
    {
        return new LocalizedException('errors.document.notLinkable', ['type' => mb_substr($type, 0, 40)], 'document link type');
    }

    /** @param array<string,mixed>|null $a Beleg im Index @param array<string,mixed>|null $e Eintrag im Posteingang */
    private function describe(?array $a, ?array $e, array $records): array
    {
        $att = $a !== null ? (string)$a['id'] : null;
        $links = $e !== null ? DocumentLinks::ofEntry($this->store, $e, $records) : DocumentLinks::ofFile($this->store, (string)$att, $records);
        $added = substr((string)($e['created_at'] ?? $a['created_at'] ?? ''), 0, 10);
        $photo = ($a['kind'] ?? '') === 'reading_photo';
        $type = $e !== null ? ($e['type'] ?? null) : match ($a['kind'] ?? '') {
            'reading_photo' => 'photo', 'bill_pdf' => 'invoice', 'statement_pdf' => 'statement', default => 'receipt',
        };
        $first = fn(string $t): ?array => array_values(array_filter($links, fn($l) => $l['type'] === $t))[0] ?? null;
        $supplier = $e !== null ? Proposals::value($e, 'supplier') : null;
        $provider = is_string($supplier) && trim($supplier) !== '' ? trim($supplier) : (string)($first('contract')['provider'] ?? '');
        $date = $e !== null ? self::dateOf($e) : (string)($first('reading')['date'] ?? $first('bill')['period_to'] ?? $first('tenancy_statement')['period_to'] ?? '');
        $label = trim((string)($a['label'] ?? ''));
        return [
            'id' => $att ?? (string)$e['id'], 'attachment_id' => $att, 'inbox_id' => $e !== null ? (string)$e['id'] : null,
            // ein Dokument des Posteingangs heißt überall gleich (Liste, Vorschau, Akte): ohne Auslese auch hier ohne Anbieter
            'title' => $e !== null ? self::titleOf($this->i18n, $e, $label) : ($label !== '' ? $label : $this->title($type, $provider, $date !== '' ? $date : $added)),
            'label' => $label !== '' ? $label : null,
            'file_name' => (string)($a['original_name'] ?? $e['name'] ?? ''),
            'type' => $type, 'photo' => $photo, 'mime' => $a['mime'] ?? null, 'size' => (int)($a['size'] ?? $e['size'] ?? 0),
            'added' => $added, 'date' => $date !== '' ? $date : $added, 'provider' => $provider !== '' ? $provider : null,
            'utilities' => array_values(array_unique(array_filter([...array_column($links, 'utility'), $e['assignment']['utility'] ?? null], 'is_string'))),
            'status' => $e === null ? null : (in_array($e['status'] ?? '', ['done', 'filed'], true) ? $e['status'] : 'open'),
            'links' => $links,
            // warum es nirgends hängt: der gelöschte Datensatz, sonst was der Haushalt aus Dokumenten dazu sagte
            'unlinked_reason' => $links !== [] ? null : (self::reasonOf($a ?? [], $records) ?? $e['unlinked_reason'] ?? null),
        ];
    }

    /** Art des gelöschten Datensatzes; gibt es ihn noch, wurde das Dokument dort nur gelöst (`detached`). */
    private static function reasonOf(array $a, array $records): ?string
    {
        $type = $a['unlinked_from'] ?? null;
        if (!is_string($type) || $type === '') return null;
        $id = (string)($a['unlinked_id'] ?? '');
        foreach ([null, ...Utilities::keys()] as $u) if ($id !== '' && isset($records['byId']["$type|$u|$id"])) return 'detached';
        return $type;
    }

    /** Name eines Dokuments aus seinem Eintrag, wie ihn jede Ansicht zeigt. @param array<string,mixed> $e */
    public static function titleOf(I18nService $i18n, array $e, ?string $label = null): string
    {
        if ($label !== null && trim($label) !== '') return trim($label);
        $supplier = Proposals::value($e, 'supplier');
        return self::compose($i18n, $e['type'] ?? null, is_string($supplier) ? trim($supplier) : '', self::dateOf($e) ?: substr((string)($e['created_at'] ?? ''), 0, 10));
    }

    private function title(?string $type, string $provider, string $date): string
    {
        return self::compose($this->i18n, $type, $provider, $date);
    }

    private static function compose(I18nService $i18n, ?string $type, string $provider, string $date): string
    {
        $kind = $type === null || $type === '' || $type === 'other' ? $i18n->t('documents.type.unknown')
            : $i18n->t(in_array($type, ['photo', 'statement', 'receipt'], true) ? "documents.type.$type" : "inbox.type.$type");
        return implode(' · ', array_filter([$kind, $provider, $date !== '' ? $i18n->date($date) : ''], fn($x) => $x !== ''));
    }

    /** Datum des Dokuments laut Auslese: das Briefdatum, sonst der Stichtag wie in der Akte; ohne beides leer. */
    private static function dateOf(array $e): string
    {
        $v = Proposals::value($e, 'document_date');
        if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return $v;
        return is_array($e['extraction']['fields'] ?? null) && $e['extraction']['fields'] !== [] ? DossierService::documentDate($e) : '';
    }
}
