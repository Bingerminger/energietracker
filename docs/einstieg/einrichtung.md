# Einrichten und Nutzungsstufen

**Deutsch** · [English](../en/einstieg/einrichtung.md)

[← Kompendium-Index](../README.md)

Seit **v3.2.0** beginnt eine neue Installation mit ein paar Fragen statt mit
einer leeren Oberfläche. Seit **v3.14.0** gehen sie in dieser Reihenfolge:
**Sprache → Mein Zuhause → Ansehen oder einrichten → Daten → Stufe → Fertig**.
Angelegt wird nur, was du wählst, und erst am Schluss. Die Nutzungsstufe
bestimmt, wie viel die Oberfläche zeigt — gerechnet wird in jeder Stufe alles.
Schaubilder erklären die wichtigsten Zahlen mit deinen eigenen Daten.

---

## 1. Der Einrichtungsassistent

### Wann er erscheint

Von selbst erscheint er **nur in einem neuen Haus**: noch nichts eingerichtet,
keine Zähler und Werte, keine weiteren Zugänge, keine Verbindungen (Home
Assistant, evcc, Auslesen der Dokumente, Benachrichtigungen).

- **Beim allerersten Start** einer neuen Installation — etwa in einem frischen
  Docker-Container oder in der Home-Assistant-App. Er kommt bei jedem Öffnen
  wieder, bis das Haus eingerichtet ist; **„Abbrechen“** speichert nichts.
- **Nie in einem eingerichteten Haus**, auch nicht nach einem Update, beim
  Beispielhaushalt oder nach dem Einspielen einer Sicherung. Dort führt die
  Liste „Erste Schritte“ ([Erste Schritte](erste-schritte.md)), nach einer
  Sicherung zuerst **„Wieder in Betrieb“** (Zugänge, Token, Verbindungen). In
  welchem Zustand das Haus ist, zeigt der **Hauszustand** oben
  ([Hauszustand](so-richtest-du-ein.md#hauszustand)).
- **Über die Einstellungen:** Für dich → Karte „Nutzungsstufe und Einrichtung“
  → **„Neu einrichten“** ([Erneut starten](#erneut-starten)). Mitglieder sehen
  dort **„Meine Einstellungen“**: nur ihre Sprache und ihre Stufe.
- **In der öffentlichen Demo**, solange dieser Browser noch keinen
  Beispielhaushalt gewählt hat ([§ 5](#5-die-öffentliche-demo)).

### Die Schritte

Die Karte mit allen Stationen, Abzweigen und dem Hauszustand steht unter
[So richtest du ein](so-richtest-du-ein.md) (in der App: Hilfe → So richtest du
ein, mit „Du bist hier“). Oben steht eine **Pfadleiste mit sechs Stationen**: **„Sprache“**,
**„Mein Zuhause“**, **„Ansehen oder einrichten“**, **„Daten“**, **„Stufe“**,
**„Fertig“** — erledigt, jetzt, kommt („Schritt 1 von 6 · Sprache“). Je
Bildschirm eine Frage; unter jeder Antwort steht in einem Satz, was sie bewirkt.
Der Knopf nennt die nächste Station wie die Pfadleiste („Weiter: Mein Zuhause“),
innerhalb einer Station den nächsten Schritt („Weiter: Womit?“). **„Zurück“** behält
jede Antwort, **„Abbrechen“** speichert nichts, **„Später weitermachen“** merkt
die Antworten auf diesem Gerät (nicht auf dem Server); beim nächsten Öffnen
fragt der Assistent „Weitermachen bei Schritt n?“.

1. **„Sprache“** — Im neuen Haus steht über der Frage ein Willkommen: was die
   App aus deinen Zählerständen rechnet und dass erst am Schluss etwas angelegt
   wird. **„Welche Sprache sprichst du?“** Eine der sieben
   Oberflächensprachen; eine andere Wahl gilt sofort, auch für die Seite hinter
   dem Assistenten und die Leiste unten. Der Assistent bleibt dabei offen. Darunter das Land,
   vorgewählt aus dem Browser (`de-AT` → Österreich). Aufklappbar steht, was
   gilt bzw. was das Länderprofil beim Wechsel setzt: Schreibweise von Zahlen,
   Beträgen und Daten, Währung, Zeitzone, Wetterort, Heizgrenze, CO₂ Strom und
   die Einheit des Brennwerts ([Länderprofile](../verstehen/14-laenderprofile.md)).
   Die Schreibweise folgt Sprache *und* Land, aber nur, wenn die Sprache im
   Land gesprochen wird — Englisch mit Deutschland schreibt britisch
   („1,234.5“, „31/12/2026“). Klein darunter: **„Sicherung einspielen“**.
2. **„Mein Zuhause“** — zwei Fragen:
   - **„Wie wohnst du?“**: zur Miete, Eigentumswohnung oder eigenes Haus. Daraus
     folgen das Wohnverhältnis und der Vorschlag für die Stufe. *(v3.14.0)*
     „Einrichten“ trägt bei der Eigentumswohnung den **Gebäudetyp** „Wohnung“
     ein, beim eigenen Haus „Ein-/Zweifamilienhaus“, solange unter Haushalt →
     Gebäude keiner gespeichert ist; „zur Miete“ sagt nicht, ob Wohnung oder
     Haus, und lässt ihn, wie er ist.
   - **„Womit?“**: die **Heizung als eine Frage** (Gas, Heizöl, Holzpellets,
     Fernwärme, Wärmepumpe, Heizwärme mit Wärmezähler, keine eigene), dazu
     Strom (vorgewählt), Wasser, Photovoltaik, Balkonkraftwerk, Speicher, E-Auto.
     *(v3.14.0)* **„Balkonkraftwerk“** legt nur den Zähler der PV-Erzeugung an, mit
     dem Haken „Balkonkraftwerk“, keinen Einspeisezähler; Photovoltaik und
     Balkonkraftwerk schließen sich aus ([PV §8](../verstehen/12-pv.md#8-balkonkraftwerk-v310)). Bei Heizöl und
     Holzpellets stehen **Tank-Kapazität und Anfangsbestand** gleich da, beide
     **freiwillig**: Lässt du beide leer, legst du den Tank später an, und die
     Liste „Erste Schritte“ führt hin. Ist nur eines ausgefüllt, steht der
     Fehler am anderen Feld; ist der Bestand größer als der Tank (vertauschte
     Felder), steht er am Bestand. *(v3.14.0)* Darunter freiwillig **„Bestand an
     einem früheren Tag“** mit Tag: Dann beginnt der Tank an diesem Tag, der
     Anfangsbestand gilt für heute, und es gibt gleich einen Verbrauch
     ([Heizöl verstehen](../verstehen/05-heizoel.md)). *(v3.14.0)* Die Heizung trägt „Einrichten“
     auch unter Haushalt → Gebäude als „Heizwärme kommt aus“ ein (Wärmepumpe als
     Strom), wenn dort nichts steht; „keine eigene“ sagt es nicht. Bei
     Heizwärme mit Wärmezähler fragt der Assistent direkt darunter
     **freiwillig** **„Womit wird die Wärme erzeugt?“**: Gas, Heizöl,
     Holzpellets, Fernwärme, Strom oder **„Weiß ich nicht“** (vorgewählt, lässt
     alles, wie es ist). Den Brennstoff nennt die Heizkostenabrechnung; die
     Antwort steht danach unter „Heizwärme kommt aus“ und gibt der Heizwärme ihr
     CO₂. Die Frage kommt nur, solange „Heizwärme kommt aus“ leer ist.

   ![Schritt „Womit?“ mit Strom, Wasser und Holzpellets samt Tank](../ui/screenshots/einrichtung-zaehler.png)

3. **„Ansehen oder einrichten“** — **„Wie möchtest du anfangen?“**:
   - **„Mein Haus einrichten“** *(empfohlen)* — weiter mit „Daten“.
   - **„Beispielhaushalt ansehen“** *(nur Verwalter)* — vorgewählt ist der
     Haushalt, der zu „Mein Zuhause“ passt, auch zur Heizung (mit Heizöl,
     Holzpellets oder Fernwärme im Haus das **Schaufenster**, dort gibt es
     Tank und Fernwärme). *(v3.14.0)* Jeder Beispielhaushalt heißt bei der Wahl
     wie in der Leiste und im Hauszustand (etwa „Zur Miete“), darunter ein Satz,
     was er zeigt. Zeigt kein Haushalt Wohnform und Heizung zugleich (zur Miete oder in der
     Wohnung mit Wärmepumpe, in der Wohnung oder im Haus mit Heizwärme vom Wärmezähler), sagt der Satz
     **„kommt deinen Antworten am nächsten“** statt „passt zu deinen Antworten“. Die übrigen bleiben wählbar
     ([§ 2](#2-die-beispielhaushalte)). Deine Antworten bleiben gemerkt:
     **„Jetzt mein Haus einrichten“** im Dialog „Beispielhaushalt verlassen“
     macht bei „Daten“ weiter.
   - Klein: **„Leer anfangen“** — ohne weitere Fragen, ohne Zähler und **ohne
     eingeschaltete Verbrauchsart**; der Assistent endet hier. Die Liste „Erste
     Schritte“ führt zuerst zur Wahl der Verbrauchsarten, die Seitenleiste zeigt
     bis dahin „Verbrauchsarten wählen“. (Im Dialog „Beispielhaushalt verlassen“
     heißt „Leer anfangen“: das Beispiel geht, und der Assistent beginnt von vorn.)
4. **„Daten“** — zwei Fragen:
   - **„Hast du schon Daten?“** — nein · ja, eine Sicherung dieser App (dann
     **„Sicherung einspielen“**, kein weiterer Schritt) · **„Aus einer anderen
     App umziehen“** *(nur Verwalter)* · **„Aus Dokumenten“** (Rechnungen als
     PDF; darunter, welche Dokumente helfen, und „Auslesen einrichten“). Das ist
     der **einmalige** Weg (`setup_source`).
   - **„Wie kommen neue Werte dazu?“** (Schritt „Werte“) — **„Von Hand“** *(Standard)* ·
     **„Home Assistant“** (in der Home-Assistant-App vorgewählt) · **„Rechnungen
     laufend“** · **„Später entscheiden“**. Das ist der **laufende** Weg
     (`setup_way`). Eine KI (experimentell) verbindest du später; der Punkt
     steht dann in der Liste. Wer unsicher ist, öffnet die Kurzauswahl im
     [Wegweiser](wegweiser.md).
5. **„Stufe“** — zuletzt, mit Vorschlag aus „Mein Zuhause“ und „Daten“:
   Einsteiger, Erfahren oder Experte, je mit einem Satz, was sie zeigt
   ([§ 3](#3-nutzungsstufen)). Zur Miete und in der Eigentumswohnung
   „Einsteiger“, im eigenen Haus „Erfahren“; mit
   Wärmepumpe, PV und Speicher „Erfahren“ mit dem Hinweis, dass sich später
   „Experte“ lohnt. Hat das Haus Zähler, bleibt die eingestellte Stufe
   vorgewählt. *(v3.15.0)* Darunter steht der Schalter **„Technik und Anbindungen
   zeigen“**, vorbelegt nach der Stufe (aus bei Einsteiger, an ab Erfahren);
   gespeichert wird er nur, wenn du ihn änderst. Mit dem Weg **Home Assistant**
   (Schritt „Daten“) ist er an und wird so gespeichert, in jeder Stufe; bis v3.14
   schlug dieser Weg stattdessen „Erfahren“ vor.
6. **„Fertig“** — die Zusammenfassung: Haushalt, Stufe, die neuen Zähler, ein
   Tank für später und *(v3.14.0)* „Heizwärme kommt aus: …“, wenn „Einrichten“
   die Heizung oder die Antwort auf „Womit wird die Wärme erzeugt?“ dort
   einträgt. Darunter der Hinweis auf neue Versionen.

Gespeichert wird erst mit **„Einrichten“**: zuerst je gewählter Art ohne Zähler
ein Zähler (Heizöl und Holzpellets mit Tank, wenn Größe und Bestand da sind),
dann die aktiven Verbrauchsarten, das Wohnverhältnis (Haushalt → Gebäude →
„Ich wohne“), beide Wege und die Stufe. Danach geht es zum einmaligen Weg
(Umzug, Posteingang), sonst zum laufenden (Home Assistant) oder zur Übersicht.
Sprache und Land nur, wenn du sie geändert hast:

- Die **Sprache** wird zur Standardsprache der Installation (Jahresbericht,
  CSV, neue Geräte). Hat dieses Gerät — oder mit Anmeldung deine Person —
  eine eigene Sprache, zieht sie mit.
- Das **Land** geht denselben Weg wie in den Einstellungen und übernimmt das
  Länderprofil. Festgeschrieben wird dabei nur, was vom Standard abweicht —
  dieselbe Regel wie beim Erststart.

| Antwort | Verbrauchsarten |
|---|---|
| Strom | Strom |
| Wasser | Wasser |
| Heizung Gas, Heizöl, Holzpellets, Fernwärme | die gleichnamige Art (Heizöl und Holzpellets mit Tank) |
| Heizung Wärmepumpe | Strom (die Wärmepumpe läuft mit Strom; ihren eigenen Zähler richtet das Messkonzept ein) |
| Heizung Heizwärme (Wärmezähler) | Heizwärme |
| Photovoltaik | PV-Einspeisung und PV-Erzeugung |
| Speicher, E-Auto | keine eigene Art (E-Auto: Strom); angeschlossen im Messkonzept |

Jeden Weg gibt es als Anleitung **Schritt für Schritt**, vom leeren Haus bis zum
ersten Verbrauch: [Erste Schritte](erste-schritte.md#2-schritt-für-schritt-dein-fall).

### Erneut starten

Einstellungen → Für dich → Karte „Nutzungsstufe und Einrichtung“ →
**„Neu einrichten“**, ebenso unten in der Liste „Erste Schritte“.
**„Neu einrichten“ löscht nichts;** Löschen heißt
„Neu anfangen“ und steht unter Daten und Sicherung
([Neu anfangen](tutorial-neu-anfangen.md)). Ist das Haus neu, beginnt der
Assistent bei „Sprache“. Sonst zuerst **„Du hast schon Daten“** mit der
Zählung (etwa „Im Haushalt: 3 Zähler, 120 Ablesungen, 2 Verträge.“):

- **„Weiter mit deinen Daten“** — **Ergänzen**: fünf Stationen ohne
  „Ansehen oder einrichten“ und ohne „Hast du schon Daten?“, vorgewählt mit
  deinen Antworten. Der Assistent fügt nur hinzu: fehlende Arten und Zähler;
  **er schaltet nichts ab**, die eingeschalteten Arten bleiben (der Schritt sagt,
  welche), deine Werte bleiben. **„Womit?“ ist mit den Arten vorbelegt, die du
  gewählt hast** (Seite Verbrauchsarten, Assistent) oder, ohne Wahl, die Zähler
  haben; die Vorgabe Gas, Strom, Wasser allein hakt nichts an. Vor dem
  Übernehmen nennt „Fertig“ die Folgen: Personen, Termine und Verbindungen
  bleiben, wie sie sind. Der Knopf am Schluss heißt **„Übernehmen“**.
- **„Neu anfangen“** *(nur Verwalter)* — öffnet unter Daten und Sicherung den
  Dialog: ganz leer oder Zähler und Verträge behalten, mit Sicherung davor.
- **„Beispielhaushalt verlassen“** *(nur Verwalter, wenn einer geladen ist)* —
  zurück zum Stand davor oder leer.

Mit [Benutzern](../anleitungen/benutzer.md) richtet das Haus ein, wer die
Installation verwaltet; ein Mitglied öffnet **„Meine Einstellungen“** mit der
eigenen Sprache und Stufe.

---

## 2. Die Beispielhaushalte

Sechs Beispielhaushalte stehen zur Wahl — fünf zu den häufigen Fällen *(seit v3.15.0
auch die Wohnung mit Balkonkraftwerk)* und
das **Schaufenster**, der bisherige Demo-Haushalt mit fast allen
Verbrauchsarten. Alle sind erfunden: Namen, Anbieter und Zählernummern sind
Beispiele. Standort ist Leipzig, die Daten reichen über drei Jahre und werden
beim Laden bis heute fortgeschrieben — Zählerstände, Monatswerte und
Temperaturen mit den Werten desselben Zeitraums im Vorjahr, Termine relativ zu
heute.

| Beispielhaushalt | Verbrauchsarten | Was drinsteckt | Gut zu sehen |
|---|---|---|---|
| **Mietwohnung** („Zur Miete“) | Strom, Heizwärme, Wasser | 62 m², eine Person, Zentralheizung mit Gas im Keller. Strom mit eigenem Liefervertrag (Abrechnungsjahr ab Oktober), Anbieterwechsel mit Schlussrechnung und Verlängerung, die seit Ende September 2026 weiterläuft; Heizwärme als Monatswerte aus der Verbrauchsinfo des Messdienstes (mit Vormonat, Vorjahresmonat und Durchschnittsnutzer); Kalt- und Warmwasserzähler; Mietverhältnis mit Vorauszahlung für Heizung und Betriebskosten und zwei Nebenkostenabrechnungen samt CO₂-Kostenanteil des Vermieters | die Übersicht für Einsteiger mit „Reicht die Vorauszahlung?“, Heizwärme ohne eigenen Vertrag, [Als Mieter](../anleitungen/mieter.md) |
| **Eigentumswohnung mit Fernwärme** | Strom, Fernwärme | 85 m², zwei Personen; Fernwärme heizt und bereitet das Warmwasser. Wärmemengenzähler mit Monatsständen aus dem Kundenportal; eigener Fernwärmevertrag mit Arbeits-, Grund-, Leistungs- (6,5 kW) und Messpreis und mehreren Preisänderungen; die Jahresrechnungen 2024 und 2025 sind erfasst (2025 noch nicht gebucht); Strom mit zwei Anbieterwechseln samt Schlussrechnungen, jetzt unbefristet mit Mindestlaufzeit und Preisgarantie | Fernwärme als Liefervertrag mit Rechnung, [Jahresabrechnung prüfen](../anleitungen/jahresabrechnung.md), Eichfrist als Termin |
| **Eigenheim klassisch** („Eigenheim mit Gasheizung“) | Gas, Strom, Wasser | Einfamilienhaus, 140 m², vier Personen, Gas-Brennwertkessel. Gasvertrag nach Preisvergleich gewechselt, mit Preisgarantie bis Juni 2026, seitdem weiterlaufend; Schlussrechnung und Jahresabrechnung als Versorgerrechnungen erfasst und als Sonderzahlungen gebucht (ebenso Strom und Wasser); Zäsur „Hydraulischer Abgleich“ im September 2024; Wasser mit Hauptzähler und Gartenzähler als Subzähler, Trink-, Schmutz- und Niederschlagswasser, die Wasserrechnung mit Zählermiete als Posten; seit v3.6.0 eine Einliegerwohnung mit Nachtspeicherheizung: Doppeltarifzähler (HT/NT) als Zählergruppe mit einem Gruppenvertrag und Jahresrechnungen, die erste kürzer (ab dem Einzug); ein stillgelegter Zähler (Gartenhaus) mit seiner Historie; ein Home-Assistant-Alias am Hauptzähler Strom; Termine für Wartung, Schornsteinfeger und Eichung | Wetterbereinigung und Zäsur, Wechsel prüfen, Subzähler, Zählergruppe mit Gruppenvertrag |
| **Eigenheim modern** („Eigenheim mit Wärmepumpe und PV“) | Strom, PV-Einspeisung, PV-Erzeugung, Heizwärme | Einfamilienhaus, 150 m², vier Personen. Haushaltszähler; Wärmepumpe mit eigenem Zähler und Wärmepumpentarif mit reduziertem Netzentgelt nach § 14a EnWG (Modul 1), zum 30.09.2026 gekündigt, Folgevertrag mit Mindestlaufzeit und Preisgarantie; Wallbox als Subzähler des Haushaltszählers, mit Ladevorgängen aus evcc; ein dynamischer Tarif als Angebot zum Vergleich; PV mit 9,8 kWp auf Ost- und Westdach mit Einspeisevergütung; Speicher mit 10 kWh; Wärmemengenzähler der Wärmepumpe | Jahresarbeitszahl, Energiefluss und Autarkie, [Ladevorgänge aus evcc](../anleitungen/evcc.md), [Ladestrom-Nachweis](../anleitungen/ladestrom-nachweis.md), Dynamik-Check |
| **Schaufenster** | Gas, Strom, Wasser, Fernwärme, Heizöl, Holzpellets, PV-Einspeisung, PV-Erzeugung | der bisherige Demo-Haushalt: ein Einfamilienhaus mit acht Verbrauchsarten — alle außer Heizwärme. Zählertausch, Zäsur, Angebote zum Vergleich, Tankbuch; seit v3.9.0 ein Messkonzept: eine Wärmepumpe mit eigenem HT/NT-Zähler und Gruppenvertrag hinter dem Hauptzähler Strom, dessen Vertrag nur den Rest abrechnet; Einzelheiten in [demo-data/README.md](../../demo-data/README.md) | alles auf einmal, für die Stufe „Experte“ |

### Neu in v3.5.0: wer, wann, was noch fehlt

Alle Beispielhaushalte und das Schaufenster zeigen seit v3.5.0 auch:

- **Verlauf „Erledigt“** mit erfundenen Personen: von Hand erledigte Termine
  (teils mit Notiz), automatisch Erledigtes mit Grund (Folgevertrag angelegt,
  Versorgerrechnung erfasst, Ablesung nach einer Lücke,
  Nebenkostenabrechnung), eine ausgeblendete Empfehlung und ein
  zurückgenommener Eintrag. Einträge zu Terminen wandern beim Laden mit den
  Terminen; alle anderen bleiben am Datum ihrer Daten.
- **Zuständig an Terminen:** ein bis drei Termine tragen einen Namen.
- **Versorgerrechnungen:** erfasst, unter „Rechnung prüfen“ mit der eigenen
  Rechnung verglichen und meist als Sonderzahlung gebucht — dazu eine
  kürzlich beendete Abrechnungsperiode ohne Rechnung, für die die App eine
  Abrechnung erwartet.
- **Verträge:** lückenlose Folgeverträge und ein weiterlaufender oder
  unbefristeter Vertrag mit Mindestlaufzeit und Preisgarantie im Zeitstrahl.

| Beispielhaushalt | Personen im Verlauf | Zuständig an Terminen | Abrechnung erwartet |
|---|---|---|---|
| Mietwohnung | Lena | Lena | Strom: Jahresabrechnung der Verlängerung (Periode bis 30.09.2026) |
| Eigentumswohnung mit Fernwärme | Katrin, Mehmet | Katrin, Mehmet | Fernwärme, immer seit 30 Tagen |
| Eigenheim klassisch | Thomas, Sabine, Jonas, Lukas (gelöscht) | Thomas, Sabine, Jonas | Gas, immer seit 56 Tagen — überfällig |
| Eigenheim modern | Julia, Ben | Julia, Ben | Strom: Schlussrechnung des Wärmepumpentarifs (gekündigt zum 30.09.2026) |
| Schaufenster | Anna, Paul | Anna, Paul | Strom, immer seit 21 Tagen |

Seit v3.6.0 sind diese Personen in jedem Haushalt **angelegt** — mit
fortlaufender Nummer und Rolle, je Haushalt mindestens eine, die verwaltet;
jeder Zuständige ist eine von ihnen. Im Eigenheim klassisch ist Lukas
gelöscht: Die Kündigung des alten Gasvertrags hat er erledigt, im Verlauf
steht sie unter „Lukas (gelöscht)“ ([Benutzer im Haushalt](../anleitungen/benutzer.md#personen-löschen)).

Wo „immer seit … Tagen“ steht, legt die App beim Laden den
Abrechnungsstichtag dieser Verbrauchsart relativ zu heute — wie die Termine,
damit der Hinweis zu jedem Zeitpunkt zu sehen ist. Die beiden anderen Hinweise
gehören zu festen Perioden und erscheinen, solange deren Ende höchstens 120
Tage zurückliegt (bis Ende Januar 2027). Rechnungen schreibt die App beim Laden
nicht fort — ausgenommen die Verbrauchsarten mit „immer seit … Tagen“: Dort
wandern die Jahresrechnungen mit dem Stichtag (die jüngste endet am Tag vor dem
Stichtag des Vorjahres, Schlussrechnungen bleiben), und die App rechnet ihre
Beträge neu aus. So zeigt das Abrechnungsjahr keine Zwischenperiode, und
„Rechnung prüfen“ passt weiter.

**Tagesfilm:** Das Eigenheim modern hat Viertelstunden für ganz 2025 und
bekommt beim Laden die letzten zwei bis drei Monate bis gestern dazu —
Netzbezug, Erzeugung, Einspeisung, Speicher und Börsenpreis, in jeder
Viertelstunde stimmig. Das Schaufenster hat bewusst keine Viertelstunden: Es
soll klein bleiben, und der Tagesfilm braucht einen Haushalt mit Speicher und
Verbrauchern — dafür steht das Eigenheim modern.

### Fernwärme oder Heizwärme?

Die Beispielhaushalte zeigen den Unterschied, den auch die Antworten im Schritt
„Womit?“ nennen:

- **Fernwärme** hat einen eigenen Liefervertrag mit Rechnung vom Versorger —
  wie in der Eigentumswohnung ([Fernwärme](../verstehen/04-fernwaerme.md)).
- **Heizwärme** wird nur gemessen. Bezahlt wird sie über die Miete (die
  Mietwohnung), oder sie ist die Wärme einer Wärmepumpe (Eigenheim modern)
  ([Heizwärme](../verstehen/15-waerme.md)).

### Ansehen und verlassen

**Eine Wahl, fünf Wege dorthin:** „Beispielhaushalt ansehen“ im
Assistenten (Station „Ansehen oder einrichten“), auf der leeren Übersicht, unter
Einstellungen → Daten und Sicherung → „Sicherung und Wiederherstellung“, in der Hilfe unter
„Anwendungsfälle“ und über Einstellungen → Für dich → „Neu einrichten“ (mit
Daten klein unter „Du hast schon Daten“). Jeder Weg öffnet dieselbe Wahl in
zwei Schritten — **„Beispielhaushalt“** (fünf Karten, jede nennt die Arten, die
der Haushalt mitbringt) und **„Stufe“** (der Vorschlag des Haushalts ist
vorgewählt). Der letzte Knopf heißt ebenfalls „Beispielhaushalt ansehen“.

**Deine Daten bleiben unberührt:** Vorher sichert die App den jetzigen Stand
als Sicherung („vor Beispielhaushalt“) und merkt sie sich. Sind schon Daten da,
fragt sie erst nach; bricht man dort ab, ist nichts gespeichert. Der
Beispielhaushalt tritt dann an die Stelle deiner Zähler, Stände, Verträge,
Termine und Einstellungen des Haushalts. Er bringt seine Verbrauchsarten mit,
und die App zeigt danach genau diese; die Wahl sagt das vorher. **Deine
Nutzungsstufe bleibt**, ebenso **Sprache, Land, Währung, Zeitzone und die
Einheit des Brennwerts**. Standort, Heizgrenze und CO₂-Faktoren bringt der
Beispielhaushalt mit — er liegt in Leipzig.

**Woran du ihn erkennst:** Solange er geladen ist, steht unten auf jeder Seite
eine Leiste **„Beispielhaushalt „…“ · nicht deine Daten“** mit
**„Verlassen“** (einklappbar; der Hauszustand oben zeigt weiter **„Beispiel“** mit
dem Namen und holt die Leiste zurück). In der öffentlichen Demo gibt es die Leiste nicht.
Ein **Mitglied** sieht statt „Verlassen“ den Satz, wer ihn verlassen kann; auf dem
Telefon steht dieser Satz in der Karte des Hauszustands, und die Leiste bleibt kurz.

**„Beispielhaushalt verlassen“** (Leiste, Liste „Erste Schritte“, Daten und
Sicherung oder „Neu einrichten“) bietet zwei Wege:

- **„Zum Stand davor“** — alles wie vor dem Beispielhaushalt, deine Daten oder
  ein leeres Haus; war das Haus vorher neu, beginnt der Assistent wieder von selbst.
- **„Leer anfangen“** — ein leeres Haus ohne Zähler und Werte, der Assistent
  beginnt von vorn. *(v3.14.0)* Lag unter dem Beispiel dein eigenes Haus mit
  Daten, nennt „Das geht“ es mit der Sicherung, in der es weiter liegt
  („vor Beispielhaushalt“ und Zeitpunkt, unter Daten und Sicherung).

Der Satz unter der Wahl sagt, wohin es danach geht, auch mit **„Jetzt mein Haus
einrichten“**: nach „Leer anfangen“ und zu einem Stand davor, der neu war, in den
Assistenten; zu einem eingerichteten Haus mit offenen Grundlagen öffnet „Jetzt
mein Haus einrichten“ den Assistenten zum Ergänzen (sonst die Übersicht); zu
einem fertig eingerichteten Haus in die Übersicht.

Vor beidem legt die App wieder eine Sicherung an. Die Meldung danach nennt die
Sicherung, die zählt, mit Anlass und Zeitpunkt wie die Liste unter Daten und
Sicherung, und führt mit einem Knopf dorthin: nach „Leer anfangen“ mit eigenem
Haus die Sicherung deines Hauses, sonst die Sicherung davor. Den Stand von vor dem
Beispielhaushalt räumt sie nicht auf, solange der Beispielhaushalt geladen ist.
Mit [Benutzern](../anleitungen/benutzer.md) lädt und verlässt nur, wer die
Installation verwaltet. Schritt für Schritt:
[Neu anfangen und den Beispielhaushalt verlassen](tutorial-neu-anfangen.md).

Über die API: `GET /api/demo/status` nennt unter `personas` die vorhandenen
Beispielhaushalte, `POST /api/demo/import` lädt mit `{"persona": "mieterin",
"force": true}` einen davon (`mieterin`, `etw-fernwaerme`,
`eigenheim-klassisch`, `eigenheim-modern`, `wohnung-balkonkraftwerk` *(v3.15.0)*, `showcase`). Ein unbekannter Name
endet mit „Einen Beispielhaushalt „…“ gibt es nicht.“
([API-Referenz](../referenz/api.md)).

---

<a id="case-levels"></a>
## 3. Nutzungsstufen

Drei Stufen: **Einsteiger**, **Erfahren** und **Experte**. Sie
bestimmen, wie viel Energie-Fachliches du siehst — nicht, was die App rechnet,
und nicht, wie technisch du bist. Seit v3.7.0 entscheiden drei Sätze:
Einsteiger wollen wissen, was sie verbrauchen, was es kostet und ob der
Abschlag reicht, und lassen die Post vom Versorger auslesen. Erfahrene
vergleichen und prüfen. Experten wollen alles Fachliche sehen und selbst
einstellen. Wer PV, Speicher, Wärmepumpe oder Wallbox hat, sieht deren Seiten
in jeder Stufe. Jede Funktion einzeln, mit drei Haushalten zum Wählen:
**[Was kann ich auf welcher Stufe?](../referenz/stufen.md)**

**Technik und Anbindungen (v3.15.0):** Home Assistant, KI-Assistenten,
Schlüssel, evcc, Sicherheit im Heimnetz, Zugang und System hängen nicht an der
Stufe, sondern am Schalter **„Technik und Anbindungen zeigen“** (Einstellungen →
Übersicht, Karte „Nutzungsstufe und Einrichtung“). Ohne eigene Wahl folgt er
der Stufe: aus bei Einsteiger, an ab Erfahren. Wer IT-kundig ist, aber nur
Verbrauch, Stände und Kosten sehen will, bleibt bei Einsteiger und schaltet ihn
ein ([§ 4 der Funktionstabelle](../referenz/stufen.md#4-technik-und-anbindungen-v3150)).

| Bereich | Einsteiger | Erfahren | Experte |
|---|---|---|---|
| Übersicht | drei Antworten: Reicht mein Abschlag? Mehr oder weniger als im Vorjahr? Was ist zu tun? — mit einem Schaubild | dazu Kacheln je Art und Zahlen; die Karten und „Schaubilder“ unter Auswertungen › Kennzahlen | wie Erfahren |
| Zählerstände | erfassen, Foto als Beleg | dazu CSV-Import | dazu Zeitreihen aus Portalen |
| Verbrauch je Art | Monatsverlauf, Saldo, Schaubilder — auch für PV, Wallbox und Wärmepumpe | dazu Vorjahr (seit v3.15.0 ein Vergleichsjahr nach Wahl), witterungsbereinigt, Tabelle; seit v3.7.0 Jahresarbeitszahl, Speicher und Amortisation, Ladestrom-Nachweis | dazu Warmwasser-Wärme und CO₂-Preis im Brennstoff |
| Verträge | Arbeitspreis, Grundpreis, Abschlag; seit v3.7.0 die Kündigungsfrist und bei Fernwärme Leistungs- und Messpreis | dazu Preiswechsel, Boni, Kündigungsweise, Mindestlaufzeit, Sonderzahlungen | dazu Gruppen und HT/NT, § 14a, Monatspreise, Kennwerte der Fernwärme |
| Wechsel prüfen, Rechnung prüfen | ausgeblendet — die Empfehlungen verweisen darauf | ja | dazu Dynamik-Check und Börsenpreise |
| Mietverhältnis (zur Miete) | „Reicht die Vorauszahlung?“ auf der Übersicht | die ganze Seite, seit v3.7.0 mit „CO₂-Kosten teilen“ | wie Erfahren |
| Auswertungen | Prognose-Werkstatt mit drei Reglern, Flexibilität mit Ergebnis, Jahresbericht | dazu Analyse, Wetterdaten, mehr Stellschrauben (seit v3.7.0 auch E-Auto und Jahresarbeitszahl) | dazu Zäsur, Modelle, Budget |
| Zähler-Aufbau | ausgeblendet | Subzähler, Rollen, seit v3.7.0 PV-Anlage und Stromzähler der Wärmepumpe | dazu Gruppen, Zäsuren, Zeitreihen |
| Einstellungen und Verbindungen | Übersicht, Region und Sprache, Anzeige und Erinnerungen, Daten und Sicherung; Haushalt mit Zählern, Personen, Gebäude und Verbrauchsarten; Post und Fotos auslesen, Kalender | dazu Wetterdaten | dazu Rechnen; Zugang, System, Home Assistant, KI, Schlüssel, evcc und Heimnetz nach dem Schalter „Technik und Anbindungen zeigen“ |

### Ausblenden ist nicht abschalten

- Die App **rechnet in jeder Stufe alles**. Schnittstelle, CSV-Export,
  Sicherung, Home Assistant und Kalender-Abo liefern dasselbe, gleich welche
  Stufe eingestellt ist.
- **Ausgeblendete Felder bleiben im Formular.** Ein Vertrag, den du als
  Einsteiger speicherst, behält seine Preiswechsel und Boni.
- **Ausgeblendete Seiten bleiben erreichbar.** Ein Link darauf — aus den
  Empfehlungen, aus „Zu tun“ oder einem Lesezeichen — öffnet die Seite mit dem
  Hinweis „Diese Seite gehört zur Stufe „…“. Sie ist trotzdem offen.“ und dem
  Knopf „Auf „…“ umstellen“.
- **Nach einem Update** steht jede bestehende Installation auf „Experte“ —
  es verschwindet nichts.

### Umschalten

- **Kopfleiste**, neben Tag/Nacht: die Auswahl „Nutzungsstufe“. Die Stufe gilt
  sofort; Navigation und Ansicht bauen sich neu auf.
- **Einstellungen → Für dich → „Nutzungsstufe und Einrichtung“**: dieselbe
  Auswahl, dazu eine Zeile je Stufe, was sie zeigt.

**Für wen sie gilt:** Ohne Anmeldung gilt die Stufe für die ganze
Installation, auf allen Geräten. Mit [Benutzern im
Haushalt](../anleitungen/benutzer.md) hat jede Person ihre eigene, auf allen
ihren Geräten; wer keine gewählt hat, sieht die Stufe der Installation. In der
öffentlichen Demo merkt sie sich der Browser. Gespeichert ist sie als
Einstellung `ui_level` bzw. als Einstellung der Person
([Einstellungen](../referenz/einstellungen.md)).

### Die Übersicht für Einsteiger

Sobald Verbrauchsdaten da sind, zeigt die Übersicht in der Stufe
„Einsteiger“ drei Antworten statt aller Kennzahlen:

- **„Reicht mein Abschlag?“** — je Vertrag mit Abschlag „rund … zurück“,
  „rund … Nachzahlung“ oder „etwa ausgeglichen“, mit dem Tag der Abrechnung.
  Ohne Vertrag: „Noch kein Vertrag mit Abschlag erfasst.“ und der Link
  „Vertrag eintragen“.
- **„Mehr oder weniger als im Vorjahr?“** — je Verbrauchsart die letzten
  zwölf Monate gegen dieselben Monate im Vorjahr, sobald mindestens sechs
  Monate vergleichbar sind; unter 2 % Abstand „etwa wie im Vorjahr“.
- **„Was ist zu tun?“** — bis zu vier Punkte aus „Zu tun“, etwa fällige
  Ablesungen, Termine und Kündigungsfristen.
- Zur Miete dazu **„Reicht die Vorauszahlung?“** mit der passenden
  Vorauszahlung je Monat, wenn es knapp wird.

Darunter erklärt das Schaubild „Wohin geht mein Geld?“ den Vertrag mit dem
höchsten Abschlag. Zählerstände gehen über „Erfassen“ oben bzw. in der
Tab-Leiste. Die Zahlen sind dieselben wie in den anderen Stufen.

### Vorschläge zum Hochstufen

Braucht dein Haushalt mehr, als die Stufe zeigt, schlägt die Übersicht die
nächste Stufe vor: „Dein Haushalt hat mehr, als diese Stufe zeigt. „…“
blendet es ein.“

| Stufe | Anlass im Haushalt | Vorschlag |
|---|---|---|
| Einsteiger | seit v3.7.0 eine PV-Anlage oder ein Zähler mit der Rolle Speicher, Wärmepumpe oder Wallbox; Subzähler, mehrere Zähler einer Verbrauchsart | Erfahren |
| Erfahren | seit v3.7.0 Viertelstundenwerte (bis v3.6 Wärmepumpe, Speicher oder Wallbox) | Experte |
| jede Stufe, Technik aus | *(v3.15.0)* Werte von Home Assistant (ein Zähler mit Alias); bis v3.14 ein Anlass für „Erfahren“ | „Technik und Anbindungen zeigen“ |

„Auf „…“ umstellen“ stuft mit einem Klick hoch. Seit v3.7.0 erscheint jeder
Anlass **höchstens einmal** je Gerät und Stufe: Wer ihn gesehen hat, bekommt
ihn nicht wieder, auch ohne **„Nicht mehr fragen“**. Kommt ein neuer Anlass
dazu, erscheint nur er. Der Vorschlag blockiert nichts.

---

## 4. Schaubilder

Vier Bilder, die je eine Frage beantworten — mit deinen Zahlen:

| Schaubild | Was es zeigt | Erscheint, wenn … |
|---|---|---|
| **„Wohin geht mein Geld?“** | Abschläge gegen Kosten bis zur Abrechnung, die Kosten geteilt in Verbrauch, Grundpreis und „noch geschätzt“; das Ergebnis als Guthaben oder Nachzahlung | ein laufender Vertrag mit Abschlag da ist (nicht bei der Einspeisung) |
| **„Energiefluss im Haus“** | Sonne, Netz, Speicher, Haus und die Verbraucher Wärmepumpe, Wallbox und Übriges eines Jahres oder Monats: erzeugt, eingespeist, bezogen, geladen und entladen, Autarkie; Knöpfe heben die Flüsse eines Knotens hervor (seit v3.4.0) | eine PV-Erzeugung erfasst ist; Speicher und Verbraucher zeigt es mit den Zählern dieser Rollen |
| **„Kälter oder mehr verbraucht?“** | Verbrauch und Heizgradtage gegen dieselben Monate im Vorjahr, dazu das witterungsbereinigte Ergebnis: „Du hast wirklich weniger verbraucht“, „Du hast wirklich mehr verbraucht — nicht nur das Wetter“ oder „etwa gleich — der Unterschied kommt vom Wetter“ (Grenze ±2 %) | eine Heizenergie (Gas, Fernwärme, Heizöl, Holzpellets, Heizwärme) witterungsbereinigte Monate hat — gezählt werden nur ganze Monate mit bereinigtem Wert aus den letzten zwölf, mindestens sechs mit Vorjahr |
| **„Vertrag auf einen Blick“** | Beginn, heute, „Kündigen bis“ bzw. „jederzeit kündbar“, Ende bzw. frühestes Ende, Mindestlaufzeit, Preisgarantie, Preiserhöhung und Folgevertrag auf einem Zeitstrahl um heute | ein laufender Vertrag da ist |

**Wo sie stehen:**

- **Verbrauchsansicht einer Art**, in jeder Stufe: die Karte „Schaubilder“
  mit allen, die zu dieser Art passen.
- **Auswertungen › Kennzahlen, ab Stufe Erfahren** (seit v3.12.0, davor auf der Übersicht): der Abschnitt „Schaubilder“ — Geld und
  Zeitstrahl für den Vertrag mit dem höchsten Abschlag, der Energiefluss des
  Vorjahres und „Kälter oder mehr verbraucht?“ für die Heizung.
- **Übersicht, Stufe Einsteiger:** ein Schaubild, „Wohin geht mein Geld?“.

**Bewegung:** Balken wachsen und Flüsse laufen, sobald ein Bild ins Blickfeld
kommt. Ist am Gerät „Bewegung reduzieren“ eingeschaltet, steht gleich das
fertige Bild da; beim Drucken ebenso. Die Aussage jedes Bildes steht als Text
darunter — die Grafik selbst ist für Screenreader ausgeblendet, der Text
nicht. Farben folgen Tag/Nacht und der Farbe der Verbrauchsart. Die Bilder
sind SVG mit CSS-Animation, ohne Bibliothek.

---

## 5. Die öffentliche Demo

Ohne Installation: [bingerminger.github.io/energietracker](https://bingerminger.github.io/energietracker/demo/).
Beim ersten Besuch öffnet sich der Startbildschirm mit der Sprache und zwei
Wegen: **„Beispielhaushalt wählen“** (danach mit zwei Schritten —
„Beispielhaushalt“ und „Stufe“) oder **„Passend zu meinem Zuhause“** (erst
„Mein Zuhause“, dann der Beispielhaushalt, der dazu passt, und die Stufe). Am
Ende steht, wie man die App selbst installiert. Danach zeigt die Demo den
gewählten Beispielhaushalt; „Später“ zeigt das Schaufenster. *(v3.14.0)* In der
Demo legt „Mein Zuhause“ nichts an: Die Antworten wählen nur den
Beispielhaushalt, deshalb fehlen dort die Frage „Womit wird die Wärme erzeugt?“,
die Tankfelder bei Heizöl und Holzpellets („Tank-Kapazität“, „Anfangsbestand“) und der Satz
„Am Schluss legen wir an“. Bei „Anderen Beispielhaushalt“ ist der
geladene markiert („geladen“), vorgewählt ist keiner.

- **Sprache:** gilt je Gerät, wie die Sprachwahl in der Hinweisleiste. Das
  **Land** ist in der Demo das des Beispielhaushalts (Deutschland) und lässt
  sich nicht ändern — die Demo hat keinen Server, der es speichern könnte.
- **Der Browser merkt sich** Sprache, Beispielhaushalt und Stufe. Gespeichert
  wird in der Demo sonst nichts.
- **Wechseln:** Einstellungen → Für dich → „Neu einrichten“.
- **Direkt verlinken:** `?persona=` mit dem Namen des Beispielhaushalts,
  etwa
  [`…/energietracker/?persona=eigenheim-modern`](https://bingerminger.github.io/energietracker/demo/?persona=eigenheim-modern).

---

[← Kompendium-Index](../README.md)
