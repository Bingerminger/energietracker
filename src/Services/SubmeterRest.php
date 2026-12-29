<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.9.0 (F1032, GitHub #40) — Rechenbausteine der Rest-Abrechnung am Elternzähler.
 *
 * Hat ein Subzähler einen eigenen Vertrag, rechnet der Vertrag des
 * Elternzählers nur den Rest: gemessen am Elternzähler minus die Menge des
 * Subzählers an den Tagen, an denen dieser nach einem eigenen Vertrag rechnet.
 * Beide Zähler werden an verschiedenen Tagen abgelesen. Angeglichen wird über
 * die Tagesverteilung, die die Verbrauchsrechnung ohnehin hat: Zwischen zwei
 * Ablesungen gilt je Zähler eine Tagesrate (ConsumptionService::distributeToMonths,
 * die Abschnitte `[von, bis, Menge]` einer Monatszeile). Hier stehen nur die
 * reinen Rechnungen auf diesen Abschnitten, ohne Speicherzugriff.
 *
 * Nach der letzten Ablesung des Subzählers wird seine letzte Tagesrate
 * fortgeschrieben (ausgewiesen als `estimated`), damit der Elternzähler für die
 * Tage bis zu seiner eigenen jüngeren Ablesung nicht alles rechnet. Vor der
 * ersten Ablesung und in Lücken gibt es keinen Wert (`open` Tage): Dort zieht
 * nichts ab, und der Hinweis sagt es.
 */
final class SubmeterRest
{
    /**
     * Abschnitte vorbereiten: aus `ym → [[von, bis, Menge], …]` (Coverage einer
     * Monatsreihe) eine aufsteigende Liste `[Starttag, Endtag, Menge je Tag]`
     * mit Tagesnummern (ganze Tage seit 1970, UTC).
     *
     * @param array<string,list<array{0:string,1:string,2?:float}>> $coverage
     * @return list<array{0:int,1:int,2:float}>
     */
    public static function prepare(array $coverage): array
    {
        $out = [];
        foreach ($coverage as $list) {
            foreach ((array)$list as $s) {
                if (!is_array($s) || !isset($s[0], $s[1])) continue;
                $a = self::day((string)$s[0]);
                $b = self::day((string)$s[1]);
                if ($b <= $a) continue;
                $out[] = [$a, $b, (float)($s[2] ?? 0.0) / ($b - $a)];
            }
        }
        usort($out, fn($x, $y) => $x[0] <=> $y[0]);
        return $out;
    }

    /**
     * Menge in den Tagen [a, b) aus vorbereiteten Abschnitten.
     *
     * @param list<array{0:int,1:int,2:float}> $spans
     * @param int $maxEstDays so viele Tage nach dem letzten Abschnitt höchstens fortschreiben
     * @return array{0:float,1:float,2:int} gemessen (aus der Verteilung), fortgeschrieben
     *         (nach dem letzten Abschnitt, mit dessen Tagesrate), Tage ohne Wert
     */
    public static function between(array $spans, int $a, int $b, int $maxEstDays = PHP_INT_MAX): array
    {
        if ($b <= $a) return [0.0, 0.0, 0];
        $n = count($spans);
        if ($n === 0) return [0.0, 0.0, $b - $a];
        // erster Abschnitt, der nach a endet (binäre Suche — bei täglichen Ständen tausende Abschnitte)
        $lo = 0; $hi = $n;
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($spans[$mid][1] <= $a) $lo = $mid + 1; else $hi = $mid;
        }
        $measured = 0.0; $covered = 0;
        for ($i = $lo; $i < $n && $spans[$i][0] < $b; $i++) {
            $x = max($a, $spans[$i][0]);
            $y = min($b, $spans[$i][1]);
            if ($y <= $x) continue;
            $measured += ($y - $x) * $spans[$i][2];
            $covered += $y - $x;
        }
        $last = $spans[$n - 1];
        $estEnd = $maxEstDays === PHP_INT_MAX ? $b : min($b, $last[1] + max(0, $maxEstDays));
        $estDays = $estEnd > $last[1] ? $estEnd - max($a, $last[1]) : 0;
        $estDays = max(0, $estDays);
        $estimated = $estDays * $last[2];
        return [$measured, $estimated, max(0, ($b - $a) - $covered - $estDays)];
    }

    /**
     * v3.15.1 (#153) — Das Minus eines Ableseabstands in ihm selbst verrechnen: `$rest` ist gemessen minus Subzähler je Tag. Teilen
     * die beiden Zähler ihre Menge verschieden auf die Tage auf (Gradtagzahlen und Tage), ist der Rest an einem Teil der Tage unter
     * null, obwohl jede Ablesung stimmt. Es geht von den Tagen direkt davor ab, am Anfang des Abstands von denen danach: Die laufende
     * Summe des Rests fällt nie. Ein Zeitraum, an dessen Grenzen kein Minus offen ist, behält damit genau „gemessen minus Subzähler“.
     * Nur was über den ganzen Abstand fehlt, bleibt unverrechnet (zweite Liste, auf die Tage unter null verteilt); dann rechnet
     * der Vertrag nichts.
     *
     * @param list<float> $rest Rest je Tag, aufsteigend und ohne Lücke
     * @return array{0:list<float>,1:list<float>} [abgerechnet je Tag (nie unter null), davon über den Abstand fehlend je Tag]
     */
    public static function settle(array $rest): array
    {
        $n = count($rest);
        $sum = [0.0];
        foreach ($rest as $i => $r) $sum[$i + 1] = $sum[$i] + $r;
        // Stand der Abrechnung am Anfang jedes Tags: das Kleinste, worauf die laufende Summe danach noch fällt, nie unter null
        $level = [];
        $low = INF;
        for ($i = $n; $i >= 0; $i--) {
            $low = min($low, $sum[$i]);
            $level[$i] = max(0.0, $low);
        }
        $below = 0.0;
        foreach ($rest as $r) if ($r < 0) $below -= $r;
        $missing = $below > 0.0 ? max(0.0, -$sum[$n]) / $below : 0.0;   // Anteil des Minus, der im Abstand keinen Ausgleich findet
        $billed = []; $short = [];
        foreach ($rest as $i => $r) {
            $x = $level[$i + 1] - $level[$i];
            $billed[] = abs($x - $r) < 1e-9 ? $r : $x;   // ein unberührter Tag bleibt genau, wie er war
            $short[] = $r < 0 ? -$r * $missing : 0.0;
        }
        return [$billed, $short];
    }

    /** Tagesnummer eines ISO-Datums (UTC, ohne Sommerzeitsprung). */
    public static function day(string $date): int
    {
        $y = (int)substr($date, 0, 4); $m = (int)substr($date, 5, 2); $d = (int)substr($date, 8, 2);
        return intdiv((int)gmmktime(0, 0, 0, $m, $d, $y), 86400);
    }

    /** ISO-Datum einer Tagesnummer. */
    public static function date(int $day): string
    {
        return gmdate('Y-m-d', $day * 86400);
    }

    /**
     * Der Hinweis „wie gerechnet wird“ als API-Feld (`rest_of`): gemessen am
     * Elternzähler, je Subzähler die abgezogene Menge, der Rest. Zusätze nur,
     * wenn es sie gibt: `estimated_kwh` (fortgeschrieben), `open_days` (Tage
     * ohne Wert des Subzählers), `short_kwh` (Rest unter null, nicht berechnet).
     * v3.15.1 (#153) — `settled_kwh`: mit anderen Tagen desselben Ableseabstands verrechnet (settle(), mit Vorzeichen); dann ist
     * `billed` = `rest` + `short_kwh` + `settled_kwh`. Über den ganzen Abstand ist es null.
     *
     * @param array<string,float> $by Menge je Subzähler-ID
     * @param array<string,string> $names Name je Subzähler-ID
     * @return array<string,mixed>
     */
    public static function restOf(float $measured, array $by, array $names, float $estimated = 0.0, int $openDays = 0, float $short = 0.0, float $settled = 0.0): array
    {
        $subs = [];
        foreach ($by as $id => $kwh) {
            $subs[] = ['meter_id' => (string)$id, 'name' => (string)($names[$id] ?? $id), 'kwh' => round($kwh, 1)];
        }
        $out = ['measured' => round($measured, 1), 'submeters' => $subs, 'rest' => round($measured - array_sum($by), 1)];
        // v3.12.0 — die Menge, die der Vertrag rechnet: der Rest ohne die Abschnitte unter null (rest + short, nie
        // unter null). Bis v3.11 nannte der Hinweis nur `rest` mit Vorzeichen, eine kleinere Zahl als die abgerechnete.
        $out['billed'] = self::billedOf($out['rest'], $short + $settled);
        if ($estimated > 0.05) $out['estimated_kwh'] = round($estimated, 1);
        if ($openDays > 0) $out['open_days'] = $openDays;
        if ($short > 0.05) $out['short_kwh'] = round($short, 1);
        if (abs($settled) > 0.05) $out['settled_kwh'] = round($settled, 1);
        return $out;
    }

    /**
     * v3.10.0 (GitHub #40) — Rest je Zählwerk: Der Hinweis eines Mitglieds einer Gruppe
     * (HT, NT) bekommt seine Zeile `registers` (Zähler, Kennzahl, gemessen, abgezogen,
     * Rest, Rest unter null). Gerechnet wird ohnehin je Zählwerk (HT − HT, NT − NT, jedes
     * zu seinem Preis, keines unter null); die Zeilen zeigen es, statt nur die Summe.
     *
     * @param array<string,mixed> $restOf Hinweis des Mitglieds
     * @param array<string,mixed> $meter  das Mitglied (Zählwerk)
     * @return array<string,mixed>
     */
    public static function asRegister(array $restOf, array $meter): array
    {
        $deducted = array_sum(array_map(fn($s) => (float)($s['kwh'] ?? 0), (array)($restOf['submeters'] ?? [])));
        $reg = ['meter_id' => (string)($meter['id'] ?? ''), 'name' => (string)($meter['name'] ?? ($meter['id'] ?? '')),
                'obis' => MeterService::obisKey($meter['obis'] ?? null) ?? '', 'measured' => round((float)($restOf['measured'] ?? 0), 1),
                'deducted' => round($deducted, 1), 'rest' => round((float)($restOf['rest'] ?? 0), 1),
                'billed' => self::billedFrom($restOf)];   // v3.12.0
        if ((float)($restOf['short_kwh'] ?? 0) > 0.05) $reg['short_kwh'] = round((float)$restOf['short_kwh'], 1);
        if (isset($restOf['settled_kwh'])) $reg['settled_kwh'] = $restOf['settled_kwh'];   // v3.15.1 (#153)
        return $restOf + ['registers' => [$reg]];
    }

    /**
     * Zwei Hinweise zusammenzählen (Gruppe aus Mitgliedern, Jahr aus Monaten).
     * Zeilen je Zählwerk (`registers`) werden je Zähler zusammengezählt.
     *
     * @param array<string,mixed>|null $acc
     * @param array<string,mixed> $add
     * @return array<string,mixed>
     */
    public static function mergeRestOf(?array $acc, array $add): array
    {
        if ($acc === null) return $add;
        $regs = [];
        foreach ([$acc, $add] as $r) {
            foreach ((array)($r['registers'] ?? []) as $g) {
                $id = (string)$g['meter_id'];
                $q = $regs[$id] ?? ['meter_id' => $id, 'name' => (string)$g['name'], 'obis' => (string)($g['obis'] ?? ''), 'measured' => 0.0, 'deducted' => 0.0, 'rest' => 0.0, 'billed' => 0.0];
                foreach (['measured', 'deducted', 'rest'] as $k) $q[$k] = round($q[$k] + (float)($g[$k] ?? 0), 1);
                $q['billed'] = round($q['billed'] + self::billedFrom($g), 1);   // v3.12.0 — je Abschnitt nie unter null
                $short = (float)($q['short_kwh'] ?? 0) + (float)($g['short_kwh'] ?? 0);
                if ($short > 0.05) $q['short_kwh'] = round($short, 1);
                $q = self::withSettled($q, (float)($q['settled_kwh'] ?? 0) + (float)($g['settled_kwh'] ?? 0));
                $regs[$id] = $q;
            }
        }
        $by = [];
        foreach ([$acc, $add] as $r) {
            foreach ((array)($r['submeters'] ?? []) as $s) {
                $id = (string)$s['meter_id'];
                $by[$id] = ['meter_id' => $id, 'name' => (string)$s['name'], 'kwh' => round(($by[$id]['kwh'] ?? 0.0) + (float)$s['kwh'], 1)];
            }
        }
        // v3.12.0 — abgerechnet: die Summe der abgerechneten Teile (jeder nie unter null), nicht der Rest der Summe.
        // Bis v3.11 stand im Hinweis nur `rest` (mit Vorzeichen über alle Teile), bei einem Monat unter null eine
        // kleinere Menge als die, die der Vertrag rechnet.
        $out = ['measured' => round((float)$acc['measured'] + (float)$add['measured'], 1), 'submeters' => array_values($by),
                'rest' => round((float)$acc['rest'] + (float)$add['rest'], 1),
                'billed' => round(self::billedFrom($acc) + self::billedFrom($add), 1)];
        foreach (['estimated_kwh', 'short_kwh'] as $k) {
            $v = (float)($acc[$k] ?? 0) + (float)($add[$k] ?? 0);
            if ($v > 0.05) $out[$k] = round($v, 1);
        }
        $open = (int)($acc['open_days'] ?? 0) + (int)($add['open_days'] ?? 0);
        if ($open > 0) $out['open_days'] = $open;
        $out = self::withSettled($out, (float)($acc['settled_kwh'] ?? 0) + (float)($add['settled_kwh'] ?? 0));
        return $regs === [] ? $out : $out + ['registers' => array_values($regs)];
    }

    /** v3.15.1 (#153) — `settled_kwh` setzen, oder weglassen, wenn es sich im Zeitraum ausgleicht. */
    private static function withSettled(array $r, float $settled): array
    {
        unset($r['settled_kwh']);
        return abs($settled) > 0.05 ? $r + ['settled_kwh' => round($settled, 1)] : $r;
    }

    /**
     * v3.14.0 (Paket D3, E21) — mittlere Tagesrate eines Subzählers aus seinen letzten zwölf Monatszeilen (Menge ÷ Tage),
     * 0 ohne Tage. Eine Rechnung, zwei Abnehmer: der Abzug am Zähler davor, wenn die eigene Prognose des Subzählers fehlt
     * (ForecastService::deductionForecast), und sein Geld zur selben Rate (ForecastService::atDailyRate).
     *
     * @param list<array<string,mixed>> $rows Monatszeilen (ConsumptionService::forMeter), aufsteigend
     */
    public static function dailyRate(array $rows, string $vf): float
    {
        $recent = array_slice($rows, -12);
        $days = array_sum(array_map(fn($r) => (int)($r['days'] ?? 0), $recent));
        return $days > 0 ? array_sum(array_map(fn($r) => (float)($r[$vf] ?? 0.0), $recent)) / $days : 0.0;
    }

    /** v3.12.0 — abgerechnete Menge aus Rest (mit Vorzeichen) und Rest unter null: nie unter null. */
    public static function billedOf(float $rest, float $short): float
    {
        return round(max(0.0, $rest + $short), 1);
    }

    /** v3.12.0 — `billed` eines Hinweises; ältere Hinweise ohne das Feld aus `rest` und `short_kwh`. */
    public static function billedFrom(array $r): float
    {
        return isset($r['billed']) && is_numeric($r['billed'])
            ? (float)$r['billed'] : self::billedOf((float)($r['rest'] ?? 0), (float)($r['short_kwh'] ?? 0));
    }
}
