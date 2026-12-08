# Schritt für Schritt: Wärmepumpe und PV bis zum Messkonzept

**Deutsch** · [English](../en/einstieg/tutorial-waermepumpe-pv.md)

[← Erste Schritte](erste-schritte.md) · [Kompendium-Index](../README.md)

Ein Haus mit **Wärmepumpe, Photovoltaik und Speicher**. Hier kommt es darauf an, **wie die Stromzähler zusammenhängen**:
Erst dann stimmen Verbrauch, Einspeisung, Eigenverbrauch und der Tarif der Wärmepumpe. Dieser Weg geht vom leeren Haus
bis zum eingerichteten **Messkonzept**. Jeder Schritt hat denselben Namen wie in der App.

> **Zeitbedarf:** rund 20 Minuten. **Du brauchst:** einen Blick in den Zählerschrank (welche Zähler, wer misst was),
> die Verträge für Haushaltsstrom, Wärmepumpenstrom und Einspeisung.

---

## Ziel

- **Zähler für Strom, PV-Einspeisung und PV-Erzeugung** aus dem Assistenten.
- **Das Messkonzept:** dieselben Zähler wie in deinem Zählerschrank, mit Subzählern, Zählwerken (HT/NT) und den
  passenden Verträgen.
- **Die Liste „Erste Schritte“** zeigt danach nur noch die ersten Stände und Verträge.

## Schritte

### 1. Der Assistent

Der Assistent führt durch sechs Stationen ([So richtest du ein](so-richtest-du-ein.md)). Für diesen Fall:

1. **„Sprache“:** Weiter.
2. **„Mein Zuhause“:** „Wie wohnst du?“ → **„Eigenes Haus“**. Dann unter „Heizung“ **„Wärmepumpe“** (läuft mit Strom),
   unter „Was hast du außerdem?“ **„Photovoltaik“** und **„Speicher“**, mit Wallbox auch **„E-Auto“**. Strom bleibt an,
   denn Wärmepumpe, PV und E-Auto hängen am Strom. Speicher und E-Auto bekommen **keinen eigenen Zähler**; wie sie
   angeschlossen sind, sagt später das Messkonzept. Wasser hakst du an, wenn du es erfassen willst (dieses Beispiel
   lässt es weg).
3. **„Ansehen oder einrichten“:** **„Mein Haus einrichten“**. (Erst ansehen? Dann zeigt die App den Beispielhaushalt,
   der zu Wärmepumpe und PV passt, und kommt mit deinen Antworten bei „Daten“ wieder hierher.)
4. **„Daten“:** **„Nein“**, dann **„Von Hand“** (mit Home Assistant: [Schritt für Schritt: Home
   Assistant](tutorial-home-assistant.md)).
5. **„Stufe“:** Vorgeschlagen ist **„Erfahren“**, mit dem Hinweis, dass sich später „Experte“ lohnt. Übernehmen.
6. **„Fertig“:** **„Einrichten“**.

Die App legt drei Zähler an: **Strom, PV-Einspeisung und PV-Erzeugung**. Im Hauszustand oben steht **„Einrichtung 1 von
7“**.

### 2. Der Punkt „Messkonzept“

In der Liste „Erste Schritte“ steht der Punkt **„Messkonzept“** gleich in deiner Gruppe **„Erfahren“**, als *empfohlen*
markiert und mit dem Hinweis **„gehört zu Experte“**; er zählt in keiner Gruppe mit. Ohne Stromzähler stünde dort
**„Kann noch nicht beginnen“** mit „Braucht einen Stromzähler.“; den hat der Assistent schon angelegt.

**Am besten jetzt, vor dem ersten Stand:** Dann trägst du jeden Stand gleich am richtigen Zähler ein.

### 3. Messkonzept einrichten

Klick auf **„Messkonzept“**. Der Assistent **„Messkonzept einrichten“** hat fünf Schritte:

1. **„Was hängt an deinem Stromanschluss?“** Schon vorbelegt aus deinen Antworten unter „Womit?“ (der Schritt sagt
   es): „PV-Anlage, die ins Netz einspeist“ und „Batteriespeicher“. Die Wärmepumpe steht als **Vorschlag** da: als
   Gerät mit eigenem Tarif **„Wärmepumpe mit Wärmepumpentarif“**. Hat sie einen eigenen Tarif mit eigenem Zähler,
   klick **„Ja, mit eigenem Tarif“**; läuft sie ohne eigenen Tarif über den Hauszähler, klick **„Nein, gehört zum
   Haushalt“**. Erst danach geht es weiter, angelegt wird nichts ungefragt. Dazu die Frage, ob es **zwei Tarifzeiten
   (HT/NT)** gibt.
2. **„Wie hängen die Zähler?“** „Ein Zähler für alles“, „Subzähler dahinter“ oder „Kaskade“, je mit Schaltbild. Schau in
   den Zählerschrank oder auf den Plan des Elektrikers; die Namen der Messkonzepte wechseln je Netzbetreiber.
3. **„Welche Zähler gibt es?“** Die Zähler aus dem Assistenten (Strom, PV-Einspeisung, PV-Erzeugung) sind schon
   **zugeordnet**, statt doppelt angelegt zu werden; prüf die Vorschläge und ändere sie, wenn sie nicht passen. Hat der
   Stromzähler zwei Tarifzeiten, wird er zum Zählwerk HT (1.8.1), dazu kommt NT (1.8.2), beide in einer Gruppe. Neu
   entstehen nur die Zähler, die es noch nicht gibt, etwa der der Wärmepumpe und die des Speichers.
4. **„Welche Verträge gibt es?“** Je Tarif ein Vertrag, die Einspeisevergütung eingeschlossen.
5. **„Das legt der Assistent an“:** die Übersicht, dann **„Anlegen“**. Vorher legt die App eine Sicherung an.

Danach meldet die App: „Messkonzept eingerichtet. Als Nächstes: den ersten Stand je Zähler erfassen.“ Einzelheiten
und das Beispiel mit Kaskade: [Kaskade mit Wärmepumpe, HT/NT und PV](../anleitungen/anwendungsfaelle.md#case-cascade).

### 4. Erste Stände und Verträge

Zurück in der Liste: **„Erster Stand: …“** für jeden Zähler, „Zweiter Stand“ und **„Preis oder Vertrag: …“** wie beim
[leeren Haus](tutorial-haus-einrichten.md#4-erster-stand-strom-und-wasser). Verträge, die das Messkonzept schon
angelegt hat, sind abgehakt.

## Ergebnis

- **Jeder Zähler deines Zählerschranks** steht in der App, mit Rolle (Haushalt, Wärmepumpe, Einspeisung) und, bei
  HT/NT, als Gruppe mit einem Vertrag.
- **Der Punkt „Messkonzept“** ist geschafft; die Seiten PV und Strom zeigen Eigenverbrauch, Autarkie und die
  Jahresarbeitszahl der Wärmepumpe, sobald genug Stände da sind.
- **Der Vertrag des Haushalts** rechnet nur, was der Haushalt wirklich verbraucht.

## Wie geht es weiter?

- **„Viertelstunden“** (Gruppe „Experte“): Werte je Viertelstunde zeigen, was Verschieben bringt, etwa mit Speicher
  oder dynamischem Tarif ([Flexibilität](../anleitungen/flexibilitaet.md)).
- **Werte automatisch:** [Schritt für Schritt: Home Assistant](tutorial-home-assistant.md).
- **Was die Zähler bedeuten:** [Meter-Topologie](../verstehen/13-meter-topologie.md), [PV](../verstehen/12-pv.md).

---

[← Erste Schritte](erste-schritte.md) · [Kompendium-Index](../README.md)
