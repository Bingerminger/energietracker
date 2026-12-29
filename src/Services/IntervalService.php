<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\LocalizedException;

/**
 * v3.3.0 (F1021) — Werte je Viertelstunde: Verbrauch je Zähler und
 * Börsenpreis, je Kalenderjahr eine Reihe.
 *
 * Ablage (Schema 1.8.0):
 *   intervals.json            Index: {series: [...], samples: {...}}
 *   intervals/<id>.json       {id, kind, year, step, start, values: [...]}
 *
 * Eine Reihe hat für jede Viertelstunde des Jahres einen Platz: Platz i
 * beginnt um start + i × 900 s (UTC). Das Jahr läuft in der Zeitzone der
 * Installation von 1. Januar 00:00 bis 1. Januar 00:00 — so hat ein Jahr
 * 35.040 Plätze, der Tag der Zeitumstellung 92 bzw. 100. Fehlende Werte sind
 * null. Verbrauch in kWh je Viertelstunde, Preise in ct/kWh.
 *
 * Quellen: Zeitreihen aus Portalen (SeriesImportService), Zählerstände mit
 * Zeitstempel aus Home Assistant (addCounterSample) und Börsenpreise von
 * SMARD (MarketPriceService). Ein neuer Wert ersetzt den alten am selben
 * Platz.
 *
 * v3.15.0 (b4c, #88) — Ausnahme Ausweichquelle (Energy-Charts, fillPrices()): Sie füllt nur leere Plätze und hält die
 * gefüllten Tage am Index der Reihe fest (`source_days`, nur wenn es welche gibt). Ersetzt später die erste Quelle alle
 * Plätze eines solchen Tages, fällt der Tag aus der Liste.
 */
final class IntervalService
{
    public const INDEX = 'intervals.json';
    public const DIR = 'intervals';
    public const ID = '/^[a-z0-9][a-z0-9_.-]{1,100}$/';
    public const STEP = 900;
    public const AREA = 'DE-LU';
    /** Längste Lücke zwischen zwei Zählerständen, die noch verteilt wird. */
    public const MAX_SAMPLE_GAP = 6 * 3600;

    public function __construct(private JsonStore $store, private SettingsService $settings) {}

    public function tz(): \DateTimeZone
    {
        return new \DateTimeZone((string)$this->settings->get('timezone', 'Europe/Berlin'));
    }

    /** Beginn eines Jahres (1.1. 00:00 in der Zeitzone der Installation) als UTC-Sekunden. */
    public function yearStart(int $year): int
    {
        return (new \DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year), $this->tz()))->getTimestamp();
    }

    public function slots(int $year): int
    {
        return intdiv($this->yearStart($year + 1) - $this->yearStart($year), self::STEP);
    }

    /** Jahr (Zeitzone der Installation) eines UTC-Zeitpunkts. */
    public function yearOf(int $ts): int
    {
        return (int)(new \DateTimeImmutable('@' . $ts))->setTimezone($this->tz())->format('Y');
    }

    public static function energyId(string $utility, string $meterId, int $year): string
    {
        return strtolower(preg_replace('/[^A-Za-z0-9_.-]/', '-', "e-$utility-$meterId-$year") ?? '');
    }

    public static function priceId(int $year): string
    {
        return 'p-' . strtolower(self::AREA) . '-' . $year;
    }

    /** v3.15.1 (#135) — Schreibgeneration des Speichers: Ein daraus gerechnetes Zwischenergebnis gilt bis zum nächsten Schreiben. */
    public function generation(): int
    {
        return $this->store->generation();
    }

    // ── Lesen ────────────────────────────────────────────────────────────

    /** @return array{series: list<array<string,mixed>>, samples: array<string,mixed>} */
    private function index(): array
    {
        $raw = $this->store->read(self::INDEX, []);
        $series = is_array($raw['series'] ?? null) ? array_values(array_filter($raw['series'], 'is_array')) : [];
        $samples = is_array($raw['samples'] ?? null) ? $raw['samples'] : [];
        return ['series' => $series, 'samples' => $samples];
    }

    /** @return list<array<string,mixed>> Index der Reihen, nach Art, Zähler und Jahr */
    public function list(): array
    {
        $s = $this->index()['series'];
        usort($s, fn($a, $b) => [$a['kind'] ?? '', $a['meter_id'] ?? '', $a['year'] ?? 0] <=> [$b['kind'] ?? '', $b['meter_id'] ?? '', $b['year'] ?? 0]);
        return $s;
    }

    /** Steht die Reihe im Index? Nur dann gilt ihre Datei. */
    private function known(string $id): bool
    {
        if (!preg_match(self::ID, $id)) return false;
        foreach ($this->index()['series'] as $e) if (($e['id'] ?? null) === $id) return true;
        return false;
    }

    /** @return list<?float>|null Werte einer Reihe (null, wenn es sie nicht gibt) */
    public function values(string $id): ?array
    {
        if (!$this->known($id) || !$this->store->exists(self::DIR . "/$id.json")) return null;
        $d = $this->store->read(self::DIR . "/$id.json", []);
        // JSON macht aus 10.0 eine 10 — einheitlich float (oder null)
        return is_array($d['values'] ?? null) ? array_map(fn($v) => $v === null ? null : (float)$v, array_values($d['values'])) : null;
    }

    /** @return list<?float>|null */
    public function energy(string $utility, string $meterId, int $year): ?array
    {
        return $this->values(self::energyId($utility, $meterId, $year));
    }

    /** @return list<?float>|null */
    public function prices(int $year): ?array
    {
        return $this->values(self::priceId($year));
    }

    /** Ganze Reihe (für das Backup). @return array<string,mixed>|null */
    public function series(string $id): ?array
    {
        if (!$this->known($id) || !$this->store->exists(self::DIR . "/$id.json")) return null;
        $d = $this->store->read(self::DIR . "/$id.json", []);
        return is_array($d) ? $d : null;
    }

    /** v3.15.1 (#160) — ein einzelner Platz einer Reihe, ohne die Reihe umzuwandeln. */
    private function valueAt(string $id, int $i): ?float
    {
        if (!$this->known($id) || !$this->store->exists(self::DIR . "/$id.json")) return null;
        $v = $this->store->read(self::DIR . "/$id.json", [])['values'][$i] ?? null;
        return $v === null ? null : (float)$v;
    }

    /**
     * v3.15.1 (#160) — die zuletzt geschriebene Reihe mit der Zahl ihrer Werte, dem ersten und dem letzten belegten Platz.
     * Ein Stapel aus Home Assistant schreibt hunderte Stände nacheinander in dieselbe Reihe: Ohne sie ging die App je Stand
     * mehrfach durch alle 35.040 Plätze. Gilt nur, solange der Store genau diese Werte liefert.
     *
     * @var array{id:string, values:list<?float>, filled:int, first:?int, last:?int}|null
     */
    private ?array $open = null;

    /** v3.15.1 (#160) — wie oft eine ganze Reihe durchgesehen wurde, für Tests des Aufwands (wie JsonStore::diskWrites) */
    private int $scans = 0;

    public function scans(): int
    {
        return $this->scans;
    }

    /** Reihe zum Schreiben öffnen (leer, wenn es sie noch nicht gibt). @return array{id:string, values:list<?float>, filled:int, first:?int, last:?int} */
    private function openSeries(string $id, int $year): array
    {
        if ($this->open !== null && $this->open['id'] === $id && $this->known($id) && $this->store->exists(self::DIR . "/$id.json")
            && ($this->store->read(self::DIR . "/$id.json", [])['values'] ?? null) === $this->open['values']) return $this->open;
        $this->scans++;
        $values = $this->values($id) ?? array_fill(0, $this->slots($year), null);
        $filled = array_keys(array_filter($values, fn($v) => $v !== null));
        return ['id' => $id, 'values' => $values, 'filled' => count($filled),
            'first' => $filled ? (int)$filled[0] : null, 'last' => $filled ? (int)end($filled) : null];
    }

    // ── Schreiben ────────────────────────────────────────────────────────

    /**
     * Verbrauch je Viertelstunde übernehmen. Schlüssel: UTC-Beginn der
     * Viertelstunde (auf 900 s gerundet). Ersetzt vorhandene Werte.
     *
     * @param array<int,float> $slots
     * @return array{series: int, slots: int}
     */
    public function mergeEnergy(string $utility, string $meterId, array $slots, string $source): array
    {
        if (!Utilities::exists($utility)) throw new LocalizedException('errors.common.unknownUtility', ['utility' => $utility], 'interval utility');
        return $this->merge($slots, fn(int $y) => [
            'id' => self::energyId($utility, $meterId, $y), 'kind' => 'energy', 'utility' => $utility,
            'meter_id' => $meterId, 'unit' => 'kWh', 'year' => $y,
        ], $source, 4);
    }

    /**
     * Börsenpreise je Viertelstunde (ct/kWh) übernehmen.
     *
     * @param array<int,float> $slots
     * @return array{series: int, slots: int}
     */
    public function mergePrices(array $slots, string $source): array
    {
        return $this->merge($slots, self::priceMeta(...), $source, 3);
    }

    /**
     * v3.15.0 (b4c, #88) — Börsenpreise einer Ausweichquelle: nur leere Plätze füllen, vorhandene Werte bleiben. Die Tage mit
     * mindestens einem gefüllten Platz stehen am Index der Reihe unter `source_days[$source]`; `source` einer vorhandenen Reihe
     * bleibt (eine neue Reihe bekommt `$source`).
     *
     * @param array<int,float> $slots
     * @return array{series: int, slots: int}
     */
    public function fillPrices(array $slots, string $source): array
    {
        return $this->merge($slots, self::priceMeta(...), $source, 3, true);
    }

    /** @return array<string,mixed> Kopf der Preisreihe eines Jahres */
    private static function priceMeta(int $y): array
    {
        return ['id' => self::priceId($y), 'kind' => 'price', 'area' => self::AREA, 'unit' => 'ct/kWh', 'year' => $y];
    }

    /**
     * v3.15.0 (b4c, #88) — Herkunft je Tag der Preisreihe eines Jahres: {Quelle: [JJJJ-MM-TT, …]}, leer, wenn alle Werte von der
     * Quelle der Reihe stammen (`source`).
     *
     * @return array<string,list<string>>
     */
    public function priceSourceDays(int $year): array
    {
        foreach ($this->index()['series'] as $e) {
            if (($e['id'] ?? null) === self::priceId($year)) return is_array($e['source_days'] ?? null) ? $e['source_days'] : [];
        }
        return [];
    }

    /**
     * @param array<int,float> $slots
     * @param callable(int): array<string,mixed> $meta
     * @param bool $onlyGaps v3.15.0 (b4c) — nur leere Plätze schreiben (Ausweichquelle)
     * @return array{series: int, slots: int}
     */
    private function merge(array $slots, callable $meta, string $source, int $decimals, bool $onlyGaps = false): array
    {
        $byYear = [];
        foreach ($slots as $ts => $v) {
            if (!is_numeric($v)) continue;
            $ts = intdiv((int)$ts, self::STEP) * self::STEP;
            $byYear[$this->yearOf($ts)][$ts] = (float)$v;
        }
        if ($byYear === []) return ['series' => 0, 'slots' => 0];
        // v3.4.0 (N1020) — Sperre vor dem Lesen-Ändern-Schreiben (beim SMARD-Abruf erst nach dem Abruf)
        $this->store->lock();
        $idx = $this->index();
        $total = 0; $series = 0;
        foreach ($byYear as $year => $vals) {
            $m = $meta((int)$year);
            $open = $this->openSeries($m['id'], (int)$year);
            $this->open = null;   // sonst hielte sie die Werte fest, und jede Änderung kopierte sie
            $slotCount = count($open['values']);
            $start = $this->yearStart((int)$year);
            $written = [];   // v3.15.0 (b4c) — geschriebene Plätze, für die Herkunft je Tag
            foreach ($vals as $ts => $v) {
                $i = intdiv($ts - $start, self::STEP);
                if ($i < 0 || $i >= $slotCount) continue;
                if ($onlyGaps && $open['values'][$i] !== null) continue;   // v3.15.0 (b4c) — Ausweichquelle: Vorhandenes bleibt
                if ($open['values'][$i] === null) $open['filled']++;
                $open['first'] = min($i, $open['first'] ?? $i);
                $open['last'] = max($i, $open['last'] ?? $i);
                $open['values'][$i] = round($v, $decimals);
                $written[$i] = true;
                $total++;
            }
            if ($onlyGaps && $written === []) continue;   // nichts zu füllen: Reihe und Index bleiben, wie sie sind
            $this->write($idx, $m, $open, $source, (int)$year, $written, $onlyGaps);
            $this->open = $open;
            $series++;
        }
        if ($series > 0 || !$onlyGaps) $this->store->write(self::INDEX, $idx);
        return ['series' => $onlyGaps ? $series : count($byYear), 'slots' => $total];
    }

    /**
     * Reihe schreiben und ihren Indexeintrag nachführen.
     *
     * @param array{values:list<?float>, filled:int, first:?int, last:?int} $open v3.15.1 (#160) — openSeries() mit den neuen Werten
     * @param array<int,true> $written v3.15.0 (b4c) — die in diesem Schritt geschriebenen Plätze
     */
    private function write(array &$idx, array $meta, array $open, string $source, int $year, array $written = [], bool $onlyGaps = false): void
    {
        $start = $this->yearStart($year);
        $this->store->write(self::DIR . '/' . $meta['id'] . '.json', [
            'id' => $meta['id'], 'kind' => $meta['kind'], 'year' => $year, 'step' => self::STEP,
            'start' => (new \DateTimeImmutable('@' . $start))->setTimezone($this->tz())->format('c'),
            'values' => $open['values'],
        ]);
        $old = null;
        foreach ($idx['series'] as $e) if (($e['id'] ?? null) === $meta['id']) { $old = $e; break; }
        $days = $this->sourceDays($old, $written, $source, $onlyGaps, $year);
        $iso = fn(int $i) => (new \DateTimeImmutable('@' . ($start + $i * self::STEP)))->setTimezone($this->tz())->format('c');
        $entry = $meta + [
            'step' => self::STEP, 'slots' => count($open['values']), 'filled' => $open['filled'],
            'from' => $open['first'] !== null ? $iso($open['first']) : null, 'to' => $open['last'] !== null ? $iso($open['last'] + 1) : null,
            // v3.15.0 (b4c) — die Ausweichquelle ändert die Quelle einer vorhandenen Reihe nicht
            'source' => $onlyGaps && is_string($old['source'] ?? null) ? $old['source'] : $source, 'updated_at' => date('c'),
        ] + ($days !== [] ? ['source_days' => $days] : []);   // v3.15.0 (b4c, #88, additiv, nur wenn gesetzt)
        $found = false;
        foreach ($idx['series'] as $k => $e) {
            if (($e['id'] ?? null) === $meta['id']) { $idx['series'][$k] = $entry; $found = true; }
        }
        if (!$found) $idx['series'][] = $entry;
    }

    /**
     * v3.15.0 (b4c, #88) — `source_days` nach einem Schreiben: Füllen (`$onlyGaps`) trägt jeden Tag mit mindestens einem
     * geschriebenen Platz unter `$source` ein; Ersetzen nimmt bei den anderen Quellen jeden Tag heraus, dessen Plätze es alle neu
     * geschrieben hat (ein Tag hat 96 Plätze, am Tag der Zeitumstellung 92 bzw. 100).
     *
     * @param array<string,mixed>|null $old Indexeintrag vor dem Schreiben
     * @param array<int,true> $written
     * @return array<string,list<string>>
     */
    private function sourceDays(?array $old, array $written, string $source, bool $onlyGaps, int $year): array
    {
        $sd = is_array($old['source_days'] ?? null) ? $old['source_days'] : [];
        if ($written === [] || (!$onlyGaps && $sd === [])) return $sd;
        $start = $this->yearStart($year);
        $tz = $this->tz();
        $perDay = [];
        foreach ($written as $i => $_) {
            $day = (new \DateTimeImmutable('@' . ($start + $i * self::STEP)))->setTimezone($tz)->format('Y-m-d');
            $perDay[$day] = ($perDay[$day] ?? 0) + 1;
        }
        if ($onlyGaps) {
            $days = array_values(array_unique(array_merge(array_map('strval', (array)($sd[$source] ?? [])), array_keys($perDay))));
            sort($days);
            $sd[$source] = $days;
            ksort($sd);
            return $sd;
        }
        foreach ($sd as $src => $days) {
            if ($src === $source) continue;
            $keep = array_values(array_filter(array_map('strval', (array)$days), fn(string $d) => ($perDay[$d] ?? 0) < $this->daySlots($d)));
            if ($keep === []) unset($sd[$src]); else $sd[$src] = $keep;
        }
        return $sd;
    }

    /** v3.15.0 (b4c) — Plätze eines Tages (Ortszeit der Installation): 96, am Tag der Zeitumstellung 92 bzw. 100. */
    private function daySlots(string $day): int
    {
        $a = new \DateTimeImmutable("$day 00:00:00", $this->tz());
        return intdiv($a->modify('+1 day')->getTimestamp() - $a->getTimestamp(), self::STEP);
    }

    /**
     * Zählerstand mit Zeitstempel (Home Assistant): Die Differenz zum
     * vorigen Stand verteilt sich nach Zeitanteil auf die Viertelstunden
     * dazwischen. Gleicher oder älterer Zeitpunkt, ein Rückgang oder eine
     * Lücke über sechs Stunden verteilen nichts (der neue Stand gilt dann als
     * Anfang).
     *
     * v3.14.0 — mit dem Gerät des Stands (`$deviceId`, gespeichert als
     * `device_id`): Nach einem Zählertausch ist der neue Stand ein neuer Anfang,
     * auch wenn er höher ist als der letzte des alten Geräts. Ein Stand unter
     * Verdacht kommt gar nicht hierher (IngestService); er wird nie Stützwert.
     *
     * @return int Zahl der berührten Viertelstunden
     */
    public function addCounterSample(string $utility, string $meterId, int $ts, float $counter, ?string $deviceId = null): int
    {
        $idx = $this->index();
        $key = "$utility/$meterId";
        $prev = $idx['samples'][$key] ?? null;
        $idx['samples'][$key] = ['ts' => $ts, 'counter' => $counter] + ($deviceId !== null ? ['device_id' => $deviceId] : []);
        if (!is_array($prev) || !isset($prev['ts'], $prev['counter'])) {
            $this->store->write(self::INDEX, $idx);
            return 0;
        }
        $t0 = (int)$prev['ts'];
        $delta = $counter - (float)$prev['counter'];
        if ($ts <= $t0) return 0;                       // doppelt oder zu spät: nichts ändern
        $this->store->write(self::INDEX, $idx);
        if ($deviceId !== null && is_string($prev['device_id'] ?? null) && $prev['device_id'] !== $deviceId) return 0;   // anderes Gerät: neuer Anfang
        if ($delta < 0 || $ts - $t0 > self::MAX_SAMPLE_GAP) return 0;
        $slots = [];
        $first = intdiv($t0, self::STEP) * self::STEP;
        for ($s = $first; $s < $ts; $s += self::STEP) {
            $overlap = min($ts, $s + self::STEP) - max($t0, $s);
            if ($overlap > 0) $slots[$s] = $delta * $overlap / ($ts - $t0);
        }
        // Lag der vorige Stand mitten in einer Viertelstunde, hat sie schon
        // ihren ersten Teil — dazu addieren statt ersetzen
        if ($t0 > $first && isset($slots[$first])) {
            $y = $this->yearOf($first);
            $old = $this->valueAt(self::energyId($utility, $meterId, $y), intdiv($first - $this->yearStart($y), self::STEP));
            if ($old !== null) $slots[$first] += (float)$old;
        }
        $this->mergeEnergy($utility, $meterId, $slots, 'ingest');
        return count($slots);
    }

    /**
     * v3.14.0 — Stützwert eines Zählers: der letzte Stand mit Zeitstempel, den addCounterSample angenommen hat
     * ({ts, counter, device_id?}), sonst null. IngestService vergleicht einen neuen Stand auch mit ihm.
     *
     * @return array{ts:int, counter:float, device_id?:string}|null
     */
    public function sample(string $utility, string $meterId): ?array
    {
        $s = $this->index()['samples']["$utility/$meterId"] ?? null;
        if (!is_array($s) || !is_numeric($s['ts'] ?? null) || !is_numeric($s['counter'] ?? null)) return null;
        return ['ts' => (int)$s['ts'], 'counter' => (float)$s['counter']] + (is_string($s['device_id'] ?? null) ? ['device_id' => $s['device_id']] : []);
    }

    public function delete(string $id): void
    {
        $idx = $this->index();
        $before = count($idx['series']);
        $idx['series'] = array_values(array_filter($idx['series'], fn($e) => ($e['id'] ?? null) !== $id));
        if (count($idx['series']) === $before) throw new LocalizedException('errors.intervals.notFound', ['id' => $id], "interval $id");
        $this->store->write(self::INDEX, $idx);
        $this->store->delete(self::DIR . "/$id.json");
    }

    // ── Zeit ────────────────────────────────────────────────────────────

    /**
     * Ortszeit je Platz eines Jahres: Monat (1–12), Quartal (1–4) und Minute
     * des Tages (0–1439). Rechnet mit den Übergängen der Zeitzone, nicht je
     * Platz mit DateTime.
     *
     * v3.6.0 — additiv `day` (Tag des Jahres ab 0, Ortszeit) und `weekday`
     * (1 = Montag … 7 = Sonntag, ISO 8601) für Wochenraster und Tagesfenster
     * der Flexibilität (FlexibilityInsightService).
     *
     * @return array{month: list<int>, minute: list<int>, day: list<int>, weekday: list<int>}
     */
    public function localClock(int $year): array
    {
        $tz = $this->tz();
        $start = $this->yearStart($year);
        $n = $this->slots($year);
        $end = $start + $n * self::STEP;
        $transitions = $tz->getTransitions($start - 86400, $end) ?: [];
        $offsetAt = function (int $ts) use ($transitions): int {
            $off = 0;
            foreach ($transitions as $t) { if ($t['ts'] <= $ts) $off = (int)$t['offset']; else break; }
            return $off;
        };
        $month = []; $minute = []; $day = []; $weekday = [];
        $nextChange = PHP_INT_MAX; $off = $offsetAt($start);
        foreach ($transitions as $t) { if ($t['ts'] > $start) { $nextChange = $t['ts']; break; } }
        $firstDay = intdiv($start + $off, 86400);
        for ($i = 0; $i < $n; $i++) {
            $ts = $start + $i * self::STEP;
            if ($ts >= $nextChange) {
                $off = $offsetAt($ts);
                $nextChange = PHP_INT_MAX;
                foreach ($transitions as $t) { if ($t['ts'] > $ts) { $nextChange = $t['ts']; break; } }
            }
            $local = $ts + $off;
            $month[$i] = (int)gmdate('n', $local);
            $minute[$i] = intdiv($local % 86400, 60);
            $d = intdiv($local, 86400);
            $day[$i] = $d - $firstDay;
            // 1. Januar 1970 war ein Donnerstag (ISO 4)
            $weekday[$i] = ($d + 3) % 7 + 1;
        }
        return ['month' => $month, 'minute' => $minute, 'day' => $day, 'weekday' => $weekday];
    }
}
