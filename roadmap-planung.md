# Energietracker — Planung für Mitwirkende

Diese Seite ist die Arbeitsliste hinter der [Roadmap](roadmap.md): Regeln, Arbeitsweise und alle
offenen Punkte, sortiert nach dem Release, in das sie geplant sind. Konzepte und Entscheidungen
früherer Releases stehen unverändert im [Archiv](roadmap-archiv.md); was ausgeliefert ist, im
[CHANGELOG](CHANGELOG.md).

**Stand:** 2026-12-29 · **Baseline:** v3.15.1 · **Schema:** 1.8.0

---

## Leitlinien

- **Bewusst nicht:** eine eigene Smart-Meter-Auslesung (das macht Home Assistant), ein Cloud-Dienst
  mit Konten, eine eigene Steuerung von Speicher und Auto (das machen evcc und Home Assistant).
- **Ein Thema je Release,** dazu Altlasten und höchstens ein Schemaschritt. Ein Release umfasst, was
  in zwei bis vier Wochen passt (seit 2026-12-09); ein größeres Thema wird geteilt. Der Zieltermin wird
  angekündigt (Milestone, Discussions → Announcements).
- **Wünsche der Nutzer** kommen über [Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas)
  und werden mit 👍 gewichtet. Beim Release-Schnitt werden die Ideen bewertet: Nutzen für viele,
  Nähe zu Rechnung und Verständnis, Aufwand, Datenschutz. Angenommene Ideen werden ein Issue mit
  Milestone, abgelehnte bekommen eine kurze Begründung. Fehler bleiben Issues.
- **Prüfen gegen die Wirklichkeit** (seit v3.7.0): ein unordentlicher Testhaushalt, der nicht aus dem
  Modell der App stammt, ein Abgleich der Auswertungen mit echten Haushaltsdaten (nur lokal) und zwei
  unabhängige Skeptiker-Läufe vor jeder Freigabe, die jede angezeigte Zahl auf Herkunft und Plausibilität prüfen.

## Prozess-Regeln

- **Angekündigter Zieltermin (seit 2026-10-14, angepasst 2026-12-09).** Jedes
  Release hat einen vorher genannten Zieltermin und erscheint, wenn es fertig
  und geprüft ist; Fehlerbehebungen werden gesammelt; ein Sofort-Patch nur bei Datenverlust, Sicherheit oder einem
  Fehler, der die Nutzung verhindert. Sieben Versionen in sieben Tagen wirken
  für Haushalte unruhig und verteilen die Nutzer auf viele Stände.
- **Release-Schnitt im Assist-Modus (seit 2026-10-09).** Am Ende einer
  Entwicklungsphase legt der Assistent alles Offene als Auswahl vor —
  Eingang, Patch-Pool, offene GitHub-Issues, offene Punkte des letzten
  Abschlussberichts, Dependabot. Der Maintainer wählt im Chat, was ins
  Release kommt, und entscheidet die Architekturfragen gleich mit. Danach
  vergibt der Assistent die endgültigen Codes, schreibt den Plan hierher und
  liefert bis Prod. Ein Release hat ein Thema plus Altlasten und höchstens
  einen Schemaschritt.
- **Reihenfolge ist verbindlich**, bis sich neue Erkenntnisse ergeben (ein
  Bug mit hoher Priorität schiebt sich vor; ein neues User-Feedback kann
  einen Slot übernehmen).
- **Jedes Feature bekommt** vor Implementation ein ausformuliertes
  Detail-Konzept (entweder direkt in dieser Datei oder als eigene Seite unter
  `docs/verstehen/` bzw. `docs/entwicklung/`).
- **Konzept-Entscheidungen** klärt der Maintainer vor der Umsetzung — als
  Auswahl mit der Konsequenz jeder Option —, statt sie anzunehmen.
- **NFRs vor riskanten Refactors:** N-Codes, die ein F-Feature absichern
  (z. B. Unit-Tests vor Topologie-Refactor), kommen vor diesem F-Feature.
- **Nach Release** fällt der Abschnitt des ausgelieferten Release hier weg
  (die Belege stehen im CHANGELOG), Offenes rückt in den nächsten Abschnitt;
  auf `roadmap.md` und `roadmap.en.md` wandert das Release nach „Zuletzt
  erschienen“. Das Detail-Konzept fließt in die Doku.

## Code-Konventionen

Zwei parallele Nummern-Reihen:

- **F-Codes** (`F1003`, `F1004`, …): größere fachliche Features.
- **N-Codes** (`N1001`, `N1002`, …): nicht-funktionale Anforderungen
  (Testbarkeit, Deployment, Edge-Case-Robustheit, Performance, Sicherheit,
  i18n-Foundation, A11y, Mobile/PWA).

Patch-Releases (reine Bugfixes, UX-Politur, Doku) erhalten **keinen Code**.
Ein Release kann F-Code, N-Code, beide oder keinen davon haben.

Pre-public-Releases (v1.0.0 – v1.4.x) trugen teilweise noch 1-stellige
F-Codes (`F1`, `F2`, …) — diese Reihe ist mit `F1003` (v1.5.0) auf
4-stellige Nummerierung umgestellt.

> **Zweisprachige Doku (DE+EN)** ist ab v2.1.0 die Norm: README/INSTALL als `*.md` (EN) + `*.de.md`
> (DE), `docs/` (DE) mit Spiegel `docs/en/` am selben relativen Pfad. DE bleibt kanonisch; ein Test
> prüft seit v2.14.0, dass jede Seite ihren Spiegel hat.

---

## Offene Punkte nach Release

Spalten: Code, Thema, Größe, Abhängigkeit, Auslöser. Ausgelieferte Releases stehen im CHANGELOG; echte Reste daraus
stehen unten unter „Mit Auslöser oder laufend“ und „Ohne Release“.

### v3.15.0 — Was können wir sparen? (erschienen am 24.12.2026)

Ein Thema: Preise und Kosten, dazu der deutsche Länderkern als Grundlage für weitere Länder. Jede Zeile kommt mit Test
und Gegenprobe; der Länderkern und F1045 werden an echten Rechnungen und mit unveränderten Zahlen (byte-gleich) belegt.

| Code | Thema | Größe | Abhängigkeit | Auslöser |
|---|---|---|---|---|
| N1033 | **Plattform:** PHP 8.6 (CI-Matrix 8.4/8.5/8.6, Image auf 8.6 ab PHP 8.6.1, Dependabot #97), Testwerkzeuge mit festen Versionen, Linux-Lauf vor dem Release | S–M | — | PHP 8.6 (19.11.2026) |
| N1027 | **Länderkern Deutschland:** die deutschen Regeln und Werte mit Gültigkeit und Quelle in einem eigenen Modul hinter einer gemeinsamen Schnittstelle, byte-gleich belegt; Grundlage für weitere Länder und für regulatorische Änderungen in Deutschland; CO₂-Preis 2027 | L | — | Ideenrunde 2026-11-20, Planung 2026-12-09 |
| F1045 | **Mengenaufteilung bei Preisänderungen** wie beim Versorger (§ 12 Abs. 2 GasGVV/StromGVV, DVGW G 685: Heizgas nach modifizierten Gradtagzahlen, sonst tagesanteilig) in Abrechnungsjahr, Saldo und „Rechnung prüfen“, rückwirkend; je Vertrag wählbar „nach Tagen“; dazu „Tage ohne Preis“ zu Ende und die Erinnerung „Stand am Preiswechsel ablesen“ | L | N1027 | CO₂-Preis 2027, [#81](https://github.com/Bingerminger/energietracker/issues/81) |
| F1048 | **Preise für das Energie-Dashboard von Home Assistant** ([#84](https://github.com/Bingerminger/energietracker/issues/84)): Arbeitspreis, Gas je kWh und je m³, Einspeisung und Grundpreis je Tag als Sensoren (Integration 1.3.0); Tageskonvention beim Push aus Home Assistant erst messen, dann richten; kein Hinweis „stehender Stand“ mehr für Einspeisung, Speicher und Wallbox im Winter | M | Integration | #84, Planung 2026-12-09 |
| F1052 | **Balkonkraftwerk als eigener Fall** ([#100](https://github.com/Bingerminger/energietracker/issues/100)): Beispielhaushalt „Wohnung mit Balkonkraftwerk“, Ersparnis und Amortisation (mit Anschaffungspreis), Erzeugung aus einer Messsteckdose in Home Assistant, Speicher am Balkonkraftwerk | M | Assistent v3.14 | Rückmeldung im Forum 2026-12-07 |
| — | **Gaszähler nur für Warmwasser ohne Witterungsbereinigung** ([#102](https://github.com/Bingerminger/energietracker/issues/102)) | S | F1013 Heizmodell | Discussion #101 |
| — | **Kleine Installationen:** Messung auf einem Kern nach einem Neustart, Startseite mit einer Sammelanfrage, Zahl der PHP-Prozesse im Docker-Image einstellbar, Warnung bei knappem `memory_limit` | S–M | Ergebnisse über Anfragen (v3.14) | Discussion #99 |
| — | **Reste aus 3.14:** neue Abschlagszeile übernimmt die Termine, Kachel „Abschläge“ bei Verbrauch je Zeitraum, Sicherung des eigenen Hauses nach „Leer anfangen“ bleibt, CSV-Import schützt gespeicherte Stände, Sicherung aus einer neueren Version abweisen, Rechte der Mitglieder am Server wie in der Oberfläche, Regel „KI-Schnittstelle: lesen oder vorschlagen?“ für jede neue Funktion, Daten und Kandidaten zu #38 | M | — | Bau und Tor 3.14, #38 |
| — | **Umzug:** Erkennung bekannter Dateiformate am Kopf (Vorlagen selbst in 3.16), mehrere Stände am Tag nach der spätesten Uhrzeit | S–M | Umzug (v3.14) | Planung 2026-12-09 |
| — | **Dazu im Bau entschieden (E60, E88):** die Werkstatt „Was können wir sparen?“ in drei Stufen mit PDF-Bericht, Dokumente zuordnen und Archiv (#123, #124), „Lohnt sich ein dynamischer Tarif?“ (#88), § 14a Modul 1, 2 oder 3 (#89), Kalender, Aufgaben und Diagnose in Home Assistant (#83, #86), Technik getrennt von der Nutzungsstufe (#104), Gutschrift des Netzbetreibers im Posteingang (#82, experimentell), Hinweis „neues Jahr ohne neuen Preis“, Abschlagsplan der Einspeisung ([#128](https://github.com/Bingerminger/energietracker/issues/128)), Stromsteuer 2027 bei Preisgarantie | L | — | Planung 3.15, Wünsche im Bau |

### v3.16.0 — Für alle verständlich (Kandidaten, Schnitt in der Planung 3.16)

| Code | Thema | Größe | Abhängigkeit | Auslöser |
|---|---|---|---|---|
| — | **Lange Texte im Stil der neuen Hilfe:** Abschnitte beim ersten Aufruf zu, Suche oben, Kacheln | M–L | Hilfe v3.14 | Wunsch des Maintainers 2026-11 |
| N1028 | `ConsumptionService.php` in kleinere Dienste aufteilen, byte-gleich belegt, vor dem neuen Anlauf der Prognose | L | N1027 | Ideenrunde 2026-11-18 |
| — | **Prognose der Wärmepumpe und der PV nach dem Wetter, neuer Anlauf** (#38): Heizgrenze statt zweitem Term, nicht stationäre Grundlast, neues Maß für den Monatsfehler; Schalter `HeatPumpWeather`, `PvWeatherModel` | L | N1028, Daten aus #38 | Vorstudie 2026-11-18 |
| — | **Home Assistant:** Kosten als eigene Statistik (Menge aus Home Assistant mal Preis aus der App) | M | F1048 | Planung 2026-12-09 |
| — | **Umzug-Vorlagen** für verbreitete Dateiformate, je Vorlage mit echter Datei | S–M | Umzug-Mechanik (v3.15) | Planung 2026-12-09 |
| — | **PV-Einspeisung bei „Reicht mein Abschlag?“** ([#132](https://github.com/Bingerminger/energietracker/issues/132)): eigene Zeile in der Übersicht, nur mit Abschlagsplan, Richtung umgekehrt wie beim Bezug | S | Abschlagsplan (#128, v3.15) | Discussion #126, 2026-12-25 |
| — | **Solarthermie als eigene Art** ([#161](https://github.com/Bingerminger/energietracker/issues/161)): reine Wärmeerzeugung wie die PV-Erzeugung, ohne Verträge, Kosten, Heizmodell und Hinweis „Stand steht“; offen: Schätzung des gesparten Brennstoffs | M | — | Discussion #133, 2026-12-29 |
| — | **Gruppenvertrag ohne allgemeinen Arbeitspreis** ([#163](https://github.com/Bingerminger/energietracker/issues/163), Fehler): Die Maske verlangt ihn auch dann, wenn jeder Zähler der Gruppe einen eigenen Preis hat; künftig braucht jeder Zähler einen eigenen Preis oder den allgemeinen | S | — | Issue #163, 2026-12-30 |
| — | **Reihenfolge der Zähler selbst festlegen** ([#165](https://github.com/Bingerminger/energietracker/issues/165)): eine Reihenfolge für das ganze Haus, auch quer über die Verbrauchsarten, beim Erfassen und in den Auswahllisten; ändert nur die Anzeige | M | — | Discussion #164, 2026-12-31 |
| — | **Sprung zum Zähler** ([#166](https://github.com/Bingerminger/energietracker/issues/166), Fehler): klappt auch, wenn die App schon offen ist; Rückfrage, bevor eingetippte Stände verloren gehen | S | — | Discussion #164, 2027-01-01 |
| — | **v4.0.0 vorbereiten:** Konzept „Mehrere Objekte“ und Umfrage in Discussions → Polls | S | — | Planung 2026-10-28 |

### Länder-Release (ohne Nummer)

| Code | Thema | Größe | Abhängigkeit | Auslöser |
|---|---|---|---|---|
| F1042 | **Länderprofile Österreich und Schweiz** ([#80](https://github.com/Bingerminger/energietracker/issues/80)): Österreich voll (Verträge, Fristen, Teilbeträge, Preisbestandteile; neues Stromgesetz ElWG), Schweiz nur Verbrauch, Preise, Akonto und Saldo (keine freie Lieferantenwahl für Haushalte); Prüfungen ohne Land ausdrücklich „nur Deutschland“ | M–L | N1027 | **Jemand aus AT/CH testet mit einer eigenen Rechnung** |
| — | **Anleitungen in weiteren Sprachen** ([#79](https://github.com/Bingerminger/energietracker/issues/79)): Doku-Kern (Erste Schritte, Einrichtung, Anwendungsfälle) für fr/it/es/pt/nl mit Quell-Hash, kommt mit weiteren Ländern (FR, NL, GB, ES) | M–L | N1019 | Entscheidung 2026-12-09 |

> **Sprach-Wellen 2+** (cs, uk, pl, el, tr, hr, sr, sl, fi, no, da, lv, et, hu, bg, ro …)
> sind bewusst zurückgestellt (User-Entscheidung 2026-06-10) und werden
> bedarfsgetrieben in weiteren MINOR-Releases nachgereicht — je ~2–4 Sprachen,
> gleiche Methode (Katalog aus en.json, Parität-/Platzhalter-Check, in
> languages.json registrieren). Eine neue Sprache braucht keinen Code mehr.

### v4.0.0 — Mehrere Objekte

| Code (vorläufig) | Thema | Größe | Abhängigkeit | Auslöser |
|---|---|---|---|---|
| F10xx | **Mehrere Immobilien und kleine Verwaltungen** (2026-10-28): mehrere Objekte mit Einheiten in einer Installation, Rollen je Objekt, Nebenkosten- und Heizkostenabrechnung als Vermieter, Aufteilung des CO₂-Preises; Schemaschritt (Major). Vorher Konzept und eine Umfrage in Discussions → Polls | XL | v3.1.0 Mietverhältnisse (F1008) | Planung 2026-10-28 |

### Mit Auslöser oder laufend

| Code (vorläufig) | Thema | Größe | Abhängigkeit | Auslöser |
|---|---|---|---|---|
| — | **MiSpeL rechnen:** Speicher und bidirektionale Ladepunkte mit Netz- und Solarstrom; Abgrenzungsoption je Viertelstunde aus den Messwerten der Kaskade, Pauschaloption bis 30 kWp mit einem Zähler; Grundlage sind die Viertelstundenwerte aus v3.3.0 | L | v3.9.0 Messkonzepte, F1021 | GitHub #40, 2026-10-26; Auslöser: EU-Genehmigung der Pauschaloption oder Ende der Übergangszeit am 30.09.2027 |
| — | Prüfung in einem laufenden Home Assistant (Benachrichtigungen, IMAP-Weg für Post per E-Mail), danach HA-App ohne `stage: experimental` und mit Anzeigename (`X-Remote-User-Display-Name`) | S | v3.9.0 Home Assistant | Patch-Pool v3.5.0, Bekannte Grenzen v3.9.0 |
| — | Anleitungen live prüfen: LM Studio, Unraid, openHAB (Ollama ist seit v3.5.1 live geprüft) | S | — | Patch-Pool v3.1.0 |
| — | Strompreispauschale 2028 nach der Destatis-Veröffentlichung Ende September 2027 eintragen (jährlicher Punkt „Jahreswerte“ in der Release-Prüfliste) | S | — | Patch-Pool v3.5.0 |
| — | Verzeichnisse und App-Stores (awesome-selfhosted, Unraid Community Apps, Umbrel, CasaOS, YunoHost), Vergleichsseite, Beiträge in Foren; jeweils Entwurf zur Freigabe | S je Eintrag | — | Planung 2026-10-28 |
| — | **Bezug nach einem neuen Speicher, Zähler vor einer neuen Wallbox:** in v3.13 gebaut, Schalter aus (`DeviceArrival`), bis dahin Hinweis mit Zäsur-Vorschlag; offene Wege: die Ladung in der Kaskade zwischen Wärmepumpe und Netz teilen, das Laden der Wallbox aus der Sonne | M | v3.13 Speicher und Wallbox | Prüfung in v3.13 nicht bestanden (2026-11-12); Ziel-Release offen |
| N1030 | **Sicherheit laufend:** Image-Scan auswerten, `cosign verify` als Prüfschritt, Abhängigkeiten der Images | S je Runde | — | Ideenrunde 2026-11-18 |
| N1031 | **Abhängigkeiten gegenprüfen:** Home Assistant erscheint jeden Monat. Je Release die Hinweise für Integrationen und Apps lesen, die Farm gegen die aktuelle Version, die nächste Beta und die Mindestversion (heute 2026.3) laufen lassen, Mindestversion und Doku nachziehen; dazu PHP, Basis-Images, evcc, Open-Meteo und Marketplace. Ab v3.14 (HA 2026.11 und Beta 2026.12) | S je Monat | Farm, HA-App, Integration | Maintainer 2026-11-18 |
| N1011 | **API-Versionierung** (`/api/v1/…`) | M | — | Nur bei einem echten Bruch der API-Kompatibilität (etwa mit v4.0.0) |
| — | **Rücknahme von KI-Einträgen** im Verlauf (heute lehnt „Rückgängig“ sie mit `409` ab); so nicht baubar, offen | M | F1037 | Entscheidung 2026-11-10, Stand 2026-11-18 |
| — | **Weitere lokale Modelle messen** (Laufzeit, Treffsicherheit), Empfehlung je Rechnergröße | S | F1037 | Planung v3.12 |

### Ohne Release (Ideenrunde 2026-11-20 und später)

| Code (vorläufig) | Thema | Größe | Abhängigkeit | Auslöser |
|---|---|---|---|---|
| F1041 | **Preisbestandteile nach Rechtsstand:** Stromsteuer, Energiesteuer Gas, CO₂ und Umsatzsteuer je Datum im Länderprofil; Prognose und Saldo passen sich bekannten Änderungen an und prüfen Rechnungsposten | L | N1027 | Stromsteuer 2027 |
| F1043 | **Weitere Länder in Europa** nach Nachfrage, zuerst die Sprachen der App (FR, IT, ES, PT, NL, BE, LU), je Land ein Modul | M–L je Land | F1042 | Ideenrunde 2026-11-18 |
| F1044 | **Nordamerika (USA, Kanada):** Einheiten (therms, Gallonen, °F), monatliche Abrechnung, Net Metering; erst ein Konzept | XL | N1027, Einheiten in der Utilities-SSOT | Ideenrunde 2026-11-18 |
| N1028 | `ConsumptionService.php` in kleinere Dienste aufteilen, byte-gleich belegt (Vorschlag: nach v3.14, vor großen Umbauten der Prognose) | L | — | Ideenrunde 2026-11-18 |
| N1029 | `utility.js` vereinfachen (`rerender`, `balanceCard`), nur zusammen mit einem Umbau der Ansicht | M–L | — | Ideenrunde 2026-11-18 |
| F1046 | **Wechselservice:** (1) ein Angebot gegen den eigenen Verbrauch prüfen (der Posteingang liest das Angebot; Bonus, Preisgarantie, Laufzeit, Grundversorgung), (2) ein vorbefüllter Link zu Vergleichsportalen ohne Datenfluss vor dem Klick, (3) Tarifdaten über eine Schnittstelle nur kostenlos und ohne persönliche Daten, vorher Recherche | M–L | Tarifvergleich v2.3, Posteingang, F1045 | Ideenrunde 2026-11-20 |
| F1047 | **Kalender und To-do in Home Assistant:** Fristen, Abschlagstermine und Stichtage als `calendar`, „Zu tun“ als `todo`; Abhaken wirkt im Energietracker | M | Integration, Schreibschlüssel | Ideenrunde 2026-11-20 |
| F1049 | **Komfort in Home Assistant:** Blueprints (Ablesung übertragen, stehender Stand, Monatsbericht) und Assist über den MCP-Client von HA mit lokalem Modell (Anleitung, Farm) | S–M | F1037, Farm | Ideenrunde 2026-11-20 |
| N1032 | **Diagnose und Reparaturen in Home Assistant:** „Diagnose herunterladen“ ohne Schlüssel, Reparaturmeldungen bei ungültigem Schlüssel oder zu alter Version | S | Integration | Ideenrunde 2026-11-20 |
| F1050 | **Lohnt sich ein dynamischer Tarif?** Die eigenen Viertelstunden gegen freie Börsenpreise (Quelle, Lizenz und Kosten vorher prüfen) | M–L | F1021 Viertelstunden | Ideenrunde 2026-11-20 |
| F1051 | **§ 14a EnWG Modul 1 oder 2** für Wärmepumpe und Wallbox, mit den eigenen Daten gerechnet | M | v3.9 Messkonzepte, N1027 | Ideenrunde 2026-11-20 |
| — | **Vergleichsjahr im Monatsdiagramm wählen, auch witterungsbereinigt** ([#92](https://github.com/Bingerminger/energietracker/issues/92)) | S | F1016 Auswertungen | Rückmeldung im Forum 2026-11-24, Board „Angenommen“ |
| — | **Foto nachträglich an einen gespeicherten Zählerstand hängen** ([#93](https://github.com/Bingerminger/energietracker/issues/93)) | S | Belege | Discussion #91, 2026-11-24, Board „Angenommen“ |
| — | **Verweise ins Leere und doppelte Kennungen:** Felder, die auf Gelöschtes zeigen, verwaiste Rechnungen nach dem Löschen eines Vertrags, doppelte Kennungen in der Datenprüfung; heikel, weil der Import sonst eigene Exporte abweisen könnte | M | — | Vorklärung 2026-11-18 |
| — | **Begriffe in den Übersetzungen prüfen:** Heizgrenze in fr, it, es, pt und nl einheitlich, „HGT-Basistemperatur“, „Snapshot“ in it und nl (Stand nach 3.14 prüfen) | S–M | — | Bekannte Grenze v3.12.0 |

### Seit dem letzten Eingang ausgeliefert (Abgleich 2026-10-28)

Diese Zeilen standen noch im Eingang, sind aber erschienen; die Belege stehen im CHANGELOG:
Wasser im Jahresbericht (v3.7.0), Flexibilität mit eigenen Werten (v3.7.0), § 14a Modul 3 ohne USt
(v3.7.0), englische Screenshots mit englischem Datum (v3.7.0), Zuständig an Zählern und Verträgen
(v3.7.0), Barrierefreiheit der Dialoge mit Prüfung (v3.7.0), Messung mit großen Datenmengen
(v3.7.0), Sichtprüfung in Safari/WebKit (v3.7.0), Posteingang mit Kopfzeile, Codegruppen und
Zwischenständen (v3.7.0, PDF-Wiederholung v3.9.0), Zwischenablesung prüfen (v3.9.0), Auslesen hinter
einem Webserver mit 504 (v3.9.0), Umgebungsname als Abzeichen (v3.9.0, auf DEV, ACC und PROD
gesetzt), Heizgrenze mit unabhängiger Sommer-Referenz (v3.9.0), Auswertungen nach dem Skeptiker-Lauf
(v3.9.0), Saldo-Karte und Werkstatt aus einer Quelle (v3.9.0), Heizgrenze je Zähler (v3.9.0), Personen
ohne Anmeldung (v3.9.0), Werbebilder neu (v3.9.0), Preisbestandteile im Arbeitspreis (v3.9.0),
Dependabot-PRs #22–#26 (v3.2.0).
