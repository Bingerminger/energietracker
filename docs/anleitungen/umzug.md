# Umzug aus einer anderen App

**Deutsch** · [English](../en/anleitungen/umzug.md)

[← Kompendium-Index](../README.md)

Du hast deine Zählerstände bisher in einer anderen App oder in Home Assistant geführt? Seit **v3.14.0**
übernimmt der Energietracker sie aus einer Datei: **Zähler und Stände**, für mehrere Zähler auf einmal.

- Die Stände kommen **zusätzlich** in deinen Haushalt. Was schon da ist, bleibt.
- Ein Stand an einem Tag, für den schon einer gespeichert ist, **ersetzt** ihn (wie beim CSV-Import); seine Notiz
  bleibt. **Derselbe Wert bleibt, wie er ist,** mit Notiz und „geschätzt“.
- **Vorher legt die App eine Sicherung an.** Mit ihr kommst du zum Stand vor dem Umzug zurück.
- **Verträge und Preise legst du danach selbst an.** Die Datei liefert nur Stände.
- Den Umzug startet nur, wer **verwaltet** ([Benutzer und Rechte](benutzer.md)).

---

## 1. Wo du den Umzug findest

- **Einstellungen → Daten und Sicherung → Umzug aus einer anderen App**, Knopf „Datei übernehmen …“.
- Im **Einrichtungsassistenten**: an der Station „Daten“ auf die Frage „Hast du schon Daten?“: „Aus einer anderen App umziehen“.

## 2. Verlauf aus Home Assistant

Home Assistant gibt den Verlauf eines Sensors als CSV-Datei heraus. So holst du sie:

1. Seitenleiste **„Verlauf“**.
2. **„Ziel hinzufügen“** und deine Zähler wählen (etwa Strom, Gas, Wasser).
3. Den **Zeitraum** über den Knopf mit dem Kalender wählen, **bis zum Anfang** deiner Daten.
4. Oben rechts **„Menü“** (drei Punkte) → **„Daten herunterladen“**. Der Browser speichert `history.csv`.

**Ältere Tage kommen aus der Langzeitstatistik.** Home Assistant hebt die einzelnen Zustände nur eine
Zeit lang auf (Standard: zehn Tage). Für die Tage davor steht im Download der stündliche Stand aus der
Langzeitstatistik, sobald dein Zeitraum vor die aufgehobenen Zustände reicht.

<!-- doc-claim: ha-statistics-version -->
- **Belegt ab Home Assistant 2024.2:** Seit dieser Version schreibt der Download erst die Statistik und
  dann die Zustände (Quelltext des Frontends).
- **Seit Home Assistant 2025.11** trägt jede Statistikzeile das **Ende** der Stunde. Davor stand dort der
  Beginn; ein Stand kurz nach Mitternacht kann dann einen Tag früher landen.
- Für Sensoren ohne Langzeitstatistik enthält der Download nur die aufgehobenen Tage.
<!-- /doc-claim -->

**Was die App mit der Datei macht:**

- Die Spalten sind fest: `entity_id,state,last_changed`. **Eine Reihe je `entity_id`.**
- Die Zeit steht in UTC. Die App rechnet sie in den **Tag deiner Zeitzone** um. Am Tag der
  Zeitumstellung im Herbst hat dieser Tag 25 Stunden.
- **Je Tag zählt der letzte Stand.** Ein Stand genau um 00:00 gehört zum Vortag. Das passt zu Home
  Assistant: Die Automatisierung aus der [Anleitung](home-assistant.md) schickt den Stand um 23:55.
- **Die erste Zeile** ist der Stand, der zu Beginn deines Zeitraums galt. Sie zählt wie jeder andere
  Stand zu diesem Zeitpunkt.
- **Zustände ohne Zahl** (`unavailable`, `unknown`) lässt die App aus. Die Vorschau nennt, wie viele.
- **Die Datei nennt keine Einheit.** Du wählst sie je Zähler (etwa kWh oder Wh, m³ oder l).

## 3. Eine Tabelle aus einer anderen App

Viele Apps geben ihre Stände als CSV-Datei heraus. Die App liest zwei Formen:

| Form | So sieht die Datei aus |
|---|---|
| **eine Spalte je Zähler** | `Datum;Strom;Wasser` und je Tag eine Zeile mit den Ständen |
| **eine Zeile je Stand** | `Datum;Zähler;Stand`; eine Spalte nennt den Zähler |

Du ordnest die Spalten zu: Kopfzeilen, Datum, Uhrzeit (falls getrennt), Zähler bzw. die Spalten der
Zähler. Werte als **Zählerstände** oder als **Verbrauch je Intervall** (dann mit Startwert). Datum,
Uhrzeit und Zahlen liest die App wie beim [Zeitreihen-Import](daten-aus-portalen.md): Dezimalkomma oder
-punkt, `TT.MM.JJJJ`, `JJJJ-MM-TT` und ISO 8601.

## 4. Schritt für Schritt

1. **Datei wählen** und angeben, woher sie kommt.
2. **„Datei prüfen“**: Die App nennt die Zähler der Datei mit Zeitraum und Zahl der Tage.
3. **Je Zähler ein Ziel**: ein vorhandener Zähler, ein **neuer Zähler** (eingebaut am ersten gültigen
   Tag der Reihe) oder „nicht übernehmen“. Dazu die Einheit in der Datei.
4. **„Vorschau“**: Zahl der Stände, Zeitraum, was ersetzt wird und welche Zeilen eine **Rückfrage** haben.
5. **Übernehmen.**

![Vorschau des Umzugs: ein Verlauf aus Home Assistant für Strom- und Wasserzähler. Je Zähler Zahl der Stände und Zeitraum, darunter die Zeilen, die einen Stand ersetzen, und eine Zeile mit Rückfrage zu einem Tag mit ungewöhnlich hohem Verbrauch.](../ui/screenshots/umzug-vorschau.png)

**Zeilen, die die App nicht speichern kann,** nennt die Vorschau mit Grund und lässt sie aus:

- ein Tag außerhalb der Jahre 1900 bis 2100 („Das Datum … liegt außerhalb von 1900 bis 2100“);
- ein Stand, der keine Zahl ab 0 ist.

Der Zeitraum in der Vorschau ist der der übernommenen Stände. **Hat ein Zähler der Datei keine gültige
Zeile, sagt die Vorschau es, und die App legt für ihn keinen neuen Zähler an.**

## 5. Rückfragen wie beim Eintippen

Die Vorschau prüft **jede Zeile so, als wären die früheren Zeilen der Datei schon gespeichert**: dieselben
Rückfragen wie beim Eintippen eines Stands.

- **Kleiner als der vorige Stand** (Zählertausch nicht erfasst?).
- **Ein Sprung** über das Dreifache des typischen Tagesverbrauchs; bei Heizarten (Gas, Fernwärme,
  Heizwärme, Strom der Wärmepumpe) die Erwartung nach dem Wetter, sobald die früheren Zeilen ein
  Heizmodell tragen.
- **Komma vergessen?** (zehnmal der vorige Stand, solange kein typischer Verbrauch bekannt ist).
- **Größer als der nächste gespeicherte Stand** und **ein Tag in der Zukunft**.

Das gilt auch für einen **leeren oder neuen Zähler** und für **lange Dateien**: Zehn Jahre tägliche
Stände prüft die App ganz. Ein Tippfehler mitten im Verlauf fragt also, und der Tag danach meist auch
(„kleiner als der vorige Stand“).

**Zeilen mit Rückfrage werden mit dem Übernehmen gespeichert,** wie beim CSV-Import. Prüfe sie vorher.
Einen falschen Stand korrigierst du danach unter **Zählerstände**.

## 6. Zurück zum Stand davor

- Vor dem Übernehmen legt die App die Sicherung **`pre-import-…`** an. Du findest sie unter
  **Einstellungen → Daten und Sicherung**, Anlass „vor Umzug“.
- Im **Verlauf** steht der Umzug mit Zeitraum, Zahl der Stände und Zähler und dem Namen der Sicherung.
- **Einspielen ersetzt alles, was seitdem dazukam.** Erfasse nach dem Umzug erst weiter, wenn die Zahlen
  passen.

## 7. Gut zu wissen

- **Herkunft:** Umgezogene Stände tragen die Herkunft wie der CSV-Import. Die Hinweise zu Ständen aus
  Home Assistant („Stand steht“, Nachholverbrauch) gelten nur für Stände, die Home Assistant schickt.
- **Nicht übernommen** werden Heizöl und Pellets (Lieferungen statt Stände) und Zähler mit Verbrauch je
  Zeitraum. Werte je Viertelstunde legt der Umzug nicht an; dafür gibt es den
  [Zeitreihen-Import](daten-aus-portalen.md).
- **Eine Datei nennt höchstens 50 Zähler.** Größere Dateien teilst du auf.
- <!-- doc-claim: impossible-timestamps -->**Einen Zeitstempel, den es im Kalender nicht gibt** (etwa 30.02.,
  31.04. oder 24:30), zählt die App als Zeile ohne Datum, auch im Verlauf aus Home Assistant. 24:00 gilt
  als Ende des Tages.<!-- /doc-claim -->

---

Technisch: [API-Referenz, Umzug aus einer anderen App](../referenz/api.md#umzug-aus-einer-anderen-app-v3140).
