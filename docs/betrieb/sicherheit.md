# Sicherheit & Netzbetrieb

**Deutsch** · [English](../en/betrieb/sicherheit.md)

> Gilt ab **v2.6.0**. Dieses Kapitel beschreibt, wen der Energietracker
> hereinlässt, wie du ihn schützt und was du prüfen solltest, bevor du ihn
> über das eigene Heimnetz hinaus erreichbar machst.

---

## 1. Das Betriebsmodell in einem Satz

**Ohne Anmeldung kann jeder, der die Adresse erreicht, alles lesen, ändern
und löschen** — Zählerstände, Verträge, Standort, Sicherungen. Das ist der
Standard und fürs eigene Heimnetz gedacht, in dem nur du und deine Geräte
sind.

Schalte die Anmeldung ein (§ 3), sobald eines davon zutrifft:

- Die App ist von außen erreichbar: Portfreigabe im Router, Reverse-Proxy,
  Synology QuickConnect, DynDNS.
- Andere nutzen dasselbe Netz: Wohngemeinschaft, Gäste-WLAN ohne Trennung,
  Mehrparteienhaus mit gemeinsamem Netz.
- Die Daten gehören nicht nur dir (Vermietung, Verwaltung).

> **Nicht ohne Schutz ins Internet.** Der beste Weg von unterwegs ist ein VPN
> (WireGuard, Tailscale, das VPN der FRITZ!Box oder des NAS): Die App bleibt im
> Heimnetz, du wählst dich ein. Wer sie trotzdem öffentlich erreichbar macht,
> braucht HTTPS **und** eine Anmeldung — entweder die eingebaute (§ 3) oder die
> eines vorgeschalteten Proxys (§ 6).

## 2. Was ohne Anmeldung trotzdem geschützt ist

Auch im offenen Betrieb gelten seit v2.5.3/v2.6.0:

| Schutz | Wirkung |
|---|---|
| Fremde Webseiten | Eine andere Seite, die du im Browser offen hast, kann nichts ändern (Prüfung von `Sec-Fetch-Site`/`Origin`, Antwort 403) und die App nicht unsichtbar einbetten (`frame-ancestors`, § 8). |
| Webserver-Regeln | `data/` (alle Nutzdaten und Sicherungen), `src/`, `.git/` und andere Nicht-Auslieferungsdateien liefert der Webserver nicht aus (§ 9). |
| Content-Security-Policy | Nur Skripte der eigenen Installation laufen — eine zweite Linie gegen eingeschleustes HTML. |
| Fehlermeldungen | Keine Pfade, Dateinamen oder Zeilennummern in API-Antworten (nur mit `ET_DEBUG=1`); ein Serverfehler nennt eine Fehler-ID, die Einzelheiten stehen im Protokoll. |
| Belege *(v3.1.0)* | Fotos und PDFs werden am Inhalt geprüft und nur über die API ausgeliefert, ein PDF ohne Skripte (§ 9). |
| Texterkennung *(v3.1.0)* | Der Server verbindet sich nur mit Adressen im eigenen Netz, geprüft bei jedem Aufruf (§ 9). |
| Posteingang *(v3.7.0)* | Das Dokument bleibt auf dem Server, ausgelesen wird im eigenen Netz; ein fremder Anbieter nur nach Zustimmung (§ 9). |
| Größe und Schreibsperre *(v3.4.0)* | Große Anfragen nur dort, wo sie hingehören, gelesen wird erst nach der Anmeldung; ein langsamer Dienst hält keinen Schreibzugriff auf (§ 12). |
| Hostliste *(v3.4.0)* | In den Einstellungen setzbar, damit eine fremde Seite ihren Namen nicht auf deine Adresse umbiegen kann (§ 8). |

Das schützt vor fremden **Webseiten**, nicht vor fremden **Menschen oder
Geräten im Netz** — dafür ist die Anmeldung da.

## 3. Anmeldung einschalten

**In der App:** Einstellungen → Zugang und Sicherheit → „Anmeldung & Zugriff" → Passwort
(mindestens 8 Zeichen) zweimal eingeben → „Anmeldung einschalten". Dieser
Browser bleibt angemeldet; jeder andere fragt einmal nach dem Passwort und
bleibt dann angemeldet — seit v3.4.0 **30 Tage ab der letzten Nutzung**
(gleitend; bis v3.3 30 Tage ab der Anmeldung). Abmelden geht über den Knopf
in der Kopfleiste.

<!-- doc-claim: logout-clears-cache (AttachmentCacheTest) -->
**Abmelden löscht, was dieser Browser von der App aufbewahrt:**

- **das Cookie** der Sitzung;
- **die gespeicherten Antworten** der App für den Betrieb ohne Netz (seit
  v3.4.0 wieder vollständig; v3.1 bis v3.3 ließen sie liegen);
- **den Zwischenspeicher des Browsers** für diese Adresse *(v3.12.0)*: Die
  Abmelde-Antwort trägt `Clear-Site-Data: "cache"`. Browser beachten das nur
  über HTTPS und auf `localhost`.
- **Belege** (Fotos, Rechnungen) kommen seit v3.12.0 mit
  `Cache-Control: private, no-cache`: Der Browser fragt vor jeder Anzeige beim
  Server nach. Nach dem Abmelden antwortet der Server `401`, der Beleg bleibt
  verborgen, **auch ohne HTTPS**.

**Überall abmelden** *(v3.4.0)*: Einstellungen → Für dich → „Mein Konto“
bzw. Einstellungen → Zugang und Sicherheit. Alle Sitzungen dieser Person enden auf jedem
Gerät, auch auf diesem — etwa nach einem verlorenen Handy oder wenn jemand
das Cookie kopiert haben könnte. API-Schlüssel und der Home-Assistant-Token
bleiben gültig; die widerruft man einzeln.

Was sich damit ändert:

- Jede API-Route verlangt eine Sitzung (Browser) oder einen API-Schlüssel
  (Skripte, § 5). Ohne beides: `401`.
- **Home Assistant braucht dann einen Token** (§ 4) — ohne Token lehnt der
  Push jeden Wert ab. Für die Werte zurück nach Home Assistant braucht es
  zusätzlich einen API-Schlüssel `read` (§ 5).
- Das **Kalender-Abo** braucht einen Kalender-Schlüssel im Link (§ 5); die App
  legt ihn beim Abonnieren an (seit v3.1.0).
- `/api/health` antwortet ohne Anmeldung nur noch mit `{status, version}` —
  genug für Docker und Uptime-Monitore.
- Nach **fünf** falschen Passwörtern innerhalb von 15 Minuten ist die
  Anmeldung **für dieses Gerät 5 Minuten** gesperrt; zehn Fehlversuche für
  denselben Namen sperren diesen Namen, hundert insgesamt alle (Notbremse).
  Bis v3.3 galt eine Sperre für den ganzen Haushalt — jedes Gerät im Netz
  konnte so alle aussperren. Hinter einem Reverse-Proxy zählt die Adresse aus
  `X-Forwarded-For`, aber nur, wenn der Proxy in `ET_TRUSTED_PROXIES` steht.
- Die Antwortzeit verrät nicht, ob es einen Namen gibt (v3.4.0).
- Ein neues Passwort meldet alle anderen Geräte ab.

**Passwort vergessen?** Auf dem Server in `data/auth.json` den Wert von
`"mode"` auf `"off"` setzen — dann ist die Anmeldung aus, und du kannst in
den Einstellungen ein neues Passwort setzen. Im Docker-Container geht es
einfacher: den Container mit `ET_AUTH=off` starten (das Passwort setzt du dann
[über die API](../anleitungen/benutzer.md#5-passwort-vergessen), denn die Variable
sperrt das Formular). *(v3.15.1)* Das neue Passwort gehört **„admin“**: Hattest du ihn
gelöscht, legt die App ihn beim Einschalten wieder an. Bis v3.15.0 galt das neue
Passwort dann für niemanden.

### Über Umgebungsvariablen (Docker)

| Variable | Wirkung |
|---|---|
| `ET_AUTH` | `off`, `password` oder `proxy` — legt den Modus fest; die Einstellungen können ihn dann nicht ändern |
| `ET_ADMIN_PASSWORD_HASH` | Passwort als Hash statt in `data/auth.json`; die App kann es dann nicht ändern |

Einen Hash erzeugen:

```bash
php -r 'echo password_hash("dein-passwort", PASSWORD_DEFAULT), PHP_EOL;'
# oder ohne lokales PHP:
docker run --rm php:8.5-cli php -r 'echo password_hash("dein-passwort", PASSWORD_DEFAULT), PHP_EOL;'
```

> In `docker-compose.yml` jedes `$` im Hash verdoppeln (`$$2y$$10$$…`) —
> Compose liest `$` sonst als Variable und kürzt den Hash still.

## 4. Home Assistant

Der **Token** schützt ausschließlich den Push-Endpunkt `/api/ingest` — nicht
den Rest der API. Ohne Anmeldung ist er freiwillig; mit Anmeldung ist er
Pflicht. Einrichtung: [Home Assistant](../anleitungen/home-assistant.md).

- Verbindungen → Home Assistant zeigt, wann
  zuletzt ein Wert mit dem Token ankam (auf die Stunde genau) — die erste
  Frage bei der Fehlersuche.
- Ein neuer Token macht den alten sofort ungültig — den neuen dann in Home
  Assistant (`secrets.yaml`) eintragen und Home Assistant neu starten.
- Fällt ein Zählerstand gegenüber dem vorigen (Sensor-Aussetzer, Tausch),
  wird er gespeichert, aber **als Verdacht markiert** und zählt erst nach
  deiner Bestätigung — so erzeugt eine 0 aus Home Assistant keinen
  Phantomverbrauch.
- **Werte zurück nach Home Assistant** (seit v3.1.0): Die REST-Sensoren lesen
  `GET /api/summary`. Dafür gilt der Token nicht — mit eingeschalteter
  Anmeldung braucht Home Assistant einen API-Schlüssel mit Berechtigung
  `read` (§ 5), in der `secrets.yaml` als `energietracker_read`. Er darf nur
  lesen; ein `admin`-Schlüssel gehört nicht in Home Assistant.

## 5. API-Schlüssel für Skripte

Mit eingeschalteter Anmeldung brauchen Skripte und andere Programme einen
Schlüssel: Verbindungen → Schlüssel → „API-Schlüssel
für Skripte". Der Schlüssel (`etk_…`) wird **einmal** angezeigt; gespeichert
ist nur sein Hash.

| Berechtigung | darf |
|---|---|
| Lesen (`read`) | nur abrufen (`GET`) — z. B. für die REST-Sensoren in Home Assistant (`/api/summary`) oder eine Auswertung |
| Lesen und abhaken (`read_todo`, seit v3.15.0) | abrufen wie „Lesen“, dazu nur einen Punkt aus „Zu tun“ abhaken (`POST /api/todo/done`) — für die [Aufgabenliste der Integration in Home Assistant](../anleitungen/home-assistant.md#kalender-und-aufgabenlisten-v3150-integration-130); jede andere schreibende Route `403` |
| Verwalten (`admin`) | alles, auch ändern und löschen — z. B. für ein Sicherungsskript, das auch einspielt |
| Kalender (`calendar`, seit v3.1.0) | nur das Kalender-Abo `GET /api/calendar.ics`, und nur als `?token=…` im Link |
| nur Posteingang (`inbox`, seit v3.7.0) | nur ein PDF in den Posteingang legen (`POST /api/inbox`) — für den [Kurzbefehl](../anleitungen/posteingang.md#per-kurzbefehl-vom-iphone-oder-ipad) und die [E-Mail über Home Assistant](../anleitungen/posteingang.md#per-e-mail-über-home-assistant); jede andere Route `401` |
| KI lesen (`mcp`, seit v3.12.0) | nur die KI-Schnittstelle `POST /api/mcp`, lesend ([KI-Assistent anbinden](../anleitungen/ki-assistent.md)) |
| KI lesen und vorschlagen (`mcp_write`, seit v3.12.0) | dazu Vorschläge anlegen und übernehmen sowie ein PDF in den Posteingang legen (`POST /api/inbox`) |

```bash
curl -H "Authorization: Bearer etk_…" https://energie.example.org/api.php/api/backup/export > backup.json
```

Die Liste zeigt je Schlüssel, wann er zuletzt benutzt wurde. **Seit v3.12.0
zählt nur eine Anfrage, die die App mit dem Schlüssel angenommen hat**; ein
abgewiesener Versuch (falscher Bereich, falsche Route) ändert den Wert nicht.
Nicht mehr gebrauchte Schlüssel widerrufen.

**Kalender-Schlüssel.** Kalender-Apps können keine Kopfzeile senden; der
Schlüssel steht deshalb im Link und landet damit in Kalender-Synchronisationen
und Protokollen. Darum ist er eng gefasst:

- Er gilt nur für `/api/calendar.ics` und nur als `?token=…`. Auf jeder
  anderen Route, auch als `Authorization`-Kopfzeile, antwortet die App mit
  `401`.
- **Im Protokoll der App und im Zugriffsprotokoll des Images steht er nicht**
  *(v3.12.0)*, siehe [§ 10](#10-protokoll-und-fehlersuche). Für einen eigenen
  Webserver gilt der Hinweis dort.
- Ein `read`- oder `admin`-Schlüssel im Link wird abgewiesen (`401`) — sonst
  stünde ein Schlüssel mit Lesezugriff auf alles in jeder Kalender-App.
- Die App legt den Schlüssel an, wenn du unter Zu tun → Termine
  „Im Kalender abonnieren“ wählst und die Rückfrage mit „Link erzeugen“
  bestätigst — nicht schon beim Öffnen. Widerrufen unter Verbindungen → Schlüssel; der
  Kalender bekommt danach nichts mehr. Einrichtung:
  [Kalender abonnieren](../anleitungen/kalender.md).

### KI-Schlüssel und die KI-Schnittstelle *(v3.12.0)*

Ein KI-Assistent (etwa in VS Code, Cursor, LM Studio oder Open WebUI) liest
über `/api/mcp` mit, wenn ein Verwalter die Schnittstelle einschaltet
(Verbindungen → KI-Assistenten). Ab Werk ist sie aus;
`ET_MCP=off` sperrt sie fest. Für sie gelten eigene Regeln
([API, KI-Schnittstelle](../referenz/api.md#ki-schnittstelle-mcp-v3120)):

| Schutz | Wirkung |
|---|---|
| Eigener Schlüssel, immer | Bereich `mcp` (lesen) oder `mcp_write` (lesen und vorschlagen), nur in der Kopfzeile `Authorization`, auch ohne Anmeldung und im Proxy-Modus. Ein `read`- oder `admin`-Schlüssel gilt dort nicht, ein KI-Schlüssel nirgends sonst (außer `mcp_write` zum Ablegen im Posteingang). |
| Kein Zugriff aus dem Browser | Eine Anfrage mit fremdem `Origin` bekommt `403`. Es gibt keine Erlaubnisliste und kein CORS; KI-Programme senden keinen `Origin`. |
| Ratenbegrenzung | Je Schlüssel höchstens 120 Anfragen je Minute, 60 Aufrufe lesender Werkzeuge je Minute, je 30 Vorschläge und 30 Übernahmen je Stunde; darüber `429` mit `Retry-After`. Die Grenzen sind fest. |
| Falsche Schlüssel | Nach 20 unbekannten Schlüsseln innerhalb von 10 Minuten ist die Adresse für 5 Minuten gesperrt (`429`), auch für gültige Schlüssel. Hinter einem Reverse-Proxy zählt die Adresse aus `X-Forwarded-For` nur mit `ET_TRUSTED_PROXIES`; sonst teilen sich alle Geräte hinter dem Proxy eine Sperre. |
| Zugriffsprotokoll | Jede Anfrage steht mit Zeit, Schlüssel, Client, Werkzeug und Ergebnis in `data/mcp/journal.jsonl`, ohne Argumente, Inhalte oder Schlüssel. Verwalter sehen es unter Verbindungen → KI-Assistenten (`GET /api/mcp/journal`). Einträge älter als 90 Tage fallen weg, die Datei wechselt ab 1 MB. Nicht in der Sicherung. |
| Fremdtext | Namen, Notizen und Zitate aus Dokumenten stehen in den Antworten nur bereinigt im Feld `untrusted` (ohne Steuerzeichen und Rollenmarken), nie in Beschreibungen oder Anweisungen an die KI. |
| Keine Geheimnisse | Passwörter, Schlüssel, Token, Netzadressen aus den Einstellungen und Einträge anderer Schlüssel gibt die Schnittstelle nie heraus. |

Wer die Schnittstelle nicht braucht, lässt sie aus. Einen KI-Schlüssel, den
niemand mehr nutzt, widerrufen; das Protokoll zeigt, wann er zuletzt gefragt
hat.

## 6. Anmeldung über einen vorgeschalteten Proxy

Wer ohnehin einen Anmeldedienst betreibt (Authelia, Authentik, oauth2-proxy,
Synology SSO hinter einem Reverse-Proxy), lässt ihn die Anmeldung übernehmen:

```bash
ET_AUTH=proxy
ET_TRUSTED_PROXIES=172.18.0.0/16   # Adresse(n) oder Netze des Proxys, kommagetrennt
```

Den Benutzer meldet der Proxy in einer Kopfzeile — und die gilt **nur** bei
Anfragen von den Adressen in `ET_TRUSTED_PROXIES`. Von anderswo zählt sie
nicht, sonst könnte jeder sie selbst setzen. Welche Kopfzeile zählt
(seit v3.4.0):

| Betrieb | Es zählt |
|---|---|
| `ET_PROXY_USER_HEADER` ist gesetzt (z. B. `X-Forwarded-User`, `Remote-User`) | genau diese eine Kopfzeile — **empfohlen** für jeden Proxy außer Home Assistant |
| Home-Assistant-Ingress (erkennbar an `X-Ingress-Path` bzw. `X-Remote-User-Id`) | nur `X-Remote-User-Id` und `X-Remote-User-Name`; die Person wird über die stabile Kennung geführt (eine Umbenennung in Home Assistant macht keine neue Person) |
| keines von beiden | wie bis v3.3 die erste nicht leere von `Remote-User`, `X-Forwarded-User`, `X-Remote-User`, `X-Remote-User-Name`, `X-Remote-User-Id` — mit Warnung im Sicherheits-Check |

```bash
ET_PROXY_USER_HEADER=X-Forwarded-User   # die Kopfzeile, die dein Proxy setzt
```

Warum die feste Kopfzeile: Manche Proxys entfernen nur ihre eigene Kopfzeile
aus den Anfragen der Nutzer und reichen andere unverändert durch. Gilt dann
die erste Kopfzeile einer Liste, kann sich eine angemeldete Person als eine
andere ausgeben — auch als Verwalter. Mit `ET_PROXY_USER_HEADER` zählt nur
die Kopfzeile, die der Proxy selbst setzt. API-Schlüssel funktionieren im
Proxy-Modus zusätzlich.

Unter Home-Assistant-Ingress ist der Proxy der Supervisor:
`ET_AUTH=proxy` und `ET_TRUSTED_PROXIES=172.30.32.2`; `ET_PROXY_USER_HEADER`
bleibt leer. Den internen Hostnamen für die Vorlagen meldet die App seit
v3.4.0 ebenfalls nur dem Supervisor. Einzelheiten in
[Home Assistant](../anleitungen/home-assistant.md).

## 7. HTTPS

Die App selbst spricht kein TLS — das übernimmt der Reverse-Proxy (Caddy,
nginx, Traefik, Synology). Das Sitzungs-Cookie bekommt das Attribut `Secure`
automatisch, wenn die Anfrage über HTTPS kommt oder der Proxy
`X-Forwarded-Proto: https` setzt.

**Auch im Heimnetz lohnt HTTPS** (v2.11.0). Browser erlauben manche
Funktionen nur in einem sicheren Kontext, also über HTTPS oder `localhost`:

- Den Service Worker, und damit die Anzeige ohne Netz, gibt es über
  `http://<NAS-Adresse>` nicht.
- Die Home-Bildschirm-App auf dem iPhone ist dann nur ein Lesezeichen.

Kopieren (Token, YAML, Jahresverbrauch) geht seit v2.11.0 auch ohne HTTPS;
die App hat dafür einen Rückfall. Ein Reverse-Proxy mit Zertifikat schaltet
den Rest frei, etwa die Synology mit Let's Encrypt oder Caddy.

**Verbindungen der App ins Heimnetz** *(v3.10.0)*. Spricht die App selbst
einen Dienst im Heimnetz über `https://` an (Home Assistant, Texterkennung,
Auslesen im Heimnetz, evcc), prüft sie dessen Zertifikat. Für selbst
ausgestellte Zertifikate gibt es ein eigenes Stammzertifikat (Datei `ET_CA_FILE` oder Einstellung
`home_ca_pem`), zusätzlich zu den Stammzertifikaten des Systems, und als
Notlösung den Schalter `home_tls_insecure` („Zertifikat im Heimnetz nicht
prüfen“). Der wirkt nur für Adressen im Heimnetz, entschieden an der
aufgelösten Adresse, mit der die App dann auch verbindet. Ohne Prüfung kann
mitlesen, wer sich im Netz dazwischenhängt, auch einen Token. Einzelheiten:
[Einstellungen](../referenz/einstellungen.md#verbindungen-im-heimnetz-v3100).

## 8. Hostnamen und Einbetten

Eine **Hostliste** (opt-in) schützt gegen *DNS-Rebinding*: Eine fremde
Seite biegt ihre Domain auf die Adresse im Heimnetz um und wäre dann für den
Browser „dieselbe Seite". Mit gesetzter Liste beantwortet die App nur
bekannte Hostnamen, alle anderen mit `421`. Zwei Wege, beide gelten
zusammen:

- **In der App** *(v3.4.0)*: Einstellungen → Zugang und Sicherheit → „Hostnamen“ (nur
  Verwalter, Einstellung `allowed_hosts`). Für Apache und die Synology, die
  keine Umgebungsvariablen kennen. Beim Speichern muss der Name dabei sein,
  unter dem du die App gerade aufrufst — sonst lehnt die App ab, statt dich
  auszusperren. Der Sicherheits-Check (Einstellungen → Zugang und Sicherheit) meldet den
  offenen Betrieb ohne Hostliste und bietet an, den aktuellen Namen zu
  übernehmen.
- **Über die Umgebung:**

```bash
ET_ALLOWED_HOSTS=energie.example.org,*.fritz.box
```

IP-Adressen und `localhost` sind immer erlaubt — wer die App über ihre
Adresse aufruft, kommt immer hinein. Mit eingeschalteter Anmeldung ist
Rebinding ohnehin wirkungslos (das Cookie gehört nicht zur fremden Domain);
die Liste ist die zweite Linie für den offenen Betrieb.

**Einbetten:** Fremde Seiten dürfen die App nicht in einem Rahmen anzeigen —
sonst ließen sich Klicks auf „Neu anfangen" oder „Token erzeugen"
unterschieben. Für eine Webseiten-Karte im Home-Assistant-Dashboard dessen
Adresse eintragen: Einstellungen → Zugang und Sicherheit → „Einbetten", oder
`ET_FRAME_ANCESTORS=http://homeassistant.local:8123`. Erlaubt sind Ursprünge
(Schema, Host, optional Port, auch `*.domain`), mehrere durch Leerzeichen
getrennt.

## 9. Webserver: Was nicht ausgeliefert werden darf

| Pfad | Inhalt |
|---|---|
| `data/` | alle Nutzdaten, `auth.json`, Sicherungen und Snapshots |
| `src/`, `tests/`, `scripts/`, `docker/`, `docs/`, `demo-data/`, `vendor/`, `tools/`, `dist/`, `deploy/` | Quelltext, Tests, Hilfsdateien, Vorlagen (die drei letzten seit v3.1.0). Das Handbuch unter `docs/` liest die App seit v3.4.0 über `GET /api/docs` — nur aus einer Freigabeliste und mit Anmeldung, falls eingeschaltet; direkt bleibt es gesperrt |
| `.git/`, `.github/`, `.env` und alle Punktdateien | Historie, Konfiguration |
| `composer.json`, `Dockerfile`, `VERSION`, `*.md` im Wurzelverzeichnis | Projektdateien |

- **Docker (nginx):** im Image konfiguriert, nichts zu tun.
- **Apache (Synology Web Station, Shared Hosting):** Die mitgelieferte
  `.htaccess` sperrt diese Pfade mit `mod_rewrite` (404); `data/.htaccess`
  ist die zweite Sicherung. Voraussetzung: `AllowOverride` mindestens
  `FileInfo` und ein aktives `mod_rewrite` — in der Web Station Standard.
  Fehlt `mod_rewrite`, sperrt seit v3.4.0 `mod_alias` dieselben Pfade
  (`RedirectMatch 404`, ebenfalls nur `FileInfo`); bis v3.3 war der Schutz
  dann still aus.
- **Eigener nginx:** die `location`-Regeln aus `docker/nginx.conf`
  übernehmen.
- **Entwicklungsserver:** immer mit Router starten —
  `php -S 127.0.0.1:8080 router.php`. Ohne `router.php` liefert der
  PHP-Server jede Datei aus, auch `data/`. Nie auf `0.0.0.0` für andere
  freigeben. Ein Null-Byte in der Adresse (`%00`) beantwortet `router.php`
  seit v3.12.0 mit `404`, statt eine Fehlerausgabe mit Pfad zu zeigen.

**Selbsttest in der App** *(v3.4.0)*: Einstellungen → Zugang und Sicherheit
→ „Sicherheits-Check“. Der Browser fragt dort selbst nach `data/meta.json`;
liefert der Webserver die Datei aus, steht der Punkt rot da — dann wirken die
Regeln nicht (`AllowOverride` zu eng oder keines der beiden Module aktiv).

**Prüfen von Hand** (Adresse anpassen) — alle drei müssen `404` liefern:

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://nas.local/energietracker/data/meta.json
curl -s -o /dev/null -w '%{http_code}\n' http://nas.local/energietracker/.git/config
curl -s -o /dev/null -w '%{http_code}\n' http://nas.local/energietracker/src/bootstrap.php
```

### Belege und Texterkennung *(v3.1.0)*

**Belege.** Fotos und PDFs liegen unter `data/attachments/` — für den
Webserver gesperrt wie der Rest von `data/`. Heraus kommen sie nur über
`GET /api/attachments/{id}`, also mit derselben Anmeldung wie alles andere.

- Angenommen wird nur, was nach seinem **Inhalt** (den ersten Bytes) ein JPEG,
  PNG, WebP oder PDF ist; Endung und `Content-Type` zählen nicht. SVG und
  HTML, die Skripte tragen könnten, lehnt die App ab.
- Ausgeliefert wird mit dem gespeicherten Typ und
  `X-Content-Type-Options: nosniff` — der Browser rät nicht, was die Datei
  sein könnte. Seit v3.12.0 setzt das Image `nosniff` auch für alle
  statischen Dateien.
- Seit v3.12.0 mit `Cache-Control: private, no-cache` und `ETag`: kein Beleg
  bleibt nach dem Abmelden im Browser ([§ 3](#3-anmeldung-einschalten)).
- Ein PDF kommt mit `Content-Security-Policy: sandbox`: Es läuft ohne Skripte
  und ohne Zugriff auf die App.
- Grenzen: Foto 3 MB, PDF 10 MB, alle zusammen `attachments_max_mb`.

**Datenschutz beim Foto.** Der Browser verkleinert ein Zählerfoto vor dem
Hochladen und kodiert es neu als JPEG. Dabei fallen die EXIF-Daten weg — auch
der GPS-Ort, den Handys oft mitspeichern. Sicherungen und Snapshots enthalten die
Fotos: Wer eine Sicherung weitergibt, gibt die Fotos mit.

**Texterkennung nur im Heimnetz.** Ist ein Texterkennungsdienst eingetragen
(`ocr_endpoint`), verbindet sich der **Server** mit ihm — nie der Browser,
dessen Content-Security-Policy nur die eigene Seite erlaubt. Jede Adresse, auf
die der Name zeigt, muss lokal sein (Loopback, private Netze,
`100.64.0.0/10`, IPv6-ULA). Link-local (`169.254.0.0/16`, `fe80::/10`) zählt
seit v3.4.0 nicht mehr dazu: Dort antworten bei gemieteten Servern die
Metadatendienste der Anbieter. Geprüft wird bei jedem Aufruf nach der
Namensauflösung, verbunden wird mit genau der geprüften Adresse, Weiterleitungen
werden nicht verfolgt. So schickt weder ein Tippfehler noch ein umgebogener
DNS-Eintrag (DNS-Rebinding) ein Zählerfoto ins Internet. Einen Schalter dagegen
gibt es nicht; leer heißt: keine Verbindung. Das Ziel bestimmt, wer die
Einstellungen ändern darf — mit eingeschalteter Anmeldung nur Angemeldete und
`admin`-Schlüssel. Einrichtung:
[Texterkennung im Heimnetz](../anleitungen/texterkennung.md).

**Verbindungen nach außen** *(v3.4.0)*: Wetter (Open-Meteo),
Börsenpreise (SMARD, *v3.15.0* als Ausweichquelle Energy-Charts) und — nur eingeschaltet, einmal am Tag — der Hinweis auf
neue Versionen (GitHub, *v3.6.0*) nur über HTTPS, auch nach einer Weiterleitung, und
höchstens zwei Weiterleitungen; Texterkennung und evcc im Heimnetz ohne
Weiterleitung; das Auslesen in der Cloud (nur eingeschaltet, *v3.7.0*) nur über
HTTPS und ohne Weiterleitung. Jede Antwort höchstens 20 MB — eine größere bricht
die App ab, statt sie in den Speicher zu laden. **Den Hinweis auf neue Versionen,
den Standort und den Wetterabgleich ändern mit Anmeldung nur Verwalter**
*(v3.12.0)*, wie die übrigen Adressen im Netz.

**Eine Regel für eingetragene Adressen** *(v3.12.0)*. Eine IPv4 lässt sich in
IPv6 auf mehrere Arten schreiben: `::ffff:…` mit Punkten oder hexadezimal,
gekürzt oder ausgeschrieben, `::a.b.c.d`, NAT64 (`64:ff9b::/96`) und 6to4
(`2002::/16`). **Alle drei Wege mit einer eingetragenen Adresse prüfen sie an
einer Stelle**, verglichen wird an der Adresse selbst, nicht an ihrer
Schreibweise:

| Weg | Erlaubt | Eingebettete IPv4 |
|---|---|---|
| Texterkennung, evcc | nur Heimnetz | zählt nur als `::ffff:…`, damit verbindet das eigene System über IPv4. NAT64, 6to4 und `::a.b.c.d` laufen über fremde Übersetzer und sind **nie Heimnetz**. |
| Benachrichtigungen an Home Assistant | alles außer Link-local, unspezifiziert (`0.0.0.0/8`, `::`) und Metadatendienst | **jede Form zählt wie die IPv4**; das lokale NAT64-Präfix `64:ff9b:1::/48` ist gesperrt |
| Auslesen in der Cloud | nur öffentlich | `::ffff:…`, NAT64 und 6to4 zählen mit der IPv4; die veralteten Formen `::a.b.c.d` und `::ffff:0:a.b.c.d` sind **nie öffentlich** |

<!-- doc-claim: metadata-blocked (MetadataAddressTest) -->
**Metadatendienste sind auf allen drei Wegen gesperrt** *(v3.12.0)*, in jeder
Schreibweise: `169.254.169.254` (ohnehin Link-local), `fd00:ec2::254` und
`100.100.100.200`. Die letzte liegt in `100.64.0.0/10`, das sonst als Heimnetz
zählt (CGNAT, Tailscale). **Gesperrt ist nur diese eine Adresse**, nicht das
Netz.

### Auslesen in der Cloud *(v3.7.0)*

Für den Posteingang kann ein Cloud-Dienst die Post vom Versorger auslesen. Das
ist ein **Opt-in**: aus, bis es jemand einschaltet, der die Installation
verwaltet (Verbindungen → Post und Fotos auslesen → „Cloud“). Ohne dieses
Opt-in verlässt kein Dokument das Heimnetz. Alle Cloud-Wege, auch Claude, sind
**experimentell**: noch nicht mit echten Rückmeldungen geprüft; Karte und
Rückfrage vor dem Auslesen sagen das. Einrichtung:
[In der Cloud auslesen](../anleitungen/posteingang.md#in-der-cloud-auslesen).

**Wer was sieht.**

| Anbieter | Ziel | Was hinausgeht |
|---|---|---|
| Claude (Anthropic) | `api.anthropic.com` | das PDF des Dokuments und der Auftrag (welche Art, welche Felder) |
| OpenAI-kompatibel: OpenAI, Mistral, OpenRouter, Google Gemini, eigene Adresse | `api.openai.com`, `api.mistral.ai`, `openrouter.ai`, `generativelanguage.googleapis.com` bzw. die eingetragene Adresse | der Text des Dokuments (die Textebene, die der Browser liest) und der Auftrag |

Die Voreinstellungen füllen nur die Adresse vor; alle laufen über denselben
Anschluss und dieselbe Verbindung (unten). **Die Liste der Modelle** holt der
Server nach dem Speichern des Schlüssels (`GET /api/inbox/cloud/models`, nur
Verwalter): Dabei gehen nur der Schlüssel und die Anfrage nach der Liste hinaus,
kein Dokument; sie fragt nur den eingerichteten Dienst.

Der Dienst sieht den ganzen Inhalt des Dokuments — auch Name, Anschrift,
Zähler-, Kunden- und Vertragsnummer und Beträge. Andere Daten aus dem
Energietracker (Ablesungen, Verträge, Einstellungen) gehen nicht mit. Vor jedem
Auslesen nennt die App den Dienst und sein Ziel. Wie lange der Dienst eine
Anfrage aufbewahrt und wofür er sie nutzen darf, regeln seine Bedingungen;
darauf hat der Energietracker keinen Einfluss.

**Der API-Schlüssel**

- liegt nur auf dem Server, in `data/inbox_cloud_key.json` (Rechte `0600`,
  für den Webserver gesperrt wie der Rest von `data/`);
- geht nie zurück an den Browser — die Schnittstelle meldet nur `has_key`, das
  Feld bleibt leer;
- steht nicht in `settings.json`, also nicht in `GET /api/settings`, nicht in der
  Sicherung und in keinem Snapshot. Nach dem Einspielen einer Sicherung auf einem
  anderen Server fehlt er; dort geht nichts hinaus, bis jemand ihn neu einträgt;
- erscheint in keinem Protokoll und keiner Fehlermeldung. Wiederholt ein Dienst
  ihn in seiner Antwort, ersetzt die App ihn durch `***`;
- gehört beim OpenAI-kompatiblen Weg zum Host der Adresse: Wechselt jemand die
  Voreinstellung (etwa von Mistral auf OpenRouter), geht der bisherige Schlüssel
  nicht an den neuen Dienst.

Wer das Datenverzeichnis als Ganzes kopiert (etwa das Docker-Volume), kopiert
die Datei mit — so eine Kopie ist so vertraulich wie der Schlüssel selbst.

**Die Verbindung** baut der Server auf, nie der Browser. Sie ist das
Gegenstück zur Texterkennung: Dort muss jede Adresse im Heimnetz liegen, hier
darf keine dort liegen.

- Nur `https://`. Ein Name ohne Punkt oder mit einer Endung wie `.local`,
  `.lan`, `.home.arpa` oder `fritz.box` wird schon beim Speichern abgelehnt.
- Bei jedem Aufruf löst der Server den Namen auf, und **jede** Adresse muss
  öffentlich sein: kein privates Netz, kein Loopback, kein Link-local samt
  Metadatendienst, kein `100.64.0.0/10`, kein Multicast. IPv4 in IPv6
  (`::ffff:…`, NAT64, 6to4) zählt mit der eingebetteten Adresse, die
  veralteten Formen nie ([Eine Regel für eingetragene Adressen](#belege-und-texterkennung-v310)).
- Verbunden wird mit genau der geprüften Adresse, ohne Proxy aus der Umgebung
  und ohne Weiterleitung. Die Antwort darf höchstens 20 MB groß sein.

**Einschalten darf nur ein Verwalter**: `PATCH /api/inbox/cloud`, die
Modellliste `GET /api/inbox/cloud/models`, die Prüfung des eigenen Diensts
`GET /api/inbox/local/check` und die Schlüssel `inbox_*` in
`PATCH /api/settings` antworten Mitgliedern mit `403`. *(v3.13.0)* Ebenso die
Schnittstelle, das Modell und das Zeitlimit der Texterkennung (`ocr_api`,
`ocr_model`, `ocr_timeout_s`) und Ereignisse und Uhrzeit der Benachrichtigung an
Home Assistant (`ha_notify_events`, `ha_notify_hour`): Sie wirken für alle. Ein
unveränderter Wert, den eine Seite mitschickt, geht durch; Mitglieder sehen diese
Felder gesperrt. Ein Test ordnet jeden Schlüssel der Einstellungen einer Rolle zu
(Verwalter oder Mitglied), damit ein neuer nicht still für Mitglieder offen ist.
Ohne Anmeldung darf das jeder, der die App erreicht — wie alles andere
(Abschnitt 1).

### Posteingang *(v3.7.0)*

Der Posteingang liest Versorgerpost mit einer KI im eigenen Netz aus
([Anleitung](../anleitungen/posteingang.md)). Was wohin geht:

| Was | Wohin |
|---|---|
| das PDF | in den Belegspeicher (`data/attachments/`, Art `inbox_pdf`), ausgeliefert wie jeder Beleg; in der Sicherung |
| die Textebene | liest der **Browser** mit dem mitgelieferten PDF.js (ohne `eval`, keine Skripte aus dem PDF) und schickt sie an den eigenen Server; gespeichert wird sie nicht |
| der Text ohne AGB-Seiten | vom **Server** an den Dienst der Texterkennung (`ocr_endpoint`) — dieselbe Heimnetz-Regel wie oben, geprüft bei jedem Aufruf nach der Namensauflösung, verbunden mit genau der geprüften Adresse |
| das Ergebnis (Werte, Belegstellen, Seiten) | in `inbox.json`, je Dokument zwischengespeichert; in der Sicherung |

- Den Anbieter (`inbox_provider`, Umschalter Lokal | Cloud der Karte
  „Auslesen“) stellen mit eingeschalteter Anmeldung nur Verwalter um — wie die
  Adresse der Texterkennung. „Verbindung prüfen“ fragt den eigenen Dienst nur
  nach seinen Modellen, mit derselben Heimnetz-Regel und ohne Dokument. Einen Anbieter außerhalb
  des Heimnetzes nimmt der Server dort nur an, solange ein Verwalter das
  [Auslesen in der Cloud](#auslesen-in-der-cloud-v370) für ihn eingeschaltet
  hat und ein Schlüssel da ist. Er bekommt ein Dokument nur nach ausdrücklicher
  Zustimmung im Browser — je Dokument, bei der Warteschlange einmal für die
  Dokumente dieses Laufs; gemerkt wird sie nicht. Ohne sie antwortet der Server
  `409` und schickt nichts.
- Ein Aufruf des Diensts hält die Schreibsperre nicht (§ 12); geschrieben wird
  erst, wenn die Antwort da ist.
- Übernommen wird über dieselben Dienste und Prüfungen wie bei der
  Handeingabe; nichts ohne Klick.

**Eingangskanäle *(v3.7.0, Paket betrieb)*.** Kurzbefehl, Ordner und E-Mail
legen nur ab — gelesen und übernommen wird wie oben.

- **Schlüssel „nur Posteingang“** (`inbox`, § 5): darf `POST /api/inbox` und
  sonst nichts, auch kein Lesen; ein verlorenes Telefon öffnet damit keine Daten.
  Ohne Anmeldung nimmt der Posteingang PDFs aus dem ganzen Heimnetz an — wie
  jede andere Route.
- **Überwachter Ordner** `data/posteingang/`: eingelesen nur mit Verwalterrechten
  (`POST /api/inbox/folder`), nur Dateien direkt im Ordner, die nach `realpath`
  dort liegen; keine symbolischen Links (weder Datei noch Ordner noch Ablage),
  keine Unterordner, keine versteckten Dateien. PDF wird am Inhalt erkannt
  (`%PDF-`), die Grenze ist dieselbe wie beim Hochladen (10 MB). Abgelegtes wird
  nach `übernommen/` bzw. `fehler/` verschoben, nie gelöscht. Der Ordner liegt im
  Datenverzeichnis, das kein Webserver ausliefert (§ 9).
- **E-Mail über Home Assistant**: Der Anhang kommt als Base64 im JSON-Körper;
  dieselben Prüfungen wie beim Hochladen. Die Zugangsdaten des Postfachs kennt
  nur Home Assistant.

### KI-Assistenten (MCP) *(v3.12.0)*

Die KI-Schnittstelle `POST /api/mcp` ist ab Werk aus; einschalten kann sie nur
ein Verwalter, `ET_MCP=off` sperrt sie fest. Einrichtung:
[KI-Assistent anbinden](../anleitungen/ki-assistent.md).

- **Immer ein eigener Schlüssel** mit Bereich `mcp` (lesen) oder `mcp_write`
  (lesen und vorschlagen), auch ohne Anmeldung und im Proxy-Modus. Er gilt nur
  an `/api/mcp` (`mcp_write` dazu an `POST /api/inbox`); andere Schlüssel und
  Sitzungen zählen dort nicht. Nie in der URL.
- **Kein Browser:** Eine Anfrage mit fremdem `Origin` wird abgewiesen, CORS gibt
  es nicht. KI-Programme senden keinen `Origin`.
- **Schreiben nur zweistufig:** Ein Vorschlag schreibt nichts; übernommen wird
  er nur mit Kennung und wörtlicher Zusammenfassung, binnen 15 Minuten, einmal,
  mit demselben Schlüssel. Die Zusammenfassung baut der Server aus
  Strukturdaten, nie aus Dokumenttext; sie nennt Beträge, Preise und Fristen.
- **Bestätigung in der App (`mcp_apply_in_app`, ab Werk an):** `apply_proposal`
  schreibt dann nichts; eine Person mit Verwalterrecht übernimmt in der Oberfläche,
  CSRF wie jede Aktion dort, bis zu 24 Stunden. Übernehmen und Ablehnen nehmen keinen
  Schlüssel an (`403`, auch ohne Anmeldung) und gelten nur aus der eigenen Oberfläche. Das
  schützt gegen ein Skript mit dem Schlüssel, ein Programm auf „immer erlauben“ und
  eingeschleuste Anweisungen in Dokumenten. **Ohne Anmeldung** kann aber jedes Programm im
  Heimnetz die App bedienen und sich als Browser ausgeben, auch eine KI mit eigenem Netz-
  oder Shell-Zugriff: **Dagegen hilft nur die Anmeldung.** Mit dem Schalter aus bleibt nur
  die Bitte an das Programm (`requiresUserInteraction`); ob Programme sie beachten, ist
  nicht geprüft.
- **Fremdtext** (Namen, Notizen, Zitate) steht bereinigt und gekürzt nur im
  Feld `untrusted`, nie in Beschreibungen, Anweisungen oder Zusammenfassungen.
- **Was nie hinausgeht:** `data/auth.json` und jeder Schlüssel oder Hash,
  Einstellungen mit Netzadressen, Personen und Rollen, Sicherungen, Protokolle,
  Vorschläge anderer Schlüssel. Kennnummern und Original-PDFs nur mit
  `mcp_share_identifiers` bzw. `mcp_share_documents` (ab Werk aus). Ohne den ersten
  Schalter ersetzt die App Nummern, die sie kennt, auch in Zitaten, Textwerten, Dateinamen,
  Anbieter, Tarif, Notizen, Namen und in Titel und Text von Hinweisen und Rechte-Befunden
  *(v3.12.0)*. Anbieter und Tarif selbst gelten nicht als Kennnummer,
  eine kurze Nummer ohne Bezeichnung erkennt die App nicht, und was die KI selbst aus einem
  Original liest, kann sie nicht zurückhalten.
- **Keine Werkzeuge** für Einstellungen, Personen, Schlüssel, Sicherungen oder
  Löschen; kein Werkzeug ruft eine Adresse ab oder startet ein Auslesen in der
  Cloud.
- **Ratengrenzen** je Schlüssel und eine Sperre nach falschen Schlüsseln je
  Adresse ([Grenzen](../anleitungen/ki-assistent.md#grenzen)). Vorschläge und
  Protokoll liegen unter `data/mcp/`, nicht in der Sicherung. Auch das Ablegen im Posteingang
  mit dem KI-Schlüssel hat seinen Topf, eine kleinere Körpergrenze und eine Zeile im
  Protokoll, und es geht nur bei eingeschalteter Schnittstelle.
- **Aus dem Internet** nur über einen Reverse-Proxy mit HTTPS, der nur
  `/api/mcp` durchlässt; OAuth bietet v3.12.0 nicht
  ([Aus der Cloud](../anleitungen/ki-assistent.md#aus-der-cloud-nur-mit-eigenem-https-zugang)).

## 10. Protokoll und Fehlersuche

- `ET_DEBUG=1` schreibt Datei, Zeile und Ausnahmetyp in Fehlerantworten —
  nur kurzzeitig zur Fehlersuche setzen, nie dauerhaft im offenen Betrieb.
- Ein `500` nennt eine Fehler-ID (`error_id`); dieselbe ID steht im
  Protokoll (Docker: `docker logs energietracker`). Seit v3.10.0 nur bei
  unerwarteten Fehlern: Lehnt ein Dienst ab oder antwortet nicht (etwa `502`
  oder `504` beim Auslesen in der Cloud), steht sein Grund in der Antwort und
  im Protokoll als `warning`, ohne Fehler-ID.
- Snapshots und Sicherungen enthalten alle Nutzdaten. `data/auth.json` (Passwort-
  Hash, Token-Hashes, Schlüssel) ist **nicht** Teil der Sicherung — nach einem
  Umzug Anmeldung und Token neu einrichten.
- **Keine Zugangsdaten im Protokoll** *(v3.12.0)*. Die App schreibt zu jeder
  Meldung die Anfrage-URI mit, aber ohne die Werte von `token`, `key`,
  `password`, `secret` und verwandten Parametern und ohne alles, was wie ein
  Schlüssel der App aussieht (`etk_…`, `et_…`); dort steht `***`. Das
  Zugriffsprotokoll von nginx im Image nennt nur den Pfad, eine Abfrage steht
  als `?...` da.
- **Eigener Webserver:** Das Standardformat von Apache (`combined`, `%r`) und
  nginx (`$request`) schreibt die ganze Adresse samt `?token=…` des
  Kalender-Abos ins Zugriffsprotokoll. Wer das Protokoll weitergibt, nimmt ein
  Format ohne Abfrage: bei Apache `%m %U %H` statt `%r`, bei nginx das Format
  `et_main` aus `docker/nginx.conf`.

  ```apache
  LogFormat "%h %l %u %t \"%m %U %H\" %>s %b \"%{Referer}i\" \"%{User-Agent}i\"" et_ohne_abfrage
  CustomLog ${APACHE_LOG_DIR}/access.log et_ohne_abfrage
  ```

- **Dateien mit Geheimnissen liest nur der Webserver** *(v3.12.0)*.
  `auth.json` (Sitzungsgeheimnis, Passwort-, Token- und Schlüssel-Hashes),
  `inbox_cloud_key.json` und `ha_notify_secret.json` schreibt die App mit den
  Rechten `0600`; alle anderen Dateien bleiben `0644`. Ältere Installationen
  stellt die App bei der nächsten Anfrage um. Wer das Datenverzeichnis vom Host
  aus sichert, braucht dafür `root` oder den Benutzer des Webservers (Docker:
  UID 82, ohne root: UID 10001, Synology: `http`). Wechselt die UID des
  Containers, gehört der Ordner danach der neuen UID (`chown -R`), sonst kann
  die App diese Dateien nicht mehr lesen und antwortet mit `503`.

## 11. Checkliste vor der Freigabe nach außen

- [ ] Anmeldung eingeschaltet (§ 3) oder Proxy-Anmeldung mit `ET_PROXY_USER_HEADER` (§ 6)
- [ ] HTTPS über den Reverse-Proxy (§ 7)
- [ ] Home Assistant mit Token, Rückkanal mit `read`-Schlüssel (§ 4)
- [ ] Kalender-Abo nur mit Kalender-Schlüssel im Link (§ 5)
- [ ] `data/` & Co. liefern `404` — der Sicherheits-Check zeigt es (§ 9)
- [ ] Hostliste gesetzt: Einstellungen → Zugang und Sicherheit oder `ET_ALLOWED_HOSTS` (§ 8)
- [ ] `ET_DEBUG` nicht gesetzt (§ 10)
- [ ] Docker: gehärtet oder ohne root, Port nur auf `127.0.0.1` hinter dem Reverse-Proxy (§ 13)
- [ ] Besser noch: VPN statt Freigabe (§ 1)

## 12. Größengrenzen und Schreibsperre *(v3.4.0)*

**Größe einer Anfrage.** Die App prüft die angegebene Größe, bevor sie ein
Byte liest, und liest den Körper erst nach der Anmeldung. Bis v3.3 las sie
jede Anfrage vorab ganz ein — wenige parallele Anfragen eines Geräts ohne
Anmeldung brachten ein NAS an die Speichergrenze.

| Route | Höchstens |
|---|---|
| ohne Anmeldung erreichbar: `POST /api/ingest`, `POST /api/session` | 1 MB |
| Belege, Posteingang (`POST /api/inbox`, *v3.7.0*), CSV- und Zeitreihen-Importe (`…/import-csv`, `…/import-series`, `…/import-evcc`) | 256 MB |
| Sicherung einspielen (`POST /api/backup/import`) *(v3.15.0, bis dahin 256 MB)* | 1 GB |
| alle anderen | 8 MB |

Darüber antwortet die App mit `413`. Im Docker-Image setzt nginx dieselben
Grenzen (`client_max_body_size` 8 MB, 256 MB bzw. 1 GB nur für diese Routen). *(v3.15.0)* Die App liest die
Belege einer Sicherung Datei für Datei, der Speicher wächst nicht mit ihnen. Mit
**Apache** gehört die Entsprechung in die Server- oder VirtualHost-
Konfiguration — `LimitRequestBody` ist in `.htaccess` nur mit
`AllowOverride All` erlaubt und würde sonst jede Anfrage mit `500`
beantworten:

```apache
LimitRequestBody 8388608
<LocationMatch "/api(\.php/api)?/(attachments|inbox|.+/import-(csv|series|evcc))$">
    LimitRequestBody 268435456
</LocationMatch>
<LocationMatch "/api(\.php/api)?/backup/import$">
    LimitRequestBody 1073741824
</LocationMatch>
```

**Schreibsperre.** Schreibende Anfragen laufen nacheinander (sonst gingen bei
gleichzeitigen Schreibern Änderungen verloren). Seit v3.4.0 hält ein Aufruf
eines fremden Dienstes die Sperre nicht mehr: Die Texterkennung schreibt
nichts und sperrt gar nicht, Wetter, SMARD und evcc holen erst die Daten und
sperren dann nur für das Schreiben. Bis v3.3 blockierte eine Texterkennung bis
zu fünf Minuten jeden Schreibzugriff, auch den Home-Assistant-Push. Wartet
eine Anfrage länger als 15 Sekunden auf die Sperre, antwortet die App mit
`503` und `Retry-After: 5`, statt unbegrenzt zu warten (`ET_LOCK_WAIT_S`
ändert die Frist, 1 bis 120 Sekunden).

## 13. Container härten *(v3.4.0)*

**php-fpm nur intern.** Das Basis-Image lässt php-fpm auf allen
Schnittstellen lauschen. Seit v3.4.0 bindet das Image es an `127.0.0.1`;
andere Container im selben Docker-Netz — bei `network_mode: host` jedes Gerät
im Netz — erreichen FastCGI nicht mehr direkt, an jeder Anmeldung vorbei. Die
CI prüft das bei jedem Lauf am laufenden Container.

**Gehärteter Betrieb.** Wer mag, startet den Container mit weniger Rechten:
keine neuen Privilegien, nur die nötigen Capabilities, nur lesbares
Dateisystem und der Port nur auf `127.0.0.1` hinter einem Reverse-Proxy. Das
Beispiel steht in [Docker-Betrieb](docker.md#gehärteter-betrieb-v340); die CI
startet das Image bei jedem Lauf genau so.

**Ohne root *(v3.5.0)*.** Noch einen Schritt weiter geht die Variante mit der
Endung `-rootless`: Kein Prozess läuft als root, der Container braucht keine
einzige Capability, und der Start stellt keine Rechte um. Dafür muss der
Datenordner der UID des Containers (10001) gehören — Beispiel und Umstieg in
[Docker-Betrieb → Ohne root](docker.md#ohne-root-v350). Die CI startet auch
diese Variante bei jedem Lauf und prüft, dass kein Prozess mit UID 0 läuft.

**Aktuelles Basis-Image.** Jede Woche baut GitHub den neuesten Release-Tag
auf dem aktuellen Basis-Image neu (gleicher Code, neue Pakete; seit v3.5.0
beide Varianten) und prüft die Images auf bekannte Lücken. Ein festgeschriebener Tag wie `3.4.0` bekommt so
Sicherheitsupdates von Alpine und PHP, ohne dass sich an der App etwas ändert.

**Signiert und geprüft *(v3.10.0)*.** Jedes veröffentlichte Image ist mit
cosign signiert, auch jeder wöchentliche Neubau; Stückliste (SBOM) und
Herkunftsnachweis hängen am Image. Geprüft wird es direkt nach jedem Release
und nach jedem Neubau, gemeldet werden nur Lücken, für die es eine Korrektur
gibt. Bei einer kritischen oder hohen Lücke mit Korrektur wird das Image
binnen 7 Tagen neu gebaut ([SECURITY.md](../../SECURITY.md)), und die App in
Home Assistant bekommt eine neue Patch-Version, damit Home Assistant das neu
gebaute Image holt. Das Image
enthält kein Python mehr und kein supervisord. Prüfen:
[Docker-Betrieb → Signatur und Stückliste prüfen](docker.md#signatur-und-stückliste-prüfen-v3100).

## 14. Sicherheitslücke gefunden?

Bitte **nicht** als öffentliches Issue melden, sondern wie in
[`SECURITY.md`](../../SECURITY.md) beschrieben. Du bekommst binnen 7 Tagen
eine Eingangsbestätigung.

---

[← Kompendium-Index](../README.md) · [Docker-Betrieb](docker.md) ·
[API-Referenz](../referenz/api.md)
