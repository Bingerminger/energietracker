<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

/**
 * v3.15.0 (F1045) — Handrechnung der Mengenaufteilung mit veröffentlichten Werten (Vorklärung P3 §4.1), nicht mit
 * App-Daten: Monatssummen der Gradtagzahl G20/15 eines Jahres an einer Station aus dem Merkblatt eines Netzbetreibers
 * (Summe 3.789,8; mit + 2 je Tag 4.519,8). Die Tagestemperaturen sind so gebaut, dass jeder Monat genau seine Summe
 * trifft: ist das Monatsmittel über 5 Gradtagen je Tag, haben alle Tage dasselbe Tagesmittel (unter 15 °C); sonst
 * gibt es so viele Heiztage, dass jeder über 5 Gradtage hat, und warme Tage (18 °C, Gradtagzahl 0) für den Rest.
 * Nur für Jahre ohne 29. Februar (die Tabelle kennt einen Februar mit 28 Tagen).
 */
final class DegreeDayTable
{
    /** Monatssummen der Gradtagzahl (ohne + 2) */
    public const MONTHLY_GT = [1 => 553.1, 2 => 523.7, 3 => 540.2, 4 => 297.1, 5 => 220.6, 6 => 137.5,
        7 => 52.7, 8 => 63.0, 9 => 192.5, 10 => 253.0, 11 => 465.8, 12 => 490.6];

    /** Σ Gt,m eines Jahres: 3.789,8 + 2 × 365 */
    public const YEAR_GTM = 4519.8;

    /** @return array<string,float> Tag → Tagesmittel in [$from, $toExcl) */
    public static function means(string $from, string $toExcl): array
    {
        $out = [];
        for ($d = new \DateTimeImmutable($from . ' 12:00:00'); ($day = $d->format('Y-m-d')) < $toExcl; $d = $d->modify('+1 day')) {
            if ($d->format('m-d') === '02-29') throw new \LogicException('DegreeDayTable: nur Jahre ohne 29. Februar');
            $n = (int)$d->format('t');
            $s = self::MONTHLY_GT[(int)$d->format('n')];
            if ($s / $n > 5.0) { $out[$day] = 20.0 - $s / $n; continue; }
            $k = (int)floor(($s - 1e-9) / 5.0);
            $out[$day] = (int)$d->format('j') <= $k ? 20.0 - $s / $k : 18.0;
        }
        return $out;
    }

    /** @return array<string,array{avg:float,min:float,max:float}> für temperatures.json */
    public static function temperatures(string $from, string $toExcl): array
    {
        $out = [];
        foreach (self::means($from, $toExcl) as $d => $t) $out[$d] = ['avg' => $t, 'min' => $t - 3.0, 'max' => $t + 3.0];
        return $out;
    }
}
