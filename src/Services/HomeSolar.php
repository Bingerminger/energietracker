<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.15.0 (K1, E83) — Sonne, Speicher und neue Lasten eines Hauses, Stunde für Stunde über ein Jahr: reine Bausteine.
 *
 * Grundlage ist ein Stundenraster (`grid`): je Stunde der Netzbezug `r` und die Einspeisung `e` des Hauses, wie es ist, sein
 * Verbrauch `c`, der Anteil der Stunde an der Sonne des Jahres `sun` und Gewichte für Wärmepumpe und E-Auto im Tag. Es
 * kommt aus den eigenen Viertelstunden oder, ohne sie, aus zwei benannten Tagesgängen (SHAPES, E80: kein
 * Standardlastprofil), dann als Spanne; für die Grenzen der Spanne zählt ein dritter mit (EDGE_SHAPES, v3.15.0 K1-2). Gezählt wird
 * am Ende nur die Änderung gegen dasselbe Raster ohne Änderung.
 *
 * Je Stunde, in dieser Reihenfolge (wie ScenarioPv::simulateSlots):
 *   weniger Verbrauch  Faktor je Monat auf den Verbrauch: erst sinkt der Netzbezug, der Rest geht mehr ins Netz
 *   neue Last          nimmt erst den Sonnenstrom, der sonst ins Netz ginge, den Rest aus dem Netz
 *   mehr Sonne         deckt erst den Netzbezug, der Rest geht ins Netz
 *   Speicher           lädt aus der Einspeisung, entlädt in den Netzbezug; Leistung BATTERY_C_RATE × Kapazität, Verluste beim
 *                      Entladen (BATTERY_EFFICIENCY), leer am 1. Januar
 */
final class HomeSolar
{
    /**
     * Tagesgänge ohne eigene Viertelstunden: gleichmäßig, und abends doppelt (17 bis 21 Uhr, wie beim dynamischen Tarif).
     * Annahme, keine Messung: Der erste ist für die Sonne günstig, der zweite ungünstig.
     */
    public const SHAPES = ['even', 'evening'];
    /**
     * v3.15.0 (K1-2, Punkt 5, Lead F6 A) — Tagesgänge nur für die Grenzen der Spanne, nicht für die Mitte: `away` tagsüber weg (von
     * AWAY_FROM bis AWAY_TO Uhr ein Viertel, sonst gleichmäßig), ungünstig für die Sonne. Annahme, keine Messung.
     */
    public const EDGE_SHAPES = ['away'];
    public const AWAY_FROM = 8;
    public const AWAY_TO = 17;
    public const AWAY_WEIGHT = 0.25;
    /** Ertrag je kWp = Einstrahlung auf die Waagerechte (kWh/m²) × dieser Faktor: Neigung +, Verluste − (Annahme). */
    public const YIELD_PER_RADIATION = 0.9;
    /** Ein Balkonkraftwerk bringt je kWp weniger als ein Dach: senkrecht, oft verschattet (Annahme). */
    public const PLUG_FACTOR = 0.7;
    /** Leistung eines Balkonkraftwerks, wenn keine angegeben ist (kWp): die Grenze des Wechselrichters. */
    public const PLUG_KWP = 0.8;

    /** @return list<float> Anteile der 24 Stunden eines Tages, Summe 1 */
    public static function shape(string $name): array
    {
        $w = [];
        for ($h = 0; $h < 24; $h++) {
            $evening = $h * 60 >= DynamicTariffService::EVENING_FROM_MINUTE && $h * 60 < DynamicTariffService::EVENING_TO_MINUTE;
            $away = $name === 'away' && $h >= self::AWAY_FROM && $h < self::AWAY_TO;
            $w[] = $name === 'evening' && $evening ? DynamicTariffService::EVENING_WEIGHT : ($away ? self::AWAY_WEIGHT : 1.0);
        }
        $s = array_sum($w);
        return array_map(fn($x) => $x / $s, $w);
    }

    /**
     * Sonne im Tag: Anteile der Stunden einer Uhr, Summe 1. Tageslänge aus Breite und Datum, dazwischen ein Kosinus hoch 1,5
     * (Annahme: morgens und abends steht die Sonne flach), Höchststand nach Länge und Sommerzeit.
     *
     * @return list<float>
     */
    public static function sunHours(int $dayOfYear, float $lat, float $lon, bool $summerTime): array
    {
        $decl = deg2rad(-23.44) * cos(2 * M_PI * ($dayOfYear + 10) / 365.0);
        $x = max(-1.0, min(1.0, -tan(deg2rad(max(-66.0, min(66.0, $lat)))) * tan($decl)));
        $len = max(1.0, 24.0 / M_PI * acos($x));
        $noon = 12.0 + (15.0 - $lon) / 15.0 + ($summerTime ? 1.0 : 0.0);
        $w = [];
        for ($h = 0; $h < 24; $h++) {
            $p = ($h + 0.5 - $noon) / $len;
            $w[] = abs($p) < 0.5 ? cos(M_PI * $p) ** 1.5 : 0.0;
        }
        $s = array_sum($w);
        return $s > 0 ? array_map(fn($v) => $v / $s, $w) : array_fill(0, 24, 1 / 24);
    }

    /**
     * Netzbezug und Einspeisung je Stunde nach weniger Verbrauch und neuen Lasten.
     *
     * @param array<string,mixed> $g      Raster: `m`, `d` (Tag), `r`, `e`, `c`, `hw` (Gewicht Heizung im Tag), `ew` (Laden im Tag)
     * @param array<int,float> $factor    je Monat der Anteil des Verbrauchs, der bleibt (1 = unverändert)
     * @param array<int,float>|null $heat je Tag Strom der Wärmepumpe fürs Heizen (kWh), null ohne
     * @param array<int,float>|null $water je Tag fürs Warmwasser
     * @param array<int,float>|null $ev   je Monat Strom fürs Laden (kWh)
     * @return array{r:list<float>,e:list<float>}
     */
    public static function residual(array $g, array $factor, ?array $heat, ?array $water, ?array $ev): array
    {
        $r = $g['r']; $e = $g['e']; $c = $g['c']; $M = $g['m']; $D = $g['d']; $hw = $g['hw']; $ew = $g['ew'];
        $perDay = $g['hours']; $daysIn = $g['days_in'];
        $same = true;
        foreach ($factor as $f) if (abs($f - 1.0) > 1e-12) { $same = false; break; }
        if ($same && $heat === null && $ev === null) return ['r' => $r, 'e' => $e];
        foreach ($M as $t => $m) {
            if (!$same) {
                $cut = $c[$t] * (1.0 - $factor[$m]);
                if ($cut <= $r[$t]) $r[$t] -= $cut; else { $e[$t] += $cut - $r[$t]; $r[$t] = 0.0; }
            }
            $load = 0.0;
            if ($heat !== null) { $d = $D[$t]; $load = ($heat[$d] ?? 0.0) * $hw[$t] + ($water[$d] ?? 0.0) / $perDay[$d]; }
            if ($ev !== null) $load += $ev[$m] / $daysIn[$m] * $ew[$t];
            if ($load > 0.0) {
                $x = $load < $e[$t] ? $load : $e[$t];
                $e[$t] -= $x; $r[$t] += $load - $x;
            }
        }
        return ['r' => $r, 'e' => $e];
    }

    /**
     * Netzbezug und Einspeisung je Monat mit neuer Erzeugung und neuem Speicher.
     *
     * @param array<string,mixed> $g Raster (`m`, `sun`)
     * @param array{r:list<float>,e:list<float>} $re residual()
     * @param float $yield Erzeugung der neuen Anlage im Jahr (kWh)
     * @param float $battery Kapazität des neuen Speichers (kWh)
     * @param float|null $feedCap v3.15.0 (K1-2, Punkt 6) — höchstens so viel mehr Einspeisung je Stunde (kWh) durch die neue Anlage
     *        (Grenze der Einspeisung, EEG 2027); was darüber liegt, geht nach dem Speicher verloren (`cut`)
     * @param float|null $genCap v3.15.0 (K1-2, Punkt 9) — höchstens so viel Erzeugung der neuen Anlage je Stunde (kWh): der Wechselrichter
     *        eines Balkonkraftwerks (800 VA, Annahme: 800 W); was darüber liegt, erzeugt er nicht (`clipped`)
     * @return array{import:array<int,float>,feed:array<int,float>,cut:array<int,float>,clipped:array<int,float>}
     */
    public static function run(array $g, array $re, float $yield, float $battery, ?float $feedCap = null, ?float $genCap = null): array
    {
        $r = $re['r']; $e = $re['e']; $sun = $g['sun'];
        $imp = $feed = $cut = $clipped = array_fill(1, 12, 0.0);
        $eta = ScenarioPv::BATTERY_EFFICIENCY; $p = $battery * ScenarioPv::BATTERY_C_RATE; $soc = 0.0;
        foreach ($g['m'] as $t => $m) {
            $a = $r[$t]; $b = $e[$t];
            if ($yield > 0.0 && $sun[$t] > 0.0) {
                $new = $yield * $sun[$t];
                if ($genCap !== null && $new > $genCap) { $clipped[$m] += $new - $genCap; $new = $genCap; }
                if ($new < $a) $a -= $new; else { $b += $new - $a; $a = 0.0; }
            }
            if ($battery > 0.0) {
                if ($b > 0.0) {
                    $x = $b < $p ? $b : $p;
                    if ($x > $battery - $soc) $x = $battery - $soc;
                    $soc += $x; $b -= $x;
                }
                if ($a > 0.0 && $soc > 0.0) {
                    $x = $a < $p ? $a : $p;
                    if ($x > $soc * $eta) $x = $soc * $eta;
                    $soc -= $x / $eta; $a -= $x;
                }
            }
            if ($feedCap !== null && $b > $e[$t] + $feedCap) { $cut[$m] += $b - $e[$t] - $feedCap; $b = $e[$t] + $feedCap; }
            $imp[$m] += $a; $feed[$m] += $b;
        }
        return ['import' => $imp, 'feed' => $feed, 'cut' => $cut, 'clipped' => $clipped];
    }
}
