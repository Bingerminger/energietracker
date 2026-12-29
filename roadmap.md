# Energietracker — Roadmap

Was als Nächstes kommt, in einfachen Worten. Woran gerade gearbeitet wird, zeigt das
[Projektboard](https://github.com/users/Bingerminger/projects/1), den Stand jedes Releases die
[Milestones](https://github.com/Bingerminger/energietracker/milestones). Eigene Wünsche
kannst du jederzeit unter [Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas)
einreichen.

*In English:* [roadmap.en.md](roadmap.en.md). Für Mitwirkende: die [Planung](roadmap-planung.md) mit
allen offenen Punkten und Regeln, frühere Konzepte im [Archiv](roadmap-archiv.md).

**Stand:** 29.12.2026 · **Aktuelle Version:** v3.15.1

---

## Als Nächstes

Die Reihenfolge steht, die Termine werden je Release angekündigt. Ein Release hat ein Thema und
erscheint, wenn es fertig und geprüft ist, in der Regel nach zwei bis vier Wochen.

| Version | Thema | Für dich | Unter der Haube |
|---|---|---|---|
| **v3.16.0** | **Für alle verständlich** | Lange Texte in der App übersichtlich wie die neue Hilfe, die Kosten aus Home Assistant als eigene Statistik, Vorlagen für den Umzug aus verbreiteten Apps. | Die Verbrauchsrechnung zieht in kleinere Bausteine, mit unveränderten Zahlen: die Grundlage für einen neuen Anlauf der Prognose nach dem Wetter. |

---

## Später

- **v4.0.0 — Mehrere Objekte:** mehrere Immobilien und kleine Verwaltungen in einer Installation,
  Nebenkosten- und Heizkostenabrechnung als Vermieter, Aufteilung des CO₂-Preises. Vorher fragen wir in
  Discussions, was ihr dafür braucht.
- **Weitere Länder und Sprachen:** Österreich und die Schweiz kommen, sobald jemand von dort mit einer eigenen Rechnung
  testet ([#80](https://github.com/Bingerminger/energietracker/issues/80)); Anleitungen in weiteren Sprachen kommen mit den
  Ländern ([#79](https://github.com/Bingerminger/energietracker/issues/79)).
- **Speicher mit Netz- und Solarstrom (MiSpeL),** sobald die Regeln dafür feststehen, spätestens 2027.
- **Wärmepumpe und PV-Prognose nach dem Wetter:** In einer Vorstudie am Prüfhaushalt hat kein Baustein seine vorab
  festgelegte Schwelle erreicht, auch nicht mit gekrümmter Heizkurve (#38). Die Hinweise in der App bleiben, ein
  neuer Anlauf hat noch kein Release.
- **Ideen ohne Termin:** ein Wechselangebot gegen den eigenen Verbrauch prüfen, weitere Länder in Europa.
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
| v3.15.1 | 29.12.2026 | **Fehlerkorrekturen.** **Für dich:** Vergleiche mit gleichen Seiten (#134, #135), der Jahreswechsel bei Abschlag und Einspeisung (#136, #137, #138), unklare Preise bleiben im Posteingang offen (#139, #140), Sicherungen auch mit beschädigtem Beleg (#142), die Werkstatt bei Gruppen, Förderung und langen Krediten (#144 bis #148), kein Verbrauch geht mehr verloren (#141, #152, #153), CO₂-Kosten nach einem Lieferantenwechsel (#151). |
| v3.15.0 | 24.12.2026 | **Was können wir sparen?** **Für dich:** die Werkstatt rechnet in drei Stufen mit deinen Daten, was du heute zahlst, was ohne Geld geht und was Solar, Speicher, Wärmepumpe oder Dämmung bringen, mit Bericht als PDF; Dokumente zuordnen und im Archiv wiederfinden (#123, #124); lohnt sich ein dynamischer Tarif (#88) und Modul 1, 2 oder 3 nach § 14a (#89); Preise mitten im Jahr aufgeteilt wie beim Versorger; Preise für das Energie-Dashboard von Home Assistant (#84), dazu Kalender, Aufgaben und Diagnose (#83, #86); das Balkonkraftwerk als eigener Fall (#100); die Gutschrift des Netzbetreibers im Posteingang (#82, experimentell); der Abschlagsplan der Einspeisung (#128). **Unter der Haube:** die deutschen Regeln in einem eigenen Länder-Modul, PHP 8.6. |
| v3.14.0 | 08.12.2026 | Neuer Einstieg, Umzug aus anderen Apps, Monate nach dem Wetter: leer anfangen, einen Beispielhaushalt ansehen und wieder verlassen, neu anfangen mit einer Sicherung davor, Zähler nur für die gewählten Arten und eine Liste „Erste Schritte“ (#94), Zähler und Stände aus dem Verlauf von Home Assistant oder einer Tabelle, Monatswerte nach Gradtagen und Sonne, ein Hinweis bei stehenden Ständen aus Home Assistant (#69), lange Verläufe schneller, ein Saldo, der am Vertragsende stehen bleibt, die Grundversorgung mit zwei Wochen Frist |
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
