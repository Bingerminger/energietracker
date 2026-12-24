<?php
declare(strict_types=1);

namespace Energietracker\Country;

/**
 * v3.15.0 (N1027) — Fristen eines Lands und ihre Rechnung.
 *
 * Welle 1 (P2a): die Fristrechnung (§§ 187, 188 BGB, heute für alle Länder) und die Abrechnungsfrist als Wert mit
 * Gültigkeit. Welle 2 (P2b): die übrigen Fristen aus Config\Rights und ContractService (Ankündigung, Sonderkündigung,
 * Gebührenbescheid, Werktage, Grundversorgung, Fernwärme, Laufzeit, Nebenkostenabrechnung). Die alten Namen bleiben
 * Fassaden (Config\Rights, ContractService).
 *
 * Jede Methode bekommt den Tag, an dem die Regel gilt (Zugang, Periodenende, Wirksamwerden, Vertragsende): Eine
 * Gesetzesänderung ist eine zweite Zeile in den Daten des Lands, keine neue Schnittstelle. null heißt: Das Land kennt
 * diese Frist nicht.
 */
interface Deadlines
{
    /**
     * Kündigungsstichtag einer Frist von `$months` Monaten zum Ende `$end`: der letzte Tag, an dem die Kündigung
     * zugehen kann (§§ 187 Abs. 1, 188 Abs. 2, 3 BGB, ohne § 193 BGB).
     */
    public function lastNoticeDay(string $end, int $months): string;

    /**
     * Datum plus Frist `['months' => ?int, 'days' => ?int]` (Tage haben Vorrang; Monate über den Monatsersten
     * geklemmt).
     *
     * @param array{months:?int,days:?int} $notice
     */
    public function addNotice(string $date, array $notice): string;

    /**
     * Ende minus Frist: der letzte Tag, an dem die Kündigung zugehen kann (Tage: Ende minus Tage; Monate:
     * lastNoticeDay()).
     *
     * @param array{months:?int,days:?int} $notice
     */
    public function subNotice(string $date, array $notice): string;

    /**
     * Gesetzliche Frist für die Abrechnung des Versorgers in Tagen nach dem Ende `$periodTo` des abzurechnenden
     * Zeitraums (die Zeile, die an diesem Tag gilt); null, wenn das Land keine kennt.
     */
    public function billDeadlineDays(string $utility, string $periodTo): ?int;

    // ── Welle 2 (P2b) ────────────────────────────────────────────────────

    /**
     * A1 — letzter Tag der gesetzlichen Frist für die Rechnung: Ende des Zeitraums bzw. der Belieferung + Frist des
     * Lands (billDeadlineDays). null ohne Frist und für eine Zwischenrechnung (`interim`).
     */
    public function billDeadline(string $utility, string $periodTo, string $kind = 'annual'): ?string;

    /**
     * A3 — bis wann eine Kündigung zum Tag `$validFrom` einer Preisänderung zugehen muss; null, wenn das Land kein
     * Sonderkündigungsrecht kennt.
     */
    public function specialTerminationDeadline(string $validFrom): ?string;

    /**
     * A3, C — Ankündigungsfrist einer Preisänderung zum Tag `$validFrom`, angekündigt am `$announcedOn`; null ohne
     * Regel oder bei einem ungültigen Datum. Form wie Config\Rights::announcement().
     *
     * @return array{days_before:int, special:array{announce_by:string, late:bool, tight:bool},
     *               basic:array{announce_by:string, late:bool, tight:bool, month_start:bool}}|null
     */
    public function announcement(string $announcedOn, string $validFrom): ?array;

    /**
     * A7 — Frist für Widerspruch oder Klage gegen einen Gebührenbescheid; null ohne Regel. Form wie
     * Config\Rights::feeNoticeDeadline().
     *
     * @return array{known_on:string, nominal_end:string, deadline:string, basis:string, soft_until:string}|null
     */
    public function feeNoticeDeadline(string $datedOn, ?string $servedOn = null, ?string $receivedOn = null): ?array;

    /** Samstag, Sonntag oder ein gesetzlicher Feiertag des Lands, der überall im Land gilt? */
    public function isNonWorkingDay(string $date): bool;

    /** Der Tag selbst, wenn er ein Werktag ist, sonst der nächste. */
    public function nextWorkingDay(string $date): string;

    /** Grundversorgung: Kündigungsfrist in Tagen zu jedem Tag, gekündigt am `$on`; null ohne Regel. */
    public function basicSupplyNoticeDays(string $utility, string $on): ?int;

    /**
     * Fernwärme: Verlängerung ohne Kündigung `['months' => …, 'notice_months' => …]` für ein Vertragsende `$on`;
     * null ohne Regel.
     *
     * @return array{months:int, notice_months:int}|null
     */
    public function heatRenewal(string $on): ?array;

    /**
     * Fernwärme: die laufende Verlängerung nach dem Vertragsende `$end`, deren Kündigungstag am `$today` noch nicht
     * vorbei ist; null ohne Regel.
     *
     * @return array{until:string, cancel_by:string}|null
     */
    public function heatRenewalTerm(string $end, string $today): ?array;

    /**
     * Hinweis beim Speichern eines Vertrags, dessen Mindestlaufzeit länger ist, als das Recht des Lands für diese Art
     * vorsieht (Schlüssel `term_over_24_months`, `term_over_10_years`); null ohne Hinweis.
     *
     * @param array<string,mixed> $contract
     */
    public function termWarning(array $contract, string $utility): ?string;

    /** Mietverhältnis: bis wann die Nebenkostenabrechnung für einen Zeitraum mit Ende `$periodEnd` fällig ist; null ohne Regel. */
    public function tenancyStatementDue(string $periodEnd): ?string;

    /** Mietverhältnis: bis wann Einwände gegen eine am `$receivedOn` zugegangene Abrechnung möglich sind; null ohne Regel. */
    public function tenancyObjectionDue(string $receivedOn): ?string;

    /**
     * Mietverhältnis: Fällt das früheste Ende der Abrechnungsfrist (`$due`, aus tenancyStatementDue) auf einen freien Tag,
     * für den das Land eine ungeklärte Verschiebung kennt? Dann sagt der Termin es in einem Satz. false ohne Regel.
     * (v3.15.0, N4-F5, E63)
     */
    public function tenancyStatementDueMayMove(string $due): bool;

    /**
     * Etagenheizung zur Miete: bis wann der Vermieteranteil der CO₂-Kosten eingefordert werden kann, wenn der Lieferant am
     * `$billedOn` abgerechnet hat; null ohne Regel. (Welle 3, P2c)
     */
    public function co2ClaimDue(string $billedOn): ?string;

    /**
     * PV-Einspeisung mit Abschlagsplan des Netzbetreibers: der Tag, an dem der monatliche Abschlag für den Monat `$month`
     * (`JJJJ-MM`) gezahlt ist; null ohne Regel (dann zählt er wie bis v3.15 ab dem Ersten seines Monats). (v3.15.0, #128,
     * L-SK1)
     */
    public function feedInAdvancePaidOn(string $month): ?string;
}
