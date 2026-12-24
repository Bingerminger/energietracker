<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.15.0 (K1, E83, Konzept 7a) — Heizflächen, Vorlauf und Arbeitszahl: reine Bausteine ohne Daten.
 *
 * Wie gut eine Luft-Wärmepumpe läuft, hängt am Vorlauf, und der hängt an den Heizflächen. Je Tag:
 *
 *   Last        φ = (Raum − außen) ÷ (Raum − Auslegung) × Lastfaktor (gedämmtes Haus: kleiner)
 *   Heizfläche  Q ∝ (Übertemperatur)^n, also Übertemperatur = Übertemperatur der Auslegung × φ^(1/n)
 *   Vorlauf     Raum + Übertemperatur + halbe Spreizung × φ, Rücklauf mit minus (gleicher Volumenstrom)
 *   Arbeitszahl Güte × Carnot(Vorlauf, außen), mindestens 1 (ScenarioDelivery::carnot)
 *
 * Die Güte ist auf die Jahresarbeitszahl der App geeicht (ScenarioDelivery::ASSUMED['jaz'], 3,0): Größere Heizkörper 55/45
 * ergeben in diesem Haus genau diesen Wert, alte Heizkörper weniger, eine Fußbodenheizung mehr.
 *
 * Die Wärme eines Monats verteilt sich auf seine Tage: die Heizung nach Heizgradtagen unter der Heizgrenze der App, das
 * Warmwasser gleichmäßig. Grundlage sind gemessene Tage, weil ein geglättetes Normal keine kalten Tage kennt und der
 * Hybrid genau an ihnen hängt.
 *
 * Nicht enthalten: Abtauen, Taktverluste, Leistung, die mit der Außentemperatur sinkt. Die Leistungsgrenze (v3.15.0, K1-2) rechnet
 * mit Tagesmitteln und einer festen Leistung, den Heizstab nur, wenn die Wärmepumpe allein heizt. Das ersetzt keine Heizlast nach
 * DIN EN 12831.
 */
final class HeatingPhysics
{
    /**
     * Auslegung der Heizflächen (Vorlauf, Rücklauf bei DESIGN) und Exponent n. Die Temperaturpaare sind die üblichen
     * Bezeichnungen der Bauarten, die Exponenten die üblichen Werte für Plattenheizkörper und Fußbodenheizung. Annahme: Die
     * Normen (DIN EN 442, DIN EN 1264) sind nicht frei zugänglich, belegt ist der Wert nur aus zweiter Hand.
     */
    public const SURFACES = [
        'old'   => ['flow' => 75.0, 'return' => 65.0, 'n' => 1.3],
        'large' => ['flow' => 55.0, 'return' => 45.0, 'n' => 1.3],
        'floor' => ['flow' => 35.0, 'return' => 28.0, 'n' => 1.1],
    ];
    /** Heizfläche, an der die Jahresarbeitszahl der App gilt (Annahme). */
    public const REFERENCE_SURFACE = 'large';
    /** Raumtemperatur und Außentemperatur der Auslegung in °C (Annahme, die Norm nennt sie je Ort). */
    public const ROOM = 20.0;
    public const DESIGN = -12.0;
    /** Höchster Vorlauf, den die Wärmepumpe im Hybrid liefert (Annahme, Konzept 7a). */
    public const HP_FLOW_MAX = 55.0;
    /** Betriebsweisen: nur Wärmepumpe, Hybrid „immer das Günstigere“, Hybrid „Wärmepumpe so oft wie möglich“. */
    public const MODES = ['heat_pump', 'hybrid_cheapest', 'hybrid_max'];

    /**
     * Vorlauf und Rücklauf bei einer Außentemperatur.
     *
     * @param float $load Lastfaktor: 1 das Haus, wie es ist, 0,85 mit 15 % weniger Heizwärme an denselben Heizflächen
     * @param float $room Raumtemperatur (1 Grad weniger: 19)
     * @return array{flow:float,return:float}
     */
    public static function flow(string $surface, float $out, float $load = 1.0, float $room = self::ROOM): array
    {
        $s = self::SURFACES[$surface];
        $phi = max(0.0, ($room - $out) / (self::ROOM - self::DESIGN)) * $load;
        $over = ($s['flow'] + $s['return']) / 2.0 - self::ROOM;
        $mean = $room + $over * $phi ** (1.0 / $s['n']);
        $half = ($s['flow'] - $s['return']) / 2.0 * $phi;
        return ['flow' => $mean + $half, 'return' => $mean - $half];
    }

    /** Arbeitszahl bei einem Vorlauf (°C) und einer Außentemperatur. */
    public static function cop(float $quality, float $flow, float $out): float
    {
        return max(1.0, $quality * ScenarioDelivery::carnot($flow, $out));
    }

    /**
     * Umschaltpunkt: Ab dieser Arbeitszahl ist Wärme aus Strom billiger als aus dem Kessel (Strompreis ÷ Brennstoffpreis ×
     * Nutzungsgrad). Preise je kWh, ohne Grundpreis.
     */
    public static function breakEven(float $powerEur, float $fuelEur, float $efficiency): float
    {
        return $fuelEur > 0 ? $powerEur * $efficiency / $fuelEur : INF;
    }

    /**
     * v3.15.0 (K1-2, Punkt 3) — Umschaltpunkt mit eigener Sonne: Der Anteil `$sunShare` des Stroms der Wärmepumpe kommt aus eigener
     * Sonne und kostet, was die Einspeisung gebracht hätte (`$sunEur` je kWh), der Rest den Netzpreis.
     */
    public static function breakEvenWithSun(float $powerEur, float $fuelEur, float $efficiency, float $sunShare, float $sunEur): float
    {
        return self::breakEven($sunShare * $sunEur + (1.0 - $sunShare) * $powerEur, $fuelEur, $efficiency);
    }

    /**
     * Tage mit ihren Anteilen am Monat: Heizung nach Heizgradtagen, Warmwasser gleichmäßig.
     *
     * @param list<array{date:string,t:float}> $days
     * @return array{date:list<string>,m:list<int>,t:list<float>,heat:list<float>,even:list<float>,years:int}
     */
    public static function days(array $days, float $limit): array
    {
        $hdd = array_fill(1, 12, 0.0); $n = array_fill(1, 12, 0); $years = [];
        $out = ['date' => [], 'm' => [], 't' => [], 'heat' => [], 'even' => [], 'years' => 0];
        foreach ($days as $d) {
            $m = (int)substr($d['date'], 5, 2);
            $years[substr($d['date'], 0, 4)] = true;
            $hdd[$m] += max(0.0, $limit - $d['t']); $n[$m]++;
        }
        foreach ($days as $d) {
            $m = (int)substr($d['date'], 5, 2);
            $out['date'][] = $d['date']; $out['m'][] = $m; $out['t'][] = (float)$d['t'];
            $out['even'][] = 1.0 / $n[$m];
            $out['heat'][] = $hdd[$m] > 0 ? max(0.0, $limit - $d['t']) / $hdd[$m] : 1.0 / $n[$m];
        }
        $out['years'] = count($years);
        return $out;
    }

    /**
     * Güte, mit der eine Heizfläche im Jahr genau `$jaz` ergibt (nur Wärmepumpe).
     *
     * @param array<string,mixed> $days days()
     * @param array<int,float> $heat  Heizwärme je Monat (kWh)
     * @param array<int,float> $water Wärme fürs Warmwasser je Monat (kWh)
     */
    public static function quality(array $days, array $heat, array $water, float $jaz, string $surface = self::REFERENCE_SURFACE): float
    {
        $sum = 0.0; $rel = 0.0;
        foreach ($days['t'] as $i => $t) {
            $m = $days['m'][$i];
            $h = $heat[$m] * $days['heat'][$i]; $w = $water[$m] * $days['even'][$i];
            $sum += $h + $w;
            $rel += $h / ScenarioDelivery::carnot(self::flow($surface, $t)['flow'], $t) + $w / ScenarioDelivery::carnot(ScenarioDelivery::HOT_WATER_FLOW, $t);
        }
        return $rel > 0 ? $jaz * $rel / $sum : 0.0;
    }

    /**
     * Wärme des Hauses auf Wärmepumpe und Kessel verteilen, Tag für Tag.
     *
     *   heat_pump        alles aus der Wärmepumpe, auch über HP_FLOW_MAX (dann mit schlechter Arbeitszahl)
     *   hybrid_cheapest  je Tag die Wärmepumpe, wenn ihre Arbeitszahl den Umschaltpunkt des Monats erreicht
     *   hybrid_max       je Tag so viel wie möglich aus der Wärmepumpe
     * Im Hybrid liefert sie höchstens HP_FLOW_MAX. Braucht die Heizfläche mehr, hebt die Wärmepumpe vom Rücklauf bis dahin
     * und der Kessel den Rest (Vorwärmung): Anteil = (HP_FLOW_MAX − Rücklauf) ÷ (Vorlauf − Rücklauf).
     *
     * @param array<string,mixed> $days days()
     * @param array<int,float> $heat
     * @param array<int,float> $water
     * v3.15.0 (K1-2, Punkt 4) — Leistung der Wärmepumpe (`$maxKw`, Wärme in kW bei der Auslegung, Annahme: an allen Tagen gleich):
     * je Tag höchstens Leistung × 24 h, zuerst bekommt das Warmwasser, dann die Raumwärme. Was darüber liegt, liefert im Hybrid der
     * Kessel, allein der Heizstab (Strom mit Arbeitszahl 1, `rod`). Tagesmittel: Spitzen innerhalb eines Tags sind nicht gerechnet.
     *
     * @param array<int,float> $breakEven Umschaltpunkt je Monat
     * @return array{power:array<int,float>,boiler:array<int,float>,hp_heat:float,hp_power:float,jaz:?float,share:float,day_heat:list<float>,day_water:list<float>,rod:float,rod_month:array<int,float>,capped:float,capped_days:int,day_hp_heat:list<float>}
     */
    public static function split(array $days, array $heat, array $water, string $mode, string $surface, float $quality,
        float $load = 1.0, float $room = self::ROOM, array $breakEven = [], ?float $maxKw = null, ?array $table = null): array
    {
        // v3.15.0 (k7b) — Vorlauf und Arbeitszahlen je Tag aus dayTable(); eine mitgegebene Tabelle gilt nur für dieselben Eingaben
        if ($table === null || $table['for'] !== self::tableFor($days, $surface, $quality, $load, $room)) $table = self::dayTable($days, $surface, $quality, $load, $room);
        $power = $boiler = $rodMonth = array_fill(1, 12, 0.0);
        $dayHeat = $dayWater = $dayHp = [];
        $hpHeat = 0.0; $hpPower = 0.0; $all = 0.0; $rod = 0.0; $capped = 0.0; $cappedDays = 0;
        foreach ($days['t'] as $i => $t) {
            $m = $days['m'][$i];
            $dayHeat[$i] = $dayWater[$i] = $dayHp[$i] = 0.0;
            $parts = [];
            foreach ([[$heat[$m] * $days['heat'][$i], $table['flow'][$i], $table['return'][$i], true, $table['cop_flow'][$i]],
                      [$water[$m] * $days['even'][$i], ScenarioDelivery::HOT_WATER_FLOW, 0.0, false, $table['cop_water'][$i]]] as [$q, $flow, $return, $room_, $cop]) {
                if ($q <= 0.0) continue;
                $all += $q;
                $part = 1.0; $at = $flow;
                if ($mode !== 'heat_pump') {
                    if ($flow > self::HP_FLOW_MAX + 1e-9) {
                        $at = self::HP_FLOW_MAX; $cop = $table['cop_max'][$i];
                        $part = $flow > $return ? max(0.0, min(1.0, (self::HP_FLOW_MAX - $return) / ($flow - $return))) : 0.0;
                    }
                    if ($part > 0.0 && $mode === 'hybrid_cheapest' && $cop < ($breakEven[$m] ?? INF)) $part = 0.0;
                }
                $parts[] = [$q, $q * $part, $at, $room_, $cop];
            }
            if ($maxKw !== null) {
                // die Wärme eines Monats verteilt sich auf seine Tage aller gemessenen Jahre: je Tag ist es ein Anteil 1 ÷ Jahre
                $over = array_sum(array_column($parts, 1)) - $maxKw * 24.0 / max(1, (int)($days['years'] ?? 1));
                if ($over > 1e-9) {
                    $cappedDays++;
                    // die Raumwärme gibt zuerst ab, das Warmwasser zuletzt
                    foreach ([true, false] as $first) foreach ($parts as $j => $p) {
                        if ($over <= 1e-12 || $p[3] !== $first) continue;
                        $cut = min($over, $p[1]); $parts[$j][1] -= $cut; $over -= $cut; $capped += $cut;
                    }
                }
            }
            foreach ($parts as [$q, $h, $at, $room_, $cop]) {
                if ($h > 0.0) {
                    $e = $h / $cop;
                    $hpHeat += $h; $hpPower += $e; $power[$m] += $e; $dayHp[$i] += $h;
                    if ($room_) $dayHeat[$i] = $e; else $dayWater[$i] = $e;
                }
                if ($mode === 'heat_pump' && $q - $h > 1e-12) {
                    // allein reicht die Wärmepumpe nicht: der Heizstab (Arbeitszahl 1)
                    $x = $q - $h; $rod += $x; $rodMonth[$m] += $x; $power[$m] += $x;
                    if ($room_) $dayHeat[$i] += $x; else $dayWater[$i] += $x;
                    continue;
                }
                $boiler[$m] += $q - $h;
            }
        }
        return ['power' => $power, 'boiler' => $boiler, 'hp_heat' => $hpHeat, 'hp_power' => $hpPower, 'jaz' => $hpPower > 0 ? $hpHeat / $hpPower : null,
                'share' => $all > 0 ? $hpHeat / $all : 0.0, 'day_heat' => $dayHeat, 'day_water' => $dayWater,
                'rod' => $rod, 'rod_month' => $rodMonth, 'capped' => $capped, 'capped_days' => (int)round($cappedDays / max(1, (int)($days['years'] ?? 1))), 'day_hp_heat' => $dayHp];
    }

    /**
     * v3.15.0 (k7b) — Was split() je Tag braucht und nicht vom Umschaltpunkt abhängt: Vor- und Rücklauf der Heizfläche und die
     * Arbeitszahl am Vorlauf, an HP_FLOW_MAX und am Warmwasser (dieselben Aufrufe von flow() und cop()). Die Suche teilt sie für
     * alle Größen der PV einer Heizung (Laufzeit); `for` sagt, für welche Eingaben sie gilt.
     *
     * @param array<string,mixed> $days days()
     * @return array{for:list<mixed>,flow:list<float>,return:list<float>,cop_flow:list<float>,cop_max:list<float>,cop_water:list<float>}
     */
    public static function dayTable(array $days, string $surface, float $quality, float $load = 1.0, float $room = self::ROOM): array
    {
        $out = ['for' => self::tableFor($days, $surface, $quality, $load, $room), 'flow' => [], 'return' => [], 'cop_flow' => [], 'cop_max' => [], 'cop_water' => []];
        foreach ($days['t'] as $i => $t) {
            $f = self::flow($surface, $t, $load, $room);
            $out['flow'][$i] = $f['flow']; $out['return'][$i] = $f['return'];
            $out['cop_flow'][$i] = self::cop($quality, $f['flow'], $t);
            $out['cop_max'][$i] = self::cop($quality, self::HP_FLOW_MAX, $t);
            $out['cop_water'][$i] = self::cop($quality, ScenarioDelivery::HOT_WATER_FLOW, $t);
        }
        return $out;
    }

    /** Wofür eine Tabelle gilt: Heizfläche, Güte, Last, Raum und die Tage (Zahl und Summe der Temperaturen). @return list<mixed> */
    private static function tableFor(array $days, string $surface, float $quality, float $load, float $room): array
    {
        return [$surface, $quality, $load, $room, count($days['t']), array_sum($days['t'])];
    }

    /** Außentemperatur (halbe Grad), ab der die Wärmepumpe im Hybrid das Heizen übernimmt; null: nie. */
    public static function switchTemperature(string $surface, float $quality, float $breakEven, float $load = 1.0, float $room = self::ROOM): ?float
    {
        for ($t = -15.0; $t <= 18.0; $t += 0.5) {
            $f = self::flow($surface, $t, $load, $room)['flow'];
            if ($f <= self::HP_FLOW_MAX + 1e-9 && self::cop($quality, $f, $t) >= $breakEven) return $t;
        }
        return null;
    }

    /**
     * Heizlast (kW) bei der Auslegung aus dem Verbrauch: Heizwärme je Gradtag × (Heizgrenze − Auslegung). Ein Vorschlag für
     * die Größe, keine Heizlast nach Norm.
     */
    public static function heatLoadKw(float $heatKwh, float $hddYear, float $limit): ?float
    {
        return $hddYear > 0 ? $heatKwh / ($hddYear * 24.0) * ($limit - self::DESIGN) : null;
    }
}
