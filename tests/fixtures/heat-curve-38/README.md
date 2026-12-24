# Gas meter series from issue #38

Monthly series of one gas meter, posted by `WegoW` in
[issue #38](https://github.com/Bingerminger/energietracker/issues/38) and added here with his consent, under the
licence of this repository. Location: southern Germany, ~470 m. The numeric columns are exactly as posted in the issue;
the column `mark` is ours.

- 35 months from 2024-01, every month from readings (no distributed month). `days` is the number of days with data.
  All rows stay; the rules of the app decide about the marked months.
- `kwh` uses the dated conversion factors of each period, `m3` is the raw volume.
- `hgt6`, `hgt12`, `hgt15`: heating degree days below 6, 12 and 15 °C from daily mean temperatures (Open-Meteo for
  the meter's location), `avg_temp_c` the monthly mean temperature.
- `mark`: `partial` for a month with fewer days than the calendar month, `device_swap` for the month of a meter swap,
  empty otherwise.

## Marked months

| Month | `mark` | Days | Source | In the app's fit with the default `min_days_period` 20 |
|---|---|---|---|---|
| 2024-01 | `partial` | 21 of 31 days (contract start) | issue #38, 20.11.2026 | **yes**, 21 days are at least 20 |
| 2024-09 | `device_swap` | 30 of 30 days | issue #38, 10.12.2026; only the month is known | no, a swap month |
| 2026-11 | `partial` | 18 of 30 days (end of the series) | issue #38, 20.11.2026 | no, 18 days are fewer than 20 |

## The point set of the app

The forecast fits its heating model on the month rows before the distribution by the weather. A month drops out if it
has fewer days than `min_days_period` (a setting, default 20), if it is marked `device_swap`, `pre_baseline` or
`interpolated`, or if temperatures cover less than 90 % of its days. With a heating limit of 12 °C:

| Setting | Points | Months left out | a (kWh per degree day) | c (kWh per day) |
|---|---|---|---|---|
| `min_days_period` 20 (default) or 21 | **33** | 2024-09, 2026-11 | 7.447580 | 6.415832 |
| `min_days_period` 22 | **32** | 2024-01, 2024-09, 2026-11 | 7.397301 | 6.498044 |

The robust step of the fit drops no month in either set, so the number of points is the number of months.

The figures in issue #38 on 10.12.2026 (34 points, a = 7.417918, c = 6.405508) come from a later state of the same
meter, with November 2026 complete. That month is not in this fixture, which keeps the series as posted on 20.11.2026.
On the series as posted, the same rules give the 33 points above.

## The test household

`tests/unit/Services/HeatCurveSeriesTest.php` builds the series as a household and runs the forecast on it:

- one gas meter with readings on the first of every month; the first reading is on 2024-01-11 and the last on
  2026-11-19, so the partial months keep their 21 and 18 days; the counter is in kWh (conversion factor 1);
- the meter swap on 2024-09-16 (the day is chosen, without a reading on that day), consumption split by days;
- a heating limit of 12 °C and, for each month, one daily mean temperature on every day with data, chosen so that the
  degree days below 12 °C equal `hgt12`. The series only has monthly sums, so this weather does not reproduce `hgt6`,
  `hgt15` or `avg_temp_c`.

With the readings on the first of the month, the distribution by the weather changes no month. To check that the
forecast fits on the months split by days, one variant of the household moves the reading of 2024-11-01 to 2024-11-07:
the forecast then splits the 37 days from 1 October by days, the monthly view by the weather.

The test checks two things: the reporter's figures of 20.11.2026 on all 35 rows (his selection, not the app's point
set), and the app's point set above with the number of points next to `a` and `c`. The series also serves candidates
of a new heating model attempt (issue #38).
