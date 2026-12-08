# Funktionsliste: Was Energietracker kann

**Deutsch** · [English](../en/referenz/funktionsliste.md)

[← Kompendium-Index](../README.md)

<!-- Diese Seite entsteht aus `docs/referenz/funktionen.json` (`node tools/build-funktionen.mjs`). Nicht von Hand ändern. -->

**153 Funktionen in 11 Gruppen, Stand 3.14.0.** Die Gruppen sind die Punkte des Menüs. Je Funktion steht da, was sie dir bringt, seit welcher Version es sie gibt und was davon ein **KI-Assistent** über die KI-Schnittstelle (MCP), **Home Assistant** und **weitere Anbindungen** nutzen können. In der App steht dieselbe Liste mit Filter und Suche unter Hilfe.

- **✓** geht ganz
- **◐** geht zum Teil, der Satz dahinter sagt, was
- **–** geht nicht oder noch nicht

Bei der KI heißt „liest“: Sie holt Zahlen. „schlägt vor“: Sie legt einen Vorschlag an, **geschrieben wird erst, wenn du ihn in der App bestätigst.** „noch nicht“ kann kommen, „bleibt in der App“ ist Absicht (Einstellungen, Personen, Schlüssel, Sicherung, Löschen).

- **KI-Assistent: 63 von 153.** 51 lesen, 12 schlagen vor, 30 davon gehen zum Teil. „Noch nicht“: 35.
- **Home Assistant: 44 von 153** (25 ganz, 19 zum Teil).
- **Weitere Anbindungen: 45 von 153.**

| Gruppe | Funktionen | KI-Assistent | davon Vorschlag | Home Assistant | Weitere Anbindungen |
|---|---|---|---|---|---|
| [Übersicht](#übersicht) | 3 | 3 | 0 | 2 | 0 |
| [Zu tun](#zu-tun) | 15 | 11 | 2 | 9 | 6 |
| [Zählerstände](#zählerstände) | 11 | 4 | 3 | 3 | 7 |
| [Posteingang](#posteingang) | 8 | 4 | 3 | 1 | 3 |
| [Verbrauch](#verbrauch) | 18 | 11 | 0 | 7 | 8 |
| [Kosten & Verträge](#kosten--verträge) | 21 | 14 | 3 | 4 | 5 |
| [Auswertungen](#auswertungen) | 13 | 6 | 0 | 2 | 4 |
| [Haushalt](#haushalt) | 10 | 4 | 1 | 2 | 0 |
| [Verbindungen](#verbindungen) | 21 | 1 | 0 | 11 | 8 |
| [Einstellungen](#einstellungen) | 17 | 0 | 0 | 2 | 4 |
| [Hilfe und Einstieg](#hilfe-und-einstieg) | 16 | 5 | 0 | 1 | 0 |
| **Summe** | **153** | **63** | **12** | **44** | **45** |

Siehe auch: [Was kann ich auf welcher Stufe?](stufen.md), [KI-Assistent anbinden](../anleitungen/ki-assistent.md), [Home Assistant anbinden](../anleitungen/home-assistant.md).

## Übersicht

Der erste Blick: was ansteht, wie der Saldo steht und wie der Verbrauch läuft. Wo: Alltag › Übersicht.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-uebersicht-antworten"></a>**Drei Antworten auf einen Blick** Die Übersicht sagt dir, was zu tun ist, ob du Geld zurückbekommst und ob du mehr oder weniger verbrauchst als im Vorjahr. *(seit 3.2, Übersicht)* | ✓ liest: `get_overview` | ✓ Sensoren, Sensor „Zu tun“. Saldo, Verbrauch seit Jahresbeginn und die Zahl der offenen Punkte stehen als Sensoren bereit. | – |
| <a id="f-uebersicht-kacheln"></a>**Kachel je Verbrauchsart** Je Verbrauchsart siehst du Verbrauch, Kosten und den Trend gegen dieselben Monate im Vorjahr, mit einem kleinen Verlauf. *(seit 1.0, Übersicht)* | ✓ liest: `get_overview`, `get_consumption` | ◐ Sensoren. Verbrauch seit Jahresbeginn und Prognose je Zähler kommen als Sensoren, der Trend gegen das Vorjahr nicht. | – |
| <a id="f-uebersicht-energie-gesamt"></a>**Energie gesamt** Ein Diagramm stapelt je Monat alle Energieträger in Kilowattstunden, ohne Wasser und Sonnenstrom, damit du das ganze Haus auf einmal siehst. *(seit 2.16, Übersicht)* | ◐ liest zum Teil: `get_consumption`. Die KI liest die Monate je Verbrauchsart, die Summe über alle Energieträger bildet nur die Übersicht. | – | – |

## Zu tun

Alles, was auf dich wartet: Fristen, Termine, Hinweise, Post und die Vorschläge deiner KI. Wo: Alltag › Zu tun.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-zutun-offen"></a>**Offene Punkte an einem Ort** Fristen, fällige Ablesungen, Empfehlungen, Hinweise auf deine Rechte und neue Post stehen in einer Liste, das Dringende zuerst. *(seit 2.12, Zu tun › Offen)* | ✓ liest: `get_deadlines`, `get_insights`, `deadlines_check` | ✓ Sensor „Zu tun“, Benachrichtigungen | – |
| <a id="f-zutun-erledigen"></a>**Erledigen mit Rückgängig** Du hakst einen Punkt ab, mit Datum, Notiz und Beleg, und nimmst es zurück, wenn es ein Versehen war. *(seit 3.4, Zu tun › Offen)* | – noch nicht. Die KI sieht mit get_deadlines, was erledigt ist, hakt aber nichts ab. | – | – |
| <a id="f-zutun-termine"></a>**Termine** Wartung, Schornsteinfeger, Eichfrist und eigene Termine, auf Wunsch mit Wiederholung, damit nichts untergeht. *(seit 1.3, Zu tun › Termine)* | ◐ schlägt vor, zum Teil: `get_deadlines`, `propose_document`. Die KI liest die Termine. Einen Termin schlägt sie nur zusammen mit einem Dokument aus dem Posteingang vor, frei anlegen kann sie keinen. | ✓ Sensor „Zu tun“, Benachrichtigungen. Der nächste Termin steht als eigener Sensor bereit. | ✓ Kalender-Abo |
| <a id="f-zutun-fristen"></a>**Kündigungsfristen und Vertragsende** Die App erinnert in drei Stufen bis zum letzten Kündigungstag und sagt, wenn eine Preisgarantie endet oder eine Frist verpasst ist. *(seit 2.3, Zu tun › Offen)* | ✓ liest: `get_deadlines`, `get_contracts` | ✓ Sensor „Zu tun“, Benachrichtigungen | ✓ Kalender-Abo |
| <a id="f-zutun-ablesung-faellig"></a>**Fällige Ablesung** Die App sagt dir, wenn ein Zähler wieder abgelesen werden soll. *(seit 1.0, Zu tun › Offen)* | ✓ liest: `get_overview`, `get_deadlines` | ✓ Sensoren, Benachrichtigungen. Der Sensor „Tage seit Ablesung“ zeigt es je Zähler. | ✓ Kalender-Abo |
| <a id="f-zutun-zustaendig"></a>**Zuständige Person** An Terminen, Zählern und Verträgen steht, wer sich kümmert, und die Liste lässt sich danach filtern. *(seit 3.5, Zu tun › Offen und Termine)* | ◐ liest zum Teil: `get_deadlines`. Die KI liest, wer zuständig ist, ändert es aber nicht. | – | ✓ Kalender-Abo (Im Eintrag des Kalenders steht, wer zuständig ist) |
| <a id="f-zutun-empfehlungen"></a>**Empfehlungen aus deinen Daten** Die App schlägt vor, was sich lohnt, etwa bei einem Monat weit über der Erwartung, und du blendest aus, was dich nicht betrifft. *(seit 1.3, Zu tun › Offen)* | ✓ liest: `get_insights` | ◐ Benachrichtigungen. Als Nachricht kommen nur Warnungen und dringende Empfehlungen. | – |
| <a id="f-zutun-rechte"></a>**Deine Rechte als Kunde** In Deutschland prüft die App Rechnungen, Abschläge und Preisänderungen auf das, was dir zusteht, jeder Hinweis mit Norm und Quelle. *(seit 3.11, Zu tun › Offen)* | ✓ liest: `get_insights`, `check_bill`, `get_contracts` | ◐ Sensor „Zu tun“, Benachrichtigungen. Die Hinweise zählen als Punkte in „Zu tun“ mit, der Text mit der Norm steht in der App. | – |
| <a id="f-zutun-brief"></a>**Brief schreiben** Zu einem Hinweis oder an der Vertragskarte entsteht ein fertiger Brief als PDF oder Text, etwa zur Abschlagsanpassung oder Kündigung. *(seit 3.11, Zu tun › Offen und Kosten & Verträge)* | – bleibt in der App. Den Brief erstellst du in der App, die KI verweist darauf. | – | – |
| <a id="f-zutun-ablesung-pruefen"></a>**Ablesung prüfen** Die App findet Stände, die nicht zu ihren Nachbarn passen oder doppelt eingetragen sind, und fragt nach, statt selbst zu korrigieren. *(seit 3.9, Zu tun › Offen)* | ◐ liest zum Teil: `get_overview`, `list_readings`. Die KI sieht die Markierung an einem Stand und die Zahl der auffälligen Stände, entscheiden musst du in der App. | ◐ Sensor „Zu tun“. Der Punkt zählt im Sensor „Zu tun“ mit. | – |
| <a id="f-zutun-heizgrenze"></a>**Heizgrenze anpassen** Passt das Heizmodell mit einer anderen Heizgrenze deutlich besser, zeigt die App die Wirkung auf Saldo und Abschlag und übernimmt sie auf Knopfdruck. *(seit 3.9, Zu tun › Offen)* | ◐ liest zum Teil: `get_deadlines`. Die KI sieht den Punkt in der Liste. Die Wirkung auf Saldo und Abschlag und das Übernehmen bleiben in der App. | ◐ Sensor „Zu tun“. Der Punkt zählt im Sensor „Zu tun“ mit. | – |
| <a id="f-zutun-stand-steht"></a>**Stand steht** Bleibt ein automatisch gelieferter Stand drei Tage stehen, sagt es die App und räumt die stehenden Stände weg, sobald der Zähler wieder zählt. *(seit 3.14, Zu tun › Offen)* | ◐ liest zum Teil: `get_overview`. Die KI liest, seit wann sich ein Stand nicht geändert hat, aufräumen geht nur in der App. | ✓ Hinweis „Stand steht“ | ✓ ioBroker, Node-RED, openHAB (Gilt für jeden Stand, der über die Schnittstelle kommt) |
| <a id="f-zutun-ki-vorschlaege"></a>**Vorschläge der KI bestätigen** Was deine KI eintragen will, steht als Vorschlag in „Zu tun“ und wird erst geschrieben, wenn du auf Übernehmen klickst. *(seit 3.12, Zu tun › Offen, Filter KI-Vorschläge)* | ✓ schlägt vor: `propose_reading`, `propose_document`, `apply_proposal`, `cancel_proposal` | – | – |
| <a id="f-zutun-verlauf"></a>**Verlauf** Du siehst, wer was wann erledigt oder geändert hat, nimmst Schritte zurück und lädst den Verlauf als Tabelle. *(seit 3.4, Zu tun › Verlauf)* | – noch nicht | – | ✓ Tabelle (CSV) |
| <a id="f-zutun-zugriffe-ki"></a>**Zugriffe der KI** Ein Protokoll zeigt, welcher Schlüssel wann welches Werkzeug aufgerufen hat, ohne Inhalte. *(seit 3.12, Zu tun › Verlauf › Zugriffe der KI)* | – bleibt in der App. Das Protokoll über die KI liest du selbst in der App. | – | – |

## Zählerstände

Werte kommen von Hand, per Foto, aus einer Datei oder von selbst aus dem Smart Home. Wo: Alltag › Zählerstände und ＋ Erfassen.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-erfassen-durchgang"></a>**Alle Zähler in einem Durchgang** Du trägst die Stände aller Zähler nacheinander ein, am Handy mit Weiter-Taste, und siehst sofort den Verbrauch seit dem letzten Stand. *(seit 1.6, Zählerstände)* | ✓ schlägt vor: `propose_reading`, `apply_proposal` | ✓ Stände senden | ✓ ioBroker, Node-RED, openHAB |
| <a id="f-erfassen-rueckfragen"></a>**Rückfragen vor dem Speichern** Bevor ein Stand gespeichert wird, fragt die App nach, wenn er auffällt: Komma vergessen, kleiner als der letzte, Datum in der Zukunft. *(seit 2.6, Zählerstände)* | ✓ schlägt vor: `propose_reading`. Ein Vorschlag der KI durchläuft dieselben Rückfragen wie das Formular. | ◐ Stände senden. Einen fallenden Wert markiert die App als Verdacht, er zählt erst, wenn du ihn bestätigst. Die übrigen Rückfragen gibt es nur beim Eintippen. | – |
| <a id="f-erfassen-geschaetzt"></a>**Geschätzte und geplante Stände** Ein Stand lässt sich als geschätzt markieren oder für einen künftigen Tag vormerken, er zählt erst, wenn der Tag da ist. *(seit 1.0, Zählerstände)* | ◐ schlägt vor, zum Teil: `propose_reading`, `list_readings`. Die KI liest beide Markierungen und kann einen Stand als geschätzt vorschlagen, einen künftigen Tag nimmt sie nicht an. | – | – |
| <a id="f-erfassen-foto"></a>**Foto als Beleg** Zu jedem Stand passt ein Foto des Zählwerks, im Browser verkleinert und ohne Standortdaten. *(seit 3.1, Zählerstände)* | – noch nicht | – | – |
| <a id="f-erfassen-texterkennung"></a>**Stand aus dem Foto vorschlagen** Mit einem eigenen Sprachmodell im Heimnetz liest die App den Stand vom Foto und füllt das Feld vor, gespeichert wird erst durch dich. *(seit 3.1, Zählerstände)* | – noch nicht | – | ✓ Auslesen im Heimnetz |
| <a id="f-erfassen-offline"></a>**Ohne Netz erfassen** Kommt ein Stand im Keller nicht beim Server an, wartet er im Browser und wird nachgesendet, ohne Doppel. *(seit 3.1, Zählerstände)* | – | – In der App unter Home Assistant gibt es die Warteschlange nicht, die Seite gehört dort Home Assistant. | – |
| <a id="f-erfassen-zeitraum"></a>**Verbrauch je Zeitraum** Wo der Verbrauch schon fertig vorliegt, etwa die monatliche Verbrauchsinfo für Heizung und Warmwasser, trägst du ihn statt eines Stands ein. *(seit 3.1, Zählerstände und Verbrauch)* | ◐ liest zum Teil: `get_consumption`. Die KI liest den Verbrauch daraus, vorschlagen kann sie nur Zählerstände. | – | ✓ Tabelle (CSV) |
| <a id="f-erfassen-lieferung"></a>**Lieferung und Peilstand** Heizöl und Pellets erfasst du über Lieferungen und Peilstände statt über Zählerstände. *(seit 1.3, ＋ Erfassen › Lieferung oder Peilstand)* | – noch nicht. Den Bestand im Tank liest die KI, eine Lieferung kann sie nicht vorschlagen. | – | ✓ Tabelle (CSV) |
| <a id="f-erfassen-csv"></a>**Ablesungen aus einer Tabelle** Eine Tabelle mit Ablesungen liest die App mit Vorschau ein: Jede Zeile zeigt ihre Wirkung, bevor etwas geschrieben wird. *(seit 1.2, Haushalt › Zähler)* | – noch nicht | – | ✓ Tabelle (CSV) |
| <a id="f-erfassen-zeitreihe"></a>**Zeitreihen aus Portalen** Viertelstunden-, Stunden- oder Tageswerte aus dem Portal von Netzbetreiber, Wechselrichter oder Wärmepumpe liest die App mit Spaltenzuordnung ein. *(seit 3.1, Haushalt › Zähler › Zeitreihe importieren)* | – noch nicht | – | ✓ Dateien aus Portalen |
| <a id="f-erfassen-umzug"></a>**Umzug aus einer anderen App** Zähler und Stände ziehen aus dem Verlauf von Home Assistant oder aus einer Tabelle um, mit denselben Rückfragen wie beim Eintippen und einer Sicherung davor. *(seit 3.14, Einstellungen › Daten und Sicherung, Assistent)* | – bleibt in der App. Ein Umzug ändert viele Daten auf einmal und bleibt in der App. | ✓ Verlauf übernehmen | ✓ Tabelle (CSV) |

## Posteingang

Die Post vom Versorger liest die App für dich: ablegen, auslesen lassen, prüfen, übernehmen. Wo: Alltag › Posteingang.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-post-ablegen"></a>**Versorgerpost ablegen** Rechnung, Vertragsbestätigung, Preisänderung oder Kündigung legst du als PDF ab, vom Rechner, vom Handy oder von selbst über einen Ordner. *(seit 3.7, Posteingang)* | ◐ liest zum Teil: `list_documents`. Die KI sieht, was im Posteingang liegt. Ein PDF nimmt kein Werkzeug entgegen, es kommt über den Posteingang herein. | ✓ Post per E-Mail, Ordner in der Freigabe | ✓ Überwachter Ordner, Kurzbefehl vom iPhone |
| <a id="f-post-auslesen"></a>**Auslesen mit Belegstelle** Ein Sprachmodell liest die Angaben aus dem Dokument, jede mit wörtlicher Belegstelle, und der Server markiert, was nicht belegt ist. *(seit 3.7, Posteingang)* | ✓ schlägt vor: `read_document`, `get_document_schema`, `energietracker://dokument/{id}.pdf`. Die KI liest das Dokument selbst aus und liefert jede Angabe mit Zitat und Seite, der Server prüft sie wie beim Auslesen in der App. Das Original bekommt sie nur, wenn du den Schalter dafür einschaltest. | – | ✓ Auslesen im Heimnetz, Auslesen in der Cloud |
| <a id="f-post-uebernehmen"></a>**Prüfen und übernehmen** Nach dem Abgleich mit deinem Bestand übernimmst du Stand, Rechnung, Preise oder Vertrag mit einem Klick, das Dokument hängt danach als Beleg daran. *(seit 3.7, Posteingang)* | ✓ schlägt vor: `get_document`, `propose_document`, `apply_proposal`, `cancel_proposal`, `bill_review` | – | – |
| <a id="f-post-kernaussage"></a>**Was heißt das für dich?** Zu jedem Brief sagt die App in einem Satz, was er bedeutet und was zu tun ist, etwa die Mehrkosten im Jahr. *(seit 3.7, Posteingang)* | – noch nicht | – | – |
| <a id="f-post-vertrag-aus-rechnung"></a>**Vertrag aus der Rechnung** Gilt am Zähler noch kein Vertrag, legt eine Jahresrechnung ihn mit an: Preise je Abschnitt und der Abschlagsplan. *(seit 3.9, Posteingang)* | ✓ schlägt vor: `propose_document`. Als Teil der Übernahme aus dem Dokument, mit allen Preisen im Satz, den du bestätigst. | – | – |
| <a id="f-post-von-hand"></a>**Von Hand erfassen** Ohne Auslesen trägst du die Werte neben dem geöffneten Dokument ein. *(seit 3.7, Posteingang)* | – | – | – |
| <a id="f-post-entwurf"></a>**Haushalt aus Dokumenten anlegen** Aus vielen Dokumenten auf einmal entsteht ein Entwurf des Haushalts mit Zählern und Verträgen, den du prüfst und übernimmst. *(seit 3.7, Posteingang › Entwurf aus Dokumenten)* | – noch nicht | – | ✓ Auslesen im Heimnetz, Auslesen in der Cloud |
| <a id="f-post-akte"></a>**Akte je Vertrag und Zähler** An jedem Vertrag und Zähler liegen alle Dokumente dazu in zeitlicher Folge. *(seit 3.7, Kosten & Verträge und Haushalt › Zähler)* | – noch nicht | – | – |

## Verbrauch

Je Verbrauchsart: Kennzahlen, Monate, Saldo und Vertrag, dazu Sonnenstrom, Wärmepumpe, Wallbox und Tank. Wo: Alltag › Verbrauch, eine Seite je Verbrauchsart.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-verbrauch-art"></a>**Verbrauch je Art** Für Gas, Strom, Wasser, Fernwärme, Heizwärme, Heizöl, Pellets und Sonnenstrom gibt es je eine Seite mit Kennzahlen und Monatsverlauf. *(seit 1.0, Verbrauch › Überblick)* | ✓ liest: `get_consumption`, `get_overview`, `monthly_report` | ◐ Sensoren. Je Zähler kommt der Verbrauch seit Jahresbeginn als Sensor, die Monate nicht. | ✓ Tabelle (CSV) (Die Monatsübersicht lässt sich als Tabelle laden) |
| <a id="f-verbrauch-monate"></a>**Monate und Jahre im Vergleich** Die Monatstabelle stellt jedes Jahr neben das vorige und zeigt je Monat, ob der Wert gemessen, verteilt oder geschätzt ist. *(seit 1.0, Verbrauch › Monate)* | ✓ liest: `get_consumption` | – | ✓ Tabelle (CSV) |
| <a id="f-verbrauch-bereinigt"></a>**Gemessen oder witterungsbereinigt** Bei Heizarten rechnet die App das Wetter heraus und beantwortet: mehr verbraucht oder nur kälter? *(seit 1.3, Verbrauch › Überblick und Monate)* | ✓ liest: `get_consumption`. Mit heat_adjusted liefert das Werkzeug die bereinigten Werte. | – | ✓ Wetterdienst (Die Temperaturen dafür kommen vom Wetterdienst oder aus einer Tabelle) |
| <a id="f-verbrauch-wetter-verteilt"></a>**Monatswerte nach dem Wetter** Liegt eine Monatsgrenze zwischen zwei Ablesungen, verteilt die App Gas und Wärme nach den Gradtagen und Sonnenstrom nach der Einstrahlung. *(seit 3.14, Verbrauch › Monate)* | ✓ liest: `get_consumption`. Jede Monatszeile sagt, ob sie gemessen, verteilt oder geschätzt ist. | – | ✓ Wetterdienst |
| <a id="f-verbrauch-ablesungen"></a>**Ablesungen ansehen und korrigieren** Alle Stände eines Zählers stehen in einer Liste, mit Quelle und Notiz, und lassen sich ändern oder löschen. *(seit 1.0, Verbrauch › Ablesungen)* | ◐ liest zum Teil: `list_readings`. Die KI liest die Stände mit Herkunft, ändern oder löschen kann sie nichts. | – | ✓ Tabelle (CSV) |
| <a id="f-verbrauch-saldo"></a>**Saldo: Guthaben oder Nachzahlung** Je Vertrag siehst du, wie Abschläge und Kosten zueinander stehen, getrennt nach Gemessenem bis zur letzten Ablesung und der Schätzung bis heute. *(seit 1.0, Verbrauch › Saldo und Vertrag)* | ✓ liest: `get_overview`, `get_contracts` | ✓ Sensoren. Der Sensor „Saldo“ trägt auch den Saldo zur letzten Ablesung. | – |
| <a id="f-verbrauch-abrechnung-erwartet"></a>**Erwartete Abrechnung und Abschlagsvorschlag** Die App schätzt, was am Stichtag herauskommt, mit Spanne, und schlägt einen passenden Abschlag vor. *(seit 1.0, Verbrauch › Saldo und Vertrag)* | ✓ liest: `get_contracts`, `get_overview` | ◐ Sensoren. Der Sensor „Saldo“ nennt „Erwartet bei Abrechnung“ mit Spanne, den Abschlagsvorschlag nicht. | – |
| <a id="f-verbrauch-co2"></a>**CO₂ je Verbrauchsart** Zu jedem Energieträger rechnet die App den Ausstoß aus, mit Quelle des Faktors, bei Sonnenstrom das vermiedene CO₂. *(seit 1.7, Verbrauch › Überblick)* | ◐ liest zum Teil: `get_yearly_report`. Die KI liest das CO₂ je Verbrauchsart und Jahr, nicht je Monat. | – | – |
| <a id="f-verbrauch-co2-preis"></a>**CO₂-Preis im Brennstoff** In Deutschland weist die App aus, wie viel CO₂-Preis in Gas, Heizöl und Fernwärme steckt. *(seit 3.1, Verbrauch › Überblick)* | – noch nicht | – | – |
| <a id="f-verbrauch-tankbuch"></a>**Tank für Heizöl und Pellets** Ein Tankbuch aus Anfangsbestand, Lieferungen und Peilständen ergibt den Bestand im Tank und den Verbrauch dazwischen, Geschätztes ist gekennzeichnet. *(seit 1.4, Verbrauch › Heizöl oder Pellets)* | ◐ liest zum Teil: `get_overview`, `get_consumption`. Die KI liest Bestand, Füllstand und Verbrauch, die einzelnen Lieferungen nicht. | ✓ Sensoren. Bestand und Füllstand je Tank stehen als Sensoren bereit. | ✓ Tabelle (CSV) |
| <a id="f-tank-frueherer-bestand"></a>**Tank mit früherem Bestand** Nennst du beim Anlegen den Bestand an einem früheren Tag, beginnt der Tank dort, und du siehst gleich einen Verbrauch. *(seit 3.14, Assistent und Haushalt › Zähler)* | – bleibt in der App. Das Einrichten des Haushalts bleibt in der App. | – | – |
| <a id="f-verbrauch-pv"></a>**Sonnenstrom: Erzeugung, Eigenverbrauch, Autarkie** Die App zeigt, wie viel die Anlage erzeugt, was du selbst nutzt, was ins Netz geht und was der Eigenverbrauch erspart. *(seit 1.7, Verbrauch › PV-Erzeugung und PV-Einspeisung)* | ◐ liest zum Teil: `get_consumption`. Die KI liest Erzeugung und Einspeisung je Monat, Eigenverbrauch und Autarkie rechnet nur die App. | ◐ Sensoren. Je Zähler der Anlage kommt die Menge seit Jahresbeginn als Sensor, die Autarkie nicht. | – |
| <a id="f-verbrauch-pv-speicher"></a>**Speicher und Amortisation** Für Anlage und Speicher rechnet die App Verluste, Wirkungsgrad, Vollzyklen und den Stand der Amortisation aus. *(seit 3.1, Verbrauch › PV-Erzeugung)* | – noch nicht | – | – |
| <a id="f-verbrauch-einspeisung"></a>**Auszahlungen der Einspeisung** Du hältst fest, was der Netzbetreiber für die Einspeisung schon ausgezahlt hat, und siehst, was noch offen ist. *(seit 3.13, Verbrauch › PV-Einspeisung)* | ◐ liest zum Teil: `get_contracts`, `get_overview`. Die KI liest Vergütung und Auszahlungen, eintragen kann sie keine. | ✓ Sensoren. Drei Sensoren: bereits ausgezahlt, noch offen, offen bei Abrechnung. | – |
| <a id="f-verbrauch-energiefluss"></a>**Energiefluss im Haus** Ein bewegtes Bild zeigt, wohin der Strom fließt: Sonne, Netz, Speicher, Haus, Wärmepumpe und Wallbox, für Jahr, Monat oder einen Tag. *(seit 3.2, Verbrauch › Strom und PV, Auswertungen › Kennzahlen)* | – noch nicht | ◐ Viertelstundenwerte. Der Blick auf einen Tag braucht Viertelstundenwerte, etwa aus Home Assistant. | ✓ Dateien aus Portalen (Viertelstundenwerte kommen auch aus Portaldateien) |
| <a id="f-verbrauch-waermepumpe"></a>**Wärmepumpe mit Jahresarbeitszahl** Aus Wärmemengen- und Stromzähler rechnet die App, wie effizient die Wärmepumpe arbeitet, je Monat und für die Heizperiode. *(seit 3.1, Verbrauch › Heizwärme oder Strom)* | – noch nicht. Die Werkstatt der KI rechnet mit einer Jahresarbeitszahl, die gemessene liest sie nicht. | – | – |
| <a id="f-verbrauch-warmwasser"></a>**Wärme fürs Warmwasser** Für Warmwasserzähler rechnet die App aus, wie viel Wärme im warmen Wasser steckt. *(seit 3.1, Verbrauch › Wasser)* | – noch nicht | – | – |
| <a id="f-verbrauch-ladestrom"></a>**Ladestrom-Nachweis für den Dienstwagen** Je Monat die Menge an der Wallbox mit Vertragspreis oder Pauschale, als Tabelle und PDF mit Zählerständen. *(seit 3.1, Verbrauch › Strom › Wallbox)* | – noch nicht | – | ✓ Tabelle (CSV) |

## Kosten & Verträge

Verträge wie auf der Rechnung, dazu Wechsel prüfen, Rechnung prüfen und das Mietverhältnis. Wo: Alltag › Kosten & Verträge.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-kosten-vertraege"></a>**Verträge & Abschläge** Je Zähler ein Vertrag mit Arbeitspreis, Grundpreis und Abschlag, tagesgenau: Eine Preisänderung zur Monatsmitte gilt ab ihrem Tag. *(seit 1.0, Kosten & Verträge › Verträge & Abschläge)* | ◐ schlägt vor, zum Teil: `get_contracts`, `propose_document`. Die KI liest Verträge mit Preisen, Fristen und Saldo. Anlegen oder ändern geht nur als Vorschlag aus einem Dokument im Posteingang. | – | – |
| <a id="f-kosten-boni"></a>**Boni und Sonderzahlungen** Neukunden- und Treuebonus, Rückzahlung, Nachzahlung und freiwillige Abschlagszahlung fließen in Saldo und Vergleich ein. *(seit 1.0, Kosten & Verträge › Vertrag)* | ◐ liest zum Teil: `get_contracts`. Die KI liest Bonus und Sonderzahlungen am Vertrag, eintragen kann sie keine. | – | – |
| <a id="f-kosten-abschlag-rhythmus"></a>**Abschlag im Rhythmus des Versorgers** Bucht der Versorger alle zwei oder drei Monate oder an festen Terminen ab, zählt die App die Abschläge je Termin. *(seit 3.9, Kosten & Verträge › Vertrag)* | ✓ liest: `get_contracts` | – | – |
| <a id="f-kosten-gruppenvertrag"></a>**Ein Vertrag für mehrere Zähler** Hoch- und Niedertarif oder Zähler nebeneinander laufen über einen Vertrag mit einem Grundpreis, Saldo und Prognose gelten für die ganze Gruppe. *(seit 3.1, Kosten & Verträge › Vertrag)* | ✓ liest: `get_contracts`, `get_overview`, `list_meters` | ✓ Sensoren. Die Gruppe erscheint als eigenes Gerät mit Saldo und Prognose. | – |
| <a id="f-kosten-fernwaerme"></a>**Fernwärme mit Leistungs- und Messpreis** Der Fernwärmevertrag kennt Leistungspreis, Messpreis und Anschlussleistung, wie sie auf der Rechnung stehen. *(seit 3.1, Kosten & Verträge › Vertrag)* | – noch nicht. Die KI liest Arbeitspreis, Grundpreis und Abschlag, Leistungs- und Messpreis nennt das Werkzeug nicht einzeln. | – | – |
| <a id="f-kosten-wasser"></a>**Wasser mit drei Sparten** Trinkwasser, Schmutzwasser und Niederschlagswasser nach versiegelter Fläche rechnet die App getrennt, wie die Gebührenbescheide. *(seit 1.0, Kosten & Verträge › Vertrag)* | – noch nicht. Die KI liest Saldo und Kosten des Wasservertrags, die drei Sparten nicht einzeln. | – | – |
| <a id="f-kosten-14a"></a>**Steuerbare Verbraucher nach § 14a** Das reduzierte Netzentgelt für Wärmepumpe oder Wallbox steht am Stromvertrag, auch mit den Zeitfenstern des Netzbetreibers. *(seit 3.1, Kosten & Verträge › Vertrag)* | – noch nicht | – | – |
| <a id="f-kosten-monatspreise"></a>**Monatspreise für einen dynamischen Vertrag** Für einen dynamischen Stromvertrag liest die App die Preise je Monat aus einer Datei ein. *(seit 3.1, Kosten & Verträge › Vertrag)* | – noch nicht | – | ✓ Tabelle (CSV) |
| <a id="f-kosten-fruehere"></a>**Frühere Verträge** Beendete und abgelöste Verträge stehen mit Laufzeit, Preisen, Saldo und Rechnung in einer eigenen Ansicht. *(seit 3.12, Kosten & Verträge › Frühere Verträge)* | ✓ liest: `get_contracts`. Abgelaufene Verträge liefert das Werkzeug auf Wunsch mit. | – | – |
| <a id="f-kosten-widerspruch"></a>**Verträge widersprechen sich** Läuft ein Vertrag in einen späteren hinein, sagt es die App und bietet an, das Ende zu setzen. *(seit 3.11, Kosten & Verträge und Zu tun)* | ◐ liest zum Teil: `get_deadlines`. Die KI sieht den Punkt in der Liste, auflösen musst du ihn in der App. | ◐ Sensor „Zu tun“. Der Punkt zählt im Sensor „Zu tun“ mit. | – |
| <a id="f-kosten-preiserhoehung"></a>**Preiserhöhung und Sonderkündigung** Kündigt der Versorger höhere Preise an, nennt die App die Mehrkosten, dein Sonderkündigungsrecht und den letzten Tag dafür. *(seit 2.9, Kosten & Verträge und Zu tun)* | ✓ liest: `get_overview`, `get_deadlines`, `get_insights` | ✓ Sensor „Zu tun“, Benachrichtigungen | ✓ Kalender-Abo |
| <a id="f-kosten-wechsel"></a>**Wechsel prüfen** Die App nennt den Jahresverbrauch fürs Vergleichsportal, den Wechseltermin aus Vertragsende und Kündigungsfrist und reiht deine Angebote nach den dauerhaften Kosten. *(seit 2.3, Kosten & Verträge › Wechsel prüfen)* | ◐ liest zum Teil: `run_scenario`. Die KI rechnet ein Angebot gegen deinen Verbrauch. Deine gespeicherten Angebote, die Rangliste und den Wechseltermin liest sie nicht. | – | – |
| <a id="f-kosten-rueckblick"></a>**Rückblick: Was hätte ein anderer Tarif gekostet?** Dieselben Angebote legt die App auf deinen gemessenen Verbrauch, Monat für Monat. *(seit 1.3, Kosten & Verträge › Wechsel prüfen)* | – noch nicht | – | – |
| <a id="f-kosten-dynamik"></a>**Dynamik-Check mit Börsenpreisen** Die App rechnet nach, was ein dynamischer Stromtarif gekostet hätte, mit Börsenpreisen und, wo vorhanden, deinem eigenen Lastgang. *(seit 3.1, Kosten & Verträge › Wechsel prüfen)* | – noch nicht | – | ✓ Börsenstrompreise, Tabelle (CSV) |
| <a id="f-kosten-bereithalten"></a>**Für den Wechsel bereithalten** Marktlokation, Zählernummer und letzter Stand stehen zum Kopieren bereit, so wie der neue Anbieter sie abfragt. *(seit 3.1, Kosten & Verträge › Wechsel prüfen)* | ◐ liest zum Teil: `list_meters`. Den letzten Stand liest die KI immer, Kennnummern nur, wenn du den Schalter dafür einschaltest. | – | – |
| <a id="f-kosten-rechnung-pruefen"></a>**Rechnung prüfen** Die App rechnet die Jahresrechnung Abschnitt für Abschnitt nach und sagt „passt“ oder „prüfen“, mit Gründen. *(seit 2.5, Kosten & Verträge › Rechnung prüfen)* | ✓ liest: `list_bills`, `check_bill`, `bill_review` | – | – |
| <a id="f-kosten-rechnung-buchen"></a>**Rechnung erfassen und buchen** Die Werte „laut Rechnung“ trägst du ein oder übernimmst sie aus dem Posteingang, das Ergebnis buchst du als Nachzahlung oder Guthaben. *(seit 3.1, Kosten & Verträge › Rechnung prüfen)* | ◐ schlägt vor, zum Teil: `propose_document`, `list_bills`. Nur aus einem Dokument im Posteingang, als Vorschlag, den du bestätigst. | – | – |
| <a id="f-kosten-gas-umrechnung"></a>**Gas: Zustandszahl und Brennwert** Die App rechnet Kubikmeter in Kilowattstunden um, mit den Werten deiner Rechnung und ihren Stichtagen. *(seit 2.5, Haushalt › Verbrauchsarten und Rechnung prüfen)* | ◐ schlägt vor, zum Teil: `check_bill`, `propose_document`. Die Rechnungsprüfung der KI meldet abweichende Gasfaktoren. Neue Werte schlägt sie nur aus einem Dokument im Posteingang vor. | – | – |
| <a id="f-kosten-miete"></a>**Mietverhältnis: Reicht die Vorauszahlung?** Wer Heizung und Wasser über die Nebenkosten zahlt, sieht die Vorauszahlung gegen die erwarteten Kosten und die passende Höhe je Monat. *(seit 3.1, Kosten & Verträge › Mietverhältnis)* | – noch nicht | – | – |
| <a id="f-kosten-nebenkosten"></a>**Nebenkostenabrechnungen mit Fristen** Die Abrechnungen des Vermieters legst du mit PDF ab, und die Fristen für Abrechnung und Einwände stehen in „Zu tun“ und im Kalender. *(seit 3.1, Kosten & Verträge › Mietverhältnis)* | ◐ liest zum Teil: `get_deadlines`. Die KI liest nur die Fristen, nicht die Abrechnungen. | ◐ Sensor „Zu tun“, Benachrichtigungen. Die Fristen zählen als Punkte in „Zu tun“ mit. | ✓ Kalender-Abo |
| <a id="f-kosten-co2-teilen"></a>**CO₂-Kosten mit dem Vermieter teilen** Zur Miete in Deutschland rechnet die App den Anteil des Vermieters aus und schreibt das Anschreiben als PDF. *(seit 3.1, Kosten & Verträge › Mietverhältnis)* | ◐ liest zum Teil: `get_deadlines`. Die KI liest nur die Frist für die Erstattung, nicht die Rechnung dahinter. | – | ✓ Kalender-Abo (Die Frist für die Erstattung steht im Abo) |

## Auswertungen

Verstehen und vorhersehen: Kennzahlen, Analyse, Prognose, Flexibilität und der Jahresbericht. Wo: Alltag › Auswertungen.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-auswertung-effizienz"></a>**Effizienz des Gebäudes** Der Heizverbrauch je Quadratmeter und Jahr steht in den Klassen A+ bis H, daneben eine Kennzahl nahe am Energieausweis. *(seit 1.3, Auswertungen › Kennzahlen)* | ◐ liest zum Teil: `get_insights`. Die KI liest die Hinweise zur Effizienz, die Karte mit Klasse und Kennzahl nicht. | – | – |
| <a id="f-auswertung-einordnung"></a>**Einordnung als Ampel** Haushaltsstrom und Heizung je Quadratmeter und Wasser je Person stehen gegen Vergleichswerte, je Zeile mit Ampel und einem Satz. *(seit 3.1, Auswertungen › Kennzahlen)* | – noch nicht | – | – |
| <a id="f-auswertung-schaubilder"></a>**Schaubilder mit deinen Zahlen** Bewegte Erklärbilder zeigen, wohin dein Geld geht, ob es kälter war oder du mehr verbraucht hast und wie dein Vertrag läuft. *(seit 3.2, Auswertungen › Kennzahlen und Verbrauch)* | – Die Zahlen dahinter liest die KI über Saldo, Verbrauch und Verträge. | – | – |
| <a id="f-auswertung-analyse"></a>**Analyse: Heizsignatur und Jahre im Vergleich** Verbrauch und Temperatur stehen nebeneinander, fünf Modelle zeigen, wie dein Haus auf Kälte reagiert, und auffällige Monate fallen auf. *(seit 1.0, Auswertungen › Analyse)* | ◐ liest zum Teil: `get_forecast`, `get_insights`. Die KI liest das gewählte Modell mit seiner Güte und Hinweise auf auffällige Monate, das Streudiagramm und den Modellvergleich nicht. | – | ✓ Wetterdienst |
| <a id="f-auswertung-zaesur"></a>**Zäsur: vor und nach einer Sanierung** Du datierst eine Sanierung am Zähler, ab dort rechnet jede Auswertung neu, und die Wirkung steht als Vorher und Nachher da. *(seit 2.4, Auswertungen › Analyse und Haushalt › Zähler)* | – noch nicht | – | – |
| <a id="f-auswertung-prognose"></a>**Prognose mit Unsicherheitsband** Die App schätzt Verbrauch und Kosten der nächsten Monate aus deinem Verlauf und dem Klima am Standort, mit der Spanne der meisten Jahre. *(seit 1.0, Auswertungen › Prognose)* | ✓ liest: `get_forecast`, `get_overview` | ✓ Sensoren. Der Sensor „Prognose 12 Monate“ je Zähler, für Gruppen auch die Kosten. | ✓ Wetterdienst |
| <a id="f-auswertung-werkstatt"></a>**Prognose-Werkstatt: Was wäre wenn?** Mit Reglern für Winter, Sparen und Tarif spielst du durch, was sich an Verbrauch, Kosten, Saldo und CO₂ ändert. *(seit 3.6, Auswertungen › Prognose)* | ✓ liest: `run_scenario` | – | – |
| <a id="f-auswertung-massnahmen"></a>**Maßnahmen vergleichen** Dämmung, neue Heizung, E-Auto, größere PV-Anlage oder Speicher stehen als Rangliste nebeneinander, Monat für Monat. *(seit 3.6, Auswertungen › Prognose › Mehr Stellschrauben)* | ✓ liest: `run_scenario` | – | – |
| <a id="f-auswertung-ergebnis"></a>**Ergebnis drucken oder als Bild** Das Ergebnis eines Szenarios druckst du aus oder lädst es als Bild, um es weiterzugeben. *(seit 3.6, Auswertungen › Prognose)* | – Die Zahlen liefert run_scenario, das Bild entsteht in der App. | – | – |
| <a id="f-auswertung-fachleute"></a>**Für Fachleute: Modell, Budget, Rohdaten** Wer es genau wissen will, sieht das Regressionsmodell, lässt die beste Kombination für ein Budget suchen und lädt die Reihen als Tabelle. *(seit 3.6, Auswertungen › Prognose › Für Fachleute)* | – noch nicht | – | ✓ Tabelle (CSV) |
| <a id="f-auswertung-flex"></a>**Flexibilität: wann Strom günstig ist** Aus Verbrauch und Börsenpreis je Viertelstunde zeigt die App, was das Verschieben gebracht hat, und nennt günstige Stunden mit der Sonne. *(seit 3.3, Auswertungen › Flexibilität)* | – noch nicht | ◐ Viertelstundenwerte. Die Viertelstundenwerte dafür liefert Home Assistant, die Auswertung steht nur in der App. | ✓ Börsenstrompreise, Dateien aus Portalen |
| <a id="f-auswertung-hebel"></a>**Dein Hebel je Gerät** Die App rechnet in Geld aus, was das Verschieben bei Auto, Wärmepumpe, Speicher, Wasch- und Spülmaschine bringen kann. *(seit 3.6, Auswertungen › Flexibilität und Übersicht)* | – noch nicht | – | – |
| <a id="f-auswertung-jahresbericht"></a>**Jahresbericht als PDF und zum Drucken** Das Jahr für Leser ohne Technikhintergrund: das Wichtigste mit Ampeln, was zu tun ist, Fristen, Geld und je Verbrauchsart eine Seite. *(seit 1.3, Auswertungen › Jahresbericht)* | ◐ liest zum Teil: `get_yearly_report`, `yearly_report`. Die KI liest die Zahlen des Berichts und erzählt ihn nach, das PDF bleibt in der App. | – | – |

## Haushalt

Was du einmal einstellst: Zähler, Personen, Gebäude und Verbrauchsarten. Wo: Einrichtung › Haushalt.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-haushalt-zaehler"></a>**Zähler verwalten** Alle Zähler stehen an einem Ort, mehrere je Verbrauchsart, mit Rollen wie Wärmepumpe, Wallbox, Kalt- oder Warmwasser. *(seit 1.0, Haushalt › Zähler)* | ◐ liest zum Teil: `list_meters`. Die KI liest Zähler, Rollen und Gruppen, anlegen oder ändern kann sie keine. | ✓ Sensoren, Stände senden. Jeder Zähler erscheint als Gerät, ein Alias ordnet die Werte aus Home Assistant zu. | – |
| <a id="f-haushalt-zaehlertausch"></a>**Zählertausch** Ein Zähler bündelt seine Geräte mit Seriennummer, Einbau, Ausbau, Anfangs- und Endstand, der Verbrauch über den Tausch hinweg stimmt. *(seit 1.0, Haushalt › Zähler)* | ◐ schlägt vor, zum Teil: `propose_document`. Nur aus einem Dokument im Posteingang, etwa einer Rechnung mit neuer Zählernummer, als Vorschlag, den du bestätigst. | – | – |
| <a id="f-haushalt-subzaehler"></a>**Subzähler und Gruppen** Ein Subzähler hinter dem Hauptzähler wird nicht doppelt gezählt, und Gruppen fassen Zähler zu einer Summe zusammen. *(seit 1.8, Haushalt › Zähler)* | ◐ liest zum Teil: `list_meters`. Die KI liest den Aufbau, ändern kann sie ihn nicht. | ◐ Sensoren. Eine Gruppe mit eigenem Vertrag erscheint als Gerät, andere Gruppen nicht. | – |
| <a id="f-haushalt-messkonzept"></a>**Assistent „Messkonzept einrichten“** Der Assistent fragt nach dem Aufbau im Zählerschrank, zeigt ihn als Schaltbild und legt Zähler, Zählwerke, Gruppen und Verträge an. *(seit 3.9, Haushalt › Verbrauchsarten und Haushalt › Zähler)* | – bleibt in der App. Das Einrichten des Haushalts bleibt in der App. | – | – |
| <a id="f-haushalt-anlage"></a>**PV-Anlage, Speicher und Wärmepumpe am Zähler** Investition, Inbetriebnahme, Speicher, Balkonkraftwerk und der Stromzähler der Wärmepumpe stehen am Zähler, als Grundlage für Amortisation und Jahresarbeitszahl. *(seit 3.1, Haushalt › Zähler)* | – noch nicht | – | – |
| <a id="f-haushalt-zaehler-loeschen"></a>**Zähler samt Daten löschen** Die Verwaltung löscht einen Zähler mit allen Werten und Verweisen darauf, nach einer Rückfrage und mit Sicherung davor. *(seit 3.14, Haushalt › Zähler)* | – bleibt in der App. Löschen bleibt in der App. | – | – |
| <a id="f-haushalt-personen"></a>**Personen im Haushalt** Namen für „Zuständig“ an Terminen, Zählern und Verträgen, auch ohne Anmeldung. *(seit 3.9, Haushalt › Personen)* | – bleibt in der App. Personen verwaltest du in der App. | – | – |
| <a id="f-haushalt-gebaeude"></a>**Gebäude und Wohnverhältnis** Wohnfläche, Gebäude, Heizung, Warmwasser und ob du zur Miete wohnst: Daraus entstehen Effizienz, Einordnung und die Seiten, die zu dir passen. *(seit 1.3, Haushalt › Gebäude)* | – bleibt in der App. Einstellungen bleiben in der App. | – | – |
| <a id="f-haushalt-arten"></a>**Verbrauchsarten wählen** Du schaltest ein, was dein Haus hat, und das Menü zeigt nur diese Arten. *(seit 1.3, Haushalt › Verbrauchsarten)* | – bleibt in der App. Einstellungen bleiben in der App. | – | – |
| <a id="f-haushalt-abrechnungsjahr"></a>**Abrechnungsjahr mit Stichtag** Je Verbrauchsart gilt der Stichtag deines Versorgers, und Übersicht, Saldo und Jahresbericht rechnen wahlweise nach Kalender- oder Abrechnungsjahr. *(seit 3.6, Haushalt › Verbrauchsarten, Umschalter in der Übersicht)* | ✓ liest: `get_consumption`, `get_yearly_report`. Beide Werkzeuge liefern auf Wunsch Abrechnungsjahre statt Kalenderjahre. | – | – |

## Verbindungen

Was mit der App spricht und was ihre Daten bekommt. Alles ist freiwillig. Wo: Einrichtung › Verbindungen.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-verb-liste"></a>**Verbindungen auf einen Blick** Eine Liste zeigt, was mit der App spricht, was eingerichtet ist und was aus ist, ohne eine einzige Verbindung läuft alles von Hand. *(seit 3.12, Verbindungen)* | – | – | – |
| <a id="f-verb-auslesen"></a>**Post und Fotos auslesen einrichten** Einmal einrichten, wer die Post liest: ein Sprachmodell im eigenen Heimnetz oder ein Dienst in der Cloud mit deinem Schlüssel. *(seit 3.7, Verbindungen › Post und Fotos auslesen)* | – bleibt in der App. Einstellungen bleiben in der App. | – | ✓ Auslesen im Heimnetz, Auslesen in der Cloud |
| <a id="f-verb-ha-staende"></a>**Zählerstände aus Home Assistant** Mit Token, einem Alias je Zähler und fertigen Vorlagen schickt Home Assistant die Stände von selbst, nach einem Ausfall auch als Stapel. *(seit 1.9, Verbindungen › Home Assistant)* | – bleibt in der App. Einstellungen und Token bleiben in der App. | ✓ Stände senden | – |
| <a id="f-verb-ha-viertelstunden"></a>**Viertelstundenwerte aus Home Assistant** Schickt Home Assistant alle 15 Minuten einen Stand mit Zeitstempel, kennt die App den Verbrauch je Viertelstunde. *(seit 3.3, Verbindungen › Home Assistant)* | – noch nicht | ✓ Viertelstundenwerte | – |
| <a id="f-verb-ha-sensoren"></a>**Werte zurück nach Home Assistant** Saldo, Verbrauch seit Jahresbeginn, Prognose, Tage seit der Ablesung, Tank und Auszahlungen stehen in Home Assistant als Sensoren. *(seit 3.1, Verbindungen › Home Assistant)* | – Dieselben Zahlen liest die KI mit get_overview, dazu die Herkunft jeder Zahl. | ✓ Sensoren | – |
| <a id="f-verb-ha-integration"></a>**Integration aus dem Marketplace** Die Integration (Marketplace, ehemals HACS) richtet alle Sensoren ohne YAML ein, jeder Zähler wird ein Gerät. *(seit 3.12, Home Assistant › Geräte & Dienste)* | – | ✓ Sensoren, Sensor „Zu tun“ | – |
| <a id="f-verb-ha-zutun"></a>**Sensor „Zu tun“** Ein Sensor in Home Assistant zählt die offenen Punkte und nennt den nächsten Punkt und den nächsten Termin. *(seit 3.9, Verbindungen › Home Assistant)* | – Dieselbe Liste liest die KI mit get_deadlines. | ✓ Sensor „Zu tun“ | – |
| <a id="f-verb-ha-benachrichtigungen"></a>**Benachrichtigungen an Home Assistant** Die App meldet fällige Termine, Fristen, Warnungen und neue Post selbst an Home Assistant, jede Nachricht einmal. *(seit 3.9, Verbindungen › Benachrichtigungen)* | – bleibt in der App. Einstellungen bleiben in der App. | ✓ Benachrichtigungen, HTTPS mit eigenem Zertifikat | – |
| <a id="f-verb-ha-app"></a>**Als App in Home Assistant** Mit Home Assistant OS läuft Energietracker als App in der Seitenleiste, ohne eigenen Docker-Host, und die Daten liegen in den Sicherungen von Home Assistant. *(seit 3.5, Home Assistant › Einstellungen › Apps)* | – Die KI-Schnittstelle gibt es auch dort, über einen freigegebenen Port. | ✓ App mit Seitenleiste, Sicherung von Home Assistant. Ohne Netz erfassen und als Handy-App installieren gehen in der Seitenleiste nicht. | – |
| <a id="f-verb-ha-app-updates"></a>**Updates der App in Home Assistant** Als App in Home Assistant zeigen die Einstellungen statt des eigenen Hinweises auf neue Versionen den Weg zu „Automatische Updates“, mit Link auf die Info-Seite der App. *(seit 3.14, Einstellungen › Anzeige und Erinnerungen)* | – | ✓ App mit Seitenleiste | – |
| <a id="f-verb-ha-anmeldung"></a>**Anmeldung über Home Assistant** In der App für Home Assistant öffnet jeder Benutzer von Home Assistant den Energietracker ohne eigenes Passwort. *(seit 3.5, Home Assistant › Seitenleiste)* | – | ✓ Anmeldung über Home Assistant | – |
| <a id="f-verb-systeme"></a>**ioBroker, Node-RED und openHAB** Andere Systeme im Haus schicken Stände über denselben Weg wie Home Assistant. *(seit 3.1, Verbindungen › Schlüssel)* | – | – | ✓ ioBroker, Node-RED, openHAB |
| <a id="f-verb-wetter"></a>**Wetterdaten vom eigenen Standort** Die App holt Temperaturen und das Klima von 30 Jahren für deinen Ort, gleicht täglich ab oder nimmt eine Tabelle. *(seit 1.0, Verbindungen › Wetterdaten)* | – noch nicht. Die KI liest witterungsbereinigte Werte, die Temperaturen selbst nicht. | – | ✓ Wetterdienst, Tabelle (CSV) |
| <a id="f-verb-evcc"></a>**Ladevorgänge aus evcc** Die Ladevorgänge der Wallbox kommen als Datei aus evcc oder per Abruf im Heimnetz, je Monat mit Menge, Sonnenanteil und Preis. *(seit 3.2, Verbindungen › evcc und Verbrauch › Strom)* | – noch nicht | – | ✓ evcc |
| <a id="f-verb-kalender"></a>**Kalender-Abo** Termine, Kündigungsstichtage, Vertragsenden und fällige Ablesungen stehen im eigenen Kalender, mit Vorwarnung. *(seit 3.1, Verbindungen › Kalender)* | – noch nicht. Die Fristen selbst liest die KI mit get_deadlines. | ◐ Kalender in Home Assistant. Home Assistant kann das Abo als Kalender einbinden. | ✓ Kalender-Abo |
| <a id="f-verb-ki"></a>**KI-Assistenten anbinden** Du schaltest die KI-Schnittstelle (MCP) ein, legst einen Schlüssel an und kopierst die Vorlage für dein KI-Programm, ab Werk ist sie aus. *(seit 3.12, Verbindungen › KI-Assistenten)* | – bleibt in der App. Einschalten und Schlüssel bleiben in der App. | – | – |
| <a id="f-verb-ki-prompts"></a>**Fertige Aufträge für die KI** Monatsbericht, Jahresbericht, Rechnung prüfen und „Was steht an“ stehen im KI-Programm als fertige Aufträge bereit. *(seit 3.12, im KI-Programm)* | ✓ liest: `get_overview`, `get_consumption`, `get_contracts`, `get_deadlines`, `get_yearly_report`, `check_bill`, `monthly_report`, `yearly_report`, `bill_review`, `deadlines_check` | – | – |
| <a id="f-verb-ki-schutz"></a>**Schutz bei der KI** Geschrieben wird nur nach deiner Bestätigung in der App, Kennnummern und Originale gehen nur mit eigenem Schalter hinaus, und jeder Schlüssel hat Ratengrenzen. *(seit 3.12, Verbindungen › KI-Assistenten)* | – Der Schutz gilt für jedes Werkzeug und lässt sich nur in der App ändern. | – | – |
| <a id="f-verb-schluessel"></a>**Schlüssel an einem Ort** Token für Home Assistant, KI-Schlüssel und API-Schlüssel mit Lese- oder Verwaltungsrecht legst du an einer Stelle an und widerrufst sie dort. *(seit 2.6, Verbindungen › Schlüssel)* | – bleibt in der App. Schlüssel verwaltest du in der App. | – | ✓ Offene Schnittstelle |
| <a id="f-verb-api"></a>**Offene Schnittstelle für eigene Skripte** Alles, was die Oberfläche kann, geht auch über die Schnittstelle, mit Stabilitätszusage. *(seit 2.6, Hilfe › Handbuch › API-Referenz)* | – Die KI nutzt ihre eigenen Werkzeuge, nicht diese Schnittstelle. | – | ✓ Offene Schnittstelle, ioBroker, Node-RED, openHAB |
| <a id="f-verb-heimnetz"></a>**Sicherheit im Heimnetz** Mit einem eigenen Stammzertifikat spricht die App Dienste im Heimnetz über HTTPS an. *(seit 3.10, Verbindungen › Sicherheit im Heimnetz)* | – bleibt in der App. Einstellungen bleiben in der App. | ◐ HTTPS mit eigenem Zertifikat. Gilt für Benachrichtigungen an ein Home Assistant mit selbst ausgestelltem Zertifikat. | ✓ evcc (Gilt auch für den Abruf bei evcc), Auslesen im Heimnetz (Gilt auch für Texterkennung und Auslesen im Heimnetz) |

## Einstellungen

Sprache und Land, Darstellung, Sicherung, Zugang und die Rechenparameter. Wo: Einrichtung › Einstellungen.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-einst-suche"></a>**Einstellungen mit Suche** Du suchst nach dem, was du ändern willst, und „Für dich“ zeigt, was zu deinem Haushalt gehört. *(seit 3.12, Einstellungen › Übersicht)* | – | – | – |
| <a id="f-einst-stufen"></a>**Nutzungsstufen** Einsteiger, Erfahren oder Experte: Die Stufe bestimmt, was die Oberfläche zeigt, gerechnet wird in jeder alles. *(seit 3.2, Kopfleiste und Einstellungen › Übersicht)* | – Die KI bekommt in jeder Stufe dasselbe. | – Home Assistant bekommt in jeder Stufe dasselbe. | – |
| <a id="f-einst-sprachen"></a>**Sieben Sprachen** Deutsch, Englisch, Französisch, Italienisch, Spanisch, Portugiesisch und Niederländisch, je Gerät oder Person wählbar. *(seit 2.1, Einstellungen › Region und Sprache)* | – Texte an die KI gibt es auf Deutsch und Englisch, die KI antwortet trotzdem in deiner Sprache. | – Die Integration bringt dieselben sieben Sprachen mit. | – |
| <a id="f-einst-laender"></a>**Länderprofile** Für neun Länder stimmen Währung, Formate, Zeitzone, Heizgrenze, CO₂-Faktor, Gaseinheiten und die Begriffe der Rechnung. *(seit 2.7, Einstellungen › Region und Sprache)* | – bleibt in der App. Einstellungen bleiben in der App. | – | – |
| <a id="f-einst-darstellung"></a>**Hell, dunkel oder wie das System** Ein Knopf schaltet im Kreis, das Symbol zeigt, was gilt. *(seit 1.2, Kopfleiste)* | – | – | – |
| <a id="f-einst-erinnerungen"></a>**Anzeige und Erinnerungen** Du legst fest, was die Übersicht zeigt und wie viele Tage vorher die App an Fristen und Ablesungen erinnert. *(seit 3.12, Einstellungen › Anzeige und Erinnerungen)* | – bleibt in der App. Einstellungen bleiben in der App. | – | – |
| <a id="f-einst-sicherung"></a>**Sicherung und Wiederherstellung** Alle Daten samt Fotos gehen in eine Datei, vor dem Einspielen geprüft und als Vorschau gezeigt, und vor jedem Einspielen legt die App einen Snapshot an. *(seit 1.0, Einstellungen › Daten und Sicherung)* | – bleibt in der App. Sicherungen bleiben in der App. | ◐ Sicherung von Home Assistant. Als App in Home Assistant liegen die Daten zusätzlich in dessen Sicherungen. | – |
| <a id="f-einst-wieder-in-betrieb"></a>**Wieder in Betrieb nach einer Sicherung** Nach dem Einspielen führt eine Liste durch das, was nicht in der Sicherung steckt: Zugänge, Token und Verbindungen. *(seit 3.14, Übersicht nach dem Einspielen)* | – | – Die Liste erinnert daran, Token und Adresse in Home Assistant neu einzutragen. | – |
| <a id="f-wieder-in-betrieb-verbindungen"></a>**Verbindungen prüfen nach dem Einspielen** Die Liste nennt die eingerichteten Verbindungen mit eigener Seite, und schon das Öffnen der Seite Verbindungen hakt den Punkt ab. *(seit 3.14, Übersicht nach dem Einspielen und Verbindungen)* | – bleibt in der App. Einstellungen bleiben in der App. | – | – |
| <a id="f-einst-export"></a>**Export als Tabelle** Monatsübersicht, Zählerstände, Lieferungen, Zeiträume und Temperaturen lädst du als Tabelle für Excel, LibreOffice oder Skripte. *(seit 1.2, Einstellungen › Daten und Sicherung)* | – noch nicht. Dieselben Zahlen liest die KI über ihre Werkzeuge, eine Datei bekommt sie nicht. | – | ✓ Tabelle (CSV) |
| <a id="f-einst-belege"></a>**Belege verwalten** Fotos und Dokumente, die an Ständen, Rechnungen und Verträgen hängen, stehen in einer Liste. *(seit 3.1, Einstellungen › Daten und Sicherung)* | – noch nicht | – | – |
| <a id="f-einst-anmeldung"></a>**Anmeldung** Ab Werk ohne Anmeldung, auf Wunsch mit Passwort oder über einen vorgeschalteten Proxy. *(seit 2.6, Einstellungen › Zugang und Sicherheit)* | – bleibt in der App. Zugänge bleiben in der App. | – | ✓ Anmeldung über einen Proxy |
| <a id="f-einst-benutzer"></a>**Benutzer und Rollen** Mit Anmeldung hat jede Person einen eigenen Zugang, die Rolle Verwaltung oder Mitglied und ihre eigene Stufe und Sprache. *(seit 3.2, Einstellungen › Zugang und Sicherheit)* | – bleibt in der App. Personen und Zugänge bleiben in der App. | ◐ Anmeldung über Home Assistant. In der App für Home Assistant sind es die Benutzer von Home Assistant. | – |
| <a id="f-einst-sicherheit"></a>**Sicherheits-Check, Hostnamen und Einbetten** Die App zeigt, wie sie erreichbar ist, und du legst fest, unter welchen Namen sie antwortet und ob sie eingebettet werden darf. *(seit 2.6, Einstellungen › Zugang und Sicherheit)* | – bleibt in der App. Einstellungen bleiben in der App. | – | – |
| <a id="f-einst-rechnen"></a>**Rechenparameter** Prognosemodell, Empfehlungen, CO₂-Faktoren und CO₂-Preis lassen sich anpassen, jede Vorgabe nennt ihre Quelle. *(seit 3.12, Einstellungen › Rechnen)* | – bleibt in der App. Einstellungen bleiben in der App. | – | – |
| <a id="f-einst-system"></a>**Version, Diagnose und Gesundheitscheck** Die Seite System nennt Version und Datenverzeichnis und prüft, ob alles läuft. *(seit 1.2, Einstellungen › System)* | – bleibt in der App. Betrieb und Diagnose bleiben in der App. | – | ✓ Offene Schnittstelle (Der Gesundheitscheck dient auch Docker und Uptime-Monitoren) |
| <a id="f-einst-neue-version"></a>**Hinweis auf neue Versionen** Die App sagt, wenn es eine neue Version gibt, und zeigt nach dem Update, was neu ist. *(seit 3.6, Einstellungen › Anzeige und Erinnerungen)* | – | – | ✓ Versionsprüfung |

## Hilfe und Einstieg

Vom ersten Start bis zum Nachschlagen: Assistent, Beispielhaushalte, Handbuch und Bedienung am Handy. Wo: Fußzeile › Hilfe, Assistent beim ersten Start.

| Funktion | KI-Assistent | Home Assistant | Weitere Anbindungen |
|---|---|---|---|
| <a id="f-hilfe-assistent"></a>**Assistent „Mein Haus einrichten“** Sechs Stationen mit je einer Frage führen zum eigenen Haus, danach gibt es genau die Zähler, die es braucht. *(seit 3.2, beim ersten Start, später „Neu einrichten“)* | – bleibt in der App. Das Einrichten des Haushalts bleibt in der App. | – | – |
| <a id="f-hilfe-balkonkraftwerk"></a>**Balkonkraftwerk im Assistenten** Ein Balkonkraftwerk bekommt nur den Zähler der Erzeugung, ohne Einspeisezähler, und die Liste führt zum angenommenen Eigenverbrauch. *(seit 3.14, Assistent › Mein Zuhause › Was hast du außerdem?)* | – bleibt in der App. Das Einrichten des Haushalts bleibt in der App. | – | – |
| <a id="f-hilfe-erste-schritte"></a>**Erste Schritte und Hauszustand** Eine Liste führt vom ersten Stand bis zum Vertrag und hakt sich aus deinen Daten selbst ab, oben steht immer, wo das Haus steht. *(seit 2.13, Übersicht und Hilfe)* | – | – | – |
| <a id="f-hilfe-beispiel"></a>**Beispielhaushalte ansehen** Vier Beispielhaushalte und ein Schaufenster zeigen die App mit Daten, deine eigenen bleiben unberührt, und „Verlassen“ führt zum Stand davor. *(seit 3.2, Assistent und Einstellungen › Daten und Sicherung)* | ◐ liest zum Teil: `get_overview`. Ist ein Beispielhaushalt geladen, sagt es die Übersicht der KI zuerst, damit sie dessen Zahlen nicht als deine nennt. Laden und Verlassen bleiben in der App. | ◐ Stände senden. Stände, die währenddessen ankommen, hält die App zurück und übernimmt sie beim Verlassen ins eigene Haus. | – |
| <a id="f-hilfe-neu-anfangen"></a>**Neu anfangen** Du leerst das Haus ganz oder behältst Zähler und Verträge, immer mit einer Sicherung davor. *(seit 3.14, Einstellungen › Daten und Sicherung)* | – bleibt in der App. Löschen bleibt in der App. | – | – |
| <a id="f-hilfe-wegweiser"></a>**Wegweiser: Welcher Weg passt zu dir?** Ein paar Fragen führen zum passenden Aufbau, von ganz ohne Verbindung bis zum Smart Home, jeder Weg als Bild. *(seit 3.12, Hilfe › Wegweiser)* | – | – | – |
| <a id="f-hilfe-karte"></a>**So richtest du ein** Eine Karte zeigt jede Frage des Einstiegs und markiert, wo du gerade stehst. *(seit 3.14, Hilfe › So richtest du ein)* | – | – | – |
| <a id="f-hilfe-handbuch"></a>**Handbuch in der App** Das ganze Handbuch liegt auf dem eigenen Server, passend zur Version und ohne Internet, auf Deutsch und Englisch. *(seit 3.4, Hilfe › Handbuch)* | ✓ liest: `energietracker://hilfe/{path}`. Jede Seite des Handbuchs steht der KI als Lesestoff bereit. | – | – |
| <a id="f-hilfe-suche"></a>**Suche in Hilfe und Handbuch** Oben in der Hilfe suchst du über Begriffe, Anwendungsfälle und das ganze Handbuch, und ein Treffer führt in seinen Abschnitt. *(seit 3.14, Hilfe und Hilfe › Handbuch)* | – | – | – |
| <a id="f-hilfe-abschnitte"></a>**Abschnitte zum Aufklappen** In Hilfe und Handbuch stehen die Inhalte in Abschnitten zum Aufklappen, beim Öffnen zugeklappt, und ein Sprung öffnet seinen Abschnitt. *(seit 3.14, Hilfe und Hilfe › Handbuch)* | – | – | – |
| <a id="f-funktionsliste"></a>**Was Energietracker kann** Eine Tabelle nennt jede Funktion der App und sagt, was davon die KI, Home Assistant und andere Anbindungen können. *(seit 3.14, Hilfe › Was Energietracker kann)* | ✓ liest: `energietracker://hilfe/{path}`. Die Handbuchseite mit der Tabelle steht der KI als Lesestoff bereit. | – | – |
| <a id="f-hilfe-glossar"></a>**Glossar und Erklärungen zum Antippen** Neben Fachbegriffen steht ein ⓘ, das den Begriff erklärt, auch mit seinem Wortlaut auf der Rechnung deines Landes. *(seit 2.13, überall und Hilfe › Glossar)* | ✓ liest: `energietracker://hilfe/glossar`. Glossar und Formeln stehen der KI als Lesestoff bereit. | – | – |
| <a id="f-hilfe-herkunft"></a>**Woher eine Zahl kommt** Jede Zahl sagt, ob sie gemessen, eingetragen, verteilt, angenommen oder geschätzt ist. *(seit 3.7, überall, Zeichen ≈ an geschätzten Werten)* | ✓ liest: `get_overview`, `get_consumption`, `list_meters`, `energietracker://hilfe/herkunft`. Jedes lesende Werkzeug liefert die Herkunft an jeder Zahl mit. | – | – |
| <a id="f-hilfe-anwendungsfaelle"></a>**Anwendungsfälle und Anleitungen** Typische Haushalte von der Mietwohnung bis zum Eigenheim mit Wärmepumpe stehen Schritt für Schritt bereit. *(seit 3.2, Hilfe)* | – Die Seiten liest die KI als Teil des Handbuchs. | – | – |
| <a id="f-hilfe-handy"></a>**Am Handy wie eine App** Unten liegt eine Leiste mit „＋ Erfassen“ in der Daumenzone, Dialoge kommen als Blatt, und die Seite lässt sich auf dem Home-Bildschirm ablegen. *(seit 2.11, Handy und Tablet)* | – | – In der Seitenleiste von Home Assistant lässt sich die Seite nicht als eigene Handy-App ablegen. | – |
| <a id="f-hilfe-barrierearm"></a>**Für Tastatur und Vorleser** Kontraste nach WCAG AA, unter jedem Diagramm die Zahlen als Tabelle und eine Kurzbeschreibung für Vorleser. *(seit 2.0, überall)* | – | – | – |

## Wege zu Home Assistant

- **Stände senden:** Home Assistant schickt Zählerstände von selbst, auch als Stapel nach einem Ausfall.
- **Viertelstundenwerte:** Stände mit Zeitstempel ergeben den Verbrauch je Viertelstunde.
- **Sensoren:** Die Integration zeigt je Zähler Saldo, Verbrauch seit Jahresbeginn, Prognose und Tage seit der Ablesung, dazu Tank und Auszahlungen.
- **Sensor „Zu tun“:** Ein Sensor zählt die offenen Punkte und nennt den nächsten Punkt und den nächsten Termin.
- **Benachrichtigungen:** Die App meldet fällige Termine, Fristen, Warnungen und neue Post selbst an Home Assistant, jede Nachricht einmal.
- **App mit Seitenleiste:** Energietracker läuft als App in Home Assistant und steht dort in der Seitenleiste.
- **Anmeldung über Home Assistant:** In der App für Home Assistant melden sich die Benutzer von Home Assistant an, ohne eigenes Passwort.
- **Post per E-Mail:** Home Assistant reicht den Anhang einer E-Mail an den Posteingang weiter.
- **Ordner in der Freigabe:** Die App für Home Assistant liest einen Ordner der Freigabe „share“ als Posteingang.
- **Verlauf übernehmen:** Zähler und Stände ziehen aus dem Verlauf von Home Assistant um, mit Vorschau und Sicherung davor.
- **Hinweis „Stand steht“:** Bleibt ein Stand aus Home Assistant drei Tage stehen, sagt es die App und räumt die stehenden Stände auf Wunsch weg.
- **Kalender in Home Assistant:** Home Assistant kann das Kalender-Abo der App als Kalender einbinden.
- **Sicherung von Home Assistant:** Als App liegen die Daten im Speicher der App und damit in den Sicherungen von Home Assistant.
- **HTTPS mit eigenem Zertifikat:** Die App spricht Home Assistant auch über HTTPS mit einem selbst ausgestellten Zertifikat an.

## Weitere Anbindungen im Einzelnen

- **evcc:** Ladevorgänge der Wallbox aus evcc, als Datei oder per Abruf im Heimnetz.
- **Kalender-Abo:** Termine und Fristen als Abo für jede Kalender-App.
- **Wetterdienst:** Temperaturen und Klimanormal für den eigenen Standort von Open-Meteo, abschaltbar.
- **Börsenstrompreise:** Börsenpreise von SMARD, nur auf Knopfdruck, oder aus einer Datei.
- **Auslesen im Heimnetz:** Ein eigenes Sprachmodell im Heimnetz liest Post und Zählerfotos, nichts verlässt das Haus.
- **Auslesen in der Cloud:** Ein Dienst in der Cloud liest die Post mit deinem eigenen Schlüssel, nur wenn du es einschaltest.
- **Überwachter Ordner:** Ein PDF im überwachten Ordner landet von selbst im Posteingang.
- **Kurzbefehl vom iPhone:** Teilen und Energietracker wählen legt ein Dokument vom iPhone oder iPad ab.
- **ioBroker, Node-RED, openHAB:** Andere Systeme im Haus schicken Stände über denselben Weg wie Home Assistant.
- **Dateien aus Portalen:** Dateien von Netzbetreiber, Messstellenbetreiber, Wechselrichter oder Wärmepumpe mit Spaltenzuordnung einlesen.
- **Tabelle (CSV):** Als Tabelle hinein oder heraus, für Excel, LibreOffice und Skripte.
- **Offene Schnittstelle:** Eigene Skripte und Programme lesen und schreiben über die Schnittstelle, mit Schlüssel.
- **Anmeldung über einen Proxy:** Ein vorgeschalteter Proxy meldet die Person an.
- **Versionsprüfung:** Die App fragt bei GitHub nach, ob es eine neue Version gibt, abschaltbar.
