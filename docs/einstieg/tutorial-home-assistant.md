# Schritt für Schritt: Home Assistant

**Deutsch** · [English](../en/einstieg/tutorial-home-assistant.md)

[← Erste Schritte](erste-schritte.md) · [Kompendium-Index](../README.md)

**Home Assistant misst, der Energietracker rechnet ab.** Hier richtest du ein Haus so ein, dass die Zählerstände
**von selbst** aus Home Assistant kommen: Haus einrichten, verbinden, jedem Zähler seinen Sensor zuordnen. Jeder
Schritt hat denselben Namen wie in der App; die ganze Anleitung mit allen Vorlagen steht unter
[Home Assistant](../anleitungen/home-assistant.md).

> **Zeitbedarf:** rund 20 Minuten. **Du brauchst:** Home Assistant mit je einem Sensor, der den **Zählerstand** zählt
> (nicht die Leistung), etwa `sensor.stromzaehler_haus`, und Zugriff auf die `configuration.yaml`.

---

## Ziel

- **Ein Zähler je Verbrauchsart,** angelegt vom Assistenten.
- **Jeder Zähler hat seinen Alias:** Home Assistant schickt die Stände dorthin, wo sie hingehören.
- **Der Punkt „Home Assistant verbinden und Zähler zuordnen“** in der Liste „Erste Schritte“ ist geschafft.

## Schritte

### 1. Installieren

Als **App in Home Assistant OS** mit Eintrag in der Seitenleiste
([Als App in Home Assistant OS](../anleitungen/home-assistant.md#als-app-in-home-assistant-os)) oder als eigener
[Docker-Container](../betrieb/docker.md). Wer die App zuerst öffnet, verwaltet die Installation.

### 2. Mein Haus einrichten

Der Assistent führt durch sechs Stationen ([So richtest du ein](so-richtest-du-ein.md)). „Sprache“ und „Mein Zuhause“
wie bei dir zu Hause, bei „Ansehen oder einrichten“ **„Mein Haus einrichten“**. An der Station **„Daten“**:

- „Hast du schon Daten?“ → **„Nein“** (oder dein Verlauf aus Home Assistant: **„Aus einer anderen App umziehen“**,
  [Umzug](../anleitungen/umzug.md));
- „Wie kommen neue Werte dazu?“ → **„Home Assistant“**: Home Assistant schickt die Stände selbst. In der App für Home
  Assistant ist es schon vorgewählt. Auf der Stufe „Einsteiger“ sagt der Schritt, ab welcher Stufe die App die Seite Home
  Assistant in der Navigation zeigt; öffnen kannst du sie trotzdem.

Dann „Stufe“ und an der Station „Fertig“ **„Einrichten“**.

Die App öffnet **Verbindungen → Home Assistant**. In der Liste „Erste Schritte“ steht der Punkt **„Home Assistant
verbinden und Zähler zuordnen“** jetzt unter **„Wege für deine Werte“**, als *empfohlen* markiert.

### 3. Verbinden: Token erzeugen

Reiter **„Verbinden“** → **„Token erzeugen“**. Der Token erscheint **nur einmal**: kopieren und in Home Assistant unter
`secrets.yaml` ablegen. Mit eingeschalteter Anmeldung ist er Pflicht
([Schritt 1](../anleitungen/home-assistant.md#schritt-1--api-token-erzeugen)).

### 4. Zähler zuordnen

Reiter **„Zähler zuordnen“**: je Zähler einen **Alias** eintragen, am einfachsten den Namen des Sensors ohne
`sensor.`, etwa `stromzaehler_haus`, und speichern. Home Assistant spricht die Zähler dann über diesen Namen an statt
über die interne Kennung ([Schritt 2](../anleitungen/home-assistant.md#schritt-2--zähler-aliase-vergeben)).

### 5. Vorlagen in Home Assistant eintragen

Reiter **„Vorlagen“**: **REST-Befehl, `secrets.yaml` und die Automatisierung** zum Kopieren, die Automatisierung schon
mit deinen Aliasen. Alles in Home Assistant eintragen, die Konfiguration neu laden und die Automatisierung einmal von
Hand ausführen
([Schritt 3 und 4](../anleitungen/home-assistant.md#schritt-3--rest-command-in-home-assistant)).

## Ergebnis

- **Der erste Stand ist da,** ohne Abtippen: In der Liste ist **„Erster Stand: …“** abgehakt, und auf dem Reiter
  „Verbinden“ steht, wann zuletzt ein Wert ankam.
- **„Home Assistant verbinden und Zähler zuordnen“** ist geschafft, sobald ein Wert mit dem Token angekommen ist und
  ein Zähler seinen Alias hat.
- **Ab jetzt täglich:** Die Automatisierung schickt den Stand einmal am Tag. Bleibt ein Stand drei Tage gleich, sagt
  es die App unter „Zu tun“.

**Gut zu wissen:** Einen Stand mit einem **Alias, den die App nicht kennt,** nimmt sie nicht an; einen Zähler legt
der Push nie von selbst an. Deshalb erst einrichten und zuordnen, dann die Automatisierung starten. **Siehst du dir
einen Beispielhaushalt an,** bewahrt die App die Stände aus Home Assistant für dein Haus auf und trägt sie bei
„Zum Stand davor“ ein ([Neu anfangen](tutorial-neu-anfangen.md#2-beispielhaushalt-verlassen)).

## Wie geht es weiter?

- **Preis oder Vertrag** trägst du von Hand ein: Verträge kennt Home Assistant nicht.
- **Werte zurück nach Home Assistant:** Saldo, Prognose und Fristen als Sensoren, am einfachsten über die
  [Integration aus dem Marketplace](../anleitungen/home-assistant.md#integration-aus-dem-marketplace-ehemals-hacs-v3120).
- **Viertelstunden und Benachrichtigungen:** [Home Assistant](../anleitungen/home-assistant.md), Schritt 4 und 6.
- **Mit Wärmepumpe und PV:** zuerst das [Messkonzept](tutorial-waermepumpe-pv.md), dann zuordnen.

---

[← Erste Schritte](erste-schritte.md) · [Kompendium-Index](../README.md)
