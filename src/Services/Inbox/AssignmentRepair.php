<?php
declare(strict_types=1);

namespace Energietracker\Services\Inbox;

use Energietracker\Config\Utilities;

/**
 * v3.15.0 (#123) — Abgelegte Dokumente ohne gespeicherte Zuordnung nachträglich zuordnen (Migrator::REPAIRS,
 * `inbox_assignments`). Bis v3.14 ging die vorbelegte Zuordnung beim Ablegen verloren.
 *
 * Strenger als die Vorbelegung (Proposals::suggest), weil niemand zusieht: Es zählen nur Kennungen aus dem Dokument
 * (Vertragsnummer, Zählernummer, Marktlokation), und nur, wenn sie im ganzen Bestand genau ein Ziel haben. Kein „einziger
 * Zähler“, kein Versorgername, keine Kundennummer. Widersprechen sich Vertrag und Zähler, bleibt das Dokument ohne Bezug.
 * Tragen mehrere Verträge dieselbe Nummer (Verlängerung), gilt der, in dessen Laufzeit das Dokument fällt; ist auch das
 * nicht eindeutig, bekommt es nur den Zähler.
 *
 * Rein: liest und schreibt nichts. Eine gespeicherte Zuordnung bleibt immer, auch „kein Vertrag“; ein zweiter Lauf ändert
 * nichts. Ein unlesbares Dokument hält die anderen nicht auf.
 */
final class AssignmentRepair
{
    /** Datum des Dokuments für die Laufzeit: erst der abgerechnete oder wirksame Tag, zuletzt das Briefdatum. */
    private const DATE_FIELDS = ['period_to', 'valid_from', 'supply_end', 'supply_start', 'change_date', 'requested_by', 'document_date'];

    /**
     * @param list<mixed> $entries inbox.json
     * @param array<string,list<array<string,mixed>>> $meters je Verbrauchsart
     * @param array<string,list<array<string,mixed>>> $contracts je Verbrauchsart
     * @return array{0: list<mixed>, 1: int} Einträge und Zahl der Zuordnungen
     */
    public static function plan(array $entries, array $meters, array $contracts): array
    {
        $n = 0;
        foreach ($entries as $i => $e) {
            if (!is_array($e) || !in_array($e['status'] ?? null, ['filed', 'done'], true) || ($e['assignment'] ?? null) !== null) continue;
            try {
                $as = self::assignmentFor($e, $meters, $contracts);
            } catch (\Throwable) {
                continue;   // dieses Dokument bleibt, wie es ist
            }
            if ($as === null) continue;
            $entries[$i]['assignment'] = $as + ['auto' => true];
            $n++;
        }
        return [$entries, $n];
    }

    /** @return array{utility:string, meter_id:?string, contract_id:?string}|null */
    private static function assignmentFor(array $e, array $meters, array $contracts): ?array
    {
        // die Gutschrift des Netzbetreibers gehört zur Einspeisung, auch wenn der Stromzähler dieselbe Nummer trägt
        $only = ($e['type'] ?? '') === FeedInCredit::TYPE ? FeedInCredit::UTILITY : null;
        $serials = self::texts($e, ['meter_number', 'old_meter_number']);
        $malo = preg_replace('/\D/', '', self::texts($e, ['market_location'])[0] ?? '') ?? '';
        $bySerial = $byMalo = [];
        foreach ($meters as $u => $list) {
            if ($only !== null && $u !== $only) continue;
            foreach ($list as $m) {
                if (!is_array($m) || !is_string($m['id'] ?? null) || !is_array($m['devices'] ?? null)) continue;
                $key = $u . '|' . $m['id'];
                foreach (array_filter($m['devices'], 'is_array') as $d) {
                    foreach ($serials as $s) if (Proposals::sameId((string)($d['serial'] ?? ''), $s)) $bySerial[$key] = [$u, $m];
                }
                if ($malo !== '' && (string)($m['malo_id'] ?? '') === $malo) $byMalo[$key] = [$u, $m];
            }
        }
        if ($bySerial !== [] && $byMalo !== [] && array_intersect_key($bySerial, $byMalo) === []) return null;   // Widerspruch
        $found = $bySerial !== [] && $byMalo !== [] ? array_intersect_key($bySerial, $byMalo) : $bySerial + $byMalo;

        $number = self::texts($e, ['contract_number'])[0] ?? '';
        $same = [];
        foreach ($number === '' ? [] : $contracts as $u => $list) {
            if (!Utilities::hasContracts((string)$u) || ($only !== null && $u !== $only)) continue;
            foreach ($list as $c) {
                if (empty($c['is_shadow']) && Proposals::sameId((string)($c['contract_number'] ?? ''), $number)) $same[] = [(string)$u, $c];
            }
        }
        // Verträge, die zu keinem der gefundenen Zähler gehören, widersprechen ihnen
        if ($found !== [] && $same !== []) {
            $same = array_values(array_filter($same, fn($x) => array_filter($found, fn($f) => self::belongs($x, $f)) !== []));
            if ($same === []) return null;
        }
        $contract = count($same) === 1 ? $same[0] : self::running($same, self::date($e));
        if ($contract !== null) {
            $mine = array_values(array_filter($found, fn($f) => self::belongs($contract, $f)));
            $meter = count($mine) === 1 ? (string)$mine[0][1]['id'] : null;
            return ['utility' => $contract[0], 'meter_id' => $meter ?? self::text($contract[1]['meter_id'] ?? null), 'contract_id' => (string)$contract[1]['id']];
        }
        if (count($found) === 1) {
            [$u, $m] = array_values($found)[0];
            return ['utility' => (string)$u, 'meter_id' => (string)$m['id'], 'contract_id' => null];
        }
        // mehrere Verträge mit derselben Nummer, kein Datum entscheidet, aber alle am selben Zähler
        $targets = array_unique(array_map(fn($x) => $x[0] . '|' . (string)($x[1]['meter_id'] ?? ''), $same));
        $meter = $same !== [] && $found === [] && count($targets) === 1 ? self::text($same[0][1]['meter_id'] ?? null) : null;
        return $meter !== null ? ['utility' => $same[0][0], 'meter_id' => $meter, 'contract_id' => null] : null;
    }

    /** Gehört der Vertrag zu diesem Zähler, direkt oder über die Zählergruppe? @param array{0:string,1:array} $contract @param array{0:string,1:array} $meter */
    private static function belongs(array $contract, array $meter): bool
    {
        [$u, $c] = $contract;
        [$mu, $m] = $meter;
        if ($u !== (string)$mu) return false;
        $group = self::text($c['meter_group_id'] ?? null);
        return $group !== null ? $group === self::text($m['meter_group_id'] ?? null) : ($c['meter_id'] ?? null) === ($m['id'] ?? null);
    }

    /** Der eine Vertrag, in dessen Laufzeit der Tag fällt; erst nach den eingetragenen Enden, dann die sich verlängernden. */
    private static function running(array $contracts, ?string $date): ?array
    {
        if ($date === null || $contracts === []) return null;
        $started = array_filter($contracts, fn($x) => (string)($x[1]['start'] ?? '') !== '' && (string)$x[1]['start'] <= $date);
        $within = array_values(array_filter($started, fn($x) => empty($x[1]['end']) || $date <= (string)$x[1]['end']));
        if ($within === []) $within = array_values(array_filter($started, fn($x) => !empty($x[1]['auto_renews'])));
        return count($within) === 1 ? $within[0] : null;
    }

    private static function date(array $e): ?string
    {
        foreach (self::texts($e, self::DATE_FIELDS) as $v) if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return $v;
        return null;
    }

    /** @return list<string> */
    private static function texts(array $e, array $fields): array
    {
        return array_values(array_filter(array_map(fn($f) => Proposals::value($e, $f), $fields), fn($v) => is_string($v) && trim($v) !== ''));
    }

    private static function text(mixed $v): ?string
    {
        return is_string($v) && $v !== '' ? $v : null;
    }
}
