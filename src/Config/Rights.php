<?php
declare(strict_types=1);

namespace Energietracker\Config;

use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRights;
use Energietracker\Country\Registry;
use Energietracker\Support\Dates;

/**
 * v3.11.0 (F1035, Paket basis) — Rechtsregeln für „Deine Rechte als Kunde“, eine Stelle.
 *
 * Jede Regel trägt ihre Anzeigeform (`norm`), die Quelle (`url`), den Tag des Abrufs
 * (`checked_on`), den Stand der Prüfung (`status`) und die Zeile im Prüfbericht
 * (`report`, Konzept v3.11.0 §12; Doku: docs/referenz/rechtsgrundlagen.md). Status:
 *   W  Wortlaut der amtlichen Quelle abgerufen und zusammengefasst
 *   S  Sekundärquelle (Verbraucherzentrale, vzbv, Fachportal)
 *   G  gegenlesen (aus Kenntnis, nicht abgerufen, oder Detail offen)
 *   U  unsicher — nie in einem Hinweis (RightsService lehnt den Schlüssel ab)
 * `cite: false` heißt: nur für die Gestaltung, nie im Text für Nutzer (Prüfbericht).
 * `utilities` (null = jede Art) und `supply_kinds` (`basic` Grundversorgung, `special`
 * Sondervertrag; null = beide) sagen, wofür eine Regel gilt (applicable()).
 *
 * Länderfähig (Entscheidung 1a): je Land ein Block, nur DE befüllt. Ein Land ohne Block
 * bekommt keine Hinweise und keine Briefe (supports()).
 *
 * v3.15.0 (N1027, Welle 2) — Fassade: Regeln, Fristen, Feiertage und Messentgelt stehen im Länderkern
 * (Energietracker\Country, für Deutschland De\DeRights und De\DeData mit Gültigkeit und Quelle, die Rechnung in
 * De\DeRules bzw. BaseRules). Die Konstanten hier sind Aliase mit derselben Form je Land, die Methoden fragen das Modul
 * des Lands (Registry::for). Name und Signatur bleiben (Aufrufer, Tests, KI-Schnittstelle); Abbau später, mechanisch.
 * Hier bleiben die Schwellen der App, die Form einer Regel (STATUSES, SUPPLY_KINDS) und die Zählergeräte.
 *
 * Getrennt davon die Schwellen der App (keine Gesetzeswerte): Konstanten unten mit
 * Präfix-Kommentar „App-Schwelle“. Die Doku nennt sie über DocumentedThresholdsTest,
 * sobald ein Fachpaket sie verwendet und beschreibt.
 *
 * Vor dem Release: jede Zeile gegen den dann geltenden Wortlaut lesen und `checked_on`
 * setzen (Konzept §12). Keine Rechtsaussage ohne Eintrag im Länderkern.
 */
final class Rights
{
    /** Tag des Abrufs aller Quellen (Konzept §12). v3.15.0 (N1027) — Alias auf den Länderkern. */
    public const CHECKED_ON = DeRights::CHECKED_ON;

    public const STATUSES = ['W', 'S', 'G', 'U'];
    public const SUPPLY_KINDS = ['basic', 'special'];

    /**
     * „Energie“ im Sinne des EnWG: Elektrizität, Gas (und Wasserstoff), § 3 Nr. 31 EnWG
     * (Rechtsgrundlagen Nr. 55). v3.15.0 (N1027) — Alias auf DeRights::ENERGY_UTILITIES.
     */
    public const ENERGY_UTILITIES = ['DE' => DeRights::ENERGY_UTILITIES];

    /**
     * Regeln je Land (v3.15.0, N1027: Alias auf DeRights::RULES, Form unverändert).
     *
     * @var array<string, array<string, array{norm:string, url:string, checked_on:string, status:string,
     *      report:int, utilities:?list<string>, supply_kinds:?list<string>, cite?:bool}>>
     */
    public const RULES = ['DE' => DeRights::RULES];

    /**
     * Gesetzliche Fristen je Land (keine App-Schwellen):
     *   announce_special_months  Sondervertrag: Unterrichtung spätestens einen Monat vor der
     *                            Preisänderung (Haushaltskunden, § 41 Abs. 5 Satz 2 EnWG)
     *   announce_basic_days      Grundversorgung: öffentliche Bekanntgabe mindestens sechs
     *                            Wochen vorher, wirksam zum Monatsbeginn (§ 5 Abs. 2 GVV)
     *   notice_postal_days       Bescheid per Post: bekannt gegeben am vierten Tag nach der
     *                            Aufgabe zur Post (§ 41 Abs. 2 Satz 1 VwVfG, § 122 Abs. 2 Nr. 1 AO)
     *   notice_months            Rechtsbehelf binnen eines Monats nach Bekanntgabe (§ 70 Abs. 1,
     *                            § 74 Abs. 1 VwGO); Fristende nach §§ 187 Abs. 1, 188 Abs. 2, 3 BGB
     * Die Frist der Abrechnung (§ 40c Abs. 2 EnWG, 42 Tage) steht seit v3.5.0 in
     * Countries::BILL_DEADLINE_DAYS (eine Quelle mit „Abrechnung erwartet“).
     * v3.15.0 (N1027) — Alias auf die erste Zeile der datierten Listen in DeData (gilt nur, solange jede Liste eine Zeile
     * hat; danach fragen die Aufrufer das Modul mit Datum).
     */
    public const DEADLINES = ['DE' => [
        'announce_special_months' => DeData::ANNOUNCE_SPECIAL_MONTHS[0]['value'], 'announce_basic_days' => DeData::ANNOUNCE_BASIC_DAYS[0]['value'],
        'notice_postal_days' => DeData::NOTICE_POSTAL_DAYS[0]['value'], 'notice_months' => DeData::NOTICE_MONTHS[0]['value'],
    ]];

    /**
     * v3.11.0 — gesetzliche Feiertage, die im ganzen Land gelten (Rechtsgrundlagen Nr. 61).
     * v3.15.0 (N1027) — Alias auf DeRights::NATIONWIDE_HOLIDAYS.
     *
     * @var array<string, array{fixed:list<string>, easter:list<int>}>
     */
    public const NATIONWIDE_HOLIDAYS = ['DE' => DeRights::NATIONWIDE_HOLIDAYS];

    /**
     * Preisobergrenzen des Messstellenbetriebs, je Land eine datierte Liste (`from`).
     * v3.15.0 (N1027) — Alias auf DeRights::METERING_CAPS.
     *
     * @var array<string, list<array{from:string, cases:list<array<string,mixed>>}>>
     */
    public const METERING_CAPS = ['DE' => DeRights::METERING_CAPS];

    public const METERING_DEVICES = ['conventional', 'mme', 'imsys'];

    /**
     * v3.11.0 (Paket rechnung, A6) — Zusatzleistung „vorzeitige Ausstattung auf Verlangen“:
     * einmalig bis zu diesem Betrag (§ 35 Abs. 1 Nr. 1 MsbG, Prüfbericht 44). Im Zeitraum eines
     * Zählertauschs meldet die Prüfung einen Mehrbetrag bis dahin nicht (BillChecks::metering).
     * v3.15.0 (N1027) — Alias auf die erste Zeile von DeData::METERING_ONE_OFF_EUR.
     */
    public const METERING_ONE_OFF_EUR = ['DE' => DeData::METERING_ONE_OFF_EUR[0]['value']];

    // ── App-Schwellen (keine Gesetzeswerte; Konzept §3, Entscheidung 3b) ──

    /** App-Schwelle (A1): Befund erst, wenn die Rechnung mehr als so viele Tage nach dem Fristende kam (fängt ein Wochenende ab, § 193 BGB ungeklärt). */
    public const BILL_LATE_GRACE_DAYS = 2;
    /** App-Schwelle (A2): Abschlag „deutlich zu hoch“ ab so viel Prozent über der Bemessung … */
    public const ADVANCE_HIGH_PCT = 20.0;
    /** … und mindestens so viel Euro je Rate. */
    public const ADVANCE_HIGH_MIN_EUR = 10.0;
    /** App-Schwelle (A5): eigene Ablesung höchstens so viele Tage vor oder nach dem Ende des Zeitraums. */
    public const ESTIMATE_WINDOW_DAYS = 14;
    /**
     * App-Schwelle (A5): Abweichung des geschätzten Stands von der Fortschreibung in % der Periodenmenge.
     * v3.11.0 (Skeptiker M1) — Periodenmenge aus der Rechnung (Verbrauch laut Rechnung, bei Gas über den
     * Brennwert in m³), sonst wie bisher Verbrauch je Tag × Tage.
     */
    public const ESTIMATE_DEVIATION_PCT = 2.0;
    /**
     * App-Schwelle (A5, v3.11.0 Skeptiker M1): … und eine Wirkung von mindestens so viel Euro. Derselbe
     * Betrag wie beim Abschlag (ADVANCE_HIGH_MIN_EUR): darunter lohnt kein Brief, und eine Hochrechnung
     * des gemeldeten Stands auf das Periodenende bleibt still. Ohne Preise zählt nur die Menge.
     */
    public const ESTIMATE_MIN_EUR = 10.0;
    /** App-Schwelle (A6): Rundung von Tagespreisen beim Messentgelt. */
    public const METERING_TOLERANCE_EUR = 1.0;
    /** App-Schwelle (A4): Gutschrift gilt als Bonus ab Bonusbetrag minus so viel Euro. */
    public const BONUS_TOLERANCE_EUR = 1.0;
    /** App-Schwelle (A3, A7): Ein Termin mit Frist steht so viele Tage vorher unter „Zu tun“. */
    public const DEADLINE_REMIND_DAYS = 14;
    /**
     * App-Schwelle (A7, v3.12.0): So viele Tage nach dem frühesten Fristende (vom Bescheiddatum gerechnet) heißt
     * es „möglicherweise abgelaufen“, der Brief bleibt, der Eintrag unter „Zu tun“ auch; erst danach „abgelaufen“.
     * Das Bescheiddatum ist nicht der Tag der Aufgabe zur Post, das Ende also nur eine Untergrenze.
     */
    public const NOTICE_SOFT_DAYS = 7;

    /** Kennt die App Rechtsregeln für dieses Land? (Entscheidung 1a: nur DE) v3.15.0 — das Modul des Lands hat Regeln. */
    public static function supports(string $country): bool
    {
        return Registry::for($country)->rights()->rules() !== [];
    }

    /**
     * Eine Regel mit ihrem Schlüssel oder null. v3.15.0 (N1027) — aus dem Modul des Lands.
     *
     * @return array<string,mixed>|null {key, norm, url, checked_on, status, report, utilities, supply_kinds, cite}
     */
    public static function rule(string $country, string $key): ?array
    {
        return Registry::for($country)->rights()->rule($key);
    }

    /** Darf ein Hinweis die Regel nennen? Nicht bei Status U und nicht bei `cite: false`. */
    public static function citable(string $country, string $key): bool
    {
        $r = self::rule($country, $key);
        return $r !== null && $r['status'] !== 'U' && $r['cite'] !== false;
    }

    /**
     * Die Schlüssel, die für eine Verbrauchsart und Versorgungsart gelten (Reihenfolge bleibt).
     * Unbekannte Versorgungsart (null): Regeln beider Arten — der Hinweis nennt dann beide
     * Normen kurz (Entscheidung 6a).
     *
     * @param list<string> $keys
     * @return list<string>
     */
    public static function applicable(string $country, array $keys, string $utility, ?string $supplyKind = null): array
    {
        $out = [];
        foreach ($keys as $k) {
            $r = self::rule($country, $k);
            if ($r === null) continue;
            if ($r['utilities'] !== null && !in_array($utility, $r['utilities'], true)) continue;
            if ($supplyKind !== null && $r['supply_kinds'] !== null && !in_array($supplyKind, $r['supply_kinds'], true)) continue;
            $out[] = $k;
        }
        return $out;
    }

    /** Ist die Art „Energie“ im Sinne des EnWG (Strom, Gas)? Dort gelten Grundversorgung, § 40c und § 41 Abs. 5. */
    public static function isEnergy(string $country, string $utility): bool
    {
        return in_array($utility, Registry::for($country)->rights()->energyUtilities(), true);
    }

    // ── Fristen (A1, A3, A7) ─────────────────────────────────────────────

    /**
     * A1 — letzter Tag der gesetzlichen Frist für die Rechnung: Ende des Abrechnungszeitraums
     * bzw. der Belieferung (`final`) + 42 Tage (§ 40c Abs. 2 EnWG, Countries::BILL_DEADLINE_DAYS).
     * null ohne Frist: anderes Land, Fernwärme und Wasser, Zwischenrechnung (`interim`: monatliche
     * Abrechnung, drei Wochen, bildet die App nicht ab).
     * v3.15.0 (N1027) — Fassade: BaseRules::billDeadline mit der Frist des Lands am Ende des Zeitraums.
     */
    public static function billDeadline(string $country, string $utility, string $periodTo, string $kind = 'annual'): ?string
    {
        return Registry::for($country)->deadlines()->billDeadline($utility, $periodTo, $kind);
    }

    /**
     * A1 — Tage nach dem Fristende, wenn die Rechnung als verspätet gilt (mehr als
     * BILL_LATE_GRACE_DAYS nach dem Fristende); sonst null. `$issuedOn` ist das Datum, an dem
     * die Rechnung vorlag: `received_on ?? issued_on`.
     */
    public static function billDaysLate(string $country, string $utility, string $periodTo, string $kind, string $issuedOn): ?int
    {
        $deadline = self::billDeadline($country, $utility, $periodTo, $kind);
        if ($deadline === null || !Dates::isIsoDate($issuedOn)) return null;
        $days = self::daysBetween($deadline, $issuedOn);
        return $days > self::BILL_LATE_GRACE_DAYS ? $days : null;
    }

    /**
     * A3 — die Kündigung zum Tag der Preisänderung muss vorher zugehen: Termin ist der Tag
     * davor (§ 41 Abs. 5 Satz 4 EnWG; Grundversorgung § 5 Abs. 3 GVV; Auslegung der
     * Verbraucherzentrale, Prüfbericht 21). Nennt das Schreiben ein früheres Datum, gilt das
     * frühere als Termin, der Text nennt beide (Entscheidung 7c) — das entscheidet der Aufrufer.
     * v3.15.0 (N1027) — Fassade ohne Land: Die Regel ist deutsch (DeRules::specialTerminationDeadline); jeder Aufrufer
     * fragt sie nur, wo vorher isEnergy() für das Land galt.
     */
    public static function specialTerminationDeadline(string $validFrom): string
    {
        return (string)Registry::for('DE')->deadlines()->specialTerminationDeadline($validFrom);
    }

    /** A3, A7 — ab diesem Tag steht ein Termin mit Frist unter „Zu tun“ (App-Schwelle). */
    public static function remindOn(string $deadline): string
    {
        return Dates::plusDays($deadline, -self::DEADLINE_REMIND_DAYS);
    }

    /**
     * A3, C — Ankündigungsfrist einer Preisänderung, Form siehe DeRules::announcement (special/basic, `announce_by`,
     * `late`, `tight`, `month_start`, `days_before`). null für ein Land ohne Regeln oder ein ungültiges Datum.
     * v3.15.0 (N1027) — Fassade: Rechnung und Begründung im Modul des Lands.
     *
     * @return array{days_before:int, special:array{announce_by:string, late:bool, tight:bool},
     *               basic:array{announce_by:string, late:bool, tight:bool, month_start:bool}}|null
     */
    public static function announcement(string $country, string $announcedOn, string $validFrom): ?array
    {
        return Registry::for($country)->deadlines()->announcement($announcedOn, $validFrom);
    }

    /**
     * A7 — Frist für Widerspruch oder Klage gegen einen Gebührenbescheid, Form siehe DeRules::feeNoticeDeadline
     * (`known_on`, `nominal_end`, `deadline`, `basis`, `soft_until`). null ohne Regeln für das Land.
     * v3.15.0 (N1027) — Fassade: Rechnung und Begründung im Modul des Lands.
     *
     * @return array{known_on:string, nominal_end:string, deadline:string, basis:string, soft_until:string}|null
     */
    public static function feeNoticeDeadline(string $country, string $datedOn, ?string $servedOn = null, ?string $receivedOn = null): ?array
    {
        return Registry::for($country)->deadlines()->feeNoticeDeadline($datedOn, $servedOn, $receivedOn);
    }

    /**
     * v3.11.0 (Nachprüfung NP1) — der Tag selbst, wenn er ein Werktag ist, sonst der nächste:
     * kein Samstag, kein Sonntag, kein bundesweiter Feiertag (NATIONWIDE_HOLIDAYS). Ein Land ohne
     * Feiertagsliste kennt nur das Wochenende. v3.15.0 (N1027) — Fassade auf das Modul des Lands.
     */
    public static function nextWorkingDay(string $country, string $date): string
    {
        return Registry::for($country)->deadlines()->nextWorkingDay($date);
    }

    /** Samstag, Sonntag oder ein bundesweiter gesetzlicher Feiertag (Rechtsgrundlagen Nr. 60, 61)? v3.15.0 — Fassade. */
    public static function isNonWorkingDay(string $country, string $date): bool
    {
        return Registry::for($country)->deadlines()->isNonWorkingDay($date);
    }

    /** Ostersonntag im gregorianischen Kalender. v3.15.0 (N1027) — Fassade auf Support\Dates::easterSunday. */
    public static function easterSunday(int $year): string
    {
        return Dates::easterSunday($year);
    }

    // ── Messstellenbetrieb (A6) ──────────────────────────────────────────

    /**
     * A6 — die Tabelle, die an einem Tag gilt (die jüngste mit `from` ≤ Tag), oder null
     * (vor dem Beginn der hinterlegten Tabelle, anderes Land). v3.15.0 (N1027) — Fassade.
     *
     * @return array{from:string, cases:list<array<string,mixed>>}|null
     */
    public static function meteringTableOn(string $country, string $date): ?array
    {
        return Registry::for($country)->rights()->meteringTableOn($date);
    }

    /**
     * A6 — Preisobergrenze für einen Zählpunkt an einem Tag: die höchste einschlägige
     * Fallgruppe (§ 30 Abs. 5 MsbG), beim intelligenten Messsystem ohne Gruppe der optionale
     * Einbau. null: keine Tabelle für den Tag, konventioneller oder unbekannter Zähler.
     * v3.15.0 (N1027) — Fassade: Rechnung in BaseRules::meteringCap, Tabellen aus dem Modul des Lands.
     *
     * @return array{case:string, cap_eur:?float, rule:string, from:string}|null
     */
    public static function meteringCap(string $country, string $date, string $device, ?float $kwhPerYear, ?float $pvKw = null, bool $para14a = false): ?array
    {
        return Registry::for($country)->rights()->meteringCap($date, $device, $kwhPerYear, $pvKw, $para14a);
    }

    // ── Datumsrechnung (Kalendertage in UTC; v3.15.0: in Support\Dates, hier die Fassade) ──

    /** Tage von `$from` bis `$to` (negativ, wenn `$to` davor liegt). */
    public static function daysBetween(string $from, string $to): int
    {
        return Dates::daysBetween($from, $to);
    }
}
