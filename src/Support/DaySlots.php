<?php
declare(strict_types=1);

namespace Energietracker\Support;

use Energietracker\Services\MeterService;

/**
 * v3.15.1 (#141) — Welcher gespeicherte Stand gehört zu einer Zeile einer Datei? Die eine Regel für den CSV-Import je
 * Zähler (ReadingImportService), den Umzug (HouseholdImportService) und das Schreiben im Stapel (ReadingService::upsertMany):
 *
 *  - Je Tag ein Stand. Am Tauschtag je Gerät einer: der Endstand des alten und der Anfangsstand des neuen sind beide
 *    richtig (MeterService::deviceFor, nach Tag und Stand).
 *  - Stehen im Bestand mehrere, gilt der zuletzt angelegte (der letzte in der Liste).
 *  - Ein Stand „nur für die Abrechnung“ neben dem eigenen ist ein eigener Stand. Gibt es nur einen der anderen Art,
 *    gehört die Zeile trotzdem zu ihm (die Datei setzt oder nimmt den Merker), außer die Datei hat für ihn eine Zeile.
 *
 * Bis v3.15.0 zählte nur der Tag: Am Tauschtag überschrieb die Zeile des alten Geräts den Stand des neuen.
 */
final class DaySlots
{
    /** @var array<string,true> Tage, an denen ein Gerät ausgebaut wurde */
    private array $swapDays = [];
    /** @var array<string,true> Fächer, für die die Datei eine Zeile hat */
    private array $inFile = [];
    /** @var array<string,mixed> Fach → was der Aufrufer dazu merkt (Stand oder Index) */
    private array $held = [];

    /**
     * @param array<string,mixed> $meter Zähler mit Geräten
     * @param iterable<array<string,mixed>> $rows Zeilen der Datei (`date`, `counter`, `is_billing_only`)
     */
    public function __construct(private array $meter, iterable $rows = [])
    {
        foreach ($meter['devices'] ?? [] as $d) {
            if (is_array($d) && is_string($d['removed_on'] ?? null)) $this->swapDays[$d['removed_on']] = true;
        }
        foreach ($rows as $r) $this->inFile[$this->key($r)] = true;
    }

    /** Das Fach eines Stands oder einer Zeile: Tag, am Tauschtag das Gerät, eigener Stand oder nur für die Abrechnung. */
    public function key(array $r): string
    {
        $date = (string)$r['date'];
        $device = isset($this->swapDays[$date]) ? (string)(MeterService::deviceFor($this->meter, $date, $r['counter'] ?? null)['id'] ?? '') : '';
        return $date . '|' . $device . '|' . (($r['is_billing_only'] ?? null) === true ? 'b' : '');
    }

    /** Merkt einen Stand; ein späterer im selben Fach löst den früheren ab. */
    public function put(array $r, mixed $value): void
    {
        $this->held[$this->key($r)] = $value;
    }

    /** Was zu dieser Zeile gemerkt ist, sonst null (die Zeile ist neu). */
    public function get(array $row): mixed
    {
        $key = $this->key($row);
        if (isset($this->held[$key])) return $this->held[$key];
        $other = str_ends_with($key, '|b') ? substr($key, 0, -1) : $key . 'b';
        return isset($this->inFile[$other]) ? null : ($this->held[$other] ?? null);
    }
}
