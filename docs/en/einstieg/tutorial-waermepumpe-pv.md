# Step by step: heat pump and solar up to the metering concept

**English** · [Deutsch](../../einstieg/tutorial-waermepumpe-pv.md)

[← Getting started](erste-schritte.md) · [Compendium index](../README.md)

A house with a **heat pump, solar (PV) and a battery**. Here it matters **how the electricity meters are connected**:
only then are consumption, feed-in, self-consumption and the heat pump tariff right. This guide goes from the empty
household to the set-up **metering concept**. Every step has the same name as in the app.

> **Time:** about 20 minutes. **You need:** a look into the meter cabinet (which meters, what measures what), the
> contracts for household electricity, heat pump electricity and feed-in.

---

## Goal

- **Meters for electricity, PV feed-in and PV generation** from the assistant.
- **The metering concept:** the same meters as in your meter cabinet, with sub-meters, registers (HT/NT) and the
  matching contracts.
- **The “Getting started” list** then only shows the first readings and contracts.

## Steps

### 1. The assistant

The assistant leads through six stations ([How to set up](so-richtest-du-ein.md)). For this case:

1. **“Language”:** Next.
2. **“My home”:** “How do you live?” → **“Own house”**. Then under “Heating” **“Heat pump”** (runs on electricity),
   under “What else do you have?” **“Solar (PV)”** and **“Battery”**, with a wallbox also **“Electric car”**.
   Electricity stays on, because heat pump, solar and electric car run on electricity. Battery and electric car get
   **no meter of their own**; how they are connected is decided later in the metering concept. Tick water if you want
   to record it (this example leaves it out).
3. **“Look or set up”:** **“Set up my home”**. (Look first? Then the app shows the sample household that matches a
   heat pump and solar, and comes back here with your answers at “Data”.)
4. **“Data”:** **“No”**, then **“By hand”** (with Home Assistant: [Step by step: Home
   Assistant](tutorial-home-assistant.md)).
5. **“Level”:** **“Experienced”** is suggested, with the note that “Expert” pays off later. Keep it.
6. **“Done”:** **“Set up”**.

The app creates three meters: **electricity, PV feed-in and PV generation**. The home status at the top says **“Setup 1 of 7”**.

### 2. The “Metering concept” item

In the “Getting started” list the item **“Metering concept”** sits right in your group **“Experienced”**, marked as
*recommended* and with the note **“belongs to Expert”**; it counts in no group. Without an electricity meter it would
say **“Cannot start yet”** with “Needs an electricity meter.”; the assistant has already created one.

**Best now, before the first reading:** then each reading goes straight to the right meter.

### 3. Set up the metering concept

Click **“Metering concept”**. The assistant **“Set up metering concept”** has five steps:

1. **“What is connected to your electricity supply?”** Already prefilled from your answers under “Energy” (the step
   says so): “Solar system that feeds into the grid” and “Home battery”. The heat pump is shown as a **suggestion**: as
   a device with its own tariff, **“Heat pump with a heat pump tariff”**. If it has its own tariff with its own meter,
   click **“Yes, with its own tariff”**; if it runs through the house meter without a tariff of its own, click **“No,
   part of the household”**. Only then can you go on; nothing is created unasked. Then whether there are **two
   time-of-use rates (HT/NT)**.
2. **“How are the meters connected?”** “One meter for everything”, “Sub-meter behind” or “Cascade”, each with a
   diagram. Look into the meter cabinet or at the electrician’s plan; the names of metering concepts differ between
   grid operators.
3. **“Which meters are there?”** The meters from the assistant (electricity, PV feed-in, PV generation) are already
   **assigned** instead of being created twice; check the suggestions and change them if they do not fit. If the
   electricity meter has two rates, it becomes the HT register (1.8.1), NT (1.8.2) is added, both in one group. Only the
   meters that do not exist yet are created, such as the heat pump’s and the battery’s.
4. **“Which contracts are there?”** One contract per tariff, the feed-in tariff included.
5. **“What the assistant will create”:** the summary, then **“Create”**. The app saves a backup first.

Then the app reports: “Metering concept set up. Next: add the first reading for each meter.” Details and the cascade
example: [Cascade with heat pump, HT/NT and PV](../anleitungen/anwendungsfaelle.md#case-cascade).

### 4. First readings and contracts

Back in the list: **“First reading: …”** for each meter, “Second reading” and **“Price or contract: …”** as for the
[empty house](tutorial-haus-einrichten.md#4-first-reading-electricity-and-water). Contracts the metering concept has
already created are ticked.

## Result

- **Every meter in your meter cabinet** is in the app, with its role (household, heat pump, feed-in) and, with HT/NT,
  as a group with one contract.
- **The “Metering concept” item** is done; the solar and electricity pages show self-consumption, self-sufficiency and
  the heat pump’s seasonal performance factor once there are enough readings.
- **The household contract** only bills what the household really uses.

## What next?

- **“Quarter-hour values”** (“Expert” group): values per quarter hour show what shifting brings, for example with a
  battery or a dynamic tariff ([Flexibility](../anleitungen/flexibilitaet.md)).
- **Values automatically:** [Step by step: Home Assistant](tutorial-home-assistant.md).
- **What the meters mean:** [Meter topology](../verstehen/13-meter-topologie.md), [Solar](../verstehen/12-pv.md).

---

[← Getting started](erste-schritte.md) · [Compendium index](../README.md)
