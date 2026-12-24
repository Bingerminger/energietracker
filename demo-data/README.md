# Beispieldaten

**Deutsch** · [English](#sample-data-english)

Erfundene Verbrauchsdaten eines Einfamilienhauses in Leipzig, gedacht zum
Ausprobieren, für die Screenshots der Doku und als Grundlage der Tests. Alle acht
Verbrauchsarten sind aktiv. Seit v3.2.0 heißt dieser Haushalt im
Einrichtungsassistenten „Schaufenster“; daneben gibt es vier kleinere
[Beispielhaushalte je Persona](#beispielhaushalte-je-persona-v320).

| Verbrauchsart | Zähler | Zeitraum | Verträge | Besonderes |
|---|---|---|---|---|
| Gas | Hauptzähler | Ablesungen 01/2023 – 03/2026 | 4 und 2 Angebote für 2027 | **Zählertausch** am 01.10.2024, **Zäsur** „Dachdämmung“ am 01.08.2024, 4 Brennwert-Zeiträume, Sonderzahlungen (Rückzahlung, Abschlagszahlung) |
| Strom | Hauptzähler (Zählwerk 1.8.0), seit 04/2025 Wärmepumpe mit Doppeltarifzähler (1.8.1, 1.8.2) dahinter | 01/2023 – 03/2026 | 4 und 2 Angebote für 2027, Wärmepumpentarif als Gruppenvertrag | Anbieterwechsel, Neukundenbonus, Rest-Abrechnung am Hauptzähler (v3.9.0) |
| Wasser | Hauptzähler und Gartenzähler | 01/2023 – 03/2026 | 4 | zwei Zähler einer Art |
| Fernwärme | ein Zähler | 01/2023 – 01/2026 | 1 | |
| Heizöl | Heizöltank Keller | Lieferungen 2023 – 2025 | — | Tankbuch mit Peilstand |
| Holzpellets | Pelletlager | Lieferungen 2023 – 2025 | — | |
| PV-Einspeisung | ein Zähler (Zählwerk 2.8.0) | 04/2023 – 05/2026 | 1 (Einspeisevergütung) | |
| PV-Erzeugung | ein Zähler | 04/2023 – 05/2026 | — | Autarkie und Eigenverbrauch |

Dazu Tagestemperaturen für Leipzig vom 01.01.2023 bis 30.06.2026 und sechs
Termine. Die Anbieter- und Namen sind Beispiele; es sind keine echten Verträge.

Seit v3.14.0 außerdem das **Klimanormal** für Leipzig (`climate_normal.json`):
dreißig Jahre Tagesmittel und Einstrahlung von [Open-Meteo](https://open-meteo.com/),
1996 bis 2025, unter [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
- „Beispielhaushalt ansehen“ übernimmt es, für jeden Beispielhaushalt.
- Eine Kopie dieses Verzeichnisses als Datenordner liest es direkt.
- So holt kein Wetterabgleich die dreißig Jahre selbst. Es wird jährlich erneuert.
- Die erfundenen Temperaturen sind kälter als dieses Normal; witterungsbereinigt
  liegt der Heizverbrauch der Beispieldaten deshalb unter dem gemessenen.

Seit v3.5.0 (N1026) außerdem: drei Termine mit Zuständigkeit (Anna, Paul), zwei
erfasste Versorgerrechnungen (Strom 2023 als Schlussrechnung, Fernwärme 2025),
der Verlauf „Erledigt“ (`activity`) und ein Abrechnungsstichtag Strom relativ
zu heute (`demo_align`), so dass die App immer eine Jahresabrechnung als
„erwartet“ zeigt. Diese Ergänzungen schreibt `tools/build-personas.mjs` (s. u.)
in das Backup und in die Verzeichnisform (`reminders.json`, `activity.json`,
`strom/bills.json`, `fernwaerme/bills.json`); alles andere bleibt byte-gleich.
Seit v3.9.0 (Messkonzepte) hängt hinter dem Hauptzähler Strom eine
Hybrid-Wärmepumpe mit eigenem Doppeltarifzähler (Zählergruppe „Wärmepumpe
(HT/NT)“, Gruppenvertrag mit Preis je Zählwerk). Der Vertrag des Hauptzählers
rechnet ab ihrem Vertragsbeginn nur den Rest; die Stände des Hauptzählers
bleiben (er misst sie mit). `build-personas.mjs` schreibt das in Backup und
Verzeichnisform (`strom/meters.json`, `strom/readings.json`,
`strom/contracts.json`, neu `strom/meter_groups.json`, Zählwerk an
`pv_einspeisung/meters.json`). Die Vorschau des Assistenten „Messkonzept“ für
diesen Aufbau rechnet die Demo vor (`concepts-<lang>.json`).
Viertelstunden für den Tagesfilm hat das Schaufenster bewusst nicht — die hat
der Beispielhaushalt „Eigenheim modern“.
Seit v3.11.0 („Deine Rechte als Kunde“) außerdem: Der laufende Stromvertrag ist
ein Sondervertrag mit angekündigter Erhöhung des Arbeitspreises, die Wassergebühren
2024 kamen als Gebührenbescheid (Rechtsbehelf Widerspruch; die Abrechnung 2025 fehlt
weiter bewusst), und der Wasservertrag
2024 ist bis Mitte 2025 eingetragen, obwohl ab 2025 der Folgevertrag gilt (Verträge
widersprechen sich). `demo_align.price_change_days_ahead` und
`demo_align.fee_notice_days_ago` halten beide Fristen relativ zu heute (zwölf Tage
bis zur Preisänderung, Bescheid zehn Tage alt): Die App zeigt immer eine
Sonderkündigung und einen Widerspruch mit laufender Frist, je mit Brief. Die
Pages-Demo rechnet den ersten Entwurf jedes Briefs vor (`letters-<lang>.json`).
`build-personas.mjs` schreibt das in Backup und Verzeichnisform
(`strom/contracts.json`, `wasser/contracts.json`, `wasser/bills.json`).

## Verwenden

- **In der App:** „Beispielhaushalt ansehen“ auf dem Startbildschirm oder der
  leeren Übersicht, dann „Schaufenster“; sonst Einstellungen →
  Daten und Sicherung → „Beispielhaushalt ansehen“. Vorher legt die App einen
  Snapshot des jetzigen Stands an; zurück geht es über „Verlassen“ in der
  Leiste unten.
- **Als Backup-Datei:** [`energietracker-demo-backup.json`](energietracker-demo-backup.json)
  über Einstellungen → Daten → „Backup importieren…“.
- **Nebenher, ohne die eigenen Daten anzufassen:** eine Kopie als eigenes
  Datenverzeichnis starten —

  ```bash
  cp -R demo-data /tmp/etdata
  ET_DATA_DIR=/tmp/etdata php -S 127.0.0.1:8080 router.php
  ```

Die Dateien tragen das Schema 1.1.0; beim ersten Start hebt der Migrator sie auf
den aktuellen Stand — das ist Absicht und prüft nebenbei die Migration.

## Beispielhaushalte je Persona *(v3.2.0)*

Unter [`personas/`](personas/) liegen fünf Haushalte, wie sie die Wahl
„Beispielhaushalt ansehen“ und die öffentliche Demo zeigen
([Einrichten und Nutzungsstufen](../docs/einstieg/einrichtung.md#2-die-beispielhaushalte)):

| Datei | Haushalt | Verbrauchsarten | Besonderes |
|---|---|---|---|
| `personas/mieterin.json` | Mietwohnung, 62 m², eine Person | Strom, Heizwärme, Wasser | Heizwärme als Monatswerte der Verbrauchsinfo, Kalt- und Warmwasserzähler, Mietverhältnis mit zwei Nebenkostenabrechnungen; Strom mit Anbieterwechsel, zwei Versorgerrechnungen, Verlängerung läuft weiter, ihre Jahresabrechnung ist erwartet |
| `personas/etw-fernwaerme.json` | Eigentumswohnung, 85 m², zwei Personen | Strom, Fernwärme | Fernwärmevertrag mit Leistungs- und Messpreis, Jahresrechnungen 2024 und 2025; Strom mit zwei Anbieterwechseln (Schlussrechnungen erfasst), jetzt unbefristet mit Mindestlaufzeit und Preisgarantie, Abrechnung erwartet |
| `personas/eigenheim-klassisch.json` | Einfamilienhaus, 140 m², vier Personen | Gas, Strom, Wasser | Gasvertragswechsel, Sonderzahlungen, Zäsur „Hydraulischer Abgleich“, Gartenzähler als Subzähler; Rechnungen für Gas, Strom und Wasser, Gas-Jahresabrechnung überfällig; seit v3.6.0 Einliegerwohnung mit Doppeltarifzähler (HT/NT) als Zählergruppe mit Gruppenvertrag, stillgelegter Zähler, Home-Assistant-Alias, geschätzte Ablesung |
| `personas/wohnung-balkonkraftwerk.json` | *(v3.15.0)* Mietwohnung, 58 m², zwei Personen | Strom, PV-Erzeugung | Balkonkraftwerk 800 VA seit April 2025 ohne Einspeisezähler, Erzeugung als Tagesstände aus Home Assistant (Messsteckdose), Anschaffungspreis, angenommener Eigenverbrauch aus dem Stundenmodell des Generators (Wahrheit in `tests/fixtures/plug-in-truth/`), Zäsur „Balkonkraftwerk in Betrieb“ am Stromzähler; Strom mit Anbieterwechsel, Schluss- und Jahresrechnung, Vertrag läuft weiter |
| `personas/eigenheim-modern.json` | Einfamilienhaus, 150 m², vier Personen | Strom, PV-Einspeisung, PV-Erzeugung, Heizwärme | Wärmepumpe mit eigenem Tarif (§ 14a EnWG, Modul 1, gekündigt zum 30.09.2026, Folgevertrag), PV 9,8 kWp, Speicher 10 kWh, Wallbox mit Ladevorgängen aus evcc, dynamischer Tarif als Angebot; Viertelstunden für den Tagesfilm |

Seit v3.5.0 (N1026) zeigen alle vier dazu den Verlauf „Erledigt“ mit
erfundenen Personen (von Hand erledigt, automatisch mit Grund, eine
ausgeblendete Empfehlung, ein zurückgenommener Eintrag), ein bis drei Termine
mit Zuständigkeit (`assignee`, nie `assignee_id` — die Demo hat keine
Anmeldung) und lückenlose Folgeverträge. Beim Laden wandert der Verlauf zu
Terminen mit den Terminen; im Eigentums- und im klassischen Haus legt
`demo_align` den Abrechnungsstichtag relativ zu heute, damit „Abrechnung
erwartet“ immer zu sehen ist. „Eigenheim modern“ hat Viertelstunden für ganz
2025 (Netzbezug, Wärmepumpe, Wallbox, Erzeugung, Einspeisung, Speicher und
Börsenpreis, jede Viertelstunde stimmig, zwischen zwei Ablesungen genau die
Differenz der Stände); beim Laden kommen die letzten zwei bis drei Monate bis
gestern dazu, Tag für Tag aus demselben Kalendertag des Vorjahres.

- **Format** wie ein Export (Backup-Format 3.0) mit allen Töpfen aller
  Verbrauchsarten, auch leeren — ein Import ersetzt so den ganzen Haushalt.
- **Zeitraum:** drei Jahre bis zum Exportstand des Schaufensters; beim Laden
  schreibt die App Stände, Monatswerte und Temperaturen bis heute fort.
  Standort und Temperaturen teilen sich alle mit dem Schaufenster.
- **Erfunden:** alle Namen und Anbieter; die Marktlokations-IDs sind
  synthetisch.
- **Laden:** über „Beispielhaushalt ansehen“ (Startbildschirm, leere Übersicht
  oder Einstellungen → Für dich → „Neu einrichten“) oder mit
  `POST /api/demo/import` und `{"persona": "mieterin", "force": true}`. Das
  Docker-Image enthält die Dateien.

Die Persona-Dateien pflegt niemand von Hand: [`tools/build-personas.mjs`](../tools/build-personas.mjs)
erzeugt sie aus einem Tagesmodell mit festem Zufallsstartwert — Heizen nach
den Heizgradtagen der Demo-Temperaturen, Strom mit Jahreszeitenverlauf, PV
nach Monat und Wetter, Speicher als Tagesbilanz, Viertelstunden aus Sonnenlauf
und Lastgang so verteilt, dass die Tagessummen bleiben. Abrechnungen,
Rechnungen, Sonderzahlungen und Ladevorgänge rechnet das Skript aus denselben
Ständen nach wie die App, damit „Rechnung prüfen“ passt. Jeder Lauf schreibt
dieselben Dateien.

```bash
node tools/build-personas.mjs           # schreibt demo-data/personas/<id>.json und die Ergänzungen des Schaufensters
node tools/build-personas.mjs --check   # vergleicht nur, Exit 1 bei Abweichung
```

Neue Texte (Namen, Notizen, Termine, Verlauf) brauchen einen Eintrag in
[`translations.json`](translations.json); das Skript nennt fehlende. Der Test
`PersonaDemoTest` spielt jede Datei wie ein Backup ein und prüft, dass jeder
Zähler rechnet; `PersonaUseCasesTest` prüft die Anwendungsfälle von v3.5.0.

## Demohaus

Unter `demohaus/` liegt der Haushalt des Demohauses (Energietracker, Home
Assistant und evcc mit denselben Zahlen). Er ist **kein Beispielhaushalt der
App** und erscheint nicht in der Auswahl. Grundlage ist „Eigenheim modern“
(eigene Zufallsreihen), dazu Wasser. `build-personas.mjs` schreibt fünf Dateien:
`truth.json` (Tageswerte je Zähler), `energietracker.json` (Sicherung, Stände
täglich wie ein Push aus Home Assistant), `homeassistant.json` (Statistik je
Stunde, Energie-Einstellungen), `evcc.json` (Ladevorgänge) und
`viertelstunden.json` (Viertelstunden ab dem 1. Januar des Vorjahrs,
Börsenpreise 2025 von SMARD.de, CC BY 4.0). `node tools/demohaus.mjs ausrichten`
legt alles auf heute: um ganze Jahre, dann bis gestern aus dem Vorjahrestag
fortgeschrieben, so dass die Jahreszeit stimmt, mit Viertelstunden für das
Vorjahr und die letzten Monate in der Sicherung;
`node tools/demohaus.mjs pruefen` gleicht laufende Dienste ab;
`tests/demohaus.test.mjs` prüft, dass alle drei Fassungen die Wahrheit tragen.

## Ändern

Die Daten des Schaufensters entstehen mit einem Generator außerhalb dieses
Repositorys (fester Zufallsstartwert, reproduzierbar). Wünsche an die Beispieldaten bitte als
[Issue](https://github.com/Bingerminger/energietracker/issues). Die Tests
verlassen sich auf einzelne Werte; nach einer Änderung laufen Shape- und
Render-Tests gegen eine Kopie ([Tests](../tests/README.md)).

---

## Sample data (English)

Invented consumption data of a detached house in Leipzig, meant for trying the
app out, for the screenshots in the docs and as the basis of the tests. All
eight utilities are active: gas (meter swap on 1 Oct 2024, baseline date
"roof insulation" on 1 Aug 2024, four calorific-value periods, special
payments), electricity (switch of provider, sign-up bonus), water (main and
garden meter), district heating, heating oil and pellets (deliveries, tank
ledger), PV feed-in and generation — readings from 01/2023 to 03/2026 (PV to
05/2026), temperatures from 1 Jan 2023 to 30 Jun 2026, six reminders.

Use it in the app (“View a sample household” on the start screen or the empty
overview, then “Showcase”, otherwise Settings → Data and
backup → “View a sample household” — the app saves a snapshot first, and
“Leave” in the bar at the bottom goes back), import
[`energietracker-demo-backup.json`](energietracker-demo-backup.json) as a
backup, or run a copy as a data directory of its own
(`ET_DATA_DIR=/tmp/etdata php -S 127.0.0.1:8080 router.php`). The files carry
schema 1.1.0 on purpose; the migrator upgrades them on the first start.

Since v3.14.0 it also ships the **climate normal** for Leipzig
(`climate_normal.json`): 30 years of daily means and solar radiation from
[Open-Meteo](https://open-meteo.com/), 1996 to 2025, under
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). “View a sample household”
takes it over for every sample household, and a copy of this folder used as a
data directory reads it directly, so no weather sync fetches the 30 years
itself. It is renewed every year. The invented temperatures are colder than
this normal, so the weather-adjusted heating of the sample data lies below the
measured one.

Since v3.2.0 this household is called the “showcase” in the setup assistant.
Next to it, [`personas/`](personas/) holds four smaller sample households, as the
choice “View a sample household” and the public demo show them
([Setup and experience levels](../docs/en/einstieg/einrichtung.md#2-the-sample-households)):
a rented flat (electricity, heat from the monthly consumption information,
cold and hot water, tenancy with two service charge statements), an
owner-occupied flat with district heating (contract with capacity and
metering charges, 2025 bill), a classic house (gas, electricity, water with a
garden sub-meter, baseline date) and a modern house (heat pump with § 14a
module 1, 9.8 kWp PV, 10 kWh battery, wallbox with sessions from evcc). They
have the format of an export (backup format 3.0) with every pot of every
utility, so an import replaces the whole household; three years up to the
showcase’s export date, carried forward to today on loading. Load them through
“View a sample household” or with `POST /api/demo/import` and
`{"persona": "mieterin", "force": true}`. Nobody edits them by hand:
[`tools/build-personas.mjs`](../tools/build-personas.mjs) generates them from a
daily model with a fixed seed (`--check` only compares, exit 1 on a
difference); new texts need an entry in `translations.json`, and
`PersonaDemoTest` imports every file like a backup.

Since v3.5.0 (N1026) every household and the showcase also show the “Done”
history (`activity`) with made-up people (done by hand, done automatically
with a reason, a hidden recommendation, an entry that was undone), one to
three reminders with someone in charge (`assignee`, never `assignee_id` — the
demo has no sign-in), recorded supplier bills that match the app’s own
calculation, follow-up contracts without a gap and a recently ended billing
period without a bill (“bill expected”). Entries about reminders move with the
reminders when loading; in the owner-occupied flat, the classic house and the
showcase `demo_align` places the billing anchor relative to today, so the note
can always be seen. The modern house has quarter hours for all of 2025 (grid
import, heat pump, wallbox, generation, feed-in, battery and wholesale price,
consistent in every quarter hour) and gets the last two to three months up to
yesterday when loading, day by day from the same calendar day a year earlier.
The showcase deliberately has no quarter hours. `build-personas.mjs` also
writes the showcase’s additions (backup and directory form: `reminders.json`,
`activity.json`, `strom/bills.json`, `fernwaerme/bills.json`) and leaves the
rest byte for byte; `PersonaUseCasesTest` checks the use cases. Since v3.9.0
(metering concepts) a hybrid heat pump with its own dual-rate meter hangs
behind the showcase’s main electricity meter (meter group “Heat pump (HT/NT)”,
group contract with a price per register); from its contract start the main
meter’s contract bills only the remainder. The demo precomputes the preview of
the “metering concept” assistant for this layout (`concepts-<lang>.json`).

`demohaus/` holds the household of the demo house (Energietracker, Home
Assistant and evcc showing the same figures). It is **not a sample household
of the app** and does not appear in its choice. Based on the modern house (own
random series) plus water, `build-personas.mjs` writes five files: `truth.json`
(daily values per meter), `energietracker.json` (backup, daily readings like a
push from Home Assistant), `homeassistant.json` (hourly statistics, energy
settings), `evcc.json` (charging sessions) and `viertelstunden.json` (quarter
hours from 1 January of the previous year, 2025 wholesale prices from SMARD.de, CC BY 4.0).
`node tools/demohaus.mjs ausrichten` moves everything to today: by whole years,
then carried forward to yesterday from the same day a year earlier, so the
season fits, with quarter hours of the previous year and the last months in the backup;
`node tools/demohaus.mjs pruefen` compares
running services; `tests/demohaus.test.mjs` checks that all three versions
carry the truth.
