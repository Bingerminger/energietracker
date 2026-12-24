<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Sobol;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (K4, E76 R1) — Sobol-Punkte mit Owen-Verwürfelung: Richtungszahlen gegen die Quelle, Beispiele der Primärquellen
 * (Notiz von Joe und Kuo, Tabelle 1 bei Burley 2020), Schichtung je Dimension und als Netz, fester Startwert, Umkehrfunktion
 * der Normalverteilung gegen Φ aus numerischer Integration.
 */
#[CoversClass(Sobol::class)]
final class SobolTest extends TestCase
{
    /**
     * Die Tabelle ist die der Quelle: md5 der Zeilen d = 2 … 21 von `new-joe-kuo-6.21201` (je Zeile „d s a m₁ … m_s“ mit
     * einem Leerzeichen, Zeilen mit \n), berechnet aus der Datei von https://web.maths.unsw.edu.au/~fkuo/sobol/ am
     * 2026-12-22. Ändert jemand eine Zahl, ist die Summe eine andere.
     */
    public function testDirectionNumbersMatchTheSource(): void
    {
        $canon = implode("\n", array_map(fn($r) => implode(' ', [$r[0], $r[1], $r[2], ...$r[3]]), Sobol::DIRECTIONS));
        self::assertSame('d944d409b3e2120656cda2e3795730e1', md5($canon));
        self::assertSame(range(2, 21), array_column(Sobol::DIRECTIONS, 0));
        foreach (Sobol::DIRECTIONS as [$d, $s, $a, $m]) {
            self::assertCount($s, $m, "d = $d");
            // Startwerte ungerade und kleiner als 2^k (Notiz, nach Formel (2))
            foreach ($m as $k => $x) self::assertTrue($x % 2 === 1 && $x < 2 ** ($k + 1), "d = $d, m$k");
            self::assertLessThan(2 ** ($s - 1), $a, "d = $d");
        }
    }

    /** Das Beispiel der Notiz: x³ + x + 1 (s = 3, a = 1), m = 1, 3, 7 → m₄ = 5, m₅ = 7 und die ersten Punkte. */
    public function testTheExampleOfTheNotes(): void
    {
        $m = Sobol::mSequence(3, 1, [1, 3, 7], 5);
        self::assertSame([1, 3, 7, 5, 7], $m);
        $v = []; foreach ($m as $k => $x) $v[] = $x / 2 ** ($k + 1);
        $x = fn(int $i) => array_reduce(array_keys($v), fn($c, $k) => ($i >> $k) & 1 ? $c ^ (int)round($v[$k] * 32) : $c, 0) / 32;
        self::assertSame([0.0, 0.5, 0.75, 0.25, 0.875, 0.375], array_map(fn($i) => (float)$x($i), range(0, 5)));
        // Dimension 1 ist das Radikalinverse: 13 = 1101₂ → 0,1011₂ = 11/16 (Burley 2020, Abschnitt 2.1)
        self::assertSame(11 / 16, Sobol::point(13, 1) / 2 ** 32);
        // Dimension 2 (d = 2, s = 1, a = 0): 0, ½, ¾, ¼, …
        self::assertSame([0.0, 0.5, 0.75, 0.25], array_map(fn($i) => Sobol::point($i, 2) / 2.0 ** 32, range(0, 3)));
    }

    /** Burley 2020, Tabelle 1: laine_karras_permutation(x, 0x552553bc) für die ersten 16 Radikalinversen. */
    public function testTheLaineKarrasTableOfBurley(): void
    {
        $in = [0x00000000, 0x80000000, 0x40000000, 0xc0000000, 0x20000000, 0xa0000000, 0x60000000, 0xe0000000,
               0x10000000, 0x90000000, 0x50000000, 0xd0000000, 0x30000000, 0xb0000000, 0x70000000, 0xf0000000];
        $out = [0x71b1c2ac, 0xf1b1c2ac, 0xb1b1c2ac, 0x31b1c2ac, 0xd1b1c2ac, 0x51b1c2ac, 0x11b1c2ac, 0x91b1c2ac,
                0xc1b1c2ac, 0x41b1c2ac, 0x01b1c2ac, 0x81b1c2ac, 0xa1b1c2ac, 0x21b1c2ac, 0xe1b1c2ac, 0x61b1c2ac];
        foreach ($in as $k => $x) self::assertSame(sprintf('%08x', $out[$k]), sprintf('%08x', Sobol::laineKarras($x, 0x552553bc)), "Zeile $k");
        // 32-Bit-Multiplikation ohne Überlauf: (2³² − 1)² mod 2³² = 1
        self::assertSame(1, Sobol::mul32(0xFFFFFFFF, 0xFFFFFFFF));
        self::assertSame(0x80000000, Sobol::reverse(1));
        self::assertSame(0x12345678, Sobol::reverse(Sobol::reverse(0x12345678)));
    }

    /**
     * Owen-Verwürfelung erhält die Schichtung: Für jede Zweierpotenz 2^k ≤ 1.024 liegt in jedem Intervall der Breite 2^−k
     * genau ein Punkt, je Dimension und je Lauf; die Dimensionen 1 und 2 sind dazu ein (0, m, 2)-Netz (jedes Kästchen
     * 2^−a × 2^−b mit a + b = m genau einmal). Gilt verwürfelt wie unverwürfelt.
     */
    public function testScramblingKeepsTheStratification(): void
    {
        foreach ([null, 0, 1, 7] as $run) {
            $pts = $run === null ? array_map(fn($i) => array_map(fn($d) => (Sobol::point($i, $d) + 0.5) / 2 ** 32, range(1, Sobol::DIMS)), range(0, 1023))
                : Sobol::points(1024, Sobol::DIMS, 1, $run);
            for ($k = 0; $k <= 10; $k++) {
                $n = 1 << $k;
                for ($d = 0; $d < Sobol::DIMS; $d++) {
                    $cells = array_count_values(array_map(fn($p) => (int)floor($p[$d] * $n), array_slice($pts, 0, $n)));
                    self::assertCount($n, $cells, "Lauf $run, Dimension " . ($d + 1) . ", n = $n");
                }
            }
            for ($a = 0; $a <= 10; $a++) {
                $cells = array_count_values(array_map(fn($p) => (int)floor($p[0] * (1 << $a)) . '|' . (int)floor($p[1] * (1 << (10 - $a))), $pts));
                self::assertCount(1024, $cells, "Lauf $run, Netz 2^$a × 2^" . (10 - $a));
            }
        }
    }

    /** Fester Startwert: dieselben Punkte auf das Bit; ein anderer Lauf gibt andere Punkte; nie 0 oder 1. */
    public function testAFixedSeedGivesTheSamePoints(): void
    {
        $a = Sobol::points(256, 7, 1, 3);
        self::assertSame(serialize($a), serialize(Sobol::points(256, 7, 1, 3)));
        self::assertNotSame(serialize($a), serialize(Sobol::points(256, 7, 1, 4)));
        self::assertNotSame(serialize($a), serialize(Sobol::points(256, 7, 2, 3)));
        foreach ($a as $p) foreach ($p as $x) self::assertTrue($x > 0.0 && $x < 1.0);
        // verwürfelt: der erste Punkt ist nicht die Ecke 0 (Notiz W3)
        self::assertGreaterThan(1e-6, min($a[0]));
        $this->expectException(\InvalidArgumentException::class);
        Sobol::points(1000, 2, 1, 0);
    }

    /** Φ(x) = ∫ φ von x − 12 bis x (Simpson, 4.000 Schritte), genau genug für |Φ⁻¹| bis 6. */
    private static function cdf(float $x): float
    {
        $n = 4000; $a = $x - 12.0; $h = 12.0 / $n; $s = 0.0;
        for ($i = 0; $i <= $n; $i++) {
            $t = $a + $i * $h;
            $s += ($i === 0 || $i === $n ? 1 : ($i % 2 ? 4 : 2)) * exp(-$t * $t / 2);
        }
        return $s * $h / 3 / sqrt(2 * M_PI);
    }

    /**
     * Φ⁻¹ auf 1,2 · 10⁻⁹ relativ in x (die Schranke von Acklam), geschätzt als (Φ(x) − p) ÷ φ(x) ÷ max(|x|, 1); beide
     * Ränder und die Mitte; symmetrisch; bekannte Werte.
     */
    public function testTheInverseNormal(): void
    {
        foreach ([1e-9, 1e-6, 1e-4, 0.001, 0.01, 0.02, 0.02425, 0.025, 0.1, 0.2, 0.3, 0.4, 0.45, 0.5] as $p) {
            $x = Sobol::normalInv($p);
            $phi = exp(-$x * $x / 2) / sqrt(2 * M_PI);
            self::assertEqualsWithDelta(0.0, (self::cdf($x) - $p) / $phi / max(1.0, abs($x)), 1.2e-9, "p = $p");
            self::assertEqualsWithDelta(-$x, Sobol::normalInv(1.0 - $p), 1e-7 * max(1.0, abs($x)), "Symmetrie p = $p");
        }
        self::assertEqualsWithDelta(1.959963984540054, Sobol::normalInv(0.975), 1e-8);
        self::assertEqualsWithDelta(1.2815515655446004, Sobol::normalInv(0.9), 1e-8);
        self::assertSame(0.0, Sobol::normalInv(0.5));
        $this->expectException(\InvalidArgumentException::class);
        Sobol::normalInv(0.0);
    }
}
