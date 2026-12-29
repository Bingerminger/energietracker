<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.15.1 (#134) — dieselben Tage und dieselben festen Kosten auf beiden Seiten: was ein Angebot mit der Rechnung
 * vergleichbar macht. Eine Stelle für die Karte „Lohnt sich ein dynamischer Tarif?“ (DynamicTariffService), den Rückblick
 * (TariffComparisonService) und „Wechsel prüfen“ (TariffSwitchService). Zusage: Ein Angebot mit den Preisen des heutigen
 * Vertrags ergibt überall 0 €.
 *
 *  - fullyBilled()   Monat ganz abgerechnet: Nur dort steht der Rechnung das ganze Angebot gegenüber.
 *  - offerExtras()   feste Kosten des Angebots neben dem Grundpreis je Monat (ContractService::comparableExtrasPerMonthOn),
 *                    nach Tagen geteilt wie die Rechnung.
 */
final class ComparableMonths
{
    public function __construct(
        private ConsumptionService $consumption,
        private ContractService $contracts,
        private MeterService $meters,
    ) {}

    /**
     * Die Monate, die ganz abgerechnet sind: Jeder Tag hat einen Vertrag (auch einen, der ohne Kündigung weiterläuft), und
     * kein Tag mit Verbrauch ist ohne Arbeitspreis. Monate davor, danach, mit Beginn oder Ende im Monat oder mit einer Lücke
     * zwischen zwei Verträgen zählen nicht: Die Rechnung kennt dort nur einen Teil, das Angebot den ganzen Monat. Bei einer
     * Gruppe gilt es für jedes Zählwerk mit einer Zeile in dem Monat. Gefragt werden die Verträge, nicht die Tage in
     * `contract_parts`: In der Zeile einer Gruppe sind das teils gemessene Tage (ConsumptionService::computeForGroup).
     *
     * @param list<array<string,mixed>> $monthly Monatszeilen des Ziels (ConsumptionService::forMeter)
     * @param string|null $today Stichtag, mit dem `$monthly` gerechnet wurde
     * @return array<string,true> JJJJ-MM → ganz abgerechnet
     */
    public function fullyBilled(string $utility, array $target, array $monthly, ?string $today = null): array
    {
        $scopes = [];
        foreach (empty($target['is_group']) ? [$target] : $this->meters->groupSumMembers($utility, (string)$target['id']) as $m) {
            [$contracts] = $this->consumption->contractScope($utility, $m);
            $scopes[] = [$contracts, $this->contracts->cutDates($contracts), empty($target['is_group']) ? null
                : array_flip(array_map(fn($r) => (string)$r['ym'], $this->consumption->forMeter($utility, $m, null, $today)))];
        }
        $out = [];
        foreach ($monthly as $row) {
            $ym = (string)($row['ym'] ?? '');
            if ($ym === '' || !isset($row['cost']) || !is_numeric($row['cost']) || !empty($row['price_missing']) || !empty($row['price_missing_days'])
                || (($row['contract_id'] ?? null) === null && empty($row['contract_parts']))) continue;
            [$first, $next] = self::span($ym);
            foreach ($scopes as [$contracts, $cuts, $months]) {
                if ($months !== null && !isset($months[$ym])) continue;   // das Zählwerk hat in dem Monat nichts gemessen
                foreach ($this->contracts->segmentsWithin($contracts, $cuts, $first, $next) as $seg) if ($seg['contract'] === null) continue 3;
            }
            $out[$ym] = true;
        }
        return $out;
    }

    /**
     * Feste Kosten eines Angebots neben dem Grundpreis, je Monat in €: an jedem Tag gegen den Vertrag, der dann gilt.
     * Netzentgelt-Reduzierung (§ 14a, Modul 1), Leistungs- und Messpreis nach ContractService::comparableExtrasPerMonthOn.
     *
     * @param array<string,mixed> $offer
     * @param list<string> $yms
     * @return array<string,float> JJJJ-MM → €
     */
    public function offerExtras(string $utility, array $target, array $offer, array $yms): array
    {
        $scopes = array_map(fn($m) => $this->consumption->contractScope($utility, $m), $this->billingMeters($utility, $target));
        $all = $scopes === [] ? [] : array_merge(...array_column($scopes, 0));
        // Verträge, die an einem Tag feste Kosten tragen: im Gruppenvertrag einmal, nicht je Zählwerk
        $on = function (string $day) use ($scopes): array {
            $by = [];
            foreach ($scopes as [$contracts, $ctx]) {
                $c = $this->contracts->resolveForDate($contracts, $day)['contract'] ?? null;
                if ($c !== null && (empty($c['meter_group_id']) || $ctx === null || $ctx['primary'])) $by[(string)$c['id']] = $c;
            }
            return array_values($by);
        };
        $cuts = self::cuts([...$all, $offer]);
        $out = [];
        foreach ($yms as $ym) $out[$ym] = self::perMonth($cuts, $ym, function (string $day) use ($offer, $on): float {
            $now = $on($day);
            $sum = $this->contracts->comparableExtrasPerMonthOn($offer, $now[0] ?? null, $day);
            // eine Gruppe aus Zählern mit eigenen Verträgen: Modul 1 kann an jedem stehen
            foreach (array_slice($now, 1) as $c) $sum -= ($this->contracts->valueOnDate((array)($c['grid_reduction'] ?? []), 'eur_per_year', $day) ?? 0.0) / 12;
            return $sum;
        });
        return $out;
    }

    /**
     * Ein Betrag je Monat, der sich an den Schnitttagen ändert, für einen Monat nach Tagen gemittelt (wie Grundpreis und
     * Reduzierung in der Rechnung, ConsumptionService::applyStandardContracts).
     *
     * @param list<string> $cuts sortiert ({@see cuts()})
     * @param \Closure(string): float $valueOn € je Monat an einem Tag
     */
    public static function perMonth(array $cuts, string $ym, \Closure $valueOn): float
    {
        [$first, $next] = self::span($ym);
        $bounds = [$first, ...array_values(array_filter($cuts, fn(string $d): bool => $d > $first && $d < $next)), $next];
        $dim = (int)substr(date('Y-m-t', (int)strtotime($first)), 8);
        $day = fn(string $d): int => $d === $next ? $dim + 1 : (int)substr($d, 8, 2);
        $sum = 0.0;
        for ($i = 0, $n = count($bounds) - 1; $i < $n; $i++) $sum += $valueOn($bounds[$i]) * ($day($bounds[$i + 1]) - $day($bounds[$i])) / $dim;
        return $sum;
    }

    /**
     * Tage, an denen sich die festen Kosten neben dem Grundpreis ändern können: Beginn und Ende der Verträge, Stichtage von
     * Leistungs- und Messpreis und Reduzierung.
     *
     * @param list<array<string,mixed>> $contracts
     * @return list<string>
     */
    public static function cuts(array $contracts): array
    {
        $out = [];
        foreach ($contracts as $c) {
            $out[(string)($c['start'] ?? '')] = true;
            if (!empty($c['end']) && is_string($c['end'])) $out[date('Y-m-d', (int)strtotime($c['end'] . ' +1 day'))] = true;
            foreach (['capacity_prices', 'metering_prices', 'grid_reduction'] as $list) {
                foreach ((array)($c[$list] ?? []) as $e) if (is_array($e)) $out[(string)($e['from'] ?? '')] = true;
            }
        }
        unset($out['']);
        $out = array_map('strval', array_keys($out));
        sort($out);
        return $out;
    }

    /** @return array{0:string,1:string} erster Tag des Monats und des nächsten */
    private static function span(string $ym): array
    {
        return ["$ym-01", date('Y-m-d', (int)strtotime("$ym-01 +1 month"))];
    }

    /**
     * Die Zähler, deren Verträge die Rechnung des Ziels ausmachen: der Zähler selbst; bei einer Gruppe ihre Zählwerke, ohne
     * Subzähler, die nur aufschlüsseln (dieselbe Wahl wie ConsumptionService::computeForGroup).
     *
     * @return list<array<string,mixed>>
     */
    private function billingMeters(string $utility, array $target): array
    {
        if (empty($target['is_group'])) return [$target];
        $sum = array_column($this->meters->groupSumMembers($utility, (string)$target['id']), 'id');
        return array_values(array_filter($this->meters->groupMembers($utility, (string)$target['id']),
            fn($m) => in_array($m['id'] ?? null, $sum, true) || $this->consumption->isDeductingSubmeter($utility, $m)));
    }
}
