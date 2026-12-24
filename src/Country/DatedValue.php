<?php
declare(strict_types=1);

namespace Energietracker\Country;

use Energietracker\Support\Dates;

/**
 * v3.15.0 (N1027) — Werte mit Gültigkeit: eine Liste von Zeilen
 *   ['valid_from' => ?'JJJJ-MM-TT', 'valid_to' => ?'JJJJ-MM-TT', 'utilities' => ?list<string>, 'value' => …, 'source' => '…']
 * `valid_from` und `valid_to` gelten einschließlich, null heißt offen; `utilities` (wahlfrei) begrenzt die Zeile auf
 * Verbrauchsarten. Eine Gesetzesänderung ist eine neue Zeile, die alte bekommt ihr `valid_to`.
 */
final class DatedValue
{
    /**
     * Wert der Zeile, die am Tag `$on` (für die Verbrauchsart `$utility`) gilt; null, wenn keine gilt.
     *
     * @param list<array<string,mixed>> $rows
     */
    public static function at(array $rows, string $on, ?string $utility = null): mixed
    {
        foreach ($rows as $r) {
            if ($r['valid_from'] !== null && $on < $r['valid_from']) continue;
            if ($r['valid_to'] !== null && $on > $r['valid_to']) continue;
            if ($utility !== null && isset($r['utilities']) && !in_array($utility, $r['utilities'], true)) continue;
            return $r['value'];
        }
        return null;
    }

    /**
     * Fehler einer Liste (leer = in Ordnung): Pflichtfelder, Datumsformat, valid_from ≤ valid_to, keine Überlappung
     * und keine Lücke zwischen zwei Zeilen derselben Verbrauchsart, eine Quelle, die `$sourceExists` kennt.
     *
     * @param list<array<string,mixed>> $rows
     * @param \Closure(string):bool $sourceExists
     * @return list<string>
     */
    public static function problems(array $rows, \Closure $sourceExists): array
    {
        $out = [];
        if (!array_is_list($rows) || $rows === []) return ['keine Zeilen'];
        $byUtility = [];
        foreach ($rows as $i => $r) {
            foreach (['valid_from', 'valid_to', 'value', 'source'] as $k) {
                if (!array_key_exists($k, $r)) $out[] = "Zeile $i: $k fehlt";
            }
            foreach (['valid_from', 'valid_to'] as $k) {
                if (($r[$k] ?? null) !== null && !Dates::isIsoDate($r[$k])) $out[] = "Zeile $i: $k kein Datum";
            }
            if (($r['valid_from'] ?? null) !== null && ($r['valid_to'] ?? null) !== null && $r['valid_from'] > $r['valid_to']) {
                $out[] = "Zeile $i: valid_from nach valid_to";
            }
            if (!is_string($r['source'] ?? null) || !$sourceExists($r['source'])) $out[] = "Zeile $i: Quelle unbekannt";
            foreach ((array)($r['utilities'] ?? ['*']) as $u) $byUtility[$u][] = $r;
        }
        foreach ($byUtility as $u => $list) {
            usort($list, fn($a, $b) => strcmp((string)($a['valid_from'] ?? ''), (string)($b['valid_from'] ?? '')));
            for ($i = 1; $i < count($list); $i++) {
                $prevTo = $list[$i - 1]['valid_to'] ?? null;
                $from = $list[$i]['valid_from'] ?? null;
                if ($prevTo === null || $from === null || $from <= $prevTo) { $out[] = "$u: Zeilen überlappen"; continue; }
                $next = (new \DateTimeImmutable($prevTo))->modify('+1 day')->format('Y-m-d');
                if ($from !== $next) $out[] = "$u: Lücke zwischen $prevTo und $from";
            }
        }
        return $out;
    }
}
