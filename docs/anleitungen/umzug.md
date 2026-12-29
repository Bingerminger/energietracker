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
- <!-- doc-claim: ha-history-midnight -->
  **Je Tag zählt der Stand um 0 Uhr** *(v3.15.0)*: der späteste Stand bis zur
  Mitternacht zu Beginn des Tags. Ein Stand genau um 00:00 gehört zu dem Tag, der dann beginnt. So liest auch die
  Abrechnung einen Zählerstand. Werte von heute bilden den Stand von morgen; er kommt erst, wenn seine Mitternacht vorbei
  ist. **Enthält die Datei nur Werte von heute, sagt die App das.** Bis v3.14 lag der Stand vom Ende eines Tags auf
  diesem Tag, also einen Tag zu früh; schon übernommene Stände bleiben, wie sie sind.<!-- /doc-claim -->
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

<!-- doc-claim: latest-clock-per-day -->
**Mehrere Stände an einem Tag** *(v3.15.0)*: Es zählt der Stand mit der
**spätesten Uhrzeit** (von 07:10 und 22:40 also 22:40), egal wie die Datei sortiert ist, auch mit der neuesten Zeile
zuerst. Zwei Stände ohne Uhrzeit am selben Tag sind gleich spät; dann zählt die spätere Zeile. Bis v3.14 zählte immer
die letzte Zeile der Datei.<!-- /doc-claim -->

### Erkannte Formate *(v3.15.0)*

Nach der Wahl der Datei prüft die App ihren **Kopf**: Trennzeichen, die Zeilen vor der Kopfzeile, die Kopfzeile selbst
und das Datum in der ersten Zeile. Passt die Datei zu einem bekannten Format, wählt die App „Andere App oder Tabelle“
und sagt **„Erkannt: …“**.

- Die Spalten sind dann **schon zugeordnet**. Du siehst die Zuordnung und kannst jede Spalte ändern.
- Die App übernimmt nichts von selbst: **„Datei prüfen“ und die Vorschau bleiben.**
- Passt die Datei zu keinem Format, steht dort: „Die Datei passt zu keiner Vorlage. Ordne die Spalten selbst zu.“
- Ein Format kommt erst dazu, wenn eine **echte Exportdatei** dieses Formats vorliegt, je Sprache bzw. Region.

<!-- doc-claim: import-formats -->
| Format | Kopfzeile | belegt |
|---|---|---|
| Ablesungen aus dem Energietracker (CSV-Format 1) | `Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;Preis (ct);Notiz;Geschaetzt;Zukunft` | Version 1.1.0 bis 3.12.0, Stand 09.12.2026 |
| Ablesungen aus dem Energietracker (CSV-Format 1) | `Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;Preis (ct);Notiz;Geschaetzt;Zukunft;Nur-Abrechnung;Gemeldet-am;Bestaetigt` | Version 3.13.0 bis 3.14.0, Stand 10.12.2026 |
| Ablesungen aus dem Energietracker (CSV-Format 1) | `Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;Preis (ct);Notiz;Geschaetzt;Zukunft;Nur-Abrechnung;Gemeldet-am;Bestaetigt;Uhrzeit` | ab Version 3.15.0, Stand 10.12.2026 |
<!-- /doc-claim -->

**Ablesungen aus dem Energietracker** sind die Datei, die eine andere Installation unter
Einstellungen → Daten und Sicherung als „CSV-Format 1“ herausgibt: eine Datei je Verbrauchsart, eine Zeile je Stand.

- Der Umzug nimmt den **Zähler aus der Spalte „Zaehler“** (dem Namen), das Datum aus „Datum“ und den Stand aus
  „Zaehlerstand“. Tragen zwei Zähler der Datei denselben Namen, wähle als Zählerspalte „Zaehler-ID“.
- <!-- doc-claim: move-flags -->
  **Alle Merker kommen mit:** Notiz, Preis, „geschätzt“, „Nur für die Abrechnung“, „Stand
  ist richtig“, „gemeldet am“, „Zukunft“ und *(v3.15.0)* die **Uhrzeit** des Werts, die der Push um Mitternacht
  schreibt. Der umgezogene Stand zählt in Summen, Saldo und Prüfungen wie in der
  Quelle. Ein **vorgemerkter Stand** (Spalte „Zukunft“ = ja) bleibt vorgemerkt, auch wenn sein Tag schon vorbei ist,
  und zählt nicht im Verbrauch. Die Vorschau nennt je Zähler, wie viele Stände welchen Merker tragen, etwa „Merker aus
  der Datei: Zukünftig (1), Nur Abrechnung (1), Geschätzt (2), Geprüft (1), Gemeldet am (1), Preis (3), Notiz (2),
  Uhrzeit (4).“ Eine Zeile mit einem unlesbaren Merker (etwa ein Preis, der keine Zahl ist) übernimmt die App nicht und
  nennt den Grund; eine Uhrzeit, die sie nicht lesen kann, lässt sie weg.<!-- /doc-claim -->
- Gibt es im Ziel am selben Tag schon **denselben Stand**, bleibt er, wie er ist, auch mit seinen Merkern. Ein anderer
  Stand ersetzt ihn mit den Merkern aus der Datei; eine leere Notiz der Datei lässt die gespeicherte stehen.
- **Einen ganzen Haushalt** bringst du mit einer Sicherung in eine andere Installation.
- Einen **Vorschlag** für das Ziel macht die App nur, wenn genau ein Zähler so heißt wie in der Datei. Die Einrichtung
  nennt die Zähler für Strom, Gas und Wasser alle „Hauptzähler“; dann wählst du das Ziel selbst.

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

- **Herkunft:** Umgezogene Stände tragen die Herkunft wie der CSV-Import, *(v3.15.0, #118)* auch ein Stand, den
  der Umzug mit einem anderen Wert ersetzt. Ein Stand mit demselben Wert bleibt, wie er war. Die Hinweise zu Ständen
  aus Home Assistant („Stand steht“, Nachholverbrauch) gelten nur für Stände, die Home Assistant schickt.
- **Nicht übernommen** werden Heizöl und Pellets (Lieferungen statt Stände) und Zähler mit Verbrauch je
  Zeitraum. Werte je Viertelstunde legt der Umzug nicht an; dafür gibt es den
  [Zeitreihen-Import](daten-aus-portalen.md).
- **Eine Datei nennt höchstens 50 Zähler.** Größere Dateien teilst du auf.
- <!-- doc-claim: impossible-timestamps -->
  **Einen Zeitstempel, den es im Kalender nicht gibt** (etwa 30.02.,
  31.04. oder 24:30), zählt die App als Zeile ohne Datum, auch im Verlauf aus Home Assistant. 24:00 gilt
  als Ende des Tages.<!-- /doc-claim -->

---

Technisch: [API-Referenz, Umzug aus einer anderen App](../referenz/api.md#umzug-aus-einer-anderen-app-v3140).
