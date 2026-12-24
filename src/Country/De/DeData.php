<?php
declare(strict_types=1);

namespace Energietracker\Country\De;

/**
 * v3.15.0 (N1027) — Länderkern Deutschland: die Daten. Nur Konstanten, keine Logik (die steht in DeRules).
 *
 * - Jahrestabellen bleiben Jahrestabellen (Jahr → Wert, das Jahr ist die Gültigkeit).
 * - Alle anderen Werte sind datierte Listen (DatedValue): `valid_from`/`valid_to` einschließlich, null = offen,
 *   `source` = Schlüssel der Quelle (Config\Rights::RULES['DE'] oder SOURCES unten). Wahlfrei `also` (seit Welle 2):
 *   weitere Quellen derselben Regel, etwa die GasGVV neben der gleichlautenden StromGVV.
 * - Typen treu halten: 42 bleibt int, 25.0 bleibt float (JSON schreibt beides verschieden).
 * - Die alten Namen in Config\Countries sind Aliase auf diese Konstanten. Bekommt eine Liste eine zweite Zeile, muss
 *   der Alias vorher weg und die Aufrufer fragen die Methode mit Datum (DeDataTest hält das).
 * - META nennt je Tabelle Einheit, Quelle, Stand der Prüfung und wie sie fortgeschrieben wird (nur aus den Quellen
 *   der Kommentare; unbekannt = null).
 */
final class DeData
{
    /**
     * v2.10.0 (Review CALC-19) — CO₂ je kWh Strom in Deutschland, je Jahr:
     * Umweltbundesamt, „Emissionsfaktor Strommix" (direktes CO₂, ohne
     * Vorkette). 2015–2022 aus Climate Change 13/2025, Tabelle 2; 2023–2025
     * aus der UBA-Veröffentlichung 2026 (2024 vorläufig, 2025 geschätzt).
     * Für Jahre danach gilt der letzte Wert, für Jahre davor `co2_strom`.
     */
    public const CO2_STROM_G_PER_KWH = [
        2015 => 530.0, 2016 => 524.0, 2017 => 490.0, 2018 => 474.0, 2019 => 409.0,
        2020 => 365.0, 2021 => 406.0, 2022 => 433.0, 2023 => 379.0, 2024 => 353.0,
        2025 => 344.0,
    ];

    /**
     * v3.1.0 (Paket H4, B4) — maßgeblicher CO₂-Preis in €/t (CO2KostAufG § 4,
     * BEHG § 10): 2021–2025 Festpreise, 2026 Mitte des Korridors 55–65 €/t. Ab
     * 2027 gilt der Durchschnitt der Versteigerungen vom 1. Juli bis 30. November
     * des Vorjahres (CO2KostAufG § 4 Abs. 1 Nr. 3), veröffentlicht vom
     * Umweltbundesamt spätestens zehn Werktage vor Jahresbeginn (§ 4 Abs. 2). Bis
     * er hier oder in der Einstellung co2_price_eur_t_years steht, gilt der
     * letzte Wert als Annahme (Co2CostService meldet das).
     * v3.15.0 (B-01) — Ein noch nicht veröffentlichtes Jahr steht als Platzhalter in CO2_PRICE_PENDING, nicht hier: Ein
     * Jahr ohne Zahl in dieser Tabelle stünde als null im Länderprofil (GET /api/countries). Nachtragen: die veröffentlichte
     * Zahl hier eintragen, die Veröffentlichung in CO2_PRICE_PUBLISHED, das Jahr aus CO2_PRICE_PENDING streichen, META
     * checked_on und next_review auf das nächste Jahr (DeAnnualValuesTest hält das).
     * v3.15.0 (co2) — 2027: 65,00 € (§ 4 Abs. 1 Nr. 3 CO2KostAufG, Durchschnitt der Versteigerungen vom 1. Juli bis
     * 30. November 2026), veröffentlicht von der DEHSt im Umweltbundesamt am 11.12.2026, abgerufen 2026-12-21.
     */
    public const CO2_PRICE_EUR_T = [2021 => 25.0, 2022 => 30.0, 2023 => 30.0, 2024 => 45.0, 2025 => 55.0, 2026 => 60.0, 2027 => 65.0];

    /**
     * v3.15.0 (B-01, Entscheidung E6) — Jahre, deren maßgeblicher CO₂-Preis noch nicht veröffentlicht ist: Bis dahin rechnet
     * die App mit dem letzten Wert als „Annahme“ (Co2CostService::priceForYear, wie bisher). Ab 2027 gilt der
     * Durchschnittspreis der Versteigerungen vom 1. Juli bis 30. November des Vorjahres (§ 4 Abs. 1 Nr. 3 CO2KostAufG),
     * veröffentlicht vom Umweltbundesamt spätestens zehn Werktage vor Jahresbeginn (§ 4 Abs. 2; Wortlaut abgerufen
     * 2026-12-10). Form je Jahr: `expected_by` = der letzte Tag der Veröffentlichung, wenn Werktage Montag bis Freitag
     * sind, `source` = die Norm.
     * v3.15.0 (co2) — leer: 2027 ist veröffentlicht (CO2_PRICE_EUR_T). 2028 kommt erst als Platzhalter hierher, wenn die
     * Veröffentlichung fällig ist (META next_review) und noch fehlt.
     */
    public const CO2_PRICE_PENDING = [];

    /**
     * v3.15.0 (co2) — Veröffentlichung des Jahreswerts, je Jahr ab 2027 (bis 2026 stehen die Preise im Gesetz, § 4 Abs. 1
     * Nr. 1 und 2 CO2KostAufG). Das ⓘ am CO₂-Preis nennt sie neben der Norm (DeRules::valueSources).
     */
    public const CO2_PRICE_PUBLISHED = [2027 => 'de.dehst.co2kostaufg.2027'];

    /**
     * v3.15.0 (co2) — CO₂-Preis in €/t für Wärme aus Anlagen im europäischen Emissionshandel (EU-ETS 1), **je Jahr der
     * Rechnungsstellung**: Speist sich ein Wärmenetz zumindest anteilig aus Anlagen, die dem TEHG unterliegen, gilt „für den
     * aus diesen Wärmeerzeugungsanlagen stammenden Anteil der Wärmelieferung … der Durchschnittspreis der Versteigerungen
     * nach § 8 Absatz 1 des Treibhausgas-Emissionshandelsgesetzes in dem der Rechnungsstellung vorangegangenen
     * Kalenderjahr“ (§ 3 Abs. 4 Nr. 4 b CO2KostAufG, Wortlaut abgerufen 2026-12-21). Der Schlüssel ist das Jahr der
     * Rechnung, der Wert der Durchschnitt des Vorjahres (2027: Durchschnitt 2026). Werte von der Themenseite der DEHSt zum
     * CO2KostAufG (Stand 11.12.2026, abgerufen 2026-12-21). Co2CostService::heatEts1Price liest sie über
     * Charges::co2HeatEts1PriceYears; für ein Jahr ohne Wert gilt der letzte als Annahme.
     */
    public const CO2_PRICE_HEAT_ETS1_EUR_T = [2023 => 80.40, 2024 => 83.68, 2025 => 65.01, 2026 => 73.86, 2027 => 80.63];

    /** v3.15.0 (co2) — Veröffentlichung je Jahr (das ⓘ nennt sie neben der Norm, wie CO2_PRICE_PUBLISHED). */
    public const CO2_PRICE_HEAT_ETS1_PUBLISHED = [2023 => 'de.dehst.co2kostaufg', 2024 => 'de.dehst.co2kostaufg',
        2025 => 'de.dehst.co2kostaufg', 2026 => 'de.dehst.co2kostaufg', 2027 => 'de.dehst.co2kostaufg'];

    /**
     * v3.1.0 (H6, MKT-14) — Strompreispauschale für das Laden des Dienstwagens
     * zu Hause in ct/kWh, Kalenderjahre 2026 bis 2030 (BMF-Schreiben vom
     * 11.11.2025, Rn. 30; für betriebliche Fahrzeuge von Unternehmern je
     * Wirtschaftsjahr: BMF-Schreiben vom 21.07.2026, Rn. 20). Regel: Destatis-
     * Tabelle 61243-0001, Durchschnittspreis inkl. Steuern, Abgaben und Umlagen,
     * Jahresverbrauch 5.000 bis unter 15.000 kWh, 1. Halbjahr des Vorjahres, auf
     * volle Cent abgerundet.
     *   2026: 34 (1. Hj. 2025: 34,36 ct)
     *   2027: 32 (1. Hj. 2026: 32,14 ct, endgültig; veröffentlicht 30.09.2026) — v3.5.0
     * Ein Jahr fehlt hier, bis Destatis das 1. Halbjahr des Vorjahres
     * veröffentlicht hat (jeweils Ende September); dann den Wert ergänzen.
     * Die Anleitung nennt jeden Wert (EvChargingReportTest prüft das).
     */
    public const EV_FLAT_RATE_CT = [2026 => 34.0, 2027 => 32.0];

    /**
     * v3.5.0 (F1029) — gesetzliche Frist für die Abrechnung des Versorgers in
     * Tagen, je Verbrauchsart. Strom und Gas („Energie“ = Elektrizität, Gas,
     * Wasserstoff, § 3 Nr. 31 EnWG): § 40c Abs. 2 EnWG — Rechnung „spätestens
     * sechs Wochen nach Beendigung des abzurechnenden Zeitraums“,
     * Abschlussrechnung „spätestens sechs Wochen nach Beendigung des
     * Lieferverhältnisses“; bei monatlicher Abrechnung drei Wochen (bildet die
     * App nicht ab — sie kennt nur Abrechnungszeiträume nach dem Stichtag,
     * höchstens ein Jahr nach § 40b Abs. 1 S. 1 EnWG). Gerechnet schlicht
     * Ende + 42 Tage (§§ 187 Abs. 1, 188 Abs. 2 BGB); ob § 193 BGB
     * (Wochenende, Feiertag) die Frist verschiebt, ist ungeklärt und nicht
     * modelliert.
     * Keine gesetzliche Frist: Fernwärme (§ 24 Abs. 1 AVBFernwärmeV verweist auf
     * §§ 4, 5 FFVAV; § 4 Abs. 3 FFVAV: „mindestens einmal jährlich“ — eine
     * Sechs-Wochen-Frist steht nur in einem Referentenentwurf und gilt nicht),
     * Wasser (§ 24 Abs. 1 AVBWasserV: Zeitabschnitte, die „zwölf Monate nicht
     * wesentlich überschreiten“; kommunale Gebühren nach Landesrecht, § 35
     * Abs. 1 AVBWasserV). Dort ist eine Abrechnung nur „erwartet“, nie
     * „überfällig“. Geprüft gegen gesetze-im-internet.de am 2026-10-13.
     * Seit v3.15.0 als datierte Liste (Gültigkeit offen, seit wann die Frist gilt, steht nicht im Code).
     */
    public const BILL_DEADLINE_DAYS = [
        ['valid_from' => null, 'valid_to' => null, 'utilities' => ['strom', 'gas'], 'value' => 42, 'source' => 'de.enwg.40c.2'],
    ];

    // ── v3.15.0 (N1027, Welle 2) — Fristen aus Config\Rights::DEADLINES und ContractService ──
    // Werte und Quellen wie bisher im Code; seit wann eine Frist gilt, steht dort nicht (valid_from offen). Die alten
    // Namen sind Aliase auf die erste Zeile (Rights::DEADLINES, Rights::METERING_ONE_OFF_EUR,
    // ContractService::BASIC_NOTICE_DAYS, HEAT_RENEWAL_MONTHS, HEAT_NOTICE_MONTHS).

    /**
     * A3, C — Sondervertrag: Unterrichtung über eine Preisänderung spätestens einen Monat vor dem Wirksamwerden
     * (Haushaltskunden, § 41 Abs. 5 Satz 2 EnWG). Gezählt wie der Kündigungsstichtag (§§ 187, 188 BGB).
     */
    public const ANNOUNCE_SPECIAL_MONTHS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 1, 'source' => 'de.enwg.41.5.s1'],
    ];

    /**
     * A3, C — Grundversorgung: öffentliche Bekanntgabe einer Preisänderung mindestens sechs Wochen vorher, wirksam zum
     * Monatsbeginn (§ 5 Abs. 2 StromGVV, gleichlautend GasGVV).
     */
    public const ANNOUNCE_BASIC_DAYS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 42, 'source' => 'de.stromgvv.5.2', 'also' => ['de.gasgvv.5.2']],
    ];

    /**
     * A7 — Bescheid per Post: bekannt gegeben am vierten Tag nach der Aufgabe zur Post (§ 41 Abs. 2 Satz 1 VwVfG,
     * § 122 Abs. 2 Nr. 1 AO).
     */
    public const NOTICE_POSTAL_DAYS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 4, 'source' => 'de.vwvfg.41.2', 'also' => ['de.ao.122.2']],
    ];

    /**
     * A7 — Rechtsbehelf binnen eines Monats nach Bekanntgabe (§ 70 Abs. 1, § 74 Abs. 1 VwGO); Fristende nach §§ 187
     * Abs. 1, 188 Abs. 2, 3 BGB.
     */
    public const NOTICE_MONTHS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 1, 'source' => 'de.vwgo.70.1', 'also' => ['de.vwgo.68.1']],
    ];

    /**
     * v3.11.0 (Nachprüfung) — Grundversorgung: Kündigung mit zwei Wochen Frist zu jedem Tag (§ 20 Abs. 1 Satz 1
     * StromGVV und GasGVV, wörtlich: „Der Grundversorgungsvertrag kann mit einer Frist von zwei Wochen gekündigt
     * werden.“; Rechtsgrundlagen Nr. 26). Nur Strom und Gas (Energie im Sinne des EnWG).
     */
    public const BASIC_NOTICE_DAYS = [
        ['valid_from' => null, 'valid_to' => null, 'utilities' => ['strom', 'gas'], 'value' => 14, 'source' => 'de.stromgvv.20',
         'also' => ['de.gasgvv.20']],
    ];

    /**
     * v3.11.0 — Fernwärme: Ohne Kündigung neun Monate vor Ablauf verlängert sich der Vertrag um jeweils
     * fünf Jahre (§ 32 Abs. 1 AVBFernwärmeV, Rechtsgrundlagen Nr. 30). `months` Verlängerung, `notice_months` Frist davor.
     */
    public const HEAT_RENEWAL = [
        ['valid_from' => null, 'valid_to' => null, 'utilities' => ['fernwaerme'], 'value' => ['months' => 60, 'notice_months' => 9],
         'source' => 'de.avbfernwaermev.32'],
    ];

    /**
     * v3.11.0 (Paket rechnung, A6) — Zusatzleistung „vorzeitige Ausstattung auf Verlangen“: einmalig bis zu diesem
     * Betrag in Euro (§ 35 Abs. 1 Nr. 1 MsbG, Rechtsgrundlagen Nr. 44). Im Zeitraum eines Zählertauschs meldet die Prüfung einen
     * Mehrbetrag bis dahin nicht (BillChecks::metering).
     */
    public const METERING_ONE_OFF_EUR = [
        ['valid_from' => null, 'valid_to' => null, 'utilities' => ['strom'], 'value' => 100.0, 'source' => 'de.msbg.35.1'],
    ];

    // ── v3.15.0 (N1027, Welle 2, Entscheidung P2-F1 b) — Regeln, die bis v3.14 in jedem Land galten (Lecks Nr. 22, 35):
    // seit 3.15 nur in Deutschland. Werte und Rechnung wie bisher. ──

    /**
     * v3.1.0 (H5, MKT-24), v3.11.0 (F1035, B2) — Hinweis beim Speichern eines Vertrags, wenn die Mindestlaufzeit länger
     * ist als vorgesehen: Strom und Gas über 24 Monate (§ 309 Nr. 9 BGB für Verbraucherverträge mit vorformulierten
     * Bedingungen; ob das für den Vertrag gilt, ist zu prüfen, § 310 Abs. 2 BGB), Fernwärme über zehn Jahre (§ 32 Abs. 1
     * AVBFernwärmeV). Wasser und andere Arten: kein Hinweis. `months` Grenze ab dem Vertragsbeginn, `warning` Schlüssel des
     * Hinweises (API `warnings`, Katalog contracts.hint.*). Es gilt die Zeile am Vertragsbeginn.
     */
    public const TERM_WARNING = [
        ['valid_from' => null, 'valid_to' => null, 'utilities' => ['strom', 'gas'], 'value' => ['months' => 24, 'warning' => 'term_over_24_months'],
         'source' => 'de.bgb.309.9', 'also' => ['de.bgb.310.2']],
        ['valid_from' => null, 'valid_to' => null, 'utilities' => ['fernwaerme'], 'value' => ['months' => 120, 'warning' => 'term_over_10_years'],
         'source' => 'de.avbfernwaermev.32'],
    ];

    /**
     * v3.1.0 (H3, F1008) — Nebenkostenabrechnung: „Die Abrechnung ist dem Mieter spätestens bis zum Ablauf des zwölften
     * Monats nach Ende des Abrechnungszeitraums mitzuteilen.“ (§ 556 Abs. 3 Satz 2 BGB). Gerechnet in
     * DeRules::tenancyStatementDue (seit v3.15.0, N4: § 188 Abs. 2, 3 BGB, immer das früheste Ende; am Wochenende oder
     * Feiertag ein Satz am Termin, DeRules::tenancyStatementDueMayMove, Regel `de.bgb.193` Status U, E63).
     */
    public const TENANCY_STATEMENT_MONTHS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 12, 'source' => 'de.bgb.556.3.s2'],
    ];

    /**
     * v3.1.0 — Einwände: „Einwendungen gegen die Abrechnung hat der Mieter dem Vermieter spätestens bis zum Ablauf des
     * zwölften Monats nach Zugang der Abrechnung mitzuteilen.“ (§ 556 Abs. 3 Satz 5 BGB). Gerechnet in
     * DeRules::tenancyObjectionDue (seit v3.15.0, N4: § 188 Abs. 2, 3 BGB, ohne Verschiebung).
     */
    public const TENANCY_OBJECTION_MONTHS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 12, 'source' => 'de.bgb.556.3.s5'],
    ];

    /**
     * v3.15.0 (F1045) — Wie eine Menge innerhalb eines Ableseabstands auf Teile geteilt wird (Preisstichtag, Vertrag,
     * Brennwert, Grenze des Abrechnungsjahrs, Monat), je Verbrauchsart und Rolle des Zählers (`*` = jede Rolle).
     * Ändern sich die Preise im Abrechnungszeitraum, wird der Verbrauch für die neuen Preise „zeitanteilig berechnet;
     * jahreszeitliche Verbrauchsschwankungen sind … angemessen zu berücksichtigen“ (§ 12 Abs. 2 GasGVV und StromGVV,
     * ebenso § 24 Abs. 3 AVBFernwärmeV, § 24 Abs. 2 AVBWasserV); ein Verfahren schreibt das Gesetz nicht vor.
     *   - Gas, Heizung: modifizierte Gradtagzahlen nach DVGW G 685 (Parameter in DEGREE_DAYS). Der Netzbetreiber wählt
     *     ein Verfahren je Kunde; das „+ 2“ der Gradtagzahl deckt Kochen und Warmwasser eines Heizgaskunden ab, ein
     *     Zähler wird nicht in Heiz- und Grundlastanteil zerlegt.
     *   - Gas, nur Warmwasser oder Kochen (Rolle `hot_water`): linear nach Tagen (G 685: gleichmäßiger Verbrauch).
     *   - Strom (auch Wärmepumpe), Wasser: nach Tagen (Praxis uneinheitlich, Unterschied klein; Entscheidung P3-F5).
     *   - Fernwärme: nach Tagen, bis eine Rechnung das Verfahren der Versorger belegt (Entscheidung P3-F4); am Vertrag
     *     wählbar.
     * Gültig für alle Zeiträume (Entscheidung E12: rückwirkend). Die Fassung der Gradtagzahl mit „+ 2“ steht in G 685
     * seit 09/2020; die App wendet sie auch auf frühere Zeiträume an.
     */
    public const QUANTITY_SPLIT = [
        ['valid_from' => null, 'valid_to' => null, 'utilities' => ['gas'], 'value' => ['heating' => 'degree_days', 'hot_water' => 'days'],
            'source' => 'de.dvgw.g685'],
        ['valid_from' => null, 'valid_to' => null, 'utilities' => ['strom', 'fernwaerme', 'wasser'], 'value' => ['*' => 'days'],
            'source' => 'de.gvv.12.2'],
    ];

    /**
     * v3.15.0 (F1045) — Modifizierte Gradtagzahl je Tag nach DVGW G 685 (Teil 4): Gt = Raumtemperatur − Tagesmittel,
     * wenn das Tagesmittel unter der Heizgrenze liegt, sonst 0 (G20/15 nach VDI 2067, DIN 4108-6), dazu je Tag der
     * Versatz: Gt,m = Gt + 2. Die Teilmenge eines Abschnitts ist die Menge des Ableseabstands × Σ Gt,m (Abschnitt) /
     * Σ Gt,m (Abstand). G 685 nimmt das Mittel der Stundenwerte 0 bis 23 Uhr UTC einer Wetterstation; die App nähert es
     * mit dem Tagesmittel ihres Orts (Open-Meteo, Ortszeit). Keine Haushaltsparameter: nicht die Heizgrenze des
     * Zählers, nicht das Heizmodell der App.
     */
    public const DEGREE_DAYS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['room_temp' => 20.0, 'heating_limit' => 15.0, 'offset' => 2.0],
            'source' => 'de.dvgw.g685'],
    ];

    // ── v3.15.0 (N1027, Welle 3) — Preise, Steuern, CO₂, Effizienz und Voreinstellungen aus Config\Countries,
    // Co2CostService, Co2SplitService, MarketPriceService, BenchmarkService, Rights\BillChecks, Inbox\Evidence,
    // Inbox\InboxSchema, PvSummaryService und SettingsService::DEFAULTS. Werte, Typen und Schreibweise wie bisher; die
    // alten Namen sind Aliase. Seit wann ein Wert gilt, steht nur dort fest, wo der Code es schon kannte
    // (ermäßigte Umsatzsteuer, Hinweis negative Preise, Effizienz-Regeln); sonst offen. ──

    /**
     * v3.1.0 (H4) — Standardemissionsfaktoren des Brennstoffemissionshandels (EBeV 2030, Anlage 2 Teil 4) in kg CO₂ je
     * kWh, so wie die App rechnet: Gas je kWh der Rechnung (Brennwert Hs: 0,0558 t/GJ × 3,2508 GJ/MWh), Heizöl je kWh
     * Heizwert. Nicht die BAFA-Faktoren der CO₂-Bilanz (mit Vorkette). Holz/Pellets und Strom kennt das BEHG nicht;
     * Fernwärme rechnet nur mit dem Wert des Versorgers. `value` je Verbrauchsart (Config\Countries::CO2_BEHG_FACTORS ist
     * Alias darauf).
     */
    public const CO2_BEHG_FACTORS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['gas' => 0.18139, 'heizoel' => 0.2664], 'source' => 'de.ebev2030'],
    ];

    /**
     * Regelsatz der Umsatzsteuer in Prozent (§ 12 Abs. 1 UStG). Eine Stelle für drei Leser: der CO₂-Preis auf der
     * Rechnung „zuzüglich einer auf diesen Betrag anfallenden Umsatzsteuer“ (CO2KostAufG § 3 Abs. 3;
     * Config\Countries::CO2_VAT = Wert / 100), der Börsenpreis eines dynamischen Angebots ohne eigenen Satz
     * (MarketPriceService::DEFAULT_VAT_PCT) und die Gutschrift ohne Angabe netto/brutto (Rights\BillChecks::BONUS_NET_FACTOR
     * = 1 + Wert / 100). Gültigkeit offen wie bisher (die App rechnet auch 07–12/2020 mit diesem Satz, § 28 Abs. 1 UStG
     * kennt sie nicht).
     */
    public const VAT_STANDARD_PCT = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 19.0, 'source' => 'de.ustg.12.1', 'also' => ['de.co2kostaufg.3.3']],
    ];

    /**
     * v3.2.0 — befristet ermäßigte Umsatzsteuer in Prozent: Gas über das Erdgasnetz und Fernwärme 7 % vom 01.10.2022 bis
     * 31.03.2024 (§ 28 UStG). Gilt für den CO₂-Preis auf der Rechnung (Config\Countries::co2Vat, monatsweise).
     */
    public const VAT_REDUCED_ENERGY_PCT = [
        ['valid_from' => '2022-10-01', 'valid_to' => '2024-03-31', 'utilities' => ['gas', 'fernwaerme'], 'value' => 7.0, 'source' => 'de.ustg.28.5'],
    ];

    /**
     * v3.7.0 (treffsicher) — übliche Umsatzsteuersätze in Prozent, nur für eine Zahl ohne Prozentzeichen in einer
     * Steuerspalte (Inbox\Evidence): 19 % (§ 12 Abs. 1 UStG), 7 % (§ 12 Abs. 2; für Gas über das Erdgasnetz vom 01.10.2022
     * bis 31.03.2024 nach § 28 Abs. 5), 16 % und 5 % (01.07. bis 31.12.2020, § 28 Abs. 1 und 2), 0 % (§ 12 Abs. 3, u. a.
     * Photovoltaik). Eine Menge, keine datierte Liste: Welcher Satz gilt, liest die App; die Liste schließt nur Zahlen aus,
     * die kein Satz sein können. Gilt bis F1042 in jedem Land (Inventar der Vorklärung P2, Nr. 32).
     */
    public const VAT_RATES_PCT = [0.0, 5.0, 7.0, 16.0, 19.0];

    /**
     * v3.9.0 (F1034) — Wörter, an denen der Posteingang eine eigene Zeile Energie- oder Stromsteuer neben dem Arbeitspreis
     * erkennt (Hilfsfeld `part` = energy_tax, Inbox\InboxSchema). Die Anweisung an die KI bleibt wörtlich wie bisher.
     * Abgaben anderer Länder kennt sie bis F1042 nicht (Inventar Nr. 33).
     */
    public const ENERGY_TAX_WORDS = ['energiesteuer', 'stromsteuer', 'erdgassteuer'];

    /**
     * v3.1.0 (H4) — Stufen nach CO2KostAufG (Anlage zu §§ 5–7): Obergrenze (exklusiv) in kg CO₂ je m² Wohnfläche und Jahr
     * → Anteil des Vermieters in %. Co2CostService::CO2KOSTAUFG_STAGES ist Alias auf `value`.
     */
    public const CO2_SPLIT_STAGES = [
        ['valid_from' => null, 'valid_to' => null, 'value' => [
            [12.0, 0], [17.0, 10], [22.0, 20], [27.0, 30], [32.0, 40],
            [37.0, 50], [42.0, 60], [47.0, 70], [52.0, 80], [INF, 95],
        ], 'source' => 'de.co2kostaufg.anlage'],
    ];

    /**
     * v3.1.0 (H4, MKT-15) — Kürzungen des Vermieteranteils bei der Etagenheizung (Co2SplitService): eigene Geräte wie ein
     * Gasherd −5 % (§ 6 Abs. 3 CO2KostAufG), öffentlich-rechtliche Vorgaben halbieren den Anteil bzw. heben ihn auf (§ 9).
     * Faktoren auf den Anteil; am Mietverhältnis eingetragen (`co2_own_appliances`, `co2_restriction`).
     */
    public const CO2_SPLIT_REDUCTIONS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['own_appliances' => 0.95, 'restriction_one' => 0.5, 'restriction_both' => 0.0],
         'source' => 'de.co2kostaufg.6.3', 'also' => ['de.co2kostaufg.9']],
    ];

    /**
     * v3.1.0 (H5) — Etagenheizung: Den Vermieteranteil der CO₂-Kosten fordert der Mieter „innerhalb von zwölf Monaten“ ab
     * der Abrechnung des Lieferanten ein (§ 6 Abs. 2 CO2KostAufG, Wortlaut abgerufen 2026-12-10). Gerechnet wie bisher:
     * Rechnungsdatum + 12 Monate (PHP, ohne Klemmen am Monatsende; gleich „+ 1 Jahr“). Es gilt die Zeile am Rechnungsdatum.
     */
    public const CO2_CLAIM_MONTHS = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 12, 'source' => 'de.co2kostaufg.6.2'],
    ];

    /**
     * v3.1.0 (H6, B7/MKT-12) — Großhandelspreise Strom: Gebotszone und Quelle des Abrufs (Bundesnetzagentur, SMARD,
     * Filter 4169 „Großhandelspreis“, Region DE; Namensnennung „Bundesnetzagentur | SMARD.de“, CC BY 4.0). Die Zone gilt
     * bis F1041/F1042 in jedem Land (Inventar Nr. 41).
     */
    public const MARKET_PRICES = [
        // v3.15.0 (B4) — `quarter_hour_from`: erster Tag mit Day-Ahead-Preisen je Viertelstunde in DE-LU. Davor handelte die
        // Auktion Stunden; die SMARD-Reihe je Viertelstunde trägt dort den Stundenpreis in allen vier Viertelstunden
        // (an der Quelle geprüft am 15.12.2026: Woche ab 29.09.2025, 48 Stunden vor dem 01.10. mit je einem Wert, die
        // 120 Stunden danach mit je eigenen Werten).
        // v3.15.0 (b4c, #88) — `energy_charts_bzn`: Gebotszone der Ausweichquelle Energy-Charts (api.energy-charts.info, `/price`).
        // Lizenz an der Quelle geprüft am 15.12.2026 (Lead): für DE-LU CC BY 4.0, Herkunft Bundesnetzagentur | SMARD.de, Nennung
        // von Energy-Charts.info verlangt. Nur diese Zone: Für andere ist die Lizenz nicht belegt. Dieselben Daten wie SMARD, also
        // Schutz gegen einen Ausfall des Abrufs, keine zweite Messung.
        ['valid_from' => null, 'valid_to' => null, 'value' => ['area' => 'DE-LU', 'smard_filter' => '4169', 'smard_region' => 'DE',
            'quarter_hour_from' => '2025-10-01', 'energy_charts_bzn' => 'DE-LU'], 'source' => 'de.smard'],
    ];

    /**
     * v3.15.0 (Inventar Nr. 47) — Hinweis auf negative Börsenpreise für PV-Anlagen, die seit dem 25.02.2025 in Betrieb
     * sind (§ 51 EEG in der seitdem geltenden Fassung). Es gilt die Zeile am Tag der Inbetriebnahme.
     */
    public const NEGATIVE_PRICE_RULE = [
        ['valid_from' => '2025-02-25', 'valid_to' => null, 'value' => true, 'source' => 'de.eeg.51'],
    ];

    /**
     * v3.15.0 (E72) — EEG 2027: „Gesetz für einen planbaren, kosteneffizienten, netzverträglichen und marktorientierten
     * Ausbau der erneuerbaren Energien im Stromsektor“ vom 21.12.2026, **BGBl. 2026 I Nr. 426, ausgegeben 23.12.2026**
     * (Regelungstext abgerufen 2026-12-23). Art. 9: „Dieses Gesetz tritt vorbehaltlich des Satzes 2 am 1. Januar 2027 in
     * Kraft.“ § 100 Abs. 1: Für Anlagen, „die vor dem 1. Januar 2027 in Betrieb genommen worden sind“, gilt das EEG „in der
     * am 31. Dezember 2026 geltenden Fassung“; die Tabellen unten gelten darum nach dem Tag der Inbetriebnahme ab 2027.
     *
     *   stage                  `promulgated` (verkündet); vorher (Paket eeg, BT-Drs. 21/9691) `adopted`
     *   promulgated_on         Tag der Verkündung (Ausgabe des BGBl); null hieß „angekündigt“ (DeRules::feedInCapOf)
     *   in_force_from          Inkrafttreten (Art. 9)
     *   state_aid_approved_on  § 104 Abs. 1: „Die Bestimmungen des Teils 3 sowie der §§ 85a, 100 Absatz 6, 9 und 11, des § 102
     *                          und der Anlagen 1 bis 4 dürfen, soweit sie Strom aus Anlagen betreffen, für den nach diesem
     *                          Gesetz nach dem 31. Dezember 2026 ein Anspruch begründet wird, erst nach der
     *                          beihilferechtlichen Genehmigung durch die Europäische Kommission und nur nach Maßgabe dieser
     *                          Genehmigung angewandt werden.“ Abs. 2: Bekanntmachung des BMWE im Bundesanzeiger. Der Schalter
     *                          ist der Tag dieser Bekanntmachung; null, solange sie fehlt. Er betrifft nur die Zahlungen
     *                          (Teil 3: § 21, §§ 48, 49, 51, 53), nie die Grenze der Einspeisung (§ 9 steht in Teil 2).
     *   state_aid_source       Quelle des Vorbehalts (§ 104), genannt am Hinweis `eeg2027_state_aid`
     *   changes               Codes der Änderungen für neue Anlagen (Text in Doku und Oberfläche): feed_in_cap,
     *                          feed_in_rate, negative_prices_intraday
     */
    public const EEG_2027 = [
        'stage'                 => 'promulgated',
        'promulgated_on'        => '2026-12-23',
        'in_force_from'         => '2027-01-01',
        'state_aid_approved_on' => null,
        'state_aid_source'      => 'de.eeg.104',
        'changes'               => ['feed_in_cap', 'feed_in_rate', 'negative_prices_intraday'],
        'source'                => 'de.eeg.2027',
    ];

    /**
     * v3.15.0 (E72, eeg2) — Grenze der Einspeisung neuer Solaranlagen am Verknüpfungspunkt, nach dem Tag der Inbetriebnahme
     * (§ 9 EEG 2027, Nr. 426 Art. 1 Nr. 12). § 9 Abs. 2 Satz 1: „Bis zum Einbau von intelligenten Messsystemen und
     * Steuerungseinrichtungen … und bis zur erstmaligen erfolgreichen Testung … müssen … 3. Betreiber von Anlagen …, die jeweils
     * eine installierte Leistung von weniger als 20 Kilowatt haben und den in das Netz eingespeisten Strom nicht direkt
     * vermarkten, am Verknüpfungspunkt mit dem Netz die Wirkleistungseinspeisung auf folgenden Anteil der installierten Leistung
     * … begrenzen: a) Solaranlagen des zweiten Segments auf maximal 50 Prozent“. Abs. 2b: „… Solaranlagen des zweiten Segments
     * mit einer installierten Leistung ab 20 Kilowatt und von weniger als 100 Kilowatt … dauerhaft und unabhängig vom Einbau
     * eines intelligentem Messsystems und der Veräußerungsform auf maximal 50 Prozent“. Ab 100 kW (Abs. 2 Satz 1 Nr. 1) keine
     * Grenze als Anteil, nur Fernsteuerung. „Solaranlage des zweiten Segments“ (§ 3 Nr. 41b): „jede Solaranlage auf, an oder in
     * einem Gebäude oder einer Lärmschutzwand“ (die neue PV der Werkstatt). Ausnahme (Abs. 2 letzter Satz): Satz 1 Nr. 3 „ist
     * nicht anzuwenden auf Steckersolargeräte“ bis 2 kW und 800 VA hinter der Entnahmestelle (Grenzen: DeWorkshop::PLUG_IN_LIMITS).
     *   share            Anteil der installierten Leistung
     *   always_from_kw   ab dieser Leistung gilt die Grenze immer (Abs. 2b), darunter nur bis zum Smart Meter (Abs. 2 Nr. 3)
     *   always_below_kw  bis unter diese Leistung reicht Abs. 2b; ab ihr keine Grenze als Anteil (Abs. 2 Nr. 1)
     */
    public const FEED_IN_CAP = [
        ['valid_from' => '2027-01-01', 'valid_to' => null, 'value' => ['share' => 0.5, 'always_from_kw' => 20.0, 'always_below_kw' => 100.0],
         'source' => 'de.eeg.9.2'],
    ];

    /**
     * v3.15.0 (E72, eeg2) — anzulegender Wert neuer Solaranlagen unter 20 kW auf, an oder in einem Gebäude oder einer
     * Lärmschutzwand in ct/kWh, nach dem Tag der Inbetriebnahme (Zeile) und dem Jahr der Zahlung (`years`: von, bis, ct; null
     * offen). § 48 Abs. 2 EEG 2027 (Nr. 426 Art. 1 Nr. 80): „Für Strom aus Solaranlagen mit einer installierten Leistung von
     * weniger als 20 Kilowatt, die ausschließlich auf, an oder in einem Gebäude oder einer Lärmschutzwand angebracht und
     * 1. vor dem 1. Januar 2029 in Betrieb genommen worden sind, beträgt der anzulegende Wert a) in den Jahren 2027 und 2028
     * jeweils 8 Cent pro Kilowattstunde, b) im Jahr 2029 7,5 Cent pro Kilowattstunde und c) danach 7,4 Cent pro Kilowattstunde
     * und 2. nach dem 31. Dezember 2028 und vor dem 1. Januar 2030 in Betrieb genommen worden sind, beträgt der anzulegende Wert
     * a) im Jahr 2029 7 Cent pro Kilowattstunde und b) danach 6,9 Cent pro Kilowattstunde und 3. nach dem 31. Dezember 2029 in
     * Betrieb genommen worden sind, beträgt der anzulegende Wert 6,4 Cent pro Kilowattstunde.“ Ausgezahlt wird der Wert nach
     * § 49 (NEW_PV_DEGRESSION) minus § 53 Abs. 2 (NEW_PV_DEDUCTION_CT), und nur mit Anspruch nach § 21 (FEED_IN_TARIFF).
     */
    public const NEW_PV_VALUE_CT = [
        ['valid_from' => '2027-01-01', 'valid_to' => '2028-12-31', 'value' => ['kw_below' => 20.0,
         'years' => [[null, 2028, 8.0], [2029, 2029, 7.5], [2030, null, 7.4]]], 'source' => 'de.eeg.48.2'],
        ['valid_from' => '2029-01-01', 'valid_to' => '2029-12-31', 'value' => ['kw_below' => 20.0,
         'years' => [[null, 2029, 7.0], [2030, null, 6.9]]], 'source' => 'de.eeg.48.2'],
        ['valid_from' => '2030-01-01', 'valid_to' => null, 'value' => ['kw_below' => 20.0,
         'years' => [[null, null, 6.4]]], 'source' => 'de.eeg.48.2'],
    ];

    /**
     * v3.15.0 (E72, eeg2) — Absenkung der Werte des § 48 Abs. 1 und 2 nach dem Tag der Inbetriebnahme. § 49 Satz 1 EEG 2027
     * (Nr. 426 Art. 1 Nr. 82): „Der anzulegende Wert nach § 48 Absatz 1 und 2 verringert sich ab dem 1. August 2027 … und sodann
     * jeweils alle sechs Monate für die nach diesem Zeitpunkt in Betrieb genommenen Anlagen um 1 Prozent gegenüber den in dem
     * jeweils vorangegangenen Zeitraum geltenden anzulegenden Werten und werden auf zwei Stellen nach dem Komma gerundet.“
     * Satz 2 (unverändert): „Für die Berechnung der Höhe der anzulegenden Werte aufgrund einer erneuten Anpassung nach Satz 1
     * sind die ungerundeten Werte zugrunde zu legen.“ Gerechnet (L-EEG2-1 F3 A): jede Zeile von NEW_PV_VALUE_CT ab dem
     * 01.08.2027, je Stichtag bis zur Inbetriebnahme × (1 − pct/100), ungerundet verkettet, am Ende auf `decimals` Stellen
     * (DeRules::degressionSteps). Maßgeblich ist die Veröffentlichung der Bundesnetzagentur je Zeitraum (Prüftag in META).
     */
    public const NEW_PV_DEGRESSION = [
        ['valid_from' => '2027-08-01', 'valid_to' => null, 'value' => ['pct' => 1.0, 'months' => 6, 'decimals' => 2], 'source' => 'de.eeg.49'],
    ];

    /**
     * v3.15.0 (E72, eeg2) — Abzug vom anzulegenden Wert bei der Einspeisevergütung in ct/kWh, nach dem Jahr der Zahlung.
     * § 53 Abs. 2 EEG 2027 (Nr. 426 Art. 1 Nr. 89): „Abweichend von Absatz 1 ist für Strom aus Solaranlagen mit einer
     * installierten Leistung von weniger als 20 Kilowatt, die ausschließlich auf, an oder in einem Gebäude oder einer
     * Lärmschutzwand angebracht sind, vom anzulegenden Wert abzuziehen 1. im Jahr 2027 und 2028 1 Cent pro Kilowattstunde,
     * 2. im Jahr 2029 0,5 Cent pro Kilowattstunde und 3. danach 0,4 Cent pro Kilowattstunde.“
     */
    public const NEW_PV_DEDUCTION_CT = [
        ['valid_from' => '2027-01-01', 'valid_to' => '2028-12-31', 'value' => 1.0, 'source' => 'de.eeg.53.2'],
        ['valid_from' => '2029-01-01', 'valid_to' => '2029-12-31', 'value' => 0.5, 'source' => 'de.eeg.53.2'],
        ['valid_from' => '2030-01-01', 'valid_to' => null, 'value' => 0.4, 'source' => 'de.eeg.53.2'],
    ];

    /**
     * v3.15.0 (E72, eeg2) — wer die feste Einspeisevergütung bekommt, nach dem Tag der Inbetriebnahme. § 21 Abs. 1 Satz 1
     * EEG 2027 (Nr. 426 Art. 1 Nr. 20): „1. Strom aus Anlagen mit einer installierten Leistung von weniger als 20 Kilowatt, die
     * vor dem 1. Januar 2031 in Betrieb genommen worden sind, in der Variante der Einspeisevergütung, … 3. Strom aus a) Anlagen
     * mit einer installierten Leistung von weniger als 20 Kilowatt, die nach dem 31. Dezember 2030 in Betrieb genommen worden
     * sind, b) Anlagen mit einer installierten Leistung ab 20 Kilowatt und von weniger als 50 Kilowatt … in der Variante der
     * Marktwertdurchleitung.“ Satz 2: Nr. 1 „ist nicht anzuwenden auf Steckersolargeräte“ bis 2 kW und 800 VA. Ohne Zeile
     * (Inbetriebnahme ab 2031) oder ab `kw_below`: Weitergabe des Marktwerts, eine Zahl nennt die App nicht (E72).
     */
    public const FEED_IN_TARIFF = [
        ['valid_from' => '2027-01-01', 'valid_to' => '2030-12-31', 'value' => ['kw_below' => 20.0], 'source' => 'de.eeg.21.1'],
    ];

    /**
     * v3.15.0 (#128, L-SK1) — Zahltag der Abschläge auf die Einspeisevergütung. § 26 Abs. 1 Satz 1 EEG (Wortlaut abgerufen
     * 2026-12-23): „Auf die zu erwartenden Zahlungen nach § 19 Absatz 1 sind monatlich jeweils zum 15. Kalendertag für den
     * Vormonat Abschläge in angemessenem Umfang zu leisten.“ Der Abschlag für einen Monat ist also am 15. des Folgemonats
     * gezahlt (`day` 15, `months_after` 1); es gilt die Zeile am Ersten des Monats, für den gezahlt wird. Gerechnet in
     * DeRules::feedInAdvancePaidOn: „Bereits ausgezahlt“ und der Saldo bis heute der Einspeisung zählen einen Abschlag erst ab
     * diesem Tag. Die Endabrechnung rechnet weiter alle Abschläge für die Monate des Kalenderjahres.
     */
    public const FEED_IN_ADVANCE_PAY_DAY = [
        ['valid_from' => null, 'valid_to' => null, 'value' => ['day' => 15, 'months_after' => 1], 'source' => 'de.eeg.26.1'],
    ];

    /**
     * v3.15.0 (st27, E102) — Stromsteuer, Regelsatz in €/MWh. § 3 StromStG: „Die Steuer beträgt 20,50 Euro für eine
     * Megawattstunde.“ Für 2027 befristet: „§ 3 ist mit der Maßgabe anzuwenden, dass die Steuer vom 1. Januar 2027 bis zum
     * 31. Dezember 2027 1,00 Euro für eine Megawattstunde beträgt.“ (§ 16 Abs. 2 StromStG, eingefügt durch Art. 15 des
     * Haushaltsbegleitgesetzes 2027 vom 21.12.2026, BGBl. 2026 I Nr. 393, verkündet am 21.12.2026, in Kraft am 01.01.2027
     * nach Art. 18 Abs. 1; beide Wortlaute abgerufen 2026-12-23). Ab 2028 gilt wieder § 3, solange kein Gesetz verlängert.
     * Die App rechnet nicht mit dem Satz (Preise brutto am Vertrag): Er sagt nur, an welchem Tag sich der Preis eines
     * Stromvertrags ändert (DeRules::taxChanges, NewYearPrice, Stand am Preiswechsel). Nur Strom; begünstigte Sätze und
     * Entlastungen (§§ 9 ff. StromStG) kennt die App nicht.
     */
    public const ELECTRICITY_TAX = [
        ['valid_from' => null, 'valid_to' => '2026-12-31', 'utilities' => ['strom'], 'value' => 20.5, 'source' => 'de.stromstg.3'],
        ['valid_from' => '2027-01-01', 'valid_to' => '2027-12-31', 'utilities' => ['strom'], 'value' => 1.0, 'source' => 'de.stromstg.16.2'],
        ['valid_from' => '2028-01-01', 'valid_to' => null, 'utilities' => ['strom'], 'value' => 20.5, 'source' => 'de.stromstg.3'],
    ];

    /**
     * v3.15.0 (st27) — Pflicht der Lieferanten, die Stromsteuer von 2027 einzurechnen, auch bei einer Preisgarantie:
     * „Stromlieferanten sind verpflichtet, in Stromrechnungen, die den Zeitraum vom 1. Januar 2027 bis einschließlich
     * 31. Dezember 2027 ganz oder teilweise umfassen, für diesen Zeitraum die Stromsteuer in der für das Jahr 2027 geltenden
     * Höhe gemäß § 16 Absatz 2 des Stromsteuergesetzes in ihrer Preiskalkulation im Rahmen der Verbrauchsabrechnung zu
     * berücksichtigen.“ (§ 118 Abs. 55 Satz 1 EnWG, eingefügt durch Art. 17 desselben Gesetzes, Wortlaut abgerufen
     * 2026-12-23). Für die Rückkehr 2028 gibt es keine solche Vorschrift: Dort entscheidet der Vertrag.
     */
    public const ELECTRICITY_TAX_PASS_ON = [
        ['valid_from' => '2027-01-01', 'valid_to' => '2027-12-31', 'utilities' => ['strom'], 'value' => true, 'source' => 'de.enwg.118.55'],
    ];

    /**
     * v3.15.0 (B3, E54) — § 14a EnWG: Netzentgelte für steuerbare Verbrauchseinrichtungen nach der Festlegung der
     * Bundesnetzagentur BK8-22/010-A vom 23.11.2023, in Kraft am 01.01.2024 (Tenor 7; Wortlaut abgerufen 2026-12-15):
     *   flat_eur       Modul 1: „Die jährliche Reduzierung beträgt 80,00 Euro (brutto), zuzüglich einer
     *                  netzbetreiberindividuellen Stabilitätsprämie.“ (Tenor 1.a)
     *   ref_kwh        Modul 1: Stabilitätsprämie = Arbeitspreis für die Entnahme ohne Leistungsmessung in der
     *   stability      Niederspannung (brutto in ct/kWh) × „Jahresverbrauch einer durchschnittlichen steuerbaren
     *                  Verbrauchseinrichtung von 3.750 kWh/a“ × „Stabilitätsfaktor von 0,2“ (Tenor 1.b)
     *   module2_share  Modul 2: „Der reduzierte Arbeitspreis entspricht 40% des Arbeitspreises für die Entnahme ohne
     *                  Leistungsmessung des Netzbetreibers in der Niederspannung.“ (Tenor 2.b); nur bei separater Messung
     *                  an einer separaten Marktlokation (Tenor 2.a), dort kein Grundpreis (Tenor 2.d), nicht zusammen mit
     *                  Modul 1 (Rn. 110)
     * Modul 1 darf das Netzentgelt einer Marktlokation nicht unter 0,00 € senken (Tenor 1.c). Modul 3 (zeitvariabel, nur
     * zusätzlich zu Modul 1, abgerechnet ab 01.04.2025, Tenor 3) steht am Vertrag (`grid_tou`), nicht hier. Ein neuer
     * Beschluss (etwa die angekündigte Netzentgeltsystematik ab 2029) ist eine neue Zeile. Gerechnet in
     * DeRules::gridModules (Karte „§ 14a: Modul 1 oder 2?“, Para14aService).
     */
    public const PARA14A_MODULES = [
        ['valid_from' => '2024-01-01', 'valid_to' => null,
         'value' => ['flat_eur' => 80.0, 'ref_kwh' => 3750.0, 'stability' => 0.2, 'module2_share' => 0.4], 'source' => 'de.bnetza.bk8_22_010a'],
    ];

    /**
     * v3.15.0 (B3, E54) — Umlagen nach dem EnFG in ct/kWh netto für nicht privilegierte Letztverbräuche, je Jahr, wie die
     * Übertragungsnetzbetreiber sie veröffentlichen (netztransparenz.de, abgerufen 2026-12-15): KWKG-Umlage 2026
     * „0,446 ct/kWh“ (veröffentlicht 24.10.2025), 2027 „0,451 ct/kWh“ (26.10.2026); Offshore-Netzumlage 2026
     * „0,941 ct/kWh“, 2027 „1,143 ct/kWh“ (26.10.2026). „Umlagen“ sind genau diese beiden (§ 2 Nr. 17 EnFG); der Aufschlag für
     * besondere Netznutzung gehört nicht dazu. Für eine Wärmepumpe mit eigenem Zählpunkt „verringert sich [der Anspruch
     * auf Zahlung der Umlagen] auf null“ (§ 22 Abs. 1 EnFG). Ein Jahr fehlt hier, bis die Werte veröffentlicht sind
     * (jeweils Ende Oktober); dann gilt das letzte Jahr als Annahme (DeRules::enfgLevies, `assumed`).
     */
    public const ENFG_KWKG_CT = [2026 => 0.446, 2027 => 0.451];

    /** v3.15.0 (B3, E54) — Offshore-Netzumlage in ct/kWh netto je Jahr; Quelle und Fortschreibung wie ENFG_KWKG_CT. */
    public const ENFG_OFFSHORE_CT = [2026 => 0.941, 2027 => 1.143];

    /** v2.10.0 — Erdgas Brennwert → Heizwert (BAFA-Infoblatt CO₂-Faktoren v3.4, Tabelle 3). BenchmarkService::GAS_HS_TO_HI ist Alias. */
    public const GAS_HS_TO_HI = [
        ['valid_from' => null, 'valid_to' => null, 'value' => 0.906, 'source' => 'de.bafa.co2_factors'],
    ];

    /**
     * v3.5.0 — Regeln der energieausweis-nahen Kennzahl je Rechtsstand des Verbrauchsausweises (BenchmarkService::CERT_RULES
     * ist Alias; Begründung und Näherungen dort). Datiert mit `from` wie die Messentgelt-Tabellen (die Regel des
     * Rechentags gilt):
     *   geg2024    § 82 GEG in der bis 31.12.2026 geltenden Fassung: Heizwert, Warmwasser-Zuschlag 20 kWh/(m²·a), 36 Monate
     *   gmodg2027  § 82 GModG n. F. (BGBl. 2026 I Nr. 226, in Kraft am 01.01.2027): Brennwert, 16 kWh/(m²·a), 24 Monate
     */
    public const EFFICIENCY_CERT_RULES = [
        'geg2024'   => ['from' => null,         'fuel_basis' => 'hi', 'dhw' => 20.0,                'months' => 36],
        'gmodg2027' => ['from' => '2027-01-01', 'fuel_basis' => 'hs', 'dhw' => 16.0,                'months' => 24],
    ];

    /**
     * v1.3.0 — Effizienzklassen kWh/m²·a (Heizenergie kombiniert) = GModG (bis Juli 2026 GEG) Anlage 10
     * „Energieeffizienzklassen von Wohngebäuden“, Endenergie, „bis“ einschließlich; alles darüber = H. v3.5.0 geprüft:
     * BGBl. 2026 I Nr. 226, Art. 2 Nr. 54 ändert ab 01.01.2027 nur Überschrift und Spaltenkopf, die Grenzen bleiben
     * (Begründung, BT-Drs. 21/6278, S. 122). Voreinstellung `efficiency_class_thresholds` (SettingsService::DEFAULTS).
     */
    public const EFFICIENCY_CLASS_THRESHOLDS = [
        'A+' =>  30,
        'A'  =>  50,
        'B'  =>  75,
        'C'  => 100,
        'D'  => 130,
        'E'  => 160,
        'F'  => 200,
        'G'  => 250,
    ];

    /**
     * v2.10.0 (Review CALC-19) — Voreinstellungen der CO₂-Bilanz in g je kWh (SettingsService::DEFAULTS `co2_<art>`):
     *   gas         BAFA-Infoblatt CO₂-Faktoren v3.4 (2026) nennt 201 g/kWh bezogen auf den Heizwert; die App zählt Gas
     *               nach Brennwert (z × Hs) → × 0,906 (GAS_HS_TO_HI) = 182 g/kWh
     *   heizoel     266 g/kWh (BAFA v3.4, Heizwert — passt, weil die App Heizöl mit dem Heizwert rechnet)
     *   pellets     36 g/kWh (BAFA v3.4, CO₂-Äquivalente inkl. Vorkette; vorher 26)
     *   fernwaerme  BAFA-Pauschale 280 g/kWh (vorher 180) — der Wert des eigenen Netzes steht beim Versorger
     * Bestandsinstallationen behalten ihre bisherigen Werte (SettingsService::LEGACY_DEFAULTS, Migration 1.6.0). Gelten bis
     * F1042 als Voreinstellung in jedem Land (Entscheidung P2-F5 a).
     */
    public const CO2_FACTORS_G_PER_KWH = ['gas' => 182.0, 'heizoel' => 266.0, 'pellets' => 36.0, 'fernwaerme' => 280.0];

    /** CO₂ je kWh Strom für Jahre vor dem ersten Eintrag in CO2_STROM_G_PER_KWH (Einstellung `co2_strom`, Profil DE). */
    public const CO2_STROM_BEFORE_G_PER_KWH = 380.0;

    /** v2.10.0 — Wasser je Person und Tag in Litern, BDEW 2024 (vorher 127); Einstellung `wasser_personen_referenz`. */
    public const WATER_LITRES_PER_PERSON_DAY = 122.0;

    /**
     * v3.1.0 (H3, CALC-28) — Temperatur des Warmwassers in °C für den Rechenwert nach HeizkostenV § 9 Abs. 2
     * (Q = 2,5 · V · (t_w − 10)); die Verordnung nennt „die gemessene oder geschätzte mittlere Temperatur“ (Wortlaut
     * abgerufen 2026-12-10), 60 °C ist die Schätzung der App. Einstellung `warmwasser_temp_c` (int).
     */
    public const DHW_TEMP_C = 60;

    /**
     * v3.15.0 (W1, Haushaltsrechnung) — gemessene Jahresarbeitszahlen von Wärmepumpen in bestehenden Häusern, Feldtest
     * des Fraunhofer ISE „WP-QS im Bestand“ (Projektseite, abgerufen 2026-12-10): „49 Außenluft-Wärmepumpen
     * Jahresarbeitszahlen (JAZ) von 2,6 bis 4,9 … bei einem Mittelwert von 3,4“, Hauptauswerteperiode 2024. Nur diese
     * vier Angaben; die Seite nennt keine Systemgrenze. Ein Vergleichswert neben der Eingabe, keine Vorgabe: Ohne
     * Eingabe rechnet die Werkstatt mit ihrem Beispielwert (ScenarioDelivery::ASSUMED).
     */
    public const HEAT_PUMP_FIELD_JAZ = [
        ['valid_from' => null, 'valid_to' => null,
         'value' => ['kind' => 'air_water', 'systems' => 49, 'min' => 2.6, 'max' => 4.9, 'mean' => 3.4, 'period' => 2024],
         'source' => 'de.ise.wp_qs_bestand'],
    ];

    /**
     * Quellen ohne eigene Regel in Config\Rights::RULES['DE'] (gleiche Form; `cite: false`: Kein Text der App zitiert
     * sie als Norm). Stand und Adresse nur, wo der Code sie nennt.
     * v3.15.0 (C1) — `cite: true` nur mit abgerufenem Wortlaut (Status W, `checked_on`, Adresse): Das ⓘ an einem Länderwert
     * nennt dann die Quelle (DeRules::valueSources); DeDataTest hält das.
     */
    public const SOURCES = [
        'de.uba.co2_strommix' => ['norm' => 'Umweltbundesamt, Emissionsfaktor Strommix (Climate Change 13/2025, Tabelle 2; Veröffentlichung 2026)',
            'url' => null, 'checked_on' => null, 'status' => null, 'cite' => false],
        // v3.15.0 (C1) — Wortlaut abgerufen 2026-12-15 (§ 10 Abs. 2 BEHG: Festpreise 2021–2025, Korridor 55 bis 65 € für 2026
        // und 2027; § 4 Abs. 1 Nr. 1, 2 CO2KostAufG: Festpreis bis 2025, 2026 Mittelwert des Korridors). Das ⓘ an der
        // CO₂-Karte nennt die Quelle (`cite: true`, DeRules::valueSources).
        'de.behg.co2_price' => ['norm' => '§ 10 BEHG, § 4 CO2KostAufG', 'url' => 'https://www.gesetze-im-internet.de/co2kostaufg/__4.html',
            'checked_on' => '2026-12-15', 'status' => 'W', 'cite' => true],
        'de.bmf.ev_flat_rate' => ['norm' => 'BMF-Schreiben vom 11.11.2025, Rn. 30, und vom 21.07.2026, Rn. 20; Destatis-Tabelle 61243-0001',
            'url' => null, 'checked_on' => null, 'status' => null, 'cite' => false],
        // v3.15.0 (F1045) — Normtext kostenpflichtig und ungelesen: Auszug des Herausgebers (DVGW-Information vom
        // 02.11.2020) und Merkblätter von Netzbetreibern, daher Status S (Sekundärquelle)
        'de.dvgw.g685' => ['norm' => 'DVGW-Arbeitsblatt G 685 (Gasabrechnung), Teil 4: Mengenaufteilung nach modifizierten Gradtagzahlen',
            'url' => 'https://www.dvgw.de/medien/dvgw/gas/infrastruktur/neue-g_685.pdf', 'checked_on' => '2026-12-09', 'status' => 'S', 'cite' => false],
        'de.gvv.12.2' => ['norm' => '§ 12 Abs. 2 GasGVV und StromGVV, § 24 Abs. 3 AVBFernwärmeV, § 24 Abs. 2 AVBWasserV',
            'url' => 'https://www.gesetze-im-internet.de/gasgvv/__12.html', 'checked_on' => '2026-12-09', 'status' => 'W', 'cite' => false],
        // v3.15.0 (N1027, Welle 2) — Wortlaut auf gesetze-im-internet.de abgerufen am 2026-12-09
        'de.bgb.556.3.s2' => ['norm' => '§ 556 Abs. 3 Satz 2 BGB', 'url' => 'https://www.gesetze-im-internet.de/bgb/__556.html',
            'checked_on' => '2026-12-09', 'status' => 'W', 'cite' => false],
        'de.bgb.556.3.s5' => ['norm' => '§ 556 Abs. 3 Satz 5 BGB', 'url' => 'https://www.gesetze-im-internet.de/bgb/__556.html',
            'checked_on' => '2026-12-09', 'status' => 'W', 'cite' => false],
        // v3.15.0 (N1027, Welle 3) — Norm und Stand aus den Kommentaren des Codes; Wortlaut abgerufen nur, wo `checked_on` steht
        'de.ebev2030' => ['norm' => 'Emissionsberichterstattungsverordnung 2030 (EBeV 2030), Anlage 2 Teil 4', 'url' => null,
            'checked_on' => null, 'status' => null, 'cite' => false],
        // v3.15.0 (C1) — Wortlaut abgerufen 2026-12-15 („19 Prozent der Bemessungsgrundlage“), zitiert im ⓘ
        'de.ustg.12.1' => ['norm' => '§ 12 Abs. 1 UStG', 'url' => 'https://www.gesetze-im-internet.de/ustg_1980/__12.html',
            'checked_on' => '2026-12-15', 'status' => 'W', 'cite' => true],
        'de.ustg.28.5' => ['norm' => '§ 28 Abs. 5 UStG', 'url' => null, 'checked_on' => null, 'status' => null, 'cite' => false],
        'de.ustg.12' => ['norm' => '§ 12 Abs. 1 bis 3, § 28 Abs. 1, 2, 5 UStG', 'url' => null, 'checked_on' => null, 'status' => null, 'cite' => false],
        'de.co2kostaufg.3.3' => ['norm' => '§ 3 Abs. 3 CO2KostAufG', 'url' => null, 'checked_on' => null, 'status' => null, 'cite' => false],
        // v3.15.0 (C1) — Wortlaut abgerufen 2026-12-15: zehn Stufen ab 12 kg CO₂ je m² und Jahr in Schritten von 5 kg,
        // Anteil des Vermieters 0 bis 80 %, ab 52 kg 95 % (gleich CO2_SPLIT_STAGES), zitiert im ⓘ
        'de.co2kostaufg.anlage' => ['norm' => 'Anlage zu §§ 5 bis 7 CO2KostAufG (Stufenmodell)',
            'url' => 'https://www.gesetze-im-internet.de/co2kostaufg/anlage.html', 'checked_on' => '2026-12-15', 'status' => 'W', 'cite' => true],
        'de.co2kostaufg.6.2' => ['norm' => '§ 6 Abs. 2 CO2KostAufG', 'url' => 'https://www.gesetze-im-internet.de/co2kostaufg/__6.html',
            'checked_on' => '2026-12-10', 'status' => 'W', 'cite' => false],
        'de.co2kostaufg.6.3' => ['norm' => '§ 6 Abs. 3 CO2KostAufG', 'url' => 'https://www.gesetze-im-internet.de/co2kostaufg/__6.html',
            'checked_on' => '2026-12-10', 'status' => 'W', 'cite' => false],
        'de.co2kostaufg.9' => ['norm' => '§ 9 CO2KostAufG', 'url' => null, 'checked_on' => null, 'status' => null, 'cite' => false],
        'de.energiestg' => ['norm' => 'Energiesteuergesetz, Stromsteuergesetz (Namen der Steuern auf der Rechnung)', 'url' => null,
            'checked_on' => null, 'status' => null, 'cite' => false],
        'de.smard' => ['norm' => 'Bundesnetzagentur, SMARD.de, Großhandelspreise Day-Ahead (Filter 4169), CC BY 4.0; Ausweichquelle Energy-Charts.info (Fraunhofer ISE), Zone DE-LU, dieselben Daten', 'url' => null,
            'checked_on' => null, 'status' => null, 'cite' => false],
        // v3.15.0 (E72, eeg2) — Wortlaut abgerufen 2026-12-23: § 51 Abs. 1 heute „Für Zeiträume, in denen der Spotmarktpreis
        // negativ ist, verringert sich der anzulegende Wert auf null.“; § 51 Abs. 1 Nr. 2 b EEG 2027 (Nr. 426 Art. 1 Nr. 85) für
        // Anlagen mit gesetzlichem Wert, „die nach dem 31. Dezember 2029 in Betrieb genommen werden“, auch bei negativem
        // Intraday-Referenzpreis. Abs. 2 Nr. 1 (unter 100 kW in der Netzbetreiberabnahme bis zum Ablauf des Jahres mit
        // intelligentem Messsystem) wirkt für Haushalte wie heute. Nur Text: Die App rechnet ausgefallene Viertelstunden nicht.
        'de.eeg.51' => ['norm' => '§ 51 EEG (Anlagen in Betrieb seit dem 25.02.2025; nach dem EEG 2027, BGBl. 2026 I Nr. 426, bei Inbetriebnahme ab 2030 auch negativer Intraday-Referenzpreis)',
            'url' => 'https://www.gesetze-im-internet.de/eeg_2014/__51.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => false],
        // v3.15.0 (E72, eeg2) — verkündet: Regelungstext BGBl. 2026 I Nr. 426, abgerufen 2026-12-23 (vorher Paket eeg:
        // Beschlussempfehlung BT-Drs. 21/9691, gelesen 10.12.2026). Die Paragraphen unten: Wortlaut je Tabelle oben.
        'de.eeg.2027' => ['norm' => 'EEG 2027, Gesetz vom 21.12.2026, BGBl. 2026 I Nr. 426 (ausgegeben am 23.12.2026, in Kraft am 01.01.2027)',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/426/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => true],
        'de.eeg.9.2' => ['norm' => '§ 9 Abs. 2 Satz 1 Nr. 3 a, Abs. 2b EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 12)',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/426/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => true],
        'de.eeg.21.1' => ['norm' => '§ 21 Abs. 1 Satz 1 Nr. 1 und 3 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 20)',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/426/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => true],
        'de.eeg.48.2' => ['norm' => '§ 48 Abs. 2 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 80)',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/426/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => true],
        // L-EEG2-1 F3: die Kette rechnet die App selbst; maßgeblich ist, was die Bundesnetzagentur je Zeitraum veröffentlicht
        'de.eeg.49' => ['norm' => '§ 49 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 82): berechnet nach § 49 EEG 2027; maßgeblich ist die Veröffentlichung der Bundesnetzagentur',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/426/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => true],
        'de.eeg.53.2' => ['norm' => '§ 53 Abs. 2 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 89)',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/426/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => true],
        'de.eeg.104' => ['norm' => '§ 104 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 123): Zahlungen für Anlagen ab 2027 erst nach der Genehmigung der EU-Kommission',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/426/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => true],
        // v3.15.0 (st27, E102) — Wortlaut abgerufen 2026-12-23: § 3 auf gesetze-im-internet.de, § 16 Abs. 2 StromStG und
        // § 118 Abs. 55 EnWG im verkündeten Regelungstext (recht.bund.de, BGBl. 2026 I Nr. 393). Der Hinweis zum neuen Preis
        // nennt § 118 Abs. 55 EnWG (`cite: true`).
        'de.stromstg.3' => ['norm' => '§ 3 StromStG', 'url' => 'https://www.gesetze-im-internet.de/stromstg/__3.html',
            'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => false],
        'de.stromstg.16.2' => ['norm' => '§ 16 Abs. 2 StromStG (Haushaltsbegleitgesetz 2027, BGBl. 2026 I Nr. 393, Art. 15)',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/393/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => false],
        'de.enwg.118.55' => ['norm' => '§ 118 Abs. 55 EnWG (Haushaltsbegleitgesetz 2027, BGBl. 2026 I Nr. 393, Art. 17)',
            'url' => 'https://www.recht.bund.de/bgbl/1/2026/393/VO.html', 'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => true],
        'de.bafa.co2_factors' => ['norm' => 'BAFA, Infoblatt CO₂-Faktoren v3.4 (2026)', 'url' => null, 'checked_on' => null,
            'status' => null, 'cite' => false],
        'de.geg.82' => ['norm' => '§ 82 GEG in der bis 31.12.2026 geltenden Fassung; § 82 GModG n. F. (BGBl. 2026 I Nr. 226) ab 01.01.2027',
            'url' => null, 'checked_on' => null, 'status' => null, 'cite' => false],
        'de.gmodg.anlage10' => ['norm' => 'GModG (bis Juli 2026 GEG) Anlage 10, Energieeffizienzklassen von Wohngebäuden', 'url' => null,
            'checked_on' => null, 'status' => null, 'cite' => false],
        'de.bdew.water' => ['norm' => 'BDEW, Wasserverbrauch je Einwohner und Tag (2024)', 'url' => null, 'checked_on' => null,
            'status' => null, 'cite' => false],
        'de.heizkostenv.9.2' => ['norm' => '§ 9 Abs. 2 HeizkostenV', 'url' => 'https://www.gesetze-im-internet.de/heizkostenv/__9.html',
            'checked_on' => '2026-12-10', 'status' => 'W', 'cite' => false],
        // v3.15.0 (W4, B-01) — Wortlaut abgerufen 2026-12-10
        'de.co2kostaufg.4' => ['norm' => '§ 4 Abs. 1 Nr. 3, Abs. 2 CO2KostAufG', 'url' => 'https://www.gesetze-im-internet.de/co2kostaufg/__4.html',
            'checked_on' => '2026-12-10', 'status' => 'W', 'cite' => true],   // v3.15.0 (C1) — zitiert im ⓘ (CO₂-Preis noch offen)
        // v3.15.0 (co2) — Meldung der DEHSt vom 11.12.2026, Wortlaut abgerufen 2026-12-21: „Der maßgebliche Zertifikatepreis
        // nach § 4 Absatz 1 Nummer 3 CO2KostAufG beträgt 65,00 Euro.“ Das ⓘ am CO₂-Preis 2027 nennt sie (CO2_PRICE_PUBLISHED).
        'de.dehst.co2kostaufg.2027' => ['norm' => 'DEHSt im Umweltbundesamt, Meldung „Kohlendioxidkostenaufteilungsgesetz: maßgebliche Zertifikatspreise für das Jahr 2027“ vom 11.12.2026',
            'url' => 'https://www.dehst.de/SharedDocs/news/DE/kostenaufteilungsgesetz.html', 'checked_on' => '2026-12-21', 'status' => 'W', 'cite' => true],
        // v3.15.0 (co2) — Wortlaut abgerufen 2026-12-21: Wärmenetz zumindest anteilig aus Anlagen im TEHG, für diesen Anteil der
        // Durchschnittspreis der Versteigerungen im Kalenderjahr vor der Rechnungsstellung (CO2_PRICE_HEAT_ETS1_EUR_T)
        'de.co2kostaufg.3.4' => ['norm' => '§ 3 Abs. 4 Nr. 4 CO2KostAufG', 'url' => 'https://www.gesetze-im-internet.de/co2kostaufg/__3.html',
            'checked_on' => '2026-12-21', 'status' => 'W', 'cite' => true],
        // v3.15.0 (co2) — Themenseite der DEHSt (Stand 11.12.2026), abgerufen 2026-12-21, je Jahr der Rechnungsstellung, z. B.
        // „Dieser durchschnittliche Zertifikatepreis 2026 betrug 80,63 Euro.“ (für Rechnungen im Kalenderjahr 2027)
        'de.dehst.co2kostaufg' => ['norm' => 'DEHSt im Umweltbundesamt, Kohlendioxidkostenaufteilungsgesetz: Zertifikatepreise je Jahr, auch für Wärme aus Anlagen im EU-ETS 1 (Stand 11.12.2026)',
            'url' => 'https://www.dehst.de/DE/Themen/nEHS/Verkauf-Versteigerung/Kohlendioxidkostenaufteilungsgesetz/kohlendioxidkostenaufteilungsgesetz_node.html',
            'checked_on' => '2026-12-21', 'status' => 'W', 'cite' => true],
        // v3.15.0 (W1) — Text der Projektseite abgerufen 2026-12-10
        'de.ise.wp_qs_bestand' => ['norm' => 'Fraunhofer ISE, Forschungsprojekt „WP-QS im Bestand“ (Feldtest, Hauptauswerteperiode 2024)',
            'url' => 'https://www.ise.fraunhofer.de/de/forschungsprojekte/wp-qs-im-bestand.html', 'checked_on' => '2026-12-10', 'status' => 'W',
            'cite' => false],
        // v3.15.0 (B3, E54) — Wortlaut abgerufen 2026-12-15 (Beschluss als PDF über die Verfahrensseite); das ⓘ der Karte
        // „§ 14a: Modul 1 oder 2?“ nennt diese Quellen (`cite: true`, Para14aService::sources)
        'de.bnetza.bk8_22_010a' => ['norm' => 'Bundesnetzagentur, Festlegung BK8-22/010-A vom 23.11.2023 (Netzentgelte für steuerbare Verbrauchseinrichtungen nach § 14a EnWG)',
            'url' => 'https://www.bundesnetzagentur.de/DE/Beschlusskammern/1_GZ/BK8-GZ/2022/2022_4-Steller/BK8-22-0010/BK8-22-0010-A_Festlegung.html',
            'checked_on' => '2026-12-15', 'status' => 'W', 'cite' => true],
        'de.enfg.22' => ['norm' => '§ 22 Abs. 1 EnFG, § 2 Nr. 17 EnFG', 'url' => 'https://www.gesetze-im-internet.de/enfg/__22.html',
            'checked_on' => '2026-12-15', 'status' => 'W', 'cite' => true],
        'de.uenb.kwkg_levy' => ['norm' => 'Übertragungsnetzbetreiber, KWKG-Umlage je Jahr (netztransparenz.de)',
            'url' => 'https://www.netztransparenz.de/de-de/Erneuerbare-Energien-und-Umlagen/KWKG/KWKG-Umlage/KWKG-Umlagen-%C3%9Cbersicht',
            'checked_on' => '2026-12-15', 'status' => 'W', 'cite' => true],
        'de.uenb.offshore_levy' => ['norm' => 'Übertragungsnetzbetreiber, Offshore-Netzumlage je Jahr (netztransparenz.de)',
            'url' => 'https://www.netztransparenz.de/de-de/Erneuerbare-Energien-und-Umlagen/Sonstige-Umlagen/Offshore-Netzumlage/Offshore-Netzumlagen-%C3%9Cbersicht',
            'checked_on' => '2026-12-15', 'status' => 'W', 'cite' => true],
        // v3.15.0 (#128, L-SK1) — Wortlaut abgerufen 2026-12-23 (FEED_IN_ADVANCE_PAY_DAY); die Texte mit dem 15. nennen die Norm
        // selbst, ein ⓘ am Wert gibt es nicht
        'de.eeg.26.1' => ['norm' => '§ 26 Abs. 1 Satz 1 EEG', 'url' => 'https://www.gesetze-im-internet.de/eeg_2014/__26.html',
            'checked_on' => '2026-12-23', 'status' => 'W', 'cite' => false],
    ];

    /** Je Tabelle: Einheit, Quelle, Stand der Prüfung, Fortschreibung (Text aus dem Kommentar), nächste Prüfung. */
    public const META = [
        // v3.15.0 (W4, Entscheidung P2-F4 a) — next_review: ab diesem Tag gilt der Wert als fällig und wird vor einem
        // Release geprüft. Die Termine sind gewählt: CO₂-Preis am letzten Tag der Veröffentlichung
        // (CO2_PRICE_PENDING), Ladestrom-Pauschale am Ende des Septembers, in dem Destatis das Halbjahr veröffentlicht,
        // Strommix einmal im Jahr zur Jahresmitte (der Monat der UBA-Veröffentlichung steht nicht im Code).
        'CO2_STROM_G_PER_KWH' => ['unit' => 'g/kWh', 'source' => 'de.uba.co2_strommix', 'checked_on' => null,
            'update' => 'Veröffentlichung des Umweltbundesamts', 'next_review' => '2027-06-30'],
        // v3.15.0 (co2) — 2027 eingetragen am 2026-12-21; next_review = letzter Tag der Veröffentlichung für 2028 (der
        // 01.01.2028 ist ein Samstag, zehn Werktage Montag bis Freitag davor liegen zwischen dem 17.12. und dem Jahresbeginn)
        'CO2_PRICE_EUR_T' => ['unit' => 'EUR/t', 'source' => 'de.behg.co2_price', 'checked_on' => '2026-12-21',
            'update' => 'jährlich, Umweltbundesamt spätestens zehn Werktage vor Jahresbeginn (CO2KostAufG § 4 Abs. 2)', 'next_review' => '2027-12-17'],
        'EV_FLAT_RATE_CT' => ['unit' => 'ct/kWh', 'source' => 'de.bmf.ev_flat_rate', 'checked_on' => null,
            'update' => 'jährlich, Destatis 1. Halbjahr des Vorjahres (jeweils Ende September)', 'next_review' => '2027-09-30'],
        'CO2_PRICE_PENDING' => ['unit' => 'year', 'source' => 'de.co2kostaufg.4', 'checked_on' => self::SOURCES['de.co2kostaufg.4']['checked_on'],
            'update' => 'Jahr streichen, sobald der Preis in CO2_PRICE_EUR_T steht', 'next_review' => null],
        // v3.15.0 (co2) — die DEHSt nennt den Wert für das nächste Rechnungsjahr mit dem CO₂-Preis (Meldung vom 11.12.2026):
        // dieselbe nächste Prüfung wie CO2_PRICE_EUR_T
        'CO2_PRICE_HEAT_ETS1_EUR_T' => ['unit' => 'EUR/t', 'source' => 'de.co2kostaufg.3.4', 'checked_on' => '2026-12-21',
            'update' => 'jährlich, DEHSt: Durchschnittspreis der Versteigerungen des Vorjahres für Rechnungen im neuen Jahr', 'next_review' => '2027-12-17'],
        'BILL_DEADLINE_DAYS' => ['unit' => 'days', 'source' => 'de.enwg.40c.2', 'checked_on' => '2026-10-13',
            'update' => null, 'next_review' => null],
        'QUANTITY_SPLIT' => ['unit' => 'method', 'source' => 'de.gvv.12.2', 'checked_on' => '2026-12-09',
            'update' => 'neue Fassung von G 685 oder ein belegtes Verfahren der Versorger (Fernwärme)', 'next_review' => null],
        'DEGREE_DAYS' => ['unit' => '°C', 'source' => 'de.dvgw.g685', 'checked_on' => '2026-12-09',
            'update' => 'neue Fassung von G 685', 'next_review' => null],
        // v3.15.0 (N1027, Welle 2) — Stand der Prüfung = Stand der Regel in DeRights::RULES (eine Stelle)
        'ANNOUNCE_SPECIAL_MONTHS' => ['unit' => 'months', 'source' => 'de.enwg.41.5.s1',
            'checked_on' => DeRights::RULES['de.enwg.41.5.s1']['checked_on'], 'update' => null, 'next_review' => null],
        'ANNOUNCE_BASIC_DAYS' => ['unit' => 'days', 'source' => 'de.stromgvv.5.2',
            'checked_on' => DeRights::RULES['de.stromgvv.5.2']['checked_on'], 'update' => null, 'next_review' => null],
        'NOTICE_POSTAL_DAYS' => ['unit' => 'days', 'source' => 'de.vwvfg.41.2',
            'checked_on' => DeRights::RULES['de.vwvfg.41.2']['checked_on'], 'update' => null, 'next_review' => null],
        'NOTICE_MONTHS' => ['unit' => 'months', 'source' => 'de.vwgo.70.1',
            'checked_on' => DeRights::RULES['de.vwgo.70.1']['checked_on'], 'update' => null, 'next_review' => null],
        'BASIC_NOTICE_DAYS' => ['unit' => 'days', 'source' => 'de.stromgvv.20',
            'checked_on' => DeRights::RULES['de.stromgvv.20']['checked_on'], 'update' => null, 'next_review' => null],
        'HEAT_RENEWAL' => ['unit' => 'months', 'source' => 'de.avbfernwaermev.32',
            'checked_on' => DeRights::RULES['de.avbfernwaermev.32']['checked_on'], 'update' => null, 'next_review' => null],
        'METERING_ONE_OFF_EUR' => ['unit' => 'EUR', 'source' => 'de.msbg.35.1',
            'checked_on' => DeRights::RULES['de.msbg.35.1']['checked_on'], 'update' => null, 'next_review' => null],
        'TERM_WARNING' => ['unit' => 'months', 'source' => 'de.bgb.309.9',
            'checked_on' => DeRights::RULES['de.bgb.309.9']['checked_on'], 'update' => null, 'next_review' => null],
        'TENANCY_STATEMENT_MONTHS' => ['unit' => 'months', 'source' => 'de.bgb.556.3.s2',
            'checked_on' => self::SOURCES['de.bgb.556.3.s2']['checked_on'], 'update' => null, 'next_review' => null],
        'TENANCY_OBJECTION_MONTHS' => ['unit' => 'months', 'source' => 'de.bgb.556.3.s5',
            'checked_on' => self::SOURCES['de.bgb.556.3.s5']['checked_on'], 'update' => null, 'next_review' => null],
        // v3.15.0 (N1027, Welle 3)
        'CO2_BEHG_FACTORS' => ['unit' => 'kg/kWh', 'source' => 'de.ebev2030', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'VAT_STANDARD_PCT' => ['unit' => '%', 'source' => 'de.ustg.12.1', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'VAT_REDUCED_ENERGY_PCT' => ['unit' => '%', 'source' => 'de.ustg.28.5', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'VAT_RATES_PCT' => ['unit' => '%', 'source' => 'de.ustg.12', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'ENERGY_TAX_WORDS' => ['unit' => 'words', 'source' => 'de.energiestg', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'CO2_SPLIT_STAGES' => ['unit' => 'kg/(m²·a) → %', 'source' => 'de.co2kostaufg.anlage', 'checked_on' => null, 'update' => null,
            'next_review' => null],
        'CO2_SPLIT_REDUCTIONS' => ['unit' => 'factor', 'source' => 'de.co2kostaufg.6.3',
            'checked_on' => self::SOURCES['de.co2kostaufg.6.3']['checked_on'], 'update' => null, 'next_review' => null],
        'CO2_CLAIM_MONTHS' => ['unit' => 'months', 'source' => 'de.co2kostaufg.6.2',
            'checked_on' => self::SOURCES['de.co2kostaufg.6.2']['checked_on'], 'update' => null, 'next_review' => null],
        'MARKET_PRICES' => ['unit' => 'zone', 'source' => 'de.smard', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'NEGATIVE_PRICE_RULE' => ['unit' => 'date', 'source' => 'de.eeg.51', 'checked_on' => self::SOURCES['de.eeg.51']['checked_on'], 'update' => null, 'next_review' => null],
        // v3.15.0 (E72, eeg2) — verkündet 23.12.2026; nächste Prüfung am Tag des Inkrafttretens, danach der Bundesanzeiger auf die
        // Genehmigung der EU-Kommission (§ 104): mit ihr state_aid_approved_on eintragen
        'EEG_2027' => ['unit' => 'status', 'source' => 'de.eeg.2027', 'checked_on' => self::SOURCES['de.eeg.2027']['checked_on'],
            'update' => 'Bekanntmachung der Genehmigung der EU-Kommission im Bundesanzeiger (§ 104): Tag in state_aid_approved_on', 'next_review' => '2027-01-01'],
        'FEED_IN_CAP' => ['unit' => 'share, kW', 'source' => 'de.eeg.9.2', 'checked_on' => self::SOURCES['de.eeg.9.2']['checked_on'],
            'update' => 'Änderung des EEG (Register Regulatorik): neue Zeile, die alte bekommt ihr valid_to', 'next_review' => null],
        'NEW_PV_VALUE_CT' => ['unit' => 'ct/kWh', 'source' => 'de.eeg.48.2', 'checked_on' => self::SOURCES['de.eeg.48.2']['checked_on'],
            'update' => 'Änderung des EEG (Register Regulatorik)', 'next_review' => null],
        // L-EEG2-1 F3: am Tag vor der ersten Absenkung gegen die Veröffentlichung der Bundesnetzagentur prüfen
        'NEW_PV_DEGRESSION' => ['unit' => '%, months', 'source' => 'de.eeg.49', 'checked_on' => self::SOURCES['de.eeg.49']['checked_on'],
            'update' => 'halbjährlich: Werte der Bundesnetzagentur je Zeitraum gegen die Rechnung prüfen; weichen sie ab, Zeile mit den veröffentlichten Werten', 'next_review' => '2027-07-31'],
        'NEW_PV_DEDUCTION_CT' => ['unit' => 'ct/kWh', 'source' => 'de.eeg.53.2', 'checked_on' => self::SOURCES['de.eeg.53.2']['checked_on'],
            'update' => 'Änderung des EEG (Register Regulatorik)', 'next_review' => null],
        'FEED_IN_TARIFF' => ['unit' => 'kW', 'source' => 'de.eeg.21.1', 'checked_on' => self::SOURCES['de.eeg.21.1']['checked_on'],
            'update' => 'Änderung des EEG (Register Regulatorik)', 'next_review' => null],
        // v3.15.0 (st27) — nächste Prüfung: Ende November 2027, wenn der Bundestag über den Haushalt 2028 beschließt (Verlängerung?)
        'ELECTRICITY_TAX' => ['unit' => 'EUR/MWh', 'source' => 'de.stromstg.16.2', 'checked_on' => self::SOURCES['de.stromstg.16.2']['checked_on'],
            'update' => 'neue Befristung oder Verlängerung per Gesetz (Haushalt 2028): neue Zeile, die alte bekommt ihr valid_to', 'next_review' => '2027-11-30'],
        'ELECTRICITY_TAX_PASS_ON' => ['unit' => 'flag', 'source' => 'de.enwg.118.55', 'checked_on' => self::SOURCES['de.enwg.118.55']['checked_on'],
            'update' => 'mit ELECTRICITY_TAX', 'next_review' => '2027-11-30'],
        'GAS_HS_TO_HI' => ['unit' => 'factor', 'source' => 'de.bafa.co2_factors', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'EFFICIENCY_CERT_RULES' => ['unit' => 'rules', 'source' => 'de.geg.82', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'EFFICIENCY_CLASS_THRESHOLDS' => ['unit' => 'kWh/(m²·a)', 'source' => 'de.gmodg.anlage10', 'checked_on' => null, 'update' => null,
            'next_review' => null],
        'CO2_FACTORS_G_PER_KWH' => ['unit' => 'g/kWh', 'source' => 'de.bafa.co2_factors', 'checked_on' => null,
            'update' => 'neue Fassung des BAFA-Infoblatts', 'next_review' => null],
        'CO2_STROM_BEFORE_G_PER_KWH' => ['unit' => 'g/kWh', 'source' => 'de.uba.co2_strommix', 'checked_on' => null, 'update' => null,
            'next_review' => null],
        'WATER_LITRES_PER_PERSON_DAY' => ['unit' => 'L', 'source' => 'de.bdew.water', 'checked_on' => null, 'update' => null, 'next_review' => null],
        'DHW_TEMP_C' => ['unit' => '°C', 'source' => 'de.heizkostenv.9.2', 'checked_on' => self::SOURCES['de.heizkostenv.9.2']['checked_on'],
            'update' => null, 'next_review' => null],
        'HEAT_PUMP_FIELD_JAZ' => ['unit' => 'factor', 'source' => 'de.ise.wp_qs_bestand',
            'checked_on' => self::SOURCES['de.ise.wp_qs_bestand']['checked_on'], 'update' => 'neue Auswertung des Feldtests', 'next_review' => null],
        // v3.15.0 (B3, E54) — die Umlagen: fällig am Tag nach der Veröffentlichung bis 25.10. (2026 ein Sonntag,
        // veröffentlicht am 26.10.; 2027 ein Montag)
        'PARA14A_MODULES' => ['unit' => 'rules', 'source' => 'de.bnetza.bk8_22_010a',
            'checked_on' => self::SOURCES['de.bnetza.bk8_22_010a']['checked_on'],
            'update' => 'neue Festlegung der Bundesnetzagentur (Register Regulatorik: Netzentgeltsystematik ab 2029)', 'next_review' => null],
        'ENFG_KWKG_CT' => ['unit' => 'ct/kWh', 'source' => 'de.uenb.kwkg_levy', 'checked_on' => self::SOURCES['de.uenb.kwkg_levy']['checked_on'],
            'update' => 'jährlich, Übertragungsnetzbetreiber bis 25. Oktober für das Folgejahr', 'next_review' => '2027-10-26'],
        'ENFG_OFFSHORE_CT' => ['unit' => 'ct/kWh', 'source' => 'de.uenb.offshore_levy', 'checked_on' => self::SOURCES['de.uenb.offshore_levy']['checked_on'],
            'update' => 'jährlich, Übertragungsnetzbetreiber bis 25. Oktober für das Folgejahr', 'next_review' => '2027-10-26'],
        // v3.15.0 (#128, L-SK1)
        'FEED_IN_ADVANCE_PAY_DAY' => ['unit' => 'day', 'source' => 'de.eeg.26.1', 'checked_on' => self::SOURCES['de.eeg.26.1']['checked_on'],
            'update' => 'neue Fassung von § 26 EEG (Register Regulatorik)', 'next_review' => null],
    ];
}
