# Fehlersuche

**Deutsch** · [English](../en/betrieb/fehlersuche.md)

[← Kompendium-Index](../README.md)

Symptom → Ursache → Lösung. Fragen zur Bedienung beantwortet die
[FAQ](../einstieg/faq.md); hilft nichts davon, gehört der Fall in die
[GitHub-Issues](https://github.com/Bingerminger/energietracker/issues) — mit den
Angaben aus Einstellungen → System → System-Diagnose.

---

## Start und Aufruf

| Symptom | Ursache | Lösung |
|---|---|---|
| Docker Desktop: Der Container bleibt auf „Created“, die Oberfläche meldet „HTTP 500“ oder `mounts denied` | Der Datenordner liegt unter dem Benutzerverzeichnis und ist in Docker Desktop nicht freigegeben | Unter Settings → Resources → File sharing freigeben — oder ein Named Volume nehmen: `-v energietracker-data:/data` ([Docker](docker.md#ordner-oder-named-volume)) |
| Nach einem Update bleibt die Oberfläche bei „Lädt…“ stehen oder zeigt die alte Fassung | Der Browser hält alte Module im Cache | Seite neu laden; die installierte App ganz schließen und neu öffnen. Bleibt es, fehlen am Webserver die Cache-Regeln (`AllowOverride None` legt die `.htaccess` still) — [Webserver](webserver.md) |
| „Nicht gespeichert. Keine Verbindung zum Energietracker.“ | Der Server ist nicht erreichbar (anderes WLAN, Server aus, VPN getrennt) | Verbindung prüfen; die installierte App zeigt solange den letzten Stand („Offline: Stand vom …“). Zählerstände in „Zählerstände“ warten seit v3.1.0 in der Warteschlange und werden nachgesendet ([Auf dem Handy nutzen](../einstieg/handy.md#die-warteschlange-noch-nicht-gespeichert)) |
| Die App ist auf dem Handy nicht installierbar oder zeigt ohne Netz nichts | Aufruf über `http://`; Service Worker und Installation brauchen HTTPS | HTTPS über einen Reverse-Proxy — [Auf dem Handy nutzen](../einstieg/handy.md) |
| Nach der Anmeldung kommt immer wieder der Anmeldebildschirm | Das Sitzungs-Cookie kommt nicht an (Proxy, anderer Hostname, Einbettung) | [Sicherheit & Netzbetrieb](sicherheit.md#8-hostnamen-und-einbetten) |
| Passwort vergessen | — | In `data/auth.json` `"mode"` auf `"off"` setzen, im Docker-Container mit `ET_AUTH=off` starten; dann ein neues Passwort setzen und als „admin“ anmelden *(v3.15.1: auch wenn „admin“ gelöscht war)* ([Sicherheit](sicherheit.md#3-anmeldung-einschalten)) |

## Speichern und Daten

| Symptom | Ursache | Lösung |
|---|---|---|
| Speichern schlägt fehl, die Diagnose meldet fehlende Schreibrechte | Der Webserver-Benutzer darf `data/` nicht schreiben | Rechte setzen ([Installation → Schreibrechte](installation.md#33-schreibrechte)); die Diagnose zeigt, welches Verzeichnis betroffen ist |
| Nach „Beispielhaushalt ansehen“ sind die eigenen Daten nicht zu sehen | Der Beispielhaushalt steht an ihrer Stelle; vorher hat die App den Stand gesichert | In der Leiste unten **„Verlassen“** → **„Zum Stand davor“**. Fehlt die Leiste (Beispiel aus einer Version vor v3.14) oder der Weg: Einstellungen → Daten und Sicherung → Gespeicherte Sicherungen → bei der Sicherung „vor Beispielhaushalt“ **„Einspielen …“** ([Neu anfangen](../einstieg/tutorial-neu-anfangen.md)) |
| Ein Zähler lässt sich nicht löschen, „hat noch Ablesungen“ | An ihm hängen Stände, Lieferungen, Verträge oder Rechnungen | Im Dialog **„Zähler samt Daten löschen“** (mit Sicherung davor); einen Zähler mit Unterzählern erst, wenn die Unterzähler gelöst sind |
| Eine Sicherung lässt sich nicht einspielen | Die Datei ist keine Sicherung im Format 3.0 oder beschädigt; die Vorschau nennt die Fundstellen | Datei prüfen. Eine alte v0.9.0-Sicherung liest seit v3.4.0 nur noch v3.3.0: dort einspielen, dann aktualisieren. Kennungen mit Steuerzeichen, Anführungszeichen oder spitzen Klammern lehnt der Import ab (v3.4.0). *(v3.14.0)* **Einträge ohne Zähler oder Gruppe** (Fundstelle „verweist auf einen Zähler oder eine Gruppe, die es nicht gibt“, etwa Lieferungen an einem längst ersetzten Tank) sind kein Grund mehr, ebenso wenig **Werte nach älteren Regeln** (etwa ein Stand im Jahr 0150, eine Notiz als Objekt, ein Fälligkeitstag 40): Ab v3.14.0 spielt die App sie wie gesichert ein, die Vorschau nennt sie als Hinweis. v3.13 wies so eine Sicherung ab, auch die eigene: auf v3.14.0 aktualisieren und erneut einspielen. Abgewiesen bleiben Fehler der Form (Eintrag kein Objekt, fehlender Pflichtteil, doppelte Kennung) |
| „Der Beleg „…“ ist beschädigt und fehlt in neuen Sicherungen“ („Zu tun“, nach „Sicherung speichern“) oder `checks.attachments` in `/api/health` | *(v3.15.1)* Die Datei des Belegs auf der Platte passt nicht mehr zu dem, was abgelegt wurde (Stromausfall beim Schreiben, voller oder fehlerhafter Datenträger). Alles andere ist in der Sicherung. Bis v3.15.0 schrieb die App den Beleg mit hinein, und die ganze Sicherung ließ sich nicht einspielen (Fundstelle „Beleg … passt nicht zu seiner Prüfsumme“) | Den Beleg unter „Dokumente“ löschen und neu ablegen. Oder eine ältere Sicherung einspielen, in der er heil ist: Sie ersetzt die Datei, setzt aber auch **alle anderen Daten** auf ihren Stand zurück. Danach den Datenträger prüfen |
| Antwort `413` „Die Anfrage ist zu groß“ | Seit v3.4.0 prüft die App die Größe, bevor sie liest: ohne Anmeldung erreichbare Routen (Ingest, Anmeldung) höchstens 1 MB, Einspielen einer Sicherung, Belege und Importe 256 MB, alles andere 8 MB; nginx im Docker-Image genauso | Bei einer großen Sicherung über Einstellungen → Daten und Sicherung einspielen (der Import darf groß sein); ein eigener Reverse-Proxy braucht für diese Routen dieselbe Grenze — [Größengrenzen](sicherheit.md#12-größengrenzen-und-schreibsperre-v340) |
| Antwort `503` „Gerade läuft ein anderer Schreibvorgang“ | Ein anderer Schreibvorgang (z. B. das Einspielen einer großen Sicherung) hält die Schreibsperre länger als 15 Sekunden (v3.4.0) | Nach ein paar Sekunden erneut versuchen; die Antwort nennt die Wartezeit in `Retry-After` |
| Anmeldung meldet „Zu viele Fehlversuche“ | Seit v3.4.0 gilt die Sperre je Gerät (fünf Versuche) und je Name (zehn), nicht mehr für den ganzen Haushalt | 5 Minuten warten oder von einem anderen Gerät anmelden. Hinter einem Reverse-Proxy dessen Adresse in `ET_TRUSTED_PROXIES` eintragen, sonst teilen sich alle Geräte eine Sperre |
| Upload bricht bei großen Dateien ab, oder „Die Datei ist zu groß. Erlaubt sind höchstens … MB.“ | Grenzen von PHP (`upload_max_filesize`, `post_max_size`) oder nginx (`client_max_body_size`, sonst `413`). Über `post_max_size` antwortet die App mit `400` und `errors.attachment.size` samt der Grenze (v3.1.0) | Grenzen erhöhen; das Docker-Image erlaubt seit v3.1.0 256 MB (vorher 32 MB) — [Upload-Grenzen](webserver.md#upload-grenzen-und-php-speicher-v310). Für Belege gelten außerdem die eigenen Grenzen: Foto 3 MB, PDF 10 MB |
| Einspielen einer Sicherung bricht ab (zu groß), oder „Die Sicherung ist … MB groß, diese Installation nimmt beim Hochladen höchstens … MB an“ | Seit v3.1.0 stehen die Belege in der Sicherung; sie ist größer als die Grenze fürs Hochladen (PHP `post_max_size`, Webserver, Proxy oder Ingress). *(v3.15.0)* Die Belege (Fotos, PDFs) liest die App beim Einspielen Datei für Datei, sie brauchen keinen Speicher mehr (`memory_limit`); Töpfe und Viertelstundenreihen liest sie wie bisher auf einmal. Bis v3.14 brauchte das Einspielen rund das Zweieinhalbfache der Sicherung und brach mit 128 MB schon ab rund 35 MB ab: auf v3.15.0 aktualisieren | Die Seite „Daten und Sicherung“ nennt die Grenze und warnt vorher. Grenzen anheben ([Grenze je Installation](webserver.md#upload-grenzen-und-php-speicher-v310), im Docker-Image 1 GB), oder die Datei in `data/backups/` legen (Name wie `backup_2026-12-21_120000.json`) und unter „Gespeicherte Sicherungen“ einspielen, ohne Upload. Für eine schnelle Sicherung nur der Zahlen: `GET /api/backup/export?attachments=0` ([API](../referenz/api.md#snapshots-und-import-v260)) |
| Übersicht oder Jahresbericht enden mit Fehler 500 („Interner Fehler (err_…)“), im Protokoll der App steht zu dieser Kennung „Allowed memory size of … bytes exhausted“ | *(v3.14.0)* Viele Jahre Tageswerte (etwa aus Home Assistant oder einem Import): Die großen Seiten rechnen alle Zähler über die ganze Zeit und brauchen mehr, als `memory_limit` erlaubt | `memory_limit` anheben ([PHP-Speicher](webserver.md#upload-grenzen-und-php-speicher-v310)); das Docker-Image hat 768 MB |
| Ein Stand macht einen riesigen Sprung | Tippfehler oder ein Zählertausch ohne Eintrag | Stand korrigieren; einen Tausch unter Haushalt → Zähler → Zählertausch mit dem Endstand des alten Geräts eintragen. Die Ablesetabelle markiert solche Stände mit „UNPLAUSIBEL“ |
| Werte aus Home Assistant tragen „PRÜFEN“ | Der Stand ist kleiner als der vorherige (Verdacht auf einen Fehlwert) | Prüfen und mit **„Stand bestätigen“** in der Zeile bestätigen — erst dann zählt er |
| „Dieser Zähler erfasst Verbrauch je Zeitraum …“ (auch aus Home Assistant) | *(v3.1.0)* Der Zähler hat die Erfassung „Verbrauch je Zeitraum“ und nimmt keine Stände an (`errors.reading.periodMeter`, `errors.ingest.periodMeter`) | Einen Zeitraum eintragen, oder für Stände einen eigenen Zähler mit „Zählerstände“ anlegen ([Heizwärme](../verstehen/15-waerme.md)) |
| „Die Erfassungsart lässt sich nicht ändern …“ | *(v3.1.0)* Der Zähler hat schon Stände bzw. Zeiträume der bisherigen Art (`errors.meter.captureLocked`) | Einen neuen Zähler mit der gewünschten Erfassung anlegen; die alten Daten bleiben am alten Zähler |
| Die Seite „Mietverhältnis“ fehlt | *(v3.1.0)* Sie erscheint nur bei „Ich wohne: zur Miete“ | Haushalt → Gebäude → Wohnen und Warmwasser ([Als Mieter](../anleitungen/mieter.md)) |

## Fotos, Warteschlange und Texterkennung *(v3.1.0)*

| Symptom | Ursache | Lösung |
|---|---|---|
| „Das Bild lässt sich nicht lesen. Bitte ein anderes Foto wählen.“ | Der Browser kann das Bildformat nicht öffnen (etwa HEIC in manchen Android-Browsern) | Foto mit der Kamera aus der App aufnehmen oder als JPEG speichern |
| „Der Speicher für Belege ist voll …“ | Alle Belege zusammen erreichen `attachments_max_mb` (Standard 500 MB) | Grenze unter Einstellungen → Daten und Sicherung → Belege anheben oder alte Fotos entfernen (Ablesetabelle → Vorschaubild → „Foto entfernen“; die Datei verschwindet nach 24 Stunden) |
| Ein Stand bleibt unter „Noch nicht gespeichert“ | Kein Netz, der Server antwortet nicht, die Anmeldung ist abgelaufen — oder der Eintrag zeigt „Konflikt“ bzw. „Nicht gespeichert: …“ | Verbindung prüfen und „Jetzt senden“; anmelden; einen Konflikt mit „Ersetzen“ oder „Vorhandenen behalten“ lösen, einen abgelehnten Stand mit „Bearbeiten“ korrigieren ([Auf dem Handy nutzen](../einstieg/handy.md#die-warteschlange-noch-nicht-gespeichert)) |
| Offline erfasste Stände sind weg | Die Warteschlange liegt im Browser des Geräts; Safari kann Daten nicht installierter Websites nach sieben Tagen ohne Nutzung löschen; das Löschen der Websitedaten im Browser leert sie ebenso | App auf den Home-Bildschirm legen und bald wieder mit Verbindung öffnen |
| Texterkennung: „nicht erreichbar“, „nicht innerhalb von … Sekunden“, „keine Adresse im Heimnetz“ | Dienst nicht erreichbar, zu langsam oder Adresse außerhalb des eigenen Netzes | [Texterkennung im Heimnetz → Wenn etwas nicht klappt](../anleitungen/texterkennung.md#wenn-etwas-nicht-klappt) |
| Texterkennung mit langem Zeitlimit endet ohne Meldung der App (`504`) | Der Webserver wartet kürzer als `ocr_timeout_s`. Das Docker-Image wartet seit v3.1.0 bis 310 s (vorher 120 s) | Eigenen Webserver bzw. Reverse-Proxy auf über 300 s stellen (`fastcgi_read_timeout`, [Webserver](webserver.md#upload-grenzen-und-php-speicher-v310)) oder das Zeitlimit senken |

## Rechnen und Anzeigen

| Symptom | Ursache | Lösung |
|---|---|---|
| Keine Kosten | Kein Vertrag mit Arbeitspreis für den Zeitraum | Vertrag anlegen ([Jahresabrechnung](../anleitungen/jahresabrechnung.md)) |
| Gas in kWh weicht von der Rechnung ab | Nur der Standardfaktor 11,5 ist eingetragen oder ein Zeitraum fehlt | Zustandszahl und Brennwert je Zeitraum eintragen; Rechnung prüfen zeigt die Abschnitte |
| Saldo weicht von der Abrechnung ab | Stichtag, fehlende Rück- oder Nachzahlung, fehlender Faktor, geschätzter Stand | [Jahresabrechnung eintragen und prüfen](../anleitungen/jahresabrechnung.md#5-saldo-vergleichen) |
| Analyse, Wetterbereinigung oder Prognose leer | Zu wenig Daten: 12 Monate mit mindestens 8 verwertbaren Punkten, Anomalien ab 5 Monaten; oder keine Temperaturen | Weiter ablesen; Temperaturen unter Verbindungen → Wetterdaten abgleichen |
| Keine Temperaturen, der Abgleich scheitert | Kein Standort gesetzt, oder der Server erreicht `archive-api.open-meteo.com` bzw. `api.open-meteo.com` nicht (Firewall, Proxy) | Ort suchen und übernehmen; ausgehende HTTPS-Verbindungen des Servers zu Open-Meteo zulassen — oder Temperaturen als CSV importieren |
| „Open-Meteo meldet zu viele Anfragen von diesem Internetanschluss. Nächster Versuch am … um …“ *(v3.14.0)* | Open-Meteo begrenzt die Anfragen je Internetanschluss, etwa wenn mehrere Installationen am selben Anschluss abgleichen | Warten: Bis zum genannten Zeitpunkt fragt die App nicht, danach versucht sie es von selbst. Bis dahin Temperaturen als CSV importieren |
| „Der Wetterabruf ist auf diesem Server abgeschaltet (ET_WEATHER=off).“ *(v3.14.0)* | Der Betreiber hat `ET_WEATHER=off` gesetzt (auch `0`, `false`, `no`); dann fragt die App nie bei Open-Meteo, auch die Ortssuche nicht | Die Variable aus der Umgebung entfernen und die App neu starten, oder Temperaturen als CSV importieren und Breiten- und Längengrad von Hand eintragen |
| „Von SMARD laden“ meldet einen Fehler *(v3.1.0)* | Der Server erreicht weder `www.smard.de` noch *(v3.15.0)* die Ausweichquelle `api.energy-charts.info` (Firewall, Proxy, kein curl in PHP), oder beide liefern gerade keine Werte | Später noch einmal versuchen; ausgehende HTTPS-Verbindungen zu beiden zulassen — oder den Download von smard.de als Datei importieren („Datei importieren“) |
| „… meldet zu viele Anfragen. Versuch es ab … noch einmal“ *(v3.15.0)* | SMARD oder Energy-Charts haben mit 429 geantwortet (Energy-Charts erlaubt 2 Anfragen je Minute). Bis zur genannten Zeit fragt die App diese Quelle nicht | Zur genannten Zeit noch einmal tippen; was schon geladen ist, bleibt, und es werden nur noch die Lücken geholt |
| „Der Abruf von Börsenpreisen ist auf diesem Server abgeschaltet (ET_MARKET_PRICES=off).“ *(v3.15.0)* | Der Betreiber hat `ET_MARKET_PRICES=off` gesetzt (auch `0`, `false`, `no`) | Die Variable aus der Umgebung entfernen und die App neu starten, oder Monatsmittel als Datei importieren |
| Heizgradtage wirken zu hoch oder zu niedrig | Der Standort steht noch auf der Voreinstellung des Landes | Eigenen Ort unter Verbindungen → Wetterdaten setzen; ein Hinweis zeigt die Voreinstellung an |
| Keine Effizienzklasse | Kein ganzes Jahr (360 abgedeckte Tage), keine Wohnfläche oder ein Land ohne Skala | Wohnfläche unter Haushalt → Gebäude; siehe [FAQ](../einstieg/faq.md#warum-fehlt-die-effizienzklasse) |
| Zahlen oder Datum im falschen Format | Sprache oder Land passen nicht | Einstellungen → Region und Sprache |
| Umlaute im PDF-Jahresbericht fehlen | Die PHP-Erweiterung `iconv` fehlt | `iconv` nachinstallieren; der Bericht funktioniert auch ohne, mit vereinfachten Umlauten |
| PDF oder CSV in einer anderen Sprache als die App | Downloads entstehen in der Standardsprache der Installation, die App zeigt seit v3.1.0 die Sprache des Geräts | Standardsprache unter Einstellungen → Region und Sprache ändern — oder die Druckansicht des Jahresberichts nutzen, sie folgt dem Gerät |
| CSV öffnet sich in Excel in einer Spalte oder mit falschen Zahlen | CSV-Format 1 (Semikolon, Dezimalkomma) in einem Excel, das Komma und Dezimalpunkt erwartet | Einstellungen → Daten und Sicherung → Datenexport: „Tabelle (…, empfohlen)“ wählen, die Tabelle in der Standardsprache ([CSV-Formate](../referenz/api.md#csv-formate-v310)) |
| CSV-Import meldet „Monat über 12“ | Datum mit dem Monat vor dem Tag (US-Schreibweise `01/15/2026`); die App deutet es nicht um | Datum als `TT.MM.JJJJ`, `TT/MM/JJJJ` oder `JJJJ-MM-TT` schreiben |

## Posteingang *(v3.14.0)*

| Symptom | Ursache | Lösung |
|---|---|---|
| „Die App darf im Ordner … nicht schreiben …“, Dateien im überwachten Ordner kommen nicht an | Dem Benutzer der App fehlt das Schreibrecht im Ordner oder in `übernommen/` bzw. `fehler/`; ohne es liest die App nichts aus dem Ordner ein | Schreibrecht geben ([Schreibrecht im Ordner](../anleitungen/posteingang.md#schreibrecht-im-ordner-v3140)); unter Home Assistant mit „Samba share“ siehe dort |

Mehr in der [Posteingang-Anleitung → Wenn etwas nicht klappt](../anleitungen/posteingang.md#wenn-etwas-nicht-klappt).

## Home Assistant

| Symptom | Ursache | Lösung |
|---|---|---|
| `401` beim Push | Token falsch oder widerrufen — oder Apache reicht den `Authorization`-Header nicht an PHP weiter | Token neu erzeugen; bei Apache prüfen, ob die mitgelieferte `.htaccess` greift |
| `400` „Kein Zähler für … gefunden (weder als Alias noch als ID)“ | Alias oder Zähler-ID stimmt nicht, oder die Verbrauchsart in der URL passt nicht | Alias unter Verbindungen → Home Assistant → Zähler zuordnen prüfen |
| Werte kommen an, aber in der falschen Einheit | Home Assistant liefert kWh, der Zähler zählt m³ (oder umgekehrt) | [Einheiten müssen passen](../anleitungen/home-assistant.md#wichtig-einheiten-müssen-passen) |

Mehr in der [Fehlersuche der Home-Assistant-Anleitung](../anleitungen/home-assistant.md#fehlersuche).

## Mehr herausfinden

- **Diagnose:** Einstellungen → System → System-Diagnose — Version, Schema,
  Datenverzeichnis, Schreibrechte, Zahl der Zähler und Stände.
- **Zustand:** `GET /api/health` meldet `ok`, `degraded` oder `error` (dann mit
  HTTP 503).
- **Protokoll:** Docker: `docker logs energietracker`; ausführlicher mit
  `ET_LOG_LEVEL=debug`. Ein `500` nennt eine Fehler-ID, dieselbe steht im
  Protokoll ([Sicherheit → Protokoll](sicherheit.md#10-protokoll-und-fehlersuche)).

---

[← Kompendium-Index](../README.md)
