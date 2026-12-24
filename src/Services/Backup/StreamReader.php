<?php
declare(strict_types=1);

namespace Energietracker\Services\Backup;

/**
 * v3.15.0 (Paket res) — liest eine Sicherung (Format 3.0) aus einem Strom, ohne die Belege in den Speicher zu holen.
 *
 * Bis v3.14 las die App die ganze Datei als Text, dekodierte sie mit json_decode und jeden Beleg noch einmal mit
 * base64_decode: rund das Zweieinhalbfache der Sicherung im Speicher (gemessen 692 MB für 280 MB). Mit vielen PDFs ließ
 * sich eine Sicherung auf derselben Installation nicht mehr einspielen.
 *
 * Jetzt in Stücken zu 1 MiB: Alles außer den Texten unter `attachment_files` (oberste Ebene oder in der Hülle
 * `{success, data}` von `GET /api/backup/export`) geht wie bisher durch json_decode, dieselbe Grammatik, dieselbe Tiefe.
 * Jeder Beleg wird beim Lesen dekodiert (Base64Stream) und nur gemessen: Prüfsumme, Größe, erste Bytes, Stelle im Strom
 * (FileEntry). Im Dokument steht an seiner Stelle der FileEntry. Wie json_decode gilt bei doppelten Schlüsseln der
 * letzte. Durchgang 2 (entryAt) liest einen Beleg von seiner Stelle noch einmal, erst wenn alles geprüft ist.
 *
 * Abweichung von json_decode, beide abgewiesen: Ein Beleg mit Zeichen über ASCII (gültiges JSON, nie base64) ist ein
 * ungültiger Beleg (Fund `sha256:<id>`), kein kaputtes JSON.
 */
final class StreamReader
{
    public const CHUNK = 1048576;
    /** wie json_decode (Vorgabe 512 Ebenen) */
    private const MAX_DEPTH = 512;
    /** in einem gemessenen Beleg höchstens so viel Text sammeln, bevor er weitergeht */
    private const EMIT = 262144;
    private const CONTROL = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0a\x0b\x0c\x0d\x0e\x0f"
        . "\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1a\x1b\x1c\x1d\x1e\x1f";
    private const ESCAPES = ['"' => '"', '\\' => '\\', '/' => '/', 'b' => "\x08", 'f' => "\x0c", 'n' => "\n", 'r' => "\r", 't' => "\t"];
    /** Ein Stück ohne Klammern, ganze Texte eingeschlossen (copyValue): in C statt Zeichen für Zeichen in PHP */
    private const RUN = '/(?:[^"\[\]{}]++|"(?:[^"\\\\]++|\\\\.)*+")++/A';

    private string $buf = '';
    private int $pos = 0;
    /** Stelle des ersten Bytes von $buf im Strom */
    private int $base = 0;
    private int $read = 0;
    private string $skel = '';
    /** @var array<string, array<string, FileEntry>> Behälter (`attachment_files`, `data/attachment_files`) → Kennung → Beleg */
    private array $files = [];

    /** @param resource $in */
    private function __construct(
        private mixed $in,
        private ?int $maxBytes = null,
        private ?\Closure $tooLarge = null,
        private bool $digest = true,
    ) {}

    /**
     * @param resource $in
     * @param int|null $maxBytes höchstens so viele Bytes lesen; darüber wirft `$tooLarge($maxBytes)` (Körper einer Anfrage)
     * @param \Closure(int): \Throwable|null $tooLarge
     * @param bool $digest false: Belege nur überspringen (gebraucht werden nur Töpfe, etwa die Einstellungen eines Snapshots)
     * @return mixed das Dokument wie `json_decode($text, true)`, die Belege als FileEntry; null bei leerem Strom
     * @throws SyntaxException kein gültiges JSON
     */
    public static function read(mixed $in, ?int $maxBytes = null, ?\Closure $tooLarge = null, bool $digest = true): mixed
    {
        $r = new self($in, $maxBytes, $tooLarge, $digest);
        $r->scan();
        if (trim($r->skel) === '') return null;
        $doc = json_decode($r->skel, true);
        if (json_last_error() !== JSON_ERROR_NONE) throw new SyntaxException('backup is not valid JSON: ' . json_last_error_msg());
        $r->skel = '';
        if (!is_array($doc)) return $doc;
        // Ein Beleg kommt nur dorthin, wo json_decode den Platzhalter "" sieht: Steht derselbe Schlüssel später noch einmal mit
        // einem Wert, der kein Text ist, gilt wie bei json_decode dieser letzte Wert (und der Import meldet ihn)
        foreach ($r->files as $container => $entries) {
            if ($container === 'attachment_files' && is_array($doc['attachment_files'] ?? null)) {
                foreach ($entries as $id => $e) if (($doc['attachment_files'][$id] ?? null) === '') $doc['attachment_files'][$id] = $e;
            } elseif ($container === 'data/attachment_files' && is_array($doc['data'] ?? null) && is_array($doc['data']['attachment_files'] ?? null)) {
                foreach ($entries as $id => $e) if (($doc['data']['attachment_files'][$id] ?? null) === '') $doc['data']['attachment_files'][$id] = $e;
            }
        }
        return $doc;
    }

    /**
     * Durchgang 2: den Beleg an `$offset` (FileEntry::$offset) noch einmal lesen und dekodiert an `$out` geben.
     *
     * @param resource $in
     * @param \Closure(string): void $out
     * @return FileEntry gemessen wie in Durchgang 1
     */
    public static function entryAt(mixed $in, int $offset, \Closure $out): FileEntry
    {
        if (@fseek($in, $offset) !== 0) throw new \RuntimeException('backup source is not seekable');
        $r = new self($in);
        $r->base = $offset;
        return $r->digestString($out);
    }

    // ── Durchgang 1: Gerüst ohne Belege ──────────────────────────────────

    private function scan(): void
    {
        $stack = [];   // je Ebene: [Objekt?, letzter Schlüssel, Schlüssel erwartet?]
        while (($c = $this->nextStructural()) !== null) {
            $top = count($stack) - 1;
            if ($c === '{' || $c === '[') {
                if (count($stack) >= self::MAX_DEPTH) throw new SyntaxException('backup nested too deep');
                // ein Topf, in dem kein Beleg stehen kann: ganz übernehmen (json_decode prüft ihn später)
                if (!self::mayHoldFiles($stack)) {
                    $this->copyValue();
                    continue;
                }
                $this->take();
                $stack[] = [$c === '{', null, $c === '{'];
            } elseif ($c === '}' || $c === ']') {
                $this->take();
                array_pop($stack);
            } elseif ($c === ':' || $c === ',') {
                $this->take();
                if ($top >= 0 && $stack[$top][0]) $stack[$top][2] = $c === ',';
            } elseif ($top >= 0 && $stack[$top][0] && $stack[$top][2]) {
                $key = json_decode('"' . $this->copyString(true) . '"');
                if (!is_string($key)) throw new SyntaxException('backup key is no JSON text');
                $stack[$top][1] = $key;
                $stack[$top][2] = false;
            } elseif (($container = self::container($stack)) !== null) {
                $this->skel .= '""';
                $this->pos++;
                $id = (string)$stack[$top][1];
                if ($this->digest) $this->files[$container][$id] = $this->digestString(null);
                else $this->readString(null);
            } else {
                $this->copyString(false);
            }
        }
    }

    /** Behälter der Belege, wenn der nächste Wert ein Beleg ist. @param list<array{0:bool,1:?string,2:bool}> $stack */
    private static function container(array $stack): ?string
    {
        $d = count($stack);
        if ($d === 2 && $stack[0][0] && $stack[1][0] && $stack[0][1] === 'attachment_files') return 'attachment_files';
        if ($d === 3 && $stack[0][0] && $stack[1][0] && $stack[2][0] && $stack[0][1] === 'data' && $stack[1][1] === 'attachment_files') {
            return 'data/attachment_files';
        }
        return null;
    }

    /**
     * Kann der Wert, der jetzt beginnt, Belege enthalten? Nur das Dokument selbst, unter ihm `attachment_files` und `data`
     * (Hülle) und unter `data` wieder `attachment_files`. Alles andere (Töpfe, Viertelstundenreihen) übernimmt copyValue
     * ganz, ohne es Zeichen für Zeichen zu zerlegen.
     *
     * @param list<array{0:bool,1:?string,2:bool}> $stack
     */
    private static function mayHoldFiles(array $stack): bool
    {
        $d = count($stack);
        if ($d === 0) return true;
        if ($d === 1) return $stack[0][0] && in_array($stack[0][1], ['attachment_files', 'data'], true);
        return $d === 2 && $stack[0][0] && $stack[0][1] === 'data' && $stack[1][0] && $stack[1][1] === 'attachment_files';
    }

    /** Einen ganzen Wert (Objekt oder Liste) roh ins Gerüst, nur die Klammern gezählt. */
    private function copyValue(): void
    {
        $depth = 0;
        while (true) {
            if ($this->pos >= strlen($this->buf) && !$this->fill()) throw new SyntaxException('backup ends inside a value');
            $r = preg_match(self::RUN, $this->buf, $m, 0, $this->pos);
            if ($r === 1 && $m[0] !== '') {
                $this->skel .= $m[0];
                $this->pos += strlen($m[0]);
                continue;
            }
            if ($r === false) {
                // Grenze von PCRE: Stück für Stück bis zur nächsten Klammer oder zum nächsten Text
                $n = strcspn($this->buf, "\"[]{}", $this->pos);
                if ($n > 0) {
                    $this->skel .= substr($this->buf, $this->pos, $n);
                    $this->pos += $n;
                    continue;
                }
            }
            if ($this->pos >= strlen($this->buf)) continue;
            $c = $this->buf[$this->pos];
            if ($c === '"') {
                $this->copyString(false);   // ein Text, der über das Ende des Puffers reicht
                continue;
            }
            $this->take();
            if ($c === '{' || $c === '[') $depth++;
            elseif (--$depth === 0) return;
        }
    }


    /** Alles bis zum nächsten Strukturzeichen ins Gerüst; das Zeichen selbst (nicht verbraucht) oder null am Ende. */
    private function nextStructural(): ?string
    {
        while (true) {
            if ($this->pos >= strlen($this->buf) && !$this->fill()) return null;
            $n = strcspn($this->buf, "\"{}[]:,", $this->pos);
            if ($n > 0) {
                $this->skel .= substr($this->buf, $this->pos, $n);
                $this->pos += $n;
            }
            if ($this->pos < strlen($this->buf)) return $this->buf[$this->pos];
        }
    }

    private function take(): void
    {
        $this->skel .= $this->buf[$this->pos];
        $this->pos++;
    }

    /** Einen Text roh ins Gerüst übernehmen (json_decode prüft ihn später). @return string Rohinhalt, wenn verlangt */
    private function copyString(bool $wantRaw): string
    {
        $this->take();   // öffnendes Anführungszeichen
        $raw = '';
        while (true) {
            if ($this->pos >= strlen($this->buf) && !$this->fill()) throw new SyntaxException('backup ends inside a text');
            $n = strcspn($this->buf, "\"\\", $this->pos);
            if ($n > 0) {
                $part = substr($this->buf, $this->pos, $n);
                $this->skel .= $part;
                if ($wantRaw) $raw .= $part;
                $this->pos += $n;
            }
            if ($this->pos >= strlen($this->buf)) continue;
            if ($this->buf[$this->pos] === '"') {
                $this->take();
                return $raw;
            }
            if (!$this->ensure(2)) throw new SyntaxException('backup ends inside a text');
            $esc = substr($this->buf, $this->pos, 2);
            $this->skel .= $esc;
            if ($wantRaw) $raw .= $esc;
            $this->pos += 2;
        }
    }

    // ── Belege: Text eines Belegs lesen, unescapen, dekodieren ───────────

    /** Text ab der aktuellen Stelle (nach dem öffnenden Anführungszeichen) messen und an `$out` geben. */
    private function digestString(?\Closure $out): FileEntry
    {
        $offset = $this->base + $this->pos;
        [$add, $done] = FileEntry::digest($out);
        $b64 = new Base64Stream($add);
        $ascii = $this->readString(static function (string $s) use ($b64): void { $b64->feed($s); });
        $e = $done($ascii && $b64->finish());
        $e->offset = $offset;
        return $e;
    }

    /**
     * Den Inhalt eines Texts bis zum schließenden Anführungszeichen lesen und unescaped an `$emit` geben. Prüft, was
     * json_decode prüfen würde: Steuerzeichen und unbekannte Escapes sind kaputtes JSON.
     *
     * @return bool nur ASCII (sonst gibt es `$emit` ab da nichts mehr)
     */
    private function readString(?\Closure $emit): bool
    {
        $ascii = true;
        $acc = '';
        while (true) {
            $len = strlen($this->buf);
            if ($this->pos >= $len) {
                if (!$this->fill()) throw new SyntaxException('backup ends inside a text');
                continue;
            }
            $q = strpos($this->buf, '"', $this->pos);
            $end = $q === false ? $len : $q;
            $region = substr($this->buf, $this->pos, $end - $this->pos);
            $plain = str_replace('\\/', '/', $region);
            if (!str_contains($plain, '\\')) {
                // der Normalfall: keine Escapes außer `\/` (so schreibt PHP den Schrägstrich ohne JSON_UNESCAPED_SLASHES)
                $this->plain($plain, $ascii, $acc, $emit);
                $this->pos = $end;
                if ($q !== false) {
                    $this->pos++;
                    if ($emit !== null && $acc !== '') $emit($acc);
                    return $ascii;
                }
                continue;
            }
            // andere Escapes: bis zum nächsten Backslash oder Anführungszeichen, dann ein Escape
            $n = strcspn($this->buf, "\"\\", $this->pos);
            if ($n > 0) {
                $this->plain(substr($this->buf, $this->pos, $n), $ascii, $acc, $emit);
                $this->pos += $n;
            }
            if ($this->buf[$this->pos] === '"') continue;   // oben beendet
            if (!$this->ensure(2)) throw new SyntaxException('backup ends inside a text');
            $e = $this->buf[$this->pos + 1];
            if (isset(self::ESCAPES[$e])) {
                $ch = self::ESCAPES[$e];
                $this->pos += 2;
            } elseif ($e === 'u') {
                if (!$this->ensure(6)) throw new SyntaxException('backup ends inside a text');
                $hex = substr($this->buf, $this->pos + 2, 4);
                if (!ctype_xdigit($hex)) throw new SyntaxException('backup has a broken \\u escape');
                $cp = (int)hexdec($hex);
                $ch = $cp < 0x80 ? chr($cp) : null;   // darüber nie base64
                if ($ch === null) $ascii = false;
                $this->pos += 6;
            } else {
                throw new SyntaxException('backup has a broken escape');
            }
            if ($ch !== null) $this->plain($ch, $ascii, $acc, $emit, false);
        }
    }

    /** Ein Stück Text (ohne Escapes) weitergeben; Steuerzeichen roh im Text sind kaputtes JSON. */
    private function plain(string $s, bool &$ascii, string &$acc, ?\Closure $emit, bool $raw = true): void
    {
        if ($s === '') return;
        if ($raw && strcspn($s, self::CONTROL) !== strlen($s)) throw new SyntaxException('backup has a control character in a text');
        if (!$ascii) return;
        if (preg_match('/[\x80-\xFF]/', $s) === 1) {
            $ascii = false;
            return;
        }
        if ($emit === null) return;
        $acc .= $s;
        if (strlen($acc) >= self::EMIT) {
            $emit($acc);
            $acc = '';
        }
    }

    // ── Puffer ───────────────────────────────────────────────────────────

    /** Das nächste Stück lesen (Verbrauchtes fällt weg). @return bool etwas gelesen */
    private function fill(): bool
    {
        if ($this->pos > 0) {
            $this->buf = substr($this->buf, $this->pos);
            $this->base += $this->pos;
            $this->pos = 0;
        }
        $data = fread($this->in, self::CHUNK);
        if ($data === false || $data === '') return false;
        $this->read += strlen($data);
        if ($this->maxBytes !== null && $this->read > $this->maxBytes) {
            throw $this->tooLarge !== null ? ($this->tooLarge)($this->maxBytes) : new \LengthException('backup over ' . $this->maxBytes . ' bytes');
        }
        $this->buf .= $data;
        return true;
    }

    /** Mindestens `$n` Bytes ab der aktuellen Stelle im Puffer. */
    private function ensure(int $n): bool
    {
        while (strlen($this->buf) - $this->pos < $n) {
            if (!$this->fill()) return false;
        }
        return true;
    }
}
