# What if? The forecast workshop

**English** · [Deutsch](../../anleitungen/was-waere-wenn.md)

[← Compendium index](../README.md)

What do we pay today? What can we manage without money? How do we best use a
budget? The **forecast workshop** answers such questions with your own
numbers, since **v3.15.0** for the whole house in three stages: **Today**,
**Save now**, **Invest**. It calculates on your server, with your heating
model, your contracts and your prices. Nothing leaves your device until you
pass on a report as a PDF yourself.

> **In one minute:** open Insights → **Forecast** (also at the Beginner
> level). At the top is **“What can we save?”** with three stages: **Today**, **Save now**, **Invest**. Tap a
> stage, move a slider and watch the amount per month change. Below it, per meter, is the
> **detailed forecast** with “What if” (temperature, price, CO₂ price).

---

## 0. What can we save? The workshop in three stages (since v3.15.0)

**One page, three questions:** What do we pay today? What can we manage without money? How do we best use a budget?
The stairs at the top show the **amount per month** for each stage and are the way at the same time: tap a stage to
open it. Above all stages are **Winter** (normal, cold, mild), **Living** (own home, rented) and **View** (simple,
expert).

| Stage | What you see | What you set |
|---|---|---|
| **1 Today** | amount per month and per energy, amount per year | heating surfaces (“How is your house heated?”); if missing: living area and year built with **Save** |
| **2 Save now** | the saving per month for each lever, the total | cooler rooms, hot water, constant consumption, line-dry the laundry, water, cheaper contract; where it fits **set up your existing hybrid heating**, **tune the heat pump**, a **new price for heating oil or pellets** and **register under § 14a** |
| **3 Invest** | three suggestions, “Our month”, lean stretch | limits (with or without saving, savings or loan, budget at most), what is an option (also a pellet heating), **Adjust it yourself** |

- **The server does all the calculating**, the page recalculates nothing. The amounts in the stairs, the levers and
  the suggestions add up in whole euros. *(v3.15.0)* **“… less a month”** is the difference per year ÷ 12, rounded:
  €85.82 a year is €7 a month, even when the rounded stages show €349 and €341. The levers of a stage add up to this
  amount, on the page and in the report. **Stages and differences are each rounded on their own and can be €1 apart**,
  and so can the row “Refilling savings” under “Our month” (stage 3 plus what goes back into savings).
- **The investment counts against stage 2**, never against today: saving does not flatter a purchase.
- **Cancel the search** *(v3.15.1)*: if the search for suggestions takes too long, stop it with **Cancel**. The page then
  stands without suggestions, **Adjust it yourself** keeps calculating. Under “Suggestions”, **Try again** starts the search
  again, and so does another budget or other limits.
- **Values with their origin:** under **“Prices and values, all prefilled”** every field carries a mark: measured,
  from your house, guide value with date, app assumption, your value or **missing**. What is missing stays empty, the
  app does not insert a number of its own. Your own value has “back to suggestion”.
- **Cheaper contract** uses the best offer from “Check a switch”. Without an offer it only shows the way there.
- **§ 14a** *(v3.15.0)*: **“Register under § 14a”** appears in stage 2 when a heat pump or wallbox has no module yet
  (module 1 behind the household meter, at an existing own metering point the better of modules 1 and 2). When the grid
  is congested, the operator may throttle the device. A **new heat pump or wallbox** gets § 14a
  in stage 3 by itself, module 2 only with an entered installation cost. **Module 1 counts only once per metering
  point (market location):** devices behind the household meter share it, a device with its own metering point gets it
  there once more. The workshop takes the **grid unit price** from the module 1 amount on a contract (the calculation path
  names it); otherwise it is missing under “Prices and values”. Same calculation as the card [Module 1 or 2?](../verstehen/02-strom.md#module-1-or-2-v3150).
- **With the keyboard** *(v3.15.1)*: after every input the focus stays on the slider, field or button, even when the page
  redraws. If the button disappears when pressed, such as “back to suggestion”, it moves to the field next to it.
- **Keep this option:** up to three options side by side, green marks the best value in each row.
- **Paid back:** “after 8 years and 6 months”; if a choice pays from the first month (for example with a loan and no
  savings), it says **“cheaper from the first month”**.
- **Loan beyond 20 years** *(v3.15.1)*: the workshop deducts what is still open after 20 years from the gain and names it.
  That makes loan terms comparable. “Paid back” covers the whole loan, so “cheaper from the first month” can stand next to
  a small or negative gain.
- **Nothing invested:** “Our month” shows “Today” and, if stage 2 changes anything, **“After saving”**.
- **Tenants** only see the balcony solar system in stage 3; appliances and contract are in stage 2. *(v3.15.1)* If the
  settings say **“I live: in a rented home”**, the workshop starts with **rented**. What you tap yourself under **Living**
  takes precedence on this device.
- **Electricity twice:** if a heat pump has its own contract behind the main meter, its row is called
  “Electricity (Heat pump)”, on the page as in the report.

**Expert** is the same page one level deeper, inputs and amounts stay when you switch:

- **Stage 1:** heating load, switch point, heating curve, each meter and a weather year, plus the **forecast model**,
  the **curve of the heating model** and the output of an existing heat pump. *(v3.15.0)* **Stage 1 shows the house as
  it is:** the levers of stage 2 and the choice in stage 3 change nothing there. The heating load is the same figure as
  the suggestion for the output of a new heat pump, on the page, in the report and for the AI.
- **Stage 2:** the number next to each slider, your own measures, a price by hand and a **specific offer** from
  “Check a switch” instead of the cheapest. *(v3.15.1)* **Less electricity** in a measure of your own means the household: a
  heat pump with its own contract does not save along, even behind the main meter. Without its own contract the app does
  not know its share, so its electricity drops as well. **Price by hand without a standing charge:** it stays as today,
  today’s is shown in grey in the field; an entered 0 is €0.
- **Stage 3:** every assumption with its origin, why other combinations dropped out, how a new hybrid heating runs
  (“as often as possible”), the **smart meter** of a new solar system (without one the EEG 2027 limit of 50 % of the feed-in applies; Germany only),
  the **electric car** (electricity per 100 km, charging, fuel saved, extra cost), new heating surfaces as larger
  radiators or underfloor heating and **“Money over the years”**: price development per energy, maintenance, discount
  rate and battery replacement.
- **Result:** **“How stage 3 is made up”** with the calculation as in the report, the chart **“What does each further
  euro bring?”** and below it **“All combinations”** to expand, a list sortable by purchase, saving, plus and “paid back”. Under
  “How certain is it?” you can **“Set the spreads”**; quantities that change nothing for this choice are named in a
  sentence below the chart.

Tapping a lever’s amount shows how it is calculated. Every value of your own counts in “n own values” at the top.

**CO₂ price from 2028** *(v3.15.0)*: From 2028 the European emissions trading for buildings (ETS2) replaces the fixed
CO₂ price, and nobody knows yet how high it will be. If **Settings → Calculation** holds a **“Scenario: CO₂ price”** (the
same value as the field “CO₂ price from 2028” of the forecast), the workshop calculates with it: from January of the
scenario year every kWh of gas and heating oil costs the forecast’s surcharge more (less with a lower price), in every
year of the period, without and with the investment. **“Paid back”**, the plus after 20 years, the proposals and “How
certain is it?” (there as a fixed path without spread) take it into account. The sentence at the top of the result then
says “at today’s prices” and gives the month from the scenario year, with a loan the difference “every month … than at
today’s prices”; if the surcharge hits both sides alike, it stays as without. The monthly amounts stay at today’s prices;
below the charts each side shows **“of which CO₂ price from 2028 (150 €/t): … a year”**, the report in chapters 5 and 7.
In expert mode the value sits under “Money over the years” as **“CO₂ price in the scenario”** and “Scenario from year”:
a value of your own counts for this calculation only and is marked; to set it for forecast and workshop for good, use
the settings. Without an entry the app continues from the first year without a published price with the last published
one ([CO₂ price](../verstehen/16-co2-preis.md)).

**Report as PDF:** every stage has the button **“Report as PDF”**. The server calculates with exactly the inputs of the
page and sets a PDF from them, **the same figures as on the page**. **Full** (default) has nine chapters and an
appendix: At a glance, Your house today, Save now, Invest, Your money, How certain is this?, How we calculated (every
formula with the figures of your house), Assumptions and sources, Next steps (what a specialist firm has to check,
questions for the quote), plus monthly tables and terms. **Short** is chapters 1 to 5. Every page names the date, with a
sample loaded also **“Sample household”**. The report is a calculation with your data, not advice. In the demo it is
only ready for the start of the page.

**AI proposal** *(v3.15.0)*: if an [AI assistant](ki-assistent.md#werkstatt) has proposed something to the workshop, a
card at the top shows its sentence, the selection and the amounts. **View** puts the proposal into the comparison of
options below, calculated with your other inputs; **Take over** sets the inputs of the page, for equipment of
your own house also **Living** to own home, **Discard** rejects it.
Nothing is saved, and nothing changes without a click. The sample household “Showcase” has a prepared proposal, marked
**Example, no AI**.

The workshop does not replace planning by a specialist firm: the heating load to the standard, hydraulic balancing,
subsidy, roof and meter cabinet are for them (section “What a specialist firm has to check”). The request behind it
is in the [API reference](../referenz/api.md#post-apiforecastscenariostages--workshop-in-three-stages-v3150).

---

## 1. What was dropped with v3.15.0

Until v3.15.0 the **workshop per meter** with sliders, example scenarios and the entry **“What are you considering?”**
stood below the three stages. Since v3.15.0 both are gone: **each of their levers has a place in the three stages.**

| Until v3.15.0 (per meter) | Since v3.15.0 |
|---|---|
| Cold or mild winter | **Winter** switch above all stages |
| Room temperature, saving, base load, water, hot water | Stage 2 **Save now** |
| Seasonal performance factor of the heat pump, fuel price | Stage 2: **tune the heat pump**, **a new price for heating oil or pellets** |
| Tariff: current contract, offer, cheapest offer | Stage 2 **Cheaper contract**, as an expert a specific offer |
| Own measures with percentages | Stage 2 as an expert: own measures |
| Insulation, heating replacement, solar, battery, electric car | Stage 3 **Invest** (electric car as an expert) |
| Forecast model and heating curve | Stage 1 as an expert |
| Budget with the best combination | Stage 3: limits with a budget, three suggestions, as an expert the list of all combinations |

**Dropped without a replacement**, because the three stages answer the same question differently:

- **Saving, loading and comparing scenarios:** **Keep this option** holds up to three options side by side.
- **Result as an image, monthly values as CSV:** the **report as a PDF** carries the result, the method and the
  monthly tables.
- **Ranking “What makes the biggest difference?” and optimisation within the budget:** stage 2 names the saving per
  month for each lever, stage 3 calculates every combination within the limits and suggests three.
- **Forecast models compared:** as an expert you choose the model in stage 1 and see the stairs with it.
- **Example scenarios to click:** the stages start with your numbers, an example is no longer needed.

**What remains:**

- **Saved scenarios** from before v3.15.0 are still attached by the **annual report** (print view, “Attach
  scenario”).
- **Old bookmarks** lead on: `#/forecast/print` to the forecast page; `#/forecast?preset=cold_winter` and
  `?preset=mild_winter` set the winter switch, any other example opens the page as it is.
- The **detailed forecast** per meter below the three stages, with “What if”: temperature offset, price factor,
  model, horizon and CO₂ price from 2028.
- **The per-meter calculation** stays on the server: the AI uses it with `run_scenario`, the whole-house calculation
  with `run_house_scenario` (sections 6 to 6c).

---

## 6. Scenario per meter: how the server calculates

Since v3.15.0 the AI uses this calculation (`run_scenario`), and the annual report prints a saved scenario with it.
Until v3.15.0 the workshop per meter calculated this way; where “the workshop” appears below, this calculation is meant.
The workshop in three stages calculates over the whole house (sections 0, 6d and 6e).

**One source.** The baseline is the forecast for the next twelve months with
all its rules: climate normal, heating model, analysis baseline, contracts to
the day, advance payments by plan. Since v3.10.0 it estimates the quantity per
month like the balance card (per day, with the card’s calibration factor); the
workshop and the balance path therefore show the same monthly costs. Up to v3.9
it took the forecast’s monthly quantities, about a tenth off with a poorly
fitting heating model ([basics §10](../verstehen/00-overview.md#balance-in-one-piece-since-v3100)).
That is why the baseline row reads “Like the balance card (calibrated)”. The
table “Forecast in detail” on the same page still shows the forecast without
the calibration factor; if the two differ by at least 2 %, a sentence below it
says by how much.
The workshop changes only quantities — and prices for the tariff. In the
forecast the cost of a month is a linear function of the quantity (unit price ×
quantity + standing charge − bonuses); exactly this function also values the
scenario quantities. Without a change you therefore get the baseline to the cent.

**Heating part.** The heating model describes consumption as a × heating
degree days + c × days. The heating-dependent part of a month is a × HDD;
only it responds to winter, room temperature and insulation. Summer months
without heating degree days do not change.

**Room temperature.** One degree less in the room lowers the heating threshold
by one degree. The workshop takes the heating degree days at the shifted
threshold from the climate normal (otherwise from your temperature history)
and multiplies the difference by a — your own model, not a rule of thumb; the
same reasoning as the forecast’s temperature offset since v2.8.0. *(v3.15.0)* **The
range** (“usually … to …”) uses the same heat with the heating threshold ± 1 degree,
with and without a heating model.

**Measures act one after another.** Twice 30% less heating energy leaves
0.7 × 0.7 = 49%, so it saves 51%, not 60%. The ranking calculates each measure on its own,
the combination calculates them together.

**Tariff.** An offer is calculated with the same price rule as in the
[switching decision](../referenz/ansichten.md#switching-decision): unit price ×
quantity + standing charge per month, bonus not included. For water (three
price components) the current contract stays. *(v3.15.1)* **What is fixed besides the
standing charge counts on both sides:** the reduction under § 14a (module 1) stays with
every supplier, capacity and metering charges of district heating are the offer’s or,
if it names none, today’s. An offer with your current prices therefore gives exactly
€0 difference. The same applies in the three stages.

**Models.** *Weather-adjusted* is the forecast. *Same as last year* takes the
measured months one year earlier (daily rate × days); if a month is missing,
the forecast fills it and the workshop says how many. *Trend* continues last
year with the change from the year before, at most ± 25% — and only with two
full years of readings. The uncertainty range belongs to the forecast model.

**Advance payment.** With a running billing period (F1030) like the
suggestion in the contract status: today’s advance payment + expected final
balance ÷ remaining months. Otherwise a twelfth of the annual cost, rounded up.
With an advance payment every two or three months the amounts apply per
instalment; *(v3.14.0)* likewise with named dates without a rhythm (about four a
year): “per due date”, and the current advance payment shifts per instalment
by the extra or lower costs of twelve divided by the number of dates months
(three months with four dates).

**Balance at the next bill.** The balance measured so far in the running
billing period plus the forecast months up to its end (cost − advance
payment), the last month pro rata.

**CO₂.** Consumption × the factor the consumption view used over the last
twelve months.

## 6a. Heating oil and pellets (since v3.12.0)

**The baseline is the forecast of the tank, unchanged.** The quantity per
month comes from the forecast, the cost from the moving average price in the
tank. Deliveries have no advance payment and no bill.

- **Heating part from the tank ledger.** The app spreads deliveries over the days
  with “per heating degree day × HDD + per day × days”. The heating part of a
  month is the first term over the sum. Winter, room temperature, insulation
  and hot water calculate with it as for gas.
- **Fuel price ± %:** cost = quantity × price × (1 + %). The quantity stays.
- **Tank empty on, refill from:** from today’s stock day by day with the
  scenario’s quantity. Refill means the tank’s warning level is reached
  (setting `tank_warn_pct`). The calculation does not know future deliveries.
- **Replacing the heating: a second calculation for the same heat.** Heat =
  fuel × efficiency of the old boiler. A heat pump needs heat ÷ seasonal
  performance factor in electricity, a pellet boiler heat ÷ its efficiency in
  pellets. **Since v3.13.0 the performance factor is spread over the months by the
  weather:** lower in winter, higher in summer, while the seasonal performance factor
  stays exactly your input (electricity per year = heat ÷ SPF). The shape comes from
  the Carnot coefficient of performance at the month’s mean outdoor temperature in the
  climate normal, with the flow temperature of a heating curve for radiators (part-load
  points of DIN EN 14825, medium temperature: 52 °C at −7 °C down to 30 °C at +12 °C)
  and 55 °C for hot water; an air-to-water heat pump is assumed. If a heat meter in the
  household measures a heat pump, the workshop uses its measured performance per month.
  Without a climate normal the performance factor stays the same all year. Empty fields use stated example values, not
  guide values. Installation costs are not included; with a cost entered the
  workshop names the payback.
- **After the replacement no tank, no comparison of quantities** (since v3.15.0):
  the new heating has no tank, so the “Tank” card and “Tank empty on” disappear.
  “Month by month” shows the cost per month in € instead of the quantities, because
  one kWh of heating oil and one kWh of electricity are not the same. For the same
  reason neither “Consumption” on the card nor a quantity in the ranking row
  “Heating replacement” is shown.

<!-- doc-claim: werkstatt-heat-pump-example (ScenarioDeliveryTest) -->
```text
Heating oil per year   1,000 kWh
Heat                   1,000 kWh × 0.9 = 900 kWh
Electricity            900 kWh ÷ 3 = 300 kWh
Cost                   300 kWh × 30 ct = €90.00
```

## 6b. Solar (since v3.12.0)

**A model of the whole household over generation, feed-in and grid import.**
The basis is a measured year, not a weather model. Forecast and balance do not
change.

- **With quarter-hours one value.** With a full calendar year of quarter-hours
  for generation, feed-in and grid import, the workshop recalculates every
  quarter-hour.
- **Without quarter-hours a range.** It is then open whether sun and
  consumption fall in the same hour. **Lower bound:** the extra solar power all
  goes to the grid, the battery stays empty. **Upper bound:** every day is like
  the monthly average, the battery charges once a day. The figures show the
  midpoint.
- **Larger system:** more sun first covers grid import, the rest goes to the
  grid. Per month at most the extra generation, the grid import and
  “% × used at home”.
- **Self-consumption ± %:** consumption moves into the sun within the day.
  Demand stays the same, at most feed-in and grid import move.
- **Add a battery:** charges only from solar power that would otherwise go to
  the grid and never beyond its capacity. Efficiency 90% (a stated
  assumption), with quarter-hours also a power of half the capacity per hour.
  An existing battery works as measured.
- **Cost and revenue:** grid import × unit price of electricity per month,
  feed-in × tariff. The standing charge does not change and is left out.
  Self-sufficiency as in the PV overview.
- **Net electricity cost** is grid import minus feed-in revenue. If the revenue is
  larger, the workshop shows a **surplus** (“€86.72 surplus”) since v3.15.0 instead of
  an amount with a minus sign; the “Cumulative cost” curve then drops below zero, and a
  sentence underneath says what that means. The table “The year month by month” is
  collapsed on a phone.

<!-- doc-claim: werkstatt-pv-month-example (ScenarioPvTest) -->
```text
One month with 30 days: generation 500 kWh, feed-in 300 kWh, grid import 200 kWh
System + 50%:     lower bound feed-in 550 kWh, grid import 200 kWh
                  upper bound feed-in 450 kWh, grid import 100 kWh
Battery 5 kWh:    upper bound charged 150 kWh, discharged 135 kWh,
                              feed-in 150 kWh, grid import 65 kWh
```

## 6c. The whole house (since v3.15.0)

**Heating, electricity and solar together.** The per-meter workshop calculates
one utility. The whole-house calculation calculates the house: what does a heat
pump instead of the gas heating cost when its electricity comes from your
electricity contract and your solar system? It only reads and changes nothing.

**Since v3.15.0 without an entry of its own:** “What are you considering?” was dropped with the workshop per meter;
the workshop in three stages answers the same questions. The whole-house calculation stays on the server; the AI
reads it with `run_house_scenario`. How it calculates:

- **A normal year.** January to December with the climate normal, solar on
  normal sunshine. Quantities and prices come from the forecast of your meters
  and from the running contracts of the next twelve months. **Today is the same
  figure as in the per-meter calculation (section 6).**
- **Heating replacement also for gas.** Heat = fuel × efficiency, heat pump
  electricity = heat ÷ performance factor of the month (over the year exactly
  your SPF). After the replacement gas keeps its standing charge unless you
  cancel the connection.
- **Electricity from your contract.** The heat pump costs the price of your
  electricity contract at the house connection. **If a price is missing, the
  calculation names no amount**; the quantities remain.
- **Solar covers a part.** With quarter hours it recalculates every quarter
  hour: the heat pump load per day by the heating degree days. **Within the day
  the heating follows the temperature:** colder at night, so more heat, warmest
  at 3 pm. It takes the daily curve from the low and high of your weather data in
  the solar year; without them evenly. Hot water is spread evenly. **The electric
  car charges when you say:** evening and night (6 pm to 6 am, default), daytime
  (9 am to 4 pm) or evenly. Without quarter hours it is a range: at the bottom
  solar covers none of it, at the top at most the month's feed-in; the daily
  curve and the charging time change nothing there. **In winter almost
  everything stays grid power.**
- **New solar from an offer.** You enter the annual yield and, if the offer names
  it, the self-consumption as a range. The yield is spread over the months by the
  irradiation of the normal. At most what the house needs in the month is
  self-consumed. **Without a self-consumption value it calculates the bounds:**
  nothing self-consumed up to everything the demand takes. In Germany the note on
  § 51 EEG is shown (feed-in tariff at negative wholesale prices, explained under
  [Solar](../verstehen/12-pv.md), section 10); the workshop does not calculate these
  hours.
- **Purchase and years.** Heat pump, solar, battery, cancellation and measures
  with costs, minus the grant. **Paid back** is the first year in which the
  savings reach the purchase cost; one input for the price trend, course over
  20 years. **Net present value with interest:** a euro saved in ten years is
  worth less today. The calculation discounts every year (default 3 %, 0
  to 10 %) and names the **net present value after 20 years** and the year in
  which the discounted course reaches zero. At 0 % it is the simple calculation.
- **Budget across all meters.** With a budget it chooses from all items with
  costs (measures, heat pump after the grant, larger or new solar, battery) and
  shows **two proposals**: the combination with the largest saving per year (on
  a tie the cheaper one) and the one that pays back fastest. If both are the
  same, only one is shown. It calculates every combination in full, interactions
  included; at most ten items.
- **Sensitivity.** Electricity and fuel price ± 20 %, performance factor ± 0.5,
  mild and cold winter: what changes in the saving?
- **Assumptions with their origin.** Efficiency 0.9 and SPF 3 are example
  values, not guide values. In Germany a comparison is shown: in the Fraunhofer
  ISE field test, 49 air-source heat pumps in existing houses reached 2.6 to 4.9,
  on average 3.4. **Not included:** maintenance, chimney sweep, financing, tax,
  ageing of the solar modules.

<!-- doc-claim: werkstatt-household-example (ScenarioHouseholdCoreTest) -->
```text
January: gas 2,000 kWh, electricity 300 kWh, feed-in 20 kWh, SPF 3, no quarter hours
Heat           2,000 kWh × 0.9 = 1,800 kWh
Heat pump      1,800 kWh ÷ 3 = 600 kWh
from solar     middle of 20 kWh and 0 kWh = 10 kWh
gas afterwards only the standing charge = 10.00 €
more power     (600 − 10) kWh × 30 ct = 177.00 €
```

## 6d. Where the suggestions come from (since v3.15.0)

**You never have to guess a field.** Every field of the three-stage workshop says
where its number comes from. Where a sourced number exists, the field is filled
in. The order is fixed:

1. **Measured:** from your own data, such as heating energy, degree days,
   quarter hours.
2. **From your house:** from living area, year of construction and building
   type. **If something is missing, the app asks for it** instead of silently
   assuming 100 m².
3. **Guide value with source and date:** from the country core, with a range.
   Only in Germany; in other countries the field stays open.

**Anything without a source stays open**, with a hint where to find the
number. **The app never fills in a grant**; it depends on your application.
*(v3.15.1)* A subsidy you enter only counts for a new heating and the roof, if you rent
for balcony solar. To include a grant for solar or a battery, enter a price that is
lower by that amount. Your
own number always wins. Guide values are averages of many offers, **not an offer
for your house**.

<!-- doc-claim: werkstatt-values-sources (DeWorkshopDocTest) -->
| Field | Suggestion | Source, date |
|---|---|---|
| Solar price per kWp | by size, from €2,090 (4 to 6 kWp) to €1,010 (over 16 kWp); below 4 and above 30 kWp open | Verbraucherzentrale NRW, 71 offers (January 2025 to August 2026), as of 3 November 2026; range also Fraunhofer ISE, levelised cost of electricity, July 2024 |
| Battery price per kWh | by size, from €510 (4 to 6 kWh) to €360 (over 12 to 16 kWh) | Verbraucherzentrale NRW, 70 offers, as of 3 November 2026; Fraunhofer ISE 2024 |
| Battery efficiency, lifetime and replacement | 90 %, 15 years, replacement at 45 % of the price (range 40 to 50 %) | Fraunhofer ISE 2024 |
| Solar maintenance | €26 per kWp a year | Fraunhofer ISE 2024 |
| Solar yield | irradiation at your location × 0.9 (an assumption of the app); on the best roof (south, best tilt) at most about 0.98 | Fraunhofer ISE 2024 |
| Heat pump | €34,898 (range €21,099 to €54,168), not by output | Verbraucherzentrale Rheinland-Pfalz, 160 offers for air-to-water heat pumps (September 2025 to April 2026), as of July 2026 |
| Price of pellets | €0.463 per kg (€463 per tonne for 6 t, loose, with delivery and VAT); for heating oil **open**, you enter the price of your last delivery | Deutsches Pelletinstitut (DEPI), average price December 2026 |
| Efficiency of a new pellet heating | 0.9 | **app assumption** |
| Balcony solar | €400 for two panels with mounting (€300 to €500); limits 2 kW panels, 800 VA inverter | Verbraucherzentrale, as of 24 July 2026; § 8 (5a) EEG |
| Insulating the roof | area, saving and cost from physics (below) | see below |
| Loan interest | 4.30 % (range 3.72 % to 4.30 % over the last year) | Deutsche Bundesbank, new housing loans with a fixed rate over 10 years, October 2026 |
| Loan term | 10 years | **a default of the app**, not a guide value |
| Price development | 0 % a year | **a default of the app** (neutral), not a forecast |
| Electric car, kilometres | 11,312 km a year | Kraftfahrt-Bundesamt, battery electric cars 2025, published 9 September 2026 |
| Electric car, consumption | **open**, range 13.4 to 29.7 kWh per 100 km including charging losses | ADAC Ecotest (a test institute), as of 5 November 2026 |
| District heating | **open**; the supplier must publish its prices online | § 1a (1) AVBFernwärmeV |
| Feed-in tariff | below 20 kWp 7.00 ct per kWh for commissioning up to 31 July 2027, then the rate falls every six months; from 20 kWp and for commissioning from 2031 **open** (market value) | §§ 21, 48, 49 and 53 EEG 2027; what counts is the publication of the Bundesnetzagentur |
| Grant | **never filled in** | your application |

**Insulation from physics, not a rule of thumb.** For a detached or
semi-detached house and a terraced house with living area and year of
construction the app calculates for each part (top floor ceiling, outer wall,
basement ceiling):

- **Area** from the living area with the area estimation of the IWU (Kurzverfahren
  Energieprofil, 2005). What the app does not ask is an assumption with a range:
  two full storeys (one to two), a compact floor plan, roof not heated. The
  basement follows your setting “Heated basement”; if it is heated, the basement
  ceiling drops out.
- **U-value before** by construction period from the official rules for data
  collection in residential buildings (Bundesanzeiger, 4 December 2020). The
  suggestion takes the construction with the lower value. **If your house loses
  less than the table says, by your measurements,** the app lowers the value in
  the same proportion; the upper limit stays the table.
- **U-value after:** the maximum for a change under Annex 7 GModG (roof and wall
  0.24, basement ceiling 0.30 W/(m²·K)).
- **Saving** = area × (U before − U after) × degree days G20/15 of your climate
  normal × 24 h. **Never more than you heat:** at most 80 % of the measured
  heating energy.
- **Cost** from the cost functions of the IWU (price level 2023, including VAT,
  8 August 2024) for the insulation thickness needed, brought to today with the
  construction price index “maintenance of residential buildings” of the
  Federal Statistical Office (third quarter of 2026). The suggestion takes the
  dearer version.

Of these, the calculation includes **“insulate the roof”** (top floor ceiling)
today. Outer wall and basement ceiling are shown for comparison. **Windows stay
open**, because their value depends on frame and year of installation.

Prices, interest and statistics have a review date: the project checks them at
least once a year and adds new surveys with their date. Legal values and the
official U-values only change with a new version.

## 6e. How certain is it? (since v3.15.0)

<!-- doc-claim: werkstatt-uncertainty (ScenarioUncertaintyDocTest) -->

Below the answer in stage 3 there is a sentence such as **“Pays off in 83 of 100
cases. The plus after 20 years is mostly between €1,700 and €7,600.”** Tapping it
shows how it is calculated.

**How it comes about:** The app calculates the chosen solution **8,192 times**
(8 × 1,024 Sobol points with Owen scrambling, fixed seed, so the same data always
give the same result). In each run prices, coefficient of performance, weather and
yield turn out a little differently. **The centre is always the value of the
page;** without spread you would get exactly the number of the page. “Mostly”
means: eight in ten cases lie between the two amounts.

| What varies | how much | from where |
|---|---|---|
| electricity price | the yearly change spreads by 5.3% | consumer prices of electricity 2005 to 2024 (Destatis) |
| gas and other fuels, with CO₂ | natural gas 12.3%, heating oil 25.4%, district heating 7.9%, pellets 20.0% a year; correlated with electricity (natural gas 0.73) | consumer prices 2005 to 2025, pellets producer prices (Destatis), the years 2022 and 2023 included |
| coefficient of performance of the heat pump | ± 16% around the value of the page | range of the field test by Fraunhofer ISE (2.6 to 4.9), assumption: the range between systems serves as uncertainty for one house |
| PV yield | so that the best roof is the top tenth | Fraunhofer ISE, assumption |
| maintenance | ± 30% | assumption of the app |
| interest on a loan | range of the Bundesbank | Deutsche Bundesbank, only with a loan |
| heating demand | weather as the mean over the period | climate normal of your location |

Prices run with one fixed rate per run. It spreads so that the sum over 20 years
gets as wide as with prices that jump anew every year.

**Not included:** the climate trend (warmer winters), a path of its own for the CO₂
price from 2028 (it is only included through past gas prices), the water price and
the feed-in rate (fixed for 20 years under the EEG). With a CO₂ price scenario every
run uses it as a fixed path without spread, and the list names the price and year.

**For experts** three charts follow, each with a table: **“What moves the result
most”** (each quantity on its own one standard deviation lower and higher), the
**fan of the saving** over the years and **“Paid off after”** (in how many cases the
money is back after that many years).

## 7. The best combination within a budget

With a **budget** and the **cost** of the measures the per-meter calculation
(section 6) calculates **every combination** that fits the budget with the real model —
interactions included — and names the one with the largest saving per year
(on a tie the cheaper one). With at most ten measures that is at most 1,024
combinations; the result is exact.

Alongside, a small **simplex solver** solves the linear relaxation: it may
take measures partially and uses the individual savings. That gives an
**upper bound** and the **shadow price of the budget** — what one more euro
of budget would bring per year there. The AI receives both with `run_scenario`.
In the workshop in three stages, stage 3 searches (section 6d).

## 8. Limits

- A result is a **model calculation, not a measurement**: a normal year with your prices, not a weather forecast. How
  widely it spreads is shown by “How certain is it?” (section 6e).
- The workshop does **not replace planning by a specialist** (section 0).
- It does not offer dynamic tariffs (wholesale price per month) as an offer. Those are calculated by
  [Tariff switch](../referenz/ansichten.md#switching-decision).
- It does not calculate load shifting against quarter-hour prices. What shifting achieved is shown by
  [Valuing flexibility](flexibilitaet.md).
- Own values (measures, prices, costs) are your inputs; what is missing stays empty.
- *(v3.15.1)* **Meters with a shared contract** (a group, such as peak and off-peak) count like a single meter. If two gas
  meters each have their own contract, both count in “Today”, but a new heating replaces only the first one.

## 9. For developers

The workshop in three stages calls `POST /api/forecast/scenario/stages`, “How certain is it?”
`POST /api/forecast/scenario/stages/uncertainty` and the report `POST /api/forecast/scenario/stages/report.pdf`.
All three only calculate and write nothing. The per-meter calculation (`POST /api/forecast/scenario`, also allowed
with a read-only key) and the whole-house calculation (`POST /api/forecast/scenario/household`) remain for the AI
(`run_scenario`, `run_house_scenario`) and the annual report. Fields, limits and response:
[API reference](../referenz/api.md).
