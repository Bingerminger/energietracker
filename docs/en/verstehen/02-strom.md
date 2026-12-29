# Electricity

**English** · [Deutsch](../../verstehen/02-strom.md)

[← Gas](01-gas.md) · [Compendium index](../README.md)

| Property | Value |
|---|---|
| Recording | **cumulative** (meter readings in kWh) |
| Billing unit | kWh |
| Conversion | none (already kWh) |
| HDD-relevant | **no** |
| Colour | Mint green |

## Background

Electricity is measured directly in kWh — no conversion. Unlike gas, electricity
consumption does **not** depend systematically on the outdoor temperature
(exceptions: heat pump, air conditioning, electric supplementary heating — these
would create an HDD coupling, but it is deliberately not modelled here because it
is household-specific).

## What Energietracker does with it

- **Monthly consumption** via linear interpolation.
- **No HDD, no heating-signature regression.** The analysis instead shows the
  **seasonal profile** (monthly mean) and trends.
- **Forecast**: pure seasonal profile — the regression is omitted (see
  [Fundamentals §6](00-overview.md)).
- **Base load**: a constant base (fridge, standby, router) plus variable peaks.
  Noticeable base-load increases are detected by the anomaly/trend rule.

## Contracts

Like gas: working price (ct/kWh), base price (€/month), advances, bonuses. Shadow
contracts allow "what would tariff X have cost?" on the real consumption —
without distorting the balance/forecast.

Refunds/surcharges and additional advance payments are recorded as
**[special payments](10-sonderzahlungen.md)** (F1003) and feed into the balance.

## Peak and off-peak: one contract for a meter group *(v3.1.0)*

A dual-rate meter has two registers — peak (HT) and off-peak (NT) — but is
billed under **one** contract with one standing charge and two unit prices.
Since v3.1.0 the app models it like this:

1. Create both registers as meters of their own and combine them into a group
   under Household → Meters with **“Group meters”**
   ([Meter topology](13-meter-topologie.md)).
2. In the contract dialog, choose the group under **“Meter”** — it is listed
   under “Meter groups (one contract for all)”.
3. Under **“Unit price per meter (e.g. peak/off-peak)”** enter each register’s
   unit price. An empty field takes the unit price above.

Each register calculates its consumption at its price; standing charge,
advance payments and bonuses count once.

```text
Example: peak 2,000 kWh × 30 ct + off-peak 1,000 kWh × 22 ct + 12 × €12 standing charge
       = €600 + €220 + €144 = €964 per year
```

The same works for gas and district heating, e.g. when one contract covers two
meters. Balance, forecast, switch decision and bill check exist for the whole
group; details under
[Meter topology → Group contract](13-meter-topologie.md#group-contract-v310).

## Controllable consumers *(v3.1.0)*

Heat pumps, wallboxes, air conditioners and battery storage above 4.2 kW that
go into operation from 1 Jan 2024 count as **controllable consumer devices**
under § 14a EnWG: the grid operator may throttle their power temporarily during
a bottleneck — to at least 4.2 kW, not to zero — and in return the grid fee
drops. Three modules:

| Module | What it is | In the app |
|---|---|---|
| **1** | a fixed amount per year by which the grid fee drops | in the electricity contract the list **“Reduced grid fee (§ 14a EnWG, module 1)”**: from when and how much per year. The app deducts the amount day-exact from the fixed costs — €120 a year is €10 per month — and shows it per month |
| **2** | a separate meter for the heat pump or wallbox; its grid unit price drops to 40 % | an electricity meter of its own with the role “Heat pump (heating electricity)” or “Wallbox (EV charger)” and a contract of its own with the lower unit price. If it sits behind the household meter, as a sub-meter ([Meter topology](13-meter-topologie.md#module-2-a-separate-meter-with-its-own-contract-v310)). *(v3.15.0)* On the contract (level “Expert”) the mark **“§ 14a module 2: separate metering point”**: the metering charge check then uses the limit for controllable devices |
| **3** | time-variable grid fees on top of module 1, per quarter hour | *(v3.3.0)* in the electricity contract (level “Expert”) the time windows from the grid operator’s price sheet: standard grid fee and windows with their own price per quarter. With quarter-hour values, [Valuing flexibility](../anleitungen/flexibilitaet.md#6--14a-module-3-time-variable-grid-fee) works out the saving against the standard grid fee; costs, balance and bill check still calculate without it |

<!-- doc-claim: same-sides (SameSidesComparisonTest) -->
In the tariff comparison and the switch decision the reduction counts **equally on
both sides** *(v3.15.1)*: it comes from the grid operator, whichever supplier you
are with. An offer with the prices of your current contract therefore costs the same
everywhere; you do not have to enter module 1 on the offer. Up to v3.15.0 it
counted only for your contract in the review and on the dynamic tariff card, so the
offer looked too expensive by that amount.
<!-- /doc-claim -->

## Module 1 or 2? *(v3.15.0)*

Under **Tariff switch**, electricity shows the card **“§ 14a: module 1 or
2?”** as soon as an electricity meter has the role “Heat pump (heating
electricity)” or “Wallbox (EV charger)” and the country is Germany. It checks
whether a separate metering point with module 2 saves more than the flat
reduction of module 1.

- **Your entries are not saved.** The card pre-fills what the app knows; every
  entry overrides it.
- The result is the **advantage on grid fees, levies and self-consumption, not
  a final price**. Compare offers for the second contract in the switching
  decision above.

**What applies:** determination **BK8-22/010-A** of the Federal Network Agency
of 23 November 2023, in force since 1 January 2024, and **§ 22 EnFG**; wording
retrieved on 15 December 2026. Note, not legal advice. The quotes are the German
wording.

- **Module 1:** „Die jährliche Reduzierung beträgt 80,00 Euro (brutto),
  zuzüglich einer netzbetreiberindividuellen Stabilitätsprämie.“ (the annual
  reduction is €80.00 gross plus a stability premium). The premium is the unit
  price for consumption without power metering at low voltage (gross) ×
  „3.750 kWh/a“ × „Stabilitätsfaktor von 0,2“ (tenor 1.a, 1.b). The grid fee of
  a market location may not drop below €0.00 (tenor 1.c).
- **Module 2:** „Der reduzierte Arbeitspreis entspricht 40% des Arbeitspreises
  für die Entnahme ohne Leistungsmessung des Netzbetreibers in der
  Niederspannung.“ (the reduced unit price is 40% of the low-voltage unit price;
  tenor 2.b). Only if the consumption is metered separately and billed at a
  separate market location (tenor 2.a); no standing charge there (tenor 2.d).
  Modules 1 and 2 cannot be combined at one market location (margin 110). With
  PV the reduction applies only to what the device draws from the grid
  (margin 117).
- **Change:** „Ein rückwirkender Modulwechsel ist ausgeschlossen.“ (no
  retroactive change of module; margin 145). Without a choice of your own and
  under basic supply, module 1 applies (margin 88).
- **Levies:** for a heat pump the claim to the levies „verringert sich auf
  null“ (drops to zero) „wenn die Wärmepumpe über einen eigenen Zählpunkt mit
  dem Netz verbunden ist“ (if it is connected to the grid through its own
  metering point; § 22(1) EnFG). The levies are the CHP levy (KWKG-Umlage) and
  the offshore grid levy (§ 2 no. 17 EnFG). This does not apply to a wallbox.

The transmission system operators publish the levies by 25 October for the
following year (netztransparenz.de, retrieved on 15 December 2026), in ct/kWh
net for non-privileged final consumption:

| Year | CHP levy <!-- doc-claim: para14a-levy kwkg --> | Offshore grid levy <!-- doc-claim: para14a-levy offshore --> |
|---|---|---|
| 2026 | 0.446 | 0.941 |
| 2027 | 0.451 | 1.143 |

If a year is missing, the card uses the last one and says so.

**How the app calculates** (all amounts gross, € per year; UP = grid unit
price gross, E = the device’s grid consumption):

- **Module 1** = amount from the price sheet, otherwise €80 + 3,750 kWh × UP ×
  0.2; plus the savings from module 3 if the contract has time windows. If much of
  the consumption falls into the high tariff, module 3 costs more than it saves:
  then the loss counts *(v3.15.1)*, and a sentence next to it gives the result
  without module 3 (up to v3.15.0 it said €0). Without
  a unit price the app works it back from the amount: UP = (amount − €80) ÷
  750 kWh.
- **Module 2** = (0.6 × UP + levies) × E − extra costs. Levies and extra costs
  (standing charge of the second contract, metering charge of the second
  metering point) only count when the metering point is new; if the device
  already has one, they are the same in both modules.
- **Pays off from** E = (module 1 + extra costs) ÷ (0.6 × UP + levies), rounded
  up. The installation has paid for itself after installation ÷ advantage years.

Example with made-up figures: heat pump, 2027, UP 8.00 ct net = 9.52 ct gross,
4,500 kWh, the metering point has to be built (standing charge €8 per month,
metering charge €30 per year, installation €900):

| Item | Calculation | Result |
|---|---|---|
| Module 1 <!-- doc-claim: para14a module1_total_eur --> | 80 + 3,750 × 0.0952 × 0.2 | €151.40 |
| Grid fee with module 2 <!-- doc-claim: para14a module2_grid_saving_eur --> | 0.6 × 0.0952 × 4,500 | €257.04 |
| Levies <!-- doc-claim: para14a levy_saving_eur --> | (0.451 + 1.143) × 1.19 = 1.897 ct × 4,500 | €85.36 |
| Extra costs <!-- doc-claim: para14a extra_cost_eur --> | 8 × 12 + 30 | €126.00 |
| Module 2 <!-- doc-claim: para14a module2_total_eur --> | 257.04 + 85.36 − 126.00 | €216.40 |
| Advantage of module 2 <!-- doc-claim: para14a advantage_eur --> | 216.40 − 151.40 | €65.00 |
| Pays off from <!-- doc-claim: para14a break_even_kwh --> | (151.40 + 126.00) ÷ 0.07609 | 3,646 kWh |
| Installation paid after <!-- doc-claim: para14a payback_years --> | 900 ÷ 65.00 | 13.8 years |

If the heat pump already has its own metering point (such as a heat pump
tariff), module 2 keeps 257.04 − 151.40 = €105.64, from 2,651 kWh. That is a
lower bound: a grid standing charge at this metering point would also go with
module 2.

**Pre-filled** are:

- the **module 1 amount** from the contract (list “Reduced grid fee”);
- whether the device has its **own metering point**: yes if its meter has a
  contract of its own;
- the **grid consumption** from the last full calendar year, where the app
  knows it:
  - own meter next to the household meter, or a sub-meter without PV: the
    meter’s quantity;
  - *(v3.15.0)* **cascade:** the front meter minus the meters behind it
    (import Z1 − Z2), from the readings;
  - *(v3.15.0)* **sub-meter behind the household meter with PV:** from the
    quarter hours (below, “Grid consumption with PV”).

  If that is missing, the card only shows “pays off from” until you enter the
  grid consumption;
- without an own metering point, the **standing charge** as in the household
  contract and, as **metering charge**, the cap at the new metering point
  (§ 30(1) no. 4 MsbG);
- *(v3.15.0)* without an own metering point and with PV, the **household unit
  price** and the **feed-in payment** from your contracts.

**Heat pump without its own meter** *(v3.15.0)*: if you chose a heat pump in the
first setup and the house heats with its own electricity (“Heat comes from:
electricity”, no heat meter for the consumption), the card shows it even without
its own meter. **The app estimates its electricity like the workshop:** the extra
consumption at the grid connection in winter compared with summer, in the last
full year. Winter lighting is counted in (rather too high), hot water is missing
(rather too low). With PV, solar covers the household first; the card then gives
the grid consumption as a range. Without a measured summer month there is no
estimate. If the heat pump is missing from the setup, add it under settings with
“Set up again”.

**In the workshop** *(v3.15.0)* the same calculation is included: a new heat pump
or wallbox gets § 14a by itself (the better of modules 1 and 2, module 2 only with
an entered installation cost), an existing one without a module gets the lever
“Register under § 14a” in stage 2. Module 1 counts only once per metering point
(market location): devices behind the household meter share it, a device with its
own metering point gets it there once more (BK8-22/010-A, para. 90).
The workshop takes the grid unit price from the module 1 amount on a contract,
otherwise you enter it ([What if](../anleitungen/was-waere-wenn.md)).

**Grid consumption with PV** *(v3.15.0)*: module 2 applies „ausschließlich für
die Entnahmemenge der steuerbaren Verbrauchseinrichtung aus dem Netz des
Netzbetreibers“ (only to what the device draws from the grid), and drawing and
consumption must happen „zeitgleich“ (at the same time; BK8-22/010-A margin
117). If the device meter sits behind the household meter and there is a PV
system, the app works with the quarter hours of device and household meter
(from 90% of the year):

- per quarter hour, **the device’s grid consumption = the smaller of its
  consumption and the import at the household meter**. So solar and battery
  cover **the household first**. A cascade bills the same way: import at the
  front meter minus import at the meter behind it (Z1 − Z2);
- the share from the quarter hours applies to the annual quantity from the
  readings, one figure for the year.

Without an own metering point you choose the **layout of the new metering
point** in the card:

| Layout | Grid consumption E | in addition |
|---|---|---|
| **In cascade (with solar)**, default | the grid consumption as above | Solar power stays usable. |
| **Alongside (no solar)**, a metering point next to the household meter | the device’s whole consumption | The household loses the solar power S that used to cover the device: **L = S × (household unit price − feed-in payment)**, as the “solar power” lever of Flexibility calculates. With a battery L tends to be smaller. |

Next to the household meter, module 2 = (0.6 × UP + levies) × E − extra costs
− L, and “pays off from” counts L as an extra cost. Example with made-up figures
as above (2027, 9.52 ct, the metering point has to be built, extra costs €126):
heat pump behind the household meter, 4,000 kWh consumption, 500 kWh of it
from the sun, unit price 30 ct, feed-in payment 8.2 ct:

| Item | Calculation | Result |
|---|---|---|
| Module 2 in cascade <!-- doc-claim: para14a-pv cascade_total --> | 0.07609 × 3,500 − 126.00 | €140.31 |
| Lost self-consumption <!-- doc-claim: para14a-pv parallel_loss --> | 500 × (30 − 8.2) ct | €109.00 |
| Module 2 next to it <!-- doc-claim: para14a-pv parallel_total --> | 0.07609 × 4,000 − 126.00 − 109.00 | €69.35 |
| Pays off from, next to it <!-- doc-claim: para14a-pv parallel_break_even --> | (151.40 + 126.00 + 109.00) ÷ 0.07609 | 5,079 kWh |

Against module 1 with €151.40, the cascade is €11.09 behind, the metering point
next to the household meter €82.05.

**Module 3 assumed** *(v3.15.0)*: if a **shadow contract** at the metering
point where module 1 applies for the device carries time windows for module 3
(for example from the new price sheet), the card checks them against the
quarter hours of the last full year, whenever the shadow starts. With several,
the one with the latest start counts. The result is a **separate line
“assumed”**: module 1 with this module 3 against module 2. It **replaces** a
real module 3, it is never added. The main result, Flexibility, the annual
report and the levers keep calculating with real contracts only. Module 3 only
exists together with module 1 and only with a smart metering system (margin
120).

**Dynamic tariff for the device only** *(v3.15.0)*: separate metering allows
„die Inanspruchnahme eines dynamischen Stromtarifs ausschließlich für den
Verbrauch der steuerbaren Verbrauchseinrichtung“ (a dynamic tariff just for the
device; margin 118), with module 2 and likewise with module 1 at a metering
point of its own. The card names an amount:

- If the device meter has a contract of its own, a dynamic offer (shadow
  contract) and quarter hours: the difference from “Is a dynamic tariff worth
  it?” for this meter.
- Otherwise, with quarter hours: the **exchange share of its grid
  consumption** in the last full year as under Flexibility (exchange price
  weighted by consumption against the monthly average, without taxes and
  mark-up).
- Otherwise only the sentence.

## Dynamic tariffs *(v3.1.0)*

With a **dynamic tariff** the unit price follows the wholesale price
(§ 41a EnWG). Since 2025 every supplier in Germany has to offer one; it is
billed per quarter hour, which needs a smart metering system.

<!-- doc-claim: dynamic-tariff-card (DynamicTariffDocsTest) -->
**Is it worth it? — the card “Is a dynamic tariff worth it?”** *(v3.15.0)*.
Under **Costs & contracts → Tariff switch** (electricity, from level
“Experienced”) it applies every dynamic offer to the **last twelve full months**
and compares it with what your bill cost in the same months. Without an offer it
offers **“Add a dynamic offer”**: the offer form with the tick **“Dynamic tariff
(wholesale price)”**, plus the **mark-up per kWh** (everything except the
wholesale price, **including taxes**: grid fee, levies, taxes, margin; it is in
the contract summary of the offer for your postcode, § 41a (7) EnWG), the
standing charge, the VAT on the wholesale price (default 19 %) and, if you know
it, **“Metering system: extra cost per year”**. **“Load wholesale prices”** in
the card fetches from SMARD, the platform of the Federal Network Agency, the
monthly averages and, for months with your quarter hours, the prices per quarter
hour, month by month with progress; only when you tap it. The card **“Wholesale
electricity prices”** (level “Expert”) still loads the monthly averages or reads
a SMARD download or a list of your own.

The result is a **range with assumptions**: three tiles (your bill, the offer
with standing charge and metering system, the difference in words such as
“saves €75” or “costs €70 more”) and below them **what drives the range**:

- **Daily pattern.** Months with at least 90 % of your quarter hours use your
  consumption per quarter hour against the wholesale price per quarter hour.
  That is the consumption the contract bills *(v3.15.1)*: without a heat pump or
  wallbox behind it that has its own contract, for day and night rate both registers
  together
  ([details](../anleitungen/flexibilitaet.md#7-dynamic-tariff-check-with-your-own-load-profile)).
  The exchange has traded Germany/Luxembourg **in quarter hours since
  01.10.2025**; before that there were hourly prices, and SMARD gives the hourly
  price in all four quarter hours. The table “Per month” says which applied.
  Months without your quarter hours use the monthly average; their band runs from
  an even day (factor 1) to the smallest and largest profile factor of your
  months with quarter hours. If you have none, the card uses per month **two
  named load shapes** from the month’s wholesale prices per quarter hour:
  **“evenly”** (the same in every quarter hour, the monthly average) and
  **“double in the evening”** (twice as much from 17:00 to 21:00 as otherwise).
  Both are assumptions, named as such on the card with a sentence and ⓘ; without
  the prices per quarter hour it says “Daily pattern unknown”, without a band.
- **Metering system.** A dynamic tariff requires a smart metering system
  (§ 41a (2) EnWG). If your meter has none (`metering_device` not `imsys`), the
  card uses **€0 up to the price cap** for metering at your annual consumption
  (§ 30 MsbG) minus the cap of your current device (modern metering device €25;
  for another or unknown device the full cap); for an **installation on request**
  up to €100 once (§ 35 (1) no. 1 MsbG) goes into the upper end. Price caps, not
  the actual price; an amount on the offer replaces them. If the registers of a
  group (day and night rate) have the same device, it applies to the group
  *(v3.15.1)*.
- **Months without a wholesale price** (not even in the three years before) are
  named and **not counted**; up to v3.14 they silently got the previous month’s
  price. The same goes for months that are **not billed, or only in part**
  *(v3.15.1)*: without a contract, with a start, an end or a gap within the month,
  or without a unit price on some of the days. There your bill covers only those
  days, the offer the whole month.
<!-- /doc-claim -->

Source of the wholesale prices: “Bundesnetzagentur | SMARD.de”, CC BY 4.0; the
attribution is shown on the card.

**Fallback source Energy-Charts** *(v3.15.0)*: If SMARD does not answer or days
are missing, the same tap fetches the missing prices from Energy-Charts.info
(Fraunhofer ISE). This is **the same data from the Federal Network Agency**: the
source protects against a failed download, it is **not a second, independent
measurement**. Energy-Charts only fills gaps and never replaces a saved price. If
a price comes from there, the month says “from Energy-Charts”, and both sources
are named below the card. If a source asks for a pause, loading waits out a short
one and then continues; otherwise it names the time.

```text
unit price per month = wholesale price (monthly average) × (1 + VAT) + mark-up
Example: 3,000 kWh, wholesale 10 ct, VAT 19 %, mark-up 15 ct, standing charge €10
         → 3,000 × 26.9 ct + 12 × €10 = €807 + €120 = €927 per year
```

For future months without a wholesale value the app assumes the same month of
the latest year with a price and says for how many months; a switch after a long
minimum term can thus be calculated too. Past months go back three years at most. Without wholesale prices the
offer does not appear; a note does instead. *(v3.15.0)* If the monthly average is
missing but the month’s quarter-hour prices are loaded (at least 90 %), their
average applies. If a month is missing entirely, the review names it under the
offer and does not count it; in the ranking for the switch the offer is then
“cannot be calculated” and names the month.

**What the check cannot do.** Without quarter-hour values it calculates with
the monthly average, as if your consumption were spread evenly across the day.
In the evening, when many people cook and heat, electricity is usually dearer
than average; whoever uses a lot then pays more with a dynamic tariff than the
check shows. Whoever can shift consumption into cheap hours — wallbox, heat
pump, battery — pays less. The app deliberately uses no load profile (the BDEW
standard load profile H25): it is published without a licence; the BDEW provides
it “to the industry … for use in electricity balancing” (application guide of
17.03.2025). *(v3.3.0)* If at
least 90 % of a month’s quarter hours have your consumption and the exchange
price, the review uses your own load profile instead
([Dynamic tariff check with your own load profile](../anleitungen/flexibilitaet.md#7-dynamic-tariff-check-with-your-own-load-profile));
the ranking for switching still uses the monthly average.

**Keeping a dynamic contract.** If you have one, enter it as a real contract
with **prices per month**: on the contract card **“Import monthly prices”**
with a file `month;ct/kWh[;standing charge]` — e.g. `01.2026;31,42;9,90` per
line, from the bill or the customer portal. The preview names the months;
“Apply” enters a unit price per month from the first. Balance and bill check
then calculate with these prices. The tick “Dynamic tariff” exists only for
offers, not for real contracts.

<!-- doc-claim: monthly-prices (DynamicTariffDocsTest) -->
**Months without their own price** *(v3.15.0)*. If a month is missing, the app
says what it uses:
- **Past month:** the last price before it. The monthly table says for example
  “Price carried over from May 2025”, and the balance card asks for the import.
- **Current month:** the same, “provisionally at the price of …”. Its price is
  usually known only after the month ends.
- **Future months** (forecast, expected balance, workshop, tariff switch): the
  price of **the same month in the latest year with a price**, otherwise the
  last price. This is an assumption: “assumed: price of …”, counted below the
  table and on the balance card.

Contracts with fixed prices are not affected: there a price applies until a new
one is entered.
<!-- /doc-claim -->

## Wallbox and company car *(v3.1.0)*

An electricity meter with the role **“Wallbox (EV charger)”** counts like any
other — as a sub-meter behind the household meter, the app subtracts it there.
In addition its consumption view shows the card **“Charging record (company
car)”**: the charged amount per month with price, as CSV and PDF for the
employer. Step by step:
[Record charging electricity for a company car](../anleitungen/ladestrom-nachweis.md).

## A new wallbox in the history *(v3.13.0)*

**A new wallbox does not know its first winters.** Up to v3.12, the forecast took
the average of all measured months for every calendar month without history, so after
a summer too little for the winter.

<!-- doc-claim: wallbox-arrival -->
**Since v3.13.0 the forecast of the wallbox calculates such months by an assumption:**
an electric car needs about 1% more electricity per degree below 20 °C, and it is
driven the same distance. The degrees come from the climate normal (otherwise from
your own daily temperatures), the level from the measured months. Source: Lee, Song,
Lim, Park (2024), Energy Conversion and Management 306, 118289: at −15 °C 35.4% more
energy than at 24 °C, most efficient between 20 and 30 °C. If the meter only knows a
month distributed (rare readings) and there are charging sessions from evcc, the
month comes from the sessions. It needs three measured months and temperatures for
every calendar month (without them it stays with the average); the forecast names the
months calculated this way.

**The meter in front of the wallbox still uses the months before it**, in which the
car is missing. Giving those months the grid consumption of the wallbox in the same
calendar month (without the solar share of the evcc sessions) is built but did not
pass its check on the test household. A note says so and suggests a baseline date on
the day of the installation ([glossary: baseline date](09-glossar.md)). In a cascade
(heat pump in front, household behind), the note also applies to the household meter:
the wallbox hangs on the front meter there but sits in the household. The notes stay
for two years after the installation, that is from the installation date on the wallbox meter.

## Heat pump by the weather *(v3.13.0, not yet switched on)*

**A heat pump’s electricity follows the weather; so far the forecast treats it like
household electricity:** with the seasonal profile of the measured years. After a mild
winter it is therefore too low, after a cold one too high.

**Which meters follow the weather** is decided in one place (`UtilityWeather`), only by
fields, never by the name:

| Meter | follows the weather |
|---|---|
| role **heat pump**, own meter (next to or behind the household) | yes |
| **cascade:** front meter with the heat pump role, household behind it | yes, calculated is the **rest** (the quantity its contract bills), not the whole meter |
| **main electricity meter**, when the heating runs on electricity (Household › Building) and there is no heat pump meter of its own | yes; with several meters without a parent meter none (the app does not guess) |
| **group** (e.g. peak/off-peak of a heat pump) | yes, if all members do |

**Built is the same path as for gas:** heating model from degree days and days (also
across reading intervals), climate normal instead of weather luck, quality gate, band.
In addition the calculation picks the heating limit itself when the meter has none of
its own, and uses the same calibration to the latest level for forecast and balance.

**Unlike gas**, the climate normal of the heat pump follows the **temperature trend**:
at ten DWD weather stations the mean of the thirty years put the degree days of the
following year **9 to 12 % too high**, with the trend 2 to 3 %
([measurement](../entwicklung/messung-temperaturtrend.md)). The **HT/NT group** of a
heat pump calculates **one** model and splits it by the shares of its registers per
calendar month; group = HT + NT holds.

**It is only shown once it passes its check.** It is measured on a test household with
its own physics, not derived from the app’s model, against thresholds fixed in advance
(tool `tools/rueckrechnung.php`, [tests](../entwicklung/tests.md)). In v3.13.0 the
calculation does not pass them yet; forecast, band and “Expected at billing” stay with
the seasonal profile, and **a note says so** in the forecast, on the balance card and in
the workshop.

**Minimum needed** once it is switched on: 8 measured months or 8 intervals between
readings of at least 20 days, including a winter and a summer month, plus a location for
the climate normal. Below that the seasonal profile stays and the note says what is
missing (show instead of guess).

**Known limit:** the model is linear. In a very cold winter the performance factor drops
and a heating rod kicks in; then it tends to be too low.

## Typical pitfalls

- **Expecting a temperature correlation.** For pure household electricity, a
  weak/absent HDD coupling is normal — not an error.
- **Heat-pump electricity** mixes heating and household electricity. If you want
  to separate it, create a second meter with the role “Heat pump (heating
  electricity)”, usually as a sub-meter. With a heat meter as well, the app
  calculates the seasonal performance factor
  ([Heat](15-waerme.md#7-seasonal-performance-factor-of-the-heat-pump-v310)).
- **Two contracts for a peak/off-peak pair.** A register with its own contract
  and at the same time a group contract in the same period is refused by the
  app — otherwise the standing charge and consumption would count twice. End
  the old contract first.

[← Gas](01-gas.md) · [Water →](03-wasser.md)
