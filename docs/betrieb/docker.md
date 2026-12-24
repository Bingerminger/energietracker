# Docker-Betrieb (für Einsteiger)

**Deutsch** · [English](../en/betrieb/docker.md)

> Gilt ab **v1.7.3**. Dieses Kapitel erklärt Schritt für Schritt, wie du
> Energietracker als Docker-Container betreibst — auch ohne Docker-Vorwissen.
> Wenn du lieber „klassisch" mit PHP/nginx installierst, siehe
> [Installation & Betrieb](installation.md).

---

## Warum Docker?

Ein **Container** ist eine fertig geschnürte Box, in der schon alles steckt,
was Energietracker braucht (PHP 8.6, nginx, der App-Code). Du musst auf deinem
Rechner/Server **nichts** außer Docker installieren. Vorteile:

- **Ein Befehl, läuft überall** gleich (Mac, Linux, Windows, Synology/NAS).
- **Saubere Trennung** von App und deinen Daten — ein neuer Container lässt
  dein Datenverzeichnis stehen. (Hebt ein Update das Datenschema an, passt
  Energietracker die Dateien einmalig an, siehe
  [Updates durchführen](#updates-durchführen).)
- **Kein PHP/nginx-Setup** von Hand.

Du brauchst dafür **Docker Desktop** (Mac/Windows) bzw. **Docker Engine**
(Linux). Prüfen, ob Docker läuft:

```bash
docker --version
```

---

## Die zwei Bausteine: Image und Container

- **Image** = die unveränderliche Vorlage (wird aus dem Internet geladen).
  Adresse: `ghcr.io/bingerminger/energietracker`.
- **Container** = eine laufende Instanz dieses Images.

Das offizielle Image ist **Multi-Arch** (`linux/amd64` **und** `linux/arm64`),
läuft also nativ auf Intel/AMD-Servern **und** auf Apple Silicon (M1–M4) sowie
ARM-NAS.

Für 32-Bit-ARM (`linux/arm/v7`, ältere Raspberry Pi und NAS) gibt es noch
kein veröffentlichtes Image. Ein Probelauf in der CI baut und startet es
bereits (seit v3.1.0); erst wenn er verlässlich durchläuft, kommt die
Plattform ins veröffentlichte Image.

**Was im Image steckt (seit v3.4.0):** neben der App ihr Handbuch — die
Dokumentation auf Deutsch und Englisch samt Bildern, dazu der CHANGELOG. Die
Hilfe zeigt es in der App, passend zur Version des Images und ohne Internet.
Tests, Werkzeuge, Vorlagen und Werbebilder bleiben draußen.

---

## Wo liegen meine Daten? (das Wichtigste!)

Energietracker speichert alles als JSON-Dateien im Container-Ordner `/data`.
**Damit deine Daten ein Container-Update überleben, musst du `/data` aus dem
Container heraus auf deinen Host „spiegeln"** — das nennt man ein *Volume*.

```
-v "$PWD/data:/data"
   └── Host-Ordner ──┘ └─ Ordner im Container
```

`$PWD/data` ist der Unterordner `data` im aktuellen Verzeichnis. Liegt deine
Energietracker-Daten also immer dort, egal wie oft du den Container neu baust.

> [!WARNING]
> **Ohne `-v`-Volume sind deine Daten weg, sobald der Container gelöscht
> wird.** Immer ein Volume mounten.

### Ordner oder Named Volume?

- **Ordner** (`-v "$PWD/data:/data"`, so steht es in `docker-compose.yml`): Die
  JSON-Dateien liegen sichtbar auf dem Host — praktisch auf einem NAS.
- **Named Volume** (`-v energietracker-data:/data`): Docker verwaltet den
  Speicher selbst. Die Daten überleben Updates genauso; gesichert wird über die
  App (Einstellungen → Daten und Sicherung → Sicherung herunterladen).

> **Docker Desktop (Mac, Windows):** Ein Ordner unter dem Benutzerverzeichnis
> lässt sich nur einbinden, wenn er unter Settings → Resources → File sharing
> freigegeben ist. Sonst startet der Container nicht — er bleibt auf
> „Created“, und Docker Desktop meldet einen Fehler (`mounts denied`, in der
> Oberfläche oft nur „HTTP 500“). Am einfachsten ist dort ein Named Volume.

**Ordner für Versorgerpost *(v3.7.0)*.** PDFs in `/data/posteingang/` wandern
in den [Posteingang](../anleitungen/posteingang.md#überwachter-ordner) — mit dem
Ordner-Volume also `./data/posteingang/` auf dem Host. Mit einem Named Volume
einen Ordner des Hosts nur dafür einbinden:

```
-v energietracker-data:/data -v "$PWD/posteingang:/data/posteingang"
```

Der Ordner muss für den Benutzer des Containers beschreibbar sein (die Datei
wandert danach nach `übernommen/` oder `fehler/`).

---

## Variante A — `docker compose` (empfohlen)

Das ist der einfachste und robusteste Weg. Du brauchst nur die mitgelieferte
Datei `docker-compose.yml` aus dem Projekt.

```bash
# im Projektordner (dort liegt docker-compose.yml)
docker compose up -d
```

- `up` startet den Container, `-d` lässt ihn im Hintergrund laufen.
- Aufrufen im Browser: **<http://localhost:8080>**
- Der Container heißt immer **`energietracker`** (in der Compose-Datei via
  `container_name` festgelegt) und startet nach einem Reboot automatisch neu
  (`restart: unless-stopped`).

Nützliche Folgebefehle:

```bash
docker compose logs -f      # Logs live ansehen (JSON-Lines, siehe unten)
docker compose down         # Container stoppen & entfernen (Daten bleiben!)
docker compose pull         # das in docker-compose.yml eingetragene Image holen
docker compose up -d        # … und damit neu starten
```

---

## Variante B — `docker run` (ohne Compose)

```bash
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v "$PWD/data:/data" \
  ghcr.io/bingerminger/energietracker:3
```

Zeile für Zeile:

| Teil | Bedeutung |
|------|-----------|
| `-d` | im Hintergrund (detached) |
| `--name energietracker` | **fester Container-Name** |
| `--restart unless-stopped` | startet den Container nach einem Neustart des Rechners und nach einer Störung wieder, außer du hast ihn selbst gestoppt (seit v3.10.0 endet der Container, wenn nginx oder php-fpm ausfällt, s. [Eigenes Image bauen](#eigenes-image-bauen-optional)) |
| `-p 8080:80` | Host-Port 8080 → Container-Port 80 |
| `-v "$PWD/data:/data"` | Daten-Volume (siehe oben) |
| `…/energietracker:3` | das Image samt Tag: `:3` bleibt bei der neuesten 3.x und springt nicht ungefragt auf eine neue Hauptversion; `:latest` immer das Neueste, `:3.5.1` eine feste Version |

> [!WARNING]
> **Lässt du `--name energietracker` weg, vergibt Docker einen zufälligen
> Namen** wie `thirsty_archimedes`. Mit `--name` heißt der Container immer
> `energietracker` — übersichtlicher bei `docker ps`, `docker logs` usw.

---

## Synology Container Manager

Auf einer Synology mit DSM 7.2 läuft das Image im **Container Manager** (Paket
aus dem Paket-Zentrum; ARM- und Intel-Modelle, das Image ist Multi-Arch):

1. Einen Ordner für die Daten anlegen, etwa `docker/energietracker` im
   freigegebenen Ordner `docker`.
2. **Container Manager → Projekt → Erstellen**, als Pfad denselben Ordner,
   als Quelle „docker-compose.yml erstellen“ und diesen Inhalt:

   ```yaml
   services:
     energietracker:
       image: ghcr.io/bingerminger/energietracker:3
       container_name: energietracker
       restart: unless-stopped
       ports:
         - "8080:80"
       volumes:
         - ./data:/data
   ```

3. Das Projekt starten und `http://<NAS-Adresse>:8080` öffnen.

Updates: im Projekt „Aktion → Erstellen“ nach dem Holen des neuen Images, oder
den Tag in der Datei auf die neue Version setzen. HTTPS kommt über den Reverse
Proxy des DSM (Systemsteuerung → Anmeldeportal → Erweitert → Reverse Proxy) mit
einem Let's-Encrypt-Zertifikat. Ohne Container geht es auch über die Web
Station — siehe [Webserver](webserver.md#synology-web-station).

---

## Unraid

Seit v3.1.0 liegt im Projekt eine Vorlage für den Docker-Tab von Unraid:
[`deploy/unraid/energietracker.xml`](../../deploy/unraid/energietracker.xml).
In den Community Applications ist Energietracker noch nicht gelistet; die
Vorlage kommt deshalb von Hand auf den Server.

1. Die Vorlage in den Ordner für eigene Vorlagen laden (Unraid-Terminal, Symbol
   `>_` oben rechts):

   ```bash
   wget -O /boot/config/plugins/dockerMan/templates-user/my-Energietracker.xml \
     https://raw.githubusercontent.com/Bingerminger/energietracker/main/deploy/unraid/energietracker.xml
   ```

2. **Docker → Add Container**, unter *Template* die Vorlage „Energietracker“
   (eigene Vorlagen) wählen.
3. Die Vorgaben passen meist: Port **8080** auf dem Host (der Container hört
   immer auf 80), Daten unter **`/mnt/user/appdata/energietracker`** (im
   Container `/data`). Die `ET_*`-Variablen stehen unter *Show more
   settings*, alle optional. **Apply** startet den Container.
4. Über das Container-Symbol → *WebUI* öffnen.

Die Vorlage nutzt `:latest`. Wer Updates bewusst einspielen will, setzt unter
*Repository* eine feste Version (siehe [Welchen Tag soll ich nehmen?](#welchen-tag-soll-ich-nehmen)).

**Rechte:** Unraid-Freigaben gehören `nobody:users` (99:100). Der Container
stellt `/data` beim Start auf seinen Webserver-Benutzer `www-data` (UID 82),
wenn der Besitzer nicht stimmt — auf dem Host gehört der Ordner danach UID 82.
Setzt das Unraid-Werkzeug *New Permissions* die Rechte zurück, startest du den
Container neu; er stellt sie wieder um.

> **Wie geprüft (Oktober 2026):** Die Vorlage ist gegen das Format geprüft,
> das der Docker-Tab von Unraid schreibt (Vergleich mit Vorlagen aus den
> Community Applications), und gegen das Image: Port, Datenpfad und alle
> Umgebungsvariablen der Tabelle unten außer `ET_DATA_DIR`, `ET_LOG_FILE` und
> `ET_DEBUG` — ein Test hält Vorlage, Image und Doku zusammen. Symbol, Bilder
> und Verweise sind erreichbar. Auf einem Unraid-Server ausprobiert ist die
> Vorlage nicht.

---

## CasaOS und ZimaOS

Seit v3.1.0 liegt eine Compose-Datei im Format von CasaOS bei:
[`deploy/casaos/docker-compose.yml`](../../deploy/casaos/docker-compose.yml).
Sie pinnt die aktuelle Version, Port **8080**, Daten unter
`/DATA/AppData/$AppID/data` (im Container `/data`).

1. In CasaOS (oder ZimaOS) im Bereich *Apps* auf **+** → **Custom Install**
   (eigene App installieren).
2. Oben rechts **Import** wählen, den Inhalt der Datei einfügen und
   übernehmen.
3. Installieren, danach die App über ihr Symbol öffnen.

Für ein Update den Tag unter `image:` und `version:` auf die neue Version
setzen.

---

## Umbrel

[`deploy/umbrel/`](../../deploy/umbrel/) enthält seit v3.1.0 die Vorlage für
ein Umbrel-Paket (`umbrel-app.yml` und `docker-compose.yml`) — für einen
eigenen Community App Store oder eine spätere Einreichung im offiziellen Store.
Dort ist Energietracker noch nicht gelistet.

- Vor der App steht der `app_proxy` von Umbrel: Wer die Oberfläche öffnet,
  meldet sich bei Umbrel an.
- Ausnahme ist der Home-Assistant-Push: `/api/ingest` und `/api.php/api/ingest`
  stehen in `PROXY_AUTH_WHITELIST` und sind ohne Umbrel-Cookie erreichbar.
  Erzeuge deshalb in der App einen Ingest-Token (Verbindungen → Home Assistant),
  sonst kann jeder im Netz Zählerstände schicken.
- Alle anderen Pfade verlangen die Umbrel-Anmeldung, auch `/api/summary`
  (Werte zurück nach Home Assistant) und das Kalender-Abo. Wer sie von außen
  braucht, ergänzt sie in `PROXY_AUTH_WHITELIST` und schaltet die Anmeldung
  der App ein ([Sicherheit & Netzbetrieb](sicherheit.md)).
- Die Daten liegen unter `${APP_DATA_DIR}/data` (im Container `/data`).
- Für eine Einreichung muss das Image per Digest gepinnt werden
  (`repo:tag@sha256:…`); die Datei sagt, was noch fehlt.

---

## Home Assistant

Mit Home Assistant OS brauchst du keinen eigenen Container: Seit v3.5.0 läuft
dasselbe Image als Home-Assistant-App (früher „Add-on“) mit Eintrag in der
Seitenleiste — [Als App in Home Assistant OS](../anleitungen/home-assistant.md#als-app-in-home-assistant-os).
Wer den Container neben Home Assistant betreibt (Installation als Container
oder Core) oder selbst einbettet, findet die Besonderheiten in der Anleitung
[Home Assistant](../anleitungen/home-assistant.md).

---

## Welchen Tag soll ich nehmen?

| Tag | Bedeutung | Empfehlung |
|-----|-----------|------------|
| `:X.Y.Z` (z. B. die aktuelle Version aus dem CHANGELOG) | exakt diese Version | **Produktiv** — vorhersehbar |
| `:X.Y` | neueste X.Y.z | Bugfixes automatisch |
| `:X` (z. B. `:3`) | neueste X.y.z, ohne Sprung auf eine neue Hauptversion | Neue Funktionen und Fixes automatisch; Voreinstellung der `docker-compose.yml` |
| `:latest` | immer die neueste | Zum Ausprobieren |

Die mitgelieferte `docker-compose.yml` nutzt `:3`.

Seit v3.5.0 gibt es jeden dieser Tags auch ohne root, mit der Endung
`-rootless` (`X.Y.Z-rootless`, `X.Y-rootless`, `X-rootless`, `latest-rootless`) —
[Ohne root](#ohne-root-v350).

Seit v3.4.0 baut GitHub den neuesten Release-Tag **jede Woche** auf dem
aktuellen Basis-Image neu (gleicher Code, aktuelle Alpine- und PHP-Pakete) und
schiebt ihn unter denselben Namen (`X.Y.Z`, `X.Y`, `X`, `latest`), seit v3.5.0 auch die
Variante ohne root.
Ein festgeschriebener Tag bekommt so Sicherheitsupdates des Unterbaus;
`docker compose pull` holt sie.

**Was du davon merkst:** Der Neubau läuft dienstags nach Zeitplan (GitHub
startet ihn oft erst Stunden später) und zeigt sich unter „Actions“ als „Docker
Rebuild“. Das ist kein neues Release und kein neuer Code. Unter demselben Tag
liegt danach ein Image mit neuem Digest. Watchtower, Diun oder Portainer melden
deshalb „Update verfügbar“, und GHCR zählt die Downloads je Version wieder ab
null; die Gesamtzahl des Pakets bleibt erhalten. Wer ein Image per Digest
(`@sha256:…`) festschreibt, bekommt die Sicherheitsupdates erst, wenn er den
Digest nachzieht.

Best Practice für einen Server: eine **konkrete Versionsnummer** pinnen und
Updates bewusst durchführen.

---

## Erster Start: einrichten, leer oder Beispielhaushalt?

Beim allerersten Start mit leerem `data`-Volume legt Energietracker ein
frisches, leeres Datenverzeichnis an, **ohne Zähler** (seit v3.14.0). Im
Browser beginnt dann der Assistent; an der Station „Ansehen oder einrichten“
fragt er **„Wie möchtest du anfangen?“**:

1. **„Mein Haus einrichten“:** weiter mit Daten und Stufe, danach genau die
   Zähler, die dein Haus braucht ([Erste Schritte](../einstieg/erste-schritte.md),
   [So richtest du ein](../einstieg/so-richtest-du-ein.md)).
2. **„Leer anfangen“:** ohne Fragen; die Liste „Erste Schritte“ führt dich.
3. **„Beispielhaushalt ansehen“:** einen von sechs Beispielhaushalten laden,
   mit Sicherung davor und **„Verlassen“** zurück zum Stand davor.

In der ersten Station klein **„Sicherung einspielen“**, etwa das mitgelieferte
[`demo-data/energietracker-demo-backup.json`](../../demo-data/energietracker-demo-backup.json)
oder die Sicherung einer anderen Installation. Auch dabei legt die App vorher
einen Snapshot der aktuellen Daten an (N1004).

---

## Logs ansehen (Fehlersuche)

Energietracker schreibt strukturierte Logs (ein JSON-Objekt pro Zeile) nach
`stderr` — sie erscheinen direkt in den Docker-Logs:

```bash
docker logs -f energietracker
# oder mit Compose:
docker compose logs -f
```

Mehr Details (z. B. einen Eintrag pro HTTP-Request) bekommst du, indem du die
Log-Stufe auf `debug` stellst:

```bash
docker run -e ET_LOG_LEVEL=debug …   # bzw. in docker-compose.yml unter environment:
```

---

## Konfiguration über Umgebungsvariablen

| Variable | Default | Wirkung |
|----------|---------|---------|
| `ET_DATA_DIR` | `/data` | Datenpfad im Container (normal nicht ändern) |
| `ET_LOG_DEST` | `stderr` | `stderr` \| `file` \| `null` |
| `ET_LOG_LEVEL` | `info` | `debug` \| `info` \| `warning` \| `error` |
| `ET_LOG_FILE` | `<dataDir>/logs/app.log` | Pfad, wenn `ET_LOG_DEST=file` |
| `ET_AUTH` | *(leer)* | *(v2.6.0)* `off` \| `password` \| `proxy` — legt den Anmeldemodus fest; leer = in den Einstellungen umschaltbar. `ET_AUTH=off` ist auch der Notausgang bei vergessenem Passwort |
| `ET_ADMIN_PASSWORD_HASH` | *(leer)* | *(v2.6.0)* Passwort als `password_hash()`-Wert; in Compose jedes `$` verdoppeln |
| `ET_TRUSTED_PROXIES` | *(leer)* | *(v2.6.0)* Adressen/Netze des vorgeschalteten Proxys (kommagetrennt, CIDR erlaubt) — nur von dort gilt eine Benutzer-Kopfzeile, und nur von dort zählt `X-Forwarded-For` für die Sperre nach Fehlversuchen (v3.4.0) |
| `ET_PROXY_USER_HEADER` | *(leer)* | *(v3.4.0)* die eine Kopfzeile, aus der der Proxy-Modus den Benutzer liest (z. B. `X-Forwarded-User`); empfohlen für jeden Proxy außer Home-Assistant-Ingress — [Sicherheit § 6](sicherheit.md#6-anmeldung-über-einen-vorgeschalteten-proxy) |
| `ET_ALLOWED_HOSTS` | *(leer = alle)* | *(v2.6.0)* erlaubte Hostnamen, kommagetrennt, `*.domain` möglich; andere → 421. IP-Adressen und `localhost` immer. Seit v3.4.0 auch in den Einstellungen (`allowed_hosts`); beide Listen gelten |
| `ET_LOCK_WAIT_S` | `15` | *(v3.4.0)* wie lange eine schreibende Anfrage auf die Schreibsperre wartet (1–120 s), danach `503` mit `Retry-After` |
| `ET_INBOX_DIR` | *(leer = `<dataDir>/posteingang`)* | *(v3.9.0)* eigener [überwachter Ordner](../anleitungen/posteingang.md#überwachter-ordner) für den Posteingang, absoluter Pfad, auch außerhalb des Datenverzeichnisses (die App für Home Assistant setzt `/share/energietracker/posteingang`). Das Image legt ihn beim Start an und gibt ihn `www-data`; ohne root (Variante `rootless`) muss er für den Benutzer des Containers beschreibbar sein |
| `ET_CA_FILE` | *(leer)* | *(v3.10.0)* eigenes Stammzertifikat (PEM-Datei im Container, auch mehrere Zertifikate) für Verbindungen ins Heimnetz: Home Assistant, Texterkennung, Auslesen im Heimnetz, evcc. Gilt **zusätzlich** zu den Stammzertifikaten des Images, die Prüfung bleibt an; die Datei nur lesend einhängen. Dasselbe geht in den Einstellungen (`home_ca_pem`), siehe [Home Assistant, HTTPS mit eigenem Zertifikat](../anleitungen/home-assistant.md#https-mit-eigenem-zertifikat-v3100) |
| `ET_MCP` | *(leer)* | *(v3.12.0)* `off` (auch `0`, `false`, `no`) sperrt die [KI-Schnittstelle](../anleitungen/ki-assistent.md) fest, auch wenn der Schalter in den Einstellungen an ist; leer = der Schalter entscheidet (ab Werk aus) |
| `ET_WEATHER` | *(leer)* | *(v3.14.0)* `off`, `0`, `false` oder `no` (wie bei `ET_MCP`) sperrt jeden Abruf bei Open-Meteo fest: Archiv, Vorhersage, Klimanormal und Ortssuche. Der [Wetterabgleich](../referenz/einstellungen.md#standort-und-abgleich) antwortet dann ohne Fehler mit `skipped` und schreibt nichts. Die Ortssuche zeigt einen grauen Hinweis, dass der Wetterabruf abgeschaltet ist (`403`, Code `errors.weather.off`). Temperaturen kommen dann nur aus einer CSV-Datei oder von Hand. Gedacht für Tests und für Betreiber, die keinen Abruf nach außen wollen; leer = der Abgleich läuft wie eingestellt |
| `ET_MARKET_PRICES` | *(leer)* | *(v3.15.0)* `off`, `0`, `false` oder `no` (wie bei `ET_WEATHER`) sperrt jeden Abruf von Börsenpreisen fest: SMARD und die Ausweichquelle Energy-Charts, Monatsmittel und Viertelstunden. Die Knöpfe „Von SMARD laden“ und „Börsenpreise laden“ melden das (`403` wie beim Wetter, Code `errors.marketPrices.off`). Monatsmittel kommen dann nur aus einer Datei. Leer = Abruf nur auf Knopfdruck wie bisher |
| `ET_CACHE` | *(leer)* | *(v3.14.0)* Mit `off` merkt sich die App keine Rechenergebnisse mehr zwischen zwei Anfragen. Jede Anfrage rechnet dann alle Monatswerte neu, wie bis v3.13. Gleichwertig sind `0`, `false` und `no`. Leer = die App merkt sich die Ergebnisse im Ordner `cache/` des Datenverzeichnisses ([Ergebnisse über Anfragen](webserver.md#ergebnisse-über-anfragen-v3140)). Gedacht für die Fehlersuche und für Vergleiche |
| `ET_FPM_MAX_CHILDREN` | `5` | *(v3.15.0)* wie viele PHP-Prozesse höchstens gleichzeitig Anfragen beantworten (ganze Zahl von 1 bis 100). Jeder Prozess darf bis `memory_limit` belegen. **Auf einem kleinen Gerät 1 oder 2**; die Startseite fragt seit v3.15.0 mit einer Sammelanfrage, ein Prozess reicht für einen Haushalt. Ein ungültiger Wert ergibt eine Warnung im Protokoll und die Vorgabe |
| `ET_FRAME_ANCESTORS` | *(leer)* | *(v2.6.0)* Ursprünge, die die App einbetten dürfen (z. B. das Home-Assistant-Dashboard) |
| `ET_DEBUG` | *(leer)* | *(v2.6.0)* `1` = Datei/Zeile in Fehlerantworten — nur kurz zur Fehlersuche |

Bei `docker run` mit `-e NAME=wert`, bei Compose unter `environment:`.
Was die Anmeldung bewirkt und wann du sie brauchst:
[Sicherheit & Netzbetrieb](sicherheit.md).

**Eigenes Stammzertifikat mit Docker Compose** *(v3.11.0, GitHub #36)*: Die
Datei unter `volumes:` nur lesend einhängen und ihren Pfad in `ET_CA_FILE`
nennen.

```yaml
services:
  energietracker:
    image: ghcr.io/bingerminger/energietracker:3
    volumes:
      - ./certs/meine-root-ca.pem:/certs/meine-root-ca.pem:ro
    environment:
      ET_CA_FILE: /certs/meine-root-ca.pem
```

Die Datei muss für den Benutzer im Container lesbar sein, etwa mit
`chmod 644 certs/meine-root-ca.pem` (auch in der Variante ohne root). Häng nur
das Zertifikat ein, nie den privaten Schlüssel. Ob die App die Datei lesen
kann, zeigt die Diagnose unter Einstellungen → System.

**PHP-Einstellungen (seit v2.6.0):** Das Image bringt eine eigene `php.ini`
mit — `max_execution_time` 120 s, Fehlerausgabe aus, OPcache an. Seit v3.15.0
läuft es auf **PHP 8.6** (v3.4.0 bis v3.14 auf PHP 8.5; OPcache ist fest eingebaut). Das
Basis-Image bringt ab 8.6 die Erweiterung `mbstring` nicht mehr mit; das Image baut sie
selbst, prüft beim Bau jede Erweiterung, die die App braucht, und bricht ab, wenn eine
fehlt. Seit v3.1.0
`post_max_size`/`upload_max_filesize` **256 MB** und `memory_limit` **768 MB**
(vorher 32 MB und 256 MB): Mit Belegen (Fotos, PDFs) wird eine
Sicherung schnell größer. *(v3.15.0)* Eine Sicherung hochladen geht bis **1 GB** (`post_max_size` 1024 MB, nginx nur
für `/api/backup/import`); die App liest die Belege darin Datei für Datei, der Speicher wächst nicht mehr mit ihnen (bis
v3.14 brauchte das Einspielen rund das Zweieinhalbfache der Sicherung). Ist sie größer, die Datei in `data/backups/` im Volume legen
([Grenze je Installation](webserver.md#upload-grenzen-und-php-speicher-v310)). nginx nimmt seit v3.4.0 große
Anfragen nur noch für Belege und die CSV-/Zeitreihen-Importe an (256 MB) und für das Einspielen einer Sicherung, sonst höchstens
8 MB (`client_max_body_size`; v3.1 bis v3.3 256 MB überall) —
[Größengrenzen](sicherheit.md#12-größengrenzen-und-schreibsperre-v340). Bis v2.5.3 galten die PHP-Vorgaben (128 MB, 8 MB); eine Sicherung mit
vielen Jahren Tagesdaten ließ sich damit nicht zurückspielen. Ebenfalls seit
v3.1.0 wartet nginx bis zu **310 Sekunden** auf PHP (`fastcgi_read_timeout`,
vorher 120 s): Die Texterkennung im Heimnetz darf bis 300 Sekunden rechnen
(`ocr_timeout_s`), auf einem NAS ohne Grafikkarte kommt das vor. Das Warten
auf den Dienst zählt unter Linux nicht in `max_execution_time`. Seit v3.7.0
wartet nginx beim Erkennen und Auslesen im Posteingang
(`/api/inbox/{id}/classify` und `/extract`) bis zu **660 Sekunden**: Ein
Cloud-Dienst darf bis 600 Sekunden antworten (`inbox_cloud_timeout_s`), PHP
hebt seine Grenze dafür auf 660 Sekunden. Alle anderen Routen bleiben bei
310 Sekunden. Steht ein eigener Reverse-Proxy davor, gilt dessen Zeitlimit
zusätzlich.

**Healthcheck:** Der Container fragt `GET /api/health` ab. Seit v2.6.0
antwortet der Endpunkt bei einer echten Störung (Daten nicht schreibbar,
beschädigte Datei, Daten neuer als die App) mit HTTP 503 — Docker zeigt den
Container dann als *unhealthy*.

---

## Updates durchführen

1. **Sicherung herunterladen:** *Einstellungen → Daten und Sicherung → Sicherung und Wiederherstellung →
   Sicherung herunterladen*. Das ist dein Rückweg — eine Schema-Migration
   lässt sich nicht umkehren.
2. **CHANGELOG lesen:** Was unter „Migration" steht, betrifft dich.
3. **Neue Version holen:**

```bash
# Compose: zuerst den Tag in docker-compose.yml auf die neue Version setzen
# (oder im Projektordner `git pull` — dann steht er schon drin)
docker compose pull && docker compose up -d

# docker run
docker pull ghcr.io/bingerminger/energietracker:X.Y.Z
docker rm -f energietracker
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v "$PWD/data:/data" ghcr.io/bingerminger/energietracker:X.Y.Z
```

> `docker compose pull` holt genau das Image, das in der `docker-compose.yml`
> steht. Ohne geänderten Tag bekommst du dieselbe Version noch einmal.

Deine Daten bleiben im Host-Volume. Braucht die neue Version ein neues
Datenschema, passt Energietracker die Dateien beim ersten Start an und legt
vorher einen Snapshot in `data/backups/` ab (`pre-migration-…`, seit v2.5.3).
Den Rückweg ersetzt er nicht: Eine ältere Version kann das neue Schema nicht
lesen — zurück geht es nur mit der alten Version **und** der Sicherung aus
Schritt 1. Seit v2.6.0 erkennt eine ältere Version neuere Daten und
**schreibt nichts** (HTTP 503, `/api/health` meldet `error`), statt sie wie
bis v2.5.3 still auf das alte Schema zurückzustempeln.

---

## Daten sichern & wiederherstellen

- **Sichern:** *Einstellungen → Daten und Sicherung → Sicherung und Wiederherstellung → Sicherung
  herunterladen* lädt eine JSON-Datei mit all deinen Daten herunter.
- **Wiederherstellen:** dieselbe Stelle → *Sicherung einspielen*. Seit v2.6.0
  prüft die App die Sicherung zuerst vollständig und zeigt eine Vorschau; eine
  fehlerhafte Sicherung ändert nichts. Vor dem Überschreiben legt Energietracker
  automatisch einen Snapshot an. *(v3.14.0)* **Einträge ohne Zähler oder Gruppe**
  aus einer älteren Version (etwa Lieferungen an einem Tank, den es nicht mehr
  gibt) und **Werte nach älteren Regeln** (etwa ein Stand im Jahr 0150) spielt
  die App wie gesichert ein; die Vorschau nennt sie als Hinweis. Bis v3.13 wies
  sie eine solche Sicherung ab, auch ihre eigene. *(v3.14.0)* Danach führt die
  Liste **„Wieder in Betrieb“** durch Zugänge, Token und Verbindungen
  ([Erste Schritte](../einstieg/erste-schritte.md)); „Verbindungen prüfen“ hakt
  sich ab, sobald du die Seite „Verbindungen“ öffnest. Der Wetter-Ort kommt
  unverändert mit.
- **Gespeicherte Sicherungen** (seit v2.6.0, in `data/backups/`): *Einstellungen → Daten und Sicherung → Sicherung
  und Wiederherstellung → Gespeicherte Sicherungen* listet sie mit Zeitpunkt und
  Anlass; von dort herunterladen, einspielen oder löschen. Automatische
  räumt die App nach 30 Tagen auf (mindestens drei je Anlass
  bleiben), eigene nach zehn. Das eigene Haus vor einem Beispielhaushalt
  bleibt nach „Leer anfangen“ dauerhaft *(v3.15.0)*.
- Auf Dateiebene liegt alles im gemounteten `data/`-Ordner — den kannst du
  zusätzlich klassisch sichern (kopieren).
- **Belege** (seit v3.1.0): Fotos von Zählerständen liegen in
  `data/attachments/` und stehen in jeder Sicherung und jedem Snapshot. Das
  Volume wächst deshalb mit jedem Foto — einmal für die Datei, einmal je
  Snapshot in `data/backups/`. Wie viel die Belege belegen, zeigt
  Einstellungen → Daten und Sicherung über den Knöpfen der Sicherung; die Obergrenze setzt
  `attachments_max_mb` (Standard 500 MB).

---

## Eigenes Image bauen (optional)

Wer den Code selbst angepasst hat, baut lokal:

```bash
docker build -t energietracker .
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v "$PWD/data:/data" energietracker
```

Das Image bündelt nginx + php-fpm und nutzt für den Container-`HEALTHCHECK`
den Endpoint `GET /api/health`. php-fpm lauscht seit v3.4.0 nur auf
`127.0.0.1:9000` (eigene Pool-Datei `zzz-energietracker.conf`); andere
Container erreichen FastCGI nicht.

**Start und Stopp (seit v3.10.0):** Beide Dienste startet ein kleines
Shell-Skript (`docker/start.sh`), bis v3.9 war es `supervisord`. Damit
entfallen `supervisor` und Python im Image. Das Skript

- reicht das Stoppsignal an nginx und php-fpm weiter: `docker stop` endet nach
  einem Augenblick mit Exit-Code 0, nicht erst nach der Frist von Docker;
- beendet den Container mit einem Fehlercode, sobald einer der beiden Dienste
  endet. Im Log steht dann `"msg":"Dienst beendet, Container endet"` mit dem
  Namen des Dienstes. Neu startet ihn Docker über die restart-Policy
  (`restart: unless-stopped` in der `docker-compose.yml`, `--restart
  unless-stopped` bei `docker run`), in Home Assistant der Watchdog der App.
  Bis v3.9 startete `supervisord` den Dienst im Container neu.

---

## Signatur und Stückliste prüfen *(v3.10.0)*

Seit v3.10.0 ist jedes veröffentlichte Image signiert, auch jeder
wöchentliche Neubau. Die Signatur entsteht ohne Schlüssel mit
[cosign](https://docs.sigstore.dev/): Das Zertifikat nennt den GitHub-Workflow,
der das Image gebaut hat, und die Signatur steht im öffentlichen
Transparenzprotokoll (Rekor). Prüfen mit cosign 3 oder neuer:

```bash
cosign verify ghcr.io/bingerminger/energietracker:3 \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com \
  --certificate-identity-regexp '^https://github\.com/Bingerminger/energietracker/\.github/workflows/docker-(publish|rebuild)\.yml@refs/'
```

Dasselbe gilt für jeden anderen Tag, auch `-rootless`. Ohne Treffer bricht
cosign mit einer Fehlermeldung ab; Images vor v3.10.0 sind nicht signiert.

Stückliste (SBOM) und Herkunftsnachweis hängen seit v2.6.0 am Image:

```bash
docker buildx imagetools inspect ghcr.io/bingerminger/energietracker:3 --format '{{ json .SBOM }}'
docker buildx imagetools inspect ghcr.io/bingerminger/energietracker:3 --format '{{ json .Provenance }}'
```

Nach jedem Release und jedem wöchentlichen Neubau prüft GitHub das Image auf
bekannte Lücken (Grype, nur Befunde mit verfügbarer Korrektur). Fristen und
Meldeweg: [SECURITY.md](../../SECURITY.md).

---

## Gehärteter Betrieb *(v3.4.0)*

Wer den Container mit weniger Rechten laufen lassen will: keine neuen
Privilegien, nur die Capabilities, die nginx, php-fpm und der Start brauchen,
ein nur lesbares Dateisystem (geschrieben wird allein in `/data` und in
flüchtige `tmpfs`) und der Port nur auf `127.0.0.1` — erreichbar dann über
einen Reverse-Proxy auf demselben Rechner. Die CI startet das Image bei jedem
Lauf genau so.

```yaml
services:
  energietracker:
    image: ghcr.io/bingerminger/energietracker:X.Y.Z
    container_name: energietracker
    restart: unless-stopped
    ports:
      - "127.0.0.1:8080:80"
    volumes:
      - ./data:/data
    security_opt:
      - no-new-privileges:true
    cap_drop:
      - ALL
    cap_add:
      - CHOWN
      - DAC_OVERRIDE
      - KILL
      - NET_BIND_SERVICE
      - SETGID
      - SETUID
    read_only: true
    tmpfs:
      - /run
      - /tmp
      - /var/lib/nginx/tmp:mode=0755
```

Die sechs Capabilities braucht der Betrieb: `CHOWN` stellt `/data` auf
`www-data`, `SETUID`/`SETGID` lassen php-fpm und nginx ihre Arbeitsprozesse
als eigener Benutzer starten, `KILL` lässt sie diese wieder beenden,
`NET_BIND_SERVICE` öffnet Port 80, `DAC_OVERRIDE` lässt den Start in `/data`
nachsehen. Ohne Reverse-Proxy auf demselben Rechner `127.0.0.1:` weglassen.

---

## Ohne root *(v3.5.0)*

Seit v3.5.0 gibt es das Image zusätzlich als Variante, in der **kein Prozess
als root** läuft — für Plattformen, die root-Container ablehnen (etwa
Kubernetes mit `runAsNonRoot`), oder wenn du dem Container so wenig wie
möglich erlauben willst. App, Umgebungsvariablen und Datenpfad `/data` sind
dieselben. Das Standard-Image bleibt unverändert und die Grundlage der
Vorlagen für Unraid, CasaOS und Umbrel.

| | Standard | Ohne root |
|---|---|---|
| Tags | `X.Y.Z`, `X.Y`, `X`, `latest` | `X.Y.Z-rootless`, `X.Y-rootless`, `X-rootless`, `latest-rootless` |
| Benutzer | Start als root; nginx und php-fpm arbeiten als eigene Benutzer | durchgehend UID `10001`, Gruppe `0` |
| Port im Container | `80` | `8080` |
| Rechte an `/data` | der Start stellt sie auf `www-data` (UID 82) | der Start stellt nichts um — `/data` muss für UID 10001 beschreibbar sein |
| Capabilities | sechs ([Gehärteter Betrieb](#gehärteter-betrieb-v340)) | keine |

Die Plattformen sind dieselben (`linux/amd64`, `linux/arm64`), und auch diese
Variante baut GitHub jede Woche neu und prüft sie auf bekannte Lücken.

```yaml
services:
  energietracker:
    image: ghcr.io/bingerminger/energietracker:X.Y.Z-rootless
    container_name: energietracker
    restart: unless-stopped
    ports:
      - "8080:8080"
    volumes:
      - energietracker-data:/data
    security_opt:
      - no-new-privileges:true
    cap_drop:
      - ALL
    read_only: true
    tmpfs:
      - /tmp

volumes:
  energietracker-data:
```

Keine einzige Capability: nginx hört auf Port 8080 statt 80, kein Prozess
wechselt den Benutzer, und der Start stellt keine Rechte um. Mit
`read_only: true` wird nur in `/data` und in das flüchtige `/tmp` geschrieben
(PID-Dateien, Zwischenspeicher von nginx, Uploads von PHP). Die CI startet das
Image bei jedem Lauf genau so, schreibt ins Volume und prüft, dass kein
Prozess mit UID 0 läuft.

**Rechte am Datenordner:**

- **Named Volume** (wie oben): Ein neues Volume übernimmt beim ersten Start
  Besitzer und Rechte von `/data` aus dem Image (`10001:0`, die Gruppe darf
  schreiben). Nichts zu tun.
- **Ordner auf dem Host** (`./data:/data`): Er muss UID 10001 gehören, sonst
  darf der Container nicht hineinschreiben:

  ```bash
  mkdir -p data
  sudo chown -R 10001:0 data
  ```

- **Eigene UID:** Sollen die Dateien auf dem Host deinem Benutzer gehören,
  setzt du in der Compose-Datei `user: "1000:1000"` (bzw. `--user 1000:1000`,
  deine UID und Gruppe) — dann muss der Ordner dieser UID gehören. Mit
  Gruppe `0` (`user: "1234:0"`, wie OpenShift es vergibt) schreibt jede UID
  auch in ein frisches Named Volume.
- **UID wechseln:** Dateien mit Geheimnissen (`auth.json` und zwei weitere)
  liest seit v3.12.0 nur ihr Besitzer (Rechte `0600`, [Sicherheit § 10](sicherheit.md#10-protokoll-und-fehlersuche)).
  Wer einem bestehenden Volume eine andere UID gibt, übergibt den Ordner
  vorher mit `chown -R <uid>:0`, wie beim Wechsel vom Standard-Image (unten).

**Vom Standard-Image wechseln:**

1. Sicherung herunterladen (*Einstellungen → Daten und Sicherung → Sicherung herunterladen*).
2. Container stoppen: `docker compose down`.
3. Den vorhandenen Datenordner übergeben — bisher gehört er `www-data`
   (UID 82):

   ```bash
   # Ordner auf dem Host
   sudo chown -R 10001:0 ./data
   # oder Named Volume
   docker run --rm -v energietracker-data:/data alpine chown -R 10001:0 /data
   ```

4. In der Compose-Datei den Tag auf `X.Y.Z-rootless` und den Port auf
   `"8080:8080"` setzen (Host-Port wie bisher, im Container jetzt 8080), dann
   `docker compose up -d`.

Zurück geht es genauso einfach: Tag und Port zurücksetzen; das Standard-Image
stellt `/data` beim Start von selbst wieder auf `www-data`.

**Wenn `/data` nicht beschreibbar ist,** startet der Container trotzdem und
sagt, was fehlt: Im Log steht `Datenverzeichnis nicht beschreibbar — Rechte am
Volume anpassen` mit UID und Gruppe, die schreiben müssen; `GET /api/health`
antwortet mit `503` und `data_dir_writable: false` (Docker zeigt *unhealthy*),
und die App meldet „Energietracker kann nicht in sein Datenverzeichnis
schreiben …“. Nach dem `chown` genügt ein Neuladen der Seite. *(v3.13.0)* Das
gilt auch für einen **schon eingerichteten Ordner nach einem Wechsel der UID**
(etwa das Image ohne root auf einem bestehenden Volume): **Jeder Schreibweg
antwortet mit `503`** und dieser Meldung (`errors.storage.notWritable`), Lesen
bleibt `200`, ebenso die Vorschau eines Imports (Trockenlauf), die nichts schreibt. Bis v3.12 kam dort beim Speichern `500` „Interner Fehler“. Das gilt
auch für die Wege, die Home Assistant und ein Kalender-Abo lesen
(`/api/summary`, `/api/todo`, `/api/calendar.ics`): Fehlt die Kennung der
Installation (`instance.json`), gilt eine aus dem Datenordner abgeleitete, bei
jeder Anfrage dieselbe; sobald wieder geschrieben werden darf, speichert die App
genau diese. Bisher antworteten diese drei Wege dann mit `503`.

**Selbst bauen:** `docker build --target rootless -t energietracker:rootless .`
— ohne `--target` entsteht wie bisher das Standard-Image. Das Image setzt
`ET_IMAGE_VARIANT=rootless`; daran erkennt der Start die Variante (nicht
ändern).

---

## Häufige Probleme

| Symptom | Ursache / Lösung |
|---------|------------------|
| `no matching manifest for linux/arm64/v8` | Veraltetes Image. Ab v1.7.3 ist es Multi-Arch — `docker pull …:latest` erneut ausführen. |
| Container heißt `nervous_…`/`thirsty_…` | `--name energietracker` vergessen (oder `docker compose` nutzen). |
| Daten weg nach `docker rm` | Kein `-v`-Volume gemountet. Immer `-v "$PWD/data:/data"` oder ein Named Volume. |
| Docker Desktop: Container bleibt auf „Created“, Fehler `mounts denied` bzw. „HTTP 500“ | Der Datenordner ist unter Settings → Resources → File sharing nicht freigegeben. Freigeben oder ein Named Volume nehmen: `-v energietracker-data:/data`. |
| Port 8080 belegt | Anderen Host-Port wählen, z. B. `-p 9000:80`. |
| Container steht auf „Exited“ mit einem Fehlercode, im Log „Dienst beendet, Container endet“ | nginx oder php-fpm ist ausgefallen; der Container endet dann absichtlich (seit v3.10.0). Mit `--restart unless-stopped` bzw. `restart: unless-stopped` startet Docker ihn wieder. Steht der Fehler vor dieser Zeile im Log, ist er die Ursache. |
| „403/Permission denied" auf `data` | Der Container setzt die Rechte beim Start; bei eigenem Host-Ordner ggf. Schreibrechte prüfen. |
| Unraid: nach *New Permissions* „Daten nicht schreibbar“ | Container neu starten — er stellt `/data` wieder auf `www-data` (UID 82). |
| Ohne root: im Log „Datenverzeichnis nicht beschreibbar“, `/api/health` und jeder Schreibweg mit `503` (seit v3.13.0) | Der Datenordner gehört nicht der UID des Containers (10001). `sudo chown -R 10001:0 <Ordner>` oder ein Named Volume — [Ohne root](#ohne-root-v350). |
| Texterkennung „nicht erreichbar“, obwohl Ollama auf demselben Rechner läuft | Im Container ist `localhost` der Container selbst. Die Adresse des Rechners im Heimnetz eintragen und Ollama mit `OLLAMA_HOST=0.0.0.0` starten — [Texterkennung im Heimnetz](../anleitungen/texterkennung.md#wenn-der-energietracker-in-docker-läuft). |
| Texterkennung mit langem Zeitlimit endet mit `504` | Das Image selbst wartet seit v3.1.0 bis 310 s; ein Reverse-Proxy davor wartet kürzer. Dessen Zeitlimit über 300 s setzen oder `ocr_timeout_s` senken. |

---

[← Kompendium-Index](../README.md) · [Installation & Betrieb](installation.md)
