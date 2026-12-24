# Getting started

**English** · [Deutsch](../../einstieg/erste-schritte.md)

[← Compendium index](../README.md)

From installing to the first analysis. **The app guides you with the “Getting started” list;** this page explains it
and leads to the **step-by-step** guides for each case. All names are those of the app.

---

## 0. Install and open

Energietracker runs at your place, without a cloud account and without a database. Fastest with Docker:

```bash
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v "$PWD/data:/data" \
  ghcr.io/bingerminger/energietracker:3
```

Then open **http://localhost:8080** in the browser. Other ways (Home Assistant OS, PHP server, Apache, nginx) are in
[Installation](../betrieb/installation.md) and [Docker](../betrieb/docker.md).

---

## 1. How to set up

When you open the app for the first time, the assistant starts by itself. **Six stations, one question per screen;**
the path bar at the top shows where you are, and below each choice one sentence says what it does. Explanations sit
behind **ⓘ**.

| Station | Question | What your answer does |
|---|---|---|
| **1. Language** | “Which language do you speak?” | applies at once; the country sets defaults. Small, below: **“Restore a backup”** |
| **2. My home** | “How do you live?”, “How do you heat, and what else do you have?” | decides which utilities you see; heating oil and pellets with a tank (size and stock optional) |
| **3. Look or set up** | “How would you like to start?” | **“Set up my home”** *(recommended)* or **“View a sample household”** that matches your answers; small **“Start empty”** |
| **4. Data** | “Do you already have data?”, “How do new values come in?” | once (backup, moving in, bills) and ongoing (by hand, Home Assistant, bills) |
| **5. Level** | “How much experience do you have?” | Beginner, Experienced or Expert, suggested from your answers |
| **6. Done** | “Ready to set up” | **“Set up”** creates exactly the meters your home needs |

**The whole map** with every answer, the branches and the home status: **[How to set up](so-richtest-du-ein.md)** (in
the app under Help → How to set up).

- **Interrupting:** **“Continue later”** keeps the answers on this device; next time the assistant asks “Continue at
  step …?”. **“Cancel”** saves nothing.
- **Only what you choose is created.** Up to v3.13 the first start created an empty meter each for gas, electricity,
  water, district heating and heat, even for utilities the home does not have. Since v3.14 these meters no longer exist.
- **Later:** **“Set up again”** (at the bottom of the “Getting started” list or under Settings → For you) asks once more
  and **only adds**; your values stay. Deleting and beginning from scratch is called **“Start over”** and is under
  Settings → **Data and backup**.
- **A home that is set up** never asks by itself again. What appears by itself is shown by the **home status** at the
  top ([Home status](so-richtest-du-ein.md#home-status)).

---

## 2. Step by step: your case

Each guide has a goal, the steps with the names of the app and the result you see afterwards.

| Your case | Guide | Time |
|---|---|---|
| **A house with electricity, water and pellets,** still empty | [Set up an empty house](tutorial-haus-einrichten.md) | 15 min |
| **Renting:** electricity with a contract, heating and water through the service charges | [Renting](tutorial-zur-miete.md) | 10 min |
| **Heat pump, solar and battery** | [Heat pump and solar up to the metering concept](tutorial-waermepumpe-pv.md) | 20 min |
| **Home Assistant** delivers the readings | [Home Assistant](tutorial-home-assistant.md) | 20 min |
| **Start over** or leave the sample household | [Start over](tutorial-neu-anfangen.md) | 5 min |

**More cases:** have supplier mail read instead of typing ([Household from
documents](../anleitungen/haushalt-aus-dokumenten.md)), meters and readings from another app
([Moving](../anleitungen/umzug.md)), district heating, shared flat, landlord and wallbox ([Use
cases](../anleitungen/anwendungsfaelle.md)). Which way suits your values, with or without Home Assistant and AI:
[Setup guide](wegweiser.md).

---

## 3. The “Getting started” list

**Where it is:**

- **On the overview** as a card until the basics are in place. **“Hide”** removes it on this device.
- **In the home status** at the top of the sidebar (on a phone in the top bar next to the logo) as **“Setup 3 of 7”**: how
  many basics are done. A click opens a card with the next step and **“Where am I?”**: the map [How to
  set up](so-richtest-du-ein.md) with **“You are here”**, and from there on to the whole list in the help. Once
  the basics are in place it says **“Set up”**; with the list hidden, only the number.
- **In the help** always, also when hidden and when everything is done.

**The groups:**

| Group | Items |
|---|---|
| **Basics** | “Utilities and meters”, per utility “First reading: …”, for heating oil and pellets “Tank and first delivery: …”, “Second reading” (then there is consumption; until the next reading is due it is *waiting*), per utility with contracts “Price or contract: …” |
| **Experienced** | “Location for weather and forecast”, with plug-in solar “Assume self-consumption” *(v3.14.0)*, “Billing year and advance payment”, “Reminders”, when renting “Tenancy” |
| **Expert** | “Metering concept”, “Connect Home Assistant and assign meters”, “Quarter-hour values”, “Connect AI” (experimental) |
| **Ways to get your values in** | voluntary: “Set up reading”, “File your first bill”, “Move from another app”; Home Assistant if you chose it as your way |
| **Back in service** | only after restoring a backup, for administrators, before all others: “Set up sign-ins again”, “New token for Home Assistant”, “New key for the AI”, “Check connections” |

**The item “Metering concept”** opens the assistant **“Set up
metering concept”** on the meters page of electricity.

**Connections** are not in the assistant but points in the list, each with its prerequisite: “People and sign-ins” and
“Notifications to Home Assistant” (Experienced), “Connect evcc” (Expert).

**Technology and connections** *(v3.15.0)*: the items “Connect Home Assistant and assign meters”, “Connect AI”,
“Connect evcc”, “Notifications to Home Assistant” and “People and sign-ins” follow the switch **“Show technology and
connections”**: when it is on, they stand open in the group of your level, with a note on where they belong; when it
is off, they stay in their group. They count as before
([Experience levels § 4](../referenz/stufen.md#4-technology-and-connections-v3150)).

**After restoring a backup** the list first shows administrators **“Back in service”**: what a backup deliberately leaves
out. **“Check connections”** appears only when a connection with its own page under “Connections” is set up: “reading
your mail”, “evcc” or “notifications”. **Just opening** the “Connections” page or one of its sub-pages ticks the item
off, “Done” works too. If you switch these connections off, the item disappears. **The weather location comes along
unchanged** and does not add an item. Once no item is open, the house is “Set up” again.

**The status of each item:** *done*, **“Next”** (at most one item, as a filled button), *open*, **“waiting”** (only
time is missing; counts as done), **“Cannot start yet”** with the reason (such as “Needs an electricity meter.”) and
*optional*. **A tick only comes from your data,** never by hand. Only the basics count for the home status.

**After the first reading:** if every utility has exactly one reading, “Second reading” is **waiting until the next
reading is due**: the basics are complete from the first day and stay complete. The reading is due as soon as more days
have passed since it than set under “Warn after” (default 45). The item names that day and offers your own reminder
under “Dates”. **From that day** “To do” reminds you to read the meter (“take a meter reading”), and the second reading
is “Next” in the list again. *(v3.15.0)* **It still counts as soon as the other basics are in place:** the home stays
“Set up” and does not fall back to “Setup n of m”. **Consumption right away** comes from the optional field **“Reading from your last bill”**
on “Meter readings”: it appears on every meter without a reading, its date must be before the new reading, and both are
saved together.

**Heating oil and pellets:** The app calculates a tank’s consumption between two known stocks at least 14 days apart. If
the tank starts today, a delivery before it does not count: “Tank and first delivery” is then **waiting** for the next
tank reading, at the earliest 14 days after the start, and already counts. **Consumption right away** comes with the
optional pair **“Stock on an earlier day”** (in the assistant and in the “New meter” dialog): the tank starts on that day
with that stock, the initial stock counts as today’s tank reading, and deliveries in between count.

**By level:** at the top a path bar shows the levels Basics, Experienced and Expert (done, now, coming); the group of
your level carries **“You are here”**; a new home without values for which nobody has chosen a level yet stands at the basics. Groups
above it are collapsed, not gone. What your home needs but your level
does not show yet (such as the metering concept with solar) appears as *recommended* in your group, with **“belongs to
Expert”**. Once your
group is done, the overview asks once **“Ready for more?”**; the level only changes when you click.

**Who sees what:** items only administrators can do (location, Home Assistant, AI, set up reading, moving) are hidden
from members. At the bottom of the list there are **“Set up again”** (members: “My settings”, language and level only)
and **“Start over”** or, while a sample household is loaded, **“Leave the sample household”**.
In a **new home** the list names no administrator path to a member: the first item shows where the utilities are and
says that a person with admin rights sets up the home with questions. The home status card says the same, without a
“Next” button, and the welcome shows neither that button nor a sample household.

---

## 4. Evaluate

As soon as there are two readings and a contract:

- **Overview:** as a beginner three answers (Is my advance enough? More or less than last year? What needs doing?),
  from “Experienced” on also tiles per utility.
- **Page of each utility:** monthly table with consumption, costs and balance, the contract and balance card with the
  expected bill.
- **Insights → Analysis:** consumption against heating degree days (heating signature), comparing five models.
- **Forecast:** consumption and costs for the next twelve months.
- **Tariff comparison:** “Should I switch?” with the forecast annual consumption that comparison portals ask for, and
  the offer as a shadow contract against the running one.

**Good to know:**

- **Meter replacement:** every meter is a chain of devices. On a replacement you enter the old final reading and the
  new initial reading; the consumption carries on without a gap.
- **Many old readings:** per meter as CSV (`datum;zaehlerstand;notiz;geschaetzt`), format in the meter view under “CSV
  import”; from another app via [moving](../anleitungen/umzug.md).
- **Weather:** heating analysis and forecast need the location; the app fetches the temperatures itself once a day
  (Connections → Weather data). Only the location rounded to about 1 km is sent.

---

## 5. Back up

Settings → **Data and backup** → Backup and restore → **Download backup**: a complete, portable state (format
3.0). In Docker your data lives in the mounted `data/` folder anyway. Before starting over, the sample household and
deleting a meter with its data, the app makes a backup itself
([Bring a backup back](tutorial-neu-anfangen.md#5-bring-a-backup-back)).

---

## Sample household and demo: three steps to your own home

1. **“Choose a sample household”:** five invented households, from the rented flat to the house with heat pump and
   solar ([The sample households](einrichtung.md#2-the-sample-households)).
2. **“Matching my home”:** answer “My home” first, then the sample household that matches it. In the assistant this is
   **“View a sample household”** at the station “Look or set up”.
3. **“Set up my home”:** your own home, always by someone who administers the installation.

- **In the app** all three work. While a sample household is loaded, a bar on every page says **“not your data”** and
  offers **“Leave”**; another one comes via the home status at the top (“Another sample household”).
- **Without installing anything:** the [public demo](https://bingerminger.github.io/energietracker/demo/) with steps 1
  and 2; nothing is saved there, and at the end it says how to install.

---

## What next?

- **Which way suits you, with or without Home Assistant and AI?** → [Setup guide](wegweiser.md)
- **Main and sub-meters, grouping meters?** → [Meter topology](../verstehen/13-meter-topologie.md)
- **Values automatically from Home Assistant?** → [Home Assistant](../anleitungen/home-assistant.md)
- **My case is more special (shared flat, PV, landlord)?** → [Use cases](../anleitungen/anwendungsfaelle.md)
- **How exactly does the forecast calculate?** → [Basics & methodology](../verstehen/00-overview.md)
- **Oil or pellets instead of gas?** → [Heating oil](../verstehen/05-heizoel.md) · [Pellets](../verstehen/06-pellets.md)

---

[← Compendium index](../README.md)
