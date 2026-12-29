<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.15.0 (K1, E83) — Geld über die Zeit: Erspartes, Kredit oder beides, Monat für Monat. Reine Bausteine.
 *
 * Verglichen werden zwei Wege, die sich nur in der Anschaffung unterscheiden: das Haus nach dem Sparen (der Vergleich) und
 * dasselbe Haus mit der neuen Technik. Die Summe beginnt bei −Erspartes und wächst jeden Monat um
 *   Kosten des Vergleichs − Kosten mit der Technik − Rate − Wartung − Ersatz.
 * Die Kosten eines Jahres verteilen sich gleichmäßig auf seine Monate; v3.15.0 (co2w) mit CO₂-Szenario zählt in beiden Kosten
 * ab dem Szenariojahr der Aufschlag auf Gas und Heizöl (Gruppe CO2_GROUP). „Bezahlt gemacht“ ist der erste Monat, ab dem die
 * Summe nie wieder unter null fällt; die Rate zählt dabei mit, also ist auch der Kredit samt Zinsen getilgt.
 * v3.15.1 (#144) — das Plus nach dem Verlauf zieht ab, was von einem längeren Kredit dann noch offen ist (`rest_debt_eur`).
 */
final class ScenarioMoney
{
    /** Womit bezahlt wird: nur Erspartes, nur Kredit, Erspartes und der Rest Kredit. */
    public const MODES = ['own', 'loan', 'mix'];
    /** So weit sucht die Rechnung den Monat „bezahlt gemacht“ (Monate), auch über den Verlauf hinaus. */
    public const SEARCH_MONTHS = 360;

    /** Gleichbleibende Rate im Monat (Annuität) für einen Kredit, Zins in % je Jahr, Zinsen monatlich ÷ 12. */
    public static function annuity(float $loan, float $interestPct, int $months): float
    {
        if ($loan <= 0.0 || $months <= 0) return 0.0;
        $i = $interestPct / 1200.0;
        return $i > 0.0 ? $loan * $i / (1.0 - (1.0 + $i) ** -$months) : $loan / $months;
    }

    /**
     * v3.15.1 (#144, E125) — was von einem Kredit nach `$paid` Monaten noch offen ist: der Wert der restlichen Raten zum selben Zins
     * (gleich der Tilgung Monat für Monat). 0 ohne Kredit oder nach der letzten Rate.
     */
    public static function restDebt(float $rate, float $interestPct, int $months, int $paid): float
    {
        $left = $months - $paid;
        if ($rate <= 0.0 || $left <= 0) return 0.0;
        $i = $interestPct / 1200.0;
        return $i > 0.0 ? $rate * (1.0 - (1.0 + $i) ** -$left) / $i : $rate * $left;
    }

    /**
     * v3.15.0 (co2w, E90) — Gruppe des CO₂-Szenarios: keine Euro, sondern die Menge (kWh) der Brennstoffe mit CO₂-Preis im Jahr.
     * Sie kostet je Jahr y die Euro je kWh aus dem Fahrplan `$f['co2']` (ScenarioStages::co2Plan, aus
     * Co2CostService::scenarioDeltaCtPerKwh), ohne Preisentwicklung. Als Gruppe neben den anderen folgt sie in „Wie sicher ist
     * das?“ dem Winter und der Arbeitszahl (ScenarioUncertainty interpoliert alle Gruppen); ohne Szenario fehlt sie.
     */
    public const CO2_GROUP = 'co2_kwh';

    /**
     * Kosten im Jahr y (ab 1), je Energie mit ihrer Preisentwicklung. v3.15.0 (co2w) — die Gruppe CO2_GROUP mit dem Fahrplan
     * `$co2` (Jahr → Euro je kWh); ohne Fahrplan zählt sie nicht.
     *
     * @param array<string,float> $byGroup @param array<string,float> $growth @param array<int,float> $co2
     */
    public static function inYear(array $byGroup, array $growth, int $y, array $co2 = []): float
    {
        return self::costInYear($byGroup, self::growthPowers($byGroup, $growth, $y), $y, $co2);
    }

    /**
     * v3.15.0 (k7b) — Faktor der Preisentwicklung je Gruppe im Jahr y: (1 + Wachstum ÷ 100) ^ (y − 1). Einmal je Jahr für beide
     * Seiten (Vergleich und mit der Technik haben dieselben Gruppen), dieselben Rechenschritte wie bisher in inYear.
     *
     * @param array<string,float> $byGroup @param array<string,float> $growth
     * @return array<string,float>
     */
    private static function growthPowers(array $byGroup, array $growth, int $y): array
    {
        $p = [];
        foreach ($byGroup as $k => $_) if ($k !== self::CO2_GROUP) $p[$k] = (1.0 + ($growth[$k] ?? 0.0) / 100.0) ** ($y - 1);
        return $p;
    }

    /**
     * Kosten im Jahr y mit den Faktoren aus growthPowers(): die Summe in der Reihenfolge der Gruppen, wie inYear.
     *
     * @param array<string,float> $byGroup @param array<string,float> $pow @param array<int,float> $co2
     */
    private static function costInYear(array $byGroup, array $pow, int $y, array $co2): float
    {
        $t = 0.0;
        foreach ($byGroup as $k => $eur) {
            if ($k === self::CO2_GROUP) { $t += $eur * ($co2[$y] ?? 0.0); continue; }
            $t += $eur * $pow[$k];
        }
        return $t;
    }

    /**
     * @param array<string,float> $ref  Kosten des Vergleichs im Jahr je Gruppe (fuel, power, water, feed_in)
     * @param array<string,float> $with Kosten mit der neuen Technik
     * @param float $net Anschaffung nach Zuschuss und vermiedener Anschaffung
     * @param array{mode:string,own_eur:?float,loan_interest_pct:?float,loan_years:?int,growth:array<string,float>,maintenance_eur_year:float,replacements:list<array{key:string,after_years:int,eur:float}>,discount_pct:?float,years:int,co2?:array{ref:array<int,float>,with:array<int,float>}} $f
     *        v3.15.0 (co2w) `co2`: Fahrplan des CO₂-Szenarios je Seite (Jahr → Euro je kWh der Gruppe CO2_GROUP), nur mit Szenario
     * @return array<string,mixed>
     */
    public static function over(array $ref, array $with, float $net, array $f): array
    {
        $cr = $f['co2']['ref'] ?? []; $cw = $f['co2']['with'] ?? []; $hasCo2 = isset($f['co2']);
        $own = match ($f['mode']) { 'loan' => min(0.0, $net), 'mix' => min($net, (float)($f['own_eur'] ?? 0.0)), default => $net };
        $loan = $net - $own;
        $n = $loan > 0.005 ? 12 * (int)$f['loan_years'] : 0;
        $rate = $n > 0 ? self::annuity($loan, (float)$f['loan_interest_pct'], $n) : 0.0;
        $maint = $f['maintenance_eur_year'] / 12.0;
        $horizon = 12 * $f['years'];
        $span = max($horizon, $n);
        $replace = [];
        foreach ($f['replacements'] as $x) $replace[12 * $x['after_years'] + 1] = ($replace[12 * $x['after_years'] + 1] ?? 0.0) + $x['eur'];

        $sum = -$own; $lastBelow = $sum < -0.005 ? 0 : -1; $paid = null; $relief = null; $dearer = 0;
        $years = [['year' => 0, 'reference_eur' => 0.0, 'with_eur' => 0.0, 'rate_eur' => 0.0, 'maintenance_eur' => 0.0, 'replacement_eur' => 0.0, 'sum_eur' => $sum]
            + ($hasCo2 ? ['co2_reference_eur' => 0.0, 'co2_with_eur' => 0.0] : [])];
        $npv = $f['discount_pct'] !== null ? -$own : null;
        // v3.15.0 (k7b) — Monat für Monat wie bisher, nur was im Jahr gleich bleibt einmal je Jahr: Kosten (ab Januar), Rate (der
        // Kredit läuft volle Jahre, n = 12 × Jahre), Ersatz (nur im ersten Monat eines Jahrs, sonst 0, und x − 0 = x), „ab wann
        // günstiger“ und „teurer“ (dieselbe Bedingung in allen Monaten des Jahrs). Dieselben Rechenschritte in derselben Reihenfolge:
        // die Ergebnisse sind auf das Bit gleich (Test StagesSpeedTest)
        $end = max($span, self::SEARCH_MONTHS);
        $groups = $ref + $with;
        for ($y = 1, $t0 = 0; $t0 < $end; $y++, $t0 += 12) {
            $pow = self::growthPowers($groups, $f['growth'], $y);
            $r = self::costInYear($ref, $pow, $y, $cr) / 12.0; $w = self::costInYear($with, $pow, $y, $cw) / 12.0;
            $pay = $t0 + 1 <= $n ? $rate : 0.0;
            $once = $replace[$t0 + 1] ?? 0.0;
            $rest = $r - $w - $pay - $maint;
            $first = $rest - $once;
            if ($relief === null && $w + $pay + $maint < $r - 0.005) $relief = $t0 + 1;
            $inH = $y <= $f['years'];
            if ($inH && $w + $pay + $maint > $r + 0.005) $dearer += 12;
            // Monate 1 bis 11 (das Ende des Verlaufs und des Kredits liegt immer auf einem Dezember); im Verlauf muss die Summe oben
            // bleiben, danach genügt der erste Monat, in dem sie ankommt
            $t = $t0 + 1;
            $sum += $first;
            if ($sum < -0.005) $lastBelow = $t; elseif ($t >= $span) { $paid = $lastBelow + 1; break; }
            for ($t = $t0 + 2, $end11 = $t0 + 11; $t <= $end11; $t++) {
                $sum += $rest;
                if ($sum < -0.005) $lastBelow = $t; elseif ($t >= $span) { $paid = $lastBelow + 1; break 2; }
            }
            // Dezember: Jahr abschließen
            $t = $t0 + 12;
            $sum += $rest;
            if ($sum < -0.005) $lastBelow = $t;
            if ($inH) {
                $ra = 0.0; for ($k = 0; $k < 12; $k++) $ra += $pay;
                $acc = ['year' => $y, 'reference_eur' => 12 * $r, 'with_eur' => 12 * $w, 'rate_eur' => $ra, 'maintenance_eur' => 12 * $maint, 'replacement_eur' => 0.0 + $once, 'sum_eur' => $sum];
                // v3.15.0 (co2w) — „davon CO₂-Preis“: der Teil des Szenarios in beiden Seiten (nur mit Szenario, additiv)
                if ($hasCo2) $acc += ['co2_reference_eur' => ($ref[self::CO2_GROUP] ?? 0.0) * ($cr[$y] ?? 0.0), 'co2_with_eur' => ($with[self::CO2_GROUP] ?? 0.0) * ($cw[$y] ?? 0.0)];
                $years[] = $acc;
                if ($npv !== null) $npv += ($acc['reference_eur'] - $acc['with_eur'] - $acc['rate_eur'] - $acc['maintenance_eur'] - $acc['replacement_eur']) / (1.0 + $f['discount_pct'] / 100.0) ** $y;
            }
            if ($t === $horizon) $plus = $sum;
            if ($t >= $span && $sum >= -0.005) { $paid = $lastBelow + 1; break; }
        }
        // „nie“: auch später spart es nicht mehr, als die Wartung kostet. v3.15.0 (co2w) — mit CO₂-Szenario zählt der Aufschlag des
        // letzten gerechneten Jahrs mit (danach bleibt er), ohne Szenario ist es Jahr 1 wie bisher (der Fahrplan ist leer)
        $last = intdiv(max($span, self::SEARCH_MONTHS) - 1, 12) + 1;
        $saving = self::inYear($ref, [], $last, $cr) - self::inYear($with, [], $last, $cw);
        $nothing = $net <= 0.005;
        $never = !$nothing && $paid === null && $saving - $f['maintenance_eur_year'] <= 0.005;
        // v3.15.1 (#144, E125) — läuft der Kredit länger als der Verlauf, ist an dessen Ende noch etwas offen: Es geht vom Plus, vom
        // letzten Punkt des Verlaufs und (abgezinst) vom Kapitalwert ab. Sonst sähe der längste Kredit am besten aus. „Bezahlt“
        // rechnet ohnehin über den ganzen Kredit
        $rest = $n > $horizon ? self::restDebt($rate, (float)$f['loan_interest_pct'], $n, $horizon) : 0.0;
        if ($rest > 0.005) {
            $plus = ($plus ?? $sum) - $rest;
            $end = array_key_last($years);
            $years[$end]['sum_eur'] -= $rest; $years[$end]['rest_debt_eur'] = $rest;
            if ($npv !== null) $npv -= $rest / (1.0 + $f['discount_pct'] / 100.0) ** $f['years'];
        }
        return ['own_eur' => $own, 'loan_eur' => $loan, 'rate_eur_month' => $rate, 'loan_months' => $n,
                // ganz auf Kredit und vom ersten Monat an günstiger: ab Monat 1, nicht 0
                'paid_month' => $paid === null ? null : ($nothing ? 0 : max(1, $paid)), 'relief_month' => $relief, 'dearer_months' => $dearer, 'never' => $never,
                'beyond_horizon' => !$nothing && !$never && ($paid === null || $paid > $horizon), 'horizon_years' => $f['years'],
                'plus_eur' => $plus ?? $sum, 'npv_eur' => $npv, 'years' => $years]
            + ($rest > 0.005 ? ['rest_debt_eur' => $rest] : []);   // v3.15.1 (#144) — nur mit offener Restschuld
    }

    /** Monate als volle Jahre und Rest: 133 → 11 Jahre und 1 Monat. @return array{0:?int,1:?int} */
    public static function yearsAndMonths(?int $months): array
    {
        return $months === null ? [null, null] : [intdiv($months, 12), $months % 12];
    }
}
