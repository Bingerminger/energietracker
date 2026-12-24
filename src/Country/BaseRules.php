<?php
declare(strict_types=1);

namespace Energietracker\Country;

use Energietracker\Support\Dates;

/**
 * v3.15.0 (N1027) — Das heutige Verhalten eines Lands ohne eigenes Modul (alles außer DE), und die Grundlage, auf der
 * ein Land-Modul aufbaut (De\DeRules erbt).
 *
 * Wo die App heute deutsches Recht in jedem Land anwendet, steht das hier mit der Kennung `@leak N1027` (Inventar der
 * Vorklärung P2, Nr.): bewusst nicht geschlossen, damit der Umzug byte-gleich bleibt; schließen entscheidet der
 * Maintainer (P2-F1). In Welle 1:
 *   - Fristrechnung §§ 187, 188 BGB (Nr. 19) gilt für alle Länder (Kündigungsstichtag, Ankündigung).
 * In Welle 2 (P2b) zogen zwei weitere hierher und sind nach der Entscheidung P2-F1 b geschlossen (gelten nur in DE,
 * Regeln in DeRules): Laufzeitwarnung § 309 Nr. 9 BGB / § 32 AVBFernwärmeV (Nr. 22, termWarning) und Fristen der
 * Nebenkostenabrechnung § 556 Abs. 3 BGB (Nr. 35, tenancyStatementDue, tenancyObjectionDue). In Welle 3 (P2c) zog
 * Nr. 45 hierher, offen nach P2-F1 b: der Rechenwert für Warmwasser nach HeizkostenV § 9 Abs. 2 (dhwKwh).
 *
 * Rechenwerk ohne Landesrecht steht hier und arbeitet auf den Daten, die ein Modul liefert (holidays(),
 * meteringTables(), billDeadlineDays()): Werktage, Messentgelt-Tabellen, Rechnungsfrist.
 */
class BaseRules implements CountryRules, Deadlines, RightsCatalog, Charges, QuantitySplit
{
    /** Merkmale dieses Lands (Teilmenge von CountryRules::KNOWN_FEATURES); ohne eigenes Modul keine. */
    public const FEATURES = [];

    public function code(): ?string
    {
        return null;
    }

    public function has(string $feature): bool
    {
        if (!in_array($feature, CountryRules::KNOWN_FEATURES, true)) {
            // ein Programmierfehler (wie RightsService::register), kein Text für Nutzer
            throw new \LogicException("country: feature '$feature' is not listed in CountryRules::KNOWN_FEATURES");
        }
        return in_array($feature, static::FEATURES, true);
    }

    public function deadlines(): Deadlines
    {
        return $this;
    }

    public function rights(): RightsCatalog
    {
        return $this;
    }

    public function charges(): Charges
    {
        return $this;
    }

    public function quantitySplit(): QuantitySplit
    {
        return $this;
    }

    // ── Fristen ──────────────────────────────────────────────────────────

    /**
     * v3.13.0 — Kündigungsstichtag einer Frist von `$months` Monaten zum Ende `$end` (Rechtsgrundlagen Nr. 52): der
     * letzte Tag, an dem die Kündigung zugehen kann, damit die Frist nach §§ 187 Abs. 1, 188 Abs. 2, 3 BGB spätestens
     * mit dem Ablauf von `$end` endet. Vorwärts gerechnet: Zugang am Tag D, die Frist endet am Tag mit derselben Zahl
     * `$months` Monate später, im kürzeren Monat an dessen Letztem.
     *   - Endet der Vertrag am Monatsletzten, ist der Stichtag der Letzte des Monats `$months` davor: Jeder Zugang in
     *     diesem Monat lässt die Frist spätestens am Monatsletzten enden (Ende 29.02.2028, ein Monat → 31.01.2028;
     *     Ende 30.09.2029, sechs Monate → 31.03.2029).
     *   - Sonst der Tag mit derselben Zahl, im kürzeren Monat dessen Letzter (Ende 15.05.2028 → 15.04.2028).
     * Bis v3.12 immer der Tag mit derselben Zahl: bei einem Ende am Monatsletzten 1 bis 3 Tage zu früh, und an diesen
     * Tagen hieß die Frist schon „verpasst“. § 193 BGB verschiebt den Stichtag nicht (BGH, III ZR 172/04).
     *
     * Über den Monatsersten gerechnet (den es in jedem Monat gibt): PHPs `strtotime('2026-03-31 -1 month')` liefert
     * 2026-03-03, einen Stichtag vier Wochen nach dem echten (Lektion 26).
     * v3.15.0 (N1027) — aus ContractService hierher (Fassade ContractService::lastNoticeDay bleibt).
     * @leak N1027 Nr. 19 — deutsches Recht (BGB), heute in jedem Land.
     */
    public function lastNoticeDay(string $end, int $months): string
    {
        $d      = new \DateTimeImmutable($end);
        $target = $d->modify('first day of this month')->sub(new \DateInterval('P' . max(0, $months) . 'M'));
        $len    = (int)$target->format('t');
        $day    = (int)$d->format('j') === (int)$d->format('t') ? $len : min((int)$d->format('j'), $len);
        return $target->setDate((int)$target->format('Y'), (int)$target->format('n'), $day)->format('Y-m-d');
    }

    /**
     * Datum plus Frist (Monate über den Monatsersten geklemmt, Lesson 26).
     * v3.15.0 (N1027) — aus ContractService hierher. @leak N1027 Nr. 19
     */
    public function addNotice(string $date, array $notice): string
    {
        if (($notice['days'] ?? null) !== null) {
            return (new \DateTimeImmutable($date))->modify('+' . (int)$notice['days'] . ' days')->format('Y-m-d');
        }
        $months = (int)($notice['months'] ?? 0);
        $d      = new \DateTimeImmutable($date);
        $target = $d->modify('first day of this month')->add(new \DateInterval("P{$months}M"));
        $day    = min((int)$d->format('j'), (int)$target->format('t'));
        return $target->setDate((int)$target->format('Y'), (int)$target->format('n'), $day)->format('Y-m-d');
    }

    /**
     * Ende minus Frist: der letzte Tag, an dem die Kündigung zugehen kann (Kündigungsstichtag). Tage: Ende minus
     * Tage (§ 188 Abs. 1 BGB: Zugang am Tag D, die Frist endet mit Ablauf von D + Tage). Monate: lastNoticeDay().
     * v3.15.0 (N1027) — aus ContractService hierher. @leak N1027 Nr. 19
     */
    public function subNotice(string $date, array $notice): string
    {
        if (($notice['days'] ?? null) !== null) {
            return (new \DateTimeImmutable($date))->modify('-' . (int)$notice['days'] . ' days')->format('Y-m-d');
        }
        return $this->lastNoticeDay($date, (int)($notice['months'] ?? 0));
    }

    public function billDeadlineDays(string $utility, string $periodTo): ?int
    {
        return null;
    }

    // ── Fristen, Welle 2 (P2b) ───────────────────────────────────────────

    /**
     * A1 — letzter Tag der gesetzlichen Frist für die Rechnung: Ende des Abrechnungszeitraums bzw. der Belieferung
     * (`final`) + Frist des Lands (billDeadlineDays, in Deutschland § 40c Abs. 2 EnWG). null ohne Frist: Land ohne
     * Frist, Arten ohne Frist, Zwischenrechnung (`interim`: monatliche Abrechnung, drei Wochen, bildet die App nicht ab).
     * v3.15.0 (N1027) — aus Config\Rights::billDeadline hierher (Fassade bleibt).
     */
    public function billDeadline(string $utility, string $periodTo, string $kind = 'annual'): ?string
    {
        if ($kind === 'interim' || !Dates::isIsoDate($periodTo)) return null;
        $days = $this->billDeadlineDays($utility, $periodTo);
        return $days === null ? null : Dates::plusDays($periodTo, $days);
    }

    /** Ohne eigenes Modul kein Sonderkündigungsrecht (Config\Rights::specialTerminationDeadline nur für DE). */
    public function specialTerminationDeadline(string $validFrom): ?string
    {
        return null;
    }

    /** Ohne eigenes Modul keine Ankündigungsfrist (wie bisher Config\Rights::announcement für ein Land ohne DEADLINES). */
    public function announcement(string $announcedOn, string $validFrom): ?array
    {
        return null;
    }

    /** Ohne eigenes Modul keine Frist beim Gebührenbescheid. */
    public function feeNoticeDeadline(string $datedOn, ?string $servedOn = null, ?string $receivedOn = null): ?array
    {
        return null;
    }

    /**
     * v3.11.0 (Nachprüfung NP1) — Samstag, Sonntag oder ein gesetzlicher Feiertag, der im ganzen Land gilt
     * (holidays()). Ein Land ohne Feiertagsliste kennt nur das Wochenende.
     * v3.15.0 (N1027) — aus Config\Rights::isNonWorkingDay hierher (Fassade bleibt), Feiertage aus dem Modul.
     */
    public function isNonWorkingDay(string $date): bool
    {
        $day = Dates::utcDay($date);
        if ((int)$day->format('N') >= 6) return true;
        $h = $this->holidays();
        if ($h === null) return false;
        if (in_array($day->format('m-d'), $h['fixed'], true)) return true;
        $easter = Dates::easterSunday((int)$day->format('Y'));
        return in_array(Dates::daysBetween($easter, $day->format('Y-m-d')), $h['easter'], true);
    }

    /**
     * v3.11.0 (Nachprüfung NP1) — der Tag selbst, wenn er ein Werktag ist, sonst der nächste: kein Samstag, kein
     * Sonntag, kein Feiertag des Lands. v3.15.0 (N1027) — aus Config\Rights::nextWorkingDay hierher.
     */
    public function nextWorkingDay(string $date): string
    {
        $d = $date;
        for ($i = 0; $i < 10 && $this->isNonWorkingDay($d); $i++) $d = Dates::plusDays($d, 1);
        return $d;
    }

    /**
     * Gesetzliche Feiertage, die im ganzen Land gelten: feste Tage `MM-DD` und Abstände zum Ostersonntag in Tagen;
     * null ohne Liste (nur das Wochenende).
     *
     * @return array{fixed:list<string>, easter:list<int>}|null
     */
    protected function holidays(): ?array
    {
        return null;
    }

    public function basicSupplyNoticeDays(string $utility, string $on): ?int
    {
        return null;
    }

    public function heatRenewal(string $on): ?array
    {
        return null;
    }

    public function heatRenewalTerm(string $end, string $today): ?array
    {
        return null;
    }

    /**
     * Ohne eigenes Modul kein Hinweis zur Laufzeit. v3.15.0 (N1027, Entscheidung P2-F1 b) — Leck Nr. 22 geschlossen: Bis
     * v3.14 kam der Hinweis mit § 309 Nr. 9 BGB bzw. § 32 AVBFernwärmeV in jedem Land; die Regel steht jetzt in
     * DeRules::termWarning (DeData::TERM_WARNING).
     */
    public function termWarning(array $contract, string $utility): ?string
    {
        return null;
    }

    /**
     * Ohne eigenes Modul keine Frist der Nebenkostenabrechnung. v3.15.0 (N1027, Entscheidung P2-F1 b) — Leck Nr. 35
     * geschlossen: Bis v3.14 stand die Frist nach § 556 Abs. 3 BGB in jedem Land unter „Zu tun“, im Kalender und in
     * Home Assistant; die Regel steht jetzt in DeRules::tenancyStatementDue (DeData::TENANCY_STATEMENT_MONTHS).
     */
    public function tenancyStatementDue(string $periodEnd): ?string
    {
        return null;
    }

    /** Ohne eigenes Modul keine Einwendungsfrist (Leck Nr. 35 geschlossen, wie tenancyStatementDue). */
    public function tenancyObjectionDue(string $receivedOn): ?string
    {
        return null;
    }

    /** Ohne eigenes Modul kein Satz zum Fristende am freien Tag (v3.15.0, N4-F5). */
    public function tenancyStatementDueMayMove(string $due): bool
    {
        return false;
    }

    /**
     * Ohne eigenes Modul keine Frist für die Erstattung der CO₂-Kosten. Die Fassade Co2CostService::claimDeadline fragt
     * wie bisher ohne Land (Deutschland); jeder Aufrufer steht hinter dem CO₂-Schema des Lands.
     */
    public function co2ClaimDue(string $billedOn): ?string
    {
        return null;
    }

    /**
     * v3.15.0 (#128, L-SK1) — Ohne eigenes Modul kein Zahltag für die Abschläge der Einspeisung: Ein Abschlag zählt wie bis
     * dahin ab dem Ersten seines Monats.
     */
    public function feedInAdvancePaidOn(string $month): ?string
    {
        return null;
    }

    // ── Rechte (Welle 2, P2b) ────────────────────────────────────────────

    /** Ohne eigenes Modul keine Regeln (Config\Rights::supports() false). */
    public function rules(): array
    {
        return [];
    }

    public function rule(string $key): ?array
    {
        $r = $this->rules()[$key] ?? null;
        return $r === null ? null : ['key' => $key] + $r + ['cite' => true];
    }

    public function energyUtilities(): array
    {
        return [];
    }

    public function meteringTables(): array
    {
        return [];
    }

    /**
     * A6 — die Tabelle, die an einem Tag gilt (die jüngste mit `from` ≤ Tag), oder null (vor dem Beginn der
     * hinterlegten Tabelle, Land ohne Tabelle). v3.15.0 (N1027) — aus Config\Rights::meteringTableOn hierher.
     */
    public function meteringTableOn(string $date): ?array
    {
        $hit = null;
        foreach ($this->meteringTables() as $t) {
            if ($t['from'] <= $date && ($hit === null || $t['from'] > $hit['from'])) $hit = $t;
        }
        return $hit;
    }

    /**
     * A6 — Preisobergrenze für einen Zählpunkt an einem Tag: die höchste einschlägige Fallgruppe (§ 30 Abs. 5 MsbG),
     * beim intelligenten Messsystem ohne Gruppe der optionale Einbau. Unbekannter Verbrauch oder unbekannte Leistung
     * (null) zählen als „nicht einschlägig“. null: keine Tabelle für den Tag, konventioneller oder unbekannter Zähler.
     * v3.15.0 (N1027) — aus Config\Rights::meteringCap hierher (Fassade bleibt); die Tabellen liefert das Land.
     */
    public function meteringCap(string $date, string $device, ?float $kwhPerYear, ?float $pvKw = null, bool $para14a = false): ?array
    {
        $table = $this->meteringTableOn($date);
        if ($table === null || !in_array($device, ['mme', 'imsys'], true)) return null;
        // v3.12.0 — Grenzen gerundet vergleichen: Ein Jahreswert aus Monaten oder einer hochgerechneten
        // Rechnung trägt Gleitkomma-Reste (6000 ÷ 365 × 365 = 6000,000000000001), und „über 6 000“ heißt
        // mehr als die Grenze, nicht deren Rundungsrest. Sechs Stellen sind feiner als jedes Zählwerk.
        $kwhPerYear = $kwhPerYear === null ? null : round($kwhPerYear, 6);
        $pvKw = $pvKw === null ? null : round($pvKw, 6);
        $pick = null;
        $fallback = null;
        foreach ($table['cases'] as $c) {
            if ($c['device'] !== $device) continue;
            $byKwh = isset($c['kwh_above']) && $kwhPerYear !== null && $kwhPerYear > $c['kwh_above']
                && (!isset($c['kwh_upto']) || $kwhPerYear <= $c['kwh_upto']);
            $byKw = isset($c['kw_above']) && $pvKw !== null && $pvKw > $c['kw_above']
                && (!isset($c['kw_upto']) || $pvKw <= $c['kw_upto']);
            $by14a = !empty($c['para_14a']) && $para14a;
            $grouped = isset($c['kwh_above']) || isset($c['kw_above']) || !empty($c['para_14a']);
            if (!$grouped) { $fallback = $c; continue; }
            if (!$byKwh && !$byKw && !$by14a) continue;
            // höchste Grenze; „angemessen“ (null) steht über jedem Betrag
            if ($pick === null || $c['cap_eur'] === null || ($pick['cap_eur'] !== null && $c['cap_eur'] > $pick['cap_eur'])) $pick = $c;
        }
        $c = $pick ?? $fallback;
        return $c === null ? null : ['case' => (string)$c['case'], 'cap_eur' => $c['cap_eur'] === null ? null : (float)$c['cap_eur'],
                                     'rule' => (string)$c['rule'], 'from' => $table['from']];
    }

    public function meteringOneOffEur(string $on): ?float
    {
        return null;
    }

    /** Ohne eigenes Modul meldet ein Land keine Prüfungen an. */
    public function checks(): array
    {
        return [];
    }

    public function letterTemplates(): ?string
    {
        return null;
    }

    // ── Preise und Abgaben ───────────────────────────────────────────────

    public function co2PriceYears(): array
    {
        return [];
    }

    public function co2HeatEts1PriceYears(): array
    {
        return [];
    }

    public function evFlatRateYears(): array
    {
        return [];
    }

    public function co2StromYears(): array
    {
        return [];
    }

    /** Ohne eigenes Modul kein Satz (Fassaden ohne Land fragen Deutschland, wie bisher). */
    public function vatPct(string $utility, string $on): ?float
    {
        return null;
    }

    /** Ohne eigenes Modul keine Aufteilung der CO₂-Kosten. */
    public function co2SplitReductions(string $on): ?array
    {
        return null;
    }

    /** Ohne eigenes Modul kein Hinweis auf negative Börsenpreise. */
    public function negativePriceRule(string $commissionedOn): bool
    {
        return false;
    }

    /** v3.15.0 (E72) — Ohne eigenes Modul keine Grenze der Einspeisung und kein Hinweis darauf. */
    public function newPvFeedInCap(string $on): ?array
    {
        return null;
    }

    /**
     * v3.15.0 (E72, eeg2) — gilt eine Grenze in der Form von newPvFeedInCap (`in_force`) für eine neue Anlage? Die Regel liest
     * nur die Felder der Grenze; ein Land ohne Grenze fragt nie (newPvFeedInCap null). Für DE (§ 9 EEG 2027, DeData::FEED_IN_CAP):
     *   always  ohne Smart Meter (`no`) oder ab `always_from_kw` bis unter `always_below_kw` (§ 9 Abs. 2b: dauerhaft)
     *   none    mit Smart Meter (`yes`) und bekannter Leistung unter `always_from_kw` (§ 9 Abs. 2: nur bis zum Smart Meter),
     *           ab `always_below_kw` (§ 9 Abs. 2 Satz 1 Nr. 1: keine Grenze als Anteil) und für ein Steckersolargerät
     *           (§ 9 Abs. 2 letzter Satz: Satz 1 Nr. 3 „ist nicht anzuwenden auf Steckersolargeräte“)
     *   range   sonst: `open`, oder `yes` ohne kWp (dann ist offen, ob die Leistung die Grenze erreicht; Paket eeg F2 A)
     * Vorher in ScenarioHousehold::capApplies (bleibt als Fassade).
     *
     * @param array{share:float, always_from_kw:float, always_below_kw?:?float} $cap
     */
    public function feedInCapApplies(array $cap, string $smartMeter, ?float $kwp, bool $plugIn = false): string
    {
        if ($plugIn) return 'none';
        $below = isset($cap['always_below_kw']) ? (float)$cap['always_below_kw'] : null;
        if ($kwp !== null && $below !== null && $kwp >= $below) return 'none';
        if ($smartMeter === 'no' || ($kwp !== null && $kwp >= (float)$cap['always_from_kw'])) return 'always';
        if ($smartMeter === 'yes' && $kwp !== null) return 'none';
        return 'range';
    }

    /** v3.15.0 (E72, eeg2) — Ohne eigenes Modul keine Vergütung neuer PV: der Wert bleibt offen. */
    public function newPvFeedIn(string $commissionedOn, ?float $kwp): ?array
    {
        return null;
    }

    /** v3.15.0 (st27) — Ohne eigenes Modul keine Steueränderung auf den Arbeitspreis (kein Hinweis). */
    public function taxChanges(string $utility, string $from, string $to): array
    {
        return [];
    }

    /** v3.15.0 (B3) — Ohne eigenes Modul keine Netzentgelt-Module für steuerbare Verbrauchseinrichtungen. */
    public function para14aModules(string $on): ?array
    {
        return null;
    }

    /** v3.15.0 (B3) — Ohne eigenes Modul keine Umlagen, die für eine Wärmepumpe entfallen. */
    public function enfgLevies(int $year): ?array
    {
        return null;
    }

    /** v3.15.0 (B3) — Ohne eigenes Modul keine Rechnung „Modul 1 oder 2“ (die Karte bleibt aus). */
    public function gridModules(array $in): ?array
    {
        return null;
    }

    /**
     * v3.15.0 (W1) — gemessene Jahresarbeitszahlen eines Feldtests im Land, als Vergleichswert neben der Eingabe der
     * Werkstatt (nie als Vorgabe). Ohne eigenes Modul keiner.
     *
     * @return array{kind:string,systems:int,min:float,max:float,mean:float,period:int,source:string}|null
     */
    public function heatPumpFieldJaz(string $on): ?array
    {
        return null;
    }

    /** v3.15.0 (K2) — Ohne eigenes Modul keine Richtwerte: Die Werkstatt lässt Kosten und Preise offen. */
    public function workshopData(string $on): array
    {
        return [];
    }

    /** v3.15.0 (C1) — Ohne eigenes Modul nennt die Oberfläche keine Länderwerte, also kein ⓘ mit Quelle. */
    public function valueSources(): array
    {
        return [];
    }

    /**
     * v3.1.0 (CALC-28) — Wärmemenge für Warmwasser nach HeizkostenV § 9 Abs. 2:
     * 2,5 kWh je m³ und Kelvin über 10 °C. 1 m³ bei 60 °C = 125 kWh. Ein
     * Rechenwert, kein Messwert.
     * v3.15.0 (N1027) — aus ConsumptionService hierher (Fassade ConsumptionService::dhwKwh bleibt).
     * @leak N1027 Nr. 45 — deutsche Verordnung, heute in jedem Land (als Rechenwert vertretbar, Entscheidung P2-F1 b).
     */
    public function dhwKwh(float $m3, float $tempC): float
    {
        return $m3 <= 0 || $tempC <= 10 ? 0.0 : round(2.5 * $m3 * ($tempC - 10), 1);
    }

    // ── Mengenaufteilung (F1045) ─────────────────────────────────────────

    /** Tagesanteilig, wie die App bis 3.14 überall rechnet. */
    public function billingDayWeights(string $utility, array $meter, string $from, string $toExcl, ?\Closure $dailyMean = null): ?\Closure
    {
        return null;
    }

    /** Ohne eigenes Modul gleichmäßig nach Tagen (ein Land ohne Regel bleibt, wie die App bis 3.14 rechnet). */
    public function billingMethod(string $utility, array $meter, string $on): string
    {
        return 'days';
    }

    /** Ohne eigenes Modul kein Gradtagzahlverfahren: Auch ein Vertrag, der es wählt, teilt nach Tagen. */
    public function degreeDayWeights(string $from, string $toExcl, \Closure $dailyMean): ?\Closure
    {
        return null;
    }
}
