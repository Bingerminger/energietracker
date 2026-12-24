# What the Energietracker does

[Deutsch](../../einstieg/funktionen.md) · **English**

[← Compendium index](../README.md)

**As a table:** [Feature list: What Energietracker can do](../referenz/funktionsliste.md) names every function in one row, with what an AI
assistant, Home Assistant and other connections can use of it.

The detailed feature overview. What the views look like is shown in the
[view reference](../referenz/ansichten.md); how things are calculated is in
[Basics & methodology](../verstehen/00-overview.md); which way suits you is shown in the
[setup guide](wegweiser.md).

---

## Capture

- **Meter readings** per meter, with a note and an "estimated" flag; planned
  readings (such as the next billing date) only count once the day has come.
- **Central capture** of all meters in one pass — on the iPhone with a "Next"
  key, Live Text to photograph the register and "Undo"; a bookmark
  `#/zaehlerstaende?meter=<id>` jumps straight to one meter.
- **Without a network in the cellar** (v3.1.0): a reading that does not reach
  the server waits in the browser and is sent later — without duplicates, and
  with a question if there is already a different reading on the same day
  ([Use on your phone](handy.md#the-not-saved-yet-queue)).
- **Photo as a receipt** (v3.1.0) per reading, scaled down in the browser and
  without GPS data; with your own text recognition service in the home network
  the app suggests the reading from the photo
  ([Text recognition in the home network](../anleitungen/texterkennung.md)).
- **Inbox** (v3.7.0) for supplier mail: file a PDF, an AI in your own home
  network reads a bill, contract confirmation, price change or cancellation,
  every value with its verbatim quote; the server checks them and flags what
  is not backed by the document. Taking over follows a comparison with your
  data, with one click, and the document is attached as a receipt — see
  [Inbox](../anleitungen/posteingang.md). For every letter the app says in one
  sentence what it means and what to do (extra cost per year, the verdict of
  the bill check, advance payment against the forecast, a reminder with the
  person responsible). Mail also comes in with a shortcut from the iPhone,
  through a watched folder or by email via Home Assistant; every contract and
  meter has a file with all its documents. Since v3.9.0 an annual bill also
  creates the contract when none applies at the meter yet: prices per section
  gross, for water all three components, plus the advance payment plan; amounts
  with spaces between the digits are read as one number.
- **Check a reading** (v3.9.0): a wrong reading between two correct ones
  silently moves consumption from one month to the next. The app finds such
  readings, duplicates too, and asks under “To do”: “Reading is correct”, “Only
  for the bill” or “Correct it”. It never corrects on its own
  ([Ticking off notices](../anleitungen/hinweise-erledigen.md#11-check-a-reading-v390)).
- **Plausibility check** before saving: a multiple of the usual daily
  consumption ("forgot a comma?"), a smaller reading without a meter swap, a
  date in the future, a second reading on the same day. A register rollover
  (99,999 → 0) is calculated correctly.
- **Meter swap** as a data model of its own: a meter bundles its devices with
  serial number, installation and removal, initial and final reading;
  consumption across the swap is right.
- **Several meters** per utility, **sub-meters** (no double counting in the
  total; if the sub-meter has its own contract, the parent meter’s contract
  bills only the remainder since v3.9.0) and **groups** (sum on the overview) —
  see [Meter topology](../verstehen/13-meter-topologie.md).
- **Metering concept** (v3.9.0): an assistant asks about the layout in the
  meter cabinet (one meter, two side by side, a sub-meter behind, cascade),
  shows it as a diagram and creates meters, **registers with OBIS code** (such
  as 1.8.1 for import HT), groups and contracts, without duplicates
  ([use case H](../anleitungen/anwendungsfaelle.md#h--cascade-with-heat-pump-htnt-and-solar-v390)).
  Since v3.10.0 the remainder is billed per register (HT minus HT, NT minus
  NT), and if the meters further back in a cascade also count backwards, the
  app shows the **solar power per branch** (household, heat pump).
- **Consumption per period** (v3.1.0) instead of meter readings, where the
  consumption already comes ready-made — such as the monthly consumption
  information for heating and hot water. The app spreads each period over the
  months to the day; after that everything works as with readings. One by one,
  month by month in the capture view or as CSV — see
  [Heat](../verstehen/15-waerme.md).
- **Roles** for meters (v3.1.0): heat pump or wallbox for electricity, cold,
  hot or garden water, battery for PV, heat pump output for heat.
- **Heating oil and pellets** through deliveries instead of readings, with a
  **tank ledger**: initial stock, "filled to full" and dipstick readings are
  anchor points; in between consumption is calculated, afterwards estimated
  and marked as such.
- **CSV import** of readings with a preview: every row shows its effect (new,
  replaced, unchanged) and the questions the capture view would ask, before
  anything is written. Spreadsheets in every language of the app and with
  `DD.MM.YYYY`, `DD/MM/YYYY` or `DD-MM-YYYY` are read, as is every export file
  of your own.
- **Home Assistant** pushes readings automatically (`POST /api/ingest`,
  idempotent, with token and meter alias, since v3.1.0 also as a batch for
  backfilling, since v3.3.0 with a timestamp for consumption per quarter hour)
  and reads balance, forecast and “days since reading” back as
  sensors (`GET /api/summary`). Since v3.9.0 Energietracker reports due
  appointments, deadlines, warnings and new mail to Home Assistant by itself,
  each message once, and a “To do” sensor counts the open items
  (`GET /api/todo`, since v3.10.0 also with the next appointment). Since
  v3.10.0 this also works over HTTPS with self-issued certificates (your own
  root certificate) — see
  [Connect Home Assistant](../anleitungen/home-assistant.md). ioBroker,
  Node-RED and openHAB send readings the same way — see
  [Other systems](../anleitungen/andere-systeme.md).
- **Charging sessions from evcc** (v3.2.0): upload the CSV export from evcc or
  fetch it directly from evcc in the home network, with a preview; per month
  amount, solar share and the price according to evcc, with the wallbox meter
  readings along — see [Charging sessions from evcc](../anleitungen/evcc.md).
- **Time series from portals** (v3.1.0): files from the grid operator,
  metering operator, inverter or heat pump — quarter-hour, hourly or daily
  values — read with a column mapping, condensed into daily values, daylight
  saving time included; since v3.3.0 values in 15-, 30- or 60-minute steps are
  also kept per quarter hour — see
  [Time series from portals](../anleitungen/daten-aus-portalen.md).
- **Temperatures** automatically from Open-Meteo for your own location (place
  search, daily sync, 30-year climate normal) or as CSV.

## Contracts, advances, billing

- **Contracts** per meter with unit price, standing charge and advance
  payment as a history — to the day: a switch or a price change in mid-month
  applies from its own day. A contract without a successor continues at its
  last prices until it is cancelled. For district heating (v3.1.0) also the
  **capacity and metering charges** by connected load — see
  [District heating](../verstehen/04-fernwaerme.md).
- **One contract for a meter group** (v3.1.0): e.g. peak and off-peak with one
  standing charge and a unit price of their own per register; balance,
  forecast, switch and bill check for the whole group — see
  [Meter topology](../verstehen/13-meter-topologie.md#group-contract-v310).
- **Controllable consumers** (v3.1.0): the reduced grid fee under § 14a EnWG
  (module 1) in the electricity contract, module 2 as a meter of its own with
  its own contract, since v3.3.0 module 3 with the grid operator’s time windows
  on the contract ([Valuing flexibility](../anleitungen/flexibilitaet.md));
  **monthly prices** from a file for a dynamic contract;
  **credit notes from the direct marketer** for the feed-in — see
  [Electricity](../verstehen/02-strom.md).
- **Charging record** (v3.1.0) for a company car: per month the amount at the
  wallbox with the contract price or the flat electricity rate, as CSV and PDF
  with meter readings — a statement, not tax advice — see
  [Charging record](../anleitungen/ladestrom-nachweis.md).
- **Bonuses** (sign-up, loyalty) and **special payments** (refund,
  back-payment, voluntary advance) — see
  [Special payments](../verstehen/10-sonderzahlungen.md).
- **Balance** per contract, in the words of the bill: "credit" or "additional
  payment", by calendar, plus the **expected bill** on the billing date and a
  **suggested advance**. Since v3.9.0 balance card, annual report and forecast
  workshop calculate over the running billing period with the same result, and
  advance payments every two or three months count per due date. Since v3.10.0
  the card keeps measured and estimated apart: “Balance on ‹date›” up to the
  last reading, the estimate up to today as a line of its own, “Expected at
  settlement” with a range for electricity and water too. If one bill settles
  two contracts of the same supplier, every view shows the sum
  ([#49](https://github.com/Bingerminger/energietracker/issues/49)).
- **Notice periods** in months, weeks or days: reminders in three stages up to
  the last day to cancel, notes on missed deadlines and announced price
  increases (with the special right to terminate in Germany).
- **Bill check** for gas, electricity, water and district heating (since
  v3.1.0, gas only before): recalculates the supplier's bill section by section
  — quantity, price, consumption and fixed costs, for gas m³ × volume correction
  factor × calorific value = kWh. The bill's figures can be recorded
  (“According to the bill”, with a PDF), compared (“matches” or “check”, with
  reasons) and booked as a special payment. How to enter a bill:
  [Enter and check the annual bill](../anleitungen/jahresabrechnung.md).
- **Contracts & payments** on one page: all running contracts with notice
  deadline, advance and the bill to expect.
- **Water** with three components: drinking water, wastewater (by drinking
  water or its own meter, since v3.9.0 also with a standing charge of its own)
  and rainwater by sealed area.
- **Tenancy** (v3.1.0) for everyone who pays for heating and water through the
  service charges: prepayment against the expected costs of the current
  billing period, with an assessment and a suitable prepayment per month (an
  estimate, not a service charge statement); service charge statements with a
  PDF, from which the app takes over prices and the new prepayment; the
  deadlines for the statement and for objections in the calendar — see
  [As a tenant](../anleitungen/mieter.md). Since v3.11.0 with a responsible
  person on the tenancy for these deadlines.
- **Sharing CO₂ costs** (v3.1.0, Germany, rented homes): the landlord’s share
  under the CO2KostAufG — worked out with your own gas boiler, with a letter as
  a PDF and the deadline in the calendar; with central heating the heating cost
  statement is recalculated — see
  [Share CO₂ costs with the landlord](../anleitungen/co2-aufteilung.md).

## Switching

- **Switch decision**: the expected annual consumption to take to a comparison
  portal, the switch date from contract end and notice period, offers you found
  ranked by the ongoing cost from year two (months 13 to 24 at the prices that
  apply then), with the **break-even** (column "Pays off":
  "from …" or "up to …") and the cost per month.
- The **chain of commitments** counts: if the follow-up contract is already
  signed, the date follows its end.
- **Look back**: the same offers laid over the consumption actually measured —
  "what would tariff X have cost?".
- For the PV feed-in the other way round: the higher remuneration comes first.
- **Dynamic tariff check** (v3.1.0, electricity): what would a dynamic tariff
  have cost? With the monthly wholesale averages from SMARD (only on request)
  or from a file, mark-up and VAT — see
  [Electricity → Dynamic tariffs](../verstehen/02-strom.md#dynamic-tariffs-v310).
  Since v3.3.0 the look back calculates months with quarter hours with your own
  load profile instead of the monthly average
  ([Valuing flexibility](../anleitungen/flexibilitaet.md#7-dynamic-tariff-check-with-your-own-load-profile)).
- The country's **official tariff comparison** is linked where there is one
  (Austria, France, Italy, Spain, Portugal).
- **Have ready for switching** (v3.1.0): market location ID, meter number and
  last reading to copy — what the new supplier asks for.
- **Price increase** in the running contract (v3.1.0, Germany): a
  recommendation with the special right to terminate and an entry under “To
  do”; since v3.11.0 only for electricity and gas, with the rule by type of
  supply and a deadline on the day before the increase. When saving an
  electricity or gas contract, a note if the minimum term runs beyond 24 months
  (district heating: beyond ten years).
- **Advance payment clearly too high** (v3.11.0, Germany): a note with a letter
  if the instalment is more than 20% and at least 10 € above what the
  consumption of the last billing period and the current prices give, and the
  forecast agrees.
- **Your rights as a customer** (v3.11.0, Germany): the app checks bills,
  advance payments and price changes for what you are entitled to: bill came
  late, advance payment too high, special termination with a date, missing
  bonus, estimate despite your own reading, metering charge above the cap,
  deadline for a fee assessment. Every note names the norm with source and date,
  is a note, not legal advice, and offers a letter as PDF or text where it fits.
  See [Your rights as a customer](../verstehen/17-rechte.md),
  [Legal basis](../referenz/rechtsgrundlagen.md) and
  [Writing a letter](../anleitungen/brief-schreiben.md). Since v3.12.0 these notes
  come first within their urgency, and the contract card has **“Write a letter”**
  without a note too: a request to adjust the advance payment and a termination at
  the next possible date.
- **Contracts contradict each other** (v3.11.0): if a contract runs into a later
  one according to its entry, or probably carries the tariff of another utility,
  the app says so on the contract card, under “To do” and in the billing year,
  with “Set the end of … to …” and “Both are right”. See
  [Views](../referenz/ansichten.md#12-meters--contracts--incl-topology-f1006).

## Understand and look ahead

- **Explainers** (v3.2.0): “Where does my money go?”, “Energy flow in the
  house”, “Colder, or used more?” and “Contract at a glance” — animated
  pictures with your own figures, still with “Reduce motion”, with the
  statement as text — see
  [Setup and experience levels](einrichtung.md#4-explainers).
- **Heating degree days** from your own location against the heating limit
  (default 15 °C), plus a **heating model** with base load and **weather
  adjustment**: "used more, or was it just colder?" — every month against its
  expectation for that weather. If the heating model fits much better with a
  different heating limit, “To do” says so since v3.9.0, with the effect on
  balance and advance payment and a button to apply it; meters, tanks and meter
  groups can have a heating limit of their own.
- **Five models** for degree days against consumption: linear, polynomial,
  robust, segmented (with a break point from the data) and sigmoid, with an R²
  comparison.
- **Baseline date**: date a renovation on the meter — from there every
  evaluation starts afresh; the effect shows as a before/after figure per
  degree day, with a statement whether it is statistically supported. Since
  v3.1.0 also for electricity, water and PV over the same calendar months —
  e.g. “Plug-in solar in operation”.
- **Forecast** over up to 24 months with an **uncertainty band** (80 % of
  years), cost per month from the tariff then valid, running balance and
  what-if (temperature offset, price factor, since v3.1.0 a higher CO₂ price).
- **Anomalies** (months far from their expectation), **year-on-year**
  comparison month by month and the **water saving index** per person.
- **Efficiency** in kWh/m²·yr — classes A+ to H per the German GModG
  (formerly GEG), only for whole years — and next to it a **certificate-style figure** (weather-adjusted,
  building floor area; with the procedure currently in force: up to 2026 net,
  from 2027 gross calorific value under § 82 GModG).
- **Heat** (v3.1.0): the warmth that arrives in the home, as a utility of its
  own with heating model, weather adjustment and forecast; CO₂ as an
  approximation via the energy source of the heating. For hot-water meters the
  app calculates the **heat for the hot water** under HeizkostenV § 9 — see
  [Heat](../verstehen/15-waerme.md).
- **CO₂** with a source (BAFA, electricity mix per year from the German
  Environment Agency); for PV as avoided CO₂.
- **CO₂ price in fuel** (v3.1.0, Germany): how much BEHG price is contained in
  gas, heating oil and district heating — shown, not added; prices per year
  adjustable — see [CO₂ price in fuel](../verstehen/16-co2-preis.md).
- **PV**: feed-in as remuneration, generation, self-consumption,
  self-sufficiency and the savings from self-consumption; since v3.1.0
  **battery** (losses, efficiency, full cycles), **payback**, **plug-in solar**
  without a feed-in meter with assumed self-consumption, the § 51 EEG note and
  your own CO₂ avoidance factor — see [PV](../verstehen/12-pv.md).
- **Heat pump** (v3.1.0): seasonal performance factor from heat and
  electricity meters, per month and for the heating season, with field-test
  values for context — see [Heat](../verstehen/15-waerme.md#7-seasonal-performance-factor-of-the-heat-pump-v310).
- **Valuing flexibility** (v3.3.0, electricity): did shifting pay off?
  Consumption and wholesale price per quarter hour — from portal files, from
  Home Assistant and from SMARD — give per meter the share in cheap and
  negative quarter hours, your own wholesale price against the average
  (profile factor) and the advantage on the wholesale share; plus the value of
  shifting with the battery and the saving from § 14a module 3. Since v3.6.0
  the page also guides: a traffic light for cheap and expensive hours with the
  sun, “Your lever” in euros per appliance (car, heat pump, battery, washing
  machine and dishwasher), action sentences with time windows, a result card as
  an image and a page in the annual report. Control happens elsewhere — see
  [Valuing flexibility](../anleitungen/flexibilitaet.md).
- **Benchmark** (v3.1.0, a traffic light since v3.6.0): household electricity
  and heating per m² against your own reference values, e.g. from the German
  electricity or heating benchmarks, water per person against the benchmark —
  each line with a traffic light and one sentence; if a detail is missing, one
  link leads straight to the field.
- **Recommendations** from your own data (seven rule families, each hideable)
  and **reminders** for servicing, chimney sweep and calibration deadlines.
- **Calendar subscription** (since v3.1.0): reminders, cancellation deadlines,
  contract ends, end of the price guarantee, due readings and — when renting —
  the deadlines of the service charge statement and of the CO₂ refund in your
  own calendar, with
  advance warning for reminders and contracts — see
  [Subscribing to the calendar](../anleitungen/kalender.md).
- **Done with history** (v3.4.0): tick off notices — with date, note and
  receipt —, undo, and a history of who did what when. A follow-on contract
  without a gap, a due reading, a delivery or the service-charge statement
  clear their notice by themselves — see
  [Ticking off notices](../anleitungen/hinweise-erledigen.md).
- **Annual report** as a print view in the language of the device — print it
  or save it as a PDF, on the iPhone via Share → Print — and as a ready-made
  PDF file in the browser or as a download. Since v3.4.0 for readers without a
  technical background: at a glance with four status lights and the three most
  important tasks, what paid off, what needs doing (with priority, an amount
  from the household’s own data and a deadline), deadlines, money, one page per
  utility with charts, topic pages for solar power, heat pump, electric car,
  cheap hours and rented home, a short glossary; the monthly tables as an
  optional appendix. Via link also as a partial report or in another
  language — see [Reading the annual report](../anleitungen/jahresbericht-lesen.md).

## Use

- **Mac and iPhone**: navigation in seven areas along the users' questions,
  since v3.7.0 plus the inbox; on
  the iPhone a tab bar with "＋ Add", dialogs as sheets, 44 px touch targets,
  contrast per WCAG AA, installable as an app — see
  [Use on your phone](handy.md).
- **Help in the app**: first steps with ticks from your data, a glossary with
  44 terms and an ⓘ next to technical terms. Since v3.4.0 also the whole
  **handbook** (German and English) from your own server, matching the version
  and without internet access, with a table of contents and a language switch;
  the use cases as short texts in all seven languages, each with a jump to its
  section — see [Views → Help](../referenz/ansichten.md#handbook-in-the-app-v340).
- **Seven languages** (German, English, French, Italian, Spanish, Portuguese,
  Dutch), chosen per device, and **country profiles** for nine countries:
  currency, formats, time zone, weather location, heating limit, CO₂ factor,
  gas units and the terms on the country's bill — see
  [Country profiles](../verstehen/14-laenderprofile.md).
- **Light, dark or like the system** — one button cycles through them; the
  icon shows what applies (sun for light, moon for dark), a small “A” says that the app follows the
  system (v3.4.0).
- **Experience levels** (v3.2.0): Beginner, Experienced or Expert — the level
  decides what the interface shows, every level calculates everything. For
  beginners an overview with three answers; suggestions to move up when the
  household needs more (since v3.7.0 for instance with PV or a wallbox, at
  most once per reason) — see
  [Setup and experience levels](einrichtung.md#3-experience-levels) and, every
  feature on its own, [What can I do at each level?](../referenz/stufen.md).
- **Assistant “Set up my home”** (since v3.14.0): six stations (Language, My
  home, Look or set up, Data, Level, Done), then exactly the meters the
  household needs, for heating oil and pellets with a tank; at the third
  **“View a sample household”** or, small, **“Start empty”**. Later again via
  **“Set up again”**, which only adds; your values stay. The map with every
  question: [How to set up](so-richtest-du-ein.md).
- **“Getting started” list** (since v3.14.0) on the overview, in the help and
  as “Setup 3 of 7” in the home status at the top: basics, experienced, expert and ways to get
  your values in, each item with its status; it ticks itself off from the data.
  Plus a step-by-step guide for each case.
- **Sample households to look at,** your data stays untouched (the app saves
  the current state first, a bar says “not your data”, **“Leave”** goes back to
  before or to an empty household): five sample households — rented flat,
  owner-occupied flat with district heating, flat with plug-in solar, classic
  and modern house — next
  to the showcase with almost every utility — see
  [Setup and experience levels](einrichtung.md#2-the-sample-households).
- **Start over** (since v3.14.0): completely empty or keep meters and
  contracts, plus “Delete meter with its data”, always with a backup first —
  see [Start over](tutorial-neu-anfangen.md).

## Run

- **No database, no runtime dependencies**: PHP 8.4 or newer and plain JSON
  files; Chart.js and the fonts ship with the repository.
- **Docker** (amd64 and arm64, with PHP 8.6) or any web server with PHP — see
  [Installation](../betrieb/installation.md); templates for Synology, Unraid,
  CasaOS and Umbrel under [Docker operation](../betrieb/docker.md). Since
  v3.10.0 every image is signed, comes without Python and is checked for known
  vulnerabilities after every release.
- **Backup** as one JSON file (format 3.0), checked and previewed before it is
  applied; automatic backups before every import. Since v3.1.0 including the
  photos.
- **CSV export** for the monthly overview, readings, deliveries, periods
  (v3.1.0) and temperatures — as a spreadsheet in the default language for Excel and
  LibreOffice or in the frozen format 1 for scripts.
- **Optional sign-in** with a password or through a reverse proxy, API keys
  with read or manage rights and separate keys for the calendar subscription
  only — see
  [Security & network operation](../betrieb/sicherheit.md).
- **Users in the household** (v3.2.0): with sign-in, people of their own with
  name and password or reported by the proxy, the roles admin and member,
  level and language per person; since v3.9.0 people for “Responsible” also
  without sign-in (Household → Building) — see
  [Users in the household](../anleitungen/benutzer.md).
- **Diagnostics** under Settings → System and `GET /api/health` for the Docker
  health check and uptime monitors.
- **Open REST API** with a stability promise — see the
  [API reference](../referenz/api.md).

---

[← Compendium index](../README.md)
