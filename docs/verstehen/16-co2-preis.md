# CO₂-Preis im Brennstoff

**Deutsch** · [English](../en/verstehen/16-co2-preis.md)

[← Heizwärme](15-waerme.md) · [Kompendium-Index](../README.md)

Seit **v3.1.0** zeigt der Energietracker, wie viel CO₂-Preis in deinen Kosten
für Gas und Heizöl steckt — und für Fernwärme, wenn du den Emissionsfaktor
deines Wärmenetzes kennst. Das ist ein **Ausweis, kein Aufschlag**: Der Betrag
ist schon in deinem Arbeitspreis enthalten. Die App macht ihn sichtbar, damit
du siehst, was ein steigender CO₂-Preis für dich bedeutet. Zur Miete teilst du
die CO₂-Kosten unter Umständen mit dem Vermieter:
[CO₂-Kosten mit dem Vermieter teilen](../anleitungen/co2-aufteilung.md).

> Eine Hilfsrechnung, keine Rechtsberatung. Die Gesetze nennt diese Seite zur
> Orientierung, ohne Gewähr.

---

## 1. Was der CO₂-Preis ist

Seit 2021 zahlen in Deutschland die Lieferanten von Erdgas und Heizöl für jede
Tonne CO₂, die beim Verbrennen ihrer Brennstoffe entsteht, einen Preis — nach
dem **Brennstoffemissionshandelsgesetz (BEHG)**. Sie geben ihn über den
Arbeitspreis an ihre Kunden weiter. Bis 2025 war der Preis je Jahr fest, für
2026 gilt ein Korridor von 55 bis 65 € je Tonne (§ 10 Abs. 2 BEHG).

**2027 (Stand 21.12.2026).**

- **Der Korridor von 55 bis 65 € je Tonne gilt auch 2027:** „Für die Jahre 2026
  und 2027 wird ein Preiskorridor mit einem Mindestpreis von 55 Euro pro
  Emissionszertifikat und einem Höchstpreis von 65 Euro pro Emissionszertifikat
  festgelegt.“ (§ 10 Abs. 2 Satz 4 BEHG, Wortlaut auf gesetze-im-internet.de
  abgerufen am 10.12.2026; beschlossen vom Bundestag am 15.10.2026,
  BT-Drucksache 21/8626).
- **Seit dem 21.12.2026 rechnet die App für 2027 mit 65,00 €** je Tonne: Das ist
  der maßgebliche Preis nach § 4 Abs. 1 Nr. 3 CO2KostAufG, veröffentlicht von
  der DEHSt im Umweltbundesamt am 11.12.2026 ([§ 4](#4-preis-je-jahr)).

Quellen: [Textarchiv des Bundestags, 15.10.2026](https://www.bundestag.de/dokumente/textarchiv/2026/kw42-de-brennstoffemissionshandelsgesetz-1223608),
[Gesetzesbeschluss, BR-Drucksache 624/26](https://dserver.bundestag.de/brd/2026/0624-26.pdf)
(abgerufen 09.11.2026).

Der **europäische Emissionshandel für Gebäude und Straßenverkehr (ETS2)**
startet 2028: Art. 2 der Verordnung (EU) 2026/667 verschiebt ihn um ein Jahr.
Wie hoch der Preis dann ist, steht nicht fest. Für Jahre ohne festen Preis
rechnet die App mit dem zuletzt bekannten Wert und sagt das dazu
([§ 4](#4-preis-je-jahr)).

Den CO₂-Preis kennt die App nur für **Deutschland** (Länderprofil DE). In
anderen Ländern fehlt die Karte; die API antwortet mit `supported: false` und
einem Hinweis ([Länderprofile](14-laenderprofile.md)).

## 2. Ausweis, kein Aufschlag

Die App addiert den CO₂-Preis **nicht** zu deinen Kosten — er steckt in dem
Arbeitspreis, den du am Vertrag eingetragen hast. Sie rechnet nur aus, welcher
Teil davon CO₂-Preis ist:

- **mit Umsatzsteuer**, wie der Arbeitspreis auf deiner Rechnung — so weisen
  auch die Rechnungen den CO₂-Anteil aus (CO2KostAufG § 3 Abs. 3: Emissionen ×
  CO₂-Preis „zuzüglich einer auf diesen Betrag anfallenden Umsatzsteuer“); das
  ist die große Zahl auf der Karte;
- **ohne Umsatzsteuer** (netto) in der Zeile darunter.

**Welche Umsatzsteuer.** In der Regel 19 %. Auf Gas über das Erdgasnetz und auf
Fernwärme galten vom 01.10.2022 bis 31.03.2024 7 % (§ 28 Abs. 5 und 6 UStG);
Heizöl blieb bei 19 %. Die App setzt den Satz je Monat an und gewichtet ihn für
das Jahr nach dem Verbrauch: Gas 2023 rechnet sie ganz mit 7 %, Gas 2024 nur
für Januar bis März. Ohne Verbrauch im Jahr nimmt sie das Mittel der zwölf
Monate. Den angewandten Satz nennt die API je Zeile im Feld `vat`.

Die Zahl hilft beim Einordnen: Welcher Anteil am Preis ist politisch gesetzt,
und was ändert sich, wenn der CO₂-Preis steigt?

## 3. Emissionen: die Standardfaktoren des BEHG

Gerechnet wird mit den **Standardemissionsfaktoren des BEHG**, nicht mit den
BAFA-Faktoren der CO₂-Bilanz. Die BAFA-Faktoren enthalten die Vorkette
(Förderung, Transport), der CO₂-Preis wird nur auf das Verbrennen erhoben.
Deshalb stehen in der App zwei leicht verschiedene CO₂-Zahlen: die CO₂-Bilanz
in der Monatstabelle und die Emissionen auf der Karte „CO₂-Preis“.

| Verbrauchsart | Faktor | Bezug |
|---|---|---|
| Gas | 0,18139 kg CO₂ je kWh | je kWh **Brennwert**, wie die Gasrechnung zählt (Zustandszahl × Brennwert) |
| Heizöl | 0,2664 kg CO₂ je kWh | je kWh **Heizwert**, wie die App Heizöl rechnet (Liter × kWh je Liter) |
| Fernwärme | Emissionsfaktor des Wärmenetzes | nur, wenn er am Vertrag steht (Feld „CO₂-Faktor des Netzes (g/kWh)“, [Fernwärme](04-fernwaerme.md)); sonst keine Zeile. Wärme aus Anlagen im EU-ETS 1 hat einen eigenen Preis ([§ 4](#4-preis-je-jahr)) |
| Heizwärme | Faktor des Energieträgers | nur, wenn „Heizwärme kommt aus“ auf Gas oder Heizöl steht — eine **Näherung** ([§ 7](#7-grenzen)) |
| Pellets, Holz, Strom | — | nicht im BEHG, nie eine Zeile |

**Woher die Emissionen einer Zeile kommen,** in dieser Reihenfolge:

1. **Versorgerrechnung** (`bill`) — eine erfasste Rechnung, deren Zeitraum in
   diesem Jahr endet und die CO₂-Angaben trägt
   ([Jahresabrechnung](../anleitungen/jahresabrechnung.md#7-laut-rechnung-erfassen-vergleichen-buchen)).
   Steht dort auch der CO₂-Betrag, nimmt die App ihn als Betrag **mit
   Umsatzsteuer**, so wie er auf der Rechnung steht, und rechnet den
   Nettobetrag heraus (Betrag ÷ (1 + Umsatzsteuer)). Bis v3.1 las sie ihn als
   netto und schlug die Steuer ein zweites Mal auf. **Seit v3.15** zählt jede
   Rechnung mit Betrag mit ihrem Betrag, auch wenn eine andere Rechnung des
   Jahres keinen nennt; nur für die Rechnungen ohne Betrag rechnet die App
   Emissionen × Preis, und die Karte sagt, für wie viele kg. Bis v3.14 fiel dann
   der Betrag aller Rechnungen des Jahres weg. **Seit v3.15.1** kommen Tage des
   Jahres, die keine Rechnung mit CO₂-Angaben abdeckt, aus dem Verbrauch (wie 2 und
   3), je Zähler und nur, wo es eindeutig ist ([§ 7](#7-grenzen)). Bis v3.15.0
   zählten sie gar nicht, sobald es eine solche Rechnung gab.
2. **Vertrag** (`contract`) — bei Fernwärme der Emissionsfaktor des Netzes.
3. **Gerechnet** (`computed`) — Verbrauch des Jahres × Standardfaktor.

Gezählt werden die Zähler, die auch in die Summen der Art eingehen: keine
Subzähler, bei Heizwärme nur Zähler mit der Rolle „Verbrauch der Wohnung“.

## 4. Preis je Jahr

Die Werte des deutschen Länderprofils in € je Tonne:

| Jahr | 2021 | 2022 | 2023 | 2024 | 2025 | 2026 | 2027 |
|---|---|---|---|---|---|---|---|
| Preis | 25 | 30 | 30 | 45 | 55 | 60 | 65 |

2021 bis 2025 sind die Festpreise, 2026 der Mittelwert des Korridors von 55 bis
65 € (§ 4 Abs. 1 Nr. 2 CO2KostAufG). Ab **2027** gilt der Durchschnitt der
Versteigerungen nach § 10 Abs. 1 BEHG vom 1. Juli bis 30. November des
Vorjahres (§ 4 Abs. 1 Nr. 3); das Umweltbundesamt veröffentlicht ihn
spätestens zehn Werktage vor Jahresbeginn (§ 4 Abs. 2). **Für 2027 sind es
65,00 €** (Meldung der DEHSt im Umweltbundesamt vom 11.12.2026). Das ⓘ am
CO₂-Preis nennt Gesetz und Meldung.

**Jahre ohne veröffentlichten Preis** (heute ab 2028): Die App setzt den
**letzten bekannten Wert als Annahme** an — also 65 € — und schreibt darunter:
„Der Preis dieses Jahres steht noch nicht fest; angesetzt ist der zuletzt
bekannte.“ Die API meldet `price.assumed: true`. Dieselbe Annahme gilt in der
**CO₂-Kostenaufteilung** bei einer Etagenheizung
([Anleitung](../anleitungen/co2-aufteilung.md)) und im **Szenario** der
Prognose ([§ 6](#6-wo-du-ihn-siehst)). Ist die Rechnung des Lieferanten mit
ihrem CO₂-Betrag erfasst, gilt dieser Betrag
([§ 3](#3-emissionen-die-standardfaktoren-des-behg)).

Der Preis, den dein Lieferant im Arbeitspreis ansetzt, folgt dem BEHG und
kann vom Wert nach CO2KostAufG abweichen. Die App führt einen Wert je Jahr für
beides; steht auf deiner Rechnung ein anderer CO₂-Betrag, trag die Rechnung
ein (sie geht vor) oder den Preis unter „CO₂-Preis je Jahr“.

**Fernwärme aus Anlagen im EU-Emissionshandel (seit v3.15).** Viele
Wärmenetze werden ganz oder zum Teil aus großen Anlagen gespeist, die im
europäischen Emissionshandel für Industrie und Energie (EU-ETS 1) sind. Für
den Anteil der Wärme aus solchen Anlagen gilt nicht der BEHG-Preis, sondern
„der Durchschnittspreis der Versteigerungen nach § 8 Absatz 1 des
Treibhausgas-Emissionshandelsgesetzes in dem der Rechnungsstellung
vorangegangenen Kalenderjahr“ (§ 3 Abs. 4 Nr. 4 b CO2KostAufG). Die DEHSt
veröffentlicht ihn je Jahr der Rechnung:

| Rechnung im Jahr | 2023 | 2024 | 2025 | 2026 | 2027 |
|---|---|---|---|---|---|
| Preis (€/t) | 80,40 | 83,68 | 65,01 | 73,86 | 80,63 |

Am **Fernwärmevertrag** steht dazu die Frage „Wärme aus einer Anlage im
EU-Emissionshandel (EU-ETS 1)“ mit **Ja**, **Nein** oder **Weiß nicht**:

- **Ja:** Die Karte rechnet mit dem Preis für Rechnungen aus dem Jahr nach dem
  Verbrauch (Fernwärme 2026 → Rechnung 2027 → 80,63 €). Ist eine Rechnung mit
  Rechnungsdatum erfasst, gilt deren Jahr; ohne Datum der Tag nach dem
  Abrechnungszeitraum. Ist der Preis für dieses Jahr noch nicht veröffentlicht,
  gilt der letzte als Annahme, und die Karte sagt das.
- **Nein:** wie bisher mit dem BEHG-Preis des Verbrauchsjahres.
- **Weiß nicht** (auch, wenn nichts eingetragen ist): Die Karte rechnet wie
  bisher mit dem BEHG-Preis und nennt darunter die **Spanne** bis zum Preis für
  EU-ETS-1-Wärme, mit der Bitte, es nachzusehen. Ein Netz, das nur zum Teil aus
  solchen Anlagen kommt, gehört hierher: Den genauen Betrag nennt die Rechnung.

Steht der CO₂-Betrag auf der Rechnung des Versorgers (§ 3 Abs. 3
CO2KostAufG), gilt immer er.

Eigene Werte trägst du unter **Einstellungen → Rechnen →
„CO₂-Preis“ → „CO₂-Preis je Jahr“** ein (Jahr und € je Tonne). Sie gehen dem
Länderprofil vor und ersetzen die Annahme — etwa für ein Jahr, dessen Preis
noch nicht im Länderprofil steht, oder wenn dein Lieferant einen anderen Wert
ausweist ([Einstellungen](../referenz/einstellungen.md#co₂-preis-v310)).

## 5. So wird gerechnet

```text
Emissionen [kg]    = Verbrauch [kWh] × Faktor [kg/kWh]
Betrag netto [€]   = Emissionen [kg] / 1000 × Preis [€/t]
Betrag brutto [€]  = Betrag netto × (1 + USt)      USt 19 %, Gas und Fernwärme 10/2022–3/2024 7 %
je kWh [ct]        = Betrag brutto / Verbrauch [kWh] × 100

mit CO₂-Betrag laut Rechnung:
Betrag brutto [€]  = CO₂-Betrag laut Rechnung
Betrag netto [€]   = Betrag brutto / (1 + USt)

Rechnungen mit und ohne Betrag im selben Jahr (seit v3.15):
Betrag brutto [€]  = Beträge laut Rechnung + Emissionen ohne Betrag / 1000 × Preis × (1 + USt)
Betrag netto [€]   = Beträge laut Rechnung / (1 + USt) + Emissionen ohne Betrag / 1000 × Preis
```

**Beispiel gemischt** (erfundene Zahlen): Gas 2025, erste Rechnung 900 kg mit
59,00 € CO₂-Betrag, zweite Rechnung 1.000 kg ohne Betrag. Brutto 59,00 € +
1.000 kg / 1000 × 55 €/t × 1,19 = 59,00 € + 65,45 € = **124,45 €**. Bis v3.14
rechnete die App das ganze Jahr: 1.900 kg / 1000 × 55 €/t × 1,19 = 124,35 €.

**Beispiel** (erfundene Zahlen): 10.000 kWh Gas im Jahr 2025.

```text
Emissionen    10.000 kWh × 0,18139 kg/kWh  = 1.813,9 kg
netto         1.813,9 kg / 1000 × 55 €/t   =    99,76 €
brutto        99,76 € × 1,19               =   118,72 €
je kWh        118,72 € / 10.000 kWh        =     1,19 ct
```

Rund 1,2 ct jeder Kilowattstunde Gas waren 2025 also CO₂-Preis. Dieselbe Menge
im Jahr 2023 (30 €/t, Umsatzsteuer 7 %): 54,42 € netto × 1,07 = 58,23 €.

**Je m² Wohnfläche.** Die API rechnet zusätzlich die Emissionen aller Zeilen
je m² Wohnfläche und die **Stufe nach dem CO2KostAufG** aus (zehn Stufen, auf
eine Nachkommastelle gerundet). Die Fläche kommt bei „zur Miete“ aus dem
Mietverhältnis, sonst aus Haushalt → Gebäude. Wofür die Stufe
gebraucht wird: [CO₂-Kosten mit dem Vermieter teilen](../anleitungen/co2-aufteilung.md).

## 6. Wo du ihn siehst

**Karte „CO₂-Preis im Brennstoff {Jahr}“** in der Verbrauchsansicht von Gas,
Heizöl, Fernwärme und Heizwärme, für das dort gewählte Jahr:

- **Darin enthalten** — der Betrag mit Umsatzsteuer,
- **Je kWh** — derselbe Betrag je kWh,
- **Emissionen (BEHG)** in kg,
- **CO₂-Preis** in € je Tonne.

Darunter eine Zeile: „Steckt schon im Arbeitspreis, ist also kein Aufschlag. Netto …,
oben mit Umsatzsteuer.“, dazu die Quelle (Standardfaktor, Versorgerrechnung
oder Emissionsfaktor des Wärmenetzes), bei Heizwärme der Hinweis auf die
Näherung und bei einem angenommenen Preis der Hinweis darauf. Seit v3.15
außerdem: bei Rechnungen ohne CO₂-Betrag, für wie viele kg der Betrag gerechnet
ist; bei Fernwärme mit „Ja“ der Preis für EU-ETS-1-Wärme mit dem Jahr der
Rechnung (das ⓘ am CO₂-Preis nennt dann diese Quelle); bei „Weiß nicht“ die
Spanne bis zu diesem Preis. Ohne Verbrauch im Jahr oder ohne Faktor erscheint
die Karte nicht. Das ⓘ erklärt den Begriff.

**Prognose — CO₂-Preis-Szenario.** Was ein höherer Preis kosten würde: Auf der
Prognose-Seite steht das Feld **„CO₂-Preis ab 2028 (€/t)“** — leer = aus. Mit
einem Wert, etwa 150, schreibt die Seite unter die Prognose:

> „Mit 150 €/t CO₂ ab 2028: +1,83 ct/kWh, in den nächsten 12 Monaten … mehr
> (mit Umsatzsteuer).“

```text
Mehrkosten je kWh [ct] = (Szenario − Preis des Jahres) × Faktor / 10 × 1,19
Beispiel Gas:           (150 − 65) × 0,18139 / 10 × 1,19 = 1,83 ct/kWh
                        bei 12.000 kWh im Jahr rund 220 €
                        (Preis 2028 noch offen: angenommen 65 € wie 2027)
```

- Das Szenario ist **in der Prognose nur ein Ausweis**; deren Kosten ändert
  es nicht. **In der Werkstatt** („Was können wir sparen?“, seit v3.15.0) zählt
  derselbe Aufschlag mit: in jedem Jahr des Verlaufs ab dem Szenariojahr, für
  Gas und Heizöl, ohne und mit der Investition, also in „bezahlt nach“, im Plus
  und in den Vorschlägen. Die Beträge im Monat bleiben dort bei den Preisen von
  heute ([Was wäre wenn?](../anleitungen/was-waere-wenn.md)).
- Es gilt ab dem Jahr unter **Einstellungen → Rechnen →
  „CO₂-Preis“ → „Szenario ab Jahr“** (Standard 2028), für jeden Prognosemonat
  ab diesem Jahr. Den Betrag „in den nächsten 12 Monaten“ zählt die App nur
  über die Monate ab diesem Jahr: Reicht die Prognose nicht bis dorthin,
  erscheint keine Zeile, und liegen die nächsten zwölf Monate davor, steht dort
  0 €. Wer die Wirkung aufs kommende Jahr sehen will, stellt „Szenario ab Jahr“
  auf das laufende Jahr.
- Vorbelegt ist das Feld mit „Szenario: CO₂-Preis“ aus denselben
  Einstellungen.
- Ein Szenario gibt es für Gas, Heizöl und — als Näherung — Heizwärme mit Gas
  oder Heizöl als Energieträger, nicht für Fernwärme.

## 7. Grenzen

- **Standardfaktoren.** Die App rechnet mit den Faktoren des BEHG, nicht mit
  denen deines Lieferanten. Ein Tarif mit Biogasanteil trägt weniger
  CO₂-Preis; den Anteil kennt die App nicht. Trag dann die Angaben deiner
  Rechnung ein — sie gehen vor.
- **Rechnungsjahr ist nicht Kalenderjahr.** Eine Versorgerrechnung zählt mit
  ihrem ganzen Zeitraum zu dem Jahr, in dem dieser endet. Ohne Rechnung rechnet
  die App das Kalenderjahr. *(v3.15.1)* Tage ohne Rechnung füllt sie deshalb nur
  auf, wenn keine Rechnung des Zählers vor dem Jahr beginnt und keine mit
  CO₂-Angaben, die später endet, diese Tage trägt.
- **Heizwärme ist eine Näherung.** Gezählt wird die Wärme, die in der Wohnung
  ankommt, nicht der Brennstoff dafür. Die Verluste der Heizung fehlen, die
  Zahl ist eher zu niedrig. Die Umsatzsteuer folgt dem Energieträger, der unter
  „Heizwärme kommt aus“ eingestellt ist — bei Gas und Fernwärme also auch die
  7 % von 10/2022 bis 3/2024.
- **Fernwärme** nur mit dem Faktor deines Wärmenetzes. Er steht beim Versorger,
  oft im Preisblatt oder auf der Rechnung. Ob die Wärme aus Anlagen im EU-ETS 1
  kommt und zu welchem Anteil, weiß die App nur aus deiner Angabe am Vertrag;
  einen Mischpreis für ein Netz mit beiden Arten von Anlagen rechnet sie nicht
  ([§ 4](#4-preis-je-jahr)).
- **Künftige Preise** sind Annahmen, bis sie feststehen.
- **Nur Deutschland.** Andere Länder haben eigene Regeln, die die App nicht
  abbildet.

Technische Einzelheiten:
[API-Referenz](../referenz/api.md#co₂-preis-und-aufteilung-v310) ·
[Einstellungen](../referenz/einstellungen.md#co₂-preis-v310) ·
[Glossar](09-glossar.md).

---

[← Heizwärme](15-waerme.md) · [Kompendium-Index](../README.md)
