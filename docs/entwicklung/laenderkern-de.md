# Länderkern Deutschland *(v3.15.0)*

**Wozu diese Seite:** Seit v3.15.0 stehen die deutschen Regeln und Jahreswerte in einem eigenen Modul, dem
**Länderkern** (N1027). Jeder Wert trägt seine **Gültigkeit** und seine **Quelle**. Eine Gesetzesänderung ist dann eine
neue Zeile in den Daten, kein Umbau der Dienste. Der Länderkern ist auch die Grundlage für weitere Länder. Die Tabelle
unten nennt **jede Datentabelle** des Moduls mit Wert, Gültigkeit, Quelle, Stand der Prüfung und dem Termin der nächsten
Prüfung. `DeDataDocTest` hält sie am Code: Jede Tabelle in `De\DeData::META` steht hier in genau einer Zeile, mit denselben
Angaben.

Die Rechtsangaben mit Wortlaut und Status (Rechte-Prüfungen, Fristen, Messentgelte) stehen auf der Seite
[Rechtsgrundlagen](../referenz/rechtsgrundlagen.md). Diese Seite ist für Entwickler und für alle, die Werte nachtragen.
Sie ist keine Rechtsberatung.

## Aufbau

| Baustein | Datei | Inhalt |
|---|---|---|
| Schnittstelle | `src/Country/CountryRules.php` | was ein Land regelt: Merkmale (`has()`), Fristen (`Deadlines`), Rechte (`RightsCatalog`), Preise und Abgaben (`Charges`), Mengenaufteilung (`QuantitySplit`) |
| Auswahl | `src/Country/Registry.php` | Land `DE` → `De\DeRules`, jedes andere Land → `BaseRules` |
| Grundlage | `src/Country/BaseRules.php` | das Verhalten eines Lands ohne eigenes Modul und das Rechenwerk ohne Landesrecht (Werktage, Messentgelt-Tabellen) |
| Deutschland, Regeln | `src/Country/De/DeRules.php` | die Rechnung mit deutschem Recht |
| Deutschland, Daten | `src/Country/De/DeData.php` | nur Konstanten: die Tabellen unten, die Quellen (`SOURCES`) und je Tabelle der Kopf (`META`) |
| Deutschland, Rechte | `src/Country/De/DeRights.php` | die Regeln der Rechte-Prüfungen, die bundesweiten Feiertage, die Messentgelte, die Liste der Prüfungen |

**Die alten Namen bleiben.** `Config\Countries`, `Config\Rights` und einige Konstanten der Dienste (etwa
`Co2CostService::CO2KOSTAUFG_STAGES`, `MarketPriceService::DEFAULT_VAT_PCT`) zeigen auf den Länderkern. Sie fallen später
in einem eigenen Schritt weg.

**Zwei Stellen deutschen Rechts gelten in jedem Land** (in `BaseRules` mit `@leak N1027` gekennzeichnet): die
Fristrechnung nach §§ 187, 188 BGB und der Rechenwert für Warmwasser nach § 9 Abs. 2 HeizkostenV. Dazu gelten bis zu den
Profilen weiterer Länder die Börsenzone, die Steuersätze und Steuerzeilen des Posteingangs und die deutschen
Voreinstellungen (CO₂-Faktoren, Wasser, Effizienzgrenzen) in jedem Land.

## Regeln für einen neuen Wert

- **Datierte Liste:** Zeilen mit `valid_from` und `valid_to` (einschließlich, `null` heißt offen), `value`, `source`
  (ein Schlüssel aus `SOURCES` oder den Rechte-Regeln) und wahlweise `utilities` und `also` (weitere Quellen). Eine
  Gesetzesänderung ist eine **neue Zeile**; die alte bekommt ihr `valid_to`.
- **Zweite Zeile → Alias weg.** Zeigt ein alter Name auf die erste Zeile einer Liste, muss er vorher weg, und der Aufrufer
  fragt die Methode mit Datum. `DeDataTest`, `DeRightsTest` und `DeChargesTest` halten das.
- **Jahrestabellen** bleiben Tabellen (Jahr → Wert). Wer sie jedes Jahr fortschreibt, setzt in `META` den Termin
  `next_review`; ab diesem Tag gilt der Wert als fällig und wird vor einem Release geprüft.
- **Typen treu halten:** `42` bleibt eine ganze Zahl, `25.0` eine Kommazahl; die Antworten der App schreiben beides
  verschieden.
- **Quelle und Stand** nur aus einer gelesenen Quelle; unbekannt heißt `null`, kein erfundenes Datum.

**CO₂-Preis je Jahr:** Ab 2027 veröffentlicht das Umweltbundesamt den maßgeblichen Preis spätestens zehn Werktage vor
Jahresbeginn (§ 4 Abs. 2 CO2KostAufG). **2027: 65,00 €** je Tonne (Meldung der DEHSt vom 11.12.2026); die Meldung steht
in `CO2_PRICE_PUBLISHED` und erscheint im ⓘ neben der Norm. Bis ein Jahr in `CO2_PRICE_EUR_T` steht, führt
`CO2_PRICE_PENDING` es, und die App rechnet mit dem letzten Wert als **Annahme** (2028: 65 €). Eine eigene Angabe in den
Einstellungen geht immer vor.

<!-- doc-claim: eeg2027-switch -->
**EEG 2027 *(verkündet, gilt ab 01.01.2027)*:** Verkündet im BGBl. 2026 I Nr. 426 am 23.12.2026. `EEG_2027` hält den Stand
(`stage` `promulgated`, `promulgated_on`, `in_force_from`) und den Schalter **`state_aid_approved_on`**: Nach § 104 dürfen
die Zahlungen (Teil 3) für Anlagen ab 2027 erst nach der Genehmigung der EU-Kommission angewandt werden; bis der
Bundesanzeiger sie meldet, bleibt der Schalter leer, und Werkstatt und Haushaltsrechnung schreiben bei einer neuen PV den
Hinweis `eeg2027_state_aid`. Die Werte stehen nach dem Tag der Inbetriebnahme in eigenen Tabellen: `FEED_IN_CAP` (§ 9,
Grenze der Einspeisung, gilt ohne Vorbehalt), `NEW_PV_VALUE_CT` (§ 48 Abs. 2), `NEW_PV_DEGRESSION` (§ 49),
`NEW_PV_DEDUCTION_CT` (§ 53 Abs. 2) und `FEED_IN_TARIFF` (§ 21). `DeRules::newPvFeedInCap()` und `DeRules::newPvFeedIn()`
lesen sie; wer die Grenze hat, sagt `Charges::feedInCapApplies()`. Vor 2027 in Betrieb genommene Anlagen behalten das alte
Recht (§ 100 Abs. 1); dafür steht nichts im Länderkern. Ein Tag der Verkündung ohne Werte bricht laut ab
(`DeEeg2027Test`); vor der Verkündung hieß der Hinweis `eeg2027_pending`.
<!-- /doc-claim -->

<!-- doc-claim: electricity-tax-2027 (DeElectricityTaxTest) -->
**Stromsteuer 2027 *(v3.15.0)*:** Das Haushaltsbegleitgesetz 2027 (BGBl. 2026 I Nr. 393, verkündet am 21.12.2026) senkt
die Stromsteuer vom 01.01. bis 31.12.2027 von 20,50 auf 1,00 € je MWh (§ 16 Abs. 2 StromStG); ab dem 01.01.2028 gilt
wieder § 3. `ELECTRICITY_TAX` hält die drei Zeilen, `ELECTRICITY_TAX_PASS_ON` die Pflicht, für 2027 den niedrigeren Satz
abzurechnen (§ 118 Abs. 55 EnWG, ohne Ausnahme für Preisgarantien). Die App rechnet nicht mit dem Satz, die Preise stehen
brutto am Vertrag. `DeRules::taxChanges()` nennt nur die Tage, an denen sich der Preis eines Stromvertrags ändert; daran
fragen „Neues Jahr ohne neuen Preis“ (auch bei einer Preisgarantie) und „Stand am Preiswechsel ablesen“.
<!-- /doc-claim -->

<!-- doc-claim: value-sources (DeValueSourcesTest) -->
**ⓘ an Länderwerten** *(v3.15.0)*: Wo die Oberfläche einen Länderwert nennt, steht daneben ein ⓘ mit Wert, Gültigkeit
(ab, bis), Quelle und nächster Prüfung. Die Werte stehen in `DeRules::UI_VALUES` (`co2_price`, für Wärme aus Anlagen im
EU-ETS 1 `co2_price_heat` je Jahr der Rechnungsstellung, `ev_flat_rate`, `vat`,
`co2_split`, `basic_notice`, für die Karte § 14a `para14a`, `enfg_kwkg` und `enfg_offshore`) und kommen als `value_sources` am Profil DE in `GET /api/countries`; ein Land ohne eigenes
Modul hat keine. Eine Norm nennt das ⓘ nur mit abgerufenem Wortlaut: eine Rechte-Regel, die ein Hinweis nennen darf,
oder eine Quelle aus `SOURCES` mit `cite: true`, Status `W`, Abrufdatum und Adresse (`DeDataTest`).
<!-- /doc-claim -->

## Die Tabellen

„Wert“ nennt eine einzelne Zahl; „Liste“ heißt: mehrere Werte (je Art, je Stufe), siehe Code. „Gültig“: „offen“ ohne
Grenzen, „je Jahr“ bei Jahrestabellen, „–“ bei Tabellen ohne Datum. Stand und nächste Prüfung als Datum, „–“ ohne Angabe.

| Tabelle | Inhalt | Wert | Einheit | Gültig | Quelle | Stand | Nächste Prüfung |
|---|---|---|---|---|---|---|---|
| `CO2_STROM_G_PER_KWH` <!-- doc-claim: de-data CO2_STROM_G_PER_KWH --> | CO₂ je kWh Strom (Strommix) je Jahr | 2015–2025 | g/kWh | je Jahr | `de.uba.co2_strommix`: Umweltbundesamt, Emissionsfaktor Strommix (Climate Change 13/2025, Tabelle 2; Veröffentlichung 2026) | – | 2027-06-30 |
| `CO2_PRICE_EUR_T` <!-- doc-claim: de-data CO2_PRICE_EUR_T --> | maßgeblicher CO₂-Preis je Jahr (BEHG, CO2KostAufG) | 2021–2027 | EUR/t | je Jahr | `de.behg.co2_price`: § 10 BEHG, § 4 CO2KostAufG | 2026-12-21 | 2027-12-17 |
| `EV_FLAT_RATE_CT` <!-- doc-claim: de-data EV_FLAT_RATE_CT --> | Pauschale für das Laden des Dienstwagens zu Hause je Jahr | 2026–2027 | ct/kWh | je Jahr | `de.bmf.ev_flat_rate`: BMF-Schreiben vom 11.11.2025, Rn. 30, und vom 21.07.2026, Rn. 20; Destatis-Tabelle 61243-0001 | – | 2027-09-30 |
| `CO2_PRICE_PENDING` <!-- doc-claim: de-data CO2_PRICE_PENDING --> | Jahre, deren CO₂-Preis noch nicht veröffentlicht ist (bis dahin „Annahme“); seit dem 21.12.2026 leer | Liste | year | – | `de.co2kostaufg.4`: § 4 Abs. 1 Nr. 3, Abs. 2 CO2KostAufG | 2026-12-10 | – |
| `CO2_PRICE_HEAT_ETS1_EUR_T` <!-- doc-claim: de-data CO2_PRICE_HEAT_ETS1_EUR_T --> | CO₂-Preis für Wärme aus Anlagen im EU-ETS 1, je Jahr der Rechnungsstellung (Durchschnitt der Versteigerungen des Vorjahres; Werte der DEHSt) | 2023–2027 | EUR/t | je Jahr | `de.co2kostaufg.3.4`: § 3 Abs. 4 Nr. 4 CO2KostAufG | 2026-12-21 | 2027-12-17 |
| `BILL_DEADLINE_DAYS` <!-- doc-claim: de-data BILL_DEADLINE_DAYS --> | Frist für die Abrechnung des Versorgers (Strom, Gas) | 42 | days | offen | `de.enwg.40c.2`: § 40c Abs. 2 EnWG | 2026-10-13 | – |
| `QUANTITY_SPLIT` <!-- doc-claim: de-data QUANTITY_SPLIT --> | Mengenaufteilung bei Preisänderung je Art (Gradtagzahlen oder Tage) | Liste | method | offen | `de.gvv.12.2`: § 12 Abs. 2 GasGVV und StromGVV, § 24 Abs. 3 AVBFernwärmeV, § 24 Abs. 2 AVBWasserV | 2026-12-09 | – |
| `DEGREE_DAYS` <!-- doc-claim: de-data DEGREE_DAYS --> | modifizierte Gradtagzahl: Raumtemperatur, Heizgrenze, Versatz | Liste | °C | offen | `de.dvgw.g685`: DVGW-Arbeitsblatt G 685 (Gasabrechnung), Teil 4: Mengenaufteilung nach modifizierten Gradtagzahlen | 2026-12-09 | – |
| `ANNOUNCE_SPECIAL_MONTHS` <!-- doc-claim: de-data ANNOUNCE_SPECIAL_MONTHS --> | Ankündigung einer Preisänderung, Sondervertrag | 1 | months | offen | `de.enwg.41.5.s1`: § 41 Abs. 5 Satz 1 bis 3 EnWG | 2026-11-16 | – |
| `ANNOUNCE_BASIC_DAYS` <!-- doc-claim: de-data ANNOUNCE_BASIC_DAYS --> | Ankündigung einer Preisänderung, Grundversorgung | 42 | days | offen | `de.stromgvv.5.2`: § 5 Abs. 2 StromGVV | 2026-11-16 | – |
| `NOTICE_POSTAL_DAYS` <!-- doc-claim: de-data NOTICE_POSTAL_DAYS --> | Gebührenbescheid: Bekanntgabe nach Aufgabe zur Post | 4 | days | offen | `de.vwvfg.41.2`: § 41 Abs. 2 Satz 1 VwVfG | 2026-11-03 | – |
| `NOTICE_MONTHS` <!-- doc-claim: de-data NOTICE_MONTHS --> | Gebührenbescheid: Frist für den Rechtsbehelf | 1 | months | offen | `de.vwgo.70.1`: § 70 Abs. 1 VwGO | 2026-11-03 | – |
| `BASIC_NOTICE_DAYS` <!-- doc-claim: de-data BASIC_NOTICE_DAYS --> | Kündigung der Grundversorgung (Strom, Gas) | 14 | days | offen | `de.stromgvv.20`: § 20 StromGVV | 2026-11-13 | – |
| `HEAT_RENEWAL` <!-- doc-claim: de-data HEAT_RENEWAL --> | Fernwärme: Verlängerung und Kündigungsfrist | Liste | months | offen | `de.avbfernwaermev.32`: § 32 AVBFernwärmeV | 2026-11-13 | – |
| `METERING_ONE_OFF_EUR` <!-- doc-claim: de-data METERING_ONE_OFF_EUR --> | Messstellenbetrieb: einmaliger Betrag für die vorzeitige Ausstattung | 100 | EUR | offen | `de.msbg.35.1`: § 35 Abs. 1 Nr. 1 MsbG | 2026-11-03 | – |
| `TERM_WARNING` <!-- doc-claim: de-data TERM_WARNING --> | Hinweis bei langer Mindestlaufzeit je Art | Liste | months | offen | `de.bgb.309.9`: § 309 Nr. 9 BGB | 2026-12-10 | – |
| `TENANCY_STATEMENT_MONTHS` <!-- doc-claim: de-data TENANCY_STATEMENT_MONTHS --> | Nebenkostenabrechnung: fällig nach dem Ende des Zeitraums | 12 | months | offen | `de.bgb.556.3.s2`: § 556 Abs. 3 Satz 2 BGB | 2026-12-09 | – |
| `TENANCY_OBJECTION_MONTHS` <!-- doc-claim: de-data TENANCY_OBJECTION_MONTHS --> | Nebenkostenabrechnung: Einwände nach Zugang | 12 | months | offen | `de.bgb.556.3.s5`: § 556 Abs. 3 Satz 5 BGB | 2026-12-09 | – |
| `CO2_BEHG_FACTORS` <!-- doc-claim: de-data CO2_BEHG_FACTORS --> | CO₂-Faktoren des Brennstoffemissionshandels (Gas, Heizöl) | Liste | kg/kWh | offen | `de.ebev2030`: Emissionsberichterstattungsverordnung 2030 (EBeV 2030), Anlage 2 Teil 4 | – | – |
| `VAT_STANDARD_PCT` <!-- doc-claim: de-data VAT_STANDARD_PCT --> | Regelsatz der Umsatzsteuer (CO₂-Preis, Börse, Gutschrift netto) | 19 | % | offen | `de.ustg.12.1`: § 12 Abs. 1 UStG | – | – |
| `VAT_REDUCED_ENERGY_PCT` <!-- doc-claim: de-data VAT_REDUCED_ENERGY_PCT --> | befristet ermäßigte Umsatzsteuer auf Gas und Fernwärme | 7 | % | 2022-10-01 bis 2024-03-31 | `de.ustg.28.5`: § 28 Abs. 5 UStG | – | – |
| `VAT_RATES_PCT` <!-- doc-claim: de-data VAT_RATES_PCT --> | übliche Steuersätze, die der Posteingang als Satz annimmt | Liste | % | – | `de.ustg.12`: § 12 Abs. 1 bis 3, § 28 Abs. 1, 2, 5 UStG | – | – |
| `ENERGY_TAX_WORDS` <!-- doc-claim: de-data ENERGY_TAX_WORDS --> | Wörter der Steuerzeilen im Posteingang | Liste | words | – | `de.energiestg`: Energiesteuergesetz, Stromsteuergesetz (Namen der Steuern auf der Rechnung) | – | – |
| `CO2_SPLIT_STAGES` <!-- doc-claim: de-data CO2_SPLIT_STAGES --> | Stufen der CO₂-Aufteilung Vermieter und Mieter | Liste | kg/(m²·a) → % | offen | `de.co2kostaufg.anlage`: Anlage zu §§ 5 bis 7 CO2KostAufG (Stufenmodell) | – | – |
| `CO2_SPLIT_REDUCTIONS` <!-- doc-claim: de-data CO2_SPLIT_REDUCTIONS --> | Kürzungen des Vermieteranteils (Gasherd, Vorgaben) | Liste | factor | offen | `de.co2kostaufg.6.3`: § 6 Abs. 3 CO2KostAufG | 2026-12-10 | – |
| `CO2_CLAIM_MONTHS` <!-- doc-claim: de-data CO2_CLAIM_MONTHS --> | Erstattung der CO₂-Kosten bei Etagenheizung | 12 | months | offen | `de.co2kostaufg.6.2`: § 6 Abs. 2 CO2KostAufG | 2026-12-10 | – |
| `MARKET_PRICES` <!-- doc-claim: de-data MARKET_PRICES --> | Gebotszone und Quelle der Börsenpreise | Liste | zone | offen | `de.smard`: Bundesnetzagentur, SMARD.de, Großhandelspreise Day-Ahead (Filter 4169), CC BY 4.0; Ausweichquelle Energy-Charts.info (Fraunhofer ISE), Zone DE-LU, dieselben Daten | – | – |
| `NEGATIVE_PRICE_RULE` <!-- doc-claim: de-data NEGATIVE_PRICE_RULE --> | Hinweis auf negative Börsenpreise für neue PV-Anlagen | ja | date | 2025-02-25 bis … | `de.eeg.51`: § 51 EEG (Anlagen in Betrieb seit dem 25.02.2025; nach dem EEG 2027, BGBl. 2026 I Nr. 426, bei Inbetriebnahme ab 2030 auch negativer Intraday-Referenzpreis) | 2026-12-23 | – |
| `EEG_2027` <!-- doc-claim: de-data EEG_2027 --> | EEG 2027: Stand (verkündet), Inkrafttreten und Schalter `state_aid_approved_on` (Genehmigung der EU-Kommission, § 104) | Liste | status | – | `de.eeg.2027`: EEG 2027, Gesetz vom 21.12.2026, BGBl. 2026 I Nr. 426 (ausgegeben am 23.12.2026, in Kraft am 01.01.2027) | 2026-12-23 | 2027-01-01 |
| `FEED_IN_CAP` <!-- doc-claim: de-data FEED_IN_CAP --> | Grenze der Einspeisung neuer Dach-PV nach Inbetriebnahme: 50 % der Leistung, unter 20 kW bis Smart Meter, 20 bis unter 100 kW immer | Liste | share, kW | 2027-01-01 bis … | `de.eeg.9.2`: § 9 Abs. 2 Satz 1 Nr. 3 a, Abs. 2b EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 12) | 2026-12-23 | – |
| `NEW_PV_VALUE_CT` <!-- doc-claim: de-data NEW_PV_VALUE_CT --> | anzulegender Wert neuer Dach-PV unter 20 kW nach Inbetriebnahme und Jahr der Zahlung | Liste | ct/kWh | 2027-01-01 bis 2028-12-31; 2029-01-01 bis 2029-12-31; 2030-01-01 bis … | `de.eeg.48.2`: § 48 Abs. 2 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 80) | 2026-12-23 | – |
| `NEW_PV_DEGRESSION` <!-- doc-claim: de-data NEW_PV_DEGRESSION --> | Absenkung um 1 % je Halbjahr ab Inbetriebnahme 01.08.2027, ungerundet verkettet | Liste | %, months | 2027-08-01 bis … | `de.eeg.49`: § 49 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 82): berechnet nach § 49 EEG 2027; maßgeblich ist die Veröffentlichung der Bundesnetzagentur | 2026-12-23 | 2027-07-31 |
| `NEW_PV_DEDUCTION_CT` <!-- doc-claim: de-data NEW_PV_DEDUCTION_CT --> | Abzug vom anzulegenden Wert bei der Einspeisevergütung nach Jahr der Zahlung | Liste | ct/kWh | 2027-01-01 bis 2028-12-31; 2029-01-01 bis 2029-12-31; 2030-01-01 bis … | `de.eeg.53.2`: § 53 Abs. 2 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 89) | 2026-12-23 | – |
| `FEED_IN_TARIFF` <!-- doc-claim: de-data FEED_IN_TARIFF --> | feste Einspeisevergütung nur unter 20 kW und Inbetriebnahme vor 2031, sonst Marktwert | Liste | kW | 2027-01-01 bis 2030-12-31 | `de.eeg.21.1`: § 21 Abs. 1 Satz 1 Nr. 1 und 3 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 20) | 2026-12-23 | – |
| `ELECTRICITY_TAX` <!-- doc-claim: de-data ELECTRICITY_TAX --> | Stromsteuer, Regelsatz netto; nur für Hinweise zum Preiswechsel, die App rechnet nicht damit | Liste | EUR/MWh | … bis 2026-12-31; 2027-01-01 bis 2027-12-31; 2028-01-01 bis … | `de.stromstg.16.2`: § 16 Abs. 2 StromStG (Haushaltsbegleitgesetz 2027, BGBl. 2026 I Nr. 393, Art. 15) | 2026-12-23 | 2027-11-30 |
| `ELECTRICITY_TAX_PASS_ON` <!-- doc-claim: de-data ELECTRICITY_TAX_PASS_ON --> | Pflicht, für 2027 den niedrigeren Satz abzurechnen, ohne Ausnahme für Preisgarantien | ja | flag | 2027-01-01 bis 2027-12-31 | `de.enwg.118.55`: § 118 Abs. 55 EnWG (Haushaltsbegleitgesetz 2027, BGBl. 2026 I Nr. 393, Art. 17) | 2026-12-23 | 2027-11-30 |
| `GAS_HS_TO_HI` <!-- doc-claim: de-data GAS_HS_TO_HI --> | Erdgas Brennwert → Heizwert | 0,906 | factor | offen | `de.bafa.co2_factors`: BAFA, Infoblatt CO₂-Faktoren v3.4 (2026) | – | – |
| `EFFICIENCY_CERT_RULES` <!-- doc-claim: de-data EFFICIENCY_CERT_RULES --> | Regeln der energieausweis-nahen Kennzahl (geg2024, gmodg2027) | Liste | rules | – | `de.geg.82`: § 82 GEG in der bis 31.12.2026 geltenden Fassung; § 82 GModG n. F. (BGBl. 2026 I Nr. 226) ab 01.01.2027 | – | – |
| `EFFICIENCY_CLASS_THRESHOLDS` <!-- doc-claim: de-data EFFICIENCY_CLASS_THRESHOLDS --> | Grenzen der Effizienzklassen (Voreinstellung) | Liste | kWh/(m²·a) | – | `de.gmodg.anlage10`: GModG (bis Juli 2026 GEG) Anlage 10, Energieeffizienzklassen von Wohngebäuden | – | – |
| `CO2_FACTORS_G_PER_KWH` <!-- doc-claim: de-data CO2_FACTORS_G_PER_KWH --> | CO₂-Faktoren der Bilanz für Gas, Heizöl, Pellets, Fernwärme (Voreinstellung) | Liste | g/kWh | – | `de.bafa.co2_factors`: BAFA, Infoblatt CO₂-Faktoren v3.4 (2026) | – | – |
| `CO2_STROM_BEFORE_G_PER_KWH` <!-- doc-claim: de-data CO2_STROM_BEFORE_G_PER_KWH --> | CO₂ Strom für Jahre vor den Jahreswerten (Voreinstellung) | 380 | g/kWh | – | `de.uba.co2_strommix`: Umweltbundesamt, Emissionsfaktor Strommix (Climate Change 13/2025, Tabelle 2; Veröffentlichung 2026) | – | – |
| `WATER_LITRES_PER_PERSON_DAY` <!-- doc-claim: de-data WATER_LITRES_PER_PERSON_DAY --> | Wasser je Person und Tag (Voreinstellung) | 122 | L | – | `de.bdew.water`: BDEW, Wasserverbrauch je Einwohner und Tag (2024) | – | – |
| `DHW_TEMP_C` <!-- doc-claim: de-data DHW_TEMP_C --> | Warmwassertemperatur für den Rechenwert (Voreinstellung) | 60 | °C | – | `de.heizkostenv.9.2`: § 9 Abs. 2 HeizkostenV | 2026-12-10 | – |
| `HEAT_PUMP_FIELD_JAZ` <!-- doc-claim: de-data HEAT_PUMP_FIELD_JAZ --> | gemessene Jahresarbeitszahlen von Luft-Wärmepumpen in bestehenden Häusern (49 Anlagen, 2,6 bis 4,9, Mittel 3,4); Vergleich in der Haushaltsrechnung, keine Vorgabe | Liste | factor | offen | `de.ise.wp_qs_bestand`: Fraunhofer ISE, Forschungsprojekt „WP-QS im Bestand“ (Feldtest, Hauptauswerteperiode 2024) | 2026-12-10 | – |
| `PARA14A_MODULES` <!-- doc-claim: de-data PARA14A_MODULES --> | § 14a EnWG, Module 1 und 2: 80 € + 3.750 kWh × Arbeitspreis × 0,2; Modul 2 mit 40 % des Arbeitspreises (Karte „§ 14a: Modul 1 oder 2?“) | Liste | rules | 2024-01-01 bis … | `de.bnetza.bk8_22_010a`: Bundesnetzagentur, Festlegung BK8-22/010-A vom 23.11.2023 (Netzentgelte für steuerbare Verbrauchseinrichtungen nach § 14a EnWG) | 2026-12-15 | – |
| `ENFG_KWKG_CT` <!-- doc-claim: de-data ENFG_KWKG_CT --> | KWKG-Umlage je Jahr, netto; entfällt für eine Wärmepumpe mit eigenem Zählpunkt (§ 22 EnFG) | 2026–2027 | ct/kWh | je Jahr | `de.uenb.kwkg_levy`: Übertragungsnetzbetreiber, KWKG-Umlage je Jahr (netztransparenz.de) | 2026-12-15 | 2027-10-26 |
| `ENFG_OFFSHORE_CT` <!-- doc-claim: de-data ENFG_OFFSHORE_CT --> | Offshore-Netzumlage je Jahr, netto; entfällt für eine Wärmepumpe mit eigenem Zählpunkt (§ 22 EnFG) | 2026–2027 | ct/kWh | je Jahr | `de.uenb.offshore_levy`: Übertragungsnetzbetreiber, Offshore-Netzumlage je Jahr (netztransparenz.de) | 2026-12-15 | 2027-10-26 |
| `FEED_IN_ADVANCE_PAY_DAY` <!-- doc-claim: de-data FEED_IN_ADVANCE_PAY_DAY --> | Zahltag der Abschläge auf die Einspeisevergütung: der 15. des Folgemonats für den Vormonat; ab dann zählt ein Abschlag als ausgezahlt | Liste | day | offen | `de.eeg.26.1`: § 26 Abs. 1 Satz 1 EEG | 2026-12-23 | – |
