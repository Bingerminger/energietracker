# Einstellungen — alle Schlüssel

**Deutsch** · [English](../en/referenz/einstellungen.md)

[← Kompendium-Index](../README.md)

Jede Einstellung mit Schlüssel, Standardwert, Ort in der Oberfläche und Wirkung.
Über die API liest und schreibt `GET`/`PATCH /api/settings` dieselben
Schlüssel ([API-Referenz](api.md)); ungültige Werte lehnt die App mit 400 ab.
Schlüssel bleiben stabil: Entfernt wird erst mit einer neuen Hauptversion und
nach Ankündigung — die veralteten stehen am Ende.

Seit v3.2.0 kann ein Haushalt mehrere Personen mit Rollen haben
([Benutzer im Haushalt](../anleitungen/benutzer.md)). Sechsundvierzig Schlüssel ändern
dann nur Verwalter, weil die App mit ihnen andere Adressen anspricht, sich
einbetten lässt, Namen sperrt, den Verlauf kürzt oder Daten nach außen gibt: `frame_ancestors`, `ocr_endpoint`, `evcc_endpoint`, (seit v3.4.0)
`allowed_hosts` und `activity_keep_months` sowie (seit v3.7.0) `inbox_provider`,
wohin Versorgerpost zum Auslesen geht, und `inbox_cloud_enabled`,
`inbox_cloud_provider`, `inbox_cloud_endpoint` und `inbox_cloud_model`, (seit
v3.9.0) `ha_notify_enabled`, `ha_notify_target`, `ha_notify_url` und
`ha_notify_service`, ob und wohin Benachrichtigungen an Home Assistant gehen,
(seit v3.10.0) `home_ca_pem` und `home_tls_insecure`, wem Verbindungen ins
Heimnetz vertrauen, (seit v3.12.0) `mcp_enabled`, `mcp_share_identifiers`,
`mcp_share_documents` und `mcp_apply_in_app`, ob und was eine KI lesen darf und wer eine Änderung bestätigt, `language`, `country`, `currency` und `timezone`, die Vorgabe für alle, und `update_check`, `location_name`, `latitude`, `longitude` und `weather_auto_fill`, ob die App nach neuen Versionen fragt und welchen Standort sie dem Wetterdienst nennt, sowie (seit v3.13.0) `letters_admin_only`; ist er an, kommen die Angaben für Briefe dazu (`letter_sender_name`, `letter_sender_address`, `letter_supply_address`). Seit v3.13.0 außerdem die übrigen Einstellungen der Texterkennung und des Auslesens, `ocr_api`, `ocr_model`, `ocr_timeout_s`, `inbox_model`, `inbox_timeout_s` und `inbox_cloud_timeout_s`, und der Benachrichtigung an Home Assistant, `ha_notify_events` und `ha_notify_hour`, und der Speicher für Belege, `attachments_max_mb` (sie wirken für alle). Seit v3.14.0 auch die Antworten der Einrichtung, `setup_pending`, `setup_persona`, `setup_way`, `setup_source` und `setup_equipment`: Das Haus richtet die Verwaltung ein. Seit v3.15.0 auch die Verbrauchsarten, `active_utilities` (bis v3.14 änderten Mitglieder sie; dieselben Arten in anderer Reihenfolge gelten als unverändert), und `inbox_hidden`, ob der Posteingang ausgeblendet ist. Ein
Mitglied, das einen davon **geändert** mitschickt, bekommt `403` `errors.auth.adminOnly`; ein unveränderter Wert, den
eine Seite mitschickt, geht durch. Alle anderen Schlüssel dürfen auch Mitglieder ändern; ein Test ordnet jeden
Schlüssel einer der beiden Rollen zu. Ohne Anmeldung gilt die Einschränkung nicht.

Die Standardwerte gelten für eine neue Installation in Deutschland. Ein anderes
Land setzt beim ersten Start sein Profil (Standort, Währung, Zeitzone,
Heizgrenze, CO₂-Faktoren …) — siehe [Länderprofile](../verstehen/14-laenderprofile.md).
Ein Test prüft, dass diese Seite jeden Schlüssel nennt.

## Einstellungen → Für dich

Adresse `#/settings`. Erste Seite der Einstellungen, oben mit der Suche über alle Einstellungen.

**Ein Treffer führt an das Feld**, auch über der eigenen Stufe. Steht es in
einem gerade verborgenen Bereich, etwa unter „Cloud“, sagt ein Hinweis an der
Karte, wo es steht; **„Zeigen“ klappt den Bereich auf und speichert nichts**
*(v3.12.0)*.

**Die Suche kennt auch frühere Namen und die Überschrift einer Karte:**
„HGT-Basistemperatur“ führt zur Heizgrenze, „Wetterort“ und „Standort“ zum Ort
unter Verbindungen → Wetterdaten *(v3.13.0)*.

### Nutzungsstufe und Einrichtung *(v3.2.0)*

Die Stufe bestimmt, was die Oberfläche zeigt, nicht was die App rechnet:
Berechnungen, API und Export sind in jeder Stufe dieselben. Eine Seite über der
Stufe bleibt erreichbar und zeigt einen Hinweis, mit dem ein Klick die Stufe
hebt. Mehr dazu: [Einrichtung](../einstieg/einrichtung.md).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `ui_level` | `expert` | Umschalter oben neben Tag/Nacht; Karte „Nutzungsstufe und Einrichtung“ | `beginner` (Einsteiger), `advanced` (Erfahren) oder `expert` (Experte). Einsteiger: sehen, was man verbraucht, was es kostet und ob der Abschlag reicht; Stände erfassen, Versorgerpost auslesen lassen, Termine erledigen. Erfahren: dazu vergleichen und prüfen (Tarife, Rechnungen, Analysen, Zähler-Aufbau, Mietverhältnis). Experte: alles Fachliche (Viertelstunden, Rechenparameter, CO₂-Faktoren, Sonderfälle von Tarif und Netzentgelt). Seit v3.15.0 sagt die Stufe nur, wie viel Energie-Fachliches die Oberfläche zeigt; Technik und Anbindungen regelt `ui_tech`. Jede Funktion: [Was kann ich auf welcher Stufe?](stufen.md). Der Standard Experte heißt: Eine bestehende Installation sieht nach dem Update alles wie bisher; eine Neuinstallation wählt die Stufe im Einrichtungsassistenten. Solange die Einrichtung offen ist (`setup_pending`: erster Start, „Ganz leer“), das Haus noch keine Werte hat (ein Zähler allein zählt nicht) und keine Stufe gespeichert ist, gilt Einsteiger (v3.14.0). Mit Anmeldung hat jede Person ihre eigene Stufe (`PATCH /api/session/me`); dieser Schlüssel gilt dann für Personen ohne eigene Wahl. |
| `ui_tech` | `null` | Karte „Nutzungsstufe und Einrichtung“: „Technik und Anbindungen zeigen“; Einrichtungsassistent, Schritt „Stufe“ | *(v3.15.0)* Zeigt Home Assistant, KI-Assistenten, Schlüssel, evcc, Sicherheit im Heimnetz, Zugang und System, unabhängig von der Stufe ([§ 4](stufen.md#4-technik-und-anbindungen-v3150)). `true` an, `false` aus; `null` (oder leer) heißt keine eigene Wahl: Dann folgt die Oberfläche der Stufe, aus bei Einsteiger, an ab Erfahren. Gespeichert wird erst eine Wahl, eine bestehende Installation ändert nichts. Mit Anmeldung hat jede Person ihre eigene Wahl (`PATCH /api/session/me`); dieser Schlüssel gilt dann für Personen ohne eigene Wahl. Ändert nur, was die Oberfläche zeigt: Eingerichtete Verbindungen laufen weiter, Rollen bleiben. |
| `setup_pending` | `false` | — | `true` heißt: Beim nächsten Öffnen erscheint der Einrichtungsassistent. Gesetzt wird es nur beim allerersten Start einer Neuinstallation, nie nach einem Update; der Assistent setzt es zurück, wenn er fertig ist oder übersprungen wird, ebenso das Laden eines Beispielhaushalts. Erneut starten lässt sich der Assistent jederzeit über „Neu einrichten“ auf der Karte „Nutzungsstufe und Einrichtung“ (ändert Einstellungen, löscht nichts; Daten löschen heißt „Neu anfangen“ unter Daten und Sicherung) — dafür braucht es diesen Schlüssel nicht. |
| `setup_persona` | leer (`null`) | „Mein Haus einrichten“ (aus „Haushalt“ und „Womit?“), Beispielhaushalt (Schritt „Beispielhaushalt“) | Die zuletzt gewählte Persona: `mieterin`, `etw-fernwaerme`, `eigenheim-klassisch`, `eigenheim-modern`, `wohnung-balkonkraftwerk` *(v3.15.0)* oder `showcase` („Schaufenster“); leer oder `none` = keine. Der Assistent schlägt damit die Antwort vor; das Laden eines Beispielhaushalts setzt die geladene Persona. Rechnet nichts. |
| `setup_way` | leer (`null`) | Einrichtungsassistent, Station „Daten“ | *(v3.14.0)* Wie neue Werte laufend dazukommen: `hand` (von Hand), `homeassistant` (Home Assistant), `docs` (Rechnungen in den Posteingang) oder `later` (später entscheiden); leer = nicht gewählt (leer angefangen, Bestand). Die Liste „Erste Schritte“ hebt damit die Punkte des Wegs hervor. Rechnet nichts. Ein früher hier gespeichertes `move` gilt als `setup_source`. |
| `setup_source` | leer (`null`) | Einrichtungsassistent, Station „Daten“ | *(v3.14.0)* Woher die Werte einmalig kommen: `none` (noch keine Daten), `move` (Umzug aus einer anderen App oder Tabelle) oder `docs` (Rechnungen in den Posteingang); leer = nicht gewählt. Die Sicherung dieser App spielt man ein, statt sie hier zu wählen. Rechnet nichts. |
| `setup_equipment` | leer (`[]`) | Einrichtungsassistent, Schritt „Womit?“ | *(v3.14.0)* Was der Haushalt außerdem hat: `heat_pump` (Wärmepumpe als Heizung), `battery` (Speicher), `ev` (E-Auto), `pv` (PV); leer = nichts gewählt (leer angefangen, Bestand). Der Assistent und die Liste „Erste Schritte“ empfehlen damit das Messkonzept nach derselben Regel, auch zur Miete und in der Wohnung; der Assistent „Messkonzept“ belegt damit seinen ersten Schritt vor, solange das Messkonzept nicht eingerichtet ist. Rechnet nichts. |

## Einstellungen → Region und Sprache

Adresse `#/settings/region`.

### Sprache & Land

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `language` | `de` | Sprache, Vorgabe für alle | de, en, fr, it, es, pt, nl. Gilt für alle ohne eigene Wahl, für CSV-Dateien, für Jahresberichte ohne eigene Sprachwahl, für Meldungen an Home Assistant und Skripte. **Reihenfolge in der App:** die Wahl der angemeldeten Person (auf allen ihren Geräten), dann die Wahl auf diesem Gerät (im Browser gespeichert), dann diese Vorgabe. Die App schickt die gezeigte Sprache als `X-ET-Language`, Bezeichnungen und Meldungen der API folgen ihr. Die Vorgabe ändern nur Verwalter, die eigene Wahl bleibt frei. |
| `country` | `DE` | Land | Land (ISO-Code). Ein Wechsel bietet an, das Länderprofil zu übernehmen — siehe [Länderprofile](../verstehen/14-laenderprofile.md). |
| `currency` | `EUR` | Währung | Währung (ISO-Code) für die Anzeige; es wird nichts umgerechnet. |
| `timezone` | `Europe/Berlin` | Zeitzone | Zeitzone für „heute“, Stichtage und Erinnerungen. |

## Einstellungen → Anzeige und Erinnerungen

Adresse `#/settings/display`.

### Anzeige

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `dashboard_months` | 12 | Monate auf Dashboard | Wie viele Monate der Verlauf auf der Übersicht zeigt (3–36). |
| `forecast_months` | 12 | Prognose-Horizont | Wie viele Monate die Prognose vorausrechnet (1–24). Vorbelegung der Prognose-Ansicht. |
| `alert_days_since_reading` | 45 | Warnung nach | Liegt die letzte Ablesung länger zurück, steht der Zähler unter „Zu tun“ und die Verbrauchsansicht erinnert daran. |
| `alert_days_unchanged_ingest` *(v3.14.0)* | 3 | Home Assistant: Hinweis nach … Tagen ohne Änderung | **Stand aus Home Assistant steht:** Kommt der letzte Stand eines Zählers aus Home Assistant (`source: ingest`) und ist er seit so vielen Tagen unverändert, steht ein Hinweis unter „Zu tun“ und damit auch im Sensor „Zu tun“ und in den Benachrichtigungen. Gezählt wird ab der letzten Änderung, auch wenn kein Push mehr kommt. **0 schaltet den Hinweis aus.** Von Hand, per CSV, aus dem Posteingang oder von der KI eingetragene Stände prüft die App nicht. Abhakbar je Lücke ([Home Assistant](../anleitungen/home-assistant.md#stand-steht-v3140)). Dieselbe Schwelle gilt für den Hinweis nach der Lücke und den Knopf „Stehende Stände entfernen“; 0 schaltet auch sie aus ([Stehende Stände entfernen](../anleitungen/home-assistant.md#stehende-stände-entfernen-v3140)). Ganze Tage von 0 bis 3650. |

### Neue Versionen *(v3.6.0)*

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `update_check` | aus | Auf neue Versionen hinweisen | Einmal am Tag fragt der Server bei GitHub die neueste veröffentlichte Version ab (`GET /api/update-check`); ist sie neuer, erscheint ein Hinweis mit Link zu den Release-Notes, bis du ihn für diese Version schließt. GitHub sieht nur die Adresse des Servers. Ausgeschaltet geht keine Anfrage hinaus. Die Einrichtung schlägt den Hinweis vor; bestehende Installationen bleiben aus, bis jemand ihn einschaltet. **Ändern nur Verwalter** *(v3.12.0)*. *(v3.14.0)* **In der App für Home Assistant** steht statt der Einstellung der Hinweis, auf der Info-Seite der App „Automatische Updates“ einzuschalten, mit Link dorthin; die Einrichtung fragt dort nicht danach, und die App fragt GitHub nicht. |

Unabhängig davon zeigt jedes Gerät nach einem Update einmal „Aktualisiert auf …“ mit Link zu den Release-Notes — ohne Anfrage nach außen.

### Unterstützen *(v3.10.0)*

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `support_hint` | an | Hinweis aufs Unterstützen zeigen | Hat die App gerade geholfen („Rechnung prüfen“ findet eine Abweichung, ein Termin ist vor dem Fälligkeitstag erledigt, der Jahresbericht ist gedruckt oder heruntergeladen), erscheint eine ruhige Zeile mit Link zu Buy Me a Coffee ([Ansichten](ansichten.md)). Höchstens einmal im Quartal je Gerät (den Tag merkt sich der Browser), nie in der Demo, kein Dialog. „Nicht mehr zeigen“ in der Zeile schaltet die Einstellung aus. |

### Posteingang ausblenden *(v3.15.0)*

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `inbox_hidden` | aus | Anzeige und Erinnerungen → Posteingang → „Posteingang ausblenden“ | Für den ganzen Haushalt, **ändern nur Verwalter**. An: Menüpunkt und Zahl, „Versorgerpost ablegen“ im Erfassen-Blatt, Zeilen und Filter „Post“ in „Zu tun“, der Punkt „Erste Rechnung ablegen“ und der Abschnitt mit Kurzbefehl und Ordner unter Verbindungen → Post und Fotos auslesen verschwinden; die Benachrichtigung „Neues Dokument“ an Home Assistant ruht. Dokumente, `/api/inbox`, überwachter Ordner und Kurzbefehl bleiben. Die KI-Schnittstelle antwortet bei Dokumenten mit `hidden: true` und einem Satz statt eines Fehlers ([API](api.md)). Ein Link öffnet den Posteingang mit „Wieder einblenden“. [Posteingang ausblenden](../anleitungen/posteingang.md#posteingang-ausblenden-v3150) |

### Umgebung *(v3.9.0)*

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `env_name` | leer | Umgebungsname | Text bis 12 Zeichen; der Server entfernt Tags und Steuerzeichen, fasst Leerraum zusammen und kürzt. Erscheint oben neben dem Logo als Abzeichen im Design von „DEMO“ — etwa um eine Test-Installation von der eigentlichen zu unterscheiden. Leer: kein Abzeichen. In der öffentlichen Demo bleibt „DEMO“. |

### Erinnerungen

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `contract_remind_days_1` | 90 | Erste Erinnerung | Tage vor dem Kündigungsstichtag (ohne Frist: vor dem Vertragsende) für die erste Erinnerung. |
| `contract_remind_days_2` | 30 | Zweite Erinnerung | zweite Stufe |
| `contract_remind_days_3` | 1 | Letzte Erinnerung | dritte Stufe |
| `reminder_warn_days_before` | 14 | Termin „bald fällig“ ab | Ab so vielen Tagen vor dem Termin gilt er als „bald fällig“. |
| `reminder_overdue_days` | 0 | Kulanz bis „überfällig“ | So viele Tage nach dem Termin gilt er noch als fällig, danach als überfällig. 0 = ab dem Tag danach. |

## Einstellungen → Daten und Sicherung

Adresse `#/settings/data`.

### Belege *(v3.1.0)*

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `attachments_max_mb` | 500 | Speicher für Belege, höchstens | Obergrenze für alle Belege zusammen (Fotos, PDFs) in MB, 10–100000. Ist sie erreicht, lehnt die App neue Belege ab. Ab 80 % warnt die Sicherungskarte unter Einstellungen → Daten und Sicherung. Ein einzelnes Foto darf höchstens 3 MB haben, ein PDF 10 MB. |

## Einstellungen → Zugang und Sicherheit

Adresse `#/settings/access`.

### Einbetten

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `frame_ancestors` | leer | Erlaubte Einbettungs-Adressen | Adresse mit Schema und Port, z. B. http://homeassistant.local:8123; mehrere durch Leerzeichen trennen. Leer = nur diese Installation selbst. Adressen, die die App einbetten dürfen (Content-Security-Policy), z. B. ein Home-Assistant-Dashboard. Seit v3.2.0 nur Verwalter. |

### Hostnamen *(v3.4.0)*

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `allowed_hosts` | leer | Erlaubte Hostnamen | Kommaliste ohne Schema und Port, `*.domain` als Platzhalter, höchstens 20 Einträge; gespeichert als `a.example, *.b.example`. Leer = alle Namen. Sonst beantwortet die App andere Namen mit `421` (gegen DNS-Rebinding); IP-Adressen und `localhost` gelten immer. Gilt zusammen mit `ET_ALLOWED_HOSTS`. Beim Speichern muss der Name dabei sein, unter dem die Anfrage kommt, sonst `400` `errors.settings.hostNotListed`. Nur Verwalter — [Sicherheit § 8](../betrieb/sicherheit.md#8-hostnamen-und-einbetten). |

## Einstellungen → Rechnen

Adresse `#/settings/calculation`. Die Rechenparameter, ab Stufe Experte. Bis v3.11 hieß die Seite „Experte“.

### CO₂-Emissionsfaktoren

Seit v3.6.0 steht die lange Liste in der Kachel zugeklappt („Faktoren je
Verbrauchsart und Strom je Jahr“ — derselbe Aufklappbereich wie „Prognose im
Detail“; ob offen, merkt sich jedes Gerät). Bei einem Fehler in einem der
Felder und nach dem Speichern einer Änderung darin klappt sie auf.

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `co2_gas` | 182 | CO₂ Gas | BAFA: 201 g/kWh, bezogen auf den Heizwert. Die App zählt Gas nach Brennwert (Zustandszahl × Brennwert), daher × 0,906 = 182. Bestandsinstallationen behalten den früheren Standard 201 (auf den Heizwert bezogen), bis sie die neuen Werte übernehmen. |
| `co2_strom` | 380 | CO₂ Strom | Gilt für Jahre vor dem ersten Jahreswert. Ohne Jahreswerte gilt er für alle Jahre. |
| `co2_strom_years` | 2015–2025 (344–530) | CO₂ Strom je Jahr | Strommix je Jahr (Umweltbundesamt). Nach dem letzten Jahr gilt dessen Wert, davor „CO₂ Strom“. Strommix je Jahr, 2015–2025 nach Umweltbundesamt (g/kWh). |
| `co2_wasser` | 350 | CO₂ Wasser | Für Aufbereitung und Pumpen je m³ Wasser. Ein Schätzwert ohne amtliche Quelle. |
| `co2_fernwaerme` | 280 | CO₂ Fernwärme | BAFA-Pauschale. Genauer ist der Wert deines Wärmenetzes; ihn nennt der Versorger. Früherer Standard 180. |
| `co2_heizoel` | 266 | CO₂ Heizöl | BAFA, bezogen auf den Heizwert, so wie die App Heizöl rechnet. |
| `co2_pellets` | 36 | CO₂ Pellets | BAFA, CO₂-Äquivalente einschließlich Vorkette. Früherer Standard 26. |
| `co2_pv_avoided` | leer (`null`) | CO₂ vermieden durch PV | *(v3.1.0)* Eigener Vermeidungsfaktor in g/kWh (0–2000) für PV-Erzeugung und -Einspeisung. Leer = Strommix wie bei „CO₂ Strom“ (bisheriges Verhalten). Einen Wert schlägt die App nicht vor; einen Anhaltspunkt gibt die Emissionsbilanz erneuerbarer Energieträger des Umweltbundesamts. |

### Regression & Prognose

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `min_days_period` | 20 | Min. Tage pro Periode | Monate mit weniger erfassten Tagen (Teilmonate) bleiben aus Heizsignatur und Anomalien heraus. |
| `min_hdd_regression` | 5 | Min. HGT für Regression | Monate mit weniger Heizgradtagen bleiben aus der Heizsignatur heraus. Im Sommer bestimmt die Grundlast den Verbrauch, nicht das Wetter. |
| `blend_max` | 0,8 | Max. Blend-Gewicht | Höchstes Gewicht des Wettermodells in der Prognose; der Rest kommt aus dem Saisonprofil. 0,8 heißt: mindestens 20 % Saisonprofil. |
| `forecast_model` | `linear` | Standardmodell | Modell für Prognose und Tarifvergleich. Linear passt für die meisten Häuser; die Analyse zeigt, welches deine Daten am besten erklärt. Werte: `linear`, `polynomial`, `robust`, `segmented`, `sigmoid`. |
| `segmented_split_mode` | `auto` | Segment-Knickpunkt | auto = datenbasiert gefittet, fixed = fester HGT-Wert unten. Werte: `auto`, `fixed`. |
| `segmented_fixed_split` | 50 | Fester Knickpunkt | Nur wirksam bei Modus „fixed“. |
| `confidence_band_sigma` | 1,28 | Breite des Prognosebands | In Streuungseinheiten σ: 1,28 heißt, der Verbrauch liegt in 80 % der Jahre im Band; 1,64 wären 90 %. |
| `anomaly_threshold` | 2 | Anomalie-Schwelle | Ab welcher Abweichung (in Streuungseinheiten σ) ein Monat in der Analyse als auffällig gilt. Kleiner heißt empfindlicher. |

### Empfehlungen & Verteilung

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `recommendation_anomaly_sigma` | 2 | Empfehlung Anomalie-Schwelle | Dieselbe Art Schwelle für die Empfehlungen: erst ab dieser Abweichung entsteht ein Hinweis. |
| `recommendation_trend_pct_year` | 3 | Empfehlung Trend-Schwelle | Ab welchem Anstieg je Jahr die Empfehlungen einen steigenden Verbrauch melden. |
| `delivery_baseload_share` | 0,15 | Sockel-Anteil Verteilung | Anteil des Verbrauchs als wetterunabhängige Grundlast (Rest HGT-gewichtet). |

### CO₂-Preis *(v3.1.0)*

Der CO₂-Preis im Brennstoff (BEHG) — Hintergrund und Rechnung unter
[CO₂-Preis im Brennstoff](../verstehen/16-co2-preis.md). Nur in Ländern mit
CO₂-Preis wirksam, heute Deutschland.

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `co2_price_eur_t_years` | leer (`{}`) = Länderprofil | CO₂-Preis je Jahr | Eigene Jahreswerte in € je Tonne als Tabelle Jahr → €/t (Jahre 1990–2100, Werte 0–1000); sie gehen dem Länderprofil vor (Deutschland: 2021 25, 2022 30, 2023 30, 2024 45, 2025 55, 2026 60, 2027 65). Für ein Jahr ohne Wert gilt der letzte bekannte als Annahme — für 2028 also 65, bis das Umweltbundesamt den Durchschnitt der Versteigerungen vom 1. Juli bis 30. November 2027 veröffentlicht (§ 4 Abs. 1 Nr. 3, Abs. 2 CO2KostAufG). Über die API ein Objekt `{"2028": 70}` oder eine Liste `[{year, eur_t}]`. Der Preis für Fernwärme aus Anlagen im EU-ETS 1 ist keine Einstellung: Er hängt an der Angabe am Fernwärmevertrag. |
| `co2_price_scenario_eur_t` | leer (`null`) = aus | Szenario: CO₂-Preis | Vorbelegung des Felds „CO₂-Preis ab 2028 (€/t)“ der Prognose (0–1000 €/t): Die Prognose zeigt dann, was dieser Preis mehr kosten würde. Seit v3.15.0 rechnet auch die Werkstatt damit (Gas und Heizöl, in jedem Jahr ab dem Szenariojahr); dort ist es der Vorschlag für „CO₂-Preis im Szenario“. Leer = aus. |
| `co2_price_scenario_from` | 2028 | Szenario ab Jahr | Erstes Jahr, für das das Szenario gilt (2021–2100). 2028 startet der europäische Emissionshandel für Gebäude und Straßenverkehr (ETS2) und löst den nationalen Preis ab (Art. 2 VO (EU) 2026/667). |

## Haushalt → Gebäude

Adresse `#/household/building`.

### Gebäude & Effizienz

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `wohnflaeche_m2` | 100 | Wohnfläche | Beheizte Fläche. Danach rechnet die Effizienzkennzahl. Seit v3.1.0 auch Fläche für die CO₂-Stufe ([CO₂-Preis](../verstehen/16-co2-preis.md)); zur Miete geht die Wohnfläche aus dem Mietverhältnis vor. Seit v3.6.0 ordnet die Karte „Einordnung“ die Heizung erst ein, wenn die Fläche eingetragen ist (s. u.). |
| `baujahr` | leer | Baujahr | Jahr, in dem das Haus gebaut ist (1000 bis 2100). Seit v3.15.0 schlägt die Werkstatt daraus die Heizflächen vor: ab 1995 größere Heizkörper, ab 2009 Fußbodenheizung, sonst alte Heizkörper. Fehlt es, fragt die Werkstatt danach. Bis v3.14 ohne Wirkung. |
| `gebaeudetyp` | `efh` | Gebäudetyp | Mehrfamilienhaus heißt: ab drei Wohnungen. Werte: `efh` Ein-/Zweifamilienhaus, `rh` Reihenhaus, `mfh` Mehrfamilienhaus, `whg` Wohnung. Bestimmt die Bezugsfläche der energieausweis-nahen Kennzahl; die Vergleichswerte nennen ihn als Merkmal des Stromspiegels (`building`). Ist keiner gespeichert, setzt ihn der Einrichtungsassistent aus „Wie wohnst du?“ (Eigentumswohnung → `whg`, eigenes Haus → `efh`, v3.14.0). |
| `beheizter_keller` | aus | Beheizter Keller | Wohngebäude mit bis zu zwei Wohnungen (Ein-/Zweifamilienhaus, auch Reihenhaus) mit beheiztem Keller: Gebäudenutzfläche = 1,35 × Wohnfläche (sonst 1,2; § 82 Abs. 2 GModG, bis Juli 2026 GEG) — für die Kennzahl nach Energieausweis. Wirkt nur bei `gebaeudetyp` `efh` oder `rh`. |
| `warmwasser_dezentral` | aus | Warmwasser dezentral | Warmwasser über Durchlauferhitzer oder Boiler, nicht über die Heizung: Die Kennzahl nach Energieausweis erhält einen Zuschlag von 20 kWh/m²·a, ab 2027 von 16 kWh/m²·a (§ 82 GModG). |

### Angaben für Briefe *(v3.12.0)*

**Freiwillig.** Der Brief-Dialog füllt damit Absender und Lieferanschrift vor
([Brief schreiben](../anleitungen/brief-schreiben.md)). Die Angaben bleiben in
deinen Daten und in der Sicherung; **an eine KI gibt die App sie nie weiter**,
auch nicht mit dem Schalter für Kennnummern
([KI-Assistent → Datenschutz](../anleitungen/ki-assistent.md#sicherheit-und-datenschutz)). Je Zeile höchstens 60 Zeichen.

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `letter_sender_name` | leer | Name (Absender) | Eine Zeile; erste Zeile des Absenders, Unterschrift unter dem Brief. Leer: kein Absender, der Brief zeigt die Lücke `[…]`. |
| `letter_sender_address` | leer | Anschrift (Absender) | Bis zu vier Zeilen, etwa Straße und Hausnummer, dann Postleitzahl und Ort. Beginnt die letzte Zeile mit einer Postleitzahl, schlägt der Brief den Ort für „Ort, Datum“ vor. Steht nur im Brief, wenn auch ein Name da ist. |
| `letter_supply_address` | leer | Lieferanschrift (Verbrauchsstelle) | Eine Zeile; steht im Brief unter den Angaben zur Zuordnung als „Lieferanschrift“. |
| `letters_admin_only` | aus | Nur Verwalter ändern diese Angaben | *(v3.13.0)* Wirkt nur mit [Anmeldung](../anleitungen/benutzer.md): Dann ändern nur Verwalter Name, Anschrift und Lieferanschrift; Mitglieder sehen sie gesperrt, und der Brief-Dialog bietet ihnen „übernehmen“ nicht an (ein Brief mit anderem Absender geht trotzdem). Die Schnittstelle antwortet Mitgliedern dann mit `403`. Den Schalter stellt nur ein Verwalter. |

### Wohnen und Warmwasser *(v3.1.0)*

Wer zur Miete wohnt, bekommt unter Kosten die Seite „Mietverhältnis“; der
Energieträger bestimmt den CO₂-Wert der Heizwärme. Für Mieter Schritt für
Schritt: [Als Mieter](../anleitungen/mieter.md); die Rechnung:
[Heizwärme](../verstehen/15-waerme.md).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `wohnverhaeltnis` | `eigentum` | Ich wohne | „im Eigentum“ (`eigentum`) oder „zur Miete“ (`miete`). Zur Miete: Unter Kosten & Verträge erscheint die Seite „Mietverhältnis“ (Vorauszahlung, Hilfsrechnung, Nebenkostenabrechnungen), und Agenda und Kalender kennen die beiden Fristen der Nebenkostenabrechnung. In Deutschland teilt die App außerdem die CO₂-Kosten zwischen Mieter und Vermieter auf ([CO₂-Kosten teilen](../anleitungen/co2-aufteilung.md)). *(v3.15.1)* Die Werkstatt der Prognose beginnt mit „Miete“, solange du dort nichts anderes wählst. Im Eigentum ändert sich nichts. |
| `waerme_energietraeger` | leer | Heizwärme kommt aus | Für den CO₂-Wert der Verbrauchsart Heizwärme. Eine Näherung, denn gezählt wird die Wärme, nicht der Brennstoff. Werte: `gas`, `heizoel`, `pellets`, `fernwaerme`, `strom` (Wärmepumpe, Durchlauferhitzer) oder leer („keine Angabe“) — dann ist der CO₂-Wert 0. Gerechnet wird mit dem CO₂-Faktor dieses Energieträgers (Strom je Jahr). *(v3.14.0)* Nicht am Wärmemengenzähler einer Wärmepumpe (Rolle „Wärmemenge der Wärmepumpe“): Sein CO₂ steckt im Strom der Wärmepumpe, er zeigt 0. Der Einrichtungsassistent trägt die Antwort auf die Heizung ein (Wärmepumpe als `strom`), wenn hier nichts steht; „keine eigene“ lässt es leer. Bei Heizwärme mit Wärmezähler fragt er freiwillig „Womit wird die Wärme erzeugt?“ (nur solange hier nichts steht) und trägt die Antwort ein; „Weiß ich nicht“ (vorgewählt) lässt es leer. |
| `warmwasser_energietraeger` | leer | Warmwasser wird erwärmt mit | Womit das Warmwasser erwärmt wird: dieselben Werte und zusätzlich `waerme` („Heizwärme (zentral)“). Nur zur Information; die Rechnung ändert sich dadurch nicht. |
| `warmwasser_temp_c` | 60 | Warmwassertemperatur | Für die Wärme der Warmwasserzähler nach HeizkostenV § 9 Abs. 2: 2,5 kWh je m³ und Grad über 10 °C (30–90 °C). Unbekannt: 60 °C — dann ist 1 m³ Warmwasser 125 kWh. Wirkt nur auf Wasserzähler mit der Rolle „Warmwasser“. |

### Eigene Vergleichswerte *(v3.1.0)*

Für die Karte „Einordnung {Jahr}“ auf der Übersicht. Die App liefert keine
Tabellen aus Strom- oder Heizspiegel mit — deren Nutzung verlangt eine
Genehmigung —; du trägst die Werte ein, die dir etwa der Stromspiegel für
deinen Haushalt nennt. Leer = keine Einordnung
([API](api.md#einordnung-get-apibenchmarkscomparison-v310)). Seit v3.6.0
führt die Einladung auf der Karte („Vergleichswerte eintragen“) direkt hierher,
mit dem Feld im Fokus.

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `reference_strom_kwh` | leer (`null`) | Vergleichswert Haushaltsstrom | kWh im Jahr (0–100000), ohne Wärmepumpe und Wallbox. Die App stellt den Haushaltsstrom eines vollen Jahres daneben — alle Stromzähler ohne die Rollen Wärmepumpe und Wallbox — und nennt die Abweichung in %. |
| `reference_heat_kwh_m2` | leer (`null`) | Vergleichswert Heizung | kWh je m² Wohnfläche und Jahr (0–1000). Verglichen wird je Heizart, witterungsbereinigt, wo es das Heizmodell gibt. Der Heizspiegel rechnet mit dem ganzen Gebäude; für eine Wohnung ist das nur ein Anhaltspunkt. |
| `reference_source` | leer | Quelle | Text bis 120 Zeichen, etwa Titel und Jahrgang; steht unter der Einordnung. |
| `warmwasser_elektrisch` | aus | Warmwasser mit Strom | Durchlauferhitzer oder elektrischer Boiler. Der Stromspiegel unterscheidet danach; die App gibt die Angabe mit der Einordnung aus, rechnet aber nicht damit. |

### Wasser-Referenzwerte

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `wasser_personen_anzahl` | 2 | Anzahl der Personen | Für den Wasser-Spar-Index: Liter je Person und Tag im Vergleich zur Referenz. Seit v3.6.0 ordnet die Karte „Einordnung“ das Wasser erst ein, wenn die Zahl eingetragen ist (s. u.). Bis v3.7 hieß das Feld „Personen im Haushalt“; so heißt seit v3.9.0 die Karte mit den Namen für „Zuständig“. |
| `wasser_personen_referenz` | 122 | Referenz | BDEW 2024: 122 L je Person und Tag. Bestandsinstallationen behalten den früheren Standard 127, bis sie die neuen Werte übernehmen. |
| `wasser_sparindex_gut` | 100 | Spar-Index: gut bis | Index ≤ diesem Wert gilt als unauffällig. |
| `wasser_sparindex_warnung` | 150 | Spar-Index: Warnung ab | Index ≥ diesem Wert zeigt Sparpotenzial an. |

### Wohnfläche und Personen: eingetragen oder angenommen *(v3.6.0)*

Der Standard (100 m², 2 Personen) ist nur eine Annahme. Solange niemand die
Angabe eingetragen hat, steht das Feld **leer**, mit dem Standard als
Platzhalter und dem Satz „Noch nicht eingetragen …“; die Karte „Einordnung“
lädt dann zum Feld ein, statt mit dem Standard einzuordnen. Eingetragen ist
die Angabe, sobald sie gespeichert ist — auch wenn sie dem Standard gleicht
(trag 100 ein, wenn deine Wohnung 100 m² hat). Ein leer gespeichertes Feld
nimmt die Angabe zurück. Werte aus einer Sicherung oder einem Beispielhaushalt
gelten als eingetragen; wer die Seite schon einmal mit dem Wert gespeichert
hat, behält ihn. Effizienzklasse, CO₂-Stufe, Wasser-Spar-Index und
Jahresbericht rechnen bis zum Eintrag weiter mit dem Standard. Wo eine
angenommene Fläche einfließt — Effizienzklasse, CO₂-Kostenaufteilung für Mieter
(dort zählt zuerst die Fläche im Mietverhältnis) —, steht **„Angenommene
Wohnfläche 100 m² – bitte eintragen“** mit einem Link direkt zum Feld, im
Jahresbericht ein Satz dazu. Die API meldet
die offenen Angaben unter `assumed_keys` ([API](api.md#angenommene-angaben-assumed_keys-v360)).

**Geprüft beim Speichern *(v3.12.0)*:** <!-- doc-claim: household-limits -->
Die Wohnfläche ist eine Zahl von 0 bis 100.000 m², die Personenzahl eine ganze Zahl
von 0 bis 1.000; 0 heißt wie bisher „keine Angabe“. Ein Komma als Dezimaltrenner
geht auch über die API (**„120,5“ sind 120,5 m²**). Text wie „viel“, negative oder
größere Werte lehnt `PATCH /api/settings` mit `400` ab (`errors.settings.valueInvalid`).
Bis v3.11 kam jeder Wert durch: „120,5“ rechnete als 120 m² und galt zugleich als nicht
eingetragen. Was eine ältere Version so gespeichert hat, liest die App ehrlich: „120,5“
als 120,5 m², unlesbare oder negative Werte als nicht eingetragen. Dieselbe Prüfung auf
eine Zahl gilt für **alle Zahlen-Einstellungen** (etwa die Heizgrenze `hdd_base_temp`).

## Haushalt → Verbrauchsarten

Adresse `#/household/utilities`.

### Aktive Verbrauchsarten

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `active_utilities` | `gas, strom, wasser` | Aktive Verbrauchsarten | Welche Verbrauchsarten Menü und Auswertungen zeigen. Abgewählte behalten ihre Daten. Seit v3.1.0 gibt es neun; die neue Heizwärme (`waerme`) ist nicht standardmäßig aktiv — wer sie braucht, wählt sie hier. *(v3.14.0)* Eine Regel für Server und Oberfläche: nie gespeichert gilt die Vorgabe (Gas, Strom, Wasser), die `GET /api/settings` mitliefert; *(O6)* **eine leere Liste heißt „keine Art gewählt“** („Leer anfangen“), Arten mit Zählern bleiben dabei eingeschaltet (bis dahin hieß sie „alle Arten“). Bis v3.13 las der Assistent „Messkonzept“ eine leere Liste als „keine“ und schaltete beim Anlegen auf die Arten des Konzepts um. |

### Abrechnungszyklus

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `billing_cycle_anchor_gas` | `01-01` | Stichtag Gas: erster Tag der Abrechnungsperiode | Der **erste Tag** der Abrechnungsperiode als `MM-TT` (angezeigt `TT-MM`): `09-01` heißt 1.9. bis 31.8., `01-01` das Kalenderjahr. Die Saldo-Karte rechnet die erwartete Abrechnung bis zum Tag davor, dem letzten Tag der Periode. Seit v3.6.0 schneidet er auch die **Abrechnungsjahre** (Umschalter „Kalenderjahr · Abrechnungsjahr“ in Verbrauchsart, Übersicht und Analyse, Anhang im Jahresbericht, CSV je Periode). Erfasste Versorgerrechnungen gehen vor: Ihr Zeitraum gilt genau wie auf der Rechnung, der Stichtag füllt nur die Lücken davor, dazwischen und danach. Endet die letzte Rechnung nicht am Tag vor dem Stichtag, schlägt die Verbrauchsart den passenden Tag vor; ohne Rechnung *(v3.7.0)* den Beginn des Vertrags nach dem jüngsten Lieferantenwechsel, sonst den Tag, an dem mehrere Verträge beginnen. Schneidet ein Lieferantenwechsel kurz vor oder nach dem Stichtag weniger als 14 Tage ab, gehen sie in die Nachbarperiode auf *(v3.7.0)*. Ein 29.02. wirkt als 28.02. |
| `billing_cycle_anchor_strom` | `01-01` | Stichtag Strom: erster Tag der Abrechnungsperiode | wie Gas |
| `billing_cycle_anchor_wasser` | `01-01` | Stichtag Wasser: erster Tag der Abrechnungsperiode | wie Gas |
| `billing_cycle_anchor_fernwaerme` | `01-01` | Stichtag Fernwärme: erster Tag der Abrechnungsperiode | wie Gas |
| `billing_cycle_anchor_pv_einspeisung` | `01-01` | Stichtag PV-Einspeisung: erster Tag der Abrechnungsperiode | Erster Tag der Abrechnungsperiode der Einspeisevergütung (seit v2.13.0; vorher galt fest der 1. Januar). |

### Abschläge zählen (v3.13.0)

Haushalt → Verbrauchsarten, Karte „Abschläge zählen“, ab Erfahren. Eine Einstellung für alle Verträge mit
monatlichem Abschlag; ein Abschlag mit Terminen (alle zwei oder drei Monate, Termine laut Rechnung) zählt immer ganz
an seinem Tag. Rechnung und Beispiel: [Saldo bis heute](../verstehen/00-overview.md#10-saldo-bis-heute).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `advance_counting` | `pro_rata` | Abschlag zählen | `pro_rata` „Tagesanteilig (Standard)“: Beginnt oder endet ein Vertrag mitten im Monat, zählt der Abschlag dieses Monats nach den Vertragstagen, wie bis v3.12. `due_day` „Ganze Rate am Fälligkeitstag“: Jede monatliche Zeile des Abschlagsplans zählt eine ganze Rate an jedem Fälligkeitstag, der im Vertrag liegt (Beginn und Ende eingeschlossen), mit dem Betrag, der an diesem Tag gilt; auch der laufende Monat, die letzte Ablesung und ein Abrechnungsjahr, das mitten im Monat beginnt, zählen die Rate erst an ihrem Tag. Wer nach dem Rat aus v3.12.0 die volle Rate als Sonderzahlung gebucht hat, löscht sie nach dem Umschalten (sonst zählt sie doppelt). Andere Werte: `400` `errors.settings.valueInvalid`. Länderprofile setzen ihn nicht. |
| `advance_due_day` | 1 | Fälligkeitstag | Tag im Monat von 1 bis 31, ganzzahlig, für die Rechnung nur mit `due_day` wirksam; *(v3.15.0)* bei `pro_rata` nur der Tag der Abschläge im Kalender für Home Assistant (`GET /api/calendar`, als „angenommen“ gekennzeichnet), deshalb immer sichtbar; in kürzeren Monaten der letzte Tag (31 heißt im Februar der 28. bzw. 29.). Leer (`null`, `""`) gilt wieder der 1. Andere Werte: `400` `errors.settings.valueInvalid`. |

### Physikalische Konstanten

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `gas_conversion_factors` | 11,5 kWh/m³ (undatiert) | Gas-Umrechnungsfaktoren | Ein Eintrag je Brennwertperiode, wie auf der Gasrechnung: Gültig ab, Zustandszahl und Brennwert. Daraus rechnet die App den Faktor kWh/m³; ohne Aufschlüsselung trägst du den Faktor direkt ein. Der Eintrag ohne Datum gilt für alles vor dem ersten Stichtag. An jedem Stichtag teilt die App das Ableseintervall tagesgenau. Liste mit „Gültig ab“, Zustandszahl und Brennwert je Periode; ein Eintrag darf undatiert sein. Standard: undatiert 11,5 kWh/m³. |
| `gas_cv_unit` | `kwh` | Brennwert angeben in | Einheit, in der der Brennwert eingegeben wird: `kwh` (kWh/m³), `mj` (MJ/m³) oder `gj` (GJ/Smc). Gespeichert wird immer kWh/m³. |
| `hdd_base_temp` | 15 | Heizgrenze | Basistemperatur der Heizgradtage: Tage darunter zählen als Heiztage. *(v3.13.0)* Bis v3.12 hieß das Feld „HGT-Basistemperatur“. |

### Energieträger (Lieferung)

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `heizoel_kwh_per_l` | 10 | Heizöl Energiegehalt | Energie je Liter Heizöl (Heizwert, üblich 10 kWh/L). Rechnet Liter in kWh um. |
| `pellets_kwh_per_kg` | 4,8 | Pellets Energiegehalt | Energie je kg Pellets (üblich 4,8 kWh/kg). Rechnet kg in kWh um. |
| `tank_warn_pct` | 15 | Tank-Warnung ab | Unter diesem Füllstand wird der Tank gelb, unter der Hälfte davon rot, und „Zu tun“ schlägt eine Lieferung vor. |

### Photovoltaik *(v3.1.0)*

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `pv_assumed_self_consumption_pct` | leer (`null`) | Eigenverbrauch angenommen | Anteil der Erzeugung in % (0–100), den der Haushalt selbst nutzt — für ein Balkonkraftwerk ohne Einspeisezähler. Wirkt nur, wenn ein Erzeugungszähler als Balkonkraftwerk markiert ist und es keinen Einspeisezähler gibt: Dann ist der Eigenverbrauch Erzeugung × Anteil. Leer = keine Annahme, keine Quote ([PV](../verstehen/12-pv.md#8-balkonkraftwerk-v310)). |

### Flexibilität *(v3.7.0)*

Womit „Dein Hebel“ auf der Seite Flexibilität rechnet, wo nichts gemessen ist.
Ein leeres Feld heißt **Beispielwert** (der Standard); was du einträgst — auch
derselbe Wert —, nennen Seite und Jahresbericht **eigener Wert**. Leeren nimmt
die Angabe zurück. Die Felder bleiben leer mit dem Beispielwert als Platzhalter,
solange nichts eingetragen ist (`example_keys` in `GET /api/settings`).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `flex_heat_pump_share_pct` | 30 | Wärmepumpe: verschiebbarer Anteil | Anteil des Tagesverbrauchs der Wärmepumpe in % (0–100), den Gebäude und Pufferspeicher in andere Stunden verschieben lassen. |
| `flex_washer_cycles_per_week` | 4 | Waschmaschine: Gänge je Woche | 0–21; 0 = kein solches Gerät, der Hebel entfällt. |
| `flex_washer_kwh_per_cycle` | 0,9 | Waschmaschine: kWh je Gang | 0–5 kWh. |
| `flex_dishwasher_cycles_per_week` | 5 | Spülmaschine: Gänge je Woche | 0–21; 0 = kein solches Gerät. |
| `flex_dishwasher_kwh_per_cycle` | 1,0 | Spülmaschine: kWh je Gang | 0–5 kWh. |
| `flex_ev_plugged_from` | leer (`null`) | Auto ohne evcc: angesteckt ab | Volle Stunde 0–23. Zusammen mit `flex_ev_plugged_until` die Steckzeit des Autos, wenn es keine Ladevorgänge aus evcc gibt: Verschoben wird nur in dieser Zeit. Leer = am Ladetag den ganzen Tag bereit (Beispielwert). Mit Ladevorgängen aus evcc zählen deren Steckzeiten. |
| `flex_ev_plugged_until` | leer (`null`) | Auto ohne evcc: angesteckt bis | Volle Stunde 0–23; liegt sie vor „ab“, geht die Zeit über Mitternacht (18 bis 7 = abends bis morgens). Gleich „ab“ = kein Fenster. |

## Verbindungen → Post und Fotos auslesen

Adresse `#/connections/reading`. Eine Karte „Auslesen“ für beide Wege, mit dem Umschalter **Lokal | Cloud**.

### Texterkennung im Heimnetz *(v3.1.0)*

Liest den Zählerstand aus einem Foto über einen eigenen Dienst wie Ollama oder
LM Studio — nur im eigenen Netz. Einrichtung:
[Texterkennung im Heimnetz](../anleitungen/texterkennung.md). Adresse und
Schnittstelle teilt die Texterkennung mit dem Posteingang; seit v3.7.0 stehen
sie deshalb nur einmal, in der Karte „Auslesen“ unter „Lokal“. Die Karte
„Texterkennung im Heimnetz“ zeigt Bildmodell und Zeitlimit.

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `ocr_endpoint` | leer | Auslesen → Lokal: Adresse des Dienstes | Basisadresse mit `http://` oder `https://`, etwa `http://192.168.178.20:11434` (Ollama) oder `http://192.168.178.20:1234/v1` (LM Studio); den Pfad hängt die App an. Leer = aus, die App baut keine Verbindung auf. Jede Adresse, auf die der Name zeigt, muss im eigenen Netz liegen, sonst lehnt die Texterkennung ab. Seit v3.2.0 nur Verwalter. |
| `ocr_api` | `ollama` | Auslesen → Lokal: Schnittstelle | `ollama` (`/api/chat`) oder `openai` — OpenAI-kompatibel (`/v1/chat/completions`), etwa LM Studio oder LocalAI. |
| `ocr_model` | leer | Modell | Name eines Bildmodells, wie der Dienst es kennt, etwa `qwen2.5vl`, `llama3.2-vision` oder `minicpm-v` (höchstens 200 Zeichen). |
| `ocr_timeout_s` | 30 | Zeitlimit | Sekunden, die der Server auf die Antwort wartet (5–300). Auf einem NAS ohne Grafikkarte brauchen Bildmodelle oft 20 bis 60 Sekunden. Im Docker-Image wartet nginx seit v3.1.0 bis zu 310 Sekunden, das ganze Zeitlimit läuft also durch; hinter einem eigenen Webserver oder Reverse-Proxy gilt dessen Grenze. |

### Posteingang *(v3.7.0)*

Liest Versorgerpost im Posteingang aus — lokal über den Dienst der
Texterkennung (Adresse und Schnittstelle wie oben), mit einem Textmodell. Alles
dazu steht in **einer** Karte, „Auslesen“ (Verbindungen → Post und Fotos auslesen), mit dem
Umschalter **Lokal | Cloud** und einer eigenen Taste „Speichern“; „Lokal“ zeigt
Adresse, Schnittstelle, Textmodell, Zeitlimit und „Verbindung prüfen“
(`GET /api/inbox/local/check`, nur Verwalter). Einrichtung:
[Posteingang → Auslesen einrichten](../anleitungen/posteingang.md#auslesen-einrichten).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `inbox_provider` | `local` | Auslesen → Lokal \| Cloud | Wer ausliest — die eine Stelle dafür ist der Umschalter der Karte „Auslesen“: `local` = der Dienst der Texterkennung im Heimnetz, `anthropic` oder `openai` = ein Cloud-Dienst ([Auslesen in der Cloud](#posteingang-auslesen-in-der-cloud-v370)). Einen Cloud-Dienst nimmt der Server nur an, solange das Auslesen in der Cloud für genau ihn eingeschaltet ist und ein Schlüssel da ist. Speichern auf „Cloud“ setzt den Wert auf den Dienst, sobald er bereit ist, Speichern auf „Lokal“ auf `local`; Ausschalten stellt zurück auf `local`. Vor jedem Auslesen in der Cloud fragt die App, ob das Dokument dorthin darf. Nur Verwalter. |
| `inbox_model` | `qwen3.8` | Auslesen → Lokal: Textmodell | Name eines Textmodells, wie der Dienst es kennt (höchstens 200 Zeichen; leer = `qwen3.8`). Empfohlen: `qwen3.8`, braucht rund 18 GB Arbeitsspeicher. |
| `inbox_timeout_s` | 300 | Auslesen → Lokal: Zeitlimit je Schritt | Sekunden je Schritt (Art erkennen, Felder lesen), 30–300. Jeder Schritt ist eine eigene Anfrage und bleibt so unter den 310 Sekunden, die nginx im Docker-Image wartet. |

### Posteingang: Auslesen in der Cloud *(v3.7.0)*

Ein Opt-in für den Posteingang: Ein Cloud-Dienst liest die Post vom Versorger
aus, wenn im Haus kein starker Rechner steht. Aus, bis ein Verwalter es
einschaltet; vor jedem Auslesen nennt die App den Dienst. **Experimentell:**
Alle Cloud-Wege, auch Claude, sind noch nicht mit echten Rückmeldungen geprüft;
Karte und Rückfrage sagen das. Die Cloud-Seite der Karte „Auslesen“
(Verbindungen → Post und Fotos auslesen) speichert über `PATCH /api/inbox/cloud`
([API](api.md#get-apiinboxcloud--patch-apiinboxcloud-v370)).
Einrichtung: [In der Cloud auslesen](../anleitungen/posteingang.md#in-der-cloud-auslesen).

**Voreinstellungen** *(Karte „Auslesen“)*: Claude (Anthropic), OpenAI
(`https://api.openai.com/v1`), Mistral (`https://api.mistral.ai/v1`), OpenRouter
(`https://openrouter.ai/api/v1`), Google Gemini
(`https://generativelanguage.googleapis.com/v1beta/openai`) und „Eigene
Adresse“. Sie sind keine eigene Einstellung: Sie füllen nur
`inbox_cloud_provider` und `inbox_cloud_endpoint`; welche gilt, folgt aus diesen
beiden. Eine andere Adresse ist „Eigene Adresse“. Die **Modellliste** lädt die
Karte nach dem Speichern des Schlüssels über `GET /api/inbox/cloud/models` (nur
Verwalter; der Schlüssel bleibt auf dem Server); schlägt das fehl, bleibt das
Feld frei.

Der **API-Schlüssel ist kein Einstellungsschlüssel**: Er steht in einer eigenen
Datei auf dem Server (`inbox_cloud_key.json`, nur für den Webserver lesbar),
nie in `settings.json`, nie in `GET /api/settings` und nie in der Sicherung. Beim
OpenAI-kompatiblen Weg gehört er zum Host der Adresse: Wer die Voreinstellung
wechselt, schickt den bisherigen Schlüssel nicht an den neuen Dienst; beim
Zurückstellen ist er noch da.

Wer ausliest, bestimmt `inbox_provider` ([Posteingang](#posteingang-v370)), also
der Umschalter der Karte; die Schlüssel hier richten den Cloud-Dienst ein.

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `inbox_cloud_enabled` | aus | Auslesen → Cloud: Eingeschaltet | Der Schalter des Opt-ins. Aus = kein Dokument verlässt das Heimnetz. Einschalten geht über die Karte nur mit Schlüssel (bei OpenAI-kompatibel auch mit Adresse und Modell). Nur Verwalter. |
| `inbox_cloud_provider` | `anthropic` | Auslesen → Cloud: Anbieter | `anthropic` — Claude (Anthropic), das PDF geht mit, die Belegstelle kommt samt Seite vom Dienst — oder `openai`, ein OpenAI-kompatibler Dienst (OpenAI, Mistral, OpenRouter, Google Gemini oder eigene Adresse), der nur den Text des Dokuments bekommt. Nur Verwalter. |
| `inbox_cloud_endpoint` | leer | Auslesen → Cloud: Anbieter bzw. Adresse | Nur bei `openai`: Basisadresse mit `https://` bis zur Versionsstufe, etwa `https://api.example.com/v1`; die App hängt `/chat/completions` an (ohne Versionsstufe wie bisher `/v1/chat/completions`). Die Voreinstellungen tragen ihre Adresse ein. Nie eine Adresse im Heimnetz (Gegenstück zu `ocr_endpoint`); geprüft beim Speichern und bei jedem Aufruf nach der Namensauflösung. Nur Verwalter. |
| `inbox_cloud_model` | leer | Auslesen → Cloud: Modell | Aus der Liste des Dienstes oder von Hand. Leer = Standard des Anbieters (`claude-opus-5-5` bei Claude, der einzige fest eingebaute Name); bei `openai` Pflicht. Buchstaben, Ziffern und `. _ : / @ + -`, höchstens 200 Zeichen. Wechselt der Anbieter oder der Dienst hinter der Adresse, wird das Modell geleert. Nur Verwalter. |
| `inbox_cloud_timeout_s` | 120 | Auslesen → Cloud: Zeitlimit | Sekunden, die der Server auf den Cloud-Dienst wartet (10–600). Hinter einem eigenen Webserver oder Reverse-Proxy gilt dessen Grenze; im Docker-Image wartet nginx beim Erkennen und Auslesen bis zu 660 Sekunden *(v3.7.0)*. |

## Verbindungen → Benachrichtigungen

Adresse `#/connections/homeassistant/notifications`.

### Benachrichtigungen an Home Assistant *(v3.9.0)*

Verbindungen → Benachrichtigungen.
Webhook-ID und Token stehen nicht hier, sondern in einer eigenen Datei auf dem
Server (nicht in der Sicherung, nie im Browser). Wann was gesendet wird:
[Home Assistant, Schritt 6](../anleitungen/home-assistant.md#schritt-6--benachrichtigungen-an-home-assistant-v390).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `ha_notify_enabled` | aus | Benachrichtigungen senden | Der Schalter. Aus = nichts geht an Home Assistant. Einschalten geht nur mit vollständigem Ziel. Nur Verwalter. |
| `ha_notify_target` | `supervisor` | Wohin? | `supervisor` (App in Home Assistant, ohne Einrichtung), `webhook` oder `token` (Adresse und Token). Nur Verwalter. |
| `ha_notify_url` | leer | Adresse von Home Assistant | Für Webhook und Token, ohne Pfad, etwa `http://192.168.178.10:8123`. Im Heimnetz `http://` oder `https://`, eine Adresse außerhalb nur mit `https://`. Nur Verwalter. |
| `ha_notify_service` | `persistent_notification.create` | Aktion in Home Assistant | Für Supervisor und Token: `persistent_notification.create` oder `notify.<name>` (etwa `notify.mobile_app_…`). Nur Verwalter. |
| `ha_notify_events` | alle | Was melden? | Teilmenge von `reminder` (Termine), `deadline` (Fristen und weitere Punkte aus „Zu tun“), `warning` (Warnungen), `document` (neue Dokumente im Posteingang). |
| `ha_notify_hour` | `8` | Tägliche Prüfung ab | Stunde (0 bis 23), ab der die tägliche Prüfung läuft, mit der ersten Anfrage danach. |

## Verbindungen → evcc

Adresse `#/connections/evcc`.

### evcc im Heimnetz *(v3.2.0)*

Holt die Ladevorgänge der Wallbox direkt aus evcc, wenn du in der
Wallbox-Ansicht auf „Von evcc abrufen“ tippst. Die CSV-Datei aus evcc geht
immer, auch ohne diesen Schlüssel. Einrichtung:
[Ladevorgänge aus evcc](../anleitungen/evcc.md).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `evcc_endpoint` | leer | Adresse von evcc | Basisadresse mit `http://` oder `https://`, unter der du evcc im Browser öffnest, etwa `http://192.168.178.30:7070` oder `http://evcc.local:7070`; die App hängt `/api/sessions` an. Leer = aus, die App baut keine Verbindung auf. Jede Adresse, auf die der Name zeigt, muss im eigenen Netz liegen, sonst lehnt der Abruf ab (wie bei der Texterkennung). Nur Verwalter. |

## Verbindungen → Wetterdaten

Adresse `#/connections/weather`.

### Standort und Abgleich

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `location_name` | `Leipzig Zentrum` | Ortsname | Name des Standorts, für die Anzeige. Unter Verbindungen → Wetterdaten per Ortssuche gesetzt. **Ändern nur Verwalter** *(v3.12.0)*. Höchstens 120 Zeichen *(v3.13.0)*. |
| `latitude` | 51,3397 | Breitengrad | Breitengrad für Temperaturen und Klimanormal (an Open-Meteo gerundet auf zwei Nachkommastellen, rund 1 km). **Ändern nur Verwalter** *(v3.12.0)*. |
| `longitude` | 12,3731 | Längengrad | Längengrad, wie Breitengrad. **Ändern nur Verwalter** *(v3.12.0)*. |
| `weather_auto_fill` | an | Wetter automatisch füllen | Holt beim Öffnen der App höchstens einmal täglich Temperaturen von Open-Meteo (Standort auf rund 1 km gerundet). Nach einem Fehler fragt die App frühestens eine Stunde später wieder, nach zu vielen Anfragen erst zur angezeigten Uhrzeit. **Ändern nur Verwalter** *(v3.12.0)*. |

**Zu viele Anfragen und Jahresstücke** *(v3.14.0)*: Open-Meteo begrenzt die Abrufe je Internetanschluss. Mehrere
Installationen hinter einem Anschluss teilen sich die Grenze.
- **Meldet Open-Meteo zu viele Anfragen** (HTTP 429), wartet der Abgleich bis zu der Zeit, die Open-Meteo nennt
  (höchstens 24 Stunden), sonst bis zur nächsten vollen Stunde. Bis dahin fragt die App nicht, auch nicht auf
  „Open-Meteo synchronisieren“. Der Knopf zeigt dann „Nächster Versuch um …“, die Uhrzeit in der Zeitzone der
  Installation; dieselbe Angabe steht in der Liste Verbindungen unter „Wetter“.
- **Nach einem anderen Fehler** (Netz, HTTP-Fehler) wartet nur der automatische Abgleich: eine Stunde, bei jedem
  weiteren Fehler in Folge doppelt so lang, höchstens einen Tag. Der Knopf fragt sofort.
- **Das Archiv kommt in Stücken je Kalenderjahr**, höchstens 20 Jahresstücke je Abgleich, nur für Tage ohne Messwert
  oder ohne Einstrahlung. Nach einem Fehler macht der nächste Abgleich beim nächsten Stück weiter. Ein Tag, der später
  per CSV dazukommt, bekommt seine Einstrahlung beim nächsten Abgleich mit einem Abruf nur für ihn.
- **Fehlt einem gespeicherten Klimanormal nur die Einstrahlung**, kommt der Nachtrag ebenso in Jahresstücken über
  mehrere Abgleiche. Bis dahin rechnet die App mit dem Normal ohne Einstrahlung. Ein neues Normal bleibt ein Abruf.

**Wetterabruf fest abschalten** *(v3.14.0)*: Die Umgebungsvariable `ET_WEATHER=off`
([Docker](../betrieb/docker.md#konfiguration-über-umgebungsvariablen)) sperrt jeden Abruf bei Open-Meteo, auch wenn
„Wetter automatisch füllen“ an ist.
- „Open-Meteo synchronisieren“ meldet dann, dass der Abruf abgeschaltet ist, ohne Fehler, und schreibt nichts.
- Die Ortssuche zeigt grau den Hinweis
  „Der Wetterabruf ist auf diesem Server abgeschaltet (ET_WEATHER=off), auch die Ortssuche. Breiten- und Längengrad trägst du von Hand ein.“
- Temperaturen kommen nur aus einer CSV-Datei oder von Hand.

## Verbindungen → Sicherheit im Heimnetz

Adresse `#/connections/homenet`.

### Verbindungen im Heimnetz *(v3.10.0)*

Verbindungen → Sicherheit im Heimnetz. Für Home Assistant,
Texterkennung, das Auslesen im Heimnetz und evcc über `https://` mit selbst
ausgestellten Zertifikaten ([#36](https://github.com/Bingerminger/energietracker/issues/36)). Die
Cloud-Dienste und die öffentlichen Dienste (Wetter, Börsenpreise,
Update-Hinweis) prüfen weiter nur gegen die Stammzertifikate des Systems.
Anleitung: [Home Assistant, HTTPS mit eigenem Zertifikat](../anleitungen/home-assistant.md#https-mit-eigenem-zertifikat-v3100).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `home_ca_pem` | leer | Eigenes Stammzertifikat (PEM) | Das Stammzertifikat, mit dem du deine Zertifikate selbst ausstellst, als PEM-Text (`-----BEGIN CERTIFICATE-----` …), auch mehrere. Es gilt **zusätzlich** zu den Stammzertifikaten des Systems und zur Datei aus `ET_CA_FILE`; die Prüfung bleibt an. Gespeichert werden nur die Zertifikate selbst; ein privater Schlüssel oder ein unlesbarer Block wird abgelehnt (`errors.settings.caPrivateKey`, `errors.settings.caInvalid`). Ein Zertifikat ist kein Geheimnis, es steht in der Sicherung. Nur Verwalter. |
| `home_tls_insecure` | aus | Zertifikat im Heimnetz nicht prüfen | Notlösung: Verbindungen zu Adressen im Heimnetz prüfen das Zertifikat nicht (weder Aussteller noch Namen). Ohne Prüfung kann mitlesen, wer sich im Netz dazwischenhängt, auch den Token für Home Assistant. Entschieden wird an der Adresse, mit der die App verbindet (nach der Namensauflösung): Heimnetz sind 127.0.0.0/8, 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 100.64.0.0/10, `::1` und `fc00::/7`. Für jede andere Adresse wirkungslos. Nur Verwalter. |

## Verbindungen → KI-Assistenten

Adresse `#/connections/ai`.

### KI-Assistenten (MCP) *(v3.12.0)*

Verbindungen → KI-Assistenten. Ein KI-Assistent (etwa in VS
Code, Cursor, LM Studio, Open WebUI) liest über `POST /api/mcp` mit; dafür
braucht er immer einen API-Schlüssel mit Bereich `mcp` (lesen) oder
`mcp_write` (lesen und vorschlagen), auch ohne Anmeldung. Die Umgebungsvariable
`ET_MCP=off` sperrt die Schnittstelle fest, auch wenn der Schalter an ist.
Webseiten im Browser haben keinen Zugriff; dafür gibt es keine Einstellung.
Die Grenzen der Ratenbegrenzung sind fest.
Schnittstelle: [API, KI-Schnittstelle](api.md#ki-schnittstelle-mcp-v3120).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `mcp_enabled` | aus | KI-Schnittstelle einschalten | Der Schalter. Aus = `/api/mcp` antwortet mit `403` und sagt, wo man einschaltet. Ein Wahrheitswert; ein Text wie `"false"` oder `"off"` gilt als aus, Unlesbares wird abgelehnt (`errors.settings.valueInvalid`). Ebenso bei den beiden Schaltern unten. Nur Verwalter. |
| `mcp_share_identifiers` | aus | Kennnummern an die KI geben | Zählernummer, Markt- und Messlokation, Kunden-, Vertrags- und Rechnungsnummer (an Vertrag und Rechnung wie aus Dokumenten des Posteingangs), aus Dokumenten auch das Aktenzeichen, erscheinen nur mit diesem Schalter in den Antworten an die KI, freier Text davon unter `untrusted`. Ohne ihn fehlt das Feld (`withheld`), und die App ersetzt bekannte Nummern (des Dokuments und des Haushalts) in allem, was aus Dokumenten stammt: Zitate, Textwerte, Dateinamen; ein Zitat, das danach noch eine unbekannte lange Nummer trägt, fällt weg. Was die KI selbst aus einem Original liest, kann die App nicht zurückhalten. Nur Verwalter. |
| `mcp_share_documents` | aus | Originale an die KI geben | Original-PDFs aus dem Posteingang (bis 5 MB) nur mit diesem Schalter; ohne ihn nennt das Dokument keine Adresse dafür. Nur Verwalter. |
| `mcp_apply_in_app` | an | Übernahme nur in der App bestätigen | Sicherheitsschalter. An: `apply_proposal` schreibt nichts und antwortet mit `status: awaiting_confirmation`; die Person bestätigt unter Offene Vorschläge mit „Übernehmen“, der Vorschlag gilt 24 Stunden. Aus: `apply_proposal` schreibt, der Vorschlag gilt 15 Minuten, geschützt nur durch die Nachfrage des KI-Programms, die der Server nicht prüfen kann. Nur Verwalter. |

**In der App** *(Karte „KI-Assistenten (MCP)“, nur Verwalter)*: Die drei Schalter
speichern sofort, ohne Speicherleiste; scheitert das Speichern, springt das
Kästchen zurück. Den Stand liest die Karte über `GET /api/mcp/status`. Sperrt
`ET_MCP=off` die Schnittstelle, steht oben „Gesperrt“, der Schalter
„KI-Schnittstelle einschalten“ lässt sich nicht bedienen, und die Karte „KI-Assistent
verbinden“ entfällt. Schlüssel mit Bereich `mcp` („KI lesen“) oder `mcp_write`
(„KI lesen und vorschlagen“) legt die Karte selbst an; sie stehen auch in der
Liste unter Verbindungen → Schlüssel → „API-Schlüssel für Skripte“, dort mit derselben
Beschriftung. Die Oberfläche zeigt keine Ursprungsliste für Webseiten
([Ansichten, Einstellungen](ansichten.md#11-einstellungen)).

## Zu tun → Verlauf

Adresse `#/todo/history`.

### Verlauf erledigter Hinweise *(v3.4.0)*

Nicht unter Einstellungen, sondern unter **Zu tun → Verlauf → „Verlauf
verwalten“** — dort, wo der Verlauf steht
([Hinweise erledigen](../anleitungen/hinweise-erledigen.md)).

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `activity_keep_months` | 60 | Aufbewahren (Monate, 0 = unbegrenzt) | Einträge im Verlauf, die länger her sind (Tag des Erledigens), fallen beim nächsten Eintrag heraus; ihre Belege werden frei. 0–1200, `0` = unbegrenzt. Nur Verwalter. |

## Nur über die API

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `efficiency_class_thresholds` | A+ … G | — | Obergrenzen der Effizienzklassen in kWh/m²·a (je einschließlich): A+ 30, A 50, B 75, C 100, D 130, E 160, F 200, G 250, darüber H. Nur über die API änderbar. |

## Veraltet — entfallen mit v3.0.0

| Schlüssel | Standard | In der App | Wirkung |
|---|---|---|---|
| `min_temp_days_forecast` | 20 | — | Veraltet (v2.9.0), ohne Wirkung — ersetzt durch die Regel, dass für 90 % der Verbrauchstage eines Monats Temperaturen vorliegen müssen. |
| `billing_cycle_anchor_heizoel` | `01-01` | — | Veraltet (v2.13.0), ohne Wirkung: Heizöl hat keine Abschläge und damit keinen Saldo bis zum Stichtag. |
| `billing_cycle_anchor_pellets` | `01-01` | — | Veraltet (v2.13.0), ohne Wirkung, wie Heizöl. |

---

[← Kompendium-Index](../README.md)
