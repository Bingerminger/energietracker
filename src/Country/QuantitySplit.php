<?php
declare(strict_types=1);

namespace Energietracker\Country;

/**
 * v3.15.0 (N1027, Naht für F1045) — Wie das Land eine Menge innerhalb eines Ableseabstands auf Teile verteilt
 * (Preisstichtag, Vertragswechsel, Brennwert, Grenze des Abrechnungsjahrs, Monat).
 *
 * null heißt tagesanteilig: jeder Tag gleich. So rechnet die App bis 3.14 überall, und in Welle 1 liefern BaseRules
 * und DeRules null. Die Regel (welche Gradtagzahl, welche Grundlast) gehört ins Land, die Mechanik (Temperaturen,
 * Präfixsummen, Anwendung auf Abschnitte und Zeilen) in den Kern. Die Aufrufer setzt P3a so, dass null den
 * bisherigen Ausdruck unverändert lässt (`a * b / c` ist im Gleitkomma nicht `a * (b / c)`).
 */
interface QuantitySplit
{
    /**
     * Gewicht je Tag für die Menge, die Verträge im Ableseabstand [$from, $toExcl) rechnen.
     *
     * @param array<string,mixed> $meter Zähler bzw. Gruppe (Rolle, Heizgrenze …)
     * @param (\Closure(string):?float)|null $dailyMean Tagesmittel der Außentemperatur je Tag (JJJJ-MM-TT), null ohne Wetter
     * @return (\Closure(string):float)|null Gewicht des Tags (JJJJ-MM-TT), > 0; null = tagesanteilig
     */
    public function billingDayWeights(string $utility, array $meter, string $from, string $toExcl, ?\Closure $dailyMean = null): ?\Closure;

    /**
     * v3.15.0 (F1045) — Das Verfahren, das das Land für diesen Zähler an diesem Tag vorgibt: `degree_days` (modifizierte
     * Gradtagzahlen) oder `days` (gleichmäßig nach Tagen). Ein Vertrag kann es übersteuern (`quantity_split`).
     *
     * @param array<string,mixed> $meter Zähler (die Rolle entscheidet bei Gas: Heizung oder nur Warmwasser)
     */
    public function billingMethod(string $utility, array $meter, string $on): string;

    /**
     * v3.15.0 (F1045) — Gewichte je Tag nach dem Gradtagzahlverfahren des Lands, unabhängig von Art und Rolle: für einen
     * Vertrag, der es ausdrücklich wählt (`quantity_split: degree_days`). null: Das Land kennt kein solches Verfahren.
     *
     * @param \Closure(string):?float $dailyMean Tagesmittel der Außentemperatur je Tag, null = unbekannt
     * @return (\Closure(string):float)|null
     */
    public function degreeDayWeights(string $from, string $toExcl, \Closure $dailyMean): ?\Closure;
}
