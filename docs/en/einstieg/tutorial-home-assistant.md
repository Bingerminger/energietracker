# Step by step: Home Assistant

**English** · [Deutsch](../../einstieg/tutorial-home-assistant.md)

[← Getting started](erste-schritte.md) · [Compendium index](../README.md)

**Home Assistant measures, Energietracker does the billing.** Here you set up a household so that the meter readings
come **by themselves** from Home Assistant: set up the household, connect, assign each meter its sensor. Every step has
the same name as in the app; the full guide with all templates is under [Home Assistant](../anleitungen/home-assistant.md).

> **Time:** about 20 minutes. **You need:** Home Assistant with one sensor per meter that counts the **meter
> reading** (not the power), such as `sensor.stromzaehler_haus`, and access to `configuration.yaml`.

---

## Goal

- **One meter per utility,** created by the assistant.
- **Every meter has its alias:** Home Assistant sends the readings where they belong.
- **The item “Connect Home Assistant and assign meters”** in the “Getting started” list is done.

## Steps

### 1. Installing

As an **app in Home Assistant OS** with an entry in the sidebar
([As an app in Home Assistant OS](../anleitungen/home-assistant.md#as-an-app-in-home-assistant-os)) or as a
[Docker container](../betrieb/docker.md) of its own. Whoever opens the app first manages the installation.

### 2. Set up my home

The assistant leads through six stations ([How to set up](so-richtest-du-ein.md)). “Language” and “My home” as at your
home, at “Look or set up” **“Set up my home”**. At the station **“Data”**:

- “Do you already have data?” → **“No”** (or your Home Assistant history: **“Move from another app”**,
  [Moving in](../anleitungen/umzug.md));
- “How do new values come in?” → **“Home Assistant”**: Home Assistant sends the readings itself. In the Home Assistant
  app it is already preselected. At the “Beginner” level the step says from which level the app shows the Home
  Assistant page in the navigation; you can open it anyway.

Then “Level” and at the station “Done” **“Set up”**.

The app opens **Connections → Home Assistant**. In the “Getting started” list the item **“Connect Home Assistant and
assign meters”** now sits under **“Ways to get your values in”**, marked as *recommended*.

### 3. Connect: generate a token

Tab **“Connect”** → **“Generate token”**. The token is shown **only once**: copy it and keep it in Home Assistant’s
`secrets.yaml`. With sign-in switched on it is required
([Step 1](../anleitungen/home-assistant.md#step-1--generate-an-api-token)).

### 4. Assign meters

Tab **“Assign meters”**: enter an **alias** per meter, most simply the name of the sensor without `sensor.`, such as
`stromzaehler_haus`, and save. Home Assistant then addresses the meters by this name instead of the internal ID
([Step 2](../anleitungen/home-assistant.md#step-2--assign-meter-aliases)).

### 5. Enter the templates in Home Assistant

Tab **“Templates”**: **REST command, `secrets.yaml` and the automation** to copy, the automation already with your
aliases. Enter everything in Home Assistant, reload the configuration and run the automation once by hand
([Steps 3 and 4](../anleitungen/home-assistant.md#step-3--rest-command-in-home-assistant)).

## Result

- **The first reading is there,** without typing: in the list **“First reading: …”** is ticked, and the “Connect” tab
  shows when a value last arrived.
- **“Connect Home Assistant and assign meters”** is done as soon as a value has arrived with the token and a meter has
  its alias.
- **Daily from now on:** the automation sends the reading once a day. If a reading stays the same for three days, the
  app says so under “To do”.

**Good to know:** a reading with an **alias the app does not know** is not accepted; a push never creates a meter by
itself. So set up and assign first, then start the automation. **While you look at a sample household,** the app keeps
the readings from Home Assistant for your home and enters them on “Back to before”
([Start over](tutorial-neu-anfangen.md#2-leave-the-sample-household)).

## What next?

- **Price or contract** you enter by hand: Home Assistant does not know contracts.
- **Values back to Home Assistant:** balance, forecast and deadlines as sensors, most easily through the
  [integration from the Marketplace](../anleitungen/home-assistant.md#integration-from-the-marketplace-formerly-hacs-v3120).
- **Quarter hours and notifications:** [Home Assistant](../anleitungen/home-assistant.md), steps 4 and 6.
- **With heat pump and solar:** first the [metering concept](tutorial-waermepumpe-pv.md), then assign.

---

[← Getting started](erste-schritte.md) · [Compendium index](../README.md)
