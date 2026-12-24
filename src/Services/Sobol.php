<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.15.0 (K4, E76 R1) — Sobol-Punkte mit Owen-Verwürfelung für „Wie sicher ist das?“ (ScenarioUncertainty). Reine
 * Bausteine, selbst gebaut nach den Primärquellen:
 *
 * ── Sobol ───────────────────────────────────────────────────────────────
 * S. Joe, F. Y. Kuo, „Notes on generating Sobol′ sequences“ (2008): je Dimension ein primitives Polynom vom Grad s mit den
 * Koeffizienten a = (a₁ … a_{s−1})₂ und Startwerten m₁ … m_s; weiter m_k = 2a₁m_{k−1} ⊕ 2²a₂m_{k−2} ⊕ … ⊕ 2^{s−1}a_{s−1}m_{k−s+1}
 * ⊕ 2^s m_{k−s} ⊕ m_{k−s}, Richtungszahl v_k = m_k ÷ 2^k, Punkt x_i = i₁v₁ ⊕ i₂v₂ ⊕ … (Formeln (2) und (3) der Notiz). Hier mit
 * 32 Bit: v_k = m_k · 2^{32−k}. Dimension 1 ist die Folge des Radikalinversen (alle m = 1).
 *
 * Richtungszahlen der Dimensionen 2 bis 21: Tabelle `new-joe-kuo-6.21201` von https://web.maths.unsw.edu.au/~fkuo/sobol/
 * (abgerufen 2026-12-22, mit der Quelle verglichen: SobolTest hält die Prüfsumme). Lizenz der Tabelle (wörtlich):
 *
 *   Copyright (c) 2008, Frances Y. Kuo and Stephen Joe
 *   All rights reserved.
 *
 *   Redistribution and use in source and binary forms, with or without
 *   modification, are permitted provided that the following conditions are met:
 *
 *       * Redistributions of source code must retain the above copyright
 *         notice, this list of conditions and the following disclaimer.
 *
 *       * Redistributions in binary form must reproduce the above copyright
 *         notice, this list of conditions and the following disclaimer in the
 *         documentation and/or other materials provided with the distribution.
 *
 *       * Neither the names of the copyright holders nor the names of the
 *         University of New South Wales and the University of Waikato
 *         and its contributors may be used to endorse or promote products derived
 *         from this software without specific prior written permission.
 *
 *   THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS ``AS IS'' AND ANY
 *   EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
 *   WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 *   DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDERS BE LIABLE FOR ANY
 *   DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
 *   (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
 *   LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
 *   ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
 *   (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
 *   SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 *
 * Zitiert nach der Bitte der Autoren: S. Joe, F. Y. Kuo, „Constructing Sobol sequences with better two-dimensional
 * projections“, SIAM J. Sci. Comput. 30 (2008), 2635–2654.
 *
 * ── Owen-Verwürfelung über eine Hashfunktion ────────────────────────────
 * B. Burley, „Practical Hash-based Owen Scrambling“, Journal of Computer Graphics Techniques 9 (4), 2020: Listing 1
 * (Laine-Karras-Permutation: x += seed, dann viermal x ^= x · Konstante) und Listing 2 (verschachtelte gleichförmige
 * Verwürfelung: Bits umdrehen, permutieren, zurückdrehen). Jede Ziffer wird nach den Ziffern links von ihr permutiert, also
 * bleibt jede Zweierpotenz-Teilmenge der Punkte ein Netz und die Schichtung je Dimension erhalten. Ohne Mischen der
 * Reihenfolge (Listing 3 braucht es nur zum Auffüllen hoher Dimensionen): Wir nehmen immer ganze Netze 2^m ab dem
 * ersten Punkt. Der Startwert je Lauf und Dimension kommt aus md5 (seedFor), fest, also reproduzierbar (E69).
 *
 * PHP rechnet mit 64 Bit und wird bei Überlauf still zur Kommazahl: Die 32-Bit-Multiplikation geht darum über halbe
 * Wörter (mul32).
 */
final class Sobol
{
    public const MASK = 0xFFFFFFFF;
    /** Dimensionen mit Richtungszahlen (1 bis 21). */
    public const DIMS = 21;
    /** Burley 2020, Listing 1. */
    public const LK = [0x6c50b47c, 0xb82f1e52, 0xc7afe638, 0x8d22f6e6];

    /** new-joe-kuo-6.21201, Zeilen d = 2 … 21: [d, s, a, [m₁ … m_s]]. */
    public const DIRECTIONS = [
        [2, 1, 0, [1]],
        [3, 2, 1, [1, 3]],
        [4, 3, 1, [1, 3, 1]],
        [5, 3, 2, [1, 1, 1]],
        [6, 4, 1, [1, 1, 3, 3]],
        [7, 4, 4, [1, 3, 5, 13]],
        [8, 5, 2, [1, 1, 5, 5, 17]],
        [9, 5, 4, [1, 1, 5, 5, 5]],
        [10, 5, 7, [1, 1, 7, 11, 19]],
        [11, 5, 11, [1, 1, 5, 1, 1]],
        [12, 5, 13, [1, 1, 1, 3, 11]],
        [13, 5, 14, [1, 3, 5, 5, 31]],
        [14, 6, 1, [1, 3, 3, 9, 7, 49]],
        [15, 6, 13, [1, 1, 1, 15, 21, 21]],
        [16, 6, 16, [1, 3, 1, 13, 27, 49]],
        [17, 6, 19, [1, 1, 1, 15, 7, 5]],
        [18, 6, 22, [1, 3, 1, 15, 13, 25]],
        [19, 6, 25, [1, 1, 5, 5, 19, 61]],
        [20, 7, 1, [1, 3, 7, 11, 23, 15, 103]],
        [21, 7, 4, [1, 3, 7, 13, 13, 15, 69]],
    ];

    /** Acklam: Koeffizienten der Mitte (A, B) und der Ränder (C, D). */
    private const ACKLAM_A = [-3.969683028665376e+01, 2.209460984245205e+02, -2.759285104469687e+02, 1.383577518672690e+02, -3.066479806614716e+01, 2.506628277459239e+00];
    private const ACKLAM_B = [-5.447609879822406e+01, 1.615858368580409e+02, -1.556989798598866e+02, 6.680131188771972e+01, -1.328068155288572e+01];
    private const ACKLAM_C = [-7.784894002430293e-03, -3.223964580411365e-01, -2.400758277161838e+00, -2.549732539343734e+00, 4.374664141464968e+00, 2.938163982698783e+00];
    private const ACKLAM_D = [7.784695709041462e-03, 3.224671290700398e-01, 2.445134137142996e+00, 3.754408661907416e+00];

    /**
     * Die Folge m₁ … m_bits nach Formel (2) der Notiz aus Grad s, Koeffizienten a und Startwerten.
     *
     * @param list<int> $m
     * @return list<int>
     */
    public static function mSequence(int $s, int $a, array $m, int $bits = 32): array
    {
        for ($k = $s; $k < $bits; $k++) {
            $x = $m[$k - $s] ^ ($m[$k - $s] << $s);
            for ($j = 1; $j < $s; $j++) {
                if ((($a >> ($s - 1 - $j)) & 1) === 1) $x ^= $m[$k - $j] << $j;
            }
            $m[$k] = $x;
        }
        return array_slice($m, 0, $bits);
    }

    /** Richtungszahlen v₁ … v₃₂ einer Dimension (1 bis 21) als 32-Bit-Zahlen. @return list<int> */
    public static function directions(int $dim): array
    {
        if ($dim < 1 || $dim > self::DIMS) throw new \InvalidArgumentException("Sobol: dimension $dim outside 1.." . self::DIMS);
        $m = $dim === 1 ? array_fill(0, 32, 1) : (function () use ($dim): array {
            [, $s, $a, $init] = self::DIRECTIONS[$dim - 2];
            return self::mSequence($s, $a, $init);
        })();
        $v = [];
        for ($k = 1; $k <= 32; $k++) $v[] = ($m[$k - 1] << (32 - $k)) & self::MASK;
        return $v;
    }

    /**
     * Unverwürfelter Punkt i der Dimension als 32-Bit-Zahl (Formel (3) der Notiz). `$v`: Richtungszahlen, wenn schon zur Hand
     * (ohne Merker in der Klasse, Testisolation).
     *
     * @param list<int>|null $v
     */
    public static function point(int $i, int $dim, ?array $v = null): int
    {
        $v ??= self::directions($dim); $x = 0;
        for ($k = 0; $i > 0; $k++, $i >>= 1) if (($i & 1) === 1) $x ^= $v[$k];
        return $x;
    }

    /** (a · b) mod 2³² für 0 ≤ a, b < 2³², ohne Überlauf der 64-Bit-Ganzzahl. */
    public static function mul32(int $a, int $b): int
    {
        return (($a & 0xFFFF) * $b + (((($a >> 16) * $b) & 0xFFFF) << 16)) & self::MASK;
    }

    /** Die 32 Bit in umgekehrter Reihenfolge. */
    public static function reverse(int $x): int
    {
        $x = (($x >> 1) & 0x55555555) | (($x & 0x55555555) << 1);
        $x = (($x >> 2) & 0x33333333) | (($x & 0x33333333) << 2);
        $x = (($x >> 4) & 0x0F0F0F0F) | (($x & 0x0F0F0F0F) << 4);
        $x = (($x >> 8) & 0x00FF00FF) | (($x & 0x00FF00FF) << 8);
        return (($x >> 16) | ($x << 16)) & self::MASK;
    }

    /** Burley 2020, Listing 1. */
    public static function laineKarras(int $x, int $seed): int
    {
        $x = ($x + $seed) & self::MASK;
        foreach (self::LK as $c) $x ^= self::mul32($x, $c);
        return $x;
    }

    /** Burley 2020, Listing 2: verschachtelte gleichförmige Verwürfelung (Owen) in Basis 2. */
    public static function owen(int $x, int $seed): int
    {
        return self::reverse(self::laineKarras(self::reverse($x), $seed));
    }

    /** Fester Startwert eines Laufs und einer Dimension (32 Bit), reproduzierbar. */
    public static function seedFor(int $seed, int $run, int $dim): int
    {
        return (int)hexdec(substr(md5("et-sobol|$seed|$run|$dim"), 0, 8));
    }

    /**
     * n Punkte (Zweierpotenz) in `$dims` Dimensionen, Owen-verwürfelt für Lauf `$run`; Werte in (0, 1): (x + ½) ÷ 2³², damit
     * die Umkehrfunktion der Normalverteilung nie ±∞ wird.
     *
     * @return list<list<float>> Punkt → Dimension (ab 0)
     */
    public static function points(int $n, int $dims, int $seed, int $run): array
    {
        if ($n < 1 || ($n & ($n - 1)) !== 0 || $n > 1 << 20) throw new \InvalidArgumentException("Sobol: n = $n is not a power of two up to 2^20");
        $seeds = []; $v = [];
        for ($d = 1; $d <= $dims; $d++) { $seeds[$d] = self::seedFor($seed, $run, $d); $v[$d] = self::directions($d); }
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $p = [];
            for ($d = 1; $d <= $dims; $d++) $p[] = (self::owen(self::point($i, $d, $v[$d]), $seeds[$d]) + 0.5) / 4294967296.0;
            $out[] = $p;
        }
        return $out;
    }

    /**
     * Umkehrfunktion der Standardnormalverteilung Φ⁻¹(p), 0 < p < 1. Rationale Näherung nach P. J. Acklam (je eine für die Mitte
     * und die beiden Ränder unter 0,02425); SobolTest prüft sie gegen Φ aus numerischer Integration: relativer Fehler in x
     * unter 1,2 · 10⁻⁹ von p = 10⁻⁹ bis ½. Für die Stichproben reicht das weit.
     */
    public static function normalInv(float $p): float
    {
        if (!($p > 0.0 && $p < 1.0)) throw new \InvalidArgumentException('Sobol: p outside (0, 1)');
        [$a, $b, $c, $d] = [self::ACKLAM_A, self::ACKLAM_B, self::ACKLAM_C, self::ACKLAM_D];
        $low = 0.02425;
        if ($p < $low || $p > 1.0 - $low) {
            $q = sqrt(-2.0 * log($p < $low ? $p : 1.0 - $p));
            $x = ((((($c[0] * $q + $c[1]) * $q + $c[2]) * $q + $c[3]) * $q + $c[4]) * $q + $c[5]) / (((($d[0] * $q + $d[1]) * $q + $d[2]) * $q + $d[3]) * $q + 1.0);
            return $p < $low ? $x : -$x;
        }
        $q = $p - 0.5; $r = $q * $q;
        return ((((($a[0] * $r + $a[1]) * $r + $a[2]) * $r + $a[3]) * $r + $a[4]) * $r + $a[5]) * $q / ((((($b[0] * $r + $b[1]) * $r + $b[2]) * $r + $b[3]) * $r + $b[4]) * $r + 1.0);
    }
}
