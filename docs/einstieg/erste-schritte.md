# Erste Schritte

[English](../en/einstieg/erste-schritte.md) · **Deutsch**

[← Kompendium-Index](../README.md)

Vom Installieren bis zur ersten Auswertung. **Die App führt dich mit der Liste „Erste Schritte“;** diese Seite erklärt
sie und führt zu den Anleitungen **Schritt für Schritt** je Fall. Alle Namen sind die der App.

---

## 0. Installieren und öffnen

Der Energietracker läuft bei dir, ohne Cloud-Konto und ohne Datenbank. Am schnellsten mit Docker:

```bash
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v "$PWD/data:/data" \
  ghcr.io/bingerminger/energietracker:3
```

Dann im Browser **http://localhost:8080** öffnen. Andere Wege (Home Assistant OS, PHP-Server, Apache, nginx) stehen
in [Installation](../betrieb/installation.md) und [Docker](../betrieb/docker.md).

---

## 1. So richtest du ein

Beim ersten Öffnen beginnt der Assistent von selbst. **Sechs Stationen, je Bildschirm eine Frage;** die Pfadleiste oben
zeigt, wo du bist, und unter jeder Wahl steht ein Satz, was sie bewirkt. Erklärungen stehen hinter **ⓘ**.

| Station | Frage | Was deine Antwort bewirkt |
|---|---|---|
| **1. Sprache** | „Welche Sprache sprichst du?“ | gilt sofort; das Land setzt Vorgaben. Klein darunter: **„Sicherung einspielen“** |
| **2. Mein Zuhause** | „Wie wohnst du?“, „Womit heizt du, und was hast du außerdem?“ | legt fest, welche Arten du siehst; Heizöl und Pellets mit Tank (Größe und Bestand freiwillig) |
| **3. Ansehen oder einrichten** | „Wie möchtest du anfangen?“ | **„Mein Haus einrichten“** *(empfohlen)* oder **„Beispielhaushalt ansehen“**, der zu deinen Antworten passt; klein **„Leer anfangen“** |
| **4. Daten** | „Hast du schon Daten?“, „Wie kommen neue Werte dazu?“ | einmalig (Sicherung, Umzug, Rechnungen) und laufend (von Hand, Home Assistant, Rechnungen) |
| **5. Stufe** | „Wie viel Erfahrung hast du?“ | Einsteiger, Erfahren oder Experte, mit Vorschlag aus deinen Antworten |
| **6. Fertig** | „Bereit zum Einrichten“ | **„Einrichten“** legt genau die Zähler an, die dein Haus braucht |

**Die ganze Karte** mit jeder Antwort, den Abzweigen und dem Hauszustand: **[So richtest du ein](so-richtest-du-ein.md)**
(in der App unter Hilfe → So richtest du ein).

- **Unterbrechen:** **„Später weitermachen“** merkt die Antworten auf diesem Gerät, beim nächsten Öffnen fragt der
  Assistent „Weitermachen bei Schritt …?“. **„Abbrechen“** speichert nichts.
- **Angelegt wird nur, was du wählst.** Bis v3.13 legte der erste Start für Gas, Strom, Wasser, Fernwärme und Heizwärme
  je einen leeren Zähler an, auch für Arten, die das Haus nicht hat. Seit v3.14 gibt es diese Zähler nicht mehr.
- **Später:** **„Neu einrichten“** (unten in der Liste „Erste Schritte“ oder unter Einstellungen → Für dich) fragt noch
  einmal und **ergänzt nur**, deine Werte bleiben. Löschen und von vorn beginnen heißt **„Neu anfangen“** und steht
  unter Einstellungen → **Daten und Sicherung**.
- **Ein eingerichtetes Haus** fragt nie mehr von selbst. Was von selbst erscheint, sagt der **Hauszustand** oben
  ([Hauszustand](so-richtest-du-ein.md#hauszustand)).

---

## 2. Schritt für Schritt: dein Fall

Jede Anleitung hat ein Ziel, die Schritte mit den Namen der App und das Ergebnis, das du danach siehst.

| Dein Fall | Anleitung | Zeit |
|---|---|---|
| **Ein Haus mit Strom, Wasser und Pellets,** noch leer | [Ein leeres Haus einrichten](tutorial-haus-einrichten.md) | 15 min |
| **Zur Miete:** Strom mit Vertrag, Heizung und Wasser über die Nebenkosten | [Zur Miete](tutorial-zur-miete.md) | 10 min |
| **Wärmepumpe, PV und Speicher** | [Wärmepumpe und PV bis zum Messkonzept](tutorial-waermepumpe-pv.md) | 20 min |
| **Home Assistant** liefert die Stände | [Home Assistant](tutorial-home-assistant.md) | 20 min |
| **Neu anfangen** oder den Beispielhaushalt verlassen | [Neu anfangen](tutorial-neu-anfangen.md) | 5 min |

**Weitere Fälle:** Versorgerpost auslesen lassen statt abtippen ([Haushalt aus
Dokumenten](../anleitungen/haushalt-aus-dokumenten.md)), Zähler und Stände aus einer anderen App
([Umzug](../anleitungen/umzug.md)), Fernwärme, WG, Vermieter und Wallbox ([Anwendungsfälle](../anleitungen/anwendungsfaelle.md)).
Welcher Weg für deine Werte passt, mit oder ohne Home Assistant und KI: [Wegweiser](wegweiser.md).

---

## 3. Die Liste „Erste Schritte“

**Wo sie steht:**

- **Auf der Übersicht** als Karte, bis die Grundlagen stehen. **„Ausblenden“** nimmt sie auf diesem Gerät weg.
- **Im Hauszustand** oben in der Seitenleiste (am Handy in der Kopfleiste neben dem Logo) als **„Einrichtung 3 von 7“**: wie
  viele Grundlagen geschafft sind. Ein Klick öffnet eine Karte mit dem nächsten Schritt und **„Wo bin ich?“**: die Karte
  [So richtest du ein](so-richtest-du-ein.md) mit **„Du bist hier“**, von dort weiter zur ganzen Liste in der Hilfe. Stehen die Grundlagen, zeigt er **„Eingerichtet“**; ist die Liste ausgeblendet, nur die Zahl.
- **In der Hilfe** immer, auch ausgeblendet und wenn alles geschafft ist.

**Die Gruppen:**

| Gruppe | Punkte |
|---|---|
| **Grundlagen** | „Verbrauchsarten und Zähler“, je Art „Erster Stand: …“, bei Heizöl und Pellets „Tank und erste Lieferung: …“, „Zweiter Stand“ (dann gibt es Verbrauch; bis die nächste Ablesung fällig ist, *wartet* er), je Art mit Verträgen „Preis oder Vertrag: …“ |
| **Erfahren** | „Ort für Wetter und Prognose“, mit Balkonkraftwerk „Eigenverbrauch annehmen“ *(v3.14.0)*, „Abrechnungsjahr und Abschlag“, „Erinnerungen“, zur Miete „Mietverhältnis“ |
| **Experte** | „Messkonzept“, „Home Assistant verbinden und Zähler zuordnen“, „Viertelstunden“, „KI verbinden“ (experimentell) |
| **Wege für deine Werte** | freiwillig: „Auslesen einrichten“, „Erste Rechnung ablegen“, „Umzug aus einer anderen App“; Home Assistant, wenn du es als Weg gewählt hast |
| **Wieder in Betrieb** | nur nach dem Einspielen einer Sicherung, für Verwalter, vor allen anderen: „Zugänge neu vergeben“, „Token für Home Assistant neu“, „KI-Schlüssel neu“, „Verbindungen prüfen“ |

**Der Punkt „Messkonzept“** öffnet den Assistenten **„Messkonzept
einrichten“** auf der Zählerseite von Strom.

**Verbindungen** stehen nicht im Assistenten, sondern als Punkte der Liste, jeder mit seiner Voraussetzung: „Personen
und Zugänge“ und „Benachrichtigungen an Home Assistant“ (Erfahren), „evcc anbinden“ (Experte).

**Technik und Anbindungen** *(v3.15.0)*: Die Punkte „Home Assistant verbinden und Zähler zuordnen“, „KI verbinden“,
„evcc anbinden“, „Benachrichtigungen an Home Assistant“ und „Personen und Zugänge“ folgen dem Schalter **„Technik und
Anbindungen zeigen“**: Ist er an, stehen sie offen in der Gruppe deiner Stufe, mit dem Hinweis, wohin sie gehören;
ist er aus, bleiben sie in ihrer Gruppe. Gezählt werden sie wie bisher
([Nutzungsstufen § 4](../referenz/stufen.md#4-technik-und-anbindungen-v3150)).

**Nach dem Einspielen einer Sicherung** zeigt die Liste Verwaltern zuerst **„Wieder in Betrieb“**: was eine Sicherung
bewusst nicht mitbringt. **„Verbindungen prüfen“** erscheint nur, wenn eine Verbindung mit eigener Seite unter
„Verbindungen“ eingerichtet ist: „Auslesen der Post“, „evcc“ oder „Benachrichtigungen“. **Schon das Öffnen** der Seite
„Verbindungen“ oder einer ihrer Unterseiten hakt den Punkt ab, „Erledigt“ geht auch. Schaltest du diese Verbindungen ab,
verschwindet der Punkt. **Der Wetter-Ort kommt unverändert mit** und löst keinen Punkt aus. Ist kein Punkt mehr offen,
ist das Haus wieder „Eingerichtet“.

**Der Stand je Punkt:** *geschafft*, **„Als Nächstes“** (höchstens ein Punkt, als gefüllter Knopf), *offen*,
**„wartet“** (es fehlt nur noch Zeit; zählt wie geschafft), **„Kann noch nicht beginnen“** mit dem Grund (etwa „Braucht
einen Stromzähler.“) und *optional*. **Ein Häkchen entsteht nur aus deinen Daten,** nie von Hand. Nur die Grundlagen
zählen für den Hauszustand.

**Nach dem ersten Stand:** Hat jede Art genau einen Stand, **wartet** „Zweiter Stand“, **bis die nächste Ablesung fällig
ist**: Die Grundlagen stehen ab dem ersten Tag und bleiben stehen. Fällig ist sie, sobald seit dem Stand mehr Tage
vergangen sind als unter „Warnung nach“ (Vorgabe 45). Der Punkt nennt diesen Tag und bietet eine eigene Erinnerung unter
„Termine“ an. **Ab diesem Tag** erinnert „Zu tun“ an die Ablesung („Zählerstand ablesen“), und der zweite Stand steht
wieder „Als Nächstes“ in der Liste. *(v3.15.0)* **Er zählt weiter, sobald die übrigen Grundlagen stehen:** Das Haus
bleibt „Eingerichtet“ und fällt nicht auf „Einrichtung n von m“ zurück. **Verbrauch sofort** bringt das freiwillige Feld **„Stand von der letzten
Rechnung“** auf „Zählerstände“: Es steht an jedem Zähler ohne Stand, sein Datum muss vor dem neuen Stand liegen, und
beide werden zusammen gespeichert.

**Heizöl und Pellets:** Den Verbrauch eines Tanks rechnet die App zwischen zwei bekannten Beständen, mindestens 14 Tage
auseinander. Beginnt der Tank heute, zählt eine Lieferung davor nicht: „Tank und erste Lieferung“ **wartet** dann auf
den nächsten Peilstand, frühestens 14 Tage nach dem Start, und zählt schon. **Verbrauch sofort** bringt das freiwillige
Feldpaar **„Bestand an einem früheren Tag“** (im Assistenten und im Dialog „Neuer Zähler“): Der Tank beginnt an diesem
Tag mit diesem Bestand, der Anfangsbestand gilt als Peilstand von heute, und Lieferungen dazwischen zählen.

**Nach Stufe:** Oben zeigt eine Pfadleiste die Stufen Grundlagen, Erfahren und Experte (erledigt, jetzt, kommt); die
Gruppe deiner Stufe trägt **„Du bist hier“**; ein neues Haus ohne Werte, für das noch niemand eine Stufe gewählt hat, steht bei
den Grundlagen. Gruppen darüber sind zugeklappt, nicht verschwunden. Was dein Haus
braucht, deine Stufe aber noch nicht zeigt (etwa das Messkonzept bei PV), steht als *empfohlen* in deiner Gruppe, mit
**„gehört zu Experte“**.
Ist deine Gruppe fertig, fragt die Übersicht einmal **„Bereit für mehr?“**; gewechselt wird erst auf deinen Klick.

**Wer was sieht:** Punkte, die nur Verwalter erledigen können (Ort, Home Assistant, KI, Auslesen einrichten, Umzug),
sehen Mitglieder nicht. Unten in der Liste stehen **„Neu einrichten“** (Mitglieder: „Meine Einstellungen“, nur Sprache
und Stufe) und **„Neu anfangen“** bzw., solange ein Beispielhaushalt geladen ist, **„Beispielhaushalt verlassen“**.
In einem **neuen Haus** nennt die Liste einem Mitglied keinen Weg der Verwalter: Der erste Punkt zeigt, wo die
Verbrauchsarten stehen, und sagt, dass eine Person mit Verwalterrechten das Haus mit Fragen einrichtet. Die Karte des
Hauszustands sagt dasselbe, ohne Knopf „Als Nächstes“, und das Willkommen zeigt weder diesen Knopf noch einen
Beispielhaushalt.

---

## 4. Auswerten

Sobald zwei Stände und ein Vertrag da sind:

- **Übersicht:** als Einsteiger drei Antworten (Reicht mein Abschlag? Mehr oder weniger als im Vorjahr? Was ist zu
  tun?), ab „Erfahren“ dazu Kacheln je Verbrauchsart.
- **Seite je Verbrauchsart:** Monatstabelle mit Verbrauch, Kosten und Saldo, die Vertrags- und Saldo-Karte mit der
  erwarteten Abrechnung.
- **Auswertungen → Analyse:** Verbrauch gegen Heizgradtage (Heizsignatur), mit dem Vergleich von fünf Modellen.
- **Prognose:** Verbrauch und Kosten der nächsten zwölf Monate.
- **Tarifvergleich:** „Soll ich wechseln?“ mit dem prognostizierten Jahresverbrauch, den Vergleichsportale abfragen,
  und dem Angebot als Schattenvertrag gegen den laufenden Vertrag.

**Gut zu wissen:**

- **Zählertausch:** Jeder Zähler ist eine Kette von Geräten. Beim Tausch trägst du Endstand alt und Anfangsstand neu
  ein; der Verbrauch läuft lückenlos weiter.
- **Viele alte Stände:** je Zähler als CSV (`datum;zaehlerstand;notiz;geschaetzt`), Format in der Zähleransicht unter
  „CSV-Import“; aus einer anderen App über den [Umzug](../anleitungen/umzug.md).
- **Wetter:** Heizanalyse und Prognose brauchen den Ort; die App holt die Temperaturen einmal am Tag selbst
  (Verbindungen → Wetterdaten). Übermittelt wird nur der auf rund 1 km gerundete Standort.

---

## 5. Sichern

Einstellungen → **Daten und Sicherung** → Sicherung und Wiederherstellung → **Sicherung herunterladen**: ein
vollständiger, portabler Stand (Format 3.0). Im Docker-Betrieb liegen deine Daten ohnehin im eingebundenen
`data/`-Ordner. Vor Neu anfangen, dem Beispielhaushalt und dem Löschen eines Zählers samt Daten legt die App
selbst eine Sicherung an ([Sicherung zurückholen](tutorial-neu-anfangen.md#5-sicherung-zurückholen)).

---

## Beispielhaushalt und Demo: drei Stufen zum eigenen Haus

1. **„Beispielhaushalt wählen“:** fünf erfundene Haushalte, von der Mietwohnung bis zum Haus mit Wärmepumpe und PV
   ([Die Beispielhaushalte](einrichtung.md#2-die-beispielhaushalte)).
2. **„Passend zu meinem Zuhause“:** erst „Mein Zuhause“ beantworten, dann der Beispielhaushalt, der dazu passt. Im
   Assistenten ist das **„Beispielhaushalt ansehen“** an der Station „Ansehen oder einrichten“.
3. **„Mein Haus einrichten“:** dein eigenes Haus, immer durch jemanden, der die Installation verwaltet.

- **In der App** gehen alle drei. Solange ein Beispielhaushalt geladen ist, sagt eine Leiste auf jeder Seite **„nicht
  deine Daten“** und bietet **„Verlassen“** an; ein anderer kommt über den Hauszustand oben („Anderen Beispielhaushalt“).
- **Ganz ohne Installation:** die [öffentliche Demo](https://bingerminger.github.io/energietracker/demo/) mit Stufe 1 und
  2; gespeichert wird dort nichts, am Ende steht, wie du installierst.

---

## Wie geht es weiter?

- **Welcher Weg passt zu dir, mit oder ohne Home Assistant und KI?** → [Wegweiser](wegweiser.md)
- **Haupt- und Unterzähler, Zähler bündeln?** → [Meter-Topologie](../verstehen/13-meter-topologie.md)
- **Werte automatisch aus Home Assistant?** → [Home Assistant](../anleitungen/home-assistant.md)
- **Mein Fall ist spezieller (WG, PV, Vermieter)?** → [Anwendungsbeispiele](../anleitungen/anwendungsfaelle.md)
- **Wie rechnet die Prognose genau?** → [Grundlagen & Methodik](../verstehen/00-overview.md)
- **Öl oder Pellets statt Gas?** → [Heizöl](../verstehen/05-heizoel.md) · [Pellets](../verstehen/06-pellets.md)

---

[← Kompendium-Index](../README.md)
