<?php
declare(strict_types=1);

namespace Energietracker\Country;

/**
 * v3.15.0 (N1027) — Länderkern: was ein Land regelt (Fristen, Rechte, Preise und Abgaben, Mengenaufteilung).
 *
 * Ein Land ist ein Modul (`De\DeRules` mit den Daten `De\DeData`); jedes Land ohne eigenes Modul bekommt
 * `BaseRules`, das heutige Verhalten außerhalb Deutschlands. Die Dienste fragen über `Registry` nach dem Modul des
 * eingestellten Lands. Neue deutsche Regeln und Jahreswerte kommen nur hierher, mit Gültigkeit und Quelle; die alten
 * Namen (`Config\Countries`, `Config\Rights`, statische Methoden in `ContractService`) bleiben Fassaden.
 *
 * null, [] oder false heißt: Das Land regelt es nicht (so verhält sich die App dort heute).
 * Die Methoden der Teilschnittstellen bekommen den Tag, an dem die Regel gilt: Eine Gesetzesänderung ist eine zweite
 * Zeile in den Daten, keine neue Schnittstelle (De\DeData, DatedValue).
 */
interface CountryRules
{
    /**
     * Alle Merkmale, die ein Land haben kann (has()). Ein anderer Name ist ein Programmierfehler.
     *   rights              Prüfungen „Deine Rechte als Kunde“ (Config\Rights::RULES)
     *   letters             Briefvorlagen mit Normen
     *   basic_supply        Grundversorgung (Kündigung zu jedem Tag mit Frist)
     *   heat_renewal        Fernwärme: Verlängerung und Kündigungsfrist nach Gesetz
     *   bill_deadline       gesetzliche Frist für die Abrechnung des Versorgers
     *   co2_price           CO₂-Preis je Jahr (Schema behg)
     *   co2_split           Aufteilung der CO₂-Kosten zwischen Vermieter und Mieter
     *   ev_flat_rate        Pauschale für das Laden des Dienstwagens zu Hause
     *   efficiency_class    Effizienzklasse aus dem Verbrauch (Skala geg)
     *   reference_links     Strom- und Heizspiegel als Links der Einordnung
     *   negative_price_hint Hinweis auf negative Börsenpreise für neue PV-Anlagen
     *   market_prices       Börsenpreise der eigenen Gebotszone
     *   feed_in_rate        gesetzliche Vergütung für neue PV, deren Satz eine Behörde veröffentlicht (v3.15.1, #148)
     *   feed_in_cap         Grenze der Einspeisung neuer PV (Charges::newPvFeedInCap), auch am Länderprofil (v3.15.1, #148)
     */
    public const KNOWN_FEATURES = ['rights', 'letters', 'basic_supply', 'heat_renewal', 'bill_deadline', 'co2_price', 'co2_split',
        'ev_flat_rate', 'feed_in_cap', 'efficiency_class', 'reference_links', 'negative_price_hint', 'market_prices', 'feed_in_rate'];

    /** Ländercode des Moduls ('DE'); null für BaseRules (jedes Land ohne eigenes Modul). */
    public function code(): ?string;

    /** Regelt das Land dieses Merkmal? Ein Name außerhalb von KNOWN_FEATURES wirft \LogicException (Programmierfehler). */
    public function has(string $feature): bool;

    /** Fristen und Fristrechnung. */
    public function deadlines(): Deadlines;

    /** Rechte-Regeln, Zitate, Briefbausteine, Prüfungen (ab Welle 2). */
    public function rights(): RightsCatalog;

    /** Preise, Steuern und Abgaben, Pauschalen. */
    public function charges(): Charges;

    /** Aufteilung einer Menge innerhalb eines Ableseabstands (F1045). */
    public function quantitySplit(): QuantitySplit;

    /**
     * v3.15.0 (W1) — gemessene Jahresarbeitszahlen eines Feldtests im Land am Tag `$on` (Vergleichswert der Werkstatt,
     * nie Vorgabe); null, wenn das Land keinen nennt.
     *
     * @return array{kind:string,systems:int,min:float,max:float,mean:float,period:int,source:string}|null
     */
    public function heatPumpFieldJaz(string $on): ?array;

    /**
     * v3.15.0 (K2, E83) — Richtwerte der Werkstatt am Tag `$on` (Preise, Kosten, U-Werte, Flächenschätzung, Zins), je Tabelle
     * die Werte der gültigen Zeile mit `source` und wahlfrei `range_source`, dazu `sources` (Name, Norm, Adresse, Stand,
     * Abruf). Leer, wenn das Land keine nennt: Dann bleibt jedes Feld der Werkstatt offen, nie ein Wert eines anderen Lands.
     *
     * @return array<string,mixed>
     */
    public function workshopData(string $on): array;

    /**
     * v3.15.0 (C1) — Länderwerte, die die Oberfläche nennt (CO₂-Preis, Steuern, Pauschalen, Fristen), mit Gültigkeit und
     * Quelle für das ⓘ daneben (`value_sources` am Länderprofil in GET /api/countries). Je Schlüssel `unit`, `next_review`
     * und `rows` [{valid_from, valid_to, value, utilities, sources, pending?, expected_by?}]; `sources` nennt nur zitierbare
     * Normen (Wortlaut abgerufen). Leer, wenn das Land keine Werte nennt.
     *
     * @return array<string, array{unit:string, next_review:?string, rows:list<array<string,mixed>>}>
     */
    public function valueSources(): array;
}
