# Was der Energietracker kann

**Deutsch** · [English](../en/einstieg/funktionen.md)

[← Kompendium-Index](../README.md)

**Als Tabelle:** [Funktionsliste: Was Energietracker kann](../referenz/funktionsliste.md) nennt jede Funktion in einer Zeile, mit dem, was davon ein
KI-Assistent, Home Assistant und weitere Anbindungen nutzen können.

Die ausführliche Funktionsübersicht. Wie die Ansichten aussehen, zeigt die
[Referenz der Ansichten](../referenz/ansichten.md); wie gerechnet wird, steht
unter [Grundlagen & Methodik](../verstehen/00-overview.md); welcher Weg zu dir passt, zeigt der
[Wegweiser](wegweiser.md).

---

## Erfassen

- **Zählerstände** je Zähler, mit Notiz und Markierung „geschätzt“; geplante
  Stände (etwa der nächste Abrechnungstermin) zählen erst, wenn der Tag da ist.
- **Zentrale Erfassung** aller Zähler in einem Durchgang — am iPhone mit
  Weiter-Taste, Live Text zum Abfotografieren des Zählwerks und
  „Rückgängig“; ein Lesezeichen `#/zaehlerstaende?meter=<id>` springt direkt
  zu einem Zähler.
- **Ohne Netz im Keller** (v3.1.0): Ein Stand, der nicht beim Server ankommt,
  wartet im Browser und wird nachgesendet — ohne Doppel, mit Rückfrage, wenn
  am selben Tag schon ein anderer Stand da ist
  ([Auf dem Handy nutzen](handy.md#die-warteschlange-noch-nicht-gespeichert)).
- **Foto als Beleg** (v3.1.0) je Stand, im Browser verkleinert und ohne
  GPS-Daten; mit einem eigenen Texterkennungsdienst im Heimnetz schlägt die App
  den Stand aus dem Foto vor
  ([Texterkennung im Heimnetz](../anleitungen/texterkennung.md)).
- **Posteingang** (v3.7.0) für Versorgerpost: PDF ablegen, eine KI im eigenen
  Heimnetz liest Rechnung, Vertragsbestätigung, Preisänderung oder Kündigung
  aus, jede Angabe mit wörtlicher Belegstelle; der Server prüft sie und markiert,
  was nicht belegt ist. Übernommen wird nach Abgleich mit dem Bestand, mit einem
  Klick, das Dokument hängt danach als Beleg daran — siehe
  [Posteingang](../anleitungen/posteingang.md). Zu jedem Brief sagt die App in
  einem Satz, was er bedeutet und was zu tun ist (Mehrkosten im Jahr, Urteil der
  Rechnungsprüfung, Abschlag gegen die Prognose, Termin bei der zuständigen
  Person). Die Post kommt auch per Kurzbefehl vom iPhone, über einen überwachten
  Ordner oder per E-Mail über Home Assistant; an jedem Vertrag und Zähler liegt
  eine Akte mit allen Dokumenten. Seit v3.9.0 legt eine Jahresrechnung auch
  den Vertrag an, wenn am Zähler noch keiner gilt: Preise je Abschnitt brutto,
  bei Wasser alle drei Sparten, dazu der Abschlagsplan; Beträge mit Leerzeichen
  zwischen den Ziffern liest die Prüfung als eine Zahl.
- **Ablesung prüfen** (v3.9.0): Ein falscher Stand zwischen zwei richtigen
  verschiebt Verbrauch still von einem Monat in den nächsten. Die App findet
  solche Stände, auch doppelt eingetragene, und fragt unter „Zu tun“ nach: „Stand
  ist richtig“, „Nur für die Abrechnung“ oder „Korrigieren“. Sie korrigiert nie
  selbst ([Hinweise erledigen](../anleitungen/hinweise-erledigen.md#11-ablesung-prüfen-v390)).
- **Plausibilitätsprüfung** vor dem Speichern: ein Mehrfaches des üblichen
  Tagesverbrauchs („Komma vergessen?“), ein kleinerer Stand ohne Zählertausch,
  ein Datum in der Zukunft, ein zweiter Stand am selben Tag. Ein Überlauf des
  Zählwerks (99.999 → 0) wird richtig gerechnet.
- **Zählertausch** als eigenes Datenmodell: Ein Zähler bündelt seine Geräte
  mit Seriennummer, Ein- und Ausbau, Anfangs- und Endstand; der Verbrauch
  über den Tausch hinweg stimmt.
- **Mehrere Zähler** je Verbrauchsart, **Subzähler** (keine Doppelzählung in
  der Summe; hat der Subzähler einen eigenen Vertrag, rechnet der Vertrag des
  Elternzählers seit v3.9.0 nur den Rest) und **Gruppen** (Summe auf der
  Übersicht) — siehe [Meter-Topologie](../verstehen/13-meter-topologie.md).
- **Messkonzept** (v3.9.0): Ein Assistent fragt nach dem Aufbau im
  Zählerschrank (ein Zähler, zwei nebeneinander, Subzähler dahinter, Kaskade),
  zeigt ihn als Schaltbild und legt Zähler, **Zählwerke mit OBIS-Kennzahl**
  (etwa 1.8.1 für Bezug HT), Gruppen und Verträge an, ohne Doppelte
  ([Anwendungsfall H](../anleitungen/anwendungsfaelle.md#h--kaskade-mit-wärmepumpe-htnt-und-pv-v390)).
  Seit v3.10.0 rechnet der Rest je Zählwerk (HT minus HT, NT minus NT), und
  zählen in der Kaskade auch die hinteren Zähler rückwärts, zeigt die App den
  **Sonnenstrom je Strang** (Haushalt, Wärmepumpe).
- **Verbrauch je Zeitraum** (v3.1.0) statt Zählerständen, wo der Verbrauch
  schon fertig vorliegt — etwa die monatliche Verbrauchsinfo für Heizung und
  Warmwasser. Die App verteilt jeden Zeitraum tagesgenau auf die Monate;
  danach rechnet alles wie bei Ständen. Einzeln, Monat für Monat in der
  Erfassung oder als CSV — siehe [Heizwärme](../verstehen/15-waerme.md).
- **Rollen** für Zähler (v3.1.0): Wärmepumpe oder Wallbox beim Strom,
  Kalt-, Warm- oder Gartenwasser, Speicher bei der PV, Wärmemenge der
  Wärmepumpe bei der Heizwärme.
- **Heizöl und Pellets** über Lieferungen statt Zählerstände, mit
  **Tankbuch**: Anfangsbestand, „bis voll getankt“ und Peilstände sind
  Stützstellen; dazwischen ist der Verbrauch gerechnet, danach geschätzt und so
  gekennzeichnet.
- **CSV-Import** von Ablesungen mit Vorschau: Jede Zeile zeigt ihre Wirkung
  (neu, ersetzt, unverändert) und die Rückfragen der Erfassung, bevor etwas
  geschrieben wird. Tabellen in jeder Sprache der App und mit
  `TT.MM.JJJJ`, `TT/MM/JJJJ` oder `TT-MM-JJJJ` werden gelesen, jede eigene
  Export-Datei ebenso.
- **Home Assistant** pusht Zählerstände automatisch (`POST /api/ingest`,
  idempotent, mit Token und Zähler-Alias, seit v3.1.0 auch als Stapel zum
  Nachliefern, seit v3.3.0 mit Zeitstempel für den Verbrauch je Viertelstunde)
  und liest Saldo, Prognose und „Tage seit Ablesung“ als
  Sensoren zurück (`GET /api/summary`). Seit v3.9.0 meldet der Energietracker
  fällige Termine, Fristen, Warnungen und neue Post selbst an Home Assistant,
  jede Nachricht einmal, und ein Sensor „Zu tun“ zählt die offenen Punkte
  (`GET /api/todo`, seit v3.10.0 auch mit dem nächsten Termin). Seit v3.10.0
  geht das auch über HTTPS mit selbst ausgestellten Zertifikaten (eigenes
  Stammzertifikat) — siehe
  [Home Assistant anbinden](../anleitungen/home-assistant.md). ioBroker,
  Node-RED und openHAB schicken Stände über denselben Weg — siehe
  [Andere Systeme](../anleitungen/andere-systeme.md).
- **Ladevorgänge aus evcc** (v3.2.0): den CSV-Export aus evcc hochladen oder
  direkt bei evcc im Heimnetz abrufen, mit Vorschau; je Monat Menge,
  Sonnenanteil und der Preis laut evcc, die Zählerstände der Wallbox gleich
  mit — siehe [Ladevorgänge aus evcc](../anleitungen/evcc.md).
- **Zeitreihen aus Portalen** (v3.1.0): Dateien von Netzbetreiber,
  Messstellenbetreiber, Wechselrichter oder Wärmepumpe — Viertelstunden-,
  Stunden- oder Tageswerte — mit Spaltenzuordnung einlesen, zu Tageswerten
  verdichtet, Zeitumstellung inklusive; seit v3.3.0 bleiben Werte im 15-, 30-
  oder 60-Minuten-Takt zusätzlich je Viertelstunde erhalten — siehe
  [Zeitreihen aus Portalen](../anleitungen/daten-aus-portalen.md).
- **Temperaturen** automatisch von Open-Meteo für den eigenen Standort
  (Ortssuche, täglicher Abgleich, 30-jähriges Klimanormal) oder als CSV.

## Verträge, Abschläge, Abrechnung

- **Verträge** je Zähler mit Arbeitspreis, Grundpreis und Abschlag als
  Verlauf — tagesgenau: Ein Wechsel oder eine Preisänderung zur Monatsmitte
  gilt ab ihrem Tag. Ein Vertrag ohne Nachfolger läuft zu seinen letzten
  Preisen weiter, bis er gekündigt ist. Bei Fernwärme (v3.1.0) dazu
  **Leistungs- und Messpreis** nach Anschlussleistung — siehe
  [Fernwärme](../verstehen/04-fernwaerme.md).
- **Ein Vertrag für eine Zählergruppe** (v3.1.0): etwa Hoch- und Niedertarif
  mit einem Grundpreis und eigenem Arbeitspreis je Zählwerk; Saldo, Prognose,
  Wechsel und Rechnungsprüfung für die ganze Gruppe — siehe
  [Meter-Topologie](../verstehen/13-meter-topologie.md#gruppenvertrag-v310).
- **Steuerbare Verbraucher** (v3.1.0): das reduzierte Netzentgelt nach § 14a
  EnWG (Modul 1) im Stromvertrag, Modul 2 als eigener Zähler mit eigenem
  Vertrag, seit v3.3.0 Modul 3 mit den Zeitfenstern des Netzbetreibers am
  Vertrag ([Flexibilität bewerten](../anleitungen/flexibilitaet.md)); **Monatspreise** aus einer Datei für einen dynamischen Vertrag;
  **Gutschriften des Direktvermarkters** bei der Einspeisung — siehe
  [Strom](../verstehen/02-strom.md).
- **Ladestrom-Nachweis** (v3.1.0) für den Dienstwagen: je Monat die Menge an
  der Wallbox mit Vertragspreis oder Strompreispauschale, als CSV und PDF mit
  Zählerständen — eine Aufstellung, keine Steuerberatung — siehe
  [Ladestrom-Nachweis](../anleitungen/ladestrom-nachweis.md).
- **Boni** (Neukunden-, Treuebonus) und **Sonderzahlungen** (Rückzahlung,
  Nachzahlung, freiwillige Abschlagszahlung) — siehe
  [Sonderzahlungen](../verstehen/10-sonderzahlungen.md).
- **Saldo** je Vertrag, wie die Abrechnung ihn nennt: „Guthaben“ oder
  „Nachzahlung“, nach Kalender, dazu die **erwartete Abrechnung** am Stichtag
  und ein **Abschlagsvorschlag**. Seit v3.9.0 rechnen Saldo-Karte, Jahresbericht
  und Prognose-Werkstatt über die laufende Abrechnungsperiode mit demselben
  Ergebnis, und Abschläge alle zwei oder drei Monate zählen je Termin. Seit
  v3.10.0 trennt die Karte Gemessenes und Geschätztes: „Saldo am ‹Datum›“ bis
  zur letzten Ablesung, die Schätzung bis heute als eigene Zeile, „Erwartet bei
  Abrechnung“ mit einer Spanne auch für Strom und Wasser. Rechnet eine
  Abrechnung zwei Verträge desselben Versorgers ab, zeigen alle Ansichten die
  Summe ([#49](https://github.com/Bingerminger/energietracker/issues/49)).
- **Kündigungsfristen** in Monaten, Wochen oder Tagen: Erinnerung in drei
  Stufen bis zum letzten Kündigungstag, Hinweis auf verpasste Fristen und
  angekündigte Preiserhöhungen (mit Sonderkündigungsrecht in Deutschland).
- **Rechnungsprüfung** für Gas, Strom, Wasser und Fernwärme (seit v3.1.0, bis
  dahin nur Gas): rechnet die Versorgerrechnung Abschnitt für Abschnitt nach —
  Menge, Preis, Verbrauchs- und feste Kosten, bei Gas m³ × Zustandszahl ×
  Brennwert = kWh. Die Werte der Rechnung lassen sich erfassen („Laut
  Rechnung“, mit PDF), vergleichen („passt“ oder „prüfen“, mit Gründen) und als
  Sonderzahlung buchen. Wie man eine Rechnung einträgt:
  [Jahresabrechnung eintragen und prüfen](../anleitungen/jahresabrechnung.md).
- **Verträge & Abschläge** auf einer Seite: alle laufenden Verträge mit
  Kündigungsfrist, Abschlag und zu erwartender Abrechnung.
- **Wasser** mit drei Komponenten: Trinkwasser, Schmutzwasser (nach
  Trinkwasser oder eigenem Zähler, seit v3.9.0 auch mit eigenem Grundpreis) und
  Niederschlagswasser nach versiegelter Fläche.
- **Mietverhältnis** (v3.1.0) für alle, die Heizung und Wasser über die
  Nebenkosten zahlen: Vorauszahlung gegen die erwarteten Kosten des laufenden
  Abrechnungszeitraums, mit Einschätzung und passender Vorauszahlung je Monat
  (eine Hilfsrechnung, keine Nebenkostenabrechnung); Nebenkostenabrechnungen
  mit PDF, aus denen die App Preise und neue Vorauszahlung übernimmt; die
  Fristen für Abrechnung und Einwände im Kalender — siehe
  [Als Mieter](../anleitungen/mieter.md). Seit v3.11.0 mit einer zuständigen
  Person am Mietverhältnis für diese Fristen.
- **CO₂-Kosten teilen** (v3.1.0, Deutschland, zur Miete): der Anteil des
  Vermieters nach dem CO2KostAufG — bei eigener Gastherme ausgerechnet, mit
  Anschreiben als PDF und der Frist im Kalender; bei Zentralheizung die
  Heizkostenabrechnung nachgerechnet — siehe
  [CO₂-Kosten mit dem Vermieter teilen](../anleitungen/co2-aufteilung.md).

## Wechseln

- **Wechselentscheidung**: der erwartete Jahresverbrauch zum Mitnehmen ins
  Vergleichsportal, der Wechseltermin aus Vertragsende und Kündigungsfrist,
  gefundene Angebote als Rangliste nach den dauerhaften Kosten ab dem zweiten
  Jahr (Monate 13 bis 24 mit den dann geltenden Preisen), mit **Gewinnschwelle** (Spalte „Lohnt sich“: „ab …“ bzw. „bis …“) und Kostenverlauf je Monat.
- Die **Bindungskette** zählt: Ist der Anschlussvertrag schon geschlossen,
  richtet sich der Termin nach dessen Ende.
- **Rückblick**: dieselben Angebote auf den tatsächlich gemessenen Verbrauch
  gelegt — „was hätte Tarif X gekostet?“.
- Bei der PV-Einspeisung umgekehrt: Die höhere Vergütung steht vorn.
- **Dynamik-Check** (v3.1.0, Strom): Was hätte ein dynamischer Tarif gekostet?
  Mit den Monatsmitteln der Börsenpreise von SMARD (nur auf Knopfdruck) oder
  aus einer Datei, Aufschlag und Umsatzsteuer — siehe
  [Strom → Dynamische Tarife](../verstehen/02-strom.md#dynamische-tarife-v310).
  Seit v3.3.0 rechnet der Rückblick Monate mit Viertelstunden mit dem eigenen
  Lastgang statt dem Monatsmittel
  ([Flexibilität bewerten](../anleitungen/flexibilitaet.md#7-dynamik-check-mit-eigenem-lastgang)).
- Der **amtliche Tarifvergleich** des Landes ist verlinkt, wo es einen gibt
  (Österreich, Frankreich, Italien, Spanien, Portugal).
- **Für den Wechsel bereithalten** (v3.1.0): Marktlokations-ID, Zählernummer
  und letzter Stand zum Kopieren — das, was der neue Anbieter abfragt.
- **Preiserhöhung** im laufenden Vertrag (v3.1.0, Deutschland): Empfehlung mit
  dem Sonderkündigungsrecht und Eintrag unter „Zu tun“; seit v3.11.0 nur bei
  Strom und Gas, mit der Regel nach Versorgungsart und einem Termin am Tag vor
  der Erhöhung. Beim Speichern eines Strom- oder Gasvertrags ein Hinweis, wenn
  die Mindestlaufzeit über 24 Monate reicht (Fernwärme: über zehn Jahre).
- **Abschlag deutlich zu hoch** (v3.11.0, Deutschland): Hinweis mit Brief, wenn
  die Rate mehr als 20 % und mindestens 10 € über dem liegt, was Verbrauch des
  letzten Abrechnungszeitraums und aktuelle Preise ergeben, und die Prognose
  zustimmt.
- **Deine Rechte als Kunde** (v3.11.0, Deutschland): Die App prüft Rechnungen,
  Abschläge und Preisänderungen auf das, was dir zusteht: Rechnung kam spät,
  Abschlag zu hoch, Sonderkündigung mit Termin, Bonus fehlt, Schätzung trotz
  eigener Ablesung, Messentgelt über der Obergrenze, Frist beim Gebührenbescheid.
  Jeder Hinweis nennt die Norm mit Quelle und Stand, ist ein Hinweis, keine
  Rechtsberatung, und bietet, wo es passt, einen Brief als PDF oder Text. Siehe
  [Deine Rechte als Kunde](../verstehen/17-rechte.md),
  [Rechtsgrundlagen](../referenz/rechtsgrundlagen.md) und
  [Einen Brief schreiben](../anleitungen/brief-schreiben.md). Seit v3.12.0 stehen
  diese Hinweise in ihrer Dringlichkeit vorn, und an der Vertragskarte gibt es
  **„Brief schreiben“** auch ohne Hinweis: Antrag auf Abschlagsanpassung und
  Kündigung zum nächstmöglichen Termin.
- **Verträge widersprechen sich** (v3.11.0): Läuft ein Vertrag laut Eintrag in
  einen späteren hinein oder trägt er wohl den Tarif einer anderen
  Verbrauchsart, sagt die App es an der Vertragskarte, unter „Zu tun“ und im
  Abrechnungsjahr, mit „Ende von … auf … setzen“ und „Beides stimmt“. Siehe
  [Ansichten](../referenz/ansichten.md#12-zähler--verträge--inkl-topologie-f1006).

## Verstehen und vorhersehen

- **Schaubilder** (v3.2.0): „Wohin geht mein Geld?“, „Energiefluss im Haus“,
  „Kälter oder mehr verbraucht?“ und „Vertrag auf einen Blick“ — bewegte
  Erklärbilder mit den eigenen Zahlen, still bei „Bewegung reduzieren“, mit
  der Aussage als Text — siehe
  [Einrichten und Nutzungsstufen](einrichtung.md#4-schaubilder).
- **Heizgradtage** vom eigenen Standort gegen die Heizgrenze (Standard
  15 °C), dazu ein **Heizmodell** mit Grundlast und die **Wetterbereinigung**:
  „mehr verbraucht oder nur kälter?“ — jeder Monat gegen seine Erwartung bei
  diesem Wetter. Passt das Heizmodell mit einer anderen Heizgrenze deutlich
  besser, steht das seit v3.9.0 unter „Zu tun“, mit der Wirkung auf Saldo und
  Abschlag und einem Knopf zum Übernehmen; eine eigene Heizgrenze haben Zähler,
  Tanks und Zählergruppen.
- **Fünf Modelle** für Heizgradtage gegen Verbrauch: linear, polynomial,
  robust, segmentiert (mit Knickpunkt aus den Daten) und Sigmoid, mit
  R²-Vergleich.
- **Zäsur**: eine Sanierung am Zähler datieren — ab dort rechnet jede
  Auswertung neu; die Wirkung steht als Vorher/Nachher-Kennzahl je Gradtag,
  mit Aussage, ob sie statistisch belegt ist. Seit v3.1.0 auch für Strom,
  Wasser und PV über dieselben Kalendermonate — etwa „Balkonkraftwerk in
  Betrieb“.
- **Prognose** über bis zu 24 Monate mit **Unsicherheitsband** (80 % der
  Jahre), Kosten je Monat aus dem dann gültigen Tarif, laufendem Saldo und
  Was-wäre-wenn (Temperaturversatz, Preisfaktor, seit v3.1.0 ein höherer
  CO₂-Preis).
- **Anomalien** (Monate weit weg von ihrer Erwartung), **Jahresvergleich**
  Monat für Monat und **Wasser-Spar-Index** je Person.
- **Effizienz** in kWh/m²·a — Klassen A+ bis H nach GModG (bis Juli 2026
  GEG), nur für ganze Jahre —
  und daneben eine **energieausweis-nahe Kennzahl** (witterungsbereinigt,
  Gebäudenutzfläche; nach dem Verfahren, das gerade gilt: bis 2026 Heizwert,
  ab 2027 Brennwert nach § 82 GModG).
- **Heizwärme** (v3.1.0): die Wärme, die in der Wohnung ankommt, als eigene
  Verbrauchsart mit Heizmodell, Wetterbereinigung und Prognose; CO₂ als
  Näherung über den Energieträger der Heizung. Für Warmwasserzähler rechnet
  die App die **Wärme fürs Warmwasser** nach HeizkostenV § 9 aus — siehe
  [Heizwärme](../verstehen/15-waerme.md).
- **CO₂** mit Quelle (BAFA, Strommix je Jahr nach Umweltbundesamt); bei PV als
  vermiedenes CO₂.
- **CO₂-Preis im Brennstoff** (v3.1.0, Deutschland): wie viel BEHG-Preis in
  Gas, Heizöl und Fernwärme steckt — ausgewiesen, nicht aufgeschlagen; Preise
  je Jahr anpassbar — siehe [CO₂-Preis im Brennstoff](../verstehen/16-co2-preis.md).
- **PV**: Einspeisung als Vergütung, Erzeugung, Eigenverbrauch,
  Autarkiequote und die Ersparnis durch den Eigenverbrauch; seit v3.1.0
  **Speicher** (Verluste, Wirkungsgrad, Vollzyklen), **Amortisation**,
  **Balkonkraftwerk** ohne Einspeisezähler mit angenommenem Eigenverbrauch,
  der Hinweis auf § 51 EEG und ein eigener CO₂-Vermeidungsfaktor — siehe
  [PV](../verstehen/12-pv.md).
- **Wärmepumpe** (v3.1.0): Jahresarbeitszahl aus Wärmemengen- und Stromzähler,
  je Monat und für die Heizperiode, mit Werten eines Feldtests zur Einordnung
  — siehe [Heizwärme](../verstehen/15-waerme.md#7-jahresarbeitszahl-der-wärmepumpe-v310).
- **Flexibilität bewerten** (v3.3.0, Strom): Hat das Verschieben etwas
  gebracht? Verbrauch und Börsenpreis je Viertelstunde — aus Portaldateien,
  aus Home Assistant und von SMARD — ergeben je Zähler den Anteil in günstigen
  und negativen Viertelstunden, den eigenen Börsenpreis gegen das Mittel
  (Profilfaktor) und den Vorteil beim Börsenanteil; dazu den Wert der
  Speicherverschiebung und die Ersparnis durch § 14a Modul 3. Seit v3.6.0
  lenkt die Seite auch: eine Ampel für günstige und teure Stunden mit der
  Sonne, „Dein Hebel“ in Euro je Gerät (Auto, Wärmepumpe, Speicher, Wasch- und
  Spülmaschine), Handlungssätze mit Zeitfenster, eine Ergebniskarte als Bild
  und eine Seite im Jahresbericht. Gesteuert wird woanders — siehe
  [Flexibilität bewerten](../anleitungen/flexibilitaet.md).
- **Einordnung** (v3.1.0, als Ampel seit v3.6.0): Haushaltsstrom und Heizung
  je m² gegen eigene Vergleichswerte, etwa aus Strom- oder Heizspiegel, Wasser
  je Person gegen den Richtwert — je Zeile Ampel und ein Satz; fehlt eine
  Angabe, führt ein Link direkt zum Feld.
- **Empfehlungen** aus den eigenen Daten (sieben Regelfamilien, einzeln
  ausblendbar) und **Termine** für Wartung, Schornsteinfeger und Eichfristen.
- **Kalender-Abo** (seit v3.1.0): Termine, Kündigungsstichtage, Vertragsenden,
  Ende der Preisgarantie, fällige Ablesungen und — zur Miete — die Fristen der
  Nebenkostenabrechnung und der CO₂-Erstattung im eigenen Kalender, bei
  Terminen und Verträgen mit Vorwarnung — siehe
  [Kalender abonnieren](../anleitungen/kalender.md).
- **Erledigt mit Verlauf** (v3.4.0): Hinweise abhaken — mit Datum, Notiz und
  Beleg —, Rückgängig, und ein Verlauf, wer was wann erledigt hat. Ein
  lückenloser Folgevertrag, eine fällige Ablesung, eine Lieferung oder die
  Nebenkostenabrechnung erledigen ihren Hinweis von selbst — siehe
  [Hinweise erledigen](../anleitungen/hinweise-erledigen.md).
- **Jahresbericht** als Druckansicht in der Sprache des Geräts — drucken oder
  als PDF sichern, am iPhone über Teilen → Drucken — und als fertige
  PDF-Datei im Browser oder zum Herunterladen. Seit v3.4.0 für Leser ohne
  Technikhintergrund: das Wichtigste mit vier Ampeln und den drei wichtigsten
  Aufgaben, was sich gelohnt hat, was zu tun ist (mit Priorität, Betrag aus den
  eigenen Daten und Frist), Fristen, Geld, je Verbrauchsart eine Seite mit
  Diagrammen, Themenseiten für Sonnenstrom, Wärmepumpe, E-Auto, günstige
  Stunden und Mietwohnung, ein kleines Wörterbuch; die Monatstabellen als
  Anhang auf Wunsch. Per Link auch als Teilbericht oder in einer anderen
  Sprache — siehe [Jahresbericht lesen](../anleitungen/jahresbericht-lesen.md).

## Bedienen

- **Mac und iPhone**: Navigation in sieben Bereichen nach den Fragen der
  Nutzer, seit v3.7.0 dazu der Posteingang; am iPhone eine Tab-Leiste mit „＋ Erfassen“, Dialoge als Blatt,
  44-px-Tippziele, Kontraste nach WCAG AA, installierbar als App — siehe
  [Auf dem Handy nutzen](handy.md).
- **Hilfe in der App**: erste Schritte mit Häkchen aus den Daten, ein Glossar
  mit 44 Begriffen und ein ⓘ neben Fachbegriffen. Seit v3.4.0 auch das ganze
  **Handbuch** (Deutsch und Englisch) vom eigenen Server, passend zur Version
  und ohne Internet, mit Inhaltsverzeichnis und Sprachumschalter; die
  Anwendungsfälle als Kurztext in allen sieben Sprachen, je mit dem Sprung in
  ihren Abschnitt — siehe [Ansichten → Hilfe](../referenz/ansichten.md#handbuch-in-der-app-v340).
- **Sieben Sprachen** (Deutsch, Englisch, Französisch, Italienisch, Spanisch,
  Portugiesisch, Niederländisch), je Gerät wählbar, und **Länderprofile** für
  neun Länder: Währung, Formate, Zeitzone, Wetterstandort, Heizgrenze,
  CO₂-Faktor, Gaseinheiten und die Begriffe der Rechnung des Landes — siehe
  [Länderprofile](../verstehen/14-laenderprofile.md).
- **Hell, dunkel oder wie das System** — ein Knopf schaltet im Kreis; das
  Symbol zeigt, was gilt (Sonne für hell, Mond für dunkel), ein kleines „A“ sagt, dass die App dem System
  folgt (v3.4.0).
- **Nutzungsstufen** (v3.2.0): Einsteiger, Erfahren oder Experte — die Stufe
  bestimmt, was die Oberfläche zeigt, gerechnet wird in jeder alles. Für
  Einsteiger eine Übersicht mit drei Antworten; Vorschläge zum Hochstufen,
  wenn der Haushalt mehr braucht (seit v3.7.0 etwa mit PV oder Wallbox, je
  Anlass höchstens einmal) — siehe
  [Einrichten und Nutzungsstufen](einrichtung.md#3-nutzungsstufen) und, jede
  Funktion einzeln, [Was kann ich auf welcher Stufe?](../referenz/stufen.md).
- **Assistent „Mein Haus einrichten“** (seit v3.14.0): sechs Stationen (Sprache,
  Mein Zuhause, Ansehen oder einrichten, Daten, Stufe, Fertig), danach genau die
  Zähler, die das Haus braucht, bei Heizöl und Pellets mit Tank; an der dritten
  **„Beispielhaushalt ansehen“** oder klein **„Leer anfangen“**. Später erneut
  über **„Neu einrichten“**, das nur ergänzt; deine Werte bleiben. Die Karte mit
  jeder Frage: [So richtest du ein](so-richtest-du-ein.md).
- **Liste „Erste Schritte“** (seit v3.14.0) auf der Übersicht, in der Hilfe und
  als „Einrichtung 3 von 7“ im Hauszustand oben: Grundlagen, Erfahren, Experte
  und Wege für deine Werte, je Punkt mit Stand; sie hakt sich aus den Daten
  selbst ab. Dazu je Fall eine Anleitung Schritt für Schritt.
- **Beispielhaushalte zum Ansehen,** deine Daten bleiben unberührt (vorher
  sichert die App den jetzigen Stand, eine Leiste sagt „nicht deine Daten“,
  **„Verlassen“** führt zum Stand davor oder in ein leeres Haus): fünf
  Beispielhaushalte — Mietwohnung, Eigentumswohnung mit Fernwärme, Wohnung mit
  Balkonkraftwerk, Eigenheim klassisch und modern — neben dem Schaufenster mit fast allen Verbrauchsarten
  — siehe [Einrichten und Nutzungsstufen](einrichtung.md#2-die-beispielhaushalte).
- **Neu anfangen** (seit v3.14.0): ganz leer oder Zähler und Verträge behalten,
  dazu „Zähler samt Daten löschen“, immer mit Sicherung davor — siehe
  [Neu anfangen](tutorial-neu-anfangen.md).

## Betreiben

- **Keine Datenbank, keine Laufzeit-Abhängigkeiten**: PHP ab 8.4 und flache
  JSON-Dateien; Chart.js und die Schriften liegen im Repository.
- **Docker** (amd64 und arm64, mit PHP 8.6) oder jeder Webserver mit PHP —
  siehe [Installation](../betrieb/installation.md); Vorlagen für Synology,
  Unraid, CasaOS und Umbrel unter [Docker-Betrieb](../betrieb/docker.md). Seit
  v3.10.0 ist jedes Image signiert, ohne Python und nach jedem Release auf
  bekannte Lücken geprüft.
- **Sicherung** als eine JSON-Datei (Format 3.0), vor dem Einspielen geprüft und
  als Vorschau gezeigt; automatische Sicherungen vor jedem Einspielen. Seit v3.1.0
  mit den Fotos.
- **CSV-Export** für Monatsübersicht, Zählerstände, Lieferungen, Zeiträume
  (v3.1.0) und Temperaturen — als Tabelle in der Standardsprache für Excel und LibreOffice
  oder im eingefrorenen Format 1 für Skripte.
- **Optionale Anmeldung** mit Passwort oder über einen vorgeschalteten Proxy,
  API-Schlüssel mit Lese- oder Verwaltungsrecht und eigene Schlüssel nur für
  das Kalender-Abo — siehe
  [Sicherheit & Netzbetrieb](../betrieb/sicherheit.md).
- **Benutzer im Haushalt** (v3.2.0): mit Anmeldung eigene Personen mit Name
  und Passwort oder vom Proxy gemeldet, Rollen Verwaltung und Mitglied,
  Stufe und Sprache je Person; seit v3.9.0 Personen für „Zuständig“ auch ohne
  Anmeldung (Haushalt → Gebäude) — siehe
  [Benutzer im Haushalt](../anleitungen/benutzer.md).
- **Diagnose** unter Einstellungen → System und `GET /api/health` für
  Docker-Healthcheck und Uptime-Monitore.
- **Offene REST-API** mit Stabilitätszusage — siehe
  [API-Referenz](../referenz/api.md).

---

[← Kompendium-Index](../README.md)
