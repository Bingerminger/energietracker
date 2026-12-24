<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Storage\JsonStore;

/**
 * v3.15.0 (#123) — Woran ein Dokument hängt, an einer Stelle: für die Rückfrage vor dem Löschen, für das Aufräumen
 * verwaister Belege und für alles, was „ohne Bezug“ wissen will. Gelesen werden die Datensätze, nicht der Index der
 * Belege: Der Index kennt je Beleg nur einen Verweis (`ref`), ein PDF kann aber an Vertrag, Rechnung und Mietabrechnung
 * zugleich hängen. Genannt wird nur, was es noch gibt.
 *
 * Eine Stelle: {type: contract|meter|bill|reading|period|tenancy_statement|activity, utility?, id, keeps_file, …}.
 * `taken_over`: Der Datensatz (oder ein Wert darin) ist aus dem Dokument entstanden; diese Stelle lässt sich nicht lösen.
 * `keeps_file`: Der Datensatz nennt die Datei selbst als Beleg (`attachment_id`, `attachment_ids`); sonst gehört nur das
 * Dokument im Posteingang dazu. Angaben zum Benennen: provider, tariff_name, start, end (Vertrag), name (Zähler),
 * period_from, period_to (Rechnung, Abrechnung), from, to (Zeitraum), date, counter (Ablesung), title, done_on (Verlauf),
 * dazu meter_id, wo der Datensatz einen Zähler hat.
 */
final class DocumentLinks
{
    /** Reihenfolge der Liste: erst, was Menschen suchen. */
    private const ORDER = ['contract', 'meter', 'bill', 'reading', 'period', 'tenancy_statement', 'activity'];
    /** Topf je Verbrauchsart → Art der Stelle */
    private const UTILITY_POTS = ['contracts' => 'contract', 'meters' => 'meter', 'bills' => 'bill', 'readings' => 'reading', 'periods' => 'period'];
    private const TOP_POTS = ['tenancy_statements.json' => 'tenancy_statement', ActivityService::FILE => 'activity'];

    /**
     * Alle Datensätze mit Belegen in einem Durchgang: je Datei und je Kennung. Wer viele Dokumente fragt (DocumentArchive),
     * lädt einmal; ohne Angabe laden ofFile() und ofEntry() selbst.
     *
     * @return array{byFile: array<string,list<array{0:string,1:?string,2:array<string,mixed>}>>, byId: array<string,array{0:string,1:?string,2:array<string,mixed>}>}
     */
    public static function load(JsonStore $store): array
    {
        $out = ['byFile' => [], 'byId' => []];
        foreach (self::files() as $file => [$type, $u]) {
            foreach (self::rows($store, $file) as $r) {
                $out['byId'][$type . '|' . ($u ?? '') . '|' . (string)($r['id'] ?? '')] = [$type, $u, $r];
                foreach (array_unique(self::filesOf($r)) as $a) $out['byFile'][$a][] = [$type, $u, $r];
            }
        }
        return $out;
    }

    /**
     * Alle Belege, die irgendein Datensatz nennt, auch der Posteingang.
     *
     * @return array<string,true>
     */
    public static function referenced(JsonStore $store): array
    {
        $ids = array_fill_keys(array_keys(self::load($store)['byFile']), true);
        foreach (self::rows($store, InboxService::FILE) as $r) foreach (self::filesOf($r) as $a) $ids[$a] = true;
        return $ids;
    }

    /**
     * Datensätze, die diese Datei als Beleg nennen (ohne den Posteingang).
     *
     * @param array<string,mixed>|null $loaded load()
     * @return list<array<string,mixed>>
     */
    public static function ofFile(JsonStore $store, string $attachmentId, ?array $loaded = null): array
    {
        if ($attachmentId === '') return [];
        $loaded ??= self::load($store);
        return self::sorted(array_map(fn($x) => self::describe($x[0], $x[1], $x[2], true), $loaded['byFile'][$attachmentId] ?? []));
    }

    /**
     * Stellen eines Dokuments im Posteingang: die gespeicherte Zuordnung (Vertrag, Zähler), was daraus übernommen wurde,
     * und die Datensätze, die seine Datei als Beleg nennen. Eine Vorbelegung zählt nicht: Sie steht noch nirgends.
     *
     * @param array<string,mixed> $entry
     * @param array<string,mixed>|null $loaded load()
     * @return list<array<string,mixed>>
     */
    public static function ofEntry(JsonStore $store, array $entry, ?array $loaded = null): array
    {
        $loaded ??= self::load($store);
        $out = [];
        foreach (self::ofFile($store, (string)($entry['attachment_id'] ?? ''), $loaded) as $l) $out[self::key($l)] = $l;
        $wanted = [];
        $as = is_array($entry['assignment'] ?? null) ? $entry['assignment'] : [];
        foreach (['contract' => 'contract_id', 'meter' => 'meter_id'] as $type => $f) {
            if (is_string($as[$f] ?? null) && $as[$f] !== '') $wanted[] = [$type, (string)($as['utility'] ?? ''), $as[$f]];
        }
        foreach ((array)($entry['applied'] ?? []) as $a) {
            $ref = is_array($a) && is_array($a['ref'] ?? null) ? $a['ref'] : [];
            if (in_array($ref['type'] ?? null, ['contract', 'meter', 'bill', 'reading'], true) && is_string($ref['id'] ?? null)) {
                $wanted[] = [$ref['type'], (string)($ref['utility'] ?? ''), $ref['id'], true];
            }
        }
        foreach ($wanted as $w) {
            [$type, $u, $id] = $w;
            $hit = $loaded['byId']["$type|$u|$id"] ?? null;
            if ($hit === null) continue;
            $l = self::describe($type, $u, $hit[2], false);
            $out[self::key($l)] ??= $l;
            if (isset($w[3])) $out[self::key($l)]['taken_over'] = true;
        }
        return self::sorted(array_values($out));
    }

    /**
     * Verträge, Zähler und Rechnungen, an die sich ein Dokument hängen lässt, in derselben Form wie eine Stelle.
     *
     * @param array<string,mixed> $loaded load()
     * @return list<array<string,mixed>>
     */
    public static function targets(array $loaded): array
    {
        $out = [];
        foreach ($loaded['byId'] as [$type, $u, $r]) {
            if (in_array($type, ['contract', 'meter', 'bill'], true) && empty($r['is_shadow'])) $out[] = self::describe($type, $u, $r, false);
        }
        return self::sorted($out);
    }

    /**
     * Die Datei an allen Datensätzen austragen (auch am Eintrag im Posteingang), bevor sie gelöscht wird: kein Verweis
     * ins Leere.
     */
    public static function detachFile(JsonStore $store, string $attachmentId): void
    {
        foreach ([InboxService::FILE => true] + self::files() as $file => $_) {
            $all = $store->exists($file) ? $store->read($file, []) : [];
            if (!is_array($all)) continue;
            $changed = false;
            foreach ($all as $i => $r) {
                if (!is_array($r) || !in_array($attachmentId, self::filesOf($r), true)) continue;
                if (($r['attachment_id'] ?? null) === $attachmentId) unset($all[$i]['attachment_id']);
                if (is_array($r['attachment_ids'] ?? null)) $all[$i]['attachment_ids'] = array_values(array_diff($r['attachment_ids'], [$attachmentId]));
                $changed = true;
            }
            if ($changed) $store->write($file, array_values($all));
        }
    }

    // ── intern ───────────────────────────────────────────────────────────

    /** @return array<string,array{0:string,1:?string}> Datei → [Art der Stelle, Verbrauchsart] */
    private static function files(): array
    {
        $out = [];
        foreach (Utilities::keys() as $u) foreach (self::UTILITY_POTS as $pot => $type) $out["$u/$pot.json"] = [$type, $u];
        foreach (self::TOP_POTS as $file => $type) $out[$file] = [$type, null];
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private static function rows(JsonStore $store, string $file): array
    {
        $rows = $store->exists($file) ? $store->read($file, []) : [];
        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /** @return list<string> */
    private static function filesOf(array $r): array
    {
        $ids = [...(array)($r['attachment_ids'] ?? []), $r['attachment_id'] ?? null];
        return array_values(array_filter($ids, fn($x) => is_string($x) && $x !== ''));
    }

    private static function describe(string $type, ?string $u, array $r, bool $keepsFile): array
    {
        $fields = match ($type) {
            'contract' => ['provider', 'tariff_name', 'start', 'end', 'meter_id'],
            'meter'    => ['name'],
            'reading'  => ['date', 'counter', 'meter_id'],
            'activity' => ['title', 'done_on'],
            'period'   => ['from', 'to', 'meter_id'],
            default    => ['period_from', 'period_to', 'meter_id'],
        };
        $out = ['type' => $type] + ($u !== null ? ['utility' => $u] : []) + ['id' => (string)($r['id'] ?? ''), 'keeps_file' => $keepsFile];
        foreach ($fields as $f) if (isset($r[$f]) && is_scalar($r[$f]) && $r[$f] !== '') $out[$f] = $r[$f];
        return $out;
    }

    private static function key(array $l): string
    {
        return $l['type'] . '|' . ($l['utility'] ?? '') . '|' . $l['id'];
    }

    private static function sorted(array $links): array
    {
        $rank = array_flip(self::ORDER);
        usort($links, fn($a, $b) => $rank[$a['type']] <=> $rank[$b['type']]);
        return $links;
    }
}
