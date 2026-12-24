<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Http\HttpStatusException;
use Energietracker\Storage\JsonStore;

/**
 * v3.14.0 — Stände aus Home Assistant (oder einem anderen System am Ingest), die ankommen, solange ein Beispielhaushalt
 * geladen ist. Bis dahin suchte der Ingest den Zähler im Beispiel, fand ihn nicht und antwortete 400; der Stand ging
 * verloren, auch nach „Verlassen → Zum Stand davor“.
 *
 * Jetzt: geprüft wie jeder Stand (Art, Wert, Tag, Zeitstempel), dann hier zurückgestellt (`ingest_held.json`, ein Topf
 * der Sicherung: Er wandert mit dem Beispiel in jeden Snapshot und jedes Backup). „Zum Stand davor“ übernimmt die Stände
 * über den gewohnten Weg ins eigene Haus (DemoService::leave), „Leer anfangen“ und „Ganz leer“ leeren den Topf wie jeden
 * anderen (die Sicherung davor hält ihn). Ein zweiter Beispielhaushalt behält ihn (DemoService::import).
 */
final class IngestHold
{
    public const FILE = 'ingest_held.json';
    /**
     * Höchstens so viele zurückgestellte Stände; darüber antwortet der Ingest mit 409 `errors.ingest.heldFull` (gesagt,
     * nicht still verworfen). Ein Stand ohne Zeitstempel ersetzt den desselben Zählers am selben Tag (wie der Ingest
     * selbst, hold()): Tageswerte zählen je Tag und Zähler einmal. Stände mit Zeitstempel (Viertelstunden) bleiben alle,
     * 2.000 sind rund fünf Tage eines Zählers. Die Grenze hält „Zum Stand davor“ in der Zeit einer Anfrage: Das
     * Eintragen kostet je Stand mehr, je mehr Stände der Zähler hat (gemessen 1.200 in 4 s, umsetzung-tor-t3.md).
     */
    public const MAX = 2000;

    public function __construct(private JsonStore $store) {}

    /** Ist gerade ein Beispielhaushalt geladen (Markierung DemoService::MARKER in settings.json)? */
    public function active(): bool
    {
        $s = $this->store->read('settings.json', []);
        return is_array($s) && DemoService::markerOf($s[DemoService::MARKER] ?? null) !== null;
    }

    /** @return list<array{received_at:string, input:array<string,mixed>}> */
    public function all(): array
    {
        $rows = $this->store->read(self::FILE, []);
        return is_array($rows) ? array_values(array_filter($rows, fn($r): bool => is_array($r) && is_array($r['input'] ?? null))) : [];
    }

    public function count(): int
    {
        return count($this->all());
    }

    /**
     * Einen geprüften Stand zurückstellen.
     * @param array<string,mixed> $input  die Felder des Ingest (utility, meter/meter_id, value/counter, date, timestamp, obis)
     * @param string $date  der Tag, den der Ingest daraus gelesen hat (gespeichert als `date`)
     */
    public function hold(array $input, string $date): void
    {
        // v3.15.0 (B-12) — dazu `day`: Beim Einspielen wählt der Ingest den Tag wieder nach der Mitternacht
        $keep = array_intersect_key($input, array_flip(['utility', 'meter', 'meter_id', 'value', 'counter', 'timestamp', 'obis', 'day']));
        $keep['date'] = $date;
        $rows = $this->all();
        // ohne Zeitstempel: derselbe Zähler am selben Tag ersetzt (der Ingest macht daraus ohnehin eine Ablesung je Tag)
        if (trim((string)($keep['timestamp'] ?? '')) === '') {
            $key = self::dayKey($keep);
            $rows = array_values(array_filter($rows, fn(array $r): bool => self::dayKey($r['input']) !== $key));
        }
        if (count($rows) >= self::MAX) {
            throw new HttpStatusException(409, 'errors.ingest.heldFull', ['max' => self::MAX], [], 'ingest hold full');
        }
        $rows[] = ['received_at' => date('c'), 'input' => $keep];
        $this->store->write(self::FILE, $rows);
    }

    /** Art, Zähler und Tag eines Stands ohne Zeitstempel (sonst null: Viertelstunden ersetzen sich nicht). */
    private static function dayKey(array $input): ?string
    {
        if (trim((string)(is_scalar($input['timestamp'] ?? null) ? $input['timestamp'] : '')) !== '') return null;
        $s = fn(mixed $v): string => is_scalar($v) ? (string)$v : '';
        return $s($input['utility'] ?? null) . '|' . trim($s($input['meter'] ?? $input['meter_id'] ?? null)) . '|' . $s($input['obis'] ?? null) . '|' . $s($input['date'] ?? null);
    }

    public function clear(): void
    {
        if ($this->store->exists(self::FILE)) $this->store->write(self::FILE, []);
    }

    /** @param list<array<string,mixed>> $rows wie all() (ein zweiter Beispielhaushalt übernimmt sie) */
    public function put(array $rows): void
    {
        $this->store->write(self::FILE, array_values($rows));
    }
}
