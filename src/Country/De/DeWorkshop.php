<?php
declare(strict_types=1);

namespace Energietracker\Country\De;

/**
 * v3.15.0 (K2, E83) — Länderkern Deutschland: Richtwerte der Werkstatt mit Quelle und Stand. Nur Konstanten, keine Logik
 * (die steht in DeRules::workshopData, gerechnet wird in Services\WorkshopValues). Eigene Datei neben DeData, weil diese
 * Werte keine Rechtsnormen sind, sondern Erhebungen, Statistiken und Studien, die jährlich neu erscheinen.
 *
 * Regeln (wie DeData):
 * - Jede Tabelle ist eine datierte Liste (DatedValue) mit `source` (Schlüssel in SOURCES unten) und wahlfrei
 *   `range_source` (Quelle der Spanne, wenn sie aus einer zweiten Quelle kommt). `valid_from` null: Der Wert gilt, bis eine
 *   neuere Erhebung eine neue Zeile bekommt (die alte erhält dann ihr `valid_to`).
 * - **Kein Wert ohne Quelle.** Was keine Quelle hat, steht hier nicht und bleibt in der Werkstatt offen (`open`).
 * - Eine Zahl, die aus Angaben der Quelle gebildet ist (Mitte einer Spanne, Ertrag je kWp aus Ertrag je Modul), sagt im
 *   Kommentar, wie; `derived` nennt es für die Oberfläche.
 * - Die Förderung steht hier nie (E83 K-3).
 * - META nennt je Tabelle Einheit, Quelle, Stand der Prüfung und `next_review` (Preise jährlich); faellige-werte.php liest es.
 *
 * Alle Wortlaute abgerufen am 2026-12-21; die Liste mit Urteil zur Güte steht im Plan des Release (werte-k2-quellen.md).
 */
final class DeWorkshop
{
    // ══ Photovoltaik und Speicher ═══════════════════════════════════════════

    /**
     * Preis einer PV-Anlage je kWp nach Größe, netto (laut Quelle seit 01.01.2023 ohne Umsatzsteuer bei privater PV am
     * Wohnhaus), ohne Speicher. Mittelwerte der Verbraucherzentrale NRW aus 71 Angeboten von Januar 2025 bis August 2026,
     * Größenklassen „4 bis 6 kWp“, „>6 bis 8 kWp“ … „>16 kWp“. Die offene Klasse endet hier bei 30 kWp, der Grenze der
     * Kleinanlagen in der Spanne. Spanne: Fraunhofer ISE 2024, Tabelle 1, „PV Dach Kleinanlagen (<=30 kWp)“ 1000 bis 2000
     * EUR/kW, ohne Mehrwertsteuer; oben bis zum Mittel der kleinsten Klasse (2090), damit jeder Vorschlag in der Spanne liegt.
     * Unter 4 kWp und über 30 kWp kein Vorschlag.
     * `bands`: [von, bis, EUR/kWp]; die erste Klasse schließt „von“ ein, alle anderen beginnen über „von“.
     */
    public const PV_EUR_PER_KWP = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['bands' => [[4.0, 6.0, 2090.0], [6.0, 8.0, 1820.0], [8.0, 9.0, 1520.0], [9.0, 10.0, 1410.0], [10.0, 12.0, 1290.0],
                                 [12.0, 14.0, 1240.0], [14.0, 16.0, 1220.0], [16.0, 30.0, 1010.0]],
                     'low' => 1000.0, 'high' => 2090.0],
         'source' => 'de.vz_nrw.pv_offers', 'range_source' => 'de.ise.lcoe_2024'],
    ];

    /**
     * Preis eines Batteriespeichers je kWh nach Größe, mit der PV installiert: Mittelwerte der Verbraucherzentrale NRW aus
     * 70 Angeboten von Januar 2025 bis August 2026 („4 bis 6 kWh“ … „>12 bis 16 kWh“). Spanne: unten der kleinste Mittelwert
     * (360), oben Fraunhofer ISE 2024, Tabelle 1, „Batteriespeicher für PV-Kleinanlagen“ 1000 EUR/kWh Nutzkapazität
     * „inklusive Installationskosten“ (die ISE-Untergrenze 500 liegt über den neueren Mittelwerten). Außerhalb 4 bis 16 kWh
     * kein Vorschlag.
     */
    public const BATTERY_EUR_PER_KWH = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['bands' => [[4.0, 6.0, 510.0], [6.0, 8.0, 480.0], [8.0, 10.0, 410.0], [10.0, 12.0, 390.0], [12.0, 16.0, 360.0]],
                     'low' => 360.0, 'high' => 1000.0],
         'source' => 'de.vz_nrw.pv_offers', 'range_source' => 'de.ise.lcoe_2024'],
    ];

    /**
     * Fraunhofer ISE 2024, Tabelle 2 (Inputparameter), Spalte „Batteriespeicher für PV Dach Kleinanlagen (≤ 30 kWp, 1:1)“:
     * „Wirkungsgrad [%] … 90“, „Lebensdauer in Jahren … 15“, „Batterieersatzkosten … 40-50% der Anfangsinvestition“.
     * `replacement_share` 0,45 ist die Mitte dieser Spanne (`derived`).
     */
    public const BATTERY = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['efficiency' => 0.90, 'life_years' => 15, 'replacement_share' => 0.45, 'replacement_low' => 0.40, 'replacement_high' => 0.50,
                     'derived' => ['replacement_share']],
         'source' => 'de.ise.lcoe_2024'],
    ];

    /**
     * Fraunhofer ISE 2024, Tabelle 2, Spalte „PV Dach Kleinanlagen (≤ 30 kWp)“: „OPEX fix [EUR/kW] 26“ im Jahr, „Lebensdauer in
     * Jahren 30“, „Jährliche Reduktion des Wirkungsgrads 0,0025“. Tabelle 3: Ertrag je kWp bei „optimalem Neigungswinkel und
     * Südausrichtung“ zur horizontalen Globalstrahlung (Norden 950 → 935, Mitte und Osten 1120 → 1105, Süden 1300 → 1280
     * kWh). Die App rechnet mit HomeSolar::YIELD_PER_RADIATION (Annahme); diese Paare sind die Obergrenze bei bestem Dach.
     */
    public const PV_OPERATION = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['eur_per_kwp_year' => 26.0, 'life_years' => 30, 'degradation_per_year' => 0.0025,
                     'optimal_yield' => [[950.0, 935.0], [1120.0, 1105.0], [1300.0, 1280.0]]],
         'source' => 'de.ise.lcoe_2024'],
    ];

    /**
     * Balkonkraftwerk (Steckersolargerät). Preis: Verbraucherzentrale „Ein Steckersolar-Gerät mit zwei Standard-Modulen wird
     * online und im Baumarkt für 200 bis 300 Euro angeboten“, Befestigung „pro Modul … 50 bis 100 Euro“ → 300 bis 500 Euro,
     * Mitte 400 (`derived`). Ertrag: „Ein Solarmodul mit 400 Watt Leistung, das zum Beispiel verschattungsfrei an einem
     * Südbalkon senkrecht montiert wurde, … liefert etwa 280 Kilowattstunden Strom pro Jahr“ → 700 kWh/kWp (`derived`,
     * ohne Standort; Vergleichswert). Grenzen: § 8 Abs. 5a EEG, „installierten Leistung von insgesamt bis zu 2 Kilowatt und
     * einer Wechselrichterleistung von insgesamt bis zu 800 Voltampere“ (eigene Zeile, eigene Quelle).
     */
    public const PLUG_IN_SOLAR = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['eur' => 400.0, 'low' => 300.0, 'high' => 500.0, 'modules' => 2, 'yield_per_kwp_vertical_south' => 700.0,
                     'derived' => ['eur', 'yield_per_kwp_vertical_south']],
         'source' => 'de.vz.plug_in_solar'],
    ];

    public const PLUG_IN_LIMITS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['kwp' => 2.0, 'inverter_va' => 800.0], 'source' => 'de.eeg.8.5a'],
    ];

    // ══ Heizung ═════════════════════════════════════════════════════════════

    /**
     * Luft-Wasser-Wärmepumpe im Ein- und Zweifamilienhaus, Gesamtkosten eines Angebots: Verbraucherzentrale Rheinland-Pfalz,
     * zweiter Check von 160 Angeboten (September 2025 bis April 2026), Tabelle 1: Minimum 21.099 €, Maximum 54.168 €, Mittelwert
     * 36.397 €, Median 34.898 €. Vorschlag ist der Median. Nicht nach Leistung gestaffelt: laut Quelle ist „ein relevanter
     * Anteil der Gesamtkosten unabhängig von der installierten Leistung“. Steuer nennt die Quelle nicht (Angebote an
     * Verbraucher); eine Region.
     */
    public const HEAT_PUMP_EUR = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['eur' => 34898.0, 'low' => 21099.0, 'high' => 54168.0, 'mean' => 36397.0, 'offers' => 160], 'source' => 'de.vz_rlp.heat_pump_offers'],
    ];

    /**
     * v3.15.0 (K1-2, Punkt 7) — Preis von Holzpellets: Deutsches Pelletinstitut (DEPI), „Aktueller Pelletpreis – Dezember 2026“,
     * „Pelletpreis 1 Kilogramm: 46,30 Cent“, „Pelletpreis 6 Tonnen (t): 463,00 €/t“; „Durchschnittspreis in Deutschland für eine
     * Tonne (t) Pellets der Qualitätsklasse ENplus A1 (lose, Lieferung im Umkreis von 50 km, inkl. aller Nebenkosten und MwSt.,
     * derzeit 7 Prozent)“. Monatlich neu, im Winter höher; der Vorschlag ist der Monat der Prüfung, keine Prognose. Für Heizöl gibt es
     * hier keinen Wert: Eine Primärquelle mit Preis je Liter war nicht zu finden, der Preis schwankt stark (Destatis: November 2026
     * +68,8 % gegen das Vorjahr); die Werkstatt fragt danach.
     */
    public const PELLET_PRICE = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['eur_per_kg' => 0.463, 'eur_per_t' => 463.0, 'period' => '2026-12', 'lot_t' => 6], 'source' => 'de.depi.pellet_price'],
    ];

    // ══ Dämmung: U-Werte, Flächen, Kosten ═══════════════════════════════════

    /**
     * U-Werte nicht nachträglich gedämmter opaker Bauteile in W/(m²·K) je Baualtersklasse, je Bauart eine Zeile; null =
     * „keine Angabe“. Quelle: Bekanntmachung der Regeln zur Datenaufnahme und Datenverwendung im Wohngebäudebestand vom
     * 8. Oktober 2020, Tabelle 2. `age_classes`: je Spalte das letzte Baujahr der Klasse („bis 1918“, „1919 bis 1948“ …),
     * null = „ab 2002“. Nur die Bauteile der Werkstatt:
     *   top_floor  „Oberste Geschossdecke“: massive Decke, Holzbalkendecke
     *   wall       „Außenwand“, alle Bauarten (massiv und Holz)
     *   cellar     „Kellerdecke“: Stahlbeton massiv, Holzbalkendecke, Ziegel- oder Hohlsteinkonstruktion
     * `lambda`: Nr. 3.3 derselben Bekanntmachung, „vereinfachend für Mineralfaser-Produkte und Kunststoffschäume ein Wert von
     * 0,04 W/(m·K)“ (Wärmeleitfähigkeit der neuen Dämmung).
     */
    public const U_BEFORE = [
        ['valid_from' => null, 'valid_to' => null, 'value' => [
            'age_classes' => [1918, 1948, 1957, 1968, 1978, 1983, 1994, 2001, null],
            'top_floor' => [
                [2.1, 2.1, 2.1, 2.1, 0.60, 0.60, 0.30, 0.30, 0.20],
                [1.0, 1.0, 0.80, 0.70, 0.60, 0.40, 0.30, 0.30, 0.20],
            ],
            'wall' => [
                [1.3, 1.3, 1.3, 1.4, 1.0, 0.80, 0.60, 0.50, 0.40],
                [null, null, 1.0, 0.90, 0.90, 0.70, 0.50, 0.50, 0.40],
                [2.8, 2.8, 2.8, null, null, null, null, null, null],
                [1.8, 1.8, 1.8, null, null, null, null, null, null],
                [1.5, 1.5, 1.5, null, null, null, null, null, null],
                [1.4, 1.4, 1.4, 1.4, 1.0, 0.80, 0.60, 0.50, 0.40],
                [3.0, 3.0, 3.0, 1.4, 1.0, 0.80, 0.70, 0.70, 0.40],
                [2.2, 2.2, 2.2, 1.4, 1.0, 0.80, 0.60, 0.50, 0.40],
                [0.50, 0.50, 0.50, 0.50, 0.50, 0.50, 0.40, 0.40, 0.30],
                [1.5, 1.5, 1.5, null, null, null, null, null, null],
                [2.0, 2.0, 2.0, null, null, null, null, null, null],
                [2.0, 2.0, 1.5, 1.4, 0.60, 0.50, 0.40, 0.40, 0.30],
            ],
            'cellar' => [
                [1.6, 1.6, 2.3, 1.0, 1.0, 0.80, 0.60, 0.60, 0.50],
                [1.0, 1.0, 1.0, 0.80, 0.60, 0.60, 0.40, 0.40, 0.40],
                [1.2, 1.2, 1.5, 1.0, 1.0, 0.80, 0.60, 0.60, 0.50],
            ],
            'lambda' => 0.04,
        ], 'source' => 'de.banz.datenaufnahme_wg_2020'],
    ];

    /**
     * Höchstwerte nach der Änderung in W/(m²·K), Wohngebäude: Anlage 7 GModG (bis Juli 2026 GEG), Nr. 5a „Dachflächen
     * einschließlich Dachgauben … oberste Geschossdecken“ 0,24; Nr. 1b Außenwände 0,24; Nr. 6a Decken gegen unbeheizte Räume
     * (Kellerdecke) 0,30.
     */
    public const U_AFTER = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['top_floor' => 0.24, 'wall' => 0.24, 'cellar' => 0.30], 'source' => 'de.gmodg.anlage7'],
    ];

    /**
     * Flächen der Hülle aus der Wohnfläche: IWU, Kurzverfahren Energieprofil (2005), Teil I, Tab. 14 und Gl. (7) bis (15):
     *   n_G = f_KG + n_VG + 0,75 · f_DG; A_W/G = A_W / n_G
     *   oberste Geschossdecke A_OG = p_OG · A_W/G mit p_OG 1,33 (Dachgeschoss nicht beheizt)
     *   Fassade je Geschoss A_Fa = p_Fa · A_W/G + q_Fa, p_Fa 0,66 (kompakt) / 0,80 (gestreckt), q_Fa 50/30/10 m²
     *     (freistehend / einseitig / zweiseitig angebaut); Fenster A_Fe = 0,20 · A_W; Außenwand A_AW = n_G · A_Fa − A_Fe
     *     (ohne beheizten Keller)
     *   Boden (Kellerdecke) A_FB = 1,33 · A_W/G
     * Laut Quelle liegt die Standardabweichung der so geschätzten Transmissionswärmeverluste „bei etwa 15%“. Was die App nicht
     * fragt (Vollgeschosse, Grundriss, beheizter Keller oder Dachgeschoss), nimmt Services\WorkshopValues an und rechnet die
     * Spanne über die Möglichkeiten.
     */
    public const ENVELOPE = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['p_top_floor' => 1.33, 'p_facade' => ['compact' => 0.66, 'elongated' => 0.80], 'q_facade' => [0 => 50.0, 1 => 30.0, 2 => 10.0],
                     'p_window' => 0.20, 'p_floor' => 1.33, 'attic_floors' => 0.75, 'sd_share' => 0.15],
         'source' => 'de.iwu.kurzverfahren_2005'],
    ];

    /**
     * Kostenfunktionen je m² Bauteil in Euro, Preisniveau 2023 einschließlich Umsatzsteuer: [fest €/m², je cm Dämmstoff €/m²].
     * IWU Working Paper (08.08.2024), Tabelle 2, Zeilen 2023:
     *   top_floor  4.10 oberste Geschossdecke „nicht begehbarer Belag, Vollkosten“ 6,20 + 1,77 · x; „mit begehbarem Belag,
     *              Vollkosten“ 46,72 + 2,97 · x
     *   wall       4.1 WDVS „energiebedingte Mehrkosten“ 32,36 + 4,60 · x; „Vollkosten“ 151,44 + 4,39 · x
     *   cellar     4.2 Kellerdecke „oberseitige Dämmung“ 14,49 + 2,62 · x; „unterseitige Dämmung ohne Bekleidung“ 49,22 + 2,00 · x;
     *              „unterseitige Dämmung mit Bekleidung“ 86,84 + 2,48 · x
     * Je Bauteil die Ausführungen von günstig nach teuer; der Vorschlag ist die teuerste (vorsichtig), die Spanne reicht bis
     * zur günstigsten. `year` ist das Preisniveau, PRICE_INDEX bringt es auf heute.
     */
    public const INSULATION_COSTS = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['year' => 2023,
                     'top_floor' => [[6.20, 1.77], [46.72, 2.97]],
                     'wall' => [[32.36, 4.60], [151.44, 4.39]],
                     'cellar' => [[14.49, 2.62], [49.22, 2.00], [86.84, 2.48]]],
         'source' => 'de.iwu.kostenfunktionen_2024'],
    ];

    /**
     * Baupreisindex „Instandhaltung von Wohngebäuden (ohne Schönheitsreparaturen)“, 2021 = 100, einschließlich Umsatzsteuer
     * (Destatis, Stand 9. Oktober 2026): 2023 Quartale I bis IV 124,8 / 126,7 / 127,7 / 128,5 (Mittel = Preisniveau 2023 der
     * Kostenfunktionen), zuletzt 3. Quartal 2026 145,6. Ein Index für alle Gewerke (das IWU nutzt gewerkspezifische).
     */
    public const PRICE_INDEX = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['base_year' => 2023, 'base' => [124.8, 126.7, 127.7, 128.5], 'latest' => 145.6, 'latest_period' => '2026-Q3'],
         'source' => 'de.destatis.bpi_maintenance'],
    ];

    // ══ Geld und Mobilität ══════════════════════════════════════════════════

    /**
     * Effektivzinssatz neuer Wohnungsbaukredite an private Haushalte in Deutschland mit anfänglicher Zinsbindung über 10 Jahre
     * (Bundesbank, Reihe SUD119; „Wohnungsbaukredite sind … Kredite, die für die Beschaffung von Wohnraum, einschl. Wohnungsbau
     * und -modernisierung gewährt werden“). Oktober 2026 4,30 % (vorläufig); Spanne über die letzten zwölf Monate
     * (November 2025 bis Oktober 2026) 3,72 bis 4,30 %.
     */
    public const LOAN_INTEREST_PCT = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['pct' => 4.30, 'low' => 3.72, 'high' => 4.30, 'period' => '2026-10'], 'source' => 'de.bbk.sud119'],
    ];

    /**
     * Mittlere Jahresfahrleistung 2025: „Mit 11.312 km wiesen Elektro (BEV)-Pkw eine durchschnittlich höhere
     * Jahresfahrleistung als Benzin-Pkw auf (8.406 km im Jahr 2025)“ (Kraftfahrt-Bundesamt, Pressemitteilung 38/2026).
     */
    public const EV_KM_YEAR = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['km' => 11312.0, 'petrol_km' => 8406.0, 'year' => 2025], 'source' => 'de.kba.vk_2025'],
    ];

    /**
     * Stromverbrauch von Elektroautos im ADAC Ecotest, „Die Bandbreite der vom ADAC getesteten aktuellen Fahrzeuge liegt
     * zwischen 13,4 und 29,7 kWh auf 100 Kilometern“, Ladeverluste „in den Stromverbräuchen des ADAC Tests enthalten“. Ein
     * Testinstitut (Status S); die Seite nennt keinen Mittelwert, darum nur die Spanne, kein Vorschlag.
     */
    public const EV_KWH_PER_100KM = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['low' => 13.4, 'high' => 29.7], 'source' => 'de.adac.ecotest'],
    ];

    /** Fernwärme: kein Preis, nur der Hinweis, wo er steht (§ 1a Abs. 1 AVBFernwärmeV: Veröffentlichung im Internet). */
    public const DISTRICT_PRICE_HINT = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['published_online' => true], 'source' => 'de.avbfernwaermev.1a'],
    ];

    /**
     * Quellen mit kurzem, lesbarem Namen für die Marke am Feld (`name`, wie die Stelle heißt, unübersetzt), Adresse, Stand der
     * Quelle (`as_of`, JJJJ-MM-TT oder JJJJ-MM, wo die Quelle nur den Monat nennt) und Tag des Abrufs. `status` W: Wortlaut
     * an der Primärstelle gelesen; S: Sekundärquelle oder Testinstitut, so gekennzeichnet.
     */
    public const SOURCES = [
        'de.vz_nrw.pv_offers' => ['name' => 'Verbraucherzentrale NRW',
            'norm' => 'Verbraucherzentrale NRW, „Was kostet eine Photovoltaikanlage?“ (71 PV- und 70 Speicherangebote, Januar 2025 bis August 2026)',
            'url' => 'https://www.verbraucherzentrale.de/wissen/energie/erneuerbare-energien/was-kostet-eine-photovoltaikanlage-49155',
            'as_of' => '2026-11-03', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.ise.lcoe_2024' => ['name' => 'Fraunhofer ISE',
            'norm' => 'Fraunhofer ISE, Stromgestehungskosten Erneuerbare Energien (Juli 2024), Tabellen 1 bis 3',
            'url' => 'https://www.ise.fraunhofer.de/content/dam/ise/de/documents/publications/studies/DE2024_ISE_Studie_Stromgestehungskosten_Erneuerbare_Energien.pdf',
            'as_of' => '2024-07', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.vz.plug_in_solar' => ['name' => 'Verbraucherzentrale',
            'norm' => 'Verbraucherzentrale, „Balkonkraftwerk: Solarstrom vom Balkon direkt in die Steckdose“',
            'url' => 'https://www.verbraucherzentrale.de/wissen/energie/erneuerbare-energien/balkonkraftwerk-solarstrom-vom-balkon-direkt-in-die-steckdose-44715',
            'as_of' => '2026-07-24', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.eeg.8.5a' => ['name' => 'EEG',
            'norm' => '§ 8 Abs. 5a EEG (Steckersolargeräte)', 'url' => 'https://www.gesetze-im-internet.de/eeg_2014/__8.html',
            'as_of' => null, 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.vz_rlp.heat_pump_offers' => ['name' => 'Verbraucherzentrale Rheinland-Pfalz',
            'norm' => 'Verbraucherzentrale Rheinland-Pfalz, „Luft-Wasser-Wärmepumpen: Zweiter Check von 160 Angeboten aus Rheinland-Pfalz“ (Angebote September 2025 bis April 2026)',
            'url' => 'https://www.verbraucherzentrale-rlp.de/media/34390/download',
            'as_of' => '2026-07', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.depi.pellet_price' => ['name' => 'Deutsches Pelletinstitut (DEPI)',
            'norm' => 'Deutsches Pelletinstitut, „Aktueller Pelletpreis“ (Durchschnittspreis Deutschland, ENplus A1, lose, 6 t, Lieferung im Umkreis von 50 km, inkl. Nebenkosten und MwSt.)',
            'url' => 'https://www.depi.de/pelletpreis-wirtschaftlichkeit/', 'as_of' => '2026-12', 'checked_on' => '2026-12-22', 'status' => 'W'],
        'de.banz.datenaufnahme_wg_2020' => ['name' => 'BMWi und BMI (Bundesanzeiger)',
            'norm' => 'Bekanntmachung der Regeln zur Datenaufnahme und Datenverwendung im Wohngebäudebestand vom 8. Oktober 2020 (BAnz AT 04.12.2020 B1), Tabelle 2 und Nr. 3.3',
            'url' => 'https://www.bundesanzeiger.de/pub/publication/qzQUGd8A3unSCCbVMcf/content/qzQUGd8A3unSCCbVMcf/BAnz%20AT%2004.12.2020%20B1.pdf',
            'as_of' => '2020-12-04', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.gmodg.anlage7' => ['name' => 'GModG',
            'norm' => 'Anlage 7 GModG (bis Juli 2026 GEG), Höchstwerte der Wärmedurchgangskoeffizienten bei Änderung, Nr. 1b, 5a, 6a',
            'url' => 'https://www.gesetze-im-internet.de/geg/anlage_7.html', 'as_of' => null, 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.iwu.kurzverfahren_2005' => ['name' => 'IWU',
            'norm' => 'Institut Wohnen und Umwelt, Kurzverfahren Energieprofil, Teil I Flächenschätzverfahren, Tab. 14 (2005)',
            'url' => 'https://www.iwu.de/fileadmin/publikationen/energie/werkzeuge/2005_IWU_LogaEtAl_Kurzverfahren-Energieprofil.pdf',
            'as_of' => '2005-04', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.iwu.kostenfunktionen_2024' => ['name' => 'IWU',
            'norm' => 'Institut Wohnen und Umwelt, Working Paper „Anpassung der Kostenfunktionen energierelevanter Bau- und Anlagenteile bei der energetischen Modernisierung von Altbauten auf das Preisniveau 2022 und 2023“, Tabelle 2',
            'url' => 'https://iwu.de/fileadmin/publikationen/energie/2024_IWU_MuellerEtAl_WorkingPaper-Anpassung-Kostenfunktionen-2022-2023.pdf',
            'as_of' => '2024-08-08', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.destatis.bpi_maintenance' => ['name' => 'Destatis',
            'norm' => 'Statistisches Bundesamt, Baupreisindizes, Instandhaltung von Wohngebäuden (ohne Schönheitsreparaturen), 2021 = 100, einschließlich Umsatzsteuer',
            'url' => 'https://www.destatis.de/DE/Themen/Wirtschaft/Konjunkturindikatoren/Preise/bpr210.html',
            'as_of' => '2026-10-09', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.bbk.sud119' => ['name' => 'Deutsche Bundesbank',
            'norm' => 'Deutsche Bundesbank, Effektivzinssätze Banken DE, Neugeschäft, Wohnungsbaukredite an private Haushalte, anfängliche Zinsbindung über 10 Jahre (SUD119)',
            'url' => 'https://api.statistiken.bundesbank.de/rest/data/BBIM1/M.DE.B.A2C.P.R.A.2250.EUR.N',
            'as_of' => '2026-12-02', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.kba.vk_2025' => ['name' => 'Kraftfahrt-Bundesamt',
            'norm' => 'Kraftfahrt-Bundesamt, Pressemitteilung 38/2026 „Verkehr in Kilometern“ (Jahr 2025)',
            'url' => 'https://www.kba.de/DE/Presse/Pressemitteilungen/Allgemein/2026/pm38_2026_verkehr_in_kilometern.html',
            'as_of' => '2026-09-09', 'checked_on' => '2026-12-21', 'status' => 'W'],
        'de.adac.ecotest' => ['name' => 'ADAC Ecotest',
            'norm' => 'ADAC, Stromverbrauch von Elektroautos im ADAC Test (Testinstitut, keine Behörde)',
            'url' => 'https://www.adac.de/rund-ums-fahrzeug/elektromobilitaet/elektroauto/stromverbrauch-elektroautos-adac-test/',
            'as_of' => '2026-11-05', 'checked_on' => '2026-12-21', 'status' => 'S'],
        // der Feldtest der Wärmepumpen steht mit Wortlaut in DeData (W1); hier nur der Name für die Marke am Feld
        'de.ise.wp_qs_bestand' => ['name' => 'Fraunhofer ISE', 'norm' => DeData::SOURCES['de.ise.wp_qs_bestand']['norm'],
            'url' => DeData::SOURCES['de.ise.wp_qs_bestand']['url'], 'as_of' => null,
            'checked_on' => DeData::SOURCES['de.ise.wp_qs_bestand']['checked_on'], 'status' => 'W'],
        // v3.15.0 (eeg2, E72) — die Vergütung neuer PV steht mit Wortlaut in DeData (EEG 2027, BGBl. 2026 I Nr. 426); hier nur der
        // Name für die Marke am Feld und der Stand der Quelle (Tag der Ausgabe des BGBl)
        'de.eeg.48.2' => ['name' => 'EEG 2027', 'norm' => DeData::SOURCES['de.eeg.48.2']['norm'], 'url' => DeData::SOURCES['de.eeg.48.2']['url'],
            'as_of' => '2026-12-23', 'checked_on' => DeData::SOURCES['de.eeg.48.2']['checked_on'], 'status' => 'W'],
        'de.eeg.49' => ['name' => 'EEG 2027', 'norm' => DeData::SOURCES['de.eeg.49']['norm'], 'url' => DeData::SOURCES['de.eeg.49']['url'],
            'as_of' => '2026-12-23', 'checked_on' => DeData::SOURCES['de.eeg.49']['checked_on'], 'status' => 'W'],
        'de.avbfernwaermev.1a' => ['name' => 'AVBFernwärmeV',
            'norm' => '§ 1a Abs. 1 AVBFernwärmeV (Veröffentlichung der Preisregelungen im Internet)',
            'url' => 'https://www.gesetze-im-internet.de/avbfernw_rmev/__1a.html', 'as_of' => null, 'checked_on' => '2026-12-21', 'status' => 'W'],
        // v3.15.0 (K4) — Impressum der Quelle: „Vervielfältigung und Verbreitung, auch auszugsweise, mit Quellenangabe gestattet.“
        // Hier stehen nur daraus gerechnete Kennzahlen (PRICE_HISTORY), keine Tabelle.
        'de.destatis.energy_prices' => ['name' => 'Destatis',
            'norm' => 'Statistisches Bundesamt, Daten zur Energiepreisentwicklung: Lange Reihen bis Dezember 2022 (Tabellen 5.3.1, 5.6.1, 5.8.1, 5.9, 5.10) und Statistischer Bericht Oktober 2026 (Tabellen 61241-03, -10, -14, -17, -18)',
            'url' => 'https://www.destatis.de/DE/Themen/Wirtschaft/Preise/Publikationen/Energiepreise/statistischer-bericht-energiepreisentwicklung-5619001.html',
            'as_of' => '2026-11-30', 'checked_on' => '2026-12-22', 'status' => 'W'],
    ];

    /**
     * Je Tabelle: Einheit, Quelle, Stand der Prüfung, Fortschreibung und nächste Prüfung (faellige-werte.php). Preise und
     * Statistiken jährlich zum erwarteten Erscheinen der Nachfolge; Gesetz und Bekanntmachung ohne Termin.
     */
    public const META = [
        'PV_EUR_PER_KWP' => ['unit' => 'EUR/kWp', 'source' => 'de.vz_nrw.pv_offers', 'checked_on' => '2026-12-21',
            'update' => 'jährlich: neue Auswertung der Verbraucherzentrale NRW, neue Studie des Fraunhofer ISE', 'next_review' => '2027-11-30'],
        'BATTERY_EUR_PER_KWH' => ['unit' => 'EUR/kWh', 'source' => 'de.vz_nrw.pv_offers', 'checked_on' => '2026-12-21',
            'update' => 'jährlich, mit PV_EUR_PER_KWP', 'next_review' => '2027-11-30'],
        'BATTERY' => ['unit' => 'factor, years', 'source' => 'de.ise.lcoe_2024', 'checked_on' => '2026-12-21',
            'update' => 'neue Studie Stromgestehungskosten des Fraunhofer ISE', 'next_review' => '2027-07-31'],
        'PV_OPERATION' => ['unit' => 'EUR/kWp, years', 'source' => 'de.ise.lcoe_2024', 'checked_on' => '2026-12-21',
            'update' => 'neue Studie Stromgestehungskosten des Fraunhofer ISE', 'next_review' => '2027-07-31'],
        'PLUG_IN_SOLAR' => ['unit' => 'EUR', 'source' => 'de.vz.plug_in_solar', 'checked_on' => '2026-12-21',
            'update' => 'jährlich: Seite der Verbraucherzentrale', 'next_review' => '2027-07-31'],
        'PLUG_IN_LIMITS' => ['unit' => 'kWp, VA', 'source' => 'de.eeg.8.5a', 'checked_on' => '2026-12-21',
            'update' => 'Änderung des EEG (Register Regulatorik)', 'next_review' => null],
        'HEAT_PUMP_EUR' => ['unit' => 'EUR', 'source' => 'de.vz_rlp.heat_pump_offers', 'checked_on' => '2026-12-21',
            'update' => 'jährlich: nächster Check der Verbraucherzentrale Rheinland-Pfalz (bisher Juni 2025, Juli 2026)', 'next_review' => '2027-07-31'],
        'PELLET_PRICE' => ['unit' => 'EUR/kg', 'source' => 'de.depi.pellet_price', 'checked_on' => '2026-12-22',
            'update' => 'monatlich (DEPI, Erhebung bis zum 15.); vor jedem Release prüfen', 'next_review' => '2027-03-31'],
        'U_BEFORE' => ['unit' => 'W/(m²·K)', 'source' => 'de.banz.datenaufnahme_wg_2020', 'checked_on' => '2026-12-21',
            'update' => 'neue Bekanntmachung der Regeln zur Datenaufnahme', 'next_review' => null],
        'U_AFTER' => ['unit' => 'W/(m²·K)', 'source' => 'de.gmodg.anlage7', 'checked_on' => '2026-12-21',
            'update' => 'Änderung der Anlage 7 (Register Regulatorik)', 'next_review' => null],
        'ENVELOPE' => ['unit' => 'm²/m²', 'source' => 'de.iwu.kurzverfahren_2005', 'checked_on' => '2026-12-21',
            'update' => 'neues Flächenschätzverfahren des IWU', 'next_review' => null],
        'INSULATION_COSTS' => ['unit' => 'EUR/m²', 'source' => 'de.iwu.kostenfunktionen_2024', 'checked_on' => '2026-12-21',
            'update' => 'neue Anpassung der Kostenfunktionen des IWU', 'next_review' => '2027-08-31'],
        'PRICE_INDEX' => ['unit' => 'index', 'source' => 'de.destatis.bpi_maintenance', 'checked_on' => '2026-12-21',
            'update' => 'vierteljährlich (Destatis, Datenbank 61261)', 'next_review' => '2027-03-31'],
        'LOAN_INTEREST_PCT' => ['unit' => '%', 'source' => 'de.bbk.sud119', 'checked_on' => '2026-12-21',
            'update' => 'monatlich (Bundesbank); vor jedem Release prüfen', 'next_review' => '2027-03-31'],
        'EV_KM_YEAR' => ['unit' => 'km', 'source' => 'de.kba.vk_2025', 'checked_on' => '2026-12-21',
            'update' => 'jährlich im September (Kraftfahrt-Bundesamt, Verkehr in Kilometern)', 'next_review' => '2027-09-30'],
        'EV_KWH_PER_100KM' => ['unit' => 'kWh/100 km', 'source' => 'de.adac.ecotest', 'checked_on' => '2026-12-21',
            'update' => 'Seite des ADAC', 'next_review' => '2027-11-30'],
        'DISTRICT_PRICE_HINT' => ['unit' => 'hint', 'source' => 'de.avbfernwaermev.1a', 'checked_on' => '2026-12-21',
            'update' => null, 'next_review' => null],
        // v3.15.0 (K4)
        'PRICE_HISTORY' => ['unit' => '%, factor', 'source' => 'de.destatis.energy_prices', 'checked_on' => '2026-12-22',
            'update' => 'jährlich: Statistischer Bericht „Daten zur Energiepreisentwicklung“ mit dem Dezember des Vorjahres, Rechnung neu (Plan v3.15, tmp-k4/preise-destatis.py)',
            'next_review' => '2027-11-30'],
    ];

    /**
     * v3.15.0 (K4) — Wie stark die Energiepreise für Haushalte von Jahr zu Jahr schwanken, für „Wie sicher ist das?“
     * (ScenarioUncertainty): Streuung der jährlichen Änderung (natürlicher Logarithmus des Verhältnisses zweier
     * Jahresmittel, in %) und ihre Korrelation mit der des Stroms. Aus den Verbraucherpreisindizes Strom (CC13-0451010000),
     * Erdgas (CC13-0452103000), leichtes Heizöl (CC13-0453001100) und Fernwärme (CC13-0455002200); für Pellets gibt es keinen
     * Verbraucherpreisindex, darum der Erzeugerpreisindex „Pellets, Briketts, Scheiten …“ (GP09-1629 14 908, ab 2021
     * GP19-1629 15). Jahresmittel 2005 bis 2022 aus den langen Reihen, ab 2020 aus dem Statistischen Bericht (Monatswerte,
     * 2020 = 100), verkettet über das mittlere Verhältnis 2020 bis 2022; Strom und Heizöl bis 2024, die übrigen bis 2025.
     * `derived`: gerechnet, nicht abgelesen. Die Jahre 2022 und 2023 (Energiekrise) sind enthalten; ohne sie läge die
     * Streuung bei Erdgas bei 5,6 statt 12,3 %, bei Strom bei 3,9 statt 5,3 %. Der CO₂-Preis steckt seit 2021 in den
     * Preisen für Erdgas und Heizöl, ein eigener Pfad für die Zeit ab 2028 fehlt (Annahme in ScenarioUncertainty).
     */
    public const PRICE_HISTORY = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['sigma_year_pct' => ['strom' => 5.34, 'gas' => 12.25, 'heizoel' => 25.39, 'fernwaerme' => 7.88, 'pellets' => 19.97],
                     'rho_power' => ['gas' => 0.730, 'heizoel' => 0.327, 'fernwaerme' => 0.255, 'pellets' => 0.755],
                     'years' => ['strom' => [2005, 2024], 'gas' => [2005, 2025], 'heizoel' => [2005, 2024], 'fernwaerme' => [2005, 2025], 'pellets' => [2005, 2025]],
                     'derived' => ['sigma_year_pct', 'rho_power']],
         'source' => 'de.destatis.energy_prices'],
    ];
}
