# Messung mit großen Datenmengen

**Deutsch** · [English](../en/entwicklung/messung-grosse-daten.md)

[← Tests](tests.md) · [Kompendium-Index](../README.md)

Wie lange braucht die App, wenn ein Haushalt zehn oder zwanzig Jahre lang
jeden Tag abliest — etwa über Home Assistant oder einen CSV-Import langer
Verläufe? Die Messung beantwortet das mit einem erfundenen Haushalt und legt
fest, ab wann N1006 (Caching und Speicher-Umbau, siehe Roadmap) nötig wird.
Stand: v3.7.0; Druckansicht und Tankbuch: v3.13.0 ([unten](#v3130-druckansicht-und-tankbuch)); Speicher:
v3.14.0 ([unten](#v3140-speicher-bei-vielen-jahren-tageswerten)).

---

## Werkzeuge

| Werkzeug | Zweck |
|---|---|
| `tools/large-household.mjs` | baut den erfundenen Haushalt in ein leeres Datenverzeichnis |
| `tools/measure-large-household.mjs` | baut Haushalte verschiedener Größe, startet je einen Server, misst die Endpunkte, mit `--render` die Ansichten und mit `--memory` den Speicher je Anfrage *(v3.14.0)* |
| `tests/large-data.test.mjs` | sichert die Grenzen in der CI (siehe unten) |

```bash
node tools/large-household.mjs --out /tmp/et-large              # 10 Jahre, 2 Jahre Viertelstunden
ET_DATA_DIR=/tmp/et-large php -S 127.0.0.1:8930 router.php      # ansehen
NODE_PATH=<node_modules mit jsdom> node tools/measure-large-household.mjs \
  --years 5,10,20 --runs 5 --demo --render                      # Tabellen unten
node tools/large-household.mjs --out /tmp/et-tank --tank --tank-years 75   # dazu ein Heizöltank über 75 Jahre
node tools/measure-large-household.mjs --years 10 --tank        # misst auch die Heizöl-Ansichten
node tools/measure-large-household.mjs --demo --years 10,20 --memory --memory-limit 128M   # dazu Speicher je Anfrage (v3.14.0)
```

**Der Haushalt** (alles erfunden, fester Startwert): Gas, Strom, Wasser,
PV-Erzeugung und PV-Einspeisung mit je einem Zähler und einer Ablesung an
**jedem Tag** bis gestern, Tagestemperaturen für denselben Zeitraum, je
Kalenderjahr ein Vertrag für Gas, Strom und Wasser, eine Einspeisevergütung
über 20 Jahre und für die letzten zwei vollen Kalenderjahre Viertelstunden für
Strom, PV-Erzeugung und PV-Einspeisung (Summe je Tag = Ablesung) samt
Börsenpreisen. Zehn Jahre sind 18.260 Ablesungen und 280.704
Viertelstundenwerte. Nicht in `demo-data/`: Die Beispieldaten entstehen in
`tools/build-personas.mjs`. *(v3.13.0)* Mit `--tank` kommt ein Heizöltank
dazu (6.000 L, jedes Jahr am 1. Juli „bis voll“, vierteljährlich ein
Peilstand), mit `--tank-years` über mehr Jahre als der Rest; die Temperaturen
davor kommen aus einer eigenen Reihe, der Haushalt ohne Tank bleibt Datei für
Datei derselbe.

**Gemessen** auf dem Entwicklungsrechner (Apple M1 Max, PHP 8.5 mit dem
eingebauten Server `php -S`, Node 26): je Endpunkt der Median aus fünf
Abrufen nach einem Aufwärmlauf, Antwort vollständig gelesen.

## Ergebnis: Antwortzeiten der Endpunkte

Je Ansicht die Anfragen, auf die sie wartet. Die letzte Spalte ist der Stand
vor den Änderungen dieses Release (v3.6.0, zehn Jahre).

| Ansicht | Anfrage | Beispieldaten | 5 Jahre | 10 Jahre | 20 Jahre | 10 Jahre (v3.6.0) |
|---|---|---:|---:|---:|---:|---:|
| Übersicht | Zusammenfassung | 67 ms | 199 ms | 403 ms | 876 ms | 1,13 s |
| Übersicht | Termine (90 Tage) | 53 ms | 170 ms | 340 ms | 771 ms | 873 ms |
| Übersicht | Einordnung | 29 ms | 84 ms | 174 ms | 361 ms | 324 ms |
| Verbrauchsart | Gas: Verbrauch je Monat | 6 ms | 36 ms | 73 ms | 152 ms | 150 ms |
| Verbrauchsart | Gas: Vertragsstatus/Saldo | 7 ms | 41 ms | 83 ms | 181 ms | 260 ms |
| Verbrauchsart | Strom: Verbrauch je Monat | 5 ms | 33 ms | 66 ms | 139 ms | 143 ms |
| Verbrauchsart | Strom: Ablesungen (Liste) | 2 ms | 5 ms | 9 ms | 17 ms | 9 ms |
| Verbrauchsart | PV: Eigenverbrauch | 8 ms | 83 ms | 166 ms | 353 ms | 253 ms |
| Analyse | Effizienz | 26 ms | 35 ms | 68 ms | 146 ms | 149 ms |
| Abrechnungsperioden | Gas: Perioden je Zähler | 6 ms | 76 ms | 161 ms | 374 ms | 761 ms |
| Abrechnungsperioden | Gas: Perioden der Art | 6 ms | 76 ms | 162 ms | 370 ms | 760 ms |
| Jahresbericht | Modell (Druckansicht) | 94 ms | 215 ms | 417 ms | 901 ms | 1,59 s |
| Jahresbericht | Modell mit Anhang | 114 ms | 410 ms | 777 ms | 1,70 s | 3,41 s |
| Flexibilität | Auswertung | 12 ms | 77 ms | 75 ms | 76 ms | 71 ms |
| Flexibilität | Kachel der Übersicht | 7 ms | 59 ms | 57 ms | 58 ms | 53 ms |
| Prognose-Werkstatt | Gas: Prognose | 6 ms | 36 ms | 71 ms | 147 ms | 147 ms |
| Prognose-Werkstatt | Gas: Szenario „Kalter Winter“ | 8 ms | 80 ms | 160 ms | 369 ms | 761 ms |

Bei zwanzig Jahren brauchten unter v3.6.0 die Zusammenfassung 3,91 s, die
Abrechnungsperioden 2,75 s und der Jahresbericht mit Anhang 12,2 s. Seit v3.7.0
wächst jede Anfrage **linear** mit der Zahl der Ablesungen (doppelte Datenmenge,
doppelte Zeit); vorher wuchsen mehrere quadratisch. Die Viertelstunden wachsen
nicht mit: je Jahr eine Datei, die Flexibilität rechnet ein Jahr.

## Ergebnis: Ansichten

Zeit vom Seitenwechsel, bis die Ansicht ohne „Lädt …“ dasteht — die echte App in
JSDOM gegen denselben Server, ohne das Zeichnen der Diagramme.

| Ansicht | Beispieldaten | 5 Jahre | 10 Jahre | 20 Jahre |
|---|---:|---:|---:|---:|
| Übersicht | 359 ms | 1,23 s | 2,36 s | 4,83 s |
| Verbrauchsart (Gas) | 77 ms | 251 ms | 452 ms | 926 ms |
| Verbrauchsart (Strom) | 51 ms | 204 ms | 369 ms | 764 ms |
| Analyse | 38 ms | 104 ms | 191 ms | 386 ms |
| Prognose-Werkstatt | 48 ms | 148 ms | 266 ms | 534 ms |
| Flexibilität | 20 ms | 111 ms | 112 ms | 107 ms |
| Jahresbericht (Druckansicht) | 159 ms | 429 ms | 822 ms | 1,67 s |
| Zählerstände erfassen | 21 ms | 29 ms | 46 ms | 76 ms |

Die Übersicht stellt rund zehn Anfragen. `php -S` beantwortet sie
nacheinander; hinter nginx mit php-fpm (Docker-Image) laufen sie parallel, die
Übersicht steht dann etwa nach der langsamsten Anfrage.

## Was v3.7.0 behoben hat

Vier kleine Änderungen in `ConsumptionService` und `ContractService`, ohne
andere Zahlen (die Ergebnisse aller Zähler, Vertragsstatus,
Rechnungsprüfungen und Abrechnungsperioden sind vorher und nachher
byte-gleich, gemessen an den Beispieldaten und am großen Haushalt):

1. **Schnitttage einmal je Zähler.** Die Monatsrechnung zerlegt jedes
   Ableseintervall an Vertragsgrenzen und Preisstichtagen
   (`segmentsBetween`) und baute dafür jedes Mal die Liste aller Stichtage
   aller Verträge neu — bei täglichen Ablesungen und einem Vertrag je Jahr
   Ablesungen × Verträge. Jetzt holt sie die Liste einmal
   (`ContractService::cutDates()`, `segmentsWithin()`); die
   Rechnungsprüfung je Zeile ebenso.
2. **Letzte Ablesung einmal je Zähler.** Der Vertragsstatus fragt für jeden
   Vertrag, bis wann gemessen ist, und las dafür jedes Mal alle Ablesungen.
3. **Grundlage der Rechnungsprüfung einmal je Zähler.** Die
   Abrechnungsperioden prüfen jede Periode (mit Anhang jeden Monat); jede
   Prüfung baute alle Intervalle neu und suchte die Tagesrate jeder Zeile von
   vorn.
4. **Tagestemperaturen einmal je Anfrage** statt je Zähler und Vertrag.

Alles gilt nur innerhalb einer Anfrage (wie die vorhandene Zwischenablage von
`forMeter()`), bis zum nächsten Schreiben.

## v3.13.0: Druckansicht und Tankbuch

In der CI lag die Antwortzeit „Modell (Druckansicht)“ einmal bei 4.328 ms,
über der Grenze von 4.170 ms (Zehnfaches der Messung). Die Grenze bleibt; die
Druckansicht ist schneller geworden. Dazu rechnet das Tankbuch (Heizöl,
Pellets) seine Tagesreihe je Anfrage einmal. Alle Werte bleiben gleich: alt
gegen neu byte-gleich an den Beispielhaushalten, am unordentlichen
Testhaushalt und an einem Haushalt mit Tank, an mehreren Stichtagen.

1. **Letzte echte Ablesung einmal je Zähler und Stichtag.** Seit v3.12.0
   fragt der Vertragsstatus für jeden Vertrag, bis wann echt gemessen ist, und
   las dafür jedes Mal alle Ablesungen neu. Bei zehn Jahren Tageswerten mit
   einem Vertrag je Jahr war das über die Hälfte der Druckansicht und fast die
   Hälfte der Übersicht. Jetzt wie die letzte Ablesung: einmal je Anfrage.
2. **Das Tankbuch in Spalten, einmal je Tank und Stichtag.** Gemerkt wird nicht
   mehr eine Zeile je Tag, sondern je Größe eine Liste (Verbrauch, Bestand,
   Durchschnittspreis). Die Temperaturen liest die Anfrage einmal, nicht je
   Tank. Das Datum eines Tages steht als Text mit genau seinen zehn Zeichen:
   `DateTimeImmutable::format()` liefert unter PHP 8.5 rund 250 Byte je Text,
   bei 75 Jahren waren das 7 MB je Tankbuch.
3. **Nur der abgefragte Zeitraum.** Übersicht, Empfehlungen und Agenda brauchen
   den Bestand von heute (`DeliveryService::stockLatest()`), der Jahresbericht
   die Tage ab dem Berichtsjahr. Bis v3.12 bauten sie dafür die Tageszeilen
   aller Jahre. Das Tankbuch selbst rechnet weiter ab dem Start: Bestand,
   Preis und Rate hängen an allen Tagen davor.

Die Regeln halten `TankSeriesTest` (einmal je Tank und Stichtag, nur der
Stand, Zeitraum als Ausschnitt, rund 130 Byte je Tag) und
`LastMeasuredOnceTest`.

**Gemessen** abwechselnd alt und neu auf demselben Rechner, je Runde ein
eigener Server, Median aus drei Runden mit je drei Abrufen. Während der
Messung liefen andere Prozesse (Last 4 bis 10 bei 10 Kernen); die Zahlen sind
deshalb höher als die Spalte „10 Jahre“ oben und nur untereinander
vergleichbar. Die Spalte oben und die Grenzen des Tests bleiben unverändert.

| Ansicht · Anfrage (10 Jahre) | v3.12 | v3.13 |
|---|---:|---:|
| Übersicht · Zusammenfassung | 2,27 s | 1,11 s |
| Übersicht · Termine (90 Tage) | 1,87 s | 1,03 s |
| Verbrauchsart · Gas: Vertragsstatus/Saldo | 295 ms | 173 ms |
| Jahresbericht · Modell (Druckansicht) | 3,14 s | 1,36 s |
| Jahresbericht · Modell mit Anhang | 3,63 s | 1,86 s |
| Prognose-Werkstatt · Gas: Szenario „Kalter Winter“ | 390 ms | 206 ms |

Die übrigen elf Anfragen der Tabelle oben sind alt und neu gleich schnell
(Unterschiede bis 5 %, im Rahmen der Messunruhe). Mit Heizöltank über zehn
Jahre (`--tank`): Verbrauch je Monat 30 → 23 ms, Bestand 13 → 12 ms,
Prognose 36 → 24 ms.

**Ein Tank über 75 Jahre** (`--tank --tank-years 75`, sonst zehn Jahre):

| Anfrage | v3.12 | v3.13 |
|---|---:|---:|
| Übersicht · Zusammenfassung | 2,57 s · 134 MB | 1,32 s · 112 MB |
| Übersicht · Termine (90 Tage) | 2,07 s · 134 MB | 1,25 s · 112 MB |
| Jahresbericht · Modell (Druckansicht) | 3,28 s · 146 MB | 1,57 s · 126 MB |
| Jahresbericht · Modell mit Anhang | HTTP 500 · 154 MB | 2,03 s · 132 MB |
| Heizöl · Verbrauch je Monat | 186 ms · 88 MB | 145 ms · 54 MB |
| Heizöl · Bestand (Tankbuch) | 76 ms · 64 MB | 72 ms · 52 MB |

Zeit am Server wie oben; Speicher als Spitze je Anfrage in einem eigenen
PHP-Prozess ohne Grenze. Mit der Grenze des Servers (`memory_limit = 128M`)
scheiterte unter v3.12 am Server der Anhang, im eigenen Prozess auch die
Druckansicht (Fehler 500); unter v3.13 kommen beide durch, der Anhang knapp an
der Grenze. Ein Tankbuch über 75 Jahre hält jetzt rund 3 MB statt 18 MB.

**Was bleibt:** Das Schaufenster mit Heizöl und Pellets, bis 2099
fortgeschrieben (Skeptiker-Lauf zu v3.12.0), braucht für Übersicht, Agenda,
Jahresbericht und Kalender weiter mehr als 128 MB: 134 bis 142 MB statt 164
bis 176 MB; nur die Empfehlungen passen jetzt (116 MB). Der Rest liegt nicht
mehr im Tank, sondern in allen Zählern über 77 Jahre: Monatszeilen (rund
32 MB), Temperaturen (15 MB), das Gradtage-Raster der Heizgrenze (15 MB) und
die Tagesabschnitte (14 MB). Das gehört zu N1006.

## v3.14.0: Speicher bei vielen Jahren Tageswerten

Mit der PHP-Vorgabe `memory_limit = 128M` brach bei **zwanzig Jahren**
Tageswerten für fünf Zähler der Jahresbericht mit Anhang mit Fehler 500 ab, in
einer zweiten Messung auch die Zusammenfassung der Übersicht. Welche Anfrage
scheitert, hängt an der Reihenfolge: Der eingebaute Server rechnet die Anfragen
nacheinander in einem Prozess, und eine Anfrage trägt einen Teil des Speichers
der vorigen mit. Ein Fehler im Code war es nicht.

**Das Werkzeug** misst seit v3.14.0 auch den Speicher:

- `--memory`: je Endpunkt ein frischer Server ohne Grenze. Gemessen wird die
  Spitze je Anfrage, *genutzt* (die belegten Speicherstücke) und *belegt*
  (Blöcke zu 2 MB, an denen PHP die Grenze prüft).
- `--memory-limit 128M`: die Grenze des Servers für die Zeitmessung, sonst die
  der php.ini.
- `--root <Verzeichnis>`: misst einen anderen Stand, etwa die Basis eines
  Pakets gegen die Arbeitskopie.
- Die Ausgabe ordnet die Zeilen über Ansicht und Anfrage zu. Bis v3.13 brach
  sie ab, wenn die Sätze verschieden viele Endpunkte hatten (Beispieldaten mit
  Heizöltank, großer Haushalt ohne). Der Status ist der schlechteste aller
  Abrufe, nicht der des letzten.

**Was v3.14.0 spart:** Die Tagesabschnitte der Monatsrechnung
(`[von, bis, Menge]`, je Zähler und Anfrage gemerkt) tragen ihre Tage als Text
mit genau zehn Zeichen statt direkt aus `DateTime::format()` (unter PHP 8.5
rund 250 Byte je Text). Ein Abschnitt kostet rund 320 statt 750 Byte, bei
täglichen Ständen ist das ein Abschnitt je Tag: Bei zwanzig Jahren für fünf
Zähler braucht jede große Anfrage rund 14 MB weniger (Tabelle). Die Werte
bleiben gleich, alt gegen neu byte-gleich
(Monatszeilen, Vertragsstatus, Abrechnungsjahr, Übersicht, Jahresbericht mit
Anhang, Werkstatt, Tankbuch) an den Beispielhaushalten, am unordentlichen
Testhaushalt und an großen Haushalten. Den Rest hält `CoverageSpanSizeTest`.

Spitze je Anfrage ohne Grenze, genutzt (in Klammern belegt), in MB; fünf Zähler
mit Tageswerten, PHP 8.5 mit OPcache:

| Anfrage | 10 Jahre v3.13 | 10 Jahre v3.14 | 20 Jahre v3.13 | 20 Jahre v3.14 | Tank über 75 Jahre v3.13 | Tank über 75 Jahre v3.14 |
|---|---:|---:|---:|---:|---:|---:|
| Übersicht · Zusammenfassung | 54,1 (60) | 46,8 (52) | 105,2 (114) | 90,7 (98) | 95,9 (106) | 88,7 (100) |
| Übersicht · Termine (90 Tage) | 54,0 (58) | 46,8 (50) | 105,2 (112) | 90,7 (98) | 95,9 (102) | 88,6 (96) |
| Jahresbericht · Modell (Druckansicht) | 54,8 (74) | 47,6 (66) | 105,4 (128) | 90,9 (114) | 96,1 (116) | 88,8 (108) |
| Jahresbericht · Modell mit Anhang | 59,2 (80) | 51,9 (72) | 105,4 (134) | 90,9 (120) | 96,1 (124) | 88,8 (114) |

Die übrigen Anfragen brauchen bei zwanzig Jahren höchstens 46 MB genutzt. Mit
128 MB und fünf Abrufen je Endpunkt: unter v3.13 bei zwanzig Jahren zweimal
Fehler 500, unter v3.14 in drei Runden alle Antworten 200, beim Tank über
75 Jahre in zwei Runden ebenso, mit wenig Abstand zur Grenze. Ein Haushalt
mit mehr Zählern oder mehr Jahren braucht mehr als 128 MB.

**Wie viel genutzt geht, mit der ganzen Folge des Werkzeugs** (fünf Abrufe je
Endpunkt) unter verschiedenen Grenzen; Anteil = größte genutzte Spitze ohne
Grenze ÷ Grenze:

| Haushalt | Stand | Grenze | Anteil | Ergebnis |
|---|---|---:|---:|---|
| 10 Jahre | v3.14 | 80 MB | 65 % | alle 200 |
| 10 Jahre, Tank über 75 Jahre | v3.14 | 136 MB | 65 % | alle 200 |
| 20 Jahre | v3.14 | 136 MB | 67 % | alle 200 |
| 10 Jahre, Tank über 75 Jahre | v3.14 | 128 MB | 69 % | alle 200 (zwei Runden) |
| 20 Jahre | v3.14 | 128 MB | 71 % | alle 200 (drei Runden) |
| 10 Jahre | v3.14 | 72 MB | 72 % | alle 200 |
| 10 Jahre | v3.14 | 64 MB | 81 % | Jahresbericht (beide) Fehler 500 |
| 20 Jahre | v3.13 | 128 MB | 82 % | Zusammenfassung und Anhang Fehler 500 |

Bis 72 % kam jede Folge durch, ab 81 % nicht: Ohne Grenze belegt PHP für eine
Anfrage das 1,28- bis 1,39-Fache des genutzten Speichers (Blöcke zu 2 MB).

**Eine Schätzung aus der Datenmenge trägt nicht.** Geplant war ein Hinweis der
Diagnose, wenn `memory_limit` für die gespeicherten Daten zu knapp wird. Der
Bedarf hängt aber an der Form der Daten: Bei Tageswerten zählen die Ablesungen,
bei langen Verläufen mit vielen Zählern die Monatszeilen und das
Gradtage-Raster je Zähler und Monat, bei Tanks die Tagesabschnitte des
Tankbuchs. Eine Regel, die an den großen Haushalten stimmte, unterschätzte das
bis 2099 fortgeschriebene Schaufenster deutlich; eine zweite mit diesen Teilen
unterschätzte einen Haushalt außerhalb ihrer Herleitung ebenfalls. Darum gibt
es keinen Hinweis aus der Datenmenge; die Doku nennt die Messwerte und das
Zeichen im Protokoll der App ([Webserver](../betrieb/webserver.md#upload-grenzen-und-php-speicher-v310)).
*(v3.15.0)* **Gemessen statt geschätzt:** Die Diagnose warnt, sobald die
höchste gemessene Spitze einer Anfrage der letzten Tage („Speicher je Anfrage“)
<!-- doc-claim: memory-tight -->75 %<!-- /doc-claim --> der heutigen Grenze
erreicht; bis 72 % kam oben jede Folge durch, ab 81 % nicht. Eine angehobene
Grenze beendet die Warnung.
Die **75 Jahre** des Schaufensters bleiben eine Bekannte Grenze.

## v3.14.0: Ergebnisse über Anfragen (N1006)

Seit v3.14.0 **merkt sich die App die Monatswerte jedes Zählers** zwischen zwei
Anfragen in `data/cache/` ([Webserver](../betrieb/webserver.md#ergebnisse-über-anfragen-v3140)).
Übersicht, Termine, Einordnung und PV rechnen sie dann nicht mehr jede für sich
neu. **Die Werte bleiben gleich:** alt gegen neu byte-gleich an allen Endpunkten
der Tabelle oben und je Zähler an den Ansichten der Verbrauchsart, an den
Beispielhaushalten, am unordentlichen und am Rand-Haushalt, mit Cache, ohne
Cache und nach einer Änderung zwischen zwei Anfragen.

**Gemessen** mit `--cache aus|kalt|warm` (aus: `ET_CACHE=off`; kalt: vor jedem
Abruf geleert; warm: der Aufwärmlauf füllt ihn), abwechselnd alt und neu, bei
zehn Jahren zwei Runden (das Mittel), bei zwanzig eine. Vorher ruft das
Werkzeug einmal die Zusammenfassung ab: Sie legt beim ersten Mal die Kennung
der Installation an, und nach jedem Schreiben merkt die App zwei Sekunden lang
nichts. Während der Messung liefen andere Prozesse (Last 2 bis 6 bei 10
Kernen); die Zahlen sind nur untereinander vergleichbar. Die Spalte
„10 Jahre“ oben und die Grenzen des Tests bleiben unverändert.

| Anfrage | 10 Jahre alt | 10 Jahre kalt | 10 Jahre warm | 20 Jahre alt | 20 Jahre kalt | 20 Jahre warm |
|---|---:|---:|---:|---:|---:|---:|
| Übersicht · Zusammenfassung | 1,19 s | 1,20 s | 680 ms | 3,37 s | 3,43 s | 1,67 s |
| Übersicht · Termine (90 Tage) | 1,08 s | 1,08 s | 565 ms | 3,05 s | 3,15 s | 1,38 s |
| Übersicht · Einordnung | 425 ms | 434 ms | 8 ms | 1,59 s | 1,63 s | 14 ms |
| Verbrauchsart · Gas: Verbrauch je Monat | 170 ms | 172 ms | 37 ms | 594 ms | 603 ms | 77 ms |
| Verbrauchsart · Gas: Vertragsstatus/Saldo | 186 ms | 190 ms | 60 ms | 662 ms | 670 ms | 154 ms |
| Verbrauchsart · PV: Eigenverbrauch | 300 ms | 312 ms | 10 ms | 859 ms | 864 ms | 18 ms |
| Abrechnungsperioden · Gas: Perioden je Zähler | 320 ms | 319 ms | 183 ms | 1,17 s | 1,23 s | 676 ms |
| Jahresbericht · Modell (Druckansicht) | 1,41 s | 1,39 s | 894 ms | 3,85 s | 3,90 s | 2,17 s |
| Jahresbericht · Modell mit Anhang | 1,92 s | 1,91 s | 1,37 s | 5,60 s | 5,78 s | 4,02 s |
| Summe aller 17 Anfragen | 8,14 s | | 4,29 s | 24,5 s | | 11,4 s |

- **Warm** antwortet die Zusammenfassung bei zehn Jahren 43 % schneller, bei
  zwanzig 51 %; die Summe aller Anfragen sinkt um 47 bzw. 54 %. Ablesungen
  (Liste) und Flexibilität rechnen keine Monatswerte und bleiben gleich.
- **Kalt** (erste Anfrage nach einer Änderung) kostet das Merken bis 3 %.
- **Cache aus** ist so schnell wie alt (Unterschiede bis 2 %, Messunruhe).
- **Speicher je Anfrage** (ohne Grenze, genutzt): warm höchstens 0,2 MB mehr
  als alt (Zusammenfassung bei zwanzig Jahren 90,9 statt 90,7 MB), belegt
  gleich, bis auf den Anhang bei zehn Jahren mit einem Block mehr (74 statt
  72 MB); wo die Monatswerte die Anfrage tragen, deutlich weniger (Einordnung
  bei zwanzig Jahren 11,8 statt 42,6 MB). Kalt wie alt. Die gemerkten Zeilen
  stehen im Eintrag mit ihren Schlüsseln je Form nur einmal; sonst lag ein
  Treffer rund 1 MB über der Rechnung. Mit `memory_limit = 128M` liefen bei
  zwanzig Jahren alle Abrufe mit 200 (je drei Runden kalt und warm).
- **Was der Cache nicht spart:** Saldo, Abrechnungsjahr und Jahresbericht lesen
  weiter alle Ablesungen und rechnen ihre Grundlage je Anfrage (Rechnung prüfen,
  Abschläge); darum bleibt der Jahresbericht mit Anhang die langsamste Anfrage.

## v3.15.0: Sicherung einspielen Datei für Datei

Bis v3.14 las die App eine Sicherung als ganzen Text, dekodierte sie mit `json_decode` und jeden Beleg noch einmal mit
`base64_decode`: rund das **Zweieinhalbfache** der Sicherung im Speicher. Seit v3.15.0 liest sie in Stücken zu 1 MiB;
die Töpfe gehen wie bisher durch `json_decode`, jeder Beleg wird nur gemessen und nach der Prüfung von seiner Stelle in
der Datei noch einmal gelesen und geschrieben (API-Referenz, „Belege in der Sicherung“). Der Snapshot davor schreibt
jeden Beleg in Stücken zu 768 KiB.

Gemessen am 21.12.2026 mit dem Schaufenster und erfundenen PDFs zu je 1 MiB, Spitze je Anfrage (belegter Speicher, wie
PHP die Grenze prüft), dieselbe Installation:

| PDFs (Sicherung) | Weg | v3.14 (Basis) 128 / 512 / 768 MB | v3.15.0, Mac | v3.15.0, Docker-Image, ein Kern |
|---|---|---|---|---|
| 50 (70 MB) | hochladen | Abbruch / 173 MB / 173 MB | 6 bis 8 MB | 6 bis 12 MB, 5 bis 9 s |
| 50 (70 MB) | Datei auf dem Server | Abbruch / 169 MB / 169 MB | 10 MB | 10 bis 16 MB, 1 s |
| 200 (280 MB) | hochladen | `413` (Grenze 256 MB) | 6 bis 8 MB | 6 bis 12 MB, 6 bis 18 s |
| 200 (280 MB) | Datei auf dem Server | Abbruch / Abbruch / 671 MB | 10 MB | 10 MB, 3 s |
| 500 (700 MB) | hochladen | `413` (Grenze 256 MB) | 6 bis 10 MB, 39 bis 48 s (siehe unten) | 6 bis 12 MB, 11 bis 26 s |
| 500 (700 MB) | Datei auf dem Server | Abbruch bei allen drei | 10 MB, 5 bis 14 s | 16 MB, 8 s |

- Jede Grenze von 128, 512 und 768 MB gab dieselben Zahlen; der Speicher hängt nicht mehr an den Belegen. Töpfe und
  Viertelstundenreihen gehen wie bisher auf einmal durch `json_decode` (bei vielen Jahren Tageswerten zählt das, oben).
- „Hochladen“ heißt Trockenlauf und Einspielen; im Image auch mit fehlenden Belegdateien, die der zweite Durchgang aus dem
  Körper der Anfrage schreibt. „Datei auf dem Server“ ist eine gespeicherte Sicherung (`…/snapshots/{name}/restore`).
- Mac: `php -S` (PHP 8.6). Uploads von 700 MB, die unter hoher Last des Rechners länger als rund 60 s dauerten, endeten
  ohne Antwort (curl ohne Statuszeile, kein Eintrag der App); die Ursache ist nicht geklärt. Mit weniger Last kamen
  Trockenlauf und Einspielen durch (39 und 48 s, Spitze 6 und 10 MB, alle 501 PDFs). Das Docker-Image (nginx und
  PHP-FPM, `--cpus=1`) nahm jeden Upload an.
- Die Zeiten im Image enthalten den Upload über das Netz von Docker Desktop; der Rechenanteil ist der kleinere.
- Der Test `BackupLargeRestoreTest` hält es fest: sechs PDFs zu 9 MiB (Sicherung rund 72 MB) mit `memory_limit = 32M`,
  hochgeladen und als gespeicherte Sicherung.

## Was bleibt — und die Schwelle für N1006

Offen, weil kein kleiner und sicherer Eingriff:

- **Jede Anfrage liest die Dateien neu.** Zehn Jahre Tagesablesungen sind je
  Zähler eine JSON-Datei von 0,7 bis 1 MB; jede Anfrage liest und dekodiert sie.
  Seit v3.14.0 teilen die Anfragen die Monatswerte der Zähler
  ([oben](#v3140-ergebnisse-über-anfragen-n1006)), nicht aber die Ablesungen und
  die Grundlage von Saldo und Abrechnungsjahr.
- Home Assistant fragt die Zusammenfassung alle paar Minuten ab; der Browser
  fragt vor jeder Anzeige nach (seit v3.14.0 `Cache-Control: private, no-cache`
  mit `ETag`, ohne Änderung `304`; bis v3.13 `max-age=300`).

**Schwelle:** N1006 wird nötig, sobald die **Zusammenfassung
(`/api/summary`) auf dem Entwicklungsrechner länger als 300 ms** braucht. Auf
einem NAS oder Raspberry Pi ist mit dem Drei- bis Fünffachen zu rechnen
(Annahme aus der Rechenleistung, nicht gemessen), also mit 1 bis 1,5 s je
Abruf und einer spürbar zähen Übersicht. Seit v3.7.0 liegt die Schwelle bei
rund **7,5 Jahren täglicher Ablesungen für fünf Zähler (etwa 13.500
Ablesungen im Haushalt)**; unter v3.6.0 lag sie bei etwa vier Jahren. Mit
monatlichen Ablesungen ist sie praktisch unerreichbar. Wer viele Jahre
Tageswerte importiert, ist der Fall, für den N1006 kommt — vorher mit
`tools/measure-large-household.mjs` nachmessen, gern mit der eigenen
Zählerzahl (`--years`).

## Der Test

`tests/large-data.test.mjs` läuft **in der CI**, mit großzügigen Schranken:
Jeder Endpunkt muss unter dem **Zehnfachen** seines Werts aus der Spalte
„10 Jahre“ bleiben (mindestens 500 ms). Ein GitHub-Runner ist langsamer als der
Entwicklungsrechner und schwankt; eine enge Schranke würde wackeln, gar keine
ließe einen Rückfall in quadratische Laufzeit durch (v3.6.0: bei zehn Jahren
bis fünfmal langsamer, bei zwanzig bis siebenmal). Ohne Zeitbezug prüft er,
dass jede Anfrage mit 200 und vollständigen Daten antwortet. Lokal prüft
`ET_PERF_STRICT=1 node tests/large-data.test.mjs` gegen den gemessenen Wert
plus 50 %. Die Richtwerte im Test und die Spalte „10 Jahre“ oben müssen
übereinstimmen; der Test vergleicht beide.

---

[← Tests](tests.md) · [Kompendium-Index](../README.md)
