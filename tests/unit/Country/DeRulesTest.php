<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\BaseRules;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use Energietracker\Tests\Support\DegreeDayTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (F1045) — Die deutsche Regel der Mengenaufteilung: Heizgas nach modifizierten Gradtagzahlen (DVGW G 685),
 * alles andere nach Tagen. Bis 3.14 (und in Welle 1 von N1027) teilte die App überall tagesanteilig; der frühere Test
 * `testGermanySplitsQuantitiesProRataUntilF1045` hielt genau das fest und heißt jetzt nach dem neuen Verhalten.
 *
 * Handrechnung (Vorklärung P3 §4.1) mit veröffentlichten Werten statt App-Daten: Monatssummen der Gradtagzahlen eines
 * Jahres an einer Station (Merkblatt eines Netzbetreibers), je Tag + 2. Die Tagestemperaturen im Test sind so gebaut,
 * dass jeder Monat genau seine Summe trifft; Sommermonate brauchen dafür warme Tage (Gt = 0), weil ihr Mittel unter
 * 5 Gradtagen je Tag liegt.
 */
#[CoversClass(DeRules::class)]
#[CoversClass(BaseRules::class)]
final class DeRulesTest extends TestCase
{
    /** Anteil der Gewichte in [$a, $b) an [$from, $toExcl) */
    private static function share(\Closure $w, string $from, string $toExcl, string $a, string $b): float
    {
        $all = 0.0; $part = 0.0;
        for ($d = new \DateTimeImmutable($from); $d->format('Y-m-d') < $toExcl; $d = $d->modify('+1 day')) {
            $day = $d->format('Y-m-d');
            $all += $w($day);
            if ($day >= $a && $day < $b) $part += $w($day);
        }
        return $part / $all;
    }

    public function testGasForHeatingSplitsByModifiedDegreeDaysLikeTheHandCalculation(): void
    {
        $split = Registry::for('DE')->quantitySplit();
        // Fall A bis E der Vorklärung: Anteil des neuen Preises = Σ Gt,m (neu) / Σ Gt,m (ganz), Σ Gt,m = 3.789,8 + 2 × 365
        $cases = [
            'A Juli bis Juni, neu ab 01.01.'   => ['2022-07-01', '2023-07-01', '2023-01-01', (2272.2 + 2 * 181) / 4519.8],
            'B Oktober bis September, 01.01.'  => ['2022-10-01', '2023-10-01', '2023-01-01', (2580.4 + 2 * 273) / 4519.8],
            'C Januar bis Dezember, 01.04.'    => ['2023-01-01', '2024-01-01', '2023-04-01', (2172.8 + 2 * 275) / 4519.8],
            'D Januar bis Dezember, 01.10.'    => ['2023-01-01', '2024-01-01', '2023-10-01', (1209.4 + 2 * 92) / 4519.8],
            'E März bis Februar, 01.01.'       => ['2022-03-01', '2023-03-01', '2023-01-01', (1076.8 + 2 * 59) / 4519.8],
        ];
        foreach ($cases as $name => [$from, $to, $cut, $expected]) {
            $t = DegreeDayTable::means($from, $to);
            $w = $split->billingDayWeights('gas', ['id' => 'm1'], $from, $to, fn(string $d): ?float => $t[$d] ?? null);
            self::assertNotNull($w, $name);
            self::assertEqualsWithDelta($expected, self::share($w, $from, $to, $cut, $to), 1e-9, $name);
        }
        // in Prozent wie in der Tabelle der Vorklärung (58,28 %, 69,17 %, 60,24 %, 30,83 %, 26,43 %)
        self::assertSame(58.28, round(2634.2 / 4519.8 * 100, 2));
    }

    public function testOnlyGasForHeatingFollowsTheDegreeDaysByDefault(): void
    {
        $split = Registry::for('DE')->quantitySplit();
        $mean = fn(string $d): ?float => 5.0;
        // nur Warmwasser oder Kochen (#102): gleichmäßiger Verbrauch, linear; Strom und Wasser nach Tagen; Fernwärme nach
        // Tagen, bis eine Rechnung das Verfahren belegt
        self::assertNull($split->billingDayWeights('gas', ['id' => 'm1', 'role' => 'hot_water'], '2025-01-01', '2026-01-01', $mean));
        foreach (['strom', 'fernwaerme', 'wasser'] as $u) {
            self::assertNull($split->billingDayWeights($u, ['id' => 'm1'], '2025-01-01', '2026-01-01', $mean), $u);
            self::assertSame('days', $split->billingMethod($u, ['id' => 'm1'], '2025-01-01'), $u);
        }
        self::assertSame('degree_days', $split->billingMethod('gas', ['id' => 'm1'], '2025-01-01'));
        self::assertSame('degree_days', $split->billingMethod('gas', ['id' => 'm1', 'role' => 'heating'], '1999-01-01'), 'rückwirkend (E12)');
        self::assertSame('days', $split->billingMethod('gas', ['id' => 'm1', 'role' => 'hot_water'], '2025-01-01'));
        // ohne Wetter keine Gewichte (der Kern teilt dann nach Tagen)
        self::assertNull($split->billingDayWeights('gas', ['id' => 'm1'], '2025-01-01', '2026-01-01'));
    }

    public function testTheModifiedDegreeDayOfADay(): void
    {
        $split = Registry::for('DE')->quantitySplit();
        $t = ['2025-01-01' => -4.0, '2025-01-02' => 14.9, '2025-01-03' => 15.0, '2025-01-04' => 25.0];
        $w = $split->degreeDayWeights('2025-01-01', '2025-01-05', fn(string $d): ?float => $t[$d] ?? null);
        self::assertNotNull($w);
        self::assertEqualsWithDelta(26.0, $w('2025-01-01'), 1e-12, '20 − (−4) + 2');
        self::assertEqualsWithDelta(7.1, $w('2025-01-02'), 1e-12, 'unter der Heizgrenze: 20 − 14,9 + 2');
        self::assertSame(2.0, $w('2025-01-03'), 'ab 15 °C kein Heiztag, nur der Versatz');
        self::assertSame(2.0, $w('2025-01-04'));
    }

    public function testASummerIntervalSplitsLinearlyByItself(): void
    {
        $split = Registry::for('DE')->quantitySplit();
        $w = $split->billingDayWeights('gas', ['id' => 'm1'], '2025-06-01', '2025-09-01', fn(string $d): ?float => 19.0);
        self::assertNotNull($w);
        self::assertEqualsWithDelta(30 / 92, self::share($w, '2025-06-01', '2025-09-01', '2025-06-01', '2025-07-01'), 1e-12);
    }

    public function testADayWithoutTemperatureGetsTheMeanOfTheKnownDays(): void
    {
        $split = Registry::for('DE')->quantitySplit();
        $t = ['2025-01-01' => 0.0, '2025-01-02' => 10.0];   // 22 und 12 → Mittel 17
        $w = $split->degreeDayWeights('2025-01-01', '2025-01-04', fn(string $d): ?float => $t[$d] ?? null);
        self::assertNotNull($w);
        self::assertEqualsWithDelta(17.0, $w('2025-01-03'), 1e-12);
    }

    public function testWithoutAModuleTheSplitStaysByDays(): void
    {
        $base = Registry::for('AT')->quantitySplit();
        self::assertSame('days', $base->billingMethod('gas', ['id' => 'm1'], '2025-01-01'));
        self::assertNull($base->billingDayWeights('gas', ['id' => 'm1'], '2025-01-01', '2026-01-01', fn(string $d): ?float => 5.0));
        self::assertNull($base->degreeDayWeights('2025-01-01', '2026-01-01', fn(string $d): ?float => 5.0), 'auch nicht, wenn ein Vertrag es wählt');
    }
}
