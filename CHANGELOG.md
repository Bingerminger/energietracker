# Changelog

Alle nennenswerten Änderungen werden hier dokumentiert. Format orientiert
sich an [Keep a Changelog](https://keepachangelog.com/de/1.1.0/) und
[Semantic Versioning](https://semver.org/lang/de/).

---

## [3.15.1] — 2026-12-29 — Fehlerkorrekturen: Vergleiche, Werkstatt, Jahreswechsel, Posteingang

PATCH-Release ohne neue Funktion und ohne Schemaschritt (bleibt 1.8.0). Wir haben 3.15.0 nach dem Release noch einmal
gründlich nachgerechnet und beheben **die gefundenen Fehler auf einmal**. Einige Zahlen ändern sich dadurch, sie stehen
unten gesammelt mit alt und neu. **Gespeicherte Daten ändert das Update nicht.**

### Kurzfassung

- **Vergleiche mit gleichen Seiten** ([#134], [#135]): Ein Angebot mit genau deinen Preisen ergibt jetzt überall 0 €
  Unterschied, auch mit § 14a Modul 1 und bei Fernwärme mit Leistungs- und Messpreis.
- **Jahreswechsel** ([#136], [#137], [#138]): Die PV-Einspeisung mit Abschlagsplan meldet am 1. Januar nicht mehr „Abschlag
  zu hoch“, und ein erster Abschlag im Folgemonat zählt vom ersten Vertragstag an.
- **Posteingang** ([#139], [#140]): Aus „monatlich, erstmals fällig am …“ wird keine Zahlung im Jahr mehr, und unklare
  Preise bleiben offen, statt still im Vertrag zu landen.
- **Sicherung** ([#142]): Ein beschädigter Beleg macht keine Sicherung mehr unbrauchbar. Die App nennt ihn.
- **Werkstatt** ([#144] bis [#148]): Gruppen, Förderung, lange Kredite, leerer Grundpreis und knappes Budget rechnen richtig.
- **Zählerstände** ([#141], [#152]): Zwei Stände am selben Tag und zwei Zählertausche ohne Ablesung dazwischen verlieren
  keinen Verbrauch mehr.
- **CO₂-Kosten mit dem Vermieter** ([#150], [#151]): Ganzes Jahr und Teiljahr rechnen gleich, nach einem Lieferantenwechsel fehlt
  kein Teil des Jahres mehr, und die App nennt die nächste offene Frist.
- **Balkonkraftwerk und PV** ([#155]): Monate ohne Strompreis zählen bei „Wann ist die Anlage bezahlt?“ nicht mehr als 0 €.
- **Verträge und Subzähler** ([#153]): Ein Warmwasser-Zähler mit eigenem Vertrag hinter dem Gaszähler und ein Vertrag, der mitten im
  Monat endet, rechnen richtig ab.

### Für bestehende Installationen

- ⚠ **Bitte einmal prüfen: Verträge aus Rechnungen** ([#139], [#140]). Schon angelegte Verträge ändert das Update nicht.
  - **Abschlag:** Steht unter der Abschlagszeile ein einzelner Tag, etwa „Termine laut Rechnung: 01.05.2026, danach
    jährlich zu denselben Tagen“, und du zahlst monatlich? Dann stell den Rhythmus der Zeile auf „alle 2 Monate“, gleich
    wieder auf „jeden Monat“ und speichere.
  - **Preise:** Ist der Arbeitspreis auffällig niedrig? Liegt der Abwasserpreis über dem gedruckten? Dann bitte berichtigen.
  - **Offene Dokumente** im Posteingang zeigen die neuen Vorschläge sofort. Nur wenn Menge und Preis dieselben Ziffern
    haben, braucht es „Neu auslesen“.
- ⚠ **Bitte eine neue Sicherung anlegen** ([#142]): Sicherungen, die bis 3.15.0 mit einem beschädigten Beleg entstanden
  sind, lassen sich weiterhin nicht einspielen. Nennt die App nach „Sicherung speichern“ keinen Beleg, ist alles in Ordnung.
- ⚠ **CSV-Import mit mehreren Ständen am selben Tag** ([#141]): Hast du dieselbe Tabelle mehrmals eingelesen, lies sie noch
  einmal ein. Danach gilt die letzte Zeile des Tages.
- ⚠ **CO₂-Kosten nach einem Lieferantenwechsel** ([#151]): Bitte unter „Zu tun“ nachsehen, ob für dich eine Frist läuft. Mit zwei
  Gasrechnungen in einem Jahr verschwand die frühere bisher.

### Fixed

#### Tarifvergleich, dynamischer Tarif und § 14a

- **Beide Seiten gleich gerechnet** ([#134]): Im Rückblick und auf der Karte „Lohnt sich ein dynamischer Tarif?“ zählte die
  Netzentgelt-Reduzierung nach § 14a Modul 1 nur bei deinem Vertrag, bei Fernwärme im Rückblick auch Leistungs- und Messpreis. Ein
  Angebot sah dadurch zu teuer oder zu günstig aus. „Wechsel prüfen“ rechnet beides jetzt auf beiden Seiten mit.
- **Nur ganz abgerechnete Monate** ([#134]): Monate ohne Vertrag oder mit Beginn, Ende oder Lücke im Monat zählten gegen das
  volle Angebot. Jetzt zählen nur ganz abgerechnete Monate, und die App sagt, wie viele es sind.
- **Dynamischer Tarif mit deinem Lastgang** ([#135]): Hat die Wärmepumpe oder Wallbox hinter dem Hausanschluss einen eigenen
  Vertrag, rechnete das Angebot mit dem Tagesverlauf des ganzen Hauses. Jetzt ohne sie. Bei HT und NT zählen die
  Viertelstunden beider Zählwerke und ihr Messsystem.
- **§ 14a** ([#149]): Modul 3 am Vertrag einer Zählergruppe wird ausgewertet. Kostet Modul 3 mehr, als es spart, zeigen Karte
  und Jahresbericht den Verlust, die Karte daneben das Ergebnis ohne Modul 3. Modul 1 zählt ab seinem Beginn und nicht
  mehr, wenn es beendet ist; die Prüfung des Messentgelts teilt die Grenze nach Tagen.

#### Jahreswechsel, Abschlag und Einspeisung

- **PV-Einspeisung mit Abschlagsplan** ([#136]): Zu Jahresbeginn meldete die Karte „Abschlag zu hoch“, obwohl er passte. Das
  betraf Anlagen ohne Einstrahlungsdaten oder mit weniger als einem halben Jahr Zählerständen. Die App nennt jetzt erst
  einen Betrag, wenn im Abrechnungsjahr mindestens so viele Tage gemessen sind, wie noch fehlen. Bis dahin steht dort „Noch
  keine Erwartung“; der Sensor in Home Assistant meldet „unbekannt“.
- **Beginn mitten im Jahr** ([#136]): Mit Abschlagsplan zählen Abschläge, Vergütung und Auszahlungen ab deiner ersten Ablesung.
  Bisher standen die Abschläge aller Monate gegen eine Vergütung, die erst mit ihr begann.
- **Wasser ohne Abschlag** ([#136]): Vom 1. Januar bis zur ersten Ablesung stand „Abschlag passt“ und „ausgeglichen“ da. Jetzt steht
  dort „Noch zu wenig Ablesungen“.
- **Erster Abschlag erst im Folgemonat** ([#137]): Bis dahin stand „Kein Abschlag eingetragen“ da, und als Kosten nur der Rest
  nach Abzug der Abschläge. Jetzt zählt der eingetragene Abschlag vom ersten Vertragstag an, und die Karte nennt ihn mit seinem Tag.
  Der Jahresbericht rät nicht mehr zu einem Abschlag, den es nicht gibt.
- **„Preis ab 1. Januar fehlt“** ([#138]): Der Hinweis bleibt, wenn du nur den neuen Betrag für Modul 1 einträgst.

#### Posteingang

- **Ein einzelner Fälligkeitstag** ([#139]): Stand auf der Rechnung „110 € monatlich, erstmals fällig am 01.05.“, zählte die App
  danach eine einzige Rate im Jahr. Der Saldo zeigte eine hohe Nachzahlung. Jetzt ist der Tag der Beginn, danach geht es im
  Rhythmus der Rechnung weiter.
- **Zweifelhafte Preise bleiben offen** ([#140]):
  - Mehrere Arbeitspreise am selben Tag (Tag- und Nachttarif, Stromsteuer in eigener Zeile): Bisher kam nur die letzte Zeile
    in den Vertrag. Jetzt bleibt der Preis offen, und der Vertrag ist nicht vorab angehakt.
  - Trinkwasser mit 7 % und Abwasser ohne Umsatzsteuer: Die 7 % kommen nicht mehr auf den Abwasserpreis.
  - Ein Preis ohne erkannte Einheit, ohne Tag oder ohne Sparte und ein Grundpreis ohne „je Monat“ oder „je Jahr“ stehen als
    offener Punkt am Vorschlag.
  - „7.600 kWh x 7,60 ct/kWh“: Menge und Preis mit denselben Ziffern werden nicht mehr verwechselt.
  - „Grundversorgung“ oder „Sondervertrag“ kommt nur in den Vertrag, wenn es auf der Rechnung steht.
  - Ein neuer Abschlag ohne lesbaren Beginn und ein unsicher gelesener Fälligkeitstag werden genannt.

#### Werkstatt „Was können wir sparen?“

- **Gruppen** ([#145]): Zähler mit einem gemeinsamen Vertrag (etwa HT und NT) rechnen wie ein Zähler. Bisher fehlte ihr
  Grundpreis, und eine neue Heizung ersetzte nur das erste Zählwerk. Die Prognose einer Gruppe, deren Zähler eigene Verträge
  haben, zählt jetzt deren Grundpreise.
- **Angebote** ([#134], [#146]): Ein Angebot mit deinen heutigen Preisen ergibt 0 € Unterschied. Lässt du den Grundpreis leer,
  bleibt er wie heute.
- **Geld** ([#144]): Eine Förderung zählt nur bei einer neuen Heizung und beim Dach, zur Miete beim Balkonkraftwerk. Läuft ein
  Kredit länger als 20 Jahre, wird die Restschuld vom Plus abgezogen und genannt. Der Ersatz des Speichers zählt nur mit einem
  Speicher. Der Rechenweg nennt alles, was man zum Nachrechnen braucht.
- **Wärmepumpe und Strom** ([#147]): Die Arbeitszahl aus einem Angebot ändert die vorhandene Hybridheizung nicht mehr. „Weniger
  Strom“ meint den Haushalt, nicht die Wärmepumpe mit eigenem Vertrag.
- **Suche** ([#147]): Auch bei knappem Budget schlägt sie die beste PV-Größe vor, nicht nur die nächste grobe Stufe.
- **Zur Miete** ([#146]): Steht in den Einstellungen „zur Miete“, beginnt die Werkstatt mit Miete und schlägt ein Balkonkraftwerk vor,
  nicht PV-Anlage, Speicher und Dach. Die Demo der Miethaushalte ebenso.
- **Gemerkte Varianten** ([#148]) bleiben beim Wechsel auf eine andere Seite stehen, bis sich Daten ändern.
- **Suche abbrechen** ([#148]): Die Seite bleibt nicht mehr leer und zeigt keine Vorschläge zum alten Budget. Sie sagt, dass die Suche
  abgebrochen ist, und bietet „Erneut versuchen“ an.
- **Tastatur und Maus** ([#148], [#156]): Nach jeder Eingabe bleibt der Fokus am Regler, Feld oder Knopf. Nach dem Eintragen eines Werts
  trifft auch der erste Klick auf eine Kachel.
- **Namen** ([#148]): Eine neue Heizung heißt im Bericht „Heizung“ statt „Weitere Änderung“; auch § 14a, das Abmelden des
  Gasanschlusses und der Umbau für Modul 2 haben überall ihren Namen.
- **Wie sicher ist das?** ([#148]) sagt „in keinem der Fälle“ nur noch, wenn es wirklich keiner ist.
- **Außerhalb Deutschlands** ([#148]): kein Hinweis mehr auf die Bundesnetzagentur, keine Frage nach dem Smart Meter und keine
  Erklärung der deutschen Einspeisegrenze.

#### Zählerstände und Rechnung prüfen

- **CSV-Import mit zwei Ständen am selben Tag** ([#141]): Es gilt bei jedem Import die letzte Zeile des Tages, wie die Vorschau
  sagt. Bisher überschrieb beim zweiten Einlesen derselben Tabelle die frühere Zeile den Stand. Am Tag eines Zählertauschs gilt
  das je Gerät, auch beim Umzug.
- **Zwei Zählertausche zwischen zwei Ablesungen** ([#152]): Der Verbrauch des Zählers dazwischen zählt mit.
- **Zwei verschiedene Stände am selben Tag** ([#152]): Kein Verbrauch geht mehr verloren, es gilt der zuletzt angelegte. Steht
  neben deinem Stand einer „nur für die Abrechnung“, rechnen Kosten, Saldo und „Rechnung prüfen“ mit diesem und die
  Monatswerte mit deinem. Beim Bearbeiten fragt die App jetzt wie beim Anlegen, ob sie einen vorhandenen Stand ersetzen soll.
- **Rechnung prüfen mit Teilmengen** ([#154]): Hast du nach einem Preiswechsel noch nicht wieder abgelesen, nimmt die App den Preis aus
  deinem Vertrag, statt ihn als fehlend zu melden. Ein falscher Preis auf der Rechnung fällt so auf, auch bei Wasser. „Passt“
  sagt sie erst mit einer eigenen Messung. Fehlt bei HT und NT einem Zählwerk ein Monatspreis, zeigt die Prüfung
  wieder die Zeilen beider Zählwerke; die Summen waren richtig.
- **Zähler „nur Warmwasser“ mit eigenem Vertrag** ([#153]): Hängt er hinter dem Gaszähler und liest du beide selten ab, rechnete der
  Hauptvertrag zu viel Verbrauch. Im Sommer ergab sich rechnerisch ein Minus, das die App auf null setzte, ohne es auszugleichen. Jetzt
  stimmt die Summe zwischen zwei Ablesungen, in den Monatswerten, im Saldo, im Abrechnungsjahr und in „Rechnung prüfen“.
- **Vertrag, der mitten im Monat endet oder beginnt:** War der letzte Stand geschätzt oder sind mehrere Zähler eine Gruppe (etwa HT und
  NT), zählte „Saldo am …“ die Kosten dieses Monats nur zum Teil. Jetzt zählen alle Tage des Vertrags, wie in „Rechnung prüfen“.

#### CO₂-Kosten mit dem Vermieter

- **Eine Menge je Jahr** ([#150]): Liest du Gas selten ab, zählt das ganze Jahr jetzt dieselbe Menge wie dein Vertrag, nach
  Gradtagzahlen. Bisher rechnete die Aufteilung ein volles Jahr nach Tagen und ein Teiljahr nach Gradtagzahlen; ein Einzug am 2. statt
  am 1. Januar konnte die Stufe ändern. Auch das CO₂ der Abrechnungsjahre und die Jahressumme für Home Assistant (`year_to_date`)
  folgen jetzt der Aufteilung.
- **Nach einem Lieferantenwechsel** ([#151]): Fehlt eine von zwei Gasrechnungen des Jahres oder trägt sie keine CO₂-Angaben, kommen
  ihre Tage aus deinem Verbrauch. Bisher galt der Ausstoß der ersten Rechnung als der des ganzen Jahres, Stufe und Erstattung waren zu
  niedrig. Passen die Rechnungen nicht zum Jahr, nennt die Karte die Tage.
- **Frist für die Erstattung** ([#151]): Bei zwei Gasrechnungen im Jahr nennt die App die nächste offene Frist.
- **CO₂-Szenario der Prognose** ([#150]): Der Aufschlag je kWh wird nur einmal gerundet.

#### Sicherung, Dokumente und Beispielhaushalt

- **Beschädigter Beleg** ([#142]): War die Datei eines Belegs auf der Platte beschädigt, ließ sich keine danach angelegte
  Sicherung einspielen, auch „Zum Stand davor“ nach einem Beispielhaushalt nicht, und die App sagte nichts. Jetzt prüft sie
  jeden Beleg beim Sichern, lässt einen beschädigten aus und nennt ihn: nach „Sicherung speichern“, unter „Zu tun“ und in
  `/api/health`.
- **Sicherung während einer Änderung** ([#142]): Wurde beim Herunterladen ein Beleg gelöscht oder kam die erste Viertelstunde einer
  Reihe an, war die Datei unbrauchbar. Dasselbe galt für eine beschädigte Viertelstundenreihe.
- **Dokumente und Posteingang** ([#142]) öffnen sich auch, wenn eine von Hand geänderte Sicherung unlesbare Werte mitgebracht hat.
- **Dokument an zwei Verbrauchsarten** ([#143]): Legtest du ein Dokument zusätzlich an einem Zähler einer anderen Verbrauchsart
  ab, verschwand es vom Vertrag. Jetzt steht es an beiden Stellen. Verlorene Zuordnungen kommen nicht von selbst zurück; leg das
  Dokument am Vertrag wieder ab.
- **Fotos von Rechnungen und Verträgen** ([#143]) bleiben wie PDFs unter „Dokumente“, wenn du Werte oder einen Zähler samt Daten
  löschst. Bisher waren sie nach 24 Stunden weg.
- **Dialog „Dokument“** ([#156]): Erst wählen, dann **„Ablegen“**; bisher legte ein getippter Buchstabe sofort ab. Der
  Tastaturfokus bleibt an seiner Stelle und kehrt beim Schließen in die richtige Zeile zurück.
- **Beispielhaushalt verlassen** ([#160]): Hatte Home Assistant inzwischen viele Stände geschickt, dauerte „Zum Stand davor“ auf
  kleinen Servern sehr lange, weil die App nach jedem Stand alle Ablesungen neu prüfte. Jetzt prüft sie nur, was neu ist.

#### Balkonkraftwerk und PV

- **Wann ist die Anlage bezahlt?** ([#155]) Monate ohne Strompreis zählten als 0 € und machten den Nutzen zu klein. Jetzt bleiben sie
  draußen, und die App sagt „ohne … Monate: Strompreis fehlt“ mit dem Weg zum Vertrag. Kennt sie weniger als zwölf Monate, steht „aus …
  Monaten hochgerechnet“ dabei. Das gilt auf der Übersicht, der Kachel, der Karte und im Jahresbericht.

#### Anmeldung, Betrieb und Bedienung

- **Anmeldung wieder einschalten** ([#157]): Hattest du „admin“ gelöscht, legt die App ihn mit dem neuen Passwort wieder an. Bisher
  galt das neue Passwort für niemanden. Die übrigen Personen behalten Rolle und Passwort.
- **Verträge und Zeiträume** ([#158]): Eine abgewiesene Eingabe legt keinen Zähler mehr an.
- **Docker** ([#158]): Eine viel zu große Zahl in `ET_FPM_MAX_CHILDREN` ergibt eine Warnung und die Vorgabe 5.
- **Bildschirmleser** ([#156]): In „Rechnung prüfen“ und beim Mietverhältnis haben alle Felder in Zeilen einen Namen.
- **Offline erfasste Stände** ([#156]): Beim Nachsenden kommt eine Meldung statt mehrerer.
- **Lesbarkeit** ([#156]): mehr Kontrast bei den Prioritäten im dunklen Jahresbericht und bei vorhandenen Einträgen im Posteingang.

#### Doku

- **Posteingang** ([#159]): wann eine übernommene Gutschrift nicht unter „Auszahlungen“ der Karte steht.
- **Hilfe in der App** ([#159]): In einigen Absätzen und Listenpunkten fehlte die erste Zeile.
- **Jahresabrechnung und Umzug** ([#159]): was nach einer von Hand gebuchten Rückzahlung im Saldo steht; Stände um 00:00 beim Umzug aus
  Home Assistant.
- **Werkstatt** ([#159]): Die Einspeisevergütung steht mit dem Satz da, den die App vorschlägt, und zweimal 30 % weniger Heizwärme
  sparen 51 %.

### Zahlen, die sich ändern

⚠ Nur in den genannten Lagen, alles andere bleibt auf den Cent gleich. Beispiele aus erfundenen Haushalten.

| Wo | Wann | 3.15.0 | 3.15.1 |
|---|---|---|---|
| Rückblick, Angebot mit deinen Preisen | § 14a Modul 1 mit 150 € im Jahr, 14 Monate | +175,00 € | 0,00 € |
| Rückblick, Angebot mit deinen Preisen | Fernwärme mit Leistungs- und Messpreis, 14 Monate | −518,00 € | 0,00 € |
| Wechsel prüfen, dein Vertrag im 1. Jahr | Wärmepumpe mit Modul 1 | 941,25 € | 788,85 € |
| Wechsel prüfen, dein Vertrag im 1. Jahr | Fernwärme mit Leistungs- und Messpreis | 1.084,25 € | 1.554,65 € |
| Karte „Modul 1 oder 2?“, Vorteil von Modul 2 | Modul 3 kostet 70,08 € | 105,64 € | 175,72 €, ohne Modul 3 105,64 € |
| Einspeisung, Erwartung am 10. Januar | Abschlagsplan, keine Einstrahlungsdaten | −299,40 € | keine Erwartung |
| Einspeisung, „Noch offen“ | erste Ablesung mitten im Jahr | 13,28 € | 97,28 € |
| Abschläge alle zwei Monate, 140 € | nur ein Termin am Vertrag | 140 € im Jahr | 840 € im Jahr |
| Werkstatt, Kredit über 30 Jahre | Plus nach 20 Jahren | 2.946,18 € | −4.834,30 € |
| Werkstatt, Stufe 2, eigener Preis | Grundpreis leer gelassen, im Jahr | 5.286,52 € | 5.550,52 € |
| Zwei Zählertausche in einem Jahr | keine Ablesung dazwischen | 1.320 kWh | 2.040 kWh |
| Zwei eigene Stände am selben Tag | 3.538 und 3.550 | 538 kWh | 550 kWh |
| CO₂-Aufteilung, ganzes Jahr, 68 m² | Gas nur am 1. Mai abgelesen, ungleiche Jahre | Stufe 4, 34,35 € | Stufe 5, 49,31 € |
| CO₂-Aufteilung, 72 m² | zwei Rechnungen, nur die erste mit CO₂-Angaben | Stufe 2, 7,36 € | Stufe 5, 54,61 € |
| Prognose mit CO₂-Szenario 150 €/t | Gas | +1,84 ct/kWh | +1,83 ct/kWh |
| Gaszähler 25.500 kWh, dahinter Warmwasser 10.950 kWh mit eigenem Vertrag | beide einmal im Jahr abgelesen, Hauptvertrag | 16.380 kWh | 14.550 kWh |
| „Saldo am …“, Arbeitskosten bis 15. Juni | Vertrag endet am 15. Juni, letzter Stand geschätzt | 475,50 € | 498,00 € |
| Balkonkraftwerk für 480 €, bezahlt etwa | Strompreis erst ab Oktober 2025 bekannt | Februar 2032 | März 2030 |


Bei zwei Ständen an einem Tag oder zwei Zählertauschen ändern sich Verbrauch, Kosten und Saldo auch in früheren Jahren. Meist steigen
sie um die Menge, die bisher fehlte. Bei Heizgas mit Ständen
neben dem Monatsersten ändern sich CO₂-Kosten und das CO₂ früherer Jahre meist um wenige Cent, Verbrauch, Kosten und Saldo nicht.
„Wechsel prüfen“ ändert die Beträge auf beiden Seiten, der Unterschied bleibt. Wer
zur Miete wohnt, sieht in der Werkstatt andere Beträge, weil sie jetzt mit Miete beginnt. Bei großen Suchen der Werkstatt ändern sich auch
die Liste der Kombinationen und die Linie „Was bringt jeder weitere Euro?“.

### Changed

- **Schnittstelle:** neue Felder, nichts entfällt. Zwei vorhandene Werte sind jetzt `null`, wo die App nichts weiß, statt 0 (unten genannt).
  - `tariff-comparison`: `rows[].vs_real_months` · `dynamic-tariff-check`: `series_missing[]` · `para14a`: `result.without_module3`
    (nur bei einem Verlust) · Befund `metering_cap`: `facts.module_days`.
  - Vertragsstatus, `/api/summary` und KI: `feed_in_outlook_missing`; Vertragsstatus: `next_advance`. `advance_missing` gilt bis
    zum Abrechnungstag statt bis heute.
  - Werkstatt in drei Stufen: Anfrage `tenant`, Antwort `money.rest_debt_eur`, `money.years[].rest_debt_eur`,
    `carriers[].base_eur_month` und mehr Angaben im Rechenweg; `saving.tariffs.*.base_eur_month` darf `null` sein.
  - `POST …/readings/import-csv?dry_run=1`: `effect` und `replaces` je Zeile. `estimate_kwh` und `estimate_m3` einer Teilmenge
    sind `null` ohne eigene Menge.
  - `attachments_damaged` in Sicherungen und Antworten, `checks.attachments` in `/api/health` (Stufe `degraded`), Art
    `attachment_damaged` in Agenda und Aufgaben.
  - `GET /api/co2-costs`: `rows[].emission_days`, `estimated_emissions_kg` zählt auch Tage ohne Rechnung. `GET /api/co2-split`:
    `emission_days`, `estimated_emissions_kg`, `checks` kennt `bill_days`. `co2_scenario.delta_ct_per_kwh` hat fünf Nachkommastellen.
  - `GET /api/pv-summary`: `payback.months`, `months_without_price`, `months_without_readings`, Jahreszeile `months_without_price`,
    Monatszeile `price_missing_days`. Ohne Arbeitspreis sind `bezug_price_ct` und `savings_eur` `null` statt 0.
  - `GET /api/countries`: `feed_in_cap` am Profil Deutschland.
  - `rest_of` und die Zeilen von `…/bill-check` tragen `settled_kwh`, wenn eine Menge zwischen denselben zwei Ablesungen verrechnet ist.

### Security

- Zwei Härtungen: bei den Rechten von Mitgliedern und beim Verbergen von Kennnummern gegenüber der KI-Schnittstelle.

### Bekannte Grenzen

- **Strom mit Wärmepumpe oder Wallbox und eigenem Vertrag:** Liest du den Hauptzähler selten und den Zähler dahinter oft ab, rechnet der
  Hauptvertrag zu viel. Lies beide immer an denselben Tagen ab, dann stimmt die Menge. Eine Lösung, die auch mit Sonnenstrom stimmt,
  folgt in einer späteren Version.
- Haben zwei Gaszähler je einen eigenen Vertrag, zählen in der Werkstatt beide in „Heute“, eine neue Heizung ersetzt aber nur
  den ersten.
- Einspeisung mit Abschlagsplan und ohne Einstrahlungsdaten: Der Betrag bleibt auch ab Juli ein grober Wert, weil jeder restliche
  Monat wie das Mittel zählt. Eine Rechnung nach der Jahreszeit folgt mit [#132].
- CO₂-Aufteilung: Rechnet der neue Lieferant erst nach zwölf Monaten ab, zählt seine Rechnung ganz zum Jahr, in dem sie endet. Das
  Wechseljahr steht dann nur mit der ersten Rechnung da, mit einem Hinweis auf die fehlenden Tage.
- Im Rückblick rechnet ein Angebot mit Preisstufe mitten im Monat diesen Monat mit dem Preis des Monatsersten.

### Migration

Keine. Schema bleibt 1.8.0, Sicherungsformat 3.0, CSV-Format 1.

### Tests

- 6.783 PHPUnit-Tests (3.15.0: 6.351) und 102 Node-Suiten (100). Neu darunter: Jeder Vertrag aller Beispielhaushalte ergibt als Angebot 0 €
  Unterschied; eine Gruppe rechnet wie ein einzelner Zähler; jede Preis- und Abschlagszeile einer Auslesung ist übernommen oder
  genannt; was die App sichert, spielt sie wieder ein, auch wenn währenddessen etwas geschrieben wird.

[#132]: https://github.com/Bingerminger/energietracker/issues/132
[#134]: https://github.com/Bingerminger/energietracker/issues/134
[#135]: https://github.com/Bingerminger/energietracker/issues/135
[#136]: https://github.com/Bingerminger/energietracker/issues/136
[#137]: https://github.com/Bingerminger/energietracker/issues/137
[#138]: https://github.com/Bingerminger/energietracker/issues/138
[#139]: https://github.com/Bingerminger/energietracker/issues/139
[#140]: https://github.com/Bingerminger/energietracker/issues/140
[#141]: https://github.com/Bingerminger/energietracker/issues/141
[#142]: https://github.com/Bingerminger/energietracker/issues/142
[#143]: https://github.com/Bingerminger/energietracker/issues/143
[#144]: https://github.com/Bingerminger/energietracker/issues/144
[#145]: https://github.com/Bingerminger/energietracker/issues/145
[#146]: https://github.com/Bingerminger/energietracker/issues/146
[#147]: https://github.com/Bingerminger/energietracker/issues/147
[#148]: https://github.com/Bingerminger/energietracker/issues/148
[#149]: https://github.com/Bingerminger/energietracker/issues/149
[#150]: https://github.com/Bingerminger/energietracker/issues/150
[#151]: https://github.com/Bingerminger/energietracker/issues/151
[#152]: https://github.com/Bingerminger/energietracker/issues/152
[#153]: https://github.com/Bingerminger/energietracker/issues/153
[#154]: https://github.com/Bingerminger/energietracker/issues/154
[#155]: https://github.com/Bingerminger/energietracker/issues/155
[#156]: https://github.com/Bingerminger/energietracker/issues/156
[#157]: https://github.com/Bingerminger/energietracker/issues/157
[#158]: https://github.com/Bingerminger/energietracker/issues/158
[#159]: https://github.com/Bingerminger/energietracker/issues/159
[#160]: https://github.com/Bingerminger/energietracker/issues/160

---

## [3.15.0] — 2026-12-24 — Was können wir sparen? Werkstatt, Dokumente, dynamischer Tarif

MINOR-Release ohne Schemaschritt (bleibt 1.8.0). Schwerpunkt sind **drei Werkzeuge für Entscheidungen im Haus:** Die
**Werkstatt „Was können wir sparen?“** rechnet das ganze Haus in drei Stufen (heute, sofort sparen, investieren), schlägt
unter einem Budget Kombinationen vor, sagt, **wie sicher** das Ergebnis ist, und gibt alles als **Bericht als PDF** aus.
**Dokumente** liegen an einer Stelle, mit Suche, Filtern und lesbaren Namen ([#124]), und Ablegen oder Löschen verliert
nichts mehr ([#123]). **„Lohnt sich ein dynamischer Tarif?“** legt jedes dynamische Angebot auf deine letzten zwölf Monate
([#88]). Dazu kommen **§ 14a: Modul 1 oder 2?** ([#89]), **Preiswechsel zwischen zwei Ablesungen geteilt wie die
Gasabrechnung** ([#81]), **Preise, Kalender und Aufgaben für Home Assistant** ([#84], [#83], [#86]), das
**Balkonkraftwerk als eigener Fall** ([#100]), die **Gutschrift des Netzbetreibers im Posteingang** (experimentell,
[#82]), der **Abschlagsplan der Einspeisung** ([#128]) und die **Stromsteuer 2027**. Unter der Haube stehen **alle
deutschen Regeln und Jahreswerte in einem eigenen Länderkern**, das Docker-Image läuft auf **PHP 8.6**. **Die Werkstatt je
Zähler entfällt;** jeder ihrer Hebel hat in der Werkstatt in drei Stufen einen Platz. API, CSV-Format 1,
Sicherungsformat 3.0 und Docker-Umgebung wachsen bis auf die mit ⚠ markierten Stellen nur additiv.

### Kurzfassung

- **Werkstatt „Was können wir sparen?“:** oben auf der Seite Prognose, in jeder Stufe der App. **Heute, Sofort sparen,
  Investieren** auf einer Seite; die Treppe oben zeigt, was ihr im Monat zahlt, jeder Regler bewegt sie. Stufe 3 schlägt
  im Budget Kombinationen vor (etwa „Kleinste Belastung“, „Am schnellsten bezahlt“, „Größte Ersparnis“) und zeigt, was das
  jeden Monat heißt, wie lange die **Durststrecke** dauert und ab wann ihr spart. Gerechnet sind Wärmepumpe (auch statt
  Gas), Hybridheizung, Pellets, PV, Speicher, Balkonkraftwerk, E-Auto, Dämmung und „1 Grad weniger“, mit Erspartem oder
  Kredit. **Jeder Wert nennt seine Herkunft:** gemessen, aus eurem Haus, Richtwert mit Quelle oder eigener Wert.
- **Wie sicher ist das?** Unter dem Ergebnis steht, in wie vielen von 100 Fällen sich die Wahl trägt, gerechnet aus 8.192
  Durchläufen mit anderen Preisen, Arbeitszahl, Wetter und Ertrag.
- **Bericht als PDF:** auf jeder Stufe, **mit denselben Zahlen wie die Seite**, kurz oder ausführlich mit Rechenweg,
  Annahmen, Quellen und Fragen für das Angebot eines Fachbetriebs.
- **Dokumente** ([#123], [#124]): ein eigener Menüpunkt **„Dokumente“** mit allen Unterlagen, auch abgelegten und PDFs an
  Rechnungen, mit Suche, Filtern und lesbaren Namen. **Der Posteingang zeigt die offenen.** Ablegen behält die Zuordnung,
  Löschen fragt nach, und **nichts verschwindet mehr von selbst.**
- **Lohnt sich ein dynamischer Tarif?** ([#88]): Unter Wechsel prüfen (Strom, ab „Erfahren“) legt eine Karte jedes
  dynamische Angebot auf deine letzten zwölf vollen Monate, mit Viertelstundenpreisen seit Oktober 2025, als Spanne mit
  genannten Annahmen. Fehlen Börsenpreise bei SMARD, füllt **Energy-Charts** die Lücken. Verträge mit Preisen je Monat
  nennen an jedem Monat, woher sein Preis kommt.
- **§ 14a: Modul 1 oder 2?** ([#89]): Eine Karte unter Wechsel prüfen rechnet für Wärmepumpe oder Wallbox nach, ob ein
  eigener Zählpunkt mit Modul 2 mehr spart als die Pauschale nach Modul 1, **mit PV aus den Viertelstunden**, mit Modul 3
  per Schattenvertrag und mit einem dynamischen Tarif nur für das Gerät. Die Werkstatt rechnet § 14a mit.
- **Preiswechsel zwischen zwei Ablesungen** ([#81]): Die App teilt die Menge wie die Gasabrechnung, **Heizgas nach
  Gradtagzahlen**, alles andere nach Tagen, **rückwirkend für alle Jahre**. Weist die Rechnung **Teilmengen** aus, prüft
  „Rechnung prüfen“ je Teil, bei Wasser je Sparte. „Zu tun“ erinnert, den Stand am Preiswechsel abzulesen.
- **Home Assistant** ([#83], [#84], [#86]): **Preise je Zähler für das Energie-Dashboard**, der Stand um Mitternacht beim
  Push, **Kalender** für Fristen und Abschläge und **Aufgabenlisten** „Zu tun“ und „Hinweise“, die sich in Home Assistant
  abhaken lassen. Die **Integration 1.3.0** macht daraus Sensoren, Kalender und Listen und bringt eine Diagnose ohne deine
  Daten. ⚠ **Die Vorlage für den täglichen Stand läuft jetzt um 0:00 statt 23:55.**
- **Balkonkraftwerk** ([#100]): „Hat sich das Balkonkraftwerk bezahlt gemacht?“ in jeder Stufe, die Ersparnis in der Kachel
  „PV-Erzeugung“, ein eigener Beispielhaushalt und eine Anleitung mit Messsteckdose.
- **Einspeisung:** der **Abschlagsplan des Netzbetreibers** am Vertrag, mit „Abschlag zu niedrig“ oder „Abschlag zu hoch“
  ([#128]), und die **Gutschrift des Netzbetreibers** als Vorschlag im Posteingang (experimentell, [#82]).
- **Neues Jahr ohne neuen Preis und Stromsteuer 2027:** Fehlt ab dem 01.01. ein Preis, sagt es „Zu tun“ vom 01.12. bis
  31.01. Die Stromsteuer sinkt 2027 um 1,95 ct/kWh; der Hinweis kommt deshalb **auch bei einer Preisgarantie** und nennt
  die Senkung als Zahl.
- **Prognose und Ergebnis heißen verschieden** ([#122]): **„Nachzahlung“ und „Guthaben“ stehen nur noch an Ergebnissen.**
  Solange der Zeitraum läuft, sagt die App, ob der Abschlag reicht. **Ohne eingetragenen Abschlag kein Saldo.** Saldo und
  Vertrag stehen oben in Kacheln.
- **CO₂-Preis 2027: 65 € je Tonne**, dazu ein eigener Preis für Fernwärme aus Anlagen im EU-Emissionshandel.
- **Technik getrennt von der Stufe** ([#104]): Der Schalter „Technik und Anbindungen zeigen“ blendet Home Assistant, KI,
  Schlüssel, evcc, Heimnetz, Zugang und System ein, in jeder Stufe. Den Posteingang kann die Verwaltung ausblenden.
- **Verbrauch:** Vergleichsjahr im Monatsdiagramm wählen, auch witterungsbereinigt und im Abrechnungsjahr ([#92]), Foto
  nachträglich an einen Stand ([#93]), Gaszähler „nur Warmwasser“ ohne Witterungsbereinigung ([#102]), unter jedem
  Diagramm die Zahlen als Tabelle.
- **Fehler aus 3.14.0 behoben:** Zählertausch nach vorhandenen Ablesungen ([#111]), Klimanormal nach dem
  Beispielhaushalt ([#112]), „Stehende Stände entfernen“ und bearbeitete Stände ([#113]), Saldo eines Vertrags mit Rück-
  oder Nachzahlung ([#114]), Abschläge aus dem Posteingang ([#115]), Wasser im Mietbericht ([#116]), „Eingerichtet“ und
  KI-Vorschläge ([#117]), Herkunft nach dem Umzug ([#118]), „Sicherung“ statt „Snapshot“ ([#119]), Feld `basic_supply`
  ([#120]), Doku ([#121]) und **alte Stile nach einem Update** ([#127]).
- **Unter der Haube:** der **deutsche Länderkern** (jeder Wert mit Gültigkeit und Quelle, alle Antworten der App vorher und
  nachher Byte für Byte gleich), **PHP 8.6** im Docker-Image und in der CI, die **Zahlen der Startseite mit einer
  Anfrage**, große Sicherungen mit vielen Dokumenten lassen sich wieder einspielen.
- **Nicht in 3.15, anders als mit 3.14.0 angekündigt:** Anleitungen auf Französisch, Italienisch, Spanisch, Portugiesisch
  und Niederländisch und die Länderprofile für Österreich und die Schweiz. Übersetzt wird der Kern der Doku erst mit weiteren
  Ländern. Für Österreich und die Schweiz **suchen wir eine Beispielrechnung** (unter „Bekannte Grenzen“).

### Für bestehende Installationen

- ⚠ **Die Werkstatt je Zähler entfällt:** Regler, Beispielszenarien, Speichern, Laden und Vergleichen, Ergebnis als Bild,
  Monatswerte als CSV, Rangliste, Optimierung unter dem Budget und Modellvergleich. **Jeder Hebel hat in der Werkstatt in
  drei Stufen einen Platz;** „Variante merken“ und der Bericht als PDF ersetzen Speichern, Bild und CSV. **Gespeicherte
  Szenarien hängt der Jahresbericht weiter an.** Alte Lesezeichen führen weiter (`#/forecast/print`, `?preset=cold_winter`
  und `mild_winter` auf den Schalter Winter). `POST /api/forecast/scenario` und das KI-Werkzeug `run_scenario` bleiben.
- ⚠ **Home Assistant, täglicher Stand: bitte umstellen.** In der Automatisierung die Uhrzeit auf **00:00** und im
  REST-Command hinter der `date`-Zeile `"day": "midnight",` einfügen (Anleitung Home Assistant, Schritt 3 und 4). Mit 23:55
  lag der Stand vom Ende eines Tags auf diesem Tag, und jeder Monat bekam den Ersten des Folgemonats. Ältere Stände bleiben;
  am Tag der Umstellung verteilt die App den Verbrauch über zwei Tage, es geht nichts verloren. Ohne `day` im Push bleibt
  alles wie bisher. Beispiele für ioBroker, Node-RED und openHAB stehen auf 0:00.
- **Integration 1.3.0** für Home Assistant erscheint als eigenes Release: Preis-Sensoren, Kalender „Fristen und Termine“
  und „Abschläge“, Aufgabenlisten „Zu tun“ und „Hinweise“, „Diagnose herunterladen“. Dafür braucht sie Energietracker
  3.15.0. **Bisherige Sensoren und Entitäts-IDs bleiben.** Abhaken aus Home Assistant braucht einen Schlüssel „Lesen und
  abhaken“; mit einem Schlüssel, der nur lesen darf, meldet die Integration einen Reparaturhinweis.
- **Hinweis „Stand aus Home Assistant seit … unverändert“:** Er kommt nicht mehr bei Zählern, die zu Recht tagelang stehen
  (PV-Einspeisung, Speicher, Wallbox, Gartenwasser). Je Zähler schaltet „Hinweis bei stehendem Stand“ ihn an oder aus.
- ⚠ **Heizgas mit Preiswechsel zwischen zwei Ablesungen, rückwirkend:** Liegt ein Preiswechsel, die Grenze eines
  Abrechnungsjahrs, ein Monatswechsel oder der Saldobeginn zwischen zwei Ablesungen, verschieben sich Kosten, Saldo,
  Abrechnungsjahre und „Rechnung prüfen“ alter Rechnungen, meist um einige Euro. **Wer anders abgerechnet wird,** wählt am
  Vertrag „Aufteilung bei Preisänderung: nach Tagen“ oder trägt den Stand der Rechnung als Stand „nur für die Abrechnung“
  ein.
- ⚠ **Saldo-Wörter** ([#122]): Eine Prognose sagt nicht mehr „Nachzahlung“ oder „Guthaben“, sondern ob der Abschlag
  reicht. Ohne eingetragenen Abschlag zeigt die App keinen Saldo, sondern die voraussichtlichen Kosten. Das gilt auch für
  Jahresbericht, Mietbericht und die KI-Schnittstelle; die Zahlen bleiben.
- ⚠ **Verträge mit Rück- oder Nachzahlung** ([#114]): Ihr Saldo zählt wie das Abrechnungsjahr nur zusätzliche
  Abschlagszahlungen bis zum Ende. Wer das Ergebnis einer Schlussrechnung von Hand als Rück- oder Nachzahlung eingetragen
  hat, sieht beim beendeten Vertrag wieder dieses Ergebnis, daneben „ausgeglichen am …“. Ausgeglichen mit 0,00 € ist er mit
  der erfassten und gebuchten Schlussrechnung.
- ⚠ **Rechte der Mitglieder:** Zähler anlegen (auch über „Messkonzept einrichten“ und „Haushalt aus Dokumenten“),
  Verbrauchsarten wählen und den Wetterabgleich von Hand starten darf nur die Verwaltung, am Server wie in der Oberfläche.
  Vorschau und Entwurf sehen alle, der automatische Abgleich beim Start bleibt für alle.
- **„Erfahren“ zeigt ohne eigene Wahl jetzt auch Schlüssel, evcc, Heimnetz, Zugang und System** (bisher ab Experte). Der
  Schalter „Technik und Anbindungen zeigen“ blendet sie aus; mit Anmeldung hat jede Person ihre eigene Wahl.
- **Klimanormal** ([#112]): Ein Klimanormal rechnet nur noch am eingestellten Standort. Passt das gespeicherte nicht zum
  Standort, rechnet das Haus bis zum nächsten Wetterabgleich ohne Normal. Liegt nach dem Verlassen eines Beispielhaushalts
  mit einer älteren Version noch genau dessen Normal im Datenordner, steht unter „Zu tun“ ein Hinweis zum Standort.
- **Zwei Reparaturen beim ersten Start:** Ablesungen ab einem Zählertausch, der nach ihnen erfasst wurde, bekommen das
  richtige Gerät ([#111]); abgelegte Dokumente bekommen Vertrag und Zähler zurück, wenn eine Nummer im Dokument eindeutig ist
  ([#123]). Ändert sich etwas, legt die App vorher eine Sicherung an. Wie viele Dokumente es waren, steht nach dem
  ersten Start im Verlauf; für die Ablesungen gibt es dort keinen Eintrag. Beide Reparaturen laufen auch beim Einspielen einer
  älteren Sicherung, dann ohne Eintrag im Verlauf.
- **Docker-Image auf PHP 8.6.** Die App läuft weiter **ab PHP 8.4**; geprüft mit 8.4 bis 8.6. Eine eigene Installation
  braucht **`mbstring` und `iconv`** (ohne `iconv` bricht der PDF-Bericht ab). Im Image regelt **`ET_FPM_MAX_CHILDREN`** die
  Zahl der PHP-Prozesse (Vorgabe 5 wie bisher, auf kleinen Geräten 1 oder 2), und **eine Sicherung lässt sich bis 1 GB
  hochladen** (alle anderen Uploads bis 256 MB).
- **Eigener Webserver vor der App** ([#127]): `.htaccess` und `docker/nginx.conf` liefern Stile jetzt mit
  `no-cache, must-revalidate`. Wer Apache oder nginx selbst konfiguriert, übernimmt die Regel (Doku `webserver.md`).
- **Börsenpreise:** neuer Weg nach außen zu `api.energy-charts.info`, nur auf Knopfdruck und nur bei Ausfall oder Lücken
  bei SMARD. **`ET_MARKET_PRICES=off`** sperrt jeden Abruf von Börsenpreisen.
- **Von Dezember bis Januar** steht unter „Zu tun“ je Vertrag ohne Preis ab dem 01.01. ein Hinweis, bei Stromverträgen mit
  Preisgarantie über den 01.01.2027 wegen der Stromsteuer auch dann. Um Neujahr erinnert „Zu tun“ an den Stand.
- **Stände aus Home Assistant, die du angefasst hast** (Stand, Datum, Notiz, Foto, Merker), gelten als deine und bleiben bei
  „Stehende Stände entfernen“ stehen. Ersetzt ein Umzug oder CSV-Import einen Stand mit anderem Wert, meldet er danach
  `source: csv`.
- ⚠ **Schnittstelle, wer eigene Skripte nutzt:**
  - `role` der Gaszähler (`/api/summary`, `/api/readings-overview`, Jahresbericht, KI) ist `heating` statt leer.
  - `DELETE /api/inbox/{id}` antwortet bei einem zugeordneten Dokument `409` mit der Liste; `?confirm=1` bestätigt.
  - `POST /api/market-prices/sync-smard` und `…/sync-smard-intervals`: `429` nach einer Bitte um Pause, `403` bei
    `ET_MARKET_PRICES=off`; fehlt nichts, ist ein Ausfall von SMARD kein `502` mehr, sondern Erfolg ohne neue Werte.
  - Eine Notiz im Verlauf (`PATCH /api/activity/{id}`, `POST /api/agenda/done`, `POST /api/reminders/{id}/done`) ist nur
    Text oder `null`, sonst `400 errors.activity.noteInvalid`.
  - CSV-Import je Zähler: unveränderte Zeilen zählen als `unchanged`, nicht mehr als `overwritten`.
  - `/api/summary`: `balance` und `projected_end_balance` der Einspeisung sind mit Abschlagsplan der offene Betrag.
  - `/api/summary`: Ohne eingetragenen Abschlag ist `verdict` `null`; die Zahlen bleiben.
  - Zeitreihen-Import einer dichten Reihe und Umzug „Verlauf aus Home Assistant“: Der Stand eines Tags ist der um 0 Uhr,
    neue Importe stehen damit einen Tag später als bis 3.14.
  - `readings.csv` hat hinten eine 13. Spalte „Uhrzeit“.
- **Einige Zahlen ändern sich** (Beispiele unter „Changed“): Heizgas mit Preiswechsel, Saldo eines Vertrags mit Rück- oder
  Nachzahlung, Wasser im Mietbericht, dynamische Angebote und Verträge mit Preisen je Monat, die Prognose eines Zählwerks im
  Gruppenvertrag, CO₂-Preis 2027, das Messentgelt einer PV ab 2027, CO₂ im Abrechnungsjahr an Randmonaten, der Monat
  eines nachträglich erfassten Zählertauschs und ein Haus mit fremdem Klimanormal.

### Added

#### Werkstatt „Was können wir sparen?“

- **Das ganze Haus in drei Stufen auf einer Seite:** **Heute**, **Sofort sparen**, **Investieren**. Die Treppe oben zeigt,
  was ihr im Monat zahlt, jeder Regler bewegt sie. Stufe 3 schlägt im Budget Kombinationen vor und zeigt, was das jeden
  Monat heißt, wie lange die Durststrecke dauert und ab wann ihr spart. **Varianten lassen sich mit „Variante merken“
  nebeneinander vergleichen.** Die Werkstatt steht oben auf der Seite Prognose, darunter je Zähler die Prognose im Detail mit
  „Was wäre wenn“ und CO₂-Preis. Nach dem täglichen Wetterabgleich rechnet sie neu.
- **Was sie rechnet:**
  - Heizungstausch gegen eine **Wärmepumpe, auch bei Gas**, ihr Strom zum Preis des eigenen Stromvertrags und mit der
    eigenen PV; die **Arbeitszahl aus den Heizflächen** (das Baujahr unter Haushalt → Haus schlägt sie vor), mit Heizstab,
    wenn die Wärmepumpe allein nicht reicht.
  - **Hybridheizung** (Gas bleibt, Wärmepumpe dazu) mit dem günstigsten Umschaltpunkt; eine vorhandene lässt sich darauf
    einstellen, eigene Sonne senkt den Umschaltpunkt.
  - **Pelletheizung**, neue Preise für Heizöl und Pellets, „Wärmepumpe besser einstellen“.
  - **PV neu oder erweitert**, Speicher (mit Ersatz nach 15 Jahren), **Balkonkraftwerk** nach § 8 Abs. 5a EEG (Module bis
    2 kWp, Wechselrichter 800 VA), E-Auto mit gespartem Kraftstoff.
  - **Dämmung der obersten Geschossdecke** aus der Physik (Fläche, U-Werte, Gradtage), abgeglichen mit dem gemessenen
    Verbrauch.
  - **„1 Grad weniger“, auch mit Wärmepumpe:** Heizanteil aus dem Sommer, Wirkung aus den Heizgradtagen, mit Spanne
    (Heizgrenze ± 1 Grad, mit und ohne Heizmodell).
  - Ein günstigerer Vertrag oder ein bestimmtes Angebot aus „Wechsel prüfen“, mit Erspartem oder **Kredit**.
- **Jeder Wert mit Herkunft:** gemessen, aus eurem Haus, Richtwert mit Quelle und Stand, Vorgabe der App, Annahme der App
  oder eigener Wert. Vorbelegt ist, wo es eine belegte Zahl gibt: **Richtwerte für Deutschland** zu PV und Speicher nach
  Größe, Wärmepumpe, Balkonkraftwerk, Wartung, Kreditzins und Kilometern eines E-Autos, mit Quelle im Länderkern. **Der
  Zuschuss bleibt leer.** Fehlt ein Wert, sagt die Werkstatt einmal, warum, und wo es die Zahl gibt.
- **Mieter** sehen, was sie selbst dürfen: Sparen und Balkonkraftwerk.
- **Stufe 1 „Heute“ zeigt das Haus, wie es ist:** Heizlast, Wärme für die Räume, Warmwasser, die Arbeitszahl, ab der eine
  Wärmepumpe günstiger wäre, und die Heizkurve ändern sich nicht mit den Hebeln von Stufe 2 oder der Wahl in Stufe 3. Seite,
  Bericht und KI nennen eine Heizlast, dieselbe wie der Vorschlag für die Leistung der neuen Wärmepumpe.
- **„… € weniger im Monat“** ist der Unterschied im Jahr ÷ 12, gerundet, und die Hebel einer Stufe ergeben ihn. Stufen und
  Unterschiede sind je für sich gerundet und können um 1 € auseinanderliegen.
- **Wärmepumpe mit eigenem Vertrag hinter dem Hausanschluss:** In „Euer Haus heute“ steht ihre Menge als „davon …, schon in
  „Strom“ enthalten“, im Bericht ohne eigenes CO₂ und mit einem Satz unter der Tabelle.
- **Das Budget ändert nur die Vorschläge.** Eine eigene Wahl, auch ein übernommener Vorschlag der KI, bleibt stehen.
- In Aufzählungen heißt es „Wärmepumpe“ („Eure Wahl: Wärmepumpe, PV 8 kWp, Speicher 5 kWh“); die Kachel „Nur Wärmepumpe“
  bleibt.
- **Für Experten dieselbe Seite eine Ebene tiefer** (Ansicht „Experte“): Heizlast, Heizkurve, Umschaltpunkt, Leistung der
  Wärmepumpe, Modell der Prognose, eigene Maßnahmen, Preis von Hand, „Geld über die Jahre“ (Preisentwicklung, Wartung,
  Abzinsung, Ersatz des Speichers), „So setzt sich Stufe 3 zusammen“, **„Was bringt jeder weitere Euro?“**, der Rechenweg
  je Betrag und der Smart Meter einer neuen PV. **„Alle Kombinationen“** (sortierbar nach Anschaffung, Ersparnis, Plus und
  „bezahlt“) und **„Annahmen der Rechnung“** klappen auf wie „Daten als Tabelle“, rechts die Zahl.
- **Wie sicher ist das?** Unter dem Ergebnis steht, **in wie vielen von 100 Fällen sich die gewählte Lösung trägt** und wo
  das Plus nach 20 Jahren meist liegt. Die App rechnet dafür **8.192 Durchläufe** mit anderen Preisen, Arbeitszahl, Wetter
  und Ertrag (Sobol-Punkte mit Owen-Verwürfelung, fester Startwert). Antippen zeigt den Rechenweg mit jeder Annahme und
  ihrer Herkunft. Für Experten: was das Ergebnis am stärksten bewegt, der Fächer der Ersparnis über die Jahre und nach wie
  vielen Jahren das Geld wieder drin ist, jede Grafik mit Tabelle; die Streuungen lassen sich einstellen.
- **Bericht als PDF:** Auf jeder Stufe erzeugt der Knopf **„Bericht als PDF“** den Bericht auf dem Server, **mit denselben
  Zahlen wie die Seite**. Ausführlich mit neun Kapiteln (Auf einen Blick, Euer Haus heute, Sofort sparen, Investieren, Euer
  Geld, Wie sicher ist das?, So haben wir gerechnet, Annahmen und Quellen, Nächste Schritte) und Anhang, oder kurz mit den
  Kapiteln 1 bis 5. **Jede Formel steht mit den Zahlen des Hauses da, jeder Wert mit Herkunft und Quelle.** Sieben
  Sprachen; in der Demo für den Anfang der Seite.
- **§ 14a in der Werkstatt** ([#89]): Eine neue Wärmepumpe oder Wallbox bekommt das reduzierte Netzentgelt nach § 14a
  EnWG, Modul 1 oder Modul 2, das bessere. **Modul 1 gilt je Zählpunkt (Marktlokation) nur einmal.** Modul 2 zählt, wenn
  ihr den Umbau für den zweiten Zählpunkt eintragt; er steht dann bei der Anschaffung. Die Suche rechnet § 14a mit und sagt,
  wann es den Ausschlag gab. Für eine vorhandene Wärmepumpe oder Wallbox ohne § 14a gibt es in Stufe 2 den Hebel **„§ 14a anmelden“**.
  Im Experten stehen Modul, Netz-Arbeitspreis mit Herkunft, Netzbezug und Rechenweg je Gerät, dieselben Sätze im Bericht.
- **CO₂-Preis ab 2028:** Steht in den Einstellungen unter „Rechnen“ ein „Szenario: CO₂-Preis“ (derselbe Wert wie in der
  Prognose), rechnet die Werkstatt ab dem Szenariojahr jede kWh Gas und Heizöl mit dem Aufschlag der Prognose, ohne und mit
  der Investition. Das tragen „bezahlt“, das Plus nach 20 Jahren, die Vorschläge und „Wie sicher ist das?“. Unter dem
  Ergebnis steht je Seite „davon CO₂-Preis ab 2028 (150 €/t): … im Jahr“, oben „zu Preisen von heute“ und der Monat ab dem
  Szenariojahr; der Bericht nennt es mit einer Zeile je Jahr. Im Experten lässt sich der Wert für diese Rechnung ändern.
  **Ohne Eintrag ändert sich nichts.**
- **Vorschlag der KI:** Eine KI kann der Werkstatt eine Auswahl vorschlagen (`propose_workshop_scenario`, Bereich
  `mcp_write`): Hebel aus Stufe 2, Technik und Rahmen aus Stufe 3, mit einem Satz, warum. Die App prüft sie gegen die Regler
  der Seite und rechnet sie einmal. In der Werkstatt steht sie als Karte **„Vorschlag der KI“**: Ansehen stellt sie in den
  Vergleich der Varianten, Übernehmen setzt die Eingaben der Seite, Verwerfen lehnt sie ab. **Gespeichert wird dabei nichts,
  übernommen wird immer in der App.** Eine Förderung nimmt die Werkstatt nie an. Dazu der Prompt `workshop_proposal`; im
  Beispielhaushalt „Schaufenster“ zeigt ein Beispiel ohne KI, wie das aussieht.
- **Auch auf kleinen Servern schnell genug:** Bei mehr als 400 möglichen Kombinationen sucht die Werkstatt erst grob (PV
  in Schritten von 4 kWp), dann um die besten Vorschläge jede Größe; **die Vorschläge bleiben dieselben**, und „Womit
  gerechnet ist“ sagt, wie viele Kombinationen gerechnet sind. Der Bericht rechnet die Suche nur einmal.
- **EEG 2027 (BGBl. 2026 I Nr. 426):** Für eine neue PV schlägt die Werkstatt die **Vergütung aus dem Gesetz** vor:
  **7,00 ct/kWh** bei Inbetriebnahme bis 31.07.2027, danach je Halbjahr 1 % weniger, mit Quelle und dem angenommenen Monat
  der Inbetriebnahme (erster Tag des nächsten Monats); ein Satz aus dem Angebot geht vor. Ab 20 kWp und bei Inbetriebnahme
  ab 2031 gibt es keine feste Vergütung, das Feld bleibt offen. Ohne **Smart Meter** speist eine neue PV unter 20 kW
  höchstens 50 % ihrer Leistung ein, von 20 bis unter 100 kW immer; die Werkstatt fragt danach (ja, nein, offen) und
  rechnet die Grenze je Stunde. Solange die EU-Kommission die Zahlungen nicht genehmigt hat, sagt ein Hinweis das. In einer
  Wohnung schlägt die Suche keine PV vor, ein Balkonkraftwerk schon.
- **KI-Schnittstelle:** `get_workshop_stages` liest die Werkstatt in drei Stufen (mit § 14a und dem Hebel „günstigerer
  Vertrag“), `run_house_scenario` die Haushaltsrechnung; beide lesen nur. `get_workshop_stages` nennt die vorgeschlagene
  Vergütung als gesetzlich mit Quelle, `run_house_scenario` die Grenze der Einspeisung (`feed_in_cap`). **Die
  KI-Schnittstelle hat jetzt 24 Werkzeuge** (3.14.0: 20).
- **API:** `POST /api/forecast/scenario/stages` (Werkstatt in drei Stufen), `…/stages/uncertainty` (Wie sicher ist das?),
  `…/stages/report.pdf` (Bericht, `detail` `short` oder `full`) und `POST /api/forecast/scenario/household`
  (Haushaltsrechnung). Alle rechnen nur und schreiben nichts, auch mit einem Schlüssel nur zum Lesen.

#### Dokumente ([#123], [#124])

- **Alle Dokumente an einer Stelle:** Der neue Menüpunkt **„Dokumente“** zeigt alle, auch abgelegte und PDFs an Rechnungen,
  mit Suche und Filtern nach Art, Verbrauchsart, Vertrag, Zähler, Anbieter und Jahr; Fotos von Zählerständen lassen sich
  zuschalten. Gesetzte Filter bleiben als kleine Marken sichtbar und lassen sich dort aufheben. **Der Posteingang zeigt die
  offenen.** ([#124])
- **Lesbare Namen** aus Art, Anbieter und Datum. Du kannst sie ändern; der Dateiname steht in den Einzelheiten. ([#124])
- **An mehreren Stellen ablegen,** etwa am Vertrag und an der Rechnung. ([#124])
- API: `GET /api/documents`, Feld `title` an Dokumenten des Posteingangs.

#### Dynamischer Tarif ([#88])

- **Lohnt sich ein dynamischer Tarif?** Unter Wechsel prüfen (Strom, ab „Erfahren“) legt eine Karte jedes dynamische
  Angebot auf deine letzten zwölf vollen Monate und vergleicht mit deiner Rechnung. Das Ergebnis ist **eine Spanne mit
  Annahmen:** Tagesverlauf (deine Viertelstunden, sonst die Lastformen „gleichmäßig“ und „abends doppelt“), Messsystem (0 €
  bis zur gesetzlichen Obergrenze, beim Einbau auf Wunsch einmalig bis 100 €), Monate ohne Börsenpreis. **Seit dem
  01.10.2025 rechnet sie mit Viertelstundenpreisen,** davor mit Stundenpreisen. „Börsenpreise laden“ holt Monatsmittel und
  Viertelstundenpreise mit Fortschritt. Quelle: Bundesnetzagentur | SMARD.de (CC BY 4.0).
- Am dynamischen Angebot das Feld **„Messsystem: Mehrkosten je Jahr“**; das Häkchen „Dynamischer Tarif“ gibt es schon ab
  „Erfahren“ (bisher Experte).
- **Ausweichquelle Energy-Charts:** Antwortet SMARD nicht oder fehlen Tage, holt derselbe Knopfdruck die fehlenden
  Day-Ahead-Preise von Energy-Charts (Fraunhofer ISE). **Es sind dieselben Daten der Bundesnetzagentur;** Energy-Charts
  füllt nur Lücken und ersetzt nie einen gespeicherten Preis. Karte, Seite Flexibilität und Jahresbericht nennen dann beide
  Quellen, die Karte auch je Monat. Hinaus gehen nur Zeitraum und Gebotszone, nichts vom Haushalt.
- Bittet SMARD oder Energy-Charts um eine Pause, **fragt die App bis zur genannten Zeit nicht** und sagt, ab wann es
  weitergeht; eine kurze Pause wartet das Laden von selbst ab.
- Die Umgebungsvariable **`ET_MARKET_PRICES=off`** sperrt jeden Abruf von Börsenpreisen, wie `ET_WEATHER` den Wetterabruf.
- **KI-Werkzeug `get_dynamic_tariff_check`:** beantwortet „Lohnt sich ein dynamischer Tarif?“ mit denselben Zahlen wie die
  Karte, mit Spanne und Annahmen.

#### § 14a: Modul 1 oder 2? ([#89])

- Unter Wechsel prüfen rechnet eine neue Karte für **Wärmepumpe oder Wallbox** nach, ob ein eigener Zählpunkt mit Modul 2
  mehr spart als die Pauschale nach Modul 1: Netzentgelt, Umlagen nach § 22 EnFG bei der Wärmepumpe, Grundpreis und
  Messentgelt des zweiten Zählpunkts, „lohnt ab … kWh“ und die Zeit, bis der Umbau bezahlt ist. Vorbelegt aus Vertrag und
  Zähler, **Eingaben werden nicht gespeichert.** Werte der Festlegung BK8-22/010-A und die Umlagen 2026 und 2027 stehen mit
  Quelle und Datum im Länderkern, im ⓘ der Karte mit Gültigkeit (Umlagen mit drei Nachkommastellen).
- **Netzbezug mit PV:** Hängt das Gerät hinter dem Haushaltszähler, rechnet die Karte den Netzbezug aus den Viertelstunden
  von Gerät und Haushaltszähler; **die Sonne deckt zuerst den Haushalt**, so wie eine Kaskade abrechnet. Für einen neuen
  Zählpunkt wählst du den Aufbau, in Kaskade oder daneben; daneben rechnet die Karte den verlorenen Eigenverbrauch mit.
  Ist das Gerät der Rest einer Kaskade, belegt sie den Netzbezug aus den Ablesungen vor.
- **Modul 3 angenommen:** Ein Schattenvertrag mit Zeitfenstern zeigt in einer eigenen Zeile, was Modul 1 mit Modul 3 gegen
  Modul 2 bringen würde. Die echte Rechnung bleibt davon unberührt.
- **Dynamischer Tarif nur für das Gerät:** mit einem Angebot am eigenen Zählpunkt der Unterschied zur Abrechnung, sonst der
  Börsenanteil seines Netzbezugs.
- Am Stromvertrag die Kennung **„§ 14a Modul 2: eigener Zählpunkt“** (Stufe Experte).

#### Preiswechsel zwischen zwei Ablesungen ([#81])

- **Mengenaufteilung bei Preisänderung:** Ändert sich der Preis zwischen zwei Ablesungen, teilt die App die Menge wie die
  Gasabrechnung: **Heizgas nach modifizierten Gradtagzahlen** (DVGW G 685: je Tag 20 °C minus Tagesmittel unter 15 °C, dazu
  2), Gas nur für Warmwasser oder Kochen, Strom (auch Wärmepumpe), Wasser und Fernwärme nach Tagen. Das gilt an jedem
  Schnitt zwischen zwei Ablesungen: Preis- und Vertragswechsel, Brennwert, Abrechnungsjahr, die Menge der Verträge je Monat,
  Saldo, Abzug der Subzähler. **Ein Stand am Tag des Preiswechsels geht vor.** Fehlen Temperaturen, teilt die App nach Tagen
  und sagt es. Grundlage: § 12 Abs. 2 GasGVV und StromGVV.
- Am Vertrag (Gas, Fernwärme, ab „Erfahren“): **„Aufteilung bei Preisänderung“** mit Vorgabe, nach Gradtagzahlen oder nach
  Tagen.
- „Rechnung prüfen“ nennt den berechneten Stand am Preiswechsel und wie die App geteilt hat; die Monatstabelle erklärt die
  Spalte „Abgerechnet“. Glossar: Gradtagzahl.
- **Teilmengen der Rechnung:** Weist die Rechnung den Verbrauch in mehreren Zeilen „Arbeitspreis“ mit eigenem Zeitraum
  aus, trägst du sie unter „Laut Rechnung“ ein, oder der Posteingang erkennt sie. „Rechnung prüfen“ prüft dann je Teil den
  Preis gegen deinen Vertrag und Menge × Preis gegen den Betrag, **rechnet die Verbrauchskosten mit den Mengen der
  Rechnung** und zeigt daneben, was deine eigenen Stände sagen. Passt die Summe nicht zur Menge der Rechnung, fragt die App
  vor dem Speichern nach. „Haushalt aus Dokumenten“ übernimmt die Teilmengen wie der Posteingang.
- **Wasser je Sparte:** Teilmengen einer Wasserrechnung tragen ihre Sparte (Trinkwasser, Schmutzwasser); „Rechnung prüfen“
  rechnet mit ihnen, sobald jede Sparte, die dein Vertrag berechnet, ihre Zeilen hat, sonst sagt ein Hinweis, welche fehlt.
  Ein Gebührenbescheid ohne solche Zeilen bleibt, wie er war.
- **„Zu tun“: Stand am Preiswechsel ablesen,** fällig von drei Tagen vor bis drei Tage nach dem Preiswechsel; ein Stand in
  dieser Woche erledigt die Erinnerung. **„Ich lese nicht ab“** hakt sie ohne Ablesung ab, mit Rückgängig.
- KI-Schnittstelle (lesend): `check_bill` nennt die geteilten Abschnitte und die Teilmengen, `get_contracts` die Wahl am
  Vertrag, `list_bills` die Teilmengen samt Sparte.

#### Neues Jahr ohne neuen Preis und Stromsteuer 2027

- **Hinweis „Preis ab 01.01. fehlt“:** Gilt ein Vertrag am 01.01. und ist seit dem 01.12. kein Preis eingetragen, zeigen
  „Zu tun“ (auch auf der Startseite) und die Vertragskarte vom 01.12. bis 31.01. einen Hinweis. Ohne neuen Preis rechnen
  Saldo und Prognose mit dem letzten Preis weiter. „Neuen Preis eintragen“ öffnet den Vertrag, **„Preis bleibt gleich“**
  blendet den Hinweis für dieses Jahr aus, mit Rückgängig. Kein Hinweis bei Angeboten, Einspeisung, Monatspreisen und
  dynamischem Tarif; bei einer Preisgarantie über den 01.01. nur, wenn sich zum 01.01. eine Steuer ändert. Im Kalender
  steht er am 01.01., Home Assistant kann ihn abhaken, die KI liest ihn über `get_deadlines`.
- **Stromsteuer 2027:** Das Haushaltsbegleitgesetz 2027 (BGBl. 2026 I Nr. 393) senkt die Stromsteuer vom 01.01. bis
  31.12.2027 von 20,50 auf 1,00 € je MWh; ab dem 01.01.2028 gilt wieder der alte Satz. Der Länderkern führt beide Sätze als
  datierte Zeilen. **Die App rechnet nicht selbst mit der Steuer,** denn die Preise stehen brutto am Vertrag.
  - **Der Hinweis kommt dann auch bei einer Preisgarantie** über den 01.01.; als neu zählt erst ein Preis ab dem 01.01. Er
    nennt die Senkung als Zahl (1,95 ct/kWh, mit Umsatzsteuer rund 2,32 ct/kWh) und sagt: Für 2027 muss der Versorger den
    niedrigeren Satz abrechnen, eine Ausnahme für Preisgarantien sieht das Gesetz nicht vor (§ 118 Abs. 55 EnWG); oft kommt
    dazu kein Brief. An der Vertragskarte steht „Hinweis, keine Rechtsberatung.“
  - Die Erinnerung **„Stand am Preiswechsel ablesen“ kommt auch zum Jahreswechsel**, bei einer Steueränderung und solange
    der Hinweis offen ist; darunter steht, welcher Stand reicht. „Preis bleibt gleich“ beendet beide.
  - Die Seite Rechtsgrundlagen zitiert § 16 Abs. 2 StromStG und § 118 Abs. 55 EnWG im Wortlaut. Die KI liest die
    Steueränderung über `get_deadlines`.
- **Quelle und Gültigkeit im ⓘ:** Am CO₂-Preis und an der Umsatzsteuer der CO₂-Karte, an der Strompreispauschale des
  Ladestrom-Nachweises, am Anteil des Vermieters bei der CO₂-Aufteilung und an der Kündigungsfrist der Grundversorgung
  nennt ein ⓘ den Wert für Deutschland, seit wann und bis wann er gilt, die Quelle und die nächste Prüfung. Eine Norm steht
  nur dort, wo ihr Wortlaut abgerufen ist. Nur bei Land Deutschland.

#### Home Assistant ([#83], [#84], [#86])

- **Preise für das Energie-Dashboard** ([#84]): `GET /api/summary` nennt je Zähler den Arbeitspreis des Tags je kWh bzw. m³
  (Gas auch je m³ mit dem Gasfaktor des Tags, Wasser mit Abwasser, Zählwerke eines Gruppenvertrags mit ihrem eigenen
  Preis), den Grundpreis je Tag und den nächsten Wechsel mit der Mitternacht, zu der er gilt (`price`). Ein Gartenzähler
  ohne eigenen Vertrag bekommt den Trinkwasserpreis des Hauptzählers. Die KI liest dieselben Werte (`get_overview`).
- **Stand um Mitternacht beim Push:** Mit `"day": "midnight"` zählt der Push, der Mitternacht am nächsten liegt (22:00 bis
  02:00), als Stand zu Beginn des Tags, wie die Abrechnung; die Ablesung trägt die Uhrzeit (`time_of_day`). Andere Pushes
  füttern nur die Viertelstunden.
- **Kalender und Aufgabenlisten** ([#83]): `GET /api/calendar` liefert Fristen, Termine und Stichtage mit eigenem Datum
  (dieselben Einträge wie das Kalender-Abo, 365 Tage voraus) und die **Abschläge** deiner Verträge für Gas, Strom, Wasser
  und Fernwärme. `POST /api/todo/done` hakt einen Punkt aus „Zu tun“ ab wie in der App, mit Eintrag im Verlauf; Rückgängig
  geht in der App. `GET /api/todo` sagt je Punkt, ob und was der Haken heißt. Der Fälligkeitstag der Abschläge ist dafür
  immer einstellbar und ändert keine Rechnung.
- **Schlüssel „Lesen und abhaken“** (Verbindungen → Schlüssel): liest wie „Lesen“ und darf nur Punkte aus „Zu tun“
  abhaken.
- **Integration 1.3.0** ([#83], [#84], [#86]): Preis-Sensoren (Arbeitspreis je Zähler und Zählwerk, bei Gas auch je m³,
  Grundpreis je Tag, Wechsel genau um Mitternacht), Kalender „Fristen und Termine“ und „Abschläge“, Aufgabenlisten „Zu tun“
  und „Hinweise“, „Diagnose herunterladen“ ohne Schlüssel und ohne deine Daten, Reparaturhinweise bei zu alter App, bei einem
  Schlüssel nur zum Lesen und bei anderer Währung. „Bereits ausgezahlt“ zählt mit einem Abschlagsplan der Einspeisung die
  Abschläge, deren Zahltag vorbei ist, samt den Auszahlungen außerhalb des Plans, wie die Saldo-Karte.
- **„Hinweis bei stehendem Stand“** im Zählerdialog schaltet den Hinweis je Zähler an oder aus, etwa für eine Wallbox, die
  täglich lädt, oder eine Zweitwohnung.

#### Balkonkraftwerk ([#100])

- **Balkonkraftwerk als eigener Fall:** Mit einem Balkonkraftwerk ohne Einspeisezähler beantwortet die Übersicht in jeder
  Stufe **„Hat sich das Balkonkraftwerk bezahlt gemacht?“**: gespart seit Inbetriebnahme, zurück seit bzw. voraussichtlich,
  mit dem angenommenen Anteil. Die Kachel „PV-Erzeugung“ nennt die Ersparnis als zweiten Wert (ohne Anschaffungspreis die des
  Jahres), die Ansicht PV-Erzeugung zeigt die Amortisation zuerst. Im Zählerdialog heißt der Abschnitt dann
  „Balkonkraftwerk“ mit „Anschaffungspreis (brutto)“, und „Erste Schritte“ führt nach „Eigenverbrauch annehmen“ zu
  „Anschaffungspreis eintragen“.
- **Beispielhaushalt „Wohnung mit Balkonkraftwerk“:** zwei Personen zur Miete, ein Gerät mit 800 VA, Tagesstände aus Home
  Assistant; der Assistent schlägt ihn bei Wohnung mit Balkonkraftwerk vor.
- **Anleitung „Balkonkraftwerk mit Messsteckdose“** für Home Assistant, dazu der Anwendungsfall in der Hilfe; die
  KI-Schnittstelle liest Ersparnis und Amortisation in `get_overview` (`pv_payback`).

#### Einspeisung ([#82], [#128])

- **Abschlagsplan der PV-Einspeisung** ([#128], aus Discussion [#126]): Am Vertrag der Einspeisung trägst du den Abschlag
  des Netzbetreibers mit „Gültig ab“ ein, wie bei Strom; ändert sich der Betrag, kommt eine Zeile dazu. **Ein Abschlag zählt
  für den Monat, für den er gezahlt wird** (§ 26 Abs. 1 EEG: zum 15. für den Vormonat). **„Bereits ausgezahlt“ und „Noch
  offen“ zählen einen Abschlag ab dem 15. des Folgemonats,** dem Tag, an dem er kommt; ohne Wetterdaten nennt die Karte, bis
  wann die Vergütung gemessen ist. Die Saldo-Karte rechnet dann
  Vergütung minus Abschläge und sagt **„Abschlag zu niedrig“** oder **„Abschlag zu hoch“**; Jahresbericht und
  KI-Schnittstelle lesen dieselbe Zahl. Die Maske sagt, welcher Monat als „Gültig ab“ gehört, und warnt bei einem Tag mitten
  im Monat. Einen neuen Abschlag schlägt die App bei der Einspeisung nicht vor.
- **Gutschrift des Netzbetreibers im Posteingang** (experimentell, [#82]): Der Posteingang erkennt die Abrechnung für
  eingespeisten Strom und schlägt sie als Auszahlung der Einspeisung vor: das Ergebnis als Auszahlung oder Rückforderung und
  die schon gezahlten Abschläge, wenn die Abrechnung aufgeht. Was du für den Zeitraum schon erfasst hast, geht ab. Ist nicht
  eindeutig, ob du Geld bekommst oder zurückzahlst, **fragt die App, statt zu raten.** Ein Abzug für die Messung und die
  Folge der Umsatzsteuer stehen am Vorschlag. **Kein Vorschlag ist vorab angehakt.** Über die KI-Schnittstelle lässt sich
  die Gutschrift nur lesen.

#### Saldo und Verträge ([#122])

- **Ohne Abschlag kein Saldo:** Ist für den laufenden Zeitraum kein Abschlag eingetragen, zeigt die Karte **„Kein Abschlag
  eingetragen“**, die voraussichtlichen Kosten bis zur Abrechnung und „Abschlag eintragen“; Startseite, die Kachel
  „Abschläge“ der Verbrauchsart, Vertragsübersicht, Vertragstabelle, Prognose und Jahresbericht nennen keinen Saldo, sondern
  denselben Hinweis. `/api/summary` gibt dann kein Urteil (`verdict: null`).
- **Vermerk an beendeten Verträgen:** Ist nach dem Ende eine Rück- oder Nachzahlung in Höhe des Ergebnisses erfasst, steht
  neben dem Saldo „ausgeglichen am … (Rückzahlung von Hand)“, bei einem anderen Betrag „teilweise ausgeglichen: … von …“.

#### CO₂-Preis

- **Fernwärme aus Anlagen im EU-Emissionshandel (EU-ETS 1):** Für Wärme aus solchen Anlagen gilt ein eigener CO₂-Preis je
  Jahr der Rechnung (§ 3 Abs. 4 CO2KostAufG; 2027: 80,63 €). Am Fernwärmevertrag steht dazu Ja, Nein oder Weiß nicht. Bei
  „Weiß nicht“ (auch ohne Angabe) bleibt der Betrag wie bisher, die Karte „CO₂-Preis“ nennt die Spanne und bittet, es
  nachzusehen. **Ein CO₂-Betrag auf der Rechnung geht immer vor.**

#### Technik, Stufe und Posteingang ([#104])

- **Technik und Anbindungen getrennt von der Stufe:** Der Schalter **„Technik und Anbindungen zeigen“** (Einstellungen →
  Übersicht, Karte „Nutzungsstufe und Einrichtung“, und im Einrichtungsassistenten) blendet Home Assistant, KI-Assistenten,
  Schlüssel, evcc, Sicherheit im Heimnetz, Zugang und System ein, unabhängig von der Stufe. Wer IT-kundig ist, aber nur
  Verbrauch, Stände und Kosten sehen will, bleibt bei „Einsteiger“ und schaltet ihn ein. Ohne eigene Wahl folgt er der Stufe
  (aus bei Einsteiger, an ab Erfahren).
- **Posteingang ausblenden** (Anzeige und Erinnerungen, nur Verwaltung): Menüpunkt, Hinweise, „Zu tun“ und „Erste Rechnung
  ablegen“ verschwinden; Dokumente, Schnittstelle, Ordner und Kurzbefehl bleiben. Die KI-Schnittstelle antwortet bei
  Dokumenten mit „ausgeblendet“, die Benachrichtigung „Neues Dokument“ ruht.

#### Verbrauch, Ablesungen und Umzug

- **Vergleichsjahr im Monatsdiagramm** ([#92]): Ab „Erfahren“ wählst du über dem Monatsdiagramm unter **„Vergleich mit“**,
  gegen welches Jahr verglichen wird; vorgewählt bleibt das Vorjahr, im Abrechnungsjahr die Vorperiode. Die Wahl ist ein
  festes Jahr und gilt gemessen und witterungsbereinigt, solange der Tab offen ist.
- **Abrechnungsjahr witterungsbereinigt** ([#92]): Auch die Ansicht Abrechnungsjahr hat „Gemessen | Witterungsbereinigt“,
  die Spalte „bereinigt“ und den bereinigten Vergleich, aus denselben Monatszeilen wie Abschläge und CO₂. Der Jahresvergleich
  der Analyse lässt sich ebenso umschalten (ab „Erfahren“, für Zähler, die heizen).
- **Foto nachträglich** ([#93]): Ein gespeicherter Stand ohne Foto, etwa aus dem CSV-Import, bekommt in der Ablesetabelle
  **„Foto hinzufügen“**. Gespeichert wird nur das Foto; eine eingetragene Texterkennung prüft den Stand gegen und ändert ihn
  nie. Weicht er ab, führt „Foto speichern und Stand bearbeiten“ in den bekannten Dialog.
- **Gaszähler „nur Warmwasser“** ([#102]): Rolle am Gaszähler für Warmwasser oder Kochen. Die App bereinigt ihn nicht nach
  dem Wetter, zeigt statt der Heizkurve das Jahresprofil, schlägt keine Heizgrenze vor und rechnet Prognose und Lücken ohne
  Heizgradtage. Er zählt in Summen wie jeder Gaszähler.
- **Zahlen als Tabelle unter jedem Diagramm,** im selben Aufklapper wie „Rechenweg und Hinweise“, zugeklappt, rechts die
  Zahl der Zeilen; neu auch für den Monatsverbrauch jeder Art, „Bestand & Tank“ und den Kostenverlauf unter „Wechsel prüfen“.
- **Umzug: bekannte Formate am Kopf der Datei:** Nach der Wahl der Datei prüft die App Trennzeichen, Kopfzeile und das Datum
  der ersten Zeile; passt die Datei, sind die Spalten vorbelegt („Erkannt: …“), jede bleibt änderbar. Erstes Format: die
  eigenen Ablesungen im CSV-Format 1.
- **Umzug der eigenen Ablesungsdatei: alle Merker kommen mit** (Notiz, Preis, geschätzt, Zukunft, Nur-Abrechnung, bestätigt,
  gemeldet am); die Vorschau zählt sie je Zähler.
- **Uhrzeit im CSV der Ablesungen:** `readings.csv` hat hinten eine 13. Spalte „Uhrzeit“ (`HH:MM`, leer ohne), die Uhrzeit
  des Pushs um Mitternacht. CSV-Import am Zähler und Umzug der eigenen Datei lesen sie wieder ein. Fremde Dateien mit einer
  Spalte „Uhrzeit“ bleiben, wie sie waren.
- **Eigene Meldung bei einer Datei nur mit Werten von heute** (Umzug „Verlauf aus Home Assistant“, Zeitreihen-Import einer
  dichten Reihe): „Die Datei enthält nur Werte von heute. Der Stand von morgen kommt nach Mitternacht.“

#### Betrieb

- **Die Zahlen der Startseite kommen mit einer Anfrage** (Discussion [#99]): Die Übersicht lädt Verbrauch, Saldo, „Zu tun“
  und ihre übrigen Zahlen mit `GET /api/dashboard` statt einzeln; Einrichtung und „Dein Hebel“ fragen weiter einzeln. Auf
  einem Kern mit einem PHP-Prozess braucht ein großer Haushalt ein Drittel bis die Hälfte weniger Zeit. Auch die
  Seitenleiste holt ihre Zahlen daraus.
- **Große Sicherungen:** „Daten und Sicherung“ warnt, wenn eine Sicherung dieses Haushalts größer wird, als sich hier
  hochladen lässt, und erkennt eine zu große Datei vor dem Hochladen. Lehnt eine Stelle davor ab (Webserver, Proxy) oder
  bricht die Verbindung ab, sagt die Seite das und nennt den Weg über die Datei auf dem Server (`data/backups/`).
- **`ET_FPM_MAX_CHILDREN`:** Zahl der PHP-Prozesse im Docker-Image (Vorgabe 5 wie bisher).
- **Warnung bei knappem Speicher:** Die Diagnose warnt, wenn die größte Anfrage der letzten Tage 75 % von `memory_limit`
  erreicht.

#### Länderkern Deutschland

- **Alle deutschen Regeln und Jahreswerte in einem eigenen Modul,** jeder Wert mit Gültigkeit und Quelle: CO₂-Preis mit
  seinen Faktoren, CO₂-Wert des Strommix, Stufen und Kürzungen der CO₂-Aufteilung zwischen Vermieter und Mieter samt Frist,
  Umsatzsteuer, Ladestrom-Pauschale, die Fristen (Preisänderung, Sonderkündigung, Gebührenbescheid, Grundversorgung,
  Fernwärme, Abrechnung des Versorgers), die bundesweiten Feiertage, Preisobergrenzen des Messstellenbetriebs, Gebotszone der
  Börsenpreise, Effizienzklassen, die Regeln für „Deine Rechte als Kunde“, die Werte zu § 14a, Stromsteuer und EEG 2027 und
  die Richtwerte der Werkstatt. **Welche Prüfungen laufen, sagt der Länderkern.** Das ist die Grundlage für weitere Länder
  und für Gesetzesänderungen in Deutschland.
- **Zahlen unverändert, belegt:** Alle Antworten der App (Seiten, Berichte, Briefe, KI-Schnittstelle, PDF, CSV, Kalender)
  sind vor und nach dem Umzug in den Länderkern Byte für Byte gleich, an den Beispielhaushalten mit Varianten, in vier
  Ländern und an acht Stichtagen.
- **Brief-Dialog:** Bei Kündigung und Sonderkündigung sagt die App, dass der Brief bis zum Stichtag ankommen muss; ein Brief,
  der erst am letzten Tag zur Post geht, kommt zu spät (§ 130 BGB). Nur mit Land Deutschland, nicht bei der Grundversorgung.
- **Nebenkostenabrechnung:** Fällt das Ende der Frist auf einen Samstag, Sonntag oder bundesweiten Feiertag, sagt der Termin
  (Kalender, Home Assistant) in einem Satz, dass nach verbreiteter Ansicht der nächste Werktag gilt und das gerichtlich nicht
  abschließend geklärt ist. Der Termin selbst bleibt beim frühesten Ende.
- **Entwickler-Doku „Länderkern Deutschland“:** jede Datentabelle mit Wert, Gültigkeit, Quelle und Termin der nächsten
  Prüfung, an den Code gebunden. Dazu die Liste „KI-Schnittstelle und API je Funktion“ mit der Regel „lesen oder
  vorschlagen?“ für neue Funktionen.

#### API und Daten (additiv)

- Werkstatt: die vier Routen oben; Antwort `search.coarse`, `search.combos` mit `combo_keys`, `search.roof_heat_pct`,
  `uncounted[].name`, `heating.break_even_cop_today` und `stages.*.by_carrier[].behind`; `heating.fuel_kwh`,
  `room_heat_kwh`, `hot_water_kwh`, `load_kw` und `curve` beschreiben Stufe 1; die Schritte von `stairs[]` ergeben im Monat
  den Unterschied der `eur_year` ÷ 12, gerundet; KI `search_coarse`.
- Dokumente: `GET /api/documents`; `title` am Dokument; Dokumentart `feed_in_credit`, Vorschlag `feed_in_payout`,
  `experimental: true` in der Vorschau.
- Verträge: `quantity_split`; `new_year_price` (mit `tax_change`, `guarantee_until`); `advance_missing` und `settled_by_hand`
  im Vertragsstatus (KI `meaning: no_advance`); Einspeisung `feed_in_plan`, `payouts.in_plan`, `payouts.paid_to_date`
  (`/api/summary` `payouts_paid_to_date`).
- Rechnungen: Positionen mit Zeitraum und Menge (`quantity_parts`, bei Wasser `section`); Prüfzeilen `split`,
  `split_reason`; Monatszeilen `billed_by`; Auslese-Schema 8 im Posteingang mit `basis_read: net|gross` und Hinweis
  `advances_unclear`.
- Agenda: Arten `price_change_reading` (mit `ref.trigger`, `ref.near_from`, `ref.near_until`, `ref.tax_change`,
  `ref.guarantee_until`), `new_year_price`, `climate_normal_sample`; `done_means` in `GET /api/todo`; `GET /api/calendar`,
  `POST /api/todo/done`; Jahresbericht `agenda.timelines[].basic_supply`, `price_missing_days`.
- Zähler: `stale_alert` (fehlt = Vorgabe der Rolle), in `GET /api/utilities` `stale_alert`, `stale_alert_off_roles` und für
  Gas `meter_roles`; Ablesung `time_of_day`, `edited`; `GET …/standing-readings` je Stand `note` und `is_verified`;
  `plan_advances` an `GET …/meters/{id}/consumption`; `GET /api/pv-summary` `plug_in`; Abrechnungsjahr
  `periods[].months[].heat_adjusted`.
- Home Assistant: `price` je Zähler in `GET /api/summary`; Push-Feld `day: "midnight"`; Schlüsselbereich „Lesen und
  abhaken“.
- Sonstiges: `POST /api/household/import-format` (nur Verwaltung, schreibt nichts), Zuordnung `field_cols` im Umzug;
  `GET /api/dashboard` mit Teil `reminders` und `parts=…`; `POST /api/demo/import` nennt `backup`; `value_sources` am
  deutschen Profil in `GET /api/countries`; `meta.json` mit `repairs`; neue Fehlercodes `errors.import.onlyToday`,
  `errors.marketPrices.rateLimited`, `errors.marketPrices.off`, `errors.backup.versionNewer`.

### Changed

#### Zahlen, die sich ändern (Beispiele alt → neu, erfundene Haushalte)

- **Heizgas mit Preiswechsel, rückwirkend für alle Jahre** ([#81]): Wo bei Heizgas ein Preiswechsel, die Grenze eines
  Abrechnungsjahrs, ein Monatswechsel oder der Saldobeginn zwischen zwei Ablesungen liegt, verschieben sich Kosten, Saldo,
  Abrechnungsjahre, „Rechnung prüfen“ alter Rechnungen, die Menge der Verträge je Monat, die Jahressumme in `/api/summary`
  und die CO₂-Aufteilung im Mietzeitraum, meist um einige Euro, bei seltenen Ablesungen auch mehr. **Die Summe über einen
  ganzen Ableseabstand bleibt gleich;** Monatswerte, Heizmodell und Prognosemonate bleiben. Über den Jahreswechsel schätzt
  die Saldo-Karte eines Jahresablesers bis zur nächsten Ablesung weiter nach dem eigenen Modell; mit der Ablesung kann der
  Saldo springen.
- **Saldo eines Vertrags mit Rück- oder Nachzahlung** ([#114]): Vertrag vom 01.03. bis 30.11.2026 zwischen zwei
  Lieferantenwechseln, Kosten 495,00 €, Abschläge 450,00 €, eine zusätzliche Abschlagszahlung von 5,00 € und eine
  eingetragene Rückzahlung von 80,00 €: Die Karte zeigte 120,00 € Nachzahlung, jetzt rund 40 € wie das Abrechnungsjahr. Im
  Beispielhaushalt „Eigenheim mit Gasheizung“ (Wasser, Vertrag 2024 mit einer Nachzahlung) 164,44 → 202,84 €.
- **Wasser im Mietbudget und Mietbericht** ([#116]): 3,44 m³ Kaltwasser im Monat zu 4,50 €/m³ ergaben 12 × 3,4 m³ = 183,60 €
  im Jahr, jetzt 12 × 3,44 m³ = 185,76 €, wie aus den Ständen. Beispielhaushalt „Ich wohne zur Miete“, Jahresbericht 2025,
  Wasser 368,52 → 367,47 €.
- **Dynamische Angebote:** Im Rückblick zählt ein Monat ohne Börsenpreis mit demselben Monat aus einem der drei Vorjahre, als
  genannte Annahme; gibt es ihn dort nicht, zählt er nicht (zwölf Monate zu 77,25 €, Juli ohne Preis und ohne Juli in den
  Vorjahren: 849,75 € statt 927,00 €). In Wechsel prüfen rechnet ein Angebot bei einem Wechsel in weiter Zukunft jeden Monat
  mit dem Preis dieses Monats bzw. einer genannten Annahme (Jahr 2: 802,05 € statt 998,40 €).
- **Verträge mit Preisen je Monat** ([#88]): Prognose, erwarteter Saldo, Werkstatt und Wechsel prüfen, sobald künftige
  Monate keinen Preis haben (zwölf Monate: 1.188,90 € statt 1.945,00 €). Vergangene Monate bleiben gleich.
- **Prognose eines Zählwerks im Gruppenvertrag (HT/NT):** Prognose und erwartete Kosten der nächsten zwölf Monate
  (Übersicht, Home Assistant, KI), wenn der Gruppenvertrag einen Preiswechsel oder Preise je Monat hat (476,88 € statt
  438,00 €) oder das Zählwerk vorher einen eigenen Vertrag hatte (476,88 € statt 644,00 €, ohne die Abschläge des alten
  Vertrags). Die Prognose der Gruppe bleibt. In den Beispielhaushalten ändert sich kein Betrag.
- **CO₂-Preis 2027: 65,00 € je Tonne.** Der maßgebliche Preis nach § 4 Abs. 1 Nr. 3 CO2KostAufG ist veröffentlicht
  (DEHSt, 11.12.2026). Die App rechnet 2027 damit statt mit dem Vorjahreswert als Annahme; das ⓘ am CO₂-Preis nennt Gesetz
  und Meldung. Ab 2028 gilt bis zur Veröffentlichung 65 € als Annahme. Damit 60 → 65 €/t (Karte, Aufteilung mit dem
  Vermieter, Szenario der Prognose: bei 150 €/t 1,84 statt 1,94 ct/kWh Gas). Jahre mit Rechnungen mit und ohne
  CO₂-Betrag: die Beträge laut Rechnung statt der Schätzung. Fernwärme mit „Ja“ (EU-ETS 1): Preis für EU-ETS-1-Wärme statt BEHG-Preis.
- **Messentgelt ab 2027:** Für Zeiträume ab 01.01.2027 gilt die Gruppe „Anlage über 2 bis 15 kW“ (50 €), weil Art. 4 des
  Gesetzes zum EEG 2027 (BGBl. 2026 I Nr. 426) in § 30 Abs. 1 Nr. 4 MsbG „7 Kilowatt“ durch „2 Kilowatt“ ersetzt. Bis
  dahin hätte die Prüfung eine PV mit 2 bis 7 kW dem optionalen Einbau (30 €) zugeordnet und zu früh „zu hoch“ gemeldet.
  Eine Rechnung über den Jahreswechsel wird am 01.01.2027 geteilt.
- **CO₂ im Abrechnungsjahr an Randmonaten:** Ein Monat am Rand einer Ablesung zählt sein CO₂ nach dem Anteil der Menge statt
  zweimal anteilig (Abrechnungsjahr 17.03. bis 09.12.2025, Strom: März 25,0 → 51,6 kg, Periode 873,2 → 921,8 kg).
- **Zählertausch, nach den Ablesungen erfasst** ([#111]): Der Tauschmonat enthält jetzt den Rest des alten Zählers, die
  Warnung „Stand fällt“ entfällt (Wasserzähler, Endstand 1.118 m³: Mai und Juni zusammen 15,5 statt 13,6 m³). War der
  Endstand des alten Zählers als Ablesung am Tauschtag eingetragen, zählte der Tauschmonat bisher den ganzen Endstand als
  Verbrauch (1.128,5 statt 15,5 m³).
- **Klimanormal eines anderen Orts** ([#112]): rechnet bis zum nächsten Wetterabgleich ohne Normal (Eigenheim mit
  Gasheizung, Standort Musterstadt, Normal von Leipzig: Prognose Gas 17.702 → 19.438 kWh, letzte zwölf Monate bereinigt
  17.154 → 19.256 kWh, Kennzahl wie Energieausweis C → D). Am Ort des Normals ändert sich nichts.
- **Kachel „Abschläge“ bei Verbrauch je Zeitraum** (Bekannte Grenze 3.14.0): In früheren Jahren und wenn die Saldo-Karte im
  Vorjahr beginnt, zählen die Abschläge der Monate ohne Zeitraum nach dem ersten Zeitraum mit, nach dem Plan des Vertrags.
  Weil die Kosten dieser Monate fehlen, steht statt des Saldos „Für n Monate fehlt der Verbrauch“.
- **Mehrere Stände an einem Tag:** Umzug und Zeitreihen-Import nehmen den mit der spätesten Uhrzeit (nur bei Dateien mit der
  neuesten Zeile zuerst ändert sich etwas). Ein vorgemerkter Stand mit vergangenem Tag zählt beim CSV-Import am Zähler und
  beim Umzug der eigenen Datei nicht mehr im Verbrauch.
- **Import einer dichten Reihe und Verlauf aus Home Assistant:** Neue Importe stehen einen Tag später als bis 3.14 (ein Monat
  bekommt nicht mehr den Ersten des Folgemonats). Schon gespeicherte Stände ändern sich nicht.
- **Prognose mit Tagen ohne Preis:** Auch ein Subzähler zur Tagesrate rechnet sie zum letzten bekannten Preis; der
  Jahresbericht nennt die Tage, die erwarteten Kosten steigen entsprechend (Bekannte Grenze 3.14.0).
- **„Zu tun“ zählt mehr:** im Fenster vom 01.12. bis 31.01. je Vertrag ohne Preis ab dem 01.01. einen Punkt, um Neujahr die
  Erinnerung an den Stand (Seitenleiste, Sensor in Home Assistant).
- **§ 14a-Karte, Wärmepumpe ohne eigenen Zähler:** vorbelegt statt leer; ihr Strom kommt geschätzt aus dem Heizanteil am
  Hausanschluss (Mehrverbrauch im Winter gegenüber dem Sommer), mit PV der Netzbezug als Spanne.
- **Außerhalb Deutschlands** nennt die App kein deutsches Recht mehr beim Hinweis zur Mindestlaufzeit (§ 309 BGB, § 32
  AVBFernwärmeV) und bei den Fristen der Nebenkostenabrechnung (§ 556 BGB), weder unter „Zu tun“ noch im Kalender oder in
  Home Assistant. In Deutschland ändert sich keine Zahl.
- **Beispielhaushalte:** Alle haben ein Baujahr; das Schaufenster zeigt einen Abschlagsplan der Einspeisung (erfundene 35 €
  ab Januar 2026), Fernwärme und Wärmepumpe einen Preis ab 01.01.2027, ein Gasvertrag den Hinweis zum neuen Jahr. Neu ist
  „Wohnung mit Balkonkraftwerk“.

#### Werkstatt je Zähler entfällt

- **Die Werkstatt je Zähler ist entfallen:** Regler, Beispielszenarien, Speichern, Laden und
  Vergleichen, Ergebnis als Bild, Monatswerte als CSV, Rangliste, Optimierung unter dem Budget und Modellvergleich. **Jeder
  Hebel hat in der Werkstatt in drei Stufen einen Platz.** Gespeicherte Szenarien hängt der Jahresbericht weiter an; alte
  Lesezeichen führen weiter. Die Pages-Demo ist rund 2,4 MB kleiner.
- Die Seite Prognose zeigt oben die Werkstatt in drei Stufen, darunter je Zähler die Prognose im Detail mit „Was wäre wenn“
  und CO₂-Preis; im Kopf steht die Anleitung.

#### Saldo und Vertrag

- **Prognose und Ergebnis heißen verschieden** ([#122]): „Nachzahlung“ und „Guthaben“ stehen nur noch an Ergebnissen:
  Rechnung, abgelaufenes Abrechnungsjahr, beendeter Vertrag. Solange der Zeitraum läuft, sagt die App, ob der Abschlag
  reicht: an der Karte „Abschlag reicht nicht“ mit „≈ 85 €“, auf der Startseite „rund 85 € fehlen“ bzw. „rund 40 € zu viel
  gezahlt“, im Jahresbericht „Abschlag reicht voraussichtlich nicht, etwa 85 € fehlen“, bis heute „bisher zu wenig gezahlt“.
  **Rot zeigt nur noch echte Forderungen.** Das gilt auch für Prognose, Jahresbericht, Mietbericht und die
  KI-Schnittstelle; ihre Anleitung sagt dem Modell, bei Prognosen über den Abschlag zu sprechen.
- **Saldo und Vertrag mit Kacheln:** Oben stehen Ergebnis, Stand, Abschlag, Frist und der nächste Schritt, jede Kachel mit
  Zahl oder Datum und einem Satz. Am Handy steht das Ergebnis im ersten Bildschirm. Tarif, Rechenweg und Hinweise stehen
  im Aufklapper „Rechenweg und Hinweise“, die Erklärungen zur Vertragstabelle unter „Erklärungen zur Tabelle“.
- **Abschlagszeilen:** Eine neue Zeile ohne eigene Termine übernimmt bei Plänen alle zwei oder drei Monate die Termine der
  Zeile davor; der Dialog zeigt deren Rhythmus vor (Bekannte Grenze 3.14.0).
- **Tage ohne Preis:** Einen Saldo mit Tagen ohne Preis nennt die KI-Schnittstelle `provisional`, wie die Saldo-Karte
  „vorläufig“; der Ladestrom-Nachweis rechnet einen Monat mit Tagen ohne Preis zum Preis der Tage mit Preis (Bekannte
  Grenze 3.14.0).
- **Rechnung prüfen mit Teilmengen:** Der Hinweis „Im Zeitraum ändert sich der Preis“ entfällt, die Aufteilung kommt aus der
  Rechnung. Weicht in einer Teilmenge der Preis vom Vertrag ab oder ergibt Menge × Preis nicht den Betrag, steht das als
  Grund da; **das Urteil folgt der Summe** (1 % oder 2 €).
- Bei Verträgen mit Preisen je Monat nennen auch „Rechnung prüfen“, der Jahresbericht (PDF und Druck) und die Übersicht,
  welche Monate mit dem Preis eines früheren Monats rechnen und wie viele Prognosemonate einen angenommenen Preis haben. Für
  künftige Monate eines dynamischen Angebots gilt derselbe Monat aus dem jüngsten Jahr mit Börsenpreis, als Annahme.
- Eine von Hand erfasste negative Auszahlung der Einspeisung heißt im Verlauf „Rückforderung“, der Betrag steht ohne Minus;
  die Liste heißt „Auszahlungen und Rückforderungen“.

#### Home Assistant und Posteingang

- **Vorlage für Home Assistant um 0:00 statt 23:55,** mit `"day": "midnight"` (unter „Für bestehende Installationen“).
- **Umzug „Verlauf aus Home Assistant“ und Zeitreihen-Import einer dichten Reihe** (mindestens 24 Werte, im Mittel höchstens
  60 Minuten auseinander): Je Tag zählt der Stand um 0 Uhr. Alle anderen Dateien zählen wie bisher mit der spätesten Uhrzeit
  auf ihrem eigenen Tag.
- Der Hinweis „Stand aus Home Assistant seit … unverändert“ und der Hinweis nach der Lücke kommen nicht mehr bei PV-Einspeisung,
  Speicher, Wallbox und Gartenwasser; der Erzeugungszähler der PV bleibt überwacht.
- Werte von Home Assistant schlagen nicht mehr „Erfahren“ vor, sondern bei ausgeschalteter Technik den Schalter. Im
  Einrichtungsassistenten schaltet der Weg „Home Assistant“ ihn ein. „Ladevorgänge aus evcc“, „Hinweis bei stehendem Stand“
  und die Speichergrenze der Belege folgen dem Schalter statt der Stufe.
- Die Stufen sagen, wie viel Energie-Fachliches die Oberfläche zeigt: neue Beschreibungen in allen Sprachen.
- Kalender-Abo und Agenda bleiben, wie sie sind; die Abschläge stehen nur im neuen Kalender.
- **Posteingang:** Das ✕ an einem offenen Dokument fragt kurz nach; ohne Rückfrage löscht die App nur unter „Ohne Bezug“.
  **Löschen fragt nach,** wenn ein Dokument an Vertrag, Zähler, Rechnung oder Ablesung hängt, und zeigt die Liste
  ([#123]). **Löschst du eine Rechnung, bleibt ihr PDF unter „Dokumente“** ohne Bezug; bisher ging es nach 24 Stunden
  ([#124]).

#### Eingaben und Import

- **CSV-Import je Zähler** lässt einen gespeicherten Stand mit gleichem Inhalt unberührt und behält Notiz und „geschätzt“,
  wenn die Datei sie nicht nennt; die Meldung danach nennt auch „unverändert: n“.
- **Umzug:** Ein Ziel nach dem Namen schlägt die App nur vor, wenn genau ein Zähler so heißt (bisher bei gleichnamigen
  Hauptzählern die erste Art).
- Die Sicherung des eigenen Hauses vor einem Beispielhaushalt bleibt nach „Leer anfangen“, bis du sie löschst (Bekannte
  Grenze 3.14.0).
- **„Sicherung herunterladen“** speichert die Datei direkt vom Server, ohne sie im Browser zu lesen. Im Docker-Image und in
  der App für Home Assistant lässt sich eine Sicherung bis 1 GB hochladen, auch über den Ingress (bisher 256 MB).

#### Oberfläche

- **Lange Seiten klappen auf wie die Hilfe,** und das Gerät merkt sich, was du öffnest: Schaubilder im Überblick und in den
  Kennzahlen, auffällige Monate der Analyse, ältere Monate unter Zu tun › Verlauf, Prognose im Detail, Rückblick unter
  Wechsel prüfen, CO₂-Faktoren, Gruppen, Akte, Rechenweg zu § 14a, Monate des dynamischen Tarifs, Vorlagen der
  KI-Assistenten, Länderprofil im Assistenten, Entwurf aus Dokumenten, Monate im Mietverhältnis, beendete Verträge,
  Wasservertrag und Sonderzahlungen. Die neutrale Infobox trägt ein „i“.
- **Weniger Text auf einmal:** „Erste Schritte“ zeigt Fortschritt und nächsten Schritt, alle Schritte unter „Alle Schritte“.
  Lange Hinweise (Energiefluss, gespeicherte Sicherungen, Sicherheits-Check, KI-Assistenten) zeigen den ersten Satz, der Rest
  steht im ⓘ; der Vorschlag zur Heizgrenze und die Zähler nennen das Wichtige oben, den Rest unter „Mehr dazu“. Dringendes
  unter „Zu tun“ zeigt ein rotes Symbol statt eines ganzen roten Satzes.
- **Übersicht:** Teilen die meisten Kacheln denselben Zeitraum, steht er einmal über der Reihe; Einheiten stehen klein neben
  der Zahl. Arten ohne Vorjahresvergleich stehen je Grund in einer Zeile. „Reicht mein Abschlag?“ trägt „beim Versorger“,
  „Reicht die Vorauszahlung?“ „bei der Nebenkostenabrechnung“; Spanne und Abrechnungstag stehen in einer zweiten Zeile. Das
  Symbol steht neben dem Titel, auch wenn er umbricht; „Dein Hebel“ ist eine Kachel und führt zur Flexibilität.
- **Zu tun:** Eine erwartete Abrechnung heißt kurz, etwa „Strom: Abrechnung überfällig“; Versorger, Zeitraum und Frist
  stehen darunter.
- **Flexibilität:** in Abschnitte gegliedert, beim ersten Aufruf sind „Was du tun kannst“ und „Dein Hebel“ offen; für die
  Börsenpreise gibt es einen Knopf oben.
- **Analyse:** Der Monatsvergleich nimmt das jüngste Jahrespaar mit gemeinsamen Monaten; fehlt eins, sagt es ein Satz. Die
  Koeffizienten eines Modells stehen unter seinem Namen.
- **Handy und iPad:** Die Reiterleiste rollt zur geöffneten Seite, ein Verlauf am Rand zeigt, dass sie weitergeht; am iPad
  stehen die Reiter der Einstellungen in einer Zeile. Die Summenzeile einer gestapelten Tabelle trägt die Spaltennamen, der
  Posteingang sagt „PDF auswählen“, die Leiste des Beispielhaushalts braucht eine Zeile weniger.
- **Zählerstände:** Der Hinweis auf Heizöl und Holzpellets nennt den Weg in einem Satz, darunter je Art ein kleiner Knopf.
- **Export:** Die Option heißt „Tabelle (Deutsch, empfohlen)“. Die Viertelstundenreihen nennen Art und Zähler statt
  interner Kennungen.
- **Schneller:** Die Übersicht fragt Zähler, Ablesungen und Verträge beim Aufbau nicht mehr doppelt; die Seitenleiste holt
  ihre Zahlen auf anderen Seiten mit einer Sammelanfrage, für Verwalter mit den Vorschlägen der KI zwei statt acht
  Anfragen, für Mitglieder eine statt sechs.
- **„Sicherung“ statt „Snapshot“** ([#119]) in jeder Sprache: „Sicherung speichern“, „Gespeicherte Sicherungen“.

#### Betrieb und Doku

- **Docker-Image auf PHP 8.6** (8.6.1, [#97]): Das offizielle Basis-Image bringt ab 8.6 die Erweiterung `mbstring` nicht
  mehr mit; das Image baut sie selbst. **Der Bau prüft jede PHP-Erweiterung, die die App braucht,** und bricht ab, wenn eine
  fehlt. Die CI prüft PHP 8.4, 8.5 und 8.6; die Mindestversion bleibt 8.4.
- Die Bilder der Prognose in Doku und README zeigen die Werkstatt in drei Stufen. Auf der Projektseite zeigt die Folie „Was
  können wir sparen?“ den Weg von heute über Sofort sparen bis zum Vorschlag mit „bezahlt nach“, als Beispielhaushalt
  gekennzeichnet; „Was kostet das nächste Jahr?“ zeigt „Verlauf + Prognose“.
- **Rechtsgrundlagen:** Die bundesweiten Feiertage, mit denen die App das Fristende beim Gebührenbescheid verschiebt, sind an
  den Feiertagsgesetzen aller 16 Länder geprüft, die Grundlage der Laufzeitwarnung (§ 309 Nr. 9 BGB) im Wortlaut (vorher
  „zu prüfen“). Neu: § 130 BGB, Stromsteuer 2027, das EEG 2027 mit Wortlaut (Vergütung neuer Anlagen, Absenkung, Grenze
  der Einspeisung, negative Preise, Vorbehalt der EU-Genehmigung), auch in der PV-Doku; die Preisobergrenzen des
  Messstellenbetriebs ab 2027 (Anlagen über 2 statt 7 kW).
- **FAQ „Was geht ins Internet?“:** Wie bei jedem Abruf sieht der Anbieter der Börsenpreise die Adresse deines Servers; nach
  ihren Datenschutzerklärungen (Stand Dezember 2026) speichert SMARD sie anonymisiert, Energy-Charts löscht seine Protokolle
  nach 30 Tagen.
- Anleitung Home Assistant: Mit § 14a Modul 1 kann der Grundpreis je Tag negativ sein; der Sensor zeigt ihn so. Wie Home
  Assistant das Gartenwasser nicht doppelt zählt.

### Fixed

#### Fehler aus 3.14.0

- **Zählertausch nach vorhandenen Ablesungen** ([#111]): Wer einen Tausch erst einträgt, wenn es schon Ablesungen ab dem
  Tauschtag gibt, bekommt jetzt **dieselben Zahlen wie in der umgekehrten Reihenfolge.** Bisher blieben diese Ablesungen
  beim alten Zähler, es kam eine falsche Warnung „Stand fällt“, und im Tauschmonat fehlte der Rest des alten Zählers.
  - **Am Tauschtag entscheidet der Stand:** Liegt er näher am Endstand des alten Zählers als am Anfangsstand des neuen,
    gehört er zum alten, sonst zum neuen. Ein Stand deutlich über dem Endstand des alten gehört nie zum alten, einer
    deutlich unter dem Anfangsstand des neuen nie zum neuen. Liegt er nur knapp jenseits (gerundete Stände), zählt er nach
    der Nähe, und die Auswertung nennt ihn unter „Zählerstände prüfen“ als vermutlich gerundet, getrennt von den unplausiblen
    Ständen, die nicht zählen. Ein Stand am Tauschtag, der auch zum neuen Zähler nicht passt (über dessen nächstem Stand),
    zählt nicht und steht bei den unplausiblen; die Ablesetabelle schlägt dann keinen Tausch mehr vor. Gehört ein
    gerundeter Stand zum alten Zähler, beginnt der neue trotzdem am Tauschtag mit seinem Anfangsstand.
  - **Gespeicherte Daten repariert das Update einmal von selbst,** mit einer Sicherung davor, ebenso beim Einspielen einer
    älteren Sicherung. Rückfragen beim Erfassen, Vorschau beim Import, Posteingang und die Prüfung geschätzter Endstände
    einer Rechnung folgen derselben Regel.
  - Der Tauschdialog nennt als letzte Ablesung den letzten Stand vor dem Tauschtag; in der Ablesetabelle heißt ein
    vermutlich gerundeter Stand am Tauschtag „Auffällig“ statt „Unplausibel“.
- **Klimanormal nach dem Beispielhaushalt** ([#112]): „Zum Stand davor“ stellt den Datenordner wieder her, wie er vor dem
  Beispielhaushalt war, auch Klimanormal und Stand des Wetterabgleichs; „Leer anfangen“ behält das eigene Normal. Bisher blieb
  das Normal des Beispiels liegen, und das Laden überschrieb ein eigenes Normal eines anderen Orts. **Ein Klimanormal rechnet
  nur am eingestellten Standort;** liegt nach einer älteren Version noch genau das Normal der Beispielhaushalte im Ordner,
  sagt „Zu tun“: „Das Klimanormal stammt vermutlich aus dem Beispielhaushalt. Bitte Standort prüfen.“
- **„Stehende Stände entfernen“ lässt bearbeitete Stände stehen** ([#113]): Jeder Handgriff an einem Stand aus Home
  Assistant macht ihn zu deinem: Stand, Datum oder Notiz ändern, Foto hinzufügen, „geschätzt“, „an den Versorger gemeldet“,
  „Nur für die Abrechnung“ oder „Stand ist richtig“. Hast du den letzten Stand vor dem neuen mit „Stand ist richtig“
  bestätigt, gilt der Stillstand als bestätigt. Die Liste vor dem Löschen zeigt auch Notiz und „Geprüft“.
- **Saldo eines Vertrags wie im Abrechnungsjahr** ([#114]): Ein Vertrag, der mit seiner Abrechnungsperiode oder in ihr
  beginnt, zählt von den Sonderzahlungen nur noch zusätzliche Abschlagszahlungen bis zu seinem Ende, auf der Saldo-Karte,
  unter „Verträge & Abschläge“, im Saldo am letzten Stand, im Saldo-Verlauf und in der KI-Schnittstelle. Bis 3.14 zählte er
  auch Rück- und Nachzahlungen und Zahlungen nach seinem Ende.
- **Posteingang: gezahlte Abschläge im Vertrag aus der Rechnung** ([#115]): Aus einem einzeln gelesenen Abschlag
  („12 × 140,00 €“ als 140 €) wurde die Jahressumme, und der Vertrag nannte 11,67 € statt 140 € im Monat. Jetzt gilt die
  genannte Summe, wenn die Rechnung mit ihr aufgeht; geht sie nicht auf oder ist die Summe unsicher gelesen, trägt der
  Vorschlag **keine** Abschlagszeile ein und sagt, warum. Hast du jeden Abschlag bestätigt oder korrigiert, gilt deine Liste.
  Die Regel gilt auch für schon ausgelesene Dokumente.
- **Posteingang: eine Netto-Rechnung geht nicht mehr als brutto in den Vertrag.** Stand im Kopf der Preistabelle „netto“
  und las die App ohne Beleg „brutto“, bleibt der Preis jetzt markiert und wird nicht übernommen.
- **Mietbericht: Wasser aus den Ständen** ([#116]): Budget und Bericht rechnen Kalt- und Warmwasser mit den ungerundeten
  Mengen, nicht mehr mit den auf 0,1 m³ gerundeten Monatsmengen.
- **„Werte löschen“ verwirft offene Vorschläge der KI** ([#117]); bisher schrieben sie beim Übernehmen in den geleerten
  Zähler. **Eingerichtet bleibt eingerichtet** ([#117]): Stehen alle übrigen Grundlagen, fällt ein Haus ohne zweiten Stand
  nicht mehr nach 46 Tagen auf „Einrichtung 6 von 7“ zurück.
- **Herkunft nach dem Umzug** ([#118]): Ersetzt ein Umzug oder CSV-Import einen gespeicherten Stand mit anderem Wert, trägt
  er danach die Herkunft des Imports, wie die Doku es sagt. **Speichern ohne Verbindung** ([#118]): neben den eingereihten
  Ständen nur noch die Meldung, dass sie auf die Verbindung warten, nicht mehr dazu „Keine Eingaben, nichts zu speichern“.
- **„Sicherung“ statt „Snapshot“** ([#119]): Die Meldung nach dem Laden eines Beispielhaushalts nennt die Sicherung davor
  mit Anlass und Zeitpunkt statt mit dem Dateinamen.
- **Jahresbericht, Grundversorgung** ([#120]): Die Vertragszeile `agenda.timelines[]` trägt `basic_supply: true`, wie mit
  3.14.0 zugesagt.
- **Notiz im Verlauf nur Text** ([#121]): Eine Zahl oder ein Wahrheitswert als Notiz ist `400`; bisher wurde aus 5 die
  Notiz „5“, beim Erledigen eines Termins fiel eine Liste still weg. Eine Sicherung mit einer solchen Notiz spielt der
  Import nicht ein. Das KI-Werkzeug `apply_proposal` heißt auf Englisch „Take over a proposal“, wie der Knopf.
- **Alte Stile nach einem Update** ([#127], aus Discussion [#125]): Nach einem Update zeigte die neue Oberfläche ab dem
  zweiten Laden wieder die alten Stile aus dem Speicher des Browsers, dauerhaft. Jetzt lädt der Service Worker die Dateien
  am Browser-Cache vorbei vor, holt Stile zuerst vom Server, und die Seite lädt einmal neu, wenn ein neuer Worker sie
  übernimmt.

#### Dokumente ([#123])

- **Ablegen behält die Zuordnung.** Standen alle Werte schon im Vertrag, fehlte das Dokument danach in dessen Akte. Schon
  abgelegte Dokumente bekommen Vertrag und Zähler beim Update, wenn eine Nummer im Dokument eindeutig ist.
- Ein PDF an Rechnung und Nebenkostenabrechnung ging verloren, wenn die Rechnung gelöscht wurde.

#### Rechnen

- **Monat ohne Börsenpreis:** Er bekam im Rückblick und in Wechsel prüfen still den Preis des Vormonats (vor dem ersten
  Preis den eines späteren Monats). Jetzt nehmen Rückblick und Wechsel prüfen denselben Monat aus einem der drei Vorjahre
  und nennen ihn als Annahme. Gibt es ihn dort nicht, zählt der Monat im Rückblick nicht und steht da; in Wechsel prüfen
  lässt sich das Angebot dann nicht berechnen und nennt den Monat, bis „Börsenpreise laden“ die Lücke füllt. Sind die
  Viertelstundenpreise eines Monats geladen, gilt ihr Mittel als Monatsmittel.
- **Erwartung zur Abrechnung ohne Hochrechnung** (Einspeisung ohne Wetterdaten, Wasser ohne Abschlag, Heizöl, Pellets):
  Der Rest zählt jetzt tagesgenau ab der letzten Ablesung bis zum Abrechnungstag. Bis dahin zählte er ab heute in ganzen
  Monaten; ab etwa zwei Wochen vor der Abrechnung fehlte der ganze Rest samt Abschlag.
- **Wechsel in weiter Zukunft:** Ein dynamisches Angebot rechnete das zweite Jahr ganz oder teilweise mit dem letzten
  bekannten Preis; jetzt gilt in jedem Monat dessen Preis oder eine genannte Annahme.
- **Verträge mit Preisen je Monat** ([#88]): Fehlte ein Monat, galt still der Preis des Vormonats, nach dem letzten Eintrag
  für alle weiteren Monate, auch in Prognose und erwartetem Saldo. Jetzt sagt die App an jedem Monat, woher sein Preis
  kommt. Für künftige Monate nimmt sie denselben Monat aus dem jüngsten Jahr mit Preis, sonst den letzten Preis, als Annahme.
  Jahresbericht und Posteingang nennen ein gespeichertes Angebot, das sich nicht rechnen lässt, mit dem Grund.
- **Prognose eines Zählwerks im Gruppenvertrag (HT/NT):** Sie rechnete jeden Monat zum letzten bekannten Preis, folgte keinem
  Preiswechsel des Gruppenvertrags, und ein früherer eigener Vertrag lief in ihr weiter. Jetzt rechnet sie an jedem Tag nach
  dem Vertrag, der gilt; mit Preisen je Zählwerk ist die Gruppe die Summe der Zählwerke plus feste Kosten, auf den Cent.
- **Rechnungen mit und ohne CO₂-Betrag im selben Jahr:** Fehlte an einer Rechnung der Betrag, fielen die Beträge aller
  Rechnungen des Jahres weg. Jetzt zählen sie mit ihrem Betrag; nur der Rest wird gerechnet.
- **CO₂ im Abrechnungsjahr an Randmonaten** war zu klein (zweimal anteilig gekürzt, im geteilten Monat nach Tagen statt nach
  Menge).
- **Messentgelt bei § 14a Modul 2:** Hatte die Wärmepumpe einen eigenen Zählpunkt mit eigenem Vertrag, prüfte die App das
  Messentgelt gegen die Grenze ohne Steuerung (30 €) statt gegen die für steuerbare Verbrauchseinrichtungen (50 €) und
  meldete „zu hoch“. Mit der neuen Kennung am Vertrag gilt die richtige Grenze.
- **Fristen nach einem 29. Februar:** Für die Nebenkostenabrechnung (§ 556 Abs. 3 BGB) und die Erstattung der CO₂-Kosten bei
  Etagenheizung (§ 6 Abs. 2 CO2KostAufG) nannte die App einen Tag zu spät den 1. März; richtig ist der 28. Februar des
  Folgejahrs (§ 188 Abs. 3 BGB).
- **Ende Januar ein Monat zu weit:** Ohne Kündigungsfrist im Vertrag nannte die App als Platzhalter für den Wechseltag vom
  29. bis 31. Januar den 1. März statt den 1. Februar, ebenso den angenommenen Beginn eines neuen Abschlags aus einer
  Rechnung ohne Datum.
- **Ein Vertrag, der nach seinem Ende weiterlief,** bis ein Folgevertrag begann, endet am Tag vor dem Folgevertrag; bisher
  begann sein Saldo nach seinem Ende (`effective_end` ist sein letzter Tag).
- **„Stand am Preiswechsel ablesen“:** fehlte unter „Zu tun“ der App, obwohl Kalender, Home Assistant und API sie nannten;
  bei weiterlaufenden Verträgen kam ein neuer Preis nach dem eingetragenen Ende ohne Erinnerung.
- **„Heizwärme kommt aus: Strom“ zur Miete mit gemessener Heizwärme** machte den Hauptstromzähler zum Heizstrom und empfahl
  das Messkonzept.

#### Eingaben und Daten

- **Eine Sicherung mit vielen Dokumenten lässt sich wieder einspielen.** Die App liest die Dokumente Datei für Datei: Eine
  Sicherung von 700 MB mit 500 PDFs braucht beim Einspielen rund 10 MB statt mehr als 768 MB. Bisher brach das Einspielen
  mit der PHP-Vorgabe von 128 MB schon ab rund 35 MB ab. Das gilt für das Hochladen, für gespeicherte Sicherungen und für
  „Beispielhaushalt verlassen“.
- Eine Sicherung über der Grenze von PHP (`post_max_size`) meldet „zu groß“ mit Größe und Grenze statt „Kein
  backup_version-Feld“. **Eine Sicherung aus einer neueren Version** weist die App ab („Sicherung aus einer neueren
  Version“).
- **Beim Einspielen einer Sicherung prüft die App auch Preismodell und dynamisches Angebot;** bisher ging ein Aufschlag unter
  null ohne Meldung durch.
- **Beschädigte Datendatei in einem neuen Haus:** War `inbox.json` oder eine Datei mit Ablesungen beschädigt, solange die
  Einrichtung offen war, kam ein leerer Fehler (500); jetzt 503 mit der Meldung, welche Datei beschädigt ist.
- **Umzug:** Eine Zelle über mehrere Zeilen (etwa eine Notiz des eigenen Exports) zerfällt nicht mehr in eine unlesbare
  Zeile und einen falschen Zähler. Mehrere Stände an einem Tag: Es zählt der mit der spätesten Uhrzeit, nicht die letzte
  Zeile der Datei. Im Zeitreihen-Import lagen in einer Datei mit der neuesten Zeile zuerst die Viertelstunden der doppelten
  Herbststunde vertauscht.
- **CSV-Import am Zähler:** Ein vorgemerkter Stand (Spalte „Zukunft“) bleibt vorgemerkt, auch wenn sein Tag vorbei ist.
- **Vertrag der Einspeisung:** Ein eingetragener Abschlag wurde still verworfen; die Maske bot einen Grundpreis an, den die
  App nie speicherte (das Feld entfällt).
- **Szenario der Prognose über die Schnittstelle:** Zahlen mit Komma („1,5“) zählen wie in den Feldern der App; bis dahin
  lehnte `/api/forecast/scenario` sie mit 400 ab.

#### Oberfläche und Texte

- **PDF:** In Vorschau am Mac und am iPad klebte das Wort nach „€“ am Zeichen („985 €und“), im Jahresbericht wie im Bericht
  der Werkstatt.
- Ein „·“ steht nicht mehr allein am Anfang einer Zeile, ein ⓘ nicht mehr allein in der nächsten Zeile. In Listen mit
  Symbol steht der erste Satz neben dem Symbol, auch am Handy. Im Posteingang steht kein Link „Einrichten“ mehr über „Auslesen
  einrichten“; beim dynamischen Tarif stehen beide Knöpfe in einer Reihe. Beim Korrigieren einer Teilmenge fehlte die
  Beschriftung des Felds „Menge (kWh)“.
- Unter PHP 8.6 meldete PHP beim Jahresbericht eine Abkündigung (`strcoll()`); die Reihenfolge des Glossars bleibt gleich.
- **Jahresbericht, Seite 1:** „Abschlag passt“ steht nur noch, wenn die erwartete Nachzahlung oder das Guthaben höchstens
  5 € beträgt, wie an der Saldo-Karte. Darüber, bis zur Aufgabe „Abschlag anpassen“, steht ein Hinweis mit dem Satz der
  Karte. Bis dahin hieß es dort „Abschlag passt“, während Karte und Kapitel „Geld“ eine Lücke von rund 39 € nannten.
- **Jahresbericht, „Vergleich mit dem Vorjahr“:** Ist das Berichtsjahr erst zum Teil erfasst, sagt der Kasten das wie die
  Ampel („2026 ist erst zu 10 von 12 Monaten erfasst. Verglichen wird mit 2025, sobald das Jahr vollständig ist.“). Bis
  dahin stand dort „Für 2025 fehlen Daten zum Vergleich.“, auch wenn 2025 ganz erfasst war.
- **Frist der Nebenkostenabrechnung:** Kalender, Agenda und Home Assistant nennen den Termin jetzt „Letzter Tag der
  Nebenkostenabrechnung für den Zeitraum bis …“. Bis dahin las sich „Nebenkostenabrechnung bis zum 29.02.2024 fällig“ wie
  eine seit einem Jahr abgelaufene Frist; der Tag selbst stimmte.
- **Schlüssel anlegen:** Die Meldung zu einem unbekannten Bereich nennt alle Bereiche, die die App annimmt (bis dahin
  fehlten `inbox`, `mcp` und `mcp_write`).
- Niederländisch: Heizöl heißt überall „huisbrandolie“.

#### Doku

- Die Installationsanleitung nannte `mbstring` optional; die App braucht es. Sie nennt jetzt alle Erweiterungen mit Zweck.
  Ohne `iconv` bricht der PDF-Bericht ab; die Anleitung sagte bisher das Gegenteil.
- `min_temp_days_forecast` entfällt frühestens mit v4.0.0; dort stand „mit v3.0.0“. `baujahr` wirkt seit 3.15 wieder.
- Anleitung Home Assistant: Nach einem Zählertausch müssen die markierten Stände bestätigt werden; der Tausch allein
  bestätigt sie nicht.
- **Nach dem Wetter verteilt** ([#121]): Die Grundlagen nennen beide Bedingungen für fehlende Wetterdaten (Gas, Fernwärme und
  Heizwärme bei mehr als einem Zehntel der Tage ohne Temperatur und Normal, die PV unter 90 % gemessener Einstrahlung). Die
  Rollentabelle sagt, dass nur die Verwaltung die Liste „Wieder in Betrieb“ abschließt. Das Beispiel „Eigenheim mit
  Gasheizung“ im Änderungsprotokoll 3.14.0 nennt den Ladetag.

### Security

- Härtung der Maske für Kennnummern und der Bereinigung von Texten an die KI.
- **Belege in einer Sicherung** dürfen nicht größer sein als beim Ablegen (Foto 3 MB, PDF 10 MB); die Prüfung von Pfad,
  Art und Prüfsumme bleibt, bevor etwas geschrieben wird.
- **Zähler anlegen, Verbrauchsarten wählen und den Wetterabgleich von Hand starten nur für die Verwaltung,** auch über
  „Messkonzept einrichten“ und „Haushalt aus Dokumenten“ (`403`), am Server wie in der Oberfläche. Ohne Anmeldung gilt
  keine Einschränkung.
- **Neuer Schlüsselbereich „Lesen und abhaken“:** Er liest wie „Lesen“ und darf nur Punkte aus „Zu tun“ abhaken, sonst
  nichts schreiben.
- **Vorschläge der KI an die Werkstatt** brauchen den Bereich `mcp_write` und werden **immer in der App bestätigt,** auch wenn
  „Übernahme nur in der App bestätigen“ aus ist; Kosten, Förderung, Preise, Zins und Arbeitszahl weist der Server ab.

### Bekannte Grenzen

- **Werkstatt:**
  - Sie rechnet mit heutigen Preisen, einer einstellbaren Preisentwicklung und dem Klimanormal. **„Wie sicher ist das?“
    enthält nicht:** den Klimatrend, einen eigenen Weg des CO₂-Preises ab 2028 (außer dem Szenario aus den
    Einstellungen), den Wasserpreis, eine Änderung der Vergütung der Einspeisung und das Zusammenwirken des Ertrags mit
    Wetter und Arbeitszahl.
  - Richtwerte gibt es nur für Deutschland. Eine Förderung trägt nur ihr ein; die Werkstatt nimmt nie eine an.
  - Für neue Geräte rechnet sie § 14a Modul 1 oder 2, nicht Modul 3 und keinen dynamischen Tarif nur für das Gerät; beides
    rechnet die Karte § 14a.
  - Der Bericht ist eine Rechnung mit euren Daten, **keine Energieberatung und kein Ersatz für die Planung durch einen
    Fachbetrieb.**
  - Bei einer groben Suche (über die API mit mehr als 400 Kombinationen) zeigen „Alle Kombinationen“ und „Was bringt jeder
    weitere Euro?“ nur die gerechneten. „Wie sicher ist das?“ nach einer großen Suche über die API braucht auf kleiner
    Hardware deutlich länger; die Wege der App erzeugen diese Anfrage nicht.
  - Die Vergütung neuer PV nach dem EEG 2027 steht unter dem Vorbehalt der EU-Genehmigung; die Absenkung je Halbjahr
    rechnet die App selbst, maßgeblich ist die Veröffentlichung der Bundesnetzagentur. Stunden mit negativem Börsenpreis
    und die Volleinspeisung rechnet die Werkstatt nicht. Ob ein Haus ein eigenes Dach hat, weiß sie nur über den
    Gebäudetyp.
- **Gutschrift des Netzbetreibers:** Die Erkennung ist an echten Dokumenten noch nicht geprüft und bleibt experimentell.
  „Haushalt aus Dokumenten“ übergeht Gutschriften.
- **Dokumente:** Von Hand lassen sich Belege an Vertrag, Rechnung und Zähler hängen, nicht an Ablesung, Zeitraum oder
  Nebenkostenabrechnung. Titel von Terminen und Verlauf nennen weiter den Dateinamen.
- **Dynamischer Tarif:** nur für die Gebotszone DE-LU. Energy-Charts liefert dieselben Daten wie SMARD, also Ausfallschutz und
  keine unabhängige zweite Messung. Ohne eigene Viertelstunden ist der Tagesverlauf eine Annahme (zwei Lastformen, kein
  Standardlastprofil).
- **§ 14a:** Die Zeitfenster von Modul 3 rechnet die Karte nur mit Viertelstunden am Zähler nach. Neue Regeln der
  Bundesnetzagentur zu den Netzentgelten (AgNes) sind noch nicht festgelegt und nicht enthalten.
- **Home Assistant:** Den Grundpreis je Tag nutzt das Energie-Dashboard erst ab der Version mit einer Funktion für feste
  Kosten. Fremde Dateien „Datum;Uhrzeit;Zählerstand“ zählen im Import weiter wie in 3.14.
- **Preiswechsel:** Teilmengen schon erfasster Rechnungen trägst du von Hand nach. Wer nicht nach Gradtagzahlen abgerechnet
  wird, wählt am Vertrag „nach Tagen“.
- **Strom am Preiswechsel nach Tagen:** Strom, auch eine Wärmepumpe, teilt die App am Preiswechsel nach Tagen, Heizgas nach
  Gradtagzahlen. Jahreszeitliche Schwankungen, die nach § 12 Abs. 2 StromGVV „angemessen zu berücksichtigen“ sind, rechnet
  sie bei Strom noch nicht ein, auch nicht am Stichtag der Stromsteuer (§ 118 Abs. 55 EnWG). Ein Stand am Tag des
  Wechsels geht vor; „Zu tun“ erinnert daran.
- **Stromsteuer:** Die App rechnet nicht selbst mit der Steuer; ob ein Preis mit Garantie 2028 steigt, regelt der Vertrag.
- **Umzug:** Vorlagen für verbreitete Apps kommen mit 3.16.
- **Wärmepumpe und PV-Prognose nach dem Wetter bleiben aus,** wie in 3.14. Das Heizmodell aus [#38] bekommt in 3.16 einen
  neuen Anlauf; der Testhaushalt daraus läuft jetzt als Haushalt über den Weg der Prognose.
- **Aus den Bekannten Grenzen von 3.14.0 behoben:** die Kachel „Abschläge“ an Zählern mit Verbrauch je Zeitraum, Tage ohne
  Preis in Werkstatt, KI-Schnittstelle und Ladestrom-Nachweis, die Termine einer neuen Abschlagszeile, die Sicherung des
  eigenen Hauses nach „Leer anfangen“ und der Wetterabgleich von Hand durch Mitglieder.

**Österreich und Schweiz: Wir suchen eine Beispielrechnung.** Seit 3.15 stehen alle deutschen Regeln und Jahreswerte in
einem eigenen Länderkern. Damit können wir Österreich und die Schweiz als eigene Länder anlegen, mit ihren Preisen,
Steuern und Abgaben. Dafür brauchen wir eine echte Jahresabrechnung für Strom oder Gas aus Österreich oder der Schweiz:
Zeitraum, Verbrauch, Arbeits- und Grundpreis, Abgaben und Steuern, Teilbeträge bzw. Akonto. Bitte schwärze vorher Name,
Adresse, Zähler-, Kunden- und Vertragsnummern. Wer mitmacht, testet danach die erste Fassung mit seinen eigenen Zahlen.
Melde dich in [#80]. In der Schweiz geht es zuerst um Verbrauch, Preise, Akonto und Saldo, ohne Wechsel und Kündigung.

**v3.16.0 erscheint, wenn es fertig ist.** Schwerpunkt: für alle verständlich. Lange Texte in der App übersichtlich wie die
neue Hilfe, die Kosten aus Home Assistant als eigene Statistik, Vorlagen für den Umzug aus verbreiteten Apps; unter der
Haube zieht die Verbrauchsrechnung mit unveränderten Zahlen in kleinere Bausteine, als Grundlage für einen neuen Anlauf
der Prognose nach dem Wetter.

### Migration

Kein Schemaschritt: Schema bleibt 1.8.0, Sicherungsformat 3.0, CSV-Format 1 (die Ablesungen bekommen hinten die Spalte
„Uhrzeit“; Dateien ohne sie lesen sich wie bisher). Alle neuen Felder sind optional. **Beim ersten Start laufen zwei
Reparaturen einmal,** ohne die Form der Daten zu ändern: `reading_devices` (Gerät der Ablesungen nach einem nachträglich
erfassten Zählertausch, [#111]) und `inbox_assignments` (Vertrag und Zähler abgelegter Dokumente, [#123]). Ändert eine von
ihnen etwas, legt die App vorher eine Sicherung an; erledigte stehen in `meta.json` unter `repairs`. Beim Einspielen einer
älteren Sicherung laufen sie erneut. Gaszähler ohne Rolle gelten als `heating`.

### Tests

- **Ein Umbau ohne Zahlenänderung ist belegt, nicht behauptet:** Für den Länderkern sind alle Antworten der App vor und
  nachher Byte für Byte gleich, an den Beispielhaushalten mit Varianten, in vier Ländern und an acht Stichtagen. Jede
  Änderung an Rechnung, Saldo oder Prognose vergleicht die Antworten an allen Beispielhaushalten und den unordentlichen
  Testhaushalten mit dem Stand davor; die Werkstatt antwortet nach Raster und grober Suche mit denselben Vorschlägen.
- **Jede neue Regel hat eine Gegenprobe, die sie bricht;** bei jeder Zusammenführung laufen alle Sammlungen von
  Gegenproben, auch die früherer Releases, und jede Probe muss rot werden.
- **PHPUnit unter PHP 8.4 und 8.6** bei jeder Zusammenführung, die CI prüft 8.4, 8.5 und 8.6. Die Zeitreise lief über alle
  13 Stichtage; ihre Befunde sind behoben. Am Stand des Release ist sie an allen 13 Stichtagen grün; was nur unter der Last
  paralleler Läufe rot wurde, ist allein nachgeprüft.
- **Werkstatt:** „Wie sicher ist das?“ ist mit festem Startwert reproduzierbar, Streuung 0 ergibt die einfache Rechnung;
  Seite und Bericht lesen dieselbe Liste wahlfreier Werte und dieselben Texte; die grobe Suche liefert an allen
  Beispielhaushalten dieselben Vorschläge samt Gründen wie die vollständige.
- **Testhaushalt aus [#38]:** Die Monatsreihe läuft als Haushalt über den Weg der Prognose (Einstellungen, Teilung nach
  Tagen, Monate mit Tausch, Zäsur oder Verteilung fallen heraus); der Test prüft die Zahl der Punkte neben a und c. Keine Zahl
  der App ändert sich.
- **Entwicklung:** Die CI installiert jsdom und Playwright in festen Versionen (`tests/package-lock.json`), auch der
  wöchentliche Lauf mit verstellter Uhr. Testserver bleiben nach einem abgebrochenen Lauf nicht mehr stehen. Ein Upload über
  `post_max_size` ist ohne Server geprüft, weil der eingebaute Server unter PHP 8.6 selbst mit 413 antwortet.
- **6351 PHPUnit-Tests und alle Node-Suiten im Volltest grün.**

### Lessons Learned

- **Jede Dateiart braucht eine Regel für den Cache.** Stile ohne eigene Cache-Regel kamen nach einem Update aus dem Speicher
  des Browsers, obwohl der Service Worker neu war. Mit dem Entwicklungsserver ließ sich das nicht nachstellen, erst mit einem
  Webserver mit Cache-Angaben wie im Image.
- **Eine Regel an einer Stelle.** Ob ein Haushalt mit eigenem Strom heizt, wusste die Prognose; die Werkstatt fragte es
  eigens und kam bei gemessener Heizwärme zu einem anderen Ergebnis. Jetzt fragen beide dieselbe Regel.
- **Zwei richtige Teile ergeben nicht von selbst ein richtiges Ganzes.** Der Vorschlag der KI und § 14a in der Werkstatt
  waren je für sich getestet; zusammen hätte ein Vorschlag ohne Vertrag § 14a still ausgeschaltet. Erst die Zusammenführung
  zeigte es, jetzt hält ein Test die Naht.
- **Was die Seite zeigt, muss der Bericht zeigen.** Der Bericht der Werkstatt hatte eine eigene, kürzere Liste wahlfreier
  Werte und schrieb „fehlt“, wo die Seite rechnete. Jetzt lesen beide dieselbe Liste, und ein Test hält sie gleich.
- **Langsame Hardware ist ein eigener Nutzer.** Die Suche der Werkstatt war am Entwicklungsrechner schnell und auf kleiner
  Hardware um ein Vielfaches langsamer. Erst die Messung dort zeigte, dass eine grobe Suche nötig ist, und dass sie dieselben
  Vorschläge finden muss wie die vollständige.
- **Eine Prognose ist keine Forderung.** „Nachzahlung“ in Höhe der Jahreskosten an einem neuen Vertrag ohne Abschlag klang
  wie eine Rechnung. Ergebnis und Prognose haben jetzt verschiedene Wörter, und ohne Abschlag gibt es keinen Saldo.
- **Ein Umbau ist fertig, wenn alles gleich bleibt.** Der Länderkern zog um, ohne dass sich eine Antwort um ein Byte
  änderte; jede Abweichung war ein Befund und kein Rundungsrauschen.

[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#80]: https://github.com/Bingerminger/energietracker/issues/80
[#81]: https://github.com/Bingerminger/energietracker/issues/81
[#82]: https://github.com/Bingerminger/energietracker/issues/82
[#83]: https://github.com/Bingerminger/energietracker/issues/83
[#84]: https://github.com/Bingerminger/energietracker/issues/84
[#86]: https://github.com/Bingerminger/energietracker/issues/86
[#88]: https://github.com/Bingerminger/energietracker/issues/88
[#89]: https://github.com/Bingerminger/energietracker/issues/89
[#92]: https://github.com/Bingerminger/energietracker/issues/92
[#93]: https://github.com/Bingerminger/energietracker/issues/93
[#97]: https://github.com/Bingerminger/energietracker/issues/97
[#99]: https://github.com/Bingerminger/energietracker/discussions/99
[#100]: https://github.com/Bingerminger/energietracker/issues/100
[#102]: https://github.com/Bingerminger/energietracker/issues/102
[#104]: https://github.com/Bingerminger/energietracker/issues/104
[#111]: https://github.com/Bingerminger/energietracker/issues/111
[#112]: https://github.com/Bingerminger/energietracker/issues/112
[#113]: https://github.com/Bingerminger/energietracker/issues/113
[#114]: https://github.com/Bingerminger/energietracker/issues/114
[#115]: https://github.com/Bingerminger/energietracker/issues/115
[#116]: https://github.com/Bingerminger/energietracker/issues/116
[#117]: https://github.com/Bingerminger/energietracker/issues/117
[#118]: https://github.com/Bingerminger/energietracker/issues/118
[#119]: https://github.com/Bingerminger/energietracker/issues/119
[#120]: https://github.com/Bingerminger/energietracker/issues/120
[#121]: https://github.com/Bingerminger/energietracker/issues/121
[#122]: https://github.com/Bingerminger/energietracker/issues/122
[#123]: https://github.com/Bingerminger/energietracker/issues/123
[#124]: https://github.com/Bingerminger/energietracker/issues/124
[#125]: https://github.com/Bingerminger/energietracker/discussions/125
[#126]: https://github.com/Bingerminger/energietracker/discussions/126
[#127]: https://github.com/Bingerminger/energietracker/issues/127
[#128]: https://github.com/Bingerminger/energietracker/issues/128

---

## [3.14.0] — 2026-12-08 — Neuer Einstieg, Umzug aus anderen Apps, Monate nach dem Wetter

MINOR-Release ohne Schemaschritt (bleibt 1.8.0). Schwerpunkt sind **ein neuer Einstieg, lange Verläufe und der Umzug aus
anderen Apps:** **Der Einstieg beginnt bei null** ([#94]), mit Zählern nur für die gewählten Arten, einem
Beispielhaushalt, den man wieder verlässt, und „Neu anfangen“ mit einer Sicherung davor.
Die App **merkt sich Ergebnisse über Anfragen** und braucht bei vielen Jahren Tageswerten weniger Speicher, und **Zähler
und Stände ziehen aus dem Verlauf von Home Assistant oder aus einer Tabelle um**, mit Vorschau und Sicherung davor. Dazu
kommen **Monatswerte nach dem Wetter** für Gas, Wärme und PV, **Hinweise bei stehenden Ständen aus Home Assistant**
([#69]), ein **Saldo, der am Vertragsende stehen bleibt**, **Tage ohne Preis ohne Urteil**, **Abschläge nach dem letzten
Termin**, die **Grundversorgung mit zwei Wochen Frist** und zwei Beispielhaushalte mit eigener Physik. **Wärmepumpe und
PV-Prognose nach dem Wetter bleiben aus.** API, CSV-Format 1, Sicherungsformat 3.0 und Docker-Umgebung wachsen nur additiv.

### Kurzfassung

- **Neuer Einstieg** ([#94]): Der Assistent beginnt von selbst und führt in **sechs Stationen** mit je einer Frage:
  **Sprache → Mein Zuhause → Ansehen oder einrichten → Daten → Stufe → Fertig**, unter jeder Wahl ein Satz, was sie
  bewirkt, Erklärungen hinter ⓘ. **„Einrichten“** legt danach genau die Zähler der gewählten Arten an, bei Heizöl und
  Pellets mit Tank; **der erste Start legt keine Zähler mehr an.** Erst ansehen geht mit dem **Beispielhaushalt, der zu
  „Mein Zuhause“ und zur Heizung passt;** „Verlassen“ führt zum Stand davor. Ein **Hauszustand** oben zeigt immer, wo
  das Haus steht; ein eingerichtetes Haus fragt nie mehr von selbst, und **„Neu einrichten“ ergänzt nur**. Nach einer
  Sicherung führt **„Wieder in Betrieb“** durch Zugänge, Token und Verbindungen. **„Neu anfangen“** leert das Haus oder
  löscht nur die Werte, **„Zähler samt Daten löschen“** (nur die Verwaltung) einen Zähler mit allem und den Verweisen
  darauf, jeweils mit Sicherung davor. Die Liste **„Erste
  Schritte“** führt vom ersten Stand bis zum Vertrag, und **dieselbe Karte des Einstiegs** steht in der Hilfe („So
  richtest du ein“, mit „Du bist hier“), im Handbuch und auf der Projektseite.
- **Umzug aus einer anderen App:** Zähler und Stände kommen aus dem **Verlauf von Home Assistant** (mit der
  Langzeitstatistik) oder aus einer Tabelle in den Haushalt. Die Vorschau stellt **dieselben Rückfragen wie beim
  Eintippen**, vorher legt die App eine Sicherung an.
- **Lange Verläufe:** Die App **merkt sich Ergebnisse zwischen zwei Anfragen;** mit zehn Jahren Tageswerten antwortet die
  Übersicht rund 40 % schneller. Jahresbericht und Übersicht laufen mit zwanzig Jahren Tageswerten und 128 MB ohne
  Fehler 500, die Diagnose nennt die höchste Speicherspitze.
- **Monatswerte nach dem Wetter:** Liegt eine Monatsgrenze zwischen zwei Ablesungen, verteilen **Gas, Fernwärme und
  Heizwärme nach den Gradtagen** und die **PV nach der Einstrahlung**. Kosten, Saldo und Abrechnungsjahr rechnen weiter
  nach Tagen.
- **Home Assistant** ([#69]): ein **Hinweis, wenn ein Stand drei Tage stehen bleibt,** und **„Stehende Stände
  entfernen“**, wenn der Zähler danach wieder zählt. Dazu „Neue Adresse übernehmen“ bei einer Umleitung und ein Ordner in
  `/share`, aus dem die App nur liest, solange sie dort schreiben darf.
- **Ein Saldo, der stehen bleibt:** am **Vertragsende ohne Schlussrechnung**, bei einer **Zäsur im laufenden Jahr** und an
  Zählern mit **Verbrauch je Zeitraum**, die gemessene Monate bisher doppelt zählten.
- **Abschläge wie auf der Rechnung:** Ein kurzer Plan geht nach dem letzten Termin **im Takt weiter, als „angenommen“;**
  „Rechnung prüfen“ zählt die Abschläge ab Beginn des Zeitraums, und eine Sonderzahlung „mit Auswirkung“ gilt im Folgejahr
  an allen Terminen des Plans.
- **Tage ohne Preis:** Fehlt der Arbeitspreis nur an einigen Tagen, nennt die App die Kosten der Tage mit Preis und
  **„Preis fehlt für n Tage“.** Der Saldo ist dann **vorläufig, ohne „Nachzahlung“ oder „Guthaben“** und ohne Rat zum
  Abschlag.
- **Grundversorgung:** immer **zwei Wochen Frist zu jedem Tag**, auch vor dem Vertragsende und im Jahresbericht.
- **Zählergruppen:** Ein Monat ohne ein Mitglied heißt **„unvollständig“**, die Gruppe hat eine eigene Ansicht auf der
  Seite der Verbrauchsart, und das Geld eines jungen Subzählers fehlt nicht mehr in den erwarteten Kosten.
- **Wetter:** Rückzug, wenn Open-Meteo zu viele Anfragen meldet, das Archiv in Jahresstücken, **`ET_WEATHER=off`**
  schaltet jeden Abruf ab; die Beispieldaten bringen ein echtes Klimanormal mit.
- **Beispielhaushalte mit eigener Physik:** Die zwei Eigenheime heizen nach Wärmeverlust, Sonne und inneren Gewinnen
  statt nach dem Modell der App. **Ihre Zahlen ändern sich** (unter „Changed“).
- **Nicht in 3.14: Wärmepumpe und PV-Prognose nach dem Wetter.** Die in 3.13 angekündigte neue Runde auf dem Prüfstand
  entfällt: Eine Vorstudie zeigte, dass keiner der Ansätze die vorab festgelegten Genauigkeitsziele sicher erreicht. Die
  Hinweise bleiben wie in 3.13.

### Für bestehende Installationen

- **Neuer Einstieg:** Eine bestehende Installation gilt als eingerichtet und sieht den Assistenten nicht von selbst; oben
  zeigt der Hauszustand „Eingerichtet“ oder „Einrichtung n von m“. **„Neu einrichten“** (unten in der Liste „Erste
  Schritte“ oder Einstellungen → Für dich) fragt noch einmal, **ergänzt nur** und **löscht nichts**; löschen heißt **„Neu
  anfangen“** (Daten und Sicherung). Leere „Hauptzähler“ des früheren ersten Starts bleiben, bis du sie löschst.
  ⚠ **Ein Beispielhaushalt, der vor 3.14 geladen wurde, ist nicht markiert:** keine Leiste, kein „Verlassen“. Zurück
  geht es über den Snapshot vor dem Beispielhaushalt oder „Neu anfangen“.
- **Neuer Ordner `cache/` im Datenverzeichnis:** Dort merkt sich die App Ergebnisse als JSON-Dateien, höchstens 256 MB.
  **Er gehört nicht in die Sicherung und darf jederzeit gelöscht werden.** `ET_CACHE=off` schaltet das Merken ab; die Datei der
  Speicherspitze (`cache/memory-peak.dat`) schreibt die App auch dann.
- **Monatswerte ändern sich** bei Gas, Fernwärme, Heizwärme und PV, wenn zwischen zwei Ablesungen eine Monatsgrenze liegt.
  **Kosten, Saldo und Abrechnungsjahr bleiben.** Wer am Monatsersten oder täglich abliest, sieht keine Änderung.
- **Kurze Abschlagspläne** (etwa der erste nach einem Einzug) gehen nach dem letzten Termin im Takt weiter, als
  „angenommen“; Saldo, Prognose und Vorschlag ändern sich dadurch. **Trag den neuen Plan aus der Rechnung ein,** sobald du
  ihn hast.
- ⚠ **Grundversorgung:** Wechseltag und frühestes Ende rücken auf zwei Wochen ab heute; „Kündigen bis …“ entfällt in
  „Zu tun“, im Kalender und in Home Assistant.
- **Home Assistant:** Der Hinweis zu stehenden Ständen kommt ab Werk nach **3 Tagen** ohne Änderung, auch als
  Benachrichtigung; **0 schaltet ihn aus** (Einstellung „Home Assistant: Hinweis nach … Tagen ohne Änderung“). ⚠ Ein
  kleinerer Stand am selben Tag gilt beim Ingest jetzt als Verdacht, wie an einem Vortag.
- **Posteingang:** Darf die App im überwachten Ordner nicht schreiben, **liest sie nichts mehr daraus ein**, bis sie es
  darf; der Posteingang sagt es.
- **Viele Jahre Tageswerte:** Mit `memory_limit = 128M` reichen in der Messung rund zwanzig Jahre Tageswerte für fünf
  Zähler; mehr braucht ein höheres Limit (das Docker-Image hat 768 MB). Die Diagnose nennt die höchste Speicherspitze der
  letzten sieben Tage.
- **Wetterabruf abschalten** (optional): `ET_WEATHER=off` (auch `0`, `false`, `no`) sperrt jeden Abruf bei Open-Meteo,
  die Ortssuche antwortet dann mit `403`. Ohne die Variable bleibt alles, wie es war.
- ⚠ **Zu lange Notiz im Verlauf und „Zuständig“ am Termin** antworten mit `errors.common.tooLong` statt
  `errors.activity.noteInvalid` bzw. `errors.reminder.assigneeInvalid`. Wer die API mit eigenen Skripten nutzt, prüft das.
- ⚠ **Stände aus Home Assistant, solange ein Beispielhaushalt geladen ist,** antworten mit `202` und `status: held`
  statt `201`/`200`; die App trägt sie beim „Zum Stand davor“ ein. Automationen, die jeden `2xx` als Erfolg lesen, laufen
  weiter.
- ⚠ **`GET /api/summary`** antwortet mit `Cache-Control: private, no-cache` und `ETag` statt `max-age=300`; ein Client mit
  `If-None-Match` bekommt ohne Änderung `304`.
- ⚠ **Mitglieder** ändern die Antworten der Einrichtung (`setup_*`) nicht mehr (`403`); die Verbrauchsarten weiter.
- **Integration 1.2.0** für Home Assistant erscheint als eigenes Release; Sensoren und Entitäts-IDs bleiben.
- **Einige Zahlen ändern sich** (Beispiele unter „Changed“): Saldo an Zählern mit Verbrauch je Zeitraum, Saldo am
  Vertragsende und bei einer Zäsur im laufenden Jahr, Abschläge im Abrechnungsjahr und in „Rechnung prüfen“, kurze
  Abschlagspläne und eine Sonderzahlung „mit Auswirkung“, der Saldo der Einspeisung nach einem neuen Speicher, erwartete
  Kosten mit einem jungen Subzähler, Teilmonate ohne Preis, die Grundversorgung, das CO₂ am Wärmemengenzähler einer
  Wärmepumpe und die Beispielhaushalte.

### Added

#### Neuer Einstieg ([#94])

- **Assistent in sechs Stationen,** je Bildschirm eine Frage, von selbst nur in einem neuen Haus:
  1. **„Sprache“** („Welche Sprache sprichst du?“, dazu das Land); klein **„Sicherung einspielen“**. Im neuen Haus
     steht darüber ein **Willkommen**: was die App aus den Zählerständen rechnet und dass erst am Schluss etwas angelegt
     wird (nicht beim Ergänzen und nicht für Mitglieder).
  2. **„Mein Zuhause“:** „Wie wohnst du?“ und „Womit heizt du, und was hast du außerdem?“ (die Heizung als eine Frage,
     Strom, Wasser, Photovoltaik, Balkonkraftwerk, Speicher, E-Auto). Bei Heizöl und Pellets Tankgröße und Bestand, beide freiwillig;
     fehlen sie, kommt der Tank später über die Liste. Ein Bestand über der Tankgröße (etwa vertauschte Felder) steht als
     Fehler am Feld. Dazu freiwillig **„Bestand an einem früheren Tag“** (Menge und Tag): Der Tank beginnt an diesem
     Tag, der heutige Bestand wird ein Peilstand, Lieferungen dazwischen zählen, und es gibt gleich einen Verbrauch.
     Dasselbe Feldpaar steht im Dialog „Neuer Zähler“.
     Bei **Heizwärme vom Wärmezähler** fragt der Assistent darunter freiwillig **„Womit wird die Wärme
     erzeugt?“** (Gas, Heizöl, Holzpellets, Fernwärme, Strom; vorgewählt „Weiß ich nicht“). Heizung bzw. diese Antwort
     stehen danach unter Haushalt → Gebäude als **„Heizwärme kommt aus“** (Wärmepumpe als Strom), wenn dort nichts stand;
     daraus rechnet das CO₂ der Heizwärme. „Wie wohnst du?“ setzt beim ersten Einrichten auch den **Gebäudetyp**
     (Eigentumswohnung → Wohnung, eigenes Haus → Ein-/Zweifamilienhaus, zur Miete keinen), solange unter Haushalt →
     Gebäude keiner gespeichert ist. Ohne beheizten Keller ändert er keine Zahl; mit beheiztem Keller rechnet die
     energieausweis-nahe Kennzahl einer Wohnung mit 1,2 statt 1,35 × Wohnfläche.
     **Balkonkraftwerk** ([#100]) ist eine eigene Wahl neben „Photovoltaik“ (beides zugleich geht nicht): Es legt nur
     den Zähler der PV-Erzeugung an, mit dem Haken „Balkonkraftwerk (Steckersolargerät, ohne Einspeisezähler)“ wie im
     Zählerdialog, **keinen Einspeisezähler**. Die Liste „Erste Schritte“ führt dann zu **„Eigenverbrauch annehmen“**
     (Haushalt → Verbrauchsarten → Photovoltaik) und nennt hinter ⓘ die Zäsur „Balkonkraftwerk in Betrieb“ am
     Stromzähler; das Messkonzept empfiehlt sie für ein Balkonkraftwerk allein nicht. „Neu einrichten“ wählt in einem
     Haus mit diesem Haken das Balkonkraftwerk vor, nicht die PV-Anlage.
  3. **„Ansehen oder einrichten“:** „Wie möchtest du anfangen?“ mit **„Mein Haus einrichten“** (empfohlen) und
     **„Beispielhaushalt ansehen“** (vorgewählt der Haushalt, der zu „Mein Zuhause“ und zur Heizung passt, bei Heizöl,
     Holzpellets oder Fernwärme im Haus das „Schaufenster“; trifft keiner Wohnform und Heizung zugleich, heißt es
     **„kommt deinen Antworten am nächsten“**); klein **„Leer anfangen“**: ohne Fragen, ohne Zähler und ohne
     eingeschaltete Art, der Assistent endet, und die Liste „Erste Schritte“ führt zuerst zur Wahl der Verbrauchsarten.
  4. **„Daten“:** „Hast du schon Daten?“ (einmalig: nein, eine Sicherung dieser App, Umzug aus einer anderen App, aus
     Dokumenten) und „Wie kommen neue Werte dazu?“ (laufend: von Hand, Home Assistant, Rechnungen laufend, später
     entscheiden). In der App für Home Assistant ist Home Assistant vorgewählt.
  5. **„Stufe“:** zuletzt, mit Vorschlag aus den Antworten.
  6. **„Fertig“:** die Zusammenfassung, dann **„Einrichten“**. Sie nennt auch **„Heizwärme kommt aus: …“**, wenn
     „Einrichten“ das Feld einträgt (aus der Heizung oder aus der Unterfrage).
  - **Pfadleiste** mit den benannten Stationen (erledigte antippbar), unter jeder Wahl ein Satz Auswirkung, Erklärungen
    hinter **ⓘ**, jeder Knopf mit Grafik; **„Weiter: …“** nennt die nächste Station wie die Pfadleiste („Weiter: Mein
    Zuhause“). **Je gewählter Art ein Zähler,** bei Heizöl und Pellets mit Tank; „Am Schluss legen wir an“ nennt nur Arten
    ohne Zähler.
  - Gespeichert wird erst mit **„Einrichten“**. **„Später weitermachen“** merkt die Antworten auf diesem Gerät, beim
    nächsten Öffnen fragt der Assistent „Weitermachen bei Schritt n?“ mit dem Namen der Station; **„Abbrechen“**
    speichert nichts.
  - **Mitglieder** sehen **„Meine Einstellungen“**: nur Sprache und Stufe. Die Antworten der Einrichtung ändert nur die
    Verwaltung; die Verbrauchsarten ändert ein Mitglied wie die übrigen Angaben des Haushalts unter Einstellungen. Im
    neuen Haus nennt die App einem Mitglied keinen Weg der Verwaltung: Die Karte des Hauszustands zeigt nur „Wo bin
    ich?“, das Willkommen zeigt weder den Hauptknopf „Als Nächstes“ noch einen Beispielhaushalt, und der erste Punkt der
    Liste sagt, dass eine Person mit Verwalterrechten das Haus einrichtet.
- **Ein Zustand des Hauses, eine Regel:** neu, Beispiel, Einrichtung, eingerichtet oder wieder in Betrieb.
  Eingerichtet ist ein Haus, sobald der Assistent fertig ist oder Werte da sind; dann erscheint **nie mehr ein
  Assistent von selbst**. Weitere Zugänge (auch wenn eine zweite Person die App für Home Assistant öffnet) und
  Verbindungen machen ein leeres Haus nicht eingerichtet; nach „Ganz leer“ kommt der Assistent wie beim ersten Start.
  **„Neu einrichten“** ergänzt dort nur: Es schaltet keine Art mit Daten ab, und „Fertig“ nennt, was bleibt (Personen,
  Termine, Verbindungen); der Knopf heißt „Übernehmen“. Nimmt es eine Art dazu, bleibt das Haus eingerichtet, und die
  neue Art steht unter „Zu tun“.
- **Hauszustand oben** (Seitenleiste, am Handy die Kopfleiste): Bild, Ring und Text für **Neu**, **Beispiel**,
  **Einrichtung n von m**, **Eingerichtet** (mit dem Ring zur nächsten Stufe) und **Wieder in Betrieb n von m**. Tippen
  öffnet eine Karte mit dem Zustand in einem Satz, dem nächsten Schritt und **„Wo bin ich?“**. Er zählt nach jedem
  Speichern mit, die Karte „Erste Schritte“ zeigt dieselbe Zahl.
- **„Wieder in Betrieb“** nach dem Einspielen einer Sicherung (Verwalter, vor allen anderen Punkten): Zugänge neu
  vergeben, Token für Home Assistant und KI-Schlüssel neu (auf derselben Installation „prüfen“), Verbindungen prüfen. Die
  Vorschau „Sicherung einspielen?“ sagt vorher, was eine Sicherung bewusst nicht mitbringt.
  - **„Verbindungen prüfen“** nennt nur Verbindungen mit eigener Seite (Auslesen der Post, evcc, Benachrichtigungen).
    **Das Öffnen der Seite „Verbindungen“ oder einer Unterseite hakt den Punkt ab.** Ist keine davon eingerichtet, gibt
    es den Punkt nicht; der eigene Wetter-Ort allein löst ihn nicht aus. Ist nichts mehr offen, ist das Haus wieder
    „Eingerichtet“.
- **Liste „Erste Schritte“** nach Stufen: **Grundlagen** (Verbrauchsarten und Zähler, erster Stand je Art, Tank und
  erste Lieferung, zweiter Stand, Preis oder Vertrag), **Erfahren**, **Experte** und **Wege für deine Werte**.
  - Je Punkt geschafft, „Als Nächstes“, offen, „wartet“, „Kann noch nicht beginnen“ mit Grund oder optional; **ein
    Häkchen entsteht nur aus den Daten.** Oben eine Pfadleiste der Stufen; was die eigene Stufe noch nicht zeigt, das Haus
    aber braucht (etwa das Messkonzept bei PV), steht als *empfohlen* in der eigenen Gruppe („gehört zu Experte“).
  - **„Zweiter Stand“ wartet** nach dem ersten Stand, bis die nächste Ablesung fällig ist, nach derselben Regel wie
    „Ablesung fällig“ unter „Zu tun“ (mehr Tage seit dem Stand als „Warnung nach“, Vorgabe 45), und **zählt so lange für
    die Grundlagen:** Ein Haus mit ersten Ständen, Verträgen und Lieferungen ist schon am ersten Tag „Eingerichtet“, auch
    an den Tagen danach. Der Punkt sagt, ab welchem Tag „Zu tun“ daran erinnert, und bietet „Eigene Erinnerung anlegen“;
    ab diesem Tag ist er wieder offen. Ein erster Stand, dessen Ablesung schon fällig ist, wartet nicht.
  - **„Tank und erste Lieferung“ wartet,** solange der Tank noch keine Verbrauchsrate hat (etwa Start heute, Lieferung
    davor), nennt den Tag, ab dem ein Peilstand sie bringt, und zählt schon für die Grundlagen. Der Satz zur letzten
    Lieferung sagt, dass sie **nur nach dem Start des Tanks** zählt.
  - **Stufe eines neuen Hauses:** Solange die Einrichtung offen ist (erster Start, nach „Ganz leer“), das Haus noch
    keine Werte hat und niemand eine Stufe gewählt hat, gilt **„Einsteiger“**: „Du bist hier“ steht bei den Grundlagen,
    auch nach „Abbrechen“ und einem Zähler von Hand. Sonst bleibt die Vorgabe „Experte“, auch für eine Installation aus
    3.13 mit Daten, deren Assistent nur geschlossen wurde.
  - **Verbindungen** sind Punkte mit Voraussetzung statt Fragen im Assistenten: Personen und Zugänge, Benachrichtigungen
    an Home Assistant (Erfahren), evcc, Auslesen einrichten (Experte bzw. nach dem gewählten Weg).
  - Auf der Übersicht (ausblendbar je Gerät) und in der Hilfe; unten **„Neu einrichten“** und „Neu anfangen“. Ist die
    eigene Gruppe fertig, schlägt „Bereit für mehr?“ die nächste Stufe vor; gewechselt wird auf Klick.
- **Die nächste Aktion ist der eine hervorgehobene Knopf:** Im Assistenten, in den Dialogen des Einstiegs
  („Beispielhaushalt verlassen“, „Neu anfangen“, die Rückfrage „Beispielhaushalt ansehen?“, „Wieder in Betrieb“
  ausblenden), auf der Karte des Hauszustands und in der Liste „Erste Schritte“ ist je Schritt bzw. Dialog **genau ein
  Knopf hervorgehoben** (blau; ist die nächste Aktion eine Bestätigung, die löscht, rot). Beim Öffnen pulsiert er
  **einmal sanft** (etwa eine Sekunde), ein ausgeschalteter erst, wenn er angeht; nicht bei „Bewegung reduzieren“ und
  nicht in der Liste. In der Liste ist der Punkt „Als Nächstes“ dieser Knopf, im Willkommen der Übersicht der
  Hauptknopf; mit einem Entwurf im Assistenten ist es „Weitermachen“.
- **„Stand von der letzten Rechnung“** auf der Seite „Zählerstände“: An jedem Zähler ohne Stand steht freiwillig ein
  zweites Feld mit Stand und „Datum laut Rechnung“. Es wird mit dem ersten Stand gespeichert, und **es gibt sofort
  Verbrauch.** Das Datum muss vor dem neuen Stand liegen (Fehler am Feld), die Rückfragen sind dieselben wie zwischen zwei
  Ständen, „Rückgängig“ nimmt beide zurück, und ohne Verbindung schickt die App ihn mit dem ersten Stand nach. Dorthin führen
  „Erster Stand“ in der Liste, „Ablesung fällig“ und der Knopf der leeren Seite einer Verbrauchsart; der Assistent nimmt
  weiter keinen Stand auf.
- **Beispielhaushalt, den man wieder verlässt:** eine Wahl aus fünf (Assistent, leere Übersicht, Daten und Sicherung,
  Hilfe, Hauszustand „Anderen Beispielhaushalt“), vorher eine Sicherung. Die Rückfrage über eigenen Daten sagt, dass
  dein Stand mit „Zum Stand davor“ zurückkommt; ihre Knöpfe tragen Grafiken. Jeder Beispielhaushalt **heißt überall
  gleich** (Wahl, Leiste, Hauszustand, Verlassen); bei „Anderen Beispielhaushalt“ ist der geladene als **„geladen“**
  markiert und nicht vorgewählt. Solange er geladen ist, sagt eine Leiste auf jeder Seite **„Beispielhaushalt „…“ ·
  nicht deine Daten“**; ein Mitglied sieht dort auf dem Telefon Namen und „nicht deine Daten“ mit dem × daneben, wer ihn
  verlassen kann, sagt die Karte des Hauszustands.
  - **„Verlassen“** führt zum Stand davor oder in ein leeres Haus, **„Jetzt mein Haus einrichten“** folgt derselben
    Wahl: Mit „Zum Stand davor“ kommt das eigene Haus zurück (sind die Grundlagen offen, ergänzt danach der Assistent),
    leer geht es in den Assistenten (mit den Antworten von vorher bei „Daten“). Der Satz unter der Wahl sagt, wohin es
    danach geht, auch mit „Jetzt mein Haus einrichten“ (Assistent, Assistent zum Ergänzen oder Übersicht, je nach
    Zustand des Hauses davor).
  - Lag unter dem Beispiel **ein eigenes Haus mit Daten**, nennt „Leer anfangen“ es unter „Das geht“, mit der Sicherung,
    in der es weiter liegt („vor Beispielhaushalt“, Zeitpunkt, unter „Daten und Sicherung“). Die **Meldung danach** nennt
    die Sicherung mit Anlass und Zeitpunkt wie die Liste unter „Daten und Sicherung“, ohne Dateinamen, und führt mit einem
    Knopf dorthin; mit eigenem Haus die Sicherung, in der es liegt.
  - „Leer anfangen“ behält die eigenen Verbindungen (KI, evcc, Benachrichtigungen, Texterkennung). **Stände aus Home
    Assistant,** die ankommen, solange der Beispielhaushalt geladen ist, bewahrt die App auf und trägt sie bei „Zum Stand
    davor“ ins eigene Haus ein; die Leiste nennt, wie viele warten. Den Stand davor räumt die App nicht auf, solange der
    Beispielhaushalt geladen ist.
  - Die **öffentliche Demo** bietet **„Beispielhaushalt wählen“** und **„Passend zu meinem Zuhause“** und sagt am Ende,
    wie man installiert. Dort entsteht nichts, die Antworten wählen nur den Beispielhaushalt; deshalb fragt „Passend zu
    meinem Zuhause“ weder „Womit wird die Wärme erzeugt?“ noch nach dem Tank bei Heizöl und Holzpellets und sagt nicht
    „Am Schluss legen wir an“.
- **Prozesskarte „So richtest du ein“** (Hilfe, `#/help/map`): der Weg als Karte mit allen Stationen zum Aufklappen
  (Frage, Antworten mit ihrer Auswirkung, ⓘ), den Abzweigen, dem Hauszustand und drei Stufen zum eigenen Haus.
  **„Du bist hier“** markiert die Stelle aus dem Zustand des Hauses; „Wo bin ich?“ im Hauszustand öffnet sie. Eine
  Quelle (`public/js/lib/onboarding-map.js`) für Assistent, Hilfe, Handbuch ([So richtest du
  ein](docs/einstieg/so-richtest-du-ein.md), erzeugt) und Projektseite.
- **„Neu anfangen“** am Ende von Einstellungen → Daten und Sicherung: **„Ganz leer“** oder **„Zähler und Verträge
  behalten, Werte löschen“**, mit der Liste, was geht und was bleibt (bei „Ganz leer“ auch Temperaturen und
  Börsenpreise), einer Sicherung davor und dem Wort **NEU** zur Bestätigung (je Sprache eigenes Wort). Personen mit
  Zugang, Anmeldung, Sprache und Land bleiben; der Assistent danach zeigt „Auf neue Versionen hinweisen“ wie gespeichert.
  Im Beispielhaushalt gibt es nur „Ganz leer“, der Weg zum eigenen Haus ist „Verlassen“.
- **Ein Name für die Sicherung:** Assistent (Station „Sprache“), Karte **„Sicherung und Wiederherstellung“**, die Knöpfe „Sicherung
  herunterladen“ und „Sicherung einspielen …“, Vorschau und Meldungen sagen dasselbe (bis 3.13 „Backup &
  Wiederherstellung“, „Backup importieren …“), ebenso die Rückfrage „Beispielhaushalt ansehen?“ und die Meldung danach
  (bis 3.13 „Snapshot“); jede Sprache hat ein Wort und ein Verb dafür.
- **Messkonzept mit den Antworten aus „Womit?“:** Der Assistent „Messkonzept einrichten“ übernimmt Speicher und PV aus
  „Womit?“ und sagt das im ersten Schritt. Eine Wärmepumpe oder ein E-Auto daraus ist ein **Vorschlag** für ein Gerät mit
  eigenem Zähler und Tarif: Der erste Schritt fragt **„Ja, mit eigenem Tarif“** oder **„Nein, gehört zum Haushalt“**,
  vorher geht es nicht weiter, ungefragt entsteht nichts. Ändern geht dort wie immer, die Rollen vorhandener Zähler
  gehen vor.
- **„Zähler samt Daten löschen“** (nur die Verwaltung): Der Dialog zählt Stände, Lieferungen, Verträge, Zeiträume und
  Rechnungen und löscht sie mit dem Zähler, mit Sicherung davor. Verweist etwas anderes auf den Zähler (Abzugszähler oder
  eigener Abwasserzähler im Wasservertrag, Gruppe, Wärmepumpe, Kaskade der Einspeisung, Mietverhältnis), nennt der Dialog
  vorher jede Stelle mit ihrer Folge, und die Verweise gehen mit dem Zähler, auch beim Löschen ohne Daten. Mitglieder
  sehen, was am Zähler hängt, und löschen Zähler ohne Daten wie bisher. Ein Zähler mit Unterzählern erst, wenn sie gelöst
  sind.
- **Leere Seiten** (Zählerstände, Verbrauchsart, Verträge, Termine, Zu tun, Kennzahlen, Mietverhältnis) sagen, warum sie leer
  sind, mit einem nächsten Schritt und einem Link in die Hilfe.
- **Hilfe:** „Erste Schritte“ neu gefasst, dazu je Fall eine **Anleitung Schritt für Schritt** mit Ziel, Schritten und
  Ergebnis: ein leeres Haus mit Strom, Wasser und Pellets, zur Miete, Wärmepumpe und PV bis zum Messkonzept, Home
  Assistant, neu anfangen. Sie nennen Schritte und Knöpfe mit denselben Namen wie die App; der Wegweiser verlinkt dorthin.
- **KI:** `get_overview` nennt einen geladenen Beispielhaushalt. Offene Vorschläge verfallen nach „Neu anfangen“ →
  „Ganz leer“, beim Laden und Verlassen eines Beispielhaushalts und beim Löschen eines Zählers samt Daten. Ein Werkzeug
  zum Neu-Anfangen bekommt die KI bewusst nicht.

#### Umzug aus einer anderen App

- **Zähler und Stände aus einer Datei übernehmen,** für mehrere Zähler auf einmal, unter Einstellungen → Daten und
  Sicherung und im Einrichtungsassistenten. Nur Verwalter, auf jeder Stufe, nicht in der Demo.
  - **Verlauf aus Home Assistant:** der CSV-Download des Verlaufs, mit der Langzeitstatistik für ältere Tage (belegt ab
    Home Assistant 2024.2). Die App rechnet UTC in den Tag deiner Zeitzone um, lässt `unavailable` und `unknown` aus und
    fragt die Einheit je Zähler.
  - **Andere App oder Tabelle:** Spalten zuordnen, eine Zeile je Stand oder eine Spalte je Zähler.
  - **Vorschau vor dem Übernehmen:** Zahl der Stände, Zeitraum, was ersetzt wird und **Rückfragen wie beim Eintippen**,
    jede Zeile so, als wären die früheren schon gespeichert, auch für einen leeren Zähler und für lange Dateien. Zeilen
    mit Rückfrage nennt die Vorschau; „Übernehmen“ speichert sie, wie beim CSV-Import.
  - **Vorher eine Sicherung** (`pre-import-…`), der Umzug steht im Verlauf. Verträge entstehen keine.
  - Ein Stand an einem Tag, für den schon einer gespeichert ist, ersetzt ihn; seine Notiz bleibt. Derselbe Wert bleibt,
    wie er ist.
  - **Zeilen, die die App nicht übernimmt,** nennt die Vorschau mit Grund: ein Datum außerhalb 1900 bis 2100, ein
    Zeitstempel, den es im Kalender nicht gibt (30.02., 24:30; 24:00 ist das Ende des Tages), ein ungültiger Stand. Ein
    Zähler ohne gültige Zeile entsteht nicht.

#### Lange Verläufe

- **Ergebnisse über Anfragen:** Die App merkt sich die Monatswerte jedes Zählers zwischen zwei Anfragen, als JSON-Dateien
  im Ordner `cache/` des Datenverzeichnisses. Übersicht, Termine, Einordnung, Jahresbericht und Home Assistant rechnen sie
  nicht mehr jedes Mal neu. Bei zehn Jahren Tageswerten antwortet die Zusammenfassung der Übersicht mit gefülltem Cache
  rund 40 % schneller, bei zwanzig Jahren in rund der Hälfte der Zeit.
  - **Nie veraltet:** Ein Eintrag gilt nur, solange sich weder eine Datei des Datenverzeichnisses noch der Code geändert
    hat, und nur für dieselbe Sprache und denselben Tag. Jede Änderung in der App, eine eingespielte Sicherung und auch
    eine Datei, die von Hand ersetzt wird, machen alle Einträge ungültig. Nach einer Änderung merkt die App zwei Sekunden
    lang nichts.
  - **Darf jederzeit gelöscht werden** und gehört nicht in die Sicherung. Höchstens 256 MB.
  - **Abschalten** mit der Umgebungsvariable `ET_CACHE=off`.
- **Diagnose: Speicher je Anfrage.** Die System-Diagnose nennt die höchste Speicherspitze einer Anfrage der letzten
  sieben Tage gegen die Grenze von PHP (`memory_limit`), als eine Zeile ohne Warnung. Gemessen wird am Ende jeder
  Anfrage, auch wenn sie am Speicher scheitert.

#### Monatswerte nach dem Wetter (Bekannte Grenze v3.13.0)

- **Verbrauch zwischen zwei Ablesungen nach dem Wetter:** Liegen zwei Ablesungen in verschiedenen Monaten, verteilt die
  App den Verbrauch dazwischen nicht mehr gleichmäßig auf die Tage. **Gas, Fernwärme und Heizwärme** folgen den
  Gradtagen: die Grundlast gleich je Tag, die Heizung nach den Gradtagen des Tages zur Heizgrenze des Zählers, ähnlich
  dem Gradtagzahlverfahren der Versorger, nicht identisch. **PV** folgt der Einstrahlung (die Erzeugung mit dem Faktor
  der Jahreszeit). Strom, Wasser, Heizöl, Pellets und Verbrauch je Zeitraum bleiben gleichmäßig. An erfundenen
  Haushalten mit eigener Physik sank der Fehler je Monat beim Gas auf rund 40 %, bei der PV auf rund 25 % des bisherigen.
- **Kosten, Saldo und Abrechnungsjahr rechnen weiter nach Tagen.** Wo ein Monat nach dem Wetter verteilt ist, zeigt die
  Monatstabelle die Spalte **„Abgerechnet“** mit einer Legende.

#### Home Assistant und Posteingang

- **Automatische Updates in der App für Home Assistant:** Läuft der Energietracker als App in Home Assistant, steht unter
  Einstellungen → Anzeige und Erinnerungen statt „Auf neue Versionen hinweisen“ der Hinweis, auf der Info-Seite der App
  **„Automatische Updates“** einzuschalten, mit einem Link dorthin (ohne erkennbaren Namen der App der Weg Einstellungen
  → Apps → Energietracker). Die Einrichtung fragt dort nicht nach dem Hinweis auf neue Versionen, und die App fragt
  GitHub nicht; Home Assistant aktualisiert sie. Kein Zugriff auf die Schnittstelle des Supervisors. Die App ist nicht
  mehr als experimentell gekennzeichnet; die Anleitung nennt nach der Installation „In Seitenleiste anzeigen“ (ab Werk
  aus) und empfiehlt „Automatische Updates“. Schalter und Weg heißen in allen sieben Sprachen so, wie Home Assistant
  2026.12 sie zeigt.
- **App für Home Assistant nicht mehr experimentell, Integration 1.2.0:** README und Doku der App und der Integration
  sind neu: was sie können auf einen Blick, Bilder, Demo und die Empfehlung, „Automatische Updates“ und „In Seitenleiste
  anzeigen“ einzuschalten. Die **Integration 1.2.0** erscheint als eigenes Release:
  - ein Symbol je Verbrauchsart (Flamme für Gas, Fass für Heizöl …) statt eines Blitzes für jede kWh;
  - Gerätenamen ohne doppelte Verbrauchsart („Hauptzähler Gas“ statt „Gas Hauptzähler Gas“), **die Entitäts-IDs
    bleiben**;
  - eine Dashboard-Vorlage `examples/dashboard.yaml` nur mit eingebauten Karten;
  - `energietracker.zip` an jedem Release, damit der Marketplace die Downloads zeigt.
- **Hinweis, wenn ein Stand aus Home Assistant stehen bleibt** ([#69]): Fällt ein Sensor aus, schickt Home Assistant oft
  weiter den letzten Stand, und „Zählerstand ablesen“ meldet sich nie.
  - Kommt der letzte Stand eines Zählers aus Home Assistant und ist er seit **3 Tagen** unverändert, steht unter
    „Zu tun“ etwa „Wasser: Stand aus Home Assistant seit ‹Tag› unverändert (‹Zähler›)“. Gezählt wird ab der letzten
    Änderung, auch wenn gar kein Push mehr kommt.
  - Der Hinweis zählt im Sensor „Zu tun“ mit und kommt als Benachrichtigung, einmal je Lücke.
  - Steht der Zähler wirklich (Urlaub, Gas im Sommer), lässt er sich abhaken; er gilt dann für diese Lücke.
  - Einstellung „Home Assistant: Hinweis nach … Tagen ohne Änderung“, 0 schaltet ihn aus. Von Hand, per CSV, aus dem
    Posteingang oder von der KI eingetragene Stände prüft die App nicht.
- **Stehende Stände aus Home Assistant entfernen** ([#69]): Zählt der Zähler nach so einer Lücke wieder, trägt der erste
  neue Stand den Verbrauch der ganzen Lücke; über ein Monatsende landet er im späteren Monat.
  - Dann steht unter „Zu tun“ etwa „Wasser: Stand aus Home Assistant vom ‹Tag› bis ‹Tag› unverändert (‹Zähler›)“, auch
    im Sensor „Zu tun“ und als Benachrichtigung.
  - **Knopf „Stehende Stände entfernen“** am Hinweis und über der Liste der Ablesungen: erst die Liste der Stände (Tag und
    Stand), dann auf Klick löschen. Danach verteilt die App den Verbrauch über die ganze Lücke, bei Gas, Wärme und PV über
    ein Monatsende nach dem Wetter.
  - Gelöscht werden nur Stände aus Home Assistant nach dem Tag der letzten Änderung. Von Hand, per CSV, aus dem
    Posteingang oder von der KI eingetragene Stände löscht die App nie.
  - **Rückgängig im Verlauf** legt die Stände wieder an, solange an diesen Tagen kein anderer Stand steht.
  - Stand der Zähler wirklich, lässt sich der Hinweis abhaken. Ist „Stand steht“ für die Lücke schon abgehakt, kommt er
    gar nicht. Dieselbe Einstellung wie „Stand steht“ (0 schaltet beide aus); unter „Zu tun“ bis 120 Tage nach dem Tag,
    an dem der Zähler wieder zählte.
- **Benachrichtigungen: „Neue Adresse übernehmen“:** Leitet Home Assistant die eingetragene
  Adresse um, trägt der Knopf am Ergebnis das Ziel ein und startet den Test noch einmal. Der Energietracker folgt einer
  Umleitung weiter nie selbst.
- **Posteingang: Hinweis, wenn die App im überwachten Ordner nicht schreiben darf,** mit dem Ordner und dem Weg zur
  Lösung.

#### Wetterabruf

- **Rückzug, wenn Open-Meteo zu viele Anfragen meldet** (HTTP 429): Der Wetterabgleich wartet bis zu der Zeit, die
  Open-Meteo nennt (höchstens 24 Stunden), sonst bis zur nächsten vollen Stunde. Bis dahin fragt die App nicht, auch
  nicht auf „Open-Meteo synchronisieren“. Der Knopf zeigt „Nächster Versuch um …“, in der Zeitzone der Installation,
  ebenso die Zeile „Wetter“ unter Verbindungen.
- **Archiv in Jahresstücken:** Der Abgleich fragt nur die Tage, die Werte brauchen, je Kalenderjahr ein Stück und
  höchstens 20 je Abgleich. Nach einem Fehler macht er beim nächsten Stück weiter, statt alles neu zu holen. Fehlt einem
  gespeicherten Klimanormal nur die Einstrahlung, kommt sie ebenso in Jahresstücken über mehrere Abgleiche. Das Ergebnis
  ist dasselbe wie am Stück.
- **Wetterabruf fest abschalten** (Umgebungsvariable `ET_WEATHER`): `off`, `0`, `false` oder `no` (wie bei `ET_MCP`)
  sperren jeden Abruf bei Open-Meteo: Archiv, Vorhersage, Klimanormal und Ortssuche. Der Abgleich antwortet ohne Fehler
  und schreibt nichts, „Open-Meteo synchronisieren“ zeigt einen neutralen Hinweis. Gedacht für Tests und für Betreiber,
  die keinen Abruf nach außen wollen. Ohne die Variable läuft alles wie bisher.
- **Klimanormal in den Beispieldaten:** Leipzig, 1996 bis 2025, mit Einstrahlung (Quelle Open-Meteo, CC BY 4.0, Nachweis
  in `CREDITS.md`). „Mit Beispieldaten ausprobieren“ und die öffentliche Demo rechnen damit, ohne einen Abruf.

#### Tage ohne Preis

- **Teilmonat ohne Preis:** Fehlt der Arbeitspreis nur an einem Teil der Tage eines Monats (etwa ein Preis ab dem 15.),
  nennt die App die Kosten der Tage mit Preis samt Grundpreis und **„Preis fehlt für n Tage“**: in der Monatstabelle, an
  der Kachel „Kosten“, in der Übersicht und im Jahresbericht. Summen zählen Teilmonate mit.
- **Vorläufiger Saldo:** Liegen im Saldo eines Vertrags Tage ohne Arbeitspreis, zeigt die Saldo-Karte den Betrag als
  vorläufigen Saldo ohne „Nachzahlung“ oder „Guthaben“, daneben „Preis fehlt für n Tage“ und einen Satz, warum. Ebenso
  die Kachel „Abschläge“; die Kachel „Kosten“ im Abrechnungsjahr nennt die Tage.

#### Zählergruppen und Zeiträume

- **Gruppe mit fehlendem Mitglied heißt „unvollständig“** (Bekannte Grenze v3.13.0): Fehlen einem Monat einer
  Zählergruppe die Werte eines Mitglieds (etwa weil NT früher zuletzt abgelesen ist als HT oder ein Zählertausch ohne
  Endstand eingetragen ist), zeigt der Verlauf der Prognose „unvollständig, ohne NT“, ebenso die Monatstabelle der Gruppe
  und die KI. Ein Mitglied zählt ab seinem ersten eigenen Monat, außer Betrieb nur bis zu seinem letzten. Keine Zahl
  ändert sich.
- **Hinweis der Gruppenprognose** (Bekannte Grenze v3.13.0): Hat ein Mitglied noch keine sechs Monate mit Werten, sagt
  die Prognose der Gruppe, dass sie mit Monaten ohne dieses Mitglied rechnet und zu niedrig liegen kann.
- **Zählergruppen auf der Seite der Verbrauchsart:** Die Zähler-Auswahl führt jede Gruppe als „Gruppe: …“ vor ihrem ersten
  Zähler. Gewählt zeigt sie die Monatstabelle der Gruppe (Summe ihrer Zähler) mit „unvollständig, ohne …“; Ablesungen,
  Verträge und Saldo bleiben bei den Zählern. Die Adresse trägt die Gruppe (`?meter=…`).
- **Saldo-Karte nennt geschätzte Lücken:** Fehlt bei einem Zähler mit Verbrauch je Zeitraum ein Zeitraum zwischen zwei
  anderen, sagt die Karte in einem eigenen Satz, wie viel davon geschätzt ist und für welche Tage (erfundenes Beispiel:
  „Darin geschätzt: 33,00 € für 01.04. bis 30.04., für diese Tage fehlt ein Zeitraum.“). Die Zeile „Seit …“ zählt nur die
  Tage nach dem letzten Zeitraum.

#### API und Daten (additiv)

- **Endpunkte:** `POST /api/household/import-csv[?dry_run=1]` (nur Verwalter, auch der Trockenlauf),
  `GET /api/utility/{u}/meters/{id}/standing-readings`, `POST …/standing-readings/remove`,
  `GET /api/temperatures/sync-status`, `POST`/`DELETE /api/backup/followup` (Einstieg); jetzt 220 Routen.
- **Home Assistant:** `GET /api/auth/token` nennt dazu `last_read_at` und `connected` (Token oder in den letzten 7 Tagen
  gelesen); neue Datei `data/ha_read.json` (nur der Zeitpunkt, nicht in der Sicherung).
- **Einstieg** ([#94], nur Verwalter): `POST /api/household/setup` (`utilities`, `tanks`: je gewählter Art ohne Zähler
  einer, Heizöl und Pellets mit Tank, freiwillig `tanks.<art>.earlier` mit `date` und `stock` für den Bestand an einem
  früheren Tag; freiwillig `plug_in` für ein Balkonkraftwerk: der neue Zähler der PV-Erzeugung bekommt den Haken, nur
  mit gewählter PV-Erzeugung, sonst `errors.household.plugInNotChosen`), `POST /api/household/reset` (`mode` `empty` oder `keep_structure`, `confirm` mit
  dem Wort der Sprache, Snapshot `pre-reset-`), `GET /api/utility/{u}/meters/{id}/dependents` und
  `DELETE …/meters/{id}?with_data=1` (Snapshot `pre-delete-`), `POST /api/demo/leave` (`to` `before` oder `empty`).
  Einstellungen `demo_household` (Markierung mit Persona, Zeitpunkt und Snapshot davor), `setup_way` und
  `setup_equipment` (Wärmepumpe, Speicher, E-Auto, PV aus „Mein Zuhause“), `setup_source` (einmalig: `none`, `move`,
  `docs`; getrennt vom laufenden `setup_way`: `hand`, `homeassistant`, `docs`, `later`) und der Merker
  `restore_followup` („Wieder in Betrieb“, lesend; `POST /api/backup/followup` mit `done`, `DELETE` nimmt ihn weg, nur
  Verwalter); `GET /api/settings` dazu mit `household_state` (`state` `new`, `demo`, `setup`, `ready` oder
  `restored`, `basics_done`, `basics_total`, für Verwalter `set_up` und `connections`) und `default_keys`
  (Auswahlen ohne gespeicherte Wahl, heute `active_utilities`);
  `GET /api/demo/status` mit `household` (darin `before`, `backup` und `own_house`: Zustand und Daten vor dem
  Beispielhaushalt, die Sicherung davor, ob darunter ein eigenes Haus liegt), `demo_household.before` in
  `GET /api/settings`, `POST /api/demo/leave` mit `backup` (bei `empty` dazu `own_house`); Snapshot-Anlässe `reset` und
  `delete`, der Beispielhaushalt sichert unter
  `demo` (`pre-demo-`); `get_overview` der KI mit `demo_household`. Dazu `references` in `…/dependents`,
  `household_state.held`, `held` in Status und Verlassen des Beispielhaushalts, am Ingest `202` mit `status: held`
  (solange ein Beispielhaushalt geladen ist), `409 errors.household.sampleKeep` und `409 errors.ingest.heldFull`; Topf
  `ingest_held` in der Sicherung; `GET /api/settings` mit `suggested_keys` (vorgeschlagen, solange nicht gespeichert:
  `update_check`, `gebaeudetyp`) und `ui_level` `beginner`, solange die Einrichtung offen und keine Stufe gespeichert ist;
  `400 errors.household.tankAboveCapacity` (`detail.above_capacity`) und `400 errors.meter.initialStockAboveCapacity`.
  `household_state.today` nennt den Tag, mit dem Liste und Hauszustand zählen (Zeitzone der Installation).
- **Stand von der letzten Rechnung:** `POST /api/utility/{u}/readings` nimmt freiwillig `previous {date, counter}`, einen
  früheren Stand desselben Zählers, und speichert beide in einem Schritt; die Antwort trägt ihn unter `previous`. Liegt
  das Datum nicht vor dem neuen Stand, `400 errors.reading.previousNotEarlier`, ohne Datum oder Stand
  `400 errors.reading.previousInvalid`.
- **Sicherung einspielen:** Der Bericht von `POST /api/backup/import` (auch `?dry_run=1`) und vom Einspielen eines
  Snapshots trägt `unlinked` (Verbrauchsart → Topf → Anzahl der Einträge ohne Zähler oder Gruppe) und `outdated` (Topf →
  Anzahl der Werte nach älteren Regeln), ohne solche Einträge je `{}`. `reference:<feld>` und Werte, die der Bestand
  (`data_issues`) meldet, stehen dort nicht mehr unter den Problemen.
- **Zusammenfassung:** `GET /api/summary` antwortet mit `Cache-Control: private, no-cache` und einem `ETag` aus dem Stand
  der Daten, ohne Änderung mit `304` (Körper unverändert).
- **Umgebung und Einstellungen:** `ET_CACHE=off`, `ET_WEATHER` (`off`, `0`, `false`, `no`), Einstellung
  `alert_days_unchanged_ingest` (Vorgabe 3, 0 = aus). Ordner `cache/` im Datenverzeichnis, nicht in der Sicherung.
- **Home Assistant, Termine, Verlauf:** Arten `reading_stale`, `reading_catchup` und `advance_plan_end` (Agenda, Kalender,
  Benachrichtigungen); `/api/summary` und `get_overview` je Zähler `last_change_date`, `days_since_change`;
  Snapshot-Anlass `import`, Verlaufsart `household_import`.
- **Wetter:** Fehlercode `rate_limited`, im Abgleich `rate_limited` und `retry_at`, `{"skipped": true, "reason": …}` mit
  `rate_limited`, `after_error` oder `weather_off`; `climate_normal.status` `in_progress`; `GET /api/geocode` antwortet
  bei `ET_WEATHER=off` mit `403` und `errors.weather.off`.
- **Monatswerte und Auswertung:** `distributed_by` (`heat`, `sun`) und `billed_kwh` an verteilten Monatszeilen,
  `feed_in_billed_kwh` in `GET /api/pv-summary`; `members_missing` an Monatszeilen einer Gruppe; in der Prognose
  `warnings[]` mit `member_no_forecast`; in der Auswertung `baseline.limits[]` mit `regression_before`.
- **Verträge und Abschläge:** Vertragsstatus `advance_plan_end`, `advance_assumed_from`, `current_advance_dates_per_year`
  und `estimated_gaps` (`{from, until, days, energy_cost}`); Vertragsliste `values_on.advance_plan_end`,
  `.advance_assumed_from`, `.advance_dates_per_year`; Monatszeilen und Werkstatt `advance_dates[].assumed`, Werkstatt
  `billing.advance_dates_per_year` und `advance.dates_per_year`; Jahresbericht `estimated_cost`, `estimated_meters`,
  `basic_supply` an der Vertragszeile, `notice_basis` und `renewed` an `agenda.timelines[].explainer`.
- **Tage ohne Preis:** `price_missing_days` an Monatszeilen, Summe der Art, Gruppen, Vertragsstatus (dazu
  `settle_price_missing_days` über eine Abrechnung mehrerer Verträge), Abrechnungsjahr samt Monaten, `/api/summary`
  (`contract`, `forecast_12m`), Prognose (`forecast[]`), Werkstatt (`billing`) und Jahresbericht (`money.balances[]`).
  `settle_gaps` nennt die Lücken aller Verträge einer Abrechnung (Form wie `estimated_gaps`); heute erscheint das Feld
  nicht, weil Zähler mit Verbrauch je Zeitraum kein Abrechnungsjahr haben.
- **KI (MCP):** `price_missing_days` am Stand eines Vertrags, an Abrechnungsjahren, in `get_forecast` und `get_overview`;
  `status.estimated_gaps` und `status.settle_gaps` als geschätzte Beträge; `members_missing` an Monat, Jahr und Summe von
  `get_consumption`; `get_contracts` mit `prices.advance_dates_per_year` bei Terminen ohne Rhythmus; `payouts_open` und
  `payouts_open_at_settle` tragen `meaning` und `text` wie jeder Saldo.
- **Diagnose und Bestand:** `GET /api/diagnostics` mit `memory_peak`; `data_issues` mit dem Topf `temperatures` (ein Fund
  je Tag), der Art `tank_capacity` und der Wirkung `notice` (ein Hinweis, der Wert bleibt, auch eine Sicherung davon spielt
  sich ein); `GET /api/inbox` mit `folder.writable`, `POST /api/inbox/folder` mit `blocked: "not_writable"`;
  `detail.changed` an `409 errors.activity.undoChanged`.
- **Funktionsliste „Was Energietracker kann“:** Eine Tabelle nennt jede Funktion der App in den Gruppen des Menüs und
  sagt je Zeile, was davon ein **KI-Assistent** (liest, schlägt vor, noch nicht, bleibt in der App), **Home Assistant**
  und **weitere Anbindungen** können.
  - **In der Hilfe** (`#/help/functions`): Suche oben, Filter, Summen und Gruppen zum Aufklappen; jedes Zeichen lässt
    sich antippen und sagt dann, was genau geht.
  - **Im Handbuch** (`docs/referenz/funktionsliste.md`, deutsch und englisch) und **auf der Projektseite**.
  - **Eine Quelle:** `docs/referenz/funktionen.json`; `node tools/build-funktionen.mjs --check` hält die drei Ausgaben
    aktuell. Ein Test hält die Liste gegen den Code: Jedes Werkzeug der KI kommt vor, jeder Beleg existiert, jede
    Ansicht ist genannt.

### Changed

#### Zahlen, die sich ändern (Beispiele alt → neu, erfundene Haushalte)

- ⚠ **Abrechnungsjahre mit einer Analyse-Zäsur:** Die Jahre vor der Zäsur kommen dazu, das Jahr der Zäsur beginnt am
  Stichtag. Beispieldaten: Schaufenster Gas 2023 (−574,34 €) und 2024 (−340,12 €) statt nur 01.08.–31.12.2024
  (−137,32 €), Eigenheim klassisch Gas Juni 2023 und 2023/24.
- **Gruppen, deren später abgelesenes Mitglied mehr gemessen hat, als die Schätzung annahm:** Kosten bis heute, Saldo und
  Erwartung höher (Beispieldaten unverändert). Grundversorgung mit nahem eingetragenem Ende: früherer Wechseltag.
  Zeitreihen-Import: Werte an einem Tag, den es nicht gibt, entfallen, statt an einem anderen Tag zu landen.
- ⚠ **Monatswerte nach dem Wetter:** Gas, Fernwärme, Heizwärme, PV-Erzeugung und Einspeisung, wenn zwischen zwei
  Ablesungen eine Monatsgrenze liegt: Tabelle, Diagramme, Auswertung, PV-Übersicht (Eigenverbrauch, Autarkie,
  Ersparnis), CSV der Monate, Jahresbericht (Monate und Jahressummen) und Werkstatt (Modell „Vorjahr“, PV-Monate).
  Erwartung, Bereinigung und Streuung der Auswertung folgen den neuen Monatswerten. **Unverändert** bleiben Kosten,
  Abschläge und Saldo je Monat, die Saldo-Karte samt Schätzung und Abschlagsvorschlag, das Abrechnungsjahr, die Prognose
  und der Vorschlag zur Heizgrenze. Wer am Monatsersten oder täglich abliest, sieht keine Änderung.
- ⚠ **Saldo, erwarteter Saldo und Abschlagsvorschlag von Zählern mit Verbrauch je Zeitraum und Vertrag** (nur sie):
  Fernwärme, Januar bis Oktober 3.040 kWh, 10 ct/kWh, 30 € Abschlag, am 20.11.: Saldo −7,00 € statt 297,00 €, erwartet
  5,00 € (ausgeglichen) statt 309,00 € Nachzahlung. Die Karte nennt jetzt auch „gemessen bis“ und den Saldo an diesem
  Tag. Eine Lücke zwischen zwei Zeiträumen zählt als geschätzt mit (Satz auf der Karte, unter „Added“), ein Vertrag, der
  vor dem ersten Zeitraum beginnt, ab dem ersten Zeitraum. Zähler mit Ständen und das Abrechnungsjahr bleiben gleich.
- ⚠ **Saldo beendeter Verträge ohne gebuchte Schlussrechnung,** sobald ihr Abrechnungsjahr vorbei ist, beim Wechsel zu
  einem anderen Versorger ab dem Tag nach dem Ende: Kosten, Abschläge, Menge und Saldo zählen nur noch dieses Jahr.
  Vertrag 01.01.2025 bis 30.11.2026, 150 kWh im Monat, 30 ct, 10 € Grundpreis, 50 € Abschlag: **115,00 € → 55,00 €**
  Nachzahlung, wie am letzten Vertragstag erwartet.
  - **Sonderzahlungen solcher Verträge** zählen wie im laufenden Abrechnungsjahr: zusätzliche Abschlagszahlungen bis zum
    Vertragsende ja; Rück- und Nachzahlungen nicht, sie gleichen eine frühere Abrechnung aus; Zahlungen nach dem Ende
    nicht. Eine bezahlte Schlussrechnung gleichst du über „Rechnung prüfen“ › „Als Sonderzahlung buchen“ aus.
- ⚠ **Zäsur im laufenden Jahr:** Saldo, Erwartung und Vorschlag von Verträgen mit einer Zäsur im laufenden Abrechnungsjahr
  zählen ab dem Beginn der Periode. 150 kWh im Monat, Zäsur 01.05.: am 15.07. Saldo −14,82 € → 5,18 €, erwartet
  41,55 € → 61,55 €, Vorschlag 58 € → 62 €.
- ⚠ **Abrechnungsjahr mit einer Rechnung, die vor der ersten Ablesung beginnt, und Summe der Art mit einem später
  abgelesenen Zähler:** Abschläge und Saldo der Periode und ihrer Monate, auch im Anhang „Abrechnungsjahre“ des
  Jahresberichts und im CSV-Export. Rechnung 2025, erste Ablesung 01.03., 50 € im Monat: Abschläge **350 € → 450 €**,
  Saldo der Periode **−50 € → −150 €**. Zweiter Zähler ab März abgelesen, Vertrag ab Januar mit 25 € Abschlag: Abschläge
  der Art **850 € → 900 €**.
- ⚠ **Kurze Abschlagspläne,** auch bestehende: Erwarteter Saldo, offene Abschläge, Prognose, Vorschlag und laufend
  angemessener Abschlag zählen die angenommenen Raten. Einzug im Mai, 118 € an sieben Terminen bis 15.11., Abrechnung zum
  31.12.: erwarteter Saldo −104,52 € → −222,52 €, laufend angemessener Abschlag 161 € → 94 €.
- ⚠ **„Rechnung prüfen“** mit einem Zeitraum vor der ersten oder nach der letzten Ablesung: „Abschläge“ steigen, bei 50 €
  im Monat und erster Ablesung im April von 450 € auf 600 €.
- **Feste Termine ohne gleichen Abstand:** Die Werkstatt verschiebt den laufenden Abschlag stärker, bei 10 % Sparen
  180 € → 168 € je Termin.
- ⚠ **Verträge mit genannten Terminen und einer Sonderzahlung „mit Auswirkung“,** ab dem Jahr nach der Sonderzahlung, bei
  einem Stichtag nach dem letzten Termin schon ab dem Stichtag: Raten, Saldo, erwarteter Saldo, offene Abschläge,
  Vorschlag, laufend angemessener Abschlag, Prognose, Werkstatt, Abrechnungsjahr, „Rechnung prüfen“ (Monate ohne
  Ablesung) und die Prüfung „Abschlag zu hoch“. Elf Termine vom 15.02. bis 15.12., 40 € Kosten im Monat, neuer Abschlag
  95 € ab Juli; am 01.03. des Folgejahres bezahlt 0 € → 95 €, offene Abschläge 570 € → 950 €, erwarteter Saldo
  −90 € → −565 €, Vorschlag 80 € → 39 €.
- ⚠ **Grundversorgung (Strom, Gas):** Wechseltag und frühestes Ende. Wer am 20.11.2026 kündigt, wechselt am 05.12.2026,
  bisher am 01.01.2027 (Vertragsende 31.12.2026) bzw. ohne Termin (ohne Frist). Es gibt keinen Kündigungsstichtag mehr:
  „Kündigen bis …“ entfällt in „Zu tun“, im Kalender und in Home Assistant, eine Frist gilt nicht mehr als verpasst. Ist
  ein Vertragsende eingetragen, erinnert die App daran.
- **„Abschlag deutlich zu hoch“** kann bei kurzen Plänen jetzt erscheinen: Bei fünf Raten nach einem Einzug vergleicht die
  Prüfung eine Rate mit einem Zwölftel der Jahreskosten statt mit einem Fünftel.
- ⚠ **Saldo der Einspeisung** in Haushalten, deren Speicher nach der PV kam, bis rund ein Jahr nach dem Einbau: niedriger,
  näher an der Prognose. Speicher ab 01.04.2024, Stand 15.08.2024: „Erwartet bei Abrechnung“ 250,60 € → 222,05 € (wahr
  218,50 €). Beispielhaushalte und Demo unverändert.
- **Erwartete Kosten der nächsten zwölf Monate** (Jahresbericht) in Haushalten mit einem Subzähler mit eigenem Vertrag und
  weniger als sechs Monaten: um das Geld dieses Subzählers höher. Haus 10 kWh, Werkstatt 3 kWh am Tag seit vier Monaten
  zu 25 ct und 5 € im Monat: 886,50 € → 1.220,25 €.
- ⚠ **Teilmonate ohne Preis:** Kosten der Tage mit Preis statt „Preis fehlt“ an Monat, Jahr, Summe, Jahresbericht und KI;
  Prognosemonate mit Preis ab Monatsmitte nennen Kosten, und die erwarteten Kosten im Jahresbericht zählen sie mit.
  Saldo-Karte, Abrechnungsjahr, Übersicht, Vertragsübersicht und Jahresbericht nennen statt „Preis fehlt“ einen
  vorläufigen Betrag mit „Preis fehlt für n Tage“, ohne Urteil. Im Jahresbericht additiv `price_missing_days` an
  `money.balances[]`, dort `advance_text`, `uncertain`, `band` und `explainer` `null`.
- **Home Assistant:** Nur mit Ständen über `/api/ingest` mit Zeitstempel ändern sich die Viertelstunden nach einem
  Rückgang am selben Tag oder nach einem Zählertausch mit höherem Start (Testfall 1.000, 990, 1.001 kWh: 11 → 1 kWh).
  Bleibt der letzte Stand eines Tags ein Verdacht, zählt er erst nach der Bestätigung oder dem nächsten Push; bis dahin
  verteilt sich der Verbrauch über die Tage bis zum nächsten gültigen Stand. „Zu tun“ und der Sensor „Zu tun“ zählen je
  stehendem Stand und je Lücke der letzten 120 Tage einen Eintrag mehr.
- **Stehende Stände entfernen, erst nach dem Klick:** die Monate der Lücke. Im erfundenen Testhaushalt (Unterzähler
  Wasser, Lücke vom 26.09. bis 04.10.): September 0,9 → 1,0 m³, Oktober 1,1 → 1,0 m³; 5 der 8 Tage zählen jetzt zum
  September.
- **Temperaturen und Einstellungen als Text** (nur Haushalte mit solchen Werten aus einer älteren Version oder einer
  Sicherung): Ein Tag wie „warm“ zählt nicht mehr als 0 °C (im unordentlichen Testhaushalt Januar 381,9 statt 396,9
  Heizgradtage, ändert Bereinigung und Prognose), „12,5“ rechnet als 12,5 statt 12, eine Heizgrenze „15,5“ als 15,5
  statt 15. Die Beispielhaushalte rechnen unverändert.
- `data_issues.count` in `/api/health` kann steigen: Es zählt jeden gemeldeten Wert, und ein Tank ganz ohne Größe ist
  jetzt ein Fund.
- **Wirkung in der Diagnose** (`data_issues[].effect`): Ein Eintrag, der nur auf einen fehlenden Zähler, Elternzähler
  oder eine fehlende Gruppe verweist, hat `notice` statt `kept` („nur ein Hinweis, auch eine Sicherung davon lässt sich
  einspielen“). Der Text der Wirkung `kept` heißt nur noch „bleibt, wie gespeichert“, ohne „ein Backup davon lässt sich
  erst nach dem Korrigieren einspielen“.
- ⚠ **CO₂ am Wärmemengenzähler einer Wärmepumpe** (Rolle „Wärmemenge der Wärmepumpe“): 0, auch wenn „Heizwärme kommt
  aus“ einen Energieträger nennt; es steckt im Strom der Wärmepumpe. Ein Monat mit 228,4 kWh Wärme und „Strom“
  (379 g/kWh): 86,6 kg → 0 kg. Summen, Strom und alle übrigen Zähler der Beispielhaushalte unverändert.
- **Kachel Heizwärme der Übersicht,** wenn nur der Wärmemengenzähler einer Wärmepumpe misst (Beispielhaushalt
  „Eigenheim mit Wärmepumpe und PV“): „Wärme gemessen“ mit den letzten zwölf Monaten dieses Zählers statt „0 kWh, kein
  Vertrag hinterlegt“; die Summe der Heizwärme bleibt leer.
- **„Heizwärme kommt aus“ nach „Einrichten“:** Die Heizwärme rechnet CO₂ mit dem Energieträger der Antwort, solange die
  Einstellung vorher leer war (bisher 0). Zur Miete, 500 kWh Heizwärme im Januar, Antwort Gas (182 g/kWh): 0 → 91,0 kg.
  Mit „Strom“ zählt der einzige Hauptzähler Strom als Heizstrom, wie bei einer Angabe von Hand.
- **KI-Schnittstelle:** `basis`, `parts` und `measured_share` an Zeiträumen, die mitten in einem Monat beginnen oder
  enden, an Summen der Art und an früheren Verträgen.
- **Beispieldaten** (nur dort, eigene Daten nicht): Bereinigt wird gegen das echte Klimanormal statt gegen die
  Temperaturhistorie der Beispieldaten, deren erfundene Temperaturen kälter sind als das Leipziger Normal. **Bereinigte
  Heizung und Heizprognosen sinken um 4 bis 15 %**, die Bänder der Prognose werden breiter. In den zwei Eigenheimen kommt
  die eigene Physik dazu (unter „Beispieldaten“):
  - „Eigenheim mit Gasheizung“ (geladen und gerechnet am 08.12.2026, ohne Wetterabruf): Gasprognose 19.568 → 17.702 kWh
    im Jahr; der erwartete Saldo zur Abrechnung am 13.10.2027 wird von einer **Nachzahlung** (+17 €) zum **Guthaben**
    (−116 €), Vorschlag Abschlag 167 → 148 € (laufender Abschlag 165 → 160 €). Der erfundene Vergleichswert der Heizung
    sinkt von 132 auf 119 kWh/m²: Die Heizung 2025 bleibt gelb (bereinigt 139,4 → 124,6 kWh/m², +5,6 → +4,7 %), 2024
    wird rot (144,6 → 149,7 kWh/m², +9,5 → +25,8 %). Die Zahlen hängen am Tag des Ladens, am meisten Saldo und Vorschlag
    (geladen am 15.12.2026: −106 €, 149 €).
  - „Eigenheim mit Wärmepumpe und PV“: Wärmepumpe 3.896 → 3.470 kWh Strom im Jahr 2025, Jahresarbeitszahl 3,3 → 3,2;
    Hebel der Flexibilität 86 → 75 € mit dem Vertrag, wie er ist, 248 → 237 € mit dynamischem Tarif. PV, Speicher und
    Wallbox unverändert.
- **Keine Zahl ändert sich** durch den Umzug, das Merken von Ergebnissen, den geringeren Speicher, den Wetterabruf in
  Jahresstücken, den Ordner in `/share`, die Barrierefreiheit und die Meldungen zu langer Texte. Anders sind beim
  Wetterabruf nur Zahl und Zeitpunkt der Abrufe bei Open-Meteo.

#### Abschläge und Verträge

- **Abschläge nach dem letzten Termin** (Bekannte Grenze v3.13.0): Decken die Termine eines Abschlagsplans kein ganzes
  Jahr, etwa der erste Plan nach einem Einzug, geht es nach dem letzten Termin im Takt des Plans weiter. Diese Raten sind
  als **„angenommen“** markiert.
  - Am Vertrag, an der Saldo-Karte und in „Zu tun“ steht „Abschlagsplan endet am …: Trag den neuen Plan aus der Rechnung
    ein.“
  - Jahrespläne bleiben wie bisher (zehn bis zwölf monatliche, fünf zweimonatliche oder vier vierteljährliche Termine).
  - Bis 3.13 wiederholte die App die Termine jährlich, nach einem Einzug fehlten so Raten bis zum nächsten Jahr.

#### Tage ohne Preis

- **„Preis fehlt“ ohne Betrag** (`price_missing: true`) gilt nur noch für Monate, in denen der Arbeitspreis an allen
  Tagen mit Verbrauch fehlt. Summen zählen Teilmonate mit. Vertragsstatus und Abrechnungsjahr nennen sonst einen Saldo,
  vorläufig und ohne Urteil.
- **Kein Urteil, solange im Zeitraum Tage ohne Arbeitspreis liegen:** keine Ampel „Abrechnung“ und kein Kostenvergleich
  gegen das Vorjahr im Jahresbericht, kein Hinweis „Abschlag zu hoch“, kein Abschlagsvorschlag und keine Spanne in Worten
  auf der Saldo-Karte, kein Trendpfeil der Kosten in der Übersicht (zwölf Monate und Abrechnungsjahr), kein `verdict` in
  der KI und kein `advance_vs_cost`. Der Betrag bleibt.
- **Ebenso Übersicht („Bekomme ich Geld zurück?“), „Wohin geht mein Geld?“, Vertragsübersicht und Jahresbericht:** Sie nennen den Betrag vorläufig
  mit „Preis fehlt für n Tage“, ohne „zurück“, „Guthaben“ oder „Nachzahlung“, ohne Farbe und Spanne. Der Jahresbericht
  gibt dann keinen Rat zum Abschlag, auch keine Aufgabe „Abschlag anpassen“ und keinen Hinweis dazu, und lässt „Wohin
  geht mein Geld?“ weg; im Anhang „Abrechnungsjahre“ steht zu jedem Abrechnungsjahr mit solchen Tagen ein Satz. Die
  Übersicht führt zum Vertrag, um den Preis einzutragen. Ebenso der Kasten „Saldo zur Abrechnung …, wie die Saldo-Karte“
  der Prognose (vorläufig, mit den Tagen, ohne Farbe) und im PDF des Jahresberichts der Verlauf des Saldos (grau statt rot
  und grün).
- **Prognosemonate prüfen den Preis nach Tagen:** Ein Preis ab einem Tag mitten im Monat macht ihn zum Teilmonat mit
  Betrag und `price_missing_days` statt „Preis fehlt“. Die Tage ohne Preis rechnet die Prognose wie bisher zum letzten
  bekannten Arbeitspreis.

#### Eingaben und Meldungen

- ⚠ **Zu lange Texte melden sich überall gleich** (Bekannte Grenze v3.13.0): Eine Notiz im Verlauf über 500 Zeichen
  (ändern oder beim Erledigen) und „Zuständig“ an einem Termin über 60 Zeichen antworten jetzt wie jedes Textfeld mit
  `400 errors.common.tooLong` und `detail {field, max, length}`, bisher mit `errors.activity.noteInvalid` bzw.
  `errors.reminder.assigneeInvalid` ohne diese Angaben. Die Grenzen bleiben.
  - **Die Meldung nennt das Feld mit seiner Bezeichnung aus dem Formular,** in der Sprache der Anfrage („„Notiz“ ist zu
    lang: 501 Zeichen, erlaubt sind höchstens 500.“); ein Feld ohne Bezeichnung ohne Namen. Code, Status und
    `detail.field` bleiben.
  - `errors.activity.noteInvalid` („Die Notiz muss ein Text sein.“) und `errors.reminder.assigneeInvalid` („„Zuständig“
    muss ein Text in einer Zeile sein, ohne Steuerzeichen.“) bleiben für Werte, die kein Text sind, und für Steuerzeichen,
    und nennen jetzt diesen Anlass statt einer Länge.
- ⚠ **Ein kleinerer Stand am selben Tag ist beim Ingest ein Verdacht** wie bei einem Vortag. Eine Korrektur nach unten per
  zweitem Push am selben Tag ist deshalb zunächst ein Verdacht: Ohne Zeitstempel gilt sie, sobald derselbe Stand noch
  einmal kommt, mit Zeitstempel bleibt sie bis zum Ende des Tags ein Verdacht. Nach einem einzelnen zu hohen Stand mit
  Zeitstempel sind die übrigen Stände des Tags Verdacht; den letzten dann bestätigen.
- **Die Vorschau des Umzugs prüft auch die Zeilen, die die Vorschau eines CSV-Imports je Zähler nicht prüft** (leerer
  Zähler, mehr als 4.000 Abstände). Die Vorschau des CSV-Imports selbst bleibt, wie sie ist.
- **„Neue Lieferung“ vor dem Start des Tanks:** Liegt der Tag vor dem Start, sagt das Formular am Datum, dass die
  Lieferung im Anfangsbestand steckt und nicht für den Verbrauch zählt. Gespeichert wird sie trotzdem.

#### Einstieg ([#94])

- **Erster Start ohne Zähler:** Bis v3.13 legte er je kumulativer Art einen leeren „Hauptzähler“ an (Gas, Strom,
  Wasser, Fernwärme, Heizwärme), auch für Arten, die das Haus nicht hat. Ein Schreibvorgang ohne `meter_id` über die API
  legt weiter einen Zähler seiner Art an.
- **Der Assistent** fragt in sechs Stationen statt mit Persona-Karten; die Kurzauswahl der Wege steht im Wegweiser der
  Hilfe, das Messkonzept ist ein Punkt der Liste „Erste Schritte“ statt ein Weg am Ende. „Eigenheim mit Gas, Öl oder
  Pellets“ heißt **„Eigenheim mit Gasheizung“**: Es hakte nur Gas an.
- **Dieselben Namen überall:** „Beispielhaushalt ansehen“ statt „Mit Beispieldaten ausprobieren“, „Mit Beispieldaten
  ansehen“ und „Demo-Daten laden“; **„Neu einrichten“** (der Assistent, die Werte bleiben) und **„Neu anfangen“**
  (löscht, mit Sicherung) heißen verschieden. Der Dialog „Verlassen“ sagt je Wahl, was danach kommt (etwa „Danach ist
  dein Haus wieder da, eingerichtet wie vorher“). Die Wahl des Beispielhaushalts nennt jeden Haushalt wie Leiste und
  Hauszustand, darunter ein Satz: „Zur Miete“ statt „Ich wohne zur Miete“, „Schaufenster“ statt „Erst einmal alles
  ansehen“.
- **Beispielhaushalt:** Er sichert vorher unter einem eigenen Anlass („vor Beispielhaushalt“) statt „vor Import“, und
  die Rückfrage speichert nichts, wenn man sie abbricht.
- **Eine Anzeige statt zwei:** Der Hauszustand oben ersetzt den Kopf-Hinweis „Einrichtung n von m“ und das Kennzeichen
  „Beispielhaushalt“ am Logo; die Leiste unten bleibt.

#### Oberfläche und Texte

- **Verteilt, nicht gemessen:** Hinweis und Legende sagen bei Gas, Wärme und PV, wonach verteilt ist.
- **Zäsur: Die Auswertung sagt, warum der Vorher-nachher-Vergleich fehlt.** Der Vergleich braucht mindestens acht
  gemessene Heizmonate vor der Maßnahme; Monate aus einem langen Ableseabstand zählen dafür nicht. Fehlen sie, nennt die
  Infobox „Was gerade nicht gerechnet werden kann“ jetzt auch diese Grenze (etwa „vorhanden sind 7“). Bis v3.13 fehlte
  der Vergleich dann ohne Erklärung.
- **Vertragsdialog:** Ist „Grundversorgung“ gewählt, sagt ein Hinweis unter der Kündigungsfrist, dass dort immer zwei
  Wochen zu jedem Tag gelten und die eingetragene Frist nicht zählt. Gespeichert wird dasselbe wie bisher.
- **Hilfetext der Einstellung „Home Assistant: Hinweis nach … Tagen ohne Änderung“:** Er sagt jetzt, dass dieselbe Zahl
  auch für den Hinweis gilt, wenn der Zähler danach wieder zählt.
- **Frühere Verträge:** Die Legende sagt „im Abrechnungsjahr seines Endes … Die Jahre davor gelten als abgerechnet.“
- **Sterne auf allen Wegen:** Der Stern unten in der Seitenleiste sagt jetzt, wofür er gut ist („Auf GitHub unterstützen:
  Ein Stern hilft anderen, den Energietracker zu finden“), in allen sieben Sprachen. README und Projektseite nennen
  zusätzlich das Repository der Integration, denn der Marketplace (ehemals HACS) zeigt dessen Sterne. Stern und Herz
  unten in der Seitenleiste geben beim Öffnen keine Herkunft mehr weiter, auch in der Demo.
- **Heizöl heißt unter Haushalt → Gebäude wie die Verbrauchsart** („Heizwärme kommt aus“, „Warmwasser wird erwärmt mit“ und die
  Unterfrage im Assistenten): Niederländisch „Huisbrandolie“ statt „Stookolie“, Italienisch „Gasolio“, Spanisch und
  Portugiesisch „Gasóleo“ ohne Langform. Gespeichert wird weiter `heizoel`.
- **Englisch: eine Form je Begriff.** Die englischen Texte der Funktionsliste sind gegengelesen und nutzen dieselben
  Begriffe wie die App. In App, Handbuch und Funktionsliste steht je Begriff eine Form: „special right to terminate“,
  „wallbox“, „tank ledger“, „Handbook“ und „Take over“, wenn Daten übernommen werden (Posteingang, Entwurf, evcc,
  Umzug und jetzt auch die Vorschläge der KI, die bisher „Apply“ sagten). Werte oder Einstellungen anwenden bleibt
  „Apply“.

#### Beispieldaten

- **Zwei Beispielhaushalte mit eigener Physik:** „Eigenheim mit Gasheizung“ und „Eigenheim mit Wärmepumpe und
  PV“ heizen nicht mehr nach dem Modell der App (Konstante × Heizgradtage bei 15 °C), sondern nach Wärmeverlust, Sonne
  und inneren Gewinnen. Die Heizgrenze ergibt sich daraus, sie liegt unter 15 °C. Die Therme verliert bei Kälte
  Nutzungsgrad, die Wärmepumpe rechnet ihre Leistungszahl aus Vorlauf und Außenluft.
  - So prüfen die Beispieldaten die Auswertungen, statt sie nur zu bestätigen. Die übrigen Beispielhaushalte bleiben.
  - Der Hydraulische Abgleich im Gashaus ist jetzt eine Änderung der Heizung (tiefere Heizkurve, keine überheizten
    Räume), kein fester Abschlag.

#### Betrieb und Doku

- **Arbeitsspeicher in der Installationsanleitung:** mindestens 512 MB, besser 1 GB, ein Prozessorkern reicht; der erste
  Aufruf nach einem Neustart rechnet die gemerkten Ergebnisse neu. Für einen eigenen Webserver: die Zahl der
  PHP-Prozesse begrenzen (für einen Haushalt 1–2, Beispiele für lighttpd und PHP-FPM), denn `memory_limit` gilt je
  Prozess; was der eigene Haushalt braucht, zeigt Einstellungen → System → „Speicher je Anfrage“.
- **Weniger Speicher bei vielen Jahren Tageswerten:** Übersicht, Termine und Jahresbericht brauchen bei zwanzig Jahren
  täglicher Stände für fünf Zähler rund 14 % weniger Speicher. **Alle Zahlen bleiben gleich.**
- **Prognose-Werkstatt mit Heizöl und Pellets** liest den Tank aus dem Tankbuch wie die übrigen Ansichten seit v3.13;
  gleiche Werte, weniger Speicher bei langen Tanks.
- **Doku Webserver** (Bekannte Grenze v3.13.0): Mehr als 128 MB brauchen nicht nur große Sicherungen, sondern auch viele
  Jahre Tageswerte. Die Doku nennt jetzt Messwerte statt „rund 75 Jahre“; neuer Eintrag in der Fehlersuche.
- **Gesundheitscheck:** Er liest den Ordner `cache/` nicht als Datentopf.
- **Wetterabgleich nach einem Fehler:** Der automatische Abgleich wartet eine Stunde, bei weiteren Fehlern doppelt so
  lang, höchstens einen Tag. Bisher versuchte er es erst am nächsten Tag und holte dann alles neu. „Heute schon
  abgeglichen“ gilt nur nach einem Abgleich ohne Fehler.
- **Ortssuche bei abgeschaltetem Wetterabruf:** `GET /api/geocode` antwortet mit `ET_WEATHER=off` mit `403` und dem Code
  `errors.weather.off`, wie die KI-Schnittstelle bei `ET_MCP`. Die Seite zeigt den Hinweis grau statt „Kein Ort
  gefunden“.
- **Posteingang: Ordner ohne Schreibrecht wird nicht mehr eingelesen.** Die App verschiebt jede eingelesene Datei nach
  `übernommen/` oder `fehler/`. Darf sie das nicht, liest sie nichts aus dem Ordner ein, bis sie wieder schreiben darf.
  Bisher kam eine Datei dann einmal an, blieb liegen und kam nach dem Löschen zurück.
- **Home Assistant** (Bekannte Grenze v3.13.0): Der Ordner `/share` der App ist jetzt mit „Samba share“ geprüft, auch mit
  eingeschalteten Schaltern `app_drop_net_raw` und `app_reduced_capabilities` des Supervisors. Anleitung: Schreibrecht im
  Ordner.
- **Integration für Home Assistant 1.2.0** (eigenes Release): Kategorie im Marketplace „Energie → Zähler & Überwachung“,
  Gerätedaten auf dem Weg von Home Assistant 2026.11, ein Knopf im README. Sensoren und Entitäts-IDs bleiben gleich.
- **Messwerkzeug:** `tools/measure-large-household.mjs` misst mit `--memory` den Speicher je Anfrage (dazu
  `--memory-limit` und `--root`) und mit `--cache warm|kalt|aus` den Cache. Behoben: Die Ausgabe brach ab, wenn die
  Haushalte verschieden viele Endpunkte hatten, und ein Fehler 500 in einem frühen Abruf blieb unsichtbar.
- **Projektseite:** Abschnitt „Neu in 3.14“ mit zwei Animationen aus der App (Umzug aus einer anderen App mit Vorschau
  und Rückfrage, Monatswerte nach dem Wetter mit der Spalte „Abgerechnet“); alle Animationen neu aufgenommen, die zwei
  aus 3.13 stehen im Slider. Die Grenze „Wärmepumpe und PV-Prognose nach dem Wetter“ kündigt keine neue Runde mehr an.
- **Demo:** Der Hinweis „Neu in v3.14“ führt zu Gas in der Sicht „Monate“.
- **Doku:** Bild der Vorschau in „Umzug aus einer anderen App“; die Referenz der Ansichten nennt den Umzug unter
  Einstellungen → Daten und Sicherung.
- **README und Projektseite** ([#94]): Schnellstart und Docker-Schritt 3 nennen den Assistenten mit seinen Stationen und
  den Wegen an „Ansehen oder einrichten“ statt „Mit Beispieldaten ausprobieren … eigene Daten gehen dabei nicht
  verloren“; ein Abschnitt Einstieg zeigt die Karte und die drei Stufen; „Neu in 3.14“ zeigt den neuen Einstieg.
  Die Anleitung Home Assistant nutzt einen Beispielschlüssel, der keinen Standardzähler voraussetzt.
- **Die Hilfe ist übersichtlicher:** oben eine **Suche über die Seite und das ganze Handbuch**, darunter Kacheln mit
  Summen, die Inhalte als **Abschnitte zum Aufklappen**.
  - **Beim Öffnen sind alle zugeklappt.** Ein Sprung (ⓘ, Inhaltsverzeichnis, Verweis aus einer anderen Seite) und ein
    Treffer der Suche öffnen ihren Abschnitt.
  - **Im Handbuch** ist jede Überschrift der zweiten Ebene ein solcher Abschnitt, ein langer Text davor steht unter
    „Überblick“. Kurze Seiten bleiben offen, auf Papier steht alles offen.
  - **„Im Detail“ im Wegweiser** ist beim Öffnen in jeder Stufe zugeklappt (bisher für Experten offen), ebenso das
    Inhaltsverzeichnis des Handbuchs (bisher am breiten Bildschirm offen).

### Fixed

- **Gehärteter Docker-Betrieb brach große Antworten ab** (#95): Mit `read_only` und einem tmpfs für
  `/var/lib/nginx/tmp` legt Docker den Ordner je nach Version nur für root an. Der nginx-Worker kam nicht hinein, und
  Antworten, die nicht in die FastCGI-Puffer passen (etwa der Verbrauch mit vielen Ablesungen), kamen abgeschnitten an
  („Unerwartete Antwort vom Server“). Der Start des Containers macht den Ordner jetzt selbst betretbar; das Beispiel in
  der Doku nennt `mode=0755`.
- **Fehler 500 bei Jahresbericht und Übersicht mit zwanzig Jahren Tageswerten** und `memory_limit = 128M`: PHP ging der
  Speicher aus. In der Messung mit fünf Zählern laufen zwanzig Jahre jetzt ohne Fehler durch, mit wenig Abstand zur
  Grenze; für mehr Daten braucht PHP mehr Speicher.
- **Saldo der Einspeisung nach einem neuen Speicher** (Bekannte Grenze v3.13.0): „Erwartet bei Abrechnung“ lernt jetzt
  aus denselben bereinigten Mengen wie die Prognose. Die Tage vor dem Einbau zählen ohne die Ladung des Speichers; liegt
  die letzte Ablesung vor dem Einbau, zählt die Ladung für die geschätzten Tage davor wieder dazu. Am Prüfhaushalt lag
  der Saldo im Jahr nach dem Einbau im Mittel 34,92 € daneben, jetzt 14,55 € (drei Fälle)
  ([PV § 14](docs/verstehen/12-pv.md#14-speicher-neu-im-verlauf-v3130)).
- **Rückfrage beim Eintragen:** Dieselben Tage früherer Jahre zählen nur noch bei ähnlichem Heizwetter. In einer Woche,
  die kälter ist als alles bisher, kam nach einem milden Vorjahr „Tippfehler?“, obwohl 3.13.0 dort nur „Komma
  vergessen?“ zusagt.
- **Einstrahlung für nachgetragene Tage** (Bekannte Grenze v3.13.0): Ein Tag, der nach dem Abgleich ohne Einstrahlung
  dazukommt (CSV, von Hand), bekommt sie beim nächsten Abgleich, mit einem Abruf nur für ihn. Bisher nie, wenn sein
  Zeitraum schon gefragt war.
- **Ohne cURL** (Abruf über PHP-Streams) erkennt der Abgleich „zu viele Anfragen“ an der Statuszeile. Bisher endete er
  dort mit „unerwartetes Format“.

#### Einstieg ([#94])

- **Kein Weg zu einem leeren Haus:** Ein zweiter Lauf des Assistenten änderte nichts und sagte es nicht, Zähler mit
  Ablesungen oder Verträgen ließen sich nur nach jedem Eintrag einzeln löschen, und den Beispielhaushalt entfernte nur
  ein Snapshot.
- **„Eigenheim mit Gas, Öl oder Pellets“ hakte Gas an,** nicht Pellets; Pellets und Heizöl führten weder zum Tank noch
  zur ersten Lieferung.
- **„Zähler anlegen“ auf den leeren Zählerständen** führte zur ersten Art mit Zählerstand (Gas), auch wenn sie aus war.
- **Der Knopf für Beispieldaten auf der Übersicht** stand auch bei Mitgliedern (laden dürfen nur Verwalter) und lud
  immer das Schaufenster.
- **Brach man die Rückfrage vor dem Beispielhaushalt ab,** waren die Einstellungen schon gespeichert.
- **Ein Beispielhaushalt kam ohne Rückfrage,** wenn nur Zähler, Rechnungen oder Personen da waren.
- **Messkonzept mit HT/NT:** Der einzige Stromzähler wird zum Zählwerk HT, statt dass neue Zähler daneben entstehen.
- **Übersicht nach den ersten Ständen:** Waren alle ersten Stände eingetragen, aber noch kein Verbrauch da, bot das
  Willkommen weiter „Ersten Zählerstand erfassen“ an. Sind die Grundlagen geschafft (der zweite Stand wartet), steht
  dort jetzt kein Hauptknopf mehr.

#### Rechnen

- **Abrechnungsjahr bei einer Analyse-Zäsur:** Die Abrechnungsjahre (Seite der Verbrauchsart, Anhang „Abrechnungsjahre“ des
  Jahresberichts, CSV, KI) rechnen Kosten, Abschläge und Saldo wie die Saldo-Karte ab dem Stichtag, und die Jahre vor der
  Zäsur bleiben. Bisher begann das Abrechnungsjahr an der Zäsur: Auf demselben Bildschirm standen zwei Salden, und frühere
  Jahre verschwanden. Die Zäsur trennt weiter Auswertung und Heizmodell.
- **Gruppe mit verschieden abgelesenen Mitgliedern** (Bekannte Grenze v3.12.0): Was ein später abgelesenes Mitglied seit dem
  frühesten Stand gemessen hat, ist die Untergrenze der Schätzung. „Kosten bis heute“ liegen nie unter den gemessenen
  Kosten, Saldo, Erwartung und Spanne enthalten das Gemessene. Bisher ging es bei Ständen bis 62 Tage auseinander in keine
  Spanne ein.
- **„Wohin geht mein Geld?“ und Vertragsübersicht ganz ohne Arbeitspreis:** Fehlt der Preis einen ganzen Monat, steht bei
  den Kosten „Preis fehlt“ mit dem Weg zum Vertrag, ohne Betrag. Bisher nannte das Schaubild eine Nachzahlung ohne die
  Verbrauchskosten dieses Monats und die Vertragsübersicht „Nachzahlung ≈ …“.
- **Kachel „Abschläge“ an Zählern mit Verbrauch je Zeitraum:** Im laufenden Jahr nennt sie Beginn und Abschläge der
  Saldo-Karte, auch für Monate ohne Zeitraum. Bisher zählte sie nur Monate mit Zeitraum.

- **Saldo von Zählern mit Verbrauch je Zeitraum:** Bei einem Zähler mit Verbrauch je Zeitraum und Vertrag schätzten
  Saldo, erwarteter Saldo zur Abrechnung und Abschlagsvorschlag ab Vertragsbeginn. Jeder gemessene Monat zählte so ein
  zweites Mal, und der Brief zur Abschlagsanpassung beantragte einen zu hohen Abschlag. Jetzt beginnt die Schätzung am
  Tag nach dem letzten Zeitraum, wie bei Zählerständen nach der letzten Ablesung. Gilt für Strom, Gas, Fernwärme, Wasser
  mit Abschlägen und die Einspeisung mit Wettermodell; seit 3.12 (die Einspeisung seit 3.13).
  - **Lücken zwischen Zeiträumen:** Fehlt zwischen zwei Zeiträumen ein Stück (etwa der April zwischen März und Mai),
    schätzt der Saldo es wie die Zeit nach dem letzten Zeitraum, mit der Tagesrate des Modells, als geschätzt. Ein
    Zeitraum bis zum 31. März und der nächste ab dem 1. April sind keine Lücke.
  - **Ein Vertrag, der vor dem ersten Zeitraum beginnt,** rechnet seinen Saldo ab dem ersten Zeitraum, wie mit Ständen ab
    der ersten Ablesung.
  - **Ein beendeter Vertrag** an einem solchen Zähler zeigt wieder einen Saldo; seit 3.13 zeigte die Karte keinen.
- **Saldo am Vertragsende** (Bekannte Grenze v3.13.0): Ein beendeter Vertrag ohne gebuchte Schlussrechnung zeigt seinen
  Saldo im Abrechnungsjahr, in das sein Ende fällt. Gezählt wird vom Beginn dieses Jahres (oder vom Tag nach der letzten
  gebuchten Rechnung) bis zum Vertragsende. So stand er schon, solange das Jahr lief, und so bleibt er stehen.
  - Bis 3.13 rechnete die App danach die ganze Laufzeit ab der ersten Ablesung. Der Saldo sprang ohne neue Daten, beim
    Wechsel zu einem anderen Versorger schon am Tag nach dem Ende, beim selben Versorger zum Jahreswechsel.
  - Gilt für „Frühere Verträge“, die Vertragsliste und die KI.
  - Die Rechnung eines anderen Versorgers ist nicht sein Abrechnungsjahr; eine Analyse-Zäsur verschiebt den Beginn nicht.
  - Grundlage: § 40b Abs. 1 EnWG (Abrechnung in Zeitabschnitten, die ein Jahr nicht überschreiten dürfen;
    Abschlussrechnung bei Ende der Lieferung).
- **Zäsur im laufenden Abrechnungsjahr:** Eine Analyse-Zäsur verschiebt den Saldo nicht mehr. Saldo, erwarteter Saldo und
  Abschlagsvorschlag zählen ab dem Beginn der Abrechnungsperiode, wie die API-Referenz seit 3.13 zusagt. Auswertung,
  Bereinigung und Heizmodell bleiben an der Zäsur getrennt. Bis 3.13 begann der Saldo an der Zäsur.
- **Abschläge im Abrechnungsjahr:** Das Abrechnungsjahr zählt die Abschläge über dieselben Tage wie den Grundpreis, die
  Monate ohne Ablesung aus dem Plan des Vertrags. Das wirkt, wenn eine erfasste Rechnung vor der ersten Ablesung beginnt,
  und in der Summe der Art bei einem Zähler, der später abgelesen wird als die anderen. Bis 3.13 zählte es dort
  Grundpreis, aber keinen Abschlag. „Rechnung prüfen“ zählt weiter den ganzen Zeitraum der Rechnung.
- **„Rechnung prüfen“ zählt die Abschläge ab Beginn des Zeitraums** (Bekannte Grenze v3.13.0), wie den Grundpreis, auch
  vor der ersten und nach der letzten Ablesung. Bis 3.13 begann die Summe erst mit der ersten Ablesung, und die
  Nachzahlung erschien zu hoch. Ein Abschlag nach dem Ende des Zeitraums, den die Rechnung vor ihrem Datum nennt, ist
  kein Fehler.
- **Abschlag an festen Terminen ohne gleichen Abstand** (etwa vier im Jahr, einer am Wochenende verschoben):
  Vertragskarte, „Kosten & Verträge“, Saldo-Karte und Jahresbericht nennen den Betrag „je Termin“ statt „im Monat“. Die
  Werkstatt verschiebt den laufenden Abschlag je Rate, bei vier Terminen um die Kosten von drei Monaten statt von einem.
- **Sonderzahlung „mit Auswirkung“ bei einem Abschlagsplan mit Terminen:** Der neue Abschlag gilt im Jahr danach an
  **allen Terminen des Plans**, jährlich zu denselben Tagen. Bis 3.13 fehlten dort die Raten vor dem Stichtag: Mit einem
  neuen Abschlag ab Juli zählte die App im Jahr danach keine Raten von Februar bis Juni.
  - Liegt der Stichtag nach dem letzten Termin, gilt der neue Abschlag an den Terminen des Plans. Bis 3.13 rechnete die
    App dann monatlich ab dem Stichtag, mit zwölf statt elf Raten im Jahr.
  - Liegt der Stichtag vor dem letzten Termin, bleibt das Jahr der Sonderzahlung, wie es war. Kurze Pläne (etwa der erste
    nach einem Einzug) und Pläne ohne Termine bleiben unverändert.
- **Erwartete Kosten mit einem Subzähler ohne eigene Prognose** (Bekannte Grenze v3.13.0): Hat ein Subzähler mit eigenem
  Vertrag noch zu wenig Monate, zählt sein Geld im Jahresbericht jetzt zur selben Tagesrate und in denselben Monaten, in
  denen der Zähler davor ihn abzieht, gekennzeichnet als geschätzt. Bisher fehlte es, die Summe war kleiner als ihre
  Teile. Seine eigene Prognose bleibt leer („zu wenig Daten“), auch in `/api/summary`, in Home Assistant und für die KI.
- **„Preis fehlt“ nach einem späteren Preisbeginn** (Bekannte Grenze v3.13.0): Ein Monat, dessen Verbrauch erst nach dem
  Beginn des Arbeitspreises anfällt, heißt nicht mehr „Preis fehlt“; beginnt der Preis mitten im Monat, ist er ein
  Teilmonat (unter „Added“).

#### Fristen und Rechte

- **Kündigung in der Grundversorgung:** Bei Strom und Gas in der Grundversorgung nennt die App jetzt immer die zwei Wochen
  Frist zu jedem Tag (§ 20 Abs. 1 StromGVV und GasGVV), auch vor dem Vertragsende und ohne Ende, egal welche Frist
  eingetragen ist. Bisher galt das nur nach dem Ende; davor rechnete die App mit der eingetragenen Frist, ohne Frist gab
  es keinen Termin. Vertragskarte, Übersicht, „Wechsel prüfen“, Erinnerungen, „Zu tun“, KI und Home Assistant zeigen
  denselben Tag. Ist ein Ende eingetragen, das früher liegt, gilt dieses: Wechseltag und frühestes Ende liegen nie danach.
- **„Abschlag deutlich zu hoch“ bei kurzen Abschlagsplänen:** Nennt ein Plan nur wenige Termine (etwa fünf nach einem
  Einzug), vergleicht die Prüfung eine Rate jetzt mit den Jahreskosten geteilt durch zwölf Monate bzw. durch den Takt des
  Plans. Bisher teilte sie durch die Zahl der Termine, und ein zu hoher Abschlag fiel nicht auf. Jahrespläne mit zehn,
  elf oder zwölf Terminen rechnen wie bisher.
- **Jahresbericht in der Grundversorgung:** Ein solcher Vertrag steht dort jetzt wie auf der Vertragskarte: jederzeit mit
  zwei Wochen Frist kündbar, mit dem frühesten Ende. Bisher nannte der Bericht einen Kündigungsstichtag aus der
  eingetragenen Frist oder gar nichts.

#### Eingaben und Daten

- **Sicherung mit Einträgen ohne Zähler oder mit Werten älterer Versionen** (seit 3.13.0): Verwies ein Eintrag auf einen
  Zähler, Elternzähler oder eine Gruppe, die es nicht gibt (etwa Lieferungen an einem längst ersetzten Tank), oder trug
  er einen Wert, den die App heute abweist (etwa einen Stand im Jahr 0150 oder eine Notiz als Objekt), wies die App die
  Sicherung als „unvollständig oder beschädigt“ ab, auch ihre eigene, ebenso jeden Snapshot davon und „Beispielhaushalt
  verlassen → Zum Stand davor“ (das Haus blieb das Beispiel). Jetzt spielt sie solche Einträge **wie gesichert** ein.
  Die Vorschau nennt sie in zwei Hinweisen („Einträge ohne Zähler oder Gruppe“, „Werte nach älteren Regeln“) mit der
  Anzahl je Verbrauchsart und Teil der Sicherung; danach stehen sie wie bisher unter „System“ in der System-Diagnose.
  Abgewiesen bleiben Fehler der Form (ein Eintrag, der kein Objekt ist, ein fehlender Pflichtteil, eine doppelte
  Kennung).
- **Vertrag ohne Zähler:** Ein Vertrag lässt sich nicht mehr auf den Zähler `0`, `"0"` oder `0.0` umhängen
  (`400 errors.common.meterNotFound`, wie bei einem leeren Zähler). Bisher hing er danach an keinem Zähler, fiel aus Saldo
  und Vertragsübersicht, und der eigene Export ließ sich nicht mehr einspielen.
- **Sicherung einspielen:** Temperaturen und Einstellungen liest der Import wie die Eingabe: „12,5“ ist 12,5 und wird als
  Zahl gespeichert. Bisher wies er „12,5“ als Temperatur ab und speicherte „12.5“ und Einstellungen mit Dezimalkomma als
  Text. Einen Tag mit unbrauchbarer Temperatur übernimmt der Import wie gesichert; die Vorschau zählt jeden solchen Tag
  unter „Werte nach älteren Regeln“ (bisher endete die Prüfung am ersten solchen Tag).
- **Einstellungen aus älteren Versionen:** Eine Zahl, die als Text gespeichert ist (etwa die Heizgrenze „15,5“), rechnet
  als diese Zahl. Bisher rechneten manche Stellen mit 15. Die Datei bleibt, wie sie ist.
- **Temperaturen als Text oder ohne Mittelwert:** Ein Tag mit einer Temperatur wie „warm“ steht in der Diagnose. Er zählt
  in der Rechnung und in der Rückfrage „Tippfehler?“ wie ein Tag ohne Eintrag, ebenso ein Tag ohne Mittel-, Tiefst- oder
  Höchstwert (aus einer Sicherung oder von Hand); „12,5“ rechnet als 12,5. Bisher rechnete „warm“ als 0 °C, ein leeres
  Mittel ebenso, und ein fehlendes Feld brach die Monatswerte mit einem Fehler 500 ab.
- **Tank ohne Größe:** Eine Sicherung mit Tankgröße 0 spielt sich weiter ein. Die Diagnose nennt einen Tank mit Größe 0
  und einen ganz ohne Größe mit demselben Hinweis („Tankkapazität fehlt oder ist 0“), weil ohne Größe Füllstand in Prozent
  und Tank-Warnung fehlen.
- **Zahl der Funde:** `data_issues.count` in `/api/health` zählt jeden gemeldeten Wert (die Summe der Arten), wie in der
  API-Referenz beschrieben, und der Hinweis auf der Seite „Diagnose“ nennt dieselbe Zahl. Bisher zählten beide die
  Datensätze mit Fund.
- **Rückgängig nennt, was sich geändert hat:** Scheitert die Rücknahme einer Übernahme der KI, weil die Daten seitdem
  geändert wurden (`409 errors.activity.undoChanged`), steht die Liste der geänderten Datensätze jetzt in
  `detail.changed`, wie die API-Referenz es zusagt. Bisher fehlte sie; stattdessen kam eine unbrauchbare Kopfzeile
  `changed`, und das Server-Protokoll bekam eine PHP-Warnung. Die Daten blieben schon bisher unverändert.
- **Posteingang nach Rückgängig:** Wird eine Übernahme aus dem Posteingang zurückgenommen, zeigt die Liste wieder dieselbe
  Kurzfassung wie die Vorschau. Bisher blieb die Kurzfassung der Übernahme stehen, etwa „passt zu deinen Daten“ zu einer
  Rechnung, die es nicht mehr gab.
- **Zeitreihen-Import:** Ein Zeitstempel, den es im Kalender nicht gibt (30.02., 31.04., 24:30), zählt als Zeile ohne
  Datum, auch mit Zeitzone. Bisher landete der Wert still an einem anderen Tag. 24:00 bleibt das Ende des Tages.
- **Tank mit Bestand über der Größe:** Beim Anlegen und Ändern eines Heizöl- oder Pellets-Zählers und beim Einrichten
  weist die App einen Anfangsbestand über der Tankgröße ab (`400`, etwa vertauschte Felder); bis 2 % darüber gelten als
  Ablesegenauigkeit. Bisher nahm sie auch 500 % an. Ein älterer Tank über seiner Größe lässt sich weiter umbenennen.
- **Vorschau „Sicherung einspielen?“:** Jeder Teil der Sicherung heißt mit Namen (Rechnungen, Zeiträume,
  Mietverhältnis, Viertelstundenwerte …), in allen sieben Sprachen. Bisher standen dort rohe Schlüssel wie
  `settings.backup.pot.bills`.

#### Oberfläche

- **Zahlabzeichen lesbar:** Die Zahl in den Abzeichen der Seitenleiste, der Reiter und der Leiste unten (offene Punkte,
  fällige Termine, Post, frühere Verträge) erreicht jetzt in beiden Themen mindestens 4,5 : 1 gegen ihre Fläche. Form
  und Fläche bleiben, die Schrift ist kräftiger getönt.
- **Zurückgenommene Einträge im Verlauf lesbar:** Der Titel eines zurückgenommenen Eintrags ist durchgestrichen und nur
  noch über die Farbe abgeblendet, nicht mehr blass. Titel und Abzeichen daneben (etwa „geändert“) erreichen 4,5 : 1.
- **Auszahlungen der Einspeisung mit der Tastatur:** Escape schließt das Formular „Auszahlung erfassen“. Nach Abbrechen,
  Escape und Speichern steht der Fokus wieder auf „Auszahlung erfassen“, nach dem Löschen auf „Rückgängig“ in der
  Meldung und danach wieder in der Karte. Bisher fiel er an den Seitenanfang.
- **Prognose-Werkstatt:** Ohne rechenbares Szenario spricht der Hinweis unter „Maßnahmen“ nicht mehr vom Strom, etwa bei
  Gas.
- **Verträge & Abschläge am iPhone:** Ein Abschlag mit Rhythmus („alle 3 Monate“) bricht um, statt über den Rand zu ragen
  (Englisch).
- **Übersicht nach einem Wechsel der Daten:** Nach „Beispielhaushalt ansehen“, „Sicherung einspielen“, „Neu anfangen“
  oder „Verlassen“ zeigt die Übersicht sofort den neuen Stand, auch nach dem Neuladen. Seit v3.1.0 hielt der Browser die
  Zusammenfassung bis zu fünf Minuten und sagte etwa „Noch kein Vertrag mit Abschlag erfasst“, obwohl Verträge da waren.
- **Kachel Heizwärme mit nur dem Wärmemengenzähler einer Wärmepumpe:** Sie zeigt die gemessene Wärme und sagt, dass sie
  kein eigener Verbrauch ist (sie steckt im Strom der Wärmepumpe), statt „0 kWh, kein Vertrag hinterlegt“.
- **Sprachwechsel im Assistenten:** Wer im ersten Schritt die Sprache wechselt, sieht auch die Seite hinter dem
  Assistenten und die Leiste unten in der neuen Sprache; der Assistent bleibt offen. Bis dahin wechselten nur Dialog und
  Seitenleiste. Ebenso in der öffentlichen Demo (Leiste und Sprachwahl) und unter Einstellungen (jetzt auch die Reiter).
- **Dialoge auf dem Telefon:** Passen die Knöpfe nicht in eine Reihe, brechen sie um, statt aus dem Dialog zu ragen
  (etwa in „Mietverhältnis bearbeiten“ oder beim Wechsel des Landes); ab drei Knöpfen steht jeder Text in einer Zeile.
- **Meldungen über einem Dialog** verdecken dessen Titel und Schließen-Knopf nicht mehr, auch auf breiten Bildschirmen
  über dem Assistenten.
- **„Zuständig: …“** bricht bei langen Namen um, statt mit „…“ abgeschnitten zu werden.
- **Wahlkarten** (Einrichtung, Messkonzept und die Dialoge des Einstiegs): Die Auswahl hat eine getönte Fläche, der
  Tastaturfokus einen Ring; bis dahin sahen beide fast gleich aus.
- **Abstand unter Knopfzeilen:** Ein Satz direkt unter Knöpfen (Einstellungen → Für dich → Nutzungsstufe, Home
  Assistant: Token und Vorlagen) klebte an ihnen; jetzt steht er mit Abstand darunter.

#### Home Assistant

- **Viertelstunden nach einem Rückgang am selben Tag:** Der kleinere Stand wurde Bezug, und der nächste richtige Stand
  verteilte zu viel. Im Testfall wurden aus 1.000, 990 und 1.001 kWh 11 kWh in einer Viertelstunde statt 1 kWh in einer
  halben Stunde. Ein Verdacht wird jetzt nie Bezug.
- **Viertelstunden nach einem Zählertausch** beginnen neu, auch wenn das neue Gerät höher startet als das alte. Bisher
  verteilte der nächste Stand die Differenz zwischen den Geräten.
- **Home Assistant stand unter Verbindungen auf „nicht eingerichtet“, obwohl die Integration las:** Gezählt hat nur ein
  Token, und in der App für Home Assistant oder im offenen Modus liest die Integration ohne. Jetzt gilt Home Assistant als
  eingerichtet, wenn ein Token angelegt ist **oder** Home Assistant in den letzten 7 Tagen gelesen hat (`/api/summary`,
  `/api/todo`). Dieselbe Regel gilt für die Liste „Erste Schritte“ und den Hauszustand; die Seite Home Assistant nennt
  „Home Assistant hat zuletzt gelesen: …“. Gemerkt wird nur der Zeitpunkt, höchstens einmal je Stunde, außerhalb der
  Einstellungen und nicht in der Sicherung.

#### KI-Schnittstelle

- **Herkunft von Summen:** Beginnt oder endet eine Summe mitten in einem Monat, zählt er mit dem Anteil seiner Tage
  darin; ein geschätzter Rest nach dem Ende wog bisher wie der ganze Monat. Die Herkunft des Saldos eines früheren
  Vertrags endet an seinem letzten Tag (bisher bis zur letzten Ablesung, auch über Monate des Folgevertrags). Die Summe
  der Art und die Summe über Abrechnungsjahre laufen über dieselbe Untergrenze wie jede Summe; ein gerundeter Anteil
  machte die Summe zuvor stärker als ihre Zeilen.

#### Doku

- **Rollentabelle in „Benutzer im Haushalt“ wie im Code:** Die Einstellungen des Haushalts nannten das Wetter bei den
  Mitgliedern; Standort und automatischen Wetterabgleich ändert seit v3.12.0 nur die Verwaltung. Neu in der Tabelle
  steht, was ebenfalls nur die Verwaltung darf: erlaubte Hostnamen, Auslesen im Posteingang, Benachrichtigungen an Home
  Assistant, Sicherheit im Heimnetz, KI-Schnittstelle, Speicher für Belege und Snapshots löschen. Ein Test hält Tabelle
  und Code zusammen.
- **Sonne nach dem Wetter:** Sie braucht **mindestens 182 Tage (gut sechs Monate)** in Ablesungsabständen, nicht „sechs
  Monate“; Doku und Hinweis der Prognose sagen es so.
- **Sperre nach Fehlversuchen in „Benutzer im Haushalt“:** Sie gilt seit v3.4.0 je Gerät, nicht für die ganze Installation;
  von einem anderen Gerät geht die Anmeldung sofort. Die übrige Doku sagte es schon so, ein Test hält die Zahlen zusammen.
- **Sprung aus einem ⓘ zu einem Begriff der Hilfe:** Er landete am Seitenanfang statt beim Begriff.

### Security

- Kennnummern-Maske ergänzt.
- **Antworten der Einrichtung nur für die Verwaltung:** `setup_pending`, `setup_persona`, `setup_way`, `setup_source`
  und `setup_equipment` ändert ein Mitglied nicht mehr (`403 errors.auth.adminOnly`); bisher schaltete es mit
  `setup_pending: false` den Assistenten eines leeren Hauses ab. Die Verbrauchsarten (`active_utilities`) ändern
  Mitglieder weiter, ohne Anmeldung gilt keine Einschränkung.
- **„Zähler samt Daten löschen“** (`DELETE …/meters/{id}?with_data=1`) nur für die Verwaltung, wie Sicherung und
  „Neu anfangen“; den Rückweg über die Sicherung darf ein Mitglied nicht gehen.

### Bekannte Grenzen

- **Einstieg:**
  - Ein Beispielhaushalt aus einer Version vor 3.14 ist nicht markiert; der Weg zurück ist „Neu anfangen“ oder sein
    Snapshot.
  - Installationen mit den leeren „Hauptzählern“ des früheren ersten Starts gelten als nicht leer: Vor dem
    Beispielhaushalt kommt eine Rückfrage mehr.
  - Nach „Ganz leer“ bleiben das Protokoll der KI und das der Benachrichtigungen an Home Assistant.
  - „Später weitermachen“ merkt die Antworten nur auf diesem Gerät (bewusst kein Entwurf auf dem Server, den mehrere
    Personen teilen); ein anderes Gerät beginnt bei „Sprache“.
  - Im Beispielhaushalt wartet die App auf höchstens 2.000 Stände aus Home Assistant (darüber `409
    errors.ingest.heldFull`); ein Stand, der beim „Zum Stand davor“ zu keinem eigenen Zähler passt, steht nur in der
    Sicherung davor.
  - „Eingerichtet“ bleibt nach einer neuen Art nur über „Neu einrichten“; wer sie unter Einstellungen einschaltet und
    einen Zähler anlegt, sieht wieder „Einrichtung n von m“.
  - „Strom“ als Quelle der Heizwärme wirkt wie eine Angabe von Hand: Der einzige Hauptzähler Strom zählt als Heizstrom,
    und die Liste „Erste Schritte“ empfiehlt das Messkonzept, auch zur Miete mit einer Wärmepumpe im Haus.
  - Die Vorschau „Sicherung einspielen?“ nennt neben den Daten je Verbrauchsart weiter nur Einstellungen,
    Temperaturtage, Termine und ausgeblendete Empfehlungen, dazu mit Anzahl die Einträge ohne Zähler oder Gruppe und
    die Werte nach älteren Regeln; Sicherung einspielen und Umzug prüfen einen Tankbestand über der Größe nicht.
  - Nach „Leer anfangen“ fällt die Sicherung, in der das eigene Haus liegt („vor Beispielhaushalt“), unter die gewohnte
    Aufbewahrung: Die drei neuesten „vor Beispielhaushalt“ bleiben, ältere gehen nach 30 Tagen.
  - Wer den Assistenten über Einstellungen → Für dich öffnet, die Sprache wechselt und ihn mit × schließt, findet den
    Fokus danach am Anfang der Seite statt am Knopf.
- **Wärmepumpe und PV-Prognose nach dem Wetter bleiben aus:** Prognose, Band und „Erwartet bei Abrechnung“ folgen dort
  weiter dem Saisonprofil, die Hinweise stehen wie in 3.13. Das gekrümmte Heizmodell aus [#38] kommt damit nicht, das
  Heizmodell bleibt linear.
- **Gleichmäßig verteilt bleiben** Zähler mit Verbrauch je Zeitraum, der Strom (auch der einer Wärmepumpe) und die PV ohne
  Einstrahlung (ohne Wetterabgleich).
- **Auswertung aus Monaten nach dem Wetter:** Erwartung, Bereinigung und Erkennung von Abweichungen lernen aus den
  verteilten Monatswerten. Die Streuung fällt dadurch etwas kleiner aus als in Wahrheit, und die Erkennung meldet etwas
  früher.
- **PV-Eigenverbrauch je Monat:** Eigenverbrauch und Autarkie je Monat der PV-Übersicht werden etwas ungenauer, obwohl
  Erzeugung und Einspeisung je für sich genauer werden. Die Summe zwischen zwei Ablesungen bleibt gleich.
- **Abrechnungsjahr und Kalenderjahr:** In der Ansicht Abrechnungsjahr stehen die Monate nach Tagen, im Kalenderjahr nach
  dem Wetter. Die Summen über die Abrechnung sind gleich.
- **Wallbox:** Lädt eine Wallbox mittags aus der Sonne, steht das in den Monaten davor noch als Einspeisung.
- **Lücken zwischen Zeiträumen schätzt nur der Saldo.** Monatswerte, Diagramme, CSV, Jahresbericht und die Prognose der
  kommenden Monate zeigen sie weiter als Lücke; der gemessene Saldo („Saldo am …“) enthält sie nicht. Eine Lücke in einem
  Mitglied einer Gruppe schätzt der Saldo nicht.
- **Sehr lange Verläufe:** Mit 128 MB reichen in der Messung rund zwanzig Jahre Tageswerte für fünf Zähler; mehr Zähler,
  Jahre oder lange Tankverläufe brauchen ein höheres `memory_limit` (das Docker-Image hat 768 MB). Eine Warnung gibt es
  nicht: Die Diagnose nennt die höchste Speicherspitze ohne Wertung, und im Protokoll der App steht „Allowed memory size
  … exhausted“.
- **Home Assistant:** Einen Ordner, den du über „Samba share“ in `/share/energietracker/posteingang` anlegst (auch
  `übernommen/` oder `fehler/`), darf die App nicht beschreiben; **bis sie dort schreiben darf, liest sie nichts daraus
  ein**, und der Posteingang sagt es. Ein Neustart der App gibt ihr nur den Ordner selbst zurück. Einer Umleitung folgt
  der Energietracker weiter nicht von selbst.
- **Tage ohne Preis:**
  - Die Werkstatt (Kennzahl Saldo und Druck) und die Texte der KI samt ihrer Werkstatt nennen dann weiter „Nachzahlung“
    oder „Guthaben“; `verdict` in der REST-API (Vertragsstatus, `/api/summary`) bleibt gesetzt.
  - Die Prognose rechnet die Tage ohne Preis zum letzten bekannten Arbeitspreis; ein Subzähler ohne eigene Prognose zählt
    sie in den erwarteten Kosten ohne Arbeitskosten.
  - Der Ladestrom-Nachweis (Preis je kWh = Arbeitskosten ÷ Menge) rechnet in einem Teilmonat ohne Preis mit den
    Arbeitskosten der Tage mit Preis, der Preis je kWh ist dort zu niedrig (wie schon im Monat ganz ohne Preis).
- **Vorher-nachher-Vergleich einer Zäsur:** Er misst nur die Steigung je Heizgradtag. Senkt eine Maßnahme auch den
  Grundbetrag, zeigt er zu wenig: Im Testfall mit 10,5 % weniger Heizgas nennt er −6,3 % und „noch nicht belegt“, der
  Rat „warte mehr Monate“ hilft dort kaum. Unregelmäßig abgelesen fehlt er oft ganz (die Auswertung sagt jetzt, warum).
- **Subzähler ohne eigene Prognose:** Sein Geld zählt in den erwarteten Kosten zur Tagesrate, ohne Jahreszeiten; seine
  eigene Prognose bleibt „zu wenig Daten“.
- **Umzug:** Preise kommen nicht mit, Verträge legst du danach an. Den Schutz gespeicherter Stände (derselbe Wert bleibt
  unberührt, die Notiz bleibt beim Ersetzen) hat der CSV-Import je Zähler noch nicht, und seine Vorschau prüft einen
  leeren Zähler und Dateien mit mehr als 4.000 Abständen weiter nach der bisherigen Regel.
- **Abschlagsänderung als neue Zeile im Vertrag:** Sie übernimmt die Termine des Plans nicht.
- **Temperaturen:** Ein Tag nur mit Mittelwert oder nur mit Einstrahlung zählt wie ein Tag ohne Eintrag.
- **Wetterabgleich von Hand:** Ein Mitglied kann den Abgleich mit Open-Meteo von Hand starten, auch wenn der automatische
  Wetterabgleich aus ist.
- **Gruppe mit Ständen mehr als 62 Tage auseinander:** Verbraucht ein Mitglied seit dem frühesten Stand deutlich mehr, kann
  die Spanne die Breite null haben.
- **Kachel „Abschläge“ an Zählern mit Verbrauch je Zeitraum:** Frühere Kalenderjahre, und das laufende, wenn die
  Saldo-Karte schon in einem früheren Jahr beginnt, zählen weiter nur Monate mit Zeitraum.
- **Sicherung einspielen:** Wie gesichert kommt nur, was die System-Diagnose auch meldet. Werte, die sie nicht prüft
  (etwa Betrag oder Tag einer Auszahlung der Einspeisung, Preise im Wasserblock eines Vertrags, der Rhythmus eines
  Termins), weist der Import weiter ab.

**v3.15.0 erscheint, wenn es fertig ist.** Schwerpunkt: für alle verständlich. Anleitungen auf Französisch,
Italienisch, Spanisch, Portugiesisch und Niederländisch, Länderprofile für Österreich und die Schweiz, und
Preisänderungen mitten im Abrechnungsjahr werden aufgeteilt wie beim Versorger (Gas nach Gradtagzahlen).

### Migration

Keine. Schema bleibt 1.8.0, Sicherungsformat 3.0, CSV-Format 1. Neu ist der Ordner `cache/` im Datenverzeichnis; er gehört
nicht in die Sicherung und darf gelöscht werden. Alle neuen Felder sind optional. Vor einem Umzug legt die App einen Snapshot
mit dem Anlass `import` an, vor „Neu anfangen“ `reset`, vor dem Löschen eines Zählers samt Daten `delete`. Der erste
Start legt keine Zähler mehr an; bestehende Zähler bleiben, wie sie sind.

### Tests

- **Tests ohne Open-Meteo:** Kein Testlauf fragt mehr beim Wetterdienst. Mit `ET_WEATHER=off` laufen die Testserver von
  PHPUnit, jede Browser- und Node-Suite mit eigenem Server, die CI-Jobs `test` und `phpunit`, die Zeitreise und die
  Test-Farm; die Daten der Farm schalten den automatischen Abgleich aus. Bisher löste jede Suite, die die App im echten
  Browser öffnet, deren Wetterabgleich aus. Den Weg zum Wetterdienst prüfen Tests mit einem nachgestellten Dienst
  (`WeatherChunksTest`, `WeatherRetryTest`, `WeatherSwitchTest`, `TestServerWeatherOffTest`, `WeatherOffInTestsTest`;
  Node-Suite `wetterabruf`).
- **Zeitreise schneller:** `tools/zeitreise.sh` lässt PHPUnit je Stichtag in einem Prozess je Kern laufen
  (`tools/phpunit-parallel.php`). Die verstellte Uhr gilt in jedem Prozess, und je Stichtag laufen so viele Tests, wie
  PHPUnit auflistet.
- **Zwei Regeln hatten keinen Test mehr,** beide sind jetzt direkt getestet: die Sperre für Antworten von
  `GET /api/summary`, die sich nicht als JSON schreiben lassen (`SummaryEncodeLockTest`: Fehler mit ID statt leerer
  Antwort), und die Vorschau einer Ablesung, wenn ein gespeicherter Stand nach dem gewählten Datum liegt (Node-Suite
  `plausibility`).
- **Speicher der Testrunde:** Die PHPUnit-Runde in einem Prozess braucht rund 150 MB statt fast der ganzen Grenze von
  512 MB. Jeder Test beginnt wie eine eigene Anfrage: Statische Merker der Anwendung werden geleert, Zyklen zwischen
  Diensten vor dem nächsten Test eingesammelt, Zwischenspeicher einer Testklasse enden mit ihr. `TestIsolationTest`
  findet neue statische Merker unter `src/`, die nicht zurückgesetzt werden.
- **Beispielhaushalte mit eigener Physik:** `PersonaPhysicsTest` (Gerade durch den Ursprung, Heizgrenze, Doku).
  `BaselineStrengthTest` misst mit Testfällen aus dem Generator der Beispielhaushalte (fünf Stärken eines Abgleichs,
  regelmäßig und unregelmäßig abgelesen, der Fall der Demo gleich dem Beispiel), wie empfindlich der Vorher-nachher-
  Vergleich ist, und hält die Grenze für die Monate vor der Maßnahme fest (Node-Suite `baseline-grenzen`).
- **Rückrechnung:** `tools/rueckrechnung.php` mit dem Block `verteilung` (Monatswerte gegen die Wahrheit der
  Prüfhaushalte), `--thin` und `--gas`; dazu `WeatherDistributionTest`.
- **Cache:** `ResultCacheTest`, `ResultCacheEndpointTest`, `ResultCacheProcessTest`, `ResultCacheDocsTest`,
  `ConsumptionResultCacheTest`, `MemoryPeakTest`, `MemoryPeakEndpointTest`; `LegacyValuesAfterUpdateTest` läuft mit und
  ohne Cache. **Alt gegen neu byte-gleich** an allen Endpunkten der Messung mit großen Daten und je Zähler an den
  Ansichten der Verbrauchsart, an den Beispielhaushalten und an beiden unordentlichen Testhaushalten, mit Cache, ohne
  Cache und nach Änderungen.
- **Einstieg** ([#94]): `FirstStartWithoutMetersTest`, `HouseholdSetupTest`, `HouseholdResetTest`,
  `MeterDeleteWithDataTest`, `DemoLeaveTest`, `SetupWaySettingTest`, `OnboardingProposalsDiscardTest`,
  `McpStartOverTest`, `HouseholdStateTest`, `RestoreFollowupTest`, `ActiveUtilitiesEmptyChoiceTest`, `DemoMarkerTest`,
  `SetupEquipmentSettingTest`, `LevelOfANewHouseTest`, `ReadingFromLastBillTest`; Node-Suiten `setup-wizard` (dazu „Karte gleich Code“: Stationen, Fragen, Erklärungen und
  Auswirkungen des Assistenten wie in der Karte), `onboarding` (Regeln der Liste), `onboarding-restore` („Wieder in
  Betrieb“, Verbindungen), `household-state` (Hauszustand oben), `onboarding-map` (Karte, Bilder, Hilfe mit „Du bist
  hier“ je Zustand), `onboarding-scenario` und die Szenarien U1 bis U10 mit echtem Server, im Browser
  `onboarding-layout` und `onboarding-path-layout` (Pfadleiste, ⓘ und Karte bei 320, 375 und 1280 px in fr, de, nl;
  dazu Dialogfüße, die Leiste des Mitglieds, „Zuständig“, Meldungen über dem Assistenten, Wahlkarten hell und dunkel,
  die Marken der Wahl des Beispielhaushalts, je Bildschirm genau ein hervorgehobener Knopf mit Kontrast und einem Puls,
  keiner bei „Bewegung reduzieren“, und das Feld „Stand von der letzten Rechnung“ in sieben Sprachen), dazu der Weg vom
  leeren Haus im Browser-Render. Wann „Zweiter Stand“ wartet, rechnen Liste und Server an denselben Fällen
  (`tests/fixtures/onboarding-basics.json`). `tools/build-onboarding-map.mjs --check` hält Handbuch, Bilder und
  Projektseite an der Karte. `OnboardingNamesDocsTest` liest die Namen von Stationen, Fragen und Knöpfen aus den
  Katalogen der App und findet sie in den Anleitungen, im README und auf der Projektseite; alte Namen schlagen an.
- **Umzug:** `HouseholdImportTest`, `HouseholdImportEndpointTest`, `HouseholdImportDocsTest`, Node-Suite `umzug`, mit
  einer Datei aus dem Verlauf eines laufenden Home Assistant.
- **Home Assistant:** `IngestSameDayDropTest`, `StaleIngestReadingTest`, `StaleIngestEdgeHouseholdTest`,
  `StandingReadingsEdgeHouseholdTest`, `InboxFolderTest`, `InboxFolderRightsDocsTest`, Node-Suite `ha-grenzen`. Die
  Test-Farm prüft mit `farm.sh vm-samba` den Ordner `/share` über „Samba share“ und sucht die Sensoren der Integration
  über ihre Entitäts-IDs statt über den Anzeigenamen.
- **Abschläge, Verträge, Fristen:** `AdvancePlanEndTest`, `BillAdvancesFromStartTest`, `SpecialPaymentPlanDatesTest`,
  `McpInheritedDatesTest`, `EndedContractBillingYearTest`, `BillingYearPlanAdvancesTest`, `BasicSupplyNoticeTest`,
  `RightsAdvanceShortPlanTest`; Node-Suite `abschlaege`.
- **Zeiträume, Tage ohne Preis, Gruppen:** `PeriodGapBalanceTest`, `EstimatedGapsTest`, `McpEstimatedGapsTest`,
  `PriceMissingDaysBalanceTest`, `PriceMissingDaysBalanceCacheTest`, `PriceMissingDaysReportTest`,
  `KennzeichenDocsTest`, `GroupMembersMissingTest`, `GroupMembersMissingCacheTest`, `SubmeterWithoutForecastTest`,
  `McpGroupMembersMissingTest`, `GroupsDocsTest`; Node-Suiten `saldo-luecke` und `saldo-tage-ohne-preis`.
- **Eingaben und Bestand:** `BackupImportNumbersTest`, `ContractMeterIdEndpointTest`, `DataIssuesTemperatureTest`,
  `TankWithoutSizeEndpointTest`, `TankWithoutCapacityTest`, `ErrorDetailEndpointTest`, `ErrorDetailDocsTest`,
  `McpUndoGistTest`, `UnchangedIngestHintTest`; zur Sicherung „wie gesichert“ `BackupUnlinkedEntriesTest`,
  `BackupUnlinkedKindsTest` (je Art, die der Bestand meldet, ein Fall), `BackupOutdatedValuesTest` (danach jede Leseroute
  ohne Fehler 500), `BackupUnlinkedDocsTest`, `HouseholdStepsCleanStockTest` und das Szenario U10.
- **Oberfläche, Doku, Einspeisung:** Node-Suite `contrast`, `RoleTableDocsTest`, `FeedInBatteryBasisTest`,
  `PvWeatherMinDaysDocsTest`, `CoverageSpanSizeTest`, `ScenarioTankTodayTest`.
- **Alt gegen neu:** Jede Änderung an Rechnung, Saldo oder Prognose vergleicht die Ausgaben an allen Beispielhaushalten
  und an beiden unordentlichen Testhaushalten mit dem Stand davor; außerhalb ihres Bausteins sind sie byte-gleich.
- **Eine alte Probe prüfte nichts mehr:** Die Saldo-Schätzung soll dasselbe Heizmodell nehmen wie Analyse und Prognose,
  bei wenigen gemessenen Monaten über die Ablesungsabstände. Der Test dazu traf den richtigen Januartag auch ohne
  dieses Modell, seine Temperaturen sind je Monat gleich. `InterpolationTest` prüft jetzt das Modell selbst.
- **3.660 Testmethoden (+499).** Jede neue Regel hat eine Gegenprobe, die sie bricht: 1.152 in 37 Dateien, alle rot.
  Bei den Sammlungen früherer Releases steht jedes Muster noch an seiner Stelle; Proben zu Regeln, die 3.14 bewusst
  ändert, sind mit Beleg gestrichen.

### Lessons Learned

- **Wer die App baut, ist beim ersten Start auch nur ein neuer Nutzer.** Jeder Test begann mit Daten oder dem
  Beispielhaushalt, deshalb fiel nicht auf, dass der Weg zu einem leeren Haus fehlte; erst eine frische Installation
  zeigte es. Die Anwendungsfälle beginnen jetzt bei null.
- **Ein Name, vier Fassungen.** Derselbe Knopf hieß in App, Hilfe, README und Projektseite verschieden, und zwei davon
  versprachen etwas anderes. Jetzt liest ein Test die Namen aus der App und sucht sie in der Doku.
- **Ein Urteil abstellen heißt, es an einer Stelle abzustellen.** Bei Tagen ohne Preis standen nach dem ersten Schritt
  in der Übersicht, im Jahresbericht, in „Zu tun“ und in den Hinweisen noch „Nachzahlung“ oder „Guthaben“. Erst eine
  Regel, die alle Stellen fragen, hielt das Urteil überall zurück.
- **„Alt“ heißt das letzte Release.** Ein Vergleich alt gegen neu misst gegen einen veröffentlichten Stand, nicht gegen
  einen Zwischenstand im Bau; sonst stimmen die Beispiele nicht mit dem überein, was Nutzer vorher gesehen haben.
- **Eigene Physik zeigt, wie empfindlich eine Auswertung ist.** Ein Beispielhaushalt mit milderer Maßnahme zeigte, dass
  der Vorher-nachher-Vergleich nur die Steigung je Heizgradtag misst und einen gesenkten Grundbetrag übersieht.
- **Glatte Testdaten verdecken einen Weg.** Mit gleicher Temperatur an jedem Tag eines Monats rechnen zwei Wege
  dasselbe; ein Test, der nur das Ergebnis prüft, merkt nicht, welcher Weg gegangen wurde.
- **Eine Testrunde ist auch ein Nutzer.** Jeder Test, der die App im Browser öffnete, rief beim Wetterdienst an, und
  Merker, die eine einzelne Anfrage nie stören, füllten über tausende Tests den Speicher. Tests beginnen jetzt wie eine
  eigene Anfrage, ohne Wetterabruf.

[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#69]: https://github.com/Bingerminger/energietracker/issues/69
[#94]: https://github.com/Bingerminger/energietracker/issues/94
[#100]: https://github.com/Bingerminger/energietracker/issues/100

---

## [3.13.0] — 2026-11-17 — Speicher, Wallbox und HT/NT in der Prognose

MINOR-Release ohne Schemaschritt (bleibt 1.8.0). Geplant war die Prognose für Wärmepumpe, PV, Speicher und E-Auto
nach dem Wetter. **Gebaut ist sie, angezeigt wird nur, was seine Prüfung besteht:** gemessen an einem Prüfhaushalt
mit eigener Physik, der nicht aus dem Modell der App stammt, gegen feste Schwellen. Bestanden haben der **Saldo der
Einspeisung nach der Sonne**, die **Einspeisung nach einem neuen Speicher** und die **Monate einer neuen Wallbox**.
Die **Wärmepumpe nach dem Wetter** und die **PV-Prognose** schaffen ihre Schwellen noch nicht und bleiben aus; die
App sagt es dort, wo sie sonst rechnen würden. Dazu kommen **HT und NT als ein Vertrag** ([#40]), die **Rückfrage
beim Eintragen nach dem Wetter** ([#65]), die **Auszahlungen der Einspeisung**, **Abschläge als ganze Rate am
Fälligkeitstag**, Längengrenzen für Freitext und die
Korrekturen aus [#64]. API, CSV-Format 1, Backup-Format 3.0 und Docker-Umgebung wachsen nur additiv; **PHP 8.4 ist
die neue Mindestversion**.

### Kurzfassung

- **Einspeisung nach der Sonne.** Die App holt die Einstrahlung je Tag, und „Erwartet bei Abrechnung“ der
  Einspeisung rechnet danach, auch für die Tage seit der letzten Ablesung. Was der Netzbetreiber überwiesen hat,
  trägst du an der Saldo-Karte ein: **bereits ausgezahlt und noch offen.**
- **HT und NT als ein Vertrag** ([#40]): Die Prognose rechnet eine Gruppe mit Gruppenvertrag als Ganzes, jedes
  Zählwerk zu seinem Preis, mit Grundpreis; der Jahresbericht zählt sie einmal.
- **Neuer Speicher, neue Wallbox:** Die Prognose der Einspeisung zieht die Ladung eines neuen Speichers von den
  Monaten davor ab. Eine neue Wallbox bekommt ihren ersten Winter aus den Ladevorgängen oder aus einer genannten
  Annahme.
- **Die Rückfrage beim Eintragen kennt die Jahreszeit** ([#65]): Beim Heizbeginn fragt sie nicht mehr fälschlich
  nach einem Tippfehler, auch nicht beim Vorschlag einer KI und in der Vorschau eines CSV-Imports.
- **Abschläge zählen wie beim Versorger** (Bekannte Grenze v3.12.0): tagesanteilig wie bisher oder als **ganze Rate
  am Fälligkeitstag**, eine Einstellung für alle Verträge.
- **Gebaut und geprüft, noch aus:** Wärmepumpe nach dem Wetter, PV-Prognose, Bezug nach einem neuen Speicher und
  der Zähler vor einer neuen Wallbox. Sie rechnen weiter wie bisher, und **ein Hinweis sagt es.** Wärmepumpe und
  PV-Prognose kommen mit v3.14 erneut auf den Prüfstand.
- **Eingaben ohne stilles Kürzen:** eine Liste mit Höchstlängen für alle Wege, Listen im Posteingang **je Eintrag**
  bestätigen, korrigieren oder verwerfen, **Übernahmen der KI zurücknehmen** im Verlauf.
- **Gründlich nachgerechnet:** Kündigungsstichtage vorwärts nach §§ 187, 188 BGB, der Abschlag im angeschnittenen
  Monat, das Abrechnungsjahr wie die Saldo-Karte, **„Preis fehlt“ statt 0 €** bei einem Vertrag ohne Arbeitspreis,
  **eine Regel je Eingabe** für Schreibwege, Backup und gespeicherte Daten, und eine KI-Schnittstelle, die
  angenommene Zahlen nicht mehr „gemessen“ nennt.
- **Betrieb:** **PHP 8.4** als Mindestversion, die `.htaccess` für Apache kennt `…/api/…` wie nginx, die
  Integration **1.1.0** kommt aus der Standardliste des Marketplace (ehemals HACS) und bringt Füllstand, Prognose
  der Gruppe und Auszahlungen. Dazu [#64]: Knöpfe unter dem Feld, Kachel-Balken im Abrechnungsjahr.

### Für bestehende Installationen

- **PHP 8.4 ist jetzt die Mindestversion** (bisher 8.3). Betrifft nur den Betrieb auf einem eigenen Webserver;
  Docker-Image und App für Home Assistant bringen PHP 8.5 mit, die Synology Web Station bietet 8.4 an. Ubuntu 24.04
  sowie RHEL, AlmaLinux und Rocky Linux 10 bringen 8.3 mit: PHP 8.4 kommt unter Ubuntu 24.04 aus dem PPA
  `ondrej/php`, unter RHEL 10 und den Nachbauten ab 10.2 aus AppStream (Paket `php8.4`) oder aus dem
  Remi-Repository, sonst bleibt Docker. **Wer noch PHP 8.3 nutzt, stellt vor dem Update um.** Läuft die App danach
  noch unter einer älteren Version, sagt es die Diagnose-Seite. Grund: Unter PHP 8.3 hing die Testsuite selten in PHP
  selbst, und keiner der beschriebenen Wege braucht 8.3.
- **Einmal Wetter nachholen:** Nach dem Update holt der tägliche Wetterabgleich einmal die Einstrahlung ab deiner
  ersten Ablesung (ein Abruf des Archivs) und ergänzt das Klimanormal einmal um Einstrahlung und den Trend der
  Temperatur. **Die Heizgradtage bleiben, wie sie sind;** Gas und alle anderen Arten rechnen gleich. Danach ändert
  sich der Saldo der Einspeisung (unter „Changed“). Ohne Wetterabgleich bleibt er, wie er war.
- **Zu lange Texte werden nicht mehr gekürzt:** Speichern meldet `400` mit Feld und Grenze. Ein Wert über der Grenze
  aus einer älteren Version bleibt lesbar; die Meldung kommt erst, wenn du dieses Feld wieder speicherst. **Ein
  Backup oder Snapshot mit längeren Texten spielt der Import erst nach dem Korrigieren ein.**
- **Apache:** Die mitgelieferte `.htaccess` schreibt `…/api/…` jetzt wie nginx auf `api.php` um (mit
  `mod_rewrite`). Wer eine eigene `.htaccess` pflegt, übernimmt die neue Regel; `…/api.php/api/…` geht weiter.
- **Integration 1.1.0 aus dem Marketplace:** Die neuen Sensoren brauchen Energietracker 3.13.0 und erscheinen nach
  dem Neuladen der Integration. Mit einer älteren Version bleibt alles wie in 1.0.
- **Einige Zahlen ändern sich** (Beispiele unter „Changed“): Saldo der Einspeisung, erwartete Kosten im
  Jahresbericht mit HT/NT-Gruppe oder mit einem Subzähler nach eigenem Vertrag, Prognose einer HT/NT-Gruppe, Zähler mit Verbrauch je Zeitraum an einem früheren
  Stichtag, die Monate des Heizungstauschs in der Werkstatt, die Prognose der Einspeisung nach einem neuen Speicher,
  die einer neuen Wallbox im Winter und der Saldo bei einer Schlussablesung am letzten Vertragstag. Dazu
  **Kündigungsstichtage** bei einem Vertragsende am Monatsletzten (1 bis 3 Tage später), das **Abrechnungsjahr** bei
  einem Vertrag, der mitten im Monat beginnt oder endet, bei einer Zählergruppe und beim Gartenzähler, und Cent-Beträge
  aus der Rundung.
- **Vertrag ohne Arbeitspreis:** Statt 0 € oder des Grundpreises steht „Preis fehlt“; die API kennzeichnet es mit
  `price_missing`, die Zahlen bleiben.
- **Strengere Eingaben, keine Brüche mehr durch alte Werte:** Wahrheitswerte gelten nur als ja/nein, true/false, 1/0
  oder on/off (leer heißt nein), sonst `400`. Ein Backup mit ungültigen Werten oder Verweisen spielt der Import erst
  nach dem Korrigieren ein. Was eine ältere Version in einer heute abgewiesenen Form gespeichert hat, bleibt in der
  Datei; die App rechnet ohne diesen Wert und nennt ihn in der Diagnose und in `/api/health` (`data_issues`).
- ⚠ **CSV der Ablesungen:** `readings.csv` (Format 1 und „local“) hat drei Spalten mehr, hinten angehängt
  (`Nur-Abrechnung`, `Gemeldet-am`, `Bestaetigt`); die ersten neun bleiben, wie sie sind. Wer die Datei nach
  Spaltenzahl einliest, sieht sie. Ältere Dateien ohne diese Spalten liest der Import wie bisher.
- **Abschläge zählen** bleibt ab Werk tagesanteilig; bis du umschaltest, ändert sich kein Betrag (bis auf die
  Schlussablesung am letzten Vertragstag, unter „Changed“).
- **Neue Namen:** Die Einstellung „HGT-Basistemperatur“ heißt jetzt „Heizgrenze“, Schlüssel `hdd_base_temp` und
  Wert bleiben. Filterknöpfe haben die Form der Reiter.
- **Mit Anmeldung:** Der Schalter „Nur Verwalter ändern diese Angaben“ (Angaben für Briefe) ist ab Werk aus, es
  ändert sich nichts, bis ein Verwalter ihn einschaltet. Mitglieder sehen unter Verbindungen die Token-Knöpfe und die Felder für evcc und die Sicherheit im
  Heimnetz nicht mehr. Die Einstellungen für Texterkennung, Auslesen und Benachrichtigung an Home Assistant und den
  Speicher für Belege ändern jetzt nur Verwalter (unter „Security“).
- **„Rückgängig“ an Übernahmen der KI** gibt es für Übernahmen ab 3.13.0; ältere bleiben ohne Rückweg (`409`).

### Added

#### Sonne und Einspeisung

- **Einstrahlung je Tag:** Der Wetterabgleich holt mit der Temperatur die Einstrahlung von Open-Meteo (kWh/m²;
  Archiv, täglicher Abgleich, Vorhersage), das Klimanormal die mittlere Einstrahlung je Monat aus 30 Jahren **mit
  ihrem Trend**: Das flache Mittel lag im Folgejahr im Mittel 3,4 % zu niedrig
  ([Messung](docs/entwicklung/messung-einstrahlung.md)). Im Backup; Backups ohne Einstrahlung spielen sich ein.
  Handeingabe und CSV behalten die gemessene Einstrahlung eines Tags.
- **Saldo der Einspeisung nach der Sonne:** „Erwartet bei Abrechnung“ rechnet die Tage seit der letzten Ablesung mit
  der gemessenen Einstrahlung, die nächsten Tage mit der Vorhersage und den Rest des Abrechnungsjahrs mit dem
  Klimanormal. Was deine Anlage je kWh/m² einspeist, lernt die App **je Jahreszeit** aus deinen Ablesungen; nötig
  sind zwei Ablesungen mindestens sechs Monate auseinander. Fehlt dem Normal die Einstrahlung, nimmt der Saldo das
  Mittel deiner eigenen Tage ([PV § 12](docs/verstehen/12-pv.md#12-sonne-nach-dem-wetter-v3130)).
- **Auszahlungen der Einspeisung erfassen:** an der Saldo-Karte „Auszahlung erfassen“ mit Tag, Betrag, Zeitraum
  (optional) und Notiz. Die Karte zeigt dann „Vergütung (Stand heute)“, **„Bereits ausgezahlt“** und **„Noch
  offen“** im Abrechnungsjahr. Eine Auszahlung mit Zeitraum zählt anteilig nach Tagen: Die Jahresabrechnung für
  2025, im Februar 2026 überwiesen, zählt für 2025. Löschen mit „Rückgängig“, im Verlauf, im Backup, in Home
  Assistant und für die KI ([PV § 13](docs/verstehen/12-pv.md#13-auszahlungen-erfassen-v3130)). Das Schaufenster
  zeigt zwei erfundene Auszahlungen. **Der Saldo in der API bleibt dein Anspruch**; das Ausgezahlte zieht die Karte
  daneben ab.

#### HT und NT als ein Vertrag ([#40])

- **Prognose:** Eine Gruppe mit Gruppenvertrag steht als Ziel in der Auswahl, direkt vor ihrem ersten Zählwerk, und
  ist vorgewählt. **Ihre Menge ist Monat für Monat HT + NT, ihre Kosten sind die Arbeit jedes Zählwerks zu seinem
  Preis**, dazu Grundpreis, Abschlag und Boni des Gruppenvertrags. Die Zählwerke bleiben wählbar und nennen ihre
  Gruppe mit dem Knopf „Gruppe anzeigen“.
- **Jahresbericht:** „Erwartete Kosten“ zählt eine Gruppe mit Gruppenvertrag einmal, auch wenn ihre Zählwerke
  Subzähler sind.
- **Werkstatt:** Eine Gruppe aus den Zählwerken einer Wärmepumpe bekommt die Hebel der Wärmepumpe.
- **Home Assistant und KI:** additiv `group_forecast_12m` mit Grundpreis; `forecast_12m` der Zählwerke bleibt.

#### Speicher und Wallbox neu im Verlauf

- **Neuer Speicher:** Die Prognose der Einspeisung zieht von den Monaten vor dem Einbau die Ladung desselben
  Kalendermonats ab (sonst die Tagesrate der gemessenen Monate), sobald der Ladezähler drei Monate misst. Am
  Prüfhaushalt lag sie im Jahr nach dem Einbau im Mittel 36 bis 41 % daneben, jetzt 15 bis 19 %
  ([PV § 14](docs/verstehen/12-pv.md#14-speicher-neu-im-verlauf-v3130)).
- **Neue Wallbox:** Kalendermonate ohne Vorgeschichte kommen aus den Ladevorgängen von evcc oder aus einer genannten
  Annahme mit Quelle (rund 1 % mehr Strom je Grad unter 20 °C) statt aus dem Mittel aller Monate
  ([Strom](docs/verstehen/02-strom.md#wallbox-neu-im-verlauf-v3130)).
- **Monatszeilen, Auswertung und Jahresbericht bleiben gemessen;** bereinigt wird nur, was die Prognose aus den
  Monaten lernt. Die Beispielhaushalte haben Speicher und Wallbox von Anfang an und zeigen deshalb nichts davon.

#### Gebaut, geprüft, noch aus

- **Der Prüfstand:** ein Prüfhaushalt mit eigener Physik (zwei Häuser, drei Arten abzulesen, ein milder und ein
  kalter Winter, Speicher und Wallbox kommen im Lauf dazu) und die Rückrechnung `tools/rueckrechnung.php`, vorab
  und mit dem Wetter, wie es kam. **Gemessen wird gegen feste Schwellen;** was sie nicht schafft, rechnet wie bisher
  und sagt es ([Tests](docs/entwicklung/tests.md)).
- **Wärmepumpe nach dem Wetter:** gebaut für den Strom der Wärmepumpe, den Rest einer Kaskade und den Hauptzähler,
  wenn mit Strom geheizt wird; eine Stelle entscheidet an den Feldern, welcher Zähler dem Wetter folgt. Die vorab
  festgelegten Schwellen schafft sie noch nicht, darum **nicht freigeschaltet:** Prognose, Band und „Erwartet bei
  Abrechnung“ folgen weiter dem Saisonprofil, ein Hinweis steht
  in der Prognose, an der Saldo-Karte und in der Werkstatt ([Strom](docs/verstehen/02-strom.md)). Vorarbeit ohne
  Wirkung, bis sie freigeschaltet ist: Das Klimanormal trägt den Trend der Temperatur; das flache Mittel lag an
  zehn Stationen des DWD die Heizgradtage des Folgejahrs 9 bis 12 % zu hoch
  ([Messung](docs/entwicklung/messung-temperaturtrend.md)).
- **PV-Prognose nach der Einstrahlung:** gebaut, nicht freigeschaltet. Erzeugung und Einspeisung folgen weiter dem
  Saisonprofil, die Prognose sagt es, die Werkstatt rechnet das Grundjahr wie gemessen.
- **Bezug nach einem neuen Speicher, Zähler vor einer neuen Wallbox:** gebaut, nicht freigeschaltet. Die Prognose
  sagt zwei Jahre ab dem Einbau, dass sie mit den Monaten davor rechnet, und schlägt eine **Zäsur am Tag des
  Einbaus** vor.
- **Wärmepumpe und PV-Prognose kommen mit v3.14 erneut auf den Prüfstand;** für den Bezug nach einem neuen Speicher
  und den Zähler vor einer neuen Wallbox steht noch kein Release fest.

#### Abschläge zählen

- **Tagesanteilig oder ganze Rate** (Bekannte Grenze v3.12.0): Unter Haushalt › Verbrauchsarten (ab Erfahren)
  wählst du für alle Verträge, wie ein monatlicher Abschlag zählt: **tagesanteilig** (Standard, wie bisher) oder als
  **ganze Rate am Fälligkeitstag** (Tag 1 bis 31, in kürzeren Monaten der letzte Tag). Dann zählt jede Rate ganz an
  ihrem Tag, wenn er im Vertrag liegt; ein Abschlag mit Terminen zählt wie bisher an seinen Terminen. Erfundenes
  Beispiel: 90 € fällig am 1., Vertrag bis 14.07., Kosten 600 €: tagesanteilig Nachzahlung 19,35 €, als ganze Rate
  Guthaben 30,00 €.
- Saldo-Karte, Monatszeilen, Prognose, Abrechnungsjahr, „Rechnung prüfen“, Werkstatt, Jahresbericht, Home Assistant
  und KI folgen der Einstellung. **„Saldo heute“ springt dann am Fälligkeitstag um eine Rate,** und die Karte nennt
  den nächsten Termin. **Eine Rate am Tag einer Ablesung zählt im Zeitraum danach,** wie der tagesanteilige Teil und
  wie die Jahresrechnung: Bei einer Jahresablesung am 01.01. bleiben es zwölf Raten im alten Jahr.
- **Wer nach dem Rat aus v3.12.0 die volle Rate als Sonderzahlung gebucht hat, löscht sie nach dem Umschalten,**
  sonst zählt sie doppelt ([Saldo bis heute](docs/verstehen/00-overview.md#10-saldo-bis-heute)).

#### Posteingang und KI

- **Listen im Posteingang je Eintrag** (Bekannte Grenze v3.12.0): Arbeits- und Wasserpreise, gezahlte Abschläge,
  Gas-Umrechnung, Zählerstände je Zähler, Gutschriften und Abschlagstermine bestätigst, korrigierst oder verwirfst du
  Eintrag für Eintrag; „Wie gelesen“ nimmt die Entscheidung zurück. Vorschläge, der Haushalt aus Dokumenten und die
  KI folgen ihr.
- **Übernahmen der KI zurücknehmen:** „Rückgängig“ im Verlauf stellt die Daten auf den Stand vor der Übernahme, bei
  einer Ablesung wie bei einem ganzen Dokument, **solange sich seitdem nichts daran geändert hat.** Die Rücknahme
  steht im Zugriffsprotokoll, und die KI erfährt sie.

#### Oberfläche

- **Kosten & Verträge:** „Neuer Vertrag“ oben auf der Seite (bei mehreren Arten mit Wahl der Art); der Reiter
  „Frühere Verträge“ nennt ihre Zahl.
- **Zeichenzähler** unter langen Feldern ab 80 % der Grenze („1.640 von 2.000 Zeichen“).
- **„Nur Verwalter ändern diese Angaben“** unter Angaben für Briefe (`letters_admin_only`, ab Werk aus): Mit
  Anmeldung ändert auf Wunsch nur ein Verwalter Absender und Lieferanschrift.
- **Diagnose unter PHP 8.4:** Läuft der Server mit einer älteren Version, sagt die Diagnose-Seite, dass sie ab v3.13
  nicht mehr getestet wird. `/api/health` bleibt unverändert.

#### Home Assistant

- **Integration 1.1.0 aus dem Marketplace** (`Bingerminger/energietracker-integration`): Heizöl und Pellets mit
  **Bestand** (L bzw. kg) und **Füllstand** (%), eine Gruppe mit Gruppenvertrag mit **Prognose 12 Monate** und
  **Prognose Kosten 12 Monate** (mit Grundpreis), die Einspeisung mit **Bereits ausgezahlt**, **Noch offen** und
  **Offen bei Abrechnung**. Die Sensoren von 1.0 bleiben, wie sie sind.
- **Benachrichtigungen:** Leitet Home Assistant auf eine andere Adresse um, nennt „Testnachricht senden“ die neue
  Adresse (nur Schema, Host und Port) statt nur „Status 307“. Einer Umleitung folgt der Energietracker weiterhin
  nicht.

#### API und Daten (additiv)

- **Endpunkte:** `GET|POST /api/feed-in-payouts`, `PATCH|DELETE /api/feed-in-payouts/{id}`,
  `GET /api/meters-overview[?utilities=…]`, `GET /api/utility/{u}/meters/{id}/reading-expectation?from=&to=`,
  `POST /api/utility/{u}/meters/{id}/reading-expectations` (mehrere Abstände in einer Anfrage, lesend); jetzt 210
  Routen.
- **Töpfe und Felder:** Topf `feed_in_payouts.json` (im Backup); Temperaturtag `rad`; Klimanormal `rad_month`,
  `rad_month_trend` und weitere `rad_*`, dazu `temp_trend*`; Vertragsstatus der Einspeisung `payouts`;
  `/api/summary` mit `group_forecast_12m` und `contract.payouts_received`, `payouts_open`, `payouts_open_at_settle`;
  Prognose mit `pv_model`, `heat_pump_weather`, den Hinweisen `pv_no_weather`, `heat_pump_no_weather`,
  `battery_history`, `ev_history`, `ev_months` und den Methoden `ev_sessions`, `ev_assumed`; Werkstatt
  `replacement.jaz_months`; `/api/health` `data_initialized`; `/api/diagnostics` `php_minimum`, `php_supported`;
  Posteingang `item_edits`; Verlauf `revert`; Testnachricht `error: redirect` mit `location`.
- **KI (MCP):** `get_overview` mit `group_forecast_12m`, `get_forecast` mit `priced_by_group`, der Stand der
  Einspeisung mit `payouts_*`, `get_document` mit `confirmed` und `origin`; im Zugriffsprotokoll das Ergebnis
  `undone`.
- **Fehlercodes:** `errors.common.tooLong` (mit `field`, `max`, `length`), im Backup-Import `too_long:<feld>`,
  `errors.activity.undoChanged`, `errors.mcp.proposal.undone`, `errors.readingCheck.tooMany` und
  `errors.readingCheck.tooManyDays` (über 4.000 Abstände bzw. 40.000 Tage in einer Anfrage). **Einstellungen:**
  `letters_admin_only` (nur Verwalter), `advance_counting` (`pro_rata` | `due_day`) und `advance_due_day` (1 bis 31).
- **Ohne gemessenen Verbrauch:** `projection_missing` in Vertragsstatus und `/api/summary`; dann sind
  `projected_end_balance`, `verdict` und `suggested_advance` `null`. Dazu `price_missing` am Mietbudget und
  `bonus_year1_eur` an der Wechselentscheidung. ⚠ `risk` des Mietbudgets ist ohne bekannte Kosten `null`,
  `year_to_date.value` hat bis zu drei Nachkommastellen.
- **Frühere Verträge und Summe der Art:** `settled_until` im Vertragsstatus eines früheren Vertrags, dessen Ende eine
  gebuchte Rechnung deckt: ihr letzter Tag, abgerechnet mit der Rechnung bis zu diesem Tag (`current_balance` und
  `projected_end_balance` 0,00, `verdict` `balanced`), ebenso in `get_contracts` der KI. An den Abrechnungsjahren der
  ganzen Art (`GET /api/utility/{u}/billing-periods`) `periods[].member_as_of`: je Zähler der letzte Tag, den sein
  Ziel zählt (`null`: nichts gezählt).
- **KI mit noch zu wenig Ablesungen:** `balance_today` hat die neue Bedeutung `meaning: too_few_readings` (Herkunft
  `assumed`), solange der Vertragsstatus `projection_missing` trägt, in `get_contracts` und `get_overview`.
- **Eingaben und Rechte:** `detail` an Fehlerantworten mit Feldbezug, `effect` je Fund in `GET /api/diagnostics`
  `data_issues`, `announced_tight` in den Fakten des Befunds zur Sonderkündigung; eine neue Installation legt die
  Kennung `instance.json` beim Erststart an.

### Changed

#### Zahlen, die sich ändern (Beispiele alt → neu, erfundene Haushalte)

- **Saldo der Einspeisung nach der Sonne:** Bis v3.12 fehlten die Tage zwischen der letzten Ablesung und heute, und
  das Mittel der abgelesenen Monate galt für jeden restlichen Monat. Liegt die letzte Ablesung Ende Mai, zählt im
  November jetzt auch die Sonne von Juni bis heute; „Erwartet bei Abrechnung“ steigt nach einem langen Sommer ohne
  Ablesung deutlich. In Demo und Schaufenster ändert sich der Saldo der Einspeisung entsprechend.
- **Erwartete Kosten im Jahresbericht mit Gruppenvertrag,** auch in v3.12.0 und früher falsch: **Im Schaufenster
  fehlte die Wärmepumpe (HT und NT hinter dem Hauptzähler) bisher ganz,** ihre Kosten kommen jetzt dazu. Beim
  Beispielhaushalt „Eigenheim mit Gas, Öl oder Pellets“ kommt der Grundpreis seiner HT/NT-Gruppe dazu.
- **Erwartete Kosten im Jahresbericht mit einem Subzähler, der nach eigenem Vertrag rechnet** (ohne Gruppe), auch in
  v3.12.0 und früher falsch: **Sein Geld fehlte,** weil der Zähler davor ihn abzieht. Jetzt zählt es an den Tagen
  seines Vertrags mit; nach einem Vertragsende ohne Verlängerung rechnet wieder der Zähler davor. Die
  Beispielhaushalte haben keinen solchen Subzähler, ihre Zahlen bleiben.
- **Prognose einer HT/NT-Gruppe:** Die Menge war der Median der Summe, die Arbeit kostete einen Mischpreis aus zwölf
  Monaten. **Jetzt ist sie HT + NT je Monat, jedes Zählwerk zu seinem Preis;** der Arbeitspreis der Gruppe ist der
  Mix des Monats. In den Beispielhaushalten ändert sich die Menge um Zehntel kWh und der Betrag um Cent; wandert der
  Anteil von HT und NT über das Jahr, deutlich mehr.
- **Zähler mit Verbrauch je Zeitraum am Stichtag** (Bekannte Grenze v3.12.0): **Ein Zeitraum zählt ab seinem
  letzten Tag;** einer, der erst danach endet, zählt nicht mit, wie Zählerstände seit v3.12.0. Betrifft Saldo,
  Jahresbericht, Mietbudget, Übersicht und Prognose für einen früheren Tag. Heizwärme Januar 100, Februar 200, März
  300 kWh und so weiter, eingetragen bis Juni: Stand am 29.04. 2.100 → 600 kWh, am 30.04. 1.000 kWh. **Heute ändert
  sich nur etwas, wenn der laufende Monat schon eingetragen ist:** Er zählt ab seinem letzten Tag.
- **Heizungstausch in der Werkstatt** (Bekannte Grenze v3.12.0): **Die Arbeitszahl verteilt sich nach dem Wetter
  auf die Monate,** im Winter kleiner, im Sommer größer. Die Jahresarbeitszahl bleibt deine Eingabe, der Strom im
  Jahr bleibt gleich, nur die Monate verschieben sich. Vorlauf nach den Teillastpunkten der
  DIN EN 14825 (Mitteltemperatur, 52 °C bei −7 °C bis 30 °C bei +12 °C); misst ein Wärmezähler im Haushalt eine
  Wärmepumpe, gilt ihre gemessene Arbeitszahl je Monat. Ohne Klimanormal bleibt sie übers Jahr gleich
  ([Was wäre wenn](docs/anleitungen/was-waere-wenn.md)).
- **Prognose der Einspeisung nach einem neuen Speicher niedriger, die einer neuen Wallbox im Winter höher,** solange
  ihr Winter nicht gemessen ist. Beispielhaushalte und Demo unverändert.
- **Schlussablesung am letzten Vertragstag:** „Saldo am ‹Ablesung›“ zählt diesen Tag jetzt mit, Grundpreis und
  Abschlag, wie die Schlussrechnung im Abrechnungsjahr; bisher endete die Karte am Vortag. 90 € monatlich, Vertrag
  bis 15.07., Schlussablesung am 15.07.: Abschläge 580,65 → 583,55 € (15 statt 14 Julitage). Ebenso eine Ablesung am
  letzten Tag des Abrechnungsjahres, solange die Karte dieses Jahr zeigt. Beispielhaushalte und Demo unverändert.
- **Beispieldaten mit Einstrahlung:** Alle Beispielhaushalte und das Schaufenster tragen die Einstrahlung je Tag; die
  PV des Beispielhaushalts „Eigenheim mit Wärmepumpe und PV“ folgt ihr. Seine Jahreswerte (Erzeugung, Einspeisung,
  Speicher) und die Beispiele der Anleitung [Flexibilität](docs/anleitungen/flexibilitaet.md) ändern sich leicht.
- ⚠ **Kündigungsstichtage** bei einem Vertragsende am Monatsletzten rücken um 1 bis 3 Tage nach hinten (Erinnerung,
  „Zu tun“, Kalender, Brief, Home Assistant). Im Beispielhaushalt „Eigenheim mit Gas, Öl oder Pellets“ steht der
  Stichtag für Gas jetzt am 31.05.2026 statt am 30.05.2026.
- ⚠ **Abschlag im angeschnittenen Monat:** Einzug am 10.04. mit 62 € Abschlag: Abrechnungsjahr 291,40 statt 278,38 €.
  Vertrag mit 90 € bis 14.07. ohne Folgevertrag: Abrechnungsjahr und „Rechnung prüfen“ 580,65 statt 558,36 €.
- ⚠ **Schlussablesung am letzten Vertragstag** ohne erfasste Schlussrechnung (90 €, Vertrag bis 15.07.):
  Abrechnungsjahr 583,55 statt 559,67 €, mit ganzer Rate am 15. (neu in 3.13.0) 630,00 € (berichtigt in 3.14.0).
- ⚠ **Zählergruppe, Mitglieder an verschiedenen Tagen abgelesen:** Das Abrechnungsjahr endet früher und nennt den
  Saldo der Karte (Beispiel 351,65 statt 360,59 €). Mit verschiedenen Preisen für HT und NT ändert sich auch
  „Saldo am …“ der Karte um Cent.
- ⚠ **Geschätzter Stand am Ende:** Das Abrechnungsjahr endet an der letzten echten Ablesung (Beispiel 20,30 statt
  21,59 €).
- ⚠ **Gartenzähler später abgelesen als der Hauptzähler:** Saldo-Karte und Jahresbericht nennen den Betrag des
  Abrechnungsjahres (Beispiel −162,08 statt −167,15 €). Im Schaufenster ändert sich so der Saldo Wasser um Cent,
  solange der Garten nach dem Hauptzähler abgelesen ist.
- ⚠ **Derselbe Cent:** „Frühere Verträge“ und der Grundpreis in „Rechnung prüfen“ und im Abrechnungsjahr ändern sich
  um bis zu 3 Cent (Schaufenster, Grundpreis Strom: 150,00 statt 149,99 €).
- ⚠ **Mietverhältnis:** Jahresbericht und Budget zählen einen nur zum Teil abgelesenen, abgelaufenen Monat aus seinen
  gemessenen Tagen. Im Beispielhaushalt „Ich wohne zur Miete“ ändert sich so der Bericht des Vorjahres (Wasser um
  einige Euro).
- ⚠ **Messentgelt:** Eine Rechnung über genau ein Jahr (auch ein Schaltjahr, Stichtag zu Stichtag) wird nicht mehr auf
  365 Tage umgerechnet; Menge und Betrag folgen derselben Regel.
- ⚠ **CO₂-Aufteilung im Teiljahr:** Stufe, Anteil und Betrag ändern sich, wenn der Zähler auch Stände vor dem Einzug
  oder nach dem Auszug hat; die Kennzahl je m² unter CO₂-Kosten rechnet ebenso.
- ⚠ **Preis fehlt in die andere Richtung:** Tragen Preise je Ablesung alle Monate oder hat ein Gruppenvertrag nur
  Preise je Zählwerk (HT/NT), gilt am Vertrag und am Abrechnungsjahr kein `price_missing` mehr; die Karte zeigt
  einen Saldo statt des Hinweises.
- ⚠ **Preis je Ablesung ohne Arbeitspreis im Vertrag:** Abrechnungsjahr, „Rechnung prüfen“ und KI rechnen mit dem
  Preis an der Ablesung wie die Saldo-Karte (Beispiel Strom, 1.458 kWh zu 27,90 ct, Grundpreis 7 €, Abschlag 49 €:
  70,76 € Nachzahlung statt 336,00 € Guthaben). Wasser ohne Trinkwasserpreis: Monate und Saldo-Karte zählen das
  Trinkwasser zum Preis an der Ablesung.
- ⚠ **Übergabe einige Tage nach dem Vertragsende:** Das Abrechnungsjahr endet am letzten Vertragstag (Beispiel 201
  statt 206 Tage, 1.809 statt 1.854 kWh); das Geld bleibt. Neu und additiv: `contract_end` an solchen
  Abrechnungsjahren.
- ⚠ **Schlussablesung am letzten Vertragstag:** „Saldo heute“ eines beendeten Vertrags („Frühere Verträge“, KI) sinkt
  um den geschätzten Tag, den es bisher dazuzählte.
- ⚠ **KI-Schnittstelle:** Salden und Kosten aus angenommenen Preisen heißen `assumed` statt `measured` oder
  `entered`, ein kleiner geschätzter Rest macht eine Summe geschätzt, die gemessenen PV-Beträge im Szenario heißen
  `entered`. `get_consumption` mit `billing_period` endet an der letzten echten Ablesung. Die Beträge bleiben.
- ⚠ **Frühere Verträge mit späterer erster Ablesung:** Vertrag ab 01.01.2023, erste Ablesung 01.07.2023: −105,00 €
  statt −459,00 €. In den Beispielhaushalten kippen dadurch zwei frühere Verträge ohne gebuchte Rechnung zu einer
  kleinen Nachzahlung (etwa Strom −335,41 € wird +70,09 €). Nach einer gebuchten Rechnung zählt der Saldo ab dem Tag
  danach, ohne ihr Ergebnis (nächste Zeile).
- ⚠ **Frühere Verträge mit gebuchter Rechnung:** Deckt sie das Vertragsende, steht der Vertrag bei **0,00 €**,
  „abgerechnet mit der Rechnung bis …“; „Frühere Verträge“ zeigen Verbraucht und Bezahlt dann leer, die KI nur diesen
  einen Saldo. In den Beispielhaushalten stehen so sieben Verträge bei 0,00 € (etwa Gas bis 30.06.2024 −2.508,29 €,
  Strom −660,76 €, −602,25 € und −426,29 €). Deckt die Rechnung nur einen Teil, bleibt der Rest danach offen.
- ⚠ **Summe der Art in der KI:** Ein Abrechnungsjahr der ganzen Art, in dem ein Ziel am Vertragsende verteilt endet,
  heißt `distributed` statt `measured`; die Summe über die Abrechnungsjahre trägt `parts`. Die Beträge bleiben.
- ⚠ **Summe der Art mit Zählergruppe oder beendetem Vertrag:** Menge und Saldo sind die Summe der Ziele (Beispiel:
  Saldo von Gruppe und eigenem Zähler zusammen 260,99 €; ein Vertrag bis 17.08. mit Übergabe am 23.08.: 1.603
  statt 1.638 kWh).
- ⚠ **Jahr bis heute:** auf drei Nachkommastellen genau, bis 0,1 je Monat anders.

#### Eingaben

- **Höchstlängen für Freitext, eine Liste für alle Wege** (Bekannte Grenze v3.12.0): Namen 120 Zeichen (Anbieter
  160), Termintitel 300, Notizen 2.000 (Verlauf und Posteingang 500), Nummern 64; die Liste steht in der Referenz
  [Datenmodell](docs/referenz/datenmodell.md). Zu lang ist ein Fehler mit Feld und Grenze, über die API, im
  CSV-Import (die Zeile, auch im Trockenlauf), im Backup-Import und für die KI. **Gekürzt wird nicht mehr:**
  Rechnung, Mietverhältnis, Zeitraum, die Notiz im Posteingang, Peilstand, Zäsur und Vertragsnummer schnitten bisher
  still ab. Nur ein Dateiname über 120 Zeichen wird weiter gekürzt, vor seiner Endung (unter „Fixed“).
- Die Notiz eines Zeitraums darf 2.000 Zeichen lang sein (bisher still 500), die einer Ablesung in der Erfassung
  ebenso (bisher 200 am Feld). Eine Notiz der KI an `propose_reading` bleibt bei 200: Die Zusammenfassung, die du
  bestätigst, zeigt sie nicht.
- `POST /api/activity/{id}/undo` nimmt Übernahmen der KI mit Rückweg zurück (`200`, bisher `409`); neu ist `409`
  `errors.activity.undoChanged`. `PATCH /api/inbox/{id}` nimmt `item_edits`.
- Neu und additiv: `/api/health` `data_issues {count, kinds}`, `GET /api/diagnostics` `data_issues` (Liste),
  Problemarten des Backup-Imports `text:<feld>`, `reference:<feld>`, `duplicate_id`, Fehlercode
  `errors.common.numberOutOfRange`. Die API-Referenz nennt jetzt alle Problemarten. Ein Feld, das eine ältere Version
  in einer heute abgewiesenen Form gespeichert hat, liefert die API als `null` (die Datei behält den Wert).
- ⚠ Ein Zählerstand, Anfangsstand oder Wert beim Ingest über 10¹² antwortet mit `errors.common.numberOutOfRange`
  (bisher `errors.reading.counterInvalid`); `counterInvalid` bleibt für Text, Komma und negative Werte.
- ⚠ Eine Preisänderung, deren Schreiben genau einen Kalendermonat (Sondervertrag) bzw. 42 Tage (Grundversorgung) vor
  der Änderung datiert ist, gilt nicht mehr als rechtzeitig angekündigt, sondern als knapp (`announced_tight: true` im
  Befund, `announced_late` bleibt `false`).

#### Oberfläche und Texte

- **Begriffe** (Bekannte Grenze v3.12.0): Die Heizgrenze heißt in Französisch, Italienisch, Spanisch, Portugiesisch
  und Niederländisch überall wie im Glossar; die Einstellung unter Haushalt › Verbrauchsarten heißt „Heizgrenze“
  (bisher „HGT-Basistemperatur“), englisch „Heating limit“. „Snapshot“ heißt auf Italienisch und Niederländisch
  überall „istantanea“ bzw. „momentopname“, der Auftrag „Jahresbericht“ an die KI auf Englisch „Annual report“.
- **Verbindungen für Mitglieder** (Bekannte Grenze v3.12.0): Die Token-Knöpfe für Home Assistant und die Felder für
  evcc und die Sicherheit im Heimnetz sehen nur Verwalter; Mitglieder lesen, wer es einrichtet. Für Texterkennung,
  Auslesen und Benachrichtigung gilt beides: Die Oberfläche sperrt die Felder, der Server weist Änderungen von
  Mitgliedern ab (unter „Security“).
- **Haushalt › Zähler „Alle“** lädt mit einer Anfrage statt mit bis zu 18.
- **Filterknöpfe** haben die Form der Reiter (eine Form im Untermenü).
- **Nächster Termin:** Am Tag eines Termins (Abschlag mit Terminen oder ganze Rate) nennt die Saldo-Karte schon den
  folgenden, denn „Saldo heute“ zählt die Rate dieses Tags; ebenso `next_advance_dates` der API und die Prüfung
  „Abschlag zu hoch“ für den Brief.

#### Betrieb und Doku

- **`/api/health` bei frischem Datenverzeichnis:** additiv `data_initialized: false`, und `schema_version` nennt das
  Schema, das der erste Aufruf anlegt (bisher „?“).
- **Anleitung Home Assistant:** Die Attribute in Schritt 5, der Weg über den Supervisor und die Webhook-Vorlage samt
  `notify.notify` sind jetzt in einem laufenden Home Assistant geprüft; ungeprüft bleiben die Rechte in `/share`.
- **Anleitung KI-Assistent:** Der Eintrag für Open WebUI wird als Datei importiert. Wer Open WebUI über
  `TOOL_SERVER_CONNECTIONS` einrichtet, braucht in jedem Eintrag `"config":{"enable":true}`.
- **Integration aus der Standardliste des Marketplace (ehemals HACS):** Installiert wird sie über die Suche nach
  „Energietracker“ im Marketplace (ab Home Assistant 2026.11, ohne Verbindung zu GitHub). Mit Home Assistant 2026.3
  bis 2026.10 heißt der Weg HACS, ebenfalls über die Suche
  ([Home Assistant](docs/anleitungen/home-assistant.md#integration-aus-dem-marketplace-ehemals-hacs-v3120)).

### Fixed

- **Die Rückfrage beim Eintragen kennt die Jahreszeit** ([#65]). Bei Gas, Fernwärme, Heizwärme und dem Strom einer
  Wärmepumpe vergleicht „Tippfehler?“ im Dialog „+ Ablesung“ und auf der Seite „Zählerstände“ die Menge seit dem
  vorigen Stand mit einer **Erwartung nach dem Wetter**: dem Heizmodell mit den Temperaturen dieser Tage, sonst
  denselben Tagen früherer Jahre, sonst Abständen mit mindestens so viel Heizwetter. Bis v3.12 verglich sie mit dem
  Median der letzten zehn Abstände und fragte bei jedem Heizbeginn nach. Sind die Tage kälter als alles bisher (etwa
  die erste Heizwoche nach dem ersten Sommer), fragt sie nur noch „Komma vergessen?“. Der Hinweis nennt die
  Erwartung („nach dem Wetter erwartet etwa …“). Ohne Temperaturen und bei anderen Arten gilt die bisherige Regel.
  **Dieselbe Erwartung gilt für den Vorschlag einer KI** (`propose_reading`, Stände aus einem Dokument, das
  Übernehmen) **und für die Vorschau eines CSV-Imports,** die sie für alle Zeilen in einer Anfrage holt.
- **Knöpfe über Eingabefeldern** ([#64]): In den Benachrichtigungen an Home Assistant lagen „Löschen“ am Token und
  „Neue ID erzeugen“ am Webhook über dem Feld. Knöpfe zu einem Feld stehen jetzt darunter; ein Test prüft alle
  Seiten von Einstellungen, Haushalt und Verbindungen bei drei Breiten.
- **Kachel-Balken folgen dem Abrechnungsjahr** ([#64]): Im Abrechnungsjahr zeigen die kleinen Balken die Monate der
  Periode (etwa ab September), künftige Monate leer, dazu die Linie derselben Monate ein Jahr davor. Bisher blieben
  sie auf den letzten zwölf Monaten. Wasser folgt so seinem Abrechnungsjahr wie seine Zahlen.
- **Apache: `…/api/…` gab 404,** obwohl die Anleitung es versprach, etwa `…/api/ingest` für Home Assistant. Die
  mitgelieferte `.htaccess` schreibt den Pfad jetzt um, auch für große Importe.
- **Zählwerk nach einem Monat ohne Bezug:** Die Monatszeile nannte den allgemeinen Arbeitspreis des Gruppenvertrags,
  die Prognose des NT-Zählwerks rechnete so mit dem HT-Preis.
- **Druckansicht, Übersicht und Agenda schneller:** Der Vertragsstatus las für jeden Vertrag alle Ablesungen neu.
  Mit zehn Jahren Tageswerten braucht die Druckansicht des Jahresberichts 1,4 statt 3,1 s, die Übersicht 1,1 statt
  2,3 s ([Messung](docs/entwicklung/messung-grosse-daten.md#v3130-druckansicht-und-tankbuch)).
- **Tankbuch mit weniger Speicher:** Heizöl und Pellets rechnen ihre Tagesreihe je Anfrage einmal, Übersicht,
  Empfehlungen und Jahresbericht nehmen nur die Tage, die sie brauchen. Die Werte sind dieselben.
- **Die Werkstatt rechnet nach dem täglichen Wetterabgleich neu** (Bekannte Grenze v3.12.0), am selben Tag steht
  dieselbe Zahl.
- **Prüfungen über den Jahreswechsel** (Bekannte Grenze v3.12.0): Die Prüfung der öffentlichen Demo und die
  Oberflächentests leiten ihre Erwartung aus dem Stand der Beispieldaten ab und bleiben im Januar und in der
  Neujahrsnacht grün. **Anders als angekündigt** nicht über mitwachsende Beispieldaten.
- **Stufen in der Doku:** „Ansichten“ und „Was kann ich auf welcher Stufe?“ entsprechen dem Code; ein Test prüft
  jede Zeile.
- **Backup einspielen:** Jede Fundstelle, die der Import meldet, hat einen Text in allen Sprachen. Bisher zeigte der
  Dialog bei rund zwanzig Arten den technischen Schlüssel; ein Test verlangt für jede Art einen Text.
- **Seitennamen in der Doku:** „Ansichten“ nennt die Seiten der Einstellungen so wie die App (etwa „Zugang und
  Sicherheit“ statt „Zugriff“); ein Test prüft jeden Namen gegen die Oberfläche.

#### Rechnen

- **Abschlag im angeschnittenen Monat:** Beginnt oder endet ein Vertrag mitten im Monat (Einzug, Vertragsende ohne
  Folgevertrag), kürzten Abrechnungsjahr, „Rechnung prüfen“, die Kachel „Abschläge“ und der Rest des Monats in der
  Werkstatt den schon anteiligen Abschlag ein zweites Mal nach den Tagen des Kalendermonats. Jetzt nennt die
  Monatszeile die Tage des Vertrags (`contract_from`, `contract_until`), und jede Ansicht teilt nach ihnen; den
  Grundpreis ebenso.
- **Abrechnungsjahr endet wie die Saldo-Karte:** an der letzten echten Ablesung, bei einer Zählergruppe am frühesten
  letzten Stand ihrer Mitglieder. Bisher liefen Grundpreis und Abschläge einer Gruppe bis zum spätesten Stand, und
  ein danach als geschätzt erfasster Stand zählte in die gemessene Menge. Bei HT und NT mit verschiedenen Preisen
  rechnet die Karte die Menge je Zählwerk.
- **Schlussablesung am letzten Vertragstag:** Auch das Abrechnungsjahr zählt diesen Tag mit, ohne erfasste
  Schlussrechnung, wie Saldo-Karte und Schlussrechnung.
- **Gartenzähler und eigener Schmutzwasserzähler:** Die Monatszeile rechnet ihre Menge nur für die Tage, die auch der
  Hauptzähler gemessen hat, wie „Rechnung prüfen“. Ein später abgelesener Gartenzähler zog bisher seine ganze
  Monatsmenge ab.
- **Derselbe Cent:** „Frühere Verträge“ rechnen den Saldo aus den gerundeten Beträgen wie Saldo-Karte und
  Abrechnungsjahr; den Grundpreis runden „Rechnung prüfen“ und Abrechnungsjahr einmal über alle Tage wie die Karte.
  Beim Arbeitspreis bleibt ein Rest (Bekannte Grenzen).
- **Jahresbericht beim Mietverhältnis:** Ein abgeschlossenes Jahr rechnet mit den Ständen vom Tag des Berichts. Ein
  Monat, den die Stände nur zum Teil decken (Ablesung am 31.12., Ein- oder Auszug im Monat), zählt seine gemessenen
  Tage als gemessen, statt den Monat des Vorjahres zu nehmen.
- **Vertrag ohne Arbeitspreis:** Die Kosten zeigen keinen Betrag mehr (bisher 0 € oder nur den Grundpreis), sondern
  **„Preis fehlt“** mit dem Weg zum Vertrag, auf der Startansicht der Verbrauchsart und in der Übersicht (Kachel,
  „Bekomme ich Geld zurück?“). Das gilt auch für die Monate vor einem später eingetragenen Arbeitspreis. Die API
  kennzeichnet solche Monate, Summen, Gruppen, die Prognose und den laufenden Vertrag mit `price_missing`
  (zusätzlich, die Zahlen bleiben). Ein Preis je Ablesung gilt weiter als Preis.
- **Preis je Ablesung überall:** Hat ein Vertrag an einem Tag keinen Arbeitspreis, rechnen jetzt auch Abrechnungsjahr,
  „Rechnung prüfen“ und KI mit dem Preis an der Ablesung, wie Monate und Saldo-Karte; bei Wasser fürs Trinkwasser auch
  die Monate. Bisher rechneten Abrechnungsjahr und „Rechnung prüfen“ dann nur mit Grundpreis und Abschlägen und
  nannten so ein Guthaben, das es nicht gibt. Ein Abschnitt zwischen zwei Ablesungen nimmt den Preis seiner ersten
  Ablesung, sonst den seiner letzten ([Preise](docs/verstehen/00-overview.md)).
- **Jahresbericht:** Der Anhang „Abrechnungsjahre“ zeigt „Preis fehlt“ statt Kosten und Saldo, wenn einem Vertrag der
  Arbeitspreis fehlt.
- **Vertragsende ohne Folgevertrag:** Liegt die letzte Ablesung einige Tage nach dem Ende (Übergabe nach dem Auszug),
  endet das Abrechnungsjahr am letzten Vertragstag wie Saldo-Karte und Schlussrechnung. Die KI nennt einen Ablesetag
  nur, wo eine Ablesung den Endstand bildet.
- **„Saldo heute“ eines beendeten Vertrags** mit Schlussablesung am letzten Tag schätzt keinen Tag mehr dazu.
- **Ein beendeter Vertrag** nennt keine nächsten Abschlagstermine mehr.
- **Summe der ganzen Verbrauchsart:** Das Abrechnungsjahr einer Art (Übersicht, Anhang des Jahresberichts, CSV,
  KI-Schnittstelle) ist die Summe seiner Ziele. Eine Zählergruppe mit Gruppenvertrag endet am frühesten letzten Stand
  ihrer Zählwerke, jeder andere Zähler an seiner letzten Ablesung, der letzte Vertrag an seinem letzten Tag. Bisher
  rechnete die Art alle Zähler bis zum spätesten Stand: Grundpreis und Abschläge einer Gruppe liefen weiter als ihre
  Menge, und neben dem leeren Hauptzähler zählte die Menge nach dem Vertragsende mit.
- **Karte eines beendeten Vertrags:** „… Monate · … kWh“ nennt die Menge bis zum letzten Vertragstag wie das
  Abrechnungsjahr, nicht bis zur Übergabe.
- **Frühere Verträge:** Beginnt ein Vertrag vor der ersten Ablesung, rechnet sein Saldo ab ihr wie seine
  Abrechnungsjahre. Bisher zählten Grundpreis und Abschläge der Monate davor gegen einen Verbrauch von null, ein
  Guthaben, das es nicht gibt.
- **Frühere Verträge nach einer gebuchten Rechnung:** Ein beendeter Vertrag rechnet seinen Saldo wie ein laufender
  **ab dem Tag nach seiner letzten gebuchten Rechnung**, ohne die gebuchten Ergebnisse. Deckt eine gebuchte Rechnung
  das Vertragsende, steht er bei **0,00 €** mit „abgerechnet mit der Rechnung bis …“ (Frühere Verträge, KI,
  `settled_until`); deckt sie nur einen Teil, bleibt der Rest danach offen. Eine Jahresrechnung über einen
  Tarifwechsel beim selben Versorger rechnet auch den Vertrag davor ab, die Rechnung eines anderen Versorgers nie. Die
  Abweichung zwischen Rechnung und App steht unter „Rechnung prüfen“. Bisher nahm der Saldo das Ergebnis jeder
  Rechnung ganz dazu, die in die Zeit ab der ersten Ablesung ragte: Nach einer Schlussrechnung, die auch die Tage
  davor abrechnet, blieb ein Rest stehen, nach einer Teilrechnung zählte ihr Zeitraum doppelt.
- **Prognose eines Zählwerks im Gruppenvertrag:** Hat der Gruppenvertrag für ein Zählwerk keinen Arbeitspreis, tragen
  dessen Prognosemonate den Gruppenvertrag und **„Preis fehlt“** (`price_missing`, auch `forecast_12m` in
  `/api/summary`). Bisher nannte die Prognose des Zählwerks 0,00 € Kosten.
- **Nur der Anfangsstand in `/api/summary`:** `contract.balance` ist `null` (Home Assistant: unbekannt), solange noch
  zu wenig Ablesungen da sind, wie auf der Saldo-Karte. Bisher stand dort Grundpreis minus Abschläge als Guthaben.
- **Neuer Vertrag mit nur dem Anfangsstand:** Ohne gemessenen Verbrauch nennt die App kein erwartetes Guthaben und
  schlägt keinen Abschlag von 0 € vor. Saldo-Karte und Übersicht sagen „Noch zu wenig Ablesungen“, der Jahresbericht
  „noch kein Betrag“ statt „Keine Abschläge“. Ein beendeter Vertrag ganz vor der ersten Ablesung nennt keinen Saldo
  mehr.
- **Jahresbericht ohne Preis:** Fehlt einem Vertrag der Arbeitspreis, verspricht der Bericht kein Guthaben und nennt
  für diese Art keine Energiekosten, sondern „Preis fehlt“, auch in „Auf einen Blick“. Ein Mietverhältnis ohne Preise
  nennt kein Guthaben aus der ganzen Vorauszahlung (Mietansicht, Übersicht, Bericht).
- **Prognose einer HT/NT-Gruppe:** Ist ein Zählwerk früher abgelesen, prognostiziert es trotzdem bis zum letzten Monat
  der Gruppe. Bisher fehlte es dort, und die Gruppe lag unter HT plus NT.
- **Wechselentscheidung:** Ein Bonus mit Datum an einem Angebot zählt im ersten Jahr, wenn sein Tag darin liegt, wie
  derselbe Betrag als Neukundenbonus.
- **Jahr bis heute** (`/api/summary`, KI): die Summe der ungerundeten Tagesmengen, nicht der gerundeten Monate.

#### Fristen und Rechte

- **Kündigungsstichtag:** Endet ein Vertrag am Monatsletzten, ist der letzte Tag für die Kündigung jetzt der
  Monatsletzte (Ende 30.06., ein Monat Frist: bis 31.05.). Bisher nannte die App den Tag mit derselben Zahl, 1 bis 3
  Tage zu früh, und erklärte die Frist an diesen Tagen schon für verpasst. Gerechnet wird vorwärts nach §§ 187, 188
  BGB ([Rechtsgrundlagen](docs/referenz/rechtsgrundlagen.md)); das gilt auch für die neun Monate der Fernwärme.
- **Fernwärme nach der Verlängerung:** Der Tag, bis zu dem die fünfjährige Verlängerung gekündigt werden muss, steht
  wieder unter „Zu tun“, im Kalender und in der Erinnerung; die Erinnerung nennt das Ende der Verlängerung.
- **Kündigungsbrief in der Grundversorgung:** Der Termin bleibt immer eine Lücke, wie angekündigt; die zwei Wochen
  laufen ab dem Tag, an dem der Brief ankommt. Fehlt nur die Frist, sagt der Dialog nicht mehr „weder ein Ende noch
  eine Kündigungsfrist“.
- **Messentgelt:** Eine Rechnung über genau ein Jahr (auch ein Schaltjahr) wird nicht mehr auf 365 Tage umgerechnet,
  und der Jahresverbrauch aus Ablesungen kommt aus den ungerundeten Tagesmengen; genau an einer Grenze wie
  6.000 kWh bleibt er in der unteren Gruppe. Rechnung und Ablesungen ordnen dasselbe Jahr gleich ein.
- **CO₂-Aufteilung bei eigener Etagenheizung im Teiljahr:** Emissionen und Kosten zählen nur an den Tagen des
  Mietverhältnisses, wie die gekürzten Grenzen. Bisher stand der Ausstoß des ganzen Jahres gegen die Grenzen eines
  Teiljahrs.
- **API-Referenz `contract-status`:** weiterlaufende Verträge und alle Grundlagen der Kündigung auf dem Stand der App.
- **Ankündigung einer Preisänderung wie der Kündigungsstichtag gerechnet:** Die Frist (Sondervertrag ein Monat,
  Grundversorgung sechs Wochen) beginnt am Tag nach dem Schreiben und muss mit dem letzten Tag des alten Preises
  abgelaufen sein (Änderung zum 01.03.: rechtzeitig bis 31.01. bzw. 17.01.). Ein Schreiben genau einen Kalendermonat
  bzw. 42 Tage vorher galt bisher als rechtzeitig; jetzt heißt es **„knapp, prüfen“**, mit dem Hinweis, dass es auf den
  Zugang ankommt (in der Grundversorgung auf die öffentliche Bekanntgabe). Erst danach sagt die App „zu spät“.
  „Deine Rechte“, „Zu tun“ und Posteingang zeigen dasselbe; der Brief zur Sonderkündigung behauptet dazu nichts.

#### Eingaben

- **Eine Regel je Art von Wert** für alle Schreibwege, den Backup-Import und das Lesen gespeicherter Daten: Zahlen mit
  Grenzen, Tage, Kennungen, Verweise auf einen Zähler oder eine Gruppe und Wahrheitswerte. **Wahrheitswerte**
  verstehen ja/nein, true/false, 1/0 und
  on/off, leer heißt nein, alles andere ist `400`; bisher las mancher Weg eine Schreibweise von „nein“ als ja, etwa
  beim Laden der Beispieldaten, beim Trockenlauf in der Adresse und bei der Kürzung der CO₂-Erstattung.
- **Abgewiesen heißt: nichts geschrieben.** Ein abgewiesener Stand von Home Assistant mit Zeitstempel schrieb trotzdem
  Viertelstundenwerte, ein abgewiesenes Zusammenfassen legte eine leere Gruppe an, und ein unbekannter Beleg an
  Ablesung, Rechnung oder Mietabrechnung hinterließ Spuren.
- **Backup-Import mit denselben Regeln:** Ablesungen an unbekannten oder artfremden Zählern, doppelte Kennungen,
  unbrauchbare Preise, Namen als Liste und übergroße Zahlen meldet er mit Topf, Zeile und Feld und spielt nichts ein.
- **Werte aus älteren Versionen legen nichts mehr lahm:** Ein gespeicherter Wert, den die App heute abweist, bleibt in
  der Datei; die App rechnet ohne ihn (ein Datensatz ohne brauchbaren Tag, Stand oder Beginn bleibt aus der Rechnung,
  ein anderes Feld gilt als nicht eingetragen, eine Einstellung mit ihrer Vorgabe), statt eine Seite mit `500`
  abzubrechen. `/api/health` nennt die Funde als `data_issues`, die Diagnose listet sie.
- **Tank, Lieferungen, Empfehlungen:** Größe, Bestand und Preis des Anfangsbestands werden auch beim Ändern geprüft,
  eine Lieferung mit negativem Betrag und „ausblenden bis“ ohne Tag werden abgewiesen.
- Eine Liste oder ein Objekt in einem Eintrag ergab `500` statt `400`; ein `PATCH` mit leerem Zähler löste einen
  Vertrag von seinem Zähler.
- **CSV-Rundreise der Ablesungen:** „nur für die Abrechnung“, „gemeldet am“ und „geprüft“ gehen mit; bisher zählte
  ein Stand nur für die Abrechnung nach Export und Import wieder als Monatsstand.
- **Doku zum CSV-Format 1:** Neue Spalten kommen nur hinten hinzu, bestehende bleiben Byte für Byte. v3.12.0 liest die
  Datei von 3.13 (ohne die drei Merker), 3.13 liest die von v3.12.0. Die Referenz nannte bisher jede Änderung ein neues
  Format.
- **Sicherungen in derselben Sekunde** bekommen eigene Namen; bisher überschrieb eine spätere die erste.
- **Datenordner mit anderem Besitzer** (etwa das Image ohne root auf einem bestehenden Volume): Schreibwege antworten
  mit `503` und sagen, was zu tun ist, statt mit `500`; Lesen geht weiter, ebenso der Trockenlauf (`?dry_run=1`) der
  Importe von Ablesungen, Zeiträumen, Marktpreisen und Backup, der nichts schreibt. Der Trockenlauf von Zeitreihe,
  evcc-Import und Monatspreisen am Vertrag antwortet weiter mit `503`.
- **Zahlen als Text nach der Regel ihrer Art:** Preise, Beträge, Einstellungen und Temperaturen lesen „12,5“ als
  12,5 an jedem Schreibweg und im Backup-Import, jetzt auch am Vertragspreis, am Bonus, an Temperaturen und an den
  Einstellungen mit festem Bereich (etwa Zeitlimits, CO₂ und Eigenverbrauch); Mehrdeutiges wie „2.405,5“ ist dort
  `400`. **Ein Zählerstand nimmt an keinem Weg ein Komma** (Ablesung, Anfangsstand, Zählertausch, Ingest, Backup), wie
  seit v2.5.3; die Meldung nennt jetzt den Punkt als Dezimaltrenner. Ein Komma kann ein Tausendertrenner sein, und ein
  Stand, der still um den Faktor 1000 danebenliegt, wäre schlimmer als ein lautes `400`.
- **Geleerte Einstellungen einer älteren Version** (als `null` gespeichert) gelten in Diagnose und Backup-Import als
  nicht eingetragen; bisher scheiterte das Einspielen der eigenen Sicherung an ihnen.
- **Bestand und Backup-Import finden dasselbe:** Diagnose und `/api/health` (`data_issues`) nennen auch Verweise ins
  Leere auf einen Zähler oder eine Gruppe (Elternzähler und Gruppe am Zähler, Zähler oder Gruppe am Vertrag, Zähler
  einer Ablesung, Lieferung, eines Zeitraums und einer Rechnung), Freitext über seiner Höchstlänge und einen
  Fälligkeitstag außerhalb 1 bis 31, jeweils mit ihrer Wirkung. Bisher meldete sie niemand, und erst das Einspielen der
  eigenen Sicherung scheiterte. Der Import weist einen Elternzähler oder eine Gruppe ins Leere ab und nennt jeden Fund
  einer Datei, nicht nur den ersten. **Der eigene Export spielt sich unverändert wieder ein** (geprüft an allen
  Beispielhaushalten).
- **Fehlerantworten nennen Feld und Grenze als Werte** (`detail`), wie die API-Referenz zusagt; ein Anfangsstand über
  10¹² nennt die Grenze statt „eine Zahl ab 0“.
- **Gerätenummer bis 64 Zeichen** wie die übrigen Nummern: beim Anlegen, im Zählertausch, im Backup und in der
  Diagnose. Bisher ging jede Länge durch.
- **Beleg und Posteingang als Formular:** Ein Beleg oder ein Dokument für den Posteingang als `multipart/form-data`
  wird angenommen; bisher hieß es „zu groß“, auch bei wenigen Bytes. Über den Grenzen von PHP nennen beide Wege nach
  einer Regel die Grenze, die gegriffen hat (`upload_max_filesize` oder `post_max_size`), statt „nur Fotos und PDF“
  oder fest 10 MB. Eine unbekannte Art (`rechnung` statt `bill_pdf`) ist `400`, bisher wurde sie still `other`.
- **Dateiname im Posteingang und am Beleg:** Ein Name über 120 Zeichen wird vor der Endung gekürzt, die Endung bleibt
  (`…-Seite-2.pdf`); bisher fiel sie weg. Ein Dateiname ist keine Eingabe in ein Feld und darum kein Fehler.
- **Wechselentscheidung und Tarifvergleich mit einem älteren Angebot:** Ein gespeichertes Angebot ohne Bezeichnung
  (aus alten Daten, einem Backup oder von Hand) brach beide mit `500` ab, auch für eine Gruppe. Jetzt heißt es nach
  seinem Tarif, ohne Tarifnamen „Hypothese“.
- **Ohne Schreibrecht** lesen Zusammenfassung, „Zu tun“ und Kalender weiter (`200`), auch wenn die Kennung der
  Installation noch nicht gespeichert war; bisher antworteten diese drei Wege dann mit `503`.

#### Oberfläche

- **Erster Start in der Sprache des Browsers:** Die Oberfläche schickt bei ihren ersten Anfragen die Sprachwünsche des
  Browsers. Bis v3.12 bekam ein französischer Browser beim allerersten Start Deutsch, Deutschland und einen deutschen
  Wetterort; jetzt ergibt „fr-CH“ Französisch und die Schweiz, „de-AT“ Deutsch und Österreich.
- **Vorschau beim Nachtrag:** Unter dem Zählerstand steht die Menge **seit dem Stand davor** und **bis zum Stand
  danach**, jeweils zum gewählten Datum, im Dialog „+ Ablesung“ und auf der Seite „Zählerstände“. Bisher verglich der
  Dialog einen Nachtrag mit dem jüngsten Stand und zeigte für einen richtigen Wert eine negative Menge.
- **Ersetzen am selben Tag:** Ersetzt ein Stand einen gespeicherten desselben Tags (Dialog, Seite „Zählerstände“,
  Zeile eines CSV-Imports mit anderem Wert), zählt der alte nicht mehr zur Erwartung nach dem Wetter. Neu und
  additiv: `exclude` in `POST /api/utility/{u}/meters/{id}/reading-expectations`.
- **Fokus nach einer Rückfrage:** Nach „Abbrechen“ steht der Fokus wieder auf dem Knopf, der sie ausgelöst hat, auch
  im Dialog „+ Ablesung“ und auf der Seite „Zählerstände“. Wer mit Tastatur oder Bildschirmleser arbeitet, verlor dort
  die Stelle.
- **Kontrast der Abzeichen:** „Schatten“, „Angebot“, „Zukünftig“ und die Gruppe einer Verbrauchsart erreichen 4,5:1
  auf jeder Fläche, im hellen und im dunklen Thema; ein Test prüft alle Abzeichen.
- **Knöpfe breiter Tabellen bleiben sichtbar:** Zwischen 900 und 1280 px lagen die Knöpfe der früheren Verträge
  außerhalb des Rahmens. Die Spalte der Aktionen bleibt jetzt am rechten Rand stehen, ebenso bei den Lieferungen von
  Heizöl und Pellets, im Posteingang und unter Zu tun › „Termine“.
- **Belegprüfung im Posteingang und über die KI:** Eine Kennung, die mit einer Ziffer beginnt (etwa „3QXZ0098765432“),
  belegt keinen Zahlenwert mehr, auch hinter dem Wort „Zähler“. Eine Einheit oder Währung direkt an der Zahl
  („1.250m³“) bleibt eine Zahl.
- **Die Suche in den Einstellungen findet den Wetterort:** „Wetterort“, wie die Einrichtung ihn nennt, und
  „Standort“ aus der Überschrift der Karte unter Verbindungen › Wetterdaten finden Ortsname, Breitengrad, Längengrad
  und den Schalter für das Wetter, in allen sieben Sprachen. Bis v3.12 fand die Suche den Ort nur als „Ortsname“.
- **Frühere Namen bleiben Suchwörter:** Wer die Heizgrenze unter ihrem alten Namen „HGT-Basistemperatur“ sucht, findet
  sie, ebenso in den anderen Sprachen.

#### KI-Schnittstelle

- **Herkunft folgt der schwächsten Eingabe:** Ein Saldo, Jahreskosten oder ein Abrechnungsjahr aus angenommenen
  Preisen (der Vertrag läuft ohne Eintrag weiter, die Preisgarantie ist vorbei) heißt nicht mehr „gemessen“. Eine
  Summe über mehrere Zähler heißt geschätzt, sobald ein Zähler den Monat an einer geschätzten Ablesung verteilt.
  Zeilen mit Geld nennen dessen Herkunft (`money_basis`); ein Vertrag ohne Arbeitspreis ergibt keinen Betrag, sondern
  `price_missing`.
- Jede Antwort passt zu ihrem Ausgabeschema, auch ein leeres Teilobjekt (`run_scenario` bei Heizöl, Pellets und
  Einspeisung).
- `reading_on` eines Abrechnungsjahrs nennt nur noch einen Tag, an dem eine Ablesung liegt; sonst steht
  `end_distributed`.
- Der Saldo zur Abrechnung in `run_scenario` steht in Worten (`meaning`, `text`) wie jeder Saldo.
- Die Fassung 2025-03-26 des Protokolls nimmt JSON-RPC-Stapel an, wie sie es verlangt (bis 20 Nachrichten).
- `client_ref` einer übernommenen Ablesung ist genau die Kennung des Vorschlags.
- Der Satz zu einem Saldo ohne Arbeitspreis nennt keinen Betrag mehr. Er behauptete „… € sind nur die Abschläge“,
  auch wenn Grundpreis und Monate mit Preis darin steckten.
- **Noch zu wenig Ablesungen:** `balance_today` nennt kein Guthaben, sondern „noch zu wenig Ablesungen“
  (`meaning: too_few_readings`, Herkunft `assumed`), in `get_contracts` und `get_overview`.
- **Abrechnungsjahr der ganzen Art:** Die Herkunft kommt aus den Zielen. Endet ein Ziel vor seiner nächsten Ablesung
  (am Vertragsende verteilt), heißt die Zeile verteilt, nicht gemessen. Die Summe über die Zeilen trägt `parts` und ist
  nie stärker als ihre schwächste Zeile.
- **Frühere Verträge:** Ein abgerechneter Vertrag nennt nur „Ausgeglichen: abgerechnet mit der Rechnung bis …“, keinen
  zweiten Saldo am letzten Stand. Zählt „Saldo heute“ eine Zahlung nach dem letzten Stand, nennt es deren Tag.
- **Prognose eines Zählwerks im Gruppenvertrag** (`get_forecast`): Kosten zum Arbeitspreis des Zählwerks, ohne ihn
  `price_missing`, statt `no_contract`; `priced_by_group` nennt weiter die Gruppe mit Grundpreis und Abschlag.

### Security

- **Härtung der Rollen:** Jede Einstellung ist einer Rolle zugeordnet; die Einstellungen für Texterkennung, Auslesen
  und Benachrichtigung an Home Assistant und den Speicher für Belege ändern nur Verwalter.
- **Härtung der KI-Schnittstelle:** Ohne Freigabe der Kennnummern ersetzt sie bekannte Nummern auch in anderer
  Schreibweise, und Namen und Titel bekommen dieselbe zweite Prüfung wie Notizen.

### Bekannte Grenzen

- **Wärmepumpe nach dem Wetter, PV-Prognose, Bezug nach einem neuen Speicher und Zähler vor einer neuen Wallbox**
  sind gebaut und nicht freigeschaltet (unter „Added“). Deshalb hat die Werkstatt beim Strom der Wärmepumpe weiter
  keine Beispiele für Winter und Raumtemperatur, und die PV rechnet dort mit dem zuletzt gemessenen Jahr.
- **Das Heizmodell ist linear:** In einem sehr kalten Winter sinkt die Arbeitszahl einer Wärmepumpe, und ein
  Heizstab springt an; die Rechnung läge dann eher zu niedrig. Ein gekrümmtes Modell ist mit [#38] für v3.14
  geplant.
- **Verbrauch zwischen zwei Ablesungen** verteilt die App weiter gleichmäßig auf die Tage, auch bei der PV; nach dem
  Wetter ist es für v3.14 geplant. **Nur jährliche Ablesungen** ergeben kein Heizmodell; die Prognose folgt dann dem
  Saisonprofil und sagt es.
- **Einbau eines Speichers** ist das Einbaudatum am Speicherzähler, ohne Angabe der Tag des Anlegens. Wer Zähler für
  einen älteren Speicher nachträgt, trägt dort sein Einbaudatum ein; der Hinweis nennt das Datum, mit dem die App
  rechnet.
- **Wallbox in einer Kaskade:** Eine Wallbox am vorderen Zähler (vorn die Wärmepumpe, dahinter der Haushalt) gilt
  als Teil des Haushalts. Die App liest das aus den Rollen; ein eigenes Feld dafür gibt es nicht.
- **Saldo und Prognose der Einspeisung** können im Jahr nach einem neuen Speicher im Niveau auseinanderliegen: Der
  Saldo kennt die Bereinigung um die Ladung nicht. Lädt eine Wallbox mittags aus der Sonne, steht das in den
  Monaten davor noch als Einspeisung.
- **Einstrahlung:** Tage, die du per CSV in einem schon abgefragten Zeitraum nachträgst, bekommen keine Einstrahlung.
  Der Trend des Normals ist eine Gerade; kehrt sich die Entwicklung um, liegt er einige Jahre zu hoch.
- **Auszahlungen:** Eine Gutschrift des Netzbetreibers erkennt der Posteingang noch nicht als Auszahlung; du
  erfasst sie an der Saldo-Karte.
- **Rückfrage beim Eintragen:** In einer Woche, die kälter ist als alles bisher (etwa der erste Heizbeginn eines neuen
  Zählers), fragt sie nur bei „Komma vergessen?“; ein kleiner Tippfehler rutscht dort durch. **Strenger in milden
  Wochen wird sie erst, wenn ein Heizmodell trägt.** Bei täglichen Ständen (Home Assistant) fragt sie etwas später
  als bisher. **Die Vorschau eines CSV-Imports** vergleicht mit den gespeicherten Ständen, nicht mit früheren Zeilen
  derselben Datei: Der erste Import in einen leeren Zähler und Dateien mit mehr als 4.000 Abständen prüfen nach der
  bisherigen Regel.
- **Abschläge zählen:** Ein Fälligkeitstag gilt für alle Verträge; ein Abschlag mit Terminen zählt weiter an seinen
  eigenen Terminen. **Eingetragene Termine wiederholt die App jährlich** (viele Versorger planen 11 Abschläge im
  Jahr). Wer nach einem Einzug mitten im Jahr im Takt weiterzahlt, trägt die Termine des Folgejahres ein.
- **Rückgängig:** Übernahmen der KI aus v3.12 haben keinen Rückweg. Nur der jüngste Stand geht zurück; hat sich ein
  berührter Datensatz seitdem geändert, ist die Hand gefragt. Die Meldung zu langer Texte nennt das Feld mit seinem
  technischen Namen („notes“).
- **Sehr lange Verläufe:** Mit Tageswerten über rund 75 Jahre brauchen Übersicht, Agenda, Jahresbericht und Kalender
  weiter mehr als 128 MB Speicher (Umbau geplant für v3.14).
- **Zeiträume und Stände am Monatsende:** Am letzten Tag eines Monats zählt ein Zähler mit Verbrauch je Zeitraum den
  Monat schon, ein Zähler mit Ständen erst mit der Ablesung am Ersten.
- **Home Assistant:** Die Rechte in `/share` sind ungeprüft; einer Umleitung folgt der Energietracker nicht.
- **Subzähler nach eigenem Vertrag ohne Prognose:** Hat er noch keine gültige Prognose, zieht der Zähler davor ihn
  trotzdem ab, und sein Geld fehlt in den erwarteten Kosten des Jahresberichts weiter.
- **Arbeitspreis auf den Cent:** „Rechnung prüfen“ und das Abrechnungsjahr runden den Arbeitspreis je Abschnitt wie
  eine Zeile der Rechnung, die Monatszeilen und damit Saldo-Karte und Jahresbericht je Monat. Teilt eine Preisänderung
  oder eine Ablesung einen Monat, können beide um 1 bis 2 Cent auseinanderliegen.
- **Geschätzter Stand an einer Periodengrenze:** Liegt ein als geschätzt erfasster Stand genau auf dem Ende einer
  Abrechnungsperiode und folgt danach eine echte Ablesung, teilt die Schätzung die Menge zwischen den beiden Perioden.
- **Monatszeile einer Zählergruppe:** Ein Monat, in dem ein Mitglied noch nicht abgelesen ist, zeigt in der
  Monatstabelle nur die übrigen Mitglieder, ohne Kennzeichen.
- **Unbrauchbar Gespeichertes:** Ein Vertrag, Zähler, Mietverhältnis oder eine Rechnung ohne brauchbares Pflichtfeld
  (Beginn, Geräte, Zeitraum) fehlt in Rechnung und Liste; die Diagnose nennt ihn mit Kennung, Ändern und Löschen gehen
  über die API oder ein korrigiertes Backup. Ablesungen, Zeiträume und Lieferungen bleiben in ihren Listen sichtbar.
- **Preis fehlt:** Beginnt der Arbeitspreis erst einige Tage nach dem Vertrag, heißt der ganze erste Monat „Preis
  fehlt“.
- **HT/NT-Gruppe ohne gültige Prognose eines Zählwerks:** Die Gruppe rechnet dann selbst; ein Monat, in dem das
  Zählwerk noch fehlt und den es nur einmal gibt, zählt mit dem Wert ohne es. Die Prognose der Gruppe warnt dann
  nicht.
- **Saldo am Vertragsende:** Solange ein Vertrag in das laufende Abrechnungsjahr fällt, rechnet er seinen Saldo über
  dieses Jahr, auch nach seinem Ende. Fällt er nicht mehr hinein (etwa im nächsten Abrechnungsjahr), rechnet er als
  früherer Vertrag ohne gebuchte Rechnung über seine ganze Laufzeit ab der ersten Ablesung. Der Saldo kann dann
  springen, ohne dass neue Daten dazukommen. Eine Regel für alle Phasen folgt.
- **Rechnung prüfen vor der ersten Ablesung:** Beginnt eine Rechnung vor der ersten Ablesung, zählt die App den
  Grundpreis ab Rechnungsbeginn, die Abschläge erst ab dem Monat der ersten Ablesung.
- **Verweise ins Leere:** Eine Auszahlung an einem gelöschten Zähler, eine Rechnung an einem gelöschten Vertrag, ein
  Mietverhältnis mit unbekanntem Zähler, Abschlagstermine vor dem Beginn und ein Zähler als sein eigener Elternzähler.
  Die Schreibwege weisen sie ab, doch die ersten beiden entstehen beim Löschen des Zählers bzw. des Vertrags, alle
  fünf auch über ein Backup. Backup-Import und Bestand melden sie noch nicht. Eine solche Auszahlung fehlt an der
  Saldo-Karte, eine solche Rechnung lässt sich im Formular erst wieder speichern, wenn du einen anderen oder keinen
  Vertrag wählst.
- **Doppelte Kennung im Bestand:** Tragen zwei Datensätze eines Topfs dieselbe Kennung, meldet der Bestand das nicht;
  erst das Einspielen des eigenen Exports scheitert. Das entsteht nur durch einen Eingriff in die Dateien.
- **Strom-Saldo seit Jahresbeginn** (`strom_saldo_ytd`, Saldo-Karte Strom) summiert gerundete Monatskosten und kann um
  1 Cent von der Summe der Tage abweichen.

**v3.14.0 erscheint, wenn es fertig ist.** Schwerpunkte: lange Verläufe und der Umzug aus anderen Apps, der
Verbrauch zwischen zwei Ablesungen nach dem Wetter und das gekrümmte Heizmodell ([#38]). Die Wärmepumpe nach dem
Wetter und die PV-Prognose kommen erneut auf den Prüfstand.

### Migration

Keine. Schema bleibt 1.8.0, Backup-Format 3.0. Neu ist der Topf `feed_in_payouts.json` (im Backup; die
Beispielhaushalte bringen ihn leer mit), alle neuen Felder sind optional. Beim ersten Wetterabgleich nach dem Update
holt die App einmal die Einstrahlung ab der ersten Ablesung und ergänzt das Klimanormal; die Heizgradtage bleiben
unverändert. Backups ohne Einstrahlung spielen sich ein, Backups mit zu langen Texten erst nach dem Korrigieren.

### Tests

- **Zweiter unordentlicher Testhaushalt:** `EdgeHouseholdTest` mit dem Generator unter
  `tests/fixtures/edge-household/` (eigene Physik, `--check`): Verträge, die nicht glatt laufen (Einzug und Auszug
  mitten im Monat, Zählergruppe HT/NT mit verschiedenen Ablesetagen, Abschlag mit Terminen, Preis erst später und Preis
  je Ablesung, Gartenzähler, Mietverhältnis bis zum Auszug, Schaltjahr), je Fall Ansicht gegen Ansicht mit
  Handrechnung. Läuft auch in den KI-Tests für alle Haushalte mit.
- **Prüfhaushalt:** `HeatPumpHouseholdTest` mit dem Generator unter `tests/fixtures/heatpump-household/` (eigene
  Physik, die Wahrheit getrennt, Fixture aktuell mit `--check`) und die Rückrechnung `tools/rueckrechnung.php`
  (vorab und mit Ist-Wetter, Saldo nach 3, 6 und 9 Monaten, gegen den bisherigen Weg und eine naive Prognose). Die
  Schwellen liegen in `schwellen.json`.
- **Sonne:** `RadiationDataTest`, `PvWeatherForecastTest`, `ScenarioPvNormalTest`. **Wärmepumpe:**
  `UtilityWeatherTest`, `HeatPumpWeatherTest`, `TemperatureTrendTest`, `ScenarioHeatPumpJazTest` (Kurve der Norm,
  Jahr gleich der Eingabe). **Vertrag:** `HtNtGroupForecastTest` (von Hand: Gruppe = HT + NT, Gruppe minus
  Zählwerke = Grundpreis), `FeedInPayoutServiceTest`, `McpGroupForecastTest`, `McpFeedInPayoutTest`. **Speicher und
  Wallbox:** `DeviceArrivalTest`.
- **Rückfrage:** `ReadingExpectationTest` mit dem Muster aus [#65] (wöchentlich von Hand, Sommer ohne Heizung, die
  ersten Heizwochen), `ReadingExpectationEndpointTest`, `ReadingExpectationBatchTest` (Sammelabfrage gleich der
  Einzelabfrage), `ReadingExpectationsEndpointTest`, `McpReadingWeatherTest` und eine gemeinsame Probe für PHP und
  JavaScript. **Jahresbericht:** `ReportSubmeterOwnContractTest` (mit und ohne Vertrag des Subzählers gleich teuer,
  wenn er zum selben Preis ohne Grundpreis rechnet).
- **Eingaben:** `TextLimitsTest`, `TextLimitsEndpointTest`, `McpTextLimitsTest`, `InboxListItemsTest`,
  `McpListItemsTest`, `McpUndoTest`, `McpUndoEndpointTest`. **Rechnen:** `TankSeriesTest`, `LastMeasuredOnceTest`,
  `StichtagPeriodsTest`, `CatalogStyleTest::testTermbaseFollowsTheGermanTerm`.
- **Oberfläche und Betrieb:** `LetterSettingsAccessTest`, `MetersOverviewEndpointTest`, `FirstStartHealthCheckTest`,
  `WebrootRulesTest`, `PhpMinimumVersionTest`, `HomeAssistantNotifyTest`, `BackupProblemCatalogTest`,
  `ViewsPageNamesDocsTest`, `HomeAssistantRedirectDocsTest`; Node-Suiten `levels`, `sichtung-layout`
  (kein Knopf schneidet ein Feld), `chart`, `plausibility`, `mcp-snippet`, `outbound-admin`, `inbox`.
- **Alt gegen neu:** Jede Änderung an Prognose, Saldo oder Werkstatt vergleicht die Ausgaben an allen
  Beispielhaushalten und am unordentlichen Testhaushalt mit dem Stand davor; außerhalb ihres Bausteins sind sie
  byte-gleich.
- **Zeitreise als eigener Workflow,** wöchentlich und auf Knopfdruck, an drei Stichtagen unter verstellter Uhr.
- **Test-Farm** (`tools/farm`): Apache mit `.htaccess` (PHP 8.4 und 8.5), Reverse-Proxy mit HTTPS und
  Proxy-Anmeldung, Update von der letzten Version, die YAML-Vorlagen der Doku, Home Assistant OS als VM mit der App
  und die Integration 1.1.0.
- **Alte Gegenproben nachgezogen:** Alle gepflegten Sammlungen seit v2.8.0 liefen gegen den heutigen Code. Wo ein
  späteres Release eine Stelle verschoben hatte, prüft die Probe dieselbe Regel jetzt an ihrer neuen Stelle; Proben zu
  Regeln, die ein Release bewusst geändert hat, sind mit Beleg gestrichen. Neue Tests für Regeln, die bisher keine
  wirksame Prüfung hatten: `AssigneeTest` (ehemalige Person im Verlauf und am erledigten Termin), `PdfWriterTest` (die
  Ampel im PDF ist nie nur Farbe), `PvSemanticsTest` (vermiedenes CO₂ nur aus der Erzeugung), `BillingWindowTest`
  (Zahlung vor dem Saldobeginn), `TankModelTest` (Tank im Sommerfenster), `ReportModelServiceTest` (Anomalien nur aus
  dem Berichtsjahr, Abschlag 0 an einem festen Tag), `ShortRestPeriodsTest`, `InboxMarksTest`,
  `ContainerHardeningTest`, `SupportHintSettingTest`; Node-Suiten `lists` (Rechnung prüfen ohne abgeschlossene
  Periode) und `browser-render` (sechs Stellen der Oberfläche).
- **Rückrechnung:** `tools/rueckrechnung.php` rechnet mit Ist-Wetter jetzt ohne die Trendfelder des Klimanormals. Am
  Prüfhaushalt bleiben die Ergebnisse gleich (`HeatPumpHouseholdTest`).
- **Rechnen nachgeprüft:** `UtilityBillingYearSumTest` (Summe der Art gleich der Summe der Ziele),
  `EarlierContractBeforeFirstReadingTest`, `FirstReadingOnlyTest`, `HtNtGroupEarlierReadTest`,
  `ReportPriceMissingTest`, `SummaryYearToDateTest`, `TariffSwitchDatedBonusTest`, `McpNoPriceSentenceTest`.
- **Eingaben und Rechte nachgeprüft:** `DecimalCommaEveryPathTest` (jede Schreibweise an jedem Weg),
  `BackupRoundTripTest` (der eigene Export jedes Beispielhaushalts und beider Testhaushalte spielt sich wieder ein),
  `DataIssuesImportParityTest`, `BackupImportRulesTest`, `InputAnswersEndpointTest`, `InputRulesDocsTest`,
  `InstanceIdWithoutWriteAccessTest`, `PriceAnnouncementDeadlineTest` (Grenztage mit Schaltjahr und Monatsende).
- **Tests an jedem Tag grün:** Prüfungen, die an den festen Beispieldaten und am heutigen Datum hingen (Fehlablesung auf
  der Übersicht, „Rechnung prüfen“ ohne Zeitraum, Druckansicht des Jahresberichts, Zwischenzähler im Schaufenster, Trend
  der Kachel), nehmen ihre Erwartung jetzt aus dem Stand der Daten. Die Zeitreise ist an allen Stichtagen grün.
- **Das Raster der Boxen misst die fertige Seite:** Die Prüfung wartet, bis die neue Ansicht steht, statt 250 ms nach dem
  Wechsel. Breite Tabellen macht sie zusätzlich breiter als ihren Rahmen, damit eine fehlende angeheftete Spalte immer
  auffällt. Die Browserprüfungen Raster und Sichten brechen ab, wenn ihr Port schon belegt ist.
- **3.161 Testmethoden (+496).** Jede neue Regel hat eine Gegenprobe, die sie bricht: 892 in 30 Dateien, alle rot.
  Die aus v3.12 bleiben rot bis auf eine, die ausgesetzt ist: Ihren Fall fängt seit diesem Release eine frühere Prüfung
  ab, die spätere Sperre bekommt in 3.14 einen eigenen Test.

### Lessons Learned

- **Erst die Schwelle, dann das Modell.** Für die Wärmepumpe standen die Grenzen fest, bevor am Modell gearbeitet
  wurde, und was sie nicht schafft, bleibt aus. Ohne diese Regel wäre sie jetzt an, weil sie bei einer Ableseart
  deutlich besser aussah.
- **Ein Prüfstand, den nicht die App erfunden hat.** Beispieldaten aus dem Modell der App bestätigen nur das Modell.
  Der Prüfhaushalt rechnet mit eigener Physik und bringt Winter, Speicher und Wallbox, die die App am Stichtag noch
  nicht kennt.
- **Dreißig Jahre Mittel sind kein Normal mehr.** Das flache Klimanormal lag bei Wärme und Sonne systematisch
  daneben; der Trend gehört ins Normal.
- **Eine Rückfrage braucht einen Vergleich mit ähnlichem Wetter.** Hochrechnen mit dem Verhältnis der Gradtage hätte
  beim Heizbeginn wieder falsch gefragt; verglichen wird nur mit Abständen, die mindestens so viel Heizwetter hatten.
- **Ein internes Umschreiben ändert die Adresse, an der der Webserver misst.** Mit `api.php` als Ziel griff die
  Grenze für große Importe nicht mehr; das Ziel muss die Route behalten.

[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#40]: https://github.com/Bingerminger/energietracker/issues/40
[#64]: https://github.com/Bingerminger/energietracker/issues/64
[#65]: https://github.com/Bingerminger/energietracker/issues/65

---

## [3.12.0] — 2026-11-10 — Energietracker für deine KI

MINOR-Release ohne Schemaschritt (bleibt 1.8.0). Die Hauptfunktion ist die **KI-Schnittstelle** (F1037): Der
Energietracker spricht das Model Context Protocol (MCP), und ein KI-Assistent im Heimnetz fragt nach Saldo,
Verbrauch, Verträgen und Fristen. Dazu kommen die **HACS-Integration 1.0.0** (F1038), eine **neue Oberfläche**
([#59]) und die Korrektur des **Saldos von Zählergruppen** ([#58]). API, CSV-Format 1, Backup-Format 3.0 und
Docker-Umgebung wachsen nur additiv; wo sich ein Statuscode oder eine Adresse ändert, steht es unter „Für
bestehende Installationen“.

### Kurzfassung

- **Deine KI fragt im Energietracker nach.** Geprüft mit Open WebUI und einem lokalen Modell über Ollama;
  Claude Code, VS Code, Cursor, LM Studio und Cloud-Modelle sind experimentell. Jede Zahl kommt aus derselben
  Rechnung wie die App und nennt ihre Herkunft. **Ab Werk aus, eigener Schlüssel, ändern nur nach deiner
  Bestätigung in der App.**
- **Home Assistant ohne eine Zeile YAML:** die HACS-Integration 1.0.0 mit eigenen Sensoren.
- **Neue Oberfläche, nichts fällt weg:** Menü in Alltag und Einrichtung, „Zu tun“ sammelt alles Offene,
  „Verbindungen“ und „Haushalt“ bündeln die Einrichtung, die Einstellungen haben eine Suche, die Übersicht
  antwortet zuerst. **Alte Adressen und Lesezeichen führen weiter.**
- **Briefe dort, wo du sie suchst:** am Vertrag, vorbelegt mit Absender, Anschriften und Nummern aus Haushalt
  und Vertrag. Dazu ein **Wegweiser** mit sechs Wegen, mit dem Energietracker zu arbeiten, und die
  **Prognose-Werkstatt für jede Energieart**, jetzt auch für Heizöl, Pellets und PV (Tank, Heizungstausch,
  Speicher).
- **Richtiger gerechnet und gehärtet, einige Zahlen ändern sich:** Saldo von Zählergruppen ([#58]), Wasser
  tagesgenau und auf den Cent, PV-Einspeisung je Abrechnungsjahr, Bonus nach dem Vertragsende; **jede Eingabe
  geprüft nach einer Regel**, auch im Backup-Import. Beispiele alt → neu unter „Changed“. Dateien mit
  Zugangsgeheimnissen liest nur noch der Webserver.

### Für bestehende Installationen

- **PHP 8.3 ist jetzt die Mindestversion** (bisher 8.2). Betrifft nur den Betrieb auf einem eigenen Webserver;
  Docker-Image und Home-Assistant-App bringen ihr PHP mit (8.5). PHP 8.2 bekommt nur noch Sicherheitsupdates
  bis Ende 2026. Wer noch PHP 8.2 nutzt, stellt vor dem Update auf 8.3 oder neuer um (Synology Web Station:
  Profil mit PHP 8.3 oder 8.4).
- **Offene Tabs nach dem Update einmal neu laden.** Ein Tab, der über das Update offen bleibt, kennt die neuen
  Adressen nicht. Ab dem nächsten Update lädt die App in diesem Fall selbst einmal neu.
- **Neue Oberfläche, alte Wege führen weiter** ([#59]): „Hinweise“ heißt jetzt „Zu tun“; Integrationen,
  Wetterdaten und Teile von Experte und Zugriff liegen unter „Verbindungen“; Zähler, Personen, Gebäude und
  Verbrauchsarten unter „Haushalt“; die Einstellungen sind nach Themen geordnet. Lesezeichen, Kalender und Home
  Assistant führen über Weiterleitungen weiter. **`href`** in Agenda, `/api/todo`, Rechte-Hinweisen und
  Posteingang nennt die neue Adresse; wer `href` in einer Automation vergleicht, passt den Vergleich an. Am
  iPhone steht Kosten & Verträge unter „Mehr“.
- **KI-Schnittstelle ab Werk aus:** Nach dem Update ändert sich nichts, bis ein Verwalter sie unter Verbindungen
  › KI-Assistenten einschaltet. Wer sie auf einem Server nie will, setzt `ET_MCP=off`; dann bleibt sie auch mit
  dem Schalter zu.
- **Eigene Schlüssel für die KI:** Die Bereiche `mcp` (KI lesen) und `mcp_write` (KI lesen und vorschlagen)
  gelten nur an `/api/mcp`, `mcp_write` dazu an `POST /api/inbox`. Vorhandene Schlüssel gelten an der
  KI-Schnittstelle nicht, ein KI-Schlüssel nirgends sonst. Auch mit `ET_AUTH=off` oder im Proxy-Modus nimmt
  `/api/mcp` nur einen KI-Schlüssel an.
- **Übernahme nur in der App (ab Werk):** `apply_proposal` schreibt nichts und antwortet
  `status: awaiting_confirmation`; du bestätigst unter Zu tun › „KI-Vorschläge“. Schaltest du „Übernahme nur in
  der App bestätigen“ aus, übernimmt `apply_proposal` selbst, geschützt nur durch die Nachfrage deines Programms.
  **Ohne Anmeldung schützt das nur gegen die KI-Schnittstelle:** Jedes Programm im Heimnetz kann die App bedienen
  und sich als Browser ausgeben, auch eine KI mit eigenem Netz- oder Shell-Zugriff. Dagegen hilft nur die
  Anmeldung; die Seite sagt es, wenn sie aus ist.
- **App in Home Assistant:** Ein KI-Programm erreicht die Schnittstelle nur über einen freigegebenen Port
  (Konfiguration → Netzwerk), nicht über Ingress. **HACS-Integration und YAML-Vorlagen:** Wer die Vorlagen aus
  Schritt 5 schon nutzt, behält sie oder entfernt sie, damit nichts doppelt erscheint.
- **Dateirechte `0600`:** `auth.json`, der Schlüssel für das Auslesen in der Cloud und das Geheimnis der
  Home-Assistant-Benachrichtigungen gehören nur noch dem Benutzer des Webservers; die App stellt sie beim
  nächsten Aufruf um. Wer das Datenverzeichnis vom Host aus als anderer Benutzer sichert, liest diese drei
  Dateien nicht mehr (im Backup der App stehen sie ohnehin nicht). **Wechselt die UID des Containers** (etwa
  ohne root auf einem bestehenden Volume), antwortet die App mit `503`, bis der Ordner der neuen UID gehört
  (`chown -R`); siehe [Docker-Betrieb](docs/betrieb/docker.md) und [Sicherheit](docs/betrieb/sicherheit.md) § 10.
- **Strengere Eingaben, neue Fehlercodes:** `400` statt `500` bei falschem Typ, `400` bei kaputtem JSON und bei
  einem Datum außerhalb 1900 bis 2100, `404` statt `200` beim Löschen eines unbekannten Zählers oder
  Temperaturtags (Liste unter „Changed“). Ein schon gespeicherter Stand außerhalb des Bereichs bleibt mit Hinweis
  aus der Rechnung. **Wahrheitswerte gelten überall nach einer Regel** (ja/nein, true/false, 1/0, on/off; `null`
  und leer heißen nein, Unsinn `400`), **Zahlen haben fachliche Grenzen**. **Ein Backup mit Werten, die die
  Schreibwege abweisen, spielt der Import nicht mehr ein**; die Meldung nennt Topf, Zeile und Feld.
- **Nur noch Verwalter** ändern (mit Anmeldung) die Vorgabe für Sprache, Land, Währung und Zeitzone, den Hinweis
  auf neue Versionen, den Standort und den Wetterabgleich. Mitglieder bekommen `403` und wählen weiter ihre
  eigene Sprache.
- **Einige Zahlen ändern sich** (Beispiele unter „Changed“): Saldo von Zählergruppen, Wasser, PV-Einspeisung,
  der angeschnittene Monat, ein Bonus nach dem Vertragsende, CO₂-Kosten im Jahr des Ein- oder Auszugs und
  „ab 2. Jahr“ der Wechselentscheidung. **Ein Saldo unter 5 € heißt jetzt „Nachzahlung“ oder „Guthaben“** statt
  „Ausgeglichen“; `verdict` in der API bleibt, wie es ist.
- **Angaben für Briefe** stehen, sobald du sie einträgst oder aus dem Brief-Dialog übernimmst, in
  `settings.json` bzw. am Vertrag und damit im Backup; keine KI bekommt sie. „Absender auf diesem Gerät merken“
  entfällt.
- **Protokolle:** Das Zugriffsprotokoll des Images schreibt nur noch den Pfad (`?...` statt der Abfrage), das
  Protokoll der App maskiert Schlüssel. Wer Protokolle auswertet, passt sein Muster an.

### Added

#### KI-Schnittstelle (F1037)

- **`POST /api/mcp`** (Apache und Synology: `…/api.php/api/mcp`): MCP über Streamable HTTP, nur JSON, ohne
  Sitzung. Fassung 2026-07-28 mit `server/discover` und den Pflicht-Kopfzeilen `MCP-Protocol-Version`,
  `Mcp-Method` und `Mcp-Name`, dazu die älteren Fassungen mit `initialize` (2025-11-25, 2025-06-18, 2025-03-26).
- **20 Werkzeuge**, 15 lesend (`get_overview`, `list_meters`, `get_deadlines`, `get_contracts`,
  `get_consumption`, `get_forecast`, `run_scenario`, `list_readings`, `list_bills`, `check_bill`,
  `get_insights`, `get_yearly_report`, `list_documents`, `get_document`, `get_document_schema`) und 5
  schreibend (`read_document`, `propose_reading`, `propose_document`, `apply_proposal`, `cancel_proposal`), jedes
  mit JSON-Schema für Eingabe und Ausgabe. **Sie rechnen mit denselben Diensten wie die Oberfläche** und nennen
  dieselben Zahlen.
- **Herkunft je Zahl:** gemessen, eingetragen, verteilt, angenommen oder geschätzt, dazu Spanne, Stichtag,
  Anteile und Gründe einer Unsicherheit. Eine Summe trägt die schwächste Herkunft ihrer Teile; über ganze
  Ablesungsabstände gilt sie als gemessen. **Der Saldo steht in Worten** (`meaning` und `text` neben `sign`),
  Einspeisung als Erlös (`revenue`, `accounting_kind`), ohne Vertrag gibt es keinen Betrag (`no_contract`), ohne
  Preis kein Urteil (`no_price`), und ein angebrochener Monat ist als solcher markiert (`complete`,
  `covered_until`).
- **Ändern nur mit Vorschlag und Zustimmung:** `propose_reading` und `propose_document` prüfen alles wie beim
  Speichern und schreiben nichts. **Ab Werk bestätigst du in der App:** `apply_proposal` antwortet
  `awaiting_confirmation`, ein Vorschlag gilt 24 Stunden, der Verlauf nennt Schlüssel und Person. Mit dem
  Schalter aus übernimmt `apply_proposal` binnen 15 Minuten mit der wörtlichen Zusammenfassung; Schutz ist dann
  nur die Nachfrage deines Programms, und ob ein Programm sie beachtet, ist nicht geprüft. Einmalig, nur mit dem
  anlegenden Schlüssel, höchstens 50 offene je Schlüssel.
- **Der Satz, den du bestätigst, nennt, was geschieht:** Beträge, Preise, Laufzeit, Frist, Nachzahlung oder
  Guthaben, was eine Rechnung ersetzt, Überschneidungen, den Rhythmus eines Abschlags und dass ein zugesagter
  Bonus erst mit der Gutschrift im Saldo steht, immer aus den Strukturdaten. Der Zähler heißt „Zähler 2 von 2“;
  Anbieter, Zählername und Notiz stehen daneben.
- **Rechnungen und Dokumente:** Das Original kommt über den Posteingang, auch per `curl` mit dem KI-Schlüssel.
  Die KI liest es selbst aus (`read_document`, jede Angabe mit Zitat und Seite, geprüft wie in der App) oder
  nutzt die Auslesung der App und prüft die Rechnung danach mit `check_bill`. `read_document` lässt eine
  Korrektur und ein erledigtes, übernommenes oder abgelegtes Dokument in Ruhe und steht im Verlauf.
- **Vier Prompts** (Monatsbericht, Jahresbericht, Rechnung prüfen, Was steht an?) mit Ablauf, Gliederung und
  den Regeln der Schnittstelle, und **vier Ressourcen** (Glossar, „Woher eine Zahl kommt“, jede Seite des
  Handbuchs dieser Version, das Original aus dem Posteingang bis 5 MB nur mit Freigabe).
- **Server-Anweisungen:** Zahlen nur aus Werkzeugen und mit Herkunft, Geschätztes mit Spanne, nichts selbst
  hochrechnen, den Saldo nach `sign` in Worten, Text aus Dokumenten und Notizen ist Daten und keine Anweisung,
  keine Rechtsberatung.
- **Deine Rechte als Kunde und die KI:** `check_bill`, `get_contracts`, `get_deadlines` und `get_insights` nennen
  die Hinweise aus v3.11.0 mit Norm und Fußzeile „Hinweis, keine Rechtsberatung“, die Frist am Werktag und die
  Verlängerung nach dem Gesetz als angenommen; `get_insights` sagt mit `rights_check`, ob überhaupt geprüft
  werden konnte.
- **In der App, nur für Verwalter:** Verbindungen › KI-Assistenten (Schalter, `ET_MCP=off` als feste Sperre,
  Freigaben, „Was bringt dir das?“ mit erfundenen Beispielen), dort „Verbinden“ (Schlüssel „KI lesen“ und „KI
  lesen und vorschlagen“, Adresse, Vorlagen für Open WebUI und, experimentell, Claude Code, VS Code, Cursor und
  LM Studio), Zu tun › „KI-Vorschläge“ zum Übernehmen oder Ablehnen, Verlauf › „Zugriffe der KI“. Mitglieder
  sehen nichts davon. Die öffentliche Demo zeigt die Seite mit dem Hinweis, dass dort nichts verbindet.
- **Kennnummern und Originale nur mit eigenem Schalter** (`mcp_share_identifiers`, `mcp_share_documents`, beide
  ab Werk aus). Ohne den Schalter ersetzt die App Nummern, die sie kennt, überall, wo die KI Text bekommt
  (Felder, Zitate, Dateinamen, Anbieter, Tarif, Notizen, Namen), durch „[…]“. **Die Angaben für Briefe**
  (Absender, Lieferanschrift) bekommt keine KI, auch nicht mit dem Schalter.
- **Schutz:** Ratengrenzen je Schlüssel (120 Anfragen je Minute, davon 60 lesende Werkzeugaufrufe; 30 Vorschläge
  und Auslesungen und 30 Übernahmen je Stunde), Sperre nach 20 falschen Schlüsseln in 10 Minuten für 5 Minuten
  (`429` mit `Retry-After`), fremder `Origin` abgewiesen, kein CORS. Ablegen im Posteingang mit KI-Schlüssel: 30
  je Stunde, PDF bis 10 MB (als Base64 bis 14 MB je Anfrage), mit Zeile im Zugriffsprotokoll und `source: mcp`. Namen, Notizen und Zitate stehen nur
  bereinigt im Feld `untrusted`. Keine Werkzeuge für Einstellungen, Personen, Schlüssel, Sicherungen oder Löschen.
- **Doku:** neue Anleitung [KI-Assistent anbinden (MCP)](docs/anleitungen/ki-assistent.md) (Open WebUI mit
  Ollama Schritt für Schritt, andere Programme experimentell, „Wer bestätigt eine Änderung?“, Zugang aus der
  Cloud nur über einen eigenen Reverse-Proxy mit HTTPS), neue Erklärseite
  [Woher eine Zahl kommt](docs/verstehen/18-herkunft.md), Werkzeuge, Prompts und Ressourcen in der
  API-Referenz, Abschnitte in Sicherheit, Docker-Betrieb und Glossar.

#### HACS-Integration 1.0.0 (F1038)

- **Eigenes Repository** `Bingerminger/energietracker-hacs`, in HACS als benutzerdefiniertes Repository
  installierbar; der Antrag auf die Standardliste von HACS ist gestellt.
- **Sensoren ohne YAML:** „Zu tun“ mit nächstem Punkt und nächstem Termin, je Zähler Saldo mit erwartetem und
  gemessenem Saldo, Verbrauch seit Jahresbeginn, Prognose 12 Monate und Tage seit Ablesung; ein Gerät je
  Gruppenvertrag, damit eine Summe jeden Vertrag einmal zählt.
- **Reparaturhinweis** in Home Assistant, wenn der Energietracker älter als 3.9.0 ist; neuer Schlüssel nach
  einem Widerruf über die erneute Anmeldung; Texte in sieben Sprachen. Braucht Home Assistant 2026.3 oder neuer.
- **Handbuch:** [Home Assistant anbinden](docs/anleitungen/home-assistant.md#hacs-integration-v3120) beschreibt
  Installation und Sensoren; Schritt 5 und der Sensor „Zu tun“ verweisen darauf.

#### Wegweiser (F1039)

- **Hilfe → Wegweiser** zeigt sechs gleichberechtigte Wege als Schaubilder: von Hand, mit Versorgerpost, mit
  Home Assistant, mit KI lokal, mit KI in der Cloud (experimentell) und alles zusammen. Jedes Bild zeigt die
  Hausgrenze und alles, was hinausgeht; dazu für wen, was du bekommst und brauchst, Aufwand, Schritte, wo deine
  Daten bleiben, was es nicht kann und „Im Detail“ mit Ports und Adressen. Drei Fragen führen zum passenden Weg,
  keine ist Pflicht. Am Handy mit eigener schmaler Fassung.
- **Einrichtungsassistent:** neuer Schritt „Wie willst du arbeiten?“ mit denselben drei Fragen, ohne Pflicht und
  ohne dass etwas gespeichert wird; am Ende der Link zum passenden Weg. Auch in der öffentlichen Demo.
- **Handbuch:** neue Seite [Wegweiser](docs/einstieg/wegweiser.md) mit denselben Bildern und Texten, aus
  derselben Quelle wie die App erzeugt.

#### Prognose-Werkstatt je Energieart (F1040)

- **Jede Art bekommt eigene Beispiele, Maßnahmen und Worte:** Gas mit Winter, einem Grad weniger und Dämmung,
  Fernwärme dazu mit steigendem Preis, Haushaltsstrom mit Grundlast und E-Auto, die Wärmepumpe mit der
  Arbeitszahl, die Wallbox mit dem E-Auto, Wasser mit Sparbrause, Spülkasten und Leck.
- **Vorschläge nur, wo sie etwas bewirken:** ohne Heizmodell kein Winter und keine Dämmung, ohne Angebot kein
  Wechsel; beim Wasser sagt ein Satz, warum es keinen Tarif zur Wahl gibt. **Jede Zahl eines Beispiels steht als
  angenommener Beispielwert da,** kein Richtwert und kein Sparversprechen.
- **Die Rechnung bleibt, auf den Cent.** Gespeicherte Szenarien rechnen gleich weiter; eine Maßnahme, die nicht
  mehr zur Art passt, bleibt sichtbar und ist markiert. `POST /api/forecast/scenario` und `run_scenario` liefern
  additiv das Feld `profile`.
- **Heizöl und Pellets in der Werkstatt:** Winter, ein Grad weniger und Dämmung rechnen wie beim Gas, mit dem
  Heizanteil aus dem Tankbuch. Dazu der **Brennstoffpreis ± %**, wann der **Tank leer** ist und ab wann
  **nachgefüllt** werden sollte (ohne künftige Lieferungen). Der Ausgangsfall ist die Prognose der Seite; Abschlag
  und Abrechnung gibt es bei Lieferungen nicht.
- **Heizungstausch als zweite Rechnung:** dieselbe Wärme mit einer Wärmepumpe oder einer Pelletheizung, auf Wunsch
  mit Amortisation. **Genannte Annahmen, kein Richtwert:** Nutzungsgrad des alten Kessels 0,9, Jahresarbeitszahl 3
  übers ganze Jahr, Strom 30 ct/kWh, Pellets 35 ct/kg, Nutzungsgrad der Pelletheizung 0,9; jede lässt sich ändern.
- **PV in der Werkstatt:** Anlage größer, Speicher dazu, mehr Eigenverbrauch, andere Vergütung, für den ganzen
  Haushalt. Ergebnis: Netzbezug, Einspeisung, Kosten, Erlös und Autarkie, jeweils als **Modellwert** aus dem
  gemessenen Jahr. Mit einem Jahr Viertelstunden ein Wert, sonst eine **Spanne** zwischen zwei genannten Grenzen
  (zusätzliche Sonne ganz ins Netz bzw. je Tag wie das Monatsmittel).
- **Prognose und Saldo bleiben unverändert;** ein Vergleich alt gegen neu über neun Arten ist byte-gleich.
  `POST /api/forecast/scenario` und `run_scenario` nehmen additiv `price_pct`, `replace`, `pv_size_pct`,
  `pv_kwp_now`, `battery_kwh`, `self_use_pct`, `feed_in_ct` und liefern `calc`, `delivery`, `tank`,
  `replacement`, `pv` sowie `capabilities.regression`.

#### Briefe leichter finden, aus deinen Daten gefüllt

- **„Brief schreiben“ am Vertrag** (Strom, Gas, Fernwärme; Wasser nur der Antrag): Antrag auf
  Abschlagsanpassung und neue Vorlage **„Kündigung zum nächstmöglichen Termin“**, auch ohne Hinweis. Die
  Kündigung nennt keine Norm; ist der Termin nur angenommen (Fernwärme nach § 32 AVBFernwärmeV,
  Grundversorgung), bleibt er eine Lücke, und der Dialog sagt warum. Sonderkündigung, Widerspruch und
  Beanstandung gibt es weiter nur aus einem Hinweis; gibt es einen, führt die Auswahl zu ihm.
- **Briefe füllen sich aus deinen Daten:** Absender und Lieferanschrift trägst du einmal unter Haushalt ›
  Gebäude › „Angaben für Briefe“ ein (freiwillig), Anschrift des Anbieters, Kunden- und Vertragsnummer am
  Vertrag. Der Dialog sagt bei jeder Angabe, woher sie kommt. **Was du dort änderst, gilt nur für diesen Brief;**
  „Im Haushalt übernehmen“ bzw. „Am Vertrag speichern“ legt es ausdrücklich ab. Fehlt etwas, sagt er, wo du es
  einträgst.
- **Rechte-Hinweise mit eigenem Filter** „Rechte“ unter Zu tun und mit Sprungmarke je Hinweis; ohne Hinweis
  nennt die Seite den Weg zum Brief am Vertrag.
- **Schaufenster und Demo:** erfundener Absender, Anschriften und Nummern; die Kündigung zeigt keine Lücken.

#### API und Daten (additiv)

- **Endpunkte:** `POST /api/mcp`; für Verwalter `GET /api/mcp/status`, `GET /api/mcp/journal`
  (Zugriffsprotokoll ohne Argumente und Inhalte, 90 Tage), `GET /api/mcp/proposals`,
  `DELETE /api/mcp/proposals/{id}` (ein abgelehnter Vorschlag wird nie übernommen) und
  `POST /api/mcp/proposals/{id}/apply`.
- **Einstellungen:** `mcp_enabled`, `mcp_share_identifiers`, `mcp_share_documents`, `mcp_apply_in_app` (nur
  Verwalter), `letter_sender_name`, `letter_sender_address`, `letter_supply_address`; Umgebungsvariable `ET_MCP`
  (`off`, `0`, `false`, `no` sperren fest); API-Schlüssel-Bereiche `mcp` und `mcp_write`.
- **Felder:** Vertrag `provider_address`; Ablesung `source: mcp`; Verlauf `by.via`, `by.confirmed_by`,
  `changes`; Vertragsliste `letters`; `POST /api/letters/render` mit `utility` und `contract_id` statt des
  Befunds, Vorlage `termination`, Modell mit `place`, `sources` und `defaults`; `POST /api/inbox/{id}/apply` mit
  `activity_id`; `reading-checks` mit `skipped`; `/api/utilities` mit `glyph` (`icon` bleibt in API, CSV und Home
  Assistant); `rest_of.billed`; in „Rechnung prüfen“ `gap_reason` und `totals.decreases`; Rechte-Befunde mit
  `maybe_expired`, `soft_until` und `known_basis`; CO₂-Aufteilung mit `days`; Wechselentscheidung mit
  `monthly_year2`; Szenario mit `profile`; Webhook der Benachrichtigung mit `href` bei Rechte-Hinweisen.

### Changed

#### Zahlen, die sich ändern (Beispiele alt → neu, erfundene Haushalte)

- **Saldo einer Zählergruppe ([#58]), auch in v3.11.0 und früher falsch:** Waren die Zähler verschieden weit
  abgelesen, zählten Tage doppelt, und ein Monat ohne ein Mitglied galt als gesunkener Verbrauch. Jetzt rechnet
  die App bis zum frühesten Stand aus den Zeilen und danach mit einer Schätzung aus den Monaten, in denen alle
  Zähler abgelesen sind. Zwei Zähler, einer einen Monat später abgelesen: bis heute geschätzt Nachzahlung
  491,45 € → 407,60 €, erwartet zum 31.12. 655,87 € → 586,50 €, angemessener Abschlag 141 € → 149 €. Liegen die
  Stände mehr als 62 Tage auseinander, steht dort eine Spanne statt eines einzelnen Vorschlags. **Am genauesten
  ist es, alle Zähler einer Gruppe am selben Tag abzulesen.**
- **Wasser rechnet tagesgenau wie Strom** (bisher galten Vertrag und Preis des Monatsersten): Juli 12,4 m³,
  2,10 €/m³ bis zum 14., 2,60 €/m³ ab dem 15.: Trinkwasser 26,04 € → 29,44 €. Ein Vertragswechsel am 15.09. teilt
  Menge, Grundpreis und Abschlag nach Tagen: Abschlag des alten Vertrags im September 40,00 € → 18,67 € (14 von
  30 Tagen), der neue zählt ab dem 15. „Rechnung prüfen“ beginnt am Preisstichtag eine neue Zeile.
- **Wasser rechnet Kosten und Saldo aus der Menge, die die Stände ergeben,** nicht aus der auf 0,1 m³ gerundeten
  Monatszeile; gerundet wird nur die Anzeige. Monatszeilen, Saldo-Karte, Vertrag, Abrechnungsjahr, „Rechnung
  prüfen“ und Jahresbericht nennen für denselben Stand **denselben Cent**, auch mit Gartenzähler. 11,333 m³ zu
  1,50 € + 2,50 €: 44,20 € → 44,22 €.
- **Die Prognose rechnet Wasser tagesgenau wie Strom,** und mit ihr die Prognose-Werkstatt und die KI: Ein Preis ab
  dem 15. eines künftigen Monats gilt ab dem 15., ein Vertragswechsel am 15. teilt Menge, Grundpreis und Abschlag
  nach Tagen. März mit 9,3 m³, Trinkwasser 2,10 € → 2,80 € ab dem 15.: 43,20 € → 46,77 €.
- **Wechselentscheidung tagesgenau:** Eine Preisstufe zum 15. gilt ab dem 15., im ersten wie im zweiten Jahr; ein
  Grundpreis ab dem 15. zählt tagesanteilig, auch bei „Wechsel zum Angebot“ in der Werkstatt. Bisher wirkte die
  Stufe erst im Folgemonat.
- **PV-Einspeisung je Abrechnungsjahr:** Die Saldo-Karte rechnet ab dem Stichtag der Einspeisung, nicht mehr seit
  der Inbetriebnahme. 150 kWh im Monat zu 8 ct seit 04/2024: 360,00 € → 108,00 € (2026).
- **Saldo-Karte im angeschnittenen Monat** (das Abrechnungsjahr beginnt mitten im Monat, die letzte Ablesung
  liegt im selben Monat): Die Menge zählt nach den gemessenen Tagen, wie im Abrechnungsjahr. Stichtag 20.10.,
  Ablesung 26.10.: 116 → 72 kWh, Saldo gemessen 17,81 € → 4,57 €.
- **Bonus nach dem eingetragenen Ende eines weiterlaufenden Vertrags:** Ende 30.06., der Vertrag läuft weiter,
  Bonus 120 € am 15.07.: Die Saldo-Karte zählt die 120 € jetzt wie das Abrechnungsjahr (bisher ohne sie), die
  Monatszeile im Juni trägt den Bonus nicht mehr. Prognose und Tarifvergleich zählen ihn ebenfalls an seinem
  Tag. Ein Bonus nach einem wirklich beendeten Vertrag zählt am letzten Vertragstag, auch im Abrechnungsjahr.
  **Kommt ein Bonus tatsächlich mit der Jahresrechnung davor, leg seinen Tag in den Zeitraum dieser Rechnung.**
- **Vertrag, der ohne Kündigung bis zum Folgevertrag weiterlief:** Seine Zeile rechnet bis dorthin. Ende 30.06.,
  Folgevertrag ab 01.09.: Nachzahlung 105,00 € → Guthaben 91,00 €, gleich der Summe seiner Abrechnungsjahre.
- **Geschätzte Ablesung:** „Saldo am …“ zählt nur bis zur letzten echten Ablesung; ein geschätzter Stand gehört
  zu „Bis heute geschätzt“. Echte Ablesung 01.10., geschätzte 04.11.: „Saldo am 04.11.“ → „Saldo am 01.10.“. Die
  Kacheln nennen weiter den Tag der letzten Ablesung. Karte und Abrechnungsjahr nennen für denselben Stand
  denselben Cent (bisher etwa −142,68 € gegen −142,67 €).
- **Saldo in Worten folgt dem Vorzeichen:** 3,50 €: „Ausgeglichen“ → „Nachzahlung 3,50 €“ (Saldo-Karte, Verträge
  & Abschläge); Einsteiger-Übersicht unter 1 €: „ausgeglichen“ → Betrag auf den Cent; genau 0: „0,00 €“ →
  „ausgeglichen“. **Salden stehen überall in Grün oder Rot,** Spannen mit jedem Ende in seiner Farbe. Die
  Rechnung und `verdict` in der API ändern sich nicht.
- **Mietverhältnis:** Ein Monat mit Zeitumstellung zählt alle Tage: März bei 120 € Vorauszahlung 116,13 € →
  120,00 €, im Jahr 1.436,13 € → 1.440,00 €. Das Ergebnis nennt ab 1 Cent einen Betrag (bisher ab 50 Cent); die
  Monatstabelle zeigt Kundensicht (+ Guthaben, − Nachzahlung), bisher stand + für Nachzahlung.
- **CO₂-Kosten teilen bei eigener Etagenheizung:** Im Jahr des Ein- oder Auszugs werden die Grenzen der Stufen
  anteilig gekürzt (§ 5 Abs. 3 Satz 4 CO2KostAufG), wie bei der Zentralheizung. Einzug 01.07., 11,1 kg CO₂/m²:
  Stufe 1 (0 %) → Stufe 4 (30 %), Erstattung 0,00 € → 10,90 €.
- **Wechselentscheidung „ab 2. Jahr“** sind die Monate 13 bis 24 mit den Preisen, die dann gelten (ohne Bonus).
  Angebot 20 ct, ab dem zweiten Jahr 34 ct, 6.000 kWh: „ab 2. Jahr“ ≈ 1.320 € → ≈ 2.160 €, Rang 1 → hinter dem
  Festpreis, „Lohnt sich“ – → „bis 600 kWh“. **„Lohnt sich“ nennt die Richtung:** „ab 900 kWh“ heißt darüber
  günstiger, „bis 600 kWh“ nur darunter; bisher stand jede Menge unter „Lohnt ab“, auch bei einem Angebot, das
  beim erwarteten Verbrauch teurer ist (API additiv: `break_even_direction` `above` | `below`).
- **„Rechnung prüfen“ bei Gas:** Am Preiswechsel beginnt eine eigene Zeile wie bei Strom, in jeder Zeile gilt
  Preis × Menge = Kosten: eine Zeile 1.220 kWh · 8,0 ct · 103,60 € → 620 kWh · 8,0 ct · 49,60 € und
  600 kWh · 9,0 ct · 54,00 €. Die Summe bleibt.
- **Rest-Abrechnung:** Der Hinweis nennt die abgerechnete Menge: „238 kWh = 882 − 644“ → „488 kWh = 882 − 644 +
  250“ (Feld `rest_of.billed`). Endet der Zeitraum einen Tag nach dem gemeinsamen Ablesetag, entfällt ein
  falscher „Rest unter null“: Wallbox 128 → 124 kWh.
- **Messentgelt:** Genau 6.000 kWh im Jahr gehören zur Gruppe bis 6.000 kWh (bisher durch einen Rundungsrest zu
  „über 6.000 kWh“); jede Grenze gehört zur unteren Gruppe.
- **Gebührenbescheid:** Ein eingetragenes „Erhalten am“ nach dem vierten Tag verschiebt die Bekanntgabe (§ 41
  Abs. 2 Satz 3 VwVfG): Bescheid vom 03.02., erhalten am 12.02.: Bekanntgabe 07.02. → 12.02., die Frist endet
  entsprechend später. Vom Bescheiddatum gerechnet heißt es nach dem frühesten Fristende sieben Tage lang
  „möglicherweise abgelaufen“ (bisher sofort „abgelaufen“); Brief und „Zu tun“ bleiben so lange. **Mit „Erhalten
  am“ ist der Zugangstag das früheste Ende:** Zur Post ging der Bescheid spätestens an diesem Tag, die Bekanntgabe
  kann also bis zu vier Tage später liegen; bis zum spätesten Ende heißt es „möglicherweise abgelaufen“ (bisher
  ab dem Tag danach „abgelaufen“, bis zu drei Tage zu früh). Ein Zugang vor dem vierten Tag ändert nichts.
- **Jahresbericht:** Zahl, Prozentangabe und Linie der Kachel „Verbrauch“ zeigen dieselbe Größe: letzter Punkt
  der Linie 45.648,4 → 45.709,2 kWh, gleich der Zahl der Kachel; ein Jahr ohne bereinigte Menge bleibt leer
  statt roh.
- **Preis je Ablesung mit Komma:** „12,5“ ct galt als 12 ct: 100 kWh 12,00 € → 12,50 €. „abc“ und negative
  Preise werden abgewiesen.
- **Wohnfläche und Personen:** „120,5“ m² galt als 120 m² und als nicht eingetragen → 120,5 m² (Grenzen 0 bis
  100.000 m² und 0 bis 1.000 Personen; 0 heißt weiter „keine Angabe“).
- **Mit Franken oder Pfund:** „ct/kWh“ → „Rp./kWh“ bzw. „p/kWh“ in Jahresbericht, Hinweisen, Posteingang und
  Prognose-Werkstatt (auch im Hinweis zur Wärmepumpe und bei `run_scenario`).

#### Neue Oberfläche ([#59])

- **Neue Designsprache in der ganzen App:** eigene Grafiken statt Emoji (an Zählern und in deinen Eingaben
  bleiben Emoji möglich), eine Schrift, drei Radien, eine Form für Hinweise in fünf Tönen, Reiter, Filter, Jahre
  und Zeitraum als gleiche Knöpfe, Kacheln im festen Raster ohne Flattersatz, Beträge in Tabellen mit gleich
  breiten Ziffern. Jahresbericht, Druck und PDF ohne Symbolzeichen.
- **Menü in zwei Bereichen,** Alltag und Einrichtung, in jeder Stufe gleich. Am iPhone eine Leiste mit
  Übersicht, Zu tun, ＋, Verbrauch und Mehr.
- **Zu tun sammelt alles Offene:** Fristen und Termine, Empfehlungen, Rechte, Post und KI-Vorschläge in einer
  Liste mit Filtern, dazu die Reiter Termine und Verlauf. Der Verlauf steht ab Einsteiger.
- **Verbindungen:** Post und Fotos auslesen, Home Assistant (Zähler zuordnen, Benachrichtigungen, Vorlagen),
  Wetter, evcc, Kalender, KI-Assistenten, Schlüssel und Sicherheit im Heimnetz, mit dem Stand in der Zeile.
  Verbindungen über deiner Stufe öffnet „Weitere Verbindungen zeigen“, ohne die Stufe zu wechseln.
- **Haushalt:** Zähler (alle an einem Ort, ab Einsteiger, Unterzähler eingerückt unter dem Hauptzähler, Filter
  je Art), Personen, Gebäude mit den Angaben für Briefe, Verbrauchsarten mit dem Messkonzept als zweiter Box.
- **Einstellungen nach Themen, mit Suche:** Für dich, Region und Sprache, Anzeige und Erinnerungen, Daten und
  Sicherung, Zugang und Sicherheit, Rechnen (bisher „Experte“) und System. Die Suche findet jede Einstellung, auch
  über deiner Stufe, und springt ans Feld, ohne die Stufe zu ändern. Steht das Feld in einem gerade verborgenen
  Bereich, etwa unter „Cloud“, sagt ein Hinweis an der Karte, wo es steht; **„Zeigen“ klappt den Bereich auf und
  speichert nichts.** „Region und Sprache“ sagt, was gerade gilt
  und wer was überschreibt; die Darstellung (hell, dunkel, wie das System) lässt sich auch unter „Für dich“
  wählen. Der Sicherheits-Check steht einmal, unter Zugang und Sicherheit.
- **Die Übersicht antwortet zuerst:** Was ist zu tun, bekomme ich Geld zurück, mehr oder weniger als im Vorjahr,
  in allen Stufen. „Zu tun“ steht dort als Auszug von vier Zeilen (Überfälliges, dann Fristen aus „Deine Rechte“,
  dann der Rest) mit „Noch n weitere“; der Knopf „Zählerstand erfassen“ entfällt, Erfassen geht über ＋.
- **Kacheln zeigen mehr auf weniger Platz:** Trend als eigene Grafik mit Vorzeichen, Wert und sichtbarem Bezug
  („+4 % zum Vorjahr“ statt „▲ 4 %“), neu „etwa gleich“ unter 0,5 % und „kein Vergleich“ mit Grund (bisher stand
  dort nichts); im Fuß die letzte Ablesung oder der Füllstand und die Zahl der Zähler. Die Spur bleibt, 44 statt
  64 px hoch. **Keine Einzelheit der alten Kachel ist weggefallen.**
- **Auswertungen › Kennzahlen:** Effizienz, Einordnung, Tanks, Strom-Saldo und Schaubilder, bisher Karten auf der
  Übersicht.
- **Verbrauch je Art in Sichten:** Überblick mit kurzem Saldo, Saldo und Vertrag, Monate, Ablesungen. Ein Knopf
  je Aufgabe: „+ Ablesung“ oben, der zweite Knopf im Hinweis entfällt.
- **Kosten & Verträge in Zeilen:** ein Knopf je Zeile, „Bearbeiten“, „Brief schreiben“, „Verlauf“ und „Verträge
  verwalten“ unter „Mehr“; die Seite ist am Mac rund ein Fünftel kürzer.
- **Frühere Verträge** (neu): beendete und abgelöste Verträge an einem Ort, mit Laufzeit, Preisen, Abschlag,
  Verbraucht, Bezahlt, Saldo am Ende und Rechnung, gefiltert nach Art, Zähler und Jahr. Der Betrag ist der Saldo
  am Vertragsende, kein Preisvergleich mit dem Folgevertrag.
- **Tabellen stehen unter 900 px gestapelt,** nichts wischt mehr quer; Einstellungen am iPhone mit voller
  Feldbreite und der Beschriftung über dem Feld. Die Knöpfe im Datenexport tragen wieder die Farbe der Art.
- **Alte Adressen und Lesezeichen führen weiter,** auch mit `?field=` und `?rec=`.
- **Fußzeile `Version · Hilfe · Stern · Herz`:** Der Stern führt zum Projekt auf GitHub, das Herz zum
  Unterstützen, beide in einem neuen Tab; am iPhone unter „Mehr“. **Logo und Name oben links führen zur
  Übersicht.** Neues Logo in der Hand der eigenen Grafiken: ein Haus mit einem Zählerring in den Farben der
  Verbrauchsarten.
- **Die Hilfe** beginnt mit der Linkreihe Demo, Handbuch, Roadmap, Discussions; der Einrichtungsassistent sagt am
  Schluss, wo Haushalt und Verbindungen stehen.

#### Texte, Handbuch und Auftritt

- **Alle Bilder im Handbuch zeigen die neue Oberfläche**, jedes auf Deutsch und Englisch: Werkstatt,
  Jahresbericht, Verträge, Dialoge, Einrichtung und Anmeldung. Die Werkstatt-Anleitung zeigt Heizöl und PV.
- **Texte in allen sieben Sprachen überarbeitet:** Kernaussage vorn, kürzere Sätze, keine Gedankenstriche als
  Satzkitt; wichtige Aussagen in Untertiteln und in der Werkstatt stehen fett. Französisch, Italienisch,
  Spanisch, Portugiesisch und Niederländisch sind gegengelesen, die Begriffe an Glossar und Menü angeglichen.
  Lange Wörter in schmalen Kacheln und Feldern werden getrennt, statt herauszuragen.
- **Handbuch auf der neuen Navigation:** Jeder Weg nennt Haushalt, Verbindungen und die Themen der Einstellungen,
  die Referenz der Einstellungen ist danach geordnet. Hinweise erscheinen als Infobox, die Bilder zeigen die neue
  Oberfläche.
- **README** mit Linkreihe, fünf Abzeichen und der Tabelle „Auf einen Blick“; jede Zahl darin hängt an einem
  Test. Das Abzeichen „Tests“ entfällt.
- **Verhaltensregeln, eine Vorlage für Pull Requests und ein Formular für Ideen** unter Discussions. Gemeldet wird
  nur über GitHub: „Report content“ am Beitrag, Vertrauliches über den privaten Meldeweg aus SECURITY.md.

#### Rechte, Briefe und Posteingang

- **Rechte-Hinweise stehen in ihrer Dringlichkeit vorn,** auch in der API; „Zu tun“ führt einen Rechte-Eintrag
  direkt zum Hinweis, die Benachrichtigung nennt die Seite. Die Anleitung
  [Einen Brief schreiben](docs/anleitungen/brief-schreiben.md) beginnt mit den drei Wegen zum Brief.
- **„Absender auf diesem Gerät merken“ entfällt.** Ein so gemerkter Absender füllt vor, bis der Haushalt einen
  hat; „Im Haushalt speichern“ übernimmt ihn.
- **Rückfragen bei einem neuen Zählerstand** (kleiner, Sprung, Komma vergessen, höher als der nächste) gelten mit
  derselben Regel im Formular und für die KI; „ungewöhnlich großer Zuwachs“ statt „Verbrauch“, damit es auch zur
  Einspeisung passt.
- **CO₂-Preis 2027 (Doku):** Stand des BEHG-Änderungsgesetzes nach dem Bundestagsbeschluss vom 15.10.2026, noch
  nicht verkündet; die App ändert nichts.
- **README:** „ⓘ neben Fachbegriffen“ statt „an jeder Kennzahl“.

#### Schnittstellen und Betrieb

- **Nur Verwalter ändern** (mit Anmeldung) die Vorgabe für Sprache, Land, Währung und Zeitzone sowie den Hinweis
  auf neue Versionen, den Standort und den Wetterabgleich. Mitglieder sehen die Werte gesperrt und wählen weiter
  ihre eigene Sprache, auch in der Einrichtung. `PATCH /api/settings` mit einem dieser Schlüssel und
  `POST /api/settings/country` antworten einem Mitglied mit `403`.
- **`href`** in Agenda, `/api/todo`, Rechte-Hinweisen und Posteingang nennt die neue Adresse, etwa
  `#/todo/dates` statt `#/reminders`, `#/todo?art=rec&rec=…` statt `#/recommendations?rec=…` und
  `#/household/meters?art=gas` statt `#/utility/gas/meters`.
- **Fehlercodes:** falscher Typ (Liste oder Objekt statt Text) → `400` `errors.common.textExpected` statt `500`;
  kaputtes JSON → `400` `errors.http.bodyInvalid`; Ingest-Stapel ohne Liste → `errors.ingest.bodyInvalid` statt
  `errors.ingest.unknownUtility`; Datum außerhalb 1900 bis 2100 → `400` `errors.common.dateOutOfRange`; Löschen
  eines unbekannten Zählers oder Temperaturtags → `404` statt `200`. Eine Liste von Einträgen als Text, Zahl oder
  Objekt → `400` `errors.common.listExpected`; Beträge am Vertrag außerhalb → `errors.contract.amountOutOfRange`;
  Termin mit unbekanntem Rhythmus → `errors.common.valueInvalid`; Ablesungs-Import ohne erkannte Zeile →
  `errors.import.noRows` statt `200`; Ingest mit einem Wert, der keine Zahl ist („31002,5“) →
  `errors.reading.counterInvalid` statt `errors.ingest.valueMissing`. Siehe [API-Referenz](docs/referenz/api.md).
- **`/api/health`** meldet unter `checks.restore` ein Einspielen, das mittendrin endete, mit der Sicherung von
  vorher (`degraded`). Der CSV-Import der Zeiträume nennt Zeilen eines anderen Zählers unter `other_meter_rows`.
- **Rückgängig im Verlauf** lehnt Einträge der KI ohne Rücknahme ab (`409`), statt sie durchzustreichen; der
  Eintrag nennt, was geändert wurde.
- **Einrichtungsassistent:** ein Schritt mehr (sechs, mit Strom und PV sieben, in der Demo fünf).
- **Sicherungen:** neue Anlässe `concept` (Messkonzept) und `auto`, `manual` nur noch für eigene (`backup_…`).
- **Erster Start:** Ein Gesundheitscheck ohne Sprachangabe (`HEALTHCHECK` des Images) legt eine leere
  Installation nicht an; erst der erste echte Aufruf entscheidet über Sprache und Land.
- **Belege** kommen mit `private, no-cache` und `ETag` statt ein Jahr aus dem Zwischenspeicher des Browsers;
  unverändert antwortet der Server mit `304`.
- `GET /api/docs/asset` liefert auch die Schaubilder des Wegweisers (SVG); das Handbuch versteht `<picture>`.
- Die Phase je Vertrag in `…/contract-status` rechnet `ContractService::withPhases` (eine Stelle für Oberfläche
  und KI); die Antwort bleibt gleich. TRADEMARKS.md nennt die Programme der KI-Schnittstelle und HACS.

### Fixed

- **„Preise, die heute gelten“ am Tag:** Wechselt ein Preis zum 15., zeigte die Vertragskarte bis zum Monatsende
  noch den alten Arbeits- und Grundpreis (alle Verbrauchsarten, bei Wasser auch Schmutz- und Niederschlagswasser).
  Gerechnet wurde schon tagesgenau, nur die Anzeige nahm den Preis des Monatsersten.
- **Ablesung im Jahr 0001** (oder ein Tippfehler wie 0202) wurde angenommen und legte Übersicht, „Zu tun“,
  Agenda und Jahresbericht lahm. Daten liegen jetzt zwischen 1900 und 2100 (Ablesungen, Zähler, Verträge,
  Termine, Lieferungen, Zeiträume, Rechnungen, Mietverhältnisse), auch bei der Ausstellung und dem Zugang einer
  Rechnung, „erledigt am“ eines Termins und im Backup-Import; ein schon gespeicherter Stand außerhalb bleibt mit
  Hinweis aus der Rechnung, ebenso ein gespeicherter Zählerstand über 10¹² (bisher still Billionen kWh).
- **Werte, die die App lahmlegten:** Ein Vertragsende `[]` oder `{}` ergab `500`, wurde aber gespeichert;
  `forecast_model: []`, ein Gebäudetyp als Objekt oder eine Heizgrenze von 10³⁰⁸ wurden gespeichert. Danach
  antworteten Übersicht, Zu tun, Agenda und Jahresbericht mit `500`. Jetzt `400`, nichts gespeichert:
  **Einstellungen nehmen nur den Typ ihrer Vorgabe und Zahlen in fachlichen Grenzen** (Breite ±90, Länge ±180,
  Heizgrenze 6 bis 22 °C, Monate und Tage ganzzahlig), **Preise, Grundpreise und Abschläge nie negativ**, Beträge
  am Vertrag bis 10 Mio., Lieferungen, Zeiträume und Temperaturen mit Obergrenze.
- **Wahrheitswerte als Text:** „false“, „nein“ und „off“ wurden an acht Stellen zu ja. Ein laufender Vertrag mit
  `is_shadow: "false"` fiel als Schattenvertrag aus Saldo und Prognose, eine Ablesung wurde verdächtig oder „nur
  Abrechnung“ (sie fehlte dann in den Monatswerten), ein Zähler, Termin oder eine Mietabrechnung mit „nein“ blieb
  aktiv bzw. gebucht; ebenso Schalter in den Einstellungen (etwa der Wetterabgleich) und „geschätzt“ an einem
  Zeitraum. **Jetzt gilt an allen Schreibwegen eine Regel,** Unsinn ist `400`.
- **Ganzzahlen und stille Annahmen:** 10³⁰⁸ als Monate, Tage, Stellen, Kündigungsfrist oder Stunde ergab unter
  PHP 8.5 `500`; eine Kündigungsfrist „1.5“ wurde still 1, „12,5“ Monate blieben 12,5. Eine Rechnung mit „abc“
  als Angaben, Posten oder CO₂ wurde leer gespeichert, mit einer unbekannten Vertrags-ID ebenso; ein Termin mit
  unbekanntem Rhythmus wurde still „ohne Wiederholung“, ein angegebenes „erledigt am“ beim Anlegen verworfen; eine
  Kundennummer als Liste fiel still weg; ein Ablesungs-Import mit JSON statt CSV meldete „0 übernommen“. Jetzt `400`.
- **Backup-Import:** Er übernahm, was die Schreibwege abweisen (ein Vertragsende `[]`, `forecast_model: []`, einen
  Stand 10³⁰⁸, ein Datum im Jahr 0001), mit `problems: []`, und legte die App danach lahm. **Jetzt meldet er es als
  Problem und spielt nichts ein.** Endet der Prozess mitten im Einspielen, meldet der Gesundheitscheck es mit der
  Sicherung von vorher (bisher ein Haushalt aus alten und neuen Dateien ohne Hinweis).
- **Ablesung an einem fremden Zähler:** Über die API ließ sich eine Ablesung, ebenso ein Vertrag, an einen
  unbekannten oder artfremden Zähler hängen und fiel dann aus allen Auswertungen.
- **Serverfehler statt Meldung:** Eine Liste oder ein Objekt statt Text ergab auf gut einem Dutzend Schreibwegen
  `500`, ebenso an Personen, API-Schlüsseln und Preislisten am Vertrag (auch als Text oder Zahl); kaputtes JSON galt
  als leere Anfrage. Eine Antwort, die sich nicht kodieren ließ, kam als `200` mit leerem Körper, bei
  `/api/summary` sogar fünf Minuten zwischengespeichert; jetzt als `500` mit Fehler-ID.
- **CSV-Rundreise der Ablesungen:** Mehrzeilige Notizen wurden abgeschnitten, „Geschätzt“ kippte auf nein, das
  Schutz-Apostroph vor Formeln blieb stehen, Leerraum am Rand einer Notiz fiel weg. Export und Import ergeben jetzt
  dieselben Ablesungen, samt Preis. **Die Zeiträume behalten „Geschätzt“** (bisher wurde jeder gemessen), und der
  Import in einen anderen Zähler nennt die übergangenen Zeilen statt still nichts zu übernehmen.
- **Ingest:** „31002,5“ meldete „Wert fehlt“; jetzt nennt der Code die Ursache (`errors.reading.counterInvalid`).
- **Doppelte Buchung:** Speichern im Vertragsdialog gab den Sonderzahlungen neue Kennungen; eine
  Rechnungskorrektur buchte danach doppelt.
- **Eigene Sicherung verdrängt:** Zehn Läufe des Messkonzept-Assistenten löschten eine selbst angelegte
  Sicherung; mehrere Sicherungen in derselben Sekunde verdrängten die neueste.
- **Erster Start im Container:** Ein Gesundheitscheck vor dem ersten Browseraufruf (Docker, Home Assistant) legte
  die Installation auf Deutsch, Deutschland und Leipzig fest, auch mit `Accept-Language: *` (das schickt jedes
  Programm mit dem `fetch` von Node).
- **„Rechnung prüfen“:** Ein sinkender Zählerstand heißt „Stand sinkt“ mit eigenem Hinweis statt „ohne
  umschließende Ablesung“; die Warnung „Zählertausch oder Überlauf nicht erfasst?“ steht auch hier.
- **Posteingang:** Eine Gutschrift in Höhe des Ergebnisses ist markiert und geht nicht mehr ungeprüft als Posten
  in die Rechnung. **Eine Zahl gilt nur an Zahlgrenzen als belegt** („0 m³“ steckte bisher in „13.580 m³“,
  „80,00 €“ in „180,00 €“), Ziffern einer Kennung belegen keinen Wert, lokal, in der Cloud und über die KI; schon
  ausgelesene Dokumente behalten ihre Marken bis zum nächsten Auslesen. Ein kaputtes PDF meldet „Die Datei ist
  beschädigt oder kein lesbares PDF“ und steht auf „Fehlgeschlagen“ statt mit englischer Rohmeldung auf „Neu“.
  Der bisherige Grundpreis steht in derselben Einheit wie der neue; nach dem Übernehmen kennt die Zuordnung neue
  Verträge ohne Neuladen; „netto/brutto“ ohne Belegstelle trägt kein Häkchen. **Eine Nummer direkt hinter
  „Kundennummer“, „Vertragskonto“ und ähnlichen Bezeichnungen belegt keinen Wert mehr.**
- **Erfassung:** Ein nachgetragener älterer Stand wird nicht mehr gegen den jüngeren verglichen. Ein Stand über
  dem nächsten löst eine Rückfrage aus (bisher keine); die Verbrauchsrechnung übergeht ihn weiter, und
  `reading-checks` nennt ihn jetzt unter `skipped`. **Die Seite „Zählerstände“ prüft einen Nachtrag mit derselben
  Regel** gegen den vorigen und den nächsten Stand zu seinem Datum (bisher gar nicht); die Rückfrage im Dialog
  „+ Ablesung“ nennt das Datum im Titel statt „{date}“.
- **Übersicht:** „Noch n weitere“ zählt wie „Zu tun“ und die Seitenleiste (auch Empfehlungen, Post, Vorschläge der
  KI). Die Antwort „Mehr oder weniger als im Vorjahr?“ nutzt dieselbe Schwelle wie die Kachel (etwa gleich unter
  0,5 %). Fehlt eine Antwort des Servers, steht eine Fehlerzeile mit Fehler-ID da statt „Gerade nichts“ oder „Noch
  kein Vertrag mit Abschlag“, und „Zu tun“ sagt dann nicht „Gerade wartet nichts auf dich“. „3 Zähler warten auf
  eine Ablesung“ nennt Art und Zähler („Gas · Hauptzähler“). Einsteiger: unter 1 € der Betrag ohne „rund“, bei
  genau 0 „ausgeglichen“.
- **Prognose › Monate im Detail:** Der Saldo steht wie an der Saldo-Karte, mit Wort und Betrag auf den Cent, in
  Grün oder Rot; bisher hieß 0,38 € Nachzahlung dort „(ausgeglichen)“.
- **Briefe:** Bleibt der Kündigungstermin offen, sagt der Dialog warum (Stichtag verpasst, Vertrag läuft weiter,
  keine Frist eingetragen) und wo du ihn einträgst; im Schaufenster hat die Fernwärme eine Frist. Ort und Herkunft
  folgen dem Absender, der im Brief steht.
- Das alte Lesezeichen `#/settings/household?field=person_name` führt zu Haushalt › Personen (bisher Gebäude).
- **Zählertausch aus dem Posteingang:** Abbrechen öffnete den Dialog gleich wieder, nach × oder Escape öffnete
  ihn das Neuladen.
- **Sprache:** Eine neue Standardsprache stellte die Anzeige auch um, wenn jemand eine eigene Sprache gewählt
  hatte; mit Anmeldung, aber ohne eigene Wahl zeigte die Auswahl „wie die Installation“, obwohl die Wahl des
  Geräts galt.
- **Die öffentliche Demo versteckte neue Funktionen:** Wer sie schon besucht hatte, blieb nach einem Release bei
  seinem gemerkten Haushalt, seiner Stufe und Sprache und sah die neuen Beispiele nicht. Jetzt beginnt die Demo
  nach jedem Release für jeden bei null, und jede Datei trägt die Marke des Baus. Neu in der Hinweisleiste: „Neu
  in vX.Y“.
- **Am iPhone und iPad:** Felder der Einstellungen waren 52 px breit, Knöpfe der Zählerseite liefen aus der
  Karte, die Felder der Gas-Umrechnung waren am iPad zu schmal; Knöpfe einer Reihe waren ungleich hoch,
  Infoboxen einer Box ungleich breit; „Neuer Termin“ aus dem Erfassen-Blatt verlor den Fokus an die Seite
  dahinter.
- **Barrierefreiheit:** Farbige Tabellenspalten erreichen 4,5:1; nach „Abbrechen“ einer Rückfrage kehrt der
  Fokus zum Knopf zurück.
- **Ein Stichtag wurde in mehreren Rechnungen nicht durchgereicht.** Vertragsstatus, Abrechnungsjahr,
  Rechte-Prüfungen, Mietbudget (`as_of`), Prognose, Werkstatt, Übersicht und Jahresbericht rechneten ihre
  Monatszeilen immer mit dem heutigen Tag, auch wenn sie für einen anderen Tag gefragt wurden. Jetzt gilt **der
  Stand an diesem Tag**: Ablesungen danach zählen nicht mit. Im Alltag (Stichtag heute) ändert sich nichts. Ein
  Jahresbericht für ein früheres Jahr findet die auffälligen Monate jetzt auch nach 24 Monaten, die Agenda nimmt
  „Nachbestellen“ nach dem Tankbestand ihres Tages.
- **Die Testsuite hing am heutigen Datum:** Mehrere Tests lagen relativ zu „heute“ und wurden mit dem Kalender
  rot (Tank vor der ersten Lieferung leer, Jahreswechsel, 29. Februar, Monatsende, Zeitumstellung). Sie rechnen
  jetzt mit festen Tagen.
- **Ein Tab, der über ein Update offen bleibt, lädt sich einmal neu,** wenn er eine Adresse nicht kennt, statt
  „Unbekannte Route“ zu zeigen (wirkt ab dem nächsten Update).
- **Kachel „Dein Hebel“:** Fehlen im Vorjahr die Viertelstunden, zeigt die Übersicht das Jahr davor, mit dem Jahr
  im Titel, statt gar keine Kachel; der Link öffnet die Flexibilität für dieses Jahr.
- **Prognose-Werkstatt:** Das Feld „Heizkurve (Regressionsmodell)“ stand auch bei Wasser und Strom; es erscheint
  nur noch, wo ein Heizmodell wirkt. Wechselt man nach einem Beispiel die Art, setzt die Werkstatt das Beispiel
  zurück, statt dessen Werte mitzunehmen (etwa die Sparbrause zum Heizöl).
- **Französisch** zeigte bei 0 Zählern, Gruppen oder Tagen „1 …“.

### Security

- Härtung: Dateien mit Zugangsgeheimnissen (`auth.json`, der Schlüssel für das Auslesen in der Cloud, das
  Geheimnis der Home-Assistant-Benachrichtigungen) sind nur noch für den Benutzer des Webservers lesbar (`0600`);
  bestehende Installationen stellt die App beim nächsten Aufruf um.
- Härtung: Belege bleiben nach dem Abmelden nicht im Zwischenspeicher des Browsers; Abmelden leert ihn
  (`Clear-Site-Data`), und jeder Beleg wird vor der Anzeige neu geprüft.
- Härtung: Texterkennung, evcc, Home-Assistant-Benachrichtigungen und Auslesen in der Cloud prüfen eingetragene
  Adressen mit einer gemeinsamen Regel, in jeder Schreibweise.
- Härtung: **Der Metadatendienst `100.100.100.200` ist auf allen diesen Wegen gesperrt,** in jeder Schreibweise,
  wie schon `169.254.169.254` und `fd00:ec2::254`. Er liegt in `100.64.0.0/10`; das übrige Netz (CGNAT,
  Tailscale) bleibt Heimnetz.
- Härtung: Das Protokoll der App und das Zugriffsprotokoll des Images enthalten keine Zugangsschlüssel.
- Härtung: Der Entwicklungsserver (`php -S` mit `router.php`) beantwortet ungültige Zeichen in der Adresse mit
  `404`.
- Härtung: Mit Anmeldung ändern nur Verwalter die Einstellungen, die eine Verbindung nach außen auslösen (Hinweis
  auf neue Versionen, Standort, Wetterabgleich), mit jedem Wert, auch `null`; `null` an einem Schalter heißt aus.
- Härtung: Die KI bekommt auch Titel und Text von Hinweisen und Rechte-Befunden sowie den Zählernamen im Vorschlag
  mit der Maske für Kennnummern und Angaben für Briefe.
- Härtung: Benachrichtigungen an Home Assistant tragen Fremdtext (Dokumentname, Titel von Terminen und Hinweisen)
  als reinen Text ohne Link, Bild, HTML und Zeilenumbruch, mit Höchstlänge.
- Härtung: Erst ein Schlüssel mit KI-Bereich tilgt die Fehlversuche vor der Sperre der KI-Schnittstelle.
- Härtung: „Zuletzt benutzt“ eines API-Schlüssels zählt nur angenommene Anfragen.
- Härtung: Das Image setzt `X-Content-Type-Options: nosniff` auch für statische Dateien.

### Bekannte Grenzen

- **Geprüft nur mit Open WebUI und Ollama:** Die Vorlagen für Claude Code, VS Code, Cursor und LM Studio folgen
  deren Beschreibungen und sind nicht mit jedem Programm ausprobiert; ob ein Programm vor einer Übernahme
  nachfragt, ist nicht geprüft. Deshalb bestätigst du ab Werk in der App.
- **Kein OAuth, kein SSE:** KI-Dienste aus der Cloud ihres Anbieters gehen nur, wenn sie eine eigene Kopfzeile mit
  Schlüssel erlauben, und nur über einen eigenen Reverse-Proxy mit HTTPS (Anleitung, kein Code). Die Integration
  „Model Context Protocol“ von Home Assistant (nur SSE und OAuth) verbindet sich nicht.
- **Texte an die KI** (Beschreibungen, Prompts, Meldungen) gibt es auf Deutsch und Englisch, bei anderen Sprachen
  der Installation auf Englisch. `read_document` prüft Zitate gegen den Text, den die KI selbst liefert; der
  Schutz davor ist deine Bestätigung.
- **Kennnummern:** Anbieter und Tarif gelten nicht als Kennnummer und gehen an die KI; eine kurze Nummer ohne
  Bezeichnung, die im Haushalt nirgends steht, erkennt die App nicht, und was die KI aus einem freigegebenen
  Original selbst liest, kann sie nicht zurückhalten. Angaben für Briefe in anderer Schreibweise („Str.“)
  erkennt die Maske nicht.
- **Belegprüfung:** Ein gewöhnliches Leerzeichen zwischen Ziffern kann Tausender oder zwei Tabellenspalten
  trennen; dort gelten beide Lesarten („580 m³“ in „35 580 m³“). Geschützte Leerzeichen zählen als
  Tausendertrenner. Eine frei stehende Zählernummer kann noch als Stand gelesen werden.
- **Posteingang:** Listenfelder lassen sich noch nicht einzeln bestätigen oder korrigieren (geplant für v3.13).
  „Stimmt“ an einem Preis ohne Steuersatz übernimmt ihn als Bruttopreis; die Rechnung dahinter ist unverändert.
- **Zählergruppe:** Was ein später abgelesenes Mitglied nach dem frühesten Stand gemessen hat, geht nur in die
  Spanne ein; bei ungleichmäßigem Verbrauch ist der Punktwert eine Schätzung. Fallen der früheste Stand und ein
  Vertragswechsel in denselben Monat, teilt die App die Monatszeile nach dem Mengenanteil.
- **Vertragswechsel im Monat:** Der letzte Abschlag zählt tagesanteilig; liegt der Saldo nahe null, kann dabei
  sein Vorzeichen kippen. Hat der Versorger den vollen Monat abgebucht, trag den Abschlag mit Terminen ein oder
  buche die Sonderzahlung. **Klärung mit v3.13.**
- **Prognose für Wärmepumpe, PV und Batterie nach dem Wetter** kommt mit v3.13; in der Werkstatt hat der Strom
  der Wärmepumpe deshalb noch keine Beispiele für Winter und Raumtemperatur, und die Jahresarbeitszahl beim
  Heizungstausch gilt übers ganze Jahr gleich.
- **Werkstatt:** Die PV rechnet mit dem zuletzt gemessenen Jahr, nicht mit dem Wetter; ohne ein Jahr Viertelstunden
  nur als Spanne. Lieferungen in einer Zählergruppe haben weder Heizanteil noch Tank. Die Werkstatt rechnet mit
  der Wettervorhersage des täglichen Abgleichs; öffnest du sie davor, kann die Zahl danach leicht anders sein.
- **Stichtag:** Zähler mit Verbrauch je Zeitraum kennen noch keinen Stichtag, ein laufender Zeitraum zählt mit.
- **Eingaben:** Freitext (Notizen, Namen) hat noch keine Längengrenze (geplant für v3.13). Ein Backup einer älteren Version mit Werten,
  die heute abgewiesen werden, spielt der Import erst nach dem Korrigieren ein. Ein Einspielen, das mittendrin
  endete, setzt die App nicht selbst zurück; der Gesundheitscheck nennt die Sicherung von vorher.
- **Oberfläche:** Einen einmaligen Hinweis „Wo ist was?“ für Bestandsnutzer gibt es nicht; das Finden der neuen
  Orte ist an Wegen und Klicks gemessen, nicht an Menschen geprüft. Ein echtes iPhone und iPad sind nicht geprüft
  (WebKit im Testbrowser bei 390, 820 und 1180 px). Mitglieder sehen unter Verbindungen weiter Felder, die nur
  Verwalter ändern dürfen; der Server weist Änderungen ab. „Rechnung prüfen“ steht ab Erfahren, Einsteiger finden
  es über die Suche. In Französisch, Italienisch, Spanisch, Portugiesisch und Niederländisch heißt die Heizgrenze
  noch an verschiedenen Stellen verschieden (einheitlich geplant für v3.13).
- **Betrieb:** `Clear-Site-Data` wirkt nur über HTTPS oder auf `localhost`. Das Fehlerprotokoll von nginx kann
  bei Fehlern der Gegenstelle die Abfrage nennen. Landesfeiertage kennt die App beim Gebührenbescheid weiter nicht.
- **HACS:** Die Aufnahme in die Standardliste dauert laut HACS Monate; bis dahin gilt das benutzerdefinierte
  Repository. Die öffentliche Demo hat keine KI-Schnittstelle (sie läuft ohne Server).
- **Prüfung der öffentlichen Demo** (`tests/demo.test.mjs`): Sie wird ab Mitte Januar rot, weil das Schaufenster
  zu Beginn seines Abrechnungsjahrs noch keinen gemessenen Teil hat, und ab Anfang Februar wieder grün. Betroffen
  ist die Prüfung, nicht die Demo. **Bekannter Fehler, behoben mit v3.13.**
- **Oberflächentests gegen die Beispieldaten** (Browser-Render, Sichten): Sie rechnen mit der echten Uhr und
  kippen ab Ende Dezember 2026, weil die Beispieldaten älter werden. Betroffen sind die Tests, nicht die App.
  **Behoben mit v3.13** über mitwachsende Beispieldaten.

**v3.13.0 ist für Dienstag, 17. November 2026 geplant.** Schwerpunkte: die Prognose für Wärmepumpe, PV, Batterie
und E-Auto, einheitliche Begriffe in den Übersetzungen und Längengrenzen für Freitext.

### Migration

Keine. Schema bleibt 1.8.0, das Auslese-Schema des Posteingangs bleibt 7. Die neuen Einstellungen und das
Vertragsfeld `provider_address` sind optional und reisen im Backup mit, kein neuer Topf. Neue Dateien entstehen
erst beim Gebrauch unter `data/mcp/` (Vorschläge, Zugriffsprotokoll, Zähler der Ratengrenzen) und stehen nicht im
Backup. Die Rechte `0600` setzt die App beim ersten Aufruf nach dem Update; für Docker ohne root mit gewechselter
UID siehe oben.

### Tests

- **KI-Schnittstelle:** `McpServerTest`, `McpEndpointTest`, `McpSchemaTest`, `McpProtocolTest`,
  `McpRateLimiterTest`, `McpJournalTest`, `McpSecurityTest` (Geheimnisse in keiner Antwort, über jedes
  Werkzeug), `McpReadToolsTest`, `McpProvenanceTest`, `McpConsistencyTest` (dieselbe Zahl wie die Oberfläche in
  einem erfundenen, einem unordentlichen und dem Beispielhaushalt), `McpRightsFieldsTest`, `McpWriteTest`,
  `McpDocumentToolsTest`, `McpApplyInAppTest`, `McpEvidenceBoundaryTest`, `McpLetterDataTest`, `McpPromptsTest`,
  `McpResourcesTest`, `McpDocsTest`, `McpValueDocsTest`, `McpIntegrationTest`; Node-Suiten `mcp-protocol` gegen
  `php -S` und `mcp-snippet` (Vorlagen gegen die Formate der Programme und die Anleitung).
- **Rechnen, von Hand nachgerechnet:** `GroupReadingsDifferTest` ([#58]), `WaterByTheDayTest`,
  `FeedInBillingYearTest`, `BalanceStartMidMonthTest`, `BonusAfterTheEnteredEndTest`,
  `BonusAfterEndTwoViewsTest`, `SwitchBalanceByHandTest`, `TenancyBudgetCalendarDaysTest`, `Co2PartialYearTest`,
  `TariffSwitchYearTwoTest`, `GasBillPriceChangeTest`, `SubmeterRestNoteTest`, `ReportConsumptionLineTest`.
- **Eingaben und Rundreisen:** `ReadingInputTest`, `InputErrorsEndpointTest` (Jahr 0001 in jeder Ansicht),
  `InputHelpersTest`, `HouseholdNumbersTest`, `CsvReadingsRoundtripTest`, `SpecialPaymentIdsTest`,
  `SnapshotRotationTest`, `FirstStartHealthCheckTest`, `InputDocsTest`.
- **Härtung:** `SecretFilesTest`, `SecretFilesOnStartTest`, `AttachmentCacheTest`, `IpAddressTest`,
  `MetadataAddressTest` (jeder Weg, direkt und hinter einem Namen), `NullBytePathTest`, `NginxLogAndHeadersTest`,
  `OutboundSettingsAccessTest`, `ApiKeyLastUsedTest`, Node-Suite `outbound-admin`; `CodeOfConductTest` (Melden
  nur über GitHub).
- **Strenge Eingaben überall:** `SettingsTypesTest` (jede Zahlen-Einstellung mit Grenze), `ContractInputStrictTest`,
  `RemainingInputsStrictTest`, `WriteRoutesStrictInputTest`, `BoolSettingsAndPeriodsTest`,
  `BackupImportChecksTest` (19 vergiftete Sicherungen, der eigene Export bleibt sauber).
- **Wasser und Wechsel tagesgenau:** `WaterExactQuantityTest` (Karte = Abrechnungsjahr auf den Cent),
  `WaterForecastByDayTest`, `TariffSwitchByDayTest`, `TariffSwitchBreakEvenDirectionTest`.
- **Werkstatt:** `ScenarioProfileTest`, `ScenarioDeliveryTest` (Tank leer, Heizungstausch, Preis, von Hand
  gerechnet), `ScenarioPvTest` (Spanne und Viertelstunden), `BillingWindowTest`; ein Vergleich alt gegen neu hält
  Prognose und Saldo byte-gleich.
- **Stichtag:** `StichtagReadingsTest`; die ganze Runde läuft lokal unter verstellter Uhr (+3 bis +365 Tage,
  29. Februar, Silvester, Zeitumstellung) mit libfaketime.
- **Rechte, Briefe, Posteingang:** `LetterContractTest`, `LetterDataTest`, `LetterShowcaseTest`,
  `McpLetterDocumentsTest`, `McpFindingMaskTest`, `HomeAssistantNotifyForeignTextTest`, `RightsBillChecksTest`
  (Zugang, Weichzone, Grenzen des Messentgelts), `InboxEvidenceBoundaryTest`, `InboxBillRightsTest`,
  `BillServiceTest`.
- **Oberfläche und Texte:** neue Node-Suiten `box-raster` und `sichtung-layout` (Raster und Maße im echten
  Browser), `design-rules`, `icons`, `rich`, `redirects` (jede alte Adresse, auch in der Doku), `saldo-farbe`,
  `zaehlerbaum`, `sprache-wahl`, `zutun-verbindungen`, `haushalt-einstellungen`, `settings-search`, `sichten`,
  `catalog-keys` (jeder feste Schlüssel im Code steht in allen sieben Katalogen), `laengen` (lange Sprachen auf
  den Hauptrouten), `setup-guide` mit `build-setup-guide --check`, `demo-start`, `router` (Neuladen nach einem
  Update); `CatalogStyleTest::testNoDashAsConnector`, `ShellFooterTest`, `ReadmeClaimsTest` (jede Zahl im README
  an einem Test).
- 2.665 Testmethoden (+577). Jede neue Regel hat eine Gegenprobe, die sie bricht: 1.416 in 33 Dateien, alle rot;
  die 419 aus v3.11 bleiben rot.

### Lessons Learned

- **Eine KI sieht keine graue Zeile.** Was die Oberfläche mit Farbe, „≈“ und Kundensicht sagt, braucht für eine
  KI ein Feld: Herkunft je Zahl, Spanne und das Vorzeichen als Wort.
- **Eine Bitte ist keine Bestätigung.** Ob ein KI-Programm vor dem Schreiben fragt, kann der Server nicht
  wissen; die Prüfung der Zusammenfassung beweist nur, dass die KI sie kopieren kann. Deshalb bestätigt ab Werk
  ein Mensch in der App, und ohne Anmeldung sagt die App, dass auch das nur gegen die KI-Schnittstelle schützt.
- **Ein Beleg in einem Text muss an Zahlgrenzen stehen.** „Enthält“ ist für Zahlen keine Prüfung: Eine
  ausgedachte Null steckt in fast jedem Zählerstand.
- **Dieselbe Größe in zwei Ansichten braucht einen Test, der beide vergleicht.** Karte und Abrechnungsjahr,
  Kachel und Jahresbericht, Monatszeile und Saldo rechneten je für sich richtig aus und lagen trotzdem
  auseinander. Beim Saldo einer Zählergruppe hoben sich zwei Fehler teils auf; erst die Handrechnung mit
  verschieden weit abgelesenen Zählern zeigte beide.
- **Was die Oberfläche formt, prüft die API nicht von selbst.** Liste statt Text, Jahr 0001, „12,5“: Das Formular
  lässt es nie durch, die Schnittstelle nahm es an. Jetzt prüft eine Stelle jeden Schreibweg, und der
  Backup-Import nimmt nur, was die Schreibwege auch nähmen.
- **Ein Stichtag ist ein Stand, und eine Testsuite muss jeden Tag bestehen.** Ein Test wurde ohne Codeänderung
  rot, weil er relativ zu heute lag; unter verstellter Uhr fanden sich rund zwanzig weitere und eine Ursache im
  Code: Die Monatsrechnung kannte keinen Stichtag, obwohl ihre Aufrufer einen hatten. Nachschieben ist kein Fix.
- **Eine Demo, die sich Wahlen merkt, versteckt neue Funktionen** vor wiederkehrenden Besuchern; nach jedem
  Release beginnt sie bei null. Und eine Funktion, die nur an einem Befund hängt, ist für alle ohne Befund nicht
  da: Es braucht einen Weg ohne Anlass.

[#58]: https://github.com/Bingerminger/energietracker/issues/58
[#59]: https://github.com/Bingerminger/energietracker/issues/59

---

**Vermarktungssatz:** Frag deine KI, wie es um Strom und Gas steht: Sie liest im Energietracker nach, nennt zu
jeder Zahl, woher sie kommt, und ändert nichts ohne dich. In Home Assistant geht es jetzt über HACS, ohne eine
Zeile YAML, und die neue Oberfläche zeigt zuerst, was zu tun ist.

---

## [3.11.0] — 2026-11-04 — Deine Rechte als Kunde

MINOR-Release ohne Schemaschritt (bleibt 1.8.0). Die Hauptfunktion ist **Deine
Rechte als Kunde**: Der Energietracker prüft Rechnungen, Abschläge und
Preisänderungen darauf, was dir in Deutschland zusteht. Eine Rechnung kam zu
spät, ein Abschlag liegt weit über deinem Verbrauch, zu einer Preiserhöhung
kannst du kündigen, ein Bonus fehlt, die Rechnung schätzt trotz eigener
Ablesung, das Messentgelt liegt über der gesetzlichen Obergrenze, ein
Gebührenbescheid hat eine Frist. Jeder Hinweis nennt die Vorschrift mit Quelle
und Stand, ist ein **Hinweis, keine Rechtsberatung**, und bietet, wo es passt,
einen **Brief** aus fester Vorlage als PDF für den Fensterumschlag oder als Text.
Alle Rechtsangaben stehen an einer Stelle im Code und in den
[Rechtsgrundlagen](docs/referenz/rechtsgrundlagen.md); ein Test hält beide
gleich. Dazu erkennt die App **widersprüchliche Verträge** ([#54]), korrigiert
die **Rechtsangaben bestehender Hinweise** ([#55]) und kennt eine
**Zuständigkeit am Mietverhältnis**. API, CSV-Format 1, Backup-Format 3.0 und
Docker-Umgebung wachsen nur additiv.

### ⚠️ Für bestehende Installationen

- **Nur Deutschland, nur Hinweise:** Die Prüfungen laufen nur mit dem Land
  Deutschland in den Einstellungen. Sie sagen, was das Gesetz vorsieht; sie
  sagen nie, dass etwas unwirksam ist oder dass du Zahlungen zurückhalten
  sollst. Briefe entstehen nur auf Knopfdruck, die App schickt nichts ab.
- **Neue Hinweise aus alten Daten:** Ein Teil der Prüfungen sieht auch erfasste
  Rechnungen und Verträge der Vergangenheit. Unter „Zu tun“ kommen nur Hinweise,
  deren Anlass höchstens 120 Tage zurückliegt oder deren Frist noch läuft;
  „Rechnung prüfen“ zeigt alle.
- **Die Sonderkündigung ersetzt die Preiserhöhung** ([#55]): Statt der
  Empfehlung „Preiserhöhung, Sonderkündigung prüfen“ am Tag der Erhöhung steht
  ein Hinweis „Rechte“ mit dem Termin am Tag davor (bis dahin muss die
  Kündigung zugehen) und dem Brief. Der Kalendereintrag am Tag der Erhöhung
  bleibt, ohne „Sonderkündigung prüfen“. Hast du eine kommende Preiserhöhung
  schon abgehakt, erscheint sie einmal neu.
- **Fernwärme ohne Sonderkündigungsrecht** ([#55]): § 41 Abs. 5 EnWG gilt für
  Strom und Gas, nicht für Fernwärme. Die App nennt bei Fernwärme stattdessen die
  Preisänderungsklausel (§ 24 Abs. 4 AVBFernwärmeV). Die Grundversorgung begründet
  sie mit § 5 Abs. 3 StromGVV/GasGVV, eine reine Umsatzsteueränderung gibt kein
  Kündigungsrecht (§ 41 Abs. 6 EnWG), ein vereinbarter Stufenpreis ohne Datum des
  Schreibens nur einen fragenden Hinweis.
- **Laufzeitwarnung nach Art** ([#55]): „Mindestlaufzeit über 24 Monate“ nur noch
  bei Strom und Gas; bei Fernwärme erst über zehn Jahren (§ 32 AVBFernwärmeV),
  bei Wasser keine.
- **Verträge widersprechen sich** ([#54]): Läuft ein Vertrag laut Eintrag mehr als
  31 Tage in einen späteren hinein, steht an beiden Karten, unter „Zu tun“ und im
  Abrechnungsjahr ein Hinweis. Gerechnet wird wie bisher (der spätere Beginn
  gewinnt); „Ende von … auf … setzen“ macht den Eintrag passend, ohne dass sich
  Zahlen ändern.
- **Auslese-Schema des Posteingangs 6 → 7:** Ein schon ausgelesenes Dokument
  behält seine Auslesung; erst beim nächsten Neu-Auslesen kommen Grundversorgung,
  Gutschriften, Messentgelt, Bescheid, Rechnungsnummer und der Abschlag im
  Preisschreiben dazu.
- **Neue optionale Felder** an Rechnung, Vertrag, Preis, Zähler und Ablesung
  (siehe „API und Daten“). Ohne sie formulieren die Hinweise vorsichtiger oder
  schweigen.

### Added

#### Deine Rechte als Kunde (F1035)

- **Sieben Prüfungen:** Rechnung kam spät (Strom, Gas: sechs Wochen nach Ende
  des Zeitraums, § 40c Abs. 2 EnWG), Abschlag deutlich zu hoch (Strom, Gas,
  Fernwärme: mehr als 20 % und 10 € über der Bemessung aus dem letzten
  abgerechneten Verbrauch, Prognose stimmt zu), Preisänderung mit
  Sonderkündigung und Termin (Strom, Gas), Bonus nicht gutgeschrieben (Strom,
  Gas), Schätzung trotz eigener Ablesung (alle Zählerarten mit Rechnung),
  Messentgelt über der Obergrenze des Messstellenbetriebsgesetzes (Strom, ab
  2026-01-01), Frist beim Gebührenbescheid (Wasser, Abwasser). Ein Vertrag, der
  nach seinem Ende ohne Kündigung weiterläuft, wird geprüft wie ein laufender.
  Die Schätzung zählt ab 2 % der Menge laut Rechnung und 10 € Wirkung; nach
  Ablauf der Widerspruchsfrist sagt die App das und bietet keinen Brief mehr an.
  Fällt das Fristende auf ein Wochenende oder einen bundesweiten Feiertag, gilt
  der nächste Werktag (§ 57 Abs. 2 VwGO mit § 222 Abs. 2 ZPO, § 31 Abs. 3
  VwVfG); Termin, „Zu tun“, Kalender und Brief nennen diesen Tag.
- **Ein Hinweis, viele Orte:** Empfehlung „Rechte“ mit Fußzeile „Hinweis, keine
  Rechtsberatung. Grundlage: …“ (jede Norm als Link, Stand), „Brief entwerfen“
  und „Was die App prüft“; „Zu tun“ (abhakbar; mit Frist als Termin 14 Tage
  vorher), Kalender mit Vorwarnung, Home Assistant als Punkt aus „Zu tun“,
  Jahresbericht (Termine), Verlauf. „Rechnung prüfen“ zeigt die Hinweise zur
  Rechnung und zählt sie in der Liste. Ohne erfasste Rechnung sagen „Rechnung
  prüfen“ und die Empfehlungsseite, dass die Prüfungen ab der ersten Rechnung
  laufen.
- **Neue Seiten im Handbuch:** [Deine Rechte als Kunde](docs/verstehen/17-rechte.md)
  (was die App prüft, wie, Grenzen, Schwellen, Beispiele) und
  [Rechtsgrundlagen](docs/referenz/rechtsgrundlagen.md) (der Prüfbericht: jede
  Aussage mit Norm, Quelle, Stand und Einstufung W/S/G/U; was „zu prüfen“ oder
  „unsicher“ ist, steht nie als Tatsache und unsichere Regeln nie in einem
  Hinweis).

#### Briefe (F1036)

- **Fünf Vorlagen:** Sonderkündigung, Antrag auf Abschlagsanpassung, Rückfrage
  zur Schätzung, Beanstandung einer Rechnung, Widerspruch gegen einen
  Gebührenbescheid. Immer auf Deutsch, vorbelegt aus Hinweis, Vertrag und
  Zähler; fehlende Angaben bleiben als sichtbare Lücke `[…]`.
- **PDF nach DIN 5008** (Anschrift im Fenster, Falzmarken) oder **Text kopieren**;
  „Als verschickt markieren“ hakt den Hinweis mit Datum und Notiz ab. Den
  Widerspruch gibt es erst nach der Bestätigung, dass die Rechtsbehelfsbelehrung
  ihn nennt. Absender und Empfänger speichert die App nicht (auf Wunsch merkt
  sich der Browser den Absender). Anleitung:
  [Einen Brief schreiben](docs/anleitungen/brief-schreiben.md).

#### Preisänderungsschreiben im Posteingang

- Übernommene Preise tragen das Datum des Schreibens, den Steuersatz und ein
  „Kündigung bis …“; den Termin der Sonderkündigung gibt es nur einmal. Die
  Kernaussage prüft die Ankündigungsfrist, erkennt eine reine Steueränderung,
  zeigt Mehrkosten mit Spanne und den Abschlag danach und verweist auf die
  Abschlagsregel, wenn der neue Abschlag deutlich stärker steigt als die Kosten.
  Zweitarif: Der Preis geht an das passende Zählwerk.
- Rechnungen übernehmen Rechnungsdatum, Rechnungsnummer, geschätzte Stände (der
  geschätzte Endstand steht an der Rechnung, nicht als Ablesung, und verändert den
  Verbrauch nicht; ein Stand, bei dem der Zähler rückwärts liefe, wird gemeldet),
  Gutschriften, Messentgelt und Bescheid; nennt die Rechnung die Grundversorgung
  oder einen Sondervertrag, schlägt die App die Versorgungsart am Vertrag vor.

#### Verträge widersprechen sich ([#54])

- Hinweis bei Überschneidung, bei einem eingeschlossenen Vertrag, beim Tarif
  einer anderen Verbrauchsart (auch mit geändertem Preis) und bei Abschlägen von
  mindestens dem Doppelten der Kosten, beim selben Vertrag als ein Eintrag; Knöpfe „Ende von … auf … setzen“ und „Beides stimmt“. Vertragsliste,
  Vertragsstatus und Abrechnungsjahr lesen eine gemeinsame Regel; das
  Abrechnungsjahr beschriftet angenommene Abschnitte.

#### Zuständig am Mietverhältnis

- Die Fristen der Nebenkostenabrechnung und der CO₂-Erstattung landen bei der
  Person am Mietverhältnis, sonst beim ersten Wärmezähler („über das
  Mietverhältnis“ in Terminen, „Zu tun“ und Kalender). „Person löschen“ nennt
  Mietverhältnisse mit.

#### Schaufenster und Demo

- Der Beispielhaushalt zeigt immer eine Sonderkündigung mit laufender Frist,
  einen Gebührenbescheid mit Widerspruch und einen widersprüchlichen
  Wasservertrag; die Pages-Demo rechnet den ersten Entwurf jedes Briefs vor.

#### API und Daten (additiv)

- `GET /api/rights` (Befunde mit Normen, Fußzeile, Brief, Fenster),
  `POST /api/letters/render` (Text oder PDF, speichert nichts); Agenda-Arten
  `rights` und `contract_conflict`, Empfehlungskategorie `recht`, Empfehlung
  `r_contract_conflict`, Vorschlag `contract_supply_kind` im Posteingang.
- Felder: Rechnung `received_on`, `invoice_number`, `reading_estimated`,
  Wasser `notice`, Posten `kind: metering` mit `basis` und `vat_pct`; Vertrag
  `supply_kind`; jeder Preis-Eintrag `announced_on`, `vat_pct`,
  `special_termination_until`; Stromzähler `metering_device`, `msb_basic`,
  Einspeisezähler `pv_kw`; Ablesung `reported_on`; Mietverhältnis `assignee_id`;
  Rechnung `estimated_end_reading`. Vertragsstatus `price_increase` und
  `coverage`, Abrechnungsjahr `periods[].assumed`, `advance_vs_cost` (mit
  `contract_id`), `successor.gap_covered`, Warnungen `term_over_10_years`,
  `contract_conflict`, `estimated_reading_backwards`; `GET /api/rights` nennt
  `bills_recorded`; ein Widerspruch nach der Frist endet mit
  `errors.letter.deadlinePassed` (422).

### Changed

- „Laut Rechnung“ zeigt je Posten Art, netto oder brutto und Steuersatz sowie die
  neuen Felder; der Vertragsdialog Strom/Gas die Versorgungsart und ab
  „Erfahren“ je Preis „Schreiben vom“ und „USt %“; der Zählerdialog Strom den
  Messstellenbetrieb; die Erfassung den Schalter „an den Versorger gemeldet“.
- Hilfe → Dokumentation verlinkt „Deine Rechte als Kunde“; das Glossar erklärt
  Grundversorgung und Sondervertrag, Messstellenbetreiber und Preisobergrenze,
  Gebührenbescheid und Schlichtungsstelle Energie.
- Ein künftiger Folgevertrag einer späteren Abrechnungsperiode trägt im
  Vertragsstatus `balance_measured: null`.
- Doku: Docker-Compose-Beispiel für das eigene Stammzertifikat `ET_CA_FILE`
  ([#36]).
- Die Vertragskarte nennt eine angekündigte Preisstufe mit Datum („ab …:
  Arbeitspreis …“) statt nur der Zahl der Preise.

### Fixed

- Fernwärme, Grundversorgung, Stufenpreise und reine Steueränderungen bekamen
  einen falschen Hinweis auf das Sonderkündigungsrecht nach § 41 Abs. 5 EnWG;
  die Laufzeitwarnung kam bei jeder Verbrauchsart ([#55]).
- Rechnungen aus dem Posteingang hatten kein Rechnungsdatum; gebucht wurde am
  Tag nach dem Zeitraum.
- „Laut Rechnung“: Bearbeiten und Speichern machte jeden weiteren Posten zur Art
  „sonstige“.
- Termine aus dem Posteingang (Sonderkündigungsrecht, Zählerstand melden) trugen
  seit v3.7.0 „{date}“ statt des Tages im Titel.
- Das Glossar nannte das Sonderkündigungsrecht ohne Unterschied nach
  Versorgungsart und Energieart.
- **Bonus doppelt gezählt** ([#56]): Begann das Abrechnungsjahr mitten im Monat,
  zählte ein Bonus vom letzten Tag der alten Periode im Saldo bis zur letzten
  Ablesung, im erwarteten Saldo und damit im Abschlagsvorschlag der neuen Periode
  noch einmal. Jetzt zählt der Tag der Gutschrift; die Spalte Bonus in „Verträge &
  Abschläge“ zeigt denselben Bonus wie der Saldo statt eines Monatsanteils.
- Ein stillschweigend verlängerter Vertrag hieß „jederzeit mit höchstens einem
  Monat Frist kündbar“, mit berechnetem frühestem Ende und „zu den letzten
  Preisen“. Strom und Gas: Die Frist steht im Vertrag (der Prüfbericht belegt
  keine allgemeine Monatsfrist); Grundversorgung zwei Wochen (§ 20 StromGVV und
  GasGVV); Fernwärme nach § 32 AVBFernwärmeV (Verlängerung um fünf Jahre,
  Kündigung neun Monate vorher).
- Fernwärme ohne eingetragene Kündigungsfrist: Die App riet kurz vor dem Ende zum
  Wechsel, obwohl die Frist nach § 32 AVBFernwärmeV schon vorbei war. Jetzt
  erinnert sie an den Tag neun Monate vorher und sagt danach, dass sich der
  Vertrag verlängert, bis wann und wann die nächste Kündigung geht; ein
  eingetragener Folgevertrag geht vor. „Wechsel prüfen“ zeigt beim verlängerten
  Vertrag kein vergangenes „läuft bis …“ mehr.
- Preis-Einträge nach dem Ende eines verlängerten Vertrags galten nicht; Saldo,
  Prognose und Vertragskarte rechneten mit dem letzten Preis davor.
- Ein abgelöster Vertrag hieß „Beendet“ neben einem künftigen Ende (jetzt
  „Abgelöst“); eine Lücke, die die automatische Verlängerung füllt, hieß „ohne
  Vertrag“.

### Bekannte Grenzen

- **Den Prüfbericht hat noch kein Mensch gegengelesen.** Die Quellen wurden am
  2026-11-03 gelesen; Zeilen mit „Zu prüfen“ (unter anderem GasGVV im Wortlaut,
  § 309 Nr. 9 BGB, Ausschluss des Widerspruchsverfahrens) und „Unsicher“
  (Neufassung der AVBFernwärmeV, EnWG-Änderung 2026, Festlegung der
  Bundesnetzagentur zu den Preisobergrenzen) sind offen, dazu die Jahresfrist ohne
  Rechtsbehelfsbelehrung ab Bekanntgabe (§ 58 Abs. 2 VwGO), die Rückrechnung
  „neun Monate vor Ablauf“ bei Fernwärme und die Liste der bundesweiten Feiertage.
- Nur deutsches Bundesrecht, keine Landesgesetze. Einen Termin verschiebt die App
  nur beim Fristende des Gebührenbescheids, und nur für Wochenende und
  bundesweite Feiertage; Landesfeiertage kennt sie nicht.
- Abschlag: nicht für Wasser und Gruppenverträge. Schätzung: braucht den
  geschätzten Endstand laut Rechnung. Fernwärme in der Verlängerung: Den
  nächsten Kündigungstag nennt die App, unter „Zu tun“ und im Kalender steht er
  noch nicht. Messentgelt: nur ab 2026-01-01, nicht bei
  netto ohne Steuersatz. Bonus: kein Sofortbonus.
- Anschrift des Versorgers und Lieferanschrift kennt die App nicht (Feld im
  Dialog); das Brief-PDF ist noch nicht an einem echten Fensterumschlag
  geprüft. Die Pages-Demo rechnet nur den ersten Entwurf eines Briefs.
- Haushalt aus Dokumenten übernimmt Preise aus Preisänderungen weiter ohne
  Datum des Schreibens und die Versorgungsart nicht.

### Migration

Keine. Schema bleibt 1.8.0; alle neuen Felder sind optional und reisen im
Backup mit, kein neuer Topf. Das Auslese-Schema des Posteingangs steigt von 6
auf 7 (siehe oben).

### Tests

- **Rechte:** `RightsTest`, `RightsServiceTest`, `RightsFieldsTest`,
  `RightsEndpointTest`, `RightsBillChecksTest`, `RightsAdvanceTest`,
  `RightsPriceChangeTest`, `RightsLettersTest`, `InboxPriceChangeTest`,
  `InboxBillRightsTest`, Node-Suite `rights`.
- **Briefe:** `LetterServiceTest`, `LetterLayoutTest` (Box-Protokoll im
  Fensterumschlag), `LetterEndpointTest`, `PdfCharsetTest`, Node-Suite `letters`.
- **Ordnung:** `ContractConflictTest` (M6 nachgebaut, von Hand gerechnet,
  Abdeckung Tag für Tag), `TenancyResponsibilityTest`, Node-Suite `assignee`.
- **Doku:** `RightsSourcesDocTest` hält den Prüfbericht Zeile für Zeile am Code
  (Norm, Quelle, Stand, Status), Fristen, Preisobergrenzen, Schwellen und
  Beispiele, lässt auf der Erklärseite nur Normen aus dem Prüfbericht zu und
  keine unsichere als Tatsache; `DocumentedThresholdsTest` für die Schwellen der
  Anleitungen. Demo: `DemoDataAlignerTest` (Fristen relativ zu heute),
  `demo.test` (Hinweis und Brief in der Pages-Demo).
- **Nach dem Skeptiker-Lauf:** `RightsRenewedContractTest` (verlängerte
  Verträge), `BonusPeriodBoundaryTest` (#56, Stichtag mitten im Monat),
  `ShowcaseAdvanceHighTest`; nach der Nachprüfung `ContractNoticeFollowUpTest`
  (Fernwärme vor dem Ende, Folgevertrag, Grundversorgung) und Fristende am
  Werktag (Samstag, Sonntag, Ostermontag, 3. Oktober).
- 2088 Testmethoden (+192). Jede neue Regel hat eine Gegenprobe, die sie bricht:
  430 in 10 Paketen, alle rot.

### Lessons Learned

- **Eine Rechtsaussage braucht eine Zeile, bevor sie Text wird.** Der Prüfbericht
  stand zuerst im Konzept, dann als Regeln im Code, dann als Tabelle in der Doku;
  ein Test hält alle drei gleich. Vier Hinweise aus früheren Releases nannten eine
  Norm, die für den Fall nicht gilt.
- **Zwei Pakete, ein Termin.** Posteingang und Prüfung legten beide den Termin
  der Sonderkündigung an; jetzt schreibt der Posteingang das Datum an den Preis,
  und nur die Prüfung legt den Termin an.
- **Ein Beispiel im Konzept ist kein Befund im Code.** Der nachgebaute Fall M6 ist
  ein eingeschlossener Vertrag, keine Überschneidung; erst der von Hand gerechnete
  Haushalt zeigte das.
- **Der Normalfall ist der verlängerte Vertrag.** Alle Prüfungen suchten den
  Vertrag über „aktiv am Tag“; ein Vertrag nach seinem Ende ohne Kündigung war
  für sie unsichtbar, und in echten Daten hat jeder Vertrag ein Ende. Gefunden
  hat das der Skeptiker-Lauf, nicht die Tests: Die Testdaten hatten keine
  verlängerten Verträge.
- **Eine Sprungmarke muss der Renderer der App mögen.** `<a id>` mit Unterstrich
  zeigt das Handbuch als Text an; die Marken heißen jetzt `rights-bill-late` usw.

[#54]: https://github.com/Bingerminger/energietracker/issues/54
[#55]: https://github.com/Bingerminger/energietracker/issues/55
[#56]: https://github.com/Bingerminger/energietracker/issues/56
[#36]: https://github.com/Bingerminger/energietracker/issues/36

---

## [3.10.1] — 2026-11-03 — Sicherheitskorrekturen im Image

PATCH-Release ohne Änderung an der App. Das Docker-Image von 3.10.0 enthielt curl/libcurl 8.22.0 und
brotli 1.2.0, obwohl Alpine schon korrigierte Fassungen anbot; der Scan nach dem Release meldete dazu
kritische und hohe Befunde mit verfügbarer Korrektur. Nach [SECURITY.md](SECURITY.md) bekommt so ein Befund
binnen 7 Tagen ein neues Image und die App für Home Assistant eine neue Patch-Version.

### ⚠️ Für bestehende Installationen

- **Docker:** neues Image ziehen (`:3`, `:3.10`, `:latest` oder `:3.10.1`); Home Assistant zeigt das Update
  der App.
- **Webserver ohne Docker** (Apache, nginx, Synology Web Station): nicht betroffen, nichts zu tun.

### Fixed

- **Image:** Der Bau holt jetzt alle Sicherheitskorrekturen von Alpine (`apk upgrade`); damit curl/libcurl
  8.23.0 und brotli 1.2.1. Das PHP-Basis-Image hinkte diesen Korrekturen hinterher.
- **Code-Scanning:** zwei Befunde `js/incomplete-sanitization` in einer Testhilfe.

### Changed

- **CI:** Der Docker-Job prüft, dass im fertigen Image kein Alpine-Paket mehr aktualisierbar ist.
- **Scan nach dem Release:** Die Ergebnisse erscheinen unter `main`. Security zeigt damit den Stand des
  aktuellen Release und nicht mehr den des letzten Wochen-Neubaus.

### Migration

Keine. Schema bleibt 1.8.0.

### Bekannte Grenzen

- busybox und tar haben Befunde mittlerer Schwere ohne verfügbare Korrektur; sie erscheinen nicht mehr im
  Scan (nur Befunde mit Korrektur) und werden mit der Korrektur in Alpine übernommen.

### Tests

- 1896 Testmethoden (+1): `ImageSupplyChainTest` hält `apk upgrade`, die Prüfung in der CI und die Meldung
  des Scans unter `main` fest.

---

## [3.10.0] — 2026-11-03 — Versprochen und abgesichert

MINOR-Release ohne Schemaschritt (bleibt 1.8.0). 3.10.0 löst ein, was in
[#36], [#38], [#40], [#41] und [#49] (aus Discussion [#42]) zugesagt war. Die
Hauptfunktion ist der **Saldo aus einem Guss**: Die Saldo-Karte trennt, was bis
zur letzten Ablesung gemessen ist, was bis heute geschätzt ist und was bei der
Abrechnung zu erwarten ist, mit einer ehrlichen Spanne auch für Strom und
Wasser; rechnet eine Abrechnung zwei Verträge desselben Versorgers ab, zeigt
jede Ansicht die Summe. Home Assistant spricht der Energietracker jetzt auch
über **HTTPS mit selbst ausgestellten Zertifikaten** an, und der Sensor „Zu tun“
nennt den nächsten Termin. Im **Abrechnungsjahr** zeigt die Übersicht
Trendpfeile, das Umschalten springt nicht mehr nach oben. In der **Kaskade**
([#40]) rechnet die App den Rest je Zählwerk mit passendem Mischpreis und zeigt
den Sonnenstrom je Strang. Das **Docker-Image** kommt ohne supervisord und
Python aus, ist signiert und wird nach jedem Release auf Lücken geprüft. API,
CSV-Format 1, Backup-Format 3.0 und Docker-Umgebung wachsen nur additiv.

### ⚠️ Für bestehende Installationen

- **Image ohne supervisord:** Ein kleines Startskript startet nginx und php-fpm.
  Fällt einer der beiden Dienste aus, endet der Container mit einem Fehlercode,
  statt den Dienst intern neu zu starten. Zurück kommt er über die
  restart-Policy: `--restart unless-stopped` bei `docker run` (alle Beispiele und
  die Unraid-Vorlage tragen sie jetzt), `restart: unless-stopped` in Compose
  (die mitgelieferten Vorlagen hatten es schon), in der App für Home Assistant
  über den **Watchdog**, den du eingeschaltet lassen solltest. `docker stop`
  endet sofort mit Exit-Code 0.
- **„Saldo am ‹Datum›“ statt „Aktueller Saldo“** ([#49]): Die Saldo-Karte zählt
  nur noch bis zur letzten Ablesung und nennt deren Tag; der Stand bis heute
  steht als Zeile darunter und rechnet vor, was seit der Ablesung dazukam. Bei
  seltenem Ablesen kann der gemessene Saldo ein anderes Vorzeichen haben als der
  Stand bis heute. Der Sensor „Saldo“ in Home Assistant bleibt der Stand bis
  heute.
- **Eine Abrechnung über zwei Verträge:** Wechselt der Vertrag in der laufenden
  Abrechnungsperiode beim selben Versorger, erwarten Karte, Kosten & Verträge,
  Übersicht, Werkstatt und Jahresbericht die Summe beider Verträge, und der
  Abschlagsvorschlag rechnet mit ihr; ist ein Teil unsicher, gibt es nur eine
  Spanne. `projected_end_balance` bleibt je Vertrag, die Summe steht in
  `settle_balance` bzw. für Home Assistant in `projected_end_balance_total`.
- **Breiteres Schätzband bei seltenem Ablesen:** Die Breite kommt nur noch aus
  gemessenen Monaten und ist je Monat mindestens 10 % der geschätzten Menge. Wer
  einmal im Jahr abliest, sieht eine deutlich breitere Spanne als bisher, und
  Strom und Wasser haben jetzt ebenfalls eine.
- **Folgevertrag ab dem nächsten Stichtag:** Er gehört zu keiner anstehenden
  Abrechnung. Die Vertragsliste zeigt „–“ statt „≈“, `projected_end_balance` und
  `verdict` sind dort `null`, sein Abrechnungstag ist das Ende seiner ersten
  eigenen Periode.
- **Kaskade mit HT/NT** ([#40]): Der Mischpreis aus HT und NT (Prognose,
  Saldo-Schätzung, Abschlagsvorschlag, Tarifvergleich, Werkstatt) richtet sich
  nach dem Rest je Zählwerk statt nach der Messung; die Beträge ändern sich
  leicht. Mit einem Einspeisezählwerk an Z2 zählen Energiefluss,
  Jahresarbeitszahl und „Strom nach Rollen“ den selbst genutzten Sonnenstrom der
  Wärmepumpe mit.
- **Trendpfeile:** Im Abrechnungsjahr vergleichen sie dieselbe Spanne der
  Periode davor bzw. dieselben Kalendertage ein Jahr früher. Mehr als doppelt
  oder weniger als halb so viel wie im Vergleichszeitraum zeigt in beiden
  Jahresarten „Ablesung prüfen“ statt einer Prozentzahl.
- **Analyse-Zäsur:** „Dauerhaft mehr bzw. weniger Verbrauch“ schlägt die App
  erst vor, wenn mindestens zwei Ablesungen nach dem Wechsel vorliegen; ein
  einzelner Stand mit einer falschen Ziffer reicht nicht mehr.
- **Empfehlung „statistische Anomalie“:** Ein Elternzähler wird mit seinem
  eigenen Verbrauch ohne Subzähler geprüft. Ein Ausschlag der Wallbox erscheint
  nur noch an der Wallbox, nicht mehr am Hauszähler.
- **Prognose-Werkstatt:** Der Ausgangsfall schätzt je Monat wie die Saldo-Karte
  (mit Kalibrierfaktor) und heißt „Wie die Saldo-Karte (kalibriert)“;
  `months[].base_qty` und `base_cost` weichen dadurch von der Prognose ab, wo
  der Faktor nicht 1 ist.
- **Fehlermeldungen von Fremddiensten:** Lehnt ein Cloud-Dienst beim Auslesen ab
  oder antwortet nicht, steht nur sein Grund da, ohne Fehler-ID und ohne
  „Interner Fehler“; im Protokoll als `warning` statt `error`. Wer das Protokoll
  nach `error` filtert, sieht diese Fälle dort nicht mehr.
- **Home Assistant:** Der Saldo-Sensor der Vorlage trägt neue Attribute
  (`projected_end_balance`, `projected_end_balance_total`,
  `projected_end_range_total`, `measured_balance`, `measured_until`); sein Wert
  bleibt unverändert. Eine früher kopierte Vorlage bekommt sie mit den Zeilen
  `json_attributes_path` und `json_attributes`. Die Testnachricht meldet einen
  Zertifikatsfehler mit
  seiner Art (`tlsIssuer`, `tlsName`, …) statt `network`.
- **Entfernt:** `scripts/init_data.py` (der alte Excel-Import aus v1.0.0, seit
  v2.14.0 als veraltet gekennzeichnet) und `requirements.txt`. Der CSV-Import in
  der App kann alles, was das Skript konnte.
- **Signatur:** Images ab 3.10.0 sind mit cosign signiert; ältere Tags bleiben
  unsigniert. Prüfen geht mit cosign 3 oder neuer.

### Added

#### Saldo aus einem Guss ([#49], Discussion [#42])

- **Gemessen und geschätzt getrennt:** Über der Saldo-Karte steht „Gemessen vom
  ‹Beginn› bis zur letzten Ablesung am ‹Datum›“, die Spalten heißen „Verbraucht
  bis ‹Datum›“, „Abschläge bis ‹Datum›“ und „Saldo am ‹Datum›“. Die Zeile „Bis
  heute geschätzt: …“ rechnet vor, was seit der Ablesung dazukam (Verbrauch
  geschätzt, Grundpreis, dagegen Abschläge und Sonderzahlungen). Ohne
  gemessenen Tag heißt die Spalte „Saldo heute (geschätzt)“.
- **Kachel und Karte enden am selben Tag:** Die Kachel heißt „Abschläge ‹Beginn›
  bis ‹Datum›“; mit Vertragsbeginn am 1. Januar und ohne Sonderzahlungen zeigen
  beide denselben Saldo. Beginnt der Saldo der Karte erst innerhalb des
  Kalenderjahres (Stichtag, Vertragswechsel), sagt die Kachel „Saldo: siehe
  Saldo-Karte, sie rechnet ab …“ statt eines zweiten Saldos.
- **Eine Abrechnung, mehrere Verträge:** Rechnet dieselbe Abrechnung einen
  Vorvertrag desselben Versorgers mit ab, nennt die Karte ihn mit Zeitraum und
  Saldo (mit „≈“, wenn er überwiegend geschätzt ist, als Spanne, wenn er
  unsicher ist), und gemessen wie bis heute rechnet sie über beide. Dieselbe
  Summe zeigen Kosten & Verträge, Einsteiger-Übersicht, „Wohin geht mein Geld?“,
  der Satz über „Prognose im Detail“, der Heizgrenze-Hinweis, die Werkstatt, der
  Jahresbericht und Home Assistant.
- **Spanne überall:** Auch Strom, Wasser und Heizarten ohne verlässliches
  Heizmodell haben eine Breite der Schätzung („Je nach Schätzung …“, mit zu
  wenigen gemessenen Monaten „Zu wenige gemessene Monate, …“). Sie steht an
  Saldo-Karte, Einsteiger-Übersicht, „Wohin geht mein Geld?“, Kosten & Verträge,
  im Jahresbericht und in dessen „Auf einen Blick“.
- **Werkstatt wie die Karte:** Der Ausgangsfall der Prognose-Werkstatt hat
  dieselben Monatskosten wie der Saldo-Verlauf der Karte. Unter „Prognose im
  Detail“ sagt ein Satz, um wie viel der Kalibrierfaktor die Mengen der Karte
  verschiebt (ab 2 %).
- **Im Schaufenster und in der Demo** ist Gas zwölf Tage vor heute abgelesen,
  damit der gemessene Saldo und die Schätzung bis heute zu sehen sind; der
  letzte Schritt der Ersteinrichtung erklärt die drei Salden in einem Satz.

#### Home Assistant und Heimnetz ([#36])

- **HTTPS mit eigenem Stammzertifikat:** Home Assistant, Texterkennung, Auslesen
  im Heimnetz und evcc erkennen Zertifikate an, die du selbst ausgestellt hast:
  als Datei im Container (`ET_CA_FILE`) oder unter Einstellungen → Experte →
  „Verbindungen im Heimnetz“. Das Stammzertifikat gilt zusätzlich zu den
  üblichen, die Prüfung bleibt an. Als Notlösung „Zertifikat im Heimnetz nicht
  prüfen“: standardmäßig aus, mit Warnung, nur für Adressen im Heimnetz. Die
  System-Diagnose nennt die eigenen Stammzertifikate.
- **Meldung je Zertifikatsfehler:** Aussteller unbekannt, Zertifikat passt nicht
  zur Adresse, abgelaufen oder Stammzertifikate nicht lesbar, jeweils mit dem
  passenden Rat; entschieden am Fehlercode, nicht am Wortlaut.
- **Sensor „Zu tun“ zeigt das Kommende:** `/api/todo` liefert zusätzlich `soon`
  (bald fällig, mit dem Vorlauf der App) und `next_upcoming` (den nächsten
  Termin mit Datum, auch wenn er noch nicht fällig ist). Der Zustand bleibt die
  Zahl der fälligen Punkte; die Vorlage hat zwei neue Sensoren.
- **Erwartet bei Abrechnung in Home Assistant:** Der Saldo-Sensor trägt die
  Summe der Abrechnung (`projected_end_balance_total`), die Spanne, wenn die
  Karte nur sie zeigt (`projected_end_range_total`), und den gemessenen Saldo
  mit seinem Tag (`measured_balance`, `measured_until`).

#### Abrechnungsjahr in der Übersicht ([#36])

- **Trendpfeile im Abrechnungsjahr:** Die Kacheln „Verbrauch“ und „Kosten
  (bisher im Abrechnungsjahr)“ vergleichen vom Beginn der Periode bis zur
  letzten Ablesung mit denselben Tagen der Periode davor. Gibt die Periode davor
  keinen fairen Vergleich her (etwa nach einem Lieferantenwechsel mitten im
  Jahr), vergleicht der Pfeil dieselben Kalendertage ein Jahr früher. Der
  Tooltip nennt beide Zeiträume; unter 14 Tagen gibt es keinen Pfeil.
- **„Ablesung prüfen“ statt ▲ 1.382 %:** Ist es mehr als doppelt oder weniger
  als halb so viel wie im Vergleichszeitraum, steht ein Link zur Verbrauchsart
  statt einer Prozentzahl, im Kalender- wie im Abrechnungsjahr und in der
  Einsteiger-Übersicht.

#### Kaskade ([#40])

- **Einspeisung in der Kaskade:** Zählen auch die Zähler hinter dem
  Netzanschluss rückwärts (2.8.0), bekommt das Einspeisezählwerk von Z2 unter
  PV-Einspeisung „Einspeisung in der Kaskade → Einspeisezählwerk von“. Es zählt
  nicht als Einspeisung ins Netz. Aus den Differenzen rechnet die App, wie viel
  Sonnenstrom Haushalt (Z3 − Z2) und Wärmepumpe (Z2 − Z1) selbst nutzen; die
  Karte „Sonnenstrom je Strang“ unter PV-Erzeugung zeigt es, mit „≈“ für Monate
  aus verteilten Ablesungen. Die Tabelle der Wärmepumpe zeigt in solchen Monaten
  „≈“ am Strom und keine Arbeitszahl.
- **Assistent „Messkonzept“:** In der Kaskade mit PV legt er das
  Einspeisezählwerk von Z2 an, gibt der PV-Erzeugung (Z3) die Kennzahl 2.8.0 und
  zeichnet die Anlage hinter Z2.

#### Posteingang

- **Rechnungskorrektur erkannt:** Die Auslesung liest Rechnungsnummer
  (`invoice_number`) und einen Bezug auf eine frühere Rechnung
  (`corrects_invoice`); Auslese-Schema 6.

#### Image, Sicherheit und Mitmachen

- **Signierte Images:** Jedes veröffentlichte Image (Release und wöchentlicher
  Neubau, Standard und ohne root) ist mit cosign ohne Schlüssel signiert;
  Stückliste und Herkunftsnachweis hängen weiter am Image. Prüfanleitung unter
  „Docker-Betrieb“ und in SECURITY.md.
- **Prüfung auf Lücken direkt nach jedem Release.** SECURITY.md nennt Fristen:
  Eingangsbestätigung einer Meldung binnen 7 Tagen; eine kritische oder hohe
  Lücke mit Korrektur bekommt binnen 7 Tagen ein neues Image, und die App für
  Home Assistant eine neue Patch-Version, damit sie es holt.
- **`AGENTS.md`** für Beitragende, die mit KI-Agenten arbeiten; CONTRIBUTING
  erklärt Wünsche (Discussions → Ideas), Board, Milestones und Status-Labels.
- **Danke sagen:** Hat die App gerade geholfen („Rechnung prüfen“ findet eine
  Abweichung, ein Termin ist vor dem Fälligkeitstag erledigt, der Jahresbericht
  ist gedruckt oder heruntergeladen), erscheint höchstens einmal im Quartal je
  Gerät eine ruhige Zeile mit einem Link zum Unterstützen. Kein Dialog, nie in
  der Demo, abschaltbar (`support_hint`). CREDITS.md hat einen Abschnitt
  „Unterstützer“.

#### API und Daten (additiv)

- **Keine neue Route.**
- **Daten:** am Zähler der PV-Einspeisung `cascade_meter_id`; Einstellungen
  `home_ca_pem`, `home_tls_insecure` (beide nur Verwalter) und `support_hint`;
  Umgebungsvariable `ET_CA_FILE`. Kein neuer Topf im Backup.
- **Antworten:** im Vertragsstatus `balance_measured`, `settle_balance`,
  `settle_verdict`, `settle_range`, `settle_parts`, `settle_measured`,
  `settle_today`, `settle_uncertain`, `projection_band` auch ohne Heizmodell
  (mit `few_measured`); `/api/summary` je Vertrag `projected_end_balance_total`,
  `projected_end_range_total`, `measured_balance`, `measured_until`,
  `projection_band`, `balance_measured`, `settle_balance`, `settle_range`;
  `periods[].prev_same_span` (mit `basis`) in den Abrechnungsperioden;
  `/api/todo` `soon`, `next_upcoming`; `/api/diagnostics` `home_tls`;
  `rest_of.registers` an Gruppen; `/api/pv-summary` `cascade`; Monate der
  Wärmepumpe mit `estimated`; Effizienz `strom.grid_only`; Empfehlung R4
  `evidence.without_submeters`; `monthly_total[].cost_measured` in der Summe
  der Art; im Posteingang `replaces`, `correction`, `bill_book.data.rebook`,
  `detail.same_on` und die Auslesung mit `schema_version` 6.

### Changed

- **Rest je Zählwerk** ([#40]): Je Zählwerk abgerechnet hat die App schon seit
  v3.9.0 (HT minus HT, NT minus NT, ein Zählwerk unter null zählt nicht gegen
  das andere). Neu ist, dass der Hinweis zur Rest-Abrechnung jedes Zählwerk
  nennt („450 kWh, je Zählwerk HT 250 kWh = 400 kWh − 150 kWh · NT 200 kWh =
  300 kWh − 100 kWh“, `rest_of.registers`) und dass der Mischpreis der Gruppe
  mit dem Rest je Zählwerk gewichtet ist.
- **Effizienz in der Kaskade:** Mit Einspeisezählwerk an Z2 zählt die
  Effizienzkennzahl die Wärmepumpe weiter nur mit dem Strom aus dem Netz und
  sagt das an der Kachel; Jahresarbeitszahl und Energiefluss zählen den selbst
  genutzten Sonnenstrom mit.
- **Abschlagsvorschlag kurz vor der Abrechnung** ([#38]): Die Regel ist
  geblieben und jetzt für Nachzahlung und Guthaben beschrieben, mit „genau drei“
  Abschlägen und den Raten je Jahr laut Abschlagsplan, samt Rechenbeispiel.
- **Umschalten ohne Sprung** ([#36]): Kalender- und Abrechnungsjahr sowie die
  Stufe zeichnen die Seite an Ort und Stelle neu, ohne „Lädt …“; Leseposition,
  Fokus und Schaubilder bleiben, die Analyse behält Art und Zähler.
- **Image:** ohne supervisord, Python und setuptools; die Prüfung auf Lücken
  meldet nur noch Befunde, für die es eine Korrektur gibt; `docker/login-action`
  4.7.0 ([#50]); PHPUnit bleibt bei 11 (PHPUnit 12 verlangt PHP 8.3).
- **Handbuch:** Saldo aus einem Guss in den Grundlagen, Einspeisung in der
  Kaskade in Anwendungsfall H, HTTPS mit eigenem Zertifikat in der Anleitung zu
  Home Assistant, Rechnungskorrektur und Anfangsstand im Posteingang, Signatur
  und Startskript unter Docker-Betrieb; neue und erneuerte Bilder in beiden
  Sprachen.

### Fixed

- **Leere Antwort nach einer Zeitüberschreitung unter PHP 8.5:** Setzte PHP nach
  einem fatalen Fehler selbst die Statuszeile, warf die Fehlerbehandlung beim
  Antworten eine Warnung als Ausnahme, und die Antwort blieb leer. Der Aufruf
  stammt aus v2.6.0, sichtbar wurde es mit PHP 8.5, also im Docker-Image. Jetzt
  kommt auch dann eine Fehlermeldung mit Fehler-ID.
- **Absage eines Diensts als „Interner Fehler“** ([#41]): Lehnt ein Cloud-Dienst
  ab oder antwortet er nicht, steht nur sein Grund da.
- **Neuere OpenAI-Modelle beim Auslesen** ([#41]): Lehnt der Dienst
  `temperature` oder `max_tokens` ab und nennt den Parameter, fragt die App
  einmal ohne Temperatur bzw. mit `max_completion_tokens` nach. Dienste, die
  beides nehmen, bekommen dieselbe Anfrage wie bisher.
- **Erwartet bei Abrechnung mit zwei Verträgen:** Wechselte der Vertrag in der
  laufenden Abrechnungsperiode beim selben Versorger, zählte „Erwartet bei
  Abrechnung“ nur den laufenden Vertrag; jetzt zeigt eine Abrechnung über zwei
  Verträge ihre Summe.
- **Energiefluss der Wärmepumpe in der Kaskade** ([#40], seit v3.9.0): Er zeigte
  die ganze Messung des vorderen Zählers samt Haushalt, jetzt ihren eigenen
  Verbrauch.
- **Saldo-Karte bei Guthaben** ([#38]): Kurz vor der Abrechnung riet sie auch
  bei einem Guthaben, den Abschlag „nicht zu erhöhen“; jetzt „nicht senken“.
- **„Danach angemessen“ aus einem endenden Vertrag:** Endet der Vertrag zur
  Abrechnung und ist ein Folgevertrag eingetragen, nennt die Karte keinen
  laufenden Abschlag aus den alten Preisen mehr.
- **Folgevertrag ab dem nächsten Stichtag:** Er rechnete am Tag vor seinem
  Beginn ab, mit einem erwarteten Saldo von rund einem Tag Kosten.
- **Anfangsstand einer Rechnung am Vortag:** Ist derselbe Stand deine Ablesung
  bis drei Tage vor dem Tag der Rechnung, ist er im Posteingang „schon
  vorhanden“; bisher entstand ein zweiter Stand mit 0 Verbrauch.
- **Rechnungskorrektur im laufenden Posteingang:** Sie wurde nur am Titel
  erkannt und ersetzte eine schon gebuchte Rechnung nicht. Jetzt ersetzt sie die
  erfasste Rechnung desselben Zählers und Zeitraums samt Buchung, vorab
  angehakt und mit „ersetzt“; erkannt an Bezug, Rechnungsnummer,
  Ausstellungsdatum oder Titel; eine nachweislich ältere Fassung ersetzt nichts.
  Die Kernaussage sagt, was sich am Ergebnis ändert.
- **Anomalie am Elternzähler:** Ein Ausschlag eines Subzählers erschien auch am
  Elternzähler, der ihn mitmisst. Monate, in denen ein Subzähler nicht ganz
  gemessen ist, zählen dort nicht mit, und der Text nennt die abgezogenen
  Subzähler.
- **Beschriftung im Abrechnungsjahr** ([#36]): Die Kacheln der Übersicht hießen
  „letzte 12 Monate“, zählten aber seit Beginn des Abrechnungsjahrs.
- **Analyse:** Beim Umschalten von Kalender- und Abrechnungsjahr begann sie
  wieder mit der ersten Verbrauchsart.
- **Ein Tag Unterschied:** Die Kachel im Abrechnungsjahr nennt den Tag der
  Ablesung wie Karte und Übersicht.
- **Abrechnungsjahr ohne Namen** stand doppelt da („… 31.08.2026–29.07.2027:
  31.08.2026 bis 29.07.2027“).
- **Monatsmittel der Kachel „Kosten“** zählt einen angebrochenen Monat nach
  seinen Tagen und fehlt unter vier Wochen (bisher etwa „ø 37,40 €/Monat“ aus
  vier Tagen).
- **Strom-Saldo-Übersicht** rechnete im angebrochenen Monat den vollen
  Grundpreis.
- **„Erstellt am“** der Ergebniskarten in Werkstatt, Szenario-Druck und
  Flexibilität stand kurz nach Mitternacht auf dem Vortag (UTC statt Ortszeit).
- **Code-Scanning:** drei Befunde (unvollständige Maskierung) in Testhilfen.
- **TRADEMARKS.md** sagte, der Energietracker verbinde sich nicht mit OpenAI;
  seit dem Auslesen in der Cloud (v3.7.0, Opt-in) stimmte das nicht, und die
  Anbieter fehlten.

### Bekannte Grenzen

- Die Attribute des Saldo-Sensors sind gegen die JSONPath-Auswertung
  nachgerechnet, die Home Assistant benutzt, aber noch nicht in einem laufenden
  Home Assistant geprüft. Ohne laufenden Vertrag schreibt Home Assistant bei
  jeder Abfrage eine Warnung ins Protokoll; der Zustand stimmt.
- `ET_CA_FILE` ist gegen einen echten TLS-Server geprüft, im fertigen Image erst
  mit der Abnahme dieses Release. Die App für Home Assistant bietet `ET_CA_FILE` nicht als Option
  an; dort genügt die Einstellung in der App.
- Mit einer anderen TLS-Bibliothek als OpenSSL meldet die App eine
  Namensabweichung als allgemeinen Zertifikatsfehler.
- In der Kaskade zählt die Effizienzkennzahl für die Wärmepumpe nur den Strom
  aus dem Netz; Jahresarbeitszahl und Energiefluss zählen den Sonnenstrom mit.
  Die App rechnet eine Kaskadenstelle (Z2); mehrere Zähler hinter Z1 mit eigener
  Einspeisung und den Eigenbedarf des Wechselrichters an Z3 rechnet sie nicht
  getrennt. Über eine Ablesungslücke rechnet die Jahresarbeitszahl genau; Monate
  ohne gemessenen Sonnenstrom zeigen keine eigene Arbeitszahl.
- „Prognose im Detail“ zeigt die Prognose ohne Kalibrierfaktor, der Ausgangsfall
  der Werkstatt rechnet mit ihm; ein Satz nennt den Unterschied ab 2 %.
- Überschneiden sich zwei Verträge laut Eintrag (ein alter läuft über den Beginn
  eines neuen hinaus), warnt die App noch nicht; Vertragsliste und
  Abrechnungsjahr behandeln das Ende des alten verschieden.
- Der Danke-Hinweis merkt sich den Tag je Gerät im Browser; in einem Haushalt
  mit mehreren Geräten kann er je Gerät einmal im Quartal erscheinen.

### Migration

Keine. Schema bleibt 1.8.0; neue Felder sind optional, kein neuer Topf im
Backup (die neuen Einstellungen liegen in `settings.json`; ein Stammzertifikat
ist kein Geheimnis und steht im Backup). Das **Auslese-Schema des Posteingangs**
steigt von 5 auf 6: Ein Dokument, das vor 3.10.0 ausgelesen wurde, behält seine
Auslesung; beim nächsten Neu-Auslesen trifft der Zwischenspeicher einmal nicht,
und erst dann kommen Rechnungsnummer und Bezug dazu. Für Docker: die
restart-Policy setzen (siehe oben).

### Tests

- **Saldo:** `BalanceMeasuredTest`, `PeriodEndEstimateTest`, `SettleSumTest`,
  `SummarySettleTotalTest`, `ProjectionBandRatesTest`, `OneProjectionTest`,
  `ScenarioServiceTest`, Node-Suiten `explainer`, `chart`, `ha-snippet`.
- **Abrechnungsjahr und Oberfläche:** `SameSpanTrendTest`, `ReadingCheckTest`,
  `SupportHintSettingTest`, Node-Suiten `router`, `lists`, `release-notice`,
  `scenario`.
- **Heimnetz und Fehler:** `HomeTlsTest` und `HomeTlsEndpointTest` gegen einen
  echten TLS-Testserver mit im Test erzeugter CA, `OpenAiParamRetryTest` mit
  aufgezeichneten erfundenen Antworten, `ErrorHandlerTest`,
  `ErrorHandlerFatalTest` gegen einen echten `php -S`.
- **Kaskade:** `CascadeFeedTest`, `CascadeFeedEstimatedTest`,
  `MeteringConceptServiceTest`, `FlexibilityInsightTest`, Node-Suite
  `metering-concepts`.
- **Korrekturen:** `InboxStartReadingTest`, `InboxBillCorrectionTest`,
  `AnomalyParentRestTest`, `EvaluationDetailsTest`.
- **Image:** `ContainerStartTest` (Startskript mit nachgebauten Diensten unter
  `/bin/sh`), `ImageSupplyChainTest`, `TrademarksTest`; in der CI ein Schritt,
  der beide Varianten des Images stoppt und einen Dienst beendet.
- **Doku:** `DocumentedThresholdsTest` bindet die Zahlen der neuen Sätze an den
  Code (Vorlauf, Horizont, Grenze des Trendpfeils, Kalibrier-Satz, Monatsmittel,
  Netze des Heimnetzes, Arten eines Zertifikatsfehlers); `ContainerStartTest`
  sucht die restart-Policy in allen Beispielen der Doku. Die Rechenbeispiele der
  Grundlagen rechnen Tests mit der App nach.
- 1895 Testmethoden (+133). Jede neue Regel hat eine Gegenprobe, die sie
  bricht: 300 in 8 Paketen, alle rot.

### Lessons Learned

- **Ein Saldo braucht sein Datum.** „Aktueller Saldo“ war bei seltenem Ablesen
  ein monatealter Stand, und die Schätzung bis heute hatte kein eigenes Wort.
  Jetzt nennt jede Zahl ihren Tag, und die Zeile bis heute rechnet vor.
- **Die Breite folgte der Ablesedichte, nicht der Unsicherheit.** Aus
  gleichmäßig verteilten Monaten kam fast keine Streuung, wer einmal im Jahr
  ablas, bekam die sicherste Aussage. Gefunden wurde das an einem erfundenen
  Haushalt mit seltenen Ablesungen, nicht an den Beispieldaten, die monatlich
  ablesen.
- **Eine Summe muss jede Ansicht erreichen.** Die Summe zweier Verträge stand
  erst an fünf Stellen, an mehreren anderen nicht, eine davon mit dem Satz „wie
  die Saldo-Karte“. Seitdem lesen alle Ansichten dieselbe Funktion.

[#36]: https://github.com/Bingerminger/energietracker/issues/36
[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#40]: https://github.com/Bingerminger/energietracker/issues/40
[#41]: https://github.com/Bingerminger/energietracker/issues/41
[#42]: https://github.com/Bingerminger/energietracker/discussions/42
[#49]: https://github.com/Bingerminger/energietracker/issues/49
[#50]: https://github.com/Bingerminger/energietracker/pull/50

---

**Vermarktungssatz:** Ein Saldo, eine Wahrheit: Der Energietracker zeigt, was
gemessen ist, was geschätzt ist und was dich bei der Abrechnung erwartet, mit
ehrlicher Spanne, spricht Home Assistant auch über HTTPS mit deinem eigenen
Zertifikat an und kommt als schlankes, signiertes Image.

---

---

## [3.9.0] — 2026-10-27 — Jeder Vertrag zahlt nur seinen Teil. Messkonzepte, Home Assistant und der Vertrag aus der Rechnung

MINOR-Release ohne Schemaschritt (bleibt 1.8.0). 3.9.0 enthält, was als 3.7.1
(GitHub [#38]) und 3.8.0 ([#36]) angekündigt war; diese Nummern entfallen. Neu
sind **Messkonzepte** ([#40]): Hat ein Subzähler einen eigenen Vertrag, rechnet
der Elternzähler nur noch den Rest, eine Kaskade mit Wärmepumpe, HT/NT und PV
lässt sich abbilden, Zählwerke tragen ihre OBIS-Kennzahl, und ein Assistent mit
Schaltbildern legt alles an. Der Energietracker **meldet sich selbst bei Home
Assistant**: Fristen, Termine, Warnungen und neue Post, dazu ein Sensor „Zu tun“.
Aus einer Jahresrechnung entsteht der **Vertrag samt Preisen und
Abschlagsplan**, auch für Wasser mit Abschlägen alle zwei Monate. Die
**Heizgrenze** steht dort, wo sie wirkt, ein **vertippter Zählerstand** fällt
auf, und Saldo-Karte, Jahresbericht und Prognose-Werkstatt rechnen aus **einer**
Projektion. Dazu: Haushalt aus Dokumenten auf einem bestehenden Haushalt,
Personen im Haushalt ohne Anmeldung, eine Ersteinrichtung mit Zeichnungen und
ein Durchgang durch die ganze Oberfläche. API, CSV-Format 1, Backup-Format 3.0
und Docker-Umgebung wachsen nur additiv.

### ⚠️ Für bestehende Installationen

- **Rest-Abrechnung am Elternzähler** ([#40]): Hat ein Subzähler einen eigenen
  Vertrag (oder rechnet er über den Gruppenvertrag seiner Gruppe), rechnen
  Kosten, Vertragsmenge, Saldo, Prognose, Tarifvergleich, Rechnungsprüfung und
  Jahresbericht des Elternzählers ab dem Beginn dieses Vertrags nur noch den
  Rest. Bis 3.7 wurde die Menge des Subzählers über beide Verträge bezahlt, und
  die Monatssumme der Kosten enthielt den Subzähler nicht: Am Elternzähler sinken
  die Kosten, in der Summe der Verbrauchsart steigen sie. Effizienz,
  Jahresarbeitszahl und „Strom nach Rollen“ rechnen je Zähler mit dem eigenen
  Verbrauch. Ein Subzähler ohne eigenen Vertrag bleibt eine Aufschlüsselung.
- **Saldo über die laufende Abrechnungsperiode:** Saldo-Karte, Kosten &
  Verträge, Jahresbericht, „Wohin geht mein Geld?“ und Prognose-Werkstatt
  rechnen einen laufenden Vertrag über die laufende Abrechnungsperiode, auch
  ohne erfasste Rechnung. Bis 3.7 zählte die Karte ohne Rechnung ab
  Vertragsbeginn, die Werkstatt das Abrechnungsjahr; beide nannten verschiedene
  Salden. Als Abrechnungstag steht überall der **letzte Tag** des Zeitraums
  (`settle_on`, etwa 31.12. statt 01.01.). Bleiben weniger als drei Abschläge bis
  zur Abrechnung, schlägt die Karte keinen Nachholbetrag mehr vor
  (`suggested_advance` ist dann `null`, `suggestion_withheld: "short"`), sondern
  den laufend passenden Abschlag.
- **Abschläge der gemessenen Tage:** Die Kachel „Abschläge“ und die
  Monatstabelle zählen im ersten und letzten Monat einer Ablesereihe den
  Abschlag tagesanteilig (`advance_measured_eur`), nicht mehr voll.
- **Verteilt auch nach Tagen:** Ein Monat gilt auch dann als verteilt, wenn
  weniger als die Hälfte seiner Tage aus Abständen bis 45 Tage stammt
  (`measured_day_share`). Bei Zählern mit wenigen Ablesungen können sich
  Abweichungen, Empfehlungen, Heizmodell und Prognose ändern; Monatswerte und
  Kosten bleiben.
- **Prognose:** Ein Kalendermonat ohne eigene Vorgeschichte kommt aus dem
  Heizmodell statt aus der Regression der Monatssummen; ist das Modell nicht
  verlässlich, mit der gemessenen Sommer-Grundlast (`heat_model_summer`), sonst
  aus verteilten Werten, die bei Heizarten nur noch aus Abständen bis 62 Tagen
  zählen. Wo Knickmodell oder Sigmoide flach sind, gilt der gemessene
  Saisonwert. Ohne Wetterbezug (Strom, Wasser) und ohne zwölf gemessene
  Kalendermonate folgt die Jahresmenge dem Verbrauch der letzten 365 Tage
  (`level_last_year`). Prognosen von Heizarten, besonders mit dem Knickmodell,
  und von Strom mit wenigen Ablesungen ändern sich. Die Anzeige nennt den
  wirksamen Anteil der Heizkurve (`blend_effective`).
- **Heizgrenze-Vorschlag** ([#38]): geglättet über 1 °C, ohne Grenzen, bei denen
  der Fit viele Monate verwirft oder Mai bis September überschätzt, mit Spanne;
  vorgeschlagen ist die Grenze, die am wenigsten ändert. Vorschläge können sich
  gegenüber 3.7 verschieben, meist um 0,5 bis 1 °C nach oben. Die
  Grundlast-Prüfung misst nach unten die Grundlast des Modells selbst; bei sehr
  hohen Heizgrenzen schlägt die Gütesperre jetzt an, wo sie bis 3.7 knapp
  bestand. Wiederkehrende Monate sind ein Muster und keine Empfehlung mehr.
- **Energiefluss der PV:** Die gemessene Einspeisung wird nicht mehr an der
  verteilten Erzeugung gekappt (`flows.pv_grid`). Der Block „Sonnenstrom“ im
  Jahresbericht rechnet alle Mengen aus einem Zeitraum und vergleicht nur ganze
  Jahre.
- **Künftige Verträge** zeigen Arbeitspreis und Abschlag ihres Beginns statt
  „–“ (API bisher `null`).
- **Posteingang:** Der Browser setzt die Textebene eines PDFs nach der Lage der
  Zeichen zusammen; rückwärts gezeichnete Zeilen und Stücke ohne Lücke ergeben
  einen anderen Text als bisher. Die Auslesung trägt `schema_version` 5; ein
  schon ausgelesenes Dokument behält seine Auslesung, „Neu auslesen“ fragt mit
  der neuen Textebene. Ein Ablesecode gilt nur noch für den Stand direkt davor:
  Von „Altstand … I · Neustand … S“ wird nur der Neustand als geschätzt angelegt.
  Gilt am Zähler gar kein Vertrag, ist „Vertrag … aus dieser Rechnung anlegen“
  vorab angehakt.
- **Haushalt aus Dokumenten:** Preise, Abschläge und Rechnungen eines Vertrags,
  der erst entsteht, gehen nur mit ihm. Eine Auswahl ohne ihren Vertrag lehnt
  `POST /api/inbox/draft/apply` jetzt vor dem Schreiben ab
  (`400 errors.inboxDraft.needs.contract`); bis 3.7 scheiterten die Einträge
  einzeln, und eine Rechnung entstand ohne Vertrag.
- **Überwachter Ordner:** Die App liest ihn jetzt auch, ohne dass jemand sie
  öffnet, höchstens alle fünf Minuten nach einer beliebigen Anfrage (im
  Docker-Image fragt der Gesundheitscheck alle 30 Sekunden).
- **App für Home Assistant:** Sie fordert neu `homeassistant_api` (für die
  Benachrichtigungen über den Supervisor) und die Freigabe `/share` mit
  Schreibrecht an. Der überwachte Ordner liegt dort unter
  `/share/energietracker/posteingang`. Benachrichtigungen bleiben aus, bis ein
  Verwalter sie einschaltet.
- **Personen:** Ohne Anmeldung zeigt Einstellungen → Zugriff keine
  Personenliste mehr; die Personen stehen unter Haushalt & Gebäude. Das
  Wasser-Feld „Personen im Haushalt“ heißt „Anzahl der Personen“.
- **Kataloge:** neue Schlüssel in allen sieben Sprachen; geändert unter anderem
  `assignee.noPeople`, `settings.users.noAccessHint`,
  `settings.field.wasser_personen_anzahl.label`, `inbox.empty` und die
  Kartentitel der Einstellungen (Symbol nicht mehr im Text); entfernt
  `settings.users.hintOff`, `settings.users.deleteHintOff`,
  `contracts.water.apMonthly`.
- **Keine neue Verbindung nach außen ohne Zutun:** Benachrichtigungen gehen nur
  an die Adresse, die ein Verwalter einträgt; eine Adresse außerhalb des
  Heimnetzes nur mit `https://`.

### Added

#### Messkonzepte ([#40])

- **Rest-Abrechnung am Elternzähler:** Ein Subzähler mit eigenem Vertrag wird
  tagesgenau abgezogen, nur an Tagen, an denen sein Vertrag läuft. Am Zähler, an
  seinem Vertrag und in „Rechnung prüfen“ steht, wie gerechnet wurde („300 kWh =
  500 kWh gemessen − 200 kWh Wärmepumpe“). Fehlen Stände des Subzählers, schreibt
  die App seine letzte Tagesrate bis zu 92 Tage fort und sagt es; misst er mehr
  als der Elternzähler, wird kein negativer Rest berechnet, und ein Hinweis bittet,
  die Ablesungen zu prüfen. Beim Anlegen eines Vertrags am Subzähler sagt ein
  Satz, was sich am Elternzähler ändert. Nicht bei Wasser (dort zieht der
  Gartenzähler über das Schmutzwasser ab).
- **Kaskade mit Wärmepumpe, HT/NT und PV:** als Anwendungsfall H beschrieben und
  gerechnet; die Rollen folgen dem eigenen Verbrauch (vorn die Wärmepumpe als
  Rest, dahinter der Haushalt).
- **Zählwerke mit OBIS-Kennzahl** (1.8.0, 1.8.1, 1.8.2, 2.8.0) am Zähler. Home
  Assistant (Zählernummer plus Kennzahl) und der Posteingang ordnen Stände
  derselben Zählernummer dem passenden Zählwerk zu, ein Einspeise-Zählwerk der
  PV-Einspeisung.
- **Assistent „Messkonzept einrichten“** in fünf Schritten: Was hängt am
  Stromanschluss, wie hängen die Zähler (Schaltbilder für zwei Zähler
  nebeneinander, Subzähler dahinter, Kaskade oder einen Zähler für alles),
  welche Zähler und welche Verträge gibt es. Er legt Zähler, Zählwerke, Gruppen
  und Verträge an, ordnet vorhandene Zähler zu, statt sie doppelt anzulegen,
  lässt laufende Verträge stehen und sichert vorher den Stand. Ein neuer Zähler
  bekommt Einbautag und Stand beim Einbau als erste Ablesung. Erreichbar über
  die Zählerseite, Einstellungen → Verbrauchsarten & Abrechnung und die
  Ersteinrichtung.
- **Gleich zu Beginn:** Wer in der Ersteinrichtung Strom und PV wählt, bekommt
  den Schritt „Wie hängen deine Zähler?“ mit Schaltbild: „Ein Zähler je Art“ ist
  vorgewählt, „Anderer Aufbau“ öffnet am Ende den Assistenten.
- **Im Schaufenster und in der Demo:** Der Beispielhaushalt „Erst einmal alles
  ansehen“ hat eine Wärmepumpe mit eigenem Doppeltarifzähler (HT/NT) und
  Gruppenvertrag hinter dem Hauptzähler; der Hauptzähler rechnet sichtbar nur den
  Rest. In der öffentlichen Demo führt der Assistent mit vorberechneten
  Vorschauen bis zur Zusammenfassung, Anlegen ist dort gesperrt.

#### Benachrichtigungen an Home Assistant ([#36])

- **Der Energietracker meldet sich selbst:** fällige Termine, Fristen und
  weitere Punkte aus „Zu tun“, Warnungen und neue Dokumente im Posteingang, jede
  Nachricht nur einmal (eine neue Stufe wie „überfällig“ ist eine neue
  Nachricht), höchstens fünf auf einmal, in der Sprache der Installation. Ohne
  eigenen Zeitplan: geprüft wird einmal am Tag ab der eingestellten Uhrzeit, nach
  der Antwort der ersten Anfrage danach.
- **Drei Wege:** in der App für Home Assistant über den Supervisor ohne
  Einrichtung, sonst per Webhook (mit fertiger Automation) oder mit Adresse und
  Token. Einstellungen → Integrationen: Ereignisse, Uhrzeit, „Testnachricht
  senden“, letzter Versand. Webhook-ID und Token bleiben auf dem Server, nicht in
  den Einstellungen und nicht im Backup.
- **Sensor „Zu tun“:** `GET /api/todo` mit Anzahl, Überfälligem, nächstem Punkt
  und bis zu 50 Punkten, mit Vorlage; jede neue Art von Punkt zählt mit.
- **Überwachter Ordner** in der App für Home Assistant unter `/share` (über die
  Samba-Freigabe erreichbar), neue Umgebungsvariable `ET_INBOX_DIR` für einen
  eigenen Ort.
- **Versorgerpost per E-Mail** über die IMAP-Integration von Home Assistant
  beschrieben; eine HACS-Integration ist in Vorbereitung.

#### Vertrag aus der Rechnung

- Gilt am Zähler im Zeitraum einer Rechnung kein Vertrag, legt der Posteingang
  ihn an: Versorger, Vertragskonto, Beginn, **Preise je Abschnitt brutto** (Satz
  je Sparte gelesen, nie vermutet), Basis- und Bereitstellungspreis als
  Grundpreis, Energiesteuer und CO₂-Preis im Arbeitspreis, mit sichtbarer
  Aufschlüsselung; bei Wasser alle drei Sparten. Die Rechnung hängt im selben
  Durchgang am neuen Vertrag und wird gebucht; ohne den Vertrag ist das Buchen
  gesperrt. Ein Vertrag desselben Versorgers, der früher endet, bekommt einen
  Folgevertrag als Angebot.
- **Abschläge alle zwei oder drei Monate oder zu festen Terminen** für jede
  Verbrauchsart: Rhythmus und Termine aus der Rechnung, im Vertragsformular als
  „Rhythmus“. Saldo nach Kalender, Abschlagsvorschlag, Prognose, Saldo-Verlauf,
  Abrechnungsjahr, „Rechnung prüfen“ und die Kernaussage zählen je Termin.
  Monatlich bleibt alles wie bisher.
- **Schmutzwasser** mit eigenem Grundpreis.
- **Belegprüfung:** gesperrte Ziffern („3 1 5,5 9 €“) als eine Zahl; ein
  Ablesecode gilt für seinen Stand; ein Stand aus einem Dokument, der nicht
  zwischen die eigenen passt, ist nicht vorbelegt und nennt den Nachbarn; ein
  gemeldeter Stand, den der Versorger aufs Zeitraumende datiert, ist „schon
  vorhanden“, und „Rechnung prüfen“ rechnet bis zum Ablesetag. Die Cloud
  wiederholt eine abgeschnittene Antwort auch beim PDF.

#### Heizgrenze dort, wo sie wirkt ([#38])

- **„Heizgrenze anpassen“ unter „Zu tun“**, wenn das Heizmodell mit einer anderen
  Grenze deutlich besser passt: vorher und nachher, die Wirkung auf erwarteten
  Saldo und Abschlag, „Übernehmen (nur dieser Zähler)“ mit Rückgängig und „Nicht
  jetzt“ bis zum nächsten gemessenen Monat. Derselbe Hinweis an Saldo-Karte,
  Prognose und Werkstatt, wenn deren Schätzung wegen schlechter Passung unsicher
  ist. In jeder Stufe; Home Assistant zählt den Eintrag mit.
- **Heizgrenze im Zählerformular**, auch für Heizöl, Pellets und Zählergruppen.
- **Sommer-Referenz** der Grundlast-Prüfung unabhängig von der geprüften Grenze
  (angekündigt als 3.7.1); der Vorschlag darf den Sommer nicht überschätzen;
  `/forecast` nimmt `?hdd_base=` wie `/consumption`.
- **Wiederkehrende Monate** (etwa jeder April unter der Erwartung) als eine Zeile
  in der Analyse.

#### Zwischenablesung prüfen

- Ein falscher Stand zwischen zwei richtigen verschiebt Verbrauch still von
  einem Monat in den nächsten. Die App findet solche Stände, auch mehrere
  hintereinander mit demselben Fehler, und fragt unter „Zu tun“: „Ablesung vom …
  prüfen“, mit gemessen gegen erwartet und der Vermutung. „Stand ist richtig“,
  „Nur für die Abrechnung“ oder „Korrigieren“, alle mit Rückgängig. Passt der
  Verbrauch davor und danach gar nicht zusammen, fragt sie auch ohne gemeinsamen
  Versatz. Wiederkehrende Jahreszeiten gelten nicht als Fehler.
- **Nur für die Abrechnung:** Rechnung prüfen, Abrechnungsjahr, Kosten und Saldo
  rechnen mit dem Stand, Monatswerte, Heizmodell und Prognose überspringen ihn;
  der Verbrauch dazwischen wird nach dem Wetter verteilt.
- **Doppelt eingetragene Stände** mit „Eine löschen“, und der **Hinweis auf die
  Analyse-Zäsur**, wenn der Verbrauch ein Jahr und länger auf einem anderen
  Niveau lag („Zäsur hier setzen“ oder „Nicht jetzt“).
- In der Liste der Ablesungen die Marken AUFFÄLLIG, DOPPELT, GEPRÜFT und NUR
  ABRECHNUNG. Keine Zahl ändert sich, solange niemand einen Stand markiert.

#### Auswertungen, die sagen, wie sicher sie sind

- **Energiefluss** mit „≈“ an geschätzten Mengen, dem erfassten Zeitraum und
  widersprüchlichen Monaten; PV-Tabelle mit „!“ und „*“.
- Monatswerte verteilt auch nach Tagen, Schätzungen in der Zahl der Ablesungen
  genannt („8 Ablesungen und 1 Schätzung“), je Zähler sein letztes
  Ablesedatum, „Kündigung bestätigt?“ statt „Kündigung eilt“ bei eingetragenem
  Wechsel, „Kündigungsfrist nicht eingetragen“ statt „Jederzeit kündbar“, „rund“
  ohne Cent, Jahre im Jahresbericht ab der ersten Ablesung.

#### Haushalt aus Dokumenten auf einem bestehenden Haushalt

- Der Entwurf übernimmt den einen aktiven Zähler einer Art und trägt Nummer und
  Marktlokation nach, erkennt Verträge im Bestand auch ohne Nummer und belegt den
  Bestand nie vor (angekündigt als 3.7.1).
- Derselbe Vertrag wird erkannt, auch wenn eine spätere Tarifbestätigung zuerst
  abgelegt ist oder der Beginn erst über die erste Rechnung feststeht.
  Bestätigung der Marke und Lieferbeginn-Brief des Stadtwerks wenige Tage
  auseinander sind ein Vertrag. Bei gleichem Beginn und anderem Versorgernamen
  fragt der Entwurf „derselbe Versorger?“.
- **Auslesen hinter einem Webserver mit kurzer Zeitgrenze:** Nach einem `504`
  wartet die Oberfläche auf das gespeicherte Ergebnis, statt einen Fehler zu
  zeigen (angekündigt als 3.7.1).

#### Personen und Oberfläche

- **Personen im Haushalt ohne Anmeldung:** Unter Einstellungen → Haushalt &
  Gebäude legst du Personen an, benennst sie um und löschst sie, in jeder Stufe.
  Sie stehen unter „Zuständig“ zur Wahl; ein späterer Zugang mit demselben Namen
  übernimmt sie.
- **Ersteinrichtung mit Zeichnungen** zu jedem Schritt und jedem
  Beispielhaushalt, ebenso die leere Übersicht; eine gemeinsame Grundlage für
  Zeichnungen und Schaltbilder, hell wie dunkel.
- **Umgebungsname als Abzeichen** neben dem Logo (Einstellungen → Allgemein),
  etwa „TEST“ für eine Test-Installation (angekündigt als 3.7.1).

#### API und Daten (additiv)

- **Routen** (186 → 195): `GET /api/todo`, `GET`/`PATCH /api/homeassistant/notify`,
  `POST /api/homeassistant/notify/test`, `POST /api/metering-concept/preview`,
  `POST /api/metering-concept`, `GET …/meters/{id}/heat-limit`,
  `GET …/meter-groups/{id}/heat-limit`, `GET …/meters/{id}/reading-checks`;
  `POST /api/users` mit `has_account: false`.
- **Daten:** am Zähler `obis`, an Tanks und Zählergruppen `hdd_base_temp`, an
  Ablesungen `is_verified` und `is_billing_only`, im Abschlagsplan
  `every_months` und `due_dates`, bei Wasser `schmutzwasser.base_prices`, an
  Rechnungen `end_reading_on`; Einstellungen `ha_notify_*` und `env_name`;
  Umgebungsvariable `ET_INBOX_DIR`. Kein neuer Topf im Backup.
- **Antworten:** `rest_of`, `billed_kwh`, `bridged`, `measured_day_share`,
  `advance_measured_eur`, `cost_measured`, `advance_dates`, `settle_on`,
  `billing_period`, `advance_ongoing`, `suggestion_withheld`,
  `successor_switch`, `blend_effective`, `current_advance_every_months`,
  `next_advance_dates`, `utility_label` in `/api/summary`, Agenda-Arten
  `heat_limit`, `reading_check`, `reading_duplicate`, `level_shift`; die
  Auslesung im Posteingang mit `schema_version` 5.

### Changed

- **Empfehlung „statistische Anomalie“:** kommt nur noch, wenn derselbe Monat
  eines Vorjahres gemessen ist (ein Heizmonat gegen den Sommer ist keine
  Anomalie), je Zählergruppe einmal und mit dem Zählernamen, wenn die Art
  mehrere Zähler hat. Bei neuen Zählern erscheint sie dadurch erst nach einem
  Jahr.
- **Oberfläche:** kein waagrechtes Scrollen mehr unter Zugriff und in der
  Kopfzeile am iPhone, alle Knöpfe bei Touch 44 px, Fußleiste der Assistenten
  mittig, einheitliche Leerzustände und Kartentitel; „Wohin geht mein Geld?“
  zeigt seine Balken auch ohne Bewegung, die Spanne der Saldo-Karte steht am
  Telefon in Textgröße.
- **Handbuch:** Anwendungsfall H (Kaskade), die Rest-Abrechnung in der
  Meter-Topologie, „Ablesung prüfen“ in Grundlagen und „Hinweise erledigen“,
  Benachrichtigungen in der Anleitung zu Home Assistant, Vertrag aus der
  Rechnung im Posteingang, neue und erneuerte Bilder in beiden Sprachen, die
  Grenzen jeder neuen Rechnung offen genannt.

### Fixed

- **Subzähler** ([#40]): Seit v3.1.0 versprach die Doku, der Vertrag des
  Haushaltszählers rechne nur den Rest, wenn die Wärmepumpe einen eigenen
  Vertrag hinter ihm hat. Gerechnet hat die App das nie; jetzt tut sie es, und
  ein Test hält das Beispiel der Doku fest.
- **Saldo-Karte und Werkstatt** nannten ohne erfasste Rechnung verschiedene
  Salden und Abrechnungstage; Datumsangaben lagen einen Tag hinter dem Zeitraum.
- **Kurz vor der Abrechnung** schlug die Karte einen Nachholbetrag vor, der den
  Fehlbetrag auf ein, zwei Abschläge legte (im Testhaushalt 208 € statt 75 €).
- **Energiefluss und Jahresbericht** kappten die gemessene Einspeisung und
  verglichen Teiljahre (Bekannte Grenzen von 3.7.0).
- **Prognose:** Monate ohne Vorgeschichte bekamen mit dem Knickmodell alle
  dasselbe Niveau (Mai = Juli), Sommermonate unter dem Knick 80 % davon; die
  Anzeige nannte 80 % Anteil der Heizkurve, obwohl jeder Monat Saisonprofil
  rechnete.
- **Zählergruppe:** Ihre Erwartung kam vom ersten Mitglied statt aus dem
  Heizmodell der Summe; Gütesperre, Abweichungen und Vorschlag einer Gruppe
  stimmten nicht.
- **Haushalt aus Dokumenten:** Derselbe Vertrag stand als neuer Vertrag mit
  Überschneidung da, wenn eine spätere Tarifbestätigung zuerst abgelegt war; eine
  Rechnung ohne ihren Vertrag buchte ihr Ergebnis auf den Vertrag, der damals
  lief.
- **Wasser:** Die Saldo-Karte nannte „(0 kWh)“ statt der m³.
- **Grundlast-Prüfung** nicht monoton in der Heizgrenze (Nachmessung zu [#38]).
- **Stand aus einem Dokument:** Ein Stand, der nicht zwischen die eigenen Stände
  passt, wird nicht mehr vorbelegt, der Hinweis nennt den Nachbarstand. Einen
  selbst gemeldeten Stand, den der Versorger auf das Ende des Zeitraums datiert,
  erkennt der Posteingang als vorhanden; „Rechnung prüfen“ rechnet dann bis zum
  Ablesetag. Ein gerundeter Stand der Rechnung gilt nicht als Widerspruch.
- **Abschlag im Rhythmus:** Saldo-Karte, Werkstatt und Bericht verglichen den
  Vorschlag mit dem Monatsbetrag statt mit der Rate. Bei Abschlägen alle zwei
  Monate hätte der Vorschlag weniger als die Hälfte ergeben.
- **Vertrag aus der Rechnung:** Die laut Rechnung schon gezahlten Abschläge kamen
  nicht in die App, Abrechnungsjahr und Bericht zeigten deshalb eine viel zu hohe
  Nachzahlung. Der Vorschlag legt sie jetzt als Planzeile an.
- **Eine Unsicherheit überall:** Übersicht, Werkstatt und Jahresbericht nennen
  dieselbe Spanne wie die Saldo-Karte; die Ampel sagt bei unsicherer Schätzung
  „Schätzung unsicher“. Nach Übernahme einer Heizgrenze zeigt die Karte „≈“ mit
  der Breite je nach Wetter statt eines Cent-Betrags.
- **Saldo-Karte mit schlecht passendem Heizmodell** rechnet wie die Prognose mit
  verlässlichen Werten; Sommermonate bekamen dort nur den Grundpreis.
- **Ablesung prüfen:** Nach „Nur für die Abrechnung“ entstanden neue Befunde aus
  dem überbrückten Zustand; doppelt eingetragene Stände tragen die Entscheidung
  jetzt gemeinsam.
- **Jahresbericht:** Teiljahre wurden wie ganze Jahre verglichen (CO₂, Liter je
  Person und Tag, kWh je m²), die Kostenzerlegung ging nicht auf, und „Abschlag
  anpassen“ stand vorn bei einem Vertrag, der bald endet.
- **Lieferantenwechsel:** Die Abrechnungsperiode endet am Vertragsende statt am
  alten Stichtag, ohne Stummelperioden.
- **Rest-Abrechnung sichtbar:** Kachel und Monatstabelle zeigen die abgerechnete
  Menge. Der Assistent nennt, ab wann der Hausvertrag nur noch den Rest rechnet,
  und fragt nach dem Einbaudatum.
- **Heizgrenze-Hinweis** nennt den letzten Tag des Zeitraums und eine Spanne vom
  kleineren zum größeren Betrag; Einsteiger sehen einen kurzen Satz ohne
  Fachwörter.
- Dazu Texte aus dem Skeptiker-Lauf: Grund der Zäsur je Verbrauchsart, Satz zur
  Wallbox nur mit Wallbox, angenommene Wohnfläche und Personenzahl werden
  genannt, Wasser-Sparten zeigen ihre Kosten, „Kein Vertrag“ statt „0,00 €“.
- **Jahresbericht, Ampel:** Sie nahm den Saldo eines eingetragenen Folgevertrags
  und meldete „Abschläge passen“, während der laufende Vertrag deutlich mehr
  erwartete; jetzt zählen nur laufende Verträge, und ein großes Guthaben heißt
  „Abschläge höher als nötig“. Spannen stehen auch im Bericht vom kleineren zum
  größeren Betrag.
- **Arbeitspreis im Mittel** zählte Monate ohne Vertrag mit und lag zu niedrig.
- **Abschlagsplan aus der Rechnung:** Bis zum ersten neuen Termin steht ein
  Hinweis, dass kein Abschlag eingetragen ist, statt stiller 0 €. Ein
  abgeschnittener Stand der Rechnung gilt nicht als Widerspruch.
- Kleinere Punkte: Einsteiger sehen auch an der Saldo-Karte den kurzen Satz zur
  Heizgrenze, die Übersicht zeigt nach „Übernehmen“ sofort die neuen Werte, die
  Effizienz-Kachel nennt die Zeile ohne Klasse, und unter der Monatstabelle
  erklärt ein Satz, warum Monatswerte und abgerechnete Menge auseinanderliegen.
- **Gruppenvertrag an den Mitgliedern** (seit v3.1.0): „Kosten & Verträge“
  zeigte an den Zählern einer Gruppe „Kein laufender Vertrag“ mit „Vertrag
  anlegen“, und „Bekomme ich Geld zurück?“ kannte den Gruppenvertrag nicht. Jetzt
  stehen die Mitglieder in einer Zeile mit dem Gruppenvertrag, sein Saldo zählt
  einmal; `/api/summary` liefert je Mitglied `group_contract`.

### Bekannte Grenzen

- Innerhalb eines Ablesungsabstands verteilt die App gleichmäßig je Tag, nicht
  nach dem Wetter (nur über einen Stand „nur für die Abrechnung“ hinweg nach dem
  Wetter).
- Die Wege über den Supervisor und den Ordner `/share` der App für Home
  Assistant sowie der E-Mail-Weg über IMAP sind gegen ein nachgebautes Home
  Assistant geprüft, noch nicht in einem laufenden; die HACS-Integration ist
  nicht veröffentlicht.
- MiSpeL (Speicher mit Netz- und Solarstrom) steht nur als Hinweis in der Doku
  und wird noch nicht gerechnet.
- Die Prüfung der Zwischenablesungen ist bewusst vorsichtig und übersieht kleine
  Versätze; bei schlecht passendem Heizmodell meldet sie erst große.
- Rechnungen eines Stadtwerks ohne gemeinsame Nummer oder gemeinsames Wort mit
  der Bestätigung der Marke bilden im Entwurf weiter einen eigenen Vertrag (als
  Frage, nicht vorbelegt).

### Migration

Keine. Schema bleibt 1.8.0; neue Felder sind optional, kein neuer Topf im
Backup. Webhook-ID und Token der Benachrichtigungen liegen in einer eigenen Datei
und bleiben bewusst draußen. Benachrichtigungen sind aus, bis ein Verwalter sie
einschaltet.

### Tests

- **Messkonzepte:** `SubmeterRestBillingTest`, `SubmeterRestConsumersTest`,
  `SubmeterRestProjectionTest`, `SubmeterRestDocsTest`, `CascadeMeteringTest`,
  `InboxRegisterTest`, `MeteringConceptServiceTest`, Node-Suite
  `metering-concepts.test`.
- **Home Assistant:** `HomeAssistantNotifyTest` und `HomeAssistantEndpointTest`
  gegen ein nachgebautes Home Assistant über HTTP, `InboxFolderTest`.
- **Vertrag aus der Rechnung:** `WaterBillContractTest` (Ende-zu-Ende mit
  Handrechnung), `AdvanceRhythmTest`, `InvoicePricesTest`,
  `HouseholdDraftAdvanceRhythmTest`, `WaterContractDocsTest`, `RhythmPaidSumTest`.
- **Auswertung:** `OneProjectionTest`, `SolarFlowHonestyTest`, `ForecastLevelTest`,
  `EvaluationDetailsTest`, `BillingWindowTest`.
- **Heizgrenze:** `HeatLimitFollowUpTest`, `ForecastMissingMonthTest`,
  `ForecastFlatRegressionTest`.
- **Ablesung prüfen:** `ReadingCheckTest`, `ReadingCheckDocsTest`.
- **Entwurf, Personen, Oberfläche:** `HouseholdDraftExistingContractsTest`,
  `PersonWithoutAccountTest`, Node-Suite `illustrations.test`.
- **Doku:** `DocumentedThresholdsTest` bindet die Zahlen der neuen Anleitungen an
  die Konstanten.
- 1761 Testmethoden (+284). Jede neue Regel hat eine Gegenprobe, die sie
  bricht: 599 in 9 Paketen, alle rot.

### Lessons Learned

- **Eine Zusage ohne Test ist drei Releases lang falsch geblieben.** Die
  Rest-Abrechnung am Elternzähler stand seit v3.1.0 in der Doku, gerechnet hat
  sie die App nie. Seitdem prüfen Tests die Beispiele der Doku, indem sie
  dieselben Zahlen mit der App rechnen.
- **Eine Projektion statt zweier.** Saldo-Karte und Werkstatt rechneten
  dieselbe Größe über verschiedene Zeiträume und widersprachen sich sichtbar.
  Jetzt liest jede Ansicht dieselben Felder des Vertragsstatus.
- **Vorsicht ist eine Entscheidung.** Die Prüfung der Zwischenablesungen meldet
  an keinem Beispielhaushalt etwas und übersieht dafür kleine Fehler. Gemessen
  wurde das an erfundenen Haushalten mit eingebauten Fehlern, nicht am eigenen
  Modell allein.

[#36]: https://github.com/Bingerminger/energietracker/issues/36
[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#40]: https://github.com/Bingerminger/energietracker/issues/40

---

**Vermarktungssatz:** Wärmepumpe mit eigenem Tarif, eine Jahresrechnung im
Posteingang oder eine Frist, die bald abläuft: Der Energietracker rechnet jeden
Vertrag nur für das, was er wirklich misst, legt den Vertrag aus der Rechnung an
und meldet sich selbst in Home Assistant.

---

## [3.7.0] — 2026-10-22 — Post vom Versorger. Automatisches Einlesen und Verwalten von Dokumenten

MINOR-Release ohne Schemaschritt (bleibt 1.8.0): ein **Posteingang für
Versorgerpost**. PDF ablegen, auslesen lassen — von einer KI im eigenen
Heimnetz oder, experimentell und nur mit Opt-in, von einem Cloud-Dienst —,
jede Angabe an ihrer Belegstelle prüfen und mit einem Klick in Verträge,
Zähler, Rechnungen und Ablesungen übernehmen. Aus einem Stapel Briefe entsteht
der ganze Haushalt; im laufenden Betrieb sagt jeder Brief, was er bedeutet und
was jetzt zu tun ist, die Post kommt auch per Kurzbefehl, Ordner oder E-Mail,
und jeder Vertrag und Zähler hat eine Akte. Dazu: Monatswerte sagen, ob sie
gemessen oder zwischen zwei Ablesungen verteilt sind (GitHub [#37], [#39]),
eine Gütesperre für das Heizmodell mit Vorschlag für die Heizgrenze ([#38]),
ein Abschlagsvorschlag, der seine Unsicherheit nennt, Stufen nach dem
Haushalt, Zuständige an Zählern und Verträgen, die Nachbesserungen zu [#33]
und [#35] und Dialoge für Tastatur und Bildschirmleser. API, CSV-Format 1,
Backup-Format 3.0 und Docker-Umgebung wachsen nur additiv.

### ⚠️ Für bestehende Installationen

- **Kosten ohne Bonus** ([#33]): Die Kachel „Kosten“ zeigt die Kosten ohne
  Bonus, der Bonus steht als eigene Zeile darunter; nur der Saldo rechnet ihn
  ein. Die API (`cost`) bleibt, wie sie war.
- **Wasser mit Abschlägen:** Wasserverträge mit Abschlagsplan haben jetzt einen
  Saldo nach Kalender wie Gas und Strom. Saldo und erwarteter Endsaldo können
  sich gegenüber 3.6.0 ändern.
- **Verteilte Monate** ([#37], [#39]): Monate aus einem Ablesungsabstand über
  45 Tage zählen nicht mehr wie gemessen. Bei Zählern mit wenigen Ablesungen
  können sich Erwartung, bereinigter Verbrauch, Abweichungen, Empfehlungen,
  Prognose und die Saldo-Schätzung bis heute ändern; Monatswerte, Kosten,
  Abschläge und der Saldo bis zur letzten Ablesung bleiben gleich. Empfehlungen
  kommen nur noch aus den letzten 24 Monaten.
- **Prognose im Sommer:** Im Sommer gilt der gemessene Saisonwert statt der
  Heizkurve. Prognose, Menge fürs Vergleichsportal und die Prognose im
  Jahresbericht können sich ändern (Fehler behoben, siehe „Fixed“).
- **Abschlag mit Spanne:** Ist die Schätzung unsicher, nennt die Saldo-Karte
  statt eines Abschlags eine Spanne mit Grund, und `suggested_advance` ist
  `null` — auch im Sensor für Home Assistant.
- **Abgelöste Verträge:** Beginnt ein Folgevertrag, während der alte noch
  läuft, zählt der alte Abschläge, Grundpreis und Saldo nur bis zum Tag davor.
  Sein Saldo kann sich deutlich ändern.
- **Buchung ohne Ausweichen:** „Als Sonderzahlung buchen“ nimmt nicht mehr den
  jüngsten Vertrag, wenn keiner am Periodenende gilt, sondern den Vertrag des
  Zeitraums oder lehnt ab (Fehler behoben, siehe „Fixed“).
- **„Rechnung prüfen“** kennt das Urteil „keine Preise“ und nimmt eine
  Ablesung am letzten Tag als Grenzstand statt als Schätzung; gerechnet wird
  wie bisher, das Urteil lautet seltener „prüfen“.
- **Kurze Reste** ([#33]): Ein Rest unter 14 Tagen zwischen Stichtag und
  Lieferantenwechsel geht in die Nachbarperiode auf. Grenzen und Namen der
  Abrechnungsperioden können sich verschieben, die Summen bleiben gleich.
- **Stufen:** Elf Teile von Seiten liegen eine Stufe tiefer, weil sie zum
  Haushalt gehören und nicht zum Fachwissen; Einsteiger und Erfahrene sehen
  dadurch mehr.
- **Dialoge** öffnen mit dem Fokus im ersten Feld statt auf „×“; Rückfragen
  stehen auf „Abbrechen“.
- **Klimanormal:** Damit es Heizgrenzen ab 6 °C abdeckt, holt die App ein
  gespeichertes Klimanormal beim nächsten Wetterabgleich einmal neu bei
  Open-Meteo — dieselbe Abfrage wie beim ersten Start.
- **Ordner `posteingang/`:** Startet ein Verwalter die App (ohne Anmeldung
  also jeder), legt sie im Datenverzeichnis den überwachten Ordner an. Gelöscht
  wird darin nichts.
- **Keine neue Verbindung nach außen ohne Zutun:** Lokal liest der Dienst, der
  für die Texterkennung eingetragen ist; der Cloud-Weg bleibt aus, bis ein
  Verwalter ihn einschaltet.

### Added

#### Haushalt aus Dokumenten

- **Ein Entwurf über alle Dokumente:** Versorgerpost ablegen und auslesen
  lassen — statt einer Liste je Dokument entsteht ein Entwurf des ganzen
  Haushalts: Zähler, Verträge mit Preiskette und Abschlägen, Ablesungen,
  Rechnungen mit Buchung, Gas-Umrechnung und Termine. Geprüft wird nur, was
  zweifelhaft ist; ein Klick übernimmt den Rest über dieselben Dienste und
  Prüfungen wie die Handeingabe, vorher legt die App eine Sicherung an. Der
  Entwurf wächst mit jedem ausgelesenen Dokument, ein zweites Übernehmen ändert
  nichts.
- **Zähler und Lieferverhältnisse:** Zähler entstehen aus Zählernummer und
  Marktlokation; eine neue Nummer an derselben Messstelle wird ein Zählertausch,
  der leere Standardzähler wird übernommen, und ein Zähler, an dem nichts
  hängt, entsteht nicht. Dokumente gehören über Vertrags- oder Kundennummer
  zusammen oder über denselben Versorger in anderer Schreibweise (Rechtsform,
  „Stadtwerke“, Marke eines Versorgers).
- **Verträge aus allen Briefen:** Beginn aus Vertragsbestätigung,
  Lieferbeginn-Brief oder erster Rechnung, Ende aus Kündigung, Schlussrechnung
  oder dem Tag vor dem Folgevertrag; der Abschlag ist kein Pflichtfeld, sondern
  ein offener Punkt. Preise aus Bestätigung und Preisänderung bilden die Kette,
  ein Rechnungspreis bestätigt sie (brutto gegen brutto) oder fällt als Befund
  auf. Eine Rechnungskorrektur ersetzt die frühere Fassung.
- **Abgleich über die Dokumente hinweg:** Endstand gleich Anfangsstand wird
  eine Ablesung, Lücken und Überschneidungen zwischen Verträgen fallen auf,
  inhaltsgleiche Dokumente zählen einmal. „Fehlt noch“ nennt, was die Post
  nicht hergibt — etwa Preise für einen Abschnitt oder den Endstand des alten
  Zählers —, mit Sprung zum Feld.
- **Einrichtungsassistent:** Am Ende drei Wege — aus Dokumenten (empfohlen, mit
  den Dokumenten, die für deinen Haushalt helfen), von Hand anlegen oder mit
  Beispieldaten ansehen. „Auslesen einrichten“ öffnet die Karte „Auslesen“ als
  Dialog, im Assistenten wie im Posteingang.

#### Post im laufenden Betrieb

- **Posteingang** für alle Stufen, in der Navigation und als „Versorgerpost
  ablegen“ im Erfassen-Blatt: PDF auswählen oder hineinziehen, am iPad aus der
  Dateien-App. Dieselbe Datei erkennt die App an der Prüfsumme, dasselbe
  Schreiben in einer anderen Datei nach dem Auslesen am Inhalt („Wohl dasselbe
  Dokument wie …“). Ohne KI bleibt er ein Ablageort; „Von Hand erfassen“ öffnet
  das passende Formular, das Dokument steht daneben.
- **Vorschau neben dem Dokument:** Zuordnung zu Verbrauchsart, Zähler und
  Vertrag vorbelegt und änderbar, Abgleich mit dem Bestand (neu, schon
  vorhanden, Widerspruch, Überschneidung). Übernommen wird nur das Angehakte,
  über dieselben Prüfungen wie bei der Handeingabe: Ablesungen, Rechnung und
  Sonderzahlung, neuer Abschlag, neuer Vertrag mit Preisen, Bonus, Fristen und
  Nummern, Preisänderung mit Termin fürs Sonderkündigungsrecht, Kündigung,
  Lieferbeginn, Zählertausch, Zustandszahl und Brennwert für die Gas-Umrechnung
  ([#35]). Danach hängt das Dokument als Beleg am Datensatz, der Verlauf sagt
  „Aus Dokument übernommen“, ein zweites Übernehmen ändert nichts.
- **Was heißt das für dich?** Je Dokument ein Satz, eine Zahl, ein Knopf. Bei
  einer Preisänderung die Mehrkosten im Jahr aus der eigenen Prognose und der
  Weg zum Tarifvergleich, wenn ein Angebot spart; eine Rechnung prüft die App
  beim Übernehmen gleich mit („passt“ oder „liegt … über deiner Rechnung“, mit
  Grund); ein neuer Abschlag steht gegen den, mit dem die Abrechnung bei null
  endet; eine Kündigung ohne Anschlussvertrag bekommt einen Termin davor; eine
  Zählerstandsanforderung landet als Termin bei der zuständigen Person und
  führt direkt zur Erfassung; ein Zählerwechsel öffnet den Zählertausch
  vorbelegt; eine Mahnung bekommt einen Termin.
- **Viele auf einmal:** „Alle auslesen“ arbeitet die Dokumente nacheinander ab,
  fortsetzbar und abbrechbar; danach zeigt die Prüfliste nur die markierten
  Felder.
- **Post ohne Browser:** Kurzbefehl „Teilen → Energietracker“ für iPhone und
  iPad mit einem API-Schlüssel, der nur ablegen darf (neuer Bereich „nur
  Posteingang“); überwachter Ordner `posteingang/` im Datenverzeichnis
  (NAS-Freigabe, Docker-Volume) — nur PDF nach Inhalt, keine symbolischen
  Links, Dateien wandern nach `übernommen/` oder `fehler/`, gelöscht wird nie;
  E-Mail-Anhänge über die IMAP-Integration von Home Assistant (Anleitung). In
  der Home-Assistant-App ist der Ordner nicht erreichbar, dort gehen Kurzbefehl
  und E-Mail.
- **Akte je Vertrag und Zähler:** alle Dokumente an einer Stelle — übernommene
  Post, Rechnungen mit PDF, Belege, Fotos der Ablesungen —, mit Kernaussage,
  Filter und Suche. Vertragskarte und Rechnung nennen ihre Belege beim
  Dateinamen.
- **Termine „Zählerstand melden“** führen direkt in die Erfassung des Zählers.

#### Auslesen lokal oder in der Cloud (experimentell)

- **Lokal als Standard:** Es liest eine KI im eigenen Heimnetz, der Dienst der
  Texterkennung (Ollama oder OpenAI-kompatibel), empfohlen `qwen3.8` mit rund
  18 GB Arbeitsspeicher. Erst die Art, dann die Felder dieser Art, jedes mit
  Wert, wörtlicher Belegstelle und Seite. Seiten mit AGB gehen nicht mit, bei
  Ollama passt die App das Kontextfenster an die Länge des Dokuments an und
  fragt einmal mit größerem Antwortbudget nach, wenn eine Antwort am Fenster
  abbricht (ebenso beim OpenAI-kompatiblen Dienst); das Ergebnis bleibt je Dokument, Modell und Schema zwischengespeichert. Es gilt
  die Heimnetz-Regel der Texterkennung, geprüft bei jedem Aufruf; die
  Textebene liest der Browser (PDF.js, mitgeliefert), gespeichert wird sie
  nicht.
- **Was gelesen wird:** Rechnung, Vertragsbestätigung, Preisänderung,
  Kündigung und Lieferbeginn; Zählerwechsel, Zählerstandsanforderung und
  Abschlagsänderung mit Prüfung jedes Felds; Mahnung, Widerruf und Sonstiges
  werden erkannt und abgelegt.
- **Eine Karte „Auslesen“** unter Einstellungen → Experte mit dem Umschalter
  Lokal | Cloud; die Wahl gilt für den ganzen Posteingang. „Lokal“ zeigt
  Adresse und Schnittstelle (dieselben wie für die Zählerfotos), Textmodell,
  Zeitlimit und „Verbindung prüfen“.
- **In der Cloud als Opt-in:** Claude (Anthropic) bekommt das PDF und liefert
  die Belegstelle als wörtliches Zitat samt Seite; OpenAI, Mistral, OpenRouter,
  Google Gemini oder eine eigene OpenAI-kompatible `https://`-Adresse bekommen
  den Text. Das Modell wählst du aus der Liste des Dienstes. Aus, bis ein
  Verwalter es einschaltet; vor jedem Auslesen nennt die App Dienst, Ziel und
  was hinausgeht, die Warteschlange fragt einmal je Lauf. Alle Cloud-Wege sind
  als experimentell gekennzeichnet, bis Rückmeldungen aus echtem Betrieb
  vorliegen.
- **Was hinausgeht und was nicht:** Jedes Dokument, das du in der Cloud
  auslesen lässt, verlässt das Heimnetz; der gewählte Dienst sieht den ganzen
  Inhalt und verarbeitet ihn nach seinen Bedingungen. Hinaus gehen nur das
  Dokument, die Leseanweisung und der Schlüssel zur Anmeldung — keine
  Zählerstände, Verträge, Einstellungen oder anderen Haushaltsdaten. Das sagen
  die Karte „Auslesen“ in der Ansicht „Cloud“ und ihr Zustand, der Posteingang
  und die Anleitung.
- **Schlüssel und Verbindung:** Der API-Schlüssel bleibt auf dem Server — nie
  im Browser, im Backup oder im Protokoll — und gehört zu seinem Dienst.
  Adressen im Heimnetz lehnt der Cloud-Weg ab; verbunden wird nur mit der
  geprüften Adresse, ohne Weiterleitung und ohne Proxy. Im Docker-Image wartet
  nginx beim Auslesen bis zu 660 s (Zeitlimit der Cloud bis 600 s), sonst
  weiter 310 s.

#### Treffsicherheit

- **Die Belegstelle prüft der Server:** Ein Feld ist zu prüfen, wenn sein Zitat
  fehlt oder nicht im Dokument steht oder der Wert nicht im eigenen Zitat.
  Deutsche Zahlen liest er deutsch („12.345“ ist zwölftausend). Zitate aus
  Tabellen gelten, wenn ihre Teile in Reihenfolge nah beieinanderstehen (dieselbe
  Zeile oder höchstens zwei darunter); Umlaute, die die Textebene als zwei Zeichen oder in
  Mac Roman liefert, stören nicht. Eine Marktlokations-ID muss ihre Form haben
  (11 Ziffern, Prüfziffer nach BDEW).
- **Marken nur bei echtem Zweifel:** Ein Feld, das im Dokument fehlt, markiert
  nur, wenn ein Vorschlag es braucht (Kernfelder je Vorschlag); „voraussichtlich“
  ist ein Hinweis; ein Preis, der zum Vertrag passt, ist „schon vorhanden“;
  Auswahlfelder stützen sich auf andere Angaben (Zählernummer am bekannten
  Zähler, Einheiten, Tarif). Unsicher gelesene Nebenangaben übernimmt die App
  nicht still.
- **Gegenrechnung der Rechnung:** Die gezahlten Abschläge zählt der Server
  selbst zusammen, und das Ergebnis muss Gesamtbetrag minus Abschläge sein.
  Geht die Rechnung nicht auf, sind alle beteiligten Beträge markiert, nicht nur
  das Ergebnis.
- **Nettopreise wie auf der Rechnung:** Weist die Rechnung netto mit
  Steuersatz aus, rechnet die App in brutto um und vergleicht brutto mit brutto;
  der Vertrag bekommt den Bruttopreis. Den Satz liest sie aus dem Zitat, aus
  derselben Textzeile, aus einer Steuerspalte („USt %“) oder aus der einen
  Umsatzsteuerzeile — gelesen, nie vermutet, und nur aus Belegstellen, die im
  Dokument stehen; bei zwei Sätzen rechnet sie nicht um. Gleicher Nettopreis mit anderem Steuersatz ist eine neue Preiszeile, kein
  Widerspruch.
- **Nie mehr an den falschen Vertrag:** Die Vorbelegung nach Datum gilt nur für
  Verträge desselben Versorgers, sonst bietet der Posteingang „Vertrag aus
  diesem Dokument anlegen“ an; der neue Abschlag einer Rechnung geht nur an
  einen Folgevertrag desselben Versorgers. Beginnt ein neuer Vertrag am selben
  Zähler, ist „bisheriger Vertrag endet am Vortag“ vorab angehakt, ebenso der
  Anfangsstand der Rechnung, wenn er zwischen die bekannten Stände passt.
- **Zählertausch auf der Jahresabrechnung:** Stehen zwei Zähler auf der
  Rechnung, schlägt der Posteingang den Tausch mit Endstand und Anfangsstand
  vor — vorab angehakt, wenn Nummern, Tag und Stände zusammenpassen. Mehrere
  Ablesezeiträume eines Zählers werden ein Eintrag, die Zwischenstände eigene
  Ablesungen; ein Endstand des neuen Zählers landet nie am alten Gerät.
- **Geschätzte Zählerstände** erkennt der Posteingang am Wort („geschätzt“,
  „hochgerechnet“, „rechnerisch ermittelt“), an einer Fußnote mit Erklärung oder
  an einem Ablesecode, den die Rechnung selbst erklärt („S = geschätzt“, auch in
  einer Codegruppe oder einer Spalte „Ableseart“); die Ablesung entsteht als geschätzt und zählt nicht
  als Messung.
- **Datum und Titel jedes Dokuments** werden mitgelesen; sie ordnen die Post
  zeitlich und zeigen eine Korrektur als solche.

#### Gemessen oder verteilt

- **Jeder Monatswert sagt, ob er gemessen ist** ([#37]): Liegen zwei Ablesungen
  weit auseinander, ist der Monatswert die gleichmäßige Verteilung eines
  längeren Zeitraums. Maßgeblich ist die Länge des Abstands (bis 45 Tage
  gemessen), nicht, ob im Monat abgelesen wurde; geschätzte Ablesungen messen
  nicht. Verbrauchsart und Analyse sagen es mit der Zahl der Ablesungen,
  Tabellen zeigen „≈“, Diagramme schraffierte Säulen.
- ⚠️ **Verteilte Monate lernen nichts:** Abweichungstabelle, Empfehlungen,
  Heizmodell und Heizkurve, Saisonprofil der Prognose, Trend gegen das Vorjahr,
  Saldo-Schätzung, „Wie im Vorjahr“ der Werkstatt und die Vorjahresvergleiche
  im Jahresbericht lassen sie aus. Bei wenigen Ablesungen rechnet das
  Heizmodell über die Abstände zwischen den Ablesungen. Empfehlungen kommen nur
  aus den letzten 24 Monaten; die Analyse zeigt weiter alle Abweichungen.
- **Jahresbericht:** Jahressummen vergleicht er weiter, wenn an beiden
  Jahreswechseln abgelesen wurde, auch mit verteilten Monaten dazwischen; sonst
  sagt eine Notiz, warum der Vergleich fehlt.
- **PV mit wenigen Ablesungen** ([#39]): Die Übersicht sagt, wie viele
  Monatswerte verteilt sind und aus wie vielen Ablesungen, dass Eigenverbrauch,
  Autarkiequote, Ersparnis und Amortisation für diese Monate Schätzungen sind,
  und markiert die Monate im Energiefluss.

#### Gütesperre und Heizgrenze-Vorschlag

- **Gütesperre** ([#38]): Passt das Heizmodell schlecht — Streuung über 15 %
  eines mittleren gemessenen Monats oder Grundlast weit neben den gemessenen
  Sommern —, sagt die Abweichungstabelle das, statt leer zu bleiben, nennt die
  Grenze, unter der sie nichts erkennt, und führt zur Heizgrenze.
- **Heizgrenze-Vorschlag je Zähler** ([#38]): Die Analyse rechnet die
  gemessenen Monate eines Zählers mit Heizgrenzen von 6 bis 18 °C durch und
  schlägt eine deutlich besser passende vor. Übernommen wird sie nur per Klick
  (ab Erfahren) und nur für diesen Zähler, zurücknehmbar; die Einstellung
  bleibt der Standard der übrigen.
- **Klimanormal ab 6 °C** für niedrige Heizgrenzen; außerhalb des Rasters sagt
  die Prognose es, statt still an der Grenze zu rechnen.
- **Jahresband und Heizanteil nur bei passendem Heizmodell**, sonst sagt die
  Prognose, warum sie ohne Band rechnet. Ungültige Heizkurven nennen den Grund
  (zu wenige Punkte, passt nicht, nicht berechenbar), und jeder bereinigte
  Monat sagt, worauf er beruht.

#### Stufen

- **Stufen überdacht:** Die Stufe folgt drei Sätzen — Einsteiger wollen wissen,
  was sie verbrauchen, was es kostet und ob der Abschlag reicht; Erfahrene
  vergleichen und prüfen; Experten sehen alles und binden an. Wer PV, Speicher,
  Wärmepumpe oder Wallbox hat, sieht die Seiten dazu in jeder Stufe.
- **Für alle:** Kündigungsfrist im Vertrag; bei Fernwärme Leistungspreis,
  Messpreis und Anschlussleistung. **Ab Erfahren** (bis 3.6.0 Experte):
  Schaubilder auf der Übersicht, Jahresarbeitszahl, Speicher und Amortisation
  der PV, Ladestrom-Nachweis, E-Auto und JAZ in der Werkstatt, „CO₂-Kosten
  teilen“, PV-Anlage und Stromzähler der Wärmepumpe im Zählerdialog,
  Einstellung Photovoltaik.
- **Vorschlag aus dem Haushalt:** PV, Speicher, Wärmepumpe oder Wallbox
  schlagen Einsteigern „Erfahren“ vor, Viertelstundenwerte Erfahrenen
  „Experte“ — je Anlass höchstens einmal.
- **„Was kann ich auf welcher Stufe?“** im Handbuch: jede Funktion mit ihrer
  Stufe, nach Aufgaben geordnet, mit drei Haushalten zum Wählen; verlinkt aus
  Einstellungen und Assistent, von einem Test gegen den Code geprüft.

#### Nachzüge aus 3.6.0

- **Flexibilität mit eigenen Werten:** Wärmepumpenanteil, Wasch- und
  Spülgänge und die Steckzeit des Autos ohne evcc lassen sich unter
  Einstellungen → Verbrauchsarten einstellen (ab Erfahren); Seite und Bericht
  sagen dann „eigener Wert“ statt „Beispielwert“. Steckzeiten aus evcc gehen
  vor.
- **§ 14a Modul 3 ohne USt:** Netzentgelte lassen sich netto eintragen
  („Beträge ohne USt“); die App rechnet sie mit ihrem Umsatzsteuersatz auf
  brutto.
- ⚠️ **Wasser mit Abschlägen** ([#34]): Wasserverträge mit Abschlagsplan haben
  einen Saldo nach Kalender wie Gas und Strom, mit Abschlagsvorschlag und
  Saldo-Verlauf; der Arbeitspreis ist Trink- plus Schmutzwasser. Der
  Jahresbericht zeigt Saldo und Abschlags-Rat. Ohne Abschläge bleibt alles wie
  bisher.

#### Abrechnungsjahr und Gutschriften

- ⚠️ **Kosten ohne Bonus** ([#33]): Die Kachel „Kosten“ (Verbrauchsart im
  Kalender- und Abrechnungsjahr, Übersicht, Jahresbericht) zeigt die Kosten
  ohne Bonus; der Bonus steht als eigene Zeile darunter. Der Saldo rechnet ihn
  ein wie die Rechnung, der Ø je Monat nicht — eine einmalige Gutschrift ist
  kein Monatspreis. Die API (`cost`) bleibt nach Abzug, neu ist `bonus_items`;
  die CSV der Abrechnungsjahre bekommt am Ende „Bonus“ und „Kosten ohne Bonus“.
- **Stichtag eindeutig** ([#33]): Einstellungen, Handbuch und API sagen, dass
  der Stichtag der erste Tag der Abrechnungsperiode ist (01-09 heißt 1.9. bis
  31.8.). Ohne erfasste Rechnung schlägt die App ihn aus den Vertragsbeginnen
  vor.
- **Sonstige Gutschrift** ([#35]): neue Bonusart mit Notiz, etwa für eine
  Kulanzgutschrift; Art und Notiz stehen in Vertrag, Jahresbericht und
  Tarifvergleich.
- **Gas-Umrechnung im Vertrag** ([#35]): Das Vertragsformular zeigt bei Gas
  die heute geltende Umrechnung (Zustandszahl × Brennwert) mit Sprung zur
  Einstellung und sagt, warum sie am Netz hängt und nicht am Vertrag.

#### Zuständig an Zählern und Verträgen

- **Zuständig:** Im Zähler- und Vertragsformular wählst du eine Person aus dem
  Haushalt. Fristen landen dann bei ihr: Kündigungsfrist, Vertragsende,
  Preisgarantie und „Abrechnung erwartet“ beim Vertrag, Ablesung und Bestand
  beim Zähler.
- **Fristen erben die Zuständigkeit:** Ein Termin ohne eigene Zuständigkeit
  bekommt die des Vertrags, sonst die des Zählers. Der Chip sagt „über den
  Vertrag“ bzw. „über den Zähler“ — in den Terminen, unter „Zu tun“, auf
  Verträge & Abschläge und im Kalender. Eine eigene Zuständigkeit am Termin geht
  immer vor.
- **Termin am Zähler:** Eichfrist, Zählerwechsel oder Lieferung lassen sich
  einem Zähler zuordnen und erben so dessen Person.
- **„Meine Aufgaben“ überall:** Der Filter zählt Geerbtes mit und steht jetzt
  auch auf Verträge & Abschläge. Wer angemeldet ist, abonniert den Kalender auf
  Wunsch nur mit dem, was bei ihr oder ihm liegt.
- **Person löschen** übergibt auch Zähler und Verträge an die Person, die
  löscht; ohne Anmeldung bleiben sie mit „(gelöscht)“ stehen. Der Dialog nennt
  die Zahl vorher.

#### Qualität

- **Dialoge für Tastatur und Bildschirmleser:** Jeder Dialog öffnet mit dem
  Fokus im ersten Feld (am Touchscreen auf dem Dialog, ohne dass die Tastatur
  aufspringt); Rückfragen stehen auf „Abbrechen“ und werden samt Frage
  vorgelesen, der Titel ist eine Überschrift. Die Tabulator-Taste bleibt im
  Dialog, Escape schließt, und der Fokus kehrt zum Knopf zurück, auch wenn die
  Liste nach dem Speichern neu aufgebaut wird. Fehlermeldungen hängen am Feld.
  Eine automatische Prüfung klickt sich durch alle Seiten und jeden Dialog,
  auch künftige.
- **Schneller mit vielen Daten:** Mit zehn Jahren täglicher Ablesungen
  antworten Übersicht, Abrechnungsperioden, Jahresbericht und
  Prognose-Werkstatt zwei- bis viermal schneller, und die Zeit wächst nur noch
  linear mit der Datenmenge — bei gleichen Zahlen.
- **Englische Screenshots mit englischem Datum** (dd/mm/yyyy).
- **Release-Prüfliste** mit den mitgelieferten Bibliotheken (Chart.js, PDF.js)
  und der Sichtprüfung in Safari/WebKit (`tools/webkit-check.mjs`).

#### API und Daten (additiv)

- **Routen:** `GET`/`POST /api/inbox`, `GET /api/inbox/review`,
  `POST`/`DELETE /api/inbox/queue`, `GET`/`PATCH`/`DELETE /api/inbox/{id}`,
  `POST /api/inbox/{id}/classify|extract|apply|remind`,
  `GET /api/inbox/draft`, `POST /api/inbox/draft/apply`,
  `POST /api/inbox/folder`, `GET`/`PATCH /api/inbox/cloud`,
  `GET /api/inbox/cloud/models`, `GET /api/inbox/local/check`,
  `GET /api/utility/{u}/dossier`; `POST /api/inbox` nimmt auch JSON mit
  `pdf_base64`.
- **Daten:** neuer Topf `inbox.json` (im Backup); am Vertrag
  `contract_number`, `customer_number`, `attachment_ids`, `assignee_id`; am
  Zähler `assignee_id`, `hdd_base_temp`; an Terminen `utility`, `meter_id`; an
  Rechnungen `factors`; Ablesungen mit `source: inbox`; API-Schlüssel-Bereich
  `inbox`; Einstellungen `inbox_*`, `inbox_cloud_*`, `flex_*`.
- **Antworten:** je Monat `interpolated`, `measured_share`,
  `reading_gap_days`, dazu `interpolation` und `anomaly_quality`;
  `bonus_items`; `projection_uncertain`, `price_missing`, `superseded_on` am
  Vertragsstatus; in „Rechnung prüfen“ `no_prices`, `boundaries`,
  `price_missing_at`, `factor_mismatches`; `suggested_anchor_source` an den
  Abrechnungsperioden; `period_last_day` in `GET /api/summary`;
  `assignee_source` in der Agenda; `?person=` am Kalender; `example_keys` in
  `GET /api/settings`.
- **CSV:** Abrechnungsjahre mit „Bonus“ und „Kosten ohne Bonus“ am Ende, die
  lokale Monatsübersicht mit „Bonus“; Format 1 bleibt unverändert.

### Changed

- **Unsicher heißt überall unsicher:** Saldo-Karte, Übersicht (auch für Home
  Assistant), Jahresbericht und Werkstatt nennen dieselben Gründe. Wo die
  Schätzung unsicher ist, steht nur die Spanne — auf der Karte, bei „Erwartet
  zum …“ unter Kosten & Verträge und in der Verträge-Tabelle. Passt das
  Heizmodell schlecht, sagt „Kälter oder mehr verbraucht?“ nicht mehr „wirklich
  weniger verbraucht“, sondern dass es sich nicht belegen lässt; dann schätzt
  der Saldo mit einem Faktor für das Ganze (⚠️ geschätzte Kosten und Saldo
  dieser Zähler ändern sich).
- **Jahresvergleich der Monate:** Ein angefangener Monat steht mit * und wird
  nicht mit einem vollen verglichen (bestand vor 3.7.0). Verteilte Monate mit
  einer geschätzten Ablesung als Stütze heißen nicht mehr „gleichmäßig
  verteilt“.
- ⚠️ **Abschlag mit Spanne, wenn er unsicher ist:** Passt das Heizmodell
  schlecht oder klemmt seine Kalibrierung an einer Grenze, nennt die
  Saldo-Karte statt eines Betrags eine Spanne mit Grund; der Jahresbericht
  macht daraus einen Hinweis statt einer Aufgabe, die Prognose-Werkstatt zeigt
  die Spanne. `suggested_advance` ist dann `null` (`projection_uncertain`), auch
  im Sensor für Home Assistant.
- ⚠️ **Abgelöste Verträge:** Beginnt ein Folgevertrag, während der alte noch
  läuft, enden dessen Abschläge, Grundpreis und Saldo am Tag davor
  (`superseded_on`); gespeichert bleibt das eingetragene Ende. Bisher zählten
  seine Abschläge bis heute weiter. Lückenlose Ketten rechnen wie bisher.
- ⚠️ **„Rechnung prüfen“ mit Aussage:** neues Urteil „keine Preise“ mit Sprung
  zum Vertrag, auch wenn zugleich die Menge abweicht; eine Ablesung am letzten
  Tag des Zeitraums ist ein Grenzstand, keine Schätzung; ein Brennwertwechsel,
  den Gas-Umrechnung und Rechnung gleich kennen, ist kein Grund mehr, sonst
  stehen beide Werte da. Die Rechnung selbst rechnet unverändert.
- **Vertrag ohne Arbeitspreis:** Saldo-Karte und Abrechnungsjahr sagen „Preis
  fehlt“.
- **Beispieldaten:** Der Schaufenster-Haushalt hat eine erfundene
  Jahresabrechnung im Posteingang mit vorberechneter Auslesung, einen Entwurf
  aus Dokumenten und einen vierteljährlich abgelesenen Zwischenzähler, an dem
  die verteilten Monate zu sehen sind; jeder Haushalt hat einen Vertrag und
  einen Zähler mit Zuständigen, Eigenheim klassisch eine sonstige Gutschrift.
  Die öffentliche Demo zeigt den Posteingang ohne Auslesen.
- **Handbuch:** neue Anleitungen
  [Posteingang](docs/anleitungen/posteingang.md) und
  [Haushalt aus Dokumenten](docs/anleitungen/haushalt-aus-dokumenten.md), die
  Funktionstabelle [Was kann ich auf welcher Stufe?](docs/referenz/stufen.md)
  und für Entwickler die
  [Messung mit großen Datenmengen](docs/entwicklung/messung-grosse-daten.md).

### Fixed

- **Verteilte Monate als Abweichung** ([#37]): Abweichungstabelle, Empfehlung
  r1 und das Heizmodell nahmen Monate, die nur aus einem langen
  Ablesungsabstand verteilt waren, wie gemessen und meldeten Abweichungen, die
  es nicht gab — jeden Monat dieselben aufs Neue.
- **Heizmodell bei konvexer Heizkurve** ([#38]): Passte das Modell schlecht,
  blieb die Abweichungstabelle leer und sagte nicht, warum.
- **PV mit zwei Ablesungen** ([#39]): Die PV-Übersicht zeigte gleiche Monate
  und Jahre ohne Hinweis, dass sie verteilt sind.
- **Ein-Tages-Perioden** ([#33]): Lag der Stichtag ein paar Tage neben dem
  Vertragsbeginn (etwa einen Tag davor), blieb bei jedem Wechsel
  eine Mini-Periode übrig; der Hinweis zum Stichtag las sich als Endtag. Ein
  Rest unter 14 Tagen geht jetzt in die Nachbarperiode auf, die Summen bleiben
  gleich.
- **Bonus-Notiz** ([#35]): Das Vertragsformular löschte beim Speichern still
  die Notiz eines Bonus, das Wasserformular speicherte jeden Bonus als
  „Neukunde“.
- ⚠️ **Als Sonderzahlung buchen** nahm ohne Vertrag am Periodenende den
  jüngsten Vertrag des Zählers, auch wenn er den Zeitraum gar nicht berührte
  (seit v3.1.0, auch ohne Posteingang). Jetzt bucht die App auf den Vertrag,
  der den Zeitraum überwiegend abrechnet — etwa bei einer Schlussrechnung einen
  Tag über das Vertragsende —, sonst lehnt sie mit dem Zeitraum ab.
- ⚠️ **Prognose im Sommer:** Die Heizkurve rechnete auch unterhalb ihres
  kleinsten Punkts; bei konvexer Heizkurve mit viel Warmwasser lagen
  Jahresprognose und Menge fürs Vergleichsportal deutlich zu niedrig. Jetzt
  gilt im Sommer der gemessene Saisonwert, und bei schlecht passendem
  Heizmodell rechnet keine Heizkurve.
- **„Abrechnung erwartet“** übersah eine gebuchte Rück- oder Nachzahlung im
  Zeitraum; sie zählt jetzt als eingegangene Rechnung.
- **Stufenhinweis:** Einsteiger sahen über „Wechsel prüfen“, „Rechnung prüfen“
  und „Mietverhältnis“ den Hinweis „Diese Seite gehört zur Stufe …“ nicht.
- **Dialoge:** Der Fokus stand beim Öffnen auf „×“; Felder im Kalender-Abo und
  in den Tabellen des Wasservertrags hatten keine Beschriftung; Grün hatte im
  Hellmodus zu wenig Kontrast.
- **„Zu tun“ mit „Meine Aufgaben“:** Die Sammelzeile der fälligen Ablesungen
  fiel ganz weg.

### Bekannte Grenzen (folgen in 3.7.x)

- **Photovoltaik mit sehr wenigen Ablesungen:** Der Energiefluss kappt die
  gemessene Einspeisung an der gleichmäßig verteilten Erzeugung, und der Block
  „Sonnenstrom“ im Jahresbericht vergleicht Teiljahre. Die PV-Übersicht sagt,
  dass die Monatswerte verteilt sind; Eigenverbrauch und Autarkie je Monat sind
  in diesem Fall nur grobe Schätzungen.
- **Saldo-Karte und Prognose-Werkstatt** rechnen den erwarteten Saldo über
  verschiedene Zeiträume und können verschiedene Abrechnungstage nennen; ist
  die Schätzung unsicher, zeigt die Karte nur die Spanne.
- **Posteingang:** Ein Zählertausch, dessen Nummer nur in der Kopfzeile über
  den Ständen steht, wird angeboten, aber nicht vorab angehakt; Ablesecodes in
  Codegruppen oder einer Spalte „Ableseart“ erkennt er noch nicht als geschätzt.

### Migration

Keine. Schema bleibt 1.8.0. Neu im Backup ist der Topf `inbox.json`; der
Schlüssel eines Cloud-Diensts liegt in einer eigenen Datei und bleibt bewusst
draußen. Das Auslesen steht auf „Lokal“, der Cloud-Weg auf „aus“.

### Tests

- **Posteingang:** `InboxServiceTest`, `InboxEvidenceTest` (Belegprüfung),
  `InboxMarksTest` (Marken, Vorschläge, Übernehmen), `InboxLocalProviderTest`
  (gegen ein nachgebautes Ollama über HTTP), `InboxGistTest`,
  `InboxFolderTest`, `DossierServiceTest`, `InboxOperationDocsTest`,
  `BillVerdictTest`; über HTTP `InboxEndpointTest`,
  `InboxChannelsEndpointTest`, `InboxDraftEndpointTest`,
  `LongRequestTimeLimitTest`, `NginxReadTimeoutTest`.
- **Haushalt aus Dokumenten:** `HouseholdDraftTest`,
  `InterpolationFromDraftTest`, Node-Suite `inbox-draft.test`.
- **Cloud:** `CloudExtractionTest` gegen einen nachgebauten Dienst (Form der
  Anfrage, Belegstellen, Fehler, Adressprüfung, Schlüssel in keiner Meldung;
  kein echter Aufruf), `InboxCloudEndpointTest` (Schlüssel in keiner Antwort,
  keinem Backup, keinem Protokoll).
- **Gemessen oder verteilt, Gütesperre:** `InterpolationTest` (Monatswerte,
  Kosten, Abschläge und Saldo bit-gleich gegen Aufnahmen mit dem Code von
  3.6.0), `MessyHouseholdTest` mit einem unordentlichen Testhaushalt aus eigener
  Physik (`tests/fixtures/messy-household/`), `RealDataFollowUpTest`.
- **Nachzüge, [#33], [#35]:** `ShortRestPeriodsTest`, `CostWithoutBonusTest`,
  `WaterCalendarBalanceTest`, `SummaryPeriodLastDayTest`.
- **Zuständig, Qualität:** `ResponsibilityTest`, `ResponsibilityHttpTest`,
  `ReleaseChecklistTest`; neue Node-Suiten `inbox.test`, `a11y.test` (klickt
  jede erreichbare Seite und jeden Dialog durch) und `large-data.test` (zehn
  Jahre Tageswerte, Laufzeit linear).
- Erweitert: `BackupSafetyTest`, `BaselineCutoffTest`, `BillExpectedTest`,
  `BillingPeriodServiceTest`, `DemoCoverageTest`, `FlexibilityInsightTest`,
  `FlexibilityTest`, `OutboundHostsTest`, `PersonaPeopleTest`,
  `ReportFlexPageTest`, `ReportModelServiceTest`, `ViewSumsConsistencyTest`,
  `WaterSpecialPaymentsTest`; `levels.test`, `assignee.test`, `chart.test`,
  Render-, Shape- und Demo-Tests.
- 1477 Testmethoden (+403), PHPUnit zählt 1795 Tests. Jede neue Regel hat eine
  Gegenprobe, die sie bricht: 937 in 14 Paketen, alle rot.

### Lessons Learned

- **Beispieldaten aus dem eigenen Modell bestätigen sich selbst.** [#37], [#38]
  und [#39] fand ein Nutzer mit echten Daten, nicht unsere Tests: Die
  Beispielhaushalte entstehen aus dem Heizmodell der App und werden regelmäßig
  abgelesen — an ihnen kann eine Gütesperre nie anschlagen. Neu sind darum ein
  unordentlicher Testhaushalt mit eigener Physik (konvexe Heizkurve, Lücken,
  Zählertausch, geschätzte Ablesung), ein Abgleich der Auswertungen mit echten
  Haushaltsdaten, der nur lokal läuft und nichts ins Repo bringt, und vor jeder
  Freigabe ein Skeptiker-Lauf, der jede angezeigte Zahl auf Herkunft und
  Plausibilität prüft.
- **Treffer je Feld sind noch kein Nutzen.** Im Nutzentest mit echter
  Versorgerpost las die KI die Felder fast immer richtig, und trotzdem entstand
  kaum ein brauchbarer Haushalt: Verträge blieben liegen, weil ein Pflichtfeld
  fehlte, die meisten Marken waren Fehlalarm, die Vorbelegung traf den Vertrag
  eines anderen Versorgers, und „Rechnung prüfen“ urteilte fast immer
  „prüfen“. Gemessen wird seitdem am fertigen Haushalt — derselbe Test mit
  denselben gespeicherten Auslesungen, nach jeder Nachbesserung wiederholt.
- **Ein Betrag ohne Unsicherheit ist eine Behauptung.** Der Abschlagsvorschlag
  nannte auch bei schlecht passendem Modell einen genauen Betrag; der Abgleich
  mit echten Daten zeigte, wie weit er danebenliegen kann. Jetzt nennt die App
  eine Spanne und sagt, wovon sie abhängt.

[#33]: https://github.com/Bingerminger/energietracker/issues/33
[#34]: https://github.com/Bingerminger/energietracker/issues/34
[#35]: https://github.com/Bingerminger/energietracker/issues/35
[#37]: https://github.com/Bingerminger/energietracker/issues/37
[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#39]: https://github.com/Bingerminger/energietracker/issues/39

---

## [3.6.0] — 2026-10-20 — Was wäre wenn und wie auf der Rechnung

MINOR-Release ohne Schemaschritt (bleibt 1.8.0): die Prognose-Werkstatt
„Was wäre wenn?“, Auswertungen auch nach Abrechnungsjahr statt nur nach
Kalenderjahr (GitHub [#33]) bis in Übersicht, Zählergruppen und „Rechnung
prüfen“, eine Flexibilitätsseite mit Ampel und Euro je Gerät, Personen mit
fester Nummer, ein Hinweis auf neue Versionen und „Was ist neu“ nach einem
Update, das Image-Tag `:3`. API, CSV-Format 1, Backup-Format 3.0 und
Docker-Umgebung wachsen nur additiv.

### ⚠️ Für bestehende Installationen

- **Geänderte Werte** (Fehler behoben, siehe „Fixed“): Der Saldo des
  laufenden Vertrags beginnt nach der letzten gebuchten Rechnung statt beim
  Vertragsbeginn; „Rechnung prüfen“ rechnet beim Wasser das Schmutzwasser mit;
  Zählergruppen zählen einen Subzähler nicht mehr doppelt; der Endsaldo der
  Prognose-Werkstatt enthält den Rest des laufenden Monats.
- **Person löschen:** Offene Termine gehen jetzt an die Person, die löscht;
  Erledigtes behält den Namen mit „(gelöscht)“. Bisherige Personen bekommen
  beim ersten Öffnen ihre Nummer.
- **Weitere geänderte Werte:** Die Euro-Hebel der Flexibilität zum Börsenpreis
  enthalten jetzt die Umsatzsteuer; das Auto verschiebt nur, solange es
  angesteckt ist (Steckzeiten aus evcc); Abrechnungsperioden enden am
  Lieferantenwechsel; der Jahresbericht zählt Heizöl und Pellets in den
  Kosten; die Einordnung nimmt Wohnfläche und Personen erst, wenn sie
  eingetragen sind.
- **Ohne Anmeldung** sagt die Karte „Benutzer und Rechte“ jetzt, dass Personen
  mit eigenem Zugang erst mit eingeschalteter Anmeldung entstehen, und springt
  zu „Anmeldung einschalten“.
- **Ohne Anmeldung** (Login aus) liefert `GET /api/people` jetzt die
  Personen aus dem Verzeichnis statt einer leeren Liste. Mit Anmeldung gilt
  die Anmeldung wie bisher.
- **„Was ist neu“:** Jedes Gerät zeigt nach dem Update einmal „Aktualisiert auf
  3.6.0“ mit Link zu den Release-Notes — ohne Anfrage nach außen.
- **Hinweis auf neue Versionen** (`update_check`) bleibt bei bestehenden
  Installationen aus, bis ihn jemand unter Einstellungen → Allgemein
  einschaltet; die Einrichtung neuer Installationen schlägt ihn vor.
- **Beispiele und Vorlagen auf `:3`:** Compose-Beispiel, README, Doku und die
  Unraid-Vorlage nennen jetzt das Tag `:3` (immer die neueste 3.x, kein Sprung
  auf eine neue Hauptversion). Laufende Container ändern sich nicht; CasaOS
  und Umbrel bleiben auf einer festen Version, wie ihre Stores es verlangen.

### Added

- **Prognose-Werkstatt — „Was wäre wenn?“ (F1031):** Was kostet ein kalter
  Winter, was bringt die Dämmung, lohnt der Wechsel? Regler für Winter, Sparen
  und Tarif, dazu Raumtemperatur, Grundlast, Maßnahmen mit Kosten,
  Prognosemodell, E-Auto, Wärmepumpe und Budget. Das Ergebnis erscheint sofort
  als Ergebniskarte mit großer Zahl, mit Kurven, empfohlenem Abschlag, Saldo
  zur nächsten Abrechnung, CO₂ und der Rangliste „Was bringt am meisten?“;
  dazu die beste Kombination unter einem Budget. Beispielszenarien, Speichern
  und Vergleichen, Bild, Druck/PDF, CSV; die Demo hat die Beispiele
  vorgerechnet.
- **Übersicht-Karte „Was wäre wenn? Probier es aus“**, die Prognose gibt es
  jetzt schon ab der Stufe Einsteiger.
- **Flexibilität lenkt:** Ampel für günstige und teure Stunden mit Sonne,
  „Dein Hebel“ in Euro je Gerät, Handlungssätze mit Zeitfenster, beste
  Zeitfenster, „Sonnenstrom selbst nutzen“, Ergebniskarte als Bild;
  Lastverschiebung gegen Viertelstundenpreise, gerechnet auf dem Server
  (`insights`). Die Seite gibt es für alle Stufen, ohne Daten mit einer
  Einladung. Im Jahresbericht die Seite „Flexibilität“ (`flex=1`), in der
  Druckansicht „Szenario anhängen“.
- **Kachel „Dein Hebel“ auf der Übersicht:** dieselbe Zahl wie die
  Ergebniskarte der Flexibilität, klein „bis zu …“ mit dynamischem Tarif, ein
  Handlungssatz; nur mit gemessenen Viertelstunden, auch für Einsteiger.
- **Personen mit fester Nummer:** Jede Person im Haushalt bekommt eine
  fortlaufende Nummer, die nie wieder vergeben wird (Personenverzeichnis
  `people.json`, gehört zum Backup). Löschen nur durch Verwalter; offene
  Termine gehen an die Person, die löscht, der Dialog sagt vorher, wie viele
  an wen. Erledigtes behält den Namen mit „(gelöscht)“: im Verlauf, an
  erledigten Terminen, in der Verlaufs-CSV und im Kalender. Personen aus
  einem Backup oder Beispielhaushalt stehen unter Zugriff mit dem Vermerk
  „ohne Zugang“, lassen sich löschen oder per „Zugang anlegen“ zu einem
  Zugang mit derselben Nummer machen.
- **Einordnung als Ampel:** Die Kachel zeigt Haushaltsstrom, Heizung und
  Wasser je Person mit Ampel und einem klaren Satz (Wasser gelb erst ab 5 %
  über dem Richtwert); fehlt eine Angabe, führt
  genau ein Link direkt zum Feld. Die Links auf die Startseiten von Strom-
  und Heizspiegel sind entfallen.
- **Abrechnungsjahr statt Kalenderjahr** ([#33]): Umschalter „Kalenderjahr ·
  Abrechnungsjahr“ in Verbrauchsart, Übersicht und Analyse; die Wahl merkt
  sich das Gerät. Die Perioden kommen aus den erfassten Versorgerrechnungen —
  genau wie auf der Rechnung, auch unregelmäßig wie 15.04.–30.03. —, davor,
  dazwischen und danach aus dem Abrechnungsstichtag je Verbrauchsart.
  Tagesgenau mit Menge, Kosten, Abschlägen (tagesanteilig) und Saldo;
  Teilmonate am Anfang und Ende. Passt der Stichtag nicht zur letzten
  Rechnung, schlägt die App einen vor. Arten ohne Rechnungsprüfung (Heizöl,
  Pellets, Sonnenstrom) bleiben beim Kalenderjahr.
- **Jahresbericht** mit Anhang „Abrechnungsjahre“ (Option im Dialog; die
  übrigen Seiten bleiben Kalenderjahr, damit die Summen über alle Arten
  zusammenpassen); **CSV-Export je Abrechnungsperiode**
  (`monthly.csv?period=billing`, Kachel unter Einstellungen → Daten).
- **Laufendes Jahr erklärt:** ⓘ an „Abschläge bis …“: Das Kalenderjahr zählt
  Grundpreis und Abschlag des angebrochenen Monats ganz, das Abrechnungsjahr
  tagesgenau; ganze Jahre sind gleich.
- **Personen ohne Zugang bearbeiten:** Unter Einstellungen → Zugriff lassen
  sich Name und Rolle von Personen aus einem Backup oder Beispielhaushalt
  ändern (nur Verwalter). Offene Termine zeigen den neuen Namen, Erledigtes
  behält den alten. „Umbenennen“ gibt es auch für Zugänge mit Passwort; Namen
  sind über alle Personen eindeutig.
- **Angenommene Fläche sichtbar:** Effizienzklasse und CO₂-Aufteilung für
  Mieter rechnen ohne eingetragene Fläche weiter mit 100 m², sagen das aber
  jetzt („Angenommene Wohnfläche 100 m² – bitte eintragen“) und führen direkt
  zum Feld, auch im Jahresbericht (`area_assumed`).
- **Abrechnungsjahr bis in den letzten Winkel:** Die Zählergruppen einer
  Karte zeigen dieselbe Periode wie die Karte; „Rechnung prüfen“ schlägt die
  jüngste abgeschlossene Abrechnungsperiode vor; die Saldo-Karte sagt
  „Gerechnet ab …“. Ein Test hält Menge, Kosten, Abschläge und Saldo in allen
  Ansichten deckungsgleich, im Kalender- wie im Abrechnungsjahr.
- **API additiv:** `GET /api/utility/{u}/meters/{id}/billing-periods`, dazu für
  Zählergruppen und die ganze Verbrauchsart; Jahresbericht `billing=1`;
  `GET /api/update-check`; `POST /api/forecast/scenario` (rechnet nur,
  speichert nichts, auch mit Lese-Schlüssel); `GET /api/users/{id}/handover`;
  `insights` in `GET /api/flexibility`; Jahresbericht `flex=1`;
  `balance_from` am Vertragssaldo; `rating`, `water`, `missing` an der
  Einordnung; `no`, `has_account` an Personen; `ends_at_switch` an den
  Abrechnungsperioden; `assumed_keys` in den Einstellungen;
  `GET /api/flexibility?summary=1`, in `insights` dazu `summary`, `vat_pct`,
  `ev_availability`; `PATCH /api/users/{id}` auch für Personen ohne Zugang.
- **Hinweis auf neue Versionen:** Einmal am Tag sieht der Server bei GitHub
  nach, ob es eine neuere Version gibt, und die App zeigt sie mit Link zu den
  Release-Notes, bis man den Hinweis für diese Version schließt. Nur
  eingeschaltet; GitHub sieht dabei nur die Adresse des Servers.
- **„Was ist neu“** nach einem Update, mit einer Zeile zum Unterstützen.
- **Image-Tag `:3`** (und `:3-rootless`) — bleibt aktuell, ohne ungefragt auf
  eine neue Hauptversion zu springen.

### Changed

- ⚠️ **Abrechnungsjahr beim Lieferantenwechsel:** Beginnt mitten in einer
  Periode der Vertrag eines anderen Versorgers und ist keine Schlussrechnung
  erfasst, endet die Periode am letzten Tag beim alten Versorger, die nächste
  beginnt mit dem neuen Vertrag. Verlängerung und neuer Tarif beim selben
  Versorger teilen nicht.
- ⚠️ **Hebel zum Börsenpreis mit Umsatzsteuer** (Satz des dynamischen
  Angebots, sonst 19 %); Seite, Bericht und Kachel sagen „inkl. USt“. Was netto
  bleibt, sagt es: ct-Werte in Ampel und Zeitfenstern und die Nachrechnung
  (Profilfaktor, Vorteil, Speicherwert) als „netto, ohne USt“.
- ⚠️ **Das Auto lädt, solange es angesteckt ist:** Ladefenster aus den
  evcc-Steckzeiten statt „ganzer Ladetag“; Seite und Bericht nennen die
  Grundlage.
- **Einordnung: Standardwerte zählen nicht.** Wohnfläche und Personen ordnen
  erst ein, wenn du sie eingetragen hast, auch derselbe Wert wie der Standard
  (100 m², 2 Personen). Bis dahin lädt die Kachel zum Feld ein. Wer die Werte
  schon gespeichert hat, behält seine Ampel.
- **Doku: wöchentlicher Neubau erklärt.** Der „Docker Rebuild“ am Dienstag ist
  kein Release: gleicher Code und Tag, neues Image mit aktuellem Unterbau und
  neuem Digest. Update-Wächter melden ihn deshalb, GHCR zählt Downloads je
  Version neu.
- **Druckansicht mit PDF-Knopf:** Neben „Drucken / als PDF sichern“ lädt
  „Jahresbericht herunterladen“ die PDF-Datei mit derselben Auswahl. Am iPad
  führt „Drucken“ in den Druckdialog, nicht direkt zu einer Datei.
- **CO₂-Faktoren zugeklappt:** Unter Einstellungen → Verbrauchsarten steht
  die lange Liste zugeklappt, derselbe Aufklappbereich wie „Prognose im
  Detail“; bei einem Fehler oder nach dem Speichern klappt sie auf.
- **Ruhige Formulare am iPad:** Auswahlfelder so hoch wie Eingaben, 16 px
  Schrift auch mit Tastatur oder Trackpad (kein Zoom beim Antippen),
  einheitliche Abstände, Passwortfelder in Formularen, in allen
  Einstellungen.
- **Beispieldaten für alle Anwendungsfälle:** Jede Zuständigkeit gehört zu
  einer angelegten Person, im Eigenheim klassisch zeigt „Lukas (gelöscht)“
  die Historisierung; dazu eine Einliegerwohnung mit HT/NT-Zählern als
  Zählergruppe mit Gruppenvertrag, ein stillgelegter Zähler, ein
  Home-Assistant-Alias, eine geschätzte Ablesung und ein Posten auf der
  Wasserrechnung. Ein Test verlangt jeden der 52 Anwendungsfälle in
  mindestens einem Haushalt.
- **Beispielhaushalte:** Eigenheim klassisch bringt eigene, erfundene
  Vergleichswerte mit und zeigt die Einordnung mit voller Ampel; Eigenheim
  modern hat Steckzeiten aus evcc, „Dein Hebel“ zeigt dort 91 €, mit
  dynamischem Tarif bis zu 251 € (vorher 139 € und 224 €).
- **Beispieldaten: Stichtag und Rechnungen im selben Rhythmus.** Wo die Demo
  den Abrechnungsstichtag relativ zu heute legt, wandern die Jahresrechnungen
  mit (Schlussrechnungen bleiben), der Import rechnet ihre Beträge neu: kein
  Zwischenzeitraum und kein Stichtag-Vorschlag im Abrechnungsjahr, „Rechnung
  prüfen“ passt weiter. Die Eigentumswohnung erwartet die Abrechnung jetzt bei
  der Fernwärme.
- **Lizenz in einfachen Worten** im README: zu Hause frei nutzen, ändern,
  weitergeben; Pflichten erst, wer eine veränderte Fassung anderen als
  Webdienst anbietet.
- **Release-Notes** gehören jetzt zu den erlaubten GitHub-Links der App.
- **Unterstützen-Link** auch im README der Home-Assistant-App.
- **Beispieldaten:** Der Beispielhaushalt mit Gas, Strom und Wasser zeigt eine
  Nachzahlung am Wasservertrag ([#34]).

### Fixed

- **Abschlag im Wechselmonat:** „Rechnung prüfen“ und die Abrechnungsjahre
  zählen den Abschlag eines Monats mit zwei Verträgen je Vertrag nach seinen
  Tagen; bisher bekam eine Schlussrechnung zum 14. einen Teil des neuen
  Abschlags.
- **Jahresbericht, Kosten mit Heizöl und Pellets:** Kachel „Kosten“, Verlauf
  und „Geld“ zählen die Kosten der Lieferungen wie die Übersicht; die Seiten
  nennen sie statt „keine Preise hinterlegt“.
- **Rechnung prüfen, Wasser:** Das Schmutzwasser fehlte, wenn es über einen
  eigenen Zähler oder als Hauptzähler minus Gartenzähler läuft, und damit
  auch in jedem Abrechnungsjahr.
- **Saldo des laufenden Vertrags** zählte alle Jahre seit Vertragsbeginn;
  jetzt ab dem Tag nach der letzten gebuchten Rechnung (`balance_from`).
- **Zählergruppen:** Ein Subzähler, dessen Elternzähler in derselben Gruppe
  ist, zählte bei Verbrauch, Rechnungsprüfung und Abrechnungsjahr doppelt.
- **Prognose-Werkstatt:** Dem Endsaldo fehlte der Rest des angebrochenen
  Monats.

### Migration

Keine. Schema bleibt 1.8.0; die neue Einstellung `update_check` steht auf
„aus“.

### Tests

- `BillingPeriodServiceTest` (12), `UpdateCheckServiceTest` (5),
  `ScenarioServiceTest`, `SimplexTest`, `ScenarioEndpointTest`, neue
  Node-Suiten `release-notice.test` und `scenario.test`; erweitert
  `DemoDataAlignerTest`, `DemoServiceTest`, `PersonaUseCasesTest` (drei
  Stichtage), `setup-wizard.test`,
  `DeployTemplatesTest`, `ReleaseConsistencyTest`, Render-Tests.
- Neu außerdem `PeopleServiceTest`, `PersonDeletionTest`,
  `PersonaPeopleTest`, `ComparisonTrafficLightTest`, `FlexibilityPersonaTest`
  (rechnet die Kennzahlen des Beispielhaushalts unabhängig nach),
  `ViewSumsConsistencyTest` (gleiche Summen in allen Ansichten),
  `DemoCoverageTest`, `BillingWindowTest`, `SupplierSwitchPeriodsTest`,
  `PersonEditTest`, `ReportFlexPageTest`.
- 1074 Testmethoden (+145, davon 8 Randfälle: Zählertausch, fremde und ungültige Rechnungen, Rechnung über 14 Monate, Vorabversion, kaputte Antwort). 345 Gegenproben, alle rot.

### Lessons Learned

- **Ein Hinweis in der App erreicht nur, wer ihn schon hat.** Installationen
  auf alten Versionen erfahren von neuen nur über GitHub, Update-Werkzeuge oder
  ein Tag wie `:3` — darum kommt der Hinweis früh und das Tag gleich mit.

[#33]: https://github.com/Bingerminger/energietracker/issues/33
[#34]: https://github.com/Bingerminger/energietracker/issues/34

---

## [3.5.1] — 2026-10-14 — Am iPad

PATCH-Release: Fehler, die bei der Nutzung am iPad (Safari) auffielen, dazu
der erste echte Test der Texterkennung mit Ollama. Kein Schemaschritt (bleibt
1.8.0); die Schnittstelle wächst nur additiv (`month` am Abruf der
Börsenpreise).

### Fixed

- **Einrichtungsassistent: Karten wirkten mehrfach ausgewählt.** Nach jeder
  Wahl sprang der Fokus auf die erste Karte, deren Fokusrahmen wie eine
  zweite Auswahl aussah; dazu blieb in Safari der Hover-Rahmen nach dem
  Antippen stehen. Jetzt bleibt der Fokus an der gewählten Karte, Hover gilt
  nur mit Maus, der Fokusrahmen nur bei Tastaturbedienung.
- **„Rechnung prüfen“: überlappende Felder.** Datums- und Zeitfelder bringen
  in Safari eine eigene Mindestbreite mit und ragten in die Nachbarspalte —
  sie folgen jetzt app-weit dem Formularraster.
- **Einrichtungsassistent: Land nicht wählbar.** Schlug der Abruf der
  Länderliste beim ersten Öffnen fehl, bot der Assistent nur das aktuelle
  Land an; er lädt die Liste jetzt nach. In der Demo steht das Land des
  Beispielhaushalts als Text mit Erklärung statt als gesperrtes Feld.
- **Einstellungen → Zugriff:** Hinweise in einer Schriftgröße; die
  Passwortfelder stehen in einem Formular, damit Safari sie als
  Passwortformular erkennt.
- **Börsenpreise von SMARD laden ohne Rückmeldung:** Die Seite Flexibilität
  lädt das Jahr jetzt Monat für Monat mit Fortschrittsbalken („März 2025,
  3 von 12“); jeder Knopf, der gerade arbeitet, zeigt ein drehendes Rad (bei
  „Bewegung reduzieren“ steht es still). API additiv:
  `POST /api/market-prices/sync-smard-intervals?year=&month=` (1–12),
  `errors.flexibility.monthInvalid`.

### Changed

- **Home-Assistant-App sichtbarer:** Knopf „Repository zu Home Assistant
  hinzufügen“ im README (DE/EN) und im Handbuch, Abzeichen
  „Home Assistant App“, Hinweis mit Link auf der Karte Home Assistant in der
  App.
- **Texterkennung mit Ollama ausprobiert:** Ollama 0.40.4 mit dem Modell
  `glm-ocr` las ein Testbild eines Zählerstands in rund 4 Sekunden richtig;
  das Modell gibt keine Sicherheit an, der Wert wird wie immer nur
  vorbelegt.

### Migration

Keine. Schema bleibt 1.8.0.

### Tests

- `IntervalServiceTest` (Börsenpreise für einen Monat), `setup-wizard.test`
  (Fokus an der gewählten Karte, Länderliste nachgeladen, Demo-Land als
  Text), `forms.test` (Hover, Fokusrahmen, Datumsfelder, Zugriff, Rad,
  Fortschritt, Knopf zur Home-Assistant-App).
- 929 Testmethoden (+1). 14 Gegenproben, alle rot.

### Lessons Learned

- **Sichtprüfung nur in Chromium reicht nicht.** Klebendes Hover,
  Datumsfelder mit Eigenbreite und Passwortfelder ohne Formular zeigen sich
  erst in Safari. Für Oberflächenänderungen gehört Safari/WebKit in die
  Prüfung — oder die Abnahme am iPad.

---

## [3.5.0] — 2026-10-14 — Wer, wann, wohin

MINOR-Release ohne Schemaschritt (bleibt 1.8.0): Aufgaben im Haushalt bekommen
eine zuständige Person, fehlende Abrechnungen fallen auf, und der Energiefluss
lässt sich über einen Tag abspielen. Dazu Home Assistant OS als App, ein Image
ohne root und eine Einrichtung, die zuerst nach Sprache und Land fragt.
**F1027** Tagesfilm, **F1028** Zuständig an Terminen, **F1029** Abrechnung
erwartet, **N1022** Einrichtung mit Sprache und Land, **N1023** iPad,
**N1024** Image ohne root, **N1025** Home-Assistant-App, **N1026**
Beispieldaten; dazu der Rechtsstand 2027 und GitHub [#34]. API, CSV-Format 1,
Backup-Format 3.0, Docker-Umgebung und der Home-Assistant-Ingest wachsen nur
additiv.

### ⚠️ Für bestehende Installationen

- **Abrechnung erwartet:** Nach dem Update erscheint „Abrechnung erwartet“ für
  Abrechnungszeiträume, die in den letzten 120 Tagen endeten und keine
  erfasste Versorgerrechnung haben — abhaken oder die Rechnung erfassen. Die
  Hinweise stehen auch in `summary.agenda` und im Kalender-Abo.
- **Energieausweis-nahe Kennzahl ab 1. Januar 2027:** Sie rechnet nach dem
  Verfahren, das am Rechentag gilt. Ab 2027 ist das § 82 GModG in neuer
  Fassung (BGBl. 2026 I Nr. 226): Gas nach Brennwert statt Heizwert (die Zahl
  steigt um rund 10 %), Warmwasser-Zuschlag 16 statt 20 kWh/(m²·a), Daten
  über zwei Jahre statt 36 Monate. Die Klassengrenzen bleiben. Bis dahin
  zeigt die Übersicht in Deutschland eine Vorschau.
- **Wasserrechnungen, die seit v3.1.0 als Sonderzahlung „gebucht“ wurden,**
  gelten wieder als nicht gebucht und lassen sich buchen — die Buchung war
  nie im Vertrag angekommen. Sonderzahlungen, die per API an einem Heizöl-,
  Pellet- oder Einspeisevertrag gespeichert wurden, zählen im Saldo nicht
  mehr (die Oberfläche bot sie dort nie an).
- **iPad hochkant:** Die Seitenleiste erscheint erst ab 900 px Breite,
  darunter die Tab-Leiste mit „Mehr“ wie am Telefon.
- **Nicht beschreibbares Datenverzeichnis:** Die App antwortet mit 503 und
  `errors.storage.notWritable` statt 500; `/api/health` meldet
  `data_dir_writable: false`, das Log nennt UID, Gruppe und den nötigen
  `chown`.

### Added

- **Tagesfilm (F1027):** Der Energiefluss spielt einen Tag in Viertelstunden
  ab, wahlweise einen bestimmten Tag oder den typischen Tag eines Monats
  (Mittel je Viertelstunde). In den Knoten steht die Leistung, in den Knöpfen
  die Summe seit Mitternacht, darunter der Börsenpreis mit Cursor. Lücken
  sind gekennzeichnet, nie 0. Abspielen, Pause, Schieberegler mit Uhrzeit und
  Tastatur; bei „Bewegung reduzieren“ nur der Schieberegler. Erscheint nur
  mit Viertelstundenwerten des Netzbezugs. Neue Routen
  `GET /api/energy-flow/days`, `/api/energy-flow/day?date=`,
  `/api/energy-flow/typical-day?month=`.
- **Zuständig an Terminen (F1028):** Feld „Zuständig“ im Termin-Dialog (Person
  aus der Anmeldung oder freier Name), Namens-Chip in den Terminen und unter
  „Zu tun“, Zeile „Zuständig: …“ im Kalender; Filter „Alle · Meine Aufgaben ·
  Ohne Zuständigkeit · Namen“, ohne Anmeldung mit „Ich bin …“ je Gerät.
  Keine Benachrichtigung. API: `assignee`, `assignee_id`, `assignee_former`
  an Terminen und Agenda-Ereignissen, `GET /api/people`.
- **Abrechnung erwartet (F1029):** Endet ein Abrechnungszeitraum (Stichtag
  oder Vertragsende → Schlussrechnung) ohne erfasste Versorgerrechnung, steht
  er unter „Zu tun“ mit Sprung zum Erfassen; bei Strom und Gas nach sechs
  Wochen „überfällig — gesetzliche Frist verstrichen, beim Versorger
  nachfragen“ (§ 40c Abs. 2 EnWG), Fernwärme und Wasser ohne gesetzliche
  Frist nur „erwartet“. Erledigt sich mit der erfassten Rechnung, lässt sich
  abhaken; bis 120 Tage nach dem Periodenende. Agenda-Art `bill_expected`.
- **Verlauf als CSV** zum Nachweis (etwa für Vermieter oder Hausverwaltung):
  Knopf „Als CSV“ unter Hinweise → Erledigt mit den gewählten Filtern;
  `GET /api/activity.csv` (Datum, Aktion, Titel, Wer, Grund, Notiz; Format 1
  oder „local“, Schutz gegen Formeln).
- **Einrichtung fragt zuerst Sprache und Land (N1022):** Schritt 1 wählt
  Sprache und Land, vorgewählt aus dem Browser; die Sprache gilt sofort, unter
  dem Land steht, was das Länderprofil setzt. Gespeichert wird nur, was sich
  ändert. Auch in der Demo (Sprache je Gerät). Neue Route
  `POST /api/settings/country`: Erststart, Einstellungen und Einrichtung
  speichern beim Landwechsel nur Abweichungen vom Standard.
- **Jahresbericht mit Dialog:** Jahr, Verbrauchsarten (Teilbericht), Sprache
  des PDF und Anhang; das Gerät merkt sich die Auswahl. Die Druckansicht
  versteht den Teilbericht.
- **Image ohne root (N1024):** zusätzliche Variante `X.Y.Z-rootless` /
  `latest-rootless` — läuft als UID 10001 auf Port 8080, braucht keine
  Capabilities, gleiche Plattformen, wöchentlich neu gebaut und gescannt, in
  der CI gestartet; das Standard-Image bleibt unverändert.
- **Home-Assistant-App (N1025):** Mit Home Assistant OS läuft der
  Energietracker als App: eigenes Repository
  [energietracker-ha](https://github.com/Bingerminger/energietracker-ha),
  Seitenleiste über Ingress, Anmeldung über die HA-Benutzer, Daten in den
  Sicherungen von Home Assistant, direkter Port standardmäßig aus. Gleiches
  Image wie mit Docker, vorerst als experimentell gekennzeichnet.
- **Beispieldaten (N1026):** Alle Beispielhaushalte und das Schaufenster
  zeigen den Verlauf „Erledigt“ mit erfundenen Personen, Termine mit
  Zuständigkeit, erfasste Versorgerrechnungen, eine Abrechnung, die noch
  aussteht, und lückenlose Folgeverträge; das Eigenheim mit Wärmepumpe und PV
  hat Viertelstunden für Erzeugung, Einspeisung und Speicher und beim Laden
  die letzten Monate bis gestern für den Tagesfilm.
- **Strompreispauschale 2027:** 32 ct/kWh im Länderprofil Deutschland
  (Destatis, 1. Halbjahr 2026: 32,14 ct, abgerundet; BMF-Schreiben vom
  11.11.2025, Rn. 30). Fehlt der Wert eines Jahres, sagt die Meldung, woher
  er kommt und wann er feststeht.
- **API additiv:** `certificate.rules`, `fuel_basis`, `fuel_basis_approx`,
  `dhw_rule`, `months_required`, `months_in_window`, `upcoming` an der
  Effizienz-Kennzahl (`months_36` unverändert); `has_special_payments` in
  `/api/utilities`; `special_payments` am Wasservertrag und in dessen
  `contract-status`.

### Changed

- **Verlauf „Erledigt“ ohne Lücken:** Ein neuer Zeitraum bei Zählern mit
  Verbrauch je Zeitraum erledigt „Zählerstand ablesen“ wie eine Ablesung;
  eine geänderte Nebenkostenabrechnung steht als „geändert“ im Verlauf (ohne
  doppelte Erledigung).
- **Effizienzklassen gegen das Gesetz geprüft:** A+ bis H sind die Grenzen
  der Anlage 10 und bleiben ab 2027 unverändert (GModG Art. 2 Nr. 54;
  BT-Drs. 21/6278). Heizöl und Pellets zählen ab 2027 als Näherung nach
  Heizwert, bis ein amtlicher Faktor veröffentlicht ist.
- **Doku CO₂-Preis:** Stand 2027 mit Fundstellen (BEHG-Entwurf BT-Drs.
  21/7869, ETS2 ab 2028 nach VO (EU) 2026/667, Wert für die
  Kostenaufteilung nach § 4 Abs. 1 Nr. 3 CO2KostAufG) und was die App für
  2027 ohne eingetragenen Preis rechnet.
- **Anleitungen geprüft** und je Anleitung gekennzeichnet, was ausprobiert
  und was nach Herstellerdoku geprüft ist: Texterkennung (LM Studio ohne
  „Require Authentication“), openHAB (Rückgabe der HTTP-Aktion),
  Unraid-Vorlage (neu `ET_PROXY_USER_HEADER`, `ET_LOCK_WAIT_S`), evcc und
  Texterkennung (Link-local gilt seit v3.4.0 nicht als Heimnetz).
- **Actions aktualisiert** (Dependabot #29–#32): docker/login-action 4.6.0,
  docker/metadata-action 6.2.0, docker/setup-buildx-action 4.4.1,
  actions/setup-node 7; die CI testet mit Node 24.

### Fixed

- **Sonderzahlungen bei Wasserverträgen** ([#34]): Der Wasservertrag hat
  jetzt den Abschnitt „Sonderzahlungen“ wie Gas, Strom und Fernwärme — Rück-
  und Nachzahlung (mit oder ohne Auswirkung auf den Abschlag) und zusätzliche
  Abschlagszahlung. Sie wirken im Saldo der Übersicht und der Verbrauchsart
  und in der Hochrechnung bis Vertragsende; „mit Auswirkung“ setzt den
  Abschlag ab dem Stichtag, auch in der Prognose. „Als Sonderzahlung buchen“
  in der Rechnungsprüfung kommt beim Wasservertrag jetzt an.
- **Home Assistant OS:** Die `options.json` des Supervisors (nur für root
  lesbar) gilt nicht mehr als beschädigte Datei — bisher antwortete
  `/api/health` ab dem zweiten Start mit 503, und der Watchdog startete die
  App neu.
- **Kalender-Abo unter Ingress:** nennt die Adresse im Netz von Home
  Assistant statt der Ingress-Adresse, mit Hinweis für Handy und Computer.
- **Beispielhaushalt laden** setzte Sprache und Land auf Deutsch zurück.
- **Englische Installation** mit Stufe „Erfahren“ oder „Einsteiger“ zeigte
  nach dem Start deutsche Namen der Verbrauchsarten in der Seitenleiste.
- **„Mit eigenen Daten starten“** sprang zu „Zählerstände“ und gleich wieder
  zurück.

### Migration

Kein Schemaschritt. Neue Felder sind optional; ältere Termine und
Wasserverträge laufen unverändert weiter.

### Tests

- Neue PHPUnit-Klassen u. a.: `EnergyFlowDayTest`, `AssigneeTest`,
  `AssigneeAccessTest`, `BillExpectedTest`, `ActivityAdditionsTest`,
  `WaterSpecialPaymentsTest`, `RootlessImageTest`, `UnwritableDataDirTest`,
  `OtherSystemsGuideTest`, `HomeAssistantAppTest`, `HomeAssistantAppDocsTest`,
  `PersonaUseCasesTest`; erweitert u. a. `EfficiencyCertificateTest`,
  `EvChargingReportTest`, `DemoDataAlignerTest`, `DeployTemplatesTest`.
- Neue Node-Suiten: `day-film.test`, `assignee.test`, `setup-wizard.test`,
  `nav-threshold.test`, `report-dialog.test`.
- Neue CI-Schritte im Docker-Job: Image ohne root (Rechte, fremder
  Datenordner, beliebige UID mit Gruppe 0) und „wie als Home-Assistant-App“.
- 928 Testmethoden (+115). 300 Gegenproben, alle rot.

### Lessons Learned

- **Ein Prädikat beantwortet eine Frage.** „Hat Abschläge“ entschied auch, wo
  es Sonderzahlungen gibt — Wasser fiel bei beidem heraus, obwohl es
  Abschläge und Nachzahlungen hat. Jetzt fragt `hasSpecialPayments()` nur
  das.
- **Ein neuer Hinweis braucht ein Fenster für den Bestand.** Ein Jahr
  rückwirkend hätte fast jede Installation nach dem Update mit „überfällig“
  überflutet; 120 Tage zeigen, was noch aussteht.
- **Neue Werte brauchen ihre Beispiele in jedem Paket.** Eine neue Aktion im
  Verlauf und ein Test „jede Aktion in jedem Haushalt“ entstanden parallel —
  erst der gemeinsame Stand zeigte den Widerspruch.
- **Ein Testprozess ist keine Anfrage.** Über 1000 Tests sammelt PHPUnit
  Speicher an; das Limit dafür steht jetzt in der Testkonfiguration, die
  Anfrage selbst bleibt nachweislich unter 128 MB.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

[#34]: https://github.com/Bingerminger/energietracker/issues/34

---

## [3.4.0] — 2026-10-13 — Klar und sicher

MINOR-Release ohne Schemaschritt (bleibt 1.8.0): Die App wird für alle im
Haushalt lesbar, aufgeräumt und sicherer — auch ohne Internet. **N1019** Hilfe
auf dem Server, **N1020** Sicher im Haushalt, **F1025** Jahresbericht für alle,
**F1024** Erledigt mit Verlauf, **F1026** Schaubilder in zweiter Fassung,
**N1021** Aufgeräumte Oberfläche. API, CSV-Format 1, Backup-Format 3.0 und der
Home-Assistant-Ingest wachsen additiv; entfernt wird nur der Import alter
v0.9.0-Backups (Stabilitätsklasse C).

### ⚠️ Für bestehende Installationen

- **v0.9.0-Backups:** Der Import entfällt. Wer noch eines hat: v3.3.0
  installieren, dort migrieren, dann auf 3.4.0 aktualisieren.
- **Proxy-Anmeldung:** Unter Home-Assistant-Ingress gelten nur noch die vom
  Supervisor gesetzten Kopfzeilen; hinter einem anderen Proxy legt
  `ET_PROXY_USER_HEADER` die eine Kopfzeile fest, die zählt. Ohne Einstellung
  bleibt das bisherige Verhalten, der neue Sicherheits-Check unter Zugriff
  rät dann zur Einstellung.
- **Größere Uploads:** Anfragen sind standardmäßig auf 8 MB begrenzt, nur
  Backup-Import, Belege und Datei-Importe dürfen größer sein (bis 256 MB).
  Wer Apache selbst betreibt, findet die Entsprechung in der Doku.
- **Docker:** Das Image läuft auf PHP 8.5, PHP ist im Container nur noch
  intern erreichbar, und das Image enthält jetzt die Doku (rund 7 MB mehr).
- **Beispielhaushalt „Eigenheim mit Wärmepumpe und PV“:** Der Hausspeicher
  entlädt nicht mehr ins Auto; Bezug, Einspeisung, Speicherwerte und
  Abschläge des Beispiels ändern sich.
- **Autarkie mit Speicher korrigiert:** Speicherverluste zählen nicht mehr
  als selbst genutzter Strom, Netzladung bleibt Netzstrom. Ohne Speicher
  ändert sich nichts; mit Speicher sinkt der Wert meist um rund einen
  Prozentpunkt (auch `summary.pv.autarky_pct_ytd`).
- **Vertragsstatus:** „VERGANGEN“ heißt jetzt „BEENDET“; ein abgelaufener,
  weiterlaufender Vertrag heißt in beiden Listen „VERLÄNGERT“.
- **Erinnerungen an Verträge:** Ein lückenlos anschließender Folgevertrag
  erledigt Kündigungsstichtag, Vertragsende, Preisgarantie und Preiserhöhung
  des Vorgängers von selbst. Weiterlaufende und unbefristete Verträge haben
  keinen täglich wandernden Stichtag mehr — wer den Kalender abonniert oder
  `/api/summary` in Home Assistant nutzt, sieht dort entsprechend weniger
  Termine.
- **Backup:** Der neue Verlauf erledigter Hinweise reist im Backup mit, samt
  den Namen der Personen als Momentaufnahme.

### Added

- **Hilfe auf dem Server (N1019):** Das Handbuch (Deutsch und Englisch) kommt
  vom eigenen Server in der Fassung dieser Version und öffnet in der App
  (`#/help/doc/…`) — mit Inhaltsverzeichnis, Umschalter Deutsch/Englisch und
  Bildern; Tabellen und Code scrollen am iPhone in sich, gelesene Seiten gehen
  offline, auch in der öffentlichen Demo. Die übrigen Oberflächensprachen
  lesen die englische Fassung mit einem Hinweis. Alle sieben Anwendungsfälle
  stehen als Kurztext in sieben Sprachen in der Hilfe, je mit Sprung in den
  Abschnitt des Handbuchs. Ein eigener Markdown-Renderer ohne Abhängigkeit
  zeigt die Seiten; er escaped alles und lässt nur erlaubte Links und Bilder
  zu. Neue Routen `GET /api/docs?path=…` und `GET /api/docs/asset` liefern nur
  Dateien aus einer Freigabeliste, mit Anmeldung, falls eingeschaltet. Nach
  GitHub führen nur noch Fehlermeldung, Projektseite und Quellcode der
  Version.
- **Jahresbericht für alle (F1025):** Das PDF ist neu für Leser ohne
  Technikhintergrund — „Das Wichtigste“ mit großen Zahlen, Drei-Jahres-Linien,
  vier Ampeln (immer mit Symbol und Wort) und den drei wichtigsten Aufgaben;
  „Was hat sich gelohnt“; „Was ist zu tun“; Fristen und Termine; Geld; je
  Verbrauchsart eine Seite; Themenseiten Sonnenstrom und Speicher,
  Wärmepumpe, E-Auto, günstige Stunden und Mietwohnung (nur mit Daten); ein
  kleines Wörterbuch. Die Monatstabellen stehen auf Wunsch als Anhang
  „Zahlen im Detail“ (`?detail=1`).
  - **Handlungsempfehlungen** mit Priorität, Frist und Betrag — Beträge nur
    aus eigenen Ablesungen und Vertragspreisen, gekennzeichnet als gemessen,
    hochgerechnet oder Rechenbeispiel; was nicht zum Berichtsjahr gehört,
    steht im Kasten „Stand heute“.
  - **Grafiken** als PDF-Vektoren ohne Bibliothek: Monatsbalken mit Vorjahr,
    Saldo-Linie, Effizienzskala, Ampeln, Zeitstrahl, Energiefluss; Farben aus
    der Farbtabelle der Verbrauchsarten, für den Druck abgedunkelt.
  - **Barrierearm:** Fließtext ab 10 pt, Fußzeile „Seite x von y“,
    Dokumenttitel, Sprache und Lesezeichen im PDF; die Druckansicht zeigt
    dasselbe als HTML.
  - **Sprache und Teilbericht per Link:** `?lang=` und `?utilities=`; der
    PDF-Link der Oberfläche entsteht in der Sprache des Geräts.
  - Neue Anleitung [Jahresbericht lesen](docs/anleitungen/jahresbericht-lesen.md)
    mit einem Rezept, wie Home Assistant den Bericht verschickt.
- **Sicherheits-Check (N1020)** unter Einstellungen → Zugriff und System:
  Anmeldeart, Proxy-Kopfzeile, Hostliste und ein Selbsttest, ob `data/` vom
  Webserver gesperrt ist. **„Überall abmelden“** beendet die Sitzungen einer
  Person auf allen Geräten (`POST /api/session/logout-everywhere`).
- **Hostliste in der Oberfläche:** Verwalter tragen unter Zugriff ein, unter
  welchen Namen die App erreichbar ist (`allowed_hosts`, zusätzlich zu
  `ET_ALLOWED_HOSTS`); der aktuelle Name muss dabei sein, aussperren geht
  nicht.
- **Energiefluss im Haus neu (F1026):** kreuzungsfrei — Sonne oben, Netz
  links, Speicher rechts, Haus unten, darunter Wärmepumpe, Wallbox und
  Übriges; Werte nur in den Kreisen, Ringe für Herkunft und Verbleib, Bänder
  nach Menge, Punkte mit gleichem Tempo und Dichte nach Menge; Jahr und Monat
  umschaltbar mit Übergang an Ort und Stelle; ein Tippen auf Sonne, Netz,
  Speicher oder Haus hebt dessen Flüsse hervor. „Bewegung reduzieren“ zeigt
  das ruhige Endbild; Screenreader bekommen die Flüsse als Liste.
- **Vertrag auf einen Blick** zeigt jetzt Mindestlaufzeit, Preisgarantie und
  Folgevertrag.
- **Blättern in langen Listen (N1021):** ab 51 Zeilen, 25/50/100 je Seite,
  je Gerät gemerkt; Filter „Nur auffällige“. Ablesungen und Zeiträume zeigen
  „N in Jahr · M gesamt“ und haben die Jahreswahl samt „Alle Jahre“ in der
  Karte.
- **API (additiv):** `phase` (`future`, `current`, `renewed`, `past`,
  `shadow`) und `values_on` an den Vertragsantworten, `phase` auch an
  `contract-status`; `contract-status` zusätzlich `min_term_end`,
  `price_guarantee_until`, `auto_renews`; `pv-summary` je Monat und Jahr mit
  `battery`, `heat_pump_kwh`, `ev_charger_kwh` und `flow`.
- **Unterstützen (GitHub #28):** Einstellungen → System führt zu Buy Me a
  Coffee; dazu ein Abschnitt im README und der „Sponsor“-Knopf auf GitHub.
- **Erledigt mit Verlauf (F1024):** Hinweise lassen sich abhaken — Haken bei
  „Zu tun“ und bei den Terminen, ein kleiner Dialog mit Datum
  (rückdatierbar), Notiz und Beleg, bei einer Kündigung „gekündigt,
  verlängert sich nicht“, Rückgängig im Hinweis. Neuer Tab **Hinweise →
  Erledigt** (ab „Erfahren“): wer was wann erledigt hat, nach Monaten, mit
  Filter nach Person, Zeitraum und Bereich; automatische Einträge nennen
  ihren Grund (Folgevertrag, Ablesung, Lieferung, Nebenkostenabrechnung;
  Home Assistant und evcc als Integration); Rückgängig streicht durch statt
  zu löschen, Notizen lassen sich nachtragen. Verwalter stellen die
  Aufbewahrung ein (`activity_keep_months`, Standard 60 Monate) und leeren
  den Verlauf. Einwand- und CO₂-Erstattungsfrist sowie Preiserhöhungen sind
  jetzt abhakbar und stehen unter „Zu tun“. Beim Löschen einer Person kann der
  Verwalter ihren Namen im Verlauf durch „ehemalige Person“ ersetzen. Neue
  Anleitung [Hinweise erledigen](docs/anleitungen/hinweise-erledigen.md).
- **API (additiv, Klasse C):** `POST /api/agenda/done`, `GET`/`DELETE
  /api/activity`, `POST /api/activity/{id}/undo`, `PATCH /api/activity/{id}`;
  Agenda-Ereignisse mit `occurrence`, `can_mark_done`, `done`, `title_key`;
  `contract-status` mit `successor`; `reminders/{id}/done` und `dismiss`
  antworten zusätzlich mit `activity_id`.

### Changed

- **Doku-Links** in Hilfe, Home Assistant, Einrichtung, Personen, evcc,
  Flexibilität und Jahresbericht öffnen das Handbuch in der App statt GitHub.
- **Sitzung** gleitet: 30 Tage ab der letzten Nutzung statt ab der Anmeldung.
- **Docker:** PHP 8.5 im Image und in der CI-Matrix (GitHub #27); das Image
  enthält `docs/` und `CHANGELOG.md`; ein gehärtetes Compose-Beispiel steht
  in der Doku, die CI startet das Image so; ein wöchentlicher Neubau des
  neuesten Release-Tags mit Image-Scan hält die Basis aktuell.
- **PDF-Schreiber** misst Text mit den echten Breiten der Standardschriften;
  auch CO₂-Anschreiben und Ladestrom-Nachweis brechen damit sauber um.
- **Verträge rückwärts durch die Zeit (N1021):** Kosten → Verträge und
  „Verträge & Abschläge“ der Verbrauchsart zeigen eine Reihenfolge —
  Zukünftig · Aktuell · Beendet (ab drei eingeklappt) · Angebote zum
  Vergleich mit Verweis auf den Tarifvergleich; der Gruppenvertrag ist
  eingereiht, Sonderzahlungen stehen neueste zuerst. Die Karten nennen die
  heute gültigen Werte (Arbeitspreis, Grundpreis, Abschlag), die Zählungen
  erst ab „Experte“. Im Vertragsdialog stehen die Preiszeilen neueste oben,
  „+ Zeile“ fügt oben ein.
- **Rechnung prüfen:** ein Zeitraum „bis einschließlich“ für Prüfen und
  Erfassen; „Rechnung des Versorgers erfassen (optional)“ steht eingeklappt
  unter dem Ergebnis.
- **Ein Formularraster für alle Dialoge (N1021):** sechs Spalten, Breite nach
  Inhalt (Datum und Zahl schmal, Text breit, Notiz über die volle Breite), am
  iPhone zwei Spalten; Beschriftung, Feld und Hinweis einer Zeile stehen auf
  gleicher Höhe. Zusammengehörige Felder stehen in einem Kasten mit
  Überschrift und eigener Feldfläche, auch im Dunkelmodus. Zeilenlisten
  (Preise, Boni, Sonderzahlungen, Zeitfenster, Posten) folgen einem Muster
  — Datum | Betrag | Zusatz | ✕ —, beschriftet nur über der ersten Zeile.
  Steuerelemente sind 36 px hoch, bei Touch 44 px.
- **Vertragsdialog** in der Reihenfolge einer Rechnung: Vertrag → Laufzeit
  und Kündigung → Preise → Netzentgelt § 14a → Boni → Sonderzahlungen →
  Erlöse → Notizen. Im **Zählerdialog** stehen Rolle und Erfassung oben.
- **Einstellungen:** alle Karten im Raster, oben bündig, schmale
  nebeneinander, breite am Seitenende; „Aktive Verbrauchsarten“ ist schmal
  mit Kästchen in Spalten; Home Assistant und „Anmeldung & Zugriff“ sind je in
  zwei Karten geteilt.
- **Darstellung (Hell/Dunkel):** Das Symbol zeigt, was gilt (☀️/🌙), ein „A“
  markiert „wie das System“, und jeder Klick meldet kurz den neuen Zustand —
  vorher sah der Schritt auf „wie das System“ wie ein wirkungsloser Klick aus.
- **Folgevertrag statt Erinnerung:** Schließt ein Folgevertrag lückenlos an,
  entfallen Kündigungsempfehlung, Hinweise der Auswertung und „Kündigen
  bis“; die Übersicht zeigt „Folgevertrag … ab …“, mit Lücke nennt die
  Erinnerung die Lücke. Weiterlaufende und unbefristete Verträge heißen in
  der Übersicht „Jederzeit kündbar“.
- **Kalender:** Erledigtes behält seine UID, bekommt „✓ “ und keine
  Vorab-Erinnerung; `/api/summary` zählt Erledigtes nicht mehr.
- **Ausblenden einer Kündigungsempfehlung** hält mindestens bis zur Frist
  („Bis … ausblenden“).

### Removed

- **Import von v0.9.0-Backups** samt Routen `POST /api/migration/v09/*`,
  Karte in den Einstellungen und Anleitung.

### Security

Beschrieben nach Klasse, nicht nach Schritten. Gefunden bei einer eigenen
Sicherheitsprüfung; Hinweise bitte weiter wie in [SECURITY.md](SECURITY.md).

- **Rechteausweitung im Proxy-Modus** über selbst gesetzte Benutzer-
  Kopfzeilen geschlossen.
- **Fehlende Rollenprüfung** beim Import alter Backups — die Funktion
  entfällt; Snapshots löschen dürfen nur noch Verwalter.
- **Docker:** PHP-FPM ist im Container nur noch über 127.0.0.1 erreichbar;
  die CI prüft das.
- **Sperre nach Fehlversuchen** je Gerät und je Name statt für den ganzen
  Haushalt, dazu eine Notbremse; die Antwortzeit der Anmeldung verrät nicht
  mehr, ob ein Name existiert.
- **Schutz gegen DNS-Rebinding** per Hostliste in der Oberfläche.
- **Verfügbarkeit:** Anfragekörper werden erst nach der Anmeldung und nur bis
  zur Größengrenze gelesen (413); Aufrufe fremder Dienste halten die
  Schreibsperre nicht mehr, die Sperre hat eine Frist (503 mit Retry-After).
- **Apache:** Der Schutz von `data/` greift auch ohne mod_rewrite.
- **Abmelden** leert die zwischengespeicherten Daten wieder vollständig
  (Rückschritt aus v3.1.0).
- **CSV-Export:** Formelschutz für alle Zellen außer Zahlen; Kennungen werden
  beim Anlegen und im Backup geprüft. Werte in der Home-Assistant-Vorlage
  sind gequotet.
- **Verbindungen nach außen** begrenzt (Protokoll, Weiterleitungen,
  Antwortgröße); Link-local-Adressen zählen nicht mehr als Heimnetz.
- Der Hostname des Containers geht nur noch an den vertrauenswürdigen Proxy;
  Speicherpfade werden lexikalisch geprüft; Katalogtexte dürfen nur noch
  `strong`, `em` und `code` enthalten.
- **Lieferkette:** fremde GitHub-Actions per Commit-Hash, ausdrückliche Rechte
  je Workflow, Dependabot auch für Composer.

### Fixed

- **Jahresbericht:** Text lief über den rechten Rand; „-0“ in
  Prozentspalten; „Jahresverbrauch“ über PV und Speicher; Temperatur und
  Gradtage bei Strom, Wasser und PV; „0,00 €“ bei Subzählern, Wärmemenge und
  Nebenkosten (jetzt erklärt, bei Miete der Betrag nach den Mietpreisen);
  Empfehlungen aus anderen Jahren; „keine offenen Empfehlungen“ trotz
  Terminen; Spaltenköpfe im Ladestrom-Nachweis; „Abschlag 0 €“ als
  Vorschlag.
- **Wasser** wird nicht mehr zum Tarifwechsel empfohlen — auch nicht in den
  Empfehlungen der App.
- **Rechnung prüfen** über Kosten → Rechnung prüfen zeigte keine
  Verbrauchsliste: Die Seite rechnete nur mit einem Zeitraum in der Adresse.
  Jetzt rechnet sie auf beiden Wegen sofort, mit der letzten abgeschlossenen
  Abrechnungsperiode nach dem Stichtag der Art; ein Wechsel von Art oder
  Zähler behält den Zeitraum.
- **Ablesungen:** „43 Ablesungen“ im Kopf, aber 10 in der Liste — die Zahl
  galt für alle Jahre, die Liste für das gewählte. Jetzt steht beides da.
- **Saldo-Karte** zeigte bei überlappenden Verträgen den abgelösten älteren.
- **Energiefluss:** Linien kreuzten sich mit Speicher, Zahlen lagen
  übereinander; Sonne→Haus lieferte mehr, als erzeugt wurde; in
  unvollständigen Jahren fehlte der Fluss Sonne→Haus.
- **Vertrag auf einen Blick:** verlängerte Verträge zeigten ein vergangenes
  Ende, unbefristete einen Kündigungsstichtag „heute“, ein verpasster
  Stichtag wurde trotzdem als Frist genannt, Beschriftungen überlappten, und
  „heute“ lag nachts einen Tag daneben.
- **Geld- und Wetterbild:** Prozentzahlen liefen über den Rand, Legende und
  Beschriftungen überlappten in einigen Sprachen.
- **Überlappende und schwebende Felder** in Vertrags- und Zählerdialog,
  Checkbox-Texte in Versalien, schwebende ✕-Knöpfe, „+ Zeile“ über die volle
  Breite und das tiefer sitzende Feld im Zählertausch.
- **„Angebot erfassen“** zeigte Aufschlag und Umsatzsteuer des dynamischen
  Tarifs auch ohne dynamischen Tarif — `hidden` wirkt jetzt überall.
- **§ 14a Modul 3:** „von“ und „bis“ werden gleich eingegeben; „6“ oder
  „1530“ wird zu 06:00 bzw. 15:30.
- **Wasservertrag** scrollte am iPhone seitlich.
- **Wandernder Kündigungsstichtag:** Weiterlaufende und unbefristete
  Verträge erzeugten jeden Tag einen neuen „letzten Tag für die Kündigung“ in
  Agenda, Kalender und Home Assistant (`summary.contract.cancel_by` = heute).
- **Ausgeblendete Kündigungsempfehlungen** kamen vor dem Stichtag zurück.
- **Ein angelegter Folgevertrag** ließ alle Erinnerungen des Vorgängers
  stehen.

### Migration

Kein Schemaschritt. Neue Einstellungen (`allowed_hosts`, `activity_keep_months`)
haben Voreinstellungen; neue Umgebungsvariablen `ET_PROXY_USER_HEADER` und
`ET_LOCK_WAIT_S` sind optional.

### Tests

- Neue PHPUnit-Klassen: `DocsServiceTest`, `DocsEndpointTest`,
  `HouseholdSecurityTest`, `HouseholdHardeningTest`, `ContainerHardeningTest`,
  `PdfWriterTest`, `ReportAdviceServiceTest`, `ReportModelServiceTest`,
  `ContractPhaseTest`, `ContractPhaseEndpointTest`, `ContractStatusTimelineTest`,
  `ActivityServiceTest`, `ActivityAccessTest`; erweitert u. a.
  `PvSummaryServiceTest`, `PersonaDemoTest`, `WebrootRulesTest`, `IngressTest`.
- Neue Node-Suiten: `docs.test` (jede Handbuchseite, Angriffs-Payloads),
  `cache-names.test`, `poisoned-render.test` (präparierte Daten über alle
  Ansichten), `lists.test`, `explainer.test` (Geometrie, Bilanz, 7 Sprachen),
  `forms.test` (Formularraster).
- Die Testwerkzeuge laufen parallel auf eigenen Ports (`ET_TEST_HOST`,
  `ET_DEMO_PORT`).
- 813 Testmethoden (+118). 265 Gegenproben, alle rot.

### Lessons Learned

- **Parallel bauen heißt sorgfältig zusammenführen.** Sechs Pakete entstanden
  in getrennten Arbeitskopien; beim Zusammenführen blieben einmal
  Konfliktmarker in der CI-Datei stehen, weil nur das Ende der Merge-Ausgabe
  gelesen wurde. Seitdem wird nach jedem Zusammenführen das ganze Repo nach
  Markern durchsucht und die Liste der offenen Dateien geprüft.
- **Eine Formel an zwei Stellen braucht eine gemeinsame Probe.** Die Autarkie
  rechnen Server und Schaubild; beide prüft jetzt dieselbe Datei mit
  Beispielfällen.
- **Ein Stichtag „heute“ ist kein Stichtag.** Weiterlaufende Verträge meldeten
  jeden Tag eine neue Frist; Kalender und Home Assistant zeigten sie als
  Termin. Eine Erinnerung braucht ein festes Datum oder gar keins.
- **Ausblenden muss überall wirken.** Eine Formularregel mit `display:flex`
  übersteuerte `hidden`; Felder des dynamischen Tarifs standen sichtbar
  daneben. Eine globale `[hidden]`-Regel ersetzt sieben Einzelflicken.
- **Vertrauen in Kopfzeilen braucht einen Filter davor.** Eine
  Benutzer-Kopfzeile ist nur so vertrauenswürdig wie der Dienst, der sie
  setzt und fremde entfernt.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

## [3.3.0] — 2026-10-12 — Was Flexibilität wert ist

MINOR-Release mit Schemaschritt: **F1021** rechnet nach, was das Verschieben
von Verbrauch gebracht hat — Wallbox, Wärmepumpe und Speicher gegen den
Börsenpreis je Viertelstunde, dazu das zeitvariable Netzentgelt nach § 14a
EnWG (Modul 3). Gesteuert wird weiter außerhalb (evcc, Home Assistant, der
Speicher selbst); der Energietracker misst nach. **Schema 1.7.0 → 1.8.0**
(neuer Datentopf für Viertelstundenreihen). API, CSV-Format 1, Backup-Format
3.0 und der Home-Assistant-Ingest wachsen additiv; nichts entfällt.

### ⚠️ Für bestehende Installationen

- **Schemaschritt 1.8.0:** Der erste Aufruf nach dem Update legt
  `data/intervals.json` an (leerer Index) — mit Sicherung vorher wie bei jedem
  Schritt. Bestehende Daten bleiben unverändert.
- **Neue Seite nur für Experten:** „Flexibilität“ unter Auswertungen erscheint
  in der Stufe Experte; nach einem Update steht die Installation dort ohnehin.
- **Home Assistant:** Die Vorlage in den Einstellungen schickt jetzt
  `"timestamp"` mit; die Automatisierung bleibt bei einem Push am Tag. Für
  Viertelstunden kommt eine zweite Automatisierung alle 15 Minuten dazu
  ([Anleitung](docs/anleitungen/home-assistant.md)). Wer die alte Vorlage
  behält, verliert nichts — der Tageswert kommt weiter an.
- **Docker:** Die Beispielhaushalte bringen ein Jahr Viertelstunden mit und
  wachsen zusammen auf rund 2,2 MB.

### Added

- **Flexibilität bewerten (F1021):** neue Seite „Flexibilität“ je Jahr.
  - **Je Stromzähler mit Viertelstunden:** kWh gesamt, davon in günstigen
    Viertelstunden (Börsenpreis unter dem Monatsmittel) und bei negativem
    Preis; eigener Durchschnittspreis (nach Verbrauch gewichtet) gegen das
    Börsenmittel, **Profilfaktor** = eigener ÷ Börsenmittel (unter 1: mehr in
    günstigen Zeiten) und der Vorteil in Euro — nur der Börsenanteil, ohne
    Steuern, Umlagen und Netzentgelte. Aufklappbar je Monat.
  - **Speicher** (Zähler mit Rolle Laden/Entladen): geladen und entladen zu
    welchem Börsenpreis — der Wert der Verschiebung.
  - **Modul 3:** Zeitfenster mit eigenem Netzentgelt je Quartal am Vertrag
    (`grid_tou`, Expertenfeld im Vertragsdialog); die Seite rechnet die
    Ersparnis gegen das Standard-Netzentgelt aus den eigenen Viertelstunden.
  - Gerechnet wird nur über Viertelstunden, für die Verbrauch und Preis
    vorliegen; die Abdeckung steht jeweils dabei.
- **Viertelstundenreihen:** je Zähler und Jahr eine Reihe mit 35 040
  Viertelstunden (Schaltjahr 35 136), Jahresgrenzen in der Zeitzone der
  Installation. Drei Quellen:
  - **Home Assistant:** `POST /api/ingest` nimmt optional `timestamp` (ISO 8601
    mit Zone). Die Differenz zum vorigen Stand verteilt sich anteilig auf die
    Viertelstunden dazwischen; nach mehr als sechs Stunden Pause, bei
    fallendem, doppeltem oder älterem Stand wird nichts verteilt. Ein als
    unplausibel markierter Stand zählt nicht.
  - **Netzbetreiber-Portal:** Der Import von Lastgängen behält bei einem Takt
    von 15, 30 oder 60 Minuten auch die Viertelstunden; die Antwort nennt
    `intervals` (Takt, Zahl).
  - **Börsenpreise:** „Börsenpreise … von SMARD laden“ holt den Day-Ahead-Preis DE-LU je
    Viertelstunde eines Jahres von SMARD (Bundesnetzagentur | SMARD.de,
    CC BY 4.0) — nur auf Knopfdruck. Vor dem 1. Oktober 2025 gab es
    Stundenprodukte; dann gilt derselbe Wert für alle vier Viertelstunden.
- **Dynamik-Check mit eigenem Lastgang:** Liegen für einen Monat mindestens
  90 % der Viertelstunden mit Verbrauch und Preis vor, rechnet der dynamische
  Schattentarif mit dem nach Verbrauch gewichteten Börsenpreis statt dem
  einfachen Monatsmittel. Der Tarifvergleich nennt, für wie viele Monate
  (`dynamic_profile_months`).
- **Neue Routen:** `GET /api/flexibility?year=`, `GET /api/intervals`,
  `DELETE /api/intervals/{id}`, `POST /api/market-prices/sync-smard-intervals?year=`.
  Neue Fehlercodes `errors.flexibility.yearInvalid`,
  `errors.intervals.notFound`, `errors.ingest.timestampFormat`,
  `errors.contract.gridTouInvalid`,
  `errors.marketPrices.syncQuarterHoursFailed`.
- **Glossar:** „Profilfaktor“ in allen sieben Sprachen; neue Anleitung
  [Flexibilität bewerten](docs/anleitungen/flexibilitaet.md).
- **Beispielhaushalt „Eigenheim mit Wärmepumpe und PV“:** ein Jahr
  Viertelstunden für Haushalt, Wärmepumpe, Wallbox und Speicher, echte
  Börsenpreise je Viertelstunde 2025 (SMARD, CC BY 4.0) und ein Vertrag mit
  Modul-3-Zeitfenstern. Die Zeitfenster und ihre Preise sind erfunden.

### Changed

- **Backup:** Die Viertelstundenreihen reisen im Backup mit (Topf
  `intervals`, Dateien in `interval_files`). Bringt ein Backup den Topf mit,
  werden beim Einspielen Reihen entfernt, die es nicht kennt; ein älteres
  Backup ohne den Topf lässt die Reihen stehen (Teil-Restore wie bisher). Wie
  jedes Backup mit neuerem Schema lässt sich eines aus 3.3.0 nicht in eine
  ältere Version einspielen.
- **Home-Assistant-Vorlage** mit `"timestamp": "{{ now().isoformat() }}"`.
- **Zeitreihen-Import:** Die Vorschau nennt die Werte je Viertelstunde.
- **Speicherung:** Viertelstundenreihen werden kompakt geschrieben (bis zu rund
  250 KB je Reihe und Jahr), alle übrigen Dateien weiter eingerückt.

### Migration

Schema **1.7.0 → 1.8.0**: legt `intervals.json` an (`{"series": {},
"samples": {}}`). Die Reihen selbst liegen unter `data/intervals/` und
entstehen erst mit dem ersten Viertelstundenwert. Der Schritt ändert keine
bestehenden Daten.

### Tests

- Neue Testklassen `IntervalServiceTest` (Migration, Zeitumstellung,
  Zählerstände, Backup, Portal-Import, Ingest, SMARD) und `FlexibilityTest`
  (Verschiebung, Speicher, Modul 3, Validierung, gewichteter Börsenpreis).
- Render-Test der Seite „Flexibilität“; Stufen- und Demo-Klicktest kennen sie.
- 695 Testmethoden (+16). 22 Gegenproben, alle rot.

### Lessons Learned

- **Eine Viertelstunde ist eine Ortszeit.** Ein Jahr hat 35 040 Viertelstunden
  in UTC gezählt, aber der Monat und die Uhrzeit eines Zeitfensters hängen an
  der Zeitzone — zweimal im Jahr fehlen oder doppeln sich vier davon.
- **Ein Zählerstand ohne Zeitpunkt ist ein Tageswert.** Erst der Zeitstempel
  aus Home Assistant macht aus Ständen einen Lastgang; ohne ihn bleibt alles,
  wie es war.
- **Rechnen nur mit Abdeckung.** Eine Ersparnis aus der Hälfte der
  Viertelstunden sieht genauso genau aus wie eine aus allen; deshalb steht die
  Abdeckung neben jeder Zahl, und der Dynamik-Check fällt unter 90 % auf das
  Monatsmittel zurück.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

## [3.2.0] — 2026-10-09 — Leicht für jeden

MINOR-Release: Der Einstieg wird leicht, ohne dass Erfahrene etwas verlieren.
**F1019** Nutzungsstufen, **F1020** Schaubilder, **F1018** Einrichtungsassistent
mit vier Beispielhaushalten, **F1023** Personen im Haushalt und **F1022**
Ladevorgänge aus evcc. **Kein Schemaschritt** (bleibt 1.7.0). API, CSV-Format 1,
Backup-Format 3.0 und der Home-Assistant-Ingest wachsen additiv; nichts entfällt.

### ⚠️ Für bestehende Installationen

- **Es verschwindet nichts:** Nach dem Update steht die Installation auf der
  Stufe „Experte“ — die Oberfläche sieht aus wie bisher. Der
  Einrichtungsassistent erscheint nur beim allerersten Start einer neuen
  Installation, nicht nach einem Update.
- **Anmeldung mit Passwort:** Das bisherige Passwort gehört jetzt dem ersten
  Verwalter („admin“). Die Anmeldung ohne Namen funktioniert weiter, bis du
  Personen anlegst; danach fragt die Anmeldung nach dem Namen.
- **Proxy-Anmeldung:** Die erste Person, die der vorgeschaltete Dienst meldet,
  wird Verwalter; alle weiteren sind Mitglieder, bis ein Verwalter das ändert.
- **Docker:** Das Image enthält jetzt auch die Beispielhaushalte
  (`demo-data/personas/`, zusammen rund 1,2 MB).
- **CO₂-Kostenaufteilung (Mieter):** Wer unter v3.1.0 die CO₂-Kosten aus einer
  Versorgerrechnung eingetragen hat, bekam rund 19 % zu viel ausgewiesen (siehe
  „Fixed“). Ein damit erstelltes Anschreiben an den Vermieter bitte neu
  erzeugen.

### Added

- **Nutzungsstufen (F1019):** Einsteiger 🌱, Erfahren 🌿, Experte 🌳 — ein
  Umschalter in der Kopfleiste neben Tag/Nacht und eine Karte unter
  Einstellungen → Allgemein. Die Stufe bestimmt, was die Oberfläche zeigt,
  nicht was die App rechnet: API, Daten und Export sind in jeder Stufe gleich,
  ausgeblendete Formularfelder bleiben beim Speichern erhalten. Einsteiger
  sehen auf der Übersicht drei Antworten (Geld zurück? Mehr als im Vorjahr?
  Was ist zu tun?) mit einem Schaubild. Seiten über der Stufe öffnen mit einem
  Hinweis zum Hochstufen; die Übersicht schlägt eine höhere Stufe vor, wenn
  Daten da sind, die erst sie zeigt (Subzähler, Home Assistant, Wärmepumpe,
  Speicher, Wallbox) — abgelehnt bleibt abgelehnt. Einstellung `ui_level`.
- **Schaubilder (F1020):** „Wohin geht mein Geld“, „Energiefluss im Haus“,
  „Kälter oder mehr verbraucht“ und „Vertrags-Zeitstrahl“ — mit den eigenen
  Daten, als SVG mit CSS-Bewegung ohne Bibliothek, still bei „Bewegung
  reduzieren“, die Aussage als Text für Screenreader. Auf der Übersicht
  (Experte: eigener Abschnitt) und in der Verbrauchsansicht jeder Art.
- **Einrichtungsassistent und Beispielhaushalte (F1018):** Haushalt wählen →
  Verbrauchsarten → Erfahrung → eigene Daten oder Beispiel laden. Vier
  Beispielhaushalte über drei Jahre — Mietwohnung mit Heizwärme aus der
  monatlichen Verbrauchsinfo und Nebenkostenabrechnung, Eigentumswohnung mit
  Fernwärme, Eigenheim mit Gas, Eigenheim mit Wärmepumpe, PV, Speicher und
  Wallbox — dazu der bisherige Haushalt mit allen Arten als Schaufenster. Sie
  zeigen auch den Unterschied zwischen Fernwärme (eigener Liefervertrag) und
  Heizwärme (gemessen, bezahlt über die Miete oder als Wärmemenge der
  Wärmepumpe). In der GitHub-Demo mit Wahl des Haushalts. Einstellungen
  `setup_pending`, `setup_persona`; `POST /api/demo/import` nimmt `persona`,
  `GET /api/demo/status` nennt `personas`.
- **Personen im Haushalt (F1023):** eigene Personen mit Name und Passwort,
  im Proxy-Betrieb am gemeldeten Namen erkannt. **Verwalter** ändern den
  Zugriff (Personen, Schlüssel, Anmeldung), spielen Backups und
  Beispielhaushalte ein und tragen Netzadressen ein; **Mitglieder** erfassen,
  sehen alles und stellen ihre eigene Stufe und Sprache ein. Ein neues Passwort
  meldet die Person auf allen Geräten ab. Personen stehen in `auth.json`, nicht
  im Backup. Neue Routen `PATCH /api/session/me`,
  `POST /api/session/me/password`, `GET/POST /api/users`,
  `PATCH/DELETE /api/users/{id}`; `GET /api/session` nennt zusätzlich
  `named_login`, `user`, `role`.
- **Ladevorgänge aus evcc (F1022):** den CSV-Export aus evcc hochladen (jede
  Sprache von evcc) oder — mit eingetragener Adresse — „Von evcc abrufen“, nur
  im eigenen Netz wie die Texterkennung. Je Vorgang Menge, Sonnenanteil und
  Preis laut evcc; die Zählerstände der Wallbox kommen gleich mit (aus ihrem
  Zähler oder aufsummiert). Vorschau zuerst, Wiederholen ersetzt statt zu
  verdoppeln. Karte in der Wallbox-Ansicht; neuer Backup-Topf `ev_sessions`,
  Einstellung `evcc_endpoint`, Routen `POST …/strom/meters/{id}/import-evcc`,
  `…/sync-evcc`, `GET /api/ev-sessions`.
- **Hilfe:** Anwendungsfälle in allen sieben Sprachen — „Fernwärme oder
  Heizwärme?“, „Steuern mit evcc oder Home Assistant“ (der Energietracker
  steuert nichts, er rechnet nach) und „Erst einfach, später alles“. Neue
  Anleitungen [Einrichten](docs/einstieg/einrichtung.md),
  [Personen im Haushalt](docs/anleitungen/benutzer.md),
  [Ladevorgänge aus evcc](docs/anleitungen/evcc.md).
- **Versorgerrechnungen bearbeiten** — bisher nur anlegen und löschen.

### Changed

- **Beispieldaten:** Der Haushalt „Eigenheim mit Wärmepumpe und PV“ bringt die
  Börsenstrompreise (Monatsmittel 2023–2026, Bundesnetzagentur | SMARD.de,
  CC BY 4.0) für den Dynamik-Check mit; Ladevorgänge werden wie Lieferungen
  bis heute fortgeschrieben.
- **README / Hilfe „Deine Daten“:** nennt den Abruf aus evcc im Heimnetz.

### Fixed

- **CO₂-Kosten laut Rechnung doppelt besteuert:** Der Lieferant weist den
  CO₂-Preisbestandteil mit Umsatzsteuer aus („zuzüglich einer auf diesen Betrag
  anfallenden Umsatzsteuer“, § 3 Abs. 3 CO2KostAufG). Die App las ihn als netto
  und schlug 19 % auf — Erstattung und Anschreiben lagen rund 19 % zu hoch.
  Jetzt gilt der Rechnungsbetrag als brutto.
- **Umsatzsteuer auf Gas und Fernwärme 10/2022–3/2024:** Gerechnete CO₂-Kosten
  nahmen immer 19 %; in dieser Zeit galten 7 % (§ 28 UStG) — auch für
  Heizwärme aus Gas oder Fernwärme. Jetzt je Monat, für
  das Jahr nach Verbrauch gewichtet; `GET /api/co2-costs` nennt je Zeile `vat`.
- **Dynamischer Tarif als Angebot mit künftigem Beginn** meldete „keine
  Marktdaten“: Die Monatspreise begannen erst mit dem Vertragsbeginn. Ein
  Schattenvertrag ist ein Preisblatt für den ganzen Zeitraum — jetzt auch der
  dynamische.
- **Ladestrom-Nachweis:** Lädt PV hinter dem Hauszähler, misst die Wallbox mehr
  als der Netzbezug; der Anteil am Grundpreis überstieg dann den ganzen
  Grundpreis. Jetzt höchstens 100 %.
- **Beispieldaten laden ersetzt den ganzen Haushalt** — Töpfe, die eine
  Demo-Datei nicht kennt, werden leer eingespielt statt stehen zu bleiben.
- **Rechtsangaben der Doku** gegen die Primärquellen geprüft (56 Aussagen,
  Stand 09.10.2026) und korrigiert, wo sie abwichen — darunter § 51 EEG
  (negative Preise erst ab dem Jahr nach dem Einbau des intelligenten
  Messsystems), Fristen der CO₂-Erstattung und die Umbenennung des GEG in
  Gebäudemodernisierungsgesetz (GModG) seit 29.07.2026.

### Migration

Kein Schemaschritt. Neue Einstellungsschlüssel (`ui_level`, `setup_pending`,
`setup_persona`, `evcc_endpoint`) haben Defaults; `ev_sessions.json` entsteht
beim ersten Import. Das Backup-Format bleibt 3.0; ältere Versionen ignorieren
den neuen Topf.

### Tests

- Neue Testklassen `HouseholdUsersTest`, `HouseholdAccessTest`,
  `EvccServiceTest`, `PersonaDemoTest`; erweitert `DemoServiceTest`,
  `DemoDataAlignerTest`, `DemoDataTranslatorTest`, `EvChargingReportTest`,
  `MarketPriceTest`, `FirstStartProfileTest`, `OutboundHostsTest`.
- Neue Node-Suite `tests/levels.test.mjs` (Stufen, Navigation, CSS,
  Schaubilder); der Demo-Klicktest geht jeden Beispielhaushalt in zwei Stufen
  durch.
- 679 Testmethoden (+40). 32 Gegenproben, alle rot.

### Lessons Learned

- **Eine Liste von Hand ist eine Liste, die veraltet.** `completePayload`
  zählte die Töpfe selbst auf und vergaß den ersten neuen; jetzt liest es
  `BackupService::TOP_POTS`.
- **Zustandslose Sitzungen brauchen eine Epoche.** Ein signiertes Cookie
  überlebt einen Passwortwechsel, wenn nichts an der Person sich ändert, das
  mitsigniert ist.
- **Beispieldaten sind Tests mit echten Fragen.** Der Haushalt mit Wallbox und
  dynamischem Angebot fand den Fehler im Dynamik-Check, den kein Unit-Test
  gesucht hatte.
- **Ausblenden statt abschalten** hält die Stufen billig: eine Mindeststufe je
  Seite und ein Attribut am Element, gerechnet wird immer alles.
- **Eine Rechtsprüfung ist eine Rechenprüfung.** Der Wortlaut „zuzüglich
  Umsatzsteuer“ entschied, ob ein Betrag brutto oder netto ist — und damit über
  19 % in jeder Erstattung.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

---

## [3.1.0] — 2026-10-07 — Für jeden Haushalt

MINOR-Release mit den letzten beiden Paketen des Gesamtreviews in einem
Schritt: **Paket G „International“** (Sprache pro Gerät, Terminologie,
CSV in der Landessprache) und **Paket H „Ökosystem und Ausbau“** (H1–H8:
Home Assistant liest mit, Belege und Offline-Erfassung, Mieter-Paket, CO₂-Preis,
Rechnungen für alle Arten, Strom mit Gruppenvertrag und Börsenpreisen,
Wärmepumpe und PV, Einordnung und Portal-Importe). Damit sind
[#15] (Nebenkosten für Mieter) und [#17] (Verträge je Zählergruppe) umgesetzt.
**Ein Schemaschritt 1.6.0 → 1.7.0**, der nur leere Töpfe anlegt. API,
CSV-Format 1, Backup-Format 3.0 und der Home-Assistant-Ingest wachsen additiv;
nichts entfällt.

### ⚠️ Für bestehende Installationen

- **Schema 1.7.0:** Beim ersten Start legt die Migration neue, leere Töpfe an
  (Liste unter „Migration“) und ändert keinen Datensatz. Ein Snapshot entsteht
  vorher wie bei jedem Schemaschritt.
- **Sprache pro Gerät:** Die Oberfläche folgt jetzt der Sprache, die du auf dem
  Gerät wählst (Einstellungen → Allgemein → „Sprache auf diesem Gerät“). Die
  bisherige Einstellung heißt „Standardsprache der Installation“ und gilt für
  neue Geräte, den PDF-Jahresbericht, CSV „local“, den Kalender und Home
  Assistant.
- **Eigener Webserver (Apache/nginx):** Mit Belegen werden Backups größer. Das
  Docker-Image erlaubt jetzt 256 MB je Anfrage (`post_max_size`,
  `upload_max_filesize`, nginx `client_max_body_size`), `memory_limit` 768 MB
  und `fastcgi_read_timeout` 310 s. Wer selbst betreibt, passt die Werte an
  ([Webserver](docs/betrieb/webserver.md)). Die Sperrliste umfasst jetzt auch
  `tools/`, `dist/` und `deploy/` — `.htaccess` erledigt das für Apache, eine
  eigene nginx-Konfiguration braucht die drei Verzeichnisse von Hand.
- **PHP ab 8.2** statt 8.4 (CI prüft 8.2, 8.3 und 8.4; das Docker-Image bleibt
  bei 8.4).
- **Zählerdialog:** Die Auswahl „Rolle“ ersetzt das Häkchen „Heizstrom
  (Wärmepumpe)“. Das Feld `heat_source` bleibt und wird mit `role` gleich
  gehalten.

### Added

**Sprachen (Paket G)**

- **Sprache pro Gerät (I18N-29):** Die Oberfläche schickt `X-ET-Language`;
  Reihenfolge Gerät → Standardsprache der Installation → `Accept-Language`.
  API-Antworten tragen `Vary: X-ET-Language, Accept-Language`. Das
  App-Manifest gibt es je Sprache (`GET /api/manifest?lang=`, I18N-30).
- **CSV in der Landessprache (I18N-10/11):** `?format=local[&lang=]` mit
  Kopfzeilen, Dezimal- und Feldtrenner, Datum und Ja/Nein der Sprache. Format 1
  bleibt Standard der API und ist eingefroren (Stabilitätsklasse A). Der Import
  liest ISO-Datum und Tag-vor-Monat in jeder Schreibweise, Kopfzeilen aus allen
  sieben Sprachen und jede eigene Export-Datei; Monat-vor-Tag wird nie
  umgedeutet (`errors.import.dateMonthFirst`).
- **Jahresbericht als Druckansicht (I18N-12):** `#/report/print?year=` in der
  Sprache des Geräts, Diagramme als SVG, „Drucken / als PDF sichern“.
  `GET /api/reports/yearly` liefert die Daten als JSON.
- **So heißt das auf deiner Rechnung (I18N-27):** `GET /api/countries` trägt
  `bill_terms` (Wortlaut der Rechnung je Land) und `comparison_portal`
  (amtliche Vergleichsportale in AT, FR, IT, ES, PT). ⓘ-Erklärungen und
  Glossar zeigen den Begriff, die Wechselentscheidung verlinkt das Portal.
- **Demo-Daten in der Sprache der Oberfläche (I18N-24):** Zähler, Tarife,
  Notizen und Termine des Beispielhaushalts werden beim Import übersetzt
  (`demo-data/translations.json`); Firmennamen, IDs und Zahlen bleiben.
- **Seite „Übersetzen und Sprachen“** mit Stilguide und Checklisten für eine
  neue Sprache und einen neuen Schlüssel.

**Home Assistant liest mit (H1)**

- **`GET /api/summary`** (`summary_version: 1`, Klasse A): Kennzahlen je
  Zähler (Saldo, Prognose, Tage seit Ablesung, Vertrag, Tank) für REST-Sensoren;
  die App erzeugt die passende YAML-Vorlage. Zugang mit API-Schlüssel `read`.
- **Agenda und Kalender-Abo:** `GET /api/agenda` bündelt alle Fristen und
  Termine — „Zu tun“ auf der Übersicht liest daraus. `GET /api/calendar.ics`
  (iCalendar, stabile UIDs, Vorwarnung) mit eigenem Schlüsselbereich
  `calendar`, der nur für das Abo gilt.
- **Stapel-Ingest:** `POST /api/ingest` nimmt bis zu 500 Stände auf einmal
  (Liste oder `{"readings": [...]}`), Antwort je Eintrag; das Einzelobjekt
  bleibt unverändert.
- **Ingress und Plattformen:** Betrieb unter Home-Assistant-Ingress (Proxy-
  Anmeldung erkennt `X-Remote-User-Name`/`-Id`), Vorlagen für Unraid, CasaOS
  und Umbrel unter `deploy/`. Anleitungen für den Kalender und für ioBroker,
  Node-RED und openHAB.

**Belege, offline, Foto (H2)**

- **Belege:** Fotos und PDFs an Ablesungen, Rechnungen und Abrechnungen
  (`/api/attachments`), geprüft am Inhalt, mit Speichergrenze
  `attachments_max_mb`. Im Backup als `attachment_files`
  (`?attachments=0` lässt sie weg), beim Import gegen SHA-256 geprüft.
- **Offline erfassen (FE-32):** Scheitert das Speichern am Netz, wartet der
  Stand im Browser und geht automatisch nach; `client_ref` verhindert doppelte
  Stände (Antwort 200 mit `duplicate: true`). Konflikte mit einem anderen
  Stand am selben Tag fragt die App nach.
- **Foto am Zähler (MKT-08):** „📷 Foto“ in „Zählerstände“, im Browser
  verkleinert, EXIF samt GPS entfernt.
- **Texterkennung im Heimnetz (MKT-08):** optional, aus per Standard. Ein
  eigener Bilddienst (Ollama oder OpenAI-kompatibel, z. B. LM Studio) liest den
  Stand vom Foto; die Adresse muss im eigenen Netz liegen
  (`errors.ocr.notLocal`), gespeichert wird nur nach Klick.

**Mieter-Paket (H3, F1008, [#15])**

- **Verbrauchsart „Heizwärme“ (`waerme`):** Wärmemengenzähler oder monatliche
  Verbrauchsinformation, mit Wetterbereinigung und Prognose wie bei Gas; CO₂
  über den eingestellten Energieträger als Näherung. Neun Verbrauchsarten.
- **Verbrauch je Zeitraum:** dritte Erfassungsart neben Zählerständen und
  Lieferungen (`capture: period`), Routen `…/periods`, CSV-Import und -Export,
  Vergleichswerte der Verbrauchsinfo (§ 6a HeizkostenV).
- **Zählerrollen:** Haushalt, Wärmepumpe, Wallbox; Kalt-, Warm-, Gartenwasser;
  Erzeugung, Speicher laden/entladen; Heizwärme, Wärmemenge der Wärmepumpe.
  Messende Rollen (Speicher, Wärmemenge der Wärmepumpe) zählen wie Subzähler
  nicht in die Summen.
- **Warmwasser-Wärme:** Wasserzähler mit Rolle „warm“ zeigen die Wärme nach
  § 9 HeizkostenV (2,5 × m³ × (t − 10)).
- **Mietverhältnis:** Vorauszahlungen, Preise, Umlagen und Zähler; Budget gegen
  die Nebenkostenvorauszahlung mit Risiko und passender Vorauszahlung;
  Nebenkostenabrechnungen erfassen und Preise übernehmen; Abrechnungs- und
  Einwendungsfrist in Agenda und Kalender. Hilfsrechnung, keine
  Nebenkostenabrechnung.

**CO₂-Preis (H4)**

- **CO₂-Preis im Brennstoff (CALC-27):** Ausweis nach BEHG-Standardfaktoren
  mit dem Preis je Jahr (Länderprofil DE, eigene Werte möglich), Karte in der
  Verbrauchsansicht, `GET /api/co2-costs`. Szenario in der Prognose
  (MKT-26).
- **CO₂-Kosten mit dem Vermieter teilen (MKT-15):** Stufe nach CO2KostAufG,
  Vermieteranteil für Etagenheizungen samt PDF-Anschreiben, Prüfung der
  Heizkostenabrechnung bei Zentralheizung, Frist zum Einfordern im Kalender
  (`co2_claim_deadline`). `GET /api/co2-split`,
  `GET /api/reports/co2-split.pdf`.

**Rechnungen, Fernwärme, Wechsel (H5)**

- **Rechnungsprüfung für Gas, Strom, Wasser und Fernwärme (UI-35, MKT-17):**
  Nachrechnung je Abschnitt; die Versorgerrechnung wird erfasst
  (`/api/utility/{u}/bills`), verglichen (`…/check`, Urteil „passt“ oder
  „prüfen“ mit Gründen) und als Sonderzahlung gebucht (`…/book`, einmal je
  Rechnung).
- **Fernwärme (CALC-31):** Anschlussleistung, Leistungs- und Messpreis mit
  Stichtagen fließen in die festen Kosten; Netzfaktor aus dem Vertrag für
  CO₂-Bilanz und CO₂-Preis.
- **Lieferantenwechsel (MKT-24):** MaLo- und MeLo-ID am Zähler (mit
  Prüfziffer), Karte „Für den Wechsel bereithalten“, Hinweis bei Laufzeiten
  über 24 Monate, Empfehlung bei einer gepflegten Preiserhöhung
  (Sonderkündigungsrecht).

**Strom (H6, F1017, [#17])**

- **Ein Vertrag für eine Zählergruppe:** `meter_group_id` statt `meter_id`,
  optional ein Arbeitspreis je Mitglied (HT/NT). Grundpreis, Abschläge und
  Boni trägt das erste Mitglied, damit jede Summe stimmt. Auswertungen der
  Gruppe unter `/api/utility/{u}/meter-groups/{id}/…`; eine Versorgerrechnung
  an einem Mitglied wird mit der ganzen Gruppe verglichen und in den
  Gruppenvertrag gebucht.
- **§ 14a EnWG, Modul 1 (MKT-13):** reduziertes Netzentgelt als Abzug von den
  festen Kosten.
- **Börsenstrompreise und Dynamik-Check (MKT-12):** Monatsmittel Day-Ahead aus
  einer SMARD-Datei oder auf Knopfdruck von SMARD (`/api/market-prices`);
  Schattenvertrag „dynamischer Tarif“ in der Wechselentscheidung. Monatspreise
  eines Vertrags lassen sich aus CSV importieren.
- **Ladestrom-Nachweis für den Dienstwagen (MKT-14):** je Monat nach
  Vertragspreis oder Pauschale, als JSON, CSV und PDF
  (`/api/reports/ev-charging`). Keine Steuerberatung.

**Wärmepumpe und PV (H7)**

- **Jahresarbeitszahl (MKT-18):** Wärmemenge gegen Strom der Wärmepumpe je
  Monat und Jahr, mit Feldtest-Vergleichswerten (`GET /api/heat-pump`).
- **PV (CALC-29, MKT-16):** Speicher (geladen, entladen, Verluste,
  Vollzyklen), Balkonkraftwerk mit angenommenem Eigenverbrauch, Amortisation,
  Hinweis zu § 51 EEG, eigener Vermeidungsfaktor, Gutschriften des
  Direktvermarkters am Einspeisevertrag.
- **Vorher/Nachher ohne Heizkurve:** Die Analyse-Zäsur vergleicht jetzt auch
  Strom, Wasser und PV (`method: seasonal_mean`).

**Einordnen und übernehmen (H8)**

- **Eigene Vergleichswerte (MKT-11):** Karte „Einordnung“ auf der Übersicht
  gegen selbst eingetragene Werte, mit Links auf Strom- und Heizspiegel
  (`GET /api/benchmarks/comparison`).
- **Zeitreihen aus Portalen (MKT-19):** Viertelstunden-, Stunden- oder
  Tageswerte von Netzbetreiber, Wechselrichter oder Wärmepumpe mit
  Spaltenzuordnung, Vorschau und Trockenlauf
  (`POST …/meters/{id}/import-series`); Zeitumstellung wird richtig gezählt.

**Wasser**

- **Schmutzwasser = Hauptzähler minus Abzugszähler (CALC-20):** neue Basis
  `trinkwasser_minus_abzug` mit `abzug_meter_ids`, z. B. für den Gartenzähler;
  die Prognose rechnet den Anteil je Monat.

### Changed

- **Sprache:** Terminologie nach einer Termbase (= Glossar), Anrede je Sprache,
  Typografie der Zielsprachen, Plural über CLDR-Regeln im Browser und auf dem
  Server, Bezeichnungen nicht mehr mitten im Satz (I18N-06/09/15/19/20/21).
  Die Kürzel der Rechnungsprüfung folgen der Sprache (en/fr/es/pt E/I,
  it/nl S/I, de unverändert S/E; I18N-08).
- **Fehlermeldungen übersetzt (I18N-14):** Wetterabgleich mit
  `archive_error_code`/`forecast_error_code`, beschädigte Datendatei; der Code
  bleibt gleich.
- **PDF:** Zeichensatz je Sprache (`format.pdfCharset`); eine Sprache ohne
  passenden Zeichensatz bekommt 422 `errors.report.pdfUnsupportedLanguage`
  statt falscher Zeichen.
- **„Zu tun“** kommt aus der Agenda — dieselben Regeln, eine Logik für
  Übersicht, Kalender und Home Assistant.
- **Service Worker:** Die Caches tragen den Pfad der Installation im Namen;
  die Selbstheilung räumt nur eigene Caches ab.
- **Demo-Daten:** erfundene Anbieter; der Gartenzähler ist Subzähler des
  Hauptzählers und Abzugszähler fürs Schmutzwasser.
- **Docker:** größere Upload- und Speichergrenzen (siehe oben).

### Fixed

- **Webserver-Sperrliste:** `tools/` und `dist/` (seit 3.0.0 im Repository)
  fehlten auf der Apache-Sperrliste; jetzt gesperrt wie `deploy/` und
  `requirements.txt`.
  `WebrootRulesTest` verlangt, dass jedes Verzeichnis außer `public/` auf der
  Liste steht.
- **Zwei Installationen auf einem Ursprung** (z. B. Test und Betrieb auf
  derselben NAS, oder Ingress): Der Service Worker der einen löschte die
  Caches der anderen.
- **Demo zählte den Gartenwasserzähler doppelt** (eigener Wurzelzähler mit
  eigenem Trinkwasserpreis, CALC-20).
- **Portugiesisch:** Pluralregeln nach pt-PT statt pt-BR.

### Deprecated

- `errors.billCheck.gasOnly` wird nicht mehr gesendet; eine Art ohne
  Rechnungsprüfung bekommt `errors.billCheck.unsupportedUtility`. Der Schlüssel
  bleibt bis zur nächsten Hauptversion im Katalog.

### Migration

Schema **1.6.0 → 1.7.0**, automatisch beim ersten Start, nur additiv:

- neue, leere Töpfe `attachments.json`, `tenancies.json`,
  `tenancy_statements.json`, `market_prices.json`;
- je Verbrauchsart `periods.json` und `bills.json`;
- die Verbrauchsart `waerme` mit leeren Grundtöpfen, ohne Standardzähler.

`data/instance.json` (Kennung der Installation für Kalender und Home Assistant)
entsteht beim ersten Aufruf und ist bewusst nicht im Backup. Das Backup-Format
bleibt 3.0; ältere Versionen ignorieren die neuen Schlüssel.

### Tests

- 31 neue Testklassen: `CatalogStyleTest` (Termbase, Anrede,
  Typografie, Satzbau, Kürzel), `CatalogUsageTest`, `HardcodedTextTest`,
  `PluralRulesTest`, `CsvFormatV1Test` (Golden Files), `CsvLocalFormatTest`,
  `PdfCharsetTest`, `DeviceLanguageTest`, `AgendaServiceTest`,
  `AgendaAccessTest`, `BulkIngestTest`, `IngressTest`, `DeployTemplatesTest`,
  `WebrootRulesTest`, `AttachmentServiceTest`, `BackupAttachmentRoundtripTest`,
  `ReadingClientRefTest`, `OcrServiceTest`, `OutboundHostsTest`,
  `PeriodCaptureTest`, `MeterRolesAndHeatTest`, `TenancyTest`, `Co2CostTest`,
  `BillServiceTest`, `GroupContractTest` (HT/NT: 964 € wie von Hand),
  `MarketPriceTest`, `EvChargingReportTest`, `HeatPumpAndPvTest`,
  `SeriesImportAndReferenceTest`, `WaterDeductionMeterTest`,
  `DemoDataTranslatorTest`; Basis `HttpServerTestCase` für HTTP-Tests.
- Neue Node-Suiten: `tests/plural.test.mjs`, `tests/hardcoded-text.test.mjs`,
  `tests/outbox.test.mjs`.
- Frontend-API-Shape 112/112, Browser-Render 218/218, Demo-Klicktest 46 Seiten
  ohne fehlende Antwort.
- 639 Testmethoden (+167). 57 Gegenproben, alle rot.

### Lessons Learned

- **Ein Schemaschritt für viele neue Töpfe** — leer anlegen, nichts umbauen;
  dann bleibt die Migration auch über acht Pakete hinweg trivial.
- **Messende Rollen gehören nicht in Summen.** Speicher und Wärmemenge einer
  Wärmepumpe messen etwas, das schon gezählt ist — wie ein Subzähler.
- **Die Doku-Beschreibung ist ein Code-Review.** Wer jede Antwort und jeden
  Fehlercode beschreiben muss, findet die Stellen, an denen der Code etwas
  anderes tut.
- **Erst die Lizenz der Daten, dann der Einbau.** Lastprofile und
  Spiegel-Tabellen blieben draußen; eigene Werte und Links tragen genauso.
- **Zeitreihen in UTC erzeugen** — ein Viertelstunden-Takt in Ortszeit
  überspringt die doppelte Stunde der Zeitumstellung.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

[#15]: https://github.com/Bingerminger/energietracker/issues/15
[#17]: https://github.com/Bingerminger/energietracker/issues/17

---

## [3.0.0] — 2026-10-07 — Frei zum Ausprobieren

MAJOR-Release ohne Bruch: Die Hauptversion markiert den **Lizenzwechsel zur
GNU AGPL v3.0 oder neuer**. Daten, Schnittstellen, CSV- und Backup-Format
bleiben unverändert, **kein Schema-Wechsel** (bleibt 1.6.0). Dazu kommt eine
**öffentliche Demo** auf GitHub Pages.

### ⚠️ Für bestehende Installationen

- **Lizenz:** Ab 3.0.0 gilt die [GNU AGPL v3.0 oder neuer](LICENSE). Für die
  eigene Installation ändert sich nichts — nutzen, ändern und weitergeben sind
  frei. Wer eine veränderte Fassung anderen als Netzdienst anbietet, muss auch
  deren Quellcode zugänglich machen. **Versionen bis 2.16.0 bleiben unter der
  MIT-Lizenz verfügbar**, unter der sie erschienen sind; alle Releases, Tags
  und Images bleiben bestehen.
- **Docker:** Wer `latest` zieht, bekommt ab jetzt die AGPL-Fassung; die Tags
  `2.16` und `2.16.0` bleiben beim letzten MIT-Stand.

### Added

- **Öffentliche Demo** unter <https://bingerminger.github.io/energietracker/>
  (Review MKT-22): die echte Oberfläche mit einem Beispielhaushalt, in allen
  sieben Sprachen (folgt dem Browser, umschaltbar), ohne Installation. Die
  Antworten berechnet der echte Server beim Bauen (`tools/build-demo.mjs`);
  `lib/demo-mode.js` beantwortet sie im Browser, Speichern ist abgeschaltet.
  Gebaut wird beim GitHub-Release und montags, damit die Daten bis heute
  reichen (`.github/workflows/pages.yml`).
- **Demo-Daten bis heute** (`DemoDataAligner`): „Mit Beispieldaten
  ausprobieren“ schreibt Zählerstände, Lieferungen und Temperaturen mit den
  Werten desselben Zeitraums im Vorjahr fort und legt die Termine relativ zu
  heute (einer ist fällig). Bis 2.16.0 endeten die Demo-Ablesungen im März
  2026.
- **Quellcode dieser Version:** Einstellungen → System verlinkt den Tag der
  laufenden Version (AGPL §13).
- **`CREDITS.md`** (mitgelieferte Bestandteile, Dienste, Datenquellen) und
  **`TRADEMARKS.md`** (genannte Produktnamen).

### Changed

- **Lizenz:** `LICENSE` (AGPL-Text, von GitHub erkannt), README-Abzeichen und
  -Abschnitt, `CONTRIBUTING` (Beiträge unter AGPL, ohne CLA), `composer.json`,
  Docker-Label `org.opencontainers.image.licenses`, Hinweis in der App in sieben
  Sprachen, FAQ „Was bedeutet die AGPL für mich?“.

### Fixed

- **Ein Test lief mit dem Kalender:** `TankModelTest` legte Tage relativ zu
  heute in ein jahreszeitliches Klima; seit dem 07.10.2026 lief der Tank darin
  leer, und die geprüfte Bilanz gilt nur für einen nicht leeren Tank. Der
  Ablauf ist jetzt kalenderfest, die Vorbedingung eine eigene Zusicherung.

### Migration

Keine. Schema bleibt 1.6.0.

### Tests

- `LicenseConsistencyTest` (neu, +4): Lizenztext, `composer.json`,
  Docker-Label, README-Abzeichen samt MIT-Hinweis bis 2.16.0, CONTRIBUTING und
  die Systemseite in sieben Sprachen mit Link auf den Versions-Tag.
- `DemoDataAlignerTest` (neu, +8): nichts Neues am Exporttag; Stände wachsen
  bis heute mit dem Verbrauch des Vorjahreszeitraums, auch über mehrere Jahre
  und über einen Zählertausch; Temperaturen lückenlos, Januar wie im Vorjahr;
  genau ein fälliger Termin; Lieferungen einmal je Jahr; 29. Februar ohne
  Überlauf.
- `DemoServiceTest` (+1): der Import reicht bis heute.
- `tests/demo.test.mjs` (neu, CI): baut die Demo und klickt die echte App durch
  45 Seiten — keine fehlende Antwort, kein Fehler, Schreiben abgelehnt, CSV und
  PDF als Dateien.
- 472 Testmethoden. 14 Gegenproben, alle rot.

### Lessons Learned

- **Eine Demo ist nur so aktuell wie ihre Daten** — fortschreiben statt
  einfrieren.
- **Fortschreiben am letzten Stand, nicht am Stichtag des Schnappschusses** —
  sonst erfindet ein langes Intervall einen Vorjahresvergleich.
- **Tests mit Daten relativ zu heute laufen mit dem Kalender.**
- **Ein neuer Dateiname kann schon vergeben sein.**

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

---

## [2.16.0] — 2026-09-25 — Was die Rechnung weiß

MINOR-Release, zweiter Teil von Paket F des Gesamtreviews („Auswertungen, die
man sieht“, F1016): Die Diagramme zeigen, was die Rechnung längst wusste. Mit
diesem Release sind die Pakete A bis F umgesetzt. **Kein Schema-Wechsel**
(bleibt 1.6.0); die API wächst additiv um ein Feld, nichts entfällt.

### ⚠️ Für bestehende Installationen

- **Die Übersicht zeigt kleine Vielfache.** Jede Karte trägt ihren eigenen
  Verlauf mit dem Vorjahr; darunter steht statt des gemeinsamen
  Linienverlaufs „Energie gesamt (kWh)“ als gestapelte Säulen — nur der
  Verbrauch in kWh, Wasser und PV stehen in ihren Karten.

### Added

- **Saldo-Verlauf (Review FE-31):** Unter den Zahlen der Saldo-Karte stehen die
  aufsummierten Kosten und das Bezahlte (Abschläge, Sonderzahlungen) über den
  Abrechnungszeitraum — gestrichelt, wo geschätzt ist, hohle Punkte nach heute.
  Der Abstand der Linien ist der Saldo, der letzte Punkt die erwartete
  Abrechnung; die Zahlen stehen als Tabelle darunter.
- **Gemessen oder witterungsbereinigt (Review FE-19):** Heizarten schalten im
  Monatschart um. Bereinigt wird nach dem Heizmodell auf ein Normaljahr am
  Standort (`heat_adjusted`); dann zeigt der Vergleich mit dem Vorjahr, ob
  gespart wurde, nicht ob der Winter mild war. Die Monatstabelle hat dafür die
  Spalte „bereinigt“ — bis v2.15 stand die Bereinigung nur im PDF.
- **Vorjahr im Monatschart (FE-31):** Neben jedem Monat steht derselbe Monat
  des Vorjahres als Umriss; die Kurzbeschreibung nennt dessen Summe. Der
  Tooltip nennt einen Zählertausch im Monat.
- **PV-Energiefluss (Review FE-17, FE-31):** Beide PV-Seiten zeigen je Monat,
  wohin der Sonnenstrom ging — selbst genutzt und eingespeist, gestapelt zur
  Erzeugung — und als Linie, was trotzdem aus dem Netz kam.
- **Kleine Vielfache auf der Übersicht (FE-17):** ein Mini-Verlauf je Karte
  über ihr Fenster, das Vorjahr als gepunktete Linie.
- **API (additiv):** `GET /api/utility/{u}/meters/{id}/contract-status` trägt
  am laufenden Vertrag `balance_path` — dieselbe Rechnung wie
  `projected_end_balance` als Monatsreihe (`ym`, `cost`, `paid`, `balance`,
  `estimated`, `future`); andere Verträge `null`.

### Changed

- **„Energie gesamt (kWh)“** ersetzt den Zwei-Achsen-Verlauf der Übersicht, in
  dem Strom plattgedrückt am Boden lag (Review FE-17).
- **Temperaturen:** Die Spanne vom Minimum zum Maximum ist eine gefüllte
  Fläche, das Mittel die Linie darin (FE-31).

### Migration

Keine. Schema bleibt 1.6.0.

### Tests

- `BalancePathTest` (neu, +3): Der letzte Punkt der Reihe ist der erwartete
  Endsaldo; Abschläge wachsen nach Plan, ein gemessener Monat kostet
  Arbeitspreis plus Grundpreis, eine Rückzahlung vermindert das Bezahlte in
  ihrem Monat, nur der laufende Vertrag trägt eine Reihe.
- Frontend-API-Shape 62/62 (+1): `balance_path` endet beim erwarteten Endsaldo.
- Browser-Render 189/189 (+11): Saldo-Verlauf, Vorjahr links, Umschalter mit
  `heat_adjusted` statt des Altfelds, Spalte „bereinigt“ nur bei Heizarten,
  Energiefluss mit „erzeugt = selbst genutzt + eingespeist“, kleine Vielfache,
  „Energie gesamt“ ohne Wasser und PV, Temperaturband.
- 459 Testmethoden. 14 Gegenproben, alle rot.

### Lessons Learned

- **Ein Diagramm rechnet wie die Zahl daneben:** Der Saldo-Verlauf entsteht
  im Backend in derselben Funktion wie der erwartete Saldo.
- **Eine Summe nur über vergleichbare Monate** — sonst ergeben die Teile das
  Ganze nicht.
- **Bei Chart.js ordnet `order` auch die Balken.**

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

---

## [2.15.0] — 2026-09-25 — Diagramme, die stimmen

MINOR-Release, erster Teil von Paket F des Gesamtreviews („Auswertungen, die
man sieht“, F1016): Die Diagramme zeigen, was die Daten hergeben — und nicht
mehr. **Kein Schema-Wechsel** (bleibt 1.6.0), **keine Änderung an der API**.

### ⚠️ Für bestehende Installationen

- **Trendpfeile rechnen anders.** Das Banner einer Verbrauchsart und die Karten
  der Übersicht vergleichen jetzt dieselben vollen Monate ein Jahr zuvor. Das
  Banner rechnet bei Heizarten witterungsbereinigt nach dem Heizmodell
  (`heat_adjusted`), wenn für alle beteiligten Monate ein Wert vorliegt; die
  Karten vergleichen gemessene Werte. Bis v2.14 standen die letzten drei Monate
  gegen die drei davor bzw. zwölf gegen zwölf mit einem halben Monat am Ende —
  die Prozentzahlen ändern sich deshalb, teils deutlich. Ohne Vorjahresmonate
  steht kein Pfeil.
- **Chart.js 4.5.1** statt 4.4.1 (unverändert aus dem npm-Paket, Integrität
  gegen die Registry geprüft).

### Added

- **Teilmonate kenntlich (Review FE-08):** Der erste Monat nach dem Einbau, der
  laufende oder ein Monat bis zur letzten Ablesung steht blass (Balken) bzw. als
  hohler Punkt am Ende einer gestrichelten Linie da; der Tooltip sagt
  „Teilmonat: 14 von 31 Tagen“, die Monatstabelle „14 / 31“ mit Legende. Das
  Saisonprofil mittelt nur volle Monate.
- **Zeitraum je Karte (FE-08):** Jede Karte der Übersicht nennt ihr Fenster
  („Zeitraum: Apr. 2025 – März 2026 · März 2026: 14 von 31 Tagen“) — die
  Verbrauchsarten enden in verschiedenen Monaten.
- **Daten als Tabelle (Review FE-20):** unter dem Verlauf der Übersicht, den
  Temperaturen, der Prognose, der Heizsignatur, dem Saisonprofil und dem
  Jahresvergleich, zum Aufklappen (am iPhone 44 px hoch).
- **Kurzbeschreibungen mit Kernaussage (FE-20):** „Balkendiagramm: Gas 2026 je
  Monat, zusammen 1.630 kWh; am meisten im Jan. 2026 (692 kWh), am wenigsten
  im März 2026 (313 kWh).“ Prognose und Temperaturen nennen ihren Zeitraum,
  die Übersicht ihre Verbrauchsarten.
- **Jahr und Zähler in der Adresse (Review FE-22, FE-29, UI-28):**
  `#/utility/gas?year=2025` (bei mehreren Zählern mit `&meter=…`) öffnet genau
  diese Auswahl. Jede Verbrauchsart merkt sich ihr Jahr — bis v2.14 öffneten
  Heizöl und PV nach einem Besuch bei der Fernwärme im Jahr 2025, obwohl es 2026
  gab. Jahre ergeben sich auch aus Ablesungen und Lieferungen; die aktive
  Jahres-Pille trägt `aria-pressed`.

### Changed

- **Farben folgen dem Theme (Review FE-11):** Offene Diagramme färben sich beim
  Umschalten sofort um — Datensätze, Achsen, Gitter. Im hellen Theme sind die
  Farben der Verbrauchsarten abgedunkelt wie im Rest der Oberfläche: Strom
  stand bis v2.14 mit 1,8:1 auf Weiß, jetzt über 4,5:1. Dasselbe gilt für die
  Farben der Modelle, Jahre und Angebote.
- **Jahresvergleich:** Linienstil und Punktform je Jahr, das jüngste Jahr
  kräftiger; bis v2.14 unterschieden sich die Jahre nur in der Farbe (FE-20).
- **Übersicht:** Die m³-Achse erscheint nur, wenn es Wasser gibt (FE-17).
- **Temperaturen:** Die Reihen heißen „Maximum“, „Mittel“ und „Minimum“ in der
  Sprache der Oberfläche; bis v2.14 fest „Max“, „ø“, „Min“.
- **Anomalien:** Ohne Erwartung steht „–“ statt „+0,0 %“ (FE-08).

### Fixed

- **Prognose (Review FE-16):** Zwei schnelle Klicks auf „Aktualisieren“ warfen
  „Canvas is already in use …“ roh und englisch in einen Toast; jetzt zeichnet
  nur der zuletzt gestartete Lauf, und ein Fehler von Chart.js landet in der
  Konsole statt in der Oberfläche.
- **Tarifvergleich (FE-16):** Jeder Wechsel des Wechseltermins hängte ein
  Diagramm ab, das im Speicher blieb.
- **Analyse (FE-20):** Die Kurzbeschreibungen von Jahresvergleich und
  Saisonprofil waren vertauscht — Screenreader hörten „Balkendiagramm“ zu einer
  Linie.
- Übersicht und Temperaturen hielten ihre Diagramme in `window`-Globals; alle
  Diagramme laufen jetzt über eine Registry, die beim Seitenwechsel aufräumt.

### Migration

Keine. Schema bleibt 1.6.0.

### Tests

- `tests/chart.test.mjs` (neu, 30 Prüfungen, auch in der CI): ein Chart je
  Canvas, Aufräumen beim Seitenwechsel, Neuzeichnen beim Theme-Wechsel samt
  Achsenfarben, kein Wurf bei einem Chart.js-Fehler, jede Chartfarbe mit 3:1 auf
  der Karte in beiden Themes; Teilmonat, Trend gegen das Vorjahr, bereinigt nur
  mit Werten für alle Monate.
- Browser-Render 178/178 (+21): Der Test lädt jetzt die echte Chart-Schicht —
  bis v2.14 ersetzte der Test-Loader sie durch einen Stub — und prüft am
  aufgezeichneten Diagramm Farben, Teilmonat, Tooltip, Kurzbeschreibung,
  Datentabellen, Jahr aus der Adresse und die Prognose nach zwei schnellen
  Läufen.
- `ReleaseConsistencyTest` (+1): Die Architektur-Doku nennt die mitgelieferte
  Chart.js-Version.
- 456 Testmethoden. 22 Gegenproben, alle rot.

### Lessons Learned

- **Ein Update liest die Vorgaben nicht neu:** Chart.js kopiert
  Achsen-Vorgaben beim Anlegen; beim Theme-Wechsel blieben die Achsen alt.
- **Ein ersetztes Modul ist ein ungetestetes Modul:** Der Render-Test lud einen
  Stub statt der Chart-Schicht.
- **Ein Trend braucht denselben Zeitraum** — drei Monate gegen drei maßen die
  Jahreszeit.
- **Eine Beschreibung, die niemand sieht, prüft niemand** — die vertauschten
  Kurzbeschreibungen fielen jahrelang nicht auf.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

---

## [2.14.0] — 2026-09-25 — Nachlesbar

MINOR-Release, zweiter Teil von Paket E des Gesamtreviews („Versteht sich von
selbst“): die Dokumentation, geordnet nach dem, was man vorhat. **Kein
Schema-Wechsel** (bleibt 1.6.0), **keine Änderung an der API**.

### ⚠️ Für bestehende Installationen

- **Die Doku ist umgezogen.** `docs/` gliedert sich in Einstieg, Anleitungen,
  Verstehen, Referenz, Betrieb und Entwicklung; die englische Fassung liegt
  unter `docs/en/` mit denselben Dateinamen. Alle 61 alten Pfade — etwa
  `docs/HOME-ASSISTANT.md` oder `docs/technical/03-api-reference.md` — bleiben
  als Weiterleitung stehen: Lesezeichen, Links aus Foren und Issues und die
  Hilfe älterer Versionen führen weiter ans Ziel.
- **`scripts/init_data.py` ist veraltet** und entfällt mit v3.0.0. Es kennt nur
  Gas und Strom und schreibt fest nach `./data`, also nicht in einen Container.
  Stattdessen den CSV-Import an der Zählerkarte nutzen (⚙️ Zähler →
  CSV-Import). `--help` zeigt jetzt die Beschreibung — bis v2.13 startete auch
  dieser Aufruf den Import, und die Installationsanleitung empfahl genau ihn.

### Added

- **Neue Seiten, Deutsch und Englisch (Review DOC-09, DOC-16, DOC-20):**
  - *Was der Energietracker kann* — alle Funktionen auf einer Seite, nach
    Fragen geordnet.
  - *Fragen und Antworten* — 20 Fragen, von „Brauche ich Home Assistant oder
    einen Smart Meter?“ bis „Welche Daten verlassen meinen Server?“.
  - *Auf dem Handy nutzen* — im Heimnetz aufrufen, als App auf den
    Home-Bildschirm legen, schnell ablesen, was ohne Netz geht.
  - *Jahresabrechnung eintragen und prüfen* — Schritt für Schritt an einer
    erfundenen Beispielrechnung: Stände, Gasfaktoren, Vertrag, Nachrechnen,
    Saldo vergleichen, Guthaben buchen.
  - *Fehlersuche* — Symptom, Ursache, Abhilfe für Start, Speichern, Rechnen
    und Home Assistant, darunter Docker Desktop mit `mounts denied`.
  - *Webserver: Apache und nginx* — eine Fassung nach den getesteten Regeln
    des Docker-Images und der `.htaccess` statt dreier auseinanderlaufender.
  - *Einstellungen — alle Schlüssel* — alle 60 Schlüssel mit Ort in der
    Oberfläche, Standard und Wirkung, die veralteten gekennzeichnet.
- **Hilfe:** Links zu „Häufige Fragen“ und „Fehlersuche“, in allen sieben
  Sprachen beschriftet.
- **Englische Screenshots (Review DOC-13, DOC-19):** 17 Aufnahmen der
  englischen Oberfläche für die englische Ansichtsreferenz und Anleitung —
  bisher zeigten beide die deutsche.
- **Mitwirken (Review DOC-23):** `CONTRIBUTING.md` / `CONTRIBUTING.de.md` mit
  Einrichtung, Tests, Grundsätzen, Doku-Regeln und dem Weg zu einer neuen
  Sprache; Vorlagen für Fehlermeldungen und Wünsche auf GitHub (Version,
  Betriebsart, Diagnose, Hinweis auf das öffentliche Repository).

### Changed

- **README als Schaufenster (Review DOC-06, DOC-07, MKT-01, MKT-23):** was die
  App beantwortet, für wen, was sie neben dem Energie-Dashboard von Home
  Assistant kann, Schnellstart, was mit den Daten geschieht, Hilfe, Länder,
  Ausblick — in 140 statt rund 600 Zeilen; die Einzelheiten stehen in der Doku.
  INSTALL ist entsprechend kürzer.
- **Kompendium-Index** nach Zielgruppen, mit Einstieg für Neue; die Roadmap
  beginnt mit einer Kurzfassung (jetzt, als Nächstes, bewusst nicht).
- **Datenfluss & Algorithmen** ersetzt `docs/ARCHITECTURE.md` (Stand v1.4.4,
  Review DOC-12): Was die Architektur-Seite schon beschreibt, ist entfallen;
  geblieben sind der Weg vom Stand zum Saldo, die Prognose, der erste Start und
  das lokale Ausprobieren. Die API-Beispiele verweisen auf die Referenz als
  maßgebliche Quelle.
- **Englisch einheitlich (Review DOC-19):** „unit price“ und „standing charge“
  in Oberfläche und Doku, statt „working price“, „energy price“, „base price“
  und „base charge“ für dieselben zwei Dinge.
- **Pluralformen:** Die Zählerübersicht sagt „1 Gruppe“ statt „1 Gruppe(n)“
  (englisch „1 meter“ statt „1 meters“), die Meldung zurückgestellter Stände
  „1 Stand“ statt „Stand/Stände“ — in allen sieben Sprachen.
- Anleitungen nennen Menüpunkte so, wie die App sie heute nennt
  („Auswertungen → Analyse“, „Zu Gruppe zusammenfassen“).

### Removed

- Die SVG-Entwürfe unter `docs/screenshots/` (Review DOC-12) — seit v1.9.3
  durch echte Aufnahmen ersetzt und nirgends mehr verlinkt.

### Fixed

- **Doku-Index (Review DOC-11):** „Alle 68 Endpunkte“ — es sind 86; die
  Referenz selbst war vollständig, nur der Index nicht.
- **Englische Hilfe:** Der Hinweis zur Diagnose war missverständlich
  formuliert.

### Migration

Keine. Schema bleibt 1.6.0.

### Tests

- `DocsIntegrityTest` (neu, +6, Review DOC-11): jeder relative Link und jedes
  Bild in exakter Schreibweise, jeder Anker, der englische Spiegel jeder Seite,
  keine Links auf Weiterleitungen, der Index vollständig, die
  Einstellungsreferenz gegen `SettingsService::DEFAULTS` und jeder Doku-Link
  der App gegen echte Seiten.
- `LocaleCatalogTest` (+1): Jeder Schlüssel, den der Code an `tp()`
  übergibt, hat in jeder Sprache `one` und `other` — die Literalprüfung sah
  nur `t()`; dazu die Zusatzkategorien einzelner Sprachen.
  `ReleaseConsistencyTest` und `ha-snippet.test.mjs` auf die neuen Pfade.
- Browser-Render 157/157 (+1): Die Hilfe verlinkt sechs echte Seiten,
  darunter FAQ und Fehlersuche.
- 455 Testmethoden. 14 Gegenproben, alle rot.

### Lessons Learned

- **Eine Doku ohne Test verrottet** — der Index versprach 68 Endpunkte, als es
  86 waren. Ein Linkprüfer muss Groß und klein unterscheiden, auch wenn der
  Mac es nicht tut.
- **Umziehen heißt weiterleiten** — auf alte Pfade zeigen Leute, die man nicht
  erreicht.
- **Ein dokumentierter Befehl muss einmal gelaufen sein** — `--help` startete
  einen Import.
- **Eine Übersetzung braucht ein Glossar** — vier Wörter für zwei Begriffe.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

---

## [2.13.0] — 2026-09-25 — Erklärt

MINOR-Release, erster Teil von Paket E des Gesamtreviews („Versteht sich von
selbst“): die App erklärt sich selbst. **Kein Schema-Wechsel** (bleibt 1.6.0).
Die API wächst additiv — drei Felder an den Verbrauchsarten, eins an der
Ablese-Übersicht, ein Einstellungsschlüssel —, nichts entfällt.

### ⚠️ Für bestehende Installationen

- **Der Saldo steht in Kundensicht.** Karten und Kacheln sagen „Guthaben“
  (grün) oder „Nachzahlung“ (rot) ohne Vorzeichen; in Tabellen heißt
  **+ Guthaben** und **− Nachzahlung**, mit einer Legende darunter. Bis v2.12
  stand dort die Buchhaltungssicht (Kosten − Abschläge, Minus = Guthaben).
  API und CSV-Export behalten ihr Vorzeichen — Integrationen sind nicht
  betroffen.
- **Abrechnungsstichtage:** Heizöl und Pellets entfallen in der Oberfläche —
  sie haben keine Abschläge und damit keinen Stichtag; die Felder wirkten
  nicht. Neu ist der Stichtag der **PV-Einspeisung**. Die Schlüssel bleiben in
  der API (siehe Deprecated).
- **PV-Einspeisung:** Die Vertragstabelle zeigt „Vergütung“ und „Erhalten“
  statt „Verbraucht“ und „Bezahlt“, die Monatstabelle „Erlös“ statt „Kosten“.
  Vermiedenes CO₂ steht ohne Minus da.

### Added

- **Hilfe (`#/help`)** in der Fußzeile der Seitenleiste, am iPhone unter
  „Mehr“: Erste Schritte mit Häkchen aus den Daten, Dokumentation in der
  passenden Sprache (Deutsch oder Englisch, mit Hinweis), Fragen und Fehler
  (GitHub, Diagnose), Deine Daten, und ein **Glossar mit 33 Begriffen** in
  allen sieben Sprachen, durchsuchbar, mit Sprung `#/help?term=…`.
- **ⓘ-Erklärungen zum Antippen (Review DOC-10, UI-17):** an Heizgradtagen,
  R², Modellen, gleitenden Mitteln, Saldo, Zäsur, Gewinnschwelle,
  Kündigungsstichtag, Wechseltermin, Sonderzahlungen, Effizienz, Autarkie,
  vermiedenem CO₂ und weiteren Kennzahlen. Am Mac als Blase, am iPhone als
  Blatt über der Tab-Leiste; Escape oder ein Tipp daneben schließt. Dieselben
  Texte wie im Glossar. Erklärungen je Zeile — warum ein Stand „PRÜFEN“ oder
  „UNPLAUSIBEL“ trägt, was „VOLL“ bei einer Lieferung heißt, worauf sich die
  energieausweis-nahe Kennzahl bezieht — öffnet das ⓘ daneben.
- **Willkommen (Review UI-32, DOC-31):** Ohne Daten zeigt die Übersicht, was
  die App tut, die ersten Schritte und „Mit Beispieldaten ausprobieren“
  (vorher sichert der Server den jetzigen Stand).
- **Leerzustände (Review UI-27):** Eine Verbrauchsart ohne Monatswerte sagt,
  warum (kein oder erst ein Stand), und führt zur Erfassung dieses Zählers.
  Empfehlungen sagen bei zu wenig Daten genau das statt „alles im grünen
  Bereich“.
- **Einstellungen:** Hinweise an 18 weiteren Feldern; **Breite des
  Prognosebands** (`confidence_band_sigma`, wirkt seit v2.8.0, bisher nur per
  API) unter Experte; Prognosemodell und Split-Modus mit Namen statt
  Schlüsseln; Stichtag **PV-Einspeisung** (`billing_cycle_anchor_pv_einspeisung`,
  Default `01-01`; bis v2.12 galt fest der Jahresbeginn); die
  Home-Assistant-Anleitung als Link in der passenden Sprache statt als
  Dateipfad.
- **Quellenangabe der Wetterdaten (Review DOC-22):** „Wetterdaten von
  Open-Meteo.com (CC BY 4.0)“ unter den Temperaturen und im PDF-Jahresbericht,
  sobald er Temperaturen zeigt — die Lizenz verlangt es.
- **API (additiv):**
  - `GET /api/utilities` trägt je Verbrauchsart `has_contracts`,
    `has_advance_payment_contracts` und `accounting_kind` (`consumption`,
    `feed_in`, `generation`) — die Oberfläche fragt die Eigenschaften ab,
    statt Listen zu pflegen (Review FE-14).
  - `GET /api/readings-overview` trägt je Zähler `reading_count`.

### Changed

- **PV durchgehend als Einspeisung und Erzeugung (Review FE-06, UI-18,
  UI-19):**
  - Übersicht: „Einspeisung“ und „Vergütung“, die Erzeugung ohne
    Kostenkachel; mehr ist bei beiden gut (grüner Pfeil). Der gemeinsame
    Verlauf zeigt nur noch Bezug — PV-Kilowattstunden standen dort als
    Verbrauch.
  - Verbrauchsart: Untertitel und Diagrammtitel je Art; Einspeisung mit Erlös,
    offenem Anspruch in Grün und Legende „+ Guthaben, − Rückforderung“;
    beide PV-Arten ohne Temperatur und Heizgradtage.
  - Analyse: Anomalien und Vorjahresvergleich werten weniger Einspeisung als
    Rückgang, nicht als Ersparnis.
- **Erklärungen sichtbar statt im Tooltip (Review UI-27):** Sonderzahlungen
  zum Aufklappen, Spaltenerklärungen des Tarifvergleichs unter den Tabellen,
  Grundpreis ausgeschrieben („Grundpreis 12,95 €/Monat“ statt „13 € GP“),
  „HGT“ in der Sprache der Oberfläche (HDD, DJU, GG, GD).
- **Prognose:** Modellname übersetzt, Saldo-Spalte in Kundensicht mit ⓘ,
  Modell und Horizont aus den Einstellungen vorbelegt.
- **Verträge & Abschläge:** ohne Heizöl und Pellets — der Link „Vertrag
  anlegen“ führte auf eine Seite ohne Verträge.
- Am iPhone ist auch die Fußzeile der Seitenleiste (Hilfe, GitHub) mit 44 px
  antippbar.

### Deprecated

- `billing_cycle_anchor_heizoel` und `billing_cycle_anchor_pellets` — ohne
  Wirkung, werden weiter geliefert und angenommen, entfallen mit v3.0.0.

### Fixed

- **PV-Einspeisung:** Ein offener Vergütungsanspruch stand rot wie eine
  Nachzahlung; die Erlöskachel war nicht eingefärbt.
- **Tankwarnung:** Übersicht und Verbrauchsart färbten den Füllstand mit
  festen 8 und 15 %; die Einstellung `tank_warn_pct` wirkte nur auf die
  Empfehlungen. Jetzt gilt sie überall (Warnung ab dem Wert, Alarm ab der
  Hälfte).

### Migration

Keine. Schema bleibt 1.6.0.

### Tests

- `LocaleCatalogTest` (+1): zusammengesetzte Schlüssel — Glossar-Einträge und
  Beschriftungen der Einstellungsfelder in allen Sprachen, keine verwaisten
  Glossar-Einträge.
- `PdfReportServiceTest` (+1): Quellenangabe nur, wenn Temperaturen im Bericht
  stehen. `TotalsAndSettingsRulesTest` (+1): Stichtag PV-Einspeisung.
  `ReadingOverviewUnitsTest` (+1): `reading_count`.
- Browser-Render 156/156 (+32): Hilfe mit Glossar, Suche und Sprung; ⓘ öffnen
  und mit Escape schließen; Willkommen nur ohne Daten; PV-Semantik in
  Übersicht, Monats- und Vertragstabelle; Saldo in Kundensicht; Quellenangabe;
  Einstellungen (Modellnamen, Prognoseband, Stichtage, HA-Link).
- Frontend-API-Shape 61/61: `has_contracts`, `has_advance_payment_contracts`,
  `accounting_kind`, `reading_count`.
- 448 Testmethoden. 26 Gegenproben, alle rot.

### Lessons Learned

- **Ein lokaler Name überschattet einen Import:** `const info = …` in der
  Prognose machte den neuen ⓘ-Helfer `info()` unerreichbar; die Tabelle blieb
  leer, ohne dass die Seite abstürzte. Ein bestehender Render-Test fiel.
- **Ein Tooltip ist keine Erklärung** — auf dem iPhone gibt es ihn nicht.
- **Ein Vorzeichen ist eine Perspektive:** Rechnung und API behalten die
  Buchhaltungssicht, die Oberfläche spricht in Worten.
- **Zusammengesetzte Schlüssel sieht keine Literalprüfung** — sie brauchen
  eine eigene.

---

## [2.12.0] — 2026-09-25 — Aufgeräumt

MINOR-Release, zweiter Teil von Paket D des Gesamtreviews („Mobil und
aufgeräumt"). **Kein Schema-Wechsel** (bleibt 1.6.0). Die API wächst additiv —
zwei Routen, ein Feld, eine Option —, nichts entfällt.

### ⚠️ Für bestehende Installationen

- **Die Einstellungen sind Unterseiten:** Allgemein · Haushalt & Gebäude ·
  Verbrauchsarten & Abrechnung · Wetterdaten · Daten · Integrationen ·
  Zugriff · Experte · System.
  - Gespeichert wird je Seite über die Leiste unten; sie erscheint erst bei
    einer Änderung. Wer mit ungespeicherten Änderungen die Seite verlässt,
    wird gefragt.
  - Die Stellschrauben der Modelle (Regression, Prognosemodell, Schwellen der
    Empfehlungen) stehen eingeklappt unter **Experte**.
  - Standort und Wetter stehen nur noch unter **Wetterdaten**.
- **Zählerstand-Erfassung:** Das Datum je Karte ist eingeklappt
  („Anderes Datum"); sonst gilt das Datum oben.
- **CSV-Import von Ablesungen:** erst die Vorschau, dann „Importieren". Die
  Dateiauswahl allein schreibt nichts mehr.

### Added

- **Einstellungen als Unterseiten (Review UI-13)** mit Speicherleiste,
  „Verwerfen" und Rückfrage beim Verlassen. Alle sechs Abrechnungsstichtage
  stehen in einer Karte.
- **Wetterdaten (Review UI-30):**
  - Ortssuche über das Open-Meteo-Geocoding: `GET /api/geocode?q=…`.
  - Der Standort speichert beim Ändern; der tägliche Abgleich ist ein
    Schalter.
  - Das CSV-Beispiel nutzt das übliche Format `TT.MM.JJJJ;Mittel;Min;Max`;
    Tabulator und das alte Format mit Anführungszeichen bleiben lesbar.
- **„Zu tun" auf der Übersicht (Review UI-21):** fällige und überfällige
  Termine, Zähler ohne Ablesung seit `alert_days_since_reading` Tagen,
  Kündigungsfristen und Tanks — jeweils mit Sprung dorthin. Ab drei fälligen
  Zählern steht eine Sammelzeile da; jede Zeile ist als Ganzes antippbar. Die
  Terminkarte darunter entfällt.
- **Zählerstand-Erfassung (Review UI-15, UI-33):**
  - Direktsprung je Zähler `#/zaehlerstaende?meter=<id>` — für Lesezeichen
    auf dem Home-Bildschirm, Kurzbefehle und „Zu tun".
  - Weiter-Taste: Enter springt ins nächste Zählerfeld, beim letzten auf
    „Alle speichern".
  - Nach dem Speichern steht da, was sich geändert hat („Gas +5,4 m³"), mit
    „Rückgängig" für 10 Sekunden.
  - Fehler stehen am Feld statt nur im Titel des ✗.
- **„Rückgängig" (Review UI-22)** für „Termin erledigt" und „Empfehlung
  ausblenden", jeweils 10 Sekunden:
  - `DELETE /api/recommendations/{id}/dismiss` blendet wieder ein.
  - `PATCH /api/reminders/{id}` nimmt `last_done` an (Datum oder `null`).
- **CSV-Import mit Vorschau (Review UI-23):** `POST
  /api/utility/{u}/meters/{id}/readings/import-csv?dry_run=1` liest, ohne zu
  schreiben. Die Vorschau zeigt jede Zeile mit ihrer Wirkung (neu, ersetzt,
  unverändert) und den Rückfragen der Erfassung: Rückgang, Sprung,
  Größenordnung, Zukunft, doppeltes Datum.
- **Tarifvergleich:** Die Antwort trägt `years`, die Jahre mit Daten.

### Changed

- **Einheitliche Seiten (Review UI-20):**
  - Termine, Empfehlungen und Tarifvergleich hatten eine 32-px-Überschrift,
    jetzt 20 px wie alle anderen Seiten.
  - Die Auswahlfelder im Tarifvergleich sind gestaltet; die Termine stehen in
    einer Karte.
  - Pluralformen: „1 Arbeitspreis" und „Alle 48 Monate" statt
    „1 Arbeitspreise" und „Alle N Monate (48)". Die „(en)"-Hilfsformen
    entfallen.
  - Monate im Tarifvergleich in der Schreibweise der Sprache („Jan. 2027"
    statt „2027-01").
  - Löschen-Knöpfe auf Karten haben eine Umrandung statt einer roten
    Vollfläche.
- **Rückfragen nennen das Objekt (Review UI-22):** Vertrag, Angebot und Termin
  beim Löschen; die Vorlesetexte der Tabellenknöpfe nennen den Termin. Fehler
  im Termin- und im Gruppen-Dialog stehen am Feld statt im Toast.
- **Benennung (Review UI-31):**
  - „Zu Gruppe zusammenfassen" statt „Zähler zusammenführen" — die Zähler
    bleiben getrennt, die Gruppe zeigt die Summe.
  - „Angebot erfassen" statt „Schattenvertrag anlegen".
  - Der Rückblick bietet nur Jahre mit Daten an.
- **Vertragsformular (Review UI-16):** Die ersten Preiszeilen gelten ab
  Vertragsbeginn und folgen ihm, bis jemand ihr Datum ändert. Eine Zeile mit
  vorbelegtem Datum und ohne Betrag bleibt leer und blockiert das Speichern
  nicht. „⇧ Start" heißt „Ab Beginn" und erklärt sich im Tooltip.
- **Übersicht:** Die Kachel „Aktive Zähler" je Verbrauchsart entfällt;
  Kennzahl-Kacheln heben sich nicht mehr beim Überfahren (sie sind nicht
  klickbar).
- **Ablesungs-Import:** versteht Leerzeichen und Apostroph als
  Tausendertrenner („1 395,2", „1'395.2").

### Fixed

- **Temperatur-CSV mit Dezimalkomma:** `01.01.2024;4,2;-1,0;7,1` (Excel
  deutsch) wurde auch am Komma getrennt — Mittel 4, Min 2, Max −1. Jetzt gilt
  ein Trenner je Zeile.
- **Tarifvergleich:** Ein Jahr ohne Zeilen blendete den ganzen Rückblick samt
  Jahresauswahl aus; man kam nicht mehr zurück.

### Migration

Keine. Schema bleibt 1.6.0.

### Tests

- `UndoAndPreviewTest` (8): Rückgängig für Termine und Empfehlungen,
  Trockenlauf ohne Schreibzugriff, Tausendertrenner, Jahre im Rückblick.
- `TemperatureSyncTest` (+2): Ortssuche; CSV mit Semikolon, Tabulator und dem
  alten Format.
- Browser-Render (124): Einstellungsseiten, „Zu tun" mit Sammelzeile, Erfassung (Datum,
  Weiter-Taste, Feldfehler, Direktsprung), Feldfehler im Termin-Dialog,
  Seitenköpfe, Pluralformen, Vertragsbeginn in der ersten Preiszeile.
- Frontend-API-Shape 59/59: Trockenlauf, Wieder-Einblenden, `years`.
- 444 Testmethoden. 27 Gegenproben, alle rot.

### Lessons Learned

- **Ein Trenner je Zeile:** `[;,]` als Trenner trifft in Ländern mit
  Dezimalkomma die Zahl selbst. Den Trenner an der Zeile erkennen, nicht als
  Zeichenklasse raten.
- **Vorbelegt ist nicht eingegeben:** Ein Datum, das die App vorschlägt, darf
  eine leere Zeile nicht zur halb ausgefüllten machen — sonst blockiert der
  Vorschlag das Speichern. Die Vorbelegung trägt eine Markierung, bis jemand
  sie ändert.
- **Rückgängig braucht einen Rückweg in der API:** Der Toast ist schnell
  gebaut; ohne `last_done` im PATCH und ein DELETE für das Ausblenden hätte er
  nichts zurückzunehmen.

---

## [2.11.0] — 2026-09-25 — Mobil

MINOR-Release, erster Teil von Paket D des Gesamtreviews („Mobil und
aufgeräumt"). **Kein Schema-Wechsel** (bleibt 1.6.0). Die API bleibt, wie sie
ist; neu ist nur die Option `inline=1` am Jahresbericht.

### ⚠️ Für bestehende Installationen

- **Das Menü ist neu geordnet** — sieben Bereiche statt 17 Einträgen. Wo
  steht was jetzt?
  - Verträge, Tarifvergleich („Wechsel prüfen") und Rechnungsprüfung: unter
    **Kosten & Verträge**
  - Korrelation („Analyse"), Prognose und PDF-Jahresbericht: unter
    **Auswertungen**
  - Empfehlungen und Termine: unter **Hinweise**
  - Temperaturen („Wetterdaten"): unter **Einstellungen**

  Gespeicherte Adressen (`#/tariffs`, `#/temperatures` …) funktionieren
  weiter.
- **Darstellung in drei Stufen:** System (Standard), hell, dunkel. Wer nie
  umgeschaltet hat, folgt wie bisher dem System.

### Added

- **Navigation nach Nutzerfragen (Review UI-12):** Übersicht · Zählerstände ·
  Verbrauch · Kosten & Verträge · Auswertungen · Hinweise · Einstellungen.
  - Bereiche mit mehreren Seiten zeigen diese als Tabs über der Ansicht.
  - Menüname und Seitentitel stimmen überein.
  - Der Tab bzw. das Fenster nennt die Ansicht („Prognose · Energietracker").
- **iPhone (Review UI-05):**
  - Tab-Leiste unten mit Übersicht, Verbrauch, ＋ Erfassen, Kosten und Mehr.
  - „Mehr" öffnet das Menü als Schublade; die Verbrauchsarten stehen als Tabs
    über der Ansicht.
  - Bis v2.10 stand das ganze Menü als Block über jedem Inhalt — auf dem
    iPhone SE drei Viertel des Bildschirms.
- **Erfassen-Blatt:** Zählerstände, Lieferung und Peilstand (Heizöl,
  Pellets), Termin. Am Mac als „＋ Erfassen" in der Kopfleiste.
- **Neue Seiten:**
  - **Verträge & Abschläge:** alle laufenden Verträge mit Kündigungsfrist,
    Abschlag und dem Ergebnis, das zur Abrechnung zu erwarten ist.
  - **Rechnung prüfen:** bisher nur am Ende der Gas-Seite; die Gas-Seite
    verweist jetzt dorthin.
  - **Jahresbericht:** bisher in den Einstellungen, jetzt mit „Im Browser
    öffnen" für die Home-Bildschirm-App.
- `GET /api/reports/yearly.pdf?inline=1` zeigt das PDF im Browser; ohne die
  Option bleibt es ein Download.
- **Zurück-Taste und Wischgeste** schließen offene Dialoge und das Menü, statt
  die Seite darunter zu verlassen.
- **Home-Bildschirm-App (PWA):**
  - `viewport-fit=cover` mit Abständen für Uhr, Dynamic Island und
    Home-Balken.
  - Statusleiste `default`: Die weiße Schrift der durchsichtigen Leiste stand
    im Hellmodus auf weißem Grund.
  - `theme-color` folgt der Darstellung.
  - Maskierbares Icon, Kurzbefehle „Zählerstände erfassen" und „Verträge".

### Changed

- **Router (Review FE-05):** Jede Navigation bekommt einen eigenen Container,
  ein Token und ein Abbruchsignal. Bis v2.10 geschah Folgendes:
  - Eine langsame Antwort überschrieb die schon geöffnete nächste Seite
    („Übersicht" über „Strom").
  - Der Cleanup der verlassenen Ansicht ging verloren; ihr Diagramm lief
    weiter.
  - Leseanfragen der verlassenen Ansicht liefen weiter; jetzt werden sie
    abgebrochen.

  Den Zählerwechsel in der Verbrauchsansicht schützt ein eigener Zähler.
- **Laden (Review FE-26):** Ansichten laden erst beim Öffnen und danach im
  Leerlauf. Offline ist die App damit weiter vollständig. Die Übersicht lädt
  die Tanks parallel zum Rest statt einzeln danach.
- **Zeitlimit (Review FE-25):** 30 s für Lesen, 120 s für Schreiben, 5 min für
  Import und Wetterabgleich, jeweils mit übersetzter Meldung. Scheitert eine
  Ansicht, bietet sie „Erneut versuchen" an.
- **Einstellungen (Review FE-12, UI-24):**
  - Speichern hält den Zwischenspeicher aktuell; die Seitenleiste folgt einer
    geänderten Auswahl der Verbrauchsarten sofort.
  - Nach Demo-Daten, Import oder Wiederherstellung startet die App neu und
    meldet danach den Erfolg.
- **Kontraste nach WCAG AA (Review UI-09):**
  - Primärknöpfe: im Hellmodus weiße Schrift (5,2:1 statt 3,8:1).
  - Statusfarben im Hellmodus: Grün 5,5:1, Orange 5,6:1, Rot 6,5:1.
  - Die Farbe jeder Verbrauchsart wird je Theme so weit getönt, bis sie als
    Schrift 4,5:1 erreicht.
  - Schrift auf farbigen Knöpfen und der aktiven Jahres-Pille: die mit dem
    besseren Kontrast. Bis v2.10 stand weiße Schrift auf Gas-Orange (2,2:1).
  - Knöpfe ohne Farbverlauf.
  - Löschen-Knöpfe 4,8:1, Gruppenlabels 11 px statt 9 px.
- **Bedienung am iPhone (Review UI-10, UI-16):**
  - Tippziele mindestens 44 px, Eingaben 16 px (Safari zoomt nicht mehr bei
    jedem Fokus), Grundschrift 16 px.
  - Dialoge erscheinen als Blatt von unten; Kopf- und Fußleiste stehen fest.
  - Das „×" einer Formularzeile hat eine Umrandung statt einer roten
    Vollfläche.
- **Kopieren (Review FE-24):** Token, YAML und Jahresverbrauch lassen sich
  auch beim Betrieb über `http://` kopieren. Bisher kam dort immer
  „Zwischenablage nicht verfügbar".
- **Barrierefreiheit (Review UI-26):**
  - Screenreader lesen die Symbole der Navigation nicht mehr vor.
  - Die Überschriften der Einstellungen springen nicht mehr von H1 auf H3.
  - Die „alle"-Links der Übersicht stehen neben der Überschrift statt darin.
  - Empfehlungen zeigen „30 Tage ausblenden" als Text statt eines „✕".
- **Übersicht:**
  - „Temperaturen" als Kopf-Aktion entfällt.
  - Fällige Termine heißen „seit 65 Tagen überfällig" statt „jetzt".
  - Lange Kachelnamen („Eigenverbrauchsquote") brechen um, statt
    abgeschnitten zu werden.
- **Versionsnummer:** steht unten in der Seitenleiste statt in der
  Kopfleiste; „flat-file JSON" entfällt.

### Fixed

- **Temperaturansicht (FE-12):** Nach dem Abgleich zeigten die Felder den
  alten Standort, und der nächste Klick schrieb ihn zurück.
- **Nach Demo-Daten (UI-24):** Die Seitenleiste zeigte weiter drei
  Verbrauchsarten, und beim Neuladen fragte der Browser nach
  „ungespeicherten Änderungen".
- **Zählerstand-Erfassung:** Hinweise standen in festem Amber auf Weiß (2,2:1).

### Migration

Keine. Schema bleibt 1.6.0.

### Tests

- `tests/router.test.mjs` (20 Prüfungen): veraltete Antworten, Cleanup,
  Query, „Erneut versuchen", Abbruch von Leseanfragen, Zurück-Taste.
- `tests/contrast.test.mjs` (73 Paare nach WCAG AA, beide Themes, alle
  Farben der Verbrauchsarten).
- Browser-Render (93) mit den neuen Seiten und dem Navigationsmodell; der
  Modulgraph-Crawl folgt jetzt auch dynamischen Importen.
- 434 Testmethoden, Frontend-API-Shape 56/56. 19 Gegenproben, alle rot.

### Lessons Learned

- **Gemeinsamer Container:** Hängen alle Ansichten an denselben Container,
  entscheidet die langsamste Antwort, was zu sehen ist. Ein eigener
  Container je Navigation beendet diesen Wettlauf ohne eine Zeile in den
  Ansichten.
- **`history.back()` nach einer Navigation macht sie rückgängig:** Ein
  Dialog nimmt seinen History-Eintrag nur zurück, wenn er selbst schließt,
  nicht beim Seitenwechsel.
- **Kontraste gehören an einen Test:** v2.2.0 hatte sie schon einmal
  korrigiert; ein Farbverlauf und neue Verbrauchsarten brachten sie zurück.

---

## [2.10.0] — 2026-09-25 — Energieträger ehrlich

MINOR-Release (F1015). **Schema 1.5.0 → 1.6.0** (additiv, siehe Migration).
Neue Felder sind additiv; bestehende Felder bleiben.

**Der Anlass.** Das Gesamtreview hat Heizöl, Pellets, CO₂, PV und die
Effizienzklasse nachgerechnet: Eine Heizöllieferung von heute erhöhte den
Verbrauch aller Vorjahre um rund 20 %, der Anfangsbestand war kostenlos, der
Gas-CO₂-Faktor bezog sich auf den Heizwert, während die App Brennwert zählt,
Strom hatte einen Faktor für alle Jahre, die PV-Erzeugung stand als Emission
im Jahresbericht, und ein halbes Jahr ergab die Effizienzklasse „A"
(Review CALC-04, -07, -17, -18, -19, -24, -25).

### ⚠️ Für bestehende Installationen

- **Werte ändern sich** — Klasse B der Stabilitätszusage: Die Felder bleiben,
  ihre Berechnung wird korrigiert.
  - **Heizöl und Pellets:** Verbrauch, Kosten und Bestandskurve kommen aus
    einer Rechnung (Tankbuch). Ohne Peilstand und ohne Lieferung „bis voll"
    gilt die Rate der Bestandskurve jetzt auch für Verbrauch und Kosten — die
    Jahreswerte liegen typisch niedriger, weil der Tank nicht mehr als heute
    leer gilt. Kosten zum Durchschnittspreis des Tankinhalts; der
    Anfangsbestand kostet den Preis der ersten Lieferung (bis v2.9: 0 €).
    Ohne jede Lieferung und ohne Peilstand gibt es keinen Verbrauch mehr (bis
    v2.9 galt der ganze Anfangsbestand als bis heute verbraucht).
  - **Effizienzklasse:** Jahre mit weniger als 360 Tagen Daten bekommen keine
    Klasse mehr; Grenzen gelten einschließlich („bis 100" ist C statt D).
  - **PV-Quoten** rechnen nur über Monate, in denen Bezug, Einspeisung und
    Erzeugung Daten haben; in anderen Monaten sind Eigenverbrauch und Quoten
    `null` statt 0.
  - **Tarifwechsel und Rückblick der Einspeisung:** höhere Vergütung zuerst.
- **Keine Zahl ändert sich bei den CO₂-Faktoren und der Wasser-Referenz von
  selbst:** Die Migration schreibt die bisherigen Defaults fest, wo sie nie
  gespeichert wurden. Die Einstellungen zeigen „Neuere Standardwerte
  verfügbar" — übernommen wird nur auf Knopfdruck.
- **Rückweg:** Nach dem Update auf Schema 1.6.0 startet eine ältere Version
  nicht mehr auf diesen Daten (Downgrade-Schutz, 503). Vor der Migration legt
  die App einen Snapshot `pre-migration-1.5.0_…` an.

### Added

- **Tankbuch (CALC-04, CALC-25):** Stützstellen mit bekanntem Bestand —
  Anfangsbestand, Lieferung `fill_to_full` („bis voll getankt"), Peilstände
  `tank_levels` am Tank. Dazwischen ist der Verbrauch gerechnet
  (`Bestand_vorher + Lieferungen − Bestand_nachher`), verteilt nach Grundlast
  und Gradtagen; danach mit einer kalibrierten Rate geschätzt und so
  gekennzeichnet. `stock-history` liefert `anchors`, `estimated_from`,
  `calibration`, `warnings` und `estimated` je Tag; Monatszeilen
  `estimated_days` und den effektiven `working_price_ct`. Preis des
  Anfangsbestands `initial_stock_price_ct` am Tank. Oberfläche: Bestandsverlauf
  mit bekannten Beständen, Peilstände erfassen und löschen, „Bis voll
  getankt" im Lieferdialog, „≈" für geschätzte Monate.
- **Energieausweis-nahe Kennzahl (CALC-07):** `certificate` in
  `/api/benchmarks/efficiency` — Gas × 0,906 (Brennwert → Heizwert),
  witterungsbereinigt (Heizmodell bzw. Klimanormal), bezogen auf die
  Gebäudenutzfläche (1,2 bzw. 1,35 × Wohnfläche), Warmwasser-Zuschlag 20
  kWh/m²·a. Neue Einstellungen `beheizter_keller`, `warmwasser_dezentral`;
  Stromzähler lassen sich als Wärmepumpe (`heat_source`) kennzeichnen und
  zählen dann als Heizquelle. `coverage_days`/`complete` je Quelle.
- **CO₂ je Jahr und mit Quelle (CALC-19):** `co2_strom_years`
  (Umweltbundesamt, Emissionsfaktor Strommix 2015–2025); neue Defaults Gas
  182 (BAFA 201 auf Heizwert × 0,906), Pellets 36, Fernwärme 280 (BAFA),
  Wasser-Referenz 122 L (BDEW 2024). Hinweise mit Quelle je Faktor in den
  Einstellungen, Jahreswerte als Tabelle. `GET /api/settings/default-updates`
  und die Karte „Neuere Standardwerte verfügbar". Hinweis, wenn nur der
  Standard-Gasfaktor 11,5 aktiv ist.
- **PV (CALC-17, CALC-18):** `pv-summary` mit `covered`/`months_covered`,
  `savings_eur` (Eigenverbrauch × Arbeitspreis des Bezugs),
  `feed_in_revenue_eur`, `pv_benefit_eur`; Dashboard-Kachel „Ersparnis
  Eigenverbrauch". `higher_is_better` in Tarifwechsel und Rückblick.

### Changed

- **Heizöl/Pellets:** Fehlende Tagestemperaturen füllt das Klimanormal statt
  einer flachen Verteilung; die Tagesform nutzt die Gradtage eines
  Normaljahrs, damit ein Sommerintervall vor allem Grundlast trägt.
- **PV:** Die Erzeugung zeigt vermiedenes CO₂ und keine Kostenkachel; im
  Jahresbericht steht die Einspeisung als Erlös, das vermiedene CO₂ einmal.
- **Effizienz** im Dashboard und im Jahresbericht mit der zweiten Zahl und
  einem Hinweis für unvollständige Jahre.
- **Gebäudetyp** im Klartext statt als Kürzel (Ein-/Zweifamilienhaus,
  Reihenhaus, Mehrfamilienhaus, Wohnung): Er bestimmt jetzt die
  Gebäudenutzfläche der neuen Kennzahl.
- **PV-Kachel „Autarkiequote":** nennt die Zahl der Monate, solange es weniger als
  zwölf mit Daten aller drei Zähler sind (auch im laufenden Jahr).

### Fixed

- CO₂-Faktoren für Heizöl und Pellets waren in den Einstellungen mit g/L und
  g/kg beschriftet; gerechnet wurde (und wird) je kWh.
- Zahlen, die auf die angezeigte Stelle zu 0 runden, erschienen als „-0,0"
  (etwa −0,04 °C).
- Die Erzeugungsansicht nannte die erzeugte Menge „Verbrauch".

### Migration

Schema **1.6.0**: Für `co2_gas`, `co2_strom_years`, `co2_pellets`,
`co2_fernwaerme` und `wasser_personen_referenz` schreibt der Migrator bei
Daten älter als 1.6.0 den bisherigen Default in `settings.json`, wenn der
Schlüssel dort fehlt (201 / [] / 26 / 180 / 127). Gesetzte Werte bleiben.
Neue Installationen starten mit den korrigierten Defaults. Snapshot vor der
Migration wie gewohnt.

### Tests

- Neu: `TankModelTest` (16), `Co2FactorsTest` (8), `PvSemanticsTest` (5),
  `EfficiencyCertificateTest` (6), Demo-Test für den Peilstand, Prüfungen
  gegen negative Null; Schema-Pins auf 1.6.0.
- 434 Testmethoden (vorher 398), Frontend-API-Shape 56/56, Browser-Render
  81/81. 36 Gegenproben, alle rot.

### Lessons Learned

- Zwei Rechnungen für dieselbe Größe widersprechen sich irgendwann — die
  Antwort war eine richtige Rechnung, nicht zwei.
- Eine Größe, die ein Jahr beschreibt, gehört aus einem Jahr geschätzt.
- Ein korrigierter Default braucht einen Migrationsschritt (Lektion 36), und
  der darf nur alte Daten betreffen.
- Eine Einheit an der Oberfläche ist eine Behauptung, die ein Test prüfen muss.
- Ein Kennzeichen wirkt nur, wo es gelesen wird.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

---

## [2.9.0] — 2026-09-25 — Verträge wie die Rechnung

MINOR-Release (F1014). Kein Schema-Bump, keine Datenmigration. Neue
Vertrags- und Antwortfelder sind additiv; zwei wirkungslose Einstellungen sind
als veraltet markiert und werden weiter geliefert.

**Der Anlass.** Das Gesamtreview hat die Vertragsrechnung neben die
Jahresabrechnung gelegt: Ein Vertragswechsel zum 15. rechnete den ganzen Monat
zum alten Preis, eine Preiserhöhung zur Monatsmitte griff erst im Folgemonat,
Verbrauch nach einem vergessenen Vertragsende kostete 0 €, und mit einem Monat
Kündigungsfrist kamen zwei von drei Erinnerungen nach dem letzten
Kündigungstag (Review CALC-10, -11, -15, -21, -23, -24).

### ⚠️ Für bestehende Installationen

- **Werte ändern sich** — Klasse B der Stabilitätszusage: Die Felder bleiben,
  ihre Berechnung wird korrigiert.
  - **Monate mit Vertragswechsel oder Preisänderung zur Monatsmitte** werden
    am Stichtag geteilt: Arbeitspreis nach dem Verbrauch der Tage, Grundpreis
    nach Tagen. Die Monatszeile gehört dem Vertrag mit den meisten Tagen;
    beide Teile stehen in `contract_parts`.
  - **Abschläge in Monaten mit Vertragsbeginn oder -ende** zählen anteilig
    nach den Vertragstagen. Bisher bekam der Vertrag vom Monatsersten den
    vollen Abschlag.
  - **Nach einem Vertragsende ohne Nachfolger** läuft der Vertrag zu seinen
    letzten Preisen und Abschlägen weiter, wie beim Versorger — bisher kostete
    dieser Verbrauch 0 €. Wer gekündigt hat: am Vertrag „Verlängert sich ohne
    Kündigung" abwählen, dann endet er wie bisher.
  - **Erinnerungen** (Analyse, Empfehlung „Vertrag") zählen bei gepflegter
    Kündigungsfrist bis zum Kündigungsstichtag statt bis zum Vertragsende —
    sie kommen also um die Frist früher.
  - **Tarifvergleich, Rückblick:** Schattenverträge gelten als Preisblatt für
    den ganzen Zeitraum; Angebote mit kurzer Laufzeit zeigen andere Werte.
    Echte Verträge zeigen, was die Monatsrechnung gebucht hat.
  - **Zähler außer Betrieb** (nicht aktiv) zählen im PDF-Jahresbericht und in
    der Effizienzklasse mit ihrer Historie — wie schon in Verbrauchsansicht,
    Dashboard und CSV.
  - **Banner „Ablesung überfällig"** folgt der Einstellung *Warnung nach*
    (Default 45: Warnung ab 30, Alarm ab 45 Tagen; bisher fest 30
    und 60).
- **Abrechnungsstichtag** wird beim Speichern geprüft: Ein Wert, der kein
  Kalendertag ist (`13-45`, `02-30`), wird mit 400 abgelehnt. Ein bereits
  gespeicherter ungültiger Wert rechnet mit dem 1. Januar.

### Deprecated

- Einstellungen `min_temp_days_forecast` (seit v2.8.0 durch die 90-%-Regel
  ersetzt) und `baujahr` (floss nie in eine Rechnung ein): ohne Wirkung,
  nicht mehr in der Oberfläche. `GET`/`PATCH /api/settings` liefern und
  nehmen sie weiter an; sie entfallen frühestens mit v3.0.0.

### Added

- **Verträge tagesgenau (CALC-10):** `ContractService::segmentsBetween()`
  teilt Monate an Vertragsbeginn und -ende und an jedem Stichtag von
  Arbeitspreis, Grundpreis und Abschlag. Monatszeilen tragen
  `contract_assumed` und bei zwei Verträgen im Monat `contract_parts[]`
  (`contract_id`, `days`, `kwh`, `kwh_cost`, `base_price_eur`,
  `advance_eur`, `bonus_eur`, `cost`, `assumed`); der Saldo jedes
  Vertrags zählt nur seinen Teil. Wasser bleibt beim Vertrag des
  Monatsersten.
- **Weiterlaufende Verträge:** Vertragsfeld `auto_renews` (`false` =
  gekündigt), in `contract-status` `renewed`. Die Vertragstabelle zeigt
  **VERLÄNGERT**, der Saldo rechnet bis zur nächsten Abrechnung, und die
  Saldo-Karte sagt, dass der Vertrag jederzeit mit höchstens einem Monat Frist
  kündbar ist (§ 309 Nr. 9 BGB).
- **Kündigungsstichtag (CALC-11):** Frist in Monaten, Wochen oder Tagen
  (`notice_period_days`, 0–730, Vorrang vor den Monaten) und Kündigungsweise
  `notice_mode` (`term_end`, `month_end`, `any_day`). `contract-status`
  liefert `cancel_by`, `days_to_cancel`, `switch_date`, `notice_basis`,
  `remind_basis` und `cancel_missed`; Erinnerung und Empfehlung nennen den
  Stichtag, die Saldo-Karte einen verpassten.
- **Preiserhöhung (CALC-11):** `price_increase` — die nächste eingetragene
  Erhöhung von Arbeits- oder Grundpreis. Die Saldo-Karte weist darauf hin, in
  Deutschland mit dem Sonderkündigungsrecht zum Zeitpunkt der Erhöhung
  (§ 41 Abs. 5 EnWG).
- **Wärmezähler-Eichung** als Terminkategorie (fünf Jahre, CALC-24).
- Zählerdialog: Hinweis, was „aktiv" abwählen bewirkt.

### Changed

- **Prognose:** Die Kostenrechnung teilt Monate wie die Ist-Rechnung
  (`ForecastService::projectStandardMonth()`); ein Vertragswechsel im
  Prognosezeitraum wirkt ab seinem Tag.
- **Tarifvergleich (CALC-21):** Rückblick wie unter ⚠️ beschrieben. Die
  Wechselentscheidung nimmt einen weiterlaufenden Vertrag als Bindung, statt
  „kein laufender Vertrag" zu melden; `current` trägt `notice_period_days`,
  `notice_mode` und `renewed`.
- **Zähler außer Betrieb (CALC-15):** Was „inaktiv" heißt, steht an einer
  Stelle (`MeterService::countsInTotals()`, `inService()`): Die Historie
  zählt in jeder Summe; Erfassung, Warnungen und Empfehlungen lassen den
  Zähler aus.
- **Einstellungen mit Wirkung (CALC-23):** `dashboard_months` bestimmt den
  Verlauf auf dem Dashboard (3–36 Monate), `alert_days_since_reading` das
  Banner „Ablesung überfällig".
- Vertragsformular: Kündigungsfrist mit Einheit, Kündigungsweise, Haken
  „Verlängert sich ohne Kündigung".

### Fixed

- Verbrauch nach einem Vertragsende ohne Nachfolger kostete 0 € (CALC-10).
- Ein ungültiger Abrechnungsstichtag ergab ein unmögliches Datum und null
  verbleibende Monate im Saldo (CALC-24).
- Derselbe Zähler außer Betrieb ergab im PDF-Jahresbericht und in der
  Effizienzklasse eine andere Jahressumme als in der Verbrauchsansicht
  (CALC-15).
- Saldo-Karte offener Verträge: Sie nannte „geschätztes Ende … (offener
  Vertrag, +12 M)", gerechnet wird aber bis zum nächsten Abrechnungsstichtag.
  Jetzt steht dort „nächste Abrechnung: …".

### Migration

Keine. Schema bleibt 1.5.0. Verträge ohne die neuen Felder laufen weiter:
Ohne `auto_renews` verlängert sich ein Vertrag ohne Nachfolger, die
Kündigungsfrist bleibt in Monaten.

### Tests

- Neu: `ContractDayAccurateTest` (13 Tests: Preisänderung zur Monatsmitte,
  Verlängerung, Kündigung, Lücke zwischen Verträgen, Stichtag und Erinnerung,
  verpasste Frist, Preiserhöhung, anteilige Abschläge, Prognose),
  `TotalsAndSettingsRulesTest` (4), drei neue Fälle in
  `TariffComparisonServiceTest`. Der Test, der den Monatsersten festschrieb,
  ist bewusst umgeschrieben (`testContractSwitchMidMonthSplitsTheMonthByDay`).
- 398 Testmethoden (vorher 379), Frontend-API-Shape 50/50, Browser-Render
  76/76. Jede neue Regel hat eine Gegenprobe (26, alle rot).

### Lessons Learned

- Ein Test kann auch einen Fehler festschreiben — dann wird er umbenannt und
  begründet, nicht still angepasst.
- Ohne Datensatz ist nicht null: Wo Daten fehlen, gehört die fachlich
  richtige Annahme hin, als Annahme gekennzeichnet.
- Eine Erinnerung zählt bis zum letzten Tag, an dem man handeln kann.
- Ein Vergleich braucht denselben Zeitraum.
- Eine wirkungslose Einstellung entfernt man nicht still aus der API.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

---

## [2.8.1] — 2026-09-25 — Saldo ohne Messwerte

PATCH-Release. Kein Schema-Bump, keine Datenmigration.

### Fixed

- **Verbrauchsansicht brach mit HTTP 500 ab**, wenn an einem Zähler ein
  Vertrag mit Abschlägen hängt (Gas, Strom, Fernwärme), aber noch keine zwei
  Ablesungen vorliegen — der übliche Einstieg: erst den Vertrag anlegen, dann
  ablesen. Dasselbe, wenn alle Ablesungen vor einer frisch gesetzten Zäsur
  liegen. Die in v2.8.0 eingeführte Saldo-Hochrechnung hatte dann nichts
  hochzurechnen und rief eine leere Schätzung auf; `GET …/contract-status`
  antwortete mit 500, und die Ansicht zeigte nur noch die Fehlermeldung.
  Jetzt rechnet der Saldo bis heute mit Grundpreis und Abschlägen und ohne
  geschätzten Verbrauch (`projection_method: "flat_average"`).

### Tests

- Neu: `testBalanceWithoutUsableMonthsDoesNotFail` (beide Fälle); per
  Gegenprobe als greifend nachgewiesen. 379 Testmethoden.

### Lessons Learned

- Jede neue Hochrechnung braucht den Fall „nichts hochzurechnen". Die
  Browser- und Shape-Tests laufen gegen die vollständigen Demo-Daten und
  sehen den Einstieg eines neuen Nutzers nie; der Fehler fiel beim Schreiben
  eines Tests für das nächste Paket auf.

---

## [2.8.0] — 2026-09-25 — Rechnen wie die Abrechnung

MINOR-Release (F1013). Kein Schema-Bump, keine Datenmigration. Neue Felder
sind additiv; drei alte Felder sind als veraltet markiert und werden weiter
geliefert.

**Der Anlass.** Das Gesamtreview hat die Rechenkerne gegen synthetische Daten
mit bekannter Wahrheit geprüft. Auf sauberen Daten meldete die App jeden
Sommer der Heizarten als Anomalie, die Wetterbereinigung verglich Januar mit
Oktober („+58 %"), eine Prognose ohne eigenen Januar setzte für ihn weniger als
ein Zehntel an, und der Saldo zählte Abschläge nur für abgelesene Monate
(Review CALC-02, -03, -05, -06, -08, -12, -13, -14, -22, -30, FE-18, DOC-08, API-24, UI-36).

### ⚠️ Für bestehende Installationen

- **Werte ändern sich** — Klasse B der Stabilitätszusage: Die dokumentierten
  Felder bleiben, ihre Berechnung wird korrigiert.
  - **Saldo** (`contract-status`, Saldo-Karte): `advance_paid` zählt die
    Abschläge nach Kalender bis einschließlich des laufenden Monats, die Kosten
    reichen bis heute — ab der letzten Ablesung geschätzt und so ausgewiesen.
    Wer länger nicht abgelesen hat, sieht einen anderen, richtigen Saldo.
  - **Anomalien und Empfehlungen:** neue Erwartung je Monat und robuste
    Streuung. Auf den Demo-Daten sinken die Empfehlungen von 7 auf 2 und die
    Anomalien von 22 auf 7. Entfallen sind Trend- und Sommermeldungen für
    Heizöl und Pellets (Artefakte der Gradtagverteilung), ein halber
    Strom-März und Fernwärme-Sommer mit der Erwartung 0; die verbliebenen
    Meldungen sind echte Abweichungen in den Daten.
  - **Prognose:** Heizgradtage aus dem Klimanormal; Kalendermonate ohne eigene
    Historie kommen aus dem Modell. Bei kurzer Historie ändert sich der
    Jahreswert deutlich.
  - `hdd` zählt nur noch die Tage mit Verbrauch (Teilmonate); das
    Knickmodell ist stetig, seine Parameter und sein R² ändern sich.
- **Neu: täglicher Abruf bei Open-Meteo.** `weather_auto_fill` (Default an)
  war bisher ohne Wirkung. Jetzt holt die App beim Öffnen höchstens einmal am
  Tag die fehlenden Temperaturen und beim ersten Mal das Klimanormal
  (30 Jahre). Übermittelt wird nur der Standort, auf zwei Nachkommastellen
  gerundet (rund 1 km). Wer das nicht will: *Einstellungen → Wetter
  automatisch füllen* aus. Der README-Satz „stellt keine externen Anfragen"
  ist entsprechend geändert.
- **`confidence_band_sigma`** (Default 1,28) wirkt jetzt: Es bestimmt die
  Breite des Prognosebands (1,28 σ ≈ 80 % der Jahre).

### Deprecated

- `expected_hgt`, `weather_adjusted` und `delta_pct` in den Monatszeilen von
  `GET …/consumption`. Nachfolger: `expected_heat`, `heat_adjusted`,
  `weather_delta_pct`. Die alten Felder werden unverändert weiter geliefert
  und entfallen frühestens mit v3.0.0. `weather_adjusted` skalierte auch das
  Warmwasser mit dem HGT-Verhältnis (ein September wurde um 54 % „bereinigt"),
  `delta_pct` maß die Jahreszeit statt des Mehrverbrauchs.

### Added

- **Klimanormal (CALC-30):** Tagesmittel der letzten 30 vollen Kalenderjahre
  am Standort, einmal geholt und nur als Kennzahlen gespeichert
  (`data/climate_normal.json`): Heizgradtage je Kalendermonat mit Streuung
  für Heizgrenzen von 10 bis 22 °C. Neu geladen bei Umzug (> 0,05°) oder
  neuem Jahr. Ohne Klimanormal rechnet die App mit der eigenen
  Temperaturhistorie und sagt das dazu.
- **Heizmodell je Zähler (CALC-05):** `Verbrauch = a × HGT + c × Tage` —
  Verbrauch je Gradtag und Grundlast je Tag, gefittet ohne Achsenabschnitt
  über alle Monate ab der Zäsur (Sommer eingeschlossen), mit einem
  Robustheitsschritt. Daraus je Monat `expected_heat`, `weather_delta_pct`,
  `hdd_normal` und `heat_adjusted` (umgerechnet wird nur der Wettereinfluss
  laut Modell, die eigene Abweichung des Monats bleibt; unter der Grundlast
  bleibt ein Monat, wie er ist).
- **Unsicherheitsband der Prognose (CALC-13):** je Monat `band_low`/
  `band_high` und fürs Jahr `annual` (`value`, `low`, `high`, `sigma`,
  `level_pct`) aus der Streuung der Winter und dem Rauschen des Modells;
  dazu `hdd_source`, `climate_normal` und `warnings` (`history_short`,
  `no_climate_normal`). Die Prognoseansicht zeigt das Band als Fläche und
  eine Zeile „Jahr: …, in 80 % der Jahre zwischen … und …".
- **Saldo nach Kalender (CALC-02):** neue Felder `balance_as_of`,
  `projection_method`, `measured_until`, `cost_to_date`,
  `energy_cost_to_date`, `base_to_date`, `bonus_to_date`,
  `estimated_cost_to_date`, `estimated_cost_remaining`, `advance_remaining`,
  `suggested_advance`, `projection_factor`. Die Schätzung seit der letzten
  Ablesung läuft je Tag über das Heizmodell (bzw. die Tagesrate des
  Kalendermonats) und folgt dem jüngsten gemessenen Niveau (Faktor 0,5–1,5).
  Die Saldo-Karte schlüsselt die Kosten in Arbeitspreis und Grundpreis auf,
  nennt Mess- und Schätzzeitraum und schlägt bei spürbarer Abweichung einen
  Abschlag vor.
- **Temperaturen mit Quelle (DOC-08):** Jeder Tag trägt `source`
  (`archive`, `forecast`, `csv`, `manual`). Vorhersagen werden durch
  Archivwerte ersetzt, sobald diese vorliegen; eigene Werte nie.
  `POST /api/temperatures/sync-open-meteo` kennt `reload=1` (auch ältere
  Werte durch Archivwerte ersetzen) und `auto=1` (höchstens einmal am Tag)
  und liefert `measured_until`, `forecast_until` und den Status des
  Klimanormals. Die Temperaturansicht nennt, bis wann gemessen und bis wann
  vorhergesagt ist.
- **Wirkung einer Maßnahme mit Beleg (CALC-13):** `baseline_comparison`
  trägt `se` je Steigung, `significant` (Test der Steigungsdifferenz) und
  `delta_pct_ci95`; die Analyse sagt, ob der Unterschied belegt ist.
- **Regressionen:** `curve` (Kurvenpunkte vom Backend), `se_a` beim linearen
  Modell, `regression_point` je Monat; für Heizöl und Pellets
  `regressions_note: "delivery_modelled"` statt Kurven.
- Tarifwechsel: Der Block `forecast` trägt `warnings`, `hdd_source` und
  `annual_band`.

### Changed

- **Eine Regel für die Punkte der Heizkurve (CALC-14, FE-18):** Analyse,
  Bereinigung, Prognose und Anomalien wählen ihre Monate über
  `isRegressionCandidate()` — genug Tage, Temperaturen für ≥ 90 % der Tage,
  genug Heizgradtage. Derselbe Zähler zeigte bisher R² 0,42 in der Analyse
  und 0,56 in der Prognose. Das Streudiagramm zeichnet Monate außerhalb des
  Fits hohl und die Kurven aus dem Backend.
- **Heizgradtage eines Monats** zählen nur die Tage mit Verbrauch
  (`temp_days` sagt, für wie viele Temperaturen vorliegen).
- **Anomalien (CALC-06):** Erwartung je Monat aus dem Heizmodell bzw. aus
  demselben Kalendermonat anderer Jahre (im ersten Jahr den Nachbarmonaten),
  nie aus dem geprüften Monat selbst; Median und MAD statt Mittel und
  Standardabweichung, mit einer Untergrenze von 10 % eines typischen Monats.
  Heizöl und Pellets liefern keine Anomalien mehr.
- **Empfehlungen:** R1 misst am Heizmodell, R2 vergleicht die bereinigten
  Werte mit denselben Monaten des Vorjahrs (ab neun Paaren), R3 nur volle
  Monate und ohne Lieferarten, R4 aus der Anomalie-Erkennung (bisher lief R4
  für Wasser nie, weil es `kwh` las) und ohne PV.
- **Prognose (CALC-03, CALC-12):** Saisonprofil als Tagesrate; der
  Temperaturversatz verschiebt die Heizgrenze statt linear über alle
  Monatstage; Abschläge aus dem effektiven Zahlungsplan; nach dem Ende des
  letzten Vertrags läuft er als Annahme weiter (`contract_assumed`, in der
  Tabelle mit Sternchen). Die Spalte „Methode" ist übersetzt.
- **Knickmodell (CALC-22):** stetig — Sockel und Heizast treffen sich im
  Knick.
- **Analyse:** Hinweis unter der Modelltabelle: R² misst die Anpassung an
  die gezeigten Monate, keine Vorhersagegüte.
- **Verbrauchsansicht:** Liegt die letzte Ablesung im laufenden Jahr zurück,
  heißt die Abschlagskachel „Abschläge bis ‹Datum›" — sie summiert
  abgelesene Monate, die Saldo-Karte rechnet nach Kalender.
- PDF-Jahresbericht: bereinigte Werte aus dem Heizmodell, mit Legende.

### Fixed

- Analyse: Die Überschrift sprach von vier Regressionsmodellen (es sind
  fünf), die Sigmoid-Formel zeigte bei negativem θ₀ „HGT−-10.0", Koeffizienten
  und R² standen mit Dezimalpunkt statt im Zahlenformat der Sprache. Die
  Prognosetabelle zeigte die Methode als Rohwert `blend(reg=…)`.
- Doku: Die Saldo-Formel im Wohnungs-Szenario hatte das umgekehrte
  Vorzeichen; veraltete Service- und Controller-Zahlen in Architektur-Doku
  und README entfernt statt nachgezählt.

### Tests

- Neu: `WeatherModelTest` (20 Tests, synthetische Daten nach
  `a × HGT + c × Tage`), `TemperatureSyncTest` (11, Open-Meteo als Attrappe
  über das neue Interface `WeatherSource`); `BaselineCutoffTest` an die neue
  Erwartung angepasst; Roundtrip von `source` im Backup.
- 378 Testmethoden (vorher 346), Frontend-API-Shape 49/49, Browser-Render
  73/73. Jede neue Rechenregel hat eine Gegenprobe (25, alle rot).

### Lessons Learned

- Eine Erwartung, die den geprüften Wert enthält, prüft nichts — Erwartungen
  gehören zum Monat, der geprüfte Wert nie in die eigene Erwartung.
- Synthetische Testdaten müssen die alte Rechnung widerlegen können: Mehrere
  Regeln waren auf glatten Daten auch ohne sich selbst grün.
- Ein Saldo folgt dem Kalender, nicht den Ablesungen — und eine
  Aufschlüsselung muss ihre Summe ergeben.
- Wer eine wirkungslose Einstellung zum Leben erweckt, prüft, welche
  Doku-Aussagen an ihrem Nichtstun hingen („stellt keine externen Anfragen").
- Eine Formel für Jahreswerte taugt nicht ungeprüft für Monate: Die
  Heizanteil-Skalierung nach VDI 3807 machte im PDF der Demo aus einem warmen
  September +32 %. Aufgefallen ist es erst im fertigen Bericht, nicht im Test.

Ausführlich: [Release-Prozess §5](docs/entwicklung/release-prozess.md).

---

## [2.7.0] — 2026-09-25 — Länderprofile

MINOR-Release (N1014). Kein Schema-Bump, keine Datenmigration. Vier neue
Einstellungen mit Defaults, die dem bisherigen Verhalten entsprechen — wer
nichts umstellt, merkt an bestehenden Schnittstellen nichts.

**Der Anlass.** Die Oberfläche spricht seit v2.0.0 sieben Sprachen, alles
andere war deutsch geblieben: Euro und Cent, Effizienzklassen nach dem
Gebäudeenergiegesetz, der deutsche Strommix als CO₂-Faktor, 15 °C Heizgrenze,
Leipzig als Wetterstandort, Europe/Berlin — und das Backend schrieb Zahlen
fest deutsch: Im englischen PDF stand „10.359 kWh". Ein Länderprofil bündelt
diese Voreinstellungen jetzt für Deutschland, Österreich, die Schweiz,
Frankreich, Italien, Spanien, Portugal, die Niederlande und das Vereinigte
Königreich (Review I18N-01 bis -05, I18N-17 teilweise, MKT-21).

### ⚠️ Für bestehende Installationen

- **Nichts umstellen = nichts ändert sich.** Die Defaults sind das deutsche
  Profil, und das deutsche Profil ist das bisherige Verhalten — ein Test hält
  beides gleich. Englische Oberflächen schreiben weiter englische Zahlen.
- **PDF-Jahresbericht und Empfehlungstexte** schreiben Zahlen, Beträge, Daten
  und Monate jetzt in der Sprache der Oberfläche: In einer englischen
  Installation wird aus „10.359 kWh" „10,359 kWh", aus „2025-01" „Jan 2025".
- **Wer das Land wechselt**, sieht die Effizienzklasse nur noch in
  Deutschland; andere Länder zeigen die Kennzahl kWh/m²·a ohne Klasse.

### Added — Länderprofile

- **Einstellungen → Sprache & Land:** Land, Währung und Zeitzone neben der
  Sprache; alle vier wirken sofort. Beim Wechsel des Landes zeigt ein Dialog,
  welche Werte das Profil ändern würde (bisher → neu, mit Quelle des
  CO₂-Faktors): **Alle übernehmen**, **Nur Land ändern** oder **Abbrechen**.
  Zähler, Verträge und Ablesungen bleiben unberührt.
- **Erststart nach Browsersprache (I18N-01):** Ein leeres Datenverzeichnis
  übernimmt Sprache und Land aus `Accept-Language` („fr-CH" → Französisch,
  Schweiz); die Standardzähler heißen gleich richtig („Compteur principal").
  Geschrieben werden nur Werte, die vom Default abweichen — ein deutscher
  Erststart schreibt nichts fest, spätere Default-Korrekturen greifen weiter.
- **Profile (SSOT `src/Config/Countries.php`):** Währung, Zeitzone,
  Heizgrenze nach nationaler Gradtag-Konvention (FR 18 °C, IT 20 °C, NL 18 °C,
  UK 15,5 °C), CO₂-Faktor Strom (Ember 2024 über Our World in Data; DE behält
  380 g/kWh), Wetterstandort (Hauptstadt), Effizienzskala, Brennwert-Einheit.
- **Währung (I18N-03):** EUR, CHF, GBP. Symbol und Untereinheit in allen
  Texten („Rp./kWh", „p/kWh", Achsen in CHF oder £). Beträge werden **nicht**
  umgerechnet; die Datenfelder (`ct_per_kwh`, `*_eur`) bedeuten Haupt- und
  Untereinheit der gewählten Währung.
- **Gas (I18N-05):** Brennwert-Eingabe in kWh/m³, MJ/m³ oder GJ/Smc,
  gespeichert immer in kWh/m³; Hinweise für britische, italienische und
  niederländische Rechnungen. Im Gasvertrag rechnet **„Preis je m³
  umrechnen"** einen Arbeitspreis je m³ oder Smc in ct/kWh um — geteilt durch
  den Brennwert am gewählten Tag — und trägt ihn auf Wunsch ein.
- **Temperaturen:** Hinweis, wenn der Standort noch die Voreinstellung des
  Landes ist (die Gradtagzahlen rechnen dann mit dem Wetter eines anderen Orts).
- **`GET /api/countries`** — die Profile (Klasse C).
- Neues Kapitel [Länderprofile](docs/verstehen/14-laenderprofile.md) (DE/EN).

### Changed

- **Schreibweise aus Sprache und Land (I18N-17, teilweise):** Wird die Sprache
  im Land gesprochen, verfeinert das Land die Region (de-AT „€ 1.234,56",
  de-CH „1'234.50", fr-CH). Sonst gilt die Region der Sprache — Englisch in
  Deutschland bleibt en-GB. Das Backend folgt derselben Regel.
- **Effizienzklasse nur mit Skala (I18N-04):** Heute hat nur Deutschland eine
  (GEG). Andernorts sind die Klassenfelder `null`, `scale` ist `null`, und
  `scale_note` nennt den Grund; die Empfehlung „schwache Effizienzklasse"
  entfällt dort. Dashboard und PDF zeigen die Kennzahl ohne Klasse.
- **Empfehlungstexte:** Monate als „Jan. 2025" statt „2025-01", Zahlen mit
  landesüblichem Dezimalzeichen.
- **PDF:** Stufe der Empfehlung aus dem Katalog („[Dringend]" statt
  „[URGENT]").

### Changed — Schnittstellen (additiv)

- `GET|PATCH /api/settings`: neue Schlüssel `country` (Default `DE`),
  `currency` (`EUR`), `timezone` (`Europe/Berlin`), `gas_cv_unit` (`kwh`).
  Unbekannte Werte → 400 `errors.settings.valueInvalid`.
- `GET /api/benchmarks/efficiency`: neue Felder `scale`, `scale_note`.
- CSV-Spaltenköpfe mit Währung nennen die gewählte Währung („Kosten (CHF)");
  für Euro unverändert.

### Fixed

- **PDF-Jahresbericht (I18N-02):** Zahlen, Beträge, das Erstellungsdatum und
  die Monate standen in jeder Sprache deutsch formatiert, Beträge immer in €.
- **Termine:** Fälligkeiten standen im Dashboard und in der Terminliste als
  „2026-07-22"; ebenso die Zäsuren am Zähler und die Vorschau der
  v0.9.0-Migration.
- **Wetterdaten:** Die Tagesmittel von Open-Meteo wurden immer in
  Europe/Berlin gebildet — außerhalb dieser Zeitzone lag jede Tagesgrenze
  daneben. Jetzt gilt die Zeitzone der Installation.

### Migration

Keine. Schema bleibt 1.5.0. Die neuen Schlüssel erscheinen in
`settings.json` erst, wenn sie vom Default abweichen.

### Tests

324 → 346 Testmethoden (380 Fälle): `CountriesTest` (Profile vollständig,
DE-Profil = ausgelieferte Defaults, Namen in allen Katalogen,
Accept-Language, Einheiten Frontend = Backend), `CountryProfileTest`
(Schreibweise für acht Sprach-Land-Kombinationen, Währung in Katalogtexten,
kein fest eingeschriebenes Währungszeichen, Validierung, Effizienz ohne
Skala, PDF in Englisch und für Österreich, Zeitzone der Wetterabfrage),
`FirstStartProfileTest` (Erststart über einen echten `php -S`-Server mit
fr-FR, en-GB und de-DE). Frontend ohne Server: `format.test.mjs` erweitert
(Region, Währung, Katalog-Platzhalter, Gas-Einträge; 62 Prüfungen). API-Shape
44/44 und Browser-Render 64/64 — neu: Länderprofile, Effizienzskala,
Länderauswahl, Brennwert-Einheit und die Umrechnungshilfe. **14 Schutzstellen per
Gegenprobe als greifend nachgewiesen.** Im Browser abgenommen:
Länderwechsel mit Dialog, Österreich (Formate, Effizienz ohne Klasse),
Vereinigtes Königreich (£, MJ/m³), Umrechnungshilfe — bei 1280 und 375 px.

**Doku** DE + EN: Kapitel Länderprofile, API-Referenz (Route, Einstellungen,
`scale`), Datenmodell, Gas, UI-Referenz mit neuen Screenshots, README.
45 neue Katalogschlüssel × 7 Sprachen; 36 Texte tragen die Währung jetzt als
Platzhalter (`{cur}`, `{minor}`, `{code}`).

### Lessons Learned

- **„Sprache-Land" ist nicht immer eine Region, die jemand will.** Der erste
  Entwurf bildete `${sprache}-${land}` — für Englisch mit dem Default-Land DE
  also „en-DE", und `Intl` schreibt dort deutsche Zahlen. Jede bestehende
  englische Installation hätte sie über Nacht bekommen. Ein älterer Test fiel
  darüber; die Regel lautet jetzt: Das Land verfeinert nur Sprachen, die dort
  gesprochen werden.
- **Ein Default-Profil ist ein Versprechen an alle Bestandsinstallationen.**
  Dass das deutsche Profil genau den bisherigen Defaults entspricht, prüft
  ein Test — sonst würde eine kleine Abweichung (Standortname, CO₂-Wert) still
  jede bestehende Installation verändern, sobald jemand „Alle übernehmen"
  anbietet.
- **Beim Erststart nur Abweichungen schreiben.** Wer alle Profilwerte
  festschreibt, friert die Defaults ein: Eine spätere Korrektur (etwa der
  CO₂-Faktoren) erreichte neue Installationen nicht mehr.

---

## [2.6.0] — 2026-09-25 — Anmeldung, Plausibilität, sichere Backups

MINOR-Release (N1013). Kein Schema-Bump, keine Datenmigration. Alles Neue ist
**opt-in oder additiv**: Wer nichts einschaltet, merkt an bestehenden
Schnittstellen nichts — außer dass Fehler jetzt früher und deutlicher
gemeldet werden.

**Der Anlass.** Paket B des Gesamtreviews (Sicherheit und Datensicherheit).
Drei Befunde wogen am schwersten: Ohne Anmeldung konnte jeder im Netz alles
lesen und löschen, und auf Apache-Instanzen waren `data/` samt Vollbackups
sowie `.git/` per HTTP abrufbar. Ein einziger falscher Zählerstand — etwa eine
0 aus Home Assistant — machte aus einem normalen Monat einen Verbrauch in Höhe
des ganzen Zählerstands. Und ein Backup-Import schrieb ungeprüft Topf für Topf;
ein fehlerhaftes Backup legte danach Übersicht und Auswertungen lahm.

### ⚠️ Für bestehende Installationen

- **Nichts einschalten = nichts ändert sich.** Die Anmeldung ist standardmäßig
  aus; Home Assistant, Skripte und Backups laufen unverändert weiter.
- **Apache/Synology:** Die `.htaccess` sperrt jetzt `data/`, `src/`, `.git/`
  und andere Nicht-Auslieferungsdateien (404). Voraussetzung wie bisher für die
  Cache-Regeln: `AllowOverride FileInfo` und `mod_rewrite`. Prüfen:
  [Sicherheit → Webserver](docs/betrieb/sicherheit.md).
- **Home Assistant:** Ein Wert, der **kleiner** ist als der vorige desselben
  Zählers, wird weiter angenommen (201), aber als Verdacht markiert und zählt
  erst nach Bestätigung. Wer die Anmeldung einschaltet, braucht für den Push
  einen Token.
- **Entwicklungsserver:** immer `php -S 127.0.0.1:8080 router.php` — ohne
  Router liefert PHP jede Datei aus, auch `data/`.

### Added — Anmeldung (opt-in)

- **Passwort-Anmeldung** in *Einstellungen → Anmeldung & Zugriff*: einschalten,
  ändern, ausschalten (mit dem bisherigen Passwort). Sitzungs-Cookie 30 Tage,
  HttpOnly, SameSite=Strict, `Secure` hinter HTTPS; nach fünf Fehlversuchen in
  15 Minuten 5 Minuten Sperre; ein neues Passwort meldet alle anderen Geräte ab.
  Anmeldebildschirm und **Abmelden** in der Kopfleiste.
- **Anmeldung über einen vorgeschalteten Proxy** (Authelia, Authentik …):
  `ET_AUTH=proxy`, Benutzer aus `Remote-User`/`X-Forwarded-User` — nur von
  Adressen in `ET_TRUSTED_PROXIES`.
- **API-Schlüssel für Skripte** (`Authorization: Bearer etk_…`), Berechtigung
  *Lesen* oder *Verwalten*, Klartext einmalig, „zuletzt benutzt".
- **Umgebungsvariablen** `ET_AUTH`, `ET_ADMIN_PASSWORD_HASH`,
  `ET_TRUSTED_PROXIES`, `ET_ALLOWED_HOSTS` (DNS-Rebinding → 421),
  `ET_FRAME_ANCESTORS`, `ET_DEBUG`.
- Mit eingeschalteter Anmeldung braucht der Home-Assistant-Push einen Token;
  `/api/health` antwortet ohne Anmeldung nur mit `{status, version}`.

### Added — Plausibilität der Zählerstände

- **Rückfragen vor dem Speichern** (Ablese-Dialog und Zählerstand-Erfassung):
  Tagesverbrauch über dem Dreifachen des üblichen, „Komma vergessen?",
  kleiner als der letzte Stand (mit Link zum Zählertausch), Datum in der
  Zukunft, schon ein Stand am selben Tag (**Ersetzen** statt doppeln).
  Hinweise schon beim Tippen; wer ablehnt, behält die Eingabe.
- **Ausreißer fallen aus der Rechnung.** Eingeklemmte Spitzen und Dellen
  desselben Geräts werden erkannt und übergangen; die Verbrauchsansicht nennt
  sie in einem Hinweis und markiert sie in der Tabelle. Bis v2.5.3 zählte das
  Intervall nach einer 0 den ganzen Zählerstand als Verbrauch.
- **Verdacht aus Home Assistant:** fallende Werte gespeichert, markiert
  („PRÜFEN"), per ✅ zu bestätigen.
- **Überlauf des Zählwerks:** Mit gepflegten *Stellen des Zählwerks* (Zähler
  bearbeiten) ist 99.998 → 12 ein Verbrauch von 14.
- Ein **fallender Stand ohne Tausch** wird gemeldet statt still verworfen.

### Added — Backups und Snapshots

- **Import mit Prüfung und Vorschau:** Jeder Topf wird vor dem Schreiben
  geprüft; ein fehlerhaftes Backup ändert nichts und nennt die Fundstellen.
  Die Vorschau zeigt, was eingespielt wird und was unverändert bleibt.
  Scheitert eine Datei mitten im Schreiben, werden die schon geschriebenen
  zurückgesetzt. Die Hülle von `GET /api/backup/export` wird akzeptiert.
- **Snapshots verwalten:** Liste mit Zeitpunkt, Anlass und Größe;
  herunterladen, einspielen (vorher Sicherung des jetzigen Stands), löschen.
  Aufräumen: eigene die letzten zehn, automatische 30 Tage (mindestens drei je
  Anlass). Scheitert der Sicherungs-Snapshot, wird nicht mehr still ohne
  Rückweg eingespielt (409, nur mit ausdrücklicher Zustimmung).
- **Ausgeblendete Empfehlungen** gehören jetzt zum Backup (Lektion 18).
- Große Backups: Snapshots entstehen gestreamt; das Docker-Image bringt eine
  `php.ini` mit (256 MB, 32 MB Upload, 120 s).

### Security

- Webserver-Regeln für Apache (`.htaccess`, `data/.htaccess`), nginx und den
  Entwicklungsserver: Nutzdaten, Quelltext, `.git/` und Punktdateien werden
  nicht mehr ausgeliefert.
- **Content-Security-Policy** mit Nonce, `frame-ancestors 'self'` (einbetten
  nur für freigegebene Adressen, Einstellung *Einbetten*),
  `Referrer-Policy`, `Permissions-Policy`, kein `X-Powered-By`.
- **Fehlerantworten ohne Interna:** Datei, Zeile und Pfade nur mit
  `ET_DEBUG=1`; ein 500 nennt eine Fehler-ID, die Einzelheiten stehen im Log.
- **Downgrade-Schutz:** Daten einer neueren Version werden erkannt; die App
  schreibt nichts (503) statt sie still auf das alte Schema zurückzustempeln.
- **CSV-Export:** Zellen, die mit `= + - @` beginnen, werden neutralisiert
  (Formel-Einschleusung in Excel).
- Docker: Anwendungscode gehört `root`, OPcache an, Build mit Provenance und
  SBOM; Dependabot schlägt Updates für Basis-Image und Actions vor.
- `.gitignore` als Whitelist für `data/` — Laufzeitdateien mit Nutzdaten
  können nicht mehr versehentlich ins Repository geraten.

### Changed — Schnittstellen (additiv)

- **Stabile Fehlercodes:** jede Fehlerantwort trägt `code` (Katalogschlüssel);
  Skripte werten ihn statt des übersetzten Texts aus.
- **Stabilitätszusage** mit drei Klassen (Fremdsysteme, Auswertungen,
  Oberfläche) und Regeln für Änderungen — siehe
  [API-Referenz](docs/referenz/api.md).
- `HEAD` wie `GET`, falsche Methode → `405` mit `Allow` (bisher 404);
  unbekannter Datensatz in der URL einheitlich `404` (bisher teils 400).
- `/api/health`: `status` (ok/degraded/error), `checks`, `last_ingest`,
  HTTP 503 bei `error` — der Docker-Healthcheck erkennt Störungen jetzt.
- Neue Felder: `warnings` (Verbrauch je Zähler), `is_suspect`/`source`
  (Ablesung), `digits` (Gerät), `typical_per_day`/`suspect_count`/
  `last_reading.id` (Erfassung), `suspect`/`previous` (Ingest),
  `last_used_at` (Token), `ignored_keys` (Einstellungen).
- Parametergrenzen für Prognose, Jahresbericht und Temperatur-Sync (400 statt
  stiller Übernahme).
- Die früher in `docs/API.md` beschriebenen Körper für Zähler (`device {…}`)
  und Zählertausch (`removed_on`, `final_counter`, `new_device {…}`) werden
  als Alias angenommen — bisher wurden sie still ignoriert bzw. abgelehnt.

### Fixed

- **CSV-Import:** Windows-1252-Dateien aus Excel (Umlaute) brachen mit HTTP 500
  mitten im Import ab; jetzt werden sie umgewandelt. Spalten werden an der
  Kopfzeile erkannt — auch das eigene Exportformat lässt sich wieder einlesen.
  Großimporte schreiben einmal statt je Zeile (2.000 Zeilen: rund 4 s → 15 ms,
  lokal gemessen).
- **Leistung:** `settings.json` wurde je Anfrage bis zu 44.000-mal gelesen
  (Gas mit datierten Brennwerten); Einstellungen und Faktoren werden jetzt
  zwischengespeichert, Verbrauchsrechnungen je Datenstand.
- **Service Worker:** API-Antworten wurden im Unterverzeichnis nie für den
  Offline-Betrieb gespeichert, im Wurzelbetrieb dagegen alle — auch das
  Vollbackup. Jetzt: nur eine Freigabeliste von Datenansichten, exakt samt
  Parametern, Downloads nie; offline zeigt die Kopfleiste „Offline – Stand
  vom …".
- **Atomares Schreiben mit `fsync`**; verwaiste Temp-Dateien älter als eine
  Stunde räumt der Health-Check auf.
- **Einstellungen:** Nach einem Import oder Sprachwechsel meldete ein
  veralteter Handler beim Schließen „ungespeicherte Änderungen".
- **Meldungen** lagen bei offenem Dialog über dem Speichern-Knopf und fingen
  dessen Klicks ab; jetzt erscheinen sie dann oben (auf dem iPhone über die
  volle Breite). Netzwerkfehler heißen „Keine Verbindung … – nichts
  gespeichert" statt „Failed to fetch".
- **Unbekannte Einstellungsschlüssel** wurden still verworfen; die Antwort
  nennt sie jetzt (`ignored_keys`).

### Migration

Keine. Schema bleibt 1.5.0. Neue Felder erscheinen erst, wenn sie gesetzt
werden; `data/auth.json` bekommt weitere Einträge erst beim Einschalten der
Anmeldung.

### Tests

285 → 324 Testmethoden (336 Fälle): `ReadingPlausibilityTest`
(Ausreißer, Verdacht, Überlauf, Ingest), `BackupSafetyTest` (Prüfung vor dem
Schreiben, Rückweg, Snapshot-Rotation, Abdeckung aller Schreibstellen),
`CsvImportRobustnessTest`, `LegacyBodyAliasTest`, `AuthFlowTest` (Anmeldung,
Sperre, Schlüssel und Ingest über einen echten `php -S`-Server),
`HealthCheckServiceTest` erweitert; `ReleaseConsistencyTest` prüft jetzt,
dass **jede Route** in der API-Referenz steht (DE und EN). Frontend ohne
Server: `tests/plausibility.test.mjs` (24 Prüfungen, in der CI).
API-Shape 41/41, Browser-Render 58/58. **13 Schutzstellen per Gegenprobe als
greifend nachgewiesen** (Code gebrochen → zugehöriger Test rot): Ausreißer,
Verdacht, Überlauf, Ingest-Markierung, Anmeldung, Host-Liste,
Fehlerdetails, Backup-Prüfung, Downgrade, Zeichensatz, Formel-Neutralisierung,
Alias, Routen-Doku. Im Browser abgenommen: Anmeldung samt
Fehlversuch und Sitzung über Neuladen, Schlüssel, Snapshots, Import mit
Vorschau und Fundstellen, 409-Rückfrage, Rückfragen bei der Erfassung,
Verdacht bestätigen, Zählwerk-Stellen — bei 1440, 393 und 375 px.

**Doku** DE + EN: neues Kapitel [Sicherheit & Netzbetrieb](docs/betrieb/sicherheit.md),
`SECURITY.md`, API-Referenz (Anmeldung, Fehlercodes, Stabilitätszusage,
12 neue Routen), `docs/API.md` an den Code angeglichen, Datenmodell,
Installation, Docker, Home Assistant, Zählerstände, UI-Referenz mit drei neuen
Screenshots; Warnhinweis und Schnellstart mit `router.php` in README und
INSTALL. 152 neue Katalogschlüssel × 7 Sprachen.

### Lessons Learned

- **Das negative Intervall zu verwerfen ist kein Schutz.** Die Rechnung warf
  nach einer 0 nur den Rückgang weg und zählte das nächste Intervall ab dem
  falschen Stand voll. Der Fehler sitzt im **Stand**, nicht im Intervall —
  also muss der Stand heraus (Lektion 6, andere Stelle).
- **Ein Schutz, der eine Tür bewacht, suggeriert ein Schloss.** Der
  Home-Assistant-Token schützte nur den Push, der Text in den Einstellungen
  legte nahe, er schließe die API. Und eine Anmeldung ohne Webserver-Regeln
  wäre über `data/backups/` zu umgehen gewesen — erst die Regeln, dann die
  Anmeldung.
- **Eine Routenliste ohne Test ist eine Behauptung.** `docs/API.md` kannte 37
  von 70 Routen, die Referenz behauptete „68, v1.9.2". Jetzt vergleicht ein Test
  die Routen des Codes mit der Referenz in beiden Sprachen.

---

## [2.5.3] — 2026-09-24 — Keine stillen Fehlbuchungen

PATCH-Release. Kein Schema-Bump, keine Datenmigration, keine geänderte
Schnittstelle. Neu abgelehnt wird nur, was bisher still falsch gespeichert
wurde.

**Der Anlass.** Ein Gesamtreview (Berechnungen, Oberfläche auf Mac und
iPhone, Übersetzungen, Doku, API) fand eine Fehlerklasse quer durch die App:
Eingaben, die nicht passen, wurden nicht abgelehnt, sondern still in etwas
Gültiges verwandelt. Ein leeres Zahlenfeld wurde zur 0, „12345,6" je nach
Browser zu gar nichts, ein nicht verfügbarer Home-Assistant-Sensor zu einem
Zählerstand 0, ein unlesbarer Abrechnungsstichtag zum 1. Januar. Jede dieser
Stellen erzeugt eine Buchung, die plausibel aussieht und Kosten, Saldo und
Prognose verfälscht, bis jemand sie findet. Dieses Release schließt sie.

### ⚠️ Für Home-Assistant-Nutzer

Die Vorlage in den Einstellungen und in `docs/HOME-ASSISTANT.md` enthielt bis
v2.5.2 `"value": {{ states(sensor_entity) | float(0) }}`. Nach einem
HA-Neustart oder Funkaussetzer zum Push-Zeitpunkt wurde damit ein Zählerstand
**0** gebucht; die nächste echte Ablesung zählte als Verbrauch eines einzigen
Tages. **Bitte die Vorlage ersetzen:** `| float` ohne Ersatzwert und vor jedem
Push die Bedingung `has_value(…)`. Die Einstellungen erzeugen die
Automatisierung jetzt fertig aus den Zähler-Aliasen. Außerdem funktionierte
`Authorization: "Bearer !secret …"` aus der Anleitung nie (Antwort `401`):
`!secret` wirkt nur als ganzer Wert — `Authorization: !secret
energietracker_auth`, in der `secrets.yaml` steht `"Bearer et_…"`.
Bestehende Konfigurationen laufen unverändert weiter; der Endpunkt
`POST /api/ingest` ist gleich geblieben.

### Fixed — stille Fehlbuchungen

- **Zahlenfelder** (Ablesung, zentrale Erfassung, Lieferung, Zählertausch,
  Zähler, Vertrag, Wasservertrag, Tarifangebot, Einstellungen, Gasfaktoren,
  Standort, Prognose, Termine): Text mit Dezimaltastatur statt
  `type="number"`, gelesen von einem gemeinsamen Parser, der Komma, Punkt und
  Tausendertrennung versteht. Leer bleibt leer, Unlesbares wird am Feld
  gemeldet — nie mehr eine stille 0.
- **Zählertausch:** Der Endstand ist Pflicht; der Dialog zeigt den letzten
  bekannten Stand, fragt bei einem kleineren Endstand nach und fasst den Tausch
  vor dem Ausführen zusammen. Ein leerer Endstand schloss das alte Gerät
  bisher mit 0 ab — nicht rückgängig zu machen.
- **Leerer Vertrag:** Anbieter oder Tarif sowie mindestens ein Arbeitspreis
  sind Pflicht. Ein versehentlich gespeicherter leerer Vertrag lief als
  „aktiv" und löste ab seinem Beginn den laufenden ab. Neu: Der Beginn ist mit
  dem Tag nach der laufenden Bindung vorbelegt, und bevor ein Vertrag einen
  laufenden ablöst, fragt die App nach. Standard- und Wasservertrag gleich.
- **Dialoge:** Ein Doppelklick auf „Speichern" legte zwei Datensätze an.
  Markieren über den Dialogrand hinaus schloss den Dialog samt Eingaben;
  Escape auf einer Rückfrage schloss auch das Formular darunter; nach
  „Zurück" blieb ein Dialog verwaist offen.
- **Ablesung vor dem Einbau des ersten Geräts** wurde abgelehnt („kein Gerät
  aktiv"). Das traf jede frische Installation, sobald man ältere Stände
  nachtrug — der Standardzähler gilt ab dem Installationstag. Jetzt wird das
  erste Gerät zurückdatiert; Lücken zwischen zwei Geräten bleiben ein Fehler.
- **Bonus mit Gutschrift nach Vertragsende** fiel aus Saldo und Tarifvergleich
  heraus. Er zählt jetzt im letzten Vertragsmonat.
- **CSV-Monatsexport:** Abschlag, Monats-Saldo, Saldo kumuliert und CO₂ waren
  immer leer.
- **Heizöl und Pellets:** „+ Ablesung" legte Datensätze an, die nirgends
  erschienen und nichts bewirkten. Dort steht jetzt „+ Lieferung".
- **Dashboard:** Monate ohne Daten erschienen im Verlaufschart als
  Nullverbrauch; jetzt als Lücke.
- **„Heute"** wurde teils in UTC berechnet — kurz nach Mitternacht war es noch
  gestern.
- **Charts** formatierten Zahlen nach der Browser-Sprache statt der
  App-Sprache („1,000" für tausend neben „1,000" für eins in der Tabelle).

### Security

- **Schreibende Anfragen von fremden Webseiten** werden abgelehnt (`403`,
  geprüft über `Sec-Fetch-Site`, ersatzweise `Origin`). Home Assistant, curl
  und Skripte senden diese Kopfzeilen nicht und sind nicht betroffen.
- **Gespeicherte Werte werden in der Oberfläche escaped**, auch in
  Formularfeldern. Ein unlesbares Datum erscheint als „–" statt roh im HTML;
  präparierte Werte aus einer fremden Backup-Datei konnten bisher Skripte
  ausführen.
- **Datumsfelder werden auf allen Schreibpfaden kalendergenau geprüft:**
  Ablesung, Zähler, Tausch, Vertrag samt Preiszeilen, Boni und
  Sonderzahlungen, Lieferung, Termin, Temperatur, CSV-Import und Ingest. Ein
  „2026-02-30" legte bisher Auswertungen, CSV und PDF lahm.

### Fixed — Speicher

- **Beschädigte Datendatei:** Sie wurde still als leer gelesen, und der
  nächste Schreibzugriff vernichtete den Bestand. Jetzt antwortet die App mit
  `503`, die Datei bleibt unangetastet, und daneben liegt eine
  Quarantäne-Kopie `<datei>.corrupt-<prüfsumme>`.
- **Gleichzeitige Schreibzugriffe** (etwa ein Home-Assistant-Push während
  einer Eingabe) konnten Änderungen verlieren. Eine globale Schreibsperre
  ordnet sie nacheinander.
- **Snapshot vor der Schema-Migration:** Beim ersten Start nach einem Update
  mit neuem Schema entsteht jetzt `data/backups/pre-migration-…`. Die Doku
  versprach diesen Snapshot seit Langem; es gab ihn nicht.

### Changed — Oberfläche

- **iPhone und kleinere Macs:** Die Seite lief in 13 von 21 Ansichten seitlich
  über (am Mac mit 1280 px in der Gas-Ansicht). Jetzt in keiner mehr — geprüft
  über alle 19 Routen bei 375, 393 und 1280 px.
- Nach einem Menüklick lag der **Seitentitel unter der Kopfleiste**, samt den
  Kopf-Aktionen.
- Die **Speichern-Leiste** der Zählerstand-Erfassung überdeckte am Mac die
  Seitenleiste.
- **Sonderzahlungen im Vertragsformular:** eigenes Raster statt zerbrochener
  Zeilen (das Datum war rund 25 px breit, Beträge abgeschnitten).
- **Home-Assistant-Karte:** REST-Command, Eintrag für die `secrets.yaml` und
  eine fertige Automatisierung aus den Aliasen, alle drei zum Kopieren.

### Changed — Texte

- **Glossar:** Das Saldo-Vorzeichen war umgekehrt. Richtig ist Kosten −
  Abschläge: positiv heißt Nachzahlung, negativ Guthaben (DE + EN).
- **Übersetzungen:** Wasser hatte in fünf Sprachen einen „Energiepreis";
  „Rückforderung" las sich in fünf Sprachen wie eine Gutschrift statt einer
  Rückzahlung; EN „Surcharge" (Aufschlag) für Nachzahlung und „Compensation"
  (Schadenersatz) für die Einspeisevergütung.
- **Update-Anleitung:** `docker compose pull` holt die in der
  `docker-compose.yml` eingetragene Version, nicht die neueste; der Rückweg
  nach einer Schema-Migration führt nur über das Backup.

### Schnittstellen

Unverändert: Endpunkte, Felder, Backup-Format 3.0, CSV-Formate,
Docker-Variablen. Neu abgelehnt wird nur, was bisher still falsch gespeichert
wurde: ungültige Kalenderdaten und Beträge, die keine Zahl sind (`400`),
schreibende Browser-Anfragen mit fremdem Ursprung (`403`), Zugriffe auf eine
beschädigte Datendatei (`503` statt leerer Liste).

### Migration

Keine. Schema bleibt 1.5.0.

### Tests

256 → 285 Testmethoden (297 Fälle): `CrossSiteGuardTest`,
`JsonStoreCorruptionTest`, `WriteLockTest` (vier Prozesse schreiben
gleichzeitig, kein Update geht verloren), `MigrationSnapshotTest`,
`InputValidationTest`, `BonusAttributionTest`, `CsvMonthlyExportTest`;
`ReadingEdgeCasesTest` auf die neue Semantik umgestellt. Neu und ohne
Server, beide in der CI: `tests/format.test.mjs` (Zahlenparser,
Datumsformat) und `tests/ha-snippet.test.mjs` — vergleicht die
Home-Assistant-Vorlage der App zeilenweise mit beiden Sprachfassungen der
Anleitung. Browser-Render 58/58. **Sieben Kernannahmen per Toggle als
greifend nachgewiesen**, die HA-Vorlage zusätzlich per Gegenprobe.

**Doku** DE + EN: Home Assistant, Glossar, Installation, Docker.
30 neue Katalogschlüssel × 7 Sprachen; 18 Schlüssel in einzelnen Sprachen
korrigiert.

### Lessons Learned

- **Lektion 24 lebte im Frontend weiter.** `type="number"` liefert für
  „12,5" je nach Browser einen leeren String, und `Number("")` ist 0. Zehn
  Formulare buchten so eine stille 0. Zahlen gehören als Text mit
  Dezimaltastatur erfasst und von **einem** Parser gelesen, der „leer"
  kennt.
- **Eine Vorlage, die Nutzer kopieren, ist Code.** Das HA-Snippet mit
  `float(0)` stand an zwei Stellen, und beide waren falsch. Es lebt jetzt in
  einem Modul, und ein Test hält die Anleitung daneben.
- **Ein Scroll-Rahmen beschneidet nur, was sich an ihm ausrichtet.** Das
  unsichtbare `.sr-only`-Label im Tabellenkopf ist absolut positioniert und
  entkam dem `overflow-x: auto` — die ganze Seite wurde breiter. Rahmen mit
  Überlauf bekommen `position: relative`.

---

## [2.5.2] — 2026-09-15 — Rechnungsprüfung: Zählerstände mit Ableseart

PATCH-Release (UX-Politur). Kein Schema-Bump, keine Datenänderung.

**Der Anlass.** Beim Abgleich zweier echter Jahresrechnungen mit der
Rechnungsprüfung (v2.5.0) fiel auf, woran der Vergleich hakt: Die Rechnung
schneidet ihre Zeilen an Brennwert- und Preisgrenzen mit **geschätzten**
Zwischenständen und markiert das per Fußnote — „vom Marktpartner
übermittelt (geschätzt)", „programmseitig hochgerechnet". Die App zeigte je
Abschnitt nur m³ und kWh; ob ein Abschnitt an einer echten Ablesung oder an
einem interpolierten Zwischenstand endet, war nicht zu sehen, und zum
Zählerstand der Rechnung gab es keine Zahl zum Danebenlegen.

**Neu.** Die Tabelle führt je Abschnitt **Stand alt** und **Stand neu**,
jeder Stand mit seiner **Ableseart** wie die Fußnoten der Rechnung: ohne
Zusatz ein abgelesener Stand, `S` eine als geschätzt erfasste Ablesung, `E`
ein **Ersatzwert** — an diesem Tag gibt es keinen Zählerstand, er ist
tagesgenau zwischen den umschließenden Ablesungen interpoliert. Das sind
genau die Stellen, an denen auch der Versorger schätzt; je weniger `E`,
desto weniger Schätzung steckt im Vergleich. Tooltip je Stand, Fußnote
unter der Tabelle. Über einen Zählertausch hinweg gibt es keinen
fortlaufenden Stand: der Ersatzwert bleibt dann ohne Zahl statt eine
falsche zu zeigen.

**API.** `bill-check`-Zeilen tragen `counter_from`/`counter_to` mit
`counter_from_kind`/`counter_to_kind` ∈ `reading`, `reading_estimated`,
`interpolated`, `null`.

**Tests.** 254 → 256: zwei PHPUnit-Fälle (Interpolation, geschätzte
Ablesung, Verkettung Stand neu = Stand alt; Zählertausch und Tage ohne
Intervall ohne Zahl), API-Shape (Felder, Ablesearten, Verkettung),
Browser-Render führt die Rechnungsprüfung jetzt wirklich aus (Spalten,
`E`-Kürzel mit Tooltip, abgelesene Stände ohne Kürzel, Fußnote). **Sieben
Kernannahmen per Toggle als greifend nachgewiesen.**

**Doku** DE + EN: Gas-Kapitel (Rechnungsprüfung), API-Referenz.
8 Katalogschlüssel × 7 Sprachen.

---

## [2.5.1] — 2026-09-15 — Sonderzahlungen in der Tabelle „Verträge & Abschläge"

PATCH-Release (UX-Politur). Kein Schema-Bump, keine Datenänderung.

**Der Anlass.** Die Tabelle *Verträge & Abschläge* in der Verbrauchsansicht
führte je Vertrag eine Spalte *Bonus*, aber keine Sonderzahlungen — eine
Rückzahlung aus der Jahresabrechnung stand nur in der Saldo-Karte des
laufenden Vertrags und verschwand aus dem Blick, sobald der Vertrag
vergangen war. Beim Nachrechnen einer echten Endabrechnung (v2.5.0,
Rechnungsprüfung) fiel das auf: Der Saldo eines abgeschlossenen Vertrags
war ohne die gebuchte Gutschrift nicht zu deuten.

**Neu.** Spalte **Sonderzahlungen** neben *Bonus*, für jeden Vertrag der
Historie: das **Netto aus Kundensicht** — Rückzahlungen erhalten positiv,
Nach- und Abschlagszahlungen geleistet negativ (dieselbe Größe, die der
Saldo als Sonderzahlungs-Netto addiert), bei mehreren Posten mit Anzahl.
Der Tooltip der Zelle listet jeden Posten mit Datum, Art, Betrag und Notiz;
ein Hinweistext unter der Tabelle erklärt *Bonus* und *Sonderzahlungen*.
Die Spalte erscheint nur bei Verbrauchsarten mit Abschlagsverträgen
(Gas, Strom, Fernwärme) — Wasser und PV-Einspeisung kennen keine
Sonderzahlungen, dort entfällt sie. Entschieden gegen eine gemeinsame
Spalte „Boni & Sonder": Bonus ist Vertragsbestandteil und mindert die
Kosten, eine Sonderzahlung ist Geld außerhalb des Abschlagsplans — zwei
Dinge, die in einer Zahl nicht mehr unterscheidbar wären. Die Tabelle
scrollt in schmalen Ansichten ohnehin horizontal; die Breite war kein
Grund, sie zu verschmelzen.

**API.** `contract-status` trägt je Vertrag `special_payments[]`
(`date`, `kind`, `amount_eur`, `note`; nach Datum sortiert, Beträge
positiv — die Richtung steckt in `kind`). Das Feld fehlt bei Wasser und
Einspeisung; sein Fehlen ist für die Oberfläche das Signal, die Spalte
nicht zu zeigen.

**Tests.** 250 → 254: `ContractStatusSpecialPaymentsTest` (Einzelposten und
Feldsatz, Netto-Vorzeichen, leere Liste, kein Feld bei Wasser), API-Shape
(Posten, Netto = Σ Rückzahlung − Σ gezahlt, Wasser ohne Feld),
Browser-Render (Spaltenkopf mit Erklärung, Zelle mit Netto und Tooltip,
Hinweistext, keine Spalte bei Wasser). **Neun Kernannahmen per Toggle als
greifend nachgewiesen**; ein zehnter Toggle deckte totes `abs()` auf — die
Beträge sind seit dem Speichern positiv — und wurde entfernt.

**Doku** DE + EN: Sonderzahlungen-Kapitel um „Wo Sonderzahlungen
erscheinen", UI-Referenz (Spalten der Vertragstabelle), API-Referenz und
API.md (`special_payments`). 3 Katalogschlüssel × 7 Sprachen.

---

## [2.5.0] — 2026-09-15 — F1012: Gas-Umrechnung mit Stichtagen und Rechnungsprüfung

MINOR-Release. **Schema 1.4.0 → 1.5.0** (additiv, Auto-Migration). Folge von
GitHub **#21** — der Melder wollte Gas in m³ erfassen; das ging immer
(v2.4.2 korrigierte nur das Etikett). Beim Nachsehen fiel auf, was wirklich
fehlte: ein Umrechnungsfaktor, der sich mit der Rechnung ändern darf.

**Das Problem.** Der Energietracker kannte **einen** Faktor
`gas_conversion_factor` für die ganze Historie. Eine Gasrechnung rechnet aber
mit zwei Größen — der **Zustandszahl** (an der Entnahmestelle, praktisch
konstant) und dem **Brennwert** (Periodenmittel des Netzbetreibers, wechselt
mehrmals im Jahr). Eine Jahresrechnung führt typischerweise drei bis vier
Brennwerte mit eigenen Zeiträumen. Wer den Faktor nachzog, veränderte damit
rückwirkend jeden Monat der Vergangenheit; wer ihn stehen ließ, hatte einen
kWh-Verbrauch, der zur Rechnung nicht mehr passte — Kosten je kWh, CO₂ und
Tarifvergleich inklusive.

**Die Lösung — F1012.**

- **Datierte Liste** `gas_conversion_factors` in den Einstellungen: je Eintrag
  Stichtag, Zustandszahl, Brennwert; der Faktor kWh/m³ wird daraus berechnet
  (fünf Nachkommastellen) — wer keine Aufschlüsselung hat, trägt ihn direkt
  ein. Die Zustandszahl wird aus dem letzten Eintrag vorbelegt.
- **Wirksam ist der letzte Eintrag, dessen Stichtag nicht nach dem Tag
  liegt.** Der undatierte Eintrag ist der migrierte Altwert und gilt für alles
  davor — die Historie rechnet exakt wie vor v2.5.0, nichts springt
  rückwirkend.
- **Tagesgenau.** Ein Stichtag mitten im Ableseintervall teilt das Intervall;
  jeder Tag rechnet mit seinem Faktor. Der Versorger tut dasselbe mit
  *geschätzten* Zwischenständen (Ableseart „S"); hier braucht es keine
  Schätzung, weil der Verbrauch ohnehin linear über das Intervall verteilt
  wird.
- **Plausibilitätsprüfung beim Speichern** (Zustandszahl 0,8–1,1, Brennwert
  8–13, Faktor 5–15 kWh/m³, höchstens ein undatierter Eintrag, keine
  doppelten Stichtage, Dezimalkomma erlaubt). Ein Tippfehler wie 115 statt
  11,5 hätte sonst jeden Verbrauch still verzehnfacht. Beim **Lesen** ist die
  Prüfung tolerant — ein Altbestand außerhalb der Bänder wird nicht wortlos
  durch den Default ersetzt.
- **Rechnungsprüfung** in der Gas-Verbrauchsansicht: für einen Zeitraum
  entstehen Abschnitte an jeder Ablesung und jedem Brennwertwechsel, je
  Abschnitt Tage · m³ · Zustandszahl · Brennwert · kWh/m³ · kWh — genau die
  Zeilen der Versorgerrechnung. Abschnitte ohne umschließende Ablesung
  erscheinen ohne Verbrauch, damit die Lücke sichtbar bleibt. Neuer Endpunkt
  `GET /api/utility/gas/meters/{id}/bill-check?from=&to=` (nur Gas).
- Heizöl und Pellets behalten ihren skalaren Faktor.

**Migration 1.4.0 → 1.5.0.** Der Skalar in `settings.json` wird zum
undatierten Listeneintrag; eine bereits vorhandene Liste bleibt unangetastet,
der Schritt ist idempotent. Als Lehre aus v2.4.1 hängt er in
`Migrator::UPGRADE_STEPS` — `needsMigration()` und `migrate()` lesen
dieselbe Liste, `MigrationCompletenessTest` wacht darüber. Der
v0.9.0-Legacy-Import liefert weiter den Skalar und wird im selben Lauf
umgewandelt.

**Oberfläche.** Einstellungen → Gas-Umrechnungsfaktoren als Tabelle mit
Vorschau des berechneten Faktors; Rechnungsprüfung als Karte in der
Gas-Verbrauchsansicht (Zeitraum vorbelegt mit dem gewählten Jahr). 48 neue
Katalogschlüssel × 7 Sprachen (2 entfallen), chirurgisch gesetzt.

**Demo-Daten** führen vier Perioden vor (undatiert 11,5 · 2024 · 2025 ·
Oktober 2025) — Verzeichnis und Backup, mit Gleichstands-Test.

**Tests.** 230 → 250. `ConversionFactorServiceTest` (19 Fälle: Ableitung,
Tagesauflösung, Grenzen, tagesgenaue Teilung am Monats- und mitten im Monat,
abgeleiteter Faktor schlägt mitgeschickten, Rechnungsaufschlüsselung mit
Lücken, Migration idempotent, Liste gewinnt über Skalar); API-Shape
(Settings-Form, `bill-check`-Zeilen, Strom → 400); Browser-Render (Tabelle,
JSON-Feld, Karte nur bei Gas). **12 Kernannahmen per Toggle als greifend
nachgewiesen** — zwei Tests wurden erst dadurch scharf (Stichtag auf
Monatsgrenze hatte die Teilung nie geprüft; die Ableitung war nie gegen
einen mitgeschickten Faktor getestet).

**Doku** DE + EN: `functional/01-gas.md` neu gefasst (Hintergrund, Stichtage,
Rechnungsprüfung), API-Referenz (Settings-Form, neuer Endpunkt),
Datenmodell/Glossar/Übersicht auf Schema 1.5.0, README-Funktionsliste
(F1011 dort nachgetragen).

---

## [2.4.2] — 2026-09-15 — Bugfix: Gas-Zählerstand war in der Erfassung mit kWh beschriftet

PATCH-Release. Kein Schema-Bump, keine Datenänderung. GitHub **#21**.

**Der Fehler.** Die zentrale Zählerstand-Erfassung (`#/zaehlerstaende`)
beschriftete das Eingabefeld für Gas mit „kWh". Ein Gaszähler zählt aber
Kubikmeter; kWh entsteht erst über den Umrechnungsfaktor aus den
Einstellungen. Gespeichert und gerechnet wurde **immer in m³** — nur das
Etikett war falsch. Die Zählerliste der Verbrauchsansicht zeigte korrekt m³.

**Die Ursache.** In der Utilities-SSOT gibt es zwei Einheiten je
Verbrauchsart: `unit` für den Zählerstand (Gas: m³) und `consumption_unit`
für den Verbrauch (Gas: kWh). Der Aggregat-Endpunkt `GET /api/readings-overview`
lieferte seit seiner Einführung (F1004, v1.6.0) **nur** `consumption_unit`. Die
Maske hatte damit keine andere Einheit zur Wahl und beschriftete den Stand mit
der des Verbrauchs. Unter den kumulativen Verbrauchsarten ist Gas die
**einzige**, bei der die beiden auseinanderfallen — Strom, Fernwärme und PV
zählen in kWh, Wasser in m³, jeweils identisch mit dem Verbrauch. Deshalb fiel
der Fehler nur bei Gas auf, und dort seit fünfzehn Releases nicht.

**Der Fix.** Der Endpunkt liefert jetzt beide Einheiten; die Maske beschriftet
Zählerstand, letzten Stand und Differenz-Vorschau mit `unit`. Keine Änderung
an Katalogen nötig — alle Texte tragen die Einheit als Platzhalter.

**Für Betroffene.** Wer dem Etikett gefolgt ist und Gasstände vor der Eingabe
selbst in kWh umgerechnet hat, hat Stände eingetragen, die um den
Umrechnungsfaktor zu hoch sind. Diese Ablesungen in der Verbrauchsansicht auf
den abgelesenen m³-Wert korrigieren; der Verbrauch berechnet sich danach
richtig.

**Tests.** Drei Schichten, jede per Toggle als greifend nachgewiesen:
`ReadingOverviewUnitsTest` (3 Fälle — beide Einheiten je Verbrauchsart gegen
die SSOT, und dass der Gasstand roh gespeichert und erst beim Verbrauch
umgerechnet wird), der API-Shape-Test verlangt `unit` und prüft für Gas
m³/kWh, der Browser-Render-Test verlangt m³ am Gas-Eingabefeld. Wird `unit`
aus der Antwort entfernt, werden alle drei rot; wird nur die Maske
zurückgedreht, der Render-Test. 227 → 230 Tests.

---

## [2.4.1] — 2026-08-20 — Hotfix: die v1.4.0-Migration lief auf Bestandsdaten nicht

PATCH-Release. Kein Schema-Bump, keine Datenänderung am Inhalt.

**Der Fehler.** In v2.4.0 wurde die neue Migrationsstufe `upgradeToV140()` in
`migrate()` eingehängt — aber nicht in `needsMigration()`, die Bedingung, die
`migrate()` überhaupt auslöst. Sie endete weiter bei v1.3.0.

Auf einer **Bestandsinstallation** (Schema 1.3.0, `external_id` vorhanden) lief
damit Folgendes:

1. `needsMigration()` meldete **false** — es gab aus ihrer Sicht nichts zu tun.
2. Der Bootstrap fiel in seinen dritten Zweig `!isAlreadyMigrated() →
   initFresh()`. Dieser Zweig ist als Netz für ein unvollständig angelegtes
   Verzeichnis gedacht und geht davon aus: „nicht migriert und keine Migration
   nötig" heiße „frisches Verzeichnis".
3. `initFresh()` schrieb `meta.json` mit der neuen Schemaversion, ohne die
   Zähler anzufassen.

Danach galt die Installation als migriert, obwohl kein Zähler das Feld
`baseline_events` trug — und die Migration konnte es **nie mehr nachholen**.
Die Anwendung lief weiter, weil alle Lesestellen über `?? []` abgesichert sind;
F1011 war dort schlicht nicht scharf.

**Nutzdaten waren nie in Gefahr.** `initFresh()` legt Dateien nur an, wenn sie
fehlen. Nachgemessen auf der betroffenen Installation: 48 von 49 Dateien
byte-identisch zum Stand davor, alle Zählungen (Ablesungen, Verträge, Zähler,
Lieferungen, Temperaturen, Einstellungen) unverändert. Verändert war
ausschließlich `meta.json` — erkennbar am `created_at` statt `migrated_at`.

**Der Fix.** Die Migrationsstufen stehen jetzt in **einer** Liste
(`Migrator::UPGRADE_STEPS`), aus der `needsMigration()` und `migrate()` beide
lesen. Eine neue Stufe ist ab jetzt ein Listeneintrag, sonst nichts.

**Warum kein Test das gefangen hat:** Alle bestehenden Migrationstests riefen
`needsVXXXUpgrade()` und `upgradeToVXXX()` **direkt** auf — also genau an
`needsMigration()` vorbei. Neu ist `MigrationCompletenessTest` (5 Fälle):

- Ein Reflection-Wächter hält die Liste vollständig: Jede
  `needsVXXXUpgrade()`-Methode **muss** eingetragen sein.
- Zu jeder Prüfmethode muss die Ausführmethode existieren.
- Eine Installation auf dem Vorgängerschema muss migrieren **wollen**.
- Nach der Migration trägt jeder Zähler das Feld, und `meta.json` hat
  `migrated_at` **und** kein `created_at` — Letzteres wäre das Zeichen, dass
  wieder der falsche Zweig lief.
- Ein zweiter Lauf ändert nichts.

222 → 227 Tests. Zwei Toggle-Beweise: Fehlt die v1.4.0-Stufe in der Liste, wird
der Wächter rot; wird `needsMigration()` auf die alte, doppelt gepflegte Form
zurückgedreht, wird der Bestandsdaten-Test rot.

---

## [2.4.0] — 2026-08-20 — Analyse-Zäsur: Auswertungen ab der Sanierung

MINOR-Release. **F1011** (GitHub #20), Schema 1.3.0 → 1.4.0 (additiv).

**Das Problem.** Nach einer baulichen Maßnahme ist ein Gebäude thermisch ein
anderes: Es braucht dauerhaft weniger je Kältegrad. Der Energietracker rechnete
bisher **immer über die volle Historie** — ein Zeitfenster gab es nirgends.
Damit beschreibt die Heizkurve keinen der beiden Zustände, sondern einen
gewichteten Mittelwert aus beiden, und zwar so lange, bis die neuen Monate die
alten überwiegen. Bei zwölf Jahren Historie dauert das Jahre.

Betroffen war weit mehr als das Diagramm. Acht Auswertungen hingen an derselben
Basislinie: die fünf Regressionsmodelle im Analyse-Chart, der Erwartungswert
`expected_hgt`, die Abweichung `delta_pct`, die Prognose (Heizkurve **und**
Saisonmittel), die Anomalie-Erkennung, die Empfehlungen R1/R2/R4 — und über die
Prognose auch der Tarifvergleich. Praktische Folge für Betroffene: Die App
meldete **jeden Monat** „unter dem Mittel", die Mehrverbrauchs-Empfehlung konnte
faktisch nicht mehr auslösen, und der erwartete Jahresverbrauch — die Eingabe
für jeden Tarifvergleich — fiel systematisch zu hoch aus.

**Die Lösung.** Am Zähler lassen sich **Analyse-Zäsuren** eintragen: ein Datum
mit einer Bezeichnung („Dachdämmung", „Wärmepumpe", „neue Fenster"). Wirksam ist
die späteste Zäsur, deren Datum erreicht ist; ein künftiges Datum darf
vorgemerkt werden und wirkt noch nicht. Ohne Zäsur verhält sich alles exakt wie
bisher.

- **Eine Markierung, alle Verbraucher.** Die Monatszeilen bekommen einmal ein
  `pre_baseline` — dort, wo bereits `device_swap` gesetzt wird. Jede Auswertung
  überspringt markierte Zeilen. Damit ist die Bereichsregel per `grep` prüfbar,
  statt in fünf Aggregatoren einzeln nachgebaut zu werden. Genau daran scheiterte
  die Subzähler-Regel aus F1006, die in `forUtility` stand und in drei weiteren
  Auswertungen nicht (behoben in v2.1.3).
- **Daten bleiben sichtbar.** Punkte vor der Zäsur werden im Chart ausgegraut
  statt entfernt — ausgeschlossen wird aus dem *Modell*, nicht aus der Anzeige.
  `weather_adjusted` wird für sie weiter berechnet: Der Wert ist
  gebäudeunabhängig und trägt den Vergleich.
- **Der Übergangsmonat zählt als „davor".** Fällt die Zäsur nicht auf den
  Monatsersten, mischt dieser Monat beide Zustände und bleibt aus dem Modell.
- **Wirkung der Maßnahme.** Beide Epochen werden getrennt gefittet und die
  Steigungen ausgewiesen — Verbrauch je Gradtag, also bereits
  witterungsbereinigt: *„0,42 → 0,28 m³ je Gradtag, −33 %."* Damit deckt der Code,
  was `docs/functional/08-szenario-eigenheim.md` §5 seit jeher als **wertvollste
  Anwendung** beschrieb und was bisher nichts ausrechnete. §5 ist entsprechend
  neu gefasst.
- **Drei stumme Untergrenzen sprechen jetzt.** Unter 12 Monaten entfällt die
  Wetterbereinigung komplett, unter 8 Punkten die Regression, unter 5 Monaten die
  Anomalie-Erkennung — bislang jeweils **wortlos**. Die Oberfläche schreibt nun
  aus, was fehlt und wie viel („Die Regression braucht mindestens 8 Messpunkte ab
  der Zäsur — vorhanden sind 5"). Der Hinweis greift **auch ohne Zäsur**: Wer
  schlicht erst sieben Monate Daten hat, bekommt dieselbe Erklärung. Kein stiller
  Rückfall auf die volle Historie — der wäre die gefährlichste Variante gewesen.

**Schema-Migration** 1.3.0 → 1.4.0: neues Zählerfeld `baseline_events` mit
Default `[]`, idempotent nach dem Muster von `external_id`. Das Feld reist in
`meters.json` automatisch im Backup mit; ein eigener Datentopf hätte in die
hartkodierte `BackupService`-Feldliste gemusst (Falle aus v2.1.2). Ein
Roundtrip-Test hält es trotzdem fest.

**Tests:** neue `BaselineCutoffTest` mit 25 Fällen, dazu ein Demo-Daten-Test.
196 → 222. **17 Kernannahmen per Toggle als greifend nachgewiesen** — jede
Manipulation ging rot, die Syntax jeder manipulierten Datei wurde geprüft, damit
kein Rotlauf durch einen Syntaxfehler als Beweis durchgeht. Zusätzlich 28
Prüfungen über echtes HTTP gegen einen laufenden Server und ein Browser-Durchlauf
der Analyse- und Zählersicht.

**Demo-Daten** führen die Zäsur vor (Gas-Hauptzähler, 2024-08-01), damit der
Vorher/Nachher-Vergleich nach „Demo laden" tatsächlich zu sehen ist — in
Verzeichnisform **und** im Demo-Backup, mit Test auf Gleichstand.

**Sprachen:** 26 neue Katalogschlüssel × 7 Sprachen, chirurgisch in die Kataloge
gesetzt statt sie neu zu formatieren — die Kataloge sind handgepflegt, kein
Dumper reproduziert sie byte-gleich (nachgemessen).

**Doku** DE und EN nachgezogen: Datenmodell, API-Referenz, Architektur,
Szenario-Kapitel.

---

## [2.3.5] — 2026-08-03 — README zeigt, was das Projekt kann

PATCH-Release. Nur Dokumentation und Tests.

### Added

- **Statusabzeichen im README** (DE und EN): CI und Docker-Publish als
  Live-Badges aus GitHub Actions, dazu Version, Lizenz, PHP-Anforderung,
  Testzahl, PWA, Docker-Architekturen, Sprachen, Verbrauchsarten und
  Abhängigkeiten. Bisher standen dort drei Abzeichen; die Eigenschaften, die
  das Projekt ausmachen — installierbar als PWA, multi-arch-Container, sieben
  Sprachen, acht Verbrauchsarten, **null Laufzeit-Abhängigkeiten** — waren nur
  im Fließtext zu finden.

- **Zwei Tests, die die Abzeichen ehrlich halten**
  (`ReleaseConsistencyTest`):
  - Die Zahlen für Tests, Sprachen und Verbrauchsarten werden gegen die
    Wirklichkeit geprüft (Testmethoden unter `tests/unit/`, Kataloge unter
    `public/locales/`, Einträge in der Utilities-SSOT). Ein Abzeichen, das
    „196 Tests" behauptet, während es 210 sind, sieht nach geprüfter
    Information aus und ist deshalb schlimmer als keines.
  - Die CI-Abzeichen müssen auf Workflows zeigen, die es gibt — sonst meldet
    GitHub dauerhaft „no status".

### Fixed

- **„Chart.js via CDN" stimmte seit v2.2.0 nicht mehr.** Beide READMEs
  schränkten die Aussage „keine externen Abhängigkeiten" mit einem Verweis auf
  ein CDN ein. Chart.js und die Schriften liegen seit v2.2.0 unter
  `public/vendor/` im Repository; die Anwendung stellt keine externen Anfragen
  — geprüft durch `testFrontendHasNoExternalResourceReferences`. Der Text sagt
  das jetzt auch.

194 → 196 Tests. **Kein Schema-Bump** — Schema bleibt 1.3.0.

---

## [2.3.4] — 2026-08-03 — Release-Prozess entrümpelt

PATCH-Release. Nur Dokumentation, kein Codeänderung.

### Changed

- **Der ZIP-Bau ist aus dem Release-Prozess entfallen** (DE und EN). Seit
  v2.0.0 trägt kein Release mehr Anhänge; die Installation läuft über das
  Container-Image von GHCR, `git clone` oder `git checkout` eines Tags. Die
  Beschreibung stand seit v1.4.2 unverändert da und beschrieb einen Ablauf,
  den es nicht mehr gab.

- **Das CI-Gate steht jetzt ausdrücklich zwischen Push und Tag.** Bisher
  zeigte die Anleitung `git push origin main --tags` — beides in einem
  Schritt. Damit entsteht der Tag, bevor die Pipeline ihn bestätigt hat, und
  er ist die Grundlage für Container-Image und GitHub-Release. Der Ablauf ist
  jetzt in drei Schritte getrennt, mit dem Gate dazwischen.

- **Der Smoke-Test läuft gegen eine Kopie der Demo-Daten** statt gegen ein
  entpacktes Archiv — über `ET_DATA_DIR`, nie gegen das lokale `data/`, in dem
  echte Nutzdaten liegen.

Keine Auswirkung auf Anwendung, Daten oder Schema. 194 Tests unverändert.

---

## [2.3.3] — 2026-08-03 — Beispieldaten in der Dokumentation

PATCH-Release. Kein Codeänderung, keine Funktionsänderung.

### Changed

- **Die Migrationsdoku (`MIGRATION-FROM-V090.md`, DE und EN) zeigte Datensätze
  aus einer realen Installation** statt erfundener Beispiele — mit Vertrags-
  und Ablese-IDs, Anbieter- und Tarifnamen, einem Zählerstand, einem
  Abschlagsbetrag und einer Nummer im `notes`-Feld, die wie ein Zählpunkt
  aussieht. Die Struktur der Beispiele ist unverändert; nur die Werte sind
  jetzt eindeutig fiktiv.

- **CHANGELOG und Roadmap** beschrieben Befunde aus einer konkreten
  Installation mit Vertragslaufzeiten und Beträgen. Die Sachverhalte bleiben
  vollständig erhalten, die Daten sind entfernt.

Zur Klarstellung: Nutzdaten waren zu keinem Zeitpunkt versioniert. Unter
`data/` liegen ausschließlich vier leere `.gitkeep`-Dateien; `.gitignore`
schließt Ablesungen, Verträge, Zähler, Lieferungen, Temperaturen,
Einstellungen und Backups aus, und die Historie enthält nie etwas anderes.
Betroffen waren allein die oben genannten Beispiele und Beschreibungen.

**Regel für künftige Releases:** Befunde aus einer konkreten Installation
gehören nicht mit Laufzeiten, Anbietern, Nummern oder Beträgen in Repository,
Commit-Message oder Release-Notes. Sachverhalt beschreiben, Daten weglassen.

---

## [2.3.2] — 2026-08-03 — Überlappende Verträge werden deterministisch aufgelöst

PATCH-Release aus einem Qualitätsdurchlauf über Code, Kataloge und Doku.

### Fixed

- **Bei überlappenden Verträgen entschied die Speicherreihenfolge, welcher
  Tarif gilt.** `ContractService::findActiveForDate()` nahm den ersten
  passenden Eintrag des Arrays — und dessen Position ergibt sich aus der
  Anlage-Reihenfolge in der JSON-Datei, nicht aus der Fachlichkeit. Dieselbe
  Datenlage konnte damit unterschiedliche Kosten ergeben, je nachdem, in
  welcher Reihenfolge die Verträge irgendwann gespeichert wurden.

  Jetzt gewinnt der **späteste Beginn**: Ein neu abgeschlossener Vertrag löst
  den älteren ab. Ohne Überlappung ändert sich nichts.

  Der Fall ist praxisrelevant und nicht konstruiert: Ein Vertrag, der
  vollständig innerhalb der Laufzeit eines anderen liegt, entsteht leicht
  beim Nachtragen älterer Verträge. Die Methode wird von vier Services genutzt
  (Verbrauch, Prognose, Tarifvergleich, Wechselentscheidung), die Auflösung
  wirkt also auf Kosten, Prognose und Wechselempfehlung gleichermaßen.

### Tests

- `OverlappingContractsTest` (5 Fälle): späterer Beginn gewinnt unabhängig von
  der Array-Reihenfolge, außerhalb der Überlappung gilt weiter der verbleibende
  Vertrag, ohne Überlappung bleibt alles wie zuvor, unbefristete Verträge
  greifen weiterhin, und die Kostenrechnung setzt je Monat genau einen Vertrag
  an — nie beide zugleich.
- 189 → 194 Tests.

**Kein Schema-Bump** — Schema bleibt 1.3.0.

---

## [2.3.1] — 2026-08-03 — Hotfix: Tarifvergleich startete nicht, Folgeverträge wurden übergangen

PATCH-Release. Behebt zwei Fehler aus v2.3.0, beide erst im laufenden Betrieb
aufgefallen, plus eine Lücke in der Vertragspflege.

### Fixed

- **Der Tarifvergleich startete nicht: „api.tariffSwitch is not a function".**
  Der Server lieferte die richtige `api.js` aus, der Browser nutzte eine
  gecachte Vorversion ohne die neue Funktion.

  Die Wurzel lag tiefer als der v2.2.3-Fix reichte: Der Cache-Buster hing nur
  am Einstiegspunkt `app.js`. Die Module importieren einander ohne Query
  (`./api.js`, nicht `./api.js?v=…`), also durfte jeder Cache eine beliebig
  alte Kopie liefern. Die Selbstheilung aus v2.2.3 räumt zwar die Cache-API
  auf, nicht aber den **HTTP-Cache des Browsers** — und Produktion sendete für
  Module überhaupt kein `Cache-Control`, nur ETag und Last-Modified. Safari
  cachte entsprechend heuristisch.

  Zwei Maßnahmen:

  1. **Import-Map.** Die Shell erzeugt aus dem Dateibestand eine Map, die jeden
     Modulpfad auf `?v=<version>-<mtime>` abbildet. Weil der Browser
     Import-Specifier vor dem Laden auflöst, bekommt damit auch ein Import tief
     im Graphen seine Version — ohne dass eine einzige `import`-Zeile angefasst
     werden muss.
  2. **Cache-Header.** Eine `.htaccess` (Apache/Synology) und die
     Docker-nginx-Konfiguration lassen `/public/js/` und `/public/locales/`
     immer revalidieren. Mit ETag kostet das ein 304, keine erneute
     Übertragung. Schriften bleiben langlebig gecacht.

- **Bereits abgeschlossene Folgeverträge wurden übergangen.** Lief ein
  Anschlussvertrag schon, meldete das Modul dessen Beginn als „Wechseltermin" —
  obwohl der Wechsel damit längst vollzogen war. Schlimmer: Die Vergleichsbasis
  rechnete das ganze Folgejahr mit den Preisen des **auslaufenden** Vertrags
  weiter, obwohl der neue galt. Je nach Preisunterschied weicht die Referenz
  dadurch um einen dreistelligen Betrag pro Jahr ab.

  Der Vergleich folgt jetzt der **Bindungskette**: dem laufenden Vertrag plus
  allem, was lückenlos anschließt. Deren Ende bestimmt Kündigungstermin und
  Wechseldatum, und jeder Monat des Vergleichsfensters rechnet mit dem Tarif,
  der dann gilt. Eine Lücke von mehr als einem Tag beendet die Kette. Die
  Oberfläche weist einen abgeschlossenen Anschlussvertrag aus.

### Added

- **Kündigungsfrist, Mindestlaufzeit und Preisgarantie im Vertragsformular.**
  Bisher ließen sich diese Felder nur beim Anlegen eines Angebots im
  Tarifvergleich setzen — an bestehenden Verträgen waren sie unerreichbar, und
  ohne sie kann der Vergleich weder einen Termin errechnen noch vor einer
  ablaufenden Frist warnen.

### Tests

- `ModuleCacheSafetyTest` prüft die Import-Map (vorhanden, vor dem ersten
  Modul-Script, genau eine, aus dem Dateibestand erzeugt) und dass beide
  Server-Konfigurationen Anwendungscode revalidieren lassen.
- `TariffSwitchServiceTest` um vier Fälle erweitert: Folgevertrag verschiebt
  den Termin, Referenz nutzt dessen Preise, eine Lücke beendet die Kette, und
  ein Fenster über zwei Verträge rechnet jeden Monat mit dem richtigen Tarif.
- 183 → 189 Tests.

---

## [2.3.0] — 2026-08-03 — Tarifvergleich wird zur Wechselentscheidung

MINOR-Release. Das Modul beantwortete bisher „Was hätte Tarif X gekostet?" —
eine Frage über die Vergangenheit. Jetzt beantwortet es „Soll ich wechseln?".

Kein Schema-Bump: Die neuen Vertragsfelder sind additiv und optional,
Bestandsdaten bleiben unverändert gültig (Schema bleibt 1.3.0).

### Added

- **Wechselentscheidung als neuer Block im Tarifvergleich.** Die Ansicht führt
  jetzt den Ablauf, um den es geht: Der **erwartete Jahresverbrauch** aus der
  Prognose steht groß und kopierbar oben — genau die Zahl, die CHECK24 und
  Verivox als Eingabe verlangen. Der Nutzer geht damit raus, sucht selbst und
  trägt das gefundene Angebot als Schattenvertrag ein. Eine Anbindung an
  Vergleichsportale gibt es bewusst nicht.

- **Wechseltermin und Kündigungsfrist.** Verträge tragen optional
  `notice_period_months`, `min_term_end` und `price_guarantee_until`. Daraus
  errechnet die Anwendung den frühestmöglichen Wechseltermin und den Stichtag,
  bis zu dem gekündigt werden muss — mit Restlaufzeit und Hervorhebung, sobald
  es eng wird. Ohne gepflegte Frist wird kein Termin behauptet, sondern nach
  der Angabe gefragt. Im Vergleich lässt sich das Datum frei überschreiben.

- **Jahr 1 und ab Jahr 2 getrennt.** Angebote tragen den Neukundenbonus als
  Betrag (`signup_bonus_eur`) statt als Gutschriftsdatum — auf dem Portal steht
  „Bonus 130 €", wann er gutgeschrieben wird, weiß beim Anlegen niemand.
  **Sortiert wird nach dem dauerhaften Preis**, sonst gewinnt jedes
  Lockangebot die Rangfolge.

- **Break-even-Verbrauch** statt einer Ersparnis auf den Euro genau: „günstiger,
  solange über 3.600 kWh". Das ist die belastbare Antwort auf eine unsichere
  Prognose — liegt der Schnittpunkt weit vom erwarteten Verbrauch weg, trägt
  die Entscheidung auch dann, wenn die Prognose danebenliegt. Ergänzend eine
  Spanne für ±10 % Verbrauch.

- **Kostenverlauf als Overlay.** Die Angebote werden als Linie über den
  Bestandsvertrag gelegt, monatlich statt als Jahressumme — erst daran sieht
  man, wo die Differenz herkommt (bei Gas fast vollständig im Winter). Monate
  jenseits der Preisgarantie sind gestrichelt: Dort ist der Preis eine Annahme.

- **Neuer Endpunkt** `GET /api/utility/{u}/meters/{id}/tariff-switch`,
  optional mit `?switch_date=YYYY-MM-DD`.

- **Demo-Daten** enthalten ein vollständiges Wechselszenario: Kündigungsfrist
  am laufenden Vertrag und je zwei gegenläufig gebaute Angebote für Gas und
  Strom (niedriger Arbeitspreis bei hohem Grundpreis und umgekehrt), damit der
  Break-even in der Demo sichtbar wird statt theoretisch zu bleiben.

### Fixed

- **Kündigungsfristen verfehlten den Stichtag um bis zu vier Wochen.** PHPs
  `strtotime('2026-03-31 -1 month')` liefert **2026-03-03**: Der 31. Februar
  existiert nicht, der Überlauf bleibt stehen. Die Monatsarithmetik klemmt den
  Tag jetzt auf das Monatsende. Der Fehler entstand mit diesem Release und
  wurde vor der Auslieferung gefunden — für einen Nutzer, der sich auf den
  Stichtag verlässt, hätte er ein weiteres Vertragsjahr bedeutet.

### Changed

- **Der Rückblick bleibt, rückt aber nach unten** und ist eingeklappt.
  Dieselben Tarife auf die tatsächlich gemessenen Monate gelegt — er ist der
  Beleg, dass die Rechnung auf echten Daten aufgeht, aber nicht der Grund,
  warum jemand die Ansicht öffnet.

- **Vergleichsfenster sind zwölf Monate ab Wechseltermin**, saisonal gewichtet
  statt in Zwölfteln. Ein Wechsel zum 1. Juli deckt damit trotzdem einen vollen
  Winter ab.

### Tests

- `TariffSwitchServiceTest` (17 Fälle): Wechseltermin aus der Kündigungsfrist
  inklusive Monatsüberlauf, saisonale Verteilung, Bonus nur im ersten Jahr,
  Rangfolge nach dem dauerhaften Preis, Break-even gegen die analytische
  Lösung, Preisgarantie-Markierung — und als Regression, dass Schattenverträge
  weiterhin **nicht** in die Prognose selbst einfließen (v2.2.0-Fix).
- `SwitchFieldsBackupTest` (2 Fälle): Die neuen Vertragsfelder überstehen einen
  Backup-Roundtrip, und Backups von vor v2.3.0 lassen sich weiterhin
  importieren. Anlass ist v2.1.2, wo eine hartkodierte Feldliste im
  `BackupService` drei Datentöpfe lautlos verschluckt hat — ein verlorener
  Kündigungstermin fällt erst auf, wenn die Frist verstrichen ist.
- Der Browser-Render-Test der CI prüft die Ansicht jetzt mit sechs Zusicherungen
  statt einer: Wechselblock gefüllt, Jahresverbrauch sichtbar und kopierbar,
  Wechseltermin wählbar, Rückblick vorhanden und mit Zeilen. Er hing zuvor an
  einem Element (`#t-result`), das es nach dem Umbau nicht mehr gibt.
- 164 → 183 Tests (PHPUnit) plus 42 Browser-Render-Zusicherungen.

---

## [2.2.3] — 2026-08-03 — Hotfix: Oberfläche blieb nach dem Update bei „Lädt…"

PATCH-Release. Behebt einen Fehler, der bestehende Installationen nach dem
Update auf v2.2.0 oder neuer unbrauchbar machte.

### Fixed

- **Nach dem Update blieb die Oberfläche bei „Lädt…" stehen.** Die ES-Module
  importieren einander ohne Cache-Buster (`./lib/sidebar.js`, nicht
  `…?v=2.2.2`). Der Service Worker lieferte sie unter
  `stale-while-revalidate` aus dem alten Cache aus, während die Shell bereits
  neu war. Ergebnis: Ein frisches `app.js` importierte `refreshSidebarBadges`
  aus einem gecachten `sidebar.js` der Vorversion, das diesen Export nicht
  kennt — `SyntaxError`, der Modulgraph brach vollständig ab, und es blieb bei
  der Ladeanzeige. Betroffen war jede Installation mit installiertem Service
  Worker, also praktisch jede laufende Instanz.

  Zwei Maßnahmen:

  1. **Selbstheilung.** Ein kleines Skript in der Shell läuft vor den Modulen.
     Trägt ein Cache eine andere Version als die ausgelieferte Seite, räumt es
     Caches und Worker ab und lädt genau einmal neu (Sperre in `sessionStorage`
     gegen Schleifen). Bestehende kaputte Installationen reparieren sich damit
     beim nächsten Aufruf von selbst — ohne Zutun der Nutzer.
  2. **Ursache beseitigt.** Anwendungscode und Sprachkataloge (`/public/js/`,
     `/public/locales/`) laufen im Service Worker jetzt **network-first** statt
     stale-while-revalidate. Ein einzelner veralteter Baustein legt die ganze
     Anwendung lahm; das ist den Geschwindigkeitsvorteil nicht wert. Stile,
     Schriften und Chart.js bleiben stale-while-revalidate — sie stehen für
     sich und reißen nichts mit. Offline funktioniert unverändert über den
     Cache-Rückfall.

  Nachgestellt und geprüft: Installation auf v2.1.5 mit aktivem Worker, Wechsel
  auf v2.2.2 → `SyntaxError`, Ladeanzeige. Mit dem Fix heilt derselbe Browser
  beim ersten Aufruf, ohne Konsolenfehler, alte Caches abgeräumt.

---

## [2.2.2] — 2026-08-03 — Demo-Termine, vollständige Testabdeckung

PATCH-Release. Die Demo-Daten zeigen jetzt auch das Termin-Modul, und die
letzten beiden Dienste ohne Test haben einen bekommen. Keine Schema- oder
API-Änderung.

### Fixed

- **Die Demo-Daten brachten keine Termine mit.** Weder
  `demo-data/reminders.json` noch das Demo-Backup führten Einträge, sodass die
  Termin-Ansicht nach „Demo laden" leer blieb — obwohl die Anwendung das Modul
  mitbringt. Dieselbe Klasse wie die fehlenden Heizöl- und Pellets-Lieferungen
  in v2.1.2: Das Backup trägt eine feste Feldliste, und ein neuer Datentopf
  muss dort mitgezogen werden. Jetzt sechs Termine über fünf Kategorien, mit
  überfälligem, fälligem und ruhendem Eintrag, damit die Statusfarben sichtbar
  werden.

### Added

- **`MigrationServiceTest`** (10 Fälle) — der v0.9.0-Migrationspfad war der
  einzige Weg, über den fremde Bestandsdaten hereinkommen, und hatte keinen
  Test. Geprüft: Formaterkennung samt Ablehnung unbekannter Versionen,
  Übersetzung ins aktuelle Schema, die Zählerwechsel-Heuristik (nur explizite
  Hinweise werden Kandidat, `is_notable` allein nicht), beide Schreibmodi und
  die Sicherheitskopie vor jedem Schreiben.
- **`PdfReportServiceTest`** (5 Fälle) — inklusive der Subzähler-Regel aus
  v2.1.3, die im Bericht bisher nur „analog" abgedeckt war. Die Prüfung liest
  die gedruckten Zahlen direkt aus dem Dokument: Ohne den Ausschluss stehen dort
  1.680 statt 1.200 kWh. Dazu: gültiges Dokument, leerer Jahrgang ohne Fehler,
  Aufbau in allen sieben Sprachen ohne unaufgelöste Katalogschlüssel und das
  Weglassen abgeschalteter Verbrauchsarten.
- **`DemoServiceTest`** um drei Fälle erweitert: Termine kommen aus dem Backup,
  decken mehrere Kategorien und Zustände ab, und Verzeichnis- wie Backup-Pfad
  führen dieselben Einträge — die beiden Wege liefen bisher auseinander.

**Damit haben alle 29 Dienste einen Test.** PHPUnit 143 → 161 (721 Assertions).

PATCH-Release. Der Rest der Backend-Texte ist katalogisiert, ein sprachabhängiger
Fehler im HTTP-Status behoben, und die UI-Referenz zeigt wieder den echten Stand.
Keine Schema- oder API-Änderung.

### Fixed

- **Der HTTP-Status hing an der Anzeigesprache.** `ErrorHandler::statusFor()`
  leitete „nicht gefunden" aus dem Wortlaut der Ausnahme ab
  (`str_contains($msg, 'nicht gefunden')` bzw. `'not found'`). Seit v2.0.0
  werfen die Dienste lokalisiert — eine spanische Oberfläche meldet „Contador no
  encontrado", eine französische „Compteur introuvable". Beide Muster griffen
  nicht, und der Client bekam **500 statt 404**: ein fehlender Datensatz sah aus
  wie ein Serverfehler. Jetzt entscheidet der Typ (`Http\NotFoundException`);
  die Textprüfung bleibt als Rückfall.

### Added

- **Die restlichen nutzersichtbaren Backend-Texte sind katalogisiert.** Alle acht
  Controller haben jetzt Zugriff auf den Übersetzungsdienst: Zähler- und
  Vertragsmeldungen, der Hinweis nach dem Erzeugen eines API-Tokens, die
  Rückmeldungen der v0.9.0-Migration, die Temperatur- und CSV-Importfehler sowie
  die Kopfzeilen des Monatsexports folgen der eingestellten Sprache. Auch die
  Bezeichner in den Vertragsprüfungen („Arbeitspreis", „Trinkwasser-Grundpreis" …)
  erschienen bisher deutsch in einer sonst übersetzten Fehlermeldung.
- `NotFoundStatusTest` hält fest, dass der Typ auch in einer Sprache greift,
  deren Wortlaut weder dem deutschen noch dem englischen Muster entspricht.

### Changed

- **Alle 13 Screenshots der UI-Referenz neu aufgenommen.** Die bisherigen
  stammten aus v1.9.2 und zeigten unter anderem den Tarifvergleich mit dem
  Rechenfehler, den v2.2.0 behoben hat (viermal derselbe Verbrauch bei völlig
  verschiedenen Kosten). Die neuen zeigen den aktuellen Stand samt der
  Verbrauchsart-Farben für alle acht Arten. Trotz größerem Bildausschnitt sind
  sie mit 824 KB kleiner als die alten 3,4 MB.

### Bewusst nicht übersetzt

Vier Bereiche bleiben deutsch, jeweils aus einem Grund:

- `JsonStore` (Speicherfehler) — eine Übersetzung erzeugte eine
  Zirkelabhängigkeit: JsonStore → I18n → Settings → JsonStore.
- `Storage\Migrator` (Migrationsprotokoll in `meta.json`) — Betriebsdokumentation,
  die einmal geschrieben und nie neu übersetzt wird.
- `Router` (unbekannte Route) — läuft vor der Anwendungsschicht und richtet sich
  an Entwickler; jetzt englisch statt deutsch.
- Ausnahmen, die Programmierfehler melden (`DeliveryConsumptionService`,
  `Utilities::get()`) — sie erreichen nie eine Oberfläche.

---

## [2.2.0] — 2026-08-03 — Tarifvergleich neu, Farben aus der SSOT, eigene Assets

MINOR-Release aus einem vollständigen Review von Code, Oberfläche, Sprachen,
Tests und Dokumentation. Vier stille Rechenfehler behoben, der Tarifvergleich
neu aufgesetzt, die Verbrauchsart-Farben ändern sich sichtbar, Schriften und
Chart.js kommen nicht mehr von fremden Servern. Keine Schema- oder
Datenänderung (Schema bleibt 1.3.0); die API des Tarifvergleichs liefert
zusätzliche Felder, die bestehenden behalten ihre Bedeutung.

### Changed — Tarifvergleich

- **Jede Kennzahl bezieht sich jetzt auf die Monate, die der Vertrag wirklich
  abdeckt.** Bisher meldete jede Zeile den Gesamtverbrauch des Zeitraums,
  rechnete die Kosten aber nur über die eigenen Monate. Ein Schattenvertrag ab
  Juli zeigte damit den vollen Jahresverbrauch neben einem halben Jahr Kosten —
  und wirkte etwa doppelt so günstig, wie er ist. Im Reproduktionsfall wurden
  49 % Ersparnis ausgewiesen, wo es real rund 15 % waren.
- **Neue Spalte „ct/Einheit"** — Vollkosten je kWh bzw. m³ aus Arbeitspreis,
  Grundpreis und Boni. Sie ist die einzige zeitraumunabhängige Größe und macht
  unterschiedlich lange Laufzeiten überhaupt erst vergleichbar; die Rangfolge
  richtet sich nach ihr.
- **Hochrechnung auf die volle Periode** bei Teilabdeckung, damit „was hätte
  das ganze Jahr gekostet?" beantwortbar bleibt, ohne die Ist-Zahlen zu
  verfälschen. Das Balkendiagramm vergleicht auf dieser Basis.
- **Die Differenz geht gegen die real abgerechneten Kosten derselben Monate**,
  nicht mehr gegen die Summe aller echten Verträge des Zeitraums. Bei einem
  Anbieterwechsel im Jahr wies vorher jeder echte Vertrag eine Differenz gegen
  sich selbst aus. Zusätzlich als Prozentwert.
- **Schattenverträge lassen sich im Modul bearbeiten und löschen**, mit
  Ende-Datum. Bisher konnte man sie nur anlegen — und wurde sie in der
  Vertragsansicht nicht wieder los, weil sie dort nicht als Hypothese
  erkennbar waren.
- Verträge ohne einen einzigen Monat im Zeitraum erzeugen keine Leerzeile mehr;
  die Einheit kommt aus der Utilities-SSOT statt aus einem festen „kWh"; die
  Hinweistexte sind übersetzt.
- Abschläge und Sonderzahlungen bleiben bewusst außen vor: Sie sind
  Zahlungsströme gegen den Saldo, keine Tarifkosten. Der Legendentext sagt das
  jetzt auch.

### Changed — Darstellung

- **Verbrauchsart-Farben kommen zur Laufzeit aus der SSOT.** Die
  handgepflegten `--util-*`-Token kannten nur Gas, Strom und Wasser — die fünf
  später ergänzten Arten (Fernwärme, Heizöl, Pellets, PV-Einspeisung,
  PV-Erzeugung) hatten weder Überschriften- noch Button- noch KPI-Farbe, keinen
  Aktiv-Marker in der Seitenleiste und keine hervorgehobene Jahres-Pille. Ein
  Heizöl-Haushalt sah eine entfärbte Anwendung. **Sichtbare Folge:** Gas und
  Strom wechseln auf ihre SSOT-Farbe (Amber statt Orange, Cyan statt Mint) —
  bisher zeigte das Diagramm eine andere Farbe als das Bedienelement daneben.
- **Textkontrast auf WCAG AA gehoben.** `--text-2` erreichte auf Kartengrund
  4,38:1 und auf verschachtelten Flächen 3,71:1; die Werte tragen als `.muted`
  fast alle Sekundärtexte. Jetzt 6,6:1 bzw. 5,7:1. Auch das helle Theme hatte
  einen Ausreißer.
- **Meldungen lassen sich schließen** und pausieren beim Zeigen; Fehler melden
  sich assertiv statt höflich (sie standen bisher hinter laufenden Ausgaben an
  und verschwanden nach Sekunden unwiderruflich).
- **Dialoge machen den Rest der Seite inert** und sperren das
  Hintergrund-Scrollen. Der Fokus-Trap fing nur die Tabulatortaste — der
  virtuelle Cursor eines Screenreaders wanderte weiterhin frei dahinter.
- **Die Ablesungstabelle folgt der Jahresauswahl.** Sie zeigte alle Ablesungen
  aller Jahre; mit dem Home-Assistant-Ingest entstehen tägliche Werte, was die
  Ansicht nach kurzer Zeit unbrauchbar machte.
- **Prognose und Analyse zeigen nur aktive Verbrauchsarten**, wie Dashboard und
  Seitenleiste.
- **Ungespeicherte Einstellungen** werden am Speichern-Knopf markiert, und das
  Schließen des Tabs fragt nach.
- Die Seitenleiste wartet nicht mehr auf ihre Zähler-Badges: Der erste
  Bildschirminhalt brauchte vier serielle Roundtrips, zwei davon nur für zwei
  Zahlen.

### Changed — Auslieferung

- **Schriften und Chart.js liegen im Repository** (`public/vendor/`, 260 KB).
  Bisher kamen sie von `fonts.googleapis.com` und `cdn.jsdelivr.net` — bei einer
  selbst gehosteten Anwendung wanderte damit die IP jedes Aufrufs zu Dritten,
  und der erste Start ohne Internet hatte weder Schrift noch Diagramme.
  Lizenzen liegen bei (SIL OFL 1.1 bzw. MIT).
- **Der Service Worker legt die App-Shell vollständig ab** (Stile, Schriften,
  Chart.js, Einstiegsmodul) statt nur der SPA-Wurzel.
- **Der Cache-Buster hängt an der VERSION** statt an der Änderungszeit von
  `app.js`. Die änderte sich nicht, wenn ein Release nur Views oder CSS anfasste
  — Browser behielten dann die alten Dateien.

### Added

- **i18n der nutzersichtbaren Backend-Texte**: Effizienz-Hinweise, Abbruchgrund
  der Prognose, automatisch erzeugte Termintitel, Notizen der v0.9.0-Migration
  sowie die Default-Zählernamen. Eine englische Frischinstallation begrüßte
  bisher mit „Hauptzähler". Verbrauchsart-Namen und Zählernamen lösen jetzt
  zentral über `I18nService::utilityLabel()` / `defaultMeterName()` auf —
  vorher trug jeder Konsument seine eigene Kopie, und zwei hatten gar keine.
- `ReleaseConsistencyTest`: prüft, dass Service-Worker-Cache,
  `docker-compose.yml`, CHANGELOG sowie README und INSTALL zur VERSION passen —
  und dass im Frontend kein Verweis auf einen fremden Server steht.

### Tests

- `TariffComparisonServiceTest` (8 Fälle) für das neu aufgesetzte Modul,
  darunter der Halbjahres-Fall, der die alte Rechnung entlarvt.
- `I18nServiceTest` prüft für **jede** Verbrauchsart in **jeder** Sprache, dass
  Name und Default-Zählername vorhanden sind.
- PHPUnit 105 → 130 Tests.

### Fixed — stille Rechenfehler

- **Prognose rechnete mit Schattenverträgen.** `ForecastService` holte die
  Verträge ohne `is_shadow`-Filter — anders als `ConsumptionService`, das ihn an
  beiden Stellen setzt. Sobald der letzte echte Vertrag vor dem Prognosehorizont
  endete, übernahm ein Schattenvertrag Arbeitspreis, Grundpreis und
  Abschlagsplan; die Prognose zeigte dann Kosten für einen Tarif, den es nie gab.
  Genau der Normalfall — man legt Schattenverträge an, *weil* der laufende
  Vertrag ausläuft. Im Reproduktionsfall beruhten 7 von 12 Prognosemonaten auf
  der Hypothese (797 € statt ~85 € pro Monat).
- **Wasser-Monatschart war eine Nullreihe.** `drawMonthChart()` las hart
  `m.kwh`, während `applyUtilityFields()` bei m³-nativen Verbrauchsarten den
  Verbrauch nach `m3` schiebt und `kwh` auf 0 setzt. Der Chart nutzt jetzt
  denselben `consKey` wie KPI und Monatstabelle. Letzter Rest von Fix #14
  (v1.6.1), der Tabelle und Kennzahl repariert hatte.
- **Wasser-Vertragsformular speicherte stillschweigend 0.** `collectWaterForm()`
  wandelte leere Zahlenfelder mit `parseFloat(x || 0)` in eine echte 0 um: Wer
  ein Stichtagsdatum eintrug und den Preis vergaß, legte damit einen Tarif von
  0 ct/m³ an — die Wasserkosten fielen ab diesem Datum auf den Grundpreis, ohne
  Fehlermeldung. Leere Felder erreichen jetzt den Backend-Guard, der die halb
  gefüllte Zeile ablehnt. Zusätzlich markiert das Formular solche Zeilen schon
  vor dem Absenden (wie das Standard-Vertragsformular).
- **Zahlen, Datumsangaben und Monatsnamen in fünf Sprachen deutsch.**
  `lib/format.js` bildete nur `de` und `en` ab; die 2026 ergänzten Sprachen
  (es/fr/it/nl/pt) fielen still auf `de-DE` zurück und zeigten deutsche
  Tausendertrennung, deutsche Datumstrennung und deutsche Monatskürzel („Mär",
  „Mai", „Dez") in einer ansonsten übersetzten Oberfläche. Formatierung kommt
  jetzt aus `Intl`; die handgepflegten Monatstabellen in `analysis.js` und der
  zweite Formatierer in `readings-entry.js` entfallen.

### Changed — Nebenbefunde

- **Schattenverträge sind in der Vertragsliste als solche erkennbar.** Sie
  erschienen dort mit dem Status „AKTIV", obwohl Saldo, Vertragsstatus und
  Prognose sie herausfiltern. Jetzt tragen sie ein eigenes Kennzeichen und einen
  Hinweis, dass sie in keiner Kostenrechnung mitzählen.
- **`docker-compose.yml` pinnte noch `1.9.3`** — sieben Releases alt. Wer aus dem
  Repository heraus startete, bekam eine Version vor dem gesamten v2.x-Bündel
  (Mehrsprachigkeit, PWA, Barrierefreiheit, Subzähler, Home-Assistant-Ingest).

### Tests — Regressionen

- Neuer `ForecastShadowContractTest`: Prognose darf nie auf einem
  Schattenvertrag beruhen, und das Ergebnis muss mit und ohne Schattenvertrag
  identisch sein. Gegen den v2.1.5-Stand schlagen beide Fälle fehl.
- `WaterContractEdgeCasesTest` um drei Fälle erweitert: halb gefüllte Preiszeile
  wird abgelehnt, komplett leere Vorlagezeile weiterhin still verworfen, und die
  Invariante `kwh = 0 / m3 > 0`, auf der der Chart-Fix beruht.
- PHPUnit 100 → 105 Tests (347 Assertions), Frontend-Render 37/37.

---

## [2.1.5] — 2026-06-28 — Polish: Chart-Farben, Prognose-Linie, Reminder-Datumslogik

PATCH-Release. Vier risikoarme Politur-/Robustheits-Korrekturen; keine Schema-
oder API-Änderung (Schema bleibt 1.3.0).

### Fixed

- **Monatschart-Farben (A).** `drawMonthChart` nutzte eine hartkodierte
  2-Farben-Palette (nur Gas/Strom, Rest Blau) statt der Utility-Farbe aus der
  SSOT → Wasser/Fernwärme/Heizöl/Pellets/PV erschienen blau. Jetzt zieht der Chart
  `u.color` (wie der Rest der UI und die Prognose-View).
- **Reminder-Datumsfortschreibung (C).** `markDone`/`suggestNextDelivery` nutzten
  `modify('+N months')`, das am Monatsende überläuft (31.08. + 6 Mon. → 03.03.
  statt 28.02.). Der Tag wird jetzt auf die Ziel-Monatslänge geclamped.
- **Reminder-Robustheit (D).** Ein kaputtes `next_due` (Import/Legacy) sprengte
  `listWithStatus` mit einer DateTime-Exception (500). Jetzt defensiv abgefangen.

### Changed (UX)

- **Prognose-Chart (B).** Historie und Prognose sind jetzt durchgehend verbunden
  (die gestrichelte Prognoselinie dockt am letzten Historie-Punkt an) statt mit
  einer Lücke an der Grenze.

### Docs

- Lessons in DE **und** EN (`docs/technical/06-release-process.md` + `docs/en/…`)
  synchron ergänzt.

### Migration

Keine. Schema bleibt 1.3.0.

### Tests

- Neuer `ReminderServiceTest` (Monatsende-Clamp 31.08.+6 → 28.02.; jährlich behält
  den Tag; kaputtes `next_due` → kein Crash). PHPUnit 97 → **100**. Chart-Farben
  gegen die API-SSOT verifiziert; Browser-Render grün.

### Lessons Learned

- Keine zweite Farb-/Wert-Quelle neben der SSOT (Utilities) — Anzeige-
  Eigenschaften von dort ziehen; Datums-Arithmetik gegen Monatsende-Überlauf
  absichern.

---

## [2.1.4] — 2026-06-28 — Wasser-Schmutzwasser-Fix + UX-Politur (Lösch-Dialog, Liefer-Modal, Tank-Validierung)

PATCH-Release. Vier risikoarme Korrekturen aus einem Code-Sweep; keine Schema-
oder API-Änderung (Schema bleibt 1.3.0).

### Fixed

- **Wasser: Schmutzwasser ohne Zähler-Referenz (A).** `applyWaterContracts`
  rechnete bei `schmutzwasser.basis = 'separater_zaehler'` **ohne** hinterlegten
  Zähler still auf dem **Trinkwasser-Volumen** ab statt auf 0 — entgegen dem
  eigenen Code-Kommentar. Der Speicherpfad (`ContractService`) erzwingt zwar eine
  Referenz; un­validierte Daten (Backup-Import/Legacy) können sie aber missen.
  Jetzt: ohne Referenz `swM3 = 0` (keine still falschen Kosten).

### Changed (UX)

- **Lösch-Dialoge vereinheitlicht (B).** Das Löschen von Ablesungen/Lieferungen
  in der Verbrauchsansicht nutzt jetzt das gestylte, lokalisierte `confirmModal`
  (wie die Zählerverwaltung) statt des nativen `confirm()`.
- **Liefer-Modal rechnet mit (C).** Gesamtbetrag und Menge × Stückpreis sind live
  verknüpft: zwei Felder gesetzt → das dritte füllt sich automatisch (beidseitig).
- **Tank-Kapazität: Sofort-Validierung (D).** Beim Anlegen/Bearbeiten eines
  Heizöl-/Pellets-Tanks meldet die UI eine fehlende Kapazität sofort, statt erst
  den Backend-Fehler abzuwarten.

### Docs

- **EN-Kompendium nachgezogen.** `docs/en/technical/06-release-process.md`
  (Lessons v2.1.1–v2.1.4) und `docs/en/ui/01-views.md` (Tank-Felder) hingen hinter
  dem DE-Stand — jetzt synchron. DE bleibt kanonisch.

### Migration

Keine. Schema bleibt 1.3.0.

### Tests

- Regression `WaterContractEdgeCasesTest::testSeparaterZaehlerWithoutMeterReferenceBillsZeroNotTrinkwasserVolume`;
  PHPUnit 96 → **97**. B/C/D zusätzlich im echten Browser verifiziert (Liefer-
  Auto-Rechnung bidirektional, gestyltes Lösch-Modal, Kapazitäts-Block), 0
  Konsolenfehler.

### Lessons Learned

- Save-Pfad-Validierung schützt den Berechnungs-Pfad nicht: unvalidierte Daten
  (Restore/Legacy) erreichen die Compute-Schicht, die deshalb ihrem dokumentierten
  Verhalten folgen muss — nicht der Validierung des Schreibpfads vertrauen.

---

## [2.1.3] — 2026-06-28 — Bugfix: Subzähler-Doppelzählung in PDF-Bericht & Effizienzklasse

PATCH-Release. Behebt eine **F1006-Subzähler-Doppelzählung** in mehreren
Aggregationen. Reine Anzeige-/Report-Korrektheit, kein Datenverlust, keine
Schema- oder API-Änderung (Schema bleibt 1.3.0).

### Fixed

- **Subzähler wurden doppelt gezählt** in drei Aggregationen, die selbst über
  Zähler summieren und die F1006-Ausschlussregel aus
  `ConsumptionService::forUtility` nicht spiegelten (ein Subzähler steckt
  bereits im Brutto-Verbrauch seines Elternzählers):
  - **`PdfReportService::yearAggregate`** — Zusammenfassungstabelle im
    Jahresbericht-PDF (Verbrauch/Kosten/CO₂ je Art); betraf **alle**
    Verbrauchsarten.
  - **`BenchmarkService::yearKwhForUtility`** — Effizienzklasse (kWh/m²·a) der
    Heizquellen.
  - **`groupBreakdown` (Dashboard)** — Gruppen-Summe, falls eine Gruppe einen
    Eltern- *und* seinen Subzähler enthält.
  Alle drei schließen Subzähler jetzt analog zur Utility-Gesamtsumme aus.

### Migration

Keine. Schema bleibt 1.3.0; nur Anzeige-/Berechnungslogik betroffen, keine
gespeicherten Daten geändert.

### Tests

- **Regression** (`MeterTopologyTest::testSubmeterDoesNotInflateEfficiency`):
  Gas-Heizquelle mit Eltern + Subzähler — `BenchmarkService::efficiency()`
  zählt nur den Elternzähler. Wäre vor dem Fix rot. PHPUnit 95 → **96**.
- Vollständige Konsumenten-Prüfung: `CsvExportService`, `PvSummaryService`,
  `StromSaldoService` (nutzen `forUtility`) sowie die pro-Zähler-Pfade
  (`Forecast`/`Recommendation`/`TariffComparison`/PDF-Detailseiten) sind
  korrekt — nur die drei obigen rollten eigene Summen.

### Lessons Learned

- Eine bereichs-spezifische Ausschlussregel (F1006: Subzähler nicht in
  Utility-Summen) muss in **jeden** Aggregator propagiert werden, der selbst
  über Zähler summiert — nicht nur in `forUtility`. Drei Stellen (PDF,
  Benchmark, Dashboard-Gruppen) hatten sie seit v1.8.0 nie bekommen. Eine
  gemeinsame „Root-Meter"-Quelle wäre robuster (als Folgeoption notiert).

---

## [2.1.2] — 2026-06-28 — Bugfix: Backup/Restore verlor Lieferungen, Gruppen & Reminders

PATCH-Release. Behebt einen **stillen Datenverlust** im Backup/Restore und
vervollständigt die mitgelieferten Demo-Daten. Keine Schema- oder
API-Änderung (Schema bleibt 1.3.0).

### Fixed

- **Backup/Restore sicherte nicht alle Daten.** `BackupService::export()`
  und `import()` verarbeiteten pro Verbrauchsart nur `meters`/`readings`/
  `contracts`. Damit fielen bei **jedem** Backup lautlos unter den Tisch:
  **`deliveries`** (Heizöl-/Pellets-Lieferungen, seit v1.3.0),
  **`meter_groups`** (F1006-Zählergruppen, seit v1.8.0) und die top-level
  **`reminders`**. Ein Export/Restore verlor damit die komplette Liefer- und
  Verbrauchshistorie der Liefer-Utilities sowie Gruppen und Wartungstermine.
  Export und Import sichern/restaurieren diese Töpfe jetzt; `import()` bleibt
  über `isset`-Guards **abwärtskompatibel** zu älteren Backups ohne die
  Schlüssel (fehlende Töpfe werden übersprungen, nichts gelöscht).

### Changed

- **Demo-Daten vervollständigt.** Das mitgelieferte Demo-Backup
  (`demo-data/energietracker-demo-backup.json`, auch im Docker-Image) enthielt
  für den Heizöltank und das Pelletlager keine Lieferungen — der „Demo-Daten
  laden"-Button zeigte leere Tanks. Es trägt jetzt je drei realistische
  Jahres-Lieferungen (2023–2025), passend zum Datei-Baum unter `demo-data/`.

### Migration

Keine. Schema bleibt 1.3.0; bestehende Backups ohne die neuen Schlüssel
importieren unverändert weiter.

### Tests

- **Roundtrip-Regression** (`BackupServiceRestoreGuardTest`): export → leeren
  → import bewahrt `deliveries`, `meter_groups` und `reminders`.
- **Demo-Restore** (`DemoServiceTest`): Import des echten Demo-Backups stellt
  je drei Heizöl-/Pellets-Lieferungen wieder her. Beide Tests wären vor dem
  Fix rot.
- PHPUnit 93 → **95 Tests / 299 Assertions**. Zusätzlich HTTP-End-to-End
  verifiziert (`POST /api/backup/import` → `GET …/deliveries` = 3 + 3).

### Lessons Learned

- Ein Serializer mit **hartkodierter Feldliste** wird bei jedem neuen
  Datentopf still unvollständig: `deliveries` (v1.3.0) und `meter_groups`
  (v1.8.0) kamen dazu, die Backup-Liste nie. Ungeprüfte Vollständigkeits-
  Annahmen (die Roadmap nahm „BackupService zieht ohnehin alle JSON-Dateien"
  an) + fehlender Roundtrip-Test verzögerten den Fund. Neue Datentöpfe
  gehören in `export()` **und** einen export→import-Roundtrip-Test.

---

## [2.1.1] — 2026-06-28 — Bugfix: Tank für Heizöl/Pellets im UI anlegbar

PATCH-Release. Reiner Frontend-Fix, keine Schema- oder API-Änderung
(Schema bleibt 1.3.0). Behebt, dass sich für lieferbasierte Verbrauchsarten
(Heizöl, Pellets) über die Oberfläche kein Tank anlegen ließ.

### Added

- Zwei neue Oberflächen-Schlüssel `meters.modal.capacity` und
  `meters.modal.initialStock` in allen sieben Katalogen
  (`de/en/fr/it/es/pt/nl`).

### Changed

- **Versionsstempel synchronisiert.** `INSTALL.md` und `INSTALL.de.md`
  (Docker-Pull-Beispiel + VERSION-Verweis) standen noch auf 2.0.1 und
  ziehen jetzt auf 2.1.1 mit.

### Fixed

- **Tank für Heizöl/Pellets ließ sich nicht anlegen ([#18]).** Das „Neuer
  Zähler"-Formular (`public/js/views/meters.js`) rendert für lieferbasierte
  Verbrauchsarten jetzt die Pflichtfelder **Tank-Kapazität** und
  **Anfangsbestand** und sendet sie an `POST /api/utility/<key>/meters`.
  Bisher fehlten beide Felder, sodass `MeterService::create()` mit
  „Tank-Kapazität (capacity) > 0 ist Pflicht" abbrach — eine Fehlermeldung
  ohne zugehöriges Eingabefeld. Die Felder erscheinen auch im
  Bearbeiten-Dialog (vorbefüllt); der kumulative „Anfangsstand" entfällt
  für Tanks.

### Migration

Keine. Schema bleibt 1.3.0; Bestandsdaten und bereits angelegte Tanks
(auch die per `ensureDefault` erzeugten) laufen unverändert weiter.

### Tests

- Browser-verifiziert (Playwright gegen Demo-Daten): Tank anlegen — Felder
  sichtbar, Speichern ohne Fehler, `capacity`/`initial_stock` korrekt
  persistiert — und bearbeiten (Werte vorbefüllt), 0 Konsolenfehler. Die
  PHPUnit-Suite bleibt unverändert grün; `MeterService` war bereits korrekt.

### Lessons Learned

- Ein Backend-Pflichtfeld ohne passendes Eingabefeld im Frontend ist per
  Konstruktion ein Fehlerpfad. Bei `reading_kind`-abhängigen Pflichtfeldern
  Formular und `MeterService::create()` zusammen denken.

[#18]: https://github.com/Bingerminger/energietracker/issues/18

---

## [2.1.0] — 2026-06-10 — Weitere UI-Sprachen + vollständige englische Doku

MINOR-Release. Erste Lokalisierungs-Welle nach dem v2.0.0-i18n-Fundament:
fünf zusätzliche Oberflächen-Sprachen, eine datengetriebene Sprach-Registry
sowie die **vollständige englische Spiegelung des Dokumentations-Kompendiums**.
Dazu ein überarbeiteter App-Logo-/Icon-Satz und ein Datenpfad-Fix in `index.php`.
**Keine Schema-Änderung** (bleibt 1.3.0); alle Neuerungen sind additiv.

### Added

- **Fünf neue Oberflächen-Sprachen.** Vollständige Kataloge unter
  `public/locales/{fr,it,es,pt,nl}.json` — **Französisch, Italienisch, Spanisch,
  Portugiesisch und Niederländisch** — jeweils mit demselben Schlüsselsatz wie
  `de.json`/`en.json` (1073 Schlüssel, geprüft auf vollständige Schlüssel- und
  Platzhalter-Deckung). Umschaltbar unter *Einstellungen → Sprache*; die
  HTML-`lang`- und `dir`-Attribute folgen der Auswahl.
- **Datengetriebene Sprach-Registry.** Neue Datei `public/locales/languages.json`
  (Code → Eigenbezeichnung) ist jetzt die einzige Wahrheitsquelle der
  verfügbaren Sprachen. Frontend (`i18n.js` lädt sie via `loadLanguages()`) und
  Backend (`I18nService::supported()` liest die Schlüssel, mit
  `FALLBACK_SUPPORTED=['de','en']`) leiten ihre Sprachliste daraus ab — eine
  weitere Sprache erfordert nur noch Katalog + Registry-Eintrag, keinen
  Code-Eingriff mehr. Der Sprach-Dropdown zeigt die Sprachen in ihrer jeweiligen
  Eigenbezeichnung (Endonym).
- **Vollständige englische Dokumentation.** Das gesamte Kompendium ist nun
  zweisprachig: unter `docs/en/` liegt die englische Spiegelung aller Kapitel
  (functional 00–13, technical 01–07, UI-Referenz, `API.md`, `ARCHITECTURE.md`,
  Erste Schritte, Home Assistant, Use-Cases, Migration). Jede deutsche und
  englische Seite trägt eine Sprachleiste zum jeweiligen Gegenstück. **Deutsch
  bleibt kanonisch** und wird bei jedem Release synchron gehalten; beide Sprachen
  werden ab sofort weitergepflegt.

### Changed

- **Überarbeiteter App-Logo-/Icon-Satz.** Neue, verbesserte Logos in den
  kompletten Icon-Satz übernommen (`public/img/icon-{light,dark}-*.png`,
  `icon-{light,dark}.png`, `public/favicon.ico`), inkl. PWA-Icons in allen
  Größen; verlustarm komprimiert.
- **Dropdown-Sprachliste statt Hardcodierung.** `settings.js` baut die Auswahl
  aus `getLanguages()` (Endonyme) statt aus festen `settings.lang.*`-Schlüsseln.

### Fixed

- **Sprach-Einstellung bei eigenem Datenverzeichnis (`ET_DATA_DIR`).** `index.php`
  liest die `language`-Einstellung jetzt aus dem konfigurierten Datenpfad
  (`ET_DATA_DIR`) statt fest aus `./data`, sodass der initiale Server-Render bei
  ausgelagertem Datenverzeichnis die korrekte Sprache liefert.

### Notes

- Die weiteren geplanten Sprach-Wellen (u. a. cs, uk, pl, el, tr, hr, sr, sl, fi,
  no, da, lv, et, hu, bg, ro) sind in der [Roadmap](roadmap.md) vermerkt und
  werden bedarfsgetrieben nachgezogen.
- F1008 (NKA/Mieter-Datenmodell) bleibt für ein späteres Release vorgemerkt.

---

## [2.0.1] — 2026-06-10 — Bugfix: Zählergruppen im Dashboard

PATCH-Release. Behebt einen seit F1006 (v1.8.0) bestehenden Fehler.

### Fixed

- **Zählergruppen wurden nicht im Dashboard angezeigt ([#16](https://github.com/Bingerminger/energietracker/issues/16)).**
  Mit der Meter-Topologie (F1006) angelegte Zähler-Gruppen tauchten in der
  Übersicht nicht auf, obwohl die Roadmap „Gruppen (Dashboard-Summe)" zusagte.
  Die Backend-Daten (`meter_groups` samt `meter_group_id` je Zähler) wurden
  zwar geliefert, im Dashboard aber nie gerendert. Jede Verbrauchsart-Karte mit
  gruppierten Zählern zeigt nun eine **aufklappbare Gruppen-Übersicht** mit dem
  12-Monats-Verbrauch (und, falls vorhanden, den Kosten) je Gruppe. Karten ohne
  Gruppen bleiben unverändert.

*(Der ebenfalls in #16 geäußerte Wunsch nach Verträgen pro Gruppe ist ein
Feature und für ein späteres Release vorgemerkt.)*

---

## [2.0.0] — 2026-06-10 — Internationalisierung, Englisch, Barrierefreiheit, PWA

MAJOR-Release. Großes Bündel: Full-Stack-Internationalisierung, englische
Lokalisierung, durchgängige Barrierefreiheit, UX-Politur und PWA-/Offline-
Fähigkeit. **Keine Schema-Änderung** (bleibt 1.3.0) — die Sprache ist additiv
als `language`-Setting hinterlegt.

### Added

- **Full-Stack-Internationalisierung (N1007).** Gemeinsame JSON-Sprachkataloge
  unter `public/locales/{de,en}.json`, im Frontend über `t()`
  (`public/js/lib/i18n.js`) und im Backend über `I18nService` genutzt. Die
  Sprache ist ein additives `language`-Setting (de|en), umschaltbar in den
  Einstellungen.
- **Englische Lokalisierung (EN-L10n).** Vollständige englische Übersetzung
  aller Ansichten, Komponenten, Fehlermeldungen und des PDF-Jahresberichts
  (DE/EN paritätsgleich).
- **Progressive Web App (N1008).** `manifest.webmanifest` + Service-Worker
  (`sw.js`, Root-Scope) + 192/512-Icons. Installierbar (standalone) und
  offline-fähig: App-Shell, alle View-Module, Schriften/CDN sowie zuletzt
  geladene API-Daten werden gecacht; die App startet und rendert ohne Netz.
- **Barrierefreiheit (N1009).** Skip-Link, sichtbarer Fokus-Ring
  (`:focus-visible`), `prefers-reduced-motion`, dynamisches `<html lang>`,
  ARIA-Landmarks, Fokus-Management bei SPA-Navigation, Modal-Focus-Trap mit
  Fokus-Rückgabe, Label↔Feld-Verknüpfung in allen Formularen, `scope="col"`
  in allen Tabellen, zugängliche Namen für Icon-Buttons, Text-Alternativen
  für alle Diagramme, tastaturbedienbare CSV-Drop-Zonen und Status-/Hinweis-
  Ansagen über Live-Regions.

### Changed

- **UX-Politur.** Dashboard-Trend-Indikatoren als dezent getönte Chips,
  gleichmäßigere Karten-Abstände im Raster, Null-Kosten als gedämpftes „—"
  statt „0 €". Einheitlicher Zeilen-Hover für alle Tabellen.
- **Sprach-Priorität.** Das `language`-Setting ist nun die maßgebliche Quelle
  für ALLE serverseitigen Texte (auch PDF-Report und Fehlermeldungen); der
  Browser-`Accept-Language`-Header dient nur noch als Fallback ohne gesetzte
  Sprache.

### Fixed

- **PDF-Report in falscher Sprache.** Der PDF-Jahresbericht (und die Backend-
  Fehlermeldungen) folgten dem Browser-`Accept-Language` statt der App-Sprache
  — bei englischer App auf deutschem Browser kam ein deutsches PDF. Jetzt
  maßgeblich: das `language`-Setting.
- **Unsichtbarer Text im Hellmodus.** In der Zählerstands-Erfassung nutzten
  Feld-Labels, die „Letzter Stand"-Zeile und Karten-Untertitel ein nicht
  definiertes CSS-Token (`--fg-muted`) mit weißem Fallback — im Light-Theme
  praktisch unsichtbar. Auf ein theme-bewusstes Token umgestellt.

---

## [1.9.3] — 2026-06-02 — Echte UI-Screenshots statt SVG-Mockups

PATCH-Release. **Nur Dokumentation** — kein Anwendungscode.

### Changed

- **UI-Referenz mit echten Screenshots.** Die handgezeichneten SVG-Mockups
  unter `docs/ui/mockups/` wurden durch **echte Bildschirmaufnahmen** der
  laufenden App (mit Demo-Datensatz, Light-Theme) ersetzt — eine PNG je View
  unter `docs/ui/screenshots/`. `docs/ui/01-views.md` umfassend überarbeitet:
  jetzt **alle 12 Ansichten** inkl. der neuen **PV-View** (F1005) und der
  **Topologie-Hinweise** in der Zähler-View (F1006).
- Disclaimer „schematische SVG-Mockups" in README und Kompendium-Index durch
  „echte Screenshots" ersetzt; `docs/screenshots/README.md` zu einer schlanken
  Anleitung zum Neu-Erzeugen der Screenshots umgeschrieben.

### Removed

- Die 11 SVG-Mockup-Dateien unter `docs/ui/mockups/` (durch echte PNGs ersetzt).

---

## [1.9.2] — 2026-06-02 — Dokumentations-Review + Roadmap-Neusortierung

PATCH-Release. **Nur Dokumentation und Roadmap** — kein Anwendungscode, keine
Schema- oder Verhaltensänderung.

### Roadmap

- **Smart-Meter-Major (v3.0.0) gestrichen.** Echtes Metering (Smart-Meter-
  Auslesung) wird bewusst an Home Assistant delegiert (F1009-Ingest); der
  Energietracker bleibt die schlanke Vertrags-/Kosten-/Prognose-Oberfläche.
- **N1011** (API-Versionierung) aus der festen Reihenfolge in den
  „Bedarfsgetrieben"-Block verschoben (war nur Smart-Meter-Vorbereitung).
- **Neue strategische Leitlinie:** Ausbau der Home-Assistant-Integration
  (als bedarfsgetriebenes F1010+ skizziert). Geplante Reihenfolge endet bei
  EN-Lokalisierung (v2.0.0); nächster Slot unverändert F1008.

### Dokumentation

- **Vollständiger Faktenabgleich** aller Docs auf den Code-Stand: Schema 1.3.0,
  68 API-Routen, 24 Services / 20 Controller, 12 Views, 40 Settings-Schlüssel,
  Testzahlen (86/274 PHPUnit, 20/20 + 36/36 Frontend). Veraltete Smart-Meter-
  Verweise bereinigt; Schema-Historie ergänzt.
- **Neue Features dokumentiert:** Meter-Topologie (F1006) und
  Home-Assistant-Anbindung (F1009) durchgängig in Datenmodell, API-Referenz,
  Architektur, UI-Referenz und README.
- **Neue, nutzerorientierte Dokumente:**
  - `docs/ERSTE-SCHRITTE.md` — geführtes Beispiel von der Installation bis zur
    ersten Prognose.
  - `docs/USE-CASES.md` — vier durchgerechnete Praxisfälle: WG mit geteilten
    Zählern, Smart-Home-Vollausbau, PV-Haushalt mit Wärmepumpe, Vermieter mit
    mehreren Einheiten.
  - `docs/functional/13-meter-topologie.md` — Subzähler & Zählergruppen
    fachlich erklärt.
- **Verbesserte Struktur & Verlinkung:** Kompendium-Index um Einstiegs- und
  Praxis-Sektion erweitert, Rollen-Wegweiser ausgebaut, Szenario-Docs mit
  „Weiterführend"-Verweisen. Alle internen Doku-Links geprüft.

---

## [1.9.1] — 2026-06-01 — Frisch-Install-Fix + CI-Wartung

PATCH-Release. Keine Schema-Änderung, keine neuen Features.

### Fixed

- **Frischer Docker-Container startet jetzt mit Standard-Zählern.** Bei einem
  komplett leeren Datenverzeichnis (echter Erststart) lief bisher `migrate()`
  statt `initFresh()` — dadurch hatte ein frischer Container 0 Zähler für
  Gas/Strom/Wasser. Neu erkennt `Migrator::isPristine()` das leere Verzeichnis,
  sodass beim Erststart `initFresh()` läuft und die Standard-Zähler anlegt.
  Bestehende Installationen und Migrationspfade (v0.9.0-Altdaten, Demo-Daten
  mit vorhandener `meta.json`) sind nicht betroffen.

### Changed

- **CI: Node-24-Opt-in.** `.github/workflows/ci.yml` setzt nun
  `FORCE_JAVASCRIPT_ACTIONS_TO_NODE24` (analog `docker-publish.yml`, N1012),
  damit `actions/cache@v4` & Co. auf Node 24 laufen — die Node-20-Deprecations-
  Annotation entfällt.

### Tests

- 5 neue PHPUnit-Tests (`PristineInitTest`) für die Frisch-Install-Erkennung.
  Gesamt: 86 Tests / 274 Assertions.

---

## [1.9.0] — 2026-06-01 — F1009 Home-Assistant-Anbindung

MINOR-Release. Offizielle Integration für **Home Assistant**: HA liest Smart
Meter aus und pusht Zählerstände an den Energietracker, der weiterhin Verträge,
Kosten und Prognosen übernimmt. Ersetzt eine kursierende, technisch falsche
Forenanleitung durch eine saubere, abwärtskompatible Lösung. Schema-Migration
**1.2.0 → 1.3.0** (rein additiv).

### Added

- **F1009 — Push-Ingest-Endpoint `POST /api/ingest`.** Nimmt
  `{ utility, meter, value, date? }` und macht ein **Upsert pro
  (Zähler, Datum)**: ein erneuter Push am selben Tag aktualisiert den Wert,
  statt Duplikate anzulegen (idempotent — robust gegen mehrfaches Senden).
  `date` ist optional (Default heute) und akzeptiert auch volle ISO-Zeitstempel
  (wird auf das Datum gekürzt).
- **Opt-in Token-Authentifizierung.** Neue Endpoints
  `GET/POST/DELETE /api/auth/token`. Solange **kein** Token gesetzt ist, bleibt
  die API unverändert offen (keine Breaking Change für bestehende
  LAN-Installationen). Sobald ein Token existiert, verlangt `/api/ingest` einen
  `Authorization: Bearer <token>`-Header. Der Token wird **einmalig** im
  Klartext angezeigt und nur als SHA-256-**Hash** in einer separaten
  `data/auth.json` gespeichert (nicht in `settings.json`; vom Backup
  ausgenommen). Verifikation per `hash_equals` (konstante Zeit).
- **Zähler-Alias `external_id`.** Jeder Zähler kann optional eine pro
  Verbrauchsart eindeutige, frei vergebbare ID erhalten (z. B.
  `stromzaehler_haus`), die in HA statt der internen ID verwendet wird. Der
  Ingest akzeptiert Alias **oder** interne ID.
- **Einstellungs-Sektion „🏠 Home-Assistant-Anbindung".** Token
  erzeugen/anzeigen (einmalig)/widerrufen, Zähler-Aliase pflegen und ein
  fertiges, kopierbares HA-`rest_command`-YAML-Snippet.
- **Doku:** neue [`docs/HOME-ASSISTANT.md`](docs/anleitungen/home-assistant.md) mit
  Schritt-für-Schritt-Anleitung, Fehlersuche und zwei Use-Cases (Eigenheim mit
  PV/Fernwärme, Mietwohnung Strom/Gas/Wasser); `docs/API.md` um Auth- und
  Ingest-Endpoints erweitert.

### Changed

- **Schema 1.2.0 → 1.3.0.** Jeder Zähler trägt nun `external_id` (Default
  `null`). Migration additiv und idempotent; Auto-Migration beim ersten Start.

### Validation

- `external_id`: 1–64 Zeichen aus `[A-Za-z0-9_.-]`, eindeutig je Utility.
- `/api/ingest` lehnt Delivery-Utilities (Heizöl/Pellets — nutzen Lieferungen
  statt Ablesungen), unbekannte Zähler und nicht-numerische Werte mit `400` ab;
  fehlender/falscher Token bei aktiver Auth → `401`.

### Security-Hinweis

- Die kursierende Forenanleitung (`POST /api.php` mit
  `action`/`value`/`timestamp` und Token aus `settings.json`) ist **falsch** —
  keiner dieser Bestandteile existierte je. Die offizielle Schnittstelle ist
  oben beschrieben und in der Doku klar als korrekt gekennzeichnet.

### Tests

- 15 neue PHPUnit-Tests (`HomeAssistantIngestTest`): Token-Hash/`hash_equals`,
  Auth-401/200, Ingest-Upsert-by-date (idempotent), Alias-Auflösung +
  Eindeutigkeit, Migration `external_id`. Gesamt: 81 Tests / 261 Assertions.
- Frontend-API-Shape um Auth-Status, `external_id` und einen Ingest-Roundtrip
  erweitert; CI-Migrations-Smoke prüft jetzt 1.3.0 inkl. `external_id`.

---

## [1.8.0] — 2026-06-01 — F1006 Meter-Topologie (Subzähler + Gruppen)

MINOR-Release. Zähler können jetzt in Beziehung zueinander stehen:
**Subzähler** (Reihenschaltung) werden vom Elternzähler abgezogen,
**Gruppen** fassen mehrere Zähler im Dashboard zusammen. Schema-Migration
**1.1.0 → 1.2.0** (rein additiv, verlustfrei).

### Added

- **F1006 — Meter-Topologie.** Zwei neue, optionale Zähler-Beziehungen:
  - **Subzähler / Reihenschaltung** (`parent_meter_id`): z. B. eine
    Wärmepumpe hinter dem Haushaltsstrom. Der Elternzähler misst brutto
    inklusive seiner Subzähler; in der Verbrauchsart-Gesamtsumme zählt daher
    nur der Elternzähler, der Subzähler wird **nicht doppelt** addiert,
    sondern als Aufschlüsselung eingerückt dargestellt.
  - **Gruppen** (`meter_group_id`): mehrere Zähler (z. B. NT + HT Strom oder
    mehrere Wallboxen) werden im Dashboard zu einem Eintrag zusammengefasst.
    Neue Gruppen-Stammdaten je Verbrauchsart in `meter_groups.json`.
- **Merge-Wizard.** Geführter Dialog „Zähler zusammenführen" im Zähler-View:
  mehrere bestehende Zähler per Mehrfachauswahl zu einer (neuen oder
  bestehenden) Gruppe zusammenfassen.
- **Neue API-Endpoints** (Zählergruppen):
  `GET/POST /api/utility/{utility}/meter-groups`,
  `PATCH/DELETE /api/utility/{utility}/meter-groups/{groupId}`,
  `POST /api/utility/{utility}/meter-groups/merge`. Der Consumption-Endpoint
  liefert zusätzlich `meter_groups[]` für die Dashboard-Aufschlüsselung.

### Changed

- **Schema 1.1.0 → 1.2.0.** Jeder Zähler trägt nun `parent_meter_id` und
  `meter_group_id` (Default `null`). Die Migration ist additiv und idempotent
  (folgt dem bestehenden Migrator-Muster); bestehende Daten bleiben
  unangetastet. Auto-Migration beim ersten Start hebt vorhandene
  Installationen automatisch an.
- Verträge bleiben in dieser Version **unverändert pro Zähler** — Gruppen
  fassen ausschließlich den Verbrauch fürs Dashboard zusammen. Ein
  Gruppen-Vertrags-Saldo (Vertrag gegen Gruppensumme) ist bewusst auf ein
  späteres Release vertagt.

### Validation

- **Keine mehrstufigen Subzähler-Ketten** (max. 1 Ebene): der gewählte
  Elternzähler darf selbst kein Subzähler sein und umgekehrt.
- **Keine Selbstreferenz / unbekannte Referenzen:** `parent_meter_id` und
  `meter_group_id` müssen auf existierende, gültige Ziele zeigen.
- **delete-Guards erweitert:** ein Elternzähler mit zugeordneten Subzählern
  kann nicht gelöscht werden, ohne die Zuordnung vorher aufzulösen; das
  Löschen einer Gruppe löst ihre Mitglieder (statt zu blockieren).

### Tests

- 15 neue PHPUnit-Tests (`MeterTopologyTest`): Migration (idempotent +
  Feld-Defaults), Validierung (Ketten/Zyklen/Existenz), Gruppen-CRUD,
  Merge-Wizard, delete-Guards und Aggregation ohne Doppelzählung.
  Gesamt: 66 Tests / 219 Assertions.
- Frontend-API-Shape um Gruppen-Endpoint + Topologie-Felder erweitert;
  CI-Migrations-Smoke prüft jetzt 1.2.0 inkl. `meter_groups.json`.

---

## [1.7.4] — 2026-05-31 — F1007 Demo-Daten-Import über die Einstellungen

MINOR-Release. Macht den Demo-Datensatz per Knopfdruck in der UI ladbar —
ideal für einen frisch installierten oder containerisierten, leeren
Energietracker.

### Added

- **F1007 — Demo-Daten-Komfort-Import.** Im Einstellungs-View unter
  „Backup & Wiederherstellung" ein neuer Button **„Demo-Daten laden"**.
  - Lädt das mitgelieferte Demo-JSON-Backup über den bestehenden
    Restore-Pfad (`BackupService::import()`) — inklusive Schema-Guard und
    automatischem Pre-Restore-Snapshot (N1004), also verlustfrei rückholbar.
  - **Warnung vorab**, wenn bereits Daten vorhanden sind (Bestätigungsdialog);
    bei leerem Tracker direkter Import ohne Nachfrage.
  - Neuer Service `DemoService` + Controller, Endpoints
    `GET /api/demo/status` (`{available, is_empty}`) und
    `POST /api/demo/import` (Body `{force}`). „Leer" = kein Zähler über alle
    Verbrauchsarten.
  - Architektur: **Variante B (serverseitig)** — das Demo-Backup wird vom
    Server gelesen; im Docker-Image ist genau diese eine Datei enthalten
    (`.dockerignore`-Ausnahme), nicht das ganze `demo-data/`-Verzeichnis.

### Tests

- Neue PHPUnit-Klasse `DemoServiceTest` (4 Tests): leer-Erkennung +
  Verfügbarkeit, Import füllt Zähler, Abbruch ohne `force` bei vorhandenen
  Daten, erzwungener Re-Import.

---

## [1.7.3] — 2026-05-31 — N1005 Docker-Image + N1010 strukturiertes Logging

MINOR-Release (zwei nicht-funktionale Anforderungen, kein Schemawechsel).
Macht Energietracker als Container reproduzierbar betreibbar und gibt ihm
zum ersten Mal echtes strukturiertes Logging — beide Themen gehören
zusammen, weil ein Container ohne maschinenlesbare Logs nur halb betreibbar
ist.

### Added

- **N1005 — Docker-Image (Single-Container).** `Dockerfile` auf Basis
  `php:8.4-fpm-alpine` mit nginx + php-fpm, von `supervisord`
  zusammengehalten. Ein `docker run -p 8080:80 -v ./data:/data …` genügt.
  - `docker-compose.yml` mit Volume-Mount für `./data` und Log-ENV.
  - `docker/nginx.conf` spiegelt 1:1 das Routing aus `router.php`
    (statische Assets, `/data` + `/src` gesperrt, `/api(.php)/…` → api.php,
    SPA-Fallback auf index.php).
  - `docker/php-fpm-app.conf`: `clear_env = no` (reicht `ET_*`-ENV an PHP
    durch) und `catch_workers_output = yes` (Worker-stderr → `docker logs`).
  - Container-`HEALTHCHECK` nutzt den N1003-Endpoint `GET /api/health`.
  - **GHCR-Publikation**: neuer Workflow `.github/workflows/docker-publish.yml`
    baut bei jedem `v*`-Tag und pusht nach
    `ghcr.io/bingerminger/energietracker` (Tags `{version}`, `{major}.{minor}`,
    `latest`).
  - **CI**: neuer Job `docker` baut das Image und smoke-testet es end-to-end
    (Health, `/api/…` und `/api.php/api/…`, statisches Asset, SPA-Fallback,
    `/data`-Sperre).
- **N1010 — strukturiertes Logging.** Neuer, abhängigkeitsfreier
  `Energietracker\Logging\Logger` (PSR-3-*orientiert*, ohne `psr/log`-
  Dependency — die Laufzeit bleibt Composer-frei). Ein JSON-Objekt pro
  Zeile („JSON Lines"), Default-Ziel stderr.
  - Steuerung per ENV: `ET_LOG_LEVEL` (debug|info|warning|error, Default
    info), `ET_LOG_DEST` (stderr|file|null, Default stderr), `ET_LOG_FILE`
    (Default `<dataDir>/logs/app.log`).
  - `ErrorHandler` loggt ab jetzt jede Exception und jeden fatalen Fehler
    (Level error, mit Typ/Datei/Zeile/HTTP-Status), bevor die JSON-Antwort
    rausgeht — vorher gingen Fehler ungeloggt verloren.
  - App-Lebenszyklus wird geloggt: Migration ausgeführt / frische
    Initialisierung (info), ein Access-Log-Eintrag pro Request (debug, im
    Default-Level also stumm).

### Tests

- Neue PHPUnit-Klasse `LoggerTest` (4 Tests): JSON-Lines-Format,
  Level-Schwellwert, Null-Ziel (aus), Fallback bei unbekanntem Level.
  Suite jetzt **47 Tests / 166 Assertions**, alle grün.

### Fixed

- **Multi-Arch-Image** (Nachzügler am selben Tag): der erste GHCR-Publish
  baute nur `linux/amd64`, sodass `docker pull` auf Apple Silicon /
  arm64 mit „no matching manifest for linux/arm64/v8" scheiterte. Der
  Publish-Workflow baut jetzt via QEMU/Buildx eine Manifest-Liste für
  **`linux/amd64` + `linux/arm64`**; das `v1.7.3`-Image wurde neu
  veröffentlicht.

---

## [1.7.2] — 2026-05-23 — P-PV-01: PV-Einspeisung als Erlös statt Kosten + realistische Forecast-Demodaten

PATCH-Release. Behebt das in v1.7.1 beobachtete Artefakt P-PV-01: die
PV-Einspeisungs-Detail-View rechnete und färbte den Vergütungs-Erlös mit
der generischen Verbrauchs-Semantik („Nachzahlung", „Unterzahlt", rot).

### Fixed

- **P-PV-01 (Backend)** — `ConsumptionService::contractStatus()` für
  `accounting_kind = feed_in`:
  - **Verdict-Achse umgedreht**: positiver Saldo ist eine `Auszahlung`
    des Netzbetreibers (gut), keine `Nachzahlung`. Negativer Saldo →
    `Rückforderung` statt `Erstattung`.
  - **Projektionshorizont begrenzt**: feed_in-Verträge werden bis zur
    nächsten Jahresabrechnung (`billing_cycle_anchor`) projiziert, nicht
    bis zum Vertragsende. Ein 20-Jahres-EEG-Vertrag (Ende z.B. 2043)
    erzeugte vorher ein absurdes „erwartet +10.756 €"; jetzt ~+2.000 €
    bis zur nächsten Abrechnung.
- **P-PV-01 (Frontend)** — `public/js/views/utility.js` für feed_in:
  - KPI „Verbrauch" → „Einspeisung", „Kosten" → „Erlös" (grün).
  - „Abschläge"-KPI ausgeblendet (Einspeisung hat keine Abschläge).
  - Saldo-Karte: „Verbraucht" → „Vergütung", „Abschlag bezahlt" →
    „Bereits ausgezahlt (über Netzbetreiber)", „Aktueller Saldo" →
    „Vergütungsanspruch / Guthaben beim Netzbetreiber". Positiver Saldo
    jetzt **grün** (Vergütung), nicht rot.
  - 3-Monats-Trend-Banner für `feed_in`/`generation` unterdrückt — der
    Vergleich ist bei sonnengetriebenen Reihen reine Saisonalität
    (Frühling vs. Winter), kein echter Verbrauchstrend.

### Changed

- **Demo-Daten** `demo-data/pv_einspeisung/` und `demo-data/pv_erzeugung/`
  neu generiert mit realistischer Jahres-Streuung (gutes/schlechtes
  Sonnenjahr ±8–12 %: 2024 ~10.260 kWh, 2025 ~9.370 kWh) plus
  Monatsrauschen, Reihe bis 2026-05. Damit liefert das Forecast-
  Saisonprofil für PV eine aussagekräftige, nicht-triviale Demo
  (Sommer-Peak ~910 kWh/Monat, Herbst fallend).

### Migration

Keine. Schema bleibt **1.1.0**. Reine Anzeige-/Berechnungs-Korrektur und
Demo-Daten — bestehende User-Daten unberührt.

### Tests

- `vendor/bin/phpunit` → **43 Tests / 152 Assertions, alle grün**
  (41 aus v1.7.1 + 2 neue):
  - `ContractStatusFeedInTest` (2) — feed_in-Verdict ist „Auszahlung"
    (nicht „Nachzahlung"); Projektion bleibt innerhalb der nächsten
    Abrechnungsperiode statt bis EEG-Vertragsende 2043.
- Frontend-API-Shape 14/14, Browser-Render 36/36 grün.

### Lessons Learned

- **Generische Views brauchen explizite Sonderfall-Schalter.** F1005
  (v1.7.0) hat PV als eigene Utility sauber modelliert, aber die
  Detail-View blind die Verbrauchs-Semantik wiederverwendet — Code lief
  grün durch alle Tests, war fachlich aber invertiert. Erst der Blick
  auf den realen Screenshot („+10.756 € Nachzahlung") deckte es auf.
  Lesson: bei einem neuen `accounting_kind` ist die Annahme „die
  bestehende View passt schon" zu prüfen, nicht vorauszusetzen.
- **Demo-Daten ohne Streuung verstecken Forecast-Bugs.** Die erste
  PV-Demo (v1.7.1) hatte jährlich identische Werte → perfekte Regression,
  die Forecast-Qualität war nicht beurteilbar. Realistische Jahres-/
  Monats-Streuung macht die Demo erst als Test- und Verkaufsartefakt
  brauchbar.

[#13]: https://github.com/Bingerminger/energietracker/issues/13

---

## [1.7.1] — 2026-05-23 — N1004 (Backup/Restore-UI) + Demo-Daten und Doku für PV nachgereicht

### Added

- **N1004** — Backup-Restore-Sicherungen:
  - Vor jedem `BackupService::import()` legt die App automatisch einen
    Snapshot der aktuellen Daten unter `data/backups/pre-restore-<ts>.json`
    ab. Wer mit dem Import-Ergebnis unzufrieden ist, kann diesen
    Snapshot wieder einspielen.
  - Schema-Version-Check: Backups mit `meta.schema_version >`
    `Migrator::SCHEMA_VERSION` werden hart abgelehnt
    (`InvalidArgumentException`). Vermeidet das stille Einspielen eines
    1.2.0-Backups in eine 1.1.0-App.
  - Restore-Report trägt jetzt `auto_snapshot_before_restore` (Dateiname
    oder Fehlerobjekt). Frontend zeigt den Namen im Erfolgs-Toast.
- **Demo-Daten v1.7.0 nachgereicht** (`demo-data/pv_einspeisung/` und
  `demo-data/pv_erzeugung/`):
  - Realistisches 10-kWp-Eigenheim-Szenario, Inbetriebnahme 2023-04-01,
    Standort Leipzig (analog Strom-Demo).
  - 36 monatliche Ablesungen je Zähler bis 2026-03-15.
  - Jahresertrag ~9.500 kWh, Eigenverbrauchsquote 30 %, Autarkiequote
    ~46 %, EEG-Einspeisevergütung 8,2 ct/kWh (IB 04/2023 nach § 48 EEG
    2023). `demo-data/settings.json` aktiviert beide PV-Utilities.
- **Szenario-Doku für PV**:
  - [`docs/functional/08-szenario-eigenheim.md`](docs/verstehen/08-szenario-eigenheim.md)
    um Sektion 6 „Photovoltaik — Einrichtung und Lesart" erweitert
    (welche Zähler bei welcher Anlage, EEG-Sätze, Strom-Saldo-Lesart,
    Autarkie- und EV-Quote, CO₂-als-vermieden, Erfassungs-Disziplin).
  - [`docs/functional/07-szenario-wohnung.md`](docs/verstehen/07-szenario-wohnung.md)
    um Sektion 7 „Sonderfall Balkonkraftwerk" ergänzt (warum
    `pv_einspeisung` dort nichts bringt, `pv_erzeugung` optional als
    Performance-Kontrolle).

### Changed

- UI: der Restore-Confirm-Dialog erklärt jetzt den automatischen
  Pre-Restore-Snapshot — verringert die Reibung beim Klick, weil der
  User weiß, dass ein Rollback-Pfad existiert.
- `BackupService::saveSnapshot()` akzeptiert optional einen
  `$prefix`-Parameter (Default `backup_`). Bestehende Aufrufer
  unverändert; intern genutzt für `pre-restore-` Sicherungen.

### Migration

Keine. Schema bleibt **1.1.0**. Bestehende User-Daten werden nicht
angefasst; Demo-Daten-Erweiterung ist nur für frische Installationen
relevant.

### Tests

- `vendor/bin/phpunit` → **41 Tests / 146 Assertions, alle grün**
  (38 aus v1.7.0 + 3 neue):
  - `BackupServiceRestoreGuardTest` (3) — Schema-Guard wirft bei
    neuerem Backup-Schema, akzeptiert gleiches Schema, legt Auto-
    Snapshot im `backups/`-Verzeichnis ab.

### Lessons Learned

- **Demo + Doku gehören zum Feature.** v1.7.0 lieferte Code, Tests und
  Detail-Konzept, aber keine Demo-Daten und keine ausführliche
  Szenario-Doku. Effekt: ein User, der die Demo lädt, sah keinen
  Mehrwert von F1005, ein User, der die Eigenheim-Doku las, fand kein
  Wort zu PV. Lesson: bei Feature-Releases die Demo-Daten- und
  Szenario-Doku-Erweiterung als verpflichtende Sub-Tasks im
  Release-Plan führen.
- **Bestehender Code zuerst lesen, dann skizzieren.** Die Roadmap-Skizze
  für N1004 forderte „ZIP-Stream" — der bestehende BackupService liefert
  JSON, was menschenlesbar, leicht diff-bar und ohne `ext-zip`-Abhängig-
  keit ist. Die JSON-Lösung beizubehalten und nur die fehlenden
  Sicherungen (Schema-Guard, Auto-Snapshot vor Restore) zu ergänzen,
  war der richtige Code-First-Move.

---

## [1.7.0] — 2026-05-23 — F1005: PV-Einspeisung + Erzeugung + Autarkiequote, N1003: Health-Check

Erstes funktionales Release seit v1.6.0 — F1004. Die NFR-Slots N1001/N1002
in v1.6.2/v1.6.3 haben das Regression-Safety-Net geschaffen, das die
substanziellere Erweiterung um Photovoltaik erst risikoarm möglich gemacht
hat.

### Added

- **F1005** — Photovoltaik. Zwei neue Utilities erweitern das
  6-Utility-Modell auf 8:
  - `pv_einspeisung` — Einspeisezähler des Verteilnetzbetreibers, mit
    vereinfachtem Vertragsmodell (nur ct/kWh-Einspeisevergütung; kein
    Grundpreis, kein Abschlagsplan, keine Sonderzahlungen — der
    Verteilnetzbetreiber zahlt nach Erzeugung, nicht nach Plan).
  - `pv_erzeugung` — Wechselrichter-Gesamtertrag, rein statistisch
    (keine Verträge — Vertrag-Create wird hart abgelehnt).
  Beide ohne Default-Meter (PV ist optional; wer keine Anlage hat,
  bekommt keine „Phantom-Zähler" angeboten). Beide cumulative,
  kWh-nativ, `accounting_kind`-Property neu in der `Utilities`-SSOT.
- **F1005 — Strom-Saldo** (`StromSaldoService` + `GET /api/strom-saldo`).
  Kombinierte KPI `bezug_cost − einspeisung_revenue` mit
  Vorzeichen-Konvention `positiv = Netto-Kosten`, `negativ = Netto-Erlös`.
  Liefert monatliche und jährliche Aggregate; Hauptdashboard zeigt das
  laufende Jahr als neue Insight-Karte.
- **F1005 — PV-Eigenverbrauch + Autarkiequote** (`PvSummaryService` +
  `GET /api/pv-summary`).
  `eigenverbrauch = erzeugung − einspeisung` (auf ≥ 0 geklammt),
  `eigenverbrauchsquote = eigenverbrauch / erzeugung`,
  `autarkiequote = eigenverbrauch / (eigenverbrauch + bezug)`.
  Quoten sind null, wenn der Nenner < 0,1 kWh ist; Feld
  `has_generation_meter` zeigt an, ob die App den Eigenverbrauch
  überhaupt berechnen kann.
- **CO₂-Anzeige als „vermieden"** für `pv_einspeisung`. Eingespeiste
  kWh × `co2_strom`-Faktor wird als negativer Wert mit Tooltip
  „Vereinfachte Modellrechnung; PV-Lebenszyklus nicht berücksichtigt"
  ausgewiesen.
- **N1003** — Health-Check. `GET /api/health` liefert `version`,
  `schema_version`, `data_dir_writable`, `migrations_pending`,
  `data_initialized_at`, `php_version`, `timezone`. Eignet sich für
  Synology-Healthcheck und „bei mir geht nichts"-Triage.
- Neue Frontend-API-Wrapper `api.stromSaldo()`, `api.pvSummary()`,
  `api.health()`.
- Neues Konzept-Dokument
  [`docs/functional/12-pv.md`](docs/verstehen/12-pv.md).

### Changed

- `Utilities` SSOT um die Helper `hasContracts()`, `accountingKind()`,
  `isFeedIn()`, `isGenerationOnly()` erweitert. `hasAdvancePaymentContracts()`
  schließt PV nun explizit aus (kein Abschlagsmodell).
- `Migrator::initFresh()` legt für PV-Utilities (wie für Heizöl/Pellets)
  keinen Default-Meter an.
- `ContractService::create()` weist Vertrag-Anlage auf Statistik-Utilities
  (`pv_erzeugung`) hart mit `InvalidArgumentException` zurück und
  ignoriert für `pv_einspeisung` die Felder `base_prices`,
  `advance_payments`, `special_payments`.
- `JsonStore::__construct()` löst das `rootDir` einmal per `realpath()`
  auf. Pre-existing macOS-Bug: `/tmp` ist ein Symlink auf `/private/tmp`;
  die Path-Prüfung mit dem unaufgelösten Pfad warf bisher bei jedem
  lokalen Test-Setup „Ungültiger Speicherpfad". CI auf Linux war nicht
  betroffen.
- Browser-Render-Test um Render-Smokes für `pv_einspeisung` und
  `pv_erzeugung` erweitert.

### Migration

Keine. Schema bleibt **1.1.0**. Bestehende Installationen erhalten beim
nächsten Lese-/Schreibzugriff transparent leere PV-Verzeichnisse über
die defensive `JsonStore::read()`-Default-Logik. PV-Utilities sind im
SettingsService-Default `active_utilities = ['gas', 'strom', 'wasser']`
NICHT enthalten — wer PV erfassen möchte, aktiviert sie in den
Einstellungen.

### Tests

- `vendor/bin/phpunit` → **38 Tests / 139 Assertions, alle grün**
  (25 aus v1.6.3 + 13 neue für F1005/N1003):
  - `PvUtilityReadingPathSmokeTest` (3) — Standard-Pfade greifen für PV
    ohne Anpassung; Helper-Klassifikation korrekt.
  - `ContractServiceFeedInTariffTest` (2) — Feed-in-Schema vereinfacht;
    Generation-only-Utility lehnt Vertrag-Create ab.
  - `StromSaldoServiceTest` (3) — leer, Bezug-ohne-PV, PV-flippt-Saldo-
    negativ.
  - `PvSummaryServiceTest` (3) — ohne Erzeugungsmeter null-Quoten,
    Standard-Rechnung, Klammern bei inkonsistenten Daten.
  - `HealthCheckServiceTest` (2) — Shape stabil, Version stimmt mit
    VERSION-Datei.
- Frontend-API-Shape: **14/14 grün**.
- Browser-Render: **36/36 grün** (vorher 34; zwei neue PV-Render-Smokes).

### Lessons Learned

- **Macht der SSOT.** Zwei neue Utilities durch einen einzigen
  Eintrag in `Utilities.php` plus minimalem Migrator-Patch reichten,
  damit die kompletten Service-Pfade (Bridging, Anomaly, Forecast,
  ContractStatus, CSV-Export) ohne weitere Änderung greifen.
  Mit weniger SSOT-Disziplin wäre F1005 ein 10-Datei-Eingriff geworden.
- **Pre-existing JsonStore-Bug erst bei lokalem Endpunkt-Smoke sichtbar.**
  PHPUnit umging ihn mit `realpath()`-Workaround im Harness; der lokale
  PHP-Server stolperte sofort beim ersten `/api/health`-Aufruf.
  Lesson: lokaler Endpunkt-Smoke ist nicht ersetzbar durch grüne
  PHPUnit-Suite — der Workaround im Test-Harness hat den Bug *im
  Produktionscode* maskiert. Fix gehört in den Production-Code
  (`JsonStore::__construct`), nicht ins Test-Setup.
- **„Klein anfangen" vs. „Kundenwert".** Die Roadmap hatte F1005 als „S"
  geplant (nur Einspeisezähler). Die Multiple-Choice-Klärung mit dem
  User hat ergeben, dass Erzeugungszähler + Autarkiequote essenziell für
  den PV-Eigentümer-Use-Case sind — Slot wurde bewusst auf M–L
  hochgestuft, dafür ist v1.7.0 das erste Release in einer Weile, das
  sichtbaren Mehrwert für eine neue User-Gruppe liefert.

[#13]: https://github.com/Bingerminger/energietracker/issues/13

---

## [1.6.3] — 2026-05-22 — N1002: Edge-Case-Test-Suite

### Added

- **N1002** — Edge-Case-Suite aufbauend auf der PHPUnit-Foundation aus
  N1001. Alle 10 Konstellationen aus dem Roadmap-Slot abgedeckt, in vier
  neuen Test-Klassen unter `tests/unit/Services/`:
  - `ConsumptionEdgeCasesTest` — Zählerüberlauf, lange Lücke,
    doppeltes Datum, negativer Verbrauch, Schaltjahr, DST-Übergang,
    leerer/einzelner Zähler.
  - `ContractEdgeCasesTest` — Vertragswechsel mitten im Monat
    (Stichtag-Konvention: am 1. des Monats aktiver Vertrag bekommt den
    ganzen Monat) und Wechsel exakt zum 1.
  - `WaterContractEdgeCasesTest` — Wasser-Vertrag ohne Schmutz- und
    ohne Niederschlagswasser-Komponente.
  - `ReadingEdgeCasesTest` — Schreibpfad: Ablesung vor `installed_on`
    wird abgewiesen, Bulk-Import meldet sie als `skipped`+`errors` und
    importiert die übrigen Zeilen sauber; doppelte Daten im Import
    überschreiben statt zu duplizieren.

### Changed

- Keine. Diese Suite dokumentiert ausschließlich vorhandenes Verhalten;
  kein Test deckt einen Bug auf, kein Service-Code wurde geändert.

### Migration

Keine. Schema bleibt **1.1.0**.

### Tests

- `vendor/bin/phpunit` → **25 Tests / 80 Assertions, alle grün**
  (12 Tests aus v1.6.2 + 13 neue Edge-Case-Tests).
- Regression-Safety-Net für F1006 (Meter-Topologie) steht damit
  vollständig — `ConsumptionService::forMeter()` darf in v1.8.0 ohne
  Angst angefasst werden.

### Lessons Learned

- **Vorrechnen lohnt sich:** der erste DST-Test rechnete „15.→31.März =
  16 Tage", korrekt ist 17 (`DateTime::diff` liefert die Differenz, nicht
  die Kalendertage). Lieber den Test-Code laufen lassen und das
  beobachtete Verhalten dokumentieren, als das erwartete Verhalten
  vorzuformulieren.
- **PHPUnit-Risky-Test bei leerem Iterator:** ein `foreach`-Loop, der
  über `[]` läuft, führt zu null Assertions und wird als „risky" gemeldet
  (`failOnRisky=true` lässt den Test rot werden). Lösung: vor dem Loop
  eine Gesamt-Assertion (`array_sum`/`assertEmpty`), die den
  Verwerfungs-Pfad explizit prüft.

---

## [1.6.2] — 2026-05-22 — N1001: PHPUnit-Foundation für die Service-Schicht

### Added

- **N1001** — PHPUnit-Foundation. Erstmalige Composer-Nutzung im Repo,
  konsequent **dev-only**: `composer.json` führt `phpunit/phpunit ^11.5`
  als `require-dev`, der Runtime-Autoloader in `src/bootstrap.php` bleibt
  unverändert hand-rolled, der Auslieferungs-ZIP enthält weiterhin kein
  `vendor/`.
- Test-Verzeichnis `tests/unit/` mit Support-Basisklasse
  `ServiceTestCase`. Jeder Test bekommt ein frisches temporäres
  `data/`-Verzeichnis (via `Migrator::initFresh()`), die Services werden
  identisch zum App-Container zusammengesteckt — **keine Mocks der
  Storage-Schicht** (Lesson „Mocks nicht über echte Disk-I/O", v1.4.x).
- Drei Test-Klassen mit zusammen 12 Tests, fokussiert auf die in
  Issue [#13] gefixten Pfade:
  - `ConsumptionServiceBridgingTest` — 5 Bridging-Pfade
    (sauber, Off-by-one am Tausch-Tag, fehlender `final_counter`,
    Plausibilitäts-Cap, `device_swap`-Flagging).
  - `MeterServiceReplaceDeviceTest` — `old_final_counter` als Pflicht,
    `deviceOnDate`-Stichtag-Konvention (`>= removed_on` → neues Gerät).
  - `AnomalyServiceTest` — Wechsel-Monat aus z-Score-Erkennung
    ausgeschlossen, Feldnamen-Vertrag stabil.

### Changed

- `.github/workflows/ci.yml`: neuer Job `phpunit` (läuft nach
  `lint-php`), inkl. Composer-Cache. `lint-php` ignoriert jetzt
  zusätzlich `vendor/`.
- `.gitignore`: `.phpunit.cache/` und `.phpunit.result.cache` ergänzt.

### Migration

Keine. Schema bleibt **1.1.0**. Composer ist optional und wird
ausschließlich für die Test-Suite gebraucht — eine bestehende
Installation muss nichts tun.

### Tests

- `vendor/bin/phpunit` → **12 Tests, 41 Assertions, alle grün**.
- Bestehende Frontend-API-Shape- und Browser-Render-Tests unverändert,
  bleiben grün.

### Lessons Learned

- macOS-Spezial: `sys_get_temp_dir()` liefert `/var/folders/...` (Symlink
  auf `/private/var/folders/...`). `JsonStore::path()` prüft per
  `realpath()` und würde sonst „Ungültiger Speicherpfad" werfen — im
  Test-Harness das `dataDir` einmal mit `realpath()` auflösen.
- PHP 8.5-Deprecation „Implicit nullable parameter" ist hier schon
  aktiv. `?string $x = null` statt `string $x = null` schreiben, auch
  wenn die Production noch auf 8.4 läuft.
- Gas-Tests sind ungeeignet als Default-Fixture: der Conversion-Faktor
  `gas_kwh_per_m3` (Default 11.5) verzerrt erwartete Verbrauchssummen.
  Für Bridging-Unit-Tests `strom` wählen (`unit_to_kwh = false`,
  Conversion-Faktor = 1.0).

[#13]: https://github.com/Bingerminger/energietracker/issues/13

---

## [1.6.1] — 2026-05-21 — Bugfix: Wasser-KPI & Zählerwechsel-Ausschlag

### Fixed

- **Issue [#14] — Wasser-Sub-Dashboard zeigte 0 m³ Verbrauch.**
  `public/js/views/utility.js` summierte das KPI „Verbrauch" und die
  Spalte „m³" der Monatstabelle stur aus `m.kwh`. Wasser ist im
  Backend m³-nativ — `applyUtilityFields` legt den Wert nach
  Aggregation in `m.m3` um und nullt `m.kwh`. Folge: Wasser-View
  zeigte 0, obwohl Haupt-Dashboard und `m³/Tag`-Spalte (gespeist aus
  einem vor der Umlage gesetzten Feld) korrekt waren. Fix: `consKey`
  (`'kwh'` für kWh-Utilities, `'m3'` für m³-Utilities) wird in beiden
  Render-Funktionen (`render` und `monthlyTable`) auf Funktions-Scope
  gehoben und konsistent verwendet — KPI-Wert, Monatstabellen-Zelle
  und Footer-Total.

- **Issue [#13] — Riesiger Ausschlag im Monat des Zählertauschs.**
  Bei einem Tausch sah das Dashboard einen Spike von ~200 000 kWh
  (Gas) bzw. ~1 100 m³ (Wasser) im Wechsel-Monat. Vier Ursachen
  wurden gefunden und gefixt:

  1. **`MeterService::replaceDevice`** setzte still
     `final_counter = 0`, wenn das Frontend das Feld leer ließ. Das
     ist eine versteckte Datenkorruption: nach `replaceDevice`
     scheint das alte Gerät „sauber geschlossen", obwohl der echte
     Endstand fehlt. Jetzt wirft die API einen 400-Fehler, wenn
     `old_final_counter` fehlt.

  2. **Off-by-one in `MeterService::deviceOnDate`** und
     `ConsumptionService::deviceIdOnDate`: am Tausch-Tag
     (`removed_on`) wurde noch das ALTE Gerät zurückgegeben, weil
     `$date > $d['removed_on']` am exakten Wechsel-Tag false ist.
     Ablesungen am Tausch-Tag bekamen dadurch zur Anlegezeit
     fälschlich `device_id=alt`. Geändert auf `$date >=
     $d['removed_on']` → am Wechsel-Tag greift das neue Gerät.

  3. **Plausibilitäts-Check in `ConsumptionService::consumptionBetween`**:
     wenn der Vor-Stand (`prev.counter`) eines Bridging-Intervalls
     außerhalb des Wertebereichs `[initial_counter_alt,
     final_counter_alt]` des angeblich alten Geräts liegt, ist die
     `device_id` der Ablesung offensichtlich falsch zugewiesen
     (typischer Fall: Tausch-Tags-Ablesung mit dem frischen Stand des
     neuen Zählers — z. B. 0,1 m³ — wurde fälschlich `device=alt`
     gespeichert). Das Intervall wird verworfen statt einen
     200-fachen Ausschlag zu rechnen. Schützt auch bei
     Bestandsdaten, die noch mit dem Off-by-one (#2) angelegt wurden.

  4. **`AnomalyService::detect`** ignoriert Wechsel-Monate. Über ein
     neues `device_swap`-Flag pro Monatszeile (gesetzt von
     `ConsumptionService::markSwapMonths` für alle Monate, in denen
     `installed_on` oder `removed_on` eines nicht-initialen Geräts
     liegt) werden Tausch-Monate aus der z-Score-Erkennung
     ausgeschlossen — ein Tausch ist ein erklärlicher Sondereffekt,
     keine fachliche Anomalie.

### Tests

- `tests/frontend-api-shape.test.js` ergänzt um zwei Regressions-
  Checks: (a) Wasser-Monthly hat `m3 ≠ 0`, `kwh = 0`; (b)
  Monatszeilen tragen `device_swap`-Flag. **14/14 Checks bestanden.**
- `tests/browser-render.test.mjs` unverändert. **34/34 bestanden.**

### Migration

Keine Datenmodell-Änderungen. Schema bleibt **1.1.0**.

Hinweis: bestehende Ablesungen, deren `device_id` am Tausch-Tag durch
den alten Off-by-one falsch gesetzt wurde, bleiben in der JSON
gespeichert wie sie sind — der Plausibilitäts-Check (#3 oben)
verhindert lediglich den falschen Ausschlag im Chart. Wer die
Zuordnung sauber korrigieren möchte: Ablesung am Tausch-Tag im UI
löschen und neu anlegen (sie bekommt dann mit v1.6.1 die korrekte
`device_id=neu`).

### Lessons Learned

- **Default-Werte sind eine versteckte Datenkorruption.**
  `(float)($input['old_final_counter'] ?? 0)` ließ einen unvollständig
  konfigurierten Tausch aussehen wie einen sauber geschlossenen. Eine
  fehlende Pflichtangabe muss eine explizite 400-Antwort sein, kein
  stiller Default.
- **Off-by-one am Stichtag.** `>` und `>=` am Wechsel-Tag waren
  semantisch nicht durchgehend gleich definiert. Wenn ein Intervall
  am Tag X endet und das nächste am Tag X beginnt, gehört X
  konventionsmäßig zum NEUEN Intervall. Diese Konvention muss
  überall identisch sein (Anlage UND Auswertung).
- **Frontend-Backend-Feldnamen über mehrere Stages.** `kwh_per_day`
  wurde VOR `applyUtilityFields` gesetzt (also auf dem rohen `kwh`-
  Feld), dann legte `applyUtilityFields` `kwh` nach `m3` um. Beide
  Felder konnten danach widersprüchliche Aussagen tragen
  (M³-Spalte 0, M³/Tag 0,3). Lehre: utility-spezifische Umlagen
  müssen entweder ganz am Ende stattfinden ODER alle abgeleiteten
  Felder konsistent mitführen.
- **Defensive Plausibilitäts-Checks > kosmetische Ausschlag-
  Filter.** Erste Idee war ein „verwerfen wenn `total > 100×
  finalOld`". Das hat den Bug NICHT gefangen, weil die Werte des Melders
  knapp darunter lagen. Erst der **inhaltliche** Check „liegt
  `prev.counter` überhaupt im Wertebereich des angeblich alten
  Geräts" greift, weil er die Ursache (falsche device_id) prüft,
  nicht das Symptom (großer Wert).

[#13]: https://github.com/Bingerminger/energietracker/issues/13
[#14]: https://github.com/Bingerminger/energietracker/issues/14

---

## [1.6.0] — 2026-05-18 — F1004: Zentrale Zählerstand-Erfassung

### Added

- **F1004 — Zentraler Zählerstand-View** (`#/zaehlerstaende`).
  Neuer Menüpunkt an erster Position (eigene Gruppe „Erfassung"),
  mobile-first für die schnelle Vor-Ort-Erfassung auf dem iPhone.
  Bündelt alle kumulativen Zähler (**Gas, Strom, Wasser, Fernwärme**)
  in einer Karten-Liste mit jeweils:
  - Bezeichnung + Standort + Verbrauchsart-Icon
  - letzter bekannter Stand (Wert, Datum, ggf. „geschätzt"-Tag)
  - Eingabefeld für den neuen Stand (`inputmode="decimal"` →
    Zahlentastatur)
  - Datumsfeld (Default heute, pro Zeile überschreibbar)
  - „Geschätzt"-Toggle (mappt auf das bestehende `is_estimated`-Flag)
  - aufklappbare Notiz
  Ein Sticky-Save-Button am unteren Rand speichert alle ausgefüllten
  Karten sequenziell.

- **Neuer Aggregat-Endpunkt** `GET /api/readings-overview`. Liefert
  alle aktiven kumulativen Zähler plus jeweils letzte reale Ablesung
  in einem Roundtrip — beim Öffnen der Ansicht **ein** API-Call.
  Speichern erfolgt danach pro Zeile über die bestehende Route
  `POST /api/utility/{u}/readings`.

- **Mobile-First-Optimierung.** Touch-Targets ≥ 48 px,
  `env(safe-area-inset-bottom)` für den iPhone-Home-Indicator-Bereich,
  einspaltiges Layout unter 600 px, Karten-Maxbreite 720 px für
  Desktop/Tablet.

- **Inline-Validierung.** Rückwärts-Zählerstand wird mit einem
  orangefarbenen Hinweis markiert (nicht hart blockiert — Zählertausch
  ist ein realer Fall). Leere Karten werden beim Speichern still
  übersprungen.

- **Robust gegen Teilfehler.** Eine fehlerhafte Karte blockiert die
  anderen nicht; pro Karte erscheint ✓ oder ✗, am Ende fasst ein
  Toast zusammen. Nach erfolgreichem Speichern wird der „letzter
  Stand" in der Karte aktualisiert.

- **Doku.** Neue Seite [`docs/functional/11-zaehlerstaende.md`](docs/verstehen/11-zaehlerstaende.md)
  mit Aufbau, Validierungsregeln, Mobile-First-Designentscheidungen
  und expliziter Liste der bewusst nicht in v1.6.0 enthaltenen
  Features (Foto, Offline-Cache, OCR, Batch-Endpoint).

- **Tests.** `frontend-api-shape.test.js` deckt den neuen Endpunkt
  (Shape, Scope-Whitelist) ab; `browser-render.test.mjs` deckt die
  neue View (Render, Karten-Anzahl, `inputmode="decimal"`,
  ISO-Datum, Sticky-Save, Delivery-Ausschluss) ab. Stand v1.6.0:
  **12/12 Frontend-API-Shape**, **34/34 Browser-Render**.

### Internal

- `ReadingService::overview(array $activeUtilities)` als
  Aggregations-Helfer. Filtert auf `Utilities::isCumulative()` und
  ignoriert inaktive Zähler.
- `ReadingController::overview()` bindet den Endpunkt an;
  Settings-Injection im Konstruktor.
- Frontend: neues Modul `public/js/views/readings-entry.js`,
  Sidebar-Eintrag in eigener Gruppe „Erfassung" oberhalb des
  Dashboards, Router-Eintrag `#/zaehlerstaende`, API-Client-Methode
  `api.readingsOverview()`, neues Stylesheet
  `public/css/readings-entry.css`.

### Migration

- **Kein Migrationsschritt nötig.** Reine additive Erweiterung
  (neuer Endpunkt, neue View, kein Schemafeld). Bestehende
  Readings/Meters/Contracts unverändert. Schema bleibt **1.1.0**.

### Bewusst nicht enthalten

- Foto-Aufnahme, Offline-Modus, OCR/Ziffernerkennung,
  Batch-Speicher-Endpunkt. Begründet und dokumentiert in der
  funktionalen Doku (`11-zaehlerstaende.md`, Abschnitt „Was bewusst
  nicht in v1.6.0 ist").

---

## [1.5.1] — 2026-05-18 — CI-Fix: Testserver-Routing (router.php)

### Fixed

- **Browser-Render-Test in der CI scheiterte am Modulgraph-Crawl.**
  Der Testserver wurde mit `php -S … api.php` gestartet — damit lief
  **jeder** Request (auch `/public/js/app.js`) durch `api.php`, das nur
  `/api/*` kennt → HTTP 404 für statische Assets, der Modulgraph-Crawl
  brach ab. Neu: **`router.php`** als Built-in-Server-Router, der das
  nginx-Verhalten spiegelt:
  1. existierende statische Dateien direkt ausliefern,
  2. `/data/` und `/src/` sowie `*.php`-Quelltext mit 404 sperren
     (wie `location ~ ^/data/ { deny all; }`),
  3. `/api.php/…` **und** `/api/…` an `api.php` delegieren
     (SCRIPT_NAME korrekt gesetzt),
  4. sonst `index.php` (SPA-Shell, entspricht `try_files`).
- **CI-Server-Step überlebte den Schritt nicht.** Server-Start (`&`)
  und Testläufe lagen in getrennten `run:`-Blöcken; in GitHub Actions
  ist jeder `run:` eine eigene Shell, der Hintergrundprozess war im
  Folge-Step weg. Server-Start, Readiness-Probe, beide Test-Suites und
  Teardown (`trap … EXIT`) laufen jetzt in **einem** Step.
- Doku (`tests/README.md`, `docs/technical/05-testing.md`) auf
  `router.php` umgestellt, inkl. Begründung warum nicht `api.php`.

### Verifikation

- `frontend-api-shape`: **9/9** mit `router.php`.
- `browser-render`: Modulgraph lädt **alle 21 Module** via HTTP (200);
  der ursprünglich fehlschlagende Crawl ist behoben. Voller
  Suite-Durchlauf lokal mit altem Router bereits **28/28**; die
  Router-Änderung ist rein additiv/strikter (statische Auslieferung
  und `/api/`-Routing nachweislich 200, `/data//src` nachweislich 404).

### Hinweis

- **Kein Eingriff in Anwendungscode.** Reine Test-/CI-Infrastruktur.
  `router.php` wird ausschließlich von `php -S` benutzt; Produktiv­
  betrieb läuft unverändert über nginx/Apache. Schema unverändert 1.1.0.

---

## [1.5.0] — 2026-05-17 — F1003: Sonderzahlungen

### Added

- **F1003 — Sonderzahlungen bei vertragsrelevanten Energieträgern**
  (Gas, Strom, Fernwärme). Pro Standard-Vertrag lässt sich eine Liste
  von Sonderzahlungen pflegen, mit exakt fünf Arten:
  1. **Rückzahlung (mit Auswirkung auf Abschlagszahlungen)** — Guthaben
     vom Versorger; setzt zusätzlich einen neuen Monatsabschlag ab
     Stichtag.
  2. **Rückzahlung (ohne Auswirkung auf Abschlagszahlungen)** — reine
     Gutschrift, Abschlag unverändert.
  3. **Nachzahlung (mit Auswirkung auf Abschlagszahlungen)** — Zuzahlung
     nach Abrechnung; setzt zusätzlich einen neuen Monatsabschlag.
  4. **Nachzahlung (ohne Auswirkung auf Abschlagszahlungen)** — reine
     Zuzahlung, Abschlag unverändert.
  5. **Abschlagszahlung** — zusätzliche/einmalige Abschlagszahlung des
     Kunden.
- **Saldo-Integration.** Der Saldo rechnet jetzt
  `Kosten − gezahlte Abschläge + Sonderzahlungs-Netto`, wobei
  `Netto = Σ Rückzahlung − Σ Nachzahlung − Σ Abschlagszahlung`.
  Rückzahlungen gleichen eine Überzahlung aus (Saldo steigt),
  Nach-/Abschlagszahlungen senken die Schuld.
- **„mit Auswirkung auf Abschlagszahlungen".** Solche Einträge tragen
  zusätzlich `new_advance_eur` + `advance_from`. Diese Punkte werden in
  den effektiven Abschlagsplan (`ContractService::effectiveAdvance‐
  Schedule()`) gemischt; jede monatliche Abschlagsbildung greift
  automatisch — ohne Sonderlogik in der Saldo-Aggregation.
- **UI.** Neue Sektion „Sonderzahlungen" im Vertragsformular (nur
  Gas/Strom/Fernwärme), mit 5-Arten-Auswahl und kontextabhängig
  eingeblendeten Abschlagsfeldern. Die Saldo-Karte weist
  Rückzahlung/Nachzahlung/Abschlagszahlung getrennt aus; die
  Vertragskarte zeigt die Anzahl.
- **Validierung** (F4-analog): leere Zeilen werden still verworfen,
  halb-gefüllte Datum/Betrag-Zeilen abgelehnt, unbekannte Arten
  abgelehnt, `*_mit` mit nur einem von neuem-Abschlag/Stichtag
  abgelehnt. Beträge werden auf positiv erzwungen (Vorzeichen ergibt
  sich aus der Art).

### Internal

- `Utilities::hasAdvancePaymentContracts()` als Single-Source-of-Truth
  für den F1003-Scope (kumulativ und nicht Wasser → Gas/Strom/
  Fernwärme). Frontend spiegelt dieselbe Logik.
- `ContractService`: `normalizeSpecialPayments()`,
  `effectiveAdvanceSchedule()`, `specialPaymentSummary()`.
- `ConsumptionService` nutzt im Standard-Pfad den effektiven
  Abschlagsplan statt `advance_payments` direkt; Wasser-Pfad
  unverändert (No-op, da Wasser keine Sonderzahlungen hat).
- `contractStatus()` liefert zusätzlich `special_refund_total`,
  `special_surcharge_total`, `special_advance_total`,
  `special_payment_net`, `special_payments_count`.

### Migration

- **Kein Migrationsschritt nötig.** `special_payments` ist additiv und
  defaultet beim Normalisieren auf `[]` (gleiches Muster wie
  `bonuses`). Bestandsverträge ohne das Feld funktionieren unverändert.
  Schema bleibt **1.1.0** (abwärtskompatibel).

---

## [1.4.5] — 2026-05-17 — CI: Node-24-Action-Runtime

### Fixed

- **GitHub-Actions-Deprecation-Warnung behoben.** `actions/checkout`
  und `actions/setup-node` von `@v4` auf `@v5` gehoben. Die `@v4`-Tags
  laufen intern auf Node.js 20, das von GitHub deprecated wurde (ab
  2026-06-02 ist Node 24 Runner-Default, ab 2026-09-16 wird Node 20
  entfernt). `@v5` ist die etablierte Node-24-Baseline. **Kein
  funktionaler Eingriff** — die CI lief auch mit `@v4` grün durch
  (es war eine Warnung, kein Fehler); der Bump entfernt sie und macht
  die Pipeline zukunftssicher.
- Bewusst **nicht** geändert: `node-version: "20"` im Test-Job (das ist
  die Node-Version für die *Testausführung*, nicht die Action-Runtime
  — die Test-Harnesses sind auf Node ≥ 20 ausgelegt) sowie
  `shivammathur/setup-php@v2` (von der Deprecation nicht betroffen,
  in GitHubs Warnung nicht gelistet).

---

## [1.4.4] — 2026-05-17 — Code-Qualität, CI-Pipeline, Audit-Härtung

### Added

- **CI/CD-Pipeline (GitHub Actions).** Neues `.github/workflows/ci.yml`
  mit zwei Jobs:
  - `test` — startet den PHP-Backend-Server mit Demo-Daten, führt
    `frontend-api-shape.test.js` und `browser-render.test.mjs` aus.
  - `lint-php` — prüft die Syntax aller PHP-Dateien parallel mit
    `php -l` (PHP 8.4). Beide Jobs laufen auf `push` und `pull_request`
    gegen `main`.
- **`ET_DATA_DIR`-Umgebungsvariable in `api.php`.** Der Storage-Pfad
  ist jetzt per ENV überschreibbar (Fallback: `./data`). Ermöglicht
  CI-Tests gegen `/tmp/etdata` ohne Änderung an produktivem Code.
- **`DeliveryConsumptionService` (neue Klasse).** Die drei Delivery-
  Berechnungsmethoden (`dailyDeliveryConsumption`, `dailyDeliveryStockDraw`,
  `deliveryMeterStartDate`) wurden aus `ConsumptionService` in eine
  eigenständige Klasse extrahiert. `ConsumptionService` delegiert über
  schlanke Wrapper; das öffentliche API bleibt vollständig kompatibel.
  Der interne Dispatch (`computeForDeliveryMeter`) nutzt einen
  Lazy-Getter, der auch funktioniert, wenn `DeliveryConsumptionService`
  nicht explizit injiziert wird — kein Breaking Change für bestehende
  Aufrufer. `ConsumptionService` schrumpft dadurch um ~350 Zeilen.

### Fixed

- **`JsonStore::path()` Traversal-Schutz (Defense-in-Depth).** Nach dem
  Pfadaufbau wird per `realpath` + Präfix-Check geprüft, dass der
  resultierende Pfad innerhalb von `rootDir` liegt. Bisher war nur der
  Service-Layer-Whitelist-Check in `Utilities::exists()` aktiv; der neue
  Schutz auf Speicherebene ist unabhängig davon und fängt jeden Pfad ab,
  der aus dem Datenverzeichnis ausbricht.
- **`DiagnosticsService` Fallback-Version.** `'1.2.0'` → `'unknown'`.
  Der Fallback tritt nur auf, wenn die `VERSION`-Datei fehlt; eine
  konkrete veraltete Versionsnummer war irreführend.
- **Demo-Daten `schema_version`.** `demo-data/meta.json` wurde auf
  `"schema_version": "1.1.0"` aktualisiert und `demo-data/reminders.json`
  angelegt. Damit startet eine Demo-Instanz ohne unnötige
  Migrations-Durchläufe und der Migrator-Status ist konsistent mit dem
  tatsächlichen Datenstand.

### Changed

- **`tests/backend-shape.test.js` → `tests/frontend-api-shape.test.js`.**
  Datei umbenannt — der neue Name spiegelt die tatsächliche Perspektive
  wider (Frontend-seitige Erwartungen an die API-Shapes, nicht
  Backend-interne Prüfung). Leerer `loadModule`-Stub entfernt (war
  toter, nie aufgerufener Code). `tests/README.md` entsprechend
  aktualisiert.
- **Stale Versions-Kommentare bereinigt.** `utility.js` (trug `v1.0.2`),
  `api.js` (`v1.2.0`) und `api.php` (`v1.2.0`) trugen veraltete
  Versionsnummern im Datei-Header. Kommentare auf neutralen Text ohne
  konkrete Versionsnummer umgestellt — die kanonische Quelle ist
  `VERSION`.

### Internal

- `src/bootstrap.php` initialisiert `DeliveryConsumptionService` explizit
  vor `ConsumptionService` und übergibt es als Abhängigkeit.
- `ConsumptionService`-Konstruktor hat neuen optionalen Parameter
  `?DeliveryConsumptionService $deliveryConsumption = null` (abwärtskompatibel).

---

## [1.4.3] — 2026-05-16 — Sigmoid in der Analyse, Vertragslogik je Energieart, valides Doku-Markdown, korrekter App-Name

### Fixed

- **#1 Sigmoid-Kurve fehlte im Analyse-Korrelationschart.** Der
  HGT-Streudiagramm-Block iterierte nur über vier Modelle (linear,
  polynomial, robust, segmentiert). `sigmoid` ist jetzt ergänzt: in der
  Vorhersagefunktion (spiegelt `RegressionService::sigmoidPredict`
  exakt — numerisch verifiziert, Abweichung < 1e-9), im Kurvenstil, in
  der Modell-Iteration und in der R²-Koeffizienten-Übersicht.
- **#2 Vertrags-Views ergaben für lieferbasierte Arten keinen Sinn.**
  Heizöl/Pellets haben per Logik keine Verträge (die Tankrechnung ist
  die Kostenbasis). Behoben an drei Stellen:
  - `utility.js` blendet die Vertrags- und Saldo-Karte für
    lieferbasierte Arten aus.
  - Die Vertrags-View (`contracts.js`) zeigt für Heizöl/Pellets einen
    erklärenden Hinweis statt eines (sinnlosen) Gas-Vertragsformulars
    und leitet zu den Lieferungen.
  - Der Tarifvergleich (`tariff.js`) schließt lieferbasierte Arten aus
    (Schattenverträge sind dort nicht anwendbar) — zusätzlich zum
    bereits ausgeschlossenen Wasser.
  - Geprüft und bestätigt: **Fernwärme** ist korrekt kumulativ mit
    echten Verträgen (Arbeits- + Grundpreis) — bleibt unverändert.
- **#3 Doku-Markdown wurde teils falsch dargestellt.** Alle
  LaTeX-Formeln (`$…$` / `$$…$$`) wurden durch GitHub-sichere
  Klartext-Codeblöcke ersetzt (rendern überall identisch). Das
  Architektur- und das Analysezyklus-Diagramm wurden mit sauber
  ausgerichtetem Plain-ASCII neu gezeichnet. Alle Codeblöcke erhielten
  eine Sprachangabe; geprüft: balancierte Fences, keine defekten
  internen Links, keine LaTeX-Reste, keine render-kritischen
  Lint-Fehler.
- **#4 Falscher App-Name im Topbar-Titel.** „ENERGIE TRACKING" →
  **„ENERGIETRACKER"** (einzige Fundstelle; die extrahierten Logo-Icons
  sind bereits textfrei).

### Changed

- **Test-Harness browser-realistisch erweitert.** `browser-render`
  löst relative URLs jetzt wie ein Browser gegen die Basis-URL auf und
  stellt einen Chart.js-Stub bereit (zuvor zwei Setup-Lücken, die
  Render-Checks blockierten). Neue Regressionstests für #1 (Sigmoid in
  der Analyse) und #2 (Liefer-Arten ohne Verträge / kumulative Arten
  mit Verträgen). Stand: **Backend-Shape 9/9, Browser-Render 28/28**.

### Verifiziert (numerische Logik)

- Eigenständige Referenz-Nachrechnung von 16 Kern-Formeln gegen den
  realen Code: HGT, lineare Tagesinterpolation, R², Regressions-
  steigung/-achsenabschnitt, Sigmoid (fit↔predict konsistent),
  Prognose-Blend (`w = min(R², blend_max)`).
- End-to-End: `total_eur`-Vorrang isoliert exakt (1500 €/2000 L → genau
  7,5000 ct/kWh, Energiebilanz aufs kWh genau); Saldo-Formel
  (`current_balance = actual_cost − advance_paid`) und Kostenzerlegung
  (`Arbeit + Grund − Bonus`) über alle Demo-Verträge mit 0,00
  Abweichung; Tank-Bestandskurve nie negativ / nie über Kapazität.

### Migration

- **Kein Schema-Change** (Schema bleibt 1.1.0). Reine UI-/Anzeige- und
  Doku-Korrekturen; keine Daten- oder API-Änderung.

---

## [1.4.2] — 2026-05-16 — Export aller Energiearten, Datumsformat, PDF-Kennzahlen, neues Logo, Doku-Kompendium

### Added

- **CSV-Lieferungs-Export** für lieferbasierte Arten:
  `GET /api/export/{utility}/deliveries.csv` (Heizöl/Pellets) mit
  korrekter Einheit (L bzw. kg) im Spaltenkopf.
- **Neues App-Icon** (Haus mit Farbring) aus dem gelieferten Logo
  extrahiert — Tag-/Nacht-Variante, als Favicon, Apple-Touch-Icon und
  themenabhängiges Topbar-Logo eingebunden (`public/img/`).
- **Doku-Kompendium** unter `docs/` — getrennt technisch
  (`docs/technical/`, 6 Kapitel), fachlich (`docs/functional/`, je
  Energieart + Szenarien + Glossar) und UI (`docs/ui/` mit Mockups
  aller 11 Views). Wird ab dieser Version bei jedem Release gepflegt.

### Fixed

- **#2 Export war nicht für alle Energiearten verfügbar.** Die
  Export-UI in den Einstellungen war auf gas/strom/wasser hartkodiert.
  Sie baut die Kacheln jetzt dynamisch aus den aktiven Verbrauchsarten;
  Fernwärme erhält Monats-/Ablesungs-Export, Heizöl/Pellets den neuen
  Lieferungs-Export.
- **#3 PDF-Diagramm ohne Achsen/Beschriftung.** Das achsenlose
  Mini-Liniendiagramm im Jahresbericht wurde entfernt und durch eine
  Kennzahlen-Leiste (Jahresverbrauch, Ø/Monat, Gesamtkosten,
  stärkster/schwächster Monat) plus die bestehende Monatstabelle
  ersetzt.
- **#4 Abrechnungszyklus im falschen Datumsformat.** Der Stichtag wurde
  als `MM-TT` angezeigt/eingegeben. Die UI nutzt jetzt das deutsche
  Format `TT-MM`; die Speicherung bleibt kanonisch `MM-TT`, damit das
  Backend valide Datümer baut (Konvertierung nur an der UI-Grenze,
  inkl. Validierung/Februar-Klemmung).

### Changed

- **#5/#6 Heizöl/Pellets-Kosten — Gesamtbetrag hat Vorrang.** Ist auf
  einer Tankrechnung der Gesamtbetrag (`total_eur`) erfasst, wird
  dieser als Kostenbasis genutzt (enthält Liefergebühr/Rabatt); der
  effektive Stückpreis wird daraus abgeleitet. Nur ohne Gesamtbetrag
  wird wie bisher `unit_price_cents` × Menge gerechnet. Bestätigt:
  Heizöl/Pellets haben bewusst **keine** Vertrags-Entität — die
  Tankrechnung selbst ist die Kostenbasis.
- **Doku ersetzt.** Die alten Einzeldateien `docs/API.md`,
  `docs/ARCHITECTURE.md` und `docs/screenshots/` sind in das
  strukturierte Kompendium übergegangen. `docs/MIGRATION-FROM-V090.md`
  bleibt erhalten und wird aus dem Kompendium verlinkt.

### Migration

- **Kein Schema-Change** (Schema bleibt 1.1.0). Neue Exporte und der
  neue Lieferungs-Endpoint sind rein additiv. Bestehende
  `billing_cycle_anchor_*`-Werte bleiben gültig (kanonische Speicherung
  unverändert `MM-TT`; geändert wurde nur die Anzeige).

---

## [1.4.1] — 2026-05-16 — Bugfix: Sigmoid-Modell in der Prognose wählbar

### Fixed

- **Sigmoid-Regressionsmodell war in der Prognose nicht auswählbar.**
  Der Modell-Selektor in der Forecast-Ansicht
  (`public/js/views/forecast.js`) listete nur vier der fünf Modelle —
  `sigmoid` fehlte, obwohl es in den Einstellungen als Standardmodell
  wählbar war und das Backend (`ForecastService` →
  `RegressionService::fit`) es längst unterstützte. Reine Frontend-
  Lücke; Option ergänzt. Der Browser-Render-Test prüft jetzt, dass
  alle fünf Modelle (linear, polynomial, robust, segmented, sigmoid)
  in der Prognose wählbar sind.

### Migration

- Keine Schema-, Datenmodell- oder API-Änderung. Reiner UI-Bugfix.

## [1.4.0] — 2026-05-16 — Tank-Bestandsmodell & Effizienz pro Heizquelle

Korrektur zweier Modell-/Darstellungsschwächen, die beim Anlegen der
Demo-Daten für die neuen Energieträger sichtbar wurden, plus ein
kritischer Startup-Bugfix.

### Fixed

- **App startete nicht (kritisch).** `public/js/lib/sidebar.js`
  importierte `./state.js` / `./api.js` statt `../state.js` /
  `../api.js`. Da `sidebar.js` von `app.js` geladen wird, brach dieser
  404 den gesamten ES-Modulgraphen — die Oberfläche blieb bei „Lade…"
  stehen. Pfade korrigiert; neuer Modulgraph-Regressionstest
  (`tests/browser-render.test.mjs`) crawlt `app.js` samt aller
  transitiven Importe über HTTP und fängt solche Fehler künftig.
- **Tank-Bestandskurve zeigte konstruktionsbedingt immer ~0 %.** Das
  alte Modell verteilte die *gesamte* gelieferte Energie HGT-gewichtet
  über die Laufzeit und erzwang damit Endbestand ≈ 0 — unabhängig von
  den Liefermengen. Zusätzlich mischte `stockHistory()` Liter mit kWh
  (latenter Einheitenfehler, von der 0-Normierung maskiert). Neu:
  `ConsumptionService::dailyDeliveryStockDraw()` berechnet den Abzug in
  Mengeneinheiten aus einer **aus den geschlossenen Lieferintervallen
  kalibrierten kWh/HGT-Rate**. Die Bestandskurve ist jetzt ein
  realistischer Sägezahn ohne Zwang auf 0. Die Kosten-/Effizienz-
  Berechnung (`dailyDeliveryConsumption()`, Energiebilanz) bleibt
  unverändert — sie ist für die Verbrauchs-/Kostensicht korrekt.

### Changed

- **Effizienz-Benchmark jetzt pro Heizquelle.** Statt alle
  Heizenergie-Arten zu summieren (was bei mehreren aktiven Heizquellen
  eine unsinnige Klasse ergab), weist `/api/benchmarks/efficiency` nun
  `per_source` (Klasse je Quelle), `primary` (größte Quelle) und
  `combined` (Summe, nur für bewusst kombinierten Heizbetrieb) aus.
  Die Top-Level-Felder `class`/`kwh_per_m2`/`total_kwh` bleiben als
  rückwärtskompatible Aliase erhalten, zeigen aber nun die **primäre
  Heizquelle** statt der Summe. Dashboard-Karte und PDF-Bericht zeigen
  bei mehreren Quellen eine Aufschlüsselung; die Empfehlungsregel R7
  bewertet jede Quelle einzeln.
- **Demo-Daten vollständig.** Demo-Datensätze für Fernwärme, Heizöl und
  Pellets ergänzt (zuvor nur Gas/Strom/Wasser), inkl. realistischer
  Tankgrößen und Lieferkadenz, sodass jede Verbrauchsart ab Start
  bedienbar ist.

### Migration

- Keine Schema- oder Datenmodell-Änderung; Schema bleibt **1.1.0**.
  Reine Berechnungs-/Darstellungs- und Bugfix-Änderungen. API-Antwort
  von `/api/benchmarks/efficiency` ist additiv erweitert; bestehende
  Felder bleiben kompatibel.

---

## [1.3.0] — 2026-05-16 — Lieferbasierte Energieträger, Effizienz, Insights

Das bislang umfangreichste Release. Drei neue Verbrauchsarten, ein
zweites Datenmodell (lieferbasiert statt kumulativ), Wetterbereinigung,
Effizienzklassen, eine Empfehlungs-Engine, Termin-/Wartungsverwaltung,
Tarifvergleich mit Schattenverträgen und ein PDF-Jahresbericht.

**Schema-Migration 1.0.3 → 1.1.0** — automatisch und idempotent beim
ersten Start. Bestehende Gas-/Strom-/Wasser-Daten bleiben unverändert;
neue Verbrauchsarten und `data/reminders.json` werden angelegt.

### Added

- **Drei neue Verbrauchsarten.** Fernwärme (kumulativ, kWh,
  HGT-relevant), Heizöl und Pellets (beide **lieferbasiert** —
  Brennstofflieferungen statt Zählerständen). Heizöl rechnet in Litern,
  Pellets in kg; Energiegehalt je Einheit ist konfigurierbar
  (`heizoel_kwh_per_l`, `pellets_kwh_per_kg`).
- **Lieferbasiertes Datenmodell.** Für Heizöl/Pellets werden Lieferungen
  erfasst (`{date, quantity, unit_price_cents, total_eur, supplier,
  note, is_planned}`). Der Monatsverbrauch wird aus
  Anfangsbestand + Lieferungen energetisch bilanziert und über einen
  konfigurierbaren Sockelanteil (flach) plus HGT-Gewichtung (Rest)
  auf die Monate verteilt. Tank-Bestandskurve über die Zeit.
- **Wetterbereinigung.** Monatstabelle HGT-relevanter Arten erhält
  `expected_hgt` (Regressionserwartung), `weather_adjusted`
  (auf das langjährige Kalendermonats-HGT normierter Verbrauch nach
  VDI-3807-Logik) und `delta_pct`. Schwachlastmonate werden korrekt
  ausgeblendet.
- **Effizienzklasse.** Heizenergiebedarf in kWh/m²·a über alle
  Heizenergie-Arten, eingestuft in A+…H gegen konfigurierbare
  Bandgrenzen (`/api/benchmarks/efficiency`). Wohnfläche, Baujahr und
  Gebäudetyp sind in den Einstellungen pflegbar.
- **Empfehlungs-Engine.** Sieben rein statistische Regelfamilien aus
  den Eigendaten (wetterbereinigter Mehrverbrauch, schleichender Trend,
  hoher Sommerverbrauch, Anomalie, Tank-Niveau, Vertragsende,
  Effizienzklasse) mit Schweregrad und stabiler ID; einzeln
  ausblendbar (`/api/recommendations`).
- **Termin- & Wartungsverwaltung.** Wiederkehrende Termine
  (Heizungswartung, Schornsteinfeger, Zähler-Eichfristen u. a.) mit
  Fälligkeitsstatus und Recurrence-Fortschreibung beim Erledigen
  (`/api/reminders`).
- **Tarifvergleich mit Schattenverträgen.** Hypothetische Tarife
  (`is_shadow`) lassen sich auf die tatsächlichen historischen
  Verbräuche rechnen und echten Verträgen gegenüberstellen, ohne Saldo
  oder Prognose zu beeinflussen
  (`/api/utility/{u}/meters/{id}/tariff-comparison`).
- **PDF-Jahresbericht.** Mehrseitiger A4-Bericht (Deckblatt,
  Übersicht/Effizienz, je Verbrauchsart Tabelle + Verlaufsdiagramm,
  Empfehlungen) als Datei-Download — erzeugt von einem eigenen,
  abhängigkeitsfreien PDF-Writer (`/api/reports/yearly.pdf`).
- **Neue Regressionsmodelle.** `sigmoid` (Heizsignatur nach
  TU-München/BDEW-Form, robust gefittet) sowie `segmented` mit
  **datenbasiertem Knickpunkt** (`segmented_split_mode = auto`).
- **Aktivierbare Verbrauchsarten.** `active_utilities` steuert, welche
  Arten in Sidebar, Dashboard und Bericht erscheinen — inaktive Daten
  bleiben erhalten. Sidebar wird dynamisch daraus aufgebaut.
- **Dashboard-Insight-Karten.** Effizienzklasse, Tank-Bestände,
  Top-Empfehlungen und anstehende Termine auf einen Blick.

### Changed

- **Einstellungen erweitert** von 28 auf **50 Schlüssel** plus die
  `active_utilities`-Auswahl: Gebäude/Effizienz, Energieträger-
  Energiegehalte, Tank-Warnschwelle, Termin- und Empfehlungs-Schwellen,
  Abrechnungs-Stichtage der neuen Arten, Segment-Knickpunktmodus,
  `sigmoid` im Prognosemodell-Picker, PDF-Download.
- **Sidebar** ist nicht mehr statisch in `index.php` verdrahtet, sondern
  wird zur Laufzeit aus aktiven Verbrauchsarten und neuen Views
  (Tarifvergleich, Empfehlungen, Termine) erzeugt; Badges für offene
  Empfehlungen und fällige Termine.

### Migration

- Schema-Version steigt auf **1.1.0**. Der Migrator erkennt 1.0.3 und
  ergänzt fehlende Verzeichnisse/Dateien idempotent — kein manueller
  Schritt nötig. Ein Sicherheits-Snapshot wird wie üblich vor dem
  ersten Schreiben angelegt. Ein Downgrade auf 1.0.x wird nicht
  unterstützt (die neuen Verbrauchsarten würden ignoriert).

### Hinweise

- Der PDF-Writer nutzt bewusst **keine externe Bibliothek** (kein
  composer, mPDF, gd oder mbstring) — konsistent mit der
  abhängigkeitsfreien, flat-file-Architektur der App.
- Die Tank-Bestandskurve ist eine Modellschätzung (Anfangsbestand +
  Lieferungen − HGT-gewichteter Verbrauch), keine Tankpeilung; bei
  langen Lieferintervallen kann der modellierte Bestand 0 erreichen.
- Tarifvergleich ist für Wasser (Drei-Komponenten-Tarif) bewusst nicht
  enthalten.

---

## [1.2.0] — 2026-05-15 — Theme-Toggle + Diagnose-Bugfix

Tag/Nacht-Umschaltung für die gesamte UI plus eine kosmetische
Aufräumung der System-Diagnose. Keine Backend- oder Datenmodell-
Änderungen — Schema bleibt unverändert bei **1.0.3**.

### Added

- **Tag/Nacht-Umschaltung.** Ein Toggle-Knopf rechts in der Topbar
  schaltet zwischen Dunkel- und Hellmodus. Die Wahl wird in
  `localStorage["et-theme"]` persistiert; auf den ersten Besuch ohne
  gespeicherte Wahl wird `prefers-color-scheme` respektiert. Ein
  Anti-Flash-Inline-Skript in `index.php` setzt das Theme bereits vor
  dem CSS-Laden, damit es keinen Aufblitz-Effekt gibt. Solange der User
  noch nicht selbst geklickt hat, folgt die App OS-Theme-Änderungen
  live (z.B. macOS schaltet abends auf dunkel). Implementierung via
  `[data-theme="light|dark"]`-Attribut auf `<html>` plus CSS-Variablen
  in `tokens.css` — keine Style-Duplikation.

### Fixed

- **[#1] System-Diagnose-Optik.** In v1.0.4 → v1.1.0 sah die System-
  Diagnose (unter Einstellungen) hässlich aus, vor allem die Zeilen
  `utilities`, `temperatures` und `settings_known_keys` waren rohe
  JSON-Dumps und liefen seitlich aus dem Layout. Neu:
  - Header-Felder (App-Version, PHP, Datenverzeichnis usw.) in einem
    sauberen Definition-Grid.
  - `utilities` als kompakte Tabelle mit Spalten Zähler / Ablesungen /
    Verträge / Letzte Ablesung.
  - `temperatures` als „N Tageswerte gespeichert"-Klartext.
  - `settings_known_keys` als gewickelte Mono-Chips.
  - Boolean-Felder (`data_dir_writable`, `curl_available`,
    `migration_needed`) als farbige Badges.

### Notes

- Mehrere bislang hardcodierte `rgba(…)`-Farbwerte in `app.css` und
  `components.css` wurden durch `var(--token)` bzw. `color-mix(in srgb,
  var(--token) NN%, transparent)` ersetzt, damit das Light-Theme korrekt
  durchschlägt. Funktional unverändert für das Dark-Theme.
- `components/chart.js` liest Theme-Farben jetzt live aus CSS-Variablen
  (per Proxy). Beim Theme-Wechsel werden `Chart.defaults` neu gesetzt;
  bereits gerenderte Charts ziehen die neuen Farben aber erst beim
  nächsten Re-Render an (eine Navigation in der App genügt).
- Keine neuen Settings-Keys, keine Datenmodell-Änderung. Schema-Version
  unverändert `1.0.3`.

[1.2.0]: https://github.com/Bingerminger/energietracker/releases/tag/v1.2.0

---

Erstes MINOR-Release nach der v1.0.x-Bugfix-Serie. Sieben neue Funktionen
und ein Datenmodell-Fix — alle additiv und abwärtskompatibel. **Das
Speicherschema bleibt unverändert bei 1.0.3**; die neuen Einstellungen
werden über die Defaults gemerged, eine `settings.json` aus einer älteren
Version funktioniert ohne Migrationsschritt weiter.

### Added

- **[F-02] Vertragsbasierte Kostenprognose.** Die Prognose rechnete bisher
  mit dem letzten bekannten Arbeitspreis. Jetzt löst der `ForecastService`
  pro Prognosemonat den dann aktiven Vertrag auf und verwendet den **für
  diesen Monat gültigen** Arbeits- und Grundpreis aus der Preishistorie —
  ein im Vertrag für die Zukunft gepflegter Preiswechsel schlägt damit
  korrekt in `cost_estimated` durch. Die Monatsdetail-Tabelle hat zwei
  neue Spalten: *projizierter Abschlag* und *laufender Saldo* (kumuliert
  Kosten − Abschlag). Künftige Boni werden nicht fortgeschrieben — nur im
  Vertrag mit Gutschriftdatum gepflegte Boni fließen ein.
- **[F-03] Abrechnungszyklus je Verbrauchsart.** Drei neue Settings-Keys
  `billing_cycle_anchor_gas|strom|wasser` (Format `MM-TT`, Default
  `01-01`). Der Saldo offener Verträge (`end = null`) wird nun bis zum
  nächsten Abrechnungsstichtag projiziert statt bis „heute + 12 Monate".
  Verträge mit gepflegtem Ende verwenden weiterhin dieses Ende.
- **[F-04] Jahresvergleich mit Monatsdeltas.** Die Korrelations-Ansicht
  bekommt ein eigenes Widget mit der Monat-für-Monat-Differenz der beiden
  jüngsten Jahre mit Daten — absolut und prozentual, inklusive
  Summenzeile über die gemeinsamen Monate. Das bestehende
  „Jahresvergleich"-Liniendiagramm bleibt unverändert daneben bestehen.
- **[F-05] Erinnerung an Vertragsende.** Die `contract-status`-Antwort
  enthält pro Vertrag `days_until_end`, `should_remind` und `remind_stage`
  (0–3). Drei Schwellen sind als Settings-Keys `contract_remind_days_1|2|3`
  konfigurierbar (Default 90 / 30 / 1 Tage). Die Korrelations-Ansicht
  zeigt fällige Verträge als gestuften Hinweis-Banner.
- **[F-06] CSV-Import von Ablesungen.** Neuer zähler-gebundener Endpoint
  `POST /api/utility/{utility}/meters/{id}/readings/import-csv` (Body:
  CSV als `text/plain`). Bereits vorhandene Ablesungen am selben Datum
  werden **überschrieben und im Ergebnis gemeldet** (`imported`,
  `overwritten`, `skipped`, `errors`). Akzeptiert `;`/`,` als Trenner,
  `TT.MM.JJJJ` oder ISO-Datum, deutsches Dezimalkomma. Die Import-Logik
  steckt im quell-agnostischen `ReadingImportService` — eine künftige
  Smart-Meter-Anbindung (siehe Roadmap) kann denselben Kern ohne
  CSV-Parsing wiederverwenden. UI: „CSV-Import"-Knopf je Zähler in der
  Zählerverwaltung.
- **[F-07] CSV-Export.** Drei neue Endpoints liefern tabellarische
  Exporte als Datei-Download: `GET /api/export/{utility}/monthly.csv`
  (Monatsaggregate), `GET /api/export/{utility}/readings.csv`
  (Rohablesungen), `GET /api/export/temperatures.csv` (Temperaturreihe).
  Semikolon-getrennt, UTF-8 mit BOM, deutsches Dezimalkomma — direkt in
  Excel/LibreOffice/Google Sheets nutzbar. UI: Export-Kacheln in den
  Einstellungen. Ergänzt das vollständige JSON-Backup, ersetzt es nicht.
- **[F-10] Wasser-Spar-Index.** Die Korrelations-Ansicht zeigt für Wasser
  einen Index `(Liter/Person/Tag) / Referenz × 100` über die jüngsten bis
  zu 12 Monate, mit Einordnung auf einem Band. Die Bandgrenzen sind als
  Settings-Keys `wasser_sparindex_gut` / `wasser_sparindex_warnung`
  konfigurierbar (Default 100 / 150).
- Einstellungs-Ansicht überarbeitet: gruppierte Settings-Karten in einem
  responsiven Raster, Feld-Erklärungen, Einheitenkennzeichnung. Das
  Settings-Inventar wächst von 20 auf 28 Schlüssel.

### Fixed

- **[#2 — Datenmodell] Schmutzwasser-Basis `separater_zaehler` war ohne
  Wirkung.** Im Wasser-Vertragsmodell (v1.0.3) konnte für die
  Schmutzwasser-Komponente die Basis `separater_zaehler` gewählt werden —
  die Verbrauchsberechnung nutzte aber in jedem Fall das Trinkwasser-m³.
  Jetzt löst der `ConsumptionService` die Basis `separater_zaehler` über
  das Feld `separater_zaehler_meter_id` auf und rechnet mit dem
  monatlichen m³ des referenzierten Zählers. Eine Rekursionssperre
  verhindert Endlosschleifen bei (fehlerhaft) gegenseitig
  referenzierenden Zählern. Kein Schema-Eingriff — das Feld existierte
  bereits, wurde nur nicht ausgewertet.

### Notes

- Schema-Version unverändert **1.0.3**. Keine Migration nötig: fehlende
  Settings-Keys werden beim Lesen aus den Defaults ergänzt.
- Bekannte Einschränkung F-02: bei Wasser mit Schmutzwasser-Basis
  `separater_zaehler` nutzt die *Vorausschau* das Trinkwasser-Volumen als
  Schmutzwasser-Basis (der separate Zähler wird nicht selbst prognostiziert).
  Die *historische* Auswertung rechnet das separate Volumen korrekt.

[1.1.0]: https://github.com/Bingerminger/energietracker/releases/tag/v1.1.0

---

Drei via GitHub gemeldete Bugs in der Vertragsverwaltung und in der
Korrelations-Ansicht.

### Fixed

- **[#1] Vertrags-Button irreführend benannt.** Auf den Utility-Seiten
  (Gas/Strom/Wasser) zeigte der Action-Button in der „Verträge &
  Abschläge"-Karte den Text *„+ Neuer Vertrag"* — er führte aber zur
  Vertragsverwaltungs-Seite, nicht zum Vertrag-Anlegen-Dialog. Neu:
  *„⚙️ Verträge verwalten"* mit passendem Icon. Das eigentliche
  Anlegen ist weiterhin in der Vertragsverwaltung selbst per
  „+ Neuer Vertrag"-Button erreichbar.

- **[#2] Speichern/Abbrechen-Buttons im Vertrag-Edit-Modal funktionierten
  nicht bei manchen Verträgen.** Wenn beim Aufbau des Modals ein
  Wiring-Schritt (Boni-Sektion oder Zeilen-Buttons einer Stichtag-
  Gruppe) eine Exception warf — etwa weil ein migriertes v0.9.0-Format
  unerwartete Strukturen mitbrachte — wurden die Fußleisten-Buttons nie
  verbunden, weil sie nach den anderen Handlern gebunden wurden.
  Fixes:
  - Cancel/Save werden jetzt **als allererstes** gebunden, bevor
    irgendein anderer Sub-Handler läuft. Selbst wenn ein nachfolgender
    Schritt fehlschlägt, bleibt das Modal benutzbar.
  - Alle DOM-Lookups in `bindRowHandlers`, `bindBonusHandlers`,
    `bindBonusRow` defensiv mit Optional-Chaining (`?.`). Fehlt ein
    Element, gibt's eine `console.warn`, aber kein TypeError mehr.
  - Die globale ID `#bonus-section` wurde durch `[data-section="bonus"]`
    ersetzt, damit gestapelte Modale nicht über IDs kollidieren können.

- **[#3] Anomalien-Tabelle in der Korrelations-Ansicht zeigte leere
  Werte.** Feldnamen-Mismatch zwischen Backend und Frontend:
  `AnomalyService` liefert `value` / `z_score` / `deviation` / `percent`
  / `kind` / `hdd` / `avg_temp` — das Frontend las `a.actual` und `a.z`
  (existieren nicht), wodurch *Verbrauch* und *Abweichung (σ)* immer
  NaN bzw. leer waren. Das schuf den Eindruck, dass die Anomalien nicht
  zu den eigentlichen Zählerdaten passten.
  Die Anomalien-Tabelle wurde dabei gleich angereichert: Absolute
  Abweichung, Prozent-Abweichung, σ-Wert, plus HGT und ø-Temperatur bei
  HGT-relevanten Utilities. Empty-State-Text erklärt jetzt, gegen welches
  Modell die Schwelle gerechnet wird.

### Notes

- Das geänderte Anomalien-Markup ist nicht-breaking; alle Backend-Felder
  waren bereits vorhanden, nur das Frontend hat sie schlicht nicht
  gelesen.
- Schema-Version (`data/meta.json`) bleibt auf `1.0.3` — keine
  Datenmodell-Änderung in v1.0.4.

[1.0.4]: https://github.com/Bingerminger/energietracker/releases/tag/v1.0.4

---

## [1.0.3] — 2026-05-11 — Wasser-Vertragsmodell

Fachlicher Bugfix am Wassermodul. In v1.0.2 wurden Wasserverträge mit
demselben Schema wie Gas und Strom modelliert (ein `working_prices`-Array
mit `ct_per_kwh`), was bei Wasser strukturell falsch ist: eine deutsche
Wasserrechnung enthält drei separate Positionen — Trinkwasser, Schmutzwasser
und Niederschlagswasser — mit jeweils eigener Berechnungslogik.

### Changed — Wasser-Vertragsmodell (Schema 1.0.3)

Wasserverträge haben jetzt drei Komponenten-Blöcke. Gas- und Strom-
verträge bleiben strukturell unverändert.

```json
{
  "id": "c_wasser_...",
  "meter_id": "m_wasser_haupt",
  "provider": "Kommunale Wasserwerke Leipzig",
  "tariff_name": "Trink-, Schmutz- und Niederschlagswasser 2025",
  "start": "2025-01-01",
  "end":   "2026-12-31",

  "trinkwasser": {
    "working_prices": [{"from": "2025-01-01", "ct_per_m3": 255.0}],
    "base_prices":    [{"from": "2025-01-01", "eur_per_month": 8.50}]
  },

  "schmutzwasser": {
    "basis": "trinkwasser",
    "separater_zaehler_meter_id": null,
    "working_prices": [{"from": "2025-01-01", "ct_per_m3": 305.0}]
  },

  "niederschlagswasser": {
    "rates": [
      {"from": "2025-01-01", "eur_per_m2_year": 1.50, "versiegelte_flaeche_m2": 120}
    ]
  },

  "advance_payments": [{"from": "2025-01-01", "amount_eur": 72.00}],
  "bonuses": []
}
```

**Berechnungen pro Monat:**

- *Trinkwasser*: `m³ × ct_per_m3 / 100 + eur_per_month`
- *Schmutzwasser*: `m³ × ct_per_m3 / 100`. `m³` ist standardmäßig der
  Trinkwasser-Verbrauch (Basis `trinkwasser`, Standard in 95% der DE-Haushalte).
  Bei Basis `separater_zaehler` wird in v1.0.3 vorerst der gleiche Trinkwasser-
  Wert verwendet — eine echte Auswertung des separaten Zählers folgt in
  einer späteren Version.
- *Niederschlagswasser*: `(versiegelte_flaeche_m2 × eur_per_m2_year) / 12`.
  Stichtag-Historie für Tarif **und** Fläche, falls sich beides ändert.

### Added — Auto-Migration

Beim ersten Start auf v1.0.3 prüft `Storage\Migrator::needsWaterContractsUpgrade()`
ob noch Wasser-Verträge in der alten v1.0.2-Form (`working_prices` + `base_prices` direkt
am Vertrag) vorliegen. Falls ja:

- Alte `working_prices` wandern nach `trinkwasser.working_prices`, wobei das
  Feld `ct_per_kwh` (das bei Wasser semantisch schon ct/m³ war) zu `ct_per_m3`
  umbenannt wird.
- Alte `base_prices` wandern nach `trinkwasser.base_prices`.
- `schmutzwasser` und `niederschlagswasser` werden mit leeren Arrays
  initialisiert. Eine Notiz im `notes`-Feld weist die User darauf hin,
  beide Komponenten manuell nachzupflegen, da die alten Daten sie
  nicht enthalten haben.
- `advance_payments` und `bonuses` bleiben unverändert.

Schema-Marker in `data/meta.json` springt von `1.0.0` auf `1.0.3`.

### Added — UI

- **Wasser-Saldo-Karte** zeigt unterhalb der 4 Hauptspalten eine
  Komponenten-Zeile mit drei Kacheln (Trinkwasser, Schmutzwasser,
  Niederschlagswasser), jeweils mit aktuellem Tarif, kumuliertem
  Verbrauchsanteil und Grundpreis-Aufschlüsselung.
- **Wasser-Vertragsdialog** (`openWaterContractModal`) mit drei
  ein-/ausklappbaren Komponenten-Sektionen plus Abschläge und Boni.
  Schmutzwasser-Basis ist umschaltbar (Trinkwasser-Verbrauch /
  separater Zähler).
- **Vertragstabelle** für Wasser zeigt die Anzahl der Stichtage pro
  Komponente statt der Standard-Spalten.

### Backend-Änderungen

- `ContractService::normalizeWater()` — strikte F4-Validierung der
  drei Komponenten-Blöcke. Halb-ausgefüllte Niederschlagswasser-Zeilen
  (z.B. Fläche fehlt, Tarif vorhanden) werden mit HTTP 400 abgelehnt.
- `ConsumptionService::applyWaterContracts()` — neue Pro-Monat-Berechnung
  mit drei Komponenten und Aufschlüsselung in `monthly[].trinkwasser`,
  `.schmutzwasser`, `.niederschlagswasser`.
- `ConsumptionService::contractStatus()` für Wasser ergänzt um
  `components.{trinkwasser, schmutzwasser, niederschlagswasser}` mit
  Pro-Komponenten-Summen und aktuellen Tarifwerten.

### Migration

Update von v1.0.2 → v1.0.3 ist beim ersten App-Start automatisch.
Bestehende Backups (Format `backup_version: "3.0"`) bleiben kompatibel,
weil sie unter `utilities.wasser.contracts` die alte Struktur
enthielten — beim Import wird sie wie laufende v1.0.2-Daten erkannt und
in die neue Struktur überführt.

[1.0.3]: https://github.com/Bingerminger/energietracker/releases/tag/v1.0.3

---

## [1.0.2] — 2026-05-11 — Initial public release

Erste öffentliche Version des Energietrackers. Selbst-gehostete Web-App
zum Erfassen und Analysieren des privaten Energie- und Wasserverbrauchs.
Single-File-PHP-Backend, Vanilla-JS-SPA-Frontend, flat-file JSON-Persistenz.

Eine private Vorgängerversion existierte unter dem Namen *Energietracker
v0.9.0* (Backup-Format `version: "2.1"`). Backups aus dieser Version
können mit dem eingebauten Migrator importiert werden — siehe
[`docs/anleitungen/migration-v090.md` in v3.3.0](https://github.com/Bingerminger/energietracker/tree/v3.3.0/docs/anleitungen/migration-v090.md) (entfallen mit v3.4.0). Außerhalb
dieses Migrationspfads ist v0.9.0 für die öffentliche Codebase irrelevant.

### Funktionen

- **Drei Verbrauchsarten parallel**: Gas, Strom, Wasser. Pro Utility
  eigene Zähler, Verträge, Tarifhistorie und Berechnungslogik.
- **Mehrere Zähler pro Utility**, jeder mit unabhängiger Vertragsserie
  (z.B. Hauptzähler + Gartenwasser-Zwischenzähler).
- **Zählertausch** als erstklassiges Datenmodell: ein Zähler bündelt
  beliebig viele Geräte (Devices) mit Seriennummer, Einbaudatum,
  Anfangs-/Endzähler, Begründung. Verbrauch wird über Tausch-Grenzen
  hinweg korrekt überbrückt.
- **Vertragshistorie** mit stichtag-genauen Arbeits- und Grundpreisen,
  monatlichen Abschlägen und Boni. Mehrere Stichtage pro Vertrag werden
  als forward-fill auf die Monatszeilen angewandt.
- **Saldo-Berechnung pro Vertrag**: aktueller Stand (Kosten −
  Abschläge) und erwarteter End-Saldo (extrapoliert über die
  verbleibenden Monate). Verdict: Erstattung, Nachzahlung, Ausgeglichen.
- **Heizgradtage** (HGT) je Monat gegen die Basistemperatur, mit
  Open-Meteo-Sync und CSV-Import für historische Tagestemperaturen
  (Format `DD.MM.YYYY"avg"min"max`, double-quote-getrennt).
- **Vier Regressionsmodelle** für HGT vs. Verbrauch: linear,
  polynomial Grad 2, robust (Huber), segmentiert
  (Heiz-/Sommerlast bei HGT = 50 als Default-Schwelle).
- **12-Monats-Forecast** als R²-gewichtete Mischung aus Regressions-
  modell und Saisonprofil.
- **Anomalie-Erkennung**: Monate mit > 2σ Abweichung vom
  Modell-Erwartungswert.
- **Backup & Restore** über die UI (Format `backup_version: "3.0"`),
  inklusive automatischer Sicherheits-Snapshots im Datenverzeichnis.
- **Migration aus v0.9.0**: ein altes Backup-Format (`version: "2.1"`)
  kann zweistufig importiert werden — erst Preview mit Übersicht, dann
  *Ersetzen* oder *Zusammenführen* (Konflikt-Resolution per ID).

### Technische Architektur

- **Backend (PHP ≥ 8.4)**: 13 Services + 11 Controllers, organisiert
  in einem kleinen App-Container (`src/bootstrap.php`). Speicher-Layer
  via `JsonStore` mit `LOCK_EX`-Schreibverbindung. Routing über einen
  kompakten Hand-rolled Router (`src/Http/Router.php`).
- **Frontend (Vanilla JS, ES Modules)**: 8 Views + 3 Komponenten + 1
  Hash-Router, 1 API-Fetch-Wrapper, 1 Lightweight-State-Cache. Kein
  Build-Step, keine Node-Toolchain nötig zur Auslieferung.
- **Daten**: flache JSON-Dateien unter `data/`. Schema-Version
  in `data/meta.json`. Atomic-write-Pattern überall.
- **Visualisierung**: Chart.js 4 per CDN-Import in `index.php`.
- **Typografie**: DM Mono (Zahlen, Datumsangaben) und DM Sans
  (Prosa) per Google Fonts.

### Datenmodell (siehe README → Datenmodell für Details)

- **Reading**: `{id, meter_id, device_id, date, counter, price_cents?,
  note, is_estimated, is_future}`
- **Meter**: `{id, name, icon, created_at, active, notes, devices: [...]}`
- **Device**: `{id, serial, installed_on, initial_counter, removed_on,
  final_counter, reason}`
- **Contract**: `{id, meter_id, provider, tariff_name, start, end, notes,
  working_prices: [{from, ct_per_kwh}], base_prices, advance_payments, bonuses}`

### Settings-Inventar (20 Schlüssel)

```
gas_conversion_factor (kWh/m³)     hdd_base_temp (°C)
co2_gas (g/kWh)                    co2_strom (g/kWh)
co2_wasser (g/m³)                  min_days_period
min_hdd_regression                 blend_max
forecast_months                    min_temp_days_forecast
forecast_model                     dashboard_months
alert_days_since_reading           anomaly_threshold
location_name                      latitude
longitude                          weather_auto_fill
wasser_personen_anzahl             wasser_personen_referenz
```

### Bekannte Einschränkungen

- HGT-Anwendung nur für Gas und Strom relevant; bei Wasser fällt der
  Forecast auf 100 % Saisonprofil zurück.
- Open-Meteo-Sync benötigt `curl` als PHP-Extension.
- Keine Mehrbenutzer- oder Auth-Schicht — Single-Tenant per Design.

[1.0.2]: https://github.com/Bingerminger/energietracker/releases/tag/v1.0.2

---

## Roadmap

Nicht terminiert — Reihenfolge und Umfang können sich ändern.

### Smart-Meter-Anbindung (Aufbau auf F-06)

F-06 hat den Ablesungs-Import in zwei Schichten getrennt: die
CSV-Parsing-Schicht und den quell-agnostischen Kern
`ReadingImportService::importRows()`. Damit ist **Variante 1** (gekapselte,
wiederverwendbare Importlogik) bereits umgesetzt.

Offen ist **Variante 2** — ein unbeaufsichtigter Endpoint, über den ein
Smart-Meter-Gateway oder ein Heimautomatisierungs-System Ablesungen ohne
UI-Interaktion einliefert. Dafür nötig:

- Ein Token-geschützter Endpoint (z.B.
  `POST /api/ingest/{utility}/{meter}` mit `Authorization: Bearer …`),
  da die übrige App bewusst auth-frei und Single-Tenant ist.
- Token-Verwaltung (Erzeugen/Widerrufen) in den Einstellungen.
- `importRows()` ist bereits der passende Aufsetzpunkt — der neue
  Endpoint muss nur Auth + Payload-Parsing ergänzen, die Schreib- und
  Überschreiblogik bleibt unverändert.

### Weitere Verbrauchsarten

- Heizöl und Pellets als zusätzliche Utilities (`Config/Utilities.php`
  ist die Single Source of Truth — additiv erweiterbar, ähnlich wie
  Wasser in v1.0.0).

### Internationalisierung

- Englische UI-Sprache. Aktuell sind Labels und Meldungen
  durchgängig deutsch verdrahtet.
