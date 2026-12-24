# Setup and experience levels

**English** · [Deutsch](../../einstieg/einrichtung.md)

[← Compendium index](../README.md)

Since **v3.2.0** a new installation starts with a few questions instead of an
empty interface. Since **v3.14.0** they come in this order:
**Language → My home → Look or set up → Data → Level → Done**. Only what you
choose is created, and only at the end. The experience level decides how much
the interface shows — every level calculates everything. Explainers illustrate
the key figures with your own data.

---

## 1. The setup assistant

### When it appears

It appears by itself **only in a new home**: nothing set up yet, no meters and
values, no further accounts, no connections (Home Assistant, evcc, reading of
documents, notifications).

- **On the very first start** of a new installation — for instance in a fresh
  Docker container or in the Home Assistant app. It comes back each time you
  open the app until the home is set up; **“Cancel”** saves nothing.
- **Never in a home that is set up**, not after an update either, nor with the
  sample household or after restoring a backup. There the “Getting started”
  list leads ([Getting started](erste-schritte.md)), after a backup first
  **“Back in service”** (access, tokens, connections). Which state the home is
  in is shown by the **home status** at the top
  ([Home status](so-richtest-du-ein.md#home-status)).
- **From the settings:** For you → card “Experience level and setup” →
  **“Set up again”** ([Start it again](#start-it-again)). Members see
  **“My settings”** there: only their language and their level.
- **In the public demo**, as long as this browser has not chosen a sample
  household yet ([§ 5](#5-the-public-demo)).

### The steps

The map with every station, the branches and the home status is at
[How to set up](so-richtest-du-ein.md) (in the app: Help → How to set up, with
“You are here”). At the top there is a **path bar with six stations**: **“Language”**,
**“My home”**, **“Look or set up”**, **“Data”**, **“Level”**, **“Done”** —
done, now, coming (“Step 1 of 6 · Language”). One question per screen; below
each answer one sentence says what it does. The button names the next station
as in the path bar (“Next: My home”), within a station the next step (“Next:
Energy”). **“Back”** keeps every answer, **“Cancel”** saves nothing,
**“Continue later”** keeps the answers on this device (not on the server); the
next time the assistant asks “Continue at step n?”.

1. **“Language”** — In a new home a welcome stands above the question: what
   the app works out from your meter readings and that nothing is created
   until the end. **“Which language do you speak?”** One of the seven
   interface languages; a different choice applies at once, also to the page
   behind the assistant and the bar at the bottom. The assistant stays open. Below it the
   country, preselected from the browser (`de-AT` → Austria). Expandable: what
   applies, or what the country profile sets on a change — format of numbers,
   amounts and dates, currency, time zone, weather location, heating limit,
   CO₂ of electricity and the unit of the calorific value
   ([Country profiles](../verstehen/14-laenderprofile.md)). The format follows
   language *and* country, but only if the language is spoken in that country —
   English with Germany writes British (“1,234.5”, “31/12/2026”). Small below:
   **“Restore a backup”**.
2. **“My home”** — two questions:
   - **“How do you live?”**: renting, owner-occupied flat or own house. This
     sets the tenancy and the suggested level. *(v3.14.0)* “Set up” enters the
     **building type** “Flat” for an owner-occupied flat and “Single- or
     two-family house” for your own house, as long as none is stored under
     Household → Building; “renting” does not say whether flat or house and
     leaves it as it is.
   - **“Energy”**: the **heating as one question** (gas, heating oil, wood
     pellets, district heating, heat pump, heat with a heat meter, none of your
     own), plus electricity (preselected), water, solar, plug-in solar, battery,
     electric car. *(v3.14.0)* **“Plug-in solar”** only creates the PV generation
     meter, with the “plug-in solar” tick, no feed-in meter; solar and plug-in
     solar exclude each other ([PV §8](../verstehen/12-pv.md#8-plug-in-solar-v310)).
     For heating oil and wood pellets the **tank capacity and initial stock**
     show right away, both **optional**: leave both empty and you add the tank
     later; the “Getting started” list leads there. If only one is filled in,
     the error is at the other field; if the stock is larger than the tank
     (fields swapped), it is at the stock. *(v3.14.0)* Below, optionally,
     **“Stock on an earlier day”** with its day: the tank then starts on that
     day, the initial stock counts for today, and there is consumption right
     away ([Understanding heating oil](../verstehen/05-heizoel.md)). *(v3.14.0)* “Set up” also enters the
     heating under Household → Building as “Heat comes from” (heat pump as
     electricity) if nothing is there; “none of your own” does not say it. With
     heat from a heat meter the assistant asks right below, **optionally**,
     **“What produces the heat?”**: gas, heating oil, wood pellets, district
     heating, electricity or **“I don’t know”** (preselected, leaves everything
     as it is). The heating cost statement names the fuel; the answer goes into
     “Heat comes from” and gives your heat its CO₂. The question only appears
     while “Heat comes from” is empty.

   ![Step “Energy” with electricity, water and wood pellets with a tank](../../ui/screenshots/en/einrichtung-zaehler.png)

3. **“Look or set up”** — **“How would you like to start?”**:
   - **“Set up my home”** *(recommended)* — on to “Data”.
   - **“View a sample household”** *(administrators only)* — the household
     that matches “My home” is preselected, including the heating (with heating
     oil, wood pellets or district heating in a house the **Showcase**, which
     has a tank and district heating). *(v3.14.0)* Each sample household is
     named in the choice as in the bar and the home status (for example
     “Renting”), with a sentence below on what it shows. If no
     household shows both the type of home and the heating (renting or a flat
     with a heat pump, a flat or a house with heat from a heat meter), the
     sentence says **“comes closest to your answers”** instead of “matches your
     answers”. The others stay available
     ([§ 2](#2-the-sample-households)). Your answers are kept: **“Set up my home
     now”** in the dialog “Leave the sample household” continues at “Data”.
   - Small: **“Start empty”** — no further questions, no meters and **no
     utility switched on**; the assistant ends here. The “Getting started” list
     first takes you to choosing the utilities, the sidebar shows “Choose
     utilities” until then. (In the dialog “Leave the sample household”, “Start
     empty” means: the sample goes and the assistant starts from the beginning.)
4. **“Data”** — two questions:
   - **“Do you already have data?”** — no · yes, a backup of this app (then
     **“Restore a backup”**, no further step) · **“Move from another app”**
     *(administrators only)* · **“From documents”** (bills as PDF; below it,
     which documents help, and “Set up reading”). This is the **one-time** way
     (`setup_source`).
   - **“How do new values come in?”** (step “Values”) — **“By hand”** *(standard)* ·
     **“Home Assistant”** (preselected in the Home Assistant app) · **“Bills as
     they come”** · **“Decide later”**. This is the **continuous** way
     (`setup_way`). An AI (experimental) you connect later; the item then
     appears in the list. If unsure, open the quick choice in the
     [guide](wegweiser.md).
5. **“Level”** — last, suggested from “My home” and “Data”: Beginner,
   Experienced or Expert, each with a sentence on what it shows
   ([§ 3](#3-experience-levels)). Renting and in an owner-occupied flat
   “Beginner”, in your own house “Experienced”; with heat
   pump, solar and battery “Experienced” with the hint that “Expert” pays off
   later. If the home has meters, the level that is set stays preselected.
   *(v3.15.0)* Below it sits the switch **“Show technology and connections”**,
   preset by the level (off for Beginner, on from Experienced); it is only
   saved if you change it. With the **Home Assistant** way (step “Data”) it is on
   and saved that way, at every level; up to v3.14 this way suggested
   “Experienced” instead.
6. **“Done”** — the summary: household, level, the new meters, a tank for
   later and *(v3.14.0)* “Heat comes from: …” when “Set up” enters the heating
   or the answer to “What produces the heat?” there. Below it the notice of new
   versions.

Nothing is saved until **“Set up”**: first one meter per chosen utility without
a meter (heating oil and wood pellets with a tank when size and stock are
given), then the active utilities, the tenancy (Household → Building → “I
live”), both ways and the level. Afterwards it goes to the one-time way (move,
inbox), otherwise to the continuous one (Home Assistant) or to the overview.
Language and country only if you changed them:

- The **language** becomes the default language of the installation (annual
  report, CSV, new devices). If this device — or, with login, your person — has
  its own language, it follows.
- The **country** takes the same route as in the settings and applies the
  country profile. Only values that differ from the default are stored — the
  same rule as on the first start.

| Answer | Utilities |
|---|---|
| Electricity | Electricity |
| Water | Water |
| Heating gas, heating oil, wood pellets, district heating | the utility of the same name (heating oil and wood pellets with a tank) |
| Heating heat pump | Electricity (the heat pump runs on electricity; the metering concept sets up its own meter) |
| Heating heat (heat meter) | Heat |
| Solar | PV feed-in and PV generation |
| Battery, electric car | no utility of their own (electric car: electricity); connected in the metering concept |

Every way exists as a guide **step by step**, from the empty home to the first
consumption: [Getting started](erste-schritte.md#2-step-by-step-your-case).

### Start it again

Settings → For you → card “Experience level and setup” → **“Set up again”**,
and at the bottom of the “Getting started” list.
**“Set up again” deletes nothing;** deleting is called “Start over” and sits
under Data and backup ([Start over](tutorial-neu-anfangen.md)). If the home is
new, the assistant starts at “Language”. Otherwise first **“You already have
data”** with the count (such as “In the household: 3 meters, 120 readings, 2
contracts.”):

- **“Continue with your data”** — **completing**: five stations without “Look
  or set up” and without “Do you already have data?”, preselected with your
  answers. The assistant only adds: missing utilities and meters; **it switches
  nothing off**, the utilities that are on stay on (the step says which), your
  values stay. **“Energy” is prefilled with the utilities you chose**
  (utilities page, assistant) or, without a choice, those that have meters; the
  default gas, electricity, water alone ticks nothing. Before applying, “Done”
  names the consequences: people, appointments and connections stay as they
  are. The button at the end is **“Apply”**.
- **“Start over”** *(administrators only)* — opens the dialog under Data and
  backup: completely empty, or keep meters and contracts, with a backup first.
- **“Leave the sample household”** *(administrators only, when one is loaded)*
  — back to the state before, or empty.

With [users](../anleitungen/benutzer.md), whoever manages the installation sets
up the home; a member opens **“My settings”** with their own language and level.

---

## 2. The sample households

Six sample households are available — five for the common cases *(since v3.15.0
also the flat with plug-in solar)* and
the **showcase**, the previous demo household with almost every utility. All
of them are invented: names, suppliers and meter numbers are examples. The
location is Leipzig, the data cover three years and are carried forward to
today when you load them — readings, monthly values and temperatures with the
values of the same period one year earlier, reminders relative to today.

| Sample household | Utilities | What’s in it | Good for seeing |
|---|---|---|---|
| **Rented flat** (“Renting”) | Electricity, Heat, Water | 62 m², one person, central gas heating in the basement. Electricity on its own supply contract (billing year from October), with a switch of supplier and its final bill and a renewal that has been running on since the end of September 2026; heat as monthly values from the metering service’s consumption information (with previous month, same month last year and average user); cold and hot water meters; a tenancy with prepayments for heating and operating costs and two service charge statements including the landlord’s share of the CO₂ costs | the overview for beginners with “Does the prepayment cover it?”, heat without a contract of its own, [As a tenant](../anleitungen/mieter.md) |
| **Flat with district heating** | Electricity, District heating | 85 m², two people; district heating provides heating and hot water. Heat meter with monthly readings from the customer portal; its own district heating contract with unit, standing, capacity (6.5 kW) and metering charges and several price changes; the 2024 and 2025 annual bills are recorded (2025 not booked yet); electricity with two switches of supplier and their final bills, now open-ended with a minimum term and a price guarantee | district heating as a supply contract with a bill, [Check the annual bill](../anleitungen/jahresabrechnung.md), calibration deadline as a reminder |
| **Classic house** (“House with gas heating”) | Gas, Electricity, Water | Detached house, 140 m², four people, gas condensing boiler. Gas contract switched after a price comparison, with a price guarantee until June 2026, running on since; final bill and annual bill recorded as supplier bills and booked as special payments (electricity and water too); baseline date “Hydraulic balancing” in September 2024; water with a main meter and a garden meter as a sub-meter, drinking water, wastewater and rainwater, the water bill with a meter rental item; since v3.6.0 a granny flat with storage heaters: a dual-rate meter (HT/NT) as a meter group with one group contract and annual bills, the first one shorter (from the move-in); a garden house meter out of service with its history; a Home Assistant alias on the main electricity meter; reminders for servicing, chimney sweep and calibration | weather adjustment and baseline date, tariff switch, sub-meters, meter group with group contract |
| **Modern house** (“House with heat pump and PV”) | Electricity, PV feed-in, PV generation, Heat | Detached house, 150 m², four people. Household meter; heat pump with its own meter and a heat pump tariff with the reduced grid fee under § 14a EnWG (module 1), cancelled as of 30 Sep 2026, follow-up contract with a minimum term and a price guarantee; wallbox as a sub-meter of the household meter, with charging sessions from evcc; a dynamic tariff as an offer for comparison; 9.8 kWp PV on the east and west roof with feed-in remuneration; 10 kWh battery; heat meter of the heat pump | seasonal performance factor, energy flow and self-sufficiency, [Charging sessions from evcc](../anleitungen/evcc.md), [Charging record](../anleitungen/ladestrom-nachweis.md), dynamic tariff check |
| **Showcase** | Gas, Electricity, Water, District heating, Heating oil, Wood pellets, PV feed-in, PV generation | the previous demo household: a detached house with eight utilities — all except heat. Meter swap, baseline date, offers for comparison, tank ledger; since v3.9.0 a metering concept: a heat pump with its own HT/NT meter and a group contract behind the main electricity meter, whose contract bills only the remainder; details in [demo-data/README.md](../../../demo-data/README.md) | everything at once, for the “Expert” level |

### New in v3.5.0: who, when, what is still missing

Since v3.5.0 all sample households and the showcase also show:

- **“Done” history** with made-up people: reminders done by hand (some with a
  note), things done automatically with a reason (follow-up contract added,
  supplier bill recorded, reading after a gap, service charge statement), a
  hidden recommendation and an entry that was undone. Entries about reminders
  move with the reminders when loading; all others keep the date of their
  data.
- **Someone in charge of reminders:** one to three reminders carry a name.
- **Supplier bills:** recorded, compared with the app’s own calculation under
  “Check bill” and mostly booked as special payments — plus a recently ended
  billing period without a bill, for which the app expects a bill.
- **Contracts:** follow-up contracts without a gap and a contract that runs on
  or is open-ended with a minimum term and a price guarantee on the timeline.

| Sample household | People in the history | In charge of reminders | Bill expected |
|---|---|---|---|
| Rented flat | Lena | Lena | Electricity: annual bill of the renewal (period up to 30 Sep 2026) |
| Flat with district heating | Katrin, Mehmet | Katrin, Mehmet | District heating, always for 30 days |
| Classic house | Thomas, Sabine, Jonas, Lukas (deleted) | Thomas, Sabine, Jonas | Gas, always for 56 days — overdue |
| Modern house | Julia, Ben | Julia, Ben | Electricity: final bill of the heat pump tariff (cancelled as of 30 Sep 2026) |
| Showcase | Anna, Paul | Anna, Paul | Electricity, always for 21 days |

Since v3.6.0 these people are **created** in every household — with a
running number and a role, at least one admin per household; everyone in
charge of a reminder is one of them. In the classic house Lukas has been
deleted: he took care of cancelling the old gas contract, and the history
shows it under “Lukas (deleted)”
([Household members](../anleitungen/benutzer.md#deleting-people)).

Where it says “always for … days”, the app sets the billing anchor of this
utility relative to today when loading — like the reminders, so that the note
can be seen at any time. The two other notes belong to fixed periods and
appear as long as their end is at most 120 days ago (until the end of January
2027). The app does not carry bills forward when loading — except for the
utilities marked “always for … days”: there the annual bills move with the
billing anchor (the latest ends the day before the previous year’s anchor,
final bills stay), and the app recalculates their amounts. So the billing year
shows no in-between period, and “Check bill” still matches.

**Day film:** the modern house has quarter hours for all of 2025 and gets the
last two to three months up to yesterday when loading — grid import,
generation, feed-in, battery and wholesale price, consistent in every quarter
hour. The showcase deliberately has no quarter hours: it is meant to stay
small, and the day film needs a household with a battery and consumers — the
modern house is there for that.

### District heating or heat?

The sample households show the difference that the answers in the step “Energy”
also name:

- **District heating** has its own supply contract with a bill from the
  supplier — as in the owner-occupied flat
  ([District heating](../verstehen/04-fernwaerme.md)).
- **Heat** is only measured. It is paid through the rent (the rented flat), or
  it is the output of a heat pump (the modern house)
  ([Heat](../verstehen/15-waerme.md)).

### Viewing and leaving

**One choice, five ways to it:** “View a sample household” in the
assistant (station “Look or set up”), on the empty overview, under Settings → Data and backup → “Backup and
restore”, in Help under “Use cases” and via Settings → For you → “Set up again”
(with data, in small print under “You already have data”). Every way opens the
same choice in two steps — **“Sample household”** (five cards, each naming the
utilities the household brings) and **“Level”** (the household’s suggestion is
preselected). The last button is also “View a sample household”.

**Your data stays untouched:** the app first saves the current state as a
backup (“before sample household”) and remembers it. If there is data
already, it asks first; cancelling there saves nothing. The sample household
then takes the place of your meters, readings, contracts, reminders and
household settings. It brings its own utilities, and afterwards the app shows
exactly these; the choice says so beforehand. **Your experience level stays**,
and so do **language, country, currency, time zone and the unit of the
calorific value**. Location, heating limit and CO₂ factors come with the
sample household — it is in Leipzig.

**How you recognise it:** while it is loaded, a bar at the bottom of every
page says **“Sample household “…” · not your data”** with **“Leave”**
(collapsible; the home status at the top keeps saying **“Sample”** with the name
and brings the bar back). The public demo has no bar.
A **member** sees, instead of “Leave”, who can leave it; on a phone this sentence
is in the home status card, and the bar stays short.

**“Leave the sample household”** (bar, “Getting started” list, Data and
backup or “Set up again”) offers two ways:

- **“Back to before”** — everything as before the sample household, your data
  or an empty household; if the home was new before, the assistant starts again by itself.
- **“Start empty”** — an empty household without meters or values, the
  assistant starts from the beginning. *(v3.14.0)* If your own home with data
  lay under the sample, “This goes” names it with the backup it stays in
  (“before sample household” and the time, under Data and backup).

The sentence below the choice says where it goes afterwards, also with **“Set up
my home now”**: after “Start empty” and back to a state that was new, into the
assistant; back to a home that is set up with open basics, “Set up my home now”
opens the assistant to complete it (otherwise the overview); back to a home that
is fully set up, into the overview.

The app saves a backup before both. The message afterwards names the backup
that matters, with the reason and time as in the list under Data and backup,
and takes you there with a button: after “Start empty” with your own home the
backup of your home, otherwise the backup before. It does not clean up the state from before
the sample household while the sample household is loaded. With
[users](../anleitungen/benutzer.md), only someone who manages the installation
loads and leaves one. Step by step:
[Start over and leave the sample household](tutorial-neu-anfangen.md).

Via the API: `GET /api/demo/status` lists the available sample households
under `personas`, `POST /api/demo/import` with `{"persona": "mieterin",
"force": true}` loads one of them (`mieterin`, `etw-fernwaerme`,
`eigenheim-klassisch`, `eigenheim-modern`, `wohnung-balkonkraftwerk` *(v3.15.0)*, `showcase`). An unknown name ends
with “There is no sample household “…”.”
([API reference](../referenz/api.md)).

---

<a id="case-levels"></a>
## 3. Experience levels

Three levels: **Beginner**, **Experienced** and **Expert**. They decide
how much energy detail you see — not what the app calculates, and not how
technical you are. Since v3.7.0 three sentences decide: beginners want to know
what they use, what it costs and whether the advance payment is enough, and
let the app read the supplier’s mail. Experienced users compare and check.
Experts want to see all the energy detail and set it themselves. Anyone with
PV, a battery, a heat pump or a wallbox sees their pages at every level. Every
feature on its own, with three households to choose from:
**[What can I do at each level?](../referenz/stufen.md)**

**Technology and connections (v3.15.0):** Home Assistant, AI assistants,
keys, evcc, home network security, access and system do not depend on the
level but on the switch **“Show technology and connections”** (Settings →
Overview, card “Experience level and setup”). Without a choice of your own it
follows the level: off for Beginner, on from Experienced. If you are good with
IT but only want to see consumption, readings and costs, stay on Beginner and
turn the switch on ([§ 4 of the feature table](../referenz/stufen.md#4-technology-and-connections-v3150)).

| Area | Beginner | Experienced | Expert |
|---|---|---|---|
| Overview | three answers: Is my advance enough? More or less than last year? What needs doing? — with one explainer | plus tiles per utility and figures; the cards and “Explainers” under Analysis › Key figures | as Experienced |
| Meter readings | record, photo as a receipt | plus CSV import | plus time series from portals |
| Consumption per utility | monthly trend, balance, explainers — for PV, wallbox and heat pump too | plus previous year (since v3.15.0 a comparison year of your choice), weather-adjusted, table; since v3.7.0 seasonal performance factor, battery and payback, charging record | plus hot water heat and CO₂ price in the fuel |
| Contracts | unit price, standing charge, advance; since v3.7.0 the notice period and, for district heating, capacity and metering charge | plus price changes, bonuses, how cancellation takes effect, minimum term, special payments | plus groups and peak/off-peak, § 14a, monthly prices, district heating key figures |
| Tariff switch, check a bill | hidden — the recommendations point to them | yes | plus dynamic tariff check and wholesale prices |
| Tenancy (when renting) | “Does the prepayment cover it?” on the overview | the whole page, since v3.7.0 with “Sharing CO₂ costs” | as Experienced |
| Insights | forecast workshop with three sliders, flexibility with its result, annual report | plus analysis, weather data, more levers (since v3.7.0 also electric car and seasonal performance factor) | plus baseline date, models, budget |
| Meter structure | hidden | sub-meters, roles, since v3.7.0 PV system and heat pump electricity meter | plus groups, baseline dates, time series |
| Settings and connections | Overview, Region and language, Display and reminders, Data and backup; Household with meters, people, building and utilities; Reading mail and photos, Calendar | plus Weather data | plus Calculation; Access, System, Home Assistant, AI, Keys, evcc and home network follow the “Show technology and connections” switch |

### Hiding is not switching off

- The app **calculates everything at every level**. API, CSV export, backup,
  Home Assistant and the calendar subscription deliver the same, whatever the
  level.
- **Hidden fields stay in the form.** A contract you save as a beginner keeps
  its price changes and bonuses.
- **Hidden pages stay reachable.** A link to one — from the recommendations,
  from “To do” or a bookmark — opens the page with the note “This page belongs
  to the “…” level. It is open anyway.” and the button “Switch to “…””.
- **After an update** every existing installation is set to “Expert” —
  nothing disappears.

### Switching

- **Top bar**, next to light/dark: the “Experience level” selector. The level
  applies at once; navigation and view rebuild themselves.
- **Settings → For you → “Experience level and setup”**: the same selector,
  plus one line per level on what it shows.

**Who it applies to:** without sign-in the level applies to the whole
installation, on all devices. With [users in the
household](../anleitungen/benutzer.md) every person has their own, on all
their devices; anyone who has not chosen one sees the installation’s level. In
the public demo the browser remembers it. It is stored as the setting
`ui_level` or as a setting of the person
([Settings](../referenz/einstellungen.md)).

### The overview for beginners

Once there is consumption data, the overview at the “Beginner” level shows
three answers instead of all key figures:

- **“Is my advance enough?”** — per contract with advance payments “about …
  back”, “about … additional payment” or “about even”, with the date of the
  bill. Without a contract: “No contract with advance payments yet.” and the
  link “Add contract”.
- **“More or less than last year?”** — per utility the last twelve months
  against the same months a year earlier, once at least six months can be
  compared; within 2 % “about the same as last year”.
- **“What needs doing?”** — up to four items from “To do”, such as due
  readings, reminders and notice deadlines.
- When renting, also **“Does the prepayment cover it?”**, with a suitable
  prepayment per month when it gets tight.

Below, the explainer “Where does my money go?” explains the contract with the
highest advance. Readings go through “Add” at the top or in the tab bar.
The figures are the same as at the other levels.

### Suggestions to move up

If your household needs more than the level shows, the overview suggests the
next level: “Your household has more than this level shows. “…” shows it.”

| Level | Reason in the household | Suggestion |
|---|---|---|
| Beginner | since v3.7.0 a PV system or a meter with the role battery, heat pump or wallbox; sub-meters, several meters for one utility | Experienced |
| Experienced | since v3.7.0 quarter-hour values (up to v3.6 heat pump, battery or wallbox) | Expert |
| any level, technology off | *(v3.15.0)* values from Home Assistant (a meter with an alias); up to v3.14 a reason for “Experienced” | “Show technology and connections” |

“Switch to “…”” moves up with one click. Since v3.7.0 each reason appears
**at most once** per device and level: once you have seen it, it does not come
back, even without **“Don’t ask again”**. If a new reason appears, only that one
shows. The suggestion never blocks anything.

---

## 4. Explainers

Four pictures, each answering one question — with your figures:

| Explainer | What it shows | Appears when … |
|---|---|---|
| **“Where does my money go?”** | advance payments against cost up to the bill, the cost split into consumption, standing charge and “still estimated”; the result as a credit or an additional payment | there is a running contract with advance payments (not for the feed-in) |
| **“Energy flow in the house”** | solar, grid, battery, house and the consumers heat pump, wallbox and other for a year or a month: produced, fed in, drawn, charged and discharged, self-sufficiency; buttons highlight the flows of a node (since v3.4.0) | PV generation is recorded; battery and consumers show with the meters of those roles |
| **“Colder, or used more?”** | consumption and heating degree days against the same months a year earlier, plus the weather-adjusted result: “you really used less”, “you really used more — not just the weather” or “about the same — the difference is the weather” (threshold ±2 %) | a heating energy (gas, district heating, heating oil, wood pellets, heat) has weather-adjusted months — only whole months with an adjusted value from the last twelve count, at least six with a previous year |
| **“Contract at a glance”** | start, today, “Cancel by” or “cancel any time”, end or earliest end, minimum term, price guarantee, price increase and next contract on a timeline around today | there is a running contract |

**Where they appear:**

- **Consumption view of a utility**, at every level: the card “Explainers”
  with all that fit this utility.
- **Analysis › Key figures, from the Experienced level** (since v3.12.0, before that on the overview): the “Explainers” section — money and timeline for
  the contract with the highest advance, the energy flow of the previous year
  and “Colder, or used more?” for the heating.
- **Overview, Beginner level:** one explainer, “Where does my money go?”.

**Motion:** bars grow and flows run as soon as a picture comes into view. If
“Reduce motion” is on for the device, the finished picture shows straight
away; the same when printing. Each picture’s statement is written below it as
text — the graphic itself is hidden from screen readers, the text is not.
Colours follow light/dark and the colour of the utility. The pictures are SVG
with CSS animation, without a library.

---

## 5. The public demo

Without installing anything: [bingerminger.github.io/energietracker](https://bingerminger.github.io/energietracker/demo/).
On the first visit the start screen opens with the language and two ways:
**“Choose a sample household”** (then with two steps — “Sample household” and
“Level”) or **“Matching my home”** (first “My home”, then the sample household
that matches it, and the level). At the end it says how to install the app
yourself. The demo then shows the chosen sample household; “Later” shows the
showcase. *(v3.14.0)* In the demo “My home” creates nothing: the answers only
choose the sample household, so the question “What produces the heat?”, the tank
fields for heating oil and wood pellets (“Tank capacity”, “Initial stock”) and the
sentence “At the end we create” are not shown there. With “Another sample
household” the loaded one is marked (“loaded”), none is preselected.

- **Language:** applies per device, like the language choice in the notice
  bar. The **country** in the demo is that of the sample household (Germany)
  and cannot be changed — the demo has no server that could store it.
- **The browser remembers** the language, the sample household and the level.
  Nothing else is saved in the demo.
- **Change it:** Settings → For you → “Set up again”.
- **Link directly:** `?persona=` with the name of the sample household, for
  example
  [`…/energietracker/?persona=eigenheim-modern`](https://bingerminger.github.io/energietracker/demo/?persona=eigenheim-modern).

---

[← Compendium index](../README.md)
