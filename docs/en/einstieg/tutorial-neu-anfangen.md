# Step by step: start over and leave the sample household

**English** · [Deutsch](../../einstieg/tutorial-neu-anfangen.md)

[← Getting started](erste-schritte.md) · [Compendium index](../README.md)

Looked at the sample household first, moved house or simply tried too much: here you get **to an empty household** or
to **the same meters without values**, without deleting every entry one by one. **Before each of these ways the app
saves a backup.** Every step has the same name as in the app.

> **Who may do this?** Starting over, leaving the sample household and deleting meters with their data is up to
> whoever manages the installation. Without sign-in that is everyone.

---

## Goal

- **The right way for your case,** without leftovers: no meter, contract or reminder you do not want.
- **A backup before,** which you bring back with one click.

## Steps

### 1. Which way fits?

| You want to … | Way | What stays |
|---|---|---|
| get rid of the sample household | **“Leave the sample household”** | your state from before, or an empty household |
| add to household, utilities or level | **“Set up again”** (the assistant, only adds) | **everything, your values stay** |
| delete everything, say after moving house | **“Start over”** → **“Completely empty”** | people with access, language, country, level, connections |
| carry on with the same meters after a test | **“Start over”** → **“Keep meters and contracts, delete values”** (not in the sample household, there “Leave the sample household”) | meters, contracts, reminders, people, settings |
| one meter too many | **“Delete meter with its data”** | all other meters |

**“Set up again” deletes nothing.** In a home that is set up the assistant only **adds**: utilities with meters stay
on, and “Done” names what stays (people, reminders, connections). You find it at the bottom of the “Getting started”
list and under Settings → For you → card “Experience level and setup”. “Start
over” is at the end of **Settings → Data and backup**, at the bottom of the “Getting started” list and in the assistant
when there is data already (“You already have data”).

### 2. Leave the sample household

If you loaded one with **“View a sample household”**, the bottom of every page shows the bar **“Sample household “…” ·
not your data”** with **“Leave”**. Click it, then choose:

- **“Back to before”:** everything as before the sample household, your data or an empty household. If the home was
  new before, the assistant starts again by itself.
- **“Start empty”:** an empty household, setup starts again. **Your connections stay** (Home Assistant, evcc,
  notifications, reading documents, AI), as before the sample household. If **your own home** lay under the sample,
  the dialog names it under “This goes”: it stays in the backup “before sample household” under Data and backup, and
  the message afterwards takes you there.
- **“Set up my home now”** (at the bottom of the dialog): **follows your choice above.** With “Back to before” your home
  comes back, with “Start empty” an empty one. Then the assistant carries on: in an empty home it continues at
  **“Data”**, with your earlier answers if you had chosen **“View a sample household”** there first. If basics are still
  open in your home, it adds to it (“You already have data”). A home that is set up shows the overview. Which of these
  comes is said by the sentence below the choice.

**“Stay”** closes the dialog and nothing changes. The same way is in the “Getting started” list and under Settings →
Data and backup.

**Values from Home Assistant are not lost.** If Home Assistant sends readings while the sample household is loaded,
the app keeps them for your home; the bar at the bottom says how many are waiting. **“Back to before” enters them into
your home.** With “Start empty” they go like the rest of your own data; the backup made before keeps them.

*(v3.15.0)* **The sample’s climate normal goes too.** Both ways bring back the climate normal from before (or none). If
it is still there after leaving with an older version and applies to your location, “To do” shows: **“The climate
normal probably comes from the sample household. Please check the location.”** Enter your place under Connections →
Weather data; if you really live where the samples are, tick the hint off.

### 3. Start over

Settings → **Data and backup** → at the very bottom **“Start over …”** (or “Start over” at the bottom of the “Getting
started” list). The dialog shows both ways and, for each, **what goes and what stays**:

- **“Completely empty”:** like a new installation. Meters, readings, contracts, bills, reminders, tenancy, inbox and the
  household details go, **and so do the temperatures** (also those entered by hand) **and the wholesale prices**. People
  with access, sign-in, language, country, your level and the connections stay. **Then setup starts again**, as on the
  first start.
- **“Keep meters and contracts, delete values”:** readings, deliveries, periods, bills, quarter-hour values and the
  history go; meters with their tanks, contracts, reminders, tenancy, people, inbox and all settings stay. **Then you
  enter the readings again.** **This way does not exist in the sample household:** the home would stay a sample, and
  whatever you enter afterwards would be lost when you leave. “Leave the sample household” leads to your home.

To confirm, type the word **NEW** (in the language of the interface) and click **“Start over”**. “Keep” cancels.

### 4. Delete a meter with its data

Household → Meters → delete the meter. If readings, deliveries, contracts, periods or bills still belong to it, the
dialog lists them and offers **“Delete meter with its data”**. A meter with sub-meters can only be deleted once the
sub-meters are detached or deleted; the dialog says so.

**If something else refers to the meter,** the dialog names each place with its consequence first, for example “Water
contract …: then charged without a deduction” for the garden meter, or a group, the heat pump on a heat meter, a feed-in
in the cascade or a tenancy. **These references go with the meter,** even when no data hangs on it; nothing points into
the void afterwards. Anyone who is not an admin sees what hangs on the meter but only deletes it without data.

### 5. Bring a backup back

Each way above makes a backup first. Settings → **Data and backup** → “Stored backups”: the reason is shown with
it (**“before starting over”**, **“before sample household”**, **“before deleting a meter”**). Click **“Restore…”**
and confirm. Here, too, the app first saves the current state.

**How long?** The app cleans up automatic backups after **30 days**, keeping at least three per reason. It keeps the
state from before a sample household as long as the sample household is loaded. *(v3.15.0)* If your own household lay
underneath and things go on **empty** (“Start empty” when leaving or “Completely empty” in the sample), it keeps it
**permanently** until you delete it (reason **“own household before sample household (kept)”**). For a copy outside
the app: “Download”.

A backup from another installation goes in at the first station **“Language”** (small, below) or under Data and backup
with **“Restore a backup”**. Afterwards the list **“Back in service”** leads through what a backup deliberately does
not bring: access, tokens and connections. How the states of the home fit together is shown on the map [How to set
up](so-richtest-du-ein.md#home-status).

## Result

- **An empty household:** the assistant starts again with “Language”, and at the station “Look or set up” it asks
  “How would you like to start?”; “Set up my home” creates only the meters you choose ([Step by step: an empty house](tutorial-haus-einrichten.md)).
- **Or the same meters without values:** the “Getting started” list starts again at “First reading: …”.
- **Either way** the backup from before is ready under Data and backup.

## If something does not fit

- **No “Leave” although there is sample data?** Sample households loaded before v3.14 are not marked. Then **“Start
  over” → “Completely empty”** leads to the empty household.
- **“Back to before” missing?** Then its backup was deleted. “Start empty” still works.
- **Only the utilities are wrong?** Do not start over: “Set up again” or Household → Utilities.

---

[← Getting started](erste-schritte.md) · [Compendium index](../README.md)
