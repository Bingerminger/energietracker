# Fundamentals & methodology

**English** · [Deutsch](../../verstehen/00-overview.md)

[← Compendium index](../README.md)

This chapter explains the calculation cores that apply to *all* utilities:
consumption distribution, heating degree days and temperatures, regression,
weather adjustment, forecast, efficiency class, anomalies and balance. All
formulas are checked against the source code (as of v2.8.0).

> **Note on presentation:** formulas are deliberately written as plain-text code
> blocks (no LaTeX maths) so that they are rendered **identically and correctly**
> on GitHub, in editors and in any Markdown viewer.

---

## 1. From the meter reading to the monthly consumption

Meters are read at irregular intervals. Between two readings `r1` (date `t1`,
value `c1`) and `r2` (`t2`, `c2`):

```text
Consumption[t1..t2] = c2 - c1
Days                = t2 - t1
```

This consumption is **linearly interpolated over the days** and then allocated to
the calendar months:

```text
Consumption per day = (c2 - c1) / (t2 - t1)
```

Across a **meter-swap boundary** (old device → new device):

```text
Consumption = (final_old - prev) + (curr - initial_new)
              \__ remaining path old device __/  \__ new device __/
```

*(v3.15.1)* If the meter was replaced more than once between two readings, each
device in between adds its final reading minus its initial reading.

Future readings (`is_future`) are ignored. For delivery-based utilities (heating
oil/pellets) the meter difference does not apply — there the consumption is
energetically balanced (see [Heating oil](05-heizoel.md)).

### Measured or interpolated *(since v3.7.0)*

When two readings are far apart, a monthly value is not a measurement but the
spread of a longer period: with readings at the end of September and the end of
December, the app splits the consumption across October, November and December
(since v3.14.0 by the weather for gas, heat and PV, otherwise evenly). Every
month therefore carries a marker:

```text
measured          = reading interval ≤ 45 days
measured_share      = share of the month's consumption from such intervals (0 … 1)
measured_day_share  = share of the month's days from such intervals (since v3.9.0)
interpolated        = measured_share < 0.5 or measured_day_share < 0.5
reading_gap_days    = longest interval the month draws from
```

**Since v3.9.0 the days count too.** If most days of a month come from a long
interval, the month is interpolated, even when the few measured days carry more
consumption: in the messy test household, December 2024 drew 18 of 31 days from
a 103-day interval and counted as measured up to v3.7, because the spread part
takes in the milder autumn months and so has a daily rate that is too low. It
therefore entered the anomalies.

What counts is the **length of the interval**, not whether there was a reading
in the month: readings on 31 January and 1 March measure February well. An
interval of up to 45 days reaches at most two half weeks beyond a full month;
the spreading then shifts so little that it stays below the level at which the
anomaly detection reports anything at all. An **estimated reading**
(`is_estimated`) measures nothing: the interval runs from the real reading
before it to the real one after it. For meters with periods, the period is the
interval. Heating oil and pellets carry no marker (`null`); their months are
modelled by degree days anyway.

**Interpolated months do not count where the app learns from months** —
anomalies (section 9), recommendations, the heating model and curve
(section 5), the forecast's seasonal profile (section 6) and trends against the
previous year. Their value says nothing about what was used in that very month;
treated as a measurement, it produced convincing-looking warnings and a skewed
heating model. **Costs, advance payments and the balance stay as they are** —
the total between two readings is known and correct. The marker itself changes no
monthly value. Utility view, analysis and PV summary say when monthly values are
interpolated, with the number of readings in the range; tables show “≈”, charts
hatched bars.

**Up to v3.13** the app spread evenly per day within an interval. An interval
from September to December therefore gave October too much gas and December too
little; for PV, in an interval from February to July, March got as much sun as
June. **Since v3.14.0 it spreads by the weather** (next section). Shorter
intervals still help: every reading makes the months next to it more precise.

### Spread by the weather *(since v3.14.0)*

**When an interval reaches across a month boundary, the app spreads its amount by
the weather.** The interval's total stays the measured one.

| Type | Weight per day |
|---|---|
| Gas, district heating, heat | base load `c` equal per day, plus `a × degree days` of the day at the meter's heating limit |
| PV generation | solar radiation of the day × factor of the season ([PV](12-pv.md#12-sun-by-the-weather-v3130)) |
| Feed-in | solar radiation of the day |
| Electricity (also a heat pump's), water, heating oil, pellets, consumption per period | evenly, as before |

**This is similar to the degree-day method suppliers use, not identical.** The
app uses its own heating model (`a`, `c` from the reading intervals, section 5)
and the meter's heating limit, even when you try another one in the analysis.

**Only the monthly values change:** monthly table, charts, analysis, PV summary,
workshop (previous year, PV months) and the monthly CSV. **Billing year,
balance, costs and the advance suggestion do not follow the weather model** but the
split as in the bill: since v3.15.0 heating gas by degree days, otherwise by days
(section 10, [Split at a price change](#split-at-a-price-change-since-v3150)). The
forecast still counts its months by days. The amount the contracts of a month bill stands next to it as
`billed_kwh`; the monthly table shows it in the “Billed” column. The
heating-limit suggestion also counts by days, because the spreading presumes the
configured heating limit.

**It stays even**

- when the interval lies within one month (reading on the first, daily readings);
- when the heating model has fewer than eight intervals or no heating signal;
- <!-- doc-claim: weather-gaps (WeatherDocsTest) -->
  for gas, district heating and heat, when
  **more than a tenth of the days** of an interval have neither a temperature nor a normal (the climate normal,
  otherwise the average from your own temperature history). If only the temperature is missing, the day counts with
  the degree days of the normal;
- for PV, when the measured solar radiation is missing for **more than a tenth of the days** of an interval, so it is
  not measured on at least 90 % of the days. Up to that point days without a measurement count with the normal; if a
  day has neither, the interval stays even. <!-- /doc-claim -->

**Base load:** if `c` is below half of the measured summer (intervals with fewer
than 0.5 degree days per day), the app takes the summer rate. Otherwise a summer
break would pile its hot water onto the few cool days.

**Worked example** (invented, `WeatherDistributionTest`): 7 kWh base load, 3.5
kWh per degree day, heating limit 15 °C, November 4 °C, December 1 °C, January
0 °C, read on the 15th of every month.

<!-- doc-claim: weather-distribution (WeatherDistributionTest) -->
```text
15 Nov–15 Dec   16 × 45.5 + 14 × 56   = 1,512 kWh in 30 days
15 Dec–15 Jan   17 × 56   + 14 × 59.5 = 1,785 kWh in 31 days
December evenly           14 × 1,512 ÷ 30 + 17 × 1,785 ÷ 31 = 1,684.5 kWh   (billed_kwh)
December by the weather   14 × 56 + 17 × 56                 = 1,736.0 kWh   (monthly value)
```

**Checked on households with their own physics**, not the app's model
(`tools/rueckrechnung.php --block verteilung`, mean error per full month against
the truth, evenly → by the weather):

| Household | Type | Error per month |
|---|---|---|
| `tests/fixtures/edge-household` | Gas | 7.1 → 2.8 m³ |
| `tests/fixtures/messy-household` | Gas | 129 → 59 kWh |
| `tests/fixtures/heatpump-household`, V2 | PV generation | 262 → 62 kWh |
| `tests/fixtures/heatpump-household`, V2 | Feed-in | 228 → 54 kWh |

**The “interpolated” marker stays the one of the readings.** A month from a long
interval is an estimate even by the weather; it still does not enter the heating
model, anomalies or forecast as a measurement. The monthly row also carries
`distributed_by` (`heat` or `sun`) when the spreading changes its value.

### Check a reading *(since v3.9.0)*

A wrong reading between two correct ones silently moves consumption from one stretch
to the next. The total is right, but monthly values, billing year, heating model (and
with it the heating limit suggestion) and forecast are not. The app looks for such
readings and asks. It never corrects anything by itself.

**Expectation per interval.** For gas, district heating, heat and the electricity of a
heat pump: the heating model `a × HDD + c × days` with the heating limit of the meter
(or its group), fitted over the reading intervals. For electricity and water: the mean
daily amount of the intervals up to half a year before and after. For PV, garden water
and other meters with marked seasons (the daily rate of the summer half, April to
September, and that of the winter half are more than a factor of two apart, each half
taken as the median of its months): the same days in other years. The same for a milder season that recurs: if the summer half
is at least a quarter above or below the winters next to it in at least two years, the
same way round (counted from intervals that lie mostly in one half of the year), the
mean daily amount would say “too little” in winter and “too much” in summer although
everything is right. An EV charging point is not checked: charging happens when the car
was driven.

**A candidate** is a reading or a block of up to six consecutive readings (at most half
a year from the first to the last) where

```text
interval before  clearly below the expectation   (or above)
interval after   clearly above the expectation   (or below)
inside the block every interval normal
sum              |deviation before + deviation after| ≤ ½ × offset
neighbours       the interval before the first and the one after the last
                 do not deviate in the same direction
offset           (deviation after − deviation before) ÷ 2
```

**Clearly** means all three at once: measured below 3/4 or above 4/3 of the
expectation, at least a quarter of a typical month (consumption of the last twelve
months ÷ 12) and at least three spreads of the model (for the heating model its spread
per month, scaled to the length of the interval; for other years the spread between the
years, at least a fifth of the expectation). For the candidate the app computes the
expectations once more without the checked intervals.

Why: a quick check “below 0.5× or above 2×” flagged eleven intervals in a real
household, one of which was a wrong reading. Six were short summer intervals with a
large ratio and few kWh (hence the minimum amount), two were whole years at a different
level (hence the neighbours and the note on the baseline date below). The real case was
a block: three readings too low by the same amount, every interval inside the block
normal. A checker that only looks at neighbouring pairs does not find it. And a
transposed digit in a winter month (900 of 1,845 kWh) is at 1.49× and 0.43×; the quick
check would have missed it.

**Second stage: it does not add up at all.** If the interval before is at most half and
the one after at least twice the expectation (or the other way round), both above the
minimum amount and the spreads, the app asks even without a matching sum. Inside the
block the intervals may then keep deviating in the same direction, just not already back.
That is the case of readings getting more and more wrong: in a made-up follow-up check the
interval before was at 0.23×, the two inside the block at 0.78× and 0.69×, the one after
at 4.08×, and the surplus afterwards was about 2.4 times the shortfall before. No common offset
explains that, so the app suggests no reading; the entry says “Consumption before and
after … does not add up”, with the same buttons.

**In “To do”** it then says “Check the reading of …”, with measured against expected
for the interval before and after and the guess (“probably about 900 m³ too high”); in
the list the reading carries the mark “UNUSUAL”. Three buttons, all with undo:

- **Reading is correct:** the app never asks about this reading again (`is_verified`).
  Changing the reading later cancels that.
- **Only for the bill:** the reading stays for bill and balance (bill check, billing
  year, costs, advance payments), but monthly values, heating model and forecast skip it
  (`is_billing_only`). The consumption from the reading before to the next one is spread
  **by the weather**: per day `a × HDD + c` from the same heating model (evenly for types
  without a heating model, and also when temperature and normal are missing for
  more than a tenth of the days). That fits when the supplier billed with an estimated or wrong
  reading: their next bill evens it out, and until then the balance follows theirs.
- **Correct it:** opens the edit dialog with the reading that would fit.

Why a flag of its own rather than “estimated”: `is_estimated` only changes the marker
(an estimated reading measures nothing, the months next to it count as interpolated);
the spreading still goes through it. Estimated readings often come from the supplier
and are usually fine; bridging all of them would have changed monthly values nobody
touched.

**After the decision:** what only “Only for the bill” brings about is not reported.
Without the marked readings the heating model gets more precise, and then deviations
would count as “clear” that were not before, although nobody changed anything there.
Only what would also exist with the marked readings as ordinary readings is reported.
Notes on the readings (from the interval before to the interval after) are shown in the
entry, since they often explain what the numbers show (“heating only on from today”).
In the monthly table bridged months carry ≈ with a legend of their own (spread by the
weather) and the billed quantity in the column “Billed” (without that column, such as for
water, in brackets next to it). If the bridging spans the turn of the year, the two totals
of the year differ; a sentence below the table names the difference and why.

**Entered twice:** the same reading on the same day twice gives “Reading of … entered
twice” with “Delete one” (the one with a photo is kept, otherwise the one with a note);
in “To do” the entry comes before “check”. “Reading is correct” and “Only for the bill”
apply to both identical readings at once.

**Two different readings on the same day** *(v3.15.1)*: no consumption is lost, the one
**created last** counts. If a reading “only for the bill”, for example the one on the
bill, stands next to your own, costs, balance, billing year and the bill check use the
one for the bill, monthly values and the heating model use your own. On the day of a meter
replacement both are right: the final reading of the old meter and the initial reading of
the new one. Up to v3.15.0 the consumption between the two readings was missing.

**A different level, not a reading error:** if consumption was consistently far above
or below today for at least a year in a row (every sizeable interval at least a quarter
above or below, together at least one and a half times), with no counter-movement
afterwards (at most a tenth of the days afterwards back at the old level; an interval
only counts if it, or one next to it in a row, also differs from today by at least the
minimum amount, so a short summer interval with a few kWh more is no return), the app
suggests a [baseline date](#effect-of-a-measure-baseline-date) on the day of the change:
“Set baseline date here” (a dialog with the end of the unusual period as the day, to
confirm or change) or “Not now”. Today’s level comes from at least half a year
after the change (for the heating model from four intervals on, even if only a few
readings exist after it). *(v3.10.0)* The app says “permanently” only once there are at
least two readings after the change: the second closes an interval entirely at the new
level and so confirms it. A single reading after a long pause, for example with a wrong
digit, is no confirmation. A gradual transition is allowed: right before the time after,
a single interval may lie between the old and today’s level; the day of the change is
then the end of the last interval at the old level. With an effective baseline date only
the time after it counts; if it is at the change, the note is not shown. The time before
a detected change is no yardstick for single readings. With a recurring season the note
uses the mean daily amount of the time after (over a whole year the season evens out).

**Limits.** The check is deliberately cautious: it reports nothing for any
sample household nor for the messy test household as long as all readings are
right. In return it misses small errors. If the heating model fits poorly
(large spread), it asks only about large offsets; a suitable heating limit
makes it more sensitive. For electricity with a strong season (winter below
four fifths of the mean), every winter after moving in counts as a return to
the old, lower level, and then no baseline note comes. In a month that a
reading “only for the bill” bridges, amount and cost do not match: the amount
is spread by the weather, the cost uses the reading (`billed_kwh`, for water
`billed_m3`, says which; the monthly table shows it in the column “Billed” or in
brackets).

All three entries count in `/api/todo` and in the notifications to Home Assistant, at
every level.

---

## 2. Energy conversion

So that utilities become comparable, Energietracker computes internally in
**kWh** (water stays in m³). The conversion sits in the settings:

| Utility | Formula | Default |
|---|---|---|
| Gas | `kWh = m³ × volume correction factor × calorific value` | `gas_conversion_factors` — dated list, z × Hs per effective date (since v2.5.0; default 11.5 kWh/m³) |
| Heating oil | `kWh = litres × Hu` | `heizoel_kwh_per_l` = 10.0 kWh/L |
| Pellets | `kWh = kg × Hu` | `pellets_kwh_per_kg` = 4.8 kWh/kg |
| Electricity, district heating | already kWh | — |
| Water | stays m³ | — |

The gas factor is printed like this on the gas bill (calorific value × state
number) and should be read off there and maintained in the settings.

---

## 3. Heating degree days (HDD) and temperatures

The central weather reference. Per day with mean outdoor temperature `T_avg` and
heating limit temperature `T_base` (`hdd_base_temp`, default **15 °C**):

```text
HDD_day = max(0, T_base - T_avg)
```

Monthly HDD = sum of the daily values **over the days for which consumption is
available** (since v2.8.0). If the last reading ends on the 15th, the month gets
the degree days of 15 days — up to v2.7 it got those of the whole month, and the
partial month looked like a frugal winter month. `temp_days` counts for how many
of these days a temperature is available. If more than 10 % are missing, the
month is incomplete and does not feed any model.

Intuitively: on a 5 °C day `15 - 5 = 10` HDD accumulate, on a 20 °C day none.
The colder, the more HDD, the more heating energy. Only HDD-relevant utilities
(gas, district heating, heating oil, pellets) use this; electricity and water do
not.

### Where the temperatures come from

Every day carries its source (`source`):

| Source | Meaning | Overwritten by |
|---|---|---|
| `archive` | measured value from the Open-Meteo archive (about six days' delay) | nothing |
| `forecast` | forecast for the last few days and the coming week | the archive value, as soon as it is available |
| `csv`, `manual` | your own import or your own entry | nothing — not even by the fetch |

With `weather_auto_fill` (default on), the app fetches the missing days itself
**once a day when it is opened**, starting from the first reading. Only the
location is transmitted, rounded to two decimal places (about 1 km). Entries
without a source come from versions before v2.8.0. If they are older than the
archive delay, they count as measured. Anyone who wants to replace them anyway —
earlier versions stored forecasts like measured values — ticks "Also replace
existing older values with archive values" (`reload=1`) for the fetch.

### Climate normal

On the first fetch, the app additionally loads the daily means of the last
**30 full calendar years** at the location and stores only the key figures
derived from them (`data/climate_normal.json`): the mean heating degree days per
calendar month, their spread across the years and the spread of the annual
total — for heating limits from 6 to 22 °C in half-degree steps, because degree
days cannot be derived from monthly means. The data is reloaded when the location
moves by more than about 5 km or another year has been completed.

**From 6 °C since v3.7.0** (up to v3.6 from 10 °C): with real data the heating
model fit best far below 15 °C, and for lower heating limits the normal silently
used 10 °C. A normal without the new grid points counts as outdated and is
fetched again once at the next weather sync — one archive request, as the first
time. Until then, and for a heating limit outside the grid, there is no normal
for that limit: the app uses its own temperature history and says so
(`climate_normal_grid`) instead of calculating with the nearest grid limit.

What for: the forecast needs the degree days of a **normal** January even if your
own history starts in May, and the adjustment compares with the long-term mean
instead of with your own twelve months. Without a climate normal, the app
computes with the mean of your own temperature history and says so.

---

## 4. Regression models

Energietracker fits the relationship **HDD → consumption** with five models
(`RegressionService`). Each returns parameters, the coefficient of determination
`R²` and a `valid` flag (enough data points?).

| Model | Form | Minimum points |
|---|---|---|
| **linear** | `y = a·x + b` | 3 |
| **polynomial** | `y = a·x² + b·x + c` | 4 |
| **robust** | linear, Huber-weighted — dampens outliers | 4 |
| **segmented** | `y = b + a · max(0, x - k)` — summer base `b`, heating arm from breakpoint `k` | 8, 4 on each side of the breakpoint |
| **sigmoid** | S-curve (heating signature), TU München/BDEW form | 8, valid from `R² ≥ 0.5` |

Since v2.8.0 the breakpoint model is **continuous**: the base and the heating arm
meet at the breakpoint. Up to v2.7 both arms were fitted separately and jumped
apart there. The breakpoint `k` is searched for (`segmented_split_mode = auto`)
or set to a fixed value.

The sigmoid form (exactly as in the backend `sigmoidPredict`):

```text
kWh = A / (1 + (B / (HDD - θ0))^C) + D     for HDD > θ0
kWh = D                                     otherwise
```

`R²` measures how well the model fits the months shown (`R² = 1`: perfect, `0`:
no better than the mean):

```text
R² = 1 - ( Σ (yi - ŷi)² ) / ( Σ (yi - ȳ)² )
```

This is **goodness of fit**, not predictive quality: a model with more
parameters always fits the same points at least as well.

**Why a model does not hold (since v3.7.0):** `reason` says so —
`too_few_points` (below the minimum points), `poor_fit` (the sigmoid with
`R² < 0.5`) or `degenerate` (no variation in the values). Up to v3.6 every
invalid fit was called "too few data points", even with 50 points. If the model
chosen for the forecast does not hold, the forecast continues without a heating
curve and says so (`regression_invalid`).

**Which months are points** — since v2.8.0 one rule for analysis, adjustment and
forecast (up to v2.7 each place chose slightly differently; the same meter showed
R² 0.42 in the analysis and 0.56 in the forecast):

```text
point  ⇔  days ≥ min_days_period (20)
          and temperatures for ≥ 90 % of the days
          and HDD > min_hdd_regression (5)
          and consumption > 0
          and not before the baseline date
```

Every month carries `regression_point` for this. The analysis scatter plot draws
months outside the fit as hollow points and months before the baseline date in grey.

The default model is selectable in the settings (`forecast_model`); in the
**forecast** and the **analysis correlation chart**, all five models are shown.

---

## 5. Weather adjustment — "consumed more, or just colder?"

### Heating model

For HDD-relevant utilities with meter readings (gas, district heating), the app
computes with a heating model per meter since v2.8.0:

```text
consumption = a × HDD + c × days
```

`a` is the consumption per degree day (heating share), `c` the base load per day
(hot water, cooking). It is fitted without an intercept over all months from the
baseline date onwards that have at least `min_days_period` days, temperatures and
consumption — **summer included**, as it helps determine the base load. At least
8 months. A robustness step takes out months that lie more than 3.5 robust
spreads off (such as a summer with a broken boiler) once and refits. `a` and `c`
are never negative.

**Interpolated months are left out (since v3.7.0, section 1).** If fewer than 8
measured months remain, the model works with the **reading intervals
themselves**: the model is a sum over days and holds for a quarter as well as
for a month. Every interval between two real readings is one point
(consumption, degree days and days of the interval), weighted by `30.4 / days`
— the spread grows with the length, so a quarter counts like three months.
Again at least 8 points; otherwise there is no heating model, and the app says
so instead of silently computing over interpolated months. The API names the
basis (`heat_basis`: `months` or `intervals`).

Heating oil and pellets get no heating model: their monthly values are
**distributed by degree days** from the deliveries. A fit would merely reproduce
the distribution.

### Fields per month

| Field | Formula | Meaning |
|---|---|---|
| `expected_heat` | `a × HDD + c × days` | expectation for exactly this weather and these days |
| `weather_delta_pct` | `(actual - expected_heat) / expected_heat × 100` | over- or under-consumption **for the given weather** (only months with enough days) |
| `hdd_normal` | `HDD_normal[month] × days / days_in_month` | degree days of a normal year for the same days |
| `heat_adjusted` | `actual + a × (hdd_normal - HDD)`, at least `c × days` | weather-adjusted consumption |

`heat_adjusted` converts only the **weather influence according to the model** to
a normal year; whatever else was different about the month (visitors, holiday, a
sticking valve) stays as it is. Below `min_hdd_regression` degree days or below
the base load (holiday, vacancy), the month stays unchanged, and the base load is
the lower limit. The scaling of the entire heating share by
`HDD_normal / HDD_actual` known from VDI 3807 suits annual values; in a
transitional month with 11 instead of 30 degree days it would multiply every
random deviation by 2.7.

This lets you separate a cold winter from real over-consumption: a January with
`weather_delta_pct = +2 %` was normal, even if it consumed three times as much as
October.

**Why "adjusted" equals the raw value (since v3.7.0):** `heat_adjusted_basis`
gives the reason — `summer` (at most `min_hdd_regression` degree days),
`base_load` (consumption below the base load), `normal_is_actual` (no climate
normal and only one year of own temperatures for this month: the "normal" is the
month itself) — otherwise `model`. The last case is a candidate for "adjusted =
raw in many measured months" with real data.

**Gas meter for hot water only (since v3.15.0):** With the role **“hot water
only”** on the meter (`hot_water`, for hot water or cooking) the heating model
works without a heating part (`a = 0`, `c` = amount per day). “Adjusted” is then
the measured value (`heat_adjusted_basis` = `hot_water`), there is no heating
curve and no heating limit suggestion, gaps are spread evenly by days, and
forecast and workshop calculate without heating degree days. The meter counts in
totals like any gas meter; if it hangs below the main meter as a sub-meter, the
main meter's heating model stays as it was (the hot water share is part of `c`
there; it does not change the adjustment `a × (HDD_normal − HDD)`).

**In the billing year (since v3.15.0, GitHub #92):** <!-- doc-claim: billing-adjusted-calc (BillingYearAdjustedDocsTest) -->Every
month of a billing period carries `heat_adjusted` from **the same month rows**, no second calculation: the measured
quantity of the month in the period plus the adjustment of the month row (`heat_adjusted − actual`). If the period
month contains all days of the row, the adjustment counts in full, otherwise by its days. **If the settlement date
splits a month, both parts together give the adjusted month.** In the last month up to the reading the row has only the
days up to then, the period the same ones: the adjustment counts in full. Without an adjusted value of the row (before a
baseline date, without temperatures) the period month has none either. Made-up example (`BillingYearHeatAdjustedTest`),
settlement date 15.01., read on 15.01. too, 0.3 kWh per degree day:

```text
January 2025     measured 336.5 kWh, degree days 605, normal 511.7
adjusted         336.5 + 0.3 × (511.7 − 605) = 308.5 kWh, adjustment −28.0
1–14 January     175.0 − 28.0 × 14/31 = 162.4 kWh   (period up to 14.01.2025)
15–31 January    161.5 − 28.0 × 17/31 = 146.1 kWh   (period from 15.01.2025)
together         308.5 kWh
```
<!-- /doc-claim -->

### Heating limit suggestion *(since v3.7.0)*

The heating limit (`hdd_base_temp`, default 15 °C) decides from which daily
temperature degree days count. The analysis recalculates the measured months with
every heating limit from 6 to 18 °C in half degrees and measures the spread like
the quality gate (section 9). It suggests the limit with the smallest spread whose
model also passes the base-load check — but only if it is **clearly** better:

```text
suggestion  ⇔  spread_new ≤ 2/3 × spread_today   (at least 33 % less)
               and spread_today − spread_new ≥ 3 percentage points
               and at least 12 measured, checked months
```

With two years of monthly values the robust spread varies by about a fifth of its
value; a third less is clearly above that, and the percentage points prevent
suggestions between two well-fitting models.

*Since v3.9.0 (GitHub #38, announced as 3.7.1)* the suggested limit must also match the measured
summer: its model may overestimate the summer months of the quality gate (the same
ones for every limit, section 9) by at most 10 % (`summer_ok` in the grid). A single
summer month varies by 10 to 20 % in everyday life, the mean over the summers of
several years much less. For the reporter, the model of the low limit suggested until
then was about a quarter above the measurements in July and August; such a limit is
no longer offered.

The limit applies **per meter** (`hdd_base_temp` on the meter, 6 to 22 °C like
the climate normal grid); the setting stays the default for all meters without
their own — the best limit differs from house to house. Degree days, heating
model, adjustment, balance estimate and forecast of this meter use it. It is never
applied automatically: from the Experienced level with a button in the analysis,
where it can also be undone; below that the sentence with the level note. With real
data the optimum lay far below 15 °C; an invented household of the same shape (base
load 6.5 kWh a day, heating only below 12 °C) shows a base load of 1.25 instead of
6.5 kWh a day at 15 °C and suggests 12 °C (`RealDataFollowUpTest`).

**A calmer grid (since v3.9.0, GitHub #38).** With two years of monthly values the
spread jumps by a quarter and more from one grid point to the next. For the
maintainer the minimum sat at a single limit in a narrow valley, and right there
the robustness step of the fit dropped a quarter of the months: the model fitted
the rest very well, and the look back at May to September was a third above the
measurement with this limit. Since then:

```text
smoothed(g)    = mean spread of all limits up to 1 °C either side of g   (five grid points)
eligible       ⇔ base load check passed, summer overestimated by at most 10 %,
                 May to September together overestimated by at most 10 %,
                 and the fit drops at most one month in ten (at least one) as a real
                 outlier (more than 10 % of a typical month off)
plateau        = adjoining eligible limits, smoothed at most 15 % above the best
suggestion     = the limit of the plateau closest to today's
much better    : smoothed ≤ 2/3 × spread today and at least 3 percentage points less
```

Nearly noise-free months (±2 %) also drop out of the fit when the spread is tiny,
but they lie within everyday noise and do not count as outliers. The plateau's
range is part of the suggestion (`range`): “Between 10.5 and 11.5 °C the model fits
about equally well” (`HeatLimitFollowUpTest`, also on a noisy series and on the
messy test household).

**Where the suggestion appears (since v3.9.0).** Under “To do” on the overview
(agenda `heat_limit`, recommendation of category `modell`) with before and after
and the effect on the expected balance and the advance payment suggestion of the
current contract, with “Apply (this meter only)” and “Not now”. “Not now” hides
exactly this state of the data (the suggested limit and the number of checked
months are part of the recommendation's ID); when a measured month is added, it
comes back. The same note appears on the balance card, in the forecast and in the
workshop when their estimate is uncertain because of a poor fit (`poor_fit`).
Applying works there at every level and can be undone; the analysis with the grid
and the reset stays from Experienced. **Heating oil and pellets** have their own
limit too (they spread their deliveries by the degree days of that limit), and so
do **meter groups** (`hdd_base_temp` on the group: the members use it for the sum,
the expectation of the sum comes from the heating model of the sum). There is a
suggestion for meters with readings and for groups, not for tanks (their months
are spread by degree days).

> **Replaced (deprecated since v2.8.0, still delivered):**
> `weather_adjusted` scaled the **entire** consumption with the HDD ratio — hot
> water included; a September was thus "adjusted" by 54 %. `delta_pct` compared
> with the mean of all months and therefore measured the season (January
> "+58 %"). Both fields remain in the API until the next major version; the
> interface no longer uses them.

### Effect of a measure (baseline date)

If a baseline date is set (F1011), the analysis compares the consumption per degree day
(slope `a` of the linear heating curve) before and after it. Since v2.8.0 with
statistical evidence:

```text
significant  ⇔  |a_after - a_before| / √(se_before² + se_after²) ≥ 1.96
95 % range of the change (delta method):
  Δ% ± 196 × √(se_after² + (a_after/a_before)² × se_before²) / a_before
```

`se` is the standard error of the slope. The interface states whether the
difference is supported or may lie within the noise — with few winter months that
is often the case.

**Without a heating curve (since v3.1.0).** Electricity, water and PV have no
slope per degree day. For them the app compares the daily average per calendar
month before and after the baseline date — only months that exist in both
phases (at least three):

```text
before/after per year = Σ (daily average of the month × days of the month) × 365 / Σ days
Δ%                    = (after − before) / before × 100
95 % range            = Δ% ± 1.96 × spread of the monthly ratios (after/before) / √n × 100
```

The difference is supported when the range does not include 0. The weather is
not adjusted here (`method: "seasonal_mean"`; the heating-curve variant is
called `hdd_slope`).

---

## 6. Forecast

`ForecastService` computes each forecast month with two estimators:

1. **Regression** of the selected model on the **normal** heating degree days of
   the month — from the climate normal, otherwise from your own temperature
   history,
2. **Seasonal profile**: the mean **daily rate** of the same calendar month
   (months with at least `min_days_period` days), times the days of the forecast
   month.

The blend is weighted with the regression `R²`, capped by `blend_max` (default
**0.80**):

```text
w        = min(R², blend_max)
Forecast = w · regression value + (1 - w) · seasonal value
```

Intuitively: if the heating curve explains consumption well (high `R²`), it
counts more strongly — but never more than 80 %. For **non**-HDD-relevant
utilities (electricity, water) the regression is omitted: a pure seasonal
forecast.

**Since v3.7.0 only where the heating curve knows something:** if there is a
measured seasonal value, the regression does not count in months with fewer
degree days than its smallest point (summer; the curve is fitted over heating
months only) and not if the heating model fails the quality gate (section 9) —
then `seasonal_only` applies. With a convex heating curve the line lay at zero in
summer; with weight 0.8 almost all the hot water was missing, about 23 % of the
year with real data, also in the quantity for comparison portals.

Since v3.9.0 the regression also does not count where it is flat: for the
change-point model below the knee (where it computes the fixed level b), for
the sigmoid up to θ₀ (where it computes the base load D). b is fitted to all
months below the knee, the transition months; June, August and September thus
got 80 % of the same level instead of their measured seasonal value.

**If a calendar month is missing from your own history** (anyone who starts in
May has no January yet), it comes from the heating model since v3.9.0
(`heat_model`): a × degree days of the climate normal at the meter's heating
limit + c × days. That holds where the model knows months this warm itself (at
least two of its points with at most 0.5 degree days per day more than the
month's normal). Otherwise the base load c is guessed there, fitted only to
heating and transition months, and the forecast uses the interpolated values of
the same calendar month (`seasonal_interpolated`) if there are any. The same
applies if the heating model fails the quality gate or its base load c lies
below half the mean daily rate of measured summer months (June to August); the
quality gate checks the base load only from two summer months on, this check
already with one. Interpolated values only count from gaps of up to 62 days:
within a gap the consumption is spread by days, not by weather, and a gap over
the winter carries heating consumption into July. If there are none, the month
comes from the heating model; if that is not reliable, with the measured summer
rate (June to August) as the base load if it is above c (`heat_model_summer`).
Without a
heating model it comes from the regression alone (`regression_only`), otherwise
from the daily mean of all months (`filled`).

Up to v3.7 the regression of the monthly totals came first. It is fitted only
over months with degree days and knows no days; the change-point model gave
every month below the knee the same level, that of the transition months (May =
July), and the straight line put summer months at its intercept. Up to v2.7 a
missing month got 0 degree days and the seasonal value 0 — January came out at
less than a tenth of the correct value.
`warnings` reports a short history (`history_short`) and a missing climate
normal (`no_climate_normal`).

**Interpolated months (since v3.7.0)** do not form the seasonal profile. If a
calendar month was never measured and no model helps (or the heating model does
not know months this warm, see above), the forecast uses the
interpolated values for it (`seasonal_interpolated`) — for a garden meter that is
not read in winter, that is better than the mean of the whole year. The warning
`interpolated` names the number of interpolated months and of readings; the daily
mean of all months (`filled`) holds for interpolated ones too. `history_short`
counts only **measured** calendar months: someone who reads twice a year for two
years has 24 monthly values but no measured month. The forecast workshop passes
the warning `interpolated` on; “Same as last year” takes interpolated months of
the previous year from the forecast, like missing ones.

**Annual amount of the last 365 days (since v3.9.0).** Without a weather link
(electricity, water) and without twelve measured calendar months the profile is
a patchwork: measured months from one year, interpolated ones as the mean of all
years. With real electricity data of almost only interpolated months the
forecast was consistently too low in retrospect; in the messy test household four
summer readings lowered the annual amount by over 5 % although consumption stayed
the same, and a year with 25 % more consumption came out as the mean of three
years (−13 %). Then:

```text
annual amount = consumption of the last 365 days (monthly values, the oldest pro rata by days)
month         = profile value × annual amount ÷ Σ profile values of the twelve forecast months
```

Between two readings the total of interpolated months is correct too. The
warning `level_last_year` names amount and period. Heating utilities keep
calculating with weather and heating model; with twelve measured calendar months
the own profile stays. If consumption changes in the middle of the year (new heat
pump), this amount also lags behind by up to a year.

**Share of the heating curve (since v3.9.0).** `blend_weight` is the weight by
model quality, `blend_effective` the part of the annual amount that really comes
from the heating curve. Months below the heating curve's points or with a failed
quality gate use the seasonal profile; up to v3.7 “heating curve share 80 %”
then stood next to “seasonal profile” in every month. A month from the heating
model (`heat_model`) counts fully towards the heating curve.

**Temperature offset** (what-if): a year that is δ warmer has exactly the heating
degree days of the heating limit `T_base - δ`. With a climate normal or your own
temperature history this is exact; only without both is the shift applied
linearly across all days of the month, as before.

### Uncertainty band

Per month and for the year:

```text
σ_month = √( (a × σ_HDD[month])² + σ_residual² )
band    = forecast ± z × σ_month

σ_year  = √( (a × σ_HDD,year)² + Σ σ_residual² )
```

`a` is the consumption per degree day, `σ_HDD` the spread of this month's degree
days over 30 years (climate normal), `σ_HDD,year` that of the annual total — a
cold winter affects all months at once, hence not the sum of the monthly spreads.
`σ_residual` is the noise of the heating model; for utilities without a weather
reference, the spread of the daily rate around the seasonal profile.
`z = confidence_band_sigma`, default **1.28 ≈ 80 %** of years (up to v2.7 the
setting had no effect).

**Since v3.7.0 only with a passed quality gate.** If the heating model fits
poorly (section 9), there is no band (`annual.low/high = null`,
`annual.withheld = "poor_fit"`) and the warning `poor_fit`: with real data the
80 % band hit in none of five look-backs, because the model itself was off. The
forecast workshop then shows neither band nor heating share and a range instead of
the advance payment — insulation and room temperature act on a heating share the
model does not know.

**Too little measured (since v3.7.0).** If the heating model only rests on the
reading intervals, or the quality gate cannot check it (fewer than 5 measured
months), there is no band either (`annual.withheld = "few_measured"`, warning
`few_measured`); balance and workshop give a range (section 10).

**Without a weather reference** (electricity, water) `σ_residual` is the pooled
spread of the daily rate per calendar month across the years, with Σ(n − 1)
degrees of freedom. Below 3 degrees of freedom there is no band
(`annual.withheld = "few_years"`): with one value per calendar month every
deviation is zero — up to v3.6 the band thus had zero width for water and ±1 to 2 %
for electricity with two years. Per month at least the calendar month's own spread
and 10 % of its value apply, the same floor as in anomaly detection (section 9).
The seasonal profile without a weather reference takes the **median** from three
values per calendar month: a holiday month at half its value then does not shift
the forecast; with two values the band of that month carries the disagreement of
the years. For heating utilities it stays the mean — there the value of a calendar
month is mostly the weather of its winter.

### Costs

In addition, the forecast projects the **costs** per month with the working and
base price valid at that time and the advance from the **effective** payment plan
(special payments "with effect" change it). After the end of the last contract,
that contract continues as an assumption — contracts usually renew — and these
months are marked (`contract_assumed`).

---

## 7. Efficiency class

`BenchmarkService` computes the specific heating energy demand:

```text
metric = (Σ heating kWh of the year) / living_area_m²     [kWh / (m²·a)]
```

and classifies it using the band limits (`efficiency_class_thresholds`, default
A+ up to 30, A up to 50, B up to 75, C up to 100, D up to 130, E up to 160, F up to
200, G up to 250, otherwise H). Since v2.10.0 a limit is **inclusive** ("up to
100" is C), as in Annex 10 of the GModG (Building Modernisation Act, formerly
GEG); previously a value exactly on the limit landed one class worse. The
limits stay the same from 1 Jan 2027: Art. 2 no. 54 of the Act of 23 Jul 2026
(BGBl. 2026 I no. 226) only changes the heading of Annex 10 ("to § 86(1)") and
its column header, "to leave the efficiency classes unchanged" (explanatory
memorandum, Bundestag printed paper 21/6278, p. 122).

**Classes only for full years (since v2.10.0).** If the reference year covers
fewer than 360 days, there is no class, and a note says that the figure only
applies to the measured period. Anyone who started in June used to get a dream
class for their half year without a winter.

**Two figures (since v2.10.0).** The house figure above stays as it is:
consumption per m² of living area, as measured. Alongside it there is a
**certificate-style** figure (`certificate`):

```text
AN      = living area × 1.2      (× 1.35 for residential buildings with up to two dwellings and a heated basement,
                                 § 82(2) GModG, formerly GEG; in the app a detached or terraced house)
E       = Σ heat sources: weather-adjusted annual consumption, fuels depending on the procedure (below)
metric  = E / AN  (+ hot water surcharge with decentralised hot water, depending on the procedure)
```

**Which procedure (since v3.5.0).** On 1 Jan 2027 the way a consumption
certificate is calculated changes (§ 82 GModG as amended by Art. 2 no. 32 of
the Act of 23 Jul 2026, BGBl. 2026 I no. 226; in force under Art. 9(2)). The
app calculates the figure **as if the certificate were issued today**: up to
31 Dec 2026 with the previous procedure, from 1 Jan 2027 with the new one —
for every reference year. What counts is the date of issue, not the period of
the data; the Act itself distinguishes old and new certificates that way
(§ 112(3) GModG as amended: certificates "issued before 1 January 2027"). The
API names the procedure in the field `rules`.

```text
                      up to 31 Dec 2026 (geg2024)          from 1 Jan 2027 (gmodg2027)
fuels                 net calorific value: gas × 0.906     gross calorific value: gas as counted (× 1)
                      (announcement of 29 Mar 2021,        ("fuels are to be taken into account at
                      BAnz AT 16.04.2021 B1, section 2)    their gross calorific value", § 82(2) sentence 2)
decentral hot water   + 20 kWh/m²·a (§ 82(2))              + 16 kWh/m²·a (§ 82(2) sentence 3)
data period           36 months (§ 82(4))                  "annually over a period of two years"
                                                           (§ 82(1) sentence 2) = 24 months
```

District heating, heat and heat-pump electricity are not fuels and are never
converted. The app counts **heating oil and pellets** at their net calorific
value (kWh per litre or kg). The announcement gives the factor to the gross
calorific value only by reference to a standard that is not freely available
(DIN V 18599-1, table B.1); from 2027 they therefore stay at the net
calorific value, and the API lists them in `fuel_basis_approx` as an
approximation — the figure is somewhat too low for them. A gas-heated house
with the same consumption gets a figure about 10 % higher from 2027
(1 / 0.906) with the same class limits, so the same home can land in a
different class.

Before 1 Jan 2027 the overview shows under the figure what the new procedure
changes and which figure it would give (API: `upcoming`).

The adjustment runs month by month with the heating model (`heat_adjusted`)
when every month of the year has such a value — the normal case for gas and
district heating with a heating model. Otherwise (heating oil, pellets, heat
pump, months without a model or before a baseline cut) it is adjusted over the
year with the climate normal (heating share only, VDI 3807). Without a climate normal the value
stands as measured and is marked as such. This is **not a consumption
certificate**: that covers the whole period (36 months, from 2027 two years)
with the climate factors of the DWD (German Meteorological Service), from 2027
also normalised to the usage conditions of DIN/TS 18599-10 (§ 82(3) as
amended); the app calculates one reference year and does not reproduce the
normalisation. The settings *Heated basement* and
*Decentralised hot water* and the role *Heat pump (heating electricity)* on an
electricity meter (up to v3.0 the flag *Heating electricity (heat pump)*) feed
into it — with this role, a heat-pump house gets a figure too. Since v3.1.0
**heat** counts as well, but only meters with the role *Home consumption*
([Heat](15-waerme.md#4-efficiency-figure)).

**Since v1.4.0, separated per heat source.** A house usually heats with one
source in reality; summing all heating types would yield a nonsensical class. The
report shows `per_source` (class per source), `primary` (the largest) and
`combined` (the sum — only meaningful with deliberately combined heating
operation such as a pellet base load + a gas peak load).

---

## 8. CO₂

```text
CO2 = consumption × CO2 factor
```

with a utility-specific factor (`co2_gas`, `co2_strom`, …), relative to the unit
in which the app counts. Since v2.10.0 every default has a source:

| Factor | Default | Source |
|---|---|---|
| Gas | 182 g/kWh | BAFA information sheet on CO₂ factors (2026): 201 g/kWh relative to the **net calorific value**; the app counts gas by gross calorific value, hence × 0.906 |
| Electricity | per year, 2015–2025 (2025: 344 g/kWh) | German Environment Agency (UBA), emission factor of the electricity mix (`co2_strom_years`); after the last year its value applies, before that `co2_strom` (380) |
| Heating oil | 266 g/kWh | BAFA, relative to the net calorific value — which is how the app calculates heating oil |
| Pellets | 36 g/kWh | BAFA, CO₂ equivalents including the upstream chain (up to v2.9: 26) |
| District heating | 280 g/kWh | BAFA flat rate; the value of your own network is available from the supplier (up to v2.9: 180) |
| Water | 350 g/m³ | rough guide value without a documented source |

Up to v2.9 a single value applied to electricity for all years, and the gas
factor referred to the net calorific value while the app counts gross-calorific
kWh (+10 %).

**Existing installations keep their figures.** The migration to schema 1.6.0
pins the previous default in every installation that never saved one of these
values (Lesson 36: an update does not change a figure the user has not touched
themselves). The settings then show "Newer default values available" with the
old and the new value — they are only applied at the push of a button. The same
applies to the water reference (127 → 122 L per person and day, BDEW 2024). New
installations start with the new values.

**PV** avoids CO₂ instead of emitting it: generation and feed-in are shown as
"avoided", and only once in the annual report
([PV](12-pv.md#5-co₂-as-avoided)). Since v3.1.0 your own avoidance factor can
apply instead of the electricity mix (`co2_pv_avoided`).

---

## 9. Anomalies

`AnomalyService` flags months whose consumption deviates clearly from the
**expectation for exactly this month**. Since v2.8.0:

| Utility | Expectation |
|---|---|
| Gas, district heating | `expected_heat` from the heating model (section 5) — in summer that is the base load |
| Electricity, water, PV | daily rate of the same calendar month in **other** years (median), in the first year that of the two neighbouring months — times the days of the month |
| Heating oil, pellets | no anomalies: the monthly values are distributed by degree days, so any "deviation" would be an artefact of the distribution |

The month being checked is never part of its own expectation (leave-one-out). Up
to v2.7, a +60 % March with one year of history was compared with a mean that
contained it, and heating utilities got an expectation of 0 in summer — every
summer was an "outlier".

The spread is estimated **robustly** (median and MAD of the residuals instead of
mean and standard deviation — otherwise a single outlier inflates the standard
deviation and hides in it), with a floor of 10 % of the expectation or of a
typical month:

```text
r       = actual - expected
σ       = max( 1.4826 × MAD(r),  0.10 × max(expected, typical month) )
z       = (r - median(r)) / σ
anomaly ⇔ |z| ≥ anomaly_threshold      (default 2.0)
```

The floor prevents a mere +5 % from being reported as "6σ" when the data is very
even: at 2σ, only what goes beyond about 20 % of a typical month is reported. Not
checked are months with fewer than `min_days_period` days, months with a meter
swap, months before the baseline date and, since v3.7.0, **interpolated months**
(section 1) — their value is the daily rate of a longer reading interval, a
"deviation" from it would be an artefact of the spreading; with fewer than 5
usable months, nothing is checked at all.

**Quality gate (since v3.7.0).** The linear heating model fits a curved heating
curve poorly; the detection then mostly measures the model's own error, and an
empty table would not mean "all is well". The app therefore checks two things,
both over measured months only:

```text
ratio            = σ_robust / average measured month   (mean of the checked months)
base load        = expectation / consumption of measured summer months
                   (no degree days at 18 °C, otherwise June to August; at least 2 months;
                   measured as the median of the daily rates)
base load c      = c × days / consumption of the same months   (since v3.9.0, the lower bound)
model_quality    = poor if ratio > 15 % or base load outside 0.5 … 1.5
                   (since v3.9.0 the lower bound uses base load c, the upper bound the base load)
detect_floor     = anomaly_threshold × max(σ_robust, 10 % of the typical month)
```

**Lower bound with the base load itself (since v3.9.0, GitHub #38).** Up to v3.7.0
the lower bound also measured the whole expectation of the summer months. At high
heating limits `c` drops to zero, but the cool summer days get degree days, and
`a × HDD` lifted the expectation back above half of the measurement. For the
reporter the check failed in v3.7.0 between 14 and 16.5 °C and passed again at 17
to 18 °C. The fixed summer reference alone (below, announced as 3.7.1) did not
change that, because the expectation itself is not monotone in the limit: in the
messy test household it then failed from 12.5 to 17.5 °C and passed at 18 °C. Now the lower bound
checks `c` (`base_load.base_ratio`, `base_per_day`), the upper bound still the
whole expectation; the limits that pass form one contiguous range.

**Recurring months (since v3.9.0).** A calendar month reported in the same
direction in at least two years and on the same side of the expectation in every
checked year is a **pattern**, not an event (`anomalies[].pattern`,
`pattern_years`): with a curved heating curve, April and October lie below or
above the straight line every year. The analysis combines them into one line per
month and points to the heating limit; R1 and R4 no longer turn them into
recommendations.

**The same summer for every heating limit (since v3.9.0, GitHub #38, announced as 3.7.1).** Up to v3.7.0
the summer months were those with HDD ≤ `min_hdd_regression` — calculated with the
heating limit of the model under test. With a low limit, shoulder months with real
heating demand thus counted as summer; the reference rose, and a model with too high
a base load passed. Now they are measured months without a single degree day at the
top of the grid (18 °C, `hdd_top` of the monthly row); if there are fewer than two —
the rule in central Europe, almost every July has cool days —, the measured months
June to August, the three warmest in all country profiles. Every heating limit is
checked against the same months (`base_load.reference`, `reference_months`).

With `poor`, the anomaly table says so, names the limit `detect_floor` below
which it detects nothing, for the base load also model and measurement per day,
and points to the heating limit (Household › Utilities › Physical
constants, from the Experienced level). A well-fitting model detects at 2σ from
20 % of a typical month; above 15 % only from 30 %, one and a half times as
late. 15 % is also the bound ASHRAE Guideline 14 names for calibrated models on
monthly data. The spread is measured against the **mean** of the measured
months, not against the detection's typical month: its median of the
expectations drops the summers of a model with base load 0, and the model would
look about a quarter better than it is. A convex heating curve pushes the base
load `c` almost to zero; the second check catches that even when the spread
stays just below 15 %. Summer consumption varies by 10 to 20 % in everyday
life, well inside the band. The model itself stays unchanged in v3.7.0.

What follows from `poor`: the forecast uses the measured months and shows no band
(section 6), the balance gives a range instead of an advance suggestion
(section 10), the forecast workshop shows neither band nor heating share, and the
analysis — if it finds a clearly better one — suggests another heating limit
(section 5). Since v3.7.0 **R1** also reports nothing, and the annual report makes
no weather-adjusted comparison (no adjusted tile, no “colder or more consumed?”,
“–” instead of the adjusted values in the appendix); a note stands in their place.
If the anomaly table still has rows, the sentence above it says that they may just
as well show the model's error — up to v3.6 it spoke of an empty table even then.

The recommendations build on this: **R1** (over-consumption for the given
weather) measures gas and district heating against the heating model with the
same spread and floor (threshold `recommendation_anomaly_sigma`); **R4** reports
the "high" anomalies of the utilities without a weather reference — PV excluded,
since a high-yield month is no warning sign. **R2** (trend) compares the
weather-adjusted values (`heat_adjusted`) of the last twelve months with the same
calendar months of the previous year as soon as at least nine such pairs exist.
R1 and R3 (summer consumption of the heating) leave interpolated months out; R2
does not — twelve months together are not changed by the spreading, and the
adjustment is additive per month. **Since v3.7.0, R1, R3 and R4 only report
months of the last 24 months**; the anomaly table of the analysis still shows
all of them. An outlier from three years ago is no longer something to act on,
and “Hide for 30 days” should not bring it back every month.

**Since v3.9.0, R4 only reports a month if the same calendar month was measured
in an earlier year** (`prior_same_month` in the anomaly table). Without it the
expectation compares with the neighbouring months: the first heating month of a
new heat pump (October against September) counted as an anomaly. Members of a
meter group, such as HT and NT of a heat pump, are checked by R4 as the group,
with one recommendation per group; if a utility has several meters or groups,
the title names it (“Electricity · Heat pump Oct 2025: …”).

**Since v3.10.0, R4 checks a parent meter with its own consumption** (measured
minus its sub-meters, also without a contract of their own; measuring roles such
as the battery do not count). Until then a spike of the wallbox also showed at
the house meter that measures it too. R4 checks the sub-meter on its own, and the
text at the parent meter says which sub-meters it leaves out. A month in which an
installed sub-meter is not measured on all days of the parent meter (installed
mid-month, a missing reading) does not count there; its remainder would be too high.

Anomalies are hints, not judgements — a move, a new heat pump or a faulty meter
produce them alike.

---

## 10. Balance to date

For contracts with advances (gas, electricity, district heating), the balance
card computes **by calendar up to today** since v2.8.0, like the annual
statement:

```text
Cost to date       = working price × measured consumption     (up to the last reading)
                   + working price × estimated consumption    (last reading → today)
                   + base price, day-exact, up to today
                   - bonuses up to today
Advances paid      = advances per payment plan, due at the start of the month,
                     up to and including the current month
                     (with “full payment on the due day”: every payment whose day has come)
Balance today      = cost to date - advances paid + special payments (net)
Expected at end    = balance today + estimated remaining cost - remaining advances
```

Up to v2.7, costs **and** advances only counted for months with a reading. Anyone
who had last read the meter in March saw a balance made up of three months in
September, while the bank had long since debited nine advances.

**Counting advance payments: pro rata or full payment (since v3.13.0).** If a
contract starts or ends mid-month, the app counts that month’s monthly advance
payment **pro rata** by the contract days by default. Many suppliers, however,
debit the **full payment on its due day**. One setting covers all contracts
(Household → Utilities, “Counting advance payments”,
[`advance_counting`](../referenz/einstellungen.md#counting-advance-payments-v3130)):
with **“Full payment on the due day”** every monthly row of the payment plan
counts a full payment on each due day within the contract (start and end
included), with the amount that applies on that day. If a month has no such day
(1 to 31), its last day applies (31 means 28 or 29 February). Advance payments
with due dates (every two or three
months, dates from the bill) count in full on their day either way. Invented
example (`AdvanceDueDayTest`): €90 a month, due on the 1st, contract from 1 Jan
to 14 Jul, costs €600:

<!-- doc-claim: advance-due-day-example (AdvanceDueDayTest) -->
```text
pro rata        6 × €90 + €90 × 14/31 = €580.65   to pay  €19.35
full payment    7 × €90              = €630.00   credit  €30.00
```

**The rule applies to every partial period,** not only in the month of the
change: the balance card, monthly rows, forecast, billing year, “Check bill”,
workshop, annual report and the values for Home Assistant and the AI count a
payment in full as soon as its day has come.

- **Current month:** with a due day after the 1st, “Balance today” moves by one
  payment on the due day; until then the current month’s payment does not
  count yet (pro rata, the current month counts in full).
- **“Balance on ‹reading›”** counts the payments before the reading day (below).
- **A billing year that starts mid-month** gets that month’s payment in full or
  not at all, depending on its day.
- **“Expected at settlement”** counts the same twelve payments over a whole billing
  year. It differs when the contract starts or ends mid-month within it, or when
  the advance payment changes mid-month.
- The card names the next due date **after today:** on the due day it is already
  the following one, because “Balance today” counts that day’s payment. The
  advance suggestion works per payment up to the bill.

**A payment on the day of a reading belongs to the next period.** A reading on
day D is the boundary **at the start** of D: the pro rata part counts up to the
day before, and a full payment or a due date on day D likewise counts only in
the next period, on every day of the month alike. The annual bill works the same
way: it counts the advance payments due within the billing period. “Balance on
‹reading›”, the tile “Advances … to …” and the billing year follow this rule;
“Balance today” counts the payment on the day itself. **Exception as in the
billing year:** if the reading falls on the last day of the period (such as the
final reading on the last day of the contract), that day counts, including a
payment due that day; card and final bill then count the same. *(since v3.13.0)*
The billing year counts a final reading on the last day of the contract in the
same way, also without an entered final bill. Until then it ended the day before:
with €90 as a full payment on the 15th and a contract until 15 July it counted €540
instead of €630. Invented example
(`AdvanceDueDayTest`): €90 due on the 1st, billing year equal to the calendar
year, annual reading on 1 Jan 2026:

<!-- doc-claim: advance-reading-day (AdvanceDueDayTest) -->
```text
billing year 2025     12 × €90 = €1,080.00   payment of 1 Jan 2026 not included
balance today 2026     1 × €90 =    €90.00   the payment of 1 Jan 2026
```

**Before switching:** whoever booked the full payment of such a month as a
special payment (extra advance payment) following the advice from v3.12.0
counts it twice afterwards; delete that special payment then. An advance
payment with due dates stays as it is.

**The estimate** for the gap and for the remainder runs per day: for gas and
district heating with the heating model (`a × HDD + c`, with the measured daily
temperature, for days without a value with the climate normal), otherwise with
the daily rate of the same calendar month. If the most recent measured months (up
to six full ones from the last twelve) lie clearly above or below the model — a
new heating system without a baseline date, changed behaviour — the estimate follows
this level (`projection_factor`, limited to 0.5 to 1.5).
Since v3.7.0 only **measured** months count for this (section 1), and the daily
rate of a calendar month comes from measured months as long as there are any;
only otherwise from interpolated ones. The heating model is the same as in
section 5, so with few readings also the one over the reading intervals.

**The same trust rule as the forecast (since v3.9.0).** The card only estimates
with the heating model when it passes the quality gate and its base load is not
below half the measured summer rate (like the forecast, section 6). Otherwise,
like the forecast, it takes the calendar month: measured, otherwise interpolated
from short gaps; only where there is none, the heating model with the measured
summer rate as base load. In the messy test household June to August used to be
0 kWh (base price only); the measured values were 157 to 187 kWh.

**A width even for a certain estimate (since v3.9.0).** When the heating model
passes the quality gate, the estimate is not “uncertain”, but it is not exact
either: the card names the balance to the euro (“≈”) and a width next to it
(`projection_band`, 80 %):

```text
half width = 1.28 × √( Σ (a × heating factor × σ_HDD,month × share of future days)²
                      + Σ (σ_model × share of estimated days)² ) × price per kWh
```

The weather counts for the days from today, the model's spread for every
estimated day since the last reading. Up to v3.7 every range disappeared once the
quality gate was passed (for example after the heating limit), even with nine
estimated months. The advance suggestion stays.

**Two factors (since v3.7.0).** The factor only acts on the part it comes from:
months whose expectation is less than 30 % heating calibrate the base load
(`projection_factor_base`), the others the heating share
(`projection_factor_heat`) — each with at least two months, otherwise 1, each
limited to 0.5 to 1.5:

```text
factor_base    = Σ consumption ÷ Σ expectation            (months with hardly any heating)
factor_heating = (Σ consumption − factor_base × Σ c × days) ÷ Σ a × HDD   (heating months)
day            = a × HDD × factor_heating + c × factor_base
```

With real data, the single factor up to v3.6 came from summer and shoulder months
and scaled the whole winter estimate along with them. `projection_factor` is now the
effective factor (estimate ÷ estimate without calibration). **If the heating model
fails the quality gate, it stays one factor for the whole:** the split assumes a
model that separates base load and heating correctly — with real data the model's
base load was about a tenth of the measured summer, the base-load factor stuck at
1.5 and the heating share from shoulder months pushed the winter down. The estimate
is uncertain anyway then (`poor_fit`); a clamped partial factor counts as
`factor_clamped` (`factor_part`: `base`, `heat` or `both`). Without a heating model
it stays one factor; the daily rate of a calendar month there is the median from
three values (as in the forecast, section 6).

**Advance suggestion:** if the expected balance deviates noticeably, the card
suggests an advance that evens it out by the bill (since v3.9.0 the last day of
the running billing period, below):

```text
suggestion = max(0, rounded( current advance + expected balance / remaining months ))
```

The breakdown on the card (`energy_cost_to_date`, `base_to_date`,
`bonus_to_date`) adds up to the total; the estimated part is shown below it with
the date of the last reading.

**Uncertain instead of falsely certain (since v3.7.0).** If a factor sticks at
a limit (`factor_clamped`: the recent level lies below 0.5 or above 1.5 of the
model), too little is measured to check the heating model (`few_measured`: it only
rests on the reading intervals, or the quality gate cannot check it), or the
heating model fails the quality gate (`poor_fit`), the app does not know whether
its estimate holds. There is then no single suggestion (`suggested_advance = null`)
but `projection_uncertain` with reason and range. The same estimated energy is
calculated with other assumptions:

```text
factor clamped:     with the unclamped factors and with 1 (the recent level fully or not at all)
too little measured: × 0.5 and × 1.5 (the whole calibration range)
poor model:         every assumption additionally × (1 ± ratio of the quality gate);
                    if the base-load check fails, also with the measured summer base load
                    (`base_load_per_day`), since otherwise the model puts summer days near zero
range               = expected balance + (energy_assumption − estimated energy), smallest to largest
advance             = current advance + range / remaining months
```

<!-- doc-claim: group-billing-year (GroupReadingsDifferTest) -->
**Group whose members were read at different times (since v3.12.0).** The group
counts as measured up to the **earliest** last reading of its members. From there on
the app estimates the whole group; what the member read later has already measured
after that day does not count on top, otherwise those days would be in the balance
twice. Daily rates and calibration also come only from months in which all members
are read; a month without one member would otherwise look like lower consumption.
If the readings are **more than 62 days** apart, the balance is marked uncertain
(`group_readings_differ`): the range gives the days without any reading ± 50 %. The
balance of measured values only (`balance_measured`) ends at the earliest reading
anyway, and *(since v3.13.0)* so does the group's **billing year**: one rule for both,
with the same balance (until then it ran to the latest reading, and the member read
earlier lacked the days in between). A reading entered as estimated counts as
measured in neither. **Reading all members on the same day** makes the estimate
unnecessary.

*(v3.14.0)* What the member read later has measured after the earliest reading is the
**lower bound** of the estimate: if the estimate of the whole group for the days from
the earliest reading up to today lies below it (for example because that member uses
more since then), the app raises those days to the measured amount. “Costs to date”
thus never lie below the measured costs, and balance, expectation and range contain
what is measured. Up to v3.13 the estimate could lie below it, also with readings up
to 62 days apart.

Without a heating model (electricity, water) there is neither a quality gate nor a
heating share carried forward over the year; a calendar month never measured takes
the daily rate of its reading interval. If nothing is left to estimate (billed,
ended: no estimated quantity), the estimate counts as certain — decided by quantity,
not by euros, so that a contract without a unit price does not silently count as
certain; an advance range with equal ends (“between 0 € and 0 €”) is dropped.
Contract status, summary (also for Home Assistant), balance card, annual report and
workshop show the same flag; where it is set, only the range appears instead of an
amount (balance card, “Expected on …” under costs & contracts, contracts table).

With real data the suggestion with a clamped factor was about a third too low;
following it would have meant paying about a quarter of the annual costs on top,
and the annual report made it task no. 1. Card, annual report (a note instead of
a task; the status light takes the unfavourable end of the range and, while an
estimate is uncertain, shows no “Advance payments fit”) and forecast workshop now
show the range with the reason; the explainer “Where does my money go?” gives cost
and result as a range.

Up to v3.7 workshop and card calculated the balance differently. Since v3.9.0
there is one projection for both ([below](#one-projection-for-balance-and-workshop-since-v390)).

**Superseded (since v3.7.0).** If a follow-up contract begins while a contract
is still running (open or with an end after that), the follow-up contract
applies from its start (latest start wins). Advance payments, standing charge and
balance of the old contract end the day before (`superseded_on`); its stored end
stays as it is. Up to v3.6 its advance payments kept counting in the balance up to
today — the balance was about one annual amount too favourable. This also holds
for a follow-up contract lying **entirely inside the old one**: the old one does not
resume afterwards; after the end of the follow-up contract, that one continues as an
assumption (§ 309 No. 9 BGB). Only a contract of the same meter or group can
supersede — two meters with their own contracts (dual supply) and shadow contracts
supersede nothing. Contracts without a successor and gapless chains stay unchanged.

**Price missing (since v3.7.0).** If a contract has no unit price, costs and
balance contain only standing charge and advance payments. Contract status and
billing year both say so (`price_missing`) instead of showing two different,
equally wrong balances. *(Since v3.13.0)* The same rule as for the months: if a
price per reading (or, for a group contract, a price per register) carries the
months, nothing is missing.

<!-- doc-claim: reading-price-section (ReadingPriceSectionTest) -->
**Price per reading (the same everywhere since v3.13.0).** If a contract has no
unit price on a day (for water no drinking water price), the app calculates with
the **price at the reading**. A section between two readings takes the price of
its **first reading**, or, if that has none, the one of its **last**; from a
reading with a price on it applies until a reading names a new one. If the first
price is at the reading of 1 May, the section up to it (from the reading of
1 April) already has that price, the sections before do not. The same rule holds
in the months, on the balance card, in the billing year, in “Check bill” and in
the AI interface. Up to v3.12 billing year and “Check bill” then only counted
the standing charge and the advance payments.

### One projection for balance and workshop *(since v3.9.0)*

Balance card, Costs & contracts, annual report, “Where does my money go?” and the
forecast workshop calculate from the same projection with the same billing date.
The period is the running one of the billing periods (cut-off date
`billing_cycle_anchor_<utility>`, bills, supplier switches; without a cut-off
date the calendar year), also without a captured bill:

```text
balance from  = max(contract start, period start), after a bill the day after it
balance to    = min(contract end, period end)
billing date  = last day of the period (settle_on); if the contract ends earlier without
                a successor contract from the same supplier, its last day (final bill)
workshop      = sum of the card balances; the scenario only changes the days from today to the bill
```

One date for every view: the **last day** of the period (31.12.2026), not the
day after. A superseded contract ends on the day before its successor. In the
period, only **additional advance payments up to the contract end** count among
the special payments, as in the billing year; refunds and back payments settle
an earlier bill and do not count. Since v3.15.0 this also holds for a contract
that starts with its period or within it; up to v3.14 only in a period that is
only partly covered. Up to
v3.8 the card counted from the contract start without a captured bill: in the
messy test household it showed about €1,163 credit as of 01.01.2027 next to €357
as of 31.12.2026 in the workshop, outside the card's range. Contracts outside the
running period (billed, past) still calculate over their own term.

**No catch-up amount shortly before the bill.** With fewer than three advance
payments left until the bill (`months_left`), the card suggests no catch-up
amount (`suggestion_withheld: "short"`): putting the shortfall on one or two
payments multiplies them (test household electricity: €208 instead of €75), and
the bill settles the rest anyway. Instead it names the advance that fits going
forward (`advance_ongoing`):

```text
ongoing = rounded( estimated cost of the 12 months after the bill / installments per year )
```

*(described since v3.10.0, #38)* The rule is the same for an amount due and a
credit. A credit spread over one or two payments pushes them close to zero,
although the bill settles the rest anyway and the ongoing need applies again
afterwards. The sign of the projection only decides the direction of the
suggestion, not whether there is one. With exactly three payments left the card
still spreads: the bound is strict, the suggestion only goes away below it.

<!-- doc-claim: advance-short-credit (OneProjectionTest) -->
```text
cost €40 a month, advance €50        credit of the period 12 × (€40 − €50) = −€120
two payments left until the bill     no suggestion, ongoing €40
exactly three payments               €50 + (−€120) ÷ 3 = €10
```

Installments per year: as many as the payment plan has in the year after the
bill, so 12 for a monthly advance, 6 every two months, 4 every three months and,
with entered due dates, their number. Ten due dates instead of twelve months
raise the ongoing advance (€480 a year: €48 instead of €40); it is therefore not
comparable between plans with a different number of installments.
*(since v3.9.0)* With a rhythm, suggestion and ongoing advance apply
per installment, and the texts name the rhythm (“about €152 instead of €165 every
2 months”); up to v3.7 a monthly amount stood next to the amount per due date.

### Balance in one piece *(since v3.10.0)*

**Measured and estimated kept apart (GitHub #49).** The card’s balance only
counts what is measured up to the last reading (`balance_measured`) and reads
“Balance on ‹reading›” (with a reading from today, “Current balance”). The
estimate up to today is a second line below it; the forecast stays under
“Expected at settlement”:

```text
measured until  = last reading (exclusive, like the monthly rows; since v3.13.0
                  inclusive when it falls on the last day of the period)
cost            = working price of the measured monthly rows
                + standing charge day-exact [balance from, last reading)
                - bonuses of the months with measured days
advances        = plan pro rata by days (the started month only for its measured part);
                  installments with a rhythm in full if their day is before the reading
                  (with “full payment on the due day” every payment, since v3.13.0)
balance on …    = cost - advances + special payments before the reading
second line     = balance today (current_balance) = balance on …
                  + estimated consumption + standing charge − advances + special payments since the reading
```

The second line thus works from the measured balance to today (“Estimated up to
today: … Since the reading on …: consumption … (estimated) and standing charge
…, against advances …”). Without a measured day in the period (for example a new
contract without its own reading) the column reads “Balance today (estimated)”.

The tile “Advances … to …” adds up the monthly rows of the calendar or billing
year up to the last reading. Card and tile therefore end on the same day and both
name their start (“Measured from 01/01/2026 up to the last reading on
07/10/2026”, “Advances 01/01/2026 to 07/10/2026”). If the contract starts on
1 January and there are no special payments, both are equal; otherwise they only
differ in their start. If the card’s balance (cut-off date, contract change, bill)
only starts within the calendar-year tile, the tile shows no second “balance” but
“Balance: see the balance card, it counts from …”. Up to v3.9 the card counted from the contract start up to
today with estimated days, the tile the calendar year up to the reading; with a
contract that started the year before, two balances with opposite signs stood
side by side (discussion #42). Invented example (`BalanceMeasuredTest`): 10 kWh a
day, 10 ct, standing charge €12, advance €100, contract from 01/01/2026, last
reading 07/10/2026:

<!-- doc-claim: balance-measured-example (BalanceMeasuredTest) -->
```text
working price  279 days × 10 kWh × €0.10     = €279.00
standing       9 × €12 + €12 × 6/31          = €110.32
advances       9 × €100 + €100 × 6/31        = €919.35
balance on 07/10 (without special payments)  = −€530.03 (credit), like the tile
```

**Width everywhere (since v3.10.0).** A reliable estimate has a width even
without a trustworthy heating model (electricity, water, heating types after M5):
the spread of the **measured** monthly quantities per calendar month around the
value the estimate uses, but at least 10 % of the estimated quantity per month
(the same floor as the forecast band and the anomaly detection).

```text
σ_month    = √( Σ ((rate − rate of the calendar month) × days of the month)² / Σ (years per month − 1) )
             measured months only; spread-out months (long reading gaps) do not scatter
per month  = max(σ_month × factor × share of estimated days, 10 % of the month’s estimated quantity)
half width = 1.28 × √( Σ per month² ) × price per unit
```

Without a weather part the sentence reads “Depending on the estimate …”. Without a
measured spread (one year per calendar month, or only spread-out months) only the
floor counts; the sentence then reads “Too few measured months, depending on the
estimate …”. Spread-out months do not count as spread, because evenly spread
values hardly scatter: whoever reads once a year would otherwise get almost no
width although almost a year is estimated. Invented examples
(`ProjectionBandRatesTest`), the whole year estimated, 10 ct:

<!-- doc-claim: rates-band-example (ProjectionBandRatesTest) -->
```text
8, 14 and 11 kWh a day in three years, read monthly:
  1.28 × 3 × √11,111 × €0.10 = €40.48 (spread above the floor)
10.9, 11.1 and 11.0 kWh a day, read monthly or once a year:
  1.28 × 1.1 × √11,111 × €0.10 = €14.84 (floor, the same for both)
```

The same width (`projection_band`, one source) appears on the balance card, the
beginner overview (“Is my advance enough?”), “Where does my money go?”,
Costs & contracts and the annual report (“Depending on the weather and the
estimate, between … and …”). Up to v3.9 the band was only on the card and only
for heating types.

**Monthly costs like the card (since v3.10.0).** The workshop estimates its base
case per month with the same daily estimate as the balance card (calibration
factor included, `estimatedMonths`). Up to v3.9 it took the forecast’s monthly
quantities without the factor; with a poorly fitting heating model the monthly
costs were about a tenth off the card’s balance path. The table “Forecast in
detail” stays the forecast with its own rules. So that both are not called the
same, the workshop’s base case reads “Like the balance card (calibrated)”, and a
sentence under “Forecast in detail” says by how much the calibration factor
shifts the card’s quantities (from 2 %).

**One bill, several contracts (since v3.10.0).** If the contract changes within
the running billing period at the same supplier (new tariff, price status as a
new contract), one bill at the end of the period settles both parts. The card then
shows the sum under “Expected at settlement” (`settle_balance`) and names the
other contract with its period and balance; the advance suggestion uses the sum.
Up to v3.9 the part of the earlier contract was missing; one day before the end
of the period the estimate was off the bill by that whole balance, although
almost all days were measured. Invented example (`PeriodEndEstimateTest`): 10 kWh
a day, contract A until 30/06 at 10 ct, B from 01/07 at 12 ct, €60 advance and
€12 standing charge each:

<!-- doc-claim: settle-example (PeriodEndEstimateTest) -->
```text
bill 2025  = 181 × €1.00 + 184 × €1.20 + 12 × €12 − 12 × €60 = −€174.20
up to v3.9 = only B: €220.80 + €72 − €360                    =  −€67.20
```

All views take the same sum (`expectedBalance`): card, Costs & contracts, beginner
overview, “Where does my money go?”, the sentence above “Forecast in detail”, the
heat-limit hint, the workshop, the annual report and Home Assistant
(`projected_end_balance_total`). The card then also counts measured and up to
today across all contracts of the bill (`settle_measured`, `settle_today`). The
range of the sum is built from the ranges or bands of all parts (`settle_range`);
if one part is uncertain, so is the sum (`settle_uncertain`, then no single advance
suggestion). If another contract is mostly estimated, its balance shows with “≈”,
if it is uncertain, as a range. If the contract ends at the bill and a successor
is entered, the card no longer names an advance “right after that” from its
prices.

Checked without a difference: price changes within the contract (working price,
standing charge, advance) and a price change between two readings. How a supplier
splits an uneven quantity across price sections (for example by degree days)
cannot be checked without the bill. **The app splits costs, balance and billing
year by days, also since v3.14.0**, where the monthly values are spread by the
weather ([Spread by the weather](#spread-by-the-weather-since-v3140)): similar to
the degree-day method suppliers use, not identical, and only for showing the
months.

### Day-exact like the bill (since v2.9.0)

Contract and prices apply **from their own day**, not from the first of the
month. A month is split at every contract start and end and at every effective
date of the working prices, base prices and advances:

```text
Working price  per segment: consumption on the segment's days × price of that day
Base price     monthly amount × days of the segment / days of the month
Advance        monthly amount on the first contract day of the month,
               pro rata to the contract days in the month
               (default; with “full payment on the due day” a full payment
               on every due day within the contract, since v3.13.0, section 10)
```

Up to v2.8 the contract valid on the first of the month applied to the whole
month: a switch on the 15th charged all of June at the old price, and a price
increase on 15 March only took effect in April. If two contracts fall within one
month, the monthly row belongs to the one with the most days; both parts are
listed in `contract_parts`, and each contract's balance counts only its own
part.

**Without cancellation a contract runs on.** If a contract ends without a
successor starting, the app keeps calculating with its last prices and advances
(`contract_assumed`) — just as the supplier does. Up to v2.8, consumption after
a forgotten contract end cost €0. Anyone who has cancelled clears the "Renews
unless cancelled" checkbox on the contract (`auto_renews: false`). The balance
runs up to the next billing date. Since v3.11.0 a price change entered after the
end (for example from a price change letter) applies during the extension as
well, together with a new advance payment; without such an entry the last
prices remain. How and with what notice an extended contract can be cancelled
is set out in the contract; the app names no notice period for it (not reliably
documented for electricity and gas, [legal basis no. 59](../referenz/rechtsgrundlagen.md#contract-term)).
District heating is extended by five years each time under § 32 AVBFernwärmeV
unless cancelled nine months before expiry; the balance card then names the end
of the current extension and the day by which the cancellation must arrive.
Since the follow-up review for v3.11.0 this applies before the end as well: if
no notice period is entered on a district heating contract, the cancellation
date is the end minus nine months (`cancel_by`, with reminder and date; *v3.13.0*
for an end on the last day of a month the last day of a month,
[legal sources no. 52](../referenz/rechtsgrundlagen.md#deadlines)); once it
has passed, the balance card, timeline, overview and “Check switch” name the
extension (`renewal_term` {until, cancel_by}) instead of a switch at the end of
the term. An entered notice period takes precedence. If a follow-up contract is
entered, the extended contract only runs until it starts (`switch_date`), with no
end of an extension. In basic supply (electricity, gas) the app names the two
weeks’ notice from § 20 StromGVV or GasGVV after the end (`notice_basis:
basic_supply`, [legal basis no. 26](../referenz/rechtsgrundlagen.md#price-changes-and-termination)).

<!-- doc-claim: basic-supply-notice -->
**Cancelling basic supply** *(v3.14.0)*: since v3.14.0 the rule applies
**always**, also before the end and without an end, whatever is entered for
notice period, mode and end. § 20(1) sentence 1 StromGVV and GasGVV read: „Der
Grundversorgungsvertrag kann mit einer Frist von zwei Wochen gekündigt werden.“
(The basic supply contract can be cancelled with two weeks’ notice.) § 20 names
no month end. The period is counted under §§ 187(1), 188(2) BGB: the day the
cancellation arrives does not count. The period ends on the same weekday two
weeks later.

```text
Cancellation arrives   Fri 20.11.2026
Period ends            Fri 04.12.2026   (earliest end)
Switch                 Sat 05.12.2026   (switch_date = today + 15 days)
```

- **Where it shows:** contract card (timeline), the “Costs & contracts”
  overview, “Check switch”, the AI access (`notice_source: assumed`) and Home
  Assistant. There is **no cancellation deadline** (`cancel_by` empty): no
  “Cancel by …” in “To do”, in the calendar or in the reminders, and no missed
  deadline. If an end is entered, the app reminds you of the end, as for any
  contract that can be cancelled at any time.
- **The two weeks are the longest wait.** If the entered end lies before their
  last day, the switch is the day after the end, even if the contract would
  otherwise renew: end Mon 30.11.2026, switch Tue 01.12.2026. Earliest end and
  switch never lie after the end that card and “To do” name.
- **Up to v3.13** the entered notice period applied before the end (for example
  to the end of the term 31.12.2026, switch 01.01.2027). Without one the app
  named no date, and “Check switch” took the next first of the month.
- **As before:** a contract that does not run today (starts later or is over),
  and one that does not renew and ends before the two weeks are up. It then ends
  at its end anyway. If the contract has already renewed and a follow-up
  contract is entered, its start still applies.
- The two weeks run from the day the cancellation reaches the supplier. The app
  does not know that day; it counts from today. The cancellation letter
  therefore leaves the date open.

> **Note, not legal advice.** Whether you are in basic supply is shown on your
> bill. In a special contract, what the contract says applies.

### Split at a price change *(since v3.15.0)*

**If the price changes between two readings, the app splits the amount of the
reading interval as gas billing does: heating gas by degree days, otherwise by
days.** The basis is § 12 (2) GasGVV and StromGVV (likewise § 24 (3)
AVBFernwärmeV, § 24 (2) AVBWasserV): consumption for the new prices is
“calculated pro rata”, seasonal fluctuations are to be “taken into account
appropriately”. The law prescribes no method. For gas, the technical rule DVGW
G 685 names modified degree days. This is a note on the bill, not legal advice.

| Type | Default |
|---|---|
| Gas, role heating (default) | by modified degree days (DVGW G 685) |
| Gas, role “hot water only” (cooking, hot water) | by days |
| Electricity (also heat pump), water | by days |
| District heating | by days, “by degree days” selectable on the contract |
| Heating oil, pellets, consumption per period, feed-in | as before |

```text
Gt,m(day)  = (20 − daily mean if the daily mean is below 15 °C, otherwise 0) + 2
part       = amount of the reading interval × Σ Gt,m (part) / Σ Gt,m (interval)
```

- **Fixed formula, no household values:** not your meter's heating limit, not the
  app's heating model. The daily mean comes from the temperatures at your
  location (G 685 uses a weather station, mean of the hours 0 to 23 UTC). A missing
  day takes the climate normal of the calendar day; a day without either gets the
  mean of the others. If more than a tenth of the days are missing, the app splits
  that interval by days and says so (“split by days: temperatures are missing for
  this interval”, `split_reason: no_temperatures`).
- **Every cut within a reading interval:** price and contract date, calorific value
  date, boundary of the billing year, the amount the contracts bill per month
  (`billed_kwh`, `billed_by: degree_days`), balance window, submeter deduction, the
  amount of a year and the CO₂ split, *(v3.15.1)* also for a whole year and as the
  CO₂ of the billing year. **Retroactively for all years.** The sum over a whole
  reading interval always stays the same.
- **No split** without a contract in the interval, on a day without an interval
  (daily readings) and in an interval entirely in summer (all days equal, i.e. by
  days). Monthly values (column “Consumption”), heating model, calibration and
  forecast months stay as they are.
- **A reading on the day of the price change takes precedence** (G 685:
  intermediate reading). “To do” reminds you: “take a reading at the price change”
  (kind `price_change_reading`, announced in the calendar beforehand, due from
  three days before to three days after, done with a reading in this week around
  the day). A reading close to the day splits old and new price **more
  accurately**, not exactly: the app keeps splitting the days between the reading
  and the price change by days or degree days. You enter a reading from the bill
  as a reading “only for the bill”.
  <!-- doc-claim: price-change-triggers (ElectricityTax2027Test) -->
  *(v3.15.0)* **When the reminder comes:** with an entered working price from that
  day, with a tax change on the working price (electricity: the electricity tax
  falls on 01 January 2027 and rises again on 01 January 2028) and while “New year
  without a new price” is open. “Price stays the same” ends the last two, since
  without a price change there is nothing to split.
  <!-- /doc-claim -->
  <!-- doc-claim: price-change-skip (PriceChangeReadingTest) -->
  *(v3.15.0)* **If you do not take a reading, choose “I won’t take a reading”:**
  the row disappears without a dialog, the history names the reason “no reading
  taken”, and “Undo” brings it back. The app then splits the quantity itself.
  <!-- /doc-claim -->
- <!-- doc-claim: new-year-price-user (NewYearPriceTest) -->
  *(v3.15.0)* **New year without a new price:** if your contract applies on
  01 January and you have not entered a price since 01 December, “To do” (also on
  the start page) and the contract card show a notice from 01 December to
  31 January. Without a new price, balance and forecast keep using the last price.
  “Enter the new price” opens the contract; if the price stays, choose “Price
  stays the same” (for this year, with “Undo”). No notice with a price guarantee
  beyond 01 January, for offers, feed-in, monthly prices and dynamic tariffs.
  *(st27)* **If a tax on the working price changes on 01 January** (electricity
  tax 2027, its return in 2028), the notice also asks with a price guarantee, and
  only a price from 01 January counts as new. It names the change, for 2027:
  1.95 ct/kWh, about 2.32 ct/kWh with VAT. For 2027 your supplier has to bill the
  lower rate; the law makes no exception for price guarantees (section 118 (55)
  EnWG). Often no letter comes; the new price is then on the next bill.
  <!-- /doc-claim -->
- **On the contract** you choose under “Split at a price change” (from
  “Experienced”, field `quantity_split`): default, “by degree days” or “by days”.
  The contract on the first day of the reading interval decides. A country without
  its own rule splits by days.
- **No promise “like your supplier”:** it may use another weather station, split by
  days or by load profile, or use a reported reading. If the bill shows partial
  amounts, those count when checking it.
- **After the last reading** the balance card keeps estimating the days with the
  app's own model. When the next reading arrives, the app splits the interval by
  degree days, and the balance may jump.

**Worked example** (invented, `GasBillDegreeDaysTest`): readings on 1 July 2022 and
1 July 2023, 1,500 m³ = 15,000 kWh, new price from 1 January 2023, degree days of a
published yearly table (Σ Gt,m July to December 1,885.6, January to June 2,634.2):

<!-- doc-claim: quantity-split (GasBillDegreeDaysTest) -->
```text
1 Jul–31 Dec 2022   15,000 × 1,885.6 / 4,519.8 = 6,257.8 kWh   (by days 7,561.6)
1 Jan–30 Jun 2023   15,000 × 2,634.2 / 4,519.8 = 8,742.2 kWh   (by days 7,438.4)
Reading on 1 Jan 2023: 10,000 + 625.78 = 10,625.8 m³ (calculated)
```

### Cancellation deadline and reminder (since v2.9.0)

```text
Cancel by (fixed term)   = contract end − notice period
Switch date (any time)   = today + notice period, to month end or to any day
Switch date (renewed)    = as stated in the contract (the app calculates none; district heating and basic supply see above)
```

*(v3.12.0)* Up to v3.11 this line said “today + min(notice period, 1 month)” for a
renewed contract; the app does not calculate it that way (legal basis no. 59). The termination at the next possible
date then leaves the date open and the dialog says why (deadline missed, contract
continues, no notice period entered).

Notice periods can be given in months, weeks or days (`notice_period_months` or
`notice_period_days`), plus the notice mode (`notice_mode`: at the end of the
term, any time at month end, any time to any day — for example default supply,
German *Grundversorgung*, with two weeks' notice). The three reminder levels
(`contract_remind_days_1/2/3`, default 90/30/1 days) count down to the
**cancellation deadline**, no longer to the contract end: with one month's
notice, two of the three reminders used to arrive after the deadline. If the
deadline has been missed, the card says so (`cancel_missed`). A price increase
entered for the future appears as a note; in Germany, since v3.11.0, with the
rule by type of utility and supply (`price_increase.notes`): special right to
terminate (*Sonderkündigungsrecht*) as of the day of the increase for electricity
and gas (special contract § 41(5) EnWG, basic supply § 5(3) StromGVV or
GasGVV), none for a pure change of VAT (§ 41(6) EnWG) and none for district
heating (§ 24(4) AVBFernwärmeV).

---

## 11. Further calculations *(v3.1.0)*

In brief, with the place of the full explanation:

```text
group contract       member cost = consumption × its own unit price;
                     standing charge, advance, bonuses only with the first member
                     blended price (forecast, switch) = Σ price × share of consumption over the last 12 months
§ 14a module 1       fixed costs per month = standing charge − reduction per year / 12   (day-exact)
dynamic check        unit price per month = wholesale monthly average × (1 + VAT) + mark-up
charging record      contract price: kWh × (energy cost / kWh of the paying meter)
                                     + standing charge × kWh wallbox / kWh parent meter
                     flat rate:      kWh × flat rate
seasonal perf.       SPF = Σ heat / Σ electricity, only months with both values
battery              efficiency = discharged / charged;  full cycles = charged / capacity
plug-in solar        self-consumption = generation × assumed share   (without a feed-in meter)
payback              benefit = self-consumption × unit price + feed-in revenue since commissioning
                     years   = investment / benefit of the last 12 months
credit notes         replace kWh × feed-in tariff in their period, spread day by day
benchmark            Δ% = (annual value − own reference value) / reference value × 100   (full years only)
                     traffic light (v3.6.0): good Δ ≤ 0 · above 0 < Δ ≤ 10 · well above Δ > 10
                     water: l/person·day = m³ × 1000 / days / people;
                            index = l / benchmark × 100, traffic light by the saving index bands
time series          per day: last meter reading or sum of the intervals
```

More: [Electricity](02-strom.md) (group contract, § 14a, dynamic tariffs),
[Charging record](../anleitungen/ladestrom-nachweis.md),
[Heat §7](15-waerme.md#7-seasonal-performance-factor-of-the-heat-pump-v310),
[PV §7–11](12-pv.md#7-battery-v310),
[Time series from portals](../anleitungen/daten-aus-portalen.md) and the
benchmark in the [API reference](../referenz/api.md#benchmark-get-apibenchmarkscomparison-v310).

---

[← Compendium index](../README.md) ·
[Gas →](01-gas.md)
