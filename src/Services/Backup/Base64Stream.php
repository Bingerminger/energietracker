<?php
declare(strict_types=1);

namespace Energietracker\Services\Backup;

/**
 * v3.15.0 (Paket res) — base64 in Stücken dekodieren, mit derselben Strenge wie `base64_decode($text, true)` über den ganzen
 * Text: Leerraum (Leerzeichen, Tab, CR, LF) zählt nicht, jedes andere Zeichen außerhalb des Alphabets macht den Text
 * ungültig, Füllzeichen `=` nur am Ende. Volle Vierergruppen vor dem ersten Füllzeichen gibt es sofort aus (base64 arbeitet
 * in Vierergruppen), den Rest am Ende über `base64_decode` selbst. Im Speicher steht so nie mehr als ein Stück, egal wie
 * lang der Text ist. Base64StreamTest vergleicht mit `base64_decode` an beliebigen Schnittstellen.
 */
final class Base64Stream
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=';

    private string $carry = '';
    private bool $padSeen = false;
    private bool $valid = true;

    /** @param \Closure(string): void $out bekommt die dekodierten Bytes */
    public function __construct(private \Closure $out) {}

    public function feed(string $s): void
    {
        if (!$this->valid || $s === '') return;
        $s = str_replace([' ', "\t", "\r", "\n"], '', $s);
        if ($s === '') return;
        if (strspn($s, self::ALPHABET) !== strlen($s)) {
            $this->valid = false;
            return;
        }
        $this->carry .= $s;
        if (!$this->padSeen) {
            $p = strpos($this->carry, '=');
            if ($p !== false) $this->padSeen = true;
            $n = ($p === false ? strlen($this->carry) : $p) & ~3;
            if ($n > 0) {
                ($this->out)((string)base64_decode(substr($this->carry, 0, $n), true));
                $this->carry = substr($this->carry, $n);
            }
        }
        // ab dem ersten Füllzeichen trägt ein gültiger Text höchstens noch seine letzte Vierergruppe
        if ($this->padSeen && strlen($this->carry) > 8) $this->valid = false;
    }

    /** Ende des Texts: den Rest dekodieren. @return bool gültig */
    public function finish(): bool
    {
        if (!$this->valid) return false;
        if ($this->carry === '') return true;
        $tail = base64_decode($this->carry, true);
        $this->carry = '';
        if ($tail === false) return $this->valid = false;
        if ($tail !== '') ($this->out)($tail);
        return true;
    }
}
