# Energietracker — Compendium

**English** · [Deutsch](../README.md)

> Documentation for the Energietracker, ordered by what you want to do. German
> is the authoritative version and English its complete mirror; the other
> interface languages have the help inside the app.
>
> **New here?** → [Getting started](einstieg/erste-schritte.md): from
> installation to the first analysis, with a step-by-step guide for each case.

**What the Energietracker is:**

- **A self-hosted web app** for a household's energy and water consumption.
- **Nine utilities** with contracts and billing, weather adjustment, forecast
  and switch decision.
- **No database:** everything is stored as JSON files on your own server.
- **Outside contact only with Open-Meteo** for weather data, and with SMARD
  for wholesale electricity prices when you ask for them. If you set them up,
  also your own text recognition service and evcc in the home network.
- **Cloud only with an opt-in:** reading in the inbox through a cloud service
  is experimental (Claude at `api.anthropic.com`, OpenAI, Mistral, OpenRouter,
  Google Gemini or your own OpenAI-compatible address).

---

## Getting started: *get going*

| Document | Contents |
|---|---|
| [Getting started](einstieg/erste-schritte.md) | *Rewritten in v3.14.0:* installing, “How would you like to start?”, the “Getting started” list with basics, experienced, expert and ways, evaluating, backing up |
| Step by step: [an empty house](einstieg/tutorial-haus-einrichten.md) · [renting](einstieg/tutorial-zur-miete.md) · [heat pump and solar](einstieg/tutorial-waermepumpe-pv.md) · [Home Assistant](einstieg/tutorial-home-assistant.md) · [start over](einstieg/tutorial-neu-anfangen.md) | *New in v3.14.0:* for each case a goal, the steps with the names of the app and the result, from the empty household to the first consumption; starting over and leaving the sample household, with a backup |
| [Setup and experience levels](einstieg/einrichtung.md) | The “Set up my home” assistant in six stations, the five sample households and the showcase (viewing and leaving), Beginner · Experienced · Expert, explainers, public demo |
| [How to set up](einstieg/so-richtest-du-ein.md) | *New in v3.14.0:* the process map of getting started: six stations with question and effect, branches, home status, three steps (generated, the same map as in the help) |
| [Setup guide](einstieg/wegweiser.md) | Which way suits you: by hand, with supplier mail, with Home Assistant, with AI, with diagrams |
| [What the Energietracker does](einstieg/funktionen.md) | All features, ordered by question |
| [Questions and answers](einstieg/faq.md) | The most common questions, answered briefly |
| [Use on your phone](einstieg/handy.md) | Open it on the home network, install it as an app, photo as a receipt, offline queue |

## Guides: *get a task done*

| Document | Contents |
|---|---|
| [**Connect an AI assistant (MCP)**](anleitungen/ki-assistent.md) | *New in v3.12.0:* ask your AI about balance, consumption and deadlines: switching on, key, setup for Claude Code, VS Code, Cursor, LM Studio and Open WebUI, prompts and resources, changes only with a proposal and consent, limits, access from the cloud, privacy |
| [**Household from documents**](anleitungen/haushalt-aus-dokumenten.md) | *New in v3.7.0:* file and read supplier mail, one draft across all documents — meters, contracts with their price chain, meter readings, bills, reminders; check only what is doubtful, take it over with one click; which documents help, limits |
| [**What if? The forecast workshop**](anleitungen/was-waere-wenn.md) | *New in v3.6.0, in three stages since v3.15.0:* what you pay today, what you save without spending money and what an investment in solar, a battery, a heat pump or insulation brings; suggestions within a budget with “paid back”, “How certain is it?”, your own values with their origin, report as a PDF |
| [Enter and check the annual bill](anleitungen/jahresabrechnung.md) | Take readings, prices, gas factors and the credit from a bill and recalculate it — for gas, electricity, water and district heating; record the bill, compare it and book it as a special payment |
| [As a tenant: heating, water and service charges](anleitungen/mieter.md) | Consumption information month by month, hot and cold water, prepayment against expected costs, the service charge statement and its deadlines |
| [Share CO₂ costs with the landlord](anleitungen/co2-aufteilung.md) | The landlord’s share under the CO2KostAufG: work it out and claim it with your own gas boiler, check the statement with central heating; deadline and letter |
| [Connect Home Assistant](anleitungen/home-assistant.md) | As an app in Home Assistant OS (since v3.5.0); push readings automatically: token, meter alias, REST command, quarter hours with a timestamp; balance and forecast back as sensors, backfilling after an outage; *since v3.9.0* notifications to Home Assistant and the “To do” sensor; *since v3.12.0* the integration from the Marketplace (formerly HACS), sensors without YAML; *since v3.15.0* costs in the energy dashboard, the reading at midnight, calendars and to-do lists (integration 1.3.0), plug-in solar with a metering smart plug |
| [ioBroker, Node-RED, openHAB](anleitungen/andere-systeme.md) | Send readings from other systems: the common contract and one recipe each |
| [Deadlines and dates in your calendar](anleitungen/kalender.md) | Calendar subscription in Apple Calendar, Thunderbird and Google Calendar |
| [Writing a letter](anleitungen/brief-schreiben.md) | Three ways to a letter (note, check a bill, contract card); *v3.12.0:* advance adjustment and termination without a note too; *v3.11.0:* a letter for a note “Your rights as a customer”: five fixed templates, always in German, prefilled from contract and meter, as PDF for a window envelope or as text; nothing stored; mark as sent |
| [Ticking off notices and the history](anleitungen/hinweise-erledigen.md) | What clears itself (follow-on contract, reading, delivery), ticking off by hand with date, note and receipt, undo, the “Done” tab, who appears in the history, retention and privacy; *since v3.9.0* “Check a reading” |
| [Text recognition in the home network](anleitungen/texterkennung.md) | Let a photo suggest the meter reading: set up Ollama or LM Studio, privacy, troubleshooting |
| [Inbox: let the app read supplier mail](anleitungen/posteingang.md) | *New in v3.7.0:* file a PDF (on the iPad from the Files app), read it locally with qwen3.8, check every value against its quote, take it over with one click; enter by hand next to the document, many at once, privacy; reading in the cloud as an opt-in — Claude (Anthropic) or an OpenAI-compatible service, key, what leaves, limits; *since v3.15.0* “Documents”: all your papers with readable names, search and filters |
| [Reading the annual report](anleitungen/jahresbericht-lesen.md) | At a glance with status lights, what paid off, tasks with priority, amount and deadline, charts; partial report and language via link, sending via Home Assistant |
| [Record charging electricity for a company car](anleitungen/ladestrom-nachweis.md) | Wallbox as a meter, contract price or flat electricity rate, statement as CSV and PDF — not tax advice |
| [Charging sessions from evcc](anleitungen/evcc.md) | Upload the CSV from evcc or fetch it in the home network, wallbox meter readings, solar share and price per month, several charging points |
| [Users in the household](anleitungen/benutzer.md) | People with name and password or via the proxy, admin and member, own level and language, forgotten password |
| [Move from another app](anleitungen/umzug.md) | *New in v3.14.0:* take over meters and readings from a file, from the Home Assistant history (with long-term statistics) or from a table; preview with questions, backup first |
| [Import time series from portals](anleitungen/daten-aus-portalen.md) | Read files from the grid operator, inverter or heat pump with a column mapping, time stamps and daylight saving time, quarter hours for flexibility, Data Act |
| [Valuing flexibility](anleitungen/flexibilitaet.md) | When power is cheap and what shifting brings: traffic light, “Your lever” per appliance, action sentences, result card as an image, page in the annual report (v3.6.0); plus profile factor and advantage per electricity meter, battery, § 14a module 3 with time windows on the contract, dynamic tariff check with your own load profile |
| [Use cases](anleitungen/anwendungsfaelle.md) | Shared flat with shared meters, smart home, PV household with a heat pump, landlord, wallbox and company car, district heating or heat, control with evcc or Home Assistant, *since v3.9.0* cascade with heat pump, HT/NT and solar |

## Concepts: *how things are calculated*

| Document | Contents |
|---|---|
| [Basics & methodology](verstehen/00-overview.md) | Heating degree days, heating model, regression, forecast, weather adjustment — the formulas |
| [Gas](verstehen/01-gas.md) · [Electricity](verstehen/02-strom.md) · [Water](verstehen/03-wasser.md) · [District heating](verstehen/04-fernwaerme.md) | The meter-based utilities; for electricity peak/off-peak, § 14a EnWG and dynamic tariffs; *since v3.15.0* the cards “§ 14a: module 1 or 2?” and “Is a dynamic tariff worth it?” |
| [Heating oil](verstehen/05-heizoel.md) · [Wood pellets](verstehen/06-pellets.md) | Delivery-based, with a tank ledger |
| [PV feed-in & generation](verstehen/12-pv.md) | Remuneration, self-consumption, self-sufficiency, battery, plug-in solar, payback |
| [Heat](verstehen/15-waerme.md) | Heat in the home, consumption per period, meter roles, CO₂ approximation, hot-water heat, seasonal performance factor of the heat pump |
| [CO₂ price in fuel](verstehen/16-co2-preis.md) | The CO₂ price (BEHG) in gas, heating oil and district heating: shown, not added; factors, price per year, scenario |
| [Your rights as a customer](verstehen/17-rechte.md) | *New in v3.11.0:* what the app checks (bill came late, advance payment too high, special termination, bonus, estimate, metering charge, fee assessment), how and with which limits, plus the letters; a note, not legal advice |
| [Special payments](verstehen/10-sonderzahlungen.md) | Refund and back-payment, voluntary advance, effect on the balance |
| [Meter-reading capture](verstehen/11-zaehlerstaende.md) | Capture in one pass, plausibility, direct link, photo and queue |
| [Meter topology](verstehen/13-meter-topologie.md) | Sub-meters, meter groups and the group contract; *since v3.9.0* remainder billing on the parent meter, cascade and the “metering concept” assistant |
| [Country profiles](verstehen/14-laenderprofile.md) | Currency, formats, efficiency scale, CO₂ factors, gas units and bill terms per country |
| [Scenario flat](verstehen/07-szenario-wohnung.md) · [Scenario house](verstehen/08-szenario-eigenheim.md) | Worked examples |
| [Where a figure comes from](verstehen/18-herkunft.md) | *New in v3.12.0:* measured, entered, distributed, assumed, estimated (*v3.15.0:* plus law); the figure object of the AI interface and the sign of a balance |
| [Glossary & formulas](verstehen/09-glossar.md) | All terms and formulas in brief |

## Reference: *look things up*

| Document | Contents |
|---|---|
| [Views](referenz/ansichten.md) | Every view explained, with real screenshots |
| [What can I do at each level?](referenz/stufen.md) | *New in v3.7.0:* every feature with Beginner · Experienced · Expert, ordered by task; which level suits your household (checked against the code by a test) |
| [Feature list: What Energietracker can do](referenz/funktionsliste.md) | *New in v3.14.0:* every function of the app in one table, with what an AI assistant, Home Assistant and other connections can use of it (generated from one source, checked against the code by a test) |
| [Settings](referenz/einstellungen.md) | Every key with default, place in the interface and effect |
| [API reference](referenz/api.md) | All routes with status codes and stability promise (checked against the code by a test) |
| [API examples](referenz/api-beispiele.md) | Detailed requests and responses of the most used endpoints |
| [Data model](referenz/datenmodell.md) | JSON schemas, storage, schema migration |
| [Legal basis](referenz/rechtsgrundlagen.md) | *New in v3.11.0:* every legal statement of the app with norm, source, date checked and status, plus deadlines and price caps for metering (checked against the code by a test) |

## Operation: *install and keep it running*

| Document | Contents |
|---|---|
| [Installation](betrieb/installation.md) | Requirements, setup, update, backup |
| [Docker](betrieb/docker.md) | Container quick start, `docker compose`, Synology, updates, data volume, logs |
| [Web server](betrieb/webserver.md) | Apache and nginx with the tested rules |
| [Security & network operation](betrieb/sicherheit.md) | Sign-in, API keys, proxy, HTTPS, checklist before going live |
| [Troubleshooting](betrieb/fehlersuche.md) | Symptom → cause → fix |

## Development: *work on the code*

| Document | Contents |
|---|---|
| [Architecture](entwicklung/architektur.md) | Layers, services, controllers, frontend |
| [Data flow & algorithms](entwicklung/datenfluss.md) | From meter reading to balance, forecast algorithm |
| [AI interface and API per function](entwicklung/ki-schnittstelle.md) | *(v3.15.0)* every route and every AI tool per function, read or propose; the rule for new functions |
| [Country core Germany](entwicklung/laenderkern-de.md) | *(v3.15.0)* the German rules and yearly values with validity and source, structure of the module, rules for new values |
| [Tests](entwicklung/tests.md) | PHPUnit, shape and render tests, counter-checks |
| [Translating and languages](entwicklung/uebersetzen.md) | Catalogues, language per device, style guide per language, checklists for new languages and keys |
| [Release process](entwicklung/release-prozess.md) | Versioning, CHANGELOG, documentation upkeep, lessons learned |
| [Screenshots](entwicklung/screenshots.md) | How the images in these docs are made |
| [Measuring with large amounts of data](entwicklung/messung-grosse-daten.md) | Response times with ten and twenty years of daily values, threshold for N1006 (caching and storage rework) |
| [Measurement: normal of the solar radiation](entwicklung/messung-einstrahlung.md) | Which estimator hits next year's solar radiation (eight large cities, 2001 to 2025): trend instead of flat mean |
| [Measurement: temperature trend](entwicklung/messung-temperaturtrend.md) | Which normal hits next year's heating degree days (ten DWD stations, 2001 to 2025): trend instead of flat mean, only for the heat pump |

Contributing: [CONTRIBUTING.md](../../CONTRIBUTING.md) ·
Security issues: [SECURITY.md](../../SECURITY.md) ·
Version history: [CHANGELOG.md](../../CHANGELOG.md) (in German) ·
Planning: [roadmap](../../roadmap.en.md)

---

## Conventions in these docs

- Interface terms appear exactly as the app shows them; menu paths as
  "Connections → Weather data".
- Formulas are plain-text code blocks, checked against the source code, not
  written from memory.
- **[Unverified]** marks assumptions and defaults without a reliable primary
  source that should be adjusted in the settings.
- Paths are relative to the project directory. Since v2.14.0 the docs are
  ordered by audience; the old paths (`technical/`, `functional/`, `ui/` …)
  redirect to the new places. File names stay the same in both languages, so a
  page and its mirror always sit at the same relative path.
- A test checks every link and anchor, the mirror of every page and that this
  index lists every page.
- **No emoji:** buttons, menus and cards appear with their labels, states as
  words. A test checks this outside code blocks.
