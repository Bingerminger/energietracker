# Energietracker — Roadmap

Was als Nächstes kommt, in einfachen Worten. Woran gerade gearbeitet wird, zeigt das
[Projektboard](https://github.com/users/Bingerminger/projects/1), den Stand jedes Releases die
[Milestones](https://github.com/Bingerminger/energietracker/milestones). Eigene Wünsche
kannst du jederzeit unter [Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas)
einreichen.

*In English:* [roadmap.en.md](roadmap.en.md). Für Mitwirkende: die [Planung](roadmap-planung.md) mit
allen offenen Punkten und Regeln, frühere Konzepte im [Archiv](roadmap-archiv.md).

**Stand:** 28.11.2026 · **Aktuelle Version:** v3.13.0

---

## Als Nächstes

Die Reihenfolge steht, die Termine werden je Release angekündigt. Ein Release hat ein Thema und
erscheint, wenn es fertig und geprüft ist, in der Regel nach ein bis drei Wochen.

| Version | Thema | Worum es geht |
|---|---|---|
| **v3.14.0** | **Lange Verläufe, Umzug und ein neuer Einstieg** | **Neu dazu: ein Einstieg, der bei null anfängt.** Leer anfangen, einen Beispielhaushalt ansehen und wieder verlassen, neu anfangen mit einer Sicherung davor, Zähler nur für die Arten, die das Haus hat, und eine Liste „Erste Schritte“ vom Einfachen zum Ausführlichen (#94). Dafür erscheint 3.14 später. Viele Jahre Daten bleiben schnell, und wer aus einer anderen App kommt, bringt seine Historie mit: ein Import mit freier Spaltenzuordnung und Trockenlauf, dazu der Verlauf aus Home Assistant. Die Monatswerte verteilen den Verbrauch zwischen zwei Ablesungen nach dem Wetter, ähnlich dem Gradtagzahlverfahren der Versorger; Abrechnung und Saldo bleiben tagesanteilig. Die App meldet, wenn ein Zählerstand aus Home Assistant tagelang gleich bleibt (#69), und der Wetterabruf wartet, wenn Open-Meteo überlastet ist. Dazu Korrekturen beim Saldo von Zählern mit Verbrauch je Zeitraum, bei Abschlägen nach einem Einzug und bei der Kündigung in der Grundversorgung (immer zwei Wochen). **Offen gesagt: Die Prognose der Wärmepumpe und der PV nach dem Wetter bleibt aus.** In einer Vorstudie am Prüfhaushalt hat kein Baustein seine vorab festgelegte Schwelle erreicht, auch nicht mit gekrümmter Heizkurve (#38). Die Hinweise in der App bleiben, ein neuer Anlauf hat noch kein Release. |
| **v3.15.0** | **Für alle verständlich** | Anleitungen auf Französisch, Italienisch, Spanisch, Portugiesisch und Niederländisch, Länderprofile für Österreich und die Schweiz. Dazu werden Preisänderungen mitten im Abrechnungsjahr aufgeteilt wie beim Versorger (Gas nach Gradtagzahlen), rechtzeitig vor den ersten Rechnungen über den 1.1.2027. |

---

## Später

- **v4.0.0 — Mehrere Objekte:** mehrere Immobilien und kleine Verwaltungen in einer Installation,
  Nebenkosten- und Heizkostenabrechnung als Vermieter, Aufteilung des CO₂-Preises. Vorher fragen wir in
  Discussions, was ihr dafür braucht.
- **Speicher mit Netz- und Solarstrom (MiSpeL),** sobald die Regeln dafür feststehen, spätestens 2027.
- **Ideen ohne Termin:** Fristen und Abschläge als Kalender und „Zu tun“ als Aufgabenliste in Home Assistant,
  Preise für das Energie-Dashboard, ein Wechselangebot gegen den eigenen Verbrauch prüfen, „Lohnt sich ein
  dynamischer Tarif?“ mit den eigenen Viertelstunden, § 14a Modul 1 oder 2 nachrechnen, weitere Länder in Europa.
  Was davon zuerst kommt, entscheidet ihr: Gebt den Ideen im
  [Board](https://github.com/users/Bingerminger/projects/1/views/3) unter „Angenommen“ einen 👍, neue Ideen gern
  unter [Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas).
- **Jedes Jahr:** CO₂-Preis und Strompreispauschale, sobald sie veröffentlicht sind.

## Bewusst nicht geplant

- Eine eigene Auslesung von Smart Metern: Das macht Home Assistant, der Energietracker übernimmt die Werte.
- Ein Cloud-Dienst mit Konten: Deine Daten bleiben auf deinem Gerät.
- Eine eigene Steuerung von Speicher und Auto: Das machen evcc und Home Assistant.

---

## Wünsche und Fehler melden

- **Ideen** unter [Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas).
  Gib bestehenden Ideen ein 👍, so sehen wir, was vielen wichtig ist. Vor jedem Release werden die Ideen
  bewertet: Nutzen für viele, Nähe zu Rechnung und Verständnis, Aufwand, Datenschutz. Angenommene Ideen
  bekommen einen Milestone, abgelehnte eine kurze Begründung.
- **Fehler** als [Issue](https://github.com/Bingerminger/energietracker/issues/new/choose), am besten mit
  Version, Schritten und einem erfundenen Beispiel statt echter Rechnungen.
- **Sicherheitslücken** bitte nicht öffentlich, sondern wie in [SECURITY.md](SECURITY.md) beschrieben.

---

## Zuletzt erschienen

| Version | Datum | Thema |
|---|---|---|
| v3.13.0 | 17.11.2026 | Speicher, Wallbox und HT/NT in der Prognose: die Einspeisung nach der Sonne, ein neuer Speicher und eine neue Wallbox in der Prognose, HT und NT als ein Vertrag (#40), die Rückfrage beim Eintragen kennt die Jahreszeit (#65), die Integration aus dem Marketplace (ehemals HACS) |
| v3.12.0 | 10.11.2026 | Energietracker für deine KI: MCP mit Herkunft je Zahl, Vorschläge statt Schreiben, die HACS-Integration, eine neue Oberfläche, der Saldo von Zählergruppen (#58) |
| v3.11.0 | 04.11.2026 | Deine Rechte als Kunde: sieben Prüfungen mit Quelle, fünf Briefe, Preisänderungen im Posteingang, widersprüchliche Verträge |
| v3.10.1 | 03.11.2026 | Sicherheitskorrekturen im Docker-Image |
| v3.10.0 | 03.11.2026 | Versprochen und abgesichert: Saldo aus einem Guss, die Zusagen aus #36, #38, #40, #41 und #49, ein schlankeres, signiertes Image |
| v3.9.0 | 27.10.2026 | Jeder Vertrag zahlt nur seinen Teil: Messkonzepte, Home Assistant, der Vertrag aus der Rechnung |
| v3.7.0 | 22.10.2026 | Post vom Versorger: Dokumente automatisch einlesen und verwalten |
| v3.6.0 | 20.10.2026 | Was wäre wenn, und wie auf der Rechnung |
| v3.5.0 | 14.10.2026 | Wer, wann, wohin |
| v3.4.0 | 13.10.2026 | Klar und sicher |
| v3.3.0 | 12.10.2026 | Was Flexibilität wert ist |
| v3.2.0 | 09.10.2026 | Leicht für jeden |
| v3.1.0 | 07.10.2026 | Für jeden Haushalt |
| v3.0.0 | 07.10.2026 | Frei zum Ausprobieren |

Alle Änderungen im Detail: [CHANGELOG](CHANGELOG.md).
