# Energietracker — Kompendium

[English](en/README.md) · **Deutsch**

> Dokumentation zu Energietracker **v3.15.0**, geordnet nach dem, was du
> vorhast. Deutsch ist die maßgebliche Fassung, Englisch der vollständige
> Spiegel; die übrigen Oberflächensprachen haben die Hilfe in der App.
>
> **Neu hier?** → [Erste Schritte](einstieg/erste-schritte.md): von der
> Installation bis zur ersten Auswertung, mit einer Anleitung Schritt für
> Schritt je Fall.

**Was der Energietracker ist:**

- **Eine selbst betriebene Web-App** für den Energie- und Wasserverbrauch
  eines Haushalts.
- **Neun Verbrauchsarten** mit Verträgen und Abrechnung, Wetterbereinigung,
  Prognose und Wechselentscheidung.
- **Ohne Datenbank:** Alles liegt als JSON-Dateien auf deinem eigenen Server.
- **Nach außen nur Open-Meteo** für die Wetterdaten, auf Knopfdruck SMARD für
  die Börsenstrompreise. Trägst du sie ein, dazu dein eigener
  Texterkennungsdienst und evcc im Heimnetz.
- **Cloud nur mit Opt-in:** Das Auslesen im Posteingang über einen
  Cloud-Dienst ist experimentell (Claude unter `api.anthropic.com`, OpenAI,
  Mistral, OpenRouter, Google Gemini oder eine eigene OpenAI-kompatible
  Adresse).

---

## Einstieg: *loslegen*

| Dokument | Inhalt |
|---|---|
| [Erste Schritte](einstieg/erste-schritte.md) | *Neu gefasst in v3.14.0:* Installieren, „Wie möchtest du anfangen?“, die Liste „Erste Schritte“ mit Grundlagen, Erfahren, Experte und Wegen, Auswerten, Sichern |
| Schritt für Schritt: [ein leeres Haus](einstieg/tutorial-haus-einrichten.md) · [zur Miete](einstieg/tutorial-zur-miete.md) · [Wärmepumpe und PV](einstieg/tutorial-waermepumpe-pv.md) · [Home Assistant](einstieg/tutorial-home-assistant.md) · [neu anfangen](einstieg/tutorial-neu-anfangen.md) | *Neu in v3.14.0:* je Fall ein Ziel, die Schritte mit den Namen der App und das Ergebnis, vom leeren Haus bis zum ersten Verbrauch; neu anfangen und den Beispielhaushalt verlassen, mit Sicherung |
| [Einrichten und Nutzungsstufen](einstieg/einrichtung.md) | Assistent „Mein Haus einrichten“ in sechs Stationen, die fünf Beispielhaushalte und das Schaufenster (ansehen und verlassen), Einsteiger · Erfahren · Experte, Schaubilder, öffentliche Demo |
| [So richtest du ein](einstieg/so-richtest-du-ein.md) | *Neu in v3.14.0:* die Prozesskarte des Einstiegs: sechs Stationen mit Frage und Auswirkung, Abzweige, Hauszustand, drei Stufen (erzeugt, dieselbe Karte wie in der Hilfe) |
| [Wegweiser](einstieg/wegweiser.md) | Welcher Weg passt zu dir: von Hand, mit Versorgerpost, mit Home Assistant, mit KI, mit Schaubildern |
| [Was der Energietracker kann](einstieg/funktionen.md) | Alle Funktionen, nach Fragen geordnet |
| [Fragen und Antworten](einstieg/faq.md) | Die häufigsten Fragen, kurz beantwortet |
| [Auf dem Handy nutzen](einstieg/handy.md) | Im Heimnetz aufrufen, als App installieren, Foto als Beleg, Offline-Warteschlange |

## Anleitungen: *eine Aufgabe erledigen*

| Dokument | Inhalt |
|---|---|
| [**KI-Assistent anbinden (MCP)**](anleitungen/ki-assistent.md) | *Neu in v3.12.0:* Frag deine KI nach Saldo, Verbrauch und Fristen: einschalten, Schlüssel, Einrichtung für Claude Code, VS Code, Cursor, LM Studio und Open WebUI, Prompts und Ressourcen, Ändern nur mit Vorschlag und Zustimmung, Grenzen, Zugang aus der Cloud, Datenschutz |
| [**Haushalt aus Dokumenten anlegen**](anleitungen/haushalt-aus-dokumenten.md) | *Neu in v3.7.0:* Versorgerpost ablegen und auslesen, ein Entwurf über alle Dokumente — Zähler, Verträge mit Preiskette, Ablesungen, Rechnungen, Termine; nur Zweifelhaftes prüfen, mit einem Klick übernehmen; welche Dokumente helfen, Grenzen |
| [**Was wäre wenn? Die Prognose-Werkstatt**](anleitungen/was-waere-wenn.md) | *Neu in v3.6.0, seit v3.15.0 in drei Stufen:* was du heute zahlst, was du ohne Geld sparst und was eine Investition in PV, Speicher, Wärmepumpe oder Dämmung bringt; Vorschläge unter einem Budget mit „bezahlt nach“, „Wie sicher ist das?“, eigene Werte mit Herkunft, Bericht als PDF |
| [Jahresabrechnung eintragen und prüfen](anleitungen/jahresabrechnung.md) | Stände, Preise, Gasfaktoren und Guthaben einer Rechnung übernehmen und nachrechnen — für Gas, Strom, Wasser und Fernwärme; die Rechnung erfassen, vergleichen und als Sonderzahlung buchen |
| [Als Mieter: Heizung, Wasser und Nebenkosten](anleitungen/mieter.md) | Verbrauchsinfo Monat für Monat, Warm- und Kaltwasser, Vorauszahlung gegen erwartete Kosten, Nebenkostenabrechnung und ihre Fristen |
| [CO₂-Kosten mit dem Vermieter teilen](anleitungen/co2-aufteilung.md) | Anteil des Vermieters nach CO2KostAufG: bei eigener Gastherme ausrechnen und einfordern, bei Zentralheizung die Abrechnung prüfen; Frist und Anschreiben |
| [Home Assistant anbinden](anleitungen/home-assistant.md) | Als App in Home Assistant OS (seit v3.5.0); Zählerstände automatisch pushen: Token, Zähler-Alias, REST-Command, Viertelstunden mit Zeitstempel; Saldo und Prognose als Sensoren zurück, Nachliefern nach einem Ausfall; *seit v3.9.0* Benachrichtigungen an Home Assistant und der Sensor „Zu tun“; *seit v3.12.0* die Integration aus dem Marketplace (ehemals HACS), Sensoren ohne YAML; *seit v3.15.0* Kosten im Energie-Dashboard, Stand um Mitternacht, Kalender und Aufgabenlisten (Integration 1.3.0), Balkonkraftwerk mit Messsteckdose |
| [ioBroker, Node-RED, openHAB](anleitungen/andere-systeme.md) | Zählerstände aus anderen Systemen senden: gemeinsamer Vertrag und je ein Rezept |
| [Fristen und Termine im Kalender](anleitungen/kalender.md) | Kalender-Abo in Apple Kalender, Thunderbird und Google Kalender |
| [Einen Brief schreiben](anleitungen/brief-schreiben.md) | Drei Wege zum Brief (Hinweis, Rechnung prüfen, Vertragskarte); *v3.12.0:* Abschlagsanpassung und Kündigung auch ohne Hinweis; *v3.11.0:* Brief zu einem Hinweis „Deine Rechte als Kunde“: fünf feste Vorlagen, immer Deutsch, vorbelegt aus Vertrag und Zähler, als PDF für den Fensterumschlag oder als Text; nichts gespeichert; als verschickt markieren |
| [Hinweise erledigen und der Verlauf](anleitungen/hinweise-erledigen.md) | Was sich von selbst erledigt (Folgevertrag, Ablesung, Lieferung), von Hand abhaken mit Datum, Notiz und Beleg, Rückgängig, Tab „Erledigt“, wer im Verlauf steht, Aufbewahrung und Datenschutz; *seit v3.9.0* „Ablesung prüfen“ |
| [Texterkennung im Heimnetz](anleitungen/texterkennung.md) | Zählerstand vom Foto vorschlagen lassen: Ollama oder LM Studio einrichten, Datenschutz, Fehlersuche |
| [Posteingang: Versorgerpost auslesen lassen](anleitungen/posteingang.md) | *Neu in v3.7.0:* PDF ablegen (am iPad aus der Dateien-App), lokal mit qwen3.8 auslesen, jede Angabe mit Belegstelle prüfen, mit einem Klick übernehmen; von Hand erfassen neben dem Dokument, viele auf einmal, Datenschutz; in der Cloud auslesen als Opt-in — Claude (Anthropic) oder ein OpenAI-kompatibler Dienst, Schlüssel, was hinausgeht, Grenzen; *seit v3.15.0* „Dokumente“: alle Unterlagen mit lesbarem Namen, Suche und Filtern |
| [Jahresbericht lesen](anleitungen/jahresbericht-lesen.md) | Das Wichtigste mit Ampeln, was sich gelohnt hat, Aufgaben mit Priorität, Betrag und Frist, Grafiken; Teilbericht und Sprache per Link, Versand über Home Assistant |
| [Ladestrom für den Dienstwagen nachweisen](anleitungen/ladestrom-nachweis.md) | Wallbox als Zähler, Vertragspreis oder Strompreispauschale, Aufstellung als CSV und PDF — keine Steuerberatung |
| [Ladevorgänge aus evcc](anleitungen/evcc.md) | CSV aus evcc hochladen oder im Heimnetz abrufen, Zählerstände der Wallbox, Sonnenanteil und Preis je Monat, mehrere Ladepunkte |
| [Benutzer im Haushalt](anleitungen/benutzer.md) | Personen mit Name und Passwort oder über den Proxy, Verwaltung und Mitglied, eigene Stufe und Sprache, Passwort vergessen |
| [Umzug aus einer anderen App](anleitungen/umzug.md) | *Neu in v3.14.0:* Zähler und Stände aus einer Datei übernehmen, aus dem Verlauf von Home Assistant (mit Langzeitstatistik) oder aus einer Tabelle; Vorschau mit Rückfragen, Sicherung davor |
| [Zeitreihen aus Portalen übernehmen](anleitungen/daten-aus-portalen.md) | Dateien von Netzbetreiber, Wechselrichter oder Wärmepumpe mit Spaltenzuordnung einlesen, Zeitstempel und Zeitumstellung, Viertelstunden für die Flexibilität, Data Act |
| [Flexibilität bewerten](anleitungen/flexibilitaet.md) | Wann Strom günstig ist und was Verschieben bringt: Ampel, „Dein Hebel“ je Gerät, Handlungssätze, Ergebniskarte als Bild, Seite im Jahresbericht (v3.6.0); dazu Profilfaktor und Vorteil je Stromzähler, Speicher, § 14a Modul 3 mit Zeitfenstern am Vertrag, Dynamik-Check mit eigenem Lastgang |
| [Anwendungsfälle](anleitungen/anwendungsfaelle.md) | WG mit geteilten Zählern, Smart Home, PV-Haushalt mit Wärmepumpe, Vermieter, Wallbox und Dienstwagen, Fernwärme oder Heizwärme, Steuern mit evcc oder Home Assistant, *seit v3.9.0* Kaskade mit Wärmepumpe, HT/NT und PV |

## Verstehen: *wie gerechnet wird*

| Dokument | Inhalt |
|---|---|
| [Grundlagen & Methodik](verstehen/00-overview.md) | Heizgradtage, Heizmodell, Regression, Prognose, Wetterbereinigung — die Formeln |
| [Gas](verstehen/01-gas.md) · [Strom](verstehen/02-strom.md) · [Wasser](verstehen/03-wasser.md) · [Fernwärme](verstehen/04-fernwaerme.md) | Die zählerbasierten Verbrauchsarten; beim Strom Hoch- und Niedertarif, § 14a EnWG und dynamische Tarife; *seit v3.15.0* die Karten „§ 14a: Modul 1 oder 2?“ und „Lohnt sich ein dynamischer Tarif?“ |
| [Heizöl](verstehen/05-heizoel.md) · [Holzpellets](verstehen/06-pellets.md) | Lieferbasiert, mit Tankbuch |
| [PV-Einspeisung & Erzeugung](verstehen/12-pv.md) | Vergütung, Eigenverbrauch, Autarkie, Speicher, Balkonkraftwerk, Amortisation |
| [Heizwärme](verstehen/15-waerme.md) | Wärme in der Wohnung, Verbrauch je Zeitraum, Zählerrollen, CO₂-Näherung, Warmwasser-Wärme, Jahresarbeitszahl der Wärmepumpe |
| [CO₂-Preis im Brennstoff](verstehen/16-co2-preis.md) | Der CO₂-Preis (BEHG) in Gas, Heizöl und Fernwärme: Ausweis statt Aufschlag, Faktoren, Preis je Jahr, Szenario |
| [Deine Rechte als Kunde](verstehen/17-rechte.md) | *Neu in v3.11.0:* was die App prüft (Rechnung kam spät, Abschlag zu hoch, Sonderkündigung, Bonus, Schätzung, Messentgelt, Gebührenbescheid), wie und mit welchen Grenzen, dazu die Briefe; Hinweis, keine Rechtsberatung |
| [Sonderzahlungen](verstehen/10-sonderzahlungen.md) | Rück- und Nachzahlung, Abschlagszahlung, Wirkung auf den Saldo |
| [Zählerstand-Erfassung](verstehen/11-zaehlerstaende.md) | Erfassung in einem Durchgang, Plausibilität, Direktsprung, Foto und Warteschlange |
| [Meter-Topologie](verstehen/13-meter-topologie.md) | Subzähler, Zählergruppen und der Gruppenvertrag; *seit v3.9.0* Rest-Abrechnung am Elternzähler, Kaskade und der Assistent „Messkonzept“ |
| [Länderprofile](verstehen/14-laenderprofile.md) | Währung, Formate, Effizienzskala, CO₂-Faktoren, Gaseinheiten und Begriffe der Rechnung je Land |
| [Szenario Wohnung](verstehen/07-szenario-wohnung.md) · [Szenario Eigenheim](verstehen/08-szenario-eigenheim.md) | Durchgerechnete Beispiele |
| [Woher eine Zahl kommt](verstehen/18-herkunft.md) | *Neu in v3.12.0:* gemessen, eingetragen, verteilt, angenommen, geschätzt (*v3.15.0:* dazu gesetzlich); das Zahl-Objekt der KI-Schnittstelle und das Vorzeichen beim Saldo |
| [Glossar & Formelsammlung](verstehen/09-glossar.md) | Alle Begriffe und Formeln kompakt |

## Referenz: *nachschlagen*

| Dokument | Inhalt |
|---|---|
| [Ansichten](referenz/ansichten.md) | Jede Ansicht erklärt, mit echten Screenshots |
| [Was kann ich auf welcher Stufe?](referenz/stufen.md) | *Neu in v3.7.0:* jede Funktion mit Einsteiger · Erfahren · Experte, nach Aufgaben geordnet; welche Stufe zu deinem Haushalt passt (von einem Test gegen den Code geprüft) |
| [Funktionsliste: Was Energietracker kann](referenz/funktionsliste.md) | *Neu in v3.14.0:* jede Funktion der App in einer Tabelle, mit dem, was davon ein KI-Assistent, Home Assistant und weitere Anbindungen nutzen können (aus einer Quelle erzeugt, von einem Test gegen den Code geprüft) |
| [Einstellungen](referenz/einstellungen.md) | Jeder Schlüssel mit Standardwert, Ort in der Oberfläche und Wirkung |
| [API-Referenz](referenz/api.md) | Alle Routen mit Statuscodes und Stabilitätszusage (von einem Test gegen den Code geprüft) |
| [API-Beispiele](referenz/api-beispiele.md) | Ausführliche Anfragen und Antworten der meistgenutzten Endpunkte |
| [Datenmodell](referenz/datenmodell.md) | JSON-Schemata, Speicherung, Schema-Migration |
| [Rechtsgrundlagen](referenz/rechtsgrundlagen.md) | *Neu in v3.11.0:* jede Rechtsaussage der App mit Norm, Quelle, Stand und Status, dazu Fristen und Preisobergrenzen im Messstellenbetrieb (von einem Test gegen den Code geprüft) |

## Betrieb: *installieren und am Laufen halten*

| Dokument | Inhalt |
|---|---|
| [Installation](betrieb/installation.md) | Voraussetzungen, Einrichtung, Update, Sicherung |
| [Docker](betrieb/docker.md) | Container-Quickstart, `docker compose`, Synology, Updates, Daten-Volume, Logs |
| [Webserver](betrieb/webserver.md) | Apache und nginx mit den geprüften Regeln |
| [Sicherheit & Netzbetrieb](betrieb/sicherheit.md) | Anmeldung, API-Schlüssel, Proxy, HTTPS, Checkliste vor der Freigabe |
| [Fehlersuche](betrieb/fehlersuche.md) | Symptom → Ursache → Lösung |

## Entwicklung: *am Code arbeiten*

| Dokument | Inhalt |
|---|---|
| [Architektur](entwicklung/architektur.md) | Schichten, Services, Controller, Frontend |
| [Datenfluss & Algorithmen](entwicklung/datenfluss.md) | Vom Zählerstand zum Saldo, Prognose-Algorithmus |
| [KI-Schnittstelle und API je Funktion](entwicklung/ki-schnittstelle.md) | *(v3.15.0)* Jede Route und jedes KI-Werkzeug je Funktion, lesen oder vorschlagen; die Regel für neue Funktionen |
| [Länderkern Deutschland](entwicklung/laenderkern-de.md) | *(v3.15.0)* Die deutschen Regeln und Jahreswerte mit Gültigkeit und Quelle, Aufbau des Moduls, Regeln für neue Werte |
| [Tests](entwicklung/tests.md) | PHPUnit, Shape- und Render-Tests, Gegenproben |
| [Übersetzen und Sprachen](entwicklung/uebersetzen.md) | Kataloge, Sprache je Gerät, Stilguide je Sprache, Checklisten für neue Sprachen und Schlüssel |
| [Release-Prozess](entwicklung/release-prozess.md) | Versionierung, CHANGELOG, Doku-Pflege, Lessons Learned |
| [Screenshots](entwicklung/screenshots.md) | Wie die Bilder dieser Doku entstehen |
| [Messung mit großen Datenmengen](entwicklung/messung-grosse-daten.md) | Antwortzeiten bei zehn und zwanzig Jahren Tageswerten, Schwelle für N1006 (Caching und Speicher-Umbau) |
| [Messung: Normal der Einstrahlung](entwicklung/messung-einstrahlung.md) | Welcher Schätzer die Einstrahlung des nächsten Jahres trifft (acht Großstädte, 2001 bis 2025): Trend statt flaches Mittel |
| [Messung: Trend der Temperatur](entwicklung/messung-temperaturtrend.md) | Welches Normal die Heizgradtage des nächsten Jahres trifft (zehn DWD-Stationen, 2001 bis 2025): Trend statt flaches Mittel, nur für die Wärmepumpe |

Mitwirken: [CONTRIBUTING.de.md](../CONTRIBUTING.de.md) ·
Sicherheitslücken: [SECURITY.md](../SECURITY.md) ·
Versionshistorie: [CHANGELOG.md](../CHANGELOG.md) ·
Planung: [roadmap.md](../roadmap.md)

---

## Konventionen in dieser Doku

- Begriffe der Oberfläche stehen so da, wie die App sie zeigt; Menüpfade als
  „Verbindungen → Wetterdaten“.
- Formeln stehen als Klartext-Codeblock und sind gegen den Quellcode geprüft,
  nicht aus dem Gedächtnis notiert.
- **[Unverifiziert]** markiert Annahmen und Standardwerte ohne belastbare
  Primärquelle, die in den Einstellungen angepasst werden sollten.
- Pfadangaben sind relativ zum Projektverzeichnis. Seit v2.14.0 ist die Doku
  nach Zielgruppen geordnet; die alten Pfade (`technical/`, `functional/`,
  `ui/` …) leiten auf die neuen Orte weiter. Die Dateinamen sind in beiden
  Sprachen gleich — eine Seite und ihr Spiegel liegen am selben relativen Ort.
- Ein Test prüft jeden Link und Anker, den englischen Spiegel jeder Seite und
  dass dieser Index jede Seite führt.
- **Keine Emoji:** Knöpfe, Menüs und Karten stehen mit ihrer Beschriftung da,
  Zustände als Wort. Außerhalb von Codeblöcken prüft das ein Test.
