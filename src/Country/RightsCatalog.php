<?php
declare(strict_types=1);

namespace Energietracker\Country;

/**
 * v3.15.0 (N1027) — Rechte-Regeln eines Lands: Normen mit Quelle und Stand, die Arten, für die das Energierecht gilt,
 * die Preisobergrenzen des Messstellenbetriebs, die Briefbausteine und die Prüfungen, die das Land anmeldet.
 *
 * Welle 1 (P2a): nur die Naht. Welle 2 (P2b): Die Daten stehen im Modul des Lands (De\DeRights); Config\Rights bleibt
 * Fassade mit denselben Namen und Formen. Die Prüfmaschinen (Services\Rights\*) bleiben im Kern und holen Zahlen und
 * Zitate über die Fassade aus dem Modul; die Regelschlüssel (`de.enwg.40c.2` usw.) sind eingefrorene Namen.
 */
interface RightsCatalog
{
    /**
     * Die Regeln des Lands, Schlüssel → Regel (Form wie Config\Rights::RULES[<Land>]); [] ohne Regeln.
     *
     * @return array<string, array<string,mixed>>
     */
    public function rules(): array;

    /**
     * Eine Regel mit ihrem Schlüssel (`key` vorn, `cite` mit Vorgabe true) oder null.
     *
     * @return array<string,mixed>|null
     */
    public function rule(string $key): ?array;

    /**
     * Die Verbrauchsarten, für die das Energierecht des Lands gilt (Grundversorgung, Abrechnungsfrist,
     * Sonderkündigung); [] ohne.
     *
     * @return list<string>
     */
    public function energyUtilities(): array;

    /**
     * Preisobergrenzen des Messstellenbetriebs: datierte Tabellen (`from`, `cases`); [] ohne.
     *
     * @return list<array{from:string, cases:list<array<string,mixed>>}>
     */
    public function meteringTables(): array;

    /** Die Tabelle, die an einem Tag gilt (die jüngste mit `from` ≤ Tag), oder null. */
    public function meteringTableOn(string $date): ?array;

    /**
     * Preisobergrenze für einen Zählpunkt an einem Tag (Form wie Config\Rights::meteringCap()) oder null.
     *
     * @return array{case:string, cap_eur:?float, rule:string, from:string}|null
     */
    public function meteringCap(string $date, string $device, ?float $kwhPerYear, ?float $pvKw = null, bool $para14a = false): ?array;

    /** Einmalbetrag in Euro, bis zu dem eine vorzeitige Ausstattung auf Verlangen erlaubt ist, am Tag `$on`; null ohne. */
    public function meteringOneOffEur(string $on): ?float;

    /**
     * Die Prüfungen „Deine Rechte als Kunde“, die das Land anmeldet, in der Reihenfolge der Anmeldung (Namen aus
     * RightsService::CHECKS); [] ohne.
     *
     * @return list<string>
     */
    public function checks(): array;

    /** Pfad der Briefbausteine (bleibt in 3.15 src/Services/Letters/de.json); null ohne. */
    public function letterTemplates(): ?string;
}
