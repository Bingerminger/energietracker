# Energietracker mit Home Assistant verbinden

**Deutsch** · [English](../en/anleitungen/home-assistant.md)

**Welche Funktion mit Home Assistant zusammenspielt,** steht in [Funktionsliste: Was Energietracker kann](../referenz/funktionsliste.md).

> **Ziel:** Home Assistant (HA) liest deine Smart Meter automatisch aus und
> schickt die Zählerstände an den Energietracker. Du pflegst keine Werte mehr
> von Hand — der Energietracker übernimmt Verträge, Kostenberechnung und
> Prognosen, HA liefert still im Hintergrund die Daten.

Diese Anleitung beschreibt die Schnittstelle, die der Energietracker selbst mitbringt (ab Energietracker
**v1.9.0**, Feature F1009).

> [!WARNING]
> **Achtung vor kursierenden Forenanleitungen.** Es gibt eine populäre, aber
> **technisch falsche** Anleitung (KI-generiert), die `POST /api.php` mit einem
> `{"action":"add_reading", "value":…, "timestamp":…}` und einen Token aus
> `settings.json` beschreibt. **Nichts davon existiert im Energietracker** — ein
> Feld `timestamp` gibt es nur in `POST /api/ingest` (seit v3.3.0, Schritt 3).
> Nutze ausschließlich die hier beschriebene Schnittstelle.

---

## Überblick: Wie die Anbindung funktioniert

```
┌─────────────────┐   täglicher Push      ┌────────────────────┐
│  Home Assistant │  ──────────────────▶  │   Energietracker   │
│  (Smart Meter)  │   POST /api/ingest    │  Verträge · Kosten │
│                 │   Bearer-Token        │  Prognosen · UI    │
│                 │  ◀──────────────────  │                    │
│  Sensoren       │   GET /api/summary    │                    │
└─────────────────┘   stündlich           └────────────────────┘
```

1. **API-Token** im Energietracker erzeugen (einmalig) → schützt den Push.
2. Jedem Zähler einen **Alias** geben (z. B. `stromzaehler_haus`).
3. In HA ein **REST-Command** + eine **Automatisierung** anlegen, die um
   Mitternacht die Zählerstände sendet.
4. Optional (seit v3.1.0): **Werte zurück** — REST-Sensoren zeigen Saldo,
   Prognose und Tage seit der letzten Ablesung in Home Assistant
   ([Schritt 5](#schritt-5--werte-zurück-nach-home-assistant)).
5. Optional (seit v3.9.0): **Benachrichtigungen**. Der Energietracker meldet
   fällige Termine, Fristen, Warnungen und neue Dokumente selbst an Home
   Assistant ([Schritt 6](#schritt-6--benachrichtigungen-an-home-assistant-v390)),
   dazu der [Sensor „Zu tun“](#sensor-zu-tun-v390).

**Datenschutz:** Nichts davon verlässt dein Heimnetz, außer du richtest es
selbst so ein (etwa eine Adresse von Home Assistant außerhalb, über einen
Fernzugang). Der Energietracker spricht nur die Adresse an, die du einträgst.

Alle Schritte lassen sich direkt im Energietracker unter
**Verbindungen → Home Assistant** vorbereiten
(inkl. Copy-&-Paste-YAML).

Wo läuft der Energietracker? Mit **Home Assistant OS** als App direkt in Home
Assistant (nächster Abschnitt). Läuft er schon als Docker-Container, auf einer
NAS oder einem Webserver ([Installation](../betrieb/installation.md)), geht es
mit [Schritt 1](#schritt-1--api-token-erzeugen) weiter.

---

## Als App in Home Assistant OS

*Neu seit v3.5.0.* Mit Home Assistant OS (oder Supervised) läuft der
Energietracker als App (früher „Add-on“) in Home Assistant — ohne eigenen
Docker-Host, mit Eintrag in der Seitenleiste und Anmeldung über die Benutzer
von Home Assistant. Die App nutzt dasselbe Image wie der Docker-Betrieb; ihre
Version ist die des Energietrackers. *(v3.14.0)* Sie ist nicht mehr als
experimentell gekennzeichnet; Rückmeldungen aus echten Installationen sind
weiter willkommen ([Issues](https://github.com/Bingerminger/energietracker/issues)).

**Installieren**

Mit einem Klick: [Repository zu Home Assistant hinzufügen](https://my.home-assistant.io/redirect/supervisor_add_addon_repository/?repository_url=https%3A%2F%2Fgithub.com%2FBingerminger%2Fenergietracker-ha) — öffnet
deine Home-Assistant-Instanz mit dem Dialog und der Adresse
`https://github.com/Bingerminger/energietracker-ha`. Von Hand:

1. Das Repository der App hinzufügen: in Home Assistant unter
   **Einstellungen → Apps** den App-Store öffnen, im Menü **⋮ →
   Repositories** die Adresse `https://github.com/Bingerminger/energietracker-ha`
   eintragen. Oder mit einem Klick:
   [Repository in Home Assistant hinzufügen](https://my.home-assistant.io/redirect/supervisor_add_addon_repository/?repository_url=https%3A%2F%2Fgithub.com%2FBingerminger%2Fenergietracker-ha).
2. **Energietracker** installieren und starten.
3. Auf der Info-Seite der App **„In Seitenleiste anzeigen“** einschalten: Nach
   der Installation ist der Schalter aus. Dort empfiehlt sich auch
   **„Automatische Updates“**: Dann kommt jede neue Version von selbst. In der
   App steht unter Einstellungen → Anzeige und Erinnerungen deshalb statt „Auf
   neue Versionen hinweisen“ dieser Hinweis, mit einem Link auf die Info-Seite
   der App *(v3.14.0)*.
4. In der Seitenleiste erscheint **Energietracker**. Die erste Person, die ihn
   öffnet, verwaltet die Installation.

**Was die App einstellt** (Auszug aus ihrer `config.yaml`):

```yaml
image: ghcr.io/bingerminger/energietracker   # dasselbe Image wie mit Docker
arch: [aarch64, amd64]
init: false            # das Startskript des Images ist PID 1
ingress: true
ingress_port: 80       # nginx im Image
ingress_stream: true   # Uploads über 16 MiB (Backups mit Belegen)
ports:
  80/tcp: null         # direkter Port aus
homeassistant_api: true   # v3.9.0: Benachrichtigungen über den Supervisor
map:
  - type: share        # v3.9.0: Ordner /share für den Posteingang
    read_only: false
environment:
  ET_DATA_DIR: "/data"
  ET_AUTH: "proxy"
  ET_TRUSTED_PROXIES: "172.30.32.2"
  ET_INBOX_DIR: "/share/energietracker/posteingang"
```

**Unterschiede zum Docker-Betrieb**

| | App in Home Assistant OS | Docker |
|---|---|---|
| Aufruf | Seitenleiste (Ingress) | eigene Adresse mit Port |
| Anmeldung | Benutzer von Home Assistant, fest eingestellt | aus, Passwort oder Proxy — nach Wahl |
| Rollen | wer zuerst öffnet, verwaltet; alle weiteren sind Mitglieder | je nach Anmeldung |
| Offline erfassen, als Handy-App installieren | nein — die Seite gehört Home Assistant | ja |
| Daten | Speicher der App (`/data`), in den Sicherungen von Home Assistant enthalten | Volume oder Ordner |
| Posteingang-Ordner *(v3.9.0)* | `/share/energietracker/posteingang` (Freigabe „share“) | `posteingang/` im Datenverzeichnis |
| Benachrichtigungen *(v3.9.0)* | über den Supervisor, ohne weitere Einrichtung | Webhook oder Adresse mit Token |
| Updates | als App-Update in Home Assistant, empfohlen mit „Automatische Updates“ | neues Image-Tag; auf Wunsch „Auf neue Versionen hinweisen“ |
| Umgebungsvariablen | legt die App fest | alle `ET_*` |
| Protokoll | Reiter „Protokoll“ der App | `docker logs` |

Jeder Benutzer von Home Assistant sieht den Eintrag in der Seitenleiste;
Rollen änderst du unter Einstellungen → Zugang und Sicherheit. Eine Person wird über die
Kennung des HA-Benutzers geführt, eine Umbenennung in Home Assistant macht
keine neue. Der Gesundheitscheck des Images (`/api/health`) ist zugleich die
Überwachung der App: Mit „Watchdog“ startet Home Assistant sie bei einem
Fehler neu. Seit v3.10.0 endet die App, wenn nginx oder php-fpm im Image
ausfällt (bis v3.9 startete `supervisord` den Dienst im Container neu); zurück
kommt sie dann über den Watchdog. Lass ihn deshalb eingeschaltet.

**Zählerstände aus Home Assistant in die App.** Die Schritte 1 bis 5 unten
gelten unverändert, nur die Adresse ist eine andere: Home Assistant erreicht
die App in seinem eigenen Netz unter `http://<Hostname der App>` (Port 80,
ohne Ingress), etwa `http://1a2b3c4d-energietracker`. Die Vorlagen unter
Verbindungen → Home Assistant setzen den
richtigen Namen ein. Weil die Anmeldung an ist, braucht der Push einen
**Token** (Schritt 1) und die Sensoren einen **Lese-Schlüssel** (Schritt 5).

**Umzug von einer Docker-Installation.** In der alten Installation unter
Einstellungen → Daten und Sicherung → Sicherung und Wiederherstellung die Sicherung
herunterladen, in der App an derselben Stelle einspielen (*v3.15.0:* bis 1 GB,
auch über den Ingress; bis v3.14 höchstens 256 MB). Personen, Token und Schlüssel gehören nicht
zur Sicherung: Token und Lese-Schlüssel in der App neu erzeugen und die Adresse
im `rest_command` und in den Sensoren anpassen. Die App darf nicht älter sein
als die Installation, aus der die Sicherung stammt.

**Direkter Port (optional).** Standardmäßig aus. Sollen Geräte außerhalb von
Home Assistant die App erreichen (ein Push von einem anderen Rechner, ein
Kalender-Abo auf dem Handy), gib in der App unter Konfiguration → Netzwerk
einen Port frei, etwa `8095`. Dort kennt die App keine Person: Der Push
braucht seinen Token, der Kalender seinen Schlüssel; die Oberfläche bleibt in
der Seitenleiste. Unter Ingress nennt „Im Kalender abonnieren“ die Adresse im
Netz von Home Assistant ([Kalender](kalender.md)) — für das Handy den Anfang
bis `/api.php` durch `http://<Adresse von Home Assistant>:8095` ersetzen.

**Versorgerpost in den Posteingang *(v3.9.0)*.** Seit v3.9.0 bindet die App
die Freigabe `/share` von Home Assistant ein. Der
[überwachte Ordner](posteingang.md#überwachter-ordner) ist dort
`/share/energietracker/posteingang`; die App legt ihn beim Start an. Mit der
App „Samba share“ erscheint er im Netz als
`\\<Adresse von Home Assistant>\share\energietracker\posteingang`.
Ein PDF, das du dort ablegst, ist nach spätestens fünf Minuten im Posteingang
(die App liest den Ordner nach Anfragen, der Gesundheitscheck fragt alle 30
Sekunden). *(v3.14.0)* Dateien über „Samba share“ liest die App und verschiebt
sie. **Einen Ordner legst du dort nicht über das Netz an:** Er gehört dann
`root`, die App darf darin nicht schreiben und liest bis dahin nichts aus dem
Ordner ein; der Posteingang zeigt das an
([Schreibrecht im Ordner](posteingang.md#schreibrecht-im-ordner-v3140)).
Weitere Wege: **E-Mail** über die IMAP-Integration von Home Assistant ([unten](#versorgerpost-per-e-mail)) und der **Kurzbefehl** vom
iPhone oder iPad über einen freigegebenen direkten Port
([Kurzbefehl](posteingang.md#per-kurzbefehl-vom-iphone-oder-ipad)).

**Benachrichtigungen *(v3.9.0)*.** Die App darf über den Supervisor mit Home
Assistant sprechen (`homeassistant_api: true`). Unter Verbindungen →
Benachrichtigungen genügt „Benachrichtigungen
senden“ ([Schritt 6](#schritt-6--benachrichtigungen-an-home-assistant-v390)).
Über diesen Zugang handelt die App gegenüber Home Assistant mit den Rechten
eines Administrators (so beschreibt es die Doku von Home Assistant); sie ruft
nur die eingestellte Aktion zum Benachrichtigen auf.

Was unter Ingress sonst gilt, steht unter
[Betrieb unter Home-Assistant-Ingress](#betrieb-unter-home-assistant-ingress).

---

## Schritt 1 — API-Token erzeugen

1. Energietracker öffnen → **Verbindungen** → **Home Assistant**
   (Reiter „Verbinden“).
2. Auf **„Token erzeugen"** klicken. Der Token wird **nur einmal** angezeigt —
   sofort kopieren und sicher ablegen (z. B. in den HA-Secrets).
3. Der Token schützt **nur** den Push-Endpoint `/api/ingest`, nicht den Rest
   der App. Solange keiner gesetzt ist, nimmt der Push Werte ohne Token an
   (nur fürs Heimnetz gedacht). **Sobald ein Token existiert, muss HA ihn
   mitsenden** — andernfalls antwortet der Endpoint mit `401`.
4. **Mit eingeschalteter Anmeldung** (Einstellungen → Zugang und Sicherheit → „Anmeldung &
   Zugriff", seit v2.6.0) ist der Token **Pflicht**: Ohne Token lehnt der Push
   dann jeden Wert ab. Die App selbst schützt die Anmeldung — siehe
   [Sicherheit & Netzbetrieb](../betrieb/sicherheit.md).

> Der Token wird serverseitig nur als **Hash** gespeichert (in `data/auth.json`),
> nie im Klartext und nicht in den normalen Einstellungen. Geht er verloren,
> erzeugst du einfach einen neuen (der alte wird damit ungültig).
>
> Seit v2.6.0 zeigt die Karte, wann zuletzt ein Wert mit dem Token ankam (auf
> die Stunde genau) — die erste Frage bei der Fehlersuche.

---

## Schritt 2 — Zähler-Aliase vergeben

HA soll die Zähler nicht über kryptische interne IDs (`m_strom_main`)
ansprechen. Vergib stattdessen pro Zähler einen **Alias**:

- In **Verbindungen → Home Assistant →
  Zähler zuordnen** je Zähler einen Alias eintragen (z. B. `stromzaehler_haus`,
  `gaszaehler_wohnung`) und **speichern**.
- Erlaubt sind 1–64 Zeichen aus Buchstaben, Ziffern, `_`, `.`, `-`.
- Der Alias muss innerhalb einer Verbrauchsart eindeutig sein.

Der Ingest-Endpoint akzeptiert sowohl den Alias als auch die interne ID — der
Alias ist nur die bequemere, lesbare Variante.

---

## Schritt 3 — REST-Command in Home Assistant

In die `configuration.yaml` (URL anpassen — das fertige Snippet mit der
richtigen Adresse steht auch in den Einstellungen zum Kopieren):

```yaml
rest_command:
  energietracker_push:
    url: "http://DEINE-ENERGIETRACKER-IP:8080/api.php/api/ingest"
    method: POST
    headers:
      Authorization: !secret energietracker_auth   # ganzer Wert aus der secrets.yaml, samt „Bearer“
      Content-Type: "application/json"
    # float ohne Ersatzwert: Ist der Sensor nicht verfügbar, scheitert der Push, statt eine 0 zu buchen.
    payload: >
      {
        "utility": "{{ utility }}",
        "meter": "{{ meter }}",
        "value": {{ states(sensor_entity) | float }},
        "date": "{{ now().strftime('%Y-%m-%d') }}",
        "day": "midnight",
        "timestamp": "{{ now().isoformat() }}"
      }
```

> **Pfad-Hinweis:** `…/api.php/api/ingest` funktioniert immer. Im Docker-Image, mit
> nginx nach `docker/nginx.conf` und *(seit v3.13.0)* mit Apache und der
> mitgelieferten `.htaccess` geht auch `…/api/ingest`. Fehlt Apache das Modul
> `mod_rewrite`, geht nur `…/api.php/api/ingest`.

Token in `secrets.yaml` — der **ganze** Header-Wert samt `Bearer`:

```yaml
energietracker_auth: "Bearer et_dein_kopierter_token"
```

> **Warum so?** `!secret` wirkt in Home Assistant nur als vollständiger YAML-Wert.
> In `"Bearer !secret energietracker_token"` (so stand es bis v2.5.2 in dieser
> Anleitung) ist es gewöhnlicher Text — der Energietracker bekommt die Zeichenkette
> wörtlich und antwortet `401`.

> [!WARNING]
> **Hast du die Vorlage vor v2.5.3 übernommen?** Dann steht bei dir
> `| float(0)`. Bitte entfernen (`| float`) und die Bedingung aus Schritt 4
> ergänzen. `float(0)` macht aus einem nicht verfügbaren Sensor einen
> Zählerstand **0**; die nächste echte Ablesung zählt dann als Verbrauch eines
> einzigen Tages und verfälscht Kosten, Saldo und Prognose.

---

## Schritt 4 — Automatisierung (täglicher Push)

```yaml
alias: "Energie: Zählerstände an Energietracker senden"
description: "Sendet um Mitternacht die Zählerstände zur Vertrags- & Kostenpflege"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  # Nur senden, wenn der Sensor einen Wert hat. Nach einem Neustart steht er kurz auf „unavailable“.
  - if:
      - condition: template
        value_template: "{{ has_value('sensor.stromzaehler_total_kwh') }}"
    then:
      - action: rest_command.energietracker_push
        data:
          utility: "strom"
          meter: "stromzaehler_haus"
          sensor_entity: "sensor.stromzaehler_total_kwh"
  - if:
      - condition: template
        value_template: "{{ has_value('sensor.gaszaehler_total_m3') }}"
    then:
      - action: rest_command.energietracker_push
        data:
          utility: "gas"
          meter: "gaszaehler_haus"
          sensor_entity: "sensor.gaszaehler_total_m3"
mode: single
```

> **Um 0:00 mit dem Datum von heute** *(v3.15.0)*: Der Energietracker liest den
> Stand eines Tags als Stand zu **Beginn** des Tags, wie die Abrechnung. Der Push um
> Mitternacht ist genau dieser Stand; mit `"day": "midnight"` wählt der Energietracker
> außerdem den Push, der Mitternacht am nächsten liegt (Fenster 22:00 bis 02:00,
> [API-Referenz](../referenz/api.md#stand-um-mitternacht-day-midnight-v3150)).
> **Bitte umstellen, wenn du die Vorlage vor v3.15.0 übernommen hast:** Uhrzeit von
> 23:55 auf 00:00 und im REST-Command hinter der `date`-Zeile die Zeile
> `"day": "midnight",` einfügen. Mit 23:55 lag der Stand vom Ende eines Tags auf diesem Tag; jeder
> Monat bekam so den Ersten des Folgemonats. Ältere Stände bleiben, wie sie sind; am
> Tag der Umstellung verteilt der Energietracker den Verbrauch über zwei Tage, es geht
> nichts verloren.

> **Die Bedingung gehört dazu.** Ist ein Sensor gerade nicht verfügbar
> (HA-Neustart, Funkaussetzer um Mitternacht), lässt die Automatisierung diesen Zähler
> für heute aus — die übrigen laufen weiter. Ein ausgelassener Tag kostet nichts:
> Der Energietracker verteilt den Verbrauch zwischen zwei Ablesungen ohnehin
> linear. Eine falsche Ablesung dagegen verfälscht alles, bis jemand sie findet.
> Die Einstellungen erzeugen diese Automatisierung fertig aus deinen Aliasen.

> **Idempotent:** Ein erneuter Push am selben Tag (z. B. manueller Test +
> Automatik) erzeugt **kein** Duplikat — der Energietracker aktualisiert den
> bestehenden Tageswert (Upsert pro Zähler & Datum). Mit `"day": "midnight"` zählt
> nur ein Push zwischen 22:00 und 02:00 als Stand eines Tags; ein Test am Nachmittag
> füttert nur die Viertelstunden (`"status": "outside_window"`).

> **Beispielhaushalt geladen?** *(v3.14.0)* Dann nimmt der Energietracker den
> Stand mit `202` und `"status": "held"` an und stellt ihn für dein eigenes Haus
> zurück; im Beispielhaushalt erscheint er nicht. **„Beispielhaushalt verlassen“**
> → **„Zum Stand davor“** trägt die zurückgestellten Stände in dein Haus ein;
> **„Leer anfangen“** lässt sie gehen (die Sicherung, die dabei entsteht, hält
> sie). Mehr in der [API-Referenz](../referenz/api.md#beispielhaushalte-v320).

### Viertelstunden: zusätzlich alle 15 Minuten *(v3.3.0)*

Die Vorlage aus Schritt 3 schickt seit v3.3.0 auch `timestamp` — den
Zeitpunkt des Stands mit Zeitzone (`{{ now().isoformat() }}`). Kommen die
Stände oft genug, verteilt der Energietracker die Differenz zum vorigen Stand
nach Zeitanteil auf die Viertelstunden dazwischen. Damit rechnet
[Flexibilität bewerten](flexibilitaet.md): wann verbraucht wurde und zu welchem
Börsenpreis. Dafür sendet eine zweite Automatisierung alle 15 Minuten; die
tägliche oben bleibt, wie sie ist:

```yaml
alias: "Energie: Strom je Viertelstunde an Energietracker"
description: "Sendet alle 15 Minuten den Zählerstand mit Zeitstempel"
triggers:
  - trigger: time_pattern
    minutes: "/15"
actions:
  - if:
      - condition: template
        value_template: "{{ has_value('sensor.stromzaehler_total_kwh') }}"
    then:
      - action: rest_command.energietracker_push
        data:
          utility: "strom"
          meter: "stromzaehler_haus"
          sensor_entity: "sensor.stromzaehler_total_kwh"
mode: single
```

- **Nur Stromzähler** (und die Speicherzähler unter PV-Erzeugung) gehören
  hinein: Nur sie wertet die Seite Flexibilität aus. Am meisten sagen eigene
  Zähler für Wärmepumpe und Wallbox.
- *(v3.15.0)* Mit `"day": "midnight"` aus Schritt 3 wird nur der Push am nächsten
  an Mitternacht der Stand des Tags (meist der um 00:00); die übrigen füttern nur die
  Viertelstunden (`"status":"kept"` bzw. `"outside_window"`). Ohne die Zeile
  aktualisiert wie bis v3.14 jeder Push den Stand des Tages, der letzte um 23:45
  gewinnt. Die Antwort nennt zusätzlich `intervals`, die Zahl der Viertelstunden,
  die der Stand berührt hat.
- **Nichts verteilt** wird beim ersten Stand mit Zeitstempel, bei einem Stand,
  der nicht neuer oder kleiner ist als der vorige, und nach einer Lücke von
  mehr als sechs Stunden — der Stand gilt dann als neuer Anfang. Der tägliche
  Push allein ergibt deshalb keine Viertelstunden.
- **Ein kleinerer Stand auf demselben Gerät ist ein Verdacht** *(v3.14.0 auch
  am selben Tag)* und zählt gar nicht: Der vorige Stand bleibt der Bezug, der
  nächste richtige Stand verteilt nur seinen eigenen Verbrauch. Neuer Anfang
  ist ein kleinerer Stand nach einem Zählertausch oder Überlauf, und wenn der
  Bezug von einem anderen Tag und älter als sechs Stunden ist
  ([Fallende Werte](#fallende-werte-seit-v260)).
- Fehlt `date`, gilt der Tag des Zeitstempels in der Zeitzone der Installation.
- **Vorlage vor v3.3.0 übernommen?** Dann fehlt die Zeile `"timestamp"`: hinter
  die `date`-Zeile ein Komma setzen und
  `"timestamp": "{{ now().isoformat() }}"` ergänzen. Ohne Zeitstempel läuft alles
  wie bisher, nur ohne Viertelstunden.

---

## Schritt 5 — Werte zurück nach Home Assistant

> **Ohne YAML:** Die [Integration aus dem Marketplace (ehemals HACS)](#integration-aus-dem-marketplace-ehemals-hacs-v3120) legt diese Sensoren selbst an.

Seit v3.1.0 geht es auch in die andere Richtung: Der Energietracker rechnet
Saldo, Prognose und Fälligkeiten, Home Assistant zeigt sie an und reagiert
darauf. Quelle ist `GET /api/summary` — eine Abfrage für alle Sensoren, die
Felder stehen in der
[API-Referenz](../referenz/api.md#get-apisummary-v310).

Die Einstellungen erzeugen den Block fertig aus deinen Zählern (Karte
**„Schritt 5 · Werte zurück nach Home Assistant“**): je Zähler die Prognose der
nächsten zwölf Monate und die Tage seit der letzten Ablesung, bei Zählern mit
Vertrag dazu der Saldo. Für einen Stromzähler sieht das so aus — in die
`configuration.yaml`:

```yaml
rest:
  - resource: "http://DEINE-ENERGIETRACKER-IP:8080/api.php/api/summary"
    scan_interval: 3600   # einmal je Stunde genügt
    headers:
      Authorization: !secret energietracker_read   # nur nötig, wenn die Anmeldung eingeschaltet ist
    sensor:
      - name: "Strom – Saldo"
        unique_id: energietracker_strom_m_strom_1a2b3c4d_balance
        value_template: "{{ value_json.data.meters | selectattr('key', 'eq', 'strom.m_strom_1a2b3c4d') | map(attribute='contract.balance', default=none) | first }}"
        device_class: monetary
        unit_of_measurement: "EUR"
        json_attributes_path: "$.data.meters[?(@.key == 'strom.m_strom_1a2b3c4d')].contract"
        json_attributes:
          - projected_end_balance
          - projected_end_balance_total
          - projected_end_range_total
          - measured_balance
          - measured_until
      - name: "Strom – Prognose 12 Monate"
        unique_id: energietracker_strom_m_strom_1a2b3c4d_forecast_12m
        value_template: "{{ value_json.data.meters | selectattr('key', 'eq', 'strom.m_strom_1a2b3c4d') | map(attribute='forecast_12m.value', default=none) | first }}"
        device_class: energy
        unit_of_measurement: "kWh"
      - name: "Strom – Tage seit Ablesung"
        unique_id: energietracker_strom_m_strom_1a2b3c4d_days_since_reading
        value_template: "{{ value_json.data.meters | selectattr('key', 'eq', 'strom.m_strom_1a2b3c4d') | map(attribute='days_since_reading', default=none) | first }}"
        device_class: duration
        unit_of_measurement: "d"
```

- **`key`** ist `<Verbrauchsart>.<interne Zähler-ID>` (nicht der Alias) — die
  Vorlage aus den Einstellungen setzt ihn richtig ein. `m_strom_1a2b3c4d` steht
  hier nur als Beispiel: Jeder Zähler bekommt beim Anlegen seine eigene
  Kennung, also deine Schlüssel aus der Vorlage nehmen. Die `unique_id` leitet
  sich daraus ab und bleibt stabil, solange der Zähler bleibt.
- **`scan_interval: 3600`**: Die Werte ändern sich höchstens mit einer neuen
  Ablesung; einmal je Stunde genügt. Die Antwort darf fünf Minuten
  zwischengespeichert werden.
- **Saldo** hat das Vorzeichen der API: positiv = Nachzahlung, negativ =
  Guthaben (bei der PV-Einspeisung: positiv = Auszahlung). Die Einheit `EUR`
  steht für die Währung deiner Einstellungen. *(v3.15.0)* Bei der Einspeisung
  mit Abschlagsplan am Vertrag ist der Saldo der offene Betrag (Vergütung minus
  Abschläge des Netzbetreibers), nicht mehr der ganze Anspruch; positiv kommt
  bei der Abrechnung etwas dazu, negativ fordert der Netzbetreiber zurück
  ([PV, Abschnitt 13a](../verstehen/12-pv.md#13a-abschlagsplan-des-netzbetreibers-v3150)).
- *(v3.10.0)* **Erwartet bei Abrechnung als Attribute:** Der Saldo-Sensor trägt
  zwei Attribute aus dem Vertrag seines Zählers. `projected_end_balance` ist
  der erwartete Saldo des laufenden Vertrags zur nächsten Abrechnung, wie
  bisher. `projected_end_balance_total` ist der Betrag, den die Saldo-Karte
  zeigt: Rechnet eine Abrechnung mehrere Verträge ab (Tarifwechsel beim selben
  Versorger), die Summe ihrer erwarteten Salden, sonst derselbe Wert wie
  `projected_end_balance`. Der Zustand des Sensors bleibt der Saldo bis heute;
  bestehende Automationen laufen weiter. In einer Vorlage:
  `{{ state_attr('sensor.strom_saldo', 'projected_end_balance_total') }}`.
  Vorlagen, die du vor v3.10.0 kopiert hast, haben keine Attribute; es genügt,
  die Zeilen `json_attributes_path` und `json_attributes` zu ergänzen.
- *(v3.10.0)* **Welcher Saldo ist welcher:** Der **Zustand** des Sensors ist der
  Saldo **bis heute**, die Tage seit der letzten Ablesung geschätzt (wie die
  Zusatzzeile „Bis heute geschätzt“ der Karte). `measured_balance` ist der
  gemessene Saldo zur letzten Ablesung am Tag `measured_until`, wie „Saldo am …“
  bzw. „Aktueller Saldo“ der Karte (bei mehreren Verträgen einer Abrechnung die
  Summe). Ist die Schätzung unsicher, zeigt die Karte unter „Erwartet bei
  Abrechnung“ nur eine Spanne; dann steht sie in `projected_end_range_total`
  (`[von, bis]`, sonst leer); `projected_end_balance_total` ist dann nur ein
  einzelner Wert der Schätzung, maßgeblich ist die Spanne.
- *(v3.10.0)* **Grenzen der Attribute:** Der Pfad in `json_attributes_path` ist
  *(seit v3.13.0)* in einem laufenden Home Assistant 2026.11 geprüft: Die
  Attribute kommen an und stimmen mit `/api/summary` überein. Ohne laufenden
  Vertrag schreibt Home Assistant bei jeder Abfrage die Warnung „JSON result was
  not a dictionary“ ins Protokoll; der Zustand des Sensors stimmt trotzdem.
- Ein Sensor zeigt „unbekannt“, wenn es den Wert nicht gibt — etwa ohne
  laufenden Vertrag oder bevor die Prognose genug Daten hat.
- *(v3.4.0)* **Erledigtes zählt nicht mit:** `agenda.due`, `agenda.overdue`
  und `agenda.next` lassen abgehakte und von selbst erledigte Hinweise weg;
  `contract.cancel_by` ist leer, wenn ein Folgevertrag lückenlos anschließt
  oder der Vertrag jederzeit kündbar ist (bis v3.3 stand dort dann jeden Tag
  „heute“). Stände aus Home Assistant tragen sich nur dann in den Verlauf ein
  („Home Assistant“), wenn die Ablesung fällig war —
  [Hinweise erledigen](hinweise-erledigen.md).

**Mit eingeschalteter Anmeldung** braucht Home Assistant zum Lesen einen
API-Schlüssel mit Bereich **„Lesen“** (Verbindungen → Schlüssel → „API-Schlüssel
für Skripte“). Der Ingest-Token aus Schritt 1 gilt dafür nicht. In die
`secrets.yaml`, wieder der ganze Header-Wert:

```yaml
energietracker_read: "Bearer etk_…"
```

Ohne Anmeldung lässt du die beiden Zeilen `headers:` und `Authorization: …`
weg — sonst bemängelt Home Assistant das fehlende Secret.

**Dashboard-Karte** (Karte „Entitäten“, im Karten-Editor „Code-Editor“):

```yaml
type: entities
title: Energietracker
entities:
  - entity: sensor.strom_saldo
  - entity: sensor.strom_prognose_12_monate
  - entity: sensor.strom_tage_seit_ablesung
```

Die Entitäts-IDs bildet Home Assistant aus dem Namen; prüfe sie unter
Einstellungen → Geräte & Dienste → Entitäten.

**Automatisierung „Kündigungsfrist in 30 Tagen“.** Dafür ein vierter Sensor,
unter `sensor:` im Block oben angefügt:

```yaml
      - name: "Strom – Tage bis Stichtag"
        unique_id: energietracker_strom_m_strom_1a2b3c4d_days_to_cancel
        value_template: "{{ value_json.data.meters | selectattr('key', 'eq', 'strom.m_strom_1a2b3c4d') | map(attribute='contract.days_to_cancel', default=none) | first }}"
        unit_of_measurement: "d"
```

Und die Automatisierung:

```yaml
alias: "Energietracker: Kündigungsfrist in 30 Tagen"
triggers:
  - trigger: numeric_state
    entity_id: sensor.strom_tage_bis_stichtag
    below: 31
    above: 0
actions:
  - action: persistent_notification.create
    data:
      title: "Strom: Kündigungsfrist"
      message: >-
        Noch {{ states('sensor.strom_tage_bis_stichtag') }} Tage bis zum letzten
        Tag für die Kündigung. Jetzt Angebote vergleichen.
mode: single
```

Sie löst einmal aus, wenn der Wert unter 31 fällt. Wer Fristen lieber im
Kalender sieht: [Kalender abonnieren](kalender.md).

---

## Schritt 6 — Benachrichtigungen an Home Assistant *(v3.9.0)*

Der Energietracker meldet sich selbst bei Home Assistant. Du musst ihn dafür
nicht öffnen und keine eigene Automation je Frist bauen
([#36](https://github.com/Bingerminger/energietracker/issues/36)).

**Was gemeldet wird** (je Zeile an- und abwählbar):

| Ereignis | Wann |
|---|---|
| Termine | sobald ein Termin fällig ist (Wartung, Eichfrist, „Zählerstand melden“), noch einmal, wenn er überfällig wird |
| Fristen und weitere Punkte aus „Zu tun“ | Kündigungsfristen, Vertragsende, Preiserhöhung, fällige Ablesungen, erwartete Abrechnungen, Lieferung planen und jeder weitere Punkt, den die Liste „Zu tun“ zeigt; noch einmal, wenn ein Punkt dringend wird |
| Warnungen | Empfehlungen der Stufe Warnung oder dringend, etwa ein Monat weit über der Erwartung. Was schon als Punkt in „Zu tun“ steht, kommt nicht doppelt |
| Neue Dokumente im Posteingang | gleich nach dem Eingang, egal auf welchem Weg (Browser, Kurzbefehl, E-Mail, überwachter Ordner). Mehrere kurz nacheinander kommen in einer Nachricht |

**Wann:** Termine, Fristen und Warnungen prüft der Energietracker einmal am
Tag ab der eingestellten Uhrzeit (Standard 8 Uhr). Einen eigenen Zeitplan hat
die App nicht: Die Prüfung läuft nach der ersten Anfrage nach dieser Uhrzeit,
wenn die Antwort schon unterwegs ist. Im Docker-Image und in der App für Home
Assistant fragt der Gesundheitscheck alle 30 Sekunden. Auf einem Webserver
ohne Docker genügt der [Sensor „Zu tun“](#sensor-zu-tun-v390), der alle 15
Minuten fragt.

- **Jede Nachricht nur einmal.** Der Energietracker merkt sich, was er
  geschickt hat. Neu ist ein Punkt, der fällig wird, und einer, der dringend
  oder überfällig wird.
- **Höchstens fünf auf einmal.** Sind es mehr (etwa beim ersten Einschalten),
  kommen vier einzeln und der Rest in einer Sammelnachricht.
- **Home Assistant nicht erreichbar?** Dann versucht er es nach einer halben
  Stunde noch einmal, nicht bei jeder Anfrage.
- **Sprache:** die der Installation (Einstellungen → Region und Sprache →
  Vorgabe für alle), nicht die des Geräts.

### Ziel einrichten

Verbindungen → Benachrichtigungen:

| Ziel | Wofür | Was du einträgst |
|---|---|---|
| Über den Supervisor | App in Home Assistant OS | nichts, nur „Benachrichtigungen senden“ einschalten |
| Webhook | Docker, NAS, Webserver; eine eigene Automation entscheidet, was geschieht | Adresse von Home Assistant und eine Webhook-ID |
| Adresse und Token | Docker, NAS, Webserver; der Energietracker ruft direkt eine Aktion auf | Adresse von Home Assistant und einen langlebigen Token (Profil → Sicherheit) |

Beim Supervisor und beim Token ruft der Energietracker eine **Aktion** auf.
`persistent_notification.create` (Standard) zeigt die Nachricht unter
Benachrichtigungen in Home Assistant, eine zweite Nachricht zum selben Punkt
ersetzt die erste. `notify.mobile_app_<Gerät>` schickt sie an die
Companion-App auf dem Handy. Beide nehmen `title` und `message`.

**Fremdtext ohne Link und Bild** *(v3.12.0)*: Namen von Dokumenten und Titel oder
Texte aus deinen Daten (Termine, Zähler, Anbieter) stehen in der Nachricht ohne
Zeilenumbruch, gekürzt und so, dass Home Assistant daraus keinen Link, kein Bild
und kein HTML macht: eckige und spitze Klammern werden runde, eine Adresse
wird nicht anklickbar. Den Namen eines Dokuments bestimmt beim Weg über den Ordner
oder die Weiterleitung der Absender.

- **„Testnachricht senden“** prüft das Ziel, auch bevor du einschaltest.
- **Webhook-ID und Token sind Geheimnisse.** Sie stehen nur auf dem Server,
  nicht in den Einstellungen und nicht in der Sicherung; die Karte zeigt nur
  „gespeichert“. Nach dem Einspielen einer Sicherung auf einem anderen Server
  trägst du sie neu ein.
- **Adresse:** etwa `http://192.168.178.10:8123`, ohne Pfad. Im Heimnetz geht
  `http://`. Eine Adresse außerhalb (ein Fernzugang auf Home Assistant) geht
  nur mit `https://`, sonst lehnt der Energietracker ab.
- *(v3.13.0)* **Leitet Home Assistant um?** Leitet Home Assistant die
  eingetragene Adresse weiter, etwa von `http://192.168.178.10:8123` auf
  `http://192.168.178.10`, folgt der Energietracker dem nicht: Er verbindet sich
  nur mit der Adresse, die du einträgst. „Testnachricht senden“ nennt dann die
  neue Adresse. Trag sie so ein. *(v3.14.0)* **„Neue Adresse übernehmen“** unter
  dem Ergebnis trägt sie für dich ein und startet den Test noch einmal. An die
  neue Adresse geht nichts, bevor du klickst.
- Ändern dürfen das nur Verwalter.

> **Was geprüft ist und was nicht (v3.13.0).** Alle drei Ziele sind gegen ein
> nachgebautes Home Assistant getestet (Anfragen, Geheimnisse, jede Nachricht
> einmal, Wiederholung, Obergrenze, Sprache). **In einem laufenden Home
> Assistant geprüft** sind der Weg über den Supervisor (Home Assistant OS 18.4,
> die Testnachricht kommt unter Benachrichtigungen an) und der Webhook mit der
> Vorlage unten (Home Assistant 2026.11, Titel und Text kommen an).
> *(v3.14.0)* **Ebenso geprüft** ist der Ordner `/share` der App für Home
> Assistant mit der App „Samba share“ (Home Assistant OS 18.4, Supervisor
> 2026.11): Ein PDF, das du über das Netz ablegst, liest die App ein und
> verschiebt es. Das gilt auch, wenn die Schalter `app_drop_net_raw` und
> `app_reduced_capabilities` des Supervisors an sind. Einen Ordner, den du über
> das Netz anlegst, darf die App nicht beschreiben; bis sie dort schreiben darf,
> liest sie nichts daraus ein
> ([Schreibrecht im Ordner](posteingang.md#schreibrecht-im-ordner-v3140)).
> Kommt etwas nicht an, nennt „Testnachricht senden“ den Grund; Rückmeldungen
> aus echten Installationen sind willkommen.

### HTTPS mit eigenem Zertifikat *(v3.10.0)*

Läuft Home Assistant über `https://` mit einem Zertifikat, das du selbst
ausgestellt hast (mit einem eigenen Stammzertifikat; Fachleute sagen „eigene
PKI“), kennt der Energietracker dessen Aussteller nicht. „Testnachricht
senden“ meldet dann, dass er den Aussteller nicht kennt
([#36](https://github.com/Bingerminger/energietracker/issues/36)). Zwei Wege:

**1. Eigenes Stammzertifikat (empfohlen).** Die Prüfung bleibt an, deine
selbst ausgestellten Zertifikate werden anerkannt. Das Stammzertifikat gilt
**zusätzlich** zu den üblichen Stammzertifikaten; öffentliche Ziele
funktionieren weiter.

- **In der App:** Verbindungen → Sicherheit im Heimnetz →
  „Eigenes Stammzertifikat (PEM)“. Den Text der Datei deines
  Root-Zertifikats einfügen, ab `-----BEGIN CERTIFICATE-----` bis
  `-----END CERTIFICATE-----`, und speichern. Nur das Zertifikat, nie den
  privaten Schlüssel (den lehnt die App ab).
- **Als Datei im Container:** die Datei nur lesend einhängen und ihren Pfad in
  `ET_CA_FILE` nennen, etwa
  `-v $PWD/meine-root-ca.pem:/certs/meine-root-ca.pem:ro` und
  `-e ET_CA_FILE=/certs/meine-root-ca.pem`. Beide Wege lassen sich kombinieren.
  Mit Docker Compose *(v3.11.0, GitHub #36)*:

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
  `chmod 644 certs/meine-root-ca.pem`. Häng nur das Zertifikat ein, nie den
  privaten Schlüssel.
- Unter Einstellungen → System (Diagnose) steht, wie viele eigene
  Stammzertifikate gelten und ob die Datei aus `ET_CA_FILE` lesbar ist.

**2. Zertifikat im Heimnetz nicht prüfen (Notlösung).** Derselbe Abschnitt,
Schalter „Zertifikat im Heimnetz nicht prüfen“, standardmäßig aus. Über diese
Verbindung geht dein Home-Assistant-Token; ohne Prüfung kann ihn mitlesen, wer
sich im Netz dazwischenhängt. Der Schalter wirkt nur für Adressen im Heimnetz
(entschieden an der aufgelösten Adresse, etwa `192.168.178.10`), für einen
Fernzugang über das Internet nie.

**Übergangsweg mit 3.9.x.** Bis zum Update hilft ein eigenes Bündel: eine
Datei mit den üblichen Stammzertifikaten und deinem eigenen, nur lesend an die
Stelle `/etc/ssl/certs/ca-certificates.crt` im Container gehängt.

```bash
docker cp energietracker:/etc/ssl/certs/ca-certificates.crt .
cat ca-certificates.crt meine-root-ca.pem > bundle.pem
docker run ... -v $PWD/bundle.pem:/etc/ssl/certs/ca-certificates.crt:ro ...
```

Geprüft mit dem Image 3.9.0: ohne Bündel „unable to get local issuer
certificate“, mit Bündel erreicht der Energietracker den Server mit eigener
CA, auch ohne root und als `:ro`-Einhängung; öffentliche Ziele funktionieren
weiter. Das Bündel **ersetzt** die Liste des Images: nach größeren Updates
neu zusammenstellen. Ab 3.10.0 lieber Weg 1 nehmen und das Bündel wieder
entfernen.

Dieselben Einstellungen gelten für alle Verbindungen ins Heimnetz: die
[Texterkennung](texterkennung.md), das Auslesen im
[Posteingang](posteingang.md) mit einem eigenen Dienst und
[evcc](evcc.md).

**Was die Meldung rät.** Scheitert die Verbindung am Zertifikat, sagt die
App, woran (entschieden am Fehlercode, nicht am Wortlaut):

| Meldung | Was tun |
|---|---|
| Aussteller nicht bekannt | Weg 1: dein Stammzertifikat eintragen |
| Zertifikat passt nicht zu dieser Adresse | Die Adresse so eintragen, wie sie im Zertifikat steht, etwa den Namen statt der IP-Adresse. Ein eigenes Stammzertifikat hilft hier nicht. |
| Abgelaufen oder noch nicht gültig | Zertifikat erneuern, Uhrzeit beider Geräte prüfen |
| Stammzertifikate nicht lesbar | Die Datei aus `ET_CA_FILE` oder ein eingehängtes Bündel prüfen: Pfad, Inhalt, Leserechte für den Benutzer des Containers |

### Webhook

1. In Home Assistant eine neue Automation anlegen, „In YAML bearbeiten“
   wählen und die Vorlage aus der Karte einfügen. „Neue ID erzeugen“ setzt
   dort eine zufällige Webhook-ID ein. Die Vorlage sieht so aus:

```yaml
alias: "Energietracker: Benachrichtigung weitergeben"
triggers:
  - trigger: webhook
    webhook_id: "energietracker_deine_eigene_id"   # eigene, nicht erratbare ID
    allowed_methods:
      - POST
    local_only: true
actions:
  - action: notify.notify   # oder notify.mobile_app_… fürs Handy
    data:
      title: "{{ trigger.json.title }}"
      message: "{{ trigger.json.message }}"
mode: queued
```

2. Dieselbe Webhook-ID in der Karte eintragen, dazu die Adresse von Home
   Assistant, speichern und „Testnachricht senden“.

- `local_only: true` nimmt nur Anfragen aus dem eigenen Netz an.
- `mode: queued`: Kommen mehrere Nachrichten kurz nacheinander, gehen alle
  durch. Im Modus `single` liefe nur die erste.
- Die Webhook-ID wirkt wie ein Passwort: Wer sie kennt, kann die Automation
  auslösen. Nimm eine eigene, nicht erratbare.
- Eine Antwort 200 heißt nur, dass Home Assistant die Anfrage angenommen hat.
  Ob die Automation lief, zeigt ihre Ablaufverfolgung.

Was der Webhook bekommt (JSON; in der Automation unter `trigger.json`):

| Feld | Inhalt |
|---|---|
| `title`, `message` | fertiger Text in der Sprache der Installation |
| `event` | `reminder`, `deadline`, `warning`, `document`, `more` (Sammelnachricht) oder `test` |
| `kind` | Art des Punkts aus „Zu tun“ (`cancel_by`, `reading_due` …), bei Warnungen die Kategorie (`anomalie`, `trend` …) |
| `key` | eindeutiger Schlüssel der Nachricht |
| `date`, `severity` | Fälligkeit und Stufe (`overdue`, `urgent`, `due`, `info`) |
| `items` | bei Sammelnachricht und Dokumenten die einzelnen Punkte |
| `href` | *(v3.12.0)* nur bei einem Hinweis „Deine Rechte als Kunde“: Sprungmarke in der App, etwa `#/todo?art=rec&rec=rights-…`. Häng sie an die Adresse deiner App. Einen fertigen Link kann die Nachricht nicht tragen, weil die App ihre eigene Adresse nicht kennt; der Text nennt deshalb die Seite |
| `language`, `instance_id`, `sent_at`, `source` | Sprache, Kennung der Installation, Zeitpunkt; `source` ist immer `energietracker` |

---

## Sensor „Zu tun“ *(v3.9.0)*

> **Ohne YAML:** Die [Integration aus dem Marketplace](#integration-aus-dem-marketplace-ehemals-hacs-v3120) legt diese Sensoren selbst an.

`GET /api/todo` liefert die Liste „Zu tun“: wie viele Punkte fällig sind, wie
viele davon überfällig oder dringend, und den nächsten. Jeder fällige Punkt
zählt, auch eine Art, die neu dazukommt. Drei fällige Ablesungen sind drei
Punkte (die Übersicht fasst sie in einer Zeile zusammen). Seit v3.10.0 zeigt
der Sensor auch das Kommende: wie viele Termine bald fällig werden und den
nächsten Termin mit Datum, auch wenn er noch nicht fällig ist
([#36](https://github.com/Bingerminger/energietracker/issues/36)). Die Felder
stehen in der [API-Referenz](../referenz/api.md#get-apitodo-v390).

Die Vorlage steht in den Einstellungen unter Integrationen (Karte
„Home-Assistant-Anbindung einrichten“, Abschnitt Sensor „Zu tun“). In die
`configuration.yaml`:

```yaml
rest:
  - resource: "http://DEINE-ENERGIETRACKER-IP:8080/api.php/api/todo"
    scan_interval: 900   # alle 15 Minuten
    headers:
      Authorization: !secret energietracker_read   # nur nötig, wenn die Anmeldung eingeschaltet ist
    sensor:
      - name: "Energietracker Zu tun"
        unique_id: energietracker_todo_count
        value_template: "{{ value_json.data.count }}"
        json_attributes_path: "$.data"
        json_attributes:
          - overdue
          - soon
          - next_upcoming
          - items
      - name: "Energietracker nächster Punkt"
        unique_id: energietracker_todo_next
        value_template: "{{ value_json.data.next.title if value_json.data.next else '-' }}"
      - name: "Energietracker nächster Punkt fällig"
        unique_id: energietracker_todo_next_date
        value_template: "{{ value_json.data.next.date if value_json.data.next else none }}"
        device_class: date
      - name: "Energietracker nächster Termin"
        unique_id: energietracker_todo_upcoming
        value_template: "{{ value_json.data.next_upcoming.title if value_json.data.next_upcoming else '-' }}"
      - name: "Energietracker nächster Termin am"
        unique_id: energietracker_todo_upcoming_date
        value_template: "{{ value_json.data.next_upcoming.date if value_json.data.next_upcoming else none }}"
        device_class: date
```

- **Zu tun:** die Anzahl der fälligen Punkte, dazu die Attribute `overdue`,
  `soon` (wie viele Termine in den nächsten Tagen fällig werden, *v3.10.0*),
  `next_upcoming` (der nächste Termin, *v3.10.0*) und `items` (je Punkt
  `title`, `date`, `kind`, `severity`). Der Zustand bleibt die Zahl der
  fälligen Punkte, Automationen auf „größer 0“ stimmen weiter.
- **nächster Punkt:** der Titel des ersten Punkts (überfällig zuerst, dann
  dringend, dann nach Datum); „-“, wenn nichts zu tun ist.
- **nächster Punkt fällig:** sein Datum; „unbekannt“, wenn nichts zu tun ist.
- **nächster Termin** *(v3.10.0)*: der Titel des nächsten Termins, der noch
  nicht fällig ist (etwa „Heizung Wartung“ in zwei Tagen), auch wenn er weiter
  weg liegt; „-“, wenn keiner im Kalender steht.
- **nächster Termin am** *(v3.10.0)*: sein Datum.
- `soon` zählt mit demselben Vorlauf wie „bald fällig“ in der App
  (Einstellung `reminder_warn_days_before`, Standard 14 Tage).
- Mit eingeschalteter Anmeldung braucht der Sensor den Lese-Schlüssel aus
  Schritt 5 (`energietracker_read`). Ohne Anmeldung die Zeilen `headers:` und
  `Authorization: …` weglassen.

---

## Versorgerpost per E-Mail

Kommt die Post als Anhang einer E-Mail, reicht Home Assistant sie über die
**IMAP-Integration** an den Posteingang weiter. Die Integration meldet jede
neue Mail als Ereignis `imap_content`, die Aktion `imap.fetch_part` holt den
Anhang (`part_data`, dazu `filename` und `content_transfer_encoding`), und ein
`rest_command` legt ihn mit einem Schlüssel „nur Posteingang“ unter
`/api.php/api/inbox` ab, als JSON `{"name": …, "pdf_base64": …}`. Die Vorlage
Schritt für Schritt steht unter
[Posteingang → Per E-Mail über Home Assistant](posteingang.md#per-e-mail-über-home-assistant).
In der App für Home Assistant ist die Adresse `http://<Hostname der App>/api.php/api/inbox`.
Ist die Benachrichtigung „Neue Dokumente“ eingeschaltet, meldet der
Energietracker das Dokument danach zurück.

> **Ungeprüft in einem laufenden Home Assistant.** Die Vorlage folgt der Doku
> der IMAP-Integration und der Aktion `imap.fetch_part` (nachgesehen am
> 26.10.2026). Geprüft ist die Seite des Energietrackers: Er nimmt den Anhang
> als Base64 mit Zeilenumbrüchen an, so wie die Aktion ihn liefert. Die Felder
> der einzelnen Teile im Ereignis (`content_type`, `filename`) beschreibt die
> Doku von Home Assistant nicht im Einzelnen. Rückmeldungen aus echten
> Installationen sind willkommen.

---

<a id="hacs-integration-v3120"></a>

## Integration aus dem Marketplace (ehemals HACS) *(v3.12.0)*

Die Integration **Energietracker for Home Assistant** legt die Sensoren selbst an, ohne YAML. Sie liest
dieselben Endpunkte wie die Vorlagen oben (`/api/summary` und `/api/todo`) und braucht den Energietracker 3.9.0
oder neuer (die Attribute zu erwartetem und gemessenem Saldo, „bald fällig“ und dem nächsten Termin ab 3.10.0)
sowie Home Assistant 2026.3 oder neuer.

**Installieren:** Die Integration steht in der Standardliste des Marketplace. In Home Assistant den
**Marketplace** öffnen, **nach „Energietracker“ suchen**, herunterladen und Home Assistant neu starten.

Mit Home Assistant 2026.3 bis 2026.10 heißt der Weg noch HACS, ebenfalls über die Suche nach „Energietracker“.

Danach **Einstellungen → Geräte & Dienste → Integration hinzufügen →
Energietracker**: die Adresse, unter der du den Energietracker öffnest, und nur bei eingeschalteter Anmeldung
einen Schlüssel (Bereich „Lesen“, wie in Schritt 5; *(v3.15.0)* „Lesen und abhaken“, wenn du Punkte aus „Zu tun“ in
Home Assistant abhaken willst). Bei der App in Home Assistant steht die Adresse unter Verbindungen → Home Assistant.

**Was du bekommst:**

- Gerät „Energietracker“: **Zu tun** (Attribute `overdue`, `soon`, `next_upcoming`, `items`), **Nächster Punkt**,
  **Nächster Punkt fällig**, **Nächster Termin**, **Nächster Termin am**.
- Je Zähler ein Gerät: **Saldo** (bei laufendem Vertrag, mit den Attributen `projected_end_balance_total`,
  `projected_end_range_total`, `projected_end_balance`, `measured_balance`, `measured_until` wie oben),
  **Verbrauch seit Jahresbeginn**, **Prognose 12 Monate** (nicht bei Heizöl und Pellets), **Tage seit Ablesung**;
  ab Integration 1.1.0 mit Energietracker 3.13.0 bei Heizöl und Pellets **Bestand** (L bzw. kg, Attribute
  `capacity`, `estimated_from`) und **Füllstand** (%), bei der Einspeisung mit laufendem Vertrag **Bereits
  ausgezahlt**, **Noch offen** und **Offen bei Abrechnung**.
- Eine Zählergruppe mit Gruppenvertrag bekommt ein eigenes Gerät mit **Saldo**; so zählt eine Summe über alle
  Saldo-Sensoren jeden Vertrag einmal. Ab Integration 1.1.0 mit Energietracker 3.13.0 dazu **Prognose 12 Monate**
  (HT plus NT) und **Prognose Kosten 12 Monate** (nach dem Gruppenvertrag, mit Grundpreis).

Die Integration fragt alle 15 Minuten. Ein neuer Zähler erscheint nach dem Neuladen der Integration. Wird die
Anmeldung eingeschaltet oder der Schlüssel widerrufen, fragt Home Assistant nach einem neuen Schlüssel; ist der
Energietracker älter als 3.9.0, steht unter Einstellungen → Reparaturen ein Hinweis. Mehr im
[README der Integration](https://github.com/Bingerminger/energietracker-integration#deutsch).

**Fertiges Dashboard** *(v3.14.0)*: Die [Dashboard-Vorlage](https://github.com/Bingerminger/energietracker-integration/blob/main/examples/dashboard.yaml)
der Integration zeigt oben „Zu tun“ und den nächsten Termin, darunter je Verbrauchsart Saldo, Verbrauch seit
Jahresbeginn, Prognose und Tage seit der Ablesung, nur mit eingebauten Karten. Wie du die Platzhalter durch deine
Sensoren ersetzt, steht im Kopf der Datei.

Die Vorlagen aus Schritt 5 und der Sensor „Zu tun“ bleiben gültig, etwa für Werte, die die Integration nicht
anlegt (Tage bis zum Stichtag, PV-Kennzahlen).

### Kosten im Energie-Dashboard *(v3.15.0, Integration 1.3.0)*

Das Energie-Dashboard von Home Assistant rechnet Kosten selbst: die Menge aus deinem Energiesensor mal den Preis, der
im Moment der Änderung gilt. **Die Preise kommen aus deinen Verträgen im Energietracker**, du pflegst sie nicht
doppelt. Mit dem Energietracker 3.15.0 bekommt jeder Zähler mit Vertrag in der Integration 1.3.0 dazu:

<!-- doc-claim: dashboard-prices -->
- **Arbeitspreis** in `EUR/kWh` (Strom, Gas, Fernwärme) bzw. `EUR/m³` (Wasser: Trinkwasser plus Abwasser). An einem
  Zählwerk mit Gruppenvertrag (HT/NT) der Preis dieses Zählwerks. Bei der Einspeisung heißt er **Einspeisevergütung**.
- **Arbeitspreis je m³** nur bei Gas: Arbeitspreis mal Gasfaktor (Zustandszahl × Brennwert) des Tags.
- **Grundpreis je Tag** in `EUR/day`: der Grundpreis des Monats geteilt durch seine Tage, wie der Energietracker
  tagesgenau rechnet, mit Leistungs- und Messpreis und abzüglich der Reduzierung nach § 14a Modul 1. Bei einem
  Gruppenvertrag einmal am Gerät der Gruppe. Mit § 14a Modul 1 kann der **Grundpreis je Tag negativ** sein (die
  Reduzierung ist größer als der Grundpreis); der Sensor zeigt ihn so.
- Die Preise **wechseln genau um Mitternacht**, auch mitten im Monat; der Grundpreis einige Sekunden davor, weil Home
  Assistant ihn zu Beginn des Tags bucht.
<!-- /doc-claim -->

**So richtest du es ein:** Einstellungen → Dashboards → **Energie**. An der Quelle (Strom aus dem Netz, Gas, Wasser)
**„Entität mit aktuellem Preis verwenden“** wählen und den Preis-Sensor des Zählers.

- **Gas:** Home Assistant verlangt seit 2026.11, dass die Einheit des Preises zum Gaszähler passt. Zählt dein
  Gaszähler in m³, nimm **Arbeitspreis je m³**; zählt er in kWh, den **Arbeitspreis**. Sonst rechnet Home Assistant
  keine Kosten und meldet die Einheit.
- **Einspeisung:** bei der Rückgabe ins Netz die **Einspeisevergütung**.
- **HT und NT:** je Zählwerk ein Netzbezug mit dem Preis seines Zählwerks.
- <!-- doc-claim: garden-price -->
  **Gartenwasser** *(v3.15.0)*: Der Arbeitspreis des Hauptzählers enthält das Abwasser.
  Ein **Gartenzähler**, den der Vertrag des Hauptzählers vom Abwasser abzieht, bekommt als Arbeitspreis **nur den
  Trinkwasserpreis** aus diesem Vertrag, ohne Abwasser und ohne Grundpreis. Trägst du ihn als eigene Wasserquelle ein,
  nimm für das Haus einen Sensor **„Hauptzähler minus Garten“** (eine Vorlage in Home Assistant) mit dem Arbeitspreis
  des Hauptzählers; sonst zählt Home Assistant das Gartenwasser doppelt. Die Teile stehen als Attribute
  `drinking_water_price` und `wastewater_price` am Preis des Hauptzählers.<!-- /doc-claim -->
- **Grundpreis:** in die festen Kosten des Energie-Dashboards,
  **ab der Home-Assistant-Version mit Grundpreis-Funktion** (erwartet mit 2027.1). Ältere Versionen zeigen den Sensor, rechnen ihn aber nicht.

**Grenzen:**

- Home Assistant rechnet **ab der Einrichtung** und ändert frühere Kosten nie. Trägst du eine Preiserhöhung zum 01.01.
  erst am 15.01. ein, bleiben die Tage dazwischen in Home Assistant beim alten Preis; im Energietracker nicht.
- **Preise innerhalb eines Tags** (zeitvariables Netzentgelt nach § 14a Modul 3) sind nicht dabei, ebenso keine
  Gutschriften der Direktvermarktung und kein Preis je Ablesung.
- Energietracker und Home Assistant brauchen **dieselbe Zeitzone** (sonst wechselt der Preis zur falschen Stunde) und
  **dieselbe Währung**: Home Assistant prüft die Währung eines Preises nicht. Weicht sie ab, bleiben die Preise nicht
  verfügbar, und unter Einstellungen → Reparaturen steht ein Hinweis.
- Fehlt an einem Tag der Arbeitspreis, ist der Sensor unbekannt; Home Assistant rechnet die Menge dann mit dem
  nächsten bekannten Preis.

Die Werte stehen auch in `/api/summary` unter `price` ([API-Referenz](../referenz/api.md#preise-für-das-energie-dashboard-v3150)).

### Kalender und Aufgabenlisten *(v3.15.0, Integration 1.3.0)*

<!-- doc-claim: ha-calendar-todo -->
Mit dem Energietracker 3.15.0 legt die Integration am Gerät „Energietracker“ dazu an:

- **Kalender „Fristen und Termine“:** Termine, Kündigungsstichtage, Vertragsenden, Preisgarantien und weitere Fristen
  mit eigenem Datum, 365 Tage voraus, dazu Überfälliges. Dieselben Einträge wie das [Kalender-Abo](kalender.md), aber
  ohne die Hinweise, die immer auf „heute“ stehen; die stehen in der Aufgabenliste. Erledigtes bleibt mit „✓“ stehen.
- **Kalender „Abschläge“:** jeder Abschlag deiner Verträge für Gas, Strom, Wasser und Fernwärme, mit Betrag. Rechnet
  der Energietracker die Abschläge **tagesanteilig** (Standard), kennt er keinen Tag der Abbuchung. Dann steht der
  Abschlag am **Fälligkeitstag** aus Haushalt → Verbrauchsarten → Abschläge zählen (Vorgabe der 1.) und ist als
  „angenommen“ gekennzeichnet. An der Rechnung des Energietrackers ändert das nichts.
- **Aufgabenliste „Zu tun“:** die fälligen Punkte, die du auch in der App abhakst.
  **Abhaken in Home Assistant hakt im Energietracker ab**, mit Eintrag im Verlauf (ohne Anmeldung als „Home Assistant“,
  mit Anmeldung unter dem Namen des Schlüssels). Die Beschreibung am Punkt sagt, was
  der Haken heißt: meist „erledigt“,
  bei manchen Punkten eine Entscheidung, etwa „Du liest am Preiswechsel nicht ab“. Den Kündigungsstichtag hakt Home
  Assistant nur als erledigt ab; ob du gekündigt hast, trägst du in der App ein. **Rückgängig** geht in der App unter
  Zu tun → Verlauf.
- **Aufgabenliste „Hinweise“:** fällige Punkte, die sich aus den Daten erledigen, etwa eine fällige Ablesung. Ohne
  Kästchen; sie verschwinden, sobald du abliest oder die Rechnung erfasst.

**Schlüssel:** Ist im Energietracker die Anmeldung eingeschaltet, braucht das Abhaken einen Schlüssel mit Bereich
**„Lesen und abhaken“** (Verbindungen → Schlüssel → API-Schlüssel für Skripte). Er liest wie „Lesen“ und darf sonst
nichts ändern. Mit einem Schlüssel „Lesen“ bleibt der Punkt offen, und unter Einstellungen → Reparaturen steht, wie du
den Schlüssel tauschst: Einstellungen → Geräte & Dienste → Energietracker → ⋮ → **Neu konfigurieren**.
<!-- /doc-claim -->

Die Daten kommen aus `GET /api/calendar` und `GET /api/todo`, das Abhaken geht an `POST /api/todo/done`
([API-Referenz](../referenz/api.md#get-apicalendar-v3150)).

### Diagnose und Reparaturen *(Integration 1.3.0)*

<!-- doc-claim: ha-diagnostics -->
**Diagnose herunterladen** (Einstellungen → Geräte & Dienste → Energietracker → ⋮) liefert eine Datei für die
Fehlersuche: die Versionen von Home Assistant, Integration und Energietracker, den letzten Abruf und Fehler, die
Entitäten und den Aufbau der Antworten des Energietrackers. **Ohne Schlüssel und ohne deine Daten:** Der Schlüssel steht
nur als „gesetzt“ darin, die Adresse nur als Art (etwa lokal oder Domain). Texte, Kennungen, Tage und Beträge stehen nur
als Platzhalter wie `<text>` oder `<number>`. Zu sehen bleiben Zählungen, Einheiten, Währung, Arten und Versionsnummern.
So kannst du die Datei an ein Issue hängen.

**Reparaturen** (Einstellungen → Reparaturen):

- **Schlüssel ungültig** (Anmeldung eingeschaltet, Schlüssel widerrufen): Home Assistant meldet selbst, dass die
  Anmeldung abgelaufen ist, und fragt nach einem neuen Schlüssel.
- **Energietracker zu alt:** unter 3.9.0 für die ganze Integration; unter 3.15.0 für Kalender und Aufgabenlisten, die
  Sensoren laufen weiter.
- **Schlüssel darf nur lesen:** beim Abhaken mit einem Schlüssel „Lesen“, mit der Anleitung zum Tausch.
- **Andere Währung:** siehe [Kosten im Energie-Dashboard](#kosten-im-energie-dashboard-v3150-integration-130).
<!-- /doc-claim -->

---

## Wichtig: Einheiten müssen passen

Der Energietracker rechnet mit den Einheiten der jeweiligen Verbrauchsart. Der
HA-Sensor muss **denselben kumulativen Zählerstand** in dieser Einheit liefern:

| Verbrauchsart | `utility` | Erwartete Einheit |
|---------------|-----------|-------------------|
| Strom         | `strom`     | kWh |
| Gas           | `gas`       | m³  |
| Wasser        | `wasser`    | m³  |
| Fernwärme     | `fernwaerme`| kWh |
| PV-Einspeisung | `pv_einspeisung` | kWh |
| PV-Erzeugung  | `pv_erzeugung` | kWh |
| Heizwärme *(v3.1.0)* | `waerme` | kWh |

> **Nicht unterstützt:** Heizöl und Pellets (`heizoel`/`pellets`) — die arbeiten
> mit **Lieferungen** statt Zählerständen. Ein Ingest darauf wird mit `400`
> abgelehnt. Ebenso ein Zähler mit der Erfassung „Verbrauch je Zeitraum“
> (`errors.ingest.periodMeter`, seit v3.1.0).

Wichtig ist der **absolute Zählerstand** (der Wert auf dem Zähler), nicht der
Tagesverbrauch — der Energietracker bildet Differenzen selbst und rechnet
Zählertausch verlustfrei heraus.

**Datenmenge:** Ein Push je Tag und Zähler genügt. Weitere am selben Tag
überschreiben den Stand dieses Tages (`"status":"updated"`) — die Datei wächst
um einen Eintrag je Tag, rund 90 KB im Jahr je Zähler. Daran ändert auch ein
Push alle 15 Minuten nichts; er legt zusätzlich je Zähler und Jahr eine
Viertelstundenreihe von bis zu rund 250 KB an
([Flexibilität bewerten](flexibilitaet.md#8-viertelstundenreihen-verwalten)).

> **Datenqualität:** Nur echte, absolute Zählerstände senden — nie einen
> Ersatzwert. Wird ein Zähler getauscht, gehört das in den Energietracker
> (Zähleransicht → **Zählertausch**), nicht in den Push: Der neue Zähler beginnt wieder bei
> einem kleinen Wert, und ohne Tausch-Eintrag sähe das wie ein Rückwärtslauf aus.

---

## Use-Case A — Eigenheim mit PV und Fernwärme

**Situation:** Einfamilienhaus, Smart Meter für Strombezug, Wärmemengenzähler
für Fernwärme, PV-Anlage mit Einspeisezähler. HA hat all diese Sensoren bereits.

**Aliase im Energietracker:**

| Zähler | Verbrauchsart | Alias |
|--------|---------------|-------|
| Hausanschluss Strom | `strom` | `strom_haus` |
| Fernwärme | `fernwaerme` | `fernwaerme_haus` |
| PV-Einspeisung | `pv_einspeisung` | `pv_einspeisung_haus` |

**HA-Automatisierung:**

```yaml
alias: "Energie: Eigenheim → Energietracker"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  - if: [{ condition: template, value_template: "{{ has_value('sensor.netz_bezug_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "strom",          meter: "strom_haus",          sensor_entity: "sensor.netz_bezug_total_kwh" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.waermemenge_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "fernwaerme",     meter: "fernwaerme_haus",     sensor_entity: "sensor.waermemenge_total_kwh" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.einspeisung_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "pv_einspeisung", meter: "pv_einspeisung_haus", sensor_entity: "sensor.einspeisung_total_kwh" }
mode: single
```

Im Energietracker siehst du dann Bezugskosten, Fernwärme-Abrechnung und die
PV-Einspeisevergütung — ohne je einen Wert manuell einzutippen.

---

## Use-Case B — Mietwohnung (Strom, Gas, Wasser)

**Situation:** Mietwohnung mit Strom-, Gas- und (ablesbarem) Wasserzähler. HA
liest Strom/Gas über Smart-Meter-Lesekopf, Wasser z. B. über einen
Impuls-Sensor.

**Aliase im Energietracker:**

| Zähler | Verbrauchsart | Alias |
|--------|---------------|-------|
| Stromzähler Wohnung | `strom` | `strom_wohnung` |
| Gaszähler Wohnung | `gas` | `gas_wohnung` |
| Wasserzähler | `wasser` | `wasser_wohnung` |

**HA-Automatisierung:**

```yaml
alias: "Energie: Wohnung → Energietracker"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  - if: [{ condition: template, value_template: "{{ has_value('sensor.strom_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "strom",  meter: "strom_wohnung",  sensor_entity: "sensor.strom_total_kwh" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.gas_total_m3') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "gas",    meter: "gas_wohnung",    sensor_entity: "sensor.gas_total_m3" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.wasser_total_m3') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "wasser", meter: "wasser_wohnung", sensor_entity: "sensor.wasser_total_m3" }
mode: single
```

Der Energietracker übernimmt Abschlagskontrolle, Nachzahlungsprognose und (bei
Wasser) den Spar-Index — ideal, um die jährliche Nebenkostenabrechnung
vorzubereiten.

---

## Use-Case C — Wärmepumpe mit Wärmemengenzähler

**Situation:** Eigenheim mit Wärmepumpe. HA liest den Stromzähler der
Wärmepumpe und ihren Wärmemengenzähler (über die Integration des Herstellers
oder einen M-Bus-Adapter). Seit v3.1.0 rechnet der Energietracker daraus die
Jahresarbeitszahl ([Heizwärme §7](../verstehen/15-waerme.md#7-jahresarbeitszahl-der-wärmepumpe-v310)).

**Im Energietracker:**

| Zähler | Verbrauchsart, Rolle | Alias |
|--------|---------------|-------|
| Wärmepumpe Strom | `strom`, Rolle „Wärmepumpe (Heizstrom)“, Subzähler des Hausanschlusses | `strom_waermepumpe` |
| Wärmemenge Wärmepumpe | `waerme`, Rolle „Wärmemenge der Wärmepumpe“, unter „Stromzähler der Wärmepumpe“ mit `strom_waermepumpe` verknüpft | `waerme_wp` |

Die Verbrauchsart **Heizwärme** muss eingeschaltet sein (Haushalt →
Verbrauchsarten). Beide Sensoren liefern kumulative Zählerstände
in kWh.

**HA-Automatisierung:**

```yaml
alias: "Energie: Wärmepumpe → Energietracker"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  - if: [{ condition: template, value_template: "{{ has_value('sensor.waermepumpe_strom_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "strom",  meter: "strom_waermepumpe", sensor_entity: "sensor.waermepumpe_strom_total_kwh" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.waermepumpe_waerme_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "waerme", meter: "waerme_wp",         sensor_entity: "sensor.waermepumpe_waerme_total_kwh" }
mode: single
```

Beide Stände kommen in derselben Minute an; die Karte „Wärmepumpe {Jahr}“ zählt
nur Monate, in denen beide Zähler Werte haben.

---

## Balkonkraftwerk mit Messsteckdose *(v3.15.0)*

**Situation:** Ein Balkonkraftwerk steckt an einer Messsteckdose, die Home
Assistant ausliest. Ihr Energiesensor (kWh, steigt) ist der Zählerstand der
**PV-Erzeugung**. Einen Einspeisezähler gibt es nicht.

**Im Energietracker:** ein Zähler unter **PV-Erzeugung** mit dem Haken
**„Balkonkraftwerk“**, Alias etwa `pv_balkon`. Dazu unter Haushalt →
Verbrauchsarten → Photovoltaik **„Eigenverbrauch angenommen“** und im
Zählerdialog **„Anschaffungspreis (brutto)“** mit „In Betrieb seit“. Dann zeigen
Übersicht und Ansicht PV-Erzeugung Ersparnis und Amortisation
([PV §8](../verstehen/12-pv.md#ersparnis-und-amortisation-vorn-v3150)).

**Schicken** wie in [Schritt 4](#schritt-4--automatisierung-täglicher-push), mit
`utility: "pv_erzeugung"`, `meter: "pv_balkon"` und als `sensor_entity` dem
Sensor aus dem nächsten Absatz.

### Rücksetzer: einen Helfer dazwischen

Manche Messsteckdosen setzen ihren Energiezähler nach einem Stromausfall oder
einem Neustart auf 0. Der Energietracker nimmt dann jeden kleineren Stand an,
markiert ihn aber als **Verdacht** und lässt ihn aus der Rechnung, bis du ihn
klärst ([Fallende Werte](#fallende-werte-seit-v260)). Damit es nicht so weit
kommt, schick nicht den Sensor der Steckdose, sondern einen Helfer, der nur
steigt:

1. In Home Assistant unter Einstellungen → Geräte & Dienste → Helfer →
   „Helfer erstellen“ den Helfer **Verbrauchszähler** anlegen (englisch
   *Utility Meter*).
2. Als Eingangssensor den Energiesensor der Steckdose wählen. Beim Zyklus
   *No cycle* wählen (kein Zyklus): Der Helfer soll nie von sich aus auf 0
   gehen.
3. *Net consumption* ausgeschaltet lassen (Vorgabe): Dann zählt ein Rückgang
   der Quelle nicht, der Helfer steigt nur und zählt nach dem Rücksetzer weiter.
   *Periodically resetting* eingeschaltet lassen (Vorgabe): Die Option ist für
   Quellen gedacht, die beim Neustart auf 0 gehen.
4. Den Sensor des Helfers in der Automatisierung schicken.

Die Namen stehen hier wie in der englischen Oberfläche; in der deutschen können
sie anders lauten. So beschreiben es die Doku von Home Assistant zum Helfer
*Utility Meter* und sein Quelltext (Stand Dezember 2026). Was die Steckdose zwischen dem letzten
Wert und dem Neustart gezählt hat, kennt auch der Helfer nicht.

**Kam der Rücksetzer doch an** (etwa vor dem Helfer): Die Ansicht der
PV-Erzeugung nennt die Stände ab dem Neustart, sie tragen „PRÜFEN“.

1. Am Zähler **„Zählertausch“** am Tag des ersten kleinen Stands erfassen:
   alter Endstand = letzter Stand davor, neuer Anfangsstand = 0.
2. Danach die markierten Stände bestätigen („Stand bestätigen“). Der Tausch
   allein hebt die Markierung nicht auf.

Dann rechnet die App mit allen Ständen; es fehlt nur, was die Steckdose vor dem
Neustart nicht mehr geschickt hat. Ein Test spielt das mit einer erfundenen
Steckdose durch. Rücksetzer erkennt die App in 3.15 nicht selbst.

### Speicher und alter Zähler

- **Speicher am Balkonkraftwerk:** Die Steckdose misst, was hinter dem Speicher
  in die Wohnung geht. Das ist die richtige Größe für den Eigenverbrauch;
  eigene Zähler für Laden und Entladen brauchst du nicht. Der Anteil ist mit
  Speicher meist höher.
- **Zähler ohne Rücklaufsperre:** Läuft er rückwärts, trag bei „Eigenverbrauch
  angenommen“ 100 % ein ([PV §8](../verstehen/12-pv.md#zähler-ohne-rücklaufsperre)).

---

## Nachliefern nach einem Ausfall

War Home Assistant ein paar Tage aus oder hat der Lesekopf nichts geliefert,
fehlen diese Tage. Das kostet nichts: Der Energietracker verteilt den Verbrauch
zwischen zwei Ablesungen linear. Wer die Stände trotzdem hat — aus der
HA-Statistik, einer InfluxDB oder dem Log des Lesekopfs —, schickt sie seit
v3.1.0 in **einem** Stapel nach: eine Liste von bis zu 500 Einträgen, jeder wie
ein einzelner Push.

```bash
curl -X POST "http://DEINE-IP:8080/api.php/api/ingest" \
  -H "Authorization: Bearer DEIN_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"readings":[
        {"utility":"strom","meter":"strom_haus","value":12301.4,"date":"2026-10-03"},
        {"utility":"strom","meter":"strom_haus","value":12312.9,"date":"2026-10-04"},
        {"utility":"strom","meter":"strom_haus","value":12324.0,"date":"2026-10-05"}
      ]}'
```

Die Antwort ist `200`, auch wenn einzelne Einträge scheitern. **Prüfe
`failed`**: Die Antwort nennt je Eintrag `status` (`created`, `updated` oder
`error`) und bei Fehlern den `code`, dazu die Summen `created`, `updated` und
`failed`. Mit `jq`:

```bash
… | jq '.data.failed, [.data.results[] | select(.status == "error") | {index, code}]'
```

Mit Node-RED baut ein Funktionsknoten den Stapel, etwa aus einer Abfrage der
letzten Tage, und ein `http request`-Knoten schickt ihn ab:

```js
// msg.payload: [{ day: '2026-10-03', kwh: 12301.4 }, …] aus der vorigen Abfrage
const readings = msg.payload
  .filter(r => Number.isFinite(Number(r.kwh)))          // nie 0 oder leer senden
  .map(r => ({ utility: 'strom', meter: 'strom_haus', value: Number(r.kwh), date: r.day }));
if (readings.length === 0) return null;
msg.payload = { readings };
msg.headers = { Authorization: 'Bearer ' + env.get('ET_TOKEN') };
return msg;
```

Mit `timestamp` je Eintrag entstehen auch beim Nachliefern Viertelstunden; der
Stapel verarbeitet die Einträge je Zähler in zeitlicher Reihenfolge. Das gilt
nur für Stände, die neuer sind als der letzte Stand mit Zeitstempel dieses
Zählers — eine Lücke, nach der Home Assistant schon wieder sendet, füllt nur
noch eine [Portaldatei](daten-aus-portalen.md).

Wie ein Funktionsknoten danach `failed` auswertet und wie Home Assistant das
mit `response_variable` tut, steht in der
[API-Referenz](../referenz/api.md#stapel-v310); die vollständigen Rezepte für
Node-RED, ioBroker und openHAB unter [Andere Systeme](andere-systeme.md).

---

## Betrieb unter Home-Assistant-Ingress

Läuft der Energietracker selbst hinter Home-Assistant-Ingress (aufgerufen über
die Seitenleiste von Home Assistant), gilt seit v3.1.0 das Folgende. Die
[App](#als-app-in-home-assistant-os) stellt die genannten Variablen und
`ingress_stream` bereits ein.

- **Nicht offline.** Unter Ingress teilt die App ihren Ursprung mit Home
  Assistant und registriert keinen Service Worker. Offline erfassen geht nur beim
  direkten Aufruf über den eigenen Port.
- **Adresse in den Vorlagen.** Die Ingress-Adresse braucht eine HA-Sitzung und
  wechselt. Die Vorlagen in den Einstellungen nennen deshalb
  `http://<Container-Hostname>` — darüber erreicht Home Assistant die App im
  internen Netz. Den Hostnamen meldet die App seit v3.4.0 nur Anfragen vom
  Supervisor; dafür muss `ET_TRUSTED_PROXIES=172.30.32.2` gesetzt sein (sonst
  nennen die Vorlagen die Adresse, unter der die Seite gerade aufgerufen wird).
- **Anmeldung über Home Assistant.** Ingress lässt nur angemeldete HA-Benutzer
  durch. Soll die App den Benutzer übernehmen, setze `ET_AUTH=proxy` und
  `ET_TRUSTED_PROXIES=172.30.32.2` (die Adresse, von der Ingress-Anfragen
  kommen). Home Assistant schickt `X-Remote-User-Name` und `X-Remote-User-Id`;
  der Energietracker erkennt sie seit v3.1.0. Seit v3.4.0 zählen unter Ingress
  **nur** diese beiden (der Supervisor filtert sie aus den Anfragen der Nutzer,
  `Remote-User` reicht er dagegen durch), und eine Person wird über
  `X-Remote-User-Id` geführt — eine Umbenennung in Home Assistant macht keine
  neue Person. `ET_PROXY_USER_HEADER` bleibt dafür leer. Push und Sensoren
  laufen nicht über Ingress und brauchen dann Token bzw. Lese-Schlüssel wie
  oben. Mehr: [Sicherheit & Netzbetrieb](../betrieb/sicherheit.md#6-anmeldung-über-einen-vorgeschalteten-proxy).
- **Vorlagen mit eigenen Namen.** Seit v3.4.0 stehen Zählernamen, Adressen und
  Aliase gequotet in den Vorlagen; ein Name mit Anführungszeichen oder
  Zeilenumbruch ändert die eingefügte Konfiguration nicht mehr.
- **Uploads bis 16 MiB.** Ohne `ingress_stream: true` in der Konfiguration der
  App begrenzt Home Assistant Uploads über Ingress auf 16 MiB. Eine größere
  Sicherung spielst du über den direkten Port ein.
- **Kalender-Abo.** Die Ingress-Adresse braucht eine HA-Sitzung; ein
  Kalender kann sie nicht abrufen. Seit v3.5.0 nennt „Im Kalender abonnieren“
  deshalb unter Ingress die Adresse im Netz von Home Assistant
  ([Kalender](kalender.md)).
- **Datei `options.json`.** Der Supervisor legt vor jedem Start der App eine
  `options.json` in deren Datenverzeichnis, nur für root lesbar. Seit v3.5.0
  zählt der Gesundheitscheck sie nicht mehr als beschädigte Datei — vorher
  galt die App ab dem zweiten Start als „unhealthy“.

---

## Fehlersuche

| Symptom (HA-Log) | Ursache & Lösung |
|------------------|------------------|
| `401` | Token gesetzt, aber Header fehlt/falsch. `!secret` wirkt nur als **ganzer** Wert: `Authorization: !secret energietracker_auth`, und in der `secrets.yaml` steht `"Bearer et_…"`. Ein `"Bearer !secret …"` schickt den Text wörtlich. Sonst Token ggf. neu erzeugen. Seit v2.6.0 auch: Anmeldung eingeschaltet, aber noch kein Token erzeugt. |
| Wert kommt an, zählt aber nicht | Er ist kleiner als der vorige Stand und deshalb **als Verdacht markiert** (seit v2.6.0; Antwort `"suspect": true`). In der Ansicht der Verbrauchsart steht ein Hinweis, der Stand trägt „PRÜFEN" — bestätigen („Stand bestätigen“ in der Zeile), korrigieren oder einen Zählertausch erfassen und die Stände danach bestätigen (*v3.15.0*, der Tausch allein hebt die Markierung nicht auf; [Messsteckdose](#rücksetzer-einen-helfer-dazwischen)). |
| `400 Kein Zähler für „…" gefunden` | Alias/ID stimmt nicht mit dem Zähler überein. In den Einstellungen den Alias prüfen. |
| `400 … arbeitet mit Lieferungen` | Heizöl/Pellets werden nicht per Ingest unterstützt. |
| `400 Zählerstand … keine Zahl` | Der HA-Sensor liefert `unknown`/`unavailable`. Den Push dann **auslassen**, nie durch 0 ersetzen: Bedingung `has_value(…)` wie in Schritt 4. `| float(0)` tauscht den sichtbaren Fehler gegen eine stille Falschbuchung. |
| Template-Fehler „float got invalid input“ im HA-Log | Dieselbe Ursache, von `| float` ohne Ersatzwert gemeldet — gewollt: Es wird nichts gebucht. Bedingung `has_value(…)` ergänzen, dann bleibt das Log ruhig. |
| Antwort `created`/`updated`, aber der Wert taucht nicht auf | Die Verbrauchsart ist unter Haushalt → Verbrauchsarten → Aktive Verbrauchsarten abgewählt (dann fehlt sie im Menü, gespeichert ist der Wert trotzdem), oder die Ansicht zeigt einen anderen Zähler bzw. ein anderes Jahr. Auch ein auf „inaktiv“ gesetzter Zähler nimmt Werte an und zählt mit. |
| Sensoren aus Schritt 5: `401` oder „unbekannt“ | `401`: Anmeldung eingeschaltet, aber kein Lese-Schlüssel (`energietracker_read`) — der Ingest-Token gilt dafür nicht. „unbekannt“: `key` passt nicht (er nennt die interne Zähler-ID, nicht den Alias) oder der Wert fehlt (kein laufender Vertrag, noch keine Prognose). Die Vorlage in den Einstellungen setzt die Schlüssel richtig ein. |
| Stapel: Antwort `200`, aber Stände fehlen | Einzelne Einträge sind gescheitert — `failed` und die Einträge mit `"status": "error"` nennen Grund (`code`) und Position (`index`). |
| `400 Zeitstempel „…“ nicht lesbar` | `timestamp` ohne Zeitzone oder in einem anderen Format. Erwartet ist ISO 8601 mit Zone, etwa `2026-10-12T14:15:00+02:00`; die Vorlage `{{ now().isoformat() }}` liefert das. |
| Keine Viertelstunden (`"intervals": 0`) | Erster Stand mit Zeitstempel, eine Lücke über sechs Stunden (etwa nur der tägliche Push) oder ein Stand, der nicht neuer oder kleiner ist als der vorige — siehe [Viertelstunden](#viertelstunden-zusätzlich-alle-15-minuten-v330). Fehlt `intervals` in der Antwort ganz, schickt der REST-Command keinen `timestamp`, oder der Stand ist als Verdacht markiert. |
| Testnachricht: „Home Assistant lehnt ab (401)“ *(v3.9.0)* | Ziel „Adresse und Token“: Der Token ist falsch oder gelöscht. Im Profil von Home Assistant unter Sicherheit einen neuen erzeugen und eintragen. |
| Testnachricht: „nicht erreichbar“ oder „Name lässt sich nicht auflösen“ | Adresse prüfen. Aus einem Container löst sich ein Name mit `.local` oft nicht auf; dann die IP-Adresse eintragen. |
| Testnachricht: „Status 400“ | Die Aktion gibt es in Home Assistant nicht (etwa ein Tippfehler in `notify.mobile_app_…`). |
| Testnachricht: Aussteller des Zertifikats nicht bekannt, Zertifikat passt nicht zur Adresse, abgelaufen oder Stammzertifikate nicht lesbar *(v3.10.0)* | Home Assistant läuft über `https://` mit einem selbst ausgestellten Zertifikat. Was je Meldung zu tun ist: [HTTPS mit eigenem Zertifikat](#https-mit-eigenem-zertifikat-v3100). |
| Testnachricht kommt an, sonst nichts | Geprüft wird einmal am Tag ab der eingestellten Uhrzeit, und jede Nachricht kommt nur einmal. Auf einem Webserver ohne Docker braucht es nach dieser Uhrzeit eine Anfrage, etwa vom [Sensor „Zu tun“](#sensor-zu-tun-v390). |
| Webhook: in Home Assistant kommt nichts an | Webhook-ID in Karte und Automation verschieden, oder die Automation läuft im Modus `single` (dann gehen Nachrichten kurz nacheinander verloren). Die Vorlage mit `mode: queued` nehmen. |

**Schnelltest** (von der HA-Maschine aus, offener Modus oder mit Token):

```bash
curl -X POST "http://DEINE-IP:8080/api.php/api/ingest" \
  -H "Authorization: Bearer DEIN_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"utility":"strom","meter":"strom_haus","value":12345.6}'
```

Eine erfolgreiche Antwort enthält `"status":"created"` (oder `"updated"` beim
zweiten Aufruf am selben Tag).

### Fallende Werte (seit v2.6.0)

Ein Zählerstand kann nicht sinken — außer beim Zählertausch oder Überlauf.
Liefert Home Assistant trotzdem einen kleineren Wert als den vorigen desselben
Geräts (typisch: ein Lesekopf-Aussetzer, der als 0 ankommt), speichert der
Energietracker ihn, **markiert ihn aber als Verdacht**: Er zählt in keiner
Auswertung, bis du ihn bestätigst. Die Antwort nennt `"suspect": true` und
den vorigen Stand. Bis v2.5.3 machte ein einziger solcher Wert aus einem
normalen Monat einen Verbrauch in Höhe des ganzen Zählerstands.

Pflege beim Zähler die **Stellen des Zählwerks** (Zähler bearbeiten → „Stellen
des Zählwerks"), wenn er nach 99.999 wieder bei 0 beginnen kann — dann gilt
ein Überlauf nicht als Verdacht, und die Auswertung rechnet ihn richtig.

**Am selben Tag** *(v3.14.0)*: Auch ein zweiter Push am selben Tag mit einem
kleineren Stand ist ein Verdacht. Bis v3.13 verglich der Energietracker nur mit
Vortagen. Mit Zeitstempel wurde ein solcher Stand der Bezug der Viertelstunden,
und der nächste richtige Stand verteilte zu viel: Aus 1.000, 990 und 1.001 kWh
wurden 11 kWh in einer Viertelstunde statt 1 kWh in einer halben Stunde.

- Mit Zeitstempel zählt als voriger Stand auch der **letzte angenommene Stand
  mit Zeitstempel**, wenn er zum selben Gerät gehört und vom selben Tag oder
  höchstens sechs Stunden alt ist. So bleibt auch ein zweiter, weniger tiefer
  Rückgang ein Verdacht.
- Nach einem **Zählertausch** vergleicht der Energietracker nicht über die
  Geräte hinweg, und die Viertelstunden beginnen neu, auch wenn das neue Gerät
  höher startet.
- **Korrektur nach unten:** Wer einen zu hohen Stand am selben Tag mit einem
  zweiten, kleineren Push berichtigt, bekommt zunächst einen Verdacht. Ohne
  Zeitstempel gilt der Stand, sobald er noch einmal kommt (verglichen wird dann
  mit dem Vortag); mit Zeitstempel bleibt er bis zum Ende des Tags ein Verdacht.
  Dann den Stand in der Ansicht bestätigen oder korrigieren.
- **Ein einzelner zu hoher Stand** mit Zeitstempel macht jeden folgenden des
  Tags zum Verdacht, weil er der Bezug bleibt. Am nächsten Tag (spätestens sechs
  Stunden danach) zählt wieder der Vergleich mit den Ablesungen. Den letzten Stand
  des Tags dann bestätigen.

### Stand steht *(v3.14.0)*

Fällt ein Sensor aus, schickt Home Assistant oft weiter jeden Tag den letzten
bekannten Stand. Die Erinnerung „Zählerstand ablesen“
(`alert_days_since_reading`) schlägt dann nie an, denn es kommen ja Ablesungen.

- **Hinweis unter „Zu tun“:** Kommt der letzte Stand eines Zählers aus Home
  Assistant und ist er seit **3 Tagen** unverändert, steht dort etwa „Wasser:
  Stand aus Home Assistant seit 26.09.2026 unverändert (Waschküche)“. Gezählt
  wird ab der letzten Änderung, auch wenn gar kein Push mehr kommt.
- **Auch in Home Assistant:** Der Hinweis zählt im
  [Sensor „Zu tun“](#sensor-zu-tun-v390) mit und kommt als
  [Benachrichtigung](#schritt-6--benachrichtigungen-an-home-assistant-v390),
  einmal je Lücke. Die Art heißt `reading_stale`.
- **Abhaken:** Steht der Zähler wirklich (Urlaub, Gas im Sommer, PV im Schnee),
  markiere den Hinweis als erledigt. Er gilt dann für diese Lücke. Zählt der
  Zähler wieder und steht danach erneut, kommt er wieder.
- **Nicht für Zähler, die zu Recht stehen** *(v3.15.0)*: Bei **Einspeisung**,
  **Speicher** (Ladung und Entladung), **Wallbox** und **Gartenwasser** kommt
  der Hinweis von vornherein nicht, ebenso der Hinweis nach der Lücke. Diese
  Zähler stehen oft tagelang, etwa die Einspeisung mit Speicher im Winter. Der
  **Erzeugungszähler** der PV bleibt überwacht: Fällt der Wechselrichter aus,
  fällt es dort auf.
- **Je Zähler umschalten** *(v3.15.0)*: Haushalt → Zähler → Bearbeiten,
  **„Hinweis bei stehendem Stand“** (mit „Technik und Anbindungen zeigen“; die Schwelle unten
  bleibt ab Stufe Erfahren; die Vorgabe nach Rolle gilt immer). Ein Haken holt den Hinweis zurück, etwa
  für eine Wallbox, die jeden Tag lädt. Ohne Haken schweigt er für diesen
  Zähler, etwa in einer Zweitwohnung. Über die API heißt das Feld
  `stale_alert` ([Referenz](../referenz/api.md#zähler-stale_alert-v3150-additiv)).
- **Einstellen:** Einstellungen → Anzeige und Erinnerungen, „Home Assistant:
  Hinweis nach … Tagen ohne Änderung“ (Stufe Erfahren). **0 schaltet ihn aus.**
- **Nur Stände über den Ingest** (`source: ingest`, auch aus Node-RED oder
  anderen Systemen). Von Hand, per CSV, aus dem Posteingang oder von der KI
  eingetragene Stände prüft die App nicht: Dort ist ein gleicher Stand fast
  immer echt.
- **Was der Hinweis nicht ändert:** Die stehenden Stände bleiben Ablesungen.
  Zählt der Zähler wieder, trägt der erste neue Stand den Verbrauch der ganzen
  Lücke. Liegt die Lücke in einem Monat, stimmt die Summe des Monats; über ein
  Monatsende landet der Verbrauch im späteren Monat. Das behebst du mit
  [Stehende Stände entfernen](#stehende-stände-entfernen-v3140).

### Stehende Stände entfernen *(v3.14.0)*

Zählt der Zähler nach so einer Lücke wieder, steht unter „Zu tun“ etwa
„Wasser: Stand aus Home Assistant vom 26.09.2026 bis 03.10.2026 unverändert
(Waschküche)“. Die Art heißt `reading_catchup`.

- **Knopf „Stehende Stände entfernen“:** am Hinweis und über der Liste der
  Ablesungen des Zählers. Zuerst zeigt die App die Stände, die sie löschen
  würde (Tag und Stand, *(v3.15.0)* dazu Notiz und ob geprüft). **Erst auf
  deinen Klick löscht sie.**
- **Was gelöscht wird:** nur die stehenden Stände aus Home Assistant
  (`source: ingest`) nach dem Tag der letzten Änderung. Dieser Stand und der
  neue Stand bleiben. Von Hand, per CSV, aus dem Posteingang oder von der KI
  eingetragene Stände löscht die App nie.
- **Was du bearbeitet hast, bleibt** *(v3.15.0, #113)*: Jeder Handgriff an
  einem Stand aus Home Assistant macht ihn zu deinem Stand: Stand, Datum oder
  Notiz ändern, „Foto hinzufügen“, „geschätzt“, „an den Versorger gemeldet“,
  „Nur für die Abrechnung“ oder „Stand ist richtig“. Die App löscht ihn nicht.
  Hast du den letzten Stand vor dem neuen mit „Stand ist richtig“ bestätigt,
  gilt der Stillstand als bestätigt: kein Hinweis, nichts zu entfernen. Jeder
  andere Handgriff, etwa eine Notiz wie „Sensor defekt“, ändert daran nichts.
  Bis v3.14 löschte die App auch solche Stände.
- **Danach** verteilt die App den Verbrauch über die ganze Lücke: gleichmäßig,
  bei Gas, Wärme und PV über ein Monatsende nach dem Wetter. Im Beispiel
  landen 5 der 8 Tage im September und 3 im Oktober. Viertelstunden aus
  Pushes mit Zeitstempel bleiben, wie sie sind.
- **Rückgängig:** im Hinweis gleich danach oder unter Zu tun › Verlauf. Die
  App legt die Stände wieder an. Steht an einem dieser Tage inzwischen ein
  anderer Stand, geht das nicht.
- **Stand der Zähler wirklich** (Urlaub, Gas im Sommer), markiere den Hinweis
  als erledigt; die Stände bleiben. Hast du schon „Stand steht“ für diese
  Lücke als erledigt markiert, kommt der Hinweis gar nicht.
- **Wann er kommt:** nach jeder Lücke, für die „Stand steht“ fällig war,
  also mit derselben Einstellung (**0 schaltet beide aus**) und nur für Zähler
  mit „Hinweis bei stehendem Stand“ *(v3.15.0)*. Die Liste über den
  Ablesungen zeigt die Lücken jedes Zählers. Unter „Zu tun“
  steht er bis 120 Tage nach dem Tag, an dem der Zähler wieder zählte; über
  der Liste der Ablesungen bleiben alle Lücken, die nicht erledigt sind.

---

← [Doku-Index](../README.md) · [API-Referenz](../referenz/api-beispiele.md) ·
[Andere Systeme](andere-systeme.md) · [Kalender abonnieren](kalender.md)
