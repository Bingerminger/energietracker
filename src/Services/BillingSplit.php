<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Country\QuantitySplit;

/**
 * v3.15.0 (F1045) — Mengenaufteilung innerhalb eines Ableseabstands, die Mechanik des Kerns. Die Regel (welches
 * Verfahren, welche Gradtagzahl) kommt aus dem Länderkern (Country\QuantitySplit), die Wahl am Vertrag
 * (`quantity_split`), die Temperaturen aus der App. Hier nur: welcher Vertrag entscheidet, ob genug Temperaturen da
 * sind, Präfixsummen der Tagesgewichte und der Anteil eines Abschnitts.
 *
 * Ein Abstand [s, e) mit der Menge Q wird nach Gewichten geteilt, wenn das Verfahren modifizierte Gradtagzahlen sind:
 * Teilmenge [a, b) = Q × Σ Gewicht [a, b) / Σ Gewicht [s, e). Sonst gilt der bisherige Ausdruck nach Tagen (Rate × Tage)
 * unverändert, deshalb liefert interval() dann null und die Aufrufer rechnen wie bis 3.14 (byte-gleich).
 *
 * Welcher Vertrag entscheidet: der Vertrag am ersten Tag des Abstands, sonst der erste, der im Abstand beginnt. Ohne
 * Vertrag im Abstand wird nicht geteilt (keine Preise, nichts abzurechnen). Ein Abstand hat immer nur ein Verfahren,
 * sonst ginge die Summe der Teile nicht auf (G 685: ein Verfahren je Kunde).
 */
final class BillingSplit
{
    /** Verfahren am Vertrag (`quantity_split`); fehlt oder unbekannt = Vorgabe des Lands */
    public const METHODS = ['degree_days', 'days'];

    /** Fehlen mehr Tage ohne Temperatur und ohne Klimanormal, teilt der Abstand nach Tagen (wie die Überbrückung nach dem Wetter) */
    public const MAX_MISSING_SHARE = 0.1;

    /** Grund, wenn ein Abstand nach Gradtagzahlen teilen sollte, aber nach Tagen teilt */
    public const REASON_NO_TEMPERATURES = 'no_temperatures';

    /** @var array<string,?array<string,mixed>> */
    private array $memo = [];

    /** @var list<string>|null */
    private ?array $cuts = null;

    /**
     * @param array<string,mixed> $meter
     * @param list<array<string,mixed>> $contracts Verträge, nach denen der Zähler rechnet (ConsumptionService::contractScope)
     * @param \Closure(string):?float $dailyMean Tagesmittel eines Tags: gemessen, sonst Klimanormal, sonst null
     */
    public function __construct(
        private QuantitySplit $rules,
        private ContractService $contracts,
        private string $utility,
        private array $meter,
        private array $contractList,
        private \Closure $dailyMean,
    ) {}

    /**
     * Verfahren eines Vertrags: `degree_days`, `days` oder null (Vorgabe des Lands). Liest tolerant: Was die Schreibwege
     * heute abweisen, gilt als nicht eingetragen.
     */
    public static function choiceOf(?array $contract): ?string
    {
        $v = $contract['quantity_split'] ?? null;
        return is_string($v) && in_array($v, self::METHODS, true) ? $v : null;
    }

    /**
     * Teilung des Ableseabstands [$s, $e): null = nach Tagen wie bisher (ohne Kennzeichen). Sonst
     *   method  'degree_days' (Gewichte, `prefix`) oder 'days' (Rückfall, `reason`, kein `prefix`)
     *   reason  null | 'no_temperatures'
     *   start, end, prefix  Präfixsummen der Tagesgewichte ab $s (prefix[i] = Σ Gewicht der ersten i Tage)
     *
     * @return array{method:string,reason:?string,start:string,end:string,prefix:?list<float>}|null
     */
    public function interval(string $s, string $e): ?array
    {
        $key = "$s|$e";
        if (array_key_exists($key, $this->memo)) return $this->memo[$key];
        return $this->memo[$key] = $this->compute($s, $e);
    }

    /** @return array{method:string,reason:?string,start:string,end:string,prefix:?list<float>}|null */
    private function compute(string $s, string $e): ?array
    {
        $n = self::days($s, $e);
        if ($n < 2) return null;   // ein Tag lässt sich nicht teilen
        $contract = $this->contractFor($s, $e);
        if ($contract === null) return null;
        $choice = self::choiceOf($contract);
        // die Wahl am Vertrag geht vor (`days` heißt: der bisherige Ausdruck), sonst die Vorgabe des Lands
        $method = $choice ?? $this->rules->billingMethod($this->utility, $this->meter, $s);
        if ($method !== 'degree_days') return null;
        // Tage ohne gemessenes Tagesmittel und ohne Klimanormal
        $missing = 0;
        $mean = $this->dailyMean;
        for ($t = strtotime($s . ' 12:00:00'), $end = strtotime($e . ' 00:00:00'); $t < $end; $t += 86400) {
            if ($mean(date('Y-m-d', $t)) === null) $missing++;
        }
        if ($missing > $n * self::MAX_MISSING_SHARE) {
            return ['method' => 'days', 'reason' => self::REASON_NO_TEMPERATURES, 'start' => $s, 'end' => $e, 'prefix' => null];
        }
        $w = $choice === 'degree_days'
            ? $this->rules->degreeDayWeights($s, $e, $mean)
            : $this->rules->billingDayWeights($this->utility, $this->meter, $s, $e, $mean);
        if ($w === null) return null;   // das Land kennt kein solches Verfahren
        $prefix = [0.0];
        $min = INF; $max = -INF;
        for ($t = strtotime($s . ' 12:00:00'), $end = strtotime($e . ' 00:00:00'); $t < $end; $t += 86400) {
            $x = (float)$w(date('Y-m-d', $t));
            if (!($x > 0.0) || !is_finite($x)) return null;   // Vertrag der Schnittstelle: > 0
            $prefix[] = $prefix[count($prefix) - 1] + $x;
            $min = min($min, $x); $max = max($max, $x);
        }
        // alle Tage gleich (ein Abstand ganz im Sommer): Das ist die Teilung nach Tagen, also der bisherige Ausdruck
        if ($max - $min < 1e-12) return null;
        return ['method' => 'degree_days', 'reason' => null, 'start' => $s, 'end' => $e, 'prefix' => $prefix];
    }

    /**
     * Anteil der Tage [$a, $b) am Abstand eines Ergebnisses von interval() mit Präfixsummen. Grenzen außerhalb des
     * Abstands zählen bis zu seinem Rand.
     *
     * @param array{start:string,end:string,prefix:list<float>} $split
     */
    public static function share(array $split, string $a, string $b): float
    {
        $p = $split['prefix'];
        $n = count($p) - 1;
        $i = max(0, min($n, self::days($split['start'], $a)));
        $j = max(0, min($n, self::days($split['start'], $b)));
        return $j <= $i ? 0.0 : ($p[$j] - $p[$i]) / $p[$n];
    }

    /**
     * Die Tage eines geteilten Abstands als Tagesabschnitte, je Monat gesammelt (wie distributeToMonths, aber je Tag):
     * Menge des Tags = Q × Gewicht / Σ Gewicht, in kWh mit dem Faktor des Tags. So rechnet jede spätere Teilung
     * innerhalb eines Monats (Vertragsabschnitte, Saldobeginn, Abzug der Subzähler) mit der Menge nach dem Verfahren,
     * nicht nach Tagen.
     *
     * @param array{start:string,end:string,prefix:list<float>} $split
     * @param callable(string):float $factorOn
     * @return array<string,array{kwh:float,raw:float,cost:float,spans:list<array{0:string,1:string,2:float}>}>
     */
    public static function dailyPieces(array $split, float $raw, callable $factorOn, float $priceCents): array
    {
        $p = $split['prefix'];
        $n = count($p) - 1;
        $out = [];
        $i = 0;
        for ($t = strtotime($split['start'] . ' 12:00:00'), $end = strtotime($split['end'] . ' 00:00:00'); $t < $end; $t += 86400, $i++) {
            $day = date('Y-m-d', $t);
            $next = date('Y-m-d', $t + 86400);
            $r = $raw * ($p[$i + 1] - $p[$i]) / $p[$n];
            $kwh = $r * $factorOn($day);
            $ym = substr($day, 0, 7);
            $out[$ym] ??= ['kwh' => 0.0, 'raw' => 0.0, 'cost' => 0.0, 'spans' => []];
            $out[$ym]['kwh'] += $kwh;
            $out[$ym]['raw'] += $r;
            $out[$ym]['cost'] += $kwh * $priceCents / 100.0;
            $out[$ym]['spans'][] = [$day, $next, $kwh];
        }
        return $out;
    }

    /**
     * v3.15.1 (#150) — Teilt der Vertrag in diesen Monatszeilen (ein Zähler, ein Jahr) eine Menge nach Gradtagzahlen? Dann gilt für
     * das ganze Jahr die Menge der Tagesabschnitte (ConsumptionService::amountBetween), nicht die Summe der Monatswerte. Das Kennzeichen
     * steht nur an Zeilen, deren gerundete Menge abweicht; eine genügt.
     *
     * @param iterable<array<string,mixed>> $rows
     */
    public static function appliedIn(iterable $rows): bool
    {
        foreach ($rows as $r) if (($r['billed_by'] ?? null) === 'degree_days') return true;
        return false;
    }

    /** Vertrag, der über das Verfahren des Abstands entscheidet (s. Klassenkommentar) */
    private function contractFor(string $s, string $e): ?array
    {
        if ($this->contractList === []) return null;
        $this->cuts ??= $this->contracts->cutDates($this->contractList);
        foreach ($this->contracts->segmentsWithin($this->contractList, $this->cuts, $s, $e) as $seg) {
            if ($seg['contract'] !== null) return $seg['contract'];
        }
        return null;
    }

    /** Kalendertage von $a bis $b (ab Mittag gezählt: eine Stunde Zeitumstellung kippt keinen Tag) */
    private static function days(string $a, string $b): int
    {
        return (int)round((strtotime($b . ' 12:00:00') - strtotime($a . ' 12:00:00')) / 86400);
    }
}
