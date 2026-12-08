# Move from another app

**English** · [Deutsch](../../anleitungen/umzug.md)

[← Compendium index](../README.md)

Have you kept your meter readings in another app or in Home Assistant so far? Since **v3.14.0** the
Energietracker takes them over from a file: **meters and readings**, for several meters at once.

- The readings are **added** to your household. What is already there stays.
- A reading on a day that already has one **replaces** it (as with the CSV import); its note stays. **The same
  value stays as it is,** with its note and “estimated” flag.
- **The app saves a backup first.** It takes you back to the state before the move.
- **You add contracts and prices yourself afterwards.** The file only brings readings.
- Only **admins** start the move ([Users and rights](benutzer.md)).

---

## 1. Where to find the move

- **Settings → Data and backup → Move from another app**, button “Take over a file …”.
- In the **setup wizard**: at the station “Data”, for the question “Do you already have data?”: “Move from another app”.

## 2. History from Home Assistant

Home Assistant exports the history of a sensor as a CSV file. This is how you get it:

1. Sidebar **“History”**.
2. **“Add target”** and choose your meters (for example electricity, gas, water).
3. Choose the **period** with the calendar button, **back to the start** of your data.
4. Top right **“Menu”** (three dots) → **“Download data”**. The browser saves `history.csv`.

**Older days come from the long-term statistics.** Home Assistant keeps the individual states only for
a while (default: ten days). For the days before, the download holds the hourly reading from the
long-term statistics as soon as your period reaches back before the kept states.

<!-- doc-claim: ha-statistics-version -->
- **Proven from Home Assistant 2024.2:** since this version the download writes the statistics first
  and then the states (source code of the frontend).
- **Since Home Assistant 2025.11** each statistics row carries the **end** of the hour. Before, it was
  the start; a reading shortly after midnight can then land one day earlier.
- For sensors without long-term statistics the download only holds the kept days.
<!-- /doc-claim -->

**What the app does with the file:**

- The columns are fixed: `entity_id,state,last_changed`. **One series per `entity_id`.**
- The time is in UTC. The app converts it to the **day of your time zone**. On the day the clocks go
  back in autumn this day has 25 hours.
- **Per day the last reading counts.** A reading at exactly 00:00 belongs to the day before. This fits
  Home Assistant: the automation from the [guide](home-assistant.md) sends the reading at 23:55.
- **The first row** is the reading that applied at the start of your period. It counts like any other
  reading at that time.
- **States without a number** (`unavailable`, `unknown`) are left out. The preview says how many.
- **The file names no unit.** You choose it per meter (for example kWh or Wh, m³ or l).

## 3. A table from another app

Many apps export their readings as a CSV file. The app reads two layouts:

| Layout | What the file looks like |
|---|---|
| **one column per meter** | `Date;Electricity;Water` and one row per day with the readings |
| **one row per reading** | `Date;Meter;Reading`; a column names the meter |

You assign the columns: header rows, date, time (if separate), meter or the columns of the meters.
Values as **meter readings** or as **consumption per interval** (then with a start value). The app reads
date, time and numbers as in the [time series import](daten-aus-portalen.md): decimal comma or point,
`DD.MM.YYYY`, `YYYY-MM-DD` and ISO 8601.

## 4. Step by step

1. **Choose the file** and say where it comes from.
2. **“Check file”**: the app lists the meters of the file with period and number of days.
3. **A target per meter**: an existing meter, a **new meter** (installed on the first valid day of
   the series) or “don’t take over”. Plus the unit in the file.
4. **“Preview”**: number of readings, period, what gets replaced and which rows have a **question**.
5. **Take over.**

![Preview of the move: a history from Home Assistant for an electricity and a water meter. Per meter the number of readings and the period, below the rows that replace a reading and one row with a question about a day with unusually high consumption.](../../ui/screenshots/en/umzug-vorschau.png)

**Rows the app cannot save** are named in the preview with their reason and left out:

- a day outside the years 1900 to 2100 (“The date … is outside 1900 to 2100”);
- a reading that is not a number of 0 or more.

The period in the preview is that of the readings taken over. **If a meter of the file has no valid
row, the preview says so, and the app does not create a new meter for it.**

## 5. Questions as when entering a reading

The preview checks **each row as if the file's earlier rows were already stored**: the same questions
as when you enter a reading.

- **Lower than the previous reading** (meter replacement not recorded?).
- **A jump** above three times the typical daily consumption; for heating kinds (gas, district heating,
  heat, electricity of the heat pump) the expectation from the weather, as soon as the earlier rows
  carry a heating model.
- **Forgot the comma?** (ten times the previous reading, as long as no typical consumption is known).
- **Higher than the next stored reading** and **a day in the future**.

This also applies to an **empty or new meter** and to **long files**: the app checks ten years of daily
readings in full. A typo in the middle of the history therefore asks, and usually the day after too
(“lower than the previous reading”).

**Rows with a question are saved when you take over,** as with the CSV import. Check them first. You
correct a wrong reading afterwards under **Meter readings**.

## 6. Back to the state before

- Before taking over, the app saves the backup **`pre-import-…`**. You find it under
  **Settings → Data and backup**, reason “before move”.
- The **history** shows the move with period, number of readings and meters and the name of the backup.
- **Restoring replaces everything added since.** Only continue recording after the move when the figures
  are right.

## 7. Good to know

- **Origin:** moved readings carry the origin as with the CSV import. The notices about readings from
  Home Assistant (“reading unchanged”, catch-up consumption) only apply to readings that Home Assistant
  sends.
- **Not taken over** are heating oil and pellets (deliveries instead of readings) and meters with
  consumption per period. The move creates no quarter-hour values; use the
  [time series import](daten-aus-portalen.md) for that.
- **A file names at most 50 meters.** Split larger files.
- <!-- doc-claim: impossible-timestamps -->**A timestamp that does not exist in the calendar** (such as
  30/02, 31/04 or 24:30) counts as a row without a date, in the history from Home Assistant too. 24:00 is
  the end of the day.<!-- /doc-claim -->

---

Technical: [API reference, move from another app](../referenz/api.md#move-from-another-app-v3140).
