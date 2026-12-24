# Fragen und Antworten

**Deutsch** · [English](../en/einstieg/faq.md)

[← Kompendium-Index](../README.md)

Kurze Antworten auf die häufigsten Fragen. Wenn etwas nicht funktioniert, hilft
die [Fehlersuche](../betrieb/fehlersuche.md); Begriffe erklärt die Hilfe in der
App und das [Glossar](../verstehen/09-glossar.md).

---

## Erste Schritte

### Brauche ich Home Assistant oder einen Smart Meter?

Nein. Zählerstände lassen sich von Hand eintragen — am schnellsten in der
**Zählerstand-Erfassung**, die alle Zähler in einem Durchgang abfragt. Home
Assistant ist eine Möglichkeit, die Stände automatisch zu liefern
([Anleitung](../anleitungen/home-assistant.md)).

### Wie oft muss ich ablesen?

Einmal im Monat genügt, seltener geht auch. Der Verbrauch entsteht aus der
Differenz zweier Stände und wird tagesgenau auf die Monate verteilt; je dichter
die Stände, desto genauer die Monate. Nach 45 Tagen ohne Ablesung erinnert die
Übersicht unter „Zu tun“ (einstellbar unter Einstellungen → Anzeige und Erinnerungen).

### Geht das Erfassen auch ohne WLAN im Keller?

Ja, seit v3.1.0. Kommt ein Stand in „Zählerstände“ nicht beim Server an, wartet
er im Browser des Handys („Noch nicht gespeichert“) und wird nachgesendet,
sobald die Verbindung wieder da ist — doppelt wird dabei nichts. Damit die App
ohne Netz überhaupt öffnet, braucht es HTTPS und die App auf dem
Home-Bildschirm; sonst die Seite vor dem Gang in den Keller öffnen. Einzelheiten
und Grenzen: [Auf dem Handy nutzen](handy.md#die-warteschlange-noch-nicht-gespeichert).

### Liest die App den Zählerstand vom Foto?

Wenn du einen eigenen Texterkennungsdienst im Heimnetz betreibst (Ollama,
LM Studio), ja: „Foto“ an der Karte, dann schlägt die App den Stand vor
(„Erkannt: … – Übernehmen“); gespeichert wird erst mit deinem Klick. Ohne
solchen Dienst bleibt das Foto ein Beleg am Stand, und am iPhone übernimmt
Live Text („Text scannen“ im Feld) die Ziffern. Einen Cloud-Dienst nutzt die
App bewusst nicht — [Texterkennung im Heimnetz](../anleitungen/texterkennung.md).

### Kann ich erst einmal ausprobieren, ohne etwas einzutragen?

Ja: **„Beispielhaushalt ansehen“** im Assistenten (Station „Ansehen oder
einrichten“, vorgewählt ist der Haushalt, der zu deinen Antworten passt), auf
der leeren Übersicht oder in der Hilfe, dann einen der sechs Beispielhaushalte
wählen. **Deine Daten bleiben
unberührt:** Vorher sichert die App den jetzigen Stand. Solange er geladen ist,
sagt eine Leiste auf jeder Seite „nicht deine Daten“; **„Verlassen“** führt
**„Zum Stand davor“** oder in ein leeres Haus
([Die Beispielhaushalte](einrichtung.md#ansehen-und-verlassen)). Ganz ohne
Installation: die [öffentliche Demo](https://bingerminger.github.io/energietracker/demo/).

### Wie fange ich neu an, ohne alles einzeln zu löschen?

Einstellungen → **Daten und Sicherung** → **„Neu anfangen …“**: **„Ganz leer“**
wie eine neue Installation, oder **„Zähler und Verträge behalten, Werte
löschen“**. Einen einzelnen Zähler mit allem, was daran hängt, löscht
**„Zähler samt Daten löschen“**. Vor jedem Weg legt die App eine Sicherung an
([Neu anfangen](tutorial-neu-anfangen.md)). Haushalt, Verbrauchsarten oder Stufe
ergänzen geht ohne Löschen: **„Neu einrichten“** (unten in der Liste „Erste
Schritte“ oder Einstellungen → Für dich). In einem eingerichteten Haus fügt es
nur hinzu und schaltet nichts ab; eine Art abschalten geht unter Haushalt →
Verbrauchsarten.

### Ich habe eine Sicherung eingespielt. Warum fehlen Zugänge und Token?

Eine Sicherung nimmt Haushalt, Einstellungen und Personen mit, aber **bewusst
keine Passwörter, Token und Schlüssel**. Danach zeigt die Liste „Erste
Schritte“ zuerst **„Wieder in Betrieb“**: Zugänge neu vergeben, Token für Home
Assistant und KI-Schlüssel neu, Verbindungen prüfen. Der Hauszustand oben zählt
mit; **„Wo bin ich?“** zeigt die Stelle auf der Karte
([So richtest du ein](so-richtest-du-ein.md#hauszustand)).

### Ich wohne zur Miete — hilft mir die App?

Ja. Den Strom mit eigenem Vertrag rechnet sie wie bei jedem anderen. Für
Heizung und Wasser, die du über die Nebenkosten zahlst, gibt es seit v3.1.0
eigene Bausteine: die Verbrauchsart **Heizwärme** für die monatliche
Verbrauchsinfo des Messdienstes (HeizkostenV § 6a), Warm- und
Kaltwasserzähler mit Rollen und — nach **Haushalt → Gebäude →
„Ich wohne“: „zur Miete“** — die Seite **Mietverhältnis** unter Kosten &
Verträge. Sie stellt die Vorauszahlung den erwarteten Kosten des laufenden
Abrechnungszeitraums gegenüber, hebt die Nebenkostenabrechnungen mit PDF auf
und trägt die Fristen für Abrechnung und Einwände in den Kalender ein. In
Deutschland rechnet sie außerdem aus, welchen Teil der CO₂-Kosten der Vermieter
trägt ([CO₂-Kosten teilen](../anleitungen/co2-aufteilung.md)). Eine
Hilfsrechnung, keine Nebenkostenabrechnung und keine Rechtsberatung. Schritt
für Schritt: [Als Mieter](../anleitungen/mieter.md).

### Kann ich alte Werte aus Excel übernehmen?

Ja, als CSV: Zählerstände je Zähler über **Haushalt → Zähler → CSV-Import** — Datum
(`TT.MM.JJJJ`, `TT/MM/JJJJ`, `TT-MM-JJJJ` oder `JJJJ-MM-TT`) und Stand,
getrennt durch Semikolon oder Komma, Notiz und „geschätzt“ optional. Die
Spaltennamen dürfen in jeder Sprache der App stehen. Eine Vorschau zeigt jede
Zeile, bevor etwas geschrieben wird, und ein Beispiel lässt sich dort
herunterladen. Ein amerikanisches Datum mit dem Monat vorn (`01/15/2026`)
deutet die App nicht um, sondern meldet die Zeile. Temperaturen kommen unter
Verbindungen → Wetterdaten als `TT.MM.JJJJ;Mittel;Min;Max`. Monatswerte für
einen Zähler mit Verbrauch je Zeitraum (seit v3.1.0) liest derselbe Knopf als
`Monat;Verbrauch`, etwa `01.2026;1180`.

## Rechnen und Anzeigen

### Warum steht bei „Kosten“ nichts?

Kosten entstehen aus einem Vertrag: ohne Vertrag mit Arbeitspreis für den
Zeitraum keine Kosten. Unter **Kosten & Verträge → Verträge & Abschläge** sieht
man, welche Zähler einen haben.

### Was bedeuten „+“ und „−“ beim Saldo?

„+“ ist ein **Guthaben** (zu viel gezahlt, Geld zurück), „−“ eine
**Nachzahlung**. Karten und Kacheln schreiben es aus: „Guthaben 120,00 €“.
Bei der PV-Einspeisung ist „+“ ein offener Anspruch gegenüber dem
Netzbetreiber.

### Warum weicht der Saldo von meiner Abrechnung ab?

Meist aus einem dieser Gründe:

- Der **Abrechnungsstichtag** ist ein anderer (Haushalt →
  Verbrauchsarten).
- Eine **Rückzahlung oder Nachzahlung** der Vorjahresabrechnung fehlt — sie
  gehört als Sonderzahlung an den Vertrag.
- Bei Gas fehlen die **Umrechnungsfaktoren** der Rechnung (Zustandszahl ×
  Brennwert).
- Die Rechnung rechnet mit einem **geschätzten Stand** (Ableseart „S“), die App
  mit einem abgelesenen.

Die Anleitung [Jahresabrechnung eintragen und prüfen](../anleitungen/jahresabrechnung.md)
geht alle Punkte durch; die **Rechnungsprüfung** rechnet eine Rechnung für Gas,
Strom, Wasser oder Fernwärme Abschnitt für Abschnitt nach.

### Stimmt meine Jahresabrechnung?

Seit v3.1.0 lässt sich das prüfen: **Kosten & Verträge → Rechnung prüfen**,
Verbrauchsart und Zähler wählen und in der Karte **„Laut Rechnung“** die Werte
der Rechnung eintragen — Zeitraum, Verbrauch, Rechnungsbetrag, gezahlte
Abschläge, dazu Umlagen und Gebühren unter „Weitere Posten“. „Vergleichen“
stellt die eigene Rechnung daneben: **„passt“**, wenn Menge auf 1 % und Betrag
auf 1 % oder 2 € genau stimmen, sonst **„prüfen“** mit möglichen Gründen —
etwa ein geschätzter Stand an der Grenze des Zeitraums oder ein Preis, der im
Vertrag fehlt. Stimmt alles, bucht **„Als Sonderzahlung buchen“** das Guthaben
bzw. die Nachzahlung in den Vertrag. Für Gas, Strom, Wasser und Fernwärme —
Schritt für Schritt in [Jahresabrechnung eintragen und
prüfen](../anleitungen/jahresabrechnung.md#7-laut-rechnung-erfassen-vergleichen-buchen).

### Was kostet mich der CO₂-Preis?

In Deutschland steckt seit 2021 ein CO₂-Preis im Arbeitspreis für Gas und
Heizöl — 2025 55 €, 2026 60 € je Tonne CO₂. Seit v3.1.0 zeigt die
Verbrauchsansicht von Gas, Heizöl, Fernwärme und Heizwärme die Karte
**„CO₂-Preis im Brennstoff“**: wie viel davon in deinen Kosten steckt, je kWh
und für das Jahr. Bei 10.000 kWh Gas waren das 2025 rund 119 € mit
Umsatzsteuer. Das ist kein Aufschlag, sondern ein Teil dessen, was du schon
zahlst. Was ein höherer Preis kosten würde, rechnet die Prognose mit dem Feld
„CO₂-Preis ab 2028“ aus; seit v3.15.0 rechnet auch die Werkstatt damit, etwa ob
sich eine Wärmepumpe statt Gas früher bezahlt macht. Zur Miete trägt der Vermieter je nach Gebäude einen
Teil ([CO₂-Kosten teilen](../anleitungen/co2-aufteilung.md)). Mehr:
[CO₂-Preis im Brennstoff](../verstehen/16-co2-preis.md).

### Was brauche ich für den Anbieterwechsel?

**Kosten & Verträge → Wechsel prüfen** nennt den erwarteten Jahresverbrauch
fürs Vergleichsportal und den Wechseltermin. Seit v3.1.0 stehen dort unter
**„Für den Wechsel bereithalten“** die Angaben, die der neue Anbieter abfragt —
Marktlokations-ID, Zählernummer und letzter Zählerstand — zum Kopieren. Die
Marktlokations-ID (11 Ziffern, auf der Rechnung) trägst du einmal im
Zählerdialog ein; eine falsche Prüfziffer lehnt die App ab. Kündigt dein
Anbieter bei Strom oder Gas eine Preiserhöhung an und du trägst sie als neue
Preiszeile mit ihrem Datum am Vertrag ein (dazu „Schreiben vom“), erinnert die
App an das Sonderkündigungsrecht zu diesem Tag: im Sondervertrag nach § 41
Abs. 5 EnWG, in der Grundversorgung nach § 5 Abs. 3 StromGVV bzw. GasGVV. Die
Kündigung muss vorher beim Anbieter eingehen; die App setzt dafür einen Termin
am Tag davor. Für Fernwärme gilt dieses Recht nicht, und eine reine Änderung
der Umsatzsteuer gibt im Sondervertrag keins (§ 41 Abs. 6 EnWG). Beim Speichern
eines Strom- oder Gasvertrags weist sie darauf hin, wenn die Mindestlaufzeit
länger als 24 Monate ist (§ 309 Nr. 9 BGB), bei Fernwärme erst über zehn
Jahren (§ 32 AVBFernwärmeV); seit v3.15.0 nur mit dem Land Deutschland. Das sind
Hinweise, keine Rechtsberatung.

### Lohnt sich ein dynamischer Stromtarif?

Das rechnet seit v3.1.0 der **Dynamik-Check** nach: Unter **Kosten & Verträge →
Wechsel prüfen** (Strom) lädt die Karte „Börsenstrompreise“ die Monatsmittel der
Börse von SMARD — nur auf Knopfdruck — oder liest eine Datei. Dann ein Angebot
mit dem Häkchen „Dynamischer Tarif (Börsenpreis je Monat)“ anlegen, mit dem
Aufschlag aus dem Preisblatt. Die Rangliste stellt es neben deinen Vertrag.
Eine Näherung: Gerechnet wird mit dem Monatsmittel, als verteile sich dein
Verbrauch gleichmäßig über den Tag. Wer viel abends verbraucht, zahlt real
mehr; wer Wallbox, Wärmepumpe oder Speicher in günstige Stunden legt, weniger.
Abgerechnet wird ein dynamischer Tarif nur mit einem intelligenten Messsystem
([Strom → Dynamische Tarife](../verstehen/02-strom.md#dynamische-tarife-v310)).

### Ich habe einen Zähler mit Hoch- und Niedertarif — wie trage ich das ein?

Seit v3.1.0 so: beide Zählwerke als eigene Zähler anlegen, zu einer Gruppe
zusammenfassen (Haushalt → Zähler → „Zu Gruppe zusammenfassen“) und **einen** Vertrag
für die Gruppe anlegen — mit einem Grundpreis und unter „Arbeitspreis je
Zähler (z. B. HT/NT)“ dem Preis je Zählwerk. Saldo, Prognose und Wechsel
rechnen dann für beide zusammen
([Strom](../verstehen/02-strom.md#hoch--und-niedertarif-ein-vertrag-für-eine-zählergruppe-v310)).
Seit v3.9.0 legt das der Assistent **„Messkonzept einrichten“** an, auch mit
Wärmepumpe, PV und Zählern hintereinander
([Anwendungsfall H](../anleitungen/anwendungsfaelle.md#h--kaskade-mit-wärmepumpe-htnt-und-pv-v390)).

### Warum kostet mein Haushaltszähler seit v3.9.0 weniger?

Weil ein Subzähler mit eigenem Vertrag (etwa die Wärmepumpe hinter dem
Haushaltszähler) jetzt abgezogen wird: Der Vertrag des Haushaltszählers rechnet
nur den Rest. Bis v3.7 bezahlte die App die Menge des Subzählers über beide
Verträge. Am Zähler und an seinem Vertrag steht, wie gerechnet wird, etwa
„300 kWh = 500 kWh gemessen − 200 kWh Wärmepumpe“
([Rest-Abrechnung](../verstehen/13-meter-topologie.md#rest-abrechnung-v390)).

### Die App schreibt „Ablesung vom … prüfen“. Was soll ich tun?

Den Stand mit dem Foto oder der Abrechnung vergleichen. Stimmt er, tippe
„Stand ist richtig“. Hat der Versorger mit diesem Stand abgerechnet, obwohl er
die Monate verzieht, nimm „Nur für die Abrechnung“. Ist er vertippt, öffnet
„Korrigieren“ die Ablesung mit dem Stand, der passen würde. Die App ändert
nichts von selbst
([Hinweise erledigen §11](../anleitungen/hinweise-erledigen.md#11-ablesung-prüfen-v390)).

### Wie gut ist meine Wärmepumpe?

Mit einem Wärmemengenzähler an der Wärmepumpe rechnet die App seit v3.1.0 die
**Jahresarbeitszahl** aus: Wärme ÷ Strom über ein Jahr. Den Wärmezähler legst
du unter Heizwärme mit der Rolle „Wärmemenge der Wärmepumpe“ an und verknüpfst
ihn mit dem Stromzähler der Wärmepumpe. Zur Einordnung nennt die Karte den
Feldtest „WP-QS im Bestand“ des Fraunhofer ISE (2025): Luft/Wasser im Mittel
3,4, Sole/Wasser 4,3. Ohne Wärmezähler geht es nicht — der Strom allein sagt
nichts über die Wärme
([Heizwärme §7](../verstehen/15-waerme.md#7-jahresarbeitszahl-der-wärmepumpe-v310)).

### Wie vergleiche ich mich mit anderen?

Mit eigenen **Vergleichswerten** (seit v3.1.0): unter Haushalt →
Gebäude → „Eigene Vergleichswerte“ etwa die kWh, die der Stromspiegel für
deinen Haushalt nennt, und die kWh je m² aus dem Heizspiegel, dazu die Quelle.
Die Übersicht zeigt dann die Karte „Einordnung“ für das letzte volle Jahr als
Ampel mit einem Satz („Darüber — Haushaltsstrom: …, 7 % über deinem
Vergleichswert“); seit v3.6.0 steht dort auch das Wasser je Person gegen den
Richtwert aus den Einstellungen. Fehlt ein Wert, führt ein Link direkt zum Feld.
Tabellen aus Strom- und Heizspiegel liefert die App nicht mit — ihre Nutzung
verlangt eine Genehmigung. Mit PV, Wärmepumpe oder Wallbox passt der
allgemeine Stromspiegel nicht; Wärmepumpe und Wallbox rechnet die App deshalb
heraus.

### Kann ich Werte aus dem Portal meines Netzbetreibers übernehmen?

Ja, als Datei: **Haushalt → Zähler → „Zeitreihe importieren“** liest
Viertelstunden-, Stunden- oder Tageswerte aus Portalen von Netzbetreiber,
Messstellenbetreiber, Wechselrichter oder Wärmepumpe. Du sagst, in welcher
Spalte Datum und Wert stehen, ob es Zählerstände oder Verbrauchswerte sind und
in welcher Einheit; die App verdichtet zu Tageswerten. Eine Verbindung zu den
Portalen baut sie nicht auf
([Zeitreihen aus Portalen](../anleitungen/daten-aus-portalen.md)).

### Warum ist mein Gasverbrauch in kWh anders als auf der Rechnung?

Der Gaszähler zählt Kubikmeter; kWh entstehen erst über Zustandszahl ×
Brennwert, und beide ändern sich von Jahr zu Jahr. Solange nur der
Standardfaktor 11,5 eingetragen ist, weicht das Ergebnis ab. Die Faktoren der
Rechnung gehören mit ihrem Stichtag in die Liste unter Haushalt →
Verbrauchsarten.

### Warum sind Analyse oder Prognose leer?

Weil noch zu wenig Daten da sind. Die Wetterbereinigung braucht 12 Monate mit
mindestens 8 verwertbaren Punkten, Anomalien 5 Monate, eine Effizienzklasse ein
ganzes Jahr (360 abgedeckte Tage) und die Wohnfläche. Außerdem braucht jede
Auswertung mit Heizgradtagen Temperaturen für den eigenen Standort (Verbindungen →
Wetterdaten).

### Warum fehlt die Effizienzklasse?

Klassen gibt es nur für ganze Jahre und nur in Ländern mit einer Skala
(Deutschland: GModG, bis Juli 2026 GEG). Anderswo zeigt die Karte kWh/m²·a und nennt den Grund.

### Was heißt „geschätzt“?

Zwischen der letzten Ablesung und heute kennt die App keinen Stand. Für den
Saldo nach Kalender schätzt sie den Verbrauch aus dem Heizmodell bzw. dem
üblichen Tagesverbrauch und sagt, ab wann geschätzt ist. Bei Heizöl und Pellets
ist alles nach der letzten bekannten Füllmenge geschätzt.

### Was ist eine Zäsur?

Eine bauliche Änderung mit Datum — neue Heizung, Dämmung, Fenster —, die am
Zähler eingetragen wird. Ab dort rechnen alle Auswertungen neu, und eine
Vorher-nachher-Kennzahl zeigt die Wirkung ([Szenario Eigenheim](../verstehen/08-szenario-eigenheim.md)).

### Ich wohne nicht in Deutschland — geht das?

Ja. Das Land unter Einstellungen → Region und Sprache setzt Währung,
Formate, Zeitzone, Wetterstandort, Heizgrenze, CO₂-Faktor und Gaseinheiten.
Deutsch geprägt bleiben Effizienzklassen und Sonderkündigungsrecht
([Länderprofile](../verstehen/14-laenderprofile.md)). Die ⓘ-Erklärungen nennen
die Begriffe so, wie sie auf der Rechnung deines Landes stehen, und der
Tarifwechsel verlinkt den amtlichen Tarifvergleich, wo es einen gibt.

### Zwei Sprachen im Haushalt — geht das?

Ja, seit v3.1.0. Unter Einstellungen → Region und Sprache wählt jedes
Gerät seine **Deine Sprache**; der Browser merkt sie sich, am
Server ändert sich nichts. Daneben steht die **Sprache, Vorgabe für alle**: Sie gilt für Geräte ohne eigene Wahl und für alles, was ohne
Gerät entsteht — PDF-Jahresbericht, CSV-Dateien, Meldungen an Home Assistant.
Die Druckansicht des Jahresberichts folgt der Sprache des Geräts.

## Daten und Betrieb

### Wo liegen meine Daten, und wie sichere ich sie?

Als JSON-Dateien im Datenverzeichnis (`data/`, im Docker-Container `/data`).
Eine vollständige Sicherung lädt Einstellungen → Daten und Sicherung → **Sicherung
herunterladen**; vor jedem Einspielen legt die App selbst eine Sicherung an.

### Welche Daten verlassen meinen Server?

Nur die Anfragen an Open-Meteo: der tägliche Wetterabgleich mit dem auf rund
1 km gerundeten Standort (abschaltbar unter Verbindungen → Wetterdaten) und
die Ortssuche, wenn du sie benutzt. Dazu, nur wenn du ihn einträgst, die Fotos
an deinen eigenen Texterkennungsdienst — und der muss im Heimnetz stehen
([Texterkennung](../anleitungen/texterkennung.md)) — und, seit v3.1.0 nur auf
Knopfdruck („Von SMARD laden“), der Abruf der Börsenstrompreise von SMARD, der
Plattform der Bundesnetzagentur, und seit v3.15.0 bei Ausfall oder Lücken im
selben Knopfdruck von Energy-Charts (Fraunhofer ISE, dieselben Daten); dabei
gehen nur Zeitraum und Gebotszone hinaus, nichts von dir. Wie bei jedem Abruf
im Netz sieht der Anbieter dabei die Adresse deines Servers. Nach ihren
Datenschutzerklärungen (Stand Dezember 2026) speichert SMARD sie anonymisiert,
Energy-Charts löscht seine Protokolle nach 30 Tagen. Keine Konten,
keine Telemetrie, keine Werbung.

Zwei weitere Wege sind aus, bis jemand sie einschaltet, der die Installation
verwaltet:

- **Benachrichtigungen an Home Assistant** *(v3.9.0)*: Titel und Text
  fälliger Termine, Fristen und Warnungen und die Namen neuer Dokumente, nur an
  dein Home Assistant (in der App über den Supervisor, sonst an die Adresse,
  die du einträgst):
  [Home Assistant, Schritt 6](../anleitungen/home-assistant.md#schritt-6--benachrichtigungen-an-home-assistant-v390).
- **Auslesen im Posteingang über einen Cloud-Dienst** *(v3.7.0)*: Die App
  fragt vorher und schickt das Dokument dann an den gewählten Dienst, je nach
  Anbieter das PDF oder nur seinen Text:
  [Posteingang → Datenschutz](../anleitungen/posteingang.md#datenschutz-was-wohin-geht).

### Kann ich die App auf dem iPhone nutzen?

Ja, im Browser im Heimnetz; als App auf dem Home-Bildschirm mit HTTPS. Siehe
[Auf dem Handy nutzen](handy.md).

### Kann mir die App Fristen nach Home Assistant melden?

Ja, seit v3.9.0: Verbindungen →
Benachrichtigungen. In der App für Home Assistant genügt der Schalter, sonst ein
Webhook oder Adresse und Token. Fällige Termine, Fristen, Warnungen und neue
Post kommen je einmal an, in der Sprache der Installation
([Home Assistant, Schritt 6](../anleitungen/home-assistant.md#schritt-6--benachrichtigungen-an-home-assistant-v390)).

### Kann ich Fristen in meinem Kalender sehen?

Ja, seit v3.1.0 als Kalender-Abo: unter **Zu tun → Termine → Im
Kalender abonnieren**. Darin stehen Termine, Kündigungsstichtage,
Vertragsenden, Preisgarantien, Preiserhöhungen und fällige Ablesungen, zur
Miete auch die Fristen der Nebenkostenabrechnung; der Kalender holt sie alle
12 Stunden neu. Wie das in Apple Kalender, Thunderbird
oder Google Kalender geht, steht unter [Fristen im Kalender](../anleitungen/kalender.md).

### Wie drucke ich den Jahresbericht?

Unter **Auswertungen → Jahresbericht** das Jahr wählen und **Druckansicht
öffnen**, dann **Drucken / als PDF sichern**: Der Druckdialog des Browsers
druckt auf Papier oder sichert eine PDF-Datei; Seitenleiste und Knöpfe
erscheinen dabei nicht. Am iPhone geht das über **Teilen → Drucken** — dort
lässt sich der Bericht auch als PDF sichern oder weitergeben. Die Druckansicht
steht in der Sprache des Geräts. Darunter gibt es weiterhin die fertige
PDF-Datei in der Standardsprache der Installation.

### Welches CSV-Format soll ich exportieren?

Für Excel, LibreOffice oder Numbers die **Tabelle in der Standardsprache**
(Einstellungen → Daten und Sicherung → Datenexport, empfohlen): Spaltennamen, Dezimalzeichen
und Datum passen zur Sprache, die Datei öffnet sich mit einem Doppelklick
richtig. Für Skripte **CSV-Format 1**: <!-- doc-claim: csv-format-1 -->Neue
Spalten kommen nur hinten hinzu, die bestehenden bleiben, wie sie sind; lies
eine Spalte am besten nach ihrem Namen.<!-- /doc-claim --> Beide lassen sich
wieder importieren ([CSV-Formate](../referenz/api.md#csv-formate-v310)).

### Wie aktualisiere ich?

Docker: das neue Image holen und den Container neu anlegen — das Datenvolume
bleibt. Ohne Docker: `git pull` (oder die Dateien ersetzen). Datenformate hebt
die App beim Start selbst an; eine Sicherung vorher schadet nie
([Installation](../betrieb/installation.md)).

### Kann ich die App aus dem Internet erreichbar machen?

Ja, aber nur mit Anmeldung (Einstellungen → Zugang und Sicherheit) und hinter HTTPS. Die
Checkliste steht unter [Sicherheit & Netzbetrieb](../betrieb/sicherheit.md).

### Was kostet der Energietracker?

Nichts. Seit Version 3.0.0 steht er unter der
[GNU AGPL v3.0 oder neuer](../../LICENSE); Versionen bis 2.16.0 bleiben unter
der MIT-Lizenz verfügbar, unter der sie erschienen sind.

### Was bedeutet die AGPL für mich?

Für die eigene Installation nichts: nutzen, ändern und weitergeben ist frei.
Wer eine veränderte Fassung anderen als Netzdienst anbietet, muss ihnen auch
deren Quellcode zugänglich machen. Unter Einstellungen → System führt ein Link
zum Quellcode genau der laufenden Version.

### Wo melde ich einen Fehler oder einen Wunsch?

In den [GitHub-Issues](https://github.com/Bingerminger/energietracker/issues).
Bei einem Fehler hilft die Diagnose unter Einstellungen → System (Version,
Schema, Schreibrechte).

---

[← Kompendium-Index](../README.md)
