<?php
declare(strict_types=1);

namespace Energietracker\Country;

/**
 * v3.15.0 (N1027) — Preise, Steuern und Abgaben eines Lands, Pauschalen, Rechenwerte der Kostenverteilung.
 *
 * Jahrestabellen bleiben Jahrestabellen (Jahr → Wert, das Jahr ist die Gültigkeit), in derselben Form und Reihenfolge
 * wie die alten Konstanten in `Config\Countries` (die sind Aliase darauf). Welle 3 (P2c): Umsatzsteuer, Kürzungen der
 * CO₂-Aufteilung, Hinweis negative Preise, Warmwasser-Rechenwert. Methoden mit Datum, wo der Aufrufer den Tag kennt;
 * sonst lesen die alten Namen die Daten als Alias (CO₂-Faktoren, Stufen, Börsenzone, Effizienz-Regeln).
 */
interface Charges
{
    /** CO₂-Preis je Jahr in €/t (Brennstoffemissionshandel); [] ohne Schema. */
    public function co2PriceYears(): array;

    /** v3.15.0 (co2) — CO₂-Preis für Wärme aus Anlagen im EU-ETS 1 in €/t, je Jahr der Rechnungsstellung; [] ohne Regel. */
    public function co2HeatEts1PriceYears(): array;

    /** Pauschale für das Laden des Dienstwagens zu Hause je Jahr in ct/kWh; [] ohne Pauschale. */
    public function evFlatRateYears(): array;

    /** CO₂ je kWh Strom (Strommix des Lands) je Jahr in g/kWh; [] ohne Jahreswerte. */
    public function co2StromYears(): array;

    /** Umsatzsteuersatz in % auf eine Lieferung der Verbrauchsart am Tag (befristet ermäßigt, sonst Regelsatz); null ohne. */
    public function vatPct(string $utility, string $on): ?float;

    /** Kürzungsfaktoren der CO₂-Aufteilung (own_appliances, restriction_one, restriction_both) am Tag; null ohne Aufteilung. */
    public function co2SplitReductions(string $on): ?array;

    /** Gilt für eine PV-Anlage, die an diesem Tag in Betrieb ging, die Regel zu negativen Börsenpreisen? */
    public function negativePriceRule(string $commissionedOn): bool;

    /**
     * v3.15.0 (E72) — Grenze der Einspeisung einer neuen PV-Anlage, die am Tag `$on` in Betrieb geht:
     *   null                                   das Land regelt es nicht (oder die Grenze gilt an dem Tag noch nicht)
     *   {status: pending, source, changes}     angekündigt, nicht verkündet: keine Werte, nur der Hinweis
     *   {status: in_force, share, always_from_kw, always_below_kw, source}
     *                                          verkündet: eingespeist höchstens `share` der installierten Leistung ohne
     *                                          Smart Meter, ab `always_from_kw` kW immer, ab `always_below_kw` kW nicht
     *                                          mehr als Anteil (null: ohne obere Grenze); wer sie hat: DeRules::feedInCapApplies
     *
     * @return array{status:string, source:string, changes?:list<string>, share?:float, always_from_kw?:float, always_below_kw?:?float}|null
     */
    public function newPvFeedInCap(string $on): ?array;

    /**
     * v3.15.0 (E72, eeg2) — gilt die Grenze `$cap` (newPvFeedInCap, `in_force`) für eine neue Anlage mit der Wahl
     * `$smartMeter` (yes, no, open) und `$kwp` (null: unbekannt), `$plugIn` für ein Steckersolargerät? `always`, `none`, `range`.
     *
     * @param array{share:float, always_from_kw:float, always_below_kw?:?float} $cap
     */
    public function feedInCapApplies(array $cap, string $smartMeter, ?float $kwp, bool $plugIn = false): string;

    /**
     * v3.15.0 (E72, eeg2) — Vergütung je kWh einer neuen PV-Anlage auf dem Haus, die am Tag `$commissionedOn` mit `$kwp`
     * installierter Leistung (null: unbekannt) in Betrieb geht:
     *   null                                   das Land regelt es nicht, oder für den Tag stehen keine Werte im Modul
     *   {status: pending, source, changes}     angekündigt, nicht verkündet
     *   {status: in_force, kind, ct, commissioned_on, state_aid, sources, …}
     *                                          `kind` feed_in_tariff (mit `ct` und `by_year`), market_value oder
     *                                          size_unknown (`ct` null); `state_aid` pending, solange Zahlungen unter einem
     *                                          Vorbehalt stehen (DE: § 104 EEG 2027)
     *
     * @return array<string,mixed>|null
     */
    public function newPvFeedIn(string $commissionedOn, ?float $kwp): ?array;

    /**
     * v3.15.0 (st27, E102) — Tage von `$from` bis `$to` (einschließlich), an denen sich eine Steuer auf den Arbeitspreis
     * der Verbrauchsart ändert, aufsteigend; nur verkündete Werte. Die App rechnet nicht damit (Preise brutto am Vertrag):
     * Ein solcher Tag ist ein Preiswechsel, nach dem „Zu tun“ fragt. [] ohne Regel.
     *   tax          Code der Steuer (Text aus dem Katalog), etwa `electricity_tax`
     *   on           Tag, ab dem der neue Satz gilt
     *   rate_before, rate_after, unit   Satz am Vortag und am Tag, in `unit` (netto)
     *   direction    `down` oder `up`
     *   source       Quelle der Zeile, die ab `on` gilt
     *   pass_on      null, oder {source}: Ein Gesetz verlangt, die Änderung auch bei einer Preisgarantie einzurechnen
     *
     * @return list<array{tax:string, on:string, rate_before:float, rate_after:float, unit:string, direction:string, source:string, pass_on:?array{source:string}}>
     */
    public function taxChanges(string $utility, string $from, string $to): array;

    /** Wärmemenge des Warmwassers in kWh als Rechenwert aus Menge (m³) und Temperatur (°C). */
    public function dhwKwh(float $m3, float $tempC): float;

    /**
     * v3.15.0 (B3) — Werte der Netzentgelt-Module für steuerbare Verbrauchseinrichtungen am Tag `$on` (Deutschland: § 14a
     * EnWG, BK8-22/010-A) mit `valid_from` und `source`; null, wenn das Land keine kennt.
     *
     * @return array{flat_eur:float, ref_kwh:float, stability:float, module2_share:float, valid_from:?string, source:string}|null
     */
    public function para14aModules(string $on): ?array;

    /**
     * v3.15.0 (B3) — Umlagen auf den Netzbezug, die für eine Wärmepumpe mit eigenem Zählpunkt entfallen (Deutschland:
     * KWKG-Umlage und Offshore-Netzumlage, § 22 EnFG), in ct/kWh netto für das Jahr; fehlt das Jahr, das letzte frühere
     * mit `assumed: true`. null, wenn das Land keine kennt.
     *
     * @return array{year:int, kwkg_ct:float, offshore_ct:float, assumed:bool, sources:list<string>}|null
     */
    public function enfgLevies(int $year): ?array;

    /**
     * v3.15.0 (B3) — Modul 1 oder Modul 2 für eine Wärmepumpe oder Wallbox: reine Rechnung, Form der Ein- und Ausgabe in
     * De\DeRules::gridModules und docs/referenz/api.md (GET /api/para14a). null, wenn das Land es nicht regelt.
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>|null
     */
    public function gridModules(array $in): ?array;
}
