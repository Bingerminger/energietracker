# API-Referenz

**Deutsch** · [English](../en/referenz/api.md)

[← Architektur](../entwicklung/architektur.md) · [Kompendium-Index](../README.md)

Alle Endpunkte unter `/api/…`. Antwort-Hülle einheitlich:

```json
{ "success": true,  "data": … }
{ "success": false, "error": "Meldung in der Sprache der Anfrage", "code": "errors.reading.dateInvalid" }
```

*(v3.13.0)* <!-- doc-claim: error-detail --> **Feld und Grenze maschinenlesbar:**
Eine Meldung zu einer Eingabe, die ein Feld nennt, trägt ihre Angaben auch als
`detail`, Grenzen und Längen als Zahl, etwa
`errors.common.tooLong` mit `detail {field, max, length}` und
`errors.common.numberOutOfRange` mit `detail {field, value, min, max}`
(ebenso `boolExpected`, `textExpected`, `dateOutOfRange`, `valueInvalid` …).
Bis v3.12 standen sie nur im übersetzten Satz. Ein Zählerstand oder
Anfangsstand über 10¹² meldet `numberOutOfRange` mit der Grenze, nicht mehr
„eine Zahl ab 0“. <!-- /doc-claim -->

*(v3.14.0)* <!-- doc-claim: too-long-label --> **Das Feld mit seiner Bezeichnung:** Der Satz
von `errors.common.tooLong` nennt das Feld so, wie es im Formular heißt, in der Sprache der
Anfrage: „„Notiz“ ist zu lang: 501 Zeichen, erlaubt sind höchstens 500.“ Ein Feld ohne
Bezeichnung bekommt einen Satz ohne Feldnamen: „Der Text ist zu lang: 201 Zeichen, erlaubt
sind höchstens 200.“ Code, Status und `detail` bleiben; `detail.field` ist weiter der
technische Schlüssel (`note`). Bis v3.13 nannte der Satz den Schlüssel („„note“ ist zu
lang …“). <!-- /doc-claim -->

*(v3.13.0)* <!-- doc-claim: number-text --> **Zahlen als Text** liest jeder
Schreibweg und das Einspielen einer Sicherung nach der Regel ihrer Art:

- **Zählerstände** (Ablesung, Anfangsstand, Zählertausch, Ingest, Stände in der
  Sicherung): Punkt als Dezimaltrenner, „12.5“. **„12,5“ ist `400`**
  (`errors.reading.counterInvalid`, die Meldung nennt den Punkt), wie seit
  v2.5.3: Ein Komma kann ein Tausendertrenner sein, und ein Stand, der still um
  den Faktor 1000 danebenliegt, wäre schlimmer als ein lautes `400`.
- **Preise, Beträge, Einstellungen, Temperaturen** (Preis je Ablesung, Preise und
  Beträge am Vertrag, Auszahlung, Einstellungen, Temperaturen): Komma oder Punkt
  als Dezimaltrenner, „12,5“ ist 12,5 (bis v3.12 am Vertragspreis, an den
  Einstellungen mit festem Bereich und an Temperaturen `400`). „2.405,5“ und
  „2,405.5“ sind mehrdeutig und `400`.
- **Mengen je Zeitraum** und einige weitere Felder (Posten und Werte einer
  Rechnung, Mietabrechnung, Fernwärme- und Börsenwerte am Vertrag, Steuersatz am
  Preis, Angaben am Zähler) lesen wie der CSV-Import auch Tausendertrenner,
  unverändert seit v3.12. <!-- /doc-claim -->

`{utility}` ist eine von: `gas`, `strom`, `wasser`, `fernwaerme`,
`heizoel`, `pellets`, `pv_einspeisung`, `pv_erzeugung` und seit v3.1.0
`waerme` (Heizwärme). Stand: **234 Routen**,
v3.15.0 — `ReleaseConsistencyTest` prüft, dass jede registrierte Route in der
Tabelle unten steht (DE und EN).

> Ausführliche Request-/Response-Beispiele für die meistgenutzten Endpunkte
> stehen in [`docs/API.md`](api-beispiele.md). Maßgeblich für Pfade und Felder ist
> **dieses** Dokument.

### Statuscodes aller Endpunkte

| Code | Wann |
|------|------|
| `400` | Ungültige Eingabe. Seit v2.5.3 auf allen Schreibpfaden: ein Datum, das kein Kalenderdatum ist (`2026-02-30`, Text), oder ein Betrag/Zählerstand, der keine Zahl ist. Bis v2.5.2 wurde beides gespeichert. Seit v2.6.0 auch Abfrageparameter außerhalb ihres Bereichs (Prognose, Jahresbericht, Temperatur-Sync). *(v3.1.0)* Beleg mit falschem Inhalt, zu groß oder Speicher voll (`errors.attachment.*`) — auch ein Upload über der PHP-Grenze `post_max_size`, dann mit dieser Grenze in der Meldung (`errors.attachment.size`; unter `php -S` ab PHP 8.6 stattdessen `413` des Servers, s. dort); Texterkennung nicht eingetragen oder nicht im Heimnetz (`errors.ocr.off`, `errors.ocr.notLocal`); Zählerstand auf einem Zähler mit Verbrauch je Zeitraum (`errors.reading.periodMeter`), sich überschneidende Zeiträume (`errors.period.overlap`), Fehler im Mietverhältnis (`errors.tenancy.*`); ungültiges Jahr beim CO₂-Preis (`errors.co2.yearInvalid`), Fehler in einer Versorgerrechnung (`errors.bill.periodInvalid`, `…amountInvalid`, `…noResult`, `…noContract`), Rechnungsprüfung für eine Art ohne Prüfung (`errors.billCheck.unsupportedUtility`), ungültige Markt- oder Messlokations-ID (`errors.meter.maloInvalid`, `…meloInvalid`), Leistungspreis ohne Anschlussleistung (`errors.contract.capacityMissing`), Zähler löschen, an dem noch Zeiträume oder Rechnungen hängen (`errors.meter.hasPeriods`, `…hasBills`); Gruppenvertrag auf eine ungeeignete Gruppe oder mit Preisen für Fremde (`errors.contract.targetInvalid`), ein Mitglied mit eigenem Vertrag im selben Zeitraum (`errors.contract.groupMemberOverlap`), Gruppe mit Verträgen löschen (`errors.meter.groupHasContracts`), dynamischer Tarif als echter Vertrag oder nicht bei Strom (`errors.contract.dynamicShadowOnly`), unbekanntes Preismodell (`errors.contract.priceModelInvalid`), Monatspreise ohne lesbare Zeile oder für Wasser und Einspeisung (`errors.contract.priceImportEmpty`, `…priceImportUnsupported`), Börsenpreise ohne Werte (`errors.marketPrices.noRows`), Ladestrom-Nachweis ohne zahlenden Vertrag, ohne Pauschale oder mit ungültigen Parametern (`errors.evReport.*`), ungültiges Jahr der Wärmepumpe (`errors.heatPump.yearInvalid`), Verknüpfung mit einem Stromzähler ohne Rolle Wärmepumpe (`errors.meter.heatPumpLinkInvalid`), ungültige PV-Angabe am Zähler (`errors.meter.valueInvalid`), Zeitreihe mit unpassender Zuordnung oder ohne Anfangsstand (`errors.import.mappingInvalid`, `…anchorMissing`) — alle v3.1.0. *(v3.2.0)* Unbekannter Beispielhaushalt (`errors.demo.personaUnknown`); Name einer Person leer oder zu lang, unbekannte Rolle, die eigene Person löschen (`errors.users.nameInvalid`, `…roleInvalid`, `…notSelf`), eigene Einstellungen ohne angemeldete Person, Passwort einer Person vom Proxy (`errors.users.noUser`, `…proxyNoPassword`); evcc nicht eingetragen oder nicht im Heimnetz, keine abgeschlossenen Ladevorgänge, CSV ohne die nötigen Spalten, unbekannte Wahl für die Zählerstände, Zählerstände mehrerer Ladepunkte (`errors.evcc.off`, `…notLocal`, `…noSessions`, `…columns`, `…countersInvalid`, `…loadpointNeeded`). *(v3.3.0)* Ungültige Zeitfenster für § 14a Modul 3 am Stromvertrag (`errors.contract.gridTouInvalid`), ein Zeitstempel beim Ingest ohne Zeitzone oder in anderer Form als ISO 8601 (`errors.ingest.timestampFormat`), ein Jahr außerhalb 2018–2100 bei der Flexibilität und beim Abruf der Viertelstundenpreise (`errors.flexibility.yearInvalid`). *(v3.4.0)* Eine Hostliste, die den Namen der Anfrage nicht enthält (`errors.settings.hostNotListed`); eine selbst gewählte Geräte-ID außerhalb von Buchstaben, Ziffern, `_` und `-` (`errors.meter.idInvalid`); eine Sicherung mit Kennungen aus Steuerzeichen, Anführungszeichen, spitzen Klammern oder Backslash (Problem `unsafe_id:<feld>` in `detail.problems`). *(v3.4.0, F1024)* Erledigt-Tag kein Kalendertag oder in der Zukunft (`errors.activity.dateInvalid`), Notiz über 500 Zeichen (`errors.activity.noteInvalid`, seit v3.14.0 `errors.common.tooLong`), unbekannter Beleg (`errors.attachment.notFound`). *(v3.5.0, F1027)* Tagesfilm: ein Datum, das kein Kalendertag ist oder außerhalb 2000–2100 liegt (`errors.energyFlow.dateInvalid`), ein ungültiger Monat (`errors.energyFlow.monthInvalid`). *(v3.12.0)* **Eingaben an einer Stelle geprüft:** eine Liste oder ein Objekt, wo Text oder eine Zahl stehen muss (`errors.common.textExpected`, bis v3.11 oft `500`), ein Text, wo ein Objekt stehen muss (`errors.common.objectExpected`), ein Wahrheitswert, der weder ja noch nein ist (`errors.common.boolExpected`, bisher galt `"nein"` als wahr), eine Menge oder ein Betrag einer Lieferung, die keine Zahl ist (`errors.common.numberExpected`); **ein Datum außerhalb der Jahre 1900 bis 2100** in Ablesung, Zähler, Zählertausch, Vertrag, Termin, Lieferung, Zeitraum, Rechnung, Mietverhältnis, Messkonzept und Temperatur (`errors.common.dateOutOfRange`; im Messkonzept `errors.concept.field`, bei Zäsuren und Peilständen deren eigene Codes; bisher legte eine Ablesung im Jahr 0001 Übersicht, „Zu tun“ und Agenda lahm), ein Datum mit Zeilenumbruch am Ende (bisher angenommen); ein Preis je Ablesung, der keine Zahl ab 0 ist (`errors.reading.priceInvalid`; **„12,5“ ist jetzt 12,5**, bisher still 12), ein Zählerstand über 10¹²; ein Körper, der als JSON angekündigt ist, aber keines ist (`errors.http.bodyInvalid`, bisher als leer behandelt); beim Ingest ein Stapel, dessen `readings` keine Liste ist (`errors.ingest.bodyInvalid`, bisher `errors.ingest.unknownUtility`); `PATCH` einer Ablesung oder eines Vertrags auf einen Zähler, den es in dieser Verbrauchsart nicht gibt (`errors.common.meterNotFound`, bisher `200`). **Dieselbe Prüfung an den übrigen Wegen:** eine Liste von Einträgen (Preise, Abschläge, Boni, Sonderzahlungen, Posten einer Rechnung) als Text, Zahl oder Objekt (`errors.common.listExpected`, bisher `500` oder still leer); Wahrheitswerte an Vertrag (`is_shadow`, `auto_renews`), Ablesung (`is_suspect`, `is_billing_only`, `is_verified`), Zähler, Termin, Lieferung, Mietabrechnung, Rechnung und Einstellungen nach **einer** Regel (ja/nein, true/false, 1/0, on/off; `null` und leer heißen nein); Zahlen mit fachlichen Grenzen (Einstellungen `errors.settings.valueInvalid`, Beträge am Vertrag bis 10 Mio., Preise, Grundpreise und Abschläge ab 0 `errors.contract.amountOutOfRange`, Lieferungen, Zeiträume, Temperaturen); Ganzzahlen ohne Nachkomma (Kündigungsfrist, Termin-Monate, Stellen des Zählwerks; bisher wurde „1.5“ still 1 und 10³⁰⁸ ergab `500`); ein Vertragsende, das weder leer noch ein Datum ist (`[]`, `0`, `false`; bisher trotz `500` gespeichert); eine Rechnung mit unbekanntem Vertrag (`errors.contract.notFound`) oder unbekannter Art, ein Termin mit unbekanntem Rhythmus (`errors.common.valueInvalid`), ein Ablesungs-Import ohne erkannte Zeile (`errors.import.noRows`, bisher `200` mit „0 übernommen“); beim Ingest ein Wert, der da, aber keine Zahl ist (`errors.reading.counterInvalid`, bisher `errors.ingest.valueMissing`). Eine Sicherung mit solchen Werten spielt der Import nicht ein; `detail.problems` nennt Topf, Zeile und Feld (`date_range:<feld>`, `bool:<feld>`, `list:<feld>`, `amount:<feld>`, `number:<feld>`, `setting:<schlüssel>`, `counter`). *(v3.13.0)* **Freitext über seiner Höchstlänge** (Notiz, Name, Anbieter, Tarif, Titel …, Liste in [Datenmodell, Höchstlängen](datenmodell.md#höchstlängen-für-freitext-v3130)): `errors.common.tooLong` mit `field`, `max` und `length`; gekürzt wird nie (bisher schnitten Rechnung, Mietverhältnis, Zeitraum, Posteingang, Peilstand und Zäsur still ab). Ausnahme ist der Dateiname eines Belegs oder Dokuments im Posteingang, keine Eingabe in ein Feld: Über 120 Zeichen kürzt die App den Stamm, die Endung bleibt. Ein Wert über der Grenze aus einer älteren Version bleibt lesbar; die Meldung kommt, wenn eine Anfrage ihn mitschickt. Der CSV-Import nennt die Zeile (`errors.import.noteTooLong`, auch im Trockenlauf), eine Sicherung zählt den Eintrag seit v3.14.0 unter `outdated` und spielt ihn wie gesichert ein (bis v3.13 ein Problem `too_long:<feld>` mit `field` und `max` in `detail.problems`). *(v3.13.0)* **Eine Regel je Feld für Schreibwege, Sicherung und Bestand:** eine Zahl außerhalb ihrer Grenzen an Tank (Größe, Bestand, Preis des Anfangsbestands, auch beim Ändern), Anfangsstand eines Zählers (bis 10¹² wie jeder Zählerstand) und Vergleichswert eines Zeitraums (`errors.common.numberOutOfRange` mit `field`, `value`, `min`, `max`); ein negativer Betrag einer Lieferung; Abschnitte des Brennwerts außerhalb 1900 bis 2100 (`errors.common.dateOutOfRange`); „ausblenden bis“ einer Empfehlung, das kein Tag ist; eine Liste oder ein Objekt in einem Eintrag (Zäsur, Peilstand, Posten, Festkosten, Gruppe); `PATCH` eines Vertrags mit leerem Zähler (`errors.common.meterNotFound`). Schalter in der Adresse (`?dry_run=`, `?allow_without_snapshot=`, `?anonymize_activity=`) lesen dieselbe Regel wie Wahrheitswerte im Körper: ja/nein, true/false, 1/0, on/off; ein anderer Wert ist `errors.common.boolExpected` (bisher galt nur `1`, `?dry_run=true` spielte wirklich ein). |
| `401` | `/api/ingest` bei gesetztem Token ohne oder mit falschem Bearer-Header. *(v2.6.0)* Mit eingeschalteter Anmeldung: jede nicht öffentliche Route ohne Sitzung oder API-Schlüssel (`errors.auth.required`); falsches Passwort, seit v3.2.0 auch ein unbekannter Name (`errors.auth.wrongPassword`). *(v3.1.0)* Ein Kalender-Schlüssel auf einer anderen Route als `/api/calendar.ics`, ein `read`- oder `admin`-Schlüssel als `?token=` im Kalender-Link. |
| `403` | *(v2.5.3)* Schreibende Anfrage (`POST`/`PUT`/`PATCH`/`DELETE`) aus dem Browser einer **fremden** Webseite — geprüft über `Sec-Fetch-Site`, ersatzweise `Origin` gegen `Host`. Anfragen ohne diese Kopfzeilen (Home Assistant, curl, Skripte) sind nicht betroffen. *(v2.6.0)* Schreibende Anfrage mit einem Lese-Schlüssel (`errors.auth.readOnlyKey`), *(v3.15.0)* ebenso mit einem Schlüssel `read_todo` an jeder Route außer `POST /api/todo/done`. *(v3.2.0)* Ein Mitglied an einer Route nur für Verwalter (`errors.auth.adminOnly`) — [Personen im Haushalt](#personen-im-haushalt-v320). |
| `404` | Unbekannte Route oder unbekannter Datensatz. Seit v2.6.0 einheitlich auch für Datensätze in der URL (bis v2.5.3 teils 400). *(v3.1.0)* Auch unbekannter Zeitraum (`errors.period.notFound`), Mietverhältnis (`errors.tenancy.notFound`), Abrechnung (`errors.tenancy.statementNotFound`) oder Versorgerrechnung (`errors.bill.notFound`). *(v3.2.0)* Unbekannte Person (`errors.users.notFound`). *(v3.3.0)* Unbekannte Viertelstundenreihe (`errors.intervals.notFound`). *(v3.4.0)* Eine Seite oder ein Bild der Dokumentation außerhalb der Freigabeliste (`errors.docs.notFound`; bei einem alten Pfad mit `detail.moved_to`); ein Eintrag im Verlauf (`errors.activity.notFound`) oder ein Ereignis der Agenda (`errors.activity.eventNotFound`), das es nicht (mehr) gibt. *(v3.12.0)* `DELETE` eines unbekannten Zählers (`errors.meter.notFound`) oder eines Tags ohne Temperatur (`errors.temperature.notFound`); bisher `200` mit `deleted: true`. |
| `405` | *(v2.6.0)* Pfad bekannt, Methode nicht — mit Kopfzeile `Allow`. `HEAD` wird wie `GET` beantwortet, `OPTIONS` mit `204` und `Allow`. Bis v2.5.3: `404`. |
| `409` | *(v2.6.0)* Der Sicherungs-Snapshot vor einem Import/Einspielen ist gescheitert (`errors.backup.snapshotFailed`) — mit `?allow_without_snapshot=1` trotzdem möglich. Passwort oder Anmeldemodus sind über die Umgebung festgelegt. *(v3.2.0)* Der Name einer Person ist vergeben (`errors.users.nameTaken`), der letzte Verwalter soll Mitglied werden oder gelöscht werden (`errors.users.lastAdmin`), das Passwort des ersten Verwalters ist über die Umgebung festgelegt (`errors.auth.passwordFixed`). *(v3.4.0)* Abhaken mit einem `occurrence`, das nicht mehr gilt — etwa nach einem geänderten Vertragsende (`errors.activity.occurrenceChanged`). |
| `413` | *(v3.4.0)* Körper größer als erlaubt (`errors.http.tooLarge`) — geprüft an `Content-Length`, bevor gelesen wird: ohne Anmeldung erreichbare Routen (`POST /api/ingest`, `POST /api/session`) 1 MB, Belege, Ablegen im Posteingang (`POST /api/inbox`) und die Importe (`…/import-csv`, `…/import-series`, `…/import-evcc`) 256 MB, *(v3.15.0)* Einspielen einer Sicherung (`POST /api/backup/import`) 1 GB (bis dahin 256 MB), alle anderen 8 MB. Eine Sicherung über `post_max_size` meldet die App mit `413` und `errors.backup.uploadTooLarge` *(v3.15.0)*. Mit eingeschalteter Anmeldung kommt eine Anfrage ohne Sitzung schon vorher als `401` zurück. *(v3.15.0)* Ab PHP 8.6 antwortet der eingebaute Entwicklungsserver (`php -S`) auf einen Körper über `post_max_size` selbst mit `413` (eigene HTML-Seite, ohne JSON-Hülle und `code`), bevor die App ihn sieht ([Belege, Größe](#belege-und-texterkennung-v310)). |
| `421` | *(v2.6.0)* Hostname nicht in `ET_ALLOWED_HOSTS` (nur, wenn gesetzt; IP-Adressen und `localhost` sind immer erlaubt). *(v3.4.0)* Ebenso für die Einstellung `allowed_hosts`; beide Listen gelten. |
| `422` | *(v3.1.0)* PDF-Jahresbericht, CO₂-Anschreiben oder Ladestrom-Nachweis in einer Sprache, die die eingebauten PDF-Schriften nicht setzen können (`errors.report.pdfUnsupportedLanguage`) — die Druckansicht kann es. *(v3.4.0)* `POST /api/agenda/done` für eine Art, die sich nur aus den Daten erledigt — „Ablesung fällig“, „Nebenkostenabrechnung fällig“, Ende der Preisgarantie (`errors.activity.notManual`). |
| `429` | *(v2.6.0)* Anmeldung nach fünf Fehlversuchen innerhalb von 15 Minuten für 5 Minuten gesperrt (`errors.auth.locked`). *(v3.4.0)* Die Sperre gilt je Gerät (Client-Adresse; hinter einem Proxy aus `ET_TRUSTED_PROXIES` die aus `X-Forwarded-For`), nach zehn Fehlversuchen je Name, nach hundert für alle. |
| `502` | Ein Dienst außerhalb der App antwortet nicht oder unbrauchbar — ein Fehler auf der anderen Seite, keine falsche Eingabe: die Ortssuche (`errors.temperature.geocodeFailed`); *(v3.1.0)* `POST /api/ocr/reading`, wenn der eigene Texterkennungsdienst nicht in der Zeit antwortet, nicht erreichbar ist oder nichts Verwertbares liefert (`errors.ocr.timeout`, `errors.ocr.unreachable`, `errors.ocr.badAnswer`); *(v3.1.0)* `POST /api/market-prices/sync-smard`, wenn SMARD nicht erreichbar ist oder keine Werte liefert (`errors.marketPrices.syncFailed`); *(v3.2.0)* `POST …/sync-evcc`, wenn evcc nicht erreichbar ist oder keine Liste von Ladevorgängen liefert (`errors.evcc.unreachable`, `errors.evcc.badAnswer`); *(v3.3.0)* `POST /api/market-prices/sync-smard-intervals`, wenn SMARD nicht erreichbar ist, ein Wochenpaket nicht liefert oder für das Jahr keinen Wert hat (`errors.marketPrices.syncQuarterHoursFailed`). |
| `503` | *(v2.5.3)* Eine Datendatei ist beschädigt (kein gültiges JSON). Die Datei bleibt unverändert, daneben liegt eine Quarantäne-Kopie `<datei>.corrupt-<prüfsumme>`. Bis v2.5.2 wurde sie als leer gelesen und beim nächsten Schreiben überschrieben. Seit v3.1.0 steht die Meldung in der Sprache der Anfrage (bis v3.0 immer deutsch); `code` bleibt `errors.storage.corrupted`. *(v2.6.0)* Die Daten stammen von einer **neueren** Version (etwa nach dem Zurückdrehen des Image-Tags): alle Routen außer `/api/health`, geschrieben wird nichts (`errors.storage.dataTooNew`). `/api/health` selbst antwortet `503`, wenn `status` = `error`. *(v3.4.0)* Die Schreibsperre ist länger als 15 Sekunden belegt (`errors.http.busy`, Kopfzeile `Retry-After: 5`; `ET_LOCK_WAIT_S` ändert die Frist). *(v3.5.0)* Das Datenverzeichnis ist nicht beschreibbar, und die App müsste beim Start anlegen oder migrieren: alle Routen außer `/api/health` (`errors.storage.notWritable`; bis v3.4 kam `500`). `/api/health` meldet dann `data_dir_writable: false`. *(v3.13.0)* Ein schon eingerichteter Ordner, der nicht mehr beschreibbar ist (fremder Besitzer nach einem Wechsel der UID): jeder Schreibweg (`POST`, `PUT`, `PATCH`, `DELETE` außer Vorschauen, die nichts schreiben) mit `errors.storage.notWritable`, Lesen bleibt `200` (bis v3.12 beim Schreiben `500`). Eine Vorschau ist auch der **Trockenlauf eines Imports** <!-- doc-claim: dry-run-routes -->(`?dry_run=1`, `true` oder `ja` an `…/readings/import-csv`, `…/periods/import-csv`, seit v3.14.0 `/api/household/import-csv`, `/api/market-prices/import-csv` und `/api/backup/import`)<!-- /doc-claim -->: Er antwortet mit seiner Vorschau und schreibt nichts. |
| `500` | Unerwarteter Fehler. Seit v2.6.0 mit `error_id`; dieselbe ID steht mit allen Einzelheiten im Server-Log. *(v3.12.0)* Auch eine Antwort, die sich nicht als JSON schreiben lässt (eine unendliche Zahl); bisher kam `200` mit leerem Körper. |

Schreibende Anfragen laufen seit v2.5.3 nacheinander (Sperre auf
`data/.write.lock`): Ein Home-Assistant-Push während einer Eingabe verliert
keine Änderung mehr. Seit v3.4.0 sperren Abgleiche mit Diensten außerhalb
erst nach dem Abruf (`POST /api/temperatures/sync-open-meteo`,
`…/market-prices/sync-smard`, `…/sync-smard-intervals`, `…/sync-evcc`), die
Texterkennung (`POST /api/ocr/reading`) gar nicht; wer länger als die Frist
wartet, bekommt `503`.

### Fehlercodes *(v2.6.0)*

Jede Fehlerantwort trägt `code` — den Katalogschlüssel der Meldung
(`errors.reading.dateInvalid`, `errors.backup.invalid` …) oder, für
allgemeine HTTP-Fehler, `errors.http.*` (`badRequest`, `unauthorized`,
`forbidden`, `notFound`, `methodNotAllowed`, `unavailable`, `internal`).
`error` ist in die Sprache der Anfrage übersetzt (s. u.) und darf sich
zwischen Versionen ändern — **Skripte werten `code` aus, nie den
Meldungstext.**

**Veraltet *(v3.1.0)*:** `errors.billCheck.gasOnly` wird nicht mehr gesendet —
die Rechnungsprüfung gibt es für alle Arten mit Zählerständen und Vertrag; eine
Art ohne Prüfung meldet `errors.billCheck.unsupportedUtility`. Der Schlüssel
bleibt bis zur nächsten Hauptversion im Katalog.

`detail` mit Datei, Zeile und Ausnahmetyp gibt es nur noch mit
`ET_DEBUG=1` (bis v2.5.3 bei jedem Fehler, samt absoluter Pfade). Fachliche
Einzelheiten kommen weiterhin immer, etwa die Fundstellen eines fehlerhaften
Sicherungen in `detail.problems`.

### Sprache der Antworten *(v3.1.0)*

Meldungen und Bezeichnungen der API (Namen der Verbrauchsarten, Texte der
Empfehlungen, `error`) stehen in **einer** Sprache je Anfrage. Sie ergibt sich
in dieser Reihenfolge:

1. Kopfzeile `X-ET-Language` — die Oberfläche schickt bei jeder Anfrage die
   Sprache des Geräts mit (Einstellungen → Für dich → „Sprache auf diesem
   Gerät“).
2. Einstellung `language` — die Standardsprache der Installation.
3. `Accept-Language` — nur, solange keine gültige Einstellung vorliegt (in der
   Praxis beim Erststart).

Ein unbekannter Wert in `X-ET-Language` zählt nicht; dann gilt die
Standardsprache. Downloads (PDF-Jahresbericht, CSV) öffnet der Browser als
Seite ohne diese Kopfzeile — sie entstehen deshalb in der Standardsprache,
ebenso alles, was Home Assistant und Skripte abrufen. Wer als Skript eine
andere Sprache will, schickt `X-ET-Language: fr`. Jede JSON-Antwort trägt
`Vary: X-ET-Language, Accept-Language`, damit ein Zwischenspeicher die
Sprachen nicht mischt. Bis v3.0 galt die Einstellung für alle Geräte.

### Anmeldung *(v2.6.0, opt-in)*

Ohne Anmeldung (Standard) bleibt die API offen wie bisher. Ist sie
eingeschaltet (Einstellungen → Zugang und Sicherheit → „Anmeldung & Zugriff", oder `ET_AUTH`), gilt
für jede Route **eines** davon:

| Weg | Für | Übergabe |
|---|---|---|
| Sitzung | den Browser | Cookie `et_session` (HttpOnly, SameSite=Strict, 30 Tage; seit v3.4.0 gleitend: eine Sitzung, die älter als ein Tag ist, bekommt bei Gebrauch ein neues Cookie mit voller Dauer) nach `POST /api/session` |
| API-Schlüssel | Skripte, andere Programme, Home Assistant | `Authorization: Bearer etk_…`; Bereich `read` (nur `GET`), *(v3.15.0)* `read_todo` („Lesen und abhaken“: wie `read`, dazu nur `POST /api/todo/done`) oder `admin` |
| Kalender-Schlüssel *(v3.1.0)* | Kalender-Apps | API-Schlüssel mit Bereich `calendar`, **nur** als `?token=etk_…` und **nur** für `GET /api/calendar.ics` |
| Posteingang-Schlüssel *(v3.7.0)* | Kurzbefehl „Teilen → Energietracker“, Home Assistant (E-Mail) | API-Schlüssel mit Bereich `inbox`, als `Authorization: Bearer etk_…`, **nur** für `POST /api/inbox` (jede andere Route `401`) |
| KI-Schlüssel *(v3.12.0)* | KI-Assistenten über MCP (etwa VS Code, Cursor, LM Studio, Open WebUI) | API-Schlüssel mit Bereich `mcp` (lesen) oder `mcp_write` (lesen und vorschlagen), als `Authorization: Bearer etk_…`, **nur** für `POST /api/mcp`; `mcp_write` dazu für `POST /api/inbox` (ein Original ablegen). Jede andere Route `401`. An `/api/mcp` ist er **immer Pflicht**, auch ohne Anmeldung und im Proxy-Modus; Sitzung und andere Schlüssel zählen dort nicht |
| Proxy | Betrieb hinter Authelia, Authentik, Home-Assistant-Ingress o. Ä. | `ET_AUTH=proxy`, nur von Adressen in `ET_TRUSTED_PROXIES`. Seit v3.4.0: mit `ET_PROXY_USER_HEADER` genau diese Kopfzeile; unter Home-Assistant-Ingress nur `X-Remote-User-Id`/`X-Remote-User-Name` (Person über die Kennung); sonst wie bisher die erste von `Remote-User`/`X-Forwarded-User`/`X-Remote-User`/`X-Remote-User-Name`/`X-Remote-User-Id` (mit Warnung in `GET /api/diagnostics`) |

Ohne Anmeldung erreichbar bleiben `POST /api/ingest` (eigener Token, mit
eingeschalteter Anmeldung **Pflicht**), `GET|HEAD /api/health` (dann nur
`{status, version}`), `GET|POST|DELETE /api/session`, `GET|HEAD /api/manifest`
(seit v3.1.0; enthält keine Daten), `POST /api/mcp` (seit v3.12.0; verlangt
immer einen eigenen KI-Schlüssel, [KI-Schnittstelle](#ki-schnittstelle-mcp-v3120))
und `OPTIONS`. Details: [Sicherheit](../betrieb/sicherheit.md).

**Kalender-Abo *(v3.1.0)*.** Kalender-Apps können keine Kopfzeile senden; der
Schlüssel steht deshalb im Link. Damit ein Link in einer Kalender-Synchronisation
oder einem Log nicht die ganze API öffnet, gilt dort nur ein Schlüssel mit
Bereich `calendar` — ein `read`- oder `admin`-Schlüssel im Link ergibt `401`.
Umgekehrt öffnet ein Kalender-Schlüssel keine andere Route, auch nicht als
`Authorization`-Kopfzeile (`401`). Mit einer Sitzung (der Browser) oder einem
`read`-/`admin`-Schlüssel in der Kopfzeile ist `/api/calendar.ics` abrufbar wie
jede andere Route.

**Personen und Rollen *(v3.2.0)*.** Mit Anmeldung kann jede Person des
Haushalts ein eigenes Konto haben (Modus `password`: Name und Passwort; Modus
`proxy`: der gemeldete Name). Verwalter (`admin`) dürfen alles; Mitglieder
(`member`) erfassen und sehen alles, ändern aber nicht den Zugriff, spielen
keine Daten ein und ändern keine Netzadressen — dort antwortet die App mit
`403` `errors.auth.adminOnly`. Ohne Anmeldung und mit einem API-Schlüssel gibt
es keine Person; eine Anfrage darf dann, was sie bisher durfte. Welche Routen
nur Verwalter erreichen: [Personen im Haushalt](#personen-im-haushalt-v320).

### Stabilitätszusage *(v2.6.0)*

Wer auf der API aufbaut — Home Assistant, Skripte, eigene Auswertungen —,
braucht eine Zusage, was sich ändern darf. Drei Klassen:

| Klasse | Umfang | Zusage |
|---|---|---|
| **A — Schnittstellen für Fremdsysteme** | `POST /api/ingest` (auch als Stapel), `GET /api/health`, `GET /api/summary` (`summary_version: 1`, v3.1.0), `GET /api/todo` (`todo_version: 1`, v3.9.0), `POST /api/todo/done` (v3.15.0), `GET /api/calendar.ics` (Form und UIDs, v3.1.0), `GET /api/calendar` (`calendar_version: 1`, v3.15.0), Sicherungsformat 3.0 (`/api/backup/export`, `/api/backup/import`), CSV-Exporte im Format 1 und die CSV-Importe ([CSV-Formate](#csv-formate-v310)), Stammdaten (`meters`, `readings`, `contracts`, `deliveries`, `reminders`, `settings`, `temperatures`; seit v3.1.0 `periods` samt `periods.csv` und Zeitraum-Import, `tenancies` und `statements`), Belege hochladen und abrufen (`POST /api/attachments`, `GET /api/attachments/{id}`, v3.1.0), Fehlerhülle mit `code` | Nur additive Änderungen. Umbenennen oder Entfernen erst mit einer **Major-Version**, angekündigt mindestens eine Minor-Version vorher im CHANGELOG unter „Deprecated". Alte Feldnamen bleiben als Alias gültig. |
| **B — Auswertungen** | Verbrauch, Saldo, Prognose, Tarifvergleich/-wechsel, Rechnungsprüfung, Effizienz, Empfehlungen, PV/Saldo, `readings-overview`, `meters-overview` (v3.13.0), `agenda` (v3.1.0), Budget des Mietverhältnisses (`tenancies/{id}/budget`, v3.1.0), CO₂-Preis und Aufteilung (`co2-costs`, `co2-split`, `reports/co2-split.pdf`, v3.1.0), Versorgerrechnungen (`bills` samt `check` und `book`, v3.1.0), die Auswertungen einer Zählergruppe (`meter-groups/{id}/…`, v3.1.0), Ladestrom-Nachweis (`reports/ev-charging` als JSON, CSV und PDF, v3.1.0), Jahresarbeitszahl (`heat-pump`, v3.1.0), Einordnung (`benchmarks/comparison`, v3.1.0), Flexibilität (`flexibility`, v3.3.0), Tagesfilm (`energy-flow/day`, `energy-flow/typical-day`, `energy-flow/days`, v3.5.0) | Dokumentierte Felder bleiben mit Namen und Bedeutung erhalten; neue kommen hinzu. **Werte** können sich ändern, wenn eine Berechnung korrigiert wird — das steht im CHANGELOG. |
| **C — Oberfläche** | `session` (seit v3.4.0 samt `session/logout-everywhere`), `auth/token`, `auth/keys`, `backup/snapshots`, `diagnostics`, `demo`, `countries`, Belegliste und Löschen (`GET /api/attachments`, `DELETE /api/attachments/{id}`) und `ocr/reading` (v3.1.0), Börsenstrompreise (`market-prices` samt Import und SMARD-Abruf), Monatspreise aus einer Datei (`contracts/{id}/prices/import-csv`) und Zeitreihen mit Spaltenzuordnung (`meters/{id}/import-series`, alle v3.1.0), der Umzug aus einer anderen App (`household/import-csv`, v3.14.0; das Format erkennen `household/import-format`, v3.15.0), Haushalt einrichten und neu anfangen (`household/setup`, `household/reset`, `meters/{id}/dependents`, v3.14.0), Personen (`users`, `session/me`, v3.2.0), Ladevorgänge aus evcc (`import-evcc`, `sync-evcc`, `ev-sessions`, v3.2.0), Viertelstundenreihen (`intervals`) und Börsenpreise je Viertelstunde (`market-prices/sync-smard-intervals`, beide v3.3.0), Doku in der App (`docs`, `docs/asset`, v3.4.0), Verlauf erledigter Hinweise (`activity`, `agenda/done`, v3.4.0) | Für die eigene Oberfläche gebaut; Änderungen möglich, stehen aber im CHANGELOG. |

Anlass: v2.0.0 hat `verdict` von „Nachzahlung/Erstattung" still auf Schlüssel
(`surcharge`/`refund`/`balanced`) umgestellt — ohne Ankündigung. Das soll
nicht wieder passieren.

---

## 1. Vollständige Routen-Übersicht

| Methode | Pfad | Zweck |
|---|---|---|
| GET | `/api/health` | Health-Check: `status` ok/degraded/error, Prüfungen, letzter Ingest (HTTP 503 bei `error`); auch `HEAD` |
| GET | `/api/update-check` | *(v3.6.0)* Gibt es eine neuere Version? `{enabled, current, latest, newer, url, checked_at}` — nur mit Einstellung `update_check`, sonst `{enabled: false, current}` ohne Anfrage nach außen; der Server fragt GitHub höchstens einmal am Tag |
| GET | `/api/session` | Anmeldemodus, angemeldet?, per Umgebung festgelegt? *(v2.6.0)*; seit v3.2.0 `named_login`, `user`, `role` — [Personen](#personen-im-haushalt-v320) |
| POST | `/api/session` | Anmelden `{name?, password}` → Sitzungs-Cookie *(v2.6.0; `name` seit v3.2.0)* |
| DELETE | `/api/session` | Abmelden *(v2.6.0)*; seit v3.12.0 mit `Clear-Site-Data: "cache"` |
| POST | `/api/session/logout-everywhere` | *(v3.4.0)* Überall abmelden: alle Sitzungen der angemeldeten Person enden, auf jedem Gerät (auch diesem); API-Schlüssel bleiben; seit v3.12.0 mit `Clear-Site-Data: "cache"` — [Personen](#personen-im-haushalt-v320) |
| POST | `/api/session/password` | Passwort setzen/ändern `{password, current?}` — schaltet die Anmeldung ein *(v2.6.0)*; seit v3.2.0 nur Verwalter |
| DELETE | `/api/session/password` | Anmeldung ausschalten `{current}` *(v2.6.0)*; seit v3.2.0 nur Verwalter |
| PATCH | `/api/session/me` | *(v3.2.0)* eigene Einstellungen der angemeldeten Person `{ui_level?, language?, ui_tech?}` (*v3.15.0* `ui_tech`) — [Personen](#personen-im-haushalt-v320) |
| POST | `/api/session/me/password` | *(v3.2.0)* eigenes Passwort ändern `{current, password}` |
| GET | `/api/users` | *(v3.2.0)* Personen im Haushalt, ohne Passwort-Hash — nur Verwalter; *(v3.6.0)* mit fortlaufender Nummer `no` und `has_account`, dahinter die Personen ohne Zugang aus dem Verzeichnis (`has_account: false`, `source: "none"`) |
| GET | `/api/people` | *(v3.5.0)* Personen für die Auswahl „Zuständig“: nur `[{id, name}]`, nach Namen sortiert, für jede angemeldete Rolle (auch Lese-Schlüssel); *(v3.6.0)* aus dem [Personenverzeichnis](#personenverzeichnis-v360), ohne gelöschte, auch ohne eingeschaltete Anmeldung (bis v3.5 dann `[]`) — [Zuständig](#zuständig-an-terminen-v350). Klasse C |
| POST | `/api/users` | *(v3.2.0)* Person anlegen `{name, password, role?}`; `201` — nur Verwalter; *(v3.6.0)* Antwort mit `no`; *(v3.9.0)* mit `has_account: false` eine Person ohne Zugang `{name, role?}` (kein Passwort, Antwort wie in der Liste mit `source: "none"`); ohne Anmeldung wie jede Einstellung — Karte „Personen im Haushalt“ |
| PATCH | `/api/users/{id}` | *(v3.2.0)* Name, Rolle oder Passwort ändern `{name?, role?, password?}` — nur Verwalter; *(v3.6.0)* auch für Personen ohne Zugang (Name und Rolle; ein Passwort `400` `errors.users.noAccountPassword`) — [Personenverzeichnis](#personenverzeichnis-v360) |
| GET | `/api/users/{id}/handover` | *(v3.6.0)* Vorschau „Person löschen“: `{person: {id, name, no}, to: {id, name}\|null, open, done}` — offene Termine und an wen, erledigte Einträge im Verlauf — nur Verwalter; *(v3.7.0)* dazu `meters`, `contracts` (Zuständigkeiten, die mit übergehen). Klasse C |
| DELETE | `/api/users/{id}` | *(v3.2.0)* Person löschen; der letzte Verwalter bleibt — nur Verwalter; seit v3.4.0 ersetzt `?anonymize_activity=1` ihren Namen im Verlauf durch „ehemalige Person“ (Antwort `activity_anonymized`); *(v3.6.0)* offene Termine gehen an die löschende Person, Erledigtes behält den Namen mit „(gelöscht)“ (Antwort additiv `handed_over`, `handed_over_to`, `kept`) — [Personenverzeichnis](#personenverzeichnis-v360); *(v3.7.0)* ebenso Zähler und Verträge (`records_handed_over`, `records_kept`) — [Zuständig](#zuständig-an-zählern-und-verträgen-v370) |
| GET | `/api/auth/keys` | API-Schlüssel (ohne Klartext) *(v2.6.0)*; seit v3.2.0 nur Verwalter |
| POST | `/api/auth/keys` | Schlüssel erzeugen `{name, scope: read\|admin\|calendar\|inbox\|mcp\|mcp_write\|read_todo}`; Klartext einmalig *(v2.6.0; `calendar` seit v3.1.0, `inbox` seit v3.7.0, `mcp` und `mcp_write` seit v3.12.0, `read_todo` „Lesen und abhaken“ seit v3.15.0)*; seit v3.2.0 nur Verwalter |
| DELETE | `/api/auth/keys/{id}` | Schlüssel widerrufen *(v2.6.0)*; seit v3.2.0 nur Verwalter |
| GET | `/api/diagnostics` | Systemstatus, Schreibrechte, Schema; seit v3.4.0 `security` (Anmeldemodus, Proxy-Kopfzeile, Hostlisten, `notices`: `proxy_header`, `open_without_hosts` samt Vorschlag `host`); seit v3.10.0 `home_tls` (eigene Stammzertifikate: `ca_file` `off`/`ok`/`unreadable`/`invalid`, `ca_file_certs`, `ca_settings_certs`, `system_bundle`, `insecure_local`; ohne Pfad); seit v3.13.0 `php_minimum` (`8.4`; geprüft mit 8.4 bis 8.6) und `php_supported` (`false` unter der Mindestversion: Hinweis auf der Diagnose-Seite; `/api/health` bleibt unverändert); seit v3.13.0 `data_issues`: Werte einer älteren Version, die die Schreibwege heute abweisen, als Liste `{pot, index, id, problems, excluded}` (Problemarten wie beim Einspielen einer Sicherung; `excluded`: der Datensatz fällt aus der Rechnung, sonst gilt das Feld als nicht eingetragen); Zahl und Arten auch in `GET /api/health`; seit v3.14.0 auch Temperaturen je Tag und als Hinweis eine Tankgröße 0 (`tank_capacity`, Wirkung `notice`); seit v3.14.0 `memory_peak`: die höchste Speicherspitze einer Anfrage der letzten sieben Tage `{peak_mb, used_mb, limit_mb, day, days}` (`peak_mb` belegt, wie PHP die Grenze prüft; `limit_mb` null ohne Grenze), `null`, solange keine Anfrage gemessen ist; *(v3.15.0)* `memory_tight` `{peak_mb, limit_mb, share_pct, warn_pct}`, wenn diese Spitze 75 % der heutigen Grenze erreicht (Warnung auf der Diagnose-Seite), sonst `null` |
| GET | `/api/utilities` | Liste der Verbrauchsarten + Konfiguration; seit v2.13.0 je Art `has_contracts`, `has_advance_payment_contracts` und `accounting_kind` (`consumption`, `feed_in`, `generation`); seit v3.1.0 `meter_roles` bei Arten mit Zählerrollen und `supports_bill_check` (Rechnungsprüfung möglich: Gas, Strom, Wasser, Fernwärme); seit v3.5.0 `has_special_payments` (Sonderzahlungen am Vertrag: Gas, Strom, Wasser, Fernwärme — [#34](https://github.com/Bingerminger/energietracker/issues/34)); `has_advance_payment_contracts` bleibt ohne Wasser (Saldo nach Kalender, Gruppenvertrag); seit v3.15.0 die Vorgabe des Hinweises bei stehendem Stand: `stale_alert: false` an der Art (PV-Einspeisung) und `stale_alert_off_roles` ([Zähler: `stale_alert`](#zähler-stale_alert-v3150-additiv)) |
| GET | `/api/manifest` | *(v3.1.0)* Web-App-Manifest in einer Sprache (`?lang=`, sonst Sprache des Geräts bzw. der Installation); ohne Anmeldung erreichbar, enthält keine Daten. Klasse C |
| GET | `/api/docs` | *(v3.4.0)* Eine Seite der Dokumentation dieses Release: `?path=` (`README.md`, `en/anleitungen/kalender.md`, `root/CHANGELOG.md`) → `{path, lang, mirror, root_files, markdown}`; nur aus der Freigabeliste — [Doku in der App](#doku-in-der-app-get-apidocs-v340). Klasse C |
| GET | `/api/docs/asset` | *(v3.4.0)* Ein Bild der Dokumentation (`?path=ui/screenshots/…png&v=<Version>`), `image/png`, seit v3.12.0 auch die Schaubilder des Wegweisers (`ui/wegweiser/…svg`), `image/svg+xml`; mit der Version dieses Release unveränderlich zwischengespeichert. Klasse C |
| GET | `/api/settings` | Einstellungen; *(v3.6.0)* dazu `assumed_keys` — [Angenommene Angaben](#angenommene-angaben-assumed_keys-v360); *(v3.14.0)* `demo_household` (Markierung des Beispielhaushalts oder `null`, lesend) — [Beispielhaushalte](#beispielhaushalte-v320); *(v3.14.0)* `default_keys` (Auswahlen, die nur ihre Vorgabe tragen) — [Angenommene Angaben](#angenommene-angaben-assumed_keys-v360); *(v3.14.0)* `restore_followup` (Merker nach dem Einspielen oder `null`, lesend) — [Wieder in Betrieb](#wieder-in-betrieb-nach-dem-einspielen-v3140) |
| PATCH | `/api/settings` | Einstellungen ändern; `frame_ancestors`, `ocr_endpoint` und `evcc_endpoint` seit v3.2.0 nur Verwalter, ebenso `allowed_hosts` und `activity_keep_months` (v3.4.0), `language`, `country`, `currency` und `timezone` (v3.12.0), `update_check`, `location_name`, `latitude`, `longitude` und `weather_auto_fill` (v3.12.0) |
| GET | `/api/countries` | Länderprofile: Voreinstellungen je Land *(v2.7.0)*; seit v3.1.0 mit Rechnungsbegriffen (`bill_terms`) und amtlichem Tarifvergleich (`comparison_portal`) — s. u. |
| POST | `/api/settings/country` | Land wechseln: `{"country": "AT", "profile": true}` übernimmt das Länderprofil, `"profile": false` nur das Land; festgeschrieben wird nur, was vom Default abweicht *(v3.5.0)* — s. u.; seit v3.12.0 nur Verwalter |
| GET | `/api/settings/default-updates` | Korrigierte Standardwerte, die diese Installation noch nicht nutzt (CO₂, Wasser-Referenz) *(v2.10.0)* — s. u. |
| GET | `/api/temperatures` | Tagestemperaturen (Map) |
| POST | `/api/temperatures` | Tagesdatum upsert |
| POST | `/api/temperatures/import-csv` | CSV-Import; `TT.MM.JJJJ;Mittel;Min;Max`, auch Tabulator und das alte Format mit Anführungszeichen — ein Trenner je Zeile (v2.12.0); seit v3.1.0 jedes Exportformat und Datum als `T/M/JJJJ`, `T-M-JJJJ` oder ISO — [Import](#import-v310) |
| GET | `/api/geocode` | Ortssuche für den Standort; `?q=` (2–80 Zeichen) — v2.12.0, s. u. |
| POST | `/api/temperatures/sync-open-meteo` | Open-Meteo-Abgleich; `?start=&end=&reload=1&auto=1` (v2.8.0) — s. u. |
| GET | `/api/temperatures/sync-status` | Wartet der Abgleich nach „zu vielen Anfragen“, und bis wann? *(v3.14.0)* — [s. u.](#get-apitemperaturessync-status-v3140) |
| DELETE | `/api/temperatures/{date}` | Tagesdatum löschen |
| GET | `/api/meters-overview` | *(v3.13.0)* Zähler und Zählergruppen mehrerer Arten in einer Antwort; `?utilities=gas,strom` (sonst alle) — [s. u.](#get-apimeters-overview-v3130) |
| GET | `/api/utility/{u}/meters` | Zähler/Tanks; *(v3.7.0)* je Zähler `assignee`, `assignee_id`, `assignee_former`, `assignee_deleted` — [Zuständig](#zuständig-an-zählern-und-verträgen-v370) |
| POST | `/api/utility/{u}/meters` | anlegen; *(v3.7.0)* mit `assignee_id`; seit v3.1.0 mit `role` und `capture` — [s. u.](#zähler-role-capture-v310-additiv) — sowie `malo_id`, `melo_id` ([s. u.](#zähler-malo_id-melo_id-v310-additiv)); bei PV-Erzeugung `plug_in`, `investment_eur`, `commissioned_on`, `battery_capacity_kwh` ([PV](#pv-speicher-balkonkraftwerk-amortisation-v310-additiv)), bei Heizwärme `heat_pump_meter_ids` ([Wärmepumpe](#jahresarbeitszahl-der-wärmepumpe-v310)) |
| GET | `/api/utility/{u}/meters/{id}` | einzeln |
| PATCH | `/api/utility/{u}/meters/{id}` | ändern; `capture` nur, solange der Zähler keine Daten der bisherigen Art hat (v3.1.0) |
| DELETE | `/api/utility/{u}/meters/{id}` | löschen; `400`, solange Ablesungen, Lieferungen, Verträge oder Subzähler daran hängen, seit v3.1.0 auch Zeiträume (`errors.meter.hasPeriods`) oder Versorgerrechnungen (`errors.meter.hasBills`); *(v3.14.0)* mit `?with_data=1` samt diesen Daten, Snapshot `pre-delete-…` davor, ein Elternzähler mit Subzählern bleibt gesperrt — [s. u.](#haushalt-einrichten-und-neu-anfangen-v3140) |
| GET | `/api/utility/{u}/meters/{id}/dependents` | *(v3.14.0)* was am Zähler hängt, als Anzahl je Art (Ablesungen, Lieferungen, Verträge, Zeiträume, Rechnungen, Subzähler, Viertelstundenreihen, Ladevorgänge, Auszahlungen), `blocked`, `deletable_with_data` |
| POST | `/api/utility/{u}/meters/{id}/replace-device` | Zählertausch |
| GET | `/api/utility/{u}/meter-groups` | Zählergruppen (F1006) |
| POST | `/api/utility/{u}/meter-groups` | Gruppe anlegen |
| POST | `/api/utility/{u}/meter-groups/merge` | „Zu Gruppe zusammenfassen“: mehrere Zähler bündeln |
| PATCH | `/api/utility/{u}/meter-groups/{groupId}` | Gruppe umbenennen |
| DELETE | `/api/utility/{u}/meter-groups/{groupId}` | Gruppe auflösen (Mitglieder bleiben); seit v3.1.0 `400` `errors.meter.groupHasContracts`, solange Verträge an der Gruppe hängen |
| GET | `/api/utility/{u}/meter-groups/{id}/consumption` | *(v3.1.0)* Monatsreihe der Gruppe als Summe der Mitglieder, Felder wie beim Zähler — [Gruppenvertrag](#gruppenvertrag-v310) |
| GET | `/api/utility/{u}/meter-groups/{id}/contract-status` | *(v3.1.0)* Saldo des Gruppenvertrags, wie beim Zähler |
| GET | `/api/utility/{u}/meter-groups/{id}/forecast` | *(v3.1.0)* Prognose der Gruppe; bei Arbeitspreisen je Mitglied mit Mischpreis |
| GET | `/api/utility/{u}/meter-groups/{id}/tariff-switch` | *(v3.1.0)* Wechselentscheidung für die Gruppe |
| GET | `/api/utility/{u}/meter-groups/{id}/bill-check` | *(v3.1.0)* Rechnungsprüfung der Gruppe: Abschnitte je Mitglied, feste Kosten einmal |
| POST | `/api/metering-concept/preview` | *(v3.9.0)* Assistent „Messkonzept“: Vorschau aus dem Aufbau (`concept`, `device`, `pv`, `battery`, `tou`, `slots`, `contracts`) → `{concept, slots, actions, problems}`; schreibt nichts, auch mit Lese-Schlüssel — [s. u.](#messkonzept-einrichten-v390-f1032) |
| POST | `/api/metering-concept` | *(v3.9.0)* dasselbe anlegen: Zähler, Zählwerke, Gruppen, Subzähler und Verträge über die vorhandenen Dienste, vorher ein Snapshot (`concept_…`); `201` `{concept, actions, created: {meters, groups, contracts}, snapshot}`. *(v3.15.0)* Nur die Verwaltung (Mitglieder `403` `errors.auth.adminOnly`); die Vorschau bleibt für alle |
| GET | `/api/utility/{u}/meter-groups/{id}/billing-periods` | *(v3.6.0)* Abrechnungsperioden der Gruppe (Mitglieder zusammen) — [Abrechnungsperioden](#abrechnungsperioden-v360) |
| GET | `/api/utility/{u}/meter-groups/{id}/heat-limit` | *(v3.9.0)* Heizgrenze-Vorschlag der Gruppe, wie beim Zähler |
| GET | `/api/utility/{u}/readings` | Ablesungen |
| POST | `/api/utility/{u}/readings` | anlegen; seit v3.1.0 mit `client_ref` (gleiche Kennung am selben Zähler → `200` mit `duplicate: true` statt eines zweiten Stands) und `attachment_id` (Foto) — [s. u.](#ablesungen-client_ref-attachment_id-v310-additiv) |
| PATCH | `/api/utility/{u}/readings/{id}` | ändern; seit v3.1.0 auch `attachment_id` (`null` löst das Foto); auf einen Zähler mit Verbrauch je Zeitraum umhängen → `400` `errors.reading.periodMeter`; seit v3.9.0 `is_verified` und `is_billing_only` — [s. u.](#ablesungen-is_verified-is_billing_only-v390-additiv) |
| DELETE | `/api/utility/{u}/readings/{id}` | löschen (ein Foto wird gelöst; es bleibt seit v3.15.0 unter „Dokumente“ ohne Bezug) |
| POST | `/api/utility/{u}/meters/{id}/readings/import-csv` | CSV-Bulk-Import; `?dry_run=1` liest nur (Vorschau, v2.12.0); seit v3.1.0 Kopfzeilen und Datumsschreibweisen aller Sprachen — s. u. |
| POST | `/api/utility/{u}/meters/{id}/import-series` | *(v3.1.0)* Zeitreihe aus einem Portal mit Spaltenzuordnung `{csv, mapping}`, zu Tageswerten verdichtet; `?dry_run=1` liest nur — [Zeitreihe importieren](#zeitreihe-importieren-v310); seit v3.3.0 Werte im Takt von 15, 30 oder 60 Minuten zusätzlich je Viertelstunde (`intervals`) |
| POST | `/api/utility/strom/meters/{id}/import-evcc` | *(v3.2.0)* Ladevorgänge aus dem CSV-Export von evcc `{csv, counters?, loadpoint?}`, dazu die Zählerstände der Wallbox; `?dry_run=1` liest nur — [Ladevorgänge aus evcc](#ladevorgänge-aus-evcc-v320) |
| POST | `/api/utility/strom/meters/{id}/sync-evcc` | *(v3.2.0)* dasselbe direkt von evcc im Heimnetz (`evcc_endpoint`) `{counters?, loadpoint?}`; `?dry_run=1` liest nur, `502` bei Fehlern von evcc |
| GET | `/api/utility/{u}/periods` | *(v3.1.0)* Verbrauch je Zeitraum, nach Beginn sortiert; `?meter_id=` nur dieser Zähler — [Verbrauch je Zeitraum](#verbrauch-je-zeitraum-v310) |
| POST | `/api/utility/{u}/periods` | *(v3.1.0)* Zeitraum anlegen `{meter_id, from, to, value}` oder `{meter_id, month, value}`; `client_ref` wie bei Ablesungen (`200` mit `duplicate: true`) |
| PATCH | `/api/utility/{u}/periods/{id}` | *(v3.1.0)* Zeitraum ändern |
| DELETE | `/api/utility/{u}/periods/{id}` | *(v3.1.0)* Zeitraum löschen |
| POST | `/api/utility/{u}/meters/{id}/periods/import-csv` | *(v3.1.0)* Zeiträume aus CSV (`monat;wert[;notiz]` oder `von;bis;wert[;notiz]`); `?dry_run=1` liest nur |
| **GET** | **`/api/readings-overview`** | **alle aktiven kumulativen Zähler + letzte Ablesung (F1004, v1.6.0); seit v3.1.0 mit `capture`, `last_period` und `role`** |
| GET | `/api/utility/{u}/meters/{id}/reading-checks` | *(v3.9.0)* Zwischenablesung prüfen: Stände mit gemeinsamem Versatz (`checks`), doppelt eingetragene (`duplicates`), Hinweis auf die Analyse-Zäsur (`level_shift`) — [Zwischenablesung prüfen](#zwischenablesung-prüfen-v390) |
| GET | `/api/utility/{u}/meters/{id}/reading-expectation` | *(v3.13.0)* erwartete Menge zwischen zwei Ständen nach dem Wetter (`?from=&to=[&exclude=]`) für die Rückfrage beim Eintragen — [Erwartung beim Eintragen](#erwartung-beim-eintragen-v3130) |
| POST | `/api/utility/{u}/meters/{id}/reading-expectations` | *(v3.13.0)* dieselbe Erwartung für viele Abstände in einer Anfrage (`{pairs: [{from, to}, …]}` → `{expectations: […]}`), für die Vorschau eines CSV-Imports; schreibt nichts, auch mit Lese-Schlüssel — [Erwartung beim Eintragen](#erwartung-beim-eintragen-v3130) |
| GET | `/api/utility/{u}/meters/{id}/standing-readings` | *(v3.14.0, GitHub #69)* Lücken mit stehenden Ständen aus Home Assistant und je Lücke die Stände, die „Stehende Stände entfernen“ löschen würde — [Stehende Stände entfernen](#stehende-stände-entfernen-v3140) |
| POST | `/api/utility/{u}/meters/{id}/standing-readings/remove` | *(v3.14.0)* die stehenden Stände einer Lücke löschen `{changed_on, ids?}`, mit Eintrag im Verlauf (Rückgängig) — [Stehende Stände entfernen](#stehende-stände-entfernen-v3140) |
| GET | `/api/utility/{u}/deliveries` | Lieferungen (Heizöl/Pellets) |
| POST | `/api/utility/{u}/deliveries` | anlegen |
| PATCH | `/api/utility/{u}/deliveries/{id}` | ändern |
| DELETE | `/api/utility/{u}/deliveries/{id}` | löschen |
| GET | `/api/utility/{u}/meters/{id}/stock-history` | Tank-Bestandskurve; seit v2.10.0 Tankbuch mit Stützstellen und Schätzbeginn — s. u. |
| GET | `/api/utility/{u}/contracts` | Verträge; seit v3.4.0 je Vertrag `phase` und `values_on` ([s. u.](#verträge-phase-values_on-v340-additiv)); *(v3.7.0)* Zuständigkeit wie beim Zähler |
| POST | `/api/utility/{u}/contracts` | anlegen; *(v3.7.0)* mit `assignee_id`; seit v3.1.0 Fernwärme mit Leistungs- und Messpreis, Antwort ggf. mit `warnings` — [s. u.](#verträge-fernwärme-fixkosten-warnings-v310-additiv); für eine Zählergruppe mit `meter_group_id` ([Gruppenvertrag](#gruppenvertrag-v310)); Strom mit `grid_reduction`, Preismodell `price_model`/`dynamic`, Einspeisung mit `revenue_statements` ([s. u.](#verträge-reduziertes-netzentgelt-preismodell-gutschriften-v310-additiv)); seit v3.3.0 Strom mit `grid_tou` ([zeitvariables Netzentgelt](#verträge-zeitvariables-netzentgelt-modul-3-v330-additiv)) |
| GET | `/api/utility/{u}/contracts/{id}` | einzeln; seit v3.4.0 mit `phase` und `values_on` |
| PATCH | `/api/utility/{u}/contracts/{id}` | ändern; wie beim Anlegen |
| DELETE | `/api/utility/{u}/contracts/{id}` | löschen |
| POST | `/api/utility/{u}/contracts/{id}/prices/import-csv` | *(v3.1.0)* Monatspreise aus einer Datei (`monat;ct_kwh[;grundpreis]`), setzt `price_model: "monthly"`; `?dry_run=1` liest nur |
| GET | `/api/market-prices` | *(v3.1.0)* Großhandelspreise Strom (Day-Ahead DE/LU) als Monatsmittel, mit Namensnennung — [Börsenstrompreise](#börsenstrompreise-und-dynamik-check-v310) |
| POST | `/api/market-prices/import-csv` | *(v3.1.0)* Börsenpreise aus einer Datei (SMARD-Download oder `JJJJ-MM;€/MWh`); `?dry_run=1` liest nur |
| POST | `/api/market-prices/sync-smard` | *(v3.1.0)* Monatswerte von SMARD holen — nur auf Knopfdruck |
| POST | `/api/market-prices/sync-smard-intervals` | *(v3.3.0)* Börsenpreise eines Jahres je Viertelstunde von SMARD holen, `?year=` (Standard Vorjahr) — nur auf Knopfdruck, `502` bei Fehlern von SMARD — [Flexibilität](#flexibilität-bewerten-v330) |
| GET | `/api/utility/{u}/consumption` | Monatsverbrauch (utility-weit) |
| GET | `/api/utility/{u}/meters/{id}/consumption` | Verbrauch + Anomalien + Regressionen |
| GET | `/api/utility/{u}/meters/{id}/contract-status` | Saldo je Vertrag; seit v2.5.1 mit `special_payments[]` (Einzelposten, Gas/Strom/Fernwärme, seit v3.5.0 auch Wasser); seit v2.8.0 nach Kalender bis heute, seit v2.9.0 tagesgenau mit Kündigungsstichtag, seit v3.4.0 mit `phase` — s. u. — und `min_term_end`, `price_guarantee_until`, `auto_renews` ([Schaubilder](#schaubilder-energiefluss-und-zeitstrahl-v340-additiv)) sowie `successor` ([Folgevertrag](#erledigt-mit-verlauf-v340)) |
| GET | `/api/utility/{u}/meters/{id}/forecast` | Prognose mit Unsicherheitsband, Klimanormal und Hinweisen (v2.8.0); seit v3.1.0 CO₂-Preis-Szenario `?co2_scenario_eur_t=&co2_scenario_from=` — s. u. |
| POST | `/api/forecast/scenario` | *(v3.6.0)* Prognose-Werkstatt: Szenario gegen den Ausgangsfall rechnen (Winter, Raumtemperatur, Maßnahmen, Tarif, Modell, Budget); schreibt nichts — [s. u.](#post-apiforecastscenario--prognose-werkstatt-v360-f1031-additiv) |
| POST | `/api/forecast/scenario/household` | *(v3.15.0)* Werkstatt „Haushaltsrechnung“: Heizung, Strom und PV des Hauses zusammen im Normaljahr (Heizungstausch auch bei Gas, Strom der Wärmepumpe aus dem eigenen Vertrag und der PV, Anschaffung, bezahlt gemacht, Empfindlichkeit); schreibt nichts — [s. u.](#post-apiforecastscenariohousehold--haushaltsrechnung-v3150) |
| POST | `/api/forecast/scenario/stages` | *(v3.15.0)* Werkstatt in drei Stufen: das Haus heute, nach dem Sparen, nach der Investition (Treppe, Heizflächen und Hybrid, PV und Speicher, Geld Monat für Monat, Suche im Budget, Rechenweg); schreibt nichts — [s. u.](#post-apiforecastscenariostages--werkstatt-in-drei-stufen-v3150) |
| POST | `/api/forecast/scenario/stages/uncertainty` | *(v3.15.0)* Wie sicher ist das? Spannen, „trägt sich in x von 100 Fällen“, bezahlt nach, Tornado, für die Wahl und die Vorschläge (Sobol mit Owen-Verwürfelung); schreibt nichts — [s. u.](#post-apiforecastscenariostagesuncertainty--wie-sicher-ist-das-v3150) |
| POST | `/api/forecast/scenario/stages/report.pdf` | *(v3.15.0)* Bericht der Werkstatt als PDF: derselbe Körper wie `/stages`, dazu `detail` (`short` Kapitel 1 bis 5, `full` alles); schreibt nichts — [s. u.](#post-apiforecastscenariostagesreportpdf--bericht-der-werkstatt-als-pdf-v3150) |
| GET | `/api/utility/{u}/meters/{id}/tariff-comparison` | Tarifvergleich echt vs. Schatten (Rückblick); seit v3.3.0 rechnet ein dynamischer Schattenvertrag mit dem eigenen Lastgang, wo Viertelstunden vorliegen (`dynamic_profile_months`) — [Dynamik-Check](#börsenstrompreise-und-dynamik-check-v310); *(v3.15.0)* ein Monat ohne Börsenpreis nimmt denselben Monat aus einem der drei Vorjahre an (gezählt in `dynamic_assumed_months`); gibt es dort keinen Preis, steht er in `dynamic_missing_months` und zählt nicht (bis v3.14 still der Vormonat) |
| GET | `/api/utility/{u}/meters/{id}/dynamic-tariff-check` | *(v3.15.0)* „Lohnt sich ein dynamischer Tarif?“ (nur Strom; jede andere Art antwortet `supported: false` ohne Angebote): jedes dynamische Angebot über die letzten zwölf vollen Monate gegen die abgerechneten Kosten, als Spanne. `period`, `quarter_hour_from` (Länderkern), `attribution`, `load_months[]` (Monate, für die sich das Laden der Viertelstundenpreise lohnt) mit `load_for` (`own`: eigene Viertelstunden, `shapes`: ohne sie für die zwei Lastformen, sonst `null`), *(v3.15.1, additiv)* `series_missing[]` (`id`, `name`: Subzähler mit eigenem Vertrag oder Zählwerke der Gruppe ohne Viertelstunden; dann ist der Lastgang des Vertrags nicht bekannt), `metering` (Obergrenzen MsbG: `case`, `cap_eur`, `current_cap_eur`, `extra_eur_year`, `one_off_eur`), `offers[]` mit `months[]` (`basis` own, month_mean, previous_year, missing, no_real; `resolution` 15 oder 60), `counts`, `missing_months`, `profile` (own, own_band, unknown), `profile_band` und `totals` (`delta_eur` = dynamisch − Rechnung, positiv heißt teurer; `…_low`/`…_high`). Liest nur — [Strom](../verstehen/02-strom.md#dynamische-tarife-v310) |
| GET | `/api/utility/{u}/meters/{id}/tariff-switch` | Wechselentscheidung ab Wechseltermin; optional `?switch_date=YYYY-MM-DD` |
| GET | `/api/para14a` | *(v3.15.0)* § 14a EnWG: Modul 1 oder 2 für eine Wärmepumpe oder Wallbox; Vorbelegung aus den eigenen Daten, Eingaben als Parameter, schreibt nichts — [s. u.](#get-apipara14a--modul-1-oder-2-v3150) |
| GET | `/api/utility/{u}/meters/{id}/bill-check` | Rechnungsprüfung: Abschnitte je Ablesung und Brennwertwechsel bzw. Preisstichtag, mit Kosten, `?from=&to=` (F1012; bis v3.0 nur Gas, seit v3.1.0 Gas, Strom, Wasser, Fernwärme, sonst 400) — [s. u.](#get-apiutilityumetersidbill-checkfromto-f1012-v250-alle-arten-seit-v310) |
| GET | `/api/utility/{u}/meters/{id}/billing-periods` | *(v3.6.0)* Abrechnungsperioden des Zählers aus Rechnungen und Stichtag mit Menge, Kosten, Abschlägen, Saldo; `?months=1` mit Monatsreihe — [Abrechnungsperioden](#abrechnungsperioden-v360) |
| GET | `/api/utility/{u}/billing-periods` | *(v3.6.0)* dasselbe für die ganze Art (Zähler ohne Elternzähler, ohne Verbrauch je Zeitraum) |
| GET | `/api/utility/{u}/meters/{id}/heat-limit` | *(v3.9.0)* Heizgrenze-Vorschlag des Zählers `{heat_limit}` wie bei `…/consumption?heat_limit=1`, mit Vorschlag dazu `effect` (Saldo und Abschlag des laufenden Vertrags vorher und nachher) — [Heizgrenze-Vorschlag](#heizgrenze-vorschlag-v390) |
| GET | `/api/utility/{u}/bills` | *(v3.1.0)* Versorgerrechnungen, die neueste zuerst; `?meter_id=` nur dieser Zähler — [Versorgerrechnungen](#versorgerrechnungen-v310) |
| POST | `/api/utility/{u}/bills` | *(v3.1.0)* Rechnung erfassen; `201` |
| PATCH | `/api/utility/{u}/bills/{id}` | *(v3.1.0)* Rechnung ändern |
| DELETE | `/api/utility/{u}/bills/{id}` | *(v3.1.0)* Rechnung löschen; Belege werden frei, eine gebuchte Sonderzahlung bleibt im Vertrag |
| GET | `/api/utility/{u}/bills/{id}/check` | *(v3.1.0)* eigene Rechnung gegen die des Versorgers: Abweichung, Urteil, Gründe |
| POST | `/api/utility/{u}/bills/{id}/book` | *(v3.1.0)* Ergebnis als Sonderzahlung im Vertrag buchen (einmal je Rechnung) |
| GET | `/api/feed-in-payouts` | *(v3.13.0)* Auszahlungen der Einspeisung, nach Tag; `?meter_id=` nur dieser Zähler — [Auszahlungen der Einspeisung](#auszahlungen-der-einspeisung-v3130) |
| POST | `/api/feed-in-payouts` | *(v3.13.0)* Auszahlung erfassen; `201` |
| PATCH | `/api/feed-in-payouts/{id}` | *(v3.13.0)* Auszahlung ändern |
| DELETE | `/api/feed-in-payouts/{id}` | *(v3.13.0)* Auszahlung löschen; Antwort `{deleted, payout}` mit dem gelöschten Eintrag |
| GET | `/api/benchmarks/efficiency` | Effizienzklasse pro Heizquelle; seit v2.10.0 mit Abdeckung und energieausweis-naher Kennzahl — s. u. |
| GET | `/api/benchmarks/comparison` | *(v3.1.0)* Einordnung des Jahresverbrauchs an eigenen Vergleichswerten (Haushaltsstrom, Heizung je m²; seit v3.6.0 mit Ampel `rating`, Wasser je Person und fehlenden Angaben `missing`), `?year=` (Standard Vorjahr) — [Einordnung](#einordnung-get-apibenchmarkscomparison-v310) |
| GET | `/api/heat-pump` | *(v3.1.0)* Jahresarbeitszahl je Wärmepumpe: Wärme ÷ Strom je Monat und Jahr, `?year=` (Standard Vorjahr) — [Wärmepumpe](#jahresarbeitszahl-der-wärmepumpe-v310) |
| GET | `/api/flexibility` | *(v3.3.0)* Flexibilität eines Jahres aus Verbrauch und Börsenpreis je Viertelstunde: je Stromzähler Profilfaktor und Vorteil, Speicher, § 14a Modul 3; *(v3.6.0)* dazu `insights` — Ampel, Hebel, Zeitfenster, Sonnenstrom; `?year=` (Standard Vorjahr), *(v3.6.0)* `?summary=1` nur die Zahl der Ergebniskarte — [Flexibilität](#flexibilität-bewerten-v330) |
| GET | `/api/intervals` | *(v3.3.0)* Index der Viertelstundenreihen (Verbrauch je Zähler, Börsenpreise) |
| DELETE | `/api/intervals/{id}` | *(v3.3.0)* eine Viertelstundenreihe löschen; Zählerstände und Tageswerte bleiben |
| GET | `/api/energy-flow/days` | *(v3.5.0)* Tage und Monate mit Viertelstunden des Netzbezugs, Vorbelegung für den Tagesfilm — [Tagesfilm](#tagesfilm-energiefluss-je-viertelstunde-v350) |
| GET | `/api/energy-flow/day` | *(v3.5.0)* Energiefluss eines Tages je Viertelstunde, `?date=JJJJ-MM-TT` — [Tagesfilm](#tagesfilm-energiefluss-je-viertelstunde-v350) |
| GET | `/api/energy-flow/typical-day` | *(v3.5.0)* typischer Tag eines Monats (Mittel je Viertelstunde), `?month=JJJJ-MM` — [Tagesfilm](#tagesfilm-energiefluss-je-viertelstunde-v350) |
| GET | `/api/recommendations` | statistische Empfehlungen |
| POST | `/api/recommendations/{id}/dismiss` | Empfehlung ausblenden; `{until?}`, sonst 30 Tage — seit v3.4.0 mit Frist (`evidence.deadline`) mindestens bis dahin; Antwort zusätzlich `until` und `activity_id` |
| DELETE | `/api/recommendations/{id}/dismiss` | Ausblenden zurücknehmen (v2.12.0); eine nicht ausgeblendete ID ist kein Fehler |
| GET | `/api/rights` | *(v3.11.0)* Hinweise zu deinen Rechten als Kunde: alle Befunde der Prüfungen, auch außerhalb des Fensters; `?utility=`, `?meter_id=`, `?contract_id=`, `?bill_id=`, `?check=`, `?todo=1` — [Rechte als Kunde](#rechte-als-kunde-v3110) |
| POST | `/api/letters/render` | *(v3.11.0)* Brief zu einem Befund aus fester Vorlage, immer Deutsch: `{finding_id, kind?, format: text\|pdf, sender, recipient, place, refs, extra}`; *(v3.12.0)* statt des Befunds `utility` und `contract_id` → Text (`{subject, lines, text, gaps, …}`) oder PDF (DIN 5008, Fensterumschlag); schreibt nichts, auch mit Lese-Schlüssel — [s. u.](#brief-zu-einem-befund-v3110) |
| GET | `/api/reminders` | Termine + Fälligkeitsstatus; seit v3.4.0 `last_done_by` (wer zuletzt erledigt hat, aus dem Verlauf); seit v3.5.0 je Termin `assignee`, `assignee_id`, `assignee_former` — [Zuständig](#zuständig-an-terminen-v350); *(v3.7.0)* `assignee_inherited` (Person des Zählers, wenn der Termin keine eigene hat) |
| POST | `/api/reminders` | anlegen; seit v3.5.0 optional `assignee` (Name) und `assignee_id` (Person); *(v3.7.0)* `utility` und `meter_id` (Termin am Zähler) |
| PATCH | `/api/reminders/{id}` | ändern; seit v2.12.0 auch `last_done` (Datum oder `null`) — für „Rückgängig" nach „Erledigt"; seit v3.5.0 `assignee`/`assignee_id` |
| DELETE | `/api/reminders/{id}` | löschen |
| POST | `/api/reminders/{id}/done` | erledigt, Recurrence fortschreiben; `{done_date?, note?, attachment_id?}` — seit v3.4.0 mit Eintrag im Verlauf, Antwort zusätzlich `activity_id` |
| GET | `/api/tenancies` | *(v3.1.0)* Mietverhältnisse, das jüngste zuerst — [Mietverhältnis](#mietverhältnis-v310) |
| POST | `/api/tenancies` | *(v3.1.0)* Mietverhältnis anlegen |
| PATCH | `/api/tenancies/{id}` | *(v3.1.0)* ändern; Listen (`prepayments`, `prices`, `fixed_costs`) jeweils ganz |
| DELETE | `/api/tenancies/{id}` | *(v3.1.0)* löschen samt Abrechnungen; deren Belege werden frei |
| GET | `/api/tenancies/{id}/budget` | *(v3.1.0)* Hilfsrechnung für den laufenden Abrechnungszeitraum: Vorauszahlung gegen erwartete Kosten; `?as_of=JJJJ-MM-TT` |
| GET | `/api/tenancies/{id}/statements` | *(v3.1.0)* Nebenkostenabrechnungen, die neueste zuerst |
| POST | `/api/tenancies/{id}/statements` | *(v3.1.0)* Abrechnung erfassen; `apply_prices`, `apply_prepayment` übernehmen Preise und neue Vorauszahlung |
| PATCH | `/api/tenancies/{id}/statements/{sid}` | *(v3.1.0)* Abrechnung ändern |
| DELETE | `/api/tenancies/{id}/statements/{sid}` | *(v3.1.0)* Abrechnung löschen; ihre Belege werden frei |
| GET | `/api/co2-costs` | *(v3.1.0)* CO₂-Preis im Brennstoff je Verbrauchsart, `?year=` (Standard Vorjahr) — [CO₂-Preis und Aufteilung](#co₂-preis-und-aufteilung-v310) |
| GET | `/api/co2-split` | *(v3.1.0)* CO₂-Kosten zwischen Mieter und Vermieter (CO2KostAufG), `?year=` |
| GET | `/api/reports/yearly.pdf` | PDF-Jahresbericht (Datei-Download; `?inline=1` zeigt ihn im Browser, v2.11.0) |
| GET | `/api/reports/yearly` | Jahresbericht als Daten für die Druckansicht (v3.1.0) |
| GET | `/api/reports/co2-split.pdf` | *(v3.1.0)* Anschreiben „Erstattung des Vermieteranteils“ bzw. Prüfergebnis als PDF, `?year=`, `?inline=1` |
| GET | `/api/reports/ev-charging` | *(v3.1.0)* Ladestrom-Nachweis für den Dienstwagen je Monat, `?meter_id=&year=&method=contract\|flat[&flat_ct=]` — [Ladestrom-Nachweis](#ladestrom-nachweis-v310) |
| GET | `/api/reports/ev-charging.csv` | *(v3.1.0)* dasselbe als CSV; `format`, `lang` wie bei den CSV-Exporten |
| GET | `/api/reports/ev-charging.pdf` | *(v3.1.0)* dasselbe als PDF mit Zählerständen und Unterschriftszeile; `?inline=1` |
| GET | `/api/ev-sessions` | *(v3.2.0)* gespeicherte Ladevorgänge aus evcc, neueste zuerst, `?meter_id=&year=`; mit beiden Parametern dazu Monatssummen `monthly` — [Ladevorgänge aus evcc](#ladevorgänge-aus-evcc-v320) |
| GET | `/api/agenda` | *(v3.1.0)* Fristen und Termine der nächsten `?days=` Tage (Standard 90) samt Überfälligem; Quelle für „Zu tun“ im Dashboard — [Agenda](#get-apiagendadays90-v310); seit v3.4.0 je Ereignis `occurrence`, `can_mark_done`, `done`, `title_key` |
| POST | `/api/agenda/done` | *(v3.4.0)* Hinweis abhaken `{uid, occurrence?, done_on?, note?, attachment_id?, cancelled?}`; `201` mit `{activity_id, entry, event}`, schon erledigt `200` mit `duplicate: true` — [Erledigt mit Verlauf](#erledigt-mit-verlauf-v340). Klasse C |
| GET | `/api/activity` | *(v3.4.0)* Verlauf erledigter Hinweise, neueste zuerst; `?from=&to=` (Tag des Erledigens), `?by=` (Personen-ID oder `person`, `key`, `integration`, `auto`, `none`), `?kind=` (kommagetrennt), `?ref=` (eine Kennung, etwa Vertrags-ID), `?limit=` (Standard 500, höchstens 5000). Klasse C |
| DELETE | `/api/activity` | *(v3.4.0)* Verlauf leeren: Einträge, die vor `?before=JJJJ-MM-TT` erledigt wurden, ohne Datum alle → `{deleted}` — nur Verwalter |
| GET | `/api/activity.csv` | *(v3.5.0)* der Verlauf als CSV zum Nachweis: Filter wie `GET /api/activity`, `?format=1\|local&lang=`; Spalten Datum, Aktion, Titel, Wer, Grund, Notiz; ohne Durchgestrichenes — [Verlauf als CSV](#verlauf-als-csv-v350). Klasse C |
| POST | `/api/activity/{id}/undo` | *(v3.4.0)* Rückgängig: streicht durch (`undone {at, by}`) und stellt zurück, was der Eintrag geändert hat → Eintrag mit `reverted` |
| PATCH | `/api/activity/{id}` | *(v3.4.0)* Notiz ändern `{note}` (bis 500 Zeichen) |
| GET | `/api/calendar.ics` | *(v3.1.0)* Dieselben Ereignisse als Kalender-Abo (iCalendar, 365 Tage) — [Kalender](#get-apicalendarics-v310); *(v3.7.0)* `?person=<id>` nur, was bei dieser Person liegt |
| GET | `/api/summary` | *(v3.1.0)* Kennzahlen je Zähler für Home Assistant und Skripte, `?utility=&meter=` — [Kennzahlen](#get-apisummary-v310) |
| GET | `/api/dashboard` | *(v3.15.0)* die Startseite in einer Anfrage (Klasse C, für die eigene Oberfläche): `?utilities=gas,strom,…` (unbekannte Art `400` `errors.common.unknownUtility`), `&billing=1` dazu die Abrechnungsjahre. Antwort `{parts: {Schlüssel: {status, data} oder {status, error, code}}}`; jeder Teil ist die Antwort seiner Einzelroute (`consumption.<art>`, `billing_periods.<art>`, `efficiency`, `strom_saldo`, `pv_summary`, `summary` wie `/api/summary` ohne ETag, `comparison`, `agenda` mit 90 Tagen, `recommendations`, `inbox`, `rights`, `reminders`, bei Lieferarten `meters.<art>` und `stock_history.<art>.<zähler>`); ein Fehler bleibt bei seinem Teil. Die Einzelrouten bleiben. `&parts=agenda,inbox,…` wählt Teile nach dem Namen vor dem Punkt (unbekannt `400` `errors.common.valueInvalid`), ohne `parts` kommen alle; die Seitenleiste fragt so nur ihre Teile |
| GET | `/api/todo` | *(v3.9.0)* die Liste „Zu tun“ für einen Sensor: `count`, `overdue`, `next`, `items`; *(v3.10.0)* `soon`, `next_upcoming`; *(v3.15.0)* je Punkt `occurrence`, `can_mark_done`, `done_means`, `done_hint` — [Zu tun](#get-apitodo-v390) |
| POST | `/api/todo/done` | *(v3.15.0)* einen Punkt aus „Zu tun“ abhaken `{uid, occurrence}`, wie in der App; Schlüssel `read_todo` oder mit Schreibrecht — [Abhaken](#post-apitododone-v3150) |
| GET | `/api/calendar` | *(v3.15.0)* der Kalender für Home Assistant als JSON: Einträge mit eigenem Datum und die Abschläge, `?days=` — [Kalender als JSON](#get-apicalendar-v3150) |
| GET | `/api/homeassistant/notify` | *(v3.9.0)* Stand der Benachrichtigungen an Home Assistant, ohne Webhook-ID und Token — [Benachrichtigungen](#benachrichtigungen-an-home-assistant-v390). Klasse C |
| PATCH | `/api/homeassistant/notify` | *(v3.9.0)* Benachrichtigungen speichern und einschalten (nur Verwalter) |
| POST | `/api/homeassistant/notify/test` | *(v3.9.0)* Testnachricht an das eingestellte Ziel, `{ok, status, error, target}` (nur Verwalter) |
| GET | `/api/attachments` | *(v3.1.0)* Belege: Index und Speicherbelegung `usage` — [Belege](#belege-und-texterkennung-v310) |
| POST | `/api/attachments` | *(v3.1.0)* Beleg hochladen: Datei als roher Body, `?kind=reading_photo` (bzw. `bill_pdf`, `statement_pdf`, `other`), optional `&name=`; `201` mit dem Indexeintrag |
| GET | `/api/attachments/{id}` | *(v3.1.0)* Datei eines Belegs (Foto, PDF) |
| DELETE | `/api/attachments/{id}` | *(v3.1.0)* Beleg löschen; der Verweis am Datensatz verschwindet mit |
| POST | `/api/ocr/reading` | *(v3.1.0)* Zählerstand aus einem Ablesefoto lesen `{attachment_id}` — über den eigenen Texterkennungsdienst im Heimnetz, `502` bei Fehlern des Dienstes |
| GET | `/api/inbox` | *(v3.7.0)* Posteingang: Dokumente, Warteschlange, Anbieter — [Posteingang](#posteingang-v370) |
| POST | `/api/inbox` | *(v3.7.0)* PDF ablegen (roher Body, `?name=`, oder JSON `{name?, pdf_base64}`, *(v3.13.0)* oder als Formular wie ein Beleg); `409 errors.inbox.duplicate` bei gleicher Prüfsumme; auch mit einem Schlüssel „Posteingang“ |
| GET | `/api/inbox/review` | *(v3.7.0)* Prüfliste: nur die markierten Felder |
| GET | `/api/inbox/draft` | *(v3.7.0)* Haushalt aus Dokumenten: Entwurf über alle ausgelesenen Dokumente (`?documents=` Auswahl) — [Entwurf](#haushalt-aus-dokumenten-v370) |
| POST | `/api/inbox/draft/apply` | *(v3.7.0)* Auswahl aus dem Entwurf übernehmen `{items, confirm?, choose?, documents?}`. *(v3.15.0)* Nur die Verwaltung (Mitglieder `403` `errors.auth.adminOnly`); den Entwurf (`GET`) sehen alle |
| POST | `/api/inbox/folder` | *(v3.7.0)* Überwachten Ordner `posteingang/` einlesen (nur Verwalter) — [Ordner](#ordner--post-apiinboxfolder) |
| POST | `/api/inbox/queue` | *(v3.7.0)* Dokumente zum Auslesen vormerken `{ids?}` |
| DELETE | `/api/inbox/queue` | *(v3.7.0)* Warteschlange abbrechen |
| GET | `/api/inbox/cloud` | *(v3.7.0)* Auslesen in der Cloud: Stand und Anbieter (Name, Ziel-Host, Hinweistext), nie der Schlüssel — nur `has_key` — [Auslesen in der Cloud](#get-apiinboxcloud--patch-apiinboxcloud-v370) |
| PATCH | `/api/inbox/cloud` | *(v3.7.0)* Auslesen in der Cloud speichern und einschalten (nur Verwalter) |
| GET | `/api/inbox/cloud/models` | *(v3.7.0)* Modelle des eingerichteten Cloud-Diensts, der Schlüssel bleibt auf dem Server (nur Verwalter) — [Modellliste](#get-apiinboxcloudmodels--get-apiinboxlocalcheck-v370-karte-auslesen) |
| GET | `/api/inbox/local/check` | *(v3.7.0)* „Verbindung prüfen“ für den eigenen Dienst im Heimnetz (nur Verwalter) |
| GET | `/api/inbox/{id}` | *(v3.7.0)* Vorschau: Auslesung mit Belegstellen, Zuordnung, Vorschläge mit Abgleich |
| PATCH | `/api/inbox/{id}` | *(v3.7.0)* Zuordnung, Korrekturen (`edits`), Art, Status, Notiz |
| DELETE | `/api/inbox/{id}` | *(v3.7.0)* Dokument löschen |
| POST | `/api/inbox/{id}/classify` | *(v3.7.0)* Art erkennen `{pages, consent?, fresh?}` |
| POST | `/api/inbox/{id}/extract` | *(v3.7.0)* Felder lesen und prüfen `{pages, consent?, fresh?}` |
| POST | `/api/inbox/{id}/apply` | *(v3.7.0)* Angehakte Vorschläge übernehmen `{proposals: [id]}`; danach die Kernaussage (`gist`), bei einer Rechnung samt Prüfung |
| POST | `/api/inbox/{id}/remind` | *(v3.7.0)* Termin zu einem abgelegten Dokument (Mahnung) `{date}` |
| GET | `/api/documents` | *(v3.15.0)* alle Dokumente mit Namen und Stellen; `?count=1` nur die Zahl — [Dokumente](#dokumente--get-apidocuments) |
| PATCH | `/api/documents/{id}` | *(v3.15.0)* Name ändern `{label}`, leer = wieder der gebildete |
| POST | `/api/documents/{id}/links/{type}/{u}/{target}` | *(v3.15.0)* Dokument an Vertrag, Zähler oder Rechnung hängen |
| DELETE | `/api/documents/{id}/links/{type}/{u}/{target}` | *(v3.15.0)* dort wieder lösen, das Dokument bleibt |
| GET | `/api/utility/{u}/dossier` | *(v3.7.0)* Akte eines Zählers (`?meter_id=`) oder Vertrags (`?contract_id=`) — [Akte](#akte--get-apiutilityudossier) |
| GET | `/api/export/{u}/monthly.csv` | Monatsaggregate als CSV; `?format=1` (Standard) oder `?format=local&lang=` *(v3.1.0)* — [CSV-Formate](#csv-formate-v310); *(v3.6.0)* `?period=billing`: eine Zeile je Abrechnungsperiode ([Abrechnungsperioden](#abrechnungsperioden-v360)) |
| GET | `/api/export/{u}/readings.csv` | Ablesungen als CSV (kumulativ); `format`, `lang` wie oben |
| GET | `/api/export/{u}/deliveries.csv` | **v1.4.2** Lieferungen als CSV (Heizöl/Pellets); `format`, `lang` wie oben |
| GET | `/api/export/{u}/periods.csv` | *(v3.1.0)* Verbrauch je Zeitraum als CSV, alle Zähler der Art; `format`, `lang` wie oben |
| GET | `/api/export/temperatures.csv` | Temperaturreihe als CSV; `format`, `lang` wie oben |
| GET | `/api/backup/export` | Vollständige Sicherung (JSON); seit v3.1.0 mit den Belegen (`attachment_files`), `?attachments=0` ohne die Dateien — [s. u.](#snapshots-und-import-v260); seit v3.3.0 immer mit den Viertelstundenreihen (`interval_files`) |
| POST | `/api/backup/import` | Sicherung einspielen; `?dry_run=1` prüft nur, `?allow_without_snapshot=1` s. 409; seit v3.2.0 nur Verwalter |
| POST | `/api/household/setup` | *(v3.14.0)* Haushalt einrichten: je gewählter Verbrauchsart ohne Zähler genau einer, je Lieferart ein Tank (Größe und Bestand, beide leer: später), setzt `active_utilities` (Wahl und eingeschaltete Arten mit Zählern); idempotent; nur Verwalter — [s. u.](#haushalt-einrichten-und-neu-anfangen-v3140) |
| POST | `/api/household/reset` | *(v3.14.0)* neu anfangen `{mode: empty \| keep_structure, confirm}`: immer mit Snapshot `pre-reset-…` davor, Wort zur Bestätigung (sonst `422`); nur Verwalter, kein Werkzeug der KI — [s. u.](#haushalt-einrichten-und-neu-anfangen-v3140) |
| POST | `/api/household/import-csv` | *(v3.14.0)* Umzug aus einer anderen App: Stände mehrerer Zähler aus einer Datei, zusätzlich in den Haushalt `{csv, preset?, mapping?, series?}`; `?dry_run=1` liest nur; vorher Sicherung `pre-import-…`; nur Verwalter — [s. u.](#umzug-aus-einer-anderen-app-v3140) |
| POST | `/api/household/import-format` | *(v3.15.0)* erkennt das Format einer Datei für den Umzug an ihrem Kopf `{csv}` → `{format}`: `null` oder `{id, name, mapping, evidence}`; schreibt nichts, wendet nichts an; nur Verwalter — [s. u.](#format-erkennen-v3150) |
| POST | `/api/backup/snapshot` | Snapshot ablegen; seit v3.15.1 nennt die Antwort [beschädigte Belege](#damaged-receipts) |
| GET | `/api/backup/snapshots` | Snapshots: Name, Größe, Zeitpunkt, Anlass *(v2.6.0)* |
| GET | `/api/backup/snapshots/{name}` | Snapshot herunterladen (Datei) *(v2.6.0)* |
| POST | `/api/backup/snapshots/{name}/restore` | Snapshot einspielen (vorher Sicherung des jetzigen Stands) *(v2.6.0)*; seit v3.2.0 nur Verwalter |
| DELETE | `/api/backup/snapshots/{name}` | Snapshot löschen *(v2.6.0)*; seit v3.4.0 nur Verwalter |
| POST | `/api/backup/followup` | *(v3.14.0)* Liste „Wieder in Betrieb“: `{"done": "access"}` erledigt einen Punkt von Hand — [s. u.](#wieder-in-betrieb-nach-dem-einspielen-v3140); nur Verwalter |
| DELETE | `/api/backup/followup` | *(v3.14.0)* Merker „Wieder in Betrieb“ weg (alles erledigt oder ausgeblendet); nur Verwalter |
| GET | `/api/strom-saldo` | Strom-Saldo (Bezug − PV-Einspeisung), F1005 |
| GET | `/api/pv-summary` | PV-Eigenverbrauch + Autarkiequote, F1005; seit v2.10.0 über gemeinsam abgedeckte Monate, mit Ersparnis — s. u.; seit v3.1.0 Speicher, Amortisation, Annahme für ein Balkonkraftwerk und Hinweis zu § 51 EEG ([PV](#pv-speicher-balkonkraftwerk-amortisation-v310-additiv)); seit v3.4.0 Energiefluss je Monat und Jahr (`flow`) ([Schaubilder](#schaubilder-energiefluss-und-zeitstrahl-v340-additiv)) |
| GET | `/api/demo/status` | Demo-Daten verfügbar/Store leer? (F1007); seit v3.2.0 mit `personas` — [Beispielhaushalte](#beispielhaushalte-v320) |
| POST | `/api/demo/leave` | *(v3.14.0)* Beispielhaushalt verlassen `{to: before \| empty}`: Stand davor (gemerkter Snapshot, fehlt er `409`) oder leer; nur Verwalter — [Beispielhaushalte](#beispielhaushalte-v320) |
| POST | `/api/demo/import` | Demo-Datensatz laden (F1007); seit v3.0.0 bis heute fortgeschrieben (Stände, Lieferungen, Temperaturen wie im Vorjahreszeitraum, Termine relativ zu heute); seit v3.2.0 `{persona}` für einen Beispielhaushalt, nur Verwalter |
| GET | `/api/auth/token` | API-Token-Status (nie der Token selbst), F1009; seit v3.2.0 nur Verwalter |
| POST | `/api/auth/token` | Token erzeugen (einmalig Klartext), F1009; seit v3.2.0 nur Verwalter |
| DELETE | `/api/auth/token` | Token widerrufen → API wieder offen, F1009; seit v3.2.0 nur Verwalter |
| **POST** | **`/api/ingest`** | **idempotenter Zählerstand-Push für Home Assistant (F1009); seit v3.1.0 auch als Stapel bis 500 Stände; seit v3.3.0 mit `timestamp` für Verbrauch je Viertelstunde** |
| POST | `/api/mcp` | *(v3.12.0, F1037)* KI-Schnittstelle (MCP, JSON-RPC über Streamable HTTP, nur JSON, ohne Sitzung): Fassung 2026-07-28 (`server/discover`, `_meta`) und die älteren mit `initialize` (2025-11-25, 2025-06-18). Ab Werk aus (`mcp_enabled`, `ET_MCP=off` sperrt fest) → `403`; immer mit KI-Schlüssel (`mcp`/`mcp_write`), sonst `401` mit `WWW-Authenticate`; ein anderer Schlüssel `403`; zu viele Anfragen oder eine nach falschen Schlüsseln gesperrte Adresse `429` mit `Retry-After`. Benachrichtigung → `202`; `GET`/`DELETE` → `405`. Apache und Synology: `…/api.php/api/mcp` — [KI-Schnittstelle](#ki-schnittstelle-mcp-v3120) |
| GET | `/api/mcp/journal` | *(v3.12.0)* Zugriffsprotokoll der KI-Schnittstelle `[{at, key_id, key_name, client, method, name, result, status, code, error_id, version, ms}]`, neueste zuerst, `?limit=` 1 bis 500 (Standard 100), ohne Argumente und Inhalte; nur Verwalter — [Zugriffsprotokoll](#zugriffsprotokoll) |
| GET | `/api/mcp/proposals` | *(v3.12.0)* offene Vorschläge der KI `[{id, kind, summary, key_name, status, created_at, expires_at}]` (ohne Nutzdaten), nur Verwalter |
| DELETE | `/api/mcp/proposals/{id}` | *(v3.12.0)* offenen Vorschlag in der App ablehnen (Karte „KI-Assistenten“), gleich von welchem Schlüssel → `{rejected: true}`; danach meldet `apply_proposal` `errors.mcp.proposal.rejected` und übernimmt nichts. Unbekannt, abgelaufen, übernommen oder schon abgelehnt → `404` `errors.mcp.proposal.gone`. Nur Verwalter. Nimmt keinen Schlüssel an: `Authorization: Bearer` → `403` `errors.mcp.proposal.noKey`, auch ohne Anmeldung (das gilt für alle Routen unter `/api/mcp/`). Nur aus der eigenen Oberfläche (`Sec-Fetch-Site: same-origin` oder eigener `Origin`), sonst `403` `errors.mcp.proposal.appOnly` |
| POST | `/api/mcp/proposals/{id}/apply` | *(v3.12.0)* offenen Vorschlag in der App übernehmen (Karte „KI-Assistenten“): dieselbe Schreibsperre und dieselben Prüfungen wie `apply_proposal`, gleich von welchem noch gültigen Schlüssel → `{proposal_id, kind, status: "applied", applied, skipped, failed, activity_ids, document?}`. Danach liefert `apply_proposal` dieses Ergebnis mit `repeated: true`. Unbekannt, abgelaufen, schon übernommen oder abgelehnt, Schlüssel widerrufen → `404` `errors.mcp.proposal.gone`; Bestand geändert → `409` (`errors.mcp.proposal.stale`, `errors.inbox.proposalStale`, `errors.mcp.reading.sameDay`); Schnittstelle aus → `403`. Nur Verwalter, CSRF wie die Oberfläche. Schlüssel und Herkunft wie beim Ablehnen: `403` `errors.mcp.proposal.noKey` bzw. `errors.mcp.proposal.appOnly`. Ohne Anmeldung kann ein Programm die Kopfzeilen eines Browsers nachbauen; dagegen hilft nur die Anmeldung |
| GET | `/api/mcp/status` | *(v3.12.0)* Stand für die Karte „KI-Assistenten“ `{enabled, setting, locked_by_env, share_identifiers, share_documents, apply_in_app, login_active}`: `setting` = Schalter `mcp_enabled`, `locked_by_env` = `ET_MCP=off`, `enabled` = beides zusammen. Nur Verwalter |

---

## 2. Ausgewählte Endpunkte im Detail

### `GET /api/readings-overview` *(F1004, v1.6.0)*

Aggregat-Endpunkt für die zentrale Zählerstand-Erfassung
(`#/zaehlerstaende`). Liefert in einem Roundtrip alle aktiven Zähler
der kumulativen Utilities (Gas/Strom/Wasser/Fernwärme) plus jeweils
die letzte reale (nicht-geplante) Ablesung als Validierungs-Baseline.
Delivery-Utilities (Heizöl/Pellets) sind ausgeschlossen — dort gibt
es keine Zählerstände, sondern Lieferungen.

```json
{
  "success": true,
  "data": {
    "rows": [
      {
        "utility": "gas",
        "utility_label": "Gas",
        "utility_icon": "🔥",
        "unit": "m³",              // Einheit des ZÄHLERSTANDS (seit v2.4.2)
        "consumption_unit": "kWh", // Einheit des VERBRAUCHS
        "color": "#f59e0b",
        "meter_id": "m_gas_main",
        "meter_name": "Hauptzähler Gas",
        "meter_icon": "🔥",
        "meter_notes": "Keller",
        "active_device_id": "d_gas_1",
        "last_reading": {
          "date": "2026-04-15",
          "counter": 12345.67,
          "is_estimated": false,
          "id": "20260415-3f2a9c1b",   // seit v2.6.0: „schon ein Stand heute → ersetzen"
          "device_id": "d_gas_1"       // seit v2.6.0: anderes Gerät → kein Rückgang
        },
        "expected_next_min": 12345.67,
        "typical_per_day": 4.2,        // seit v2.6.0: Median der letzten ≤ 10 Intervalle, null bei < 2
        "suspect_count": 0,            // seit v2.6.0: unbestätigte Verdachtsfälle (Home Assistant)
        "reading_count": 41,           // seit v2.13.0: Zahl der echten Stände (ohne geplante und verdächtige)
        "capture": "counter",          // seit v3.1.0: "counter" (Zählerstände) oder "period"
        "last_period": null,           // seit v3.1.0: letzter Zeitraum eines Zeitraum-Zählers
        "role": null                   // seit v3.1.0: Rolle des Zählers, null bei Arten ohne Rollen
      },
      {
        "utility": "waerme",
        "utility_label": "Heizwärme",
        "unit": "kWh",
        "consumption_unit": "kWh",
        "meter_id": "m_waerme_1",
        "meter_name": "Wärmezähler",
        "last_reading": null,
        "reading_count": 0,
        "capture": "period",
        "last_period": { "id": "p_3c9a…", "from": "2026-09-01", "to": "2026-09-30",
                         "value": 412.0, "value_unit": "consumption" },
        "role": "consumption",
        "…": "…"
      }
    ]
  }
}
```

**Seit v3.1.0** additiv: `capture` (Erfassungsart des Zählers, `counter` oder
`period`), `last_period` (`{id, from, to, value, value_unit}` des Zeitraums mit
dem spätesten Ende, sonst `null`) und `role` (Rolle des Zählers; `null` bei
Arten ohne Rollen — Gas, Fernwärme, PV-Einspeisung). Ein Zähler mit
`capture: "period"` hat keine Stände: Die Erfassung zeigt für ihn eine Karte
mit Monat und Verbrauch und speichert über `POST /api/utility/{u}/periods`
([Verbrauch je Zeitraum](#verbrauch-je-zeitraum-v310)).

**Seit v2.6.0** fließen verdächtige Stände (`is_suspect`) nicht in
`last_reading` ein — ein Home-Assistant-Push mit 0 wäre sonst die Basis der
nächsten Erfassung. `typical_per_day` trägt die Rückfrage „Das wären 400 kWh
am Tag, üblich sind 8". `reading_count` (seit v2.13.0) zählt die Stände, aus
denen ein Verbrauch entstehen kann: Einrichtungs-Checkliste und Leerzustände
fragen danach, ob es schon zwei gibt.

**`unit` gegen `consumption_unit` (seit v2.4.2, GitHub #21).** Ein Gaszähler
zählt Kubikmeter; kWh entsteht erst über den Umrechnungsfaktor. `unit` ist die
Einheit von `counter` und `expected_next_min`, `consumption_unit` die des
daraus berechneten Verbrauchs. Bis v2.4.1 fehlte `unit` in der Antwort, und
die Erfassungsmaske beschriftete den Gas-Zählerstand mit „kWh" — gespeichert
und gerechnet wurde immer in m³. Unter den kumulativen Verbrauchsarten ist Gas
die **einzige**, bei der die beiden Einheiten auseinanderfallen — Strom,
Fernwärme und PV zählen in kWh, Wasser in m³, jeweils identisch mit dem
Verbrauch. Deshalb fiel der Fehler nur bei Gas auf.

`expected_next_min` ist der Wert, gegen den die Frontend-Validierung
einen Rückwärts-Zählerstand warnt (nicht hart blockiert — Zählertausch
ist legitim). Speichern erfolgt **nicht** über diesen Endpunkt,
sondern pro Zeile über die bestehende Route
`POST /api/utility/{u}/readings`.

### `GET /api/meters-overview` *(v3.13.0)*

Aggregat zum Lesen für Haushalt → Zähler, Filter „Alle“: je Verbrauchsart die Zähler und Zählergruppen in
einer Antwort. Bis v3.12 fragte die Seite je Art `…/meters` und `…/meter-groups` einzeln ab, bei neun Arten
18 Anfragen.

```json
{ "utilities": [
    { "utility": "gas",   "meters": [ { "id": "m_gas_main", "name": "Hauptzähler", … } ], "groups": [] },
    { "utility": "strom", "meters": [ … ], "groups": [ { "id": "g_…", "name": "Zweitarif", … } ] } ] }
```

- `?utilities=gas,strom` nennt die Arten und ihre Reihenfolge (doppelte zählen einmal); ohne Angabe alle Arten
  in der Reihenfolge von `/api/utilities`. Eine unbekannte Art ergibt `400` (`errors.common.unknownUtility`).
- Je Art steht genau, was `GET /api/utility/{u}/meters` (mit Zuständigkeit) und `GET /api/utility/{u}/meter-groups`
  liefern. Geschrieben wird weiter je Zähler und je Gruppe.

### `GET /api/utility/{u}/meters/{id}/consumption`

Monatsaggregate eines Zählers samt Regressionen und Anomalien. Felder je
Monat u. a.: `ym`, `days`, `kwh` *oder* `m3`, `cost`, `avg_temp`,
`hdd`, `temp_days`, `co2_kg`, `advance_eur`, `monthly_balance`,
`cumulative_balance` sowie Glättungen (`ma3`/`ma6`/`ma12`).

**Seit v3.1.0:**

- Wasserzähler mit der Rolle `warm` tragen je Monat additiv `dhw_kwh` — die
  Wärme für dieses Warmwasser als Rechenwert nach HeizkostenV § 9 Abs. 2,
  `2,5 × m³ × (dhw_temp_c − 10)`, 1 m³ bei 60 °C = 125 kWh — und
  `dhw_temp_c` (Einstellung `warmwasser_temp_c`, Standard 60). Kein Messwert;
  Zähler ohne diese Rolle bleiben unverändert.
- Ein Zähler mit `capture: "period"` rechnet aus seinen Zeiträumen statt aus
  Ständen: Wert ÷ Tage des Zeitraums, tagesgenau auf die Monate verteilt;
  Lücken bleiben Lücken (`days` zählt nur abgedeckte Tage). Die Felder sind
  dieselben, ebenso Verträge, Wetterbereinigung und Prognose.
- Heizwärme (`waerme`) ist HGT-relevant wie Gas und Fernwärme; `co2_kg`
  rechnet mit dem Faktor des Energieträgers aus `waerme_energietraeger`
  (ohne Angabe 0).
- Strom mit reduziertem Netzentgelt (§ 14a EnWG, Modul 1) trägt
  `grid_reduction_eur`; `base_price_eur` ist dann schon um sie gemindert
  ([Verträge](#verträge-reduziertes-netzentgelt-preismodell-gutschriften-v310-additiv)).
- Einspeisung mit Gutschriften des Direktvermarkters trägt `revenue_source`
  (`statement` oder `mixed`).
- Ein Zähler, der Mitglied einer Gruppe mit Gruppenvertrag ist, rechnet seinen
  Anteil daran; die ID einer Gruppe liefert die Summe der Mitglieder
  ([Gruppenvertrag](#gruppenvertrag-v310)).
- PV-Erzeugung und -Einspeisung rechnen `co2_kg` mit dem eigenen
  Vermeidungsfaktor `co2_pv_avoided`, wenn er gesetzt ist.

**Seit v3.7.0 (GitHub #37, #38, #39), additiv** — gemessen oder verteilt
([Grundlagen §1](../verstehen/00-overview.md#gemessen-oder-verteilt-seit-v370)):

| Feld je Monat | Bedeutung |
|---|---|
| `measured_share` | Anteil des Monatsverbrauchs aus Ablesungsabständen bis 45 Tage (0 … 1); geschätzte Ablesungen messen nicht |
| `interpolated` | `true`, wenn `measured_share` unter 0,5 liegt (seit v3.9.0 auch, wenn `measured_day_share` unter 0,5 liegt, siehe die Tabelle „Seit v3.9.0 (Auswertung)“ unten): Der Wert ist aus einem längeren Abstand verteilt (seit v3.14.0 bei Gas, Wärme und PV nach dem Wetter, sonst gleichmäßig). Heizöl und Pellets: `null` |
| `reading_gap_days` | längster Ablesungsabstand, aus dem der Monat stammt (`null`, wenn auf einer Seite eine echte Ablesung fehlt) |
| `reading_gap_estimated` | *(v3.7.0)* der Monat ist an einer geschätzten Ablesung als Stütze verteilt (je Seite eine eigene Tagesrate) |

Verteilte Monate gehen in keine Anomalie, Empfehlung R1/R3, Heizkurve
(`regression_point: false`) und kein Heizmodell ein; Kosten, Abschläge und der
Saldo bleiben unverändert. `monthly_total` der Art trägt dieselben Felder,
gewichtet nach Verbrauch.

**Seit v3.14.0, additiv** — Monatswerte nach dem Wetter
([Grundlagen](../verstehen/00-overview.md#nach-dem-wetter-verteilt-seit-v3140)):
Bei Gas, Fernwärme, Heizwärme, PV-Erzeugung und Einspeisung verteilt `kwh`
(Gas auch `m3`) einen Abstand über eine Monatsgrenze nach dem Wetter.

| Feld je Monat | Bedeutung |
|---|---|
| `distributed_by` | `heat` (nach den Gradtagen) oder `sun` (nach der Einstrahlung), nur an Monaten, deren Wert sich dadurch ändert; sonst fehlt das Feld |
| `billed_by` | *(v3.15.0, F1045)* `degree_days`: Die Menge der Verträge des Monats (`billed_kwh`) ist nach Gradtagzahlen geteilt und gerundet anders als nach Tagen; sonst fehlt das Feld |
| `billed_kwh` | dort die Menge nach Tagen, mit der die Verträge rechnen (Kosten, Saldo, Abrechnungsjahr), wie bei `bridged`; fehlt bei Arten ohne Verträge (PV-Erzeugung) |

`interpolated`, `measured_share` und `reading_gap_days` bleiben die der Ablesungen.
`…/forecast` rechnet weiter aus den Monaten nach Tagen, `historical` zeigt die
Monatswerte. `GET /api/pv-summary` nennt je Monat `feed_in_billed_kwh`, die Menge
nach Tagen, auf die der Erlös der Einspeisung rechnet, wenn sie vom Monatswert
abweicht.

Zu „gemessen oder verteilt“ (v3.7.0) auf oberster Ebene:

```json
"interpolation": {                 // null bei Heizöl und Pellets
  "max_gap_days": 45,
  "months": 36, "interpolated_months": 36, "interpolated": ["2023-06", "…"],
  "readings": 12, "readings_by_year": { "2023": 3, "2024": 4, "2025": 4, "2026": 1 },
  "from": "2023-06", "to": "2026-05",
  "heat_basis": "intervals",        // months | intervals | null (kein Heizmodell)
  "heat_points": 11
},
"anomaly_quality": {               // null ohne Heizmodell oder unter 5 geprüften Monaten
  "model_quality": "poor",          // good | poor (eine der Prüfungen in reasons)
  "reasons": ["scatter", "base_load"],
  "ratio": 0.31, "poor_above": 0.15, // resid_scale / mean_month
  "resid_scale": 210.4, "mean_month": 678.7, "typical": 680.0,
  "base_load": {                    // null unter 2 gemessenen Sommermonaten
    "model_per_day": 0.4, "measured_per_day": 6.1, "ratio": 0.066,
    "allowed": [0.5, 1.5], "months": 4
  },
  "threshold_sigma": 2.0,
  "detect_floor": 420.8, "unit": "kWh",
  "months": 29
}
```

`readings` zählt echte Ablesungen, die in die Rechnung eingehen (ohne
geschätzte und ohne übergangene), bei Zählern mit Zeiträumen die echten
Zeiträume. `heat_basis: "intervals"`: Unter 8 gemessenen Monaten rechnet das
Heizmodell über die Abstände zwischen echten Ablesungen
([Grundlagen §5](../verstehen/00-overview.md#heizmodell)). `detect_floor` ist die
Abweichung, die ein typischer Monat mindestens braucht, um gemeldet zu werden
([Grundlagen §9](../verstehen/00-overview.md#9-anomalien)).

**Seit v3.7.0 (Abgleich mit echten Daten), alles additiv:**

| Wo | Feld | Bedeutung |
|---|---|---|
| `…/meters/{id}/consumption?heat_limit=1` | `heat_limit` | Heizgrenze-Vorschlag des Zählers: `{current, current_ratio, current_ok, best, best_ratio, suggest, default, own, months, grid: [{base, ratio, base_load_ok, summer_ratio, summer_ok}]}`, `null` ohne Heizmodell, unter 12 gemessenen Monaten oder ohne den Parameter ([Grundlagen §5](../verstehen/00-overview.md#heizgrenze-vorschlag-seit-v370)). *(v3.9.0)* `summer_ratio`: Erwartung ÷ gemessener Sommer (dieselben Monate für jede Grenze), `summer_ok`: höchstens 1,10 — Bedingung für einen Vorschlag |
| `anomaly_quality.base_load` | `reference`, `reference_months` | *(v3.9.0)* woher die Sommermonate der Grundlast-Prüfung kommen: `no_hdd_top` (ohne Heizgradtage zu 18 °C) oder `window` (Juni bis August), und welche es sind |
| `monthly[]` | `hdd_top` | *(v3.9.0)* Heizgradtage des Monats zu 18 °C, unabhängig von der Heizgrenze (Sommer-Referenz) |
| `GET …/meters/{id}/forecast` | `?hdd_base=` | *(v3.9.0)* Heizgrenze für diese Prognose (6 bis 22 °C) wie bei `…/consumption`, ohne sie am Zähler zu speichern; außerhalb: 400 |
| `PATCH …/meters/{id}`, Zähler | `hdd_base_temp` | eigene Heizgrenze dieses Zählers in °C (6 bis 22, nur Heizarten; bis v3.7 nur mit Zählerständen, seit v3.9.0 auch Tanks und Gruppen); `null` oder leer entfernt sie, dann gilt die Einstellung |
| `monthly[]` | `heat_adjusted_basis` | warum `heat_adjusted` so ist: `model`, `summer`, `base_load`, `normal_is_actual`, *(v3.15.0)* `hot_water` (Gaszähler nur für Warmwasser: nicht bereinigt) (oder `null`) |
| `regressions.*`, `forecast.regression` | `reason` | bei `valid: false`: `too_few_points`, `poor_fit`, `degenerate` |
| `…/contract-status` | `projection_uncertain` | `{reasons: [factor_clamped \| few_measured \| poor_fit \| group_readings_differ], factor, factor_raw, factor_part, factor_limits, fit_ratio, base_load_per_day, projected_range, suggested_range}` oder `null`; dann ist `suggested_advance` `null`. `factor_part`: welcher Faktor klemmt (`base`, `heat`, `both`); `base_load_per_day`: `{model, measured}`, wenn die Spanne die gemessene Sommer-Grundlast nimmt; `suggested_range` `null`, wenn beide Enden gleich wären |
| `…/contract-status` | `projection_factor_base`, `projection_factor_heat` | Kalibrierung getrennt für Grundlast und Heizanteil (0,5–1,5; `projection_factor_heat` `null` ohne Heizmodell); `projection_factor` ist seit v3.7.0 der wirksame Faktor |
| `…/contract-status` | `superseded_on` | letzter Tag vor dem Folgevertrag, der diesen Vertrag ablöst (sonst `null`); `end` bleibt das gespeicherte Ende |
| `…/contract-status`, `…/billing-periods` | `price_missing` | Vertrag ohne Arbeitspreis: Kosten und Saldo ohne Verbrauchskosten. *(v3.13.0)* Auch, wenn der Arbeitspreis erst nach dem Beginn des Saldos bzw. der Periode eingetragen ist; trägt ein Preis je Ablesung alle diese Monate, fehlt nichts (dieselbe Regel wie an `monthly[]`). *(v3.14.0)* Fehlt er nur an einem Teil der Tage eines Monats (`price_missing_days` am Monat), zählt der Monat mit seinen Kosten: Liegen im Saldo nur solche Monate, ist `price_missing` `false`, und der Saldo hat einen Betrag. Die Tage nennen Vertrag und Periode als `price_missing_days`. *(v3.14.0)* Mit `price_missing` nennen Saldo-Karte, Übersicht, Vertragsübersicht und „Wohin geht mein Geld?“ „Preis fehlt“ ohne Betrag und Urteil; bis dahin nannten Vertragsübersicht und Schaubild eine Nachzahlung ohne die fehlenden Verbrauchskosten |
| `…/consumption`, `monthly[]`, `monthly_total[]`, Gruppen | `price_missing` | *(v3.13.0, additiv, nur wenn wahr)* in diesem Monat rechnet ein Vertrag ohne Arbeitspreis, auch wenn der Preis erst ab einem späteren Tag eingetragen ist: `cost` ist dann nur Grundpreis, keine Verbrauchskosten. Oberfläche und Übersicht zeigen dort keinen Betrag, sondern „Preis fehlt“. Ein Preis je Ablesung trägt den Monat (dann fehlt das Feld); Einspeisung braucht keinen Arbeitspreis. *(v3.14.0)* Nur noch, wenn der Preis an **allen** Tagen mit Verbrauch fehlt; ein Teilmonat trägt `price_missing_days` |
| `…/consumption`, `monthly[]`, `monthly_total[]`, Gruppen | `price_missing_days` | <!-- doc-claim: price-missing-days --> *(v3.14.0, additiv, nur wenn größer 0)* **Teilmonat ohne Preis:** Der Arbeitspreis fehlt an n Tagen mit Verbrauch, an den übrigen gilt einer. `cost` sind die Kosten der Tage mit Preis samt Grundpreis, `price_missing` fehlt, Summen zählen den Monat mit (Summe der Art und Gruppe: die meisten Tage eines Zählers). Monatstabelle, Kachel „Kosten“, Übersicht und Jahresbericht nennen dazu „Preis fehlt für n Tage“, die KI `price_missing_days` an Monat, Jahr, Summe und Jahresbericht. Gezählt werden die Tage mit Verbrauch nach denselben Abschnitten und Preisen wie die Kosten; Tage ohne Vertrag zählen nicht. Fehlt der Preis an allen Tagen mit Verbrauch (etwa ein Monat, der nur bis zum 5. gemessen ist, Preis ab dem 15.), bleibt es `price_missing` ohne Betrag. Bis v3.13 hieß ein Monat „Preis fehlt“, sobald sein erster Vertragstag keinen Arbeitspreis hatte. *(v3.14.0)* Vertragsstatus (`contract-status`), Abrechnungsjahr samt Monatszeilen (`billing-periods`), `/api/summary`, Werkstatt und Prognosemonate nennen die Tage ebenso als `price_missing_days`; solange im Zeitraum solche Tage liegen, urteilt die App nicht über Saldo und Abschläge (siehe die Zeilen darunter) <!-- /doc-claim --> |
| `…/contract-status` | `price_missing_days`, `settle_price_missing_days` | <!-- doc-claim: price-missing-days-balance --> *(v3.14.0, additiv, nur wenn größer 0)* Tage ohne Arbeitspreis in Teilmonaten dieses Saldos: ab `balance_from`, nur die Tage, an denen dieser Vertrag rechnet, gezählt wie an `monthly[]` (an einem Randmonat nur die Tage im Saldo). Der Saldo zählt sie ohne Verbrauchskosten und ist darum zu günstig; `price_missing` bleibt `false`. Rechnet eine Abrechnung mehrere Verträge ab, trägt jede Zeile `settle_price_missing_days`, die Tage aller Teile (summiert). Die Saldo-Karte zeigt den Betrag dann als vorläufigen Saldo ohne „Nachzahlung“ oder „Guthaben“, ohne Urteil, Spanne und Rat zum Abschlag, daneben „Preis fehlt für n Tage“. `verdict` bleibt wie bei `price_missing` gesetzt; Jahresbericht (Ampel „Abrechnung“), Rechte-Hinweis „Abschlag zu hoch“ und KI (`verdict`) urteilen nicht. *(Nachtrag W2-50)* Ebenso nennen die Übersicht („Reicht mein Abschlag?“), die Vertragsübersicht und der Jahresbericht (Satz je Vertrag, Anhang „Abrechnungsjahre“) den Betrag vorläufig mit „Preis fehlt für n Tage“, ohne „zurück“, Farbe und Breite und ohne Rat zum Abschlag, auch nicht als Aufgabe oder Hinweis im Jahresbericht. *(Nachtrag 2, W2-54)* Ebenso der Kasten „Saldo zur Abrechnung am …, wie die Saldo-Karte“ der Prognose (vorläufig, mit den Tagen, ohne Farbe) und im PDF des Jahresberichts der Verlauf des Saldos ohne rote und grüne Fläche. Ebenso das Schaubild „Wohin geht mein Geld?“ auf der Seite der Verbrauchsart und der Übersicht: das Ergebnis „(vorläufig)“ ohne Spanne in Worten und ohne rote oder grüne Lücke im Bild, dazu der Satz der Karte; im Jahresbericht fehlt es dann <!-- /doc-claim --> |
| `…/billing-periods` | `periods[].price_missing_days`, `periods[].months[].price_missing_days` | *(v3.14.0, additiv, nur wenn größer 0)* Tage ohne Arbeitspreis in Teilmonaten der gezählten Tage der Periode (bis `as_of`), am Randmonat nur die Tage in der Periode; über mehrere Zähler je Monat die meisten Tage eines Zählers. Die Monatszeilen der Periode tragen ihren Teil. Neben `price_missing: true` steht das Feld an der Periode nicht. Solange die Periode solche Tage enthält, gibt es kein `advance_vs_cost` und in der Übersicht keinen Trendpfeil im Abrechnungsjahr |
| `GET …/meters/{id}/forecast`, `forecast[]` | `price_missing` | *(v3.13.0, additiv, nur wenn wahr)* in diesem Prognosemonat rechnet ein Vertrag ohne Arbeitspreis: `cost_estimated` sind dann keine Verbrauchskosten (*(v3.14.0)* nach den Tagen wie an `monthly[]`: nur, wenn der Preis an allen Vertragstagen des Monats fehlt; bis v3.13 entschied der erste Tag des Vertrags im Monat) |
| `…/consumption`, `monthly[]`, `monthly_total[]`, Gruppen; `billing-periods` `periods[].months[]` | `price_carried` | *(v3.15.0, additiv, nur wenn gesetzt, GitHub #88)* Vertrag mit Preisen je Monat (`price_model: "monthly"`), dieser Monat hat keinen eigenen Preis: `{from, running?}`. `from` (JJJJ-MM) ist der Monat, dessen Preis gilt, `running: true` der laufende Monat (sein Preis steht meist erst danach fest). Die Beträge sind dieselben wie bisher. Feste Preise tragen das Feld nie |
| `GET …/meters/{id}/forecast`, `forecast[]` | `price_assumed`, `price_carried` | *(v3.15.0, additiv, nur wenn gesetzt, GitHub #88)* Preise je Monat: ein künftiger Monat ohne eigenen Preis rechnet mit demselben Kalendermonat des jüngsten Jahres mit Preis (`price_assumed: {from, same_month: true}`), sonst mit dem letzten Preis (`same_month: false`). Monate bis heute, die noch nicht abgelesen sind, tragen `price_carried` wie oben. Bis v3.14 galt für alle der letzte Preis ohne Hinweis. Erwarteter Saldo, Werkstatt und „Wechsel prüfen“ rechnen nach derselben Regel |
| `…/contract-status` | `price_months` | *(v3.15.0, additiv, nur wenn gesetzt, GitHub #88)* die Monate dieses Saldos ohne eigenen Monatspreis: `{carried: [{ym, from, running?}], assumed: [{ym, from, same_month}]}`, `carried` ab `balance_from` bis heute, `assumed` bis zur Abrechnung |
| `…/bill-check` (`totals`) | `price_months` | *(v3.15.0, additiv, nur wenn gesetzt, GitHub #88)* dieselbe Angabe für den geprüften Zeitraum bis heute: `{carried: [{ym, from, running?}]}`, über alle Verträge mit Preisen je Monat (im Gruppenvertrag die Preise des Zählwerks; eine Gruppe führt die ihrer Mitglieder zusammen). Die Kosten sind dieselben wie bisher; „Rechnung prüfen“ nennt die Monate wie die Saldo-Karte |
| `…/billing-periods` | `periods[].price_carried_months` | *(v3.15.0, additiv, nur wenn gesetzt, GitHub #88)* die gezählten Monate der Periode (bis `as_of`) mit übernommenem Preis, `[{ym, from, running?}]`; die Kachel der Übersicht nennt sie im Abrechnungsjahr |
| `/api/reports/yearly`, `money` | `forecast.price_assumed` | *(v3.15.0, additiv, nur wenn gesetzt, GitHub #88)* Prognosemonate mit angenommenem Monatspreis (über alle Arten je Monat einmal); `forecast.text` und für vergangene Monate mit übernommenem Preis `total.sentence` nennen sie, im PDF wie im Druck |
| `GET …/meters/{id}/forecast`, `forecast[]` | `price_missing_days` | <!-- doc-claim: forecast-price-missing-days --> *(v3.14.0, additiv, nur wenn größer 0)* **Teilmonat der Prognose:** Ein Preis ab einem Tag mitten in einem Prognosemonat macht ihn zum Teilmonat statt zu `price_missing`: n Vertragstage ohne Arbeitspreis (je Zählwerk; über eine Gruppe die meisten Tage eines Zählwerks), an den übrigen gilt einer. `cost_estimated` hat dann einen Betrag; die Tage ohne Preis rechnet die Prognose wie bisher zum letzten bekannten Arbeitspreis der Verbrauchsart. Ebenso `/api/summary` (`forecast_12m.price_missing_days`), die KI (`get_forecast`, `get_overview`) und die erwarteten Kosten im Jahresbericht <!-- /doc-claim --> |
| `POST /api/forecast/scenario` | `billing.price_missing`, `billing.contract_id`, `billing.renewed` | *(v3.13.0, additiv)* `price_missing`: ein Vertrag dieser Abrechnung hat keinen Arbeitspreis, die Salden sind dann nur Grundpreis und Abschläge (dieselbe Regel wie an `contract-status`); `contract_id`: der Vertrag des Abschlags oder `null`; `renewed`: dieser Vertrag läuft ohne Eintrag weiter, seine Preise sind angenommen |
| `POST /api/forecast/scenario` | `billing.price_missing_days` | *(v3.14.0, additiv, nur wenn größer 0)* Tage ohne Arbeitspreis in Teilmonaten dieser Abrechnung, über ihre Verträge summiert (aus dem Vertragsstatus `price_missing_days`, ohne Vertragsstatus aus der Periode): Die Salden zählen sie ohne Verbrauchskosten |
| `…/forecast` | `fit_quality` | `{model_quality, ratio, reasons}` der Gütesperre (oder `null`); bei `poor` `annual.low/high = null`, `annual.withheld = "poor_fit"`, Monate ohne Band |
| `…/forecast` | `annual.withheld` | warum das Jahr ohne Band ist: `poor_fit`, `few_measured` (Heizmodell nur über die Ablesungsabstände oder ungeprüft), `few_years` (ohne Wetterbezug weniger als 3 Freiheitsgrade der Streuung) |
| `…/forecast` | `warnings[]` | neu `poor_fit {ratio, reasons}`, `few_measured {heat_basis}`, `regression_invalid {model, reason, n, r2}`, `climate_normal_grid {base, min, max, hdd_source}` |
| `POST /api/forecast/scenario` | `advance.uncertain` | bei nicht bestandener Gütesperre oder zu wenig Gemessenem `{reasons: [few_measured \| poor_fit], fit_ratio, spread, base_range, scen_range}`, dann `base_/scen_recommended: null`; `warnings[]` neu `poor_fit`, `few_measured`, `basis.heat_share_year: null` |

### Wärmepumpe nach dem Wetter *(v3.13.0)*

Additiv, nur für Strom-Zähler und -Gruppen, die dem Wetter folgen ([Strom](../verstehen/02-strom.md#wärmepumpe-nach-dem-wetter-v3130-noch-nicht-freigeschaltet)):

| Endpunkt | Feld | Bedeutung |
|---|---|---|
| `…/forecast` | `heat_pump_weather` | `{kind, on, reason, band}`: `kind` `heat_pump` (eigener Zähler), `cascade_rest` (Rest der Kaskade), `heating_power` (Hauptzähler bei Heizung mit Strom; *(v3.15.0)* nicht, wenn ein aktiver Heizwärme-Zähler mit der Rolle „Verbrauch“ einer genutzten Heizwärme die Wärme misst, etwa zur Miete mit zentraler Wärmepumpe), `group`; `on` rechnet mit Heizmodell und Klimanormal, dann `normal_shift` (Kelvin, um die das Normal im ersten Prognosemonat nach dem Trend der Temperatur wärmer gerechnet ist, 0 ohne Trend); sonst `reason` `not_validated` (noch nicht freigeschaltet), `no_normal`, `few_measured`, `no_heating`, `no_summer` |
| `…/forecast` | `warnings[]` | `heat_pump_no_weather {reason}`, solange `on` falsch ist; `annual.withheld = "heat_pump_band"`, wenn das Band nicht freigeschaltet ist |
| `…/contract-status` | `heat_pump_weather` | `{kind, on, reason}` für „Erwartet bei Abrechnung“ |
| `POST /api/forecast/scenario` | `warnings[]` | `heat_pump_no_weather {reason}` aus der Prognose |
| `POST /api/forecast/scenario` | `replacement.jaz_months`, `replacement.jaz_shape` | beim Heizungstausch zur Wärmepumpe die Arbeitszahl je Monat (Jahresarbeitszahl = Eingabe) und ihre Form: `carnot` (Heizkurve und Klimanormal) oder `measured` (gemessene Kennlinie); ohne Klimanormal `null` |

### Speicher und Wallbox neu im Verlauf *(v3.13.0)*

Additiv in `…/forecast` ([PV](../verstehen/12-pv.md), [Strom](../verstehen/02-strom.md)); Hinweise nur in den ersten zwei
Jahren nach dem Einbau:

| Feld | Bedeutung |
|---|---|
| `warnings[]` `battery_history {reason, since, months, kind}` | Zähler mit Monaten vor dem Einbau eines Speichers (`kind` `feed_in` oder `import`); `reason` `adjusted` (bereinigt), `few_months` (Speicherzähler unter drei Monaten), `one_side` (Lade- bzw. Entladezähler fehlt), `not_validated` (nicht freigeschaltet) |
| `warnings[]` `ev_history {reason, since, months, meter_id, name}` | Elternzähler einer Wallbox mit Monaten vor ihrem Einbau; `reason` `adjusted`, `few_months`, `no_solar_share` (PV ohne Ladevorgänge aus evcc), `not_validated` |
| `warnings[]` `ev_months {sessions, assumed, per_kelvin_pct, temp_ref}` | Wallbox: Kalendermonate (1–12) aus den Ladevorgängen bzw. nach der Annahme |
| `forecast[].method` | neu `ev_sessions`, `ev_assumed` (Wallbox-Monate ohne Vorgeschichte) |

### Heizgrenze-Vorschlag *(v3.9.0)*

`GET /api/utility/{u}/meters/{id}/heat-limit` (auch `…/meter-groups/{id}/heat-limit`)
antwortet `{heat_limit}` in der Form von `…/consumption?heat_limit=1`, ohne die
übrige Verbrauchsantwort. Neu und additiv ([Grundlagen §5](../verstehen/00-overview.md#heizgrenze-vorschlag-seit-v370)):

| Feld | Bedeutung |
|---|---|
| `best_smoothed` | geglättete Streuung der vorgeschlagenen Grenze (Mittel aller Grenzen bis 1 °C daneben); danach wird gewählt, `best_ratio` ist die Streuung, die die Gütesperre mit der Grenze zeigt |
| `range` | `[von, bis]`: lückenlos anschließende Grenzen, die gleich gut passen (höchstens 15 % über der besten geglätteten Streuung); vorgeschlagen wird die, die der heutigen am nächsten liegt |
| `before`, `after` | `{ratio, model_quality, base_per_day, model_per_day, measured_per_day}` heute und mit der vorgeschlagenen Grenze |
| `grid[]` | dazu `fit_n`, `fit_dropped` (verworfene Monate, die mehr als 10 % eines typischen Monats danebenliegen), `fit_ok` (höchstens jeder zehnte, mindestens einer), `warm_ratio`, `warm_ok` (Erwartung ÷ Verbrauch Mai bis September, höchstens 1,10), `smoothed` |
| `effect` | nur mit Vorschlag: `{contract_id, until, current_advance, before, after}` (`until`: letzter Tag des Zeitraums, wie `settle_on`) mit je `{balance, balance_range, advance, advance_range, uncertain}` des laufenden Vertrags heute und mit der vorgeschlagenen Grenze; `null` ohne laufenden Vertrag |

Weitere Felder seit v3.9.0: `monthly[].expected_base` (davon die Grundlast `c × Tage`),
`anomaly_quality.base_load.base_per_day` und `base_ratio` (Grundlast `c` allein gegen
den gemessenen Sommer: die Untergrenze 0,5 der Prüfung), `anomaly_quality.warm`
(`{ratio, months}` für Mai bis September), `anomalies[].pattern` und `pattern_years`
(derselbe Kalendermonat in mindestens zwei Jahren in dieselbe Richtung gemeldet und in
jedem geprüften Jahr auf derselben Seite: ein Muster, kein Ereignis), `hdd_base_temp`
auch an Tanks (Heizöl, Pellets), beim Anlegen eines Zählers und an Zählergruppen
(`PATCH …/meter-groups/{id}`). Die Agenda kennt die Art `heat_limit` (Empfehlung der
Kategorie `modell`, `ref` mit `best`, `current`, `range`, `before`, `after`, `effect`).

### Zwischenablesung prüfen *(v3.9.0)*

`GET /api/utility/{u}/meters/{id}/reading-checks` — der Befund eines Zählers mit
Zählerständen (Methode und Schwellen: [Grundlagen §1](../verstehen/00-overview.md#ablesung-prüfen-seit-v390)).
Für Zeiträume, Gruppen und Lieferarten leer.

```jsonc
{ "checks": [ {
    "uid": "reading_check-gas-m_gas_main-2025-01-01", "kind": "offset",
    "date": "2025-01-01", "until": "2025-03-01", "count": 3,
    "reading_ids": ["r1", "r2", "r3"], "direction": "low", "offset": 250.0, "unit": "m³",
    "basis": "heat_model",
    "before": { "from": "2024-10-15", "to": "2025-01-01", "days": 78, "measured": 108.0, "expected": 358.0, "ratio": 0.3 },
    "after":  { "from": "2025-03-01", "to": "2025-05-25", "days": 85, "measured": 489.0, "expected": 239.0, "ratio": 2.04 },
    "suggested": [ { "id": "r1", "date": "2025-01-01", "counter": 4210.0, "suggested": 4460.0 } ] } ],
  "duplicates": [ { "uid": "reading_duplicate-gas-m_gas_main-2025-03-01", "date": "2025-03-01",
    "counter": 4890.0, "unit": "m³", "keep_id": "r7", "delete_ids": ["r8"] } ],
  "level_shift": null, "basis": "heat_model", "unit": "m³", "billing_only": [], "skipped": [], "rounded": [] }
```

| Feld | Bedeutung |
|---|---|
| `checks[]` | Stand oder Block aufeinanderfolgender Stände (`count`, `reading_ids`), bei dem der Abstand davor (`before`) und der danach (`after`) entgegengesetzt deutlich von der Erwartung abweichen und ein gemeinsamer Versatz beide erklärt. `direction`: `low` (die Stände sind vermutlich zu niedrig) oder `high`; `offset` in der Zähleinheit; `measured`, `expected` je Abstand in der Zähleinheit, `ratio` = gemessen ÷ erwartet; `suggested[]` der Stand, der passen würde. `kind`: `offset` (gemeinsamer Versatz) oder *(Nachauftrag v3.9.0)* `mismatch` (sehr starke Gegenbewegung, davor höchstens die Hälfte und danach mindestens das Doppelte oder umgekehrt, ohne passende Summe): dann `offset` `null` und `suggested` leer |
| `basis` | woher die Erwartung kommt: `heat_model` (Heizmodell über die Ablesungsabstände), `mean_rate` (mittlere Tagesmenge ein halbes Jahr davor und danach), `other_years` (dieselben Tage anderer Jahre, auch bei einer jedes Jahr wiederkehrenden Jahreszeit); `null`: keine Prüfung (zu wenig Abstände, Ladepunkt) |
| `duplicates[]` | derselbe Stand am selben Tag mehrfach: `keep_id` (mit Foto, sonst mit Notiz, sonst der erste), `delete_ids` |
| `level_shift` | Hinweis auf die Analyse-Zäsur oder `null`: `{uid, date, from, direction, factor, days, months, basis}`. `direction: "higher"` heißt: Von `from` bis `date` lag der Verbrauch gleichbleibend beim `factor`-Fachen von heute. `basis` hier `heat_model` oder `mean_rate` (auch, wenn die Prüfung mit anderen Jahren rechnet) |
| `billing_only` | IDs der Stände „nur für die Abrechnung“ (`is_billing_only`) |
| `skipped[]` | *(v3.12.0)* Stände, die die Verbrauchsrechnung übergeht: `{type, reading_id, date, counter}`, `type` `suspect` (als verdächtig markiert) oder `outlier` (eingeklemmter Ausreißer, dazu `kind`: `spike` zu hoch, `dip` zu niedrig). *(v3.15.0, #111)* Vor dem ersten Stand eines eingetauschten Geräts gilt sein Anfangsstand: Ein Stand am Tauschtag deutlich über dem Endstand des alten Geräts und über dem nächsten Stand des neuen ist eine Spitze (`outlier`, `spike`). Die Agenda meldet sie nicht als Ereignis |
| `rounded[]` | *(v3.15.0, #111, additiv)* getrennt davon die Stände am Tauschtag, die zählen und vermutlich gerundet sind, wie `swap_rounded` in den Warnungen der Verbrauchsansicht: `{type, reading_id, date, counter, kind, swap_counter}`. Die Agenda meldet sie nicht als Ereignis |

Die Agenda meldet jeden Befund als Ereignis mit `due_now` (und damit auch in
[`/api/todo`](#get-apitodo-v390) und an Home Assistant): `reading_check`,
`reading_duplicate` und `level_shift`, mit `uid` wie oben und den Feldern des
Befunds in `ref`. Erledigt wird aus den Daten: „Stand ist richtig“
(`PATCH …/readings/{id}` mit `is_verified: true` je Stand), „nur für die
Abrechnung“ (`is_billing_only: true`), ein korrigierter Stand oder das Löschen
einer doppelten Ablesung lassen den Befund fallen. Nur `level_shift` lässt sich
abhaken (`POST /api/agenda/done`), oder eine Zäsur am Tag `date` setzt ihn außer Kraft.

**Seit v3.9.0, additiv, in `…/consumption` (`monthly[]`):** `bridged: true` an
Monaten, die über einen Stand „nur für die Abrechnung“ hinweg nach dem Wetter
verteilt sind; dort trägt `billed_kwh` die Menge, mit der die Verträge rechnen
(nach dem Stand, wie bei der Rest-Abrechnung), `kwh` den Monatswert; bei Wasser
`billed_m3`. Je Befund in `checks[]` zusätzlich `notes[]` (`{date, note}`): die Notizen
an den Ständen vom Beginn des Abstands davor bis zum Ende des Abstands danach. Befunde,
die es erst durch Stände „nur für die Abrechnung“ gäbe, fehlen (gemeldet wird nur, was
es auch mit diesen Ständen als gewöhnlichen Ständen gäbe). `is_verified` und
`is_billing_only` gelten per `PATCH` auch für doppelt eingetragene Stände (derselbe Tag,
derselbe Stand).

**Seit v3.9.0 (Auswertung), additiv** — jede Zahl stimmt oder sagt, warum sie
unsicher ist ([Grundlagen §1](../verstehen/00-overview.md#gemessen-oder-verteilt-seit-v370),
[§10](../verstehen/00-overview.md#eine-projektion-für-saldo-und-werkstatt-seit-v390)):

| Wo | Feld | Bedeutung |
|---|---|---|
| `…/consumption`, `monthly[]` | `measured_day_share` | Anteil der **Tage** des Monats aus Ablesungsabständen bis 45 Tage (0 … 1). `interpolated` ist seit v3.9.0 `true`, wenn `measured_share` **oder** `measured_day_share` unter 0,5 liegt |
| `…/consumption`, `monthly[]` | `advance_measured_eur`, `cost_measured` | Abschlag und Kosten der **gemessenen Tage**: im ersten und letzten Monat einer Ablesereihe tagesanteilig, sonst gleich `advance_eur` bzw. `cost`. Grundlage der Kachel „Saldo“ und der Monatstabelle |
| `…/consumption`, `monthly[]` | `advance_dates` | nur mit Abschlagsrhythmus (alle 2 oder 3 Monate, Termine laut Rechnung): die Raten des Monats `[{date, amount_eur, contract_id}]`. Teilzeiträume (Abrechnungsjahr, „Rechnung prüfen“, gemessene Tage, Rest des Monats in der Werkstatt) zählen sie ganz an ihrem Tag wie der Saldo der Karte, nicht anteilig über die Tage des Monats |
| `…/consumption`, `monthly[]` | `contract_from`, `contract_until` | *(v3.13.0, additiv)* nur, wenn ein einzelner Vertrag den Monat nicht ganz deckt (Beginn oder Ende im Monat): sein erster und letzter Tag im Monat (einschließlich). `advance_eur` und `base_price_eur` gelten dann schon nur für diese Tage; Teilzeiträume (Abrechnungsjahr, „Rechnung prüfen“, gemessene Tage, Rest des Monats in der Werkstatt) teilen sie nach diesen Tagen. Mit zwei Verträgen tragen `contract_parts` die Tage |
| `…/consumption`, `interpolation` | `estimated_by_year` | geschätzte Stände je Jahr, neben `readings_by_year` (sie messen nicht, stehen aber in der Liste) |
| `…/contract-status` | `settle_on` | **letzter Tag** des Abrechnungszeitraums (einschließlich): eine Regel für Saldo-Karte, Kosten & Verträge, Jahresbericht, „Wohin geht mein Geld?“ und Werkstatt |
| `…/contract-status` | `billing_period` | `{from, until, open_from, source, bill_id}`: die laufende Abrechnungsperiode der [Abrechnungsperioden](#abrechnungsperioden-v360), über die der Saldo rechnet; `open_from` ist der Tag nach der letzten Rechnung, wenn der Stichtag nicht zu ihr passt. `null` für Verträge außerhalb der laufenden Periode. *(v3.12.0)* Auch die Einspeisung: das Stichtag-Raster um heute (`source` `anchor`, Stichtag `billing_cycle_anchor_pv_einspeisung`); bis v3.11 `null`, der Saldo lief seit Vertragsbeginn; *(v3.15.1, #136)* mit Abschlagsplan ist `open_from` die erste Ablesung, wenn sie später liegt. <!-- doc-claim: money-without-cut --> *(v3.14.0)* Für das Geld ohne Analyse-Zäsur: Liegt eine Zäsur im laufenden Jahr, beginnt die Periode des Saldos trotzdem am Stichtag bzw. an der ersten Ablesung, ebenso die Abrechnungsperioden (Ansicht, Jahresbericht, CSV, KI); die Zäsur trennt nur Auswertung und Heizmodell. Bis v3.13 begannen Saldo und Abrechnungsperioden an der Zäsur. <!-- /doc-claim --> |
| `…/contract-status` | `months_left`, `advance_ongoing`, `suggestion_withheld` | Abschläge bis zur Abrechnung; laufend angemessener Abschlag (geschätzte Kosten der zwölf Monate danach ÷ 12, ganze Euro, `null` bei unsicherer Schätzung); `"short"`, wenn unter 3 Abschlägen bis zur Abrechnung kein Nachholbetrag vorgeschlagen wird (`suggested_advance` dann `null`) |
| `…/contract-status` | `successor_switch` | der eingetragene Folgevertrag ist bei einem anderen Versorger: statt „Kündigung oder Wechsel bis …“ fragt die App „Kündigung bestätigt?“ |
| `…/forecast` | `blend_effective` | wirksamer Anteil der Heizkurve an den ersten zwölf Prognosemonaten (0 … 1); `blend_weight` bleibt das Gewicht laut Modellgüte |
| `…/forecast` | `warnings[]` | neu `level_last_year {value, from, to, factor}`: ohne Wetterbezug und ohne zwölf gemessene Kalendermonate folgt die Jahresmenge dem Verbrauch der letzten 365 Tage |
| `GET /api/pv-summary` | `monthly[].partial_series`, `monthly[].feed_above_generation` | Reihen, die den Monat nur zum Teil erfassen (unter 90 % der Tage der längsten Reihe; der Monat zählt dann nicht als erfasst); gemessene Einspeisung über der Erzeugung (widersprüchlich) |
| `GET /api/pv-summary` | `yearly[].flow_period` | Zeitraum des Energieflusses: `{from, to, months, interpolated_months, interpolated_series, feed_above_generation, partial, generation_kwh}` oder `null` |
| `GET /api/readings-overview` | `first_date` | erste echte Ablesung des Zählers (Jahresauswahl des Berichts) |
| `GET /api/reports/yearly` | `model.topics.pv.notes`, `.estimated` | Notizen zum Sonnenstrom-Block (Zeitraum, verteilt, widersprüchlich, kein Vergleich); `estimated`: der Block steht auf verteilten Monaten (≈, „geschätzt“ statt „gemessen“) |
| `POST /api/forecast/scenario` | `advance.base_ongoing`, `.scen_ongoing`, `.withheld` | wie `advance_ongoing` und `suggestion_withheld` der Karte; das Szenario verschiebt den laufenden Abschlag um seine Monatskosten |
| `…/contract-status` | `projection_band` | bei sicherer Schätzung mit Heizmodell `{low, high, half, level_pct, estimated_days, weather, model}`: Breite aus dem Wetter der kommenden Tage und der Streuung des Modells, sonst `null` (unter 1 € nicht) |
| `…/contract-status` | `billing_period.anchor`, `.suggested_anchor`, `.suggested_anchor_source`, `.last_bill_until` | Stichtag und Vorschlag wie unter „Abrechnungsjahr“, für den Hinweis an Karte und „Kosten & Verträge“ |
| `…/contract-status` | `advance_ongoing` | mit Abschlagsrhythmus je Rate (Jahreskosten ÷ Raten im Jahr), sonst je Monat |
| `POST /api/forecast/scenario` | `advance.every_months`, `billing.advance_every_months`, `billing.base_end_range`, `billing.scen_end_range` | Rhythmus der Beträge (je Rate); Spanne der Karte bei unsicherer Schätzung, im Szenario verschoben wie der Punktwert (sonst `null`) || `GET /api/reports/yearly` | `headline` (Kosten), Ampeln | Kostenvergleich nur über Arten mit Kosten in beiden Jahren, neu abgerechnete getrennt genannt; CO₂-Vergleich nur über ganze Jahre; bei unsicherer Schätzung urteilt die Ampel „Abrechnung“ nicht |
| `GET /api/reports/yearly` | `pages[].water.days`, `.persons_assumed`, `pages[].efficiency.partial` | Liter je Person und Tag über die erfassten Tage; Personenzahl nur angenommen; Heizenergie je m² eines unvollständigen Jahres („bisher“) |

**Geänderte Werte (v3.9.0):**

- **Saldo über die laufende Abrechnungsperiode.** Ein Vertrag, der in die
  laufende Abrechnungsperiode fällt, rechnet Saldo, Kosten, Abschläge und
  Vorschlag über genau diese Periode, auch ohne erfasste Rechnung. Bis v3.7
  zählte die Karte ohne Rechnung ab Vertragsbeginn (mehrere Jahre), die
  Werkstatt das laufende Abrechnungsjahr. `effective_end` ist dann der Tag nach
  dem Periodenende (bzw. das gepflegte Vertragsende, wenn es vorher kommt); in
  einer angeschnittenen Periode zählen von den Sonderzahlungen nur zusätzliche
  Abschlagszahlungen. Die Werkstatt (`billing`, `advance`) übernimmt Saldo,
  Datum und Vorschlag aus dem Vertragsstatus.
- **Energiefluss ohne Kappung.** `flows.pv_grid` ist die gemessene Einspeisung,
  auch wenn sie über der (verteilten) Erzeugung liegt; bis v3.7 galt
  `min(Einspeisung, Erzeugung)`. `eigenverbrauchsquote` bezieht sich auf die
  Sonne im Bild.
- **Künftige Verträge** zeigen Arbeitspreis und Abschlag ihres Beginns (bis v3.7 `null`).
- **Prognose:** Ohne Wetterbezug und ohne zwölf gemessene Kalendermonate ist die
  Jahressumme die der letzten 365 Tage (Warnung `level_last_year`).

**Geänderte Werte (v3.10.0):** Ein künftiger Vertrag, der am nächsten Stichtag
oder später (und nach der laufenden Abrechnungsperiode) beginnt, gehört zu keiner
anstehenden Abrechnung: `effective_end` ist der nächste Stichtag nach seinem
Beginn (bzw. sein gepflegtes Ende), `settle_on` der Tag davor, also der letzte Tag
seiner ersten eigenen Periode; `projected_end_balance` und `verdict` sind `null`.
Bis v3.9 bekam ein unbefristeter Folgevertrag ab dem nächsten Stichtag diesen
Stichtag als `effective_end` (seinen eigenen Beginn), `settle_on` lag vor dem
Beginn, und der erwartete Saldo war rund ein Tag Kosten. Ein Wechsel vor dem
Stichtag rechnet wie bisher bis zum Stichtag.

**Seit v3.10.0 (Saldo aus einem Guss), additiv** — gemessen und geschätzt getrennt,
eine Breite für alle Ansichten
([Grundlagen §10](../verstehen/00-overview.md#saldo-aus-einem-guss-seit-v3100)):

| Wo | Feld | Bedeutung |
|---|---|---|
| `…/contract-status` | `balance_measured` | *(GitHub #49)* `{from, until, energy_cost, base, bonus, cost, advance, special_net, balance}`: der Saldo bis zur letzten Ablesung (`until`, exklusiv), nur Gemessenes; Abschläge anteilig nach Tagen wie `advance_measured_eur`, Sonderzahlungen vor `until`. `null` ohne Ablesung im Zeitraum des Saldos. `current_balance` bleibt der Stand heute mit Schätzung. *(v3.11.0)* Auch ein künftiger Folgevertrag, der erst in einer späteren Abrechnungsperiode beginnt, trägt das Feld (`null`), statt dass es fehlt. *(v3.13.0)* Eine Rate (ganze Rate oder Termin) am Tag `until` zählt nicht: Eine Ablesung ist die Grenze zu Beginn ihres Tags, die Rate gehört zum nächsten Zeitraum, wie der tagesanteilige Teil. Liegt `until` auf dem letzten Tag des Zeitraums (Vertragsende, Ende des Abrechnungsjahres), zählt dieser Tag mit, wie im Abrechnungsjahr |
| `…/contract-status` | `settle_balance`, `settle_verdict`, `settle_range`, `settle_parts` | nur, wenn dieselbe Abrechnung (`settle_on`, laufende Periode) mehrere Verträge abrechnet (Tarifwechsel beim selben Versorger): Summe der erwarteten Salden, Urteil mit denselben Schwellen wie `verdict`, Spanne aus den Spannen bzw. Bändern aller Teile (sonst `null`), je Vertrag `{contract_id, provider, from, until, balance, is_current}`. `suggested_advance` des laufenden Vertrags rechnet dann mit der Summe |
| `…/contract-status` | `settle_measured`, `settle_today`, `settle_uncertain`, `settle_parts[].range`, `.uncertain`, `.estimated_share` | mit `settle_balance`: gemessener Saldo über alle Teile der Abrechnung (Felder wie `balance_measured`, `null` ohne gemessenen Tag), Stand heute über alle Teile `{balance, cost, energy_estimated, base, bonus, advance, special_net}`, die Unsicherheit der Summe (wie `projection_uncertain`, Spanne `settle_range`) oder `null`; je Teil Spanne bzw. Band, unsicher, Anteil geschätzter Arbeitskosten. `settle_range` ist die Summe der Spannen aller Teile |
| `…/contract-status` | `projection_band` | auch ohne verlässliches Heizmodell (Strom, Wasser): Breite aus der Streuung gemessener Monate je Kalendermonat, mindestens 10 % der geschätzten Menge je Monat; `weather` ist dann `0`, `few_measured` `true`, wenn nur die Untergrenze trägt |
| `GET /api/summary` | `meters[].contract.measured_balance`, `.measured_until`, `.projected_end_range_total` | *(für Home Assistant)* gemessener Saldo zur letzten Ablesung und ihr Tag (Summe der Abrechnung); Spanne des erwarteten Saldos, wenn die Karte nur sie zeigt, sonst `null`. `balance` bleibt der Stand heute |
| `…/consumption` (Summe der Art) | `monthly_total[].cost_measured` | Kosten der gemessenen Tage (Grundpreis im angebrochenen Monat anteilig); die Strom-Saldo-Übersicht rechnet damit |
| `GET /api/summary` | `meters[].contract.projection_band`, `.balance_measured`, `.settle_balance`, `.settle_range` | wie im Vertragsstatus (Einsteiger-Übersicht, Home Assistant) |
| `GET /api/summary` | `meters[].contract.projected_end_balance_total` | immer gefüllt: `settle_balance`, sonst `projected_end_balance` (Attribut des Saldo-Sensors in Home Assistant; `projected_end_balance` bleibt unverändert) |
| `GET /api/reports/yearly` | Geld: `balances[].band`, `balances[].explainer.projection_band` | Breite der sicheren Schätzung; der Satz zum Saldo nennt sie („Je nach Wetter und Schätzung zwischen … und …“) |

**Geänderte Werte (v3.10.0):** Die Prognose-Werkstatt schätzt die Mengen des
Ausgangsfalls je Monat wie die Saldo-Karte (Tagesschätzung mit Kalibrierfaktor);
`months[].base_qty` und `base_cost` weichen dadurch von den Monatsmengen der
Prognose ab, wo der Faktor nicht 1 ist. Der Bericht erwartet bei einer
Abrechnung über mehrere Verträge ihre Summe.

**Seit v2.8.0** zählen `hdd` nur die Tage mit Verbrauch; `temp_days` sagt,
für wie viele davon Temperaturen vorliegen. Bei HGT-relevanten Arten mit
Zählerständen (Gas, Fernwärme, seit v3.1.0 Heizwärme) kommen die Felder des Heizmodells dazu
(Formeln in [Grundlagen §5](../verstehen/00-overview.md#5-wetterbereinigung--mehr-verbraucht-oder-nur-kälter)):

| Feld | Bedeutung |
|---|---|
| `regression_point` | `true`, wenn der Monat in die Heizkurve eingeht (eine Regel für Analyse, Bereinigung und Prognose) |
| `expected_heat` | Erwartung aus `a × HGT + c × Tage` für genau diesen Monat |
| `weather_delta_pct` | Mehr- oder Minderverbrauch in % bei gegebenem Wetter; `null` bei Teilmonaten |
| `hdd_normal` | Heizgradtage eines Normaljahrs für dieselben Tage (Klimanormal, sonst eigene Historie) |
| `heat_adjusted` | witterungsbereinigter Verbrauch: `Ist + a × (hdd_normal − hdd)`, mindestens die Grundlast — umgerechnet wird nur der Wettereinfluss laut Modell |

**Veraltet (Deprecated seit v2.8.0, entfallen mit v3.0.0):** `expected_hgt`,
`weather_adjusted`, `delta_pct`. Sie werden unverändert weiter geliefert.
`weather_adjusted` skalierte auch die Grundlast mit dem HGT-Verhältnis,
`delta_pct` verglich mit dem Mittel aller Monate und maß damit die
Jahreszeit — Nachfolger sind `heat_adjusted` und `weather_delta_pct`.

`regressions` enthält alle fünf Modelle mit `r2`/`n`/`valid`, seit
v2.8.0 dazu `curve` (Punkte `{x, y}` der Kurve bis zum größten HGT-Wert, vom
Backend gerechnet) und beim linearen Modell `se_a` (Standardfehler der
Steigung). Das Knickmodell ist stetig: `split` ist der Knick,
`base.b` der Sockel, `heat.a` die Steigung darüber. Für Heizöl und Pellets
bleibt `regressions` leer und `regressions_note` ist `"delivery_modelled"`:
Ihre Monatswerte sind nach Gradtagen verteilt, eine Kurve darüber wäre ein
Zirkelschluss.

**Seit v2.4.0 (F1011)** trägt jeder Monat zusätzlich `pre_baseline`
(`true` = liegt vor der Analyse-Zäsur des Zählers). Solche Monate bleiben
in der Antwort, gehen aber in **keine** Auswertung ein: `expected_heat`,
`weather_delta_pct` und `heat_adjusted` sind für sie `null` (das Heizmodell
beschreibt das Gebäude nach der Maßnahme), die Regressionen lassen sie aus.
Den Vorher/Nachher-Vergleich trägt `baseline_comparison`.

Dazu zwei neue Felder auf oberster Ebene:

```json
"baseline": {
  "active_from": "2021-09-01",     // null = keine Zäsur wirksam
  "active_label": "Dachdämmung",
  "first_month": "2021-10",        // erster voller Monat danach
  "events": [ { "date": "2021-09-01", "label": "Dachdämmung" } ],
  "months_total": 144, "months_after": 58, "points_after": 41,
  "limits": [                       // was gerade nicht gerechnet werden kann
    { "key": "weather_adjustment", "need": 12, "have": 144, "ok": true },
    { "key": "regression",         "need": 8,  "have": 41,  "ok": true },
    { "key": "regression_before",  "need": 8,  "have": 63,  "ok": true },   // seit v3.14.0, nur mit Zäsur
    { "key": "anomalies",          "need": 5,  "have": 58,  "ok": true }
  ]
},
"baseline_comparison": {            // null, wenn eine Epoche zu dünn ist
  "before": { "slope": 0.42, "base": 11.8, "r2": 0.97, "points": 63, "se": 0.011 },
  "after":  { "slope": 0.28, "base": 12.1, "r2": 0.98, "points": 41, "se": 0.009 },
  "delta_pct": -33.3, "unit": "kWh",
  "significant": true,               // seit v2.8.0
  "delta_pct_ci95": [-38.5, -28.1]   // seit v2.8.0
}
```

`slope` ist der Verbrauch **je Gradtag** und damit bereits
witterungsbereinigt; `delta_pct` ist die Wirkung der Maßnahme. Seit v2.8.0
sagt `significant`, ob der Unterschied belegt ist (Test der
Steigungsdifferenz, |z| ≥ 1,96), und `delta_pct_ci95` gibt den 95-%-Bereich
der Änderung; `se` ist der Standardfehler der jeweiligen Steigung.
`limits` wird auch **ohne** Zäsur befüllt — eine zu kurze Historie wird
damit erklärt, statt eine Auswertung wortlos ausfallen zu lassen.
<!-- doc-claim: baseline-regression-before -->
*(v3.14.0, additiv)* Mit einer wirksamen Zäsur steht dazu `regression_before`:
die gemessenen Heizmonate **vor** der Zäsur, mit derselben Mindestzahl wie
danach (8). Ein Monat zählt nur, wenn mindestens die Hälfte seiner Tage und
seines Verbrauchs aus Ableseabständen bis 45 Tage stammt; aus einem längeren
Abstand verteilte
Monate zählen nicht, eine geschätzte Ablesung ist dafür keine Stütze. Ist die
Grenze nicht erfüllt, fehlt `baseline_comparison`, und die Analyse nennt den
Grund. Bis v3.13 fehlte der Vergleich dann ohne Erklärung.
<!-- /doc-claim -->

**Ohne Heizkurve *(v3.1.0, additiv)*.** Bis v3.0 gab es `baseline_comparison`
nur für Arten mit Heizgradtagen. Seit v3.1.0 vergleicht die App auch Strom,
Wasser und PV vor und nach der Zäsur — über das **Tagesmittel je
Kalendermonat**, nur über Kalendermonate, die es in beiden Phasen gibt
(mindestens drei, Monate mit mindestens `min_days_period` Tagen). Die
Heizkurven-Variante trägt seitdem additiv `method: "hdd_slope"`.

```json
"baseline_comparison": {
  "method": "seasonal_mean",
  "before": { "per_year": 2810.4, "months": 9 },
  "after":  { "per_year": 2395.0, "months": 9 },
  "delta_pct": -14.8, "delta_per_year": -415.4,
  "delta_pct_ci95": [-19.6, -10.0], "significant": true,
  "months_compared": 9, "unit": "kWh"
}
```

`per_year` rechnet die verglichenen Monate auf ein Jahr hoch; `delta_pct_ci95`
kommt aus der Streuung der Monatsverhältnisse nachher ÷ vorher, `significant`
heißt: Der Bereich schließt 0 nicht ein. Beispiel: Zäsur „Balkonkraftwerk in
Betrieb“ am Strombezug ([Szenario Wohnung](../verstehen/07-szenario-wohnung.md#7-sonderfall-balkonkraftwerk)).

**Seit v2.6.0** zusätzlich `warnings` — Stände, die nicht oder nur mit
Vorbehalt in die Rechnung eingehen:

```json
"warnings": [
  { "type": "suspect",  "reading_id": "20260920-5c425cf2", "date": "2026-09-20", "counter": 0 },
  { "type": "outlier",  "reading_id": "20260220-dabada46", "date": "2026-02-20", "counter": 13300, "kind": "spike" },
  { "type": "decrease", "reading_id": "…", "date": "…", "counter": 5.0,
    "previous": { "date": "…", "counter": 18432.5 } }
]
```

| `type` | Bedeutung | in der Rechnung? |
|---|---|---|
| `suspect` | Home Assistant hat einen kleineren Stand als den vorigen geliefert; wartet auf Bestätigung (`PATCH …/readings/{id}` mit `is_suspect: false`) | nein |
| `outlier` | eingeklemmter Ausreißer desselben Geräts: `kind` = `spike` (nach oben) oder `dip` (nach unten) | nein |
| `decrease` | Stand fällt, ohne dass sich ein Ausreißer bestimmen lässt — Zählertausch oder Überlauf nicht erfasst? | das negative Intervall nicht |
| `swap_rounded` | *(v3.15.0)* Stand am Tauschtag knapp über dem Endstand des alten Geräts (`kind` = `final`) oder knapp unter dem Anfangsstand des neuen (`kind` = `initial`), innerhalb des Rundungsspielraums; `swap_counter` nennt den Stand des Tauschs, der vermutlich gerundet erfasst ist ([Datenmodell, Device](datenmodell.md#device-gerät-innerhalb-eines-zählers--zählertausch)) | ja |

Bis v2.5.3 verwarf die Rechnung nur das negative Intervall und zählte das
folgende ab dem falschen Stand voll: Ein einziger Wert 0 machte aus 190 kWh
im Monat 50.270 kWh. Ein **Überlauf** (99.998 → 12) wird richtig gerechnet,
wenn am Gerät `digits` (Stellen des Zählwerks) gepflegt ist.

### Erwartung beim Eintragen *(v3.13.0)*

`GET /api/utility/{u}/meters/{id}/reading-expectation?from=JJJJ-MM-TT&to=JJJJ-MM-TT[&exclude=<Ablesungs-ID>]` — die
erwartete Menge zwischen dem vorigen Stand (`from`) und dem neuen (`to`) nach dem Wetter, für die Rückfrage
„Tippfehler?“ in Dialog und Erfassung (Regel: [Zählerstände → Nach dem Wetter](../verstehen/11-zaehlerstaende.md#nach-dem-wetter-v3130),
GitHub #65). `exclude`: der Stand, der gerade bearbeitet wird oder *(v3.13.0)* den ein neuer am selben Tag ersetzt
(seine alte Zahl zählt nicht mit). `from` nicht vor
`to` oder kein Datum: `400`; unbekannter Zähler: `404`.

```jsonc
{ "basis": "heat_model", "reason": null, "from": "2026-01-01", "to": "2026-01-08", "days": 7,
  "expected": 39.667, "spread": 0.0, "high": 119.0, "unit": "m³", "hdd_per_day": 15.0 }
```

| Feld | Bedeutung |
|---|---|
| `basis` | woher die Erwartung kommt: `heat_model` (Heizmodell, wenn es so kaltes Wetter kennt), `other_years` (dieselben Tage anderer Jahre, seit v3.14.0 nur Jahre mit mindestens so viel Heizwetter je Tag), `degree_days` (Abstände mit mindestens so viel Heizwetter je Tag); `null`: keine Erwartung nach dem Wetter, die Erfassung prüft wie bisher mit dem typischen Tagesverbrauch |
| `reason` | warum es keine Obergrenze gibt: `not_weather` (keine Heizart), `no_temperatures` (der Abstand oder die Vergleichsabstände ohne Temperaturen und Normal), `colder_than_history` (kälter als alles bisher: die Höhe ist offen, gefragt wird nur bei „Komma vergessen?“); sonst `null` |
| `expected`, `spread` | erwartete Menge und ihre Streuung in der Zähleinheit (Gas m³ mit den datierten Faktoren des Abstands) |
| `high` | ab dieser Menge seit dem vorigen Stand fragt die Erfassung nach: das Dreifache der Erwartung, mindestens die Erwartung plus ein Viertel eines typischen Monats bzw. plus drei Streuungen; `null` ohne Obergrenze |
| `hdd_per_day` | Gradtage je Tag im Abstand (Ist-Temperaturen, fehlende Tage aus dem Normal) |

Nur lesend; für die Demo gibt es keine Antworten (die Erfassung prüft dort wie bisher).

*(v3.13.0)* **Viele Abstände in einer Anfrage:** `POST /api/utility/{u}/meters/{id}/reading-expectations` mit
`{"pairs": [{"from": "2025-11-01", "to": "2025-11-08"}, …]}` liefert `{"expectations": […]}`, je Abstand in derselben
Reihenfolge genau die Antwort von `GET …/reading-expectation` (ohne `exclude`). Die Vorschau eines CSV-Imports fragt
so einmal für die ganze Datei statt einmal je Zeile; Stände, Heizmodell und Temperaturen rechnet der Server dabei nur
einmal. Höchstens 4.000 Abstände (`errors.readingCheck.tooMany`) mit zusammen höchstens 40.000 Tagen
(`errors.readingCheck.tooManyDays`), `pairs` keine Liste (`errors.common.listExpected`)
oder ein Abstand ohne Datum bzw. rückwärts: `400`; unbekannter Zähler: `404`. Schreibt nichts, auch mit einem
Lese-Schlüssel erlaubt. Der Vorschlag einer KI (`propose_reading`, Stände aus einem Dokument, Übernehmen) nimmt
dieselbe Erwartung am Server. *(v3.13.0)* Optional `"exclude": ["<Ablesungs-ID>", …]`: die gespeicherten Stände, die
die Datei mit einem anderen Wert überschreibt; sie zählen für keinen Abstand mit (ein Stand allein: dieselbe Antwort
wie `GET …/reading-expectation?…&exclude=`). Keine Liste von Kennungen: `400` (`errors.common.listExpected`).

### Stehende Stände entfernen *(v3.14.0)*

Fällt ein Sensor aus, schickt Home Assistant weiter jeden Tag den letzten Stand (GitHub #69). Zählt der Zähler wieder,
trägt der erste neue Stand den Verbrauch der ganzen Lücke; über ein Monatsende landet er im späteren Monat. Die App
korrigiert das nicht selbst: Sie meldet die Lücke (Art `reading_catchup` in der [Agenda](#get-apiagendadays90-v310)) und
löscht die stehenden Stände erst auf Klick. Danach rechnet sie wie zwischen zwei Ablesungen: gleichmäßig über die
Lücke, bei Gas, Wärme und PV über ein Monatsende nach dem Wetter.

**Eine Lücke:** Der Zähler zählt auf demselben Gerät wieder (ein Gerätewechsel beendet die Lücke), und am Tag davor war
`reading_stale` fällig: Der letzte echte Stand kam über den Ingest und war seit `alert_days_unchanged_ingest` Tagen
(Standard 3, `0` = aus) unverändert. **Gelöscht werden nur stehende Stände aus dem Ingest** (`source: ingest`) nach dem
Tag der letzten Änderung. Dieser Stand und der Sprung bleiben; von Hand, per CSV, aus dem Posteingang oder von der KI
erfasste Stände nie.

<!-- doc-claim: edited-ingest-stays -->
*(v3.15.0, GitHub #113)*
**Ein bearbeiteter Stand aus Home Assistant ist ein eigener Stand:** Jeder Handgriff einer Person zählt: Stand, Datum,
Notiz, Preis, „geschätzt“, Zähler, „gemeldet am“, Foto, Uhrzeit oder Verdacht geändert ([`edited`](#ablesungen-edited-v3150-additiv)),
„Stand ist richtig“ (`is_verified`) oder „Nur für die Abrechnung“ (`is_billing_only`) gesetzt. Einen solchen Stand löscht
die Aktion nicht. Ist der letzte Stand vor dem Sprung mit „Stand ist richtig“ bestätigt, gibt es keine Lücke (der
Stillstand ist bestätigt), und `reading_stale` meldet ihn nicht; jeder andere Handgriff allein beendet die Lücke nicht. Die Herkunft bleibt `ingest`. Bis v3.14
prüfte die Aktion nur die Herkunft und löschte auch solche Stände.<!-- /doc-claim -->

`GET /api/utility/{u}/meters/{id}/standing-readings` — alle Lücken des Zählers, älteste zuerst:

```jsonc
{ "utility": "wasser", "meter_id": "m_waschkueche", "unit": "m³", "threshold": 3, "gaps": [
  { "changed_on": "2026-09-26", "last_standing": "2026-10-03", "resumed_on": "2026-10-04", "days_unchanged": 7,
    "counter": 22.451, "resumed_counter": 22.687, "dismissed": false,
    "readings": [ { "id": "r_1027", "date": "2026-09-27", "counter": 22.451 }, … ] } ] }
```

| Feld | Bedeutung |
|---|---|
| `threshold` | die Schwelle `alert_days_unchanged_ingest` (`0`: keine Lücken) |
| `changed_on` | Tag der letzten Änderung vor der Lücke; benennt die Lücke |
| `last_standing`, `resumed_on` | Tag des letzten stehenden Stands und der Tag, an dem der Zähler wieder zählt |
| `days_unchanged` | Tage von `changed_on` bis zum Tag vor dem Sprung, wie `reading_stale` an diesem Tag |
| `counter`, `resumed_counter` | der stehende Stand und der Stand am Tag des Sprungs |
| `dismissed` | `reading_stale` oder `reading_catchup` ist für diese Lücke abgehakt (echter Stillstand); die Oberfläche bietet den Knopf dann nicht an |
| `readings` | die Stände, die gelöscht würden: `id`, `date`, `counter`; *(v3.15.0)* für den Dialog dazu `note` (Text, leer ohne Notiz) und `is_verified` |

Zähler mit Verbrauch je Zeitraum: `400` (`errors.reading.periodMeter`); unbekannter Zähler: `404`. Nur lesend, auch mit
einem Lese-Schlüssel. In der Demo gibt es keine Stände aus Home Assistant und damit keine Lücken.

`POST /api/utility/{u}/meters/{id}/standing-readings/remove` mit `{"changed_on": "2026-09-26", "ids": ["…", …]}` —
löscht die stehenden Stände dieser Lücke in einem Schreibvorgang. Welche, rechnet der Server aus `changed_on` neu;
`ids` (optional) ist die Liste, die der Dialog gezeigt hat. Antwort `{removed, readings, activity_id, entry}`. In jedem
dieser Fälle ändert sich nichts:

- `400` `errors.common.dateInvalid` (`changed_on` kein Tag) bzw. `errors.common.listExpected` (`ids` keine Liste von
  Texten);
- `404` `errors.reading.standingNotFound` (keine Lücke ab diesem Tag, etwa schon entfernt oder die Schwelle `0`);
- `409` `errors.reading.standingChanged` (`ids` weicht von der Liste ab).

Rechte wie beim Löschen einer Ablesung: Verwalter und Mitglieder, ein Lese-Schlüssel nicht (`403`). Im Verlauf steht ein
Eintrag `updated` mit `subject.kind: "reading_catchup"`, `title_key` `activity.standingRemoved` und
`revert: {type: "records", …}`. [Rückgängig](#erledigt-mit-verlauf-v340) legt die Stände wieder an. Steht an einem
ihrer Tage inzwischen ein anderer Stand desselben Zählers, ändert sich nichts (`409` `errors.reading.standingTaken`).

### `GET /api/utility/{u}/meters/{id}/contract-status` — Saldo nach Kalender *(v2.8.0)*

Für Verträge mit Abschlägen (Gas, Strom, Fernwärme) rechnet der Saldo bis
**heute**, wie die Jahresabrechnung: Abschläge nach Zahlungsplan, Grundpreis
tagesgenau, der Verbrauch seit der letzten Ablesung geschätzt. Neue Felder je
Vertrag (additiv):

| Feld | Bedeutung |
|---|---|
| `balance_as_of` | Stichtag der Rechnung (heute, begrenzt auf die Vertragslaufzeit) |
| `projection_method` | `forecast` (Heizmodell bzw. Saisonprofil) oder `flat_average` |
| `measured_until` | Datum der letzten gültigen Ablesung. <!-- doc-claim: period-measured-until --> *(v3.14.0)* **Bei einem Zähler mit Verbrauch je Zeitraum der Tag nach dem Ende des spätesten Zeitraums** (`to` + 1 Tag; ein als geschätzt erfasster Zeitraum zählt nicht), wie eine Ablesung an diesem Tag. Ab dort schätzt der Saldo, wie bei Ständen. Bis v3.13 schätzte er ab Vertragsbeginn und zählte jeden gemessenen Monat ein zweites Mal |
| `cost_to_date` | Kosten bis zum Stichtag = `energy_cost_to_date + base_to_date - bonus_to_date` |
| `energy_cost_to_date` | Arbeitspreis × Verbrauch, gemessen plus geschätzt |
| `base_to_date` | Grundpreis tagesgenau bis zum Stichtag |
| `bonus_to_date` | Boni mit Gutschrift bis einschließlich des laufenden Monats |
| `estimated_cost_to_date` | davon geschätzt: Arbeitspreis für die Zeit seit `measured_until` |
| `estimated_cost_remaining` | geschätzte Kosten vom Stichtag bis Vertragsende |
| `advance_remaining` | noch fällige Abschläge bis Vertragsende |
| `suggested_advance` | Abschlag, der den erwarteten Saldo bis Vertragsende ausgleicht (≥ 0), sonst `null` |
| `projection_missing` | *(v3.13.0, additiv, nur wenn gesetzt)* `too_few_readings`: Es gibt noch keinen verwertbaren gemessenen Verbrauch (etwa nur den Anfangsstand eines neuen Vertrags, oder einen zweiten Stand nach wenigen Tagen), aber Tage bis zur Abrechnung. Dann sind `projected_end_balance`, `verdict`, `suggested_advance`, `advance_ongoing` und `balance_path` `null`: kein erwartetes Guthaben aus einem Verbrauch von null. Den ersten Abschlag setzt der Versorger nach dem Verbrauch vergleichbarer Kunden an (StromGVV/GasGVV § 13 Abs. 1); diese Zahl hat die App nicht. Ebenso an einem beendeten Vertrag ganz vor der ersten Ablesung oder an einem Zähler ohne Ablesung: dort sind dazu `current_balance` und `balance_measured` `null` (kein Saldo ohne gemessenen Tag). *(v3.15.1, #136)* Ebenso Wasser ohne Abschlag (`flat_average`), solange im Abrechnungsjahr noch kein Tag gemessen ist: `projected_end_balance` und `verdict` sind `null`; bis v3.15.0 0,00 und `balanced` |
| `projection_factor` | Kalibrierung der Schätzung am jüngsten Niveau (0,5–1,5); seit v3.7.0 der wirksame Faktor aus `projection_factor_base` und `projection_factor_heat` |
| `balance_path` | *(v2.16.0)* nur beim laufenden Vertrag, sonst `null`: dieselbe Rechnung als Monatsreihe vom Vertragsbeginn (seit v3.6.0 ab `balance_from`) bis zum Ende bzw. zur nächsten Abrechnung — je Monat `ym`, aufsummiert `cost` (gemessen + geschätzt + Grundpreis − Boni) und `paid` (Abschläge nach Plan − Sonderzahlungen netto), `balance = cost − paid`, `estimated` (enthält Tage nach der letzten Ablesung), `future` (Monat nach heute). Der letzte Punkt ist `projected_end_balance` |

**Geänderte Werte:** `advance_paid` zählt seit v2.8.0 die Abschläge nach
Kalender bis einschließlich des laufenden Monats (vorher nur Monate mit
Ablesung); `current_balance = cost_to_date − advance_paid +
special_payment_net`, `projected_end_balance = current_balance +
estimated_cost_remaining − advance_remaining`. `actual_cost`,
`actual_kwh_cost` und `actual_base_total` beschreiben weiterhin nur die
gemessenen Monate.

**Saldo nach der letzten gebuchten Rechnung *(v3.6.0)*:** Läuft ein
laufender Vertrag über eine erfasste Versorgerrechnung hinaus, deren Ergebnis
als Rück- oder Nachzahlung im Vertrag gebucht ist (Gas, Strom, Wasser,
Fernwärme), beginnen Saldo, Kosten, Abschläge und `balance_path` am Tag nach
dieser Rechnung. Die gebuchten Ergebnisse der Rechnungen zählen dann nicht
mehr mit, sie gleichen den Zeitraum der Rechnung aus; Sonderzahlungen davor
ebenso. `special_payments` und die Summen `special_*` nennen nur die
Zahlungen, die zählen. Neues Feld (additiv):

| Feld | Bedeutung |
|---|---|
| `balance_from` | ab wann Saldo, Kosten und Abschläge zählen: Vertragsbeginn oder der Tag nach der letzten gebuchten Rechnung des Zählers (bei einer Gruppe: ihrer Mitglieder). *(v3.13.0)* Beginnt ein Vertrag vor der ersten Ablesung, die erste Ablesung, wie seine Abrechnungsjahre: Davor ist der Verbrauch unbekannt, und Grundpreis und Abschläge dieser Monate zählten gegen einen Verbrauch von null (eine Zäsur verschiebt den Beginn nicht). *(v3.14.0)* Ein früherer Vertrag, dessen Ende vor der laufenden Abrechnungsperiode liegt: der Beginn des Abrechnungsjahrs, in das sein Ende fällt, wenn der später liegt (siehe unten). *(v3.15.1, #136)* Die Einspeisung mit Abschlagsplan ebenso ab der ersten Ablesung, wenn sie nach dem Beginn des Abrechnungsjahrs liegt (auch `billing_period.open_from` und `payouts.from`); ohne Plan ab dem Beginn des Abrechnungsjahrs |
| `settled_until` | *(v3.13.0, additiv, nur wenn gesetzt)* ein beendeter Vertrag, dessen Ende eine gebuchte Rechnung deckt: ihr letzter Tag. **`current_balance` und `projected_end_balance` sind dann 0,00, `verdict` `balanced`**, `balance_from` ist der Tag danach; `balance_measured`, `balance_path` und die Felder der Hochrechnung fehlen, `special_payments` ist leer. Nie `null` und nie `projection_missing`, auch nicht ganz vor der ersten Ablesung |

<!-- doc-claim: settled-until -->
**Frühere Verträge *(v3.13.0)*:** Ein beendeter Vertrag rechnet seinen Saldo
wie ein laufender **ab dem Tag nach seiner letzten gebuchten Rechnung**, nie
vor der ersten Ablesung; die gebuchten Ergebnisse zählen nicht mit. Seine
Rechnungen sind die, deren Ergebnis in ihm gebucht ist, und eine Rechnung
desselben Versorgers, die an einem anderen Vertrag gebucht ist und Tage dieses
Vertrags abrechnet (Jahresrechnung über einen Tarifwechsel beim selben
Versorger); die Rechnung eines anderen Versorgers rechnet ihn nie ab. Deckt
eine gebuchte Rechnung das Vertragsende, ist er abgerechnet (`settled_until`,
0,00 €). Deckt sie nur einen Teil, bleibt der Rest danach offen. Eine Rechnung,
die vor der ersten Ablesung endet, bleibt draußen. Die Abweichung zwischen
Rechnung und App steht unter „Rechnung prüfen“
(`…/bills/{id}/check`), nicht im Saldo. Bis dahin begann der Saldo eines
beendeten Vertrags an der ersten Ablesung und nahm das Ergebnis jeder
Rechnung, die hineinragte, ganz dazu. <!-- /doc-claim -->

<!-- doc-claim: ended-contract-window -->
**Frühere Verträge ohne gebuchte Schlussrechnung *(v3.14.0)*:** Liegt das Ende
eines beendeten Vertrags vor der laufenden Abrechnungsperiode, rechnet sein
Saldo im **Abrechnungsjahr, in das sein Ende fällt**: ab dessen Beginn (bzw. ab dem Tag nach seiner letzten
gebuchten Rechnung, wenn der später liegt) bis zum Vertragsende. So hat die
Karte ihn in der laufenden Periode gerechnet, und so bleibt er stehen. Die
Jahre davor gelten als abgerechnet, wie im Abrechnungsjahr. Sonderzahlungen
zählen wie in der laufenden Periode: zusätzliche Abschlagszahlungen bis zum
Vertragsende; Rück- und Nachzahlungen gleichen eine frühere Abrechnung aus und
zählen nicht. Die Rechnung eines anderen Versorgers ist nicht sein
Abrechnungsjahr (ragt sie über sein Ende zurück, gilt das Jahr nach dem
Stichtag, in das sein Ende fällt), und eine Analyse-Zäsur verschiebt den Beginn
nicht. Ein Zähler mit Verbrauch je
Zeitraum hat kein Abrechnungsjahr; dort bleibt es wie bisher (ab dem ersten
Zeitraum bzw. dem Tag nach der letzten gebuchten Rechnung). Bis v3.13 rechnete
der Saldo nach dem Ende der Periode die ganze Laufzeit ab der ersten Ablesung
und sprang ohne neue Daten, beim Wechsel zu einem anderen Versorger schon am
Tag nach dem Ende. Grundlage: § 40b Abs. 1 EnWG (Abrechnung in Zeitabschnitten,
die ein Jahr nicht überschreiten dürfen; Abschlussrechnung bei Ende der
Lieferung). <!-- /doc-claim -->

<!-- doc-claim: special-payments-billing-year (SpecialPaymentsLikeTheBillingYearTest) -->
**Sonderzahlungen wie im Abrechnungsjahr *(v3.15.0, [#114](https://github.com/Bingerminger/energietracker/issues/114))*:**
In der laufenden Abrechnungsperiode und im Abrechnungsjahr seines Endes zählt
ein Vertrag von den Sonderzahlungen **nur zusätzliche Abschlagszahlungen bis zu
seinem Ende**, auch wenn er mit seiner Periode oder in ihr beginnt. Das gilt für
`current_balance`, `projected_end_balance`, `special_payment_net`,
`special_payments`, `balance_measured.special_net` und `balance_path`.
Rück- und Nachzahlungen zählen dort nie; ein beendeter Vertrag ist mit der
erfassten und gebuchten Schlussrechnung ausgeglichen (`settled_until`). Bis v3.14
zählte ein Vertrag, der mit seiner Periode oder in ihr begann, alle
Sonderzahlungen, auch die nach seinem Ende, und die Karte lag um sie neben dem
Abrechnungsjahr. <!-- /doc-claim -->

<!-- doc-claim: settled-by-hand (SettledByHandNoteTest) -->
**Von Hand ausgeglichen *(v3.15.0)*:** Ein beendeter Vertrag ohne gebuchte
Schlussrechnung trägt `settled_by_hand`, wenn nach seinem Ende eine Rückzahlung
(bei Guthaben) bzw. Nachzahlung (bei Nachzahlung) von Hand erfasst ist:
`{date, kind, amount, of, full}` mit dem Tag der letzten Zahlung, `refund` oder
`surcharge`, der Summe der Zahlungen, dem Betrag des Ergebnisses und `full`, wenn
beide auf den Cent gleich sind. Zahlungen einer erfassten Rechnung und Zahlungen
mit dem anderen Vorzeichen zählen nicht. Der Saldo bleibt das Ergebnis; die Karte
zeigt daneben „ausgeglichen am …“ bzw. „teilweise ausgeglichen: … von …“. Das Feld
fehlt sonst (additiv); die KI liest es in `get_contracts` mit. <!-- /doc-claim -->

<!-- doc-claim: advance-missing (BalanceOutlookWordsTest) -->
**Ohne Abschlag kein Saldo *(v3.15.0, [#122](https://github.com/Bingerminger/energietracker/issues/122))*:**
Ein laufender Vertrag einer Art mit Abschlägen, für dessen laufenden Zeitraum
(ab `balance_from` bis `settle_on`) kein Abschlag über 0 € eingetragen ist, trägt
`advance_missing: true`. Die Zahlen bleiben; sie sind dann Kosten, weder
Guthaben noch Nachzahlung (wie `price_missing`). Die KI nennt dafür
`meaning: no_advance` und kein `verdict`, ebenso `/api/summary` (`verdict: null`). Für Prognosen (`expected_balance`,
`settle_balance`) und den Stand im laufenden Zeitraum (`balance_today`,
`balance_measured`) spricht ihr Satz über den Abschlag („Abschlag reicht
voraussichtlich nicht, etwa … fehlen“); „Guthaben“ und „Nachzahlung“ stehen nur
an Ergebnissen. `meaning` bleibt. <!-- /doc-claim -->

<!-- doc-claim: next-advance (FutureAdvanceTest) -->
**Erster Abschlag erst später *(v3.15.1, [#137](https://github.com/Bingerminger/energietracker/issues/137))*:**
Ein eingetragener Abschlag zählt für `advance_missing` ab dem Beginn des
Zeitraums bis `settle_on`, auch wenn er erst später beginnt (Vertrag ab 01.01.,
erster Abschlag ab 01.02.). Bis v3.15.0 zählte nur, was bis heute gilt; die Zahlen
hießen dann Kosten, obwohl die künftigen Abschläge schon abgezogen waren. Gilt
heute noch keiner, nennt additiv `next_advance` den nächsten: `from`,
`amount_eur`, dazu `every_months` und `dates_per_year`, wo der Plan sie hat.
`current_advance_amount` bleibt bis dahin `null`; ein Abschlag ab einem Tag mitten
im Monat gilt dort ab dem nächsten Monatsersten. <!-- /doc-claim -->

**Abschlagsplan der Einspeisung *(v3.15.0, [#128](https://github.com/Bingerminger/energietracker/issues/128))*:**
Ein Einspeisevertrag nimmt `advance_payments` an (dieselben Zeilen wie bei
Strom, `from`, `amount_eur`, optional Rhythmus); bis v3.14 verwarfen `POST` und
`PATCH` sie still. Gilt im laufenden Abrechnungsjahr ein Abschlag über 0 €,
trägt die laufende Zeile `feed_in_plan: true` (additiv, nur wenn gesetzt), und
`current_balance`/`projected_end_balance` sind **Vergütung minus Abschläge**
(positiv: bei der Abrechnung kommt etwas nach, negativ: der Netzbetreiber fordert
zurück), `advance_paid` die Abschläge, die bis heute gezahlt sind: der für einen
Monat ab dem 15. des Folgemonats (§ 26 Abs. 1 EEG: zum 15. für den Vormonat;
Länderkern, außerhalb Deutschlands ab dem Monatsersten), eine Zeile mit eigenen
Terminen oder Rhythmus an ihrem Tag. In der Erwartung und den Monatszeilen zählt
jeder Abschlag für den Monat, für den er gezahlt wird, wie jeder Plan nach der
Einstellung `advance_counting`. `suggested_advance`,
`advance_ongoing` und `projection_uncertain.suggested_range` bleiben bei der
Einspeisung `null`: Den Abschlag setzt der Netzbetreiber. Beginnt eine Zeile nicht am Monatsersten,
antwortet das Speichern mit `warnings: ["feed_in_advance_mid_month"]`
(gespeichert wird trotzdem). Ohne Plan bleibt alles wie bisher (der Anspruch,
kein `advance_missing`).

<!-- doc-claim: feed-in-outlook-api (FeedInOutlookTest) -->
**Einspeisung ohne Erwartung *(v3.15.1, [#136](https://github.com/Bingerminger/energietracker/issues/136))*:**
Mit Abschlagsplan, aber ohne Wettermodell (`projection_method: flat_average`)
sind `projected_end_balance` und `verdict` `null`, solange im Abrechnungsjahr
weniger Tage gemessen sind (von der ersten Ablesung bis zur letzten), als bis zur
Abrechnung offen sind. Dann steht additiv `feed_in_outlook_missing: true` an der
Zeile, in `/api/summary` (`contract`) und in der KI (`get_contracts`), und
`payouts.open_at_settle` ist ebenfalls `null`. `current_balance` und in
`/api/summary` `balance` bleiben: Der Stand ist gemessen. Bis v3.15.0 stand dort
das Mittel weniger Wintertage gegen alle Abschläge des Jahres, mit
`verdict: reclaim`. <!-- /doc-claim -->

Ohne gebuchte Rechnung nach Vertragsbeginn bleibt alles wie bisher. Bis v3.5
begann der Saldo immer am Vertragsbeginn; bei einem Vertrag über mehrere
Jahre blieb jedes Jahr ohne gebuchten Ausgleich im Saldo stehen.

**Abschlag mit Rhythmus *(v3.9.0)*:** Eine Zeile von `advance_payments` (jede
Verbrauchsart, auch Wasser) trägt optional `every_months` (`2` oder `3`; `1`
heißt monatlich und wird nicht gespeichert) und `due_dates` (Termine,
aufsteigend, keiner vor `from`; regelmäßige Termine ergeben `every_months`).
Anderes → 400 `errors.contract.advanceEveryInvalid` bzw.
`errors.contract.advanceDueBeforeStart`. Der Betrag gilt je Termin: alle N
Monate ab `from` (Tag am Monatsende geklemmt) bzw. an den Terminen und danach
jährlich zu denselben Tagen, bis zur nächsten Zeile. *(v3.15.1)* Nennt eine Zeile
genau einen Termin und `every_months` `2` oder `3`, ist er der erste: Die Raten
laufen von ihm aus alle N Monate; ohne `every_months` zählt ein einzelner Termin
wie bisher einmal im Jahr. `advance_paid`,
`advance_remaining`, `balance_path` und die Prognose zählen jede Rate ganz an
ihrem Tag; `suggested_advance` gilt dann je Termin (Rest ÷ noch fällige Raten).
Neue Felder je Vertrag, nur mit Rhythmus (additiv):

| Feld | Bedeutung |
|---|---|
| `current_advance_every_months` | Rhythmus des laufenden Abschlags in Monaten |
| `next_advance_dates` | die nächsten Termine nach heute (höchstens sechs, ein Jahr); *(v3.13.0)* ein Termin am heutigen Tag zählt in `current_balance` schon und steht nicht mehr darin |
| `current_advance_dates_per_year` *(v3.14.0)* | nur bei genannten Terminen ohne Rhythmus (ungleiche Abstände, etwa vier im Jahr, einer am Wochenende verschoben): Raten je Jahr, so viele, wie die App zählt. Der Betrag gilt dann je Termin, die Oberfläche sagt „je Termin“ statt „im Monat“ |

**Nach dem letzten Termin *(v3.14.0)*:** Decken die Termine einer Zeile kein
ganzes Jahr, etwa der erste Plan nach einem Einzug, geht es nach dem letzten
Termin im Takt des Plans weiter statt jährlich. Takt ist der Abstand der
letzten zwei Termine, nur wenn alle Abstände gleich sind und ein, zwei oder drei
Kalendermonate betragen. Ein Jahresplan deckt mit seinen Terminen (Anzahl ×
Takt) mindestens zehn Monate: zehn bis zwölf monatliche, fünf zweimonatliche
oder vier vierteljährliche Termine. Er bleibt wie bisher, ein Plan mit elf
Terminen bekommt keinen zwölften. Die
angenommenen Raten tragen in `advance_dates` der Monatszeilen `assumed: true`
und zählen in Saldo, Prognose und Vorschlag mit. Angenommen wird nur in der
letzten Zeile des Plans: Mit einer neuen Zeile (dem neuen Plan aus der Rechnung
oder den laut Rechnung gezahlten Abschlägen aus dem Posteingang) entfällt die
Annahme, dazwischen gilt wie bisher nur, was genannt ist. Dazu je Vertrag
(additiv, nur dann):

| Feld | Bedeutung |
|---|---|
| `advance_plan_end` | letzter genannter Termin des Plans |
| `advance_assumed_from` | erster angenommener Termin danach |

*(v3.15.0, B-06)* Läuft der Plan alle zwei oder drei Monate, übernimmt eine neue Abschlagszeile ohne eigene `due_dates` beim Speichern die Termine der Zeile davor
(im Jahrestakt ab ihrem `from`) und deren `every_months`, außer sie nennt einen anderen Rhythmus; gespeicherte Zeilen
bleiben. *(v3.15.1)* Hat die Zeile davor nur einen Termin, erbt die neue den Rhythmus und den nächsten Termin dieser
Reihe ab ihrem `from`. *(v3.15.0, F1045)* Agenda-Art `price_change_reading`: „Stand am Preiswechsel ablesen“ am Tag eines neuen
Arbeitspreises (nicht am Vertragsbeginn), `ref.price_from`; angekündigt bis zum Ende des Fensters, fällig von drei Tagen
davor bis drei Tage danach, erledigt mit einem Stand in diesen Tagen (`ref.near_from` bis `ref.near_until`). *(v3.15.0,
st27)* `ref.trigger`: `price` (eingetragene Preiszeile), `tax` (Steueränderung auf den Arbeitspreis, Länderkern, dann auch
`ref.tax_change`) oder `new_year_price` (offener Hinweis `new_year_price`); „Preis bleibt gleich“ beendet `tax` und
`new_year_price`. *(v3.15.0, E40)* Abhakbar
(`can_mark_done`, `POST /api/agenda/done`): Der Eintrag im Verlauf trägt den Grund `activity.reason.notRead`
(„nicht abgelesen“); die Oberfläche bietet dafür „Ich lese nicht ab“. Ein Preis zählt, wenn der Vertrag an seinem Tag
gilt wie in der Vertragsauswahl: Ein weiterlaufender Vertrag (`auto_renews`) gilt nach seinem gespeicherten Ende weiter, bis
ein Folgevertrag beginnt; ein beendeter nicht.

<!-- doc-claim: new-year-price (NewYearPriceTest) -->
*(v3.15.0, C1)* Agenda-Art `new_year_price`: **neues Jahr ohne neuen Preis.** Gilt ein Vertrag am 01.01. (nach der Regel
der Vertragsauswahl) und hat er keinen Preiseintrag ab dem 01.12. des Vorjahres (Arbeits-, Grund-, Leistungs-, Messpreis,
Preise je Mitglied, Wasser je Sparte), steht der Hinweis vom 01.12. bis 31.01. in „Zu tun“, im Kalender am 01.01.
(`ref.year`, `ref.price_from`, `ref.last_price_from`, `ref.until`). *(v3.15.1, #138)* Der Betrag für Modul 1
(`grid_reduction`) ist kein neuer Preis: Er kommt vom Netzbetreiber, der Hinweis bleibt. Nicht bei Angeboten, Einspeisung, Monatspreisen und
dynamischem Tarif, ohne jeden Preis, mit einer Preisgarantie über den 01.01. hinaus und bei einem Zähler außer Betrieb.
Abhakbar (`can_mark_done`) mit dem Grund `activity.reason.priceUnchanged` („Preis bleibt gleich“), für das Jahr (Vorkommen
am 01.01.); ein neuer Preis erledigt ihn aus den Daten. Dieselbe Regel liefert in der Vertragsliste
(`GET /api/utility/{u}/contracts` und ein Vertrag) additiv `new_year_price` mit `year`, `from`, `last_price_from`, `until`,
`uid` und `occurrence`, nur solange der Hinweis offen ist.
<!-- /doc-claim -->

<!-- doc-claim: tax-change (ElectricityTax2027Test) -->
*(v3.15.0, st27)* **Steueränderung zum 01.01.** (Länderkern, `Charges::taxChanges`, nur verkündete Werte; heute die
Stromsteuer: 20,50 → 1,00 €/MWh am 01.01.2027, zurück auf 20,50 am 01.01.2028): Dann fragt `new_year_price` auch bei
einer Preisgarantie über den 01.01. hinaus, und erst ein Preiseintrag ab dem 01.01. zählt als neu. Agenda
(`ref.tax_change`) und Vertragsliste (`new_year_price.tax_change`) tragen die Änderung: `tax` (`electricity_tax`), `on`,
`rate_before`, `rate_after`, `unit` (`EUR/MWh`, netto), `direction` (`down`, `up`), `source`, `pass_on` (`null` oder
`{source}`: Pflicht zur Weitergabe ohne Ausnahme für Preisgarantien, 2027 `de.enwg.118.55`), dazu nur zur Anzeige
`ct_per_kwh_net`, `vat_pct` und `ct_per_kwh_gross` (gerundet auf Hundertstel Cent). Die App rechnet nicht mit dem Satz.
Das KI-Werkzeug `get_deadlines` liest dazu `ref.trigger` und je Eintrag `tax_change` mit `tax`, `on`, `direction`,
`pass_on` und den Sätzen `rate_before`, `rate_after` sowie dem Unterschied `ct_per_kwh_net`, `ct_per_kwh_gross` als
Zahl-Objekte (Herkunft `law`, der Unterschied `derived`).
<!-- /doc-claim -->

Beide stehen auch in `values_on` der Vertragsliste, dazu dort
`advance_dates_per_year` wie oben. Die Agenda meldet das Ende als Art
`advance_plan_end`. In der Werkstatt (`POST /api/forecast/scenario`) tragen
`billing.advance_dates_per_year` und `advance.dates_per_year` die Raten je
Jahr der genannten Termine ohne Rhythmus; der laufende Abschlag verschiebt sich
dann je Rate um die Kosten von zwölf durch diese Zahl Monaten.

Ohne Rhythmus bleiben alle Werte wie bisher. Wasser: `schmutzwasser.base_prices`
*(v3.9.0, optional)* ist der Grundpreis des Schmutzwassers (`eur_per_month`); er
zählt in Kosten, Saldo und Prognose wie der des Trinkwassers.

**Ganze Rate am Fälligkeitstag *(v3.13.0)*:** Mit der Einstellung
`advance_counting: "due_day"` (Tag `advance_due_day`, unten bei
`PATCH /api/settings`) zählt jede monatliche Zeile wie eine Zeile mit Rhythmus:
eine ganze Rate an jedem Fälligkeitstag im Vertrag. Dann tragen auch monatliche
Abschläge `current_advance_every_months` (`1`) und `next_advance_dates`;
`advance_paid`, `balance_measured`, `advance_remaining`, `balance_path`,
`months_left` (noch fällige Raten) und `suggested_advance` zählen nach Terminen,
Monatszeilen tragen `advance_dates`, und `advance_measured_eur`, die
Abrechnungsjahre und `…/bills/{id}/check` zählen jede Rate in dem Zeitraum, in
dem ihr Tag liegt. Gespeichert wird am Vertrag nichts. Mit dem Standard
`pro_rata` bleibt jede Antwort, wie sie war.

### Verträge tagesgenau, Kündigungsstichtag *(v2.9.0)*

**Vertragsfelder (additiv, optional):** `notice_period_days` (0–730, Vorrang
vor `notice_period_months`), `notice_mode` (`term_end` | `month_end` |
`any_day`, `null` = automatisch) und `auto_renews` (`false` = gekündigt).
Ungültige Werte → 400 `errors.contract.noticeDaysOutOfRange` bzw.
`errors.contract.noticeModeInvalid`. Bedeutung:
[Datenmodell](datenmodell.md).

**Monatszeilen** (`…/consumption`, Gas/Strom/Fernwärme/Heizöl/Pellets/PV):
Vertrag und Preise gelten ab ihrem Tag. `contract_id` ist der Vertrag mit
den meisten Tagen im Monat; neu sind `contract_assumed` (`true` = der
Vertrag ist abgelaufen und läuft ohne Nachfolger weiter) und — nur bei mehr
als einem Vertrag im Monat — `contract_parts[]` mit je `contract_id`,
`days`, `kwh`, `kwh_cost`, `base_price_eur`, `advance_eur`, `bonus_eur`,
`cost`, `assumed`. Die Summen der Monatszeile sind die Summen der Teile.
*(v3.12.0)* Wasser ebenso: Vertrag und Preise der drei Sparten gelten ab ihrem
Tag, ein Monat mit zwei Verträgen trägt `contract_parts[]` (dazu je Teil `m3`
und `trinkwasser`, `schmutzwasser`, `niederschlagswasser` mit Menge und
Kosten); bis v3.11 blieb Wasser beim Vertrag und Preis des Monatsersten.
`trinkwasser.ct_per_m3` ist dann der Preis im Mittel des Monats (Kosten ÷
Menge). *(v3.7.0, additiv)* Monate mit
Bonus tragen `bonus_items[]` — je Bonus `credit_date`, `amount_eur`, `type`
(`sofort`, `wechsel`, `neukunde`, `sonstige`) und `label` (Notiz); ihre Summe
ist `bonus_eur`. In `monthly_total` der ganzen Art stehen dann auch
`bonus_eur` und `bonus_items`. `cost` bleibt nach Abzug des Bonus; die
Oberfläche zeigt in der Kachel „Kosten“ `cost + bonus_eur` und den Bonus als
eigene Zeile.

**`contract-status`, neue Felder je Vertrag:**

| Feld | Bedeutung |
|---|---|
| `renewed` | abgelaufen, ohne Nachfolger, nicht gekündigt: läuft weiter (`is_current: true`); der Saldo rechnet bis zur nächsten Abrechnung |
| `cancel_by` <!-- doc-claim: contract-status-cancel-by --> | letzter Tag, an dem die Kündigung zugehen kann (Kündigungsstichtag, [Rechtsgrundlagen](rechtsgrundlagen.md) Nr. 52: endet der Vertrag am Monatsletzten, der Monatsletzte); bei jederzeit kündbaren Verträgen (`open_ended`, `min_term`) heute; `null` bei weiterlaufenden Verträgen (`renewed`), in der Grundversorgung (`basic_supply`, *v3.14.0* auch vor dem Ende) und ohne Frist (`unknown`) |
| `days_to_cancel` | Tage bis `cancel_by` (negativ = vorbei) |
| `cancel_end` | *(v3.13.0, additiv)* das Ende, zu dem `cancel_by` kündigt: in der Verlängerung der Fernwärme (`renewal_term`) deren Ende (Tag vor `switch_date`), sonst das Vertragsende (`null` ohne Ende) |
| `switch_date` | frühester Tag beim neuen Anbieter |
| `notice_basis` <!-- doc-claim: contract-status-notice-basis --> | `fixed_end` (Ende eingetragen, Kündigung zum Laufzeitende), `open_ended` (jederzeit kündbar), `min_term` (jederzeit, frühestens zum Ende der Mindestlaufzeit), `renewed` (läuft nach dem Ende weiter, die Frist steht im Vertrag), `renewal_term` (Fernwärme in Deutschland nach dem Ende: Verlängerung um fünf Jahre nach § 32 AVBFernwärmeV, `cancel_by` ist ihr Kündigungstag), `basic_supply` (Grundversorgung, Strom und Gas in Deutschland: zwei Wochen Frist zu jedem Tag, egal was bei Frist, Art und Ende eingetragen ist, aber nie über ein eingetragenes Ende hinaus: Liegt es vor Ablauf der zwei Wochen, ist der Wechseltag der Tag danach *(v3.14.0)*; *v3.14.0* auch vor dem Ende und ohne Ende, bis v3.13 nur nach dem Ende) oder `unknown` (keine Frist gepflegt) |
| `remind_basis` | `cancel_by` oder `end` — worauf sich `remind_stage` und `should_remind` beziehen; `null` bei offenen und weiterlaufenden Verträgen (keine Stufen-Erinnerung); *(v3.13.0)* `cancel_by` bei Fernwärme in der Verlängerung (`renewal_term`) |
| `cancel_missed` | Stichtag verstrichen, der Vertrag läuft über sein Ende hinaus |
| `price_increase` | nächste eingetragene Erhöhung: `{from, working_price_ct: [alt, neu] \| null, base_price_eur: [alt, neu] \| null}`, sonst `null`. *(v3.11.0, additiv)* `announced_on` (Datum des Schreibens am neuen Preis oder `null`), `special_termination_until` (Kündigung bis … laut Schreiben oder `null`), `vat_only` (nur die Umsatzsteuer ändert sich), `supply_kind`, `termination` (`special`, `basic`, `unknown` oder `null`: kein Sonderkündigungsrecht, etwa Fernwärme, reine Steueränderung, Land nicht DE), `legal_deadline` (Tag vor der Änderung), `deadline` (das frühere aus beiden), `notes` (Sätze des Hinweises, Katalog `rights.priceNote.<note>`: `special`, `basic`, `unknown`, `stepped`, `vat`, `heat`) und `note_params` (`{gvv}`) |

**Weiterlaufende Verträge** <!-- doc-claim: contract-status-renewed --> *(Stand
v3.13.0)*: Wie sich ein Vertrag nach seinem Ende kündigen lässt, steht im
Vertrag; die App erfindet keine Frist (`notice_basis: renewed`, `cancel_by`
und `switch_date` `null`, Rechtsgrundlagen Nr. 59). Mit Regel: ein
eingetragener Folgevertrag (`renewed`, `switch_date` = sein Beginn), die
Grundversorgung (`basic_supply`, `switch_date` = heute + 15 Tage, ohne
datierten Stichtag) und Fernwärme in Deutschland (`renewal_term`). Bis v3.3
stand `cancel_by` hier jeden Tag auf heute, bis v3.10 galt „höchstens ein
Monat Frist“.

**Grundversorgung** *(v3.14.0)*: Strom und Gas in Deutschland mit
`supply_kind: basic` rechnen auch vor dem Ende und ohne Ende mit zwei Wochen zu
jedem Tag, egal was bei Frist, Art und Ende eingetragen ist: `notice_basis:
basic_supply`, `switch_date` = heute + 15 Tage, `cancel_by` und
`days_to_cancel` `null`. Bis v3.13 galt vor dem Ende die eingetragene Frist,
ohne Frist gab es keinen Termin. Wie bisher bleiben ein Vertrag, der heute nicht
läuft (beginnt erst oder ist vorbei), und einer, der sich nicht verlängert
(`auto_renews: false`) und vor Ablauf der zwei Wochen endet. *Geänderte Werte:*
`switch_date`, `cancel_by`, `days_to_cancel`, `remind_basis` (`end` statt
`cancel_by`, wenn ein Ende eingetragen ist) und `cancel_missed` (nie `true`);
„Wechsel prüfen“ (`…/tariff-switch`) wechselt zum selben Tag.

**Geänderte Werte:** Monate mit einem Vertragswechsel oder einer
Preisänderung zur Monatsmitte, Abschläge im ersten und letzten Vertragsmonat
(anteilig) und Verbrauch nach einem Vertragsende ohne Nachfolger (bisher
0 €). `days_until_end` zählt weiter bis zum Vertragsende; `remind_stage` und
`should_remind` beziehen sich bei gepflegter Frist auf `cancel_by`
(`remind_basis: "cancel_by"`).

**`tariff-switch`:** Der Block `current` trägt zusätzlich
`notice_period_days`, `notice_mode` und `renewed`; ein weiterlaufender
Vertrag bildet die Bindungskette, statt „kein laufender Vertrag" zu melden.
*(v3.15.1)* `year1_eur`, `year2_eur` und `monthly[].cost` enthalten bei Vertrag
und Angebot alle festen Kosten: Grundpreis, Leistungs- und Messpreis der
Fernwärme (nennt ein Angebot keine, die des heutigen Vertrags) und die
Reduzierung nach § 14a Modul 1 (immer die des heutigen Vertrags).

**`tariff-comparison` (Rückblick):** Echte Verträge zeigen, was die Rechnung
gebucht hat (bei zwei Verträgen im Monat nur ihren Teil). Schattenverträge
gelten als Preisblatt für **alle** Monate des Zeitraums, vor ihrem ersten
Preiseintrag mit dessen Preis — bis v2.8 nur für ihre Laufzeit, womit ein
Sommerangebot ohne Winter billiger aussah. *(v3.15.1)* `vs_real_eur` und
`vs_real_pct` eines Angebots zählen nur Monate, die ganz abgerechnet sind (an
jedem Tag ein Vertrag mit Arbeitspreis); additiv `vs_real_months` nennt ihre
Zahl, ohne einen solchen Monat 0 und beide `null`. `total_eur` und `consumption`
gelten weiter für den ganzen Zeitraum. Seit v2.12.0 trägt die Antwort
`years`: die Jahre mit Verbrauchsdaten, neueste zuerst — auch dann, wenn das
gewählte Jahr leer ist, damit die Jahresauswahl bedienbar bleibt.

**`PATCH /api/settings`:** `billing_cycle_anchor_*` muss ein Kalendertag
`MM-TT` sein, sonst 400 `errors.settings.valueInvalid`.
`min_temp_days_forecast` ist **veraltet** (ohne Wirkung,
entfällt frühestens mit v4.0.0); es wird weiter geliefert und angenommen. `baujahr` (Jahreszahl
1000 bis 2100 oder leer) wirkt seit v3.15.0 wieder: Die Werkstatt in drei Stufen schlägt daraus die
Heizflächen vor. Seit v2.13.0
gilt das auch für `billing_cycle_anchor_heizoel` und `…_pellets`; neu ist
`billing_cycle_anchor_pv_einspeisung` (Default `01-01`). *(v3.13.0)*
`advance_counting` ist `pro_rata` (Default, tagesanteilig) oder `due_day` (ganze
Rate am Fälligkeitstag), `advance_due_day` eine ganze Zahl von 1 bis 31 (Default
1, in kürzeren Monaten der letzte Tag; `null` oder `""` stellt 1 wieder her);
anderes → 400 `errors.settings.valueInvalid`. Beide gelten für alle Verträge
([Einstellungen](einstellungen.md#abschläge-zählen-v3130)).

### Verträge: Fernwärme-Fixkosten, `warnings` *(v3.1.0, additiv)*

**Fernwärme** (CALC-31) — fünf optionale Felder am Vertrag, nur bei
`fernwaerme`:

| Feld | Bedeutung | Grenzen |
|---|---|---|
| `capacity_kw` | Anschlussleistung in kW | 0–100.000 |
| `capacity_prices` | Leistungspreis, datierte Liste `[{from, eur_per_kw_year}]` | wie die anderen Preislisten |
| `metering_prices` | Messpreis, datierte Liste `[{from, eur_per_year}]` | wie die anderen Preislisten |
| `co2_g_per_kwh` | Emissionsfaktor des Wärmenetzes in g CO₂ je kWh | 0–2000 |
| `primary_energy_factor` | Primärenergiefaktor, nur gespeichert und angezeigt | 0–5 |
| `co2_heat_ets1` | *(v3.15.0)* Wärme aus einer Anlage im EU-ETS 1: `yes`, `no`, `unknown`; leer bzw. `null` gilt als `unknown`. Wählt den CO₂-Preis der Fernwärme ([CO₂-Preis und Aufteilung](#co₂-preis-und-aufteilung-v310)) | einer der drei Werte |

`null` oder leer entfernt einen Wert; Dezimalkomma wird angenommen. Ein
ungültiger Wert → `400` `errors.contract.valueInvalid`, ein Leistungspreis ohne
Anschlussleistung → `400` `errors.contract.capacityMissing`.

```text
feste Kosten je Monat = Grundpreis + capacity_kw × Leistungspreis / 12 + Messpreis / 12
Beispiel ohne Grundpreis: 10 kW × 60 / 12 + 120 / 12 = 60 € je Monat
```

Die festen Kosten rechnen überall wie der Grundpreis — Monatszeilen (`…/consumption`),
`contract-status` samt Saldo, Prognose und Rechnungsprüfung —, nach
Kalendertagen des Monats; Stichtage der beiden Listen teilen Abschnitte wie
eine Preisänderung. `co2_g_per_kwh` ersetzt für die Monate des Vertrags den
Wert `co2_fernwaerme` in `co2_kg` und ist die Grundlage des CO₂-Preises der
Fernwärme ([CO₂-Preis und Aufteilung](#co₂-preis-und-aufteilung-v310)).
Schattenverträge zählen dafür nicht.

**`warnings`** — `POST` und `PATCH` eines Vertrags (jeder Art) liefern den
gespeicherten Vertrag, seit v3.1.0 additiv mit `warnings`, wenn es etwas
anzumerken gibt. Werte: `term_over_24_months` — bei Strom und Gas endet die
Mindestlaufzeit (`min_term_end`) mehr als 24 Monate nach Vertragsbeginn (§ 309
Nr. 9 BGB); *(v3.11.0)* `term_over_10_years` — bei Fernwärme mehr als zehn Jahre
(§ 32 AVBFernwärmeV). Bis v3.10 kam `term_over_24_months` bei jeder Art, auch
bei Fernwärme und Wasser (GitHub #55). *(v3.15.0)* Beide Hinweise nennen
deutsches Recht und kommen nur, wenn das Land (Einstellung `country`)
Deutschland ist; bis v3.14 kamen sie in jedem Land.
Gespeichert wird der Hinweis nicht, der Vertrag schon; `GET` liefert ihn ebenso
wenig. Die Oberfläche zeigt ihn nach dem Speichern. *(v3.11.0, GitHub #54)*
`contract_conflict`: Der gespeicherte Vertrag widerspricht einem anderen; die
Zeilen stehen dann in `conflicts` ([Abdeckung und Widersprüche](#verträge-phase-values_on-v340-additiv)).
Nicht blockierend.

```json
{ "success": true, "data": { "id": "c_strom_004", "start": "2026-11-01",
  "min_term_end": "2029-10-31", "…": "…", "warnings": ["term_over_24_months"] } }
```

### Gruppenvertrag *(v3.1.0)*

Ein Vertrag kann seit v3.1.0 statt einem Zähler einer **Zählergruppe**
gehören ([#17](https://github.com/Bingerminger/energietracker/issues/17)) —
etwa ein Doppeltarifzähler mit Hoch- und Niedertarif (HT/NT), dessen zwei
Zählwerke als zwei Zähler in einer Gruppe stehen. Nur bei Arten mit
Abschlagsverträgen: Gas, Strom, Fernwärme.

| Feld | Bedeutung |
|---|---|
| `meter_group_id` | Ziel des Vertrags; dann ist `meter_id` `null`. Die Gruppe muss zur Art gehören und Mitglieder haben, sonst `400` `errors.contract.targetInvalid` |
| `working_prices_by_meter` | optional `{zähler_id: [{from, ct_per_kwh}]}` — eigener Arbeitspreis je Mitglied (HT/NT). Fehlt ein Mitglied, gilt `working_prices`. Preise für einen Zähler außerhalb der Gruppe → `errors.contract.targetInvalid` |

`PATCH` mit `meter_group_id` hängt einen Vertrag auf eine Gruppe um, `PATCH`
mit `meter_id` zurück auf einen Zähler (dann entfallen `meter_group_id` und
`working_prices_by_meter`). `GET …/contracts?meter_id=<gruppen-id>` liefert die
Verträge der Gruppe.

**So rechnet die App.** Jedes Mitglied rechnet seinen Verbrauch zu seinem
Arbeitspreis. Grundpreis, Abschläge und Boni trägt nur das **erste Mitglied**
in der Reihenfolge der Zählerliste — so zählen sie genau einmal, und jede Summe
über Zähler (Verbrauchsart, Übersicht, PDF, CSV, Effizienz) stimmt ohne
Sonderweg.

```text
Beispiel (Spezifikation): HT 2.000 kWh × 30 ct + NT 1.000 kWh × 22 ct + 12 × 12 € Grundpreis
                          = 600 € + 220 € + 144 € = 964 € im Jahr
```

**Keine Doppelung.** Ein Mitglied darf im Zeitraum eines Gruppenvertrags keinen
eigenen echten Vertrag haben, und umgekehrt: `400`
`errors.contract.groupMemberOverlap` — den alten Vertrag vorher beenden.
Schattenverträge auf der Gruppe sind erlaubt. Eine Gruppe, an der Verträge
hängen, lässt sich nicht löschen (`errors.meter.groupHasContracts`).

**Auswertungen der Gruppe** (Summe der Mitglieder) liefern die Routen
`GET /api/utility/{u}/meter-groups/{id}/consumption`, `…/contract-status`,
`…/forecast`, `…/tariff-switch` und `…/bill-check` (Klasse B) in derselben Form
wie für einen Zähler; die Zähler-Routen `…/meters/{id}/…` nehmen die
Gruppen-ID ebenfalls an. Unterschiede:

- **Mischpreis.** Hochrechnung im Saldo, Prognose und Wechselentscheidung
  rechnen mit einer Gesamtmenge. Bei Preisen je Mitglied nehmen sie einen
  Mischpreis, gewichtet mit dem Verbrauch der Mitglieder in ihren letzten zwölf
  Monaten; der Vertrag trägt dort `working_prices_blended: true`.
- **Rechnungsprüfung.** Die Abschnitte der Mitglieder stehen nacheinander, jede
  Zeile mit `meter_id` und `meter_name`; die festen Kosten zählen einmal (beim
  ersten Mitglied). Die Antwort trägt `group_id`.
- **Mitglieder.** `contract-status` eines Mitglieds trägt additiv
  `group_contract: {group_id, contract_id}` — der Saldo steht beim
  Gruppenvertrag.
- **Prognose (v3.13.0).** Führt der Gruppenvertrag Arbeitspreise je Zählwerk
  (`working_prices_by_meter`, HT/NT), ist die Menge eines Prognosemonats der
  Gruppe die Summe der Prognosen ihrer Zählwerke (ohne Subzähler eines
  Mitglieds); fehlt einem Zählwerk die Prognose, rechnet die Gruppe den Monat
  selbst. Bis v3.12 nahm die Gruppe den Median ihrer Summe, der bei Strom ab drei
  Werten je Kalendermonat neben HT + NT liegen kann. Die Arbeit eines Monats
  rechnet je Zählwerk seine Menge zu seinem Arbeitspreis (bis v3.12 die
  Gesamtmenge mit einem Mischpreis aus zwölf Monaten), dazu Grundpreis und
  Abschlag des Gruppenvertrags; `working_price_ct` und `unit_eur` sind der Preis
  des Monats. Die Prognose eines Zählwerks bleibt ohne Grundpreis und Abschlag. Die Seite „Prognose“ bietet
  die Gruppe vor ihren Zählwerken an, der Jahresbericht zählt sie einmal,
  `/api/summary` nennt sie an jedem Zählwerk als `group_forecast_12m`. <!-- doc-claim: register-price -->
  *(v3.15.0)* Die Prognose eines Zählwerks
  rechnet an jedem Tag nach dem Vertrag, der für das Zählwerk gilt (ein eigener
  früherer Vertrag endet, wo der Gruppenvertrag beginnt), und seine Arbeit zu dem
  Preis, den der Gruppenvertrag für dieses Zählwerk und diesen Tag hat: datierte
  Preise tagesgenau, Preise je Monat mit `price_carried` bzw. `price_assumed` wie
  bei der Gruppe. Mit Preisen je Zählwerk ist die Gruppe in jedem Monat, den alle
  ihre Zählwerke prognostizieren, die Summe der Zählwerke plus `fixed_eur`, auf
  den Cent. Nicht so mit einem Preis für alle Zählwerke (die Gruppe rechnet dann
  ihre eigene Menge) und an Tagen ohne Preis für das Zählwerk (kein Vertragstag,
  kein Arbeitspreis): Dort nimmt jedes seinen eigenen letzten bekannten Preis. Bis
  v3.14 rechnete das Zählwerk ohne eigenen Vertrag jeden Monat zum letzten
  bekannten Preis.<!-- /doc-claim -->
  *(v3.15.1)* **Ohne Gruppenvertrag** kommt das Geld der Gruppe aus den Verträgen
  ihrer Zähler: `fixed_eur` ist die Summe ihrer Grundpreise, `unit_eur` ihr mittlerer
  Preis nach Menge. `contract_id` und `advance_estimated` bleiben `null`. Bis v3.15.0
  fehlten die Grundpreise.
- **Fehlendes Mitglied (v3.14.0, additiv).** <!-- doc-claim: members-missing -->
  Eine Monatszeile der Gruppe trägt `members_missing` (Liste der Zähler-Kennungen),
  wenn ein Mitglied in diesem Monat zählen sollte und keine Zeile hat: ab seinem
  ersten eigenen Monat, außer Betrieb (`active: false`) nur bis zu seinem letzten.
  Typisch sind ein Zählwerk, das früher zuletzt abgelesen ist, und ein Zählertausch
  ohne Endstand. Die Summe bleibt die der Mitglieder mit Zeile, keine Zahl ändert
  sich; ein Mitglied ganz ohne Zeilen fehlt nirgends. Die Monatstabelle der Gruppe
  (Seite der Verbrauchsart, `?meter=<Gruppe>`) und der Verlauf der Prognose zeigen
  „unvollständig, ohne NT“, die KI `members_missing` an
  Monat, Jahr und Summe von `get_consumption`. Hat ein Mitglied in Betrieb weniger
  als 6 Monatszeilen und darum keine eigene Prognose, trägt die Prognose der Gruppe
  in `warnings` `{code: "member_no_forecast", members: [{meter_id, name, months}],
  min_months: 6}`; ihre Prognosemonate bleiben, wie sie sind. <!-- /doc-claim -->

Agenda, Kalender und Empfehlungen (Kündigungsstichtag, Vertragsende,
Preiserhöhung) laufen auch für Gruppenverträge. Hintergrund:
[Meter-Topologie](../verstehen/13-meter-topologie.md#gruppenvertrag-v310).

### Rest-Abrechnung am Elternzähler *(v3.9.0, additiv)*

Hat ein Subzähler (`parent_meter_id`) einen eigenen Vertrag oder rechnet er über
den Gruppenvertrag seiner Gruppe, rechnen die Verträge des Elternzählers nur den
Rest: gemessen minus Subzähler, an den Tagen mit eigenem Vertrag
([Meter-Topologie](../verstehen/13-meter-topologie.md#rest-abrechnung-v390)).
Gas, Strom, Fernwärme und Einspeisung; nicht Wasser. Neue Felder, nur wo die
Regel greift:

| Wo | Feld | Bedeutung |
|---|---|---|
| Monatszeile des Elternzählers (`…/consumption`, auch einer Gruppe) | `billed_kwh` | Menge seiner Verträge (Rest, nie unter null); `kwh` bleibt die Messung |
| ebenda, `…/contract-status` (je Vertrag), `…/bill-check` (`totals`) | `rest_of` | `{measured, submeters: [{meter_id, name, kwh}], rest, billed}` — `rest` = gemessen − Subzähler (mit Vorzeichen), *(v3.12.0)* `billed` = die Menge, die der Vertrag rechnet: je Abschnitt bzw. Monat nie unter null, also `rest + short_kwh` (der Hinweis nennt sie). Dazu nur wenn es sie gibt `estimated_kwh` (letzte Tagesrate des Subzählers fortgeschrieben, höchstens 92 Tage), `open_days` (Tage ohne Stand des Subzählers), `short_kwh` (Rest unter null, nicht berechnet), *(v3.15.1)* `settled_kwh` (mit anderen Tagen desselben Ableseabstands verrechnet, mit Vorzeichen; dann `billed` = `rest + short_kwh + settled_kwh`, über den ganzen Abstand 0; nur Gas und Fernwärme mit Teilung nach Gradtagzahlen) |
| `…/bill-check`, Zeilen und `totals` | `measured_kwh`, `submeter_kwh` | Messung und Abzug je Abschnitt; `kwh` ist dort die Menge des Vertrags. *(v3.15.1)* Zeilen mit `settled_kwh`: `kwh` = `measured_kwh − submeter_kwh + settled_kwh` |
| `…/forecast`, Prognosemonate | `billed_kwh`, `deducted_kwh`, `rest_of` | Kosten und Abschlag rechnen mit `billed_kwh`; `kwh` bleibt die Prognose der Messung |
| Gruppe (Monatszeile, `…/contract-status`, Gruppen-`bill-check`), seit v3.10.0 | `rest_of.registers` | je Zählwerk (Mitglied) `{meter_id, name, obis, measured, deducted, rest, billed}` (`billed` seit v3.12.0), `short_kwh` nur mit Rest unter null. Gerechnet wird je Zählwerk (HT − HT, NT − NT, jedes zu seinem Preis); ein Zählwerk unter null zählt nicht gegen ein anderes. Der Mischpreis der Gruppe (Prognose, Saldo-Schätzung, Tarifvergleich) ist mit dieser Menge je Zählwerk gewichtet |

Summen über Zähler (`…/consumption` der Art `monthly_total`, Abrechnungsjahr
der Art, Jahresbericht, PDF, CSV) zählen die **Menge** weiter nur aus Zählern
ohne Elternzähler und das **Geld** zusätzlich aus Subzählern mit eigenem
Vertrag (Kosten, Abschläge, Saldo, Boni). `contract-status`, Rechnungsprüfung,
Tarifvergleich (`actual_kwh`, `consumption`, `expected_consumption`) und
Prognose-Werkstatt rechnen mit dem Rest.

<!-- doc-claim: submeter-at-rate -->
**Subzähler ohne eigene Prognose *(v3.14.0)*.**
Hat ein Subzähler mit eigenem Vertrag weniger als 6 Monatszeilen, zieht die
Prognose des Zählers davor ihn mit seiner mittleren Tagesrate der letzten zwölf
Monatszeilen ab (wie bisher). Die erwarteten Kosten des Jahresberichts
(`money.forecast`) zählen sein Geld jetzt zur selben Rate und in denselben
Monaten: Menge × Arbeitspreis und Grundpreis seiner Vertragstage. Gekennzeichnet
als geschätzt: `estimated_cost` (der geschätzte Teil von `cost`),
`estimated_meters` (Namen) und ein Satz in `text`. Bis v3.13 fehlte dieses Geld,
die Summe war kleiner als ihre Teile. Die Prognose des Subzählers selbst bleibt
`valid: false`, `/api/summary` nennt für ihn kein `forecast_12m`: Die Tagesrate
kennt keine Jahreszeiten. <!-- /doc-claim -->

### Verträge: reduziertes Netzentgelt, Preismodell, Gutschriften *(v3.1.0, additiv)*

**§ 14a EnWG, Modul 1** — nur Strom: `grid_reduction: [{from, eur_per_year,
module: 1}]`, die jährliche Reduzierung des Netzentgelts für eine steuerbare
Verbrauchseinrichtung (Wärmepumpe, Wallbox). Sie wirkt tagesgenau als Abzug
von den festen Kosten:

```text
feste Kosten je Monat = Grundpreis − Reduzierung / 12      Beispiel: 120 €/a → 10 € je Monat
```

Monatszeilen (`…/consumption`) tragen dann additiv `grid_reduction_eur`;
`base_price_eur` ist der Grundpreis abzüglich der Reduzierung. In Rückblick,
Wechselentscheidung und dynamischem Tarif steht sie *(v3.15.1)* auf beiden Seiten
— sie gilt für jeden Lieferanten gleich, ein Eintrag am Angebot zählt nicht (bis
v3.15.0 in der Wechselentscheidung auf keiner, sonst nur beim Vertrag). Modul 2 (eigener Zähler) rechnet ohne Feld: ein Zähler mit eigenem
Vertrag ([Strom](../verstehen/02-strom.md#steuerbare-verbraucher-v310)).

**§ 14a EnWG, Modul 2** *(v3.15.0, additiv)* — nur Strom: `grid_module2: true`
kennzeichnet den Vertrag eines eigenen Zählpunkts mit dem reduzierten
Netz-Arbeitspreis (40 %, Festlegung BK8-22/010-A, Tenor 2). Die Kennung ändert
keine Kostenrechnung (der Preis steht im Arbeitspreis des Vertrags); sie sagt
der Prüfung des Messentgelts, dass für den Zählpunkt eine Vereinbarung nach
§ 14a EnWG besteht (Obergrenze nach § 30 Abs. 1 Nr. 4 MsbG), und die KI liest
sie (`get_contracts`, `grid_module`). Gespeichert wird nur `true`; `false`,
`"nein"` oder `null` entfernen das Feld, ein anderer Text → `400`
`errors.common.boolExpected`. Modul 2 ist eine Alternative zu Modul 1: mit einem
Eintrag in `grid_reduction` am selben Vertrag → `400`
`errors.contract.module2WithModule1`. Bei anderen Arten als Strom wird das Feld
nicht gespeichert.

**Preismodell** — `price_model` an jedem Vertrag außer Wasser:

| Wert | Bedeutung |
|---|---|
| fehlt, `fixed` | Preise mit Stichtag wie bisher; `fixed` wird nicht gespeichert |
| `monthly` | ein echter Vertrag mit Preisen je Monat (etwa ein dynamischer Tarif, wie er abgerechnet wurde); gesetzt vom Monatspreis-Import |
| `dynamic` | **nur ein Schattenvertrag Strom** für den Dynamik-Check, mit `dynamic: {markup_ct_per_kwh, base_eur_month, vat_pct, weighting}`, *(v3.15.0, additiv)* `metering_eur_year` (Mehrkosten Messsystem je Jahr, 0 bis 1 000, nur wenn angegeben) — sonst `400` `errors.contract.dynamicShadowOnly` |

Ein unbekannter Wert → `400` `errors.contract.priceModelInvalid`. In `dynamic`
gelten Aufschlag 0–100 ct/kWh, Grundpreis 0–1000 € je Monat, Umsatzsteuer
0–30 % (Standard 19); `weighting` ist immer `flat`. *(v3.15.0)* Dieselbe Regel
gilt beim Einspielen einer Sicherung: Werte außerhalb weist der Import ab
(`number:dynamic.<feld>`, `object:dynamic`, `value:price_model` in
`detail.problems`); bis v3.14 ging dort auch ein Aufschlag unter 0 durch. Wie daraus Monatspreise
werden: [Börsenstrompreise und Dynamik-Check](#börsenstrompreise-und-dynamik-check-v310).

**Monatspreise aus einer Datei** — `POST
/api/utility/{u}/contracts/{id}/prices/import-csv[?dry_run=1]`, Körper
`text/plain`, je Zeile `monat;ct_kwh[;grundpreis]` (Monat als `MM.JJJJ`,
`MM/JJJJ` oder `JJJJ-MM`; Kopfzeile erlaubt). Jede Zeile wird ein Arbeitspreis
(und Grundpreis in € je Monat) ab dem Monatsersten; Einträge mit demselben
Stichtag werden ersetzt, das Preismodell wird `monthly`. Antwort `{months,
from, to, base_prices, errors[{line, text}]}`, im Trockenlauf dazu
`would_import`. Keine lesbare Zeile → `400` `errors.contract.priceImportEmpty`;
Wasser und Einspeisung → `errors.contract.priceImportUnsupported`.

```text
monat;ct_kwh;grundpreis
01.2026;31,42;9,90
02.2026;29,87;9,90
```

**Gutschriften des Direktvermarkters** — nur Einspeisung:
`revenue_statements: [{from, to, amount_eur, kwh?, attachment_id?}]`, `to`
einschließlich. Eine Gutschrift ersetzt für ihren Zeitraum die Rechnung kWh ×
Vergütung, tagesgenau auf die Monate verteilt. Ein Monat trägt dann
`revenue_source: "statement"` (ganz abgedeckt) oder `"mixed"`. Beispiel: Eine
Gutschrift für Juni 2026 über 23,40 € steht genau so im Juni.

### Verträge: zeitvariables Netzentgelt (Modul 3) *(v3.3.0, additiv)*

**§ 14a EnWG, Modul 3** — nur Strom: `grid_tou` beschreibt das zeitvariable
Netzentgelt aus dem Preisblatt des Netzbetreibers, einen Standardtarif und
Zeitfenster mit einem anderen Preis je kWh. Beispiel mit erfundenen Preisen,
so wie am Wärmepumpenvertrag des Beispielhaushalts „Eigenheim mit Wärmepumpe
und PV“ (`eigenheim-modern`):

```json
"grid_tou": {
  "standard_ct": 8.1,
  "windows": [
    { "quarters": [1, 2, 3, 4], "from": "00:00", "to": "06:00", "ct": 2.4 },
    { "quarters": [1, 4],       "from": "17:00", "to": "20:00", "ct": 11.9 }
  ]
}
```

| Feld | Bedeutung |
|---|---|
| `standard_ct` | Netzentgelt je kWh außerhalb der Fenster, ct/kWh (0–100); Pflicht, sobald es Fenster gibt |
| `windows[].quarters` | Quartale, in denen das Fenster gilt: 1 = Januar–März … 4 = Oktober–Dezember; gespeichert sortiert und ohne doppelte |
| `windows[].from`, `windows[].to` | Ortszeit `HH:MM`, `to` auch `24:00`; `from` liegt vor `to` — ein Fenster über Mitternacht sind zwei (`22:00`–`24:00` und `00:00`–`06:00`) |
| `windows[].ct` | Netzentgelt je kWh im Fenster (0–100); unter `standard_ct` Niedrigtarif, darüber Hochtarif |
| `net` | *(v3.7.0, additiv)* `true`: die Beträge stehen **ohne Umsatzsteuer** am Vertrag; die Flexibilität rechnet sie mit dem Satz der App auf brutto (der des dynamischen Angebots, sonst 19 %, wie die Börsen-Hebel; `module3[].prices_net`, `vat_pct`). Fehlt oder `false`: wie eingetragen (brutto, wie auf der Rechnung) — gespeichert wird das Feld nur mit `true` |

Höchstens 24 Fenster. Zahlen dürfen auch als Text mit Dezimalkomma kommen
(`"2,4"`). Überschneiden sich zwei Fenster, gilt das erste der Liste. Ungültig
→ `400` `errors.contract.gridTouInvalid`; die Meldung nennt die Stelle
(`standard_ct`, `windows[1]`, `windows[1].ct` oder `windows`). `null`, `{}`
oder ein Objekt ohne Standardtarif und ohne Fenster entfernt das Feld; ein
Fenster, das kein Objekt ist, fällt weg. Bei anderen Arten als Strom wird
`grid_tou` nicht gespeichert.

Saldo, Prognose und Tarifvergleich rechnen weiter mit den Preisen des
Vertrags. Ausgewertet wird `grid_tou` nur in der
[Flexibilität](#flexibilität-bewerten-v330): je Monat mit dem echten Vertrag
des Zählers (kein Schattenvertrag), der am Monatsersten gilt. Modul 3 gibt es
nur zusätzlich zu Modul 1 (`grid_reduction`) und mit intelligentem
Messsystem — Festlegung BK8-22/010-A der Bundesnetzagentur; Stand und Quellen:
[Anwendungsfälle](../anleitungen/anwendungsfaelle.md), Abschnitt G.

### `GET /api/para14a` — Modul 1 oder 2 *(v3.15.0)*

„§ 14a: Modul 1 oder 2?“ unter Wechsel prüfen: Lohnt sich für eine Wärmepumpe
oder Wallbox ein eigener Zählpunkt mit Modul 2 statt der Pauschale nach
Modul 1? Liest nur, speichert nichts (`Para14aService`, Rechnung im Länderkern:
`De\DeRules::gridModules`, nur in Deutschland). Ohne Parameter: Vorbelegung aus
den eigenen Daten und die Rechnung damit; jeder Parameter überschreibt seinen
Wert. Dieselbe Funktion (`Para14aService::evaluate`, die Rechnung allein über
`CountryRules::charges()->gridModules`) steht anderen Teilen der App offen.

| Parameter | Bedeutung |
|---|---|
| `device_id` | Gerät: Stromzähler mit Rolle `heat_pump` oder `ev_charger` in Betrieb, eine Gruppe aus Zählwerken derselben Rolle (HT/NT) ist ein Gerät (ihre ID); Standard das erste |
| `year` | Jahr der Rechnung: das laufende oder das nächste; Standard das nächste, sobald seine Umlagen im Länderkern stehen |
| `kwh` | Netzbezug des Geräts im Jahr (E) |
| `ap_ct`, `ap_net` | Netz-Arbeitspreis Niederspannung in ct/kWh; `ap_net=1`: ohne Umsatzsteuer eingetragen |
| `module1_eur`, `module1_net` | Betrag von Modul 1 in € im Jahr (Preisblatt, Rechnung); ohne Arbeitspreis wird dieser daraus zurückgerechnet |
| `own_point` | `1`: Das Gerät hat schon einen eigenen Zählpunkt; `0`: Für Modul 2 käme einer dazu |
| `module3_eur` | Ersparnis aus Modul 3 im Jahr (zählt bei Modul 1) |
| `supplier_base_eur_month`, `metering_eur`, `install_eur` | nur ohne eigenen Zählpunkt: Grundpreis des zweiten Vertrags je Monat, Messentgelt des zweiten Zählpunkts je Jahr, Umbau einmalig |
| `new_point` | *(v3.15.0, additiv)* nur ohne eigenen Zählpunkt mit PV: Aufbau des neuen Zählpunkts, `cascade` (Vorgabe, die Sonne bleibt nutzbar) oder `parallel` (neben dem Haushaltszähler, ohne Sonnenstrom) |
| `solar_kwh`, `household_ct`, `feed_in_ct` | *(v3.15.0, additiv)* nur `parallel`: Sonnenstrom, der bisher das Gerät deckte (kWh im Jahr), Arbeitspreis des Haushalts und Einspeisevergütung (ct/kWh, wie am Vertrag); daraus der verlorene Eigenverbrauch |

Zahlen ab 0, auch mit Dezimalkomma; Grenzen `Para14aService::LIMITS`; nur
`module3_eur` darf *(v3.15.1)* unter 0 liegen. Ein
ungültiger Wert, ein Jahr außerhalb, ein unbekanntes Gerät, ein anderer Aufbau
→ `400` `errors.para14a.valueInvalid`.

**Vorbelegung** (`prefill`, Herkunft je Wert in `input_source`: `prefill`,
`input` oder `null`):

| Wert | woher |
|---|---|
| `own_point` | Das Gerät (Zählwerk oder Gruppe) hat einen eigenen echten Vertrag, auch einen, der ohne Kündigung weiterläuft |
| `module1_eur` | `grid_reduction` am 01.01. des Jahres (frühestens heute): am Vertrag des Geräts, sonst des Elternzählers, sonst des ersten Stromvertrags mit Rabatt (`from`, `contract_id`) |
| `kwh` | Menge des letzten vollen Kalenderjahrs ohne offene Tage (`year`). *(v3.15.0, additiv)* In der Kaskade der Zähler minus die Zähler dahinter (`basis: cascade`, sonst `reason: cascade`); hinter dem Haushaltszähler mit PV aus den Viertelstunden von Gerät und Haushaltszähler (ab 90 % des Jahres): je Viertelstunde min(Gerät, Bezug am Haushaltszähler), die Sonne deckt zuerst den Haushalt (BK8-22/010-A Rn. 117, wie die Kaskade Z1 − Z2 abrechnet); der Anteil gilt für die Jahresmenge aus den Ablesungen (`basis: intervals`, `consumption_kwh`, `grid_kwh`, `solar_kwh`, `coverage`; Wert: `grid_kwh`, ohne eigenen Zählpunkt und `parallel` der ganze Verbrauch); ohne Viertelstunden `reason: pv_behind`, sonst `no_full_year`. *(v3.15.0, W4)* Geschätzte Wärmepumpe: `basis: estimate` mit `low`, `high`; mit PV der Netzbezug `basis: estimate_grid` (`consumption_kwh`, `grid_kwh`, `solar_kwh`, Spanne aus den Monaten), `parallel` der ganze Strom |
| `module3_eur` | Ersparnis aus [Modul 3](#flexibilität-bewerten-v330) im letzten vollen Jahr am Zählpunkt, an dem für das Gerät Modul 1 gilt (eigener Zählpunkt bzw. Elternzähler), nur mit echtem Vertrag mit `grid_tou`. *(v3.15.1)* Unter 0, wenn Modul 3 mehr kostet, als es spart (bis v3.15.0 dann 0); bei HT und NT mit Gruppenvertrag die Summe beider Zählwerke, nur mit Viertelstunden an beiden |
| `supplier_base_eur_month` | ohne eigenen Zählpunkt: Grundpreis des Vertrags am Elternzähler bzw. Haushalt |
| `metering_eur` | ohne eigenen Zählpunkt: Obergrenze am neuen Zählpunkt mit § 14a (§ 30 Abs. 1 Nr. 4 MsbG, `rule`) |
| `solar_kwh` | *(v3.15.0, additiv)* Sonnenstrom des Geräts aus den Viertelstunden (`year`) |
| `household_ct`, `feed_in_ct` | *(v3.15.0, additiv)* ohne eigenen Zählpunkt mit PV: Arbeitspreis des Vertrags am Elternzähler bzw. Haushalt, Vergütung des ersten Einspeisezählers mit Vertrag (`contract_id`) |

**Antwort** `{supported, reason, today, year, years, devices[], device_id,
inputs, input_source, prefill, pv, result, sources[]}`, *(v3.15.0, additiv)* dazu
`module3_assumed`, `result_assumed`, `dynamic`, in `inputs` auch `pv` und
`new_point`; ohne Gerät oder
außerhalb Deutschlands nur `{supported: false, reason: "no_device"|"country",
devices: []}` (die Karte bleibt aus). `devices[]`: `{id, name, role, is_group,
meter_ids, own_point, contract_id, module, parent_meter_id, cascade}` (`module`:
1, 2 oder `null`, wie `grid_module` in `get_contracts`; *(v3.15.1)* am Tag: Modul 1
ab seinem Eintrag in `grid_reduction` und bis zu einem mit 0 €). *(v3.15.0, W4)* Eine Wärmepumpe
**ohne eigenen Zähler** ist ein geschätztes Gerät `estimate:<Hausanschluss>` mit
`estimated: true` und `estimate` (`value`, `low`, `high`, mit PV `grid`): nur, wenn in
der Einrichtung eine Wärmepumpe gewählt ist **und** das Haus mit eigenem Strom heizt
(„Heizwärme kommt aus: Strom“, kein Wärmezähler mit der Rolle Verbrauch), und nur mit
einem gemessenen Sommermonat im letzten vollen Jahr. Geschätzt wie die Werkstatt
den Heizanteil am Hausanschluss: Mehrverbrauch gegenüber dem Sommer (Licht im Winter
zählt mit, Warmwasser fehlt), untere Grenze mit der Grundlast × 1,5 im Winter.
`sources[]`: zitierbare Quellen `{key,
norm, url, checked_on}` mit `valid_from` (Module) bzw. `year`, `assumed`
(Umlagen).

`result` (alle Beträge brutto, € im Jahr; `null` ohne Netzbezug):

| Feld | Bedeutung |
|---|---|
| `status` | `ok`; `need_price` ohne Arbeitspreis und Betrag |
| `ap_ct`, `ap_source` | Netz-Arbeitspreis brutto, aus der Eingabe (`input`) oder aus dem Betrag zurückgerechnet (`module1`): (Betrag − 80) ÷ 750 |
| `module1_eur`, `module1_source`, `module1_formula_eur` | Modul 1: Betrag (`input`) oder 80 € + 3.750 kWh × AP × 0,2 (`formula`); `module1_formula_eur` immer aus der Formel |
| `module3_eur`, `module1_total_eur` | Ersparnis Modul 3 (unter 0: Verlust) und Modul 1 gesamt |
| `without_module3` | *(v3.15.1, additiv)* nur bei einem Verlust aus Modul 3, sonst fehlt es: `{module1_total_eur, advantage_eur, break_even_kwh}` derselben Rechnung ohne Modul 3 |
| `module2_saving_ct`, `levy_ct`, `levy_applies`, `levy_year`, `levy_assumed` | je kWh weniger Netzentgelt mit Modul 2 (60 % von AP) und Umlagen (KWKG-Umlage und Offshore-Netzumlage brutto, nur Wärmepumpe mit neuem eigenem Zählpunkt) |
| `extra_cost_eur` | Grundpreis × 12 + Messentgelt (nur neuer Zählpunkt) |
| `module2_grid_saving_eur`, `levy_saving_eur`, `module2_total_eur` | Modul 2 gesamt = (Netzentgelt + Umlagen) × E − Zusatzkosten |
| `advantage_eur` | Modul 2 gesamt − Modul 1 gesamt; über 0: Modul 2 spart mehr |
| `break_even_kwh` | Modul 2 lohnt ab diesem Netzbezug (aufgerundet, nie unter 0) |
| `install_eur`, `payback_years` | Umbau und Jahre, bis er bezahlt ist (nur mit Vorteil) |
| `flags` | `without_grid_base_price`, `module1_floor_possible`, `module1_mismatch`, `module1_too_low`, `levy_assumed`; *(v3.15.0, additiv)* `self_use_unknown` (daneben ohne Sonnenstrom: der Verlust fehlt), `self_use_price_missing` (ohne Arbeitspreis des Haushalts: kein Betrag) |
| `year`, `device`, `own_point`, `vat_pct`, `valid_from`, `flat_eur`, `ref_kwh`, `stability`, `module2_share` | Eingangswerte und Werte der Festlegung |
| `new_point`, `solar_kwh`, `household_ct`, `feed_in_ct`, `self_use_loss_eur` | *(v3.15.0, additiv)* Aufbau des neuen Zählpunkts mit PV (`null` mit eigenem Zählpunkt oder ohne PV) und daneben der verlorene Eigenverbrauch L = Sonnenstrom × (Arbeitspreis − Vergütung); Modul 2 gesamt = (Netzentgelt + Umlagen) × E − Zusatzkosten − L, „lohnt ab“ mit L |

*(v3.15.0, additiv)* Neben der Rechnung, nur lesend:

| Feld | Bedeutung |
|---|---|
| `module3_assumed` | Modul 3 per Schattenvertrag: `{value, year, contract_id, label}` des Schattens mit `grid_tou` und spätestem Beginn am Zählpunkt, an dem für das Gerät Modul 1 gilt; seine Fenster über das ganze letzte volle Jahr. Ohne Viertelstunden dort `value: null, reason: no_intervals`; ohne solchen Schatten `null` |
| `result_assumed` | dieselbe Rechnung wie `result`, mit dem angenommenen Modul 3 statt des echten (nie addiert); `null` ohne Betrag |
| `dynamic` | dynamischer Tarif nur für das Gerät (BK8-22/010-A Rn. 118): `basis: offer` mit eigenem Vertrag, dynamischem Angebot am Zählpunkt und Viertelstunden (`label`, `months`, `delta_eur`, `delta_eur_low`, `delta_eur_high` wie `GET /api/utility/strom/meters/{id}/dynamic-tariff-check`); `basis: profile` mit Viertelstunden (`year`, `priced_kwh`, `own_ct`, `market_ct`, `profile_factor`, `advantage_eur`, `coverage`: Börsenanteil des Netzbezugs wie die Flexibilität); sonst `basis: null` |

Beispiel (erfunden): Wärmepumpe, 2027, Arbeitspreis 8,00 ct netto = 9,52 ct
brutto, 4.500 kWh, neuer Zählpunkt mit 8 € Grundpreis und 30 € Messentgelt:
Modul 1 151,40 €, Modul 2 257,04 + 85,36 − 126,00 = 216,40 €, Vorteil 65,00 €,
lohnt ab 3.646 kWh. Mit schon vorhandenem Zählpunkt: 257,04 − 151,40 = 105,64 €.
Rechenweg und Quellen: [Strom](../verstehen/02-strom.md#modul-1-oder-2-v3150).

### Verträge: `phase`, `values_on` *(v3.4.0, additiv)*

Jeder Vertrag in `GET /api/utility/{u}/contracts` (auch mit `?meter_id=`) und
`GET …/contracts/{id}` trägt zwei Felder, die nur in der Antwort stehen —
gespeichert werden sie nicht, und ein `PATCH` mit ihnen ändert nichts:

| Feld | Bedeutung |
|---|---|
| `phase` | `future` (beginnt nach heute), `current` (gilt heute), `renewed` (beendet, läuft ohne Kündigung weiter), `past` (beendet oder von einem später begonnenen Vertrag abgelöst), `shadow` (Angebot zum Vergleich, rechnet nirgends mit) |
| `values_on` | `{date, working_price_ct, base_price_eur, advance_eur}`: Arbeitspreis (ct je Verbrauchseinheit, bei Wasser Trinkwasser je m³), Grundpreis (€/Monat, bei Wasser Trinkwasser) und Abschlag nach dem effektiven Plan (mit Sonderzahlungen, die ihn ändern) am Tag `date` — heute, bei einem beendeten Vertrag sein letzter Tag, bei einem künftigen sein erster; fehlt ein Wert, `null` |

Die Phase folgt `ContractService::resolveForDate()` je Ziel (Zähler bzw.
Zählergruppe; Angebote zählen dabei nicht): Wer heute rechnet, ist `current`
oder `renewed`; bei überlappenden Verträgen gewinnt der spätere Beginn, der
ältere ist `past`. `GET …/meters/{id}/contract-status` und
`…/meter-groups/{id}/contract-status` tragen je Vertrag dieselbe `phase`
(dort ohne `shadow`, Angebote stehen nicht im Saldo). Die Oberfläche liest den
Status beider Vertragslisten nur noch daraus und ordnet nach Phase:
Zukünftig, Aktuell (mit verlängert), Beendet, Angebote. Bis v3.3 leitete jede
Liste ihn selbst ab — derselbe Vertrag hieß „VERGANGEN“ und „VERLÄNGERT“.

**Abdeckung und Widersprüche *(v3.11.0, additiv, GitHub #54)*.** Dazu trägt jeder
Vertrag `coverage` (je Ziel, ohne Angebote; beim Angebot `null`) und die Liste
`GET …/contracts` je Vertrag `conflicts`. `coverage` kommt aus
`ContractService::coverage()`, derselben Quelle für Phase, Vertragsstatus
(`superseded_on`, Verlängerung) und Abrechnungsjahr (`periods[].assumed`); sie
folgt Tag für Tag `resolveForDate()` (ein Test vergleicht jeden Tag):

| Feld | Bedeutung |
|---|---|
| `coverage.from`, `coverage.to` | erster und letzter Tag, an dem der Vertrag rechnet (`to` `null` = offen; `from` `null` = rechnet nie, etwa zwei Verträge mit demselben Beginn) |
| `coverage.assumed`, `coverage.assumed_from` | rechnet über sein wirksames Ende hinaus weiter (beendet, ohne Kündigung fortgeschrieben), ab diesem Tag |
| `coverage.superseded_on` | letzter Tag vor dem Beginn eines später begonnenen Vertrags desselben Ziels („Abgelöst: gilt bis …“), sonst `null` |
| `coverage.renewed_until` | letzter Tag der Fortschreibung (der Tag vor dem nächsten Vertrag), `null` = offen oder keine |
| `coverage.claimed_by` | `{contract_id, until}`: Die Fortschreibung liegt in der eingetragenen Laufzeit eines anderen Vertrags desselben Ziels — im Abrechnungsjahr „angenommen“; sonst `null` |
| `conflicts[]` | Widersprüche, an denen der Vertrag beteiligt ist: `kind` (`overlap`, `nested`, `foreign_tariff`), `contract_id` (der Vertrag, nach dem die App rechnet, bzw. der fremde Tarif), `other_id` (der andere, `null` bei `foreign_tariff`), `meter_id`/`meter_group_id`, bei `overlap`/`nested` `from`, `until`, `days`, `other_end`, `fix_end` (Ende, mit dem der Eintrag des anderen zur Rechnung passt), bei `foreign_tariff` `signals` (`copy`, `document`, `price`), `other_utility`, `factor`, `price_ct`; dazu `recommendation_id`, `dismissed`, `title`, `detail` (Sprache der Anfrage) |

Regeln (`ContractService::conflicts()`, je Ziel, ohne Angebote): **`overlap`** —
ein späterer Vertrag beginnt vor dem eingetragenen Ende eines früheren, läuft
mindestens bis dahin, und die Überschneidung ist länger als
`OVERLAP_TOLERANCE_DAYS` (31); **`nested`** — der spätere endet mehr als 31 Tage
vor dem früheren; je früherem Vertrag zählt nur der erste spätere Beginn, ein
offenes Ende widerspricht nichts. **`foreign_tariff`** — `document`: der Beleg des
Vertrags ist im Posteingang einer anderen Art zugeordnet (Korrektur des Nutzers
geht vor); `copy`: Versorger, Tarifname und Arbeitspreis am Beginn wie ein Vertrag
einer anderen Art; `price`: Arbeitspreis außerhalb `PRICE_BAND` (0,4 bis 2,5) um
den Median von mindestens zwei anderen Verträgen des Ziels. `copy` und `price`
zählen nur zusammen mit `overlap`/`nested` oder miteinander. Gerechnet wird
unverändert (der spätere Beginn gewinnt); die Empfehlung `r_contract_conflict`
(Kategorie `vertrag`, `evidence.rule` = `r_contract_conflict`, `evidence.kind`)
und die Agenda-Art `contract_conflict` tragen den Befund, dazu `advance_vs_cost`
aus dem Abrechnungsjahr (je Zähler bzw. Gruppe die jüngste abgeschlossene Periode,
wenn sie in den letzten 24 Monaten endet; die Agenda fragt bei jeder Anfrage).

### Börsenstrompreise und Dynamik-Check *(v3.1.0)*

Was hätte ein dynamischer Stromtarif gekostet? Dafür hält die App die
Großhandelspreise (Day-Ahead, Gebotszone Deutschland/Luxemburg) als
**Monatsmittel** im Topf `market_prices.json` (in der Sicherung):

```json
{ "source": "smard", "area": "DE-LU", "unit": "ct/kWh",
  "months": { "2025-01": { "avg_ct": 11.414 }, "2025-02": { "avg_ct": 12.82 } },
  "imported_at": "2026-02-03T19:12:00+01:00",
  "attribution": "Bundesnetzagentur | SMARD.de (CC BY 4.0)" }
```

| Route | Zweck |
|---|---|
| `GET /api/market-prices` | der Topf samt `attribution` |
| `POST /api/market-prices/import-csv[?dry_run=1]` | Datei als Körper: ein SMARD-Download mit Stunden- oder Viertelstundenwerten (Kopf mit „Datum von“ und der Spalte „Deutschland/Luxemburg [€/MWh]“, Dezimalkomma, „-“ für fehlend) oder einfach `JJJJ-MM;€/MWh`. Mittelt je Monat und ersetzt diese Monate. Antwort `{months, from, to, rows, skipped}`, im Trockenlauf dazu `would_import` und `preview` |
| `POST /api/market-prices/sync-smard` | holt die Monatswerte der letzten Jahre von SMARD (Bundesnetzagentur). **Nur auf Knopfdruck**, nie im Hintergrund. Antwort `{months, from, to}`; *(v3.15.0)* bei Ausfall oder Lücken im selben Aufruf von Energy-Charts (unten) |

Fehler: keine Werte in der Datei → `400` `errors.marketPrices.noRows`; SMARD
nicht erreichbar oder leer → `502` `errors.marketPrices.syncFailed`.
Namensnennung: „Bundesnetzagentur | SMARD.de (CC BY 4.0)“.

**Ausweichquelle Energy-Charts** *(v3.15.0)*. Antwortet SMARD nicht (Fehler,
`429`, Pause nach `429`) oder fehlen danach Monate der letzten 24 vollen Monate,
fragt derselbe Aufruf `api.energy-charts.info/price` (Fraunhofer ISE, nur
Gebotszone DE-LU) in **einer** Anfrage nach den fehlenden Monaten; in der Anfrage
stehen nur Zone, Beginn und Ende. Energy-Charts veröffentlicht dieselben Daten
von SMARD (CC BY 4.0, Nennung von Energy-Charts.info verlangt): Schutz gegen
einen Ausfall, keine zweite Messung. Genommen werden nur Antworten mit „CC BY
4.0“ im Lizenzfeld und in €/MWh; ein Monat braucht Preise für mindestens 90 %
seiner Viertelstunden. Die Ausweichquelle **füllt nur Lücken**: Ein Monat aus
ihr trägt `"source": "energy_charts"` (`{ "avg_ct": 8.0, "source":
"energy_charts" }`); ersetzt SMARD oder eine Datei ihn später, fällt die Angabe
mit dem alten Wert weg. Additiv, nur wenn gesetzt:

| Feld | Bedeutung |
|---|---|
| `GET …/market-prices`: `energy_charts_months`, `energy_charts_days` | Monate bzw. Zahl der Tage mit Viertelstundenpreisen aus Energy-Charts; dann nennt `attribution` beide Quellen |
| `sync-smard`: `energy_charts_months` | Zahl der Monate aus Energy-Charts |
| `sync-smard`: `unchanged: true` | SMARD antwortet nicht, aber es fehlt kein Monat: kein Fehler, nichts geschrieben (`months: 0`) |
| `retry_at` im Topf | je Quelle (`smard`, `energy_charts`), ab wann nach `429` wieder gefragt wird (`Retry-After`, höchstens 24 Stunden); bis dahin fragt die App diese Quelle nicht |

Weitere Fehler beider Abrufe *(v3.15.0)*: `429` `errors.marketPrices.rateLimited`
mit `detail.retry_at`, `detail.source` und `detail.time`, wenn die Quelle um eine
Pause bittet und ohne sie nichts zu holen ist (die Oberfläche wartet eine Pause bis
2,5 Minuten ab und fragt dann einmal neu); `403` `errors.marketPrices.off` (wie `errors.weather.off`), wenn
`ET_MARKET_PRICES=off` jeden Abruf sperrt ([Docker](../betrieb/docker.md)).

**Dynamik-Check.** Ein Schattenvertrag Strom mit `price_model: "dynamic"` wird
für Rückblick (`tariff-comparison`) und Wechsel (`tariff-switch`) in
Monatspreise übersetzt:

```text
Arbeitspreis (Monat) = Spotmittel × (1 + USt) + Aufschlag      Grundpreis = base_eur_month
Beispiel: 3.000 kWh, Spot 10 ct, USt 19 %, Aufschlag 15 ct, Grundpreis 10 €
          → 3.000 × 26,9 ct + 12 × 10 € = 807 € + 120 € = 927 € im Jahr
```

Ein Monat ohne Marktwert nimmt denselben Monat eines Vorjahres als Annahme: ein
vergangener bis drei Jahre zurück, ein künftiger *(v3.15.0)* aus dem jüngsten Jahr
mit Preis. Die Zeile des Kandidaten trägt `price_model: "dynamic"` und
`dynamic_assumed_months` (Zahl der angenommenen Monate im Vergleich; bis v3.14 in
„Wechsel prüfen“ alle angenommenen Monate von heute ± 36 Monaten). Fehlen die Marktdaten ganz, entfällt der Kandidat, und die Antwort
trägt `dynamic_missing_market: true`.

Ohne Viertelstunden rechnet der Check **ohne Lastprofil** mit dem
Monatsmittel, als verteile sich der Verbrauch gleichmäßig über den Tag.
Abendverbrauch ist meist teurer; ein echter dynamischer Tarif wird je
Viertelstunde über ein intelligentes Messsystem abgerechnet (§ 41a EnWG).
Hintergrund:
[Strom → Dynamische Tarife](../verstehen/02-strom.md#dynamische-tarife-v310).

**Mit eigenem Lastgang *(v3.3.0)*.** Liegen für den Zähler Verbrauch und
Börsenpreis je Viertelstunde vor ([Flexibilität](#flexibilität-bewerten-v330)),
nimmt der Rückblick (`tariff-comparison`) in jedem Monat, in dem mindestens
90 % der Viertelstunden beides haben, den nach Verbrauch gewichteten
Börsenpreis statt des Monatsmittels. Verbrauch heißt *(v3.15.1)*: was der Vertrag
des Ziels rechnet, also ohne Subzähler mit eigenem Vertrag und bei einer Gruppe die
Summe ihrer Zählwerke:

```text
Spot (Monat)  = Σ (kWh × ct/kWh) ÷ Σ kWh      über die Viertelstunden mit Verbrauch und Preis
Arbeitspreis  = Spot × (1 + USt) + Aufschlag
```

Die Zeile des Kandidaten trägt dazu `dynamic_profile_months` — die Zahl dieser
Monate, sonst 0. Die Wechselentscheidung (`tariff-switch`) blickt nach vorn
und bleibt beim Monatsmittel.

### Flexibilität bewerten *(v3.3.0)*

Hat das Verschieben etwas gebracht? Gesteuert wird außerhalb — von evcc, Home
Assistant oder dem Speicher selbst; der Energietracker rechnet mit Verbrauch
und Börsenpreis **je Viertelstunde** nach. Gerechnet wird nur über
Viertelstunden, für die beides vorliegt, und nur der Börsenanteil — ohne
Steuern, Umlagen und Netzentgelt (die Hebel in `insights` rechnen seit v3.6.0
mit Umsatzsteuer, s. u.). Schritt für Schritt:
[Flexibilität bewerten](../anleitungen/flexibilitaet.md); Ablage der Reihen:
[Datenmodell](datenmodell.md#viertelstundenreihen-intervalsjson-v330).

| Route | Zweck | Klasse |
|---|---|---|
| `GET /api/flexibility?year=` | Auswertung eines Kalenderjahres; *(v3.6.0)* `&summary=1` nur die Zahl der Ergebniskarte | B |
| `GET /api/intervals` | Index der Viertelstundenreihen | C |
| `DELETE /api/intervals/{id}` | eine Reihe löschen | C |
| `POST /api/market-prices/sync-smard-intervals?year=` | Börsenpreise je Viertelstunde von SMARD holen | C |

`year` ist ein Kalenderjahr von 2018 bis 2100, ohne Angabe das Vorjahr. Das
Jahr läuft in der Zeitzone der Installation (`timezone`) vom 1. Januar 0:00
bis zum 1. Januar 0:00.

**Woher die Viertelstunden kommen.**

| Quelle | Weg | `source` |
|---|---|---|
| Datei aus einem Portal (Netzbetreiber, Messstellenbetreiber, Wechselrichter) | `POST …/import-series` mit Werten im Takt von 15, 30 oder 60 Minuten — [Zeitreihe importieren](#zeitreihe-importieren-v310) | `import` |
| Home Assistant, Node-RED, Skripte | `POST /api/ingest` mit `timestamp` — [Zeitstempel und Viertelstunden](#zeitstempel-und-viertelstunden-v330) | `ingest` |
| Börsenpreise Day-Ahead DE-LU | `POST /api/market-prices/sync-smard-intervals` — s. u. | `smard` |

Ein neuer Wert ersetzt den alten in derselben Viertelstunde. Verbrauch gibt es
für jeden Zähler einer Art mit Zählerständen; ausgewertet werden Strom und die
Speicherzähler der PV-Erzeugung.

**Auswertung — `GET /api/flexibility`.** Beispiel: der Beispielhaushalt
`eigenheim-modern` im Jahr 2025 (Verbrauch erfunden, Börsenpreise von SMARD),
Listen gekürzt:

```json
{ "year": 2025,
  "prices": { "available": true, "coverage": 1, "area": "DE-LU" },
  "meters": [
    { "meter_id": "m_strom_waermepumpe", "name": "Wärmepumpe", "role": "heat_pump",
      "controllable": true, "coverage": 1,
      "months": [ { "month": 1, "kwh": 773.22, "coverage": 1, "priced_kwh": 773.22,
                    "cheap_kwh": 434.72, "negative_kwh": 12.28, "own_ct": 10.602,
                    "market_ct": 11.414, "profile_factor": 0.929, "advantage_eur": 6.28 }, "…" ],
      "total": { "priced_kwh": 3465.67, "cheap_kwh": 1942.37, "cheap_share": 0.5605,
                 "negative_kwh": 83.45, "own_ct": 9.732, "market_ct": 10.245,
                 "profile_factor": 0.95, "advantage_eur": 17.78 } },
    "…" ],
  "battery": {
    "months": [ { "charged_kwh": 103.05, "discharged_kwh": 94.8, "charge_ct": 10.373,
                  "discharge_ct": 12.119, "value_eur": 0.8, "month": 1 }, "…" ],
    "total": { "charged_kwh": 1694.7, "discharged_kwh": 1555.91, "charge_ct": 8.114,
               "discharge_ct": 11.612, "value_eur": 43.15 } },
  "module3": [
    { "meter_id": "m_strom_waermepumpe", "name": "Wärmepumpe",
      "months": [ { "month": 1, "low_kwh": 300.44, "high_kwh": 30.93,
                    "standard_kwh": 441.85, "saving_eur": 15.95 }, "…" ],
      "total": { "low_kwh": 1346.55, "high_kwh": 120.19, "standard_kwh": 1998.92,
                 "saving_eur": 72.19 } } ] }
```

| Feld | Bedeutung |
|---|---|
| `prices` | `available`: Preisreihe des Jahres vorhanden; `coverage`: Anteil der Viertelstunden des Jahres mit Preis (0–1); `area`: Gebotszone `DE-LU` |
| `meters[]` | je Stromzähler mit einer Verbrauchsreihe des Jahres: `meter_id`, `name`, `role`, `controllable` (Rolle `heat_pump` oder `ev_charger` — Verbrauch, der sich verschieben lässt), `coverage` (Anteil der Viertelstunden mit Verbrauch). Ohne Preise `months: []` und `total: null` |
| `months[]` | je Monat mit Verbrauch: `month` (1–12), `kwh` (Verbrauch des Monats), `priced_kwh` (davon in Viertelstunden mit Preis), `coverage` (Anteil der Viertelstunden des Monats mit Verbrauch und Preis), `cheap_kwh`, `negative_kwh`, `own_ct`, `market_ct`, `profile_factor`, `advantage_eur` — `own_ct`, `profile_factor` und `advantage_eur` sind `null` ohne Viertelstunde mit Verbrauch und Preis, `market_ct` ohne Preis im Monat |
| `total` | über die Monate mit eigenem Preis und Börsenmittel: dieselben Größen ohne `month`, `kwh` und `coverage`, dazu `cheap_share` (Anteil von `cheap_kwh` an `priced_kwh`); `null`, wenn keine Viertelstunde Verbrauch und Preis hat |
| `battery` | Speicher: je Monat und gesamt `charged_kwh`, `discharged_kwh`, `charge_ct` und `discharge_ct` (Börsenpreis, nach Menge gewichtet; `null` ohne Menge) und `value_eur`. Braucht je eine Verbrauchsreihe der PV-Erzeugung mit der Rolle `battery_charge` („Speicher (Ladung)“) und `battery_discharge` („Speicher (Entladung)“) und Preise, sonst `null` |
| `module3[]` | je Stromzähler mit Verbrauchsreihe, dessen echter Vertrag an mindestens einem Monatsersten des Jahres `grid_tou` trägt ([Modul 3](#verträge-zeitvariables-netzentgelt-modul-3-v330-additiv)): je Monat und gesamt `low_kwh`, `high_kwh`, `standard_kwh` (Verbrauch im Niedrig-, Hoch- und Standardtarif) und `saving_eur`. Braucht keine Börsenpreise |

```text
günstig         = Viertelstunde mit Preis unter dem einfachen Börsenmittel ihres Monats
own_ct          = Σ (kWh × ct/kWh) ÷ Σ kWh             eigener Börsenpreis, nach Verbrauch gewichtet
market_ct       = einfaches Börsenmittel des Monats; im Jahr nach den kWh je Monat gewichtet
profile_factor  = own_ct ÷ market_ct                   unter 1: mehr Verbrauch in günstigen Viertelstunden
advantage_eur   = (market_ct − own_ct) × kWh ÷ 100     positiv: gespart gegenüber gleichmäßigem Verbrauch
value_eur       = (Σ kWh entladen × ct/kWh − Σ kWh geladen × ct/kWh) ÷ 100
saving_eur      = Σ kWh × (standard_ct − ct/kWh des Fensters) ÷ 100

Beispiel Wärmepumpe 2025: (10,079 − 9,596) ct/kWh × 3.890,98 kWh ÷ 100 ≈ 18,8 €
                          Profilfaktor 9,596 ÷ 10,079 = 0,952
```

`profile_factor` ist `null`, wenn das Börsenmittel bei 0 liegt (Betrag bis
0,01 ct). Für Modul 3 zählen Quartal und Uhrzeit jeder Viertelstunde in
Ortszeit; Monate ohne Vertrag mit `grid_tou` fehlen in `months`.

**Was du tun kannst — `insights`** *(v3.6.0, additiv)*. Dieselbe Antwort trägt
Ampel, Hebel und Zeitfenster (`FlexibilityInsightService`); die Oberfläche
formatiert nur ([Flexibilität, § 4](../anleitungen/flexibilitaet.md#4-die-seite-karte-für-karte)):

| Feld | Bedeutung |
|---|---|
| `signal` | Preissignal der Ampel: `spot` (Börsenpreis je Viertelstunde), `tou` (ohne Börsenpreise: Zeitfenster für Modul 3 am Vertrag) oder `null` |
| `season_now` | `summer` (April–September) oder `winter` — die Jahreszeit der Handlungssätze, nach dem heutigen Datum |
| `pattern` | je `all`, `summer`, `winter`: `week[7][24]` (Montag zuerst; je Feld `ct`, `level` `cheap`/`mid`/`expensive`), `hours[24]` (`ct`, `level`, `sun` 0–1 als Anteil der stärksten Stunde, `sun_level` `strong`/`some`/`none`), `windows[]` (die drei günstigsten Fenster der Woche: `weekday` 1–7, `from`, `to`, `ct`, `below_ct`, `below_pct`, `sun`), `day_cheap`, `day_peak` (günstigste bzw. teuerste drei Stunden des typischen Tages), `days`, `mean_ct`, `min_ct`, `max_ct`, `cheap_ct`, `expensive_ct` (Drittelgrenzen; `null` bei Modul 3, dort gelten die Stufen des Netzentgelts); `null` ohne Preise und ohne Erzeugung |
| `levers[]` | je Gerät und Signal, größter zuerst: `kind` (`ev`, `heat_pump`, `battery`, `washer`, `dishwasher`), `meter_id`, `name`, `signal` (`spot`, `tou`, `solar`), `real` (`true` = mit dem Vertrag, wie er ist), `basis` (`measured` oder `assumed` = Beispielwert), `share`, `kwh`, `shift_kwh`, `eur` (€ im Jahr, ≥ 1; *v3.6.0* bei `spot` mit Umsatzsteuer `vat_pct`), `window` je `summer`/`winter` (`weekday` oder `null`, `from`, `to`, `ct`, `what` `cheap`/`peak`/`sun`/`low`; *v3.6.0* `plugged: true`, wenn das Fenster aus den Steckzeiten kommt — mit Steckzeiten und Sonnenstrom `null` in einer Jahreszeit, in der das Auto bei Sonne nie angesteckt ist), bei Beispielwerten `assumption`; *(v3.6.0)* `availability` (`ev`: `sessions` = Ladefenster aus den Ladevorgängen von evcc, `day` = Annahme „ganzer Ladetag“; sonst `null`), `sessions` (Zahl der Ladevorgänge im Jahr) und `session_share` (Anteil der Ladung in einem Ladefenster, 0–1), beide `null` ohne Ladevorgänge |
| `total_eur`, `total_real_eur` | Summe des größten Hebels je Gerät; davon nur Hebel mit `real` |
| `vat_pct` | *(v3.6.0)* Umsatzsteuer auf den Börsenpreis in Prozent: `dynamic.vat_pct` des dynamischen Angebots, ohne Angebot 19 |
| `ev_availability` | *(v3.6.0)* Ladefenster des Autos über alle Wallboxen: `basis` (`sessions` oder `day`; *v3.7.0* `window` = eigene Steckzeit aus den Einstellungen, ohne evcc), `sessions`, `share` (wie oben), *(v3.7.0)* `window` (`{from, until}` in Stunden oder `null`); `null` ohne Wallbox mit Viertelstunden. In `levers[]` heißt `availability` dann ebenfalls `window` |
| `summary` | *(v3.6.0)* die Zahl der Ergebniskarte, eine Regel für Seite, Bericht und Übersicht: `year`, `eur` (`total_real_eur`, wenn ≥ 1 — sonst `total_eur`), `real` (welches von beiden), `dynamic_eur` (`total_eur`, wenn `real` und um mehr als 1 € größer, sonst `null`), `vat_pct`, `measured` (gemessene Viertelstunden: Strom oder Erzeugung und Einspeisung — nur dann zeigt die Übersicht die Kachel), `action` (erster Satz mit Zeitfenster, bei `real` zuerst einer mit `real`; Felder wie `actions[]`); `null` ohne Hebel |
| `actions[]` | je Gerät ein Satz: der größte Hebel mit `real`, sonst der größte; *(v3.6.0)* hat der mit `real` in der laufenden Jahreszeit kein Zeitfenster, der größte, wenn er eins hat; `kind`, `meter_id`, `name`, `signal`, `real`, `basis`, `eur`, `season`, `window` (laufende Jahreszeit), `other` (die andere) |
| `solar` | mit Erzeugung und Einspeisung je Viertelstunde: `generation_kwh`, `feed_kwh`, `charged_kwh`, `self_kwh` (Erzeugung − Einspeisung), `direct_kwh`, `self_share`, `more_kwh`, `more_eur`, `self_share_after`, `more_share`, `working_ct`, `feed_ct`; sonst `null` |
| `achieved` | aus der Nachrechnung: `profile_eur` (Vorteil der steuerbaren Zähler), `battery_eur`, `module3_eur` — je `null` ohne Daten |
| `missing[]` | was fehlt: `prices`, `intervals`, `devices` (keine Wallbox oder Wärmepumpe mit Viertelstunden), `pv` (PV-Zähler ohne Viertelstunden), `tariff` (weder dynamisches Angebot noch Zeitfenster für Modul 3) |
| `assumptions` | die Annahmen: `heat_pump_share` (Beispiel 0,3), `ev_share` (1), `appliances` (`washer`, `dishwasher` mit `kwh_per_cycle`, `cycles_per_week`, `hours`), `window_hours` (3); *(v3.7.0, additiv)* `ev_window` und `own` (je `heat_pump_share`, `washer`, `dishwasher`, `ev_window`: `true` = eigener Wert aus den [Einstellungen](einstellungen.md#flexibilität-v370), sonst Beispielwert). Ein Gerät mit eigenem Wert hat in `levers[]` die Grundlage `basis: own`; 0 Gänge je Woche = kein Hebel |

```text
Hebel (spot, tou)  = Σ Tage (Kosten heute − Kosten, wenn der freie Teil des Tages (share) die günstigsten
                     Viertelstunden des Tages füllt, höchstens mit der größten gemessenen Leistung) ÷ 100
                     — bei spot × (1 + vat_pct ÷ 100)
Hebel (battery)    = Σ Tage (Entladen in den teuersten Viertelstunden ohne Laden, höchstens Netzbezug + Entladen
                     des Hauses − Wert heute) ÷ 100 × (1 + vat_pct ÷ 100)
Hebel (solar)      = verschobene kWh × (Arbeitspreis − Einspeisevergütung) ÷ 100; nur Hausanschluss und Subzähler
Hebel (Geräte)     = Σ Tage kWh je Tag × (Mittel aller Startzeiten − bestes Fenster) ÷ 100 (spot mit USt)
Auto (v3.6.0)      Tage → Ladefenster: je Ladevorgang aus evcc (`ev_sessions`) die Viertelstunden von `created`
                     (Anstecken) bis `finished` (Abstecken), auch über Mitternacht; an Tagen mit Ladefenster
                     bleibt Laden außerhalb davon, wo es ist; Tage ohne Ladevorgang wie oben
```

**Nur die Zahl der Karte — `GET /api/flexibility?summary=1`** *(v3.6.0,
additiv)*. Antwort `{year, summary}` mit `summary` wie oben (oder `null`),
ohne `prices`, `meters`, `battery`, `module3` und ohne die übrigen Felder von
`insights` — die Übersicht holt so ihre Kachel „Dein Hebel“, ohne die
Nachrechnung je Zähler. `year` wie oben, ohne Angabe das Vorjahr.

```json
{ "year": 2025,
  "summary": { "year": 2025, "eur": 90.63, "real": true, "dynamic_eur": 250.75, "vat_pct": 19,
               "measured": true,
               "action": { "kind": "heat_pump", "meter_id": "m_strom_waermepumpe", "name": "Wärmepumpe",
                           "signal": "tou", "real": true, "basis": "measured", "eur": 39.68, "season": "winter",
                           "window": { "weekday": null, "from": 0, "to": 6, "ct": 2.4, "what": "low" },
                           "other": { "weekday": null, "from": 0, "to": 6, "ct": 2.4, "what": "low" } } } }
```

**Reihen — `GET /api/intervals`.**

```json
{ "series": [
  { "id": "e-strom-m_strom_waermepumpe-2025", "kind": "energy", "utility": "strom",
    "meter_id": "m_strom_waermepumpe", "unit": "kWh", "year": 2025, "step": 900,
    "slots": 35040, "filled": 35040, "from": "2025-01-01T00:00:00+01:00",
    "to": "2026-01-01T00:00:00+01:00", "source": "import", "updated_at": "…" },
  { "id": "p-de-lu-2025", "kind": "price", "area": "DE-LU", "unit": "ct/kWh",
    "year": 2025, "step": 900, "slots": 35040, "filled": 35040,
    "from": "2025-01-01T00:00:00+01:00", "to": "2026-01-01T00:00:00+01:00",
    "source": "smard", "updated_at": "…" } ] }
```

Sortiert nach `kind`, Zähler und Jahr. `slots` sind die Plätze des Jahres,
`filled` die mit Wert; `from` und `to` Beginn der ersten und Ende der letzten
Viertelstunde mit Wert (Ortszeit, `null` ohne Wert); `source` die Quelle des
letzten Schreibens. Die Felder im Einzelnen:
[Datenmodell](datenmodell.md#viertelstundenreihen-intervalsjson-v330).

**Löschen — `DELETE /api/intervals/{id}`** entfernt Indexeintrag und Datei
und antwortet `{"deleted": true}`. Zählerstände, Tageswerte und die
Monatsmittel der Börse bleiben.

**Börsenpreise — `POST /api/market-prices/sync-smard-intervals?year=`**, ohne
Körper. Holt den Großhandelspreis Day-Ahead DE-LU je Viertelstunde von SMARD
(Bundesnetzagentur): erst das Verzeichnis der Wochenpakete, dann jedes Paket
des Jahres — rund 53 Abrufe. Umrechnung €/MWh ÷ 10 = ct/kWh. Vor dem
1. Oktober 2025 wurden Stunden gehandelt; SMARD führt dann den Stundenwert in
allen vier Viertelstunden. Viertelstundenwerte hat SMARD ab Oktober 2018.
Künftige Viertelstunden bleiben leer, vorhandene Werte werden ersetzt. **Nur
auf Knopfdruck**, nie im Hintergrund; hinaus gehen nur die Anfragen an SMARD
(*v3.15.0* bei Lücken eine an Energy-Charts), keine eigenen Daten.

```json
{ "year": 2025, "slots": 35040, "from": "2025-01-01", "to": "2025-12-31" }
```

`slots` zählt die übernommenen Viertelstunden, `from` und `to` sind der erste
und letzte Tag mit Wert. Namensnennung: „Bundesnetzagentur | SMARD.de (CC BY
4.0)“.

*(v3.15.0)* Bleibt nach SMARD an einem **vergangenen** Tag des Zeitraums (vor
heute) ein Platz leer, fragt derselbe Aufruf Energy-Charts in einer Anfrage vom
ersten bis zum letzten solchen Tag (siehe [Ausweichquelle](#börsenstrompreise-und-dynamik-check-v310)).
Stundenwerte gelten für alle vier Viertelstunden. Energy-Charts füllt **nur leere
Plätze**; die Tage stehen am Index der Reihe unter
`source_days.energy_charts`, `source` der Reihe bleibt. Ersetzt SMARD später
alle Plätze eines solchen Tages, fällt er aus der Liste. Im Ergebnis additiv:
`energy_charts_slots` (gefüllte Viertelstunden) und `retry_at`, wenn Energy-Charts
um eine Pause bat und Lücken bleiben. Fehlt kein vergangener Tag, ist ein
schweigendes SMARD kein Fehler (`slots: 0`). `GET /api/flexibility` nennt die
Tage des Jahres als `prices.energy_charts_days` (additiv, nur wenn größer 0).

| Status | `code` | Wann |
|---|---|---|
| `400` | `errors.flexibility.yearInvalid` | `year` ist keine Jahreszahl von 2018 bis 2100 (`flexibility`, `sync-smard-intervals`) |
| `400` | `errors.flexibility.monthInvalid` | *(v3.5.1)* `month` ist keine Zahl von 1 bis 12 (`sync-smard-intervals`) |
| `404` | `errors.intervals.notFound` | `DELETE`: keine Reihe mit dieser ID im Index |
| `502` | `errors.marketPrices.syncQuarterHoursFailed` | `sync-smard-intervals`: SMARD nicht erreichbar, ein Paket mit HTTP-Fehler oder kein Wert für das Jahr — gespeichert wird dann nichts. *(v3.15.0)* Nur noch, wenn auch Energy-Charts nichts liefert |
| `429` | `errors.marketPrices.rateLimited` | *(v3.15.0)* die Quelle bittet um eine Pause (`detail.retry_at`), und ohne sie gibt es nichts Neues |
| `403` | `errors.marketPrices.off` | *(v3.15.0)* `ET_MARKET_PRICES=off` sperrt jeden Abruf |

### `GET /api/utility/{u}/meters/{id}/forecast` *(v2.8.0 erweitert)*

Je Prognosemonat zusätzlich:

| Feld | Bedeutung |
|---|---|
| `band_low`, `band_high` | Unsicherheitsband (Breite `confidence_band_sigma`, Default 1,28 σ ≈ 80 %) |
| `hdd_estimated` | normale Heizgradtage des Monats (Klimanormal, sonst eigene Historie) |
| `contract_assumed` | `true`, wenn nach Vertragsende der letzte Vertrag als Annahme weiterläuft |
| `method` | `blend(reg=…, seasonal=…)`, `seasonal_only`, `heat_model` (Kalendermonat ohne eigene Historie, seit v3.9.0 vor der Regression), `heat_model_summer` (ebenso, Heizmodell nicht verlässlich: Grundlast aus den gemessenen Sommermonaten), `seasonal_interpolated` (nur verteilte Werte, oder das Heizmodell kennt so warme Monate nicht, besteht die Gütesperre nicht oder hat eine Grundlast unter der Hälfte des gemessenen Sommers; bei Heizarten nur aus Abständen bis 62 Tagen, solange es ein Heizmodell gibt), `regression_only` (ohne Heizmodell), `filled` |

Auf oberster Ebene:

```json
"hdd_source": "climate_normal",       // oder "temperature_history", "consumption_months", null
"annual": { "value": 9387.3, "low": 8619.3, "high": 10155.4, "sigma": 1.28, "level_pct": 80 },
"warnings": [
  { "code": "history_short", "months": 8, "missing": [1, 2, 3, 4] },
  { "code": "no_climate_normal", "hdd_source": "temperature_history" }
],
"climate_normal": { "period": { "from": "1996-01-01", "to": "2025-12-31" },
                    "latitude": 51.34, "longitude": 12.37, "fetched_at": "…" }
```

`annual` fehlt (`null`), wenn keine zwölf Monate mit Band vorliegen. Die
Abschläge der Prognose kommen aus dem effektiven Zahlungsplan
(Sonderzahlungen „mit Auswirkung" ändern ihn).

**Seit v3.7.0 (#37, additiv):** Verteilte Monate bilden das Saisonprofil nicht.
Für einen Kalendermonat ohne gemessenen Wert und ohne Modell steht
`method: "seasonal_interpolated"` (die verteilten Werte). `warnings` trägt
dann `{ "code": "interpolated", "months": 12, "readings": 2, "heat_basis": null }`,
und `heat_model` nennt seine Grundlage (`basis`: `months` oder `intervals`).

**CO₂-Preis-Szenario *(v3.1.0, MKT-26, additiv)*.** Was ein höherer CO₂-Preis
kosten würde — nur ein Ausweis neben der Prognose; `cost_estimated` und alle
anderen Werte bleiben unverändert.

| Parameter | Bedeutung |
|---|---|
| `co2_scenario_eur_t` | Szenario-Preis in €/t (0–1000). Fehlt der Parameter, gilt die Einstellung `co2_price_scenario_eur_t`; leer (`co2_scenario_eur_t=`) schaltet das Szenario für diese Anfrage aus |
| `co2_scenario_from` | erstes Jahr des Szenarios (2021–2100); fehlt er, gilt `co2_price_scenario_from` (Standard 2028) |

Ungültig → `400` `errors.forecast.paramInvalid` wie die übrigen Parameter.
Mit Szenario trägt jeder Prognosemonat ab `co2_scenario_from` zusätzlich
`co2_delta_eur` (Mehrkosten des Monats mit Umsatzsteuer), und auf oberster Ebene
steht:

```json
"co2_scenario": { "eur_t": 150.0, "from": 2028,
                  "delta_ct_per_kwh": 1.83476, "delta_cost_12m_eur": 0.0 }
```

```text
delta_ct_per_kwh = (eur_t − CO₂-Preis des Jahres) × Faktor [kg/kWh] / 10 × (1 + 0,19)
```

`delta_ct_per_kwh` ist der Wert des ersten Szenario-Monats, `null`, wenn die
Prognose das Jahr `from` nicht erreicht. *(v3.15.1)* Er hat fünf Nachkommastellen;
die Seite rundet ihn auf zwei (1,83 ct). Bis v3.15.0 waren es drei, und die Seite
rundete den gerundeten Wert noch einmal (1,84). `delta_cost_12m_eur` summiert
`co2_delta_eur` über die **ersten zwölf** Prognosemonate — liegen sie vor
`from`, ist die Summe 0. Faktor und Preis wie bei `/api/co2-costs` (Gas,
Heizöl, Heizwärme über ihren Energieträger); ohne Faktor (Strom, Wasser,
Fernwärme) ist `co2_scenario` `null`, ebenso ohne Szenario. In einem Land
ohne CO₂-Schema bleibt `delta_ct_per_kwh` `null`.

### `POST /api/forecast/scenario` — Prognose-Werkstatt *(v3.6.0, F1031, additiv)*

Rechnet ein Szenario zu einem Zähler oder einer Zählergruppe gegen den
Ausgangsfall (die Prognose der nächsten zwölf Monate). **Schreibt nichts:**
keine Schreibsperre, auch mit einem Lese-Schlüssel erlaubt. POST nur wegen
der verschachtelten Eingaben. Anleitung und Rechenweg:
[Was wäre wenn?](../anleitungen/was-waere-wenn.md). *(v3.15.0, K3b)* Ohne eigene Oberfläche: Die Werkstatt je Zähler
ist entfallen; die Route rechnet für die KI (`run_scenario`) und für ein gespeichertes Szenario im
Jahresbericht. Wo unten „die Werkstatt“ steht, ist diese Rechnung gemeint.

| Feld | Bedeutung (Standard) |
|---|---|
| `utility`, `meter_id` | Pflicht; Zähler oder Gruppe. Unbekannter Zähler → `404` |
| `model` | `standard` (Prognose), `last_year`, `trend` (`standard`) |
| `regression` | Regressionsmodell der Prognose: `linear`, `polynomial`, `robust`, `segmented`, `sigmoid` (Einstellung) |
| `winter_pct` | Heizgradtage ± % (−50…50; 0) — nur der heizabhängige Teil |
| `room_temp_delta` | Raumtemperatur ± K (−5…5; 0) — Heizgrenze verschoben, Heizgradtage aus Klimanormal bzw. Historie |
| `saving_pct` | Verbrauch − % (0…80; 0) |
| `baseload_pct` | Grundlast ± % (−80…100; 0) |
| `ev_km`, `ev_kwh_per_100km` | E-Auto (nur Strom): km im Jahr (0…100 000) und Verbrauch (5…60, Pflicht bei km > 0) |
| `jaz_from`, `jaz_to` | JAZ heute und im Szenario (1…8, nur beide; nur Strom mit Rolle Wärmepumpe) |
| `measures[]` | höchstens 10: `id` (A–Z, a–z, 0–9, `_`, `-`), `kind`, `label`, `heat_pct` (0…90), `base_pct` (0…90), `cost_eur` (0…10 000 000 oder `null`), `active` (`true`) |
| `tariff` | `{"kind":"current"}`, `{"kind":"contract","contract_id":…}` (Vertrag oder Angebot des Zählers), `{"kind":"custom","working_price_ct":…,"base_eur_month":…}` (ohne `base_eur_month` 0 €), `{"kind":"cheapest"}`. *(v3.15.1)* **Feste Kosten neben dem Grundpreis** zählen auf beiden Seiten: Modul 1 (§ 14a) bleibt, Leistungs- und Messpreis der Fernwärme sind die des Angebots, sonst die von heute. Ein Angebot mit den heutigen Preisen ergibt 0 € |
| `budget_eur` | mit Wert: beste Maßnahmenkombination unter diesem Budget (0…10 000 000) |
| `price_pct` | *(v3.12.0)* Heizöl, Pellets: Brennstoffpreis ± % (−50…100; 0) |
| `replace` | *(v3.12.0)* Heizöl, Pellets: Heizungstausch `{"to":"heat_pump"\|"pellets", "efficiency_old", "efficiency_new" (0,5…1), "jaz" (1…8), "power_ct", "pellet_ct" (0…200), "invest_eur"}`; leere Annahmen rechnen mit genannten Beispielwerten |
| `pv_size_pct`, `pv_kwp_now` | *(v3.12.0)* PV: Anlage größer um % (0…300; 0), optional die Leistung heute in kWp (0,1…1 000) |
| `battery_kwh` | *(v3.12.0)* PV: Speicher dazu, nutzbare kWh (0…100; 0) |
| `self_use_pct` | *(v3.12.0)* PV: Eigenverbrauch ± % (−50…50; 0) |
| `feed_in_ct` | *(v3.12.0)* PV: Einspeisevergütung in ct/kWh (0…100) statt der des Vertrags |

Ungültig → `400` `errors.forecast.paramInvalid` mit Feld und erlaubtem
Bereich. Arten ohne Werkstatt (seit v3.12.0 nur die Heizwärme) antworten mit
`supported: false`, zu kurze Historie mit `valid: false`,
`reason_code: "too_few_months"` (PV ohne zwölf volle Monate: `pv_incomplete`).

Antwort (gekürzt):

```json
{
  "supported": true, "valid": true, "utility": "gas", "meter_id": "m_gas_main", "unit": "kWh",
  "model": "standard", "from": "2026-11", "to": "2027-10",
  "months": [ { "ym": "2026-11", "base_qty": 1210.4, "scen_qty": 1302.1, "base_cost": 128.5, "scen_cost": 137.2,
                "base_cum_cost": 128.5, "scen_cum_cost": 137.2, "advance": 130, "heat_share": 0.81,
                "band_low": 1101.3, "band_high": 1319.5, "scen_band_low": 1184.8, "scen_band_high": 1419.4 } ],
  "totals": { "base": { "qty": 9629.5, "cost": 915.62, "co2_kg": 1752.7 },
              "scenario": { "qty": 10120.3, "cost": 962.1, "co2_kg": 1842.0 },
              "delta": { "qty": 490.8, "cost": 46.48, "co2_kg": 89.3, "qty_pct": 5.1, "cost_pct": 5.1 } },
  "band": { "level_pct": 80, "base_low": 9365, "base_high": 9893.9, "scen_low": 9842.6, "scen_high": 10398.0 },
  "models": { "standard": { "base_qty": 9629.5, "base_cost": 915.62, "scen_qty": 10120.3, "scen_cost": 962.1 },
              "last_year": { … }, "trend": null },
  "advance": { "current": 130, "method": "billing_period", "months_left": 9, "base_recommended": 49, "scen_recommended": 54 },
  "billing": { "from": "2026-01-01", "until": "2026-12-31", "as_of": "2026-10-14", "balance_so_far": -159.33,
               "base_end_balance": -726.23, "scen_end_balance": -690.4, "months_left": 2, "beyond_horizon": false },
  "tariff": { "kind": "current", "contract_id": null },
  "offers": [ { "contract_id": "c_…", "computable": true, "base_cost": 867.38, "scen_cost": 905.1 } ],
  "ranking": [ { "kind": "measure", "id": "roof", "saving_eur": 57.05, "saving_qty": 695.7, "cost_eur": 12000, "payback_years": 210.3 } ],
  "optimization": { "budget_eur": 14000, "chosen": ["roof", "hyd"], "saving_eur": 73.21, "cost_eur": 12900,
                    "payback_years": 176.2, "candidates": 3, "evaluated": 3, "method": "enumeration",
                    "lp": { "bound_eur": 78.86, "budget_value_per_eur": 0.0025, "x": { "roof": 1, "win": 0.0733, "hyd": 1 } } },
  "winter_presets": { "cold_pct": 9, "mild_pct": -9, "source": "climate_normal" },
  "capabilities": { "heat_model": true, "room_temp": true, "tariff": true, "ev": false, "jaz": false,
                    "billing": true, "co2": true, "band": true, "models": { "standard": true, "last_year": true, "trend": false } },
  "basis": { "history_months": 39, "last_measured": "2026-10", "hdd_source": "climate_normal", "heat_share_year": 0.48, "co2_kg_per_unit": 0.182 },
  "warnings": [ { "code": "trend_unavailable" } ],
  "inputs": { … }
}
```

- `ranking`: jede Stellschraube allein gegen den Ausgangsfall (normaler
  Winter, laufender Vertrag), sortiert nach `saving_eur` (positiv = spart);
  `kind` = `room_temp`, `saving`, `baseload`, `ev`, `jaz`, `tariff`, `measure`.
- `optimization` (nur mit `budget_eur`): exakt durch Aufzählung aller
  Kombinationen im Budget mit dem Modell; `lp` = lineare Relaxierung mit dem
  Simplex-Löser (`bound_eur` obere Schranke, `budget_value_per_eur`
  Schattenpreis des Budgets in € je € im Jahr).
- `advance.method`: `billing_period` (Abschlag + Endsaldo ÷ verbleibende Monate
  der laufenden Abrechnungsperiode) oder `year_twelfth`.
- `billing`: Saldo am Ende der laufenden Abrechnungsperiode (positiv =
  Nachzahlung); `null` ohne Periode. `balance_so_far` ist der Saldo der
  Periode wie in `…/billing-periods` (Stand `as_of`). *(v3.6.0)* `rest_days`
  (additiv): Tage nach `as_of` bis zum Monatsende, für die es weder Ablesung
  noch Prognosemonat gibt — geschätzt mit der Tagesrate des gemessenen Teils
  dieses Monats, Grundpreis und Abschlag tagesanteilig (Raten nach ihrem Tag,
  `advance_dates`); vorher fehlten sie im Endsaldo.
- `warnings[].code`: `room_temp_unavailable`, `last_year_unavailable`,
  `trend_unavailable`, `model_filled` (mit `months`), `ev_unsupported`,
  `jaz_unsupported`, `no_heat_model`, `tariff_unsupported` (Wasser),
  `tariff_no_price`, `no_offers`.
- `profile` *(v3.12.0, F1040, additiv)*: Beispiele, Maßnahmen und Worte der
  Fachgruppe, eine Quelle für Oberfläche und MCP; rechnet nichts. `null` bei Arten
  ohne Werkstatt. `group`: `heat_fuel`, `heat_grid`, `power_household`,
  `power_heat_pump`, `power_ev`, `water`. `presets[]`: nur was hier wirkt, je
  `id`, `direction` (`more`, `less`), `apply` (die Eingaben dieses Endpunkts) und
  `assumed` (die angenommenen Beispielwerte, keine Richtwerte). `measures[]`: `kind`
  und `levers` (`heat`, `base`). `kind_aliases`: alte Art → neue Art.
  `preset_redirects`: alte Kennung für `?preset=` → neue. `levers`: `winter`,
  `room_temp`, `saving`, `baseload`, `tariff`, `ev`, `jaz`. `base_word`: `baseload`,
  `hot_cook`, `hot_water`, `usage`. `no_heat_model`: Gas oder Fernwärme ohne
  Heizmodell. Ohne genug Monate (`too_few_months`) ist `presets` leer.
- *(v3.12.0, F1040 Phase 2, additiv)* `calc`: `delivery` (Heizöl, Pellets) oder `pv`;
  bei den übrigen Arten fehlt das Feld, ihre Antwort ist unverändert. Neue Gruppen
  `heat_delivery` und `pv`, neue Hebel in `profile.levers`: `measures`, `model`,
  `budget`, `price`, `replacement`, `pv_size`, `battery`, `self_use`, `feed_in`;
  `profile.replace_targets` (wohin getauscht werden kann). `capabilities.regression`:
  die Wahl der Heizkurve wirkt (nur mit Heizmodell).
- **`calc: "delivery"`:** `advance` und `billing` sind `null`, `tariff` bleibt
  `current`. `delivery`: `unit`, `kwh_per_unit`, `base_units`, `scen_units`,
  `base_ct_per_unit`, `scen_ct_per_unit` (Preis je Liter bzw. kg), `assumed_replace`.
  `tank`: `stock`, `capacity`, `as_of`, `refill_level` (aus `tank_warn_pct`), `base`
  und `scenario` je `{empty_on, refill_on}` (Datum oder `null` im Horizont;
  `scenario: null` nach einem Heizungstausch). `replacement` (mit `replace`): `to`,
  `assumed`, `heat_kwh`, `energy_kwh`, `energy_units`, `cost`, `fuel_cost`,
  `saving_eur`, `co2_kg`, `fuel_co2_kg`, `payback_years`. Mit `replace` ist das
  Szenario die neue Heizung (`totals.scenario.qty` = ihre Endenergie). Neue
  `ranking[].kind`: `price`, `replacement`; `warnings[].code`: `no_price`,
  `tariff_delivery`, `replace_same`.
- **`calc: "pv"`:** der ganze Haushalt; `months[].base_qty`/`scen_qty` sind der
  Netzbezug, `base_cost`/`scen_cost` die Stromkosten netto (Bezug − Erlös), dazu je
  Monat `pv: {base, scenario, scenario_low, scenario_high}`. `pv`: `source`
  (`intervals` oder `months`), `year`, `kwp`, `battery_kwh`, `assumed`, `prices`,
  `base`, `scenario`, `scenario_low`, `scenario_high` je mit `generation`, `feed_in`,
  `import`, `self_use`, `autarky`, `import_cost`, `feed_revenue`, `net_cost`. Ohne
  Viertelstunden ist `scenario` die Mitte der Spanne. Neue `ranking[].kind`:
  `pv_size`, `battery`, `self_use`, `feed_in`; `warnings[].code`: `pv_range`,
  `no_price`, `no_feed_price`, `feed_above_generation`.

Dazu trägt `GET …/forecast` seit v3.6.0 je Monat `heat_share` (Heizanteil aus
dem Heizmodell oder `null`), `fixed_eur` und `unit_eur` (Kosten des Monats =
`fixed_eur` + `unit_eur` × Menge) und auf oberster Ebene `heat_model`
(`a`, `c`, `n`) und `hdd_base` — additiv.

### `POST /api/forecast/scenario/household` — Haushaltsrechnung *(v3.15.0)*

Heizung, Strom und PV des Hauses zusammen. **Schreibt nichts**, ist wie
`/api/forecast/scenario` auch mit einem Schlüssel erlaubt, der nur lesen darf.
*(v3.15.0, K3b)* Ohne Einstieg „Was überlegst du?“: Die Route rechnet für die KI
(`run_house_scenario`). Fehler: 400
`errors.forecast.paramInvalid` mit dem Pfad des Felds (`heat.replace.jaz`), 404
`errors.meter.notFound` für einen unbekannten Zähler.

**Anfrage** (alle Teile wahlfrei; ohne Teile ist es das Haus heute):

| Feld | Werte | Bedeutung |
|---|---|---|
| `heat.utility`, `heat.meter_id` | `gas`, `heizoel`, `pellets`; Zähler oder Gruppe | die Heizung |
| `heat.measures[]` | wie die Werkstatt je Zähler (`id`, `heat_pct`, `base_pct`, `cost_eur`, `active` …) | Dämmen und Sparen; die Kosten aktiver Maßnahmen zählen zur Anschaffung |
| `heat.replace` | `to: heat_pump`, `jaz` (1 bis 8), `efficiency_old` (0,5 bis 1), `invest_eur`, `subsidy_eur`, `gas_disconnect` (nur Gas), `disconnect_eur` | Heizungstausch; leer gelassene Annahmen nimmt die Rechnung als Beispielwert und nennt sie |
| `power.meter_id` | Stromzähler oder Gruppe | der Hausanschluss; ohne Angabe der eine Stromzähler ohne Elternzähler mit der Rolle Haushalt (mehrere: die Gruppe genau dieser Zähler) |
| `power.working_price_ct` | 0 bis 200 | nur, wo der Vertrag keinen Arbeitspreis hat |
| `power.ev_km`, `power.ev_kwh_per_100km` | 0 bis 100.000; 5 bis 60 | E-Auto als neue Last, gleichmäßig je Tag |
| `power.ev_charging` | `night` (Standard), `day`, `even` | *(Stufe 3)* wann das E-Auto lädt: abends und nachts 18 bis 6 Uhr, tagsüber 9 bis 16 Uhr oder gleichmäßig; wirkt nur mit Viertelstunden der vorhandenen PV |
| `power.supply` | `household`, `p14a_m1`, `p14a_m2` | woher der Strom der Wärmepumpe oder Wallbox kommt; nur `household` wird gerechnet, die beiden anderen antworten `valid: false`, `reason_code: supply_pending` (§ 14a kommt mit einem eigenen Paket) |
| `pv.size_pct`, `pv.self_use_pct`, `pv.feed_in_ct`, `pv.invest_eur` | wie die PV-Werkstatt | vorhandene PV: größer, verlagern, Vergütung, Anschaffung der Erweiterung |
| `pv.new` | `yield_kwh` (Pflicht, 1 bis 1.000.000), `kwp`, `orientation` (`south`, `south_east`, `south_west`, `east_west`, `east`, `west`, `north`, `other`), `self_use_pct_low` und `self_use_pct_high` (beide oder keine, 0 bis 100), `feed_in_ct`, `invest_eur`, *(E72)* `smart_meter` (`yes`, `no`, `open`; Standard `open`) | *(Stufe 2)* neue PV aus einem Angebot: Jahresertrag und Eigenverbrauch nur aus dem Angebot, ohne Vorgabe; die Ausrichtung ist nur Angabe. `smart_meter`: intelligentes Messsystem mit Steuerung eingebaut und getestet; entscheidet, ob die Grenze des EEG 2027 gilt (s. u.) |
| `battery.kwh`, `battery.invest_eur` | 0 bis 100 kWh | Speicher dazu |
| `prices.change_pct_year` | −10 bis 20, Standard 0 | Preisentwicklung je Jahr für den Verlauf |
| `prices.interest_pct` | 0 bis 10, Standard 3 | *(Stufe 3)* Zins für Kapitalwert und abgezinsten Verlauf |
| `years` | 1 bis 30, Standard 20 | Länge des Verlaufs |
| `budget_eur` | 0 bis 10.000.000 | *(Stufe 3)* Budget über alle Zähler: zwei Vorschläge aus den Posten mit Kosten (`budget`) |

**Rechnung.** Ein Normaljahr Januar bis Dezember (`basis: normal_year`). Heizung
und Hausanschluss kommen aus der Prognose wie in der Werkstatt je Zähler (Menge
der Saldo-Karte, fester Teil und Preis je kWh der laufenden Verträge in den
nächsten zwölf Monaten): **Heute ist je Energieträger dieselbe Zahl wie der
Ausgangsfall der Werkstatt je Zähler.** Wärme = Brennstoff nach den Maßnahmen ×
Nutzungsgrad; Strom der Wärmepumpe = Wärme ÷ Arbeitszahl des Monats (Form nach
Heizkurve und Klimanormal oder gemessen, im Jahr die eingegebene JAZ). Die neue
Last (Wärmepumpe und E-Auto) läuft durch das PV-Modell: mit Viertelstunden je
Tag nach den Heizgradtagen des Normals; im Tag *(Stufe 3)* die Heizung nach
Heizgradstunden eines Tagesgangs der Temperatur (Tagesmittel des Normals, halbe
Spanne aus Tiefst- und Höchstwert des gemessenen Tags im PV-Grundjahr, am
wärmsten um 15 Uhr; ohne gemessenen Tag gleichmäßig), das Warmwasser
gleichmäßig, das E-Auto in seinem Ladefenster (`power.ev_charging`); ohne
Viertelstunden als Spanne (unten deckt die PV nichts davon, oben höchstens die
Einspeisung des Monats, so deckt sie jeden Tagesgang); ohne PV ganz aus dem
Netz. Nach dem Tausch bleibt beim Gas der feste
Teil, außer der Anschluss wird abgemeldet; Heizöl und Pellets fallen ganz weg.
CO₂: Brennstoff wie in der Verbrauchsansicht, Netzbezug mit dem Strommix des
Jahres, Einspeisung ohne Gutschrift. **Fehlt ein Preis, bleiben die Beträge
`null`** (Warnung), die Mengen bleiben.

**Neue PV (`pv.new`).** Erzeugung je Monat = Jahresertrag laut Angebot × Anteil des
Monats an der Einstrahlung des Normals (ohne Einstrahlung im Normal keine Rechnung:
`reason_code: pv_new_no_radiation`). Selbst genutzt = Eigenverbrauch laut Angebot ×
Erzeugung, höchstens der Bedarf des Monats nach allem anderen, als Spanne (untere
und obere Angabe; ohne Angabe 0 bis „so viel der Bedarf aufnimmt“, Warnung
`pv_new_self_use_bounds`). Ein Speicher ohne vorhandene PV lädt oben einmal am Tag
aus dem Rest. Die Einspeisung zählt zur Vergütung laut Angebot; in Deutschland
steht der Hinweis auf § 51 EEG dabei (`pv_new_negative_prices`, Stunden mit
negativen Börsenpreisen rechnet die Werkstatt nicht).

<!-- doc-claim: eeg2027-promulgated -->
**EEG 2027 *(E72)*.** Verkündet im BGBl. 2026 I Nr. 426, gilt für Anlagen, die
ab 01.01.2027 in Betrieb gehen. Die Haushaltsrechnung nimmt die neue PV am
ersten Tag des Monats nach dem Tag der Rechnung in Betrieb und fragt an diesem
Tag den Länderkern. Die Grenze der Einspeisung (`pv_new.feed_in_cap`, § 9) gilt
(`applies`) `always` ohne Smart Meter (`no`) oder von `always_from_kw` bis
unter `always_below_kw`, `none` mit Smart Meter (`yes`) und bekannter Leistung
unter `always_from_kw` und ab `always_below_kw`, sonst `range` (`open`, oder
`yes` ohne `kwp`). Gilt sie, speist die ungünstige Grenze höchstens `share` ×
die Einspeisung der neuen PV ein (der schlimmste Fall: jede kWh bei voller
Leistung), die günstige bleibt ohne Verlust; `curtailed_kwh_max` nennt, was im
schlimmsten Fall im Jahr abgeschnitten wird. Die Vergütung bleibt hier „laut
Angebot“ (`pv.new.feed_in_ct`); den Vorschlag des Länderkerns hat die Werkstatt
in drei Stufen. Solange die Genehmigung der EU-Kommission fehlt (§ 104), steht
die Warnung `eeg2027_state_aid` (`source: de.eeg.104`, `commissioned_on`).
<!-- /doc-claim -->

**Antwort:**

- `form: "household"`, `basis`, `as_of`, `valid`; ungültig mit `reason_code`
  (`too_few_months` mit `carrier`, `supply_pending`, `pv_new_no_radiation`).
- `pv_new` *(Stufe 2)*: `yield_kwh`, `kwp`, `orientation`, `months_from`
  (`radiation_normal`), `month_share` (zwölf Anteile), *(E72)* `feed_in_cap`
  (`null` vor Inbetriebnahme 2027 oder außerhalb Deutschlands; sonst `applies`,
  `share`, `always_from_kw`, `always_below_kw`, `source`, `curtailed_kwh_max`); `null` ohne neue PV. Dazu je
  Monat in `scen` `pv_new_kwh` und `pv_new_self_use_kwh`, in `load` `pv_new_kwh`,
  `pv_new_self_use_kwh` (mit `_low`, `_high`), in `invest.items` `pv_new`, in
  `sensitivity` `pv_yield` (± 10 %), in `not_included` `negative_price_hours`.
- `inputs`: die geprüfte Anfrage mit allen Voreinstellungen. **Dieselbe Form wie
  die Anfrage:** wieder gesendet ergibt sie dieselbe Antwort. So lässt sich ein
  Szenario speichern, als Vorschlag weitergeben und in die Werkstatt laden.
- `carriers`: `heat` (`utility`, `meter_id`), `power` (`meter_id`), `feed_in`
  (`null` ohne PV). Die Schlüssel der Beträge sind Verbrauchsarten (`gas`,
  `heizoel`, `pellets`, `strom`, `pv_einspeisung`), Farben aus `/api/utilities`.
- `pv`: `source` (`intervals`, `months`), `year`, `normal_sun`; `null` ohne PV.
- `months[]` (m = 1 bis 12): `days`, `base` und `scen` je mit
  `eur_by_carrier`, `kwh_by_carrier`, `co2_kg`; in `scen` dazu `hp_kwh`,
  `ev_kwh`, `heat_kwh`, `jaz`, `load_kwh`, `load_from_pv_kwh`,
  `load_from_grid_kwh`, `pv_to_hp_kwh`; `scen_low`, `scen_high` (nur ohne
  Viertelstunden, sonst `null`); `delta_eur`.
- `totals`: `base` und `scen` (`eur`, `eur_by_carrier`, `kwh_by_carrier`,
  `co2_kg`), `delta` (`eur`, `eur_low`, `eur_high`, `eur_by_carrier`, `co2_kg`,
  `co2_kg_low`, `co2_kg_high`).
- `load`: `heat_kwh`, `hp_kwh`, `ev_kwh`, `load_kwh`, `from_pv_kwh` (mit `_low`,
  `_high`), `from_grid_kwh`, `jaz_year`.
- `invest`: `items` (`heat_pump`, `pv`, `battery`, `disconnect`, `measures`),
  `subsidy_eur`, `total_eur` (`null`, wenn nichts eingetragen ist).
- `payback`: `invest_eur`, `saving_eur_year`, `years`, `years_low`,
  `years_high`, `never`, `beyond_horizon`, `horizon_years`, `change_pct_year`,
  `curve[]` (`year` 0 bis Horizont, `eur`, `eur_low`, `eur_high`: Summe ab
  −Anschaffung). *(Stufe 3)* Dazu `interest_pct`, `npv_eur` (Kapitalwert nach
  dem Horizont: −Anschaffung + Summe der Ersparnis des Jahres y ÷ (1 + Zins)^y,
  mit `_low`, `_high`), `years_discounted` (erstes Jahr, in dem die abgezinste
  Summe null erreicht, mit `_low`, `_high`) und je Jahr im Verlauf `disc_eur`,
  `disc_eur_low`, `disc_eur_high`. Mit 0 % sind sie gleich der einfachen
  Rechnung; „bezahlt gemacht“ ohne Zins bleibt. **`saving_eur_year` ist die
  Ersparnis durch die Anschaffung, nicht gegen heute:** Sie zählt gegen dieselbe
  Anfrage ohne Posten mit Kosten, wie bei `budget`. Kostenloses Sparen, ein E-Auto
  und ein Posten ohne eingetragene Anschaffung stehen auf beiden Seiten; die
  Differenz gegen heute steht in `totals.delta`. Ebenso je Fall in `sensitivity`
  (`payback_years`).
- `budget` *(Stufe 3, `null` ohne `budget_eur`)*: `budget_eur`, `reason_code`
  (`null`, `no_candidates`, `too_many_candidates` über zehn Posten, `no_price`),
  `candidates[]` (`kind`: `measure` mit `id`, `heat_pump` netto nach Zuschuss
  und mit Abmeldung, `pv_size`, `pv_new`, `battery`; `cost_eur`,
  `saving_eur_year` allein), `fixed[]` (Posten ohne Kosten, in jeder Kombination
  dabei), `evaluated`, `max_saving` und `fastest_payback` (je `chosen[]`,
  `cost_eur`, `saving_eur_year`, `years`, `years_discounted`, `npv_eur`), `same`.
  Jede Kombination rechnet die ganze Rechnung; ihre Ersparnis zählt gegen die
  Anfrage ohne jeden Kandidaten (E-Auto und Posten ohne Kosten bleiben).
  `max_saving` spart unter dem Budget am meisten (bei Gleichstand die billigere,
  wie die Werkstatt je Zähler), `fastest_payback` hat das kleinste Verhältnis
  Kosten ÷ Ersparnis. Sind beide dieselbe Kombination, ist `fastest_payback`
  `null` und `same` `true`.
- `sensitivity[]`: `key` (`power_price` ± 20 %, `fuel_price` ± 20 %, `jaz` ± 0,5,
  `winter` mild und kalt aus dem Klimanormal), `unit`, `low` und `high` je mit
  `change`, `delta_eur`, `payback_years`.
- `assumptions[]`: `key`, `value`, `origin` (`measured`, `entered`, `example`,
  `country`, `settings`), bei `country` dazu `source`. Etwa `jaz` und
  `efficiency_old` (Beispielwerte der App, wenn leer), `jaz_field_test` (nur in
  Deutschland: Feldtest des Fraunhofer ISE, 49 Luft-Wärmepumpen, JAZ 2,6 bis 4,9,
  im Mittel 3,4; ein Vergleich, keine Vorgabe). *(E72, erst nach der Verkündung)*
  `pv_new_feed_in_cap` (Anteil, `origin: country`, mit `source` und `applies`). *(Stufe 3)* `interest_pct`;
  mit Viertelstunden `hp_in_day` (`temperature_curve` oder `even`, mit
  `warmest_hour`, `days_with_curve`, `heating_days`) und `ev_in_day` (das
  Ladefenster), ohne Viertelstunden `load_in_day: range`.
- `not_included`: `maintenance`, `chimney_sweep`, `financing`, `tax`,
  `pv_ageing`, mit E-Auto `car_fuel`.
- `warnings[]` (`code`): `interpolated`, `few_measured`, `poor_fit` (je mit
  `carrier`), `no_heat_model`, `no_fuel_price`, `no_power_price`,
  `no_feed_price`, `power_too_few_months`, `power_meter_missing`,
  `power_meter_ambiguous`, `other_power_meters` (`count`; ein eigener Zählpunkt,
  etwa eine Wärmepumpe mit eigenem Vertrag, rechnet nicht mit), `pv_incomplete`,
  `pv_range`, `pv_interpolated`, `pv_levers_without_pv`, `subsidy_above_invest`;
  *(Stufe 2)* `pv_new_self_use_bounds`, `pv_new_negative_prices` (mit `source`),
  `no_feed_price_new`; *(E72)* `eeg2027_state_aid` (mit `source`, `commissioned_on`; nur in
  Deutschland mit neuer PV, bis die Genehmigung der EU-Kommission nach § 104 EEG 2027 im
  Länderkern steht; vor der Verkündung hieß es `eeg2027_pending`); *(Stufe 3)* `pv_new_demand_unknown` (ohne Prognose des
  Hausanschlusses ist der Bedarf der neuen PV nur die neue Last),
  `price_partial` (mit `carrier`, `months`: Der Vertrag beginnt mitten im Monat,
  davor ist kein Preis bekannt; der Preis je kWh des Monats zählt die Tage davor
  mit 0, wie die Werkstatt je Zähler und die Saldo-Karte).

**Eine Regel für Vorzeichen und Grenzen:** `delta` = Szenario − heute, negativ
heißt günstiger. Bei Zahlen ist `*_low` immer die kleinere, `*_high` die größere
(`eur_low` die günstigere Differenz, die PV deckt am meisten; `from_pv_kwh_low` die
kleinere Menge aus der PV). `years_low` folgt aus `eur_low` (am schnellsten
bezahlt). Ebenso im Verlauf (`curve[].eur_low` die kleinere Summe, seit Stufe 3)
und beim Kapitalwert (`npv_eur_low` aus der ungünstigeren Differenz,
`years_discounted_low` aus der günstigeren). **`scen_low` und `scen_high` je Monat sind dagegen Varianten:** `scen_low`
die der günstigeren Differenz (die PV deckt am meisten, also mehr
`load_from_pv_kwh`), `scen_high` die der ungünstigeren; ihre Felder sind nicht
nach Größe geordnet.

`pv.feed_in_ct` ersetzt die Vergütung im Szenario; fehlt dem Vertrag eine
Vergütung, gilt die Eingabe auch für heute.

Die Fixtures `tests/fixtures/scenario-household/answer.json` (Anfrage und
Antwort eines Gas-Hauses mit PV ohne Viertelstunden) und `answer-pv-new.json`
(Gas-Haus ohne PV mit Wärmepumpe, neuer PV und Speicher) haben die Form der
echten Antwort (`ScenarioHouseholdTest`), `tests/scenario-household.test.mjs`
prüft sie für die Oberfläche.

### `POST /api/forecast/scenario/stages` — Werkstatt in drei Stufen *(v3.15.0)*

Das Haus **heute**, **nach dem Sparen** und **nach der Investition**, in einer
Rechnung. **Schreibt nichts**, ist auch mit einem Schlüssel erlaubt, der nur lesen
darf. Fehler: 400 `errors.forecast.paramInvalid` mit dem Pfad des Felds
(`invest.pv_kwp`), 404 `errors.meter.notFound` für einen unbekannten Zähler.

**Anfrage** (alle Teile wahlfrei; ohne Teile ist es das Haus heute):

| Feld | Werte | Bedeutung |
|---|---|---|
| `basis` | `saved` (Standard), `today` | wogegen die Investition zählt |
| `model`, `regression` | *(v3.15.0, K1-2)* `standard` (Standard), `last_year`, `trend`; Kurve des Heizmodells wie in der Werkstatt je Zähler | Stufe 1: Modell der Prognose für alle Zähler |
| `weather` | `kind`: `normal`, `cold`, `mild`, `year` (mit `year`) | Winter über alle Stufen |
| `heat` | `utility` (`gas`, `heizoel`, `pellets`, `fernwaerme`), `meter_id`, `efficiency`, `surface` (`old` 75/65, `large` 55/45, `floor` 35/28), *(K1-2)* `hp_kw` (Wärmeleistung der vorhandenen Wärmepumpe) | die Heizung; ohne Angabe die vorhandene, die Heizflächen aus dem Baujahr |
| `power.meter_id`, `water.meter_id` | Zähler | ohne Angabe der Hausanschluss, die Wasserzähler |
| `saving` | `room_delta` (Grad), `hot_water_pct`, `standby_watt`, `dryer_loads_week` mit `dryer_kwh_per_load`, `water_pct`, `tariffs` (`gas`, `strom`, `fernwaerme`, Form wie `tariff` der Werkstatt je Zähler; *(v3.15.1)* ein eigener Preis ohne `base_eur_month` lässt den Grundpreis wie heute, eine 0 ist 0 €; den heutigen nennt `carriers[].base_eur_month`), `measures[]` (`heat_pct`, `base_pct`, `power_pct`); *(K1-2)* `hybrid` (`current`, `cheapest`: vorhandene Hybridheizung auf den günstigsten Umschaltpunkt), `fuel_prices` (`heizoel` € je Liter, `pellets` € je kg), `hp_jaz_from` mit `hp_jaz_to` (Wärmepumpe besser einstellen); *(W4)* `p14a` (`true`: „§ 14a anmelden“ für eine vorhandene Wärmepumpe oder Wallbox ohne Modul; ohne ein solches Gerät wirkt es nicht) | Stufe 2, kostet nichts |
| `ev` | `km`, `kwh_per_100km`, `charging`, `fuel_saved_eur_year`, `invest_eur` | E-Auto, zählt auf beiden Seiten der Investition |
| `p14a` | *(v3.15.0, W4)* `ap_ct` (Netz-Arbeitspreis Niederspannung in ct/kWh, brutto; mit `ap_net: true` netto), `module` (`best` Standard, `module1`, `module2`), `new_point` (`cascade` Standard, `parallel`), `install_eur` (Umbau für Modul 2, einmalig) | § 14a EnWG, dieselbe Rechnung wie `GET /api/para14a` |
| `invest` | `heating` (`stay`, `heat_pump`, `hybrid`, `district`, *(K1-2)* `pellets`), `hybrid_mode` (`cheapest`, `max`), `surface_new` (`large`, `floor`), `jaz`, `roof_heat_pct`, `roof` (`true`: Dach dämmen mit dem Vorschlag aus `values.roof_heat_pct`, solange kein Anteil eingegeben ist), `pv_kwp`, `pv_yield_per_kwp`, `feed_in_ct`, `battery_kwh`, `plug_kwp`, `district_ct`, `district_base_eur_month`; *(K1-2)* `hp_kw` (Wärmeleistung der neuen Wärmepumpe bei −12 °C), `smart_meter` (`yes`, `no`, `open`; EEG 2027), `pellet_eur_per_kg`, `pv_kwp_now` (Größe der vorhandenen PV: „PV erweitern“ mit ihrem Ertrag je kWp) | Stufe 3, die Technik |
| `costs` | `heat_pump_eur`, `hybrid_eur`, `district_eur`, `surface_eur`, `roof_eur`, `pv_eur_per_kwp`, `battery_eur_per_kwh`, `plug_eur`, `boiler_new_eur`, `disconnect_eur`, `subsidy_eur`, *(K1-2)* `pellets_eur` | Anschaffung, ohne Vorgabe. *(v3.15.1)* **`subsidy_eur` zählt nur für eine neue Heizung** (mit Heizflächen, Abmelden, Umbau für § 14a) **und das Dach**, zur Miete für das Balkonkraftwerk, höchstens bis zu deren Kosten; in Suche und Stufe 3 gleich |
| `tenant` | *(v3.15.1)* `true`, `false` (Standard) | zur Miete, für Anfragen ohne `search` (dort `search.tenant`): wofür die Förderung zählt |
| `boiler_due` | `true`, `false` | „Heizung ohnehin fällig“: gegen einen neuen Kessel statt gegen nichts |
| `money` | `mode` (`own`, `loan`, `mix`), `own_eur`, `loan_interest_pct`, `loan_years`, `power_pct_year`, `fuel_pct_year`, `water_pct_year`, `feed_in_pct_year`, `maintenance_eur_year`, `replacements[]` (`key`, `after_years`, `eur`; *(v3.15.1)* `battery` zählt nur mit einem Speicher in der Lösung), `discount_pct`, `years`; *(v3.15.0, co2w)* `co2_scenario_eur_t` (0–1000 €/t), `co2_scenario_from` (2021–2100, ganze Zahl) | Geld; alles über Erspartes hinaus ist neutral vorbelegt. Ohne `co2_scenario_*` gelten die Einstellungen `co2_price_scenario_eur_t` / `_from` (leer = aus); ein Wert hier gilt nur für diese Anfrage, die Werkstatt schreibt nichts |
| `search` | `budget_eur`, `tenant`, `allow` (`heat_pump`, `hybrid`, `district`, `surface`, `pv`, `pv_max_kwp`, `battery`, `roof`, `plug`, *(K1-2)* `pellets`), *(v3.15.0)* `roof_heat_pct` (0 bis 80, eigener Anteil „Dach dämmen“ nur für die Suche; Stufe 3 rechnet das Dach nur mit `invest`) | alle erlaubten Kombinationen rechnen |

**Rechnung.** „Heute“ ist je Zähler dieselbe Zahl wie der Ausgangsfall der
Werkstatt je Zähler, auch für Wasser und eine Wärmepumpe mit eigenem Zähler;
Zähler ohne Preis stehen in `uncounted`, *(v3.15.0)* mit dem Namen des Zählers in
`name` (null ohne Namen). *(v3.15.1)* **Zähler einer Gruppe mit gemeinsamem Vertrag**
(HT und NT, zwei Gaszähler) sind ein Energieträger: `carriers[].meter_id` ist die
Gruppe, ihr Grundpreis zählt, und eine neue Heizung ersetzt die ganze Gruppe. Das
Sparen rechnet zusammen, nicht
addiert. **Die Investition zählt gegen `stages.reference`,** also gegen das Haus
nach dem Sparen (und mit E-Auto), nie gegen heute. Vorlauf je Tag nach dem
Heizkörpergesetz, Arbeitszahl nach Carnot mal Güte, die Güte so geeicht, dass
größere Heizkörper (55/45) die Jahresarbeitszahl 3,0 der App ergeben. Hybrid:
`cheapest` nimmt an jedem Tag das Günstigere, `max` die Wärmepumpe so oft wie
möglich; sie liefert höchstens 55 °C, darüber wärmt sie vor und der Kessel hebt den
Rest. Sonne und Speicher Stunde für Stunde auf den eigenen Viertelstunden, sonst
mit zwei Tagesgängen (gleichmäßig, abends doppelt) als Spanne. Gerechnet wird
die Änderung gegen dasselbe Raster ohne Änderung.

*(v3.15.0, K1-2)* **1 Grad weniger** an einer Wärmepumpe ohne Wettermodell (und
am Hausanschluss, wenn das Haus laut Einstellungen mit Strom heizt): Grundlast
aus Juni bis August, der Rest ist Heizung, sie sinkt im Verhältnis der
Heizgradtage des Normals; Spanne mit der Heizgrenze ±1 Grad, Annahme „Arbeitszahl
bleibt gleich“ (`values.room_effect_pct`). Derselbe Heizanteil gilt für Winter,
Maßnahmen und Warmwasser dieses Zählers. *(v3.15.0)* **Mit Heizmodell** (Gas, Heizöl,
Pellets, Fernwärme): a × Unterschied der Heizgradtage, die Spanne ebenso mit der
Heizgrenze ±1 Grad bei derselben Heizwärme a × HGT (`detail.heat_kwh`). **Subzähler mit eigenem Vertrag** hinter
dem Hausanschluss zählen mit ihrem Geld in „heute“ (`carriers[].behind`, *(v3.15.0)*
auch je Stufe in `by_carrier[].behind`: Seite und Bericht nennen die Menge mit „davon“), ihre
Menge und ihr CO₂ im Hausanschluss. **Vorhandene Hybridheizung:** Modell gegen
Modell, heute derselbe Anteil der Wärme an jedem Tag, eingestellt „immer das
Günstigere“ mit der Leistung aus `heat.hp_kw` oder der höchsten gemessenen
(`heating.existing`). **Eigene Sonne** senkt den Umschaltpunkt: Strom aus ihr
kostet die entgangene Vergütung (`heating.chosen.sun_share`). Eine eingegebene
**Leistung** begrenzt die Wärmepumpe je Tag, allein heizt dann der Heizstab
(Warnung `heating_rod`). Die **Spanne der Sonne** reicht ohne eigene Viertelstunden
bis zum Tagesgang „tagsüber weg“ (nur die Grenzen, `solar.self_kwh_by_profile`).
**EEG 2027** *(eeg2)*: Die neue PV geht am ersten Tag des Monats nach dem Tag der
Rechnung in Betrieb; an diesem Tag gelten die Grenze der Einspeisung je Stunde
(`solar.feed_cap`, `cut_kwh`) und die Vergütung. `values.feed_in_ct` schlägt die
feste Vergütung vor (`basis: at_commissioning`, `detail`: `commissioned_on`, `kind`
`feed_in_tariff`, `by_year` mit `value_ct`, `deduction_ct`, `ct` je Jahr der Zahlung,
`degression_steps`, `state_aid`, `sources`); ab 20 kWp oder Inbetriebnahme ab 2031
bleibt sie offen (`hint: market_value`). Ein eigener Satz (`invest.feed_in_ct`) geht
vor. Die Suche nimmt PV ab 20 kWp nur mit eigenem Satz, in einer Wohnung (`gebaeudetyp`
`whg`) PV nur mit eigenem Satz oder eigener Wahl (`invest.pv_kwp`), sonst Grund `no_own_roof`; das Balkonkraftwerk
bleibt. Hinweis `eeg2027_state_aid`,
solange die Genehmigung der EU-Kommission (§ 104) fehlt. **Balkonkraftwerk:**
Module höchstens bis zur Grenze des Länderkerns (Deutschland 2 kWp, § 8 Abs. 5a EEG;
darüber 400 `invest.plug_kwp`), der Wechselrichter (800 VA) kappt je Stunde
(`solar.inverter_va`, `clipped_kwh`); ohne Grenze im Länderkern `plug_limit_unknown`.

*(v3.15.0, W4)* **§ 14a EnWG** mit derselben Rechnung und denselben Vorbelegungen wie
die Karte `GET /api/para14a` (Modul 1 = 80 € + 750 kWh × Netz-Arbeitspreis, Modul 2 =
(d + u) × Netzbezug − Grundpreis und Messentgelt − verlorener Eigenverbrauch):
- **Netz-Arbeitspreis:** eingetragen (`p14a.ap_ct`), sonst aus dem Modul-1-Betrag eines
  Stromvertrags zurückgerechnet; ohne beides kein Betrag, `missing` `p14a_ap_ct`.
- **Modul 1 gilt je Marktlokation, gleich wie viele Geräte** (BK8-22/010-A Tenor 1): Hat
  der Hausanschluss schon Modul 1 oder bekam es ein Gerät davor, bringt es dem nächsten
  nichts mehr (`module1_shared`). Reihenfolge: Stufe 2, E-Auto, neue Wärmepumpe.
- **Stufe 2 „§ 14a anmelden“** (`saving.p14a`): Wärmepumpe oder Wallbox ohne Modul
  (`p14a.lever_devices`). Hinter dem Haushaltszähler Modul 1, an einem schon
  vorhandenen eigenen Zählpunkt das Bessere aus Modul 1 und 2. Modul 2 mit neuem
  Zählpunkt zählt hier nie (Stufe 2 kostet nichts), es steht mit `module2_more_eur`
  und `payback_years` daneben. Netzbezug: Menge der Werkstatt nach den übrigen Hebeln
  × Anteil des Netzbezugs wie die Karte, ohne eigenen Energieträger der der Karte.
- **Neue Wallbox** (`ev`): Modul 1 im Schritt `ev`. **Neue Wärmepumpe** (Stufe 3, eigener
  Schritt `p14a_new`): `p14a.module` `best` nimmt das Bessere nach dem Betrag im Jahr;
  Modul 2 zählt nur mit eingetragenem Umbau (`p14a.install_eur`, dann ein Posten
  `money.items[].key` `p14a`), sonst Modul 1 mit `module2_more_eur`. Mit PV der
  Netzbezug der Wärmepumpe aus dem Stundenraster der Werkstatt: derselbe Lauf mit
  und ohne sie, die Sonne deckt zuerst den Haushalt (`kwh_basis` `workshop_hours`;
  das E-Auto je Monat min(Gerät, Bezug am Hausanschluss), eine Obergrenze);
  `new_point` `parallel`: der ganze Strom und der verlorene Eigenverbrauch. Mit
  Modul 2 schaltet ein neuer Hybrid „immer das Günstigere“ mit dem um d + u
  billigeren Strom um (zweiter Durchgang).
- Modul 3 für ein Gerät, das § 14a hier neu bekommt, ist nicht enthalten
  (`not_included` `p14a_module3`); ein angenommenes per Schattenvertrag zeigt die Karte.
  Ebenso der dynamische Tarif nur für das Gerät (`p14a_dynamic`, BK8-22/010-A Rn. 118).
- Der Rechenweg (`steps[].values.p14a`) nennt, woher der Netz-Arbeitspreis kommt
  (`ap_source` `input` oder `module1` mit `ap_contract` und `ap_meter`, Vertrag und Zähler).

**Antwort** (`valid: false` nur mit `reason_code: no_priced_meter`):

- `stages`: `today`, `saved`, `reference`, `invested`, je `eur_year` (mit `_low`,
  `_high`), `eur_month` (ganze Euro), `co2_kg`, `by_carrier[]`, `months[]`. Nicht
  rechenbar heißt `null` mit `reason_code`, nie 0.
- `stairs[]`: `level` und `step` in fester Reihenfolge. Zwischen zwei `level` ergeben
  die `eur_year` der Schritte auf den Cent genau die Differenz und die `eur_month` in
  ganzen Euro den Unterschied der `eur_year` ÷ 12, gerundet *(v3.15.0; vorher der
  Unterschied der gerundeten Monate: 85,82 € im Jahr sind 7 € im Monat, auch wenn die
  Stufen 349 € und 341 € zeigen)*.
- `heating`: *(v3.15.0)* **das Haus heute** (Stufe 1, ohne die Hebel von Stufe 2 und
  ohne die Wahl von Stufe 3): `fuel_kwh`, `room_heat_kwh`, `hot_water_kwh`, die
  Heizlast bei −12 °C aus dem Verbrauch (`load_kw`, ein Vorschlag, keine Heizlast nach
  DIN EN 12831, dieselbe Zahl wie `values.hp_kw`), `break_even_cop_today` (ab dieser
  Arbeitszahl wäre die Wärmepumpe mit den heutigen Preisen günstiger) und `curve[]`
  (die heutigen Heizflächen bei 20 °C). **Nach dem Sparen** rechnen `break_even_cop`,
  `switch_c` (Umschaltpunkt einer neuen Hybridheizung) und `options[]` (alle Heizungen
  im Vergleich). `null` ohne Heizung mit Brennstoff.
- `solar`: `yield_kwh`, `self_kwh` (weniger Netzbezug durch PV und Speicher, mit
  `_low`, `_high`), `feed_kwh`, `autarky_pct`, `profile` (`measured`, `shapes`).
- `ev`: Strom im Jahr gegen gesparten Kraftstoff; ohne `fuel_saved_eur_year` offen
  (`car_fuel_open`).
- `money`: `items[]`, `net_eur`, `saving_eur_year`, `rate_eur_month`, `paid_month`
  (der erste Monat, ab dem die Summe nicht mehr unter null fällt), `paid_years`
  und `paid_rest_months` (133 Monate sind 11 Jahre und 1 Monat), `relief_month` (ab
  dann zahlt ihr im Monat weniger als vorher), `dearer_months`, `never`,
  `beyond_horizon`, `plus_eur`, `npv_eur` (nur mit `discount_pct`), `years[]`.
  *(v3.15.1)* **Läuft ein Kredit länger als der Verlauf** (`years`, 20 Jahre), nennt
  `rest_debt_eur`, was dann noch offen ist. `plus_eur`, `npv_eur` (abgezinst) und die
  letzte Summe in `years[]` ziehen es ab; ohne Restschuld fehlt das Feld. Fehlt
  etwas: `reason_code` (`costs_open`, `loan_open`, `feed_in_open`,
  `district_price_open`, `pv_yield_open`, `no_day_temperatures`).
  *(v3.15.0, co2w, nur mit CO₂-Szenario und Gas oder Heizöl im Haus)* `money.co2`: `eur_t`, `from`,
  `reference_eur_year`, `with_eur_year` (Aufschlag eines vollen Jahres ab dem Szenario ohne und mit
  der Investition, „davon CO₂-Preis“); `years[]` dazu `co2_reference_eur`, `co2_with_eur` (der Teil
  des Aufschlags in `reference_eur` und `with_eur`). Der Aufschlag je kWh ist der der Prognose
  (`Co2CostService::scenarioDeltaCtPerKwh`, Szenario gegen den Preis des Jahres); er zählt je Monat
  des Normaljahrs nach seinem Kalendermonat, Jahr p des Verlaufs p − 1 Jahre später, ab Januar des
  Szenariojahrs, ohne Preisentwicklung. Die Stufen (Normaljahr) bleiben bei den Preisen von heute.
- *(v3.15.0, co2w, nur mit CO₂-Szenario)* `co2_scenario`: `eur_t`, `from`, `origin` (`settings`
  aus den Einstellungen, `entered` aus der Anfrage), `from_origin` (dazu `default`: 2028 als Vorgabe
  der App), `ct_per_kwh` je Energieträger im ersten Jahr des Szenarios (wie
  `co2_scenario.delta_ct_per_kwh` der Prognose, auf drei Stellen; leer ohne Gas und Heizöl oder in
  einem Land ohne CO₂-Preis).
- `search`: `evaluated`, `within_budget`, `excluded[]` mit Grund, bis zu drei
  `proposals[]` (`tags`: `smallest` bei Erspartem oder `lowest` bei Kredit, `fastest`,
  `most`) mit `why[]` (die beste andere Wahl je Gruppe und warum sie ausschied),
  `frontier[]` (was bringt jeder weitere Euro) und `points[]` (`net_eur`,
  `saving_eur_year`, `plus_eur`); *(v3.15.0)* `combos[]` in derselben Reihenfolge wie
  `points[]`, je Kombination die Wahl und der Monat „bezahlt“ als Liste in der Reihenfolge
  von `combo_keys` (`heating`, `hybrid_mode`, `surface_new`, `roof`, `pv_kwp`,
  `battery_kwh`, `plug`, `paid_month`). *(v3.15.0, co2w)* Mit CO₂-Szenario trägt jeder Vorschlag
  `co2_scenario_eur_year` (der Aufschlag mit dieser Wahl in einem vollen Jahr). *(v3.15.0, k7b)* Bei mehr als
  400 möglichen Kombinationen sucht die Werkstatt erst grob, dann fein: die PV in Schritten von 4 kWp, dann die
  Größen der Vorschläge und ihrer Gründe mit ihren Nachbarn. *(v3.15.1)* Welche Größe dazwischen in Frage kommt, schätzt
  sie aus den gerechneten Nachbarn, die Anschaffung genau; genannt wird nur, was gerechnet ist. Geprüft an den
  Beispielhaushalten mit Budgets von 15.000 bis 60.000 €: Vorschläge samt `why[]` wie mit allen Kombinationen. Für jedes
  Haus zugesagt ist das nicht. `evaluated`, `within_budget`, `points[]`, `combos[]` und `frontier[]` zeigen nur die gerechneten, und
  `coarse` nennt `step_kwp` (Schritt) und `of` (alle möglichen). Ohne grobe Suche fehlt `coarse`.
- `values[]`: jeder Wert mit `origin` (`measured`, `house`, `entered`, `source`,
  `assumption`, `open`, `default` für eine Vorgabe der App wie die
  Kreditlaufzeit, *(v3.15.0, co2w)* `settings` aus den Einstellungen der App), `value` (Vorschlag) und `used` (die Zahl, mit der gerechnet
  wird, sobald das Feld zum Zug kommt, etwa der Zins erst mit Kredit; beim Dach
  und beim E-Auto `null`, solange nichts gewählt ist).
  *(v3.15.0, additiv)* `low`, `high` (Spanne, `null`, wo die Quelle keine nennt),
  `source` (Schlüssel), `source_name` (kurzer, lesbarer Name der Stelle,
  unübersetzt), `source_url`, `as_of` (Stand der Quelle, `JJJJ-MM-TT` oder
  `JJJJ-MM`), `checked_on` (Tag des Abrufs), `source_status` (`W` Primärstelle
  gelesen, `S` Testinstitut oder Sekundärquelle), `derived` (aus Angaben der
  Quelle gebildet, etwa Mitte einer Spanne), `hint` (Code für ein offenes Feld:
  wo man die Zahl erfährt; *(v3.15.1)* `feed_in_rate_at_commissioning` nur in Deutschland,
  sonst bleibt `hint` dort `null`) und `detail` (Größenklassen, Rechenweg der Dämmung,
  fehlende Hausangaben in `ask`). `basis` `comparison_only` steht neben der
  Rechnung, nicht in ihr. Ohne Angabe in der Anfrage rechnet das Geld mit den
  Richtwerten (Preise nach Größe, Zins bei Kredit, Wartung der PV, Ersatz des Speichers);
  `inputs.money.maintenance_eur_year` und `replacements` sind dann `null`.
  Richtwerte gibt es nur in Deutschland (`De\DeWorkshop`), die Förderung nie.
  Quellen: [Was wäre wenn, Abschnitt 6d](../anleitungen/was-waere-wenn.md#6d-woher-die-vorschläge-kommen-seit-v3150).
  *(v3.15.0, co2w)* In Ländern mit CO₂-Preis `co2_scenario_eur_t` (Einheit `EUR/t`, Vorschlag
  aus den Einstellungen, ohne Eintrag `open` mit `detail` `assumed_from` und `assumed_eur_t`:
  ab welchem Jahr die App mit welchem zuletzt veröffentlichten Preis weiterrechnet) und
  `co2_scenario_from` (Einheit `year`, `default` 2028 oder `settings`); `used` ist `null`, solange
  kein Preis gilt.
- `steps[]`: der Rechenweg, je Schritt die eingesetzten Zahlen als Schlüssel und
  Werte. `missing[]` nennt, was eingetragen werden muss, `not_included`, was die
  Rechnung nicht kennt. *(v3.15.0, co2w)* Mit CO₂-Szenario steht vor `paid` der Schritt `co2`
  (`for` `money`): `values` `eur_t`, `from`, `lines[]` je Jahr des Verlaufs mit Aufschlag (`year`,
  `parts[]` mit `carrier`, `cal_year`, `months`, `kwh_ref`, `kwh_with`, `ct`, dazu `reference_eur`,
  `with_eur` wie `money.years[]`), `result` `reference_eur_year`, `with_eur_year`.
  *(v3.15.1)* Der Schritt `paid` (wann es sich trägt) nennt alles, was man zum Nachrechnen
  braucht, jedes nur, wenn es zählt: `replacements[]`, `growth[]` (je Energie `key`,
  Ersparnis im ersten Jahr `saving_eur_year`, `pct_year`) und `rest_debt_eur` mit
  `horizon_years`.
- *(v3.15.0, W4, additiv)* `p14a`: `year`, `ap_ct`, `ap_origin` (`entered`, `house`,
  `open`), `module1_contract`, `household` (`meter_id`, `module` heute),
  `module`, `new_point`, `install_eur`, `lever_devices[]` (Geräte für „§ 14a
  anmelden“) und je Stufe `saved`, `reference`, `invested` die Geräte (`kind`
  `lever`, `ev`, `heat_pump`; `module`, `amount_eur`, `kwh`, `kwh_basis`,
  `module1_eur`, `module1_shared`, `module2_eur`, `module2_counted`,
  `module2_more_eur`, `install_eur`, `payback_years`, `reason_code`
  `new_point_needed` oder `install_open`, `result` wie die Karte). `null` ohne
  Gerät. Der Betrag steht als eigener Posten `strom_p14a` (Rolle `p14a`, Menge 0) in
  `stages[].by_carrier` und `carriers`, die Rechenwege unter `steps[].values.p14a`;
  in der Suche nennt `why[].p14a: true`, dass § 14a die Wahl entschieden hat (ohne
  den Betrag der neuen Wärmepumpe wäre die andere besser). Werte `p14a_ap_ct`,
  `p14a_install_eur`.

`inputs` ist die geprüfte Anfrage; wieder gesendet ergibt sie dieselbe Antwort. Die
Fixtures `tests/fixtures/scenario-stages/` (Gas-Haus, dasselbe mit Wärmepumpe,
E-Auto und Kredit, Mietwohnung, Haus mit Wärmepumpe und Viertelstunden, *(co2w)* Gas-Haus
mit Wärmepumpe und CO₂-Preis 150 €/t ab 2028 in `answer-co2`) haben die
Form der echten Antwort (`ScenarioStagesTest`).

### `POST /api/forecast/scenario/stages/uncertainty` — Wie sicher ist das? *(v3.15.0)*

Wie sicher die **gewählte Lösung** und die **drei Vorschläge** der Suche sind, wenn
Preise, Arbeitszahl, Wetter und Ertrag anders kommen. Immer gegen das Haus nach dem
Sparen (`stages.reference`), wie `/stages`. **Schreibt nichts**, ist auch mit einem
Schlüssel erlaubt, der nur lesen darf. Fehler wie bei `/stages`, dazu 400 mit dem
Pfad in `uncertainty.sd`.

**Anfrage:** derselbe Körper wie `/stages` (mit `search` auch die Vorschläge), dazu
wahlfrei `uncertainty.sd` mit einer eigenen Streuung je Größe (Einheit wie
`dims[].sd`, 0 schaltet die Größe ab).

**Rechnung.** Stichprobe nach Sobol mit Owen-Verwürfelung: `n` = 1.024 Punkte, `r` = 8
unabhängige Verwürfelungen, fester Startwert `seed` (zwei Läufe sind gleich, bis auf
`ms`). Dieselben Punkte für alle Varianten. Preise, Zins und Wartung gehen je Punkt
in die Geldrechnung von `/stages`; Winter, Arbeitszahl und Ertrag rechnet die App je
Variante an Stützstellen (−2 bis +2 Standardabweichungen in halben Schritten) und
dazwischen linear. **Mitte ist immer der Wert der Seite;** bei Streuung 0 ist jede
Zahl genau die der Seite.

| Größe (`dims[].key`) | Verteilung | Streuung aus |
|---|---|---|
| `fuel_growth` | normal, %/Jahr | Preisgeschichte Erdgas, Heizöl, Fernwärme oder Pellets (Destatis), samt CO₂ |
| `jaz` | lognormal, Faktor auf die Arbeitszahl | Spanne des Feldtests (Fraunhofer ISE) als ± 2 Standardabweichungen, Annahme |
| `pv_yield` | normal, kWh/kWp | das beste Dach (Fraunhofer ISE) als oberes Zehntel, Annahme |
| `power_growth` | normal, %/Jahr | Preisgeschichte Strom (Destatis), mit den Brennstoffen korreliert (`corr`) |
| `maintenance` | lognormal, Faktor | Annahme der App (30 %) |
| `interest` | normal, % | Spanne der Bundesbank, nur bei Kredit |
| `heat` | normal, % gegen das Normal | Klimanormal, als Mittel über den Zeitraum |

Die Preise laufen als eine feste Rate je Durchlauf. Ihre Streuung ist so geeicht, dass
die Summe der Kosten über den Zeitraum so streut wie bei einem Zufallspfad mit der
Jahresstreuung der Preisgeschichte (bei 20 Jahren rund 0,26 × Jahresstreuung, bei
Heizöl 0,27 ×).

**Antwort:** `n`, `r`, `seed`, `ms` (Laufzeit), `horizon_years`, `valid`,
`reason_code`, `not_included` (Klimatrend, eigener CO₂-Pfad ab 2028, Wasserpreis,
Vergütung, Wechselwirkungen der Mengen). *(v3.15.0, co2w, nur mit CO₂-Szenario)*
`co2_scenario` (`eur_t`, `from`): Jeder Punkt rechnet den Aufschlag der Seite als festen Pfad
ohne Streuung mit, die Menge folgt dem Heizbedarf.

- `dims[]`: `key`, `dist` (`normal`, `lognormal`), `mean` (bei `lognormal` der
  Median, `center`), `sd` (bei `lognormal` die Streuung des Logarithmus), `unit`,
  `origin` (Form wie `values[]` von `/stages`), `active`, `coord` (Koordinate der
  Stichprobe), bei `power_growth` `corr`, *(v3.15.0)* bei `fuel_growth` `carrier` (die Preisreihe
  der ersten Heizung des Hauses, etwa `fernwaerme`).
- `variants[]`: `key` (`chosen` die Wahl der Seite, `smallest` kleinste Anschaffung
  oder Belastung, `fastest`, `largest` größtes Plus), `choice`, `tags` (Namen der
  Suche), `same_as` (derselbe Vorschlag unter zwei Schlüsseln), `reason_code` (nicht
  rechenbar: alle Zahlen `null`), `jaz`, `yield_kwh`, und:
  - `saving_eur`: `p10`, `p25`, `p50`, `p75`, `p90`, `mean` von `money.plus_eur`
    (das Plus nach dem Zeitraum, nach Anschaffung, Rate, Wartung und Ersatz), je
    Lauf gerechnet und gemittelt; `err` der größte Standardfehler (Streuung der Läufe
    ÷ √r), `err_by` je Wert.
  - `pays_off`: `share` (Anteil mit „bezahlt“ und Plus über null), `lo`, `hi` (± 1,96
    Standardfehler).
  - `paid_year`: `p50` und `hist` (Anteil je vollem Jahr bis „bezahlt“, `beyond`
    nach dem Zeitraum oder nie).
  - `month_eur`: `p10`, `p50`, `p90` der Energiekosten im Monat mit der Investition,
    über den Zeitraum gemittelt (ohne Rate und Wartung).
  - `fan[]`: je Jahr (`year` ab 0) die Perzentile der aufgelaufenen Ersparnis.
- `tornado[]`: je Größe für sich auf Mitte ± 1 Standardabweichung, `low` und
  `high` mit `at` (Wert der Größe) und `saving_eur`, `span_eur`; sortiert, für
  `tornado_for`.

### `POST /api/forecast/scenario/stages/report.pdf` — Bericht der Werkstatt als PDF *(v3.15.0)*

Derselbe Körper wie `POST /api/forecast/scenario/stages`, dazu `detail`:
`short` (Kapitel 1 bis 5) oder `full` (Vorgabe: alle neun Kapitel mit Anhang).
Antwort: `application/pdf`, mit `?inline=1` zum Anzeigen im Browser statt als
Download, mit `?lang=…` in einer anderen Sprache (wie der Jahresbericht). Der
Server rechnet die Stufen selbst (`ScenarioStages`), der Bericht rechnet nichts
nach: Die Beträge der Kapitel 1, 4 und 5 sind die der Antwort von `/stages` für
denselben Körper (`WorkshopReportTest`). Schreibt nichts; auch mit einem
Schlüssel erlaubt, der nur lesen darf.

Kapitel: 1 Auf einen Blick · 2 Euer Haus heute · 3 Sofort sparen ·
4 Investieren · 5 Euer Geld · 6 Wie sicher ist das? · 7 So haben wir gerechnet ·
8 Annahmen und Quellen · 9 Nächste Schritte · Anhang (Monatstabellen, Begriffe).

Fehler: `400` (`errors.forecast.paramInvalid`) bei ungültigem Körper oder
`detail`, `404` (`errors.meter.notFound`) bei einem unbekannten Zähler, `422`
(`errors.report.pdfUnsupportedLanguage`) für eine Sprache, die die
PDF-Schriften nicht setzen können.

### `POST /api/temperatures/sync-open-meteo` *(v2.8.0)*

Holt Tagestemperaturen für den Standort aus den Einstellungen — Messwerte aus
dem Archiv, für die letzten Tage und die kommende Woche die Vorhersage — und
beim ersten Mal das Klimanormal (30 Jahre).

| Parameter | Bedeutung |
|---|---|
| `start`, `end` | Zeitraum (ISO-Datum). Ohne `start`: ab der ersten Ablesung bzw. Lieferung, sonst die letzten 30 Tage |
| `reload=1` | vorhandene Werte durch Archivwerte ersetzen — außer eigenen (`csv`, `manual`) |
| `auto=1` | automatischer Abruf der Oberfläche: einmal am Tag nach einem Abgleich ohne Fehler (nach einem Fehler s. u., seit v3.14.0); bei `weather_auto_fill = false` `{"skipped": true, "reason": "auto_fill_off"}`, sonst ggf. `{"skipped": true, "reason": "already_today"}` |

Antwort: `imported`, `archive_rows`, `forecast_rows`, `archive_range`,
`archive_error`, `forecast_error`, `measured_until`, `forecast_until` und
`climate_normal` (`status`: `present` | `fetched` | `failed`, dazu Periode
und Koordinaten).

**Seit v3.14.0** sperrt die Umgebungsvariable `ET_WEATHER=off` jeden Abruf
([Docker](../betrieb/docker.md#konfiguration-über-umgebungsvariablen)). Die
Antwort ist dann `200` mit `{"skipped": true, "reason": "weather_off"}`, ohne
Anfrage nach außen und ohne Fehler; geschrieben wird nichts, auch nicht der
Stand des letzten Abgleichs. Beim automatischen Abruf gehen `auto_fill_off`
und `already_today` vor.

**Seit v3.14.0: Rückzug nach „zu vielen Anfragen“.** Open-Meteo begrenzt die
Abrufe je Internetanschluss und antwortet darüber mit HTTP 429.
- Der Fehlercode ist dann `rate_limited` (Tabelle unten). Die Antwort trägt
  additiv `rate_limited`, `retry_at`: ob ein 429 kam und ab wann wieder
  gefragt wird (ISO-Zeit in der Zeitzone der Installation). `retry_at` kommt
  aus der Kopfzeile `Retry-After` (Sekunden oder Datum, höchstens 24 Stunden),
  ohne sie gilt die nächste volle Stunde.
- **Vor `retry_at` fragt der Abgleich nicht**, weder von Hand noch automatisch,
  auch nicht mit `reload=1`:
  `{"skipped": true, "reason": "rate_limited", "retry_at": "2026-11-20T14:00:00+01:00", "rate_limited": true}`.
- Nach einem anderen Fehler (Netz, HTTP-Fehler, Format) wartet nur der
  automatische Abruf, zuerst eine Stunde, bei jedem weiteren Fehler in Folge
  doppelt so lang, höchstens einen Tag:
  `{"skipped": true, "reason": "after_error", "retry_at": "…"}`. Von Hand fragt
  der Abgleich trotzdem.
- `already_today` gilt nur nach einem Abgleich ohne Fehler.
- Nach einem 429 vom Archiv fragt derselbe Abgleich kein weiteres Stück und
  nicht das Klimanormal; die Vorhersage (ein anderer Dienst) schon.

**Seit v3.14.0: Archiv in Jahresstücken.** Der Abgleich fragt das Archiv nur
für die Tage, die es brauchen (fehlende Tage, Vorhersagen, gemessene Tage ohne
Einstrahlung), je Kalenderjahr höchstens ein Stück und je Abgleich höchstens 20
Stücke; `reload=1` holt den ganzen Zeitraum. Nach einem Fehler macht der nächste
Abgleich beim nächsten Stück weiter. `archive_range` reicht vom ersten bis zum
letzten gefragten Tag. Ein neues Klimanormal bleibt ein Abruf über dreißig
Jahre. Fehlt einem gespeicherten nur die Einstrahlung oder der Trend der
Temperatur, kommt der Nachtrag in Jahresstücken über mehrere Abgleiche:
`climate_normal.status` ist bis zum letzten Jahr `in_progress`, mit
`years_done` und `years_total`; scheitert ein Stück, `failed`, ebenfalls mit
beiden Zahlen.

**Seit v3.1.0** stehen `archive_error` und `forecast_error` in der Sprache der
Anfrage (Katalog `errors.weather.<code>`; bis v3.0 englischer oder deutscher
Rohtext). Daneben, additiv, der stabile Grund als `archive_error_code` bzw.
`forecast_error_code` — `null` ohne Fehler:

| Code | Bedeutung |
|---|---|
| `network` | Open-Meteo nicht erreichbar (DNS, Verbindung, Zeitlimit) |
| `http` | Open-Meteo hat mit einem HTTP-Fehler geantwortet |
| `rate_limited` | *(v3.14.0)* zu viele Anfragen von diesem Anschluss (HTTP 429), nächster Versuch ab `retry_at` |
| `badFormat` | Antwort in einem unerwarteten Format |
| `noDays` | Antwort ohne verwendbare Tage |
| `noTransport` | PHP kann keine Webadressen abrufen (weder cURL noch `allow_url_fopen`) |

Scheitert das Klimanormal, trägt `climate_normal` neben `status: "failed"`
und `error` ebenso `error_code`. Skripte werten die Codes aus, nicht den Text.

Jeder Eintrag in `GET /api/temperatures` trägt seit v2.8.0 `source`:
`archive`, `forecast`, `csv` oder `manual`. Vorhersagen werden durch
Archivwerte ersetzt, sobald diese vorliegen; eigene Werte nie. An Open-Meteo
geht nur der Standort, auf zwei Nachkommastellen gerundet.

### `GET /api/temperatures/sync-status` *(v3.14.0)*

Für die Seite Wetterdaten (Klasse C): Wartet der Abgleich nach einem 429, und bis
wann? Fragt Open-Meteo nicht.

```json
{ "last_sync_at": "2026-11-20T13:17:20+01:00", "last_sync_date": "2026-11-19",
  "rate_limited": true, "retry_at": "2026-11-20T14:00:00+01:00" }
```

`rate_limited` ist `true`, solange `retry_at` nach einem 429 in der Zukunft liegt.
`retry_at` steht nur, solange es in der Zukunft liegt, sonst `null`; nach einem
anderen Fehler mit `rate_limited: false` (dann wartet nur der automatische
Abruf). Die Seite zeigt dann am Knopf „Nächster Versuch um …“.

### `GET /api/geocode?q=…` *(v2.12.0)*

Ortssuche für die Wetterdaten-Seite über das Open-Meteo-Geocoding. `q` muss
2–80 Zeichen lang sein, sonst 400 `errors.temperature.geocodeQuery`; ist
Open-Meteo nicht erreichbar, 502 `errors.temperature.geocodeFailed`. Die
Sprache der Namen folgt der Oberfläche. Übermittelt wird nur der Suchtext,
und nur, wenn jemand sucht. Mit `ET_WEATHER=off` *(v3.14.0)* geht nichts
hinaus, die Antwort ist 403 `errors.weather.off` (wie `errors.mcp.lockedByEnv`
bei `ET_MCP`); die Seite zeigt den Hinweis grau. Eine zu kurze oder zu lange
Suche bleibt 400 `errors.temperature.geocodeQuery`.

```json
[ { "name": "Leipzig", "latitude": 51.3396, "longitude": 12.3713,
    "country": "Deutschland", "admin1": "Sachsen", "postcode": "04303" } ]
```

Höchstens fünf Treffer; `country`, `admin1` und `postcode` können `null` sein.

### `POST /api/utility/{u}/meters/{id}/readings/import-csv?dry_run=1` *(v2.12.0)*

Liest die CSV wie der Import, schreibt aber nichts. Die Antwort hat dieselben
Felder (`imported` und `overwritten` sind 0, `skipped`, `errors`, ggf.
`encoding_converted_from` und `other_meter_rows`) und dazu:

```json
{ "dry_run": true,
  "rows": [ { "line": 2, "date": "2024-02-01", "counter": 1395.2,
              "note": "", "is_estimated": false,
              "effect": "new", "replaces": null } ] }
```

Die Oberfläche zeigt je Zeile die Wirkung (neu, ersetzt, unverändert) und die
Rückfragen der Erfassung. *(v3.15.1, #141, additiv)* Die Wirkung nennt der
Trockenlauf selbst: `effect` ist `new`, `overwrite`, `same` oder `superseded`
(eine spätere Zeile desselben Tages gilt), `replaces` die ID des gespeicherten
Stands, den die Zeile trifft.

*(v3.15.1, #141)* **Mehrere Zeilen am selben Tag:** Es gilt die letzte, bei jedem
Import. Die Zeilen davor ändern nichts und zählen in `unchanged`. Am Tag eines
Zählertauschs gilt das je Gerät (Endstand des alten, Anfangsstand des neuen), und
ein Stand „nur für die Abrechnung“ zählt neben dem eigenen für sich. Bis v3.15.0
überschrieb beim zweiten Import derselben Datei die frühere Zeile den Stand.

*(v3.15.0)* **Gespeicherte Stände bleiben geschützt**, wie beim Umzug: Was die
Datei für einen gespeicherten Stand nicht nennt, bleibt (die Notiz, wenn die
Zeile keine hat oder die Zelle leer ist; „geschätzt“, wenn die Datei keine
Spalte dafür hat). Ändert eine Zeile danach nichts, bleibt der Stand
unberührt und zählt in `unchanged` (Import und Trockenlauf, additiv), nicht in
`overwritten`. Bis v3.14 leerte der Import Notiz und „geschätzt“, auch an
unveränderten Tagen.
Zahlen dürfen Punkt, Komma, Leerzeichen oder Apostroph als Tausendertrenner
tragen (`1.395,2`, `1 395,2`, `1'395.2`). Ohne `dry_run` bleibt der Import,
wie er war. Welche Kopfzeilen und Datumsschreibweisen der Import seit v3.1.0
versteht: [Import](#import-v310).

### Zeitreihe importieren *(v3.1.0)*

`POST /api/utility/{u}/meters/{id}/import-series[?dry_run=1]` liest eine Datei
aus einem Portal (Netzbetreiber, Messstellenbetreiber, Wechselrichter,
Wärmepumpe) mit einer **Spaltenzuordnung** und verdichtet sie zu Tageswerten.
Für alle Arten mit Zählerständen, nicht für Heizöl und Pellets. Körper JSON:

```json
{ "csv": "Datum;Uhrzeit;Wert (kWh)\n01.01.2025;00:15;0,061\n…",
  "mapping": { "skip_rows": 1, "date_col": 0, "time_col": 1, "value_col": 2,
               "value_kind": "consumption", "unit_factor": 1,
               "interval_stamp": "end", "start_counter": 40211.0 } }
```

| `mapping` | Bedeutung |
|---|---|
| `delimiter` | `;`, `,` oder Tabulator; leer = je Zeile erkennen |
| `skip_rows` | Zeilen vor den Daten (Standard 0) |
| `date_col` | Spalte mit Datum oder Datum und Uhrzeit, **ab 0** (Standard 0) |
| `time_col` | Spalte mit der Uhrzeit, wenn getrennt; sonst weglassen |
| `tz` | Zeitzone für Stempel ohne Angabe; Standard die der Installation |
| `value_col` | Spalte mit dem Wert — Pflicht |
| `value_kind` | `counter` (Zählerstand: je Tag der Wert mit dem spätesten Stempel, *(v3.15.0)* unabhängig von der Reihenfolge der Zeilen, bis v3.14 die letzte Zeile des Tages; *(v3.15.0)* in einer dichten Reihe der Stand um 0 Uhr, siehe unten) oder `consumption` (Verbrauch je Intervall: Summe je Tag, Standard) |
| `unit_factor` | Faktor auf die Werte, z. B. `0.001` für Wh → kWh (Standard 1, größer 0) |
| `interval_stamp` | `start` (Standard) oder `end` — mit `end` gehört ein Intervall, das um 0:00 endet, zum Vortag |
| `start_counter` | Stand zu Beginn des ersten Tages, nur für `consumption` auf einem Zähler mit Ständen |

Stempel: `TT.MM.JJJJ[ HH:MM[:SS]]`, `JJJJ-MM-TT[ HH:MM]` und ISO 8601 mit
Zeitzone (`2025-03-30T01:00:00+01:00`, `…Z`); die Tage der Zeitumstellung
(23 bzw. 25 Stunden) zählen richtig. Zahlen mit Dezimalkomma oder -punkt;
UTF-8 oder Windows-1252. *(v3.14.0)* Ein Stempel, den es im Kalender nicht
gibt (`2026-02-30`, `2026-04-31`, `24:30`), zählt als unlesbare Zeile
(`skipped`, `errors`), auch mit Zeitzone; bis v3.13 landete der Wert still an
einem anderen Tag. `24:00` ist das Ende des Tages (0:00 des Folgetags).

| `value_kind` | Zähler | Ergebnis |
|---|---|---|
| `counter` | Zählerstände | je Tag eine Ablesung mit dem Wert des spätesten Stempels (gleich späte: die spätere Zeile); vorhandene Stände am selben Tag werden ersetzt. *(v3.15.0)* **Dichte Reihe** (mindestens 24 Werte, Median der Abstände höchstens 60 Minuten): der Stand um 0 Uhr, also der späteste Stempel bis zur Mitternacht zu Beginn des Tags (ein Wert um 00:00 gehört zu dem Tag, der dann beginnt); ein letzter Tag nach heute fällt weg, solange die Daten seine Mitternacht nicht erreichen |
| `consumption` | Verbrauch je Zeitraum (`capture: "period"`) | je Tag ein Zeitraum über den Zeitraum-Import; Überschneidungen werden übersprungen |
| `consumption` | Zählerstände | Stände ab einem Anker — der Ablesung am ersten Tag oder `start_counter`; der Stand am Ende eines Tages steht am Folgetag. Ohne Anker `400` `errors.import.anchorMissing` |
| `counter` | Verbrauch je Zeitraum | `400` `errors.import.mappingInvalid` |

Antwort:

```json
{ "rows_read": 35040, "skipped": 0, "errors": [], "days": 365,
  "from": "2025-01-01", "to": "2025-12-31", "total": 3412.618,
  "value_kind": "consumption",
  "intervals": { "step": 900, "slots": 35040 },
  "preview": [ { "date": "2025-01-01", "value": 9.412 }, "…" ],
  "target": "readings", "readings": 366,
  "result": { "imported": 366, "overwritten": 0, "skipped": 0, "errors": [] } }
```

`total` nur bei `consumption`; `preview` sind die ersten zehn Tage; `errors`
nennt bis zu zwanzig unlesbare Zeilen (`errors.import.seriesRow`). Im
Trockenlauf entfällt `result`, bei Ständen steht `dry_run: true`. Mit
`target: "periods"` ist `result` die Antwort des Zeitraum-Imports. Eine
Zuordnung mit ungültigen Werten oder eine Datei ohne einen einzigen Tag →
`400` `errors.import.mappingInvalid`. *(v3.15.0)* Eine dichte Reihe nur mit Werten
von heute (sie bilden den Stand von morgen) → `400` `errors.import.onlyToday`.
Schritt für Schritt:
[Zeitreihen aus Portalen](../anleitungen/daten-aus-portalen.md).

**Viertelstunden *(v3.3.0, additiv)*.** Liegen die Werte im Takt von 15, 30
oder 60 Minuten — maßgeblich ist der häufigste Abstand der Stempel —, behält
der Import sie zusätzlich je Viertelstunde für die
[Flexibilität](#flexibilität-bewerten-v330). `intervals` nennt den Takt in
Sekunden (`step`) und die Zahl der Viertelstunden (`slots`); bei gröberen
Werten (Tageswerte) oder weniger als zwei Zeilen ist es `null`. Ein Verbrauch
je Intervall verteilt sich gleichmäßig auf dessen Viertelstunden (mit
`interval_stamp: "end"` endet das Intervall am Stempel). Bei Zählerständen
verteilt sich die Differenz zweier Stände, die genau einen Takt auseinander
liegen; über eine Lücke oder einen Rückgang hinweg entsteht nichts. Der
Trockenlauf zählt nur; gespeichert wird beim Übernehmen (Quelle `import`),
für Zähler mit Ständen wie mit Zeiträumen. Vorhandene Werte derselben
Viertelstunden werden ersetzt.

### Haushalt einrichten und neu anfangen *(v3.14.0)*

Seit v3.14.0 legt der Erststart **keine Zähler** mehr an (bis v3.13 je kumulativer Verbrauchsart einen
„Hauptzähler“, auch für Arten, die das Haus nicht hat). Zähler entstehen auf Wunsch: über die Einrichtung (unten),
von Hand, aus dem Messkonzept, dem Posteingang oder einem Umzug. Ein Schreibvorgang ohne `meter_id` (`POST
…/readings`, `…/contracts`, `…/bills`, `…/periods`, etwa aus einem eigenen Skript) legt wie bisher einen Zähler seiner Art an
(`m_<art>_default`, Name in der Sprache der Installation), sobald die Art noch keinen hat; sonst gilt ihr erster aktiver Zähler. Wird der Schreibvorgang
abgewiesen, entsteht auch kein Zähler *(v3.15.1, #158; bis dahin bei `…/contracts` und `…/periods` doch)*. Den Zähler anlegen dürfen
dabei dieselben wie bei `POST …/meters`: Ein Mitglied bekommt `403` `errors.auth.adminOnly`, solange die Art keinen hat. Der Push von Home Assistant (`POST /api/ingest`) braucht immer einen Zähler (Alias oder ID) und legt keinen an.

**`POST /api/household/setup`** — Body `{utilities, tanks?, plug_in?}`, nur Verwalter. Legt je gewählter Verbrauchsart
**ohne Zähler genau einen** an, mit dem übersetzten Standardnamen in der Sprache der Anfrage („Hauptzähler“,
„Pelletlager“ …), und setzt `active_utilities` auf die Wahl (in der Reihenfolge der Verbrauchsarten); *(O6)* eingeschaltete
Arten mit Zählern bleiben dabei eingeschaltet, auch wenn die Wahl sie nicht nennt (Antwort `kept`): Der Weg fügt nur hinzu. Eine Art, die
schon einen Zähler hat (auch einen abgeschalteten), bleibt, wie sie ist: **derselbe Aufruf noch einmal legt nichts an.**
Alles oder nichts: Erst prüft die App jede Angabe, dann schreibt sie alle Zähler und die Verbrauchsarten in einem Zug.

| Feld | Bedeutung |
|---|---|
| `utilities` | Liste der Verbrauchsarten, mindestens eine (`errors.household.utilitiesRequired`); eine unbekannte Art ist `errors.common.unknownUtility` |
| `tanks` | je Lieferart (`heizoel`, `pellets`) `{capacity, initial}`: Größe über 0 und Anfangsbestand ab 0, dieselbe Regel wie beim Anlegen eines Tanks (Einheit aus der Verbrauchsart: L bzw. kg). Nur für gewählte Lieferarten (`errors.household.tankNotChosen`). *(v3.14.0)* Dazu freiwillig `earlier {date, stock}` (s. u.) |
| `plug_in` | *(v3.14.0)* freiwillig, ja/nein: Balkonkraftwerk. Der **neue** Zähler der PV-Erzeugung bekommt den Haken „Balkonkraftwerk (Steckersolargerät, ohne Einspeisezähler)“ (Feld `plug_in` wie beim Anlegen eines Zählers); ein vorhandener bleibt, wie er ist. Nur mit gewählter `pv_erzeugung` (`errors.household.plugInNotChosen`); kein Wahrheitswert ist `errors.common.boolExpected` |

Fehlt für einen **neuen Tank** Größe oder Anfangsbestand, antwortet die App mit `400` `errors.household.tankDetails`
und `detail.missing` je Lieferart, etwa `{"pellets": ["capacity"]}`, und legt nichts an. Ein Tank ohne Größe
hätte keinen Füllstand und keine Warnung, ein Bestand, den niemand angegeben hat, wäre eine Annahme. *(O6)* Fehlen
**beide**, entsteht kein Tank, die Art ist trotzdem eingeschaltet, und die Antwort nennt sie unter `tank_later`; die
Liste „Erste Schritte“ führt dann zum Tank.

<!-- doc-claim: tank-earlier -->
*(v3.14.0)* **Bestand an einem früheren Tag:** freiwillig `tanks.<art>.earlier {date, stock}`, etwa
`{"capacity": 3000, "initial": 1500, "earlier": {"date": "2026-10-05", "stock": 2000}}`. Gespeichert wird über die
vorhandenen Felder: **Start des Tanks** (`devices[0].installed_on`) ist dieser Tag, **Anfangsbestand** (`initial_stock`)
dieser Bestand, und `initial` wird zum **Peilstand von heute** (`tank_levels`). Lieferungen zwischen beiden Tagen zählen
als Lieferung, und es gibt gleich einen Verbrauch (im Beispiel mit einer Lieferung von 500 L dazwischen: 2000 + 500 − 1500
= 1000 L). Beide Angaben leer gilt als „ohne“. Prüfungen, nichts wird angelegt:

| Fall | Antwort |
|---|---|
| nur Tag oder nur Bestand, Bestand unter 0 oder keine Zahl | `422` `errors.household.earlierIncomplete` |
| Tag heute oder später | `422` `errors.household.earlierNotBeforeToday` |
| Bestand über der Tankgröße (2 % Ablesegenauigkeit wie beim Anfangsbestand) | `422` `errors.household.earlierAboveCapacity` |
| Tag unlesbar oder vor 1900 (wie bei jedem Datum) | `400` `errors.common.dateInvalid` bzw. `errors.common.dateOutOfRange` |
| früherer Bestand ohne Größe und Anfangsbestand | `400` `errors.household.tankDetails` (kein Tank für später) |

Die `422` tragen `detail.earlier` je Lieferart mit dem Feld (`earlierDate`, `earlierStock`, `earlier_not_before`,
`earlier_above`). Der Dialog „Neuer Zähler“ speichert dasselbe über `POST …/meters` (`installed_on`, `initial_stock`,
`tank_levels`).
<!-- /doc-claim -->

```json
{ "created": [ { "utility": "strom", "id": "m_strom_…", "name": "Hauptzähler", "devices": [ … ], … },
               { "utility": "pellets", "id": "m_pellets_…", "name": "Pelletlager", "capacity": 5000, "capacity_unit": "kg", "initial_stock": 1200, … } ],
  "existing": [ { "utility": "wasser", "meters": 1 } ],
  "active_utilities": ["strom", "wasser", "pellets"] }
```

`created`: die angelegten Zähler mit ihren gespeicherten Feldern, dazu `utility`; `existing`: gewählte Arten, die schon
Zähler hatten, mit ihrer Zahl.

**`POST /api/household/reset`** — Body `{mode, confirm}`, nur Verwalter, **kein Werkzeug der KI** (ein Schlüssel der
KI gilt ohnehin nur an `/api/mcp`). **Immer zuerst ein Snapshot** (`pre-reset-…`, Anlass `reset`); scheitert er,
ändert die App nichts (`409` `errors.household.snapshotFailed`). Die Antwort nennt ihn; zurück geht es wie bei jedem
Snapshot (`POST /api/backup/snapshots/{name}/restore`).

| Feld | Bedeutung |
|---|---|
| `mode` | `empty` (ganz leer) oder `keep_structure` (Zähler und Verträge behalten, Werte löschen); sonst `400` `errors.household.modeInvalid`. *(v3.14.0)* `keep_structure` nicht, solange ein Beispielhaushalt geladen ist: `409` `errors.household.sampleKeep` mit `detail.alternative: "leave"`, vor dem Wort, ohne Snapshot (das Haus bliebe ein Beispiel; der Weg zum eigenen Haus ist `POST /api/demo/leave`) |
| `confirm` | das Wort, das die Oberfläche anzeigt, in der Sprache der Anfrage (`household.reset.confirmWord`: `NEU`, `NEW`, `NOUVEAU`, `NUOVO`, `NUEVO`, `NOVO`, `NIEUW`); Groß- und Kleinschreibung und Leerraum am Rand zählen nicht. Ein anderes Wort: `422` `errors.household.confirmWrong` mit `detail.word` |

```json
{ "mode": "empty", "snapshot": "pre-reset-2026-11-28_101500.json", "setup_pending": true }
```

**`empty`** leert jeden Topf der Sicherung (`BackupService::TOP_POTS`, `UTILITY_POTS`), auch die Viertelstundenreihen
samt Dateien. Die Einstellungen beginnen wie nach dem Erststart mit dem Profil des Landes; es bleiben Sprache, Land,
Währung, Zeitzone, Einheit des Brennwerts, der Hinweis auf neue Versionen, die Nutzungsstufe, das Abzeichen der
Installation und alle Einstellungen für Zugänge und Verbindungen (`HouseholdService::KEEP_SETTINGS`: die Einstellungen
der Verwalter ohne den Standort und, seit v3.14.0, ohne die Antworten der Einrichtung, `setup_*`). `setup_pending` wird
`true`, die Einrichtung beginnt neu. Unberührt bleiben Personen
mit Zugang (ihre Nummern laufen weiter), Anmeldung, API-Schlüssel und Token (`auth.json`), die Kennung der
Installation, Geheimnisse, Snapshots und Protokolle; Personen ohne Zugang gehören zum Haushalt und gehen mit.

**`keep_structure`** behält die Stammdaten und löscht die Werte, Topf für Topf (`HouseholdService::STRUCTURE_TOP`,
`STRUCTURE_UTILITY`; ein neuer Topf braucht dort einen Eintrag, sonst ist ein Test rot):

| Topf | | Grund |
|---|---|---|
| `temperatures` | bleibt | Wetter am Standort, kein Wert des Haushalts; der Standort bleibt |
| `settings` | bleibt | Stammdaten des Haushalts: Standort, Gebäude, Stichtage, Faktoren |
| `reminders` | bleibt | Termine und Wartung gehören zum Haus |
| `recommendations_dismissed` | leer | ausgeblendete Hinweise zu den alten Werten |
| `attachments` | ohne Werte | Belege an Verträgen und im Posteingang bleiben; die an gelöschten Werten (Ablesung, Zeitraum, Rechnung, Abrechnung, Verlauf) verlieren ihren Verweis und bleiben *(v3.15.0)* unter „Dokumente“ ohne Bezug, *(v3.15.1)* auch Fotos von Rechnungen; nur Fotos von Ablesungen und Zeiträumen gehen nach 24 Stunden |
| `tenancies` | bleibt | Mietverhältnis |
| `tenancy_statements` | leer | Nebenkostenabrechnungen sind Werte |
| `market_prices` | bleibt | Börsenpreise je Monat, kein Wert des Haushalts |
| `ev_sessions` | leer | Ladevorgänge |
| `intervals` | ohne Werte | Reihen der Zähler und ihre Stützwerte gehen, Börsenpreise je Viertelstunde bleiben |
| `activity` | leer | Verlauf erledigter Hinweise zu den alten Werten |
| `people` | bleibt | Personen im Haushalt |
| `inbox` | bleibt | Dokumente sind die Unterlagen des Haushalts (oft das einzige Exemplar) und bleiben, wie sie sind |
| `feed_in_payouts` | leer | Auszahlungen der Einspeisung |
| `ingest_held` | leer | *(v3.14.0)* Stände aus Home Assistant, die im Beispielhaushalt auf das eigene Haus warten (dort geht dieser Weg nicht) |
| `meters` | ohne Werte | Zähler samt Geräten, Gruppe, Tank (Größe, Anfangsbestand) und Zäsuren; die Peilstände (`tank_levels`) gehen |
| `readings` | leer | Ablesungen |
| `contracts` | bleibt | Verträge vollständig, mit Preisen, Abschlägen, Boni und Sonderzahlungen |
| `deliveries` | leer | Lieferungen |
| `meter_groups` | bleibt | Gruppen |
| `periods` | leer | Verbrauch je Zeitraum |
| `bills` | leer | Versorgerrechnungen (das Dokument bleibt im Posteingang) |

**Offene Vorschläge der KI** gehen auf beiden Wegen (Status `discarded`, `apply_proposal` meldet danach
`errors.mcp.proposal.discarded`); das Protokoll der KI bleibt. *(v3.15.0)* Auch bei `keep_structure`: Ein Vorschlag ist
ein Wert zum alten Stand und schrieb beim Übernehmen in den geleerten Zähler (bis v3.14 galt er weiter).

**Zähler samt Daten löschen.** `GET /api/utility/{u}/meters/{id}/dependents` nennt, was an einem Zähler hängt, als
Anzahl je Art; `DELETE /api/utility/{u}/meters/{id}?with_data=1` löscht ihn **samt diesen Daten**, nach einem Snapshot
(`pre-delete-…`, Anlass `delete`; ohne ihn `409` `errors.household.snapshotFailed`, nichts gelöscht). Ein
**Elternzähler mit Unterzählern bleibt gesperrt** (`400` `errors.meter.isParent`, dieselbe Meldung wie ohne
`with_data`): Die Unterzähler verlören ihren Bezug. Ohne `with_data` bleibt `DELETE` wie bisher (`400`, solange etwas
daran hängt). Belege an gelöschten Ablesungen, Zeiträumen, Rechnungen und Verträgen verlieren ihren Verweis und bleiben
*(v3.15.0)* unter „Dokumente“ ohne Bezug, *(v3.15.1)* auch Fotos von Rechnungen und Verträgen; nur Fotos von Ablesungen und
Zeiträumen gehen nach 24 Stunden. Termine am Zähler bleiben, wie beim Löschen ohne Daten. **Nur Verwalter**
(`with_data`; ein Mitglied bekommt `403` `errors.auth.adminOnly`, ohne Daten löscht es weiter).

**Verweise anderer Datensätze gehen mit**, auf beiden Wegen (mit und ohne `with_data`): ein Abzugszähler oder eigener
Abwasserzähler im Wasservertrag eines anderen Zählers (war es der letzte, rechnet Schmutzwasser danach nach der
Trinkwassermenge, `basis: trinkwasser`), der Stromzähler der Wärmepumpe an einem Wärmemengenzähler, die Kaskade einer
Einspeisung, der Zähler eines Mietverhältnisses. Die Gruppe verliert den Zähler mit ihm. `references` nennt jede Stelle
vorher, die Oberfläche mit ihrer Folge.

```json
{ "utility": "strom", "meter_id": "m_strom_…",
  "counts": { "readings": 41, "deliveries": 0, "contracts": 2, "periods": 0, "bills": 1, "sub_meters": 0,
              "interval_series": 1, "ev_sessions": 0, "feed_in_payouts": 0 },
  "total": 45, "blocked": true, "deletable_with_data": true,
  "references": [{ "kind": "heat_pump", "utility": "waerme", "meter_id": "m_waerme_…", "meter": "Wärmemengenzähler" }] }
```

`blocked`: Ein Löschen ohne `with_data` würde abgewiesen (Ablesungen, Lieferungen, Verträge, Zeiträume, Rechnungen
oder Unterzähler). `deletable_with_data`: falsch bei Unterzählern. `total`: alles, was mitginge. `references`
*(v3.14.0)*: je Verweis `kind` (`deduction`, `separate`, `group`, `heat_pump`, `cascade`, `tenancy`) und wo er steht
(`meter`/`meter_id`, `contract`/`contract_id`, `group`/`group_id`, `tenancy`/`tenancy_id` und `role`); `last` bei
`deduction` und `group`: kein anderer Zähler bleibt. Die Antwort von
`DELETE …?with_data=1`: `{"deleted": true, "snapshot": "pre-delete-…", "removed": {…}}` mit den Zahlen von vorher
(ohne `sub_meters`).

### Umzug aus einer anderen App *(v3.14.0)*

`POST /api/household/import-csv[?dry_run=1]` übernimmt die Stände mehrerer Zähler aus einer Datei
**zusätzlich** in den Haushalt, in vorhandene oder neue Zähler. Nur Verwalter, auch der Trockenlauf.
Für alle Arten mit Zählerständen, nicht für Heizöl, Pellets und Zähler mit Verbrauch je Zeitraum.
**Verträge entstehen keine.** Körper JSON:

```json
{ "csv": "Datum;Strom;Wasser\n01.03.2026;1000,5;50,1\n…",
  "mapping": { "form": "wide", "skip_rows": 1, "date_col": 0, "value_cols": [1, 2] },
  "series": [ { "key": "Strom", "utility": "strom", "meter_id": "m_strom_…" },
              { "key": "Wasser", "utility": "wasser", "name": "Garten", "unit_factor": 1 } ] }
```

| Feld | Bedeutung |
|---|---|
| `preset` | `home_assistant`: Verlauf aus Home Assistant (CSV-Download), Spalten fest `entity_id,state,last_changed`, Zeit in UTC, Tag in der Zeitzone der Installation; `mapping` entfällt |
| `mapping.form` | `long`: eine Zeile je Stand, `meter_col` nennt den Zähler, `value_col` den Wert. `wide`: eine Spalte je Zähler (`value_cols`), die Namen aus der Kopfzeile |
| übrige `mapping` | wie beim [Zeitreihen-Import](#zeitreihe-importieren-v310): `delimiter`, `skip_rows`, `date_col`, `time_col`, `tz`, `value_kind` (hier Standard `counter`), `unit_factor`, `interval_stamp` |
| `mapping.field_cols` | *(v3.15.0)* Merker der Ablesung aus Spalten, als Objekt Feld → Spalte (ab 0): `note`, `price_cents`, `is_estimated`, `is_future`, `is_billing_only`, `is_verified`, `reported_on`. Nur lange Form mit `counter`, keine Spalte doppelt; sonst `errors.import.mappingInvalid`. Die Vorlage der eigenen Ablesungsdatei belegt es vor ([Format erkennen](#format-erkennen-v3150)) |
| `series[]` | je Reihe der Datei (`key`: Wert der Zählerspalte bzw. Name der Spalte): `utility` und `meter_id` (vorhandener Zähler), `utility` und `name` (neuer Zähler, eingebaut am ersten gültigen Tag der Reihe) oder `skip: true`; dazu `unit_factor` und bei `consumption` `start_counter` |

Je Tag bleibt ein Wert: bei `consumption` die Summe, bei Ständen der mit dem spätesten Stempel des Ortstags
(*(v3.15.0)* auch in einer Datei mit der neuesten Zeile zuerst; bis v3.14 die letzte Zeile). *(v3.15.0)* **Mit
`preset: home_assistant` ist es der Stand um 0 Uhr:** der späteste bis zur Mitternacht zu Beginn des Tags. Ein
Stand an einem Tag, für den schon einer gespeichert ist, ersetzt ihn (wie der CSV-Import); seine Notiz
bleibt. Derselbe Wert wird nicht geschrieben (`unchanged`), der gespeicherte Stand bleibt mit Notiz,
„geschätzt“ und Herkunft. <!-- doc-claim: moved-readings-source -->Umgezogene
Stände tragen `source: "csv"`, *(v3.15.0, GitHub #118)* auch ein ersetzter Stand (bis v3.14 behielt er seine Herkunft,
etwa `ingest`); die Hinweise zu Ständen aus Home Assistant (`reading_stale`,
`reading_catchup`) gelten ihnen nicht.<!-- /doc-claim --> Beim Verlauf aus Home Assistant fallen Zustände ohne Zahl
(`unavailable`, `unknown`) heraus und stehen gezählt in `not_countable`; ein Stand genau um 00:00
Ortszeit gehört zu dem Tag, der dann beginnt (bis v3.14 zum Vortag).

**Trockenlauf** (`?dry_run=1`): liest nur. Je Reihe `status` (`ok`, `unassigned` mit `suggestion`,
`skip`, `empty`, `anchor_missing`), `rows_read`, `not_countable` (`{total, states}`), `days`, `from`,
`to`, `target`, `readings`, `new`, `overwrite`, `same`, `flagged`, `invalid` und `rows`: die Zeilen mit
Rückfrage oder Ersetzen <!-- doc-claim: household-import-limits -->(höchstens 200 je Reihe, der Rest
in `more_rows`). Jede Zeile wird beurteilt, als wären die früheren Zeilen der Datei schon gespeichert,
mit derselben Regel wie beim Eintragen (`issues`: `lower`, `jump`, `magnitude`, `higher_than_next`,
`future`), ohne Grenze der Zahl der Abstände und auch für einen leeren oder neuen Zähler. Bei Heizarten
gilt die Erwartung nach dem Wetter; ihre Vorgeschichte wächst je 365 Tage der Datei nach. Eine Datei
nennt höchstens 50 Zähler<!-- /doc-claim -->. Dazu `totals`, `skipped`, `errors` (bis zu zwanzig) und
`not_countable` über alle Reihen.

*(v3.14.0)* `invalid` zählt die Zeilen, die das Speichern nicht annimmt, je mit einer Meldung in
`errors`: ein Tag außerhalb der Jahre 1900 bis 2100 mit dem Text von `errors.common.dateOutOfRange`
(bis v3.13 „ungültiger Zählerstand“), sonst ein Stand, der keine Zahl ab 0 ist
(`errors.reading.counterInvalid`). `from` und `to` sind der Zeitraum der übernommenen Stände. Bleibt in
einer Reihe keine gültige Zeile, ist ihr Status `empty`: Sie zählt nicht in `meters_new`, und das
Übernehmen legt für sie keinen Zähler an (bis v3.13 entstand ein leerer Zähler). Beim Übernehmen stehen
die verworfenen Zeilen in `skipped` und `errors` der Reihe; ein neuer Zähler ist am ersten gültigen Tag
eingebaut.

**Übernehmen** (ohne `dry_run`): Jede Reihe braucht eine Zuordnung (sonst `400`
`errors.import.seriesUnassigned`). Vorher legt der Server eine Sicherung `pre-import-…` an (Anlass
`import`), dann schreibt er alle Zähler in einem Schritt und trägt den Umzug in den Verlauf ein
(`subject.kind` `household_import`, `ref.snapshot`). Antwort: `{snapshot, activity_id, series:
[{key, utility, meter_id, name, created, imported, overwritten, unchanged, skipped, errors}], totals}`.

Fehler: `400` `errors.import.haHeader` (kein Verlauf aus Home Assistant), `errors.import.mappingInvalid`,
`errors.import.tooManySeries`, `errors.import.seriesSameMeter`, `errors.import.notCounterMeter`,
`errors.import.anchorMissing`, `errors.import.noRows`, *(v3.15.0)* `errors.import.onlyToday` (Verlauf aus Home
Assistant nur mit Werten von heute; sie bilden den Stand von morgen); `404` für einen unbekannten Zähler. Schritt für
Schritt: [Umzug aus einer anderen App](../anleitungen/umzug.md).

*(v3.15.0)* **Mehrere Zeilen in einer Zelle:** Der Umzug liest Datensätze, nicht Zeilen. Eine Zelle in
Anführungszeichen darf über mehrere Zeilen gehen (etwa eine Notiz des eigenen Exports); sie gehört zu ihrem Datensatz.
Bis v3.14 wurde jede Folgezeile eine unlesbare Zeile und in der langen Form eine eigene Reihe. Nummern der Zeilen in
`errors` und `skip_rows` zählen weiter Zeilen der Datei.

*(v3.15.0)* **Merker aus Spalten** (`mapping.field_cols`): Je Tag kommen die Merker der Zeile mit, deren Stand der
Tag nimmt (späteste Uhrzeit), nach den Regeln des CSV-Imports am Zähler: Notiz ohne das Schutz-Apostroph des Exports,
Preis eine Zahl ab 0 (leer: kein Preis), Wahrheitswerte ja/nein, `reported_on` ein Tag (leer: nicht gemeldet),
*(v3.15.0)* `time_of_day` eine Uhrzeit `HH:MM` (leer: keine; eine unlesbare lässt die App weg). Eine
Zeile mit unlesbarem Merker zählt unter `invalid` mit Zeile und Grund in `errors`. `is_future` ja hält einen Stand
vorgemerkt, auch wenn sein Tag vorbei ist (er zählt nicht im Verbrauch und ist in der Vorschau kein voriger Stand). Der
Trockenlauf nennt je Reihe `flags` (Feld → Zahl der Stände mit Merker: Text nicht leer, Preis gesetzt, ja) und dasselbe
gesamt in `totals.flags`; beide nur mit `field_cols`. Derselbe Stand an einem Tag, für den schon einer gespeichert ist,
bleibt mit seinen Merkern; eine leere Notiz der Datei lässt die gespeicherte stehen.

*(v3.15.0)* **Vorschlag nach dem Namen:** `suggestion` nennt einen Zähler, dessen `external_id` der Schlüssel ist, oder
nach dem Namen nur einen Zähler, der als einziger so heißt. Bis v3.14 kam bei mehreren gleichnamigen Zählern der erste
in der Reihenfolge der Arten (etwa Gas für eine Datei mit Strom).

#### Format erkennen *(v3.15.0)*

`POST /api/household/import-format` mit `{csv}` (der Anfang der Datei genügt; die App liest höchstens die ersten 64
Datensätze) erkennt ein bekanntes Format an seinem Kopf: Trennzeichen, die Zeilen vor der Kopfzeile (je ein Muster),
die Kopfzeile wörtlich und die erste Datenzeile (so viele Zellen wie der Kopf, das Datum im Muster der Vorlage und
lesbar wie im Umzug, der Wert eine Zahl). Antwort `{format: null}` oder:

```json
{ "format": { "id": "own-readings-csv1-13", "name": "Ablesungen aus dem Energietracker (CSV-Format 1)",
              "mapping": { "delimiter": ";", "skip_rows": 1, "form": "long", "date_col": 3, "time_col": null,
                           "meter_col": 1, "value_col": 4, "value_kind": "counter", "interval_stamp": "start",
                           "field_cols": { "price_cents": 5, "note": 6, "is_estimated": 7, "is_future": 8,
                                           "is_billing_only": 9, "reported_on": 10, "is_verified": 11,
                                           "time_of_day": 12 } },
              "evidence": { "from": "3.15.0", "until": null, "checked": "2026-12-10" } } }
```

Die Route schreibt nichts und wendet nichts an: Der Dialog belegt mit `mapping` seine Zuordnung vor und schickt sie mit
dem Umzug (`POST /api/household/import-csv`). `name` steht in der Sprache der Anfrage. `evidence` nennt die Versionen,
von und bis zu denen eine echte Exportdatei die Vorlage belegt (`until` `null`: bis zu dieser Version), und den Tag
der Prüfung. Die Liste der Formate steht in der [Anleitung](../anleitungen/umzug.md#erkannte-formate-v3150). Nur
Verwalter wie der Umzug; auch ohne Schreibrecht im Datenordner. Fehler: `400` bei einer leeren Datei
(`errors.import.emptyCsv` als Text) oder `csv`, das kein Text ist (`errors.common.textExpected`).

### `GET /api/utility/{u}/meters/{id}/tariff-switch` — Prognosegüte *(v2.8.0 erweitert)*

Der Block `forecast` (Güte der Verbrauchsannahme) trägt zusätzlich
`warnings` und `hdd_source` wie die Prognose und `annual_band` (= `annual`
der Prognose): Die Wechselentscheidung zeigt, wie weit der Jahresverbrauch je
nach Winter schwanken kann.

### Ablesungen: `is_suspect`, `source` *(v2.6.0, additiv)*

Zwei optionale Felder an einer Ablesung — nur vorhanden, wenn gesetzt:

- `source`: `ingest` (Home Assistant) oder `csv` (CSV-Import). Grundlage von
  `last_ingest` in `/api/health`. *(v3.15.0, GitHub #118)* Ersetzt ein CSV-Import oder
  ein [Umzug](#umzug-aus-einer-anderen-app-v3140) den Wert eines gespeicherten Stands,
  trägt er danach `csv`; bis v3.14 behielt er seine alte Herkunft. Derselbe Wert
  ändert sie nicht.
- `is_suspect: true`: Der Ingest hat einen fallenden Stand auf demselben Gerät
  erhalten. Die Ablesung wird trotzdem gespeichert (201), zählt aber erst nach
  Bestätigung. `PATCH` mit `is_suspect: false` bestätigt, ein korrigierter
  `counter` klärt den Verdacht ebenfalls.
  *(v3.14.0)* Verglichen wird mit der letzten nicht verdächtigen Ablesung
  **bis einschließlich** zum Tag des Stands: Ein zweiter Push am selben Tag mit
  einem kleineren Stand ist ein Verdacht wie bei einem Vortag (bis v3.13 nur
  Vortage), die Antwort nennt dann diese Ablesung als `previous`. Mit `timestamp`
  zählt auch der letzte angenommene Stand mit Zeitstempel als voriger Stand,
  wenn er zum selben Gerät gehört und vom selben Tag oder höchstens sechs
  Stunden alt ist. Ein Überlauf mit gepflegter Stellenzahl bleibt kein Verdacht.
  Folge: Eine Korrektur nach unten per zweitem Push am selben Tag ist zunächst
  ein Verdacht. Ohne `timestamp` gilt sie, sobald derselbe Stand noch einmal
  kommt: Der Verdacht hat den Stand des Tags ersetzt, verglichen wird dann mit
  dem Vortag. Mit `timestamp` bleibt sie bis zum Ende des Tags ein Verdacht.

### Ablesungen: `client_ref`, `attachment_id` *(v3.1.0, additiv)*

Zwei weitere optionale Felder, ebenfalls nur vorhanden, wenn gesetzt:

- `client_ref` — Kennung der Erfassung, vom Client gewählt: 8–64 Zeichen aus
  `A–Z`, `a–z`, `0–9`, `-` und *(v3.13.0)* `_` (die Oberfläche nimmt eine UUID). Gibt es am
  selben Zähler schon einen Stand mit derselben `client_ref`, legt
  `POST …/readings` keinen zweiten an, sondern antwortet **`200`** mit dem
  vorhandenen Stand und `duplicate: true`; sonst `201` wie bisher. So darf ein
  Client nach einem Zeitlimit gefahrlos erneut senden — die
  Offline-Warteschlange der Oberfläche tut genau das. Falsches Format → `400`
  `errors.reading.clientRefInvalid`.
- `attachment_id` — Foto des Zählerstands ([Belege](#belege-und-texterkennung-v310)).
  Der Beleg muss existieren und `kind: reading_photo` haben, sonst `400`
  `errors.attachment.notFound` bzw. `errors.attachment.wrongKind`. `PATCH` mit
  einer anderen ID ersetzt das Foto, mit `null` löst es. Ein gelöstes Foto —
  auch das einer gelöschten Ablesung — bleibt *(v3.15.0)* unter „Dokumente“ ohne
  Bezug, bis jemand es löscht.

```jsonc
// POST /api/utility/strom/readings
{ "meter_id": "m_strom_main", "date": "2026-10-07", "counter": 48212.3,
  "client_ref": "7d0f6c1e-2b8a-4c55-9e3d-0a1b2c3d4e5f",
  "attachment_id": "att_5f0c2a9e81d34b67" }
```

### Ablesungen: `previous` *(v3.14.0, additiv)*

`POST …/readings` nimmt freiwillig **`previous {date, counter}`**: einen früheren Stand desselben Zählers, etwa den von
der letzten Rechnung, gespeichert **mit** dem Stand (beide oder keiner). Die Seite „Zählerstände“ schickt ihn mit dem
ersten Stand eines Zählers; so gibt es am ersten Tag Verbrauch.

- `previous.date` muss **vor** `date` liegen, sonst `400` `errors.reading.previousNotEarlier`; ohne Datum oder Stand
  `400` `errors.reading.previousInvalid`. Datum und Stand prüft die App wie bei jedem Stand (Eingabebereich, Zahl).
- Die Antwort ist der Stand mit dem früheren unter `previous` (mit `id`). Eine Wiederholung mit derselben `client_ref`
  antwortet `200` mit `duplicate: true` und legt auch den früheren nicht noch einmal an.

```jsonc
// POST /api/utility/strom/readings
{ "meter_id": "m_strom_main", "date": "2026-12-03", "counter": 12345,
  "previous": { "date": "2025-12-03", "counter": 9845 } }
```

### Ablesungen: `is_verified`, `is_billing_only` *(v3.9.0, additiv)*

Zwei Merker der [Prüfung der Zwischenablesungen](#zwischenablesung-prüfen-v390),
nur gespeichert, wenn gesetzt (`PATCH` mit `false` entfernt sie):

- `is_verified: true` — „Stand ist richtig“: Die Prüfung fragt bei keinem Block mit
  diesem Stand wieder. Wer `counter` oder `date` ändert, hebt die Bestätigung auf
  (auch ein CSV-Import mit anderem Stand am selben Tag).
- `is_billing_only: true` — „nur für die Abrechnung“: Rechnung prüfen,
  Abrechnungsjahr, Kosten und Saldo rechnen weiter mit dem Stand; Monatswerte,
  Heizmodell und Prognose überspringen ihn. Der Verbrauch von der Ablesung davor
  bis zur nächsten ohne Merker wird nach dem Wetter verteilt (`bridged`). Ohne
  Ablesung danach (oder über einen Zählertausch) bleibt der Stand in den
  Monatswerten. Auch beim Anlegen (`POST …/readings`). *(v3.15.1, #152)* Steht am
  selben Tag ein eigener Stand daneben, rechnen die Monatswerte mit ihm (ohne
  `bridged`), `billed_kwh` bzw. `billed_m3` nennt die Menge nach dem Stand der Abrechnung.

*(v3.15.1, #152)* `POST …/readings` und `PATCH` lassen weiter zwei Stände an einem Tag
zu. In jeder Rechnung zählt dann der zuletzt angelegte (am Tag eines Zählertauschs je
Gerät); bis v3.15.0 fehlte der Verbrauch zwischen beiden.

### Ablesungen: `time_of_day` *(v3.15.0)*

Optional, nur gespeichert, wenn gesetzt: die Uhrzeit des Werts als `HH:MM` in der Zeitzone der Installation (`00:00` bis
`23:59`). Der Ingest schreibt sie beim [Push um Mitternacht](#stand-um-mitternacht-day-midnight-v3150); eine Uhrzeit ab
22:00 gehört dort zum Abend vor `date`. Auch beim Anlegen und per `PATCH` (leer entfernt sie); anderes ist `400`
`errors.common.valueInvalid`. Wer `counter` oder `date` ändert, nimmt sie weg, ebenso ein CSV-Import, ein Umzug und ein
Push ohne `day` mit anderem Stand. In der Sicherung mit der Regel `time` (Fund `time:time_of_day`). Im CSV-Export der
Ablesungen die Spalte `Uhrzeit` *(v3.15.0)*; der CSV-Import und der Umzug der eigenen Datei lesen sie wieder ein und setzen
sie dann auch bei einem anderen Stand. Die Uhrzeit wählt nur zwischen Pushes derselben Nacht.

### Ablesungen: `edited` *(v3.15.0, additiv)*

Optional, nur gespeichert, wenn gesetzt, nur an Ständen aus Home Assistant (`source: ingest`): `edited: true` heißt, eine
Person hat den Stand angefasst: `counter`, `date`, `note`, `price_cents`, `is_estimated`, `meter_id`, `reported_on`,
`attachment_id` (Foto setzen, ersetzen oder entfernen), `time_of_day` oder `is_suspect` geändert (`PATCH …/readings/{id}`
ohne `source`, auch über den Posteingang). Ein unverändert gespeicherter Dialog und der Ingest selbst setzen den Merker
nicht. Er bleibt, auch wenn Home Assistant am selben Tag noch einmal einen Wert schickt. Ein solcher Stand ist ein
eigener Stand: [Stehende Stände entfernen](#stehende-stände-entfernen-v3140) löscht ihn nicht, ebenso wenig einen mit
„Stand ist richtig“ (`is_verified`) oder „Nur für die Abrechnung“ (`is_billing_only`); diese beiden liest die App
direkt, `PATCH` mit `false` nimmt sie zurück. Ersetzt ein CSV-Import oder ein Umzug den Wert, fällt der Merker mit der Herkunft weg. In der Sicherung
mit der Regel `bool` (Fund `bool:edited`); nicht im CSV, wie `source`.

### Zähler: `role`, `capture` *(v3.1.0, additiv)*

Zwei optionale Felder am Zähler, beim Anlegen und per `PATCH …/meters/{id}`.

**`role`** — wofür der Zähler steht. Die erste Rolle je Art ist der Standard
und wird **nicht gespeichert** (fehlt = Standard); `null` oder leer setzt auf
den Standard zurück. Die Liste je Art steht in `GET /api/utilities` unter
`meter_roles` (fehlt bei Arten ohne Rollen).

| Art | Rollen (Standard zuerst) | Wirkung |
|---|---|---|
| `gas` | `heating`, `hot_water` *(v3.15.0)* | `hot_water`: Heizmodell ohne Heizanteil (`heat_adjusted` = gemessen, `heat_adjusted_basis` `hot_water`), kein Heizgrenze-Vorschlag, keine Heizkurve (`regressions` leer), Prognose ohne `heat_model`, Werkstatt `profile.hot_water_only`; zählt in Summen. Bis v3.14 hatte Gas keine Rollen (`role` war `null`), seitdem `heating` für jeden Gaszähler ohne Angabe |
| `strom` | `household`, `heat_pump`, `ev_charger` | `heat_pump` zählt in der Effizienzkennzahl als Heizenergie |
| `wasser` | `cold`, `warm`, `garden` | `warm` bekommt `dhw_kwh` je Monat (Warmwasser-Wärme) |
| `pv_erzeugung` | `generation`, `battery_charge`, `battery_discharge` | Speicher-Ladung und -Entladung als eigene Zähler |
| `waerme` | `consumption`, `heat_pump_output` | nur `consumption` zählt in der Effizienzkennzahl; die Wärmemenge einer Wärmepumpe stünde sonst neben ihrem Strom doppelt |

Andere Arten haben keine Rollen. Eine unbekannte Rolle — oder eine Rolle bei
einer Art ohne Rollen — ergibt `400` `errors.meter.roleInvalid`. Beim Strom
bleibt das ältere Feld `heat_source` (v2.10.0) gleichlaufend: `role:
"heat_pump"` setzt `heat_source: true`, jede andere Rolle entfernt es, und
`heat_source: true` ohne `role` setzt die Rolle `heat_pump`. Ältere Versionen
erkennen die Wärmepumpe so weiter.

Zähler mit den Rollen `battery_charge`, `battery_discharge` und
`heat_pump_output` zählen in den **Summen ihrer Art nicht mit** — wie
Subzähler: nicht in Monatsübersicht der Art, Dashboard, CSV-Monatsübersicht,
PDF, Effizienz, PV-Bilanz und CO₂. Sie messen Energie, die nicht Verbrauch bzw.
Erzeugung der Art ist, und dienen eigenen Kennzahlen.

**`capture`** — die Erfassungsart: `counter` (Zählerstände, Standard, wird
nicht gespeichert) oder `period` (Verbrauch je Zeitraum,
[s. u.](#verbrauch-je-zeitraum-v310)). `period` gibt es nur bei Arten mit
Zählerständen, nicht bei Heizöl und Pellets; ein anderer Wert → `400`
`errors.meter.captureInvalid`. Wechseln lässt sich die Art nur, solange der
Zähler keine Daten der bisherigen Art hat (Ablesungen bzw. Zeiträume), sonst
`400` `errors.meter.captureLocked`.

### Zähler: `malo_id`, `melo_id` *(v3.1.0, additiv)*

Zwei optionale Felder für den Lieferantenwechsel, beim Anlegen und per
`PATCH …/meters/{id}`; nur vorhanden, wenn gesetzt. Leerzeichen werden
entfernt, ein leerer Wert löscht das Feld.

| Feld | Form | Fehler (`400`) |
|---|---|---|
| `malo_id` | Marktlokations-ID: 11 Ziffern, die erste nicht 0, die letzte eine Prüfziffer nach BDEW — Ziffern an ungerader Stelle (1., 3., … 9.) einfach, an gerader Stelle (2., … 10.) doppelt summieren; die Prüfziffer ergänzt die Summe zur nächsten Zehn. Beispiel (synthetisch): `51234567895` | `errors.meter.maloInvalid` |
| `melo_id` | Messlokations-ID: 33 Zeichen, `DE` und 31 Ziffern oder Großbuchstaben; Kleinbuchstaben werden groß geschrieben | `errors.meter.meloInvalid` |

Die Oberfläche bietet beide Felder im Zählerdialog an (nicht bei Heizöl und
Pellets); die Wechselentscheidung zeigt die MaLo-ID unter „Für den Wechsel
bereithalten“.

### Zähler: `digits` *(v2.6.0, additiv)*

Stellen des Zählwerks vor dem Komma (3–12) je Gerät. Beim Anlegen als
Einzelfeld `digits` oder im Gerät; `PATCH …/meters/{id}` mit `digits` setzt es
am eingebauten Gerät (`null`/leer entfernt es); `replace-device` übernimmt es
auf das neue Gerät, sofern nicht anders angegeben. Ungültig → 400
`errors.meter.digitsInvalid`.

Seit v2.6.0 werden auch die bis v2.5.3 in `docs/API.md` beschriebenen
Körper angenommen: beim Anlegen ein Objekt `device {serial, installed_on,
initial_counter}`, beim Zählertausch `removed_on`, `final_counter` und
`new_device {serial, installed_on, initial_counter}`. Die aktuellen Namen
haben Vorrang.

### Zähler: `obis` *(v3.9.0, additiv)*

Zählwerk des Zählers als OBIS-Kennzahl, etwa `1.8.0` (Bezug), `1.8.1` (Bezug
HT), `1.8.2` (Bezug NT), `2.8.0` (Einspeisung), auch mit Präfix (`1-0:1.8.1`)
und Rest (`*255`). Optional, beim Anlegen und mit `PATCH …/meters/{id}`; leer
entfernt das Feld. Gespeichert wird die Eingabe ohne Leerzeichen; verglichen
wird die Form `C.D.E` (`1-0:1.8.1*255` ist `1.8.1`). Ungültig → 400
`errors.meter.obisInvalid`. Ein Zähler mit mehreren Zählwerken ist je Zählwerk
ein Zähler mit derselben Gerätenummer (`serial`).

- **Home Assistant** (`POST /api/ingest`): Findet `meter` weder Alias noch ID,
  gilt es zusammen mit `obis` als Gerätenummer: genau der Zähler der Art,
  dessen eingebautes Gerät diese Nummer trägt und dessen Zählwerk passt.
- **Posteingang:** Einträge von `meter_readings` tragen dazu `obis` und
  `register` (Bezeichnung wie „HT“, „Einspeisung“; Hilfsfelder, `schema_version`
  5). Steht dieselbe Zählernummer mit mehreren Zählwerken auf der Rechnung,
  landet jeder Stand am Zähler mit diesem Zählwerk (Kennzahl am Zähler, sonst
  sein Name); ein Einspeise-Zählwerk auf der Stromrechnung bei der
  PV-Einspeisung (Vorschlag mit `utility`). Ohne eindeutige Zuordnung kommt kein
  Vorschlag aus diesen Einträgen.

### Zähler: `stale_alert` *(v3.15.0, additiv)*

Schalter „Hinweis bei stehendem Stand“: Meldet die App für diesen Zähler „Stand
aus Home Assistant steht“ (Agenda-Art `reading_stale`) und den Hinweis nach der
Lücke (`reading_catchup`)? <!-- doc-claim: stale-alert-roles -->**Fehlt das Feld,
gilt die Vorgabe der Rolle: aus bei PV-Einspeisung, Speicher (`battery_charge`,
`battery_discharge`), Wallbox (`ev_charger`) und Gartenwasser (`garden`), an bei
allen anderen**<!-- /doc-claim -->. Die Vorgabe steht in `GET /api/utilities`:
`stale_alert: false` an der Art (PV-Einspeisung) und `stale_alert_off_roles`
(Rollen, die zu Recht stehen).

- **Setzen:** beim Anlegen und mit `PATCH …/meters/{id}`, Wahrheitswert nach der
  einen Regel (`true`/`false`, `ja`/`nein`, `1`/`0`, `on`/`off`), Unlesbares →
  400 `errors.common.boolExpected` mit dem Feld. `null` oder leer nimmt den
  Schalter zurück.
- **Gespeichert wird nur eine Abweichung** von der Vorgabe der Rolle, die der
  Zähler nach der Änderung hat: `true` an einer Wallbox bleibt stehen, `true` an
  einem Haushaltszähler fehlt danach (die Vorgabe sagt dasselbe). Ohne das Feld
  in der Anfrage bleibt ein gespeicherter Schalter, auch beim Wechsel der Rolle.
- **Was er nicht ändert:** die Liste „Stehende Stände entfernen“
  (`GET …/standing-readings`) zeigt die Lücken jedes Zählers;
  `last_change_date` und `days_since_change` in `GET /api/summary` bleiben.
  Agenda, Sensor „Zu tun“, `GET /api/todo`, Benachrichtigungen und das
  KI-Werkzeug `get_deadlines` folgen dem Schalter.
- Im Backup Teil des Zählers (Wahrheitswert; ein Text wie `"false"` wird als
  Wahrheitswert eingespielt).

### Messkonzept einrichten *(v3.9.0, F1032)*

Der Assistent „Messkonzept“ ([#40](https://github.com/Bingerminger/energietracker/issues/40))
fragt nach dem Aufbau, nicht nach dem Namen des Messkonzepts (die Namen wechseln
je Netzbetreiber). Körper beider Routen:

| Feld | Werte |
|---|---|
| `concept` | `single` (ein Zähler, mit PV Zweirichtungszähler), `side_by_side` (Gerät mit eigenem Zähler neben dem Hauszähler), `behind` (Gerät als Subzähler hinter dem Hauszähler), `cascade` (vorn misst alles, dahinter der Haushalt, das Gerät ist der Rest) |
| `device` | `heat_pump` oder `ev_charger`; Pflicht außer bei `single` |
| `pv`, `battery` | Einspeisung (`pv_einspeisung`, Zählwerk `2.8.0`) und Erzeugung (`pv_erzeugung`); Speicher mit Ladung und Entladung (Rollen `battery_charge`, `battery_discharge`) |
| `tou` | `none`, `all` (HT/NT an jedem Bezugszähler), `device` (nur am Zähler des Geräts; nicht in der Kaskade: `400` `errors.concept.touCascade`) |
| `slots.<stelle>` | `name`, `serial`, `obis.<zählwerk>` (vorbelegt `1.8.0` bzw. `1.8.1`/`1.8.2`, geprüft wie [`obis`](#zähler-obis-v390-additiv)), `meter_id` bzw. `meter_ids.<zählwerk>` für einen vorhandenen Zähler |
| `contracts.<stelle>` | `provider`, `start`, `ct`, `ct_nt` (HT/NT), `base` und `advance` je Monat; leer bleibt die Stelle ohne Vertrag |

Stellen: `main` (vorn bzw. Hauszähler), `house` (Kaskade: Haushalt), `dev`
(Gerät), `feed`, `feed_house` (seit v3.10.0, Kaskade mit PV: Einspeisezählwerk
von Z2 mit [`cascade_meter_id`](#einspeisung-in-der-kaskade-v3100-additiv);
`gen` bekommt dort die Kennzahl `2.8.0`), `gen`, `bat_in`, `bat_out`. Die
Vorschau nennt je Stelle `cascade` (Stelle, an der das Zählwerk sitzt, sonst
`null`) und je Zähler-Schritt `cascade_ref`. Mit HT/NT wird eine Stelle zu je
einem Zähler pro Zählwerk in einer Gruppe mit Gruppenvertrag und Preis je
Zählwerk; ein Subzähler hängt je Zählwerk am gleichnamigen Zählwerk seines
Elternzählers. Die Kaskade setzt die Rollen nach dem eigenen Verbrauch: vorn
`heat_pump` bzw. `ev_charger` (der Rest), dahinter `household`.

Vorhandene Zähler werden zugeordnet (Rolle, Zählwerk, Eltern, Gruppe), nicht
neu angelegt; ein vorhandenes Zählwerk bleibt. Ein Vertrag entsteht nur, wo das
Ziel heute keinen laufenden oder vereinbarten hat (`skip_contract`). Die
Vorschau listet je Schritt `op` (`activate`, `create_meter`, `update_meter`,
`create_group`, `reuse_group`, `create_contract`, `skip_contract`) und unter
`problems` Hindernisse wie `chain` (ein Zähler mit Subzählern soll selbst
dahinter hängen); `POST /api/metering-concept` lehnt dann mit
`errors.concept.<code>` ab. Weitere Fehler: `errors.concept.field`,
`errors.concept.meterUnknown`, `errors.concept.meterTwice`.

### Verbrauch je Zeitraum *(v3.1.0)*

Die dritte Erfassungsart neben Zählerständen und Lieferungen: Je Zeitraum
steht der Verbrauch selbst — etwa aus der monatlichen Verbrauchsinfo des
Messdienstes (HeizkostenV § 6a), aus Intervallwerten eines Portals oder von
einem Wärmezähler, von dem nur Monatswerte bekannt sind. Gilt für Zähler mit
`capture: "period"` ([s. o.](#zähler-role-capture-v310-additiv)) aller Arten
mit Zählerständen, nicht für Heizöl und Pellets (dort `400`
`errors.common.unknownUtility`). Stabilitätsklasse A (Stammdaten). Hintergrund:
[Heizwärme und Verbrauch je Zeitraum](../verstehen/15-waerme.md).

Ein Zeitraum im Topf `<utility>/periods.json` (Beispielwerte):

```json
{ "id": "p_8f2c41d0a9b3", "meter_id": "m_waerme_1",
  "from": "2026-09-01", "to": "2026-09-30",
  "value": 410.0, "value_unit": "consumption",
  "is_estimated": false, "source": "manual",
  "reference": { "prev_month": 180.0, "prev_year_month": 450.0, "average_user": 390.0 },
  "note": "Verbrauchsinfo September",
  "attachment_id": "att_5f0c2a9e81d34b67",
  "client_ref": "7d0f6c1e-2b8a-4c55-9e3d-0a1b2c3d4e5f" }
```

| Feld | Bedeutung |
|---|---|
| `from`, `to` | erster und letzter Tag, **beide einschließlich** (`JJJJ-MM-TT`). Kein Kalenderdatum → `400` `errors.period.dateInvalid`; Beginn nach Ende → `400` `errors.period.order` |
| `month` | nur beim Schreiben: `JJJJ-MM` als Kurzform für einen ganzen Monat statt `from`/`to` (ungültig → `errors.period.dateInvalid`) |
| `value` | Verbrauch im Zeitraum, Zahl ≥ 0 (als Text auch mit Dezimalkomma), auf drei Nachkommastellen gerundet; sonst `400` `errors.period.valueInvalid` |
| `value_unit` | `consumption` (Standard) = Verbrauchseinheit der Art (kWh, bei Wasser m³) oder `meter` = Zählereinheit. Verschieden sind sie nur bei Gas: `meter` heißt m³, gerechnet mit den datierten Faktoren in kWh; bei `consumption` rechnet die App die m³ zurück (Rechnungsprüfung, CSV). Bei allen anderen Arten wird immer `consumption` gespeichert |
| `is_estimated` | geschätzt (Standard `false`) |
| `source` | `manual` (Standard), `csv` (CSV-Import) oder `import` |
| `reference` | optional, die Vergleichswerte der Verbrauchsinfo: `prev_month` (Vormonat), `prev_year_month` (Vorjahresmonat), `average_user` (Durchschnittsnutzer), je Zahl ≥ 0; ohne Werte `null`. Nur zur Anzeige, sie gehen nicht in die Rechnung ein |
| `note` | höchstens 500 Zeichen |
| `attachment_id` | optional: Beleg zum Zeitraum, etwa die Verbrauchsinfo als PDF ([Belege](#belege-und-texterkennung-v310)); `PATCH` mit einer anderen ID ersetzt ihn, mit `null` löst ihn |
| `client_ref` | wie bei Ablesungen ([s. o.](#ablesungen-client_ref-attachment_id-v310-additiv)): Gibt es am selben Zähler schon einen Zeitraum mit dieser Kennung, antwortet `POST` mit **`200`**, dem vorhandenen Zeitraum und `duplicate: true`; sonst `201`. Falsches Format → `400` `errors.reading.clientRefInvalid` |

**Regeln.**

- `POST` braucht `meter_id` (ohne gilt der Standardzähler der Art). Unbekannter
  Zähler → `404` `errors.common.meterNotFound`; ein Zähler mit Zählerständen →
  `400` `errors.period.meterNotPeriod`.
- Zeiträume desselben Zählers dürfen sich nicht überschneiden, auch nicht an
  einem Tag → `400` `errors.period.overlap`, die Meldung nennt den vorhandenen
  Zeitraum. Lücken dazwischen sind erlaubt.
- `PATCH` ändert nur die mitgeschickten Felder; der Zähler bleibt. Unbekannte
  ID → `404` `errors.period.notFound`, ebenso bei `DELETE` (Antwort
  `{deleted: true}`; ein Beleg wird gelöst und
  bleibt *(v3.15.0)* unter „Dokumente“ ohne Bezug, bis jemand ihn löscht).
- Ein Zähler mit Verbrauch je Zeitraum nimmt **keine Stände** an: `POST
  …/readings` und der Ablesungs-Import antworten `400`
  `errors.reading.periodMeter`, der Ingest `400` `errors.ingest.periodMeter`
  (im Stapel als Ergebniszeile mit diesem `code`).

**Rechnung.** Je Zeitraum eine Tagesrate = `value` ÷ Tage (von `from` bis `to`
einschließlich), tagesgenau auf die Monate verteilt. Lücken bleiben Lücken: Ein
Monat zählt nur die abgedeckten Tage (`days`), wie bei Ständen. Danach läuft
alles wie bei Zählerständen — Monatszeilen, Verträge und Saldo, CSV-Monatsübersicht,
PDF, Prognose, Wetterbereinigung. In der Agenda ist die nächste Erfassung
`alert_days_since_reading` Tage nach dem Ende des letzten Zeitraums fällig.

<!-- doc-claim: period-gaps (PeriodGapBalanceTest) -->
*(v3.14.0)* **Lücken im Saldo nach Kalender:** Tage zwischen zwei Zeiträumen, die kein
Zeitraum abdeckt, schätzt der Saldo wie die Zeit nach dem letzten Zeitraum (Tagesrate
des Modells). Sie zählen als geschätzt (`estimated_cost_to_date`) und gehen so in
`current_balance`, `projected_end_balance`, `balance_path` und die Breite der Schätzung
ein. Keine Lücke ist ein Zeitraum bis D und der nächste ab D + 1. Die Monatszeilen und
der gemessene Saldo (`balance_measured`) bleiben ohne die Lücke. **Ein beendeter Vertrag,**
der vor dem frühesten Zeitraum beginnt, rechnet seinen Saldo ab diesem, wie ab der ersten
Ablesung; endet er vorher, hat er keinen Saldo. **Ebenso ein laufender Vertrag:** Beginnt er
vor dem frühesten Zeitraum, beginnt sein Saldo (`balance_from`) an diesem, wie bei Ständen an
der ersten Ablesung.
<!-- /doc-claim -->

<!-- doc-claim: plan-advances (PeriodPlanAdvancesTest) -->
*(v3.15.0, additiv)* **Abschläge aus dem Plan je Monat ohne Zeitraum:** `GET …/meters/{id}/consumption`
trägt `plan_advances` nur bei einem Zähler mit Verbrauch je Zeitraum (`capture: period`), je Monat
`{ym, advance_eur}`. Es sind die Monate ohne Monatszeile vom ersten Zeitraum bis heute (der Monat von heute
bis einschließlich heute), gerechnet nach dem Plan der Verträge wie in „Rechnung prüfen“ und im Abrechnungsjahr
(ein Vertragswechsel im Monat nach Tagen). Vor dem ersten Zeitraum zählt nichts, wie bei Ständen vor der ersten
Ablesung; nach heute nichts, die Raten sind noch nicht gezahlt. Ein Monat ohne Plan fehlt (etwa nach dem Ende
eines Vertrags ohne Verlängerung), ohne Lücke bis heute ist die Liste leer. Bei Zählern mit Ständen und bei
Gruppen fehlt der Schlüssel. Die Oberfläche zählt die Beträge in der Kachel „Abschläge“ ihres Jahres mit; ein
Jahr ganz ohne Zeitraum bekommt so einen Jahresknopf.
<!-- /doc-claim -->

<!-- doc-claim: estimated-gaps (EstimatedGapsTest) -->
*(v3.14.0, additiv)* **Die Lücken einzeln:** Schätzt ein Vertrag eine Lücke, trägt er im
Vertragsstatus `estimated_gaps`, je Lücke `{from, until, days, energy_cost}`. `from` und
`until` sind der erste und der letzte Tag der Lücke, **beide einschließlich** wie bei einem
Zeitraum (anders als `balance_measured.until`). `days` zählt die Kalendertage, `energy_cost`
die geschätzten Arbeitskosten. Es sind dieselben Tage, die der Saldo schätzt: gekappt auf
seinen Beginn (`balance_from`) und auf heute bzw. das Vertragsende. Ihre Arbeitskosten
stecken in `estimated_cost_to_date`. Ohne Lücke oder ohne Schätzung fehlt das Feld. Die
Saldo-Karte nennt die Lücken in einem eigenen Satz („Darin geschätzt: …“), die Zeile
„Seit …“ zählt sie nicht mit: **gemessener Saldo + Zeile „Seit …“ + Lücken = Saldo heute.**
Dasselbe Feld nennt die KI im Stand eines Vertrags (`get_contracts`, `get_overview`:
`status.estimated_gaps`), `energy_cost` als Betrag mit `basis: estimated`.
<!-- /doc-claim -->

<!-- doc-claim: settle-gaps (PriceMissingDaysBalanceTest) -->
*(v3.14.0, additiv)* **`settle_gaps`:** Rechnet eine Abrechnung mehrere Verträge ab (`settle_today`),
trägt jede ihrer Zeilen die Lücken aller Teile in derselben Form wie `estimated_gaps`, nach `from`
geordnet; die KI ebenso (`status.settle_gaps`). Zeigt die Saldo-Karte die Summe der Abrechnung, nennt sie
diese Lücken im Satz „Darin geschätzt: …“. **Heute erscheint das Feld nicht:** Zähler mit
Verbrauch je Zeitraum haben kein Abrechnungsjahr, ihre Verträge rechnen nie in einer Abrechnung
zusammen. Es ist additiv für den Fall, dass sie eins bekommen.
<!-- /doc-claim -->

**CSV-Import — `POST /api/utility/{u}/meters/{id}/periods/import-csv`.** Die
CSV als roher Body, wie beim Ablesungs-Import. Je Zeile:

```text
monat;wert[;notiz]          Monat als MM.JJJJ, MM/JJJJ oder JJJJ-MM (ganzer Monat)
von;bis;wert[;notiz]        Daten wie beim Ablesungs-Import (ISO oder T.M.JJJJ …)
```

Trenner `;`, Tabulator oder `,`; Kopfzeile optional. Der eigene Export
(`periods.csv`, Format 1 und „local“) lässt sich wieder einlesen: Trägt die
Kopfzeile eine Spalte Zähler-ID, zählen nur die Zeilen dieses Zählers.
Eingelesene Zeiträume haben `source: "csv"` und `value_unit: "consumption"`.
Eine Zeile, die sich mit einem vorhandenen oder einem früheren Zeitraum der
Datei überschneidet, wird **übersprungen und gemeldet**, nicht überschrieben.
Leere Datei → `400` `errors.import.emptyCsv`.

```json
{ "imported": 11, "skipped": 1,
  "errors": [ "Zeile 5: Der Zeitraum überschneidet sich mit einem vorhandenen (2026-03-01 – 2026-03-31)." ] }
```

Zeilenfehler in `errors` (Sprache der Anfrage): `errors.period.csvDate`
(Zeitraum nicht erkannt), `errors.period.csvValue` (Wert keine Zahl oder
negativ), `errors.period.csvLine` (sonst, mit der Meldung — etwa der
Überschneidung). Mit **`?dry_run=1`** wird nichts geschrieben; die Antwort
trägt `imported: 0`, `skipped`, `errors`, `dry_run: true`, `would_import` (so
viele ließen sich einlesen) und `rows` (`[{line, from, to, value, note}]`).

**Export:** `GET /api/export/{u}/periods.csv` — alle Zeiträume der Art,
[CSV-Formate](#csv-formate-v310).

### Mietverhältnis *(v3.1.0)*

Für Mieter, die Heizung und Wasser über die Nebenkosten bezahlen (F1008). Die
App hält fest, was der Vermieter verlangt und abrechnet, und rechnet daraus
eine **Hilfsrechnung** — keine Nebenkostenabrechnung und kein
Abrechnungsprogramm für Vermieter. Die Oberfläche zeigt die Seite (Kosten &
Verträge → Mietverhältnis) nur mit der Einstellung `wohnverhaeltnis: "miete"`;
die Routen antworten unabhängig davon. Stammdaten (Mietverhältnis,
Abrechnungen) Stabilitätsklasse A, das Budget Klasse B. Schritt für Schritt:
[Als Mieter](../anleitungen/mieter.md).

Beträge (`*_eur`) stehen in der Haupteinheit der eingestellten Währung, nicht
umgerechnet. Datierte Listen (`prepayments`, `prices`, `fixed_costs`) gelten je
Eintrag ab `from`; `PATCH` nimmt eine Liste immer **ganz** entgegen und
sortiert sie nach `from`.

**Mietverhältnis** (`tenancies.json`, Beispielwerte):

```json
{ "id": "t_1a2b3c4d5e6f", "label": "Wohnung 2. OG", "landlord": "Beispiel-Verwaltung",
  "start": "2024-04-01", "end": null, "wohnflaeche_m2": 68,
  "co2_own_appliances": false, "co2_restriction": "none",
  "billing_anchor": "01-01",
  "prepayments": [ { "from": "2024-04-01", "heating_eur_month": 70, "operating_eur_month": 50 } ],
  "prices": [ { "from": "2026-01-01", "heat_eur_per_kwh": 0.15, "warm_water_eur_per_m3": 12,
                "cold_water_eur_per_m3": 5, "source": "statement", "statement_id": "s_9e8d7c6b5a40" } ],
  "fixed_costs": [ { "from": "2026-01-01", "label": "Müllabfuhr", "eur_per_year": 180 } ],
  "meter_ids": { "heat": ["m_waerme_1"], "warm_water": ["m_wasser_warm"], "cold_water": ["m_wasser_kalt"] },
  "notes": "" }
```

| Feld | Bedeutung |
|---|---|
| `start`, `end` | Beginn (Pflicht) und Ende (`null` oder leer = läuft); Ende vor Beginn → `400` `errors.tenancy.endBeforeStart` |
| `label`, `landlord`, `notes` | Text, höchstens 120 bzw. 2000 Zeichen |
| `wohnflaeche_m2` | optional, 1–10.000 — Wohnfläche laut Mietvertrag; leer gilt die Einstellung `wohnflaeche_m2`. Grundlage der CO₂-Stufe ([CO₂-Preis und Aufteilung](#co₂-preis-und-aufteilung-v310)) |
| `co2_own_appliances` | *(v3.1.0, H4)* `true`, wenn das Gas auch eigene Geräte wie einen Gasherd versorgt — die Erstattung bei Etagenheizung sinkt auf 95 % (Standard `false`) |
| `co2_restriction` | *(v3.1.0, H4)* öffentlich-rechtliche Vorgaben nach § 9 CO2KostAufG: `none` (Standard), `one` (gegen Sanierung **oder** Heizungstausch — Anteil halbiert), `both` (gegen beides — keine Aufteilung); ein unbekannter Wert wird `none` |
| `billing_anchor` | Beginn des Abrechnungszeitraums als `MM-TT`, Standard `01-01`; kein Kalendertag → `400` `errors.tenancy.anchorInvalid` |
| `assignee_id` | *(v3.11.0, optional)* zuständige Person aus dem Verzeichnis, wie an Zähler und Vertrag ([Zuständig an Zählern und Verträgen](#zuständig-an-zählern-und-verträgen-v370)): fehlt = unverändert, `null` oder leer = niemand, unbekannt → `400` `errors.assignee.unknown`; `assignee_former: true` nach „ehemalige Person“. Die Antworten tragen dazu `assignee`, `assignee_former`, `assignee_deleted`. Nebenkosten- und CO₂-Fristen erben sie ([Agenda](#get-apiagendadays90-v310)); `GET /api/users/{id}/handover` zählt Mietverhältnisse zusätzlich in `tenancies`, beim Löschen einer Person gehen sie mit wie Zähler und Verträge |
| `prepayments` | `{from, heating_eur_month, operating_eur_month}` — Vorauszahlung je Monat für Heizung und Betriebskosten |
| `prices` | `{from, heat_eur_per_kwh?, warm_water_eur_per_m3?, cold_water_eur_per_m3?, source, statement_id?}` — Preise je kWh Wärme, je m³ Warmwasser und je m³ Kaltwasser (einschließlich Abwasser), je 0–1000; `source` `statement` (aus einer Abrechnung) oder `estimate` (Standard). Je Preis gilt der jüngste Eintrag, der ihn trägt |
| `fixed_costs` | `{from, label, eur_per_year}` — pauschale Umlagen (Müll, Hausreinigung, Versicherung …); je Bezeichnung gilt der jüngste Eintrag |
| `meter_ids` | zugeordnete Zähler: `heat` (Heizwärme), `warm_water` und `cold_water` (Wasser); unbekannte ID → `400` `errors.tenancy.meterNotFound` |

Ein Eintrag einer Liste ohne gültiges `from` → `400`
`errors.tenancy.dateInvalid`; etwas anderes als eine Liste von Objekten →
`errors.tenancy.listInvalid`; ein Betrag, der keine Zahl ist oder außerhalb
seines Bereichs liegt → `errors.tenancy.amountInvalid`. `DELETE` löscht das
Mietverhältnis **samt seinen Abrechnungen**; deren Belege werden gelöst und
bleiben *(v3.15.0)* unter „Dokumente“ ohne Bezug. Antwort `{deleted: true}`.

**Nebenkostenabrechnung** (`tenancy_statements.json`, Beispielwerte):

```json
{ "id": "s_9e8d7c6b5a40", "tenancy_id": "t_1a2b3c4d5e6f",
  "period_from": "2025-01-01", "period_to": "2025-12-31", "received_on": "2026-06-15",
  "total_cost_eur": 1740, "prepaid_eur": 1440, "result_eur": 300,
  "positions": [
    { "label": "Heizung",     "category": "heating",    "amount_eur": 900 },
    { "label": "Warmwasser",  "category": "warm_water", "amount_eur": 240, "consumption": 20, "unit": "m³" },
    { "label": "Kaltwasser",  "category": "cold_water", "amount_eur": 150, "consumption": 60, "unit": "m³" },
    { "label": "Abwasser",    "category": "sewage",     "amount_eur": 150 },
    { "label": "Betriebskosten", "category": "operating", "amount_eur": 300 } ],
  "heat": { "consumption": 6000, "unit": "kWh", "cost_eur": 900 },
  "co2": null,
  "new_prepayment": { "from": "2026-07-01", "heating_eur_month": 80, "operating_eur_month": 55 },
  "attachment_ids": [ "att_0b1c2d3e4f5a6b7c" ], "booked": false, "note": "",
  "created_at": "2026-06-16T19:02:11+02:00" }
```

| Feld | Bedeutung |
|---|---|
| `period_from`, `period_to` | abgerechneter Zeitraum (Pflicht); Beginn nach Ende → `400` `errors.tenancy.periodInvalid` |
| `received_on` | Tag, an dem die Abrechnung ankam (optional) — Beginn der Einwendungsfrist in der Agenda |
| `total_cost_eur`, `prepaid_eur` | Kosten insgesamt und angerechnete Vorauszahlungen |
| `result_eur` | Ergebnis, **positiv = Nachzahlung**, negativ = Guthaben (wie Saldo und Budget). Ohne Angabe `total_cost_eur − prepaid_eur`, auch nach einer Änderung dieser beiden |
| `positions` | Posten `{label, category, amount_eur, consumption?, unit?}`; `category` ∈ `heating`, `warm_water`, `cold_water`, `sewage`, `operating`, `other` (unbekannt → `other`) |
| `heat` | optional: Wärmeverbrauch laut Abrechnung `{consumption, unit: kWh \| MWh, cost_eur?}` |
| `co2` | optional: die CO₂-Angaben der Heizkostenabrechnung (§ 7 CO2KostAufG) — `{emissions_kg?, cost_eur?, stage?, landlord_share_pct?, landlord_amount_eur?}`; Emissionen 0–10.000.000 kg, Beträge 0–1.000.000, `stage` 1–10, `landlord_share_pct` 0–100, sonst `400` `errors.tenancy.amountInvalid`; ohne Werte `null`. Seit v3.1.0 (H4) geprüft statt wie geliefert gespeichert. Ist er gesetzt, rechnet `GET /api/co2-split` für das Jahr, in dem der Zeitraum endet, den Fall Zentralheizung |
| `new_prepayment` | optional: neue Vorauszahlung laut Abrechnung `{from, heating_eur_month, operating_eur_month}` |
| `attachment_ids` | Belege (PDF oder Foto, [Belege](#belege-und-texterkennung-v310)); ein aus der Liste entfernter Beleg wird gelöst |
| `booked` | gebucht ja/nein (Standard `false`) |
| `note`, `created_at` | Notiz (höchstens 2000 Zeichen), Zeitpunkt des Anlegens |

**Übernehmen beim Speichern.** `POST` und `PATCH` einer Abrechnung nehmen zwei
Schalter an, die selbst nicht gespeichert werden:

- `apply_prices: true` — Preise aus der Abrechnung ins Mietverhältnis: Kosten
  der Kategorie (Grundkosten eingeschlossen) geteilt durch ihren Verbrauch.
  Wärme = `heat.cost_eur` (ohne Angabe die Summe der Posten `heating`) ÷
  `heat.consumption` (MWh × 1000); Warmwasser = Posten `warm_water` ÷ ihr
  Verbrauch; Kaltwasser = Posten `cold_water` **und** `sewage` ÷ Verbrauch der
  Posten `cold_water` (Abwasser je m³ Frischwasser). Fehlt ein Verbrauch, fehlt
  dieser Preis. Der neue Eintrag gilt ab dem Tag nach `period_to`, mit `source:
  "statement"` und `statement_id`; ein früher aus derselben Abrechnung
  übernommener Eintrag wird ersetzt. Im Beispiel: 900 € ÷ 6.000 kWh =
  0,15 €/kWh, 240 € ÷ 20 m³ = 12 €/m³, (150 € + 150 €) ÷ 60 m³ = 5 €/m³.
- `apply_prepayment: true` — `new_prepayment` in `prepayments` übernehmen
  (ein Eintrag mit demselben `from` wird ersetzt).

Unbekanntes Mietverhältnis → `404` `errors.tenancy.notFound`, unbekannte
Abrechnung → `404` `errors.tenancy.statementNotFound`.

<!-- doc-claim: budget-as-of (StichtagReadingsTest) -->
**Budget — `GET /api/tenancies/{id}/budget[?as_of=JJJJ-MM-TT]`.** Vorauszahlung
gegen die Kosten, die der laufende Abrechnungszeitraum voraussichtlich bringt —
eine Hilfsrechnung aus den eigenen Zählern und den Preisen der letzten
Abrechnung; was der Vermieter abrechnet, kann abweichen. `as_of` ist der
Stichtag (fehlt er oder ist er kein Datum: heute). *(v3.12.0)* Gerechnet wird
**mit dem Stand am Stichtag**: Zählerstände nach `as_of` zählen nicht mit.
*(v3.13.0)* Ein Zeitraum zählt ab seinem letzten Tag; einer, der erst nach
`as_of` endet, zählt nicht mit ([Heizwärme](../verstehen/15-waerme.md#so-rechnet-die-app)).

- **Zeitraum:** ein Jahr ab dem `billing_anchor`, in das `as_of` fällt,
  begrenzt auf Beginn und Ende des Mietverhältnisses — der erste Zeitraum
  beginnt mit dem Einzug. Monate am Rand zählen anteilig (`share`).
- **Je Monat** (Preise, Vorauszahlung und Umlagen gelten zum 15.):

```text
erwartet = Wärme-kWh × Preis je kWh + Warmwasser-m³ × Preis + Kaltwasser-m³ × Preis
           + Umlagen je Jahr / 12                                    (alles × share)
bezahlt  = Vorauszahlung Heizung + Vorauszahlung Betriebskosten     (× share)
```

- **Verbrauch:** gemessen aus den zugeordneten Zählern (Stände oder Zeiträume),
  wenn sie den Monat ganz abdecken; sonst geschätzt — Wärme aus dem Heizmodell
  des Zählers mit dem Klimanormal, sonst aus dem Vorjahresmonat, sonst aus dem
  Tagesmittel aller bekannten Monate. `measured` ist ein Monat, der bis `as_of`
  abgelaufen ist und von allen Zählern ganz abgedeckt wird. *(v3.13.0)* Ein bis
  `as_of` abgelaufener Monat, den die Stände nur zum Teil decken (Ablesung am
  31.12. ohne spätere, Einzug oder Auszug im Monat), zählt seine gemessenen
  Tage gemessen und nur die fehlenden Tage geschätzt; decken die gemessenen
  Tage den Zeitraum im Monat, ist er `measured`. Der Jahresbericht fragt das
  Budget des Berichtsjahres (Stichtag 31.12.) mit den Ständen des Tages, an
  dem er rechnet: Die Ablesung am 01.01., die den Dezember abschließt, zählt
  dort mit.
- **Wasser ungerundet** <!-- doc-claim: tenancy-water-unrounded (TenancyBudgetWaterUnroundedTest) -->
  *(v3.15.0, [#116](https://github.com/Bingerminger/energietracker/issues/116))*:
  Kalt- und Warmwasser rechnen mit der **ungerundeten Menge** je Monat aus den
  Ständen bzw. Zeiträumen, auch in der Schätzung aus Vorjahresmonat und
  Tagesmittel. `warm_water_m3` und `cold_water_m3` stehen je Monat mit zwei
  Nachkommastellen; die Monatszeilen des Verbrauchs bleiben auf 0,1 m³ gerundet.
  Bis v3.14 rechnete das Budget (und damit der Jahresbericht „Zur Miete“) mit
  diesen gerundeten Zeilen, im Jahr etwa einen Euro neben der Rechnung aus den
  Ständen. <!-- /doc-claim -->

```json
{ "success": true, "data": {
  "tenancy_id": "t_1a2b3c4d5e6f",
  "period_from": "2026-01-01", "period_to": "2026-12-31", "as_of": "2026-10-07",
  "months": [
    { "ym": "2026-01", "share": 1, "heat_kwh": 1200.0, "warm_water_m3": 1.7, "cold_water_m3": 2.0,
      "expected_eur": 225.4, "prepaid_eur": 120, "balance_eur": 105.4, "measured": true },
    { "…": "…" } ],
  "expected_eur": 1500.0, "prepaid_eur": 1440, "projected_result_eur": 60.0,
  "to_date": { "expected_eur": 1150.0, "prepaid_eur": 1080, "result_eur": 70.0 },
  "risk": "medium", "suggested_prepayment_eur": 125,
  "components": { "heat_eur": 960.0, "warm_water_eur": 240.0, "cold_water_eur": 120.0, "fixed_eur": 180.0,
                  "heat_kwh": 6400.0, "warm_water_m3": 20.0, "cold_water_m3": 24.0 },
  "assumptions": [ "months_estimated" ], "months_estimated": 3 } }
```

Im Beispiel: 6.400 kWh × 0,15 € + 20 m³ × 12 € + 24 m³ × 5 € + 180 € Umlagen =
1.500 € erwartet, gegen 12 × 120 € = 1.440 € Vorauszahlung → 60 €
voraussichtliche Nachzahlung, gut 4 % der Vorauszahlung, also `medium`;
passende Vorauszahlung 1.500 € ÷ 12 = 125 €. Oktober bis Dezember sind
geschätzt.

| Feld | Bedeutung |
|---|---|
| `tenancy_id`, `period_from`, `period_to`, `as_of` | Mietverhältnis, Abrechnungszeitraum, Stichtag |
| `months[]` | je Monat `ym`, `share` (Anteil am Zeitraum, 0–1), `heat_kwh`, `warm_water_m3`, `cold_water_m3`, `expected_eur`, `prepaid_eur`, `balance_eur` (aufgelaufen: erwartet − bezahlt), `measured` |
| `expected_eur`, `prepaid_eur` | Summen über den ganzen Zeitraum, gemessen und geschätzt |
| `to_date` | `{expected_eur, prepaid_eur, result_eur}` — nur über die gemessenen Monate |
| `projected_result_eur` | `expected_eur − prepaid_eur`: positiv = voraussichtliche Nachzahlung, negativ = Guthaben |
| `risk` | `low` (Ergebnis ≤ 0), `medium` (Nachzahlung bis 10 % der Vorauszahlung), `high` (mehr); `null` ohne Vorauszahlung und *(v3.13.0)* mit `price_missing` |
| `price_missing` | *(v3.13.0, additiv, nur wenn wahr)* die Kosten sind unbekannt: Einem zugeordneten Zähler fehlt der Preis, oder es gibt weder einen Zähler mit Preis noch pauschale Kosten. Die Zahlen bleiben; Mietansicht, Übersicht und Jahresbericht nennen dann „Preis fehlt“ statt eines Guthabens aus der ganzen Vorauszahlung |
| `suggested_prepayment_eur` | erwartete Kosten des Zeitraums ÷ Zahl seiner Monate, auf ganze Euro aufgerundet — bei einem vollen Jahr die Jahreskosten / 12 |
| `components` | Summen des Zeitraums: `heat_eur`, `warm_water_eur`, `cold_water_eur`, `fixed_eur`, `heat_kwh`, `warm_water_m3`, `cold_water_m3` |
| `assumptions` | was die Rechnung annimmt: `price_missing_heat`, `price_missing_warm_water`, `price_missing_cold_water` (Zähler zugeordnet, aber kein Preis — die Kosten fehlen), `prepayment_missing` (für einen Monat keine Vorauszahlung), `months_estimated`, `no_meters` (nur Umlagen) |
| `months_estimated` | Zahl der geschätzten Monate |

Die Fristen der Nebenkostenabrechnung stehen in der [Agenda](#get-apiagendadays90-v310)
und im Kalender, sobald `wohnverhaeltnis` auf `miete` steht. Die Aufteilung der
CO₂-Kosten zwischen Mieter und Vermieter:
[CO₂-Preis und Aufteilung](#co₂-preis-und-aufteilung-v310).

### `GET|PATCH /api/settings` — `gas_conversion_factors` *(F1012, v2.5.0)*

Der Skalar `gas_conversion_factor` ist seit Schema 1.5.0 eine **datierte
Liste**; die Migration wandelt den Altwert in den undatierten Eintrag um:

```json
"gas_conversion_factors": [
  { "from": null,         "zustandszahl": null, "brennwert": null,  "kwh_per_m3": 11.5 },
  { "from": "2024-01-01", "zustandszahl": 0.96, "brennwert": 11.4,  "kwh_per_m3": 10.944 },
  { "from": "2025-01-01", "zustandszahl": 0.96, "brennwert": 11.65, "kwh_per_m3": 11.184 }
]
```

- `PATCH` nimmt die ganze Liste entgegen (kein Einzel-Edit); Dezimalkomma
  wird akzeptiert. Sind `zustandszahl` **und** `brennwert` gesetzt, wird
  `kwh_per_m3` daraus berechnet (5 Nachkommastellen) und überschreibt einen
  mitgeschickten Wert. Nur einer der beiden → 400.
- Plausibilität (400 mit `errors.settings.*`): Zustandszahl 0,8–1,1,
  Brennwert 8–13, Faktor 5–15; höchstens ein undatierter Eintrag; keine
  doppelten Daten. Die Antwort ist nach `from` sortiert, undatiert zuerst.
- Leere Liste → Default (undatiert 11,5).
- Wirkung: `kwh` in allen Verbrauchsantworten rechnet **tagesgenau** mit
  dem am jeweiligen Tag gültigen Faktor; ein Stichtag mitten im
  Ableseintervall teilt das Intervall.

### Angenommene Angaben: `assumed_keys` *(v3.6.0)*

`GET /api/settings`, `PATCH /api/settings` und `POST /api/settings/country`
liefern neben den Einstellungen die Liste `assumed_keys` (additiv): Angaben,
deren Wert nur der Standard ist, weil niemand sie eingetragen hat — heute
`wohnflaeche_m2` und `wasser_personen_anzahl`.

```json
{ "wohnflaeche_m2": 100, "wasser_personen_anzahl": 3, …,
  "assumed_keys": ["wohnflaeche_m2"] }
```

- Der Wert selbst bleibt der Standard; Effizienzklasse, CO₂-Stufe,
  Wasser-Spar-Index und Jahresbericht rechnen damit wie bisher. Nur die
  Einordnung (`GET /api/benchmarks/comparison`) wartet auf den Eintrag.
  Wo die angenommene Fläche einfließt, sagt es die Antwort mit
  `area_assumed: true`: `GET /api/benchmarks/efficiency`, `GET /api/co2-split`
  und `per_m2` in `GET /api/co2-costs` (dort zählt zuerst die Fläche im
  Mietverhältnis).
- Eingetragen heißt: `settings.json` trägt den Schlüssel — gespeichert per
  `PATCH`, aus einer Sicherung oder einem Beispielhaushalt, auch mit einem Wert
  gleich dem Standard. `PATCH` mit `null` oder `""` nimmt die Angabe zurück
  (der Schlüssel verschwindet aus `settings.json`).
- `assumed_keys` ist keine Einstellung: In einem `PATCH` steht der Schlüssel
  unter `ignored_keys`.
- *(v3.7.0, additiv)* `example_keys`: dieselbe Form für die Beispielwerte der
  Flexibilität (`flex_*`, [Einstellungen](einstellungen.md#flexibilität-v370)),
  die niemand eingetragen hat. Gerechnet wird mit dem Standard; eingetragen
  (auch gleich dem Standard) heißt „eigener Wert“, `null` oder `""` nimmt ihn
  zurück. Auch `example_keys` ist keine Einstellung.
- *(v3.14.0, additiv)* `default_keys`: dieselbe Form für Auswahlen, die niemand
  gewählt hat, heute `active_utilities`. Gerechnet wird mit der Vorgabe (Gas,
  Strom, Wasser); ein Stand ohne Zähler über die REST-Routen legt zwar einen
  Zähler an, wählt aber nichts. Gewählt heißt: `settings.json` trägt den
  Schlüssel (Assistent, Seite Verbrauchsarten, Messkonzept, Sicherung,
  Beispielhaushalt), auch als leere Liste (*O6:* „keine Art gewählt“, Arten mit
  Zählern bleiben eingeschaltet). „Neu einrichten“ belegt
  „Womit?“ ohne Wahl nur mit den Arten vor, die Zähler haben. Auch
  `default_keys` ist keine Einstellung.
- *(v3.14.0, additiv)* `suggested_keys`: dieselbe Form für Einstellungen, die
  der Assistent beim Einrichten vorschlägt, solange niemand sie gespeichert hat,
  heute `update_check` (Hinweis auf neue Versionen) und `gebaeudetyp` (aus der
  Antwort auf „Wie wohnst du?“: Eigentumswohnung → `whg`, eigenes Haus → `efh`).
  Ist der Schlüssel gespeichert (auch mit dem Wert der Vorgabe; `update_check`
  auch nach „Ganz leer“, das ihn behält), zeigt bzw. lässt der Assistent den
  gespeicherten Wert. Auch `suggested_keys` ist keine Einstellung.
- *(v3.14.0, O6)* `active_utilities` kommt **aufgelöst**: die gespeicherte Wahl,
  ohne Wahl die Vorgabe, eine leere Wahl als die Arten mit Zählern (im leeren
  Haus keine).
- *(v3.14.0, O6, additiv, lesend)* `household_state`: der Zustand des Hauses
  `{state, basics_done, basics_total, set_up, connections, held, today}` (`today`: der Tag, mit dem der Server zählt,
  JJJJ-MM-TT in der Zeitzone der Installation; „Zweiter Stand“ wartet, bis die Ablesung fällig ist, und zählt dabei;
  *(v3.15.0)* stehen die übrigen Grundlagen, zählt er auch danach, und `ready` fällt nicht mehr auf `setup` zurück) — `state` ist `new`,
  `demo`, `setup` (eingerichtet, Grundlagen offen), `ready` oder `restored`
  (Merker `restore_followup` nach einer Sicherung, solange `GET` ihn liefert,
  also nicht `null`; ein geladener Beispielhaushalt geht vor, wie in der Liste
  „Wieder in Betrieb“); `set_up` nennt, was eingerichtet ist (`wizard`, `data`,
  `accounts`, `connections`); als eingerichtet gilt das Haus nur mit `wizard`
  oder `data` (v3.14.0: weitere Zugänge und Verbindungen allein lassen ein
  leeres Haus `new`, etwa nach „Ganz leer“ oder wenn in der App für Home
  Assistant eine zweite Person die App öffnet),
  `connections` die eingerichteten Verbindungen (`homeassistant`: ein Token ist
  angelegt; `evcc`, `reader` und `notifications`, Benachrichtigungen an Home
  Assistant, so wie ihre Punkte der Liste „Erste Schritte“ geschafft sind). Die
  beiden letzten nur für Verwalter. Der Einrichtungsassistent erscheint von
  selbst nur bei `new`. *(v3.14.0)* `held`: Stände aus Home Assistant, die im
  Beispielhaushalt auf das eigene Haus warten. Ein eingerichtetes Haus, dem
  „Neu einrichten“ eine neue Art hinzufügt, bleibt `ready` (Merker
  `household_ready` in settings.json, kein Einstellungsschlüssel; „Ganz leer“ und
  „Werte löschen“ nehmen ihn weg); die neue Art steht unter „Zu tun“.

### Länderprofil: `country`, `currency`, `timezone`, `gas_cv_unit` *(v2.7.0, additiv)*

Vier neue Einstellungen, Defaults = bisheriges Verhalten (`DE`, `EUR`,
`Europe/Berlin`, `kwh`). `PATCH` lehnt unbekannte Werte mit 400 ab
(`errors.settings.valueInvalid`):

| Schlüssel | Erlaubt | Wirkung |
|---|---|---|
| `country` | `DE AT CH FR IT ES PT NL GB` | Schreibweise von Zahlen und Daten (mit der Sprache), Effizienzskala |
| `currency` | `EUR CHF GBP` | Symbol und Untereinheit in allen Texten. Beträge werden **nicht** umgerechnet; `*_eur`/`ct_per_kwh` bedeuten Haupt-/Untereinheit der gewählten Währung |
| `timezone` | IANA-Name (`Europe/Vienna`) | PHP-Zeitzone (heute, Fälligkeiten) und Tagesgrenzen der Wetterdaten |
| `gas_cv_unit` | `kwh mj gj` | Eingabeeinheit des Brennwerts in der Oberfläche; gespeichert wird immer kWh/m³ |

`GET /api/countries` liefert die Profile, aus denen die Oberfläche beim
Landeswechsel Werte vorschlägt (Klasse C):

```json
{ "code": "AT", "languages": ["de"], "currency": "EUR", "timezone": "Europe/Vienna",
  "hdd_base_temp": 15.0, "co2_strom": 103.0, "co2_strom_source": "ember-2024",
  "efficiency_scale": null, "gas_cv_unit": "kwh",
  "location_name": "Wien", "latitude": 48.2082, "longitude": 16.3738 }
```

Das deutsche Profil trägt zusätzlich `co2_strom_years` (Jahreswerte des
Umweltbundesamts, seit v2.10.0) und `"co2_strom_source": "uba"`.

**Seit v3.1.0** additiv je Profil:

```json
"bill_terms": { "workingPrice": "Energie-Verbrauchspreis", "basePrice": "Energie-Grundpreis",
                "advance": "Teilbetrag", "calorificValue": "Verrechnungsbrennwert",
                "balance": "Nachzahlung / Guthaben" },
"comparison_portal": "https://www.e-control.at/tarifkalkulator"
```

- `bill_terms`: Glossar-ID (`glossary.<id>` im Katalog) → Wortlaut auf der
  Rechnung des Landes, in der Sprache der Rechnung. Nur belegte Begriffe —
  fehlt eine ID, gibt es dort keinen gleichbedeutenden Posten. Die Schweiz
  trägt eine Ebene mehr, je Sprache: `{"de": {…}, "fr": {…}, "it": {…}}`.
- `comparison_portal`: Adresse des amtlichen bzw. regulatorischen
  Tarifvergleichs oder `null` (Deutschland, Schweiz, Niederlande, Vereinigtes
  Königreich).

Begriffe, Portale und Quellen:
[Länderprofile §8](../verstehen/14-laenderprofile.md#8-so-heißt-das-auf-deiner-rechnung).

**Seit v3.15.0** trägt ein Profil mit eigenem Länderkern (heute nur `DE`) additiv `value_sources`: je Länderwert, den die
Oberfläche nennt (`co2_price`, `co2_price_heat`, `ev_flat_rate`, `vat`, `co2_split`, `basic_notice`, `para14a`, `enfg_kwkg`, `enfg_offshore`), `unit`, `next_review` und `rows` mit
`valid_from`, `valid_to`, `value` (null bei einer Tabelle), `utilities` und `sources` (`key`, `norm`, `url`, `checked_on`;
nur Normen mit abgerufenem Wortlaut); ein noch nicht veröffentlichter Jahreswert mit `pending: true` und `expected_by`.
Daraus zeigt das ⓘ daneben Wert, Gültigkeit, Quelle und nächste Prüfung.

**Seit v3.15.1** additiv `"feed_in_cap": true`, nur in einem Land mit einer Grenze der Einspeisung für neue PV (heute nur
`DE`, § 9 EEG 2027): Dort fragt die Werkstatt nach dem Smart Meter (`invest.smart_meter`). Sonst fehlt das Feld.

Beim **Erststart** (leeres Datenverzeichnis) wählt die App Sprache und Land
aus `Accept-Language` und schreibt nur die Werte, die vom Default abweichen.
Danach ändert die Kopfzeile nichts mehr; ein Gerät wählt seine Sprache seit
v3.1.0 über `X-ET-Language` ([Sprache der Antworten](#sprache-der-antworten-v310)). Details:
[Länderprofile](../verstehen/14-laenderprofile.md).

**Land wechseln *(v3.5.0)*:** `POST /api/settings/country` mit
`{"country": "AT", "profile": true}` setzt das Land und alle Werte seines
Profils (`currency`, `timezone`, `hdd_base_temp`, `co2_strom`,
`co2_strom_years`, Standort, `gas_cv_unit`), mit `"profile": false` nur das
Land. Es gilt dieselbe Regel wie beim Erststart: Ein Wert, der dem Default
entspricht, wird nicht festgeschrieben, eine frühere Festschreibung entfällt.
Wer nach einem englischen Erststart (Profil GB) Deutschland wählt, hat danach
keinen Profilwert mehr in `settings.json`. Antwort: alle Einstellungen wie bei
`PATCH`; ein unbekanntes Land endet mit 400 `errors.settings.valueInvalid`.
Einrichtungsassistent und Einstellungen wechseln das Land über diesen Weg;
`PATCH /api/settings` mit `country` bleibt gültig.

### CO₂-Faktoren je Jahr, korrigierte Standardwerte *(v2.10.0)*

- `co2_strom_years`: Objekt `{"2024": 353, "2025": 344}` (Jahr → g/kWh).
  `PATCH` nimmt es auch als Liste `[{year, g_per_kwh}]`; Jahre 1990–2100,
  Werte 0–2000, sonst 400 `errors.settings.valueInvalid`. Für ein Jahr gilt
  der Wert des letzten eingetragenen Jahres bis dahin, davor `co2_strom`.
  Monatszeilen (`co2_kg`) rechnen mit dem Faktor ihres Jahres.
- Neue Defaults mit Quelle: `co2_gas` 182 (BAFA 201 auf Heizwert × 0,906),
  `co2_pellets` 36, `co2_fernwaerme` 280, `co2_strom_years` Umweltbundesamt
  2015–2025, `wasser_personen_referenz` 122 (BDEW 2024).
- **Bestandsinstallationen:** Die Migration 1.6.0 schreibt für jeden dieser
  Schlüssel, den die Installation nie gespeichert hat, den bisherigen
  Default fest (`co2_strom_years: []`). `GET /api/settings/default-updates`
  liefert, was sich übernehmen ließe:
  `[{ "key": "co2_gas", "current": 201, "recommended": 182 }, …]` —
  nur Schlüssel, die noch genau den alten Default tragen. Übernommen wird per
  `PATCH /api/settings`.
- `beheizter_keller`, `warmwasser_dezentral` (bool, Default `false`) für
  die energieausweis-nahe Kennzahl.

### PV: Quoten, Ersparnis, Tarifrang *(v2.10.0)*

`GET /api/pv-summary`: Monatszeilen tragen `covered` (alle drei Zähler
haben Daten), `bezug_price_ct`, `savings_eur` (Eigenverbrauch ×
Arbeitspreis des Bezugs) und `feed_in_revenue_eur`; in nicht abgedeckten
Monaten sind `eigenverbrauch_kwh` und die Quoten `null`. Jahreszeilen
tragen `months_with_data`, `months_covered`, `savings_eur`,
`feed_in_revenue_eur`, `pv_benefit_eur`; Eigenverbrauch und Quoten
rechnen nur über abgedeckte Monate (bis v2.9 über alle — mit „0" bei
ungleicher Abdeckung).

*(v3.15.1, #155)* Fehlt in einem Monat der Arbeitspreis des Stroms, sind
`bezug_price_ct` und `savings_eur` `null`, auch wenn der Vertrag schon läuft und nur
sein Preis später beginnt (bis v3.15.0 dort `0`); Jahreszeilen zählen solche Monate in
`months_without_price`, sie fehlen in `savings_eur`. Beginnt der Preis mitten im Monat,
zählen die Tage mit Preis, und die Monatszeile trägt `price_missing_days`.

`tariff-switch` und `tariff-comparison` liefern `higher_is_better`: bei der
Einspeisung `true`, die Angebote stehen dann nach **höherem** Erlös sortiert.

### PV: Speicher, Balkonkraftwerk, Amortisation *(v3.1.0, additiv)*

**Felder am Zähler** (`pv_erzeugung`, alle optional; leer bzw. `false`
entfernt sie, Ungültiges → `400` `errors.meter.valueInvalid`):

| Feld | Bedeutung |
|---|---|
| `plug_in` | `true` = Balkonkraftwerk (Steckersolargerät) ohne Einspeisezähler |
| `investment_eur` | Investition brutto, 0–10.000.000 |
| `commissioned_on` | Tag der Inbetriebnahme (ISO) |
| `battery_capacity_kwh` | Speicherkapazität, 0–10.000 — am Zähler mit der Rolle `battery_charge` |

Zähler mit den Rollen `battery_charge` und `battery_discharge` zählen nicht zur
Erzeugung (ebenso wenig in Summen). Der Eigenverbrauch bleibt definiert wie
bisher; die Autarkie rechnet seit v3.4.0 mit dem Energiefluss
([unten](#schaubilder-energiefluss-und-zeitstrahl-v340-additiv)).

**`GET /api/pv-summary`** additiv:

- je Jahreszeile `battery: {charged_kwh, discharged_kwh, losses_kwh,
  efficiency_pct, full_cycles}` oder `null` (ohne Speicherzähler);
  `full_cycles` = geladen ÷ Kapazität, nur mit `battery_capacity_kwh`.
- `payback: {investment_eur, commissioned_on, benefit_to_date_eur,
  avg_benefit_12m_eur, years_to_break_even, break_even_ym,
  break_even_projected}` — `null` ohne Investition. Nutzen = vermiedener Bezug
  (Eigenverbrauch × Arbeitspreis) + Einspeiseerlös seit der Inbetriebnahme; ist
  die Investition noch nicht zurück, rechnet `break_even_ym` mit dem Nutzen der
  letzten zwölf Monate hoch (`break_even_projected: true`). Beispiel: 800 € bei
  160 € im Jahr = 5 Jahre.
- *(v3.15.1, #155)* in `payback` additiv `months`, `months_without_price`,
  `months_without_readings`. `months` (0 bis 12): Kalendermonate hinter
  `avg_benefit_12m_eur`, je Kalendermonat der jüngste, dessen Ersparnis bekannt ist; unter
  12 ist der Wert hochgerechnet (Summe × 12 ÷ `months`). Ersparnis und Einspeiseerlös haben je
  ihr eigenes Mittel, `months` nennt das kleinere. `months_without_price`: Monate seit der
  Inbetriebnahme mit Eigenverbrauch, aber ohne Arbeitspreis; `months_without_readings`:
  Monate mit Erzeugung vor der ersten Stromablesung. Beide fehlen in
  `benefit_to_date_eur` (bis v3.15.0 zählten sie als 0 € auch im Mittel). Ist kein Monat
  bekannt, sind `avg_benefit_12m_eur`, `years_to_break_even` und `break_even_ym` `null`,
  `benefit_to_date_eur` bleibt `0`.
- `self_consumption_assumed_pct` — gesetzt, wenn ein Erzeugungszähler
  `plug_in` trägt, es keinen Einspeisezähler gibt und die Einstellung
  `pv_assumed_self_consumption_pct` einen Wert hat. Dann ist der Eigenverbrauch
  Erzeugung × Anteil, und die Monate tragen `self_consumption_assumed: true`.
- *(v3.15.0, F1052)* `plug_in: {meter_id, investment_missing}` — nur im Fall
  „Balkonkraftwerk“: ein Zähler der Erzeugung trägt `plug_in`, und es gibt keinen
  Einspeisezähler; sonst fehlt das Feld. `meter_id` ist der Zähler für
  „Anschaffungspreis eintragen“ (ein aktives Gerät ohne Preis, sonst das erste),
  `investment_missing` heißt: `payback` ist `null`. Die Zahlen stehen wie bei jeder
  PV in `payback`, `yearly` und `self_consumption_assumed_pct`. In diesem Fall
  entfällt der Hinweis `negative_prices` (ohne Vergütung fällt nichts weg).
- `hints: ["negative_prices"]` — Land Deutschland und Inbetriebnahme ab dem
  25.02.2025: Für Zeiten mit negativem Börsenpreis gibt es keine Vergütung —
  bei Anlagen unter 100 kW ab dem Kalenderjahr nach dem Einbau eines
  intelligenten Messsystems (§ 51 EEG). Zum Teil ausgeglichen wird das durch
  einen längeren Vergütungszeitraum (§ 51a EEG).
- *(seit v3.7.0, #39)* `hints` enthält `"interpolated"`, wenn ein Monat auf
  einer verteilten Reihe beruht; dazu `interpolation: {utility, readings, from,
  to, months, interpolated_months}` — die Reihe mit den meisten verteilten
  Monaten und ihre echten Ablesungen, sonst `null`. Je Monatszeile
  `interpolated` (bool) und `interpolated_series` (welche Felder:
  `erzeugung_kwh`, `einspeisung_kwh`, `bezug_kwh`), je Jahreszeile
  `months_interpolated`. Eigenverbrauch, Autarkie, Ersparnis und Amortisation
  dieser Monate sind Schätzungen; ihre Werte bleiben unverändert.

Die Einstellung `co2_pv_avoided` (g/kWh) ersetzt für PV-Erzeugung und
-Einspeisung den Strommix im vermiedenen CO₂ ([Einstellungen](einstellungen.md)).
Gutschriften des Direktvermarkters an der Einspeisung:
[Verträge](#verträge-reduziertes-netzentgelt-preismodell-gutschriften-v310-additiv).

### Einspeisung in der Kaskade *(v3.10.0, additiv)*

Zählen in der Kaskade (#40) auch die Zähler hinter dem Netzanschluss rückwärts
(2.8.0), ist das Einspeisezählwerk von Z2 ein Zähler der PV-Einspeisung mit
`cascade_meter_id` ([Datenmodell](datenmodell.md)). Es zählt nicht in Summen.
**`GET /api/pv-summary`** je Monatszeile zusätzlich `cascade`, `null` ohne ein
solches Zählwerk oder wenn Erzeugung, Einspeisung ins Netz und das Zählwerk den
Monat nicht über denselben Zeitraum abdecken:

| Feld | Bedeutung |
|---|---|
| `feed_kwh` | Einspeisung an Z2 |
| `strands` | `[{position, role, name, meter_ids, kwh}]`: `behind` (Strang hinter Z2, Rolle von Z2, `kwh` = Erzeugung − Einspeisung an Z2) und `front` (Strang zwischen Z1 und Z2, Rolle von Z1, `kwh` = Einspeisung an Z2 − Einspeisung ins Netz), selbst genutzter Sonnenstrom, nie unter null |
| `inconsistent` | ein Strang lag unter null (mehr als 0,5 kWh), obwohl seine beiden Reihen den Monat messen: meist ein Ablesefehler |
| `interpolated` | eine der drei Reihen ist in diesem Monat verteilt |
| `clamped` | ein Strang lag unter null und ist auf 0 gesetzt (gemessen oder verteilt) |
| `strands[].estimated` | der Strang ist geschätzt: eine seiner zwei Reihen verteilt (dahinter Erzeugung und Z2, vorn Z2 und Z1) oder er ist auf 0 gesetzt |

Je Jahreszeile `cascade`: `{months, feed_kwh, strands, inconsistent_months,
interpolated_months}` über die Monate mit `cascade`, sonst `null`; je Strang
`estimated_months` (Monate, in denen er geschätzt ist; die Karte setzt dann ≈). Die
Jahreswerte zählen einen verteilten Monat mit seinem unbegrenzten Wert (auch unter
null), damit die Summe über eine Lücke genau stimmt, einen gemessenen Widerspruch mit 0;
die Monatszeile zeigt immer den begrenzten Wert. Mit diesen
Werten rechnen `heat_pump_kwh` und der Energiefluss, die Jahresarbeitszahl
(`GET /api/heat-pump`: Strom der Wärmepumpe = Rest + Sonnenstrom ihres Strangs)
und „Strom nach Rollen“ im Jahresbericht.

### Schaubilder: Energiefluss und Zeitstrahl *(v3.4.0, additiv)*

**`GET /api/pv-summary`**, je Monatszeile zusätzlich:

| Feld | Bedeutung |
|---|---|
| `battery` | `{charged_kwh, discharged_kwh}` des Monats; `null` ohne Speicherzähler |
| `heat_pump_kwh` | Verbrauch der Stromzähler mit der Rolle `heat_pump` im Monat (auch als Subzähler); `null` ohne solchen Zähler. Seit v3.10.0 je Zähler der eigene Verbrauch (ohne seine Subzähler, wie in der Kaskade) und mit Einspeisezählwerken in der Kaskade dazu der Sonnenstrom seines Strangs |
| `ev_charger_kwh` | dasselbe für die Rolle `ev_charger` (Wallbox) |
| `flow` | Energiefluss des Monats (s. u.); `null`, wenn der Monat nicht abgedeckt ist (`covered: false`) |

Je Jahreszeile zusätzlich `heat_pump_kwh` und `ev_charger_kwh` (Summe aller
Monate, wie `bezug_kwh`) und `flow`: die Summe der Monatsflüsse über die
**abgedeckten** Monate, mit `months` (= `months_covered`); `null` ohne
abgedeckten Monat. So rechnen Kennzahl und Schaubild über dieselben Monate.

`flow` — alle Mengen in kWh:

| Feld | Bedeutung |
|---|---|
| `pv_house`, `pv_battery`, `pv_grid` | Sonne → Haus, → Speicher, → Netz (Summe = Erzeugung) |
| `grid_house`, `grid_battery` | Netz → Haus, Netz → Speicher (Summe = Bezug) |
| `battery_house` | Speicher → Haus (= entladen) |
| `house` | Hausverbrauch = `pv_house + battery_house + grid_house` |
| `grid_in_house` | Netzstrom im Haus, auch über den Speicher |
| `heat_pump`, `ev_charger` | Anteil Wärmepumpe und Wallbox am Hausverbrauch; `null` ohne Zähler |
| `autarky` | `1 − grid_in_house / house` (0–1), `null` unter 0,1 kWh |
| `months` | nur in Jahreszeilen: Zahl der Monate |

`pv_battery` und `grid_battery` sind aus Monatssummen gerechnet: Die Sonne lädt
zuerst den Speicher, den Rest lieferte das Netz. Formel:
[PV §4](../verstehen/12-pv.md#4-eigenverbrauch--autarkiequote).

**Geänderte Werte:** `autarkiequote` (Monat und Jahr) ist seit v3.4.0
`flow.autarky`. Ohne Speicher ist das dieselbe Zahl wie bisher; mit Speicher
zählen seine Verluste nicht mehr als selbst genutzt, die Quote sinkt leicht.
`eigenverbrauch_kwh` und `eigenverbrauchsquote` bleiben unverändert;
`summary.pv.autarky_pct_ytd` folgt der Kennzahl.

**`contract-status`**, je Vertrag zusätzlich:

| Feld | Bedeutung |
|---|---|
| `min_term_end` | Ende der Mindestlaufzeit aus dem Vertrag oder `null` |
| `price_guarantee_until` | Ende der Preisgarantie aus dem Vertrag oder `null` |
| `auto_renews` | verlängert sich ohne Kündigung (bool, wirksamer Wert: fehlt im Vertrag = `true`) |

Die Bedeutung von `cancel_by`, `switch_date` und `notice_basis` bleibt
unverändert; das Schaubild „Vertrag auf einen Blick“ zeigt bei verlängerten und
unbefristeten Verträgen „jederzeit kündbar“ und als frühestes Ende
`switch_date − 1`.

### Tagesfilm: Energiefluss je Viertelstunde *(v3.5.0)*

Der Energiefluss eines Tages aus den Viertelstundenreihen
([Flexibilität](#flexibilität-bewerten-v330), Ablage im
[Datenmodell](datenmodell.md#viertelstundenreihen-intervalsjson-v330)) — für
das Schaubild „Energiefluss im Haus“, Stufe **„Tag“**
([Ansichten](ansichten.md#1-übersicht-dashboard)). Klasse B, nur lesend.

| Route | Zweck |
|---|---|
| `GET /api/energy-flow/days` | Tage und Monate, die sich zeigen lassen; Vorbelegung |
| `GET /api/energy-flow/day?date=JJJJ-MM-TT` | ein Tag je Viertelstunde |
| `GET /api/energy-flow/typical-day?month=JJJJ-MM` | typischer Tag eines Monats |

**Welche Zähler.** Wie im Energiefluss von Monat und Jahr: Netzbezug sind die
Stromzähler, die in Summen zählen — **Subzähler zählen nicht** (F1006);
Einspeisung und Erzeugung die PV-Zähler, die in Summen zählen; der Speicher die
Zähler mit den Rollen `battery_charge` und `battery_discharge`. Eine Art ohne
Zähler ist 0 (kein PV: Erzeugung und Einspeisung 0, das Haus ist der Bezug).

**Vollständig oder Lücke.** Eine Viertelstunde ist vollständig, wenn jeder
Zähler, der an dem Tag in Betrieb ist (aktiv, mit eingebautem Gerät), einen
Wert hat. Sonst ist sie eine **Lücke**: die fehlende Art `null`, `house` und
`flow` `null` — nie eine stille 0. Gibt es Erzeugung ohne Einspeisezähler
(oder umgekehrt), fehlt die andere Hälfte immer: Ohne sie lässt sich die
Erzeugung nicht aufteilen. Ohne Viertelstunden des Netzbezugs gibt es keinen
Tagesfilm.

**Ortszeit.** Ein Tag läuft von Mitternacht bis Mitternacht in der Zeitzone
der Installation (`timezone`): 96 Viertelstunden, am Tag der Umstellung im
März 92 (2:00–2:45 gibt es nicht), im Oktober 100 (2:00–2:45 zweimal, das
zweite Mal mit `"repeat": true`). Der typische Tag mittelt nach Uhrzeit:
96 Viertelstunden, `n` = Zahl der Viertelstunden im Mittel.

**`GET /api/energy-flow/day?date=2025-06-14`** (Werte erfunden, gekürzt):

```json
{ "mode": "day", "date": "2025-06-14", "month": "2025-06",
  "timezone": "Europe/Berlin", "step_minutes": 15,
  "slots": [
    { "t": "00:00", "grid": 0.082, "gen": 0, "feed": 0, "charged": 0, "discharged": 0.05,
      "house": 0.132, "price": 9.84,
      "flow": { "pv_house": 0, "pv_battery": 0, "pv_grid": 0, "grid_house": 0.082, "grid_battery": 0,
                "battery_house": 0.05, "house": 0.132, "grid_in_house": 0.082, "autarky": 0.3788 } },
    "…",
    { "t": "15:00", "grid": null, "gen": 0.41, "feed": 0.12, "charged": 0, "discharged": 0,
      "house": null, "price": 7.9, "flow": null },
    "…" ],
  "totals": { "grid": 6.412, "gen": 24.87, "feed": 11.903, "charged": 4.2, "discharged": 3.75,
              "flow": { "house": 18.929, "grid_in_house": 6.412, "autarky": 0.6613, "…": "…" },
              "house": 18.929, "autarky": 0.6613 },
  "completeness": { "slots": 96, "complete": 94, "price": 96 },
  "kinds": { "gen": true, "feed": true, "battery": true, "price": true },
  "missing": [] }
```

| Feld | Bedeutung |
|---|---|
| `slots[].t` | Beginn der Viertelstunde, Ortszeit `HH:MM`; `repeat` nur bei der zweiten Stunde im Oktober |
| `slots[].grid`, `gen`, `feed`, `charged`, `discharged` | kWh in der Viertelstunde (Summe der Zähler der Art); `null` = fehlt |
| `slots[].house` | Hausverbrauch aus dem Fluss; `null` in einer Lücke |
| `slots[].price` | Börsenpreis der Viertelstunde in ct/kWh (SMARD, DE-LU); `null` ohne Preis |
| `slots[].flow` | Fluss der Viertelstunde wie in [Schaubilder](#schaubilder-energiefluss-und-zeitstrahl-v340-additiv), Mengen in kWh mit 4 Stellen; `null` in einer Lücke |
| `slots[].n` | nur typischer Tag: Zahl der Viertelstunden im Mittel |
| `totals` | Mengen über die vollständigen Viertelstunden und der Fluss **aus diesen Mengen** — gerechnet wie ein Monat, damit Netzladung Netzstrom bleibt, auch wenn der Speicher erst abends entlädt; `house`, `autarky` daraus |
| `completeness` | Zahl der Viertelstunden, der vollständigen und der mit Preis |
| `kinds` | welche Arten es im Haushalt gibt (für die Knoten des Bildes) |
| `missing[]` | `{kind, utility, meter_id, name}`: Zähler, die an dem Tag Werte liefern müssten, aber keine Viertelstundenreihe haben; `meter_id: null` = fehlende Hälfte der PV |
| `days` | nur typischer Tag: Tage des Monats mit mindestens einer vollständigen Viertelstunde |

Leistung in kW ist `kWh × 60 / step_minutes` (bei 15 Minuten × 4).

**`GET /api/energy-flow/days`**: `available` (bool), `days[]` (Tage mit
mindestens einer Viertelstunde Netzbezug, aufsteigend, ohne heute und später),
`complete_days[]` (davon ohne Lücke), `months[]`, `default_day` (letzter
vollständiger Tag, sonst der letzte mit Daten) und `default_month` (jüngster
Monat) — `null` ohne Daten.

Fehler: `400` mit `errors.energyFlow.dateInvalid` bzw.
`errors.energyFlow.monthInvalid`, wenn `date` kein Kalendertag oder `month`
kein Monat ist oder das Jahr außerhalb 2000–2100 liegt.

### `GET /api/utility/{u}/meters/{id}/bill-check?from=…&to=…` *(F1012, v2.5.0; alle Arten seit v3.1.0)*

Rechnet die Versorgerrechnung nach: ein Abschnitt je Grenze im Zeitraum. `to`
ist exklusiv, `to_inclusive` das letzte Tagesdatum des Abschnitts;
`from < to` in ISO-Form, sonst 400 `errors.billCheck.invalidRange`.

**Seit v3.1.0 (Paket H5)** für **alle Arten mit Zählerständen und Vertrag**:
Gas, Strom, Wasser, Fernwärme (`supports_bill_check` in `GET /api/utilities`).
Heizöl, Pellets, PV-Einspeisung, PV-Erzeugung und Heizwärme nicht — dort
`400` mit dem neuen Code `errors.billCheck.unsupportedUtility`. Bis v3.0 hieß
der Fehler `errors.billCheck.gasOnly`; der Schlüssel bleibt im Katalog, wird
aber nicht mehr gesendet (**veraltet**). Unbekannter Zähler → `404`.

Grenzen der Abschnitte:

- **Gas:** Anfang, Ende, jede Ablesung, jeder Brennwert- bzw.
  Zustandszahlwechsel und *(v3.12.0)* jeder Stichtag der Verträge wie bei Strom
  (`reason` `price`, am selben Tag wie ein Brennwertwechsel `factor+price`). Bis
  v3.11 blieb ein Abschnitt mit Preiswechsel eine Zeile mit dem alten Preis.
- **Strom, Wasser, Fernwärme:** Anfang, Ende, jede Ablesung und jeder Stichtag
  der Verträge (Beginn, Tag nach dem Ende, Arbeits-, Grund-, Leistungs- und
  Messpreis, Abschläge; bei Wasser *(v3.12.0)* auch die Preise von Trink-,
  Schmutz- und Niederschlagswasser) — `reason` dann `price`, mit einer Ablesung
  am selben Tag `reading+price`. Verbrauch je Abschnitt in `kwh` (Wasser: `m3`).

Die Gas-Antwort (Kostenfelder seit v3.1.0, s. u.):

```json
{
  "from": "2025-01-01", "to": "2026-01-01",
  "rows": [
    { "from": "2025-01-01", "to": "2025-03-10", "to_inclusive": "2025-03-09",
      "days": 68, "reason": "start",
      "m3": 412.3, "zustandszahl": 0.96, "brennwert": 11.65, "kwh_per_m3": 11.184,
      "kwh": 4611.2 },
    { "from": "2025-03-10", "to": "2025-10-01", "to_inclusive": "2025-09-30",
      "days": 205, "reason": "reading", "m3": 301.0, "…": "…" },
    { "from": "2025-10-01", "to": "2025-11-04", "to_inclusive": "2025-11-03",
      "days": 34, "reason": "factor", "…": "…" },
    { "from": "2025-11-04", "to": "2026-01-01", "to_inclusive": "2025-12-31",
      "days": 58, "reason": "reading", "m3": null, "kwh": null, "…": "…" }
  ],
  "totals": { "days": 365, "m3": 812.4, "kwh": 9034.7, "gaps": 1 }
}
```

`reason` ∈ `start`, `end`, `reading`, `reading_estimated`, `factor`, seit
v3.1.0 `price` — Kombinationen mit `+` (`reading+factor`). **Seit v2.5.2** trägt jede Zeile
`counter_from`/`counter_to` (Zählerstand am Anfang/Ende des Abschnitts)
mit `counter_from_kind`/`counter_to_kind` ∈ `reading` (abgelesen),
`reading_estimated` (als geschätzt erfasst), `interpolated` (Ersatzwert:
kein Stand an diesem Tag, tagesgenau interpoliert) oder `null` (kein
umschließendes Intervall). Über einen Zählertausch hinweg ist der
Ersatzwert `null` bei `kind = interpolated`. `m3`/`kwh` sind `null`, wenn
kein Ableseintervall den Abschnitt umschließt (vor der ersten, nach der
letzten Ablesung) oder der Stand im Ableseabstand fällt; `totals.gaps` zählt
diese Abschnitte, sie fehlen in den Summen. *(v3.12.0)* Eine Zeile ohne Menge
trägt `gap_reason`: `no_reading` (kein umschließendes Intervall) oder
`decrease` (beide Enden abgelesen, der Stand fällt: Zählertausch oder Überlauf
nicht erfasst?); `totals.decreases` zählt die Rückgänge, und `warnings`
nennt sie wie die Verbrauchsansicht (`type: decrease`). `m3` je Abschnitt ist die lineare Interpolation des
umschließenden Intervalls — der Versorger schätzt an denselben Stellen. *(v3.15.0, F1045, geänderte Werte)* Bei Heizgas (und
einem Vertrag mit `quantity_split: degree_days`) ist ein Abschnitt, der nur ein Teil seines Ableseabstands ist, nach
modifizierten Gradtagzahlen geteilt, ebenso der berechnete Stand (`interpolated`); die Zeile trägt dann
`split: "degree_days"` (additiv). Fehlen für den Abstand Temperaturen, teilt sie nach Tagen und trägt
`split: "days"`, `split_reason: "no_temperatures"`. Ohne Teilung fehlen beide Felder. Die Summe eines ganzen
Ableseabstands bleibt ([Grundlagen](../verstehen/00-overview.md#mengenaufteilung-bei-preisänderung-seit-v3150)).
In `GET …/bills/{id}/check` heißt der Grund `price_change_inside` gleich; die KI-Schnittstelle (`check_bill`) nennt
die geteilten Abschnitte als `quantity_split` (`from`, `until`, `method`, `reason`).

**Kosten *(v3.1.0, additiv)*.** Jede Zeile trägt zusätzlich die Kosten des
Abschnitts, gerechnet mit denselben Bausteinen wie Monatszeilen und Saldo
(Vertragsabschnitte, Preis am Tag, feste Kosten je Monat nach Kalendertagen;
Schattenverträge zählen nicht):

| Feld | Bedeutung |
|---|---|
| `ct_per_kwh` | Arbeitspreis des Abschnitts (ct je kWh; nicht bei Wasser). Seit v3.12.0 hat jeder Abschnitt genau einen, auch bei Gas |
| `energy_cost` | Verbrauchskosten: Menge × Arbeitspreis (`kwh × ct_per_kwh / 100`); `null`, wenn ein Preis fehlt |
| `fixed_cost` | feste Kosten: Grundpreis, bei Fernwärme dazu Leistungs- und Messpreis ([Verträge](#verträge-fernwärme-fixkosten-warnings-v310-additiv)) |
| `fixed_days` | Tage, über die die festen Kosten laufen |
| `contract_id` | der Vertrag des Abschnitts |
| `tw_m3`, `tw_cost`, `sw_m3`, `sw_cost`, `nw_cost` | nur Wasser: Trinkwasser (Arbeits- und Grundpreis), Schmutzwasser und Niederschlagswasser. Die Schmutzwassermenge folgt der Basis des Vertrags: Trinkwasser, ein eigener Zähler (`separater_zaehler`) oder Trinkwasser abzüglich der Abzugszähler (`trinkwasser_minus_abzug`) — deren Menge im selben Abschnitt, tagesgenau *(seit v3.6.0; bis v3.5 nur mit Basis Trinkwasser, sonst `null`)*. `energy_cost` = Trink- + Schmutzwasser je m³, `fixed_cost` = Grundpreis + Niederschlagswasser |

`totals` additiv: `energy_cost`, `fixed_cost`, `bonus` (Boni mit Gutschrift im
Zeitraum), `total` (= `energy_cost + fixed_cost − bonus`) und `price_missing`
(`true`, wenn für einen Teil ein Preis fehlt). Dazu auf oberster Ebene
`utility`. *(v3.13.0)* `totals.fixed_cost` ist der Grundpreis über alle Tage,
einmal gerundet (wie die Saldo-Karte ihn rechnet), nicht die Summe der je
Abschnitt gerundeten `fixed_cost`; `energy_cost` bleibt die Summe der Abschnitte.
Bei Wasser mit Abzugszähler oder eigenem Schmutzwasserzähler zählen auch die
Monatszeilen dessen Menge nur an den Tagen, die der Hauptzähler gemessen hat.

```json
{ "from": "2025-01-01", "to": "2026-01-01", "utility": "strom",
  "rows": [
    { "from": "2025-01-01", "to": "2025-04-01", "to_inclusive": "2025-03-31",
      "days": 90, "reason": "start", "kwh": 812.4,
      "counter_from": 40211.0, "counter_from_kind": "reading",
      "counter_to": 41023.4, "counter_to_kind": "interpolated",
      "ct_per_kwh": 29.8, "energy_cost": 242.1, "fixed_days": 90,
      "fixed_cost": 37.5, "contract_id": "c_strom_003" },
    { "from": "2025-04-01", "to": "2026-01-01", "to_inclusive": "2025-12-31",
      "days": 275, "reason": "price", "kwh": 2190.6, "…": "…" } ],
  "totals": { "days": 365, "kwh": 3003.0, "gaps": 0,
              "energy_cost": 901.47, "fixed_cost": 150.0, "bonus": 0.0,
              "total": 1051.47, "price_missing": false },
  "warnings": [] }
```

Die Werte der Versorgerrechnung selbst hält der Topf `<art>/bills.json`
fest; den Vergleich liefert `GET …/bills/{id}/check`
([Versorgerrechnungen](#versorgerrechnungen-v310)).

### Abrechnungsperioden *(v3.6.0)*

`GET /api/utility/{u}/meters/{id}/billing-periods` (auch
`…/meter-groups/{id}/…` und `/api/utility/{u}/billing-periods` für die ganze
Art) — F1030, GitHub #33. Nur Arten mit Rechnungsprüfung, sonst `400`
`errors.billCheck.unsupportedUtility`. Die eine Quelle für Verbrauchsart,
Übersicht und Analyse im Abrechnungsjahr, den Anhang „Abrechnungsjahre“ und
`monthly.csv?period=billing` (`BillingPeriodService`).

Perioden, aufsteigend: zuerst die erfassten **Versorgerrechnungen**
(`period_from` bis `period_to`, auch kürzer oder länger als ein Jahr;
überlappt eine Rechnung eine frühere, gilt die frühere). Davor, dazwischen und
danach der **Stichtag** der Art (`billing_cycle_anchor_<art>`, 29.02. wirkt
als 28.02.): Eine Lücke wird an den Stichtagen geteilt, die laufende Periode
beginnt am Tag nach der letzten Rechnung und endet am Tag vor dem nächsten
Stichtag. Die erste Periode beginnt mit der ersten Ablesung; davor gibt es
keine. *(v3.14.0)* Eine Analyse-Zäsur verschiebt den Beginn nicht: Sie trennt
Auswertung und Heizmodell (`pre_baseline` an den Monatszeilen), nicht das Geld.
Die Abrechnungsjahre vor ihr bleiben, das laufende rechnet wie die Saldo-Karte
ab dem Stichtag. Bis v3.13 begann die erste Periode an der Zäsur, und die Jahre
davor fehlten. *(v3.6.0, Nachtrag)* Ein
**Lieferantenwechsel** ohne erfasste Rechnung teilt eine Stichtag-Periode: Sie
endet am letzten Tag beim alten Versorger, die nächste beginnt mit dem
Folgevertrag. Wechsel heißt: Folgevertrag eines anderen Versorgers (Anbieter,
sonst Tarifname, ohne Groß/klein) oder desselben erst nach einer Lücke, wenn
sich der alte nicht verlängert (`auto_renews: false`) — dieselbe Regel, nach
der „Abrechnung erwartet“ eine Schlussrechnung erwartet. Eine Lücke ohne
Vertrag ist eine eigene Teilperiode; ein Vertrag, der sich verlängert, läuft
bis zum Tag vor dem Folgevertrag. Bei mehreren Zählern (ganze Art, Gruppe)
schneiden die Wechsel aller Zähler, wie ihre Rechnungen. Den Abschlag eines
Monats mit zwei Verträgen zählt jede Periode (und `…/bills/{id}/check`) je
Vertrag nach dessen Tagen. *(v3.7.0)* Der Stichtag ist der **erste Tag** einer
Periode. **Keine Kurzreste:** Ein Stück unter 14 Tagen zwischen Stichtag und
Wechsel (Stichtag 31-08, Verträge ab 01.09.) geht über den Stichtag hinweg in
die Nachbarperiode auf, nie über einen Wechsel oder eine Rechnung; liegt heute
im Rest, läuft die laufende Periode bis zum übernächsten Stichtag. Die Summen
bleiben dieselben. *(v3.9.0)* Eine Belieferung, die an einem Lieferantenwechsel
beginnt und endet und höchstens 400 Tage dauert, ist eine Periode bis zum
Vertragsende (`ends_at_switch: true`); der Stichtag teilt sie nicht.

| Feld | Bedeutung |
|---|---|
| `anchor` | Stichtag der Art (MM-TT) |
| `suggested_anchor` | Tag nach dem Ende der letzten Rechnung (MM-TT), wenn er vom Stichtag abweicht; ohne Rechnung *(v3.7.0)* der Beginn des Folgevertrags beim jüngsten Lieferantenwechsel, sonst der Tag, an dem mindestens zwei Verträge beginnen; sonst `null` |
| `suggested_anchor_source` | *(v3.7.0, additiv)* `bill`, `contracts` oder `null` — woher der Vorschlag kommt |
| `data_from`, `measured_until` | erste und letzte Ablesung; *(v3.13.0)* `measured_until` ist die letzte **echte** Ablesung (ein als geschätzt erfasster Stand zählt nicht), bei einer Zählergruppe der **früheste** letzte Stand ihrer Mitglieder: dieselbe Regel wie `measured_until` der Saldo-Karte. <!-- doc-claim: billing-group-period-member --> *(v3.14.0)* **Ausnahme:** Ein Mitglied mit Verbrauch je Zeitraum zählt hier nicht, denn das Abrechnungsjahr rechnet nur mit Ständen. Die Saldo-Karte der Gruppe nimmt auch sein Ende (den Tag nach seinem letzten Zeitraum). Die Summe der Art bleibt bei der spätesten echten Ablesung ihrer Zähler |
| `unit_key` | `kwh` oder `m3` (Wasser) |
| `periods[].from`, `until` | Zeitraum, `until` einschließlich |
| `periods[].source`, `bill_id` | `bill` (mit ID der Rechnung) oder `anchor` |
| `periods[].complete`, `running` | ganze, abgeschlossene Periode mit Daten ab Beginn bzw. läuft noch; eine Periode bis zu einem Wechsel bzw. ab einem Folgevertrag gilt als ganz |
| `periods[].ends_at_switch` | *(v3.6.0, additiv)* `true`, wenn die Periode am letzten Tag beim alten Versorger endet (Lieferantenwechsel) |
| `periods[].label` | „2025“ (Kalenderjahr) oder „2025/26“ für ein ganzes Jahr, sonst `null` (die App nennt dann die Daten) |
| `periods[].as_of`, `days` | gerechnet bis zur letzten Ablesung in der Periode (`measured_until`, der Stand gehört zum Folgetag: `as_of` ist der Tag davor); Tage bis dahin. Liegt die Ablesung auf dem letzten Tag der Periode oder *(v3.13.0)* auf dem letzten Tag eines Vertrags (Schlussablesung, Vertrag endet ohne Verlängerung), ist sie der Endstand und `as_of` ist dieser Tag, wie bei einer erfassten Schlussrechnung. *(v3.13.0)* Endet der letzte Vertrag in der Periode vor der letzten Ablesung (kein Folgevertrag, keine Verlängerung, etwa eine Übergabe Tage nach dem Auszug), endet `as_of` an seinem letzten Tag: Tage und Menge wie Saldo-Karte und Schlussrechnung, die Tage danach rechnet kein Vertrag |
| Summe der Art (`GET /api/utility/{u}/billing-periods`) | *(v3.13.0)* die Summe ihrer Ziele: Zähler, die nach einem Gruppenvertrag rechnen, als ihre Gruppe, jeder andere Zähler für sich. Jedes Ziel zählt nach seiner eigenen Grenze wie in seinem Abrechnungsjahr (Gruppe bis zum frühesten letzten Stand ihrer Mitglieder, Zähler bis zu seiner letzten echten Ablesung, der letzte Vertrag bis zu seinem letzten Tag); ein Zähler ohne Ablesung zählt nichts. `as_of` und `days` der Art reichen bis zum spätesten Ziel. Bis v3.12 rechnete die Art alle Zähler bis zum spätesten Stand: Grundpreis und Abschläge einer Gruppe liefen über den frühesten Stand hinaus, und neben einem leeren Hauptzähler zählte die Menge nach dem Vertragsende mit |
| `periods[].contract_end` | *(v3.13.0, additiv, nur wenn zutreffend)* `as_of` ist der letzte Tag des letzten Vertrags; eine Ablesung an diesem Tag ist der Endstand (KI `reading_on`) |
| `periods[].member_as_of` | *(v3.13.0, additiv, nur an der Summe der Art)* je Zähler der letzte Tag, den sein Ziel zählt (`null`: nichts gezählt). Die KI leitet daraus die Herkunft der Zeile ab: Endet ein Ziel vor seiner nächsten Ablesung (am Vertragsende verteilt), heißt die Zeile verteilt, auch wenn die Periode an einer Ablesung des spätesten Ziels endet |
| `periods[].kwh` bzw. `m3` (Gas beide), `energy_cost`, `fixed_cost`, `bonus`, `cost` | wie `bill-check` (`cost` = `total`, nach Abzug des Bonus) |
| `periods[].bonus_items` | *(v3.7.0, additiv)* die Boni der Periode einzeln (`credit_date`, `amount_eur`, `type`, `label`; wie `totals.bonus_items` von `bill-check`) |
| `periods[].advances` | Abschläge tagesanteilig aus der Monatsreihe, wie `…/bills/{id}/check`. *(v3.14.0)* Monate der Spanne ohne Monatszeile zählen aus dem Plan, über dieselben Tage wie Grundpreis und Menge (bis `as_of`), etwa vor der ersten Ablesung in einer Rechnung, die früher beginnt, oder in der Summe der Art bei einem Zähler, der später abgelesen wird als die anderen; bis v3.13 fehlten sie. „Rechnung prüfen“ zählt den ganzen Zeitraum der Rechnung, das Abrechnungsjahr nur bis `as_of`: Endet es vor dem Ende der Rechnung, weichen beide ab. Raten mit Rhythmus und *(v3.13.0)* mit „ganze Rate am Fälligkeitstag“ jede Rate ganz in der Periode ihres Tags. *(v3.13.0)* Deckt ein Vertrag einen Monat nur zum Teil (`contract_from`, `contract_until` der Monatszeile), zählt sein Abschlag nach seinen Tagen, nicht noch einmal nach dem Kalendermonat |
| `periods[].special` | Sonderzahlungen mit Datum in der Periode: `extra_advances`, `refunds`, `surcharges` |
| `periods[].co2_kg`, `periods[].months[].co2_kg` | CO₂ aus den Monatszeilen. *(v3.15.0)* Liegen alle Tage einer Zeile in der Periode, zählt ihr CO₂ ganz, sonst nach dem Anteil ihrer Menge in der Periode (CO₂ = Menge × Faktor). Bis v3.14 teilte die Periode das CO₂ einer Zeile noch einmal nach den Tagen des Kalendermonats: Am ersten und letzten Monat der Ablesungen fehlte so ein Teil (erste Ablesung am 17.03.: 25,0 statt 51,6 kg), und ein am Stichtag geteilter Monat folgte den Tagen statt der Menge. *(v3.15.1)* Teilt der Vertrag einen Monat nach Gradtagzahlen (`billed_by`), ist es die gemessene Menge dieser Teilung × Faktor der Zeile, also dieselbe Menge wie `kwh` der Periode; bis v3.15.0 zählte das CO₂ dort nach Tagen |
| `periods[].balance` | `cost − advances − extra_advances`; positiv = Nachzahlung. Rück- und Nachzahlungen gleichen eine frühere Abrechnung aus und zählen nicht mit |
| `periods[].invoice` | nur bei `bill`: `amount_eur`, `advances_paid_eur`, `result_eur`, `energy_kwh` bzw. `volume_m3` der Rechnung |
| `periods[].months[]` | nur mit `?months=1`: Kalendermonate, erster und letzter als Teilmonat (`ym`, `from`, `until`, `days`, Menge, `cost`, `kwh_cost`, `base_price_eur`, `bonus_eur`, `advance_eur`, `co2_kg`) |
| `periods[].months[].heat_adjusted` | *(v3.15.0, additiv, GitHub #92)* nur bei Arten mit Wetterbezug (Gas, Fernwärme), sonst fehlt das Feld wie an `monthly[]`: witterungsbereinigt aus denselben Monatszeilen wie `…/consumption`. Je Zähler die gemessene Menge des Monats in der Periode (bei der Rest-Abrechnung die Messung) plus die Bereinigung seiner Monatszeile (`heat_adjusted` − Monatswert), ganz, wenn der Periodenmonat alle Tage der Zeile enthält, sonst nach seinen Tagen. Teilt der Stichtag einen Monat, ergeben beide Teile zusammen den bereinigten Monat. `null`, wenn eine Zeile keinen bereinigten Wert hat (vor einer Zäsur, ohne Temperaturen). An der Periode selbst und ohne `?months=1` kein Feld ([Rechenweg](../verstehen/00-overview.md#felder-je-monat)) |
| `periods[].assumed` | *(v3.11.0, additiv, GitHub #54)* Abschnitte der Periode, die ein Vertrag nur durch Fortschreibung über sein Ende rechnet, während ein anderer Vertrag desselben Ziels sie laut Eintrag beansprucht (`coverage.claimed_by`, [Verträge](#verträge-phase-values_on-v340-additiv)): `[{contract_id, name, from, until, claimed_by, claimed_name, claimed_until}]`, `from`/`until` einschließlich und in der Periode, `name` „Versorger · Tarif“, `claimed_until` das eingetragene Ende des anderen. Leer, wenn nichts angenommen ist; die Rechnung bleibt dieselbe |
| `periods[].no_contract` | *(v3.12.0, additiv)* `true`, wenn in der Periode kein Vertrag rechnet: Eine 0 ist dann kein ausgeglichener Saldo. Die KI-Schnittstelle nennt dort keinen Betrag und keinen Satz |
| `periods[].advance_vs_cost` | *(v3.11.0, additiv)* `{factor}` (eine Nachkommastelle), wenn in einer abgeschlossenen Periode (vollständig, vorbei, mit Preisen, Kosten über 0) die Abschläge mindestens `ContractService::ADVANCE_COST_FACTOR` (2)-mal so hoch sind wie die Kosten, sonst `null` — Datenplausibilität, kein Rechtsbefund |
| `periods[].prev_same_span` | *(v3.10.0, additiv, GitHub #36)* nur an der jüngsten Periode mit Daten: der Vergleich für den Trendpfeil im Abrechnungsjahr (`from`, `until` einschließlich, `days`, Menge wie oben, `cost`, `bonus`, `price_missing`, `whole`, `basis`). `basis: "period"`: dieselbe Spanne der Periode davor, gleich viele Tage ab deren Beginn; `whole: true`, wenn die Periode bis zu ihrem Ende gerechnet ist, dann die ganze Periode davor. Gibt die Periode davor keinen fairen Vergleich her (sie fehlt, ist nur ein Teil, beginnt mehr als 31 Tage neben „ein Jahr früher“, etwa nach einem Lieferantenwechsel mitten im Jahr, oder ist kürzer als die Spanne), gilt `basis: "calendar"`: dieselben Kalendertage ein Jahr früher, unabhängig von Perioden und Lieferant; ein 29. Februar wird dort zum 28. Februar. `null` unter 14 Tagen oder wenn die Daten erst nach dem Beginn dieser Kalendertage anfangen. Die Übersicht zeigt daraus den Trendpfeil im Abrechnungsjahr |

Subzähler zählen in der ganzen Art nicht mit (sie stecken im Elternzähler),
eine Gruppe ist die Summe ihrer Mitglieder; feste Kosten und Abschläge eines
Gruppenvertrags trägt das erste Mitglied.

`monthly.csv?period=billing` (auch mit `format=local`): Spalten Von, Bis,
Grundlage, Tage, Verbrauch, Kosten, Abschläge, zusätzliche
Abschlagszahlungen, Saldo, vollständig; *(v3.7.0, additiv am Ende)* Bonus und
Kosten ohne Bonus (die Zahl der Kachel „Kosten“ und des Jahresberichts) —
„Kosten“ bleibt nach Abzug des Bonus; Dateiname `…-abrechnungsjahre-…`. Die
Monatsübersicht im Format „local“ hat *(v3.7.0)* als letzte Spalte den Bonus
des Monats; die Monatsübersicht im Format 1 behält ihre Spalten.
Ein anderer Wert für `period` als `calendar` oder `billing` ist `400`
`errors.export.periodInvalid`.

### Versorgerrechnungen *(v3.1.0)*

Die Rechnung des Versorgers mit ihren eigenen Zahlen — Grundlage für den
Vergleich mit der eigenen Rechnung, für das Buchen des Ergebnisses und für die
CO₂-Angaben (Paket H5, B3/UI-35). Für dieselben Arten wie die
Rechnungsprüfung, sonst `400` `errors.billCheck.unsupportedUtility`.
Stabilitätsklasse B. Schritt für Schritt:
[Jahresabrechnung](../anleitungen/jahresabrechnung.md#7-laut-rechnung-erfassen-vergleichen-buchen).

Topf `<art>/bills.json` (Schema 1.7.0, in der Sicherung), ein Eintrag (Beispielwerte):

```json
{ "id": "b_3f9c0a1d2e4b", "meter_id": "m_gas_main", "contract_id": null,
  "kind": "annual", "period_from": "2025-01-01", "period_to": "2025-12-31",
  "issued_on": "2026-02-10",
  "invoice": { "energy_kwh": 16437, "amount_eur": 1667.5, "advances_paid_eur": 1800,
               "result_eur": -132.5 },
  "items": [ { "label": "Messstellenbetrieb", "amount_eur": 12.5, "kind": "other" } ],
  "co2": { "emissions_kg": 2981.5, "cost_eur": 163.98 },
  "attachment_ids": [ "att_0b1c2d3e4f5a6b7c" ],
  "special_payment_id": null, "note": "",
  "created_at": "2026-02-14T18:20:05+01:00" }
```

| Feld | Bedeutung |
|---|---|
| `meter_id` | Zähler; ohne Angabe der Standardzähler der Art. Unbekannt → `404` `errors.common.meterNotFound` |
| `contract_id` | optional: der Vertrag, in den `book` bucht; ohne Angabe der Vertrag, der am Ende des Zeitraums galt |
| `kind` | `annual` (Jahresabrechnung, Standard), `final` (Schlussrechnung), `interim` (Zwischenrechnung) |
| `period_from`, `period_to` | abgerechneter Zeitraum, **beide einschließlich**; kein Datum oder Beginn nach Ende → `400` `errors.bill.periodInvalid` |
| `issued_on` | Rechnungsdatum (optional) — Datum der Buchung und Beginn der CO₂-Frist (der Tag, an dem der Lieferant abgerechnet hat) |
| `invoice` | `energy_kwh` (bei Wasser `volume_m3`), `amount_eur` (Rechnungsbetrag brutto), `advances_paid_eur`, `result_eur` (**positiv = Nachzahlung**, negativ = Guthaben; ohne Angabe `amount_eur − advances_paid_eur`), `net` (optional, wird nur gespeichert). Jeder Wert optional; keine Zahl oder außerhalb des Bereichs → `400` `errors.bill.amountInvalid` |
| `items` | weitere Posten `{label, amount_eur, kind}` mit `kind` ∈ `levy` (Umlage), `fee` (Gebühr), `credit` (Gutschrift), `other` (Standard), *(v3.11.0)* `metering` (Entgelt für den Messstellenbetrieb); Bezeichnung höchstens 120 Zeichen. *(v3.11.0, optional)* je Posten `basis` (`net`/`gross`, wie gedruckt) und `vat_pct` (0–30); ungültig → `400` `errors.bill.valueInvalid`. Die App rechnet sie nicht nach |
| `received_on`, `reading_estimated`, `notice` | *(v3.11.0, optional)* Zugang der Rechnung, geschätzte Ränder `{start, end}`, Gebührenbescheid (nur Wasser) — [Neue Felder](#neue-felder-v3110-additiv) |
| `co2` | optional, nur sinnvoll bei Gas: `{emissions_kg, cost_eur?, stated_factor?}` — Emissionen und CO₂-Betrag laut Rechnung, der Betrag **mit Umsatzsteuer**, wie die Rechnung ihn ausweist (CO2KostAufG § 3 Abs. 3; bis v3.1 als netto gelesen), angegebener Faktor in kg/kWh. Gehen beim [CO₂-Preis](#co₂-preis-und-aufteilung-v310) dem Standardfaktor vor |
| `factors` | *(v3.7.0, optional, Gas)* Zustandszahl und Brennwert laut Rechnung je Abschnitt `[{from, to?, zustandszahl, brennwert}]` (Zustandszahl 0,5–1,5, Brennwert 5–20 kWh/m³), etwa aus dem Posteingang; der Vergleich hält sie gegen die [Gas-Umrechnung](einstellungen.md). Ohne Angabe fehlt das Feld |
| `quantity_parts` | *(v3.15.0, optional; Gas, Strom, Fernwärme, Wasser)* **Teilmengen der Rechnung**: Weist die Rechnung den Verbrauch in mehreren Zeilen „Arbeitspreis“ mit eigenem Zeitraum aus (etwa vor und nach einem Preiswechsel), je Zeile `{from, to, kwh, ct_per_kwh?, amount_eur?, basis?, vat_pct?}` wie gedruckt: `from`/`to` einschließlich und im Zeitraum der Rechnung, `kwh` 0 bis 10⁸ (Pflicht), Preis in ct/kWh, Betrag 0 bis 10⁷ €, `basis` `net`/`gross` und `vat_pct` 0–30 wie bei den Posten (ohne `basis` gilt der Preis als brutto). Nach `from` sortiert gespeichert; leer entfernt sie (`null`). **Wasser** je Sparte: `{section, from, to, m3, ct_per_m3?, amount_eur?, basis?, vat_pct?}` mit `section` `trinkwasser` oder `schmutzwasser` (Pflicht; nicht Niederschlagswasser, es rechnet nach Fläche), `m3` 0 bis 10⁷ (Pflicht), Preis in ct je m³ wie im Wasservertrag; nach Sparte und `from` sortiert. Kein Datum, Beginn nach Ende oder außerhalb des Zeitraums → `400` `errors.bill.periodInvalid`; Menge, Preis oder Betrag ungültig → `errors.bill.amountInvalid`; keine Liste → `errors.common.listExpected`; Sparte fehlt oder unbekannt, ungültige `basis`/`vat_pct` → `errors.bill.valueInvalid`. Ohne Angabe fehlt das Feld |
| `attachment_ids` | Belege (`kind: bill_pdf`, sonst `other`); ein aus der Liste entfernter Beleg wird gelöst, `ref.type` des Belegs ist `bill` |
| `special_payment_id` | gesetzt, sobald das Ergebnis gebucht ist |
| `note`, `created_at` | Notiz (höchstens 2000 Zeichen), Zeitpunkt des Anlegens |

`GET …/bills` liefert die Rechnungen nach `period_to` absteigend, `?meter_id=`
nur die eines Zählers. `POST` antwortet `201` mit der Rechnung, `PATCH` ändert
nur die mitgeschickten Felder, `DELETE` antwortet `{deleted: true}`. Unbekannte
ID → `404` `errors.bill.notFound`. Ein Zähler mit Rechnungen lässt sich nicht
löschen (`errors.meter.hasBills`).

**Vergleich — `GET …/bills/{id}/check`.** Rechnet den Zeitraum der Rechnung
mit der Rechnungsprüfung nach (`period_to` einschließlich) und stellt beides
gegenüber:

```json
{ "bill_id": "b_3f9c0a1d2e4b", "utility": "gas", "meter_id": "m_gas_main", "group_id": null,
  "period_from": "2025-01-01", "period_to": "2025-12-31",
  "ours": { "kwh": 16437.2, "energy_cost": 1512.22, "fixed_cost": 142.8, "bonus": 0.0,
            "items_total": 12.5, "total": 1667.52, "advances": 1800.0 },
  "invoice": { "energy_kwh": 16437, "amount_eur": 1667.5, "advances_paid_eur": 1800, "result_eur": -132.5 },
  "delta": { "kwh": -0.2, "kwh_pct": 0.0, "eur": -0.02, "eur_pct": 0.0 },
  "verdict": "ok",
  "reasons": [ "factor_change_inside", "items_not_modelled" ],
  "rows": [ "… wie bill-check …" ] }
```

| Feld | Bedeutung |
|---|---|
| `group_id` | ID der Zählergruppe, wenn ein Gruppenvertrag den Zeitraum berührt: Dann rechnet die App die ganze Gruppe nach (HT und NT einer Rechnung), auch wenn die Rechnung an einem Mitglied erfasst ist; sonst `null` |
| `ours` | nachgerechnet: Menge (`kwh` bzw. `m3`), `energy_cost`, `fixed_cost`, `bonus`, `items_total` (Summe der weiteren Posten), `total` = Verbrauchskosten + feste Kosten − Bonus + weitere Posten, `advances` (Abschläge im Zeitraum laut Zahlungsplan, anteilig nach Tagen; `null` ohne Abschläge; *(v3.14.0)* ab Beginn des Zeitraums wie `fixed_cost`, auch vor der ersten und nach der letzten Ablesung; ein Abschlag nach dem Ende des Zeitraums zählt nicht mit, auch wenn die Rechnung ihn vor ihrem Datum nennt, und ist kein Grund in `reasons`) |
| `delta` | Rechnung − nachgerechnet: Menge absolut und in % (`kwh_pct` bzw. `m3_pct`), Betrag in € und % |
| `verdict` | `ok`, wenn die Menge um höchstens 1 % und der Betrag um höchstens 1 % **oder** 2 € abweicht; *(v3.7.0)* `no_prices`, wenn die Menge passt (oder fehlt), aber für einen Teil des Zeitraums ein Preis im Vertrag fehlt (oder ein Vertrag) und der Betrag deshalb nicht nachzurechnen ist; sonst `check` (eine abweichende Menge bleibt `check`). `null`, wenn die Rechnung weder Menge noch Betrag nennt |
| `reasons` | mögliche Gründe: `estimated_reading_at_boundary` (geschätzter oder interpolierter Stand an einem Rand des Zeitraums; *seit v3.7.0* nur dort, und eine Ablesung am letzten Tag bzw. am Tag vor dem ersten gilt als Grenzstand wie auf der Rechnung), `price_change_inside`, `factor_change_inside` (Gas: Die Gas-Umrechnung wechselt im Zeitraum, die Rechnung nennt ihre Werte nicht), *(v3.7.0)* `factor_mismatch` (Brennwert oder Zustandszahl laut Rechnung weichen von der Gas-Umrechnung ab), `items_not_modelled` (weitere Posten übernommen, nicht nachgerechnet), `price_missing`, `gaps` (Abschnitte ohne Zählerstände; nicht der eine Tag nach einem Grenzstand am letzten Tag), *(v3.12.0)* `decrease` (im Zeitraum fällt der Zählerstand; diese Abschnitte zählen nicht als `gaps`); *(v3.15.0)* `quantity_parts` (die Teilmengen der Rechnung rechnen den Arbeitspreis; `price_change_inside` entfällt dann), `parts_incomplete` (die Teilmengen decken den Zeitraum nicht, gerechnet wird ohne sie), `parts_section_missing` (Wasser: für eine Sparte, die der Vertrag im Zeitraum berechnet, fehlen die Teilmengen; gerechnet wird ohne sie), `part_price_differs` und `part_amount_differs` (in einem Teil weicht der Preis vom Vertrag ab bzw. ergibt Menge × Preis nicht den Betrag: nur ein Grund, das Urteil folgt der Summe, 1 % bzw. 2 €) |
| `boundaries` | *(v3.7.0)* Ableseart an den Rändern `{start, end}`: `reading` (Ablesung am ersten Tag bzw. am Tag nach dem letzten), `reading_adjacent` (am Tag davor bzw. am letzten Tag), `reading_estimated`, `interpolated` oder `null` (keine Ablesung davor bzw. danach); bei einer Gruppe das schwächste Mitglied |
| `price_missing_at` | *(v3.7.0)* wo der Preis fehlt: `[{from, to, contract_id, provider?, meter_id?}]`, `to` einschließlich, `contract_id` `null` ohne Vertrag — bei jedem Urteil, also auch bei `check` mit abweichender Menge (die Seite zeigt dann denselben Hinweis samt Sprung zu den Verträgen) |
| `factor_mismatches` | *(v3.7.0, Gas)* je Tag mit abweichenden Werten `{from, invoice: {zustandszahl, brennwert, kwh_per_m3}, list: {…}}`; leer, wenn die Gas-Umrechnung den Wechsel wie die Rechnung kennt |
| `rows` | die Abschnitte der Rechnungsprüfung — die Einstufung oben ändert an ihnen nichts. *(v3.9.0)* Liegt die letzte Ablesung auf dem letzten Tag, ist sie der Endstand: der eine Tag danach hat die Menge 0 und ist keine Lücke mehr (auch in `bill-check` und im Abrechnungsjahr) |
| `ours.quantity_until` | *(v3.9.0, additiv)* steht `end_reading_on` an der Rechnung (dein gemeldeter Stand, den der Versorger auf das Zeitraumende datiert), zählen Menge und Arbeitspreis bis zu diesem Tag, feste Kosten über den ganzen Zeitraum |
| `quantity_parts` | *(v3.15.0, additiv, nur bei einer Rechnung mit Teilmengen)* „Rechnung prüfen“ je Teilmenge: `{covers, used, sum_kwh, invoice_kwh, ours_kwh, parts[]}`. `covers`: Die Teile decken den Zeitraum lückenlos und ohne Überschneidung. `used`: Dann (und wenn jeder Teil einen Preis im Vertrag hat) rechnet `ours.energy_cost` mit den Mengen der Rechnung und den Preisen des Vertrags, die eigene Aufteilung aus den Ablesungen steht daneben als `ours.energy_cost_estimate`; `ours.kwh` bleibt deine Messung über den ganzen Zeitraum (mit `end_reading_on` bis zu diesem Tag). Nennt die Rechnung keine Gesamtmenge, vergleicht `delta` mit `sum_kwh`. Je Teil `{from, to, days, kwh, ct_per_kwh, amount_eur, basis, vat_pct}` wie gedruckt, `gross_ct`/`gross_amount_eur` (netto nur mit Satz in brutto, sonst `null`), `contract_ct` (Arbeitspreis des Vertrags; wechselt er im Teil, das Mittel der eigenen Abschnitte und `contract_ct_mixed: true`; *(v3.15.1, #154)* ohne eigene Menge im Teil der Preis aus dem Vertrag, wenn es über alle Tage derselbe ist, sonst `null`), `ours_amount_eur` (= `kwh` × `contract_ct`), `estimate_kwh` (was deine Stände über die Tage des Teils sagen, dieselbe Aufteilung wie Saldo und Abrechnungsjahr; *(v3.15.1)* `null` ohne eigene Menge), `price_ok` (brutto um höchstens 0,01 ct/kWh vom Vertrag entfernt; `null` ohne Vergleich), `amount_ok` (Menge × Preis = Betrag in der Basis der Zeile, auf 2 Cent plus 0,005 ct je kWh). **Wasser** je Sparte: `{covers, used, missing_sections, sum_m3, invoice_m3, ours_m3, parts[]}`, je Teil `section`, `m3`, `ct_per_m3`, `estimate_m3` statt der Felder in kWh, `contract_ct` ist der Arbeitspreis der Sparte in ct je m³ (je Abschnitt der Preis seines ersten Tags, wechselt er im Teil, das Mittel nach Menge). `used` erst, wenn jede Sparte, die der Vertrag im Zeitraum berechnet, Teile hat (`missing_sections` sonst) und jede Sparte den Zeitraum lückenlos deckt; `sum_m3` ist die Summe der Teile Trinkwasser und steht für eine fehlende Menge der Rechnung; `estimate_m3` beim Schmutzwasser nach seiner Basis im Vertrag. Die Rechenprobe erlaubt 2 Cent plus 0,5 ct je m³ (halber Schritt eines in € je m³ mit zwei Stellen gedruckten Preises) |
| `ours.energy_cost_estimate` | *(v3.15.0, additiv)* nur mit `quantity_parts.used`: der Arbeitspreis nach der eigenen Aufteilung aus den Ablesungen (ohne Teilmengen wäre das `energy_cost`) |

**Buchen — `POST …/bills/{id}/book`.** Legt das Ergebnis (`invoice.result_eur`)
als Sonderzahlung (F1003) im Vertrag an: positiv als `nachzahlung_ohne`,
negativ als `rueckzahlung_ohne` — **ohne Auswirkung auf den Abschlag** —,
Betrag ohne Vorzeichen, Datum = `issued_on`, sonst der Tag nach `period_to`,
Notiz „Jahresabrechnung {von} – {bis}“ in der Sprache der Anfrage. Vertrag:
`contract_id`, sonst *(seit v3.7.0)* der Vertrag, der am `period_to` gilt
(auch ein weiterlaufender), wenn er mehr als die Hälfte der Tage abrechnet;
sonst der, der mehr als die Hälfte abrechnet (etwa der alte Vertrag einer
Schlussrechnung, die einen Tag über sein Ende reicht); sonst der am
`period_to` — jeweils auch ein Gruppenvertrag der Gruppe, zu der der Zähler
gehört (ohne Schattenverträge). Bis v3.6 nahm die App ohne Vertrag am
`period_to` den jüngsten Vertrag des Zählers, auch wenn er den Zeitraum gar
nicht berührte. Antwort: die Rechnung mit `special_payment_id`
und `contract_id`. **Einmal je Rechnung** — ist schon gebucht, ändert ein
weiterer Aufruf nichts und liefert die Rechnung unverändert. Ohne Ergebnis
(fehlt oder 0) → `400` `errors.bill.noResult`, ohne Vertrag → `400`
`errors.bill.noContract` (die Meldung nennt den Zeitraum). Wer die Rechnung löscht, behält die gebuchte
Sonderzahlung im Vertrag.

*(v3.5.0, [#34](https://github.com/Bingerminger/energietracker/issues/34))*
Auch beim Wasservertrag: Bis v3.4 antwortete der Aufruf dort mit
`special_payment_id`, der Vertrag verwarf die Sonderzahlung aber still. Eine
so „gebuchte“ Rechnung liefern die Abfragen jetzt mit `special_payment_id: null`,
solange ihr Vertrag das Feld `special_payments` gar nicht hat — sie lässt sich
dann buchen. Übernimmt ein Vertrag die Sonderzahlung nicht, antwortet `book`
mit `500` statt „gebucht“.

### Auszahlungen der Einspeisung *(v3.13.0)*

Was der Netzbetreiber für die Einspeisung überwiesen hat. Topf
`feed_in_payouts.json` (in der Sicherung, Schlüssel `feed_in_payouts`; die Datei
entsteht mit der ersten Auszahlung, kein Schemaschritt), ein Eintrag:

```json
{ "id": "fip_0123456789ab", "meter_id": "m_pv_einspeisung_main", "date": "2026-03-31",
  "amount": 120.00, "period_from": "2025-07-01", "period_until": "2026-06-30",
  "note": "Abschlag Halbjahr", "source": "manual", "created_at": "2026-03-31T18:02:11+02:00" }
```

| Feld | Bedeutung |
|---|---|
| `meter_id` | Zähler der PV-Einspeisung (sonst `400`, `errors.feedInPayout.meterInvalid`) |
| `date` | Tag der Gutschrift, `JJJJ-MM-TT` |
| `amount` | Betrag in der Währung der Installation, ungleich null, höchstens 1.000.000 (eine Rückforderung negativ) |
| `period_from`, `period_until` | optional, beide oder keiner: der Zeitraum, den die Auszahlung abrechnet, `period_until` einschließlich |
| `note` | optional, höchstens 500 Zeichen |
| `source` | `manual` (Standard) oder `inbox` |

**Zuordnung zum Abrechnungsjahr.** Mit Zeitraum zählt die Auszahlung anteilig
nach Tagen, die in das Abrechnungsjahr fallen (die Jahresabrechnung für 2025,
im Februar 2026 überwiesen, zählt für 2025); ohne Zeitraum am Tag der
Gutschrift. Es zählt nur, was bis heute gutgeschrieben ist.

**Saldo-Karte.** `contract-status` der Einspeisung trägt an der laufenden Zeile
additiv `payouts`:

```json
"payouts": { "from": "2026-01-01", "until": "2026-12-31", "received": 159.51, "count": 2,
             "open": 1.20, "open_at_settle": 282.44 }
```

`received` = erhalten im Abrechnungsjahr, `open` = `current_balance` −
`received` (bis heute), `open_at_settle` = `projected_end_balance` − `received`.
Vorzeichen wie der Saldo der Einspeisung: positiv = der Netzbetreiber schuldet
noch, negativ = mehr ausgezahlt als erwartet. `current_balance`,
`projected_end_balance` und `verdict` bleiben der Anspruch ohne Auszahlungen.
Ohne erfasste Auszahlung ist `received` 0 und die Karte zeigt wie bisher den
Anspruch.

*(v3.15.0, #128)* **Mit Abschlagsplan** (`feed_in_plan`) sind `current_balance`
und `projected_end_balance` schon Vergütung minus Abschläge. In den Monaten des
Plans zählt der Plan: Eine Auszahlung mit Zeitraum zählt nur mit ihren Tagen
außerhalb davon; eine ohne Zeitraum gilt als Abschlag des Vormonats (§ 26
Abs. 1 EEG: zum 15. für den Vormonat) und zählt nur, wenn der Plan am Ersten
des Vormonats nicht gilt (ins Abrechnungsjahr fällt sie weiter nach dem Tag der
Gutschrift). Die übrigen bleiben in der Liste und stehen als Anzahl in `payouts.in_plan`
(additiv, nur wenn größer 0), damit ein Abschlag, der schon als Auszahlung
eingetragen war, nicht doppelt zählt. `payouts.paid_to_date` (additiv, nur mit
Plan) ist „Bereits ausgezahlt“ der Karte: `advance_paid` plus `received`;
`/api/summary` reicht es als `contract.payouts_paid_to_date` weiter, die KI als
`payouts_paid_to_date`. Gezahlt ist ein Abschlag ab seinem Zahltag: der für
Monat M am 15. des Monats M + 1 (§ 26 Abs. 1 EEG, Länderkern
`FEED_IN_ADVANCE_PAY_DAY`), eine Zeile mit eigenen Terminen oder Rhythmus an
ihrem Tag. Bis dahin zählt er in `advance_remaining` und in der Erwartung zur
Abrechnung. Ohne Wettermodell reicht die Vergütung nur bis zur letzten
Ablesung; liegt sie vor heute, steht additiv `feed_in_window` an der Zeile:
`until` (Tag der Ablesung), bis zu dem `current_balance`, `advance_paid` und
`payouts.open` rechnen, und `advance_paid_today` (die Abschläge, die bis heute
gezahlt sind; `paid_to_date` zählt diese).

**Rechte und Verlauf.** Erfassen, ändern und löschen dürfen Verwalter und
Mitglieder (wie bei Rechnungen), ein Schlüssel mit Bereich `read` nicht. Jede
erfasste Auszahlung steht im Verlauf (`activity`, Art `feed_in_payout`); beim
Löschen wird ihr Eintrag durchgestrichen. `DELETE` antwortet mit dem gelöschten
Eintrag, damit die Oberfläche ihn bei „Rückgängig“ neu anlegen kann.

### CO₂-Preis und Aufteilung *(v3.1.0)*

Paket H4. Beide Routen rechnen nur in Ländern mit CO₂-Schema
(`Countries::co2Scheme`, heute nur Deutschland: `behg`) und antworten sonst mit
`supported: false` und einem Hinweis in `note`. `?year=` ist das Jahr (2021–2100,
Standard: Vorjahr); ein anderes → `400` `errors.co2.yearInvalid`.
Stabilitätsklasse B. Hintergrund: [CO₂-Preis im Brennstoff](../verstehen/16-co2-preis.md),
[CO₂-Kosten mit dem Vermieter teilen](../anleitungen/co2-aufteilung.md).

**`GET /api/co2-costs?year=2025`** — der CO₂-Preis, der im Arbeitspreis von Gas,
Heizöl und Fernwärme steckt (CALC-27). Ein **Ausweis, kein Aufschlag**:

```json
{ "supported": true, "scheme": "behg", "year": 2025,
  "rows": [
    { "utility": "gas", "kwh": 10000.0, "factor_kg_per_kwh": 0.18139,
      "emissions_kg": 1813.9, "price_eur_t": 55.0,
      "cost_eur_net": 99.76, "cost_eur_gross": 118.72, "ct_per_kwh": 1.187,
      "source": "computed", "vat": 0.19, "approx": false, "coverage_days": 365 } ],
  "total": { "emissions_kg": 1813.9, "cost_eur_net": 99.76, "cost_eur_gross": 118.72 },
  "per_m2": { "kg": 18.1, "area_m2": 100.0, "stage": 3, "landlord_share_pct": 20 },
  "price": { "eur_t": 55.0, "assumed": false },
  "vat": 0.19, "note": null }
```

| Feld | Bedeutung |
|---|---|
| `rows[]` | je Verbrauchsart (`gas`, `heizoel`, `fernwaerme`, `waerme`) eine Zeile, wenn es Emissionen und einen Preis gibt. Gezählt werden Zähler, die in die Summen eingehen (keine Subzähler; bei Heizwärme nur die Rolle `consumption`) |
| `kwh` | Verbrauch des Kalenderjahres. *(v3.15.1)* Teilt der Vertrag dieses Jahr nach Gradtagzahlen (`billed_by` an einer Monatszeile), ist es die Menge dieser Teilung, wie im Teiljahr und im Abrechnungsjahr; bis v3.15.0 die Summe der Monatswerte |
| `factor_kg_per_kwh` | Standardfaktor des BEHG — Gas 0,18139 (je kWh Brennwert), Heizöl 0,2664 (je kWh Heizwert) —, bei Fernwärme `co2_g_per_kwh` des Vertrags / 1000, bei Heizwärme der Faktor des Energieträgers (`waerme_energietraeger`, nur Gas oder Heizöl); bei Werten aus der Rechnung Emissionen ÷ Verbrauch |
| `source` | `bill` (Versorgerrechnungen, deren Zeitraum im Jahr endet und die `co2.emissions_kg` tragen — summiert, *(v3.15.1)* dazu der Verbrauch der übrigen Tage × Faktor, s. `estimated_emissions_kg`), `contract` (Fernwärme mit Netzfaktor) oder `computed` (Verbrauch × Standardfaktor). In dieser Reihenfolge; Fernwärme ohne Netzfaktor, Pellets und Strom erscheinen nie |
| `price_eur_t` | maßgeblicher Preis des Jahres: Einstellung `co2_price_eur_t_years`, sonst Länderprofil (DE 2021: 25, 2022: 30, 2023: 30, 2024: 45, 2025: 55, 2026: 60, 2027: 65), sonst der letzte bekannte Wert (`price.assumed: true`, heute ab 2028). *(v3.15.0)* Fernwärme mit `heat_ets1: "yes"`: der Preis für Wärme aus Anlagen im EU-ETS 1 (`ets1_price.eur_t`) |
| `cost_eur_net` | Emissionen / 1000 × Preis; mit Rechnung deren `co2.cost_eur` ÷ (1 + `vat`) — der Rechnungsbetrag enthält die Umsatzsteuer (CO2KostAufG § 3 Abs. 3). *(v3.15.0)* Rechnungen ohne `co2.cost_eur` tragen Emissionen / 1000 × Preis bei, die anderen ihren Betrag (bis v3.14 fiel dann der Betrag aller weg) |
| `cost_eur_gross` | netto × (1 + `vat`); mit Rechnung deren `co2.cost_eur` (seit v3.2.0; bis v3.1 netto × (1 + `vat`), die Steuer also doppelt); gemischt die Beträge der Rechnungen plus der gerechnete Teil × (1 + `vat`) |
| `estimated_emissions_kg` | *(v3.15.0, nur bei `source: bill`)* Emissionen der Rechnungen ohne `co2.cost_eur`, deren Betrag gerechnet ist. *(v3.15.1)* Dazu die Tage des Jahres ohne Rechnung mit `co2.emissions_kg`: Verbrauch dieser Tage × Faktor, je Zähler. Nicht, wenn eine Rechnung des Zählers vor dem Jahr beginnt (sie zählt ganz), wenn eine mit `co2.emissions_kg`, die in einem anderen Jahr endet, diese Tage trägt, oder wenn eine Rechnung zu keinem gezählten Zähler gehört. Im Teiljahr des Mietverhältnisses zählen Rechnungen nur mit ihren Tagen darin; ein Beginn vor dem Jahr hindert dort nicht |
| `emission_days` | *(v3.15.1, additiv, nur bei mehr als 14 Tagen Abweichung)* für wie viele Tage `emissions_kg` steht (Rechnungen und gerechnete Tage), etwa 457 bei einer Jahresrechnung bis September und einer bis Dezember. Zu wenige Tage erst, wenn das Jahr vorbei ist |
| `heat_ets1` | *(v3.15.0, nur Fernwärme)* Angabe `co2_heat_ets1` am Fernwärmevertrag des Jahres: `yes`, `no` oder `unknown` (auch ohne Angabe) |
| `ets1_price` | *(v3.15.0, Fernwärme mit `yes` oder `unknown`, wenn etwas gerechnet ist)* `{eur_t, invoice_year, assumed}`: CO₂-Preis für Wärme aus Anlagen im EU-ETS 1 nach § 3 Abs. 4 Nr. 4 b CO2KostAufG für Rechnungen aus `invoice_year` (Rechnungsdatum, sonst der Tag nach dem Zeitraum; ohne Rechnung das Jahr nach dem Verbrauch); `assumed`: noch nicht veröffentlicht, der letzte Wert |
| `range_eur_gross` | *(v3.15.0, Fernwärme mit `unknown`)* `[min, max]` brutto zwischen BEHG-Preis und Preis für EU-ETS-1-Wärme; `cost_eur_gross` bleibt der Betrag mit BEHG-Preis |
| `ct_per_kwh` | brutto je kWh in ct |
| `vat` | *(v3.2.0)* angewandte Umsatzsteuer der Zeile: je Monat 19 %, bei `gas` und `fernwaerme` (und Heizwärme aus Gas oder Fernwärme) vom 10/2022 bis 3/2024 7 % (§ 28 Abs. 5 und 6 UStG), für das Jahr nach Verbrauch gewichtet, ohne Verbrauch das Mittel der zwölf Monate. Gas 2023: `0.07`; Heizöl immer `0.19`; Heizwärme nach dem Energieträger (`waerme_energietraeger`) |
| `approx` | `true` bei Heizwärme mit gerechnetem Wert — gezählt wird die Wärme, nicht der Brennstoff |
| `coverage_days` | Tage des Jahres mit Verbrauchsdaten |
| `total` | Summen aller Zeilen, `null` ohne Zeile |
| `per_m2` | Emissionen je m² Wohnfläche (auf eine Nachkommastelle) mit `stage` (1–10) und `landlord_share_pct` nach der Anlage zum CO2KostAufG; Fläche aus dem Mietverhältnis des Jahres (bei `wohnverhaeltnis: miete`), sonst `wohnflaeche_m2`. `null` ohne Zeilen oder Fläche. *(v3.6.0)* `area_assumed`: die Fläche ist nur der Standard (nirgends eingetragen) |
| `price` | `{eur_t, assumed}` |
| `vat` | Regelsatz der Umsatzsteuer auf den CO₂-Preis (`0.19`); den je Zeile angewandten Satz nennt `rows[].vat` |

Stufen (kg CO₂ je m² und Jahr, Obergrenze ausschließlich → Anteil des
Vermieters): < 12 → 0 %, < 17 → 10 %, < 22 → 20 %, < 27 → 30 %, < 32 → 40 %,
< 37 → 50 %, < 42 → 60 %, < 47 → 70 %, < 52 → 80 %, darüber 95 %. Für einen
kürzeren Zeitraum als ein Jahr werden die Grenzen anteilig gekürzt. *(v3.12.0)*
Bei `wohnverhaeltnis: miete` ist das auch der Fall, wenn das Mietverhältnis im
Jahr beginnt oder endet: `per_m2.days` und (Etagenheizung) `days` in
`/api/co2-split` sind die Tage des Mietverhältnisses im Kalenderjahr, sonst die
Tage des Jahres. *(v3.13.0)* Über dieselben Tage zählen Emissionen und Kosten:
`per_m2.kg` und in `/api/co2-split` `emissions_kg`, `co2_cost_eur`,
`landlord_amount_eur` nehmen im Teiljahr nur den Verbrauch an den Tagen des
Mietverhältnisses (tagesgenau aus Ständen bzw. Tankbuch; Emissionen einer
Rechnung nach der Menge in beiden Zeiträumen, ohne Stände nach Tagen); bis v3.12
das ganze Jahr. `per_m2` trägt dann zusätzlich `emissions_kg`, `from`, `to`
(additiv). `rows` und `total` bleiben das ganze Jahr.

**`GET /api/co2-split?year=2025`** — der Anteil des Vermieters an den
CO₂-Kosten (MKT-15). Nur mit `wohnverhaeltnis: miete` und CO₂-Schema, sonst
`{supported: false, year, note}`. Eine Hilfsrechnung, keine Rechtsberatung. Den
Fall bestimmt die App:

- **`central`** (Zentralheizung) — eine Nebenkostenabrechnung des
  Mietverhältnisses, deren Zeitraum im Jahr endet, trägt `co2`
  ([Mietverhältnis](#mietverhältnis-v310)). Die App rechnet aus Emissionen und
  Fläche Stufe, Anteil und Betrag (`co2.cost_eur` × Anteil) nach und vergleicht
  mit den Angaben der Abrechnung.
- **`self_supplied`** (Etagenheizung) — sonst, aus den Zeilen `gas` und
  `heizoel` von `/api/co2-costs`: Kosten **brutto**, Kürzungen aus dem
  Mietverhältnis (`co2_own_appliances` × 0,95; `co2_restriction` `one` × 0,5,
  `both` → 0).

```json
{ "supported": true, "year": 2025, "tenancy_id": "t_1a2b3c4d5e6f", "area_m2": 80.0,
  "case": "self_supplied", "source": "computed",
  "emissions_kg": 2176.7, "kg_per_m2": 27.2, "stage": 5, "landlord_share_pct": 40,
  "co2_cost_eur": 142.46, "landlord_amount_eur": 56.98,
  "checks": [], "reductions": [], "deadline": "2027-02-10",
  "price": { "eur_t": 55.0, "assumed": false }, "utilities": [ "gas" ] }
```

| Feld | Bedeutung |
|---|---|
| `case` | `self_supplied`, `central` oder `null` (keine Gas- oder Heizöldaten und keine CO₂-Angaben; dann `note`) |
| `tenancy_id`, `area_m2` | das Mietverhältnis des Jahres (das jüngste) und seine Wohnfläche (`wohnflaeche_m2`, sonst die Einstellung; `null` ohne) |
| `area_assumed` | *(v3.6.0)* `true`, wenn die Fläche im Mietverhältnis leer und die Wohnfläche nie eingetragen ist — gerechnet wird weiter mit dem Standard (100 m²), die Oberfläche bittet ums Eintragen ([Angenommene Angaben](#angenommene-angaben-assumed_keys-v360)) |
| `emissions_kg`, `kg_per_m2`, `stage`, `landlord_share_pct` | Emissionen, je m² (eine Nachkommastelle), Stufe und Anteil des Vermieters |
| `co2_cost_eur`, `landlord_amount_eur` | CO₂-Kosten des Jahres und der Betrag des Vermieters |
| `source` | `self_supplied`: die Quellen der Zeilen aus `/api/co2-costs`, mit Komma verbunden (etwa `bill` oder `bill,computed`); `central`: `statement` |
| `checks[]` | `central`: `stage`, `share`, `amount` (Abweichung über 0,50 €), `missing_values` (Emissionen oder Fläche fehlen); `self_supplied`: `area_missing` (ohne Fläche keine Stufe), *(v3.15.1)* `bill_days` (die Rechnungen mit CO₂-Angaben passen nicht zum Zeitraum: `emission_days` statt `days`) |
| `estimated_emissions_kg`, `emission_days` | *(v3.15.1, additiv, nur `self_supplied` und nur, wenn gesetzt)* Summe bzw. größte Abweichung der Zeilen aus `/api/co2-costs` |
| `reductions[]` | `own_appliances`, `restriction_one`, `restriction_both` |
| `deadline` | nur `self_supplied`: Frist für die Erstattung (§ 6 Abs. 2: zwölf Monate, nachdem der Lieferant abgerechnet hat) = Rechnungsdatum der Gasrechnung, deren Zeitraum im Jahr endet (`issued_on`, sonst Tag nach dem Zeitraum), + 12 Monate; `null` ohne erfasste Gasrechnung. *(v3.15.1)* Bei mehreren Rechnungen die nächste noch offene (am Tag der Frist ist sie offen), sonst die letzte; nur Rechnungen mit mindestens einem Tag im Mietverhältnis. Bis v3.15.0 immer die der letzten Rechnung |
| `statement_id`, `days`, `stated` | nur `central`: die Abrechnung, die Tage ihres Zeitraums und ihre Angaben `{stage, landlord_share_pct, landlord_amount_eur}` |
| `price`, `utilities` | nur `self_supplied`: Preis wie oben und die Arten der Rechnung (`gas`, `heizoel`) |

**`GET /api/reports/co2-split.pdf?year=2025`** — das Ergebnis als PDF: bei
`self_supplied` ein Anschreiben „Erstattung des Vermieteranteils an den
CO₂-Kosten (CO2KostAufG)“, bei `central` das Prüfergebnis mit den Abweichungen,
immer mit dem Hinweis „Hilfsrechnung … keine Rechtsberatung“. Datei
`energietracker-co2-<jahr>.pdf`, `?inline=1` zeigt sie im Browser statt sie
herunterzuladen. Sprache wie beim PDF-Jahresbericht (ohne `X-ET-Language` die
Standardsprache); eine Sprache ohne PDF-Zeichensatz → `422`
`errors.report.pdfUnsupportedLanguage`.

**Einstellungen:** `co2_price_eur_t_years`, `co2_price_scenario_eur_t`,
`co2_price_scenario_from` ([Einstellungen](einstellungen.md#co₂-preis-v310));
das Szenario steht bei der [Prognose](#get-apiutilityumetersidforecast-v280-erweitert).

### `GET /api/utility/{u}/meters/{id}/stock-history` *(nur Heizöl/Pellets)*

```json
{ "success": true, "data": {
  "capacity": 3000, "capacity_unit": "L", "initial_stock": 2400,
  "days": [ { "date": "2023-01-01", "stock": 2389.4,
              "delivery": 0, "consumption": 10.6, "estimated": false }, … ],
  "anchors": [ { "date": "2023-01-01", "kind": "start", "stock": 2400 },
               { "date": "2025-09-17", "kind": "level", "stock": 1650 } ],
  "estimated_from": "2025-09-17",
  "calibration": "anchors",
  "warnings": []
}}
```

**Seit v2.10.0 (Tankbuch)** kommen Bestand und Verbrauch aus **einer**
Rechnung — derselben, aus der die Monatszeilen, Kosten und die
Effizienzkennzahl kommen. `stock` ist der Bestand am Ende des Tages.
`anchors` sind die Stützstellen (`start` = Anfangsbestand, `full` =
Lieferung „bis voll", `level` = Peilstand); zwischen ihnen ist der
Verbrauch gerechnet, ab `estimated_from` geschätzt (`estimated` je Tag).
`calibration` nennt die Herkunft der Rate: `anchors`, `deliveries`
(Lieferkadenz), `first_delivery` oder `none`. `warnings`:
`inconsistent_level` (`from`, `to`, `excess` — Stände passen nicht
zusammen, dazwischen wird nichts gebucht), `stock_exhausted` (`date` —
rechnerisch leer, nur an geschätzten Tagen geprüft), `no_calibration` (keine
Rate: weniger als 14 Tage zwischen bekannten Ständen, keine zwei Lieferungen
und keine einzelne Lieferung nach einem Anfangsbestand über 0),
`flat_no_temperatures`. Bis v2.9 war die Kurve ein zweites Modell neben der
Kostenrechnung. Details: [Heizöl](../verstehen/05-heizoel.md).

**Monatszeilen** von Heizöl und Pellets (`…/consumption`) tragen seit
v2.10.0 `estimated_days` (Tage nach der letzten Stützstelle) und
`working_price_ct` (effektiver Preis je kWh aus dem gleitenden
Durchschnittspreis des Tankinhalts; bis v2.9 `null`). `cost` rechnet zum
Durchschnittspreis des Tankinhalts, der Anfangsbestand zu
`initial_stock_price_ct` bzw. dem Preis der ersten Lieferung (bis v2.9: 0 €).

### Tank: `tank_levels`, `initial_stock_price_ct`; Lieferung: `fill_to_full` *(v2.10.0, additiv)*

- `PATCH …/meters/{id}` (nur Heizöl/Pellets) mit `tank_levels`: die
  **ganze** Liste `[{date, level, note}]`. Streng: echtes Datum, nicht in
  der Zukunft, ein Stand je Tag, 0 ≤ `level` ≤ Kapazität (+2 %),
  Dezimalkomma erlaubt. Fehler → 400 `errors.meter.invalidTankLevels`,
  `…invalidTankLevelDate`, `…tankLevelFuture`, `…duplicateTankLevel`,
  `…tankLevelInvalid`, `…tankLevelAboveCapacity`.
- `initial_stock_price_ct` (ct je L bzw. kg) beim Anlegen oder per
  `PATCH`; leer/`null` entfernt ihn (dann gilt der Preis der ersten
  Lieferung). Ungültig → 400 `errors.meter.initialPriceInvalid`.
- `POST|PATCH …/deliveries` mit `fill_to_full: true` (auch `"true"`, `1`;
  `"false"` ist falsch): Nach der Lieferung ist der Tank voll. Eine Menge
  über der Kapazität (+2 %) → 400 `errors.delivery.fullAboveCapacity`.
- Strom: `heat_source: true` am Zähler kennzeichnet eine Wärmepumpe —
  er zählt dann in der Effizienzkennzahl. Seit v3.1.0 gleichbedeutend mit der
  Rolle `heat_pump` ([Zählerrollen](#zähler-role-capture-v310-additiv)).

Alle Felder reisen in der Sicherung mit (ganze Datensätze); der CSV-Export der
Lieferungen bleibt unverändert.

### `GET /api/benchmarks/efficiency?year=YYYY`

Seit **v1.4.0** pro Heizquelle:

```json
{ "success": true, "data": {
  "year": 2024, "wohnflaeche_m2": 100,
  "per_source": [
    { "utility": "gas", "label": "Gas", "kwh": 10685.8,
      "kwh_per_m2": 106.9, "class": "D" }
  ],
  "primary":  { "utility": "gas", "label": "Gas", "kwh": 10685.8,
                "kwh_per_m2": 106.9, "class": "D" },
  "combined": { "kwh": 10685.8, "kwh_per_m2": 106.9, "class": "D" },
  "certificate": { "area_m2": 120, "area_factor": 1.2, "kwh": 9681,
                   "kwh_per_m2": 80.7, "dhw_surcharge": 0,
                   "weather_adjusted": true, "complete": true,
                   "class": "C", "months_36": 36,
                   "rules": "geg2024", "fuel_basis": "hi", "fuel_basis_approx": [],
                   "dhw_rule": 20, "months_required": 36, "months_in_window": 36,
                   "upcoming": { "from": "2027-01-01", "rules": "gmodg2027",
                                 "kwh": 10685, "kwh_per_m2": 89, "dhw_surcharge": 0, "class": "C",
                                 "fuel_basis": "hs", "fuel_basis_approx": [], "dhw_rule": 16,
                                 "months_required": 24, "months_in_window": 24 } },
  "thresholds": { "A+": 30, "A": 50, "…": 0 },
  "scale": "geg", "scale_note": null,
  "note": null,
  "total_kwh": 10685.8, "kwh_per_m2": 106.9, "class": "D",
  "breakdown": { "gas": 10685.8 }
}}
```

`per_source` führt jede Heizenergie-Art (Gas, Fernwärme, Heizöl,
Pellets, seit v3.1.0 Heizwärme) **einzeln** auf — ein Haus heizt real meist mit einer Quelle;
mehrere summiert ergäben eine unsinnige Klasse. `primary` =
verbrauchsstärkste Quelle, `combined` = Summe (nur bei bewusst
kombiniertem Heizbetrieb sinnvoll, `note` weist darauf hin). Die
Top-Level-Felder sind rückwärtskompatible Aliase und spiegeln seit
v1.4.0 die **primäre** Quelle. Seit v3.10.0 trägt der Eintrag `strom` additiv
`grid_only: true`, wenn die Wärmepumpe vorn in einer Kaskade mit
Einspeisezählwerk an Z2 hängt: Die Effizienz zählt dann nur ihren Strom aus dem
Netz, Jahresarbeitszahl und Energiefluss auch den selbst genutzten Sonnenstrom.

*(v3.6.0)* `area_assumed`: `true`, wenn `wohnflaeche_m2` nur der Standard ist
(nie eingetragen). Kennzahl und Klasse rechnen weiter damit; die Übersicht und
der Jahresbericht sagen „angenommene Wohnfläche“ und bitten ums Eintragen.

*(v2.7.0)* `scale` nennt die Effizienzskala des eingestellten Landes —
heute nur `geg` (Deutschland). Für andere Länder ist `scale` `null`, alle
`class`-Felder sind `null`, und `scale_note` erklärt den Grund; die
Kennzahl `kwh_per_m2` bleibt. Eine Klasse nach deutschem Recht wäre in
Frankreich (DPE) oder Österreich (HWB) irreführend.

*(v2.10.0)* Jede Quelle trägt `coverage_days` und `complete` (≥ 360 Tage);
**ohne ganzes Jahr keine Klasse** (`class: null`, `note` erklärt es).
Grenzen gelten einschließlich („bis 100" = C). Stromzähler mit
`heat_source: true` (seit v3.1.0: Rolle `heat_pump`) erscheinen als Quelle
`strom`. *(v3.1.0)* Heizwärme (`waerme`) zählt nur mit Zählern der Rolle
`consumption`; die Rolle `heat_pump_output` (Wärmemenge einer Wärmepumpe)
bleibt draußen, sonst stünde dieselbe Wärme neben dem Heizstrom doppelt. `certificate` ist die
energieausweis-nahe Kennzahl: witterungsbereinigt (`weather_adjusted`),
bezogen auf `area_m2` = Wohnfläche × `area_factor` (1,2; 1,35 bei
`gebaeudetyp` efh/rh mit `beheizter_keller`), plus `dhw_surcharge` bei
`warmwasser_dezentral`. `months_36` zählt die Monate mit Heizdaten in den
drei Jahren bis zum Bezugsjahr (Bedeutung unverändert).

*(v3.5.0, additiv)* Die Kennzahl folgt dem Verfahren des Verbrauchsausweises,
das **am Rechentag** gilt (§ 82 GModG; „als würde der Ausweis heute
ausgestellt“), für jedes Bezugsjahr:

| Feld | bis 31.12.2026 | ab 01.01.2027 |
|---|---|---|
| `rules` | `geg2024` | `gmodg2027` |
| `fuel_basis` | `hi` — Heizwert, Gas × 0,906 | `hs` — Brennwert, Gas × 1 |
| `dhw_rule` | 20 (Zuschlag je m² bei dezentralem Warmwasser) | 16 |
| `months_required` | 36 | 24 (zwei Jahre) |

`months_in_window` zählt die Monate mit Heizdaten im Zeitraum der Regel bis
zum Bezugsjahr. `fuel_basis_approx` nennt Verbrauchsarten, die nicht auf
`fuel_basis` umgerechnet sind (ab 2027 `heizoel` und `pellets`: die App zählt
sie nach Heizwert, einen frei zugänglichen Faktor zum Brennwert gibt es
nicht). `upcoming` steht bis zum Inkrafttreten der nächsten Regel da (`from`,
dieselben Felder nach der neuen Regel), danach `null`. Klassengrenzen und
`thresholds` sind in beiden Regeln gleich (Anlage 10).
Formeln: [Grundlagen §7](../verstehen/00-overview.md#7-effizienzklasse).

### Einordnung: `GET /api/benchmarks/comparison` *(v3.1.0)*

Ordnet den Jahresverbrauch an **eigenen Vergleichswerten** ein (Klasse B,
`?year=`, Standard Vorjahr). Tabellen aus Strom- oder Heizspiegel liefert die
App bewusst nicht mit — ihre Nutzung verlangt eine schriftliche Genehmigung
(§ 87b UrhG); die Werte trägt der Haushalt selbst ein
([Einstellungen](einstellungen.md#eigene-vergleichswerte-v310)).

```json
{ "year": 2025, "supported": true, "source": "Stromspiegel 2025",
  "strom": { "kwh": 2950, "complete": true, "own_value": 2800, "delta_pct": 5.4,
             "rating": "near",
             "persons": 2, "building": "house", "dhw_electric": false,
             "special_household": true },
  "heating": [ { "utility": "gas", "kwh_per_m2": 118.4, "weather_adjusted": true,
                 "complete": true, "own_value": 130, "delta_pct": -8.9, "rating": "good" } ],
  "water": { "m3": 88.0, "complete": true, "persons": 2, "reference_l": 122,
             "liters_per_person_day": 121, "index": 99, "delta_pct": -1.0, "rating": "good" },
  "missing": [],
  "area_m2": 120,
  "links": { "stromspiegel": "https://www.stromspiegel.de/",
             "heizspiegel": "https://www.heizspiegel.de/" } }
```

| Feld | Bedeutung |
|---|---|
| `strom` | Haushaltsstrom: alle Stromzähler in Summen **ohne** die Rollen `heat_pump` und `ev_charger`; `null` ohne Werte im Jahr |
| `strom.special_household` | `true` bei PV, Wärmepumpe oder Wallbox — dann passt der allgemeine Stromspiegel nicht |
| `strom.persons`, `building`, `dhw_electric` | die Merkmale, nach denen der Stromspiegel unterscheidet: Personen im Haushalt, `house` (Ein-/Zweifamilien- oder Reihenhaus) oder `flat`, Warmwasser mit Strom (`warmwasser_elektrisch`) |
| `heating[]` | je Heizart (Gas, Heizöl, Pellets, Fernwärme, Heizwärme) kWh je m² Wohnfläche, witterungsbereinigt, wo es das Heizmodell gibt (`weather_adjusted`) |
| `complete` | alle zwölf Monate mit Werten; nur dann gibt es `delta_pct` |
| `own_value`, `delta_pct` | der eigene Vergleichswert (`reference_strom_kwh` bzw. `reference_heat_kwh_m2`) und die Abweichung in % |
| `rating` | *(v3.6.0)* Ampel: `good` am oder unter dem Vergleichswert, `near` bis 10 % darüber, `high` mehr; `null` ohne `delta_pct` |
| `water` | *(v3.6.0)* Wasser der Hauptzähler im Jahr gegen den Richtwert: `liters_per_person_day` = m³ × 1000 / Tage / `persons` (`wasser_personen_anzahl`), `index` = Liter / `reference_l` (`wasser_personen_referenz`) × 100, `delta_pct` = `index` − 100; `rating` nach den Bändern des Wasser-Spar-Index (`good` bis `wasser_sparindex_gut`, `high` ab `wasser_sparindex_warnung`), nur im vollen Jahr; `null` ohne Werte im Jahr oder ohne aktive Verbrauchsart Wasser |
| `missing` | *(v3.6.0)* Einstellungen, die eine Einordnung erst möglich machen, in der Reihenfolge der Einladung auf der Übersicht: `reference_strom_kwh`, `wohnflaeche_m2` (vor `reference_heat_kwh_m2`), `wasser_personen_anzahl` (vor `wasser_personen_referenz`). Wohnfläche und Personen fehlen, bis jemand sie eingetragen hat — der Standard (100 m², 2 Personen) zählt nicht; dann gibt es keine Zeile `heating[]`, `water.persons` ist `0` und `area_m2` `null` ([Angenommene Angaben](#angenommene-angaben-assumed_keys-v360)) |
| `source` | `reference_source`, sonst `null` |
| `links` | die Seiten zur Selbstprüfung — nur für das Land Deutschland, sonst leer; die Übersicht zeigt sie seit v3.6.0 nicht mehr |

### Jahresarbeitszahl der Wärmepumpe *(v3.1.0)*

**Verknüpfung am Zähler.** Ein Heizwärme-Zähler mit der Rolle
`heat_pump_output` (Wärmemenge der Wärmepumpe) nennt in `heat_pump_meter_ids`
die Stromzähler der Wärmepumpe — Stromzähler mit der Rolle `heat_pump`, sonst
`400` `errors.meter.heatPumpLinkInvalid`. Eine leere Liste entfernt das Feld.

**`GET /api/heat-pump?year=`** (Klasse B, Standard Vorjahr, Jahr 1990–2100,
sonst `400` `errors.heatPump.yearInvalid`):

```json
{ "year": 2025,
  "pumps": [ { "heat_meter_id": "m_wp_waerme", "name": "Wärmemenge WP",
    "elec_meter_ids": ["m_wp_strom"], "linked": true,
    "months": [ { "ym": "2025-01", "month": 1, "heat_kwh": 1620.0, "elec_kwh": 520.0,
                  "cop": 3.12, "hdd": 512.3 }, "…" ],
    "months_covered": 12, "heat_kwh": 9000.0, "elec_kwh": 2500.0,
    "jaz": 3.6, "jaz_heating_season": 3.3,
    "by_hdd": [ { "ym": "2025-01", "hdd": 512.3, "cop": 3.12 }, "…" ] } ],
  "reference": { "air_water": 3.4, "ground_water": 4.3 } }
```

```text
Arbeitszahl (Monat) = Wärme / Strom          JAZ = Σ Wärme / Σ Strom
Beispiel: 9.000 kWh Wärme / 2.500 kWh Strom = JAZ 3,6
```

Gezählt werden nur Monate, in denen **beide** Seiten Werte haben (bei mehreren
Stromzählern alle). `jaz_heating_season` rechnet über Oktober bis April.
Seit v3.10.0 zählt in der Kaskade der Sonnenstrom des Strangs mit
([Einspeisung in der Kaskade](#einspeisung-in-der-kaskade-v3100-additiv)); ist er
in einem Monat nicht gemessen (verteilt, auf 0 gesetzt oder nicht von allen
drei Zählwerken abgedeckt), trägt der Monat `estimated: true` und `cop: null`
und fehlt in `by_hdd`. `jaz` und `jaz_heating_season` rechnen weiter über alle
Monate; ihr Strom (und `elec_kwh` des Jahres) zählt einen verteilten Monat mit dem
unbegrenzten Sonnenstrom, damit die Summe über eine Lücke genau stimmt. Die
Monatszeilen zeigen den begrenzten Wert, ihre Summe kann deshalb vom Jahreswert
abweichen.
`reference` sind die Mittelwerte des Fraunhofer-Feldtests „WP-QS im Bestand“
(2025) zur Einordnung. Eine Arbeitszahl wird **nicht** witterungsbereinigt;
`by_hdd` zeigt, wie sie mit den Heizgradtagen schwankt. Welche Energie
mitzählt (Heizstab, Warmwasser, Pumpen), hängt an der Lage der Zähler; je nach
dieser Bilanzgrenze unterscheiden sich Arbeitszahlen derselben Anlage um rund
15 %.

Der Heizwärme-Zähler mit `heat_pump_output` zählt weder in die Summen der
Heizwärme noch in die Effizienzkennzahl: Die Wärmepumpe steht dort schon mit
ihrem Strom.

### `GET /api/export/{u}/deliveries.csv` *(v1.4.2, Heizöl/Pellets)*

CSV mit einer Zeile je Lieferung (Spalten unten). Nur für Heizöl und Pellets;
für kumulative Arten antwortet die Route mit 400
(`errors.csv.notDeliveryBased`) — dort gilt `readings.csv`.

### CSV-Formate *(v3.1.0)*

Die Exporte (`/api/export/{u}/monthly.csv`, `…/readings.csv`,
`…/deliveries.csv`, seit v3.1.0 `…/periods.csv`, und
`/api/export/temperatures.csv`) liefern eine Datei
(`text/csv`, `Content-Disposition: attachment`) in einem von zwei Formaten:

| Parameter | Format | Gedacht für |
|---|---|---|
| `format=1` oder ohne | **Format 1** — stabil, Stabilitätsklasse A (neue Spalten nur hinten) | Skripte, eigene Auswertungen |
| `format=local`, optional `lang=xx` | **Tabelle in einer Sprache** | Excel, LibreOffice, Numbers |

Ein anderer Wert für `format` → 400 mit `code` `errors.export.formatInvalid`.
Die Oberfläche bietet beide unter Einstellungen → Daten und Sicherung → Datenexport an
(„Tabelle (…, empfohlen)“, die Tabelle in der Standardsprache, und „CSV-Format 1
(stabil, für Skripte)“) und merkt sich die Wahl im Browser.

#### Format 1

<!-- doc-claim: csv-format-1 -->
So, wie es seit v1.1.0 ausgegeben wird; `CsvFormatV1Test` hält es seit
v3.1.0 gegen die Dateien unter `tests/fixtures/csv-format-1/` fest. **Neue
Spalten kommen nur hinten hinzu** (Stabilitätsklasse A: nur additiv): in
v3.13.0 drei an `readings.csv`, in v3.15.0 eine (`Uhrzeit`). Bestehende Spalten, ihre Reihenfolge,
Trenner, Zahlen- und Datumsform bleiben Byte für Byte. Skripte lesen darum am
besten nach dem Namen der Spalte, nicht nach ihrer Zahl. **v3.12.0 liest die
neue Datei** (die Spalten, die es nicht kennt, übergeht es; die drei Merker
fehlen danach), **und v3.13.0 liest die alte** (ohne die Spalten bleiben die
Merker eines gespeicherten Stands, wie sie sind).
<!-- /doc-claim -->

- Feldtrenner `;`, Zeilenende CRLF, UTF-8 mit BOM.
- Zahlen mit Dezimalkomma, ohne Tausendertrennung, höchstens vier
  Nachkommastellen, Nullen am Ende entfernt (`1480,5`, `80`, `-0,1`). Leere
  Zelle = kein Wert.
- Datum ISO `JJJJ-MM-TT`, Monat `JJJJ-MM`.
- Wahrheitswerte `ja` und `nein`.
- Eine Zelle mit `;`, `"` oder Zeilenumbruch steht in Anführungszeichen,
  `"` darin verdoppelt.
- **Formelschutz:** Freitext (Zählername, Notiz, Lieferant), der mit `=`,
  `+`, `-`, `@`, Tabulator oder Wagenrücklauf beginnt, bekommt ein
  vorangestelltes `'` — Tabellenprogramme werten ihn dann nicht als Formel
  aus. Zahlen bleiben unberührt, auch negative. *(v3.12.0)* Ebenso, wenn
  davor Leerraum oder Apostrophe stehen (` =1`, `'=1`); der Import nimmt
  genau dieses eine `'` wieder weg.

Die Kopfzeilen, wörtlich:

| Datei | Kopfzeile |
|---|---|
| `readings.csv` | `Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;Preis (ct);Notiz;Geschaetzt;Zukunft;Nur-Abrechnung;Gemeldet-am;Bestaetigt;Uhrzeit` (`Nur-Abrechnung`, `Gemeldet-am`, `Bestaetigt` seit v3.13.0, `Uhrzeit` seit v3.15.0: `HH:MM` oder leer) |
| `deliveries.csv` | `Tank/Lager-ID;Tank/Lager;Datum;Menge (L);Preis (ct/L);Gesamt (EUR);Lieferant;Notiz;Geplant` — bei Pellets `kg` statt `L` |
| `temperatures.csv` | `Datum;oe Temp (C);Min (C);Max (C)` |
| `periods.csv` *(v3.1.0)* | `Von;Bis;Wert;Notiz;Zaehler-ID;Zaehler;Einheit;Geschaetzt;Quelle` |
| `monthly.csv` | die eingefrorenen Schlüssel `csv.*` der Sprache der Anfrage (s. u.) |

`periods.csv` hat eine Zeile je Zeitraum über alle Zähler der Art: `Bis` ist
der letzte Tag (einschließlich), `Einheit` die Einheit von `Wert` (bei Gas
`m³` für `value_unit: meter`, sonst die Verbrauchseinheit), `Quelle` ist
`manual`, `csv` oder `import`.

Die Monatsübersicht trägt ihre Kopfzeile in der Sprache der Anfrage — ohne
`X-ET-Language` also in der Standardsprache der Installation. Deutsch:

```text
Monat;Tage;Verbrauch (kWh);Kosten (EUR);Abschlag (EUR);Monatssaldo (EUR);Saldo kumuliert (EUR);Ø Temp (°C);HGT;CO2 (kg)
```

Englisch: `Month;Days;Consumption (kWh);Cost (EUR);Advance payment (EUR);…`;
die Kopfzeilen aller sieben Sprachen liegen als Vergleichsdateien im
Testverzeichnis. Die Schlüssel `csv.*` sind eingefroren: Übersetzungen
ändern sie nicht, die Typografie der Ausgabe lässt sie aus. Die Einheit des
Verbrauchs ist die der Verbrauchsart (`kWh` oder `m³`), der Saldo hat das
Vorzeichen der API (positiv = Nachzahlung).

`EUR` und `ct` sind in Format 1 feste Bezeichner für Haupt- und Untereinheit
der eingestellten Währung — Beträge werden nicht umgerechnet. Nur die
Monatsübersicht setzt den Währungscode ein (`EUR`, `CHF` oder `GBP`).

Dateinamen (Datum des Exports):
`energietracker-<utility>-monatsuebersicht-JJJJ-MM-TT.csv`,
`energietracker-<utility>-ablesungen-JJJJ-MM-TT.csv`,
`energietracker-<utility>-lieferungen-JJJJ-MM-TT.csv`,
`energietracker-<utility>-zeitraeume-JJJJ-MM-TT.csv` (v3.1.0),
`energietracker-temperaturen-JJJJ-MM-TT.csv`.

#### Format „local“

Die Tabelle in einer Sprache, so dass Excel oder LibreOffice sie mit einem
Doppelklick richtig öffnen. Die Sprache ist `lang` (eine der sieben), ohne
oder bei unbekanntem `lang` die **Standardsprache der Installation** — nicht
die Sprache des Geräts.

- Kopfzeilen aus den Katalogschlüsseln `csvLocal.*` der Sprache, mit
  Währung und Untereinheit (`Zählerstand`, `Preis (ct)`; französisch
  `Index`, `Prix (ct)`; mit Franken als Währung `Preis (Rp.)`). Zeiträume
  (v3.1.0) aus `csvLocal.periods.*`, deutsch
  `Von;Bis;Wert;Notiz;Zähler-ID;Zähler;Einheit;Geschätzt;Quelle`.
- Dezimaltrenner von Sprache und Land (Deutsch in der Schweiz `.`), keine
  Tausendertrennung, höchstens vier Nachkommastellen.
- Feldtrenner `;` bei Dezimalkomma, sonst `,`.
- Datum im Muster der Sprache: de `15.01.2026`, en, fr, it, es und pt
  `15/01/2026`, nl `15-01-2026` (Länderabweichungen wie Französisch in der
  Schweiz `15.01.2026`). Monat `JJJJ-MM`.
- Ja und Nein in der Sprache (`Oui`/`Non`).
- UTF-8 mit BOM, CRLF, Anführungszeichen und Formelschutz wie in Format 1.
- Dateiname aus `csvLocal.file.*`, etwa
  `energietracker-strom-releves-2026-01-15.csv` (französisch). Der Schlüssel
  der Verbrauchsart bleibt.

Spaltennamen und Wörter kommen aus den Katalogen und können sich mit einer
besseren Übersetzung ändern. Skripte lesen Format 1.

#### Import *(v3.1.0)*

Ablesungen (`…/readings/import-csv`) und Temperaturen
(`/api/temperatures/import-csv`) lesen ihre Exporte (`readings.csv`,
`temperatures.csv`) wieder ein — Format 1 und „local“ in jeder Sprache
(`CsvLocalFormatTest`):

- *(v3.12.0)* **Verlustfrei:** Export und Import einer Ablesung ergeben dieselbe
  Ablesung (`CsvReadingsRoundtripTest`): eine **mehrzeilige Notiz** bleibt ganz
  (Zeilenumbrüche in Anführungszeichen trennen keinen Datensatz mehr; bis v3.11
  endete die Notiz nach der ersten Zeile, und „Geschätzt“ kippte auf nein), das
  **Schutz-Apostroph** des Formelschutzes fällt weg, und der **Preis** (`Preis (ct)`)
  kommt mit, wenn die Kopfzeile ihn nennt. Ein leeres Preisfeld lässt den Preis,
  wie er ist. Dasselbe gilt für die Notizen der Zeiträume (`…/periods/import-csv`).
  *(v3.13.0)* Ebenso die Merker **„nur für die Abrechnung“** (`Nur-Abrechnung`),
  **„gemeldet am“** (`Gemeldet-am`) und **„Stand ist richtig“** (`Bestaetigt`), drei
  Spalten hinten an `readings.csv` (`CsvReadingsFlagsRoundtripTest`: Export, Import,
  dieselben Monatswerte). Bis v3.12 fehlten sie: Ein Stand nur für die Abrechnung
  zählte nach der Rundreise wieder als Monatsstand. Eine Datei ohne diese Spalten
  (älterer Export, eigene Tabelle) lässt die Merker eines vorhandenen Stands, wie sie sind.
  *(v3.15.0)* Ebenso **„Zukunft“** (`Zukunft`): Ein vorgemerkter Stand bleibt vorgemerkt, auch wenn sein Tag vorbei
  ist; bis v3.14 kam er als gewöhnlicher Stand zurück und zählte im Verbrauch. Ohne die Spalte oder mit „nein“
  entscheidet wie bisher der Tag (nach heute: vorgemerkt).
  *(v3.15.0)* Ebenso die **Uhrzeit des Werts** (`Uhrzeit`, [`time_of_day`](#ablesungen-time_of_day-v3150)), die der
  Push um Mitternacht schreibt, nur aus dem eigenen Export (mit der Spalte `Zaehler-ID`; eine fremde Datei mit einer
  Spalte „Uhrzeit“ bleibt wie bisher): `HH:MM`, auch `H:MM` und mit Sekunden (sie fallen weg). Leer entfernt sie; eine Uhrzeit,
  die die App nicht lesen kann, lässt sie weg, der Stand kommt trotzdem. Ohne die Spalte gilt die Regel von bisher: Ein
  anderer Stand nimmt sie weg.

- **Datum** ISO `JJJJ-MM-TT` oder Tag vor Monat mit vierstelligem Jahr:
  `T.M.JJJJ`, `T/M/JJJJ`, `T-M-JJJJ`, Tag und Monat ein- oder zweistellig.
  Geprüft wird gegen den Kalender (`31.02.2026` ist kein Datum).
- **Monat vor Tag** (US-Schreibweise) wird nie umgedeutet: Steht an zweiter
  Stelle ein Wert über 12 (`01/15/2026`), ist die Zeile ein Fehler — beim
  Ablesungs-Import mit eigener Meldung (`errors.import.dateMonthFirst`) in
  `errors`, beim Temperatur-Import zählt sie unter `skipped`.
- **Kopfzeile** ist die erste Zeile, wenn sie Buchstaben enthält und nicht mit
  einem Datum oder einer Zahl beginnt — „Date;Moyenne;Min;Max“ wird erkannt,
  eine Datenzeile nicht verschluckt.
- **Spalten** der Ablesungen findet der Import über ihren Namen: Namen aus
  `csvLocal.readings.*` aller Sprachen, aus Format 1 und die bisherigen
  (`datum`, `zaehlerstand`, `counter`, `wert`, `notiz` …). Groß und klein,
  Akzente, Umlaute und eine Einheit in Klammern zählen nicht. Ohne Kopfzeile
  gilt: Datum, Stand, Notiz, geschätzt.
- **„Geschätzt“** gilt bei `1`, `true`, `x`, `ja` und dem Ja jeder Sprache
  (`oui`, `sì`, `sí`, `sim` …).
- Meldungen in `errors` stehen in der Sprache der Anfrage.

**Zeiträume** (`…/meters/{id}/periods/import-csv`, v3.1.0) lesen je Zeile
entweder `monat;wert[;notiz]` mit dem Monat als `MM.JJJJ`, `MM/JJJJ` oder
`JJJJ-MM` (ganzer Monat) oder `von;bis;wert[;notiz]` mit Daten wie oben;
Trenner `;`, Tabulator oder `,`, Kopfzeile optional. Der Import liest den
eigenen Export `periods.csv` (Format 1 und „local“) wieder ein: Hat die
Kopfzeile eine Spalte Zähler-ID, zählen nur die Zeilen dieses Zählers.
Einzelheiten: [Verbrauch je Zeitraum](#verbrauch-je-zeitraum-v310).

Die Datei hinter „Beispiel-CSV herunterladen“ steht seit v3.1.0 in der
Sprache der Oberfläche, mit deren Datumsschreibweise und Dezimalzeichen.

### `POST /api/utility/{u}/deliveries`

Pflicht: `meter_id`, `date`, `quantity` (> 0). Optional
`unit_price_cents` **oder** `total_eur`, `supplier`, `note`,
`is_planned`, `fill_to_full` (v2.10.0). **Seit v1.4.2** hat `total_eur` Vorrang vor
`unit_price_cents` — der Rechnungsbetrag ist die tatsächlich bezahlte
Größe (inkl. Liefergebühr/Rabatt); der effektive Stückpreis wird daraus
abgeleitet (`total_eur · 100 / Menge`).

### `GET /api/reports/yearly.pdf?year=YYYY`

Liefert **kein JSON**, sondern direkt ein PDF
(`Content-Type: application/pdf`). Seit **v1.4.2** ohne das frühere
achsenlose Mini-Diagramm — stattdessen eine Kennzahlen-Leiste
(Jahresverbrauch, Ø/Monat, Gesamtkosten, stärkster/schwächster Monat)
plus die Monatstabelle. Erzeugt vom eingebauten, abhängigkeitsfreien
PDF-Writer.

Seit **v2.11.0** mit `inline=1`: `Content-Disposition: inline` statt
`attachment` — der Browser zeigt das PDF, statt es herunterzuladen. Die
Oberfläche öffnet es so in einem neuen Tab („Im Browser öffnen"); in der
Home-Bildschirm-App auf dem iPhone kam der Download oft nicht an. Ohne die
Option bleibt alles wie bisher.

Seit **v3.1.0** setzt der Writer Zeichen um, statt sie wegzuwerfen („CO₂" →
„CO2", der Mittelpunkt in „kWh/m²·a" bleibt), und misst Breiten in Zeichen.
Die eingebauten Schriften kennen nur CP1252; eine Sprache mit
`format.pdfCharset = none` bekommt `422` mit `code`
`errors.report.pdfUnsupportedLanguage` und den Hinweis auf die Druckansicht.
Heute sind alle sieben Sprachen `cp1252`. Das PDF steht in der Sprache der
Anfrage; aus der Oberfläche geladen (ohne `X-ET-Language`) also in der
Standardsprache der Installation — die Druckansicht dagegen in der Sprache des
Geräts.

Seit **v3.4.0** (F1025, „Jahresbericht für alle“) ist das PDF für Leser ohne
Technikhintergrund neu gesetzt: Das Wichtigste mit vier Ampeln und den drei
wichtigsten Aufgaben, was sich gelohnt hat, was zu tun ist (Priorität, Betrag,
Frist), Fristen und Termine, Geld, je Verbrauchsart eine Seite, Themenseiten nur
mit Daten (Sonnenstrom, Wärmepumpe, E-Auto, günstige Stunden, Mietwohnung),
kleines Wörterbuch — mit Diagrammen als Vektorgrafik, Fußzeile „Seite x von y“,
Lesezeichen, `/Lang` und Dokumenttitel. Die Monatstabellen stehen nur noch im
Anhang „Zahlen im Detail“. Lesehilfe:
[Jahresbericht lesen](../anleitungen/jahresbericht-lesen.md). Zusätzliche
Parameter (für beide Routen):

| Parameter | Bedeutung |
|---|---|
| `lang` | Sprache des Berichts (`de`, `en`, `fr`, `it`, `es`, `pt`, `nl`), wie bei `/api/manifest`; eine unbekannte fällt still auf die Sprache der Anfrage zurück. Die Oberfläche hängt die Sprache des Geräts an den PDF-Link |
| `utilities` | Teilbericht: kommagetrennte Verbrauchsarten (`gas,wasser`); eine unbekannte → `400` mit `code` `errors.common.unknownUtility`. Der Dateiname bekommt die Arten angehängt (`energietracker-2025-gas-wasser.pdf`) |
| `detail` | `1` = mit Anhang „Zahlen im Detail“ (eine Monatstabelle je Verbrauchsart; Temperatur und Gradtage nur bei Heizarten) |
| `billing` | *(v3.6.0)* `1` = mit Anhang „Abrechnungsjahre“: je Art mit Rechnungsprüfung die Perioden, die im Berichtsjahr enden ([Abrechnungsperioden](#abrechnungsperioden-v360)); die übrigen Seiten bleiben Kalenderjahr |
| `flex` | *(v3.6.0)* `1` = mit Seite „Flexibilität“: Ergebnis, Handlungssätze, typischer Tag je Halbjahr, beste Zeitfenster, „Dein Hebel“, Sonnenstrom ([Flexibilität](#flexibilität-bewerten-v330)); ohne Ampel und ohne Hebel entfällt sie |

### `GET /api/reports/yearly?year=YYYY` *(v3.1.0)*

Derselbe Bericht als Daten, ohne Formatierung — Grundlage der Druckansicht
(`#/report/print`), die Zahlen, Daten und Beträge im Browser formatiert und
jede Schrift druckt. Stabilitätsklasse B. Felder: `year`, `created_on`,
`location_name`, `version`, `efficiency` (wie `/api/benchmarks/efficiency`),
`utilities[]` (`utility`, `label`, `accounting_kind`, `unit`, `consumption`,
`cost`, `co2_kg`), `has_generation`, `meters[]` (`utility`, `label`,
`meter_id`, `meter_name`, `accounting_kind`, `unit`, `months[]` mit `ym`,
`value`, `cost`, `avg_temp`, `hdd`, `heat_adjusted`, `weather_delta_pct`;
`kpis` mit `sum`, `avg_month`, `cost`, `peak`, `low`;
`has_weather_adjusted`, `has_temperature`) und `recommendations[]` (die
ersten 12, wie `/api/recommendations`). Auswahl: aktive
Verbrauchsarten, je Zähler mit Verbrauch im Jahr ein Eintrag.

Seit **v3.4.0** (additiv) zusätzlich **`model`** — das Datenmodell, aus dem auch
das PDF entsteht (`ReportModelService`), mit fertigen Sätzen in der Sprache der
Anfrage und den Zahlen für die Grafiken. Parameter `lang`, `utilities` und
`detail` wie beim PDF; sie gelten für `model`, `utilities` auch für die Felder
bis v3.3. Felder:

| Feld | Inhalt |
|---|---|
| `version`, `year`, `today`, `today_text`, `lang`, `created_on`, `location_name`, `options` | Rahmen; `today` = „Stand heute“ |
| `texts` | Überschriften und feste Sätze beider Ausgaben |
| `utilities[]` | Verbrauchsarten des Berichts mit `color` (SSOT) und `print_color` (für den Druck abgedunkelt, ≥ 3:1 auf Weiß) |
| `headline` | `tiles[]` (`key`, `label`, `value`, `value_text`, `pct`, `sub`, `spark` über drei Jahre), `lights[]` (`key` cost/consumption/billing/deadlines, `level` ok/warn/alert/none, `word`, `detail`, `as_of_today`), `top_tasks[]` |
| `tasks[]`, `successes[]`, `infos[]` | je Eintrag `id`, `kind`, `rule`, `priority` (1–3, nur Aufgaben), `utility`, `title`, `reason`, `euro` (`value`, `per` year/once/per100, `basis` measured/projected/example, `effect`, `text`, `basis_text`) oder `null`, `deadline`, `deadline_text`, `steps[]`, `as_of_today` |
| `agenda` | `events[]` (`date`, `date_text`, `title`, `kind`, `severity`, `days`, `state`), `timelines[]` je laufendem Vertrag (`points[]`, `sentence`, `explainer`; *v3.14.0* in der Grundversorgung nennt `sentence` die zwei Wochen Frist und das früheste Ende, `explainer` trägt dann additiv `notice_basis: basic_supply` und `renewed`; *(v3.15.0)* der Eintrag selbst trägt in der Grundversorgung `basic_supply: true`, sonst fehlt das Feld, wie der CHANGELOG 3.14.0 es zugesagt hatte) |
| `money` | `total` (`cost`, `prev`, `pct`, `price_effect`, `volume_effect`, `sentence` — wie die Kachel „Kosten“: Arten mit Vertrag, seit v3.6.0 auch Heizöl und Pellets aus den Lieferungen), `by_utility[]`, `revenue[]`, `monthly[]` (mit Vorjahr), `bonus_notes[]`, `balances[]` je Vertrag (`projected_end_balance`, `current_advance`, `suggested_advance` — `null`, wenn der Vorschlag ≤ 0 wäre —, `text`, `advance_text`, `path[]`, `explainer`; *(v3.13.0)* `price_missing` oder `projection_missing`: kein Betrag, `text` sagt „Preis fehlt“ oder „noch kein Betrag“; *(v3.14.0, additiv)* `price_missing_days`: Tage ohne Arbeitspreis im Saldo, `text` nennt den Betrag vorläufig und die Tage, `advance_text`, `uncertain`, `band` und `explainer` sind `null`), `forecast` (*(v3.14.0)* mit `estimated_cost` und `estimated_meters`, wenn Subzähler ohne eigene Prognose zur Tagesrate zählen, s. [Rest-Abrechnung](#rest-abrechnung-am-elternzähler-v390-additiv)); `null` ohne Kosten |
| `pages[]` | je Verbrauchsart: `value`, `prev_value`, `pct`, `months[]` (mit `prev`, `estimated`), `sentence`, `cost` (`basis` contract/deliveries *(v3.6.0: Heizöl, Pellets)*/tenancy/none, `value`, `text`), `weather`, `efficiency`, `roles`, `water`, `tank`, `sub_meters[]`, `notes[]`, `weather_rows[]` |
| `topics` | `pv`, `heat_pump`, `ev`, `flexibility`, `tenancy` — je `null`, wenn es keine Daten gibt |
| `glossary[]`, `sources[]` | Wörterbuch (nur Begriffe, die vorkommen) und Quellen |
| `appendix[]` | nur mit `detail=1`: je Verbrauchsart `head[]`, `rows[]`, `total[]`, `notes[]` |
| `billing[]` | *(v3.6.0)* mit `detail=1` oder `billing=1`: Anhang „Abrechnungsjahre“ je Art mit Rechnungsprüfung, dieselbe Form; Perioden, die im Berichtsjahr enden. Das PDF zeigt ihn nur mit `billing=1` (`options.billing`) |
| `flex_page` | *(v3.6.0)* mit `detail=1` oder `flex=1`: Seite „Flexibilität“ als fertige Sätze — `big`, `sentence`, `facts[]` (`label`, `value`), `footer`, `actions[]` (`text`, `tag`, `other`, `signal`), `actions_lead`, `bands[]` je Halbjahr (`season`, `label`, `hours[]` mit `level`, `sun`, `ct`, `summary`), `band_lead`, `band_lead_pdf`, `windows` (`lead`, `head[]`, `rows[]`), `levers` (`head[]`, `rows[]` mit `label`, `signal`, `real`, `real_text`, `kwh`, `eur`, `total`, `dynamic_note`), `solar_text`, `notes[]`, `legend[]`; `null` ohne Ampel und ohne Hebel. Das PDF zeigt sie nur mit `flex=1` (`options.flex`), die Druckansicht mit `flex=1` in ihrer Adresse |
| `errors[]` | Sektionen, die nicht gelesen werden konnten — der Rest des Berichts steht |

### Ladestrom-Nachweis *(v3.1.0)*

Die Aufstellung für die Erstattung des Ladestroms eines Dienstwagens nach dem
BMF-Schreiben vom 11.11.2025 — eine Aufstellung, keine Steuerberatung
([Anleitung](../anleitungen/ladestrom-nachweis.md)). Klasse B.

| Route | Antwort |
|---|---|
| `GET /api/reports/ev-charging` | JSON (s. u.) |
| `GET /api/reports/ev-charging.csv` | CSV `energietracker-ladestrom-JJJJ.csv`; `format=1` (Standard) oder `local` mit `lang` wie die [CSV-Formate](#csv-formate-v310) |
| `GET /api/reports/ev-charging.pdf` | PDF `energietracker-ladestrom-JJJJ.pdf` in der Standardsprache, `?inline=1` zeigt es im Browser; Sprache ohne PDF-Schrift → `422` `errors.report.pdfUnsupportedLanguage` |

| Parameter | Bedeutung |
|---|---|
| `meter_id` | Stromzähler der Wallbox (Rolle `ev_charger`, meist Subzähler des Haushaltszählers); unbekannt → `404` |
| `year` | 2017–2100, Standard Vorjahr; sonst `400` `errors.evReport.yearInvalid` |
| `method` | `contract` (Standard) oder `flat`; sonst `400` `errors.evReport.methodInvalid` |
| `flat_ct` | eigene Pauschale in ct/kWh (0–200) für `flat`; sonst `400` `errors.evReport.flatInvalid` |

**`contract`** — Preis des zahlenden Vertrags: der eigene Vertrag der Wallbox
(§ 14a EnWG, Modul 2) oder der des Elternzählers. Je Monat Arbeitspreis =
Arbeitskosten ÷ kWh des zahlenden Zählers (tagesgenau), dazu der Grundpreis
anteilig nach kWh (Wallbox ÷ Elternzähler; mit eigenem Vertrag ganz). Die
Aufteilung nach kWh ist eine Annahme — das Schreiben sagt „anteilig“. Ohne
zahlenden Vertrag `400` `errors.evReport.noContract`.

**`flat`** — Strompreispauschale × kWh. Die Pauschale kommt aus `flat_ct` oder
aus dem Länderprofil (`ev_flat_rate_ct_years`, Deutschland 2026: 34 ct/kWh,
2027: 32 ct/kWh; ein Jahr fehlt, bis Destatis das 1. Halbjahr des Vorjahres
veröffentlicht hat);
fehlt sie, `400` `errors.evReport.flatMissing`. Beispiel des Schreibens:
3.000 kWh × 0,34 € = 1.020 €. Die Wahl gilt einheitlich je Kalenderjahr.

```json
{ "meter_id": "m_wallbox", "meter_name": "Wallbox", "serial": "WB-0001",
  "role": "ev_charger", "year": 2026, "method": "contract", "flat_ct": null,
  "payer_meter_id": "m_strom_haus",
  "rows": [ { "ym": "2026-03", "kwh": 100.0, "price_ct": 30.0, "base_share_eur": 3.0,
              "amount_eur": 33.0, "estimated": false,
              "first_reading": { "date": "2026-03-01", "counter": 1520.4 },
              "last_reading":  { "date": "2026-03-31", "counter": 1617.9 } }, "…" ],
  "total": { "kwh": 1180.5, "amount_eur": 389.62 },
  "price_missing": false }
```

`estimated` = der Monat enthält geschätzte Tage; `first_reading`/`last_reading`
sind der erste und letzte Stand im Monat (`null` ohne Stand). `price_ct` und
`amount_eur` sind `null`, wo ein Preis fehlt; dann ist `price_missing` `true`.

CSV im Format 1 mit festem Kopf:

```text
Monat;Zaehler-ID;kWh;Preis ct/kWh;Grundpreis-Anteil;Betrag;Methode
```

*(v3.2.0)* Die Zählerstände der Wallbox können aus evcc kommen — als
Ablesungen am Zähler gehen sie in den Nachweis ein wie erfasste:
[Ladevorgänge aus evcc](#ladevorgänge-aus-evcc-v320).

### Ladevorgänge aus evcc *(v3.2.0)*

evcc steuert die Wallbox — mit Sonnenstrom oder in günstigen Stunden — und
führt je Ladevorgang Beginn, Ende, Energie, Sonnenanteil, Preis und, wo die
Wallbox misst, den Zählerstand. Der Energietracker übernimmt diese Vorgänge
und rechnet nach; er steuert nichts. Zwei Wege mit derselben Verarbeitung: der
CSV-Export aus evcc (Ladevorgänge → herunterladen) oder der Abruf über die
evcc-API im eigenen Netz. Schritt für Schritt:
[Ladevorgänge aus evcc](../anleitungen/evcc.md). Klasse C.

| Route | Body | Zweck |
|---|---|---|
| `POST /api/utility/strom/meters/{id}/import-evcc[?dry_run=1]` | `{csv, counters?, loadpoint?}` | CSV-Export übernehmen |
| `POST /api/utility/strom/meters/{id}/sync-evcc[?dry_run=1]` | `{counters?, loadpoint?}` | Vorgänge von `GET <evcc_endpoint>/api/sessions` holen |
| `GET /api/ev-sessions?meter_id=&year=` | — | gespeicherte Vorgänge und Monatssummen |

`{id}` ist ein Stromzähler mit Zählerständen. Die Oberfläche bietet beides in
der Ansicht eines Zählers mit der Rolle `ev_charger` (Wallbox) an.

| Feld | Bedeutung |
|---|---|
| `csv` | Inhalt der Datei als Text. Kopfzeile in einer der Sprachen de, en, fr, it, es, pt, nl oder mit den englischen Feldnamen (`created`, `chargedEnergy` …); ein BOM wird entfernt; Trenner Komma oder Semikolon (entschieden an der Kopfzeile); Zahlen mit Punkt oder Komma. Nötig sind die Spalten für Beginn und Energie |
| `counters` | woher die Zählerstände kommen: `auto` (Standard) — die Zählerstände der Wallbox, fehlen sie, die aufsummierte Energie; `energy` — immer aufsummieren, ab dem letzten Stand vor dem ersten Vorgang, ohne ihn ab dem Anfangsstand des eingebauten Geräts (etwa wenn der Zähler im Energietracker nicht der in der Wallbox ist); `none` — nur die Vorgänge, keine Ablesungen |
| `loadpoint` | nur Vorgänge dieses Ladepunkts (Name wie in evcc); fehlt er, alle |

Verarbeitung:

- Ein Vorgang braucht Beginn und Energie (nicht negativ), sonst zählt er unter
  `skipped`. Läuft er noch (Ende leer oder `0001-01-01…`), zählt er unter
  `running` und kommt beim nächsten Import vollständig.
- Zeiten ohne Zeitzone gelten in der Zeitzone der Installation (`timezone`);
  `date` ist der Tag des Endes.
- Jeder Vorgang bekommt eine Kennung aus Beginn und Ladepunkt. Ein zweiter
  Import desselben Vorgangs ersetzt ihn, statt ihn doppelt zu zählen.
- Zählerstände (ein Stand am Tag D gilt als Stand zu Beginn von D): mit
  Zählerständen der Wallbox (`counter_source: "meter"`) der Anfangsstand am
  Tag des Beginns und der Endstand am Tag nach dem Ende (je Tag der höchste);
  sonst (`"energy"`) der Stand bis zum Tag des ersten Vorgangs plus die
  geladene Energie, am Tag nach jedem Vorgang. Stände nach heute und ein
  Rückgang entfallen. Sie gehen als Ablesungen mit der Notiz `evcc` an den
  Zähler; ein vorhandener Stand am selben Tag wird ersetzt.
- Zählerstände gehören zu einer Wallbox: Stammen die Vorgänge von mehreren
  Ladepunkten und ist `counters` nicht `none`, antwortet die Route mit `400`
  `errors.evcc.loadpointNeeded` — dann `loadpoint` angeben.

Antwort, hier die Vorschau mit `?dry_run=1`:

```json
{ "sessions": 12, "skipped": 0, "running": 1, "loadpoints": ["Garage"],
  "from": "2026-09-02", "to": "2026-09-30",
  "charged_kwh": 214.37, "solar_kwh": 131.902,
  "readings": 12, "replaces": 0, "counter_source": "meter", "dry_run": true }
```

| Feld | Bedeutung |
|---|---|
| `sessions` | übernommene Vorgänge (nach dem Filter `loadpoint`) |
| `skipped`, `running` | unlesbare bzw. noch laufende Vorgänge |
| `loadpoints` | alle Ladepunkte der Datei bzw. der Antwort — auch die, die `loadpoint` ausfiltert |
| `from`, `to` | erster und letzter Tag |
| `charged_kwh`, `solar_kwh` | geladene Energie und der Teil aus der Sonne (Energie × Sonnenanteil je Vorgang) |
| `readings`, `replaces` | abgeleitete Zählerstände; `replaces` davon ersetzen einen vorhandenen Stand am selben Tag |
| `counter_source` | `meter`, `energy` oder `none` |
| `import` | nur ohne `dry_run`: Ergebnis des Ablesungs-Imports wie beim CSV-Import (`imported`, `overwritten`, `skipped`, `errors`); `null` ohne Zählerstände |

**Abruf — `sync-evcc`.** Der Server holt `GET <evcc_endpoint>/api/sessions`
(höchstens 30 Sekunden) und erwartet eine Liste mit den Feldern `created`,
`finished`, `loadpoint`, `vehicle`, `meterStart`, `meterStop`,
`chargedEnergy`, `solarPercentage`, `price`, `pricePerKWh`; die Hülle
`{result: […]}` älterer evcc-Versionen wird ausgepackt. Wie bei der
[Texterkennung](#post-apiocrreading) nur im eigenen Netz: Der Name wird
aufgelöst, jede Adresse muss lokal sein, verbunden wird mit genau der
geprüften, Weiterleitungen werden nicht verfolgt.

**Gespeicherte Vorgänge — `GET /api/ev-sessions`.**

```json
{ "sessions": [ { "id": "evs_1a2b3c4d5e6f", "meter_id": "m_wallbox",
      "created": "2026-09-30T17:02:11+02:00", "finished": "2026-09-30T21:40:03+02:00",
      "date": "2026-09-30", "loadpoint": "Garage", "vehicle": "Kleinwagen",
      "charged_kwh": 18.402, "solar_pct": 0, "price_eur": 5.15, "price_per_kwh": 0.28,
      "meter_start": 4120.551, "meter_stop": 4138.953, "source": "csv" } ],
  "monthly": { "2026-09": { "kwh": 214.37, "solar_kwh": 131.902, "solar_pct": 61.5,
                            "price_eur": 38.4, "sessions": 12 } } }
```

`meter_id` und `year` filtern, beide sind optional; ein unbekannter Zähler
ergibt eine leere Liste. `monthly` gibt es nur mit beiden, sonst `null`: je
Monat `kwh`, `solar_kwh`, `solar_pct` (nach Energie gewichtet), `price_eur`
(Summe der Preise laut evcc, `null` ohne Preise) und `sessions`. `year`
außerhalb 2017–2100 → `400` `errors.evReport.yearInvalid`. Die Felder je
Vorgang: [Datenmodell](datenmodell.md#ladevorgänge-ev_sessionsjson-v320).

| Status | `code` | Wann |
|---|---|---|
| `404` | `errors.common.meterNotFound` | kein Stromzähler mit dieser ID |
| `400` | `errors.reading.periodMeter` | Zähler mit Verbrauch je Zeitraum — er nimmt keine Stände an |
| `400` | `errors.evcc.countersInvalid` | `counters` ist nicht `auto`, `energy` oder `none` |
| `400` | `errors.evcc.loadpointNeeded` | Vorgänge mehrerer Ladepunkte mit Zählerständen — `loadpoint` angeben oder `counters: "none"` |
| `400` | `errors.evcc.columns` | CSV ohne die Spalten für Beginn oder Energie |
| `400` | `errors.evcc.noSessions` | kein abgeschlossener Vorgang — auch bei leerer Datei oder einem `loadpoint` ohne Treffer |
| `400` | `errors.evcc.off` | `sync-evcc`: `evcc_endpoint` ist leer |
| `400` | `errors.evcc.notLocal` | `sync-evcc`: eine Adresse von evcc liegt nicht im eigenen Netz |
| `502` | `errors.evcc.unreachable` | `sync-evcc`: Name nicht auflösbar, keine Verbindung oder HTTP-Fehler |
| `502` | `errors.evcc.badAnswer` | `sync-evcc`: die Antwort ist keine Liste von Ladevorgängen |

### `GET /api/agenda?days=90` *(v3.1.0)*

Fristen und Termine aus **einer** Quelle: Das Dashboard („Zu tun“), der
Kalender und Home Assistant lesen dieselben Ereignisse (`AgendaService`). Bis
v3.0 setzte das Dashboard „Zu tun“ im Browser zusammen. Stabilitätsklasse B.

`days` ist das Fenster ab heute (Standard 90, auf 0–730 begrenzt). Dazu kommt
alles, was schon fällig oder überfällig ist. Sortiert nach Datum, dann Art.

```json
{ "success": true, "data": { "events": [
  { "uid": "reading-strom-m_strom_main", "kind": "reading_due", "date": "2026-10-07",
    "title": "Strom: Zählerstand ablesen (Hauptzähler Strom)",
    "params": { "label": "Strom", "meter": "Hauptzähler Strom" },
    "severity": "due", "due_now": true,
    "href": "#/zaehlerstaende?meter=m_strom_main",
    "ref": { "utility": "strom", "meter_id": "m_strom_main", "last_reading": "2026-08-19",
             "days_since_reading": 49, "icon": "⚡" } },
  { "uid": "cancel_by-c_strom_003", "kind": "cancel_by", "date": "2026-11-30",
    "title": "Strom: letzter Tag für die Kündigung (Stadtwerke Musterstadt)",
    "params": { "label": "Strom", "provider": "Stadtwerke Musterstadt" },
    "severity": "upcoming", "due_now": false,
    "href": "#/utility/strom/contracts",
    "ref": { "utility": "strom", "meter_id": "m_strom_main", "contract_id": "c_strom_003", "days": 54 } }
] } }
```

| `kind` | Ereignis | `date` | `due_now` (steht unter „Zu tun“) |
|---|---|---|---|
| `reminder` | Termin (Wartung, Eichfrist …) | nächste Fälligkeit | Termin fällig oder überfällig |
| `reading_due` | Ablesung fällig (kumulative Zähler in Betrieb) | letzte Ablesung + `alert_days_since_reading`; ist das vorbei oder gibt es keine Ablesung: heute | letzte Ablesung älter als `alert_days_since_reading` |
| `reading_stale` *(v3.14.0, GitHub #69)* | Stand aus Home Assistant steht: Der letzte echte Stand eines Zählers in Betrieb (nicht verdächtig, nicht geplant) kommt über den Ingest (`source: ingest`, *(v3.15.0)* nicht mit „Stand ist richtig“ bestätigt: kein `is_verified`) und ist seit `alert_days_unchanged_ingest` Tagen (Standard 3, `0` = aus) unverändert, gezählt ab der letzten Änderung am Stichtag. Titel „{Art}: Stand aus Home Assistant seit {Tag} unverändert ({Zähler})“, `params` `{label, meter, date}`, `ref` `{utility, meter_id, changed_on, last_reading, days_unchanged, counter, unit, icon}`, `href` zur Verbrauchsart mit dem Zähler. Von Hand, per CSV, aus dem Posteingang oder von der KI eingetragene Stände prüft die App nicht. *(v3.15.0)* Nur für Zähler mit Hinweis: Schalter [`stale_alert`](#zähler-stale_alert-v3150-additiv), sonst die Vorgabe der Rolle (nicht bei PV-Einspeisung, Speicher, Wallbox und Gartenwasser); dieselbe Regel für `reading_catchup` | heute | sobald fällig; abhakbar je Lücke (`occurrence` = `uid@changed_on`): erledigt gilt der Hinweis bis zur nächsten Änderung, eine neue Lücke bringt ihn wieder |
| `reading_catchup` *(v3.14.0, GitHub #69)* | Nachholverbrauch: Der Zähler zählt nach einer Lücke mit stehenden Ständen aus dem Ingest wieder, am Tag vor dem Sprung war `reading_stale` fällig ([Stehende Stände entfernen](#stehende-stände-entfernen-v3140)). Je Lücke, solange der Sprung höchstens 120 Tage zurückliegt; nicht, wenn `reading_stale` für diese Lücke abgehakt ist. Titel „{Art}: Stand aus Home Assistant vom {Tag} bis {Tag} unverändert ({Zähler})“, `params` `{label, meter, date, until}`, `ref` `{utility, meter_id, changed_on, last_standing, resumed_on, days_unchanged, standing, counter, unit, icon}` (`standing`: Zahl der Stände, die gelöscht würden), `uid` `reading_catchup-{u}-{Zähler}-{changed_on}` | heute | sobald der Zähler wieder zählt; abhakbar je Lücke (`occurrence` = `uid@changed_on`, echter Stillstand); erledigt aus den Daten mit „Stehende Stände entfernen“ |
| `cancel_by` | letzter Tag für die Kündigung | Kündigungsstichtag eines laufenden oder künftigen Vertrags | Vertragserinnerung (Empfehlung R6) aktiv und nicht ausgeblendet |
| `term_end` | festes Vertragsende (nicht bei weiterlaufenden Verträgen) | Vertragsende | wie `cancel_by`, wenn sich die Erinnerung auf das Ende bezieht |
| `price_guarantee_end` | Ende der Preisgarantie | `price_guarantee_until` | nie |
| `price_increase` | eingetragene Preiserhöhung | Tag der Erhöhung | *(seit v3.1.0)* solange die Empfehlung `r_price_increase` (nur Land DE) steht und nicht ausgeblendet ist — dann `severity` `due` und `ref.recommendation_id`; ausgeblendet wieder `upcoming`. Bis v3.0: nie. *(v3.11.0)* Läuft die Rechte-Prüfung `special_termination` (Land DE), ersetzt ihr Befund (Art `rights`, Termin am Tag vor der Erhöhung) die Empfehlung; dann bleibt dieses Ereignis `upcoming`. `r_price_increase` kommt nur noch mit Sonderkündigungsrecht (`price_increase.termination`) |
| `tank_reorder` | Heizöl/Pellets: Bestand niedrig (Empfehlung R5) | heute | immer, solange die Empfehlung nicht ausgeblendet ist |
| `tenancy_statement_due` *(v3.1.0)* | Nebenkostenabrechnung des letzten abgelaufenen Abrechnungszeitraums fällig (§ 556 Abs. 3 BGB) — nur, solange für diesen Zeitraum keine Abrechnung erfasst ist | Ende des Zeitraums + 12 Monate; fehlt der Tag im Monat, dessen Letzter (§ 188 Abs. 3 BGB) *(v3.15.0)*. Fällt das Datum auf Samstag, Sonntag oder einen bundesweiten Feiertag, bleibt es, und der Termin trägt `hint` (Satz in der Sprache der Anfrage, ohne Norm) und `hint_key` `calendar.hint.statementDueMayMove`; im Kalender-Abo eine Zeile in `DESCRIPTION` *(v3.15.0)* | nie |
| `objection_deadline` *(v3.1.0)* | letzter Tag für Einwände gegen eine Abrechnung | Zugang (`received_on`) + 12 Monate; fehlt der Tag im Monat, dessen Letzter, ohne Verschiebung am Wochenende *(v3.15.0)* | ab 30 Tagen vorher (`severity` dann `due`) |
| `co2_claim_deadline` *(v3.1.0)* | Etagenheizung zur Miete: Anteil des Vermieters an den CO₂-Kosten einfordern (CO2KostAufG § 6 Abs. 2) — nur mit `case: self_supplied` und Betrag über 0 | `deadline` aus `/api/co2-split`: Rechnungsdatum der Gasrechnung + 12 Monate; fehlt der Tag im Monat, dessen Letzter *(v3.15.0)*. *(v3.15.1)* Bei mehreren Rechnungen im Jahr die nächste offene, die nicht abgehakt ist; ein Eintrag je Jahr (`uid` bleibt, `occurrence` trägt das Datum) | ab 30 Tagen vorher (`severity` dann `due`) |
| `bill_expected` *(v3.5.0)* | Abrechnungszeitraum eines Vertrags beendet, keine Versorgerrechnung erfasst — [Abrechnung erwartet](#abrechnung-erwartet-v350) | Strom/Gas in DE: Ende + 42 Tage (§ 40c Abs. 2 EnWG); sonst Tag nach dem Ende | immer; `severity` `due`, nach der gesetzlichen Frist `overdue` |
| `reading_check` *(v3.9.0)* | Ablesung (oder Block) prüfen — [Zwischenablesung prüfen](#zwischenablesung-prüfen-v390) | heute | immer, bis „Stand ist richtig“, „nur für die Abrechnung“ oder ein korrigierter Stand ihn erledigt; nicht abhakbar |
| `reading_duplicate` *(v3.9.0)* | derselbe Stand am selben Tag zweimal eingetragen | heute | immer, bis eine gelöscht ist; nicht abhakbar |
| `level_shift` *(v3.9.0)* | Verbrauch über mindestens ein Jahr gleichbleibend anders als heute: Hinweis auf die Analyse-Zäsur | heute | bis abgehakt („Nicht jetzt“) oder eine Zäsur nahe `ref.date` gesetzt ist |
| `rights` *(v3.11.0)* | Befund „Deine Rechte als Kunde“ im Fenster; die Prüfung steht in `ref.check` — [Rechte als Kunde](#rechte-als-kunde-v3110) | ohne Frist heute; mit Frist (`ref.deadline`) die Frist | ohne Frist: solange die Empfehlung (Kategorie `recht`) steht; mit Frist ab 14 Tage vorher (`remind_on`); abhakbar |
| `contract_conflict` *(v3.11.0, GitHub #54)* | Verträge widersprechen sich bzw. Abschläge ein Vielfaches der Kosten (Empfehlung `r_contract_conflict`); Art in `ref.conflict`, dazu `ref.utility`, `meter_id`, `contract_id`, `other_id`, `recommendation_id`; `uid` = ID der Empfehlung, `title` = ihr Titel, `href` zu den Verträgen (bei `advance_vs_cost` zur Verbrauchsart) — [Abdeckung und Widersprüche](#verträge-phase-values_on-v340-additiv) | heute | solange die Empfehlung steht (Ausblenden = „Beides stimmt“); erledigt aus den Daten, sobald die Einträge passen; nicht abhakbar |
| `advance_plan_end` *(v3.14.0)* | ein Abschlagsplan, dessen Termine kein ganzes Jahr decken (etwa nach einem Einzug), endet; danach nimmt die App die Raten im Takt des Plans an (`advance_plan_end` am Vertragsstatus). `ref.plan_end`, `ref.assumed_from`, dazu `utility`, `meter_id`, `contract_id` | letzter genannter Termin | nach diesem Tag; erledigt aus den Daten, sobald der neue Plan eingetragen ist; nicht abhakbar |
| `climate_normal_sample` *(v3.15.0, GitHub #112)* | Das gespeicherte Klimanormal gleicht **genau** dem der Beispielhaushalte (jedes Feld samt Zeitpunkt des Abrufs; keine Ähnlichkeit), es ist kein Beispiel geladen und das Normal rechnet am eingestellten Standort. Titel „Das Klimanormal stammt vermutlich aus dem Beispielhaushalt. Bitte Standort prüfen.“, `href` `#/connections/weather` (Standort), `ref.fetched_on` (Tag des Abrufs im Normal der Beispiele, zugleich Anker des Vorkommens) | heute | sobald fällig; erledigt aus den Daten mit einem eigenen Normal oder einem anderen Standort; abhakbar (wer am Ort der Beispiele wohnt), je Fassung des Normals der Beispiele |
| `attachment_damaged` *(v3.15.1, GitHub #142)* | Die Datei eines Belegs ist beschädigt; er fehlt in jeder neuen Sicherung ([Beschädigte Belege](#damaged-receipts)). Titel „Der Beleg „{name}“ ist beschädigt und fehlt in neuen Sicherungen. Bitte neu hochladen oder löschen.“, je Beleg ein Ereignis, `ref.attachment_id`, `href` zu „Dokumente“ | heute | sobald gefunden; erledigt aus den Daten (gelöscht oder aus einer guten Sicherung zurück), nicht abhakbar |

**Zeitraum-Zähler *(v3.1.0)*.** Für einen Zähler mit Verbrauch je Zeitraum
rechnet `reading_due` ab dem Ende des letzten Zeitraums statt ab der letzten
Ablesung; `ref.last_reading` trägt dann dieses Datum.

**Mietverhältnis *(v3.1.0)*.** Die beiden Fristen der Nebenkostenabrechnung
gibt es nur mit `wohnverhaeltnis: "miete"`, *(v3.15.0)* nur im Land
Deutschland (§ 556 Abs. 3 BGB; bis v3.14 in jedem Land) und je Mietverhältnis
([Mietverhältnis](#mietverhältnis-v310)). Der Abrechnungszeitraum folgt aus
`billing_anchor`; `tenancy_statement_due` erscheint, wenn dieser Zeitraum im
Mietverhältnis liegt und keine Abrechnung mit einem Ende ab 31 Tagen vor seinem
Ende erfasst ist — `ref`: `{tenancy_id, period_to}`, `params.period` = Ende
des Zeitraums, `severity` `upcoming` (nach Ablauf `overdue`). `objection_deadline` gibt es je Abrechnung mit `received_on`,
bis die Frist verstrichen ist — `ref`: `{tenancy_id, statement_id, days}`.
Beide verweisen auf `#/tenancy`. Die Fristen sind ein Hinweis, keine
Rechtsberatung.

**CO₂-Kosten *(v3.1.0, H5)*.** `co2_claim_deadline` gibt es mit
`wohnverhaeltnis: "miete"` für die Abrechnungsjahre bis zwei Jahre zurück, wenn
`GET /api/co2-split` für das Jahr `case: self_supplied`, einen
`landlord_amount_eur` über 0 und eine `deadline` liefert, die noch nicht
verstrichen ist. Titel „CO₂-Kosten {Jahr}: Vermieteranteil von {Betrag} bis
heute einfordern“, `params` `{year, amount}` (Betrag formatiert), `href`
`#/tenancy`, `ref` `{year, landlord_amount_eur, days}`.

`severity`: `overdue` (Termin überfällig), `urgent` (Frist in höchstens
14 Tagen, Bestand dringend), `due` (fällig), `upcoming` (kommt noch). `title`
steht in der Sprache der Anfrage, `params` enthält seine Bausteine. `href` ist
die passende Ansicht der Oberfläche, `ref` verweist auf die Daten (Zähler,
Vertrag, Termin, Empfehlung). `uid` bleibt für dasselbe Objekt gleich — ein
erledigter Termin behält sie und rückt auf das neue Datum.

**Erledigt *(v3.4.0, F1024)*.** Jedes Ereignis trägt zusätzlich `title_key`
(Katalogschlüssel des Titels), `occurrence` (`uid@anker`), `can_mark_done` und
`done` (`null` oder ein Vermerk); Erledigtes ist nie `due_now` und steht mit
`severity` `upcoming`. Ein lückenloser Folgevertrag erledigt `cancel_by`,
`term_end`, `price_guarantee_end` und `price_increase` des Vorgängers von
selbst; weiterlaufende und unbefristete Verträge haben kein `cancel_by` mehr
(es stand jeden Tag auf heute). Einzelheiten:
[Erledigt mit Verlauf](#erledigt-mit-verlauf-v340).

**Zuständig *(v3.5.0, F1028)*.** Jedes Ereignis trägt additiv `assignee`,
`assignee_id` und `assignee_former` — bei Terminen die Zuständigkeit
([Zuständig an Terminen](#zuständig-an-terminen-v350)), sonst `null`, `null`,
`false`; *(v3.6.0)* dazu `assignee_deleted` (Person gelöscht, Name bleibt).

**Geerbt *(v3.7.0)*.** Ohne eigene Zuständigkeit tragen die vier Felder die
des Vertrags, sonst die des Zählers
([Zuständig an Zählern und Verträgen](#zuständig-an-zählern-und-verträgen-v370)),
dazu additiv `assignee_source`: `own` (am Termin), `contract`, `meter`,
*(v3.11.0)* `tenancy` oder `null` (niemand). Ein Termin am Zähler trägt
`ref.utility` und `ref.meter_id`.

| Art | geerbt von |
|---|---|
| `reminder` | Zähler des Termins (`utility`, `meter_id`) |
| `cancel_by`, `term_end`, `price_guarantee_end`, `price_increase`, `bill_expected`, *(v3.11.0)* `contract_conflict`, *(v3.14.0)* `advance_plan_end` | Vertrag, dann Zähler (eine Gruppe hat keine Zuständigkeit) |
| `reading_due`, `tank_reorder` | Zähler |
| `tenancy_statement_due`, `objection_deadline`, `co2_claim_deadline` | *(v3.11.0)* Mietverhältnis (`assignee_id`, `assignee_source: tenancy`), dann sein erster Wärmezähler (`meter_ids.heat[0]`, `meter`), sonst niemand — `objection_deadline` vom Mietverhältnis der Abrechnung, `co2_claim_deadline` vom Mietverhältnis des Jahres (das jüngste). Bis v3.10: niemand |

Beim Abhaken (`POST /api/agenda/done`) steht die Zuständigkeit als
Momentaufnahme `assignee` im Verlaufseintrag.

#### Abrechnung erwartet *(v3.5.0)*

`bill_expected` (F1029): Endet ein Abrechnungszeitraum eines echten Vertrags
(kein Schattenvertrag) einer Art mit Rechnungsprüfung (`supports_bill_check`:
Gas, Strom, Wasser, Fernwärme — nie Heizöl, Pellets, Einspeisung) und deckt
keine erfasste Versorgerrechnung ihn ab, steht das Ereignis in der Agenda.
Je Vertrag nur der jüngste beendete Zeitraum:

- **läuft** (auch weiterlaufend): die zuletzt abgeschlossene Periode nach
  `billing_cycle_anchor_<art>`, ab Vertragsbeginn; kürzer als 60 Tage → kein
  Ereignis;
- **beendet**: Schlussrechnung vom letzten Stichtag bis zum Ende (ein
  weiterlaufender Vertrag endet am Tag vor dem Folgevertrag); schließt ein
  Folgevertrag desselben Versorgers lückenlos an, keine.

Nicht für Zeiträume, die vor mehr als 120 Tagen endeten
(`BillExpectedService::WINDOW_DAYS`: Frist 42 Tage plus gut elf Wochen; danach
entfällt das Ereignis ohne Verlaufseintrag), die vor der ersten
Ablesung (bzw. dem ersten Zeitraum) enden oder vor einer wirksamen
Analyse-Zäsur. **Passend** ist eine Rechnung am Zähler, an einem Mitglied
der Gruppe oder an der Gruppe, ohne oder mit diesem `contract_id`, deren
`period_to` höchstens 31 Tage vom Periodenende abweicht — dann gibt es kein
Ereignis.

**Frist** (`Countries::BILL_DEADLINE_DAYS`): nur Strom und Gas in
Deutschland, 42 Tage nach dem Ende (§ 40c Abs. 2 EnWG: sechs Wochen nach dem
Abrechnungszeitraum bzw. nach Beendigung des Lieferverhältnisses); danach
`overdue` mit dem Titel „… — gesetzliche Frist verstrichen, beim Versorger
nachfragen“. Fernwärme (§ 4 Abs. 3 FFVAV) und Wasser (§ 24 Abs. 1
AVBWasserV) kennen keine Frist: `deadline: null`, nie `overdue`. Die
monatliche Abrechnung (drei Wochen) und § 193 BGB bildet die App nicht ab.

| Feld | Wert |
|---|---|
| `uid` | `bill_expected-<vertrag>-<periodenende>`; `occurrence` = `uid@<periodenende>` |
| `title_key` | `calendar.event.billExpected`, `…billOverdue`, `…finalBillExpected`, `…finalBillOverdue`; `params` `{label, provider, from, until}` (Tage als JJJJ-MM-TT, im `title` in der Schreibweise der Sprache) |
| `date` | `deadline`, ohne Frist der Tag nach dem Periodenende |
| `ref` | `{utility, meter_id (Zähler oder Gruppe), contract_id, period_from, period_until, final, deadline, overdue}` |
| `href` | `#/bill-check?utility=…&meter=…&from=…&until=…&capture=1` — Rechnung prüfen mit diesem Zeitraum und offenem Abschnitt zum Erfassen |
| `can_mark_done` | ja — abgehakt heißt „kam ohne Erfassung“ (`reason` `activity.reason.billWithout`) |

Erfasst (`POST /api/utility/{u}/bills`) oder geändert, sodass eine Rechnung
die Periode abdeckt, entsteht ein Verlaufseintrag `auto_done` mit `reason`
`activity.reason.bill` und `ref.bill_id`; Löschen oder Verschieben der
Rechnung streicht ihn durch, das Ereignis ist wieder offen.

### Rechte als Kunde *(v3.11.0)*

`GET /api/rights` liefert die Befunde der Prüfungen „Deine Rechte als Kunde“
(F1035): Rechnung zu spät, Abschlag deutlich zu hoch, Preisänderung mit
Sonderkündigung, Bonus nicht gutgeschrieben, Schätzung trotz eigener Ablesung,
Entgelt für den Messstellenbetrieb über der Obergrenze, Frist beim
Gebührenbescheid. Es gibt sie nur in einem Land mit hinterlegten Rechtsregeln
(heute Deutschland, Einstellung `country`); sonst `enabled: false` und keine
Befunde. Jeder Befund nennt seine Normen mit Quelle und Stand und ist ein
Hinweis, keine Rechtsberatung. Ohne Filter kommen alle Befunde, auch die
außerhalb des Fensters (`todo: false`, für „Rechnung prüfen“).
*(v3.11.0, additiv)* `bills_recorded`: Zahl der erfassten Versorgerrechnungen
über alle Arten; ohne Rechnung haben die meisten Prüfungen nichts zu prüfen, und
die Empfehlungsseite sagt das.
Stabilitätsklasse B.

```json
{ "success": true, "data": {
  "enabled": true, "country": "DE", "today": "2026-11-17", "bills_recorded": 3,
  "findings": [
    { "id": "rights-bonus_missing-3f2a9c1e0b7d", "check": "bonus_missing", "severity": "warning",
      "utility": "strom", "meter_id": "m_strom_main", "contract_id": "c_strom_003", "bill_id": "b_3f9c0a1d2e4b",
      "date": "2026-10-20", "deadline": null, "remind_on": null, "amount_eur": 100.0,
      "facts": { "bonus_eur": 100.0, "bill_date": "2026-10-20" },
      "params": { "bonus_eur": 100.0, "bill_date": "2026-10-20" },
      "rules": ["de.enwg.41.4", "de.vz.bonus"],
      "norms": [ { "key": "de.enwg.41.4", "norm": "§ 41 Abs. 4 Satz 2 Nr. 6, Abs. 1 Satz 2 Nr. 5 EnWG",
                   "url": "https://www.gesetze-im-internet.de/enwg_2005/__41.html",
                   "checked_on": "2026-11-03", "status": "W" } ],
      "title_key": "rights.bonus_missing.title", "text_key": "rights.bonus_missing.text",
      "title": "…", "text": "…",
      "footer": "Hinweis, keine Rechtsberatung. Grundlage: § 41 Abs. 4 Satz 2 Nr. 6, Abs. 1 Satz 2 Nr. 5 EnWG (Stand 03.11.2026). Hilfe: Verbraucherzentrale, Schlichtungsstelle Energie.",
      "help": "Hilfe: Verbraucherzentrale, Schlichtungsstelle Energie.",
      "letter": "complaint", "todo": true, "href": "#/bill-check?utility=strom&meter=m_strom_main" } ],
  "failed": [] } }
```

| Feld | Bedeutung |
|---|---|
| `id` | stabil: `rights-<check>-<12 Hex>` aus Prüfung und Bezug (Art, Zähler, Vertrag, Rechnung, dazu ein `key` der Prüfung, wenn es an einem Bezug mehrere gibt). Dieselbe ID haben Empfehlung (`id`) und „Zu tun“ (`uid`) |
| `check` | die Prüfung: `bill_late`, `advance_high`, `special_termination`, `bonus_missing`, `estimate_despite_reading`, `metering_cap`, `fee_notice_deadline` |
| `severity` | `info` oder `warning` |
| `utility`, `meter_id`, `contract_id`, `bill_id` | Bezug; `meter_id` kann eine Zählergruppe sein; was fehlt, ist `null` |
| `date` | Anlass (Rechnungsdatum, Beginn eines Abschlags, Tag der Preisänderung, Datum des Bescheids), nie „heute“; daran hängt das Erledigt-Vorkommen |
| `deadline`, `remind_on` | Frist (Sonderkündigung, Gebührenbescheid) und ab wann sie unter „Zu tun“ steht (14 Tage vorher); sonst `null` |
| `amount_eur` | Betrag, um den es geht (Bonus, zu viel Abschlag je Rate, Messentgelt über der Grenze) oder `null` |
| `facts`, `params` | Zahlen für Text und Brief (Objekt); `params` sind die Platzhalter der Texte, roh (Tage als JJJJ-MM-TT) |
| `rules`, `norms` | Schlüssel der Rechtsregeln und je Regel `{key, norm, url, checked_on, status}`; `status` `W` (Wortlaut abgerufen), `S` (Sekundärquelle), `G` (gegenlesen) |
| `title_key`, `text_key`, `title`, `text` | Katalogschlüssel und Texte in der Sprache der Anfrage (Tage, Beträge und Prozente in deren Schreibweise) |
| `footer`, `help` | „Hinweis, keine Rechtsberatung. Grundlage: … (Stand …).“ mit dem ältesten Abruf der genannten Quellen; `help`: wo es Hilfe gibt (bei Strom und Gas mit der Schlichtungsstelle Energie) |
| `letter` | Briefvorlage, die der Befund anbietet (`special_termination`, `advance_adjustment`, `estimate_query`, `complaint`, `objection`), oder `null`. Ein Brief entsteht nur auf Knopfdruck |
| `todo` | im Fenster: Eine Frist läuft noch, oder der Anlass liegt höchstens 120 Tage zurück. Nur dann Empfehlung und „Zu tun“. *(v3.12.0)* Beim Gebührenbescheid ohne Zustellung bis 7 Tage nach dem frühesten Ende, mit späterem Zugang bis zum spätesten Ende (Monat ab dem vierten Tag nach dem Zugang; `facts.soft_until`, auch `params.soft_until`); in dieser Zeit `facts.maybe_expired: true`, der Brief bleibt, `facts.expired` wird erst danach `true`. `facts.known_basis`: `post` (vierter Tag nach dem Bescheiddatum), `received` („Erhalten am“ der Rechnung, nach dem vierten Tag) oder `served` (Zustellung) |
| `href` | Sprungziel in der App |

`failed` nennt Prüfungen, die mit einem Fehler abbrachen (`{check, error}`);
die übrigen Befunde kommen trotzdem. Filter: `?utility=`, `?meter_id=`,
`?contract_id=`, `?bill_id=`, `?check=` vergleichen genau, `?todo=1` liefert
nur Befunde im Fenster. Die Pages-Demo kennt nur die Antwort ohne Filter.

**Empfehlung und „Zu tun“.** Jeder Befund im Fenster ist eine Empfehlung der
Kategorie `recht` (`GET /api/recommendations`: `id` = ID des Befunds,
`evidence` mit Bezug, `check`, `finding_id`, `date`, `deadline`, `amount_eur`,
`letter`, `norms`, `footer`, `help`, `href`) und ein Ereignis der
[Agenda](#get-apiagendadays90-v310) (`kind: rights`, `uid` = ID, `ref` mit Bezug,
`check`, `deadline`, `letter`, `amount_eur` und, solange die Empfehlung steht,
`recommendation_id`; dann ist `href` seit v3.12.0 die Sprungmarke
`#/todo?art=rec&rec=<id>`, sonst das Ziel des Befunds). Innerhalb derselben
`severity` stehen die Empfehlungen der Kategorie `recht` seit v3.12.0 zuerst.
Ausblenden nimmt einen Befund ohne Frist aus „Zu tun“;
bei einem mit Frist hält es mindestens bis zur Frist, und die Frist bleibt als
Termin im Kalender. Abhaken (`POST /api/agenda/done`) gilt für das Vorkommen
am Anlass `date`. Zuständig ist die Person des Vertrags, sonst die des Zählers.
Home Assistant meldet Befunde als Punkte aus „Zu tun“, nicht zusätzlich als
Warnung; im Jahresbericht steht ein Befund nur mit Frist unter den Terminen.

#### Brief zu einem Befund *(v3.11.0)*

`POST /api/letters/render` schreibt einen Brief zu einem Befund, der einen
anbietet (`letter`), aus fester Vorlage (F1036). Der Brief ist immer Deutsch;
Normen nennt er nur aus den hinterlegten Rechtsregeln, fehlende Angaben stehen
als sichtbare Lücke `[…]` darin. Die App speichert nichts davon (auch nicht
Absender und Empfänger); die Route ist auch mit einem Lese-Schlüssel erlaubt.
Stabilitätsklasse B.

```json
{ "finding_id": "rights-special_termination-3f2a9c1e0b7d", "format": "text",
  "sender": ["Erika Mustermann", "Musterweg 1", "12345 Musterstadt"],
  "recipient": ["Stadtwerke Musterstadt", "Postfach 12 34", "12345 Musterstadt"],
  "place": "Musterstadt", "refs": { "customer_number": "K-4711" },
  "extra": { "reading_value": 12345.6, "reading_date": "2026-11-30" } }
```

| Feld | Bedeutung |
|---|---|
| `finding_id` | ID des Befunds (`GET /api/rights`); unbekannt → `404` (`errors.letter.findingNotFound`) |
| `kind` | Vorlage; ohne Angabe die des Befunds. Eine andere → `422` (`errors.letter.notOffered`), unbekannt → `400` |
| `utility`, `contract_id` | *(v3.12.0)* statt `finding_id`: Brief aus dem Vertrag ([s. u.](#brief-am-vertrag-ohne-befund-v3120)) |
| `format` | `text` (Standard): JSON mit `kind`, `subject`, `lines`, `text`, `gaps` (fehlende Angaben), `form` (`text` Textform genügt, `written` unterschreiben), `norms`, `refs`, `paragraphs`, `defaults` (Vorbelegung aus Vertrag, Zähler und Befund), `finding` (Titel, Text, Fußzeile, Frist in der Sprache der Anfrage). `pdf`: die Datei, DIN 5008 Form B für den Fensterumschlag |
| `sender`, `recipient` | je höchstens 6 Zeilen mit 60 Zeichen (Liste oder Text mit Zeilenumbrüchen); ohne `recipient` der Anbieter des Vertrags, *seit v3.12.0* mit seiner Anschrift `provider_address`; ohne `sender` *(v3.12.0)* der Absender aus dem Haushalt (`letter_sender_name`, `letter_sender_address`), `[]` lässt ihn leer |
| `place` | Ort vor dem Datum; ohne Angabe *(v3.12.0)* aus der letzten Zeile der Anschrift des Absenders, der im Brief steht (aus `sender`, sonst aus dem Haushalt), wenn sie mit einer Postleitzahl beginnt. `sources.sender` nennt die Herkunft des Absenders: `household` (auch unverändert mitgeschickt), `request` (ein anderer aus der Anfrage) oder `null` (keiner) |
| `refs` | Angaben zur Zuordnung: `customer_number`, `contract_number`, `meter_serial`, `malo_id`, `supply_address`, `invoice_number`, `file_number`; ohne Angabe aus Vertrag, Zähler und *(v3.12.0)* Haushalt (`letter_supply_address`), `""` lässt sie weg |
| `extra` | je Vorlage: `special_termination` `reading_value`, `reading_date`; `advance_adjustment` `amount_eur`, `reasons`; `estimate_query` `attach_photo`; `complaint` `note`; `objection` `confirm_objection` (Pflicht, sonst `422` `errors.letter.confirmRequired`), `levy`, `reason`, `suspend`; `termination` `term_date`, `reading_value`, `reading_date` |

Vorlagen: `special_termination` (Kündigung wegen Preisänderung),
`advance_adjustment` (Antrag auf Anpassung des Abschlags), `estimate_query`
(Rückfrage zur Schätzung), `complaint` (Beanstandung: Rechnung zu spät, Bonus
fehlt, Messentgelt), `objection` (Widerspruch gegen einen Gebührenbescheid, nur
wenn die Rechtsbehelfsbelehrung „Widerspruch“ nennt). Ungültige Eingaben →
`400` (`errors.letter.fieldInvalid`, `errors.letter.formatInvalid`). In der
Pages-Demo ist nur der erste Entwurf vorberechnet. *(v3.15.0)* Bei
`special_termination` und `termination` trägt das Modell `arrival` (`key`,
`norm`, `url`, `checked_on`, `status` der Regel zu § 130 Abs. 1 Satz 1 BGB):
Der Dialog sagt damit, dass der Brief bis zum Stichtag ankommen muss. Nur im
Land mit dieser Regel (Deutschland), sonst fehlt das Feld; der Brief selbst
ändert sich nicht.

#### Brief am Vertrag, ohne Befund *(v3.12.0)*

`POST /api/letters/render` nimmt statt `finding_id` auch `utility` und
`contract_id`; `kind` ist dann Pflicht. Rechte wie beim Befund, gespeichert wird
nichts. Es gibt zwei Vorlagen: `advance_adjustment` (Antrag auf Anpassung des
Abschlags) und `termination` (Kündigung zum nächstmöglichen Termin, ohne Norm und
ohne Rechtsaussage; `form: written` nur bei Fernwärme, Prüfbericht Nr. 30).
`GET /api/utility/{u}/contracts` und `…/contracts/{id}` nennen je Vertrag in
`letters`, was er anbietet:

| Vertrag | `letters` |
|---|---|
| Strom, Gas, Fernwärme, laufend | `advance_adjustment` (nur im Land mit Rechtsregeln), `termination` |
| Wasser, laufend | `advance_adjustment`, ohne Norm (nur im Land mit Rechtsregeln) |
| beginnt erst | `termination` (Wasser: nichts) |
| Angebot, beendet, andere Verbrauchsarten | nichts |

Eine andere Vorlage → `422` (`errors.letter.notOffered`), das gilt ausdrücklich
für `special_termination`, `complaint`, `estimate_query` und `objection`: Sie
behaupten etwas und gibt es nur aus einem Befund. Unbekannter Vertrag oder
unbekannte Verbrauchsart → `404` (`errors.letter.contractNotFound`). `model`
trägt `finding_id: null`, `contract_id` und `rules` (gibt es Rechtsregeln für das
Land?). `extra.amount_eur` ist vorbelegt mit dem Vorschlag der Saldo-Karte, wenn
sie einen zeigt, `extra.term_date` mit dem Termin laut Vertrag; sonst bleibt eine
Lücke. *(v3.12.0)* Ist der Termin eine Lücke, sagt `term_gap` warum
(`{reason, cancel_by, end}`): `missed` (der Stichtag vor dem Ende ist vorbei),
`renewed` (der Vertrag läuft nach seinem Ende weiter), `no_notice` (keine
Kündigungsfrist eingetragen; `end` sagt, ob ein Ende eingetragen ist, und der
Dialog nennt nur, was fehlt), *(v3.13.0)* `basic_supply` (Grundversorgung in
Deutschland, Strom oder Gas: die zwei Wochen laufen ab dem Zugang des Briefs,
der Termin ist deshalb **immer** eine Lücke, mit und ohne Ende und Frist; bis
v3.12 nannte der Brief bei eingetragenem vergangenem Ende heute + 14 Tage).
`term_assumed` statt `term_gap`: Der Termin folgte nur aus der Annahme nach
§ 32 AVBFernwärmeV.

#### Neue Felder *(v3.11.0, additiv)*

Alle optional; Schema 1.8.0 bleibt, Daten ohne die Felder bleiben unverändert,
die Sicherung trägt sie mit. Leer (`null`, `""`) entfernt einen Wert; ein
ungültiger Wert ist ein Fehler (`400`), kein stilles Verwerfen.

| Ort | Feld | Werte |
|---|---|---|
| Rechnung | `received_on` | Zugang der Rechnung, JJJJ-MM-TT (`errors.bill.valueInvalid`) |
| Rechnung | `invoice_number` | Rechnungsnummer, Text bis 80 Zeichen (Rand ohne Leerzeichen); Bezug in den Briefen; der Posteingang übernimmt sie |
| Rechnung | `reading_estimated` | `{start, end}`: Die Rechnung nennt den Anfangs- bzw. Endstand geschätzt |
| Rechnung | `estimated_end_reading` | *(Skeptiker M5)* `{value, on}`: der geschätzte Endstand laut Rechnung (`on` im Zeitraum oder am Tag danach, ohne Angabe das Ende); keine Ablesung, nicht im Verbrauch. Anlegen und Ändern antworten mit `warnings: ["estimated_reading_backwards"]` und `estimated_reading_neighbor {date, counter}`, wenn er über einer späteren oder unter einer früheren eigenen Ablesung liegt; *(Nachprüfung)* ebenso der Vorschlag im Posteingang (`estimate_backwards {date, counter}`) und `applied[]` nach dem Übernehmen |
| Rechnung | `items[].kind: metering`, `items[].basis`, `items[].vat_pct` | Entgelt für den Messstellenbetrieb; `net` oder `gross` wie gedruckt; Steuersatz 0–30 |
| Rechnung (Wasser) | `notice` | Gebührenbescheid `{public_law, dated_on, served_on, remedy, file_number}`; `remedy` `objection`, `action` oder `null`; `dated_on` Pflicht mit `public_law`; bei einer anderen Art `400` |
| Vertrag | `supply_kind` | `basic` (Grundversorgung) oder `special` (Sondervertrag); fehlt = nicht angegeben (`errors.contract.valueInvalid`) |
| Vertrag (Gas, Fernwärme) | `quantity_split` | *(v3.15.0, F1045)* `degree_days` oder `days`: Aufteilung bei Preisänderung; fehlt oder leer = Vorgabe des Lands (`errors.contract.quantitySplitInvalid`, andere Arten: 400) |
| jede Preisliste eines Vertrags | `announced_on`, `vat_pct` je Eintrag | Datum des Schreibens, das den Preis ankündigt (eine einseitige Änderung, kein Stufenpreis); Steuersatz, den der Preis enthält, 0–30 |
| jede Preisliste eines Vertrags | `special_termination_until` je Eintrag | „Kündigung bis …“ laut Schreiben, JJJJ-MM-TT; liegt es vor dem Tag vor der Änderung, ist es der Termin der Sonderkündigung (beide im Text) |
| Zähler (Strom) | `metering_device`, `msb_basic` | `conventional`, `mme` (moderne Messeinrichtung) oder `imsys` (intelligentes Messsystem); `true` grundzuständiger, `false` frei gewählter Messstellenbetreiber (`errors.meter.valueInvalid`, auch bei einer anderen Art) |
| Zähler (Einspeisung) | `pv_kw` | Leistung der Anlage in kW |
| Ablesung | `reported_on` | an den Versorger gemeldet am, JJJJ-MM-TT (`errors.reading.reportedOnInvalid`) |
| Posteingang | `schema_version` 7 | neue Felder an Rechnung, Preisänderung und Vertragsbestätigung — [Posteingang](#posteingang-v370) |

### `GET /api/calendar.ics` *(v3.1.0)*

Dieselben Ereignisse als abonnierbarer Kalender nach RFC 5545, ohne
Drittdienst. Stabilitätsklasse A für die **Form** (ganztägige Ereignisse,
Felder unten) und die **UIDs**; die Texte können sich mit einer Übersetzung
ändern. Einrichtung in Apple Kalender, Thunderbird und Google Kalender:
[Kalender abonnieren](../anleitungen/kalender.md).

- Ereignisse der nächsten **365 Tage** (`/api/agenda` mit `days=365`), ganztägig
  (`DTSTART;VALUE=DATE`, `DTEND` = Folgetag), `TRANSP:TRANSPARENT` (blockiert
  keine Zeit), `CATEGORIES` = Art in Großbuchstaben.
- `UID:<art>-<id>@<instance_id>`, etwa `cancel_by-c_strom_003@et_3f9a1c0b7d2e4a61`.
  Formen: `reminder-<id>`, `reading-<utility>-<zähler>`, `cancel_by-<vertrag>`,
  `term_end-<vertrag>`, `price_guarantee_end-<vertrag>`,
  `price_increase-<vertrag>-<datum>`, `tank_reorder-<utility>-<zähler>`, seit
  v3.1.0 `tenancy_statement_due-<mietverhältnis>-<zeitraumende>`,
  `objection_deadline-<abrechnung>` und `co2_claim_deadline-<jahr>`, seit
  v3.5.0 `bill_expected-<vertrag>-<periodenende>`. Wird ein
  Termin erledigt, steht beim nächsten Abruf dasselbe Ereignis am neuen Datum.
- *(v3.5.0)* Ein Termin mit Zuständigkeit trägt `DESCRIPTION:Zuständig: <Name>`
  (Text `calendar.assignee`; nach dem Löschen der Person mit „ehemalige
  Person“) — nur die Zeile, keine Benachrichtigung. *(v3.7.0)* Geerbte
  Zuständigkeit mit Zusatz: `Zuständig: <Name> (über den Vertrag)` bzw.
  `(über den Zähler)` (`calendar.assigneeContract`, `…Meter`), *(v3.11.0)*
  Mietfristen `(über das Mietverhältnis)` (`calendar.assigneeTenancy`).
- *(v3.7.0)* **`?person=<id>`** (eine Personen-ID wie `u_3f9a1c2e`, sonst 400
  `errors.assignee.unknown`): nur Ereignisse, die bei dieser Person liegen —
  eigene oder geerbte Zuständigkeit per ID, ein freier Name am Termin, wenn er
  ihrem gleicht; gelöschte und „ehemalige Person“ zählen nicht.
  `X-WR-CALNAME` nennt die Person (`calendar.nameFor`). Mit dem Kalender-Link
  zusammen: `…/calendar.ics?token=etk_…&person=u_…`.
- Vorab-Erinnerung (`VALARM`, `TRIGGER:-P<n>D`) für Termine, Kündigungsstichtage,
  Vertragsenden, Preisgarantien, Preiserhöhungen und *(v3.11.0)* Befunde von
  „Deine Rechte als Kunde“ mit Frist (`rights` mit `ref.deadline`); `<n>` ist
  `reminder_warn_days_before` (Einstellung, Standard 14, `0` = keine). Die
  Fristen der Nebenkostenabrechnung und der CO₂-Erstattung (v3.1.0) und
  Hinweise ohne Frist tragen keine Vorab-Erinnerung.
- *(v3.4.0)* **Erledigtes** (`done` in der Agenda) bleibt mit derselben UID im
  Kalender, `SUMMARY` beginnt mit „✓ “, ein `VALARM` entfällt.
- `REFRESH-INTERVAL;VALUE=DURATION:PT12H` und `X-PUBLISHED-TTL:PT12H`: Kalender
  fragen alle 12 Stunden neu an. `X-WR-CALNAME` ist der Name des Kalenders.
- Texte in der **Standardsprache der Installation** — Kalender schicken keine
  Sprache mit.
- Antwortkopf `Content-Type: text/calendar; charset=utf-8`,
  `Cache-Control: private, max-age=900`; Zeilen über 75 Byte gefaltet, CRLF.

```text
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//Energietracker//Kalender//DE
CALSCALE:GREGORIAN
METHOD:PUBLISH
X-WR-CALNAME:Energietracker: Fristen und Termine
REFRESH-INTERVAL;VALUE=DURATION:PT12H
X-PUBLISHED-TTL:PT12H
BEGIN:VEVENT
UID:cancel_by-c_strom_003@et_3f9a1c0b7d2e4a61
DTSTAMP:20261007T071502Z
DTSTART;VALUE=DATE:20261130
DTEND;VALUE=DATE:20261201
SUMMARY:Strom: letzter Tag für die Kündigung (Stadtwerke Musterstadt)
CATEGORIES:CANCEL_BY
TRANSP:TRANSPARENT
BEGIN:VALARM
ACTION:DISPLAY
DESCRIPTION:Strom: letzter Tag für die Kündigung (Stadtwerke Musterstadt)
TRIGGER:-P14D
END:VALARM
END:VEVENT
END:VCALENDAR
```

**Zugang.** Ohne Anmeldung offen wie jede Route. Mit Anmeldung: Sitzung oder
API-Schlüssel in der Kopfzeile, für Kalender-Apps ein Schlüssel mit Bereich
`calendar` im Link — `…/api.php/api/calendar.ics?token=etk_…`. Nur dieser
Bereich gilt im Link (s. [Anmeldung](#anmeldung-v260-opt-in)). Die Oberfläche legt
ihn unter Zu tun → Termine → „Im Kalender abonnieren“ an; widerrufen lässt er
sich unter Verbindungen → Schlüssel.

### `GET /api/summary` *(v3.1.0)*

Kennzahlen für Home Assistant und Skripte in einer flachen Antwort: eine
Abfrage für alle Sensoren statt `consumption`, `contract-status` und
`forecast` je Zähler. Stabilitätsklasse A mit eigener Versionsnummer
`summary_version` (heute `1`): **Jeder Schlüssel ist immer da** — mit Wert oder
`null` —, neue kommen nur hinzu, die Nummer steigt nur bei einem Bruch.

| Parameter | Bedeutung |
|---|---|
| `utility` | nur diese Verbrauchsart |
| `meter` | nur dieser Zähler — interne ID oder Alias (`external_id`) |

```json
{ "success": true, "data": {
  "summary_version": 1,
  "instance_id": "et_3f9a1c0b7d2e4a61",
  "generated_at": "2026-10-07T09:15:02+02:00",
  "app_version": "3.1.0",
  "currency": "EUR",
  "meters": [
    { "key": "strom.m_strom_main", "utility": "strom", "meter_id": "m_strom_main",
      "external_id": "stromzaehler_haus", "name": "Hauptzähler Strom",
      "unit": "kWh", "consumption_unit": "kWh", "role": "household", "is_sub_meter": false,
      "last_reading_date": "2026-09-30", "last_counter": 48211.4,
      "days_since_reading": 7, "reading_due": false,
      "month_to_date": { "value": 61.2, "estimated": true },
      "year_to_date":  { "value": 2318.7, "estimated": true },
      "contract": { "contract_id": "c_strom_003", "provider": "Stadtwerke Musterstadt",
        "tariff_name": "Strom Basis", "working_price_ct": 29.8, "base_price_month": 12.5,
        "advance_month": 78, "suggested_advance": 74, "balance": -41.3,
        "projected_end_balance": -52.9, "verdict": "refund", "balance_as_of": "2026-10-07",
        "period_end": "2027-03-31", "period_last_day": "2027-03-31",
        "cancel_by": "2027-02-28", "days_to_cancel": 144,
        "price_increase_from": null },
      "forecast_12m": { "value": 3120.4, "cost": 1080.55, "low": 2890.1, "high": 3350.7 },
      "tank": null,
      "capture": "counter",
      "utility_label": "Strom",
      "group_contract": null,
      "group_forecast_12m": null }
  ],
  "pv": { "autarky_pct_ytd": null, "self_consumption_pct_ytd": null, "strom_saldo_ytd": null },
  "agenda": { "due": 1, "overdue": 0,
              "next": { "kind": "reminder", "date": "2026-10-15", "title": "Rauchmelder prüfen" } },
  "warnings": 0
}}
```

| Feld | Bedeutung |
|---|---|
| `instance_id` | Kennung dieser Installation (`et_` + 16 Hexziffern), beim ersten Bedarf angelegt in `data/instance.json`. Der Kalender bildet daraus seine UIDs; Skripte unterscheiden damit mehrere Installationen. Bewusst **nicht** in der Sicherung — sonst trügen zwei Installationen nach einem Restore dieselbe |
| `currency` | Währung der Beträge (Einstellung, nicht umgerechnet) |
| `meters[]` | je Zähler in Betrieb der aktiven Verbrauchsarten ein Eintrag |
| `pv` | Autarkie- und Eigenverbrauchsquote (%) und Strom-Saldo des laufenden Jahres, sonst `null` |
| `agenda` | `due` = Einträge unter „Zu tun“, `overdue` = davon überfällig oder dringend, `next` = nächster Termin bzw. nächste Frist (`kind`, `date`, `title`) oder `null`; seit v3.4.0 jeweils ohne Erledigtes; seit v3.5.0 zählt `bill_expected` mit (überfällig nach der gesetzlichen Frist, `next` mit ihrem Datum) |
| `warnings` | Zahl der unbestätigten verdächtigen Stände (Home Assistant) |

Je Zähler:

| Feld | Bedeutung |
|---|---|
| `key` | `<utility>.<meter_id>` — eindeutig, Grundlage der Home-Assistant-Vorlage |
| `external_id` | Alias für Home Assistant oder `null` |
| `unit`, `consumption_unit` | Einheit des Zählerstands bzw. des Verbrauchs (bei Gas m³ und kWh) |
| `role`, `is_sub_meter` | die **wirksame** Rolle des Zählers — ohne gespeicherte Rolle die Standardrolle der Art (etwa `household`), `null` nur bei Arten ohne Rollen —, Subzähler ja/nein |
| `last_reading_date`, `last_counter`, `days_since_reading` | letzte gültige Ablesung (ohne verdächtige und geplante). Bei einem Zähler mit Verbrauch je Zeitraum: `last_reading_date` = Ende des letzten Zeitraums, `last_counter` `null`, die Tage ab diesem Ende |
| `reading_due` | Ablesung bzw. nächster Zeitraum älter als `alert_days_since_reading` (nur kumulative Zähler) |
| `last_change_date`, `days_since_change` | *(v3.14.0, additiv)* Tag der letzten Änderung des Stands (die erste Ablesung mit dem heutigen Stand, ohne verdächtige und geplante, am Stichtag) und die Tage seitdem; `null` ohne Zählerstände (Zeitraum, Lieferung, keine Ablesung). Dieselbe Zahl zählt der Hinweis `reading_stale` |
| `capture` | *(v3.1.0)* Erfassungsart: `counter` (Zählerstände) oder `period` (Verbrauch je Zeitraum) |
| `utility_label` | *(v3.9.0)* Name der Verbrauchsart in der Sprache der Anfrage (ohne `X-ET-Language` die der Installation), etwa „Strom“ |
| `month_to_date`, `year_to_date` | Verbrauch des laufenden Monats bzw. Jahres in `consumption_unit`, `estimated: true` = enthält geschätzte Tage; `null` ohne Daten im Jahr. *(v3.13.0)* `year_to_date` ist die Summe der ungerundeten Tagesabschnitte, erst am Ende gerundet (zwei Stände mit 2.000 kWh Abstand ergeben 2.000 kWh, nicht die Summe der auf 0,1 gerundeten Monate). *(v3.15.1)* Teilt der Vertrag das Jahr nach Gradtagzahlen (Heizgas), folgt `year_to_date` dieser Teilung, wie `kwh` des laufenden Abrechnungsjahrs; `month_to_date` bleibt der Monatswert (Spalte „Verbrauch“). Im Januar können beide deshalb verschieden sein |
| `contract` | laufender Vertrag (Arten mit Verträgen), sonst `null`: Preise und Abschlag, `balance` und `projected_end_balance` mit dem Vorzeichen von `contract-status` (positiv = Nachzahlung, bei der Einspeisung = Auszahlung), `verdict`, `period_end`, *(v3.7.0, additiv)* `period_last_day`, `cancel_by`, `days_to_cancel`, `price_increase_from`. *(v3.10.0, additiv)* `projected_end_balance_total` ist immer gefüllt: der erwartete Saldo der ganzen Abrechnung wie auf der Saldo-Karte, also die Summe `settle_balance`, wenn eine Abrechnung mehrere Verträge abrechnet (Tarifwechsel beim selben Versorger), sonst derselbe Wert wie `projected_end_balance`; `projected_end_balance` bleibt der Wert des Vertrags. Die Home-Assistant-Vorlage führt beide als Attribute des Saldo-Sensors. `period_end` ist bei einem Vertrag mit gepflegtem Ende dieses Ende (einschließlich), sonst der Stichtag der nächsten Abrechnung — der **erste Tag der nächsten Periode**; so bleibt es für bestehende Sensoren. `period_last_day` ist immer der **letzte Tag** der Periode: das Ende selbst bzw. der Tag vor dem Stichtag (Stichtag 01-09: `period_end` 2027-09-01, `period_last_day` 2027-08-31). Seit v3.4.0 sind `cancel_by` und `days_to_cancel` `null`, wenn der Vertrag keinen datierten Stichtag hat (weiterlaufend, unbefristet, jederzeit kündbar — bis v3.3 stand dort jeden Tag „heute“) oder ein Folgevertrag lückenlos anschließt. *(v3.13.0)* Ausnahme: Fernwärme in der Verlängerung nach § 32 AVBFernwärmeV (`notice_basis: renewal_term`) hat einen datierten Stichtag; dort steht er |
| `forecast_12m` | Prognose der nächsten zwölf Monate: `value` in `consumption_unit`, `cost` (bei reiner Erzeugung `null`), `low`/`high` = Jahresband; `null` bei Heizöl/Pellets oder ohne gültige Prognose. *(v3.13.0, additiv, nur wenn wahr)* `price_missing: true`, wenn in einem der Monate ein Vertrag ohne Arbeitspreis rechnet: `cost` sind dann keine Verbrauchskosten. *(v3.13.0)* An einem Zählwerk, das über einen Gruppenvertrag rechnet, ist das der Gruppenvertrag, wenn er für dieses Zählwerk keinen Arbeitspreis hat; die Prognosemonate des Zählwerks tragen ihn als `contract_id`. *(v3.14.0, additiv, nur wenn größer 0)* `price_missing_days`: Tage ohne Arbeitspreis in Teilmonaten der zwölf Monate (dort hat `cost` einen Betrag, die Tage ohne Preis zum letzten bekannten Preis). *(v3.15.0, additiv, nur wenn größer 0)* `price_assumed`: Monate der zwölf, die bei einem Vertrag mit Preisen je Monat mit angenommenem Preis rechnen (derselbe Monat des jüngsten Jahres mit Preis, sonst der letzte Preis) |
| `contract.price_months` | *(v3.15.0, additiv, nur wenn gesetzt)* Vertrag mit Preisen je Monat: die Monate des Saldos ohne eigenen Monatspreis wie am Vertragsstatus (`carried` bis heute, der laufende mit `running`; `assumed` bis zur Abrechnung). Die Übersicht nennt sie an der Antwort „Reicht mein Abschlag?“ |
| `contract.price_missing` | *(v3.13.0, additiv, nur wenn wahr)* der laufende Vertrag hat keinen Arbeitspreis (oder erst ab einem Tag nach dem Beginn des Saldos): `balance` und die erwarteten Salden sind nur Grundpreis und Abschläge. Die Übersicht sagt dann „Preis fehlt“ statt „zurück“. *(v3.14.0)* Fehlt der Preis nur an einem Teil der Tage eines Monats, zählt der Monat mit, das Feld fehlt dann (wie an `contract-status`) |
| `contract.price_missing_days` | *(v3.14.0, additiv, nur wenn größer 0)* Tage ohne Arbeitspreis in Teilmonaten des Saldos (Vertragsstatus `price_missing_days`; rechnet eine Abrechnung mehrere Verträge ab, die aller Teile wie `projected_end_balance_total`): `balance` und die erwarteten Salden zählen sie ohne Verbrauchskosten, sind also zu günstig. `verdict` bleibt wie bei `price_missing` |
| `contract.projection_missing` | *(v3.13.0, additiv, nur wenn gesetzt)* `too_few_readings` wie am Vertragsstatus: noch kein verwertbarer gemessener Verbrauch; **`balance`**, `projected_end_balance`, `verdict` und `suggested_advance` sind dann `null`. `balance` wäre Grundpreis minus Abschläge gegen einen Verbrauch von null seit dem letzten Stand; die Saldo-Karte zeigt ihn ebenso nicht, die Integration meldet „unbekannt“. Am Vertragsstatus bleibt `current_balance` |
| `tank` | Heizöl/Pellets: `stock`, `capacity`, `unit`, `percent`, `estimated_from`; sonst `null` |
| `group_contract` | *(v3.9.0, additiv)* rechnet der Zähler über den laufenden Vertrag seiner Gruppe: `group_id`, `name` (der Gruppe) und `contract` in derselben Form wie oben; sonst `null`. `contract` bleibt an einem Mitglied ohne eigenen Vertrag `null`. Saldo und Abschläge gehören der Gruppe: Wer über Zähler summiert, zählt sie je `group_id` einmal |
| `group_forecast_12m` | *(v3.13.0, additiv, letzter Schlüssel des Eintrags)* bei `group_contract` die Prognose der Gruppe in derselben Form wie `forecast_12m` und mit `group_id`: Menge der Zählwerke zusammen, Kosten mit Grundpreis; sonst `null`. `forecast_12m` des Zählwerks bleibt ohne Grundpreis und Abschlag. Wer über Zähler summiert, zählt `group_forecast_12m` je `group_id` einmal statt der `forecast_12m` der Zählwerke |
| `contract.payouts_received`, `.payouts_open`, `.payouts_open_at_settle` | *(v3.13.0, additiv)* nur bei der Einspeisung, sonst `null`: im Abrechnungsjahr erhaltene Auszahlungen, offen bis heute (`balance` − erhalten) und offen zur Abrechnung (`projected_end_balance` − erhalten) — [Auszahlungen der Einspeisung](#auszahlungen-der-einspeisung-v3130). `balance` und `projected_end_balance` bleiben der Anspruch ohne Auszahlungen. *(v3.15.0, #128, geändert)* Mit Abschlagsplan am Einspeisevertrag sind `balance` und `projected_end_balance` der offene Betrag (Vergütung minus Abschläge), nicht mehr der ganze Anspruch; ohne Plan wie bisher. Dazu `contract.payouts_paid_to_date` (additiv, nur mit Plan): „Bereits ausgezahlt“ wie die Saldo-Karte, die bis heute gezahlten Abschläge (zum 15. für den Vormonat) plus `payouts_received` (das nur Auszahlungen außerhalb des Plans zählt). *(v3.15.1, #136)* `contract.feed_in_outlook_missing` (additiv, nur wenn wahr): noch zu wenig gemessen für eine Erwartung; `projected_end_balance`, `projected_end_balance_total`, `verdict` und `payouts_open_at_settle` sind `null`, die Integration meldet „unbekannt“, `balance` bleibt |
| `price` | *(v3.15.0, additiv, F1048)* Preise des Tags für das Energie-Dashboard von Home Assistant und der nächste Wechsel, siehe [Preise für das Energie-Dashboard](#preise-für-das-energie-dashboard-v3150); `null` bei Arten ohne Verträge (PV-Erzeugung, Heizwärme) und bei Heizöl/Pellets |
| `group_contract.price` | *(v3.15.0, additiv)* am Gruppenvertrag derselbe Block für das Gerät der Gruppe: nur `base_price_day` (einmal je Gruppe), die Arbeitspreise stehen an den Zählwerken |

#### Preise für das Energie-Dashboard *(v3.15.0)*

Home Assistant rechnet Kosten selbst: Menge aus dem eigenen Energiesensor mal dem Preis, der im Moment der Änderung gilt.
`price` liefert diesen Preis je Zähler bzw. Zählwerk aus den Verträgen, in derselben Rechnung wie die Monatszeilen, und den
nächsten Wechsel. Die Integration für Home Assistant macht daraus Sensoren und schaltet genau um Mitternacht um.

```json
"price": {
  "working_price": 0.305, "working_price_m3": null, "gas_factor": null, "base_price_day": 0.4,
  "drinking_water_price": null, "wastewater_price": null,
  "contract_id": "c_1a2b3c4d", "assumed": false,
  "next": { "date": "2027-01-01", "at": "2027-01-01T00:00:00+01:00",
            "working_price": 0.32, "working_price_m3": null, "gas_factor": null, "base_price_day": 0.4,
            "drinking_water_price": null, "wastewater_price": null } }
```

<!-- doc-claim: dashboard-price -->
| Feld | Bedeutung |
|---|---|
| `working_price` | Arbeitspreis in der Haupteinheit der Währung (`currency`) je `consumption_unit`, brutto wie eingetragen: 30,5 ct/kWh sind `0.305`. Bei der Einspeisung die Vergütung. Am Zählwerk eines Gruppenvertrags der Preis dieses Zählwerks. Wasser: Trinkwasser plus Schmutzwasser, wenn das Schmutzwasser nach der Menge dieses Zählers rechnet (Basis `trinkwasser` oder `trinkwasser_minus_abzug`); beim getrennten Schmutzwasserzähler nur Trinkwasser. *(v3.15.0)* Ein **Abzugszähler** (Garten, in `abzug_meter_ids` eines Vertrags mit Basis `trinkwasser_minus_abzug`) ohne eigenen Vertrag: nur der Trinkwasserpreis aus dem Vertrag des Hauptzählers am Tag, `base_price_day` und `wastewater_price` bleiben `null`, `contract_id` ist der Vertrag des Hauptzählers |
| `working_price_m3`, `gas_factor` | nur Gas: Arbeitspreis je m³ (`working_price` × Faktor des Tags) und der Faktor z × Hs in kWh/m³; sonst `null` |
| `base_price_day` | feste Kosten je Tag: Grundpreis je Monat (Fernwärme mit Leistungs- und Messpreis, abzüglich § 14a Modul 1; Wasser mit Schmutzwasser und Niederschlagswasser) geteilt durch die Tage des Monats, wie die App tagesgenau rechnet. Am Zählwerk eines Gruppenvertrags `null`, die Gruppe trägt ihn einmal (`group_contract.price`) |
| `drinking_water_price`, `wastewater_price` | nur Wasser: die beiden Teile je m³; am Abzugszähler nur `drinking_water_price` *(v3.15.0)* |
| `contract_id`, `assumed` | Vertrag des Tags; `assumed: true`, wenn er nach seinem Ende ohne Kündigung weiterläuft |
| `next` | der erste Tag nach heute (bis 400 Tage), an dem sich ein Wert ändert: neuer Preis, Vertrag, Faktor oder ein Monat mit anderer Länge (`base_price_day`); `at` ist Mitternacht zu Beginn dieses Tags in der Zeitzone der Installation, mit Offset. Dieselben Schlüssel wie oben; `null` ohne Wechsel |

Ohne Vertrag am Tag sind die Werte `null`. Nicht enthalten: der Preis je Ablesung als Rückfall, das zeitvariable Netzentgelt
innerhalb des Tags (§ 14a Modul 3) und Gutschriften der Direktvermarktung. Die KI liest dieselben Werte in `get_overview`
(`dashboard_price`).
<!-- /doc-claim -->

**Zugang.** Ohne Anmeldung offen. Mit Anmeldung ein API-Schlüssel mit Bereich
`read` als `Authorization: Bearer etk_…` (der Ingest-Token `et_…` gilt hier
nicht). Antwortkopf *(v3.14.0)* `Cache-Control: private, no-cache` mit `ETag`
aus dem Stand der Daten und des Codes, der Sprache und der Auswahl: Der Browser
fragt vor jeder Anzeige nach und bekommt ohne Änderung `304 Not Modified`, nach
jeder Änderung (Beispielhaushalt, Sicherung, Neu anfangen, eine Ablesung) die
neue Antwort. Ohne nutzbaren Stand (eben geändert, `ET_CACHE=off`) kein `ETag`.
Bis v3.13 `private, max-age=300`: Danach zeigte die Übersicht bis zu fünf
Minuten den Stand von vorher. `agenda.next.title` steht in der
Standardsprache der Installation, sofern die Anfrage kein `X-ET-Language`
schickt. Vorlage für Home Assistant:
[Home Assistant, Schritt 5](../anleitungen/home-assistant.md#schritt-5--werte-zurück-nach-home-assistant).

### `GET /api/todo` *(v3.9.0)*

Die Liste „Zu tun“ für einen Sensor in Home Assistant und Skripte
([#36](https://github.com/Bingerminger/energietracker/issues/36)). Quelle sind
die Ereignisse der [Agenda](#get-apiagendadays90-v310) mit `due_now`, ohne
Erledigtes. Jedes fällige Ereignis zählt, gleich welcher Art: Eine neue Art
zählt mit, ohne dass Sensoren angepasst werden müssen. Drei fällige
Ablesungen sind drei Punkte (die Übersicht fasst sie in einer Zeile zusammen).
Stabilitätsklasse A mit eigener Versionsnummer `todo_version` (heute `1`).

```json
{ "success": true, "data": {
  "todo_version": 1,
  "instance_id": "et_3f9a1c0b7d2e4a61",
  "generated_at": "2026-11-03T08:00:04+01:00",
  "count": 2,
  "overdue": 1,
  "next": { "uid": "reminder-r_1a2b", "kind": "reminder", "title": "Rauchmelder prüfen",
            "date": "2026-11-01", "severity": "overdue", "href": "#/todo/dates" },
  "items": [
    { "uid": "reminder-r_1a2b", "kind": "reminder", "title": "Rauchmelder prüfen",
      "date": "2026-11-01", "severity": "overdue", "href": "#/todo/dates" },
    { "uid": "reading-strom-m_strom_main", "kind": "reading_due", "title": "Strom: Zählerstand ablesen (Hauptzähler)",
      "date": "2026-11-03", "severity": "due", "href": "#/zaehlerstaende?meter=m_strom_main" }
  ],
  "soon": 1,
  "next_upcoming": { "uid": "reminder-r_3c4d", "kind": "reminder", "title": "Heizung Wartung",
                     "date": "2026-11-05", "severity": "upcoming", "href": "#/todo/dates" }
}}
```

| Feld | Bedeutung |
|---|---|
| `count` | Zahl der fälligen Punkte (der Zustand des Sensors) |
| `overdue` | davon überfällig oder dringend (wie `agenda.overdue` in `/api/summary`) |
| `next` | der erste Punkt der Reihenfolge, sonst `null` |
| `items[]` | die Punkte, höchstens 50: überfällig, dann dringend, dann fällig; darin nach Datum, dann nach Art und `uid`. Je Punkt `uid`, `kind` (Art wie in der Agenda), `title` (in der Sprache der Anfrage, ohne `X-ET-Language` die der Installation), `date`, `severity`, `href` (Sprung in die App) |
| `soon` | *(v3.10.0)* Zahl der Ereignisse, die noch nicht fällig sind und in den nächsten Tagen fällig werden: Datum ab heute bis heute plus `reminder_warn_days_before` (Standard 14), ohne Erledigtes. Zählt nicht in `count` |
| `next_upcoming` | *(v3.10.0)* das nächste Ereignis, das noch nicht fällig ist (Datum ab heute, auch nach dem Vorlauf, im Kalender bis ein Jahr voraus), sonst `null`; Felder wie in `items[]`. Bei gleichem Datum nach Art, dann `uid` |
| `instance_id` | Kennung dieser Installation, wie in `/api/summary` |
| `items[].occurrence` | *(v3.15.0, additiv)* das Vorkommen, für das ein Haken gilt (`uid@anker`, wie in der Agenda); geht mit `POST /api/todo/done` zurück |
| `items[].can_mark_done` | *(v3.15.0)* lässt sich der Punkt abhaken, wie in der App |
| `items[].done_means` | *(v3.15.0)* was der Haken heißt, sonst `null` (siehe [Abhaken](#post-apitododone-v3150)) |
| `items[].done_hint` | *(v3.15.0)* derselbe Satz in Worten, in der Sprache der Anfrage; bei Punkten ohne Haken „Erledigt sich in der App, sobald die Daten passen.“ |

**Zugang** wie `/api/summary`: ohne Anmeldung offen, mit Anmeldung ein
API-Schlüssel mit Bereich `read` (oder `read_todo`). Vorlage:
[Home Assistant → Sensor „Zu tun“](../anleitungen/home-assistant.md#sensor-zu-tun-v390).

### `POST /api/todo/done` *(v3.15.0)*

<!-- doc-claim: todo-done -->
Einen Punkt aus „Zu tun“ abhaken, für die Aufgabenliste der Integration in Home Assistant
([#83](https://github.com/Bingerminger/energietracker/issues/83)). Stabilitätsklasse A. Körper `{uid, occurrence}`,
beide aus `GET /api/todo`; ohne `occurrence` `400` `errors.todo.occurrenceMissing`, damit ein wiederholter Aufruf nie ein
späteres Vorkommen abhakt. Es wirkt **wie das Abhaken in der App**: Eintrag
im Verlauf, Rückgängig in der App unter Zu tun → Verlauf. Erledigt ist der Punkt **heute**, ohne Notiz und ohne Beleg;
den Kündigungsstichtag hakt die Schnittstelle nur als erledigt ab, nie als „gekündigt“.

Abhakbar sind die Arten, die man in der App von Hand abhakt. `done_means` sagt, was der Haken heißt:

| `done_means` | Arten | der Haken heißt |
|---|---|---|
| `done` | Termin, Kündigungsstichtag, Vertragsende, Preiserhöhung, Tank bestellen, Einwendungsfrist, CO₂-Erstattung, Rechte als Kunde, *(v3.15.0)* Klimanormal der Beispiele (der Standort stimmt) | erledigt |
| `bill_without_entry` | `bill_expected` | die Rechnung kam, sie wird nicht erfasst |
| `not_read` | `price_change_reading` | am Preiswechsel wird nicht abgelesen |
| `standing_ok` | `reading_stale` | der Stand steht zu Recht, für diese Lücke |
| `readings_stay` | `reading_catchup` | die Stände bleiben |
| `not_now` | `level_shift` | nicht jetzt |
| `price_unchanged` | `new_year_price` | der Preis bleibt im neuen Jahr gleich |

Antwort `201` `{todo_version: 1, uid, occurrence, activity_id, duplicate: false}`; schon erledigt `200` mit
`duplicate: true` (ein Termin rückt beim Abhaken auf seinen nächsten Tag; ein zweiter Aufruf mit dem alten Vorkommen
bekommt dann `409`). Fehler wie beim Abhaken in der App: `404` `errors.activity.eventNotFound`, `409`
`errors.activity.occurrenceChanged` (inzwischen ein anderes Vorkommen, etwa ein neues Datum), `422`
`errors.activity.notManual` (erledigt sich aus den Daten), `400` bei einer Liste statt eines Texts.

**Zugang:** ohne Anmeldung offen. Mit Anmeldung ein Schlüssel mit Bereich `read_todo` („Lesen und abhaken“) oder einer mit
Schreibrecht, oder eine Sitzung. Ein `read`-Schlüssel bekommt `403` `errors.auth.readOnlyKey`; der Bereich `read_todo`
öffnet keine andere schreibende Route (auch nicht `POST /api/agenda/done` und Rückgängig). Im Verlauf steht der Name des
Schlüssels; ohne Anmeldung „Home Assistant“, wenn die Anfrage die Kennung von Home Assistant trägt (`User-Agent`
`HomeAssistant/…`), sonst niemand.
<!-- /doc-claim -->

### `GET /api/calendar` *(v3.15.0)*

<!-- doc-claim: calendar-json -->
Der Kalender für Home Assistant als JSON ([#83](https://github.com/Bingerminger/energietracker/issues/83)),
Stabilitätsklasse A mit `calendar_version` (heute `1`); jeder Schlüssel ist immer da. Zeitraum wie beim Abo: heute bis
`?days=` Tage voraus (Vorgabe 365, 0 bis 730), dazu Überfälliges. Texte in der Sprache der Anfrage.

- **`events`** — die Einträge des [Kalender-Abos](#get-apicalendarics-v310) mit **eigenem Datum**, aus derselben Quelle
  und mit derselben UID: Termine, Fristen und Stichtage, die noch nicht fällige Ablesung. Hinweise, die immer auf
  „heute“ stehen (Stand steht, Nachholverbrauch, Tank bestellen, Verträge widersprechen sich, Heizgrenze, Ablesung prüfen,
  doppelter Stand, Hinweis auf die Zäsur, Klimanormal der Beispiele, beschädigter Beleg, die fällige Ablesung und Rechte ohne Frist), stehen nur in „Zu tun“. Je Eintrag
  `uid`, `kind`, `date`, `end` (Folgetag, ganztägig), `title`, `done` (erledigt bleibt stehen), `description`
  (Zuständigkeit, Satz am Termin, sonst `null`), `href`.
- **`payments`** — die **Abschläge** (`kind: advance_payment`), nur hier, nicht im Abo, nicht in der Agenda und nicht bei
  der KI. Je Vertrag (auch Gruppenvertrag, ohne Angebote) der Arten mit Abschlägen (Gas, Strom, Wasser, Fernwärme; nicht
  die Einspeisung), solange der Vertrag an diesem Tag gilt (auch weiterlaufend). Der Tag kommt aus dem Plan (Rhythmus,
  genannte Termine) oder bei „ganze Rate am Fälligkeitstag“ aus der Einstellung. Beim Standard „tagesanteilig“ hat ein
  monatlicher Plan keinen Tag: Dann gilt der Fälligkeitstag `advance_due_day` (Vorgabe der 1.) und die Rate trägt
  `assumed: true`, ebenso Raten, die die App nach einem kurzen Plan im Takt annimmt. Je Rate `uid`
  (`advance_payment-<vertrag>-<tag>@<instanz>`), `kind`, `date`, `end`, `title` („Gas: Abschlag 100,00 € (…)“), `done`
  (immer `false`), `description` (warum angenommen, sonst `null`), `amount`, `assumed`, `utility`, `contract_id`.
- `name`, `payments_name` — die Namen der beiden Kalender, `days`, `instance_id`, `generated_at`.

**Zugang** wie `/api/todo`: ohne Anmeldung offen, mit Anmeldung ein Schlüssel `read` oder `read_todo`. Der
Kalender-Schlüssel (`calendar`) gilt hier nicht. Ein Energietracker vor 3.15.0 antwortet `404`; die Integration zeigt dann
eine Reparatur „zu alt für Kalender und Aufgabenlisten“.
<!-- /doc-claim -->

### Benachrichtigungen an Home Assistant *(v3.9.0)*

`GET /api/homeassistant/notify` liefert den Stand, `PATCH` speichert (nur
Verwalter), `POST /api/homeassistant/notify/test` schickt eine Testnachricht
(nur Verwalter). Klasse C. Webhook-ID und Token kommen nie zurück, nur
`has_webhook` und `has_token`; sie stehen in `data/ha_notify_secret.json`
(Rechte 0600), nicht in den Einstellungen und nicht in der Sicherung.

```json
{ "success": true, "data": {
  "enabled": true, "target": "webhook", "url": "http://192.168.178.10:8123",
  "service": "persistent_notification.create",
  "events": ["reminder", "deadline", "warning", "document"], "hour": 8,
  "has_webhook": true, "has_token": false, "supervisor_available": false,
  "complete": true, "ready": true,
  "targets": ["supervisor", "webhook", "token"], "all_events": ["reminder", "deadline", "warning", "document"],
  "last": { "at": "2026-11-03T08:00:05+01:00", "ok": true, "status": 200, "error": null, "category": "deadline" },
  "daily_on": "2026-11-03", "sent_count": 12
}}
```

| `PATCH`-Feld | Bedeutung |
|---|---|
| `enabled` | Schalter; einschalten geht nur mit vollständigem Ziel (sonst `400` `errors.haNotify.incomplete`) |
| `target` | `supervisor` (App in Home Assistant, `SUPERVISOR_TOKEN`), `webhook` oder `token` |
| `url` | Adresse von Home Assistant ohne Pfad; im Heimnetz `http://` oder `https://`, außerhalb nur `https://` |
| `webhook_id` | 8 bis 200 Zeichen aus Buchstaben, Ziffern, `-`, `_`; eine ganze Adresse `…/api/webhook/<id>` wird gekürzt; leer = behalten |
| `token` | langlebiger Token aus Home Assistant (ein mitkopiertes `Bearer ` fällt weg); leer = behalten |
| `clear_webhook`, `clear_token` | `true` löscht das Geheimnis |
| `service` | `persistent_notification.create` oder `notify.<name>` (nicht `notify.send_message`) |
| `events` | Teilmenge von `reminder`, `deadline`, `warning`, `document` |
| `hour` | Stunde (0 bis 23), ab der die tägliche Prüfung läuft |

Die Testnachricht antwortet `200` mit `{ok, status, error, target}`; `error`
ist `incomplete`, `url`, `dns`, `address` (link-local, gesperrt), `insecure`
(öffentliche Adresse ohne `https://`), `timeout`, `network`, `http` (dann
`status` von Home Assistant), *(v3.13.0)* `redirect` oder `noTransport`;
*(v3.10.0)* scheitert die
Verbindung am Zertifikat, statt `network` die Art: `tlsIssuer` (Aussteller
unbekannt), `tlsName` (Zertifikat passt nicht zur Adresse), `tlsExpired`,
`tlsFile` (Stammzertifikate nicht lesbar) oder `tlsOther`. Bei `redirect` leitet
Home Assistant auf eine andere Adresse um (`status` etwa `307`); `location` nennt
Schema, Host und Port des Ziels, ohne Pfad, und steht dann auch in `last`. Der
Umleitung folgt der Energietracker nicht. Wann was gesendet wird:
[Home Assistant, Schritt 6](../anleitungen/home-assistant.md#schritt-6--benachrichtigungen-an-home-assistant-v390).

### Erledigt mit Verlauf *(v3.4.0)*

Hinweise lassen sich als erledigt kennzeichnen — von Hand oder von selbst aus
den Daten —, und ein Verlauf hält fest, was wann von wem erledigt wurde
([Anleitung](../anleitungen/hinweise-erledigen.md), Topf
[`activity`](datenmodell.md#verlauf-erledigter-hinweise-activityjson-v340)).
`/api/activity` und `POST /api/agenda/done` sind Stabilitätsklasse C; die
neuen Felder in Agenda und `contract-status` gehören zu deren Klasse B.

**Folgevertrag (`contract-status`, additiv).** Je Vertrag `successor`: `null`
oder `{contract_id, provider, start, gap_days}` — der nächste echte Vertrag
desselben Zählers bzw. derselben Gruppe (kein Schattenvertrag), der später
beginnt und nicht vor diesem endet. `provider` ist ersatzweise der Tarifname.
`gap_days` = Tage ohne Vertrag zwischen Ende + 1 und Beginn, `0` = lückenlos
(auch bei Überlappung); ein weiterlaufender oder unbefristeter Vertrag läuft bis
zum Folgevertrag, dort ist sie immer `0`. Bei `gap_days: 0` sind
`should_remind` `false`, `remind_stage` `0` und `cancel_missed` `false` —
Empfehlung R6, Hinweise der Auswertung und „Kündigen bis“ entfallen. Mit Lücke
bleibt die Erinnerung; der Text von R6 nennt die Lücke. *(v3.11.0, additiv)*
`gap_covered: true`, wenn sich der Vertrag ohne Kündigung verlängert
(`auto_renews` nicht `false`): Dann füllt die Verlängerung die Lücke, und R6,
Zeitstrahl und Übersicht nennen statt „… Tage ohne Vertrag“ den Folgevertrag.
*(v3.11.0 Nachprüfung, additiv)* `renewal_term` `{until, cancel_by}` oder `null`:
Fernwärme in Deutschland, befristet, verlängert sich, ohne eingetragene Frist —
die Verlängerung um fünf Jahre nach § 32 AVBFernwärmeV, die ohne Kündigung folgt;
`cancel_by` ist dann das Ende minus neun Monate (*v3.13.0* beim Ende am Monatsletzten
der Monatsletzte, Rechtsgrundlagen Nr. 52), und ist er vorbei, `switch_date`
der Tag nach `renewal_term.until`. `notice_basis` neu `basic_supply`: verlängerte
Grundversorgung (Strom, Gas), jederzeit mit zwei Wochen Frist, `switch_date` =
heute + 15 Tage, `cancel_by` `null`. Verlängert mit Folgevertrag: `notice_basis`
`renewed`, `switch_date` = dessen Beginn (kein Ende einer Verlängerung). *Geänderter Wert:*
`remind_basis` ist `cancel_by` nur noch bei einem datierten Stichtag; ein
befristeter, jederzeit kündbarer Vertrag (`notice_mode` `month_end`/`any_day`)
erinnert ans Ende (`end`) statt täglich an „Kündigung bis heute“.

**Agenda (additiv).**

| Feld | Bedeutung |
|---|---|
| `title_key` | Katalogschlüssel des Titels (mit `params` in jeder Sprache darstellbar) |
| `occurrence` | `uid@anker`: Vertrag sein Ende bzw. `renewed`/`open`, Tank die letzte Lieferung (`none` ohne), Termin `next_due`, Ablesung die letzte Ablesung, Fristen der Miete ihr Datum. Ein Haken gilt für dieses Vorkommen; ändert sich der Anker, ist der Hinweis wieder offen |
| `can_mark_done` | von Hand abhakbar: `reminder`, `cancel_by`, `term_end`, `price_increase`, `tank_reorder`, `objection_deadline`, `co2_claim_deadline`, seit v3.5.0 `bill_expected` — und noch nicht erledigt |
| `done` | `null` oder `{auto, on, by, activity_id, note, reason, successor_id}` (Felder ohne Wert fehlen). `auto: true` mit `reason {key: "activity.reason.successor", params: {provider, date}}` = lückenloser Folgevertrag |

Weiterlaufende und unbefristete Verträge sowie befristete, jederzeit kündbare
haben kein `cancel_by`-Ereignis mehr (`switchTiming` liefert dort weiter „heute“
für die Wechselplanung). R6 bzw. `r_price_increase` und R5 tragen additiv
`evidence.contract_id`, `evidence.deadline` (Stichtag, Vertragsende bzw. Tag
der Erhöhung) bzw. `evidence.anchor` (letzte Lieferung). Von Hand abgehakt
erscheinen sie für dieses Vorkommen nicht mehr. *(v3.10.0, additiv)* R4
(statistische Anomalie) an einem Elternzähler prüft seinen eigenen Verbrauch und
trägt `evidence.without_submeters` (Namen der abgezogenen Subzähler).

**`POST /api/agenda/done`** `{uid, occurrence?, done_on?, note?, attachment_id?, cancelled?}`

- `uid` aus der Agenda (Fenster 730 Tage); `occurrence` optional als Prüfung —
  weicht es ab, `409` `errors.activity.occurrenceChanged`.
- `done_on` Kalendertag, nicht in der Zukunft (Standard heute); `note` bis 500
  Zeichen; `attachment_id` ein vorhandener Beleg (hochladen mit `kind=other`,
  Verweisart `activity`).
- `cancelled: true` beim `cancel_by`: setzt `auto_renews: false` am Vertrag
  (Rückgängig stellt es zurück).
- Ein Termin läuft über `ReminderService::markDone` — wie
  `POST /api/reminders/{id}/done` (nächste Fälligkeit, `last_done`).
- Antwort `201` `{activity_id, entry, event}`; schon erledigt `200` mit
  `duplicate: true` und dem bestehenden Eintrag. `404`
  `errors.activity.eventNotFound`, `422` `errors.activity.notManual`
  (`reading_due`, `tenancy_statement_due`, `price_guarantee_end`).

**Automatische Einträge** (`action: "auto_done"`, `reason`): lückenloser
Folgevertrag angelegt oder geändert (Vorgänger läuft noch oder weiter;
`subject.kind: "contract"`, `ref.successor_id`; Löschen oder Ändern des
Folgevertrags streicht ihn durch), Ablesung erfasst — **nur, wenn
`reading_due` fällig war** und die Ablesung neuer ist als die letzte, sonst
füllte der tägliche Home-Assistant-Ingest den Verlauf —, Lieferung bei
niedrigem Bestand, Nebenkostenabrechnung für den offenen Zeitraum. `by` ist die
handelnde Person bzw. der Schlüssel, beim Ingest `{type: "integration", name:
"home_assistant"}`, bei evcc `name: "evcc"`, ohne Anmeldung `{type: "auto",
reason}`. Seit v3.5.0 dazu: neuer Zeitraum bei Zählern mit Verbrauch je
Zeitraum (wie die Ablesung, nur wenn fällig; `reason` `activity.reason.period`
mit `from`, `to`), erfasste Versorgerrechnung für eine erwartete Abrechnung
(`activity.reason.bill`, `ref.bill_id`).

**Geändert *(v3.5.0)*** (`action: "updated"`): Eine geänderte
Nebenkostenabrechnung (`PATCH /api/tenancies/{id}/statements/{sid}`) steht
als `subject.kind: "tenancy_statement"`, `title_key`
`activity.changed.statement` im Verlauf — nur zum Nachweis, sie erledigt
nichts und lässt sich nicht zurücknehmen. Schließt erst die Änderung den
offenen Zeitraum, ist der Eintrag stattdessen das `auto_done` für
`tenancy_statement_due` (nie zwei); öffnet die Änderung ihn wieder, wird diese
Erledigung durchgestrichen. Unveränderte Abrechnungen erzeugen keinen Eintrag.

**Zuständig *(v3.5.0)*.** Beim Erledigen eines Termins steht additiv
`assignee` im Eintrag: `{name, id?}` als Momentaufnahme oder
`{former: true}` nach „ehemalige Person“.

**`GET /api/activity`** — Liste der Einträge (Felder im
[Datenmodell](datenmodell.md#verlauf-erledigter-hinweise-activityjson-v340)),
neueste zuerst nach `done_on`, dann `recorded_at`. Filter `from`, `to`
(`400` `errors.activity.dateInvalid` bei einem ungültigen Tag), `by`, `kind`,
`ref`, `limit`. Lese-Schlüssel dürfen lesen.

**`POST /api/activity/{id}/undo`** — setzt `undone {at, by}` und stellt zurück,
was `revert` nennt (Termin: `next_due`, `active`, `last_done`; Kündigung:
`auto_renews`; Ausblenden: Empfehlung wieder einblenden), solange der Zustand
noch der nach dem Erledigen ist. Antwort: der Eintrag mit `reverted`
(`true`/`false`). Ein zweites Rückgängig ändert nichts. `404`
`errors.activity.notFound`. *(v3.13.0)* Eine Übernahme der KI (`by.via: "mcp"`) trägt
`revert: {type: "records", changes, also?, proposal_id?}` — je berührtem Datensatz der
Stand vor und nach der Übernahme. Rückgängig stellt jeden auf den Stand davor (Angelegtes
gelöscht, Geändertes wie vorher, am Dokument Status, Übernommenes und Zuordnung) und
streicht die Einträge in `also` mit durch; nur, solange jeder Datensatz noch der Stand
nach der Übernahme ist, sonst `409` `errors.activity.undoChanged` mit `detail.changed`
und nichts ändert sich. `detail.changed` nennt die geänderten Datensätze als `Datei#Kennung`
(etwa `strom/readings.json#…`, höchstens 20) *(v3.14.0; bis v3.13 fehlte es im Körper,
stattdessen kam eine Kopfzeile `changed: Array`)*. Übernahmen vor v3.13.0 (ohne `revert`) bleiben `409`
`errors.activity.undoNotPossible`. Die Rücknahme steht im Zugriffsprotokoll der KI
(`result: "undone"`); ein weiteres `apply_proposal` desselben Vorschlags meldet
`errors.mcp.proposal.undone`. Mitglieder dürfen zurücknehmen wie bei anderen Einträgen.

*(v3.14.0)* Denselben Rückweg trägt „Stehende Stände entfernen“ (`subject.kind: "reading_catchup"`, `updated`):
Rückgängig legt die Stände wieder an, aber nicht, wenn an einem ihrer Tage inzwischen ein anderer Stand desselben
Zählers steht (`409` `errors.reading.standingTaken`). Mehr unter
[Stehende Stände entfernen](#stehende-stände-entfernen-v3140).

**`PATCH /api/activity/{id}`** `{note}` — Notiz ändern; ohne `note` oder mit einer Liste
statt Text `400` `errors.activity.noteInvalid` (*v3.14.0* „Die Notiz muss ein Text sein.“). Über 500 Zeichen (gezählt ohne Steuerzeichen
und Leerraum am Rand, auch beim Erledigen mit Notiz) *(v3.14.0)* `400` `errors.common.tooLong`
mit `detail {field: "note", max: 500, length}` wie jedes Textfeld; bis v3.13
`errors.activity.noteInvalid` ohne `detail`. <!-- doc-claim: activity-note-text -->*(v3.15.0)* **Nur Text oder `null`:**
Eine Zahl oder ein Wahrheitswert ist `400` `errors.activity.noteInvalid`, hier wie beim Erledigen mit Notiz
(`POST /api/agenda/done`, `POST /api/reminders/{id}/done`). Bis v3.14 wurde aus 5 die Notiz „5“ und aus `true` „1“;
beim Erledigen eines Termins fiel eine Liste still weg. Eine Sicherung mit einer solchen Notiz spielt der Import nicht
ein (Problem `note` in `detail.problems`). <!-- /doc-claim -->

**`DELETE /api/activity?before=JJJJ-MM-TT`** — entfernt Einträge, die vor dem
Tag erledigt wurden, ohne `before` alle; Antwort `{deleted}`. Nur Verwalter.
Belege der entfernten Einträge werden frei.

**Rechte.** Abhaken, Rückgängig und Notiz dürfen Verwalter und Mitglieder;
leeren und `activity_keep_months` ändern nur Verwalter (`403`
`errors.auth.adminOnly`); ein Lese-Schlüssel schreibt nichts (`403`
`errors.auth.readOnlyKey`). Ohne Anmeldung ist alles erlaubt, `by` ist dann
`null`. **Ausblenden** (`POST /api/recommendations/{id}/dismiss`) legt einen
Eintrag `dismissed` an (`subject.kind: "recommendation"`); `DELETE …/dismiss`
streicht ihn durch. **Aufbewahrung:** `activity_keep_months` (Standard 60,
`0` = unbegrenzt), aufgeräumt beim Schreiben.

### Verlauf als CSV *(v3.5.0)*

`GET /api/activity.csv` — derselbe Verlauf als Datei zum Nachweis (etwa für
Vermieter oder Hausverwaltung). Filter wie `GET /api/activity` (`from`, `to`,
`by`, `kind`, `ref`, `limit`; ohne `limit` bis 5000 Einträge), neueste zuerst;
durchgestrichene (zurückgenommene) Einträge fehlen. Format wie die übrigen
CSV-Exporte ([CSV-Formate](#csv-formate-v310)): UTF-8 mit BOM, CRLF, Schutz
gegen Formeln (Apostroph vor `=`, `+`, `-`, `@`).

| `format` | Kopfzeile | Aktion | Sprache von Titel, Wer, Grund |
|---|---|---|---|
| `1` (Standard) | `Datum;Aktion;Titel;Wer;Grund;Notiz` | Code: `done`, `auto_done`, `dismissed`, `updated` | der Anfrage (ohne `X-ET-Language` die Standardsprache) |
| `local` (`&lang=`) | `csvLocal.activity.*` der Sprache, Trenner `;` bei Dezimalkomma, sonst `,` | `activity.actionName.*` | `lang`, sonst die Standardsprache |

Dateiname `energietracker-verlauf-JJJJ-MM-TT.csv` (Format 1) bzw. nach
`csvLocal.file.activity`. Die Oberfläche lädt „Als CSV“ mit `format=local` und
der Sprache des Geräts. Unbekanntes Format `400`
`errors.export.formatInvalid`, ungültiger Tag `400`
`errors.activity.dateInvalid`. Klasse C.

### Zuständig an Terminen *(v3.5.0)*

Ein Termin (`reminders.json`) hat optional eine zuständige Person (F1028).
Kein Schemaschritt; fehlende Felder = niemand. Seit v3.7.0 auch Zähler und
Verträge ([unten](#zuständig-an-zählern-und-verträgen-v370)). Benachrichtigt
wird niemand.

| Feld | Bedeutung |
|---|---|
| `assignee` | Anzeigename, getrimmt, bis 60 Zeichen, ohne Steuerzeichen; leer bzw. fehlend = niemand |
| `assignee_id` | Personen-ID ([Personen](#personen-im-haushalt-v320), [Verzeichnis](#personenverzeichnis-v360)), nur wenn aus der Personenliste gewählt; dann gilt der heutige Name der Person — bei einem erledigten einmaligen Termin der Name beim Erledigen |
| `assignee_former` | `true`, nachdem die Person gelöscht und ihr Name ersetzt wurde („ehemalige Person“) |
| `assignee_deleted` | *(v3.6.0)* `true`: Die Person ist gelöscht (Vermerk am Termin oder laut Verzeichnis); Name und ID bleiben, die Oberfläche zeigt „Name (gelöscht)“, der Kalender ebenso |

`GET /api/reminders` liefert alle vier immer (`null`, `null`, `false`,
`false` ohne Zuständigkeit). `POST`/`PATCH /api/reminders…` nehmen `assignee` und
`assignee_id`: Eine bekannte `assignee_id` setzt den Namen der Person,
`assignee` ohne `assignee_id` ist ein freier Name, beides leer = niemand; ein
`PATCH` ohne die Felder ändert die Zuständigkeit nicht. Fehler `400`
`errors.reminder.assigneeInvalid` (Steuerzeichen, kein Text; *v3.14.0* „„Zuständig“ muss ein Text in
einer Zeile sein, ohne Steuerzeichen.“) bzw.
`errors.reminder.assigneeUnknown` (unbekannte oder seit v3.6.0 gelöschte
Person). Ein Name über 60 Zeichen *(v3.14.0)* `400` `errors.common.tooLong` mit
`detail {field: "assignee", max: 60, length}` wie jedes Textfeld; bis v3.13
`errors.reminder.assigneeInvalid` ohne `detail`. Erledigen (`…/done`) lässt die Zuständigkeit stehen; der
Verlaufseintrag nennt sie.

**Person gelöscht** (`DELETE /api/users/{id}`), *v3.6.0* — bis v3.5.0
verschwand nur die `assignee_id`, der Name blieb als freier Name: **Offene**
Termine (aktiv; per ID oder mit gleichem freiem Namen ohne ID) gehen an die
löschende Person. **Erledigte** behalten Name und ID mit
`assignee_deleted: true`, mit `?anonymize_activity=1` stattdessen
`assignee_former: true`. Löscht ein API-Schlüssel (keine Person), bleiben auch
offene Termine mit `assignee_deleted: true` stehen. Im Verlauf bekommen `by`,
`undone.by` und `assignee` der Person `deleted: true` (bzw. mit
`anonymize_activity` wie bisher `former: true`).

**Personenliste:** `GET /api/people` → `[{id, name}]` für jede angemeldete Rolle
(die volle Liste `GET /api/users` bleibt Verwaltern). Seit v3.6.0 aus dem
Personenverzeichnis, ohne gelöschte, und auch ohne Anmeldung. Der Verwalter
aus der Zeit vor v3.2 zählt erst, wenn er eingetragen ist.

### Zuständig an Zählern und Verträgen *(v3.7.0)*

Zähler und Verträge nehmen optional `assignee_id` an — eine Person aus dem
[Verzeichnis](#personenverzeichnis-v360), keine freien Namen. Additiv, kein
Schemaschritt; ein `PATCH` ohne das Feld ändert nichts.

| Weg | Was |
|---|---|
| `POST`/`PATCH /api/utility/{u}/meters…`, `…/contracts…` | `assignee_id`: Personen-ID; `null` oder leer = niemand. Unbekannt, gelöscht oder keine ID → `400` `errors.assignee.unknown`. Die bisherige Person darf unverändert stehen bleiben, auch wenn sie inzwischen gelöscht ist |
| `GET` (Liste, einzeln) und die Antworten von `POST`/`PATCH` | dazu `assignee` (Name aus dem Verzeichnis), `assignee_former`, `assignee_deleted` — immer alle vier; eine unbekannte ID zeigt niemanden |
| `POST`/`PATCH /api/reminders…` | `utility` und `meter_id`: der Zähler des Termins (muss es geben, sonst `400` `errors.reminder.meterUnknown`); `meter_id: null` löst ihn |
| `GET /api/reminders` | `assignee_inherited`: `{assignee, assignee_id, assignee_former, assignee_deleted, assignee_source: "meter"}` oder `null` — nur, wenn der Termin keine eigene Zuständigkeit hat |
| `GET /api/agenda` | je Ereignis die geerbte Zuständigkeit und `assignee_source` ([Agenda](#get-apiagendadays90-v310)) |
| `GET /api/calendar.ics` | geerbt mit Zusatz in `DESCRIPTION`, `?person=<id>` ([Kalender](#get-apicalendarics-v310)) |
| `GET /api/users/{id}/handover` | dazu `meters`, `contracts`, *(v3.11.0)* `tenancies`: wie viele mit übergehen |
| `POST`/`PATCH /api/tenancies…` *(v3.11.0)* | `assignee_id` am Mietverhältnis wie an Zähler und Vertrag; die Antworten (auch `GET /api/tenancies`) mit `assignee`, `assignee_former`, `assignee_deleted` ([Mietverhältnis](#mietverhältnis-v310)) |
| `DELETE /api/users/{id}` | Zähler und Verträge an die löschende Person (`records_handed_over`); ohne sie bleibt die ID stehen (`records_kept`, „Name (gelöscht)“), mit `?anonymize_activity=1` ersetzt `assignee_former: true` die ID |

Home Assistant: `POST /api/ingest` und `GET /api/summary` bleiben unverändert.

### Personenverzeichnis *(v3.6.0)*

Jede Person bekommt eine **fortlaufende Nummer** `no`, die nie wieder
vergeben wird; gelöschte Personen bleiben im Verzeichnis vermerkt
(`data/people.json`, Topf `people` in der Sicherung, ohne Passwörter —
[Datenmodell](datenmodell.md#personenverzeichnis-peoplejson-v360)). Die ID
bleibt die des Zugangs (`u_…`). Bestehende Zugänge bekommen ihre Nummer beim
ersten Lesen. Ein neuer Zugang mit dem Namen einer Person ohne Zugang (etwa
aus einer Sicherung) übernimmt deren ID und Nummer.

**Personen ohne Zugang** (aus einer Sicherung oder einem Beispielhaushalt) liefert
`GET /api/users` hinter den Zugängen mit `has_account: false` und
`source: "none"`. `GET …/handover` und `DELETE /api/users/{id}` gelten auch
für sie (nur das Verzeichnis, `auth.json` bleibt unberührt), ebenso
`PATCH /api/users/{id}` mit `{name?, role?}` — dieselben
Regeln wie bei einem Zugang (Name 1–40 Zeichen, `400` `errors.users.nameInvalid`;
eindeutig unter allen Personen und Zugängen, Groß/klein egal, sonst `409`
`errors.users.nameTaken` bzw. `errors.users.nameTakenPerson`, wenn eine Person
ohne Zugang den Namen trägt; Rolle `admin` oder `member`, sonst `400`
`errors.users.roleInvalid`), ein Passwort `400` `errors.users.noAccountPassword`
(dafür einen Zugang anlegen). Antwort wie ein Eintrag in `GET /api/users`
(`has_account: false`). Offene Termine zeigen danach den neuen Namen (sie lesen
ihn über `assignee_id`); erledigte Termine und der Verlauf behalten den Namen
vom Erledigen. Eine gelöschte Person lässt sich nicht mehr ändern (`404`).

**Namen sind über alle Personen eindeutig** (Zugänge und Personen ohne Zugang;
gelöschte zählen nicht). Benennt `PATCH /api/users/{id}` einen Zugang auf den
Namen einer Person ohne Zugang um, antwortet die App `409`
`errors.users.nameTakenPerson`. `POST /api/users` mit diesem Namen ist kein
Konflikt: Der neue Zugang übernimmt ID und Nummer der Person (wie bisher).
Ohne Anmeldung sind alle `/api/users`-Routen erreichbar wie jede
Einstellung; `to` ist dann `null`, offene Termine bleiben mit
`assignee_deleted: true`.

`GET /api/users/{id}/handover` (nur Verwalter) für den Dialog:

```json
{ "person": { "id": "u_8b0d4f17", "name": "Kim", "no": 2, "has_account": true },
  "to": { "id": "u_3f9a1c2e", "name": "Alex" },
  "open": 1, "done": 3 }
```

`open` = offene Termine, die übergehen; `done` = Einträge im Verlauf, in
denen die Person vorkommt; `to` = die anfragende Person (mit einem
API-Schlüssel `null`). `DELETE /api/users/{id}` antwortet zusätzlich mit
`handed_over` (übergebene Termine), `handed_over_to` (`{id, name}` oder
`null`) und `kept` (Termine, die mit Vermerk stehen bleiben). Unbekannte
Person `404` `errors.users.notFound`; ein Mitglied `403`
`errors.auth.adminOnly`.

### Belege und Texterkennung *(v3.1.0)*

Belege sind Dateien zu einem Datensatz: das Foto eines Zählerstands, seit
v3.1.0 auch die Verbrauchsinfo zu einem Zeitraum (`attachment_id`) und PDF
oder Foto einer Nebenkostenabrechnung (`attachment_ids`) und einer
Versorgerrechnung (`attachment_ids`, v3.1.0). Die Dateien liegen unter
`data/attachments/<id>.<ext>`, der Index im Topf `attachments.json`
([Datenmodell](datenmodell.md#belege-v310)). Ausgeliefert werden sie nur über
die API — das Datenverzeichnis ist für den Webserver gesperrt.

**Hochladen — `POST /api/attachments?kind=reading_photo`.** Die Datei kommt als
**roher Body** oder *(v3.13.0)* als Formular (`multipart/form-data`, Feld `file`
oder die einzige Datei; der Dateiname des Formulars gilt als `name`, wenn
`&name=` fehlt). <!-- doc-claim: attachment-upload --> `kind` ∈ `reading_photo`,
`bill_pdf`, `statement_pdf`, `inbox_pdf`, `other`; ohne Angabe `other`.
**Ein anderer Wert ist `400` `errors.common.valueInvalid`** mit
`detail {field: "kind", value, allowed}` *(v3.13.0; bis v3.12 wurde er still
`other`)*. <!-- /doc-claim --> `&name=` merkt sich den ursprünglichen
Dateinamen (`original_name`, höchstens 120 Zeichen). *(v3.13.0)* Ein längerer
Name wird vor der Endung gekürzt, die Endung bleibt
(`…-Seite-2.pdf`); bis v3.12 fiel sie weg. Ein Dateiname ist keine Eingabe in
ein Feld, darum kein `errors.common.tooLong`.

| Prüfung | Regel | Fehler (`400`) |
|---|---|---|
| Inhalt | JPEG, PNG, WebP oder PDF — erkannt an den ersten Bytes, nicht an Endung oder `Content-Type`. SVG, HTML und alles andere wird abgelehnt | `errors.attachment.type` |
| Größe | Foto höchstens 3 MB, PDF höchstens 10 MB. Ist der Upload größer als `post_max_size` von PHP, liest PHP ihn nicht; auch dann `errors.attachment.size`, mit dieser Grenze in der Meldung, roh und *(v3.13.0)* als Formular. Als Formular über `upload_max_filesize` mit jener Grenze. Dieselbe Regel gilt im Posteingang. *(v3.15.0)* Ausnahme ist der eingebaute Entwicklungsserver von PHP (`php -S`): Ab PHP 8.6 antwortet er auf einen Körper über `post_max_size` selbst mit `413` und einer eigenen HTML-Seite, ohne JSON-Hülle und ohne `code`; die App sieht die Anfrage nicht. Unter PHP-FPM (Docker-Image) und Apache bleibt es bei `errors.attachment.size` | `errors.attachment.size` |
| Speicher | alle Belege zusammen höchstens `attachments_max_mb` (Standard 500 MB) | `errors.attachment.quota` |

Antwort `201` mit dem Indexeintrag:

```json
{ "success": true, "data": {
  "id": "att_5f0c2a9e81d34b67", "kind": "reading_photo", "mime": "image/jpeg",
  "size": 284113, "sha256": "9c1e…", "created_at": "2026-10-07T08:12:40+02:00",
  "ref": null } }
```

Über die API nimmt der Server ein Foto, wie es kommt. Verkleinern und das
Entfernen der EXIF-Daten (samt GPS-Ort) übernimmt nur die Oberfläche im
Browser, bevor sie hochlädt.

`ref` bleibt `null`, bis ein Datensatz den Beleg verknüpft — bei einer Ablesung
über `attachment_id` ([s. o.](#ablesungen-client_ref-attachment_id-v310-additiv)),
`ref.type` dann `reading`; bei einem Zeitraum `period`, bei einer
Nebenkostenabrechnung `tenancy_statement`, bei einer Versorgerrechnung `bill`
(v3.1.0).
Ein Beleg, der hochgeladen und nie gespeichert wurde, ist verwaist: Nach **24
Stunden** räumt die App ihn auf, beim nächsten Hochladen und beim Rotieren der
Snapshots. *(v3.15.0)* Was einmal an einem Datensatz hing, bleibt nach dessen
Löschen: Es steht unter „Dokumente“ ohne Bezug (`unlinked_from` nennt die Art des
Datensatzes), bis jemand es löscht. Bis v3.14 ging auch das nach 24 Stunden.
Dateien in `data/attachments/` ohne
Indexeintrag verschwinden ebenso nach 24 Stunden.

**Abrufen — `GET /api/attachments/{id}`.** Liefert die Datei selbst, keine
JSON-Hülle: `Content-Type` aus dem Index, `Content-Disposition: inline`,
`Cache-Control: private, no-cache` mit `ETag` (seit v3.12.0: Der Browser fragt
vor jeder Anzeige nach, unverändert kommt `304` ohne Inhalt, nach dem Abmelden
`401`; bis v3.11 ein Jahr `immutable`), `X-Content-Type-Options: nosniff`, bei PDF dazu
`Content-Security-Policy: sandbox`: Ein PDF läuft ohne Skripte und ohne Zugriff
auf die App. Unbekannte ID → `404`.

**Liste — `GET /api/attachments`.**

```json
{ "success": true, "data": {
  "attachments": [ { "id": "att_5f0c2a9e81d34b67", "kind": "reading_photo", "mime": "image/jpeg",
      "size": 284113, "sha256": "9c1e…", "created_at": "2026-10-07T08:12:40+02:00",
      "ref": { "type": "reading", "utility": "strom", "id": "20261007-1a2b3c4d" } } ],
  "usage": { "count": 1, "bytes": 284113, "max_bytes": 524288000 },
  "backup": { "size_bytes": 412000, "upload_max_bytes": 268435456 } } }
```

*(v3.15.0)* `backup`: wie groß eine Sicherung dieser Installation wird (geschätzt aus den Dateien) und wie groß eine
hochgeladene Sicherung hier sein darf, soweit PHP es weiß (1 GB der App oder `post_max_size`, wenn kleiner). Grenzen
davor (Webserver, Proxy, Ingress von Home Assistant) sieht die App nicht.

**Löschen — `DELETE /api/attachments/{id}`.** Entfernt Datei und Indexeintrag
sofort und nimmt den Verweis am Datensatz mit (`attachment_id` an der
Ablesung); Antwort `{deleted: true}`. *(v3.15.0)* Hängt der Beleg an mehr als
einer Stelle (etwa Rechnung und Vertrag, oder Posteingang), ist das
`409 errors.inbox.linked` mit der Liste in `detail.links`; mit `?confirm=1`
verschwindet er überall.

#### `POST /api/ocr/reading`

```json
{ "attachment_id": "att_5f0c2a9e81d34b67" }
```

Liest den Zählerstand aus einem Ablesefoto über den **eigenen
Texterkennungsdienst im Heimnetz** — Ollama oder ein OpenAI-kompatibler Server
wie LM Studio (Einstellungen `ocr_*`,
[Anleitung](../anleitungen/texterkennung.md)). Die Anfrage an den Dienst stellt
der Server, nie der Browser. Antwort `200`:

```json
{ "success": true, "data": {
  "value": 12345.6, "confidence": 0.92,
  "raw": "{\"value\": 12345.6, \"confidence\": 0.92}",
  "model": "qwen2.5vl", "duration_ms": 23810 } }
```

| Feld | Bedeutung |
|---|---|
| `value` | erkannter Stand oder `null`, wenn das Modell nichts lesen konnte. **Gespeichert wird nichts** — die Oberfläche bietet den Wert zum Übernehmen an |
| `confidence` | Selbsteinschätzung des Modells, 0–1, oder `null` |
| `raw` | Antwort des Modells, höchstens 500 Zeichen — für die Fehlersuche |
| `model`, `duration_ms` | Modell aus `ocr_model` und die Dauer der Anfrage |

Der Prompt ist fest und englisch: nur die Ziffern des Zählwerks,
Nachkommastellen wie auf dem Rollenzählwerk, Antwort als
`{"value": …, "confidence": …}`. Gelesen wird tolerant — JSON auch in
Codezäunen oder mitten im Text, sonst die erste Zahl; „12.345,6“ und „12345,6“
werden zu `12345.6`.

**Schnittstelle (`ocr_api`).** `ollama`: `POST <ocr_endpoint>/api/chat`, das
Bild base64-kodiert in `images[]`. `openai`: `POST <ocr_endpoint>/v1/chat/completions`
(endet die Adresse auf `/v1`, wird nur `/chat/completions` angehängt), das Bild
als Data-URI. Eine schon vollständige Adresse bleibt, wie sie ist.

**Nur im eigenen Netz.** Der Server löst den Namen aus `ocr_endpoint` auf, und
**jede** Adresse muss lokal sein: Loopback (`127.0.0.0/8`, `::1`),
`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `100.64.0.0/10` (Tailscale,
CGNAT) und IPv6-ULA (`fc00::/7`). Link-local (`169.254.0.0/16`, `fe80::/10`)
zählt seit v3.4.0 nicht mehr dazu (dort antworten bei gemieteten Servern die
Metadatendienste der Anbieter), ebenso wenig die Metadatendienste
`fd00:ec2::254` und (seit v3.12.0) `100.100.100.200`. Die Antwort
darf höchstens 20 MB groß sein.
Geprüft wird bei jedem Aufruf; verbunden wird mit genau der geprüften Adresse
(Schutz gegen DNS-Rebinding), Weiterleitungen werden nicht verfolgt. Einen
Schalter, der das aufhebt, gibt es nicht — ein Cloud-Dienst ist bewusst nicht
vorgesehen.

| Status | `code` | Wann |
|---|---|---|
| `400` | `errors.ocr.off` | `ocr_endpoint` ist leer |
| `400` | `errors.ocr.notLocal` | eine Adresse des Dienstes liegt nicht im eigenen Netz |
| `400` | `errors.attachment.notFound`, `errors.attachment.wrongKind` | Beleg fehlt bzw. ist kein Ablesefoto |
| `502` | `errors.ocr.timeout` | keine Antwort innerhalb von `ocr_timeout_s` |
| `502` | `errors.ocr.unreachable` | Name nicht auflösbar, keine Verbindung oder HTTP-Fehler des Dienstes (etwa ein unbekanntes Modell) |
| `502` | `errors.ocr.badAnswer` | Antwort ohne verwertbaren Inhalt |

### Posteingang *(v3.7.0)*

Versorgerpost als PDF ablegen, auslesen lassen, prüfen und übernehmen
([Anleitung](../anleitungen/posteingang.md), Topf `inbox.json` im
[Datenmodell](datenmodell.md#posteingang-v370)).

**Ablegen — `POST /api/inbox?name=…`.** Das PDF kommt als roher Body wie ein
Beleg (bis 10 MB, erkannt an den ersten Bytes; anderes → `400 errors.inbox.pdfOnly`).
*(v3.13.0)* Ebenso als Formular (`multipart/form-data`, Feld `file` oder die
einzige Datei, `curl -F file=@Abrechnung.pdf`; der Dateiname gilt, wenn `name`
fehlt), mit denselben Grenzen wie ein Beleg: über `post_max_size` oder
`upload_max_filesize` von PHP `errors.attachment.size` mit der Grenze, die
gegriffen hat. Bis v3.12 hieß ein Formular „zu groß, höchstens 10 MB“, auch mit
wenigen hundert Bytes. Der Name (`name`) hat höchstens 120 Zeichen; ein längerer
wird vor der Endung gekürzt, die Endung bleibt.
Gespeichert wird es im Belegspeicher (Art `inbox_pdf`, Verweis
`{type: "inbox", id}`). Liegt dieselbe Datei (gleiche SHA-256) schon im
Posteingang: `409 errors.inbox.duplicate`, die Meldung nennt den Tag, und
`detail.existing` ist der vorhandene Eintrag. Antwort `201` mit dem Eintrag.
*(Paket betrieb)* Ohne `name` heißt das Dokument „Dokument JJJJ-MM-TT HH.MM.pdf“
(in der Sprache der Installation). Statt des rohen Körpers geht auch JSON
`{"name": "…", "pdf_base64": "…"}` — so reicht Home Assistant Anhänge aus der
IMAP-Integration weiter; Zeilenumbrüche im Base64 sind erlaubt, ungültiges
Base64 → `400 errors.inbox.base64Invalid`. Mit eingeschalteter Anmeldung genügt
ein API-Schlüssel mit dem Bereich **`inbox`** („nur Posteingang“): Er darf genau
diese Route und sonst keine (`401`); ein Lese-Schlüssel bekommt `403
errors.auth.readOnlyKey`. Beispiel:

```sh
curl -X POST -H "Authorization: Bearer etk_…" -H "Content-Type: application/pdf" \
  --data-binary @Abrechnung.pdf "http://DEINE-ENERGIETRACKER-IP:8080/api.php/api/inbox?name=Abrechnung.pdf"
```

**Liste — `GET /api/inbox`.** `entries` (neueste zuerst: `id`,
`attachment_id`, `name`, `status`, `type`, `flags`, `queued_at`, `created_at`,
`applied`, `error`, *(Paket betrieb)* `gist`, `meter_id`, `contract_id`,
*(v3.7.0)* `duplicate_of` — das ältere inhaltsgleiche Dokument
oder `null`), `folder` (`dir`, `present`, `pending` — der überwachte Ordner;
*(v3.14.0)* `writable`: Die App darf im Ordner und in `übernommen/` und
`fehler/` darin schreiben, sonst liest sie nichts daraus ein; `false` auch ohne
Ordner),
`queue` (`counts` je Status, `queued`, `next`) und
`provider` (`id`, `label`, `local`, `available`, `model`, `destination`,
`notice`, `pdf`, `recommended_model`). `available` heißt: Der Anbieter sendet
wirklich — lokal mit eingetragener Adresse, in der Cloud eingeschaltet und mit
Schlüssel. `destination` (Ziel-Host) und `notice` (was hinausgeht, in der
Sprache der Anfrage) liefern die Cloud-Anschlüsse; die Oberfläche zeigt beides
im Dialog „Dieses Dokument geht an …“, beim lokalen Anbieter sind sie `null`.

**Vorschau — `GET /api/inbox/{id}`.** `entry` (ohne Zwischenspeicher),
`assignment` (gespeichert oder vorbelegt: `utility`, `meter_id`,
`contract_id`), `assignment_saved`, `suggested` (`by`: `meter_number`,
`market_location`, `contract_number`, `utility`, `single_meter`, `date`,
*(v3.15.0)* `document_type`),
`proposals`, `schema` (Art je Feld), `review_all`, `recognize_only`,
*(v3.15.0)* `experimental: true` (nur bei `feed_in_credit`),
*(Paket betrieb)* `gist`, *(v3.7.0)* `duplicates`
(`[{id, name, created_at, status}]`: Dokumente gleicher Art mit demselben
Zeitraum bzw. Stichtag und denselben Nummern und Beträgen — in einer anderen
Datei; gelöscht wird nichts).

`by: date` heißt *seit v3.7.0*: der Vertrag **desselben Versorgers** (Name ohne
Groß/klein, Satzzeichen und Rechtsform) am Stichtag, bei einer Rechnung der,
der ihren Zeitraum überwiegend abrechnet. Den Vertrag eines anderen Versorgers
belegt die Vorschau nicht vor; ohne Versorger im Dokument auch keinen.

*(v3.15.0, experimentell)* **Gutschrift des Netzbetreibers — `type: feed_in_credit`.**
Vorschläge der Art `feed_in_payout` (`data`: `meter_id`, `date`, `amount`,
`period_from`, `period_until`, `part: result|advances`), übernommen als
[Auszahlung der Einspeisung](#auszahlungen-der-einspeisung-v3130) mit
`source: inbox`; `amount` positiv an den Haushalt, negativ eine Rückforderung.
Immer mit `check: true` und dem Grund `experimental`, nie `checked`. Hinweise in
`hints`: `experimental`, `date_from_document`, `vat_included`,
`metering_fee_deducted` (Betrag in `params.metering_fee`),
`feed_in_advances_unclear`. Das Feld `result_kind` (`payout|reclaim`) trägt die
Richtung, Beträge stehen ohne Vorzeichen; ist sie nicht eindeutig, trägt es
`direction_unclear`, und es gibt keinen Vorschlag zum Ergebnis.

**Kernaussage — `gist`** (Vorschau frisch gerechnet; in der Liste die nach dem
letzten Schreiben gespeicherte, Feld `gist` am Eintrag in `inbox.json`; fehlt es,
rechnet die Liste frisch, *v3.14.0* auch nach der Rücknahme einer Übernahme im Verlauf):

```json
{ "type": "price_change", "key": "inbox.gist.priceChange.more",
  "params": { "date": "2026-04-01", "provider": "Stadtwerke Musterstadt", "amount": 52.4 },
  "figure": { "kind": "money_year", "value": 52.4, "tone": "bad", "signed": true },
  "action": { "kind": "apply", "key": "inbox.gist.action.applyPrices" },
  "details": [{ "key": "inbox.gist.detail.termination", "params": { "date": "2026-03-31" } }],
  "computed_at": "2026-10-21T10:00:00+02:00" }
```

`figure.kind`: `money_year`, `money_month`, `money`, `result` (positiv =
Nachzahlung), `date`, `price_ct`; `tone`: `good`, `warn`, `bad`, `neutral`.
`action.kind`: `apply` (die angehakten Vorschläge übernehmen), `link` (`href`
in der App), `remind` (Termin mit `due` anlegen, `POST …/remind`), `file`
(ablegen), *(v3.15.0)* `review` (nur hinführen, nichts übernehmen: `target` ist
`proposals`, `fields` oder `assign`). Texte sind Katalogschlüssel mit rohen Werten (Tage ISO, Beträge als
Zahl). Eine Rechnung trägt nach der Übernahme `check` (`verdict`, `delta_eur`,
`reasons`, `bill_id`) aus „Rechnung prüfen“; bei `verdict: no_prices`
lautet der Satz `inbox.gist.invoice.noPrices`, die Details
nennen die Abschnitte ohne Preis, der Knopf führt zu den Verträgen
(`inbox.gist.action.addPrices`). Weicht die Menge ab und fehlen zugleich
Preise (`verdict: check`, `price_missing_at` nicht leer), lautet er
`inbox.gist.invoice.offQuantityNoPrices` mit `pct` (Abweichung der Menge),
die Details nennen ebenso die Abschnitte ohne Preis, der Knopf öffnet „Rechnung
prüfen“. Offene Punkte der Vorschläge
stehen als Details `inbox.note.missing` bzw. `inbox.note.unsure` mit `fields`;
`duplicate_of` nennt ein inhaltsgleiches Dokument (ist nichts mehr zu
übernehmen, ist `action` „ablegen“). Ohne Art oder Auslesung `null`.
*(v3.11.0)* Eine Preisänderung trägt zusätzlich `rights` (sonst `null`):
`lines` (`[{key, params}]`, Schlüssel unter `inbox.gist.rights.*`, Tage ISO, `days`
als Zahl), `norms` (`[{key, norm, url, checked_on, status}]` aus `Config\Rights`)
und `energy` (Strom/Gas); dazu die Details `inbox.gist.detail.range` (`low`,
`high`) und `inbox.gist.detail.yearAfter`/`yearAfterRate` (`amount`,
`recommended`). Steht eine gesetzliche Frist in `rights`, entfällt
`inbox.gist.detail.termination`.

Ein Feld der Auslesung (`entry.extraction.fields.<name>`):

```json
{ "value": 1235.6, "raw": "1.235,6", "quote": "Zählerstand neu am 31.12.2025: 1.235,6 m³",
  "page": 1, "status": "ok", "reasons": [] }
```

`status` ist `ok`, `check` (prüfen) oder `empty`. Gründe in `reasons`:
`empty` (leer, aber ein Vorschlag braucht das Feld — *seit v3.7.0* je
Vorschlag, nicht je Dokumentart), `no_quote`, `quote_not_found` (das Zitat steht nach
Normalisierung von Leerraum, Silbentrennung und Groß/klein nicht im Text),
`value_not_in_quote`, `unreadable`, `estimated` („voraussichtlich“),
`mandatory` (Zählerwechsel, Zählerstandsanforderung, Abschlagsänderung —
*(v3.7.0)* ohne `document_date` und `document_title`, außer ein Vorschlag
braucht sie),
`price_from_invoice`, `sum_mismatch` (Summe der Abschläge), `inconsistent`
(Ergebnis ≠ Gesamtbetrag − Abschläge; *(v3.7.0)* markiert sind dann alle
beteiligten Felder: Ergebnis, Gesamtbetrag und die Summe der Abschläge, ohne
Summe jeder Abschlag), *(v3.7.0)* `invalid_format`
(Marktlokations-ID nicht in ihrer Form: 11 Ziffern, die erste 1–9, Prüfziffer
nach der BDEW-Anwendungshilfe „Identifikatoren in der Marktkommunikation“,
Kap. 3 und 8.1; Zählernummer mit Sternchen im Wert oder im Zitat, etwa ein
Kürzel „*EMH“ davor — was zur Nummer gehört, bliebe offen; beim Abgleich mit
den Geräten zählt ein Sternchen nicht). Listenfelder (`advances_paid`,
`gas_factors`, `working_prices`) tragen `items` mit je eigenem Zitat; die
Summe der Abschläge bildet der Server (`sum`).

*(v3.7.0)* Diese Gründe markieren nicht, sie erklären — der
`status` bleibt `ok` bzw. `empty`:

| Grund | Bedeutung |
|---|---|
| `missing` | fehlt im Dokument, kein Vorschlag braucht es (`status: empty`) |
| `estimated` | „voraussichtlich“: übernommen als Hinweis, der Vorschlag bleibt angehakt (bis v3.6 eine Marke) |
| `supported` | ein Auswahlfeld ohne gültiges Zitat, das andere Angaben stützen: Zählernummer, Marktlokation oder Vertragsnummer am zugeordneten Zähler bzw. Vertrag, Einheiten und Stichwörter der übrigen Zitate, bei der Rechnungsart der neue Abschlag, beim Ergebnis Betrag gegen Abschläge |
| `price_matches` | Preis aus der Rechnung = Preiszeile des zugeordneten Vertrags am selben Tag (auf Rundung genau); der Vorschlag ist `exists` — ein Nettopreis zählt dabei brutto |
| `net_price` | der Preis steht netto da, Steuersatz gelesen: umgerechnet in brutto (die App führt Bruttopreise); der Eintrag trägt `net: {vat_pct, gross}`, der Vorschlag den Bruttopreis |
| `vat_changed` | gleicher Nettopreis wie im Vertrag, nur ein anderer Steuersatz: keine Marke, eine neue Preiszeile (brutto) ab dem Tag, für den die Rechnung den Preis ausweist |

*(v3.7.0)* **Netto und Steuersatz.** Ein Preis der Rechnung gilt als netto,
wenn der Satz im Zitat steht (gelesen, nie vermutet — auch nicht nach
Verbrauchsart oder Datum; nur aus einem Zitat, das dasteht —
bei einem Zitat mit „…“ nur aus den Teilen, die dastehen) und netto ausgewiesen ist: vom Modell (`basis: net`
am Arbeitspreis, `base_price_basis` am Grundpreis) oder im Zitat („netto“,
„zzgl.“), ohne „brutto“/„inkl.“ daneben. Nennt das Modell einen Satz
(`vat_pct`, `base_price_vat_pct`), muss genau er im Zitat stehen. Steht im
Zitat kein Satz, gilt einer, den der Server beim Auslesen in der Textebene
liest — am Eintrag bzw. Feld als `vat_read: {vat_pct, from}`: `from: row`, wenn
das Modell netto/brutto **und** einen Satz nennt und genau dieser Satz mit „%“
als einziger in der Textzeile steht, in der das ganze Zitat steht (eine Zeile
tiefer nicht); `from: column`,
wenn die Zeile genau eine Zahl ohne „%“ trägt, die ein üblicher Satz ist (0, 5,
7, 16 oder 19 — § 12 Abs. 1–3 und § 28 Abs. 1, 2 und 5 UStG), nicht der Preis
selbst, und darüber auf derselben Seite der Kopf einer Steuerspalte steht
(„USt %“, „MwSt.-Satz in %“); `from: line`, wenn die Rechnung in einer eigenen
Zeile genau einen Satz ausweist („Umsatzsteuer 19 % auf …“, „zzgl. 19 % MwSt.“).
Stehen dort zwei Sätze (etwa 7 % und 19 %), gilt keiner — welche Preiszeile
welchen trägt, wäre geraten. *(v3.15.1)* Führt eine Wasserrechnung mehrere
Sparten (Trinkwasser, Schmutzwasser, Niederschlagswasser, in `water_prices` oder
`quantity_parts`), trägt ein Satz aus dieser Zeile zusätzlich `shared: true`: Er
rechnet keinen Nettopreis um, denn er kann zu einer anderen Sparte gehören
(Trinkwasser mit 7 %, Abwasser ohne Umsatzsteuer). Der Preis bleibt markiert und
offen, bis du ihn bestätigst oder korrigierst; nennt der entschiedene Eintrag
einen Satz, gilt er. Eine gedruckte „0 %“ schließt jeden Satz aus der Spalte oder
der Steuerzeile aus. Beides gilt auch für schon ausgelesene Dokumente. Sonst bleibt
der Preis, wie er gedruckt ist, und die Marke wie bisher. *(v3.15.0)* Nennt der
Kopf der Preistabelle (die erste Zeile ohne Ziffer über der Zeile des Zitats,
höchstens 15 Zeilen, dieselbe Seite) netto oder brutto, steht das am Eintrag
bzw. Feld als `basis_read: net|gross`. Sagt das Zitat selbst nichts und das
Modell das Gegenteil des Kopfs, gilt die Steuer als nicht erkannt: Der Preis
bleibt markiert und geht nicht in den Vertrag. Ohne Angabe des Modells rechnet
der Kopf allein nicht um; einen vom Nutzer korrigierten Eintrag überstimmt er nie.
`basis_read` liest erst ein neues Auslesen. „Anderer Steuersatz“
braucht den Satz des Vertragspreises: aus einem Dokument am Vertrag
(Vertragsbestätigung oder Preisänderung aus dem Posteingang, Satz im Zitat des
Preises oder im Feld `vat_pct`) oder aus derselben Rechnung. Saldo und Prognose
rechnen weiter mit den Bruttopreisen des Vertrags. Hilfsfelder (`basis`,
`vat_pct`, `base_price_basis`, `base_price_vat_pct`, `vat_pct` der Bestätigung)
markieren nie. Die Auslesung trägt `schema_version` **8**; an dieser Version
hängt der Zwischenspeicher. Ein Dokument, das mit einer älteren Version
ausgelesen ist, behält seine Auslesung, bis du es neu ausliest: Netto erkennt
die App dort aus dem Zitat, nach den neuen Feldern fragt erst das neue Auslesen
das Modell. Ein neues Auslesen ohne `fresh` mit derselben Version trifft den
Zwischenspeicher: Das Modell wird nicht gefragt, die Prüfung läuft mit der
mitgeschickten Textebene neu.

*(v3.7.0, `schema_version` 3)* **Datum, Titel, Stände je Zähler.** Jede
ausgelesene Art trägt `document_date` (Brief- bzw. Rechnungsdatum) und
`document_title` (Überschrift, etwa „Rechnungskorrektur“, auch aus dem
Seitenkopf) — geprüft wie jedes Feld (das Datum steht im Zitat), ohne Marke,
wenn sie fehlen (kein Vorschlag braucht sie). Die Rechnung trägt zusätzlich
`meter_readings` (`items` je Zähler: `meter_number`, `reading_old`,
`reading_old_date`, `reading_new`, `reading_new_date`, je Eintrag mit eigenem
Zitat); die Einzelfelder `meter_number`, `reading_old` … bleiben und werden
weiter gefüllt. Aus `meter_readings` entstehen Ablesungen am zugeordneten
Zähler (nach Zählernummer, ohne Doppel zu den Einzelfeldern). Steht genau ein
Eintrag mit fremder Nummer neben genau einem des Zählers, schlägt die App einen
Zählertausch vor (`meter_change`, `label_key`
`inbox.proposal.meterSwapInvoice`, Endstand alt und Anfangsstand neu, Tauschtag
= Datum des Anfangsstands). Vorbelegt ist er nur, wenn alles zusammenpasst: Der
Eintrag des Zählers trägt die Nummer des Geräts, das bis dahin lief; Ausbau am
selben Tag oder am Vortag; die Stände steigen; kein bekannter Stand des alten
Geräts liegt über dem Endstand, keiner ab dem Tauschtag; nichts markiert. Die
Stände am Tauschtag trägt der Tausch, nicht eine Ablesung. Dieselbe Nummer
zweimal mit zwei Ständen am selben Tag (zwei Zählwerke) oder ein fremder Zähler
ohne Endstand des alten ergeben keinen Vorschlag.

*(v3.7.0, `schema_version` 4)* **Zeiträume je Zähler, Nummer in der
Kopfzeile.** Einträge derselben Nummer (je Ablesezeitraum einer) fasst der
Server zu einem zusammen: frühester Anfangsstand, spätester Endstand, die Form
des Eintrags bleibt. Die Stände dazwischen stehen am Eintrag als `between:
[{date, counter, estimated}]`, dazu `merged` (Zahl der Zeiträume) und
`estimated_ends` (Ablese-Art von Anfangs- und Endstand); jeder Zwischenstand
wird eine Ablesung wie der Endstand. Fällt ein Stand mit dem Tag, ist der
Eintrag markiert (`inconsistent`). Steht die Nummer nicht im Zitat, sondern in
der Kopfzeile direkt über den Standzeilen, gilt sie als belegt
(`number_from: header`); die Kopfzeile eines anderen Zählers belegt nichts.
Die Stände des neuen Zählers sind nur vorbelegt, wenn der Tausch es ist — sonst
landeten sie am alten Gerät. Stehen mehrere Nummern auf der Rechnung, ist ein
Stand der Einzelfelder nur vorbelegt, wenn ein vorbelegbarer Eintrag ihn an
diesem Gerät trägt.

*(v3.7.0, `schema_version` 3)* **Geschätzte Zählerstände.** Jeder Stand der
Rechnung trägt seine Ablese-Art: `reading_new_estimated`,
`reading_old_estimated` (bool, Hilfsfelder ohne Marke) und `estimated` je
Eintrag von `meter_readings` (gilt für beide Stände des Eintrags). Geschätzt ist
ein Stand nur, wenn seine Belegstelle es sagt — mit einem Wort („geschätzt“,
„Schätzung“, „rechnerisch ermittelt“, *(Version 4)* „hochgerechnet“) oder einem Ablesecode, den das Dokument
selbst als Schätzung erklärt („S = geschätzt“, „R: rechnerisch ermittelt“); ein
Code ohne diese Erklärung zählt nicht, die Erklärung allein auch nicht.
*(Version 4)* Ebenso ein Fußnotenzeichen („5)“, „*“), das das Dokument als
Schätzung erklärt („5) hochgerechnet“), ein Code in einer Codegruppe
(„10/12/26“ mit „12 = geschätzt“) und eine Zahl unter einer Spalte
„Ableseart“ oder „Ablesegrund“, wenn das Dokument sie erklärt; was in der
Zeile direkt hinter dem Zitat steht, gehört dazu.
`estimated_by` (`word`/`code`/`mark`) sagt, woran. Der Ablesungsvorschlag trägt dann
`is_estimated: true` in `data` (`label_key` `inbox.proposal.readingEstimated`)
und legt die Ablesung als geschätzt an — die Monatskennung zählt sie nicht als
Messung.

*(v3.7.0)* **Belegstelle aus mehreren Stellen.** Ein Zitat mit „…“ (oder
„...“) gilt als gefunden, wenn seine Teile in dieser Reihenfolge auf derselben
Seite stehen, jeder in derselben Textzeile wie der vorige oder höchstens 2
Textzeilen unter dem vorigen — Bezeichnung und Wert stehen in derselben Zeile
oder in der darunter, auch in einer breiten Tabellenzeile (gezählt nach
Zeilen, nicht nach Zeichen); der Wert muss in einem Teil stehen. Ohne
„…“ darf ein Zitat in zwei Teile zerfallen (Spaltenkopf und Zeile), wenn beide
auf derselben Seite stehen, der erste vor dem zweiten und höchstens 2
Textzeilen darüber, jeder mindestens vier Zeichen lang, und der Wert im zweiten
steht, nicht im ersten. Umlaute als zwei Zeichen in der Textebene („Ã¤“ oder
„√§“ statt „ä“, Buchstabe + Trema) und Mac-Roman-Bytes, als Windows-1252
gelesen („Š“ statt „ä“, „š“ statt „ö“, „Ÿ“ statt „ü“), gleicht der Vergleich aus. Belegstellen prüft der Server beim
Auslesen gegen die Textebene, die er nicht aufbewahrt — eine ältere Auslesung
profitiert davon erst beim neuen Auslesen.

Die Marken bestimmt der Server nach dem heutigen Bestand: Vorschau, Liste
(`flags`) und Prüfliste rechnen bei jedem Abruf, auch für Dokumente, die eine
ältere Version ausgelesen hat. Gespeichert werden sie beim Auslesen, Ändern
und Übernehmen — ein `PATCH /api/inbox/{id}` mit leerem Körper schreibt sie
nach `inbox.json`. `flags` zählt, was noch zu prüfen ist (ohne Bestätigtes).

Ein Vorschlag:

```json
{ "id": "p_3f2a9c1e0b7d", "kind": "reading", "label_key": "inbox.proposal.reading",
  "params": { "date": "2025-12-31", "counter": 1235.6, "meter": "Hauptzähler Gas" },
  "data": { "meter_id": "m_gas_main", "date": "2025-12-31", "counter": 1235.6 },
  "sources": ["reading_new", "reading_new_date"], "status": "new", "detail": null,
  "check": false, "checked": true }
```

`kind`: `reading`, `bill`, `bill_book` (Ergebnis als Sonderzahlung),
`contract_create`, `contract_end`, `contract_start`, `contract_price`,
`contract_base_price`, `contract_advance`, `contract_ids`, `meter_ids`
(Marktlokation), `meter_change`, `gas_factor` (Stichtag der Gas-Umrechnung),
`reminder`, *(v3.11.0)* `contract_supply_kind` (Versorgungsart laut Rechnung,
`data: {contract_id, supply_kind}`, nur wenn am Vertrag keine steht). `status`: `new`, `exists` (wird übersprungen), `conflict`
(überschreibt nur angehakt), `overlap`. `checked` ist die Vorbelegung: neu und
ohne Marke. Die `id` hängt an Art und Inhalt.

*(v3.7.0, additiv)* `core` — die Felder, deren Zweifel den
Vorschlag markieren (fehlt es, gilt `sources`); `reasons` — `[{field,
reasons}]`, warum `check` gilt; `hints` — `[{field, reason}]` ohne Marke
(`estimated`); `open` — `[{field, reason}]` mit `missing` (fehlt im Dokument)
oder `unsure` (markiert und deshalb **nicht** übernommen, etwa der Abschlag
einer Vertragsbestätigung: Der Vertrag entsteht ohne ihn). *(v3.15.1)* Jede
Preis-, Abschlags- und Wasserzeile einer Rechnung ist übernommen oder steht hier:
an `contract_create` auch `advance_new`, wenn der Vertrag den neuen Abschlag nicht
übernimmt (ohne sicheren Beginn, dann mit `advance_new_from`; Beginn vor dem
Vertrag; Schlussrechnung), und `advance_new_dates` bei unsicheren
Fälligkeitstagen (auch an `contract_advance`); an `bill`, was am bestehenden
Vertrag keinen Vorschlag ergibt, und ohne Versorger im Dokument `supplier`
(`missing`) mit allen Preisen. Neu als Angebot
(nicht vorbelegt): `contract_create` mit `label_key`
`inbox.proposal.contractFromInvoice` (Rechnung mit Zeitraum und Versorger ohne
Vertrag dieses Versorgers; eine Schlussrechnung endet mit ihrem Zeitraum) und
`inbox.proposal.contractFromSupplyStart` (Lieferbeginn ohne Vertrag). Ohne
Vertrag dieses Versorgers ist `bill_book` nur ein Angebot (`open` nennt
`contract`); übernommen bucht es nur an einen Vertrag des Versorgers, der den
Zeitraum abrechnet, sonst `errors.bill.noContract`. Der neue Abschlag einer
Rechnung geht nur an einen Folgevertrag desselben Versorgers.

*(v3.9.0, `schema_version` 5)* **Vertrag aus der Rechnung.** Gilt am Zähler im
Zeitraum gar kein Vertrag, ist `contract_create`
(`inbox.proposal.contractFromInvoice`) vorbelegt und trägt die Preise je
Abschnitt (brutto), bei Wasser alle drei Sparten, und den neuen Abschlagsplan;
`data.for_bill: true` heißt, die Rechnung dieses Durchgangs hängt an ihm
(`bill` und `bill_book` tragen dann `data.contract_new: true`). `params.lines`
schlüsselt auf: `{section, kind: working|base|rate|advance|paid|gap, from, value, parts:
[{label, price, unit, net, vat_pct, gross}], area?, every?, dates?, to?, total?}`;
`paid` sind die laut Rechnung im Zeitraum gezahlten Abschläge (am Vertrag die
erste Zeile von `advance_payments`, gleichmäßig je Monat oder an den Terminen der
Zahlungen, danach eine Zeile mit 0 bis zum neuen Plan). `gap` nennt diese
0-€-Zeile als Hinweis: `from` der Tag nach dem Zeitraum, `to` der Vortag des
ersten neuen Termins oder `null`, wenn die Rechnung keinen neuen Abschlag nennt.
*(v3.15.0)* Welche Summe `paid` trägt, entscheidet die App aus den Werten (auch
bei schon ausgelesenen Dokumenten): Weichen die Einzelbeträge um mehr als 5 Cent
von der genannten Summe ab, gilt die Summe nur, wenn Gesamtbetrag − Summe = Ergebnis
(auf 5 Cent); sonst gibt es keine `paid`-Zeile, auch wenn die Einzelbeträge
aufgingen. Ohne Widerspruch gilt die genannte Summe, ohne sie die Summe der
Einzelbeträge, solange die Rechnung damit nicht nachweislich nicht aufgeht. Eine
vom Nutzer bestätigte Summe gilt immer, ebenso die Einzelbeträge, wenn er jeden
davon bestätigt oder korrigiert hat (`item_edits`); eine unsicher gelesene Summe
zählt nicht als genannt. Nennt die Rechnung Abschläge und entsteht so keine Zeile, trägt der
Vorschlag den Hinweis `advances_unclear` in `hints` (keine Marke).
Nach dem Übernehmen
steht die Zuordnung am neuen Vertrag; eine Zuordnung, die erst das Übernehmen
gespeichert hat, trägt `auto: true`, die Vorschau dann `assignment_applied: true`
statt `assignment_saved` (additiv). Gilt im
Zeitraum ein Vertrag, bleibt es ein Angebot; endet einer desselben Versorgers
vorher, gibt es einen Folge- bzw. Vorvertrag als Angebot (`label_key`
`inbox.proposal.contractSpanFromInvoice`, wenn er endet). `bill_book` am neuen
Vertrag trägt `requires` (die `id` des Vertragsvorschlags) und `checked_with`
(seine Vorbelegung, sobald der Vertrag angehakt ist; *(v3.15.1)* `checked` ist
falsch, solange der Vertrag selbst nicht vorab angehakt ist); ohne den Vertrag in der
Auswahl lehnt das Übernehmen ihn ab (`failed`, `code`
`errors.inboxDraft.needs.contract`). Neue Art `contract_water_price`
(`inbox.proposal.waterWorking`, `waterBase`, `waterRate`): eine Preiszeile der
Rechnung an einem bestehenden Wasservertrag, `data.list` wie
`trinkwasser.working_prices`, `params.section`, nie vorbelegt; „schon
vorhanden“, wenn der Vertrag sie an dem Tag hat.

Neue Felder der Rechnung: `water_prices` (Liste: `section`
`trinkwasser`/`schmutzwasser`/`niederschlagswasser`, `label`, `from`, `to`,
`price`, `unit` `m3`/`year`/`month`/`m2_year`, `area_m2`, `vat_pct`, `basis`;
die Sparte gilt auch aus der Überschrift über der Zeile, `section_from:
heading`; eine andere Sparte als die der Überschrift ist markiert),
`advance_new_dates` (Liste von `date`) und `advance_new_every`
(`monthly`/`bimonthly`/`quarterly`); `working_prices` trägt `part`
(`energy`/`energy_tax`/`co2`/`other`): Zeilen desselben Tags mit genau einem
`energy` ergeben einen Arbeitspreis. *(v3.15.1)* Lassen sich verschiedene Preise
desselben Tags nicht zusammenzählen, übernimmt der Vorschlag keinen
(`open: {field: "working_prices", reason: "unsure"}`), auch nach „Stimmt“ an
allen; `contract_create` trägt dann `check` und ist nicht vorab angehakt, am
bestehenden Vertrag bleibt jeder Preis zu prüfen. Derselbe Preis mehrfach
(netto und brutto gedruckt) zählt einmal. Eine Zeile von `water_prices` ohne
Preis, `from`, `section` oder `unit` (oder mit einer Einheit, die ihre Sparte im
Vertrag nicht hat), eine von `working_prices` ohne `ct` oder `from` und ein
Grundpreis ohne sichere Periode (`base_price_period`) stehen als offener Punkt
(`water_prices`, `working_prices`, `base_price`, `unsure`) an `contract_create`,
am bestehenden Vertrag an `bill`, auch nach „Stimmt“. Fehlt dem neuen Vertrag
damit ein Arbeitspreis, trägt er `check`. Der neue Abschlag (`contract_advance`,
im Plan von `contract_create`) trägt `every_months`/`due_dates` in `data.row`,
`params.every` und `params.dates`; eine Abschlagsänderung behält den Rhythmus
der laufenden Zeile. *(v3.15.1)* Ein einzelner sicherer Termin ist der Beginn
(`from`), nicht `due_dates`: monatlich ab ihm bzw. ab dem „ab“ im selben Monat,
alle zwei oder drei Monate ab ihm; nur wenn das „ab“ davor liegt, beginnt die
Zeile dort und nennt ihn in `due_dates`. Ziffern mit Leerzeichen („3 1 5,5 9 €“) liest die Prüfung
als eine Zahl, wenn jede Ziffer einzeln steht. Ein Ablesecode gilt für den
Stand direkt davor: `estimated_ends` je Eintrag von `meter_readings` ist
`[alt, neu]` und sagt, welcher Stand geschätzt ist (`estimated` heißt weiter:
mindestens einer); angelegt wird nur dieser als geschätzt.

*(v3.10.0, `schema_version` 6)* **Rechnungskorrektur.** Neue Hilfsfelder der
Rechnung (ohne Marke): `invoice_number` (Rechnungsnummer) und
`corrects_invoice` (Bezug auf eine frühere Rechnung, die das Dokument
korrigiert oder ersetzt). Steht am Zähler schon eine Rechnung für genau diesen
Zeitraum mit anderen Werten (`bill` mit `status: conflict`), ist das Dokument
eine Korrektur, wenn es nicht nachweislich älter ist und eines zutrifft
(`correction`, Liste der Gründe): `reference` (es nennt eine frühere Rechnung),
`number` (andere Rechnungsnummer als das Dokument, aus dem die erfasste stammt),
`later` (ausgestellt nach der erfassten: ihr `issued_on`, sonst das Datum ihrer
Dokumente, sonst der Tag, an dem sie erfasst wurde), `marked` (Titel oder
Dateiname nennt „Korrektur“, „korrigiert“ oder „berichtigt“, nicht
„Korrekturfaktor“). Dann trägt `bill` `replaces: true`, `label_key`
`inbox.proposal.billCorrection` und `params.before` (das bisherige Ergebnis) und
ist vorab angehakt. War die Rechnung gebucht und ändert sich das Ergebnis, kommt
`bill_book` mit `status: conflict`, `data.rebook: true`, `replaces: true`,
`label_key` `inbox.proposal.billRebook` und `detail {bill_id,
special_payment_id, before}`: Das Übernehmen entfernt die alte Sonderzahlung aus
dem Vertrag und bucht das neue Ergebnis (bei 0 € keine). Vor dem Übernehmen sagt
die Kernaussage selbst, dass die Korrektur die erfasste Rechnung des Zeitraums
ersetzt und wie sich das Ergebnis ändert: `gist.key`
`inbox.gist.invoice.correction` bzw. `inbox.gist.invoice.correctionBooked` (war
sie gebucht), `params {from, to, balance, result}` mit `balance` = bisheriges
Ergebnis. Ohne eines dieser Zeichen
bleibt es wie bisher ein Widerspruch, nicht angehakt.

*(v3.11.0, `schema_version` 7)* **Rechte als Kunde.** Neue Felder, alle ohne
Kernfeld-Marke (fehlen sie, ist das keine Marke): an der Rechnung
`basic_supply` (Grundversorgung ja/nein, wie die Rechnung es angibt),
`credits` (Liste `{label, amount, kind}` mit `kind` `bonus` oder
`credit_other`: Gutschriften wie ein Bonus, nicht die Abschläge und nicht das
Ergebnis), `metering_fee` (Entgelt für den Messstellenbetrieb im Zeitraum, wie
gedruckt) mit `metering_fee_basis` und `metering_fee_vat_pct`, `fee_notice`
(Gebührenbescheid mit Rechtsbehelfsbelehrung), `remedy` (`objection` oder
`action`, wie die Belehrung ihn nennt) und `file_number` (Aktenzeichen,
Kassenzeichen); an der Preisänderung `basic_supply`, `advance_new` und
`advance_new_from` (neuer Abschlag im Schreiben); an der Vertragsbestätigung
`basic_supply`. `basic_supply`, `credits.label`, `credits.kind`,
`metering_fee_basis`, `metering_fee_vat_pct`, `fee_notice` und `remedy` sind
Hilfsfelder (markieren nie), `file_number` ist eine Hilfsangabe. *(v3.15.1)*
`basic_supply` zählt nur mit einem Zitat, das im Dokument steht und die
Versorgungsart nennt („Grundversorgung“, „Sondervertrag“ …), oder als Angabe der
Person (`edits`); sonst entsteht weder `contract_supply_kind` noch `supply_kind`
in `contract_create`. Schon
ausgelesene Dokumente behalten ihre Auslesung; nach den neuen Feldern fragt erst
ein neues Auslesen.

*(v3.15.0, `schema_version` 8)* **Teilmengen der Rechnung.** Neues Listenfeld
`quantity_parts` an der Rechnung: Teilt sie den Verbrauch auf mehrere Zeilen
„Arbeitspreis“ mit eigenem Zeitraum (etwa vor und nach einem Preiswechsel), je
Zeile `{from, to, kwh, ct, amount, basis, vat_pct}` mit eigenem Zitat; nicht die
Zeilen von Energiesteuer oder CO₂-Preis. Bei **Wasser** je Sparte und Zeile
`{section, from, to, m3, eur_per_m3, amount, basis, vat_pct}`: die Sparte
(`trinkwasser`, `schmutzwasser`) auch aus der Überschrift über den Zeilen, der
Preis in € je m³ wie gedruckt (an der Rechnung in ct je m³), der Satz je Sparte;
übernommen erst, wenn eine Sparte mindestens zwei Zeilen hat, dann alle Zeilen
beider Sparten; nicht Niederschlagswasser, nicht Grund-, Basis- oder
Bereitstellungspreise. Die Felder kommen dazu, die Version bleibt 8. Kein Kernfeld und
keine Pflichtprüfung; den Steuersatz liest die Prüfung wie bei den
Arbeitspreisen (Zitat, Steuerspalte, Umsatzsteuerzeile). Der Vorschlag
„Rechnung“ übernimmt sie als `quantity_parts` (siehe
[Versorgerrechnungen](#versorgerrechnungen-v310)), mit `quantity_parts` in
`sources`, wenn es **mindestens zwei** Zeilen sind und keine markiert ist; eine
markierte Zeile, eine ohne Tag oder Menge oder eine außerhalb des Zeitraums hält
alle zurück, der Vorschlag nennt dann den offenen Punkt
`{field: "quantity_parts", reason: "unsure"}`. Bestätigt oder korrigiert man die
Zeile (`item_edits`), kommen sie mit. Eine Rechnung ohne Teilmengen bleibt
unverändert. Eine neue Fassung einer erfassten Rechnung (Widerspruch,
Korrektur) bringt ihre Teilmengen mit; ist die Rechnung mit denselben Werten
schon erfasst (`exists`), ergänzt man sie im Formular. Der Entwurf „Haushalt aus
Dokumenten“ (`GET /api/inbox/draft`) nimmt sie nach derselben Regel in den
Eintrag „Rechnung“ (Feld `quantity_parts`, Art `parts`): verschiedene
Teilmengen zweier Fassungen sind eine Entscheidung, an einer erfassten Rechnung
ohne Teilmengen ergänzt der Eintrag sie (`update`), mit anderen ist es ein
Widerspruch (`conflict`).

**Ändern — `PATCH /api/inbox/{id}`** mit `assignment`, `edits`
(`{feld: wert}` bestätigt oder korrigiert; `null` nimmt zurück), `type`
(andere Art: Auslesung verworfen), `status` (`filed` ablegen, *(v3.15.0)* ohne
gespeicherte Zuordnung mit der vorbelegten, gekennzeichnet `auto: true`; `new` zurück;
*(v3.12.0)* `failed` nur mit `reason: "pdf_unreadable"`: Der Browser konnte das
PDF nicht lesen, der Eintrag steht dann auf „fehlgeschlagen“ mit dem Fehler
`errors.inbox.pdfUnreadable`; ein erledigtes oder abgelegtes Dokument bleibt)
oder `note`. *(v3.13.0)* `item_edits` entscheidet je Eintrag eines Listenfelds:
`{feld: {"<stelle>": {action: "confirm" | "correct" | "discard", value?}}}`, `null`
nimmt die Entscheidung zurück; `value` nennt nur die geänderten Unterfelder (eine
zweite Korrektur ergänzt die erste). Ein unbekanntes Feld, eine Stelle, die die
Auslesung nicht hat, oder eine unbekannte Entscheidung → `400`
`errors.inbox.itemEditInvalid`, ein unlesbarer Wert → `errors.inbox.editInvalid`.
In der Vorschau trägt jeder Eintrag `index` (Stelle wie gespeichert), `origin`
(`read` | `corrected`), `confirmed`, `decision` und beim korrigierten `read_value`;
verworfene stehen mit `status: "discarded"` da und gehen in keinen Vorschlag;
`schema.<feld>.item_options` nennt die Auswahlwerte der Unterfelder. Antwort wie die
Vorschau.

**Auslesen — `POST /api/inbox/{id}/classify`, dann `…/extract`** mit
`{pages: [Text je Seite], consent?, fresh?}`. Die Textebene liest der Browser
(pdf.js), *(v3.9.0)* mit der Lage jedes Textstücks: Stücke einer Zeile (gleiche
Grundlinie, innerhalb einer Zeile des Dokuments) stehen von links nach rechts,
auch wenn das PDF eine rechtsbündige Zahl Zeichen für Zeichen von rechts zeichnet,
und ein Leerzeichen steht nur, wo das Dokument eine Lücke hat. Zeilen, die das
Dokument von links schreibt, bleiben wie bisher. `classify` erkennt die Art, `extract` liest die Felder dieser Art und
prüft sie; ohne Art läuft `extract` beides. Zwischengespeichert je Anbieter,
Modell und Schema-Version (`fresh: true` fragt neu). Gesperrt wird erst nach der
Antwort des Diensts. Ein Anbieter außer `local` verlangt `consent: true`,
sonst `409 errors.inbox.consentRequired` mit dem Namen des Diensts.

| Status | `code` | Wann |
|---|---|---|
| `400` | `errors.inbox.off` | kein Dienst eingetragen (`ocr_endpoint` leer) |
| `400` | `errors.ocr.notLocal` | eine Adresse des Diensts liegt nicht im Heimnetz |
| `400` | `errors.inbox.noText` | keine Textebene (Scan) und ein Anbieter, der nur Text nimmt |
| `400` | `errors.inbox.pagesInvalid`, `errors.inbox.providerUnknown` | Textebene unlesbar bzw. Anbieter nicht angemeldet |
| `409` | `errors.inbox.consentRequired` | Anbieter außerhalb des Heimnetzes ohne Zustimmung |
| `502` | `errors.ocr.timeout`, `errors.ocr.unreachable`, `errors.inbox.badAnswer`, `errors.inbox.modelMissing` | der Dienst antwortet nicht, nicht verwertbar, oder das Modell fehlt |
| `502` | `errors.inbox.truncated` *(v3.7.0)* | die Antwort brach am Kontextfenster ab (`done_reason` bzw. `finish_reason`: `length`), auch beim zweiten Versuch mit größerem Fenster und doppeltem Antwortbudget; nennt Budget und Fenster |

Liest ein Cloud-Dienst aus, kommen dessen Meldungen dazu
([unten](#get-apiinboxcloud--patch-apiinboxcloud-v370), „Beim Auslesen“).

**Übernehmen — `POST /api/inbox/{id}/apply`** mit `{proposals: [id, …]}`. Nur
diese, über dieselben Dienste wie die Handeingabe. Eine unbekannte ID →
`400 errors.inbox.proposalStale` (nichts geschieht). Antwort: `applied`,
`skipped` (vorhanden), `failed` (Fehler je Vorschlag), `entry`, `proposals`,
*(v3.12.0)* `activity_id` (Eintrag im Verlauf, `null` ohne Übernahme).

**Warteschlange — `POST /api/inbox/queue`** (`{ids?}`; ohne alle neuen und
fehlgeschlagenen) und **`DELETE /api/inbox/queue`** (Vorgemerktes wieder neu).
Abgearbeitet wird von der geöffneten Seite, Dokument für Dokument.

**Prüfliste — `GET /api/inbox/review`.** Nur die markierten Felder aller
ausgelesenen, noch nicht übernommenen Dokumente: `entry_id`, `name`, `type`,
`field`, `item`, `value`, `quote`, `page`, `reasons`.

#### Haushalt aus Dokumenten *(v3.7.0)*

Ein Entwurf über alle ausgelesenen, noch nicht übernommenen Dokumente
([Anleitung](../anleitungen/haushalt-aus-dokumenten.md)). Er arbeitet nur mit
den gespeicherten Auslesungen (`extraction`, dazu `edits`) und fragt keinen
Dienst. Schreiben darf, wer ein einzelnes Dokument übernehmen darf.

**Entwurf — `GET /api/inbox/draft`** (`?documents=inb_…,inb_…` nimmt nur diese).
Antwort: `summary` (`documents`, `used`, `duplicates`, `without`, `meters`,
`meter_changes`, `contracts`, `prices`, `advances`, `readings`, `bills`,
`reminders`, `questions`), `utilities` (Reihenfolge der Abschnitte), `items`,
`documents` (je Dokument `state`: `used`, `duplicate` mit `duplicate_of` —
dasselbe ältere Dokument wie `entries[].duplicate_of` in `GET /api/inbox`,
auch wenn es schon übernommen ist —, `no_utility`, `no_meter`, `no_start`,
`meter_choice` *(3.9.0)* — Zähler offen, siehe `missing` —, `nothing`; dazu
`items`), `findings` (`start_near` *(3.9.0)* — Vertrag im Bestand mit Beginn
bis 7 Tage daneben, `{provider, from, date}`: Beginn laut Dokument und im
Bestand —, `gap`, `overlap`, `falling`,
`chain_mismatch`, `duplicate`, `no_meter`, `same_supplier` — Rechnungen in
anderer Schreibweise am Zähler und zur Zeit eines Vertrags mit gemeinsamem
Namen —, `invoice_wp`/`invoice_bp` — Rechnungspreis weicht von Bestätigung
oder Preisänderung ab, `{name, date, invoice, chain}` —, `start_from_invoice`
— Beginn auf die erste Rechnung desselben Vertrags vorgezogen —,
`bill_corrected` — Rechnungskorrektur, die spätere Fassung gilt — mit `params`
und `docs`), `missing` (`advance`, `prices`, `working_price`, `base_price`,
`prices_unconfirmed` — Preise nur auf Rechnungen, noch zu bestätigen; je mit
`which`: `wp`, `bp`, was nach dem Übernehmen des Vorbelegten fehlt —,
`working_price_gap`/`base_price_gap` — ein Abschnitt ohne Preis, `params`
`{provider, from, to}` —, `meter_choice` *(3.9.0)* — Nummer oder
Marktlokation ohne Zähler im Bestand, und mehrere Zähler mit Daten kommen in
Frage, der eine hat schon eine andere Messstelle oder passt nur halb; `params`
`{meter, count, meters}`, `docs`, `href` zum ersten Dokument (dort den Zähler
wählen; eine gespeicherte Zuordnung gilt im nächsten Entwurf) —, `water_prices`, `contract_start`, `old_final`
(Zählertausch ohne Endstand des alten Zählers: erschlossen wird er nur aus einem
Stand höchstens 7 Tage davor), `open` — die offenen Punkte der
Vorschläge, `open: [{field, reason: missing|unsure}]`, eine Zeile je Vertrag
bzw. Lieferverhältnis mit ihren Dokumenten in `docs`, soweit der Entwurf sie
nicht aus einem anderen Dokument hat — mit `href`), `targets`
und `queue` (wie bei `GET /api/inbox`).

Ein Eintrag ist eine Feldgruppe mit einem Haken:

```json
{ "id": "d_5c1e0a9b3f27", "kind": "contract", "utility": "strom", "status": "new",
  "check": false, "checked": true, "actionable": true, "optional": false,
  "label_key": "inboxDraft.item.contract.new",
  "params": { "provider": "Nordlicht Energie GmbH", "from": "2025-04-01", "to": null },
  "fields": [
    { "name": "start", "kind": "date", "value": "2025-04-01", "core": true, "basis": "supply_start",
      "check": false, "reasons": [], "status": "new",
      "sources": [{ "doc": "inb_…", "name": "lieferbeginn.pdf", "field": "supply_start", "quote": "…", "page": 1 }] },
    { "name": "tariff_name", "kind": "text", "value": "Basis 12", "check": true, "reasons": ["differs"],
      "options": [{ "value": "Basis 12", "sources": [] }, { "value": "Basis 24", "sources": [] }] }
  ],
  "docs": ["inb_…"] }
```

`kind` in der Reihenfolge der Übernahme: `meter` (`action`: `create`, `adopt` —
der leere Standardzähler —, `existing`; *(3.9.0)* auch der eine aktive Zähler
mit Daten ohne Nummer und Marktlokation, wenn nichts widerspricht; das Feld
`serial` trägt dann `device_id`, das Gerät, das in der Zeit der Nummer lief), `meter_change`, `contract`,
`contract_end` (bisheriger Vertrag, nur als Angebot), `prices` (Felder
`wp:<Datum>`, `bp:<Datum>` je Monat), `advances` (`ap:<Datum>`), `readings`
(`r:<Datum>`), `bill` (mit Buchung des Ergebnisses), `gas_factor`
(`gf:<Datum>`), `reminder`. `status` des Eintrags: `new`, `update` (vorhanden,
wird ergänzt), `exists`, `conflict`, `overlap`; `update` und `overlap` sind
*(3.9.0)* immer `check` mit Grund `existing_update` bzw. `existing_overlap` und
nie `checked` (vorbelegt ist nur, was den Bestand nicht berührt); ein Vertrag
am vorhandenen Zähler gilt als vorhanden bei gleichem Beginn oder — gleicher
Versorger oder gleiche Vertragsnummer — bei einem Beginn bis 7 Tage daneben
(`start_near`, der Beginn des Bestands bleibt); Verträge der Gruppe des
Zählers zählen mit. *(3.9.0)* Abgeglichen wird der endgültige Beginn, auch
nach dem Vorziehen auf die erste Rechnung (`invoice_earlier`) und für einen
Vorvertrag aus Rechnungen. Bestätigungen derselben Vertragsnummer geben den
frühesten Beginn, gleich in welcher Reihenfolge sie abgelegt sind. Im selben
Lieferverhältnis ist ein Beginn bis 7 Tage daneben am selben Zähler derselbe
Vertrag (etwa Bestätigung der Marke und Lieferbeginn-Brief des abrechnenden
Stadtwerks), verschiedene Vertragsnummern bleiben zwei. Gleicher Beginn mit
anderem Versorgernamen, und der Bestand trägt keine andere Vertragsnummer: der
vorhandene Vertrag als Rückfrage „derselbe Versorger?“ (`label_key`
`inboxDraft.item.contract.sameSupplier`, `params.existing` = Name im Bestand,
Grund `same_supplier`, `detail` `{provider, start, end, document}`, Feld
`provider` mit `status: conflict`, `existing` und `check: false`; den Namen im
Bestand schreibt das Übernehmen nie). `requires` *(3.9.0)*: an `prices`,
`advances` und `bill` die `id` des Vertragseintrags, ohne den der Eintrag
nicht übernommen wird (der Vertrag entsteht erst, oder sein Versorger ist eine
Rückfrage), sonst `null`; dann ist der Eintrag nur `checked`, wenn sein Vertrag
es ist, und `checked_with` ist seine Vorbelegung, sobald der Vertrag angehakt
ist. Ablesungen hängen am Zähler, nicht am Vertrag. Je Feld `new`, `exists`,
`conflict` (mit `existing`; ein Rechnungspreis mit `price_matches` ist
`exists`). `check` am Feld: zweifelhaft (Belegstelle markiert — die Marken
nach dem heutigen Bestand wie in Liste und Vorschau, `Proposals::marks` — und
kein zweites Dokument, das sie bestätigt; Rechnungspreise bestätigen sich nicht
gegenseitig), Gründe aus der Belegprüfung und `differs`,
`conflict_existing`, `chain_mismatch`, `inferred`, `falling_reading`,
`assumed_date`, `swap_open` (Stand nach einem Tausch ohne Endstand),
`swap_readings` (Tausch aus den Ständen passt nicht ganz: anderes laufendes
Gerät, Stand über dem Endstand, fallender neuer Zähler oder ein Stand ab dem
Tauschtag im Bestand — dann nicht vorbelegt, wie im Einzeldokument). `hint`
`newest`: verschiedene Kennungen, vorgewählt die aus dem jüngsten Dokument,
die anderen in `options`. Gelesen, wo die Auslesung sie hat:
`document_date`, `document_title` (Rechnungskorrektur) und `meter_readings`
(Stände je Zähler einer Rechnung; dieselbe Nummer mit aufeinanderfolgenden
Zeiträumen → Ablesungen desselben Zählers, mit überlappenden → `missing`
`two_registers`). Am Tauschtag entsteht keine Ablesung (die Stände trägt der
Tausch). Ein als geschätzt markiertes Ablesungsfeld (`is_estimated`, laut
Rechnung: `reading_*_estimated`, `meter_readings[].estimated`) legt eine
geschätzte Ablesung an. `basis` am Beginn: `confirmation`, `supply_start`, `invoice`,
`invoice_earlier` (vorgezogen auf die erste Rechnung), `existing`; am Ende
`document`, `successor`; an einer Preiszeile `vat_changed` (gleicher
Nettopreis, anderer Steuersatz laut Rechnung). Rechnungspreise zählen brutto
(netto mit gelesenem Steuersatz umgerechnet wie im Posteingang, auch bestätigt
oder korrigiert — eingegeben in derselben Basis wie gedruckt); stammt eine
Preiszeile nur aus Nettopreisen, trägt sie `net: {vat_pct}`. `core`: Kernfeld — ist eines zweifelhaft, ist
der Eintrag `check` und nicht vorbelegt.

**Übernehmen — `POST /api/inbox/draft/apply`** mit
`{items: [id, …], confirm: {id: [feld, …]}, choose: {id: {feld: option}}, documents?}`.
Ein ausgewählter Eintrag schreibt seine Felder, die neu und nicht zweifelhaft
sind, dazu die Kernfelder (anhaken bestätigt sie), die in `confirm` genannten
und die in `choose` gewählte Option. Eine unbekannte ID, ein unbekanntes Feld
oder eine Option außerhalb der Liste → `400 errors.inbox.proposalStale`, bevor
etwas geschrieben wird; ohne Auswahl `400 errors.inboxDraft.nothingSelected`;
*(3.9.0)* ein Eintrag ohne den Vertragseintrag aus seinem `requires` →
`400 errors.inboxDraft.needs.contract`, ebenfalls bevor etwas geschrieben
wird. Fehlt einer Rechnung beim Übernehmen ihr Vertrag (gescheitert), steht
sie in `failed` mit diesem Code und entsteht nicht; bis 3.7 entstand sie ohne
Vertrag und buchte ihr Ergebnis auf den Vertrag, der damals lief.
Vorher legt der Server eine Sicherung `pre-inbox-…` an (Einstellungen → Daten und Sicherung,
Anlass „vor Haushalt aus Dokumenten“). Antwort: `applied` (je Eintrag `ref`),
`failed` (je Eintrag oder Feld mit `error`, `code`), `created` (`meters`,
`meter_changes`, `contracts`, `rows`, `readings`, `bills`, `booked`,
`gas_factors`, `reminders`), `bills` (für „Rechnung prüfen“: `utility`, `id`,
`meter_id`, `period_from`, `period_to`, `booked`), `missing`, `documents`
(`done`, `filed`, `open`) und `snapshot`. Dokumente, die der Entwurf vollständig
abdeckt, stehen danach auf `done` (Übernommenes in `applied`, Zuordnung
gesetzt, Marken und Kernaussage `gist` neu wie nach `POST /api/inbox/{id}/apply`),
wohl doppelte auf `filed`, wenn ihr Original `done` ist; `duplicate_of`
rechnet die Liste weiter aus dem Inhalt, gespeichert wird es nicht. *(v3.15.0)*
Doppelte bekommen die Zuordnung ihres Originals; `documents` nennt dazu `linked`
und `unlinked` (Dokumente des Entwurfs mit und ohne Stelle).

**Löschen — `DELETE /api/inbox/{id}`.** Der Eintrag und sein PDF. *(v3.15.0)*
Hängt das Dokument irgendwo (gespeicherte Zuordnung, daraus Übernommenes, Beleg an
einem Datensatz), antwortet der Server `409 errors.inbox.linked`, und nichts ist
gelöscht; `detail.links` nennt jede Stelle: `{type, utility?, id, keeps_file, …}`
mit `type` `contract`, `meter`, `bill`, `reading`, `period`, `tenancy_statement`
oder `activity` und Angaben zum Benennen (`provider`, `start`, `end`, `name`,
`period_from`, `period_to`, `date`, `counter`). Mit **`?confirm=1`** löscht er
trotzdem; das PDF bleibt nur, wo `keeps_file` wahr ist (der Datensatz nennt es
selbst als Beleg). Bis v3.14 löschte der Aufruf ein zugeordnetes Dokument ohne
Rückfrage.

**Termin — `POST /api/inbox/{id}/remind`** mit `{date: "JJJJ-MM-TT"}` *(Paket
betrieb)*: ein Termin zum Dokument (Mahnung: „… klären“) am zugeordneten Zähler,
mit der Zuständigen des Vertrags; das Dokument ist danach abgelegt. Antwort wie
die Vorschau. Ohne gültigen Tag `400 errors.reminder.dueRequired`.

#### Ordner — `POST /api/inbox/folder`

*(v3.7.0, Paket betrieb)* Liest `<Datenverzeichnis>/posteingang/` ein (nur
Verwalter, sonst `403 errors.auth.adminOnly`; fehlt der Ordner, wird er
angelegt). Nur Dateien direkt im Ordner, keine versteckten, keine
symbolischen Links; PDF nach Inhalt, bis 10 MB; höchstens 20 je Aufruf, eine
Datei, die jünger als 10 Sekunden ist, wartet. Danach liegt sie in
`posteingang/übernommen/` (auch ein Doppel), eine abgelehnte in
`posteingang/fehler/`. Antwort:

```json
{ "dir": "posteingang", "imported": [{ "name": "Abrechnung.pdf", "id": "inb_…", "moved": "übernommen/Abrechnung.pdf" }],
  "duplicates": [], "failed": [{ "name": "foto.pdf", "reason": "type", "moved": "fehler/foto.pdf" }],
  "skipped": [{ "name": "link.pdf", "reason": "symlink" }], "waiting": 0, "more": false }
```

`reason`: `type` (kein PDF), `size`, `rejected` (mit `code`), `quota` (Speicher
der Belege voll — die Datei bleibt liegen), bei `skipped` `symlink`,
`not_a_file`, `outside`, `unreadable`. `moved` ist `null`, wenn das
Verschieben nicht ging. *(v3.14.0)* Darf die App im Ordner oder in einer
vorhandenen Ablage nicht schreiben (`folder.writable: false` in
`GET /api/inbox`), liest sie nichts ein, auch nicht im Lauf nach einer Anfrage:
Die Listen bleiben leer, die Dateien liegen, und nur dann steht zusätzlich
`"blocked": "not_writable"` in der Antwort.

#### Dokumente — `GET /api/documents`

*(v3.15.0)* Alle Dokumente der Installation, neueste zuerst; der Posteingang ist die Sicht auf die offenen. Jedes steht
einmal in `documents`: `{id, attachment_id, inbox_id, title, label, file_name, type, photo, mime, size, added, date,
provider, utilities, status, links, unlinked_reason}`.

- `title` ist der lesbare Name in der Sprache der Anfrage: Art, Anbieter und Datum des Dokuments, ohne Auslese Art und
  Eingangsdatum; ein von Hand vergebener Name (`label`) geht vor. Der Dateiname steht in `file_name`.
- `links` nennt jede Stelle wie `detail.links` beim Löschen; `taken_over: true` heißt, der Datensatz oder ein Wert darin
  ist aus dem Dokument entstanden. Dort lässt es sich nicht lösen (`400 errors.document.takenOver`). Ohne Stelle sagt `unlinked_reason`, warum: die Art des
  gelöschten Datensatzes (`bill`, `contract`, …), `detached` (dort gelöst) oder der Zustand aus dem Haushalt aus Dokumenten (`duplicate`,
  `no_utility`, `no_meter`, `meter_choice`, `no_start`, `nothing`).
- `status`: `open` (liegt im Posteingang), `filed`, `done` oder `null` (nie im Posteingang).
- `targets` zählt Verträge (auch beendete), Zähler und Rechnungen auf, an die sich ein Dokument hängen lässt.

**Name — `PATCH /api/documents/{id}`** mit `{label}` (höchstens 120 Zeichen). **Stellen —**
`POST` und `DELETE /api/documents/{id}/links/{type}/{u}/{target}` mit `type` `contract`, `bill` oder `meter`. Vertrag und
Rechnung nennen die Datei danach selbst als Beleg. Der Zähler steht in der Zuordnung des Dokuments und lässt sich nur
setzen, solange dort keiner steht (sonst `400 errors.document.notLinkable`). Ein gelöster Vertrag oder Zähler gilt als
Wahl der Person. Gibt es das Ziel nicht, `404`. Antwort: das Dokument wie in der Liste. Gelöscht wird über den
Posteingang bzw. die Belege.

#### Akte — `GET /api/utility/{u}/dossier`

*(v3.7.0, Paket betrieb)* `?meter_id=` oder `?contract_id=` (sonst `400
errors.dossier.scope`; unbekannt → `404`). `items`, neueste zuerst:

| `kind` | Was | Felder |
|---|---|---|
| `inbox` | erledigtes oder abgelegtes Dokument des Posteingangs, dem Zähler bzw. Vertrag zugeordnet | `type` (Dokumentart), `inbox_id`, `status`, `gist`, `bill_id` (wenn daraus eine Rechnung wurde) |
| `bill` | Versorgerrechnung | `type` (`annual`, `final`, `interim`), `bill_id`, `period_from`, `period_to`, `result_eur`, `amount_eur`, `attachment_ids` |
| `receipt` | Beleg am Vertrag | `contract_id`, `provider` |
| `photo` | Foto einer Ablesung (nur beim Zähler) | `counter` |

Jeder Eintrag hat `date` (Stichtag des Dokuments, sonst Eingang), `title` und
`attachment_id` (oder `null`). Ein PDF steht nur einmal.

#### `GET /api/inbox/cloud` · `PATCH /api/inbox/cloud` *(v3.7.0)*

Auslesen in der Cloud für den Posteingang: ein Opt-in, aus, bis es jemand
einschaltet, der die Installation verwaltet
([Anleitung](../anleitungen/posteingang.md#in-der-cloud-auslesen)). Die
Texterkennung bleibt im Heimnetz; dies ist ein eigener Weg. `GET` liefert
den Stand, **nie den Schlüssel**:

```json
{ "success": true, "data": {
  "enabled": false, "provider": "anthropic", "endpoint": "", "model": "",
  "timeout_s": 120, "has_key": false, "keys": { "anthropic": false, "openai": false }, "ready": false,
  "active": false,
  "preset": "anthropic", "experimental": true,
  "presets": [
    { "id": "anthropic", "provider": "anthropic", "endpoint": null, "label": "Claude (Anthropic)", "host": "api.anthropic.com", "has_key": false },
    { "id": "mistral", "provider": "openai", "endpoint": "https://api.mistral.ai/v1", "label": "Mistral", "host": "api.mistral.ai", "has_key": false },
    { "id": "custom", "provider": "openai", "endpoint": null, "label": null, "host": "", "has_key": false } ],
  "providers": [
    { "id": "anthropic", "label": "Claude (Anthropic)", "destination": "api.anthropic.com",
      "notice": "Das Dokument geht als PDF an …", "sends": "pdf", "default_model": "claude-opus-5-5" },
    { "id": "openai", "label": "OpenAI-kompatibler Dienst", "destination": "",
      "notice": "Der Text des Dokuments geht an …", "sends": "text", "default_model": "" } ] } }
```

(`presets` gekürzt; vollständig: `anthropic`, `openai`, `mistral`, `openrouter`,
`gemini`, `custom`.) `notice` ist der Hinweis, den der Posteingang vor jedem
Auslesen zeigt (in der Sprache der Anfrage), `destination` der Host, an den das
Dokument geht, `sends` was hinausgeht (`pdf` oder `text`). `ready` heißt: Der
Dienst könnte senden — eingeschaltet **und** mit Schlüssel. Nach dem Einspielen
einer Sicherung auf einem anderen Server ist `enabled` wahr, `ready` nicht.
`active` heißt: bereit **und** im Umschalter der Karte „Auslesen“ gewählt
(`inbox_provider`) — dann geht wirklich etwas hinaus. *(Karte „Auslesen“,
additiv)* `preset` ist die Voreinstellung, die zu Anbieter und Adresse passt
(sonst `custom`), `presets[].has_key`, ob für dieses Ziel ein Schlüssel liegt —
beim OpenAI-kompatiblen Weg gehört er zum Host. `experimental`: Alle Cloud-Wege
sind noch nicht mit echten Rückmeldungen geprüft; `GET /api/inbox` meldet es
ebenso (`provider.experimental`).

`PATCH` nimmt dieselben Felder (`enabled`, `provider`, `endpoint`, `model`,
`timeout_s`), alle optional, dazu `api_key` (neuer Schlüssel; leer = behalten)
und `clear_key` (`true` = den des Anbieters, sonst die Kennung eines Anbieters;
die Auswahl bleibt). *(Karte „Auslesen“, additiv)* `preset` setzt Anbieter und
Adresse aus der Voreinstellung; `select: true` lässt den Dienst auslesen, sobald
er bereit ist, `select: false` lässt `inbox_provider`, wie es ist. Antwort wie
`GET`. Eingeschaltet wird nur ein vollständiger Anschluss. Wird er dadurch
bereit, setzt der Server ohne `select` `inbox_provider` auf den Anbieter, beim
Ausschalten zurück auf `local`; wer bei bereiter Cloud „Lokal“ gewählt hat,
behält das. Über `PATCH /api/settings` nimmt `inbox_provider`
einen Cloud-Dienst nur an, solange er bereit ist, sonst `400`
(`errors.inboxCloud.off` als Text). Nur Verwalter, sonst `403`
`errors.auth.adminOnly` — ebenso für die Schlüssel `inbox_*` über
`PATCH /api/settings`.

| Status | `code` | Wann |
|---|---|---|
| `400` | `errors.inboxCloud.noKey` | einschalten ohne Schlüssel |
| `400` | `errors.inboxCloud.noEndpoint`, `errors.inboxCloud.noModel` | OpenAI-kompatibel ohne Adresse bzw. Modell |
| `400` | `errors.inboxCloud.httpsOnly` | Adresse nicht `https://` oder mit Zugangsdaten |
| `400` | `errors.inboxCloud.notPublic` | Adresse oder Name im Heimnetz (`192.168.…`, `nas.local`, `fritz.box`, ein Name ohne Punkt) |
| `400` | `errors.inboxCloud.keyFormat` | Schlüssel nicht 8–500 druckbare Zeichen ohne Leerzeichen |

**Beim Auslesen** (über den Posteingang) melden die Anschlüsse: `400`
`errors.inboxCloud.off` bzw. `noKey` (nicht eingeschaltet), `notPublic` (eine
aufgelöste Adresse ist nicht öffentlich), `notPdf`, `emptyDocument`; `413`
`tooLarge` bzw. `tooLargeLimits`; `422` `refusal` (das Modell lehnt ab); `429`
`rateLimited` mit `Retry-After`; `502` `unauthorized` (der Dienst lehnt den
Schlüssel ab — bewusst nicht `401`, das hieße in der Oberfläche „neu
anmelden“), `redirect`, `unreachable`, `badAnswer`, `truncated`, `rejected`;
`503` `overloaded` mit `Retry-After`; `504` `timeout`. Was jeder Anbieter
sieht und wie die Verbindung geprüft wird:
[Sicherheit](../betrieb/sicherheit.md#auslesen-in-der-cloud-v370).

#### `GET /api/inbox/cloud/models` · `GET /api/inbox/local/check` *(v3.7.0, Karte „Auslesen“)*

Beide nur für Verwalter (sonst `403` `errors.auth.adminOnly`), beide ohne
Dokument.

**`GET /api/inbox/cloud/models`** — die Modelle des eingerichteten Cloud-Diensts
(gespeicherter Anbieter, Adresse und Schlüssel; der Schlüssel bleibt auf dem
Server). OpenAI-kompatibel `GET <basis>/models` mit `Authorization: Bearer`,
Claude `GET https://api.anthropic.com/v1/models?limit=1000` mit `x-api-key` und
`anthropic-version`. Dieselben Regeln wie beim Auslesen (nur HTTPS, nie das
Heimnetz, geprüfte Adresse, keine Weiterleitung) und dieselben Fehler
(`noKey`, `noEndpoint`, `notPublic`, `unauthorized`, `redirect` …). Nur
Kennungen, die als `inbox_cloud_model` gespeichert werden dürfen, höchstens
1000, in der Reihenfolge des Diensts:

```json
{ "success": true, "data": { "provider": "openai", "preset": "mistral",
  "models": [ { "id": "test-model-a", "label": "" }, { "id": "vendor/test-model-b", "label": "Test Model B" } ] } }
```

**`GET /api/inbox/local/check?endpoint=…&api=ollama|openai`** — „Verbindung
prüfen“ für den eigenen Dienst (ohne Parameter die gespeicherten
`ocr_endpoint`/`ocr_api`): Ollama `GET /api/tags`, OpenAI-kompatibel
`GET /v1/models`, nur im Heimnetz wie die Texterkennung. Antwort
`{ host, api, models: ["qwen3.8:latest", …], model, model_found }` — `model` ist
`inbox_model`, `model_found` sagt, ob es dabei ist (auch mit `:latest`). Fehler
wie bei der Texterkennung: `400` `errors.ocr.off`, `errors.ocr.notLocal`,
`errors.ocr.unreachable`, `errors.ocr.timeout`, `errors.ocr.badAnswer`.

### `POST /api/ingest` *(F1009, v1.9.0 — Home Assistant)*

Idempotenter Push-Eingang für externe Datenlieferanten. **Upsert pro
(Zähler, Datum):** ein erneuter Push am selben Tag aktualisiert den Wert,
statt eine zweite Ablesung anzulegen.

```jsonc
// Header (nur falls ein Token gesetzt ist): Authorization: Bearer <token>
{
  "utility": "strom",
  "meter":   "stromzaehler_haus",  // external_id-Alias ODER interne Meter-ID
  "value":   12345.6,              // alias: "counter"
  "date":    "2026-06-02"          // optional, Default heute; ISO-Stempel wird gekürzt
}
```

Antwort `201` (neu) bzw. `200` (aktualisiert) mit
`{ status: "created"|"updated", utility, meter_id, date, counter, reading_id,
suspect }` — `suspect` seit v2.6.0: Ist der Wert kleiner als der vorige Stand
desselben Geräts, wird er gespeichert, aber als Verdacht markiert
(`suspect: true`, dazu `previous: {date, counter}`) und zählt erst nach
Bestätigung in der Oberfläche. Ein Überlauf mit gepflegter Stellenzahl
(`digits`) ist kein Verdacht. Ein Push lehnt deshalb nichts ab, was vorher
angenommen wurde.
Fehler: `401` (Token nötig/falsch; seit v2.6.0 mit eingeschalteter Anmeldung
auch ohne gesetzten Token: `errors.ingest.tokenRequiredWithLogin`), `400`
(unbekannte Utility/Zähler, kein Zahlenwert, kein gültiges Kalenderdatum,
Delivery-Utility Heizöl/Pellets; seit v3.1.0 ein Zähler mit Verbrauch je
Zeitraum: `errors.ingest.periodMeter` — er nimmt keine Stände an).

Liegt das Datum vor dem Einbau des **ersten** Geräts, wird dieses seit v2.5.3
zurückdatiert statt die Ablesung abzulehnen (typisch beim Nachtragen älterer
Stände nach einer Neuinstallation). Ein Datum in einer Lücke zwischen zwei
Geräten bleibt ein `400`.

#### Zeitstempel und Viertelstunden *(v3.3.0)*

Optional `timestamp` — der Zeitpunkt, zu dem der Stand galt, als ISO 8601
**mit Zeitzone**: `JJJJ-MM-TTTHH:MM[:SS[.ffffff]]` und dahinter `Z`,
`±HH:MM` oder `±HHMM`, so wie Home Assistant `now().isoformat()` schreibt.
Anderes → `400` `errors.ingest.timestampFormat`. Ohne `date` gilt der Tag des
Zeitstempels in der Zeitzone der Installation. Die Ablesung des Tages bleibt,
wie sie war: ein Stand je Zähler und Tag, der letzte Push gewinnt.

```json
{ "utility": "strom", "meter": "stromzaehler_haus", "value": 12345.6,
  "timestamp": "2026-10-12T14:37:00+02:00" }
```

Aus zwei Ständen mit Zeitstempel entsteht Verbrauch je Viertelstunde: Die
Differenz verteilt sich nach Zeitanteil auf die Viertelstunden dazwischen.

```text
Stand 12.345,0 um 14:07, Stand 12.345,6 um 14:37  →  0,6 kWh in 30 Minuten
14:00–14:15   8 Minuten  → 0,16 kWh   zum Anteil vor 14:07 dazu
14:15–14:30  15 Minuten  → 0,30 kWh
14:30–14:45   7 Minuten  → 0,14 kWh   den Rest bringt der nächste Stand
```

Nichts verteilt wird beim ersten Stand mit Zeitstempel, bei einem Zeitpunkt
gleich oder vor dem vorigen (der vorige bleibt Bezug), bei einem Rückgang und
bei einer Lücke über sechs Stunden — in den beiden letzten Fällen ist der neue
Stand der neue Anfang.
Ein Stand unter Verdacht (`suspect: true`) zählt gar nicht. *(v3.14.0)* Ein
Rückgang auf demselben Gerät ist auch am selben Tag ein Verdacht (siehe
[`is_suspect`](#ablesungen-is_suspect-source-v260-additiv)); er wird nie Bezug,
der nächste richtige Stand verteilt nur seinen eigenen Verbrauch. Bis v3.13 wurde
ein Rückgang am selben Tag Bezug: Aus 1.000, 990 und 1.001 kWh wurden 11 kWh in
einer Viertelstunde statt 1 kWh in einer halben Stunde. Neuer Anfang ist ein
Rückgang, der kein Verdacht ist: nach einem Zählertausch oder Überlauf, oder wenn
der Bezug von einem anderen Tag und älter als sechs Stunden ist und die
Ablesungen keinen Rückgang zeigen. Nach einem **Zählertausch**
beginnen die Viertelstunden auch dann neu, wenn das neue Gerät höher startet. Mit `timestamp`
trägt die Antwort zusätzlich `intervals`, die Zahl der berührten
Viertelstunden (`0`, wenn nichts verteilt wurde); bei Verdacht fehlt das Feld.

```json
{ "status": "updated", "utility": "strom", "meter_id": "m_strom_main",
  "date": "2026-10-12", "counter": 12345.6, "reading_id": "20261012-1a2b3c4d",
  "suspect": false, "intervals": 3 }
```

Für ein Profil je Viertelstunde muss der Stand mindestens alle 15 Minuten
kommen — in Home Assistant eine Automatisierung mit `time_pattern` und
`minutes: "/15"`. Der REST-Command der Vorlage schickt `timestamp` seit v3.3.0
mit; ihre Automatisierung sendet aber einmal am Tag (seit v3.15.0 um 0:00, bis dahin 23:55), und über mehr als
sechs Stunden verteilt sich nichts
([Home Assistant](../anleitungen/home-assistant.md)). Stände im Abstand bis
sechs Stunden verteilen sich gleichmäßig über ihren Abstand.

#### Stand um Mitternacht: `"day": "midnight"` *(v3.15.0)*

Die App liest den Stand eines Tags D als Stand zu **Beginn** von D (0 Uhr), wie die Abrechnung. Ein Push um 23:55 mit
`date` = D legte bis 3.14 den Stand vom Ende des Tags auf D; jeder Monat bekam so den Ersten des Folgemonats. Mit dem
optionalen Feld `day` und dem Wert `"midnight"` entscheidet der Zeitstempel:

<!-- doc-claim: ingest-midnight -->
- `timestamp` ist dann Pflicht, sonst `400` `errors.ingest.dayNeedsTimestamp`; ein anderer Wert als `"midnight"` ist `400`
  `errors.common.valueInvalid`. **`date` gewinnt nicht** (es darf mitkommen, damit ältere Versionen der App den Push wie
  bisher lesen).
- Nur im **Fenster von 22:00 bis vor 02:00 Ortszeit** (Zeitzone der Installation) wird der Wert zum Stand eines Tags: ab
  22:00 zum Stand des Folgetags, bis 01:59 zu dem des eigenen Tags. Gezählt wird auf der Uhr; an den Tagen der Zeitumstellung
  liegt 02:00 bis 02:59 immer außerhalb.
- Es gewinnt der Push, der **Mitternacht am nächsten** liegt; bei Gleichstand der spätere (00:05 gegen 23:55), in derselben
  Minute der neue. Die Reihenfolge der Ankunft spielt keine Rolle. Die Ablesung trägt die Uhrzeit des Werts als
  [`time_of_day`](#ablesungen-time_of_day-v3150) (`HH:MM`). Ein Stand ohne Uhrzeit (von Hand, aus einer Datei) weicht dem
  Push wie beim Upsert je Tag.
- Antwort wie oben, dazu `time_of_day`. Ein Push im Fenster, der verliert: `status` **`kept`** (`200`, `date`, `reading_id`
  und `counter` des gespeicherten Stands). Ein Push **außerhalb** des Fensters legt keine Ablesung an und füttert nur die
  Viertelstunden: `status` **`outside_window`** (`200`, `date` und `reading_id` `null`). Verdachtsprüfung und Viertelstunden
  wie bei jedem Push; verglichen wird mit dem Stand vor dem Tag, nicht mit dem Stand desselben Tags, den der Push ersetzen
  kann (der ist vielleicht später gemessen). Im Stapel zählen `kept` und `outside_window` mit (additiv).
- Ein Push vor Mitternacht legt den Stand des Folgetags an; bis 0 Uhr ist er vorgemerkt (`is_future`), danach zählt er. Kommt
  nach Mitternacht kein näherer Push, nimmt der nächste Push desselben Zählers den Merker zurück.
<!-- /doc-claim -->

```json
{ "utility": "strom", "meter": "stromzaehler_haus", "value": 12345.6,
  "timestamp": "2026-12-01T00:00:00+01:00", "date": "2026-12-01", "day": "midnight" }
```

Ohne `day` bleibt alles wie bisher, auch für Vorlagen ab v3.3.0 mit `timestamp`. **Die Geschichte bleibt unverändert:**
Stände aus der Zeit davor tragen keine Uhrzeit, und die App verschiebt sie nicht. Die Vorlage der App schickt seit v3.15.0
um 0:00 mit `date` = heute und `"day": "midnight"` ([Home Assistant](../anleitungen/home-assistant.md)).

#### Stapel *(v3.1.0)*

Mehrere Stände in einer Anfrage — zum Nachliefern nach einem Ausfall von Home
Assistant oder aus Node-RED, ioBroker und openHAB
([Andere Systeme](../anleitungen/andere-systeme.md)). Der Body ist eine
**Liste** von Einzelobjekten oder ein Objekt `{"readings": [...]}`; Token wie
beim Einzel-Push.

```json
{ "readings": [
  { "utility": "strom", "meter": "stromzaehler_haus", "value": 48190.2, "date": "2026-10-05" },
  { "utility": "strom", "meter": "stromzaehler_haus", "value": 48201.7, "date": "2026-10-06" },
  { "utility": "gas",   "meter": "gaszaehler_garten", "value": 9876.5,  "date": "2026-10-06" }
] }
```

- Höchstens **500** Einträge, sonst `400` mit `code` `errors.ingest.tooMany`.
  Eine leere Liste unter `readings` oder etwas anderes als eine Liste →
  `400` `errors.ingest.bodyInvalid`. In beiden Fällen wird nichts gespeichert.
- Jeder Eintrag wird wie ein Einzel-Push behandelt: gleiche Prüfungen, Upsert je
  Zähler und Tag, gleiche Antwortfelder. Ein fehlerhafter Eintrag hält die
  anderen nicht auf.
- Verarbeitet wird nach Verbrauchsart, Zähler und Datum, seit v3.3.0 am
  selben Tag nach `timestamp` (für die Reihenfolge zählt bei einem Eintrag
  ohne `date` das Datum am Anfang seines Zeitstempels). So sieht die Verdachtsprüfung frühere Stände
  desselben Stapels, und die Viertelstunden entstehen in der richtigen
  Reihenfolge. Jede Datendatei wird einmal geschrieben.
- Antwort **`200` auch bei Teilfehlern**, die Ergebnisse in Eingabereihenfolge:

```json
{ "success": true, "data": {
  "results": [
    { "index": 0, "status": "created", "utility": "strom", "meter_id": "m_strom_main",
      "date": "2026-10-05", "counter": 48190.2, "reading_id": "20261005-1a2b3c4d", "suspect": false },
    { "index": 1, "status": "created", "utility": "strom", "meter_id": "m_strom_main",
      "date": "2026-10-06", "counter": 48201.7, "reading_id": "20261006-5e6f7a8b", "suspect": false },
    { "index": 2, "status": "error", "code": "errors.ingest.meterNotFound",
      "error": "gas: kein Zähler für „gaszaehler_garten“ gefunden (weder als Alias noch als ID)" }
  ],
  "created": 2, "updated": 0, "failed": 1 } }
```

`status` ist `created`, `updated` oder `error`; ein Fehler trägt `code` (stabil)
und `error` (Text in der Sprache der Anfrage) — etwa `errors.ingest.periodMeter`
für einen Eintrag an einen Zähler mit Verbrauch je Zeitraum (v3.1.0). **Wer nachliefert, prüft
`failed`** — der HTTP-Status allein sagt nur, dass der Stapel angekommen ist. *(v3.14.0)* Solange ein
Beispielhaushalt geladen ist, heißt `status` `held` (zurückgestellt für das eigene Haus, ein einzelner Stand
antwortet `202`), dazu die Zahl `held`; siehe [Beispielhaushalte](#beispielhaushalte-v320).

Home Assistant: `rest_command` mit `response_variable` (die Antwort steht dann
unter `content`):

```yaml
rest_command:
  energietracker_batch:
    url: "http://192.168.178.10:8080/api.php/api/ingest"
    method: POST
    headers:
      Authorization: !secret energietracker_auth
    content_type: "application/json"
    payload: "{{ readings | tojson }}"

# in einer Automatisierung oder einem Skript:
actions:
  - action: rest_command.energietracker_batch
    data:
      readings: "{{ stapel }}"        # Liste von {utility, meter, value, date}
    response_variable: antwort
  - if:
      - condition: template
        value_template: "{{ antwort.status != 200 or antwort.content.data.failed > 0 }}"
    then:
      - action: persistent_notification.create
        data:
          title: "Energietracker"
          message: >-
            {% if antwort.status != 200 %}HTTP {{ antwort.status }}: {{ antwort.content.code | default('') }}
            {% else %}Abgelehnt: {{ antwort.content.data.results | selectattr('status', 'eq', 'error')
            | map(attribute='code') | join(', ') }}{% endif %}
```

Node-RED: ein Funktionsknoten hinter dem `http request`-Knoten (Rückgabe „a
parsed JSON object“):

```js
const d = msg.payload && msg.payload.data;
if (msg.statusCode !== 200 || !d) {
  node.error(`Energietracker: HTTP ${msg.statusCode} ${(msg.payload && msg.payload.code) || ''}`, msg);
  return null;
}
if (d.failed > 0) {
  const bad = d.results.filter(r => r.status === 'error').map(r => `#${r.index} ${r.code}`);
  node.warn(`Energietracker: ${d.failed} abgelehnt – ${bad.join(', ')}`);
}
return msg;
```

Ein einzelnes Objekt im Body verhält sich wie bisher (`201`/`200`).

> **Vorlage für Home Assistant:** `| float` **ohne** Ersatzwert und vor dem
> Push `has_value(…)` prüfen — siehe [`docs/HOME-ASSISTANT.md`](../anleitungen/home-assistant.md).
> `float(0)` aus Vorlagen bis v2.5.2 buchte bei nicht verfügbarem Sensor einen
> Zählerstand 0.

### `GET|POST|DELETE /api/auth/token` *(F1009)*

Verwaltung des **opt-in**-Tokens für den Push-Endpunkt. Er schützt **nur**
`/api/ingest`: Ohne Token nimmt der Ingest Werte ohne Kopfzeile an; sobald ein
Token existiert, verlangt er `Authorization: Bearer <token>`. Den Rest der API
schützt die Anmeldung (s. o.), nicht dieser Token. Der Token wird nur als
SHA-256-Hash in `data/auth.json` gespeichert und beim Erzeugen **einmalig** im
Klartext zurückgegeben. Seit v2.6.0 nennt `GET` zusätzlich `last_used_at`
(auf die Stunde genau) — hilfreich bei der Frage „kommt überhaupt etwas an?".
<!-- doc-claim: ha-read -->
*(v3.14.0)* `GET` nennt dazu `last_read_at` (wann Home Assistant zuletzt `GET /api/summary` oder `GET /api/todo` gelesen
hat, erkannt an einer Kennung `User-Agent`, die mit `HomeAssistant/` beginnt, höchstens stündlich gemerkt in
`data/ha_read.json`, nicht in der Sicherung) und `connected`: **Ein Token ist angelegt oder Home Assistant hat in den
letzten 7 Tagen gelesen.** Die Zeile in Verbindungen, die Liste „Erste Schritte“ und der Hauszustand
(`household_state.connections`) nutzen diese eine Regel; eine Integration, die ohne Token liest (offener Modus, App für
Home Assistant), gilt so als eingerichtet.

### KI-Schnittstelle (MCP) *(v3.12.0)*

`POST /api/mcp` spricht das Model Context Protocol: JSON-RPC 2.0 über
Streamable HTTP, eine Nachricht je Anfrage, Antwort immer `application/json`
(kein SSE), ohne Sitzung (kein `Mcp-Session-Id`). Fassungen: `2026-07-28`
(Fassung je Anfrage in `params._meta["io.modelcontextprotocol/protocolVersion"]`
und in der Kopfzeile `MCP-Protocol-Version`, `server/discover`, jedes Ergebnis
mit `resultType: "complete"`) sowie `2025-11-25`, `2025-06-18` und
`2025-03-26` mit `initialize`; ohne Kopfzeile und ohne `_meta` gilt
`2025-03-26`. Ein Schlüssel mit Bereich `mcp` sieht in `tools/list` nur die
lesenden Werkzeuge.

#### Fassungen und Kopfzeilen

- **2026-07-28:** Jede Anfrage trägt in `_meta` die Fassung
  (`io.modelcontextprotocol/protocolVersion`) und die Fähigkeiten des Clients
  (`io.modelcontextprotocol/clientCapabilities`), dazu die Kopfzeilen
  `MCP-Protocol-Version` (gleich der Fassung in `_meta`) und `Mcp-Method`
  (gleich `method`). `tools/call` und `prompts/get` schicken außerdem
  `Mcp-Name` mit `params.name`, `resources/read` mit `params.uri`. Ein Wert,
  der kein schlichtes ASCII ist (Umlaute, Leerraum am Rand), kommt als
  `=?base64?…?=` (UTF-8 in Base64); der Server dekodiert ihn vor dem
  Vergleich. Fehlt eine dieser Kopfzeilen, passt sie nicht zum Körper oder
  enthält sie unzulässige Zeichen: `400` mit `-32020`
  (`errors.mcp.headerMissing`, `errors.mcp.headerMismatch` bzw.
  `errors.mcp.headerInvalid`; `data.header` nennt die Kopfzeile, nie ihren
  Wert). `initialize` und `ping` gibt es in dieser Fassung nicht mehr (`404`,
  `-32601`).
- **Ältere Fassungen:** `initialize` antwortet mit der Fassung des Clients,
  wenn der Server sie kennt (`2025-11-25`, `2025-06-18`, `2025-03-26`), sonst
  mit `2025-11-25`. Danach nennt die Kopfzeile `MCP-Protocol-Version` die
  Fassung. `Mcp-Method` und `Mcp-Name` sind dort freiwillig; kommen sie, gilt
  dieselbe Prüfung.
- **Stapel** *(v3.13.0)*: Nur die Fassung `2025-03-26` kennt JSON-RPC-Stapel
  (ein Array von Nachrichten im Körper; die Fassung verlangt, dass ein Server sie
  annimmt, `2025-06-18` hat sie entfernt). Mit dieser Kopfzeile oder ohne
  Kopfzeile beantwortet der Server bis zu **20** Nachrichten einzeln und in
  derselben Reihenfolge als Array; Benachrichtigungen bekommen keine Antwort, nur
  Benachrichtigungen ergeben `202` ohne Körper. `initialize` gehört nie in einen
  Stapel (`errors.mcp.batchInitialize` an dieser Stelle der Antwort), ebenso
  wenig eine Nachricht einer anderen Fassung. Jede Nachricht zählt in der
  Ratenbegrenzung und im Zugriffsprotokoll wie eine eigene Anfrage. Mit einer
  späteren Fassung bleibt ein Stapel `400` mit `-32600` (`errors.mcp.batch`).
- Nennt die Kopfzeile `2026-07-28`, fehlt aber die Fassung in `_meta`: `400`,
  `-32020`. Eine unbekannte Fassung (Kopfzeile oder `_meta`): `400`, `-32022`
  mit `data.supported` und `data.requested`.
- **Zwischenspeichern** (nur 2026-07-28): `server/discover`, `tools/list`,
  `prompts/list` und `resources/templates/list` tragen `ttlMs: 300000`
  (5 Minuten), `resources/list` `ttlMs: 60000` und `resources/read`
  `ttlMs: 0` (sofort veraltet; eine Ressource kann eigene Werte mitbringen),
  immer mit `cacheScope: "private"`: Jede Antwort hängt am Schlüssel und darf
  nicht über Schlüssel hinweg zwischengespeichert werden.

Geprüft wird vor der Nachricht, in dieser Reihenfolge:

| Prüfung | Antwort |
|---|---|
| ausgeschaltet (`mcp_enabled`) oder `ET_MCP=off` | `403`, `errors.mcp.disabled` bzw. `errors.mcp.lockedByEnv` |
| `Origin` gesetzt und nicht die eigene Adresse | `403`, `errors.mcp.origin`. Webseiten im Browser haben keinen Zugriff (keine Erlaubnisliste, kein CORS); eine fremde Webseite weist schon der CSRF-Schutz davor ab. Programme wie VS Code oder LM Studio senden keinen `Origin` |
| Adresse nach falschen Schlüsseln gesperrt | `429`, `errors.mcp.keyLocked`, `Retry-After` |
| kein Schlüssel | `401`, `errors.mcp.keyRequired`, `WWW-Authenticate: Bearer realm="energietracker"` |
| unbekannter Schlüssel | `401`, `errors.mcp.keyRequired`, `WWW-Authenticate: Bearer realm="energietracker", error="invalid_token"`; ein Fehlversuch der Adresse |
| Schlüssel ohne KI-Bereich (`read`, `admin`, `calendar`, `inbox`) | `403`, `errors.mcp.keyScope`, `WWW-Authenticate` mit `error="insufficient_scope", scope="mcp"` |
| mehr Anfragen, als der Schlüssel darf | `429`, `errors.mcp.rateLimited`, `Retry-After` |
| Körper über 1 MB | `413` |

Der Schlüssel gilt nur in der Kopfzeile `Authorization`; einer in der Adresse
(`?token=…`) zählt nicht.

#### Ratenbegrenzung

Feste Grenzen je Schlüssel, ohne Einstellung. Ein Fenster beginnt mit der
ersten Anfrage nach dem Ende des vorigen; abgewiesene Anfragen zählen nicht
mit. Die Antwort ist `429` mit `-31005`, `data.retry_after` und der Kopfzeile
`Retry-After` (Sekunden bis zum Ende des Fensters).

| Topf | Grenze |
|---|---|
| jede Anfrage an `/api/mcp` | 120 je Minute |
| `tools/call` mit einem lesenden Werkzeug | 60 je Minute |
| `propose_*` und `read_document` | 30 je Stunde |
| `apply_proposal` | 30 je Stunde |
| `POST /api/inbox` mit einem KI-Schlüssel | 30 je Stunde |

`cancel_proposal` zählt im Topf der lesenden Werkzeuge: Verwerfen ändert nichts am
Haushalt und geht auch, wenn der Topf der Vorschläge voll ist.

Falsche Schlüssel: Nach 20 unbekannten Schlüsseln innerhalb von 10 Minuten
ist die Adresse für 5 Minuten gesperrt (hinter einem Proxy aus
`ET_TRUSTED_PROXIES` zählt die aus `X-Forwarded-For`). Jede Anfrage an
`/api/mcp` von dort bekommt dann `429` `errors.mcp.keyLocked`, auch mit einem
gültigen Schlüssel. Eine Anfrage ganz ohne Schlüssel zählt nicht als
Fehlversuch. Zurückgesetzt wird die Zählung nur von einem Schlüssel mit KI-Bereich
(`mcp`, `mcp_write`); ein anderer gültiger Schlüssel (`403`) ändert sie nicht
*(v3.12.0)*.

#### Zugriffsprotokoll

`GET /api/mcp/journal` (nur Verwalter) liefert die jüngsten Einträge, neueste
zuerst; `?limit=` von 1 bis 500, Standard 100.

```jsonc
[{ "at": "2026-11-03T10:15:00+01:00", "key_id": "k_1a2b3c4d", "key_name": "KI am Laptop",
   "client": { "name": "Beispiel-Client", "version": "1.2" }, "method": "tools/call",
   "name": "list_meters", "result": "ok", "status": 200, "version": "2026-07-28", "ms": 12 }]
```

`result` ist `ok`, `tool_error` (fachlicher Fehler eines Werkzeugs), `error`
(Protokollfehler), `denied` (Ursprung, Schlüssel, Bereich), `rate_limited` oder
*(v3.13.0)* `undone` (keine Anfrage der KI: eine ihrer Übernahmen wurde im Verlauf der
App zurückgenommen, `method: "app/undo"`, `name: "apply_proposal"`, Schlüsselname der
KI); `code` nennt dann den Fehlercode (`errors.*`), ein
unerwarteter Fehler dazu `error_id`. Felder ohne Wert fehlen. Das Protokoll
enthält nie Argumente, Inhalte, Zählerstände, Dokumenttexte oder Schlüssel;
der Name des Clients ist dessen Selbstauskunft, bereinigt. Anfragen einer
gesperrten Adresse stehen nicht darin, nur der Versuch, der die Sperre
auslöst. Gespeichert in `data/mcp/journal.jsonl`: Ab 1 MB wird die Datei zu
`journal.1.jsonl` (die vorige fällt weg), Einträge älter als 90 Tage fallen
weg. Nicht in der Sicherung; ausgeschaltet entsteht nichts.

Fehler kommen als JSON-RPC-Fehler `{jsonrpc, id, error: {code, message, data: {code, …}}}`:
`message` übersetzt (Deutsch bei deutscher Installation, sonst Englisch),
`data.code` der stabile Schlüssel `errors.mcp.*`.

| `error.code` | HTTP | Bedeutung |
|---|---|---|
| `-32700` | 400 | kein JSON |
| `-32600` | 400 | keine gültige JSON-RPC-Nachricht; ein Stapel (Array) außerhalb der Fassung 2025-03-26 (`errors.mcp.batch`), ein leerer oder einer mit mehr als 20 Nachrichten (`errors.mcp.batchTooLarge`) |
| `-32601` | 404 bei 2026-07-28, sonst 200 | unbekannte Methode (bei 2026-07-28 auch `initialize` und `ping`) |
| `-32602` | 200; 400 bei fehlender Pflichtangabe in `_meta` | ungültige Parameter, unbekanntes Werkzeug, unbekannter Prompt, unbekannte Ressource |
| `-32603` | 500 | unerwarteter Fehler, nur mit `data.error_id` (Einzelheiten im Server-Log) |
| `-32020` | 400 | Kopfzeile `MCP-Protocol-Version`, `Mcp-Method` oder `Mcp-Name` fehlt, passt nicht zum Körper oder enthält unzulässige Zeichen; `data.header` |
| `-32022` | 400 | Fassung nicht unterstützt; `data.supported`, `data.requested` |
| `-31001` | 403 | ausgeschaltet oder per `ET_MCP` gesperrt |
| `-31002` | 401 | kein gültiger Schlüssel |
| `-31003` | 403 | fremder Ursprung, Schlüssel ohne KI-Bereich |
| `-31004` | 403 | das Werkzeug braucht `mcp_write` (`WWW-Authenticate` mit `scope="mcp_write"`) |
| `-31005` | 429 | zu viele Anfragen (`errors.mcp.rateLimited`) oder Adresse gesperrt (`errors.mcp.keyLocked`); `data.retry_after`, Kopfzeile `Retry-After` |
| `-31006` | 413 | Körper über 1 MB (ohne Längenangabe) |

Die eigenen Codes liegen außerhalb des Bereichs, den JSON-RPC und MCP für sich
reservieren (`-32768` bis `-32000`). Fachliche Fehler eines Werkzeugs
(unbekannter Zähler, Eingabe passt nicht zum Schema) sind kein Protokollfehler,
sondern ein Ergebnis mit `isError: true`: Text für das Modell und
`structuredContent.error` `{code, message}`, bei Schemafehlern dazu `errors`
`[{path, rule, expected}]`. Jede Zahl trägt ihre Herkunft als Zahl-Objekt
`{value, unit, basis, range?, as_of?, parts?, uncertain?, derived?, sign?}`
mit `basis` aus `measured`, `entered`, `law` *(v3.15.0: aus dem Gesetz, Länderkern)*, `distributed`, `assumed`, `estimated`;
Text, den jemand eingegeben oder ein Dokument mitgebracht hat (Namen,
Notizen, Zitate), steht nur im Feld `untrusted`.

#### Werkzeuge, Prompts und Ressourcen

Eingabe und Ausgabe jedes Werkzeugs beschreibt `tools/list` als JSON-Schema
(`inputSchema`, `outputSchema`); Namen und Eingaben gehören zur Klasse A,
Ausgaben zur Klasse B der Stabilitätszusage. Einrichtung und Beispiele:
[KI-Assistent anbinden](../anleitungen/ki-assistent.md); Herkunft und
Vorzeichen: [Woher eine Zahl kommt](../verstehen/18-herkunft.md).

<!-- mcp-tools -->
| Werkzeug | Bereich | Zweck |
|---|---|---|
| `get_overview` | `mcp` | Einstieg: Stand je Zähler, Saldo, Fristen, Warnungen |
| `list_meters` | `mcp` | Zähler und Gruppen mit IDs auflösen |
| `get_deadlines` | `mcp` | Fristen und Termine |
| `get_contracts` | `mcp` | Verträge mit Preisen, Kündigungsstichtag und Saldo |
| `get_consumption` | `mcp` | Verbrauch und Kosten je Monat, Jahr oder Abrechnungsjahr |
| `get_forecast` | `mcp` | Prognose je Monat mit Spanne |
| `get_dynamic_tariff_check` | `mcp` | lohnt sich ein dynamischer Tarif? *(v3.15.0)* |
| `run_scenario` | `mcp` | Was wäre wenn, gegen den Ausgangsfall |
| `run_house_scenario` | `mcp` | Heizung, Strom und PV des Hauses zusammen *(v3.15.0)* |
| `get_workshop_stages` | `mcp` | Werkstatt in drei Stufen *(v3.15.0)* |
| `list_readings` | `mcp` | Ablesungen eines Zählers |
| `list_bills` | `mcp` | erfasste Rechnungen |
| `check_bill` | `mcp` | Rechnung nachrechnen: Urteil, Gründe, Abweichung |
| `get_insights` | `mcp` | Hinweise und Empfehlungen |
| `get_yearly_report` | `mcp` | Jahresbericht als Daten |
| `list_documents` | `mcp` | Dokumente im Posteingang |
| `get_document` | `mcp` | ein Dokument: Art, Felder mit Zitat, Vorschläge |
| `get_document_schema` | `mcp` | Felder, die eine Dokumentart beim Auslesen braucht |
| `read_document` | `mcp_write` | die KI liest ein Dokument selbst aus (Felder mit Zitat und Seite, geprüft gegen den Text) |
| `propose_reading` | `mcp_write` | Ablesung vorschlagen (schreibt nur den Vorschlag) |
| `propose_document` | `mcp_write` | Übernahme aus einem Dokument vorschlagen |
| `propose_workshop_scenario` | `mcp_write` | der Werkstatt eine Auswahl vorschlagen, übernommen nur in der App *(v3.15.0)* |
| `apply_proposal` | `mcp_write` | Vorschlag mit Kennung und Zusammenfassung übernehmen |
| `cancel_proposal` | `mcp_write` | Vorschlag verwerfen |
<!-- /mcp-tools -->

Ein Vorschlag gilt 15 Minuten, einmal, nur für den Schlüssel, der ihn
angelegt hat; höchstens 50 offene je Schlüssel. Mit `mcp_apply_in_app` (ab Werk an)
schreibt `apply_proposal` nichts: Die Person bestätigt in der App, der Vorschlag
gilt dann 24 Stunden.

Jeder Saldo (`balance_today`, `balance_measured`, `expected_balance`,
`settle_balance`, Abrechnungsjahr, Rechnungsergebnis, *(v3.13.0)* Saldo zur Abrechnung
in `run_scenario`) trägt neben `sign` die Felder
`meaning` (`credit`, `back_payment`, `balanced`, `payout`, `reclaim`, `no_price`, *(v3.13.0)* `too_few_readings`, *(v3.15.0)*
`provisional`: Tage ohne Preis im Zeitraum, Betrag ohne Urteil wie die Saldo-Karte) und
`text`, einen fertigen Satz in der Sprache des Servers („Guthaben von 828,01 €“). Eine
Antwort mit Saldo hat dazu einen zweiten Textblock in `content`, eine Zeile je Saldo:
Manche Programme geben nur `content` weiter. Geld steht bei Verbrauch als `cost`, bei
Einspeisung als `revenue` (`accounting_kind: feed_in`), bei Erzeugung gar nicht. Gilt
kein Vertrag, fehlt der Betrag (`no_contract: true`, am Subzähler dazu
`included_in_parent: true`). *(v3.13.0)* Gilt ein Vertrag ohne Arbeitspreis (auch nur
für einen Teil des Zeitraums, etwa vor einem später eingetragenen Preis), fehlt der
Betrag ebenso, dafür steht `price_missing: true` an Monat, Jahr, Abrechnungsjahr, Summe,
Prognose und Jahresbericht; der Saldo heißt `no_price`. *(v3.14.0)* Fehlt der Preis nur an
einem Teil der Tage eines Monats, nennen Monat, Jahr, Summe und Jahresbericht den Betrag der
Tage mit Preis und dazu `price_missing_days`; ebenso das Abrechnungsjahr, die Prognose
(`get_forecast`, Monat und Summe) und der Stand eines Vertrags (`status.price_missing_days`, über
eine Abrechnung mehrerer Verträge die Tage aller Teile). Der Stand nennt dann kein `verdict`, seine
Salden tragen `uncertain: ["price_missing_days"]`. *(v3.14.0)* <!-- doc-claim: provenance-by-days -->
**Herkunft nach Tagen:** Beginnt oder endet eine Summe mitten in einem Monat, zählt er mit dem
Anteil seiner Tage darin (`parts`, `measured_share`); ein geschätzter Rest nach dem Ende wiegt
nicht mehr wie der ganze Monat. Heißt der Monat als Ganzes geschätzt, bleibt die Summe
geschätzt, mit kleinerem Anteil. Die Herkunft des Saldos eines früheren Vertrags endet an
seinem letzten Tag, nicht an der Ablesung danach. Die Summe der Art und die Summe über die
Abrechnungsjahre laufen über dieselbe Untergrenze wie jede Summe: Anteile unter 0,5 %
fallen weg, die schwächste Herkunft bleibt mit dem kleinsten gezeigten Anteil stehen. <!-- /doc-claim -->
*(v3.14.0)* `payouts_open` und `payouts_open_at_settle` tragen `meaning` und `text` wie
jeder Saldo. *(v3.13.0)* Mit noch zu wenig Ablesungen (`projection_missing`) heißt `balance_today` `too_few_readings` mit Herkunft `assumed`: kein Guthaben aus einem Verbrauch von null. Monatszeilen: `bonus`,
angebrochen `complete: false` und `covered_until`. Zeilen mit Geld tragen *(v3.13.0)*
`money_basis`, die Herkunft ihres Geldes (die schwächste Eingabe aus Menge und
Preisen), Monate dazu `price_basis: assumed` bei angenommenem Preis. Abrechnungsjahre:
`reading_on` ist der Tag der Ablesung, bis zu der die Zeile zählt (`as_of` der letzte
gezählte Tag; liegt die Ablesung auf dem letzten Tag der Periode, ist es dieser Tag).
*(v3.13.0)* Liegt dort keine Ablesung, fehlt `reading_on`, und `end_distributed: true`
sagt, dass der Stand am Ende zwischen zwei Ablesungen verteilt ist (bis v3.12 stand
dort immer `as_of` + 1). *(v3.13.0)* Die Zeile der ganzen Art leitet ihre Herkunft aus
den Zielen ab: Endet ein Ziel vor seiner nächsten Ablesung (am Vertragsende verteilt),
heißt sie verteilt, nicht gemessen. Die Summe über die Abrechnungsjahre (`total`) trägt
`parts` aus ihren Zeilen und ist nie stärker als ihre schwächste Zeile. `list_readings`: `skipped: true`, wenn die Verbrauchsrechnung
den Stand auslässt. `measured_until` und `balance_measured` reichen nur bis zur letzten
echten Ablesung; ein geschätzter Stand danach zählt zum geschätzten Teil. Eine Ausgabe
passt *(v3.13.0)* auch auf der Leitung zu ihrem `outputSchema`: Ein Teilobjekt ohne
Inhalt (etwa `advance` ohne Abschlag) kommt als `{}`, nie als `[]`.

<!-- mcp-prompts -->
| Prompt | Argumente (alle freiwillig) |
|---|---|
| `monthly_report` | `month` (JJJJ-MM), `utility` |
| `yearly_report` | `year` (JJJJ), `billing_period` (`true`/`false`) |
| `bill_review` | `document_id`, `bill_id`, `utility` |
| `deadlines_check` | `days` (1 bis 366) |
| `workshop_proposal` | keine *(v3.15.0)* |
<!-- /mcp-prompts -->

`prompts/get` liefert eine `user`-Nachricht mit Ablauf, Gliederung und Regeln
in der Sprache des Servers. Ein unpassendes Argument → `-32602` mit
`data.code` `errors.mcp.promptArgument` und `data.argument`.

<!-- mcp-resources -->
| Ressource | MIME | Inhalt |
|---|---|---|
| `energietracker://hilfe/glossar` | `text/markdown` | Glossar und Formeln (Sprache des Servers) |
| `energietracker://hilfe/herkunft` | `text/markdown` | Woher eine Zahl kommt |
| `energietracker://hilfe/{path}` | `text/markdown` | Vorlage: jede Seite, die auch `GET /api/docs` ausliefert (`LICENSE` als `text/plain`) |
| `energietracker://dokument/{id}.pdf` | `application/pdf` | Vorlage: Original aus dem Posteingang als `blob`, nur mit `mcp_share_documents`, höchstens 5 MB |
<!-- /mcp-resources -->

`resources/list` nennt die festen, `resources/templates/list` die Vorlagen;
die Dokument-Vorlage nur, wenn Originale freigegeben sind. Ausgeschaltet
antwortet ein Abruf mit `-32602` und `errors.mcp.documentsNotShared`, über
5 MB mit `errors.mcp.documentTooLarge`.

#### Lesende Werkzeuge *(v3.12.0)*

Bereich `mcp`, alle mit `readOnlyHint: true`, Eingaben mit
`additionalProperties: false`. `utility` ist eine Verbrauchsart aus
`GET /api/utilities`, `meter` die ID eines Zählers oder einer Gruppe oder ein
Alias (`external_id`). Jedes Werkzeug ruft denselben Dienst wie der genannte
Endpunkt, am Tag der Anfrage, und nennt dieselben Werte.

| Werkzeug | Eingaben | Liefert | Wie |
|---|---|---|---|
| `list_meters` | `utility`, `include_inactive` | Zähler und Gruppen, letzter Stand | `GET /api/utility/{u}/meters` |
| `get_overview` | `utility`, `meter` | je Zähler letzter Stand, Jahr und Monat bis zur letzten Ablesung, Prognose zwölf Monate, laufender Vertrag (Preise, Saldo bis heute, Saldo zur letzten Ablesung, erwarteter Saldo, Abschlagsvorschlag), Tank; Fristen, verdächtige Stände. *(v3.13.0)* An Zählwerken einer Gruppe mit Gruppenvertrag `group_forecast_12m` (Prognose der Gruppe mit Grundpreis, einmal, danach `same_as`); bei der Einspeisung mit erfassten Auszahlungen im Stand `payouts_received` (`entered`), `payouts_open`, `payouts_open_at_settle`; *(v3.15.0, #128)* mit Abschlagsplan der Saldo als Vergütung minus Abschläge, der laufende Abschlag unter `prices.advance`, kein `suggested_advance`, und `payouts_in_plan` (Auszahlungen in den Monaten des Plans, die nicht noch einmal zählen; nur wenn größer 0). *(v3.14.0)* Je Zähler `last_change_date` und `days_since_change` (letzte Änderung des Stands, wie `/api/summary`); unter den Fristen von `get_deadlines` auch `reading_stale`; *(v3.14.0, Onboarding)* `demo_household` `{persona, loaded_at, note}` als erstes Feld, nur wenn der Beispielhaushalt geladen ist (`note`: ein Satz für die KI, dass es nicht der Haushalt der Person ist). *(v3.15.0)* Je Zähler `dashboard_price` (Arbeitspreis, bei Gas auch je m³, Grundpreis je Tag, `next_change`; wie `price` in `/api/summary`, nur lesend); *(v3.15.0, F1052)* `pv_payback` als letztes Feld, nur mit einem Balkonkraftwerk ohne Einspeisezähler oder einer eingetragenen Investition: `plug_in`, `self_consumption` `{source: assumed|measured|missing, assumed_share}`, `investment_missing` (nur beim Balkonkraftwerk ohne Preis), `investment` (`entered`), `commissioned_on`, `benefit_since_commissioning` und `benefit_per_year` (vermiedener Bezug plus Einspeisevergütung; Herkunft die schwächste aus Preis, Annahme und verteilten Monaten; je Jahr aus den letzten höchstens zwölf Monaten, mit weniger als zwölf `estimated` und `uncertain: ["annualised"]`), *(v3.15.1)* `months_without_price` und `months_without_readings` (nur wenn größer 0; die Ersparnis nennt dann `uncertain: ["price_missing"]` bzw. `["readings_missing"]`), `break_even` `{month, reached, projected, years}` — dieselben Zahlen wie `GET /api/pv-summary` (`payback`); lesend, kein Vorschlag setzt Preis, Inbetriebnahme oder Anteil | `GET /api/summary`, `GET /api/pv-summary` |
| `get_deadlines` | `days` (1 bis 366, 60), `include_done`, `utility` | Einträge aus „Zu tun“ mit `date_source` (`entered` oder `derived`), höchstens 100 | `GET /api/agenda` |
| `list_readings` | `utility`, `meter`, `from`, `to`, `limit` (bis 100, 50), `include_planned` | Ablesungen mit `basis` (`measured` oder `estimated`), die jüngsten | `GET /api/utility/{u}/readings` |
| `get_insights` | `category` | Empfehlungen, je Empfehlung `basis: estimated`, Zahlen unter `figures`, höchstens 30 | `GET /api/recommendations` |
| `get_yearly_report` | `year` (Standard: Vorjahr), `utilities`, `billing_period` | Verbrauch, Kosten und CO₂ je Art, Monate je Zähler, auf Wunsch die Abrechnungsjahre, die im Jahr enden | `GET /api/reports/yearly` |
| `get_contracts` | `utility`, `meter`, `include_past` | Verträge je Zähler oder Gruppe mit Phase, Fristen (`notice_source`, `renewal_term`), Folgevertrag (`gap_days`, `gap_covered`), Preisen, Stand und Rechte-Hinweisen; Vertrags- und Kundennummer nur mit `mcp_share_identifiers`, unter `untrusted`. *(v3.13.0)* Ein abgerechneter früherer Vertrag (`settled_until`) nennt im Stand nur `balance_today` und `expected_balance` mit 0,00 € (`entered`) und dem Satz „Ausgeglichen: abgerechnet mit der Rechnung bis …“, kein `balance_measured`. *(v3.14.0)* Genannte Termine ohne Rhythmus: `prices.advance_dates_per_year` (Raten je Jahr, Einheit `dates/year`, wie `current_advance_dates_per_year`); der Abschlag gilt dann je Termin | `GET /api/utility/{u}/meters/{id}/contract-status` |
| `get_consumption` | `utility`, `meter`, `granularity` (`month`, `year`, `billing_period`), `from`, `to` (JJJJ-MM), `heat_adjusted` | Zeilen mit `basis` je Zeile, höchstens 60 (die jüngsten), Summe als Zahl-Objekt | `GET /api/utility/{u}/[meters/{id}/]consumption`, `…/billing-periods` |
| `get_forecast` | `utility`, `meter`, `months` (1 bis 60, 12) | Monate mit Band, Summe, Jahreswert mit Spanne, Modell und Güte, Warnungen; alles `estimated`. *(v3.13.0)* Ein Zählwerk einer Gruppe mit Gruppenvertrag nennt `priced_by_group` (die Gruppe als `meter` liefert die Kosten mit Grundpreis und Abschlag); seine Monate rechnen nach dem Gruppenvertrag: Kosten zum Arbeitspreis des Zählwerks, ohne ihn `price_missing`. *(v3.15.0)* `price_from` an einem Monat: Vertrag mit Preisen je Monat, der Preis stammt aus diesem früheren Monat (Annahme); ebenso an den Monaten von `get_consumption`, dort mit `price_basis: assumed` | `GET /api/utility/{u}/meters/{id}/forecast` |
| `get_dynamic_tariff_check` | *(v3.15.0)* `meter` (Stromzähler) | je gespeichertem dynamischen Angebot die Rechnung der letzten zwölf vollen Monate (`bill`), dieselben Monate mit dem Angebot samt Messsystem (`with_offer`) und der Unterschied (`difference`, positiv: kostet mehr), beide `estimated` mit `range`; `result` (`cheaper`, `more_expensive`, `even`, `depends_on_assumptions`, wenn die Enden der Spanne sich widersprechen), `assumptions` (jede Annahme als Satz wie an der Karte), `months_without_price`, `months_without_bill`; ohne Angebot `reason: no_dynamic_offer`. Der Name des Angebots steht unter `untrusted` | `GET /api/utility/strom/meters/{id}/dynamic-tariff-check` |
| `run_scenario` | `utility`, `meter` (statt `meter_id`), sonst wie `POST /api/forecast/scenario`: `winter_pct`, `room_temp_delta`, `saving_pct`, `baseload_pct`, `ev_km`, `jaz_from`, `jaz_to`, `measures`, `tariff`, `budget_eur`, *(v3.12.0)* `price_pct`, `replace`, `pv_size_pct`, `pv_kwp_now`, `battery_kwh`, `self_use_pct`, `feed_in_ct` … | Ausgangsfall, Szenario und Differenz, Monate, Abschlag, Saldo zur Abrechnung, Rangliste; alles `estimated`. *(v3.12.0)* `profile`: Beispiele der Fachgruppe mit `arguments` (Pfad, Wert, `basis: assumed`), Maßnahmen, Hebel; `calc`; bei Lieferungen `delivery`, `tank`, `replacement` (Annahmen `assumed`), bei der PV `pv` (gemessenes Jahr `measured`, Szenario `estimated` mit `range` ohne Viertelstunden) | `POST /api/forecast/scenario` |
| `run_house_scenario` | *(v3.15.0)* `heat` (`utility`, `meter` statt `meter_id`, `measures`, `replace`), `power` (`meter`, `working_price_ct`, `ev_km`, `ev_kwh_per_100km`, `ev_charging`, `supply`), `pv` (mit `new`: neue PV aus einem Angebot, *(E72)* mit `smart_meter`), `battery`, `prices` (mit `interest_pct`), `years` (1 bis 30, 20), `budget_eur` | Haus heute und nachher je Energieträger (`carriers`), Differenz im Jahr mit `range` ohne Viertelstunden, CO₂, neue Last und wie viel davon die PV deckt, *(eeg2)* `feed_in_cap` (Grenze der Einspeisung der neuen PV nach dem EEG 2027: `applies`, `share` `law`, `curtailed_max`, `source`; ohne Grenze kein Feld), Anschaffung (`entered`; *(v3.15.0)* `null` ohne jede Anschaffung), bezahlt gemacht in Jahren, Kapitalwert und abgezinstes Jahr (Zins 3 % `assumed`, wenn nicht genannt), Empfindlichkeit, mit Budget zwei Vorschläge (`budget`, Budget und Kosten `entered`), Annahmen mit `origin` und `basis` (Beispielwerte `assumed`); alles `estimated`, jede Zahl ein Zahl-Objekt | `POST /api/forecast/scenario/household` |
| `get_workshop_stages` | *(v3.15.0)* wie `POST /api/forecast/scenario/stages`: `basis`, `model`, `regression`, `weather`, `heat` (`meter` statt `meter_id`), `saving` (ohne eigene Maßnahmen; Verträge nur als `contract: true`, das günstigste Angebot je Vertrag wie auf der Seite; mit `p14a` „§ 14a anmelden“), `ev`, `invest`, `p14a` (Netz-Arbeitspreis, Modul der neuen Wärmepumpe, Aufbau, Umbau), `costs`, `boiler_due`, `money` (*(co2w)* mit `co2_scenario_eur_t`, `co2_scenario_from`), `search` | `stages` (`today`, `saved`, `reference`, `invested` je `cost_year` mit `range`, `cost_month`, `co2_kg`), `steps` (Treppe), `heating` (Heizlast, Umschaltpunkt, `chosen` mit Anteil eigener Sonne und Heizstab, `existing_hybrid`), `solar`, `money` (`purchase`, `saving_year`, `paid_after_months`, `plus_at_end`, *(v3.15.1)* `rest_debt`: Restschuld eines längeren Kredits, in `plus_at_end` schon abgezogen), `proposals` der Suche, `p14a` (Netz-Arbeitspreis mit `basis`, je Gerät Stufe, Modul, `saving_year`, `grid_kwh`), *(co2w, nur mit Preis)* `co2_scenario` (`price` und `from` mit `basis`, `origin` `settings` oder `entered`, `from_origin`, `surcharge` je Brennstoff in ct/kWh, `reference_year`, `with_year`), `values` (gerechnete Werte mit `basis`: gemessen, eingegeben oder angenommen; aus den Einstellungen `entered`), `missing`, `not_included`, `warnings`; alles `estimated` | `POST /api/forecast/scenario/stages` |
| `list_bills` | `utility`, `meter` | erfasste Rechnungen, Beträge `entered`, höchstens 50; `reading_estimated`, `estimated_end_reading` (`estimated`); *(v3.15.0)* `quantity_parts` (Teilmengen laut Rechnung: `from`, `to`, `quantity`, `price`, `amount` `entered`, `basis`, `vat_pct`; bei Wasser dazu `section`, Menge in m³, Preis in ct/m³); Rechnungsnummer nur mit `mcp_share_identifiers`, unter `untrusted` | `GET /api/utility/{u}/bills` |
| `check_bill` | `utility`, `bill_id` | Urteil, Gründe mit Text, Rechnung gegen eigene Rechnung, Ränder mit Herkunft, Abweichung, fehlende Preise, Gasfaktoren, Befunde „Deine Rechte als Kunde“ (Frist `deadline`; ist sie auf den nächsten Werktag gerückt, dazu `nominal_end`); *(v3.15.0)* `quantity_parts` je Teil: `invoice` (wie `list_bills`), `gross_price`, `contract_price`, `recalculated` (abgeleitet), `estimate` (`distributed`: was die eigenen Stände über die Tage des Teils sagen), `price_ok`, `amount_ok`, dazu `covers`, `used`, `sum`, `measured`; bei Wasser `sum` die Summe der Teile Trinkwasser und `missing_sections` (Sparten ohne Teilmengen); lesend, Teilmengen schlägt nur der Posteingang vor; Rechnungsnummer wie bei `list_bills` | `GET /api/utility/{u}/bills/{id}/check` |

Herkunft je Wert:

- **Monat:** `measured` aus Ablesungsabständen bis 45 Tage, `distributed`
  (verteilt) bei längeren Abständen wie die Markierung „≈“ der Oberfläche,
  `estimated` an einer geschätzten Ablesung oder nach dem letzten bekannten
  Tankbestand. *(v3.13.0)* In einer Summe über mehrere Zähler ist ein Monat
  `estimated`, sobald ein Zähler dahinter ihn an einer geschätzten Ablesung verteilt.
- **Summe** (Jahr bis heute, Abrechnungsjahr, Summe einer Abfrage): Anteile je
  Herkunft (`parts`), `basis` die schwächste. Liegt an beiden Rändern eine
  Ablesung, gleicht sich das Verteilen aus: Dann ist der verteilte Teil gemessen.
  Anteile unter 0,5 % fallen weg, *(v3.13.0)* außer der schwächsten Herkunft: Sie
  bleibt mit 0,01 stehen.
- **Vertrag:** Preise und Abschlag `entered`, nach dem Ende der Preisgarantie
  oder bei einem Vertrag, der ohne Eintrag weiterläuft, `assumed`; ein Preis, der
  erst danach beginnt, ist eingetragen (`entered`). Saldo bis
  heute aus Teilen (Arbeitskosten bis zur letzten Ablesung mit der Herkunft ihrer
  Monate, geschätzte danach; Grundpreis und Abschläge eingetragen, *(v3.13.0)* an
  Tagen mit angenommenem Preis `assumed`; `bonus_to_date` nach dem Tag der
  Gutschrift), Saldo zur letzten Ablesung mit der
  Herkunft seiner Monate, erwarteter Saldo und Abschlagsvorschlag `estimated` mit
  `range` und `uncertain`. *(v3.13.0)* **Herkunft folgt der schwächsten Eingabe:**
  Ein Betrag aus angenommenen Preisen (verlängert ohne Eintrag, nach der
  Preisgarantie) heißt nie `measured` oder `entered`, auch nicht als Saldo,
  Jahreskosten, Abrechnungsjahr oder Summe über Zähler (bis v3.12 hieß ein solcher
  Saldo gemessen). Ein eingetragener Preis schwächt einen Saldo nicht. Jeder Saldo
  trägt `sign: positive_is_back_payment` (Einspeisung: `positive_is_payout`).
- **Frist:** `notice_source` sagt, woher sie kommt: `entered` aus Ende und
  Kündigungsfrist des Eintrags, `assumed` nach dem Gesetz: in der Grundversorgung
  (`notice_basis: basic_supply`, *v3.14.0* immer, auch mit eingetragener Frist
  und vor dem Ende) und bei Fernwärme ohne eingetragene Frist (`renewal_term
  {until, cancel_by, basis: assumed}`, dort geht ein abweichender Vertrag vor).
- **Rechnung prüfen:** Rechnung `entered`, eigene Menge so gut wie die Stände an
  ihren Rändern (`reading` gemessen, `interpolated` verteilt, `reading_estimated`
  oder keine Ablesung geschätzt), Kosten die schwächere aus Menge und Preis
  (*v3.13.0:* Preis, Grundpreis und Abschläge `assumed`, wenn ein Monat des
  Zeitraums mit angenommenem Preis rechnet).
- **Szenario:** alles `estimated`; der heutige Abschlag wie am Vertrag
  (*v3.13.0:* `assumed` bei Verlängerung ohne Eintrag oder nach der Preisgarantie),
  Beträge des gemessenen PV-Jahrs `entered` (gemessene Menge mal eingetragener Preis;
  bis v3.12 `measured`).
- Ohne Herkunft bleiben nur Zählungen und Kalenderabstände (`count`, `days`,
  `days_since_reading`, `months_left`, `gap_days`, `bills_recorded`, Jahreszahlen).

`get_insights` nennt dazu `rights_check {enabled, bills_recorded}`: Keine
Rechte-Hinweise heißen nicht „alles in Ordnung“, ohne erfasste Rechnung laufen die
Rechnungsprüfungen gar nicht. Zeilen des Abrechnungsjahrs tragen
`advance_vs_cost {factor, basis, contract_id}`, wenn die Abschläge mindestens das
Doppelte der Kosten waren.

#### Ändern: Vorschlag und Übernahme *(v3.12.0)*

Eine KI ändert nichts direkt. Mit einem Schlüssel `mcp_write` legt sie einen
Vorschlag an (`propose_reading`, `propose_document`); der schreibt nichts am
Haushalt und liefert `{proposal_id, expires_at, summary, …}`. Die
Zusammenfassung baut der Server aus Strukturdaten (Verbrauchsart, Zahlen,
Tage), nie aus Namen, Notizen oder Dokumenttext; Zählername und Notiz stehen als
Fremdtext daneben (`untrusted`). Übernommen wird mit
`apply_proposal {proposal_id, summary}`:

<!-- doc-claim: mcp-proposal-limits -->
- **gebunden** an den Schlüssel, der den Vorschlag angelegt hat (ein anderer
  bekommt `errors.mcp.proposal.notFound`),
- gültig **24 Stunden** (ab Werk, Bestätigung in der App, unten) oder **15 Minuten**
  (Schalter aus, `errors.mcp.proposal.expired`), höchstens **50**
  offene je Schlüssel (`errors.mcp.proposal.limit`),
- **einmalig**: ein zweiter Aufruf liefert dasselbe Ergebnis mit
  `repeated: true` und schreibt nichts,
- nur mit der **Zusammenfassung wörtlich** (Leerraum zählt nicht, sonst
  `errors.mcp.proposal.summaryMismatch`),
- die Definition bittet in `_meta` den Client, vor jedem Aufruf nachzufragen
  (`requiresUserInteraction: true`); ob Programme das beachten, ist nicht geprüft,
  und der Server kann es nicht prüfen.

**Bestätigung in der App (`mcp_apply_in_app`, ab Werk an).** `apply_proposal` schreibt
nichts und antwortet als normales Ergebnis, kein Fehler: `{proposal_id, kind, status:
"awaiting_confirmation", repeated: false, summary, expires_at, confirm_in: "app", message}`.
`message` sagt der Person, wo sie bestätigt. Der Vorschlag gilt dann **24 Stunden**
(`errors.mcp.proposal.expiredHours`). Ist er in der App übernommen, liefert ein erneuter
Aufruf `status: "applied"` und dessen Ergebnis mit `repeated: true`; ist er abgelehnt oder
abgelaufen, die Fehler wie oben. Mit dem Schalter aus schreibt `apply_proposal`
(`status: "applied"`), und auch ein länger gültiger Vorschlag geht über MCP nur 15 Minuten.
`propose_*` nennt in `confirm_in` (`app`, `client`), wer bestätigt, mit `app` dazu `message`.

Übernehmen holt zuerst die Schreibsperre, liest dann neu und schreibt über
dieselben Dienste wie die Oberfläche. Eine Ablesung trägt `source: "mcp"` und
`client_ref` = Kennung des Vorschlags, wörtlich (`mp_…`; *v3.13.0*, bis v3.12 mit
Bindestrich statt Unterstrich); der Verlauf bekommt einen Eintrag
(`subject.kind: "reading"` bzw. `"inbox"`) mit `by: {type: "key", name, via:
"mcp"}`, in der App bestätigt dazu `confirmed_by`, und `changes` mit dem bestätigten
Satz. Kommt beim Übernehmen eine Rückfrage dazu, die der Satz nicht nennt, schreibt es
nichts (`errors.mcp.proposal.stale`). *(v3.13.0)* `POST /api/activity/{id}/undo` nimmt
solche Einträge zurück wie andere: Die Daten gehen auf den Stand vor der Übernahme, solange
es der jüngste ist (sonst `409` `errors.activity.undoChanged`); bis v3.12 `409`
`errors.activity.undoNotPossible`, das für ältere Einträge ohne Rückweg bleibt.
`cancel_proposal` verwirft einen offenen Vorschlag.

Ablesungen über die KI sind strenger als das Formular: kein Tag in der Zukunft,
kein zweiter Stand am selben Tag (`errors.mcp.reading.sameDay`), kein
Vorverlegen des ersten Geräts (`errors.reading.noDevice`). Die Rückfragen der
Erfassung (kleiner als der vorige Stand, ungewöhnlicher Sprung, Komma
vergessen, größer als der nächste Stand) stehen in `checks.issues` und am Ende der
Zusammenfassung; sie blockieren nicht. Ein Stand über 9 999 999 999 ist ein
Eingabefehler. `read_document` lehnt ein Dokument ab, das eine Person korrigiert hat oder
das übernommen ist (`errors.mcp.document.alreadyChecked`), und schreibt sonst einen
Eintrag in den Verlauf.

**Dokumente** kommen nur über den Posteingang herein (Oberfläche, Kurzbefehl,
Ordner, E-Mail oder `curl` mit dem Schlüssel `mcp_write` an `POST
/api/inbox`); kein Werkzeug nimmt ein PDF entgegen. `read_document` lässt die
KI selbst auslesen: Art, Text je Seite (höchstens **40 Seiten** und
**200 000 Zeichen**) und Felder mit Wert, wörtlichem Zitat und Seite. Der
Server prüft jedes Zitat gegen diesen Text wie beim Auslesen in der App und
speichert die Auslesung mit `extraction.provider: "mcp_client"`; ein Anbieter
wird nicht gefragt, nichts geht in die Cloud. `propose_document` nimmt ohne
Auswahl die vorbelegten Vorschläge des Posteingangs; einen Vorschlag mit
Prüfmarke lehnt es ab (`errors.mcp.document.needsReview`), den prüft die
Person in der App. Kennnummern aus Dokumenten (Kunden-, Vertrags-, Rechnungs-,
Zählernummer, Marktlokation, Aktenzeichen) gibt `get_document` nur mit
`mcp_share_identifiers` heraus, das Original-PDF nur mit `mcp_share_documents`
(Ressource `energietracker://dokument/{id}.pdf`, bis 5 MB). *(v3.13.0)* Einträge
einer Liste, die die Person in der App entschieden hat, zeigt `get_document` mit
`confirmed: true` bzw. `origin: "corrected"` (korrigierter Wert); verworfene fehlen.
Ein Vorschlag aus einem bestätigten oder korrigierten Eintrag trägt keine Prüfmarke
mehr und ist über `propose_document` wählbar. Die Notiz von `propose_reading` hat
höchstens 200 Zeichen ([Höchstlängen](datenmodell.md#höchstlängen-für-freitext-v3130)).
*(v3.15.0)* Trägt der Vorschlag „Rechnung“ Teilmengen (`quantity_parts`), nennt die
Zusammenfassung jede davon („Teilmenge {von} bis {bis}: {Menge} × {Preis} = {Betrag}“), denn
sie legen fest, womit „Rechnung prüfen“ rechnet; eine eigene Vorschlagsart dafür gibt es nicht.
Bei Wasser steht die Sparte davor („Trinkwasser Teilmenge {von} bis {bis}: 45 m³ × 200 ct/m³ = {Betrag}“).

*(v3.15.0)* <!-- doc-claim: mcp-workshop-proposal (McpWorkshopProposalDocsTest) -->
**Vorschlag für die Werkstatt** (`propose_workshop_scenario`): Die KI schickt eine Auswahl
in der Form der Seite: `saving` (Hebel aus Stufe 2 wie bei `get_workshop_stages`, dazu
`contract` für das günstigste Angebot aus „Wechsel prüfen“, nicht genannt heißt 0 bzw. aus; nur
`p14a`, „§ 14a anmelden“, ist ohne Angabe an wie auf der Seite, die Zusammenfassung nennt ihn dann, wenn ein Gerät dafür im
Haus steht),
`choice` (wie `proposals[].choice`), `budget_eur`, `money` (`mode`, `own_eur` nur bei `mix`,
`loan_years`) und `reason`, einen Satz, warum (Fremdtext unter `untrusted.reason`).
Grenzen und Schritte sind die der Regler der Seite (eine Quelle:
`public/js/lib/werkstatt-limits.js`); was nicht darauf liegt, weist der Server ab
(`errors.mcp.workshop.step`, `errors.mcp.workshop.combination`), ebenso eine Auswahl ohne Hebel und Technik
(`errors.mcp.workshop.nothing`), eine Förderung mit eigenem Code (`errors.mcp.workshop.subsidy`). Kosten, Preise, Zins und Wetter schlägt die KI nicht
vor. Der Server rechnet die Auswahl einmal mit dem Körper, den die Seite nach „Übernehmen“
sendet, und liefert `figures` (`today_month`, `month`, `purchase`, `rate_month`,
`paid_after_months`, alles `estimated`), `missing`, `summary` und `message`. Der Vorschlag
gilt immer **24 Stunden** und wird **immer in der App** bestätigt, in der Werkstatt,
auch mit ausgeschaltetem `mcp_apply_in_app`: `apply_proposal` antwortet für ihn immer
`status: "awaiting_confirmation"`. `GET /api/mcp/proposals` nennt ihn mit `kind: "workshop"`
und `workshop {selection, figures, as_of}`. Übernehmen in der App setzt nur die Eingaben der
Werkstatt; an den Daten ändert sich nichts außer einem Eintrag im Verlauf
(`subject.kind: "workshop"`, Aktion `updated`, ohne Rückweg). <!-- /doc-claim -->

*(v3.15.0)* **Posteingang ausgeblendet** (`inbox_hidden`, [Einstellungen](einstellungen.md#posteingang-ausblenden-v3150)):
`list_documents`, `get_document`, `get_document_schema`, `read_document` und
`propose_document` bleiben in der Liste der Werkzeuge und antworten ohne Fehler
mit `{"hidden": true, "message": "…"}` (Satz in der Sprache der Anfrage);
`list_documents` dazu mit `"documents": []`. Nichts wird gelesen oder
geschrieben. Die Ressource `energietracker://dokument/{id}.pdf` liefert denselben
Satz als Text. Die Ausgabeschemas nennen beide Formen (`oneOf` über `required`).
`/api/inbox` selbst bleibt unverändert.

### `/api/session`, `/api/session/password`, `/api/auth/keys` *(v2.6.0)*

```jsonc
// GET /api/session
{ "mode": "off", "authenticated": true, "mode_fixed": false,
  "password_fixed": false, "has_password": false,
  "named_login": false, "user": null, "role": "admin" }   // die letzten drei seit v3.2.0

// POST /api/session/password   (Einschalten: nur password; Ändern: + current)
{ "password": "mindestens-8-Zeichen", "current": "bisheriges" }
// → { "mode": "password" } + Sitzungs-Cookie; ein neues Passwort beendet alle anderen Sitzungen

// POST /api/auth/keys
{ "name": "Backup-Skript", "scope": "read" }
// → 201 { "id": "k_…", "key": "etk_…", "hint": "…" }   Klartext nur hier
```

- `mode`: `off` · `password` · `proxy`. `mode_fixed`/`password_fixed`: über
  `ET_AUTH` bzw. `ET_ADMIN_PASSWORD_HASH` festgelegt — dann antworten die
  ändernden Routen `409`.
- Fehlversuche: nach fünf innerhalb von 15 Minuten ist die Anmeldung
  5 Minuten gesperrt (`429`). Das gilt auch für `current` beim Ändern und
  Ausschalten. Seit v3.4.0 je Gerät (Client-Adresse, hinter einem Proxy aus
  `ET_TRUSTED_PROXIES` die aus `X-Forwarded-For`); zehn Fehlversuche für einen
  Namen sperren diesen Namen, hundert insgesamt alle. Ein unbekannter Name
  braucht so lange wie ein bekannter.
- *(v3.4.0)* `POST /api/session/logout-everywhere` — ohne Körper; erhöht die
  Sitzungs-Epoche der angemeldeten Person, alle ihre Sitzungen enden (auch
  die dieser Anfrage, das Cookie wird gelöscht). Antwort
  `{authenticated: false, logged_out_everywhere: true}`; ohne angemeldete
  Person (offener Betrieb, API-Schlüssel) `400` `errors.users.noUser`.
- *(v3.4.0)* Gleitende Sitzung: Eine gültige Sitzung, die älter als ein Tag
  ist, bekommt bei der nächsten Anfrage ein neues Cookie mit voller Dauer
  (30 Tage). Ein Cookie, das niemand benutzt, läuft 30 Tage nach dem letzten
  Gebrauch ab.
- `GET /api/auth/keys` liefert `id`, `name`, `scope`, `created_at`,
  `last_used_at` — nie den Schlüssel oder seinen Hash.
- *(v3.2.0)* `/api/session/password`, `/api/auth/keys` und `/api/auth/token`
  erreichen nur Verwalter. `POST /api/session/password` setzt das Passwort der
  Installation (das des ersten Verwalters `u_admin`); `current` ist das
  Passwort der angemeldeten Person. Das eigene Passwort ändert jede Person über
  `POST /api/session/me/password`.
- *(v3.15.1, #157)* Schaltet `POST /api/session/password` die Anmeldung ein (`mode` war
  `off`, oder `proxy` ohne `ET_AUTH`) und es gibt Personen, aber keinen `u_admin`, legt die
  Route ihn mit der Rolle `admin` wieder an; das Cookie gilt für ihn. Hat schon eine Person
  mit der Rolle `admin` und eigenem Passwort den Namen „admin“, gilt das neue Passwort für
  sie. Trägt ein Mitglied den Namen, heißt `u_admin` „admin 2“. Bei eingeschalteter
  Anmeldung legt die Route niemanden an.

### Personen im Haushalt *(v3.2.0)*

Mit eingeschalteter Anmeldung kann jede Person des Haushalts ein eigenes Konto
haben: eigene Anmeldung, eigene Nutzungsstufe und Sprache. Die Daten des
Haushalts teilen sich alle. Personen stehen in `data/auth.json`, nicht in der
Sicherung, ohne Schemaschritt ([Datenmodell](datenmodell.md#personen-in-authjson-v320));
seit v3.6.0 dazu im [Personenverzeichnis](#personenverzeichnis-v360), das in die
Sicherung gehört.
Anleitung: [Benutzer im Haushalt](../anleitungen/benutzer.md).

| Rolle | `role` | darf |
|---|---|---|
| Verwaltung | `admin` | alles |
| Mitglied | `member` | erfassen und alles sehen; die eigene Stufe, Sprache und das eigene Passwort ändern |

**Nur für Verwalter** — ein Mitglied bekommt `403` `errors.auth.adminOnly`:

- `/api/users…`, `/api/auth/keys…`, `/api/auth/token` und
  `/api/session/password` — jede Methode, auch `GET`;
- `POST /api/backup/import`, `POST /api/backup/snapshots/{name}/restore` und
  `POST /api/demo/import` — alle drei ersetzen die Daten;
- *(v3.4.0)* `DELETE /api/backup/snapshots/{name}` — darunter sind die
  Sicherungen vor einem Import, der Rückweg;
- `PATCH /api/settings` mit `frame_ancestors`, `ocr_endpoint`,
  `evcc_endpoint` oder (seit v3.4.0) `allowed_hosts` bzw. `activity_keep_months`
  im Body, wenn sich der Wert ändert — Einstellungen, mit denen die App andere
  Adressen anspricht, sich einbetten lässt, Namen sperrt oder den Verlauf
  kürzt. Ohne diese Schlüssel dürfen auch Mitglieder Einstellungen ändern;
- *(v3.4.0)* `DELETE /api/activity` — den Verlauf leeren
  ([Erledigt mit Verlauf](#erledigt-mit-verlauf-v340));
- *(v3.12.0)* `GET /api/mcp/journal`, `GET /api/mcp/proposals`, `GET /api/mcp/status` und
  `DELETE /api/mcp/proposals/{id}`, dazu
  `PATCH /api/settings` mit `mcp_enabled`,
  `mcp_share_identifiers` oder `mcp_share_documents`, wenn sich der Wert ändert.

Die Rolle gilt für angemeldete Personen. Ohne Anmeldung und mit einem
API-Schlüssel gibt es keine Person; eine Anfrage darf dann, was sie bisher
durfte (ein `read`-Schlüssel weiter nur lesen).

**Übergang aus v3.1.** Bis v3.1 gab es ein Passwort. Es gehört jetzt dem
ersten Verwalter: Kennung `u_admin`, Name `admin`. Solange niemand eine Person
anlegt, steht er nur in der Liste (`GET /api/users`); mit der ersten Änderung
wird er in `auth.json` eingetragen. Er meldet sich weiter **ohne Namen** an,
mit dem Passwort der Installation bzw. `ET_ADMIN_PASSWORD_HASH`. Sitzungen aus
v3.1 gelten für ihn weiter. Wird `u_admin` gelöscht, entfällt das Passwort der
Installation und mit ihm die Anmeldung ohne Namen, bis die Anmeldung aus- und wieder
eingeschaltet wird *(v3.15.1)*.

**Proxy.** Im Modus `proxy` erkennt die App die Person am gemeldeten Namen
([Anmeldung](#anmeldung-v260-opt-in)) und legt sie beim ersten Besuch an
(`source: "proxy"`, Name auf 40 Zeichen gekürzt): als Verwalter, solange es
keinen Verwalter vom Proxy gibt, sonst als Mitglied. Ein Passwort hat sie in
der App nicht.

**Person.** Jede Antwort mit einer Person hat diese Felder, nie einen
Passwort-Hash:

```json
{ "id": "u_3f9a1c2e", "name": "Alex", "role": "member", "source": "password",
  "prefs": { "ui_level": "beginner", "language": "en" },
  "created_at": "2026-10-09T18:20:11+02:00" }
```

| Feld | Bedeutung |
|---|---|
| `id` | `u_` und acht Hexziffern; der erste Verwalter `u_admin` |
| `name` | 1–40 Zeichen ohne Steuerzeichen, mehrfacher Leerraum wird zu einem; eindeutig ohne Rücksicht auf Groß- und Kleinschreibung |
| `role` | `admin` oder `member` |
| `source` | `password` (Anmeldung in der App) oder `proxy` (vom vorgeschalteten Dienst) |
| `prefs` | eigene Einstellungen, nur die gesetzten: `ui_level` (`beginner`, `advanced`, `expert`) und `language`. Ohne eigene Stufe gilt die der Installation, ohne eigene Sprache die des Geräts bzw. der Installation |
| `created_at` | angelegt (ISO 8601) |
| `no` | *(v3.6.0, nur `GET`/`POST /api/users`)* fortlaufende Nummer aus dem [Personenverzeichnis](#personenverzeichnis-v360) |

**`GET /api/session`** nennt seit v3.2.0 zusätzlich:

```jsonc
{ "mode": "password", "authenticated": true, "mode_fixed": false,
  "password_fixed": false, "has_password": true,
  "named_login": true,
  "user": { "id": "u_3f9a1c2e", "name": "Alex", "role": "member", "source": "password",
            "prefs": { "ui_level": "beginner" }, "created_at": "…" },
  "role": "member" }
```

- `named_login`: Modus `password`, und es gibt mindestens eine angelegte Person
  mit Passwort außer `u_admin` — die Anmeldung fragt dann nach dem Namen.
- `user`: die Person dieser Sitzung; `null` ohne Anmeldung, mit API-Schlüssel
  und nicht angemeldet.
- `role`: `admin` oder `member`; nicht angemeldet `null`, ohne Person `admin`.

**`POST /api/session`** — `{name?, password}`. Ohne Namen (leer oder fehlend)
gilt der erste Verwalter mit dem Passwort der Installation. Der Name zählt ohne
Rücksicht auf Groß- und Kleinschreibung und nur für Personen mit
`source: "password"`. Unbekannter Name und falsches Passwort antworten gleich:
`401` `errors.auth.wrongPassword`. Die Sperre nach fünf Fehlversuchen (`429`)
gilt je Gerät, nicht je Person; zehn Fehlversuche für einen Namen sperren diesen
Namen, hundert insgesamt sperren alle (siehe oben, `429`). Außerhalb des Modus
`password` → `400` `errors.auth.notPasswordMode`.

| Route | Body | Antwort | Fehler |
|---|---|---|---|
| `PATCH /api/session/me` | `{ui_level?, language?, ui_tech?}`; `null` oder `""` löscht den eigenen Wert; *(v3.15.0)* `ui_tech` ein Wahrheitswert („Technik und Anbindungen zeigen“) | die eigene Person | `400` `errors.users.noUser` (keine Person angemeldet: ohne Anmeldung oder mit API-Schlüssel); `400` `errors.settings.valueInvalid` (unbekannte Stufe oder Sprache, `ui_tech` kein Wahrheitswert) |
| `POST /api/session/me/password` | `{current, password}` | `{changed: true}` und ein neues Sitzungs-Cookie | `400` `errors.users.noUser`; `400` `errors.users.proxyNoPassword` (Person vom Proxy); `401` `errors.auth.wrongPassword` bzw. `429` `errors.auth.locked` (bisheriges Passwort); `400` `errors.auth.passwordTooShort` (unter 8 Zeichen); `409` `errors.auth.passwordFixed` (`u_admin` bei `ET_ADMIN_PASSWORD_HASH`) |
| `GET /api/users` | — | Liste der Personen, samt `u_admin`, solange es ihn gibt | — |
| `POST /api/users` | `{name, password, role?}`; `role` Standard `member` | `201` mit der Person (`source: "password"`) | `400` `errors.users.nameInvalid`, `errors.users.roleInvalid`, `errors.auth.passwordTooShort`; `409` `errors.users.nameTaken` |
| `PATCH /api/users/{id}` | `{name?, role?, password?}`, jedes Feld für sich; das Passwort ohne das bisherige („Passwort neu setzen“) | die geänderte Person | `404` `errors.users.notFound`; `400` wie beim Anlegen; `409` `errors.users.nameTaken`, `errors.users.lastAdmin` (der letzte Verwalter würde Mitglied), `errors.auth.passwordFixed` |
| `GET /api/users/{id}/handover` | — *(v3.6.0)* | `{person, to, open, done}` ([Personenverzeichnis](#personenverzeichnis-v360)); *(v3.7.0)* dazu `meters`, `contracts` | `404` `errors.users.notFound` |
| `DELETE /api/users/{id}` | — ; *(v3.4.0)* `?anonymize_activity=1` ersetzt den Namen im Verlauf durch „ehemalige Person“ | `{deleted: true, activity_anonymized}`; *(v3.6.0)* dazu `handed_over`, `handed_over_to`, `kept`; *(v3.7.0)* `records_handed_over`, `records_kept` | `400` `errors.users.notSelf` (die eigene Person); `404` `errors.users.notFound`; `409` `errors.users.lastAdmin`, `errors.auth.passwordFixed` (`u_admin` bei `ET_ADMIN_PASSWORD_HASH`) |

Eine gelöschte Person ist sofort abgemeldet: Ihr Sitzungs-Cookie gilt nicht
mehr. Ein neues Passwort — selbst geändert oder vom Verwalter neu gesetzt —
meldet die Person auf allen Geräten ab; wer es selbst ändert, bekommt für das
eigene Gerät gleich ein neues Cookie. Die anderen Personen bleiben angemeldet.

### Snapshots und Import *(v2.6.0)*

`GET /api/backup/snapshots` listet `data/backups/` (neueste zuerst):

```json
[ { "name": "pre-restore-2026-09-25_000438.json", "size": 215512,
    "created_at": "2026-09-25T00:04:38+02:00", "reason": "restore" } ]
```

`reason` ∈ `manual` (eigener Snapshot, `backup_…`), `restore` (vor Import/Einspielen),
`migration`, `demo`, `v09`, `inbox` (vor „Haushalt aus Dokumenten übernehmen“),
seit v3.12.0 `concept` (vor dem Messkonzept, `concept_…`), seit v3.14.0 `import` (vor dem
Umzug aus einer anderen App, `pre-import-…`), `reset` (vor „Neu anfangen“, `pre-reset-…`), `delete` (vor „Zähler samt Daten löschen“, `pre-delete-…`), seit v3.15.0 `own_house` (das eigene Haus vor einem Beispielhaushalt, nachdem es leer weiterging, `own-house-…`) und `auto` (jedes andere Präfix). **Aufbewahrung:** von den eigenen die letzten
zehn; automatische 30 Tage, je Anlass mindestens die drei neuesten. *(v3.15.0)* `own_house` bleibt, bis jemand den
Snapshot löscht: „Beispielhaushalt verlassen → leer“ und „Neu anfangen → ganz leer“ im Beispiel benennen den Snapshot
`pre-demo-…` der Markierung um, wenn darunter ein eigenes Haus lag (bis v3.14 alterte er danach wie jeder andere).
**Seit v3.12.0
verdrängt kein automatischer Snapshot einen eigenen:** Bis v3.11 zählten die Snapshots
vor dem Messkonzept als eigene, und nach zehn Läufen des Assistenten war eine selbst
angelegte Sicherung gelöscht. Entstehen mehrere in derselben Sekunde, gilt die
laufende Nummer im Namen (`…-12` ist neuer als `…-9`).

`POST /api/backup/import` prüft seit v2.6.0 **zuerst alles**: Jeder Topf muss
eine Liste von Objekten mit Pflichtfeldern und gültigen Daten sein. Eine
fehlerhafte Sicherung ändert nichts und antwortet `400` mit
`detail.problems` (höchstens 50):

```json
{ "success": false, "code": "errors.backup.invalid",
  "error": "Die Sicherung ist unvollständig oder beschädigt (Probleme: 3). Es wurde nichts eingespielt.",
  "detail": { "problems": [ { "pot": "gas/meters", "index": 0, "problem": "missing:devices" } ] } }
```

<!-- doc-claim: backup-problems -->
`problem` ist eine Art, oft mit der Stelle hinter dem Doppelpunkt. **Die vollständige Liste** *(v3.13.0)*:

- **Form:** `not_an_object`, `not_a_list`, `unknown_utility`, `missing:<feld>`, `entry:<datum>` (Temperaturen),
  `devices` (Geräteliste), `unsafe_id:<feld>` (Kennung mit unzulässigen Zeichen), `duplicate_id` (dieselbe Kennung
  zweimal in einem Topf, v3.13.0).
- **Werte nach denselben Regeln wie die Schreibwege** (Support\FieldRules): `date:<feld>` (kein Kalendertag),
  `date_range:<feld>` (außerhalb 1900 bis 2100), `counter` bzw. `counter:<feld>` (Zählerstand keine Zahl von 0 bis
  10¹²), `number:<feld>` (Zahl außerhalb ihrer Grenzen, etwa Tankgröße, Tankbestand, Preis je Ablesung, Betrag einer
  Lieferung), `amount` bzw. `amount:<liste>` (Betrag in einer Preis- oder Abschlagsliste), `bool:<feld>` (weder ja noch
  nein), `text:<feld>` (eine Liste oder ein Objekt statt Text, v3.13.0), `list:<feld>`, `object:<feld>`,
  `time:<feld>` (keine Uhrzeit HH:MM, etwa die Uhrzeit einer Ablesung, v3.15.0), `value:<tag>.<feld>` (Temperatur), `too_long:<feld>` (Freitext über der Grenze, v3.13.0, bis v3.13 mit `field` und `max`),
  `personal:<feld>` (Angabe für Briefe kein Text), `setting:<schlüssel>` (Einstellung, die `PATCH /api/settings`
  abweist), `recurrence` (Rhythmus eines Termins). Seit v3.14.0 sind Verweise ins Leere und jeder Wert, den auch der
  Bestand meldet, kein Problem mehr (s. u., „Einträge ohne Ziel“ und „Werte älterer Versionen“).
- **Verlauf, Personen, Posteingang:** `action`, `subject`, `note` (Notiz im Verlauf kein Text, v3.15.0), `id`, `status`,
  `assignee_id`, `assignee_former`.
- **Belege** *(v3.1.0)*: `id` und `mime` (Indexeintrag im Topf `attachments`), `unknown:<id>`, `sha256:<id>` und
  `mime:<id>` (Datei im Topf `attachment_files`, s. u.), `size:<id>` (Datei größer, als die App einen Beleg annimmt:
  Foto 3 MB, PDF 10 MB, v3.15.0), `invalid:<id>` (Viertelstundenreihe).

*(v3.13.0)* Was der Import annimmt, schreibt er so, wie die Schreibwege speichern: ein Wahrheitswert `"false"` als
`false`, eine Zahl `"12,5"` als `12.5`. Eine Sicherung aus der App ändert sich dabei nicht.

*(v3.14.0)* **Auch Temperaturen und Einstellungen** liest der Import wie die Schreibwege: „12,5“ und „12.5“ werden die
Zahl 12,5, an einer Einstellung die Zahl, die `PATCH /api/settings` speichern würde. Bis v3.13 wies er „12,5“ als
Temperatur ab, schrieb „12.5“ als Text und übernahm Einstellungen roh (etwa „182,5“ m² als Text). Bei Temperaturen nennt
er einen Fund je Tag, nicht mehr nur den ersten, auch nach einer unbrauchbaren Einstrahlung (bis v3.13 endete die
Prüfung dort). **Eine Tankgröße 0 nimmt er an**, keine eigene ältere Sicherung wird
deshalb abgewiesen; die Diagnose nennt sie als Hinweis (s. „Werte einer älteren Version“ unter /api/health).
<!-- /doc-claim -->

<!-- doc-claim: backup-unlinked -->
*(v3.14.0)* **Einträge ohne Ziel: „Was die App exportiert, spielt sie wieder ein.“** Verweist ein Eintrag auf einen
Zähler, Elternzähler oder eine Gruppe, die es nach dem Einspielen nicht gibt (eine Ablesung, Lieferung, ein Zeitraum,
eine Rechnung oder ein Vertrag an einem solchen Zähler bzw. einer solchen Gruppe, ein Zähler mit einem solchen
Elternzähler oder in einer solchen Gruppe, eine Lieferung ganz ohne Tank), spielt der Import ihn **wie gesichert** ein:
nichts gelöscht, nichts verändert. Der Bericht, auch der des Trockenlaufs, zählt solche Einträge unter `unlinked` je
Verbrauchsart und Topf (ohne solche Einträge `{}`); die Vorschau der App nennt sie als Hinweis. Danach meldet sie der
Bestand wie vorher (`data_issues`, Art `reference`, Wirkung `notice`). Bis v3.13 wies der Import sie als
`reference:<feld>` ab, auch die eigene Sicherung eines Bestands mit solchen Einträgen aus einer älteren Version, jeden
Snapshot davon und damit „Beispielhaushalt verlassen → Zum Stand davor“.

**Werte älterer Versionen:** Ebenso übernimmt der Import Werte, die die Schreibwege heute abweisen und die der Bestand
meldet (ein Stand im Jahr 0150, ein Wahrheitswert „womöglich“, eine Notiz als Objekt, ein Betrag −7,5, ein
Fälligkeitstag 40, eine Temperatur „warm“ …), **wie gesichert**. Der Bericht zählt die betroffenen Einträge unter
`outdated` je Topf (`strom/readings`, `settings`, `temperatures` …; ohne solche Einträge `{}`), die Vorschau nennt sie als
Hinweis, danach meldet sie der Bestand mit ihrer Wirkung (`data_issues`). Abgewiesen bleiben Fehler der Form (ein Topf,
der keine Liste ist, ein Eintrag, der kein Objekt ist, ein fehlender Pflichtteil `missing:<feld>`, eine doppelte Kennung
`duplicate_id`, eine Kennung mit unzulässigen Zeichen), die Belege und Werte, die der Bestand nicht prüft (etwa der
Rhythmus eines Termins oder der Betrag einer Auszahlung). Bis v3.13 wies der Import jeden dieser Werte ab, auch in der
eigenen Sicherung. Das Personenverzeichnis gleicht er wie bisher ab: Ein zu langer Name kommt gekürzt an.

```json
{ "success": true, "data": { "utilities": { "heizoel": { "meters": 1, "deliveries": 4 } }, "problems": [],
  "unlinked": { "heizoel": { "deliveries": 3 } }, "outdated": { "heizoel/deliveries": 1 }, "dry_run": true } }
```
<!-- /doc-claim -->

Mit `?dry_run=1` endet der Import nach der
Prüfung und liefert den Bericht (Anzahlen je Topf, `untouched` = nicht in der
Sicherung enthaltene und daher unveränderte Töpfe, seit v3.14.0 `unlinked` und `outdated`). Weitere Änderungen: Die Hülle
von `GET /api/backup/export` (`{success, data}`) wird ausgepackt; scheitert
eine Datei mitten im Schreiben, werden die schon geschriebenen zurückgesetzt;
`recommendations_dismissed` gehört seit v2.6.0 zur Sicherung.

**Belege in der Sicherung *(v3.1.0)*.** Das Format bleibt `3.0`. Neu sind der Topf
`attachments` (der Index) und der Schlüssel `attachment_files` mit dem Inhalt
jeder Datei, base64-kodiert: `{"att_…": "<base64>"}`. Ältere Versionen
übergehen den unbekannten Schlüssel.

- `GET /api/backup/export?attachments=0` lässt die Dateien weg, der Index
  bleibt. Gedacht für eine schnelle Sicherung der Zahlen: Wer eine solche
  Sicherung einspielt, hat Verweise auf Fotos ohne Datei (`404` beim Abrufen).
- Export und Snapshot werden Datei für Datei gestreamt; der Export behält die
  Hülle `{success, data}`. *(v3.15.0)* `GET /api/backup/export?download=1` liefert dieselbe Sicherung ohne Hülle als
  Datei zum Speichern (`Content-Disposition: attachment`); so lädt die Oberfläche sie herunter.
- *(v3.15.0)* **Einspielen Datei für Datei:** Upload und gespeicherte Sicherung werden gestreamt gelesen. Die Töpfe
  gehen durch `json_decode` wie bisher, jeder Beleg wird beim Lesen nur gemessen (Prüfsumme, Größe, erste Bytes) und
  erst nach Snapshot und Merker von seiner Stelle in der Datei noch einmal gelesen, geprüft und geschrieben. Der
  Speicher wächst nicht mehr mit den Belegen; Töpfe und Viertelstundenreihen liest die App wie bisher auf einmal. `POST /api/backup/import` nimmt bis **1 GB** an (alle anderen großen
  Routen 256 MB); über `post_max_size` antwortet die App mit `413` und `errors.backup.uploadTooLarge` (Größe, Grenze,
  Weg über die Datei auf dem Server). Kaputtes JSON bleibt `400` `errors.http.bodyInvalid`, auch ohne JSON-Typ.
- Der Import prüft jede Datei **vor dem ersten Schreiben**: Sie braucht einen
  Indexeintrag (`unknown:<id>`), ihre SHA-256-Prüfsumme muss stimmen
  (`sha256:<id>`) und ihr Inhalt zum Typ im Index passen (`mime:<id>`).
  Geschrieben werden erst die Belege, dann der Index; eine schon vorhandene
  Datei gleicher ID bleibt unberührt, *(v3.15.1)* wenn ihr Inhalt stimmt: Eine
  beschädigte Datei ersetzt das Einspielen. Der Bericht zählt die Dateien unter
  `attachment_files`.
- Snapshots enthalten die Belege ebenfalls — `data/backups/` wächst also mit
  jedem Foto, je Snapshot einmal. Eine Sicherung mit Belegen ist größer als die
  Dateien selbst (base64: rund ein Drittel mehr); Grenzen für den Upload beim
  Einspielen: [Webserver](../betrieb/webserver.md).

<a id="damaged-receipts"></a>
**Beschädigte Belege *(v3.15.1, GitHub #142)*.** Was die App exportiert, spielt sie wieder ein, auch wenn die Datei eines
Belegs auf der Platte beschädigt ist (abgebrochenes Schreiben, Fehler des Datenträgers). Jede Sicherung prüft die Dateien
vorher gegen die Prüfsumme im Index. Ein beschädigter oder nicht lesbarer Beleg bleibt samt Eintrag draußen, alles andere
ist vollständig. Bis v3.15.0 stand er mit in der Datei, und der Import wies die ganze Sicherung mit `sha256:<id>` ab;
eine so entstandene Sicherung weist er weiterhin ab.

- **Genannt** wird er unter `attachments_damaged` als Liste `{id, name}`: in der Antwort von `POST /api/backup/snapshot`,
  im Bericht des Einspielens und des Beispielhaushalts (er fehlt dann in der Sicherung davor) und in der Sicherung selbst.
  Den Schlüssel gibt es nur, wenn etwas fehlt; der Import übergeht ihn.
- **Danach** nennen ihn `/api/health` (`checks.attachments`) und „Zu tun“ (`attachment_damaged`), bis er gelöscht ist oder
  eine gute Sicherung ihn zurückbringt.
- **Fehlt die Datei ganz**, etwa nach dem Einspielen einer Sicherung mit `?attachments=0`, ist das kein Schaden: Der
  Eintrag geht wie bisher in die Sicherung.
- **Änderungen während des Schreibens** (ein Beleg wird gelöscht, die erste Viertelstunde einer Reihe kommt an) machen die
  Datei nicht mehr unbrauchbar: Belege und Reihen folgen dem Verzeichnis, das in der Sicherung steht. Eine beschädigte
  Reihe fehlt ebenfalls; den Schaden meldet `/api/health` unter `files`.

**Ladevorgänge in der Sicherung *(v3.2.0)*.** Neuer Topf `ev_sessions` (Format bleibt
`3.0`); jeder Eintrag braucht `id`, `meter_id`, `date` und `charged_kwh`, und
`date` muss ein Kalenderdatum sein. Eine ältere Sicherung ohne den Topf lässt die
gespeicherten Ladevorgänge unverändert (`untouched`). Personen und Passwörter
(`auth.json`) gehören weiterhin nicht zur Sicherung.

**Verlauf in der Sicherung *(v3.4.0)*.** Neuer Topf `activity` (Format bleibt `3.0`);
jeder Eintrag braucht `id`, `action` (`done`, `auto_done`, `dismissed`),
`subject` mit `kind` und `occurrence` und `done_on` als Kalenderdatum. Die
Namen der Personen stehen darin als Momentaufnahme. Eine ältere Sicherung ohne
den Topf lässt den Verlauf unverändert (`untouched`).

**Viertelstundenreihen in der Sicherung *(v3.3.0)*.** Das Format bleibt `3.0`. Neu
sind der Topf `intervals` (der Index `intervals.json` samt `samples`) und der
Schlüssel `interval_files` mit jeder Reihe des Index:
`{"<id>": {id, kind, year, step, start, values}}`. Er steht immer in der Sicherung,
auch mit `?attachments=0` und in jedem Snapshot — eine Reihe ist Daten, kein
Beleg, und belegt als Datei bis zu rund 250 KB je Jahr.

- Beim Einspielen braucht jede Reihe eine gültige ID, einen Eintrag im Index
  der Sicherung und eine Liste `values`; sonst meldet die Prüfung `invalid:<id>`
  (Topf `interval_files`, kein Objekt: `not_an_object`), und nichts wird
  eingespielt. Der Bericht zählt die Reihen unter `interval_files`.
- Bringt die Sicherung den Topf `intervals` mit, werden danach Reihen ohne
  Eintrag im neuen Index gelöscht — nach einem Haushaltswechsel liegen keine
  Reihen des vorigen herum. Ohne den Topf bleiben die vorhandenen Reihen
  unverändert (`untouched`).

#### Wieder in Betrieb nach dem Einspielen *(v3.14.0)*

Eine Sicherung bringt bewusst nicht mit, was auf dem Gerät bleibt: Zugänge,
Passwörter, Sitzungen und API-Schlüssel (`auth.json`), den Schlüssel fürs
Auslesen in der Cloud und das Geheimnis der Benachrichtigungen. Auf derselben
Installation bleiben sie beim Einspielen erhalten, auf einer neuen fehlen sie.
Deshalb setzt ein erfolgreiches Einspielen (`POST /api/backup/import` ohne
`dry_run`, `POST /api/backup/snapshots/{name}/restore`) in den Einstellungen den
Merker `restore_followup`:

```json
{ "at": "2026-11-29T10:15:00+01:00", "source": "file", "done": [] }
```

`source` ist `file` oder `snapshot`; `done` nennt die Punkte, die jemand von Hand
erledigt hat (`access`, `haToken`, `aiKey`, `connections`). Ein Beispielhaushalt,
sein Verlassen, der Trockenlauf und eine abgewiesene Sicherung setzen keinen
Merker; ein Merker aus der Sicherung selbst wird ersetzt. `GET /api/settings`
zeigt ihn (sonst `null`), `PATCH /api/settings` ändert ihn nicht
(`ignored_keys`). Solange er steht, zeigt die Liste „Erste Schritte“ vor den
Grundlagen die Gruppe „Wieder in Betrieb“. `POST /api/backup/followup
{"done": "<punkt>"}` erledigt einen Punkt von Hand (ohne Merker: `null`, nichts
geändert; ein unbekannter Punkt: `400` `errors.settings.valueInvalid`),
`DELETE /api/backup/followup` nimmt den Merker weg; beide nur Verwalter, Antwort
`{"restore_followup": …}`.

### Beispielhaushalte *(v3.2.0)*

Neben dem bisherigen Demo-Haushalt mit allen Verbrauchsarten (jetzt
„Schaufenster“, `showcase`) gibt es fünf Beispielhaushalte, je einen für eine
Persona des Einrichtungsassistenten
([Einrichtung](../einstieg/einrichtung.md)). Klasse C.

`GET /api/demo/status`:

```json
{ "available": true, "is_empty": true,
  "personas": ["mieterin", "etw-fernwaerme", "eigenheim-klassisch", "eigenheim-modern", "wohnung-balkonkraftwerk", "showcase"],
  "household": null }
```

- `available`: Das Schaufenster liegt bei.
- `is_empty`: noch nichts im Haushalt. *(v3.14.0)* Es zählt jeder Topf der
  Sicherung (`BackupService::TOP_POTS`, `UTILITY_POTS`), auch Zähler, Gruppen,
  Rechnungen, Personen, Termine, Belege und der Posteingang; nicht als Daten
  gelten Einstellungen, Temperaturen, Börsenpreise (je Monat und je
  Viertelstunde) und Personen mit Zugang. Bis v3.13 zählten nur Ablesungen,
  Lieferungen, Zeiträume und Verträge (seit v3.2.0, weil jede Neuinstallation
  Standardzähler hatte); ein Haushalt nur mit Zählern, Rechnungen oder Personen
  galt als leer.
- `personas`: die Beispielhaushalte, deren Datei vorliegt; `showcase` steht
  immer darin.
- `household` *(v3.14.0)*: der geladene Beispielhaushalt `{persona, loaded_at, snapshot, before, climate_normal, snapshot_available, held, backup, own_house}`, sonst `null` (Markierung, s. u.; `climate_normal` seit v3.15.0).
  `backup`: der Snapshot des Rückwegs wie in `GET /api/backup/snapshots` (`{name, size, created_at, reason}`), fehlt er
  `null`; `own_house`: unter dem Beispiel liegt ein eigenes Haus mit Daten, und der Rückweg ist da (dann nennt der Dialog
  „Verlassen“ es bei `to: empty`).

`POST /api/demo/import` — Body `{force?, persona?}`, nur Verwalter:

| `persona` | Haushalt |
|---|---|
| `mieterin` | Mietwohnung: Strom, Heizwärme aus der monatlichen Verbrauchsinfo, Warm- und Kaltwasser, Mietverhältnis mit Nebenkostenabrechnungen |
| `etw-fernwaerme` | Eigentumswohnung mit Fernwärme (eigener Liefervertrag) und Strom |
| `eigenheim-klassisch` | Einfamilienhaus mit Gas, Strom und Wasser samt Gartenzähler |
| `eigenheim-modern` | Wärmepumpe, PV mit Speicher, Wallbox mit Ladevorgängen aus evcc |
| `wohnung-balkonkraftwerk` | *(v3.15.0)* Wohnung zur Miete mit Strom und einem Balkonkraftwerk ohne Einspeisezähler (Erzeugung als Tagesstände aus Home Assistant, Anschaffungspreis) |
| `showcase` oder leer | das Schaufenster mit allen Verbrauchsarten |

- Unbekannte Persona → `400` `errors.demo.personaUnknown`; sind schon Daten
  da und fehlt `force: true` → `400` `errors.demo.dataExists`.
- Ein Beispielhaushalt ersetzt den **ganzen** Haushalt: alle Töpfe aller
  Verbrauchsarten, auch die, die er nicht nutzt. Vorher legt die App einen
  Snapshot des jetzigen Stands an (`pre-demo-`; zurück mit `POST /api/demo/leave`). Die Nutzungsstufe (`ui_level`) bleibt;
  `setup_pending` wird `false`, `setup_persona` die geladene Persona.
- Antwort: der Bericht wie beim Einspielen einer Sicherung, dazu `demo_import: true` und
  `persona`; *(v3.14.0)* `snapshot`: der Rückweg (s. u.); *(v3.15.0)* `backup`: die Sicherung dieses Einspielens wie in
  `GET /api/backup/snapshots` (`{name, size, created_at, reason}`, sonst `null`), die Meldung nach dem Laden nennt sie
  mit Anlass und Zeitpunkt statt des Dateinamens. Der Snapshot vor
  dem Einspielen heißt seit v3.14.0 `pre-demo-…` (Anlass `demo`, eigene
  Aufbewahrung), bis v3.13 `pre-restore-…`.

**Markierung und Verlassen** *(v3.14.0)*. Ein geladener Beispielhaushalt ist
markiert: `demo_household` `{persona, loaded_at, snapshot, before, climate_normal}` in den
Einstellungen, lesend in `GET /api/settings` (sonst `null`; `PATCH` ändert es
nicht, `ignored_keys`) und als `household` in `GET /api/demo/status` (dazu
`snapshot_available`). `snapshot` ist der Stand **vor dem ersten**
Beispielhaushalt: Ein Wechsel zu einem anderen Beispiel behält ihn, ebenso
*(v3.14.0)* `before` `{state, data}`: der Zustand des Hauses davor (`new`,
`setup`, `ready`, `restored`; `demo`, wenn der Rückweg selbst ein Beispiel ist)
und ob Daten darin waren; eine Markierung ohne diese Angabe hat `null`.
*(v3.15.0, #112)* `climate_normal`: ob vor dem ersten Beispiel ein Klimanormal da war (`true`, `false`; `null` bei einer
Markierung von vor v3.15.0). Das Normal ist kein Topf der Sicherung; das eigene liegt bis zum Verlassen unverändert in
`climate_normal_before_demo.json` (ebenso kein Topf), dort auch der Zwischenstand des Wetterabgleichs
(`weather_sync.json`). Solange
die Markierung steht, räumt die Aufbewahrung diesen Snapshot nicht weg.
Bearbeiten des Beispielhaushalts lässt die Markierung stehen. Die KI liest sie
in `get_overview` (`demo_household`, nur wenn geladen).

`POST /api/demo/leave` — Body `{to}`, nur Verwalter:

| `to` | Wirkung |
|---|---|
| `before` | spielt den gemerkten Snapshot ein (wie `POST /api/backup/snapshots/{name}/restore`, mit Snapshot `pre-restore-…` des Beispiels davor). Sprache, Land, Währung, Zeitzone, Einheit des Brennwerts und Nutzungsstufe bleiben, wie sie jetzt sind. Fehlt der Snapshot (von Hand gelöscht, Sicherung aus einer anderen Installation): `409` `errors.demo.snapshotMissing` mit `detail.alternative: "empty"`, nichts geändert |
| `empty` | wie `POST /api/household/reset` mit `mode: empty` (Snapshot `pre-reset-…`), ohne Bestätigungswort: Die Markierung zeigt, dass nur ein Beispiel geleert wird. *(v3.14.0)* Die eigenen Verbindungen (KI, evcc, Benachrichtigungen, Texterkennung und die übrigen Einstellungen, die „Ganz leer“ behält) kommen aus dem Stand davor, nicht aus dem Beispiel |

Ohne Markierung antwortet `POST /api/demo/leave` mit `409`
`errors.demo.notLoaded` (sonst wäre `empty` ein „Neu anfangen“ ohne
Bestätigung); ein anderes Ziel ist `400` `errors.demo.leaveTargetInvalid`.
Danach ist die Markierung weg: Der Stand vor dem ersten Beispiel trägt keine
(war er selbst ein Beispiel, trägt er dessen Markierung). *(v3.15.0, #112)* Auf beiden Wegen kommt das Klimanormal von
vor dem ersten Beispiel zurück (war keins da, geht das des Beispiels); „Zum Stand davor“ bringt dazu den Zwischenstand des
Wetterabgleichs zurück (oder keinen) und stellt den Datenordner so Datei für Datei wieder her. *(v3.15.0, #112)* Liegt
ohne Markierung genau das Normal der Beispiele im Datenordner und rechnet am eingestellten Standort (etwa nach dem
Verlassen vor v3.15), zeigt „Zu tun“ den Hinweis `climate_normal_sample` (Standort prüfen). Eine Markierung ohne `climate_normal` lässt das Normal, wie es ist. Antwort:

```json
{ "left": true, "to": "before", "restored": "pre-demo-2026-11-28_101500.json", "snapshot": "pre-restore-2026-11-28_103000.json",
  "held": { "total": 3, "applied": 3, "failed": 0 },
  "backup": { "name": "pre-restore-2026-11-28_103000.json", "size": 48211, "created_at": "2026-11-28T10:30:00+01:00", "reason": "restore" } }
```

*(v3.14.0)* `backup`: die Sicherung, auf die die Meldung danach zeigt, wie in `GET /api/backup/snapshots`. Bei
`to: before` der Snapshot des Beispiels; bei `to: empty` mit eigenem Haus unter dem Beispiel der Rückweg, in dem es
liegt (`own_house: true`), sonst der Snapshot `pre-reset-…`.

**Stände aus Home Assistant im Beispielhaushalt** *(v3.14.0)*. Solange die
Markierung steht, nimmt `POST /api/ingest` Stände an und stellt sie für das
eigene Haus zurück (`202`, `status: held`; im Stapel `held` je Eintrag und als
Zahl), geprüft wie jeder Stand bis auf den Zähler. Ein Stand ohne
Zeitstempel ersetzt den wartenden desselben Zählers am selben Tag (wie der
Ingest selbst); Stände mit Zeitstempel bleiben alle. Sie stehen im Topf
`ingest_held` der Sicherung und wandern mit dem Beispiel in jeden Snapshot; ein
Wechsel zu einem anderen Beispiel behält sie. `to: before` trägt sie nach dem
Einspielen über den gewohnten Weg des Ingest in Stapeln ins eigene Haus ein (`held`:
`total`, `applied`, `failed`; was zu keinem Zähler passt, steht im Snapshot
`pre-restore-…`). `to: empty` behandelt sie wie die übrigen eigenen Daten: Das
leere Haus hat sie nicht, der Snapshot `pre-reset-…` hält sie (`applied: 0`).
Wie viele warten, nennen `household.held` in `GET /api/demo/status` und
`household_state.held` in `GET /api/settings`; höchstens 2.000 (rund fünf
Tage Viertelstunden eines Zählers), darüber `409` `errors.ingest.heldFull`.

### Doku in der App: `GET /api/docs` *(v3.4.0)*

Die Hilfe liest die Dokumentation vom eigenen Server — dieselben
Markdown-Dateien wie auf GitHub, im Stand dieses Release — und rendert sie
selbst (`public/js/lib/markdown.js`, Ansicht `#/help/doc/<pfad>`).

`GET /api/docs?path=anleitungen/kalender.md`

```json
{ "path": "anleitungen/kalender.md", "lang": "de", "mirror": "en/anleitungen/kalender.md",
  "root_files": ["CHANGELOG.md", "CONTRIBUTING.de.md", "CONTRIBUTING.md", "CREDITS.md",
                 "LICENSE", "SECURITY.md", "TRADEMARKS.md"],
  "markdown": "# Kalender …" }
```

- `path` ist ein Schlüssel der **Freigabeliste**: Seiten unter `docs/`
  (englisch unter `en/`) ohne die Weiterleitungen alter Pfade, dazu eine feste
  Liste von Dateien im Wurzelverzeichnis als `root/<name>` — `CHANGELOG.md`
  (und `CHANGELOG.en.md`, sobald es sie gibt), `CONTRIBUTING.md`,
  `CONTRIBUTING.de.md`, `SECURITY.md`, `CREDITS.md`, `TRADEMARKS.md`, `LICENSE`.
- `lang` ist `de`, `en` oder `mul` (beide Sprachen in einer Datei), `mirror`
  dieselbe Seite in der anderen Sprache oder `null`. `root_files` nennt die
  ausgelieferten Dateien des Wurzelverzeichnisses: Links der Doku dorthin
  bleiben in der App, alle anderen Dateien des Repositorys (etwa `roadmap.md`
  oder die Vorlagen unter `deploy/`) öffnen GitHub im Tag dieser Version.
- Alles andere — `..`, `%2e%2e`, absolute Pfade, `docs/…`, unbekannte Seiten —
  ergibt `404` `errors.docs.notFound`. Der Pfad wird nie mit einem Verzeichnis
  verkettet, symbolische Links stehen nicht in der Liste. Eine Weiterleitung
  (alter Pfad seit v2.14.0) nennt ihr Ziel in `detail.moved_to`; die App folgt
  ihm.
- `GET /api/docs/asset?path=ui/screenshots/dashboard.png&v=<Version>` liefert nur
  PNG unter `docs/ui/screenshots/`, mit `Content-Type: image/png`, und seit v3.12.0
  die erzeugten SVG unter `docs/ui/wegweiser/`, mit `image/svg+xml` und einer
  `Content-Security-Policy` mit `sandbox`; beides mit
  `X-Content-Type-Options: nosniff`. Mit der Version dieses Release in `v`
  gilt `Cache-Control: private, max-age=31536000, immutable`, sonst
  `private, no-cache`.
- Anmeldung wie jede andere Route — die Doku ist nicht öffentlich. Der Service
  Worker hält gelesene Seiten und ihre Bilder offline vor.
- Direkt unter `/docs/…` bleibt die Doku gesperrt (Apache, nginx,
  `router.php`). Im Docker-Image liegt sie seit v3.4.0, ohne
  `docs/assets/promo/`.

### `GET|HEAD /api/health` *(N1003; v2.6.0 erweitert)*

```json
{ "status": "ok", "version": "2.10.0", "schema_version": "1.6.0",
  "data_initialized": true,
  "data_dir_writable": true, "migrations_pending": 0,
  "data_initialized_at": "2026-09-24T23:58:03+02:00",
  "php_version": "8.4.12", "timezone": "Europe/Berlin",
  "last_ingest": { "m_strom_main": "2026-09-20" },
  "checks": {
    "data_dir_writable": { "ok": true, "level": "ok" },
    "schema":            { "ok": true, "level": "ok" },
    "files":             { "ok": true, "level": "ok", "corrupt": [] },
    "disk":              { "ok": true, "level": "ok", "free_mb": 736175 },
    "temp_files":        { "ok": true, "level": "ok", "removed": 0 },
    "restore":           { "ok": true, "level": "ok" },
    "attachments":       { "ok": true, "level": "ok" } } }
```

*(v3.12.0)* `checks.restore`: Brach ein Einspielen (Sicherung, Snapshot, Beispielhaushalt) mittendrin ab, weil der
Prozess endete (Abbruch, Speicher- oder Zeitlimit), kann der Haushalt aus alten und neuen Dateien bestehen. Dann
`{ "ok": false, "level": "degraded", "interrupted_at": "…", "snapshot": "pre-restore-….json" }`: Die Sicherung
von vorher stellt `POST /api/backup/snapshots/{name}/restore` wieder her; ein vollständiges Einspielen räumt die
Meldung ebenfalls ab.

*(v3.15.1)* `checks.attachments`: Ist die Datei eines Belegs beschädigt, steht hier
`{ "ok": false, "level": "degraded", "damaged": ["att_…"] }`: Er fehlt in jeder neuen Sicherung
([Beschädigte Belege](#damaged-receipts)). Der Aufruf vergleicht nur die Größe; was allein die Prüfsumme zeigt,
nennt er, sobald eine Sicherung es gefunden hat.

`status` ∈ `ok` · `degraded` (ausstehende Migration, unter 50 MB frei, abgebrochenes Einspielen, beschädigter Beleg) ·
`error` (nicht schreibbar, beschädigte Datei, Daten neuer als die App, unter
5 MB frei) — bei `error` mit HTTP `503`, damit Docker-HEALTHCHECK und Monitore
die Störung erkennen. `migrations_pending` zählt seit v2.6.0 die
ausstehenden Migrationsschritte (bis v2.5.3 nur `0` oder `1`; `0` heißt
weiterhin „nichts zu tun"). Ist die Anmeldung eingeschaltet und der Aufrufer
nicht angemeldet, gibt es nur `{status, version}`.

*(v3.13.0)* **Frisches Datenverzeichnis:** `data_initialized` ist `false`, solange das Verzeichnis leer ist.
`/api/health` legt es nicht an (seit v3.12.0); das tut der erste gewöhnliche Aufruf, etwa der erste Browser.
Bis dahin meldet `schema_version` das Schema, das dieser Aufruf anlegt (ohne Migration), und
`data_initialized_at` ist `null`; `status` bleibt `ok`. Bis v3.12 stand dort `"?"`, für einen Monitor nicht
von einer beschädigten `meta.json` zu unterscheiden.

<!-- doc-claim: health-data-issues -->
*(v3.13.0)* **Werte einer älteren Version:** `data_issues` `{ "count": 3, "kinds": { "date_range": 1, "setting": 2 } }`
zählt gespeicherte Werte, die die Schreibwege heute abweisen (ein Stand im Jahr 0150, ein Vertragsende als Liste,
`forecast_model: []` …), mit ihren Arten wie beim Einspielen einer Sicherung (s. o.). **Die App rechnet ohne sie weiter:** Ein
Datensatz ohne brauchbares Pflichtfeld (Tag, Stand, Beginn) fällt aus der Rechnung, ein anderes Feld gilt als nicht
eingetragen, eine Einstellung mit ihrer Vorgabe; die Dateien bleiben, wie sie sind. Deshalb steht `data_issues`
**nicht** unter `checks` und ändert `status` nicht: **HTTP bleibt `200`**, der HEALTHCHECK im Container kippt nicht
auf „unhealthy“. Die Liste mit Topf, Kennung und Fund nennt `GET /api/diagnostics` unter `data_issues` und die Seite
„Diagnose“. Ohne Anmeldung (bei eingeschalteter Anmeldung) gibt es das Feld nicht.

*(v3.14.0)* **`count` ist die Summe der Arten,** also jeder gemeldete Wert: Zwei Funde an einer Ablesung zählen 2. Bis
v3.13 zählte `count` die Datensätze mit Fund. **Temperaturen** gehören dazu (Topf `temperatures`, Kennung der Tag, ein
Fund je Tag mit den Arten beim Einspielen einer Sicherung, etwa `value:2025-01-10.avg` für `avg: "warm"`): Ein Tag mit unbrauchbarer
Temperatur fällt aus der Rechnung wie ein Tag ohne Eintrag (bis v3.13 rechnete „warm“ als 0 °C), eine unbrauchbare
Einstrahlung gilt als nicht eingetragen. **Eine Tankgröße 0** an Heizöl oder Pellets ist ein Hinweis
(`tank_capacity`), **ebenso ein Tank ganz ohne Größe** (das Feld fehlt oder ist leer): Ohne Größe fehlen Füllstand in
Prozent und Tank-Warnung.
<!-- /doc-claim -->

*(v3.13.0)* <!-- doc-claim: data-issues-parity --> **Dieselben Funde wie der Import des eigenen Exports:** dazu
Verweise ins Leere (`reference:<feld>`, etwa ein Elternzähler oder eine Gruppe, die es nicht gibt), Freitext über
seiner Höchstlänge (`too_long:<feld>`) und eine Einstellung, die ihr Leser nachsichtig liest (`setting:advance_due_day`
außerhalb 1 bis 31, gerechnet wird geklemmt). Diese Werte rechnet die App, wie sie gespeichert sind. Jeder Fund der
Liste nennt seine Wirkung `effect`: `excluded` (aus der Rechnung), `field` (das Feld gilt als nicht eingetragen),
`default` (Vorgabe der Einstellung) oder `kept` (bleibt, wie gespeichert). Bis v3.12 meldete der Bestand diese Werte
nicht, und erst das Einspielen einer Sicherung scheiterte an ihnen. *(v3.14.0)* **Der Import nennt sie als Hinweis,
nicht als Problem:** Er übernimmt jeden dieser Werte wie gesichert und zählt die Einträge, Verweise ins Leere unter
`unlinked`, die übrigen unter `outdated` (bis v3.13 wies er sie ab). Verweise ins Leere haben im Bestand die Wirkung
`notice` (bis v3.13 `kept`). Die Tankgröße 0 (`tank_capacity`) meldet nur der Bestand, mit der Wirkung `notice`; der
Import nimmt sie ohne Hinweis an. Bis v3.13 nannte der Import nach einem Tag mit unbrauchbarer Einstrahlung
(`value:<tag>.rad`) keine weiteren Temperaturtage; seit v3.14.0 zählt er jeden wie der Bestand. <!-- /doc-claim -->

### Parametergrenzen *(v2.6.0)*

Bisher still übernommen, jetzt `400` mit `code` und — bei der Prognose —
`detail {param, value, range}`:

| Endpunkt | Parameter | erlaubt |
|---|---|---|
| `…/forecast` | `forecast_months` | 1–60 |
| | `temp_offset` | −30 bis +30 °C |
| | `price_factor` | 0–10 |
| | `model` | `linear`, `polynomial`, `robust`, `segmented`, `sigmoid` |
| | `co2_scenario_eur_t` | 0–1000 €/t, leer = aus (v3.1.0) |
| | `co2_scenario_from` | 2021–2100 (v3.1.0) |
| `/api/co2-costs`, `/api/co2-split`, `/api/reports/co2-split.pdf` | `year` | 2021–2100, Standard Vorjahr, sonst `errors.co2.yearInvalid` (v3.1.0) |
| `…/bill-check` | `from`, `to` | ISO-Datum, `from` < `to`, sonst `errors.billCheck.invalidRange` |
| `/api/reports/yearly.pdf` | `year` | 2000–2100 |
| | `inline` | `1` = anzeigen statt herunterladen (v2.11.0) |
| `/api/reports/yearly` | `year` | 2000–2100 (v3.1.0) |
| `/api/reports/yearly…` | `utilities` | kommagetrennte Verbrauchsarten, sonst `errors.common.unknownUtility` (v3.4.0) |
| | `lang` | Sprachcode; unbekannt = Sprache der Anfrage (v3.4.0) |
| | `detail` | `1` = mit Anhang (v3.4.0) |
| `/api/reports/ev-charging…` | `year` | 2017–2100, Standard Vorjahr, sonst `errors.evReport.yearInvalid` (v3.1.0) |
| | `method` | `contract`, `flat`, sonst `errors.evReport.methodInvalid` |
| | `flat_ct` | 0–200 ct/kWh, sonst `errors.evReport.flatInvalid` |
| `/api/ev-sessions` | `year` | 2017–2100 oder leer (alle Jahre), sonst `errors.evReport.yearInvalid` (v3.2.0) |
| `…/import-evcc`, `…/sync-evcc` | `counters` | `auto` (Standard), `energy`, `none`, sonst `errors.evcc.countersInvalid` (v3.2.0) |
| `/api/heat-pump` | `year` | 1990–2100, Standard Vorjahr, sonst `errors.heatPump.yearInvalid` (v3.1.0) |
| `/api/flexibility`, `…/sync-smard-intervals` | `year` | 2018–2100, Standard Vorjahr, sonst `errors.flexibility.yearInvalid` (v3.3.0) |
| `…/sync-smard-intervals` | `month` | optional 1–12: nur dieser Monat (die Oberfläche lädt Monat für Monat mit Fortschritt), sonst `errors.flexibility.monthInvalid` (v3.5.1) |
| `POST /api/ingest` | `timestamp` | ISO 8601 mit Zeitzone oder leer, sonst `errors.ingest.timestampFormat` (v3.3.0) |
| `/api/energy-flow/day` | `date` | Kalendertag JJJJ-MM-TT, Jahr 2000–2100, Pflicht, sonst `errors.energyFlow.dateInvalid` (v3.5.0) |
| `/api/energy-flow/typical-day` | `month` | JJJJ-MM, Jahr 2000–2100, Pflicht, sonst `errors.energyFlow.monthInvalid` (v3.5.0) |
| `/api/benchmarks/comparison` | `year` | Jahreszahl, Standard Vorjahr (v3.1.0) |
| `/api/export/…` | `format` | `1` (Standard) oder `local`, sonst `errors.export.formatInvalid` (v3.1.0) |
| | `lang` | Sprachkürzel für `format=local`; unbekannt = Standardsprache |
| `POST /api/temperatures` | `avg`, `min`, `max` | Zahlen, Pflicht |
| `…/sync-open-meteo` | `start`, `end` | ISO-Datum, `start` ≤ `end` |

> Vollständige Beispiele zu Auth + Ingest und die Schritt-für-Schritt-Einrichtung
> in Home Assistant: [`docs/HOME-ASSISTANT.md`](../anleitungen/home-assistant.md) und
> [`docs/API.md`](api-beispiele.md).

### Zählergruppen *(F1006, v1.8.0)*

`GET/POST /api/utility/{u}/meter-groups`, `PATCH/DELETE …/{groupId}` sowie
`POST …/meter-groups/merge` („Zu Gruppe zusammenfassen“). Mitgliedschaft wird über
`meter_group_id` am Zähler gesetzt, nicht in der Gruppe. Seit v3.1.0 kann eine
Gruppe einen Vertrag tragen, und die Auswertungen gibt es für die ganze Gruppe
(`…/meter-groups/{id}/consumption` usw., [Gruppenvertrag](#gruppenvertrag-v310));
löschen lässt sie sich dann erst, wenn kein Vertrag mehr an ihr hängt.
Subzähler werden über `parent_meter_id` am Zähler verknüpft (siehe
[Datenmodell](datenmodell.md) und
[Meter-Topologie](../verstehen/13-meter-topologie.md)).

---

[← Architektur](../entwicklung/architektur.md) ·
[Datenmodell →](datenmodell.md)
