# Was wäre wenn? Die Prognose-Werkstatt

**Deutsch** · [English](../en/anleitungen/was-waere-wenn.md)

[← Kompendium-Index](../README.md)

Was zahlen wir heute? Was schaffen wir ohne Geld? Wie setzen wir ein Budget am
besten ein? Die **Prognose-Werkstatt** beantwortet solche Fragen mit deinen
eigenen Zahlen, seit **v3.15.0** für das ganze Haus in drei Stufen: **Heute**,
**Sofort sparen**, **Investieren**. Gerechnet wird auf deinem Server, mit
deinem Heizmodell, deinen Verträgen und deinen Preisen. Nichts verlässt dein
Gerät, bis du selbst einen Bericht als PDF weitergibst.

> **In einer Minute:** Auswertungen → **Prognose** öffnen (auch in der Stufe
> Einsteiger). Oben steht **„Was können wir sparen?“** mit drei Stufen: **Heute**, **Sofort sparen**,
> **Investieren**. Tippe eine Stufe an, zieh einen Regler und sieh zu, wie sich der Betrag im Monat ändert.
> Darunter steht je Zähler die **Prognose im Detail** mit „Was wäre wenn“ (Temperatur, Preis, CO₂-Preis).

---

## 0. Was können wir sparen? Die Werkstatt in drei Stufen (seit v3.15.0)

**Eine Seite, drei Fragen:** Was zahlen wir heute? Was schaffen wir ohne Geld? Wie setzen wir ein Budget am besten
ein? Die Treppe oben zeigt den **Betrag im Monat** je Stufe und ist zugleich der Weg: Tippe eine Stufe an, dann
öffnet sie sich. Über allen Stufen stehen **Winter** (normal, kalt, mild), **Wohnen** (Eigenheim, Miete) und
**Ansicht** (Einfach, Experte).

| Stufe | Was du siehst | Was du einstellst |
|---|---|---|
| **1 Heute** | Betrag im Monat und je Energie, Menge im Jahr | Heizflächen („Wie heizt euer Haus?“), fehlt sie: Wohnfläche und Baujahr mit **Speichern** |
| **2 Sofort sparen** | je Hebel die Ersparnis im Monat, die Summe | Räume kühler, Warmwasser, Dauerverbrauch, Wäsche an die Leine, Wasser, günstigerer Vertrag; wo es passt **vorhandene Hybridheizung einstellen**, **Wärmepumpe besser einstellen**, ein **neuer Preis für Heizöl oder Pellets** und **§ 14a anmelden** |
| **3 Investieren** | drei Vorschläge, „Unser Monat“, Durststrecke | Rahmen (mit oder ohne Sparen, Erspartes oder Kredit, Budget höchstens), was infrage kommt (auch eine Pelletheizung), **Selbst daran drehen** |

- **Alles rechnet der Server**, die Seite rechnet nichts nach. Die Beträge in der Treppe, in den Hebeln und in den
  Vorschlägen gehen in ganzen Euro auf. *(v3.15.0)* **„… € weniger im Monat“** ist der Unterschied im Jahr ÷ 12,
  gerundet: 85,82 € im Jahr sind 7 € im Monat, auch wenn die gerundeten Stufen 349 € und 341 € zeigen. Die Hebel einer
  Stufe ergeben diesen Betrag, auf der Seite wie im Bericht. **Stufen und Unterschiede sind je für sich gerundet und
  können um 1 € auseinanderliegen**, ebenso die Zeile „Auffüllen“ unter „Unser Monat“ (Stufe 3 plus das, was aufs Ersparte zurückgeht).
- **Die Investition zählt gegen Stufe 2**, nie gegen heute: Sparen schönt keine Anschaffung.
- **Suche abbrechen** *(v3.15.1)*: Dauert die Suche nach Vorschlägen zu lange, brich sie mit **Abbrechen** ab. Die Seite steht
  dann ohne Vorschläge da, **Selbst daran drehen** rechnet weiter. Unter „Vorschläge“ startet **Erneut versuchen** die Suche
  neu, ein anderes Budget oder ein anderer Rahmen ebenso.
- **Werte mit Herkunft:** Unter **„Preise und Werte, alle vorbelegt“** trägt jedes Feld eine Marke: gemessen, aus
  eurem Haus, Richtwert mit Stand, Annahme der App, eigener Wert oder **fehlt**. Was fehlt, bleibt leer, die App setzt
  keine eigene Zahl ein. Ein eigener Wert hat „zurück zum Vorschlag“.
- **Günstigerer Vertrag** nimmt das beste Angebot aus „Wechsel prüfen“. Ohne Angebot steht dort nur der Weg dorthin.
- **§ 14a** *(v3.15.0)*: **„§ 14a anmelden“** erscheint in Stufe 2, wenn eine Wärmepumpe oder Wallbox noch kein Modul hat
  (Modul 1 hinter dem Haushaltszähler, an einem schon vorhandenen eigenen Zählpunkt das Bessere aus Modul 1 und 2). Der
  Netzbetreiber darf das Gerät bei Engpässen drosseln. Eine **neue Wärmepumpe oder Wallbox**
  bekommt § 14a in Stufe 3 von selbst, Modul 2 nur mit eingetragenem Umbau. **Modul 1 zählt je Zählpunkt
  (Marktlokation) nur einmal:** Geräte hinter dem Haushaltszähler teilen es, ein Gerät mit eigenem Zählpunkt bekommt es
  dort noch einmal. Den **Netz-Arbeitspreis** nimmt die Werkstatt aus dem Modul-1-Betrag eines Vertrags (der Rechenweg nennt ihn),
  sonst fehlt er unter „Preise und Werte“. Rechnung wie die Karte [Modul 1 oder 2?](../verstehen/02-strom.md#modul-1-oder-2-v3150).
- **Mit der Tastatur** *(v3.15.1)*: Nach jeder Eingabe bleibt der Fokus am Regler, Feld oder Knopf, auch wenn die Seite
  dabei neu zeichnet. Verschwindet der Knopf mit dem Druck, etwa „zurück zum Vorschlag“, geht er auf das Feld daneben.
- **Variante merken:** bis zu drei Varianten nebeneinander, grün ist der beste Wert je Zeile.
- **Bezahlt:** „nach 8 Jahren und 6 Monaten“; trägt sich eine Wahl vom ersten Monat an (etwa mit Kredit ohne
  Erspartes), steht dort **„ab dem ersten Monat günstiger“**.
- **Kredit über 20 Jahre hinaus** *(v3.15.1)*: Was nach 20 Jahren noch offen ist, zieht die Werkstatt vom Plus ab und nennt
  es. So sind Laufzeiten vergleichbar. „Bezahlt“ rechnet über den ganzen Kredit, darum kann „ab dem ersten Monat
  günstiger“ neben einem kleinen oder negativen Plus stehen.
- **Nichts investiert:** „Unser Monat“ zeigt „Heute“ und, wenn Stufe 2 etwas ändert, **„Nach dem Sparen“**.
- **Mieter** sehen in Stufe 3 nur das Balkonkraftwerk; Geräte und Vertrag stehen in Stufe 2. *(v3.15.1)* Steht in den
  Einstellungen **„Ich wohne: zur Miete“**, beginnt die Werkstatt mit **Miete**. Was du unter **Wohnen** selbst antippst,
  geht auf diesem Gerät vor.
- **Strom zweimal:** Hat eine Wärmepumpe einen eigenen Vertrag hinter dem Hauptzähler, heißt ihre Zeile
  „Strom (Wärmepumpe)“, auf der Seite wie im Bericht.

**Experte** ist dieselbe Seite eine Ebene tiefer, Eingaben und Beträge bleiben beim Wechsel:

- **Stufe 1:** Heizlast, Umschaltpunkt, Heizkurve, Zähler einzeln und Wetterjahr, dazu das **Modell der Prognose**
  und die **Kurve des Heizmodells** und die Leistung einer vorhandenen Wärmepumpe. *(v3.15.0)* **Stufe 1 zeigt das Haus,
  wie es ist:** Die Hebel von Stufe 2 und die Wahl in Stufe 3 ändern dort nichts. Die Heizlast ist dieselbe Zahl wie der
  Vorschlag für die Leistung einer neuen Wärmepumpe, auf der Seite, im Bericht und für die KI.
- **Stufe 2:** die Zahl neben jedem Regler, eigene Maßnahmen, Preis von Hand und ein **bestimmtes Angebot** aus
  „Wechsel prüfen“ statt des günstigsten. *(v3.15.1)* **Weniger Strom** in einer eigenen Maßnahme meint den Haushalt: Eine
  Wärmepumpe mit eigenem Vertrag spart nicht mit, auch wenn sie hinter dem Hauptzähler hängt. Ohne eigenen Vertrag kennt
  die App ihren Anteil nicht, dann sinkt ihr Strom mit. **Preis von Hand ohne Grundpreis:** Er bleibt wie heute, der
  heutige steht blass im Feld; eine eingetragene 0 ist 0 €.
- **Stufe 3:** alle Annahmen mit Herkunft, warum andere Kombinationen ausschieden, der Betrieb einer neuen
  Hybridheizung („so oft wie möglich“), das **Smart Meter** einer neuen PV (ohne gilt die Grenze von 50 % der Einspeisung nach dem EEG 2027; nur in Deutschland),
  das **E-Auto** (Strom je 100 km, Laden, gesparter Kraftstoff, Mehrkosten), neue Heizflächen als größere Heizkörper
  oder Fußboden und **„Geld über die Jahre“**: Preisentwicklung je Energie, Wartung, Abzinsung und Ersatz des Speichers.
- **Ergebnis:** **„So setzt sich Stufe 3 zusammen“** mit dem Rechenweg wie im Bericht, das Bild **„Was bringt jeder
  weitere Euro?“** und darunter **„Alle Kombinationen“** zum Aufklappen, eine Liste, sortierbar nach Anschaffung,
  Ersparnis, Plus und „bezahlt“. Unter „Wie sicher ist das?“ lassen sich die **„Streuungen einstellen“**; Größen, die bei dieser Wahl nichts
  ändern, nennt ein Satz unter dem Bild.

Ein Betrag eines Hebels zeigt angetippt seinen Rechenweg. Jeder eigene Wert zählt oben in „n eigene Werte“ mit.

**CO₂-Preis ab 2028** *(v3.15.0)*: Ab 2028 löst der europäische Emissionshandel für Gebäude (ETS2) den festen CO₂-Preis
ab, wie hoch er wird, steht noch nicht fest. Steht unter **Einstellungen → Rechnen** ein **„Szenario: CO₂-Preis“** (derselbe
Wert wie das Feld „CO₂-Preis ab 2028“ der Prognose), rechnet die Werkstatt damit: Ab Januar des Szenariojahrs kostet jede
kWh Gas und Heizöl den Aufschlag der Prognose mehr (bei einem niedrigeren Preis weniger), in jedem Jahr des Verlaufs, ohne
und mit der Investition. Das tragen **„bezahlt nach“**, das Plus nach 20 Jahren, die Vorschläge und „Wie sicher ist das?“
(dort als fester Weg ohne Streuung). Der Satz oben im Ergebnis sagt dann „zu Preisen von heute“ und nennt den Monat ab dem
Szenariojahr, mit Kredit den Unterschied „jeden Monat … als zu Preisen von heute“; trifft der Aufschlag beide Seiten gleich,
bleibt er wie ohne. Die Beträge im Monat bleiben bei den Preisen von heute; unter den Bildern steht je
Seite **„davon CO₂-Preis ab 2028 (150 €/t): … im Jahr“**, im Bericht in den Kapiteln 5 und 7. Im Experten steht der Wert
unter „Geld über die Jahre“ als **„CO₂-Preis im Szenario“** und „Szenario ab Jahr“: Ein eigener Wert gilt nur für diese
Rechnung und ist markiert, dauerhaft für Prognose und Werkstatt setzt du ihn in den Einstellungen. Ohne Eintrag rechnet
die App ab dem ersten Jahr ohne veröffentlichten Preis mit dem zuletzt veröffentlichten weiter
([CO₂-Preis](../verstehen/16-co2-preis.md)).

**Bericht als PDF:** Auf jeder Stufe steht der Knopf **„Bericht als PDF“**. Der Server rechnet mit genau den Eingaben
der Seite und setzt daraus ein PDF, **dieselben Zahlen wie auf der Seite**. **Ausführlich** (Vorgabe) hat neun Kapitel
und einen Anhang: Auf einen Blick, Euer Haus heute, Sofort sparen, Investieren, Euer Geld, Wie sicher ist das?, So haben
wir gerechnet (jede Formel mit den Zahlen eures Hauses), Annahmen und Quellen, Nächste Schritte (was ein Fachbetrieb
klären muss, Fragen fürs Angebot), dazu Monatstabellen und Begriffe. **Kurz** sind die Kapitel 1 bis 5. Jede Seite
nennt das Datum, mit einem geladenen Beispiel auch **„Beispielhaushalt“**. Der Bericht ist eine Rechnung mit euren
Daten, keine Beratung. In der Demo liegt er nur für den Anfang der Seite bereit.

**Vorschlag der KI** *(v3.15.0)*: Hat ein [KI-Assistent](ki-assistent.md#werkstatt) der Werkstatt etwas vorgeschlagen,
steht oben eine Karte mit seinem Satz, der Auswahl und den Beträgen. **Ansehen** stellt den Vorschlag unten in den
Vergleich der Varianten, gerechnet mit euren übrigen Eingaben; **Übernehmen** setzt die Eingaben der Seite, bei
Technik fürs eigene Haus auch **Wohnen** auf Eigenheim, **Verwerfen** lehnt ihn ab. Gespeichert wird dabei nichts, ohne Klick ändert sich nichts. Im Beispielhaushalt „Schaufenster“ steht ein
vorbereiteter Vorschlag, gekennzeichnet als **Beispiel, ohne KI**.

Die Werkstatt ersetzt keine Planung durch einen Fachbetrieb: Heizlast nach Norm, hydraulischer Abgleich, Förderung,
Dach und Zählerschrank klärt er (Abschnitt „Was ein Fachbetrieb klären muss“). Die Anfrage dahinter steht in der
[API-Referenz](../referenz/api.md#post-apiforecastscenariostages--werkstatt-in-drei-stufen-v3150).

---

## 1. Was mit v3.15.0 entfallen ist

Bis v3.15.0 stand unter den drei Stufen die **Werkstatt je Zähler** mit Reglern, Beispielszenarien und dem Einstieg
**„Was überlegst du?“**. Seit v3.15.0 gibt es beides nicht mehr: **Jeder ihrer Hebel hat in den drei Stufen einen
Platz.**

| Bis v3.15.0 (je Zähler) | Seit v3.15.0 |
|---|---|
| Winter kalt oder mild | Schalter **Winter** über allen Stufen |
| Raumtemperatur, Sparen, Grundlast, Wasser, Warmwasser | Stufe 2 **Sofort sparen** |
| Jahresarbeitszahl der Wärmepumpe, Brennstoffpreis | Stufe 2: **Wärmepumpe besser einstellen**, **neuer Preis für Heizöl oder Pellets** |
| Tarif: laufender Vertrag, Angebot, günstigstes Angebot | Stufe 2 **Günstigerer Vertrag**, als Experte ein bestimmtes Angebot |
| Eigene Maßnahmen mit Prozent | Stufe 2 als Experte: eigene Maßnahmen |
| Dämmung, Heizungstausch, PV, Speicher, E-Auto | Stufe 3 **Investieren** (E-Auto als Experte) |
| Prognosemodell und Heizkurve | Stufe 1 als Experte |
| Budget mit der besten Kombination | Stufe 3: Rahmen mit Budget, drei Vorschläge, als Experte die Liste aller Kombinationen |

**Ohne Ersatz entfallen**, weil die drei Stufen dieselbe Frage anders beantworten:

- **Szenarien speichern, laden und vergleichen:** **Variante merken** hält bis zu drei Varianten nebeneinander.
- **Ergebnis als Bild, Monatswerte als CSV:** Der **Bericht als PDF** trägt Ergebnis, Rechenweg und Monatstabellen.
- **Rangliste „Was bringt am meisten?“ und Optimierung unter dem Budget:** Stufe 2 nennt je Hebel die Ersparnis im
  Monat, Stufe 3 rechnet jede Kombination im Rahmen und schlägt drei vor.
- **Prognosemodelle im Vergleich:** Als Experte wählst du das Modell in Stufe 1 und siehst die Treppe damit.
- **Beispielszenarien zum Anklicken:** Die Stufen beginnen mit deinen Zahlen, ein Beispiel braucht es nicht mehr.

**Was bleibt:**

- **Gespeicherte Szenarien** aus der Zeit vor v3.15.0 hängt der **Jahresbericht** weiter an (Druckansicht,
  „Szenario anhängen“).
- **Alte Lesezeichen** führen weiter: `#/forecast/print` auf die Seite Prognose; `#/forecast?preset=cold_winter` und
  `?preset=mild_winter` stellen den Schalter Winter, jedes andere Beispiel öffnet die Seite, wie sie ist.
- **Prognose im Detail** je Zähler unter den drei Stufen, mit „Was wäre wenn“: Temperaturversatz, Preisfaktor,
  Modell, Horizont und CO₂-Preis ab 2028.
- **Die Rechnung je Zähler** bleibt am Server: Die KI nutzt sie mit `run_scenario`, die Rechnung über das ganze Haus mit
  `run_house_scenario` (Abschnitte 6 bis 6c).

---

## 6. Szenario je Zähler: so rechnet der Server

Diese Rechnung nutzt seit v3.15.0 die KI (`run_scenario`), und der Jahresbericht druckt mit ihr ein gespeichertes
Szenario. Bis v3.15.0 rechnete so die Werkstatt je Zähler; wo unten „die Werkstatt“ steht, ist diese Rechnung gemeint.
Die Werkstatt in drei Stufen rechnet über das ganze Haus (Abschnitte 0, 6d und 6e).

**Eine Quelle.** Der Ausgangsfall ist die Prognose der nächsten zwölf Monate
mit allen ihren Regeln: Klimanormal, Heizmodell, Analyse-Zäsur, Verträge
tagesgenau, Abschläge nach Plan. Die Menge je Monat schätzt er seit v3.10.0
wie die Saldo-Karte (je Tag, mit dem Kalibrierfaktor der Karte); Werkstatt und
Saldo-Verlauf zeigen so dieselben Monatskosten. Bis v3.9 nahm er die
Monatsmengen der Prognose, bei schlecht passendem Heizmodell rund ein Zehntel
daneben ([Grundlagen §10](../verstehen/00-overview.md#saldo-aus-einem-guss-seit-v3100)).
Deshalb heißt die Zeile des Ausgangsfalls „Wie die Saldo-Karte (kalibriert)“.
Die Tabelle „Prognose im Detail“ auf derselben Seite zeigt weiter die Prognose
ohne Kalibrierfaktor; liegen beide mindestens 2 % auseinander, sagt ein Satz
darunter, um wie viel.
Die Werkstatt ändert nur Mengen — und beim Tarif Preise. Die Kosten eines Monats
sind in der Prognose eine lineare Funktion der Menge (Arbeitspreis × Menge +
Grundpreis − Boni); genau diese Funktion bewertet auch die Szenario-Mengen.
Ohne Änderung kommt deshalb auf den Cent der Ausgangsfall heraus.

**Heizanteil.** Das Heizmodell beschreibt den Verbrauch als a × Heizgradtage
+ c × Tage. Der heizabhängige Teil eines Monats ist a × HGT; nur er reagiert
auf Winter, Raumtemperatur und Dämmung. Sommermonate ohne Heizgradtage
ändern sich dadurch nicht.

**Raumtemperatur.** Ein Grad weniger im Raum senkt die Heizgrenze um ein Grad.
Die Werkstatt nimmt die Heizgradtage bei der verschobenen Grenze aus dem
Klimanormal (sonst aus deiner Temperaturhistorie) und multipliziert die
Differenz mit a — dein eigenes Modell, keine Faustregel; dieselbe Überlegung
wie beim Temperaturversatz der Prognose seit v2.8.0. *(v3.15.0)* **Die Spanne**
(„üblich … bis …“) rechnet dieselbe Heizwärme mit der Heizgrenze ± 1 Grad, mit und
ohne Heizmodell.

**Maßnahmen wirken nacheinander.** Zweimal 30 % weniger Heizwärme lässt
0,7 × 0,7 = 49 % übrig, spart also 51 %, nicht 60 %. Die Rangliste rechnet jede Maßnahme
allein, die Kombination rechnet sie zusammen.

**Tarif.** Ein Angebot wird mit derselben Preisregel wie in der
[Wechselentscheidung](../referenz/ansichten.md#wechselentscheidung) gerechnet:
Arbeitspreis × Menge + Grundpreis je Monat, Bonus nicht eingerechnet. Beim
Wasser (drei Preisbestandteile) bleibt der laufende Vertrag. *(v3.15.1)* **Was neben
dem Grundpreis fest ist, zählt auf beiden Seiten:** Die Reduzierung nach § 14a (Modul 1)
bleibt bei jedem Lieferanten, Leistungs- und Messpreis der Fernwärme sind die des
Angebots oder, wenn es keine nennt, die von heute. Ein Angebot mit deinen heutigen
Preisen ergibt also genau 0 € Unterschied. Das gilt auch in den drei Stufen.

**Modelle.** *Witterungsbereinigt* ist die Prognose. *Wie im Vorjahr* nimmt
die gemessenen Monate ein Jahr früher (Tagesrate × Tage); fehlt ein Monat,
füllt ihn die Prognose, und die Werkstatt sagt, wie viele. *Trend* schreibt
das Vorjahr mit der Veränderung zum Jahr davor fort, höchstens ± 25 % — und
nur mit zwei vollen Jahren Messung. Das Unsicherheitsband gehört zum
Prognosemodell.

**Abschlag.** Mit laufender Abrechnungsperiode (F1030) wie der Vorschlag im
Vertragsstatus: heutiger Abschlag + erwarteter Endsaldo ÷ verbleibende
Monate. Sonst ein Zwölftel der Jahreskosten, aufgerundet. Mit einem Abschlag
alle zwei oder drei Monate gelten die Beträge je Rate; *(v3.14.0)* ebenso bei
genannten Terminen ohne Rhythmus (etwa vier im Jahr): „je Termin“, und der
laufende Abschlag verschiebt sich je Rate um die Mehr- oder Minderkosten von
zwölf durch die Zahl der Termine Monaten (bei vier Terminen drei Monate).

**Saldo zur nächsten Abrechnung.** Der bisher gemessene Saldo der laufenden
Abrechnungsperiode plus die Prognosemonate bis zu ihrem Ende (Kosten −
Abschlag), der letzte Monat anteilig.

**CO₂.** Verbrauch × der Faktor, mit dem die Verbrauchsansicht der letzten
zwölf Monate gerechnet hat.

## 6a. Heizöl und Pellets (seit v3.12.0)

**Ausgangsfall ist die Prognose des Tanks, unverändert.** Die Menge je Monat
kommt aus der Prognose, die Kosten aus dem gleitenden Durchschnittspreis im
Tank. Abschlag und Abrechnung gibt es bei Lieferungen nicht.

- **Heizanteil aus dem Tankbuch.** Die App verteilt Lieferungen mit
  „je Heizgradtag × HGT + je Tag × Tage“ auf die Tage. Der Heizanteil eines
  Monats ist der erste Teil durch die Summe. Winter, Raumtemperatur, Dämmung
  und Warmwasser rechnen damit wie beim Gas.
- **Brennstoffpreis ± %:** Kosten = Menge × Preis × (1 + %). Die Menge bleibt.
- **Tank leer am, nachfüllen ab:** Vom Bestand heute Tag für Tag mit der Menge
  des Szenarios. Nachfüllen heißt, die Warnschwelle des Tanks ist erreicht
  (Einstellung `tank_warn_pct`). Künftige Lieferungen kennt die Rechnung nicht.
- **Heizungstausch: eine zweite Rechnung über dieselbe Wärme.** Wärme =
  Brennstoff × Nutzungsgrad des alten Kessels. Eine Wärmepumpe braucht Wärme ÷
  Jahresarbeitszahl an Strom, eine Pelletheizung Wärme ÷ ihren Nutzungsgrad an
  Pellets. **Seit v3.13.0 verteilt sich die Arbeitszahl nach dem Wetter auf die
  Monate:** im Winter kleiner, im Sommer größer, die Jahresarbeitszahl bleibt genau
  deine Eingabe (Strom im Jahr = Wärme ÷ JAZ). Die Form kommt aus der Leistungszahl
  nach Carnot zur mittleren Außentemperatur des Monats im Klimanormal, mit der
  Vorlauftemperatur einer Heizkurve für Heizkörper (Teillastpunkte der DIN EN 14825,
  Mitteltemperatur: 52 °C bei −7 °C bis 30 °C bei +12 °C) und 55 °C für Warmwasser;
  angenommen ist eine Luft/Wasser-Wärmepumpe. Misst ein Wärmezähler im Haushalt eine
  Wärmepumpe, nimmt die Werkstatt deren gemessene Arbeitszahl je Monat. Ohne
  Klimanormal gilt die Arbeitszahl das ganze Jahr gleich. Leere Felder rechnen mit genannten
  Beispielwerten, keinen Richtwerten. Die Kosten für den Einbau sind nicht
  eingerechnet, mit eingetragenen Kosten nennt die Werkstatt die Amortisation.
- **Nach dem Tausch kein Tank, kein Mengenvergleich** (seit v3.15.0): Die neue
  Heizung hat keinen Tank, die Karte „Tank“ und „Tank leer am“ fallen weg.
  „Monat für Monat“ zeigt die Kosten je Monat in € statt der Mengen, denn eine kWh
  Heizöl und eine kWh Strom sind nicht dasselbe. Aus demselben Grund stehen weder
  „Verbrauch“ auf der Karte noch eine Menge in der Zeile „Heizungstausch“ der
  Rangliste.

<!-- doc-claim: werkstatt-heat-pump-example (ScenarioDeliveryTest) -->
```text
Heizöl im Jahr   1.000 kWh
Wärme            1.000 kWh × 0,9 = 900 kWh
Strom            900 kWh ÷ 3 = 300 kWh
Kosten           300 kWh × 30 ct = 90,00 €
```

## 6b. PV (seit v3.12.0)

**Ein Modell des ganzen Haushalts über Erzeugung, Einspeisung und Netzbezug.**
Grundlage ist ein gemessenes Jahr, kein Wetter-Modell. Prognose und Saldo
ändern sich dadurch nicht.

- **Mit Viertelstunden ein Wert.** Gibt es ein volles Kalenderjahr
  Viertelstunden für Erzeugung, Einspeisung und Netzbezug, rechnet die Werkstatt
  jede Viertelstunde nach.
- **Ohne Viertelstunden eine Spanne.** Dann ist offen, ob Sonne und Verbrauch
  zur selben Stunde anfallen. **Untere Grenze:** Der zusätzliche Sonnenstrom
  geht ganz ins Netz, der Speicher bleibt leer. **Obere Grenze:** Jeder Tag ist
  wie das Mittel des Monats, der Speicher lädt einmal am Tag. Die Zahlen nennen
  die Mitte.
- **Anlage größer:** Mehr Sonne deckt erst den Netzbezug, der Rest geht ins
  Netz. Je Monat höchstens die Mehrerzeugung, der Netzbezug und
  „% × selbst genutzt“.
- **Eigenverbrauch ± %:** Verbrauch wandert innerhalb des Tages in die Sonne.
  Der Bedarf bleibt gleich, höchstens Einspeisung und Netzbezug wandern.
- **Speicher dazu:** lädt nur aus Sonnenstrom, der sonst ins Netz ginge, und
  nie über seine Kapazität. Wirkungsgrad 90 % (genannte Annahme), mit
  Viertelstunden dazu eine Leistung von halber Kapazität je Stunde. Ein
  vorhandener Speicher arbeitet wie gemessen.
- **Kosten und Erlös:** Netzbezug × Arbeitspreis des Stroms je Monat,
  Einspeisung × Vergütung. Der Grundpreis ändert sich nicht und fehlt.
  Autarkie wie in der PV-Übersicht.
- **Stromkosten netto** sind Netzbezug minus Erlös der Einspeisung. Ist der Erlös
  größer, nennt die Werkstatt seit v3.15.0 einen **Überschuss** („86,72 €
  Überschuss“) statt eines Betrags mit Minus; die Kurve „Kosten kumuliert“ sinkt
  dann unter null, ein Satz darunter sagt, was das heißt. Die Tabelle „Das Jahr
  Monat für Monat“ ist am Telefon zugeklappt.

<!-- doc-claim: werkstatt-pv-month-example (ScenarioPvTest) -->
```text
Ein Monat mit 30 Tagen: Erzeugung 500 kWh, Einspeisung 300 kWh, Netzbezug 200 kWh
Anlage + 50 %:  untere Grenze Einspeisung 550 kWh, Netzbezug 200 kWh
                obere Grenze  Einspeisung 450 kWh, Netzbezug 100 kWh
Speicher 5 kWh: obere Grenze  geladen 150 kWh, entladen 135 kWh,
                              Einspeisung 150 kWh, Netzbezug 65 kWh
```

## 6c. Das ganze Haus (seit v3.15.0)

**Heizung, Strom und PV zusammen.** Die Werkstatt je Zähler rechnet eine Art.
Die Haushaltsrechnung rechnet das Haus: Was kostet eine Wärmepumpe statt der
Gasheizung, wenn ihr Strom aus deinem Stromvertrag und von deiner PV kommt? Sie
liest nur und ändert nichts.

**Seit v3.15.0 ohne eigenen Einstieg:** „Was überlegst du?“ ist mit der Werkstatt je Zähler entfallen, dieselben
Fragen beantwortet die Werkstatt in drei Stufen. Die Haushaltsrechnung bleibt am Server; die KI liest sie mit
`run_house_scenario`. So rechnet sie:

- **Ein Normaljahr.** Januar bis Dezember mit dem Klimanormal, die PV auf
  normaler Sonne. Mengen und Preise kommen aus der Prognose deiner Zähler und
  aus den laufenden Verträgen der nächsten zwölf Monate. **Heute ist dieselbe
  Zahl wie in der Rechnung je Zähler (Abschnitt 6).**
- **Heizungstausch auch bei Gas.** Wärme = Brennstoff × Nutzungsgrad, Strom der
  Wärmepumpe = Wärme ÷ Arbeitszahl des Monats (im Jahr genau deine JAZ). Nach dem
  Tausch bleibt beim Gas der Grundpreis, außer du meldest den Anschluss ab.
- **Strom aus deinem Vertrag.** Die Wärmepumpe kostet den Preis deines
  Stromvertrags am Hausanschluss. **Fehlt ein Preis, nennt die Rechnung keinen
  Betrag**, die Mengen bleiben.
- **Die PV deckt einen Teil.** Mit Viertelstunden rechnet sie jede Viertelstunde
  nach: die Last der Wärmepumpe je Tag nach den Heizgradtagen. **Im Tag folgt
  die Heizung der Temperatur:** nachts kälter, also mehr Wärme, am wärmsten um
  15 Uhr. Den Tagesgang nimmt sie aus Tiefst- und Höchstwert deiner Wetterdaten
  im Jahr der PV; ohne sie gleichmäßig. Das Warmwasser verteilt sie gleichmäßig.
  **Das E-Auto lädt, wann du sagst:** abends und nachts (18 bis 6 Uhr, Vorgabe),
  tagsüber (9 bis 16 Uhr) oder gleichmäßig. Ohne Viertelstunden ist es eine
  Spanne: Unten deckt die PV nichts davon, oben höchstens die Einspeisung des
  Monats; Tagesgang und Ladezeit ändern daran nichts. **Im Winter bleibt fast
  alles Netzstrom.**
- **Neue PV aus einem Angebot.** Du trägst den Jahresertrag und, wenn das Angebot
  ihn nennt, den Eigenverbrauch als Spanne ein. Der Ertrag verteilt sich nach der
  Einstrahlung des Normals auf die Monate. Selbst genutzt wird höchstens, was das
  Haus im Monat braucht. **Ohne Angabe zum Eigenverbrauch rechnet sie die
  Grenzen:** nichts selbst genutzt bis alles, was der Bedarf aufnimmt. In
  Deutschland steht der Hinweis auf § 51 EEG dabei (Vergütung bei negativen
  Börsenpreisen, erklärt unter [PV](../verstehen/12-pv.md), Abschnitt 10); diese
  Stunden rechnet die Werkstatt nicht.
- **Anschaffung und Jahre.** Wärmepumpe, PV, Speicher, Abmeldung und Maßnahmen
  mit Kosten, abzüglich Zuschuss. **Bezahlt gemacht** ist das erste Jahr, in dem
  die Ersparnisse die Anschaffung erreichen; eine Angabe für die
  Preisentwicklung, Verlauf über 20 Jahre. **Kapitalwert mit Zins:** Ein Euro
  Ersparnis in zehn Jahren ist heute weniger wert. Die Rechnung zinst jedes Jahr
  ab (Vorgabe 3 %, 0 bis 10 %) und nennt den **Kapitalwert nach 20
  Jahren** und das Jahr, in dem der abgezinste Verlauf null erreicht. Mit 0 %
  ist es die einfache Rechnung.
- **Budget über alle Zähler.** Mit einem Budget wählt sie aus allen Posten mit
  Kosten (Maßnahmen, Wärmepumpe nach Zuschuss, größere oder neue PV, Speicher)
  und zeigt **zwei Vorschläge**: die Kombination mit der größten Ersparnis im
  Jahr (bei Gleichstand die billigere) und die, die sich am schnellsten bezahlt
  macht. Sind beide gleich, steht nur einer da. Jede Kombination rechnet sie
  ganz, Wechselwirkungen eingeschlossen; höchstens zehn Posten.
- **Empfindlichkeit.** Strompreis und Brennstoffpreis ± 20 %, Arbeitszahl
  ± 0,5, milder und kalter Winter: Was ändert sich an der Ersparnis?
- **Annahmen mit Herkunft.** Nutzungsgrad 0,9 und JAZ 3 sind Beispielwerte,
  keine Richtwerte. In Deutschland steht ein Vergleich dabei: Im Feldtest des
  Fraunhofer ISE lagen 49 Luft-Wärmepumpen in bestehenden Häusern bei 2,6 bis
  4,9, im Mittel bei 3,4. **Nicht enthalten:** Wartung, Schornsteinfeger,
  Finanzierung, Steuer, Alterung der PV.

<!-- doc-claim: werkstatt-household-example (ScenarioHouseholdCoreTest) -->
```text
Januar: Gas 2.000 kWh, Strom 300 kWh, Einspeisung 20 kWh, JAZ 3, keine Viertelstunden
Wärme          2.000 kWh × 0,9 = 1.800 kWh
Wärmepumpe     1.800 kWh ÷ 3 = 600 kWh
aus der PV     Mitte aus 20 kWh und 0 kWh = 10 kWh
Gas danach     nur der Grundpreis = 10,00 €
Strom mehr     (600 − 10) kWh × 30 ct = 177,00 €
```

## 6d. Woher die Vorschläge kommen (seit v3.15.0)

**In keinem Feld musst du raten.** Jedes Feld der Werkstatt in drei Stufen sagt,
woher seine Zahl kommt. Wo es eine belegte Zahl gibt, ist das Feld vorbelegt. Die
Reihenfolge ist fest:

1. **Gemessen:** aus deinen eigenen Daten, etwa Heizwärme, Heizgradtage,
   Viertelstunden.
2. **Aus deinem Haus:** aus Wohnfläche, Baujahr und Gebäudetyp. **Fehlt eine
   Angabe, fragt die App danach** und nimmt nicht still 100 m² an.
3. **Richtwert mit Quelle und Stand:** aus dem Länderkern, mit Spanne. Nur in
   Deutschland; in anderen Ländern bleibt das Feld offen.

**Was keine Quelle hat, bleibt offen**, mit einem Hinweis, wo du die Zahl
erfährst. **Den Zuschuss belegt die App nie vor**, er hängt an deinem Antrag.
*(v3.15.1)* Trägst du eine Förderung ein, zählt sie nur bei einer neuen Heizung und beim
Dach, zur Miete beim Balkonkraftwerk. Einen Zuschuss für PV oder Speicher rechnest du
ein, indem du ihren Preis entsprechend kleiner einträgst.
Eine eigene Zahl geht immer vor. Richtwerte sind Mittelwerte vieler Angebote,
**kein Angebot für dein Haus**.

<!-- doc-claim: werkstatt-values-sources (DeWorkshopDocTest) -->
| Feld | Vorschlag | Quelle, Stand |
|---|---|---|
| Preis der PV je kWp | nach Größe, von 2.090 € (4 bis 6 kWp) bis 1.010 € (über 16 kWp); unter 4 und über 30 kWp offen | Verbraucherzentrale NRW, Auswertung von 71 Angeboten (Januar 2025 bis August 2026), Stand 03.11.2026; Spanne dazu Fraunhofer ISE, Stromgestehungskosten, Juli 2024 |
| Preis des Speichers je kWh | nach Größe, von 510 € (4 bis 6 kWh) bis 360 € (über 12 bis 16 kWh) | Verbraucherzentrale NRW, 70 Angebote, Stand 03.11.2026; Fraunhofer ISE 2024 |
| Wirkungsgrad, Lebensdauer und Ersatz des Speichers | 90 %, 15 Jahre, Ersatz zu 45 % des Preises (Spanne 40 bis 50 %) | Fraunhofer ISE 2024 |
| Wartung der PV | 26 € je kWp im Jahr | Fraunhofer ISE 2024 |
| Ertrag der PV | Einstrahlung deines Orts × 0,9 (Annahme der App); bei bestem Dach (Süden, beste Neigung) höchstens rund 0,98 | Fraunhofer ISE 2024 |
| Wärmepumpe | 34.898 € (Spanne 21.099 € bis 54.168 €), nicht nach Leistung | Verbraucherzentrale Rheinland-Pfalz, 160 Angebote für Luft-Wasser-Wärmepumpen (September 2025 bis April 2026), Stand Juli 2026 |
| Preis von Pellets | 0,463 € je kg (463 € je Tonne bei 6 t, lose, mit Lieferung und Mehrwertsteuer); für Heizöl **offen**, du trägst den Preis deiner letzten Lieferung ein | Deutsches Pelletinstitut (DEPI), Durchschnittspreis Dezember 2026 |
| Nutzungsgrad einer neuen Pelletheizung | 0,9 | **Annahme der App** |
| Balkonkraftwerk | 400 € für zwei Module mit Befestigung (300 € bis 500 €); Grenzen 2 kW Module, 800 VA Wechselrichter | Verbraucherzentrale, Stand 24.07.2026; § 8 Abs. 5a EEG |
| Dach dämmen | Fläche, Ersparnis und Kosten aus der Physik (unten) | siehe unten |
| Zins eines Kredits | 4,30 % (Spanne 3,72 % bis 4,30 % im letzten Jahr) | Deutsche Bundesbank, neue Wohnungsbaukredite mit Zinsbindung über 10 Jahre, Oktober 2026 |
| Laufzeit eines Kredits | 10 Jahre | **Vorgabe der App**, kein Richtwert |
| Preisentwicklung | 0 % im Jahr | **Vorgabe der App** (neutral), keine Prognose |
| Kilometer eines E-Autos | 11.312 km im Jahr | Kraftfahrt-Bundesamt, Elektro-Pkw 2025, veröffentlicht 09.09.2026 |
| Verbrauch eines E-Autos | **offen**, Spanne 13,4 bis 29,7 kWh je 100 km mit Ladeverlusten | ADAC Ecotest (Testinstitut), Stand 05.11.2026 |
| Fernwärme | **offen**; der Versorger muss seine Preise im Internet veröffentlichen | § 1a Abs. 1 AVBFernwärmeV |
| Einspeisevergütung | unter 20 kWp 7,00 ct je kWh bei Inbetriebnahme bis 31.07.2027, danach sinkt der Satz alle sechs Monate; ab 20 kWp und bei Inbetriebnahme ab 2031 **offen** (Marktwert) | §§ 21, 48, 49 und 53 EEG 2027; maßgeblich ist die Veröffentlichung der Bundesnetzagentur |
| Zuschuss | **nie vorbelegt** | dein Antrag |

**Dämmung aus der Physik, nicht aus einer Faustregel.** Für ein Ein- oder
Zweifamilienhaus und ein Reihenhaus mit Wohnfläche und Baujahr rechnet die App
je Bauteil (oberste Geschossdecke, Außenwand, Kellerdecke):

- **Fläche** aus der Wohnfläche nach dem Flächenschätzverfahren des IWU
  (Kurzverfahren Energieprofil, 2005). Was die App nicht fragt, ist eine
  Annahme mit Spanne: zwei Vollgeschosse (eins bis zwei), kompakter Grundriss,
  Dach nicht beheizt. Den Keller nimmt sie aus deiner Angabe „Beheizter Keller“;
  ist er beheizt, entfällt die Kellerdecke.
- **U-Wert vorher** nach Baualtersklasse aus der amtlichen Bekanntmachung der
  Regeln zur Datenaufnahme im Wohngebäudebestand (Bundesanzeiger, 04.12.2020).
  Der Vorschlag nimmt die Bauart mit dem kleineren Wert. **Verliert dein Haus
  laut Messung weniger, als die Tabelle sagt,** senkt die App den Wert im selben
  Verhältnis; die obere Grenze bleibt die Tabelle.
- **U-Wert nachher:** der Höchstwert bei einer Änderung nach Anlage 7 GModG
  (Dach und Wand 0,24, Kellerdecke 0,30 W/(m²·K)).
- **Ersparnis** = Fläche × (U vorher − U nachher) × Gradtagzahl G20/15 deines
  Klimanormals × 24 h. **Nie mehr, als du heizt:** höchstens 80 % der gemessenen
  Heizwärme.
- **Kosten** nach den Kostenfunktionen des IWU (Preisniveau 2023, mit
  Umsatzsteuer, 08.08.2024) für die nötige Dämmstärke, auf heute gebracht mit
  dem Baupreisindex „Instandhaltung von Wohngebäuden“ des Statistischen
  Bundesamts (3. Quartal 2026). Der Vorschlag nimmt die teurere Ausführung.

In der Rechnung steht davon heute **„Dach dämmen“** (oberste Geschossdecke).
Außenwand und Kellerdecke stehen als Vergleich daneben. **Fenster bleiben
offen**, weil ihr Wert an Rahmen und Einbaujahr hängt.

Preise, Zins und Statistiken haben einen Prüftermin: Das Projekt prüft sie
mindestens jährlich und trägt neue Erhebungen mit Datum nach. Gesetzliche Werte
und die amtlichen U-Werte ändern sich nur mit einer neuen Fassung.

## 6e. Wie sicher ist das? (seit v3.15.0)

<!-- doc-claim: werkstatt-uncertainty (ScenarioUncertaintyDocTest) -->

Unter der Antwort in Stufe 3 steht ein Satz wie **„Trägt sich in 83 von 100
Fällen. Das Plus nach 20 Jahren liegt meist zwischen 1.700 € und 7.600 €.“**
Antippen zeigt den Rechenweg.

**So entsteht er:** Die App rechnet die gewählte Lösung **8.192-mal** (8 × 1.024
Sobol-Punkte mit Owen-Verwürfelung, fester Startwert, also bei gleichen Daten immer
dasselbe Ergebnis). In jedem Durchlauf kommen Preise, Arbeitszahl, Wetter und Ertrag
etwas anders. **Die Mitte ist immer der Wert der Seite;** ohne Streuung käme genau
die Zahl der Seite heraus. „Meist“ heißt: acht von zehn Fällen liegen zwischen den
beiden Beträgen.

| Was schwankt | wie stark | woher |
|---|---|---|
| Strompreis | jährliche Änderung streut um 5,3 % | Verbraucherpreise Strom 2005 bis 2024 (Destatis) |
| Gas und andere Brennstoffe, mit CO₂ | Erdgas 12,3 %, Heizöl 25,4 %, Fernwärme 7,9 %, Pellets 20,0 % im Jahr; mit dem Strom korreliert (Erdgas 0,73) | Verbraucherpreise 2005 bis 2025, Pellets Erzeugerpreise (Destatis), die Jahre 2022 und 2023 eingeschlossen |
| Arbeitszahl der Wärmepumpe | ± 16 % um den Wert der Seite | Spanne des Feldtests von Fraunhofer ISE (2,6 bis 4,9), Annahme: Die Spanne zwischen Anlagen gilt als Unsicherheit für ein Haus |
| Ertrag der PV | so, dass das beste Dach das obere Zehntel ist | Fraunhofer ISE, Annahme |
| Wartung | ± 30 % | Annahme der App |
| Zins eines Kredits | Spanne der Bundesbank | Deutsche Bundesbank, nur mit Kredit |
| Heizbedarf | Wetter im Mittel über den Zeitraum | Klimanormal deines Standorts |

Die Preise laufen je Durchlauf mit einer festen Rate. Sie streut so, dass die
Summe über 20 Jahre so breit wird wie bei Preisen, die jedes Jahr neu springen.

**Nicht enthalten:** der Klimatrend (wärmere Winter), ein eigener Weg des
CO₂-Preises ab 2028 (er steckt nur über die bisherigen Gaspreise drin), der
Wasserpreis und die Vergütung der Einspeisung (nach dem EEG 20 Jahre fest). Mit
einem CO₂-Preis im Szenario rechnet jeder Durchlauf ihn als festen Weg ohne
Streuung, die Liste nennt Preis und Jahr.

**Für Experten** stehen darunter drei Bilder, jedes mit Tabelle: **„Was das
Ergebnis am stärksten bewegt“** (jede Größe für sich eine Standardabweichung
tiefer und höher), der **Fächer der Ersparnis** über die Jahre und **„Bezahlt
nach“** (in wie vielen Fällen das Geld nach so vielen Jahren wieder drin ist).

## 7. Die beste Kombination unter einem Budget

Mit einem **Budget** und den **Kosten** der Maßnahmen rechnet die Rechnung je Zähler
(Abschnitt 6) **jede Kombination**, die ins Budget passt, mit dem echten Modell
— Wechselwirkungen eingeschlossen — und nennt die mit der größten Ersparnis
im Jahr (bei Gleichstand die billigere). Bei höchstens zehn Maßnahmen sind
das höchstens 1 024 Kombinationen; das Ergebnis ist exakt.

Daneben löst ein kleiner **Simplex-Löser** die lineare Relaxierung: Er darf
Maßnahmen auch anteilig nehmen und rechnet mit den Einzelersparnissen. Das
ergibt eine **obere Schranke** und den **Schattenpreis des Budgets** — was ein
weiterer Euro Budget dort im Jahr bringen würde. Die KI bekommt beides mit `run_scenario`.
In der Werkstatt in drei Stufen sucht Stufe 3 (Abschnitt 6d).

## 8. Grenzen

- Ein Ergebnis ist eine **Modellrechnung, keine Messung**: ein Normaljahr mit deinen Preisen, keine Vorhersage des
  Wetters. Wie weit es streut, sagt „Wie sicher ist das?“ (Abschnitt 6e).
- Die Werkstatt ersetzt **keine Planung durch einen Fachbetrieb** (Abschnitt 0).
- Dynamische Tarife (Börsenpreis je Monat) bietet sie nicht als Angebot an. Die rechnet
  [Wechsel prüfen](../referenz/ansichten.md#wechselentscheidung).
- Lastverschiebung gegen Viertelstundenpreise rechnet sie nicht. Was das Verschieben gebracht hat, zeigt
  [Flexibilität bewerten](flexibilitaet.md).
- Eigene Werte (Maßnahmen, Preise, Kosten) sind deine Eingaben; was fehlt, bleibt leer.
- *(v3.15.1)* **Zähler mit einem gemeinsamen Vertrag** (eine Gruppe, etwa HT und NT) rechnen wie ein einzelner Zähler. Haben zwei
  Gaszähler je einen eigenen Vertrag, zählen beide in „Heute“, eine neue Heizung ersetzt aber nur den ersten.

## 9. Für Entwickler

Die Werkstatt in drei Stufen ruft `POST /api/forecast/scenario/stages` auf, „Wie sicher ist das?“
`POST /api/forecast/scenario/stages/uncertainty` und der Bericht `POST /api/forecast/scenario/stages/report.pdf`.
Alle drei rechnen nur und schreiben nichts. Die Rechnung je Zähler (`POST /api/forecast/scenario`, auch mit einem
Lese-Schlüssel erlaubt) und die Haushaltsrechnung (`POST /api/forecast/scenario/household`) bleiben für die KI
(`run_scenario`, `run_house_scenario`) und den Jahresbericht. Felder, Grenzen und Antwort:
[API-Referenz](../referenz/api.md).
