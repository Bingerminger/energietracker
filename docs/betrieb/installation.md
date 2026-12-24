# Installation & Betrieb

**Deutsch** · [English](../en/betrieb/installation.md)

[← Kompendium-Index](../README.md)

Energietracker ist bewusst **abhängigkeitsfrei**: kein Composer, kein
npm-Build, keine Datenbank, kein externer Dienst zur Laufzeit — außer
Open-Meteo für den Temperaturabgleich (seit v2.8.0 einmal am Tag automatisch,
abschaltbar unter *Verbindungen → Wetterdaten → Wetter automatisch füllen*)
und, nur auf Knopfdruck, die Ortssuche (seit v2.12.0) — dazu, nur wenn du ihn
einträgst, ein eigener Texterkennungsdienst im Heimnetz, und, nur auf
Knopfdruck, der Abruf der Börsenstrompreise von SMARD (beides seit v3.1.0;
seit v3.15.0 bei Ausfall oder Lücken im selben Knopfdruck von Energy-Charts). Es
genügt ein PHP-fähiger Webserver und ein Browser.

---

## 1. Voraussetzungen

| Komponente | Mindestens | Empfohlen | Zweck |
|---|---|---|---|
| PHP | 8.4 | 8.6 | Backend-Laufzeit; die CI prüft 8.4 bis 8.6, das Docker-Image bringt seit v3.15.0 8.6 mit (v3.4.0 bis v3.14 8.5; Mindestversion 8.4 seit v3.13.0, 8.3 in v3.12, 8.2 von v3.1.0 bis v3.11.0, vorher 8.4) |
| PHP-Erweiterungen | `mbstring`, `ctype`, `filter`, `iconv` | dazu `curl`, `openssl`, `posix` | `mbstring` für Texte (bis v3.14 stand hier „optional“, die App braucht es aber); `iconv` für den PDF-Bericht; `curl` für Abrufe übers Netz (Wetterdaten, Börsenstrompreise, Texterkennung, Home Assistant, evcc); `openssl` prüft eigene Zertifikate, `posix` nennt bei fehlenden Schreibrechten Benutzer und Gruppe; `json` ist seit PHP 8 fest eingebaut. Das Docker-Image prüft sie beim Bau (v3.15.0) |
| Webserver | PHP built-in server | Apache/nginx | Auslieferung |
| Browser | aktueller Chromium/Firefox/Safari | dito | SPA-Frontend (ES-Module) |

Es werden **keine** PHP-Pakete via Composer benötigt. Der PDF-Bericht
wird von einem eigenen, eingebauten PDF-Writer erzeugt — kein mPDF,
kein `gd`. `iconv` (Teil der meisten PHP-Distributionen) braucht der Bericht
für Umlaute, Titel und Lesezeichen im PDF; ohne `iconv` bricht er ab (bis
v3.14 stand hier, er bleibe dann funktionsfähig).

Bestandsdaten kommen als CSV über die App herein (§6). Python braucht der
Energietracker nicht, auch nicht im Docker-Image (seit v3.10.0).

### Arbeitsspeicher und Prozessor *(v3.14.0)*

<!-- doc-claim: ram -->
- **Arbeitsspeicher: mindestens 512 MB, besser 1 GB** für das Gerät oder den
  Container. **Ein Prozessorkern reicht.** Mit einem Beispielhaushalt braucht
  ein PHP-Prozess rund 50 MB; Haushalte mit vielen Jahren Werten brauchen mehr.
- **Der erste Aufruf nach einem Neustart dauert länger:** Die App merkt sich
  Rechenergebnisse in `data/cache/` und rechnet sie nach einem Neustart oder
  einer Änderung der Daten neu. Danach antworten die Seiten wieder schnell.
- Das Docker-Image erlaubt einem PHP-Prozess höchstens **768 MB**
  (`memory_limit`, [Docker-Betrieb](docker.md)).

**Eigener Webserver: PHP-Prozesse begrenzen.** Jede gleichzeitige Anfrage
belegt einen eigenen PHP-Prozess, und `memory_limit` ist die **Obergrenze je
Prozess**, nicht für alle zusammen. Auf einem kleinen Gerät begrenzt du deshalb
die Zahl der Prozesse. **Für einen Haushalt reichen 1–2.**

lighttpd mit FastCGI (im Block von `fastcgi.server`):

```text
"max-procs" => 1,
"bin-environment" => ( "PHP_FCGI_CHILDREN" => "1" ),
```

PHP-FPM (im Pool, etwa `www.conf`):

```ini
pm = ondemand
pm.max_children = 2
```

Was dein Haushalt je Anfrage wirklich braucht, zeigt **Einstellungen →
System → „Speicher je Anfrage“** (mit „Technik und Anbindungen zeigen“). Liegt der Wert nah an
`memory_limit`, setz die Grenze höher oder gib dem Gerät mehr Speicher. *(v3.15.0)*
Ab 75 % der Grenze zeigt die Diagnose dort eine Warnung.

---

## 2. Schnellstart (lokaler Test)

```bash
# 1. Repository auspacken / klonen
cd energietracker

# 2. Mit dem eingebauten PHP-Server starten — immer mit router.php
php -S 127.0.0.1:8080 router.php

# 3. Browser öffnen
#    http://127.0.0.1:8080
```

> Ohne `router.php` liefert der eingebaute Server **jede** Datei aus, auch
> `data/` mit allen Nutzdaten. Und nur auf `127.0.0.1` starten — er ist für
> die Entwicklung gedacht, nicht für andere im Netz.

Beim ersten Aufruf legt der **Migrator** automatisch die Datenstruktur
unter `data/` an und hebt sie auf das aktuelle Schema (**1.8.0**). Es ist
kein manueller Schritt nötig. Ein komplett leeres Verzeichnis wird seit
v1.9.1 als Erststart erkannt; seit v3.14.0 **ohne Zähler** (bis v3.13 mit
leeren Zählern für Gas, Strom, Wasser, Fernwärme und Heizwärme). Im Browser beginnt dann der Assistent; an der Station „Ansehen oder einrichten“
fragt er **„Wie möchtest du anfangen?“**
([Erste Schritte](../einstieg/erste-schritte.md)).

### Beispielhaushalt laden

Das Repository enthält unter `demo-data/` einen vollständigen
Beispieldatensatz für **alle acht** Verbrauchsarten (Gas, Strom,
Wasser, Fernwärme, Heizöl, Pellets, PV-Einspeisung, PV-Erzeugung),
inklusive realistischer Tankgrößen und Lieferkadenz. Am bequemsten lädst
du ihn in der App über **„Beispielhaushalt ansehen“** im Assistenten
(F1007, mit Sicherung davor und „Verlassen“ zurück). Alternativ per
Dateisystem in ein **leeres** Datenverzeichnis:

```bash
# Datenverzeichnis durch die Demo-Daten ersetzen (Vorsicht: überschreibt!)
rm -rf data && cp -r demo-data data
php -S 127.0.0.1:8080 router.php
```

Die Demo-Daten tragen `schema_version: 1.1.0` und werden beim ersten Start
automatisch auf den aktuellen Stand migriert (additiv, verlustfrei). Der
Migrationspfad (1.0.0 → aktuelles Schema) wird
weiterhin abgesichert, jetzt über einen separaten Migrations-Smoke in
der CI statt über den Demo-Start.

---

## 3. Produktivbetrieb

### 3.1 Apache und 3.2 nginx

`api.php` ist der API-Einstiegspunkt, `index.php` liefert die Oberfläche; die
App ruft die API als `api.php/api/…` auf und navigiert per Hash (`#/…`).
Apache braucht die mitgelieferte `.htaccess` (`AllowOverride FileInfo`), nginx
die Regeln aus `docker/nginx.conf`. Beides steht vollständig, mit VirtualHost,
`server`-Block und Synology Web Station, unter
**[Webserver: Apache und nginx](webserver.md)** — bis v2.13 gab es hier eine
zweite, verkürzte Fassung.

### 3.3 Schreibrechte

Der Webserver-Benutzer braucht **Schreibrecht** auf `data/` (inklusive
`data/backups/`). Schreibende Anfragen laufen nacheinander (Sperre auf
`data/.write.lock`, seit v2.5.3), jede Datei wird atomar geschrieben
(temporäre Datei, dann Umbenennen; seit v2.6.0 vorher `fsync`); ein
Abbruch mitten im Schreiben hinterlässt keine halbe Datei. Eine Sicherung schreibt
viele Dateien: Endet der Prozess mittendrin, meldet `/api/health` seit v3.12.0
`checks.restore` mit der Sicherung von vorher (`pre-restore-…`), die du unter
Daten und Sicherung wiederherstellst. Die System-Diagnose
(`Einstellungen → System → System-Diagnose`, bzw. `GET /api/diagnostics`)
zeigt an, ob die Schreibrechte korrekt gesetzt sind.

### 3.4 Datenverzeichnis verschieben (`ET_DATA_DIR`)

Standardmäßig liegt der JSON-Speicher unter `./data` relativ zu
`api.php`. Seit **v1.4.4** kann die Umgebungsvariable `ET_DATA_DIR`
einen beliebigen absoluten Pfad erzwingen — sinnvoll für getrennte
Daten-/Code-Mounts, mehrere Instanzen oder schreibgeschützte
Code-Deployments:

```bash
ET_DATA_DIR=/srv/energietracker-data php -S 127.0.0.1:8080 router.php
```

Bei Apache via `SetEnv ET_DATA_DIR /srv/…` im VirtualHost, bei nginx +
PHP-FPM via `fastcgi_param ET_DATA_DIR /srv/…;`. Fehlt die Variable,
bleibt es beim Standardpfad `./data` — vollständig abwärtskompatibel.
Der `realpath`-Traversal-Schutz in `JsonStore` (ebenfalls v1.4.4)
greift unabhängig vom gewählten Verzeichnis.

---

## 4. Datensicherung

Es gibt drei sich ergänzende Mechanismen:

1. **Vollständige Sicherung (JSON)** (`Einstellungen → Daten und Sicherung → Sicherung und Wiederherstellung`):
   eine einzelne JSON-Datei im Format `3.0`, die *alle* Verbrauchsarten,
   Zähler, Verträge, Lieferungen, Temperaturen und Einstellungen enthält und
   sich wieder einspielen lässt. Das ist das maßgebliche Sicherungsformat.
2. **Sicherung speichern** *(v3.15.0; bis v3.14 „Snapshot speichern“)*: legt eine Kopie im Datenverzeichnis unter
   `data/backups/` ab („Gespeicherte Sicherungen“) — nützlich vor riskanten Aktionen. Automatisch
   entsteht einer vor jedem Einspielen einer Sicherung (`pre-restore-…`) und seit
   **v2.5.3** vor jeder Schema-Migration beim Update
   (`pre-migration-<alte Version>_…`). Bis v2.5.2 behauptete diese Stelle
   den Migrations-Snapshot, ohne dass es ihn gab.
3. **CSV-Export**: tabellarisch je Datensatz (Monatsübersicht,
   Zählerstände bzw. Lieferungen, Temperaturreihe) für Excel/LibreOffice
   — ergänzend, **nicht** als vollständige Sicherung gedacht (nicht
   wieder-importierbar).

Das schlichte Kopieren des gesamten `data/`-Verzeichnisses ist ebenfalls
eine vollständige Sicherung.

---

## 5. Update auf eine neue Version

1. **Sicherung herunterladen** (*Einstellungen → Daten und Sicherung → Sicherung und Wiederherstellung →
   Sicherung herunterladen*) oder das `data/`-Verzeichnis kopieren. Das ist
   der einzige Rückweg: Eine Schema-Migration lässt sich nicht umkehren.
2. **CHANGELOG lesen** — was unter „Migration" steht, betrifft dich.
3. Programmdateien ersetzen (alles außer `data/`). Docker:
   [Updates durchführen](docker.md#updates-durchführen). Seit v3.4.0 gehört
   `docs/` dazu: Die Hilfe zeigt das Handbuch aus diesem Verzeichnis, passend
   zur Version — fehlt es, meldet sie jede Seite als nicht vorhanden.
4. App im Browser aufrufen — der Migrator hebt das Schema bei Bedarf
   automatisch und idempotent an. Seit v2.5.3 legt er vorher einen
   Snapshot in `data/backups/` an. Scheitert der Snapshot (z. B. Platte
   voll), läuft die Migration trotzdem, und das Log meldet es —
   deshalb Schritt 1.

Ein Downgrade auf eine ältere Schema-Version wird **nicht** unterstützt;
neuere Verbrauchsarten würden von alten Versionen ignoriert. Zurück geht
es nur mit der alten Programmversion **und** der Sicherung aus Schritt 1.

Eine alte private **v0.9.0**-Sicherung liest seit v3.4.0 keine Version mehr
ein: v3.3.0 installieren, dort unter Einstellungen → Daten → Migration aus
v0.9.0 einspielen, dann wie oben aktualisieren. Ein Datenverzeichnis im
Aufbau von v0.9.0 wandelt die App beim ersten Start weiterhin um.

---

## 6. Bestandsdaten übernehmen

Alte Zählerstände kommen am besten als **CSV** in die App: je Zähler über
Haushalt → Zähler → **CSV-Import** (Datum und Stand, Semikolon oder Komma, mit
Vorschau vor dem Schreiben); Temperaturen unter Verbindungen → Wetterdaten.
Aus Excel: Blatt als CSV speichern.

> Den alten Excel-Import aus v1.0.0 (ein Python-Skript, seit v2.14.0 als
> veraltet gekennzeichnet) gibt es seit v3.10.0 nicht mehr. Der CSV-Import
> kann mehr: alle Verbrauchsarten, eine Vorschau und den Weg in einen
> Container.

---

[← Kompendium-Index](../README.md) ·
[Architektur →](../entwicklung/architektur.md)

---

## Docker-Betrieb

Ab **v1.7.3** gibt es ein offizielles Multi-Arch-Image
(`ghcr.io/bingerminger/energietracker`, `linux/amd64` + `linux/arm64`).
Der schnellste Start:

```bash
docker compose up -d        # → http://localhost:8080
```

Ausführliche, einsteigerfreundliche Anleitung (Volumes, Updates, Logs,
Umgebungsvariablen, Fehlersuche) im eigenen Kapitel:
**[Docker-Betrieb (für Einsteiger)](docker.md)**. Dort stehen auch die
Vorlagen für Synology, Unraid, CasaOS/ZimaOS und Umbrel (die drei letzten seit
v3.1.0, Dateien unter `deploy/`).

---

## Home Assistant OS

Seit **v3.5.0** gibt es den Energietracker als App für Home Assistant OS
(früher „Add-on“, Repository `https://github.com/Bingerminger/energietracker-ha`):
dasselbe Image, aufgerufen über die Seitenleiste von Home Assistant, Anmeldung
über dessen Benutzer, Daten in dessen Sicherungen — ohne eigenen Docker-Host.
Seit v3.14.0 ist die App nicht mehr als experimentell gekennzeichnet.
**Empfehlung:** Auf der Info-Seite der App **„Automatische Updates“**
einschalten, dann kommt jede neue Version von selbst; nach der Installation
dort auch **„In Seitenleiste anzeigen“** einschalten (ab Werk aus). Installation,
Unterschiede zum Docker-Betrieb und Umzug:
**[Als App in Home Assistant OS](../anleitungen/home-assistant.md#als-app-in-home-assistant-os)**.
