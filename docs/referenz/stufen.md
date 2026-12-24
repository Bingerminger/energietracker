# Was kann ich auf welcher Stufe?

**Deutsch** · [English](../en/referenz/stufen.md)

[← Kompendium-Index](../README.md)

Die Nutzungsstufe bestimmt, **wie viel Energie-Fachliches** die Oberfläche
zeigt: **Einsteiger**, **Erfahren** oder **Experte**. Sie sagt nicht, wie
technisch du bist: Anbindungen und Technik (Home Assistant, KI, Schlüssel,
Zugang, System) blendet seit **v3.15.0** ein eigener Schalter ein
([§ 4](#4-technik-und-anbindungen-v3150)). Diese Seite sagt, was du auf jeder
Stufe tun kannst, und hilft beim Wählen. Wie du umstellst und wer welche Stufe
hat, steht unter [Einrichten und Nutzungsstufen](../einstieg/einrichtung.md#3-nutzungsstufen).

Seit **v3.7.0** ist die Zuordnung neu durchdacht. Drei Sätze entscheiden:

| Stufe | Der Satz dazu |
|---|---|
| Einsteiger | „Ich will wissen, was ich verbrauche, was es kostet und ob der Abschlag reicht. Die Post vom Versorger soll die App für mich lesen.“ |
| Erfahren | „Ich will vergleichen und prüfen.“ |
| Experte | „Ich will alles Fachliche sehen und selbst einstellen.“ (bis v3.14: „… sehen und anbinden“) |

Der **Haushalt** bestimmt, welche Seiten du brauchst, nicht die Stufe. Wer PV,
einen Speicher, eine Wärmepumpe oder eine Wallbox hat, sieht deren Seiten auch
als Einsteiger, nur mit einfachem Inhalt. Ein Eigenheim mit Gas, PV und Wallbox
braucht mehr Seiten als eine Mietwohnung mit Strom, aber nicht mehr Fachwissen.

**Was die Stufe nicht ändert:**

- Die App **rechnet in jeder Stufe alles**. Schnittstelle, CSV-Export, Sicherung,
  Home Assistant und Kalender-Abo liefern dasselbe.
- **Ausgeblendetes bleibt erreichbar.** Ein Link oder ein Lesezeichen öffnet
  die Seite mit dem Hinweis „Diese Seite gehört zur Stufe „…“. Sie ist
  trotzdem offen.“
- **Ausgeblendete Felder bleiben im Formular.** Ein Vertrag, den du als
  Einsteiger speicherst, behält seine Boni und Preiswechsel.
- **Nach einem Update** steht eine bestehende Installation auf „Experte“.
- Mit [Benutzern im Haushalt](../anleitungen/benutzer.md) hat **jede Person
  ihre eigene Stufe** und ihren eigenen Schalter „Technik und Anbindungen
  zeigen“.

---

## 1. Welche Stufe passt zu mir?

**Mieterin, nur Strom.** Die Stufe „Einsteiger“ reicht. Die Übersicht beantwortet
„Bekomme ich Geld zurück?“, „Mehr oder weniger als im Vorjahr?“ und „Was ist zu
tun?“. Den Zählerstand trägt sie unter Zählerstände ein, die Jahresrechnung und
eine Preisänderung legt sie in den Posteingang. Mit der Prognose-Werkstatt
spielt sie durch, was ein kalter Winter oder ein anderer Tarif kostet. Will
sie die Jahresrechnung nachrechnen oder einen Wechsel prüfen, stellt sie auf
„Erfahren“.

**Wohnung mit Fernwärme.** „Einsteiger“ reicht für den Alltag. Seit v3.7.0
zeigt der Vertrag schon dort Leistungspreis, Messpreis und Anschlussleistung,
die auf jeder Fernwärmerechnung stehen. Die Verbrauchsansicht erklärt mit
„Kälter oder mehr verbraucht?“, ob der Winter oder das eigene Heizen den
Unterschied macht. „Erfahren“ lohnt sich für „Rechnung prüfen“ und die
Monatstabelle mit witterungsbereinigten Werten.

**Eigenheim mit Gas, PV und Wallbox.** „Einsteiger“ zeigt alle Verbrauchsarten,
die PV mit dem Schaubild „Energiefluss im Haus“, die Wallbox als eigenen
Zähler und auf der Seite Flexibilität das Ergebnis mit „Dein Hebel“. Weil der
Haushalt PV und Wallbox hat, schlägt die App einmal „Erfahren“ vor (§ 3).
Erfahren zeigt dazu den Energiefluss je Monat, Speicher und Amortisation, den
Ladestrom-Nachweis, „Wechsel prüfen“ für Gas und Strom und den Zähler-Aufbau;
mit „Technik und Anbindungen“ kommen die Ladevorgänge aus evcc dazu. Die Stufe
„Experte“ braucht dieser Haushalt erst mit Viertelstundenwerten, etwa aus Home
Assistant oder dem Portal des Netzbetreibers: Dann rechnet die Flexibilität je
Zähler nach.

**IT-kundig, aber Einsteiger bei Energie.** Wer nur Verbrauch, Stände und
Kosten sehen will, aber Werte automatisch aus Home Assistant meldet und unter
System prüft, ob der Webserver passt, bleibt bei „Einsteiger“ und schaltet
„Technik und Anbindungen zeigen“ ein ([§ 4](#4-technik-und-anbindungen-v3150)).
Tarife, Analysen und Rechenparameter kommen damit nicht dazu.

---

## 2. Funktionen nach Aufgaben

✓ heißt: Die Stufe zeigt es. – heißt: ausgeblendet, aber per Link erreichbar.
Die Spalten gelten von links nach rechts: Was Einsteiger sehen, sehen alle
höheren Stufen auch. Ein Test prüft jede Zeile gegen den Code; seit v3.13.0
trägt dafür jede Zeile eine Sprungmarke.

### Erfassen

| Funktion | Einsteiger | Erfahren | Experte | Wofür |
|---|---|---|---|---|
| <a id="level-readings-entry"></a>**Zählerstände** — alle Zähler in einem Durchgang, Foto als Beleg, ohne Netz in der Warteschlange | ✓ | ✓ | ✓ | den Stand eintragen; mit eingerichteter Texterkennung schlägt das Foto ihn vor |
| <a id="level-contracts-overview"></a><a id="level-contracts"></a>**Verträge & Abschläge** — Anbieter, Laufzeit, Arbeits- und Grundpreis, Abschlag | ✓ | ✓ | ✓ | was es kostet, ob der Abschlag reicht |
| <a id="level-contracts-past"></a>**Frühere Verträge** — beendete und abgelöste Verträge mit Laufzeit, Preisen, Saldo und Rechnung *(v3.12.0)* | ✓ | ✓ | ✓ | was ein Vertrag am Ende gebracht hat |
| <a id="level-el-notice"></a>Vertrag: **Kündigungsfrist** | ✓ | ✓ | ✓ | *seit v3.7.0 für alle:* Aus ihr entsteht „Kündigen bis …“ in „Zu tun“ |
| <a id="level-el-fw-prices"></a>Fernwärme: **Leistungspreis, Messpreis, Anschlussleistung** | ✓ | ✓ | ✓ | *seit v3.7.0 für alle:* stehen auf jeder Fernwärmerechnung |
| <a id="level-el-contract-terms"></a>Vertrag: Preisgarantie, „Kündigung wirkt“, Mindestlaufzeit, „Verlängert sich ohne Kündigung“ | – | ✓ | ✓ | Wechsel planen |
| <a id="level-el-price-changes"></a>Vertrag: weitere Preiszeilen („+ Zeile“), Boni, Sonderzahlungen | – | ✓ | ✓ | Preiswechsel und Rückzahlungen genau abbilden |
| <a id="level-el-contract-expert"></a>Vertrag: Kennwerte der Fernwärme (CO₂, Primärenergie), Preise je Zähler einer Gruppe, § 14a Modul 1, Modul 2 (Kennung, v3.15.0) und Modul 3, Gutschriften des Direktvermarkters, „Monatspreise importieren“, Zählungen je Vertrag | – | – | ✓ | Sonderfälle von Tarif und Netzentgelt |
| <a id="level-el-billing-only"></a>Ablesung: **„Nur für die Abrechnung“** und **„Stand ist richtig“** im Bearbeiten-Dialog *(v3.9.0)* | ✓ | ✓ | ✓ | ein Stand, mit dem der Versorger abgerechnet hat, der aber die Monate verzieht |
| <a id="level-el-advance-rhythm"></a>Vertrag: **Abschlag im Rhythmus** (alle 2 oder 3 Monate, Termine laut Rechnung) *(v3.9.0)* | ✓ | ✓ | ✓ | wie der Versorger abbucht; Saldo und Vorschlag zählen je Termin |
| <a id="level-household"></a><a id="level-household-meters"></a>Haushalt → **Zähler** — alle Zähler an einem Ort: Subzähler, Rollen, Geräte und Zählertausch, CSV-Import von Ständen; seit v3.9.0 Zählwerk (OBIS) und Heizgrenze je Zähler | ✓ | ✓ | ✓ | Zähler einer Art verwalten (Knopf „Zähler“ oben in der Verbrauchsansicht) |
| <a id="level-el-concept"></a>Assistent **„Messkonzept einrichten“** — Zähler, Zählwerke, Subzähler und Verträge aus dem Aufbau *(v3.9.0)* | ✓ | ✓ | ✓ | über Haushalt → Verbrauchsarten, Haushalt → Zähler und die Ersteinrichtung |
| <a id="level-el-meter-plant"></a>Zähler: **PV-Anlage** (Investition, Inbetriebnahme, Speicher, Balkonkraftwerk), **Stromzähler der Wärmepumpe** | – | ✓ | ✓ | *seit v3.7.0 ab Erfahren:* Grundlage für Amortisation und Jahresarbeitszahl |
| <a id="level-el-meter-expert"></a>Zähler: Zählergruppe, Analyse-Zäsuren, „Zeitreihe importieren“ | – | – | ✓ | Gruppenvertrag, Rechnen ab einer Sanierung, Viertelstunden aus Portalen |

### Verstehen

| Funktion | Einsteiger | Erfahren | Experte | Wofür |
|---|---|---|---|---|
| <a id="level-dashboard"></a>**Übersicht** | drei Antworten | alle Kennzahlen | alle Kennzahlen | Geld zurück? Mehr als im Vorjahr? Was ist zu tun? Zur Miete dazu „Reicht die Vorauszahlung?“ |
| <a id="level-utility"></a>**Verbrauch je Art** — Kennzahlen, Monatsverlauf, Saldo, Schaubilder; bei Heizöl und Pellets Tank und Lieferungen | ✓ | ✓ | ✓ | auch PV, Wallbox und Wärmepumpe haben ihre Seite in jeder Stufe |
| <a id="level-el-utility-advanced"></a>Verbrauch: Monatstabelle, „Gemessen“/„Witterungsbereinigt“, *seit v3.15.0* „Vergleich mit“ am Monatsdiagramm, CO₂-Kachel, Energiefluss je Monat der PV | – | ✓ | ✓ | Monate vergleichen, Wetter herausrechnen |
| <a id="level-el-pv-extras"></a>PV-Erzeugung: **Speicher** und **Amortisation** | – | ✓ | ✓ | *seit v3.7.0 ab Erfahren:* Hat sich die Anlage gelohnt, was verliert der Speicher? |
| <a id="level-el-heat-pump"></a>Karte **„Wärmepumpe“** mit Jahresarbeitszahl | – | ✓ | ✓ | *seit v3.7.0 ab Erfahren:* wie effizient die Wärmepumpe arbeitet |
| <a id="level-el-utility-expert"></a>Verbrauch: Warmwasser-Wärme, CO₂-Preis im Brennstoff | – | – | ✓ | Rechengrößen hinter den Kosten |
| <a id="level-todo"></a>**Zu tun** — Offen: Fristen, Empfehlungen, Rechte, Post, für Verwalter die Vorschläge der KI *(v3.12.0)* | ✓ | ✓ | ✓ | alles, was auf dich wartet |
| <a id="level-el-heat-limit"></a>„Zu tun“: **Heizgrenze anpassen** mit „Übernehmen (nur dieser Zähler)“ und „Nicht jetzt“, auch an Saldo-Karte, Prognose und Werkstatt *(v3.9.0)* | ✓ | ✓ | ✓ | ob der Abschlag reicht, hängt an der Heizgrenze |
| <a id="level-el-reading-check"></a>„Zu tun“: **Ablesung prüfen**, doppelte Stände, Hinweis auf die Analyse-Zäsur *(v3.9.0)* | ✓ | ✓ | ✓ | ein vertippter Stand verzieht sonst still die Monate |
| <a id="level-report"></a><a id="level-report-print"></a>**Jahresbericht** — auch als PDF und zum Drucken | ✓ | ✓ | ✓ | das Jahr auf einer Seite |
| <a id="level-figures"></a>**Kennzahlen** — Effizienz, Einordnung, Tanks, Strom-Saldo, Schaubilder *(v3.12.0, bis dahin auf der Übersicht)* | – | ✓ | ✓ | wie der Haushalt dasteht |
| <a id="level-analysis"></a>**Analyse** — Heizsignatur, Jahre im Vergleich | – | ✓ | ✓ | Verbrauch und Temperatur nebeneinander |
| <a id="level-el-baseline"></a>Analyse: Zäsur und „Wirkung der Maßnahme“ | – | – | ✓ | vorher und nachher einer Sanierung |
| <a id="level-temperatures"></a>**Wetterdaten** — Standort, Abgleich, CSV | – | ✓ | ✓ | Grundlage der Wetterbereinigung |
| <a id="level-help"></a><a id="level-help-doc"></a><a id="level-help-setups"></a><a id="level-help-map"></a><a id="level-help-functions"></a>**Hilfe**, Glossar, Handbuch, Wegweiser, „So richtest du ein“ und „Was Energietracker kann“ *(v3.14.0)* | ✓ | ✓ | ✓ | Begriffe und Anleitungen |

### Prüfen und vergleichen

| Funktion | Einsteiger | Erfahren | Experte | Wofür |
|---|---|---|---|---|
| <a id="level-tariffs"></a>**Wechsel prüfen** — Angebote, Wechseltermin, Break-even | – | ✓ | ✓ | lohnt sich ein anderer Tarif? Die Empfehlungen verweisen auch Einsteiger dorthin |
| <a id="level-el-dyn-tariff"></a>Wechsel prüfen: **„Lohnt sich ein dynamischer Tarif?“** und das Häkchen „Dynamischer Tarif“ *(v3.15.0, bis dahin nur Experte)* | – | ✓ | ✓ | dein dynamisches Angebot gegen deine Rechnung, als Spanne |
| <a id="level-el-market"></a>Wechsel prüfen: „Börsenstrompreise“ (Monatsmittel, Datei) | – | – | ✓ | Börsenpreise von Hand pflegen |
| <a id="level-bill-check"></a>**Rechnung prüfen** | – | ✓ | ✓ | die Jahresrechnung nachrechnen und buchen |
| <a id="level-el-bill-check-link"></a>Verbrauch: Karte „Rechnung prüfen“ | – | ✓ | ✓ | der Weg dorthin aus der Verbrauchsansicht |
| <a id="level-tenancy"></a>**Mietverhältnis** — Vorauszahlung, Nebenkostenabrechnungen, Fristen | – | ✓ | ✓ | Einsteiger sehen „Reicht die Vorauszahlung?“ auf der Übersicht |
| <a id="level-el-co2-split"></a>Mietverhältnis: **„CO₂-Kosten teilen“** | – | ✓ | ✓ | *seit v3.7.0 mit der Seite:* den Anteil des Vermieters prüfen |
| <a id="level-el-ev-report"></a>Wallbox: **„Ladestrom-Nachweis (Dienstwagen)“** | – | ✓ | ✓ | *seit v3.7.0 ab Erfahren:* den Ladestrom nachweisen |

### Planen

| Funktion | Einsteiger | Erfahren | Experte | Wofür |
|---|---|---|---|---|
| <a id="level-forecast"></a>**Prognose-Werkstatt** — das Haus in drei Stufen (heute, sofort sparen, investieren), Bericht als PDF; der Schalter „Experte“ der Werkstatt zeigt alle Hebel und Werte, in jeder Stufe der App *seit v3.15.0* | ✓ | ✓ | ✓ | was wäre, wenn … |
| <a id="level-el-fc-classic"></a>Prognose (aufgeklappt): Modell, CO₂-Preis-Szenario | – | – | ✓ | Rechenparameter |
| <a id="level-flexibility"></a>**Flexibilität** — Ergebnis, Handlungssätze, typischer Tag; „Dein Hebel“ auf der Übersicht | ✓ | ✓ | ✓ | wann Strom günstig ist |
| <a id="level-el-flex-advanced"></a>Flexibilität: die Woche, beste Zeitfenster, „Sonnenstrom selbst nutzen“, „Dein Hebel“ je Gerät | – | ✓ | ✓ | Verschieben planen |
| <a id="level-el-flex-expert"></a>Flexibilität: Nachrechnung je Zähler, Speicher, § 14a Modul 3, Viertelstundenreihen | – | – | ✓ | mit Viertelstundenwerten nachrechnen |

### Post vom Versorger

| Funktion | Einsteiger | Erfahren | Experte | Wofür |
|---|---|---|---|---|
| <a id="level-inbox"></a>**Posteingang** — PDF ablegen, auslesen lassen, jede Angabe mit Belegstelle prüfen, übernehmen; von Hand neben dem Dokument | ✓ | ✓ | ✓ | die Post vom Versorger liest die App |
| <a id="level-inbox-draft"></a>Entwurf aus Dokumenten — den Haushalt aus vielen Dokumenten auf einmal anlegen *(v3.7.0)* | ✓ | ✓ | ✓ | Erstbefüllung ohne Tippen |
| <a id="level-documents"></a>Dokumente — alle Dokumente mit Suche und Filtern *(v3.15.0)* | ✓ | ✓ | ✓ | eigene Unterlagen findet jeder |
| <a id="level-el-dossier"></a>Akte je Vertrag und Zähler — alle Dokumente in zeitlicher Folge *(v3.7.0)* | ✓ | ✓ | ✓ | nur eine Liste der Dokumente |
| <a id="level-el-reading-setup"></a>Auslesen einrichten — Karte „Auslesen“ (Lokal oder Cloud) unter Verbindungen → Post und Fotos auslesen | ✓ | ✓ | ✓ | *seit v3.12.0 ab Einsteiger:* einmal einrichten, meist durch die Person, die die Installation verwaltet; Posteingang und Einrichtungsassistent öffnen dieselbe Karte als Dialog |
| <a id="level-el-channels"></a>Kurzbefehl „Teilen → Energietracker“, überwachter Ordner *(v3.7.0)* | ✓ | ✓ | ✓ | Eingangskanäle; der Hinweis steht im Posteingang und unter Verbindungen → Post und Fotos auslesen |

### Haushalt und Personen

| Funktion | Einsteiger | Erfahren | Experte | Wofür |
|---|---|---|---|---|
| <a id="level-reminders"></a>**Zu tun → Termine** — mit Zuständigen, als Kalender-Abo | ✓ | ✓ | ✓ | nichts verpassen |
| <a id="level-activity"></a><a id="level-activity-ai"></a>**Zu tun → Verlauf** — wer was wann erledigt hat; für Verwalter die Zugriffe der KI *(seit v3.12.0 ab Einsteiger)* | ✓ | ✓ | ✓ | nachsehen und zurücknehmen |
| <a id="level-settings-general"></a>Einstellungen → **Übersicht** — Suche, Stufe, eigene Sprache, Darstellung, eigenes Konto | ✓ | ✓ | ✓ | |
| <a id="level-settings-region"></a>Einstellungen → **Region und Sprache** — Vorgabe der Sprache, Land, Währung, Zeitzone | ✓ | ✓ | ✓ | |
| <a id="level-settings-display"></a>Einstellungen → **Anzeige und Erinnerungen** — Hinweis auf neue Versionen, Unterstützen, Umgebung | ✓ | ✓ | ✓ | |
| <a id="level-el-settings-display"></a>Anzeige und Erinnerungen: Anzeige, Erinnerungen | – | ✓ | ✓ | Zeiträume und Vorlauf der Erinnerungen |
| <a id="level-household-people"></a>Haushalt → **Personen** — Namen für „Zuständig“ | ✓ | ✓ | ✓ | |
| <a id="level-household-building"></a>Haushalt → **Gebäude** — Wohnfläche, Gebäude, Wohnverhältnis, Heizung und Warmwasser | ✓ | ✓ | ✓ | |
| <a id="level-el-settings-household"></a>Gebäude: eigene Vergleichswerte, Wasser-Referenzwerte | – | ✓ | ✓ | Einordnung mit eigenen Zahlen |
| <a id="level-household-utilities"></a>Haushalt → **Verbrauchsarten** — aktive Arten, Messkonzept, Abrechnungsstichtage | ✓ | ✓ | ✓ | |
| <a id="level-el-settings-utilities"></a>Verbrauchsarten: physikalische Konstanten, Energieträger (Lieferung), eigene Werte der Flexibilität, Photovoltaik, Abschläge zählen | – | ✓ | ✓ | Photovoltaik *seit v3.7.0 ab Erfahren*, Abschläge zählen *neu in v3.13.0* |
| <a id="level-el-settings-co2"></a>Rechnen: CO₂-Emissionsfaktoren | – | – | ✓ | Rechenparameter |
| <a id="level-el-people"></a>**Personen im Haushalt** anlegen, umbenennen, löschen (Haushalt → Personen), auch ohne Anmeldung *(v3.9.0)* | ✓ | ✓ | ✓ | Namen für „Zuständig“ an Terminen, Zählern und Verträgen |

### Anbinden

| Funktion | Einsteiger | Erfahren | Experte | Wofür |
|---|---|---|---|---|
| <a id="level-settings-data"></a>Einstellungen → **Daten und Sicherung** — Export, Sicherung, Wiederherstellung, Beispieldaten; Belege mit „Technik und Anbindungen“ (§ 4) | ✓ | ✓ | ✓ | deine Daten gehören dir |
| <a id="level-connections"></a>**Verbindungen** — die Liste steht in jeder Stufe, was darüber liegt, zeigt „Weitere Verbindungen zeigen“ *(v3.12.0)* | ✓ | ✓ | ✓ | was mit der App spricht; Home Assistant, KI, Schlüssel, evcc und Heimnetz nach dem Schalter (§ 4) |
| <a id="level-connections-reading"></a><a id="level-connections-calendar"></a>Verbindungen → **Post und Fotos auslesen**, **Kalender** | ✓ | ✓ | ✓ | Auslesen ab Einsteiger, Kalender-Abo |
| <a id="level-settings-calculation"></a>Einstellungen → **Rechnen** — Rechenparameter, CO₂-Faktoren, CO₂-Preis, korrigierte Standardwerte | – | – | ✓ | wie gerechnet wird |

---

## 3. Die App schlägt vor

Braucht dein Haushalt mehr, als die Stufe zeigt, schlägt die Übersicht die
nächste Stufe vor: „Dein Haushalt hat mehr, als diese Stufe zeigt. „…“ blendet
es ein.“ Darunter steht der Anlass.

| Stufe | Anlass | Vorschlag | Was dazukommt |
|---|---|---|---|
| Einsteiger | PV-Anlage, Speicher, Wärmepumpe oder Wallbox | Erfahren | Energiefluss je Monat, Speicher und Amortisation, Jahresarbeitszahl, Ladestrom-Nachweis |
| Einsteiger | Subzähler, mehrere Zähler einer Verbrauchsart | Erfahren | Zähler-Aufbau |
| Erfahren | Viertelstundenwerte | Experte | Nachrechnung je Zähler, Speicher und § 14a Modul 3 in der Flexibilität, Viertelstundenreihen |
| jede Stufe, Technik aus | Werte von Home Assistant | „Technik und Anbindungen zeigen“ *(v3.15.0)* | die Verbindung zu Home Assistant (bis v3.14 schlug dieser Anlass „Erfahren“ vor) |

- **Höchstens einmal je Anlass.** Hast du einen Anlass gesehen, kommt er auf
  diesem Gerät in dieser Stufe nicht wieder — gleich ob du umstellst, „Nicht
  mehr fragen“ wählst oder weiterklickst. Kommt ein neuer Anlass dazu (etwa
  eine Wallbox), erscheint nur er.
- **„Auf „…“ umstellen“** stuft mit einem Klick hoch. Der Vorschlag blockiert
  nichts.
- Der Assistent **„Mein Haus einrichten“** schlägt die Stufe aus der Antwort
  auf „Wie wohnst du?“ vor, im Schritt „Stufe“
  ([Einrichten](../einstieg/einrichtung.md#die-schritte)).

---

## 4. Technik und Anbindungen *(v3.15.0)*

Ob du Anbindungen und Technik siehst, hängt nicht an der Stufe, sondern am
Schalter **„Technik und Anbindungen zeigen“**: in Einstellungen → Übersicht,
Karte „Nutzungsstufe und Einrichtung“, und im Einrichtungsassistenten im
Schritt „Stufe“. Er gilt wie die Stufe: ohne Anmeldung für die Installation,
mit Anmeldung für jede Person.

- **Ohne eigene Wahl folgt er der Stufe:** aus bei „Einsteiger“, an ab
  „Erfahren“. Gespeichert wird erst, wenn du den Haken setzt oder entfernst;
  eine bestehende Installation ändert nichts. Wer „Erfahren“ gewählt hatte,
  sieht seit v3.15.0 auch Schlüssel, evcc, Heimnetz, Zugang und System und
  kann sie mit dem Haken ausblenden.
- **Ausgeblendet, nicht abgeschaltet:** Eingerichtete Verbindungen laufen
  weiter, ein Link öffnet die Seite mit dem Hinweis „Diese Seite gehört zu
  „Technik und Anbindungen“. Sie ist trotzdem offen.“ und dem Knopf
  „Technik und Anbindungen zeigen“.
- **Rollen bleiben:** Schlüssel, KI und Zugang sehen weiter nur Verwalter.

Ein Test prüft jede Zeile gegen den Code.

| Funktion | bis v3.14 ab | Wofür |
|---|---|---|
| <a id="tech-connections-homeassistant"></a>Verbindungen → **Home Assistant** — Token, Zähler zuordnen, Benachrichtigungen, Vorlagen | Erfahren | Zählerstände automatisch |
| <a id="tech-connections-ai"></a>Verbindungen → **KI-Assistenten** — Stand, Schlüssel, Vorlagen je Programm; nur Verwalter | Erfahren | deine KI fragt nach, du bestätigst |
| <a id="tech-connections-keys"></a><a id="tech-connections-evcc"></a><a id="tech-connections-homenet"></a>Verbindungen → **Schlüssel**, **evcc**, **Sicherheit im Heimnetz** | Experte | Zugang von außen, Wallbox, eigene Zertifikate |
| <a id="tech-settings-access"></a>Einstellungen → **Zugang und Sicherheit** — Anmeldung, Benutzer und Rechte, Einbetten, Hostnamen, Sicherheits-Check | Experte | wer darf was |
| <a id="tech-el-users"></a>Zugänge und Rollen (Einstellungen → Zugang und Sicherheit → „Benutzer und Rechte“) | Experte | wer sich anmeldet und welche Rolle gilt; hängt an der Anmeldung |
| <a id="tech-settings-system"></a>Einstellungen → **System** — Version, Diagnose, Unterstützen | Experte | Betrieb, etwa ob der Webserver passt |
| <a id="tech-el-evcc"></a>Wallbox: **„Ladevorgänge aus evcc“** | Erfahren | Ladevorgänge hochladen oder abrufen |
| <a id="tech-el-meter-stale-alert"></a>Zähler: **Hinweis bei stehendem Stand** (Stand aus Home Assistant) | Erfahren | je Zähler an oder aus. Ohne Schalter gilt die Vorgabe nach Rolle (aus bei Einspeisung, Speicher, Wallbox und Garten) |
| <a id="tech-el-attachments"></a>Daten und Sicherung: **Belege** (Speichergrenze) | Experte | wie viel Platz Belege auf dem Server haben |

Rechenparameter bleiben bei „Experte“, die Wetterdaten bei „Erfahren“: Sie
bestimmen, wie gerechnet wird, nicht, womit die App verbunden ist.

---

[← Kompendium-Index](../README.md)
