# Webserver: Apache und nginx

**Deutsch** · [English](../en/betrieb/webserver.md)

[← Kompendium-Index](../README.md)

Das Docker-Image bringt seinen Webserver mit ([Docker](docker.md)). Diese Seite
ist für den Betrieb auf einem vorhandenen Webserver mit PHP 8.4 oder neuer
(seit v3.13.0; 8.3 in v3.12, vorher 8.2) — Apache (auch die Synology Web Station) oder
nginx. Die Regeln sind in beiden Fällen dieselben und stammen aus der
getesteten Konfiguration des Images (`docker/nginx.conf`) bzw. der
mitgelieferten `.htaccess`:

1. **Nur Auslieferungsgut ausliefern.** `data/` (alle Nutzdaten und Sicherungen),
   `src/`, `tests/`, `scripts/`, `docker/`, `docs/`, `demo-data/`, `vendor/`,
   seit v3.1.0 auch `tools/`, `dist/` und `deploy/` (Vorlagen für Unraid,
   CasaOS und Umbrel), alle Punktdateien (`.git/`, `.env` …) und die
   Projektdateien im Wurzelverzeichnis (`composer.json`, `Dockerfile`,
   `VERSION`, `*.md`) gehören nie über HTTP heraus.
2. **API über `api.php`.** Die Oberfläche ruft `api.php/api/…` auf; Umschreiben
   ist nicht nötig. *(v3.13.0)* Wie nginx schreibt die mitgelieferte `.htaccess`
   (mit `mod_rewrite`) zusätzlich `/api/…` auf `api.php` um, etwa
   `…/api/ingest` für Home Assistant.
3. **Oberfläche über `index.php`.** Navigiert wird per Hash (`#/…`).
4. **Cache-Header.** Anwendungscode und Sprachkataloge immer revalidieren,
   Schriften lange behalten — sonst liefert ein Browser nach einem Update alte
   Module ([Fehlersuche](fehlersuche.md)).
5. **Den `Authorization`-Header an PHP weiterreichen** — sonst scheitert der
   Home-Assistant-Push mit 401.
6. **Schreibrecht** für den Webserver-Benutzer auf `data/`
   ([Installation → Schreibrechte](installation.md#33-schreibrechte)).
7. **Genug Platz für große Anfragen** — seit v3.1.0 stehen Belege in der Sicherung
   ([Upload-Grenzen](#upload-grenzen-und-php-speicher-v310)).

---

## Apache

Die mitgelieferte `.htaccess` setzt Punkt 1, 2 (`/api/…`), 4 und 5 um,
`data/.htaccess` ist die zweite Sicherung. Voraussetzungen:

- `AllowOverride` mindestens `FileInfo` für das Projektverzeichnis,
- die Module `mod_rewrite` (oder ersatzweise `mod_alias`, seit v3.4.0; dann
  geht die API nur über `api.php/api/…`), `mod_headers` und `mod_setenvif`,
- PHP 8.4 oder neuer (PHP-FPM oder `mod_php`; geprüft mit 8.4 bis 8.6).
  Ubuntu 24.04 und RHEL, AlmaLinux oder Rocky Linux 10 bringen PHP 8.3 mit:
  Unter Ubuntu 24.04 kommt 8.4 aus dem PPA `ppa:ondrej/php` (zum Umzug nach
  packages.sury.org stehen Hinweise des Betreuers auf der Seite des PPA),
  unter RHEL 10, AlmaLinux 10 und Rocky Linux 10 ab 10.2 aus AppStream (Paket
  `php8.4`) oder aus dem Remi-Repository. Sonst nimm das
  [Docker-Image](docker.md), es bringt PHP 8.6 mit.

Ein VirtualHost dafür:

```apache
<VirtualHost *:80>
    ServerName energietracker.example
    DocumentRoot /var/www/energietracker

    <Directory /var/www/energietracker>
        AllowOverride FileInfo
        DirectoryIndex index.php
        Require all granted
    </Directory>

    # zweite Sicherung, falls die .htaccess einmal fehlt
    <Directory /var/www/energietracker/data>
        Require all denied
    </Directory>

    # optional: Daten außerhalb des Webroots
    # SetEnv ET_DATA_DIR /srv/energietracker-data

    # v3.4.0 — Größengrenzen wie die App: 8 MB, groß nur für die Importe
    LimitRequestBody 8388608
    <LocationMatch "/api(\.php/api)?/(attachments|inbox|.+/import-(csv|series|evcc))$">
        LimitRequestBody 268435456
    </LocationMatch>
    # v3.15.0 — eine Sicherung einspielen bis 1 GB
    <LocationMatch "/api(\.php/api)?/backup/import$">
        LimitRequestBody 1073741824
    </LocationMatch>
</VirtualHost>
```

`AllowOverride None` legt die `.htaccess` still — dann liefert Apache `data/`
aus, und die Cache-Regeln fehlen. Fehlt nur `mod_rewrite`, sperrt seit v3.4.0
ein Rückfall mit `mod_alias` (`RedirectMatch 404`) dieselben Pfade. Ob der
Schutz wirkt, zeigt Einstellungen → Zugang und Sicherheit → „Sicherheits-Check“. Der Betrieb in einem Unterverzeichnis (etwa
`/energietracker/`) funktioniert ohne Änderung; die Regeln der `.htaccess` sind
relativ.

### Synology Web Station

- **Web Station → Webdienst**: Apache 2.4 mit einem PHP-Profil ab 8.4
  (seit v3.13.0); den Ordner
  unter `web/` ablegen. Die `.htaccess` greift dort.
- Der Benutzer `http` braucht Schreibrecht auf `data/` (File Station →
  Eigenschaften → Berechtigung).
- HTTPS: Zertifikat unter Systemsteuerung → Sicherheit → Zertifikat (Let's
  Encrypt), Weiterleitung unter Systemsteuerung → Anmeldeportal → Erweitert →
  Reverse Proxy.
- Alternativ als Container im **Container Manager** — siehe
  [Docker](docker.md#synology-container-manager).

## nginx

Abgeleitet aus `docker/nginx.conf`; Socket-Pfad und Wurzelverzeichnis anpassen.
Die Reihenfolge zählt: Die API-Regel steht vor der allgemeinen Sperre für
`.php`-Dateien.

```nginx
server {
    listen 80;
    server_name energietracker.example;
    root /var/www/energietracker;
    index index.php;
    client_max_body_size 256m;             # Belege, CSV-Upload (v3.1.0; vorher 32m); eine Sicherung bis 1 GB: 1024m (v3.15.0, Tabelle unten)

    # 1. nur Auslieferungsgut
    location ~ ^/(data|src|tests|scripts|docker|docs|vendor|demo-data|tools|dist|deploy)/ { return 404; }
    location ~ /\. { return 404; }
    location ~* ^/[^/]+\.(md|json|lock|ya?ml|dist|txt|conf|sh|ini)$ { return 404; }
    location ~ ^/(Dockerfile|VERSION)$ { return 404; }

    # 2a. Posteingang: Erkennen und Auslesen warten auf das KI-Modell (v3.7.0)
    location ~ ^/api(\.php/api)?/inbox/[^/]+/(classify|extract)$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/api.php;
        fastcgi_param SCRIPT_NAME /api.php;
        fastcgi_read_timeout 660s;         # Cloud-Dienst bis 600 s, PHP hebt seine Grenze auf 660 s
        # fastcgi_param ET_DATA_DIR /srv/energietracker-data;
    }

    # 2. API → api.php
    location ~ ^/api(\.php)?(/|$) {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/api.php;
        fastcgi_param SCRIPT_NAME /api.php;
        fastcgi_read_timeout 310s;         # Texterkennung bis 300 s (v3.1.0; vorher 120s)
        # fastcgi_param ET_DATA_DIR /srv/energietracker-data;
    }

    # sonstigen PHP-Quelltext nie roh ausliefern
    location ~ \.php$ { return 404; }

    # 4. Cache-Header; nosniff in jeder location mit Dateien (v3.12.0)
    location ~ ^/public/(js|css|locales)/ {
        add_header Cache-Control "no-cache, must-revalidate" always;
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri =404;
    }
    location ~ \.(woff2?|ttf|eot)$ {
        add_header Cache-Control "public, max-age=31536000, immutable" always;
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri =404;
    }

    # 3. statische Datei oder die Oberfläche
    location / { add_header X-Content-Type-Options "nosniff" always; try_files $uri @spa; }
    location @spa {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
    }
}
```

nginx reicht den `Authorization`-Header von sich aus an PHP-FPM weiter
(Punkt 5). Für ein Unterverzeichnis müssten alle Muster das Präfix tragen —
einfacher ist ein eigener Hostname.

**Zugriffsprotokoll ohne Abfrage** *(v3.12.0)*: Das Kalender-Abo trägt seinen
Schlüssel im Link. Das Standardformat schreibt ihn mit ins Protokoll; das Format
`et_main` aus `docker/nginx.conf` (`map` und `log_format` im `http`-Block) nennt
nur den Pfad. Für Apache steht das Gegenstück in
[Sicherheit § 10](sicherheit.md#10-protokoll-und-fehlersuche).

## Upload-Grenzen und PHP-Speicher *(v3.1.0)*

Seit v3.1.0 enthält eine Sicherung die Belege (Fotos, PDFs) base64-kodiert — sie
ist damit rund ein Drittel größer als die Dateien selbst und wächst mit jedem
Foto. Das Docker-Image ist darauf eingestellt; auf einem eigenen Webserver
setzt du dieselben Werte:

| Wo | Einstellung | Docker-Image | Wozu |
|---|---|---|---|
| PHP | `post_max_size` | `1024M` *(v3.15.0, vorher `256M`)* | größte Sicherung zum Hochladen (die App selbst nimmt dort höchstens 1 GB an, alle anderen großen Routen 256 MB) |
| PHP | `upload_max_filesize` | `256M` | Datei in einem Formular, etwa ein PDF-Beleg bis 10 MB |
| PHP | `memory_limit` | `768M` | Viele Jahre Tageswerte brauchen mehr als die PHP-Vorgabe (unten) *(v3.14.0)*. *(v3.15.0)* Die Belege einer Sicherung spielt die App Datei für Datei ein, der Speicher wächst nicht mehr mit ihnen; Töpfe und Viertelstundenreihen liest sie wie bisher auf einmal ([Messung](../entwicklung/messung-grosse-daten.md#v3150-sicherung-einspielen-datei-für-datei)); bis v3.14 brauchte das Einspielen rund das Zweieinhalbfache der Sicherung |
| PHP | `max_execution_time` | `120` | große Importe |
| nginx | `client_max_body_size` | `8m`, `256m` nur für Belege und Importe *(v3.4.0)*, `1024m` nur für das Einspielen einer Sicherung *(v3.15.0)* | sonst `413 Request Entity Too Large` vor PHP |
| nginx | `fastcgi_read_timeout` | `310s`; `660s` nur für Erkennen und Auslesen im Posteingang *(v3.7.0)* | große Importe, Texterkennung: Ihr Zeitlimit (`ocr_timeout_s`) reicht bis 300 s; vorher `120s`, dann brach nginx eine langsame Erkennung vor PHP ab. Der Posteingang wartet auf einen Cloud-Dienst bis 600 s (`inbox_cloud_timeout_s`), PHP hebt seine Grenze dafür auf 660 s — nginx wartet auf diesen zwei Routen genauso lange (`/api/inbox/{id}/classify`, `/extract`) |

**Eine Sicherung hochladen: Grenze je Installation** *(v3.15.0)*. Die Seite „Daten und Sicherung“ kennt die Grenze, die
PHP kennt, und warnt vorher, wenn eine Sicherung dieses Haushalts größer wird. Lehnt eine Stelle davor ab (Webserver,
Proxy, Ingress von Home Assistant), meldet die Seite das mit demselben Weg.

| Installation | Grenze beim Hochladen | Wo sie steht | Ist die Sicherung größer |
|---|---|---|---|
| Docker-Image | 1 GB | nginx (eigene Location für `/api/backup/import`), PHP `post_max_size` | Datei in `data/backups/` im Volume legen |
| App für Home Assistant | 1 GB, auch über den Ingress (geprüft mit Home Assistant 2026.12 und 900 MB) | im Image (nginx, PHP); der Ingress setzt keine kleinere Grenze | ohne Upload kein Weg: Der Datenordner der App ist von außen nicht erreichbar |
| Apache mit PHP (etwa ein NAS) | die kleinste von `post_max_size`, `LimitRequestBody` und 1 GB der App | `php.ini` bzw. PHP-Profil, VirtualHost (Vorlage oben) | Datei in `data/backups/` legen |
| eigener nginx mit PHP-FPM | die kleinste von `client_max_body_size`, `post_max_size` und 1 GB der App | Locations aus `docker/nginx.conf`, PHP-FPM-Pool | Datei in `data/backups/` legen |

Eine Datei in `data/backups/` erscheint unter „Gespeicherte Sicherungen“, wenn ihr Name so aussieht wie
`backup_2026-12-21_120000.json` (Datum und Uhrzeit beliebig); von dort lässt sie sich einspielen, ohne Upload und ohne
Grenze der Größe.

**Platz beim Hochladen:** Während der Anfrage liegt die Sicherung zweimal im Temp-Bereich: nginx puffert den Körper,
PHP legt ihn als Temp-Datei ab. Gemessen im Docker-Image für eine Sicherung von 700 MB: 667 MB unter `/tmp` und 667 MB
unter `/var/lib/nginx/tmp` (in der Variante ohne root beides unter `/tmp`). Im gehärteten Betrieb (`read_only: true`,
[Docker](docker.md)) sind das `tmpfs`, also Arbeitsspeicher: Für eine Sicherung von 1 GB braucht das Gerät dann rund
2 GB freien Arbeitsspeicher, sonst die Datei in `data/backups/` legen.

- **PHP-Werte** stehen in der `php.ini` bzw. im PHP-FPM-Pool
  (`php_admin_value[post_max_size] = 256M`); in der Synology Web Station im
  PHP-Profil unter den Skriptsprache-Einstellungen.
- **Apache** begrenzt den Körper selbst mit `LimitRequestBody`; aktuelle
  Versionen erlauben von Haus aus 1 GB — das reicht.
- **Seit v3.4.0 klein, wo es geht:** Die App selbst nimmt außerhalb von
  Sicherungen, Belegen und den CSV-/Zeitreihen-Importen höchstens 8 MB an,
  ohne Anmeldung erreichbare Routen höchstens 1 MB (`413`), und liest den
  Körper erst nach der Anmeldung. Der Webserver sollte dasselbe tun, damit
  große Körper gar nicht erst bis PHP kommen: für nginx die zwei Locations aus
  `docker/nginx.conf`, für Apache `LimitRequestBody` in der Server- oder
  VirtualHost-Konfiguration (in `.htaccess` nur mit `AllowOverride All`) —
  [Sicherheit § 12](sicherheit.md#12-größengrenzen-und-schreibsperre-v340).
- Für Fotos (höchstens 3 MB) genügen die PHP-Vorgaben (8 MB). Für PDF-Belege
  und Sicherungen mit vielen Fotos die Grenzen anheben — sonst bricht der Upload
  ab ([Fehlersuche](fehlersuche.md)).
- `memory_limit` wirkt als Obergrenze je Anfrage. Mehr als die PHP-Vorgabe
  von 128 MB brauchen das Einspielen einer großen Sicherung und *(v3.14.0)*
  **viele Jahre Tageswerte**: Übersicht, Termine, Kalender und Jahresbericht
  rechnen alle Zähler über die ganze Zeit.
  - Gemessen mit fünf Zählern, die jeden Tag abgelesen werden
    ([Messung](../entwicklung/messung-grosse-daten.md#v3140-speicher-bei-vielen-jahren-tageswerten)):
    bei zehn Jahren rund 52 MB genutzt und bis 72 MB belegt (PHP prüft die
    Grenze am belegten Speicher; mit 64 MB brach der Jahresbericht ab, mit
    72 MB nicht), bei zwanzig Jahren rund 91 MB genutzt und bis 120 MB belegt.
    Bei zwanzig Jahren brach mit 128 MB unter v3.13 der Jahresbericht mit
    Anhang ab (Fehler 500); unter v3.14.0 lief die Messung in drei Runden
    ohne Fehler, mit wenig Abstand zur Grenze.
  - Mehr Zähler, mehr Jahre oder ein langer Tankverlauf brauchen mehr. Der
    Bedarf hängt an der Form der Daten, nicht nur an ihrer Menge; eine feste
    Zahl je Jahr gibt es nicht.
  - Ist die Grenze zu knapp, nennt die Fehlermeldung eine Kennung (`err_…`).
    Im Protokoll der App (ab Werk die Fehlerausgabe von PHP, beim
    Docker-Image `docker logs`) steht dazu „Fataler Serverfehler: Allowed
    memory size of … bytes exhausted“. Dann `memory_limit` anheben; das
    Docker-Image hat 768 MB. Gesehen mit dem eingebauten Server `php -S`;
    wohin Apache oder PHP-FPM die Fehlerausgabe schreiben, hängt an ihrer
    Einstellung.
  - *(v3.14.0)* **Die Diagnose nennt die höchste Spitze** einer Anfrage der
    letzten sieben Tage gegen die Grenze (Einstellungen → System →
    System-Diagnose, Zeile „Speicher je Anfrage“, ohne Warnung). Gemessen wird am Ende jeder
    Anfrage, auch wenn sie am Speicher scheitert, so wie PHP die Grenze prüft
    (belegter Speicher). Liegt die Zahl nahe an der Grenze, `memory_limit`
    anheben. Belegt ist das Messen nach einem Abbruch mit dem eingebauten
    Server `php -S`.
- Ein Upload über `post_max_size` kommt bei PHP leer an; die App erkennt das
  und antwortet mit `400` und `errors.attachment.size` samt der Grenze („Die
  Datei ist zu groß – höchstens … MB.“). *(v3.15.0)* Eine Sicherung über `post_max_size` beantwortet sie mit `413` und
  `errors.backup.uploadTooLarge`: Größe, Grenze und der Weg über `data/backups/` (bis v3.14 hieß das „Kein
  backup_version-Feld“).
- Steht ein Reverse-Proxy davor, braucht auch er ein Zeitlimit über 300
  Sekunden, wenn die Texterkennung lange rechnen darf — für das Auslesen im
  Posteingang über einen Cloud-Dienst bis zu 660 Sekunden *(v3.7.0)*.

## Ergebnisse über Anfragen *(v3.14.0)*

Seit v3.14.0 **merkt sich die App die Monatswerte jedes Zählers** zwischen zwei
Anfragen. Übersicht, Termine, Einordnung und Home Assistant rechnen sie dann
nicht jedes Mal neu. Mit vielen Jahren Tageswerten antworten sie so deutlich
schneller ([Messung](../entwicklung/messung-grosse-daten.md#v3140-ergebnisse-über-anfragen-n1006)).

- **Wo:** im Ordner `cache/` des Datenverzeichnisses, als JSON-Dateien. Der
  Webserver liefert ihn nie aus, wie das ganze Datenverzeichnis.
- **Darf jederzeit gelöscht werden.** Die App rechnet dann neu und legt ihn
  wieder an. Er gehört nicht in die Sicherung; eine Rücksicherung braucht ihn nicht.
- **Nie veraltet:** Ein Eintrag gilt nur, solange sich keine Datei des
  Datenverzeichnisses geändert hat (Größe, Änderungszeit, Dateikennung), ebenso
  der Code der App, die Sprache und der Tag. Viertelstunden, Belege und
  Protokolle zählen nicht dazu. Jede Änderung in der App, eine eingespielte
  Sicherung und auch eine Datei, die du von Hand ersetzt, machen alle Einträge
  ungültig.
- **Nach einer Änderung merkt die App zwei Sekunden lang nichts.** Die
  Änderungszeit einer Datei kennt nur ganze Sekunden; so fällt auch eine
  zweite Änderung in derselben Sekunde auf.
- **Größe:** höchstens 256 MB; die ältesten Einträge räumt die App beim
  Schreiben.
- Ist der Ordner nicht beschreibbar, rechnet die App wie bisher, ohne Fehler.
- **Abschalten:** `ET_CACHE=off` ([Docker](docker.md#konfiguration-über-umgebungsvariablen)).
  Wer keine Umgebungsvariable setzen kann, löscht bei Bedarf den Ordner.

## Kurze Zeitgrenze vor PHP *(3.9.0)*

Erkennen und Auslesen im Posteingang rechnen je Schritt bis zu 300 Sekunden
(eigene KI), mit einem Cloud-Dienst bis zu 600. Gibt ein Webserver oder
Reverse-Proxy davor früher auf, antwortet er mit `504` — PHP rechnet trotzdem
zu Ende und speichert (die App setzt dafür `ignore_user_abort`). Auf einer
Synology geschah das nach 60 Sekunden.

- **Die Oberfläche wartet dann:** Nach einem `504` oder einem Netzabbruch
  fragt sie alle 5 Sekunden nach dem Dokument (`GET /api/inbox/{id}`), bis der
  Schritt gespeichert ist — höchstens 660 Sekunden ab dem Absenden — und zeigt
  erst danach einen Fehler. Das gilt im einzelnen Dokument wie beim Auslesen
  vieler Dokumente.
- **Besser die Grenze anheben**, dann wartet niemand: nginx
  `fastcgi_read_timeout` (als Reverse-Proxy `proxy_read_timeout`), Apache
  `Timeout` (Vorgabe 60 Sekunden) bzw. `ProxyTimeout` — auf 660 Sekunden, für
  `/api/inbox/{id}/classify` und `/extract` genügt das. Auf einer Synology
  betrifft das den Webdienst der Web Station und einen Reverse Proxy des
  Anmeldeportals davor, soweit DSM die Einstellung anbietet.

## Der PHP-eigene Server — nur zum Ausprobieren

```bash
php -S 127.0.0.1:8080 router.php
```

Immer mit `router.php`: Er setzt dieselben Regeln um. Ohne ihn liefert der
PHP-Server jede Datei aus, auch `data/`. Er bedient eine Anfrage nach der
anderen und gehört nicht in den Dauerbetrieb; nie auf `0.0.0.0` für andere
freigeben.

## Prüfen

Nach der Einrichtung müssen `data/`, `.git/` und `src/` mit 404 antworten —
die Befehle stehen unter
[Sicherheit & Netzbetrieb → Webserver](sicherheit.md#9-webserver-was-nicht-ausgeliefert-werden-darf).
Vor dem Zugriff von außen: Anmeldung und HTTPS
([Sicherheit & Netzbetrieb](sicherheit.md)).

---

[← Kompendium-Index](../README.md)
