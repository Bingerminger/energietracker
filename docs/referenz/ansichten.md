# UI-Referenz — Alle Ansichten

**Deutsch** · [English](../en/referenz/ansichten.md)

[← Kompendium-Index](../README.md)

> **Echte Screenshots.** Die folgenden Bilder sind **tatsächliche
> Bildschirmaufnahmen** der laufenden App mit dem mitgelieferten
> [Demo-Datensatz](../../demo-data/) (Light-Theme; Grundstock v1.9.2, Anmeldung,
> Sicherheitskarte und Rückfrage bei der Erfassung v2.6.0, Navigation v2.11.0,
> Erfassung, Einstellungen und Import-Vorschau v2.12.0, Hilfe und Erklärungen
> v2.13.0, Analyse v2.15.0, Übersicht, Gas, PV und Temperaturen v2.16.0; neu
> aufgenommen mit v3.9.0: Übersicht, Gas, Einstellungen, Willkommen und die
> neuen Ansichten). Wer sie
> selbst neu erzeugen will: den Beispielhaushalt laden und die Views nacheinander
> aufnehmen — die App braucht dafür keinen Build-Schritt
> ([Screenshots](../entwicklung/screenshots.md)). Ältere Bilder stammen
> aus der Zeit vor den Nutzungsstufen (v3.2.0): Sie zeigen, was heute die
> Stufe „Experte“ zeigt, und noch ohne den Umschalter der Stufe. Die Aufnahmen
> von v3.9.0 zeigen die Stufe „Experte“ mit dem Umschalter.

Die App ist eine Single-Page-Anwendung. **Seit v3.12.0 hat das Menü zwei
Gruppen:** Alltag für das, was du regelmäßig tust, und Einrichtung für das,
was du einmal einstellst. Das Menü ist in jeder Nutzungsstufe gleich.

| Bereich | Seiten |
|---|---|
| **Alltag** | |
| Übersicht | Antworten, Kachel je Art, Zahlen, Energie gesamt; Karten unter Auswertungen → Kennzahlen, Empfehlungen unter Zu tun |
| Zu tun *(v3.12.0)* | Offen (Fristen, Empfehlungen, Rechte-Hinweise, Post, Vorschläge der KI) · Termine · Verlauf (mit den Zugriffen der KI) |
| Zählerstände | alle Zähler in einem Durchgang |
| Posteingang *(v3.7.0)* | Versorgerpost ablegen, auslesen und übernehmen; Kernaussage je Dokument („Was heißt das für dich?“), Prüfliste; Akte unter jedem Vertrag und Zähler — [Anleitung](../anleitungen/posteingang.md) |
| Dokumente *(v3.15.0)* | Alle Dokumente mit lesbarem Namen, Suche und Filtern; woran jedes hängt, umbenennen, zuordnen, lösen — [Anleitung](../anleitungen/posteingang.md#alle-dokumente-v3150) |
| Verbrauch | eine Seite je aktive Verbrauchsart, seit v3.12.0 in Sichten: Überblick · Saldo und Vertrag · Monate · Ablesungen |
| Kosten & Verträge | Verträge & Abschläge · Frühere Verträge (v3.12.0) · Wechsel prüfen · Rechnung prüfen · Mietverhältnis (v3.1.0, nur „zur Miete“) |
| Auswertungen | Kennzahlen (v3.12.0) · Analyse · Prognose · Flexibilität (v3.3.0) · Jahresbericht |
| **Einrichtung** *(v3.12.0)* | |
| Haushalt | Zähler · Personen · Gebäude · Verbrauchsarten |
| Verbindungen | Post und Fotos auslesen · Home Assistant · Wetterdaten · evcc · Kalender · KI-Assistenten · Benachrichtigungen · Schlüssel · Sicherheit im Heimnetz |
| Einstellungen | Übersicht mit Suche und „Für dich“ · Region und Sprache · Anzeige und Erinnerungen · Daten und Sicherung · Zugang und Sicherheit · Rechnen · System |

Die Seiten eines Bereichs stehen als **Tabs** über der Ansicht. Menüname und
Seitentitel sind gleich, und der Tab des Browsers nennt die Ansicht.
**Alte Adressen und Lesezeichen führen weiter,** auch mit `?field=`, etwa `#/settings/integrations` zu `#/connections` und `#/reminders` zu `#/todo/dates`.
Die Seitenleiste
zeigt nur die *aktiven* Verbrauchsarten (Haushalt →
Verbrauchsarten → Aktive Verbrauchsarten) und folgt einer Änderung sofort. Seit
v3.2.0 fehlen in Navigation und Tabs die Seiten, die erst eine höhere
Nutzungsstufe zeigt (unten).

**Mac und iPad quer:** Seitenleiste links, sobald das Fenster mindestens
**900 px** breit ist (seit v3.5.0; bis v3.4 ab 801 px — das iPad hochkant
bekam sie und ließ dem Inhalt zwei Drittel der Breite). In der Kopfleiste steht **＋ Erfassen**:
Zählerstände, Lieferung und Peilstand bei Heizöl und Pellets, Termin, seit
v3.7.0 Versorgerpost ablegen.
Daneben der Umschalter für die Darstellung (wie das System, hell, dunkel),
seit v3.2.0 davor die Auswahl der Nutzungsstufe.

**Darstellung (v3.4.0):** Jeder Klick schaltet weiter — wie das System → hell
→ dunkel → wieder wie das System. Das Symbol zeigt, was gerade gilt: eine Sonne für hell,
ein Mond für dunkel. Folgt die App dem System, trägt der Knopf zusätzlich ein kleines
**„A“** (Automatik); abends wechselt sie dann mit dem System. Nach jedem Klick
sagt eine kurze Meldung, was jetzt gilt („Automatisch: folgt dem System“,
„Hell“, „Dunkel“) — der Schritt auf „wie das System“ ändert oft nichts
Sichtbares. Bis v3.3 zeigte das Symbol den Modus (einen Bildschirm für „wie das System“).

**Nutzungsstufe (v3.2.0):** Vor dem Tag/Nacht-Knopf steht die Auswahl
**„Nutzungsstufe“** mit **Einsteiger**, **Erfahren** und
**Experte** — am Mac ein Menü, am iPhone das Rad des Systems; dort zeigt die
Kopfleiste nur die Grafik der Stufe (Keimling, Zweig, Baum). Die Stufe gilt sofort: Seitenleiste, Tabs und die
offene Ansicht bauen sich neu auf. Sie bestimmt, was die Oberfläche zeigt,
nicht was die App rechnet — API, CSV-Export, Sicherung und Home Assistant
liefern in jeder Stufe dasselbe. Ausgeblendete Formularfelder bleiben im
Formular: Ein Vertrag, den ein Einsteiger speichert, behält seine
Kündigungsfrist. Ohne Anmeldung gilt die Stufe für die Installation
(`ui_level`), mit Anmeldung für die angemeldete Person
([Benutzer im Haushalt](../anleitungen/benutzer.md)); in der öffentlichen Demo
merkt sie sich der Browser. Eine bestehende Installation steht nach dem
Update auf „Experte“.

**Technik und Anbindungen (v3.15.0):** Die Stufe sagt, wie viel
Energie-Fachliches du siehst, nicht wie technisch du bist. Home Assistant,
KI-Assistenten, Schlüssel, evcc, Sicherheit im Heimnetz, Zugang und System
blendet ein eigener Schalter ein: **„Technik und Anbindungen zeigen“** in
Einstellungen → Übersicht, Karte „Nutzungsstufe und Einrichtung“, und im
Einrichtungsassistenten im Schritt „Stufe“. Er gilt wie die Stufe für die
Person bzw. die Installation (`ui_tech`). Ohne eigene Wahl folgt er der
Stufe: aus bei „Einsteiger“, an ab „Erfahren“. Bis v3.14 hingen Home
Assistant und KI an „Erfahren“, der Rest an „Experte“.

| ab Stufe | Seiten | Teile von Seiten |
|---|---|---|
| Einsteiger | Übersicht (eigene Ansicht, §1), Zu tun mit Terminen und Verlauf (v3.12.0), Zählerstände, Posteingang (v3.7.0), Dokumente (v3.15.0), Verbrauch je Art, Verträge & Abschläge, Frühere Verträge (v3.12.0), Prognose-Werkstatt (v3.6.0, seit v3.15.0 in drei Stufen und in jeder Stufe ganz), Flexibilität (v3.6.0: Ergebnis, Handlungssätze, typischer Tag), Jahresbericht, Hilfe; Haushalt mit allen vier Seiten (v3.12.0); Verbindungen → Post und Fotos auslesen, Kalender; Einstellungen → Übersicht, Region und Sprache, Anzeige und Erinnerungen, Daten und Sicherung | seit v3.7.0 im Vertragsdialog die Kündigungsfrist und bei Fernwärme Leistungspreis, Messpreis und Anschlussleistung |
| Erfahren | Auswertungen → Kennzahlen (v3.12.0), Wechsel prüfen, Rechnung prüfen, Mietverhältnis, Analyse; Verbindungen → Wetterdaten | die Übersicht mit allen Kennzahlen und, seit v3.7.0, dem Abschnitt „Schaubilder“; in der Flexibilität (v3.6.0) die Woche, die besten Zeitfenster, „Sonnenstrom selbst nutzen“ und „Dein Hebel“; unter Wechsel prüfen seit v3.15.0 die Karte „Lohnt sich ein dynamischer Tarif?“; in der Verbrauchsansicht die CO₂-Kachel, „Gemessen“/„Witterungsbereinigt“, die Monatstabelle, der Energiefluss der PV, „Rechnung prüfen“, seit v3.7.0 Ladestrom-Nachweis, Wärmepumpe sowie Speicher und Amortisation der PV; im Vertragsdialog Preisgarantie, Kündigungsweise, Mindestlaufzeit, „Verlängert sich ohne Kündigung“, Boni und Sonderzahlungen; im Zählerdialog seit v3.7.0 PV-Anlage und Stromzähler der Wärmepumpe; im Mietverhältnis seit v3.7.0 „CO₂-Kosten teilen“; in den Einstellungen Anzeige, Erinnerungen, Eigene Vergleichswerte, Wasser-Referenzwerte, Physikalische Konstanten, Energieträger (Lieferung) und seit v3.7.0 Photovoltaik |
| Experte | Einstellungen → Rechnen | in der Flexibilität die Nachrechnung je Zähler, Speicher, Modul 3 und die Viertelstundenreihen (bis v3.5.0 war die ganze Seite Experten vorbehalten); in der Verbrauchsansicht Warmwasser-Wärme und CO₂-Preis im Brennstoff; in der Analyse Zäsur und „Wirkung der Maßnahme“; in der Prognose im Detail Modell und CO₂-Preis-Szenario, in der Werkstatt die Ansicht „Experte“ vorgewählt (seit v3.15.0, in jeder Stufe umschaltbar); unter Wechsel prüfen „Börsenstrompreise“ (das Häkchen „Dynamischer Tarif“ und die Karte „Lohnt sich ein dynamischer Tarif?“ seit v3.15.0 schon ab „Erfahren“); in der Vertragsliste die Zählungen je Vertrag (v3.4.0); im Vertragsdialog die Kennwerte der Fernwärme, reduziertes Netzentgelt (§ 14a), zeitvariables Netzentgelt (§ 14a Modul 3, v3.3.0), Arbeitspreis je Zähler einer Gruppe, Gutschriften des Direktvermarkters und „Monatspreise importieren“; im Zählerdialog Gruppe, Analyse-Zäsuren und „Zeitreihe importieren“; in den Einstellungen CO₂-Emissionsfaktoren |
| Technik und Anbindungen | Einstellungen → Zugang und Sicherheit, System; Verbindungen → Home Assistant, KI-Assistenten, Schlüssel, evcc, Sicherheit im Heimnetz | an der Wallbox „Ladevorgänge aus evcc“ (§3); im Zählerdialog „Hinweis bei stehendem Stand“; unter Daten und Sicherung die Belege (Speichergrenze) |

Jede Funktion einzeln, nach Aufgaben geordnet und gegen den Code geprüft:
[Was kann ich auf welcher Stufe?](stufen.md)

Ein Bereich zeigt als Tabs nur die Seiten seiner Stufe, bei einer einzigen
Seite gar keine; „Auswertungen“ in der Seitenleiste führt Einsteiger seit v3.6.0 zur Prognose-Werkstatt, daneben steht der
Jahresbericht. Ein Link, ein Lesezeichen oder eine alte Adresse öffnet eine
ausgeblendete Seite trotzdem. Darüber steht dann der Hinweis „Diese Seite
gehört zur Stufe „Erfahren“. Sie ist trotzdem offen.“ mit **„Auf „Erfahren“
umstellen“** und ✕ — so etwa, wenn ein Einsteiger einer Empfehlung zu
„Wechsel prüfen“ folgt. Eine Seite der Technik öffnet bei ausgeschaltetem
Schalter ebenso, mit „Diese Seite gehört zu „Technik und Anbindungen“. Sie ist
trotzdem offen.“ und **„Technik und Anbindungen zeigen“** (v3.15.0). Einzelheiten:
[Einrichten und Nutzungsstufen](../einstieg/einrichtung.md#3-nutzungsstufen).

![Navigation am Mac](../ui/screenshots/navigation-mac.png)

**iPhone und iPad hochkant (unter 900 px):** Unten liegt eine Tab-Leiste in der Daumenzone: Übersicht,
Zu tun, **＋ Erfassen**, Verbrauch, Mehr (seit v3.12.0; Kosten steht unter „Mehr“).

- „Mehr" öffnet die Seitenleiste als Menü.
- **Tablet (v3.5.0):** Maßgeblich ist die Breite des Fensters, nicht das
  Gerät. Ein iPad hochkant (744–834 px) zeigt die Tab-Leiste, quer (ab
  1024 px) die Seitenleiste; in Split View entscheidet die Breite der App.
  Beim Drehen wechselt die Navigation ohne Neuladen: Ein offenes Menü
  schließt, ein Fokus in der Seitenleiste bleibt dort bzw. springt auf
  „Mehr“, wenn sie zur Schublade wird.
- Die Verbrauchsarten stehen auf ihrer Seite als Tabs.
- Dialoge erscheinen als Blatt von unten, Kopf- und Fußleiste stehen fest.
- Die Zurück-Geste schließt einen Dialog, statt die Seite zu verlassen.
- Tippziele sind mindestens 44 px groß, Eingaben 16 px; Safari zoomt dann
  nicht mehr bei jedem Fokus.
- Als Home-Bildschirm-App reicht die Seite bis unter Uhr und Home-Balken.

<p><img src="../ui/screenshots/navigation-iphone.png" alt="Übersicht mit Tab-Leiste am iPhone" width="260"> <img src="../ui/screenshots/erfassen-iphone.png" alt="Erfassen-Blatt am iPhone" width="260"> <img src="../ui/screenshots/mehr-iphone.png" alt="„Mehr“ am iPhone, unten die Fußzeile Version, Hilfe, Stern, Herz" width="260"></p>

**Fußzeile der Seitenleiste (v3.12.0):** `Version · Hilfe · Stern · Herz`. Der **Stern** führt auf die
Projektseite bei GitHub, das **Herz** zum Unterstützen über Buy Me a Coffee; beide sind eigene Grafiken,
öffnen einen neuen Tab und nennen den Dienst beim Überfahren und für Vorleser. Seit v3.14.0 sagt der Stern
dabei, wofür er gut ist: „Auf GitHub unterstützen: Ein Stern hilft anderen, den Energietracker zu finden“.
Beide Links geben keine Herkunft weiter. Am iPhone steht die Fußzeile unten unter „Mehr“. **Logo und Name
oben links führen zur Übersicht.**

**Erklärungen zum Antippen (v2.13.0):** Neben Fachbegriffen steht ein **ⓘ** —
Heizgradtage, R², gleitendes Mittel, Saldo, Zäsur, Gewinnschwelle,
Kündigungsstichtag und weitere. Antippen oder Klicken öffnet die Erklärung:
am Mac als Blase unter dem Begriff, am iPhone als Blatt über der Tab-Leiste.
„Alle Begriffe“ führt in die Hilfe (§15); Escape oder ein Tipp daneben
schließt sie. Bis v2.12 standen diese Erklärungen in Tooltips, die es auf dem
iPhone nicht gibt. Gehört eine Erklärung zu einer einzelnen Zeile — warum ein
Stand „PRÜFEN“ trägt, was „VOLL“ bei einer Lieferung heißt —, öffnet das ⓘ
daneben genau diese. Seit v3.1.0 nennt die Erklärung eines Rechnungsbegriffs
auch seinen Wortlaut auf der Rechnung des eingestellten Landes, etwa „Auf
deiner Rechnung (Österreich): „Teilbetrag““ beim Abschlag
([Länderprofile §8](../verstehen/14-laenderprofile.md#8-so-heißt-das-auf-deiner-rechnung)).

<p><img src="../ui/screenshots/erklaerung-mac.png" alt="Erklärung zum Abrechnungsjahr am Mac" width="420"> <img src="../ui/screenshots/erklaerung-iphone.png" alt="Dieselbe Erklärung als Blatt am iPhone" width="260"></p>

Die **Hilfe** steht in der Fußzeile der Seitenleiste, am iPhone unter „Mehr“.

**Diagramme (v2.15.0)** folgen überall denselben Regeln:

- **Teilmonate** — der erste Monat nach dem Einbau, der laufende, ein Monat
  bis zur letzten Ablesung — stehen blass (Balken) bzw. als hohler Punkt am
  Ende einer gestrichelten Linie da. Der Tooltip nennt die erfassten Tage
  („Teilmonat: 14 von 31 Tagen“), Tabellen zeigen „14 / 31“. Trends und das
  Saisonprofil lassen sie aus.
- **Trends** vergleichen dieselben vollen Monate ein Jahr zuvor. Das Banner
  einer Heizart rechnet dabei witterungsbereinigt nach dem Heizmodell, wenn für
  alle beteiligten Monate ein Wert vorliegt; die Karten der Übersicht
  vergleichen gemessene Werte. Bis v2.14 standen die letzten drei gegen die
  drei davor — Heizsaison gegen Sommer.
- **Farben** sind die der Verbrauchsart, im hellen Theme abgedunkelt (mindestens
  3:1 auf der Karte); beim Umschalten färben sich offene Diagramme sofort um.
- **Daten als Tabelle:** Unter jedem Diagramm ohne eigene Tabelle stehen die
  Zahlen zum Aufklappen. Screenreader hören eine Kurzbeschreibung mit
  Zeitraum, Summe sowie stärkstem und schwächstem Monat.
- **Jahr und Zähler in der Adresse:** `#/utility/gas?year=2025` (bei mehreren
  Zählern mit `&meter=…`) öffnet genau diese Auswahl — zum Teilen, als
  Lesezeichen, nach dem Neuladen. Jede Verbrauchsart merkt sich ihr Jahr.

---

## 1. Übersicht (Dashboard)

**Seit v3.12.0:** drei Antworten für alle Stufen (Zu tun als Auszug, Geld zurück, mehr oder weniger), ab Erfahren
Kacheln je Art im festen Raster, darunter Zahlen, „Was wäre wenn“ und Energie gesamt. Die Karten Effizienz,
Einordnung, Tanks, Strom-Saldo und Schaubilder stehen unter **Auswertungen › Kennzahlen** (`#/figures`), Empfehlungen und
Zuständig-Filter unter **Zu tun**. Eine Verbrauchsart zeigt Sichten (`?view=balance`, `months`, `readings`), Kosten &
Verträge hat die Ansicht **Frühere Verträge** (`#/contracts/past`). Bilder und Einzelheiten unten folgen in einem späteren Schritt.
*(v3.14.0)* Misst die Heizwärme nur die Wärme der Wärmepumpe (Zähler mit Rolle Wärmemenge der Wärmepumpe, nicht in der
Summe der Art, weil dieselbe Energie im Strom der Wärmepumpe steckt), zeigt ihre Kachel **„Wärme gemessen“** mit den
zwölf Monaten dieses Zählers und dem Satz „kein eigener Verbrauch: Die Wärme kommt aus dem Strom der Wärmepumpe“, bei den
Kosten „stecken im Strom der Wärmepumpe“; bis dahin stand „0 kWh, kein Vertrag hinterlegt“.

Einstieg. 12-Monats-Kennzahlen je Art (seit v3.6.0 im **Abrechnungsjahr**:
je Art mit Rechnungsprüfung die laufende Abrechnungsperiode mit eigenem
Stichtag, benannt und mit den Abschlägen bisher, ohne Subzähler — Umschalter
über den Karten, [Verbrauchsansicht](#3-verbrauchsansicht--kumulative-arten-gasstromwasserfernwärme);
die aufklappbaren **Zählergruppen** einer Karte zeigen dann dieselbe Periode,
hat eine Gruppe eigene Rechnungen, ihre jüngste mit Namen), Effizienzklasse **pro
Heizquelle**, Tank-Bestände (Öl/Pellets), **Strom-Saldo & Autarkie** bei
PV, kombinierter Verbrauchsverlauf (so viele Monate wie in den Einstellungen
unter *Monate auf Dashboard*, seit v2.9.0) und fällige Termine. Seit v2.10.0
steht unter der Effizienz die **energieausweis-nahe Kennzahl** (bei mehreren
Heizquellen für alle zusammen, ⓘ mit Bezugsfläche und Monaten); ein
unvollständiges Jahr bekommt keine Klasse, sondern einen Hinweis. Seit v3.5.0
nennt das ⓘ auch die Basis (Heizwert oder Brennwert) und die Monate, die das
geltende Verfahren verlangt; bis 31.12.2026 steht darunter, was sich mit dem
neuen Verfahren ab 2027 ändert und welche Zahl es ergäbe
([Grundlagen §7](../verstehen/00-overview.md#7-effizienzklasse)). Hängt die
Wärmepumpe vorn in einer Kaskade mit Einspeisezählwerk an Z2, sagt die Karte
seit v3.10.0 „Wärmepumpe: nur Strom aus dem Netz …“: Die Effizienz zählt den
selbst genutzten Sonnenstrom nicht, Jahresarbeitszahl und Energiefluss schon. Die
PV-Karte zeigt zusätzlich die **Ersparnis durch Eigenverbrauch** und, solange
weniger als zwölf Monate Daten aller drei Zähler haben, über wie viele Monate
die Quoten rechnen. Seit v2.7.0 steht
die Effizienzklasse nur in Ländern mit Skala (Deutschland); sonst zeigt die
Karte kWh/m²·a und nennt den Grund ([Länderprofile](../verstehen/14-laenderprofile.md)).
Seit v2.11.0 heißt ein fälliger Termin „seit 65 Tagen überfällig" statt
„jetzt". Die Kopf-Aktion „Temperaturen" entfällt; „Erfassen" steht global in
der Kopfleiste bzw. der Tab-Leiste.

**Abrechnungsjahr in der Übersicht (v3.10.0, GitHub #36):** Im
Abrechnungsjahr heißen die Kacheln „Verbrauch (bisher im Abrechnungsjahr)“
und „Kosten (bisher im Abrechnungsjahr)“. Sie zählen vom Beginn der laufenden
Periode bis zur letzten Ablesung. Ist die gezeigte Periode bis zu ihrem Ende
gerechnet (im neuen Abrechnungsjahr gibt es noch keine Ablesung), steht dort
„(Abrechnungsjahr)“. Der Pfeil daneben vergleicht mit derselben Spanne der
Periode davor: gleich viele Tage ab ihrem Beginn, also vom Beginn des
Abrechnungsjahrs bis zur letzten Ablesung gegen dieselben Tage ein
Abrechnungsjahr früher. Mit dem ganzen Vorjahr verglichen stünde nach zwei
Monaten überall ein dickes Minus. Der Tooltip nennt beide Spannen mit Datum;
eine bis zum Ende gerechnete Periode steht der ganzen Periode davor gegenüber.
Manchmal wäre der Vergleich mit der Periode davor nicht fair: Es gibt keine
ganze Periode davor, eine Periode davor beginnt mehr als 31 Tage neben „ein
Jahr früher“ (etwa nach einem Lieferantenwechsel mitten im Jahr, ihre Tage
lägen in einer anderen Jahreszeit), oder sie ist kürzer als die Spanne. Dann
vergleicht der Pfeil dieselben Kalendertage ein Jahr früher: dieselbe Spanne,
um ein Jahr verschoben, gleich in welcher Periode und bei welchem Lieferanten
sie liegt. Der Tooltip sagt dann „gegenüber denselben Kalendertagen ein Jahr
früher“ und nennt beide Spannen. Ein 29. Februar wird dabei zum 28. Februar;
eine Spanne über den 29. Februar ist ein Jahr früher also einen Tag kürzer.
Kein Pfeil gibt es bei weniger als 14 Tagen seit Beginn und wenn die Daten
erst nach dem Beginn dieser Kalendertage anfangen (ohne Daten im Vorjahr kein
Vergleich). Die
Kosten vergleicht der Pfeil ohne Bonus, wie die Kachel sie zeigt; fehlt in
einer der beiden Spannen ein Arbeitspreis, bekommt der Betrag keinen Pfeil.
Die Spannen rechnet der Server (`prev_same_span` in
[`…/billing-periods`](api.md#abrechnungsperioden-v360)). Bis v3.9 stand dort
„letzte 12 Monate“, und einen Pfeil gab es im Abrechnungsjahr nicht.

![Übersicht im Abrechnungsjahr: je Art „Verbrauch bisher“ und „Kosten bisher“ mit Trendpfeil zum Jahr davor, darunter die Abschläge bisher](../ui/screenshots/uebersicht-abrechnungsjahr.png)

**Stark verändert: Ablesung prüfen (v3.10.0):** Ist es mehr als doppelt oder
weniger als halb so viel wie im Vergleichszeitraum, steht statt einer
Prozentzahl „Ablesung prüfen“, ein Link zur Verbrauchsart mit ihren
Ablesungen; in der Einsteiger-Übersicht ebenso. Das gilt im Kalender- wie im
Abrechnungsjahr. Ein Haushalt ändert sich von einem Jahr aufs andere selten so
stark, eine falsche Ziffer im Zählerstand ergibt dagegen schnell „▲ 1.382 %“.
Es ist dieselbe Grenze wie die zweite Stufe von „Ablesung prüfen“ unter „Zu
tun“. Ist der Verbrauch wirklich so anders (Wärmepumpe, E-Auto, Auszug),
hilft eine [Analyse-Zäsur](../verstehen/00-overview.md#wirkung-einer-maßnahme-zäsur).

**Umschalten ohne Sprung (v3.10.0, GitHub #36):** Der Umschalter
*Kalenderjahr · Abrechnungsjahr* und die Wahl der Stufe oben rechts zeichnen
die Seite an Ort und Stelle neu. Der bisherige Inhalt bleibt stehen, bis der
neue fertig ist, ohne „Lädt …“, und die Seite bleibt, wo sie war, auch weiter
unten bei Strom oder Wasser. Auch die Schaubilder bleiben bis dahin stehen,
und die Übersicht tauscht erst, wenn ihre nachgeladenen Teile (Schaubilder,
„Dein Hebel“) da sind. Der Fokus bleibt am Umschalter. Das gilt in der
Übersicht, der Verbrauchsansicht und der Analyse; die Analyse behält dabei die
gewählte Verbrauchsart und den Zähler. Bis v3.9 zeichnete der Umschalter die
Seite wie beim Öffnen einer neuen und sprang an den Anfang, die Analyse begann
wieder mit der ersten Art.

**„Zu tun" (v2.12.0)** steht oben: überfällige und fällige Termine, Zähler,
deren letzte Ablesung länger zurückliegt als unter Einstellungen → Anzeige und Erinnerungen →
*Warnung nach* eingestellt, Kündigungsfristen und Tanks — jeweils mit einem
Knopf dorthin. Bei bis zu zwei
fälligen Zählern springt der Eintrag direkt zur Karte des Zählers in der
Erfassung; mehr fasst eine Zeile zusammen („7 Zähler warten auf eine
Ablesung"). Jede Zeile ist als Ganzes antippbar, am iPhone mit „›" statt Knopf. Die Terminkarte
weiter unten und die Kachel „Aktive Zähler" je Verbrauchsart entfallen;
Kennzahl-Kacheln heben sich nicht mehr beim Überfahren, weil sie nicht
klickbar sind. Seit v3.1.0 kommen die Einträge aus der Agenda
(`GET /api/agenda`, alle Ereignisse mit `due_now`) — derselben Quelle wie das
Kalender-Abo (§9) und die Sensoren für Home Assistant. Die Regeln sind
dieselben wie bisher; bis v3.0 setzte der Browser die Liste selbst zusammen.

**Abhaken (v3.4.0):** Rechts neben einer Zeile, die sich von Hand erledigen
lässt (Termin, Kündigungsstichtag, Vertragsende, Preiserhöhung, Lieferung
planen, Einwand- und CO₂-Frist), steht ein Haken **✓** — ein eigener Knopf,
nicht Teil des Links. Er öffnet den Dialog **„Als erledigt markieren“** mit
„Erledigt am“ (heute, rückdatierbar), Notiz und Beleg, beim
Kündigungsstichtag dazu „Gekündigt: Der Vertrag verlängert sich nicht“.
Danach verschwindet die Zeile; der Hinweis unten bietet „Rückgängig“.
„Ablesung fällig“ hat keinen Haken — das erledigt eine Ablesung. Neu unter
„Zu tun“ sind Preiserhöhung, Einwand- und CO₂-Frist, sobald sie fällig sind;
ein Folgevertrag mit Lücke nennt sie in der zweiten Zeile. Die Einsteiger-
Übersicht hat den Haken ebenso.
[Hinweise erledigen](../anleitungen/hinweise-erledigen.md).

**Heizgrenze anpassen (v3.9.0, GitHub #38):** Passt das Heizmodell eines Zählers
mit einer anderen Heizgrenze deutlich besser, steht unter „Zu tun“ „Heizgrenze
anpassen: Mit X °C passt das Heizmodell deutlich besser“. Darunter vorher und
nachher, wie weit ein Monat typisch von der Erwartung abweicht und welche
Grundlast im Sommer das Modell annimmt, dazu der erwartete Saldo und der
Abschlagsvorschlag des laufenden Vertrags heute und mit der neuen Grenze.
**„Übernehmen (nur dieser Zähler)“** setzt die Grenze am Zähler (bei einem
Gruppenvertrag an der Gruppe), der Hinweis danach bietet „Rückgängig“.
**„Nicht jetzt“** blendet den Eintrag aus, bis ein neuer Monat gemessen ist oder
sich der Vorschlag ändert. Derselbe Hinweis mit demselben Knopf steht an der
Saldo-Karte, in der Prognose und in der Werkstatt, wenn deren Schätzung unsicher
ist, weil das Heizmodell schlecht passt. Beide Knöpfe gibt es in jeder Stufe; die
Analyse mit dem ganzen Raster bleibt ab Erfahren. In der Übersicht für
Einsteiger steht der Eintrag kurz: „Genauer schätzen: …“, darunter „Dein Haus
heizt erst unter etwa … °C draußen, und mit diesem Wert schätzt die App deinen
Verbrauch genauer.“, der Saldo zum Abrechnungstag und der passende Abschlag mit
der neuen Grenze, dieselben zwei Knöpfe und **„Mehr dazu“** für die Fachzeilen.

**Ablesung prüfen (v3.9.0):** Liegt ein Stand zwischen zwei richtigen zu niedrig
oder zu hoch, steht unter „Zu tun“ „Ablesung vom … prüfen“ (bei mehreren
Ständen hintereinander „Ablesungen vom … bis … prüfen“). Darunter je eine Zeile
für den Abstand davor und danach („Davor (… bis …): … gemessen, erwartet rund …“)
und die Vermutung, etwa „Der Stand liegt vermutlich um rund 250 m³ zu niedrig.“
Drei Knöpfe:
**„Stand ist richtig“**, **„Nur für die Abrechnung“** und **„Korrigieren“** (öffnet
den Bearbeiten-Dialog der Ablesung mit dem Stand, der passen würde). Passt der
Verbrauch davor und danach gar nicht zusammen, heißt der Eintrag „Verbrauch vor
und nach dem … passt nicht zusammen“, mit denselben Knöpfen und ohne
vorgeschlagenen Stand. Notizen an den Ständen stehen in einer eigenen Zeile
(„Notizen: … ‚…‘“). Nach „Nur für die Abrechnung“ kommen keine neuen Einträge, die es
erst durch diese Entscheidung gäbe. Derselbe Stand am selben Tag zweimal ergibt
„Ablesung vom … doppelt eingetragen“ mit **„Eine löschen“**, vor „prüfen“; „Stand ist
richtig“ und „Nur für die Abrechnung“ gelten für beide gleichen Stände. Lag der
Verbrauch ein Jahr und länger gleichbleibend auf einem anderen Niveau, schlägt der Eintrag eine
Analyse-Zäsur vor: **„Zäsur hier setzen“** (Dialog mit vorbelegtem Tag) oder
**„Nicht jetzt“**. Alles mit „Rückgängig“ und in jeder Stufe
([Hinweise erledigen §11](../anleitungen/hinweise-erledigen.md#11-ablesung-prüfen-v390),
[Grundlagen](../verstehen/00-overview.md#ablesung-prüfen-seit-v390)).

![„Zu tun“ mit „Heizgrenze anpassen“ und „Ablesung vom … prüfen“ (ein Stand der Beispieldaten absichtlich zu niedrig)](../ui/screenshots/ablesung-pruefen.png)

**Ohne Daten (v2.13.0, seit v3.14.0 neu gefasst)** steht statt leerer Kacheln
ein Willkommen: was der Energietracker tut, die Liste **„Erste Schritte“** mit
ihren Gruppen und dem Knopf **„Als Nächstes: …“** zum nächsten Punkt, für
Verwalter dazu **„Beispielhaushalt ansehen“** (die Wahl aus sechs
Beispielhaushalten; deine Daten bleiben unberührt, „Verlassen“ führt zurück).
Mit Daten steht die Liste als Karte „Erste Schritte“ oben auf der Übersicht,
bis die Grundlagen stehen, mit **„Ausblenden“** je Gerät
([Die Liste „Erste Schritte“](../einstieg/erste-schritte.md#3-die-liste-erste-schritte)).
Seit v3.9.0 steht rechts neben dem Willkommen eine kleine Zeichnung (Haus,
Zähler, Blatt), ab 1200 px Fensterbreite.

![Willkommen ohne Daten](../ui/screenshots/willkommen.png)

**Zeitraum je Karte (v2.15.0):** Jede Karte nennt ihr Fenster („Zeitraum:
Apr. 2025 – März 2026 · März 2026: 14 von 31 Tagen“) — die Verbrauchsarten
enden in verschiedenen Monaten. Der Pfeil vergleicht dieselben vollen Monate
ein Jahr zuvor; bis v2.14 die zwölf Monate davor, mit einem halben Monat gegen
einen ganzen.

**Kleine Vielfache (v2.16.0):** Jede Karte zeigt ihren eigenen Verlauf über
das Kartenfenster, dieselben Monate ein Jahr zuvor als gepunktete Linie. Der
gemeinsame Verlauf darunter heißt „Energie gesamt“ und stapelt nur, was sich
addieren lässt: den Verbrauch in kWh; Wasser und PV stehen in ihren Karten.
Bis v2.15 teilten sich Heizarten und Strom eine Linienachse, auf der Strom
plattgedrückt am Boden lag. Die Werte stehen darunter als Tabelle.

**PV auf der Übersicht (v2.13.0):** Die Einspeisung zeigt „Einspeisung“ und
„Vergütung“, die Erzeugung „Erzeugung“ ohne Kostenkachel. Bei beiden ist mehr
gut: Der Pfeil nach oben ist grün. Der gemeinsame Verlauf zeigt nur noch, was
bezogen wird — bis v2.12 standen dort auch die PV-Kilowattstunden, als wären
sie Verbrauch.

**Einordnung (v3.1.0, seit v3.6.0 als Ampel):** Die Karte **„Einordnung
{Jahr}“** (Vorjahr, Kalenderjahr) stellt den Jahresverbrauch einem Vergleich
gegenüber, je Zeile mit Ampel, Wort und einem Satz:

| Zeile | verglichen mit | Ampel |
|---|---|---|
| Haushaltsstrom | deinem Vergleichswert (Haushalt → Gebäude → Eigene Vergleichswerte) | **Gut** am oder unter dem Wert · **Darüber** bis 10 % darüber · **Deutlich darüber** mehr |
| je Heizart, kWh/m² | deinem Vergleichswert Heizung | wie beim Strom |
| Wasser, Liter je Person und Tag | dem Richtwert unter Wasser (Standard 122 L, BDEW) und den Personen im Haushalt | nach den Bändern des Wasser-Spar-Index (Standard: Gut bis 100, gelb erst ab 5 Punkten darüber, Deutlich darüber ab 150) |

Zum Beispiel „**Darüber** Haushaltsstrom: 3.650 kWh, 7 % über deinem
Vergleichswert (3.400 kWh).“ Eine Ampel gibt es nur für volle Jahre; vorher
steht der Wert ohne Farbe da, mit dem Hinweis, dass das Jahr noch nicht alle
Monate hat. Darunter, wo es zutrifft: dass mit PV, Wärmepumpe oder Wallbox der
allgemeine Stromspiegel nicht passt (Wärmepumpe und Wallbox sind schon
herausgerechnet), und die Quelle der Vergleichswerte.

Fehlt eine Angabe, lädt die Karte mit **genau einem Link** dazu ein, der direkt
zum Feld führt (die Einstellungsseite öffnet sich mit dem Feld im Fokus):
„Vergleichswerte eintragen“, „Wohnfläche eintragen“ (ohne Fläche keine kWh/m²)
oder „Personen eintragen“. **Standardwerte zählen nicht** (seit v3.6.0):
Wohnfläche (Standard 100 m²) und Personen im Haushalt (Standard 2) ordnen erst
ein, wenn jemand sie eingetragen hat — auch derselbe Wert wie der Standard.
Bis dahin gibt es für Heizung bzw. Wasser keine Ampel, sondern die Einladung.
Wer die Werte schon einmal gespeichert hat (oder einen Beispielhaushalt oder
eine Sicherung mit ihnen geladen hat), behält seine Ampel. Effizienzklasse,
CO₂-Stufe und Wasser-Spar-Index rechnen bis zum Eintrag weiter mit dem
Standard; die Effizienzkarte sagt es dann mit **„Angenommene Wohnfläche 100 m²
– bitte eintragen“** und dem Link „Wohnfläche eintragen“, die Effizienzseite
des Jahresberichts (PDF und Druckansicht) mit einem Satz. Gibt es weder eine Zeile noch eine fehlende Angabe —
etwa ohne Verbrauch im Vorjahr —, entfällt die Karte. Die Links auf die
Startseiten von Strom- und Heizspiegel (bis v3.5) sind entfallen: Sie führten
aus der App heraus, ohne zum Eintragen zurückzuführen.

![Übersicht](../ui/screenshots/dashboard.png)

![Auswertungen → Kennzahlen: die Karten der früheren Übersicht im festen Raster](../ui/screenshots/kennzahlen.png)

**Dein Hebel (v3.6.0):** Gibt es für das Vorjahr gemessene Viertelstunden
(Strom oder Erzeugung und Einspeisung) und einen Hebel ab 1 €, steht die
Kachel **„Dein Hebel {Jahr}“** zwischen den übrigen: groß dieselbe Zahl wie
die Ergebniskarte der Seite [Flexibilität](#flexibilität-bewerten-v330-unter-auswertungen)
— was du mit deinem Tarif im Jahr sparen kannst, inkl. USt (gibt es dort
keinen Hebel, was ein dynamischer Tarif brächte, und sie sagt das) —, klein
darunter „Mit dynamischem Tarif bis zu …“, dazu ein Handlungssatz der
laufenden Jahreszeit (mit deinem Tarif zuerst) und der Knopf
**„Flexibilität“**. Die Zahl rechnet der Server mit einer schlanken Abfrage
(`GET /api/flexibility?summary=1`); die Übersicht wartet nicht darauf, die
Kachel erscheint, sobald sie da ist. Ohne Daten keine Kachel. Die
Einsteiger-Übersicht zeigt sie ebenso.

**Übersicht für Einsteiger (v3.2.0):** In der Stufe „Einsteiger“ zeigt die
Übersicht, sobald Verbrauchsdaten da sind, statt aller Kennzahlen drei
Antworten. Zählerstände gehen über **„Erfassen“** oben bzw. in der Tab-Leiste;
ist eine Ablesung fällig, steht sie unter „Zu tun“. Ohne Daten steht in jeder
Stufe das Willkommen.

- **„Bekomme ich Geld zurück?“** — je Zähler mit laufendem Vertrag (ohne
  Subzähler und PV) „rund … zurück“ in Grün, „rund … Nachzahlung“ in Rot oder
  „etwa ausgeglichen“ (unter 1 €), dazu „Abrechnung am …“. Ohne Vertrag:
  „Noch kein Vertrag mit Abschlag erfasst.“ mit dem Link „Vertrag eintragen“.
  *(v3.9.0)* Ein Gruppenvertrag steht einmal mit dem Namen der Gruppe, etwa
  „Strom (Wärmepumpe (HT/NT))“, auch wenn seine Zähler Subzähler sind.
  *(v3.13.0)* Hat der Vertrag keinen Arbeitspreis, steht dort „Preis fehlt“ mit dem
  Link „Arbeitspreis im Vertrag eintragen“ statt eines Betrags „zurück“; ebenso in der
  Kachel der Verbrauchsart.
- **„Mehr oder weniger als im Vorjahr?“** — je Verbrauchsart die letzten
  zwölf Monate gegen dieselben Monate ein Jahr zuvor, ab sechs vergleichbaren
  Monaten: „… mehr als im Vorjahr“, „… weniger als im Vorjahr“ oder unter 2 %
  „etwa wie im Vorjahr“ — grün, wenn es gut ist (bei PV mehr), sonst rot.
  Ohne Vorjahr: „Noch kein Vorjahr zum Vergleichen.“ Gibt es ein Vorjahr, aber
  zu wenige gemessene Monate *(v3.9.0)*: „Zu wenige gemessene Monate zum
  Vergleichen. Verteilte und angefangene Monate zählen nicht.“
- **„Reicht die Vorauszahlung?“** — nur „zur Miete“ mit laufendem
  Mietverhältnis: „Ja, voraussichtlich rund … zurück.“ oder „Knapp —
  voraussichtlich rund … Nachzahlung.“, dann mit „Passende Vorauszahlung: …
  im Monat.“
- **„Hat sich das Balkonkraftwerk bezahlt gemacht?“** *(v3.15.0)* — nur mit
  einem Zähler der PV-Erzeugung mit Haken „Balkonkraftwerk“ und ohne
  Einspeisezähler, in jeder Stufe: „… gespart seit Inbetriebnahme“ und „Zurück
  seit …“ bzw. „Zurück voraussichtlich …“, darunter „Eigenverbrauch angenommen
  mit … %“. Ohne Anschaffungspreis die Ersparnis des Jahres und **„Anschaffungspreis
  eintragen“** (öffnet den Zählerdialog), ohne Anteil der Satz „Für die Ersparnis
  fehlt …“ mit **„Eigenverbrauch annehmen“**; die Links sieht nur die Verwaltung.
  „Ersparnis je Monat“ führt zur Ansicht PV-Erzeugung. Dieselben Zahlen wie dort
  (`GET /api/pv-summary`, Teil der Sammelanfrage). *(v3.15.0)* Dieselbe Zahl steht als
  zweiter Wert in der Kachel „PV-Erzeugung“ ([PV §Balkonkraftwerk](../verstehen/12-pv.md)).
- **„Was ist zu tun?“** — die ersten vier Einträge aus „Zu tun“, je mit
  „›“; sonst „Gerade nichts. Gut so.“

Darunter erklärt das Schaubild „Wohin geht mein Geld?“ den Vertrag mit dem
höchsten Abschlag. Die Zahlen sind dieselben wie in den anderen Stufen
(`GET /api/summary`, Vertragsstatus).

**Vorschlag zum Hochstufen (v3.2.0):** Braucht der Haushalt mehr, als die
Stufe anzeigt, steht oben auf der Übersicht „Dein Haushalt hat mehr, als diese
Stufe zeigt — „…“ blendet es ein.“ mit dem Anlass in kleiner Schrift. Für
Einsteiger sind das seit v3.7.0 eine PV-Anlage oder ein Zähler mit der Rolle
Speicher, Wärmepumpe oder Wallbox, dazu Subzähler, Werte von Home Assistant
(ein Zähler mit Alias) und mehrere Zähler einer Verbrauchsart — Vorschlag
„Erfahren“; für Erfahrene seit v3.7.0 Viertelstundenwerte — Vorschlag
„Experte“. **„Auf „…“ umstellen“** stuft mit einem Klick hoch. Jeder Anlass
erscheint seit v3.7.0 höchstens einmal je Gerät und Stufe, **„Nicht mehr
fragen“** schließt ihn sofort. Der Vorschlag blockiert nichts
([Was kann ich auf welcher Stufe?](stufen.md#3-die-app-schlägt-vor)).

**Schaubilder (v3.2.0, seit v3.7.0 ab Stufe Erfahren, bis v3.6 Experte):** Zwischen „Zu tun“ mit den Karten
Effizienz, Tanks, Strom-Saldo und Empfehlungen und den Karten der
Verbrauchsarten steht der Abschnitt
**„Schaubilder“**: „Wohin geht mein Geld?“ und „Vertrag auf einen Blick“ für
den Vertrag mit dem höchsten Abschlag, „Energiefluss im Haus“ für das Vorjahr
(sonst das letzte Jahr mit PV-Daten) und „Kälter oder mehr verbraucht?“ für
den ersten Heizzähler. Jedes Bild erscheint nur mit seinen Daten; fehlen sie
für alle, entfällt der Abschnitt.

Die vier Schaubilder sind Erklärgrafiken mit den eigenen Zahlen — sie
beantworten je eine Frage, statt eine Reihe zu zeigen:

| Schaubild | Was es zeigt | Leer, wenn … |
|---|---|---|
| **„Wohin geht mein Geld?“** | zwei Balken bis zum Ende des Abrechnungszeitraums: „Abschläge“ gegen „Kosten“, die Kosten geteilt in „Verbrauch“, „Grundpreis“ (abzüglich Boni) und „noch geschätzt“; der Abstand als Guthaben oder Nachzahlung. Text: „Bis zur Abrechnung am … zahlst du … Abschläge; Verbrauch und Grundpreis kosten voraussichtlich …. Das ergibt rund … Guthaben.“ *(v3.14.0)* Wie die Saldo-Karte: Mit Tagen ohne Arbeitspreis ist das Ergebnis vorläufig („Das ergibt ≈ … (vorläufig).“, ohne Guthaben oder Nachzahlung, ohne Spanne und ohne Abstand im Bild), dazu „Preis fehlt für n Tage“; ganz ohne Arbeitspreis steht bei den Kosten „Preis fehlt“, und das Bild nennt keinen Betrag für Kosten und Ergebnis | kein laufender Vertrag mit Saldo-Verlauf da ist |
| **„Energiefluss im Haus“** | Sonne, Netz, Speicher, Haus und bis zu drei Verbraucher (Wärmepumpe, Wallbox, Übriges) mit Flüssen dazwischen, Jahr oder Monat — Einzelheiten unten. Text: „{Zeitraum}: Die Sonne lieferte …, davon gingen … ins Netz. Das Haus brauchte …; … davon kamen aus dem Netz. Autarkie: ….“, mit Speicher dazu „Der Speicher nahm … auf und gab … ab.“ | das Jahr keine Erzeugung hat |
| **„Kälter oder mehr verbraucht?“** | „Verbrauch“ und „Heizgradtage“, je „dieselben Monate im Vorjahr“ gegen „zuletzt“ mit der Abweichung in %, darunter die Plakette „witterungsbereinigt …“. Der Text sagt „Du hast wirklich weniger verbraucht“, „Du hast wirklich mehr verbraucht — nicht nur das Wetter“ oder „etwa gleich — der Unterschied kommt vom Wetter“ (Grenze ±2 %) | weniger als sechs ganze Monate mit witterungsbereinigtem Wert (`heat_adjusted`) aus den letzten zwölf ein Vorjahr haben |
| **„Vertrag auf einen Blick“** | ein Zeitstrahl mit „Beginn“, „heute“ und je nach Vertrag „Kündigen bis“ bzw. „Frist verpasst“, „Ende“ bzw. „Frühestes Ende“, „Laufzeitende“, „Mindestlaufzeit endet“, „Preisgarantie bis“ (als Band auf der Achse), „Preiserhöhung“ und „Folgevertrag“ — Einzelheiten unten | der Vertrag keinen Beginn hat |

Beschriftungen und Beträge stehen bei Geld und Wetter über den Balken; die
Balken lassen rechts Platz für die Prozentzahl, die Legende bricht um, statt in
das nächste Feld zu laufen (v3.4.0).

**Energiefluss im Haus (v3.4.0, F1026).** Die Sonne steht oben, das Netz links,
der Speicher rechts, das Haus unten in der Mitte; darunter die Verbraucher
„Wärmepumpe“ und „Wallbox“ (Stromzähler mit dieser Rolle) und „Übriges“ als
Rest. Kein Fluss kreuzt einen anderen, und keine Zahl steht auf einer Linie:
Die Mengen stehen in den Knoten — in der Sonne die Erzeugung, im Haus der
Verbrauch, im Netz ↓ Bezug und ↑ Einspeisung, im Speicher ↓ geladen und
↑ entladen. Alle Knoten rechnen in derselben Einheit (kWh, ab 100.000 kWh in
MWh). Die Breite eines Flusses folgt der Menge, die Punkte darauf laufen mit
gleichem Tempo, ihre Dichte folgt der Menge — eine längere Linie täuscht so
keine größere Menge vor. Die Ringe um die Knoten zeigen Anteile: an der Sonne,
wohin die Erzeugung ging; am Haus, woher der Strom kam (der Netzanteil ist
genau 1 − Autarkie); am Speicher, was zurückkam und was als Verlust blieb; am
Netz Bezug gegen Einspeisung.

- **Jahr oder Monat.** Über dem Bild wechseln **„Jahr“** und **„Monat“**, die
  Pfeile ‹ › gehen einen Zeitraum vor oder zurück. Innerhalb eines Jahres
  gleiten Werte, Bänder und Ringe an Ort und Stelle zum neuen Zeitraum. Ein
  Jahr mit weniger als zwölf Monaten mit allen drei Zählern heißt etwa „2023
  (7 Monate)“ — gerechnet wird nur über diese Monate, wie bei der Kennzahl.
- **Tag (v3.5.0, F1027).** Gibt es Werte je Viertelstunde (Import aus einem
  Portal oder Home Assistant mit Zeitstempel, [Flexibilität](../anleitungen/flexibilitaet.md)),
  erscheint als dritte Stufe **„Tag“** — sonst nicht. Darunter wählst du
  **„Ein Tag“** (Monat und Tag; angeboten werden nur Tage mit Daten, Tage mit
  Lücken heißen „… (mit Lücken)“; vorbelegt ist der letzte vollständige Tag)
  oder **„Typischer Tag“** (ⓘ: je Viertelstunde das Mittel über alle Tage des
  Monats mit Daten — das Muster, etwa wann die Mittagssonne den Speicher lädt;
  vorbelegt ist der jüngste Monat). Das Bild spielt den Tag in rund 15 Sekunden
  ab: In den Knoten steht die **Leistung** der Viertelstunde in kW (kWh × 4),
  in den Knöpfen darunter, was seit Mitternacht **aufgelaufen** ist („Bis 13:15
  aufgelaufen:“), gerechnet wie ein Monat. Die Bänder messen sich am stärksten
  Fluss des Tages — nachts schmal, mittags breit. **„Abspielen“** (Dreieck) spielt ab, **„Anhalten“** (zwei Striche) hält
  an, der **Schieberegler** wählt die Uhrzeit (Bildschirmleser hören „13:15“);
  Leertaste spielt bzw. hält an, Pfeile gehen eine Viertelstunde, Bild auf/ab
  eine Stunde, Pos1/Ende an Anfang und Ende. Unter dem Regler läuft der
  **Börsenpreis** der Viertelstunde als kleine Linie mit Cursor mit (wenn
  geladen) und rote Marken zeigen fehlende Viertelstunden — eine Lücke steht
  als „–“ im Bild, nie als 0. Am Tag der Zeitumstellung hat der Film 92 bzw. 100
  Viertelstunden; die doppelte Stunde im Oktober heißt „02:15 (nach der
  Zeitumstellung)“. Knoten ohne Daten entfallen; welche Zähler zählen und wie
  Lücken entstehen: [API](api.md#tagesfilm-energiefluss-je-viertelstunde-v350).
  Mit „Bewegung reduzieren“ gibt es kein Abspielen und keine laufenden Punkte,
  nur den Schieberegler (Start 12:00).
- **Hervorheben.** Die Knöpfe unter dem Bild („Sonne: …, … selbst genutzt“,
  „Haus: …, … autark“, „Speicher: … geladen, … entladen“, „Netz: … bezogen,
  … eingespeist“) heben die Flüsse ihres Knotens hervor; die Zeile darunter
  nennt sie. Antippen des Knotens im Bild wirkt genauso, ein zweites Antippen
  hebt auf.
- **Rechnerisch.** Ob der Speicher Sonnen- oder Netzstrom lud, messen die
  Zähler nicht. Sonne → Speicher und Netz → Speicher sind deshalb aus den
  Monatssummen gerechnet und gestrichelt gezeichnet; der Hinweis
  „Gestrichelt: aus Monatssummen gerechnet, nicht gemessen.“ sagt es.
- **Netzladung.** Lud der Speicher mehr, als die Sonne übrig hatte, zeigt ein
  flacher Bogen Netz → Speicher; wo er die Linie der Sonne kreuzt, führt er
  als Brücke darüber. Der Text erklärt es: Dieser Strom zählt als Netzstrom.
- **Bewegung.** Die Knoten springen nacheinander auf, die Flüsse zeichnen sich,
  die Ringe drehen ein und die Zahlen zählen hoch; danach laufen die Punkte.
  Mit „Bewegung reduzieren“ steht gleich das Endbild, Pfeile zeigen die
  Richtung, und nichts bewegt sich.

Die Rechnung ist dieselbe wie die der Kennzahl „Autarkie“
([Photovoltaik](../verstehen/12-pv.md#4-eigenverbrauch--autarkiequote)).

**Vertrag auf einen Blick (v3.4.0, F1026).** Die Achse zeigt ein Fenster um
heute: gut ein Jahr zurück und gut zwei voraus. Was davor oder danach liegt,
sitzt gestrichelt am Rand, mit seinem Datum. Beschriftungen liegen nach Nähe
auf Ebenen über und unter der Achse und stehen an den Rändern links- bzw.
rechtsbündig. „heute“ ist der Tag in Ortszeit.

| Vertrag | Marken | Text |
|---|---|---|
| befristet mit Kündigungsfrist | „Kündigen bis“, „Ende“ | „Wer wechseln will, kündigt bis …; dann endet er am ….“ |
| Stichtag verpasst | „Frist verpasst“, „Ende“ | „Die Frist zum Kündigen lief am … ab; ohne Kündigung läuft er nach dem … weiter.“ |
| verlängert sich nicht | „Ende“ | „… er endet am …, ohne dass du kündigen musst.“ |
| verlängert (Laufzeit abgelaufen) | „Laufzeitende“ | „Die Laufzeit endete am …; seitdem läuft er weiter, bis du kündigst. Die Kündigungsfrist steht im Vertrag.“ *(v3.11.0; bis v3.10 „jederzeit kündbar“ mit frühestem Ende)* |
| Fernwärme, verlängert *(v3.11.0)* | „Laufzeitende“, „Kündigen bis“, „Ende“ | „… verlängert sich ein Fernwärmevertrag um jeweils fünf Jahre (§ 32 AVBFernwärmeV); steht in deinem Vertrag nichts anderes, läuft er bis …, und die schriftliche Kündigung muss bis … beim Versorger sein.“ |
| unbefristet mit Frist | „Frühestes Ende“, „jederzeit kündbar“ | „… Er ist jederzeit kündbar — heute gekündigt, endet er frühestens am ….“ |
| unbefristet mit Mindestlaufzeit | „Frühestes Ende“ (Ende der Mindestlaufzeit) | „… mit Mindestlaufzeit: Heute gekündigt, endet er frühestens am ….“ |
| unbefristet ohne Frist | — | „… Eine Kündigungsfrist ist nicht eingetragen.“ |

„Frühestes Ende“ ist der Tag vor dem frühesten Wechsel (`switch_date − 1`).
Dazu, wo eingetragen: „Mindestlaufzeit endet“, die Preisgarantie als grünes
Band bis „Preisgarantie bis“, die nächste „Preiserhöhung“ und — sobald
`contract-status` ihn meldet — der „Folgevertrag“ mit eigener Strecke; eine
Lücke bis zu seinem Beginn ist rot gestrichelt und steht im Text („Dazwischen
liegen … Tage ohne Vertrag.“).

Balken wachsen und Flüsse laufen, sobald ein Bild ins Blickfeld kommt. Mit
„Bewegung reduzieren“ am Gerät steht gleich das fertige Bild da, ebenso beim
Drucken. Die Grafik ist für Screenreader ausgeblendet; ihre Aussage steht als
Text darunter, beim Energiefluss zusätzlich die Liste der Flüsse. Die Bilder
sind SVG mit CSS-Animation (Punkte: SMIL), ohne Bibliothek, mit Vektor-Symbolen
statt Emoji, und folgen Tag/Nacht; die Farben kommen aus den Verbrauchsarten.
Wo sie sonst stehen: in jeder Verbrauchsansicht (§3) und auf der Übersicht für
Einsteiger ([Schaubilder](../einstieg/einrichtung.md#4-schaubilder)).

---

## 2. Zählerstand-Erfassung (F1004)

Zentrale, mobil-freundliche Eingabemaske: alle aktiven kumulativen Zähler
(Gas/Strom/Wasser/Fernwärme/PV, seit v3.1.0 Heizwärme) mit jeweils dem letzten Stand als
Orientierung — ideal fürs monatliche Ablesen am Handy.

**Seit v2.6.0 mit Plausibilitätsprüfung:** Schon beim Tippen erscheint ein
Hinweis, wenn der neue Stand einen ungewöhnlichen Tagesverbrauch ergäbe
(mehr als das Dreifache des üblichen), kleiner als der letzte ist, in der
Zukunft liegt oder es für den Tag schon einen Stand gibt. Beim Speichern fragt
die App je auffälliger Karte nach (Titel: Verbrauchsart · Zähler); „Ersetzen"
aktualisiert den vorhandenen Stand statt einen zweiten anzulegen. Wer ablehnt,
behält die Eingabe, die Karte zeigt „Nicht gespeichert: bitte prüfen".
Details: [Zählerstände → Plausibilität](../verstehen/11-zaehlerstaende.md).
*(v3.13.0)* Bei Gas, Fernwärme, Heizwärme und Wärmepumpe misst der Sprung am Wetter: erwartet wird die Menge
nach den Temperaturen seit dem vorigen Stand, der Heizbeginn gilt nicht mehr als Tippfehler
([Nach dem Wetter](../verstehen/11-zaehlerstaende.md#nach-dem-wetter-v3130)).

**Seit v2.12.0:**

- Das Datum gilt oben für alle Karten; je Karte ist es eingeklappt
  („Anderes Datum"). Eine Karte mit eigenem Datum behält es, wenn sich das
  Datum oben ändert.
- Kein Beispielwert mehr im Feld — „z. B. 1.395" sah aus wie ein vorbelegter
  Stand. Der letzte Stand steht darüber.
- Die Tastatur zeigt „Weiter": Enter springt ins nächste Zählerfeld, beim
  letzten auf „Alle speichern". Am iPhone lässt sich der Stand auch mit der
  Kamera übernehmen: Feld antippen → „Text scannen" (Live Text; das Feld ist
  dafür ein Textfeld mit Dezimaltastatur).
- Ein Fehler steht unter dem Feld statt nur im Titel des ✗.
- Nach dem Speichern nennt die Meldung, was sich geändert hat („Gas +5,4 m³"),
  und bietet zehn Sekunden **„Rückgängig"** — das löscht die eben angelegten
  Stände.
- **Direktsprung je Zähler:** `#/zaehlerstaende?meter=<id>` öffnet die
  Erfassung mit der Karte dieses Zählers im Fokus — für ein Lesezeichen auf dem
  Home-Bildschirm, einen Kurzbefehl oder „Zu tun".

**Seit v3.1.0:**

- **„Foto“** je Karte nimmt ein Bild des Zählwerks als Beleg mit; am Handy
  öffnet sich die Kamera. Die Karte zeigt ein Vorschaubild mit „Foto
  entfernen“. Das Bild wird im Browser auf höchstens 1600 Pixel verkleinert und
  als JPEG neu kodiert (ohne EXIF- und GPS-Daten) und mit dem Stand
  gespeichert.
- **Texterkennung:** Ist unter Verbindungen → Post und Fotos auslesen ein Dienst eingetragen,
  lädt „Foto“ das Bild sofort hoch und zeigt erst „Texterkennung läuft …“,
  dann „Erkannt: 12.345,6“ mit **„Übernehmen“** — das setzt den Wert ins Feld,
  gespeichert wird wie gewohnt mit „Alle speichern“. Erkennt der Dienst nichts,
  steht „Kein Zählerstand erkannt. Bitte von Hand eintragen.“ da
  ([Texterkennung im Heimnetz](../anleitungen/texterkennung.md)).
- **Ohne Verbindung:** Eine Karte, deren Speichern an der Verbindung scheitert,
  zeigt „Wartet auf Verbindung“ mit einer Sanduhr; der Stand liegt in der Warteschlange des
  Browsers. Oben erscheint die Karte **„Noch nicht gespeichert“** mit jedem
  wartenden Stand (Zähler · Wert · Datum, bei einem Foto eine Kamera), „Verwerfen“ und
  **„Jetzt senden“**. Die Zahl der wartenden Stände steht auch am Menüpunkt
  „Zählerstände“ und am ＋ der Tab-Leiste.
- **Konflikt:** Gibt es beim Nachsenden am selben Tag schon einen anderen
  Stand, fragt der Eintrag „Am … gibt es schon einen Stand (…) – ersetzen oder
  den vorhandenen behalten?“ mit **„Ersetzen“** und **„Vorhandenen behalten“**.
  Lehnt der Server einen Stand ab, steht „Nicht gespeichert: Grund“ mit
  **„Bearbeiten“** (Werte und Foto zurück in die Karte) und **„Verwerfen“** da.
  Einzelheiten: [Auf dem Handy nutzen](../einstieg/handy.md#die-warteschlange-noch-nicht-gespeichert).
- **Zähler mit „Verbrauch je Zeitraum“:** Statt Datum und Stand zeigt die
  Karte „Monat“ und „Verbrauch (kWh)“ bzw. die Einheit der Art, darüber „Letzter
  Zeitraum:“ mit Zeitraum und Wert. Vorbelegt ist der Monat nach dem letzten
  Zeitraum, ohne Zeitraum der Vormonat. Aufklappbar **„Vergleichswerte laut
  Verbrauchsinfo“** mit Vormonat, Vorjahresmonat und Durchschnittsnutzer — so,
  wie die monatliche Verbrauchsinfo des Messdienstes sie nennt. „Geschätzt“ und
  Notiz wie bei Ständen; „Alle speichern“ legt einen Zeitraum über den ganzen
  Monat an, die Offline-Warteschlange gilt auch hier. Bei Gas trägt die Karte
  kWh ein; m³ gehen über die Verbrauchsansicht. Hintergrund:
  [Heizwärme](../verstehen/15-waerme.md).

**An den Versorger gemeldet (v3.11.0):** Je Zähler ein Schalter „an den Versorger
gemeldet“. Eingeschaltet trägt die Ablesung den Tag der Erfassung als „gemeldet
am“, auch über die Offline-Warteschlange. Das macht den Hinweis „Schätzung trotz
eigener Ablesung“ deutlicher
([Deine Rechte als Kunde](../verstehen/17-rechte.md#5-schätzung-trotz-eigener-ablesung)).

![Zählerstände](../ui/screenshots/zaehlerstaende.png)

![Rückfrage bei einem ungewöhnlichen Sprung](../ui/screenshots/pruefung-zaehlerstand.png)

---

## 3. Verbrauchsansicht — kumulative Arten (Gas/Strom/Wasser/Fernwärme)

Pro Art identischer Aufbau: Jahr-Auswahl, Zähler-Auswahl, KPI-Leiste
(Verbrauch, Kosten, Abschläge mit Saldo der abgelesenen Monate, Tagesschnitt,
CO₂), Vertrags-/Saldo-Karte, Verbrauchschart mit Temperaturüberlagerung sowie
Monatstabelle mit gleitenden Mitteln (MA-3/MA-6) und Wetterbereinigung.

**Abgerechnete Menge (v3.9.0):** Rechnet der Vertrag eines Elternzählers nur den
Rest (ein Subzähler hat einen eigenen Vertrag), steht unter dem Verbrauch der
Kachel „abgerechnet … (Rest)“, und die Monatstabelle hat die Spalte
„Abgerechnet“. Preis und Kosten gehören zu dieser Menge, der Verbrauch bleibt
die Messung ([Rest-Abrechnung](../verstehen/13-meter-topologie.md#rest-abrechnung-v390)).

<!-- doc-claim: group-view -->
**Zählergruppe (v3.14.0):** Die Zähler-Auswahl führt
jede Gruppe mit Mitgliedern als „Gruppe: …“ direkt vor ihrem ersten Zähler; die
Adresse trägt sie wie einen Zähler (`?meter=<Gruppe>`). Vorgewählt bleibt der
erste Zähler. Für eine Gruppe zeigt die Seite die Jahreswahl und die
Monatstabelle der Gruppe, die Summe ihrer Zähler, wie sie die API liefert. Fehlt
in einem Monat ein Zähler, steht dort „unvollständig, ohne …“ mit seinem Namen
und darunter eine Legende. Ablesungen, Verträge, Saldo, Kacheln und Diagramm
stehen bei den einzelnen Zählern; die Gruppe hat keine Sichten und nur das
Kalenderjahr ([Meter-Topologie](../verstehen/13-meter-topologie.md#gruppenvertrag-v310)). <!-- /doc-claim -->

**Kosten ohne Bonus (v3.7.0, GitHub #33):** Die Kachel „Kosten“ — hier wie in
der Übersicht, im Kalender- wie im Abrechnungsjahr — zeigt die Kosten ohne
Bonus, der Bonus steht als eigene Zeile darunter („Bonus −50,00 € am
15.03.2025“, eine sonstige Gutschrift mit ihrer Notiz). Der Saldo rechnet ihn
ein, wie die Rechnung; der Ø je Monat gilt ohne Bonus, denn eine einmalige
Gutschrift ist kein Monatspreis. Die Monatstabelle zeigt die Kosten des Monats
weiter nach Abzug des Bonus (im Monat der Gutschrift).

**Kalenderjahr oder Abrechnungsjahr (v3.6.0, GitHub #33):** Über der
Jahreswahl steht der Umschalter *Kalenderjahr · Abrechnungsjahr*. Die Wahl
merkt sich das Gerät; sie gilt auch in der Übersicht und der Analyse. Im
Abrechnungsjahr listet die Wahl die **Abrechnungsperioden** statt der Jahre:
zuerst die Zeiträume der erfassten Versorgerrechnungen, genau wie auf der
Rechnung (auch 15.04. bis 30.03.), davor, dazwischen und danach die Perioden
nach dem Stichtag der Art ([Einstellungen](einstellungen.md)). Eine ganze
Periode heißt „2025/26“, eine angebrochene trägt ihre Daten. Darunter steht,
woher die Periode kommt (Rechnung oder Stichtag) und bis zu welcher Ablesung
gerechnet ist. Kennzahlen, Monatsdiagramm und Monatstabelle folgen der Periode;
der erste und der letzte Monat sind Teilmonate, wenn der Stichtag mitten im
Monat liegt. Menge und Kosten rechnet der Server wie *Rechnung prüfen*
(tagesanteilig), die Abschläge tagesanteilig (mit „Abschläge zählen: ganze Rate
am Fälligkeitstag“ jede Rate ganz in der Periode ihres Tags, seit v3.13.0); der
Saldo zieht zusätzliche Abschlagszahlungen ab. Das Diagramm vergleicht mit der **Vorperiode**. Die
Adresse trägt die Periode (`?period=2025-09-01`). Nur Gas, Strom, Wasser und
Fernwärme mit Zählerständen haben Abrechnungsjahre; die übrigen Arten bleiben
beim Kalenderjahr und sagen das, wenn das Gerät Abrechnungsjahre zeigt.
Passt der Stichtag nicht zur letzten Rechnung, schlägt die Ansicht den Tag
nach ihrem Ende als Stichtag vor. Ein **Lieferantenwechsel** ohne erfasste
Schlussrechnung beendet die Periode am letzten Tag beim alten Versorger
(„endet mit dem Lieferantenwechsel“), die nächste beginnt mit dem neuen
Vertrag; eine Verlängerung oder ein Folgevertrag desselben Versorgers ohne
Lücke teilt nicht ([Jahresabrechnung](../anleitungen/jahresabrechnung.md#8-danach)).
Im **laufenden Jahr** zählt das Kalenderjahr Grundpreis und Abschlag des
Monats der letzten Ablesung ganz, das Abrechnungsjahr nur die Tage bis zur
Ablesung; das ⓘ an „Abschläge … bis …“ erklärt es. Ganze Jahre sind in beiden
Ansichten gleich.

**Saldo-Verlauf (v2.16.0):** Unter den Zahlen der Saldo-Karte stehen die
aufsummierten Kosten und das Bezahlte (Abschläge, Sonderzahlungen) über den
Abrechnungszeitraum — gestrichelt, wo geschätzt ist, hohle Punkte nach heute.
Der Abstand der Linien ist der Saldo, der letzte Punkt die erwartete
Abrechnung; die Zahlen stehen als Tabelle darunter. Gerechnet wird im Backend
mit derselben Funktion wie der erwartete Saldo (`balance_path`).

**Monatschart (v2.16.0):** Neben jedem Monat steht derselbe Monat des Vorjahres
als Umriss. Heizarten schalten zwischen *Gemessen* und *Witterungsbereinigt*
um: bereinigt nach dem Heizmodell auf ein Normaljahr am Standort, damit der
Vergleich zeigt, ob gespart wurde — nicht, ob der Winter mild war. Die
Monatstabelle führt dafür die Spalte „bereinigt“, der Tooltip nennt einen
Zählertausch im Monat.

**Vergleichsjahr (v3.15.0):** <!-- doc-claim: compare-year (CompareYearPhotoDocsTest) -->Ab der Stufe Erfahren steht
über dem Diagramm **„Vergleich mit“**. Vorgewählt ist das Vorjahr, im Abrechnungsjahr die Vorperiode. Wählbar ist jedes
andere Jahr mit Monatswerten, auch ein späteres. Die Wahl ist ein **festes Jahr**: Wer 2019 wählt, sieht jedes gezeigte
Jahr gegen 2019; ist das gezeigte Jahr selbst 2019, gilt dort das Vorjahr. Sie gilt gemessen und witterungsbereinigt
und bleibt, solange der Browser-Tab offen ist, auch nach dem Neuladen. Hat das Vergleichsjahr in den gezeigten Monaten
keine witterungsbereinigten Werte, sagt es ein Satz unter dem Diagramm. Das ist etwa **vor einer Zäsur** so: Wer eine
Änderung an der Heizung als Zäsur einträgt, vergleicht bereinigt nur Jahre ab der Zäsur, gemessen jedes Jahr. Im
Abrechnungsjahr gilt die Wahl ebenso, gemessen und witterungsbereinigt.<!-- /doc-claim -->

**Abrechnungsjahr witterungsbereinigt (v3.15.0, GitHub #92):** <!-- doc-claim: billing-adjusted (BillingYearAdjustedDocsTest) -->Auch
im Abrechnungsjahr schalten Gas und Fernwärme zwischen *Gemessen* und *Witterungsbereinigt* um, und die Monatstabelle
führt die Spalte „bereinigt“. **Der bereinigte Wert kommt aus derselben Rechnung wie im Kalenderjahr** (Heizmodell,
Normaljahr am Standort). Teilt der Stichtag einen Monat, bekommt jeder Teil seine gemessene Menge und von der
Bereinigung des Monats den Anteil seiner Tage. **Beide Teile ergeben zusammen den bereinigten Monat**
([Rechenweg](../verstehen/00-overview.md#felder-je-monat)). Gemessen ist dabei die Menge des Abrechnungsjahrs, nicht die
nach dem Wetter verteilte des Kalenderjahrs. Bei seltenen Ablesungen weicht ein Monat deshalb vom Kalenderjahr ab,
gemessen wie bereinigt.<!-- /doc-claim -->

**Saldo-Karte (v2.8.0):** rechnet nach Kalender bis heute — „Verbraucht
(Stand heute)" zerlegt sich in Arbeitspreis und Grundpreis (abzüglich Boni),
darunter steht, bis wann gemessen und ab wann geschätzt ist. „Abschlag
bezahlt" zählt die Abschläge, wie sie abgebucht wurden. Weicht der erwartete
Saldo spürbar ab, schlägt die Karte einen Abschlag vor (seit v3.9.0 nicht kurz
vor der Abrechnung, unten). Die KPI-Kacheln
summieren dagegen die abgelesenen Monate; liegt die letzte Ablesung im
laufenden Jahr zurück, heißt die Kachel seit v3.10.0 „Abschläge ‹Beginn› bis
‹Datum›" (vorher „Abschläge bis ‹Datum›"). Die Tabelle
**Verträge & Abschläge** führt je Vertrag Tarif, Abschlag, Verbraucht,
Bezahlt, Bonus, **Sonderzahlungen** (seit v2.5.1: Netto aus Kundensicht;
seit v2.13.0 die Einzelposten zum Aufklappen statt im Tooltip; bei
Gas/Strom/Fernwärme, seit v3.5.0 auch Wasser) sowie Saldo heute und
erwarteten Saldo. Der Grundpreis
steht ausgeschrieben da („Grundpreis 12,95 €/Monat“ statt „13 € GP“). Ein
künftiger Vertrag zeigt den erwarteten Saldo mit „≈“, wenn er noch in der
laufenden Abrechnungsperiode beginnt. *(seit v3.10.0)* Beginnt er am nächsten
Stichtag oder später, gehört er zu keiner anstehenden Abrechnung: Die Spalte
zeigt „–“, sein Abrechnungstag ist der letzte Tag seiner ersten eigenen
Periode. Bis v3.9 stand dort für einen unbefristeten Folgevertrag ab dem
Stichtag „≈“ mit rund einem Tag Kosten, abgerechnet am Tag vor seinem Beginn.

**Saldo nach der letzten gebuchten Rechnung (v3.6.0):** Läuft der Vertrag
über eine erfasste Versorgerrechnung hinaus, deren Ergebnis gebucht ist,
rechnen Saldo-Karte, Saldo-Verlauf und die Zeile in **Verträge & Abschläge**
ab dem Tag danach; die Karte sagt es („Gerechnet ab ‹Datum›: Die Rechnung
davor ist im Vertrag gebucht …“). Die gebuchte Rück- oder Nachzahlung zählt
dann nicht mehr mit. Eine erfasste, noch nicht gebuchte Rechnung lässt ihr
Ergebnis im Saldo, bis es gebucht ist. Bis v3.5 rechnete der Saldo immer ab
Vertragsbeginn — bei einem Vertrag über mehrere Jahre blieb jedes Jahr ohne
gebuchten Ausgleich darin stehen.

**Eine Rechnung für Karte, Werkstatt und Bericht (v3.9.0):** Die Saldo-Karte
rechnet den laufenden Vertrag über die laufende Abrechnungsperiode, auch ohne
erfasste Rechnung; Kosten & Verträge, Jahresbericht, „Wohin geht mein Geld?“ und
die Prognose-Werkstatt zeigen denselben Saldo zum selben Tag. Das Datum ist der
**letzte Tag** des Zeitraums („nächste Abrechnung: 31.12.2026“, nicht der
1. Januar). Bleiben bis zur Abrechnung weniger als drei Abschläge, schlägt die
Karte keinen höheren Abschlag mehr vor, sondern sagt: „Bis zur Abrechnung am …
bleiben nur noch 2 Abschläge. Den Rest gleicht die Abrechnung aus; dafür musst
du den Abschlag jetzt nicht erhöhen.“ Bei einem Guthaben heißt es seit v3.10.0
(#38) „Das Guthaben zahlt die Abrechnung aus; dafür musst du den Abschlag jetzt
nicht senken.“ Weicht der laufend passende Abschlag ab,
folgt „Danach wären rund … statt … im Monat angemessen.“ (mit Rhythmus „… alle
2 Monate angemessen.“). Bis v3.7 zählte die
Karte ohne Rechnung ab Vertragsbeginn und nannte den Folgetag
([Grundlagen §10](../verstehen/00-overview.md#eine-projektion-für-saldo-und-werkstatt-seit-v390)).
Besteht das Heizmodell die Gütesperre, steht der erwartete Saldo mit „≈“ auf den
Euro da, und ein Satz nennt die Breite: „Je nach Wetter und Schätzung ca. … bis
ca. … (80 %, … Tage geschätzt).“ Bei unsicherer Schätzung bleibt es bei der
Spanne mit Grund ([Grundlagen §10](../verstehen/00-overview.md#10-saldo-bis-heute)).
Ohne Vertrag zeigt die Kachel „Kosten“ seit v3.9.0 „kein Vertrag“ statt 0,00 €.
*(v3.13.0)* Gilt in einem Monat des Jahres (bzw. im Abrechnungsjahr) ein Vertrag ohne
Arbeitspreis, zeigt sie „Preis fehlt“ mit dem Link „Arbeitspreis im Vertrag eintragen“
statt eines Betrags (der nur Grundpreis wäre); die Zeile „Saldo“ darunter und die
kurze Saldo-Karte im Überblick ebenso.

**Gemessen und geschätzt getrennt (v3.10.0, GitHub #49):** Der Saldo der
Karte zählt nur bis zur letzten Ablesung: Über der Karte steht „Gemessen vom
‹Beginn› bis zur letzten Ablesung am ‹Datum›“, die Spalten heißen „Verbraucht
bis ‹Datum›“, „Abschläge bis ‹Datum›“ und „Saldo am ‹Datum›“ (nur wenn heute
abgelesen ist, „Aktueller Saldo“). Die Schätzung bis heute steht als
Zusatzzeile darunter und rechnet vom gemessenen Saldo zum Stand heute vor:
„Bis heute geschätzt: … Seit der Ablesung am … kamen dazu: Verbrauch …
(geschätzt) und Grundpreis …, dagegen Abschläge …“, dazu Sonderzahlungen seit
der Ablesung. Die Prognose bleibt bei „Erwartet bei Abrechnung“. Ohne
gemessenen Tag im Zeitraum (etwa ein neuer Vertrag ohne eigene Ablesung) heißt
die Spalte „Saldo heute (geschätzt)“. Kachel „Abschläge … bis …“ und Karte
enden am selben Tag und nennen ihren Beginn (Kalenderjahr oder
Abrechnungsperiode bzw. Saldo ab Vertragsbeginn oder Periodenbeginn). Rechnet
dieselbe Abrechnung einen weiteren Vertrag desselben Versorgers ab
(Tarifwechsel in der Periode), zählt „Erwartet bei Abrechnung“ ihn mit, und ein
Satz nennt Zeitraum und Saldo (mit „≈“, wenn er überwiegend geschätzt ist, als
Spanne, wenn er unsicher ist); gemessen und bis heute rechnet die Karte dann
über beide Verträge. Beginnt der Saldo der Karte erst innerhalb der Kachel des
Kalenderjahres (Stichtag, Vertragswechsel), steht dort statt eines zweiten
Saldos „Saldo: siehe Saldo-Karte, sie rechnet ab …“. *(v3.14.0)* Bei einem Zähler
mit Verbrauch je Zeitraum nennt die Kachel im laufenden Jahr Beginn und Abschläge
der Karte, wenn die Karte in diesem Jahr beginnt: alle Abschläge vom Beginn des
Saldos bis zum Tag nach dem letzten Zeitraum, auch für Monate davor und dazwischen
ohne Zeitraum (bis dahin zählte sie nur Monate mit Zeitraum); den Saldo nennt dann
die Karte. *(v3.15.0)* In früheren Jahren und wenn die Karte schon in einem früheren
Jahr beginnt, zählt die Kachel die Abschläge der Monate ohne Zeitraum nach dem ersten
Zeitraum bis heute nach dem Plan des Vertrags mit (`plan_advances`); statt des Saldos steht dann
„Saldo: Für n Monate fehlt der Verbrauch.“ bzw. „siehe Saldo-Karte“. Ein Jahr ganz ohne Zeitraum
hat seinen Jahresknopf; Verbrauch, Kosten und CO₂ zeigen dort „—“. Das Monatsmittel der Kachel
„Kosten“ zählt einen angebrochenen Monat nach seinen Tagen und fehlt unter vier
Wochen. Die Breite einer sicheren
Schätzung steht seit v3.10.0 auch bei Strom und Wasser („Je nach Schätzung …“)
und an Einsteiger-Übersicht, „Wohin geht mein Geld?“, Kosten & Verträge und im
Jahresbericht ([Grundlagen §10](../verstehen/00-overview.md#saldo-aus-einem-guss-seit-v3100)).

**Abschlag im Rhythmus (v3.9.0):** Zieht der Versorger den Abschlag alle zwei
oder drei Monate oder zu festen Terminen ein, nennt die Karte den Betrag je
Termin („aktuell: 165,00 € alle 2 Monate“) und den „nächsten Termin: …“; der
Vorschlag gilt dann je Termin. Bei Wasser steht der Grundpreis des
Schmutzwassers in der Aufschlüsselung, wenn der Vertrag einen hat
([Wasser](../verstehen/03-wasser.md#abschläge-alle-zwei-oder-drei-monate-v390)).

**Rest-Abrechnung (v3.9.0):** Hat ein Subzähler einen eigenen Vertrag, rechnet
der Vertrag des Elternzählers nur den Rest. Die Saldo-Karte des Elternzählers,
die Zeile in Verträge & Abschläge und „Rechnung prüfen“ sagen es: „Abgerechnet
wird hier nur der Rest: 300 kWh = 500 kWh gemessen − 200 kWh Wärmepumpe. …“.
Fehlen Stände des Subzählers, nennt ein Satz die geschätzte Menge oder die Tage
ohne Stand; misst der Subzähler in einem Monat mehr als sein Elternzähler, bittet
die Karte, die Ablesungen zu prüfen
([Meter-Topologie](../verstehen/13-meter-topologie.md#rest-abrechnung-v390)).
Im Schaufenster hängt seit v3.9.0 eine Wärmepumpe mit eigenem HT/NT-Zähler und
Gruppenvertrag hinter dem Hauptzähler Strom; das Bild zeigt die Kachel
„abgerechnet … (Rest)“, den Satz zur Rest-Abrechnung und die Saldo-Karte.

![Strom-Ansicht mit Rest-Abrechnung am Hauptzähler](../ui/screenshots/strom-view.png)

**Reihenfolge und Status der Verträge (v3.4.0):** Die Tabelle läuft rückwärts
durch die Zeit, gruppiert unter Kopfzeilen: **Zukünftig**, **Aktuell** (auch
ein verlängerter Vertrag) und **Beendet (n)** — in Zukünftig und Aktuell der
späteste Beginn oben, in Beendet das späteste Ende. Ab drei beendeten
Verträgen ist die Gruppe eingeklappt; ein Klick auf „Beendet (n)“ klappt sie
auf. Ein Gruppenvertrag reiht sich ein, statt hinten zu hängen, und die
Sonderzahlungen einer Zelle stehen neueste zuerst. Der Status
(AKTIV · VERLÄNGERT · ZUKÜNFTIG · BEENDET) kommt vom Server (`phase`) und
lautet in **Kosten → Verträge** genauso. Bis v3.3 stand die älteste Zeile
oben, und ein abgelaufener, weiterlaufender Vertrag hieß dort „VERGANGEN“,
hier „VERLÄNGERT“. Ein Vertrag, den ein später begonnener abgelöst hat, steht
unter Beendet.

**Saldo aus Kundensicht (v2.13.0):** Karte und Kachel nennen den Saldo mit
Wort und ohne Vorzeichen — „Guthaben 120,00 €“ in Grün, „Nachzahlung
60,00 €“ in Rot, dazu der Bezugszeitraum. In Tabellen steht **+ für
Guthaben** und **− für Nachzahlung**, erklärt in einer Zeile darunter. Bis
v2.12 zeigte die App die Buchhaltungssicht (Kosten − Abschläge, Minus =
Guthaben) — das Gegenteil dessen, was die Abrechnung sagt. API und CSV-Export
behalten ihr Vorzeichen.

**Noch keine Monatswerte (v2.13.0):** Hat ein Zähler keinen oder erst einen
Stand, erklärt die Seite, dass Monatswerte aus der Differenz zweier Stände
entstehen, und führt zur Erfassung genau dieses Zählers.

**Seit v2.9.0** rechnet die Karte tagesgenau: Ein Wechsel oder eine
Preisänderung zur Monatsmitte gilt ab ihrem Tag. Unter den Zahlen stehen
Hinweise, wenn sie zutreffen — der Vertrag ist abgelaufen und läuft ohne
Kündigung weiter (Status **VERLÄNGERT**, Enddatum = nächste Abrechnung), der
Kündigungsstichtag ist verpasst, oder eine eingetragene Preiserhöhung steht
bevor. In Deutschland nennt der Hinweis seit v3.11.0 die Regel, die zum Vertrag
passt: Sondervertrag § 41 Abs. 5 EnWG, Grundversorgung § 5 Abs. 3 StromGVV bzw.
GasGVV, ohne Angabe beide; ohne „Schreiben vom“ am Preis den Zusatz, dass ein
vereinbarter Stufenpreis kein Kündigungsrecht gibt; bei einer reinen Änderung
der Umsatzsteuer § 41 Abs. 6 EnWG; bei Fernwärme die Preisänderungsklausel
(§ 24 Abs. 4 AVBFernwärmeV) und kein Sonderkündigungsrecht.
Das Banner „Ablesung überfällig" richtet sich nach der Einstellung
*Warnung nach* (Tage ohne Ablesung; Warnung ab ⅔, Alarm ab dem Wert). Seit
v2.15.0 nennt es den Trend der letzten drei vollen Monate gegen dieselben
Monate des Vorjahres („Dez. 2025 – Feb. 2026 gegenüber Vorjahr,
witterungsbereinigt“), auch bei PV, wo mehr gut ist.

**Unplausible Stände (v2.6.0):** Gibt es Ausreißer, einen fallenden Stand
ohne Zählertausch oder einen unbestätigten Verdacht aus Home Assistant, steht
oberhalb der Jahresauswahl ein Hinweis mit den betroffenen Ständen und einem
Link zum Zählertausch. In der Ablesetabelle tragen sie „PRÜFEN“ bzw.
„UNPLAUSIBEL“ (seit v2.13.0 mit ⓘ und der Begründung, vorher im Tooltip);
einen Verdacht bestätigt der Knopf **„Stand bestätigen“** —
erst dann zählt er. Der Ablese-Dialog stellt dieselben Rückfragen wie die
Zählerstand-Erfassung.

**Ablesungen und Blättern (v3.4.0):** Die Karte **„Ablesungen“** nennt die
Anzahl im gewählten Jahr und insgesamt („10 in 2026 · 43 gesamt“; bis v3.3
stand dort nur die Gesamtzahl über einer Liste des Jahres). Rechts im Kopf
steht eine kleine Jahreswahl, neueste Jahre zuerst und dazu **„Alle Jahre“**:
Ein Jahr stellt die ganze Seite um wie die Jahresauswahl oben, „Alle Jahre“
nur die Liste. Hat die Liste mehr als 50 Zeilen — Tageswerte aus Home
Assistant oder evcc, „Alle Jahre“ —, erscheint darunter die Blätterleiste
**„‹ Zurück · 1–25 von 365 · Weiter ›“** mit **„Zeilen je Seite“** (25, 50,
100). Die Seitengröße merkt sich das Gerät je Liste; die Seite nicht: Jeder
Aufruf beginnt auf Seite 1 bei den neuesten Ständen, ein anderes Jahr oder
ein anderer Zähler auch, nach dem Bearbeiten bleibt die Seite. Gibt es in
einer langen Liste Stände mit PRÜFEN oder UNPLAUSIBEL, zeigt der Haken
**„Nur auffällige (n)“** genau diese. Geblättert wird im Browser; die
Schnittstelle liefert weiter alle Stände.

**Ablesung prüfen in der Liste (v3.9.0):** Stände, nach denen „Zu tun“ fragt,
tragen **AUFFÄLLIG** (mit ⓘ: Abstand davor, danach und die Vermutung), doppelte
**DOPPELT**, als richtig vermerkte **GEPRÜFT** und Stände, die nur für die
Abrechnung zählen, **NUR ABRECHNUNG**. „Nur auffällige (n)“ zählt AUFFÄLLIG und
DOPPELT mit. In der Zeile eines auffälligen Stands steht der Knopf **„Stand ist
richtig“**. Gibt es Stände nur für die Abrechnung, sagt ein Satz über der Liste,
dass die Monatswerte sie überspringen. Der **Bearbeiten-Dialog** jeder Ablesung
hat die Häkchen „Nur für die Abrechnung“ (auch beim Anlegen) und „Stand ist
richtig (nicht mehr prüfen)“; bei einem Befund nennt er den Stand, der passen
würde, mit „Einsetzen“. In einem Monat, den ein Stand nur für die Abrechnung
überbrückt, passen Menge und Kosten der Monatstabelle nicht zueinander: Die Menge
ist nach dem Wetter verteilt (≈, mit eigener Legende), die Kosten rechnen mit dem Stand;
die abgerechnete Menge steht in der Spalte „Abgerechnet“ (ohne die Spalte, etwa bei
Wasser, in Klammern daneben: „(abgerechnet …)“). Reicht die Überbrückung über den
Jahreswechsel, nennt ein Satz unter der Tabelle, um wie viel die beiden Summen deshalb
auseinanderliegen
([Hinweise erledigen §11](../anleitungen/hinweise-erledigen.md#11-ablesung-prüfen-v390)).

**Foto zum Stand (v3.1.0):** Trägt ein Stand ein Foto, zeigt die
Ablesetabelle ein kleines Vorschaubild. Ein Klick öffnet die Großansicht mit
„In neuem Tab öffnen“ und „Foto entfernen“ — Entfernen löst das Foto vom Stand;
es bleibt *(v3.15.0)* unter „Dokumente“ ohne Bezug, bis du es dort löschst.

**Foto nachträglich (v3.15.0):** <!-- doc-claim: photo-later (CompareYearPhotoDocsTest) -->Ein Stand ohne Foto, etwa
aus dem CSV-Import, hat in der Ablesetabelle den Knopf **„Foto hinzufügen“** (Kamera); vorgemerkte Stände in der Zukunft
haben ihn nicht. Er öffnet einen Dialog: Foto aufnehmen oder aus der Galerie wählen, dann **„Foto speichern“**.
Gespeichert wird nur das Foto; Stand, Notiz und „geschätzt“ bleiben, wie sie sind. Ist eine Texterkennung eingetragen,
liest sie das Foto zur **Gegenprobe**: Bei weniger als einer Einheit Abstand steht „Das passt zum gespeicherten Stand.“
da, sonst beide Zahlen und der Knopf **„Foto speichern und Stand bearbeiten“**, der in den bekannten Dialog führt. Den
Stand ändert die Gegenprobe nie.<!-- /doc-claim -->

**Zeiträume statt Ablesungen (v3.1.0):** Bei einem Zähler mit „Verbrauch je
Zeitraum“ steht statt der Ablesetabelle die Karte **„Zeiträume“** (seit v3.4.0
mit Anzahl im Jahr und gesamt, Jahreswahl und Blättern wie bei den
Ablesungen) mit
Zeitraum, Verbrauch und den Vergleichswerten (Vormonat · Vorjahresmonat ·
Durchschnittsnutzer), **„Bearbeiten“** und **„Löschen“** je Zeile. **„+ Zeitraum“** öffnet den Dialog
mit „Von“, „Bis (einschließlich)“ — vorbelegt mit dem Monat nach dem letzten
Zeitraum, sonst dem Vormonat —, „Verbrauch“, „Einheit“, den
Vergleichswerten, „Geschätzt“ und Notiz. Die Einheit lässt sich nur bei Gas
wählen: kWh (Verbrauch) oder m³ (Zählereinheit, umgerechnet mit den
Gasfaktoren). Ein überlappender Zeitraum wird abgelehnt. Leer steht da: „Noch
kein Zeitraum in diesem Jahr“ mit dem Hinweis, Monat für Monat aus der
Verbrauchsinfo einzutragen oder unter Zähler eine CSV-Datei einzulesen. Das
Banner „Ablesung überfällig“ zählt hier ab dem Ende des letzten Zeitraums
(„Letzter Zeitraum endete vor … Tagen“). Chart, Monatstabelle, Verträge und
Wetterbereinigung laufen wie bei Ständen.

**Warmwasser-Wärme (v3.1.0):** Bei einem Wasserzähler mit der Rolle
„Warmwasser“ steht unter den Tabellen „Wärme für dieses Warmwasser {Jahr}: rund
… kWh bei … °C. Rechenwert nach HeizkostenV § 9, kein Messwert.“ mit ⓘ. Die
Temperatur kommt aus Haushalt → Gebäude → Wohnen und
Warmwasser.

**Rechnung prüfen (v3.1.0):** Gas, Strom, Wasser und Fernwärme tragen unter
den Tabellen die Karte **„Rechnung prüfen“** mit dem Knopf „Rechnung {Jahr}
prüfen“. Er öffnet die Seite mit Verbrauchsart, Zähler und der letzten
abgeschlossenen Abrechnungsperiode nach dem Stichtag der Art
(`#/bill-check?utility=…&meter=…&from=…&until=…`) und rechnet gleich nach.
Liegt der Stichtag nicht am 1. Januar, heißt der Knopf „Abrechnung {von} –
{bis} prüfen“. Bis v3.3 nahm er das angezeigte, meist laufende Jahr — mit
einer Lücke bis zum 31.12. und „keine Ablesung“. Bis v3.0 gab es den Verweis
nur bei Gas. Seit v3.6.0 nimmt der Knopf die jüngste abgeschlossene
Abrechnungsperiode wie die Seite selbst (aus den erfassten Rechnungen, sonst
nach dem Stichtag), im **Abrechnungsjahr** die gewählte, wenn sie
abgeschlossen ist.

**CO₂-Preis im Brennstoff (v3.1.0):** Bei Gas, Heizöl, Fernwärme und
Heizwärme folgt — in Deutschland — die Karte **„CO₂-Preis im Brennstoff
{Jahr}“** mit ⓘ: „Darin enthalten“ (der Betrag mit Umsatzsteuer), „Je kWh“,
„Emissionen (BEHG)“ und „CO₂-Preis“ in €/t. Darunter „Steckt schon im
Arbeitspreis – kein Aufschlag. Netto …, oben mit Umsatzsteuer.“, die Quelle
(Standardfaktor, Versorgerrechnung oder Emissionsfaktor des Wärmenetzes) und,
wo es zutrifft, die Hinweise auf die Näherung bei Heizwärme und auf einen
angenommenen Preis. Ohne Verbrauch im Jahr oder ohne Faktor — Fernwärme ohne
Netzfaktor im Vertrag — entfällt die Karte
([CO₂-Preis im Brennstoff](../verstehen/16-co2-preis.md)).

**Gruppenvertrag (v3.1.0):** Ist der Zähler Mitglied einer Gruppe mit
Gruppenvertrag, zeigt die Saldo-Karte den Gruppenvertrag mit dem Hinweis
„Dieser Zähler rechnet über den Gruppenvertrag „…“. Saldo und Abschläge gelten
für die ganze Gruppe.“ ([Meter-Topologie](../verstehen/13-meter-topologie.md#gruppenvertrag-v310)).

**Ladestrom-Nachweis (v3.1.0):** Bei einem Stromzähler mit der Rolle „Wallbox“
folgt die Karte **„Ladestrom-Nachweis (Dienstwagen)“** mit „Jahr“ (laufendes
und drei Vorjahre, vorgewählt das Vorjahr), „Preis“ („Vertragspreis mit
anteiligem Grundpreis“ oder „Strompreispauschale“), bei der Pauschale „Pauschale
je kWh (Cent)“, der Zeile „Geladen: … kWh · zu erstatten: …“, den Knöpfen
„CSV herunterladen“ und „PDF herunterladen“ und dem Hinweis „keine
Steuerberatung“. Ohne zahlenden Vertrag oder ohne Pauschale steht dort die
Meldung ([Ladestrom-Nachweis](../anleitungen/ladestrom-nachweis.md)).

**Wärmepumpe (v3.1.0):** Beim Stromzähler mit der Rolle „Wärmepumpe
(Heizstrom)“ und beim Heizwärme-Zähler mit der Rolle „Wärmemenge der
Wärmepumpe“ folgt die Karte **„Wärmepumpe {Jahr}“** mit ⓘ: „Jahresarbeitszahl“
(„aus … Monaten mit beiden Zählern“), „Heizperiode (Okt.–Apr.)“, „Wärme /
Strom“ in kWh und eine Tabelle je Monat mit Wärme, Strom und Arbeitszahl; darunter
die Werte des Feldtests zur Einordnung. Seit v3.10.0 zeigt ein Monat, in dem der
Sonnenstrom der Wärmepumpe in der Kaskade nicht gemessen ist, ≈ am Strom und
„–“ statt einer Arbeitszahl, mit einem Satz unter der Tabelle. Fehlt der Wärmezähler, die Verknüpfung
oder ein gemeinsamer Monat, sagt die Karte das
([Heizwärme §7](../verstehen/15-waerme.md#7-jahresarbeitszahl-der-wärmepumpe-v310)).

**Schaubilder (v3.2.0):** Unter der Saldo-Karte steht in jeder Stufe die
Karte **„Schaubilder“** mit denen, die zur Art passen (§1): bei einem
laufenden Vertrag „Wohin geht mein Geld?“ und „Vertrag auf einen Blick“
(nicht bei der Einspeisung), bei Heizarten — auch Heizöl und Pellets (§4) —
„Kälter oder mehr verbraucht?“ über die letzten zwölf Monate, bei beiden
PV-Arten „Energiefluss im Haus“, zuerst für das gewählte Jahr, umschaltbar auf
die Monate (§1). Passt keines, fehlt die Karte. Seit v3.9.0 nennt der
Energiefluss den erfassten Zeitraum, wenn er kein ganzes Jahr ist, setzt „≈“ vor
Mengen aus verteilten Monaten und sagt im Satz darunter, welche Reihe verteilt
oder welcher Monat widersprüchlich ist; die gemessene Einspeisung kappt er nicht
mehr ([PV](../verstehen/12-pv.md)).

**Ladevorgänge aus evcc (v3.2.0):** Bei einem Stromzähler mit der Rolle
„Wallbox“ folgt mit „Technik und Anbindungen zeigen“ *(v3.15.0; bis v3.14 ab der Stufe „Erfahren“)* die Karte **„Ladevorgänge aus evcc
{Jahr}“** für das gewählte Jahr. Ein Satz erklärt, dass evcc die Wallbox
steuert und die App nachrechnet. Mit Ladevorgängen steht dort „… Ladevorgänge,
… kWh, davon … aus der Sonne“, wenn evcc Preise liefert mit „· laut evcc …“,
und eine Tabelle mit Monat, Vorgänge, kWh, Sonne und „Preis (evcc)“; ohne
„Für {Jahr} sind noch keine Ladevorgänge aus evcc da.“ Darunter die Auswahl
**„Zählerstände“** — „vom Zähler der Wallbox (sonst aufsummiert)“, „aus der
geladenen Energie aufsummieren“ oder „keine (nur die Ladevorgänge)“ — und die
Knöpfe **„CSV aus evcc wählen …“** und, wenn unter Verbindungen → evcc
eine Adresse steht, **„Von evcc abrufen“**. Beides zeigt erst die Vorschau
„Ladevorgänge übernehmen?“: Zahl und Zeitraum der Vorgänge mit kWh, wie viele
Zählerstände dazukommen und wie viele vorhandene am selben Tag ersetzt
werden, ein noch laufender Vorgang, mehrere Ladepunkte in der Datei.
„Übernehmen“ schreibt, die Meldung nennt die Zahl der Vorgänge. Ohne Adresse
sagt die Karte, wo es in evcc die CSV-Datei gibt; „Anleitung“ führt zu
[Ladevorgänge aus evcc](../anleitungen/evcc.md).

**Was die Stufen zeigen (v3.2.0):** Einsteiger sehen Jahr und Zähler, die
Kacheln Verbrauch, Kosten, Abschläge und Tagesschnitt, Saldo-Karte,
Schaubilder, Verträge, den Monatschart und die Ablesungen, Zeiträume oder
Lieferungen. Ab „Erfahren“ kommen die CO₂-Kachel, der Umschalter
„Gemessen“/„Witterungsbereinigt“, die Monatstabelle, bei PV der Energiefluss
sowie die Karten „Rechnung prüfen“ und „Ladevorgänge aus evcc“ dazu, seit
v3.7.0 auch Ladestrom-Nachweis, Wärmepumpe und bei der PV-Erzeugung Speicher,
Amortisation und Hinweise (bis v3.6 Experte). Erst „Experte“ zeigt
Warmwasser-Wärme und CO₂-Preis im Brennstoff. Der Knopf „Zähler“ im Kopf der Ansicht führt nach
Haushalt → Zähler; die Seite steht seit v3.12.0 jeder Stufe offen (bis v3.11 ab Erfahren).

![Gas-Ansicht](../ui/screenshots/gas-view.png)

---

## 4. Verbrauchsansicht — lieferbasierte Arten (Heizöl/Pellets)

Statt Zählerständen: Tank-Karte und Lieferungstabelle (Datum, Menge, Preis,
Gesamt, Lieferant). Kein Vertrags-Bereich — die Tankrechnung ist die
Kostenbasis.

**Tankbuch (v2.10.0):** Die Tank-Karte zeigt Füllstand und den
**Bestandsverlauf** des gewählten Jahres — gerechnet durchgezogen, geschätzt
gestrichelt, bekannte Bestände als Punkte — und sagt darunter, bis wann aus
bekannten Beständen gerechnet ist. Hinweise erscheinen, wenn Stände nicht
zusammenpassen, der Tank rechnerisch leer ist oder noch keine Rechnung
möglich ist. Darunter die **Peilstände** mit „Peilstand erfassen" (Datum,
Stand, Notiz) und Löschen. Im Lieferdialog markiert **„Bis voll getankt"**
eine Lieferung als Stützstelle; die Tabelle zeigt sie mit „VOLL". Monate mit
geschätzten Tagen tragen in der Monatstabelle „≈"; die Spalte ct/kWh zeigt
den effektiven Preis. Bei Heizöl steht seit v3.1.0 darunter die Karte
„CO₂-Preis im Brennstoff“ wie in §3.

![Heizöl-Ansicht](../ui/screenshots/heizoel-view.png)

---

## 5. Analyse (Heizsignatur)

HGT-Korrelations-Streudiagramm mit den Kurven **aller fünf** Modelle
(linear, polynomial, robust, segmentiert, sigmoid) und ihrem R²-Vergleich,
Jahresvergleich (seit v3.6.0 im Abrechnungsjahr nach Perioden: Monate ab dem
ersten Monat des Abrechnungsjahrs, Vergleich der letzten zwei Perioden) und
Anomalien. Darüber stehen die Vertragserinnerungen in
drei Stufen; seit v2.9.0 nennen sie bei gepflegter Kündigungsfrist den
**Kündigungsstichtag** („Kündigung für … bis …, sonst läuft der Vertrag über
den … hinaus weiter"), sonst das Vertragsende.

Seit v2.8.0: Volle Punkte gehen in die Kurven ein, **hohle** sind eigene
Monate außerhalb des Fits (Teilmonat, zu wenig Heizgradtage oder Temperaturen),
**graue** liegen vor der Zäsur. Unter der Tabelle steht, dass R² die Anpassung
an die gezeigten Monate misst, keine Vorhersagegüte. Die Karte „Wirkung der
Maßnahme" sagt, ob der Unterschied vor/nach der Zäsur statistisch belegt ist,
mit 95-%-Bereich. Anomalien messen jeden Monat an seiner eigenen Erwartung
(Heizmodell bzw. derselbe Monat anderer Jahre). Bei Heizöl und Pellets steht
statt der Kurven ein Hinweis: Ihre Monatswerte sind nach Gradtagen verteilt.

Seit v3.1.0 gibt es „Wirkung der Maßnahme“ auch für **Strom, Wasser und PV**:
„vorher“, „nachher“ (je hochgerechnet „… pro Jahr“) und die „Veränderung“ in %
und je Jahr, mit dem Satz „Ohne Heizkurve: verglichen werden dieselben
Kalendermonate vor und nach der Zäsur (… Monate), hochgerechnet auf ein Jahr.
Das Wetter ist nicht bereinigt.“

**Jahresvergleich witterungsbereinigt (v3.15.0, GitHub #92):** <!-- doc-claim: years-adjusted (BillingYearAdjustedDocsTest) -->Bei
Zählern, die heizen, schaltet der Jahresvergleich ab der Stufe Erfahren zwischen *Gemessen* und *Witterungsbereinigt*
um. **Bereinigt zeigt er dieselben Werte wie die Spalte „bereinigt“ der Monatstabelle**, im Abrechnungsjahr die der
Perioden. Die Tabelle darunter mit den Unterschieden je Monat folgt der Wahl. Jahre ohne witterungsbereinigte Werte,
etwa **vor einer Zäsur**, fehlen dann; ein Satz unter dem Diagramm nennt sie. Ein Gaszähler nur für Warmwasser hat den
Umschalter nicht, bereinigt wäre dort gleich gemessen. Die Wahl gilt je Art, solange die Seite offen ist.<!-- /doc-claim -->

![Analyse](../ui/screenshots/analyse.png)

---

## 6. Prognose

### Prognose-Werkstatt (v3.6.0, seit v3.15.0 in drei Stufen)

Oben auf der Seite steht die **Werkstatt in drei Stufen** „Was können wir sparen?“: **Heute**, **Sofort sparen**,
**Investieren**, als Treppe mit dem Betrag im Monat je Stufe. Darüber die Schalter **Winter**, **Wohnen** und
**Ansicht** (Einfach, Experte); die Werkstatt steht in jeder Stufe der App. Gerechnet wird auf dem Server, die Seite
rechnet nichts nach; der **Bericht als PDF** trägt dieselben Zahlen. Im Kopf der Seite führt **Anleitung** zu
[Was wäre wenn? Die Prognose-Werkstatt](../anleitungen/was-waere-wenn.md) mit Rechenweg und Grenzen.

Bis v3.15.0 stand darunter die **Werkstatt je Zähler** (Regler, Beispielszenarien, Speichern und Vergleichen, Bild,
CSV, Rangliste, Optimierung) mit dem Einstieg „Was überlegst du?“. Beide sind mit v3.15.0 entfallen, jeder Hebel hat
in den drei Stufen einen Platz. Gespeicherte Szenarien hängt der Jahresbericht weiter an.
Alte Adressen führen weiter: `#/forecast/print` auf die Seite Prognose, `?preset=cold_winter` und `?preset=mild_winter`
auf den Schalter Winter.
Die Übersicht lädt mit der Karte **„Was wäre wenn?“** in die Werkstatt ein. In der öffentlichen Demo sind der Start
und die Wahl der Stufen vorgerechnet; eigene Werte rechnet erst die eigene Installation.

### Prognose im Detail

Unter der Werkstatt je Zähler (Kopf „Je Zähler“ mit Art und Zähler), aufklappbar („Prognose im Detail“, der
Zustand bleibt je Gerät): die bisherige Ansicht.

Modellauswahl (alle fünf), 12-Monats-Prognose als R²-gewichteter Blend
aus Regression und Saisonprofil, Kostenprognose mit Saldo offener
Verträge.

Seit v2.8.0 mit **Unsicherheitsband** (Bereich, in dem der Verbrauch in 80 %
der Jahre liegt) und einer Zeile zum Jahr („in 80 % der Jahre zwischen … und
…"). Darunter die Quelle der Heizgradtage (Klimanormal am Standort oder eigene
Historie) und Hinweise bei kurzer Historie. Die Spalte „Methode" sagt je
Monat, wie gerechnet wurde; Monate nach Vertragsende, in denen der letzte
Vertrag als Annahme weiterläuft, tragen ein Sternchen.

Seit v2.13.0 steht der Modellname in der Sprache der Oberfläche, die
Saldo-Spalte aus Kundensicht (+ Guthaben, − Nachzahlung) mit ⓘ. Modell und
Horizont sind aus den Einstellungen vorbelegt.

**CO₂-Preis-Szenario (v3.1.0):** Neben den Was-wäre-wenn-Feldern steht
**„CO₂-Preis ab 2028 (€/t)“** mit ⓘ — leer = aus, vorbelegt aus Einstellungen
→ Experte → „CO₂-Preis“. Mit einem Wert schreibt die Seite unter die Prognose
etwa „Mit 150 €/t CO₂ ab 2028: +1,83 ct/kWh, in den nächsten 12 Monaten …
mehr (mit Umsatzsteuer).“ Die Prognose selbst ändert sich nicht. Das Startjahr
kommt aus „Szenario ab Jahr“ derselben Einstellungen; erreicht die Prognose es
nicht, fehlt die Zeile. Für Gas, Heizöl und Heizwärme mit Gas oder Heizöl als
Energieträger ([CO₂-Preis im Brennstoff](../verstehen/16-co2-preis.md#6-wo-du-ihn-siehst)).

![Prognose-Werkstatt in drei Stufen](../ui/screenshots/prognose.png)

### Flexibilität bewerten (v3.3.0, unter Auswertungen)

Die Seite **„Flexibilität bewerten“** (`#/flexibility?year=…`, seit v3.6.0
für alle Stufen, bis v3.5.0 nur Experte) beantwortet: Wann lohnt es sich, Strom
zu verbrauchen, was kann Verschieben bringen — und was hat es gebracht? Sie
rechnet mit Verbrauch, Erzeugung und Börsenpreis je Viertelstunde, alle Zahlen
auf dem Server — gesteuert wird woanders (evcc, Home Assistant, der Speicher
selbst). Der Einleitungstext sagt das und verlinkt die **Anleitung**
([Flexibilität bewerten](../anleitungen/flexibilitaet.md)); Daten liefert
`GET /api/flexibility` samt `insights` ([API](api.md#flexibilität-bewerten-v330)).

- **Kopf:** die Auswahl **„Jahr“** (das laufende und die drei Jahre davor,
  vorbelegt das Vorjahr; ein Jahr in der Adresse gilt von 2018 bis heute) und
  der Knopf **„Börsenpreise {Jahr} von SMARD laden“**. Er holt die Preise je
  Viertelstunde — nur auf Knopfdruck —, meldet „Börsenpreise {Jahr} geladen:
  … Viertelstunden.“ und baut die Seite neu auf.
- **Einladung „Was die Seite noch zeigen kann“** (v3.6.0) statt Hinweisen: je
  fehlendem Baustein ein Satz, was er bringt — Börsenpreise je Viertelstunde
  (mit dem Knopf zum Laden), Verbrauch je Viertelstunde, Wallbox oder
  Wärmepumpe mit eigenem Zähler, Erzeugung und Einspeisung je Viertelstunde
  (nur mit PV-Zählern), dynamischer Tarif oder Modul 3; darunter der Link „Schritt
  für Schritt in der Anleitung“.
- **Ergebniskarte „Dein Hebel {Jahr}“** (v3.6.0, alle Stufen): große Zahl,
  „So viel kannst du mit deinem Tarif im Jahr sparen, wenn du Verbrauch in
  günstige und sonnige Stunden verschiebst.“ (ohne Hebel mit dem eigenen
  Vertrag der Satz zum dynamischen Tarif), bis zu drei Angaben (größter Hebel,
  „Mit dynamischem Tarif: bis zu …“, „Sonnenstrom selbst genutzt“, „Modul 3
  schon gespart“), Quelle, „Beträge inkl. USt“ und Stand; Knopf **„Als Bild
  speichern“** (PNG, 1200 × 630, im Browser gezeichnet). Dieselbe Zahl zeigt
  seit v3.6.0 die Kachel „Dein Hebel“ der [Übersicht](#1-übersicht-dashboard).
- **„Was du tun kannst“** (alle Stufen): je Gerät ein Handlungssatz mit
  Zeitfenster des laufenden Halbjahrs und Betrag, etwa „Lass die Wärmepumpe
  mehr im Niedrigtarif laufen, 00:00–06:00 Uhr: bis zu 40 € im Jahr.“, mit den
  Schildern „mit deinem Tarif“ bzw. „mit dynamischem Tarif“ und „Beispielwert“,
  beim Auto „Steckzeiten aus evcc“ oder „ganzer Ladetag (Beispielwert)“,
  darunter klein das Fenster des anderen Halbjahrs.
- **„Wann Strom günstig ist“** (Ampel): Wahl „Winterhalbjahr · Sommerhalbjahr
  · Ganzes Jahr“; **„Ein typischer Tag“** (alle Stufen) als Band aus 24
  Stunden — grün mit Häkchen günstig, gelb mit Warndreieck mittel, rot mit Kreuz teuer, eine Sonne bei kräftiger Sonne,
  je Stunde ein Satz für Screenreader —, der Satz „Am günstigsten: … Am
  teuersten: …“ und die Spanne; **„Die Woche“** (ab Erfahren) als Tabelle 7 × 24.
  Satz darüber und Spanne nennen die ct-Werte „Börsenanteil netto, ohne USt“.
  Ohne Börsenpreise färben die Zeitfenster für Modul 3 die Ampel.
- **„Beste Zeitfenster der Woche“** (ab Erfahren, Schild **„netto, ohne
  USt“**): Zeitfenster, „Ø Börsenpreis (netto)“, „gegen das Mittel“, Sonne.
- **„Sonnenstrom selbst nutzen“** (ab Erfahren, mit Erzeugung und Einspeisung
  je Viertelstunde): selbst genutzt, eingespeist, wie viel mehr ginge, mit
  Balken.
- **„Dein Hebel“** (ab Erfahren): Tabelle Gerät, Preissignal, verschoben, im
  Jahr — größter zuerst, Beispielwerte gekennzeichnet, beim Auto die Grundlage
  der Ladefenster; darunter die Summe (größter Hebel je Gerät, davon mit deinem
  Tarif, inkl. USt), die Beispielwerte, ein Satz zum Auto („Auto: Verschoben
  wird nur, solange es angesteckt ist — Steckzeiten aus … Ladevorgängen von
  evcc.“ oder die Annahme „ganzer Ladetag“) und „Obergrenze: …“ mit dem Satz
  der Umsatzsteuer.
- **„Nachgerechnet: was das Verschieben gebracht hat“** (ab Experte) mit den
  folgenden Karten; der Satz darunter sagt seit v3.6.0, dass Beträge und
  ct-Werte zum Börsenpreis der Börsenanteil netto, ohne USt sind (Modul 3 mit
  den Beträgen am Vertrag).
- **Je Stromzähler eine Karte** (nur mit Preisen), Wärmepumpe und Wallbox
  zuerst mit der Marke **„steuerbar“**, jede mit dem Schild **„netto, ohne
  USt“**. Kennzahlen: „Verbrauch mit Preis“,
  „In günstigen Viertelstunden“ (Anteil), „Bei negativem Preis“, „Eigener Ø /
  Börse Ø (netto)“, **„Profilfaktor“** mit ⓘ und „Vorteil (Börsenanteil,
  netto)“. Darunter
  ein Satz, etwa „Günstiger als der Durchschnitt: 17,78 € gespart beim
  Börsenanteil ohne USt (Profilfaktor 0,95).“ oder „Teurer als der Durchschnitt: … — es
  wird eher zu teuren Zeiten verbraucht.“ Aufklappbar **„Je Monat“**: Monat,
  kWh, günstig, negativ, eigener Ø, Börse Ø, Vorteil, Abdeckung. Ohne
  gemeinsame Viertelstunde steht „Keine Viertelstunde mit Verbrauch und
  Börsenpreis.“
- **„Speicher nach Börsenpreis“** (Schild **„netto, ohne USt“**) — mit Reihen
  für Laden und Entladen des Speichers (PV-Erzeugung): „Geladen · Ø Preis“,
  „Entladen · Ø Preis“ und „Wert der Verschiebung (netto)“ samt Erklärung.
- **„§ 14a Modul 3 — {Zähler}“** mit ⓘ — für jeden Zähler, dessen Vertrag
  Zeitfenster trägt (§12), auch ohne Börsenpreise: „Im Niedrigtarif“, „Im
  Hochtarif“, „Im Standardtarif“ (kWh) und „Ersparnis gegen Standard“, darunter
  der Hinweis, dass es zeitvariable Netzentgelte nur zusätzlich zu Modul 1 und
  mit intelligentem Messsystem gibt.
- **„Viertelstundenreihen“** — die Liste aller Reihen: Reihe („Börsenpreise
  DE-LU“ bzw. Verbrauchsart · Zähler-ID), Jahr, Abdeckung, Quelle („Datei“,
  „Home Assistant“, „SMARD“) und **„Reihe löschen“** mit der Rückfrage „Diese
  Reihe löschen? Zählerstände und Tageswerte bleiben.“

Mit Preisen steht unten die Quelle „Börsenpreise: Bundesnetzagentur |
SMARD.de (CC BY 4.0)“. Das ⓘ am Profilfaktor erklärt: „Dein Börsenpreis je kWh
(nach Verbrauch gewichtet) geteilt durch das Börsenmittel. Unter 1: Du
verbrauchst eher, wenn Strom billig ist; über 1: eher, wenn er teuer ist.“ Der
Begriff steht auch im Glossar der Hilfe. Zum Ausprobieren: der
Beispielhaushalt „Eigenheim mit Wärmepumpe und PV“ mit dem Jahr 2025. Im
Jahresbericht gibt es dieselben Zahlen als Seite „Flexibilität“ (Option im
Dialog, `flex=1`).

### Jahresbericht (seit v2.11.0 unter Auswertungen)

Ein Jahr auf einen Blick. Seit v3.6.0 bietet der Dialog den Anhang
**„Abrechnungsjahre“**: je Art mit Rechnungsprüfung die Perioden, die im
Berichtsjahr enden (Periode, Grundlage, Menge, Kosten, Abschläge, Saldo), im
PDF und in der Druckansicht (`billing=1`). Die übrigen Seiten bleiben beim
Kalenderjahr, sonst passten die Summen über alle Arten nicht zusammen.
Bis v2.10 stand der Bericht in den Einstellungen.
Seit v3.4.0 („Jahresbericht für alle“) ist er für Leser ohne
Technikhintergrund aufgebaut: das Wichtigste mit Ampeln und den drei
wichtigsten Aufgaben, was sich gelohnt hat, was zu tun ist, Fristen, Geld, je
Verbrauchsart eine Seite, Themenseiten nur mit Daten, ein kleines Wörterbuch —
Aufbau, Ampeln und Regeln in [Jahresbericht lesen](../anleitungen/jahresbericht-lesen.md).

**Druckansicht (v3.1.0)** ist der Hauptknopf: **Druckansicht öffnen** zeigt
den Bericht des gewählten Jahres als Seite in der App (`#/report/print?year=…`)
— in der Sprache dieses Geräts, Zahlen, Daten und Beträge so geschrieben wie
in der übrigen Oberfläche, die Diagramme als Vektorgrafik. **Drucken / als PDF
sichern** öffnet den Druckdialog des Browsers; beim Drucken blendet die Seite
Seitenleiste, Kopfleiste, Tabs und Knöpfe aus und setzt A4. Am iPhone geht
das über Teilen → Drucken; dort lässt sich der Bericht auch als PDF sichern.
Daten liefert `GET /api/reports/yearly`. Seit v3.4.0 zeigt die Druckansicht
dasselbe Modell wie das PDF (`model`): alle Sätze, die Schaubilder aus der
App (Geld, Energiefluss, „Kälter oder mehr verbraucht?“, Vertrags-Zeitstrahl)
und schlichte Balken; das Häkchen **„Mit Anhang ‚Zahlen im Detail‘“** blendet die
Monatstabellen ein (`#/report/print?year=…&detail=1`). Sie ist die
barrierefreie Fassung: echte Überschriften, Tabellen mit Kopfzeilen, jede
Grafik mit ihrer Aussage als Text.

Darunter steht die **PDF-Datei** wie bisher: **Im Browser öffnen** zeigt das
PDF in einem neuen Tab (`yearly.pdf?inline=1`) — in der Home-Bildschirm-App
auf dem iPhone kam ein Download oft nicht an —, **Jahresbericht
herunterladen** speichert es. Seit v3.4.0 trägt der Link die Sprache dieses
Geräts (`lang`); der Hinweis sagt: „Das PDF entsteht in der Sprache dieses
Geräts (…), ebenso die Druckansicht.“ Die
eingebauten PDF-Schriften kennen nur westeuropäische Zeichen (CP1252); seit
v3.1.0 wird „CO₂“ dort zu „CO2“ statt zu „CO“. Für eine Sprache, die das PDF
nicht setzen kann, entfällt der Block, und die Druckansicht bleibt.

![Druckansicht des Jahresberichts](../ui/screenshots/jahresbericht.png)

---

## 7. Kosten & Verträge

### Verträge & Abschläge (v2.11.0)

Je Verbrauchsart und Zähler der laufende Vertrag:

- Anbieter, Tarif und Laufzeit bzw. „verlängert sich"
- **Kündigen bis** mit den verbleibenden Tagen, ab sechs Wochen vorher
  hervorgehoben; eine verpasste Frist in Rot. Seit v3.4.0 steht bei einem
  lückenlosen Folgevertrag stattdessen **„Folgevertrag … ab …“** (grün), bei
  einer Lücke daneben „Folgevertrag erst ab …: n Tage Lücke“
- *(v3.4.0)* **„Verlauf (n)“**, sobald es zum Vertrag Einträge gibt: was
  erledigt wurde (Kündigung, Folgevertrag …), wann und von wem
- der Abschlag je Monat
- was zur Abrechnung zu erwarten ist: Guthaben (grün) oder Nachzahlung
  (rot)
- *(v3.9.0)* Zähler einer Gruppe, die über einen **Gruppenvertrag** rechnen
  (etwa HT und NT einer Wärmepumpe), stehen zusammen in einer Zeile mit diesem
  Vertrag und dem Satz „Über die Gruppe „…“: Saldo und Abschläge gelten für die
  ganze Gruppe.“ Der Saldo steht einmal; bis dahin stand an jedem Mitglied
  „Kein laufender Vertrag erfasst. Vertrag anlegen“.

„Verträge verwalten“ führt zur Vertragsliste der Verbrauchsart. Die Zahlen
kommen aus derselben Rechnung wie die Saldo-Karte der Verbrauchsart. Heizöl
und Pellets fehlen seit v2.13.0 in der Liste — ihre Kosten stehen an den
Lieferungen, der Link „Vertrag anlegen“ führte auf eine Seite ohne Verträge.

![Verträge & Abschläge](../ui/screenshots/navigation-mac.png)

![Kosten → Frühere Verträge](../ui/screenshots/fruehere-vertraege.png)

### Rechnung prüfen

Bis v2.10 stand die Rechnungsprüfung am Ende der Gas-Seite, seit v2.11.0 ist
sie eine Seite (`#/bill-check`), seit **v3.1.0** für **Gas, Strom, Wasser und
Fernwärme**. Oben die Auswahl **„Verbrauchsart“** (bei mehreren) und
**„Zähler“** (bei mehreren), darunter „Von“, **„Bis einschließlich“** und
**„Nachrechnen“**.

**Gleich gerechnet, auf beiden Wegen (v3.4.0):** Die Seite rechnet beim
Öffnen sofort — über **Kosten → Rechnung prüfen** genauso wie über den Knopf
auf der Seite der Verbrauchsart. Vorbelegt ist seit v3.6.0 die jüngste
abgeschlossene Abrechnungsperiode wie im Abrechnungsjahr — aus den erfassten
Rechnungen, sonst nach dem Stichtag der Art; gibt es keine, wie bisher die
letzte abgeschlossene nach dem Stichtag (Haushalt →
Verbrauchsarten, Standard 1. Januar = Vorjahr). Rechnet der Versorger in einem
anderen Rhythmus ab als der Stichtag, liegt der Vorschlag so nicht mehr quer
zu den Rechnungen. Darunter steht das als Hinweis. Mit Schmutzwasser nach eigenem
Zähler oder abzüglich Gartenzähler rechnet die Tabelle seit v3.6.0 auch das
Schmutzwasser nach (vorher fehlte es, und damit auch in den Kosten der
Abrechnungsjahre).
Ein Wechsel von Verbrauchsart oder Zähler behält den Zeitraum und rechnet neu;
Art, Zähler und Zeitraum stehen in der Adresse
(`?utility=…&meter=…&from=…&until=…`, `until` einschließlich), ohne neuen
Eintrag im Verlauf. Ältere Verweise mit `to` (ausschließlich) gelten weiter.
Bis v3.3 rechnete die Seite nur mit einem Zeitraum in der Adresse: Über
Kosten blieb das Ergebnis leer, und direkt unter der Auswahl stand das
Formular „Laut Rechnung“ mit einem zweiten, anders gemeinten Zeitraum
(„Bis (ausschließlich)“ oben, „Bis einschließlich“ dort).

Die Tabelle schneidet den Zeitraum wie die Versorgerrechnung: bei Gas an jeder
Ablesung und jedem Brennwertwechsel (m³ × Zustandszahl × Brennwert = kWh), bei
den anderen Arten an jeder Ablesung und jedem Preis- oder Vertragsstichtag
(Grenze „Preiswechsel“). Je Abschnitt Zeitraum, Stand alt und neu mit
Ableseart, Tage, Grenze, Menge und seit v3.1.0 **Preis**, **Verbrauchskosten**
und **Feste Kosten**; darunter „Nachgerechnet: …“ (abzüglich eines Bonus) und
die Legende der Ablesearten.

**Laut Rechnung (v3.1.0):** Seit v3.4.0 steht sie eingeklappt unter dem
Ergebnis als **„Rechnung des Versorgers erfassen (optional)“**, mit der Zahl
der erfassten Rechnungen („· 2 erfasst“). Sie übernimmt den Zeitraum von oben
(„Zeitraum wie oben: … bis einschließlich …“) und nimmt die Werte der
Versorgerrechnung auf — Rechnungsdatum, Verbrauch
laut Rechnung (kWh bzw. m³), Rechnungsbetrag (brutto), gezahlte Abschläge,
Nachzahlung/Guthaben (positiv = Nachzahlung; leer = Betrag − Abschläge),
**„Weitere Posten“** (Umlagen, Gebühren, Gutschriften mit „Posten
hinzufügen“), bei Gas „Emissionen (kg CO₂)“ und „CO₂-Kosten laut Rechnung“
und „Rechnung anhängen (PDF oder Foto)“. **„Rechnung speichern“** legt sie an
und vergleicht sofort. Die Liste darunter zeigt je Rechnung Zeitraum, Menge,
Betrag und Nachzahlung/Guthaben, je Beleg ein Dokument-Symbol, **„Vergleichen“**, **„Als
Sonderzahlung buchen“** (danach die Marke „gebucht“) und **„Löschen“**. Der Vergleich
stellt Nachgerechnet, Laut Rechnung und Abweichung für Menge, Betrag und
Abschläge nebeneinander, mit dem Urteil **„passt“** oder **„prüfen“** und den
möglichen Gründen ([Jahresabrechnung](../anleitungen/jahresabrechnung.md#7-laut-rechnung-erfassen-vergleichen-buchen)).

**Rechnung bearbeiten (v3.2.0):** Jede Zeile der Liste trägt vor **„Löschen“** ein
**„Bearbeiten“** (Stift). Es füllt die Karte „Laut Rechnung“ mit den Werten dieser
Rechnung — Rechnungsdatum, Menge, Betrag, Abschläge,
Nachzahlung/Guthaben, weitere Posten, bei Gas die CO₂-Angaben und die
angehängten Belege; ihren Zeitraum setzt es seit v3.4.0 oben ein und rechnet
ihn nach — und sagt über den Knöpfen „Du bearbeitest die Rechnung
vom … bis ….“ Ist sie schon gebucht, folgt „Sie ist schon als Sonderzahlung gebucht –
die Buchung im Vertrag ändert sich nicht mit.“ Der Knopf heißt dann
**„Änderungen speichern“** (Meldung „Rechnung geändert“, danach der
Vergleich), daneben steht **„Abbrechen“**. Bis v3.1 ließ sich eine Rechnung
nur löschen und neu anlegen; die Schnittstelle (`PATCH
/api/utility/{utility}/bills/{id}`) gab es schon. Die Seite gehört zur Stufe
„Erfahren“.

**Hinweise zu deinen Rechten (v3.11.0, Deutschland):** Unter „Vergleichen“
stehen die Hinweise zur gewählten Rechnung: Titel, Text, bei einer Frist
„Frist: …“, die Fußzeile „Hinweis, keine Rechtsberatung“ mit den Normen als Link
und, wo es passt, **„Brief entwerfen“**. In der Liste der Rechnungen steht etwa
„2 Hinweise zu deinen Rechten“ mit Waage. Hier erscheinen auch ältere Hinweise, die
nicht mehr unter „Zu tun“ kommen. Das Formular „Laut Rechnung“ hat dafür
„Erhalten am“, „Rechnungsnummer“, „Laut Rechnung geschätzt“ (Anfangs- oder
Endstand), je Posten „Art“, netto oder brutto und Steuersatz, bei Wasser
„Gebührenbescheid“ mit Datum, Zustellung, Rechtsbehelf und Aktenzeichen
([Jahresabrechnung](../anleitungen/jahresabrechnung.md#7-laut-rechnung-erfassen-vergleichen-buchen),
[Deine Rechte als Kunde](../verstehen/17-rechte.md)).

### Wechsel prüfen (Tarifvergleich)

Beantwortet die Frage, um die es im Energietracker geht: **Soll ich wechseln?**
Die Ansicht ist in zwei Blöcke geteilt, und die Reihenfolge ist Absicht.

#### Wechselentscheidung

Oben steht der **erwartete Jahresverbrauch** aus der Prognose — genau die Zahl,
die CHECK24, Verivox und andere Vergleichsportale als Eingabe verlangen. Sie
lässt sich mit einem Klick kopieren. Der Ablauf ist damit: Zahl mitnehmen,
draußen suchen, das gefundene Angebot mit **„+ Angebot erfassen"** eintragen
(technisch ein Schattenvertrag).

Eine Anbindung an Vergleichsportale gibt es bewusst nicht. Die Anwendung holt
keine Tarife von außen; der Nutzer trägt ein, was er gefunden hat. Wo das
eingestellte Land einen amtlichen Tarifvergleich hat (Österreich, Frankreich,
Italien, Spanien, Portugal), verlinkt die Ansicht ihn seit v3.1.0 unter dem
Jahresverbrauch: „Amtlicher Tarifvergleich (Österreich)“ mit dem Pfeil für eine fremde Seite, ein Link, kein
Abruf ([Länderprofile §8](../verstehen/14-laenderprofile.md#8-so-heißt-das-auf-deiner-rechnung)).

Daneben steht der **Wechseltermin**. Er ergibt sich aus Vertragsende und
Kündigungsfrist; die Frist wird mit Restlaufzeit angezeigt und farblich
hervorgehoben, sobald es eng wird — sie ist das, was im Alltag verpasst wird.
Wer ein anderes Szenario durchrechnen will, setzt das Datum von Hand.

**Gruppen (v3.1.0):** Die Auswahl der Zähler führt zusätzlich „Gruppe: …“ für
jede Zählergruppe mit Gruppenvertrag. Prognose und Rangliste rechnen dann mit
dem Verbrauch der ganzen Gruppe, bei Arbeitspreisen je Zählwerk mit einem
Mischpreis; ein Angebot, das hier entsteht, gilt für die Gruppe. Die Karte
„Für den Wechsel bereithalten“ entfällt für Gruppen — sie gilt je Zähler.

Maßgeblich ist dabei nicht der heute laufende Vertrag allein, sondern die
**Bindungskette**: Ist der Anschlussvertrag bereits abgeschlossen, ist der
Wechsel für die nächste Periode vollzogen, und der Termin richtet sich nach
dessen Ende. Die Ansicht weist einen solchen Anschluss ausdrücklich aus. Auch
die Vergleichsbasis folgt der Kette — jeder Monat rechnet mit dem Tarif, der
dann gilt, nicht mit dem des auslaufenden Vertrags. Eine Lücke von mehr als
einem Tag beendet die Kette; danach ist man frei.

Kündigungsfrist, Mindestlaufzeit und Preisgarantie werden **am Vertrag**
gepflegt (Vertragsverwaltung der jeweiligen Verbrauchsart). Ohne sie kann der
Vergleich keinen Termin errechnen und nicht vor einer ablaufenden Frist warnen.

**Für den Wechsel bereithalten (v3.1.0):** Eine Karte mit den Angaben, die der
neue Anbieter abfragt — **Marktlokations-ID**, **Zählernummer** (Seriennummer
des eingebauten Geräts) und **„Letzter Zählerstand ({Datum})“** — und dem Knopf
**„Angaben kopieren“**. Was fehlt, entfällt; ohne jede Angabe entfällt die
Karte. Die MaLo-ID trägst du im Zählerdialog ein (§12).

**Preiserhöhung (v3.1.0, seit v3.11.0 „Rechte“):** Steht im laufenden Strom-
oder Gasvertrag eine künftige Preiserhöhung, meldet die App in Deutschland die
Empfehlung „Rechte · Preisänderung: Sonderkündigung“ mit der Regel nach
Versorgungsart (Sondervertrag § 41 Abs. 5 EnWG, Grundversorgung § 5 Abs. 3
StromGVV bzw. GasGVV), dem Termin am Tag vor der Änderung (nennt das Schreiben
ein früheres Datum, das frühere; der Text nennt beide) und dem Knopf „Brief
entwerfen“. Ohne „Schreiben vom“ am Preis ist der Hinweis eine Frage (es kann
ein vereinbarter Stufenpreis sein); eine reine Änderung der Umsatzsteuer und
Fernwärme melden keine Sonderkündigung. Unter „Zu tun“ steht der Termin
14 Tage vorher; ausgeblendet bleibt er im Kalender. Am Tag der Erhöhung selbst
steht weiter „{Art}: Preiserhöhung ({Anbieter})“ im Kalender.

**Abschlag deutlich zu hoch (v3.11.0, „Rechte“):** Bei Strom, Gas und Fernwärme
vergleicht die App in Deutschland die nächste Abschlagsrate mit dem Betrag, der
sich aus dem Verbrauch des zuletzt abgerechneten Zeitraums (erfasste Jahres- oder
Schlussrechnung, sonst die letzte abgeschlossene Abrechnungsperiode aus deinen
Ablesungen ohne verteilte Monate) und den Preisen am nächsten Fälligkeitstag
ergibt: Menge auf 365 Tage × Arbeitspreis + 12 × feste Kosten im Monat, geteilt
durch die Raten im Jahr. Liegt die Rate mehr als 20 % und mindestens 10 € darüber
und hält auch die Prognose sie für so viel zu hoch, kommt die Empfehlung
„Rechte · Abschlag deutlich zu hoch“ mit der Norm nach Versorgungsart (§ 13
StromGVV bzw. GasGVV, § 41b Abs. 3 EnWG, § 25 AVBFernwärmeV) und dem Brief
„Antrag auf Abschlagsanpassung“. Kein Hinweis ohne abgerechneten Zeitraum, kurz
vor der Abrechnung (weniger als drei Raten offen), bei unsicherer Prognose, für
Gruppenverträge und für Wasser.

Die Rangliste zeigt je Angebot:

| Spalte | Bedeutung |
|---|---|
| **1. Jahr** | Kosten der ersten zwölf Monate, Neukundenbonus bereits abgezogen |
| **ab 2. Jahr** | die dauerhaften Kosten: die **Monate 13 bis 24** nach dem Wechsel mit den Preisen, die dann gelten, ohne einmalige Boni *(v3.12.0; bis v3.11 dasselbe Jahr wie „1. Jahr“ ohne Bonus)* |
| **Differenz** | gegen den fortgeschriebenen Bestandsvertrag |
| **Lohnt sich** | der Jahresverbrauch, bei dem Angebot und Bestandsvertrag gleich viel kosten: **„ab 900“** = darüber günstiger, **„bis 600“** = nur darunter günstiger, darüber teurer *(v3.12.0; bis dahin stand jede Menge unter „Lohnt ab“)* |

Seit v2.13.0 steht diese Erklärung unter der Rangliste statt nur im Tooltip
der Spaltenköpfe; „Lohnt sich“ trägt ein ⓘ.

Die Kosten enthalten *(v3.15.1)* bei deinem Vertrag und beim Angebot **alle festen
Kosten**: Grundpreis, bei Fernwärme Leistungs- und Messpreis, abzüglich der
Netzentgelt-Reduzierung nach § 14a Modul 1. Nennt ein Angebot keinen Leistungs-
oder Messpreis, gelten die heutigen; Modul 1 gilt bei jedem Lieferanten weiter. Mit
Modul 1 liegen beide Beträge deshalb um die Reduzierung unter dem, was ein Portal
zeigt; die Differenz ist dieselbe.

<!-- doc-claim: tariff-switch-year-two -->
**Sortiert wird nach „ab 2. Jahr“.** Ein Lockangebot, das nur im ersten Jahr
billig ist, gewinnt die Rangfolge damit nicht — weder mit einem Bonus noch mit
einer **Preisstaffel**, die erst ab dem 13. Monat teurer wird. Beispiel
(erfunden): 20 ct im ersten Jahr, 34 ct ab dem zweiten, 10 € im Monat, bei
6.000 kWh: „1. Jahr“ 1.320 €, „ab 2. Jahr“ 2.160 €. Die Jahr-1-Zahl steht
trotzdem daneben, um sie mit der Portalanzeige abzugleichen. „Lohnt sich“ und die
Spanne für ±10 % rechnen ebenfalls mit dem zweiten Jahr; dieses Angebot lohnt sich
nur **bis 600 kWh** (34 ct gegen 30 ct, aber 10 € gegen 12 € im Monat), bei
6.000 kWh ist es das teurere.

Die Spalte **Lohnt sich** ist die ehrlichste Antwort auf eine unsichere Prognose.
Statt eine Ersparnis auf den Euro genau zu behaupten, nennt sie die Menge, ab
der die Rangfolge kippt: Liegt sie weit vom erwarteten Verbrauch weg, trägt die
Entscheidung auch dann, wenn die Prognose danebenliegt. Ergänzend steht unter
den Jahreskosten eine Spanne für ±10 % Verbrauch.

Das Diagramm legt die Angebote als Kostenverlauf **über** den Bestandsvertrag.
Monatlich statt als Jahressumme, weil man erst daran sieht, wo die Differenz
herkommt — bei Gas entsteht sie fast vollständig im Winter. Monate jenseits der
**Preisgarantie** werden gestrichelt gezeichnet: Dort ist der Preis eine
Annahme, keine Zusage.

Gerechnet wird über zwölf Monate ab Wechseltermin, saisonal gewichtet. Ein
Wechsel zum 1. Juli deckt damit trotzdem einen vollen Winter ab; eine
Zwölftelrechnung würde hier danebenliegen.

#### Rückblick auf echte Monate

Darunter, eingeklappt: dieselben Tarife auf den **tatsächlich gemessenen**
Verbrauch gelegt — „Was hätte Tarif X gekostet?". Das ist der Beleg. Wer sieht,
dass die Rechnung auf echten Daten aufgeht, glaubt auch der Prognose.

Echte Verträge beziehen sich auf **genau die Tage, die sie abdecken** —
das, was die Rechnung gebucht hat; Verträge mit kürzerer Laufzeit tragen ihre
Monatszahl als Marke und zusätzlich eine Hochrechnung auf die volle Periode.
**Schattenverträge gelten als Preisblatt für den ganzen Zeitraum** (seit
v2.9.0): Ein Angebot, das nur von April bis September eingetragen ist, sah
bisher billiger aus als dasselbe Angebot fürs ganze Jahr, weil ihm der Winter
fehlte. Der **Unterschied** zählt *(v3.15.1)* nur Monate, die **ganz abgerechnet**
sind; Kosten und Verbrauch gelten weiter für den ganzen Zeitraum. Sind es weniger
Monate, steht darunter „verglichen über {N} ganz abgerechnete Monate“. Bis v3.15.0
zählte ein Monat ohne Vertrag als 0 € Rechnung, und jedes Angebot sah zu teuer aus.

Die Spalte **ct/Einheit** trägt die Vollkosten je kWh bzw. m³ — Arbeitspreis,
Grundpreis und Boni zusammen. Sie ist die einzige Größe, die von der Laufzeit
unabhängig ist, und damit der Maßstab für die Rangfolge. Verglichen werden
reine Tarifkosten; Abschläge und Sonderzahlungen sind Zahlungsströme gegen den
Saldo und bleiben außen vor (sie stehen in der Verbrauchsansicht). Beides
steht seit v2.13.0 unter der Tabelle.

Die Jahresauswahl bietet seit v2.12.0 nur Jahre mit Verbrauchsdaten an (bis
v2.11 fest die letzten sieben Jahre); Monate stehen in der Schreibweise der
Sprache („Jan. 2027"). Ein Jahr ohne Tarifzeilen zeigt einen Hinweis, statt
den Rückblick samt Auswahl auszublenden.

#### Angebote pflegen

Ein Angebot wird mit den Feldern erfasst, die auf einem Portalergebnis
tatsächlich stehen: Arbeitspreis, Grundpreis, **Neukundenbonus als Betrag**
(nicht als Gutschriftsdatum — das kennt beim Anlegen niemand), Preisgarantie
und Kündigungsfrist. Als Startdatum ist der errechnete Wechseltermin
vorbelegt.

**Dynamischer Tarif (v3.1.0, Strom):** Das Angebotsformular hat das Häkchen
**„Dynamischer Tarif (Börsenpreis)“** (bis v3.14 „… je Monat“; seit v3.15.0 ab „Erfahren“, mit dem Feld „Messsystem: Mehrkosten je Jahr“). Mit ihm entfällt der
Arbeitspreis; stattdessen stehen dort „Aufschlag je kWh“ (mit dem Hinweis,
was dazugehört) und „Umsatzsteuer auf den Börsenpreis (%)“, vorbelegt mit 19.
In Rangliste und Rückblick steht unter einem solchen Angebot „Börsenpreis als
Monatsmittel — als verteile sich dein Verbrauch gleichmäßig über den Tag;
Abendverbrauch ist meist teurer.“ und, wenn nötig, für wie viele Monate der
Vorjahresmonat angenommen wurde. Fehlen die Börsenpreise, erscheint statt des
Angebots der Hinweis, sie unter „Börsenstrompreise“ zu laden. Seit v3.3.0
rechnet der Rückblick mit dem eigenen Lastgang, wo für den Zähler Verbrauch
und Börsenpreis je Viertelstunde vorliegen (Monate mit mindestens 90 %
Abdeckung); unter dem Angebot steht dann statt des Satzes zum Monatsmittel
„Börsenpreis mit deinem Lastgang je Viertelstunde in {N} Monaten, sonst
Monatsmittel.“ Die Rangliste der Wechselentscheidung bleibt beim Monatsmittel
([Flexibilität](#flexibilität-bewerten-v330-unter-auswertungen)).

**„Lohnt sich ein dynamischer Tarif?“ (v3.15.0, Strom, ab „Erfahren“):** Die
Karte legt jedes dynamische Angebot auf die letzten zwölf vollen Monate und
vergleicht mit der Rechnung derselben Monate, als Spanne mit den Annahmen
darunter; Monate, die nicht oder nur zum Teil abgerechnet sind, nennt sie und
zählt sie nicht mit *(v3.15.1)*. „Börsenpreise laden“ holt Monatsmittel und Viertelstundenpreise, nur
auf Knopfdruck ([Strom → Dynamische Tarife](../verstehen/02-strom.md#dynamische-tarife-v310)).

**„§ 14a: Modul 1 oder 2?“ (v3.15.0, Strom):** Hat ein Stromzähler die Rolle
„Wärmepumpe (Heizstrom)“ oder „Wallbox“ und ist das Land Deutschland, rechnet
die Karte nach, ob ein eigener Zählpunkt mit Modul 2 mehr spart als die
Pauschale nach Modul 1. Eingaben werden nicht gespeichert
([Strom → Modul 1 oder 2?](../verstehen/02-strom.md#modul-1-oder-2-v3150)).

**Börsenstrompreise (v3.1.0, Strom):** Die Karte **„Börsenstrompreise“** mit ⓘ
nennt den Bereich der vorhandenen Monatsmittel („Monatsmittel vorhanden: … bis
…“ bzw. „Noch keine Börsenpreise geladen.“), erklärt den Dynamik-Check und hat
die Knöpfe **„Von SMARD laden“** (holt die Monatswerte, nur auf Knopfdruck) und
**„Datei importieren“** (SMARD-Download oder `JJJJ-MM;€/MWh`). Darunter die
Quelle „Großhandelspreise Deutschland/Luxemburg: Bundesnetzagentur | SMARD.de
(CC BY 4.0)“ ([Strom → Dynamische Tarife](../verstehen/02-strom.md#dynamische-tarife-v310)).

Angebote lassen sich anlegen, bearbeiten und löschen; die Löschen-Rückfrage
nennt das Angebot (v2.12.0). In der Vertragsliste
tragen sie ein eigenes Kennzeichen, damit sie nicht mit einem laufenden
Vertrag verwechselt werden. Sie beeinflussen **weder Saldo noch Prognose noch
Vertragsstatus** — sie existieren nur für diesen Vergleich.

> **Wasser** bleibt ausgenommen: Das Drei-Komponenten-Modell (Trink-, Schmutz-
> und Niederschlagswasser) braucht eine eigene Rechnung. Heizöl und Pellets
> sind lieferbasiert — dort ist die Lieferrechnung die Kostenbasis.

![Tarifvergleich](../ui/screenshots/tarifvergleich.png)

### Mietverhältnis *(v3.1.0)*

Für Mieter, die Heizung und Wasser über die Nebenkosten zahlen. Die Seite
(`#/tenancy`) erscheint unter **Kosten & Verträge**, sobald unter Haushalt →
Gebäude → Wohnen und Warmwasser „Ich wohne: zur Miete“ gewählt
ist; im Eigentum gibt es sie nicht. Oben „+ Mietverhältnis“, bei mehreren eine
Auswahl. Ohne Mietverhältnis steht „Noch kein Mietverhältnis“ da, mit der Bitte,
Vorauszahlung, Abrechnungsstichtag und die Zähler aus der Verbrauchsinfo
anzulegen. Schritt für Schritt: [Als Mieter](../anleitungen/mieter.md).

**Zuständig (v3.11.0):** Im Formular des Mietverhältnisses wählt „Zuständig“
eine Person aus dem Verzeichnis (wie am Vertrag); der Name steht als Chip im
Kopf der Karte. Die Fristen „Nebenkostenabrechnung fällig“, „Einwände bis“ und
„CO₂-Kosten einfordern“ landen bei ihr, mit „über das Mietverhältnis“. Ohne
Auswahl gilt die Person am ersten Wärmezähler des Mietverhältnisses („über den
Zähler“), sonst niemand. Bis v3.10 hatten diese Fristen keine Zuständigkeit.

Drei Karten, in Deutschland seit v3.1.0 eine vierte („CO₂-Kosten teilen“):

**Vorauszahlung und Kosten** ⓘ — die Hilfsrechnung für den laufenden
Abrechnungszeitraum („Abrechnungszeitraum … – …“):

- Kennzahlen **Erwartete Kosten**, **Vorausgezahlt**, **Voraussichtlich**
  („… Nachzahlung“, „… Guthaben“ oder „etwa ausgeglichen“) mit einem Hinweis
  zum Risiko — „Kaum Nachzahlung zu erwarten“, „Kleine Nachzahlung möglich“
  (bis 10 % der Vorauszahlung) oder „Nachzahlung wahrscheinlich“ — und
  **Passende Vorauszahlung je Monat**.
- Darunter fest: „Eine Hilfsrechnung aus deinen Zählern und den Preisen der
  letzten Abrechnung – keine Nebenkostenabrechnung. Was der Vermieter
  abrechnet, kann abweichen.“
- Die **Annahmen**, wenn sie zutreffen: fehlender Preis für Wärme, Warmwasser
  oder Kaltwasser, fehlende Vorauszahlung, keine Zähler zugeordnet, wie viele
  Monate geschätzt sind.
- Aufklappbar **„Monat für Monat“**: Monat, Heizung (kWh), Wasser (m³, warm und
  kalt zusammen), Erwartete Kosten, Vorausgezahlt und Stand (aufsummiert).
  Geschätzte Monate stehen blass mit „geschätzt“.

**CO₂-Kosten teilen {Jahr}** ⓘ *(v3.1.0)* — für das Vorjahr der Anteil des
Vermieters an den CO₂-Kosten nach dem CO2KostAufG. Ein Satz nennt den Fall
(eigene Heizung mit eigenem Vertrag oder Zentralheizung), darunter **CO₂ je
m² und Jahr**, **Stufe** (… / 10), **Anteil Vermieter** und **Erstattung**,
Abweichungen der Heizkostenabrechnung als Warnung, die Kürzungen und
„Hilfsrechnung nach dem CO2KostAufG, keine Rechtsberatung.“ *(v3.15.1)* Deckt
eine Gasrechnung mit CO₂-Angaben nicht das ganze Jahr, sagt die Karte, für wie
viele kg der Betrag gerechnet ist; passen die Rechnungen nicht zum Zeitraum,
nennt eine Warnung die Tage. **„Anschreiben
(PDF)“** öffnet das Schreiben an den Vermieter bzw. das Prüfergebnis in einem
neuen Tab. Ohne Fläche oder Daten sagt die Karte, was fehlt; im Eigentum oder
außerhalb Deutschlands fehlt sie. Ist die Fläche im Mietverhältnis leer und die
Wohnfläche nie eingetragen, rechnet die Karte (seit v3.6.0) weiter mit 100 m²,
sagt aber **„Angenommene Wohnfläche 100 m² – bitte eintragen“** mit dem Link
„Fläche im Mietverhältnis eintragen“ (öffnet das Mietverhältnis mit dem Feld im
Fokus); der Jahresbericht nennt die Annahme im Thema Mietverhältnis
([CO₂-Kosten mit dem Vermieter teilen](../anleitungen/co2-aufteilung.md)).

**Stammdaten** — Titel ist die Bezeichnung des Mietverhältnisses, daneben
**„Bearbeiten“**. Beginn (und Ende), Vermieter oder Verwaltung, Beginn des
Abrechnungszeitraums (TT.MM.), die heute gültige Vorauszahlung („Heizung … +
Betriebskosten … je Monat“), die Preise für Wärme (ct/kWh), Warmwasser und
„Kaltwasser und Abwasser“ (je m³) und die Zahl der zugeordneten Zähler. Ein
Satz mit ⓘ verweist auf die Verbrauchsart: „Die monatliche Verbrauchsinfo
trägst du bei der Verbrauchsart ein: Heizwärme“ — nur, wenn Heizwärme aktiv
ist.

Der Dialog **„Mietverhältnis anlegen“/„bearbeiten“** hat Bezeichnung,
Vermieter oder Verwaltung, seit v3.1.0 **„Wohnfläche laut Mietvertrag (m²)“**
(leer = aus den Einstellungen), Beginn, „Ende (leer = läuft)“,
„Abrechnungszeitraum beginnt am (TT.MM.)“ und drei Listen mit „+ Zeile“ und ✕,
je Zeile ein „Ab“-Datum:

- **Vorauszahlungen** — Heizung und Betriebskosten je Monat,
- **Preise** — Wärme je kWh, Warmwasser je m³, Kaltwasser je m³; Hinweis:
  aus der letzten Abrechnung, Kosten der Kategorie geteilt durch den Verbrauch,
  Grundkosten eingeschlossen,
- **Pauschale Umlagen** — Bezeichnung und Betrag je Jahr (Müll, Hausreinigung,
  Versicherung, Kabel …).

Unter **Zugeordnete Zähler** stehen Häkchen für „Heizung:“ (Zähler der
Heizwärme), „Warmwasser:“ und „Kaltwasser:“ (Wasserzähler). Seit v3.1.0 folgt
die Feldgruppe **„CO₂-Kosten (CO2KostAufG)“**: das Häkchen „Gas auch für eigene
Geräte (z. B. Gasherd) – Erstattung −5 %“ und die Auswahl „Öffentlich-rechtliche
Vorgaben (§ 9)“ — keine, „gegen Sanierung oder Heizungstausch (Anteil
halbiert)“ oder „gegen beides (keine Aufteilung)“; dazu eine Notiz.
„Mietverhältnis löschen“ fragt nach — es nimmt seine Abrechnungen mit.

**Nebenkostenabrechnungen** ⓘ — Liste mit Zeitraum, Erhalten, Kosten,
Vorausgezahlt und Ergebnis („… Nachzahlung“ bzw. „… Guthaben“), je Beleg ein
Dokument-Symbol („Abrechnung öffnen“), **„Bearbeiten“** und **„Löschen“**. **„+ Abrechnung“** öffnet „Abrechnung
erfassen“:

- Zeitraum von, bis, „Erhalten am“ (damit beginnt die Einwandfrist),
- Kosten insgesamt und Vorausgezahlt,
- Wärmeverbrauch laut Abrechnung (kWh) und Heizkosten,
- **Posten** mit Bezeichnung, Art (Heizung, Warmwasser, Kaltwasser, Abwasser,
  Betriebskosten, Sonstiges), Betrag und Verbrauch — „Für die Preise reichen
  Warmwasser und Kaltwasser mit Kosten und Verbrauch (m³); Abwasser zählt zum
  Kaltwasser.“,
- *(v3.1.0)* **CO₂-Angaben der Heizkostenabrechnung**: Emissionen (kg CO₂),
  CO₂-Kosten, Stufe laut Abrechnung, Anteil Vermieter laut Abrechnung (%),
  Betrag Vermieter laut Abrechnung — Grundlage der Prüfung bei Zentralheizung,
- **Neue Vorauszahlung laut Abrechnung** (Ab, Heizung, Betriebskosten),
- „PDF oder Foto anhängen“ (mehrere möglich),
- zwei Häkchen, vorbelegt an: **„Preise daraus übernehmen (ab dem Tag nach dem
  Zeitraum)“** und **„Neue Vorauszahlung übernehmen“**, dazu eine Notiz.

Agenda und Kalender kennen bei „zur Miete“ zwei Fristen: wann die Abrechnung
spätestens kommen muss und bis wann Einwände möglich sind
([Kalender](../anleitungen/kalender.md)). Bei eigener Gastherme kommt seit
v3.1.0 die Frist für die Erstattung der CO₂-Kosten dazu.

---

## 8. Empfehlungen

Sieben statistische Regelfamilien (Mehrverbrauch-Trend, Sommer-Sockel,
Anomalie, Tank-Niveau, Vertragsende, Effizienz, …), nach Dringlichkeit
sortiert, einzeln ausblendbar. Rein datengetrieben, keine Werbung. Seit
v2.11.0 unter **Hinweise**; der Knopf heißt „30 Tage ausblenden" statt „✕".
Seit v2.12.0 nennt die Meldung die Empfehlung und bietet zehn Sekunden
**„Rückgängig“**. Seit v2.13.0 sagt die Seite bei zu wenig Daten (kein Zähler
mit drei Ständen), dass es für Empfehlungen noch zu früh ist — vorher stand
dort „alles im grünen Bereich“. Seit v3.4.0 heißt der Knopf bei einer
Empfehlung mit Frist, die weiter als 30 Tage weg ist (Kündigung,
Vertragsende, Preiserhöhung), **„Bis … ausblenden“** — sie kommt nicht vor
dem Stichtag zurück; jedes Ausblenden steht im Verlauf (Zu tun → Verlauf).
Seit v3.9.0 meldet die Regel „Anomalie“ einen Monat nur, wenn derselbe Monat in
einem früheren Jahr gemessen ist. HT und NT einer Zählergruppe prüft sie
zusammen, mit einer Empfehlung je Gruppe; hat eine Verbrauchsart mehrere Zähler
oder Gruppen, nennt der Titel den Namen
([Anomalien](../verstehen/00-overview.md#9-anomalien)).

**Finden (v3.12.0):** In ihrer Dringlichkeit stehen die Rechte-Hinweise vorn, vor
den gewöhnlichen Hinweisen derselben Stufe (auch in der API). Neben Alle, Dringend,
Achtung und Hinweis filtert **„Rechte (n)“**. Die Adresse
`#/todo?art=rec&rec=<id>` scrollt zu einer Karte und hebt sie hervor; eine
unbekannte Kennung zeigt einfach die Liste. Dorthin führen „Zu tun“ und die
[Benachrichtigung](../anleitungen/home-assistant.md). Gibt es keinen
Rechte-Hinweis, nennt die Seite den Weg über die Vertragskarte.

**Rechte (v3.11.0, Deutschland):** Karten der Kategorie „Rechte“ nennen die
Prüfung („Rechte · Preisänderung: Sonderkündigung“). Darunter steht die Fußzeile
„Hinweis, keine Rechtsberatung. Grundlage: …“ mit jeder Norm als Link zur Quelle
und dem Stand, dazu **„Brief entwerfen“** (öffnet den
[Brief-Dialog](../anleitungen/brief-schreiben.md)) und **„Was die App prüft“**
(das Handbuch an der Stelle dieser Prüfung). Ein Hinweis mit Frist steht auch
unter „Zu tun“ und im Kalender; ausgeblendet bleibt der Termin bis zur Frist.
Der Hinweis zur Sonderkündigung ersetzt seit v3.11.0 die Empfehlung
„Preiserhöhung“ ([Deine Rechte als Kunde](../verstehen/17-rechte.md)).

![Zu tun, Filter „Rechte“: Norm als Link, „Brief entwerfen“, „Was die App prüft“](../ui/screenshots/rechte-hinweis.png)

![Dialog „Brief entwerfen“ mit Vorschau](../ui/screenshots/brief-dialog.png)

![Zu tun: Offen mit Fristen, Empfehlungen und Post](../ui/screenshots/zu-tun.png)

![Zu tun, Filter Empfehlungen](../ui/screenshots/empfehlungen.png)

---

## 9. Termine

Wiederkehrende Termine (Heizungswartung, Schornsteinfeger,
Eichfristen — seit v2.9.0 mit eigener Kategorie für die Wärmezähler-Eichung). Fällige/überfällige erscheinen auf dem Dashboard; beim
Erledigen wird der nächste Termin gemäß Recurrence fortgeschrieben. Seit
v2.11.0 der erste Tab unter **Hinweise**; die Zahl an der Seitenleiste zählt
fällige Termine und offene Empfehlungen zusammen.

Seit v2.12.0 meldet **„Erledigt"** den Termin mit dem nächsten Fälligkeitsdatum
und bietet zehn Sekunden **„Rückgängig"** (Datum und Status wie vorher). Ein
fehlender Titel oder ein fehlendes Datum steht am Feld statt in einer Meldung
unten rechts; die Löschen-Rückfrage nennt den Termin. Ein Intervall in Monaten
steht als „Alle 48 Monate" statt „Alle N Monate (48)".

Seit v3.4.0 öffnet **✓** den Dialog „Als erledigt markieren“ (Datum, Notiz,
Beleg); jedes Erledigen steht im Verlauf, „Rückgängig“ stellt Datum und Status
zurück und streicht den Eintrag durch. Unter dem Titel steht **„Zuletzt
erledigt am … von …“** (die Person nur mit Anmeldung).

**Im Kalender abonnieren (v3.1.0):** Der Knopf über der Liste öffnet einen
Dialog mit zwei Adressen zum Kopieren — `webcal://…` (öffnet die
Kalender-App direkt) und `https://…`. Das Abo enthält Termine,
Kündigungsstichtage, Vertragsenden, Ende der Preisgarantie, Preiserhöhungen
und fällige Ablesungen; der Kalender holt es alle 12 Stunden neu. Ist die
Anmeldung eingeschaltet, legt die App dafür einen eigenen
**Kalender-Schlüssel** an und hängt ihn an den Link; er gilt nur für dieses
Abo und lässt sich unter Verbindungen → Schlüssel widerrufen. Hinweise zu
Apple Kalender und Google Kalender stehen im Dialog. Einrichtung je
Kalender-App: [Fristen im Kalender](../anleitungen/kalender.md).

![Termine](../ui/screenshots/termine.png)

### Erledigt (v3.4.0, unter Hinweise)

Seit v3.12.0 **Zu tun → Verlauf**, in jeder Stufe (bis v3.11 der dritte Tab unter Hinweise, ab Erfahren): der Verlauf
erledigter Hinweise, nach Monaten gruppiert, das Neueste oben, mit der Zahl
der Einträge je Monat.

- **Filter:** „Person“ (nur, wenn Personen im Verlauf stehen), „Zeitraum“
  (Gesamter Verlauf, letzte 3 bzw. 12 Monate, dieses und letztes Jahr) und
  „Bereich“ (Termine, Verträge, Ablesungen, Tank und Lager, Mietverhältnis,
  Empfehlungen).
- **Eintrag:** Titel in der Sprache der Oberfläche, „am … von …“ (ohne
  Anmeldung nur der Tag), bei automatischen Einträgen das Kennzeichen
  „automatisch“ und „Grund: Folgevertrag … ab …“, „ausgeblendet“ bei einer
  Empfehlung, Notiz und der Link „Beleg“.
- **Der Stift** („Notiz bearbeiten“) ändert die Notiz, **„Rückgängig“** streicht den Eintrag durch
  („Rückgängig gemacht am … von …“) und stellt zurück, was er geändert hat.
  Automatische Einträge haben kein „Rückgängig“ — sie folgen den Daten.
- **„Verlauf verwalten“** (nur Verwaltung): Aufbewahrung in Monaten
  (`activity_keep_months`, Standard 60, 0 = unbegrenzt) und „Verlauf leeren“
  — alle Einträge vor einem Tag oder alle.

Anleitung: [Hinweise erledigen](../anleitungen/hinweise-erledigen.md).

![Zu tun → Verlauf](../ui/screenshots/erledigt.png)

---

## 10. Wetterdaten (Einstellungen)

Seit v3.12.0 unter Verbindungen → Wetterdaten, Adresse `#/connections/weather`
(bis v3.11 unter Einstellungen, ältere Lesezeichen führen weiter). CSV-Import (Drag & Drop), Open-Meteo-Sync für den hinterlegten
Standort, Monatschart Min/Ø/Max. Grundlage jeder HGT-Auswertung.

**Seit v2.12.0** ist hier der einzige Ort für Standort und Wetter:

- **Ortssuche:** Name oder Postleitzahl eingeben, einen Treffer wählen —
  Koordinaten und Ortsname werden übernommen und gespeichert. An Open-Meteo
  geht dabei nur der Suchtext.
- Breite, Länge und Ortsname speichern beim Ändern; *Wetter automatisch
  füllen* ist ein Schalter auf dieser Seite.
- Der Abgleich speichert einen geänderten Standort vorher.
- CSV im üblichen Format `TT.MM.JJJJ;Mittel;Min;Max` mit Dezimalkomma;
  Tabulator und das alte Format mit Anführungszeichen werden ebenfalls
  gelesen. Bis v2.11 trennte der Import auch am Dezimalkomma. Seit v3.1.0
  versteht er auch Tabellen aus anderen Sprachen — Datum als `T/M/JJJJ` oder
  `T-M-JJJJ`, Kopfzeile wie „Date;Moyenne;Min;Max“ — und jede eigene
  Export-Datei; die Beispiel-CSV kommt in der Sprache der Oberfläche.

Seit v2.8.0
steht über dem Chart, bis wann Messwerte und ab wann Vorhersagen vorliegen;
die Option „Auch vorhandene ältere Werte durch Archivwerte ersetzen" räumt
Vorhersagen auf, die frühere Versionen wie Messwerte gespeichert haben. Mit
*Wetter automatisch füllen* (Standard an) gleicht die App beim
Öffnen einmal am Tag selbst ab und lädt beim ersten Mal das Klimanormal. Steht der
Standort noch auf der Voreinstellung des Landes, sagt ein Hinweis das
(v2.7.0) — die Heizgradtage rechnen dann mit dem Wetter eines anderen Orts.

Unter dem Chart steht seit v2.13.0 die Quelle mit Lizenz: „Wetterdaten von
Open-Meteo.com (CC BY 4.0)“; der PDF-Jahresbericht nennt sie ebenfalls,
sobald er Temperaturen zeigt. Seit v2.16.0 ist die Spanne vom Minimum bis zum
Maximum eine gefüllte Fläche, das Mittel die Linie darin.

![Temperaturen](../ui/screenshots/temperaturen.png)

---

## 11. Einstellungen

Seit v2.12.0 Unterseiten statt einer langen Seite; seit **v3.12.0** sind Haushalt und Verbindungen eigene
Bereiche, die Einstellungen haben sieben Seiten. Die Stufe je Seite prüft ein Test gegen den Code
(`tests/levels.test.mjs`):

| Seite | Inhalt | ab Stufe |
|---|---|---|
| Einstellungen → Übersicht | Suche, „Für dich“: Nutzungsstufe und Einrichtung, eigene Sprache, Darstellung, mit Anmeldung „Mein Konto“; korrigierte Standardwerte | Einsteiger |
| Einstellungen → Region und Sprache | Vorgabe der Sprache, Land, Währung, Zeitzone | Einsteiger |
| Einstellungen → Anzeige und Erinnerungen | Hinweis auf neue Versionen, Unterstützen, *(v3.15.0)* „Posteingang ausblenden“ (nur Verwalter, gilt für den Haushalt), Umgebung; Anzeige (Monate, Prognosehorizont, Warnung nach Tagen ohne Ablesung), Vertragserinnerungen | Einsteiger; die Gruppen „Anzeige“ und „Erinnerungen“ ab Erfahren |
| Einstellungen → Daten und Sicherung | *(v3.14.0)* „Umzug aus einer anderen App“: Zähler und Stände aus einer Datei übernehmen, mit Vorschau und Sicherung davor, nur für Verwalter und nicht in der Demo ([Umzug aus einer anderen App](../anleitungen/umzug.md)); CSV-Export (Tabelle in der Standardsprache oder Format 1), Sicherung und Wiederherstellung mit gespeicherten Sicherungen, Beispieldaten, Belege (Speichergrenze); Verweis zum Jahresbericht | Einsteiger; Umzug auf jeder Stufe, nur Verwalter; Belege mit „Technik und Anbindungen“ |
| Einstellungen → Zugang und Sicherheit | „Sicherheits-Check“ (liefert der Webserver `data/` aus?, Proxy-Kopfzeile, offener Betrieb ohne Hostliste), Anmeldung mit „Überall abmelden“, „Benutzer und Rechte“, Einbetten, „Hostnamen“ | Technik und Anbindungen |
| Einstellungen → Rechnen | mit Warnung: Regression, Prognosemodell, Anomalie- und Empfehlungsschwellen, CO₂-Faktoren (seit v3.1.0 mit „CO₂ vermieden durch PV“), CO₂-Preis, korrigierte Standardwerte | Experte |
| Einstellungen → System | Version, Lizenz, „Energietracker unterstützen“, System-Diagnose | Technik und Anbindungen |
| Haushalt → Zähler | alle Zähler an einem Ort, Filter je Art (§12) | Einsteiger |
| Haushalt → Personen | „Personen im Haushalt“: Namen für „Zuständig“ anlegen, umbenennen und löschen, auch ohne Anmeldung ([Benutzer im Haushalt](../anleitungen/benutzer.md#personen-im-haushalt-v390)) | Einsteiger |
| Haushalt → Gebäude | Wohnfläche, Gebäudetyp, beheizter Keller, Warmwasser; „Angaben für Briefe“; „Wohnen und Warmwasser“; „Eigene Vergleichswerte“ (für die Einordnung); Wasser-Referenzwerte mit der Zahl der Personen im Haushalt | Einsteiger; „Eigene Vergleichswerte“ und „Wasser-Referenzwerte“ ab Erfahren |
| Haushalt → Verbrauchsarten | aktive Verbrauchsarten (seit v3.1.0 auch Heizwärme), „Messkonzept“ (Assistent, unten), alle Abrechnungsstichtage in einer Karte, „Abschläge zählen“ (unten), Physikalische Konstanten (Gasfaktoren, Heizgrenze), Heizwerte und Tankwarnung, eigene Werte der Flexibilität, „Photovoltaik“ (angenommener Eigenverbrauch eines Balkonkraftwerks) | Einsteiger; Abschläge zählen, Physikalische Konstanten, Heizwerte, Flexibilität und Photovoltaik ab Erfahren |
| Verbindungen → Post und Fotos auslesen | Karte „Auslesen“ (Lokal \| Cloud), Texterkennung der Zählerfotos, Eingangskanäle | Einsteiger |
| Verbindungen → Home Assistant | Token, Zähler zuordnen, „Benachrichtigungen an Home Assistant“, Vorlagen | Technik und Anbindungen |
| Verbindungen → Wetterdaten | §10 | Erfahren |
| Verbindungen → evcc | „evcc im Heimnetz“ | Technik und Anbindungen |
| Verbindungen → Kalender | Kalender-Abo | Einsteiger |
| Verbindungen → KI-Assistenten | „KI-Assistenten (MCP)“, nur Verwalter (unten) | Technik und Anbindungen |
| Verbindungen → Schlüssel | API-Schlüssel für Skripte, nur Verwalter | Technik und Anbindungen |
| Verbindungen → Sicherheit im Heimnetz | „Verbindungen im Heimnetz“: eigenes Stammzertifikat, „nicht prüfen“ | Technik und Anbindungen |

Gespeichert wird je Seite über eine Leiste unten („Verwerfen" · „Speichern"),
die erst bei einer Änderung erscheint. Wer die Seite mit ungespeicherten
Änderungen verlässt, wird gefragt.

**Karten im Raster (v3.4.0):** Jede Unterseite legt alle Karten in ein Raster —
am Mac drei Spalten, am iPad zwei oder eine, am iPhone eine. Schmale Karten
(etwa „Aktive Verbrauchsarten“ mit den Kästchen in zwei Spalten, „Sprache &
Land“, „Anmeldung & Zugriff“) stehen nebeneinander und oben bündig; breite
Karten mit Tabellen (Physikalische Konstanten, Datenexport, Sicherung,
API-Schlüssel, Benutzer und Rechte, System-Diagnose, „Zähler und Vorlagen für
Home Assistant“) stehen über die ganze Breite am Ende der Seite. Die
Home-Assistant-Anbindung ist dafür geteilt: Status und Token in einer
schmalen Karte, Zähler-Aliase und YAML-Vorlagen in einer breiten; ebenso
„Anmeldung & Zugriff“ (schmal) und „API-Schlüssel für Skripte“ (breit).
Zahlenfelder in breiten Karten sind höchstens 12 rem breit.

**Energietracker unterstützen (v3.4.0, GitHub #28):** Unter System steht neben
„Über den Energietracker“ eine kleine Karte mit einem Link zu Buy Me a Coffee
(`buymeacoffee.com/bingerminger`, öffnet einen neuen Tab). Die Unterstützung
ist freiwillig; die App bleibt dieselbe, nichts hängt daran.

**Danke sagen (v3.10.0):** Hat die App gerade geholfen, erscheint ab und zu
eine ruhige Zeile mit demselben Text und Link: wenn „Rechnung prüfen“ beim
Vergleich mit der Rechnung eine Abweichung findet (Urteil „prüfen“; die Zeile
steht mit Abstand am Ende des Ergebnisses, und sie fehlt, wenn die Abweichung
aus eigenen Datenlücken stammen kann: Zeit ohne Ablesung oder Vertrag,
fehlende Preise), wenn du einen Termin vor seinem Fälligkeitstag als erledigt
markierst (unter „Zu tun“ oder in den Terminen) und wenn der Jahresbericht
fertig ist, also nach dem Drucken bzw. „als PDF sichern“ oder nach
„Jahresbericht herunterladen“ (nicht schon beim Öffnen, nicht auf dem
Papier). Höchstens einmal im Quartal je Gerät: Nach einem
Hinweis vergehen mindestens 92 Tage bis zum nächsten. Nie in der Demo und nie
als Dialog, der etwas verdeckt. „Nicht mehr zeigen“ schaltet ihn ab, ebenso
die Einstellung *Hinweis aufs Unterstützen zeigen* unter Einstellungen →
Anzeige und Erinnerungen ([`support_hint`](einstellungen.md#unterstützen-v3100)).

**Seit v2.13.0:** 18 Felder mehr tragen einen Hinweis, was sie bewirken. Die
Karte der Abrechnungsstichtage führt die **PV-Einspeisung** (ihre Vergütung
rechnet bis zum Stichtag); Heizöl und Pellets entfallen dort — sie haben keine
Abschläge und damit keinen Stichtag, die Felder wirkten nicht. Unter Experte
stehen die Prognosemodelle mit Namen statt Schlüssel, und die **Breite des
Prognosebands** ist pflegbar (seit v2.8.0 wirksam, bisher nur per API). Die
Home-Assistant-Karte verlinkt die Anleitung in der passenden Sprache.

**Abschläge zählen (v3.13.0, Haushalt → Verbrauchsarten):** Eine Auswahl für
alle Verträge, ab Erfahren. **„Tagesanteilig (Standard)“** zählt einen
monatlichen Abschlag nach den Vertragstagen im Monat, wie bis v3.12.
**„Ganze Rate am Fälligkeitstag“** zählt an jedem Fälligkeitstag im Vertrag eine
ganze Rate; nur dann erscheinen das Feld **„Fälligkeitstag“** (1 bis 31, in
kürzeren Monaten der letzte Tag) und eine Warnung: Wer nach dem Rat aus v3.12.0
die volle Rate als Sonderzahlung gebucht hat, zählt sie nach dem Umschalten
doppelt. Der Hinweis unter der Auswahl rechnet das Beispiel aus
[Saldo bis heute](../verstehen/00-overview.md#10-saldo-bis-heute) vor, das ⓘ am
Titel erklärt den Abschlag. Mit ganzer Rate nennt die Saldo-Karte den nächsten
Termin („nächster Termin: …“) wie bei einem Abschlag mit Rhythmus
([Einstellungen](einstellungen.md#abschläge-zählen-v3130)).

Der PDF-Jahresbericht steht seit v2.11.0
unter Auswertungen. Nach Demo-Daten, dem Einspielen einer Sicherung oder Wiederherstellung
startet die App neu, damit Seitenleiste, Sprache und Zwischenspeicher zum
neuen Stand passen.

**Nutzungsstufe und Einrichtung (v3.2.0, Seite Übersicht):** Die Karte
„Nutzungsstufe und Einrichtung“ steht ganz oben. Der Hinweis sagt „Bestimmt, wie viel Energie-Fachliches die
Oberfläche zeigt, nicht wie technisch du bist. Gerechnet wird in jeder Stufe alles.“ und für wen die Stufe gilt:
„Gilt für alle Geräte dieser Installation.“ bzw. mit Anmeldung „Gilt für dich (…) auf
allen Geräten.“ Darunter die Auswahl „Nutzungsstufe“ — dieselbe wie in der
Kopfleiste, sie speichert sofort („Stufe gespeichert.“) — und je Stufe eine
Zeile, was man auf ihr tun kann (seit v3.7.0, Wortlaut seit v3.15.0): Einsteiger „Sehen, was du
verbrauchst, was es kostet und ob der Abschlag reicht. Stände erfassen,
Post vom Versorger auslesen lassen, Termine erledigen.“, Erfahren „Dazu vergleichen
und prüfen: Tarife und Wechsel, Rechnungen, Analysen mit Wetter, Zähler-Aufbau,
Mietverhältnis.“, Experte „Alles Fachliche: Viertelstunden und Nachrechnung je
Zähler, Rechenparameter, CO₂-Faktoren, Sonderfälle von Tarif und Netzentgelt.“
*(v3.15.0)* Darunter der Schalter **„Technik und Anbindungen zeigen“** mit „Home Assistant,
KI-Assistenten, Schlüssel, evcc, Zugang und System. Gilt unabhängig von der Stufe.“ und
„Ohne eigene Wahl folgt der Schalter der Stufe: aus bei „Einsteiger“, an ab „Erfahren“.“
([Nutzungsstufen § 4](stufen.md#4-technik-und-anbindungen-v3150)). Die Knöpfe **„Neu einrichten“** (§16; deine Werte bleiben),
**„Anleitung“** ([Einrichten und Nutzungsstufen](../einstieg/einrichtung.md))
und seit v3.7.0 **„Was kann ich auf welcher Stufe?“**
([Funktionstabelle](stufen.md)) schließen die Karte ab.

**Mein Konto (v3.2.0, Seite Übersicht):** Nur mit Anmeldung und einer
angemeldeten Person — **„Mein Konto: {Name}“** mit der Rolle
(„Verwaltung“ oder „Mitglied“). Wer sich mit Passwort anmeldet, ändert es
hier mit „Bisheriges Passwort“, „Neues Passwort“ (mindestens 8 Zeichen) und
**„Passwort ändern“**; im Proxy-Modus steht stattdessen „Angemeldet über den
vorgeschalteten Dienst; das Passwort wird dort geändert.“
([Benutzer im Haushalt](../anleitungen/benutzer.md)).

**Sprache & Land (v2.7.0, Seite Region und Sprache):** Sprache, Land, Währung und
Zeitzone, alle mit sofortiger Wirkung. Seit v3.1.0 gibt es zwei
Sprachfelder:

- **Deine Sprache** — gilt nur für diesen Browser und wird dort
  gespeichert, nicht auf dem Server. Die erste Wahl, „Wie die Installation
  (…)“, folgt der Standardsprache. So kann im selben Haushalt ein Handy
  Englisch zeigen und das andere Deutsch.
- **Standardsprache der Installation** — die Einstellung `language`. Sie
  gilt für Geräte ohne eigene Wahl und für alles, was ohne Gerät entsteht:
  PDF-Jahresbericht, CSV-Dateien, Meldungen an Home Assistant und Skripte.

Mit Anmeldung und einer angemeldeten Person (v3.2.0) speichert die Wahl unter
„Deine Sprache“ zugleich die Sprache dieser Person; sie gilt dann
auf allen ihren Geräten und geht der Wahl im Browser vor.

Bis v3.0 stellte eine Person die Sprache für alle Geräte um. Beim Wechsel des
Landes zeigt ein
Dialog die Werte, die das Länderprofil ändern würde — bisher und neu
nebeneinander, mit der Quelle des CO₂-Faktors —, und bietet „Alle
übernehmen“, „Nur Land ändern“ oder „Abbrechen“. Bei den
Gas-Umrechnungsfaktoren lässt sich der Brennwert seit v2.7.0 in kWh/m³,
MJ/m³ oder GJ/Smc eingeben; für britische, italienische und niederländische
Rechnungen steht ein Hinweis dabei.

Seit v2.10.0: **CO₂-Faktoren** der Energieträger mit Quelle, alle je kWh
(Heizöl und Pellets waren mit g/L bzw. g/kg beschriftet, gerechnet wurde je
kWh; Wasser bleibt je m³ und ohne Quellenangabe), Strom
**je Jahr** als Tabelle; **Gebäude & Effizienz** mit *Beheizter Keller* und
*Warmwasser dezentral*. Trägt eine Installation noch die alten
Standardwerte, steht oben **„Neuere Standardwerte verfügbar"** mit bisher und
neu und dem Knopf „Neue Werte übernehmen". Ist nur der Standard-Gasfaktor
11,5 aktiv, weist die Gasfaktor-Tabelle darauf hin.

**Einbetten** (seit v2.6.0, Seite Zugang und Sicherheit): Adressen, die die App einbetten
dürfen, etwa ein Home-Assistant-Dashboard. Die **Home-Assistant-Anbindung
(F1009)** unter Verbindungen → Home Assistant
— API-Token verwalten, Zähler-Aliase pflegen und drei fertige Vorlagen
kopieren: REST-Command, Eintrag für die `secrets.yaml` und (seit v2.5.3) eine
Automatisierung aus den Aliasen, die vor jedem Push `has_value` prüft. Der
REST-Command schickt seit v3.3.0 zusätzlich
`"timestamp": "{{ now().isoformat() }}"`, seit v3.15.0 dazu `"day": "midnight"`. Die Automatisierung sendet
einmal am Tag, seit v3.15.0 um 0:00 (bis dahin 23:55); wer Verbrauch je Viertelstunde will, stellt
ihren Auslöser auf alle 15 Minuten um (`time_pattern`, `minutes: "/15"`). Seit
v3.1.0 folgt **„Schritt 5 · Werte zurück nach Home Assistant“**: REST-Sensoren
für die `configuration.yaml`, die `GET /api/summary` einmal je Stunde abfragen —
je Zähler Saldo (bei Arten mit Vertrag), Prognose der nächsten 12 Monate und
Tage seit der letzten Ablesung. Ist die Anmeldung eingeschaltet, steht darunter
der `secrets.yaml`-Eintrag `energietracker_read` für einen API-Schlüssel mit
Bereich „Lesen“. Läuft die App unter Home-Assistant-Ingress, nennen die
Vorlagen `http://<Hostname des Containers>` als Adresse statt der
Ingress-Adresse aus der Adresszeile
([Home Assistant, Schritt 5](../anleitungen/home-assistant.md)).
*(v3.14.0)* Unter dem Token steht **„Home Assistant hat zuletzt gelesen: …“** (oder dass es noch nichts gelesen hat).
Die Zeile „Home Assistant“ in Verbindungen zeigt „aktiv“, wenn ein Token angelegt ist **oder** Home Assistant in den
letzten 7 Tagen gelesen hat; eine Integration ohne Token gilt so als eingerichtet
([API: Token](api.md#getpostdelete-apiauthtoken-f1009)).
Zahlenfelder und Abrechnungsstichtage werden vor dem Speichern geprüft;
Fehler stehen rot am Feld.

**Datenexport (CSV, v3.1.0):** Über den Knöpfen steht die Wahl des Formats:
„Tabelle (…, empfohlen)“, die Tabelle in der Standardsprache, öffnet sich mit Spaltennamen,
Dezimalzeichen und Datum der Standardsprache direkt in Excel oder
LibreOffice; „CSV-Format 1 (stabil, für Skripte)“ bleibt, wie es seit
Version 1.1 ist. Der Browser merkt sich die Wahl; beide lassen sich wieder
importieren. Exportiert werden Monatsübersicht, Zählerstände bzw. Lieferungen
je Verbrauchsart und die Temperaturreihe
([CSV-Formate](api.md#csv-formate-v310)).

**Sicherung und Wiederherstellung (v2.6.0):** Knöpfe **„Sicherung herunterladen“**,
**„Sicherung speichern“** (auf dem Server; *(v3.15.0)* bis v3.14 „Snapshot speichern“) und, nur für Verwalter,
**„Sicherung einspielen …“** und
**„Beispielhaushalt ansehen“** (öffnet die Wahl des Beispielhaushalts).
*(v3.14.0)* **Mitglieder** sehen statt der beiden den Satz, wer es kann: „Eine
Sicherung einspielen, eine gespeicherte Sicherung zurückholen oder löschen und den
Beispielhaushalt ansehen kann, wer die Installation verwaltet. Die Sicherung
herunterladen und eine Sicherung speichern kannst du selbst.“ Eine Sicherung
wird vor dem Einspielen vollständig geprüft und als
Vorschau „Sicherung einspielen?“ gezeigt (was eingespielt wird, was mangels Inhalt unverändert bleibt);
eine fehlerhafte Sicherung ändert nichts und nennt die Fundstellen. *(v3.15.1)* Ist die Datei eines Belegs beschädigt,
fehlt er in neuen Sicherungen, alles andere ist darin: „Sicherung speichern“ nennt ihn sofort, danach steht er unter „Zu
tun“. *(v3.14.0)* **Einträge ohne Zähler oder
Gruppe** (etwa Lieferungen an einem Tank, den es nicht mehr gibt, aus einer älteren Version) sind kein Fehler: Die
Vorschau nennt sie in einem Hinweis je Verbrauchsart und Art des Eintrags („Heizöl – Lieferungen: 2“), eingespielt
werden sie unverändert, und danach nennt sie die Seite „System“ unter „System-Diagnose“. Ebenso **Werte nach älteren
Regeln** (etwa ein Stand im Jahr 0150 oder eine Notiz als Objekt): Ein zweiter Hinweis nennt sie je Verbrauchsart und
Art des Eintrags („Strom – Ablesungen: 1“, „Einstellungen: 1“); sie werden wie gesichert übernommen. Bis v3.13 wies die
App eine solche Sicherung ab, auch ihre eigene. Eine gespeicherte Sicherung geht denselben Weg, ohne Vorschau. *(v3.14.0)* Nach dem
Einspielen zeigt die Liste „Erste Schritte“ Verwaltern zuerst **„Wieder in Betrieb“** (Zugänge, Token, Verbindungen;
[Erste Schritte](../einstieg/erste-schritte.md)). „Verbindungen prüfen“ hakt sich ab, sobald ein Verwalter die Seite
„Verbindungen“ oder eine ihrer Unterseiten öffnet; der Wetter-Ort kommt unverändert mit und löst keinen Punkt aus. Darunter die
**„Gespeicherte Sicherungen“** mit Zeitpunkt, Anlass und Größe — **„Herunterladen“**,
**„Einspielen …“** (vorher sichert die App den jetzigen Stand) oder **„Löschen“**.
Scheitert die Sicherung des Stands davor, fragt die App, ob trotzdem eingespielt
werden soll. Seit v3.1.0 steht über den Knöpfen, sobald es Belege gibt, die
Zeile „Belege in der Sicherung: 12 Dateien, 3,4 MB von 500 MB.“; ab
80 % der Grenze in Warnfarbe mit „Der Speicher für Belege ist fast voll.“

**Wohnen und Warmwasser (v3.1.0, Haushalt → Gebäude):** Die Karte steht
zwischen „Gebäude & Effizienz“ und den Wasser-Referenzwerten. „Ich wohne“ — „im
Eigentum“ oder „zur Miete“; zur Miete erscheint unter Kosten & Verträge die
Seite [Mietverhältnis](#mietverhältnis-v310). „Heizwärme kommt aus“ und
„Warmwasser wird erwärmt mit“ — Auswahl der Energieträger, erste Wahl „keine
Angabe“; „Warmwassertemperatur“ in °C
([Einstellungen](einstellungen.md#wohnen-und-warmwasser-v310)).

**Belege und Texterkennung (v3.1.0; seit v3.12.0 die Belege unter Einstellungen → Daten und Sicherung, ab
Experte, die Texterkennung unter Verbindungen → Post und Fotos auslesen):** Zwei Gruppen, keine
Rechenparameter. **Belege** mit „Speicher für Belege, höchstens“
(`attachments_max_mb`). **Texterkennung im Heimnetz** mit „Modell“ und
„Zeitlimit“; „Adresse des Dienstes“ und „Schnittstelle“ (Ollama oder
„OpenAI-kompatibel (LM Studio, LocalAI)“) stehen seit v3.7.0 in der Karte
**Auslesen** unter „Lokal“, weil der Posteingang sie mitbenutzt. Leer
gelassen bleibt die Texterkennung aus
([Einstellungen](einstellungen.md#texterkennung-im-heimnetz-v310),
[Anleitung](../anleitungen/texterkennung.md)).

**Auslesen (v3.7.0; seit v3.12.0 unter Verbindungen → Post und Fotos auslesen, in jeder Stufe):** Die Karte
steht dort als erste. Der Umschalter **Lokal | Cloud (experimentell)** ist die
Wahl, wer die Post im Posteingang ausliest (`inbox_provider`). „Lokal“: Adresse
und Schnittstelle des eigenen Diensts (mit dem Satz, dass sie auch für die
Zählerfotos gelten), „Verbindung prüfen“, Textmodell und Zeitlimit je Schritt.
„Cloud“: der Vermerk „Experimentell“, Anbieter (Claude, OpenAI, Mistral,
OpenRouter, Google Gemini, eigene Adresse), Schlüssel (nie angezeigt, nur
„Hinterlegt“), Modell aus der Liste des Diensts oder von Hand, Zeitlimit und
„Eingeschaltet“. Eigene Taste „Speichern“; Umschalter und Cloud-Felder ändern nur
Verwalter ([Posteingang](../anleitungen/posteingang.md#auslesen-einrichten)).

**evcc im Heimnetz (v3.2.0; seit v3.12.0 unter Verbindungen → evcc, seit v3.15.0 mit „Technik und Anbindungen zeigen“):** Das Feld **„Adresse von evcc“**
(`evcc_endpoint`) nimmt die Adresse, unter der evcc im Browser läuft, etwa
`http://192.168.178.30:7070` oder `http://evcc.local:7070`; nur Adressen im
eigenen Netz. Leer bleibt der Abruf aus — die CSV-Datei aus evcc geht immer.
Mit Adresse zeigt die Karte „Ladevorgänge aus evcc“ den Knopf „Von evcc
abrufen“ (§3, [Ladevorgänge aus evcc](../anleitungen/evcc.md)).

**Verbindungen im Heimnetz (v3.10.0; seit v3.12.0 unter Verbindungen → Sicherheit im Heimnetz, seit v3.15.0 mit „Technik und Anbindungen zeigen“):**
Für Home Assistant, Texterkennung, das
Auslesen im Heimnetz und evcc über `https://` mit selbst ausgestellten
Zertifikaten. **„Eigenes Stammzertifikat (PEM)“** ist ein Textfeld für den
Text ab `-----BEGIN CERTIFICATE-----`; es gilt zusätzlich zu den üblichen
Stammzertifikaten, ein privater Schlüssel wird abgelehnt. Der Schalter
**„Zertifikat im Heimnetz nicht prüfen“** ist die Notlösung, mit Warnung in
Orange. Die System-Diagnose nennt in der Zeile „Eigene Stammzertifikate“, wie
viele gelten und ob die Datei aus `ET_CA_FILE` lesbar ist. Nur Verwalter
ändern beides ([Home Assistant, HTTPS mit eigenem Zertifikat](../anleitungen/home-assistant.md#https-mit-eigenem-zertifikat-v3100)).

![Verbindungen im Heimnetz](../ui/screenshots/einstellungen-heimnetz.png)

**CO₂-Preis (v3.1.0; seit v3.12.0 unter Einstellungen → Rechnen):** Die
Gruppe mit „CO₂-Preis je Jahr“ — einer Tabelle Jahr → €/t mit Löschen je
Zeile und den Feldern Jahr und €/t zum Hinzufügen; eigene Werte gehen dem
Länderprofil vor —, „Szenario: CO₂-Preis“ (Vorbelegung der Prognose, leer =
aus) und „Szenario ab Jahr“
([Einstellungen](einstellungen.md#co₂-preis-v310)).

**Anmeldung & Zugriff (v2.6.0):** zeigt den Modus (ohne Anmeldung, Passwort,
Proxy), schaltet die Passwort-Anmeldung ein, ändert das Passwort oder schaltet
sie wieder aus (mit dem bisherigen Passwort) und verwaltet **API-Schlüssel**
für Skripte (Lesen oder Verwalten, Klartext einmalig, zuletzt benutzt). Seit
v3.1.0 stehen dort auch die Kalender-Schlüssel, die „Im Kalender abonnieren“
nach einer Rückfrage („Link erzeugen“) anlegt (Bereich „nur Kalender-Abo“);
Widerrufen beendet das Abo. Was per
Umgebungsvariable festgelegt ist, ist hier nur zu sehen. Die
Home-Assistant-Karte zeigt seit v2.6.0, wann zuletzt ein Wert mit dem Token
ankam, und warnt, wenn die Anmeldung an ist, aber kein Token existiert. Sind
Personen angelegt (v3.2.0), fehlen hier die Felder zum Ändern des Passworts;
an ihrer Stelle steht „Jede Person ändert ihr Passwort unter Einstellungen → Für dich →
Mein Konto.“

**Personen im Haushalt (v3.9.0, Haushalt → Personen):** Die Karte steht
in jeder Stufe und auch ohne Anmeldung. Sie listet alle Personen mit Nummer;
Personen ohne Zugang haben **„Umbenennen“** und **„Person löschen“** (derselbe
Dialog wie unter Zugang und Sicherheit), Personen mit Zugang den Vermerk „mit Zugang“ ohne
Knöpfe. Darunter das Feld **„Neue Person“** (Platzhalter „Name, etwa Anna“) mit
**„Hinzufügen“**; Enter genügt, danach steht der Fokus wieder im Feld, und die
Meldung sagt „… steht jetzt unter „Zuständig“ zur Wahl.“ Mitglieder sehen nur
die Namen. Ohne Personen steht dort „Noch keine Personen. Leg die erste an, dann
kannst du ihr Termine, Zähler und Verträge zuweisen.“ Das Feld für den
Wasser-Spar-Index heißt seitdem „Anzahl der Personen“
([Benutzer im Haushalt](../anleitungen/benutzer.md#personen-im-haushalt-v390)).

![Personen im Haushalt](../ui/screenshots/personen.png)

**Benutzer und Rechte (v3.2.0, Seite Zugang und Sicherheit):** Mit eingeschalteter
Anmeldung folgt unter „Anmeldung & Zugriff“ die Karte **„Benutzer und
Rechte“** mit dem Hinweis „Jede Person meldet sich mit Name und Passwort an
und hat ihre eigene Stufe und Sprache. Die Daten des Haushalts teilen sich
alle.“ — im Proxy-Modus „… die App kennt jede Person an ihrem Namen. Wer
zuerst kommt, verwaltet.“ — und dem Link „Anleitung“. Die Tabelle nennt je
Person Name (die eigene Zeile mit „(du)“) und Rolle als Auswahl „Verwaltung“
oder „Mitglied“, die sofort speichert; dazu **„Passwort neu setzen“** (bei
Personen mit Passwort, im Dialog „Neues Passwort“; die Person wird auf allen
Geräten abgemeldet) und **„Person löschen“** (nicht bei der eigenen Zeile;
Rückfrage „Die Person kann sich danach nicht mehr anmelden. Die Daten des
Haushalts bleiben.“). Im Modus „Passwort“ legt **„Person hinzufügen“** mit
Name, „Neues Passwort“ (mindestens 8 Zeichen) und Rolle (vorgewählt
„Mitglied“) eine Person an — „{Name} kann sich jetzt anmelden.“ Vor der
ersten neuen Person steht dort nur der Verwalter „admin“; ihm gehört das
bisherige Passwort der Installation. Die letzte Person, die verwaltet, lässt
sich weder löschen noch zum Mitglied machen („Mindestens eine Person muss die
Installation verwalten.“). Ohne Anmeldung zeigt die Karte seit v3.9.0 nur den
Hinweis, dass eigene Zugänge erst mit der Anmeldung entstehen, und den Knopf
**„Zu den Personen“**; eine zweite Personenliste gibt es dort nicht mehr.

Die Seite Zugang und Sicherheit zeigt einem **Mitglied** nur „Den Zugriff verwaltet, wer
die Installation verwaltet. Dein eigenes Passwort änderst du unter
Einstellungen → Für dich.“ Was nur Verwalter dürfen — Personen,
API-Schlüssel und Anmeldung, eine Sicherung oder gespeicherte Sicherung einspielen, Beispieldaten
laden, die Adressen für Einbetten, Texterkennung und evcc, seit v3.9.0 die
Benachrichtigungen an Home Assistant —, lehnt der Server
für Mitglieder mit „Das darf nur, wer die Installation verwaltet.“ ab
([Benutzer im Haushalt](../anleitungen/benutzer.md)).

**Benachrichtigungen an Home Assistant (v3.9.0, Verbindungen → Home Assistant):** Die
Karte steht neben der Home-Assistant-Anbindung. Oben ein Satz, was gemeldet
wird, und „Die Nachrichten gehen nur an dein Home Assistant. Nichts verlässt das
Heimnetz, außer du trägst selbst eine Adresse außerhalb ein.“ Darunter der
Schalter **„Benachrichtigungen senden“**, **„Wohin?“** (Über den Supervisor, nur
in der App für Home Assistant wählbar · Webhook in Home Assistant · Adresse und
Token), je nach Ziel „Adresse von Home Assistant“, „Webhook-ID“ mit **„Neue ID
erzeugen“** und der fertigen Automation zum Kopieren bzw. „Token (langlebig)“,
dazu „Aktion in Home Assistant“, **„Was melden?“** (Termine, Fristen und weitere
Punkte aus „Zu tun“, Warnungen, neue Dokumente im Posteingang) und „Tägliche
Prüfung ab“ (Uhrzeit). Webhook-ID und Token zeigt die Karte nach dem Speichern
nur als „gespeichert“. **„Testnachricht senden“** prüft das Ziel; die Zeile
darunter nennt den letzten Versand oder den Grund, warum er scheiterte. Ändern
dürfen nur Verwalter
([Home Assistant, Schritt 6](../anleitungen/home-assistant.md#schritt-6--benachrichtigungen-an-home-assistant-v390)).

![Benachrichtigungen an Home Assistant](../ui/screenshots/ha-benachrichtigungen.png)

**KI-Assistenten (MCP) (v3.12.0, Verbindungen → KI-Assistenten, nur Verwalter):** Drei
Karten. Die schmale Karte **„KI-Assistenten (MCP)“** steht neben den Karten für
Home Assistant: oben der Stand („Ausgeschaltet“, „Eingeschaltet, aber noch ohne
Schlüssel“, „Eingeschaltet“ oder „Gesperrt“, wenn der Betreiber `ET_MCP=off`
gesetzt hat; dann ist der Schalter gesperrt), darüber zugeklappt **„Was bringt dir
das?“** (zwei Sätze, sechs Beispielfragen mit erfundener Antwort, Link in die
Anleitung; die Zeile „Neu in vX.Y“ der Demo öffnet den Block), darunter
**„KI-Schnittstelle einschalten“**, **„Übernahme nur in der App bestätigen“** (ab Werk an,
der Satz darunter sagt, was gilt, an wie aus), **„Kennnummern an die KI geben“** und
**„Originale an die KI geben“**, jeder Schalter mit einem Satz dazu, und der Hinweis,
dass ein Assistent alles, was er liest, an sein Sprachmodell gibt, auch Beträge,
Anbieter, Notizen und die Namen Zuständiger. Die Schalter speichern sofort
([Einstellungen, KI-Assistenten](einstellungen.md#ki-assistenten-mcp-v3120)).

Die breite Karte **„KI-Assistent verbinden“** hat zwei Schritte. *1. Schlüssel
anlegen:* die KI-Schlüssel (Name, Bereich, angelegt, zuletzt benutzt,
„Widerrufen“ mit Rückfrage) und das Anlegen mit Name und Bereich **„KI lesen“**
oder **„KI lesen und vorschlagen“**. Der neue Schlüssel erscheint einmal zum
Kopieren und steht sofort in den Vorlagen; nach dem Verlassen der Seite zeigen
sie wieder den Platzhalter `etk_…`. *2. Assistent einrichten:* die Adresse der
Schnittstelle (`…/api.php/api/mcp`, geht mit jedem Webserver) mit „Adresse
kopieren“ und je eine aufklappbare Vorlage zum Kopieren: zuerst und aufgeklappt Open
WebUI (**empfohlen**, die Werte für das Formular), dann, jeweils als **experimentell**
gekennzeichnet, Claude Code (Befehl `claude mcp add` für alle Projekte, dazu `.mcp.json`
mit der Umgebungsvariable `ENERGIETRACKER_KEY`), VS Code (`.vscode/mcp.json`; VS Code
fragt nach dem Schlüssel, er steht nicht in der Datei), Cursor (`~/.cursor/mcp.json`) und
LM Studio (`mcp.json`). Ein Satz darüber sagt, was geprüft ist, mit dem Weg zu Rückmeldungen. Läuft die App unter
Home-Assistant-Ingress, steht in der Adresse `PORT`, dazu der Hinweis, in der App
einen Port für 80/tcp freizugeben. Ist die Schnittstelle noch aus, sagt die Karte
das oben; vorbereiten lässt sich trotzdem alles.

Die breite Karte **„Vorschläge und Zugriffe“** zeigt die **offenen Vorschläge**
mit ihrer Zahl (angelegt, Schlüssel, Art, Vorschlag samt Zähler in der App bzw. Anbieter
laut Dokument, gültig bis) mit **„Übernehmen“** und **„Ablehnen“**. „Übernehmen“ fragt mit
dem ganzen Satz zurück und trägt dann ein; „Ablehnen“ nennt den Vorschlag, danach kann der
Assistent ihn nicht mehr übernehmen. Warten Vorschläge, nennt die Übersicht ihre Zahl über
„Zu tun“. Vorschläge widerrufener Schlüssel stehen nicht mehr da. Darunter
das **Zugriffsprotokoll** (Zeit, Schlüssel, Programm, Aufruf, Ergebnis, Dauer),
neueste zuerst, ab 51 Einträgen zum Blättern. „Aktualisieren“ lädt beides neu.
Mitglieder sehen die drei Karten nicht.

**Messkonzept (v3.9.0, Haushalt → Verbrauchsarten):** Die Karte
„Messkonzept“ fragt „PV, Wärmepumpe oder Wallbox mit eigenem Tarif?“ und öffnet mit
**„Messkonzept einrichten“** den Assistenten aus §12, auch in der öffentlichen
Demo (dort speichert er nichts).

![Einstellungen mit Suche und „Für dich“](../ui/screenshots/einstellungen.png)

![Haushalt → Zähler: alle Zähler an einem Ort](../ui/screenshots/haushalt.png)

![Verbindungen: Daten holen, Daten geben, Zugang von außen](../ui/screenshots/verbindungen.png)

![Verbindungen → KI-Assistenten](../ui/screenshots/ki-assistenten.png)

![Länderprofil übernehmen](../ui/screenshots/laenderprofil.png)

![Zugang und Sicherheit: Sicherheits-Check, Anmeldung, Einbetten, Hostnamen](../ui/screenshots/einstellungen-sicherheit.png)

---

## 12. Zähler & Verträge — inkl. Topologie (F1006)

Zähler-/Geräteverwaltung inkl. Zählertausch (Device-Kette) und
Vertragspflege (Arbeits-/Grundpreis-Historie, Abschläge, Boni,
Sonderzahlungen). Seit v2.5.3 verlangt der **Zählertausch** den Endstand,
zeigt den letzten bekannten Stand und fasst den Tausch vor dem Ausführen
zusammen. Ein **Vertrag** braucht Anbieter oder Tarif und mindestens einen
Arbeitspreis; der Beginn ist mit dem Tag nach der laufenden Bindung vorbelegt,
und bevor ein neuer Vertrag einen laufenden ablöst, fragt die App nach. Seit
v2.12.0 gelten die ersten Preiszeilen ab Vertragsbeginn und folgen ihm, bis
jemand ihr Datum ändert; eine vorbelegte Zeile ohne Betrag bleibt leer.
„Ab Beginn" (bis v2.11 „⇧ Start") setzt eine Zeile auf den Vertragsbeginn. Die
Vertragskarte zählt in der richtigen Pluralform („1 Arbeitspreis"), Löschen
steht als umrandeter Knopf da, und die Rückfrage nennt den Vertrag. Seit
**v3.12.0** trägt die Karte eines laufenden Vertrags **„Brief schreiben“**:
Antrag auf Abschlagsanpassung und Kündigung zum nächstmöglichen Termin, auch ohne
Hinweis ([Einen Brief schreiben](../anleitungen/brief-schreiben.md#2-briefe-an-der-vertragskarte-v3120)). Seit
v2.9.0 nimmt die **Kündigungsfrist** Monate, Wochen oder Tage, dazu die
**Kündigungsweise** (automatisch, zum Vertragsende, jederzeit zum Monatsende,
jederzeit zu jedem Tag) und den Haken **„Verlängert sich ohne Kündigung"** —
herausnehmen, wenn gekündigt ist. Ein Zähler, bei dem *aktiv* abgewählt ist,
zählt weiter in allen Summen, verschwindet aber aus der Erfassung und aus den
Warnungen. Unter
den Arbeitspreisen eines Gasvertrags rechnet **„Preis je m³ umrechnen“**
(v2.7.0) einen Preis je m³ oder Smc in ct/kWh um und trägt ihn ein. Bei
Öl/Pellets ist hier nur die Tank-/Lagerverwaltung relevant — beim Anlegen
und Bearbeiten eines Tanks werden **Tank-Kapazität** und **Anfangsbestand**
erfasst (statt eines kumulativen Zählerstands), seit v2.10.0 optional der
**Preis des Anfangsbestands** (leer = Preis der ersten Lieferung). Bei
kumulativen Zählern
lassen sich seit v2.6.0 die **Stellen des Zählwerks** pflegen — dann rechnet
die Auswertung einen Überlauf (99.999 → 0) richtig; die Gerätezeile zeigt
sie an.

**Heizgrenze (v3.9.0):** Bei Gas, Fernwärme, Heizwärme, Heizöl und Pellets hat
das Formular einen eigenen Block mit der Heizgrenze dieses Zählers (6 bis 22 °C).
Leer heißt: der Standard aus den Einstellungen, er steht als Platzhalter im Feld.
Die Erklärung sagt, was die Grenze ändert (Erwartung, Bereinigung, Prognose,
Saldo; bei Tanks die Verteilung der Lieferungen auf die Monate). Gibt es aus den
gemessenen Monaten einen Vorschlag, steht er darunter, mit einem Knopf, der ihn
ins Feld einträgt; gespeichert wird erst mit „Speichern“.

**Vertragsliste (v3.4.0):** Die Verträge einer Art (Kosten → Verträge →
„Verträge verwalten“) stehen in einer Ansicht, rückwärts durch die Zeit und
gruppiert: **Zukünftig**, **Aktuell** (auch verlängert), **Beendet (n)** —
ab drei Einträgen zum Aufklappen — und am Ende **„Angebote zum Vergleich –
rechnen nicht mit“** mit den Schattenverträgen und einem Verweis auf den
Tarifvergleich. In Zukünftig und Aktuell steht der späteste Beginn oben, in
Beendet das späteste Ende; ein Vertrag, den ein später begonnener abgelöst
hat, zählt als beendet. Jede Karte trägt die Statusmarke aus der Phase des
Servers (wie die Tabelle „Verträge & Abschläge“), die Jahre („2024–2025“,
„seit 2022“) und statt der Zählungen die Werte, die heute gelten:
„Arbeitspreis … ct/kWh · Grundpreis … €/Monat · Abschlag … €/Monat“ — bei
einem beendeten Vertrag die seines letzten Tages, bei einem künftigen die
seines ersten, dann mit „(Stand …)“. Die Zählungen („1 Arbeitspreis · 1
Grundpreis …“) zeigt die Stufe „Experte“. Bis v3.3 sortierte die Liste nur
nach Beginn: Ein Angebot für das nächste Jahr stand als „neuester Vertrag“
oben, der unbefristete Vertrag der Wärmepumpe unter den beendeten. Im
Vertragsdialog stehen die Preiszeilen (Arbeits-, Grundpreis, Abschlag, bei
Fernwärme Leistungs- und Messpreis, bei Wasser alle Preislisten) ebenfalls
neueste oben, und **„+ Zeile“** fügt oben ein; gespeichert wird weiter
aufsteigend.

**Verträge widersprechen sich (v3.11.0, GitHub #54):** Unter den Daten einer
Karte steht, was der Vertrag abrechnet: „Abgelöst: gilt bis …“ (ein später
begonnener Vertrag desselben Zählers gilt ab dem Folgetag) und „Verlängert seit
…“ bzw. „Verlängert bis …“ (beendet, ohne Kündigung fortgeschrieben). Dieselbe
Regel rechnen Vertragsstatus und Abrechnungsjahr. Widersprechen sich zwei
Einträge, steht an beiden Karten ein gelber Hinweis: Ein späterer Vertrag
beginnt mehr als 31 Tage vor dem eingetragenen Ende des früheren
(Überschneidung), ein späterer liegt ganz in einem früheren und endet mehr als
31 Tage vor ihm (die App rechnet danach mit dem späteren weiter), oder ein
Vertrag trägt wohl den Tarif einer anderen Verbrauchsart (Versorger, Tarif und
Arbeitspreis wie ein Vertrag einer anderen Art, ein Dokument aus dem
Posteingang einer anderen Art oder ein Arbeitspreis außerhalb des 0,4- bis
2,5-Fachen der anderen Verträge des Zählers; Kopie und Preis zählen nur
zusammen mit einer Überschneidung oder miteinander). Knöpfe: **„Ende von … auf
… setzen“** (der Vortag des späteren Beginns; danach passt der Eintrag zur
Rechnung, die Zahlen bleiben) und **„Beides stimmt“** (blendet den Hinweis
aus). Derselbe Hinweis steht als Empfehlung (Kategorie Vertrag) unter „Zu tun“
und erscheint als Meldung beim Speichern. Gerechnet wird weiter wie bisher:
Der spätere Beginn gewinnt. Im **Abrechnungsjahr** der Verbrauchsart steht über
dem Monatsschaubild „Angenommen: Vom … bis … rechnet die App mit … weiter,
obwohl … laut Eintrag bis … läuft“, wenn ein Vertrag nur durch Fortschreibung
rechnet, während ein anderer diese Zeit beansprucht, und „Die Abschläge sind
rund …-mal so hoch wie die Kosten“, wenn sie in einem abgeschlossenen
Abrechnungsjahr mindestens doppelt so hoch waren, jeweils mit „Verträge
prüfen“.

![Verträge widersprechen sich: Hinweis an beiden Karten mit „Ende von … auf … setzen“ und „Beides stimmt“](../ui/screenshots/vertragskonflikt.png)

![Verträge & Abschläge einer Verbrauchsart, die beendeten aufgeklappt, darunter die Angebote](../ui/screenshots/zaehler-vertraege.png)

**Ein Formularraster (v3.4.0):** Alle Dialoge — Vertrag, Zähler, Zählertausch,
Gruppe, Lieferung, Peilstand, Zeitraum, Termin, Angebot, Mietverhältnis und
Abrechnung — und das Formular „Laut Rechnung“ legen ihre Felder in dasselbe
Raster aus sechs Spalten: Datum und Zahl schmal, Text breit, Notiz über die
ganze Breite, am iPhone zwei Spalten. Beschriftung, Feld und Hinweis einer
Zeile stehen auf gleicher Höhe, auch wenn eine Beschriftung umbricht. Felder,
die zusammengehören, stehen in einem Kasten mit Überschrift; seine Felder
haben eine eigene Fläche, auch im Dunkelmodus. Listen mit Zeilen (Preise,
Boni, Sonderzahlungen, Zeitfenster, Vorauszahlungen, Posten) haben ein Raster
— Datum | Betrag | Zusatz | ✕ —, die Beschriftung steht nur über der ersten
Zeile. Der **Vertragsdialog** ordnet seine Kästen wie eine Rechnung: Vertrag →
Laufzeit und Kündigung → Arbeitspreis, Grundpreis, Abschlag → Netzentgelt
(§ 14a Modul 1 und Modul 3) → Boni → Sonderzahlungen → Gutschriften →
Notizen am Ende. Der **Wasservertrag** hat denselben Kasten Sonderzahlungen
nach seinen Boni (seit v3.5.0,
[#34](https://github.com/Bingerminger/energietracker/issues/34)). Die Zeitfenster für Modul 3 nehmen „von“ und „bis“ gleich
entgegen (auch „6“ oder „1530“, die App schreibt daraus 06:00 bzw. 15:30). Der
**Zählerdialog** beginnt mit Name, Symbol, Rolle und Erfassung, dann Gerät,
Aufbau, Marktlokation, Anlage, Zäsuren, Notizen.

![Vertragsdialog im Formularraster](../ui/screenshots/vertragsdialog.png)

**Rolle und Erfassung (v3.1.0):** Der Zählerdialog hat bei Strom, Wasser,
PV-Erzeugung und Heizwärme die Auswahl **„Rolle“** mit einem Hinweis darunter
— sie ersetzt die frühere Checkbox „Heizstrom (Wärmepumpe)“:

| Art | Rollen |
|---|---|
| Strom | Haushalt · Wärmepumpe (Heizstrom) — zählt in der Effizienzkennzahl · Wallbox |
| Wasser | Kaltwasser · Warmwasser — die App weist zusätzlich die Wärme dafür aus · Garten |
| PV-Erzeugung | Erzeugung · Speicher (Ladung) · Speicher (Entladung) |
| Heizwärme | Verbrauch der Wohnung · Wärmemenge der Wärmepumpe — zählt nicht als Heizenergie, sonst stünde sie neben dem Heizstrom doppelt |

Bei allen Arten mit Zählerständen kommt **„Erfassung“** dazu: „Zählerstände“
oder „Verbrauch je Zeitraum“ — „für Werte, die schon als Verbrauch vorliegen –
etwa die monatliche Verbrauchsinfo des Messdienstes. Wechseln geht, solange
der Zähler keine Daten hat.“ Die Zählerkarte trägt dann die Marke „je
Zeitraum“, ebenso jede Rolle außer der Standardrolle. Ein Zähler mit
Verbrauch je Zeitraum hat keinen Zählertausch; „CSV-Import“ öffnet bei ihm den
Import von Zeiträumen: je Zeile ein Monat und der Verbrauch oder `von; bis;
Verbrauch; Notiz`, Kopfzeile optional, mit Vorschau („N Zeiträume lassen sich
einlesen“); überlappende Zeiträume werden übersprungen und gemeldet
([Heizwärme](../verstehen/15-waerme.md)).

**Markt- und Messlokation (v3.1.0):** Außer bei Heizöl und Pellets hat der
Zählerdialog die Felder **„Marktlokations-ID (MaLo)“** und
**„Messlokations-ID (MeLo)“** mit dem Hinweis „Für den Lieferantenwechsel,
steht auf der Rechnung. MaLo: 11 Ziffern; MeLo: 33 Zeichen ab „DE“.“ Eine
falsche ID — etwa eine MaLo-ID mit falscher Prüfziffer — lehnt die App mit
einer Meldung ab. Die MaLo-ID erscheint in der Wechselentscheidung unter „Für
den Wechsel bereithalten“ (§7).

**Zählwerk und Elternzähler (v3.9.0):** Bei Strom und PV-Einspeisung hat der
Zählerdialog das Feld **„Zählwerk (OBIS-Kennzahl)“** mit Vorschlägen (1.8.0
Bezug, 1.8.1 Bezug HT, 1.8.2 Bezug NT bzw. 2.8.0 Einspeisung) und dem Hinweis,
je Zählwerk einen Zähler mit derselben Zählernummer anzulegen. Die Zählerkarte
zeigt „Zählwerk 1.8.1“. Unter „Elternzähler“ steht jetzt, was er bewirkt: „Hat
dieser Zähler einen eigenen Vertrag, rechnet der Vertrag des Elternzählers nur
den Rest. Ohne eigenen Vertrag ist er eine Aufschlüsselung.“ Legst du einen
Vertrag an einem Subzähler an, nennt der Vertragsdialog in einem Satz, was sich
am Elternzähler ändert.

**Abschlag im Rhythmus (v3.9.0):** Jede Zeile des Abschlagsplans hat die
Auswahl **„Rhythmus“** (jeden Monat, alle 2 Monate, alle 3 Monate); der Betrag
heißt dann „€ je Termin“. Kam der Plan aus einer Rechnung, steht darunter
„Termine laut Rechnung: …, danach jährlich zu denselben Tagen“
(*v3.14.0*: decken die Termine kein ganzes Jahr, „…, danach im Takt des Plans
(angenommen), bis du den neuen Plan einträgst“; die Vertragskarte sagt dann
„Abschlagsplan endet am …: Trag den neuen Plan aus der Rechnung ein.“); ein
anderer Rhythmus nimmt die Termine weg. *(v3.14.0)* Termine ohne Rhythmus
(ungleiche Abstände) zeigen den Betrag „je Termin“ statt „/Monat“. Der Wasservertrag hat dazu das Feld
**„Grundpreis Schmutzwasser (€/Monat)“**, und sein Abschlagsplan zählt ebenfalls
je Termin ([Wasser](../verstehen/03-wasser.md#abschläge-alle-zwei-oder-drei-monate-v390)).

**Fernwärme (v3.1.0):** Der Vertragsdialog der Fernwärme hat zwei weitere
Preislisten mit Stichtag — **„Leistungspreis“** (€ je kW und Jahr) und
**„Messpreis“** (€ je Jahr) — und die Feldgruppe **„Fernwärme: Anschluss und
Kennwerte“** mit „Anschlussleistung (kW)“, „CO₂-Faktor des Netzes (g/kWh)“ und
„Primärenergiefaktor“ samt Hinweis, wo die Werte stehen
([Fernwärme](../verstehen/04-fernwaerme.md#feste-kosten-leistungs--und-messpreis-v310)).

**Gruppenvertrag (v3.1.0):** Bei Gas, Strom und Fernwärme führt die Auswahl
„Zähler“ im Vertragsdialog zusätzlich **„Zählergruppen (ein Vertrag für
alle)“** — jede Gruppe mit Mitgliedern. Mit einer Gruppe erscheint
**„Arbeitspreis je Zähler (z. B. HT/NT)“**: je Mitglied eine Preisliste mit
Stichtag, leer gilt der Arbeitspreis oben. Die Vertragskarte nennt dann
„Zählergruppe: …“ statt des Zählers
([Gruppenvertrag](../verstehen/13-meter-topologie.md#gruppenvertrag-v310)).

**Reduziertes Netzentgelt (v3.1.0):** Der Stromvertrag hat die Preisliste
**„Reduziertes Netzentgelt (§ 14a EnWG, Modul 1)“** in € je Jahr, mit
Stichtag ([Strom](../verstehen/02-strom.md#steuerbare-verbraucher-v310)).

**Zeitvariables Netzentgelt (v3.3.0):** Nach den Preislisten steht im
Stromvertrag, Stufe Experte, der Abschnitt **„§ 14a Modul 3: zeitvariables Netzentgelt“** mit dem
Hinweis „Standardtarif und Zeitfenster aus dem Preisblatt deines
Netzbetreibers (Netzentgelt je kWh). Ein Fenster über Mitternacht sind zwei
Fenster. Ausgewertet unter Auswertungen → Flexibilität.“ Felder:
„Standardtarif (ct/kWh)“ und je Zeitfenster „Quartale“ (Q1–Q4 zum
Ankreuzen, neu alle vier), „Von“, „Bis (HH:MM, auch 24:00)“ und „ct/kWh im
Fenster“, dazu ✕ „Zeitfenster entfernen“ und **„+ Zeitfenster“**. Bleiben
Standardtarif und Fenster leer, hat der Vertrag kein Modul 3. Ungültige
Angaben lehnt die App mit „Zeitfenster für Modul 3 ungültig (…): Quartale 1–4,
Zeiten HH:MM mit Von vor Bis, Preise 0–100 ct und ein Standardtarif.“ ab
([API](api.md#verträge-zeitvariables-netzentgelt-modul-3-v330-additiv)). Saldo
und Prognose ändern sich dadurch nicht.

**Gutschriften des Direktvermarkters (v3.1.0):** Der Vertragsdialog der
Einspeisung hat den Abschnitt **„Gutschriften des Direktvermarkters“** mit
„Von“, „Bis einschließlich“ und „Betrag“ je Zeile und „Gutschrift hinzufügen“
([PV §11](../verstehen/12-pv.md#11-gutschriften-des-direktvermarkters-v310)).

**Monatspreise importieren (v3.1.0):** Auf der Karte eines echten Vertrags
(nicht bei Wasser und Einspeisung) liest **„Monatspreise importieren“** eine
Datei `Monat;ct/kWh[;Grundpreis]`. Die Vorschau „Monatspreise übernehmen“ nennt
die Monate („Die Datei enthält Preise für … Monate …“) und übersprungene
Zeilen; „Übernehmen“ trägt je Monat einen Arbeitspreis (und Grundpreis) ab dem
Ersten ein ([Strom](../verstehen/02-strom.md#dynamische-tarife-v310)).

**PV-Anlage und Wärmepumpe im Zählerdialog (v3.1.0):** Bei PV-Erzeugung die
Feldgruppe **„PV-Anlage“** mit „Balkonkraftwerk (Steckersolargerät, ohne
Einspeisezähler)“, „Investition (brutto)“, „In Betrieb seit“ und
„Speicherkapazität (kWh)“ samt Hinweisen. Bei Heizwärme mit der Rolle
„Wärmemenge der Wärmepumpe“ die Auswahl **„Stromzähler der Wärmepumpe“** —
Stromzähler mit der Rolle Wärmepumpe zum Ankreuzen.

**Einspeisung in der Kaskade im Zählerdialog (v3.10.0):** Bei PV-Einspeisung
ab „Erfahren“ die Feldgruppe **„Einspeisung in der Kaskade“** mit der Auswahl
**„Einspeisezählwerk von“**: „Hausanschluss (Einspeisung ins Netz)“ oder ein
Stromzähler hinter einem anderen. Die Zählerkarte trägt dann das Schild
„Zählwerk in der Kaskade“; der Zähler zählt nicht als Einspeisung ins Netz
([Use-Case H](../anleitungen/anwendungsfaelle.md#einspeisung-in-der-kaskade)).

**Zeitreihe importieren (v3.1.0):** Jede Zählerkarte einer Art mit
Zählerständen trägt den Knopf **„Zeitreihe importieren“**. Der Dialog
„Zeitreihe aus einem Portal: …“ zeigt nach „Datei wählen“ die ersten Zeilen
und fragt „Kopfzeilen“, „Spalte Datum (und Uhrzeit)“, „Spalte Uhrzeit (falls
getrennt)“, „Spalte Wert“, „Die Werte sind“ (Verbrauch je Intervall oder
Zählerstände), „Einheit der Werte“, „Zeitstempel bezeichnet“ (Beginn oder Ende
des Intervalls) und „Startwert (Zählerstand)“. „Vorschau“ nennt Tage,
Zeitraum und Summe; „Übernehmen“ schreibt und merkt sich die Zuordnung je
Zähler im Browser ([Zeitreihen aus Portalen](../anleitungen/daten-aus-portalen.md)).
Seit v3.3.0 behält „Übernehmen“ Werte im Takt von 15, 30 oder 60 Minuten
zusätzlich je Viertelstunde — für Auswertungen → Flexibilität; die Vorschau
nennt sie in einer Zeile „Dazu {Anzahl} Werte je Viertelstunde (Takt {N}
Minuten). Ausgewertet werden sie unter Auswertungen → Flexibilität.“

**Mindestlaufzeit über 24 Monate (v3.1.0, seit v3.11.0 nach Art):** Endet die
Mindestlaufzeit eines Strom- oder Gasvertrags mehr als 24 Monate nach seinem
Beginn, zeigt die App nach dem Speichern den Hinweis „Die Mindestlaufzeit ist
länger als 24 Monate. Bei Strom und Gas lässt das Gesetz in Verbraucherverträgen
mit vorformulierten Bedingungen keine längere Erstlaufzeit zu (§ 309 Nr. 9
BGB).“ Bei Fernwärme kommt ein Hinweis erst über zehn Jahren (§ 32
AVBFernwärmeV), bei Wasser keiner. Gespeichert wird der Vertrag trotzdem.
*(v3.15.0)* Beide Hinweise nennen deutsches Recht und kommen nur mit dem Land
Deutschland.

**Versorgungsart und Herkunft eines Preises (v3.11.0):** Der Vertragsdialog
fragt bei Strom und Gas „Versorgungsart“ (Grundversorgung, Sondervertrag oder
nicht angegeben; steht auf der Rechnung). Unter jeder Zeile von Arbeits- und
Grundpreis stehen ab „Erfahren“ „Schreiben vom“ (Datum des Briefs, mit dem der
Versorger die Preise ändert) und „USt %“ (Steuersatz im Preis). Daran erkennt
die App eine Preisänderung des Versorgers, einen vereinbarten Stufenpreis und
eine reine Steueränderung.

**Meter-Topologie:** Subzähler werden unter ihrem Elternzähler eingerückt
dargestellt, Gruppen als aufklappbarer Sammeleintrag; **„Zu Gruppe
zusammenfassen"** (bis v2.11 „Zähler zusammenführen") fasst mehrere bestehende
Zähler zu einer Gruppe zusammen — die Zähler bleiben getrennt, die Gruppe
zeigt die Summe. Fehlt die Auswahl oder der Name, steht das am Feld. Pro Zähler
lässt sich hier auch der HA-Alias (`external_id`) setzen.

**CSV-Import mit Vorschau (v2.12.0):** Die Dateiauswahl liest nur. Die
Vorschau zeigt jede Zeile mit ihrer Wirkung — neu, ersetzt den vorhandenen
Stand (mit altem Wert) oder unverändert — und den Rückfragen der Erfassung:
Rückgang, Sprung, Größenordnung, Zukunft, doppeltes Datum. Auffällige Zeilen
stehen immer in der Liste, unauffällige bis 50. Erst „N Zeilen importieren"
schreibt; „Andere Datei wählen" beginnt von vorn. *(v3.13.0)* Bei Heizarten misst
der Sprung wie in der Erfassung am Wetter; die Erwartung kommt für alle Zeilen in
einer Anfrage ([Zählerstände → Nach dem Wetter](../verstehen/11-zaehlerstaende.md#nach-dem-wetter-v3130)).

Seit v3.1.0 liest der Import Tabellen in jeder Sprache der App: Spaltennamen
wie „Date“, „Index“ oder „Lectura“, das Datum als `TT.MM.JJJJ`, `TT/MM/JJJJ`,
`TT-MM-JJJJ` oder `JJJJ-MM-TT`, „geschätzt“ als Ja der Sprache. Ein Datum mit
dem Monat vor dem Tag (`01/15/2026`) deutet er nicht um, sondern meldet die
Zeile. Das Beispiel unter dem Dateifeld und die Beispiel-CSV stehen in der
Sprache der Oberfläche.

![Vorschau des CSV-Imports](../ui/screenshots/import-vorschau.png)

**Messstellenbetrieb (v3.11.0, nur Strom):** Der Zählerdialog hat den Abschnitt
„Messstellenbetrieb“ mit „Messeinrichtung“ (konventioneller Zähler, moderne
Messeinrichtung, intelligentes Messsystem, weiß nicht) und
„Messstellenbetreiber“ (grundzuständig, frei gewählt, weiß nicht); am
Einspeisezähler „Leistung der Anlage (kW)“. Beides braucht der Hinweis
[Messentgelt über der Obergrenze](../verstehen/17-rechte.md#6-messentgelt-über-der-obergrenze).

### Assistent „Messkonzept einrichten“ *(v3.9.0, GitHub #40)*

Erreichbar über **„Messkonzept einrichten“** auf der Zählerseite von Strom und
den PV-Arten, über die Karte „Messkonzept“ unter Haushalt →
Verbrauchsarten und über den Punkt **„Messkonzept“** der Liste „Erste
Schritte“ (Gruppe Experte); die Ersteinrichtung (§16) führt seit v3.14.0 nicht
mehr dorthin. Er
fragt nach dem Aufbau, nicht nach dem Namen des Messkonzepts, denn die Namen
wechseln je Netzbetreiber. Fünf Schritte, „Schritt 2 von 5“ in der Fußleiste:

1. **Was hängt an deinem Stromanschluss?** PV-Anlage, Batteriespeicher, ein
   Gerät mit eigenem Tarif (Wärmepumpe oder Wallbox) und „Zwei Tarifzeiten
   (HT/NT)?“ (nein, an jedem Bezugszähler, nur am Zähler des Geräts).
   *(v3.14.0)* Solange das Messkonzept nicht eingerichtet ist, sind die Antworten
   aus „Womit?“ vorbelegt (`setup_equipment`: PV, Speicher), mit dem Satz
   „Vorbelegt aus deinen Antworten unter „Womit?“: …“; die Rollen vorhandener
   Zähler gehen vor. Wärmepumpe (vor E-Auto als Wallbox) mit eigenem Tarif ist
   ein **Vorschlag**: markiert, mit „Ja, mit eigenem Tarif“ und „Nein, gehört zum
   Haushalt“; weiter geht es erst nach einer Antwort (auch einer eigenen Wahl).
   „Womit?“ fragt nicht nach Tarif oder Zähler, angelegt wird nichts ungefragt.
2. **Wie hängen die Zähler?** Karten mit Schaltbild: mit einem Gerät mit
   eigenem Tarif „Zwei Zähler nebeneinander“, „Subzähler dahinter“ und
   „Kaskade“, ohne ein solches Gerät nur „Ein Zähler für alles“. Jede Karte sagt
   in einem Satz, was welcher Zähler misst und welcher Vertrag was rechnet.
3. **Welche Zähler gibt es?** Name und Zählernummer je Stelle, die Kennzahl der
   Zählwerke vorbelegt; einen vorhandenen Zähler wählst du aus, statt ihn
   doppelt anzulegen, er erscheint dann unter seinem Namen. Ein neuer Zähler
   bekommt „Eingebaut am“ (leer: ab Beginn seines Vertrags, sonst heute) und
   den Stand beim Einbau, bei HT/NT je Zählwerk. Dieser Stand wird die erste
   Ablesung am Einbautag; der Verbrauch zählt ab dann.
4. **Welche Verträge gibt es?** Beginn, Arbeitspreis (bei HT/NT je Zählwerk),
   Grundpreis und Abschlag; leer lassen geht auch. Ein laufender Vertrag an
   einem vorhandenen Zähler steht mit Anbieter und Beginn da und bleibt, wie er
   ist; bei der Rest-Abrechnung steht „Rechnet nur den Rest: … minus …“.
5. **Das legt der Assistent an:** das Schaltbild deiner Anlage mit Legende und
   die Liste der Schritte. Ein Hinweis nennt mit Datum, ab wann der Vertrag des
   Elternzählers nur noch den Rest rechnet, auch rückwirkend, wenn der neue
   Vertrag schon begonnen hat, und ob ein Vertrag vor dem Einbau beginnt.
   „Anlegen“ legt vorher eine Sicherung des Stands an.

Die Schaltbilder sind Strichzeichnungen in den Farben der Verbrauchsarten, hell
wie dunkel; ein Bildschirmleser liest ihren Namen („Schaltbild: Kaskade“).
Hindernisse (etwa ein Zähler mit eigenen Subzählern, der selbst dahinter hängen
soll) nennt die Zusammenfassung; „Anlegen“ ist dann gesperrt. In der
öffentlichen Demo ist die Vorschau für den Aufbau des Beispielhaushalts
vorberechnet. Ein anderer Aufbau ergibt „In der Demo ist die Vorschau nur für
den Aufbau dieses Beispielhaushalts vorberechnet.“, und „Anlegen“ speichert
nichts
([Anwendungsfall H](../anleitungen/anwendungsfaelle.md#h--kaskade-mit-wärmepumpe-htnt-und-pv-v390),
[Meter-Topologie](../verstehen/13-meter-topologie.md#3-zusammenspiel--datenmodell)).

![Assistent „Messkonzept einrichten“: Aufbau wählen](../ui/screenshots/messkonzept.png)

---

## 13. PV — Einspeisung & Erzeugung (F1005)

Eigene Ansicht für Photovoltaik: Einspeisezähler (Vergütung als Erlös),
Erzeugungszähler, **Strom-Saldo** (Netzbezug − Einspeisung) und
**Autarkiequote/Eigenverbrauch**. Seit v2.10.0 zeigt die Erzeugung
„Erzeugung" und vermiedenes CO₂ statt „Verbrauch" und Emission, ohne
Kostenkachel; im Tarifwechsel der Einspeisung steht die höhere Vergütung
vorn. PV-Verbrauchsarten haben keinen
Default-Zähler — wer keine Anlage hat, sieht keine Phantom-Zähler.

**Seit v2.13.0** spricht die Einspeisung durchgehend von Vergütung: Die
Monatstabelle führt „Erlös“ statt „Kosten“ und keine Abschlagsspalten, die
Vertragstabelle „Vergütung“ und „Erhalten“ statt „Verbraucht“ und „Bezahlt“,
und ein offener Anspruch ist grün statt rot (Legende „+ Guthaben,
− Rückforderung“). Vermiedenes CO₂ steht ohne Minus da — das Wort
„vermieden“ trägt die Richtung, wie im Jahresbericht. Bei beiden PV-Arten entfallen
Temperatur und Heizgradtage; Anomalien und Vorjahresvergleich werten weniger
Einspeisung als Rückgang, nicht als Ersparnis.

**Energiefluss (v2.16.0):** Beide PV-Seiten zeigen je Monat, wohin der
Sonnenstrom ging — selbst genutzt und eingespeist, gestapelt zur Erzeugung —
und als Linie, was trotzdem aus dem Netz kam. Die Kurzbeschreibung summiert nur
Monate mit Daten aller drei Zähler.

**Speicher, Amortisation, Hinweise (v3.1.0):** Die Ansicht der PV-Erzeugung
zeigt, wo die Daten es hergeben:

- **„Speicher {Jahr}“** — „Geladen“, „Entladen“, „Wirkungsgrad“ mit „Verluste
  … kWh“ und „Vollzyklen“ (nur mit Speicherkapazität);
- **„Sonnenstrom je Strang {Jahr}“** *(v3.10.0, nur mit Einspeisezählwerk in
  der Kaskade)* — je Strang die Rolle („Haushalt“, „Wärmepumpe (Heizstrom)“)
  mit dem selbst genutzten Sonnenstrom und dem Namen des Zählers, darunter,
  woraus gerechnet wird und aus wie vielen Monaten; ist ein Strang in
  verteilten Monaten geschätzt, steht ≈ vor dem Wert und der Satz „Davon sind …
  Monate aus verteilten Ablesungen …“; ein Hinweis nennt Monate, in denen alle
  Stände gemessen sind und ein Zähler weiter vorn trotzdem mehr zurückzählte als
  der dahinter;
- **„Amortisation“** — „Investition“, „Nutzen bisher“ mit „zuletzt … im Jahr“
  und „Zurück seit“ bzw. „Zurück voraussichtlich“ mit „rund … Jahre“, darunter,
  was der Nutzen enthält und was nicht; *(v3.15.1)* bei weniger als zwölf Monaten
  „aus … Monaten hochgerechnet“, bei Lücken „Ohne … Monate: Strompreis fehlt.“ mit
  „Arbeitspreis im Vertrag eintragen“ bzw. „… Stromzähler nicht abgelesen.“; ist kein
  Monat bekannt, steht kein Betrag;
- bei einem Balkonkraftwerk ohne Einspeisezähler „Balkonkraftwerk:
  Eigenverbrauch angenommen mit … % der Erzeugung (Einstellungen).“;
- in Deutschland bei Inbetriebnahme ab dem 25.02.2025 der Hinweis zu § 51 EEG
  (keine Vergütung bei negativem Börsenpreis, unter 100 kW ab dem Jahr nach
  dem Einbau eines intelligenten Messsystems).

Mehr in [PV §7–10](../verstehen/12-pv.md#7-speicher-v310).

![PV](../ui/screenshots/pv.png)

---

## 14. Anmeldung (v2.6.0, opt-in)

Nur bei eingeschalteter Anmeldung: ein schlichter Anmeldebildschirm mit
Passwortfeld und dem Hinweis, wie man bei vergessenem Passwort wieder
hereinkommt. Nach der Anmeldung bleibt der Browser 30 Tage angemeldet; die
Kopfleiste trägt dann einen Knopf **Abmelden** (er verwirft auch die
Offline-Daten dieses Browsers). Läuft eine Sitzung ab, erscheint der
Bildschirm statt einer Reihe von Fehlermeldungen. Einrichtung und Hintergründe:
[Sicherheit & Netzbetrieb](../betrieb/sicherheit.md).

**Name (v3.2.0):** Sind unter Einstellungen → Zugang und Sicherheit Personen angelegt
(`named_login` in `GET /api/session`), steht über dem Passwort das Feld
**„Name“**, und der Cursor beginnt dort. Groß- und Kleinschreibung zählen
beim Namen nicht. Ein leeres Namensfeld meldet mit dem bisherigen Passwort
der Installation an, solange es den ersten Verwalter „admin“ noch gibt. Der
Hinweis darunter heißt dann „Passwort vergessen? Eine Person, die die
Installation verwaltet, setzt es unter Einstellungen → Zugang und Sicherheit neu.“ Im
Proxy-Modus meldet der vorgeschaltete Dienst an; die App erkennt die Person
an dem Namen, den er meldet
([Benutzer im Haushalt](../anleitungen/benutzer.md)).

**Offline-Hinweis:** Kommen Daten aus dem Offline-Speicher der installierten
App, zeigt die Kopfleiste „Offline: Stand vom …“. Änderungen ohne Verbindung
meldet die App als „Nicht gespeichert. Keine Verbindung zum Energietracker."

![Anmeldung](../ui/screenshots/anmeldung.png)

---

## 15. Hilfe (v2.13.0)

Erreichbar über die Fußzeile der Seitenleiste, am iPhone unter „Mehr“
(`#/help`). Ganz oben seit v3.12.0 der Link zum [Wegweiser](../einstieg/wegweiser.md) (`#/help/setups`), darunter seit
v3.14.0 **„So richtest du ein“** (`#/help/map`, Knopf **„Karte öffnen“**): die Prozesskarte des Einstiegs mit allen Stationen
zum Aufklappen (Frage, Antworten mit ihrer Auswirkung, ⓘ), den Abzweigen (`#/help/map/u-d` springt zur Unterkarte),
dem Hauszustand und den drei Stufen. **„Du bist hier“** markiert die Stelle aus dem Zustand des Hauses; **„Wo bin ich?“**
im Hauszustand öffnet sie (`#/help/map?at=<Zustand>`), und von dort führt **„Zur Liste …“** zur Liste unten. Dieselbe Karte
steht in der Doku ([So richtest du ein](../einstieg/so-richtest-du-ein.md)).
Vier Karten, seit v3.2.0 die Anwendungsfälle und das Glossar:

- **Erste Schritte:** *(seit v3.14.0 neu gefasst)* dieselbe Liste wie im
  Willkommen, nach Gruppen (Grundlagen, Erfahren, Experte, Wege für deine
  Werte), mit Häkchen aus den Daten; hier immer, auch wenn sie auf der
  Übersicht ausgeblendet ist. Stehen die Grundlagen, sagt sie „Die Grundlagen
  stehen.“
- **Dokumentation:** seit v3.4.0 oben **„Handbuch öffnen“** (der Index dieses
  Handbuchs), darunter Einstieg, häufige Fragen, Glossar, „Einrichten,
  Beispielhaushalte und Stufen“
  ([Einrichten und Nutzungsstufen](../einstieg/einrichtung.md)),
  „Anwendungsfälle“ ([Anwendungsfälle](../anleitungen/anwendungsfaelle.md)),
  Home-Assistant-Anleitung und Fehlersuche. Alle öffnen **in der App** (bis
  v3.3 auf GitHub, und zwar im Stand von `main`) — auf Deutsch in deutscher
  Oberfläche, sonst auf Englisch, mit Hinweis, wenn die eigene Sprache fehlt.
  Ein Satz darunter sagt, dass das Handbuch auf dem eigenen Server liegt, zur
  Version passt und ohne Internet öffnet.
- **Fragen und Fehler:** GitHub-Issues und der Verweis auf die Diagnose unter
  Einstellungen → System, deren Angaben eine Meldung braucht.
- **Deine Daten:** Alles bleibt auf dem eigenen Server — keine Konten, keine
  Werbung, keine Telemetrie. Nach außen spricht die App nur mit Open-Meteo:
  beim täglichen Wetterabgleich (Standort auf rund 1 km gerundet) und bei der
  Ortssuche — und, nur wenn eingetragen, mit dem eigenen Texterkennungsdienst
  im Heimnetz (v3.1.0) und mit evcc im Heimnetz (v3.2.0) — und, nur auf
  Knopfdruck („Von SMARD laden“ unter Wechsel prüfen), mit SMARD für die
  Börsenstrompreise (v3.1.0). Seit v3.9.0 nennt die Karte auch die
  Benachrichtigungen an Home Assistant (was hinausgeht und wohin) und das
  Auslesen im Posteingang über einen Cloud-Dienst (PDF oder Text, nach
  Rückfrage); beide sind aus, bis jemand sie einschaltet, der die Installation
  verwaltet.
- **Anwendungsfälle (v3.2.0):** eine eigene Karte zwischen den Karten oben
  und dem Glossar, in allen Sprachen der App — die Dokumentation gibt es nur
  auf Deutsch und Englisch. Seit v3.4.0 alle sieben Fälle der
  [Anleitung](../anleitungen/anwendungsfaelle.md) (A–G: WG mit geteilten
  Zählern, Smart Home mit Home Assistant, PV-Haushalt mit Wärmepumpe,
  Vermieter mit mehreren Einheiten, Wallbox und Dienstwagen, **„Fernwärme
  oder Heizwärme?“**, **„Steuern mit evcc oder Home Assistant“**), seit v3.9.0
  als achter Fall **„Kaskade mit Wärmepumpe, HT/NT und PV“** (H), und
  **„Erst einfach, später alles“** (die Nutzungsstufen), je mit Titel, kurzer
  Erklärung und **„Im Handbuch weiterlesen“** — der Sprung führt genau in den
  Abschnitt, auf Deutsch oder Englisch. Darunter **„Beispielhaushalt
  ansehen“** — führt zu den Einstellungen mit „Neu einrichten“ unter Für dich —
  und „Anwendungsfälle“ zur ganzen Anleitung.
- **Begriffe:** seit v3.1.0 43 Einträge (in v2.13.0 33) in allen sieben Sprachen mit Suche. Dieselben
  Texte öffnet das ⓘ in der App; `#/help?term=hdd` springt zu einem Begriff.
  Seit v3.1.0 steht unter Rechnungsbegriffen, wie die Rechnung des
  eingestellten Landes sie nennt („Auf deiner Rechnung (Frankreich):
  „Mensualité““).

![Hilfe](../ui/screenshots/hilfe.png)

Seit v3.11.0 führt die Liste der Doku-Links auch zu
[Deine Rechte als Kunde](../verstehen/17-rechte.md).

<!-- doc-claim: help-folds -->
**Seit v3.14.0 ist die Hilfe anders aufgebaut** (das Bild oben zeigt noch den Stand davor):

- **Suche oben:** Sie sucht ab zwei Zeichen: auf dieser Seite sofort (Begriffe, Anwendungsfälle, Erste Schritte),
  kurz danach im ganzen Handbuch in der Sprache der Seite. Die Fundstellen im Handbuch stehen unter dem Suchfeld, je mit Seite,
  Abschnitt und einem Ausschnitt. **Ein Tipp führt in den Abschnitt, der Begriff ist dort markiert.**
- **Kacheln mit Summen:** Erste Schritte (so viele Grundlagen sind geschafft), Was Energietracker kann, Wegweiser,
  So richtest du ein, Handbuch, Anwendungsfälle und Begriffe.
- **Was Energietracker kann** (`#/help/functions`): jede Funktion der App in den Gruppen des Menüs, je Zeile mit dem,
  was davon ein KI-Assistent, Home Assistant und weitere Anbindungen können. Suche oben, Filter je Spalte, Summen und
  Gruppen zum Aufklappen; ein Zeichen antippen zeigt, was genau geht. Dieselbe Liste steht als
  [Seite im Handbuch](funktionsliste.md).
- **Abschnitte zum Aufklappen:** Erste Schritte, Dokumentation, Anwendungsfälle, Begriffe, Fragen und Fehler, Deine
  Daten. **Beim Öffnen der Seite sind alle zugeklappt.** Ein Sprung (`#/help?term=hdd`, „Wo bin ich?“ zur Liste) und
  ein Treffer der Suche öffnen ihren Abschnitt. „Alle aufklappen“ und „Alle zuklappen“ stehen neben der Suche.
- Auch im Wegweiser ist „Im Detail“ beim Öffnen in jeder Stufe zugeklappt. Wegweiser und „So richtest du ein“ haben
  die Suche oben; ein Treffer öffnet „Im Detail“ oder seine Station.

### Handbuch in der App (v3.4.0)

`#/help/doc/<pfad>` zeigt eine Seite dieses Handbuchs, geladen vom eigenen
Server in der Fassung der laufenden Version — dieselben Dateien wie auf GitHub
für diesen Tag. Ohne Internet öffnet sie trotzdem; Seiten, die schon einmal
offen waren, auch ohne Verbindung zum Server (Service Worker).

- **Kopfzeile:** „Hilfe › Handbuch“ und der Umschalter **Deutsch | English**,
  wenn es die Seite in beiden Sprachen gibt; eine Sprungmarke bleibt beim
  Umschalten erhalten.
- **Hinweis** in Französisch, Italienisch, Spanisch, Portugiesisch und
  Niederländisch: Das Handbuch gibt es auf Deutsch und Englisch, die App zeigt
  die englische Fassung.
- **Inhalt:** ein aufklappbares Inhaltsverzeichnis der Überschriften (ab drei
  Abschnitten); ein Tipp springt zum Abschnitt, ohne die Seite neu zu laden.
  Seit v3.14.0 ist es beim Öffnen der Seite zugeklappt.
- **Abschnitte zum Aufklappen (v3.14.0):** Jede Überschrift der zweiten Ebene ist der Kopf eines Abschnitts.
  **Beim Öffnen der Seite sind alle zugeklappt,** der Text davor bleibt offen. Ein Sprung auf eine Stelle
  (Inhaltsverzeichnis, Verweis aus einer anderen Seite, ⓘ in der App) öffnet ihren Abschnitt. Seiten mit weniger als
  zwei Abschnitten oder weniger als 1500 Zeichen Text in den Abschnitten bleiben offen. Folgen vor der ersten
  Überschrift auf den ersten Absatz noch 1500 Zeichen Text oder mehr, stehen sie in einem eigenen Abschnitt
  „Überblick“, ebenfalls zugeklappt. **Auf Papier steht alles offen.**
- **Suche (v3.14.0):** oben auf der Seite. Fundstellen sind markiert, ihre Abschnitte offen, Enter springt zur
  nächsten Stelle. Daneben „Alle aufklappen“ und „Alle zuklappen“.
- **Text:** Überschriften, Listen, Tabellen, Code, Zitate und Bilder wie auf
  GitHub. Breite Tabellen und Codeblöcke scrollen in sich, die Seite bleibt am
  iPhone so breit wie der Bildschirm.
- **Links:** Verweise innerhalb der Doku, auf die Änderungen (CHANGELOG), die
  Lizenz und die Hinweise zu Sicherheit und Mitwirken bleiben in der App.
  Andere Dateien des Projekts (Roadmap, Vorlagen, Beispieldaten) öffnen GitHub
  im Tag dieser Version, fremde Seiten einen neuen Tab.
- Eine Seite, die es nicht gibt, meldet das mit dem Weg zurück ins Handbuch; ein
  alter Pfad (vor v2.14.0) führt zur neuen Seite.

Alle Wege dorthin — die Hilfe, „Anleitung“ an Home Assistant, Einrichtung,
Benutzern, evcc und Flexibilität — öffnen in der App. Nach GitHub führen nur
noch „Zum GitHub-Projekt“, der Link in der Seitenleiste und der Quellcode der
Version unter Einstellungen → System. Technik: [Doku in der App](api.md#doku-in-der-app-get-apidocs-v340).

![Handbuch in der App](../ui/screenshots/handbuch.png)

---

## 16. Einrichtungsassistent (v3.2.0)

Der Dialog **„Einrichten“** geht seit v3.14.0 (O6) die Stationen **„Sprache“ →
„Mein Zuhause“ → „Ansehen oder einrichten“ → „Daten“ → „Stufe“ → „Fertig“**
und richtet danach Verbrauchsarten, Zähler, Wohnverhältnis und Nutzungsstufe
ein oder lädt einen Beispielhaushalt. Angelegt wird nur, was jemand wählt, und
erst am Schluss. Erklärt in [Einrichten und Nutzungsstufen](../einstieg/einrichtung.md).

**Wann er erscheint** — nach dem Zustand des Hauses (`household_state` in
`GET /api/settings`, eine Regel auf dem Server):

- von selbst **nur im Zustand „neu“** (nichts eingerichtet: `setup_pending`,
  keine Daten, nicht mehr als ein Zugang, keine Verbindung) und nur für
  Verwalter; nie mit Beispielhaushalt, nie eingerichtet, nie nach dem
  Einspielen einer Sicherung, nie nach einem Update;
- auf Wunsch über Einstellungen → Für dich → **„Neu einrichten“** (§11);
  Mitglieder öffnen dort **„Meine Einstellungen“** (nur Sprache und Stufe);
- in der **öffentlichen Demo**, solange dieser Browser keinen
  Beispielhaushalt gewählt hat: Startbildschirm „Wie möchtest du anfangen?“
  mit „Beispielhaushalt wählen“ und „Passend zu meinem Zuhause“.

**Haus mit Daten** — zuerst **„Du hast schon Daten“** mit der Zählung („Im
Haushalt: 3 Zähler, 120 Ablesungen, 2 Verträge.“) und den Karten **„Weiter mit
deinen Daten“** (Ergänzen: fünf Stationen ohne „Ansehen oder einrichten“, fügt
nur hinzu, schaltet nichts ab, nennt vor dem Übernehmen, was bleibt: Personen,
Termine, Verbindungen), **„Neu anfangen“** (`#/settings/data?reset=1`) und,
wenn ein Beispielhaushalt geladen ist, **„Beispielhaushalt verlassen“**
(`#/settings/data?leave=1`); klein „Beispielhaushalt ansehen“.

**Die Schritte** — oben eine Pfadleiste mit den Stationen und ihren Namen
(„Schritt 1 von 6 · Sprache“; erledigt mit Haken, jetzt mit `aria-current`),
unter jeder Antwort ein Satz Auswirkung. Die Fußleiste hat „Abbrechen“
(speichert nichts), **„Später weitermachen“** (merkt die Antworten auf diesem
Gerät; beim nächsten Öffnen „Weitermachen bei Schritt n?“), „Zurück“ (behält
jede Antwort) und einen Knopf mit dem Namen der nächsten Station wie in der
Pfadleiste („Weiter: Mein Zuhause“; innerhalb einer Station der nächste
Schritt, „Weiter: Womit?“):

1. **„Sprache“** — „Welche Sprache sprichst du?“, dazu das Land; was das Land
   setzt, steht aufklappbar darunter ([Einrichten](../einstieg/einrichtung.md#die-schritte));
   klein „Sicherung einspielen“ (`#/settings/data?field=backup`).
2. **„Mein Zuhause“** — „Wie wohnst du?“ („Zur Miete“, „Eigentumswohnung“,
   „Eigenes Haus“) und „Womit?“ (Heizung mit sieben Antworten, Strom fest an
   mit Wärmepumpe, PV oder E-Auto, Wasser, Photovoltaik, Balkonkraftwerk, Speicher,
   E-Auto; Balkonkraftwerk: nur PV-Erzeugung mit Haken `plug_in`, schließt Photovoltaik aus). Bei
   Heizöl und Holzpellets ohne Zähler Tank-Kapazität und Anfangsbestand,
   freiwillig (beide leer: der Tank kommt später über die Liste). *(v3.14.0)*
   Bei Heizwärme vom Wärmezähler freiwillig „Womit wird die Wärme erzeugt?“
   (vorgewählt „Weiß ich nicht“; nur, solange „Heizwärme kommt aus“ leer ist).
3. **„Ansehen oder einrichten“** — „Wie möchtest du anfangen?“: **„Mein Haus
   einrichten“** (*empfohlen*) oder **„Beispielhaushalt ansehen“** (vorgewählt
   der Haushalt, der zu „Mein Zuhause“ und zur Heizung passt; trifft keiner
   beides, „kommt deinen Antworten am nächsten“); klein **„Leer anfangen“**
   (keine Art eingeschaltet, gespeicherte leere Wahl).
4. **„Daten“** — „Hast du schon Daten?“ (nein, Sicherung dieser App, „Aus
   einer anderen App umziehen“, „Aus Dokumenten“; einmalig, `setup_source`)
   und „Wie kommen neue Werte dazu?“ („Von Hand“, „Home Assistant“ — in der
   Home-Assistant-App vorgewählt —, „Rechnungen laufend“, „Später
   entscheiden“; laufend, `setup_way`).
5. **„Stufe“** — die drei Stufen mit denselben Zeilen wie in den Einstellungen,
   der Vorschlag aus „Mein Zuhause“ und „Daten“ ist markiert; dahinter der Link
   **„Was kann ich auf welcher Stufe?“** ([Funktionstabelle](stufen.md)).
6. **„Fertig“** — „Das richtet der Assistent ein:“ (Haushalt, Stufe, neue
   Zähler, ein Tank für später; beim Ergänzen die Arten, die bleiben, und die
   Folgen) und der Hinweis auf neue Versionen.

![Einrichtungsassistent: Station „Ansehen oder einrichten“, „Wie möchtest du anfangen?“](../ui/screenshots/einrichtung.png)

![Schritt „Womit?“ mit Strom, Wasser und Holzpellets samt Tank](../ui/screenshots/einrichtung-zaehler.png)

Erst der Knopf am Schluss speichert — **„Einrichten“**, mit Daten
**„Übernehmen“**: zuerst `POST /api/household/setup` (je gewählter Art ohne
Zähler einer, Heizöl und Holzpellets mit Tank, wenn Größe und Bestand da sind;
eingeschaltete Arten mit Zählern bleiben; nur Verwalter), dann das Land, die
Einstellungen (`active_utilities`, `wohnverhaeltnis`, `setup_persona`,
`setup_way`, `setup_source`, `setup_pending`, Hinweis auf neue Versionen) und
die Stufe. Danach geht es zum einmaligen Weg (Daten und Sicherung mit dem
Umzug, Posteingang), sonst zum laufenden (Verbindungen → Home Assistant) oder
zur Übersicht.


| Antwort | `setup_persona` | Stufe (Vorschlag) |
|---|---|---|
| „Zur Miete“ | `mieterin` | Einsteiger |
| „Eigentumswohnung“ | `etw-fernwaerme` | Einsteiger |
| „Eigenes Haus“ | `eigenheim-klassisch` | Erfahren |
| „Eigenes Haus“ mit Wärmepumpe, PV, Speicher oder E-Auto | `eigenheim-modern` | Erfahren (mit Wärmepumpe, PV und Speicher der Hinweis auf „Experte“) |

*(v3.15.0)* Mit **„Balkonkraftwerk“** zur Miete oder in der Eigentumswohnung schlägt
der Assistent zum Ansehen **„Wohnung mit Balkonkraftwerk“** vor, gleich welche
Heizung; `setup_persona` bleibt die Wohnform.

**Beispielhaushalt ansehen** — zwei Schritte: **„Beispielhaushalt“** (sechs
Karten mit Zeichnung, jede nennt die Arten des Haushalts; „Der
Beispielhaushalt bringt seine Arten mit“) und **„Stufe“** (der Vorschlag des
Haushalts). Der Knopf heißt **„Beispielhaushalt ansehen“**. Sind schon Daten
da, fragt die App vorher; erst danach speichert sie Sprache und Stufe und lädt
den Haushalt, ein Abbruch speichert nichts.

| Beispielhaushalt | Verbrauchsarten | Stufe |
|---|---|---|
| „Zur Miete“ (`mieterin`) | Strom, Wasser, Heizwärme | Einsteiger |
| „Eigentumswohnung mit Fernwärme“ (`etw-fernwaerme`) | Strom, Fernwärme | Einsteiger |
| „Wohnung mit Balkonkraftwerk“ (`wohnung-balkonkraftwerk`) *(v3.15.0)* | Strom, PV-Erzeugung | Einsteiger |
| „Eigenheim mit Gasheizung“ (`eigenheim-klassisch`) | Gas, Strom, Wasser | Erfahren |
| „Eigenheim mit Wärmepumpe und PV“ (`eigenheim-modern`) | Strom, PV-Einspeisung, PV-Erzeugung, Heizwärme | Erfahren |
| „Schaufenster“ (`showcase`) | alle außer Heizwärme | Experte |

**Öffentliche Demo** ([bingerminger.github.io/energietracker](https://bingerminger.github.io/energietracker/demo/)):
Der Startbildschirm hat die Sprache, **„Beispielhaushalt wählen“** (dann
dieselben zwei Schritte) und **„Passend zu meinem Zuhause“** (vier Schritte:
erst „Mein Zuhause“, dann der passende Beispielhaushalt, vorgewählt wie in
Station 3, und „Stufe“); der letzte Knopf lädt die Seite mit diesem Haushalt
neu. Beispielhaushalt, Sprache und Stufe merkt sich der Browser, „Später“
zeigt das Schaufenster.

---

[← Kompendium-Index](../README.md)
