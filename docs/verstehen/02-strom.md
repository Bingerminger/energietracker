# Strom

**Deutsch** · [English](../en/verstehen/02-strom.md)

[← Gas](01-gas.md) · [Kompendium-Index](../README.md)

| Eigenschaft | Wert |
|---|---|
| Erfassung | **kumulativ** (Zählerstände in kWh) |
| Abrechnungseinheit | kWh |
| Umrechnung | keine (bereits kWh) |
| HGT-relevant | **nein** |
| Farbe | Mint-Grün |

## Fachlicher Hintergrund

Strom wird direkt in kWh gemessen — keine Umrechnung. Anders als Gas
hängt der Stromverbrauch **nicht** systematisch von der Außentemperatur
ab (Ausnahmen: Wärmepumpe, Klimaanlage, elektrische Zusatzheizung — die
würden eine HGT-Kopplung erzeugen, hier aber bewusst nicht modelliert,
weil sie haushaltsindividuell ist).

## Was Energietracker damit macht

- **Monatsverbrauch** durch lineare Interpolation.
- **Kein HGT, keine Heizsignatur-Regression.** Die Analyse zeigt
  stattdessen das **Saisonprofil** (Monatsmittel) und Trends.
- **Prognose**: reines Saisonprofil — Regression entfällt
  (siehe [Grundlagen §6](00-overview.md)).
- **Grundlast**: Ein konstanter Sockel (Kühlschrank, Standby, Router)
  plus variable Spitzen. Auffällige Sockelanstiege erkennt die
  Anomalie-/Trendregel.

## Verträge

Wie Gas: Arbeitspreis (ct/kWh), Grundpreis (€/Monat), Abschläge, Boni.
Schattenverträge erlauben „Was hätte Tarif X gekostet?" auf den echten
Verbrauch — ohne Saldo/Prognose zu verfälschen.

Rück-/Nachzahlungen und zusätzliche Abschlagszahlungen werden als
**[Sonderzahlungen](10-sonderzahlungen.md)** (F1003) erfasst und gehen
in den Saldo ein.

## Hoch- und Niedertarif: ein Vertrag für eine Zählergruppe *(v3.1.0)*

Ein Doppeltarifzähler hat zwei Zählwerke — Hochtarif (HT) und Niedertarif
(NT) —, abgerechnet wird aber **ein** Vertrag mit einem Grundpreis und zwei
Arbeitspreisen. Seit v3.1.0 bildet die App das so ab:

1. Beide Zählwerke als eigene Zähler anlegen und unter Haushalt → Zähler **„Zu Gruppe
   zusammenfassen“** zu einer Gruppe bündeln
   ([Meter-Topologie](13-meter-topologie.md)).
2. Im Vertragsdialog unter **„Zähler“** die Gruppe wählen — sie steht unter
   „Zählergruppen (ein Vertrag für alle)“.
3. Unter **„Arbeitspreis je Zähler (z. B. HT/NT)“** je Zählwerk seinen
   Arbeitspreis eintragen. Ein leeres Feld nimmt den Arbeitspreis oben.

Jedes Zählwerk rechnet seinen Verbrauch zu seinem Preis; Grundpreis,
Abschläge und Boni zählen einmal.

```text
Beispiel: HT 2.000 kWh × 30 ct + NT 1.000 kWh × 22 ct + 12 × 12 € Grundpreis
        = 600 € + 220 € + 144 € = 964 € im Jahr
```

Dasselbe geht für Gas und Fernwärme, etwa wenn ein Vertrag zwei Zähler
umfasst. Saldo, Prognose, Wechselentscheidung und Rechnungsprüfung gibt es für
die ganze Gruppe; Einzelheiten unter
[Meter-Topologie → Gruppenvertrag](13-meter-topologie.md#gruppenvertrag-v310).

## Steuerbare Verbraucher *(v3.1.0)*

Wärmepumpen, Wallboxen, Klimaanlagen und Batteriespeicher mit mehr als 4,2 kW,
die seit dem 01.01.2024 in Betrieb gehen, gelten als **steuerbare
Verbrauchseinrichtungen** nach § 14a EnWG: Der Netzbetreiber darf ihre Leistung
bei einem Engpass vorübergehend drosseln — auf mindestens 4,2 kW, nicht auf
null —, dafür sinkt das Netzentgelt. Drei Module:

| Modul | Was es ist | In der App |
|---|---|---|
| **1** | ein fester Betrag im Jahr, um den das Netzentgelt sinkt | im Stromvertrag die Liste **„Reduziertes Netzentgelt (§ 14a EnWG, Modul 1)“**: ab wann und wie viel im Jahr. Die App zieht den Betrag tagesgenau von den festen Kosten ab — 120 € im Jahr sind 10 € je Monat — und weist ihn je Monat aus |
| **2** | ein eigener Zähler für Wärmepumpe oder Wallbox; dessen Netz-Arbeitspreis sinkt auf 40 % | ein eigener Stromzähler mit der Rolle „Wärmepumpe (Heizstrom)“ bzw. „Wallbox“ und ein eigener Vertrag mit dem niedrigeren Arbeitspreis. Hängt er hinter dem Haushaltszähler, als Subzähler ([Meter-Topologie](13-meter-topologie.md#modul-2-ein-eigener-zähler-mit-eigenem-vertrag-v310)). *(v3.15.0)* Am Vertrag (Stufe „Experte“) die Kennung **„§ 14a Modul 2: eigener Zählpunkt“**: Die Prüfung des Messentgelts rechnet dann mit der Grenze für steuerbare Verbrauchseinrichtungen |
| **3** | zeitvariable Netzentgelte zusätzlich zu Modul 1, je Viertelstunde | *(v3.3.0)* im Stromvertrag (Stufe „Experte“) die Zeitfenster aus dem Preisblatt des Netzbetreibers: Standard-Netzentgelt und Fenster mit eigenem Preis je Quartal. Mit Viertelstundenwerten rechnet [Flexibilität bewerten](../anleitungen/flexibilitaet.md#6--14a-modul-3-zeitvariables-netzentgelt) die Ersparnis gegen das Standard-Netzentgelt aus; Kosten, Saldo und Rechnungsprüfung rechnen weiter ohne sie |

<!-- doc-claim: same-sides (SameSidesComparisonTest) -->
Im Tarifvergleich und in der Wechselentscheidung steht die Reduzierung **auf
beiden Seiten gleich** *(v3.15.1)*: Sie kommt vom Netzbetreiber, egal bei welchem
Lieferanten du bist. Ein Angebot mit den Preisen deines heutigen Vertrags kostet
deshalb überall gleich viel; am Angebot musst du Modul 1 nicht eintragen. Bis
v3.15.0 zählte sie im Rückblick und in der Karte zum dynamischen Tarif nur bei
deinem Vertrag, das Angebot sah um diesen Betrag zu teuer aus.
<!-- /doc-claim -->

## Modul 1 oder 2? *(v3.15.0)*

Unter **Wechsel prüfen** steht für Strom die Karte **„§ 14a: Modul 1 oder
2?“**, sobald ein Stromzähler die Rolle „Wärmepumpe (Heizstrom)“ oder „Wallbox“
hat und das Land Deutschland ist. Sie rechnet nach, ob ein eigener Zählpunkt mit
Modul 2 mehr spart als die Pauschale nach Modul 1.

- **Eingaben werden nicht gespeichert.** Die Karte belegt vor, was die App
  weiß; jede Eingabe überschreibt das.
- Das Ergebnis ist der **Vorteil beim Netzentgelt, bei den Umlagen und beim
  Eigenverbrauch, kein Endpreis**. Angebote für den zweiten Vertrag vergleichst
  du in der Wechselentscheidung darüber.

**Was gilt:** Festlegung **BK8-22/010-A** der Bundesnetzagentur vom
23.11.2023, in Kraft seit 01.01.2024, und **§ 22 EnFG**; Wortlaut abgerufen am
15.12.2026. Hinweis, keine Rechtsberatung.

- **Modul 1:** „Die jährliche Reduzierung beträgt 80,00 Euro (brutto),
  zuzüglich einer netzbetreiberindividuellen Stabilitätsprämie.“ Die Prämie ist
  der Arbeitspreis für die Entnahme ohne Leistungsmessung in der
  Niederspannung (brutto) × „3.750 kWh/a“ × „Stabilitätsfaktor von 0,2“
  (Tenor 1.a, 1.b). Das Netzentgelt einer Marktlokation darf dadurch
  „0,00 Euro nicht unterschreiten“ (Tenor 1.c).
- **Modul 2:** „Der reduzierte Arbeitspreis entspricht 40% des Arbeitspreises
  für die Entnahme ohne Leistungsmessung des Netzbetreibers in der
  Niederspannung.“ (Tenor 2.b) Das gilt nur, „sofern der Verbrauch dieser
  steuerbaren Verbrauchseinrichtungen des Betreibers separat gemessen und an
  einer separaten Marktlokation abgerechnet wird“ (Tenor 2.a); dort „ist kein
  Grundpreis zu erheben“ (Tenor 2.d). „Eine Kombination von Modul 1 und 2 an
  einer Marktlokation ist nicht möglich.“ (Rn. 110) Mit PV gilt die Ermäßigung
  „ausschließlich für die Entnahmemenge der steuerbaren Verbrauchseinrichtung
  aus dem Netz des Netzbetreibers“ (Rn. 117).
- **Wechsel:** „Ein rückwirkender Modulwechsel ist ausgeschlossen.“ (Rn. 145)
  Ohne eigene Wahl und in der Grundversorgung gilt Modul 1 (Rn. 88).
- **Umlagen:** „Der Anspruch auf Zahlung der Umlagen verringert sich auf null
  für die Netzentnahme von Strom, der in einer elektrisch angetriebenen
  Wärmepumpe verbraucht wird, wenn die Wärmepumpe über einen eigenen Zählpunkt
  mit dem Netz verbunden ist.“ (§ 22 Abs. 1 EnFG) „Umlagen“ sind „die
  KWKG-Umlage und die Offshore-Netzumlage“ (§ 2 Nr. 17 EnFG). Für eine Wallbox
  gilt das nicht.

Die Umlagen veröffentlichen die Übertragungsnetzbetreiber bis zum 25. Oktober
für das Folgejahr (netztransparenz.de, abgerufen am 15.12.2026), in ct/kWh
netto für nicht privilegierte Letztverbräuche:

| Jahr | KWKG-Umlage <!-- doc-claim: para14a-levy kwkg --> | Offshore-Netzumlage <!-- doc-claim: para14a-levy offshore --> |
|---|---|---|
| 2026 | 0,446 | 0,941 |
| 2027 | 0,451 | 1,143 |

Fehlt ein Jahr, rechnet die Karte mit dem letzten und sagt es.

**So rechnet die App** (alle Beträge brutto, € im Jahr; AP = Netz-Arbeitspreis
brutto, E = Netzbezug des Geräts):

- **Modul 1** = Betrag laut Preisblatt, sonst 80 € + 3.750 kWh × AP × 0,2; dazu
  die Ersparnis aus Modul 3, wenn der Vertrag Zeitfenster hat. Fällt viel
  Verbrauch in den Hochtarif, kostet Modul 3 mehr, als es spart: Dann zählt der
  Verlust *(v3.15.1)*, und ein Satz daneben nennt das Ergebnis ohne Modul 3 (bis
  v3.15.0 stand dort 0 €). Ohne
  Arbeitspreis rechnet die App ihn aus dem Betrag zurück: AP = (Betrag − 80 €) ÷
  750 kWh.
- **Modul 2** = (0,6 × AP + Umlagen) × E − Zusatzkosten. Umlagen und
  Zusatzkosten (Grundpreis des zweiten Vertrags, Messentgelt des zweiten
  Zählpunkts) zählen nur, wenn der Zählpunkt neu dazukommt; hat das Gerät schon
  einen, gelten sie in beiden Modulen gleich.
- **Lohnt ab** E = (Modul 1 + Zusatzkosten) ÷ (0,6 × AP + Umlagen), aufgerundet.
  Der Umbau ist bezahlt nach Umbau ÷ Vorteil Jahren.

Beispiel mit erfundenen Zahlen: Wärmepumpe, 2027, AP 8,00 ct netto = 9,52 ct
brutto, 4.500 kWh, der Zählpunkt muss gebaut werden (Grundpreis 8 € im Monat,
Messentgelt 30 € im Jahr, Umbau 900 €):

| Posten | Rechnung | Ergebnis |
|---|---|---|
| Modul 1 <!-- doc-claim: para14a module1_total_eur --> | 80 + 3.750 × 0,0952 × 0,2 | 151,40 € |
| Netzentgelt mit Modul 2 <!-- doc-claim: para14a module2_grid_saving_eur --> | 0,6 × 0,0952 × 4.500 | 257,04 € |
| Umlagen <!-- doc-claim: para14a levy_saving_eur --> | (0,451 + 1,143) × 1,19 = 1,897 ct × 4.500 | 85,36 € |
| Zusatzkosten <!-- doc-claim: para14a extra_cost_eur --> | 8 × 12 + 30 | 126,00 € |
| Modul 2 <!-- doc-claim: para14a module2_total_eur --> | 257,04 + 85,36 − 126,00 | 216,40 € |
| Vorteil Modul 2 <!-- doc-claim: para14a advantage_eur --> | 216,40 − 151,40 | 65,00 € |
| lohnt ab <!-- doc-claim: para14a break_even_kwh --> | (151,40 + 126,00) ÷ 0,07609 | 3.646 kWh |
| Umbau bezahlt nach <!-- doc-claim: para14a payback_years --> | 900 ÷ 65,00 | 13,8 Jahren |

Hat die Wärmepumpe schon einen eigenen Zählpunkt (etwa einen
Wärmepumpentarif), bleibt 257,04 − 151,40 = 105,64 € für Modul 2, ab
2.651 kWh. Das ist eine untere Grenze: Ein Netz-Grundpreis an diesem Zählpunkt
entfiele mit Modul 2 zusätzlich.

**Vorbelegt** werden:

- der **Betrag von Modul 1** aus dem Vertrag (Liste „Reduziertes Netzentgelt“);
- ob das Gerät einen **eigenen Zählpunkt** hat: ja, wenn sein Zähler einen
  eigenen Vertrag hat;
- der **Netzbezug** aus dem letzten vollen Kalenderjahr, wo die App ihn kennt:
  - eigener Zähler neben dem Haushaltszähler oder Subzähler ohne PV: die Menge
    des Zählers;
  - *(v3.15.0)* **Kaskade:** der Zähler vorn minus die Zähler dahinter
    (Bezug Z1 − Z2), aus den Ablesungen;
  - *(v3.15.0)* **Subzähler hinter dem Haushaltszähler mit PV:** aus den
    Viertelstunden (unten, „Netzbezug mit PV“).

  Fehlt das, zeigt die Karte nur „lohnt ab“, bis du den Netzbezug einträgst;
- ohne eigenen Zählpunkt der **Grundpreis** wie im Haushaltsvertrag und als
  **Messentgelt** die Obergrenze am neuen Zählpunkt (§ 30 Abs. 1 Nr. 4 MsbG);
- *(v3.15.0)* ohne eigenen Zählpunkt mit PV der **Arbeitspreis des Haushalts**
  und die **Einspeisevergütung** aus deinen Verträgen.

**Wärmepumpe ohne eigenen Zähler** *(v3.15.0)*: Hast du in der Ersteinrichtung
eine Wärmepumpe gewählt und heizt das Haus mit eigenem Strom („Heizwärme kommt
aus: Strom“, kein Wärmezähler für den Verbrauch), zeigt die Karte sie auch ohne
eigenen Zähler. **Den Strom schätzt die App wie die Werkstatt:** der Mehrverbrauch
am Hausanschluss im Winter gegenüber dem Sommer, im letzten vollen Jahr. Licht im
Winter zählt dabei mit (eher zu hoch), Warmwasser fehlt (eher zu niedrig). Mit PV
deckt die Sonne zuerst den Haushalt; die Karte nennt den Netzbezug dann als
Spanne. Ohne gemessenen Sommermonat gibt es keine Schätzung. Fehlt die Wärmepumpe
in der Einrichtung, trägst du sie unter Einstellungen mit „Neu einrichten“ nach.

**In der Werkstatt** *(v3.15.0)* rechnet dieselbe Rechnung mit: eine neue
Wärmepumpe oder Wallbox bekommt § 14a von selbst (das Bessere aus Modul 1 und 2,
Modul 2 nur mit eingetragenem Umbau), eine vorhandene ohne Modul den Hebel
„§ 14a anmelden“ in Stufe 2. Modul 1 zählt je Zählpunkt (Marktlokation) nur
einmal: Geräte hinter dem Haushaltszähler teilen es, ein Gerät mit eigenem
Zählpunkt bekommt es dort noch einmal (BK8-22/010-A, Rn. 90). Den
Netz-Arbeitspreis nimmt die Werkstatt aus dem Modul-1-Betrag eines Vertrags, sonst
trägst du ihn ein ([Was wäre wenn](../anleitungen/was-waere-wenn.md)).

**Netzbezug mit PV** *(v3.15.0)*: Modul 2 gilt „ausschließlich für die
Entnahmemenge der steuerbaren Verbrauchseinrichtung aus dem Netz des
Netzbetreibers“, und Entnahme und Verbrauch müssen „zeitgleich erfolgen“
(BK8-22/010-A Rn. 117). Hängt der Gerätezähler hinter dem Haushaltszähler und
gibt es eine PV-Anlage, rechnet die App mit den Viertelstunden von Gerät und
Haushaltszähler (ab 90 % des Jahres):

- je Viertelstunde **Netzbezug des Geräts = der kleinere Wert aus seinem
  Verbrauch und dem Bezug am Haushaltszähler**. Sonne und Speicher decken also
  **zuerst den Haushalt**. So rechnet auch die Kaskade ab: Bezug am vorderen
  Zähler minus Bezug am Zähler dahinter (Z1 − Z2);
- der Anteil aus den Viertelstunden gilt für die Jahresmenge aus den
  Ablesungen, eine Zahl für das Jahr.

Ohne eigenen Zählpunkt wählst du in der Karte den **Aufbau des neuen
Zählpunkts**:

| Aufbau | Netzbezug E | dazu |
|---|---|---|
| **In Kaskade (mit Sonnenstrom)**, Vorgabe | der Netzbezug wie oben | Der Sonnenstrom bleibt nutzbar. |
| **Daneben (ohne Sonnenstrom)**, ein Zählpunkt neben dem Haushaltszähler | der ganze Verbrauch des Geräts | Der Haushalt verliert den Sonnenstrom S, der bisher das Gerät deckte: **L = S × (Arbeitspreis des Haushalts − Einspeisevergütung)**, wie der Hebel „Sonnenstrom“ der Flexibilität rechnet. Mit Speicher ist L eher kleiner. |

Daneben gilt Modul 2 = (0,6 × AP + Umlagen) × E − Zusatzkosten − L, und
„lohnt ab“ zählt L zu den Zusatzkosten. Beispiel mit erfundenen Zahlen wie
oben (2027, 9,52 ct, der Zählpunkt muss gebaut werden, Zusatzkosten 126 €):
Wärmepumpe hinter dem Haushaltszähler, 4.000 kWh Verbrauch, davon 500 kWh aus
der Sonne, Arbeitspreis 30 ct, Vergütung 8,2 ct:

| Posten | Rechnung | Ergebnis |
|---|---|---|
| Modul 2 in Kaskade <!-- doc-claim: para14a-pv cascade_total --> | 0,07609 × 3.500 − 126,00 | 140,31 € |
| verlorener Eigenverbrauch <!-- doc-claim: para14a-pv parallel_loss --> | 500 × (30 − 8,2) ct | 109,00 € |
| Modul 2 daneben <!-- doc-claim: para14a-pv parallel_total --> | 0,07609 × 4.000 − 126,00 − 109,00 | 69,35 € |
| lohnt ab daneben <!-- doc-claim: para14a-pv parallel_break_even --> | (151,40 + 126,00 + 109,00) ÷ 0,07609 | 5.079 kWh |

Gegen Modul 1 mit 151,40 € liegt die Kaskade um 11,09 € zurück, der Zählpunkt
daneben um 82,05 €.

**Modul 3 angenommen** *(v3.15.0)*: Trägt ein **Schattenvertrag** am
Zählpunkt, an dem für das Gerät Modul 1 gilt, Zeitfenster für Modul 3 (etwa aus
dem neuen Preisblatt), rechnet die Karte sie mit den Viertelstunden des letzten
vollen Jahres nach, gleich wann der Schatten beginnt. Gibt es mehrere, zählt
der mit dem spätesten Beginn. Das Ergebnis steht in einer **eigenen Zeile
„angenommen“**: Modul 1 mit diesem Modul 3 gegen Modul 2. Es **ersetzt** ein
echtes Modul 3, es kommt nicht dazu. Das Hauptergebnis, die Flexibilität, der
Jahresbericht und die Hebel rechnen weiter nur mit echten Verträgen. Modul 3
gibt es nur zusammen mit Modul 1 und nur mit intelligentem Messsystem
(Rn. 120).

**Dynamischer Tarif nur für das Gerät** *(v3.15.0)*: Die separate Messung
erlaubt „die Inanspruchnahme eines dynamischen Stromtarifs ausschließlich für
den Verbrauch der steuerbaren Verbrauchseinrichtung“ (Rn. 118), mit Modul 2
und ebenso mit Modul 1 an einem eigenen Zählpunkt. Die Karte nennt dazu einen
Betrag:

- Hat der Gerätezähler einen eigenen Vertrag, ein dynamisches Angebot
  (Schattenvertrag) und Viertelstunden: den Unterschied aus „Lohnt sich ein
  dynamischer Tarif?“ für diesen Zähler.
- Sonst, mit Viertelstunden: den **Börsenanteil seines Netzbezugs** im letzten
  vollen Jahr wie unter Flexibilität (nach Verbrauch gewichteter Börsenpreis
  gegen das Monatsmittel, ohne Steuern und Aufschlag).
- Sonst nur den Satz.

## Dynamische Tarife *(v3.1.0)*

Bei einem **dynamischen Tarif** folgt der Arbeitspreis dem Börsenpreis
(§ 41a EnWG). Seit 2025 muss jeder Lieferant einen anbieten; abgerechnet wird
er je Viertelstunde, wofür es ein intelligentes Messsystem braucht.

<!-- doc-claim: dynamic-tariff-card (DynamicTariffDocsTest) -->
**Lohnt sich das? — die Karte „Lohnt sich ein dynamischer Tarif?“** *(v3.15.0)*.
Unter **Kosten & Verträge → Wechsel prüfen** (Strom, ab Stufe „Erfahren“) legt
sie jedes dynamische Angebot auf die **letzten zwölf vollen Monate** und
vergleicht mit dem, was deine Rechnung in denselben Monaten gekostet hat. Ohne
Angebot bietet sie **„Dynamisches Angebot eintragen“** an: das Angebotsformular
mit dem Häkchen **„Dynamischer Tarif (Börsenpreis)“**, dazu der **Aufschlag
je kWh** (alles außer dem Börsenpreis, **mit Steuern**: Netzentgelt, Umlagen,
Steuern, Marge; er steht in der Vertragszusammenfassung des Angebots für deine
Postleitzahl, § 41a Abs. 7 EnWG), der Grundpreis, die Umsatzsteuer auf den
Börsenpreis (Standard 19 %) und, wenn du ihn kennst, **„Messsystem: Mehrkosten
je Jahr“**. **„Börsenpreise laden“** in der Karte holt von SMARD, der Plattform
der Bundesnetzagentur, die Monatsmittel und für Monate mit deinen Viertelstunden
die Preise je Viertelstunde, Monat für Monat mit Fortschritt; nur auf Knopfdruck.
Die Karte **„Börsenstrompreise“** (Stufe „Experte“) lädt weiter die Monatsmittel
oder liest einen SMARD-Download oder eine eigene Liste.

Das Ergebnis ist eine **Spanne mit Annahmen**: drei Kacheln (deine Rechnung,
das Angebot mit Grundpreis und Messsystem, der Unterschied in Worten wie
„spart 75 €“ oder „kostet 70 € mehr“) und darunter, **was die Spanne treibt**:

- **Tagesverlauf.** Monate mit mindestens 90 % deiner Viertelstunden rechnen
  mit deinem Verbrauch je Viertelstunde gegen den Börsenpreis je Viertelstunde.
  Gemeint ist der Verbrauch, den der Vertrag rechnet *(v3.15.1)*: ohne eine
  Wärmepumpe oder Wallbox mit eigenem Vertrag dahinter, bei HT und NT beide
  Zählwerke zusammen
  ([Einzelheiten](../anleitungen/flexibilitaet.md#7-dynamik-check-mit-eigenem-lastgang)).
  Die Börse handelt Deutschland/Luxemburg **seit dem 01.10.2025 in
  Viertelstunden**; davor gab es Stundenpreise, und SMARD liefert dort in allen
  vier Viertelstunden den Stundenpreis. Die Tabelle „Je Monat“ nennt, was galt.
  Monate ohne deine Viertelstunden rechnen mit dem Monatsmittel; ihr Band reicht
  vom gleichmäßigen Tag (Faktor 1) bis zum kleinsten und größten Profilfaktor
  deiner Monate mit Viertelstunden. Hast du keine, rechnet die Karte je Monat
  mit **zwei benannten Lastformen** aus den Börsenpreisen je Viertelstunde des
  Monats: **„gleichmäßig“** (jede Viertelstunde gleich viel, das Monatsmittel)
  und **„abends doppelt“** (von 17 bis 21 Uhr doppelt so viel wie sonst). Beides
  sind Annahmen, an der Karte mit Satz und ⓘ so benannt; ohne die Preise je
  Viertelstunde heißt es „Tagesverlauf unbekannt“, ohne Band.
- **Messsystem.** Ein dynamischer Tarif setzt ein intelligentes Messsystem
  voraus (§ 41a Abs. 2 EnWG). Hat dein Zähler keins (`metering_device` nicht
  `imsys`), rechnet die Karte mit **0 € bis zur Obergrenze** des Messentgelts für
  deinen Jahresverbrauch (§ 30 MsbG) minus der Obergrenze deines heutigen Geräts
  (moderne Messeinrichtung 25 €; bei einem anderen oder unbekannten Gerät die
  ganze Obergrenze); beim **Einbau auf Wunsch** kommen einmalig bis 100 €
  (§ 35 Abs. 1 Nr. 1 MsbG) ins obere Ende. Obergrenzen, nicht der echte Preis;
  ein Betrag am Angebot gilt statt ihrer. Haben HT und NT einer Gruppe dasselbe
  Gerät, gilt es für die Gruppe *(v3.15.1)*.
- **Monate ohne Börsenpreis** (auch nicht in den drei Vorjahren) werden genannt
  und **nicht mitgezählt**; bis v3.14 bekamen sie still den Preis des Vormonats.
  Ebenso Monate, die **nicht oder nur zum Teil abgerechnet** sind *(v3.15.1)*: ohne
  Vertrag, mit Beginn, Ende oder einer Lücke im Monat oder ohne Arbeitspreis an
  einem Teil der Tage. Deine Rechnung kennt dort nur diese Tage, das Angebot den
  ganzen Monat.
<!-- /doc-claim -->

Quelle der Börsenpreise: „Bundesnetzagentur | SMARD.de“, CC BY 4.0; die Nennung
steht an der Karte.

**Ausweichquelle Energy-Charts** *(v3.15.0)*: Antwortet SMARD nicht oder fehlen
Tage, holt derselbe Knopfdruck die fehlenden Preise von Energy-Charts.info
(Fraunhofer ISE). Das sind **dieselben Daten der Bundesnetzagentur**: Die Quelle
schützt vor einem gescheiterten Abruf, sie ist **keine zweite, unabhängige
Messung**. Energy-Charts füllt nur Lücken und ersetzt nie einen gespeicherten
Preis. Stammt ein Preis daher, steht am Monat „aus Energy-Charts“, und unter der
Karte stehen beide Quellen. Bittet eine Quelle um eine Pause, wartet das Laden
eine kurze ab und macht dann weiter; sonst nennt es die Uhrzeit.

```text
Arbeitspreis je Monat = Börsenpreis (Monatsmittel) × (1 + USt) + Aufschlag
Beispiel: 3.000 kWh, Börse 10 ct, USt 19 %, Aufschlag 15 ct, Grundpreis 10 €
          → 3.000 × 26,9 ct + 12 × 10 € = 807 € + 120 € = 927 € im Jahr
```

Für künftige Monate ohne Börsenwert nimmt die App denselben Monat aus dem jüngsten
Jahr mit Preis an und sagt, für wie viele Monate; so bleibt auch ein Wechsel nach
langer Bindung rechenbar. Vergangene Monate reichen höchstens drei Jahre zurück. Ohne Börsenpreise erscheint das Angebot
nicht, sondern ein Hinweis. *(v3.15.0)* Fehlt das Monatsmittel, sind aber die
Viertelstundenpreise des Monats geladen (mindestens 90 %), gilt deren Mittel.
Fehlt ein Monat ganz, nennt der Rückblick ihn unter dem Angebot und zählt ihn
nicht; in der Rangliste für den Wechsel ist das Angebot dann „nicht rechenbar“
und nennt den Monat.

**Was der Check nicht kann.** Ohne Viertelstundenwerte rechnet er mit dem
Monatsmittel, als verteile sich dein Verbrauch gleichmäßig über den Tag.
Abends, wenn viele kochen und heizen, ist Strom meist teurer als im Mittel; wer
dann viel verbraucht, zahlt mit einem dynamischen Tarif mehr, als der Check
zeigt. Wer Verbrauch in günstige Stunden schieben kann — Wallbox, Wärmepumpe,
Speicher —, zahlt weniger. Ein Lastprofil (das Standardlastprofil H25 des BDEW)
nutzt die App bewusst nicht: Es ist ohne Lizenz veröffentlicht; der BDEW stellt
es „der Branche … zur Nutzung in der Strombilanzierung“ bereit (Anwendungshilfe
vom 17.03.2025). *(v3.3.0)*
Liegen für einen Monat mindestens 90 % der Viertelstunden mit deinem Verbrauch
und dem Börsenpreis vor, nimmt der Rückblick stattdessen deinen eigenen
Lastgang ([Dynamik-Check mit eigenem Lastgang](../anleitungen/flexibilitaet.md#7-dynamik-check-mit-eigenem-lastgang));
die Rangliste für den Wechsel rechnet weiter mit dem Monatsmittel.

**Einen dynamischen Vertrag führen.** Hast du einen, trägst du ihn als echten
Vertrag mit **Preisen je Monat** ein: auf der Vertragskarte **„Monatspreise
importieren“** mit einer Datei `Monat;ct/kWh[;Grundpreis]` — etwa
`01.2026;31,42;9,90` je Zeile, aus der Rechnung oder dem Kundenportal. Die
Vorschau nennt die Monate; „Übernehmen“ trägt je Monat einen Arbeitspreis ab
dem Ersten ein. Saldo und Rechnungsprüfung rechnen dann mit diesen Preisen.
Das Häkchen „Dynamischer Tarif“ gibt es nur für Angebote, nicht für echte
Verträge.

<!-- doc-claim: monthly-prices (DynamicTariffDocsTest) -->
**Monate ohne eigenen Preis** *(v3.15.0)*. Fehlt ein Monat, sagt die App, womit
sie rechnet:
- **Vergangener Monat:** mit dem letzten Preis davor. In der Monatstabelle steht
  etwa „Preis von Mai 2025 übernommen“, die Saldo-Karte bittet um den Import.
- **Laufender Monat:** ebenso, „vorläufig mit dem Preis von …“. Sein Preis steht
  meist erst nach dem Monat fest.
- **Künftige Monate** (Prognose, erwarteter Saldo, Werkstatt, Wechsel prüfen):
  mit dem Preis **desselben Monats aus dem jüngsten Jahr mit Preis**, sonst mit
  dem letzten Preis. Das ist eine Annahme: „angenommen: Preis von …“, gezählt
  unter der Tabelle und an der Saldo-Karte.

Verträge mit festen Preisen betrifft das nicht: Dort gilt ein Preis, bis ein
neuer eingetragen ist.
<!-- /doc-claim -->

## Wallbox und Dienstwagen *(v3.1.0)*

Ein Stromzähler mit der Rolle **„Wallbox“** zählt wie jeder andere — als
Subzähler hinter dem Haushaltszähler zieht die App ihn dort ab. Zusätzlich
zeigt seine Verbrauchsansicht die Karte **„Ladestrom-Nachweis
(Dienstwagen)“**: die geladene Menge je Monat mit Preis, als CSV und PDF für
den Arbeitgeber. Schritt für Schritt:
[Ladestrom für den Dienstwagen nachweisen](../anleitungen/ladestrom-nachweis.md).

## Wallbox neu im Verlauf *(v3.13.0)*

**Eine neue Wallbox kennt ihre ersten Winter nicht.** Bis v3.12 nahm die Prognose
für jeden Kalendermonat ohne Vorgeschichte das Mittel aller gemessenen Monate, nach
einem Sommer also zu wenig für den Winter.

<!-- doc-claim: wallbox-arrival -->
**Seit v3.13.0 rechnet die Prognose der Wallbox solche Monate nach einer Annahme:**
Ein E-Auto braucht je Grad unter 20 °C rund 1 % mehr Strom, gefahren wird gleich viel.
Die Grade kommen aus dem Klimanormal (sonst aus deinen eigenen Tagestemperaturen), die
Höhe aus den gemessenen Monaten. Quelle: Lee, Song, Lim, Park (2024), Energy
Conversion and Management 306, 118289: bei −15 °C 35,4 % mehr Energie als bei 24 °C,
am sparsamsten zwischen 20 und 30 °C. Kennt der Zähler einen Monat nur verteilt
(seltene Ablesungen) und gibt es Ladevorgänge aus evcc, kommt der Monat aus den
Ladevorgängen. Nötig sind drei gemessene Monate und Temperaturen für jeden
Kalendermonat (ohne sie bleibt es beim Mittel); die Prognose nennt die Monate, die so
entstehen.

**Der Zähler vor der Wallbox rechnet weiter mit den Monaten davor**, in denen das Auto
fehlt. Gebaut ist, dass diese Monate den Netzbezug der Wallbox desselben Kalendermonats
bekommen (ohne den Sonnenanteil der Ladevorgänge aus evcc); am Prüfhaushalt hat das
seine Prüfung nicht bestanden. Ein Hinweis sagt es und schlägt eine Zäsur am Tag des
Einbaus vor ([Glossar: Zäsur](09-glossar.md)). In der Kaskade (vorn die Wärmepumpe,
dahinter der Haushalt) gilt der Hinweis auch für den Haushaltszähler: Die Wallbox
hängt dort am vorderen Zähler, steckt aber im Haushalt. Die Hinweise stehen zwei Jahre
ab dem Einbau, also ab dem Einbaudatum am Wallbox-Zähler.

## Wärmepumpe nach dem Wetter *(v3.13.0, noch nicht freigeschaltet)*

**Der Strom einer Wärmepumpe folgt dem Wetter, die Prognose rechnet ihn bisher wie
Haushaltsstrom:** mit dem Saisonprofil der gemessenen Jahre. Nach einem milden
Winter liegt sie deshalb zu niedrig, nach einem kalten zu hoch.

**Welche Zähler dem Wetter folgen**, entscheidet eine Stelle (`UtilityWeather`), nur an
Feldern, nie am Namen:

| Zähler | folgt dem Wetter |
|---|---|
| Rolle **Wärmepumpe**, eigener Zähler (neben oder hinter dem Haushalt) | ja |
| **Kaskade:** vorderer Zähler mit der Rolle Wärmepumpe, Haushalt dahinter | ja, gerechnet wird der **Rest** (die Menge, die sein Vertrag rechnet), nicht der ganze Zähler |
| **Hauptstromzähler**, wenn die Heizung mit Strom läuft (Haushalt › Gebäude) und es keinen eigenen Wärmepumpenzähler gibt | ja; bei mehreren Zählern ohne Elternzähler keiner (die App rät nicht) |
| **Gruppe** (etwa HT/NT einer Wärmepumpe) | ja, wenn alle Mitglieder es tun |

**Gebaut ist derselbe Weg wie beim Gas:** Heizmodell aus Gradtagen und Tagen (auch über
Ablesungsabstände), Klimanormal statt Wetterglück, Gütesperre, Band. Dazu wählt die
Rechnung die Heizgrenze selbst, wenn der Zähler keine eigene hat, und nimmt für
Prognose und Saldo dieselbe Kalibrierung am jüngsten Niveau.

**Anders als beim Gas** rechnet das Klimanormal der Wärmepumpe mit dem **Trend der
Temperatur**: Das Mittel der dreißig Jahre lag an zehn Wetterstationen des DWD die
Gradtage des Folgejahrs **9 bis 12 % zu hoch**, mit dem Trend 2 bis 3 %
([Messung](../entwicklung/messung-temperaturtrend.md)). Die
**HT/NT-Gruppe** einer Wärmepumpe rechnet **ein** Modell und verteilt es nach den
Anteilen ihrer Zählwerke je Kalendermonat; Gruppe = HT + NT bleibt.

**Angezeigt wird es erst, wenn es seine Prüfung besteht.** Gemessen wird an einem
Prüfhaushalt mit eigener Physik, der nicht aus dem Modell der App stammt, gegen vorab
festgelegte Schwellen (Werkzeug `tools/rueckrechnung.php`, [Tests](../entwicklung/tests.md)).
In v3.13.0 schafft die Rechnung sie noch nicht; Prognose, Band und „Erwartet bei
Abrechnung“ bleiben beim Saisonprofil, und **ein Hinweis sagt es** in der Prognose, an
der Saldo-Karte und in der Werkstatt.

**Mindestens nötig**, wenn sie freigeschaltet ist: 8 gemessene Monate oder 8 Abstände
zwischen Ablesungen ab 20 Tagen, darunter ein Winter- und ein Sommermonat, dazu ein
Standort für das Klimanormal. Darunter bleibt das Saisonprofil, der Hinweis nennt, was
fehlt (zeigen statt raten).

**Bekannte Grenze:** Das Modell ist linear. In einem sehr kalten Winter sinkt die
Arbeitszahl, und ein Heizstab springt an; dann liegt es eher zu niedrig.

## Typische Stolpersteine

- **Erwartung einer Temperaturkorrelation.** Bei reinem Haushaltsstrom
  ist eine schwache/keine HGT-Kopplung normal — kein Fehler.
- **Wärmepumpen-Strom** vermischt Heiz- und Haushaltsstrom. Wer das
  trennen will, legt einen zweiten Zähler mit der Rolle „Wärmepumpe
  (Heizstrom)“ an, meist als Subzähler. Mit einem Wärmemengenzähler dazu
  rechnet die App die Jahresarbeitszahl
  ([Heizwärme](15-waerme.md#7-jahresarbeitszahl-der-wärmepumpe-v310)).
- **Zwei Verträge für ein HT/NT-Paar.** Ein Zählwerk mit eigenem Vertrag und
  zugleich ein Gruppenvertrag im selben Zeitraum lehnt die App ab — sonst
  zählten Grundpreis und Verbrauch doppelt. Den alten Vertrag vorher beenden.

[← Gas](01-gas.md) · [Wasser →](03-wasser.md)
