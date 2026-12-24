# So richtest du ein

<!-- Erzeugt von tools/build-onboarding-map.mjs aus public/js/lib/onboarding-map.js und den Katalogen. Nicht von Hand ändern. -->

**Deutsch** · [English](../en/einstieg/so-richtest-du-ein.md)

[← Kompendium-Index](../README.md)

Vom ersten Aufruf bis „eingerichtet“: jede Station mit ihrer Frage und dem, was deine Antwort bewirkt.

In der App steht dieselbe Karte unter **Hilfe → So richtest du ein**, mit **„Du bist hier“** an der Stelle, an der dein Haus gerade steht; der Hauszustand oben öffnet sie mit **„Wo bin ich?“**. Die Schritte im Einzelnen stehen in den Anleitungen am Ende, hier steht der Weg.

## Der Weg in sechs Stationen

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/main.de.narrow.svg"><img src="../ui/einstieg/main.de.svg" alt="Karte: Der Weg in sechs Stationen" width="760"></picture>

### 1. Sprache

**Frage:** Welche Sprache sprichst du?

- **Sprache:** **Gilt sofort** für die App; das Land setzt Vorgaben wie Wetterort und Heizgrenze.

**Immer erreichbar:** Sicherung einspielen → Einstellungen → Daten und Sicherung

> ⓘ Das Land schlägt Vorgaben vor; was es setzt, steht gleich darunter. Alles bleibt später änderbar.

### 2. Mein Zuhause

**Frage:** Wie wohnst du?

- **Zur Miete:** **Dann** schlagen wir „Einsteiger“ vor; eigene Verträge für Wasser und Heizung sind freiwillig.
- **Eigentumswohnung:** **Dann** geht es um Strom und Heizung; Wasser läuft oft über das Hausgeld.
- **Eigenes Haus:** **Dann** fragen wir nach Heizung, Strom und Wasser, jeweils mit eigenem Zähler.

> ⓘ Davon hängen die Vorschläge ab, etwa die Stufe. Gespeichert wird es als Wohnverhältnis (Miete oder Eigentum); beim ersten Einrichten bei Wohnung oder Haus auch als Gebäudetyp, wenn dort noch keiner steht.

**Frage:** Womit heizt du, und was hast du außerdem?

- **Heizung, Strom, Wasser und was du außerdem hast:** **Am Schluss legen wir an:** die gewählten Arten. Vorher entsteht nichts.

> ⓘ Eine zweite Heizung oder weitere Arten schaltest du später unter **Haushalt → Verbrauchsarten** ein.

> ⓘ Speicher und E-Auto bekommen keinen eigenen Zähler. Wie sie angeschlossen sind, richtest du später im Messkonzept ein. Ein Balkonkraftwerk bekommt nur einen Zähler für die Erzeugung, keinen Einspeisezähler; Photovoltaik und Balkonkraftwerk schließen sich aus.

**Frage:** Womit wird die Wärme erzeugt? (nur bei „Heizwärme“, freiwillig)

- **Gas, Heizöl, Holzpellets, Fernwärme oder Strom:** **Dann** steht „der gewählte Energieträger“ unter Haushalt → Gebäude bei „Heizwärme kommt aus“, und die Heizwärme hat das CO₂ dieses Energieträgers.
- **Weiß ich nicht:** **Dann** bleibt „Heizwärme kommt aus“ leer, und die Heizwärme hat kein CO₂, bis du es unter Haushalt → Gebäude einträgst.

> ⓘ Das steht in der Heizkostenabrechnung, meist als Brennstoff oder Energieträger der Heizanlage. Daraus rechnet die App das CO₂ deiner Heizwärme; gezählt wird weiter die Wärme.

### 3. Ansehen oder einrichten

**Frage:** Wie möchtest du anfangen?

- **Mein Haus einrichten:** **Dann** fragen wir nach deinen Daten; angelegt wird erst am Schluss.
- **Beispielhaushalt ansehen:** **Dann siehst du** einen ausgefüllten Haushalt. Später geht es mit deinen Antworten bei „Daten“ weiter.

**Immer erreichbar:** Leer anfangen → Erste Schritte

> ⓘ Ohne Fragen, ohne Zähler und ohne Verbrauchsarten; der Assistent endet hier. Die Liste „Erste Schritte“ führt dich zuerst zur Wahl der Verbrauchsarten.

**Frage:** Welchen Beispielhaushalt möchtest du ansehen?

- **Einer der sechs Beispielhaushalte:** **Deine Daten bleiben unberührt:** Vorher sichert die App den jetzigen Stand. Du kannst den Beispielhaushalt jederzeit verlassen, zurück zum Stand davor oder leer.

> ⓘ Der Beispielhaushalt bringt seine Arten mit; die App zeigt danach genau diese.

### 4. Daten

**Frage:** Hast du schon Daten?

- **Nein:** **Dann** trägst du nach dem Einrichten den ersten Zählerstand ein.
- **Ja, eine Sicherung dieser App:** **Dann spielst du die Sicherung ein;** danach ist alles wieder da. Kein weiterer Schritt.
- **Aus einer anderen App umziehen:** **Dann** geht es nach dem Einrichten zum Umzug: einmal übernehmen, danach weiter wie unten gewählt.
- **Aus Dokumenten:** **Dann** geht es nach dem Einrichten zum Posteingang; die App liest die Rechnungen aus.

> ⓘ **Einmalig und laufend** sind zwei Fragen: Was schon da ist, kommt einmal herein; wie neue Werte kommen, gilt danach. Daraus entstehen die Punkte der Liste „Erste Schritte“.

**Frage:** Wie kommen neue Werte dazu?

- **Von Hand:** **Dann** erinnert dich die App ans Ablesen.
- **Home Assistant:** **Dann** verbindest du Home Assistant unter Verbindungen; die Liste „Erste Schritte“ zeigt den Punkt.
- **Rechnungen laufend:** **Dann** steht der Posteingang in der Liste „Erste Schritte“ unter „Wege für deine Werte“, markiert mit „empfohlen“.
- **Später entscheiden:** **Dann** entscheidest du später; eingerichtet wird dafür nichts.

> ⓘ **KI (experimentell):** Eine KI verbindest du später; der Punkt steht dann in der Liste „Erste Schritte“.

### 5. Stufe

**Frage:** Wie viel Erfahrung hast du?

- **Einsteiger:** Sehen, was du verbrauchst, was es kostet und ob der Abschlag reicht. Stände erfassen, Post vom Versorger auslesen lassen, Termine erledigen.
- **Erfahren:** Dazu vergleichen und prüfen: Tarife und Wechsel, Rechnungen, Analysen mit Wetter, Zähler-Aufbau, Mietverhältnis.
- **Experte:** Alles Fachliche: Viertelstunden und Nachrechnung je Zähler, Rechenparameter, CO₂-Faktoren, Sonderfälle von Tarif und Netzentgelt.

> ⓘ Die Stufe lässt sich jederzeit oben neben Tag/Nacht umstellen. Braucht dein Haushalt mehr, schlägt die App es dir einmal vor.

### 6. Fertig

**Frage:** Bereit zum Einrichten

- **Einrichten:** **Dann** legt die App die Zähler der gewählten Arten an, und die Liste „Erste Schritte“ führt weiter.

> ⓘ Mit Zählerständen und einem Vertrag mit Abschlag zeigt jede Verbrauchsart ihren Saldo: gemessen bis zur letzten Ablesung, geschätzt bis heute und erwartet zur Abrechnung.

## Die Abzweige

<a id="u-d"></a>

### Daten

Zwei kurze Fragen: was schon da ist (einmalig) und wie neue Werte dazukommen (laufend). Eine Sicherung dieser App endet hier.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/sub-u-d.de.narrow.svg"><img src="../ui/einstieg/sub-u-d.de.svg" alt="Karte: Daten" width="760"></picture>

*Kommt von:* Daten

- Nein → Wie kommen neue Werte dazu?
- Ja, eine Sicherung dieser App → Einstellungen → Daten und Sicherung
- Aus einer anderen App umziehen → Einstellungen → Daten und Sicherung (nach „Einrichten“)
- Aus Dokumenten → Posteingang (nach „Einrichten“)
- Von Hand → Übersicht (nach „Einrichten“)
- Home Assistant → Verbindungen → Home Assistant (nach „Einrichten“)
- Rechnungen laufend → Posteingang (nach „Einrichten“)
- Später entscheiden → Übersicht (nach „Einrichten“)

<a id="u-a"></a>

### Beispielhaushalt ansehen

Der Beispielhaushalt, der zu deinen Antworten passt. Eine Leiste sagt auf jeder Seite „nicht deine Daten“; „Verlassen“ führt zurück.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/sub-u-a.de.narrow.svg"><img src="../ui/einstieg/sub-u-a.de.svg" alt="Karte: Beispielhaushalt ansehen" width="760"></picture>

*Kommt von:* Welchen Beispielhaushalt möchtest du ansehen?, Hilfe, Einstellungen → Daten und Sicherung

- Zum Stand davor → Übersicht
- Leer anfangen → Sprache
- Jetzt mein Haus einrichten → Daten

<a id="u-l"></a>

### Erste Schritte

Nach „Einrichten“ führt die Liste Punkt für Punkt weiter, nach Stufen. Ein Häkchen entsteht nur aus deinen Daten. Der zweite Stand wartet bis zur nächsten Ablesung und zählt so lange schon; danach erinnern die Liste und „Zu tun“ daran. Stehen die übrigen Grundlagen, bleibt das Haus eingerichtet.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/sub-u-l.de.narrow.svg"><img src="../ui/einstieg/sub-u-l.de.svg" alt="Karte: Erste Schritte" width="760"></picture>

*Kommt von:* Fertig, Übersicht, Hilfe

- Als Nächstes → Zählerstände
- Neu einrichten → Neu einrichten oder neu anfangen
- Messkonzept → Messkonzept
- Verbindungen → Verbindungen
- Rollen → Rollen

<a id="u-n"></a>

### Neu einrichten oder neu anfangen

„Neu einrichten“ fragt noch einmal und ergänzt nur; „Neu anfangen“ löscht, mit einer Sicherung davor.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/sub-u-n.de.narrow.svg"><img src="../ui/einstieg/sub-u-n.de.svg" alt="Karte: Neu einrichten oder neu anfangen" width="760"></picture>

*Kommt von:* Erste Schritte, Einstellungen → Für dich, Einstellungen → Daten und Sicherung

- Neu einrichten → Sprache
- Neu anfangen → Einstellungen → Daten und Sicherung
- Beispielhaushalt verlassen → Einstellungen → Daten und Sicherung
- Zähler samt Daten löschen → Haushalt → Zähler

<a id="u-m"></a>

### Messkonzept

Wie die Zähler am Stromanschluss hängen. Frei ab einem Stromzähler, empfohlen bei PV, Wärmepumpe oder Speicher.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/sub-u-m.de.narrow.svg"><img src="../ui/einstieg/sub-u-m.de.svg" alt="Karte: Messkonzept" width="760"></picture>

*Kommt von:* Erste Schritte

- Messkonzept → Haushalt → Zähler

<a id="u-x"></a>

### Abbrechen oder später weitermachen

„Später weitermachen“ merkt sich deine Antworten auf diesem Gerät; „Abbrechen“ speichert nichts.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/sub-u-x.de.narrow.svg"><img src="../ui/einstieg/sub-u-x.de.svg" alt="Karte: Abbrechen oder später weitermachen" width="760"></picture>

*Kommt von:* Sprache, Mein Zuhause, Ansehen oder einrichten, Daten, Stufe, Fertig

- Später weitermachen → Übersicht
- Abbrechen → Übersicht
- Weitermachen → Sprache

<a id="u-v"></a>

### Verbindungen

Nicht im Assistenten: Personen, Wetter, Home Assistant, evcc, Auslesen, KI und Benachrichtigungen stehen als Punkte in der Liste, jeder mit seiner Voraussetzung.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/sub-u-v.de.narrow.svg"><img src="../ui/einstieg/sub-u-v.de.svg" alt="Karte: Verbindungen" width="760"></picture>

*Kommt von:* Erste Schritte

- Personen und Zugänge → Einstellungen → Zugang und Sicherheit
- Ort für Wetter und Prognose → Verbindungen → Wetterdaten
- Home Assistant verbinden und Zähler zuordnen → Verbindungen → Home Assistant
- evcc anbinden → Verbindungen → evcc
- Auslesen einrichten → Verbindungen → Post und Fotos auslesen
- KI verbinden → Verbindungen → KI-Assistenten
- Benachrichtigungen an Home Assistant → Verbindungen → Home Assistant → Benachrichtigungen

<a id="u-r"></a>

### Rollen

Verwalter richten das Haus ein. Im Assistenten („Meine Einstellungen“) wählt ein Mitglied nur Sprache und Stufe; die Verbrauchsarten ändert es wie die übrigen Angaben des Haushalts unter Einstellungen. In der Liste sieht es seine eigenen Punkte.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/sub-u-r.de.narrow.svg"><img src="../ui/einstieg/sub-u-r.de.svg" alt="Karte: Rollen" width="760"></picture>

*Kommt von:* Erste Schritte, Einstellungen → Für dich

- Meine Einstellungen → Sprache
- Erste Schritte → Erste Schritte
- Zugang und Sicherheit → Einstellungen → Zugang und Sicherheit

## Hauszustand

Eine Regel entscheidet, was von selbst erscheint. Ein eingerichtetes Haus stört kein Assistent mehr.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/life.de.narrow.svg"><img src="../ui/einstieg/life.de.svg" alt="Karte: Hauszustand" width="760"></picture>

| Zustand | Was von selbst erscheint |
|---|---|
| **Neu** | Der Assistent öffnet sich von selbst, mit der Sprache zuerst. |
| **Beispiel** | Eine Leiste auf jeder Seite, kein Assistent. |
| **Einrichtung n von m** | Die Liste „Erste Schritte“, bis die Grundlagen stehen. |
| **Eingerichtet** | Nur der Haken oben; nie mehr ein Assistent von selbst. Nimmt „Neu einrichten“ eine Art dazu, bleibt das Haus eingerichtet, und die neue Art steht unter „Zu tun“. |
| **Wieder in Betrieb** | Die Liste „Wieder in Betrieb“: Zugänge, Token und Verbindungen. |

- Neu → Beispiel: Beispielhaushalt ansehen
- Beispiel → Neu: Verlassen
- Beispiel → Einrichtung n von m: Jetzt mein Haus einrichten
- Neu → Einrichtung n von m: Einrichten
- Einrichtung n von m → Eingerichtet: Grundlagen geschafft
- Eingerichtet → Eingerichtet: Neu einrichten
- Eingerichtet → Neu: Neu anfangen
- Neu → Wieder in Betrieb: Sicherung einspielen
- Eingerichtet → Wieder in Betrieb: Sicherung einspielen
- Wieder in Betrieb → Eingerichtet: Erledigt

**Eingerichtet** ist ein Haus, sobald der Assistent fertig ist oder Werte da sind. Dann ergänzt „Neu einrichten“ nur und schaltet nichts ab. Weitere Zugänge oder Verbindungen allein richten kein Haus ein.

## Drei Stufen zum eigenen Haus

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/stages.de.narrow.svg"><img src="../ui/einstieg/stages.de.svg" alt="Karte: Drei Stufen zum eigenen Haus" width="760"></picture>

1. **Beispielhaushalt wählen:** Sechs Haushalte, von der Mietwohnung bis zum Haus mit Wärmepumpe und PV. In der Demo wird nichts gespeichert.
2. **Passend zu meinem Zuhause:** Zwei kurze Fragen zu deinem Zuhause, dann der Beispielhaushalt, der dazu passt.
3. **Mein Haus einrichten:** Weiter zu deinen Daten und zur Stufe. Angelegt wird erst am Schluss, genau was dein Haus braucht.

- **Demo im Browser:** Stufe 1 und 2, am Ende ein Hinweis, wie du installierst.
- **In der App:** alle drei Stufen; Stufe 1 auch über den Hauszustand („Anderen Beispielhaushalt“).

## Eine Karte, ein Zustand

Diese Karte beschreibt den Weg, der Hauszustand sagt, wo du stehst. Was du siehst, liest aus diesen beiden.

<picture><source media="(max-width: 600px)" srcset="../ui/einstieg/net.de.narrow.svg"><img src="../ui/einstieg/net.de.svg" alt="Karte: Eine Karte, ein Zustand" width="760"></picture>

- **Startbildschirm und Assistent** liest Karte des Einstiegs und Hauszustand
- **Hauszustand oben** liest Karte des Einstiegs und Hauszustand
- **Erste Schritte** liest Karte des Einstiegs
- **Leiste des Beispielhaushalts** liest Karte des Einstiegs
- **So richtest du ein** liest Karte des Einstiegs und Hauszustand
- **Doku und Projektseite** liest Karte des Einstiegs

## Schritt für Schritt

Dieselben Stationen mit allen Knöpfen, je Fall vom leeren Haus bis zum ersten Verbrauch:

- [Ein leeres Haus einrichten](tutorial-haus-einrichten.md)
- [Zur Miete](tutorial-zur-miete.md)
- [Wärmepumpe und PV bis zum Messkonzept](tutorial-waermepumpe-pv.md)
- [Home Assistant](tutorial-home-assistant.md)
- [Neu anfangen](tutorial-neu-anfangen.md)
- [Erste Schritte](erste-schritte.md)
- [Wegweiser](wegweiser.md)

[← Kompendium-Index](../README.md)
