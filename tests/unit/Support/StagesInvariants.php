<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * v3.15.0 (K1) — Was in jeder Antwort von `POST /api/forecast/scenario/stages` gilt, unabhängig vom Haus: die Monate
 * ergeben das Jahr, die Energieträger ergeben die Stufe, und die Treppe geht auf, im Monat in ganzen Euro und im Jahr auf
 * den Cent. Gegen dieselbe Prüfung laufen die Fixture (Oberfläche, Bericht) und die echten Antworten.
 */
final class StagesInvariants
{
    /** @param array<string,mixed> $r Antwort */
    public static function check(array $r, string $name = ''): void
    {
        foreach ($r['stages'] as $key => $s) {
            if ($s === null || $s['eur_year'] === null) continue;
            $sum = array_sum(array_column($s['by_carrier'], 'eur_year'));
            Assert::assertEqualsWithDelta($s['eur_year'], $sum, 0.006, "$name $key: Energieträger ergeben das Jahr");
            Assert::assertSame((int)$s['eur_month'], (int)array_sum(array_column($s['by_carrier'], 'eur_month')), "$name $key: ganze Euro je Energieträger");
            Assert::assertEqualsWithDelta($s['eur_year'] / 12, $s['eur_month'], 0.51, "$name $key: Monat = Jahr ÷ 12, gerundet");
            Assert::assertSame(range(1, 12), array_column($s['months'], 'm'));
            Assert::assertEqualsWithDelta($s['eur_year'], array_sum(array_column($s['months'], 'eur')), 0.13, "$name $key: Monate ergeben das Jahr");
            foreach ($s['by_carrier'] as $c) {
                $col = array_map(fn($m) => $m['by_carrier'][$c['key']], $s['months']);
                Assert::assertEqualsWithDelta($c['eur_year'], array_sum(array_column($col, 'eur')), 0.13, "$name $key {$c['key']}: Monate (Euro)");
                Assert::assertEqualsWithDelta($c['qty'], array_sum(array_column($col, 'qty')), 1.3, "$name $key {$c['key']}: Monate (Menge)");
            }
            Assert::assertLessThanOrEqual($s['eur_year'] + 0.005, $s['eur_year_low'], "$name $key: untere Grenze");
            Assert::assertGreaterThanOrEqual($s['eur_year'] - 0.005, $s['eur_year_high'], "$name $key: obere Grenze");
        }
        // Treppe: von Stufe zu Stufe geht die Summe der Schritte genau auf; v3.15.0 (skw, L-SK5) — im Monat auf den Unterschied der
        // Jahresbeträge ÷ 12, gerundet (ScenarioStages::monthDelta), nicht auf den Unterschied der gerundeten Monate
        $month = null; $year = null; $from = null;
        foreach ($r['stairs'] as $x) {
            if ($x['kind'] === 'level') {
                if ($month !== null) {
                    Assert::assertSame(\Energietracker\Services\ScenarioStages::monthDelta($from, (float)$x['eur_year']), $month, "$name Treppe bis {$x['key']}: ganze Euro im Monat");
                    Assert::assertSame(round($year, 2), round((float)$x['eur_year'], 2), "$name Treppe bis {$x['key']}: Jahr auf den Cent");
                }
                $month = 0; $year = (float)$x['eur_year']; $from = $year;
                if (isset($r['stages'][$x['key']])) {
                    Assert::assertSame((int)$r['stages'][$x['key']]['eur_month'], (int)$x['eur_month'], "$name {$x['key']}: Treppe = Stufe");
                    Assert::assertSame(round((float)$r['stages'][$x['key']]['eur_year'], 2), round($year, 2));
                }
            } else {
                $month += (int)$x['eur_month']; $year += (float)$x['eur_year'];
            }
        }
        $m = $r['money'] ?? null;
        if ($m !== null && ($m['reason_code'] ?? null) === null) {
            Assert::assertEqualsWithDelta(array_sum(array_column($m['items'], 'eur')), $m['cost_eur'], 0.01, "$name: Posten ergeben die Anschaffung");
            Assert::assertEqualsWithDelta($m['cost_eur'] - $m['subsidy_eur'] - $m['avoided_eur'], $m['net_eur'], 0.01, "$name: netto");
            Assert::assertEqualsWithDelta($m['own_eur'] + $m['loan_eur'], $m['net_eur'], 0.01, "$name: Erspartes + Kredit");
            Assert::assertEqualsWithDelta($m['reference_eur_year'] - $m['with_eur_year'], $m['saving_eur_year'], 0.011, "$name: Ersparnis gegen den Vergleich");
            Assert::assertEqualsWithDelta(end($m['years'])['sum_eur'], $m['plus_eur'], 0.02, "$name: Verlauf endet beim Plus");
        }
        Assert::assertDoesNotMatchRegularExpression('/:-0(\.0+)?[,}\]]/', (string)json_encode($r), "$name: keine negative Null");
    }

    /** Form einer Antwort: Schlüssel und Typen, Listen nach ihrem ersten Element. */
    public static function shape(mixed $v): mixed
    {
        if (is_array($v)) {
            if (array_is_list($v)) return $v === [] ? [] : [self::shape($v[0])];
            return array_map(self::shape(...), $v);
        }
        return match (true) { is_int($v), is_float($v) => 'number', is_string($v) => 'string', is_bool($v) => 'boolean', default => 'null' };
    }
}
