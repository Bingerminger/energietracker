# What can I do at each level?

**English** · [Deutsch](../../referenz/stufen.md)

[← Compendium index](../README.md)

The experience level decides **how much energy detail** the interface shows:
**Beginner**, **Experienced** or **Expert**. It does not say how technical
you are: since **v3.15.0** connections and technology (Home Assistant, AI,
keys, access, system) come with a switch of their own
([§ 4](#4-technology-and-connections-v3150)). This page says what you can do
at each level and helps you choose. How to switch and who has which level is
in [Setup and experience levels](../einstieg/einrichtung.md#3-experience-levels).

Since **v3.7.0** the assignment has been thought through again. Three
sentences decide:

| Level | The sentence behind it |
|---|---|
| Beginner | “I want to know what I use, what it costs and whether the advance payment is enough. The app should read the supplier’s mail for me.” |
| Experienced | “I want to compare and check.” |
| Expert | “I want to see all the energy detail and set it myself.” (up to v3.14: “… see and connect everything”) |

The **household** decides which pages you need, not the level. Anyone with PV,
a battery, a heat pump or a wallbox sees their pages as a beginner too, just
with simple content. A house with gas, PV and a wallbox needs more pages than a
rented flat with electricity, but not more expertise.

**What the level does not change:**

- The app **calculates everything at every level**. API, CSV export, backup,
  Home Assistant and the calendar feed deliver the same.
- **Hidden things stay reachable.** A link or a bookmark opens the page with
  the note “This page belongs to the “…” level. It is open anyway.”
- **Hidden fields stay in the form.** A contract you save as a beginner keeps
  its bonuses and price changes.
- **After an update** an existing installation is set to “Expert”.
- With [users in the household](../anleitungen/benutzer.md) **every person has
  their own level** and their own “Show technology and connections” switch.

---

## 1. Which level suits me?

**Tenant, electricity only.** The “Beginner” level is enough. The overview answers
“Will I get money back?”, “More or less than last year?” and “What needs
doing?”. She enters the reading under Meter readings and drops the annual bill
and a price change into the inbox. With the forecast workshop she plays
through what a cold winter or another tariff costs. To recalculate the annual
bill or check a switch, she moves to “Experienced”.

**Flat with district heating.** “Beginner” is enough for everyday use. Since
v3.7.0 the contract shows the capacity charge, the metering charge and the
connected load there already; they are on every district heating bill. The
consumption view explains with “Colder, or used more?” whether the winter
or your own heating makes the difference. “Experienced” is worth it for
“Check a bill” and the monthly table with weather-adjusted values.

**House with gas, PV and a wallbox.** “Beginner” shows all utilities, the PV
with the explainer “Energy flow in the house”, the wallbox as a meter of its
own and, on the Flexibility page, the result with “Your lever”. Because the
household has PV and a wallbox, the app suggests “Experienced” once (§ 3).
Experienced adds the energy flow per month, battery and payback, the charging
record, “Tariff switch” for gas and electricity and the meter structure; with
“Technology and connections” the charging sessions from evcc come along. This
household needs the “Expert” level only with quarter-hour values, for instance
from Home Assistant or the grid operator’s portal: then Flexibility
recalculates per meter.

**Good with IT, new to energy.** If you only want to see consumption, readings
and costs, but report values automatically from Home Assistant and check under
System whether the web server is set up right, stay on “Beginner” and switch
on “Show technology and connections” ([§ 4](#4-technology-and-connections-v3150)).
Tariffs, analyses and calculation parameters do not come with it.

---

## 2. Features by task

✓ means: the level shows it. – means: hidden, but reachable by link. The
columns run from left to right: what beginners see, every higher level sees
too. A test checks every row against the code; since v3.13.0 every row carries
an anchor for it.

### Enter

| Feature | Beginner | Experienced | Expert | What for |
|---|---|---|---|---|
| <a id="level-readings-entry"></a>**Meter readings** — all meters in one go, photo as a receipt, queued when offline | ✓ | ✓ | ✓ | enter the reading; with text recognition set up, the photo suggests it |
| <a id="level-contracts-overview"></a><a id="level-contracts"></a>**Contracts & payments** — supplier, term, unit price and standing charge, advance payment | ✓ | ✓ | ✓ | what it costs, whether the advance payment is enough |
| <a id="level-contracts-past"></a>**Past contracts** — ended and replaced contracts with term, prices, balance and bill *(v3.12.0)* | ✓ | ✓ | ✓ | what a contract came to in the end |
| <a id="level-el-notice"></a>Contract: **notice period** | ✓ | ✓ | ✓ | *for everyone since v3.7.0:* it creates “Cancel by …” in the to-dos |
| <a id="level-el-fw-prices"></a>District heating: **capacity charge, metering charge, connected load** | ✓ | ✓ | ✓ | *for everyone since v3.7.0:* they are on every district heating bill |
| <a id="level-el-contract-terms"></a>Contract: price guaranteed until, “Cancellation takes effect”, minimum term, “Renews unless cancelled” | – | ✓ | ✓ | plan a switch |
| <a id="level-el-price-changes"></a>Contract: more price rows (“+ Row”), bonuses, special payments | – | ✓ | ✓ | reflect price changes and refunds exactly |
| <a id="level-el-contract-expert"></a>Contract: district heating key figures (CO₂, primary energy), prices per meter of a group, § 14a module 1, module 2 (mark, v3.15.0) and module 3, credit notes from the direct marketer, “Import monthly prices”, counts per contract | – | – | ✓ | special cases of tariff and grid fee |
| <a id="level-el-billing-only"></a>Reading: **“Only for the bill”** and **“Reading is correct”** in the edit dialog *(v3.9.0)* | ✓ | ✓ | ✓ | a reading the supplier billed with that skews the months |
| <a id="level-el-advance-rhythm"></a>Contract: **advance payments with a rhythm** (every 2 or 3 months, due dates from the bill) *(v3.9.0)* | ✓ | ✓ | ✓ | as the supplier collects them; balance and suggestion count per due date |
| <a id="level-household"></a><a id="level-household-meters"></a>Household → **Meters** — all meters in one place: sub-meters, roles, devices and meter swaps, CSV import of readings; since v3.9.0 register (OBIS) and heating limit per meter | ✓ | ✓ | ✓ | manage the meters of a utility (button “Meters” at the top of the consumption view) |
| <a id="level-el-concept"></a>Assistant **“Set up metering concept”** — meters, registers, sub-meters and contracts from the layout *(v3.9.0)* | ✓ | ✓ | ✓ | through Household → Utilities, Household → Meters and the setup assistant |
| <a id="level-el-meter-plant"></a>Meter: **PV system** (investment, commissioning, battery, plug-in solar), **heat pump electricity meter** | – | ✓ | ✓ | *from Experienced since v3.7.0:* the basis for payback and seasonal performance factor |
| <a id="level-el-meter-expert"></a>Meter: meter group, baseline dates, “Import time series” | – | – | ✓ | group contract, calculating from a renovation, quarter hours from portals |

### Understand

| Feature | Beginner | Experienced | Expert | What for |
|---|---|---|---|---|
| <a id="level-dashboard"></a>**Overview** | three answers | all key figures | all key figures | Money back? More than last year? What needs doing? When renting also “Does the prepayment cover it?” |
| <a id="level-utility"></a>**Consumption per utility** — key figures, monthly trend, balance, explainers; tank and deliveries for heating oil and pellets | ✓ | ✓ | ✓ | PV, wallbox and heat pump have their page at every level too |
| <a id="level-el-utility-advanced"></a>Consumption: monthly table, “Measured”/“Weather-adjusted”, *since v3.15.0* “Compare with” on the monthly chart, CO₂ tile, PV energy flow per month | – | ✓ | ✓ | compare months, take the weather out |
| <a id="level-el-pv-extras"></a>PV generation: **battery** and **payback** | – | ✓ | ✓ | *from Experienced since v3.7.0:* has the system paid off, what does the battery lose? |
| <a id="level-el-heat-pump"></a>The **“Heat pump”** card with seasonal performance factor | – | ✓ | ✓ | *from Experienced since v3.7.0:* how efficiently the heat pump works |
| <a id="level-el-utility-expert"></a>Consumption: hot water heat, CO₂ price in the fuel | – | – | ✓ | figures behind the cost |
| <a id="level-todo"></a>**To do** — Open: deadlines, recommendations, rights, mail, for admins the AI proposals *(v3.12.0)* | ✓ | ✓ | ✓ | everything waiting for you |
| <a id="level-el-heat-limit"></a>“To do”: **adjust the heating limit** with “Apply (this meter only)” and “Not now”, also on the balance card, forecast and workshop *(v3.9.0)* | ✓ | ✓ | ✓ | whether the advance is enough depends on the heating limit |
| <a id="level-el-reading-check"></a>“To do”: **check a reading**, duplicate readings, note on the baseline date *(v3.9.0)* | ✓ | ✓ | ✓ | otherwise a mistyped reading silently skews the months |
| <a id="level-report"></a><a id="level-report-print"></a>**Annual report** — also as a PDF and for printing | ✓ | ✓ | ✓ | the year on one page |
| <a id="level-figures"></a>**Key figures** — efficiency, comparison, tanks, electricity balance, explainers *(v3.12.0, until then on the overview)* | – | ✓ | ✓ | where the household stands |
| <a id="level-analysis"></a>**Analysis** — heating signature, years compared | – | ✓ | ✓ | consumption and temperature side by side |
| <a id="level-el-baseline"></a>Analysis: baseline and “Effect of the measure” | – | – | ✓ | before and after a renovation |
| <a id="level-temperatures"></a>**Weather data** — location, sync, CSV | – | ✓ | ✓ | the basis of the weather adjustment |
| <a id="level-help"></a><a id="level-help-doc"></a><a id="level-help-setups"></a><a id="level-help-map"></a><a id="level-help-functions"></a>**Help**, glossary, handbook, setup guide, “How to set up” and “What Energietracker can do” *(v3.14.0)* | ✓ | ✓ | ✓ | terms and guides |

### Check and compare

| Feature | Beginner | Experienced | Expert | What for |
|---|---|---|---|---|
| <a id="level-tariffs"></a>**Tariff switch** — offers, switch date, break-even | – | ✓ | ✓ | is another tariff worth it? The recommendations point beginners there too |
| <a id="level-el-dyn-tariff"></a>Tariff switch: **“Is a dynamic tariff worth it?”** and the tick “Dynamic tariff” *(v3.15.0, before only Expert)* | – | ✓ | ✓ | your dynamic offer against your bill, as a range |
| <a id="level-el-market"></a>Tariff switch: “Wholesale electricity prices” (monthly averages, file) | – | – | ✓ | maintain wholesale prices by hand |
| <a id="level-bill-check"></a>**Check a bill** | – | ✓ | ✓ | recalculate and book the annual bill |
| <a id="level-el-bill-check-link"></a>Consumption: the “Check a bill” card | – | ✓ | ✓ | the way there from the consumption view |
| <a id="level-tenancy"></a>**Tenancy** — prepayment, service charge statements, deadlines | – | ✓ | ✓ | beginners see “Does the prepayment cover it?” on the overview |
| <a id="level-el-co2-split"></a>Tenancy: **“Sharing CO₂ costs”** | – | ✓ | ✓ | *with the page since v3.7.0:* check the landlord’s share |
| <a id="level-el-ev-report"></a>Wallbox: **“Charging record (company car)”** | – | ✓ | ✓ | *from Experienced since v3.7.0:* document the charging power |

### Plan

| Feature | Beginner | Experienced | Expert | What for |
|---|---|---|---|---|
| <a id="level-forecast"></a>**Forecast workshop** — the house in three stages (today, save now, invest), report as PDF; the workshop’s “Expert” switch shows all levers and values, at every level of the app *since v3.15.0* | ✓ | ✓ | ✓ | what if … |
| <a id="level-el-fc-classic"></a>Forecast (expanded): model, CO₂ price scenario | – | – | ✓ | calculation parameters |
| <a id="level-flexibility"></a>**Flexibility** — result, action sentences, typical day; “Your lever” on the overview | ✓ | ✓ | ✓ | when electricity is cheap |
| <a id="level-el-flex-advanced"></a>Flexibility: the week, best time windows, “Using solar power at home”, “Your lever” per device | – | ✓ | ✓ | plan shifting |
| <a id="level-el-flex-expert"></a>Flexibility: recalculation per meter, battery, § 14a module 3, quarter-hour series | – | – | ✓ | recalculate with quarter-hour values |

### Mail from the supplier

| Feature | Beginner | Experienced | Expert | What for |
|---|---|---|---|---|
| <a id="level-inbox"></a>**Inbox** — drop a PDF, have it read, check every value against its source passage, apply it; enter by hand next to the document | ✓ | ✓ | ✓ | the app reads the supplier’s mail |
| <a id="level-inbox-draft"></a>Draft from documents — set up the household from many documents at once *(v3.7.0)* | ✓ | ✓ | ✓ | first set-up without typing |
| <a id="level-documents"></a>Documents — all documents with search and filters *(v3.15.0)* | ✓ | ✓ | ✓ | everyone can find their own papers |
| <a id="level-el-dossier"></a>File per contract and meter — all documents in date order *(v3.7.0)* | ✓ | ✓ | ✓ | just a list of the documents |
| <a id="level-el-reading-setup"></a>Setting up reading — the “Reading” card (local or cloud) under Connections → Reading mail and photos | ✓ | ✓ | ✓ | *from Beginner since v3.12.0:* set up once, usually by the person who manages the installation; the inbox and the set-up assistant open the same card as a dialog |
| <a id="level-el-channels"></a>Shortcut “Share → Energietracker”, watched folder *(v3.7.0)* | ✓ | ✓ | ✓ | input channels; the note is in the inbox and under Connections → Reading mail and photos |

### Household and people

| Feature | Beginner | Experienced | Expert | What for |
|---|---|---|---|---|
| <a id="level-reminders"></a>**To do → Dates** — with assignees, as a calendar subscription | ✓ | ✓ | ✓ | miss nothing |
| <a id="level-activity"></a><a id="level-activity-ai"></a>**To do → History** — who did what and when; for admins the AI access *(from Beginner since v3.12.0)* | ✓ | ✓ | ✓ | look up and undo |
| <a id="level-settings-general"></a>Settings → **Overview** — search, level, your own language, appearance, your own account | ✓ | ✓ | ✓ | |
| <a id="level-settings-region"></a>Settings → **Region and language** — default language, country, currency, time zone | ✓ | ✓ | ✓ | |
| <a id="level-settings-display"></a>Settings → **Display and reminders** — note about new versions, support, environment | ✓ | ✓ | ✓ | |
| <a id="level-el-settings-display"></a>Display and reminders: display, reminders | – | ✓ | ✓ | periods and lead time of the reminders |
| <a id="level-household-people"></a>Household → **People** — names for “Responsible” | ✓ | ✓ | ✓ | |
| <a id="level-household-building"></a>Household → **Building** — living area, building, tenure, heating and hot water | ✓ | ✓ | ✓ | |
| <a id="level-el-settings-household"></a>Building: own reference values, water reference values | – | ✓ | ✓ | placing your figures with your own numbers |
| <a id="level-household-utilities"></a>Household → **Utilities** — active utilities, metering concept, billing dates | ✓ | ✓ | ✓ | |
| <a id="level-el-settings-utilities"></a>Utilities: physical constants, energy sources (delivery), own flexibility values, photovoltaics, counting advance payments | – | ✓ | ✓ | photovoltaics *from Experienced since v3.7.0*, counting advance payments *new in v3.13.0* |
| <a id="level-el-settings-co2"></a>Calculation: CO₂ emission factors | – | – | ✓ | calculation parameters |
| <a id="level-el-people"></a>**People in the household**: add, rename, delete (Household → People), also without sign-in *(v3.9.0)* | ✓ | ✓ | ✓ | names for “Responsible” on reminders, meters and contracts |

### Connect

| Feature | Beginner | Experienced | Expert | What for |
|---|---|---|---|---|
| <a id="level-settings-data"></a>Settings → **Data and backup** — export, backup, restore, sample data; attachments with “Technology and connections” (§ 4) | ✓ | ✓ | ✓ | your data is yours |
| <a id="level-connections"></a>**Connections** — the list is there at every level, what lies above it opens with “Show more connections” *(v3.12.0)* | ✓ | ✓ | ✓ | what talks to the app; Home Assistant, AI, keys, evcc and home network follow the switch (§ 4) |
| <a id="level-connections-reading"></a><a id="level-connections-calendar"></a>Connections → **Reading mail and photos**, **Calendar** | ✓ | ✓ | ✓ | reading from Beginner, calendar subscription |
| <a id="level-settings-calculation"></a>Settings → **Calculation** — calculation parameters, CO₂ factors, CO₂ price, corrected default values | – | – | ✓ | how it calculates |

---

## 3. The app suggests

If your household needs more than the level shows, the overview suggests the
next level: “Your household has more than this level shows. “…” shows it.”
The reason is shown below it.

| Level | Reason | Suggestion | What it adds |
|---|---|---|---|
| Beginner | PV system, battery, heat pump or wallbox | Experienced | energy flow per month, battery and payback, seasonal performance factor, charging record |
| Beginner | sub-meters, several meters for one utility | Experienced | meter structure |
| Experienced | quarter-hour values | Expert | recalculation per meter, battery and § 14a module 3 in Flexibility, quarter-hour series |
| any level, technology off | values from Home Assistant | “Show technology and connections” *(v3.15.0)* | the connection to Home Assistant (up to v3.14 this reason suggested “Experienced”) |

- **At most once per reason.** Once you have seen a reason, it does not come
  back on this device at this level — whether you switch, choose “Don’t ask
  again” or just move on. If a new reason appears (a wallbox, say), only that
  one shows.
- **“Switch to “…””** moves up with one click. The suggestion blocks nothing.
- The **“Set up my home”** assistant suggests the level from the answer to
  “How do you live?”, in the “Level” step
  ([Setup](../einstieg/einrichtung.md#the-steps)).

---

## 4. Technology and connections *(v3.15.0)*

Whether you see connections and technology does not depend on the level but on
the switch **“Show technology and connections”**: in Settings → Overview, card
“Experience level and setup”, and in the setup assistant at the “Level” step.
It applies like the level: without sign-in to the installation, with sign-in
to each person.

- **Without a choice of your own it follows the level:** off for “Beginner”,
  on from “Experienced”. Nothing is saved until you tick or untick the box; an
  existing installation changes nothing. If you had chosen “Experienced”, you
  also see keys, evcc, home network, access and system since v3.15.0 and can
  hide them with the box.
- **Hidden, not switched off:** connections that are set up keep running, a
  link opens the page with the note “This page belongs to “Technology and
  connections”. It is open anyway.” and the button “Show technology and
  connections”.
- **Roles stay:** keys, AI and access are still for administrators only.

A test checks every row against the code.

| Feature | Up to v3.14 from | What for |
|---|---|---|
| <a id="tech-connections-homeassistant"></a>Connections → **Home Assistant** — token, assign meters, notifications, templates | Experienced | meter readings automatically |
| <a id="tech-connections-ai"></a>Connections → **AI assistants** — status, keys, templates per program; admins only | Experienced | your AI asks, you confirm |
| <a id="tech-connections-keys"></a><a id="tech-connections-evcc"></a><a id="tech-connections-homenet"></a>Connections → **Keys**, **evcc**, **Home network security** | Expert | access from outside, wallbox, your own certificates |
| <a id="tech-settings-access"></a>Settings → **Access and security** — sign-in, users and roles, embedding, host names, security check | Expert | who may do what |
| <a id="tech-el-users"></a>Accounts and roles (Settings → Access and security → “Users and roles”) | Expert | who signs in and which role applies; depends on sign-in |
| <a id="tech-settings-system"></a>Settings → **System** — version, diagnostics, support | Expert | operation, for instance whether the web server is set up right |
| <a id="tech-el-evcc"></a>Wallbox: **“Charging sessions from evcc”** | Experienced | upload or fetch charging sessions |
| <a id="tech-el-meter-stale-alert"></a>Meter: **note when the reading stands still** (reading from Home Assistant) | Experienced | on or off per meter. Without the switch the role’s default applies (off for feed-in, battery, EV charger and garden) |
| <a id="tech-el-attachments"></a>Data and backup: **attachments** (storage limit) | Expert | how much room attachments have on the server |

Calculation parameters stay with “Expert”, the weather data with
“Experienced”: they decide how the app calculates, not what it is connected to.

---

[← Compendium index](../README.md)
