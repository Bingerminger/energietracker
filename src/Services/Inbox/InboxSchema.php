<?php
declare(strict_types=1);

namespace Energietracker\Services\Inbox;

/**
 * v3.7.0 (Posteingang) — Dokumentarten und ihre Felder, eine Quelle für
 * Anbieter (Prompt), Belegprüfung, Vorschau und Oberfläche.
 *
 * Arten und Kernfelder stammen aus der Machbarkeitsprobe (61 Dokumente, Gas und
 * Strom): erst die Art erkennen, dann genau die Felder dieser Art nach festem
 * Schema. Drei Gruppen:
 *   - ausgelesen: Rechnung, Vertragsbestätigung, Preisänderung, Kündigung,
 *     Lieferbeginn;
 *   - ausgelesen mit Pflichtprüfung (jedes Feld markiert): Zählerwechsel,
 *     Zählerstandsanforderung, Abschlagsänderung — in der Probe verwechselte
 *     das Modell dort Zählernummern;
 *   - nur erkennen und ablegen: Mahnung, Widerruf, Sonstiges.
 *
 * Ein Feld: `kind` (date | number | money | price_ct | text | enum | list | bool),
 * `desc` (Beschreibung für das Modell, englisch mit den Begriffen der
 * Dokumente), `core` (Kernfeld: leer = prüfen), `options` + `hints` (enum:
 * erlaubte Werte und Stichwörter, die im Zitat stehen müssen), `review`
 * (immer prüfen, z. B. Preise aus Rechnungen), `items` (list: Felder je Eintrag).
 *
 * VERSION gehört zum Schlüssel des Zwischenspeichers (Prüfsumme + Modell +
 * Schema-Version): Ändert sich ein Feld, wird neu ausgelesen.
 *
 * v3.7.0 (treffsicher, Nachbesserung 2) — VERSION 2: Netto und Steuersatz je
 * Preis der Rechnung (`basis`, `vat_pct` je Arbeitspreis; `base_price_basis`,
 * `base_price_vat_pct`), der Steuersatz der Bestätigung und der Preisänderung
 * (`vat_pct`). Hilfsfelder (`aux`): markieren nie; ob der Satz gelesen ist,
 * prüft Evidence::taxOf() am Zitat. Schon ausgelesene Dokumente behalten ihre
 * Auslesung (die Marken rechnet Evidence::refine aus den Zitaten neu); erst ein
 * erneutes Auslesen fragt das Modell nach den neuen Feldern.
 *
 * v3.7.0 (treffsicher, Nachbesserung 4) — VERSION 3: `document_date` und
 * `document_title` für jede ausgelesene Art (Briefdatum und Überschrift: Reihenfolge
 * der Post, Rechnungskorrekturen; Namen mit dem Paket „erstbefuellung“
 * abgestimmt), `meter_readings` an der Rechnung (Stände je Zähler, beim Tausch
 * beide). Die Einzelfelder (`meter_number`, `reading_old` …) bleiben und werden
 * weiter gefüllt. Dazu die Ablese-Art jedes Stands der Rechnung
 * (`reading_new_estimated`, `reading_old_estimated`, `estimated` je Eintrag).
 * Der Zwischenspeicher der Version 2 trifft nicht mehr.
 *
 * v3.7.0 (treffsicher, Nachbesserung 5) — VERSION 4: Beschreibungen für das
 * Modell geändert — Zählernummer ohne Fußnotenzeichen (`format: meter`), Stände
 * je Zähler je Zeitraum mit der Nummer auch aus einer Kopfzeile, „hochgerechnet“,
 * Fußnoten und Codegruppen bei der Ablese-Art. Felder unverändert; neu sind nur
 * Angaben der Prüfung (`between`, `merged`, `estimated_ends`, `number_from`,
 * `found_parts`, `quote_found`), die das Modell nicht liefert.
 *
 * v3.9.0 (F1034, vertrag-aus-rechnung) — VERSION 5: Wasserpreise je Sparte
 * (`water_prices`: Trinkwasser, Schmutzwasser, Niederschlagswasser, je Zeile
 * Zeitraum, Preis, Einheit, Fläche, netto/brutto und Satz), der Abschlagsplan
 * der Rechnung mit Rhythmus (`advance_new_dates`, `advance_new_every`) und je
 * Arbeitspreis sein Bestandteil (`working_prices.part`: Arbeitspreis,
 * Energiesteuer, CO₂-Preis). Beschreibungen von `advance_new`,
 * `advance_new_from`, `working_prices` und `base_price` geschärft. Der
 * Zwischenspeicher der Version 4 trifft nicht mehr.
 * Dazu (F1032, messkonzepte, GitHub #40) je Eintrag von `meter_readings` das
 * Zählwerk (`obis`, `register`; Hilfsfelder). Steht dieselbe Zählernummer mit
 * mehreren Zählwerken auf der Rechnung (HT/NT, Bezug/Einspeisung), ordnet
 * Proposals jeden Stand dem Zähler mit diesem Zählwerk zu. Die Version bleibt
 * für das ganze Release 5.
 *
 * v3.10.0 (korrekturen) — VERSION 6: an der Rechnung `invoice_number`
 * (Rechnungsnummer) und `corrects_invoice` (Bezug auf eine frühere Rechnung, die
 * das Dokument korrigiert oder ersetzt), beide Hilfsangaben ohne Marke. Daran
 * erkennt der laufende Posteingang eine Rechnungskorrektur (Proposals::correctionOf).
 * Der Zwischenspeicher der Version 5 trifft nicht mehr.
 *
 * v3.11.0 (F1035, Paket basis) — VERSION 7: alle Felder für „Deine Rechte als Kunde“ in
 * einem Schritt (damit die Pakete rechnung und posteingang das Schema nicht beide ändern):
 * an der Rechnung `basic_supply` (Grundversorgung, § 40 Abs. 2 Satz 1 Nr. 13 EnWG),
 * `credits` (Gutschriften wie Boni, A4), `metering_fee` mit `metering_fee_basis` und
 * `metering_fee_vat_pct` (Messstellenbetrieb, A6), `fee_notice`, `remedy`, `file_number`
 * (Gebührenbescheid, A7); an der Preisänderung `basic_supply`, `advance_new`,
 * `advance_new_from` (C); an der Vertragsbestätigung `basic_supply`. Alles Hilfs- oder
 * Zusatzfelder ohne Kernfeld-Marke; NEEDS bleibt. Schon ausgelesene Dokumente behalten ihre
 * Auslesung, erst ein erneutes Auslesen fragt nach den neuen Feldern (Entscheidung 13a).
 * Der Zwischenspeicher der Version 6 trifft nicht mehr.
 *
 * v3.15.0 (E15) — VERSION 8: an der Rechnung `quantity_parts`, die Teilmengen bei einem Preiswechsel (je Zeile
 * „Arbeitspreis“ mit eigenem Zeitraum: Menge, Preis, Betrag, netto/brutto und Satz). Kein Kernfeld, keine
 * Pflichtprüfung (`review`): Die Zeilen prüft „Rechnung prüfen“ gegen den Vertrag. Schon ausgelesene Dokumente
 * behalten ihre Auslesung, erst ein erneutes Auslesen fragt nach dem neuen Feld. Der Zwischenspeicher der Version 7
 * trifft nicht mehr. Dazu (E41) je Eintrag bei Wasser die Sparte, die Menge in m³ und der Preis je m³. Die Version
 * bleibt für das ganze Release 8. Dazu (#82) die Art `feed_in_credit`: die Gutschrift des Netzbetreibers für
 * eingespeisten Strom, experimentell (Regeln in FeedInCredit). Eine Gutschrift, die vorher als Rechnung oder
 * „Sonstiges“ erkannt wurde, ordnet erst ein erneutes Auslesen oder die Wahl der Art von Hand neu ein.
 */
final class InboxSchema
{
    public const VERSION = 8;

    public const TYPES = [
        'invoice', 'contract_confirmation', 'price_change', 'cancellation', 'supply_start',
        'meter_change', 'reading_request', 'advance_change', 'feed_in_credit',
        'dunning', 'withdrawal', 'other',
    ];

    /** v3.15.0 (#82) — Erkennung an echten Dokumenten noch nicht geprüft: Hinweis an Vorschau und Vorschlag. */
    public const EXPERIMENTAL = ['feed_in_credit'];

    /** Nur erkennen und ablegen (kein Auslesen der Felder). */
    public const RECOGNIZE_ONLY = ['dunning', 'withdrawal', 'other'];

    /** Jedes Feld dieser Arten gilt als Vorschlag mit Pflichtprüfung. */
    public const REVIEW_ALL = ['meter_change', 'reading_request', 'advance_change'];

    /**
     * v3.7.0 (treffsicher) — Kernfelder je Vorschlag statt je Dokumentart. Ein
     * leeres Feld ist zu prüfen (Grund `empty`), wenn ein Vorschlag es braucht;
     * sonst fehlt es nur im Dokument (`missing`, keine Marke) und bleibt ein
     * offener Punkt am Vorschlag. Im Nutzentest waren 28 von 32 leeren
     * Kernfeldern wirklich nicht im Dokument (etwa der neue Abschlag einer
     * Schlussrechnung).
     *
     *   required  braucht jedes Dokument der Art (ohne entsteht kein Vorschlag)
     *   with      steht das Feld da, braucht sein Vorschlag auch diese
     *             (Zählerstand und Datum, Ergebnis und Art, Grundpreis und Periode)
     *   any       mindestens eines davon (die Rechnung ohne Verbrauch und
     *             Betrag hat nichts zu vergleichen)
     *
     * `core` an den Feldern bleibt die Liste aus der Probe (Anzeige, Reihenfolge).
     */
    public const NEEDS = [
        'invoice' => [
            'required' => ['period_from', 'period_to'],
            'with' => ['reading_new' => ['reading_new_date'], 'reading_new_date' => ['reading_new'],
                       'reading_old' => ['reading_old_date'], 'reading_old_date' => ['reading_old'],
                       'result_amount' => ['result_kind'], 'result_kind' => ['result_amount'],
                       'advance_new_from' => ['advance_new'], 'base_price' => ['base_price_period']],
            'any' => [['consumption', 'total_amount']],
        ],
        'contract_confirmation' => ['required' => ['supply_start'], 'with' => ['base_price' => ['base_price_period']]],
        'price_change' => ['required' => ['valid_from'], 'with' => ['base_price_new' => ['base_price_period']],
                           'any' => [['working_price_new', 'base_price_new']]],
        'cancellation' => ['required' => ['supply_end']],
        'supply_start' => ['required' => ['supply_start']],
        'meter_change' => ['required' => ['change_date', 'old_meter_number', 'old_reading', 'new_meter_number', 'new_reading']],
        'reading_request' => ['required' => ['requested_by', 'meter_number']],
        'advance_change' => ['required' => ['advance_new', 'valid_from']],
        // Steuer, Menge und Nummern braucht kein Vorschlag (Kleinunternehmer und Nullsteuersatz: keine Steuer)
        'feed_in_credit' => ['required' => ['period_from', 'period_to', 'result_kind'],
                             'with' => ['advances_total' => ['result_amount'], 'advances_paid' => ['result_amount']],
                             'any' => [['result_amount', 'total_amount'], ['payout_date', 'document_date']]],
    ];

    /**
     * Welche Felder braucht ein Vorschlag, wenn diese Felder dastehen?
     *
     * @param array<string,bool> $present Feld → steht im Dokument
     * @return array<string,true>
     */
    public static function needed(string $type, array $present): array
    {
        $n = self::NEEDS[$type] ?? [];
        $out = [];
        foreach ($n['required'] ?? [] as $f) $out[$f] = true;
        foreach ($n['with'] ?? [] as $f => $deps) {
            if (!empty($present[$f])) foreach ($deps as $d) $out[$d] = true;
        }
        foreach ($n['any'] ?? [] as $group) {
            if (array_filter($group, fn($g) => !empty($present[$g])) === []) foreach ($group as $g) $out[$g] = true;
        }
        // Rechnung: Nennt sie Betrag und Abschläge, folgt die Art des Ergebnisses daraus
        if ($type === 'invoice' && !empty($present['total_amount']) && (!empty($present['advances_total']) || !empty($present['advances_paid']))
            && empty($present['result_kind'])) unset($out['result_kind']);
        return $out;
    }

    /** Verbrauchsarten, die das Modell nennen darf (Versorgerpost); Schlüssel wie Config\Utilities. */
    public const UTILITIES = ['gas', 'strom', 'wasser', 'fernwaerme'];

    /** Beschreibung der Arten für die Erkennung (Prompt). */
    public const TYPE_DESC = [
        'invoice'               => 'annual or final bill for a billing period (Jahresabrechnung, Jahresrechnung, Verbrauchsabrechnung, Schlussrechnung, Endabrechnung)',
        'contract_confirmation' => 'confirmation of a new supply contract or order (Vertragsbestätigung, Auftragsbestätigung, Willkommen als Kunde)',
        'price_change'          => 'notice of new prices from a date (Preisänderung, Preisanpassung, neue Preise ab)',
        'cancellation'          => 'termination of the contract or its confirmation (Kündigung, Kündigungsbestätigung, Lieferende)',
        'supply_start'          => 'confirmation that supply starts on a date (Lieferbeginn, Belieferung ab, Anmeldung bestätigt)',
        'meter_change'          => 'the meter was exchanged (Zählerwechsel, Zählertausch, neuer Zähler)',
        'reading_request'       => 'request to report a meter reading (Zählerstand mitteilen, Ablesung, Selbstablesung)',
        'advance_change'        => 'new monthly advance payment without a bill (Abschlagsänderung, neuer Abschlag, Abschlagsplan)',
        'feed_in_credit'        => 'statement of the grid operator about the payment for electricity the customer fed into the grid, e.g. from a solar system (Einspeisevergütung, Einspeisegutschrift, Gutschrift für Einspeisung, Vergütung des Anlagenbetreibers, EEG-Abrechnung); not a bill for electricity the customer consumed',
        'dunning'               => 'payment reminder or dunning letter (Mahnung, Zahlungserinnerung)',
        'withdrawal'            => 'withdrawal from a contract or its confirmation (Widerruf, Widerrufsbestätigung)',
        'other'                 => 'anything else (newsletter, information, advertising)',
    ];

    private const UTILITY_FIELD = ['kind' => 'enum', 'options' => self::UTILITIES,
        'hints' => ['gas' => ['gas'], 'strom' => ['strom', 'elektri'], 'wasser' => ['wasser'], 'fernwaerme' => ['wärme', 'waerme']],
        'desc' => 'energy carrier of the document: gas (Erdgas), strom (electricity), wasser (water), fernwaerme (district heating)'];
    private const SUPPLIER = ['kind' => 'text', 'desc' => 'name of the supplier company (Versorger, Lieferant)'];
    /** `format: meter` — v3.7.0 (treffsicher, Nachbesserung 5): ein Sternchen im Wert oder Zitat markiert. */
    private const METER_NUMBER = ['kind' => 'text', 'format' => 'meter', 'desc' => 'meter number (Zählernummer), as printed, without footnote marks'];
    /** `format: malo` — v3.7.0 (treffsicher, Nachbesserung 3): Evidence prüft Länge und Prüfziffer. */
    private const MALO = ['kind' => 'text', 'format' => 'malo', 'desc' => 'market location ID, 11 digits (Marktlokation, MaLo-ID)'];
    private const CONTRACT_NUMBER = ['kind' => 'text', 'desc' => 'contract number (Vertragsnummer, Vertragskonto)'];
    private const CUSTOMER_NUMBER = ['kind' => 'text', 'desc' => 'customer number (Kundennummer)'];
    private const BASE_PERIOD = ['kind' => 'enum', 'options' => ['month', 'year'],
        'hints' => ['month' => ['monat', 'mtl'], 'year' => ['jahr', 'jährl', '/a', 'p.a']],
        'desc' => 'period of the standing charge: month or year (Grundpreis pro Monat / pro Jahr)'];

    /**
     * v3.7.0 (treffsicher, Nachbesserung 2) — netto oder brutto und Steuersatz eines
     * Preises, wie gedruckt (Hilfsfelder: keine Marke).
     */
    private const PRICE_BASIS = ['kind' => 'enum', 'options' => ['net', 'gross'], 'aux' => true,
        'desc' => 'net if the price is printed without VAT (netto, zzgl. USt), gross if it includes VAT (brutto, inkl. USt); null if the document does not say'];
    private const VAT_PCT = ['kind' => 'number', 'aux' => true,
        'desc' => 'VAT rate in % that applies to the price as printed (USt, MwSt), e.g. 19; null if not printed. Put the rate into the quote as well, joining distant parts with …'];

    /**
     * v3.7.0 (treffsicher, Nachbesserung 4) — Datum und Titel jedes ausgelesenen
     * Dokuments. Kein Vorschlag braucht sie (NEEDS): Fehlen sie, ist das keine Marke.
     */
    private const DOCUMENT = [
        // `helper`: Hilfsangabe — Nachbesserung 5: von der Pflichtprüfung (REVIEW_ALL) ausgenommen, außer ein Vorschlag braucht sie
        'document_date'  => ['kind' => 'date', 'helper' => true, 'desc' => 'date of the letter as printed, the issue date (Datum, Rechnungsdatum, Briefdatum, Ausstellungsdatum), not a period or due date'],
        'document_title' => ['kind' => 'text', 'helper' => true, 'desc' => 'title or heading of the document as printed, short, e.g. "Jahresabrechnung", "Rechnungskorrektur", "Vertragsbestätigung"; it may stand only in the page header'],
    ];

    /**
     * v3.7.0 (treffsicher, Nachbesserung 4) — Ablese-Art eines Zählerstands der
     * Rechnung (Hilfsfeld, keine Marke). Ob er geschätzt ist, entscheidet
     * Evidence::readEstimates am Zitat: Wort oder ein Code, den das Dokument erklärt.
     */
    private const ESTIMATED = ['kind' => 'bool', 'aux' => true,
        'desc' => 'true if the bill marks this reading as estimated or calculated (geschätzt, hochgerechnet, rechnerisch ermittelt, Schätzung, or a footnote mark or reading code the bill explains as an estimate, e.g. "5) hochgerechnet", "S = geschätzt", a code in a group like 10/12/26 or in a column Ableseart); false if it is marked as read; put the word, mark or code into the quote'];

    /**
     * v3.7.0 (treffsicher, Nachbesserung 4) — Stände je Zähler an der Rechnung.
     * Nachbesserung 5: je Ablesezeitraum ein Eintrag ist erlaubt — Evidence fasst
     * Einträge derselben Nummer zusammen; die Nummer darf in der Kopfzeile stehen.
     */
    private const METER_READINGS = ['kind' => 'list',
        'desc' => 'one item per meter and reading period on the bill with its readings (Zählerstände je Zähler); the meter number may stand in a heading line above its readings; after a meter exchange both meters: the removed one with its final reading, the new one with its initial reading',
        'items' => ['meter_number' => ['kind' => 'text', 'format' => 'meter', 'desc' => 'meter number (Zählernummer), as printed, without footnote marks'],
                    'reading_old' => ['kind' => 'number', 'desc' => 'reading at the start of the period or at installation (Anfangsstand, Einbaustand)'],
                    'reading_old_date' => ['kind' => 'date', 'desc' => 'date of that reading'],
                    'reading_new' => ['kind' => 'number', 'desc' => 'reading at the end of the period or at removal (Endstand, Ausbaustand)'],
                    'reading_new_date' => ['kind' => 'date', 'desc' => 'date of that reading'],
                    'estimated' => self::ESTIMATED,
                    // v3.9.0 (F1032, #40) — Zählwerk: eine Nummer, mehrere Stände (HT/NT, Bezug/Einspeisung)
                    'obis' => ['kind' => 'text', 'aux' => true, 'desc' => 'register code (OBIS-Kennzahl) of this reading if printed, e.g. 1.8.0, 1.8.1, 1.8.2, 2.8.0 or 1-0:1.8.1; empty if none is printed'],
                    'register' => ['kind' => 'text', 'aux' => true, 'desc' => 'register label of this reading if the meter has several (Zählwerk, Tarifzone), as printed, e.g. HT, NT, Hochtarif, Niedertarif, Bezug, Einspeisung; empty if the meter has only one']]];

    /**
     * v3.9.0 (F1034) — Bestandteil eines Arbeitspreises (Hilfsfeld): Weist die
     * Rechnung Energiesteuer oder CO₂-Preis als eigene Zeile neben dem
     * Arbeitspreis aus, rechnet der Posteingang sie zu einem Arbeitspreis
     * zusammen (Proposals::workingPriceGroups).
     * v3.15.0 (N1027) — die Wörter der Steuerzeilen aus dem Länderkern (De\DeData::ENERGY_TAX_WORDS), Anweisung wörtlich
     * wie bisher; gilt bis F1042 in jedem Land (Inventar der Vorklärung P2, Nr. 33).
     */
    private const PRICE_PART = ['kind' => 'enum', 'options' => ['energy', 'energy_tax', 'co2', 'other'], 'aux' => true,
        'hints' => ['energy' => ['arbeitspreis', 'verbrauchspreis', 'energiepreis'], 'energy_tax' => \Energietracker\Country\De\DeData::ENERGY_TAX_WORDS,
                    'co2' => ['co2', 'co₂', 'kohlendioxid', 'brennstoffemission']],
        'desc' => 'what the line is: energy (Arbeitspreis, Energiepreis), energy_tax (Energiesteuer, Stromsteuer) or co2 (CO₂-Preis, CO₂-Kosten) when the bill lists them as separate lines next to the energy price, other for any other surcharge per kWh; null if not clear'];

    /**
     * v3.9.0 (F1034) — Wasserpreise je Sparte, wie die Rechnung sie führt: je
     * Zeile ein Preis mit Zeitraum. Die Sparte steht oft nur in der Überschrift
     * über den Zeilen („Verbrauchs- und Betragsermittlung Schmutzwasser“); die
     * Prüfung liest sie dort (`heading`). Grund-, Basis- und Bereitstellungspreis
     * einer Sparte rechnet der Posteingang zu einem Grundpreis zusammen.
     */
    private const WATER_PRICES = ['kind' => 'list', 'review' => true,
        'desc' => 'water bills only: every price line per section with its period, as printed (Preisart, Zeitraum, Menge, Preis); one item per line and period',
        'items' => [
            'section' => ['kind' => 'enum', 'options' => ['trinkwasser', 'schmutzwasser', 'niederschlagswasser'], 'heading' => true,
                'hints' => ['trinkwasser' => ['trinkwasser', 'frischwasser', 'wasserverbrauch'], 'schmutzwasser' => ['schmutzwasser', 'abwasser'],
                            'niederschlagswasser' => ['niederschlag', 'regenwasser', 'oberflächenwasser']],
                'desc' => 'section: trinkwasser (drinking water, Trinkwasser, Frischwasser), schmutzwasser (waste water, Schmutzwasser, Abwasser), niederschlagswasser (storm water, Niederschlagswasser); it may stand only in the heading above the lines'],
            'label' => ['kind' => 'text', 'aux' => true, 'desc' => 'name of the price as printed, e.g. Wasserverbrauch, Basispreis, Bereitstellungspreis, Niederschlagswasserpreis'],
            'from' => ['kind' => 'date', 'desc' => 'first day the price applies to on this line'],
            'to' => ['kind' => 'date', 'desc' => 'last day on this line'],
            'price' => ['kind' => 'number', 'desc' => 'unit price in EUR as printed (net or gross): per m³, per year, per month, or per m² and year'],
            'unit' => ['kind' => 'enum', 'options' => ['m3', 'year', 'month', 'm2_year'],
                'hints' => ['m3' => ['m³', 'm3', 'kubikmeter', 'cbm'], 'year' => ['jahr', '/a', 'p.a', 'jährl'], 'month' => ['monat', 'mtl'], 'm2_year' => ['m²', 'm2', 'qm']],
                'desc' => 'unit of the price: m3 (€/m³), year (€/Jahr), month (€/Monat), m2_year (€ per m² and year, storm water by area)'],
            'area_m2' => ['kind' => 'number', 'desc' => 'storm water only: billed area in m² (abrechenbare Fläche)'],
            'vat_pct' => self::VAT_PCT,
            'basis' => self::PRICE_BASIS]];

    /**
     * v3.15.0 (E15) — Teilmengen der Rechnung: Teilt die Rechnung den Verbrauch auf mehrere Zeilen „Arbeitspreis“ mit
     * eigenem Zeitraum (etwa vor und nach einem Preiswechsel), je Zeile ein Eintrag. Nicht die Zeilen von Energiesteuer
     * oder CO₂-Preis. Proposals::quantityParts übernimmt sie an die Rechnung, wenn es mindestens zwei sichere sind.
     * v3.15.0 (E41) — Wasser: je Sparte (Trinkwasser, Schmutzwasser) und Zeile ein Eintrag mit `section` (oft nur in
     * der Überschrift über den Zeilen, wie bei `water_prices`), Menge in m³ (`m3`) und Preis in € je m³ (`eur_per_m3`,
     * wie gedruckt); nicht Niederschlagswasser und nicht Grund-, Basis- oder Bereitstellungspreise. Die Felder stehen vor
     * Satz und Basis; die Version bleibt 8 (für das ganze Release, wie Version 5 in v3.9.0).
     */
    private const QUANTITY_PARTS = ['kind' => 'list',
        'desc' => 'only if the bill splits the consumption into several energy price lines (Arbeitspreis) with their own period, e.g. before and after a price change: one item per line with its period, quantity, unit price and amount as printed; not energy tax or CO₂ lines; empty if the bill has only one such line. Water bills: only if a section (Trinkwasser, Schmutzwasser) has several quantity lines with their own period; then one item per section and line with section, quantity in m³ and price per m³; not storm water (Niederschlagswasser), not standing, basic or provision charges',
        'items' => [
            'from' => ['kind' => 'date', 'desc' => 'first day of the line'],
            'to' => ['kind' => 'date', 'desc' => 'last day of the line'],
            // `water`: Unterfeld nur bei Wasser (true) bzw. nur bei den anderen Arten (false); bei der anderen Art liest
            // die Belegprüfung es nicht (Evidence::checkList), ein fremder Wert markiert die Zeile also nicht
            'kwh' => ['kind' => 'number', 'water' => false, 'desc' => 'quantity of the line in kWh'],
            'ct' => ['kind' => 'price_ct', 'water' => false, 'desc' => 'unit price of the line in ct/kWh as printed'],
            'amount' => ['kind' => 'money', 'desc' => 'amount of the line in EUR as printed'],
            'section' => ['kind' => 'enum', 'options' => ['trinkwasser', 'schmutzwasser'], 'heading' => true, 'water' => true,
                'hints' => ['trinkwasser' => ['trinkwasser', 'frischwasser', 'wasserverbrauch'], 'schmutzwasser' => ['schmutzwasser', 'abwasser']],
                'desc' => 'water only: section of the line: trinkwasser (drinking water, Trinkwasser, Frischwasser), schmutzwasser (waste water, Schmutzwasser, Abwasser); it may stand only in the heading above the lines'],
            'm3' => ['kind' => 'number', 'water' => true, 'desc' => 'water only: quantity of the line in m³'],
            'eur_per_m3' => ['kind' => 'number', 'water' => true, 'desc' => 'water only: unit price of the line in EUR per m³ as printed'],
            'vat_pct' => self::VAT_PCT,
            'basis' => self::PRICE_BASIS]];

    /**
     * v3.9.0 (F1034) — Rhythmus des neuen Abschlags (Hilfsfeld, keine Marke):
     * nennt die Rechnung Termine, leitet der Posteingang ihn aus ihnen ab.
     */
    private const ADVANCE_EVERY = ['kind' => 'enum', 'options' => ['monthly', 'bimonthly', 'quarterly'], 'aux' => true, 'normalize' => 'advance_every',
        'hints' => ['monthly' => ['monat', 'mtl'], 'bimonthly' => ['zweimonat', 'zwei monate', '2 monate'], 'quarterly' => ['viertelj', 'quartal', 'drei monate', '3 monate']],
        'desc' => 'how often the new advance payment is due, as printed: monthly (monatlich), bimonthly (alle zwei Monate), quarterly (vierteljährlich); null if not printed'];

    /**
     * v3.11.0 (F1035) — Grundversorgung oder Sondervertrag, wie das Dokument es nennt (Hilfsfeld,
     * keine Marke). Die Rechnung muss es angeben (§ 40 Abs. 2 Satz 1 Nr. 13 EnWG); daraus wird
     * `supply_kind` am Vertrag (Entscheidung 6a).
     */
    private const BASIC_SUPPLY = ['kind' => 'bool', 'aux' => true,
        // v3.15.1 (#140) — Wörter, die die Angabe im Zitat belegen (Evidence::basicSupply), wie sie die Beschreibung nennt
        'hints' => ['true' => ['grundversorg', 'ersatzversorg', 'allgemeine preise', 'allgemeinen preise'],
                    'false' => ['sondervertr', 'sonderkund', 'sondertarif', 'grundversorg', 'ersatzversorg']],
        'desc' => 'true if the document says you are supplied under basic supply (Grundversorgung, Grundversorgungstarif, allgemeine Preise der Grundversorgung); false if it says the contract is outside basic supply (Sondervertrag, Sonderkunde, außerhalb der Grundversorgung); null if it does not say; put the words into the quote'];

    /**
     * Felder einer Art (leer für die Arten, die nur erkannt werden).
     *
     * @return array<string,array<string,mixed>>
     */
    public static function fields(string $type): array
    {
        $fields = self::typeFields($type);
        return $fields === [] ? [] : $fields + self::DOCUMENT;
    }

    /** @return array<string,array<string,mixed>> */
    private static function typeFields(string $type): array
    {
        return match ($type) {
            'invoice' => [
                'utility'          => self::UTILITY_FIELD,
                'supplier'         => self::SUPPLIER,
                'kind'             => ['kind' => 'enum', 'options' => ['annual', 'final'], 'core' => true,
                    'hints' => ['annual' => ['jahres', 'verbrauchsabrechnung', 'turnus'], 'final' => ['schluss', 'endabrechnung', 'endrechnung']],
                    'desc' => 'annual (Jahresabrechnung) or final (Schlussrechnung, Endabrechnung after moving or switching)'],
                'period_from'      => ['kind' => 'date', 'core' => true, 'desc' => 'first day of the billing period (Abrechnungszeitraum von)'],
                'period_to'        => ['kind' => 'date', 'core' => true, 'desc' => 'last day of the billing period (Abrechnungszeitraum bis)'],
                'consumption'      => ['kind' => 'number', 'core' => true, 'desc' => 'consumption of the period in kWh (Verbrauch); for water in m³'],
                'reading_new'      => ['kind' => 'number', 'core' => true, 'desc' => 'meter reading at the end of the period (Zählerstand neu, Endstand)'],
                'reading_new_date' => ['kind' => 'date', 'core' => true, 'desc' => 'date of the new meter reading (Ablesedatum)'],
                'reading_new_estimated' => ['desc' => 'new meter reading: ' . self::ESTIMATED['desc']] + self::ESTIMATED,
                'reading_old'      => ['kind' => 'number', 'desc' => 'meter reading at the start of the period (Zählerstand alt, Anfangsstand)'],
                'reading_old_date' => ['kind' => 'date', 'desc' => 'date of the old meter reading'],
                'reading_old_estimated' => ['desc' => 'old meter reading: ' . self::ESTIMATED['desc']] + self::ESTIMATED,
                'total_amount'     => ['kind' => 'money', 'core' => true, 'desc' => 'total gross amount of the period in EUR (Gesamtbetrag, Rechnungsbetrag brutto)'],
                'advances_paid'    => ['kind' => 'list', 'desc' => 'every advance payment paid in the period, one item per line (geleistete Abschläge)',
                    'items' => ['amount' => ['kind' => 'money', 'desc' => 'amount in EUR'], 'date' => ['kind' => 'date', 'desc' => 'date or month of the payment, if printed']]],
                'advances_total'   => ['kind' => 'money', 'desc' => 'sum of advance payments if printed (Summe Abschläge)'],
                'result_kind'      => ['kind' => 'enum', 'options' => ['credit', 'due'], 'core' => true,
                    'hints' => ['credit' => ['guthaben', 'gutschrift', 'erstatt', 'rückzahl'], 'due' => ['nachzahl', 'nachforderung', 'zu zahlen', 'forderung', 'offen']],
                    'desc' => 'credit (Guthaben) or amount due (Nachzahlung)'],
                'result_amount'    => ['kind' => 'money', 'core' => true, 'desc' => 'amount of the credit or the amount due in EUR'],
                'advance_new'      => ['kind' => 'money', 'core' => true, 'desc' => 'new advance payment per due date as stated (neuer Abschlag, Abschlagsbetrag); if it is split into parts, the total; not an average and not converted to a month'],
                'advance_new_from' => ['kind' => 'date', 'desc' => 'date from which the new advance payment applies, or its first due date (ab, fällig ab)'],
                'advance_new_dates' => ['kind' => 'list', 'desc' => 'due dates of the new advance payments if the bill lists them (Fälligkeitstermine), one item per date',
                    'items' => ['date' => ['kind' => 'date', 'desc' => 'due date']]],
                'advance_new_every' => self::ADVANCE_EVERY,
                'meter_number'     => self::METER_NUMBER,
                'meter_readings'   => self::METER_READINGS,
                'market_location'  => self::MALO,
                'contract_number'  => self::CONTRACT_NUMBER,
                'customer_number'  => self::CUSTOMER_NUMBER,
                // v3.10.0 — Rechnungskorrektur im laufenden Posteingang: Nummer und Bezug als Hilfsangaben
                // (Proposals::correctionOf), nie eine Marke
                'invoice_number'   => ['kind' => 'text', 'helper' => true, 'desc' => 'number of this invoice as printed (Rechnungsnummer, Belegnummer); empty if none is printed'],
                'corrects_invoice' => ['kind' => 'text', 'helper' => true, 'desc' => 'number or date of an earlier invoice that this document corrects, cancels or replaces, as printed (Bezug, ersetzt Rechnung Nr. …, Korrektur zur Rechnung vom …); empty if the document does not refer to an earlier invoice'],
                'gas_factors'      => ['kind' => 'list', 'desc' => 'gas only: conversion factors per period (Zustandszahl, Brennwert)',
                    'items' => ['from' => ['kind' => 'date', 'desc' => 'start of the period'], 'to' => ['kind' => 'date', 'desc' => 'end of the period'],
                                'z' => ['kind' => 'number', 'desc' => 'Zustandszahl, e.g. 0,9512'], 'hs' => ['kind' => 'number', 'desc' => 'Brennwert in kWh/m³, e.g. 11,25']]],
                'working_prices'   => ['kind' => 'list', 'review' => true, 'desc' => 'energy unit prices in ct/kWh with the date they apply from (Arbeitspreis), as printed; energy tax or CO₂ price printed as their own lines are items of their own; not for water (water_prices)',
                    'items' => ['from' => ['kind' => 'date', 'desc' => 'valid from'],
                                'ct' => ['kind' => 'price_ct', 'desc' => 'price in ct/kWh as printed: gross if both are printed, otherwise the printed price, also a net one'],
                                'basis' => self::PRICE_BASIS,
                                'vat_pct' => self::VAT_PCT,
                                'part' => self::PRICE_PART]],
                // v3.15.0 (E15) — Teilmengen bei einem Preiswechsel, je Zeile „Arbeitspreis“ (BillService::quantityParts)
                'quantity_parts'   => self::QUANTITY_PARTS,
                'base_price'       => ['kind' => 'money', 'review' => true, 'desc' => 'standing charge in EUR (Grundpreis) as printed: gross if both are printed, otherwise the printed price, also a net one; not for water (water_prices)'],
                'base_price_period' => self::BASE_PERIOD,
                'base_price_basis' => ['desc' => 'standing charge: ' . self::PRICE_BASIS['desc']] + self::PRICE_BASIS,
                'base_price_vat_pct' => ['desc' => 'standing charge: ' . self::VAT_PCT['desc']] + self::VAT_PCT,
                'water_prices'     => self::WATER_PRICES,   // v3.9.0 (F1034)
                // v3.11.0 (F1035) — Rechte als Kunde: Grundversorgung, Gutschriften (A4), Messstellenbetrieb (A6),
                // Gebührenbescheid (A7); keine Kernfelder
                'basic_supply'     => self::BASIC_SUPPLY,
                'credits'          => ['kind' => 'list', 'desc' => 'credits on the bill other than paid advance payments and other than the overall result, one item per line (Gutschrift, Bonus, Neukundenbonus, Treuebonus, Sofortbonus, Prämie)',
                    'items' => ['label' => ['kind' => 'text', 'aux' => true, 'desc' => 'name of the credit as printed'],
                                'amount' => ['kind' => 'money', 'desc' => 'amount of the credit in EUR as printed, positive'],
                                // `credit_other`, nicht `other`: die Auswahl `other` heißt in der Oberfläche „Aufschlag“ (PRICE_PART)
                                'kind' => ['kind' => 'enum', 'options' => ['bonus', 'credit_other'], 'aux' => true,
                                    'hints' => ['bonus' => ['bonus', 'prämie', 'praemie']],
                                    'desc' => 'bonus if the line is a bonus (Bonus, Neukundenbonus, Treuebonus, Prämie), credit_other for any other credit']]],
                'metering_fee'     => ['kind' => 'money', 'desc' => 'charge for metering in this billing period in EUR as printed, the line total, not a yearly price (Messstellenbetrieb, Entgelt für den Messstellenbetrieb, Messentgelt, Messung, Zählermiete); null if it is not printed as its own line'],
                'metering_fee_basis' => ['desc' => 'metering charge: ' . self::PRICE_BASIS['desc']] + self::PRICE_BASIS,
                'metering_fee_vat_pct' => ['desc' => 'metering charge: ' . self::VAT_PCT['desc']] + self::VAT_PCT,
                'fee_notice'       => ['kind' => 'bool', 'aux' => true, 'desc' => 'water and waste water only: true if the document is an official fee assessment of a public authority or municipal body with instructions on legal remedies (Gebührenbescheid, Abgabenbescheid, Bescheid, Rechtsbehelfsbelehrung); false for an ordinary bill of a company'],
                'remedy'           => ['kind' => 'enum', 'options' => ['objection', 'action'], 'aux' => true,
                    'hints' => ['objection' => ['widerspruch'], 'action' => ['klage']],
                    'desc' => 'fee assessments only: the legal remedy named in the instructions on legal remedies (Rechtsbehelfsbelehrung): objection (Widerspruch) or action (Klage); null if none is printed'],
                'file_number'      => ['kind' => 'text', 'helper' => true, 'desc' => 'fee assessments only: file or cash reference of the notice as printed (Aktenzeichen, Kassenzeichen, Bescheidnummer); empty if none is printed'],
            ],
            'contract_confirmation' => [
                'utility'          => self::UTILITY_FIELD,
                'supplier'         => self::SUPPLIER,
                'supply_start'     => ['kind' => 'date', 'core' => true, 'desc' => 'start of supply (Lieferbeginn, Vertragsbeginn)'],
                'tariff_name'      => ['kind' => 'text', 'core' => true, 'desc' => 'name of the tariff or product (Tarif)'],
                'working_price'    => ['kind' => 'price_ct', 'core' => true, 'desc' => 'energy unit price in ct/kWh (Arbeitspreis), gross'],
                'base_price'       => ['kind' => 'money', 'core' => true, 'desc' => 'standing charge in EUR (Grundpreis), gross'],
                'base_price_period' => self::BASE_PERIOD + ['core' => true],
                'min_term_months'  => ['kind' => 'number', 'desc' => 'minimum term in months (Mindestlaufzeit, Erstlaufzeit)'],
                'notice_period'    => ['kind' => 'text', 'desc' => 'notice period as printed, e.g. "1 Monat" or "6 Wochen" (Kündigungsfrist)'],
                'advance'          => ['kind' => 'money', 'core' => true, 'desc' => 'monthly advance payment (Abschlag)'],
                'bonus'            => ['kind' => 'money', 'desc' => 'bonus in EUR (Neukundenbonus, Sofortbonus)'],
                'price_guarantee_until' => ['kind' => 'date', 'desc' => 'price guarantee until (Preisgarantie bis)'],
                'vat_pct'          => ['desc' => 'VAT rate in % that the prices include, as printed (inkl. 19 % USt), e.g. 19; null if not printed'] + self::VAT_PCT,
                'meter_number'     => self::METER_NUMBER,
                'market_location'  => self::MALO,
                'contract_number'  => self::CONTRACT_NUMBER,
                'customer_number'  => self::CUSTOMER_NUMBER,
                'basic_supply'     => self::BASIC_SUPPLY,   // v3.11.0 (F1035)
            ],
            'price_change' => [
                'utility'          => self::UTILITY_FIELD,
                'supplier'         => self::SUPPLIER,
                'valid_from'       => ['kind' => 'date', 'core' => true, 'desc' => 'date the new prices apply from (gültig ab)'],
                'working_price_old' => ['kind' => 'price_ct', 'desc' => 'old energy unit price in ct/kWh, gross'],
                'working_price_new' => ['kind' => 'price_ct', 'core' => true, 'desc' => 'new energy unit price in ct/kWh, gross'],
                'base_price_old'   => ['kind' => 'money', 'desc' => 'old standing charge in EUR, gross'],
                'base_price_new'   => ['kind' => 'money', 'core' => true, 'desc' => 'new standing charge in EUR, gross'],
                'base_price_period' => self::BASE_PERIOD,
                'vat_pct'          => ['desc' => 'VAT rate in % that the new prices include, as printed (inkl. 19 % USt), e.g. 19; null if not printed'] + self::VAT_PCT,
                'reason'           => ['kind' => 'text', 'desc' => 'reason given for the change, short'],
                'special_termination_until' => ['kind' => 'date', 'desc' => 'special right of termination until (Sonderkündigungsrecht bis)'],
                'contract_number'  => self::CONTRACT_NUMBER,
                'customer_number'  => self::CUSTOMER_NUMBER,
                // v3.11.0 (F1035, C) — Grundversorgung, neuer Abschlag im Schreiben (A2: Anpassung um den
                // Vomhundertsatz der Preisänderung, § 13 Abs. 2 GVV)
                'basic_supply'     => self::BASIC_SUPPLY,
                'advance_new'      => ['kind' => 'money', 'desc' => 'new advance payment per due date if the letter states one (neuer Abschlag, Abschlagsbetrag ab); null if none is stated'],
                'advance_new_from' => ['kind' => 'date', 'desc' => 'date from which that new advance payment applies, or its first due date (ab, fällig ab)'],
            ],
            'cancellation' => [
                'utility'          => self::UTILITY_FIELD,
                'supplier'         => self::SUPPLIER,
                'supply_end'       => ['kind' => 'date', 'core' => true, 'desc' => 'last day of supply (Lieferende, Vertragsende)'],
                'cancel_kind'      => ['kind' => 'enum', 'options' => ['customer', 'supplier', 'switch'], 'core' => true,
                    'hints' => ['customer' => ['ihre kündigung', 'kündigungsbestätigung', 'bestätigen'], 'supplier' => ['kündigen wir', 'wir kündigen'], 'switch' => ['wechsel', 'neuen lieferanten']],
                    'desc' => 'customer (we confirm your termination), supplier (the supplier terminates), switch (ends because of a supplier switch)'],
                'contract_number'  => self::CONTRACT_NUMBER,
                'customer_number'  => self::CUSTOMER_NUMBER,
                'meter_number'     => self::METER_NUMBER,
            ],
            'supply_start' => [
                'utility'          => self::UTILITY_FIELD,
                'supplier'         => self::SUPPLIER,
                'supply_start'     => ['kind' => 'date', 'core' => true, 'desc' => 'start of supply (Lieferbeginn)'],
                'meter_number'     => self::METER_NUMBER + ['core' => true],
                'reading_start'    => ['kind' => 'number', 'desc' => 'meter reading at the start of supply (Zählerstand bei Lieferbeginn)'],
                'market_location'  => self::MALO,
                'contract_number'  => self::CONTRACT_NUMBER,
                'customer_number'  => self::CUSTOMER_NUMBER,
            ],
            'meter_change' => [
                'utility'          => self::UTILITY_FIELD,
                'change_date'      => ['kind' => 'date', 'core' => true, 'desc' => 'date of the exchange (Wechseldatum, Ausbau/Einbau)'],
                'old_meter_number' => ['kind' => 'text', 'core' => true, 'desc' => 'number of the removed meter (alter Zähler, Ausbau)'],
                'old_reading'      => ['kind' => 'number', 'core' => true, 'desc' => 'final reading of the removed meter (Endstand, Ausbaustand)'],
                'new_meter_number' => ['kind' => 'text', 'core' => true, 'desc' => 'number of the new meter (neuer Zähler, Einbau)'],
                'new_reading'      => ['kind' => 'number', 'core' => true, 'desc' => 'initial reading of the new meter (Anfangsstand, Einbaustand)'],
                'market_location'  => self::MALO,
            ],
            'reading_request' => [
                'utility'          => self::UTILITY_FIELD,
                'supplier'         => self::SUPPLIER,
                'requested_by'     => ['kind' => 'date', 'core' => true, 'desc' => 'report the reading by this date (bis zum)'],
                'meter_number'     => self::METER_NUMBER + ['core' => true],
            ],
            'advance_change' => [
                'utility'          => self::UTILITY_FIELD,
                'supplier'         => self::SUPPLIER,
                'advance_new'      => ['kind' => 'money', 'core' => true, 'desc' => 'new advance payment as stated, the amount per due date (neuer Abschlag)'],
                'valid_from'       => ['kind' => 'date', 'core' => true, 'desc' => 'date from which it applies (ab)'],
                'contract_number'  => self::CONTRACT_NUMBER,
                'customer_number'  => self::CUSTOMER_NUMBER,
            ],
            // v3.15.0 (#82) — Beträge ohne Vorzeichen: viele Netzbetreiber drucken Geld an den Kunden mit Minus, die
            // Richtung steht in `result_kind` (FeedInCredit)
            'feed_in_credit' => [
                'supplier'         => ['kind' => 'text', 'desc' => 'name of the grid operator (Netzbetreiber, Verteilnetzbetreiber)'],
                'period_from'      => ['kind' => 'date', 'core' => true, 'desc' => 'first day of the billing period (Abrechnungszeitraum von, Zeitraum)'],
                'period_to'        => ['kind' => 'date', 'core' => true, 'desc' => 'last day of the billing period (Abrechnungszeitraum bis)'],
                'feed_in_kwh'      => ['kind' => 'number', 'core' => true, 'desc' => 'electricity fed into the grid in the period in kWh (Einspeisung, eingespeiste Menge, vergütungsrelevante Einspeisemenge); not the generation (Erzeugung) and not the own use (Direktverbrauch, Eigenverbrauch)'],
                'total_amount'     => ['kind' => 'money', 'core' => true, 'desc' => 'total payment for the electricity fed in over the whole period in EUR, gross if VAT is printed, before advance payments are deducted (Gesamtbetrag, Entgelt für Einspeisung brutto); without the sign'],
                'amount_net'       => ['kind' => 'money', 'aux' => true, 'desc' => 'the same total without VAT in EUR (Nettobetrag, Entgelt netto); null if the document prints no VAT; without the sign'],
                'vat_pct'          => ['desc' => 'VAT rate in % on the payment (USt, MwSt), e.g. 19; null if no VAT is printed (Kleinunternehmer, 0 %)'] + self::VAT_PCT,
                'vat_amount'       => ['kind' => 'money', 'aux' => true, 'desc' => 'VAT amount on the total in EUR (Umsatzsteuer); null if no VAT is printed; without the sign'],
                'metering_fee'     => ['kind' => 'money', 'aux' => true, 'desc' => 'gross total of charges of the grid operator that the document lists in a block of their own and deducts only in the result (Entgelt für Messung brutto, Messentgelt, Messstellenbetrieb); null if there is no such block or if the total payment already has it deducted'],
                'advances_paid'    => ['kind' => 'list', 'desc' => 'every advance payment the grid operator already paid for the period, one item per line (geleistete Abschlagszahlungen)',
                    'items' => ['amount' => ['kind' => 'money', 'desc' => 'amount in EUR, without the sign'], 'date' => ['kind' => 'date', 'desc' => 'date or month of the payment, if printed']]],
                'advances_total'   => ['kind' => 'money', 'desc' => 'sum of the advance payments already paid for the period if printed (Abschlagszahlungen, geleistete Abschläge); not the new monthly advance payment; without the sign'],
                'result_kind'      => ['kind' => 'enum', 'options' => ['payout', 'reclaim'], 'core' => true,
                    'hints' => ['payout' => ['guthaben', 'gutschrift', 'auszahl', 'gutgeschrieben', 'zahlen wir'],
                                // nicht „Nachzahlung“ und „zu zahlen“: Auf einer Gutschrift kann damit auch der Netzbetreiber zahlen
                                'reclaim' => ['forderung', 'rückforder', 'zurückzahl', 'abbuch', 'einziehen', 'belasten']],
                    'desc' => 'payout if the grid operator pays the result to the customer (Guthaben, Auszahlungsbetrag), reclaim if the customer has to pay money back (Forderung, Rückforderung). Decide by the words, not by the sign: many grid operators print money paid to the customer as negative. Quote the line with the word'],
                'result_amount'    => ['kind' => 'money', 'core' => true, 'desc' => 'amount of the result after the advance payments in EUR (Guthaben, Auszahlungsbetrag, Forderung); without the sign'],
                'payout_date'      => ['kind' => 'date', 'desc' => 'day the result is transferred if printed (Auszahlung am, Wertstellung, Zahltag); not the dates of the new advance payments'],
                'meter_number'     => self::METER_NUMBER,
                'market_location'  => self::MALO,
                'contract_number'  => self::CONTRACT_NUMBER,
                'customer_number'  => self::CUSTOMER_NUMBER,
                'invoice_number'   => ['helper' => true, 'kind' => 'text', 'desc' => 'number of this statement as printed (Belegnummer, Gutschriftsnummer, Rechnungsnummer); empty if none is printed'],
            ],
            default => [],
        };
    }

    public static function isType(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /** Wird die Art ausgelesen (Felder) oder nur erkannt und abgelegt? */
    public static function extracts(string $type): bool
    {
        return self::isType($type) && !in_array($type, self::RECOGNIZE_ONLY, true);
    }

    /**
     * Schema einer Art, wie es ein Anbieter bekommt (ExtractionProvider::extract):
     * {type, description, version, fields}. Die Felder ohne `hints` — die
     * braucht nur die Belegprüfung.
     *
     * @return array<string,mixed>
     */
    public static function forProvider(string $type): array
    {
        $fields = [];
        foreach (self::fields($type) as $name => $f) {
            $out = ['kind' => $f['kind'], 'description' => $f['desc']];
            if (isset($f['options'])) $out['options'] = $f['options'];
            if (isset($f['items'])) {
                $out['items'] = array_map(fn(array $i) => ['kind' => $i['kind'], 'description' => $i['desc']], $f['items']);
            }
            $fields[$name] = $out;
        }
        return ['type' => $type, 'description' => self::TYPE_DESC[$type] ?? '', 'version' => self::VERSION, 'fields' => $fields];
    }
}
