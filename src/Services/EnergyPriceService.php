<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Support\Dates;

/**
 * v3.15.0 (F1048, GitHub #84) — Preise eines Zählers für das Energie-Dashboard von Home Assistant (Stufe 1).
 *
 * Home Assistant rechnet Kosten selbst: Menge aus dem eigenen Energiesensor mal „Preis im Moment der Änderung“, dazu
 * (ab der Version mit „Fixed costs“) ein Grundpreis zu Beginn jedes Tags. Dafür liefert die App je Zähler bzw. Zählwerk
 * den Preis des Tags und den nächsten Wechsel; die Integration schaltet genau um Mitternacht um.
 *
 * Dieselbe Rechnung wie die Monatszeilen (ConsumptionService::applyStandardContracts, waterRowCosts), nur für einen Tag:
 *   - Vertrag des Tags: ConsumptionService::contractScope() (ohne Schattenverträge, mit Gruppenvertrag) und
 *     ContractService::resolveForDate() (auch der angenommen weiterlaufende);
 *   - Arbeitspreis: ContractService::workingPricesFor() (Zählwerk im Gruppenvertrag), brutto wie gespeichert, in der
 *     Haupteinheit der Währung je `consumption_unit`; Gas zusätzlich je m³ mit dem Faktor des Tags
 *     (ConversionFactorService::factorOn);
 *   - Wasser: Trinkwasser plus Schmutzwasser, wenn das Schmutzwasser nach der Trinkwassermenge dieses Zählers rechnet
 *     (`trinkwasser`, `trinkwasser_minus_abzug`); beim getrennten Schmutzwasserzähler nur Trinkwasser;
 *   - v3.15.0 (E45) Abzugszähler (Garten, `abzug_meter_ids`) ohne eigenen Vertrag: nur der Trinkwasserpreis aus dem
 *     Vertrag des Hauptzählers am Tag, ohne Schmutzwasser und ohne Grundpreis;
 *   - Grundpreis je Tag: feste Kosten je Monat (ContractService::fixedPerMonthOn: Grundpreis, Leistungs- und Messpreis,
 *     abzüglich § 14a Modul 1) geteilt durch die Tage des Monats, wie die App tagesgenau rechnet. Wasser: Grundpreise
 *     Trink- und Schmutzwasser und Niederschlagswasser. Ein Gruppenvertrag trägt ihn einmal, am Gerät der Gruppe
 *     ({@see forGroup()}); an den Zählwerken steht er nicht.
 *
 * Nicht enthalten (Grenzen in der Anleitung): Preis je Ablesung als Rückfall ohne Vertragspreis, zeitvariables
 * Netzentgelt innerhalb des Tags (§ 14a Modul 3), Gutschriften der Direktvermarktung.
 */
final class EnergyPriceService
{
    /** So weit sucht die App nach dem nächsten Wechsel (Tage ab heute). */
    public const HORIZON_DAYS = 400;

    /** Nachkommastellen der Preise (Haupteinheit der Währung). */
    public const DECIMALS = 6;

    /** Schlüssel der Werte, die sich mit einem Wechsel ändern (in dieser Reihenfolge, auch in `next`). */
    public const VALUE_KEYS = ['working_price', 'working_price_m3', 'gas_factor', 'base_price_day', 'drinking_water_price', 'wastewater_price'];

    private \DateTimeZone $tz;

    /** @param string $timezone Zeitzone der Installation (Einstellung `timezone`); unlesbar: Europe/Berlin */
    public function __construct(
        private ConsumptionService $consumption,
        private ContractService $contracts,
        private ConversionFactorService $factors,
        string $timezone = 'Europe/Berlin',
    ) {
        $this->tz = new \DateTimeZone(in_array($timezone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) ? $timezone : 'Europe/Berlin');
    }

    /**
     * Preise eines Zählers an `$today` und der nächste Wechsel; null für Arten ohne Verträge und für Tanks.
     *
     * @return array<string,mixed>|null
     */
    public function forMeter(string $utility, array $meter, string $today): ?array
    {
        if (!Utilities::hasContracts($utility) || Utilities::isDelivery($utility) || !Dates::isIsoDate($today)) return null;
        [$contracts, $ctx] = $this->consumption->contractScope($utility, $meter);
        // v3.15.0 (E45) — Abzugszähler (Garten) ohne eigenen Vertrag: der Trinkwasserpreis aus dem Vertrag des Hauptzählers
        if ($utility === 'wasser' && $contracts === [] && ($main = $this->deductingMeter((string)($meter['id'] ?? ''))) !== null) {
            [$mainContracts] = $this->consumption->contractScope($utility, ['id' => $main]);
            return $this->block($utility, $mainContracts, null, $today, false, (string)$meter['id']);
        }
        return $this->block($utility, $contracts, $ctx, $today, false);
    }

    /**
     * v3.15.0 (E45) — Der Hauptzähler, dessen Vertrag diesen Zähler vom Schmutzwasser abzieht (Basis
     * `trinkwasser_minus_abzug`, `abzug_meter_ids`), sonst null. Ziehen ihn mehrere ab, der mit der kleinsten Kennung.
     */
    private function deductingMeter(string $meterId): ?string
    {
        if ($meterId === '') return null;
        $mains = [];
        foreach ($this->contracts->list('wasser') as $c) {
            if (!empty($c['is_shadow']) || !self::deducts($c, $meterId) || !is_string($c['meter_id'] ?? null) || $c['meter_id'] === $meterId) continue;
            $mains[$c['meter_id']] = true;
        }
        if ($mains === []) return null;
        ksort($mains, SORT_STRING);
        return (string)array_key_first($mains);
    }

    /** v3.15.0 (E45) — Zieht der Vertrag den Zähler vom Schmutzwasser ab? */
    private static function deducts(array $c, string $meterId): bool
    {
        $sw = is_array($c['schmutzwasser'] ?? null) ? $c['schmutzwasser'] : [];
        if ((string)($sw['basis'] ?? '') !== 'trinkwasser_minus_abzug') return false;
        foreach ((array)($sw['abzug_meter_ids'] ?? []) as $id) if (is_scalar($id) && (string)$id === $meterId) return true;
        return false;
    }

    /**
     * Gerät einer Gruppe mit Gruppenvertrag: nur der Grundpreis je Tag (die Arbeitspreise stehen an den Zählwerken).
     *
     * @param array<string,mixed> $group Ziel der Gruppe (MeterService::groupTarget)
     * @return array<string,mixed>|null
     */
    public function forGroup(string $utility, array $group, string $today): ?array
    {
        if (!Utilities::hasContracts($utility) || !Dates::isIsoDate($today)) return null;
        [$contracts] = $this->consumption->contractScope($utility, $group);
        return $this->block($utility, $contracts, null, $today, true);
    }

    /**
     * @param list<array<string,mixed>> $contracts
     * @param array{member:string,primary:bool}|null $ctx
     * @param string|null $deducted v3.15.0 (E45) — Kennung eines Abzugszählers; `$contracts` sind dann die des Hauptzählers
     * @return array<string,mixed>
     */
    private function block(string $utility, array $contracts, ?array $ctx, string $today, bool $groupDevice, ?string $deducted = null): array
    {
        $now = $this->on($utility, $contracts, $ctx, $today, $groupDevice, $deducted);
        $next = null;
        foreach ($this->candidates($utility, $contracts, $today) as $day) {
            $v = $this->on($utility, $contracts, $ctx, $day, $groupDevice, $deducted);
            if ($v['values'] === $now['values']) continue;
            // Mitternacht zu Beginn des Tags in der Zone der Installation, mit Offset (die Integration schaltet genau dann um)
            $next = ['date' => $day, 'at' => (new \DateTimeImmutable("$day 00:00:00", $this->tz))->format('c')] + $v['values'];
            break;
        }
        return $now['values'] + ['contract_id' => $now['contract_id'], 'assumed' => $now['assumed'], 'next' => $next];
    }

    /**
     * Die Werte eines Tags.
     *
     * @param list<array<string,mixed>> $contracts
     * @param array{member:string,primary:bool}|null $ctx
     * @return array{values: array<string,?float>, contract_id: ?string, assumed: bool}
     */
    private function on(string $utility, array $contracts, ?array $ctx, string $day, bool $groupDevice, ?string $deducted = null): array
    {
        $values = array_fill_keys(self::VALUE_KEYS, null);
        $r = $this->contracts->resolveForDate($contracts, $day);
        $c = $r['contract'] ?? null;
        // v3.15.0 (E45) — am Abzugszähler nur ein Vertrag, der ihn an diesem Tag abzieht
        if ($c !== null && $deducted !== null && !self::deducts($c, $deducted)) $c = null;
        if ($c === null) return ['values' => $values, 'contract_id' => null, 'assumed' => false];
        $dim = (int)date('t', (int)strtotime($day));
        $round = static fn(?float $v): ?float => $v === null ? null : round($v, self::DECIMALS);
        if ($utility === 'wasser' && $deducted !== null) {
            // v3.15.0 (E45) — Abzugszähler (Garten): nur Trinkwasser aus dem Vertrag des Hauptzählers. Schmutzwasser und
            // Grundpreis bleiben leer (der Garten zahlt kein Abwasser, den Grundpreis trägt der Hauptzähler)
            $tw = $this->contracts->valueOnDate((array)($c['trinkwasser']['working_prices'] ?? []), 'ct_per_m3', $day);
            $values['working_price'] = $tw === null ? null : $round($tw / 100);
            $values['drinking_water_price'] = $values['working_price'];
        } elseif ($utility === 'wasser') {
            $tw = $this->contracts->valueOnDate((array)($c['trinkwasser']['working_prices'] ?? []), 'ct_per_m3', $day);
            $sws = (array)($c['schmutzwasser'] ?? []);
            $sw = $this->contracts->valueOnDate((array)($sws['working_prices'] ?? []), 'ct_per_m3', $day);
            $withSw = in_array((string)($sws['basis'] ?? 'trinkwasser'), ['trinkwasser', 'trinkwasser_minus_abzug'], true);
            if (!$groupDevice) {
                $values['working_price'] = $tw === null ? null : $round(($tw + ($withSw ? ($sw ?? 0.0) : 0.0)) / 100);
                $values['drinking_water_price'] = $tw === null ? null : $round($tw / 100);
                $values['wastewater_price'] = $sw === null ? null : $round($sw / 100);
            }
            $twBp = $this->contracts->valueOnDate((array)($c['trinkwasser']['base_prices'] ?? []), 'eur_per_month', $day);
            $swBp = $this->contracts->valueOnDate((array)($sws['base_prices'] ?? []), 'eur_per_month', $day);
            $nws = (array)($c['niederschlagswasser']['rates'] ?? []);
            $nwP = $this->contracts->valueOnDate($nws, 'eur_per_m2_year', $day);
            $nwA = $this->contracts->valueOnDate($nws, 'versiegelte_flaeche_m2', $day);
            $nw = $nwP !== null && $nwA !== null ? $nwP * $nwA / 12 : null;
            if ($twBp !== null || $swBp !== null || $nw !== null) $values['base_price_day'] = $round((($twBp ?? 0.0) + ($swBp ?? 0.0) + ($nw ?? 0.0)) / $dim);
        } else {
            if (!$groupDevice) {
                $wp = $this->contracts->valueOnDate(ContractService::workingPricesFor($c, $ctx['member'] ?? null), 'ct_per_kwh', $day);
                $values['working_price'] = $wp === null ? null : $round($wp / 100);
                if ($utility === 'gas') {
                    $f = $this->factors->factorOn('gas', $day);
                    $values['gas_factor'] = round($f, ConversionFactorService::FACTOR_SCALE);
                    $values['working_price_m3'] = $wp === null ? null : $round($wp / 100 * $f);
                }
            }
            // ein Gruppenvertrag trägt den Grundpreis einmal: am Gerät der Gruppe, nicht an den Zählwerken
            $carries = empty($c['meter_group_id']) || $groupDevice;
            $fixed = $carries ? $this->contracts->fixedPerMonthOn($c, $day) : null;
            if ($fixed !== null) $values['base_price_day'] = $round($fixed / $dim);
        }
        return ['values' => $values, 'contract_id' => (string)($c['id'] ?? ''), 'assumed' => (bool)($r['assumed'] ?? false)];
    }

    /**
     * Tage nach `$today`, an denen sich ein Wert ändern kann, aufsteigend: Schnitttage der Verträge (Beginn, Tag nach dem
     * Ende, Stichtage aller Preislisten), beim Gas die Stichtage des Faktors, und jeder Monatserste (der Grundpreis je
     * Tag hängt an der Länge des Monats).
     *
     * @param list<array<string,mixed>> $contracts
     * @return list<string>
     */
    private function candidates(string $utility, array $contracts, string $today): array
    {
        $end = (new \DateTimeImmutable($today))->modify('+' . self::HORIZON_DAYS . ' days')->format('Y-m-d');
        $days = [];
        foreach ($this->contracts->cutDates($contracts) as $d) {
            if (Dates::isIsoDate($d) && $d > $today && $d <= $end) $days[$d] = true;
        }
        if ($utility === 'gas') {
            foreach ($this->factors->gasFactors() as $e) {
                $d = $e['from'] ?? null;
                if (is_string($d) && $d > $today && $d <= $end) $days[$d] = true;
            }
        }
        for ($m = (new \DateTimeImmutable(substr($today, 0, 7) . '-01'))->modify('+1 month'); ($d = $m->format('Y-m-d')) <= $end; $m = $m->modify('+1 month')) {
            $days[$d] = true;
        }
        $out = array_map('strval', array_keys($days));
        sort($out);
        return $out;
    }
}
