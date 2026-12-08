# Schritt für Schritt: ein leeres Haus mit Strom, Wasser und Pellets

**Deutsch** · [English](../en/einstieg/tutorial-haus-einrichten.md)

[← Erste Schritte](erste-schritte.md) · [Kompendium-Index](../README.md)

Ein Einfamilienhaus mit **Strom, Wasser und einer Pelletheizung**, frisch installiert, noch ohne Daten. Am Ende
siehst du deinen **Verbrauch**, deine **Kosten** und, ob der Abschlag reicht. Jeder Schritt hat denselben Namen wie in
der App. Alle Zahlen hier sind erfunden.

> **Zeitbedarf:** rund 15 Minuten. **Du brauchst:** die Stände von Strom- und Wasserzähler (heute abgelesen und von
> der letzten Rechnung), Größe und Füllstand deines Pelletlagers (geschätzt reicht), die letzte Pelletlieferung mit
> Menge und Preis und deinen Stromvertrag (Arbeitspreis, Grundpreis, Abschlag).

---

## Ziel

- **Drei Zähler:** Strom, Wasser und Holzpellets mit Tank, keine anderen.
- **Die Liste „Erste Schritte“** auf der Übersicht führt dich, oben zählt **„Einrichtung 1 von 7“** mit.
- **Nach dem zweiten Stand** zeigt die App den Verbrauch, mit dem Vertrag auch Kosten und Saldo.

## Schritte

### 1. Anfangen

Öffne die App nach der Installation ([Docker](../betrieb/docker.md), [Installation](../betrieb/installation.md)). Der
Assistent beginnt von selbst. Oben zeigt die Pfadleiste seine sechs Stationen, **Sprache → Zuhause → Ansehen → Daten →
Stufe → Fertig**, dazu **„Schritt 1 von 6 · Sprache“**; der Knopf nennt den nächsten Schritt. Die ganze Karte mit jeder
Frage und ihrer Auswirkung: [So richtest du ein](so-richtest-du-ein.md).

- **„Zurück“** behält deine Antworten, **„Später weitermachen“** merkt sie auf diesem Gerät, **„Abbrechen“** speichert
  nichts.

### 2. Der Assistent: sechs Stationen

1. **„Sprache“:** „Welche Sprache sprichst du?“ kommt aus deinem Browser und passt meist. Weiter.
2. **„Mein Zuhause“:** „Wie wohnst du?“ → **„Eigenes Haus“**. Dann „Womit heizt du, und was hast du außerdem?“: Strom
   ist schon gewählt. Hake **Wasser** an und wähle unter „Heizung“ **Holzpellets**. Darunter erscheint **„Tank für
   Holzpellets“** (freiwillig): Trag die **Tank-Kapazität** (etwa 6000 kg) und den **Anfangsbestand** von heute ein
   (etwa 2500 kg). Weißt du es gerade nicht, lass beide leer; die Liste erinnert dich später. Kennst du den Bestand an
   einem früheren Tag (etwa nach der letzten Lieferung), trag ihn freiwillig bei **„Bestand an einem früheren Tag“** mit
   Tag ein: Dann beginnt der Tank an diesem Tag, und du siehst gleich einen Verbrauch.

   ![„Mein Zuhause“ mit Strom, Wasser und Holzpellets samt Tank](../ui/screenshots/einrichtung-zaehler.png)

3. **„Ansehen oder einrichten“:** „Wie möchtest du anfangen?“ → **„Mein Haus einrichten“**.

   ![Station „Ansehen oder einrichten“: „Wie möchtest du anfangen?“](../ui/screenshots/einrichtung.png)

4. **„Daten“:** „Hast du schon Daten?“ → **„Nein“**. „Wie kommen neue Werte dazu?“ → **„Von Hand“** (vorgewählt).
5. **„Stufe“:** Vorgeschlagen ist „Erfahren“. Wähle für den Anfang **„Einsteiger“**: Die Übersicht beantwortet dann
   drei Fragen statt alle Kennzahlen zu zeigen. Umstellen geht jederzeit oben neben Tag/Nacht.
6. **„Fertig“:** „Bereit zum Einrichten“ nennt, was angelegt wird: „3 neue Zähler: Strom, Wasser, Holzpellets mit
   Tank“. Klick auf **„Einrichten“**.

### 3. Die Liste „Erste Schritte“

Die App zeigt die Übersicht mit der Karte **„Erste Schritte“**, oben im Hauszustand steht **„Einrichtung 1 von 7“**.
In der Gruppe **„Grundlagen“**:

| Punkt | Stand |
|---|---|
| Verbrauchsarten und Zähler | geschafft |
| Erster Stand: Strom | **Als Nächstes** |
| Erster Stand: Wasser | offen |
| Tank und erste Lieferung: Holzpellets | offen |
| Zweiter Stand | Kann noch nicht beginnen (braucht zuerst einen ersten Stand) |
| Preis oder Vertrag: Strom | offen |
| Preis oder Vertrag: Wasser | offen |

**Ein Klick auf einen Punkt führt genau dorthin.** Die Liste hakt sich selbst ab, sobald die Daten da sind.

### 4. Erster Stand: Strom und Wasser

Klick auf **„Erster Stand: Strom“**. Die Seite **„Zählerstände“** zeigt Strom und Wasser untereinander (am Handy unten
**„Erfassen“**). Lies beide Zähler ab, trag die Stände ein (etwa 12 480 kWh und 431 m³) und klick auf **„Alle
speichern“**. Das Datum gilt für alle, oben unter „Ablesedatum für alle“. Unter jedem Zähler steht freiwillig **„Stand
von der letzten Rechnung“**: Mit Stand und Datum der Rechnung siehst du den Verbrauch sofort, und Schritt 6 ist erledigt.

**Jetzt:** „Einrichtung 4 von 7“. „Zweiter Stand“ *wartet*: Es fehlt nur noch Zeit, der Punkt zählt schon. Pellets
stehen hier nicht: Sie haben keinen Zählerstand, sondern Lieferungen.

### 5. Tank und erste Lieferung: Holzpellets

Klick auf **„Tank und erste Lieferung: Holzpellets“**. Die Seite Holzpellets öffnet sich, der Tank ist schon angelegt.
Klick auf **„+ Lieferung“** und trag die letzte Lieferung ein: Lieferdatum, Menge (etwa 3000 kg) und Preis pro kg oder
den Gesamtbetrag. Speichern.

**Jetzt:** „Einrichtung 5 von 7“. Aus Anfangsbestand und Lieferungen führt die App das Tankbuch
([Pellets verstehen](../verstehen/06-pellets.md)). Für den Verbrauch zählt eine Lieferung nur, wenn sie nach dem Start
des Tanks liegt. Beginnt der Tank heute, **wartet** der Punkt auf den nächsten Peilstand, frühestens 14 Tage nach dem
Start, und zählt schon. Mit dem **„Bestand an einem früheren Tag“** aus Schritt 2 beginnt der Tank früher, die Lieferung
zählt, und der Punkt ist geschafft.

### 6. Zweiter Stand

Verbrauch entsteht aus der **Differenz zweier Stände**. Du musst dafür nicht warten: Trag den Stand von deiner letzten
Rechnung nach. Auf **„Zählerstände“** je Zeile **„Anderes Datum“** wählen, Datum und Stand der Rechnung eintragen,
speichern.

**Jetzt:** „Einrichtung 5 von 7“. Auf der Seite Strom steht der erste Verbrauch, verteilt auf die Monate zwischen den
beiden Ständen.

### 7. Preis oder Vertrag: Strom und Wasser

Klick auf **„Preis oder Vertrag: Strom“** und dort auf **„+ Neuer Vertrag“**. Trag Anbieter und Tarif ein, den
Vertragsbeginn, den **Arbeitspreis** (ct/kWh), den **Grundpreis** und den monatlichen **Abschlag**. Speichern.
Dasselbe für Wasser mit dem Preis des Wasserversorgers.

**Jetzt stehen die Grundlagen:** Die Karte auf der Übersicht verschwindet, der Hauszustand oben zeigt **„Eingerichtet“**. In der
Hilfe steht die Liste weiter, mit **„Die Grundlagen stehen.“**

## Ergebnis

- **Drei Zähler,** keine anderen: Strom, Wasser und Holzpellets mit Tank.
- **Die Übersicht antwortet:** „Bekomme ich Geld zurück?“ rechnet mit deinem Abschlag, „Mehr oder weniger als im
  Vorjahr?“ erscheint, sobald sechs Monate vergleichbar sind
  ([Die Übersicht für Einsteiger](einrichtung.md#die-übersicht-für-einsteiger)).
- **Die Seiten je Verbrauchsart** zeigen Verbrauch, Kosten und Saldo; bei den Pellets den Bestand im Tank.
- **„Bereit für mehr?“** erscheint einmal auf der Übersicht: „Erfahren“ zeigt Vergleiche, Prüfungen und das
  Abrechnungsjahr. Gewechselt wird erst auf deinen Klick.

## Wie geht es weiter?

- **Gruppe „Erfahren“** in derselben Liste, zum Aufklappen: **„Ort für Wetter und Prognose“** (mit Pelletheizung
  wichtig, die Prognose rechnet mit dem Wetter deines Orts), **„Abrechnungsjahr und Abschlag“** und
  **„Erinnerungen“** für die Ablesetermine.
- **Neue Stände** trägst du ein, wenn du abliest, am einfachsten am Handy ([Auf dem Handy](handy.md)).
- **Etwas falsch eingerichtet?** **„Neu einrichten“** (unten in der Liste „Erste Schritte“ oder unter
  Einstellungen → Für dich) fragt noch einmal und ergänzt nur, deine Werte bleiben. Ganz von vorn: [Neu anfangen](tutorial-neu-anfangen.md).

---

[← Erste Schritte](erste-schritte.md) · [Kompendium-Index](../README.md)
