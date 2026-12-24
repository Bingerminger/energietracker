<?php
declare(strict_types=1);

namespace Energietracker\Services\Backup;

/**
 * v3.15.0 (Paket res) — ein Beleg aus `attachment_files`, wie ihn die Prüfung des Imports braucht: Prüfsumme, Größe und die
 * ersten Bytes (Art), dazu, wo seine Bytes herkommen. Aus einer Datei gelesen (StreamReader) steht nur die Stelle im Strom
 * da, nie der Inhalt; aus einem Array (Beispielhaushalt, Tests) der base64-Text selbst.
 */
final class FileEntry
{
    /** so viele Bytes vom Anfang behält der Eintrag (AttachmentService::sniff braucht 12) */
    public const HEAD = 16;

    public string $sha256 = '';
    public string $head = '';
    public int $size = 0;
    /** base64 gültig und der Text nur aus ASCII (ein Zeichen darüber ist kein base64) */
    public bool $valid = true;
    /** erstes Byte nach dem öffnenden Anführungszeichen im Strom (StreamReader), sonst null */
    public ?int $offset = null;
    /** der base64-Text, wenn das Backup als Array kam */
    public ?string $base64 = null;

    /** Aus einem Array: Text wie bisher auf einmal dekodiert (ein Beleg zur Zeit). */
    public static function fromBase64(mixed $v): self
    {
        $e = new self();
        $bytes = is_string($v) ? base64_decode($v, true) : false;
        $e->valid = $bytes !== false;
        $bytes = $bytes === false ? '' : $bytes;
        $e->sha256 = hash('sha256', $bytes);
        $e->head = substr($bytes, 0, self::HEAD);
        $e->size = strlen($bytes);
        if (is_string($v)) $e->base64 = $v;
        return $e;
    }

    /**
     * Zählwerk für einen gestreamten Beleg: Prüfsumme, Größe, Anfang; reicht die Bytes an `$out` weiter.
     *
     * @param \Closure(string): void|null $out
     * @return array{0: \Closure(string): void, 1: \Closure(bool): self} Bytes hinein, Abschluss (gültig?) → Eintrag
     */
    public static function digest(?\Closure $out = null): array
    {
        $e = new self();
        $ctx = hash_init('sha256');
        $add = static function (string $bytes) use ($e, $ctx, $out): void {
            hash_update($ctx, $bytes);
            $e->size += strlen($bytes);
            if (strlen($e->head) < self::HEAD) $e->head .= substr($bytes, 0, self::HEAD - strlen($e->head));
            if ($out !== null) $out($bytes);
        };
        $done = static function (bool $valid) use ($e, $ctx): self {
            $e->valid = $valid;
            $e->sha256 = hash_final($ctx);
            return $e;
        };
        return [$add, $done];
    }

    /** Derselbe Inhalt (Durchgang 2 gegen Durchgang 1)? */
    public function sameAs(self $other): bool
    {
        return $this->valid && $other->valid && $this->size === $other->size && hash_equals($this->sha256, $other->sha256);
    }
}
