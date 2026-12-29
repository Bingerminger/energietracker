<?php
declare(strict_types=1);

namespace Energietracker\Country\De;

use Energietracker\Config\Rights;
use Energietracker\Config\Utilities;
use Energietracker\Country\BaseRules;
use Energietracker\Country\DatedValue;
use Energietracker\Support\Dates;

/**
 * v3.15.0 (N1027) — Länderkern Deutschland: die Regeln. Daten mit Gültigkeit und Quelle in DeData, Rechte-Regeln in
 * DeRights, Logik hier; was nicht überschrieben ist, gilt wie in BaseRules (etwa die Fristrechnung nach §§ 187, 188 BGB).
 *
 * Welle 1 (P2a): Merkmale, Rechnungsfrist, Jahrestabellen. Welle 2 (P2b): Fristen und Rechte. Welle 3 (P2c): Preise,
 * Steuern, CO₂. F1045 (P3a): Mengenaufteilung bei Gas nach DVGW G 685 (billingDayWeights).
 */
final class DeRules extends BaseRules
{
    public const FEATURES = ['rights', 'letters', 'basic_supply', 'heat_renewal', 'bill_deadline', 'co2_price', 'co2_split',
        'ev_flat_rate', 'feed_in_cap', 'efficiency_class', 'reference_links', 'negative_price_hint', 'market_prices', 'feed_in_rate'];

    public function code(): ?string
    {
        return 'DE';
    }

    public function billDeadlineDays(string $utility, string $periodTo): ?int
    {
        $v = DatedValue::at(DeData::BILL_DEADLINE_DAYS, $periodTo, $utility);
        return $v === null ? null : (int)$v;
    }

    // ── Fristen, Welle 2 (P2b) ───────────────────────────────────────────

    /**
     * A3 — die Kündigung zum Tag der Preisänderung muss vorher zugehen: Termin ist der Tag davor (§ 41 Abs. 5 Satz 4
     * EnWG; Grundversorgung § 5 Abs. 3 StromGVV/GasGVV; Auslegung der Verbraucherzentrale, Rechtsgrundlagen Nr. 21). Nennt das
     * Schreiben ein früheres Datum, gilt das frühere als Termin, der Text nennt beide (Entscheidung 7c), das entscheidet
     * der Aufrufer. v3.15.0 (N1027) — aus Config\Rights::specialTerminationDeadline hierher (Fassade bleibt).
     */
    public function specialTerminationDeadline(string $validFrom): ?string
    {
        return Dates::plusDays($validFrom, -1);
    }

    /**
     * A3, C — Ankündigungsfrist einer Preisänderung. Beide Fälle, der Aufrufer wählt nach `supply_kind` (unbekannt:
     * nur dann ein Befund, wenn auch die mildere Frist verfehlt ist):
     *   special  spätestens einen Monat vor dem Wirksamwerden (§ 41 Abs. 5 Satz 2 EnWG, DeData::ANNOUNCE_SPECIAL_MONTHS)
     *   basic    mindestens sechs Wochen vorher, wirksam zum Monatsbeginn (§ 5 Abs. 2 GVV, DeData::ANNOUNCE_BASIC_DAYS);
     *            `month_start` false, wenn valid_from kein Monatserster ist
     * v3.13.0 (Entscheidung des Maintainers vom 16.11.2026) — gerechnet wie der Kündigungsstichtag (Vorwärtsprobe,
     * §§ 187, 188 BGB, lastNoticeDay): Die Frist beginnt am Tag nach dem Schreiben und muss mit dem letzten Tag des alten
     * Preises abgelaufen sein. `announce_by` ist der letzte rechtzeitige Tag. Bis v3.12 galt ein Kalendermonat bzw.
     * 42 Tage Abstand (valid_from − 1 Monat, Monatsende geklemmt): Der eine Tag, den diese Rechnung noch rechtzeitig
     * nennt, die Vorwärtsprobe nicht, heißt `tight` („knapp, prüfen“; keine Entscheidung belegt beide Lesarten,
     * maßgeblich ist der Zugang). `late` erst danach: zu spät nach beiden Rechnungen. Fällt der Tag im Vormonat weg
     * (Änderung zum 31.03.), stimmen beide überein, und es gibt keinen knappen Tag.
     * Es gilt die Frist am Tag des Wirksamwerdens. null bei einem ungültigen Datum.
     * v3.15.0 (N1027) — aus Config\Rights::announcement hierher (Fassade bleibt).
     */
    public function announcement(string $announcedOn, string $validFrom): ?array
    {
        if (!Dates::isIsoDate($announcedOn) || !Dates::isIsoDate($validFrom)) return null;
        $months = DatedValue::at(DeData::ANNOUNCE_SPECIAL_MONTHS, $validFrom);
        $days = DatedValue::at(DeData::ANNOUNCE_BASIC_DAYS, $validFrom);
        if ($months === null || $days === null) return null;
        $months = (int)$months;
        $days = (int)$days;
        $lastOld = Dates::plusDays($validFrom, -1);   // letzter Tag des alten Preises
        // Vorwärtsprobe: letzter Tag, dessen Frist spätestens mit dem letzten Tag des alten Preises abläuft
        $special = $this->lastNoticeDay($lastOld, $months);
        $basic = Dates::plusDays($lastOld, -$days);
        // die Rechnung bis v3.12 (Kalenderabstand): bis zu diesem Tag „knapp“, danach zu spät nach beiden
        $specialCalendar = max($special, Dates::plusMonths($validFrom, -$months));
        $basicCalendar = Dates::plusDays($validFrom, -$days);
        return [
            'days_before' => Dates::daysBetween($announcedOn, $validFrom),
            'special' => ['announce_by' => $special, 'late' => $announcedOn > $specialCalendar,
                          'tight' => $announcedOn > $special && $announcedOn <= $specialCalendar],
            'basic' => ['announce_by' => $basic, 'late' => $announcedOn > $basicCalendar,
                        'tight' => $announcedOn > $basic && $announcedOn <= $basicCalendar,
                        'month_start' => substr($validFrom, 8, 2) === '01'],
        ];
    }

    /**
     * A7 — Frist für Widerspruch oder Klage gegen einen Gebührenbescheid: Bekanntgabe am vierten Tag nach der Aufgabe
     * zur Post (bewusst vom Bescheiddatum: der früheste mögliche Ablauf), mit Zustellungsurkunde der Tag der Zustellung;
     * dann ein Monat (§§ 187 Abs. 1, 188 Abs. 2, 3 BGB: fehlt der Tag im Monat, der letzte) = `nominal_end`.
     * v3.11.0 (Nachprüfung NP1) — fällt dieser Tag auf Samstag, Sonntag oder einen bundesweiten Feiertag, endet die
     * Frist am nächsten Werktag (§ 57 Abs. 2 VwGO, § 222 Abs. 2 ZPO; § 31 Abs. 3 VwVfG; § 108 Abs. 3 AO;
     * Rechtsgrundlagen Nr. 60): `deadline`. Termin, Befund, Brief und Kalender nennen `deadline`.
     * v3.12.0 — ein eingetragener Zugang (`received_on`) nach dem vierten Tag verschiebt die Bekanntgabe (§ 41 Abs. 2
     * Satz 3 VwVfG; § 122 Abs. 2 AO, letzter Halbsatz; Wortlaut abgerufen 2026-11-09). Ein früherer Zugang ändert nichts,
     * eine Zustellung geht vor. `basis`: served | received | post. Nur mit Zustellung ist das Ende sicher: `soft_until`
     * = `deadline`. Sonst bis `soft_until` „möglicherweise abgelaufen“:
     *   post      Ende + Config\Rights::NOTICE_SOFT_DAYS (App-Schwelle);
     *   received  das späteste Ende: Zur Post ging der Bescheid spätestens am Tag des Zugangs, der vierte Tag danach
     *             ist die späteste Bekanntgabe.
     * Es gelten die Fristen am Bescheiddatum. v3.15.0 (N1027) — aus Config\Rights::feeNoticeDeadline hierher.
     */
    public function feeNoticeDeadline(string $datedOn, ?string $servedOn = null, ?string $receivedOn = null): ?array
    {
        if (!Dates::isIsoDate($datedOn)) return null;
        $postalDays = DatedValue::at(DeData::NOTICE_POSTAL_DAYS, $datedOn);
        $months = DatedValue::at(DeData::NOTICE_MONTHS, $datedOn);
        if ($postalDays === null || $months === null) return null;
        $postal = Dates::plusDays($datedOn, (int)$postalDays);
        [$known, $basis] = match (true) {
            $servedOn !== null && Dates::isIsoDate($servedOn)                          => [$servedOn, 'served'],
            $receivedOn !== null && Dates::isIsoDate($receivedOn) && $receivedOn > $postal => [$receivedOn, 'received'],
            default                                                                       => [$postal, 'post'],
        };
        $nominal = Dates::plusMonths($known, (int)$months);
        $deadline = $this->nextWorkingDay($nominal);
        $soft = match ($basis) {
            'post'     => Dates::plusDays($deadline, Rights::NOTICE_SOFT_DAYS),
            'received' => max($deadline, $this->nextWorkingDay(
                              Dates::plusMonths(Dates::plusDays((string)$receivedOn, (int)$postalDays), (int)$months))),
            default    => $deadline,
        };
        return ['known_on' => $known, 'nominal_end' => $nominal, 'deadline' => $deadline, 'basis' => $basis, 'soft_until' => $soft];
    }

    /** Die bundesweiten Feiertage (DeRights::NATIONWIDE_HOLIDAYS, Rechtsgrundlagen Nr. 61). */
    protected function holidays(): ?array
    {
        return DeRights::NATIONWIDE_HOLIDAYS;
    }

    /** Grundversorgung Strom und Gas: zwei Wochen zu jedem Tag (§ 20 Abs. 1 StromGVV/GasGVV, DeData::BASIC_NOTICE_DAYS). */
    public function basicSupplyNoticeDays(string $utility, string $on): ?int
    {
        $v = DatedValue::at(DeData::BASIC_NOTICE_DAYS, $on, $utility);
        return $v === null ? null : (int)$v;
    }

    /** Fernwärme: fünf Jahre Verlängerung, neun Monate Frist (§ 32 Abs. 1 AVBFernwärmeV, DeData::HEAT_RENEWAL). */
    public function heatRenewal(string $on): ?array
    {
        $v = DatedValue::at(DeData::HEAT_RENEWAL, $on);
        return is_array($v) ? ['months' => (int)$v['months'], 'notice_months' => (int)$v['notice_months']] : null;
    }

    /**
     * v3.11.0 — die laufende Verlängerung eines Fernwärmevertrags nach § 32 Abs. 1 AVBFernwärmeV: die
     * erste Verlängerung um fünf Jahre ab dem Laufzeitende, deren Kündigungstag (neun Monate vor ihrem Ablauf) heute
     * noch nicht vorbei ist. Ein abweichender Vertrag geht vor; das sagt der Text dazu.
     * v3.13.0 — Die Verlängerung beginnt am Tag nach dem Ende und läuft fünf Jahre (§§ 187 Abs. 2, 188 Abs. 2 BGB):
     * `until` = der Tag vor dem Tag mit derselben Zahl fünf Jahre nach dem Beginn; fehlt er (Beginn 29.02.), endet sie
     * am 28.02. Bis v3.12 Ende + 60 Monate, geklemmt, bei einem Ende am 28.02. vor einem Schaltjahr einen Tag zu früh
     * (28.02.2027 → 28.02.2032 statt 29.02.2032). Der Kündigungstag ist lastNoticeDay() wie bei jeder Frist in Monaten.
     * Es gilt die Regel am Vertragsende. v3.15.0 (N1027) — aus ContractService::heatRenewalTerm hierher (Fassade bleibt).
     */
    public function heatRenewalTerm(string $end, string $today): ?array
    {
        $r = $this->heatRenewal($end);
        if ($r === null) return null;
        $next = (new \DateTimeImmutable($end))->modify('+1 day');
        for ($k = 1; $k <= 40; $k++) {
            // ohne Klemmen: Beginn 29.02. + fünf Jahre läuft auf den 01.03. über, der Tag davor ist der 28.02.
            $until = $next->modify('+' . ($r['months'] * $k) . ' months')->modify('-1 day')->format('Y-m-d');
            $cancelBy = $this->lastNoticeDay($until, $r['notice_months']);
            if ($cancelBy >= $today) return ['until' => $until, 'cancel_by' => $cancelBy];
        }
        return ['until' => $until, 'cancel_by' => $cancelBy];
    }

    /**
     * v3.1.0 (H5, MKT-24), v3.11.0 (F1035, B2) — Hinweis beim Speichern, wenn die Mindestlaufzeit länger ist als
     * vorgesehen (DeData::TERM_WARNING: Strom und Gas 24 Monate, Fernwärme zehn Jahre; Wasser und andere Arten nie). Die
     * Grenze gilt am Vertragsbeginn, gerechnet wie bisher: Beginn + Monate − 1 Tag.
     * v3.15.0 (N1027, Entscheidung P2-F1 b) — nur in Deutschland; bis v3.14 in jedem Land (BaseRules, Leck Nr. 22).
     */
    public function termWarning(array $contract, string $utility): ?string
    {
        $start = (string)($contract['start'] ?? '');
        $min = (string)($contract['min_term_end'] ?? '');
        $rule = $start !== '' ? DatedValue::at(DeData::TERM_WARNING, $start, $utility) : null;
        if (is_array($rule) && $min !== '' && $min > date('Y-m-d', (int)strtotime("$start +{$rule['months']} months -1 day"))) {
            return (string)$rule['warning'];
        }
        return null;
    }

    /**
     * v3.1.0 (H3, F1008) — Nebenkostenabrechnung: fällig zwölf Monate nach dem Ende des Abrechnungszeitraums (§ 556
     * Abs. 3 Satz 2 BGB, DeData::TENANCY_STATEMENT_MONTHS). v3.15.0 (N1027, P2-F1 b) — nur in Deutschland (bis v3.14
     * BaseRules, Leck Nr. 35). v3.15.0 (N4, E34) — Fristende nach monthsAfterEvent(): Ende 29.02.2024 → 28.02.2025.
     * Der Fristbeginn ist das Ende des Zeitraums (§ 187 Abs. 1 BGB, wie bisher; der Wortlaut lässt Abs. 2 offen, der
     * nur beim Ende am 28.02. vor einem Schaltjahr einen Tag später ergäbe; Rückfallregel N4-F2).
     * v3.15.0 (N4-F5, Entscheidung E63) — immer das früheste Ende, auch am Wochenende oder Feiertag (E34: nie zu spät).
     * Ob § 193 BGB es verschiebt, ist nicht abschließend geklärt; das sagt tenancyStatementDueMayMove() am Termin.
     */
    public function tenancyStatementDue(string $periodEnd): ?string
    {
        $months = DatedValue::at(DeData::TENANCY_STATEMENT_MONTHS, $periodEnd);
        return $months === null ? null : self::monthsAfterEvent($periodEnd, (int)$months);
    }

    /**
     * v3.15.0 (N4-F5, Entscheidung E63) — Fällt das früheste Ende der Abrechnungsfrist auf einen Samstag, Sonntag oder
     * bundesweiten Feiertag (Nr. 61), sagt der Termin in einem Satz, dass nach verbreiteter Ansicht der nächste Werktag
     * gilt und das gerichtlich nicht abschließend geklärt ist. Grundlage ist die Regel `de.bgb.193` (DeRights, Status U):
     * Sie muss im Länderkern stehen; zitiert wird sie nie (Rights::citable ist bei U falsch), der Satz nennt keine Norm.
     */
    public function tenancyStatementDueMayMove(string $due): bool
    {
        return Dates::isIsoDate($due) && $this->rule('de.bgb.193') !== null && $this->isNonWorkingDay($due);
    }

    /**
     * v3.1.0 — Einwände bis zwölf Monate nach Zugang (§ 556 Abs. 3 Satz 5 BGB, DeData::TENANCY_OBJECTION_MONTHS).
     * v3.15.0 (N4, E34) — Fristende nach monthsAfterEvent(): Zugang 29.02.2024 → 28.02.2025.
     */
    public function tenancyObjectionDue(string $receivedOn): ?string
    {
        $months = DatedValue::at(DeData::TENANCY_OBJECTION_MONTHS, $receivedOn);
        return $months === null ? null : self::monthsAfterEvent($receivedOn, (int)$months);
    }

    /**
     * v3.15.0 (N4, E34) — Ende einer Frist von `$months` Monaten, die mit einem Ereignis am Tag `$date` beginnt
     * (§ 186, § 187 Abs. 1, § 188 Abs. 2, 3 BGB): der Tag mit derselben Zahl `$months` Monate später; fehlt er im
     * letzten Monat, dessen Letzter. Bis v3.14 rechnete PHP `Datum + 12 months` ohne Klemmen und nannte nach einem
     * 29.02. den 01.03., einen Tag zu spät (Lektion 26). An jedem anderen Tag ist das Ergebnis gleich.
     * Kein gültiges Datum (Altwerte): wie bis v3.14, damit ein gespeicherter Wert keinen Fehler auslöst.
     */
    private static function monthsAfterEvent(string $date, int $months): string
    {
        if (!Dates::isIsoDate($date)) return date('Y-m-d', (int)strtotime("$date +$months months"));
        return Dates::plusMonths($date, $months);
    }

    // ── Rechte (Welle 2, P2b) ────────────────────────────────────────────

    public function rules(): array
    {
        return DeRights::RULES;
    }

    public function energyUtilities(): array
    {
        return DeRights::ENERGY_UTILITIES;
    }

    public function meteringTables(): array
    {
        return DeRights::METERING_CAPS;
    }

    public function meteringOneOffEur(string $on): ?float
    {
        $v = DatedValue::at(DeData::METERING_ONE_OFF_EUR, $on);
        return $v === null ? null : (float)$v;
    }

    public function checks(): array
    {
        return DeRights::CHECKS;
    }

    /** Die Briefbausteine bleiben in 3.15 liegen (Tests lesen den Pfad, Vorklärung P2 §2.1); LetterService liest sie. */
    public function letterTemplates(): ?string
    {
        return dirname(__DIR__, 2) . '/Services/Letters/de.json';
    }

    // ── Preise und Abgaben ───────────────────────────────────────────────

    public function co2PriceYears(): array
    {
        return DeData::CO2_PRICE_EUR_T;
    }

    /** v3.15.0 (co2) — § 3 Abs. 4 Nr. 4 b CO2KostAufG, je Jahr der Rechnungsstellung (DeData::CO2_PRICE_HEAT_ETS1_EUR_T) */
    public function co2HeatEts1PriceYears(): array
    {
        return DeData::CO2_PRICE_HEAT_ETS1_EUR_T;
    }

    public function evFlatRateYears(): array
    {
        return DeData::EV_FLAT_RATE_CT;
    }

    public function co2StromYears(): array
    {
        return DeData::CO2_STROM_G_PER_KWH;
    }

    // ── Preise, Steuern, CO₂, Welle 3 (P2c) ──────────────────────────────

    /**
     * Umsatzsteuer in % am Tag: der befristet ermäßigte Satz für Gas und Fernwärme (§ 28 Abs. 5 UStG,
     * DeData::VAT_REDUCED_ENERGY_PCT), sonst der Regelsatz (§ 12 Abs. 1 UStG, DeData::VAT_STANDARD_PCT).
     * v3.15.0 (N1027) — die Rechnung aus Config\Countries::co2Vat (Fassade bleibt, monatsweise).
     */
    public function vatPct(string $utility, string $on): ?float
    {
        $v = DatedValue::at(DeData::VAT_REDUCED_ENERGY_PCT, $on, $utility) ?? DatedValue::at(DeData::VAT_STANDARD_PCT, $on);
        return $v === null ? null : (float)$v;
    }

    /** Kürzungen der CO₂-Aufteilung am Tag (§ 6 Abs. 3, § 9 CO2KostAufG; DeData::CO2_SPLIT_REDUCTIONS). */
    public function co2SplitReductions(string $on): ?array
    {
        $v = DatedValue::at(DeData::CO2_SPLIT_REDUCTIONS, $on);
        return is_array($v) ? $v : null;
    }

    /** § 51 EEG: Anlagen, die seit dem 25.02.2025 in Betrieb sind (DeData::NEGATIVE_PRICE_RULE, Zeile am Tag der Inbetriebnahme). */
    public function negativePriceRule(string $commissionedOn): bool
    {
        return DatedValue::at(DeData::NEGATIVE_PRICE_RULE, $commissionedOn) === true;
    }

    /**
     * v3.15.0 (E72) — Grenze der Einspeisung einer neuen PV am Tag ihrer Inbetriebnahme `$on` (DeData::EEG_2027,
     * DeData::FEED_IN_CAP; § 9 Abs. 2 und 2b EEG 2027). Vor dem 01.01.2027 null (§ 100 Abs. 1: altes Recht). Die Grenze steht
     * in Teil 2 des EEG und gilt ohne den Vorbehalt des § 104.
     */
    public function newPvFeedInCap(string $on): ?array
    {
        return self::feedInCapOf(DeData::EEG_2027, DeData::FEED_IN_CAP, $on);
    }

    /**
     * Die Regel ohne Daten des Moduls (testbar mit erfundenem Stand und erfundenen Werten):
     *   nicht verkündet (`promulgated_on` null)  → `pending` mit Quelle und den angekündigten Änderungen, keine Werte
     *   verkündet, ohne Werte                    → \LogicException: Programmierfehler, nie still ohne Grenze rechnen
     *   verkündet, mit Werten                    → die Zeile am Tag `$on` (`in_force`), vor ihrem Beginn null
     *
     * @param array{stage:string, promulgated_on:?string, changes:list<string>, source:string} $law
     * @param list<array{valid_from:?string, valid_to:?string, value:array{share:float, always_from_kw:float, always_below_kw?:float}, source:string}>|null $rows
     * @return array{status:string, source:string, changes?:list<string>, share?:float, always_from_kw?:float, always_below_kw?:?float}|null
     */
    public static function feedInCapOf(array $law, ?array $rows, string $on): ?array
    {
        if ($law['promulgated_on'] === null) {
            return ['status' => 'pending', 'source' => (string)$law['source'], 'changes' => array_values($law['changes'])];
        }
        if ($rows === null || $rows === []) {
            // Programmierfehler (Tag der Verkündung ohne Werte), nie still ohne Grenze rechnen; Text nur fürs Log
            throw new \LogicException('EEG 2027 promulgated without values for the feed-in limit (DeData, DeRules::newPvFeedInCap)');
        }
        foreach ($rows as $row) {
            if (DatedValue::at([$row], $on) === null) continue;
            return ['status' => 'in_force', 'share' => (float)$row['value']['share'], 'always_from_kw' => (float)$row['value']['always_from_kw'],
                    'always_below_kw' => isset($row['value']['always_below_kw']) ? (float)$row['value']['always_below_kw'] : null,
                    'source' => (string)$row['source']];
        }
        return null;
    }

    /**
     * v3.15.0 (E72, eeg2) — Vergütung einer neuen PV auf, an oder in einem Gebäude, die am Tag `$commissionedOn` in Betrieb
     * geht, mit `$kwp` installierter Leistung (null: unbekannt). Daten: DeData::EEG_2027, FEED_IN_TARIFF, NEW_PV_VALUE_CT,
     * NEW_PV_DEGRESSION, NEW_PV_DEDUCTION_CT. Form: feedInOf.
     */
    public function newPvFeedIn(string $commissionedOn, ?float $kwp): ?array
    {
        return self::feedInOf(DeData::EEG_2027, ['tariff' => DeData::FEED_IN_TARIFF, 'value' => DeData::NEW_PV_VALUE_CT,
            'degression' => DeData::NEW_PV_DEGRESSION, 'deduction' => DeData::NEW_PV_DEDUCTION_CT], $commissionedOn, $kwp);
    }

    /** Jahre der Zahlung, die feedInOf einzeln nennt; ab dem letzten bleiben alle Werte des Gesetzes gleich. */
    public const FEED_IN_YEARS_UNTIL = 2030;

    /**
     * Die Regel ohne Daten des Moduls (testbar mit erfundenen Zeilen):
     *   nicht verkündet                      → `pending` (wie feedInCapOf)
     *   vor `in_force_from` in Betrieb       → null (§ 100 Abs. 1: altes Recht; dessen Sätze stehen nicht im Länderkern)
     *   Leistung unbekannt                   → `kind` `size_unknown`, `ct` null
     *   ohne Anspruch nach § 21 Abs. 1 Nr. 1 → `kind` `market_value` (ab `kw_below` oder Inbetriebnahme nach der letzten
     *                                          Zeile), `ct` null: eine Zahl nennt die App nicht (E72)
     *   sonst                                → `kind` `feed_in_tariff`; je Jahr der Zahlung ab dem Jahr der Inbetriebnahme
     *                                          bis FEED_IN_YEARS_UNTIL (`by_year`: anzulegender Wert nach § 49, Abzug,
     *                                          Vergütung); `ct` ist die Vergütung im Jahr der Inbetriebnahme
     * Immer dabei: `commissioned_on`, `state_aid` (`pending` ohne `state_aid_approved_on`, sonst `approved`; § 104) und die
     * Quellen (`sources`). Leer bleibt nichts still: eine Zeile ohne Wert für ein Jahr ist ein Programmierfehler.
     *
     * @param array<string,mixed> $law DeData::EEG_2027
     * @param array{tariff:list<array<string,mixed>>, value:list<array<string,mixed>>, degression:list<array<string,mixed>>, deduction:list<array<string,mixed>>} $t
     * @return array<string,mixed>|null
     */
    public static function feedInOf(array $law, array $t, string $commissionedOn, ?float $kwp): ?array
    {
        if ($law['promulgated_on'] === null) {
            return ['status' => 'pending', 'source' => (string)$law['source'], 'changes' => array_values($law['changes'])];
        }
        if ($commissionedOn < (string)$law['in_force_from']) return null;
        $aid = ($law['state_aid_approved_on'] ?? null) !== null ? 'approved' : 'pending';
        $out = ['status' => 'in_force', 'commissioned_on' => $commissionedOn, 'state_aid' => $aid,
                'state_aid_source' => $aid === 'pending' ? (string)$law['state_aid_source'] : null, 'source' => (string)$law['source']];
        $tariffRow = self::rowAt($t['tariff'], $commissionedOn);
        // § 21 nennt auch, wer ohne feste Vergütung bleibt (Marktwert): seine Quelle gilt in jedem Fall
        $sources = [(string)($tariffRow['source'] ?? $t['tariff'][0]['source'] ?? $law['source'])];
        if ($aid === 'pending') $sources[] = (string)$law['state_aid_source'];
        if ($kwp === null) return $out + ['kind' => 'size_unknown', 'ct' => null, 'kw_below' => $tariffRow['value']['kw_below'] ?? null, 'sources' => $sources];
        $valueRow = self::rowAt($t['value'], $commissionedOn);
        if ($tariffRow === null || $valueRow === null || $kwp >= (float)$tariffRow['value']['kw_below'] || $kwp >= (float)$valueRow['value']['kw_below']) {
            return $out + ['kind' => 'market_value', 'ct' => null, 'kw_below' => $tariffRow['value']['kw_below'] ?? null, 'sources' => $sources];
        }
        $deg = self::rowAt($t['degression'], $commissionedOn);
        $steps = $deg !== null ? self::degressionSteps((string)$deg['valid_from'], (int)$deg['value']['months'], $commissionedOn) : 0;
        $factor = $deg !== null ? (1.0 - (float)$deg['value']['pct'] / 100.0) ** $steps : 1.0;
        $dec = $deg !== null ? (int)$deg['value']['decimals'] : 2;
        $sources[] = (string)$valueRow['source'];
        if ($steps > 0) $sources[] = (string)$deg['source'];
        $year0 = (int)substr($commissionedOn, 0, 4);
        $byYear = [];
        for ($y = $year0; $y <= max($year0, self::FEED_IN_YEARS_UNTIL); $y++) {
            $base = null;
            foreach ($valueRow['value']['years'] as [$from, $to, $ct]) {
                if (($from === null || $y >= $from) && ($to === null || $y <= $to)) { $base = (float)$ct; break; }
            }
            $ded = DatedValue::at($t['deduction'], sprintf('%04d-01-01', $y));
            if ($base === null || $ded === null) {
                // Programmierfehler: eine Zeile des Gesetzes ohne Wert für ein Jahr; nie still mit 0 rechnen (Text fürs Log)
                throw new \LogicException("EEG 2027 feed-in table without a value for $y");
            }
            $value = round($base * $factor, $dec);
            $byYear[] = ['year' => $y, 'value_ct' => $value, 'deduction_ct' => (float)$ded, 'ct' => round($value - (float)$ded, $dec)];
        }
        $dedRow = self::rowAt($t['deduction'], sprintf('%04d-01-01', $year0));
        if ($dedRow !== null) $sources[] = (string)$dedRow['source'];
        return $out + ['kind' => 'feed_in_tariff', 'ct' => $byYear[0]['ct'], 'kw_below' => (float)$tariffRow['value']['kw_below'],
                       'degression_steps' => $steps, 'by_year' => $byYear, 'sources' => array_values(array_unique($sources))];
    }

    /**
     * § 49 Satz 1 EEG 2027 — Zahl der Absenkungen bis zur Inbetriebnahme: der erste Stichtag `$first` und dann alle `$months`
     * Monate, gezählt jeder Stichtag am oder vor dem Tag der Inbetriebnahme („für die nach diesem Zeitpunkt in Betrieb
     * genommenen Anlagen“; der Stichtag selbst zählt mit wie in den Veröffentlichungen der Bundesnetzagentur „ab dem“).
     */
    public static function degressionSteps(string $first, int $months, string $on): int
    {
        if ($on < $first) return 0;
        [$fy, $fm] = [(int)substr($first, 0, 4), (int)substr($first, 5, 2)];
        [$y, $m, $d] = [(int)substr($on, 0, 4), (int)substr($on, 5, 2), (int)substr($on, 8, 2)];
        $diff = ($y - $fy) * 12 + ($m - $fm) - ($d < (int)substr($first, 8, 2) ? 1 : 0);
        return intdiv($diff, $months) + 1;
    }

    /** @param list<array<string,mixed>> $rows @return array<string,mixed>|null die Zeile am Tag */
    private static function rowAt(array $rows, string $on): ?array
    {
        foreach ($rows as $r) if (DatedValue::at([$r], $on) !== null) return $r;
        return null;
    }

    // ── Steuern auf den Arbeitspreis (st27, E102) ────────────────────────

    /**
     * v3.15.0 (st27, E102) — Stromsteuer (DeData::ELECTRICITY_TAX): sinkt am 01.01.2027 auf 1,00 €/MWh, steigt am
     * 01.01.2028 wieder auf 20,50 €/MWh; 2027 mit Pflicht zur Weitergabe (DeData::ELECTRICITY_TAX_PASS_ON).
     */
    public function taxChanges(string $utility, string $from, string $to): array
    {
        return self::taxChangesOf('electricity_tax', 'EUR/MWh', DeData::ELECTRICITY_TAX, DeData::ELECTRICITY_TAX_PASS_ON, $utility, $from, $to);
    }

    /**
     * Die Regel ohne Daten des Moduls (testbar mit erfundenen Zeilen): Kandidaten sind die Grenzen der Zeilen (`valid_from`
     * und der Tag nach `valid_to`); ein Tag zählt, wenn der Satz am Vortag und am Tag besteht und verschieden ist.
     *
     * @param list<array<string,mixed>> $rows   Satz je Tag (DatedValue)
     * @param list<array<string,mixed>> $passOn Pflicht zur Weitergabe je Tag (DatedValue, Wert true)
     * @return list<array{tax:string, on:string, rate_before:float, rate_after:float, unit:string, direction:string, source:string, pass_on:?array{source:string}}>
     */
    public static function taxChangesOf(string $tax, string $unit, array $rows, array $passOn, string $utility, string $from, string $to): array
    {
        if (!Dates::isIsoDate($from) || !Dates::isIsoDate($to) || $from > $to) return [];
        $days = [];
        foreach ($rows as $r) {
            if (is_string($r['valid_from'] ?? null)) $days[] = $r['valid_from'];
            if (is_string($r['valid_to'] ?? null)) $days[] = (new \DateTimeImmutable($r['valid_to']))->modify('+1 day')->format('Y-m-d');
        }
        $days = array_values(array_unique(array_filter($days, fn($d) => $d >= $from && $d <= $to)));
        sort($days);
        $out = [];
        foreach ($days as $on) {
            $before = DatedValue::at($rows, (new \DateTimeImmutable($on))->modify('-1 day')->format('Y-m-d'), $utility);
            $after = DatedValue::at($rows, $on, $utility);
            if (!is_numeric($before) || !is_numeric($after) || (float)$before === (float)$after) continue;
            $source = '';
            foreach ($rows as $r) {
                if (DatedValue::at([$r], $on, $utility) !== null) { $source = (string)$r['source']; break; }
            }
            $pass = null;
            foreach ($passOn as $r) {
                if (DatedValue::at([$r], $on, $utility) === true) { $pass = ['source' => (string)$r['source']]; break; }
            }
            $out[] = ['tax' => $tax, 'on' => $on, 'rate_before' => (float)$before, 'rate_after' => (float)$after, 'unit' => $unit,
                      'direction' => (float)$after < (float)$before ? 'down' : 'up', 'source' => $source, 'pass_on' => $pass];
        }
        return $out;
    }

    // ── § 14a EnWG: Modul 1 oder 2 (B3, E54) ─────────────────────────────

    /** v3.15.0 (B3) — Werte der Module am Tag (DeData::PARA14A_MODULES) mit Beginn und Schlüssel der Quelle. */
    public function para14aModules(string $on): ?array
    {
        foreach (DeData::PARA14A_MODULES as $row) {
            if (DatedValue::at([$row], $on) !== null) return $row['value'] + ['valid_from' => $row['valid_from'], 'source' => (string)$row['source']];
        }
        return null;
    }

    /**
     * v3.15.0 (B3) — „Umlagen“ (§ 2 Nr. 17 EnFG: KWKG-Umlage und Offshore-Netzumlage) in ct/kWh netto für das Jahr
     * (DeData::ENFG_KWKG_CT, ENFG_OFFSHORE_CT). Ist das Jahr noch nicht veröffentlicht, gilt das letzte frühere als Annahme
     * (`assumed`, wie der CO₂-Preis); vor dem ersten Jahr null.
     */
    public function enfgLevies(int $year): ?array
    {
        $years = array_values(array_filter(array_keys(DeData::ENFG_KWKG_CT), fn(int $y): bool => $y <= $year && isset(DeData::ENFG_OFFSHORE_CT[$y])));
        if ($years === []) return null;
        $used = max($years);
        return ['year' => $used, 'kwkg_ct' => DeData::ENFG_KWKG_CT[$used], 'offshore_ct' => DeData::ENFG_OFFSHORE_CT[$used],
                'assumed' => $used !== $year, 'sources' => [DeData::META['ENFG_KWKG_CT']['source'], DeData::META['ENFG_OFFSHORE_CT']['source']]];
    }

    /**
     * v3.15.0 (B3, E54) — § 14a EnWG: Modul 1 oder Modul 2 für eine Wärmepumpe oder Wallbox, alle Beträge brutto in € je
     * Jahr (Vorklärung B3 § 4). Reine Rechnung ohne Speicher; die Eingaben kommen aus dem Preisblatt des Netzbetreibers und
     * den eigenen Daten (Para14aService), die Werte der Module und die Umlagen aus DeData.
     *
     * Eingabe `$in` (fehlende Schlüssel = leer):
     *   year                     Jahr der Rechnung: Werte am 01.01., Umlagen und Umsatzsteuer des Jahres
     *   device                   heat_pump | ev_charger
     *   own_point                true: Das Gerät hat schon einen eigenen Zählpunkt, verglichen wird dort;
     *                            false: Für Modul 2 käme ein eigener Zählpunkt dazu
     *   ap_ct, ap_net            Netz-Arbeitspreis Niederspannung in ct/kWh; `ap_net` = ohne Umsatzsteuer eingetragen
     *   module1_eur, module1_net Betrag des Moduls 1 in € im Jahr; ohne Arbeitspreis wird dieser daraus zurückgerechnet:
     *                            AP = (Betrag − 80) / (3.750 × 0,2)
     *   kwh                      Netzbezug des Geräts im Jahr (E); leer: nur „lohnt ab“
     *   module3_eur              Ersparnis aus Modul 3 im Jahr (gibt es nur zusammen mit Modul 1); v3.15.1 (#149) unter 0, wenn
     *                            es mehr kostet, als es spart (viel Verbrauch im Hochtarif)
     *   supplier_base_eur_month, metering_eur, install_eur
     *                            nur ohne eigenen Zählpunkt: Grundpreis des zweiten Vertrags je Monat, Messentgelt des
     *                            zweiten Zählpunkts je Jahr, Umbau einmalig
     *   v3.15.0 (b3b, #89, additiv; nur ohne eigenen Zählpunkt und mit PV, `pv` = true):
     *   new_point                cascade (Vorgabe): Der neue Zählpunkt sitzt in der Kaskade, die Sonne bleibt nutzbar, E ist
     *                            der Netzbezug; parallel: neben dem Haushaltszähler, das Gerät bekommt keine Sonne mehr,
     *                            E ist sein ganzer Verbrauch und der Haushalt verliert Eigenverbrauch
     *   solar_kwh                parallel: Sonnenstrom, der bisher das Gerät deckte (S, kWh im Jahr)
     *   household_ct, feed_in_ct parallel: Arbeitspreis des Haushalts und Einspeisevergütung (ct/kWh, wie am Vertrag)
     *

     * Rechnung (AP brutto in €/kWh):
     *   R1 = Betrag des Moduls 1, sonst 80 + 3.750 × AP × 0,2 (Tenor 1.a, 1.b); Modul 1 gesamt = R1 + Ersparnis Modul 3
     *   d  = (1 − 0,4) × AP: so viel weniger Netzentgelt je kWh mit Modul 2 (Tenor 2.b)
     *   u  = Umlagen brutto je kWh, nur Wärmepumpe mit neuem eigenem Zählpunkt (§ 22 Abs. 1 EnFG; hat sie schon einen,
     *        entfallen die Umlagen in beiden Modulen und heben sich auf)
     *   K  = 12 × Grundpreis + Messentgelt, nur mit neuem Zählpunkt (sonst gleich in beiden Modulen)
     *   L  = S × (Arbeitspreis Haushalt − Einspeisevergütung), nur neuer Zählpunkt daneben mit PV (v3.15.0, b3b-F3: der
     *        Sonnenstrom, der bisher das Gerät deckte, geht ins Netz, das Gerät kauft ihn zu; gleicher Lieferpreis an
     *        beiden Zählpunkten wie im Rest der Rechnung). Mit Speicher eine Obergrenze
     *   Modul 2 gesamt = (d + u) × E − K − L · Vorteil Modul 2 = Modul 2 gesamt − Modul 1 gesamt
     *   lohnt ab E* = (Modul 1 gesamt + K + L) / (d + u), aufgerundet auf volle kWh, nie unter 0 · Umbau zurück nach Umbau / Vorteil Jahren
     * v3.15.1 (#149) — kostet Modul 3 mehr, als es spart, zählt der Verlust, und `without_module3` trägt daneben Modul 1 gesamt,
     * Vorteil und „lohnt ab“ ohne Modul 3 (sonst fehlt es).
     * Hinweise (`flags`): without_grid_base_price (am eigenen Zählpunkt entfällt mit Modul 2 auch ein Netz-Grundpreis,
     * Tenor 2.d: Der Vorteil ist mindestens so groß), module1_floor_possible (Tenor 1.c: Modul 1 senkt das Netzentgelt
     * einer Marktlokation nicht unter 0, am eigenen Zählpunkt mit AP × E < R1 kann R1 kleiner ausfallen),
     * module1_mismatch (Arbeitspreis und Betrag passen um mehr als 1 € nicht zusammen: netto und brutto prüfen),
     * module1_too_low (Betrag nicht über 80 €, kein Arbeitspreis daraus), levy_assumed (Umlagen des Jahres noch nicht
     * veröffentlicht); v3.15.0 (b3b) self_use_unknown (daneben mit PV ohne S: der verlorene Eigenverbrauch fehlt in der
     * Rechnung), self_use_price_missing (S da, Arbeitspreis des Haushalts fehlt: kein Betrag, „lohnt ab“ ohne L).
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>|null null: vor dem Beginn der Module
     */
    public function gridModules(array $in): ?array
    {
        $year = (int)($in['year'] ?? 0);
        $on = sprintf('%04d-01-01', $year);
        $p = $this->para14aModules($on);
        $vat = $this->vatPct('strom', $on);
        if ($p === null || $vat === null) return null;
        $gross = 1 + $vat / 100;
        $num = static fn(string $k): ?float => is_int($in[$k] ?? null) || is_float($in[$k] ?? null) ? max(0.0, (float)$in[$k]) : null;
        $device = ($in['device'] ?? null) === 'ev_charger' ? 'ev_charger' : 'heat_pump';
        $own = ($in['own_point'] ?? false) === true;
        $perAp = $p['ref_kwh'] * $p['stability'];   // 3.750 kWh × 0,2 = 750 kWh
        $m1In = $num('module1_eur');
        if ($m1In !== null && ($in['module1_net'] ?? false) === true) $m1In *= $gross;
        $ap = $num('ap_ct');
        if ($ap !== null) $ap = $ap / 100 * (($in['ap_net'] ?? false) === true ? $gross : 1.0);
        $apSource = $ap !== null ? 'input' : null;
        $flags = [];
        if ($ap === null && $m1In !== null) {
            if ($m1In > $p['flat_eur']) { $ap = ($m1In - $p['flat_eur']) / $perAp; $apSource = 'module1'; }
            else $flags[] = 'module1_too_low';
        }
        $levies = $this->enfgLevies($year);
        $levyApplies = $device === 'heat_pump' && !$own && $levies !== null;
        $out = [
            'status' => 'need_price', 'year' => $year, 'device' => $device, 'own_point' => $own, 'vat_pct' => $vat,
            'valid_from' => $p['valid_from'], 'flat_eur' => $p['flat_eur'], 'ref_kwh' => $p['ref_kwh'], 'stability' => $p['stability'],
            'module2_share' => $p['module2_share'],
            'levy_year' => $levies['year'] ?? null, 'levy_assumed' => $levies !== null && $levies['assumed'], 'levy_applies' => $levyApplies,
        ];
        if ($ap === null || $ap <= 0) return $out + ['flags' => $flags];

        $formula = $p['flat_eur'] + $perAp * $ap;
        $r1 = $m1In ?? $formula;
        if ($m1In !== null && $apSource === 'input' && abs($formula - $m1In) > 1.0) $flags[] = 'module1_mismatch';
        // v3.15.1 (#149) — die einzige Eingabe mit Vorzeichen: ein Verlust aus Modul 3 zählt (bis v3.15.0 wurde er 0)
        $m3 = is_int($in['module3_eur'] ?? null) || is_float($in['module3_eur'] ?? null) ? (float)$in['module3_eur'] : 0.0;
        $d = (1 - $p['module2_share']) * $ap;
        $u = $levyApplies ? ($levies['kwkg_ct'] + $levies['offshore_ct']) / 100 * $gross : 0.0;
        $k = $own ? 0.0 : 12 * ($num('supplier_base_eur_month') ?? 0.0) + ($num('metering_eur') ?? 0.0);
        $m1Total = $r1 + $m3;
        $kwh = $num('kwh');
        if ($own) $flags[] = 'without_grid_base_price';
        if ($own && $kwh !== null && $ap * $kwh < $r1) $flags[] = 'module1_floor_possible';
        if ($levyApplies && $levies['assumed']) $flags[] = 'levy_assumed';
        // v3.15.0 (b3b, #89, b3b-F2/F3) — neuer Zählpunkt mit PV: in der Kaskade bleibt die Sonne nutzbar; daneben kostet er
        // Eigenverbrauch L = S × (Arbeitspreis Haushalt − Einspeisevergütung)
        $newPoint = !$own && ($in['pv'] ?? false) === true ? (($in['new_point'] ?? null) === 'parallel' ? 'parallel' : 'cascade') : null;
        $solar = $newPoint === 'parallel' ? $num('solar_kwh') : null;
        $hh = $newPoint === 'parallel' ? $num('household_ct') : null;
        $feedIn = $newPoint === 'parallel' ? ($num('feed_in_ct') ?? 0.0) : null;
        $loss = null;
        $lossKnown = true;
        if ($newPoint === 'parallel' && $solar === null) $flags[] = 'self_use_unknown';
        if ($solar !== null && $solar > 0) {
            if ($hh === null) { $flags[] = 'self_use_price_missing'; $lossKnown = false; }
            else $loss = $solar * max(0.0, $hh - $feedIn) / 100;
        }
        $l = $loss ?? 0.0;
        $m2Total = $kwh !== null && $lossKnown ? ($d + $u) * $kwh - $k - $l : null;
        $adv = $m2Total !== null ? $m2Total - $m1Total : null;
        $breakEven = static fn(float $m1): int => (int)max(0, ceil(round(($m1 + $k + $l) / ($d + $u), 6)));
        $install = $own ? null : $num('install_eur');
        return array_merge($out, [
            'status' => 'ok',
            'ap_ct' => round($ap * 100, 3), 'ap_source' => $apSource,
            'module1_eur' => round($r1, 2), 'module1_source' => $m1In !== null ? 'input' : 'formula', 'module1_formula_eur' => round($formula, 2),
            'module3_eur' => round($m3, 2), 'module1_total_eur' => round($m1Total, 2),
            'module2_saving_ct' => round($d * 100, 3), 'levy_ct' => round($u * 100, 3), 'extra_cost_eur' => round($k, 2),
            'kwh' => $kwh,
            'module2_grid_saving_eur' => $kwh !== null ? round($d * $kwh, 2) : null,
            'levy_saving_eur' => $kwh !== null ? round($u * $kwh, 2) : null,
            'module2_total_eur' => $m2Total !== null ? round($m2Total, 2) : null,
            'advantage_eur' => $adv !== null ? round($adv, 2) : null,
            'break_even_kwh' => $breakEven($m1Total),
            'install_eur' => $install,
            'payback_years' => $install !== null && $install > 0 && $adv !== null && $adv > 0 ? round($install / $adv, 1) : null,
            'flags' => $flags,
            // v3.15.0 (b3b, additiv) — Aufbau des neuen Zählpunkts mit PV und der verlorene Eigenverbrauch (L)
            'new_point' => $newPoint,
            'solar_kwh' => $solar,
            'household_ct' => $hh,
            'feed_in_ct' => $feedIn,
            'self_use_loss_eur' => $loss !== null ? round($loss, 2) : null,
            // v3.15.1 (#149, additiv, nur wenn gesetzt) — bei einem Verlust aus Modul 3 dieselbe Rechnung ohne es
            ...(round($m3, 2) < 0 ? ['without_module3' => ['module1_total_eur' => round($r1, 2),
                'advantage_eur' => $m2Total !== null ? round($m2Total - $r1, 2) : null, 'break_even_kwh' => $breakEven($r1)]] : []),
        ]);
    }

    /**
     * v3.15.0 (C1) — Die Länderwerte, die die Oberfläche nennt, und ihre Tabellen in DeData (je Schlüssel des ⓘ, siehe
     * public/js/components/info.js countryInfo): CO₂-Preis je Jahr (noch nicht veröffentlichte Jahre aus `pending`),
     * Ladestrom-Pauschale je Jahr, Umsatzsteuer (Regelsatz und der befristet ermäßigte für Gas und Fernwärme), Stufen der
     * CO₂-Aufteilung, Kündigungsfrist der Grundversorgung.
     */
    public const UI_VALUES = [
        'co2_price'    => ['tables' => ['CO2_PRICE_EUR_T'], 'pending' => 'CO2_PRICE_PENDING', 'published' => 'CO2_PRICE_PUBLISHED'],
        // v3.15.0 (co2) — CO₂-Preis für Wärme aus Anlagen im EU-ETS 1, je Jahr der Rechnungsstellung (Karte „CO₂-Preis“ der Fernwärme)
        'co2_price_heat' => ['tables' => ['CO2_PRICE_HEAT_ETS1_EUR_T'], 'published' => 'CO2_PRICE_HEAT_ETS1_PUBLISHED'],
        'ev_flat_rate' => ['tables' => ['EV_FLAT_RATE_CT']],
        'vat'          => ['tables' => ['VAT_STANDARD_PCT', 'VAT_REDUCED_ENERGY_PCT']],
        'co2_split'    => ['tables' => ['CO2_SPLIT_STAGES']],
        'basic_notice' => ['tables' => ['BASIC_NOTICE_DAYS']],
        // v3.15.0 (Feinschliff, Vermerk B3 § 2) — Karte „§ 14a: Modul 1 oder 2?“: die Festlegung (der Wert ist eine Regel,
        // er steht als null) und die beiden Umlagen nach dem EnFG je Jahr
        'para14a'       => ['tables' => ['PARA14A_MODULES']],
        'enfg_kwkg'     => ['tables' => ['ENFG_KWKG_CT']],
        'enfg_offshore' => ['tables' => ['ENFG_OFFSHORE_CT']],
    ];

    /**
     * v3.15.0 (C1) — Länderwerte mit Gültigkeit und zitierbarer Quelle (CountryRules::valueSources). Eine Jahrestabelle
     * wird je Jahr eine Zeile vom 01.01. bis 31.12.; eine datierte Liste behält ihre Zeilen; ein Wert, der keine Zahl
     * ist (Stufen), steht als null. Einheit und nächste Prüfung aus META der ersten Tabelle.
     */
    public function valueSources(): array
    {
        return self::valueSourcesOf(static fn(string $name): array => constant(DeData::class . '::' . $name));
    }

    /**
     * v3.15.0 (tf) — valueSources() mit den Tabellen aus `$read` (Name der Konstante in DeData → ihr Wert). Eigene
     * Methode, damit ein Test ein noch nicht veröffentlichtes Jahr einsetzen kann: Seit der CO₂-Preis 2027 veröffentlicht
     * ist, ist CO2_PRICE_PENDING leer, und nichts prüfte mehr, dass ein offenes Jahr als Zeile erscheint. Die App ruft
     * nur valueSources() auf.
     *
     * @param callable(string): array<mixed> $read
     * @return array<string, array{unit:string, next_review:?string, rows:list<array<string,mixed>>}>
     */
    public static function valueSourcesOf(callable $read): array
    {
        $out = [];
        foreach (self::UI_VALUES as $key => $def) {
            $rows = [];
            foreach ($def['tables'] as $table) {
                $data = $read($table);
                if (array_is_list($data)) {
                    foreach ($data as $r) {
                        $rows[] = ['valid_from' => $r['valid_from'], 'valid_to' => $r['valid_to'], 'value' => is_scalar($r['value']) ? $r['value'] : null,
                                   'utilities' => $r['utilities'] ?? null, 'sources' => self::citations([$r['source'], ...($r['also'] ?? [])])];
                    }
                } else {
                    // v3.15.0 (co2) — `published`: je Jahr die Veröffentlichung des Werts, nach der Norm genannt
                    $published = isset($def['published']) ? $read($def['published']) : [];
                    foreach ($data as $year => $v) {
                        $rows[] = ['valid_from' => sprintf('%04d-01-01', $year), 'valid_to' => sprintf('%04d-12-31', $year), 'value' => $v,
                                   'utilities' => null, 'sources' => self::citations([DeData::META[$table]['source'], ...(isset($published[$year]) ? [$published[$year]] : [])])];
                    }
                }
            }
            foreach (isset($def['pending']) ? $read($def['pending']) : [] as $year => $p) {
                $rows[] = ['valid_from' => sprintf('%04d-01-01', $year), 'valid_to' => sprintf('%04d-12-31', $year), 'value' => null,
                           'utilities' => null, 'sources' => self::citations([$p['source']]), 'pending' => true, 'expected_by' => $p['expected_by']];
            }
            $meta = DeData::META[$def['tables'][0]];
            $out[$key] = ['unit' => $meta['unit'], 'next_review' => $meta['next_review'], 'rows' => $rows];
        }
        return $out;
    }

    /**
     * Zitierbare Quellen (Lektion 98, 124): eine Regel aus DeRights::RULES, die ein Hinweis nennen darf (nicht Status U,
     * nicht `cite: false`), oder eine Quelle aus DeData::SOURCES mit abgerufenem Wortlaut (`cite: true`, Status W).
     *
     * @param list<string> $keys
     * @return list<array{key:string, norm:string, url:?string, checked_on:?string}>
     */
    private static function citations(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $r = DeRights::RULES[$k] ?? null;
            $ok = $r !== null
                ? ($r['status'] ?? 'U') !== 'U' && ($r['cite'] ?? true) !== false
                : (($r = DeData::SOURCES[$k] ?? null) !== null && $r['cite'] === true && $r['status'] === 'W' && $r['checked_on'] !== null);
            if ($ok) $out[] = ['key' => $k, 'norm' => (string)$r['norm'], 'url' => $r['url'] ?? null, 'checked_on' => $r['checked_on'] ?? null];
        }
        return $out;
    }

    /** v3.15.0 (W1) — Feldtest „WP-QS im Bestand“ (DeData::HEAT_PUMP_FIELD_JAZ) mit dem Schlüssel der Quelle. */
    public function heatPumpFieldJaz(string $on): ?array
    {
        foreach (DeData::HEAT_PUMP_FIELD_JAZ as $row) {
            if (DatedValue::at([$row], $on) !== null) return $row['value'] + ['source' => $row['source']];
        }
        return null;
    }

    /**
     * v3.15.0 (K2) — Richtwerte der Werkstatt (DeWorkshop): je Tabelle aus META die am Tag `$on` gültige Zeile, ihre Werte mit
     * `source` (und `range_source`), dazu `sources`.
     */
    public function workshopData(string $on): array
    {
        $out = [];
        foreach (array_keys(DeWorkshop::META) as $table) {
            $rows = array_values(array_filter(constant(DeWorkshop::class . '::' . $table), fn(array $r) => DatedValue::at([$r], $on) !== null));
            if ($rows === []) continue;
            $out[$table] = $rows[0]['value'] + ['source' => $rows[0]['source']] + (isset($rows[0]['range_source']) ? ['range_source' => $rows[0]['range_source']] : []);
        }
        if ($out !== []) $out['sources'] = DeWorkshop::SOURCES;
        return $out;
    }

    /**
     * v3.1.0 (H5) — Etagenheizung: Erstattung der CO₂-Kosten bis zwölf Monate nach der Abrechnung des Lieferanten (§ 6
     * Abs. 2 Satz 3 CO2KostAufG, DeData::CO2_CLAIM_MONTHS). v3.15.0 (N1027) — aus Co2CostService::claimDeadline hierher
     * (Fassade bleibt). v3.15.0 (N4-F1) — Fristende nach monthsAfterEvent() (Beginn ist die Abrechnung, ein Ereignis):
     * abgerechnet am 29.02.2024 → 28.02.2025, bis dahin der 01.03.2025.
     */
    public function co2ClaimDue(string $billedOn): ?string
    {
        $months = DatedValue::at(DeData::CO2_CLAIM_MONTHS, $billedOn);
        return $months === null ? null : self::monthsAfterEvent($billedOn, (int)$months);
    }

    /**
     * v3.15.0 (#128, L-SK1) — Abschläge der Einspeisung „monatlich jeweils zum 15. Kalendertag für den Vormonat“ (§ 26 Abs. 1
     * EEG, DeData::FEED_IN_ADVANCE_PAY_DAY): Der Abschlag für Januar ist am 15. Februar gezahlt, der für Dezember am 15. Januar.
     * Es gilt die Zeile am Ersten des Monats, für den gezahlt wird. Gerechnet vom Monatsersten aus, der Tag auf das Monatsende
     * geklemmt (Lektion 26). Null für einen Monat ohne Zeile oder ohne gültige Angabe.
     */
    public function feedInAdvancePaidOn(string $month): ?string
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) return null;
        $rule = DatedValue::at(DeData::FEED_IN_ADVANCE_PAY_DAY, $month . '-01');
        if (!is_array($rule) || !isset($rule['day'], $rule['months_after'])) return null;
        $m = (new \DateTimeImmutable($month . '-01'))->modify('+' . (int)$rule['months_after'] . ' months');
        return $m->format('Y-m-') . sprintf('%02d', min(max(1, (int)$rule['day']), (int)$m->format('t')));
    }

    // ── Mengenaufteilung (F1045) ─────────────────────────────────────────

    /** Vorgabe je Art und Rolle aus DeData::QUANTITY_SPLIT (Gas ohne Rolle = Heizung); ohne Zeile nach Tagen. */
    public function billingMethod(string $utility, array $meter, string $on): string
    {
        $byRole = DatedValue::at(DeData::QUANTITY_SPLIT, $on, $utility);
        if (!is_array($byRole)) return 'days';
        $role = Utilities::exists($utility) ? Utilities::roleOf($utility, $meter) : null;
        $m = ($role !== null ? ($byRole[$role] ?? null) : null) ?? $byRole['*'] ?? 'days';
        return $m === 'degree_days' ? 'degree_days' : 'days';
    }

    /** Heizgas nach modifizierten Gradtagzahlen (G 685), sonst null (nach Tagen); ohne Wetter null. */
    public function billingDayWeights(string $utility, array $meter, string $from, string $toExcl, ?\Closure $dailyMean = null): ?\Closure
    {
        if ($dailyMean === null || $this->billingMethod($utility, $meter, $from) !== 'degree_days') return null;
        return $this->degreeDayWeights($from, $toExcl, $dailyMean);
    }

    /**
     * Gt,m je Tag in [$from, $toExcl) nach DeData::DEGREE_DAYS: (Raumtemperatur − Tagesmittel, wenn es unter der
     * Heizgrenze liegt, sonst 0) + Versatz; nie null, also teilt auch ein Abstand ganz im Sommer (alle Tage gleich).
     * Ein Tag ohne Tagesmittel bekommt das Mittel der bekannten Tage des Abstands (wie die Überbrückung nach dem Wetter);
     * wie viele fehlen dürfen, entscheidet der Kern, bevor er fragt.
     */
    public function degreeDayWeights(string $from, string $toExcl, \Closure $dailyMean): ?\Closure
    {
        $p = DatedValue::at(DeData::DEGREE_DAYS, $from);
        if (!is_array($p)) return null;
        [$room, $limit, $offset] = [(float)$p['room_temp'], (float)$p['heating_limit'], (float)$p['offset']];
        $w = [];
        $sum = 0.0; $n = 0;
        for ($d = new \DateTimeImmutable($from . ' 12:00:00'); ($day = $d->format('Y-m-d')) < $toExcl; $d = $d->modify('+1 day')) {
            $t = $dailyMean($day);
            if ($t === null) continue;
            $w[$day] = ((float)$t < $limit ? $room - (float)$t : 0.0) + $offset;
            $sum += $w[$day];
            $n++;
        }
        $fill = $n > 0 ? $sum / $n : $offset;
        return static fn(string $day): float => $w[$day] ?? $fill;
    }
}
