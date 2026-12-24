// Erzeugt von tools/build-funktionen.mjs aus docs/referenz/funktionen.json. Nicht von Hand ändern.
// Abschnitt „Alle Funktionen“ der Projektseite (site/src/seiten.mjs).
export const FUNKTIONEN = {
 "de": {
  "n": 153,
  "ki": 65,
  "ha": 44,
  "an": 44,
  "spalten": {
   "ki": "KI-Assistent",
   "ha": "Home Assistant",
   "an": "Weitere Anbindungen"
  },
  "zeichen": {
   "ja": "geht ganz",
   "teilweise": "geht zum Teil",
   "nein": "geht nicht"
  },
  "gruppen": [
   {
    "id": "uebersicht",
    "symbol": "home",
    "name": "Übersicht",
    "text": "Der erste Blick: was ansteht, wie der Saldo steht und wie der Verbrauch läuft.",
    "funktionen": [
     [
      "Drei Antworten auf einen Blick",
      "Die Übersicht sagt dir, was zu tun ist, ob du Geld zurückbekommst und ob du mehr oder weniger verbrauchst als im Vorjahr.",
      "ja",
      "liest",
      "ja",
      "Sensoren, Sensor „Zu tun“",
      "nein",
      ""
     ],
     [
      "Kachel je Verbrauchsart",
      "Je Verbrauchsart siehst du Verbrauch, Kosten und den Trend gegen dieselben Monate im Vorjahr, mit einem kleinen Verlauf.",
      "ja",
      "liest",
      "teilweise",
      "Sensoren",
      "nein",
      ""
     ],
     [
      "Energie gesamt",
      "Ein Diagramm stapelt je Monat alle Energieträger in Kilowattstunden, ohne Wasser und Sonnenstrom, damit du das ganze Haus auf einmal siehst.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "zutun",
    "symbol": "aufgaben",
    "name": "Zu tun",
    "text": "Alles, was auf dich wartet: Fristen, Termine, Hinweise, Post und die Vorschläge deiner KI.",
    "funktionen": [
     [
      "Offene Punkte an einem Ort",
      "Fristen, fällige Ablesungen, Empfehlungen, Hinweise auf deine Rechte und neue Post stehen in einer Liste, das Dringende zuerst.",
      "ja",
      "liest",
      "ja",
      "Sensor „Zu tun“, Benachrichtigungen",
      "nein",
      ""
     ],
     [
      "Erledigen mit Rückgängig",
      "Du hakst einen Punkt ab, mit Datum, Notiz und Beleg, und nimmst es zurück, wenn es ein Versehen war.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Termine",
      "Wartung, Schornsteinfeger, Eichfrist und eigene Termine, auf Wunsch mit Wiederholung, damit nichts untergeht.",
      "teilweise",
      "schlägt vor, zum Teil",
      "ja",
      "Sensor „Zu tun“, Benachrichtigungen",
      "ja",
      "Kalender-Abo"
     ],
     [
      "Kündigungsfristen und Vertragsende",
      "Die App erinnert in drei Stufen bis zum letzten Kündigungstag und sagt, wenn eine Preisgarantie endet oder eine Frist verpasst ist.",
      "ja",
      "liest",
      "ja",
      "Sensor „Zu tun“, Benachrichtigungen",
      "ja",
      "Kalender-Abo"
     ],
     [
      "Fällige Ablesung",
      "Die App sagt dir, wenn ein Zähler wieder abgelesen werden soll.",
      "ja",
      "liest",
      "ja",
      "Sensoren, Benachrichtigungen",
      "ja",
      "Kalender-Abo"
     ],
     [
      "Zuständige Person",
      "An Terminen, Zählern und Verträgen steht, wer sich kümmert, und die Liste lässt sich danach filtern.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "ja",
      "Kalender-Abo"
     ],
     [
      "Empfehlungen aus deinen Daten",
      "Die App schlägt vor, was sich lohnt, etwa bei einem Monat weit über der Erwartung, und du blendest aus, was dich nicht betrifft.",
      "ja",
      "liest",
      "teilweise",
      "Benachrichtigungen",
      "nein",
      ""
     ],
     [
      "Deine Rechte als Kunde",
      "In Deutschland prüft die App Rechnungen, Abschläge und Preisänderungen auf das, was dir zusteht, jeder Hinweis mit Norm und Quelle.",
      "ja",
      "liest",
      "teilweise",
      "Sensor „Zu tun“, Benachrichtigungen",
      "nein",
      ""
     ],
     [
      "Brief schreiben",
      "Zu einem Hinweis oder an der Vertragskarte entsteht ein fertiger Brief als PDF oder Text, etwa zur Abschlagsanpassung oder Kündigung.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Ablesung prüfen",
      "Die App findet Stände, die nicht zu ihren Nachbarn passen oder doppelt eingetragen sind, und fragt nach, statt selbst zu korrigieren.",
      "teilweise",
      "liest zum Teil",
      "teilweise",
      "Sensor „Zu tun“",
      "nein",
      ""
     ],
     [
      "Heizgrenze anpassen",
      "Passt das Heizmodell mit einer anderen Heizgrenze deutlich besser, zeigt die App die Wirkung auf Saldo und Abschlag und übernimmt sie auf Knopfdruck.",
      "teilweise",
      "liest zum Teil",
      "teilweise",
      "Sensor „Zu tun“",
      "nein",
      ""
     ],
     [
      "Stand steht",
      "Bleibt ein automatisch gelieferter Stand drei Tage stehen, sagt es die App und räumt die stehenden Stände weg, sobald der Zähler wieder zählt. Bei Einspeisung, Speicher, Wallbox und Garten kommt der Hinweis nur, wenn er am Zähler eingeschaltet ist.",
      "teilweise",
      "liest zum Teil",
      "ja",
      "Hinweis „Stand steht“",
      "ja",
      "ioBroker, Node-RED, openHAB"
     ],
     [
      "Vorschläge der KI bestätigen",
      "Was deine KI eintragen will, steht als Vorschlag in „Zu tun“ und wird erst geschrieben, wenn du auf Übernehmen klickst.",
      "ja",
      "schlägt vor",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Verlauf",
      "Du siehst, wer was wann erledigt oder geändert hat, nimmst Schritte zurück und lädst den Verlauf als Tabelle.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Zugriffe der KI",
      "Ein Protokoll zeigt, welcher Schlüssel wann welches Werkzeug aufgerufen hat, ohne Inhalte.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "zaehlerstaende",
    "symbol": "klemmbrett",
    "name": "Zählerstände",
    "text": "Werte kommen von Hand, per Foto, aus einer Datei oder von selbst aus dem Smart Home.",
    "funktionen": [
     [
      "Alle Zähler in einem Durchgang",
      "Du trägst die Stände aller Zähler nacheinander ein, am Handy mit Weiter-Taste, und siehst sofort den Verbrauch seit dem letzten Stand.",
      "ja",
      "schlägt vor",
      "ja",
      "Stände senden",
      "ja",
      "ioBroker, Node-RED, openHAB"
     ],
     [
      "Rückfragen vor dem Speichern",
      "Bevor ein Stand gespeichert wird, fragt die App nach, wenn er auffällt: Komma vergessen, kleiner als der letzte, Datum in der Zukunft.",
      "ja",
      "schlägt vor",
      "teilweise",
      "Stände senden",
      "nein",
      ""
     ],
     [
      "Geschätzte und geplante Stände",
      "Ein Stand lässt sich als geschätzt markieren oder für einen künftigen Tag vormerken, er zählt erst, wenn der Tag da ist.",
      "teilweise",
      "schlägt vor, zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Foto als Beleg",
      "Zu jedem Stand passt ein Foto des Zählwerks, im Browser verkleinert und ohne Standortdaten.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Stand aus dem Foto vorschlagen",
      "Mit einem eigenen Sprachmodell im Heimnetz liest die App den Stand vom Foto und füllt das Feld vor, gespeichert wird erst durch dich.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Auslesen im Heimnetz"
     ],
     [
      "Ohne Netz erfassen",
      "Kommt ein Stand im Keller nicht beim Server an, wartet er im Browser und wird nachgesendet, ohne Doppel.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Verbrauch je Zeitraum",
      "Wo der Verbrauch schon fertig vorliegt, etwa die monatliche Verbrauchsinfo für Heizung und Warmwasser, trägst du ihn statt eines Stands ein.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Lieferung und Peilstand",
      "Heizöl und Pellets erfasst du über Lieferungen und Peilstände statt über Zählerstände.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Ablesungen aus einer Tabelle",
      "Eine Tabelle mit Ablesungen liest die App mit Vorschau ein: Jede Zeile zeigt ihre Wirkung, bevor etwas geschrieben wird.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Zeitreihen aus Portalen",
      "Viertelstunden-, Stunden- oder Tageswerte aus dem Portal von Netzbetreiber, Wechselrichter oder Wärmepumpe liest die App mit Spaltenzuordnung ein.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Dateien aus Portalen"
     ],
     [
      "Umzug aus einer anderen App",
      "Zähler und Stände ziehen aus dem Verlauf von Home Assistant oder aus einer Tabelle um, mit denselben Rückfragen wie beim Eintippen und einer Sicherung davor.",
      "nein",
      "bleibt in der App",
      "ja",
      "Verlauf übernehmen",
      "ja",
      "Tabelle (CSV)"
     ]
    ]
   },
   {
    "id": "posteingang",
    "symbol": "eingang",
    "name": "Posteingang",
    "text": "Die Post vom Versorger liest die App für dich: ablegen, auslesen lassen, prüfen, übernehmen.",
    "funktionen": [
     [
      "Versorgerpost ablegen",
      "Rechnung, Vertragsbestätigung, Preisänderung oder Kündigung legst du als PDF ab, vom Rechner, vom Handy oder von selbst über einen Ordner.",
      "teilweise",
      "liest zum Teil",
      "ja",
      "Post per E-Mail, Ordner in der Freigabe",
      "ja",
      "Überwachter Ordner, Kurzbefehl vom iPhone"
     ],
     [
      "Auslesen mit Belegstelle",
      "Ein Sprachmodell liest die Angaben aus dem Dokument, jede mit wörtlicher Belegstelle, und der Server markiert, was nicht belegt ist.",
      "ja",
      "schlägt vor",
      "nein",
      "",
      "ja",
      "Auslesen im Heimnetz, Auslesen in der Cloud"
     ],
     [
      "Prüfen und übernehmen",
      "Nach dem Abgleich mit deinem Bestand übernimmst du Stand, Rechnung, Preise oder Vertrag mit einem Klick, das Dokument hängt danach als Beleg daran.",
      "ja",
      "schlägt vor",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Was heißt das für dich?",
      "Zu jedem Brief sagt die App in einem Satz, was er bedeutet und was zu tun ist, etwa die Mehrkosten im Jahr.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Vertrag aus der Rechnung",
      "Gilt am Zähler noch kein Vertrag, legt eine Jahresrechnung ihn mit an: Preise je Abschnitt und der Abschlagsplan.",
      "ja",
      "schlägt vor",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Von Hand erfassen",
      "Ohne Auslesen trägst du die Werte neben dem geöffneten Dokument ein.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Haushalt aus Dokumenten anlegen",
      "Aus vielen Dokumenten auf einmal entsteht ein Entwurf des Haushalts mit Zählern und Verträgen, den du prüfst und übernimmst.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Auslesen im Heimnetz, Auslesen in der Cloud"
     ],
     [
      "Akte je Vertrag und Zähler",
      "An jedem Vertrag und Zähler liegen alle Dokumente dazu in zeitlicher Folge.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "verbrauch",
    "symbol": "verlaufskurve",
    "name": "Verbrauch",
    "text": "Je Verbrauchsart: Kennzahlen, Monate, Saldo und Vertrag, dazu Sonnenstrom, Wärmepumpe, Wallbox und Tank.",
    "funktionen": [
     [
      "Verbrauch je Art",
      "Für Gas, Strom, Wasser, Fernwärme, Heizwärme, Heizöl, Pellets und Sonnenstrom gibt es je eine Seite mit Kennzahlen und Monatsverlauf.",
      "ja",
      "liest",
      "teilweise",
      "Sensoren",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Monate und Jahre im Vergleich",
      "Die Monatstabelle stellt jedes Jahr neben das vorige und zeigt je Monat, ob der Wert gemessen, verteilt oder geschätzt ist.",
      "ja",
      "liest",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Gemessen oder witterungsbereinigt",
      "Bei Heizarten rechnet die App das Wetter heraus und beantwortet: mehr verbraucht oder nur kälter?",
      "ja",
      "liest",
      "nein",
      "",
      "ja",
      "Wetterdienst"
     ],
     [
      "Monatswerte nach dem Wetter",
      "Liegt eine Monatsgrenze zwischen zwei Ablesungen, verteilt die App Gas und Wärme nach den Gradtagen und Sonnenstrom nach der Einstrahlung.",
      "ja",
      "liest",
      "nein",
      "",
      "ja",
      "Wetterdienst"
     ],
     [
      "Ablesungen ansehen und korrigieren",
      "Alle Stände eines Zählers stehen in einer Liste, mit Quelle und Notiz, und lassen sich ändern oder löschen.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Saldo: Guthaben oder Nachzahlung",
      "Je Vertrag siehst du, wie Abschläge und Kosten zueinander stehen, getrennt nach Gemessenem bis zur letzten Ablesung und der Schätzung bis heute.",
      "ja",
      "liest",
      "ja",
      "Sensoren",
      "nein",
      ""
     ],
     [
      "Erwartete Abrechnung und Abschlagsvorschlag",
      "Die App schätzt, was am Stichtag herauskommt, mit Spanne, und schlägt einen passenden Abschlag vor.",
      "ja",
      "liest",
      "teilweise",
      "Sensoren",
      "nein",
      ""
     ],
     [
      "CO₂ je Verbrauchsart",
      "Zu jedem Energieträger rechnet die App den Ausstoß aus, mit Quelle des Faktors, bei Sonnenstrom das vermiedene CO₂.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "CO₂-Preis im Brennstoff",
      "In Deutschland weist die App aus, wie viel CO₂-Preis in Gas, Heizöl und Fernwärme steckt.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Tank für Heizöl und Pellets",
      "Ein Tankbuch aus Anfangsbestand, Lieferungen und Peilständen ergibt den Bestand im Tank und den Verbrauch dazwischen, Geschätztes ist gekennzeichnet.",
      "teilweise",
      "liest zum Teil",
      "ja",
      "Sensoren",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Tank mit früherem Bestand",
      "Nennst du beim Anlegen den Bestand an einem früheren Tag, beginnt der Tank dort, und du siehst gleich einen Verbrauch.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Sonnenstrom: Erzeugung, Eigenverbrauch, Autarkie",
      "Die App zeigt, wie viel die Anlage erzeugt, was du selbst nutzt, was ins Netz geht und was der Eigenverbrauch erspart.",
      "teilweise",
      "liest zum Teil",
      "teilweise",
      "Sensoren",
      "nein",
      ""
     ],
     [
      "Speicher und Amortisation",
      "Für Anlage und Speicher rechnet die App Verluste, Wirkungsgrad, Vollzyklen und den Stand der Amortisation aus.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Auszahlungen der Einspeisung",
      "Du hältst fest, was der Netzbetreiber für die Einspeisung schon ausgezahlt hat, und siehst, was noch offen ist. Seit 3.15 auch mit seinem Abschlagsplan am Vertrag: Die Karte rechnet die Abschläge selbst und sagt, ob sie reichen. Seine Gutschrift liest auf Wunsch der Posteingang aus (seit 3.15, experimentell).",
      "teilweise",
      "liest zum Teil",
      "ja",
      "Sensoren",
      "nein",
      ""
     ],
     [
      "Energiefluss im Haus",
      "Ein bewegtes Bild zeigt, wohin der Strom fließt: Sonne, Netz, Speicher, Haus, Wärmepumpe und Wallbox, für Jahr, Monat oder einen Tag.",
      "nein",
      "noch nicht",
      "teilweise",
      "Viertelstundenwerte",
      "ja",
      "Dateien aus Portalen"
     ],
     [
      "Wärmepumpe mit Jahresarbeitszahl",
      "Aus Wärmemengen- und Stromzähler rechnet die App, wie effizient die Wärmepumpe arbeitet, je Monat und für die Heizperiode.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Wärme fürs Warmwasser",
      "Für Warmwasserzähler rechnet die App aus, wie viel Wärme im warmen Wasser steckt.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Ladestrom-Nachweis für den Dienstwagen",
      "Je Monat die Menge an der Wallbox mit Vertragspreis oder Pauschale, als Tabelle und PDF mit Zählerständen.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ]
    ]
   },
   {
    "id": "kosten",
    "symbol": "geld",
    "name": "Kosten & Verträge",
    "text": "Verträge wie auf der Rechnung, dazu Wechsel prüfen, Rechnung prüfen und das Mietverhältnis.",
    "funktionen": [
     [
      "Verträge & Abschläge",
      "Je Zähler ein Vertrag mit Arbeitspreis, Grundpreis und Abschlag, tagesgenau: Eine Preisänderung zur Monatsmitte gilt ab ihrem Tag.",
      "teilweise",
      "schlägt vor, zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Boni und Sonderzahlungen",
      "Neukunden- und Treuebonus, Rückzahlung, Nachzahlung und freiwillige Abschlagszahlung fließen in Saldo und Vergleich ein.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Abschlag im Rhythmus des Versorgers",
      "Bucht der Versorger alle zwei oder drei Monate oder an festen Terminen ab, zählt die App die Abschläge je Termin.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Ein Vertrag für mehrere Zähler",
      "Hoch- und Niedertarif oder Zähler nebeneinander laufen über einen Vertrag mit einem Grundpreis, Saldo und Prognose gelten für die ganze Gruppe.",
      "ja",
      "liest",
      "ja",
      "Sensoren",
      "nein",
      ""
     ],
     [
      "Fernwärme mit Leistungs- und Messpreis",
      "Der Fernwärmevertrag kennt Leistungspreis, Messpreis und Anschlussleistung, wie sie auf der Rechnung stehen.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Wasser mit drei Sparten",
      "Trinkwasser, Schmutzwasser und Niederschlagswasser nach versiegelter Fläche rechnet die App getrennt, wie die Gebührenbescheide.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Steuerbare Verbraucher nach § 14a",
      "Das reduzierte Netzentgelt für Wärmepumpe oder Wallbox steht am Stromvertrag, auch mit den Zeitfenstern des Netzbetreibers.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Monatspreise für einen dynamischen Vertrag",
      "Für einen dynamischen Stromvertrag liest die App die Preise je Monat aus einer Datei ein.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Frühere Verträge",
      "Beendete und abgelöste Verträge stehen mit Laufzeit, Preisen, Saldo und Rechnung in einer eigenen Ansicht.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Verträge widersprechen sich",
      "Läuft ein Vertrag in einen späteren hinein, sagt es die App und bietet an, das Ende zu setzen.",
      "teilweise",
      "liest zum Teil",
      "teilweise",
      "Sensor „Zu tun“",
      "nein",
      ""
     ],
     [
      "Preiserhöhung und Sonderkündigung",
      "Kündigt der Versorger höhere Preise an, nennt die App die Mehrkosten, dein Sonderkündigungsrecht und den letzten Tag dafür.",
      "ja",
      "liest",
      "ja",
      "Sensor „Zu tun“, Benachrichtigungen",
      "ja",
      "Kalender-Abo"
     ],
     [
      "Wechsel prüfen",
      "Die App nennt den Jahresverbrauch fürs Vergleichsportal, den Wechseltermin aus Vertragsende und Kündigungsfrist und reiht deine Angebote nach den dauerhaften Kosten.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Rückblick: Was hätte ein anderer Tarif gekostet?",
      "Dieselben Angebote legt die App auf deinen gemessenen Verbrauch, Monat für Monat.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Dynamik-Check mit Börsenpreisen",
      "Die App rechnet nach, was ein dynamischer Stromtarif gekostet hätte, mit Börsenpreisen und, wo vorhanden, deinem eigenen Lastgang. Seit 3.15 antwortet die Karte „Lohnt sich ein dynamischer Tarif?“ mit einer Spanne gegen deine Rechnung.",
      "ja",
      "liest",
      "nein",
      "",
      "ja",
      "Börsenstrompreise, Tabelle (CSV)"
     ],
     [
      "Für den Wechsel bereithalten",
      "Marktlokation, Zählernummer und letzter Stand stehen zum Kopieren bereit, so wie der neue Anbieter sie abfragt.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Rechnung prüfen",
      "Die App rechnet die Jahresrechnung Abschnitt für Abschnitt nach und sagt „passt“ oder „prüfen“, mit Gründen.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Rechnung erfassen und buchen",
      "Die Werte „laut Rechnung“ trägst du ein oder übernimmst sie aus dem Posteingang, das Ergebnis buchst du als Nachzahlung oder Guthaben.",
      "teilweise",
      "schlägt vor, zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Gas: Zustandszahl und Brennwert",
      "Die App rechnet Kubikmeter in Kilowattstunden um, mit den Werten deiner Rechnung und ihren Stichtagen.",
      "teilweise",
      "schlägt vor, zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Mietverhältnis: Reicht die Vorauszahlung?",
      "Wer Heizung und Wasser über die Nebenkosten zahlt, sieht die Vorauszahlung gegen die erwarteten Kosten und die passende Höhe je Monat.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Nebenkostenabrechnungen mit Fristen",
      "Die Abrechnungen des Vermieters legst du mit PDF ab, und die Fristen für Abrechnung und Einwände stehen in „Zu tun“ und im Kalender.",
      "teilweise",
      "liest zum Teil",
      "teilweise",
      "Sensor „Zu tun“, Benachrichtigungen",
      "ja",
      "Kalender-Abo"
     ],
     [
      "CO₂-Kosten mit dem Vermieter teilen",
      "Zur Miete in Deutschland rechnet die App den Anteil des Vermieters aus und schreibt das Anschreiben als PDF.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "ja",
      "Kalender-Abo"
     ]
    ]
   },
   {
    "id": "auswertungen",
    "symbol": "saeulen",
    "name": "Auswertungen",
    "text": "Verstehen und vorhersehen: Kennzahlen, Analyse, Prognose, Flexibilität und der Jahresbericht.",
    "funktionen": [
     [
      "Effizienz des Gebäudes",
      "Der Heizverbrauch je Quadratmeter und Jahr steht in den Klassen A+ bis H, daneben eine Kennzahl nahe am Energieausweis.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Einordnung als Ampel",
      "Haushaltsstrom und Heizung je Quadratmeter und Wasser je Person stehen gegen Vergleichswerte, je Zeile mit Ampel und einem Satz.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Schaubilder mit deinen Zahlen",
      "Bewegte Erklärbilder zeigen, wohin dein Geld geht, ob es kälter war oder du mehr verbraucht hast und wie dein Vertrag läuft.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Analyse: Heizsignatur und Jahre im Vergleich",
      "Verbrauch und Temperatur stehen nebeneinander, fünf Modelle zeigen, wie dein Haus auf Kälte reagiert, und auffällige Monate fallen auf.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "ja",
      "Wetterdienst"
     ],
     [
      "Zäsur: vor und nach einer Sanierung",
      "Du datierst eine Sanierung am Zähler, ab dort rechnet jede Auswertung neu, und die Wirkung steht als Vorher und Nachher da.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Prognose mit Unsicherheitsband",
      "Die App schätzt Verbrauch und Kosten der nächsten Monate aus deinem Verlauf und dem Klima am Standort, mit der Spanne der meisten Jahre.",
      "ja",
      "liest",
      "ja",
      "Sensoren",
      "ja",
      "Wetterdienst"
     ],
     [
      "Prognose-Werkstatt: Was wäre wenn?",
      "Das Haus in drei Stufen: was es heute kostet, was Sparen ohne Geld bringt und wie ein Budget am meisten spart.",
      "ja",
      "schlägt vor",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Maßnahmen vergleichen",
      "Dämmung, neue Heizung, PV-Anlage, Speicher oder E-Auto: Die Werkstatt rechnet jede Kombination im Rahmen und schlägt drei vor.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Ergebnis als Bericht",
      "Die Werkstatt gibt ihr Ergebnis als Bericht im PDF weiter; ein gespeichertes Szenario hängt der Jahresbericht an.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Für Fachleute: Annahmen, Modell, Streuung",
      "Wer es genau wissen will, sieht jede Annahme mit Herkunft, wählt Modell und Heizkurve, stellt die Streuungen ein und sieht alle Kombinationen.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Flexibilität: wann Strom günstig ist",
      "Aus Verbrauch und Börsenpreis je Viertelstunde zeigt die App, was das Verschieben gebracht hat, und nennt günstige Stunden mit der Sonne.",
      "nein",
      "noch nicht",
      "teilweise",
      "Viertelstundenwerte",
      "ja",
      "Börsenstrompreise, Dateien aus Portalen"
     ],
     [
      "Dein Hebel je Gerät",
      "Die App rechnet in Geld aus, was das Verschieben bei Auto, Wärmepumpe, Speicher, Wasch- und Spülmaschine bringen kann.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Jahresbericht als PDF und zum Drucken",
      "Das Jahr für Leser ohne Technikhintergrund: das Wichtigste mit Ampeln, was zu tun ist, Fristen, Geld und je Verbrauchsart eine Seite.",
      "teilweise",
      "liest zum Teil",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "haushalt",
    "symbol": "block",
    "name": "Haushalt",
    "text": "Was du einmal einstellst: Zähler, Personen, Gebäude und Verbrauchsarten.",
    "funktionen": [
     [
      "Zähler verwalten",
      "Alle Zähler stehen an einem Ort, mehrere je Verbrauchsart, mit Rollen wie Wärmepumpe, Wallbox, Kalt- oder Warmwasser.",
      "teilweise",
      "liest zum Teil",
      "ja",
      "Sensoren, Stände senden",
      "nein",
      ""
     ],
     [
      "Zählertausch",
      "Ein Zähler bündelt seine Geräte mit Seriennummer, Einbau, Ausbau, Anfangs- und Endstand, der Verbrauch über den Tausch hinweg stimmt.",
      "teilweise",
      "schlägt vor, zum Teil",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Subzähler und Gruppen",
      "Ein Subzähler hinter dem Hauptzähler wird nicht doppelt gezählt, und Gruppen fassen Zähler zu einer Summe zusammen.",
      "teilweise",
      "liest zum Teil",
      "teilweise",
      "Sensoren",
      "nein",
      ""
     ],
     [
      "Assistent „Messkonzept einrichten“",
      "Der Assistent fragt nach dem Aufbau im Zählerschrank, zeigt ihn als Schaltbild und legt Zähler, Zählwerke, Gruppen und Verträge an.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "PV-Anlage, Speicher und Wärmepumpe am Zähler",
      "Investition, Inbetriebnahme, Speicher, Balkonkraftwerk und der Stromzähler der Wärmepumpe stehen am Zähler, als Grundlage für Amortisation und Jahresarbeitszahl.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Zähler samt Daten löschen",
      "Die Verwaltung löscht einen Zähler mit allen Werten und Verweisen darauf, nach einer Rückfrage und mit Sicherung davor.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Personen im Haushalt",
      "Namen für „Zuständig“ an Terminen, Zählern und Verträgen, auch ohne Anmeldung.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Gebäude und Wohnverhältnis",
      "Wohnfläche, Gebäude, Heizung, Warmwasser und ob du zur Miete wohnst: Daraus entstehen Effizienz, Einordnung und die Seiten, die zu dir passen.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Verbrauchsarten wählen",
      "Du schaltest ein, was dein Haus hat, und das Menü zeigt nur diese Arten.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Abrechnungsjahr mit Stichtag",
      "Je Verbrauchsart gilt der Stichtag deines Versorgers, und Übersicht, Saldo und Jahresbericht rechnen wahlweise nach Kalender- oder Abrechnungsjahr.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "verbindungen",
    "symbol": "stecker",
    "name": "Verbindungen",
    "text": "Was mit der App spricht und was ihre Daten bekommt. Alles ist freiwillig.",
    "funktionen": [
     [
      "Verbindungen auf einen Blick",
      "Eine Liste zeigt, was mit der App spricht, was eingerichtet ist und was aus ist, ohne eine einzige Verbindung läuft alles von Hand.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Post und Fotos auslesen einrichten",
      "Einmal einrichten, wer die Post liest: ein Sprachmodell im eigenen Heimnetz oder ein Dienst in der Cloud mit deinem Schlüssel.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "ja",
      "Auslesen im Heimnetz, Auslesen in der Cloud"
     ],
     [
      "Zählerstände aus Home Assistant",
      "Mit Token, einem Alias je Zähler und fertigen Vorlagen schickt Home Assistant die Stände von selbst, nach einem Ausfall auch als Stapel.",
      "nein",
      "bleibt in der App",
      "ja",
      "Stände senden",
      "nein",
      ""
     ],
     [
      "Viertelstundenwerte aus Home Assistant",
      "Schickt Home Assistant alle 15 Minuten einen Stand mit Zeitstempel, kennt die App den Verbrauch je Viertelstunde.",
      "nein",
      "noch nicht",
      "ja",
      "Viertelstundenwerte",
      "nein",
      ""
     ],
     [
      "Werte zurück nach Home Assistant",
      "Saldo, Verbrauch seit Jahresbeginn, Prognose, Tage seit der Ablesung, Tank und Auszahlungen stehen in Home Assistant als Sensoren.",
      "nein",
      "",
      "ja",
      "Sensoren",
      "nein",
      ""
     ],
     [
      "Integration aus dem Marketplace",
      "Die Integration (Marketplace, ehemals HACS) richtet alle Sensoren ohne YAML ein, jeder Zähler wird ein Gerät.",
      "nein",
      "",
      "ja",
      "Sensoren, Sensor „Zu tun“",
      "nein",
      ""
     ],
     [
      "Sensor „Zu tun“",
      "Ein Sensor in Home Assistant zählt die offenen Punkte und nennt den nächsten Punkt und den nächsten Termin.",
      "nein",
      "",
      "ja",
      "Sensor „Zu tun“",
      "nein",
      ""
     ],
     [
      "Benachrichtigungen an Home Assistant",
      "Die App meldet fällige Termine, Fristen, Warnungen und neue Post selbst an Home Assistant, jede Nachricht einmal.",
      "nein",
      "bleibt in der App",
      "ja",
      "Benachrichtigungen, HTTPS mit eigenem Zertifikat",
      "nein",
      ""
     ],
     [
      "Als App in Home Assistant",
      "Mit Home Assistant OS läuft Energietracker als App in der Seitenleiste, ohne eigenen Docker-Host, und die Daten liegen in den Sicherungen von Home Assistant.",
      "nein",
      "",
      "ja",
      "App mit Seitenleiste, Sicherung von Home Assistant",
      "nein",
      ""
     ],
     [
      "Updates der App in Home Assistant",
      "Als App in Home Assistant zeigen die Einstellungen statt des eigenen Hinweises auf neue Versionen den Weg zu „Automatische Updates“, mit Link auf die Info-Seite der App.",
      "nein",
      "",
      "ja",
      "App mit Seitenleiste",
      "nein",
      ""
     ],
     [
      "Anmeldung über Home Assistant",
      "In der App für Home Assistant öffnet jeder Benutzer von Home Assistant den Energietracker ohne eigenes Passwort.",
      "nein",
      "",
      "ja",
      "Anmeldung über Home Assistant",
      "nein",
      ""
     ],
     [
      "ioBroker, Node-RED und openHAB",
      "Andere Systeme im Haus schicken Stände über denselben Weg wie Home Assistant.",
      "nein",
      "",
      "nein",
      "",
      "ja",
      "ioBroker, Node-RED, openHAB"
     ],
     [
      "Wetterdaten vom eigenen Standort",
      "Die App holt Temperaturen und das Klima von 30 Jahren für deinen Ort, gleicht täglich ab oder nimmt eine Tabelle.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Wetterdienst, Tabelle (CSV)"
     ],
     [
      "Ladevorgänge aus evcc",
      "Die Ladevorgänge der Wallbox kommen als Datei aus evcc oder per Abruf im Heimnetz, je Monat mit Menge, Sonnenanteil und Preis.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "evcc"
     ],
     [
      "Kalender-Abo",
      "Termine, Kündigungsstichtage, Vertragsenden und fällige Ablesungen stehen im eigenen Kalender, mit Vorwarnung.",
      "nein",
      "noch nicht",
      "teilweise",
      "Kalender in Home Assistant",
      "ja",
      "Kalender-Abo"
     ],
     [
      "KI-Assistenten anbinden",
      "Du schaltest die KI-Schnittstelle (MCP) ein, legst einen Schlüssel an und kopierst die Vorlage für dein KI-Programm, ab Werk ist sie aus.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Fertige Aufträge für die KI",
      "Monatsbericht, Jahresbericht, Rechnung prüfen und „Was steht an“ stehen im KI-Programm als fertige Aufträge bereit.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Schutz bei der KI",
      "Geschrieben wird nur nach deiner Bestätigung in der App, Kennnummern und Originale gehen nur mit eigenem Schalter hinaus, und jeder Schlüssel hat Ratengrenzen.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Schlüssel an einem Ort",
      "Token für Home Assistant, KI-Schlüssel und API-Schlüssel mit Lese- oder Verwaltungsrecht legst du an einer Stelle an und widerrufst sie dort.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "ja",
      "Offene Schnittstelle"
     ],
     [
      "Offene Schnittstelle für eigene Skripte",
      "Alles, was die Oberfläche kann, geht auch über die Schnittstelle, mit Stabilitätszusage.",
      "nein",
      "",
      "nein",
      "",
      "ja",
      "Offene Schnittstelle, ioBroker, Node-RED, openHAB"
     ],
     [
      "Sicherheit im Heimnetz",
      "Mit einem eigenen Stammzertifikat spricht die App Dienste im Heimnetz über HTTPS an.",
      "nein",
      "bleibt in der App",
      "teilweise",
      "HTTPS mit eigenem Zertifikat",
      "ja",
      "evcc, Auslesen im Heimnetz"
     ]
    ]
   },
   {
    "id": "einstellungen",
    "symbol": "zahnrad",
    "name": "Einstellungen",
    "text": "Sprache und Land, Darstellung, Sicherung, Zugang und die Rechenparameter.",
    "funktionen": [
     [
      "Einstellungen mit Suche",
      "Du suchst nach dem, was du ändern willst, und „Für dich“ zeigt, was zu deinem Haushalt gehört.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Nutzungsstufen",
      "Einsteiger, Erfahren oder Experte: Die Stufe bestimmt, was die Oberfläche zeigt, gerechnet wird in jeder alles.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Sieben Sprachen",
      "Deutsch, Englisch, Französisch, Italienisch, Spanisch, Portugiesisch und Niederländisch, je Gerät oder Person wählbar.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Länderprofile",
      "Für neun Länder stimmen Währung, Formate, Zeitzone, Heizgrenze, CO₂-Faktor, Gaseinheiten und die Begriffe der Rechnung.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Hell, dunkel oder wie das System",
      "Ein Knopf schaltet im Kreis, das Symbol zeigt, was gilt.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Anzeige und Erinnerungen",
      "Du legst fest, was die Übersicht zeigt und wie viele Tage vorher die App an Fristen und Ablesungen erinnert.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Sicherung und Wiederherstellung",
      "Alle Daten samt Fotos gehen in eine Datei, vor dem Einspielen geprüft und als Vorschau gezeigt, und vor jedem Einspielen legt die App eine Sicherung des Stands an.",
      "nein",
      "bleibt in der App",
      "teilweise",
      "Sicherung von Home Assistant",
      "nein",
      ""
     ],
     [
      "Wieder in Betrieb nach einer Sicherung",
      "Nach dem Einspielen führt eine Liste durch das, was nicht in der Sicherung steckt: Zugänge, Token und Verbindungen.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Verbindungen prüfen nach dem Einspielen",
      "Die Liste nennt die eingerichteten Verbindungen mit eigener Seite, und schon das Öffnen der Seite Verbindungen hakt den Punkt ab.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Export als Tabelle",
      "Monatsübersicht, Zählerstände, Lieferungen, Zeiträume und Temperaturen lädst du als Tabelle für Excel, LibreOffice oder Skripte.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "ja",
      "Tabelle (CSV)"
     ],
     [
      "Belege verwalten",
      "Fotos und Dokumente, die an Ständen, Rechnungen und Verträgen hängen, stehen in einer Liste.",
      "nein",
      "noch nicht",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Anmeldung",
      "Ab Werk ohne Anmeldung, auf Wunsch mit Passwort oder über einen vorgeschalteten Proxy.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "ja",
      "Anmeldung über einen Proxy"
     ],
     [
      "Benutzer und Rollen",
      "Mit Anmeldung hat jede Person einen eigenen Zugang, die Rolle Verwaltung oder Mitglied und ihre eigene Stufe und Sprache.",
      "nein",
      "bleibt in der App",
      "teilweise",
      "Anmeldung über Home Assistant",
      "nein",
      ""
     ],
     [
      "Sicherheits-Check, Hostnamen und Einbetten",
      "Die App zeigt, wie sie erreichbar ist, und du legst fest, unter welchen Namen sie antwortet und ob sie eingebettet werden darf.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Rechenparameter",
      "Prognosemodell, Empfehlungen, CO₂-Faktoren und CO₂-Preis lassen sich anpassen, jede Vorgabe nennt ihre Quelle.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Version, Diagnose und Gesundheitscheck",
      "Die Seite System nennt Version und Datenverzeichnis und prüft, ob alles läuft.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "ja",
      "Offene Schnittstelle"
     ],
     [
      "Hinweis auf neue Versionen",
      "Die App sagt, wenn es eine neue Version gibt, und zeigt nach dem Update, was neu ist.",
      "nein",
      "",
      "nein",
      "",
      "ja",
      "Versionsprüfung"
     ]
    ]
   },
   {
    "id": "hilfe",
    "symbol": "hilfe",
    "name": "Hilfe und Einstieg",
    "text": "Vom ersten Start bis zum Nachschlagen: Assistent, Beispielhaushalte, Handbuch und Bedienung am Handy.",
    "funktionen": [
     [
      "Assistent „Mein Haus einrichten“",
      "Sechs Stationen mit je einer Frage führen zum eigenen Haus, danach gibt es genau die Zähler, die es braucht.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Balkonkraftwerk im Assistenten",
      "Ein Balkonkraftwerk bekommt nur den Zähler der Erzeugung, ohne Einspeisezähler, und die Liste führt zum angenommenen Eigenverbrauch.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Erste Schritte und Hauszustand",
      "Eine Liste führt vom ersten Stand bis zum Vertrag und hakt sich aus deinen Daten selbst ab, oben steht immer, wo das Haus steht.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Beispielhaushalte ansehen",
      "Fünf Beispielhaushalte und ein Schaufenster zeigen die App mit Daten, deine eigenen bleiben unberührt, und „Verlassen“ führt zum Stand davor.",
      "teilweise",
      "liest zum Teil",
      "teilweise",
      "Stände senden",
      "nein",
      ""
     ],
     [
      "Neu anfangen",
      "Du leerst das Haus ganz oder behältst Zähler und Verträge, immer mit einer Sicherung davor.",
      "nein",
      "bleibt in der App",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Wegweiser: Welcher Weg passt zu dir?",
      "Ein paar Fragen führen zum passenden Aufbau, von ganz ohne Verbindung bis zum Smart Home, jeder Weg als Bild.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "So richtest du ein",
      "Eine Karte zeigt jede Frage des Einstiegs und markiert, wo du gerade stehst.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Handbuch in der App",
      "Das ganze Handbuch liegt auf dem eigenen Server, passend zur Version und ohne Internet, auf Deutsch und Englisch.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Suche in Hilfe und Handbuch",
      "Oben in der Hilfe suchst du über Begriffe, Anwendungsfälle und das ganze Handbuch, und ein Treffer führt in seinen Abschnitt.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Abschnitte zum Aufklappen",
      "In Hilfe und Handbuch stehen die Inhalte in Abschnitten zum Aufklappen, beim Öffnen zugeklappt, und ein Sprung öffnet seinen Abschnitt.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Was Energietracker kann",
      "Eine Tabelle nennt jede Funktion der App und sagt, was davon die KI, Home Assistant und andere Anbindungen können.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Glossar und Erklärungen zum Antippen",
      "Neben Fachbegriffen steht ein ⓘ, das den Begriff erklärt, auch mit seinem Wortlaut auf der Rechnung deines Landes.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Woher eine Zahl kommt",
      "Jede Zahl sagt, ob sie gemessen, eingetragen, verteilt, angenommen oder geschätzt ist.",
      "ja",
      "liest",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Anwendungsfälle und Anleitungen",
      "Typische Haushalte von der Mietwohnung bis zum Eigenheim mit Wärmepumpe stehen Schritt für Schritt bereit.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Am Handy wie eine App",
      "Unten liegt eine Leiste mit „＋ Erfassen“ in der Daumenzone, Dialoge kommen als Blatt, und die Seite lässt sich auf dem Home-Bildschirm ablegen.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Für Tastatur und Vorleser",
      "Kontraste nach WCAG AA, unter jedem Diagramm die Zahlen als Tabelle und eine Kurzbeschreibung für Vorleser.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   }
  ]
 },
 "en": {
  "n": 153,
  "ki": 65,
  "ha": 44,
  "an": 44,
  "spalten": {
   "ki": "AI assistant",
   "ha": "Home Assistant",
   "an": "Other connections"
  },
  "zeichen": {
   "ja": "works fully",
   "teilweise": "works in part",
   "nein": "does not work"
  },
  "gruppen": [
   {
    "id": "uebersicht",
    "symbol": "home",
    "name": "Overview",
    "text": "At a glance: what is due, where the balance stands and how consumption is going.",
    "funktionen": [
     [
      "Three answers at a glance",
      "The overview tells you what to do, whether you will get money back and whether you are using more or less than last year.",
      "ja",
      "reads",
      "ja",
      "Sensors, “To do” sensor",
      "nein",
      ""
     ],
     [
      "Tile per utility",
      "For each utility you see consumption, costs and the trend against the same months last year, with a small chart.",
      "ja",
      "reads",
      "teilweise",
      "Sensors",
      "nein",
      ""
     ],
     [
      "Total energy",
      "A chart stacks all energy sources per month in kilowatt hours, excluding water and solar power, so you see the whole house at once.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "zutun",
    "symbol": "aufgaben",
    "name": "To do",
    "text": "Everything waiting for you: deadlines, dates, notices, mail and your AI’s proposals.",
    "funktionen": [
     [
      "Open items in one place",
      "Deadlines, due readings, recommendations, notices on your rights and new mail sit in one list, most urgent first.",
      "ja",
      "reads",
      "ja",
      "“To do” sensor, Notifications",
      "nein",
      ""
     ],
     [
      "Mark as done, with undo",
      "You tick an item off with a date, note and receipt, and undo it if it was a mistake.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Dates",
      "Maintenance, chimney sweep, calibration deadlines and your own dates, recurring if you like, so nothing is forgotten.",
      "teilweise",
      "proposes, in part",
      "ja",
      "“To do” sensor, Notifications",
      "ja",
      "Calendar subscription"
     ],
     [
      "Notice periods and contract end",
      "The app reminds you in three stages up to the cancellation deadline and tells you when a price guarantee ends or a deadline has been missed.",
      "ja",
      "reads",
      "ja",
      "“To do” sensor, Notifications",
      "ja",
      "Calendar subscription"
     ],
     [
      "Reading due",
      "The app tells you when a meter should be read again.",
      "ja",
      "reads",
      "ja",
      "Sensors, Notifications",
      "ja",
      "Calendar subscription"
     ],
     [
      "Responsible person",
      "Dates, meters and contracts show who is responsible, and you can filter the list by that.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "ja",
      "Calendar subscription"
     ],
     [
      "Recommendations from your data",
      "The app suggests what is worth doing, for example when a month is far above expectation, and you hide what does not apply to you.",
      "ja",
      "reads",
      "teilweise",
      "Notifications",
      "nein",
      ""
     ],
     [
      "Your rights as a customer",
      "In Germany the app checks bills, advance payments and price changes for what you are entitled to, each notice citing the legal provision and its source.",
      "ja",
      "reads",
      "teilweise",
      "“To do” sensor, Notifications",
      "nein",
      ""
     ],
     [
      "Write a letter",
      "From a notice or the contract card the app writes a ready-to-send letter as PDF or text, for example to adjust the advance payment or to give notice.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Check a reading",
      "The app finds readings that do not fit their neighbours or were entered twice, and asks instead of correcting them itself.",
      "teilweise",
      "reads in part",
      "teilweise",
      "“To do” sensor",
      "nein",
      ""
     ],
     [
      "Adjust the heating limit",
      "If the heating model fits much better with a different heating limit, the app shows the effect on balance and advance payment and applies it with one click.",
      "teilweise",
      "reads in part",
      "teilweise",
      "“To do” sensor",
      "nein",
      ""
     ],
     [
      "Reading unchanged",
      "If an automatically sent reading stays the same for three days, the app tells you and removes the unchanged readings as soon as the meter counts again. For feed-in, battery, EV charger and garden meters, the note only appears when switched on at the meter.",
      "teilweise",
      "reads in part",
      "ja",
      "“Same reading” notice",
      "ja",
      "ioBroker, Node-RED, openHAB"
     ],
     [
      "Confirm AI proposals",
      "Whatever your AI wants to enter appears as a proposal in “To do” and is only written when you click “Take over”.",
      "ja",
      "proposes",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "History",
      "You see who did or changed what and when, undo steps and download the history as a table.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ],
     [
      "AI access",
      "A log shows which key called which tool and when, without any content.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "zaehlerstaende",
    "symbol": "klemmbrett",
    "name": "Meter readings",
    "text": "Values come in by hand, by photo, from a file or automatically from the smart home.",
    "funktionen": [
     [
      "All meters in one go",
      "You enter the readings of all meters one after another, on a phone with a Next key, and see the consumption since the last reading straight away.",
      "ja",
      "proposes",
      "ja",
      "Sending readings",
      "ja",
      "ioBroker, Node-RED, openHAB"
     ],
     [
      "Checks before saving",
      "Before a reading is saved, the app asks about anything odd: a missing decimal separator, a value below the last one, a date in the future.",
      "ja",
      "proposes",
      "teilweise",
      "Sending readings",
      "nein",
      ""
     ],
     [
      "Estimated and planned readings",
      "A reading can be marked as estimated or scheduled for a future day; it only counts once that day arrives.",
      "teilweise",
      "proposes, in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Photo as a receipt",
      "Each reading can have a photo of the meter, resized in the browser and without location data.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Suggest the reading from the photo",
      "With your own language model on the home network, the app reads the value from the photo and fills in the field; only you save it.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Reading on the home network"
     ],
     [
      "Entering offline",
      "If a reading from the basement does not reach the server, it waits in the browser and is sent later, without duplicates.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Consumption per period",
      "Where the consumption is already known, such as the monthly consumption information for heating and hot water, you enter it instead of a reading.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ],
     [
      "Delivery and tank reading",
      "You record heating oil and pellets through deliveries and tank readings instead of meter readings.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ],
     [
      "Readings from a table",
      "The app imports a table of readings with a preview: each row shows its effect before anything is written.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ],
     [
      "Time series from portals",
      "The app imports quarter-hour, hourly or daily values from grid operator, inverter or heat pump portals, with column mapping.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Files from portals"
     ],
     [
      "Moving from another app",
      "Meters and readings move over from the Home Assistant history or from a table, with the same checks as when typing and a backup first.",
      "nein",
      "stays in the app",
      "ja",
      "Importing the history",
      "ja",
      "Table (CSV)"
     ]
    ]
   },
   {
    "id": "posteingang",
    "symbol": "eingang",
    "name": "Inbox",
    "text": "The app reads your supplier’s mail for you: file it, have it read, check it, take it over.",
    "funktionen": [
     [
      "File supplier mail",
      "You file a bill, contract confirmation, price change or cancellation as a PDF, from your computer, your phone or automatically through a folder.",
      "teilweise",
      "reads in part",
      "ja",
      "Supplier mail by email, Folder in the share",
      "ja",
      "Watched folder, iPhone shortcut"
     ],
     [
      "Reading with source passages",
      "A language model reads the details from the document, each with a verbatim source passage, and the server flags anything the document does not support.",
      "ja",
      "proposes",
      "nein",
      "",
      "ja",
      "Reading on the home network, Reading in the cloud"
     ],
     [
      "Check and take over",
      "After a comparison with your data you take over the reading, bill, prices or contract with one click, and the document is then attached as a receipt.",
      "ja",
      "proposes",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "What does this mean for you?",
      "For each letter the app says in one sentence what it means and what to do, for example the extra costs per year.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Contract from the bill",
      "If the meter has no contract yet, an annual bill creates one too: prices per period and the advance payment plan.",
      "ja",
      "proposes",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Entering by hand",
      "Without automatic reading, you enter the values next to the open document.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Set up the household from documents",
      "From many documents at once the app drafts the household with meters and contracts, which you check and take over.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Reading on the home network, Reading in the cloud"
     ],
     [
      "File per contract and meter",
      "Each contract and meter keeps all its documents in date order.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "verbrauch",
    "symbol": "verlaufskurve",
    "name": "Consumption",
    "text": "Per utility: key figures, months, balance and contract, plus solar power, heat pump, wallbox and tank.",
    "funktionen": [
     [
      "Consumption per utility",
      "Gas, electricity, water, district heating, heat, heating oil, pellets and solar power each have a page with key figures and a monthly chart.",
      "ja",
      "reads",
      "teilweise",
      "Sensors",
      "ja",
      "Table (CSV)"
     ],
     [
      "Months and years compared",
      "The monthly table puts each year next to the previous one and shows for each month whether the value is measured, distributed or estimated.",
      "ja",
      "reads",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ],
     [
      "Measured or weather-adjusted",
      "For heating, the app removes the effect of the weather and answers: did you use more, or was it just colder?",
      "ja",
      "reads",
      "nein",
      "",
      "ja",
      "Weather service"
     ],
     [
      "Monthly values by the weather",
      "If a month boundary falls between two readings, the app spreads gas and heat by degree days and solar power by solar radiation.",
      "ja",
      "reads",
      "nein",
      "",
      "ja",
      "Weather service"
     ],
     [
      "View and correct readings",
      "All readings of a meter are in one list, with source and note, and can be changed or deleted.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ],
     [
      "Balance: credit or additional payment",
      "For each contract you see how advance payments compare with costs, split into what is measured up to the last reading and the estimate up to today.",
      "ja",
      "reads",
      "ja",
      "Sensors",
      "nein",
      ""
     ],
     [
      "Expected bill and suggested advance payment",
      "The app estimates the result on the billing date, with a range, and suggests a suitable advance payment.",
      "ja",
      "reads",
      "teilweise",
      "Sensors",
      "nein",
      ""
     ],
     [
      "CO₂ per utility",
      "For each energy source the app calculates the emissions, naming where the factor comes from; for solar power, the CO₂ avoided.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "CO₂ price in fuel",
      "In Germany the app shows how much CO₂ price is included in gas, heating oil and district heating.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Tank for heating oil and pellets",
      "A tank ledger of initial stock, deliveries and tank readings gives the stock in the tank and the consumption in between, with estimates marked.",
      "teilweise",
      "reads in part",
      "ja",
      "Sensors",
      "ja",
      "Table (CSV)"
     ],
     [
      "Tank with an earlier stock",
      "If you enter the stock on an earlier day when creating the tank, the tank starts there and you see consumption straight away.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Solar power: generation, self-consumption, self-sufficiency",
      "The app shows how much the system generates, what you use yourself, what goes into the grid and what self-consumption saves.",
      "teilweise",
      "reads in part",
      "teilweise",
      "Sensors",
      "nein",
      ""
     ],
     [
      "Battery and payback",
      "For the system and battery, the app works out losses, efficiency, full cycles and how far along the payback is.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Feed-in payouts",
      "You record what the grid operator has already paid out for the feed-in and see what is still outstanding. Since 3.15 also with its advance plan at the contract: the card counts the advances itself and tells you whether they are enough. The inbox can read its credit statement (since 3.15, experimental).",
      "teilweise",
      "reads in part",
      "ja",
      "Sensors",
      "nein",
      ""
     ],
     [
      "Energy flow in the house",
      "An animation shows where the electricity flows: sun, grid, battery, house, heat pump and wallbox, for a year, a month or a single day.",
      "nein",
      "not yet",
      "teilweise",
      "Quarter-hour values",
      "ja",
      "Files from portals"
     ],
     [
      "Heat pump with seasonal performance factor",
      "From the heat meter and the electricity meter, the app works out how efficiently the heat pump runs, per month and over the heating season.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Heat for hot water",
      "For hot water meters the app works out how much heat is in the hot water.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Charging record for the company car",
      "The monthly amount at the wallbox at contract price or flat rate, as a table and as a PDF with meter readings.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ]
    ]
   },
   {
    "id": "kosten",
    "symbol": "geld",
    "name": "Costs & contracts",
    "text": "Contracts as they appear on the bill, plus tariff switch, bill check and tenancy.",
    "funktionen": [
     [
      "Contracts & payments",
      "One contract per meter with unit price, standing charge and advance payment, to the day: a price change mid-month applies from that day.",
      "teilweise",
      "proposes, in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Bonuses and special payments",
      "Sign-up and loyalty bonuses, refunds, additional payments and voluntary advance payments feed into the balance and the comparison.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Advance payments on the supplier’s schedule",
      "If the supplier collects every two or three months or on fixed dates, the app counts each advance payment on its date.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "One contract for several meters",
      "Peak and off-peak, or meters side by side, run under one contract with one standing charge; balance and forecast cover the whole group.",
      "ja",
      "reads",
      "ja",
      "Sensors",
      "nein",
      ""
     ],
     [
      "District heating with capacity and metering charges",
      "The district heating contract holds capacity charge, metering charge and connected load as shown on the bill.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Water in three parts",
      "The app calculates drinking water, waste water and rainwater (by sealed area) separately, as fee assessments do.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Controllable consumers under § 14a",
      "The reduced grid fee for a heat pump or wallbox is set on the electricity contract, including the grid operator’s time windows.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Monthly prices for a dynamic contract",
      "For a dynamic electricity contract the app imports the monthly prices from a file.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ],
     [
      "Past contracts",
      "Ended and replaced contracts have their own view with term, prices, balance and bill.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Conflicting contracts",
      "If a contract overlaps a later one, the app tells you and offers to set the end date.",
      "teilweise",
      "reads in part",
      "teilweise",
      "“To do” sensor",
      "nein",
      ""
     ],
     [
      "Price increase and special right to terminate",
      "If the supplier announces higher prices, the app shows the extra costs, your special right to terminate and the last day to use it.",
      "ja",
      "reads",
      "ja",
      "“To do” sensor, Notifications",
      "ja",
      "Calendar subscription"
     ],
     [
      "Tariff switch",
      "The app gives the annual consumption for comparison sites, the switch date from contract end and notice period, and ranks your offers by their long-term costs.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Looking back: what would another tariff have cost?",
      "The app applies the same offers to your measured consumption, month by month.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Dynamic tariff check with wholesale prices",
      "The app works out what a dynamic electricity tariff would have cost, using wholesale prices and, where available, your own load profile. Since 3.15 the card “Is a dynamic tariff worth it?” answers with a range against your bill.",
      "ja",
      "reads",
      "nein",
      "",
      "ja",
      "Wholesale electricity prices, Table (CSV)"
     ],
     [
      "Ready for the switch",
      "Market location, meter number and last reading are ready to copy, just as the new supplier asks for them.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Check a bill",
      "The app recalculates the annual bill section by section and says “matches” or “check”, with reasons.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Record and book a bill",
      "You enter the values “According to the bill” or take them from the inbox, and book the result as an additional payment or a credit.",
      "teilweise",
      "proposes, in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Gas: volume correction factor and calorific value",
      "The app converts cubic metres into kilowatt hours using the values on your bill and the dates they apply from.",
      "teilweise",
      "proposes, in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Tenancy: is the prepayment enough?",
      "If you pay for heating and water through service charges, you see the prepayment against the expected costs and the right amount per month.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Service charge statements with deadlines",
      "You file the landlord’s statements with their PDF, and the deadlines for the statement and objections appear in “To do” and the calendar.",
      "teilweise",
      "reads in part",
      "teilweise",
      "“To do” sensor, Notifications",
      "ja",
      "Calendar subscription"
     ],
     [
      "Sharing CO₂ costs with the landlord",
      "For tenants in Germany the app works out the landlord’s share and writes the cover letter as a PDF.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "ja",
      "Calendar subscription"
     ]
    ]
   },
   {
    "id": "auswertungen",
    "symbol": "saeulen",
    "name": "Insights",
    "text": "Understand and look ahead: key figures, analysis, forecast, flexibility and the annual report.",
    "funktionen": [
     [
      "Building efficiency",
      "Heating consumption per square metre and year is shown in classes A+ to H, alongside a certificate-style figure.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Benchmark as a traffic light",
      "Household electricity, heating per square metre and water per person are set against benchmarks, each row with a traffic light and one sentence.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Charts with your figures",
      "Animated explainer charts show where your money goes, whether it was colder or you used more, and how your contract is doing.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Analysis: heating signature and years compared",
      "Consumption and temperature side by side: five models show how your house responds to cold, and unusual months stand out.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "ja",
      "Weather service"
     ],
     [
      "Baseline date: before and after a renovation",
      "You enter the date of a renovation on the meter; from then on every analysis starts afresh, and the effect is shown as before and after.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Forecast with uncertainty band",
      "The app estimates consumption and costs for the coming months from your history and the local climate, with the range covering most years.",
      "ja",
      "reads",
      "ja",
      "Sensors",
      "ja",
      "Weather service"
     ],
     [
      "Forecast workshop: what if?",
      "The house in three stages: what it costs today, what saving without money brings and how a budget saves the most.",
      "ja",
      "proposes",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Compare measures",
      "Insulation, new heating, a solar system, a battery or an electric car: the workshop calculates every combination within the limits and suggests three.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "The result as a report",
      "The workshop passes on its result as a report in a PDF; the annual report attaches a saved scenario.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "For experts: assumptions, model, spread",
      "If you want the details, you see every assumption with its origin, choose the model and heating curve, set the spreads and see all combinations.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Flexibility: when electricity is cheap",
      "From consumption and wholesale price per quarter hour, the app shows what shifting has gained and names cheap hours with sunshine.",
      "nein",
      "not yet",
      "teilweise",
      "Quarter-hour values",
      "ja",
      "Wholesale electricity prices, Files from portals"
     ],
     [
      "Your lever per appliance",
      "The app works out in money what shifting can gain for the car, heat pump, battery, washing machine and dishwasher.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Annual report as PDF and for printing",
      "The year for readers without a technical background: the essentials with traffic lights, what to do, deadlines, money and one page per utility.",
      "teilweise",
      "reads in part",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "haushalt",
    "symbol": "block",
    "name": "Household",
    "text": "What you set up once: meters, people, building and utilities.",
    "funktionen": [
     [
      "Manage meters",
      "All meters are in one place, several per utility, with roles such as heat pump, wallbox, cold or hot water.",
      "teilweise",
      "reads in part",
      "ja",
      "Sensors, Sending readings",
      "nein",
      ""
     ],
     [
      "Meter swap",
      "A meter groups its devices with serial number, installation, removal, start and final reading, so consumption across the swap is correct.",
      "teilweise",
      "proposes, in part",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Sub-meters and groups",
      "A sub-meter behind the main meter is not counted twice, and groups combine meters into one total.",
      "teilweise",
      "reads in part",
      "teilweise",
      "Sensors",
      "nein",
      ""
     ],
     [
      "“Set up metering concept” assistant",
      "The assistant asks about the layout in the meter cabinet, shows it as a diagram and creates meters, registers, groups and contracts.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Solar system, battery and heat pump on the meter",
      "Investment, commissioning, battery, plug-in solar device and the heat pump’s electricity meter are stored on the meter, as the basis for payback and seasonal performance factor.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Delete a meter with its data",
      "An admin deletes a meter with all its values and references, after a confirmation and with a backup first.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "People in the household",
      "Names for “Responsible” on dates, meters and contracts, even without sign-in.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Building and tenure",
      "Living area, building, heating, hot water and whether you rent: these determine efficiency, benchmark and the pages that suit you.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Choose utilities",
      "You switch on what your home has, and the menu shows only those utilities.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Billing year with billing date",
      "Each utility uses your supplier’s billing date, and the overview, balance and annual report calculate by calendar year or billing year, as you choose.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   },
   {
    "id": "verbindungen",
    "symbol": "stecker",
    "name": "Connections",
    "text": "What talks to the app and what receives its data. All of it is optional.",
    "funktionen": [
     [
      "Connections at a glance",
      "A list shows what talks to the app, what is set up and what is off; without any connection, everything works by hand.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Set up reading mail and photos",
      "Set up once who reads the mail: a language model on your home network or a cloud service with your key.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "ja",
      "Reading on the home network, Reading in the cloud"
     ],
     [
      "Meter readings from Home Assistant",
      "With a token, an alias per meter and ready-made templates, Home Assistant sends readings automatically, including as a batch after an outage.",
      "nein",
      "stays in the app",
      "ja",
      "Sending readings",
      "nein",
      ""
     ],
     [
      "Quarter-hour values from Home Assistant",
      "If Home Assistant sends a timestamped reading every 15 minutes, the app knows the consumption per quarter hour.",
      "nein",
      "not yet",
      "ja",
      "Quarter-hour values",
      "nein",
      ""
     ],
     [
      "Values back to Home Assistant",
      "Balance, consumption this year, forecast, days since the last reading, tank and payouts appear as sensors in Home Assistant.",
      "nein",
      "",
      "ja",
      "Sensors",
      "nein",
      ""
     ],
     [
      "Integration from the Marketplace",
      "The integration (Marketplace, formerly HACS) sets up all sensors without YAML, and each meter becomes a device.",
      "nein",
      "",
      "ja",
      "Sensors, “To do” sensor",
      "nein",
      ""
     ],
     [
      "“To do” sensor",
      "A sensor in Home Assistant counts the open items and names the next item and the next date.",
      "nein",
      "",
      "ja",
      "“To do” sensor",
      "nein",
      ""
     ],
     [
      "Notifications to Home Assistant",
      "The app sends due dates, deadlines, warnings and new mail to Home Assistant on its own, each message only once.",
      "nein",
      "stays in the app",
      "ja",
      "Notifications, HTTPS with your own certificate",
      "nein",
      ""
     ],
     [
      "As an app in Home Assistant",
      "With Home Assistant OS, Energietracker runs as an app in the sidebar without a separate Docker host, and its data is in Home Assistant’s backups.",
      "nein",
      "",
      "ja",
      "App in the sidebar, Home Assistant backup",
      "nein",
      ""
     ],
     [
      "App updates in Home Assistant",
      "As an app in Home Assistant, the settings point to “Auto update” instead of the app’s own new version notice, with a link to the app’s info page.",
      "nein",
      "",
      "ja",
      "App in the sidebar",
      "nein",
      ""
     ],
     [
      "Sign-in through Home Assistant",
      "In the app for Home Assistant, every Home Assistant user opens Energietracker without a separate password.",
      "nein",
      "",
      "ja",
      "Sign-in through Home Assistant",
      "nein",
      ""
     ],
     [
      "ioBroker, Node-RED and openHAB",
      "Other systems in the house send readings the same way as Home Assistant.",
      "nein",
      "",
      "nein",
      "",
      "ja",
      "ioBroker, Node-RED, openHAB"
     ],
     [
      "Weather data for your location",
      "The app fetches temperatures and the 30-year climate for your location, updates daily or imports a table.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Weather service, Table (CSV)"
     ],
     [
      "Charging sessions from evcc",
      "Wallbox charging sessions come from evcc as a file or fetched over the home network, per month with amount, solar share and price.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "evcc"
     ],
     [
      "Calendar subscription",
      "Dates, cancellation deadlines, contract ends and due readings appear in your own calendar, with advance warning.",
      "nein",
      "not yet",
      "teilweise",
      "Calendar in Home Assistant",
      "ja",
      "Calendar subscription"
     ],
     [
      "Connect AI assistants",
      "You switch on the AI interface (MCP), create a key and copy the template for your AI program; it is off by default.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Ready-made tasks for the AI",
      "Monthly report, annual report, checking a bill and “What is coming up?” are ready-made tasks in the AI program.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Safeguards for the AI",
      "Nothing is written until you confirm in the app, identifiers and originals only go out with their own switch, and each key has rate limits.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Keys in one place",
      "You create the Home Assistant token, AI keys and API keys with read or admin rights in one place, and revoke them there.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "ja",
      "Open API"
     ],
     [
      "Open API for your own scripts",
      "Everything the user interface can do also works through the API, with a stability promise.",
      "nein",
      "",
      "nein",
      "",
      "ja",
      "Open API, ioBroker, Node-RED, openHAB"
     ],
     [
      "Home network security",
      "With your own root certificate, the app reaches services on the home network over HTTPS.",
      "nein",
      "stays in the app",
      "teilweise",
      "HTTPS with your own certificate",
      "ja",
      "evcc, Reading on the home network"
     ]
    ]
   },
   {
    "id": "einstellungen",
    "symbol": "zahnrad",
    "name": "Settings",
    "text": "Language and country, display, backup, access and the calculation parameters.",
    "funktionen": [
     [
      "Settings with search",
      "You search for what you want to change, and “For you” shows what belongs to your household.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Usage levels",
      "Beginner, Experienced or Expert: the level decides what the interface shows; every level calculates everything.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Seven languages",
      "German, English, French, Italian, Spanish, Portuguese and Dutch, selectable per device or person.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Country profiles",
      "For nine countries, currency, formats, time zone, heating limit, CO₂ factor, gas units and billing terms are set correctly.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Light, dark or system",
      "One button cycles through the modes; the icon shows the current one.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Display and reminders",
      "You decide what the overview shows and how many days ahead the app reminds you of deadlines and readings.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Backup and restore",
      "All data including photos goes into one file, checked and shown as a preview before restoring, and before every restore the app makes a backup of the current state.",
      "nein",
      "stays in the app",
      "teilweise",
      "Home Assistant backup",
      "nein",
      ""
     ],
     [
      "Up and running again after a restore",
      "After a restore, a list takes you through what the backup does not contain: sign-ins, tokens and connections.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Check connections after restoring",
      "The list names the connections that are set up and have their own page, and just opening the Connections page ticks the item off.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Export as a table",
      "You download the monthly overview, meter readings, deliveries, periods and temperatures as a table for Excel, LibreOffice or scripts.",
      "nein",
      "not yet",
      "nein",
      "",
      "ja",
      "Table (CSV)"
     ],
     [
      "Manage receipts",
      "Photos and documents attached to readings, bills and contracts are in one list.",
      "nein",
      "not yet",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Sign-in",
      "No sign-in by default; optionally a password or a proxy in front of the app.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "ja",
      "Sign-in through a proxy"
     ],
     [
      "Users and roles",
      "With sign-in, each person has their own account, the role Admin or Member, and their own level and language.",
      "nein",
      "stays in the app",
      "teilweise",
      "Sign-in through Home Assistant",
      "nein",
      ""
     ],
     [
      "Security check, host names and embedding",
      "The app shows how it can be reached, and you decide under which names it answers and whether it may be embedded.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Calculation parameters",
      "Forecast model, recommendations, CO₂ factors and CO₂ price can be adjusted, each default names its source.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Version, diagnostics and health check",
      "The System page shows the version and data directory and checks that everything is running.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "ja",
      "Open API"
     ],
     [
      "New version notice",
      "The app tells you when a new version is out and shows what’s new after the update.",
      "nein",
      "",
      "nein",
      "",
      "ja",
      "Version check"
     ]
    ]
   },
   {
    "id": "hilfe",
    "symbol": "hilfe",
    "name": "Help and getting started",
    "text": "From the first start to looking things up: assistant, sample households, handbook and use on the phone.",
    "funktionen": [
     [
      "“Set up my home” assistant",
      "Six stations, one question each, lead to your own home; afterwards it has exactly the meters it needs.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Plug-in solar device in the assistant",
      "A plug-in solar device only gets the generation meter, without a feed-in meter, and the list leads you to the assumed self-consumption.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Getting started and home status",
      "A list leads from the first reading to the contract and ticks itself off from your data; the top always shows where your home stands.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "View sample households",
      "Five sample households and a showcase show the app with data; your own data stays untouched, and “Leave” takes you back to where you were.",
      "teilweise",
      "reads in part",
      "teilweise",
      "Sending readings",
      "nein",
      ""
     ],
     [
      "Start over",
      "You empty the home completely or keep meters and contracts, always with a backup beforehand.",
      "nein",
      "stays in the app",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Setup guide: which way suits you?",
      "A few questions lead to the right setup, from no connection at all to a smart home, each way shown as a picture.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "How to set up",
      "A map shows every question of the setup and marks where you are now.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Handbook in the app",
      "The whole handbook is on your own server, matching your version and available offline, in German and English.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Search in help and handbook",
      "At the top of Help you search terms, use cases and the whole handbook, and a result takes you to its section.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Expandable sections",
      "In Help and the handbook, content sits in expandable sections, collapsed when you open the page, and a link opens its section.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "What Energietracker can do",
      "A table lists every function of the app and which of them the AI, Home Assistant and other connections can use.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Glossary and tap-to-explain",
      "Technical terms have an ⓘ next to them that explains the term, including how it is worded on bills in your country.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Where a figure comes from",
      "Every figure says whether it is measured, entered, distributed, assumed or estimated.",
      "ja",
      "reads",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Use cases and guides",
      "Typical households, from a rented flat to a house with a heat pump, are described step by step.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "Like an app on the phone",
      "A bar at the bottom puts “＋ Add” within thumb reach, dialogs open as sheets, and the page can be added to the home screen.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ],
     [
      "For keyboard and screen readers",
      "Contrast to WCAG AA, with the figures as a table below each chart and a short description for screen readers.",
      "nein",
      "",
      "nein",
      "",
      "nein",
      ""
     ]
    ]
   }
  ]
 }
};
