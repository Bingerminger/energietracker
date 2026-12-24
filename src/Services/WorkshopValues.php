<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.15.0 (K2, E83) — Vorschläge der Werkstatt aus den Richtwerten des Länderkerns (CountryRules::workshopData). Reine
 * Rechnung ohne Dienste: Preis nach Größe, Ertrag bei bestem Dach, Dämmung aus der Physik. Was die Quelle nicht hergibt,
 * ist null (offen), nie geschätzt.
 *
 * ── Dämmung ─────────────────────────────────────────────────────────────
 *   Fläche      aus Wohnfläche und Gebäudetyp nach dem Flächenschätzverfahren des IWU (ENVELOPE); was die App nicht fragt,
 *               ist eine Annahme mit Spanne: 2 Vollgeschosse (1 bis 2), kompakter Grundriss (bis gestreckt), Dach nicht
 *               beheizt; Reihenhaus mit zwei Nachbarn (bis einem). Der Keller folgt der Einstellung `beheizter_keller`.
 *   U vorher    Pauschalwert der Baualtersklasse (U_BEFORE); Vorschlag ist die Bauart mit dem kleineren Wert (vorsichtig),
 *               abgeglichen mit dem gemessenen Wärmeverlust des Hauses (calibration, höchstens 1); die obere Grenze ist
 *               der größte Tabellenwert
 *   U nachher   Höchstwert bei Änderung (U_AFTER)
 *   Dämmstärke  d = λ · (1/U nachher − 1/U vorher)
 *   Ersparnis   Fläche · (U vorher − U nachher) · G20/15 · 24 h, als Anteil der gemessenen Heizwärme, begrenzt auf
 *               HEAT_PCT_MAX (nie mehr, als geheizt wird; `capped` sagt, dass begrenzt wurde)
 *   Kosten      Fläche · (fest + je cm · d) · Baupreisindex heute / Preisniveau der Kostenfunktion; Vorschlag ist die
 *               teuerste Ausführung (vorsichtig)
 * Jede Zahl kommt als [value, low, high].
 */
final class WorkshopValues
{
    /** Kreditlaufzeit, wenn keine eingegeben ist: Vorgabe der App (L-K2), keine Tatsache; Herkunft `default`. */
    public const LOAN_YEARS_DEFAULT = 10;
    /** Annahmen der Flächenschätzung (die App fragt sie nicht): Vollgeschosse als Vorschlag und als Spanne. */
    public const FLOORS = 2;
    public const FLOORS_RANGE = [1, 2];
    /** Gebäudetypen der App mit einer Schätzung der Hülle und ihre Nachbarn (Vorschlag zuerst). Wohnung, Mehrfamilienhaus: offen. */
    public const NEIGHBOURS = ['efh' => [0], 'rh' => [2, 1], 'reihenhaus' => [2, 1]];
    /** Bauteile der Dämmung; `top_floor` ist der Hebel „Dach dämmen“ der Rechnung, die anderen sind Vergleichswerte. */
    public const PARTS = ['top_floor', 'wall', 'cellar'];
    /** Gradtagzahl G20/15: Raumtemperatur und Heizgrenze (VDI 2067, DIN 4108-6, wie DeData::DEGREE_DAYS ohne Versatz). */
    public const G_ROOM = 20.0;
    public const G_LIMIT = 15.0;
    /** Obergrenze der Eingabe `invest.roof_heat_pct` (ScenarioStages::normalize). */
    public const HEAT_PCT_MAX = 80.0;

    /** Preis je Einheit aus Größenklassen [von, bis, Preis]; die erste schließt „von“ ein. Null außerhalb. */
    public static function band(array $bands, float $size): ?float
    {
        foreach ($bands as $i => [$from, $to, $price]) {
            if (($i === 0 ? $size >= $from : $size > $from) && $size <= $to) return (float)$price;
        }
        return null;
    }

    /**
     * Ertrag je kWp bei bestem Dach (Süden, beste Neigung) zur Einstrahlung auf die Waagerechte, linear zwischen den Orten
     * der Quelle, außerhalb mit dem Verhältnis des nächsten Orts. @param list<array{0:float,1:float}> $pairs [GHI, kWh/kWp]
     */
    public static function optimalYield(array $pairs, float $ghi): ?float
    {
        if ($pairs === [] || $ghi <= 0) return null;
        usort($pairs, fn($a, $b) => $a[0] <=> $b[0]);
        if ($ghi <= $pairs[0][0]) return $ghi * $pairs[0][1] / $pairs[0][0];
        $last = $pairs[count($pairs) - 1];
        if ($ghi >= $last[0]) return $ghi * $last[1] / $last[0];
        for ($i = 1; $i < count($pairs); $i++) {
            [$x0, $y0] = $pairs[$i - 1]; [$x1, $y1] = $pairs[$i];
            if ($ghi <= $x1) return $y0 + ($y1 - $y0) * ($ghi - $x0) / ($x1 - $x0);
        }
        return null;
    }

    /** Spalte der Baualtersklasse für ein Baujahr (`age_classes`: letztes Jahr je Klasse, null = offen nach oben). */
    public static function ageIndex(array $classes, int $year): int
    {
        foreach ($classes as $i => $last) if ($last === null || $year <= $last) return $i;
        return count($classes) - 1;
    }

    /** Dämmstärke in cm, um von U vorher auf U nachher zu kommen; 0, wenn das Bauteil schon besser ist. */
    public static function thicknessCm(float $uBefore, float $uAfter, float $lambda): float
    {
        return $uBefore <= $uAfter ? 0.0 : 100.0 * $lambda * (1.0 / $uAfter - 1.0 / $uBefore);
    }

    /**
     * Gradtagzahl G20/15 eines Jahres aus Heizgradtagen zur Heizgrenze 15 °C und der Zahl der Heiztage: G = HGT15 + 5 K ·
     * Heiztage. Die Heiztage sind die Ableitung der Heizgradtage nach der Grenze (HGT bei 15,5 minus HGT bei 14,5 °C).
     *
     * @param array<int,float> $at15 @param array<int,float> $below @param array<int,float> $above Monat → HGT
     */
    public static function degreeDays(array $at15, array $below, array $above): ?float
    {
        if (count($at15) !== 12 || count($below) !== 12 || count($above) !== 12) return null;
        $g = 0.0;
        for ($m = 1; $m <= 12; $m++) $g += $at15[$m] + (self::G_ROOM - self::G_LIMIT) * max(0.0, $above[$m] - $below[$m]);
        return $g;
    }

    /**
     * Fläche eines Bauteils aus der Wohnfläche (m²) für Geschosse, Grundriss und Nachbarn. `$basement` 1: Keller beheizt
     * (Einstellung `beheizter_keller`, Teilbeheizungsgrad f_KG): Er zählt als Geschoss (Gl. 7), seine Wände gegen Erdreich
     * gehen von der Fassade ab (Gl. 14, 15).
     */
    public static function area(array $env, string $part, float $living, int $floors, string $plan, int $neighbours, int $basement = 0): float
    {
        $n = $floors + $basement;
        $perFloor = $living / $n;
        $facade = (float)$env['p_facade'][$plan] * $perFloor + (float)$env['q_facade'][$neighbours];
        return match ($part) {
            'top_floor' => (float)$env['p_top_floor'] * $perFloor,
            'cellar'    => (float)$env['p_floor'] * $perFloor,
            'wall'      => max(0.0, $n * $facade - 0.5 * $basement * $facade - (float)$env['p_window'] * $living),
        };
    }

    /**
     * Abgleich mit der Messung: Wärmeverlust des Hauses aus der gemessenen Heizwärme (H = Wärme / (G20/15 · 24 h)) gegen den
     * der gedämmten Bauteile nach Tabelle (Σ Fläche · kleinster Pauschalwert; ohne Fenster und Lüftung, also eher zu klein).
     * Liegt die Messung darunter, sind die Bauteile besser als die Tabelle; der Faktor (höchstens 1) senkt die U-Werte vorher
     * im Vorschlag. So spart der Vorschlag nie mehr, als das Haus über diese Bauteile verliert (Konzept 4: gemessen vor Tabelle).
     * Null ohne Heizwärme oder Fläche.
     *
     * @param array<string,mixed> $d workshopData
     */
    public static function calibration(array $d, float $living, string $type, int $year, float $degreeDays, ?float $heatKwh, int $basement = 0): ?float
    {
        $nb = self::NEIGHBOURS[$type] ?? null; $env = $d['ENVELOPE'] ?? null; $ub = $d['U_BEFORE'] ?? null;
        if ($nb === null || $env === null || $ub === null || $heatKwh === null || $heatKwh <= 0 || $degreeDays <= 0 || $living <= 0) return null;
        $col = self::ageIndex($ub['age_classes'], $year);
        $table = 0.0;
        foreach (self::PARTS as $p) {
            if ($p === 'cellar' && $basement > 0) continue;
            $us = array_filter(array_map(fn($row) => $row[$col], $ub[$p]), fn($u) => $u !== null);
            if ($us !== []) $table += self::area($env, $p, $living, self::FLOORS, 'compact', $nb[0], $basement) * min($us);
        }
        if ($table <= 0) return null;
        $measured = $heatKwh * 1000.0 / ($degreeDays * 24.0);
        return min(1.0, $measured / $table);
    }

    /**
     * Dämmung eines Bauteils: Fläche, U-Werte, Dämmstärke, Ersparnis an Wärme (kWh im Normaljahr), Anteil an der gemessenen
     * Heizwärme, Kosten; je [value, low, high]. Null, wenn eine Angabe fehlt (Gebäudetyp ohne Schätzung, keine Werte).
     * `$k` ist der Abgleich mit der Messung (calibration): Er gilt für Vorschlag und untere Grenze, die obere bleibt die Tabelle.
     * Bei beheiztem Keller ist die Kellerdecke keine Grenze der Wärme mehr: null.
     *
     * @param array<string,mixed> $d workshopData
     * @return array<string,mixed>|null
     */
    public static function insulation(array $d, string $part, float $living, string $type, int $year, float $degreeDays, ?float $heatKwh, float $k = 1.0, int $basement = 0): ?array
    {
        $nb = self::NEIGHBOURS[$type] ?? null;
        $env = $d['ENVELOPE'] ?? null; $ub = $d['U_BEFORE'] ?? null; $ua = $d['U_AFTER'][$part] ?? null;
        $costs = $d['INSULATION_COSTS'][$part] ?? null; $idx = $d['PRICE_INDEX'] ?? null;
        if ($nb === null || $env === null || $ub === null || $ua === null || $costs === null || $idx === null || $living <= 0) return null;
        if ($part === 'cellar' && $basement > 0) return null;
        $col = self::ageIndex($ub['age_classes'], $year);
        $us = array_values(array_filter(array_map(fn($row) => $row[$col], $ub[$part]), fn($u) => $u !== null));
        if ($us === []) return null;
        $u = [min($us) * $k, min($us) * $k, max($us)];

        $areas = [];
        foreach (self::FLOORS_RANGE as $f) foreach (array_keys($env['p_facade']) as $plan) foreach ($nb as $n) $areas[] = self::area($env, $part, $living, $f, $plan, $n, $basement);
        $a = [self::area($env, $part, $living, self::FLOORS, 'compact', $nb[0], $basement), min($areas), max($areas)];

        $cm = array_map(fn($x) => self::thicknessCm($x, (float)$ua, (float)$ub['lambda']), $u);
        $save = fn(float $area, float $u0): float => $area * max(0.0, $u0 - (float)$ua) * $degreeDays * 24.0 / 1000.0;
        $kwh = [$save($a[0], $u[0]), $save($a[1], $u[1]), $save($a[2], $u[2])];

        $factor = (float)$idx['latest'] / (array_sum($idx['base']) / count($idx['base']));
        $cost = fn(float $area, array $fn, float $thick): float => $thick > 0 ? $area * ($fn[0] + $fn[1] * $thick) * $factor : 0.0;
        $cheap = $costs[0]; $dear = $costs[count($costs) - 1];
        $eur = [$cost($a[0], $dear, $cm[0]), $cost($a[1], $cheap, $cm[1]), $cost($a[2], $dear, $cm[2])];

        $pct = null; $capped = false;
        if ($heatKwh !== null && $heatKwh > 0) {
            $pct = array_map(function (float $x) use ($heatKwh, &$capped): float {
                // nie mehr gespart, als geheizt wird; die Eingabe erlaubt höchstens HEAT_PCT_MAX
                $p = 100.0 * $x / $heatKwh;
                if ($p > self::HEAT_PCT_MAX) $capped = true;
                return min(self::HEAT_PCT_MAX, max(0.0, $p));
            }, $kwh);
        }
        return ['part' => $part, 'age_class' => $col, 'area_m2' => $a, 'u_before' => $u, 'u_table' => [min($us), max($us)], 'calibration' => $k,
                'u_after' => (float)$ua, 'thickness_cm' => $cm, 'saving_kwh' => $kwh, 'heat_pct' => $pct, 'capped' => $capped, 'eur' => $eur,
                'needed' => $cm[0] > 0, 'price_factor' => $factor, 'degree_days' => $degreeDays];
    }
}
