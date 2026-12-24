# Aussagen und Belege der Projektseite

Jede Tatsachenbehauptung auf den Seiten trägt eine Kennung (`data-c` im HTML, `c` in
`src/texte.mjs`). Diese Liste sagt je Kennung, was behauptet wird und wo es belegt ist.
`node tools/build.mjs --check` bricht ab, wenn die Seite eine Kennung benutzt, die hier
fehlt, oder hier eine Zeile steht, die keine Seite benutzt.

Pfade ohne Zusatz liegen im Haupt-Repo `Bingerminger/energietracker`, Stand v3.14.0 (geprüft am Stand
`7002182f` vor dem Release, CHANGELOG 3.14.0 als Entwurf; jede Kennung gegen diesen Stand geprüft; PHP 8.4 als
Mindestversion). Die Kennungen zu „Neu in 3.15“ und den Folien, die mit v3.15.0 dazukamen, sind gegen den Zweig
`v3.15` am Stand `8bbcf680` geprüft (CHANGELOG 3.15.0 bis zum Release als Entwurf). Die Texte zu v3.13.0 wurden gegen `760f87e2` geprüft, die zu v3.12.0 und älter
gegen `40b8704d`. „Home-Assistant-App“ ist `energietracker-ha`, „Integration“ ist
`energietracker-integration` (Texte zum Marketplace, ehemals HACS: Stand 2026-11-17, Integration auf dem Branch
`v1.1.0`). Wo ein Test genannt ist, sichert er die Aussage im Code.

## Bilder und Animationen

- **Statische Bilder** holt `node tools/bilder.mjs` aus dem Haupt-Repo (Aufnahmen unter `docs/ui/screenshots/`,
  dunkle Fassungen unter `tools/quellen/dunkel/`), Herkunft je Bild in `assets/img/quellen.json`.
- **Animationen** (seit v3.13.0) nimmt `tools/build-animations.mjs` im Haupt-Repo aus der echten App auf: je Szene
  Deutsch und Englisch, hell und dunkel, Beispielhaushalt „Schaufenster“, Uhr von Server und Browser fest auf einem
  Stichtag. Ergebnis unter `assets/img/anim/` (animiertes WebP, kein GIF, `quellen.json` mit Maßen, Größe und
  Stichtag); das Rückfallbild ist ein Bild desselben Laufs und wird über `tools/bilder.mjs` zu
  `assets/img/screens/<szene>[-dunkel].<lang>.webp`. Den Vorschlag der KI in der Szene `ki` legt das Skript über die
  echte KI-Schnittstelle an (MCP, Schlüssel mit „lesen und vorschlagen“), nicht ein Sprachmodell.
- **Seit v3.14.0** acht Szenen, aufgenommen am Stichtag 2026-12-03: dazu `umzug` und `monate-wetter`. Die Datei im
  Umzug ist erfunden: ein Verlauf im Format des CSV-Downloads von Home Assistant für Strom- und Wasserzähler des
  Schaufensters, gebaut von dessen letzten zwei Ständen aus, mit einem Tag hohen Verbrauchs für die Rückfrage
  (`haVerlauf` in `tools/build-animations.mjs`). Die Server der Aufnahme laufen mit `ET_WEATHER=off`, das Wetter kommt
  aus den Beispieldaten. Die zwei Animationen aus „Neu in 3.13“ (`rueckfrage`, `prognose-strom`) stehen seitdem im
  Slider.
- **Seit v3.15.0** ersetzt `werkstatt-stufen` die Szene `prognose-strom`: die Werkstatt in drei Stufen, wie sie im
  Schaufenster selbst rechnet (Stufe 1, Stufe 2, Stufe 3 mit ihren Vorschlägen und dem Ergebnis), ohne eigene Eingabe;
  am selben Stichtag 2026-12-03 aufgenommen wie die übrigen Szenen, die nicht neu aufgenommen sind. Mit `--nur` trägt
  jeder neue Eintrag in `assets/img/anim/quellen.json` Stichtag und Commit selbst, der Kopf der Datei bleibt.
- **Seit v3.15.0** kommt `dokumente` dazu: Eine erfundene Vertragsbestätigung (das PDF baut `beispielPdf` in
  `tools/build-animations.mjs`, Anbieter und Nummern aus dem Stromvertrag des Schaufensters) wird im Posteingang
  abgelegt, von Hand zugeordnet (die Aufnahme liest nicht aus, es gibt keinen Dienst), am Vertrag abgelegt und unter
  „Dokumente“ mit dem Filter Verbrauchsart wiedergefunden. Im Archiv stehen dazu drei abgelegte Beispieldokumente des
  Schaufensters (`filedShowcase` in `tools/build-personas.mjs`). `werkstatt-stufen` und `dokumente` laufen unter „Neu in
  3.15“ animiert, ihre Folien im Slider zeigen das Rückfallbild; `umzug` und `monate-wetter` aus „Neu in 3.14“ sind
  Folien des Sliders. Regel R12 prüft seitdem auch, dass jede Animation auf einer Seite höchstens einmal animiert läuft.
- **Für das nächste Release** im Haupt-Repo, mit dem Stichtag der Aufnahmen:

  ```bash
  NODE_PATH=<node_modules mit playwright> node tools/build-animations.mjs --heute=JJJJ-MM-TT
  ```

  Das startet eigene Server (Ports 19454 und 19455, `--port=` ändert sie), nimmt alle Szenen auf und ruft danach
  `site/tools/bilder.mjs` und `site/tools/build.mjs` auf. Braucht `php`, `faketime` und `img2webp` (`ffmpeg` nur
  für den Kontaktbogen von `--frames`). Regel R12 in `tools/build.mjs` prüft, dass jede Animation ein WebP mit
  ihrem Rückfallbild ist, keine Datei über 1,5 MB liegt und unter `assets/img/anim/` kein GIF.

## Einstieg

| Kennung | Aussage | Beleg |
|---|---|---|
| `tagline` | Zählerstände rein, Antworten raus. Selbst gehostet, ohne Konto und ohne Datenbank. | `README.de.md` Zeilen 5 bis 7, `README.md` Zeilen 5 bis 7 |
| `wie-abrechnung` | Der Energietracker rechnet Energie- und Wasserkosten so, wie die Abrechnung es tut. | `README.de.md` „Auf einen Blick“ (Saldo „wie auf der Rechnung“), `docs/einstieg/funktionen.md` „Verträge, Abschläge, Abrechnung“ (tagesgenau, Saldo wie die Abrechnung ihn nennt), CHANGELOG 2.8.0 „Rechnen wie die Abrechnung“ |
| `daten-bleiben` | Deine Daten bleiben bei dir: keine Konten, keine Werbung, keine Telemetrie, keine Datenbank, nur JSON-Dateien auf deinem Server. | `README.de.md` „Deine Daten“; Test `tests/unit/Services/OutboundHostsTest.php` (`testOnlyTheListedServicesOpenConnections`, `testTheReadmeNamesThem`) |
| `saldo` | Saldo je Vertrag: gemessen bis zur letzten Ablesung, geschätzt bis heute, erwartet bei der Abrechnung, mit Spanne. | `README.de.md` „Auf einen Blick“ (doc-claim, `ReadmeClaimsTest`), `docs/einstieg/funktionen.md` Abschnitt Saldo (seit v3.10.0). Stand 3.14 geprüft: Liegen im Zeitraum Tage ohne Arbeitspreis, ist der Saldo vorläufig, ohne Spanne und Vorschlag (CHANGELOG 3.14.0 „Tage ohne Preis“, bis 3.14 Kennung `tage-ohne-preis`); die Aussage beschreibt den Regelfall und bleibt |
| `rechnung-pruefen` | „Rechnung prüfen“ rechnet die Versorgerrechnung Abschnitt für Abschnitt nach: Menge, Preis, Verbrauchs- und feste Kosten. | `docs/einstieg/funktionen.md` „Rechnungsprüfung“, `docs/anleitungen/jahresabrechnung.md` |
| `wechsel` | Wechsel mit Wechseltermin aus Vertragsende und Kündigungsfrist, Gewinnschwelle, Rangliste nach den Kosten ab dem zweiten Jahr. | `docs/einstieg/funktionen.md` „Wechseln“ (Wechselentscheidung), CHANGELOG 3.12.0 „Wechselentscheidung ab 2. Jahr“. Stand 3.14 geprüft: In der Grundversorgung ist der Wechseltag seit 3.14.0 zwei Wochen ab heute, ohne letzten Tag zum Kündigen (CHANGELOG 3.14.0 Fixed › „Fristen und Rechte“, bis 3.14 Kennung `grundversorgung`); für die übrigen Verträge gilt die Aussage unverändert |
| `demo-browser` | Die Demo läuft ganz im Browser, ohne Installation. | CHANGELOG 3.12.0 „Bekannte Grenzen“, Absatz HACS („sie läuft ohne Server“); CHANGELOG 3.0.0 (Demo auf GitHub Pages) |
| `bsp-erfunden` | Die Beispielhaushalte und alle Zahlen und Angaben darin sind erfunden. | `docs/anleitungen/anwendungsfaelle.md` „Beispielhaushalte zum Ansehen“ („mit erfundenen Daten“); CHANGELOG 3.12.0 „Schaufenster und Demo: erfundener Absender, Anschriften und Nummern“; Bilder aus `demo-data/` (`docs/entwicklung/screenshots.md`) |
| `uebersicht` | Die Übersicht antwortet zuerst: Was ist zu tun, bekomme ich Geld zurück, mehr oder weniger als im Vorjahr; darunter eine Kachel je Verbrauchsart mit Trend. | CHANGELOG 3.12.0 „Neue Oberfläche“ („Die Übersicht antwortet zuerst“), Bild `docs/assets/promo/screens/uebersicht.de.png` |
| `neu-315` | Neu in 3.15.0: Was können wir sparen? Werkstatt, Dokumente, dynamischer Tarif. | `roadmap.md` Zeile v3.15.0 (Thema „**Was können wir sparen?**“, unter „Für dich“ zuerst die Werkstatt, die Dokumente und der dynamische Tarif); CHANGELOG 3.15.0 Titel und „Kurzfassung“ (erster, vierter und fünfter Punkt; bis zum Release als Entwurf) |
| `handy` | Am Handy eine Leiste mit Übersicht, Zu tun, Erfassen, Verbrauch und Mehr; als App auf dem Home-Bildschirm. | CHANGELOG 3.12.0 „Menü in zwei Bereichen“ („Am iPhone eine Leiste mit Übersicht, Zu tun, ＋, Verbrauch und Mehr“), `docs/einstieg/handy.md` § 2 |
| `arten` | Neun Verbrauchsarten: Gas, Strom, Wasser, Fernwärme, Heizöl, Pellets, PV-Einspeisung, PV-Erzeugung, Heizwärme. | `README.de.md` „Neun Verbrauchsarten“, `src/Config/Utilities.php` (neun Einträge) |
| `sprachen` | Sieben Sprachen: Deutsch, Englisch, Französisch, Italienisch, Spanisch, Portugiesisch, Niederländisch. | `README.de.md` „In sieben Sprachen“, `public/locales/` |

## Haus mit Wärmepumpe, PV, Speicher und E-Auto

| Kennung | Aussage | Beleg |
|---|---|---|
| `messkonzept` | Jeder Vertrag zahlt nur seinen Teil; der Assistent „Messkonzept einrichten“ kennt zwei Zähler nebeneinander, Subzähler dahinter und Kaskade, auch mit Wärmepumpe und HT/NT; er fragt nach dem Aufbau. | CHANGELOG 3.9.0 (Titel „Jeder Vertrag zahlt nur seinen Teil. Messkonzepte …“), `README.de.md` („Messkonzepte mit Wärmepumpe und HT/NT“), `docs/anleitungen/anwendungsfaelle.md` Fall H, Bild `docs/ui/screenshots/messkonzept.png` (Text „deshalb fragt der Assistent nach dem Aufbau“) |
| `viertelstunden` | Viertelstunden aus Home Assistant alle 15 Minuten oder aus Dateien von Netzbetreiber und Wechselrichter. | `docs/anleitungen/home-assistant.md` „Viertelstunden: zusätzlich alle 15 Minuten (v3.3.0)“, `docs/einstieg/funktionen.md` „Zeitreihen aus Portalen“ |
| `flex` | Die Seite Flexibilität rechnet nach, ob Verschieben etwas gebracht hat. | `docs/anleitungen/flexibilitaet.md` Einleitung (seit v3.3.0, je Viertelstunde) |
| `pv` | PV: Einspeisung als Vergütung, Erzeugung, Eigenverbrauch, Autarkiequote, Speicher mit Verlusten, Amortisation. | `docs/einstieg/funktionen.md` „PV“ (seit v3.1.0 Speicher, Amortisation) |
| `jaz` | Jahresarbeitszahl der Wärmepumpe aus Wärmemengen- und Stromzähler, je Monat und für die Heizperiode. | `docs/einstieg/funktionen.md` „Wärmepumpe (v3.1.0)“ |
| `werkstatt-pv` | In Stufe 3 („Investieren“) rechnet die Werkstatt PV-Anlage und Speicher für das ganze Haus durch, im Normaljahr und mit genannten Annahmen. | `docs/anleitungen/was-waere-wenn.md` § 0 (Tabelle, Zeile „3 Investieren“; „Werte mit Herkunft“) und § 6c („Ein Normaljahr“, „Die PV deckt einen Teil“, „Neue PV aus einem Angebot“), Bild `docs/ui/screenshots/prognose.png` (Kacheln „PV-Anlage“ und „Speicher“, Vorschläge mit Speicher). **Neu in 3.15:** bis dahin die Werkstatt je Zähler (CHANGELOG 3.12.0 „PV in der Werkstatt“, Bild `werkstatt-pv.png`, beides mit E91 entfallen) |
| `evcc` | Ladevorgänge aus evcc. | `docs/einstieg/funktionen.md` („Ladevorgänge aus evcc“), `docs/anleitungen/evcc.md` |
| `grenze-wp-wetter` | Die Prognose für Wärmepumpe und PV nach dem Wetter ist seit v3.13 gebaut, bleibt aber aus, bis sie ihre vorab festgelegte Prüfung besteht; sie rechnen weiter wie bisher, die App sagt es dort. Eine Vorstudie zu 3.14 zeigte, dass keiner der Ansätze die vorab festgelegten Ziele sicher erreicht. Keine Ankündigung einer neuen Runde. | CHANGELOG 3.14.0 „Kurzfassung“ (letzter Punkt: „Nicht in 3.14“, die in 3.13 angekündigte neue Runde entfällt) und „Bekannte Grenzen“ (erster Punkt), CHANGELOG 3.13.0 „Gebaut, geprüft, noch aus“, `docs/verstehen/02-strom.md` „Wärmepumpe nach dem Wetter (v3.13.0, noch nicht freigeschaltet)“, `docs/verstehen/12-pv.md` § 12, `roadmap.md` Zeile v3.14.0 („Die Hinweise in der App bleiben, ein neuer Anlauf hat noch kein Release“). **Berichtigt in 3.14:** bis dahin hieß es „mit v3.14 wird sie erneut geprüft“. **Stand 3.15:** bleiben aus, wie in 3.14 (CHANGELOG 3.15.0 „Bekannte Grenzen“); „Neu in 3.15“ sagt nur das und kündigt nichts an |

## Neu in 3.15

| Kennung | Aussage | Beleg |
|---|---|---|
| `dokumente` | Unter „Dokumente“ stehen alle Dokumente an einer Stelle, auch abgelegte und PDFs an Rechnungen, mit Suche, Filtern nach Art, Verbrauchsart, Vertrag, Zähler, Anbieter und Jahr und einem lesbaren Namen aus Art, Anbieter und Datum statt des Dateinamens; der Posteingang zeigt die offenen. | `docs/anleitungen/posteingang.md` „Alle Dokumente (v3.15.0)“ (lesbarer Name, Suchen und filtern, Dateiname unter Einzelheiten), `docs/referenz/api.md` „Dokumente: `GET /api/documents`“; `src/Services/DocumentArchive.php` (`titleOf`, `compose`: Art, Anbieter, Datum, nie der Dateiname), `public/js/lib/documents.js` (`FILTER_KEYS`); Tests `tests/unit/Services/DocumentArchiveTest.php`, `tests/browser-render.test.mjs` („dokumente: das Beispieldokument mit lesbarem Namen …“, „Einzelheiten nennen den Dateinamen“, „Filter im Aufklapper der App“); Animation `dokumente` (Schaufenster mit vier Beispieldokumenten und dem hochgeladenen, Filter Verbrauchsart Strom); CHANGELOG 3.15.0 Added › Dokumente (#124) |
| `dokumente-ablegen` | Ablegen behält Vertrag und Zähler, Löschen fragt nach, wenn ein Dokument irgendwo hängt, und von selbst verschwindet nichts. | `docs/anleitungen/posteingang.md` („Ablegen ohne Übernahme … hält die App die Zuordnung fest“, „Am Vertrag ablegen“, „Löschen (v3.15.0)“, unter „Alle Dokumente“: „Von selbst verschwindet nichts“); Tests `tests/unit/Services/InboxFilingTest.php` (`testAnAssignedDocumentIsNeverDeletedWithoutAsking`, `testTheCleanupKeepsAFileThatAnyRecordStillNames`), `tests/unit/Services/DocumentArchiveTest.php` (`testAPdfOfADeletedBillStaysWithItsReason`); Animation `dokumente` („Am Vertrag ablegen“, danach Vertrag und Zähler unter Einzelheiten); CHANGELOG 3.15.0 (#123, #124) |
| `dyn-tarif` | Unter Wechsel prüfen (Strom, ab „Erfahren“) legt die Karte „Lohnt sich ein dynamischer Tarif?“ jedes dynamische Angebot auf die letzten zwölf vollen Monate, als Spanne mit genannten Annahmen. | `docs/verstehen/02-strom.md` „Lohnt sich das? Die Karte „Lohnt sich ein dynamischer Tarif?“ (v3.15.0)“ (letzte zwölf volle Monate), `docs/referenz/api.md` (`dynamic-tariff-check`: „über die letzten zwölf vollen Monate …, als Spanne“), `docs/referenz/stufen.md` (`level-el-dyn-tariff`, ab Erfahren); Tests `tests/unit/Services/DynamicTariffServiceTest.php`, Node-Suite `tests/dynamic-tariff.test.mjs`; CHANGELOG 3.15.0 (#88) |
| `werkstatt-sicher` | Unter dem Ergebnis in Stufe 3 sagt die Werkstatt, wie sicher es ist: in wie vielen von 100 Fällen sich die Wahl trägt, aus Durchläufen mit anderen Preisen, Arbeitszahl, Wetter und Ertrag. | `docs/anleitungen/was-waere-wenn.md` § 6e „Wie sicher ist das?“ (doc-claim `werkstatt-uncertainty`), `docs/referenz/api.md` (`…/stages/uncertainty`); Tests `tests/unit/Services/ScenarioUncertaintyTest.php`, `ScenarioUncertaintyDocTest`; Rückfallbild `werkstatt-stufen` (Satz „Wie sicher ist das?“ unter dem Ergebnis) |
| `werkstatt-bericht` | Die Werkstatt gibt das Ergebnis als Bericht im PDF aus, mit denselben Zahlen wie die Seite. | `docs/anleitungen/was-waere-wenn.md` § 0 („Bericht als PDF“: „dieselben Zahlen wie auf der Seite“), `docs/referenz/api.md` (`…/stages/report.pdf`); Test `tests/unit/Services/WorkshopReportTest.php` |
| `werkstatt-keine-beratung` | Der Bericht der Werkstatt ist eine Rechnung mit deinen Daten, keine Energieberatung. | Katalog `werkstatt.report.what` („Rechnung mit euren Daten, keine Energieberatung und kein Ersatz für die Planung durch einen Fachbetrieb.“, steht im Bericht); CHANGELOG 3.15.0 „Bekannte Grenzen“ › Werkstatt |
| `para-14a` | Die Karte „§ 14a: Modul 1 oder 2?“ rechnet für Wärmepumpe oder Wallbox nach, ob ein eigener Zählpunkt mit Modul 2 mehr spart als die Pauschale nach Modul 1. | `docs/referenz/api.md` „`GET /api/para14a`: Modul 1 oder 2 (v3.15.0)“ (Wortlaut), Rechnung im Länderkern (`De\DeRules::gridModules`); Tests `tests/unit/Services/Para14aServiceTest.php`, `Para14aCompleteTest`; CHANGELOG 3.15.0 (#89). Die Seite gibt nur wieder, was die App rechnet, keine eigene Rechtsaussage |
| `preiswechsel` | Ändert sich der Preis zwischen zwei Ablesungen, teilt die App die Menge wie die Gasabrechnung: Heizgas nach Gradtagzahlen, alles andere nach Tagen. | `docs/verstehen/00-overview.md` „Mengenaufteilung bei Preisänderung (seit v3.15.0)“ (Wortlaut „Heizgas nach Gradtagzahlen, sonst nach Tagen“, Tabelle je Art); Tests `tests/unit/Services/GasBillPriceChangeTest.php`, `PersonaPriceChangeSplitTest`, `MessyHouseholdSplitTest`; CHANGELOG 3.15.0 (#81) |
| `ha-315` | Mit Home Assistant (Integration 1.3.0): Preise je Zähler für das Energie-Dashboard, Kalender für Fristen und Abschläge und die Listen aus Zu tun zum Abhaken. | `docs/anleitungen/home-assistant.md` „Kosten im Energie-Dashboard (v3.15.0, Integration 1.3.0)“ (doc-claim `dashboard-prices`) und „Kalender und Aufgabenlisten (v3.15.0, Integration 1.3.0)“ (doc-claim `ha-calendar-todo`, Schlüssel „Lesen und abhaken“); Tests `tests/unit/Services/EnergyPriceTest.php`, `tests/unit/Docs/HomeAssistantCalendarTodoDocsTest.php`; CHANGELOG 3.15.0 (#84, #83, #86) |

## Aus 3.14: Einstieg und Folien des Sliders

Die Animationen `umzug` und `monate-wetter` standen in v3.14.0 unter „Neu in 3.14“ und sind seit v3.15.0 Folien des
Sliders („Kann ich meine Stände mitnehmen?“, „Warum hat der Januar mehr Gas?“). Die Demo zieht nicht um; der Sprung der
Folie „Kann ich meine Stände mitnehmen?“ führt in die Anleitung „Umzug“ im Handbuch der Demo. Die übrigen Kennungen von
„Neu in 3.14“ (`neu-314`, `hauszustand`, `erste-schritte-liste`, `neu-anfangen`, `lange-verlaeufe`, `ha-stehend`,
`saldo-vertragsende`, `abschlag-angenommen`, `tage-ohne-preis`, `grundversorgung`) benutzt die Seite seit v3.15.0 nicht
mehr; ihre Belege stehen in CHANGELOG 3.14.0. Die Zeilen unten belegen, was der Einstieg und die Folien weiter sagen.

| Kennung | Aussage | Beleg |
|---|---|---|
| `start-wege` | Der Assistent fragt in sechs Stationen nach Sprache, Zuhause, Daten und Stufe; an der Station „Ansehen oder einrichten“ bietet er „Mein Haus einrichten“ (legt genau die Zähler der gewählten Arten an, bei Pellets und Heizöl mit Tank), „Beispielhaushalt ansehen“ und klein „Leer anfangen“ (ohne Fragen und ohne Zähler); der erste Start legt keine Zähler mehr an. | CHANGELOG 3.14.0 „Kurzfassung“ (erster Punkt), Added › „Neuer Einstieg“; `README.de.md` „Schnellstart“; `docs/einstieg/erste-schritte.md` § 1, `docs/einstieg/einrichtung.md` „Die Schritte“, `docs/einstieg/so-richtest-du-ein.md`; Karte `public/js/lib/onboarding-map.js` (Test „Karte gleich Code“ in `tests/setup-wizard.test.mjs`); Tests `FirstStartWithoutMetersTest`, `HouseholdSetupTest`, Node-Suite `setup-wizard`; Namen gegen den Katalog: `OnboardingNamesDocsTest` |
| `beispiel-verlassen` | Beim Beispielhaushalt bleiben die eigenen Daten unberührt: Vorher sichert die App den Stand, „Verlassen“ führt zum Stand davor oder in ein leeres Haus. | CHANGELOG 3.14.0 Added › „Neuer Einstieg“ (Beispielhaushalt); `docs/einstieg/einrichtung.md` „Ansehen und verlassen“, `docs/einstieg/tutorial-neu-anfangen.md` § 2; Test `DemoLeaveTest` (Sicherung `pre-demo-`, `to: before|empty`) |
| `einstieg-karte` | Der Einstieg hat sechs Stationen mit je einer Frage; unter jeder Wahl steht ein Satz, was sie bewirkt; angelegt wird erst am Schluss; dieselbe Karte steht in der App (Hilfe „So richtest du ein“), in der Doku und hier. | `public/js/lib/onboarding-map.js` (STATIONS, STEPS mit Frage, Antworten und Auswirkung), `public/js/lib/onboarding-map-svg.js`, `tools/build-onboarding-map.mjs --check` (Bilder hier unter `assets/img/einstieg/`, Doku `docs/einstieg/so-richtest-du-ein.md`); Tests `tests/onboarding-map.test.mjs`, „Karte gleich Code“ in `tests/setup-wizard.test.mjs` |
| `du-bist-hier` | In der Hilfe markiert „Du bist hier“ auf der Karte, wo das Haus gerade steht (aus dem Zustand des Hauses); „Wo bin ich?“ im Hauszustand öffnet sie. | `public/js/views/help-map.js` (`hereOf`), Zustand aus `HouseholdService::state`; Test `tests/onboarding-map.test.mjs` Teil C (je Zustand), `tests/onboarding-scenario.test.mjs` |
| `drei-stufen` | Drei Stufen zum eigenen Haus: „Beispielhaushalt wählen“, „Passend zu meinem Zuhause“ (Demo und App) und „Mein Haus einrichten“ (nur in der eigenen Installation). | `public/js/lib/onboarding-map.js` (TRY_STAGES), Startbildschirm der Demo `public/js/components/setup-wizard.js` (`path-demo`, `path-demo-home`); Node-Suite `setup-wizard` (Demo), `tests/onboarding-map.test.mjs` |
| `umzug` | Zähler und Stände kommen aus dem Verlauf von Home Assistant oder aus einer Tabelle einer anderen App in den Haushalt, für mehrere Zähler auf einmal; Verträge entstehen keine, sie legst du danach an. | CHANGELOG 3.14.0 „Kurzfassung“ (erster Punkt), Added › „Umzug aus einer anderen App“ („Verträge entstehen keine“), „Bekannte Grenzen“ › Umzug („Verträge legst du danach an“); `docs/anleitungen/umzug.md` Einleitung und §§ 1 bis 4; Tests `tests/unit/Services/HouseholdImportTest.php`, `tests/unit/Http/HouseholdImportEndpointTest.php`, Node-Suite `tests/umzug.test.mjs`; Animation `umzug` |
| `umzug-vorschau` | Die Vorschau prüft die Stände der Datei mit denselben Rückfragen wie beim Eintippen; vor dem Übernehmen legt die App eine Sicherung an. | CHANGELOG 3.14.0 „Kurzfassung“ (erster Punkt), Added › „Vorschau vor dem Übernehmen“ und „Vorher eine Sicherung“; `docs/anleitungen/umzug.md` §§ 5 und 6; Tests `HouseholdImportTest` (Rückfragen je Zeile, Sicherung `pre-import-…`), `HouseholdImportDocsTest`, Node-Suite `umzug` („Rückfrage wie beim Eintippen“, „Hinweis auf die Sicherung“); Animation `umzug` (Rückfrage „… pro Tag, üblich sind etwa …“, Meldung mit `pre-import-…`) |
| `monate-wetter` | Liegt eine Monatsgrenze zwischen zwei Ablesungen, verteilen Gas, Fernwärme und Heizwärme nach den Gradtagen, die PV nach der Einstrahlung; ein kalter Monat bekommt so mehr Gas als ein milder. Kosten, Saldo und Abrechnungsjahr rechnen weiter nach Tagen, mit der Menge unter „Abgerechnet“. | CHANGELOG 3.14.0 „Kurzfassung“ (dritter Punkt), Added › „Monatswerte nach dem Wetter“; `docs/verstehen/00-overview.md` „Nach dem Wetter verteilt (seit v3.14.0)“ (doc-claim `weather-distribution`); Tests `tests/unit/Services/WeatherDistributionTest.php`, `tests/browser-render.test.mjs` („verteilung: Spalte „Abgerechnet“ mit Legende“); Animation `monate-wetter` (Hauptzähler Gas des Schaufensters, Spalte „Abgerechnet“ und Legende) |

## Aus 3.13, seit 3.14 im Slider

Die Animationen `prognose-strom` und `rueckfrage` standen in v3.13.0 unter „Neu in 3.13“ und sind seit v3.14.0
Folien des Sliders („Was kostet die Wärmepumpe?“, „Habe ich mich vertippt?“). Gegen den Stand 3.14
geprüft; die übrigen Kennungen von „Neu in 3.13“ (`neu-313`, `pruefhaushalt`, `speicher-wallbox-neu`,
`abschlag-rate`, `posteingang-je-eintrag`, `ki-rueckgaengig`) benutzt die Seite nicht mehr. **Seit v3.15.0** ersetzt
`werkstatt-stufen` („Was können wir sparen?“, Kennungen `werkstatt` und `werkstatt-bezahlt` unter „In jedem Haushalt“) die Animation `prognose-strom` (Werkstatt je
Zähler, mit E91 entfallen); ihre Kennungen `htnt-gruppe`, `einspeisung-sonne` und `auszahlungen` benutzt die Seite nicht
mehr (E94).

| Kennung | Aussage | Beleg |
|---|---|---|
| `rueckfrage-wetter` | Die Rückfrage beim Eintragen vergleicht mit der Erwartung nach dem Wetter seit der letzten Ablesung und fragt beim Heizbeginn nicht mehr fälschlich nach einem Tippfehler; ein vergessenes Komma fängt sie weiter. | CHANGELOG 3.13.0 „Kurzfassung“ ([#65]) und „Bekannte Grenzen“ (Rückfrage beim Eintragen), `docs/verstehen/11-zaehlerstaende.md` „Nach dem Wetter (v3.13.0)“ (doc-claim `reading-expectation-example`); Test `tests/unit/Services/ReadingExpectationTest.php`; Animation `rueckfrage`. Stand 3.14: CHANGELOG 3.14.0 Fixed „Rückfrage beim Eintragen“ (frühere Jahre zählen nur noch bei ähnlichem Heizwetter) hält die Aussage enger |
| `posteingang` | Der Posteingang liest Versorgerpost als PDF aus, zeigt zu jedem Wert die Belegstelle und markiert, was nicht passt; übernommen wird erst nach Bestätigung, danach prüft „Rechnung prüfen“ die Rechnung gegen die eigenen Daten. | `docs/anleitungen/posteingang.md` (Belegstelle, Abschnitt „Ausgelesen“, Tabelle der Arten: Rechnung „Übernehmen und prüfen“, „nach der Übernahme läuft Rechnung prüfen von selbst“); Animation `posteingang` |

## Haus mit Gas, Öl oder Pellets

| Kennung | Aussage | Beleg |
|---|---|---|
| `abschlag` | Saldo und erwartete Abrechnung zum Stichtag, dazu ein Vorschlag für den Abschlag. | `docs/einstieg/funktionen.md` „Saldo“ („erwartete Abrechnung am Stichtag und ein Abschlagsvorschlag“). Stand 3.14 geprüft: kein Vorschlag, solange Tage ohne Arbeitspreis im Zeitraum liegen (CHANGELOG 3.14.0 „Tage ohne Preis“); kurze Abschlagspläne zählen die angenommenen Raten (CHANGELOG 3.14.0 Changed › „Abschläge und Verträge“); bis 3.14 die Kennungen `tage-ohne-preis` und `abschlag-angenommen` |
| `heizgrenze` | Heizgradtage vom eigenen Standort, Heizgrenze je Zähler; passt eine andere Heizgrenze deutlich besser, steht es unter Zu tun. | `docs/einstieg/funktionen.md` „Heizgradtage“ (seit v3.9.0), CHANGELOG 3.9.0 (#38) |
| `gas-umrechnung` | Bei Gas die Umrechnung von m³ in kWh über Zustandszahl und Brennwert, mit Stichtagen. | `docs/einstieg/funktionen.md` „Rechnungsprüfung“ (m³ × Zustandszahl × Brennwert), CHANGELOG 2.5.0 „Gas-Umrechnung mit Stichtagen“ (F1012) |
| `tank` | Tankbuch für Öl und Pellets: Bestand aus Lieferungen und Peilständen. | `docs/verstehen/05-heizoel.md` § 3 „Tankbuch“ (seit v2.10.0), Bild `docs/ui/screenshots/heizoel-view.png` (Peilstände). **Geändert in 3.15:** „in der Werkstatt, wann der Tank leer ist“ gestrichen; das zeigte die Werkstatt je Zähler (CHANGELOG 3.12.0 „Heizöl und Pellets in der Werkstatt“), mit E91 entfallen, die Rechnung bleibt am Server (`docs/anleitungen/was-waere-wenn.md` § 6a) |
| `heizungstausch` | Heizungstausch: dieselbe Wärme mit Wärmepumpe oder Pelletheizung, mit genannten, änderbaren Annahmen. | CHANGELOG 3.12.0 „Heizungstausch als zweite Rechnung“; seit 3.15 Stufe 3 der Werkstatt: `docs/anleitungen/was-waere-wenn.md` § 0 (Zeile „3 Investieren“: „was infrage kommt (auch eine Pelletheizung)“, „Werte mit Herkunft“) und § 6c („Heizungstausch auch bei Gas“), Bild `docs/ui/screenshots/prognose.png` (Kacheln „Nur Wärmepumpe“, „Kessel und Wärmepumpe“, „Pelletheizung“) |
| `werkstatt-annahmen` | Jeder Wert der Werkstatt nennt seine Herkunft: gemessen, aus dem eigenen Haus, Richtwert mit Stand, Annahme der App oder eigener Wert; was fehlt, bleibt leer, die App setzt keine eigene Zahl ein. | `docs/anleitungen/was-waere-wenn.md` § 0 „Werte mit Herkunft“ (wörtlich: „gemessen, aus eurem Haus, Richtwert mit Stand, Annahme der App, eigener Wert oder fehlt. Was fehlt, bleibt leer, die App setzt keine eigene Zahl ein“). **Neu in 3.15:** bis dahin „Jede Zahl eines Beispiels … angenommener Beispielwert“ (CHANGELOG 3.12.0), die Beispiele sind mit E91 entfallen |

## Zur Miete

| Kennung | Aussage | Beleg |
|---|---|---|
| `miete-vorauszahlung` | Vorauszahlung gegen die erwarteten Kosten des laufenden Abrechnungszeitraums, passende Vorauszahlung je Monat; eine Hilfsrechnung, keine Nebenkostenabrechnung. | `docs/anleitungen/mieter.md` Einleitung und Kasten, `docs/einstieg/funktionen.md` „Mietverhältnis“; Bild aufgenommen mit v3.12.0, Beispielhaushalt „Ich wohne zur Miete“ (`tools/aufnahme.mjs`) |
| `co2` | CO₂-Kosten teilen: bei eigener Gastherme Anteil des Vermieters mit Anschreiben als PDF, bei Zentralheizung Prüfung der Heizkostenabrechnung. | `docs/anleitungen/co2-aufteilung.md` § 2 „Welcher Fall bist du?“ |
| `miete-fristen` | Fristen für Abrechnung und Einwände im Kalender, Abrechnungen samt PDF an einem Ort. | `docs/anleitungen/mieter.md` Einleitung und § 8, `docs/einstieg/funktionen.md` „Mietverhältnis“ |
| `co2-de` | Die CO₂-Aufteilung gibt es nur für Deutschland, nach dem CO2KostAufG, als Hilfsrechnung ohne Rechtsberatung. | `docs/anleitungen/co2-aufteilung.md` § 1 (Land Deutschland) und Kasten „Eine Hilfsrechnung, keine Rechtsberatung“ |

## Mit Home Assistant

| Kennung | Aussage | Beleg |
|---|---|---|
| `ha-tagline` | Home Assistant misst, der Energietracker rechnet ab; Home Assistant liefert die Stände still im Hintergrund. | `README.de.md` Zeile 5, `docs/anleitungen/home-assistant.md` „Ziel“ |
| `ha-ingest` | Zählerstände kommen täglich oder je Viertelstunde über einen REST-Befehl, geschützt mit einem Schlüssel. | `docs/anleitungen/home-assistant.md` „Überblick“ (API-Token, REST-Command), Schritte 3 und 4, „Viertelstunden“ (v3.3.0) |
| `ha-app` | Als App in Home Assistant OS: Seitenleiste, Anmeldung mit den Benutzern von Home Assistant, Daten in den Sicherungen von Home Assistant. | Home-Assistant-App `README.md`, `docs/anleitungen/home-assistant.md` „Als App in Home Assistant OS“ |
| `integration-sensoren` | Integration für Home Assistant: Sensoren ohne YAML für Zu tun, nächsten Termin, je Zähler Saldo, Verbrauch seit Jahresbeginn, Prognose 12 Monate, Tage seit Ablesung. | Integration `README.md` „Sensors“, CHANGELOG 3.12.0 „HACS-Integration 1.0.0 (F1038)“ (Überschrift von damals), `custom_components/energietracker/manifest.json` (seit 1.0.0) |
| `integration-11` | Die Integration 1.1.0 bringt Bestand und Füllstand von Heizöl und Pellets, Prognose 12 Monate und Prognose Kosten 12 Monate einer Gruppe mit Gruppenvertrag (HT/NT) und für die Einspeisung Bereits ausgezahlt, Noch offen und Offen bei Abrechnung; die neuen Sensoren brauchen Energietracker 3.13.0. | CHANGELOG 3.13.0 Abschnitt Added › „Home Assistant“ (Integration 1.1.0) und „Für bestehende Installationen“; Integration `README.md` „Requirements“ und „Sensors“ |
| `ha-notify` | Fristen und neue Post meldet der Energietracker selbst an Home Assistant. | `docs/anleitungen/home-assistant.md` „Überblick“ Punkt 5 und Schritt 6 (seit v3.9.0) |
| `ha-app-info` | Auf der Info-Seite der App ist „In Seitenleiste anzeigen“ nach der Installation aus; mit „Automatische Updates“ kommt jede neue Version von selbst (Namen in Home Assistant 2026.12, englisch „Show in sidebar“, „Auto update“). | In Home Assistant 2026.12.0 belegt (frisch installierte App aus dem App-Repository, Schalter aus); `docs/anleitungen/home-assistant.md` „Als App in Home Assistant OS“ Schritt 3; Test `HaAppUpdatesDocsTest` (Wortlaut DE/EN, Doku und Seite), `tests/outbound-admin.test.mjs` (Hinweis statt Schalter in der App) |
| `standardliste` | Die Integration steht in der Standardliste des Marketplace (ehemals HACS); im Marketplace (ab Home Assistant 2026.11) und in HACS (2026.3 bis 2026.10) findet die Suche nach „Energietracker“ sie. | hacs/default#13856, zusammengeführt am 2026-11-16 (Eintrag `Bingerminger/energietracker-integration` in `hacs/default` › `integration`); Marketplace ab Home Assistant 2026.11 mit dem Katalog `hacs/default` (Abnahme 2026-11-10); CHANGELOG 3.13.0 Abschnitt Changed › „Betrieb und Doku“; Integration `README.md` „Installation“ |
| `integration-logo` | Das Bild im Abschnitt Home Assistant ist das eigene Logo der Integration, hell und dunkel; kein Logo von Home Assistant, Marketplace oder HACS. | Integration `custom_components/energietracker/brand/logo.png` und `dark_logo.png` (460 × 128), hier als `assets/img/integration-logo.png` und `integration-logo-dunkel.png`, mit pngquant verkleinert (Herkunft in `assets/img/quellen.json`); Entscheidung des Maintainers vom 2026-11-17 (eigenes Logo ja, Logos Dritter nein) |
| `verbindungen` | Verbindungen: Daten holen und Daten geben, je mit Stand; alles freiwillig, ohne Verbindung läuft die App vollständig. | Bild `docs/ui/screenshots/verbindungen.png`, Text in `public/locales/de.json` („Ohne eine einzige Verbindung läuft die App vollständig“), CHANGELOG 3.12.0 „Verbindungen“ |
| `wegweiser` | Der Wegweiser der App zeigt sechs Wege: von Hand, mit Versorgerpost, mit Home Assistant, mit KI lokal, mit KI in der Cloud (experimentell), alles zusammen. | CHANGELOG 3.12.0 „Wegweiser (F1039)“, Schaubilder `docs/ui/wegweiser/*.svg` |

## Deine Rechte als Kunde

| Kennung | Aussage | Beleg |
|---|---|---|
| `rechte-frage` | Der Energietracker liest Verträge, Rechnungen und Abschläge mit einer zweiten Frage: Steht dir hier als Kunde etwas zu? | `docs/verstehen/17-rechte.md` Einleitung (seit v3.11.0) |
| `rechte-sieben` | Sieben Prüfungen nach deutschem Recht, darunter Rechnung zu spät, Abschlag zu hoch, Sonderkündigung nach einer Preiserhöhung, fehlender Bonus. | `docs/verstehen/17-rechte.md` „Auf einen Blick“ (sieben Zeilen), `README.de.md` „Sieben Prüfungen“ |
| `rechte-quelle` | Jeder Hinweis nennt die Vorschrift mit Link und Stand. | `docs/verstehen/17-rechte.md` Einleitung und „Grundsätze“, `docs/einstieg/funktionen.md` „Deine Rechte als Kunde“, Bild `docs/ui/screenshots/rechte-hinweis.png` |
| `rechte-fristen` | Sonderkündigung und Gebührenbescheid stehen 14 Tage vorher unter Zu tun und im Kalender. | `docs/verstehen/17-rechte.md` „Grundsätze“ („Fristen sind Termine“) |
| `briefe` | Briefe als Text und PDF, gefüllt aus deinen Daten, aus festen Bausteinen und nie aus einem Sprachmodell; die App schickt nichts ab. | `docs/verstehen/17-rechte.md` „Grundsätze“ („Vorlagen statt freier Text“), `README.de.md` („als Text und PDF“), CHANGELOG 3.12.0 „Briefe füllen sich aus deinen Daten“, Bild `docs/ui/screenshots/brief-dialog.png` |
| `rechte-kein-rat` | Ein Hinweis, keine Rechtsberatung; die App sagt nie, dass etwas rechtswidrig ist; Hilfe bei Verbraucherzentrale und Schlichtungsstelle Energie. | `docs/verstehen/17-rechte.md` Kasten „Hinweis, keine Rechtsberatung“ |
| `rechtsquellen` | Jede Vorschrift mit Link, Lesedatum und Sicherheit der Aussage; unsichere Regeln nennt die App nie; ein Test hält Seite und Code gleich. | `docs/referenz/rechtsgrundlagen.md` Einleitung und „Status“ (W, S, G, U), `docs/verstehen/17-rechte.md` „Grundsätze“, `src/Config/Rights.php` |
| `rechte-nur-de` | Rechte nur nach deutschem Recht; in anderen Ländern keine Hinweise zu Rechten. | `docs/verstehen/17-rechte.md` „Grundsätze“ („Nur Deutschland“), `docs/referenz/rechtsgrundlagen.md` |
| `grenze-gegenlesen` | Vor jedem Release liest ein Mensch jede Zeile der Rechtsgrundlagen gegen den Wortlaut; für v3.11.0 steht das laut der Seite noch aus. | `docs/referenz/rechtsgrundlagen.md` Absatz „Gegenlesen“ (Zeilen 37 und 38) |

## Mit deiner eigenen KI

| Kennung | Aussage | Beleg |
|---|---|---|
| `ki-frage` | Frag deine KI, wie es um Strom und Gas steht. | `README.de.md` „Auf einen Blick“, erste Zeile |
| `ki-akte` | Die KI ist die Oberfläche, der Energietracker die Akte dahinter: Er rechnet, die KI erzählt. | `docs/anleitungen/ki-assistent.md` Zeilen 13 und 14 (wörtlich) |
| `ki-werkzeuge` | 24 Werkzeuge über MCP; sie rechnen mit denselben Diensten wie die Oberfläche und nennen dieselben Zahlen. | CHANGELOG 3.12.0 „20 Werkzeuge“, 3.15.0 dazu `run_house_scenario`, `get_dynamic_tariff_check`, `get_workshop_stages` und `propose_workshop_scenario`; Tests `ReadmeClaimsTest::testToolCountMatchesTheRegistry`, `McpConsistencyTest` |
| `ki-herkunft` | Jede Zahl mit Herkunft (gemessen, eingetragen, verteilt, angenommen, geschätzt), Geschätztes mit Spanne. | CHANGELOG 3.12.0 „Herkunft je Zahl“ und „Server-Anweisungen“, `docs/verstehen/18-herkunft.md`, Test `McpProvenanceTest` |
| `ki-vorschlag` | Die KI schlägt vor; ab Werk bestätigst du jeden Vorschlag in der App. | `README.de.md` „Auf einen Blick“, CHANGELOG 3.12.0 „Übernahme nur in der App (ab Werk)“, Test `ReadmeClaimsTest::testAiIsOffByDefaultAndProposalsAreConfirmedInTheApp`, `McpApplyInAppTest` |
| `ki-aus` | Ab Werk aus, eigener Schlüssel je Programm. | CHANGELOG 3.12.0 „KI-Schnittstelle ab Werk aus“ und „Eigene Schlüssel für die KI“, `docs/anleitungen/ki-assistent.md` Zeilen 18 und 19 |
| `ki-geprueft` | Geprüft mit Open WebUI und einem lokalen Modell über Ollama; andere Programme und Cloud-Modelle experimentell. | `docs/anleitungen/ki-assistent.md` doc-claim `mcp-tested-with`, Test `ReadmeClaimsTest::testTestedClientsMatchTheGuide` |
| `grenze-ki-nachfrage` | Ob ein anderes Programm vor einer Übernahme nachfragt, ist nicht geprüft; deshalb bestätigst du ab Werk in der App. | CHANGELOG 3.12.0 „Bekannte Grenzen“, erster Punkt |
| `demo-ohne-ki` | Die öffentliche Demo zeigt die KI-Seite, hat aber keine KI-Schnittstelle. | CHANGELOG 3.12.0 „In der App, nur für Verwalter“ (letzter Satz) und „Bekannte Grenzen“, Punkt HACS |
| `mcp-aus` | Die KI-Schnittstelle ist ab Werk aus und nimmt nur Anfragen mit eigenem Schlüssel an. | `README.de.md` „Deine Daten“, letzter Absatz |

## In jedem Haushalt

| Kennung | Aussage | Beleg |
|---|---|---|
| `zutun` | Zu tun sammelt Fristen, Termine, Empfehlungen, Rechte und Post in einer Liste. | CHANGELOG 3.12.0 „Zu tun sammelt alles Offene“ |
| `kalender` | Termine und Fristen als Abo im eigenen Kalender. | `docs/einstieg/funktionen.md` „Kalender-Abo“, `docs/anleitungen/kalender.md` |
| `jahresbericht` | Jahresbericht als PDF für Leser ohne Technikhintergrund, das Wichtigste vorn, je Verbrauchsart eine Seite. | `docs/einstieg/funktionen.md` „Jahresbericht“ (seit v3.4.0) |
| `werkstatt` | Die Werkstatt rechnet in drei Stufen mit deinen Daten: Heute, Sofort sparen ohne Geld und Investieren. | `docs/anleitungen/was-waere-wenn.md` Einleitung und § 0 („Eine Seite, drei Fragen“, Tabelle der Stufen, Hebel von Stufe 2, „Was kommt infrage“ in Stufe 3); Node-Suite `tests/werkstatt-stages.test.mjs`; Bild `docs/ui/screenshots/prognose.png`, Animation `werkstatt-stufen`; `README.de.md` „Auf einen Blick“, fünfte Zeile („Was können wir sparen?“). **Neu in 3.15:** bis dahin „Winter, Dämmung, Raumtemperatur und Tarif“ der Werkstatt je Zähler (dieselbe Zeile, Stand 3.14) |
| `werkstatt-bezahlt` | In Stufe 3 sagt die Werkstatt zu jedem Vorschlag und zur gewählten Investition, nach wie vielen Jahren das Geld wieder drin ist; die Investition zählt gegen Stufe 2, nicht gegen heute. | `docs/anleitungen/was-waere-wenn.md` § 0 („Die Investition zählt gegen Stufe 2, nie gegen heute“, „Bezahlt: „nach 8 Jahren und 6 Monaten““); Katalog `werkstatt.result.paidYears` („Nach **{time}** ist das Geld wieder drin, danach spart ihr wirklich.“); Tests `tests/unit/Services/StagesPhysicsTest.php` (`testPaidFromSavings`), Node-Suite `tests/werkstatt-stages.test.mjs` („Ergebnis: bezahlt nach …“, „Bezahlt: jeder Zustand hat einen Satz“); Animation `werkstatt-stufen` (Schaufenster am 2026-12-03: Speicher 5 kWh, „Nach 8 Jahren und 6 Monaten ist das Geld wieder drin“) |

## Vertrauen

| Kennung | Aussage | Beleg |
|---|---|---|
| `daten-aussen` | Hinaus geht ab Werk nur der Wetterabgleich mit gerundetem Standort, abschaltbar; alles andere schaltest du selbst ein; ein Cloud-Dienst nur ausdrücklich. | `README.de.md` „Deine Daten“ und „Auf einen Blick“ (letzte Zeile), Schaubild `docs/ui/wegweiser/together.de.svg`, Test `OutboundHostsTest` |
| `agpl` | Offener Code unter der GNU AGPL v3.0 oder neuer; zu Hause gehört er dir. | `LICENSE`, `README.de.md` „Lizenz“ |
| `quellcode-laufend` | Unter Einstellungen › System führt ein Link zum Quellcode genau der laufenden Version. | `README.de.md` „Lizenz“, dritter Punkt |
| `signiert` | Seit 3.10.0 ist jedes Image signiert, ohne Schlüssel (cosign), im öffentlichen Transparenzprotokoll. | `SECURITY.md` „Das Image prüfen“, `docs/betrieb/docker.md` „Signatur und Stückliste prüfen (v3.10.0)“ |
| `sbom` | Jedes Image trägt Stückliste und Herkunftsnachweis. | `SECURITY.md` „Das Image prüfen“ (seit 2.6.0) |
| `neubau` | Jeden Dienstag wird das neueste Release neu gebaut und auf bekannte Lücken geprüft. | `SECURITY.md` „Container-Image: Prüfung und Fristen“ |
| `security-melden` | Sicherheitslücken vertraulich über GitHub melden; Eingangsbestätigung binnen 7 Tagen. | `SECURITY.md` „Eine Sicherheitslücke melden“ |
| `tests` | 3.14.0 hat 3.660 Testmethoden; jede neue Regel hat eine Gegenprobe, die sie bricht; Rechenwege von Hand nachgerechnet; jede Zahl im README hängt an einem Test. | CHANGELOG 3.14.0 Abschnitt „Tests“ (vorletzter Punkt: „3.660 Testmethoden (+499)“, „Jede neue Regel hat eine Gegenprobe, die sie bricht“), gezählt wie `ReleaseConsistencyTest` am Stand `9e40d717`; CHANGELOG 3.13.0 „Tests“ („Handrechnung“ beim zweiten unordentlichen Testhaushalt), CHANGELOG 3.12.0 „Tests“ (`ReadmeClaimsTest`). **Berichtigt in 3.14:** 3.13.0 hatte 3.161, nicht 3.163 (Tippfehler) |
| `stabil` | API, CSV-Formate und Backup-Format ändern sich nur additiv; entfernt wird erst mit neuer Hauptversion nach Ankündigung. | `README.de.md` „Stand“ |
| `roadmap-takt` | Ein Release hat ein Thema, erscheint, wenn es fertig und geprüft ist, in der Regel nach ein bis drei Wochen. | `roadmap.md` „Als Nächstes“ |
| `ideen-bewertet` | Vor jedem Release werden Ideen nach Nutzen für viele, Nähe zur Rechnung, Aufwand und Datenschutz bewertet; angenommene bekommen einen Milestone, abgelehnte eine Begründung. | `roadmap.md` „Wünsche und Fehler melden“ |
| `grenzen-changelog` | Seit 3.7.0 nennt jedes Release im CHANGELOG „Bekannte Grenzen“; die Roadmap sagt, was bewusst nicht geplant ist. | `CHANGELOG.md`: Abschnitte „Bekannte Grenzen“ in 3.7.0, 3.9.0, 3.10.0, 3.10.1, 3.11.0, 3.12.0, 3.13.0 und 3.14.0 (eine 3.8.0 gibt es nicht); `roadmap.md` „Bewusst nicht geplant“ |
| `grenze-verteilung` | Monate nach dem Wetter gibt es für Gas, Fernwärme, Heizwärme und PV; Strom (auch der einer Wärmepumpe) und Wasser verteilt die App zwischen zwei Ablesungen weiter gleichmäßig. | CHANGELOG 3.14.0 Added › „Monatswerte nach dem Wetter“ („Strom, Wasser, Heizöl, Pellets und Verbrauch je Zeitraum bleiben gleichmäßig“) und „Bekannte Grenzen“ (zweiter Punkt); `docs/verstehen/00-overview.md` „Nach dem Wetter verteilt (seit v3.14.0)“ (doc-claim `weather-distribution`); Test `WeatherDistributionTest` |
| `aussen-wetter` | Wetterabgleich mit Open-Meteo: ab Werk an, abschaltbar, Standort auf rund 1 km gerundet, einmal am Tag; nach einem Fehler ein neuer Versuch. | `README.de.md` „Deine Daten“ („beim täglichen Wetterabgleich … gerundete Standort, abschaltbar“); CHANGELOG 3.14.0 Changed › „Betrieb und Doku“ („Wetterabgleich nach einem Fehler: … wartet eine Stunde, bei weiteren Fehlern doppelt so lang, höchstens einen Tag“) und Added › „Wetterabruf“ (Rückzug bei HTTP 429, `ET_WEATHER=off` sperrt jeden Abruf); Tests `WeatherRetryTest`, `WeatherSwitchTest`. **Berichtigt in 3.14:** bis dahin nur „einmal am Tag“; seit 3.14.0 versucht der Abgleich es nach einem Fehler früher erneut |
| `aussen-ort` | Ortssuche bei Open-Meteo nur, wenn du sie benutzt; hinaus geht der gesuchte Ort. | `README.de.md` „Deine Daten“ („bei der Ortssuche, wenn du sie benutzt“). Dass dabei der Suchbegriff übertragen wird, folgt aus der Funktion und steht dort nicht wörtlich. |
| `aussen-version` | Hinweis auf neue Versionen: du schaltest ihn ein; einmal am Tag wird GitHub nach der neuesten Versionsnummer gefragt. | `README.de.md` „Wege, die du selbst einschaltest“, letzter Punkt |
| `aussen-smard` | Börsenstrompreise von SMARD nur auf Knopfdruck; dabei geht nichts von dir hinaus. | `README.de.md` „Wege, die du selbst einschaltest“ |
| `aussen-heimnetz` | Texterkennung, evcc und Home Assistant nur, wenn du sie einträgst, an deine eigenen Dienste im Heimnetz. | `README.de.md` „Wege, die du selbst einschaltest“, erste drei Punkte |
| `aussen-cloud` | Auslesen in der Cloud ist aus, bis ein Verwalter es einschaltet; dann gehen Dokumente an den gewählten Dienst; experimentell. | `README.de.md` „Deine Daten“, Absatz „Auslesen in der Cloud ist aus“ |
| `vendored` | Schriften, Chart.js und PDF.js liegen im Repository, nichts kommt zur Laufzeit von einem CDN. | `README.de.md` „Deine Daten“ (letzter Satz), `CREDITS.md` („nothing is loaded from a CDN at runtime“) |
| `laender` | Länderprofile für acht weitere Länder setzen Währung, Formate und Wetter; dort keine Effizienzklassen, keine Währungsumrechnung; fachlich in Deutschland zu Hause. | `README.de.md` „Länder und Annahmen“ (neun Länderprofile einschließlich Deutschland) |
| `grenze-iphone` | iPhone und iPad im Testbrowser mit WebKit geprüft, nicht auf einem echten Gerät. | CHANGELOG 3.12.0 „Bekannte Grenzen“, Punkt Oberfläche |

## Installieren

| Kennung | Aussage | Beleg |
|---|---|---|
| `image-gleich` | Überall läuft dasselbe Programm; die App für Home Assistant nutzt dasselbe Image wie Docker. | Home-Assistant-App `README.md` („runs the regular multi-arch image“), `docs/anleitungen/home-assistant.md` („dasselbe Image wie der Docker-Betrieb“) |
| `multiarch` | Das Image gibt es für amd64 und arm64. | `README.de.md` Abzeichen „Docker: amd64 und arm64“, `docs/betrieb/docker.md` „Synology Container Manager“ („das Image ist Multi-Arch“) |
| `install-docker` | `docker run` wie angegeben, `http://localhost:8080` öffnen; danach der Assistent (Kennungen `start-wege`, `beispiel-verlassen`). | `README.de.md` „Schnellstart“ |
| `install-ha` | Repository hinzufügen (ein Klick oder Einstellungen › Apps › ⋮ › Repositories), installieren und starten, in der Seitenleiste öffnen; wer zuerst öffnet, verwaltet. | `docs/anleitungen/home-assistant.md` „Als App in Home Assistant OS“, „Installieren“, Home-Assistant-App `README.md` |
| `install-integration` | Sensoren über die Integration: im Marketplace (ehemals HACS) nach „Energietracker“ suchen und installieren; in Home Assistant 2026.3 bis 2026.10 heißt der Weg HACS, ebenfalls über die Suche; der Knopf öffnet sie in Home Assistant. | Integration `README.md` „Installation“ (zuerst die Suche im Marketplace, ein Satz zu HACS für 2026.3 bis 2026.10), `hacs.json` (`homeassistant`: `2026.3.0`); Abnahme 2026-11-10 in Home Assistant 2026.11.1 (Marketplace bietet v1.0.1 an, `hacs_repository` leitet auf den Marketplace um) |
| `install-nas` | Synology: Container Manager, Projekt › Erstellen, Ordner und `docker-compose.yml`, Projekt starten, `http://<NAS-Adresse>:8080`. | `docs/betrieb/docker.md` „Synology Container Manager“ |
| `nas-vorlagen` | Vorlagen für Unraid, CasaOS und Umbrel liegen bei; die Unraid-Vorlage ist gegen Format und Image geprüft, auf einem echten Server nicht ausprobiert. | `docs/betrieb/docker.md` „Unraid“ (Kasten „Wie geprüft“), „CasaOS und ZimaOS“, „Umbrel“; `deploy/` |
| `install-web` | Apache oder nginx mit PHP ab 8.4, ohne Composer; `.htaccess` bzw. `docker/nginx.conf`; Schreibrecht auf `data/`. | `docs/betrieb/installation.md` §§ 1 und 3, `docs/betrieb/webserver.md`, `README.de.md` („Ohne Docker genügt PHP ab 8.4“), CHANGELOG 3.13.0 „Für bestehende Installationen“ („PHP 8.4 ist jetzt die Mindestversion“) |
| `anmeldung` | Ohne Anmeldung kann jeder, der die App erreicht, alles lesen und ändern; im Heimnetz in Ordnung, vor Zugriff von außen einschalten. | `README.de.md` Warnkasten unter „Schnellstart“ |

## Vorhaben und Mitmachen

| Kennung | Aussage | Beleg |
|---|---|---|
| `offen` | Code, Handbuch, Roadmap und jede Änderung sind öffentlich. | öffentliche Repositories auf GitHub, `CHANGELOG.md`, `roadmap.md`, `docs/` |
| `repo-main` | Hauptrepo: die App mit Handbuch auf Deutsch und Englisch, Roadmap und CHANGELOG, AGPL-3.0-or-later. | `README.de.md`, `docs/README.md`, `docs/en/README.md`, `LICENSE` |
| `repo-ha` | Die App für Home Assistant nutzt dasselbe Image wie Docker; ihre Version ist die des Energietrackers. | Home-Assistant-App `README.md` |
| `repo-integration` | Die Integration für Home Assistant liest nur stabile Schnittstellen; ein neues Release des Energietrackers braucht kein neues der Integration. | Integration `README.md` „Versions“ |
| `unabhaengig` | Unabhängig: keine Firma dahinter, keine Werbung, kein Cloud-Konto. | `README.de.md` „Unterstützen“ |
| `freizeit` | Der Energietracker wird in der Freizeit gepflegt. | `SECURITY.md` „Eine Sicherheitslücke melden“ |
| `stern` | Ein Stern auf GitHub hilft, wie Fehlermeldungen und Weitersagen. | `README.de.md` „Unterstützen“ |
| `stern-integration` | Der Marketplace (ehemals HACS) zeigt die Sterne des Repositorys der Integration, nicht die des Energietrackers. | Marketplace in Home Assistant 2026.11, Suche nach „Energietracker“ und Detailansicht der Integration: Angezeigt werden die Sterne von `Bingerminger/energietracker-integration`, nicht die des Hauptrepos (gesehen 2026-11-19); `README.md` „Support“, `README.de.md` „Unterstützen“ |
| `ideen` | Ideen unter Discussions › Ideas, mit Daumen hoch für bestehende Ideen. | `roadmap.md` „Wünsche und Fehler melden“, `README.de.md` („Ideen mit Abstimmung“) |
| `fehler-melden` | Fehler als Issue mit Version, Schritten und erfundenem Beispiel statt echter Rechnungen. | `roadmap.md` „Wünsche und Fehler melden“ |
| `mitwirken` | Pull Requests sind willkommen; eine neue Sprache ist vor allem Übersetzung. | `README.de.md` „Mitwirken“, `CONTRIBUTING.de.md` |
| `unterstuetzen` | Unterstützen ganz freiwillig über buymeacoffee.com/bingerminger. | `README.de.md` „Unterstützen“ |

## Die Seite selbst

| Kennung | Aussage | Beleg |
|---|---|---|
| `seite-selbst` | Die Seite lädt nichts von fremden Servern, setzt keine Cookies, zählt keine Besuche; Schriften, Bilder und Skripte liegen auf ihr selbst; ausgeliefert von GitHub Pages. | `tools/build.mjs --check` (Regel R1: keine Ressource von außen, `seite.js` ohne Serverzugriff und ohne `document.cookie`), `assets/seite.js`, Einstellungen des Repos (Pages aus `main`) |
| `marken` | Produktnamen nur zur Beschreibung, keine Verbindung zu den Inhabern. | `TRADEMARKS.md` („purely descriptive … no connection“) |
| `schrift` | Schrift DM Sans und DM Mono unter der SIL Open Font License 1.1. | `CREDITS.md`, `assets/fonts/OFL.txt` |

## Überarbeitung: Wertversprechen, Ablauf, Slider, Nutzen

| Kennung | Aussage | Beleg |
|---|---|---|
| `wertversprechen` | Deine Energiekosten im Griff: Abschlag, Rechnung, Wechsel und Rechte. | Zusammenfassung der hier belegten Funktionen `saldo`, `abschlag`, `rechnung-pruefen`, `wechsel`, `rechte-sieben`; darüber hinaus keine eigene Behauptung |
| `agpl-kostenlos` | Kostenlos, offener Code (AGPL): nutzen, verändern und weitergeben ohne Konto und ohne Gebühr. | `README.de.md` „Lizenz“ („kostenlos nutzen, verändern, weitergeben, ohne Bedingungen, ohne Konto, ohne Gebühr“), `LICENSE` |
| `ohne-gewinn` | Ein privates Projekt ohne Gewinnabsicht. | Auskunft des Maintainers vom 2026-11-10 im Auftrag zur Projektseite („keine Gewinnabsichten“); `README.de.md` „Unterstützen“ (keine Firma dahinter, keine Werbung) |
| `kuendigung-erinnerung` | Der Energietracker sagt rechtzeitig, was ansteht: Erinnerung an Kündigungsfristen bis zum letzten Kündigungstag. | `docs/einstieg/funktionen.md` „Kündigungsfristen … Erinnerung in drei Stufen bis zum letzten Kündigungstag“. Stand 3.14 geprüft: In der Grundversorgung gibt es seit 3.14.0 keinen letzten Kündigungstag mehr (zwei Wochen zu jedem Tag, CHANGELOG 3.14.0 Fixed › „Fristen und Rechte“, bis 3.14 Kennung `grundversorgung`); ist ein Ende eingetragen, erinnert die App daran (`docs/verstehen/00-overview.md`, doc-claim `basic-supply-notice`) |
| `eingabe-wege` | Stände von Hand, per CSV, als PDF aus der Versorgerpost oder automatisch aus Home Assistant. | `README.de.md` „Für wen“, Zeile Zählerstände („von Hand, per CSV, aus der Versorgerpost oder von Home Assistant“), `docs/anleitungen/posteingang.md` |
| `vertrag-tagesgenau` | Gerechnet wird mit dem Vertrag auf den Tag genau. | `docs/einstieg/funktionen.md` „Verträge … tagesgenau: Ein Wechsel oder eine Preisänderung zur Monatsmitte gilt ab ihrem Tag“ |
| `wetter` | Mit dem Wetter am eigenen Ort; jeder Monat gegen seine Erwartung bei diesem Wetter. | `docs/einstieg/funktionen.md` „Temperaturen automatisch von Open-Meteo für den eigenen Standort“ und „Heizgradtage … Wetterbereinigung“ |
| `prognose` | Prognose bis zu 24 Monate voraus, mit Unsicherheitsband und den dann gültigen Preisen; bis zur Abrechnung. | `docs/einstieg/funktionen.md` „Prognose über bis zu 24 Monate mit Unsicherheitsband (80 % der Jahre), Kosten je Monat aus dem dann gültigen Tarif“ |
| `zaesur` | Die Auswertung misst die Wirkung einer Sanierung je Gradtag und sagt, ob sie statistisch belegt ist. | `docs/einstieg/funktionen.md` „Zäsur … Vorher/Nachher-Kennzahl je Gradtag, mit Aussage, ob sie statistisch belegt ist“, Bild `docs/ui/screenshots/analyse.png` |
| `kennzahlen` | Kennzahlen: Effizienz in kWh je m² mit Klasse, Einordnung als Ampel, Bestand in den Tanks. | `docs/einstieg/funktionen.md` „Effizienz“ und „Einordnung … als Ampel“, CHANGELOG 3.12.0 „Auswertungen › Kennzahlen“ |
| `sparen-belegbar` | Keine erfundenen Sparbeträge, du siehst deine eigenen Zahlen. | `README.de.md` „Auf einen Blick“, Zeile „Sparen, wo es belegbar ist“ |
| `abschlag-brief` | Ist der Abschlag deutlich zu hoch, gibt es den Antrag als Brief (Strom, Gas, Fernwärme). | `docs/verstehen/17-rechte.md` „Auf einen Blick“, Zeile „Abschlag deutlich zu hoch“ (Antrag auf Abschlagsanpassung), CHANGELOG 3.12.0 „Brief schreiben am Vertrag“ |
| `demo-routen` | Die Sprünge führen in den genannten Beispielhaushalt und die genannte Ansicht der Demo. | `public/js/lib/demo-mode.js` (`?persona=`, `?lang=`; Haushalte `mieterin`, `etw-fernwaerme`, `eigenheim-klassisch`, `eigenheim-modern`, `showcase`), `public/js/router.js` `ROUTES` (jede verlinkte Ansicht steht dort), Stufe Experte ab Werk in der Demo (`public/js/lib/levels.js`); `#/utility/strom`, `#/tenancy`, `#/bill-check`, `#/tariffs`, `#/forecast`, `#/todo?art=rights`, `#/connections/ai?mcp=value` am 2026-11-10 in v3.12.0 lokal geöffnet; seit v3.13.0 dazu `#/utility/gas?view=balance` (Sicht `balance` in `public/js/views/utility.js`) und `#/inbox`; seit v3.14.0 `#/utility/gas?view=months` (Sicht `months`, ab Erfahren, in der Demo Experte) und `#/zaehlerstaende` (Folie „Habe ich mich vertippt?“); seit v3.15.0 `#/documents` (Folie „Wo finde ich das Schreiben wieder?“ und „Neues in der Demo ansehen“; der Abzug der Demo holt `/api/documents` und jedes Dokument des Posteingangs samt PDF, `tools/build-demo.mjs`) und `#/help/doc/anleitungen/umzug.md` bzw. `#/help/doc/en/anleitungen/umzug.md` (Folie „Kann ich meine Stände mitnehmen?“, das Handbuch gehört seit v3.4.0 zur Demo; die Demo selbst zieht nicht um, `renderMoveCard` in `public/js/views/settings-data.js`). Im Schaufenster zeigt `#/utility/gas?view=months` am Stichtag 2026-12-03 beim Hauptzähler die Spalte „Abgerechnet“ (8 von 10 Monaten 2026 nach dem Wetter verteilt, geprüft mit eigenem Server und Animation `monate-wetter`) |

## Alle Energieträger

| Kennung | Aussage | Beleg |
|---|---|---|
| `art-gas` | Gas: m³ in kWh nach Stichtagen, Rechnung prüfen, Wetter herausgerechnet. | `docs/verstehen/01-gas.md` „Umrechnungsfaktoren mit Stichtagen“, „Rechnungsprüfung“; `docs/einstieg/funktionen.md` „Wetterbereinigung“ |
| `art-strom` | Strom: HT/NT, Wärmepumpe und Wallbox, steuerbare Verbraucher, dynamische Tarife. | `docs/verstehen/02-strom.md` „Hoch- und Niedertarif“, „Steuerbare Verbraucher“, „Dynamische Tarife“, „Wallbox und Dienstwagen“ |
| `art-wasser` | Wasser: Trinkwasser, Schmutzwasser und Niederschlag, Garten- und Warmwasserzähler. | `docs/verstehen/03-wasser.md` „Drei-Komponenten-Tarif“, „Rollen: Kalt, Warm, Garten“ |
| `art-fernwaerme` | Fernwärme: Leistungs- und Messpreis wie auf der Rechnung, Rechnung prüfen. | `docs/verstehen/04-fernwaerme.md` „Feste Kosten: Leistungs- und Messpreis“, `docs/einstieg/funktionen.md` „Rechnungsprüfung für Gas, Strom, Wasser und Fernwärme“ |
| `art-heizoel` | Heizöl: Tankbuch aus Lieferungen und Peilständen, Bestand über das Jahr. | `docs/verstehen/05-heizoel.md` „Tankbuch“, „Tank-Bestandskurve“ |
| `art-pellets` | Pellets: wie Heizöl, in Kilogramm, die Lieferrechnung ist der Vertrag. | `docs/verstehen/06-pellets.md` §§ 1 und 2 |
| `art-pv-einspeisung` | PV-Einspeisung: Vergütung je Abrechnungsjahr, Gutschriften des Direktvermarkters. | CHANGELOG 3.12.0 „PV-Einspeisung je Abrechnungsjahr“, `docs/verstehen/12-pv.md` § 11 |
| `art-pv-erzeugung` | PV-Erzeugung: Eigenverbrauch, Autarkie, Speicher, Balkonkraftwerk, Amortisation. | `docs/verstehen/12-pv.md` §§ 4, 7, 8, 9 |
| `art-waerme` | Heizwärme: Verbrauchsinfo des Messdienstes, Warmwasser, Jahresarbeitszahl der Wärmepumpe. | `docs/verstehen/15-waerme.md` §§ 2, 6, 7, `docs/anleitungen/mieter.md` § 3 |

## Home Assistant und Häufige Fragen

| Kennung | Aussage | Beleg |
|---|---|---|
| `ha-vorlagen` | Unter Verbindungen › Home Assistant stehen die Vorlagen zum Kopieren. | `docs/anleitungen/home-assistant.md` „Überblick“ („unter Verbindungen → Home Assistant vorbereiten, inkl. Copy-&-Paste-YAML“) |
| `integration-voraussetzung` | Die Integration braucht den Energietracker ab 3.9.0 und Home Assistant ab 2026.3. | Integration `README.md` „Requirements“, `hacs.json` (`homeassistant`: `2026.3.0`) |
| `ki-cloud-kosten` | Wer eine KI in der Cloud anbindet, zahlt dort womöglich deren Anbieter. | `docs/anleitungen/ki-assistent.md` („Ein Modell in der Cloud … dort können Kosten entstehen“) |
| `backup` | Backup als Datei. | `README.de.md` „Für wen“ („CSV und JSON-Backup, keine Datenbank“) |
| `vertrag-eintragen` | Vertrag und Preise trägst du selbst ein oder übernimmst sie aus der Rechnung. | `README.de.md` „Für wen“, Zeile Kosten; CHANGELOG 3.9.0 (Vertrag aus der Rechnung) |
| `kein-versorger` | Eine Verbindung zum Versorger braucht es nicht. | `README.de.md` „Deine Daten“ (vollständige Liste der Verbindungen nach außen, kein Versorger darunter), Test `OutboundHostsTest` |
| `ki-kein-nachteil` | Wer keine KI nutzt, hat keinen Nachteil. | `docs/anleitungen/ki-assistent.md` „Die Grenzen“ (wörtlich) |
| `posteingang-dienst` | Für das Auslesen der Versorgerpost trägst du einen eigenen Dienst ein. | `README.de.md` „Wege, die du selbst einschaltest“ (eigener Texterkennungsdienst im Heimnetz) und „Auslesen in der Cloud ist aus“ |
| `json-ld` | Maschinenlesbare Beschreibung (schema.org SoftwareApplication): Name, Version 3.14.0, Lizenz AGPL, kostenlos, sieben Sprachen, Docker amd64/arm64, Home Assistant OS, PHP ab 8.4, Releases, Handbuch, Autor als GitHub-Konto. | `VERSION`, `LICENSE`, Kennungen `agpl-kostenlos`, `sprachen`, `multiarch`, `ha-app`, `install-web`, `pseudonym`; ohne Zählung oder Verweis auf Dienste Dritter |

## Über das Projekt und Datenschutz

| Kennung | Aussage | Beleg |
|---|---|---|
| `pseudonym` | Entwickelt und gepflegt von Bingerminger auf GitHub. | Konto `github.com/Bingerminger` (Inhaber der drei Repositories), Autor der Commits |
| `kontakt-github` | Kontakt über GitHub: Discussions, Issues, vertraulich über Security Advisories. | `README.de.md` „Hilfe und Gemeinschaft“, `SECURITY.md` „Eine Sicherheitslücke melden“, CHANGELOG 3.12.0 („Gemeldet wird nur über GitHub“) |
| `impressum` | Impressum nach § 18 Abs. 1 MStV: Name und Anschrift des Anbieters (Zustellanschrift c/o), auf der Seite „Über“, von jeder Seite über „Impressum“ in der Fußzeile erreichbar. | Angabe des Anbieters (2026-11-10); § 18 Abs. 1 MStV (Name und Anschrift, leicht erkennbar, unmittelbar erreichbar, ständig verfügbar); Fußzeile in `src/seiten.mjs` |
| `verantwortlich` | Verantwortlich für die Projektseite ist der Anbieter aus dem Impressum. | Kennung `impressum`; die Seite gehört zum Konto `github.com/Bingerminger` (Repository `Bingerminger.github.io`) |
| `seite-speicher` | Im Browser merkt sich die Seite nur die Wahl der Darstellung und ob der Sprachhinweis geschlossen wurde. | `assets/seite.js` (einzige Schlüssel `projektseite.thema` und `projektseite.sprache`, nur `localStorage`), Kopf jeder Seite (liest nur `projektseite.thema`), Check R1 (kein `document.cookie`) |
| `github-pages-log` | GitHub Pages protokolliert beim Aufruf die IP-Adresse zur Sicherheit, auch ohne Anmeldung. | docs.github.com, „About GitHub Pages“, Abschnitt „Data collection“ (abgerufen 2026-11-10) |
| `links-aussen` | Links nach außen führen zu GitHub, zur Demo, zu Home Assistant und zu buymeacoffee; erst beim Anklicken gelten deren Regeln. | Seiten selbst (alle fremden Adressen stehen nur in Links), Check R1 (nichts wird von außen geladen) |

## Alle Funktionen (seit 3.14)

Der Abschnitt entsteht aus der Funktionsliste des Haupt-Repos: Quelle `docs/referenz/funktionen.json`, Erzeuger
`tools/build-funktionen.mjs` (schreibt `src/funktionen.mjs` dieser Seite; `--check` in der CI des Haupt-Repos hält sie
aktuell). Je Gruppe des Menüs steht eine Kennung. Der Beleg ist für alle derselbe Test
`tests/unit/Docs/FunktionslisteTest.php`: Jede Zeile nennt Datei und Symbol im Code, jedes Werkzeug der KI kommt vor,
die Version steht mit Stichwort im CHANGELOG. Er belegt, dass es Werkzeug und Symbol gibt, nicht den Wortlaut jedes Satzes.

| Kennung | Aussage | Beleg |
|---|---|---|
| `fl-liste` | Die Liste nennt jede Funktion der App in den Gruppen des Menüs. | `docs/referenz/funktionen.json`; `FunktionslisteTest::testEveryControllerAndViewIsNamedAndEveryLevelAnchorAssigned` (jeder Controller und jede Ansicht steht in einem Beleg) |
| `fl-ki` | So viele Funktionen kann ein KI-Assistent über die KI-Schnittstelle nutzen. | Summe aus der Quelle; `FunktionslisteTest::testEveryTickForTheAiNamesAToolPromptOrResourceThatExists`, `testEveryToolPromptAndResourceAppearsInAFunction`, `testProposeNamesAWriteToolAndReadNone` |
| `fl-ha` | So viele Funktionen spielen mit Home Assistant zusammen. | Summe aus der Quelle; `FunktionslisteTest::testTheWaysToHomeAssistantRunOverEndpointsOfTheApp`, Belege der Wege in Integration und Home-Assistant-App |
| `fl-anbindungen` | So viele Funktionen haben eine weitere Anbindung. | Summe aus der Quelle; `FunktionslisteTest::testEveryReferenceExistsInTheCode` (Belege der Anbindungen) |
| `fl-uebersicht` | Funktionen der Gruppe Übersicht mit ihren drei Spalten. | Quelle, Gruppe `uebersicht`; `FunktionslisteTest` |
| `fl-zutun` | Funktionen der Gruppe Zu tun mit ihren drei Spalten. | Quelle, Gruppe `zutun`; `FunktionslisteTest` |
| `fl-zaehlerstaende` | Funktionen der Gruppe Zählerstände mit ihren drei Spalten. | Quelle, Gruppe `zaehlerstaende`; `FunktionslisteTest` |
| `fl-posteingang` | Funktionen der Gruppe Posteingang mit ihren drei Spalten. | Quelle, Gruppe `posteingang`; `FunktionslisteTest` |
| `fl-verbrauch` | Funktionen der Gruppe Verbrauch mit ihren drei Spalten. | Quelle, Gruppe `verbrauch`; `FunktionslisteTest` |
| `fl-kosten` | Funktionen der Gruppe Kosten & Verträge mit ihren drei Spalten. | Quelle, Gruppe `kosten`; `FunktionslisteTest` |
| `fl-auswertungen` | Funktionen der Gruppe Auswertungen mit ihren drei Spalten. | Quelle, Gruppe `auswertungen`; `FunktionslisteTest` |
| `fl-haushalt` | Funktionen der Gruppe Haushalt mit ihren drei Spalten. | Quelle, Gruppe `haushalt`; `FunktionslisteTest` |
| `fl-verbindungen` | Funktionen der Gruppe Verbindungen mit ihren drei Spalten. | Quelle, Gruppe `verbindungen`; `FunktionslisteTest` |
| `fl-einstellungen` | Funktionen der Gruppe Einstellungen mit ihren drei Spalten. | Quelle, Gruppe `einstellungen`; `FunktionslisteTest` |
| `fl-hilfe` | Funktionen der Gruppe Hilfe und Einstieg mit ihren drei Spalten. | Quelle, Gruppe `hilfe`; `FunktionslisteTest` |

## Demohaus (seit dem Demohaus zu 3.14)

„Demo-Repo“ ist `Bingerminger/energietracker-demo` am Stand `132ce57`; „README“ meint dort `README.de.md`
(deutsch) und `README.md` (englisch), Abschnitte hier mit beiden Überschriften. Die deutsche Startseite in Home
Assistant kommt aus `examples/dashboard.de.yaml` der Integration am Stand `6efcc76` (im Demo-Repo
`versions.env`, `DASHBOARD_REF`). Bilder und Film nimmt `tools/film.mjs` aus dem laufenden Demohaus auf (`bilder` bei
jedem Release, `aufnehmen` und `schneiden` nur bei geänderten Szenen, `pruefen`); Herkunft der Bilder in
`assets/img/quellen.json` (`tools/quellen/demohaus/`), Film (nur MP4, H.264) mit Dauer, Größe, Codec und den Versionen
des Demohauses in `assets/film/quellen.json`. Regel R13 in `tools/build.mjs` prüft den Film.

Stände beim Veröffentlichen des Demohauses 3.15.0 am 2026-12-24 gesetzt; bei jedem Release des Demohauses auf den neuen Stand heben und
prüfen, ob die README-Überschriften unten noch stimmen.

| Kennung | Aussage | Beleg |
|---|---|---|
| `demohaus` | Ein Befehl baut ein fertig eingerichtetes Haus: der Energietracker im Zusammenspiel mit Home Assistant (mit der Integration „Energietracker“) und evcc. | Demo-README Kopf („Ein Befehl, ein fertig eingerichtetes Haus: der Energietracker im Zusammenspiel mit Home Assistant und evcc“ / „One command, a fully set-up house“), „Energietracker im Zusammenspiel“ / „Energietracker, all together“ (Tabelle der Teile); Skript `demohaus` (`up`), `compose.yml`, `versions.env` (Integration als Release-ZIP mit Prüfsumme) |
| `demohaus-haushalt` | Ein erfundener Haushalt mit Wärmepumpe, PV mit Speicher, Wallbox mit E-Auto, Haushaltsstrom und Wasser, mit denselben Zahlen in jedem Teil, ohne eigene Daten. | Demo-README Kopf („Ohne eigene Daten“), „Energietracker im Zusammenspiel“ („Ein Haushalt, überall dieselben Zahlen“), „Grenzen“ / „Limits“ („Erfundene Daten“); Haupt-Repo `demo-data/demohaus/` (Persona „demohaus“, `tools/build-personas.mjs`) und `tools/demohaus.mjs`; Kennung `bsp-erfunden` |
| `demohaus-check` | Saldo, Monatsmengen und Ladevorgänge stimmen in Energietracker, Home Assistant und evcc überein; `./demohaus check` prüft das. | Demo-README „Energietracker im Zusammenspiel“ (Tabelle „Verglichen / mit“), „Was geprüft wird“ / „What is checked“; Haupt-Repo `tools/demohaus.mjs` `pruefen`, Test `tests/demohaus.test.mjs`; Lauf „Demohaus“ 51679779545 auf `132ce57` am 2026-12-24 (Linux x86_64 und arm64) |
| `demohaus-dashboard` | Die Startseite in Home Assistant entsteht aus der Dashboard-Vorlage der Integration: Zu tun, nächster Termin, je Verbrauchsart Saldo, Verbrauch und Prognose. | Demo-README „Energietracker im Zusammenspiel“ (Home Assistant: Startseite „Demohaus“, Integration: „die Startseite kommt aus ihrer Dashboard-Vorlage“), „Versionen“ / „Versions“ (Dashboard-Vorlagen über einen Commit mit Prüfsumme); Demo-Repo `einrichter/main.mjs`; Integration `examples/dashboard.yaml` und `examples/dashboard.de.yaml` @ `6efcc76`; Bild `demohaus-start` |
| `demohaus-seitenleiste` | Der Energietracker steht in Home Assistant als Seite in der Seitenleiste, mit Verträgen, Abschlägen und Prognose. | Demo-README „Energietracker im Zusammenspiel“ („Energietracker in der Seitenleiste“; Energietracker: Verträge, Abschläge, Saldo, Prognose), „Grenzen“ („steht als Webseite in der Seitenleiste“); Demo-Repo `einrichter/main.mjs`; Bild `demohaus-seitenleiste` |
| `demohaus-energie` | Das Energie-Dashboard nutzt Statistik aus denselben Zählerständen, mit Kosten. | Demo-README „Energietracker im Zusammenspiel“ („Energie-Dashboard mit drei Jahren Statistik und Kosten“); Demo-Repo `einrichter/main.mjs` (Statistik aus `tools/demohaus.mjs`), `einrichter/lib/kosten.mjs`; Bild `demohaus-energie` |
| `demohaus-evcc` | evcc lädt den Dienstwagen mit Sonne; der Energietracker holt die Ladevorgänge ab. | Demo-README „Energietracker im Zusammenspiel“ (evcc: Ladepunkt „Garage“ mit dem Dienstwagen), „Was du durchspielen kannst“ („Lädt das Auto mit Sonne?“), „Für Bilder und Filme“ / „For pictures and films“ (`--film`: klarer Mittag, rund 6 kW, das E-Auto lädt mit Sonne); Demo-Repo `einrichter/evcc/evcc.yaml`; Bild und Filmszene mit `--film`; Haupt-Repo `public/js/views/utility.js` (Karte „Ladevorgänge aus evcc“) |
| `demohaus-start` | Drei Befehle (holen, wechseln, `./demohaus up`); am Ende stehen Adressen und Zugänge im Terminal; der erste Start dauert wegen des Downloads einige Minuten, jeder weitere rund eine Minute. | Demo-README Kopf (dieselben drei Befehle, deutsch mit `--sprache de`; „Der erste Start dauert wegen des Downloads einige Minuten, jeder weitere rund eine Minute“), „Zugänge“ / „Logins“ („`up` gibt jede Adresse mit ihrem Zugang aus“) |
| `demohaus-abbau` | `./demohaus down --alles` entfernt Container, Daten, Netz und Zugänge. | Demo-README „Befehle“ / „Commands“, „Abbauen“ / „Tearing down“; Skript `demohaus` `down --alles` |
| `demohaus-sprachen` | Deutsch oder Englisch mit `--sprache de` oder `--sprache en`; ohne die Option die Sprache des Systems. | Demo-README Kopf, „Befehle“ / „Commands“ (Option `--sprache`: ohne sie die Sprache des Systems, Deutsch bei `LANG=de*`, sonst Englisch) |
| `demohaus-voraussetzungen` | Docker mit Compose v2, Linux (x86_64, arm64) oder macOS mit Apple-Chip; mindestens 2 GB Arbeitsspeicher für Docker (das Haus rund 0,6 GB), rund 5 GB Platz; der erste Start lädt rund 0,8 GB. | Demo-README „Voraussetzungen“ / „Requirements“ (Tabelle System, Docker, Arbeitsspeicher, Platz); Skript `demohaus` (Vorprüfung) |
| `demohaus-ci` | Geprüft auf Linux x86_64 und arm64 und auf macOS mit Apple-Chip. | Demo-README „Versionen“ (die CI baut das ganze Haus unter Linux, x86_64 und arm64), „Entwicklung“ / „Development“ (Workflow: Deutsch auf x86_64, Englisch auf arm64); Lauf „Demohaus“ 51679779545 auf `132ce57` am 2026-12-24 (Linux x86_64 und arm64); Aufbau auf einem Mac mit Apple-Chip (Docker Desktop) am 2026-12-24 |
| `demohaus-sicher` | Nur auf 127.0.0.1, Zugänge bei jedem Aufbau zufällig, Home Assistant und evcc ohne Weg ins Internet, das eigene Home Assistant unberührt. | Demo-README „Sicherheit“ / „Security“ („Nur auf 127.0.0.1“, „Home Assistant und evcc ohne Weg nach außen“, „Keine Daten von dir“), „Zugänge“ / „Logins“ (Passwörter je Haus zufällig, `.env` mit Rechten 600); `compose.yml` (Netz `haus` mit `internal: true`) |
| `demohaus-grenzen` | Home Assistant läuft im Demohaus als Container, also ohne Apps; der Energietracker steht als Seite in der Seitenleiste; in Home Assistant OS kommt er als App. | Demo-README „Grenzen“ / „Limits“ („Keine App für Home Assistant OS“); Haupt-Repo `docs/anleitungen/home-assistant.md` „Als App in Home Assistant OS“ |
| `demohaus-release` | Das Demohaus trägt die Nummer des Energietracker-Release. | Demo-README „Versionen“ / „Versions“ („Das Demohaus trägt die Nummer des Energietracker-Release“), `versions.env` (`DEMOHAUS_VERSION` = `ET_VERSION`) |
| `repo-demo` | Das Demohaus-Repo bringt Home Assistant mit der Integration, den Energietracker und evcc mit einem Befehl zusammen, an einem erfundenen Haushalt. | Demo-README Kopf, „Warum es das Demohaus gibt“ / „Why the demo house exists“, „Energietracker im Zusammenspiel“; Kennungen `demohaus`, `demohaus-haushalt` |
| `film-demohaus` | Der Film ist im laufenden Demohaus aufgenommen, ohne Ton, mit kurzen Einblendungen; er zeigt Home Assistant mit Saldo, Zu tun und Termin, evcc beim Laden mit Sonne, im Energietracker die Ladevorgänge mit Sonnenanteil und Kosten, Saldo und Prognose, die Wärmepumpe nach dem Wetter mit Jahresarbeitszahl, Sonne, Speicher und Netz, eine Frist mit Kündigungsbrief, zum Schluss `./demohaus up`. | `tools/film.mjs` (Szenen, Einblendungen, Schnitt), `assets/film/quellen.json` (Dauer, Größe, Codec, ohne Ton, Versionen und Tag der Aufnahme); Demo-README „Für Bilder und Filme“; Ansichten der App: Ladevorgänge aus evcc und Ladestrom-Nachweis (`public/js/views/utility.js`), Saldo (Kennung `saldo`), witterungsbereinigt und Jahresarbeitszahl (`heatPump`), Energiefluss (`pvFlow`), Kündigungsbrief (`public/js/components/letter-dialog.js`) |
