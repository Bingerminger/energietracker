# Use cases

**English** · [Deutsch](../../anleitungen/anwendungsfaelle.md)

[← Compendium index](../README.md)

Eight worked-through practical cases that show how Energietracker is set up and
used in concrete living situations. Each case names the **meters**, the
**settings** and a **typical workflow**. For the basic setup, see
[Getting started](../einstieg/erste-schritte.md) first.

| Use case | Focus | Features | Sample household |
|---|---|---|---|
| [A — Shared flat with shared meters](#a--shared-flat-with-shared-meters) | Sub-meters, cost splitting | F1006 | — |
| [B — Smart home / Home Assistant](#b--smart-home--home-assistant-full-build-out) | Automatic push | F1009 | — |
| [C — PV household with a heat pump](#c--pv-household-with-a-heat-pump) | PV + sub-meters | F1005, F1006 | House with heat pump and PV |
| [D — Landlord with several units](#d--landlord-with-several-units) | Meters per unit | F1006 | — |
| [E — Wallbox and company car](#e--wallbox-and-company-car) | Charging record, § 14a EnWG | v3.1.0 | House with heat pump and PV |
| [F — District heating or heat?](#f--district-heating-or-heat) | the right utility | v3.1.0, F1018 | Renting · Flat with district heating · House with heat pump and PV |
| [G — Control with evcc or Home Assistant](#g--control-with-evcc-or-home-assistant--check-the-numbers-in-energietracker) | check the numbers, not control | F1009, F1021, F1022 | House with heat pump and PV |
| [H — Cascade with heat pump, HT/NT and solar](#h--cascade-with-heat-pump-htnt-and-solar-v390) | meters one behind the other, remainder billing | F1006, F1032 | — |
| [I — Plug-in solar](#i--plug-in-solar-v3150) | saving and payback | F1052 | Flat with plug-in solar |

## Sample households to look at *(v3.2.0)*

Five households come ready-made, with made-up data. To load one:

1. **“View a sample household”** in the assistant (station “Look or set up”) or on the
   empty overview;
   with data via Settings → For you → **“Set up again”**, there in small print
   “View a sample household”.
2. In the “Sample household” step pick the household: “Renting”,
   “Flat with district heating”, “Flat with plug-in solar”, “House with gas heating” or
   “House with heat pump and PV”. “Showcase” loads the household with almost
   every utility.
3. Confirm the level and click **“View a sample household”**.

**Your data stays untouched:** the app saves the current state first. While
the sample household is loaded, a bar on every page says “not your data”;
**“Leave”** goes back to the state before or to an empty household
([Start over](../einstieg/tutorial-neu-anfangen.md)). Once users are set up,
only an administrator may do this.

In the [public demo](https://bingerminger.github.io/energietracker/demo/) the
demo’s start screen asks on your first visit: “Choose a sample household” or
“Matching my home”. You
pick another one there via Settings → For you → “Set up again”. More:
[Setup](../einstieg/einrichtung.md).

---

<a id="case-shared-meters"></a>
## A — Shared flat with shared meters

**Situation.** Four-person shared flat, one common main electricity meter. One
person runs a power-hungry server/gaming PC with its own plug-in meter and wants
to keep their share cleanly separate.

**Setup.**

1. Create a `strom` main meter: *"shared-flat house connection"*.
2. Create a second `strom` meter: *"study (server)"*.
3. On the second meter, under **Household → Meters → Edit**, set the **parent meter** to
   *"shared-flat house connection"* → it becomes a **sub-meter**.

**What happens.** The house connection also measures the server. So the
sub-meter does not count again in the total, it only breaks it down:

<!-- doc-claim: shared-meters-example (SubmeterRestDocsTest) -->
```text
Shared-flat house connection .... 612 kWh   (measured, with server)
  ↳ Study (server) .............. 188 kWh   (breakdown)
Electricity total ............... 612 kWh
```

This lets you quantify the server share (188 kWh) exactly for the internal
shared-flat settlement; the rest of the flat accounts for 612 − 188 = 424 kWh.
The flat's contract on the house connection bills all 612 kWh, without double
counting. Details: [Meter topology](../verstehen/13-meter-topologie.md).

> **Tip.** Maintain the shared-flat contract on the main meter. The sub-meter
> needs no contract of its own: its kWh figure is enough for the internal
> apportionment. If it does get a contract of its own, the flat's contract only
> bills the remainder from that contract's start *(v3.9.0,
> [remainder billing](../verstehen/13-meter-topologie.md#remainder-billing-v390))*.
> Up to v3.7 this said the sub-meter was subtracted from the house connection;
> the figures in the example were the measured ones even then.

---

<a id="case-home-assistant"></a>
## B — Smart home / Home Assistant (full build-out)

**Situation.** A tech-savvy household with Home Assistant (HA) that already reads
all meters digitally (electricity + gas via a reading head, water via a pulse
meter). Nobody wants to type values anymore.

**Setup.**

1. In **Connections → Home Assistant**, generate an
   **API token** (copy it once).
2. Give each meter an **alias**: `strom_haus`, `gas_haus`, `wasser_haus`.
3. In HA, insert the ready-made `rest_command` YAML (copyable from the settings)
   and build an automation that pushes all meters at 0:00 (the reading at the
   start of the day, since v3.15.0; before that 23:55).

**HA automation (abbreviated):**

```yaml
alias: "Energy → Energietracker"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  - action: rest_command.energietracker_push
    data: { utility: "strom",  meter: "strom_haus",  sensor_entity: "sensor.strom_total_kwh" }
  - action: rest_command.energietracker_push
    data: { utility: "gas",    meter: "gas_haus",    sensor_entity: "sensor.gas_total_m3" }
  - action: rest_command.energietracker_push
    data: { utility: "wasser", meter: "wasser_haus", sensor_entity: "sensor.wasser_total_m3" }
```

**What happens.** Every evening a daily meter reading per meter arrives in
Energietracker — **idempotent**: a second push on the same day (e.g. a manual
test) overwrites the value instead of creating a duplicate. The complete
step-by-step guide including troubleshooting is in
[Home Assistant](home-assistant.md).

> **Security.** The token protects only the push endpoint `/api/ingest`, not
> the app: without a token the ingest accepts values without a header (intended
> for the home network only), with a token it requires
> `Authorization: Bearer …`. The app itself is protected by the optional
> sign-in (since v2.6.0); once it is switched on, the token is mandatory. See
> [Security & network operation](../betrieb/sicherheit.md). The token is stored
> server-side only as a hash.

---

<a id="case-pv-heat-pump"></a>
## C — PV household with a heat pump

**Situation.** A detached house with a PV system and a heat pump. Wanted:
self-sufficiency rate, feed-in compensation **and** the separate electricity
consumption of the heat pump.

**Setup.**

1. In **Household → Utilities → Active utilities**, activate
   `pv_einspeisung` and `pv_erzeugung`.
2. Create meters:
   - `strom` *"house connection"* (grid draw),
   - `strom` *"heat pump"* → **sub-meter** of *"house connection"*,
   - `pv_einspeisung` *"feed-in meter"* (feed-in compensation),
   - `pv_erzeugung` *"inverter"* (total generation).
3. On the feed-in meter, store the simplified PV contract (only ct/kWh).

**What the app shows.**

- **Electricity balance** (`/api/strom-saldo`): grid draw − feed-in, i.e. the
  real direction of electricity over the year.
- **Self-sufficiency rate & self-consumption** (`/api/pv-summary`) from
  generation vs. draw.
- The **heat-pump sub-meter** shows how much of the house electricity goes into
  heating without doubling the electricity total; with the role “Heat pump
  (heating electricity)” it counts in the efficiency figure.

**Since v3.1.0 also:**

- **Seasonal performance factor.** With a heat meter — Heat, role “Heat pump
  output”, linked to the heat pump’s electricity meter — both meters show the
  card “Heat pump {year}”: e.g. 9,000 kWh of heat from 2,500 kWh of
  electricity, SPF 3.6 (made-up example;
  [Heat §7](../verstehen/15-waerme.md#7-seasonal-performance-factor-of-the-heat-pump-v310)).
- **Battery.** Charging and discharging meters under PV generation (roles
  “Battery (charging)” and “Battery (discharging)”) give losses, efficiency and
  full cycles ([PV §7](../verstehen/12-pv.md#7-battery-v310)).
- **Payback.** Investment and commissioning date on the inverter meter show
  when the system has paid for itself
  ([PV §9](../verstehen/12-pv.md#9-payback-v310)).
- **Grid fee under § 14a EnWG.** If the heat pump is controllable, the
  reduction (module 1) goes into the electricity contract; with a meter of its
  own from the grid operator (module 2) the heat pump meter gets a contract of
  its own ([Electricity](../verstehen/02-strom.md#controllable-consumers-v310)).
- **Data from the portals** of inverter and heat pump can be read as a file
  ([Time series from portals](daten-aus-portalen.md)).

Background: [PV](../verstehen/12-pv.md),
[Detached house scenario §6a](../verstehen/08-szenario-eigenheim.md#6a-heat-pump-v310)
and [Meter topology](../verstehen/13-meter-topologie.md). If you also pull the
heat-pump values from HA, combine this with use case B (alias
`strom_waermepumpe`, for the heat output e.g. `waerme_wp` —
[Home Assistant](home-assistant.md#use-case-c--heat-pump-with-a-heat-meter)).

**To look at:** sample household “House with heat pump and PV” — a PV
system with 9.8 kWp, a 10 kWh battery, a heat pump with its own meter and a heat
meter, a wallbox ([sample households](#sample-households-to-look-at-v320)).

---

<a id="case-landlord"></a>
## D — Landlord with several units

**Situation.** A two-family house, rented out. Each residential unit has its own
meters for electricity and water; the landlord wants to evaluate each unit
separately and prepare the later utility bill.

**Setup.**

1. Create one meter per unit and type:
   `strom` *"unit 1 electricity"*, `strom` *"unit 2 electricity"*,
   `wasser` *"unit 1 water"*, `wasser` *"unit 2 water"*,
   plus `wasser` *"common/garden"*.
2. Maintain contracts per meter (each flat has its own supply contract).
3. If a unit has several meters **of the same type** (such as peak/off-peak or a
   wallbox), a **group** combines them (Household → Meters → "Group meters").
   Groups apply per utility — electricity and water of one flat cannot be
   bundled into one group. Since v3.1.0 a contract can belong to the whole
   group, e.g. a peak/off-peak contract with one standing charge and two unit
   prices ([Group contract](../verstehen/13-meter-topologie.md#group-contract-v310)).

**What happens.** Under **Consumption → Electricity** or **Water**, the
selection at the top shows every meter with consumption, cost and the balance of
its contract; the overview shows the total per utility. The CSV export of the
readings (Settings → Data and backup) carries the meter on every row — the unit can be
filtered from it. The monthly overview exports the total per utility, not per
unit.

> **Service charges.** Since v3.1.0 there is the **tenant’s** view: prepayment
> against expected costs and the service charge statement with its deadlines
> (F1008, [#15](https://github.com/Bingerminger/energietracker/issues/15),
> [As a tenant](mieter.md)). The app does not produce a statement for the
> landlord across several units. Contracts per meter group
> ([#17](https://github.com/Bingerminger/energietracker/issues/17)) exist since
> v3.1.0.

---

<a id="case-wallbox"></a>
## E — Wallbox and company car

**Situation.** A detached house with a wallbox behind the household meter. The
company car is charged at home; the employer reimburses the electricity and
wants a monthly statement.

**Setup.**

1. `strom` *"house connection"* with the electricity contract.
2. `strom` *"wallbox"* with the role **“Wallbox (EV charger)”** and the parent
   meter *"house connection"* → sub-meter.
3. Read the wallbox monthly, ideally on the first of the month — by hand, via
   Home Assistant or from the wallbox portal. Since v3.2.0 the readings also
   come with the charging sessions from evcc
   ([Charging sessions from evcc](evcc.md)).
4. Optional: if the wallbox is controllable under § 14a EnWG, fill the list
   “Reduced grid fee (§ 14a EnWG, module 1)” in the electricity contract.

**What happens.** The wallbox’s consumption view shows the card **“Charging
record (company car)”**: choose the year, choose the price — contract price
with a pro-rata standing charge or the flat electricity rate (2026:
34 ct/kWh, 2027: 32 ct/kWh) —, download CSV or PDF. The electricity total stays right because
the wallbox is contained in the house connection as a sub-meter.

```
Example (made up), contract price, March:
  house connection 400 kWh, energy cost €120.00 → 30 ct/kWh, standing charge €12.00
  wallbox 100 kWh → €30.00 + €12.00 × 100/400 = €33.00
```

A statement, not tax advice — step by step:
[Record charging electricity for a company car](ladestrom-nachweis.md).

**To look at:** sample household “House with heat pump and PV” — the
wallbox is a sub-meter of the household meter, its charging sessions come from
evcc ([use case G](#g--control-with-evcc-or-home-assistant--check-the-numbers-in-energietracker)).

---

<a id="case-heat"></a>
## F — District heating or heat?

**Situation.** Two utilities sound almost the same and both count heat in kWh:
**District heating** and **Heat**. The difference is not the meter but the
contract — who sends you the bill?

| | District heating | Heat |
|---|---|---|
| Supply contract | **your own** with the heat supplier | none in your name |
| Paid | to the supplier: unit price, standing charge, capacity and metering charge | through the service charge statement of your rent — or not separately at all, because it is the output of your heat pump |
| In the app | contracts, advances, balance, bill check | no contracts; costs through the [tenancy](mieter.md), for the heat pump the seasonal performance factor |

**Rule of thumb:** if you have a contract with the heat supplier yourself,
create **District heating**. Otherwise it is **Heat**. That holds even if your
rented building is on a district heating network: the landlord has the
contract, for you it is heat. Under Household → Building → “Heat
comes from” you then choose “District heating” — it only counts for the CO₂
approximation ([Heat §5](../verstehen/15-waerme.md#5-co₂--an-approximation)).
The same goes for an owner-occupied flat where the owners’ association has the
contract and bills the heat through the service charge.

Three sample households show the cases
([load one](#sample-households-to-look-at-v320)):

**1. “Renting” — heat from the consumption information.** A rented flat
of 62 m²; the central heating (gas) in the basement belongs to the landlord.

- `strom` *“Flat electricity meter”* with its own electricity contract — the
  only supply contract of its own.
- `waerme` *“Heating per monthly consumption info”* with the recording
  **“Consumption per period”**: per month the value from the monthly
  consumption information of the metering service, plus the comparison values.
  It has to come monthly once the devices can be read remotely (German Heating
  Costs Ordinance, HeizkostenV § 6a, since 2022).
- `wasser` *“Cold water meter”* and *“Hot water meter”* (role “Hot water”).
- A **tenancy** with prepayments for heating and operating costs and the
  statements for 2024 and 2025.

```text
Consumption information April 2026 (made up):
  heat 297 kWh · previous month 679 kWh · same month last year 316 kWh · average user 341 kWh
Service charge statement 2025: heat 4,668 kWh, heating costs €649.79
```

Step by step: [As a tenant](mieter.md#3-create-a-meter-for-the-consumption-information).

**2. “Flat with district heating” — a supply contract of your
own.** 85 m², a flat station in the hallway; the readings come from the
supplier’s customer portal.

- `fernwaerme` *“Heat meter”* with the contract *“District Heating Home”*: unit
  price, standing charge, connected load, capacity and metering charge, network
  CO₂ factor, advance payment.
- `strom` *“Flat electricity meter”* with its own electricity contract.

```text
Fixed costs per month from April 2025 (made up):
  standing charge €4.20 + 6.5 kW × €57.60/(kW·a) / 12 + metering charge €96/a / 12
  = €4.20 + €31.20 + €8.00 = €43.40
Unit price from 2026: 12.5 ct/kWh · network CO₂ factor: 198 g/kWh
```

The contract dialog shows the fields for connected load, capacity and metering
charge at every level since v3.7.0 (up to v3.6 only at “Expert”), the network’s
CO₂ factor from “Expert”; the app calculates with all of them at every level
([District heating](../verstehen/04-fernwaerme.md#fixed-costs-capacity-and-metering-charge-v310)).

**3. “House with heat pump and PV” — heat as the heat pump’s output.**
There is no heat bill at all here; what you pay for is the heat pump’s
electricity. You create the heat meter so that the app can calculate the
seasonal performance factor.

- `strom` *“Heat pump”*: a meter of its own with the role “Heat pump (heating
  electricity)” and a contract of its own, *“Heat Pump Electricity”*, holding
  the reduced grid fee under § 14a EnWG (module 1).
- `waerme` *“Heat pump heat meter”* with the role “Heat pump output”, linked to
  the electricity meter *“Heat pump”*.

```text
Card “Heat pump 2025” (made up):
  11,150 kWh heat / 3,470 kWh electricity = seasonal performance factor 3.2 · heating season 3.2
```

The card appears from the level “Experienced” since v3.7.0 (up to v3.6 “Expert”)
([Heat §7](../verstehen/15-waerme.md#7-seasonal-performance-factor-of-the-heat-pump-v310)).

> **Not twice.** The heat pump output counts neither in the sums of heat nor in
> the efficiency figure — the heat pump is already there with its electricity
> ([Heat §4](../verstehen/15-waerme.md#4-efficiency-figure)).

---

<a id="case-control"></a>
## G — Control with evcc or Home Assistant — check the numbers in Energietracker

**Situation.** An energy consultant asks for a “controller”: it should charge
the home battery and the car when electricity on the exchange is cheap or even
negative, and use the car bidirectionally as a battery for the house.

**The stance.** Energietracker controls nothing. It switches no wallbox, no
battery and no heat pump. Tools built for that do it:

- **evcc** charges the car with solar surplus or, with a dynamic tariff, in the
  hours below a price limit
  ([evcc: Dynamic tariffs](https://docs.evcc.io/en/features/dynamic-prices/));
  if the inverter supports it, evcc also charges the home battery from the grid
  in cheap hours ([evcc: Home battery](https://docs.evcc.io/en/features/battery/)).
- **Home Assistant** switches whatever it can reach with automations — for
  example by the wholesale price of the coming hours.

Energietracker **checks the numbers** of what came out of it:

| Question | In Energietracker | Where the values come from |
|---|---|---|
| How much did the car charge, how much of it from the sun, at what price? | wallbox → card “Charging sessions from evcc” (with “Show technology and connections”) | CSV export from evcc or “Fetch from evcc” ([Charging sessions from evcc](evcc.md)) |
| What does the company car’s charging electricity cost? | wallbox → card “Charging record (company car)” | readings from evcc, Home Assistant or by hand ([use case E](#e--wallbox-and-company-car)) |
| Would a dynamic tariff have paid off? | Costs & contracts → Tariff switch → “Wholesale electricity prices” and an offer “Dynamic tariff”; since v3.3.0 with your own load profile when looking back | wholesale prices from SMARD, only when you tap it ([Electricity → Dynamic tariffs](../verstehen/02-strom.md#dynamic-tariffs-v310)); quarter hours as in the next row |
| Did shifting into cheap quarter hours pay off? What do the battery and § 14a module 3 bring? | Insights → Flexibility (since v3.3.0) | consumption per quarter hour from a portal file or from Home Assistant, wholesale prices per quarter hour from SMARD ([Valuing flexibility](flexibilitaet.md)) |
| How well does the heat pump work, what does § 14a module 1 bring? | card “Heat pump {year}”; in the contract “Reduced grid fee (§ 14a EnWG, module 1)” | a meter of its own and a heat meter ([use case C](#c--pv-household-with-a-heat-pump)) |
| What does the battery lose? | PV generation → card “Battery {year}” | charging and discharging meters ([PV §7](../verstehen/12-pv.md#7-battery-v310)) |
| All readings without typing | every utility | Home Assistant sends them in the evening via `POST /api/ingest` ([Home Assistant](home-assistant.md)) |

The app shows the charging record and the heat pump card from the level
“Experienced” since v3.7.0, the Flexibility page at every level since v3.6.0
(with the recalculation per meter from “Expert”), and the wholesale prices
under “Tariff switch” from “Expert”.

**In the sample household “House with heat pump and PV”:**

```text
Charging sessions from evcc 2025 (made up): 152 sessions, 2,618 kWh,
  about 27 % of it from the sun (April to September almost 50 %, October to March 9 to 14 %),
  price according to evcc €629 in total
Offer “Electricity Dynamic” for comparison: mark-up 19.4 ct/kWh, standing charge €11.90/month
Flexibility 2025 (consumption made up, wholesale prices per quarter hour real from SMARD):
  heat pump profile factor 0.95 · battery charges at avg. 4.51 ct, discharges at avg. 10.68 ct (about €104)
  · § 14a module 3 on the heat pump about €72 saving
```

The sample household brings the monthly wholesale averages and, for 2025, the
wholesale prices per quarter hour; in your installation you fetch them with
“Load from SMARD” or on the Flexibility page. All figures:
[Valuing flexibility → sample household](flexibilitaet.md#9-to-look-at-the-sample-household).

**Since v3.3.0: “Valuing flexibility”.** Energietracker stores values per
quarter hour — from portal files, from Home Assistant (ingest with a
timestamp) and wholesale prices from SMARD, only when you tap it — and with
them shows under Insights → Flexibility:

- **Success of shifting:** kWh in cheap and negative quarter hours, your own
  average price against the wholesale average (profile factor) and the
  advantage on the wholesale share, per month and per electricity meter; wallbox and heat pump first as controllable.
- **Dynamic tariff check with your real load profile** instead of the monthly
  average, when looking back under Tariff switch.
- **Battery by wholesale price:** what charging at low and discharging at high
  prices brings.
- **§ 14a module 3:** the saving from shifting into the grid operator’s
  low-tariff time windows, with the time windows on the contract.

Control stays outside even then. Step by step:
[Valuing flexibility](flexibilitaet.md).

**What Energietracker cannot do (as of v3.3.0).**

- It gets quarter hours only from a portal file or from Home Assistant; it
  builds none from the charging sessions of evcc.
- The switching decision ahead still calculates a dynamic tariff with monthly
  averages; only the look back uses your own load profile.
- Module 3 does not change the contract’s costs: balance, forecast and bill
  check calculate with the unit price entered; the saving appears only on the
  Flexibility page.
- It does not record electricity that the car gives back (V2H, V2G); the
  charging sessions from evcc count only what was charged.
- It does not count feed-in at a negative wholesale price. For new PV systems it
  only points out the rule
  ([PV §10](../verstehen/12-pv.md#10-negative-wholesale-prices-v310)).

### The legal situation in brief (as of 9 October 2026)

Not legal advice — what counts are the law, the regulator’s determination and
your grid operator’s price sheets. The rules are German.

- **§ 14a EnWG — controllable consumer devices.** Since 1 January 2024 two
  determinations of the Federal Network Agency (Bundesnetzagentur) apply — on
  control (ruling chamber 6, BK6-22-300) and on grid fees (BK8-22/010-A) —, for
  example to heat pumps and private wallboxes: the grid operator
  may throttle them during bottlenecks, and in return the grid fee drops.
  **Module 1** is a flat reduction per year. **Module 2** lowers the grid-fee
  unit price to 40 % with a meter of its own; whether it pays off is worked out
  *(v3.15.0)* by the card “§ 14a: module 1 or 2?” under Tariff switch
  ([Electricity](../verstehen/02-strom.md#module-1-or-2-v3150)). **Module 3** is a time-variable
  grid fee in three stages (high load, standard, low load) — only on top of
  module 1 and with a smart metering system. Grid operators have had to offer
  and bill module 3 since 1 April 2025; in May 2026 the Federal Network Agency
  found that in many places this happens not at all or only inadequately, and
  threatened two grid operators with coercive fines (deadline 30.09.2026).
  Sources:
  [Bundesnetzagentur, 27.11.2023](https://www.bundesnetzagentur.de/SharedDocs/Pressemitteilungen/DE/2023/20231127_14a.html),
  [Bundesnetzagentur, grid fee reduction](https://www.bundesnetzagentur.de/DE/Vportal/Energie/SteuerbareVBE/Netzentgelt_table.html),
  [Bundesnetzagentur, 28.05.2026](https://www.bundesnetzagentur.de/1108084)
  (all in German).
- **Negative prices — the “solar peak act”.** The act to avoid temporary
  generation surpluses (BGBl. 2025 I Nr. 51, promulgated on 24.02.2025) applies
  to PV systems commissioned **from 25.02.2025**. In periods with a negative
  wholesale price their remuneration drops to zero (§ 51 EEG) — for systems
  below 100 kW from the calendar year after a smart metering system is
  installed. In return the support period gets longer (§ 51a EEG). Until a
  smart metering system is installed and control has been tested, new systems
  below 100 kW with a feed-in tariff may feed in at most 60 % of their installed
  capacity (§ 9 (2) EEG; plug-in solar devices up to 2 kW excepted). Older
  systems stay under the old rules (§ 100 (3b) and (46) EEG) — including the 2023
  system in the sample household. Sources:
  [BGBl. 2025 I Nr. 51](https://www.recht.bund.de/bgbl/1/2025/51/VO.html),
  [§ 51 EEG](https://www.gesetze-im-internet.de/eeg_2014/__51.html),
  [§ 51a EEG](https://www.gesetze-im-internet.de/eeg_2014/__51a.html),
  [§ 9 EEG](https://www.gesetze-im-internet.de/eeg_2014/__9.html),
  [§ 100 EEG](https://www.gesetze-im-internet.de/eeg_2014/__100.html)
  (all in German).
- **MiSpeL — batteries with grid and solar power.** On 1 October 2026 the
  Federal Network Agency adopted its determination on the market integration of
  storage and charging points (file no. 618-25-02). Batteries and bidirectional
  charging points may now store grid and solar power mixed and feed it back
  without losing the EEG support. Two routes: the **demarcation option** (a
  meter of its own, recording per quarter hour, open to all) and the **flat-rate
  option** for solar systems up to 30 kWp (one quarter-hour meter at the house
  connection is enough). In both, the only support is the market premium, i.e.
  direct marketing; with a fixed feed-in tariff — as in the sample household —
  the “exclusivity option” remains, and the battery may then store only
  electricity from your own system to keep the support. Until 30.09.2027 the
  determination applies only with the consent of grid operator and metering
  operator; the flat-rate option also awaits state-aid approval from the
  European Commission. Sources:
  [Bundesnetzagentur, 01.10.2026](https://www.bundesnetzagentur.de/SharedDocs/Pressemitteilungen/DE/2026/20261001_Mispel.html),
  [MiSpeL procedure page](https://www.bundesnetzagentur.de/DE/Fachthemen/ElektrizitaetundGas/ErneuerbareEnergien/EEG_Aufsicht/MiSpeL/start.html),
  [background paper](https://www.bundesnetzagentur.de/DE/Fachthemen/ElektrizitaetundGas/ErneuerbareEnergien/EEG_Aufsicht/MiSpeL/DL/Hintergrundpapier.pdf?__blob=publicationFile&v=3),
  [determination](https://www.bundesnetzagentur.de/DE/Fachthemen/ElektrizitaetundGas/ErneuerbareEnergien/EEG_Aufsicht/MiSpeL/DL/MiSpeL_TenorMitBegruendung.pdf?__blob=publicationFile&v=2)
  (operative points 5 and 9; all in German).
- **Bidirectional charging.** Settled: for the grid fee exemption of storage,
  § 118 (6) sentence 3 EnWG refers to § 21 EnFG, and that section puts charging
  points for electric cars on a par with storage. For grid power the car later
  gives back to the grid, levies and grid fees therefore do not apply; for the
  driving power they still do. The quantities must be recorded in line with
  metering and calibration law; MiSpeL sets out how — according to the Federal
  Network Agency, V2H and V2G then work “even without a second meter”. Open: the
  transition period until 30.09.2027 and the approval of the flat-rate option
  (see MiSpeL). What grid fees for storage and bidirectional charging points
  will look like in future is being settled by the Federal Network Agency in
  its ongoing procedure on the general grid fee system (AgNes). The exemption
  under § 118 (6) EnWG only covers storage commissioned by 04.08.2029, for 20
  years and only for the grid access charges. **Electricity tax:** whoever
  feeds power from the car back during bidirectional charging is not treated as
  a supplier for that; if it is used at the charging point without the public
  grid (V2H), no electricity tax arises (§ 5a (3) StromStG). For V2G into the
  grid the provision does not say so. Sources:
  [§ 118 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__118.html),
  [§ 21 EnFG](https://www.gesetze-im-internet.de/enfg/__21.html),
  [§ 5a StromStG](https://www.gesetze-im-internet.de/stromstg/__5a.html), background
  paper and determination (reasons, section 3.2.2.2) as above.

---

<a id="case-cascade"></a>
## H — Cascade with heat pump, HT/NT and solar *(v3.9.0)*

**Situation.** An own house with a solar system and a heat pump. The heat pump
has its own tariff; household and heat pump are billed by peak and off-peak
rate (HT/NT). Three meters hang one behind the other
([#40](https://github.com/Bingerminger/energietracker/issues/40)):

```text
            Grid
              │
   ┌──────────┴──────────┐
   │ Z1  bidirectional   │  import HT (1.8.1) · import NT (1.8.2) · feed-in (2.8.0)
   │     meter           │
   └──────────┬──────────┘
              ├────────────────── Heat pump    = Z1 − Z2 (per HT and NT), own tariff
   ┌──────────┴──────────┐
   │ Z2  household       │  HT (1.8.1) · NT (1.8.2), own tariff · feed-in (2.8.0)
   └──────────┬──────────┘
              ├────────────────── Household with EV charger
              │
   ┌──────────┴──────────┐
   │ Z3  solar output    │  feed-in (2.8.0) = all of the solar power
   └──────────┬──────────┘
              Solar system
```

Three contracts: heat pump (HT/NT), household (HT/NT) and the feed-in tariff.
Z1 measures everything that passes the grid connection. The heat pump has no
meter of its own: its electricity is the **remainder** of Z1 after deducting Z2,
**per register** as the supplier bills it: HT minus HT, NT minus NT. All three
meters count backwards (2.8.0): Z3 all of the solar power, Z2 what the
household leaves of it, Z1 what goes to the grid after the heat pump.

**What it is called.** The names of metering concepts vary by grid operator.
The Bavarian energy and water industry association (VBEW) calls this setup
“MK C3: surplus feed-in with cascade metering”: Z1 for import and export, Z2
for import, Z3 for the output of the generating plant, and in between only
controllable consumers such as the heat pump (VBEW metering concepts, handout
for choosing a metering concept, edition 09.2024,
[PDF, German](https://www.swm-infrastruktur.de/dam/jcr:94f532d5-e88c-4339-b0c7-e91180681ed7/vbew-messkonzepte-erzeugungsanlagen.pdf)).
Others describe the cascade the other way round, with the heat pump’s meter
behind the main meter
([Verbraucherzentrale Niedersachsen, German](https://www.verbraucherzentrale-niedersachsen.de/node/126144),
as of 13 October 2026). What counts is the metering concept your grid operator
confirms. The app calculates both variants: the rear meter with its own
contract is deducted.

**Setup.**

<!-- doc-claim: concept-wizard (metering-concepts.test.mjs) -->
Fastest with the **Set up metering concept** assistant *(v3.9.0)*: under
**Meters** of electricity or under **Household → Utilities → Metering
concept**. Answers: solar system, “Heat pump with a heat pump tariff”, HT/NT
“Yes, on every import meter”, layout **Cascade**. It creates the meters per
register with OBIS code, both groups, feed-in, solar generation and the three
contracts; existing meters you assign instead of creating them twice. Since
v3.10.0 it also creates the feed-in register of Z2 and gives solar generation
(Z3) the code 2.8.0; the diagram shows the solar system behind Z2. Before that
the app makes a backup. By hand it goes like this:

1. Under **Household → Utilities → Active utilities** activate
   electricity, solar feed-in and solar generation.
2. Create one electricity meter per **register**:
   - “Z1 import HT” and “Z1 import NT”, role “Heat pump (heating electricity)”,
   - “Z2 household HT” with parent meter “Z1 import HT” and “Z2 household NT”
     with parent meter “Z1 import NT”, role “Household”.

   HT hangs behind HT, NT behind NT. Then two **groups**: “Z1 heat pump” with
   Z1 HT and NT, “Z2 household” with Z2 HT and NT
   ([meter topology](../verstehen/13-meter-topologie.md#2-meter-groups)).
3. Under solar feed-in create the meter “Z1 feed-in”, under solar generation
   “Z3 solar output”. If Z2 also counts backwards *(v3.10.0)*: under solar
   feed-in a second meter “Z2 feed-in” (register 2.8.0), and there under
   **Feed-in in the cascade → Feed-in register of** choose “Z2 household HT”.
   It then does not count as feed-in to the grid.
4. Contracts: a **group contract** on “Z1 heat pump” with the unit price per
   register (HT, NT), one on “Z2 household”, and the feed-in tariff on
   “Z1 feed-in”.

**What the app calculates** *(invented values for one month)*:

<!-- doc-claim: cascade-example (CascadeMeteringTest) -->
```text
Z1 import HT 400 kWh, NT 300 kWh · Z2 household HT 150 kWh, NT 100 kWh
Feed-in 250 kWh · solar output 600 kWh

Heat pump   (400 − 150) × 30 ct + (300 − 100) × 20 ct + 10 € =  125.00 €
Household    150 × 35 ct + 100 × 25 ct + 12 €              =   89.50 €
Electricity total 700 kWh                                     214.50 €
Feed-in tariff 250 × 8 ct                                      20.00 € revenue
Self-consumption 600 − 250 = 350 kWh · self-sufficiency 350 / (350 + 700) = 33 %
```

- The heat pump contract only bills the **remainder**, each register at its
  own price. The meter, the balance card and the bill check say how: “450 kWh,
  per register HT 250 kWh = 400 kWh − 150 kWh · NT 200 kWh = 300 kWh −
  100 kWh” ([remainder billing](../verstehen/13-meter-topologie.md#remainder-billing-v390)).
  If Z2 HT measures more than Z1 HT in a month, HT bills 0 kWh there and the
  note asks you to check the readings; NT does not get smaller because of it
  *(v3.10.0)*. The blended price of HT and NT (forecast, balance estimate,
  tariff comparison) also follows the remainder per register.
- The electricity total is the grid import at Z1 (700 kWh, Z2 not on top),
  the costs are those of both contracts.
- Self-consumption and self-sufficiency use Z1 as grid import, the feed-in at
  Z1 and the output at Z3 ([solar](../verstehen/12-pv.md)).
- Seasonal performance factor, efficiency and “electricity by role” in the
  annual report take the remainder for the heat pump, not all of Z1.

<a id="feed-in-in-the-cascade"></a>
**Feed-in at every meter** *(v3.10.0)*. If Z2 and Z3 also count backwards, the
app calculates from the differences how much solar power each branch used
itself (invented values for one month, the figures from above):

<!-- doc-claim: cascade-feed-example (CascadeFeedTest) -->
```text
Feed-in registers 2.8.0: Z3 600 kWh · Z2 400 kWh · Z1 250 kWh

Household    Z3 − Z2 = 600 kWh − 400 kWh = 200 kWh solar power used directly
Heat pump    Z2 − Z1 = 400 kWh − 250 kWh = 150 kWh solar power used directly
together                           350 kWh (generation − feed-in to the grid)

Heat pump total  450 kWh remainder from the grid + 150 kWh solar = 600 kWh
Household total  250 kWh from the grid           + 200 kWh solar = 450 kWh
```

- Feed-in to the grid and the feed-in tariff stay with Z1 (250 kWh); the
  register of Z2 does not count on top.
- Under **Solar generation** the card **Solar power per branch** shows the
  yearly figures. The energy flow shows the heat pump with 600 kWh (remainder
  plus solar), “electricity by role” in the annual report gives each branch its
  solar power, and the seasonal performance factor divides the heat by all of
  the heat pump’s electricity (600 kWh instead of 450 kWh a month).
- Only months covered by all three registers count. If a branch is below zero,
  it gets 0 kWh there.
- **Measured or estimated** *(v3.10.0)*: if a reading is
  distributed in a month, for example because Z3 is read only quarterly or a
  reading is missing at Z2, the split between the months is an estimate. The
  card then puts ≈ in front of the branch and says how many months are
  distributed; the heat pump shows ≈ at the electricity for those months and no
  performance factor, the seasonal performance factor still covers all months.
  The card only says “Please check the readings” if all readings of the month
  are measured and a meter further forward still counts more backwards than the
  one behind it.
- **Yearly figures exact across a gap** *(v3.10.0)*: in a month a branch is
  never below zero. For the yearly figures (solar power per branch in the year,
  seasonal performance factor, heat pump in the yearly energy flow) a
  distributed month counts with its full value, even below zero: distribution
  only shifts amounts between the months of a gap, and this way the sum is
  exact. A measured contradiction, by contrast, counts as 0 and stays reported;
  it is a reading error and is not offset against other months.
- The efficiency figure still counts the front heat pump with grid electricity
  only and says so on the tile (“Heat pump: grid electricity only”).

**Limits.**

- Without a feed-in register on Z2 no meter measures how much solar power goes
  to the heat pump. Then the annual report assigns self-consumed solar power to
  the household, as up to v3.9.0.
- The app calculates a cascade with one meter behind Z1 (Z2) and the solar
  system behind it. If the solar system hangs directly behind Z1, Z2 counts
  nothing backwards; a feed-in register on Z2 is then not needed.
- Storage that mixes grid and solar power (MiSpeL) is not calculated by the
  app yet. What the determination allows is under
  [G → the legal situation in brief](#the-legal-situation-in-brief-as-of-9-october-2026).

---

<a id="case-balcony"></a>
## I — Plug-in solar *(v3.15.0)*

**Situation:** a flat, often rented, with a plug-in solar device at the socket.
There is no feed-in meter; the question is **how much it saves and when it has
paid for itself**. Nobody counts the feed-in.

**Setting up:**

1. In the assistant under “What else do you have?” choose **“Plug-in solar”**. It
   creates the PV generation meter with the tick “plug-in solar”.
2. “Getting started” leads to **“Assume self-consumption”**: enter the share of
   generation you use yourself. With a battery it is usually higher; if your
   old meter runs backwards, enter 100 %
   ([PV §8](../verstehen/12-pv.md#8-plug-in-solar-v310)).
3. Then **“Enter the purchase price”**: the item opens the meter dialog with
   “Purchase price (incl. VAT)” and “In operation since”.
4. Read the generation by hand (inverter display, the device’s app) or send it
   from a metering smart plug in Home Assistant
   ([guide](home-assistant.md#plug-in-solar-with-a-metering-smart-plug-v3150)).

**What you see:** on the overview, at every level, the answer **“Has the
plug-in solar paid for itself?”** with the saving since commissioning and “Paid
back since …” or “Paid back probably by …”. In the PV generation view the card
“Payback” comes first. The saving is an **assumption** (generation × share ×
unit price) and is shown as one. What the device changes in your grid purchase
is measured by the baseline date “Plug-in solar in operation” on the
electricity meter.

**To look at:** the sample household **“Flat with plug-in solar”**: two people
renting, one 800 VA device since April 2025, daily readings from Home
Assistant, purchase price and baseline date. The generator calculated its share
from a model of its own (generation and consumption per hour), not from the app.

---

## Which use case fits me?

| If you say … | Use case | To look at ([load](#sample-households-to-look-at-v320)) |
|---|---|---|
| “I type values myself but want order with main/sub-meters.” | A | “House with gas heating” (garden meter as a sub-meter) |
| “I have Home Assistant and never want to type again.” | B | — |
| “I have PV (+ a heat pump).” | C | “House with heat pump and PV” |
| “I manage several residential units.” | D | — |
| “I charge a company car at home.” | E | “House with heat pump and PV” |
| “I rent; my heating comes with the consumption information.” | F | “Renting” |
| “I have a district heating contract.” | F | “Flat with district heating” |
| “I heat with gas, heating oil or pellets.” | [Set up an empty house](../einstieg/tutorial-haus-einrichten.md) | “House with gas heating” (gas), “Showcase” (heating oil and pellets) |
| “evcc or Home Assistant control my car, battery or heat pump.” | G (+ B) | “House with heat pump and PV” |
| “My meters hang one behind the other (cascade), with HT/NT and solar.” | H | — |
| “I have plug-in solar and want to know when it pays for itself.” | I | “Flat with plug-in solar” |
| “I just want to see everything first.” | — | “Showcase” (all nine utilities) |

All cases can be combined — e.g. a landlord (D) with an HA push (B) per unit.
To get started: [Getting started](../einstieg/erste-schritte.md).

---

[← Compendium index](../README.md)
