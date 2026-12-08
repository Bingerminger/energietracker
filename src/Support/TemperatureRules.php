<?php
declare(strict_types=1);

namespace Energietracker\Support;

use Energietracker\Services\TemperatureService;

/**
 * v3.14.0 — Eine Regel für die gespeicherten Temperaturen eines Tags (`temperatures.json`), Vorbild Support\FieldRules.
 *
 * Bis v3.13 las jeder anders: Der Backup-Import prüfte mit `is_numeric` (er wies „12,5“ ab, obwohl der Schreibweg es
 * annimmt, und schrieb „12.5“ als Text), der Bestand prüfte gar nicht, und die Rechnung machte aus einem Text wie „warm“
 * mit `(float)` 0 °C, also einen sehr kalten Tag. Jetzt gilt:
 *   - Wert (Mittel, Tiefst, Höchst): value(), gelesen wie am Schreibweg (Input::decimal, „12,5“ ist 12,5), eine
 *     Lufttemperatur von −90 bis 60 °C (wie TemperatureController::upsert);
 *   - Tag: ein Kalendertag im Eingabebereich (Dates::isIsoDate, Dates::inInputRange), der Eintrag ein Objekt;
 *   - Einstrahlung: TemperatureService::radValue (unverändert).
 *
 * Wer sie benutzt:
 *   - der Backup-Import (BackupService::plan): Fund je Tag, angenommene Zahlen in Textform als Zahl geschrieben;
 *   - der Bestand (DataIssues): problemOf() je Tag, dieselben Arten wie der Import;
 *   - die Rechnung (ConsumptionService::temperatures): usable(), ein unbrauchbarer Tag fehlt wie ein Tag ohne Eintrag;
 *   - v3.14.0 (Paket N) die Rückfrage „Tippfehler?“ (ReadingCheckService::addDegreeDays): usable() wie die Rechnung.
 */
final class TemperatureRules
{
    /** Felder mit einer Lufttemperatur in °C. */
    public const FIELDS = ['avg', 'min', 'max'];
    public const MIN = -90.0;
    public const MAX = 60.0;

    /** Lufttemperatur aus einem gespeicherten Wert, null ohne verwertbaren Wert (Text, Wahrheitswert, außerhalb −90 … 60 °C). */
    public static function value(mixed $v): ?float
    {
        $n = Input::decimal($v);
        return $n !== null && $n >= self::MIN && $n <= self::MAX ? $n : null;
    }

    /**
     * Fund an einem Tag wie im Backup-Import, sonst null: `entry:<tag>` (kein Kalendertag oder kein Objekt),
     * `date_range:<tag>` (außerhalb 1900 bis 2100), `value:<tag>.<feld>` (erste unbrauchbare Temperatur, dann die
     * Einstrahlung). Ein Fund je Tag.
     */
    public static function problemOf(int|string $date, mixed $v): ?string
    {
        $date = (string)$date;
        if (!Dates::isIsoDate($date) || !is_array($v)) return "entry:$date";
        if (!Dates::inInputRange($date)) return "date_range:$date";
        foreach (self::FIELDS as $f) {
            if (isset($v[$f]) && self::value($v[$f]) === null) return "value:$date.$f";
        }
        if (isset($v['rad']) && TemperatureService::radValue($v['rad']) === null) return "value:$date.rad";
        return null;
    }

    /**
     * Die Tage, mit denen die Rechnung rechnet: Ein Tag mit Fund an Tag oder Temperatur (problemOf() ohne den Fund an der
     * Einstrahlung, die radValue() ohnehin als fehlend liest) fällt weg wie ein Tag ohne Eintrag; eine Temperatur in
     * Textform („12,5“) wird die Zahl. Ohne Fund kommt dasselbe Array zurück (keine Kopie, dieselben Werte).
     *
     * v3.14.0 (Paket N) — ebenso ein Tag ohne Mittel, Tiefst- oder Höchstwert (null oder ohne Schlüssel, etwa nur die
     * Einstrahlung): Er fehlt wie ein Tag ohne Eintrag, ohne Fund (leer heißt „nicht eingetragen“, problemOf() bleibt).
     * Schreibweg und CSV verlangen alle drei; ein solcher Tag kommt nur aus einer Sicherung oder von Hand. Bis dahin rechnete
     * die Monatszeile `avg: null` als 0 °C, und ein fehlendes Feld gab eine PHP-Warnung, also einen Fehler 500.
     *
     * @param array<array-key,mixed> $temps
     * @return array<array-key,mixed>
     */
    public static function usable(array $temps): array
    {
        $drop = [];
        $fix = [];
        foreach ($temps as $d => $t) {
            // schneller Weg für den Normalfall: Tag als Text, Werte als Zahl im Bereich
            if (is_array($t) && is_string($d) && self::plainNumbers($t) && Dates::isIsoDate($d) && Dates::inInputRange($d)) continue;
            $p = self::problemOf($d, $t);
            if ($p !== null && !str_ends_with($p, '.rad')) { $drop[] = $d; continue; }
            if (!isset($t['avg'], $t['min'], $t['max'])) { $drop[] = $d; continue; }   // v3.14.0 (Paket N) — Wert fehlt
            foreach (self::FIELDS as $f) {
                if (isset($t[$f]) && is_string($t[$f])) $fix[$d][$f] = self::value($t[$f]);
            }
        }
        if ($drop === [] && $fix === []) return $temps;
        foreach ($drop as $d) unset($temps[$d]);
        foreach ($fix as $d => $vals) foreach ($vals as $f => $n) $temps[$d][$f] = $n;
        return $temps;
    }

    /** Sind alle drei Temperaturen des Tags eingetragen und schon Zahlen im Bereich? (v3.14.0: auch eingetragen) */
    private static function plainNumbers(array $t): bool
    {
        foreach (self::FIELDS as $f) {
            if (!isset($t[$f])) return false;
            $v = $t[$f];
            if (!(is_int($v) || is_float($v)) || $v < self::MIN || $v > self::MAX) return false;
        }
        return true;
    }
}
