# Architektur

**Deutsch** · [English](../en/entwicklung/architektur.md)

[← Installation](../betrieb/installation.md) · [Kompendium-Index](../README.md)

Energietracker folgt einer klaren Schichtentrennung. Kernprinzip:
**dependency-frei, flat-file, ein Einstiegspunkt pro Verantwortung.**

---

## 1. Gesamtbild

```text
                  Browser (SPA, ES-Module)
                          |  fetch /api/...
                          v
  index.php  - liefert SPA-Huelle (HTML, laedt public/js/app.js)
  api.php    - 20-Zeilen-Einstiegspunkt -> Router
                          |
                          v
  +-----------------------------------------------------------+
  |  Controllers             |  Services                       |
  |  HTTP rein / raus        |  Fachlogik, kein HTTP           |
  +-----------------------------------------------------------+
                          |
                          v
  Storage  - JsonStore (atomar, Schreibsperre) + Migrator
                          |
                          v
  data/    - flache JSON-Dateien je Verbrauchsart
```

Es gibt **keine** Datenbank. Persistenz ist eine Menge von JSON-Dateien
unter `data/`, geschrieben mit `LOCK_EX` (exklusiver Lock), damit
parallele Requests sich nicht zerstören. Schema-Stand: **1.8.0**.

**Stapel (seit v3.1.0).** `JsonStore::batch(fn)` puffert alle Schreibvorgänge
innerhalb von `fn` im Speicher — Lesen sieht sie schon —, und schreibt am Ende
jede Datei genau einmal. Ein Sammel-Ingest mit 365 Tageswerten schreibt
`readings.json` so einmal statt 365-mal. Wirft `fn`, wird nichts geschrieben;
verschachtelt gilt der äußere Stapel.

---

## 2. Verzeichnislayout

```text
energietracker/
├── api.php                 # API-Einstiegspunkt (~20 Zeilen)
├── index.php               # SPA-Shell (HTML, Favicon, Theme-Anti-Flash)
├── VERSION                 # einzige Quelle der Versionsnummer
├── public/
│   ├── css/                # tokens, app, components, print (v3.1.0)
│   ├── locales/            # Sprachkataloge <lang>.json + languages.json (s. Übersetzen)
│   ├── img/                # App-Icon (hell/dunkel), Favicon
│   └── js/
│       ├── app.js          # Frontend-Einstiegspunkt
│       ├── router.js       # Hash-Router (Token, Abbruch, Bereichs-Tabs)
│       ├── api.js          # fetch-Wrapper (BASE = 'api.php', Zeitlimit)
│       ├── state.js        # Utilities-/Settings-Cache, saveSettings()
│       ├── lib/            # nav-model, sidebar, mobile-nav, theme, format, contrast, outbox, photo …
│       ├── components/     # chart, modal, toast
│       └── views/          # 15 Ansichten (s. UI-Referenz)
├── src/
│   ├── bootstrap.php       # DI-Container + Routen-Tabelle
│   ├── Config/Utilities.php# Verbrauchsarten — single source of truth
│   ├── Config/Countries.php# Länderprofile (v2.7.0) — single source of truth
│   ├── Country/            # Länderkern (v3.15.0): Regeln und Jahreswerte je Land, s. Länderkern Deutschland
│   ├── Http/               # Router, Request, Response, ErrorHandler, CrossSiteGuard
│   ├── Storage/            # JsonStore, Migrator, WriteLock
│   ├── Support/            # Dates, Encoding, LocalizedException
│   ├── Services/           # Fachlogik (+ Pdf/PdfWriter)
│   └── Controllers/        # je Klasse eine Datei (PSR-1)
├── data/                   # Laufzeitdaten (nicht im VCS)
├── demo-data/              # vollständiger Beispieldatensatz (8 Arten)
├── deploy/                 # Vorlagen für Unraid, CasaOS, Umbrel (v3.1.0)
├── docker/                 # Image: nginx, php-fpm, Entrypoint, start.sh (startet beide, v3.10.0)
├── docs/                   # dieses Kompendium
├── tests/                  # Test-Harnesses
└── tools/build-demo.mjs    # öffentliche Demo bauen (v3.0.0, s. § 8)
```

---

## 3. Konfiguration der Verbrauchsarten

`src/Config/Utilities.php` ist die **einzige Wahrheitsquelle** für alle
Verbrauchsarten. Jede Art definiert u. a.:

| Feld | Bedeutung |
|---|---|
| `key`, `label`, `icon`, `color` | Identität und Darstellung |
| `consumption_unit` | Abrechnungseinheit (`kWh` oder `m³`) |
| `reading_kind` | `cumulative` (Zählerstände) **oder** `delivery` (Lieferungen) |
| `volume_unit` | Eingabeeinheit für Lieferungen (`L` Heizöl, `kg` Pellets) |
| `conversion_setting` | Settings-Schlüssel für die kWh-Umrechnung |
| `hgt_relevant` | ob Heizgradtage in Regression/Prognose einfließen |

Daraus ergeben sich zwei Berechnungspfade (siehe
[Datenmodell](../referenz/datenmodell.md) und
[Grundlagen](../verstehen/00-overview.md)):

- **kumulativ** (Gas, Strom, Wasser, Fernwärme): Verbrauch =
  Differenz aufeinanderfolgender Zählerstände, linear über die Tage
  interpoliert.
- **lieferbasiert** (Heizöl, Pellets): ein **Tankbuch** (seit v2.10.0) —
  Anfangsbestand, Lieferungen „bis voll getankt" und Peilstände sind
  Stützstellen; dazwischen wird der Verbrauch HGT-gewichtet verteilt, danach
  mit der kalibrierten Rate geschätzt. Verbrauch, Kosten und
  Tank-Bestandskurve kommen aus derselben Rechnung
  (`DeliveryConsumptionService::tankModel()`).

---

## 4. Services (`src/Services/` und `Pdf\PdfWriter`)

Jeder Service ist `final`, hat einen dependency-injizierten Konstruktor
und kennt **kein HTTP**.

| Service | Verantwortung |
|---|---|
| `SettingsService` | Settings lesen/mergen, Typ-Casts; Defaults in `DEFAULTS`; je Datenstand zwischengespeichert (v2.6.0) |
| `ConversionFactorService` | datierte Gas-Faktoren (F1012), tagesgenau |
| `I18nService` | Kataloge, `t()`, `tp()` (Pluralregeln `PLURAL_RULES`, v3.1.0), Typografie der Ausgabe, Zahlen und Daten über `format.*`; Sprache je Anfrage seit v3.1.0 in der Reihenfolge `X-ET-Language` (Gerät) → Einstellung `language` → `Accept-Language` (gesetzt in `App::handle()`); `installationLocale()` für PDF und CSV; ordnet Meldungen ihrem Fehlercode zu (v2.6.0) — [Übersetzen](uebersetzen.md) |
| `MeterService` | CRUD Zähler/Tanks, Gerätetausch, Topologie (Subzähler/Gruppen, F1006) + `external_id`-Alias (F1009); `countsInTotals()`/`inService()`: ein Zähler außer Betrieb zählt in Summen, nicht in Erfassung und Warnungen (v2.9.0) |
| `ReadingService` | CRUD Ablesungen, Auto-Zuordnung zum aktiven Device; Erfassungsübersicht mit typischem Tagesverbrauch; Sammel-Upsert für den CSV-Import (v2.6.0); seit v3.1.0 `client_ref` (kein Doppel beim Nachsenden) und `attachment_id` (Foto) |
| `AttachmentService` | **(v3.1.0)** Belege: Fotos und PDFs unter `data/attachments/`, Index `attachments.json`; Typ aus den ersten Bytes, Grenzen je Datei und gesamt, Verweis auf den Datensatz, Aufräumen verwaister Belege nach 24 h |
| `OcrService` | **(v3.1.0)** Texterkennung über einen eigenen Dienst im Heimnetz (Ollama oder OpenAI-kompatibel); prüft bei jedem Aufruf, dass jede Adresse lokal ist, und verbindet mit genau der geprüften (`CURLOPT_RESOLVE`), ohne Weiterleitungen |
| `ContractService` | CRUD Verträge, strikte Validierung, Stichtag-Lookup; seit v2.9.0 tagesgenaue Abschnitte (`segmentsBetween`), weiterlaufender Vertrag (`resolveForDate`), Kündigungsstichtag (`switchTiming`) |
| `ConsumptionService` | Monatsaggregation (kumulativ **und** lieferbasiert), Saldo nach Kalender, Heizmodell und Wetterbereinigung (v2.8.0); Verträge tagesgenau mit `contract_parts` (v2.9.0); delegiert die Liefer-Tagesverteilung an `DeliveryConsumptionService`; seit v2.6.0 Plausibilität (Ausreißer, Verdacht, Überlauf) mit `warnings` |
| `DeliveryConsumptionService` | **(seit v1.4.4)** Heizöl/Pellets — aus `ConsumptionService` extrahiert; seit v2.10.0 Tankbuch (`tankModel()`): Stützstellen, eine Rechnung für Verbrauch, Kosten und Bestand, Klimanormal für fehlende Tage |
| `DeliveryService` | CRUD Lieferungen, Tank-Bestandskurve |
| `TemperatureService` | CSV-Import, Open-Meteo-Abgleich mit Quelle je Tag, täglicher Auto-Sync (v2.8.0) |
| `WeatherService` | Open-Meteo-Wrapper (Archiv, Vorhersage, 30-Jahres-Tagesmittel, seit v2.12.0 Ortssuche) hinter dem Interface `WeatherSource` |
| `ClimateNormalService` | **(v2.8.0)** Klimanormal am Standort: HGT-Mittel und -Streuung je Kalendermonat aus 30 Jahren |
| `RegressionService` | 5 Modelle: linear, polynomial, robust, segmented (auto/fix), sigmoid |
| `ForecastService` | R²-gewichtete Mischung Regression × Saisonprofil, HGT aus dem Klimanormal, Unsicherheitsband; vertragsbasierte Kostenprognose |
| `AnomalyService` | Ausreißer gegen die Erwartung je Monat, robuste Streuung (v2.8.0) |
| `BenchmarkService` | Effizienzklasse **pro Heizquelle** + kombiniert; seit v2.10.0 Abdeckung je Quelle, Klassen nur für ganze Jahre, energieausweis-nahe Kennzahl (`certificate`), Wärmepumpen-Strom |
| `TariffComparisonService` | echte + Schattenverträge auf Ist-Verbrauch |
| `ComparableMonths` | *(v3.15.1)* gleiche Tage und gleiche feste Kosten für Angebot und Rechnung (Rückblick, dynamischer Tarif, Wechsel prüfen) |
| `TariffSwitchService` | Wechselentscheidung ab Wechseltermin (Bindungskette, Break-even) |
| `RecommendationService` | 7 statistische Regelfamilien, Dismiss-State |
| `ReminderService` | Termine/Wartung, Recurrence-Fortschreibung |
| `PdfReportService` + `Pdf\PdfWriter` | Jahresbericht, eigener PDF-Generator |
| `BackupService` | Export/Import Format 3.0 mit Prüfung vor dem Schreiben und Rückweg; Snapshots (Liste, Download, Einspielen, Rotation); seit v3.1.0 mit Belegen (`attachment_files`, geprüft gegen `sha256`), Export und Snapshot gestreamt |
| `ReadingImportService` | CSV-Bulk-Import von Ablesungen; seit v3.1.0 Kopfzeilen aller Sprachen und Datum über `Support\Dates::parseUserDate()` |
| `CsvExportService` | tabellarischer Export (inkl. Lieferungen); seit v3.1.0 Format 1 (eingefroren) und „local“ in der Standardsprache — [CSV-Formate](../referenz/api.md#csv-formate-v310) |
| `DiagnosticsService` | Systemstatus, Schreibrechte, Datenzählung |
| `HealthCheckService` | `/api/health`: `status` ok/degraded/error, Prüfungen (Schreibrechte, Schema, Dateien, Platz, Temp-Dateien), letzter Ingest — N1003, v2.6.0 |
| `DemoService` | Ein-Klick-Demo-Import über den Restore-Pfad — F1007 |
| `DemoDataAligner` | schreibt die Demo-Daten beim Import bis heute fort: Stände ab dem letzten Stand je Zähler mit dem Verbrauch des Vorjahreszeitraums, Lieferungen und Temperaturen wie im Vorjahr, Termine relativ zu heute — reine Funktion (v3.0.0) |
| `DemoDataTranslator` | übersetzt die beschreibenden Texte der Demo-Daten (Namen, Notizen, Tarife, Termine) aus `demo-data/translations.json` in die Sprache der Oberfläche; Firmennamen, IDs und Zahlen bleiben — reine Funktion (v3.1.0) |
| `PvSummaryService` / `StromSaldoService` | PV-Eigenverbrauch/Autarkie bzw. Strom-Saldo — F1005; seit v2.10.0 Quoten über gemeinsam abgedeckte Monate und Ersparnis durch Eigenverbrauch |
| `AuthService` | Anmeldung (Passwort, Proxy, Sitzungen, Sperre), API-Schlüssel und HA-Token — nur Hashes in `data/auth.json` (F1009, v2.6.0) |
| `IngestService` | idempotenter Push-Eingang (`/api/ingest`, upsert-by-date) — F1009; seit v3.1.0 Stapel (`ingestMany()`, bis 500 Einträge, sortiert nach Verbrauchsart, Zähler und Datum, ein Schreibvorgang je Datei über `JsonStore::batch()`) |
| `AgendaService` | **(v3.1.0)** Fristen und Termine aus einer Quelle: Termine, fällige Ablesungen, Kündigungsstichtag, Vertragsende, Ende der Preisgarantie, Preiserhöhung, Bestand niedrig. Je Ereignis `uid`, `kind`, `date`, `severity`, `due_now`; `due_now` füllt „Zu tun“ im Dashboard |
| `CalendarService` | **(v3.1.0)** Kalender-Abo nach RFC 5545 aus der Agenda (365 Tage): ganztägig, UID `<art>-<id>@<instance_id>`, VALARM nach `reminder_warn_days_before`, Texte in der Standardsprache der Installation |
| `SummaryService` | **(v3.1.0)** Kennzahlen für Home Assistant und Skripte (`/api/summary`, `summary_version` 1): je Zähler Stand, Verbrauch, Vertrag, Prognose, Tank; dazu PV und Agenda. Jeder Schlüssel ist immer da (Wert oder null) |
| `InstanceService` | **(v3.1.0)** Kennung der Installation (`et_` + 16 Hex) in `data/instance.json`, beim ersten Bedarf angelegt; Teil der Kalender-UIDs und der Antwort von `/api/summary`. Bewusst nicht in der Sicherung — nach einem Restore hätten sonst zwei Installationen dieselbe Kennung |
| `PeriodService` | **(v3.1.0)** Verbrauch je Zeitraum (`<art>/periods.json`): anlegen, ändern, CSV-Import und -Export; die Verteilung auf die Monate übernimmt `ConsumptionService` |
| `TenancyService` | **(v3.1.0)** Mietverhältnis (`tenancies.json`) und Nebenkostenabrechnungen (`tenancy_statements.json`) mit Belegen; Übernahme von Preisen und Vorauszahlung in das Mietverhältnis |
| `TenancyBudgetService` | **(v3.1.0)** Hilfsrechnung: erwartete Kosten des laufenden Abrechnungszeitraums gegen die Vorauszahlung, Monat für Monat gemessen oder geschätzt |
| `Co2CostService` | **(v3.1.0)** CO₂-Preis im Brennstoff (BEHG) je Art und Jahr — Ausweis, kein Aufschlag; Quelle Rechnung, Netzfaktor oder Standardfaktor; Stufe nach CO2KostAufG |
| `Co2SplitService` | **(v3.1.0)** CO₂-Kosten zwischen Mieter und Vermieter (CO2KostAufG): selbst ausrechnen (Etagenheizung) oder Heizkostenabrechnung prüfen (Zentralheizung); Anschreiben als PDF |
| `BillService` | **(v3.1.0)** Versorgerrechnungen (`<art>/bills.json`): erfassen, mit `billBreakdown()` vergleichen, Ergebnis als Sonderzahlung buchen |
| `MarketPriceService` | **(v3.1.0)** Großhandelspreise Strom als Monatsmittel (`market_prices.json`): Datei-Import, Abruf von SMARD nur auf Knopfdruck, Übersetzung eines dynamischen Schattenvertrags in Monatspreise (`expand()`) |
| `EvChargingReportService` | **(v3.1.0)** Ladestrom-Nachweis der Wallbox je Monat: Vertragspreis des zahlenden Vertrags samt Grundpreis-Anteil oder Strompreispauschale (Länderprofil), PDF über `Pdf\PdfWriter` |
| `HeatPumpService` | **(v3.1.0)** Jahresarbeitszahl: Wärme des Zählers mit Rolle `heat_pump_output` ÷ Strom der verknüpften Zähler, nur Monate mit beiden Seiten |
| `SeriesImportService` | **(v3.1.0)** Zeitreihen aus Portalen mit Spaltenzuordnung zu Tageswerten verdichten — als Ablesungen (über `ReadingImportService`) oder Zeiträume (über `PeriodService`) |
| `ReferenceService` | **(v3.1.0)** Einordnung an eigenen Vergleichswerten: Haushaltsstrom ohne Wärmepumpe und Wallbox, Heizung je m², Links zur Selbstprüfung (nur DE); seit v3.6.0 Ampel (`rating`), Wasser je Person gegen den Richtwert und fehlende Angaben (`missing`) |
| `DocsService` | **(v3.4.0)** Hilfe auf dem Server: Freigabeliste der Doku aus dem Dateibestand (Seiten unter `docs/` ohne Weiterleitungen, PNG unter `docs/ui/screenshots/`, feste Liste im Wurzelverzeichnis als `root/…`), reiner Nachschlag ohne Pfadverkettung, keine symbolischen Links; Sprache, Spiegel und Ziel einer Weiterleitung. Gerendert wird im Browser (`public/js/lib/markdown.js`) |

Seit v3.1.0 kennt `ConsumptionService` außerdem den **Gruppenvertrag**
(`contractScope()`, `computeForGroup()`, `contractView()` für den Mischpreis),
das reduzierte Netzentgelt nach § 14a EnWG, Gutschriften des Direktvermarkters
und den Vorher/Nachher-Vergleich ohne Heizkurve; `MeterService::groupTarget()`
macht eine Gruppe zum Ziel der Auswertungen, `PvSummaryService` rechnet
Speicher, Amortisation und die Annahme für ein Balkonkraftwerk.

---

## 5. Controllers (`src/Controllers/`)

Jeder Controller ist `final`, eine Klasse pro Datei. Methoden geben
`never` zurück und antworten direkt über `Response::json()` /
`Response::csv()` / `Response::error()`.

`UtilitiesController`, `SettingsController`, `TemperatureController`,
`MeterController`, `ReadingController`, `ContractController`,
`ConsumptionController`, `ForecastController`, `DeliveryController`,
`BenchmarkController`, `TariffComparisonController`,
`TariffSwitchController`, `RecommendationController`, `ReminderController`, `ReportController`,
`ExportController`, `BackupController`,
`DiagnosticsController`, `HealthController`, `DemoController`,
`PvSummaryController`, `StromSaldoController`, `AuthController`,
`IngestController`, `SessionController`, `ManifestController` (v3.1.0:
Web-App-Manifest in der Sprache des Geräts), `AgendaController` (v3.1.0:
`/api/agenda`, `/api/calendar.ics`, `/api/summary`), `AttachmentController`
(v3.1.0: Belege und Texterkennung), `PeriodController`, `TenancyController`,
`Co2Controller`, `BillController` (alle v3.1.0), `MarketPriceController`
(`/api/market-prices`), `EvChargingController` (`/api/reports/ev-charging…`),
`HeatPumpController` (`/api/heat-pump`), `SeriesImportController`
(`…/import-series`, alle v3.1.0), `DocsController` (v3.4.0: `/api/docs`,
`/api/docs/asset`). Die Einordnung liegt im
`BenchmarkController`, der Monatspreis-Import im `ContractController`, die
Auswertungen einer Zählergruppe in denselben Controllern wie die eines Zählers.

*(Hinweis: Gruppen-Endpoints aus F1006 liegen im `MeterController`,
Auth/Ingest aus F1009 in `AuthController`/`IngestController`, Anmeldung und
API-Schlüssel (v2.6.0) im `SessionController`.)*

**Anmelde-Schranke (v2.6.0).** Vor dem Routing prüft `App` in
`bootstrap.php` Hostnamen (`ET_ALLOWED_HOSTS`), fremde Browser-Anfragen
(`CrossSiteGuard`) und — bei eingeschalteter Anmeldung — Sitzung,
API-Schlüssel oder Proxy-Benutzer. Öffentlich bleiben Ingest, Health (in
Minimalform) und die Anmeldung selbst. Das Kalender-Abo (v3.1.0) nimmt
zusätzlich einen Schlüssel des Bereichs `calendar` als `?token=…` an — nur
dort und nur so; ein Lese- oder Admin-Schlüssel im Link wird abgelehnt.
Seit v3.4.0 (N1020) gilt die Hostliste aus Umgebung **und** Einstellung
(`Http\HostList`); der Körper einer Anfrage wird erst nach der Anmeldung und
nach der Größenprüfung gelesen (`Request::limitBody()`, `App::bodyLimit()`);
die Schreibsperre hat eine Frist (`WriteLock`, sonst `503`), und Abgleiche mit
fremden Diensten sperren erst nach dem Abruf (`App::LOCK_LATE`,
`JsonStore::lock()`). Verbindungen nach außen begrenzt `Support\Outbound`.
Details: [Sicherheit](../betrieb/sicherheit.md).

Die vollständige Routen-Liste steht in der
[API-Referenz](../referenz/api.md).

---

## 6. Fehlerbehandlung

`Http/ErrorHandler` mappt Ausnahmen einheitlich:

| Exception | HTTP | Bedeutung |
|---|---|---|
| `InvalidArgumentException` | 400 | ungültige Eingabe |
| `Support\LocalizedException` | 400 | ungültige Eingabe aus Code ohne `I18nService` (statische Helfer wie `Utilities::get()`): trägt Katalogschlüssel und Parameter, der ErrorHandler übersetzt in die Sprache der Anfrage und meldet den Schlüssel als `code` (v3.1.0) |
| `Http\NotFoundException` | 404 | Ressource fehlt (seit v2.2.1 als Typ statt Textmuster; seit v2.6.0 auch für Datensätze in der URL) |
| `Http\ConflictException` | 409 | Konflikt, z. B. Sicherungs-Snapshot gescheitert (v2.6.0) |
| `Storage\StorageCorruptedException` | 503 | Datendatei beschädigt (v2.5.3); seit v3.1.0 übersetzt der ErrorHandler die Meldung (`errors.storage.<art>`), `code` bleibt `errors.storage.corrupted` |
| `Http\HttpStatusException` | 413, 503 | Körper zu groß (`errors.http.tooLarge`) bzw. Schreibsperre nicht frei (`errors.http.busy`, mit `Retry-After`) — Status, Schlüssel und Kopfzeilen reisen mit (v3.4.0); auch 502/504, wenn ein Cloud-Dienst ablehnt oder nicht antwortet. Seit v3.10.0 bleibt ihr eigener Text auch bei 5xx stehen (keine `error_id`), im Log als `warning` (#41) |
| sonstige | 500 | unerwarteter Fehler — generische Meldung mit `error_id`, Einzelheiten im Log (v2.6.0) |

Antwort-Hülle einheitlich:
`{ "success": true, "data": … }` oder
`{ "success": false, "error": "…", "code": "errors.…" }`. `code` ist der
Katalogschlüssel der Meldung (`I18nService::errorCodeFor()`), sonst
`errors.http.*` nach Statuscode; `detail` mit Datei/Zeile nur bei
`ET_DEBUG=1`. Der Router beantwortet `HEAD` wie `GET`, eine falsche Methode
mit `405` und `Allow`, `OPTIONS` mit `204`.

### 6.1 Speicher-Pfad-Sicherheit (seit v1.4.4)

`JsonStore::path()` baut den Dateipfad aus `rootDir` plus relativem
Schlüssel. Zusätzlich zur Whitelist-Prüfung im Service-Layer
(`Utilities::exists()` lässt nur bekannte Energieart-Schlüssel zu) prüft
`path()` per `realpath` + Präfix-Vergleich, dass der aufgelöste Pfad
**innerhalb** von `rootDir` liegt. Jeder Versuch, über `../` aus dem
Datenverzeichnis auszubrechen, wirft eine `InvalidArgumentException`
(→ HTTP 400). Defense-in-Depth: der Schutz greift auch dann, wenn ein
künftiger Endpunkt die Service-Layer-Validierung umgehen sollte.

---

## 7. Frontend

Reine ES-Module, **kein Build-Schritt**. `app.js` ist der Einstieg:
Theme-Toggle binden → Sprache laden → Utilities-Cache wärmen →
`buildSidebar()` (dynamisch aus aktiven Verbrauchsarten) → Hash-Router
starten.

**Navigation (seit v2.11.0).** `lib/nav-model.js` ist die eine Quelle für
Seitenleiste, Tab-Leiste (iPhone, `lib/mobile-nav.js`) und die Tabs der
Bereiche. Der Router meldet jede Navigation als Ereignis `et:route`
(Ansicht, Bereich, Verbrauchsart); Seitenleiste und Tab-Leiste setzen daraus
ihre Markierung.

**Router (seit v2.11.0).** Jede Navigation bekommt ein Token, ein
Abbruchsignal und einen eigenen Container im `#view`:

- Der Cleanup der alten Ansicht läuft, bevor die neue startet.
- Eine verspätete Ansicht schreibt in ihren ausgehängten Container. Ihr
  Cleanup läuft, sobald sie fertig ist.
- Leseanfragen (GET) der verlassenen Ansicht bricht `api.js` ab; ihr Promise
  bleibt offen, die Ansicht läuft nicht weiter und meldet keinen Fehler.
  Schreibzugriffe laufen immer zu Ende.
- App-weite Abrufe (`state.js`, Zähler der Seitenleiste) laufen über
  `appScope()` ohne Signal.
- Ansichten werden per `import()` geladen; die Import-Map versioniert auch
  diese Pfade. Nach dem ersten Bild lädt der Router die übrigen im Leerlauf
  vor, damit sie offline im Cache des Service Workers liegen.
- `#/pfad?schlüssel=wert` reicht die Query als `ctx.query` an die Ansicht:
  `render(container, params, ctx)`.

**Sprache.** `lib/i18n.js` lädt den Katalog der Sprache dieses Geräts
(`localStorage` `et-language`, sonst die Einstellung `language`) und übersetzt
mit `t()` und `tp()`; `api.js` schickt die Sprache bei jeder Anfrage als
`X-ET-Language` mit, damit die Texte der API dazu passen (v3.1.0). Zahlen,
Beträge und Daten formatiert `lib/format.js` über `Intl` nach Sprache und
Land. Aufbau, Stilregeln und Checklisten: [Übersetzen](uebersetzen.md).

**Einstellungen** schreiben die Ansichten über `state.saveSettings(patch)`:
PATCH, Zwischenspeicher aktualisieren, Ereignis `et:settingschange`. Die
Seitenleiste baut sich bei geänderten `active_utilities` neu auf. Nach
Demo-Daten, Import oder Wiederherstellung lädt die App komplett neu.

**„Zu tun“ (seit v3.1.0)** setzt das Dashboard nicht mehr selbst zusammen,
sondern zeigt die Ereignisse aus `GET /api/agenda` mit `due_now`. Kalender-Abo
und Home Assistant lesen dieselbe Agenda — eine Regel für alle drei.

**Service Worker (seit v3.1.0 je Installation).** Die Caches tragen den Scope
der Installation im Namen: `et:<scope>:static-<version>` und
`et:<scope>:runtime-<version>`. Beim Aktivieren löscht der Worker nur Caches
mit dem eigenen Präfix (und einmalig die alten Namen ohne Scope); die
Selbstheilung in `index.php` (Cache-Version ≠ Shell-Version → Caches leeren,
Worker abmelden, neu laden) sieht nur die eigenen Caches und meldet nur den
Worker ab, dessen Scope der Pfad dieser Installation ist. Bis v3.0 räumte
jede Installation alles ab, was nicht ihren Namen trug — bei zwei
Installationen auf einem Ursprung (zwei Instanzen auf derselben NAS unter
verschiedenen Pfaden) gegenseitig, unter Home-Assistant-Ingress auch Caches
und Worker von Home Assistant.

**Home-Assistant-Ingress (v3.1.0).** Kommt die Seite mit der Kopfzeile
`X-Ingress-Path`, registriert `index.php` keinen Service Worker (Scope und
Caches gehören dort Home Assistant; offline gibt es unter Ingress nicht) und
nennt den Hostnamen des Containers in `<meta name="et-ingress-host">`. Die
Home-Assistant-Vorlage in den Einstellungen nimmt dann `http://<Hostname>`
als Adresse statt der Ingress-Adresse aus der Adresszeile.

**Dialoge** legen beim Öffnen einen History-Eintrag an: Die Zurück-Taste
schließt den obersten Dialog statt die Seite. Schließt er anders, nimmt er
den Eintrag mit `history.back()` zurück — außer bei einer Navigation, die
sonst rückgängig gemacht würde.

**Diagramme (seit v2.15.0).** Chart.js 4.5.1 liegt unter `public/vendor/`
(unverändert aus dem npm-Paket, Integrität gegen die Registry geprüft) und
kommt als globales `Chart`. Alle Ansichten zeichnen über
`components/chart.js`:

- `makeChart(canvas, config, {label})` trägt jedes Chart in eine Registry
  ein. Ein Canvas trägt genau eins; beim Ereignis `et:route` räumt die Schicht
  ab, was die alte Ansicht liegen ließ. Ein Fehler von Chart.js landet in der
  Konsole, nicht in einem Toast.
- Farben stehen in den Konfigurationen als Funktionen: `utilColor(u, alpha)`
  (Farbe der Verbrauchsart, je Theme getönt über `themedColor` aus
  `lib/utility-theme.js`) und `tokenColor(name)` (Theme-Token). Beim
  Ereignis `et:themechange` setzt die Schicht die Vorgaben neu, löst die
  Achsenfarben, die Chart.js beim Anlegen kopiert hat, und zeichnet jedes
  offene Chart neu.
- `chartTableHtml()` liefert die Zahlen eines Diagramms als aufklappbare
  Tabelle.

`lib/chart-data.js` hält die Regeln für Monatsreihen, ohne DOM:
`isPartial()` (Teilmonat, `days` kleiner als der Monat), `yoyTrend()`
(dieselben vollen Monate ein Jahr zuvor, witterungsbereinigt, wenn alle einen
Wert tragen), `lastMonths()` und `seriesSummary()` für Kurzbeschreibungen.

**PDF-Vorschau (seit v3.7.0).** PDF.js 6.4.299 (Legacy-Build, Apache-2.0)
liegt unter `public/vendor/pdfjs/` — unverändert aus dem npm-Paket
`pdfjs-dist`, nur mit der Endung `.js` statt `.mjs`, damit jeder Webserver den
Typ eines Moduls schickt. Geladen wird es erst im Posteingang: `lib/pdf.js`
importiert es bei Bedarf mit der App-Version als Cache-Schlüssel, der Worker
kommt aus derselben Quelle, `isEvalSupported: false`. `textPages()` liest die
Textebene je Seite für das Auslesen, `renderPages()` zeichnet die Seiten erst,
wenn sie ins Bild kommen. Ohne `DOMMatrix`, Worker oder Canvas (ältere Browser,
JSDOM in den Tests) zeigt die Vorschau den Link auf die Datei.

**Illustrationen und Schaltbilder (seit v3.9.0).** Zeichnungen sind Inline-SVG
aus `lib/illustrations.js`, ohne Bilddateien. Eine Grundlage für alle:
Strichzeichnung wie die Piktogramme des Energieflusses, Farben nur über die
Variablen `--ill-line`, `--ill-ink`, `--ill-accent`, `--ill-fill`,
`--ill-surface` und `--ill-ground` (in `tokens.css`, abgeleitet aus den
Themen-Farben, daher hell und dunkel ohne eigene Werte) und die Klassen
`.ill-*` in `components.css`; Strichstärken `--ill-stroke` (1,5 px) und
`--ill-stroke-strong` (2 px), unabhängig von der Größe. Eine Verbrauchsart
färbt über `.ill-c-<art>` aus der Utilities-SSOT. `svg(body, {viewBox, title})`
rahmt Bausteine aus `shapes` (Haus, Mehrfamilienhaus, Zähler mit Zählwerk-Text,
Leitung, Pfeil, Sonne, Blitz, Flamme, Tropfen, PV-Modul, Blatt, Ablage, …).
Ein Bild mit Aussage bekommt `title` (dann `role="img"` mit Namen aus den
Katalogen), reine Zier bleibt `aria-hidden`. Die Ersteinrichtung zeigt je
Schritt und je Beispielhaushalt eine Zeichnung (Zier), die leere Übersicht
eine im Willkommen. Leerzustände von Listen baut `lib/empty.js` (Symbol im
Kreis, Titel, ein Satz, höchstens eine Aktion).

> [!WARNING]
> **Architektur-kritisch:** Da alle Module über einen einzigen
> ES-Modulgraphen geladen werden, bricht **ein einziger fehlerhafter
> relativer Import** (404) die *gesamte* App — die Oberfläche bleibt bei
> „Lade…" stehen. Genau das war Bug v1.4.1 (`sidebar.js` importierte
> `./state.js` statt `../state.js`). Der Browser-Render-Test
> (`tests/browser-render.test.mjs`) crawlt seit v1.4.1 den kompletten
> Modulgraphen über HTTP und fängt solche Fehler. Siehe
> [Tests](tests.md).

## 8. Öffentliche Demo (seit v3.0.0)

Die Demo unter <https://bingerminger.github.io/energietracker/demo/> ist die echte
Oberfläche ohne PHP. GitHub Pages liefert nur Dateien aus; die Antworten der
API entstehen deshalb vorab:

1. `tools/build-demo.mjs` startet `php -S … router.php` mit leerem
   Datenverzeichnis und lädt die Demo-Daten über `POST /api/demo/import` —
   dabei schreibt `DemoDataAligner` sie bis zum Bautag fort.
2. Das Skript ruft jede Leseanfrage ab, die die Oberfläche stellt (je
   Verbrauchsart, Zähler und Vertrag; Prognose je Modell mit den Vorgaben der
   Ansicht; Rechnungsprüfung und Tarifvergleich je Jahr) und legt die
   Antworten inhaltsadressiert unter `demo-api/r/` ab, mit einem Index je
   Sprache (`demo-api/index-<sprache>.json`). Was in allen Sprachen gleich ist,
   liegt nur einmal da. CSV- und PDF-Downloads liegen als Dateien daneben.
3. `index.php` wird mit `ET_DEMO_BUILD=1` gerendert: `<html data-demo>`, kein
   Service Worker.

Im Browser schaltet `data-demo` das Modul `lib/demo-mode.js` ein. `api.js`
reicht jede Anfrage dorthin weiter: GET aus dem Abzug, Schreiben mit „In der
Demo wird nichts gespeichert“, eine nicht vorberechnete Anfrage (eigene
Was-wäre-wenn-Werte, frei gewählter Zeitraum) mit „nicht vorberechnet“. Den
Schlüssel einer Anfrage (Pfad + sortierte Query) berechnen Bauskript und
Browser mit derselben Funktion (`lib/demo-key.js`). Die Sprache folgt in der
Demo dem Browser; ein Hinweis unten bietet Sprachwahl und den Weg zur eigenen
Installation.

**Nach jedem Release bei null (v3.12.0).** Eine Demo, die sich Wahlen merkt,
versteckt neue Funktionen vor wiederkehrenden Besuchern. `demoFreshStart()` holt
beim Start, vor dem ersten Lesen von Haushalt, Stufe und Sprache, `meta.json` am
Cache vorbei und vergleicht `version` mit `et-demo-version`. Weicht sie ab, löscht
es alle Schlüssel mit den Präfixen `et-` und `et.` (kein `clear()`: Der Ursprung
auf GitHub Pages gehört allen Seiten des Kontos), merkt die Version, und der
Assistent startet. Der wöchentliche Neubau ändert `version` nicht und setzt nichts
zurück. Jeder andere Abruf unter `demo-api/` trägt `?b=<built_at>`, damit ein neuer
Bau nie aus dem Browser-Cache kommt (`max-age=600`); die Schlüssel der Anfragen
kennen die Marke nicht. `tests/demo-start.test.mjs` prüft das und jede Fundstelle
von `localStorage` in `public/js`. Eine Hinweiszeile „Neu in vX.Y“ führt zur
Hauptfunktion (`DEMO_NEWS` beim Release mitziehen); passt die Version nicht mehr,
schweigt sie.

Veröffentlicht wird über `.github/workflows/pages.yml` — beim GitHub-Release
(die Demo zeigt, was veröffentlicht ist) und montags, damit die Daten wieder
bis heute reichen. `tests/demo.test.mjs` baut die Demo in der CI und klickt die
echte App durch alle Seiten; rot, sobald eine Seite eine Antwort braucht, die
nicht vorberechnet ist.

---

[← Installation](../betrieb/installation.md) ·
[API-Referenz →](../referenz/api.md)
