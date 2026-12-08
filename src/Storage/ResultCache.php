<?php
declare(strict_types=1);

namespace Energietracker\Storage;

/**
 * v3.14.0 (N1006, Paket B1) — Rechenergebnisse über Anfragen merken, als JSON-Dateien in `data/cache/`.
 *
 * Bis v3.13 rechnete jede Anfrage die Monatswerte aller Zähler neu (ConsumptionService::forMeter): Übersicht,
 * Termine, Einordnung und PV sind getrennte Anfragen, Home Assistant fragt alle paar Minuten. Ein Eintrag gilt nur,
 * solange sich nichts geändert hat, was in die Rechnung eingeht:
 *
 * - **Daten:** eine Signatur aus `stat` (Inode, Größe, mtime, ctime) aller JSON-Dateien im Datenordner und eine Ebene
 *   darunter, außer den Ordnern in NOT_INPUT. Jedes Schreiben der App (tmp + rename) gibt eine neue Inode und eine neue
 *   ctime; so fallen auch fremde Schreiber auf (eine Kopie auf dem NAS, eine Rücksicherung von Hand). Die Signatur
 *   entsteht beim Anlegen, also bevor die Anfrage eine Datei liest, und noch einmal vor dem Speichern: Gespeichert wird
 *   nur, wenn beide gleich sind.
 * - **Dieselbe Sekunde:** `stat` nennt in PHP ganze Sekunden. Wer in derselben Sekunde dieselbe Größe in dieselbe Datei
 *   schreibt, hinterlässt dieselbe Signatur. Darum wird nur gespeichert, wenn jede Datei der Signatur (und des Codes)
 *   mindestens SETTLE_SECONDS vor dem Beginn der Anfrage zuletzt geändert wurde: Jede spätere Änderung trägt dann eine
 *   jüngere ctime (die ctime setzt das System, kein Programm kann sie zurückdrehen). Nach einer Änderung rechnet die
 *   App also ein paar Sekunden lang ohne zu merken.
 * - **Code:** `stat` aller PHP-Dateien unter `src/`, der Kataloge und von `VERSION`, dazu die PHP-Version. Zwischen zwei
 *   Releases (Arbeitsstände, Dev-Server) bleibt `VERSION` gleich, der Code nicht.
 * - Den Rest des Schlüssels (Zähler, Stichtag, Sprache, …) gibt der Aufrufer; er steht vollständig im Eintrag und wird
 *   beim Lesen verglichen.
 *
 * Nur ein Zwischenspeicher: nicht im Backup, darf jederzeit gelöscht werden, Fehler bleiben still (ein nicht
 * beschreibbarer Ordner heißt rechnen wie bisher). Geschrieben über tmp + rename, nicht über JsonStore::write (das holt
 * die Schreibsperre und zählt die Schreibgeneration hoch). Gelesen roh, nicht über JsonStore::read (das legte für einen
 * kaputten Eintrag eine Quarantäne-Kopie an und antwortete 503). Keine PHP-Dateien: Im Image gilt
 * `opcache.validate_timestamps=0`. Abschalten mit `ET_CACHE=off`.
 */
final class ResultCache
{
    /** Ordner unter dem Datenverzeichnis */
    public const DIR = 'cache';
    /** Umgebungsvariable des Schalters */
    public const ENV = 'ET_CACHE';
    /** Werte von ET_CACHE, die abschalten: dieselben wie bei den anderen Schaltern (ET_MCP, ET_WEATHER) */
    public const ENV_OFF = \Energietracker\Services\Mcp\Config::ENV_OFF;
    /** Ordner unter `data/`, deren Dateien in keine gemerkte Rechnung eingehen (Viertelstunden liest sie nicht) */
    public const NOT_INPUT = ['cache', 'intervals', 'attachments', 'logs'];
    /**
     * v3.14.0 — Dateien im Datenordner, die in keine gemerkte Rechnung eingehen: der Zeitpunkt, zu dem Home Assistant zuletzt
     * gelesen hat (höchstens stündlich geschrieben, gerade vor einer Zusammenfassung). Als Eingabe nähme er der Abfrage von
     * Home Assistant einmal je Stunde den Zwischenspeicher und die Kennung (ETag).
     */
    public const NOT_INPUT_FILES = [\Energietracker\Services\HomeAssistant\ReadMarker::FILE];
    /**
     * So viele Sekunden vor dem Beginn der Anfrage muss jede Eingabe zuletzt geändert sein, bevor ein Ergebnis gemerkt
     * wird: eine Sekunde für die ganzen Sekunden von `stat`, eine als Rand für die grobe Uhr der Dateisysteme.
     */
    public const SETTLE_SECONDS = 2.0;
    /** Größe des Ordners; beim Speichern werden die ältesten Einträge geräumt */
    public const MAX_BYTES = 256 * 1048576;
    /** größter einzelner Eintrag */
    public const MAX_ENTRY_BYTES = 32 * 1048576;
    /** Form der Einträge; eine neue Form macht alle alten ungültig */
    private const FORMAT = 1;
    /** Name eines Eintrags: r<Form>-<Stand>-<Schlüssel>.json; der Stand (Daten, Code, Tag) räumt alte Einträge */
    private const ENTRY = '/^r(\d+)-([0-9a-f]{12})-[0-9a-f]{40}\.json$/';

    /** @var \Closure():float */
    private \Closure $clock;
    /** Beginn der Anfrage (Uhr) */
    private float $startedAt;
    /** Signatur der Daten beim Anlegen (vor jedem Lesen), null: nicht nutzbar (aus, Fehler, eben geändert) */
    private ?string $dataSignature = null;
    /** jüngste Änderung der Daten (Sekunden) */
    private int $dataNewest = 0;
    /** Stand dieser Anfrage (Form, PHP, Code, Daten, Tag); einmal gebildet, false: nicht nutzbar */
    private string|false|null $context = null;
    /** @var array{hits:int,misses:int,stored:int,skipped:int} */
    private array $stats = ['hits' => 0, 'misses' => 0, 'stored' => 0, 'skipped' => 0];

    /** Größe des Ordners (MAX_BYTES; kleiner nur in Tests) */
    private int $maxBytes;

    /**
     * @param string $codeRoot Wurzel der App (mit src/, public/locales/, VERSION)
     * @param (\Closure():float)|null $clock nur für Tests: die Uhr (Sekunden), sonst microtime(true)
     * @param int|null $maxBytes nur für Tests: Größe des Ordners, sonst MAX_BYTES
     */
    public function __construct(private JsonStore $store, private string $codeRoot, ?\Closure $clock = null, ?int $maxBytes = null)
    {
        $this->maxBytes = $maxBytes ?? self::MAX_BYTES;
        $this->clock = $clock ?? static fn(): float => microtime(true);
        $this->startedAt = ($this->clock)();
        if (self::off()) return;
        [$sig, $newest] = $this->dataSignature() ?? [null, 0];
        $this->dataSignature = $sig;
        $this->dataNewest = $newest;
    }

    /** Schaltet ET_CACHE den Cache ab? Die eine Stelle, die die Variable liest. */
    public static function off(): bool
    {
        return in_array(strtolower(trim((string)getenv(self::ENV))), self::ENV_OFF, true);
    }

    /**
     * v3.14.0 — Der Stand dieser Anfrage als kurze Kennung (Form, PHP, Code, Daten, Tag, Zeitzone) oder null, wenn er gerade
     * nicht gilt (abgeschaltet, Datenordner nicht lesbar, eine Eingabe oder der Code eben geändert). Für Antworten, die der
     * Browser vor jeder Anzeige nachfragt (ETag von GET /api/summary): Was einen Eintrag ungültig macht, ändert auch sie.
     */
    public function stand(): ?string
    {
        $ctx = $this->context();
        return $ctx === null ? null : substr(hash('sha256', $ctx), 0, 32);
    }

    /** Absoluter Pfad des Ordners. */
    public function dir(): string
    {
        return $this->store->rootDir() . '/' . self::DIR;
    }

    /**
     * Ein gemerktes Ergebnis zum Schlüssel, sonst null (auch wenn der Cache gerade nicht nutzbar ist).
     *
     * @return array<string,mixed>|null
     */
    public function load(string $key): ?array
    {
        $ctx = $this->context();
        if ($ctx === null) return null;
        $raw = @file_get_contents($this->entryPath($ctx, $key));
        if (!is_string($raw) || $raw === '') { $this->stats['misses']++; return null; }
        try {
            $e = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->stats['misses']++;
            return null;
        }
        if (!is_array($e) || ($e['key'] ?? null) !== $ctx . "\n" . $key || !is_array($e['value'] ?? null)) {
            $this->stats['misses']++;
            return null;
        }
        $this->stats['hits']++;
        return $e['value'];
    }

    /**
     * Ein Ergebnis merken, wenn sich seit dem Beginn der Anfrage nichts geändert hat (Signatur gleich) und alle
     * Eingaben alt genug sind. Still: Jeder Fehler heißt nicht merken.
     *
     * @param array<string,mixed> $value nur Felder, die JSON unverändert zurückgibt (Zahlen, Texte, Listen)
     */
    public function save(string $key, array $value): void
    {
        $ctx = $this->context();
        if ($ctx === null) return;
        // die Signatur noch einmal: Hat ein fremder Schreiber während der Rechnung etwas geändert, gilt das Ergebnis nicht
        if (($this->dataSignature()[0] ?? null) !== $this->dataSignature) { $this->stats['skipped']++; return; }
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');   // Kommazahlen genau so zurück, wie sie gerechnet wurden
        try {
            $json = json_encode(['key' => $ctx . "\n" . $key, 'value' => $value],
                JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->stats['skipped']++;
            return;
        } finally {
            ini_set('serialize_precision', $precision === false ? '-1' : $precision);
        }
        if (strlen($json) > self::MAX_ENTRY_BYTES) { $this->stats['skipped']++; return; }
        $dir = $this->dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755) && !is_dir($dir)) return;
        $this->prune($ctx, strlen($json));
        $path = $this->entryPath($ctx, $key);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json) !== strlen($json) || !@rename($tmp, $path)) {
            @unlink($tmp);
            return;
        }
        $this->stats['stored']++;
    }

    /**
     * Eine Liste von Datensätzen kompakt für einen Eintrag: je Form (dieselben Schlüssel in derselben Reihenfolge) die
     * Schlüssel einmal, je Datensatz nur die Werte. JSON gäbe beim Lesen jedem Datensatz eigene Texte für seine
     * Schlüssel; gerechnete Zeilen teilen sie. Bei zehn Jahren Tageswerten lag die Spitze eines Treffers sonst rund 1 MB
     * über der Rechnung. Keine Liste von Datensätzen: unverändert (`plain`).
     *
     * @return array{forms:list<list<array-key>>,rows:list<array{0:int,1:list<mixed>}>}|array{plain:array}
     */
    public static function packRows(array $rows): array
    {
        if (!array_is_list($rows)) return ['plain' => $rows];
        $forms = [];
        $index = [];
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r)) return ['plain' => $rows];
            $keys = array_keys($r);
            $sig = serialize($keys);
            if (!isset($index[$sig])) { $index[$sig] = count($forms); $forms[] = $keys; }
            $out[] = [$index[$sig], array_values($r)];
        }
        return ['forms' => $forms, 'rows' => $out];
    }

    /**
     * Gegenstück zu packRows(): die Datensätze in ihrer Form; die Schlüssel einer Form teilen sich alle (array_combine).
     * Null bei einer anderen Form des Eintrags.
     *
     * @param array<string,mixed> $packed
     */
    public static function unpackRows(array $packed): ?array
    {
        if (array_key_exists('plain', $packed)) return is_array($packed['plain']) ? $packed['plain'] : null;
        $forms = $packed['forms'] ?? null;
        $rows = $packed['rows'] ?? null;
        if (!is_array($forms) || !is_array($rows)) return null;
        $out = [];
        foreach ($rows as $r) {
            $keys = is_array($r) && is_int($r[0] ?? null) ? ($forms[$r[0]] ?? null) : null;
            if (!is_array($keys) || !is_array($r[1] ?? null) || count($keys) !== count($r[1])) return null;
            $out[] = array_combine($keys, $r[1]);
        }
        return $out;
    }

    /**
     * Treffer, Fehlgriffe, gespeicherte und übersprungene Einträge dieser Anfrage (Protokoll auf Stufe debug).
     *
     * @return array{hits:int,misses:int,stored:int,skipped:int,usable:bool}
     */
    public function stats(): array
    {
        // ohne Gebrauch nicht erst bilden (das Protokoll fragt am Ende jeder Anfrage, auch nach /api/health)
        return $this->stats + ['usable' => is_string($this->context)];
    }

    /**
     * Der Stand dieser Anfrage oder null, wenn der Cache gerade nicht gilt: abgeschaltet, Datenordner nicht lesbar,
     * eine Eingabe oder der Code eben geändert (SETTLE_SECONDS).
     */
    private function context(): ?string
    {
        if ($this->context === null) {
            $this->context = false;
            if ($this->dataSignature !== null) {
                $code = $this->codeSignature();
                $limit = $this->startedAt - self::SETTLE_SECONDS;
                if ($code !== null && max($this->dataNewest, $code[1]) < $limit) {
                    $this->context = implode('|', ['r' . self::FORMAT, PHP_VERSION, $code[0], $this->dataSignature,
                        date('Y-m-d'), date_default_timezone_get()]);
                }
            }
        }
        return $this->context === false ? null : $this->context;
    }

    private function entryPath(string $ctx, string $key): string
    {
        return $this->dir() . '/r' . self::FORMAT . '-' . substr(hash('sha256', $ctx), 0, 12) . '-' . sha1($ctx . "\n" . $key) . '.json';
    }

    /**
     * Einträge eines anderen Stands löschen (sie gelten nie wieder) und, wenn der Ordner sonst zu groß würde, die ältesten.
     */
    private function prune(string $ctx, int $incoming): void
    {
        $own = substr(hash('sha256', $ctx), 0, 12);
        $keep = [];
        $total = $incoming;
        foreach (@scandir($this->dir()) ?: [] as $name) {
            if (!preg_match(self::ENTRY, $name, $m)) continue;
            $path = $this->dir() . '/' . $name;
            if ((int)$m[1] !== self::FORMAT || $m[2] !== $own) { @unlink($path); continue; }
            $st = @stat($path);
            if ($st === false) continue;
            $keep[] = [$st['mtime'], $st['size'], $path];
            $total += $st['size'];
        }
        if ($total <= $this->maxBytes) return;
        usort($keep, fn($a, $b) => $a[0] <=> $b[0]);
        foreach ($keep as [, $size, $path]) {
            if ($total <= $this->maxBytes) break;
            if (@unlink($path)) $total -= $size;
        }
    }

    /**
     * Signatur der Eingaben: jede JSON-Datei im Datenordner und eine Ebene darunter (außer NOT_INPUT) mit Inode, Größe,
     * mtime und ctime; dazu die jüngste Änderung. Null, wenn sich der Ordner nicht lesen lässt.
     *
     * @return array{0:string,1:int}|null
     */
    private function dataSignature(): ?array
    {
        clearstatcache();
        $root = $this->store->rootDir();
        $parts = [];
        $newest = 0;
        $top = @scandir($root);
        if ($top === false) return null;
        foreach ($top as $name) {
            if ($name === '.' || $name === '..') continue;
            $st = @stat("$root/$name");
            if ($st === false) continue;   // eben gelöscht: fehlt in der Liste, die Signatur ist eine andere
            if (($st['mode'] & 0170000) === 0040000) {
                if (in_array($name, self::NOT_INPUT, true)) continue;
                $sub = @scandir("$root/$name");
                if ($sub === false) return null;
                foreach ($sub as $file) {
                    if (!str_ends_with($file, '.json')) continue;
                    $fs = @stat("$root/$name/$file");
                    if ($fs === false || ($fs['mode'] & 0170000) !== 0100000) continue;
                    $parts[] = "$name/$file:{$fs['ino']}:{$fs['size']}:{$fs['mtime']}:{$fs['ctime']}";
                    $newest = max($newest, $fs['mtime'], $fs['ctime']);
                }
                continue;
            }
            if (!str_ends_with($name, '.json') || ($st['mode'] & 0170000) !== 0100000) continue;
            if (in_array($name, self::NOT_INPUT_FILES, true)) continue;   // v3.14.0 — keine Eingabe einer Rechnung
            $parts[] = "$name:{$st['ino']}:{$st['size']}:{$st['mtime']}:{$st['ctime']}";
            $newest = max($newest, $st['mtime'], $st['ctime']);
        }
        sort($parts);
        return [hash('sha256', implode("\n", $parts)), $newest];
    }

    /**
     * Stand des Codes: jede PHP-Datei unter src/, die Kataloge und VERSION (stat wie bei den Daten).
     *
     * @return array{0:string,1:int}|null
     */
    private function codeSignature(): ?array
    {
        $root = rtrim($this->codeRoot, '/');
        $parts = [];
        $newest = 0;
        $add = function (string $path) use (&$parts, &$newest, $root): void {
            $st = @stat($path);
            if ($st === false) return;
            $parts[] = substr($path, strlen($root)) . ":{$st['ino']}:{$st['size']}:{$st['mtime']}:{$st['ctime']}";
            $newest = max($newest, $st['mtime'], $st['ctime']);
        };
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/src", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) $add($f->getPathname());
        } catch (\Throwable) {
            return null;
        }
        foreach (glob("$root/public/locales/*.json") ?: [] as $f) $add($f);
        $add("$root/VERSION");
        if ($parts === []) return null;
        sort($parts);
        return [hash('sha256', implode("\n", $parts)), $newest];
    }
}
