# Credits & third-party notices · Danksagungen und Hinweise zu Drittanbietern

**English** · [Deutsch](#deutsch)

The Energietracker itself — PHP, JavaScript, CSS and documentation — is
written for this project and licensed under the
[GNU AGPL v3.0 or later](LICENSE). Versions up to 2.16.0 were published under
the MIT licence and remain available under it.

## Shipped with the application

| Component | Licence | Where |
|---|---|---|
| [Chart.js](https://www.chartjs.org/) 4.5.1 | MIT | `public/vendor/chart.umd.min.js`, licence in [`public/vendor/chart.js-LICENSE.md`](public/vendor/chart.js-LICENSE.md) |
| DM Sans and DM Mono (Colophon Foundry) | SIL Open Font License 1.1 | `public/vendor/fonts/`, licence in [`public/vendor/fonts/OFL.txt`](public/vendor/fonts/OFL.txt). `dm-sans-ziffern.woff2` is derived from DM Sans: the digits 0 to 9 on one advance width, because DM Sans has no tabular figures |
| [PDF.js](https://mozilla.github.io/pdf.js/) 6.4.299 (Mozilla, legacy build) | Apache-2.0 | `public/vendor/pdfjs/pdf.min.js` and `pdf.worker.min.js`, licence in [`public/vendor/pdfjs/LICENSE`](public/vendor/pdfjs/LICENSE) — loaded only on the Inbox page (since v3.7.0) |

All of them are vendored so that the app works without internet access;
nothing is loaded from a CDN at runtime.

Since v3.4.0 the PDF reports measure text with the character widths of the
standard PDF fonts Helvetica, Helvetica-Bold and ZapfDingbats, taken from
Adobe's Core 14 AFM font metrics (`src/Services/Pdf/Metrics.php`). Only the
numbers are included, no AFM files and no fonts — the PDF viewer supplies the
fonts.

## Services used at runtime

### Open-Meteo

Daily temperatures, the climate normal and the place search come from
**[Open-Meteo](https://open-meteo.com/)**. The data is licensed under
[Creative Commons Attribution 4.0 (CC BY 4.0)](https://creativecommons.org/licenses/by/4.0/);
the app names the source below the temperature chart and in the annual report.
The place search draws on [GeoNames](https://www.geonames.org/) (CC BY 4.0).
Open-Meteo is contacted only by the server, for the weather sync (which can be
switched off) and when you search for a place. Since v3.14.0 the environment
variable `ET_WEATHER=off` locks every request to Open-Meteo.

Since v3.14.0 the sample data ship the climate normal for Leipzig
(`demo-data/climate_normal.json`): 30 years of daily means and solar radiation
from the Open-Meteo archive, 1996 to 2025, fetched once and computed with the
app’s own code (CC BY 4.0, source as above). It is renewed every year.

### SMARD (Federal Network Agency)

Since v3.1.0 the dynamic tariff check uses monthly day-ahead wholesale prices
for Germany/Luxembourg: source **Bundesnetzagentur | SMARD.de**, licensed under
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). The app names the
source next to the prices. SMARD is contacted only when you tap “Load from
SMARD”; you can import a SMARD download file instead. Since v3.2.0 the example
household “House with heat pump and PV” (`demo-data/personas/`) ships
these monthly averages for 2023 to 2026, from the same source. Since v3.3.0 the
page “Flexibility” loads day-ahead prices per quarter hour of a year from SMARD
(only on tap), and the same example household ships the quarter-hour prices of
2025; the source file is `demo-data/sources/smard-day-ahead-de-lu-2025-qh.json`.

## Development only — not shipped

| Tool | Licence | Purpose |
|---|---|---|
| [PHPUnit](https://phpunit.de/) | BSD-3-Clause | backend tests (`composer install` in development and CI) |
| [jsdom](https://github.com/jsdom/jsdom) | MIT | browser render tests in CI |

## Defaults and reference values

The default CO₂ factors follow the published emission factors of the German
Federal Office for Economic Affairs and Export Control (BAFA) and the German
Environment Agency (UBA); efficiency classes follow the German Building
Modernisation Act (GModG, called GEG until July 2026). Sources and years are listed in section 8 (CO₂) of the
[calculation overview](docs/en/verstehen/00-overview.md) and in the
[country profiles](docs/en/verstehen/14-laenderprofile.md).

## Supporters

Thanks to everyone who supports Energietracker voluntarily, for example via
[Buy Me a Coffee](https://buymeacoffee.com/bingerminger). Names appear here
only if someone explicitly asks for it. If you would like to be named, say so
with the name you want in the message that comes with your support or in an
[issue](https://github.com/Bingerminger/energietracker/issues). Nobody is
listed yet.

---

<a id="deutsch"></a>

## Deutsch

Der Energietracker selbst — PHP, JavaScript, CSS und Dokumentation — ist für
dieses Projekt geschrieben und steht unter der
[GNU AGPL v3.0 oder neuer](LICENSE). Versionen bis 2.16.0 sind unter der
MIT-Lizenz erschienen und bleiben unter ihr verfügbar.

### Mitgeliefert

| Bestandteil | Lizenz | Ort |
|---|---|---|
| [Chart.js](https://www.chartjs.org/) 4.5.1 | MIT | `public/vendor/chart.umd.min.js`, Lizenz in [`public/vendor/chart.js-LICENSE.md`](public/vendor/chart.js-LICENSE.md) |
| DM Sans und DM Mono (Colophon Foundry) | SIL Open Font License 1.1 | `public/vendor/fonts/`, Lizenz in [`public/vendor/fonts/OFL.txt`](public/vendor/fonts/OFL.txt). `dm-sans-ziffern.woff2` ist aus DM Sans abgeleitet: die Ziffern 0 bis 9 auf einer Vorschubbreite, weil DM Sans keine gleich breiten Ziffern hat |
| [PDF.js](https://mozilla.github.io/pdf.js/) 6.4.299 (Mozilla, Legacy-Build) | Apache-2.0 | `public/vendor/pdfjs/pdf.min.js` und `pdf.worker.min.js`, Lizenz in [`public/vendor/pdfjs/LICENSE`](public/vendor/pdfjs/LICENSE) — nur auf der Seite Posteingang geladen (seit v3.7.0) |

Alles liegt im Repository, damit die App ohne Internetzugang funktioniert;
zur Laufzeit wird nichts von einem CDN geladen.

Seit v3.4.0 misst der PDF-Bericht Text mit den Zeichenbreiten der
PDF-Standardschriften Helvetica, Helvetica-Bold und ZapfDingbats aus Adobes
Core-14-AFM-Schriftmetriken (`src/Services/Pdf/Metrics.php`). Enthalten sind
nur die Zahlenwerte, keine AFM-Dateien und keine Schriften — die Schriften
liefert der PDF-Betrachter.

### Dienste zur Laufzeit

Tagestemperaturen, Klimanormal und Ortssuche stammen von
**[Open-Meteo](https://open-meteo.com/)** unter
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/); die App nennt die
Quelle unter dem Temperaturdiagramm und im Jahresbericht. Die Ortssuche greift
auf [GeoNames](https://www.geonames.org/) (CC BY 4.0) zurück. Open-Meteo wird
nur vom Server angesprochen: beim abschaltbaren Wetterabgleich und bei der
Ortssuche. Seit v3.14.0 sperrt die Umgebungsvariable `ET_WEATHER=off` jeden
Abruf bei Open-Meteo.

Seit v3.14.0 bringen die Beispieldaten das Klimanormal für Leipzig mit
(`demo-data/climate_normal.json`): dreißig Jahre Tagesmittel und Einstrahlung
aus dem Archiv von Open-Meteo, 1996 bis 2025, einmal abgerufen und mit dem Code
der App gerechnet (CC BY 4.0, Quelle wie oben). Es wird jährlich erneuert.

Seit v3.1.0 nutzt der Dynamik-Check die Day-Ahead-Großhandelspreise für
Deutschland/Luxemburg als Monatsmittel: Quelle **Bundesnetzagentur |
SMARD.de**, unter [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Die
App nennt die Quelle neben den Preisen. SMARD wird nur angesprochen, wenn du auf
„Von SMARD laden“ tippst; stattdessen kannst du eine SMARD-Downloaddatei
importieren. Seit v3.2.0 bringt der Beispielhaushalt „Eigenheim mit Wärmepumpe
und PV“ (`demo-data/personas/`) diese Monatsmittel für 2023 bis 2026 mit, aus
derselben Quelle. Seit v3.3.0 lädt die Seite „Flexibilität“ die Day-Ahead-Preise
je Viertelstunde eines Jahres von SMARD (nur auf Knopfdruck), und derselbe
Beispielhaushalt bringt die Viertelstundenpreise 2025 mit; die Quelldatei ist
`demo-data/sources/smard-day-ahead-de-lu-2025-qh.json`.

### Nur in der Entwicklung — nicht ausgeliefert

[PHPUnit](https://phpunit.de/) (BSD-3-Clause) für die Backend-Tests und
[jsdom](https://github.com/jsdom/jsdom) (MIT) für die Browser-Tests in der CI.

### Vorgaben und Vergleichswerte

Die voreingestellten CO₂-Faktoren folgen den veröffentlichten
Emissionsfaktoren von BAFA und Umweltbundesamt, die Effizienzklassen dem
Gebäudemodernisierungsgesetz (GModG, bis Juli 2026 GEG). Quellen und Jahre stehen in Abschnitt 8 (CO₂) der
[Rechenübersicht](docs/verstehen/00-overview.md) und bei den
[Länderprofilen](docs/verstehen/14-laenderprofile.md).

### Unterstützer

Danke an alle, die den Energietracker freiwillig unterstützen, etwa über
[Buy Me a Coffee](https://buymeacoffee.com/bingerminger). Namen stehen hier
nur, wenn jemand es ausdrücklich möchte. Wer genannt werden will, schreibt den
Wunsch mit dem gewünschten Namen in die Nachricht zur Unterstützung oder in ein
[Issue](https://github.com/Bingerminger/energietracker/issues). Bisher steht
hier noch niemand.
