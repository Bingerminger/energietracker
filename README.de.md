<p align="center"><img src="docs/assets/promo/logo.svg" alt="Energietracker" width="88"></p>
<h1 align="center">Energietracker</h1>
<p align="center"><a href="README.md">English</a> · <b>Deutsch</b></p>

<p align="center"><b>Home Assistant misst, der Energietracker rechnet ab.</b><br>
Zählerstände rein, Antworten raus: Bekomme ich Geld zurück? Stimmt die Rechnung? Lohnt der Wechsel?<br>
Selbst gehostet, ohne Konto und ohne Datenbank. Und auf Wunsch mit deiner KI im Heimnetz.</p>

<p align="center">
  <a href="https://bingerminger.github.io/energietracker/demo/"><b>Demo</b></a> ·
  <a href="docs/README.md"><b>Hilfe</b></a> ·
  <a href="roadmap.md"><b>Roadmap</b></a> ·
  <a href="https://github.com/Bingerminger/energietracker/discussions"><b>Discussions</b></a>
</p>

<p align="center">
  <a href="CHANGELOG.md"><img src="https://img.shields.io/badge/version-3.15.0-blue.svg" alt="Version 3.15.0"></a>
  <a href="https://github.com/Bingerminger/energietracker/actions/workflows/ci.yml"><img src="https://github.com/Bingerminger/energietracker/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/Lizenz-AGPL--3.0--or--later-success.svg" alt="Lizenz: AGPL-3.0-or-later"></a>
  <a href="docs/betrieb/docker.md"><img src="https://img.shields.io/badge/Docker-amd64%20%7C%20arm64-2496ed.svg" alt="Docker: amd64 und arm64"></a>
  <a href="https://bingerminger.github.io/energietracker/demo/"><img src="https://img.shields.io/badge/Demo-ausprobieren-7c5cff.svg" alt="Demo ausprobieren"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/assets/promo/screens/uebersicht-dunkel.de.png"><img src="docs/assets/promo/screens/uebersicht.de.png" alt="Übersicht des Beispielhaushalts: Was ist zu tun? Bekomme ich Geld zurück? Mehr oder weniger als im Vorjahr? Darunter eine Kachel je Verbrauchsart mit Trend" width="860"></picture></p>

## Auf einen Blick

<!-- doc-claim: readme-auf-einen-blick (ReadmeClaimsTest) -->
| | Was du bekommst |
|:---:|---|
| <img src="docs/assets/promo/icons/kolben.svg" width="32" alt=""> | **Was können wir sparen?** Die Prognose-Werkstatt rechnet in drei Stufen mit deinen Daten: was du heute zahlst, was du ohne Geld sparen kannst und was eine Investition in PV, Speicher, Wärmepumpe oder Dämmung bringt, und nach wie vielen Jahren sie bezahlt ist. Das Ergebnis gibt es als Bericht im PDF. [Was wäre wenn](docs/anleitungen/was-waere-wenn.md) |
| <img src="docs/assets/promo/icons/dokumente.svg" width="32" alt=""> | **Wo finde ich das Schreiben wieder?** Alle Dokumente liegen an einer Stelle, mit Suche, Filtern und lesbaren Namen: unter „Dokumente“, auch abgelegte und PDFs an Rechnungen. Der Posteingang zeigt die offenen, und von selbst verschwindet nichts. [Dokumente](docs/anleitungen/posteingang.md#alle-dokumente-v3150) |
| <img src="docs/assets/promo/icons/verlaufskurve.svg" width="32" alt=""> | **Lohnt sich ein dynamischer Tarif?** Die App prüft es an deinen letzten zwölf vollen Monaten: jedes dynamische Angebot gegen deine Rechnung, mit deinen Viertelstunden, wo es sie gibt, als Spanne mit den Annahmen dahinter. Börsenpreise holt sie nur auf Knopfdruck. [Dynamische Tarife](docs/verstehen/02-strom.md#dynamische-tarife-v310) |
| <img src="docs/assets/promo/icons/geld.svg" width="32" alt=""> | **Bekomme ich Geld zurück?** Saldo je Vertrag: gemessen bis zur letzten Ablesung, geschätzt bis heute, erwartet bei der Abrechnung, mit ehrlicher Spanne. „Guthaben“ oder „Nachzahlung“ steht wie auf der Rechnung am Ergebnis; solange der Zeitraum läuft, sagt die App, ob dein Abschlag reicht. [Saldo](docs/verstehen/00-overview.md#saldo-aus-einem-guss-seit-v3100) |
| <img src="docs/assets/promo/icons/beleg.svg" width="32" alt=""> | **Sparen, wo es belegbar ist.** Abschlag passend einstellen, Wechsel mit Kündigungsfrist und Gewinnschwelle prüfen, die Jahresrechnung je Abschnitt nachrechnen. Keine erfundenen Sparbeträge: Du siehst deine eigenen Zahlen. [Jahresabrechnung](docs/anleitungen/jahresabrechnung.md) |
| <img src="docs/assets/promo/icons/eingang.svg" width="32" alt=""> | **Post vom Versorger ablegen statt abtippen.** PDF in den Posteingang, eine KI im Heimnetz liest es aus, jede Zahl steht mit ihrer Stelle im Dokument da. Ein Klick übernimmt sie, auch einen ganzen Haushalt aus einem Stapel Briefe. [Posteingang](docs/anleitungen/posteingang.md) |
| <img src="docs/assets/promo/icons/waage.svg" width="32" alt=""> | **Deine Rechte als Kunde, mit Quelle.** Sieben Prüfungen nach deutschem Recht: Rechnung zu spät, Abschlag zu hoch, Sonderkündigung nach einer Preiserhöhung, fehlender Bonus und mehr. Den passenden Brief gibt es als Text und PDF, auf Deutsch. Ein Hinweis, keine Rechtsberatung. [Rechte](docs/verstehen/17-rechte.md) |
| <img src="docs/assets/promo/icons/stecker.svg" width="32" alt=""> | **Home Assistant misst, der Energietracker rechnet ab.** Zählerstände kommen aus Home Assistant, beim Umzug aus einer anderen App auch der ganze Verlauf ([Umzug](docs/anleitungen/umzug.md)), Fristen und neue Post gehen als Benachrichtigung zurück. Als App für Home Assistant OS, Sensoren ohne YAML über die Integration aus dem Marketplace (ehemals HACS). [Home Assistant](docs/anleitungen/home-assistant.md) |
| <img src="docs/assets/promo/icons/ki.svg" width="32" alt=""> | **Frag deine KI, wie es um Strom und Gas steht.** Über MCP liest sie mit 24 Werkzeugen Saldo, Verbrauch, Verträge und Fristen nach und nennt zu jeder Zahl, woher sie kommt. Sie ändert nichts ohne dich: Ab Werk bestätigst du jeden Vorschlag in der App. Ab Werk aus, geprüft mit Open WebUI und einem lokalen Modell über Ollama, andere Programme und Cloud-KI experimentell. [Anleitung](docs/anleitungen/ki-assistent.md) |
| <img src="docs/assets/promo/icons/schloss.svg" width="32" alt=""> | **Deine Daten bleiben bei dir.** Keine Konten, keine Werbung, keine Telemetrie, keine Datenbank, nur Dateien auf deinem Server. Hinaus geht ab Werk nur der Wetterabgleich, abschaltbar; alles andere schaltest du selbst ein. [Deine Daten](#deine-daten) |

**Neun Verbrauchsarten:** Gas, Strom, Wasser, Fernwärme, Heizöl, Pellets, PV-Einspeisung, PV-Erzeugung und
Heizwärme. **In sieben Sprachen:** Deutsch, Englisch, Französisch, Italienisch, Spanisch, Portugiesisch und
Niederländisch. Dazu Zählertausch, Subzähler, Messkonzepte mit Wärmepumpe und HT/NT, Wetterbereinigung mit
Heizgradtagen, Mietverhältnis und eine Hilfe in der App mit Glossar und ⓘ neben Fachbegriffen.
→ [Alle Funktionen](docs/einstieg/funktionen.md) · [Alle Ansichten mit Bildern](docs/referenz/ansichten.md)

<p align="center"><img src="docs/ui/screenshots/prognose.png" alt="Werkstatt „Was können wir sparen?“ im Beispielhaushalt: heute, sofort sparen und investieren als Treppe, darunter der Rahmen und die Vorschläge im Budget" width="560"> <picture><source media="(prefers-color-scheme: dark)" srcset="docs/assets/promo/screens/iphone-dunkel.de.png"><img src="docs/assets/promo/screens/iphone.de.png" alt="Übersicht am iPhone" width="200"></picture></p>

## Schnellstart

```bash
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v energietracker-data:/data \
  ghcr.io/bingerminger/energietracker:3
```

Dann <http://localhost:8080> öffnen. Der Assistent beginnt von selbst: **Sprache → Mein Zuhause → Ansehen oder
einrichten → Daten → Stufe → Fertig**, je Station eine Frage. An der dritten fragt er, wie du anfangen möchtest:

1. **„Mein Haus einrichten“:** weiter mit Daten und Stufe, danach legt die App genau die Zähler an, die dein Haus braucht.
2. **„Beispielhaushalt ansehen“:** der Beispielhaushalt, der zu deinen Antworten passt. **Deine Daten bleiben
   unberührt,** und „Verlassen“ führt zurück.
3. **„Leer anfangen“** (klein darunter): ohne weitere Fragen und ohne Zähler.

Danach führt dich die Liste **„Erste Schritte“** auf der Übersicht, je Fall gibt es eine Anleitung
[Schritt für Schritt](docs/einstieg/erste-schritte.md).

### Einstieg

<p align="center"><img src="docs/ui/einstieg/main.de.svg" alt="Karte: Der Weg in sechs Stationen" width="760"></p>

**„So richtest du ein“** zeigt den Weg als Karte: in der App unter Hilfe mit **„Du bist hier“**, im Handbuch mit jeder
Frage und ihrer Auswirkung ([So richtest du ein](docs/einstieg/so-richtest-du-ein.md)). Drei Stufen führen zum eigenen
Haus:

1. **„Beispielhaushalt wählen“:** fünf erfundene Haushalte, auch in der [Demo](https://bingerminger.github.io/energietracker/demo/)
   ohne Installation.
2. **„Passend zu meinem Zuhause“:** zwei kurze Fragen, dann der Beispielhaushalt, der dazu passt (Demo und App).
3. **„Mein Haus einrichten“:** dein eigenes Haus, in der App.

- **Home Assistant OS:** als App installieren, mit Eintrag in der Seitenleiste und Anmeldung über Home
  Assistant ([Schritt für Schritt](docs/anleitungen/home-assistant.md#als-app-in-home-assistant-os)).

  [![Repository der Energietracker-App zu Home Assistant hinzufügen](https://my.home-assistant.io/badges/supervisor_add_addon_repository.svg)](https://my.home-assistant.io/redirect/supervisor_add_addon_repository/?repository_url=https%3A%2F%2Fgithub.com%2FBingerminger%2Fenergietracker-ha)
- **Sensoren in Home Assistant ohne YAML:** im Marketplace nach „Energietracker“ suchen
  ([energietracker-integration](https://github.com/Bingerminger/energietracker-integration)). Mit Home Assistant
  2026.3 bis 2026.10 heißt der Weg noch HACS, ebenfalls über die Suche.
- **Ohne Docker** genügt PHP ab 8.4 (geprüft mit 8.4 bis 8.6): `git clone`, dann
  `php -S 127.0.0.1:8080 router.php`.
- **Für den Dauerbetrieb:** [Installation](docs/betrieb/installation.md) ·
  [Docker, auch auf der Synology](docs/betrieb/docker.md) · [Apache und nginx](docs/betrieb/webserver.md) ·
  [Auf dem Handy nutzen](docs/einstieg/handy.md).

> [!WARNING]
> **Ohne Anmeldung kann jeder, der die App erreicht, alles lesen und ändern.** Im eigenen Heimnetz ist das in
> Ordnung. Vor dem Zugriff von außen die Anmeldung einschalten: [Sicherheit & Netzbetrieb](docs/betrieb/sicherheit.md).

## Für wen

| | Home Assistant (Energie) | Energietracker |
|---|---|---|
| Zählerstände | automatisch, in Echtzeit | von Hand, per CSV, aus der Versorgerpost oder von Home Assistant |
| Kosten | ein Preis je Einheit | Vertrag mit Arbeits- und Grundpreis, Boni, Abschlägen, tagesgenauen Preiswechseln |
| Abrechnung | — | Saldo, erwartete Abrechnung, Rechnungsprüfung, Kündigungsfristen, Rechte als Kunde |
| Wetter | — | Heizgradtage vom Standort, Wetterbereinigung |
| Vorausschau | — | Kostenprognose fürs Jahr, Wechselentscheidung, Was wäre wenn |

- **Haushalte** in der Mietwohnung wie im Eigenheim, die ihre Jahresabrechnung verstehen und vorhersehen wollen.
- **Home-Assistant-Nutzer:** Home Assistant misst, der Energietracker rechnet Verträge, Abschläge und Prognosen.
- **KI-Nutzer:** eine KI im Heimnetz, die nachliest statt rät, und nichts ohne dich ändert.
- **Tüftler:** offene REST-API, CSV und Sicherung als JSON, keine Datenbank.

## Deine Daten

**Alles bleibt auf deinem Server:** keine Konten, keine Werbung, keine Telemetrie, keine Datenbank, nur
JSON-Dateien. Nach außen spricht die App nur mit Open-Meteo: beim täglichen Wetterabgleich (übermittelt wird
der auf rund 1 km gerundete Standort, abschaltbar) und bei der Ortssuche, wenn du sie benutzt.

**Wege, die du selbst einschaltest:**

- dein eigener Texterkennungsdienst im Heimnetz, wenn du ihn einträgst (für Zählerfotos und zum Auslesen der
  Versorgerpost im Posteingang);
- dein evcc im Heimnetz, wenn du die Ladevorgänge abrufst;
- dein Home Assistant, wenn du Benachrichtigungen dorthin einschaltest;
- die Börsenstrompreise für den Dynamik-Check, wenn du auf „Von SMARD laden“ tippst (Bundesnetzagentur);
  antwortet SMARD nicht oder fehlen Tage, fragt derselbe Knopfdruck Energy-Charts (Fraunhofer ISE) nach denselben
  Daten. Dabei gehen nur Zeitraum und Gebotszone hinaus, nichts von dir;
- der Hinweis auf neue Versionen (einmal am Tag wird GitHub nach der neuesten Versionsnummer gefragt;
  sichtbar ist nur die Adresse deines Servers).

**Auslesen in der Cloud ist aus,** bis es jemand einschaltet, der die Installation verwaltet. Dann gehen
Dokumente an den gewählten Dienst: an Claude (Anthropic) unter `api.anthropic.com`, OpenAI (`api.openai.com`),
Mistral (`api.mistral.ai`), OpenRouter (`openrouter.ai`), Google Gemini (`generativelanguage.googleapis.com`)
oder an eine eigene OpenAI-kompatible Adresse, die nur mit diesem Opt-in angesprochen wird. Jeden dieser Hosts
spricht die App nur mit Opt-in an: nach dem Speichern des Schlüssels für die Liste der Modelle, nach dem
Einschalten zum Auslesen. Alle Cloud-Wege sind experimentell. Die KI-Schnittstelle (MCP) ist ab Werk aus und
nimmt nur Anfragen mit eigenem Schlüssel an. Schriften, Chart.js und PDF.js liegen im Repository.

## Hilfe und Gemeinschaft

- **In der App:** Hilfe unten in der Seitenleiste (am iPhone unter „Mehr“) mit Wegweiser, ersten Schritten
  und Glossar, dazu ein ⓘ neben Fachbegriffen.
- **Handbuch:** [Erste Schritte](docs/einstieg/erste-schritte.md) ·
  [Fragen und Antworten](docs/einstieg/faq.md) ·
  [Jahresabrechnung eintragen und prüfen](docs/anleitungen/jahresabrechnung.md) ·
  [Fehlersuche](docs/betrieb/fehlersuche.md) · das ganze [Kompendium](docs/README.md), auch auf
  [Englisch](docs/en/README.md).
- **Fragen und Ideen:** [Discussions](https://github.com/Bingerminger/energietracker/discussions), Ideen mit
  Abstimmung unter [Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas).
- **Fehler:** [Issues](https://github.com/Bingerminger/energietracker/issues).
  Sicherheitslücken bitte vertraulich, wie in [SECURITY.md](SECURITY.md) beschrieben.
- **Was kommt:** [Roadmap](roadmap.md).

## Länder und Annahmen

Länderprofile für Deutschland, Österreich, die Schweiz, Frankreich, Italien, Spanien, Portugal, die
Niederlande und das Vereinigte Königreich setzen Währung, Formate, Zeitzone, Wetterstandort, Heizgrenze,
CO₂-Faktor und Gaseinheiten. **Fachlich ist der Energietracker in Deutschland zu Hause:** Effizienzklassen nach
GModG (bis Juli 2026 GEG), CO₂-Faktoren nach BAFA und Umweltbundesamt, Sonderkündigungsrecht nach EnWG, die
Prüfungen der Rechte nach deutschem Recht. Anderswo rechnet er ohne Klassen und sagt warum; Währungen rechnet
er nicht um. [Länderprofile](docs/verstehen/14-laenderprofile.md)

## Stand

**v3.15.0** ist die aktuelle Version, was sich geändert hat, steht im [CHANGELOG](CHANGELOG.md).
**Schnittstellen, CSV-Formate und das Sicherungsformat ändern sich nur additiv;** entfernt wird erst mit einer
neuen Hauptversion und nach Ankündigung. Was als Nächstes kommt, steht in der [Roadmap](roadmap.md). Wer von
einer privaten v0.9.0 kommt: Seit 3.4.0 liest keine Version deren Sicherungen mehr ein; 3.3.0 installieren, dort
migrieren, dann aktualisieren.

## Mitwirken

**Pull Requests sind willkommen.** Einrichtung, Tests und die Doku-Regeln stehen in
[CONTRIBUTING.de.md](CONTRIBUTING.de.md), für alle gelten die [Verhaltensregeln](CODE_OF_CONDUCT.md#deutsch).
Eine neue Sprache ist vor allem Übersetzung: ein Katalog, ein Eintrag in `languages.json` und die Schreibweise
unter `format.*`, dazu wenige Zeilen Code für Pluralregel und Länderzuordnung
([Übersetzen und Sprachen](docs/entwicklung/uebersetzen.md)).

## Unterstützen

Der Energietracker ist unabhängig: keine Firma dahinter, keine Werbung, kein Cloud-Konto, keine Datensammlung.
Wenn er dir Geld oder Zeit spart und du etwas zurückgeben möchtest, kannst du mir
[einen Kaffee spendieren](https://buymeacoffee.com/bingerminger), ganz freiwillig. **Ein
[Stern auf GitHub](https://github.com/Bingerminger/energietracker), Fehlermeldungen und Weitersagen helfen
genauso.** Mit Home Assistant hilft auch ein Stern für die
[Integration](https://github.com/Bingerminger/energietracker-integration), denn der Marketplace (ehemals HACS)
zeigt deren Sterne. In der App führt der Stern unten in der Seitenleiste neben „Hilfe“ zu diesem Repository, das
Herz daneben zum Kaffee (am iPhone unter „Mehr“).

## Lizenz

Seit Version 3.0.0 steht der Energietracker unter der [GNU AGPL v3.0 oder neuer](LICENSE). In einfachen Worten:

- **Zu Hause gehört er dir:** kostenlos nutzen, verändern, weitergeben, ohne Bedingungen, ohne Konto, ohne
  Gebühr.
- **Nur eine Regel:** Wer eine *veränderte* Fassung anderen als Webdienst anbietet, gibt ihnen auch deren
  Quellcode. So bleibt die App für alle frei und offen.
- **Nichts versteckt:** Unter Einstellungen → System führt ein Link zum Quellcode genau der laufenden Version.

Versionen bis 2.16.0 bleiben unter der MIT-Lizenz verfügbar, unter der sie erschienen sind.

Mitgeliefert werden [Chart.js](https://www.chartjs.org/) (MIT), [PDF.js](https://mozilla.github.io/pdf.js/)
(Apache-2.0) und die Schriften DM Sans und DM Mono (SIL Open Font License 1.1); die Wetterdaten stammen von
[Open-Meteo.com](https://open-meteo.com/) unter [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
Einzelheiten in [CREDITS.md](CREDITS.md), Produktnamen in [TRADEMARKS.md](TRADEMARKS.md).
