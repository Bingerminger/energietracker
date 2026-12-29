# Sonderzahlungen (F1003)

**Deutsch** · [English](../en/verstehen/10-sonderzahlungen.md)

> Gilt für **Gas, Strom, Wasser und Fernwärme** — alle Arten mit
> Zählerständen, Abschlägen und einer Abrechnung. Wasser seit v3.5.0
> ([#34](https://github.com/Bingerminger/energietracker/issues/34)); bis
> v3.4 fehlte dort der Abschnitt, obwohl auch die Wasserabrechnung mit einer
> Nach- oder Rückzahlung endet. Keine Sonderzahlungen haben die
> lieferbasierten Träger Heizöl/Pellets (keine Abschlags-Saldierung) und die
> PV-Einspeisung (Vergütung statt Kosten; ihren Abschlagsplan kennt sie seit
> v3.15.0, die Endabrechnung trägst du als Auszahlung ein, s.
> [PV, Abschnitt 13a](12-pv.md#13a-abschlagsplan-des-netzbetreibers-v3150)).

## Wozu

Der laufende Saldo eines Vertrags ist im Normalfall
`Kosten − gezahlte Abschläge`. In der Realität gibt es darüber hinaus
einmalige Geldbewegungen, die nicht in das monatliche Abschlagsraster
passen: die Jahresabrechnung bringt eine Rückzahlung oder Nachzahlung,
oder man leistet freiwillig eine zusätzliche Abschlagszahlung. F1003
bildet genau diese fünf Fälle ab.

## Die fünf Arten

| Art | Geldrichtung | Wirkung auf den Saldo | Verändert künftigen Abschlag? |
|---|---|---|---|
| Rückzahlung (mit Auswirkung) | Versorger → Kunde | Saldo **steigt** | **Ja** |
| Rückzahlung (ohne Auswirkung) | Versorger → Kunde | Saldo **steigt** | Nein |
| Nachzahlung (mit Auswirkung) | Kunde → Versorger | Saldo **sinkt** | **Ja** |
| Nachzahlung (ohne Auswirkung) | Kunde → Versorger | Saldo **sinkt** | Nein |
| Abschlagszahlung | Kunde → Versorger | Saldo **sinkt** | Nein |

Die Beträge werden immer **positiv** erfasst — das Vorzeichen im Saldo
ergibt sich ausschließlich aus der gewählten Art, nicht aus der
Eingabe.

## Saldo-Formel

```
Saldo = Kosten − gezahlte Abschläge + Sonderzahlungs-Netto

Sonderzahlungs-Netto = Σ Rückzahlung − Σ Nachzahlung − Σ Abschlagszahlung
```

Intuition: Eine **Rückzahlung** bedeutet, dass man zuvor zu viel
gezahlt hatte; erhält man dieses Guthaben zurück, ist die Überzahlung
ausgeglichen — der Saldo bewegt sich nach oben Richtung Null. Eine
**Nachzahlung** begleicht eine Unterzahlung — der Saldo sinkt Richtung
Null. Eine zusätzliche **Abschlagszahlung** wirkt wie ein weiterer
Abschlag und senkt die offene Schuld.

## Welche Sonderzahlungen im Saldo zählen

<!-- doc-claim: special-payments-which-count (SpecialPaymentsLikeTheBillingYearTest) -->
Die Formel gilt für die Sonderzahlungen **im Zeitraum des Saldos**. Mit
Zählerständen rechnet der Saldo eines Vertrags über ein Abrechnungsjahr: die
laufende Abrechnungsperiode bzw. das Abrechnungsjahr, in das sein Ende fällt.
Dort zählen **wie im Abrechnungsjahr nur zusätzliche Abschlagszahlungen bis zum
Vertragsende**:

- **Rück- und Nachzahlungen zählen dort nie.** Sie sind das Ergebnis einer
  Abrechnung und gleichen sie aus; in den Saldo bis zur nächsten Abrechnung
  gehören sie nicht.
- **Zahlungen nach dem Vertragsende zählen nicht.**
- Ein **beendeter Vertrag** ist ausgeglichen (0,00 €, „Ausgeglichen: abgerechnet
  mit der Rechnung bis …“), sobald
  seine Schlussrechnung erfasst und gebucht ist (*Rechnung prüfen* → „Als
  Sonderzahlung buchen“). Eine von Hand eingetragene Rückzahlung allein gleicht
  ihn nicht aus.

Ohne Abrechnungsjahr (Zähler mit Verbrauch je Zeitraum, Zähler noch ohne
Ablesung) zählen alle Sonderzahlungen ab dem Beginn des Saldos. Bis v3.14 galt
die Regel nur für einen Vertrag, der vor seiner Periode begann; einer, der mit
ihr oder in ihr begann, zählte alle Sonderzahlungen
([#114](https://github.com/Bingerminger/energietracker/issues/114)).
<!-- /doc-claim -->

## Wo Sonderzahlungen erscheinen (seit v2.5.1)

- **Saldo-Karte** des laufenden Vertrags: die Sonderzahlungen, die im Saldo
  zählen (s. oben), einzeln unter dem Abschlag.
- **Tabelle „Verträge & Abschläge"** (Verbrauchsansicht): Spalte
  **Sonderzahlungen** neben *Bonus*, für jeden Vertrag der Historie. Sie
  zeigt das **Netto aus Kundensicht** der Sonderzahlungen, die im Saldo zählen
  (s. oben) — Rückzahlungen erhalten zählen
  positiv (`+142,50 €`), Nach- und Abschlagszahlungen geleistet negativ;
  bei mehreren Posten steht die Anzahl dahinter. Antippen klappt jeden Posten
  mit Datum, Art, Betrag und Notiz auf (bis v2.12 ein Tooltip). Ein
  Hinweistext unter der Tabelle erklärt beide Spalten.
- Die Spalte gibt es bei Gas, Strom, Wasser (seit v3.5.0) und Fernwärme. Die
  PV-Einspeisung kennt keine Sonderzahlungen; dort entfällt sie.
- **Übersicht und Hochrechnung:** Der Saldo heute und der erwartete Saldo am
  Vertragsende enthalten das Netto der Sonderzahlungen, die im Saldo zählen — bei Wasser genauso
  wie bei Gas, Strom und Fernwärme. Eine Art *mit Auswirkung* setzt den
  Abschlag ab ihrem Stichtag, auch in der **Prognose**.
- **Versorgerrechnung buchen:** „Als Sonderzahlung buchen“ unter *Rechnung
  prüfen* legt das Ergebnis als Sonderzahlung „ohne Auswirkung“ an — seit
  v3.5.0 auch im Wasservertrag. Bis v3.4 hieß eine Wasserrechnung danach
  „gebucht“, im Vertrag kam aber nichts an. Solche Rechnungen bieten das
  Buchen wieder an, solange der Wasservertrag seither nicht gespeichert
  wurde; sonst die Nach- oder Rückzahlung von Hand eintragen.
- *Bonus* und *Sonderzahlungen* bleiben getrennt: Ein Bonus ist Teil des
  Vertrags (Sofort-, Wechsel-, Neukundenbonus) und mindert die Kosten; eine
  Sonderzahlung ist Geld, das außerhalb des Abschlagsplans geflossen ist.
  Beide gehen in den Saldo ein, aber an verschiedenen Stellen der Formel.

## „mit Auswirkung auf Abschlagszahlungen"

Nach einer Jahresabrechnung passt der Versorger oft auch den künftigen
Monatsabschlag an (z. B. nach einem Guthaben nach unten, nach einer
Nachforderung nach oben). Wählt man eine *mit-Auswirkung*-Art, erfasst
man zusätzlich den **neuen Monatsabschlag** und den **Stichtag**, ab
dem er gilt. Dieser Punkt wird intern in den effektiven Abschlagsplan
gemischt — die monatliche Abschlagsberechnung greift ihn automatisch
auf, genau so, als hätte man eine reguläre Abschlagsänderung gepflegt.

Beispiel: Jahresabrechnung 2023 ergibt 142,50 € Guthaben; der Abschlag
sinkt zum 01.04.2024 von 110 € auf 95 €.

→ Eine Sonderzahlung „Rückzahlung (mit Auswirkung)" mit Betrag 142,50,
  neuem Abschlag 95 € und Stichtag 2024-04-01. Ab April rechnet die App mit
  95 €/Monat weiter. Den Saldo des laufenden Abrechnungsjahrs ändert die
  Rückzahlung nicht ([oben](#welche-sonderzahlungen-im-saldo-zählen)).

*(v3.14.0)* **Abschlag mit Terminen:** Nennt der Plan Termine (etwa elf im
Jahr, 15.02. bis 15.12.), gilt der neue Abschlag an denselben Terminen.

- **Im Jahr der Sonderzahlung** an den Terminen ab ihrem Stichtag.
- **Im Jahr danach an allen Terminen des Plans**, jährlich zu denselben Tagen,
  bis eine neue Abschlagszeile kommt. Liegt der Stichtag nach dem letzten
  Termin, gilt das gleich ab dem Stichtag.
- **Ein kurzer Plan** (etwa der erste nach einem Einzug) geht wie bisher nach
  dem letzten Termin im Takt des Plans weiter.

Bis v3.13 fehlten im Jahr danach die Raten vor dem Stichtag. Mit einem neuen
Abschlag ab Juli zählt die App jetzt auch die vom 15.02. bis 15.06.

## Typische Stolpersteine

- **Doppelerfassung Rückzahlung + Abschlagssenkung getrennt.** Wer die
  Abschlagssenkung schon als regulären `advance_payments`-Eintrag
  pflegt, sollte **nicht** zusätzlich die *mit-Auswirkung*-Variante
  nehmen, sonst wird der Abschlag doppelt gesetzt. Faustregel: entweder
  reguläre Abschlagsänderung **oder** *mit-Auswirkung* — nicht beides
  für denselben Stichtag.
- **Vorzeichen.** Betrag immer positiv eingeben. Eine Nachzahlung mit
  negativem Betrag zu „tricksen" ist nicht nötig und wird ohnehin auf
  den Positivwert normalisiert.
- **Falsche Art.** „Abschlagszahlung" ist die freiwillige
  Zusatzzahlung. Die Zahlung, die man nach einer Abrechnung leistet,
  ist eine **Nachzahlung**.

[← Glossar](09-glossar.md) · [Grundlagen](00-overview.md)
