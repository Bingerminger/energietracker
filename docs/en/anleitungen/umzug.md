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
- <!-- doc-claim: ha-history-midnight -->
  **Per day the reading at midnight counts** *(v3.15.0)*: the latest reading up
  to the midnight at the start of the day. A reading at exactly 00:00 belongs to the day that begins then. This is how the
  bill reads a meter reading too. Values from today make up tomorrow’s reading; it comes once its midnight has passed.
  **If the file only contains values from today, the app says so.** Up to v3.14 the reading from the end of a day landed
  on that day, one day too early; readings already moved stay as they are.<!-- /doc-claim -->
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

<!-- doc-claim: latest-clock-per-day -->
**Several readings on one day** *(v3.15.0)*: the reading with the **latest time**
counts (of 07:10 and 22:40, that is 22:40), however the file is sorted, also with the newest line first. Two readings
without a time on the same day are equally late; then the later line counts. Up to v3.14 the last line of the file
always counted.<!-- /doc-claim -->

### Recognised formats *(v3.15.0)*

After you choose the file, the app checks its **head**: the separator, the lines before the header row, the header row
itself and the date in the first row. If the file matches a known format, the app chooses “Another app or a table” and
says **“Recognised: …”**.

- The columns are then **already assigned**. You see the assignment and can change any column.
- The app takes nothing over on its own: **“Check file” and the preview stay.**
- If the file matches no format, it says: “The file does not match any template. Assign the columns yourself.”
- A format is only added once a **real export file** of that format is available, per language or region.

<!-- doc-claim: import-formats -->
| Format | Header row | Evidence |
|---|---|---|
| Readings from Energietracker (CSV format 1) | `Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;Preis (ct);Notiz;Geschaetzt;Zukunft` | version 1.1.0 to 3.12.0, as of 2026-12-09 |
| Readings from Energietracker (CSV format 1) | `Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;Preis (ct);Notiz;Geschaetzt;Zukunft;Nur-Abrechnung;Gemeldet-am;Bestaetigt` | version 3.13.0 to 3.14.0, as of 2026-12-10 |
| Readings from Energietracker (CSV format 1) | `Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;Preis (ct);Notiz;Geschaetzt;Zukunft;Nur-Abrechnung;Gemeldet-am;Bestaetigt;Uhrzeit` | from version 3.15.0, as of 2026-12-10 |
<!-- /doc-claim -->

**Readings from Energietracker** are the file another installation exports under Settings → Data and backup as
“CSV format 1”: one file per utility, one row per reading.

- The move takes the **meter from the column “Zaehler”** (its name), the date from “Datum” and the reading from
  “Zaehlerstand”. If two meters of the file have the same name, choose “Zaehler-ID” as the meter column.
- <!-- doc-claim: move-flags -->
  **All flags come along:** note, price, “estimated”, “Only for the bill”, “the reading is
  correct”, “reported on”, “Zukunft” (future) and *(v3.15.0)* the **time** of the value that the push at midnight
  writes. The moved reading counts in totals, balance and checks as in the
  source. A **planned reading** (column “Zukunft” = ja) stays planned even when its day has passed and does not count
  in the consumption. The preview says per meter how many readings carry which flag, for example “Flags from the file:
  Future (1), Bill only (1), Estimated (2), Verified (1), Reported on (1), Price (3), Note (2), Time (4).” A row with an
  unreadable flag (such as a price that is not a number) is not taken over; the app names the reason. A time it cannot
  read is left out.<!-- /doc-claim -->
- If the target already has **the same reading** on that day, it stays as it is, with its flags. A different reading
  replaces it with the flags from the file; an empty note in the file keeps the stored one.
- **A whole household** moves to another installation with a backup.
- The app **suggests** a target only if exactly one meter has the name from the file. The setup names the meters for
  electricity, gas and water all “Main meter”; then you choose the target yourself.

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

- **Origin:** moved readings carry the origin as with the CSV import, *(v3.15.0, #118)* also a reading that the
  move replaces with a different value. A reading with the same value stays as it was. The notices about readings
  from Home Assistant (“reading unchanged”, catch-up consumption) only apply to readings that Home Assistant
  sends.
- **Not taken over** are heating oil and pellets (deliveries instead of readings) and meters with
  consumption per period. The move creates no quarter-hour values; use the
  [time series import](daten-aus-portalen.md) for that.
- **A file names at most 50 meters.** Split larger files.
- <!-- doc-claim: impossible-timestamps -->
  **A timestamp that does not exist in the calendar** (such as
  30/02, 31/04 or 24:30) counts as a row without a date, in the history from Home Assistant too. 24:00 is
  the end of the day.<!-- /doc-claim -->

---

Technical: [API reference, move from another app](../referenz/api.md#move-from-another-app-v3140).
