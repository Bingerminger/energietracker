# Changelog (English)

All notable changes, in English from version 3.4.0 on. The German
[CHANGELOG.md](CHANGELOG.md) is the complete record, including every earlier
version. Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and [Semantic Versioning](https://semver.org/).

---

## [3.15.1] — 2026-12-29 — Bug fixes: comparisons, workshop, turn of the year, inbox

PATCH release without new features and without a schema step (stays 1.8.0). After the release we recalculated 3.15.0
thoroughly once more and fix **the bugs we found in one go**. Some figures change as a result, they are listed below with
old and new values. **The update does not change any stored data.**

### Summary

- **Comparisons with equal sides** ([#134], [#135]): an offer with exactly your prices now gives €0 difference everywhere,
  also with § 14a module 1 and for district heating with capacity and metering charges.
- **Turn of the year** ([#136], [#137], [#138]): PV feed-in with an advance plan no longer reports “Advance too high” on
  1 January, and a first advance in the following month counts from the first day of the contract.
- **Inbox** ([#139], [#140]): “monthly, first due on …” no longer becomes one payment a year, and unclear prices stay open
  instead of silently going into the contract.
- **Backup** ([#142]): a damaged receipt no longer makes any backup unusable. The app names it.
- **Workshop** ([#144] to [#148]): groups, subsidy, long loans, an empty standing charge and a tight budget are calculated correctly.
- **Meter readings** ([#141], [#152]): two readings on the same day and two meter replacements without a reading in between
  no longer lose consumption.
- **CO₂ costs shared with the landlord** ([#150], [#151]): a full year and a part of a year are calculated alike, no part of the year is
  missing after a change of supplier, and the app names the next open deadline.
- **Plug-in solar and PV** ([#155]): months without an electricity price no longer count as €0 in “When has it paid off?”.
- **Contracts and submeters** ([#153]): a hot water meter with its own contract behind the gas meter, and a contract that ends in the
  middle of a month, are billed correctly.

### For existing installations

- ⚠ **Please check once: contracts from bills** ([#139], [#140]). The update does not change contracts already created.
  - **Advance:** is there a single day below the advance row, for example “Due dates according to the bill: 01/05/2026, then
    yearly on the same days”, and you pay monthly? Then set the rhythm of the row to “every 2 months”, straight back to
    “every month”, and save.
  - **Prices:** is the working price strikingly low? Is the waste water price above the printed one? Then please correct it.
  - **Open documents** in the inbox show the new proposals at once. Only if quantity and price have the same digits do they need
    “Read again”.
- ⚠ **Please make a new backup** ([#142]): backups made up to 3.15.0 with a damaged receipt still cannot be restored. If the app
  names no receipt after “Save backup”, everything is fine.
- ⚠ **CSV import with several readings on the same day** ([#141]): if you imported the same table more than once, import it once
  more. After that the last row of the day applies.
- ⚠ **CO₂ costs after a change of supplier** ([#151]): please check under “To do” whether a deadline is running for you. With two gas
  bills in one year the earlier one disappeared so far.

### Fixed

#### Tariff comparison, dynamic tariff and § 14a

- **Both sides calculated alike** ([#134]): in the retrospective and on the card “Is a dynamic tariff worth it?” the grid fee
  reduction under § 14a module 1 counted only for your contract, and in the retrospective for district heating so did the
  capacity and metering charge. An offer therefore looked too expensive or too cheap. “Tariff switch” now includes both on
  both sides.
- **Only fully billed months** ([#134]): months without a contract, or with a start, an end or a gap within the month, counted
  against the full offer. Now only fully billed months count, and the app says how many there are.
- **Dynamic tariff with your load profile** ([#135]): if the heat pump or wallbox behind the house connection has its own
  contract, the offer was calculated with the daily pattern of the whole house. Now without it. For day and night rate the
  quarter hours of both registers and their metering system count.
- **§ 14a** ([#149]): module 3 on the contract of a meter group is evaluated. If module 3 costs more than it saves, card and
  annual report show the loss, and the card the result without module 3 next to it. Module 1 counts from its start and no longer
  once it has ended; the metering charge check splits the cap by days.

#### Turn of the year, advance and feed-in

- **PV feed-in with an advance plan** ([#136]): at the start of the year the card reported “Advance too high” although it fitted.
  This affected systems without solar radiation data or with less than half a year of readings. The app now names an amount only once
  at least as many days are measured in the billing year as are still left. Until then it says “No expected amount yet”; the sensor
  in Home Assistant reports “unknown”.
- **Starting in the middle of the year** ([#136]): with an advance plan, advances, remuneration and payouts count from your first
  reading. So far the advances of all months stood against a remuneration that only started with it.
- **Water without an advance** ([#136]): from 1 January to the first reading the card said “Advance fits” and “balanced”. It now says
  “Not enough readings yet”.
- **First advance only in the following month** ([#137]): until then the app said “No advance entered” and showed as costs only
  what was left after the advances. Now the entered advance counts from the first day of the contract, and the card names it with
  its date. The annual report no longer gives advice on an advance that does not exist.
- **“Price from 1 January missing”** ([#138]): the notice stays if you only enter the new amount for module 1.

#### Inbox

- **A single due date** ([#139]): if the bill said “€110 a month, first due on 1 May”, the app then counted a single instalment a
  year. The balance showed a high back payment. Now that day is the start, and the plan goes on in the rhythm of the bill.
- **Doubtful prices stay open** ([#140]):
  - Several working prices on the same day (day and night rate, electricity tax in a line of its own): only the last line went
    into the contract. Now the price stays open, and the contract is not ticked in advance.
  - Drinking water at 7 % and waste water without VAT: the 7 % are no longer added to the waste water price.
  - A price without a recognised unit, day or component, and a standing charge without “per month” or “per year”, show as an
    open point of the proposal.
  - “7.600 kWh x 7,60 ct/kWh”: a quantity and a price with the same digits are no longer mixed up.
  - “Basic supply” or “special contract” only goes into the contract if the bill says so.
  - A new advance payment without a readable start and a due date read with doubt are named.

#### Workshop “What can we save?”

- **Groups** ([#145]): meters with a shared contract (such as peak and off-peak) count as one meter. Their standing charge was
  missing, and a new heating replaced only the first register. The forecast of a group whose meters have their own contracts now
  includes their standing charges.
- **Offers** ([#134], [#146]): an offer with your current prices gives €0 difference. If you leave the standing charge empty, it stays
  as today.
- **Money** ([#144]): a subsidy only counts for a new heating and the roof, if you rent for balcony solar. If a loan runs longer
  than 20 years, the remaining debt is deducted from the gain and named. The battery replacement only counts with a battery. The
  calculation path names everything needed to check it.
- **Heat pump and electricity** ([#147]): the performance factor from an offer no longer changes an existing hybrid heating. “Less
  electricity” means the household, not a heat pump with its own contract.
- **Search** ([#147]): with a tight budget it also proposes the best solar size, not just the nearest coarse step.
- **When renting** ([#146]): if the settings say “in a rented home”, the workshop starts with rented and suggests balcony solar, not a
  solar system, battery and roof. The same applies to the demo of the rented households.
- **Kept options** ([#148]) stay when you switch to another page, until data changes.
- **Cancelling the search** ([#148]): the page no longer stays empty and no longer shows suggestions for the old budget. It says that the
  search was cancelled and offers “Try again”.
- **Keyboard and mouse** ([#148], [#156]): after every input the focus stays on the slider, field or button. After entering a value, the
  first click on a tile works too.
- **Names** ([#148]): in the report a new heating is called “Heating” instead of “Further change”; § 14a, disconnecting the gas supply and
  the installation for module 2 have their names everywhere as well.
- **How certain is it?** ([#148]) only says “in none of the cases” when there really is none.
- **Outside Germany** ([#148]): no more reference to the German Federal Network Agency, no question about the smart meter and no
  explanation of the German feed-in limit.

#### Meter readings and bill check

- **CSV import with two readings on the same day** ([#141]): the last row of the day now applies at every import, as the preview
  says. So far, importing the same table a second time let the earlier row overwrite the reading. On the day of a meter
  replacement this holds per device, also when moving a household.
- **Two meter replacements between two readings** ([#152]): the consumption of the meter in between counts.
- **Two different readings on the same day** ([#152]): no consumption is lost any more, the one created last counts. If a reading
  “only for the bill” stands next to yours, costs, balance and the bill check use that one and the monthly values use yours. When
  editing, the app now asks whether to replace an existing reading, as it does when adding one.
- **Bill check with partial quantities** ([#154]): if you have not read the meter since a price change, the app takes the price from
  your contract instead of reporting it as missing. A wrong price on the bill is noticed, for water too. It only says “matches” with
  a measurement of your own. If one register of a peak and off-peak group lacks a monthly price, the check
  shows the lines of both registers again; the totals were right.
- **“Hot water only” meter with its own contract** ([#153]): if it sits behind the gas meter and you rarely read both, the main contract
  billed too much consumption. In summer the calculation turned negative, and the app set it to zero without offsetting it. Now the total
  between two readings is correct, in the monthly values, the balance, the billing year and the bill check.
- **Contract that ends or starts in the middle of a month:** if the latest reading was estimated, or several meters form a group (such as
  peak and off-peak), “Balance on …” counted only part of that month’s costs. Now all days of the contract count, as in the bill check.

#### CO₂ costs shared with the landlord

- **One amount per year** ([#150]): if you rarely read your gas meter, the whole year now counts the same amount as your contract, by
  degree days. So far a full year was calculated by days and a part of a year by degree days; moving in on 2 instead of 1 January could
  change the stage. The CO₂ of the billing years and the yearly total for Home Assistant (`year_to_date`) now follow the split too.
- **After a change of supplier** ([#151]): if one of two gas bills of the year is missing or carries no CO₂ information, its days come
  from your consumption. So far the emissions of the first bill counted as those of the whole year, and stage and refund were too low.
  If the bills do not match the year, the card names the days.
- **Deadline for the refund** ([#151]): with two gas bills in a year the app names the next open deadline.
- **CO₂ scenario of the forecast** ([#150]): the surcharge per kWh is rounded only once.

#### Backup, documents and sample household

- **Damaged receipt** ([#142]): if the file of a receipt was damaged on disk, no backup made afterwards could be restored, nor could
  “Back to before” after a sample household, and the app said nothing. It now checks every receipt when backing up, leaves out a
  damaged one and names it: after “Save backup”, under “To do” and in `/api/health`.
- **Backup during a change** ([#142]): if a receipt was deleted or the first quarter hour of a series arrived during the download,
  the file was unusable. The same applied to a damaged quarter-hour series.
- **Documents and inbox** ([#142]) also open if a backup edited by hand brought unreadable values.
- **Document at two utilities** ([#143]): if you also filed a document at a meter of another utility, it disappeared from the
  contract. It is now shown in both places. Lost links do not come back by themselves; file the document at the contract again.
- **Photos of bills and contracts** ([#143]) stay under “Documents” like PDFs when you delete values or a meter with its data. So
  far they were gone after 24 hours.
- **“Document” dialog** ([#156]): choose first, then **“File”**; so far a typed letter filed the document right away. The keyboard
  focus stays in place and returns to the right row on closing.
- **Leaving the sample household** ([#160]): if Home Assistant had sent many readings in the meantime, “Back to before” took very
  long on small servers, because the app checked all readings again after each one. It now only checks what is new.

#### Plug-in solar and PV

- **When has it paid off?** ([#155]) Months without an electricity price counted as €0 and made the benefit too small. They are now left
  out, and the app says “without … months: electricity price missing” with the way to the contract. If it knows fewer than twelve months,
  it adds “extrapolated from … months”. This applies to the overview, the tile, the card and the annual report.

#### Sign-in, operation and use

- **Switching sign-in back on** ([#157]): if you had deleted “admin”, the app creates that person again with the new password. So far the
  new password worked for nobody. Everyone else keeps their role and password.
- **Contracts and periods** ([#158]): a rejected entry no longer creates a meter.
- **Docker** ([#158]): a far too large number in `ET_FPM_MAX_CHILDREN` gives a warning and the default of 5.
- **Screen readers** ([#156]): in the bill check and the tenancy, all fields in rows have a name.
- **Readings recorded offline** ([#156]): sending them later shows one message instead of several.
- **Readability** ([#156]): more contrast for the priorities in the dark annual report and for existing entries in the inbox.

#### Docs

- **Inbox** ([#159]): when a credit statement you take over does not appear under “Payouts” of the card.
- **Help in the app** ([#159]): the first line was missing in some paragraphs and list items.
- **Annual bill and moving** ([#159]): what the balance shows after a refund entered by hand; readings at 00:00 when moving from Home
  Assistant.
- **Workshop** ([#159]): the feed-in tariff shows the rate the app suggests, and twice 30% less heating energy saves 51%.

### Figures that change

⚠ Only in the situations named, everything else stays the same to the cent. Examples from invented households.

| Where | When | 3.15.0 | 3.15.1 |
|---|---|---|---|
| Retrospective, offer with your prices | § 14a module 1 with €150 a year, 14 months | +€175.00 | €0.00 |
| Retrospective, offer with your prices | district heating with capacity and metering charge, 14 months | −€518.00 | €0.00 |
| Tariff switch, your contract in year 1 | heat pump with module 1 | €941.25 | €788.85 |
| Tariff switch, your contract in year 1 | district heating with capacity and metering charge | €1,084.25 | €1,554.65 |
| Card “Module 1 or 2?”, advantage of module 2 | module 3 costs €70.08 | €105.64 | €175.72, without module 3 €105.64 |
| Feed-in, expected amount on 10 January | advance plan, no radiation data | −€299.40 | no expected amount |
| Feed-in, “Still outstanding” | first reading in the middle of the year | €13.28 | €97.28 |
| Advances every two months, €140 | only one due date on the contract | €140 a year | €840 a year |
| Workshop, loan over 30 years | gain after 20 years | €2,946.18 | −€4,834.30 |
| Workshop, stage 2, own price | standing charge left empty, per year | €5,286.52 | €5,550.52 |
| Two meter replacements in one year | no reading in between | 1,320 kWh | 2,040 kWh |
| Two own readings on the same day | 3,538 and 3,550 | 538 kWh | 550 kWh |
| CO₂ split, whole year, 68 m² | gas read only on 1 May, unequal years | stage 4, €34.35 | stage 5, €49.31 |
| CO₂ split, 72 m² | two bills, only the first with CO₂ information | stage 2, €7.36 | stage 5, €54.61 |
| Forecast with CO₂ scenario €150/t | gas | +1.84 ct/kWh | +1.83 ct/kWh |
| Gas meter 25,500 kWh, behind it hot water 10,950 kWh with its own contract | both read once a year, main contract | 16,380 kWh | 14,550 kWh |
| “Balance on …”, energy costs up to 15 June | contract ends on 15 June, latest reading estimated | €475.50 | €498.00 |
| Plug-in solar for €480, paid off about | electricity price only known from October 2025 | February 2032 | March 2030 |


With two readings on one day or two meter replacements, consumption, costs and balance change in earlier years too. They mostly rise by
the amount that was missing. For heating gas with
readings not on the first of a month, CO₂ costs and the CO₂ of earlier years usually change by a few cents, consumption, costs and
balance do not. “Tariff switch” changes the amounts on both sides, the difference stays. If you
rent, the workshop shows different amounts because it now starts with rented. For large searches of the workshop the list of combinations
and the line “What does each further euro bring?” change as well.

### Changed

- **Interface:** new fields, nothing is removed. Two existing values are now `null` instead of 0 where the app knows nothing (named below).
  - `tariff-comparison`: `rows[].vs_real_months` · `dynamic-tariff-check`: `series_missing[]` · `para14a`: `result.without_module3`
    (only for a loss) · finding `metering_cap`: `facts.module_days`.
  - Contract status, `/api/summary` and AI: `feed_in_outlook_missing`; contract status: `next_advance`. `advance_missing` applies up
    to the settlement day instead of today.
  - Workshop in three stages: request `tenant`, response `money.rest_debt_eur`, `money.years[].rest_debt_eur`,
    `carriers[].base_eur_month` and more details in the calculation path; `saving.tariffs.*.base_eur_month` may be `null`.
  - `POST …/readings/import-csv?dry_run=1`: `effect` and `replaces` per row. `estimate_kwh` and `estimate_m3` of a partial quantity
    are `null` without a quantity of your own.
  - `attachments_damaged` in backups and responses, `checks.attachments` in `/api/health` (level `degraded`), kind
    `attachment_damaged` in agenda and tasks.
  - `GET /api/co2-costs`: `rows[].emission_days`, `estimated_emissions_kg` also counts days without a bill. `GET /api/co2-split`:
    `emission_days`, `estimated_emissions_kg`, `checks` knows `bill_days`. `co2_scenario.delta_ct_per_kwh` has five decimal places.
  - `GET /api/pv-summary`: `payback.months`, `months_without_price`, `months_without_readings`, annual row `months_without_price`,
    monthly row `price_missing_days`. Without a unit price, `bezug_price_ct` and `savings_eur` are `null` instead of 0.
  - `GET /api/countries`: `feed_in_cap` on the profile for Germany.
  - `rest_of` and the rows of `…/bill-check` carry `settled_kwh` if an amount is offset between the same two readings.

### Security

- Two hardenings: member rights, and hiding identifiers from the AI interface.

### Known limits

- **Electricity with a heat pump or wallbox that has its own contract:** if you rarely read the main meter and often read the meter behind
  it, the main contract bills too much. Always read both on the same days, then the amount is correct. A solution that also holds with
  solar power follows in a later version.
- If two gas meters each have their own contract, both count in “Today” of the workshop, but a new heating replaces only the first.
- Feed-in with an advance plan and without radiation data: the amount stays a rough value from July on too, because every remaining
  month counts like the average. A calculation by season follows with [#132].
- CO₂ split: if the new supplier only bills after twelve months, its bill counts entirely for the year in which it ends. The year of the
  change then only has the first bill, with a note on the missing days.
- In the retrospective an offer with a price step in the middle of a month uses the price of the first day for that month.

### Migration

None. Schema stays 1.8.0, backup format 3.0, CSV format 1.

### Tests

- 6,783 PHPUnit tests (3.15.0: 6,351) and 102 Node suites (100). New among them: every contract of all sample households, taken as an offer,
  gives €0 difference; a group counts like a single meter; every price and advance line of a reading is taken over or named; what
  the app backs up it can restore, even if something is written in the meantime.

[#132]: https://github.com/Bingerminger/energietracker/issues/132
[#134]: https://github.com/Bingerminger/energietracker/issues/134
[#135]: https://github.com/Bingerminger/energietracker/issues/135
[#136]: https://github.com/Bingerminger/energietracker/issues/136
[#137]: https://github.com/Bingerminger/energietracker/issues/137
[#138]: https://github.com/Bingerminger/energietracker/issues/138
[#139]: https://github.com/Bingerminger/energietracker/issues/139
[#140]: https://github.com/Bingerminger/energietracker/issues/140
[#141]: https://github.com/Bingerminger/energietracker/issues/141
[#142]: https://github.com/Bingerminger/energietracker/issues/142
[#143]: https://github.com/Bingerminger/energietracker/issues/143
[#144]: https://github.com/Bingerminger/energietracker/issues/144
[#145]: https://github.com/Bingerminger/energietracker/issues/145
[#146]: https://github.com/Bingerminger/energietracker/issues/146
[#147]: https://github.com/Bingerminger/energietracker/issues/147
[#148]: https://github.com/Bingerminger/energietracker/issues/148
[#149]: https://github.com/Bingerminger/energietracker/issues/149
[#150]: https://github.com/Bingerminger/energietracker/issues/150
[#151]: https://github.com/Bingerminger/energietracker/issues/151
[#152]: https://github.com/Bingerminger/energietracker/issues/152
[#153]: https://github.com/Bingerminger/energietracker/issues/153
[#154]: https://github.com/Bingerminger/energietracker/issues/154
[#155]: https://github.com/Bingerminger/energietracker/issues/155
[#156]: https://github.com/Bingerminger/energietracker/issues/156
[#157]: https://github.com/Bingerminger/energietracker/issues/157
[#158]: https://github.com/Bingerminger/energietracker/issues/158
[#159]: https://github.com/Bingerminger/energietracker/issues/159
[#160]: https://github.com/Bingerminger/energietracker/issues/160

---

## [3.15.0] — 2026-12-24 — What can we save? Workshop, documents, dynamic tariff

MINOR release without a schema step (stays 1.8.0). The focus is **three tools for decisions about your home:** the
**workshop “What can we save?”** calculates the whole house in three stages (today, save now, invest), suggests
combinations within a budget, says **how certain** the result is and puts everything into a **report as a PDF**.
**Documents** live in one place, with search, filters and readable names ([#124]), and filing or deleting no longer loses
anything ([#123]). **“Is a dynamic tariff worth it?”** applies every dynamic offer to your last twelve months ([#88]).
Alongside come **§ 14a: module 1 or 2?** ([#89]), **price changes between two readings split the way gas billing does**
([#81]), **prices, calendars and to-do lists for Home Assistant** ([#84], [#83], [#86]), **plug-in solar as a case of its
own** ([#100]), the **grid operator’s credit in the inbox** (experimental, [#82]), the **advance payment plan for feed-in**
([#128]) and the **electricity tax 2027**. Under the hood, **all German rules and yearly values live in a country core of
their own**, and the Docker image runs on **PHP 8.6**. **The workshop per meter is gone;** each of its levers has a place in
the three-stage workshop. API, CSV format 1, backup format 3.0 and the Docker environment grow additively only, except where
marked ⚠.

### Summary

- **Workshop “What can we save?”:** at the top of the Forecast page, at every level of the app. **Today, Save now,
  Invest** on one page; the stairs at the top show what you pay each month, every slider moves them. Stage 3 suggests
  combinations within your budget (such as “Lowest monthly burden”, “Paid back fastest”, “Biggest saving”) and shows what
  that means each month, how long the **lean stretch** lasts and from when you save. It calculates a heat pump (also
  instead of gas), hybrid heating, pellets, solar, a battery, plug-in solar, an electric car, insulation and “1 degree
  less”, paid from savings or with a loan. **Every value names its origin:** measured, from your house, guide value with
  source or your own value.
- **How certain is it?** Below the result you see in how many of 100 cases the choice pays off, calculated from 8,192 runs
  with different prices, coefficient of performance, weather and yield.
- **Report as PDF:** on every stage, **with the same figures as the page**, short or full with the calculation,
  assumptions, sources and questions for a specialist firm’s offer.
- **Documents** ([#123], [#124]): a menu item of its own, **“Documents”**, with all your papers, filed ones and PDFs on bills
  included, with search, filters and readable names. **The inbox shows the open ones.** Filing keeps the assignment,
  deleting asks first, and **nothing disappears on its own any more.**
- **Is a dynamic tariff worth it?** ([#88]): under Tariff switch (electricity, from “Experienced”) a card applies every
  dynamic offer to your last twelve full months, with quarter-hour prices since October 2025, as a range with named
  assumptions. If wholesale prices are missing at SMARD, **Energy-Charts** fills the gaps. Contracts with prices per month
  say for every month where its price comes from.
- **§ 14a: module 1 or 2?** ([#89]): a card under Tariff switch works out for a heat pump or wallbox whether a separate
  metering point with module 2 saves more than the flat reduction of module 1, **with solar from the quarter hours**, with
  module 3 through a shadow contract and with a dynamic tariff for the device alone. The workshop includes § 14a.
- **Price changes between two readings** ([#81]): the app splits the amount the way gas billing does, **heating gas by
  degree days**, everything else by days, **retroactively for all years**. If the bill shows **partial quantities**,
  “Check a bill” checks each part, for water per section. “To do” reminds you to take a reading at the price change.
- **Home Assistant** ([#83], [#84], [#86]): **prices per meter for the energy dashboard**, the reading at midnight in the
  push, **calendars** for deadlines and advance payments and **to-do lists** “To do” and “Notices” that can be ticked off in
  Home Assistant. **Integration 1.3.0** turns them into sensors, calendars and lists and adds diagnostics without your data.
  ⚠ **The template for the daily reading now runs at 0:00 instead of 23:55.**
- **Plug-in solar** ([#100]): “Has the plug-in solar paid for itself?” at every level, the saving in the “PV generation”
  tile, a sample household of its own and a guide with a metering smart plug.
- **Feed-in:** the **grid operator’s advance payment plan** on the contract, with “Advance too low” or “Advance too high”
  ([#128]), and the **grid operator’s credit** as a proposal in the inbox (experimental, [#82]).
- **New year without a new price, and electricity tax 2027:** if a price from 1 January is missing, “To do” says so from
  1 December to 31 January. The electricity tax falls by 1.95 ct/kWh in 2027; the notice therefore also comes **with a
  price guarantee** and names the reduction as a figure.
- **Forecast and result have different words** ([#122]): **“additional payment” and “credit” now only belong to
  results.** While the period runs, the app says whether the advance is enough. **No advance entered, no balance.** Balance
  and contract are shown as tiles at the top.
- **CO₂ price 2027: €65 per tonne**, plus a price of its own for district heating from installations in EU emissions
  trading.
- **Technology separate from the level** ([#104]): the switch “Show technology and connections” shows Home Assistant, AI,
  keys, evcc, home network, access and system at every level. Admins can hide the inbox.
- **Consumption:** choose the comparison year in the monthly chart, also weather-adjusted and in the billing year ([#92]),
  add a photo to a reading later ([#93]), a “hot water only” gas meter without weather adjustment ([#102]), the figures as a
  table below every chart.
- **Bugs of 3.14.0 fixed:** meter swap after existing readings ([#111]), the climate normal after the sample
  household ([#112]), “Remove unchanged readings” and edited readings ([#113]), the balance of a contract with a refund or
  back-payment ([#114]), advance payments from the inbox ([#115]), water in the tenancy report ([#116]), “Set up” and AI
  proposals ([#117]), the source after a move ([#118]), “backup” instead of “snapshot” ([#119]), the field `basic_supply`
  ([#120]), docs ([#121]) and **old styles after an update** ([#127]).
- **Under the hood:** the **German country core** (every value with validity and source, every response of the app byte
  for byte the same before and after), **PHP 8.6** in the Docker image and in CI, the **start page’s figures in one
  request**, and large backups with many documents restore again.
- **Not in 3.15, unlike announced with 3.14.0:** guides in French, Italian, Spanish, Portuguese and Dutch, and the country
  profiles for Austria and Switzerland. The core of the docs is translated only together with further countries. For
  Austria and Switzerland **we are looking for a sample bill** (under “Known limits”).

### For existing installations

- ⚠ **The workshop per meter is gone:** sliders, example scenarios, saving, loading and comparing, result as an image,
  monthly values as CSV, ranking, optimisation within a budget and model comparison. **Each lever has a place in the
  three-stage workshop;** “Keep this option” and the report as a PDF replace saving, image and CSV. **The annual report
  still attaches saved scenarios.** Old bookmarks lead on (`#/forecast/print`, `?preset=cold_winter` and `mild_winter` to the
  winter switch). `POST /api/forecast/scenario` and the AI tool `run_scenario` stay.
- ⚠ **Home Assistant, daily reading: please switch.** In the automation set the time to **00:00** and in the REST command
  insert `"day": "midnight",` after the `date` line (Home Assistant guide, steps 3 and 4). With 23:55 the reading from the
  end of a day landed on that day, and every month got the first day of the next. Older readings stay; on the day you
  switch, the app spreads the consumption over two days, nothing is lost. Without `day` in the push everything stays as
  before. The examples for ioBroker, Node-RED and openHAB run at 0:00.
- **Integration 1.3.0** for Home Assistant comes as a release of its own: price sensors, calendars “Deadlines and dates”
  and “Advance payments”, to-do lists “To do” and “Notices”, “Download diagnostics”. It needs Energietracker 3.15.0 for
  this. **Existing sensors and entity IDs stay.** Ticking off from Home Assistant needs a key “Read and tick off”; with a
  key that may only read, the integration shows a repair notice.
- **Note “reading from Home Assistant unchanged”:** it no longer appears for meters that stand still for days for good
  reason (PV feed-in, battery, EV charger, garden water). Per meter, “Note when the reading stands still” switches it on or
  off.
- ⚠ **Heating gas with a price change between two readings, retroactively:** where a price change, the boundary of a
  billing year, a month boundary or the start of the balance lies between two readings, costs, balance, billing years and
  “Check a bill” of older bills shift, mostly by a few euros. **If your supplier bills differently,** choose “Split at a
  price change: by days” on the contract or enter the bill’s reading as a reading “only for the bill”.
- ⚠ **Balance words** ([#122]): a forecast no longer says “additional payment” or “credit” but whether the advance is
  enough. Without an advance entered the app shows no balance but the expected costs. This also applies to the annual
  report, the tenancy report and the AI interface; the figures stay.
- ⚠ **Contracts with a refund or back-payment** ([#114]): their balance counts, like the billing year, only additional
  advance payments up to the end. If you entered the result of a final bill by hand as a refund or back-payment, the ended
  contract shows that result again, with “settled on …” next to it. It is settled at €0.00 with the captured and booked
  final bill.
- ⚠ **Member rights:** adding a meter (also through “Set up metering concept” and “Household from documents”), choosing
  the utilities and starting the weather sync by hand is for admins only, on the server as in the interface. Everyone still
  sees the preview and the draft; the automatic sync at start stays for everyone.
- **“Experienced” now also shows keys, evcc, home network, access and system without a choice of your own** (until now
  from Expert). The switch “Show technology and connections” hides them; with sign-in every person has their own choice.
- **Climate normal** ([#112]): a climate normal now only counts at the configured location. If the stored one does not
  match the location, the home calculates without a normal until the next weather sync. If, after leaving a sample
  household with an older version, exactly its normal is still in the data folder, “To do” shows a notice about the
  location.
- **Two repairs at the first start:** readings after a meter swap that was recorded after them get the right device
  ([#111]); filed documents get their contract and meter back if a number in the document is unambiguous ([#123]). If
  anything changes, the app takes a backup first. After the first start the history says how many documents it was; there is no entry
  for the readings. Both repairs also run when you restore an older backup, then without an entry in the history.
- **Docker image on PHP 8.6.** The app still runs **from PHP 8.4**; tested with 8.4 to 8.6. An installation of your own
  needs **`mbstring` and `iconv`** (without `iconv` the PDF report stops). In the image, **`ET_FPM_MAX_CHILDREN`** sets the
  number of PHP processes (default 5 as before, 1 or 2 on small devices), and **a backup can be uploaded up to 1 GB** (every
  other upload up to 256 MB).
- **A web server of your own in front of the app** ([#127]): `.htaccess` and `docker/nginx.conf` now serve styles with
  `no-cache, must-revalidate`. If you configure Apache or nginx yourself, take over the rule (docs `webserver.md`).
- **Wholesale prices:** a new outgoing path to `api.energy-charts.info`, only on a tap and only when SMARD fails or has
  gaps. **`ET_MARKET_PRICES=off`** locks every request for wholesale prices.
- **From December to January** “To do” shows a notice for every contract without a price from 1 January, and for
  electricity contracts with a price guarantee beyond 1 January 2027 because of the electricity tax as well. Around New
  Year “To do” reminds you of the reading.
- **Readings from Home Assistant that you touched** (value, date, note, photo, flags) count as yours and stay with “Remove
  unchanged readings”. If a move or CSV import replaces a reading with another value, it reports `source: csv` afterwards.
- ⚠ **Interface, for your own scripts:**
  - `role` of gas meters (`/api/summary`, `/api/readings-overview`, annual report, AI) is `heating` instead of empty.
  - `DELETE /api/inbox/{id}` answers `409` with the list for an assigned document; `?confirm=1` confirms.
  - `POST /api/market-prices/sync-smard` and `…/sync-smard-intervals`: `429` after a request to pause, `403` with
    `ET_MARKET_PRICES=off`; if nothing is missing, a SMARD failure is no longer a `502` but success without new values.
  - A note in the history (`PATCH /api/activity/{id}`, `POST /api/agenda/done`, `POST /api/reminders/{id}/done`) is text or
    `null` only, otherwise `400 errors.activity.noteInvalid`.
  - CSV import per meter: unchanged rows count as `unchanged`, no longer as `overwritten`.
  - `/api/summary`: with an advance plan, `balance` and `projected_end_balance` of the feed-in are the outstanding amount.
  - `/api/summary`: without an advance entered, `verdict` is `null`; the figures stay.
  - Time series import of a dense series and the move “History from Home Assistant”: the reading of a day is the one at
    midnight, so new imports land one day later than up to 3.14.
  - `readings.csv` gets a 13th column “Uhrzeit” at the end.
- **Some figures change** (examples under “Changed”): heating gas with a price change, the balance of a contract with a
  refund or back-payment, water in the tenancy report, dynamic offers and contracts with prices per month, the forecast of a
  register under a group contract, the CO₂ price 2027, the metering charge of a PV system from 2027, CO₂ in the billing
  year at edge months, the month of a meter swap recorded later and a home with another place’s climate normal.

### Added

#### Workshop “What can we save?”

- **The whole house in three stages on one page:** **Today**, **Save now**, **Invest**. The stairs at the top show what
  you pay each month, every slider moves them. Stage 3 suggests combinations within your budget and shows what that means
  each month, how long the lean stretch lasts and from when you save. **Options can be compared side by side with “Keep
  this option”.** The workshop sits at the top of the Forecast page, with the detailed forecast per meter below it with
  “What if” and the CO₂ price. After the daily weather sync it recalculates.
- **What it calculates:**
  - Replacing the heating with a **heat pump, also for gas**, its electricity at the price of your own electricity contract
    and with your own solar; the **coefficient of performance from the heating surfaces** (the year built under Household →
    House suggests them), with the immersion heater when the heat pump alone is not enough.
  - **Hybrid heating** (gas stays, a heat pump joins) at the cheapest switch point; an existing one can be set to it, and
    your own sun lowers the switch point.
  - **Pellet heating**, new prices for heating oil and pellets, “tune the heat pump”.
  - **New or extended solar**, a battery (with replacement after 15 years), **plug-in solar** under § 8 (5a) EEG (modules
    up to 2 kWp, inverter 800 VA), an electric car with the fuel saved.
  - **Insulating the top floor ceiling** from physics (area, U-values, degree days), matched to the measured consumption.
  - **“1 degree less”, also with a heat pump:** heating share from the summer, effect from the heating degree days, with a
    range (heating threshold ± 1 degree, with and without a heating model).
  - A cheaper contract or a specific offer from “Tariff switch”, paid from savings or with a **loan**.
- **Every value with its origin:** measured, from your house, guide value with source and date, app default, app
  assumption or your own value. Values are prefilled where a sourced figure exists: **guide values for Germany** for solar
  and battery by size, heat pump, plug-in solar, maintenance, loan interest and the kilometres of an electric car, with the
  source in the country core. **The grant stays empty.** If a value is missing, the workshop says once why and where to find
  the figure.
- **Tenants** see what they can do themselves: saving and plug-in solar.
- **Stage 1 “Today” shows the house as it is:** heating load, heat for the rooms, hot water, the coefficient of performance
  from which a heat pump would be cheaper, and the heating curve do not change with the levers of stage 2 or the choice in
  stage 3. Page, report and AI name one heating load, the same as the suggestion for the output of the new heat pump.
- **“… less a month”** is the difference per year ÷ 12, rounded, and the levers of a stage add up to it. Stages and
  differences are each rounded on their own and can be €1 apart.
- **Heat pump with its own contract behind the house connection:** “Your house today” gives its quantity as “of which …,
  already included in “Electricity””, the report shows no CO₂ of its own and a sentence below the table.
- **The budget only changes the suggestions.** Your own choice, also an AI suggestion you applied, stays.
- In lists it says “Heat pump” (“Your choice: Heat pump, PV 8 kWp, battery 5 kWh”); the tile “Heat pump only” stays.
- **For experts the same page one level deeper** (view “Expert”): heating load, heating curve, switch point, heat pump
  output, the forecast model, your own measures, prices by hand, “Money over the years” (price development, maintenance,
  discount rate, battery replacement), “How stage 3 is made up”, **“What does each further euro bring?”**, the calculation
  of each amount and the smart meter of new solar. **“All combinations”** (sortable by purchase, saving, gain and “paid
  back”) and **“Assumptions of the calculation”** expand like “Data as a table”, with the count on the right.
- **How certain is it?** Below the result you see **in how many of 100 cases the chosen solution pays off** and where the
  gain after 20 years mostly lies. For this the app calculates **8,192 runs** with different prices, coefficient of
  performance, weather and yield (Sobol points with Owen scrambling, fixed seed). Tapping shows how it is calculated, with
  every assumption and its origin. For experts: what moves the result most, the fan of the saving over the years and after
  how many years the money is back, each chart with a table; the spreads can be set.
- **Report as PDF:** on every stage the button **“Report as PDF”** creates the report on the server, **with the same
  figures as the page**. Full with nine chapters (At a glance, Your house today, Save now, Invest, Your money, How certain is
  this?, How we calculated, Assumptions and sources, Next steps) and an appendix, or short with chapters 1 to 5. **Every
  formula is shown with the figures of the house, every value with its origin and source.** Seven languages; in the demo for
  the start of the page.
- **§ 14a in the workshop** ([#89]): a new heat pump or wallbox gets the reduced grid charges under § 14a EnWG, module 1
  or module 2, whichever is better. **Module 1 applies only once per metering point (market location).** Module 2 counts
  once you enter the cost of the second metering point; it then sits with the purchase. The search includes § 14a and says when it tipped the
  balance. For an existing heat pump or wallbox without § 14a, stage 2 offers the lever **“Register under § 14a”**. The
  expert view shows module, grid unit price with its origin, grid consumption and the calculation per device, with the same
  sentences in the report.
- **CO₂ price from 2028:** if Settings → Calculation holds a “Scenario: CO₂ price” (the same value as in the forecast), the
  workshop prices every kWh of gas and heating oil from the scenario year with the forecast’s surcharge, without and with
  the investment. “Paid back”, the gain after 20 years, the suggestions and “How certain is it?” take it into account.
  Below the result each side shows “of which CO₂ price from 2028 (150 €/t): … a year”, the top says “at today’s prices” and
  gives the month from the scenario year; the report names it with one line per year. In the expert view the value can be
  changed for this calculation. **Without an entry nothing changes.**
- **AI proposal:** an AI can propose a selection to the workshop (`propose_workshop_scenario`, scope `mcp_write`): levers
  from stage 2, technology and frame from stage 3, with one sentence on why. The app checks it against the sliders of the
  page and calculates it once. The workshop shows it as the card **“AI proposal”**: View puts it into the comparison of
  options, Take over sets the inputs of the page, Discard rejects it. **Nothing is saved, and it is always taken over in the
  app.** The workshop never assumes a subsidy. There is also the prompt `workshop_proposal`; in the sample household
  “Showcase” an example without AI shows what this looks like.
- **Fast enough on small servers too:** with more than 400 possible combinations the workshop searches coarse first (solar
  in steps of 4 kWp), then every size around the best suggestions; **the suggestions stay the same**, and “What the
  calculation uses” says how many combinations were calculated. The report runs the search only once.
- **EEG 2027 (BGBl. 2026 I Nr. 426):** for a new PV system the workshop suggests the **statutory feed-in tariff**:
  **7.00 ct/kWh** for commissioning up to 31 Jul 2027, then 1 % less every six months, with its source and the assumed
  month of commissioning (first day of the next month); a rate from your offer comes first. From 20 kWp and for
  commissioning from 2031 there is no fixed tariff, the field stays open. Without a **smart meter** a new system below
  20 kW feeds in at most 50 % of its capacity, from 20 to below 100 kW always; the workshop asks about it (yes, no, open)
  and calculates the limit per hour. As long as the European Commission has not approved the payments, a note says so. In
  a flat the search suggests no PV, but still plug-in solar.
- **AI interface:** `get_workshop_stages` reads the three-stage workshop (with § 14a and the lever “cheaper contract”),
  `run_house_scenario` the whole-house calculation; both read only. `get_workshop_stages` reports the suggested tariff as
  statutory with its source, `run_house_scenario` the feed-in limit (`feed_in_cap`). **The AI interface now has 24 tools**
  (3.14.0: 20).
- **API:** `POST /api/forecast/scenario/stages` (three-stage workshop), `…/stages/uncertainty` (How certain is it?),
  `…/stages/report.pdf` (report, `detail` `short` or `full`) and `POST /api/forecast/scenario/household` (whole-house
  calculation). All of them only calculate and write nothing, also with a read-only key.

#### Documents ([#123], [#124])

- **All documents in one place:** the new menu item **“Documents”** lists all of them, filed ones and PDFs on bills
  included, with search and filters by type, utility, contract, meter, supplier and year; photos of meter readings can be
  shown too. Filters that are set stay visible as small tags and can be removed there. **The inbox shows the open ones.**
  ([#124])
- **Readable names** built from type, supplier and date. You can change them; the file name is in the details. ([#124])
- **Filed in several places,** such as with the contract and the bill. ([#124])
- API: `GET /api/documents`, field `title` on inbox documents.

#### Dynamic tariff ([#88])

- **Is a dynamic tariff worth it?** Under Tariff switch (electricity, from “Experienced”) a card applies every dynamic
  offer to your last twelve full months and compares it with your bill. The result is **a range with assumptions:** daily
  pattern (your quarter hours, otherwise the load shapes “evenly” and “double in the evening”), metering system (€0 up to
  the legal price cap, up to €100 once for an installation on request), months without a wholesale price. **From
  01.10.2025 it uses quarter-hour prices,** before that hourly prices. “Load wholesale prices” fetches monthly averages and
  quarter-hour prices with progress. Source: Bundesnetzagentur | SMARD.de (CC BY 4.0).
- On the dynamic offer the field **“Metering system: extra cost per year”**; the tick “Dynamic tariff” is available from
  “Experienced” (until now Expert).
- **Fallback source Energy-Charts:** if SMARD does not answer or days are missing, the same tap fetches the missing
  day-ahead prices from Energy-Charts (Fraunhofer ISE). **It is the same data from the Federal Network Agency;**
  Energy-Charts only fills gaps and never replaces a saved price. The card, the Flexibility page and the annual report then
  name both sources, the card also per month. Only the period and the bidding zone are sent, nothing about the household.
- If SMARD or Energy-Charts asks for a pause, **the app does not ask until the time given** and says when it continues;
  loading waits out a short pause by itself.
- The environment variable **`ET_MARKET_PRICES=off`** locks every request for wholesale prices, as `ET_WEATHER` does for
  weather.
- **AI tool `get_dynamic_tariff_check`:** answers “Is a dynamic tariff worth it?” with the same figures as the card, with
  range and assumptions.

#### § 14a: module 1 or 2? ([#89])

- Under Tariff switch a new card works out for a **heat pump or wallbox** whether a separate metering point with module 2
  saves more than the flat reduction of module 1: grid fee, levies under § 22 EnFG for the heat pump, standing charge and
  metering charge of the second metering point, “pays off from … kWh” and the time until the installation has paid for
  itself. Prefilled from contract and meter, **entries are not saved.** The values of determination BK8-22/010-A and the
  levies for 2026 and 2027 are in the country core with source and date, in the card’s ⓘ with validity (levies with three
  decimals).
- **Grid consumption with solar:** if the device sits behind the household meter, the card works out the grid
  consumption from the quarter hours of device and household meter; **solar covers the household first**, as a cascade
  bills. For a new metering point you choose the layout, in cascade or alongside; alongside, the card includes the lost
  self-consumption. If the device is the remainder of a cascade, it prefills the grid consumption from the readings.
- **Module 3 assumed:** a shadow contract with time windows shows, in a separate line, what module 1 with module 3 would
  bring against module 2. The real calculation stays untouched.
- **Dynamic tariff for the device only:** with an offer at its own metering point the difference to the bill, otherwise
  the exchange share of its grid consumption.
- On the electricity contract the mark **“§ 14a module 2: separate metering point”** (level Expert).

#### Price changes between two readings ([#81])

- **Split at a price change:** if the price changes between two readings, the app splits the amount the way gas billing
  does: **heating gas by modified degree days** (DVGW G 685: per day 20 °C minus the daily mean below 15 °C, plus 2), gas
  for hot water or cooking only, electricity (also heat pumps), water and district heating by days. This applies at every
  cut between two readings: price and contract change, calorific value, billing year, the amount the contracts bill per
  month, balance, submeter deduction. **A reading on the day of the price change takes precedence.** If temperatures are
  missing, the app splits by days and says so. Basis: § 12 (2) GasGVV and StromGVV.
- On the contract (gas, district heating, from “Experienced”): **“Split at a price change”** with default, by degree days or
  by days.
- “Check a bill” names the calculated reading at the price change and how the app split; the monthly table explains the
  “Billed” column. Glossary: degree day number.
- **Partial quantities on the bill:** if the bill shows the consumption in several “unit price” lines with their own
  period, enter them under “On the bill”, or the inbox recognises them. “Check a bill” then checks the price of each part
  against your contract and quantity × price against the amount, **calculates the consumption cost with the quantities on
  the bill** and shows what your own readings suggest next to it. If the sum does not match the quantity on the bill, the
  app asks before saving. “Household from documents” takes over the partial quantities like the inbox.
- **Water per section:** partial quantities of a water bill carry their section (drinking water, waste water); “Check a
  bill” uses them once every section your contract charges has its lines, otherwise a note says which one is missing. A fee
  assessment without such lines stays as it was.
- **“To do”: take a reading at the price change,** due from three days before to three days after the price change; a
  reading in this week completes the reminder. **“I won’t take a reading”** ticks it off without a reading, with undo.
- AI interface (read only): `check_bill` lists the split sections and the partial quantities, `get_contracts` the choice on
  the contract, `list_bills` the partial quantities with their section.

#### New year without a new price, and electricity tax 2027

- **Notice “no price from 1 January”:** if a contract applies on 1 January and no price has been entered since 1 December,
  “To do” (also on the start page) and the contract card show a notice from 1 December to 31 January. Without a new price,
  balance and forecast keep using the last price. “Enter the new price” opens the contract, **“Price stays the same”** hides
  the notice for this year, with undo. No notice for offers, feed-in, monthly prices and dynamic tariffs; with a price
  guarantee beyond 1 January only if a tax changes on 1 January. The calendar shows it on 1 January, Home Assistant can
  tick it off, the AI reads it through `get_deadlines`.
- **Electricity tax 2027:** the 2027 budget act (BGBl. 2026 I Nr. 393) lowers the electricity tax from 1 January to
  31 December 2027 from 20.50 to 1.00 € per MWh; from 1 January 2028 the old rate applies again. The country core holds both
  rates as dated rows. **The app does not calculate with the tax itself,** since prices are stored gross on the contract.
  - **The notice then also comes with a price guarantee** beyond 1 January; only a price from 1 January counts as new. It
    names the reduction as a figure (1.95 ct/kWh, about 2.32 ct/kWh with VAT) and says: for 2027 the supplier has to bill
    the lower rate, the law makes no exception for price guarantees (section 118 (55) EnWG); often no letter comes. The
    contract card says “Note, not legal advice.”
  - The reminder **“take a reading at the price change” also comes at the turn of the year**, with a tax change and while
    the notice is open; below it, it says which reading will do. “Price stays the same” ends both.
  - The legal sources page quotes section 16 (2) StromStG and section 118 (55) EnWG in their wording. The AI reads the tax
    change through `get_deadlines`.
- **Source and validity in the ⓘ:** next to the CO₂ price and the VAT of the CO₂ card, the electricity flat rate of the
  charging report, the landlord’s share of the CO₂ split and the notice period in basic supply, an ⓘ names the value for
  Germany, from when and until when it applies, the source and the next review. A norm is named only where its wording has
  been retrieved. Germany only.

#### Home Assistant ([#83], [#84], [#86])

- **Prices for the energy dashboard** ([#84]): `GET /api/summary` names per meter the unit price of the day per kWh or m³
  (gas also per m³ with the gas factor of the day, water with wastewater, registers of a group contract with their own
  price), the standing charge per day and the next change with the midnight it applies from (`price`). A garden meter
  without a contract of its own gets the drinking water price of the main meter. The AI reads the same values
  (`get_overview`).
- **Reading at midnight in the push:** with `"day": "midnight"` the push closest to midnight (22:00 to 02:00) counts as
  the reading at the start of the day, as the bill reads it; the reading carries the time (`time_of_day`). Other pushes only
  feed the quarter hours.
- **Calendars and to-do lists** ([#83]): `GET /api/calendar` gives deadlines, dates and key dates with a date of their own
  (the same entries as the calendar subscription, 365 days ahead) and the **advance payments** of your contracts for gas,
  electricity, water and district heating. `POST /api/todo/done` ticks off an item of “To do” as in the app, with an entry
  in the history; undo works in the app. `GET /api/todo` says per item whether it can be ticked off and what that means.
  For this the due day of advance payments can always be set, and it changes no calculation.
- **Key “Read and tick off”** (Connections → Keys): reads like “Read” and may only tick off items of “To do”.
- **Integration 1.3.0** ([#83], [#84], [#86]): price sensors (unit price per meter and register, for gas also per m³,
  standing charge per day, switching exactly at midnight), calendars “Deadlines and dates” and “Advance payments”, to-do
  lists “To do” and “Notices”, “Download diagnostics” without the key and without your data, repair notices when the app is
  too old, when the key may only read and when the currency differs. With an advance payment plan for the feed-in,
  “Already paid out” counts the advances whose payment day has passed plus the payouts outside the plan, like the balance
  card.
- **“Note when the reading stands still”** in the meter dialog switches the note on or off per meter, for example for an EV
  charger that charges every day or a second home.

#### Plug-in solar ([#100])

- **Plug-in solar as a case of its own:** with plug-in solar and no feed-in meter, the overview answers **“Has the plug-in
  solar paid for itself?”** at every level: saved since commissioning, paid back since or probably by, with the assumed
  share. The “PV generation” tile shows the saving as a second value (without a purchase price, that of the year), the PV
  generation view shows the payback first. In the meter dialog the section is then called “Plug-in solar” with “Purchase
  price (incl. VAT)”, and “Getting started” leads from “Assume self-consumption” to “Enter the purchase price”.
- **Sample household “Flat with plug-in solar”:** two people renting, one 800 VA device, daily readings from Home
  Assistant; the assistant suggests it for a flat with plug-in solar.
- **Guide “Plug-in solar with a metering smart plug”** for Home Assistant, plus the use case in the help; the AI interface
  reads saving and payback in `get_overview` (`pv_payback`).

#### Feed-in ([#82], [#128])

- **Advance payment plan of the PV feed-in** ([#128], from discussion [#126]): on the feed-in contract you enter the grid
  operator’s advance with “Valid from”, as for electricity; if the amount changes, a row is added. **An advance counts for
  the month it is paid for** (section 26 (1) EEG: by the 15th for the previous month). **“Already paid out” and “Still
  outstanding” count an advance from the 15th of the following month,** the day it arrives; without weather data the card
  says up to when the remuneration is measured. The balance card then calculates
  remuneration minus advances and says **“Advance too low”** or **“Advance too high”**; the annual report and the AI
  interface read the same figure. The form says which month belongs in “Valid from” and warns about a day in the middle of
  the month. The app does not suggest a new advance for the feed-in.
- **The grid operator’s credit in the inbox** (experimental, [#82]): the inbox recognises the statement for electricity
  fed in and proposes it as a feed-in payout: the result as a payout or a repayment due, and the advance payments already
  received if the statement adds up. What you already recorded for the period is deducted. If it is not clear whether you
  receive money or pay it back, **the app asks instead of guessing.** A deduction for metering and the effect of VAT are
  shown at the proposal. **No proposal is ticked in advance.** Through the AI interface the statement can only be read.

#### Balance and contracts ([#122])

- **No advance, no balance:** without an advance for the running period the card shows **“No advance entered”**, the
  expected costs up to the bill and “Enter the advance”; start page, the “Advances” tile of the utility, contracts overview,
  contract table, forecast and annual report name no balance but the same note. `/api/summary` then gives no verdict
  (`verdict: null`).
- **Note on ended contracts:** if a refund or back-payment equal to the result was entered after the end, the balance shows
  “settled on … (refund entered by hand)”, for another amount “partly settled: … of …”.

#### CO₂ price

- **District heating from installations in EU emissions trading (EU ETS 1):** heat from such installations has its own CO₂
  price per year of the bill (§ 3(4) CO2KostAufG; 2027: €80.63). The district heating contract asks Yes, No or Don’t know.
  With “Don’t know” (also when nothing is entered) the amount stays as before; the “CO₂ price” card shows the range and asks
  you to check. **A CO₂ amount on the bill always takes precedence.**

#### Technology, level and inbox ([#104])

- **Technology and connections separate from the level:** the switch **“Show technology and connections”** (Settings →
  Overview, card “Experience level and setup”, and in the setup assistant) shows Home Assistant, AI assistants, keys, evcc,
  home network security, access and system, independent of the level. If you are good with IT but only want to see
  consumption, readings and costs, stay on “Beginner” and turn it on. Without a choice of your own it follows the level
  (off for Beginner, on from Experienced).
- **Hide the inbox** (Display and reminders, admins only): the menu item, hints, “To do” and “File your first bill”
  disappear; documents, the interface, the folder and the shortcut stay. The AI interface answers “hidden” for documents,
  and the “New document” notification pauses.

#### Consumption, readings and moving in

- **Comparison year in the monthly chart** ([#92]): from “Experienced”, **“Compare with”** above the monthly chart picks the
  year to compare against; the previous year stays preselected, in the billing year the previous period. The choice is a
  fixed year and holds for measured and weather-adjusted values while the tab is open.
- **Billing year weather-adjusted** ([#92]): the billing year view also has “Measured | Weather-adjusted”, the “adjusted”
  column and the adjusted comparison, from the same monthly rows as advances and CO₂. The year comparison in Analysis can be
  switched the same way (from “Experienced”, for meters that heat).
- **Photo later** ([#93]): a saved reading without a photo, from the CSV import for example, gets **“Add photo”** in the
  readings table. Only the photo is saved; text recognition, if set up, cross-checks the reading and never changes it. If
  they differ, “Save photo and edit reading” leads to the familiar dialog.
- **Gas meter “hot water only”** ([#102]): a role on the gas meter for hot water or cooking. The app does not
  weather-adjust it, shows the yearly profile instead of the heating curve, suggests no heating limit and computes forecast
  and gaps without heating degree days. It counts in totals like any gas meter.
- **The figures as a table below every chart,** in the same fold as “Calculation and notes”, collapsed, with the number of
  rows on the right; new also for the monthly consumption of every utility, “Stock & tank” and the cost curve under “Tariff
  switch”.
- **Move: known formats by the head of the file:** after you choose the file the app checks the separator, the header row
  and the date of the first row; if the file matches, the columns are pre-assigned (“Recognised: …”), each stays
  changeable. First format: the app’s own readings in CSV format 1.
- **Move of the app’s own readings file: all flags come along** (note, price, estimated, future, bill only, verified,
  reported on); the preview counts them per meter.
- **Time in the readings CSV:** `readings.csv` gets a 13th column “Uhrzeit” at the end (`HH:MM`, empty without), the time of
  the push at midnight. The CSV import on the meter and the move of the app’s own file read it back. Other files with a time
  column stay as they were.
- **A message of its own for a file with values from today only** (move “History from Home Assistant”, time series import of
  a dense series): “The file only contains values from today. Tomorrow’s reading comes after midnight.”

#### Operation

- **The start page’s figures come in one request** (discussion [#99]): the overview loads consumption, balance, “To do”
  and its other figures with `GET /api/dashboard` instead of one by one; setup and “Your lever” still ask separately. On one
  core with one PHP process a large household takes a third to half less time. The sidebar takes its counts from it too.
- **Large backups:** “Data and backup” warns when a backup of this household grows larger than can be uploaded here, and
  detects a file that is too large before uploading. If a place in front of the app refuses it (web server, proxy) or the
  connection breaks off, the page says so and names the way via the file on the server (`data/backups/`).
- **`ET_FPM_MAX_CHILDREN`:** number of PHP processes in the Docker image (default 5 as before).
- **Warning when memory is tight:** the diagnostics warn when the largest request of the last days reaches 75 % of
  `memory_limit`.

#### Country core Germany

- **All German rules and yearly values in a module of their own,** every value with validity and source: the CO₂ price
  with its factors, the CO₂ value of the electricity mix, the stages and reductions of the CO₂ split between landlord and
  tenant with its deadline, VAT, the flat rate for charging at home, the deadlines (price change, special termination, fee
  assessment, basic supply, district heating, the supplier’s bill), the nationwide public holidays, the price caps for
  metering, the bidding zone of wholesale prices, efficiency classes, the rules behind “Your rights as a customer”, the
  values for § 14a, the electricity tax and EEG 2027 and the guide values of the workshop. **The country core says which
  checks run.** This is the groundwork for further countries and for changes in German law.
- **Figures unchanged, proven:** every response of the app (pages, reports, letters, AI interface, PDF, CSV, calendar) is
  byte for byte the same before and after the move into the country core, for the sample households with variants, in four
  countries and on eight reference dates.
- **Letter dialog:** for termination and special termination the app says that the letter has to arrive by the deadline; a
  letter posted only on the last day arrives too late (§ 130 BGB). Only with country Germany, not for basic supply.
- **Service charge statement:** if the end of the deadline falls on a Saturday, Sunday or nationwide holiday, the deadline
  (calendar, Home Assistant) says in one sentence that the widely held view is that the next working day applies and that
  the courts have not finally settled this. The deadline itself stays at the earliest end.
- **Developer docs “Country core Germany”:** every data table with value, validity, source and date of the next review,
  tied to the code. Plus the list “AI interface and API per function” with the rule “read or propose?” for new functions.

#### API and data (additive)

- Workshop: the four routes above; answer `search.coarse`, `search.combos` with `combo_keys`, `search.roof_heat_pct`,
  `uncounted[].name`, `heating.break_even_cop_today` and `stages.*.by_carrier[].behind`; `heating.fuel_kwh`,
  `room_heat_kwh`, `hot_water_kwh`, `load_kw` and `curve` describe stage 1; per month the steps of `stairs[]` add up to the
  difference of the `eur_year` ÷ 12, rounded; AI `search_coarse`.
- Documents: `GET /api/documents`; `title` on the document; document type `feed_in_credit`, proposal `feed_in_payout`,
  `experimental: true` in the preview.
- Contracts: `quantity_split`; `new_year_price` (with `tax_change`, `guarantee_until`); `advance_missing` and
  `settled_by_hand` in the contract status (AI `meaning: no_advance`); feed-in `feed_in_plan`, `payouts.in_plan`,
  `payouts.paid_to_date` (`/api/summary` `payouts_paid_to_date`).
- Bills: items with period and quantity (`quantity_parts`, for water `section`); check rows `split`, `split_reason`;
  monthly rows `billed_by`; inbox reading schema 8 with `basis_read: net|gross` and the note `advances_unclear`.
- Agenda: kinds `price_change_reading` (with `ref.trigger`, `ref.near_from`, `ref.near_until`, `ref.tax_change`,
  `ref.guarantee_until`), `new_year_price`, `climate_normal_sample`; `done_means` in `GET /api/todo`; `GET /api/calendar`,
  `POST /api/todo/done`; annual report `agenda.timelines[].basic_supply`, `price_missing_days`.
- Meters: `stale_alert` (missing = the role’s default), in `GET /api/utilities` `stale_alert`, `stale_alert_off_roles` and
  for gas `meter_roles`; reading `time_of_day`, `edited`; `GET …/standing-readings` with `note` and `is_verified` per
  reading; `plan_advances` on `GET …/meters/{id}/consumption`; `GET /api/pv-summary` `plug_in`; billing year
  `periods[].months[].heat_adjusted`.
- Home Assistant: `price` per meter in `GET /api/summary`; push field `day: "midnight"`; key scope “Read and tick off”.
- Other: `POST /api/household/import-format` (admins only, writes nothing), mapping `field_cols` in the move;
  `GET /api/dashboard` with the part `reminders` and `parts=…`; `POST /api/demo/import` returns `backup`; `value_sources` on
  the German profile in `GET /api/countries`; `meta.json` with `repairs`; new error codes `errors.import.onlyToday`,
  `errors.marketPrices.rateLimited`, `errors.marketPrices.off`, `errors.backup.versionNewer`.

### Changed

#### Figures that change (examples old → new, invented households)

- **Heating gas with a price change, retroactively for all years** ([#81]): where, for heating gas, a price change, the
  boundary of a billing year, a month boundary or the start of the balance lies between two readings, costs, balance,
  billing years, “Check a bill” of older bills, the amount the contracts bill per month, the yearly total in `/api/summary`
  and the CO₂ split within a tenancy shift, mostly by a few euros, with rare readings also more. **The sum over a whole
  reading interval stays the same;** monthly values, heating model and forecast months stay. Across the turn of the year
  the balance card of an annual reader keeps estimating with the app’s own model until the next reading; with the reading
  the balance may jump.
- **Balance of a contract with a refund or back-payment** ([#114]): contract from 01.03. to 30.11.2026 between two supplier
  switches, costs €495.00, advances €450.00, an additional advance payment of €5.00 and a refund of €80.00 entered: the card
  showed €120.00 to pay, now about €40 like the billing year. In the sample household “Own house with gas heating” (water,
  contract 2024 with a back-payment) €164.44 → €202.84.
- **Water in the tenancy budget and report** ([#116]): 3.44 m³ of cold water a month at €4.50/m³ gave 12 × 3.4 m³ = €183.60
  a year, now 12 × 3.44 m³ = €185.76, as from the readings. Sample household “I rent my home”, annual report 2025, water
  €368.52 → €367.47.
- **Dynamic offers:** in the review, a month without a wholesale price counts with the same month from one of the three
  previous years, as a named assumption; if there is none, it does not count (twelve months at €77.25, July without a price
  and without a July in the previous years: €849.75 instead of €927.00). In Tariff switch, an offer with a switch far in the
  future prices each month at that month’s price or a named assumption (year 2: €802.05 instead of €998.40).
- **Contracts with prices per month** ([#88]): forecast, expected balance, workshop and Tariff switch, as soon as future
  months have no price (twelve months: €1,188.90 instead of €1,945.00). Past months stay the same.
- **Forecast of a register under a group contract (peak/off-peak):** forecast and expected costs for the next twelve months
  (overview, Home Assistant, AI) when the group contract has a price change or prices per month (€476.88 instead of
  €438.00) or the register had a contract of its own before (€476.88 instead of €644.00, without the advance payments of
  the old contract). The forecast of the group stays. No amount changes in the sample households.
- **CO₂ price 2027: €65.00 per tonne.** The relevant price under § 4(1) no. 3 CO2KostAufG has been published (DEHSt,
  11 Dec 2026). The app now uses it for 2027 instead of last year’s value as an assumption; the ⓘ next to the CO₂ price names
  the law and the notice. From 2028, €65 applies as an assumption until publication. So 60 → 65 €/t (card, split with the
  landlord, forecast scenario: at 150 €/t 1.84 instead of 1.94 ct/kWh gas). Years with bills with and without a CO₂
  amount: the amounts on the bills instead of the estimate. District heating with “Yes” (EU ETS 1): the price for EU ETS 1 heat instead of the BEHG price.
- **Metering charge from 2027:** for periods from 1 January 2027 the group “system above 2 up to 15 kW” (€50) applies,
  because Art. 4 of the act introducing the EEG 2027 (BGBl. 2026 I Nr. 426) replaces “7 Kilowatt” with “2 Kilowatt” in
  § 30 (1) No. 4 MsbG. Before, the check would have put a PV system of 2 to 7 kW into the optional installation (€30) and
  reported “too high” too early. A bill across the turn of the year is split on 1 January 2027.
- **CO₂ in the billing year at edge months:** a month at the edge of a reading counts its CO₂ by its share of the quantity
  instead of pro rata twice (billing year 17.03. to 09.12.2025, electricity: March 25.0 → 51.6 kg, period 873.2 → 921.8 kg).
- **Meter swap recorded after the readings** ([#111]): the swap month now includes the rest of the old meter, the “reading
  falls” warning disappears (water meter, final reading 1,118 m³: May and June together 15.5 instead of 13.6 m³). If the
  final reading of the old meter was entered as a reading on the swap day, the swap month used to count the whole final
  reading as consumption (1,128.5 instead of 15.5 m³).
- **A climate normal of another place** ([#112]): the home calculates without a normal until the next weather sync (own
  house with gas heating, location Musterstadt, the Leipzig normal: gas forecast 17,702 → 19,438 kWh, last twelve months
  adjusted 17,154 → 19,256 kWh, certificate-style figure C → D). Nothing changes at the normal’s location.
- **“Advances” tile with consumption per period** (known limit of v3.14.0): in earlier years and when the balance card
  begins in the previous year, the advances of months without a period after the first period count too, from the
  contract’s plan. As the cost of these months is missing, the tile shows “the consumption is missing for n months” instead
  of the balance.
- **Several readings on one day:** the move and the time series import take the one with the latest time (only files with
  the newest line first change). A planned reading whose day has passed no longer counts in the consumption in the CSV
  import on the meter and in the move of the app’s own file.
- **Import of a dense series and history from Home Assistant:** new imports land one day later than up to 3.14 (a month no
  longer gets the first day of the next). Readings already stored do not change.
- **Forecast with days without a price:** a submeter at its daily rate also counts them at the last known price; the annual
  report names the days, and the expected costs rise accordingly (known limit of v3.14.0).
- **“To do” counts more:** within the window from 1 December to 31 January one item per contract without a price from
  1 January, around New Year the reading reminder (sidebar, Home Assistant sensor).
- **§ 14a card, heat pump without its own meter:** prefilled instead of empty; its electricity is estimated from the heating
  share at the grid connection (extra consumption in winter compared with summer), with solar the grid consumption as a
  range.
- **Outside Germany** the app no longer cites German law for the note on the minimum term (§ 309 BGB, § 32
  AVBFernwärmeV) and for the service charge deadlines (§ 556 BGB), neither under “To do” nor in the calendar or in Home
  Assistant. In Germany no figure changes.
- **Sample households:** all have a year built; the showcase shows a feed-in advance plan (an invented €35 from January
  2026), district heating and the heat pump a price from 01.01.2027, one gas contract the new-year notice. New is “Flat with
  plug-in solar”.

#### The workshop per meter is gone

- **The workshop per meter was dropped:** sliders, example scenarios, saving,
  loading and comparing, result as an image, monthly values as CSV, ranking, optimisation within a budget and model
  comparison. **Each lever has a place in the three-stage workshop.** The annual report still attaches saved scenarios; old
  bookmarks lead on. The Pages demo is about 2.4 MB smaller.
- The Forecast page shows the three-stage workshop at the top and, per meter, the detailed forecast with “What if” and the
  CO₂ price below; the header links the guide.

#### Balance and contract

- **Forecast and result have different words** ([#122]): “additional payment” and “credit” now only belong to results: a
  bill, a finished billing year, an ended contract. While the period runs, the app says whether the advance is enough: on
  the card “Advance is not enough” with “≈ €85”, on the start page “about €85 short” or “about €40 paid too much”, in the
  annual report “the advance is likely not enough, about €85 short”, and so far “underpaid so far”. **Red only marks real
  claims.** This also applies to the forecast, the annual report, the tenancy report and the AI interface; its guide tells
  the model to talk about the advance for forecasts.
- **Balance and contract as tiles:** the top shows result, current balance, advance, deadline and the next step, each tile
  with a number or date and one sentence. On a phone the result is on the first screen. Tariff, calculation and notes are
  in “Calculation and notes”, the notes on the contract table under “About this table”.
- **Advance rows:** a new row without its own due dates takes over the due dates of the row before it for plans every two
  or three months; the dialog prefills its rhythm (known limit of v3.14.0).
- **Days without a price:** the AI interface calls a balance with days without a price `provisional`, as the balance card
  says “provisional”; the EV charging statement prices a month with days without a price at the price of the days with a
  price (known limit of v3.14.0).
- **Check a bill with partial quantities:** the note “The price changes within the period” drops, the split comes from the
  bill. If the price in one partial quantity differs from the contract, or quantity × price does not give the amount, this
  is shown as a reason; **the verdict follows the total** (1 % or €2).
- For contracts with prices per month, “Check a bill”, the annual report (PDF and print) and the overview also say which
  months use the price of an earlier month and how many forecast months have an assumed price. Future months of a dynamic
  offer use the same month of the latest year with a wholesale price, as an assumption.
- A negative feed-in payout recorded by hand appears in the history as “repayment due”, with the amount without a minus;
  the list is called “Payouts and repayments”.

#### Home Assistant and inbox

- **Home Assistant template at 0:00 instead of 23:55,** with `"day": "midnight"` (see “For existing installations”).
- **Move “History from Home Assistant” and time series import of a dense series** (at least 24 values, on average at most
  60 minutes apart): per day the reading at midnight counts. All other files count as before with the latest time on their
  own day.
- The note “reading from Home Assistant unchanged” and the note after the gap no longer appear for PV feed-in, battery,
  EV charger and garden water; the PV generation meter stays watched.
- Values from Home Assistant no longer suggest “Experienced” but, while technology is off, the switch. In the setup
  assistant the “Home Assistant” way turns it on. “Charging sessions from evcc”, “Note when the reading stands still” and
  the storage limit for attachments follow the switch instead of the level.
- The levels say how much energy detail the interface shows: new descriptions in every language.
- The calendar subscription and the agenda stay as they are; advance payments are only in the new calendar.
- **Inbox:** the ✕ on an open document asks briefly; the app deletes without asking only under “Not linked”. **Deleting
  asks first** when a document is attached to a contract, meter, bill or reading, and shows the list ([#123]). **If you
  delete a bill, its PDF stays under “Documents”** as not linked; until now it went after 24 hours ([#124]).

#### Input and import

- **CSV import per meter** leaves a stored reading with the same content untouched and keeps note and “estimated” when the
  file does not state them; the message afterwards also says “unchanged: n”.
- **Move:** the app suggests a target by name only if exactly one meter has that name (until now, with main meters of the
  same name, the first utility).
- The backup of your own household before a sample household stays after “Start empty” until you delete it (known limit
  of v3.14.0).
- **“Download backup”** saves the file straight from the server without reading it in the browser. In the Docker image and
  in the Home Assistant app a backup can be uploaded up to 1 GB, through Ingress as well (256 MB before).

#### Interface

- **Long pages fold like the help,** and the device remembers what you open: charts in the overview and in Key figures,
  unusual months in Analysis, older months under To do › History, detailed forecast, the look back under Tariff switch, CO₂
  factors, groups, case file, § 14a calculation, months of the dynamic tariff, AI assistant templates, the country profile
  in the setup assistant, the draft from documents, months in the tenancy, ended contracts, water contract and special
  payments. The neutral info box shows an “i”.
- **Less text at once:** “Getting started” shows progress and the next step, all steps are under “All steps”. Long notes
  (energy flow, stored backups, security check, AI assistants) show the first sentence, the rest is in the ⓘ; the heating
  limit suggestion and the meters name what matters at the top, the rest under “More about this”. Urgent items under To do
  show a red icon instead of a whole red sentence.
- **Overview:** when most tiles share the same period, it is shown once above the row; units are shown small next to the
  number. Utilities without a previous-year comparison share one line per reason. “Is my advance enough?” carries “with your
  supplier”, “Does the prepayment cover it?” “in the service charge statement”; range and billing date are on a second
  line. The icon stays next to the title, also when it wraps; “Your lever” is a tile and leads to Flexibility.
- **To do:** an expected bill has a short title such as “Electricity: bill overdue”; supplier, period and deadline are
  shown below.
- **Flexibility:** split into sections, on the first visit “What you can do” and “Your lever” are open; there is one
  button for wholesale prices, at the top.
- **Analysis:** the monthly comparison uses the latest pair of years with months in common; if there is none, a sentence
  says so. A model’s coefficients are shown below its name.
- **Phone and iPad:** the tab bar scrolls to the open page, a fade at the edge shows that it continues; on an iPad the
  settings tabs stay in one line. The total row of a stacked table carries the column names, the inbox says “Choose a PDF”,
  the sample household bar takes one line less.
- **Meter readings:** the note on heating oil and wood pellets says where to go in one sentence, with one small button per
  utility below it.
- **Export:** the option is called “Spreadsheet (English, recommended)”. Quarter-hour series name utility and meter instead
  of internal IDs.
- **Faster:** the overview no longer asks for meters, readings and contracts twice while it builds; on other pages the
  sidebar takes its counts from one bundled request, for admins with AI proposals two instead of eight requests, for members
  one instead of six.
- **“Backup” instead of “snapshot”** ([#119]) in every language: “Save backup”, “Stored backups”.

#### Operation and docs

- **Docker image on PHP 8.6** (8.6.1, [#97]): from 8.6 on the official base image no longer ships the `mbstring` extension;
  the image builds it itself. **The build checks every PHP extension the app needs** and stops if one is missing. CI tests
  PHP 8.4, 8.5 and 8.6; the minimum stays 8.4.
- The forecast images in the docs and the README show the three-stage workshop. On the project site the slide “What can we
  save?” shows the way from today through Save now to the suggestion with “paid back”, marked as a sample household; “What
  will next year cost?” shows “History + forecast”.
- **Legal sources:** the nationwide public holidays the app uses to move the end of the deadline for a fee assessment have
  been checked against the holiday acts of all 16 states, the basis of the term warning (§ 309 Nr. 9 BGB) in its wording
  (before: “to be checked”). New: § 130 BGB, the electricity tax 2027, the EEG 2027 with its wording (tariff of new
  systems, reduction, feed-in limit, negative prices, reservation of the EU approval), also in the PV docs; the price caps
  for metering from 2027 (systems above 2 instead of 7 kW).
- **FAQ “What goes out to the internet?”:** as with any request, the provider of wholesale prices sees your server’s
  address; according to their privacy policies (as of December 2026) SMARD stores it anonymised and Energy-Charts deletes
  its logs after 30 days.
- Home Assistant guide: with § 14a module 1 the standing charge per day can be negative; the sensor shows it that way. How
  Home Assistant does not count garden water twice.

### Fixed

#### Bugs of 3.14.0

- **Meter swap after existing readings** ([#111]): if you record a swap only after there are readings from the swap day
  on, you now get **the same figures as in the reverse order.** Until now those readings stayed with the old meter, a
  false “reading falls” warning appeared, and the swap month lacked the rest of the old meter.
  - **On the swap day the value decides:** if a reading is closer to the final reading of the old meter than to the
    initial reading of the new one, it belongs to the old meter, otherwise to the new one. A reading clearly above the
    final reading of the old meter never belongs to the old one, a reading clearly below the initial reading of the new
    meter never to the new one. If it is only slightly beyond (rounded readings), it counts by closeness, and the
    evaluation lists it under “Meter readings to check” as probably rounded, apart from the implausible readings that do not
    count. A reading on the swap day that does not fit the new meter either (above its next reading) does not count and is
    listed with the implausible ones; the readings table then no longer suggests a swap. If a rounded reading belongs to
    the old meter, the new one still starts on the swap day with its initial reading.
  - **The update repairs stored data once by itself,** with a backup first, and so does restoring an older backup. The
    questions when you enter a reading, the import preview, the inbox and the check of estimated final readings on a bill
    follow the same rule.
  - The swap dialog names the last reading before the swap day; in the readings table a probably rounded reading on the
    swap day is marked “Unusual” instead of “Implausible”.
- **Climate normal after the sample household** ([#112]): “Back to before” restores the data folder as it was before the
  sample household, climate normal and the state of the weather sync included; “Start empty” keeps your own normal. Until
  now the sample’s normal stayed, and loading the sample overwrote your own normal of a different place. **A climate normal
  only counts at the configured location;** if exactly the sample households’ normal is still in the folder after an older
  version, “To do” says: “The climate normal probably comes from the sample household. Please check the location.”
- **“Remove unchanged readings” keeps edited readings** ([#113]): every touch on a reading from Home Assistant makes it
  yours: changing the value, date or note, adding a photo, “estimated”, “reported to the supplier”, “Only for the bill” or
  “Reading is correct”. If you confirmed the last reading before the new one with “Reading is correct”, the standstill
  counts as confirmed. The list before deleting also shows the note and “Verified”.
- **Contract balance as in the billing year** ([#114]): a contract that starts with its billing period or within it counts
  only additional advance payments up to its end among the special payments, on the balance card, under “Contracts &
  advances”, in the balance at the last reading, in the balance chart and in the AI interface. Up to 3.14 it also counted
  refunds, back-payments and payments after its end.
- **Inbox: advance payments made in the contract from the bill** ([#115]): a single advance payment read on its own
  (“12 × €140.00” as €140) became the yearly total, and the contract showed €11.67 instead of €140 a month. Now the stated
  total counts when the bill adds up with it; if it does not add up or the total is uncertain, the proposal enters **no**
  advance payment row and says why. If you confirmed or corrected every advance payment, your list counts. The rule also
  applies to documents read earlier.
- **Inbox: a net bill no longer goes into the contract as gross.** If the head of the price table said “netto” and the app
  read “gross” without evidence, the price now stays flagged and is not taken over.
- **Tenancy report: water from the readings** ([#116]): budget and report compute cold and hot water from the unrounded
  amounts, no longer from monthly amounts rounded to 0.1 m³.
- **“Delete values” discards open AI proposals** ([#117]); until now they wrote into the emptied meter when taken over.
  **Once set up, the home stays set up** ([#117]): with all other basics in place, a home without a second reading no
  longer falls back to “Setup 6 of 7” after 46 days.
- **Source after a move** ([#118]): if a move or CSV import replaces a stored reading with a different value, the reading
  now carries the import’s source, as the docs say. **Saving offline** ([#118]): next to the queued readings only the
  message that they are waiting for a connection appears, no longer also “No entries, nothing to save”.
- **“Backup” instead of “snapshot”** ([#119]): the message after loading a sample household names the backup before it by
  occasion and time instead of its file name.
- **Annual report, basic supply** ([#120]): the contract line `agenda.timelines[]` carries `basic_supply: true`, as
  promised with 3.14.0.
- **History note text only** ([#121]): a number or a true/false value as a note is `400`; until now 5 became the note
  “5”, and when completing a reminder a list was silently dropped. A backup with such a note is not imported. The AI tool
  `apply_proposal` is called “Take over a proposal” in English, like the button.
- **Old styles after an update** ([#127], from discussion [#125]): after an update the new interface showed the old styles
  from the browser’s storage again from the second load on, for good. The service worker now preloads the files past the
  browser cache, fetches styles from the server first, and the page reloads once when a new worker takes it over.

#### Documents ([#123])

- **Filing keeps the assignment.** If all values were already in the contract, the document was missing from the
  contract’s file afterwards. Documents already filed get their contract and meter with the update if a number in the
  document is unambiguous.
- A PDF attached to both a bill and a service charge statement was lost when the bill was deleted.

#### Calculation

- **Month without a wholesale price:** it silently got the previous month’s price in the review and in Tariff switch
  (before the first price, that of a later month). Review and Tariff switch now take the same month from one of the three
  previous years and name it as an assumption. If there is none, the month does not count in the review and is listed;
  in Tariff switch the offer then cannot be calculated and names the month until “Load wholesale prices” fills the gap. If
  a month’s quarter-hour prices are loaded, their average serves as the monthly average.
- **Outlook to the bill without a projection** (feed-in without weather data, water without an advance, heating oil,
  pellets): the rest now counts day by day from the last reading up to the billing day. Until now it counted from today in
  whole months; from about two weeks before the bill the whole rest including the advance was missing.
- **Switch far in the future:** a dynamic offer priced all or part of its second year at the last known price; each month
  now uses its own price or a named assumption.
- **Contracts with prices per month** ([#88]): if a month was missing, the previous month’s price silently applied, and
  after the last entry it applied to all further months, including forecast and expected balance. The app now says for every
  month where its price comes from. For future months it uses the same month of the latest year with a price, otherwise the
  last price, as an assumption. The annual report and the inbox name a saved offer that cannot be calculated, with the
  reason.
- **Forecast of a register under a group contract (peak/off-peak):** it priced every month at the last known price,
  followed no price change of the group contract, and an earlier contract of its own kept running in it. It now follows the
  contract that applies, day by day; with prices per register the group is the sum of its registers plus fixed costs, to
  the cent.
- **Bills with and without a CO₂ amount in the same year:** if one bill lacked the amount, the amounts of all bills of the
  year were dropped. They now count with their amount; only the rest is calculated.
- **CO₂ in the billing year at edge months** was too small (cut pro rata twice, in a split month by days instead of by
  quantity).
- **Metering charge with § 14a module 2:** if the heat pump had its own metering point with its own contract, the app
  checked the metering charge against the cap without control (€30) instead of the cap for controllable devices (€50) and
  reported it as too high. With the new mark on the contract the right cap applies.
- **Deadlines after 29 February:** for the service charge statement (§ 556 (3) BGB) and the refund of CO₂ costs with
  self-supplied heating (§ 6 (2) CO2KostAufG) the app named 1 March, one day too late; the correct date is 28 February of the
  following year (§ 188 (3) BGB).
- **One month too far at the end of January:** without a notice period in the contract, the app’s placeholder for the
  switch date from 29 to 31 January was 1 March instead of 1 February, and so was the assumed start of a new advance payment
  from a bill without a date.
- **A contract that ran on after its end** until a follow-up contract started ends on the day before the follow-up; until
  now its balance started after its end (`effective_end` is its last day).
- **“take a reading at the price change”:** it was missing from the app’s “To do” although the calendar, Home Assistant and
  the API named it; for running contracts a new price after the stored end came without a reminder.
- **“Heat comes from: electricity” when renting with metered heat** made the main electricity meter heating power and
  recommended the metering concept.

#### Input and data

- **A backup with many documents can be restored again.** The app reads the documents file by file: a 700 MB backup with
  500 PDFs needs about 10 MB while restoring instead of more than 768 MB. Until now restoring failed with PHP’s default of
  128 MB from about 35 MB. This applies to uploads, to stored backups and to “Leave the sample household”.
- A backup above PHP’s limit (`post_max_size`) reports “too large” with size and limit instead of “No backup_version
  field”. **A backup from a newer version** is rejected (“Backup from a newer version”).
- **When restoring a backup the app also checks the price model and the dynamic offer;** until now a mark-up below zero
  went through without a message.
- **Damaged data file in a new home:** if `inbox.json` or a file with readings was damaged while the setup was open, an
  empty error came (500); now 503 with a message naming the damaged file.
- **Move:** a cell spanning several lines (such as a note of the app’s own export) no longer falls apart into an unreadable
  line and a wrong meter. Several readings on one day: the one with the latest time counts, not the last line of the file.
  In the time series import, a file with the newest line first had the quarter hours of the doubled autumn hour swapped.
- **CSV import on the meter:** a planned reading (column “Zukunft”) stays planned even when its day has passed.
- **Feed-in contract:** an entered advance was silently dropped; the form offered a standing charge the app never saved (the
  field is gone).
- **Forecast scenario through the API:** numbers with a comma (“1,5”) count as in the fields of the app; until now
  `/api/forecast/scenario` rejected them with 400.

#### Interface and texts

- **PDF:** in Preview on the Mac and the iPad the word after “€” stuck to the sign (“985 €and”), in the annual report as in
  the workshop report.
- A “·” no longer starts a line on its own, an ⓘ no longer drops to the next line on its own. In lists with an icon the first
  sentence stays next to the icon, also on the phone. The inbox no longer shows a “Set up” link above “Set up reading”; for
  the dynamic tariff both buttons are in one row. Correcting a partial quantity lacked the label of the field “Quantity
  (kWh)”.
- Under PHP 8.6, PHP reported a deprecation while building the annual report (`strcoll()`); the order of the glossary stays
  the same.
- **Annual report, page 1:** “Advance payment fits” now only appears if the expected additional payment or credit is at
  most €5, as on the balance card. Above that, up to the task “Adjust advance payment”, there is a note with the sentence of
  the card. Until now it said “Advance payment fits” while the card and the chapter “Money” named a gap of about €39.
- **Annual report, “Comparison with the previous year”:** if the report year is only partly recorded, the box says so like
  the traffic light (“Only 10 of 12 months of 2026 are recorded. The comparison with 2025 follows once the year is
  complete.”). Until now it said “Data for comparison with 2025 are missing.”, even when 2025 was fully recorded.
- **Deadline of the service charge statement:** calendar, agenda and Home Assistant now name the date “Last day for the
  service charge statement for the period up to …”. Until now “Service charge statement up to 29.02.2024 due” read like a
  deadline that had passed a year ago; the day itself was right.
- **Creating a key:** the message for an unknown scope names every scope the app accepts (until now `inbox`, `mcp` and
  `mcp_write` were missing).
- Dutch: heating oil is “huisbrandolie” everywhere.

#### Docs

- The installation guide called `mbstring` optional; the app needs it. It now lists every extension with its purpose.
  Without `iconv` the PDF report stops; the guide used to say the opposite.
- `min_temp_days_forecast` is dropped no earlier than v4.0.0; the docs said “with v3.0.0”. `baujahr` takes effect again
  since 3.15.
- Home Assistant guide: after a meter swap the marked readings need confirming; the swap alone does not confirm them.
- **Spread by the weather** ([#121]): the basics name both conditions for missing weather data (gas, district heating and
  heat with more than a tenth of the days without a temperature and a normal, solar below 90 % measured radiation). The
  role table says that only admins complete the “Back in service” list. The “House with gas heating” example in the
  changelog of 3.14.0 names the load day.

### Security

- Hardened the identifier mask and the cleaning of texts sent to the AI.
- **Receipts in a backup** may not be larger than when they were added (photo 3 MB, PDF 10 MB); the check of path, type and
  checksum stays in place before anything is written.
- **Adding meters, choosing utilities and starting the weather sync by hand is for admins only,** also through “Set up
  metering concept” and “Household from documents” (`403`), on the server as in the interface. Without sign-in there is no
  restriction.
- **New key scope “Read and tick off”:** it reads like “Read” and may only tick off items of “To do”, nothing else is
  written.
- **AI proposals to the workshop** need the scope `mcp_write` and are **always confirmed in the app,** even when “Confirm
  changes in the app only” is off; the server rejects costs, subsidies, prices, interest and coefficient of performance.

### Known limits

- **Workshop:**
  - It calculates with today’s prices, an adjustable price development and the climate normal. **“How certain is it?”
    does not include:** the climate trend, a path of the CO₂ price of its own from 2028 (other than the scenario from the
    settings), the water price, a change of the feed-in tariff and how yield interacts with weather and coefficient of
    performance.
  - Guide values exist for Germany only. Only you enter a subsidy; the workshop never assumes one.
  - For new devices it calculates § 14a module 1 or 2, not module 3 and no dynamic tariff for the device alone; the § 14a
    card calculates both.
  - The report is a calculation with your data, **not energy advice and no substitute for planning by a specialist
    firm.**
  - With a coarse search (over the API with more than 400 combinations), “All combinations” and “What does each further
    euro bring?” show only the calculated ones. “How certain is it?” after a large search over the API takes much longer on
    small hardware; the ways of the app do not send this request.
  - The tariff of new PV under the EEG 2027 is subject to the EU approval; the app calculates the half-yearly reduction
    itself, what counts is the publication of the Federal Network Agency. The workshop does not calculate hours with
    negative spot prices or full feed-in. Whether a house has a roof of its own it knows only from the building type.
- **Grid operator’s credit:** the recognition has not been checked against real documents yet and stays experimental.
  “Household from documents” skips credits.
- **Documents:** by hand, receipts can be attached to contracts, bills and meters, not to readings, periods or service
  charge statements. Titles of dates and of the history still name the file name.
- **Dynamic tariff:** only for the bidding zone DE-LU. Energy-Charts delivers the same data as SMARD, so it protects against
  failures and is no independent second measurement. Without your own quarter hours the daily pattern is an assumption (two
  load shapes, no standard load profile).
- **§ 14a:** the card checks the time windows of module 3 only with quarter hours at the meter. New rules of the Federal
  Network Agency on grid charges (AgNes) are not set yet and not included.
- **Home Assistant:** the energy dashboard uses the standing charge per day only from the version with a function for fixed
  costs. Other files “Datum;Uhrzeit;Zählerstand” still count in the import as in 3.14.
- **Price changes:** you add partial quantities of bills already captured by hand. If you are not billed by degree days,
  choose “by days” on the contract.
- **Electricity at a price change by days:** the app splits electricity, a heat pump included, by days at a price change,
  heating gas by degree days. Seasonal variations, which § 12 (2) StromGVV says are to be “taken into account
  appropriately”, are not yet part of the split for electricity, also not on the reference date of the electricity tax
  (§ 118 (55) EnWG). A reading on the day of the change comes first; “To do” reminds you of it.
- **Electricity tax:** the app does not calculate with the tax itself; whether a guaranteed price rises in 2028 is up to the
  contract.
- **Move:** templates for widely used apps come with 3.16.
- **Heat pump and the solar forecast by the weather stay off,** as in 3.14. The heat model from [#38] gets a new attempt in
  3.16; the test household from it now runs as a household along the forecast’s path.
- **Fixed from the known limits of 3.14.0:** the “Advances” tile for meters with consumption per period, days without a
  price in the workshop, the AI interface and the EV charging statement, the due dates of a new advance row, the backup of
  your own home after “Start empty” and members starting the weather sync by hand.

**Austria and Switzerland: we are looking for a sample bill.** Since 3.15 all German rules and yearly values live in a
country core of their own. This lets us add Austria and Switzerland as countries of their own, with their prices, taxes and
levies. For that we need a real annual bill for electricity or gas from Austria or Switzerland: period, consumption, unit
and standing charge, levies and taxes, instalments or advance payments. Please black out your name, address and meter,
customer and contract numbers first. Whoever joins in tests the first version with their own figures afterwards. Get in
touch in [#80]. For Switzerland the first step covers consumption, prices, advance payments and the balance, without
switching and cancelling.

**v3.16.0 comes when it is ready.** Focus: easy to understand for everyone. Long texts in the app as clear as the new help,
the costs from Home Assistant as statistics of their own, templates for moving from widely used apps; under the hood the
consumption calculation moves into smaller building blocks with unchanged figures, as the groundwork for a new attempt at
the forecast by the weather.

### Migration

No schema step: the schema stays 1.8.0, backup format 3.0, CSV format 1 (readings get the column “Uhrzeit” at the end;
files without it read as before). All new fields are optional. **Two repairs run once at the first start,** without
changing the shape of the data: `reading_devices` (the device of readings after a meter swap recorded later, [#111]) and
`inbox_assignments` (contract and meter of filed documents, [#123]). If one of them changes anything, the app takes a backup
first; completed ones are listed in `meta.json` under `repairs`. Restoring an older backup runs them again. Gas meters
without a role count as `heating`.

### Tests

- **A rework without changed figures is proven, not claimed:** for the country core every response of the app is byte for
  byte the same before and after, for the sample households with variants, in four countries and on eight reference dates.
  Every change to calculation, balance or forecast compares the responses for all sample households and the untidy test
  households with the state before; after the grid and the coarse search the workshop answers with the same suggestions.
- **Every new rule has a counter-probe that breaks it;** every merge runs every collection of counter-probes, those of
  earlier releases included, and every probe has to turn red.
- **PHPUnit under PHP 8.4 and 8.6** at every merge, CI tests 8.4, 8.5 and 8.6. The time travel ran over all 13 reference
  dates; its findings are fixed. At the release state it is green on all 13 reference dates; what only turned red under the
  load of parallel runs was rechecked on its own.
- **Workshop:** “How certain is it?” is reproducible with a fixed seed, zero spread gives the simple calculation; page and
  report read the same list of optional values and the same texts; the coarse search gives the same suggestions with their
  reasons as the full one for every sample household.
- **Test household from [#38]:** the monthly series runs as a household along the forecast’s path (settings, split by
  days, months with a swap, baseline or distribution drop out); the test checks the number of points next to a and c. No
  figure in the app changes.
- **Development:** CI installs jsdom and Playwright in pinned versions (`tests/package-lock.json`), the weekly run with a
  shifted clock as well. Test servers no longer survive an aborted run. An upload over `post_max_size` is checked without a
  server, because the built-in server answers 413 itself under PHP 8.6.
- **6351 PHPUnit tests and every Node suite of the full test run green.**

### Lessons learned

- **Every kind of file needs a cache rule.** Styles without a cache rule of their own came from the browser’s storage after
  an update, although the service worker was new. The development server could not show it, only a web server with cache
  headers like the image.
- **One rule in one place.** The forecast knew whether a household heats with its own electricity; the workshop asked
  separately and came to another answer with metered heat. Now both ask the same rule.
- **Two correct parts do not make a correct whole by themselves.** The AI proposal and § 14a in the workshop were each
  tested on their own; together, a proposal without a contract would have switched § 14a off silently. Only the merge
  showed it, and now a test holds the seam.
- **What the page shows, the report has to show.** The workshop report had its own, shorter list of optional values and
  wrote “missing” where the page calculated. Now both read the same list, and a test keeps them equal.
- **Slow hardware is a user of its own.** The workshop search was fast on the development machine and many times slower on
  small hardware. Only measuring there showed that a coarse search is needed, and that it has to find the same suggestions
  as the full one.
- **A forecast is not a demand.** An “additional payment” as large as the yearly cost on a new contract without an advance
  read like a bill. Result and forecast now have different words, and without an advance there is no balance.
- **A rework is done when everything stays the same.** The country core moved without a single response changing by a
  byte; every difference was a finding, not rounding noise.

[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#80]: https://github.com/Bingerminger/energietracker/issues/80
[#81]: https://github.com/Bingerminger/energietracker/issues/81
[#82]: https://github.com/Bingerminger/energietracker/issues/82
[#83]: https://github.com/Bingerminger/energietracker/issues/83
[#84]: https://github.com/Bingerminger/energietracker/issues/84
[#86]: https://github.com/Bingerminger/energietracker/issues/86
[#88]: https://github.com/Bingerminger/energietracker/issues/88
[#89]: https://github.com/Bingerminger/energietracker/issues/89
[#92]: https://github.com/Bingerminger/energietracker/issues/92
[#93]: https://github.com/Bingerminger/energietracker/issues/93
[#97]: https://github.com/Bingerminger/energietracker/issues/97
[#99]: https://github.com/Bingerminger/energietracker/discussions/99
[#100]: https://github.com/Bingerminger/energietracker/issues/100
[#102]: https://github.com/Bingerminger/energietracker/issues/102
[#104]: https://github.com/Bingerminger/energietracker/issues/104
[#111]: https://github.com/Bingerminger/energietracker/issues/111
[#112]: https://github.com/Bingerminger/energietracker/issues/112
[#113]: https://github.com/Bingerminger/energietracker/issues/113
[#114]: https://github.com/Bingerminger/energietracker/issues/114
[#115]: https://github.com/Bingerminger/energietracker/issues/115
[#116]: https://github.com/Bingerminger/energietracker/issues/116
[#117]: https://github.com/Bingerminger/energietracker/issues/117
[#118]: https://github.com/Bingerminger/energietracker/issues/118
[#119]: https://github.com/Bingerminger/energietracker/issues/119
[#120]: https://github.com/Bingerminger/energietracker/issues/120
[#121]: https://github.com/Bingerminger/energietracker/issues/121
[#122]: https://github.com/Bingerminger/energietracker/issues/122
[#123]: https://github.com/Bingerminger/energietracker/issues/123
[#124]: https://github.com/Bingerminger/energietracker/issues/124
[#125]: https://github.com/Bingerminger/energietracker/discussions/125
[#126]: https://github.com/Bingerminger/energietracker/discussions/126
[#127]: https://github.com/Bingerminger/energietracker/issues/127
[#128]: https://github.com/Bingerminger/energietracker/issues/128

---

## [3.14.0] — 2026-12-08 — A new start, moving from other apps, months by the weather

MINOR release without a schema step (stays 1.8.0). The focus is **a new start, long histories and moving in from other
apps:** **getting started begins at zero** ([#94]), with meters only for the chosen utilities, a sample household you
can leave again and “Start over” with a backup first. The app **keeps results across
requests** and needs less memory with many years of daily values, and **meters and readings
move in from the Home Assistant history or from a table**, with a preview and a backup first. Alongside come **monthly
values by the weather** for gas, heat and PV, **notes when a reading from Home Assistant stands still** ([#69]), a
**balance that stays put at the end of a contract**, **days without a price without a verdict**, **advance payments
after the last due date**, **basic supply with two weeks’ notice** and two sample households with physics of their own.
**Heat pump and PV forecast by the weather stay off.** API, CSV format 1, backup format 3.0 and the Docker environment
only grow additively.

### Summary

- **A new start** ([#94]): the assistant starts by itself and leads through **six stations** with one question each:
  **Language → My home → Look or set up → Data → Level → Done**, below each choice one sentence on what it does,
  explanations behind ⓘ. **“Set up”** then creates exactly the meters of the chosen utilities, for heating oil and
  pellets with a tank; **the first start no longer creates meters.** Looking first works with the **sample household
  that matches “My home” and the heating;** “Leave” goes back to the state before. A **home status** at the top always
  shows where the home stands; a home that is set up never asks by itself again, and **“Set up again” only adds**. After
  a backup, **“Back in service”** leads through access, tokens and connections. **“Start over”** empties the household
  or only deletes the values, **“Delete meter with its data”** (administrators only) deletes one meter with everything
  and the references to it, each with a backup first. The
  **“Getting started”** list leads from the first reading to the contract, and **the same map of getting started** is
  in the help (“How to set up”, with “You are here”), in the handbook and on the project page.
- **Moving in from another app:** meters and readings come into the household from the **Home Assistant history**
  (with the long-term statistics) or from a table. The preview asks **the same questions as when entering a reading**,
  and the app makes a backup first.
- **Long histories:** the app **keeps results between two requests;** with ten years of daily values the overview
  answers about 40 % faster. Annual report and overview run with twenty years of daily values and 128 MB without an
  error 500, and the diagnostics name the highest memory peak.
- **Monthly values by the weather:** when a month boundary lies between two readings, **gas, district heating and heat
  are spread by the degree days** and **PV by the solar radiation**. Costs, balance and billing year still count by
  days.
- **Home Assistant** ([#69]): a **note when a reading stands still for three days,** and **“Remove unchanged
  readings”** when the meter counts again afterwards. Plus “Use the new address” on a redirect and a folder in `/share`
  that the app only reads while it may write there.
- **A balance that stays put:** at the **end of a contract without a final bill**, with a **baseline date in the
  running year** and on meters with **consumption per period**, which so far counted measured months twice.
- **Advance payments as on the bill:** a short plan **continues at its pace after the last due date, as “assumed”;**
  “Check bill” counts the advance payments from the start of the period, and a special payment “with effect” applies
  in the following year on all dates of the plan.
- **Days without a price:** if the unit price is missing on only some days, the app shows the costs of the days with a
  price and **“Price missing for n days”.** The balance is then **provisional, without “back payment” or “credit”**,
  and without advice on the advance payment.
- **Basic supply:** always **two weeks’ notice to any day**, also before the end of the contract and in the annual
  report.
- **Meter groups:** a month without one member is marked **“incomplete”**, the group has a view of its own on the page
  of the utility, and the money of a young submeter is no longer missing from the expected costs.
- **Weather:** backing off when Open-Meteo reports too many requests, the archive in yearly chunks, **`ET_WEATHER=off`**
  switches every request off; the sample data bring a real climate normal.
- **Sample households with physics of their own:** the two own houses heat by heat loss, sun and internal gains instead
  of by the app’s model. **Their figures change** (under “Changed”).
- **Not in 3.14: heat pump and PV forecast by the weather.** The new round on the test bench announced in 3.13 does not
  take place: a preliminary study showed that none of the approaches reliably meets the accuracy targets set in advance.
  The notes stay as in 3.13.

### For existing installations

- **A new start:** an existing installation counts as set up and does not see the assistant by itself; at the top the
  home status shows “Set up” or “Setup n of m”. **“Set up again”** (at the bottom of the “Getting started” list or
  Settings → For you) asks once more, **only adds** and **deletes nothing**; deleting is called **“Start over”** (Data
  and backup). Empty “main meters” from the former first start stay until you delete them. ⚠ **A sample
  household loaded before 3.14 is not marked:** no bar, no “Leave”. The way back is the snapshot from before the
  sample household or “Start over”.
- **New folder `cache/` in the data directory:** the app keeps results there as JSON files, at most 256 MB. **It does
  not belong in the backup and may be deleted at any time.** `ET_CACHE=off` switches keeping off; the app still writes
  the memory peak file (`cache/memory-peak.dat`).
- **Monthly values change** for gas, district heating, heat and PV when a month boundary lies between two readings.
  **Costs, balance and billing year stay.** Reading on the first of the month or daily changes nothing.
- **Short advance payment plans** (such as the first one after moving in) continue at their pace after the last due
  date, as “assumed”; balance, forecast and suggestion change because of this. **Enter the new plan from the bill** as
  soon as you have it.
- ⚠ **Basic supply:** switch day and earliest end move to two weeks from today; “Cancel by …” disappears from “To do”,
  the calendar and Home Assistant.
- **Home Assistant:** the note on readings that stand still comes by default after **3 days** without a change, also as
  a notification; **0 switches it off** (setting “Home Assistant: note after … days without a change”). ⚠ A lower
  reading on the same day is now a suspect at the ingest, as on an earlier day.
- **Inbox:** if the app may not write in the watched folder, **it no longer reads anything from it** until it may; the
  inbox says so.
- **Many years of daily values:** with `memory_limit = 128M` the measurement fits about twenty years of daily values for
  five meters; more needs a higher limit (the Docker image has 768 MB). The diagnostics name the highest memory peak of
  the last seven days.
- **Switching weather requests off** (optional): `ET_WEATHER=off` (also `0`, `false`, `no`) locks every request to
  Open-Meteo, and the place search then answers `403`. Without the variable everything stays as it was.
- ⚠ **A history note and “Responsible” on a reminder that are too long** answer `errors.common.tooLong` instead of
  `errors.activity.noteInvalid` or `errors.reminder.assigneeInvalid`. If you use the API with scripts of your own, check
  this.
- ⚠ **Readings from Home Assistant while a sample household is loaded** answer `202` with `status: held` instead of
  `201`/`200`; the app enters them on “Back to before”. Automations that read any `2xx` as success keep working.
- ⚠ **`GET /api/summary`** answers with `Cache-Control: private, no-cache` and an `ETag` instead of `max-age=300`; a client
  with `If-None-Match` gets `304` without a change.
- ⚠ **Members** no longer change the answers of the setup (`setup_*`, `403`); they still change the utilities.
- **Integration 1.2.0** for Home Assistant comes as a separate release; sensors and entity ids stay.
- **Some figures change** (examples under “Changed”): the balance on meters with consumption per period, the balance at
  the end of a contract and with a baseline date in the running year, advance payments in the billing year and in “Check
  bill”, short advance payment plans and a special payment “with effect”, the feed-in balance after a new battery, the
  expected costs with a young submeter, partial months without a price, basic supply, the CO₂ at the heat meter of a
  heat pump and the sample households.

### Added

#### A new start ([#94])

- **Assistant in six stations,** one question per screen, by itself only in a new home:
  1. **“Language”** (“Which language do you speak?”, plus the country); small **“Restore a backup”**. In a new home a
     **welcome** stands above it: what the app works out from the meter readings and that nothing is created until the
     end (not when completing the setup and not for members).
  2. **“My home”:** “How do you live?” and “How do you heat, and what else do you have?” (heating as one question,
     electricity, water, solar, plug-in solar, battery, electric car). For heating oil and pellets tank size and stock, both optional;
     without them the tank comes later via the list. A stock above the tank size (fields swapped, for example) shows as
     an error at the field. In addition the optional **“Stock on an earlier day”** (quantity and day): the tank starts
     on that day, today’s stock becomes a tank reading, deliveries in between count, and there is consumption right
     away. The same pair of fields is in the “New meter” dialog.
     With **heat from a heat meter** the assistant asks below, optionally, **“What produces the
     heat?”** (gas, heating oil, wood pellets, district heating, electricity; preselected “I don’t know”). The heating or
     this answer then stands under Household → Building as **“Heat comes from”** (heat pump as electricity) if nothing
     was there; the CO₂ of the heat comes from it. On the first set-up, “How do you live?” also sets the **building
     type** (owner-occupied flat → flat, own house → single- or two-family house, renting none) as long as none is stored
     under Household → Building. Without a heated basement it changes no figure; with a heated basement the
     certificate-style figure of a flat uses 1.2 instead of 1.35 × living area.
     **Plug-in solar** ([#100]) is a choice of its own next to “Solar (PV)” (not both at once): it only creates the PV
     generation meter, with the tick “Plug-in solar device (balcony system, no feed-in meter)” as in the meter dialog,
     **no feed-in meter**. The “Getting started” list then leads to **“Assume self-consumption”** (Household → Utilities
     → Photovoltaics) and names the baseline date “Plug-in solar in operation” on the electricity meter behind ⓘ; the
     metering concept is not recommended for plug-in solar alone. “Set up again” preselects plug-in solar in a home with
     this tick, not the solar system.
  3. **“Look or set up”:** “How would you like to start?” with **“Set up my home”** (recommended) and **“View a sample
     household”** (preselected: the household that matches “My home” and the heating, with heating oil, wood pellets or
     district heating in a house the “Showcase”; if none matches both the type of home and the heating, it says
     **“comes closest to your answers”**); small **“Start empty”**: no questions, no meters and no utility switched on,
     the assistant ends, and the “Getting started” list first takes you to choosing the utilities.
  4. **“Data”:** “Do you already have data?” (once: no, a backup of this app, moving from another app, from documents)
     and “How do new values come in?” (ongoing: by hand, Home Assistant, bills as they come, decide later). In the Home
     Assistant app, Home Assistant is preselected.
  5. **“Level”:** last, suggested from the answers.
  6. **“Done”:** the summary, then **“Set up”**. It also names **“Heat comes from: …”** when “Set up” enters that field
     (from the heating or from the sub-question).
  - **Path bar** with the named stations (done ones can be tapped), below each choice one sentence on what it does,
    explanations behind **ⓘ**, every button with a graphic; **“Next: …”** names the next station like the path bar
    (“Next: My home”). **One meter per chosen utility,** for heating oil and pellets with a tank; “At the end we create”
    only names utilities without a meter.
  - Nothing is saved until **“Set up”**. **“Continue later”** keeps the answers on this device, and next time the
    assistant asks “Continue at step n?” with the name of the station; **“Cancel”** saves nothing.
  - **Members** see **“My settings”**: language and level only. Only administrators change the answers of the setup;
    a member changes the utilities like the other details of the household under Settings. In a new home the app shows
    a member no administrator path: the home status card only offers “Where am I?”, the welcome shows neither the main
    button “Next” nor a sample household, and the first item of the list says that a person with admin rights sets up
    the home.
- **One status of the home, one rule:** new, sample, setup, set up or back in service. A home counts as set up once the
  assistant has finished or values exist; then **no assistant ever appears by itself again**. Further accounts (also
  when a second person opens the Home Assistant app) and connections do not make an empty home set up; after
  “Completely empty” the assistant comes as on the first start. **“Set up again”** only adds there: it switches off no
  utility with data, and “Done” names what stays (people, reminders, connections); the button is called “Apply”. If it
  adds a utility, the home stays set up, and the new utility appears under “To do”.
- **Home status at the top** (sidebar, on a phone the top bar): picture, ring and text for **New**, **Sample**, **Setup
  n of m**, **Set up** (with the ring towards the next level) and **Back in service n of m**. Tapping opens a card with
  the status in one sentence, the next step and **“Where am I?”**. It counts along after every save, and the “Getting
  started” card shows the same number.
- **“Back in service”** after restoring a backup (administrators, before all other items): set up sign-ins again, a new
  token for Home Assistant and a new key for the AI (on the same installation “check”), check connections. The preview
  “Restore backup?” says beforehand what a backup deliberately does not bring along.
  - **“Check connections”** names only connections with their own page (reading your mail, evcc, notifications).
    **Opening the “Connections” page or one of its sub-pages ticks the item off.** If none of them is set up, the item
    does not exist; your own weather location alone does not trigger it. Once nothing is open, the home is “Set up”
    again.
- **“Getting started” list** by level: **basics** (utilities and meters, first reading per utility, tank and first
  delivery, second reading, price or contract), **experienced**, **expert** and **ways to get your values in**.
  - Each item done, “Next”, open, “waiting”, “Cannot start yet” with a reason, or optional; **a tick only comes from the
    data.** At the top a path bar of the levels; what your level does not show yet but the home needs (such as the
    metering concept with solar) appears as *recommended* in your own group (“belongs to Expert”).
  - **“Second reading” is waiting** after the first reading until the next reading is due, by the same rule as the
    reading due under “To do” (more days since the reading than “Warn after”, default 45), and **counts for the basics
    until then:** a home with first readings, contracts and deliveries is “Set up” on the first day already, and on the
    days after. The item says from which day “To do” reminds you and offers “Add your own reminder”; from that day it is
    open again. A first reading that is already due does not wait.
  - **“Tank and first delivery” is waiting** while the tank has no consumption rate yet (for example it starts today
    and the delivery was before), names the day from which a tank reading brings one, and already counts for the
    basics. The sentence on the last delivery says it counts **only after the tank’s start**.
  - **Level of a new home:** as long as the setup is open (first start, after “Completely empty”), the home has no
    values yet and nobody has chosen a level, the home counts as **“Beginner”**: “You are here” stands at the basics,
    also after “Cancel” and a meter added by hand. Otherwise the default stays “Expert”, also for an installation from
    3.13 with data whose assistant was only closed.
  - **Connections** are items with a prerequisite instead of questions in the assistant: people and sign-ins,
    notifications to Home Assistant (experienced), evcc, set up reading (expert or after the chosen way).
  - On the overview (hideable per device) and in the help; at the bottom **“Set up again”** and “Start over”. Once your
    own group is done, “Ready for more?” suggests the next level; it only changes on a click.
- **The next action is the one highlighted button:** in the assistant, in the dialogs of getting started (“Leave the
  sample household”, “Start over”, the question “View a sample household?”, hiding “Back in service”), on the home
  status card and in the “Getting started” list, each step or dialog has **exactly one highlighted button** (blue; red if
  the next action is a confirmation that deletes). It **pulses once gently** when it opens (about one second), a disabled
  one only when it turns on; not with “reduce motion” and not in the list. In the list the “Next” item is that button, in
  the welcome of the overview the main button; with a draft in the assistant it is “Continue”.
- **“Reading from your last bill”** on the “Meter readings” page: every meter without a reading offers an optional second
  field with the reading and “Date on the bill”. It is saved with the first reading, and **you see consumption right
  away.** The date must be before the new reading (error at the field), the questions are the same as between two
  readings, “Undo” takes both back, and without a connection the app sends it along with the first reading. “First
  reading” in the list, the reading due and the button of an empty utility page lead there; the assistant still takes no
  reading.
- **A sample household you can leave again:** one choice of five (assistant, empty overview, Data and backup, Help, home
  status “Another sample household”), with a backup first. The question over your own data says that your state comes
  back with “Back to before”; its buttons carry icons. Every sample household **has one name everywhere** (choice, bar,
  home status, leave); with “Another sample household” the loaded one is marked **“loaded”** and not preselected. While
  it is loaded, a bar on every page says **“Sample household “…” · not your data”**; on a phone a member sees the name
  and “not your data” there with the × next to them, and the home status card says who can leave it.
  - **“Leave”** goes back to the state before or to an empty household, **“Set up my home now”** follows the same
    choice: with “Back to before” your own home comes back (if the basics are open, the assistant then adds to it),
    empty leads into the assistant (with the earlier answers at “Data”). The sentence below the choice says where it
    goes afterwards, also with “Set up my home now” (assistant, assistant to complete the setup or overview, depending
    on the state of the home before).
  - If **your own home with data** lay under the sample, “Start empty” names it under “This goes”, with the backup it
    stays in (“before sample household”, time, under “Data and backup”). The **message afterwards** names the backup
    with reason and time like the list under “Data and backup”, no file name, and takes you there with a button; with
    your own home, the backup it lies in.
  - “Start empty” keeps your own connections (AI, evcc, notifications, text recognition). **Readings from Home
    Assistant** that arrive while the sample household is loaded are kept and entered into your own home on “Back to
    before”; the bar says how many are waiting. The app does not clean up the state from before while the sample
    household is loaded.
  - The **public demo** offers **“Choose a sample household”** and **“Matching my home”** and says at the end how to
    install. Nothing is created there, the answers only choose the sample household; so “Matching my home” neither asks
    “What produces the heat?” nor about the tank for heating oil and wood pellets, and does not say “At the end we
    create”.
- **Process map “How to set up”** (Help, `#/help/map`): the way as a map with every station to expand (question,
  answers with what they do, ⓘ), the branches, the home status and three steps to your own home. **“You are here”**
  marks the point from the status of the home; “Where am I?” in the home status opens it. One source
  (`public/js/lib/onboarding-map.js`) for the assistant, the help, the handbook ([How to set
  up](docs/en/einstieg/so-richtest-du-ein.md), generated) and the project page.
- **“Start over”** at the end of Settings → Data and backup: **“Completely empty”** or **“Keep meters and contracts,
  delete values”**, with the list of what goes and what stays (for “Completely empty” also temperatures and wholesale
  prices), a backup first and the word **NEW** to confirm (a word of its own per language). People with access,
  sign-in, language and country stay; the assistant afterwards shows “Tell me about new versions” as stored. In a sample
  household only “Completely empty” is offered, the way to your own home is “Leave”.
- **One name for the backup:** the assistant (station “Language”), the card **“Backup and restore”**, the buttons “Download backup” and
  “Restore a backup…”, the preview and the messages say the same (until 3.13 “Backup & restore”, “Import backup…”), as
  do the question “View a sample household?” and the message afterwards (until 3.13 “snapshot”); every language has
  one word and one verb for it.
- **Metering concept with the answers from “Energy”:** the “Set up metering concept” assistant takes battery and solar
  from “Energy” and says so in its first step. A heat pump or electric car from there is a **suggestion** for a device
  with its own meter and tariff: the first step asks **“Yes, with its own tariff”** or **“No, part of the household”**;
  you cannot go on before, nothing is created unasked. Changing works there as always, the roles of existing meters
  come first.
- **“Delete meter with its data”** (administrators only): the dialog counts readings, deliveries, contracts, periods and
  bills and deletes them with the meter, with a backup first. If something else refers to the meter (deduction meter or
  separate waste water meter in a water contract, group, heat pump, feed-in cascade, tenancy), the dialog names each
  place and its consequence first, and the references go with the meter, also when deleting without data. Members see
  what hangs on the meter and delete meters without data as before. A meter with sub-meters only once they are
  detached.
- **Empty pages** (meter readings, utility, contracts, reminders, to do, key figures, tenancy) say why they are empty,
  with one next step and a link into the help.
- **Help:** “Getting started” rewritten, plus a **step-by-step guide** for each case with goal, steps and result: an
  empty house with electricity, water and pellets, renting, heat pump and solar up to the metering concept, Home
  Assistant, starting over. They name steps and buttons with the same names as the app; the setup guide links to them.
- **AI:** `get_overview` names a loaded sample household. Open proposals lapse after “Start over” → “Completely empty”,
  when a sample household is loaded or left and when a meter is deleted with its data. The AI deliberately gets no tool
  for starting over.

#### Moving in from another app

- **Take over meters and readings from a file,** for several meters at once, under Settings → Data and backup and in
  the setup wizard. Admins only, at every level, not in the demo.
  - **History from Home Assistant:** the CSV download of the history, with the long-term statistics for older days
    (proven from Home Assistant 2024.2). The app converts UTC to the day of your time zone, leaves out `unavailable` and
    `unknown` and asks for the unit per meter.
  - **Another app or a table:** assign the columns, one row per reading or one column per meter.
  - **Preview before taking over:** number of readings, period, what gets replaced and **questions as when entering a
    reading**, each row as if the earlier ones were already stored, also for an empty meter and for long files. The
    preview names the rows with a question; confirming stores them, as in the CSV import.
  - **A backup first** (`pre-import-…`), the move shows in the history. No contracts are created.
  - A reading on a day that already has one replaces it; its note stays. The same value stays as it is.
  - **Rows the app does not take over** are named in the preview with the reason: a date outside 1900 to 2100, a
    timestamp that does not exist in the calendar (30/02, 24:30; 24:00 is the end of the day), an invalid reading. A
    meter without a valid row is not created.

#### Long histories

- **Results across requests:** the app keeps the monthly values of every meter between two requests, as JSON files in
  the `cache/` folder of the data directory. Overview, deadlines, benchmark, annual report and Home Assistant no longer
  compute them again each time. With ten years of daily values the overview summary answers about 40 % faster with a
  filled cache, with twenty years in about half the time.
  - **Never stale:** an entry only holds as long as neither a file of the data directory nor the code has changed, and
    only for the same language and the same day. Every change in the app, a restored backup and also a file replaced by
    hand make all entries invalid. After a change the app keeps nothing for two seconds.
  - **May be deleted at any time** and does not belong in the backup. At most 256 MB.
  - **Switch off** with the environment variable `ET_CACHE=off`.
- **Diagnostics: memory per request.** The system diagnostics name the highest memory peak of a request in the last
  seven days against PHP’s limit (`memory_limit`), as one row without a warning. It is measured at the end of every
  request, also when the request runs out of memory.

#### Monthly values by the weather (known limit of v3.13.0)

- **Consumption between two readings by the weather:** when two readings fall in different months, the app no longer
  spreads the consumption between them evenly over the days. **Gas, district heating and heat** follow the degree days:
  the base load equal per day, heating by the day’s degree days at the meter’s heating limit, similar to the degree-day
  method suppliers use, not identical. **PV** follows the solar radiation (generation with the factor of the season).
  Electricity, water, heating oil, pellets and consumption per period stay even. On invented households with physics of
  their own the error per month fell to about 40 % of the previous one for gas and about 25 % for PV.
- **Costs, balance and billing year still count by days.** Where a month is spread by the weather, the monthly table
  shows the **“Billed”** column with a legend.

#### Home Assistant and inbox

- **Auto update in the Home Assistant app:** when Energietracker runs as an app in Home Assistant, Settings → Display
  and reminders shows a note to switch on **“Auto update”** on the app’s info page, with a link there, instead of “Tell
  me about new versions” (without a recognisable app name, the way Settings → Apps → Energietracker). Setup does not ask
  about the notice of new versions there, and the app does not ask GitHub; Home Assistant updates it. No access to the
  Supervisor interface. The app is no longer marked experimental; the guide names “Show in sidebar” after installing
  (off by default) and recommends “Auto update”. In all seven languages the switch and the way are named as Home
  Assistant 2026.12 shows them.
- **Home Assistant app no longer experimental, integration 1.2.0:** new README and docs for the app and the integration:
  what they do at a glance, pictures, demo and the recommendation to switch on “Auto update” and “Show in sidebar”. The
  **integration 1.2.0** comes as a separate release:
  - a symbol for each utility (a flame for gas, a barrel for heating oil …) instead of a lightning bolt for every kWh;
  - device names without the utility twice (“Hauptzähler Gas” instead of “Gas Hauptzähler Gas”), **entity ids stay
    the same**;
  - a dashboard template `examples/dashboard.yaml` with built-in cards only;
  - `energietracker.zip` on every release, so the Marketplace shows the downloads.
- **Note when a reading from Home Assistant stands still** ([#69]): when a sensor fails, Home Assistant often keeps
  sending the last reading, and “take a meter reading” never fires.
  - If the last reading of a meter comes from Home Assistant and has not changed for **3 days**, “To do” shows, for
    example, “Water: reading from Home Assistant unchanged since ‹day› (‹meter›)”. Counted from the last change, also
    when no push arrives at all.
  - The note counts in the “To do” sensor and arrives as a notification, once per gap.
  - If the meter really stands still (holidays, gas in summer), it can be ticked off; it then holds for this gap.
  - Setting “Home Assistant: note after … days without a change”, 0 switches it off. Readings entered by hand, by CSV,
    from the inbox or by the AI are not checked.
- **Remove unchanged readings from Home Assistant** ([#69]): when the meter counts again after such a gap, the first new
  reading carries the consumption of the whole gap; across a month end it lands in the later month.
  - “To do” then shows, for example, “Water: reading from Home Assistant unchanged from ‹day› to ‹day› (‹meter›)”, also
    in the “To do” sensor and as a notification.
  - **Button “Remove unchanged readings”** on the note and above the list of readings: first the list of readings (day
    and reading), then deleting on a click. Afterwards the app spreads the consumption over the whole gap, for gas, heat
    and PV across a month end by the weather.
  - Only readings from Home Assistant after the day of the last change are deleted. Readings entered by hand, by CSV,
    from the inbox or by the AI are never deleted.
  - **Undo in History** creates the readings again, as long as there is no other reading on these days.
  - If the meter really stood still, the note can be ticked off. If “reading stands still” is already ticked off for
    the gap, it does not come at all. The same setting as “reading stands still” (0 switches both off); under “To do” up
    to 120 days after the day the meter counted again.
- **Notifications: “Use the new address”:** if Home Assistant redirects the address you
  entered, the button at the result enters the target and runs the test again. Energietracker still never follows a
  redirect by itself.
- **Inbox: a note when the app may not write in the watched folder,** with the folder and how to fix it.

#### Weather requests

- **Backing off when Open-Meteo reports too many requests** (HTTP 429): the weather sync waits until the time
  Open-Meteo names (at most 24 hours), otherwise until the next full hour. Until then the app does not ask, not even on
  “Sync Open-Meteo”. The button shows “Next attempt at …”, in the time zone of the installation, and so does the
  “Weather” row under Connections.
- **Archive in yearly chunks:** the sync only asks for the days that need values, one chunk per calendar year and at
  most 20 per sync. After an error it continues with the next chunk instead of fetching everything again. If a stored
  climate normal only lacks the solar radiation, it comes in yearly chunks over several syncs as well. The result is
  the same as in one piece.
- **Switching weather requests off for good** (environment variable `ET_WEATHER`): `off`, `0`, `false` or `no` (as with
  `ET_MCP`) lock every request to Open-Meteo: archive, forecast, climate normal and place search. The sync answers
  without an error and writes nothing, “Sync Open-Meteo” shows a neutral note. Meant for tests and for operators who
  want no request to the outside. Without the variable everything works as before.
- **Climate normal in the sample data:** Leipzig, 1996 to 2025, with solar radiation (source Open-Meteo, CC BY 4.0,
  credited in `CREDITS.md`). “Try with sample data” and the public demo use it, without a request.

#### Days without a price

- **Partial month without a price:** if the unit price is missing on only part of the days of a month (say a price from
  the 15th), the app shows the cost of the days with a price plus the standing charge and **“Price missing for n
  days”**: in the monthly table, on the “Costs” tile, in the overview and in the annual report. Totals count partial
  months.
- **Provisional balance:** if the balance of a contract contains days without a unit price, the balance card shows the
  amount as a provisional balance without “back payment” or “credit”, next to it “Price missing for n days” and a
  sentence why. So does the “Advance payments” tile; the “Costs” tile in the billing year names the days.

#### Meter groups and periods

- **A group with a missing member is marked “incomplete”** (known limit of v3.13.0): if a month of a meter group lacks
  the values of a member (for instance because off-peak was last read earlier than peak, or a meter replacement was
  entered without a final reading), the forecast history shows “incomplete, without off-peak”, and so do the monthly
  table of the group and the AI. A member counts from its own first month, out of service only up to its last. No
  number changes.
- **Note in the group forecast** (known limit of v3.13.0): if a member does not yet have six months with values, the
  group forecast says that it uses months without this member and may be too low.
- **Meter groups on the page of a utility:** the meter selection lists every group as “Group: …” before its first
  meter. Selected, it shows the monthly table of the group (the sum of its meters) with “incomplete, without …”;
  readings, contracts and balance stay with the meters. The address carries the group (`?meter=…`).
- **The balance card names estimated gaps:** if a meter with consumption per period misses a period between two others,
  the card says in a sentence of its own how much of it is estimated and for which days (invented example: “Included as
  an estimate: €33.00 for 01/04 to 30/04, because no period covers these days.”). The line “Since …” counts only the
  days after the last period.

#### API and data (additive)

- **Endpoints:** `POST /api/household/import-csv[?dry_run=1]` (admins only, the dry run too),
  `GET /api/utility/{u}/meters/{id}/standing-readings`, `POST …/standing-readings/remove`,
  `GET /api/temperatures/sync-status`, `POST`/`DELETE /api/backup/followup` (getting started); now 220 routes.
- **Home Assistant:** `GET /api/auth/token` also reports `last_read_at` and `connected` (token or read within the last 7
  days); new file `data/ha_read.json` (only the time, not in the backup).
- **Getting started** ([#94], administrators only): `POST /api/household/setup` (`utilities`, `tanks`: one meter per
  chosen utility without one, heating oil and pellets with a tank, optionally `tanks.<utility>.earlier` with `date` and
  `stock` for the stock on an earlier day; optionally `plug_in` for plug-in solar: the new PV generation meter gets the
  tick, only with PV generation chosen, otherwise `errors.household.plugInNotChosen`), `POST /api/household/reset` (`mode` `empty` or
  `keep_structure`, `confirm` with the word of the language, snapshot `pre-reset-`),
  `GET /api/utility/{u}/meters/{id}/dependents` and `DELETE …/meters/{id}?with_data=1` (snapshot `pre-delete-`),
  `POST /api/demo/leave` (`to` `before` or `empty`). Settings `demo_household` (marker with persona, time and the
  snapshot from before), `setup_way` and `setup_equipment` (heat pump, battery, electric car, solar from “My home”),
  `setup_source` (once: `none`, `move`, `docs`; separate from the ongoing `setup_way`: `hand`, `homeassistant`,
  `docs`, `later`) and the marker `restore_followup` (“Back in service”, read-only; `POST /api/backup/followup` with
  `done`, `DELETE` removes it, administrators only); `GET /api/settings` also with `household_state` (`state` `new`,
  `demo`, `setup`, `ready` or `restored`, `basics_done`, `basics_total`, for administrators `set_up` and
  `connections`) and `default_keys` (choices nobody has saved, today `active_utilities`);
  `GET /api/demo/status` with `household` (in it `before`, `backup` and `own_house`: status and data before the sample
  household, the backup from before, whether your own home lies under it), `demo_household.before` in
  `GET /api/settings`, `POST /api/demo/leave` with `backup` (with `empty` also `own_house`); snapshot reasons `reset` and
  `delete`, the sample household saves under `demo` (`pre-demo-`); the AI’s `get_overview` with `demo_household`. Also
  `references` in `…/dependents`, `household_state.held`, `held` in status and leave of the sample household, `202`
  with `status: held` at the ingest (while a sample household is loaded), `409 errors.household.sampleKeep` and
  `409 errors.ingest.heldFull`; pot `ingest_held` in the backup; `GET /api/settings` with `suggested_keys` (suggested
  as long as not stored: `update_check`, `gebaeudetyp`) and `ui_level` `beginner` while the setup is open and no level
  is stored; `400 errors.household.tankAboveCapacity` (`detail.above_capacity`) and
  `400 errors.meter.initialStockAboveCapacity`. `household_state.today` names the day the list and the home status count
  with (time zone of the installation).
- **Reading from your last bill:** `POST /api/utility/{u}/readings` optionally takes `previous {date, counter}`, an
  earlier reading of the same meter, and stores both in one step; the response carries it under `previous`. If the date
  is not before the new reading, `400 errors.reading.previousNotEarlier`, without date or reading
  `400 errors.reading.previousInvalid`.
- **Restoring a backup:** the report of `POST /api/backup/import` (also `?dry_run=1`) and of restoring a snapshot carries
  `unlinked` (utility → pot → number of entries without their meter or group) and `outdated` (pot → number of values by
  older rules), `{}` each without such entries. `reference:<field>` and values the stock (`data_issues`) reports no
  longer appear there as problems.
- **Summary:** `GET /api/summary` answers with `Cache-Control: private, no-cache` and an `ETag` from the state of the
  data, `304` without a change (body unchanged).
- **Environment and settings:** `ET_CACHE=off`, `ET_WEATHER` (`off`, `0`, `false`, `no`), setting
  `alert_days_unchanged_ingest` (default 3, 0 = off). Folder `cache/` in the data directory, not in the backup.
- **Home Assistant, deadlines, history:** kinds `reading_stale`, `reading_catchup` and `advance_plan_end` (agenda,
  calendar, notifications); `/api/summary` and `get_overview` per meter `last_change_date`, `days_since_change`;
  snapshot reason `import`, history kind `household_import`.
- **Weather:** error code `rate_limited`, in the sync `rate_limited` and `retry_at`, `{"skipped": true, "reason": …}`
  with `rate_limited`, `after_error` or `weather_off`; `climate_normal.status` `in_progress`; `GET /api/geocode`
  answers `403` with `errors.weather.off` when `ET_WEATHER=off`.
- **Monthly values and analysis:** `distributed_by` (`heat`, `sun`) and `billed_kwh` on spread monthly rows,
  `feed_in_billed_kwh` in `GET /api/pv-summary`; `members_missing` on monthly rows of a group; in the forecast
  `warnings[]` with `member_no_forecast`; in the analysis `baseline.limits[]` with `regression_before`.
- **Contracts and advance payments:** contract status `advance_plan_end`, `advance_assumed_from`,
  `current_advance_dates_per_year` and `estimated_gaps` (`{from, until, days, energy_cost}`); contract list
  `values_on.advance_plan_end`, `.advance_assumed_from`, `.advance_dates_per_year`; monthly rows and workshop
  `advance_dates[].assumed`, workshop `billing.advance_dates_per_year` and `advance.dates_per_year`; annual report
  `estimated_cost`, `estimated_meters`, `basic_supply` on the contract row, `notice_basis` and `renewed` on
  `agenda.timelines[].explainer`.
- **Days without a price:** `price_missing_days` on monthly rows, the utility total, groups, contract status (plus
  `settle_price_missing_days` across one bill of several contracts), billing year with its months, `/api/summary`
  (`contract`, `forecast_12m`), forecast (`forecast[]`), workshop (`billing`) and annual report (`money.balances[]`).
  `settle_gaps` names the gaps of all contracts of one bill (same form as `estimated_gaps`); today the field does not
  appear, because meters with consumption per period have no billing year.
- **AI (MCP):** `price_missing_days` on the status of a contract, on billing years, in `get_forecast` and
  `get_overview`; `status.estimated_gaps` and `status.settle_gaps` as estimated amounts; `members_missing` on month,
  year and total of `get_consumption`; `get_contracts` with `prices.advance_dates_per_year` for due dates without a
  rhythm; `payouts_open` and `payouts_open_at_settle` carry `meaning` and `text` like every balance.
- **Diagnostics and stored data:** `GET /api/diagnostics` with `memory_peak`; `data_issues` with the pot `temperatures`
  (one finding per day), the kind `tank_capacity` and the effect `notice` (a notice, the value stays, a backup of it
  still imports); `GET /api/inbox` with `folder.writable`, `POST /api/inbox/folder` with `blocked: "not_writable"`;
  `detail.changed` on `409 errors.activity.undoChanged`.
- **List of functions “What Energietracker can do”:** one table names every function of the app in the groups of the
  menu and says per row which of it an **AI assistant** (reads, proposes, not yet, stays in the app), **Home
  Assistant** and **other connections** can use.
  - **In the help** (`#/help/functions`): search at the top, filter, totals and groups that expand; every sign can be
    tapped and then says what exactly works.
  - **In the handbook** (`docs/referenz/funktionsliste.md`, German and English) and **on the project page**.
  - **One source:** `docs/referenz/funktionen.json`; `node tools/build-funktionen.mjs --check` keeps the three outputs
    current. A test holds the list against the code: every tool of the AI appears, every reference exists, every view
    is named.

### Changed

#### Figures that change (examples old → new, invented households)

- ⚠ **Billing years with an analysis baseline date:** the years before the baseline date are added, the year of the
  baseline date starts at the settlement date. Sample data: showcase gas 2023 (−€574.34) and 2024 (−€340.12) instead of
  only 01/08–31/12/2024 (−€137.32), classic home gas June 2023 and 2023/24.
- **Groups whose member read later has measured more than the estimate assumed:** costs to date, balance and
  expectation higher (sample data unchanged). Basic supply with an entered end soon: earlier switch day. Time series
  import: values on a day that does not exist are left out instead of landing on another day.
- ⚠ **Monthly values by the weather:** gas, district heating, heat, PV generation and feed-in when a month boundary lies
  between two readings: table, charts, analysis, PV summary (self-consumption, self-sufficiency, savings), monthly CSV,
  annual report (months and annual totals) and workshop (“previous year” model, PV months). Expectation, adjustment and
  spread of the analysis follow the new monthly values. **Unchanged** stay costs, advance payments and balance per
  month, the balance card with its estimate and advance suggestion, the billing year, the forecast and the
  heating-limit suggestion. Reading on the first of the month or daily changes nothing.
- ⚠ **Balance, expected balance and suggested advance of meters with consumption per period and a contract** (only
  those): district heating, 3,040 kWh from January to October, 10 ct/kWh, €30 advance, on 20 Nov a balance of −€7.00
  instead of €297.00, expected €5.00 (balanced) instead of €309.00 to pay. The card now also shows “measured until” and
  the balance on that day. A gap between two periods counts as estimated (sentence on the card, under “Added”), a
  contract that began before the first period counts from the first period. Meters with readings and the billing year
  stay the same.
- ⚠ **Balance of ended contracts without a booked final bill,** once their billing year is over, on a switch to another
  supplier from the day after the end: costs, advance payments, quantity and balance count only that year. Contract
  1 Jan 2025 to 30 Nov 2026, 150 kWh a month, 30 ct, €10 standing charge, €50 advance: **€115.00 → €55.00** to pay, as
  expected on the last day of the contract.
  - **Special payments of such contracts** count as in the running billing year: additional advance payments up to the
    end of the contract, yes; refunds and back payments no, they settle an earlier bill; payments after the end no. You
    settle a paid final bill via “Check bill” › “Book as special payment”.
- ⚠ **Baseline date in the running year:** balance, expectation and suggestion of contracts with a baseline date in the
  running billing year count from the start of the period. 150 kWh a month, baseline date 1 May: on 15 July balance
  −€14.82 → €5.18, expected €41.55 → €61.55, suggestion €58 → €62.
- ⚠ **Billing year with a bill that starts before the first reading, and the sum of the utility with a meter read
  later:** advance payments and balance of the period and its months, also in the appendix “Billing years” of the
  annual report and in the CSV export. Bill 2025, first reading 1 March, €50 a month: advance payments **€350 → €450**,
  balance of the period **−€50 → −€150**. Second meter read from March, contract from January with a €25 advance:
  advance payments of the utility **€850 → €900**.
- ⚠ **Short advance payment plans,** existing ones too: expected balance, open advance payments, forecast, suggestion
  and the ongoing advance payment count the assumed payments. Moving in in May, €118 on seven dates up to 15 Nov, bill
  on 31 Dec: expected balance −€104.52 → −€222.52, ongoing advance payment €161 → €94.
- ⚠ **“Check bill”** with a period before the first or after the last reading: “Advance payments” rise, with €50 a month
  and the first reading in April from €450 to €600.
- **Fixed dates without equal gaps:** the workshop shifts the ongoing advance payment more, with 10 % saving €180 →
  €168 per due date.
- ⚠ **Contracts with due dates and a special payment “with effect”,** from the year after the special payment, with an
  effective date after the last date already from the effective date: payments, balance, expected balance, open advance
  payments, suggestion, ongoing advance payment, forecast, workshop, billing year, “Check bill” (months without a
  reading) and the check “advance payment too high”. Eleven dates from 15 Feb to 15 Dec, €40 costs a month, new advance
  €95 from July; on 1 March of the following year paid €0 → €95, open advance payments €570 → €950, expected balance
  −€90 → −€565, suggestion €80 → €39.
- ⚠ **Basic supply (electricity, gas):** switch day and earliest end. Cancelling on 20 Nov 2026 means switching on
  5 Dec 2026, so far on 1 Jan 2027 (contract end 31 Dec 2026) or no date at all (no notice period). There is no
  cancellation deadline any more: “Cancel by …” disappears from “To do”, the calendar and Home Assistant, and no deadline
  counts as missed. If a contract end is entered, the app reminds you of it.
- **“Advance payment clearly too high”** can now appear for short plans: with five payments after moving in, the check
  compares one payment with a twelfth of the annual cost instead of a fifth.
- ⚠ **Feed-in balance** in households whose battery came after the PV, until about a year after the installation:
  lower, closer to the forecast. Battery from 1 April 2024, as of 15 Aug 2024: “Expected at billing” €250.60 → €222.05
  (true €218.50). Sample households and demo unchanged.
- **Expected costs for the next twelve months** (annual report) in households with a submeter with its own contract and
  fewer than six months: higher by that submeter’s money. House 10 kWh, workshop 3 kWh per day for four months at 25 ct
  and €5 per month: €886.50 → €1,220.25.
- ⚠ **Partial months without a price:** the costs of the days with a price instead of “Price missing” on month, year,
  total, annual report and AI; forecast months with a price from mid-month show costs, and the expected costs in the
  annual report count them. Balance card, billing year, overview, contracts overview and annual report show a
  provisional amount with “Price missing for n days” instead of “Price missing”, without a verdict. In the annual report
  additively `price_missing_days` on `money.balances[]`, there `advance_text`, `uncertain`, `band` and `explainer` are
  `null`.
- **Home Assistant:** only with readings through `/api/ingest` with a timestamp do the quarter hours change after a drop
  on the same day or after a meter replacement with a higher start (test case 1,000, 990, 1,001 kWh: 11 → 1 kWh). If
  the last reading of a day stays a suspect, it counts only after confirmation or the next push; until then the
  consumption spreads over the days up to the next valid reading. “To do” and the “To do” sensor count one more entry
  per reading that stands still and per gap of the last 120 days.
- **Removing unchanged readings, only after the click:** the months of the gap. In the invented test household (water
  submeter, gap from 26 Sep to 4 Oct): September 0.9 → 1.0 m³, October 1.1 → 1.0 m³; 5 of the 8 days now count towards
  September.
- **Temperatures and settings stored as text** (only households with such values from an older version or a backup): a
  day such as “warm” no longer counts as 0 °C (in the messy test household January has 381.9 instead of 396.9 degree
  days, which changes the adjustment and the forecast), “12,5” counts as 12.5 instead of 12, a heating limit of “15,5”
  as 15.5 instead of 15. The sample households calculate unchanged.
- `data_issues.count` in `/api/health` can rise: it counts every reported value, and a tank with no capacity at all is
  now a finding.
- **Effect in the diagnostics** (`data_issues[].effect`): an entry that only refers to a missing meter, parent meter or
  group has `notice` instead of `kept` (“only a notice, a backup of it can still be restored”). The text of the effect
  `kept` now only says “stays as stored”, without “a backup of it can only be imported once corrected”.
- ⚠ **CO₂ at the heat meter of a heat pump** (role “Heat pump output”): 0, even if “Heat comes from” names an energy
  source; it is in the heat pump’s electricity. A month with 228.4 kWh of heat and “electricity” (379 g/kWh): 86.6 kg →
  0 kg. Totals, electricity and all other meters of the sample households unchanged.
- **Heat tile of the overview** when only the heat meter of a heat pump measures (sample household “House with heat
  pump and PV”): “Heat measured” with the last twelve months of that meter instead of “0 kWh, no contract on file”;
  the total of the heat utility stays empty.
- **“Heat comes from” after “Set up”:** heat counts CO₂ with the energy source of the answer as long as the setting was
  empty before (until now 0). Renting, 500 kWh of heat in January, answer gas (182 g/kWh): 0 → 91.0 kg. With
  “electricity” the only main electricity meter counts as heating power, as with a manual entry.
- **AI interface:** `basis`, `parts` and `measured_share` of periods that start or end in the middle of a month, of
  utility totals and of earlier contracts.
- **Sample data** (only there, not in your own data): weather adjustment now uses the real climate normal instead of
  the sample data’s temperature history, whose invented temperatures are colder than the Leipzig normal. **Adjusted
  heating and heating forecasts drop by 4 to 15 %**, the forecast bands get wider. In the two own houses the physics of
  their own comes on top (under “Sample data”):
  - “House with gas heating” (loaded and calculated on 8 December 2026, without fetching weather): gas forecast
    19,568 → 17,702 kWh a year; the expected balance at the settlement on 13 October 2027 turns from a **back payment**
    (+€17) into a **credit** (−€116), suggested advance €167 → €148 (current advance €165 → €160). The invented reference
    value for heating drops from 132 to 119 kWh/m²: heating stays yellow in 2025 (adjusted 139.4 → 124.6 kWh/m²,
    +5.6 → +4.7 %), 2024 turns red (144.6 → 149.7 kWh/m², +9.5 → +25.8 %). The figures depend on the day the sample data
    is loaded, the balance and the suggestion most (loaded on 15 December 2026: −€106, €149).
  - “House with heat pump and PV”: heat pump 3,896 → 3,470 kWh of electricity in 2025, seasonal performance
    factor 3.3 → 3.2; flexibility lever €86 → €75 on the contract as it is, €248 → €237 with a dynamic tariff. PV,
    battery and wall box unchanged.
- **No figure changes** through moving in, keeping results, the lower memory, the weather requests in yearly chunks,
  the folder in `/share`, accessibility and the messages for text that is too long. For the weather requests only the
  number and timing of requests to Open-Meteo differ.

#### Advance payments and contracts

- **Advance payments after the last due date** (known limit of v3.13.0): if the dates of an advance payment plan do not
  cover a whole year, for example the first plan after moving in, payments continue after the last date at the pace of
  the plan. These payments are marked **“assumed”**.
  - The contract, the balance card and “To do” say “Advance payment plan ends on …: enter the new plan from the bill.”
  - Yearly plans stay as before (ten to twelve monthly, five two-monthly or four quarterly dates).
  - Up to 3.13 the app repeated the dates yearly, so after moving in payments were missing until the next year.

#### Days without a price

- **“Price missing” without an amount** (`price_missing: true`) now only applies to months in which the unit price is
  missing on all days with consumption. Totals count partial months. Otherwise contract status and billing year name a
  balance, provisional and without a verdict.
- **No verdict while the period contains days without a unit price:** no “Billing” light and no cost comparison with
  the previous year in the annual report, no “advance payment too high” note, no advance suggestion and no range in
  words on the balance card, no cost trend arrow in the overview (twelve months and billing year), no `verdict` in the AI
  and no `advance_vs_cost`. The amount stays.
- **Likewise the overview (“Will I get money back?”), “Where does my money go?”, the contracts overview and the annual
  report:** they show the
  amount as provisional with “Price missing for n days”, without “back”, “credit” or “back payment”, without colour and
  range. The annual report then gives no advice on the advance payment, no “Advance payment adjustment” task and no note on
  it, and leaves out “Where does my money go?”; the appendix “Billing years” has one sentence for each billing year with
  such days. The overview links to the contract to add the price. So do the forecast box “Balance at the bill on …, as
  on the balance card” (provisional, with the days, without colour) and, in the PDF of the annual report, the balance
  path (grey instead of red and green).
- **Forecast months check the price by days:** a price from a day in the middle of the month makes it a partial month
  with an amount and `price_missing_days` instead of “Price missing”. The forecast prices the days without a price as
  before at the last known unit price.

#### Input and messages

- ⚠ **Text that is too long is reported the same way everywhere** (known limit of v3.13.0): a history note above 500
  characters (edited or given when ticking off) and “Responsible” on a reminder above 60 characters now answer like
  every text field with `400 errors.common.tooLong` and `detail {field, max, length}`, so far with
  `errors.activity.noteInvalid` or `errors.reminder.assigneeInvalid` without these details. The limits stay.
  - **The message names the field by its label in the form,** in the language of the request (““Note” is too long:
    501 characters, at most 500 are allowed.”); a field without a label without a name. Code, status and
    `detail.field` stay.
  - `errors.activity.noteInvalid` (“The note must be text.”) and `errors.reminder.assigneeInvalid` (““Responsible” must
    be text on one line, without control characters.”) remain for values that are not text and for control characters,
    and now name this occasion instead of a length.
- ⚠ **A lower reading on the same day is a suspect at the ingest,** as for an earlier day. A downward correction by a
  second push on the same day is therefore a suspect at first: without a timestamp it counts as soon as the same reading
  arrives once more, with a timestamp it stays a suspect until the end of the day. After a single reading that is too
  high with a timestamp, the other readings of the day are suspects; then confirm the last one.
- **The preview of the move also checks the rows that the preview of the per-meter CSV import does not check** (empty
  meter, more than 4,000 intervals). The CSV import preview itself stays as it is.
- **“New delivery” before the tank’s start:** if the day is before the start, the form says at the date that the
  delivery is part of the initial stock and does not count towards consumption. It is saved anyway.

#### A new start ([#94])

- **First start without meters:** up to v3.13 it created an empty “main meter” per cumulative utility (gas,
  electricity, water, district heating, heat), even for utilities the household does not have. A write without
  `meter_id` via the API still creates a meter of its utility.
- **The assistant** asks in six stations instead of with persona cards; the quick choice of ways is in the help’s setup
  guide, and the metering concept is an item of the “Getting started” list instead of a way at the end. “Own house with
  gas, oil or pellets” is now called **“House with gas heating”**: it only ticked gas.
- **The same names everywhere:** “View a sample household” instead of “Try with sample data”, “Look at it with sample
  data” and “Load demo data”; **“Set up again”** (the assistant, the values stay) and **“Start over”** (deletes, with a
  backup) have different names. The “Leave” dialog says per choice what comes next (such as “Then your home is back,
  set up as before”). The choice of the sample household names every household like the bar and the home status, with
  a sentence below: “Renting” instead of “I rent my home”, “Flat with district heating” instead of “Owner-occupied
  flat with district heating”, “House with gas heating” and “House with heat pump and PV” instead of “Own house with
  …”, “Showcase” instead of “Just look at everything first”.
- **Sample household:** it saves first under a reason of its own (“before sample household”) instead of “before
  import”, and cancelling the question saves nothing.
- **One display instead of two:** the home status at the top replaces the top-bar hint “Setup n of m” and the “Sample
  household” badge at the logo; the bar at the bottom stays.

#### Interface and texts

- **Spread, not measured:** the note and the legend say for gas, heat and PV what the spreading follows.
- **Baseline date: the analysis says why the before-and-after comparison is missing.** The comparison needs at least
  eight measured heating months before the measure; months spread from a long gap between readings do not count. If
  they are missing, the info box “What cannot be computed right now” now names this limit too (for example “7 are
  available”). Up to v3.13 the comparison was then missing without an explanation.
- **Contract dialog:** when “basic supply” is selected, a note under the notice period says that two weeks to any day
  always apply there and the entered notice period does not count. What is saved stays the same.
- **Help text of the setting “Home Assistant: note after … days without a change”:** it now says that the same number
  also applies to the note when the meter counts again afterwards.
- **Past contracts:** the legend says “in the billing year of its end … The years before count as settled.”
- **Stars on every path:** the star at the bottom of the sidebar now says what it is for (“Support on GitHub: a star
  helps others find Energietracker”), in all seven languages. README and project page also name the integration
  repository, because the Marketplace (formerly HACS) shows its stars. The star and the heart at the bottom of the
  sidebar no longer pass on where you came from, in the demo too.
- **Heating oil is called like the utility under Household → Building** (“Heat comes from”, “Hot water is heated by” and
  the sub-question in the assistant): Dutch “Huisbrandolie” instead of “Stookolie”, Italian “Gasolio”, Spanish and
  Portuguese “Gasóleo” without the long form. It is still stored as `heizoel`.
- **English: one form per term.** The English texts of the feature list have been proofread and use the same terms as
  the app. App, handbook and feature list now use one form per term: “special right to terminate”, “wallbox”, “tank
  ledger”, “Handbook”, and “Take over” wherever data is taken over (inbox, draft, evcc, move, and now also the AI
  proposals, which said “Apply” until now). Applying values or settings stays “Apply”.

#### Sample data

- **Two sample households with physics of their own:** “House with gas heating” and “House with heat
  pump and PV” no longer heat by the app’s model (a constant × degree days at 15 °C) but by heat loss, sun and
  internal gains. The heating limit follows from this and lies below 15 °C. The boiler loses efficiency in the cold, the
  heat pump computes its coefficient of performance from flow temperature and outside air.
  - This way the sample data test the evaluations instead of only confirming them. The other sample households stay.
  - The hydraulic balancing in the gas house is now a change of the heating (lower heating curve, no overheated rooms),
    not a fixed reduction.

#### Operation and docs

- **Memory in the installation guide:** at least 512 MB, better 1 GB, one processor core is enough; the first request
  after a restart recalculates the kept results. For your own web server: limit the number of PHP processes (1–2 for
  one household, examples for lighttpd and PHP-FPM), because `memory_limit` applies per process; Settings → System →
  “Memory per request” shows what your own household needs.
- **Less memory with many years of daily values:** overview, deadlines and annual report need about 14 % less memory
  for twenty years of daily readings of five meters. **All figures stay the same.**
- **Workshop with heating oil and pellets** reads the tank from the tank ledger like the other views since
  v3.13; same values, less memory for long tanks.
- **Web server docs** (known limit of v3.13.0): not only large backups need more than 128 MB, many years of daily values
  do as well. The docs now give measured values instead of “about 75 years”; new entry in troubleshooting.
- **Health check:** it does not read the `cache/` folder as a data pot.
- **Weather sync after an error:** the automatic sync waits one hour, twice as long after further errors, at most one
  day. Until now it only tried again the next day and then fetched everything again. “Already synced today” only
  applies after a sync without errors.
- **Place search with weather requests switched off:** with `ET_WEATHER=off`, `GET /api/geocode` answers `403` with the
  code `errors.weather.off`, like the AI interface with `ET_MCP`. The page shows the note in grey instead of “No place
  found”.
- **Inbox: a folder without write access is no longer read.** The app moves every file it has read to `übernommen/` or
  `fehler/`. If it may not, it reads nothing from the folder until it may write again. So far a file then arrived once,
  stayed and came back after deleting.
- **Home Assistant** (known limit of v3.13.0): the app’s `/share` folder is now tested with “Samba share”, also with the
  Supervisor switches `app_drop_net_raw` and `app_reduced_capabilities` turned on. Guide: write access in the folder.
- **Home Assistant integration 1.2.0** (separate release): category “Energy → Meters & monitoring” in the Marketplace,
  device info the way Home Assistant 2026.11 introduced, one button in the README. Sensors and entity ids stay the same.
- **Measuring tool:** `tools/measure-large-household.mjs` measures the memory per request with `--memory` (plus
  `--memory-limit` and `--root`) and the cache with `--cache warm|kalt|aus`. Fixed: the output aborted when the
  households had different numbers of endpoints, and an error 500 in an early call stayed hidden.
- **Project page:** section “New in 3.14” with two animations from the app (moving in from another app with preview and
  question, monthly values by the weather with the “Billed” column); all animations recorded anew, the two from 3.13 are
  now in the slider. The limit “heat pump and PV forecast by the weather” no longer announces a new round.
- **Demo:** the note “New in v3.14” leads to gas in the “Months” view.
- **Docs:** picture of the preview in “Move from another app”; the views reference names the move under Settings → Data
  and backup.
- **README and project page** ([#94]): the quick start and Docker step 3 name the assistant with its stations and the
  ways at “Look or set up” instead of “Try with sample data … your own data is not lost”; a getting-started section
  shows the map and the three steps; “New in 3.14” shows the new start. The Home Assistant
  guide uses an example key that does not assume a default meter.
- **The help is easier to scan:** a **search across the page and the whole handbook** at the top, tiles with totals
  below, the content as **sections that expand**.
  - **On opening all of them are collapsed.** A jump (ⓘ, table of contents, a link from another page) and a match of
    the search open their section.
  - **In the handbook** every second-level heading is such a section, a long text before it sits under “Overview”.
    Short pages stay open, on paper everything is open.
  - **“In detail” in the setup guide** is collapsed on opening at every level (so far open for experts), as is the
    table of contents of the handbook (so far open on a wide screen).

### Fixed

- **Hardened Docker setup cut off large responses** (#95): With `read_only` and a tmpfs for `/var/lib/nginx/tmp`,
  Docker creates the folder for root only, depending on the version. The nginx worker could not enter it, and responses
  that do not fit the FastCGI buffers (such as consumption with many readings) arrived truncated ("Unexpected response
  from the server"). The container start now makes the folder accessible itself; the example in the docs names
  `mode=0755`.
- **Error 500 in the annual report and the overview with twenty years of daily values** and `memory_limit = 128M`: PHP
  ran out of memory. In the measurement with five meters, twenty years now run without an error, with little margin to
  the limit; more data needs more PHP memory.
- **Feed-in balance after a new battery** (known limit of v3.13.0): “Expected at billing” now learns from the same
  adjusted quantities as the forecast. The days before the installation count without the charging of the battery; if
  the last reading is before the installation, the charging is added back for the estimated days before it. On the test
  household the balance in the year after the installation was off by €34.92 on average, now €14.55 (three cases)
  ([PV § 14](docs/en/verstehen/12-pv.md#14-a-new-battery-in-the-history-v3130)).
- **Check at entry:** the same days of earlier years count only with similar heating weather. In a week colder than
  anything so far, a mild previous year led to “typo?”, although 3.13.0 promises only “forgot the comma?” there.
- **Solar radiation for days added later** (known limit of v3.13.0): a day that arrives without solar radiation after
  the sync (CSV, by hand) gets it at the next sync, with a request just for it. Until now never, if its period had been
  asked already.
- **Without cURL** (requests via PHP streams) the sync recognises “too many requests” from the status line. Until now it
  ended there with “unexpected format”.

#### A new start ([#94])

- **No way to an empty household:** a second run of the assistant changed nothing and did not say so, meters with
  readings or contracts could only be deleted after removing every entry one by one, and only a snapshot removed the
  sample household.
- **“Own house with gas, oil or pellets” ticked gas,** not pellets; pellets and heating oil led neither to the tank nor
  to the first delivery.
- **“Create meter” on the empty meter readings** led to the first utility with meter readings (gas), even when it was
  off.
- **The overview’s button for sample data** was also shown to members (only administrators may load) and always loaded
  the showcase.
- **Cancelling the question before the sample household** had already saved the settings.
- **A sample household came without a question** when only meters, bills or people were there.
- **Metering concept with HT/NT:** the only electricity meter becomes the HT register instead of new meters appearing
  next to it.
- **Overview after the first readings:** with all first readings entered but no consumption yet, the welcome still
  offered “Add first reading”. Once the basics are done (the second reading is waiting), there is no main button there
  any more.

#### Calculation

- **Billing year with an analysis baseline date:** the billing years (utility page, appendix “Billing years” of the
  annual report, CSV, AI) calculate costs, advance payments and balance like the balance card from the settlement date,
  and the years before the baseline date remain. Until now the billing year started at the baseline date: the same
  screen showed two balances, and earlier years disappeared. The baseline date still separates analysis and heating
  model.
- **Group with members read on different days** (known limit of v3.12.0): what a member read later has measured since
  the earliest reading is the lower bound of the estimate. “Costs to date” never lie below the measured costs; balance,
  expectation and range contain what is measured. Until now, with readings up to 62 days apart, it went into no range.
- **“Where does my money go?” and contracts overview without any unit price:** if the price is missing for a whole
  month, the costs say “Price missing” with the way to the contract, without an amount. Until now the chart named a back
  payment without the consumption costs of that month, and the contracts overview “Back payment ≈ …”.
- **Tile “Advance payments” for meters with consumption per period:** in the running year it names start and advance
  payments of the balance card, also for months without a period. Until now it counted only months with a period.

- **Balance of meters with consumption per period:** for a meter with consumption per period and a contract, the
  balance, the expected balance at billing and the suggested advance estimated from the contract start. Every measured
  month counted a second time, and the letter asking to adjust the advance asked for too much. The estimate now starts
  the day after the last period, as it does after the last reading for meter readings. Applies to electricity, gas,
  district heating, water with advances and feed-in with the weather model; since 3.12 (feed-in since 3.13).
  - **Gaps between periods:** if a stretch is missing between two periods (for example April between March and May),
    the balance estimates it like the time after the last period, with the daily rate of the model, as estimated. A
    period up to 31 March and the next one from 1 April are no gap.
  - **A contract that began before the first period** counts its balance from the first period, as from the first
    reading with meter readings.
  - **An ended contract** on such a meter shows a balance again; since 3.13 the card showed none.
- **Balance at the end of a contract** (known limit of v3.13.0): an ended contract without a booked final bill shows its
  balance in the billing year its end falls in. It counts from the start of that year (or from the day after the last
  booked bill) up to the end of the contract. That is how it stood while the year was running, and that is where it
  stays.
  - Up to 3.13 the app then counted the whole term from the first reading. The balance jumped without new data, on a
    switch to another supplier already the day after the end, with the same supplier at the turn of the year.
  - Applies to “Past contracts”, the contract list and the AI.
  - A bill of another supplier is not its billing year; a baseline date does not move the start.
  - Basis: § 40b (1) EnWG (billing in periods that must not exceed one year; final bill when supply ends).
- **Baseline date in the running billing year:** a baseline date no longer moves the balance. Balance, expected balance
  and suggested advance count from the start of the billing period, as the API reference has promised since 3.13.
  Analysis, adjustment and heating model stay separated at the baseline date. Up to 3.13 the balance started at the
  baseline date.
- **Advance payments in the billing year:** the billing year counts the advance payments over the same days as the
  standing charge, the months without a reading from the plan of the contract. This applies when a recorded bill starts
  before the first reading, and in the sum of the utility for a meter read later than the others. Up to 3.13 it counted
  the standing charge there but no advance payment. “Check bill” still counts the whole period of the bill.
- **“Check bill” counts the advance payments from the start of the period** (known limit of v3.13.0), like the standing
  charge, also before the first and after the last reading. Up to 3.13 the sum only began with the first reading, and
  the back payment looked too high. An advance payment after the end of the period that the bill names before its date
  is no error.
- **Advance payment on fixed dates without equal gaps** (about four a year, one moved by a weekend): the contract card,
  “Costs & contracts”, the balance card and the annual report give the amount “per due date” instead of “a month”. The
  workshop shifts the current advance payment per payment, with four dates by the costs of three months instead of one.
- **Special payment “with effect” on an advance payment plan with due dates:** the new advance applies in the year after
  on **all dates of the plan**, yearly on the same days. Up to 3.13 the payments before the effective date were missing
  there: with a new advance from July the app counted no payments from February to June in the year after.
  - If the effective date lies after the last date, the new advance applies on the dates of the plan. Up to 3.13 the
    app then counted monthly from the effective date, with twelve instead of eleven payments a year.
  - If the effective date lies before the last date, the year of the special payment stays as it was. Short plans (for
    example the first one after moving in) and plans without due dates stay unchanged.
- **Expected costs with a submeter without a forecast of its own** (known limit of v3.13.0): if a submeter with its own
  contract has too few months, the annual report now counts its money at the same daily rate and in the same months in
  which the meter before it deducts it, marked as estimated. Up to now it was missing, the total was smaller than its
  parts. Its own forecast stays empty (“too little data”), also in `/api/summary`, in Home Assistant and for the AI.
- **“Price missing” after a later price start** (known limit of v3.13.0): a month whose consumption only starts after
  the unit price begins no longer says “Price missing”; if the price begins in the middle of the month, it is a partial
  month (under “Added”).

#### Deadlines and rights

- **Cancelling basic supply:** for electricity and gas in basic supply the app now always names two weeks’ notice to any
  day (§ 20(1) StromGVV and GasGVV), also before the end of the contract and without an end, whatever notice period is
  entered. Up to now this applied only after the end; before it the app used the entered notice period, and without one
  there was no date. Contract card, overview, “Check switch”, reminders, “To do”, the AI and Home Assistant show the same
  day. If an earlier end is entered, that end applies: switch day and earliest end never lie after it.
- **“Advance payment clearly too high” for short advance plans:** if a plan names only a few dates (for example five
  after moving in), the check now compares one payment with the annual cost divided by twelve months or by the plan’s
  interval. Up to now it divided by the number of dates, so an advance that was too high went unnoticed. Annual plans
  with ten, eleven or twelve dates are calculated as before.
- **Annual report in basic supply:** such a contract now reads as on the contract card: can be cancelled at any time
  with two weeks’ notice, with the earliest end. Up to now the report named a cancellation deadline from the entered
  notice period, or nothing.

#### Input and data

- **Backup with entries without their meter or with values from older versions** (since 3.13.0): if an entry referred to
  a meter, parent meter or group that does not exist (for example deliveries to a tank replaced long ago), or carried a
  value the app rejects today (for example a reading in the year 0150 or a note as an object), the app rejected the
  backup as “incomplete or damaged”, even its own, as well as every snapshot of it and “Leave the sample household →
  Back to before” (the home stayed the sample). Now it restores such entries **as saved**. The preview names them in two
  notices (“Entries without their meter or group”, “Values by older rules”) with the number per utility and part of the
  backup; afterwards they appear under “System” in the system diagnostics as before. Errors of form are still rejected
  (an entry that is not an object, a missing mandatory part, a duplicate identifier).
- **Contract without a meter:** a contract can no longer be moved to the meter `0`, `"0"` or `0.0`
  (`400 errors.common.meterNotFound`, as for an empty meter). Until now it was left on no meter, dropped out of the
  balance and the contracts overview, and your own export could no longer be imported.
- **Restoring a backup:** the import reads temperatures and settings like the input does: “12,5” is 12.5 and is stored
  as a number. Until now it rejected “12,5” as a temperature and stored “12.5” and settings with a decimal comma as
  text. A day with an unusable temperature is restored as saved; the preview counts every such day under “Values by
  older rules” (until now the check ended at the first such day).
- **Settings from older versions:** a number stored as text (such as the heating limit “15,5”) counts as that number.
  Until now some places calculated with 15. The file stays as it is.
- **Temperatures as text or without a mean:** a day with a temperature such as “warm” appears in the diagnostics. It
  counts in the calculation and in the “typo?” check like a day without an entry, and so does a day without a mean,
  minimum or maximum (from a backup or edited by hand); “12,5” counts as 12.5. Until now “warm” counted as 0 °C, an
  empty mean as well, and a missing field stopped the monthly values with an error 500.
- **Tank without a capacity:** a backup with a tank capacity of 0 still imports. The diagnostics name a tank with
  capacity 0 and one with no capacity at all with the same notice (“tank capacity is missing or 0”), because without a
  capacity the fill level in per cent and the tank warning are missing.
- **Number of findings:** `data_issues.count` in `/api/health` counts every reported value (the sum of the kinds), as
  the API reference describes, and the notice on the “Diagnostics” page names the same number. Until now both counted
  the records with a finding.
- **Undo names what changed:** when undoing a change made by the AI fails because the data changed since
  (`409 errors.activity.undoChanged`), the list of changed records is now in `detail.changed`, as the API reference
  promises. So far it was missing; an unusable `changed` header came instead, and the server log got a PHP warning. The
  data already stayed unchanged.
- **Inbox after undo:** when a change applied from the inbox is undone, the list shows the same summary as the preview
  again. So far the summary of the applied state stayed, such as “matches your data” for a bill that no longer existed.
- **Time series import:** a timestamp that does not exist in the calendar (30/02, 31/04, 24:30) counts as a row without
  a date, with a time zone too. Until now the value silently landed on another day. 24:00 stays the end of the day.
- **Tank with a stock above its size:** when creating or changing a heating oil or pellets meter and during setup, the
  app refuses an initial stock above the tank size (`400`, fields swapped, for example); up to 2 % above counts as
  reading accuracy. Until now it also accepted 500 %. An older tank above its size can still be renamed.
- **Preview “Restore backup?”:** every part of the backup has its name (bills, periods, tenancy, quarter-hour values …),
  in all seven languages. Until now raw keys such as `settings.backup.pot.bills` stood there.

#### Interface

- **Readable count badges:** the number in the badges of the sidebar, the tabs and the bottom bar (open items, due
  dates, mail, earlier contracts) now reaches at least 4.5 : 1 against its background in both themes. Shape and
  background stay; the text uses a stronger tone.
- **Undone entries readable in the history:** the title of an undone entry is struck through and dimmed only by its
  colour, no longer faded. The title and the badge next to it (such as “changed”) reach 4.5 : 1.
- **Feed-in payouts with the keyboard:** Escape closes the “Record payout” form. After cancel, Escape and save, focus
  returns to “Record payout”; after deleting it moves to “Undo” in the message and then back to the card. Until now it
  fell to the top of the page.
- **Forecast workshop:** without a scenario that can be calculated, the note under “Measures” no longer speaks of
  electricity, for gas say.
- **Contracts & payments on the iPhone:** an advance payment with a rhythm (“every 3 months”) wraps instead of running
  over the edge (English).
- **Overview after the data change:** after “View a sample household”, “Restore a backup”, “Start over” or “Leave” the
  overview shows the new state at once, also after a reload. Since v3.1.0 the browser kept the summary for up to five
  minutes and said, for example, “No contract with advance payments yet” although contracts were there.
- **Heat tile with only the heat meter of a heat pump:** it shows the measured heat and says it is not a consumption of
  its own (it is in the heat pump’s electricity), instead of “0 kWh, no contract on file”.
- **Changing the language in the assistant:** whoever changes the language in the first step also sees the page behind
  the assistant and the bar at the bottom in the new language; the assistant stays open. Until now only the dialog and
  the sidebar changed. The same in the public demo (bar and language choice) and under Settings (now including the
  tabs).
- **Dialogs on a phone:** if the buttons do not fit in one row they wrap instead of sticking out of the dialog (for
  example in “Edit tenancy” or when changing the country); with three buttons or more each label stays on one line.
- **Messages over a dialog** no longer cover its title and close button, also over the assistant on wide screens.
- **“Responsible: …”** wraps long names instead of cutting them off with “…”.
- **Choice cards** (setup, metering concept and the dialogs of the new start): the selection has a tinted surface,
  keyboard focus a ring; until now both looked almost the same.
- **Space below button rows:** a sentence right below buttons (Settings → For you → Experience level, Home Assistant:
  token and templates) stuck to them; it now sits below with some space.

#### Home Assistant

- **Quarter hours after a drop on the same day:** the lower reading became the reference, and the next correct reading
  spread too much. In the test case 1,000, 990 and 1,001 kWh turned into 11 kWh in one quarter hour instead of 1 kWh in
  half an hour. A suspect now never becomes the reference.
- **Quarter hours after a meter replacement** start anew, even if the new device starts higher than the old one. Up to
  now the next reading spread the difference between the devices.
- **Home Assistant showed “not set up” under Connections although the integration was reading:** only a token counted,
  and in the Home Assistant app or in open mode the integration reads without one. Home Assistant now counts as set up
  when a token exists **or** Home Assistant has read within the last 7 days (`/api/summary`, `/api/todo`). The same rule
  applies to the “Getting started” list and the home status; the Home Assistant page says “Home Assistant last read: …”.
  Only the time is kept, at most once an hour, outside the settings and not in the backup.

#### AI interface

- **Basis of totals:** if a total starts or ends in the middle of a month, that month counts with the share of its days
  inside; an estimated rest after the end used to weigh like the whole month. The basis of the balance of an earlier
  contract ends on its last day (so far up to the latest reading, also across months of the successor). The utility
  total and the total over billing years go through the same lower limit as every total; a rounded share used to make
  the total stronger than its rows.

#### Docs

- **Role table in “Users in the household” as in the code:** the household settings listed the weather for members;
  location and automatic weather sync have been admin-only since v3.12.0. The table now also lists what else only
  admins may do: allowed host names, reading documents in the inbox, notifications to Home Assistant, security in the
  home network, the AI interface, storage for receipts and deleting snapshots. A test keeps table and code together.
- **Sun by the weather:** it needs **at least 182 days (just over six months)** of reading intervals, not “six months”;
  the docs and the forecast note say so.
- **Lock after failed sign-ins in “Users in the household”:** since v3.4.0 it applies per device, not to the whole
  installation; another device can sign in straight away. The other docs already said so, a test keeps the numbers
  together.
- **Jump from an ⓘ to a term in the help:** it landed at the top of the page instead of at the term.

### Security

- Identifier mask extended.
- **Answers of the setup for administrators only:** a member no longer changes `setup_pending`, `setup_persona`,
  `setup_way`, `setup_source` and `setup_equipment` (`403 errors.auth.adminOnly`); until now `setup_pending: false`
  let a member switch off the assistant of an empty home. Members still change the utilities (`active_utilities`);
  without sign-in there is no restriction.
- **“Delete meter with its data”** (`DELETE …/meters/{id}?with_data=1`) for administrators only, like backups and
  “Start over”; a member may not take the way back through the backup.

### Known limits

- **Getting started:**
  - A sample household from a version before 3.14 is not marked; the way back is “Start over” or its snapshot.
  - Installations with the empty “main meters” of the former first start do not count as empty: one more question
    comes before the sample household.
  - After “Completely empty” the AI’s log and the log of notifications to Home Assistant stay.
  - “Continue later” keeps the answers on this device only (deliberately no draft on the server that several people
    share); another device starts at “Language”.
  - In a sample household the app keeps at most 2,000 readings from Home Assistant waiting (above that `409
    errors.ingest.heldFull`); a reading that matches none of your own meters on “Back to before” is only in the backup
    from before.
  - The status “Set up” stays after a new utility only through “Set up again”; whoever switches it on under Settings and
    creates a meter sees “Setup n of m” again.
  - “Electricity” as the source of the heat acts like a manual entry: the only main electricity meter counts as heating
    power, and the “Getting started” list recommends the metering concept, also when renting with a heat pump in the
    building.
  - The preview “Restore backup?” still lists, besides the data per utility, only settings, temperature days, reminders
    and dismissed recommendations, plus, with their number, the entries without their meter or group and the values by
    older rules; restoring a backup and moving in do not check a tank stock above the size.
  - After “Start empty” the backup your own home lies in (“before sample household”) falls under the usual retention:
    the three newest “before sample household” stay, older ones go after 30 days.
  - Whoever opens the assistant via Settings → For you, changes the language and closes it with × finds the focus at
    the start of the page afterwards instead of on the button.
- **Heat pump and PV forecast by the weather stay off:** forecast, band and “Expected at billing” keep following the
  seasonal profile there, the notes stay as in 3.13. The curved heating model from [#38] therefore does not come, the
  heating model stays linear.
- **Spread evenly as before:** meters with consumption per period, electricity (also that of a heat pump) and PV without
  solar radiation (without the weather sync).
- **Analysis from months by the weather:** expectation, adjustment and the detection of deviations learn from the spread
  monthly values. The spread therefore comes out a little smaller than in truth, and the detection reports a little
  earlier.
- **PV self-consumption per month:** self-consumption and self-sufficiency per month in the PV summary become a little
  less exact, although generation and feed-in each become more exact. The total between two readings stays the same.
- **Billing year and calendar year:** in the billing year view the months are by days, in the calendar year by the
  weather. The totals over the bill are the same.
- **Wall box:** if a wall box charges from the sun at midday, that still counts as feed-in in the months before.
- **Only the balance estimates gaps between periods.** Monthly values, charts, CSV, annual report and the forecast of
  the coming months still show them as a gap; the measured balance (“Balance on …”) does not contain them. The balance
  does not estimate a gap in a member of a group.
- **Very long histories:** with 128 MB the measurement fits about twenty years of daily values for five meters; more
  meters, years or long tank histories need a higher `memory_limit` (the Docker image has 768 MB). There is no warning:
  the diagnostics name the highest memory peak without a rating, and the app’s log says “Allowed memory size …
  exhausted”.
- **Home Assistant:** the app cannot write in a folder you create through “Samba share” in
  `/share/energietracker/posteingang` (also `übernommen/` or `fehler/`); **until it can, it reads nothing from it**, and
  the inbox says so. Restarting the app gives it back only the folder itself. Energietracker still does not follow a
  redirect by itself.
- **Days without a price:**
  - The workshop (balance figure and print) and the texts of the AI including its workshop still say “back payment” or
    “credit” then; `verdict` in the REST API (contract status, `/api/summary`) stays set.
  - The forecast prices the days without a price at the last known unit price; a submeter without a forecast of its own
    counts them in the expected costs without unit-price costs.
  - The EV charging statement (price per kWh = unit-price costs ÷ quantity) uses the unit-price costs of the days with
    a price in a partial month without a price; the price per kWh is too low there (as it already was in a month
    entirely without a price).
- **Before-and-after comparison of a baseline date:** it only measures the slope per heating degree day. If a measure
  also lowers the base amount, it shows too little: in the test case with 10.5 % less heating gas it shows −6.3 % and
  “not yet proven”, and the advice “wait more months” hardly helps there. Read irregularly, it is often missing
  altogether (the analysis now says why).
- **Submeter without a forecast of its own:** its money counts in the expected costs at the daily rate, without seasons;
  its own forecast stays “too little data”.
- **Moving in:** prices do not come along, you add contracts afterwards. The per-meter CSV import does not yet have the
  protection of stored readings (the same value stays untouched, the note stays when replacing), and its preview still
  checks an empty meter and files with more than 4,000 intervals by the earlier rule.
- **A change of the advance payment as a new row in the contract:** it does not take over the dates of the plan.
- **Temperatures:** a day with only a mean or only solar radiation counts like a day without an entry.
- **Manual weather sync:** a member can start the sync with Open-Meteo by hand, even when the automatic weather sync is
  off.
- **Group with readings more than 62 days apart:** if a member uses much more since the earliest reading, the range can
  have zero width.
- **Tile “Advance payments” for meters with consumption per period:** earlier calendar years, and the running one if the
  balance card already starts in an earlier year, still count only months with a period.
- **Restoring a backup:** only what the system diagnostics also report comes in as saved. Values they do not check (for
  example amount or day of a feed-in payout, prices in the water block of a contract, the recurrence of a reminder) are
  still rejected by the import.

**v3.15.0 comes out when it is ready.** Focus: understandable for everyone. Guides in French, Italian, Spanish,
Portuguese and Dutch, country profiles for Austria and Switzerland, and price changes in the middle of a billing year
are split the way suppliers do it (gas by degree days).

### Migration

None. The schema stays 1.8.0, backup format 3.0, CSV format 1. New is the `cache/` folder in the data directory; it does
not belong in the backup and may be deleted. All new fields are optional. Before a move the app makes a snapshot with
the reason `import`, before “Start over” `reset`, before deleting a meter with its data `delete`. The first start no
longer creates meters; existing meters stay as they are.

### Tests

- **Tests without Open-Meteo:** no test run asks the weather service any more. Running with `ET_WEATHER=off`: the
  PHPUnit test servers, every browser and Node suite with a server of its own, the CI jobs `test` and `phpunit`, the
  time travel and the test farm; the farm data switch the automatic sync off. Until now every suite that opens the app
  in a real browser triggered its weather sync. Tests check the way to the weather service with a stand-in service
  (`WeatherChunksTest`, `WeatherRetryTest`, `WeatherSwitchTest`, `TestServerWeatherOffTest`, `WeatherOffInTestsTest`;
  Node suite `wetterabruf`).
- **Faster time travel:** `tools/zeitreise.sh` runs PHPUnit for every date in one process per core
  (`tools/phpunit-parallel.php`). The shifted clock holds in every process, and for every date as many tests run as
  PHPUnit lists.
- **Two rules had lost their test,** both are now tested directly: the lock for answers of `GET /api/summary` that
  cannot be written as JSON (`SummaryEncodeLockTest`: an error with an ID instead of an empty answer), and the preview of
  a reading when a stored reading lies after the chosen date (Node suite `plausibility`).
- **Memory of the test run:** the PHPUnit run in one process needs about 150 MB instead of almost the whole 512 MB
  limit. Every test starts like a request of its own: static memos of the app are emptied, cycles between services are
  collected before the next test, caches of a test class end with the class. `TestIsolationTest` finds new static memos
  under `src/` that are not reset.
- **Sample households with physics of their own:** `PersonaPhysicsTest` (line through the origin, heating limit, docs).
  `BaselineStrengthTest` uses test cases from the generator of the sample households (five strengths of a balancing,
  read regularly and irregularly, the demo case equal to the sample) to measure how sensitive the before-and-after
  comparison is, and holds the limit for the months before the measure (Node suite `baseline-grenzen`).
- **Back-calculation:** `tools/rueckrechnung.php` with the block `verteilung` (monthly values against the truth of the
  test households), `--thin` and `--gas`; plus `WeatherDistributionTest`.
- **Cache:** `ResultCacheTest`, `ResultCacheEndpointTest`, `ResultCacheProcessTest`, `ResultCacheDocsTest`,
  `ConsumptionResultCacheTest`, `MemoryPeakTest`, `MemoryPeakEndpointTest`; `LegacyValuesAfterUpdateTest` runs with and
  without the cache. **Old against new byte-identical** at all endpoints of the large-data measurement and, per meter,
  at the views of the utility, on the sample households and both messy test households, with cache, without cache and
  after changes.
- **Getting started** ([#94]): `FirstStartWithoutMetersTest`, `HouseholdSetupTest`, `HouseholdResetTest`,
  `MeterDeleteWithDataTest`, `DemoLeaveTest`, `SetupWaySettingTest`, `OnboardingProposalsDiscardTest`,
  `McpStartOverTest`, `HouseholdStateTest`, `RestoreFollowupTest`, `ActiveUtilitiesEmptyChoiceTest`, `DemoMarkerTest`,
  `SetupEquipmentSettingTest`, `LevelOfANewHouseTest`, `ReadingFromLastBillTest`; Node suites `setup-wizard` (plus “Karte gleich Code”: stations,
  questions, explanations and effects of the assistant as in the map), `onboarding` (rules of the list), `onboarding-restore` (“Back in
  service”, connections), `household-state` (home status at the top), `onboarding-map` (map, pictures, help with “You
  are here” per status), `onboarding-scenario` and the scenarios U1 to U10 with a real server, in the browser
  `onboarding-layout` and `onboarding-path-layout` (path bar, ⓘ and map at 320, 375 and 1280 px in fr, de, nl; also
  dialog footers, the member’s bar, “Responsible”, messages over the assistant, choice cards light and dark, the
  badges of the sample household choice, exactly one highlighted button per screen with contrast and one pulse, none
  with “reduce motion”, and the field “Reading from your last bill” in seven languages), plus the way from the empty
  household in the browser render. When “Second reading” is waiting, the list and the server compute on the same cases
  (`tests/fixtures/onboarding-basics.json`). `tools/build-onboarding-map.mjs --check` keeps the handbook,
  the pictures and the project page in line with the map. `OnboardingNamesDocsTest` reads the names of stations,
  questions and buttons from the app’s catalogs and finds them in the guides, the README and the project page; old
  names trip it.
- **Moving in:** `HouseholdImportTest`, `HouseholdImportEndpointTest`, `HouseholdImportDocsTest`, Node suite `umzug`,
  with a file from the history of a running Home Assistant.
- **Home Assistant:** `IngestSameDayDropTest`, `StaleIngestReadingTest`, `StaleIngestEdgeHouseholdTest`,
  `StandingReadingsEdgeHouseholdTest`, `InboxFolderTest`, `InboxFolderRightsDocsTest`, Node suite `ha-grenzen`. The test
  farm checks the `/share` folder through “Samba share” with `farm.sh vm-samba` and finds the sensors of the integration
  by their entity ids instead of the display name.
- **Advance payments, contracts, deadlines:** `AdvancePlanEndTest`, `BillAdvancesFromStartTest`,
  `SpecialPaymentPlanDatesTest`, `McpInheritedDatesTest`, `EndedContractBillingYearTest`,
  `BillingYearPlanAdvancesTest`, `BasicSupplyNoticeTest`, `RightsAdvanceShortPlanTest`; Node suite `abschlaege`.
- **Periods, days without a price, groups:** `PeriodGapBalanceTest`, `EstimatedGapsTest`, `McpEstimatedGapsTest`,
  `PriceMissingDaysBalanceTest`, `PriceMissingDaysBalanceCacheTest`, `PriceMissingDaysReportTest`,
  `KennzeichenDocsTest`, `GroupMembersMissingTest`, `GroupMembersMissingCacheTest`, `SubmeterWithoutForecastTest`,
  `McpGroupMembersMissingTest`, `GroupsDocsTest`; Node suites `saldo-luecke` and `saldo-tage-ohne-preis`.
- **Input and stored data:** `BackupImportNumbersTest`, `ContractMeterIdEndpointTest`, `DataIssuesTemperatureTest`,
  `TankWithoutSizeEndpointTest`, `TankWithoutCapacityTest`, `ErrorDetailEndpointTest`, `ErrorDetailDocsTest`,
  `McpUndoGistTest`, `UnchangedIngestHintTest`; for restoring as saved `BackupUnlinkedEntriesTest`,
  `BackupUnlinkedKindsTest` (one case per kind the stock reports), `BackupOutdatedValuesTest` (afterwards every read
  route without an error 500), `BackupUnlinkedDocsTest`, `HouseholdStepsCleanStockTest` and scenario U10.
- **Interface, docs, feed-in:** Node suite `contrast`, `RoleTableDocsTest`, `FeedInBatteryBasisTest`,
  `PvWeatherMinDaysDocsTest`, `CoverageSpanSizeTest`, `ScenarioTankTodayTest`.
- **Old against new:** every change to calculation, balance or forecast compares the outputs on all sample households
  and both messy test households with the state before; outside its own building block they are byte-identical.
- **An old counter-probe no longer checked anything:** the balance estimate is meant to use the same heating model as
  the analysis and the forecast, with few measured months over the reading intervals. Its test hit the right January
  day even without that model, because its temperatures are the same on every day of a month. `InterpolationTest` now
  checks the model itself.
- **3,660 test methods (+499).** Every new rule has a counter-probe that breaks it: 1,152 in 37 files, all red. In the
  collections of earlier releases every pattern is still in its place; probes for rules that 3.14 changes on purpose are
  removed with a reason.

### Lessons learned

- **Whoever builds the app is just another new user on the first start.** Every test began with data or the sample
  household, so nobody noticed that the way to an empty household was missing; only a fresh installation showed it.
  The use cases now begin at zero.
- **One name, four versions.** The same button had different names in the app, the help, the README and the project
  page, and two of them promised something else. Now a test reads the names from the app and looks for them in the docs.
- **Switching a verdict off means switching it off in one place.** With days without a price, the overview, the annual
  report, “To do” and the notes still said “back payment” or “credit” after the first step. Only one rule that every
  place asks held the verdict back everywhere.
- **“Old” means the last release.** A comparison of old against new measures against a published state, not against an
  interim state of the build; otherwise the examples do not match what users saw before.
- **Physics of its own shows how sensitive an analysis is.** A sample household with a milder measure showed that the
  before-and-after comparison only measures the slope per heating degree day and misses a lower base amount.
- **Smooth test data hide a path.** With the same temperature on every day of a month, two paths compute the same; a
  test that only checks the result does not notice which path was taken.
- **A test run is a user too.** Every test that opened the app in a browser called the weather service, and memos that
  never bother a single request filled the memory over thousands of tests. Tests now start like a request of their own,
  without weather requests.

[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#69]: https://github.com/Bingerminger/energietracker/issues/69
[#94]: https://github.com/Bingerminger/energietracker/issues/94
[#100]: https://github.com/Bingerminger/energietracker/issues/100

---

## [3.13.0] — 2026-11-17 — Battery, wall box and peak/off-peak in the forecast

MINOR release without a schema step (stays 1.8.0). The plan was the forecast for heat pump, PV, battery and electric
car by the weather. **It is built, and only what passes its check is shown:** measured on a test household with
physics of its own that does not come from the app’s model, against fixed thresholds. What passed: the **feed-in balance by the
sun**, the **feed-in after a new battery** and the **months of a new wall box**. The **heat pump by the weather** and
the **PV forecast** do not meet their thresholds yet and stay off; the app says so where they would otherwise
calculate. Alongside come **peak and off-peak as one contract** ([#40]), the **check at entry by the weather**
([#65]), **feed-in payouts**, **advance payments as a full payment on the due day**, length limits for free text and
the fixes from [#64]. API, CSV format 1, backup format
3.0 and the Docker environment only grow additively; **PHP 8.4 is the new minimum version**.

### Summary

- **Feed-in by the sun.** The app fetches the daily solar radiation, and “Expected at billing” for the feed-in is
  calculated with it, including the days since the last reading. What the grid operator has transferred you record
  at the balance card: **already paid out and still outstanding.**
- **Peak and off-peak as one contract** ([#40]): the forecast calculates a group with a group contract as a whole,
  each register at its own price, with the standing charge; the annual report counts it once.
- **New battery, new wall box:** the feed-in forecast takes the charging of a new battery off the months before it.
  A new wall box gets its first winter from the charging sessions or from a stated assumption.
- **The check at entry knows the season** ([#65]): when the heating starts it no longer asks wrongly about a typo,
  neither for a reading proposed by an AI nor in the preview of a CSV import.
- **Advance payments count as your supplier does** (known limit of v3.12.0): pro rata by day as before or as a **full
  payment on the due day**, one setting for all contracts.
- **Built and checked, still off:** heat pump by the weather, PV forecast, grid import after a new battery and the
  meter in front of a new wall box. They keep calculating as before, and **a note says so.** Heat pump and PV
  forecast go back on the test bench with v3.14.
- **Input without silent cutting:** one list of maximum lengths for every path, inbox lists confirmed, changed or
  discarded **entry by entry**, **undoing changes made by the AI** in the history.
- **Recalculated thoroughly:** cancellation deadlines forwards under §§ 187, 188 BGB, the advance payment in a partial
  month, the billing year like the balance card, **“Price missing” instead of €0** for a contract without a unit
  price, **one rule per input** for write paths, backup and stored data, and an AI interface that no longer calls
  assumed figures “measured”.
- **Operation:** **PHP 8.4** as the minimum version, the `.htaccess` for Apache knows `…/api/…` like nginx, the
  integration **1.1.0** comes from the default list of the Marketplace (formerly HACS) and brings fill level, the
  forecast of the group and payouts. Plus [#64]: buttons below the field, tile bars in the billing year.

### For existing installations

- **PHP 8.4 is now the minimum version** (was 8.3). This only affects running on your own web server; the Docker
  image and the Home Assistant app ship PHP 8.5, Synology Web Station offers 8.4. Ubuntu 24.04 as well as RHEL,
  AlmaLinux and Rocky Linux 10 ship 8.3: on Ubuntu 24.04 PHP 8.4 comes from the PPA `ondrej/php`, on RHEL 10 and its
  rebuilds from 10.2 on from AppStream (package `php8.4`) or from the Remi repository; otherwise use Docker. **If you
  still run PHP 8.3, switch before updating.** If the app still runs on an older version afterwards, the diagnostics
  page says so. Reason: under PHP 8.3 the test suite rarely hung inside PHP itself, and none of the documented ways
  needs 8.3.
- **Weather fetched once:** after the update the daily weather sync fetches the solar radiation once from your first
  reading on (one archive request) and completes the climate normal once with radiation and the temperature trend.
  **The heating degree days stay as they are;** gas and every other utility calculate the same. After that the
  feed-in balance changes (under “Changed”). Without the weather sync it stays as it was.
- **Texts that are too long are no longer cut:** saving reports `400` with field and limit. A value above the limit
  from an older version stays readable; the message only comes when you save that field again. **A backup or
  snapshot with longer texts is imported only after correcting them.**
- **Apache:** the bundled `.htaccess` now rewrites `…/api/…` to `api.php` like nginx (with `mod_rewrite`). If you
  maintain your own `.htaccess`, take over the new rule; `…/api.php/api/…` keeps working.
- **Integration 1.1.0 from the Marketplace:** the new sensors need Energietracker 3.13.0 and appear after reloading
  the integration. With an older version everything stays as in 1.0.
- **Some figures change** (examples under “Changed”): the feed-in balance, the expected costs in the annual report
  with a peak/off-peak group or with a sub-meter under its own contract, the forecast of a peak/off-peak group, meters with consumption per period on an earlier
  reference date, the months of replacing the heating in the workshop, the feed-in forecast after a new battery,
  that of a new wall box in winter and the balance with a final reading on the last day of a contract. In addition
  **cancellation deadlines** for a contract ending on the last day of a month (1 to 3 days later), the **billing year**
  for a contract starting or ending during a month, for a meter group and with a garden meter, and cent amounts from
  rounding.
- **Contract without a unit price:** instead of €0 or the standing charge it says “Price missing”; the API marks it
  with `price_missing`, the figures stay.
- **Stricter input, no more breakage from old values:** truth values only count as yes/no, true/false, 1/0 or on/off
  (empty means no), otherwise `400`. A backup with invalid values or references is imported only after it is
  corrected. What an older version stored in a form rejected today stays in the file; the app calculates without that
  value and names it on the diagnostics page and in `/api/health` (`data_issues`).
- ⚠ **CSV of readings:** `readings.csv` (format 1 and “local”) has three more columns, appended at the end
  (`Nur-Abrechnung`, `Gemeldet-am`, `Bestaetigt`); the first nine stay as they are. Anyone reading the file by column
  count sees them. Older files without these columns are imported as before.
- **Counting advance payments** stays pro rata by default; until you switch, no amount changes (except for the final
  reading on the last day of a contract, under “Changed”).
- **New names:** the setting “HDD base temperature” is now called “Heating limit”; the key `hdd_base_temp` and its
  value stay. Filter buttons have the shape of tabs.
- **With sign-in:** the switch “Only admins change these details” (details for letters) is off by default; nothing
  changes until an admin switches it on. Members no longer see the token buttons and the fields for evcc and home network security under Connections;
  the settings for text recognition, document reading, the Home Assistant notification and the storage for receipts
  are now changed by admins only (under “Security”).
- **“Undo” on changes made by the AI** exists for changes from 3.13.0 on; older ones stay without a way back (`409`).

### Added

#### Sun and feed-in

- **Solar radiation per day:** the weather sync fetches the radiation from Open-Meteo along with the temperature
  (kWh/m²; archive, daily sync, forecast), the climate normal the mean radiation per month over 30 years **with its
  trend**: the flat mean was on average 3.4% too low in the following year
  ([measurement](docs/en/entwicklung/messung-einstrahlung.md)). In the backup; backups without radiation import fine.
  Manual entry and CSV keep the measured radiation of a day.
- **Feed-in balance by the sun:** “Expected at billing” calculates the days since the last reading with the measured
  radiation, the next days with the forecast and the rest of the billing year with the climate normal. What your
  system feeds in per kWh/m² the app learns **per season** from your readings; it needs two readings at least six
  months apart. If the normal lacks the radiation, the balance takes the mean of your own days
  ([PV § 12](docs/en/verstehen/12-pv.md#12-sun-by-the-weather-v3130)).
- **Recording feed-in payouts:** at the balance card, “Record payout” with day, amount, period (optional) and note. The
  card then shows “Feed-in payment (as of today)”, **“Already paid out”** and **“Still outstanding”** for the billing
  year. A payout with a period counts pro rata by days: the annual statement for 2025, transferred in February 2026,
  counts for 2025. Delete with “Undo”, in the history, in the backup, in Home Assistant and for the AI
  ([PV § 13](docs/en/verstehen/12-pv.md#13-recording-payouts-v3130)). The showcase has two invented payouts. **The
  balance in the API stays your claim**; the card subtracts what was paid out next to it.

#### Peak and off-peak as one contract ([#40])

- **Forecast:** a group with a group contract appears as a target in the selection, right before its first register,
  and is preselected. **Its quantity is peak + off-peak month by month, its cost is the energy of each register at
  its own price**, plus standing charge, advance payment and bonuses of the group contract. The registers stay
  selectable and point to their group with the button “Show group”.
- **Annual report:** “Expected costs” counts a group with a group contract once, also when its registers are
  submeters.
- **Workshop:** a group made of the registers of a heat pump gets the heat pump levers.
- **Home Assistant and AI:** additive `group_forecast_12m` with the standing charge; `forecast_12m` of the registers
  stays.

#### A new battery and a new wall box in the history

- **New battery:** the feed-in forecast takes the charging of the same calendar month off the months before the
  installation (otherwise the daily rate of the measured months), once the charging meter has measured three months.
  On the test household it was off by 36 to 41% on average in the year after the installation, now by 15 to 19%
  ([PV § 14](docs/en/verstehen/12-pv.md#14-a-new-battery-in-the-history-v3130)).
- **New wall box:** calendar months without history come from the charging sessions in evcc or from a stated
  assumption with a source (about 1% more electricity per degree below 20 °C) instead of the average of all months
  ([electricity](docs/en/verstehen/02-strom.md#a-new-wallbox-in-the-history-v3130)).
- **Monthly rows, analysis and annual report stay measured;** only what the forecast learns from the months is
  adjusted. The sample households have battery and wall box from the start and therefore show none of this.

#### Built, checked, still off

- **The test bench:** a test household with physics of its own (two houses, three ways of reading, a mild and a cold
  winter, battery and wall box arriving along the way) and the back-calculation `tools/rueckrechnung.php`, in
  advance and with the weather as it came. **It is measured against fixed thresholds;** whatever does not meet them
  calculates as before and says so ([tests](docs/en/entwicklung/tests.md)).
- **Heat pump by the weather:** built for the heat pump’s electricity, the rest of a cascade and the main meter when
  heating with electricity; one place decides from the fields which meter follows the weather. It does not meet the
  thresholds set in advance yet, so it is **not switched on:** forecast, band and “Expected at billing” keep the seasonal profile, a note appears in the forecast, at the balance
  card and in the workshop ([electricity](docs/en/verstehen/02-strom.md)). Groundwork without effect until it is
  switched on: the climate normal carries the temperature trend; at ten DWD stations the flat mean put the heating
  degree days of the following year 9 to 12% too high ([measurement](docs/en/entwicklung/messung-temperaturtrend.md)).
- **PV forecast by the radiation:** built, not switched on. Generation and feed-in keep the seasonal profile, the
  forecast says so, the workshop calculates the base year as measured.
- **Grid import after a new battery, meter in front of a new wall box:** built, not switched on. For two years from
  the installation the forecast says that it still uses the months before, and suggests a **baseline date on the day
  of the installation**.
- **Heat pump and PV forecast go back on the test bench with v3.14;** for grid import after a new battery and the
  meter in front of a new wall box no release is set yet.

#### Counting advance payments

- **Pro rata or full payment** (known limit of v3.12.0): under Household › Utilities (from Experienced) you choose
  for all contracts how a monthly advance payment counts: **pro rata by day** (default, as before) or as a **full
  payment on the due day** (day 1 to 31, the last day in shorter months). Each payment then counts in full on its day
  if that day lies within the contract; an advance payment with due dates counts on its dates as before. Invented
  example: €90 due on the 1st, contract until 14 July, costs €600: pro rata €19.35 to pay, as full payments €30.00
  credit.
- The balance card, monthly rows, forecast, billing year, “Check bill”, workshop, annual report, Home Assistant and
  the AI follow the setting. **“Balance today” then moves by one payment on the due day,** and the card names the
  next due date. **A payment on the day of a reading counts in the period after it,** like the pro rata part and like
  the annual bill: with an annual reading on 1 January the old year keeps twelve payments.
- **If you booked the full payment as a special payment following the advice from v3.12.0, delete it after
  switching,** otherwise it counts twice ([Balance to date](docs/en/verstehen/00-overview.md#10-balance-to-date)).

#### Inbox and AI

- **Inbox lists entry by entry** (known limit of v3.12.0): unit and water prices, advance payments made, gas
  conversion, readings per meter, credits and due dates of advances you confirm, change or discard entry by entry;
  “As read” takes the decision back. Proposals, the household from documents and the AI follow it.
- **Undoing changes made by the AI:** “Undo” in the history puts the data back to how they were before the change,
  for a reading as for a whole document, **as long as nothing has changed since.** The undo appears in the access
  log, and the AI learns about it.

#### Interface

- **Costs & contracts:** “New contract” at the top of the page (with several utilities, you pick the utility first);
  the “Past contracts” tab shows their number.
- **Character counter** below long fields from 80% of the limit (“1,640 of 2,000 characters”).
- **“Only admins change these details”** under details for letters (`letters_admin_only`, off by default): with
  sign-in, only an admin changes sender and supply address if you want.
- **Diagnostics below PHP 8.4:** if the server runs an older version, the diagnostics page says that it is no longer
  tested from v3.13 on. `/api/health` stays unchanged.

#### Home Assistant

- **Integration 1.1.0 from the Marketplace** (`Bingerminger/energietracker-integration`): heating oil and pellets
  with **Stock** (L or kg) and **Fill level** (%), a group with a group contract with **Forecast 12 months** and
  **Forecast costs 12 months** (with the standing charge), the feed-in with **Already paid out**, **Still
  outstanding** and **Outstanding at settlement**. The sensors of 1.0 stay as they are.
- **Notifications:** if Home Assistant redirects to another address, “Send a test message” names the new address
  (only scheme, host and port) instead of just “status 307”. Energietracker still does not follow a redirect.

#### API and data (additive)

- **Endpoints:** `GET|POST /api/feed-in-payouts`, `PATCH|DELETE /api/feed-in-payouts/{id}`,
  `GET /api/meters-overview[?utilities=…]`, `GET /api/utility/{u}/meters/{id}/reading-expectation?from=&to=`,
  `POST /api/utility/{u}/meters/{id}/reading-expectations` (several intervals in one request, read-only); now 210
  routes.
- **Buckets and fields:** bucket `feed_in_payouts.json` (in the backup); temperature day `rad`; climate normal
  `rad_month`, `rad_month_trend` and further `rad_*`, plus `temp_trend*`; contract status of the feed-in `payouts`;
  `/api/summary` with `group_forecast_12m` and `contract.payouts_received`, `payouts_open`, `payouts_open_at_settle`;
  forecast with `pv_model`, `heat_pump_weather`, the notes `pv_no_weather`, `heat_pump_no_weather`,
  `battery_history`, `ev_history`, `ev_months` and the methods `ev_sessions`, `ev_assumed`; workshop
  `replacement.jaz_months`; `/api/health` `data_initialized`; `/api/diagnostics` `php_minimum`, `php_supported`;
  inbox `item_edits`; history `revert`; test message `error: redirect` with `location`.
- **AI (MCP):** `get_overview` with `group_forecast_12m`, `get_forecast` with `priced_by_group`, the feed-in status
  with `payouts_*`, `get_document` with `confirmed` and `origin`; the result `undone` in the access log.
- **Error codes:** `errors.common.tooLong` (with `field`, `max`, `length`), in the backup import `too_long:<field>`,
  `errors.activity.undoChanged`, `errors.mcp.proposal.undone`, `errors.readingCheck.tooMany` and
  `errors.readingCheck.tooManyDays` (more than 4,000 intervals or 40,000 days in one request). **Settings:**
  `letters_admin_only` (admins only), `advance_counting` (`pro_rata` | `due_day`) and `advance_due_day` (1 to 31).
- **Without measured consumption:** `projection_missing` in the contract status and `/api/summary`; then
  `projected_end_balance`, `verdict` and `suggested_advance` are `null`. Plus `price_missing` on the tenancy budget and
  `bonus_year1_eur` on the switch decision. ⚠ The `risk` of the tenancy budget is `null` without known costs,
  `year_to_date.value` has up to three decimals.
- **Earlier contracts and the sum of the utility:** `settled_until` in the contract status of an earlier contract
  whose end is covered by a booked bill: its last day, settled with the bill up to that day (`current_balance` and
  `projected_end_balance` 0.00, `verdict` `balanced`), likewise in `get_contracts` of the AI. On the billing years of
  the whole utility (`GET /api/utility/{u}/billing-periods`) `periods[].member_as_of`: per meter the last day its
  target counts (`null`: nothing counted).
- **AI with too few readings yet:** `balance_today` has the new meaning `meaning: too_few_readings` (basis
  `assumed`) as long as the contract status carries `projection_missing`, in `get_contracts` and `get_overview`.
- **Input and rights:** `detail` on error answers that name a field, `effect` per finding in `GET /api/diagnostics`
  `data_issues`, `announced_tight` in the facts of the special termination finding; a new installation stores its
  identifier `instance.json` at the first start.

### Changed

#### Figures that change (examples old → new, invented households)

- **Feed-in balance by the sun:** up to v3.12 the days between the last reading and today were missing, and the mean
  of the months read applied to every remaining month. If the last reading is from the end of May, in November the
  sun from June until today now counts too; after a long summer without a reading “Expected at billing” rises
  clearly. In the demo and the showcase the feed-in balance changes accordingly.
- **Expected costs in the annual report with a group contract,** also wrong in v3.12.0 and earlier: **in the
  showcase the heat pump (peak and off-peak behind the main meter) was missing altogether,** its costs are now
  included. For the sample household “Own house with gas, oil or pellets” the standing charge of its peak/off-peak
  group is added.
- **Expected costs in the annual report with a sub-meter billed under its own contract** (without a group), also
  wrong in v3.12.0 and earlier: **its money was missing,** because the meter in front deducts it. It now counts on the
  days of its contract; after a contract ends without renewal, the meter in front bills everything again. The sample
  households have no such sub-meter, their figures stay.
- **Forecast of a peak/off-peak group:** the quantity was the median of the sum, the energy cost a blended price from
  twelve months. **Now it is peak + off-peak per month, each register at its own price;** the unit price of the group
  is the mix of the month. In the sample households the quantity changes by tenths of a kWh and the amount by cents;
  if the share of peak and off-peak shifts over the year, by clearly more.
- **Meters with consumption per period on a reference date** (known limit of v3.12.0): **a period counts from its
  last day;** one that only ends afterwards does not count, as with meter readings since v3.12.0. This affects
  balance, annual report, tenancy budget, overview and forecast for an earlier day. Heat January 100, February 200,
  March 300 kWh and so on, entered up to June: as of 29 April 2,100 → 600 kWh, on 30 April 1,000 kWh. **Today
  something only changes if the current month is already entered:** it counts from its last day.
- **Replacing the heating in the workshop** (known limit of v3.12.0): **the performance factor is spread over the
  months by the weather,** lower in winter, higher in summer. The seasonal performance factor stays your input,
  the electricity over the year stays the same, only the months shift. Flow temperature after the part-load
  points of DIN EN 14825 (medium temperature, 52 °C at −7 °C to 30 °C at +12 °C); if a heat meter in the household
  measures a heat pump, its measured performance factor per month applies. Without a climate normal it stays the
  same all year ([What if](docs/en/anleitungen/was-waere-wenn.md)).
- **Feed-in forecast lower after a new battery, wall box forecast higher in winter** while its winter has not been
  measured. Sample households and demo unchanged.
- **Final reading on the last day of a contract:** “Balance on ‹reading›” now counts that day, standing charge and
  advance payment, as the final bill in the billing year does; until now the card ended the day before. €90 a month,
  contract until 15 July, final reading on 15 July: advance payments €580.65 → €583.55 (15 instead of 14 days of
  July). Likewise a reading on the last day of the billing year, as long as the card shows that year. Sample
  households and demo unchanged.
- **Sample data with radiation:** all sample households and the showcase carry the daily radiation; the PV of the
  sample household “Own house with heat pump and solar” follows it. Its annual figures (generation, feed-in, battery)
  and the examples of the [flexibility](docs/en/anleitungen/flexibilitaet.md) guide change slightly.
- ⚠ **Cancellation deadlines** for a contract ending on the last day of a month move 1 to 3 days later (reminder,
  “To do”, calendar, letter, Home Assistant). In the sample household “Own house with gas, oil or pellets” the gas
  deadline is now 31 May 2026 instead of 30 May 2026.
- ⚠ **Advance payment in a partial month:** moving in on 10 April with €62 advance payment: billing year €291.40
  instead of €278.38. Contract with €90 until 14 July without a successor: billing year and “Check bill” €580.65
  instead of €558.36.
- ⚠ **Final reading on the last day of a contract** without an entered final bill (€90, contract until 15 July):
  billing year €583.55 instead of €559.67, with a full payment on the 15th (new in 3.13.0) €630.00
  (corrected in 3.14.0).
- ⚠ **Meter group, members read on different days:** the billing year ends earlier and shows the card's balance
  (example €351.65 instead of €360.59). With different prices for peak and off-peak, the card's “Balance on …”
  changes by cents too.
- ⚠ **Estimated reading at the end:** the billing year ends at the last real reading (example €20.30 instead of
  €21.59).
- ⚠ **Garden meter read later than the main meter:** balance card and annual report show the amount of the billing
  year (example −€162.08 instead of −€167.15). In the showcase the water balance changes by cents this way, as long
  as the garden is read after the main meter.
- ⚠ **The same cent:** “Earlier contracts” and the standing charge in “Check bill” and in the billing year change by up
  to 3 cents (showcase, electricity standing charge: €150.00 instead of €149.99).
- ⚠ **Tenancy:** annual report and budget count an ended month covered only in part by readings from its measured
  days. In the sample household “I rent my home” the report of the year before changes (water by a few euros).
- ⚠ **Metering charge:** a bill covering exactly one year (a leap year too, anniversary to anniversary) is no longer
  converted to 365 days; quantity and amount follow the same rule.
- ⚠ **CO₂ split in part of a year:** stage, share and amount change if the meter also has readings before moving in or
  after moving out; the key figure per m² under CO₂ costs works the same way.
- ⚠ **Price missing the other way round:** if prices per reading carry all months, or a group contract only has prices
  per register (peak/off-peak), contract and billing year no longer carry `price_missing`; the card shows a balance
  instead of the note.
- ⚠ **Price per reading without a unit price in the contract:** billing year, “Check bill” and the AI use the price at
  the reading like the balance card (example electricity, 1,458 kWh at 27.90 ct, standing charge €7, advance €49: a
  €70.76 back payment instead of a €336.00 credit). Water without a drinking water price: months and balance card
  count the drinking water at the price at the reading.
- ⚠ **Handover a few days after the contract end:** the billing year ends on the last day of the contract (example 201
  instead of 206 days, 1,809 instead of 1,854 kWh); the money stays. New and additive: `contract_end` on such billing
  years.
- ⚠ **Final reading on the last day of the contract:** “Balance today” of an ended contract (“Earlier contracts”, AI)
  drops by the estimated day it used to add.
- ⚠ **AI interface:** balances and costs from assumed prices are `assumed` instead of `measured` or `entered`, a small
  estimated remainder makes a total estimated, the measured PV amounts in the scenario are `entered`.
  `get_consumption` with `billing_period` ends at the last real reading. The amounts stay.
- ⚠ **Earlier contracts with a later first reading:** contract from 1 January 2023, first reading 1 July 2023:
  −€105.00 instead of −€459.00. In the sample households two earlier contracts without a booked bill thus turn into a
  small back payment (for example electricity −€335.41 becomes +€70.09). After a booked bill the balance counts from
  the day after, without its result (next line).
- ⚠ **Earlier contracts with a booked bill:** if it covers the end of the contract, the contract stands at **€0.00**,
  “billed with the bill up to …”; “Earlier contracts” then shows consumed and paid as empty, the AI only this one
  balance. In the sample households seven contracts thus stand at €0.00 (for example gas until 30 June 2024
  −€2,508.29, electricity −€660.76, −€602.25 and −€426.29). If the bill covers only part, the rest after it stays open.
- ⚠ **Sum of a utility in the AI:** a billing year of the whole utility in which a target ends spread at the contract
  end is called `distributed` instead of `measured`; the sum over the billing years carries `parts`. The amounts stay.
- ⚠ **Sum of a utility with a meter group or an ended contract:** quantity and balance are the sum of the targets
  (example: balance of group and own meter together €260.99; a contract until 17 August with handover on 23 August:
  1,603 instead of 1,638 kWh).
- ⚠ **Year to date:** exact to three decimals, up to 0.1 per month different.

#### Input

- **Maximum lengths for free text, one list for every path** (known limit of v3.12.0): names 120 characters
  (provider 160), reminder titles 300, notes 2,000 (history and inbox 500), numbers 64; the list is in the
  [data model](docs/en/referenz/datenmodell.md) reference. Too long is an error with field and limit, through the
  API, in the CSV import (the line, also in a dry run), in the backup import and for the AI. **Nothing is cut any
  more:** bills, tenancies, periods, the note in the inbox, tank levels, baseline events and contract numbers were cut
  silently so far. Only a file name above 120 characters is still shortened, before its extension (under “Fixed”).
- A period note may now be 2,000 characters long (so far silently 500), and so may a reading note in the capture (so
  far 200 at the field). A note from the AI to `propose_reading` stays at 200: the summary you confirm does not show
  it.
- `POST /api/activity/{id}/undo` undoes AI changes with a way back (`200`, so far `409`); new is `409`
  `errors.activity.undoChanged`. `PATCH /api/inbox/{id}` takes `item_edits`.
- New and additive: `/api/health` `data_issues {count, kinds}`, `GET /api/diagnostics` `data_issues` (list), backup
  problem kinds `text:<field>`, `reference:<field>`, `duplicate_id`, error code `errors.common.numberOutOfRange`. The
  API reference now lists every problem kind. A field that an older version stored in a form rejected today is
  returned by the API as `null` (the file keeps the value).
- ⚠ A meter reading, initial reading or ingest value above 10¹² answers `errors.common.numberOutOfRange` (so far
  `errors.reading.counterInvalid`); `counterInvalid` stays for text, a comma and negative values.
- ⚠ A price change whose letter is dated exactly one calendar month (special contract) or 42 days (basic supply)
  before the change no longer counts as announced in time but as tight (`announced_tight: true` in the finding,
  `announced_late` stays `false`).

#### Interface and texts

- **Terms** (known limit of v3.12.0): the heating limit has the glossary name everywhere in French, Italian, Spanish,
  Portuguese and Dutch; the setting under Household › Utilities is “Heating limit” (so far “HDD base temperature”),
  in German “Heizgrenze”. “Snapshot” is “istantanea” and “momentopname” throughout Italian and Dutch, the AI task
  “Annual report” in English as in the menu.
- **Connections for members** (known limit of v3.12.0): the token buttons for Home Assistant and the fields for evcc
  and home network security are for admins only; members read who sets them up. For text recognition, document
  reading and notifications both apply: the interface locks the fields, the server rejects changes by members (under
  “Security”).
- **Household › Meters “All”** loads with one request instead of up to 18.
- **Filter buttons** have the shape of tabs (one shape in sub-menus).
- **Next due date:** on the day of a due date (advance payment with due dates, or full payment) the balance card
  already names the following one, because “Balance today” counts that day’s payment; so do the API field
  `next_advance_dates` and the “advance payment too high” check for the letter.

#### Operation and docs

- **`/api/health` with a fresh data directory:** additive `data_initialized: false`, and `schema_version` names the
  schema the first call creates (so far “?”).
- **Home Assistant guide:** the attributes in step 5, the way through the Supervisor and the webhook template with
  `notify.notify` are now tested in a running Home Assistant; the permissions in `/share` remain untested.
- **AI assistant guide:** the Open WebUI entry is imported as a file. If you set up Open WebUI through
  `TOOL_SERVER_CONNECTIONS`, each entry needs `"config":{"enable":true}`.
- **Integration from the default list of the Marketplace (formerly HACS):** install it by searching for
  “Energietracker” in the Marketplace (Home Assistant 2026.11 or later, without a connection to GitHub). With Home
  Assistant 2026.3 to 2026.10 the way is called HACS, likewise through the search
  ([Home Assistant](docs/en/anleitungen/home-assistant.md#integration-from-the-marketplace-formerly-hacs-v3120)).

### Fixed

- **The check at entry knows the season** ([#65]). For gas, district heating, heat and the electricity of a heat
  pump, “Typo?” in the “+ Reading” dialog and on the “Meter readings” page compares the amount since the previous
  reading with an **expectation by the weather**: the heating model with the temperatures of those days, otherwise
  the same days in earlier years, otherwise intervals with at least as much heating weather. Up to v3.12 it compared
  with the median of the last ten intervals and asked at every start of the heating season. If the days are colder
  than anything so far (such as the first heating week after the first summer), it only asks “Missing decimal
  separator?”. The note names the expectation (“the weather suggests about …”). Without temperatures and for other
  utilities the previous rule applies. **The same expectation applies to a reading proposed by an AI**
  (`propose_reading`, readings from a document, taking over a proposal) **and to the preview of a CSV import,** which
  fetches it for all lines in one request.
- **Buttons on top of input fields** ([#64]): in the notifications to Home Assistant, “Delete” at the token and
  “Generate new ID” at the webhook covered the field. Buttons for a field now sit below it; a test checks every page
  of Settings, Household and Connections at three widths.
- **Tile bars follow the billing year** ([#64]): in billing-year mode the small bars show the months of the period
  (for example from September), future months empty, with the line of the same months a year earlier. Up to now they
  stayed on the last twelve months. Water now follows its billing year like its figures.
- **Apache: `…/api/…` returned 404,** although the guide promised it, for example `…/api/ingest` for Home Assistant.
  The bundled `.htaccess` now rewrites the path, large imports included.
- **Register after a month without consumption:** the monthly row named the general unit price of the group
  contract, so the off-peak register’s forecast used the peak price.
- **Faster print view, overview and agenda:** the contract status read all readings again for every contract. With
  ten years of daily values the print view of the annual report takes 1.4 instead of 3.1 s, the overview 1.1 instead
  of 2.3 s ([measurement](docs/en/entwicklung/messung-grosse-daten.md#v3130-print-view-and-tank-ledger)).
- **Tank ledger with less memory:** heating oil and pellets compute their daily series once per request; overview,
  recommendations and annual report take only the days they need. The values are the same.
- **The workshop recalculates after the daily weather sync** (known limit of v3.12.0), so the same day shows the
  same figure.
- **Checks across the turn of the year** (known limit of v3.12.0): the check of the public demo and the interface
  tests derive their expectations from the state of the sample data and stay green in January and on New Year’s
  night. **Unlike announced,** not through sample data that keeps up.
- **Levels in the docs:** “Views” and “What can I do at which level?” match the code; a test checks every row.
- **Importing a backup:** every finding the import reports has a text in all languages. Until now the dialog showed
  the technical key for about twenty kinds; a test requires a text for every kind.
- **Page names in the docs:** “Views” names the settings pages as the app does (for example “Access and security”
  instead of “Access”); a test checks every name against the interface.

#### Calculation

- **Advance payment in a partial month:** if a contract starts or ends during a month (moving in, contract end without
  a successor), the billing year, “Check bill”, the tile “Advance payments” and the rest of the month in the workshop
  cut the already pro rata advance payment a second time by the days of the calendar month. The monthly row now names
  the contract's days (`contract_from`, `contract_until`) and every view splits by them; the standing charge too.
- **The billing year ends like the balance card:** at the last real reading, for a meter group at the earliest last
  reading of its members. Until now standing charge and advance payments of a group ran to the latest reading, and a
  reading entered as estimated after the last real one counted in the measured volume. With peak and off-peak at
  different prices the card counts the volume per register.
- **Final reading on the last day of a contract:** the billing year counts that day too, also without an entered final
  bill, as the balance card and the final bill do.
- **Garden meter and own wastewater meter:** the monthly row counts their volume only for the days the main meter has
  measured, as “Check bill” does. A garden meter read later used to deduct its whole monthly volume.
- **The same cent:** “Earlier contracts” calculate the balance from the rounded amounts like the balance card and the
  billing year; “Check bill” and the billing year round the standing charge once over all days like the card. A rest
  remains for the energy charge (Known limits).
- **Annual report with a tenancy:** a closed year is calculated with the readings of the day of the report. A month
  covered by the readings only in part (reading on 31 December, moving in or out during the month) counts its measured
  days as measured instead of taking that month of the year before.
- **Contract without a unit price:** costs no longer show an amount (so far €0 or just the standing charge) but
  **“Price missing”** with the way to the contract, on the start view of the utility and in the overview (tile,
  “Will I get money back?”). This also holds for the months before a unit price entered later. The API marks such
  months, totals, groups, the forecast and the current contract with `price_missing` (additional, the figures stay).
  A price per reading still counts as a price.
- **Price per reading everywhere:** if a contract has no unit price on a day, billing year, “Check bill” and the AI
  now also use the price at the reading, like the months and the balance card; for water the months do so for the
  drinking water too. So far billing year and “Check bill” then only counted the standing charge and the advance
  payments and so showed a credit that does not exist. A section between two readings takes the price of its first
  reading, otherwise that of its last ([prices](docs/en/verstehen/00-overview.md)).
- **Annual report:** the appendix “Billing years” shows “Price missing” instead of costs and balance when a contract has
  no unit price.
- **Contract end without a successor:** if the last reading is a few days after the end (handover after moving out),
  the billing year ends on the last day of the contract like the balance card and the final bill. The AI names a
  reading day only where a reading is the closing reading.
- **“Balance today” of an ended contract** with a final reading on its last day no longer adds an estimated day.
- **An ended contract** no longer names next advance payment dates.
- **Sum of a whole utility:** the billing year of a utility (overview, appendix of the annual report, CSV, AI
  interface) is the sum of its targets. A meter group with a group contract ends at the earliest last reading of its
  registers, every other meter at its last reading, the last contract on its last day. So far the utility counted all
  meters up to the latest reading: the standing charge and advance payments of a group ran further than its quantity,
  and next to the empty main meter the quantity after the contract end was counted.
- **Card of an ended contract:** “… months · … kWh” names the quantity up to the last day of the contract like the
  billing year, not up to the handover.
- **Earlier contracts:** if a contract starts before the first reading, its balance counts from that reading like its
  billing years. So far the standing charge and advance payments of the months before counted against a consumption
  of zero, a credit that does not exist.
- **Earlier contracts after a booked bill:** an ended contract counts its balance like a current one **from the day
  after its last booked bill**, without the booked results. If a booked bill covers the end of the contract, it stands
  at **€0.00** with “billed with the bill up to …” (Earlier contracts, AI, `settled_until`); if it covers only part, the
  rest after it stays open. An annual bill across a tariff change with the same supplier also settles the contract
  before, a bill of another supplier never does. The difference between bill and app shows under “Check bill”. So far
  the balance added the result of every bill reaching into the time from the first reading in full: after a final
  bill that also bills the days before, a remainder was left, after a partial bill its period counted twice.
- **Forecast of a register in a group contract:** if the group contract has no unit price for a register, its
  forecast months carry the group contract and **“Price missing”** (`price_missing`, also `forecast_12m` in
  `/api/summary`). So far the forecast of the register named €0.00 costs.
- **Only the initial reading in `/api/summary`:** `contract.balance` is `null` (Home Assistant: unknown) while there
  are not enough readings yet, as on the balance card. So far it showed the standing charge minus advance payments as
  a credit.
- **New contract with only the initial reading:** without measured consumption the app names no expected credit and
  suggests no advance payment of €0. The balance card and the overview say “Not enough readings yet”, the annual
  report “no amount yet” instead of “No advance payments”. An ended contract entirely before the first reading no
  longer names a balance.
- **Annual report without a price:** if a contract has no unit price, the report promises no credit and names no
  energy costs for this utility but “Price missing”, also in “At a glance”. A tenancy without prices names no credit
  of the whole prepayment (tenancy view, overview, report).
- **Forecast of a peak/off-peak group:** a register read earlier still forecasts up to the last month of the group. So
  far it was missing there and the group lay below peak plus off-peak.
- **Switch decision:** a dated bonus on an offer counts in the first year when its day lies in it, like the same
  amount as a sign-up bonus.
- **Year to date** (`/api/summary`, AI): the sum of the unrounded daily amounts, not of the rounded months.

#### Deadlines and rights

- **Cancellation deadline:** if a contract ends on the last day of a month, the last day to cancel is now the last day
  of a month (end 30 June, one month's notice: by 31 May). Before, the app named the day with the same number, 1 to 3
  days too early, and already called the deadline missed on those days. The calculation runs forwards under §§ 187,
  188 BGB ([legal basis](docs/en/referenz/rechtsgrundlagen.md)); this also applies to the nine months for district
  heating.
- **District heating after the extension:** the day by which the five-year extension must be cancelled is back under
  “To do”, in the calendar and in the reminder; the reminder names the end of the extension.
- **Cancellation letter in basic supply:** the date always stays a gap, as announced; the two weeks run from the day
  the letter arrives. If only the notice period is missing, the dialog no longer says “neither an end nor a notice
  period”.
- **Metering charge:** a bill covering exactly one year (a leap year too) is no longer converted to 365 days, and the
  annual consumption from readings comes from the unrounded daily amounts; exactly at a limit such as 6,000 kWh it
  stays in the lower group. Bill and readings put the same year into the same group.
- **CO₂ split with self-contained heating in part of a year:** emissions and costs only count on the days of the
  tenancy, like the shortened limits. Before, a whole year's emissions stood against the limits of part of a year.
- **API reference `contract-status`:** renewed contracts and all cancellation bases as the app has them.
- **Notice of a price change counted like the cancellation deadline:** the period (one month for a special contract,
  six weeks in basic supply) starts on the day after the letter and must have run out by the last day of the old price
  (change on 1 March: in time up to 31 January or 17 January). A letter exactly one calendar month or 42 days ahead
  counted as in time so far; now it is **“tight, please check”**, with the note that receipt is what counts (in basic
  supply the public announcement). Only after that does the app say “too late”. “Your rights”, “To do” and the inbox
  show the same; the letter for the special termination claims nothing about it.

#### Input

- **One rule per kind of value** for every write path, the backup import and reading stored data: numbers with
  limits, days, IDs, references to a meter or a group and truth values. **Truth values** understand yes/no,
  true/false, 1/0 and on/off,
  empty means no, anything else is `400`; so far some paths read a way of saying “no” as yes, for example when loading
  the sample data, for the dry run in the address and for the reduction of the CO₂ refund.
- **Rejected means: nothing written.** A rejected Home Assistant reading with a timestamp still wrote quarter-hour
  values, a rejected merge created an empty group, and an unknown receipt on a reading, bill or tenancy statement left
  traces.
- **Backup import with the same rules:** readings on unknown meters or meters of another utility, duplicate IDs,
  unusable prices, names as lists and oversized numbers are reported with pot, row and field, and nothing is imported.
- **Values from older versions no longer bring anything down:** a stored value the app rejects today stays in the
  file; the app calculates without it (a record without a usable day, reading or start stays out of the calculation,
  any other field counts as not entered, a setting as its default) instead of breaking a page with `500`.
  `/api/health` reports the findings as `data_issues`, the diagnostics page lists them.
- **Tank, deliveries, recommendations:** size, stock and price of the initial stock are checked when changed too; a
  delivery with a negative amount and “hide until” without a day are rejected.
- A list or an object inside an entry gave `500` instead of `400`; a `PATCH` with an empty meter detached a contract
  from its meter.
- **CSV round trip of readings:** “billing only”, “reported on” and “verified” now come along; so far a billing-only
  reading counted as a monthly reading again after export and import.
- **Docs on CSV format 1:** new columns are added only at the end, existing ones stay byte for byte. v3.12.0 reads the
  file of 3.13 (without the three flags), 3.13 reads the one of v3.12.0. So far the reference called any change a new
  format.
- **Backups within the same second** get their own names; so far a later one overwrote the first.
- **Data folder with another owner** (for example the image without root on an existing volume): write paths answer
  `503` with a message saying what to do, instead of `500`; reading keeps working, and so does the dry run
  (`?dry_run=1`) of the imports of readings, periods, market prices and backups, which writes nothing. The dry run of
  the time series, the evcc import and the monthly prices on a contract still answers `503`.
- **Numbers as text under the rule of their kind:** prices, amounts, settings and temperatures read “12,5” as 12.5 on
  every write path and in the backup import, now also at the contract price, the signup bonus, temperatures and the
  settings with a fixed range (for example time limits, CO₂ and self-consumption); ambiguous text such as “2.405,5” is
  `400` there. **A meter reading takes no comma on any path** (reading, initial reading, meter swap, ingest, backup), as
  since v2.5.3; the message now names the point as the decimal separator. A comma can be a thousands separator, and a
  reading that is silently off by a factor of 1000 would be worse than a loud `400`.
- **Cleared settings of an older version** (stored as `null`) count as not entered in the diagnostics and the backup
  import; so far importing the own backup failed on them.
- **Stored data and backup import find the same:** the diagnostics and `/api/health` (`data_issues`) also name
  references into nothing to a meter or a group (parent meter and group on a meter, meter or group on a contract, the
  meter of a reading, delivery, period and bill), free text above its maximum length and a due
  day outside 1 to 31, each with its effect. So far nothing reported them, and only importing the own backup failed.
  The import rejects a parent meter or group that does not exist and names every finding of a file, not only the
  first. **The own export imports again unchanged** (checked on every sample household).
- **Error answers name field and limit as values** (`detail`), as the API reference promises; an initial reading above
  10¹² names the limit instead of “a number from 0”.
- **Device number up to 64 characters** like the other numbers: when creating, at a meter swap, in the backup and in
  the diagnostics. So far any length went through.
- **Receipt and inbox as a form:** a receipt or a document for the inbox sent as `multipart/form-data` is accepted; so
  far the answer was “too large”, even for a few bytes. Above PHP's limits both paths follow one rule and name the limit
  that applied (`upload_max_filesize` or `post_max_size`) instead of “only photos and PDF” or a fixed 10 MB. An unknown
  kind (`rechnung` instead of `bill_pdf`) is `400`; so far it silently became `other`.
- **File name in the inbox and on a receipt:** a name above 120 characters is shortened before its extension, and the
  extension stays (`…-page-2.pdf`); so far it was lost. A file name is not input into a field and so not an error.
- **Switch decision and tariff comparison with an older offer:** a stored offer without a label (from old data, a
  backup or by hand) broke both with `500`, also for a group. Now it is named after its tariff, without a tariff name
  “Hypothesis”.
- **Without write access** the summary, “To do” and the calendar keep reading (`200`), even if the identifier of the
  installation was not stored yet; so far these three paths then answered `503`.

#### Interface

- **First start in the browser's language:** the interface sends the browser's language preferences with its first
  requests. Up to v3.12 a French browser got German, Germany and a German weather location on the very first start;
  now “fr-CH” gives French and Switzerland, “de-AT” German and Austria.
- **Preview for a back-filled reading:** below the meter reading the amount **since the previous reading** and **until
  the next reading** is shown, both for the chosen date, in the “+ Reading” dialog and on the “Meter readings” page.
  Before, the dialog compared a back-filled reading with the latest one and showed a negative amount for a correct
  value.
- **Replacing on the same day:** if a reading replaces a stored one of the same day (dialog, “Meter readings” page,
  a line of a CSV import with a different value), the old one no longer counts for the expectation by the weather.
  New and additive: `exclude` in `POST /api/utility/{u}/meters/{id}/reading-expectations`.
- **Focus after a question:** after “Cancel” the focus is back on the button that asked, also in the “+ Reading”
  dialog and on the “Meter readings” page. Keyboard and screen reader users lost their place there.
- **Contrast of badges:** “Shadow”, “Offer”, “Future” and the group of a utility reach 4.5:1 on every surface, in the
  light and the dark theme; a test checks all badges.
- **Buttons of wide tables stay visible:** between 900 and 1280 px the buttons of past contracts were outside the
  frame. The column of actions now stays at the right edge, as do those of oil and pellet deliveries, of the inbox and
  of To do › “Dates”.
- **Evidence check in the inbox and via the AI:** an identifier that starts with a digit (such as “3QXZ0098765432”)
  no longer counts as evidence for a number, also after the word “meter”. A unit or currency right after the number
  (“1,250m³”) stays a number.
- **The search in the settings finds the weather location:** “weather location”, as the setup calls it, and
  “location” from the heading of the card under Connections › Weather data find place name, latitude, longitude and
  the weather switch, in all seven languages. Up to v3.12 the search found the place only as “place name”.
- **Earlier names stay search words:** searching for the heating limit under its old name “HDD base temperature” finds
  it, likewise in the other languages.

#### AI interface

- **The basis follows the weakest input:** a balance, annual costs or a billing year from assumed prices (the contract
  continues without an entry, the price guarantee is over) is no longer called “measured”. A total over several
  meters is called estimated as soon as one meter spreads the month at an estimated reading. Rows with money name its
  basis (`money_basis`); a contract without a unit price gives no amount but `price_missing`.
- Every answer matches its output schema, also an empty sub-object (`run_scenario` for heating oil, pellets and
  feed-in).
- `reading_on` of a billing year only names a day on which a reading lies; otherwise `end_distributed` is set.
- The balance at billing in `run_scenario` is spelled out (`meaning`, `text`) like every balance.
- Protocol version 2025-03-26 accepts JSON-RPC batches, as it requires (up to 20 messages).
- `client_ref` of a reading taken over is exactly the proposal's ID.
- The sentence for a balance without a unit price no longer names an amount. It said “… is only the advance
  payments” even when the standing charge and months with a price were in it.
- **Not enough readings yet:** `balance_today` names no credit but “not enough readings yet” (`meaning:
  too_few_readings`, basis `assumed`), in `get_contracts` and `get_overview`.
- **Billing year of the whole utility:** the basis comes from the targets. If a target ends before its next reading
  (spread at the contract end), the row is distributed, not measured. The sum over the rows carries `parts` and is
  never stronger than its weakest row.
- **Earlier contracts:** a settled contract only names “Settled: billed with the bill up to …”, no second balance at
  the last reading. If “balance today” counts a payment after the last reading, it names that payment’s day.
- **Forecast of a register in a group contract** (`get_forecast`): costs at the unit price of the register, without one
  `price_missing`, instead of `no_contract`; `priced_by_group` still names the group with standing charge and advance.

### Security

- **Hardening of roles:** every setting is assigned to a role; the settings for text recognition, document reading,
  the Home Assistant notification and the storage for receipts are changed by admins only.
- **Hardening of the AI interface:** without sharing identifiers it replaces known numbers also when written
  differently, and names and titles get the same second check as notes.

### Known limits

- **Heat pump by the weather, PV forecast, grid import after a new battery and the meter in front of a new wall box**
  are built and not switched on (under “Added”). So the workshop still has no examples for winter and room
  temperature for the heat pump’s electricity, and PV there uses the last measured year.
- **The heating model is linear:** in a very cold winter a heat pump’s performance factor drops and a heating rod
  kicks in; the calculation would then come out rather low. A curved model is planned with [#38] for v3.14.
- **Consumption between two readings** is still spread evenly over the days, PV included; by the weather it is
  planned for v3.14. **Annual readings only** give no heating model; the forecast then follows the seasonal profile
  and says so.
- **A battery’s installation** is the installation date on its meter, without one the day it was created. When adding
  meters for an older battery, enter its installation date there; the note names the date the app uses.
- **Wall box in a cascade:** a wall box on the front meter (heat pump in front, household behind) counts as part of
  the household. The app reads this from the roles; there is no field of its own for it.
- **Feed-in balance and feed-in forecast** can differ in level in the year after a new battery: the balance does not
  know the adjustment by the charging. If a wall box charges from the sun at midday, that still shows as feed-in in
  the months before.
- **Radiation:** days you add by CSV inside a period already fetched get no radiation. The trend of the normal is a
  straight line; if the development reverses, it is too high for some years.
- **Payouts:** the inbox does not yet recognise a credit from the grid operator as a payout; you record it at the
  balance card.
- **Check at entry:** in a week colder than anything so far (such as the first heating start of a new meter) it only
  asks “Missing decimal separator?”; a small typo slips through there. **It only gets stricter in mild weeks once a
  heating model holds.** With daily readings (Home Assistant) it asks a little later than before. **The preview of
  a CSV import** compares with the stored readings, not with earlier lines of the same file: the first import into an
  empty meter and files with more than 4,000 intervals are checked by the previous rule.
- **Counting advance payments:** one due day applies to all contracts; an advance payment with due dates keeps
  counting on its own dates. **The app repeats entered dates every year** (many suppliers plan 11 advance payments a
  year). Anyone who moved in during the year and keeps paying in the same rhythm enters the dates of the next year.
- **Undo:** changes made by the AI in v3.12 have no way back. Only the latest state can be undone; if a record
  touched has changed since, it is up to you. The message for texts that are too long names the field by its
  technical name (“notes”).
- **Very long histories:** with daily values over about 75 years, overview, agenda, annual report and calendar still
  need more than 128 MB of memory (rework planned for v3.14).
- **Periods and readings at the end of a month:** on the last day of a month a meter with consumption per period
  already counts the month, a meter with readings only with the reading on the 1st.
- **Home Assistant:** the permissions in `/share` are untested; Energietracker does not follow a redirect.
- **Sub-meter under its own contract without a forecast:** if it has no valid forecast yet, the meter in front still
  deducts it, and its money is still missing from the expected costs of the annual report.
- **Energy charge to the cent:** “Check bill” and the billing year round the energy charge per section like a line of
  the bill, the monthly rows and with them balance card and annual report per month. If a price change or a reading
  splits a month, both can differ by 1 to 2 cents.
- **Estimated reading at a period boundary:** if a reading entered as estimated lies exactly on the end of a billing
  period and a real reading follows later, the estimate splits the volume between the two periods.
- **Monthly row of a meter group:** a month in which one member has not been read yet shows only the other members in
  the monthly table, without a mark.
- **Unusable stored data:** a contract, meter, tenancy or bill without a usable required field (start, devices,
  period) is missing from calculation and list; the diagnostics page names it with its ID, and changing or deleting
  works through the API or a corrected backup. Readings, periods and deliveries stay visible in their lists.
- **Price missing:** if the unit price starts only a few days after the contract, the whole first month says “Price
  missing”.
- **Peak/off-peak group without a valid forecast of one register:** the group then calculates itself; a month in which
  the register is still missing and that exists only once counts with the value without it. The forecast of the group
  gives no warning then.
- **Balance at the end of a contract:** as long as a contract falls into the running billing year, it calculates its
  balance over that year, also after its end. Once it no longer falls into it (for example in the next billing year),
  it calculates as an earlier contract without a booked bill over its whole term from the first reading. The balance
  can then jump without any new data. One rule for all phases will follow.
- **Bill check before the first reading:** if a bill starts before the first reading, the app counts the standing
  charge from the start of the bill, the advance payments only from the month of the first reading.
- **References into nothing:** a payout on a deleted meter, a bill on a deleted contract, a tenancy with an unknown
  meter, advance payment dates before the start and a meter as its own parent meter. The write paths reject them, but
  the first two arise when the meter or the contract is deleted, all five also through a backup. The backup import and
  the stored data do not report them yet. Such a payout is missing from the balance card, and such a bill can only be
  saved in the form again once you choose another contract or none.
- **Duplicate ID in the stored data:** if two records of a pot carry the same ID, the stored data does not report it;
  only importing the own export fails. This arises only from editing the files by hand.
- **Electricity balance since the start of the year** (`strom_saldo_ytd`, electricity balance card) adds up rounded
  monthly costs and can differ from the sum of the days by 1 cent.

**v3.14.0 comes out when it is ready.** Focus: long histories and moving in from other apps, consumption between two
readings by the weather and the curved heating model ([#38]). The heat pump by the weather and the PV forecast go
back on the test bench.

### Migration

None. Schema stays 1.8.0, backup format 3.0. New is the bucket `feed_in_payouts.json` (in the backup; the sample
households bring it empty), all new fields are optional. On the first weather sync after the update the app fetches
the radiation once from the first reading and completes the climate normal; the heating degree days stay unchanged.
Backups without radiation import fine, backups with texts that are too long only after correcting them.

### Tests

- **Second messy test household:** `EdgeHouseholdTest` with the generator under `tests/fixtures/edge-household/`
  (physics of its own, `--check`): contracts that do not run smoothly (moving in and out during a month, peak/off-peak
  meter group read on different days, advance payments with due dates, a unit price only later and a price per
  reading, garden meter, a tenancy until moving out, a leap year), view against view with a calculation by hand per
  case. It also runs in the AI tests for all households.
- **Test household:** `HeatPumpHouseholdTest` with the generator under `tests/fixtures/heatpump-household/` (physics
  of its own, the truth kept separate, fixture up to date with `--check`) and the back-calculation
  `tools/rueckrechnung.php` (in advance and with actual weather, balance after 3, 6 and 9 months, against the
  previous way and a naive forecast). The thresholds are in `schwellen.json`.
- **Sun:** `RadiationDataTest`, `PvWeatherForecastTest`, `ScenarioPvNormalTest`. **Heat pump:** `UtilityWeatherTest`,
  `HeatPumpWeatherTest`, `TemperatureTrendTest`, `ScenarioHeatPumpJazTest` (curve of the standard, year equal to the
  input). **Contract:** `HtNtGroupForecastTest` (by hand: group = peak + off-peak, group minus registers = standing
  charge), `FeedInPayoutServiceTest`, `McpGroupForecastTest`, `McpFeedInPayoutTest`. **Battery and wall box:**
  `DeviceArrivalTest`.
- **Check at entry:** `ReadingExpectationTest` with the pattern from [#65] (weekly by hand, a summer without heating,
  the first heating weeks), `ReadingExpectationEndpointTest`, `ReadingExpectationBatchTest` (the batch request equals
  the single one), `ReadingExpectationsEndpointTest`, `McpReadingWeatherTest` and one shared probe for PHP and
  JavaScript. **Annual report:** `ReportSubmeterOwnContractTest` (equally expensive with and without the sub-meter’s
  contract when it bills at the same price without a standing charge).
- **Input:** `TextLimitsTest`, `TextLimitsEndpointTest`, `McpTextLimitsTest`, `InboxListItemsTest`,
  `McpListItemsTest`, `McpUndoTest`, `McpUndoEndpointTest`. **Calculation:** `TankSeriesTest`, `LastMeasuredOnceTest`,
  `StichtagPeriodsTest`, `CatalogStyleTest::testTermbaseFollowsTheGermanTerm`.
- **Interface and operation:** `LetterSettingsAccessTest`, `MetersOverviewEndpointTest`, `FirstStartHealthCheckTest`,
  `WebrootRulesTest`, `PhpMinimumVersionTest`, `HomeAssistantNotifyTest`, `BackupProblemCatalogTest`,
  `ViewsPageNamesDocsTest`, `HomeAssistantRedirectDocsTest`; Node suites `levels`, `sichtung-layout` (no
  button cuts a field), `chart`, `plausibility`, `mcp-snippet`, `outbound-admin`, `inbox`.
- **Old against new:** every change to forecast, balance or workshop compares the outputs for all sample households
  and the messy test household with the state before; outside its building block they are byte-identical.
- **Time travel as a workflow of its own,** weekly and on demand, on three dates with the clock moved.
- **Test farm** (`tools/farm`): Apache with `.htaccess` (PHP 8.4 and 8.5), a reverse proxy with HTTPS and proxy
  sign-in, the update from the last release, the YAML templates of the docs, Home Assistant OS as a VM with the app
  and integration 1.1.0.
- **Old counter-probes brought up to date:** every maintained collection since v2.8.0 ran against today’s code. Where
  a later release had moved a spot, the probe now checks the same rule at its new place; probes for rules a release
  changed on purpose are retired with a reference. New tests for rules that had no effective check so far:
  `AssigneeTest` (a former person in the log and on a completed reminder), `PdfWriterTest` (the traffic light in the
  PDF is never colour alone), `PvSemanticsTest` (avoided CO₂ from generation only), `BillingWindowTest` (a payment
  before the balance start), `TankModelTest` (a tank in a summer window), `ReportModelServiceTest` (anomalies from the
  report year only, a zero advance on a fixed day), `ShortRestPeriodsTest`, `InboxMarksTest`,
  `ContainerHardeningTest`, `SupportHintSettingTest`; Node suites `lists` (bill check without a completed period) and
  `browser-render` (six places in the interface).
- **Back-calculation:** `tools/rueckrechnung.php` now calculates with actual weather without the trend fields of the
  climate normal. For the test household the results stay the same (`HeatPumpHouseholdTest`).
- **Calculation rechecked:** `UtilityBillingYearSumTest` (sum of a utility equals the sum of its targets),
  `EarlierContractBeforeFirstReadingTest`, `FirstReadingOnlyTest`, `HtNtGroupEarlierReadTest`,
  `ReportPriceMissingTest`, `SummaryYearToDateTest`, `TariffSwitchDatedBonusTest`, `McpNoPriceSentenceTest`.
- **Input and rights rechecked:** `DecimalCommaEveryPathTest` (every notation on every path), `BackupRoundTripTest`
  (the own export of every sample household and of both test households imports again), `DataIssuesImportParityTest`,
  `BackupImportRulesTest`, `InputAnswersEndpointTest`, `InputRulesDocsTest`, `InstanceIdWithoutWriteAccessTest`,
  `PriceAnnouncementDeadlineTest` (boundary days with a leap year and month ends).
- **Tests green on every day:** checks that depended on the fixed sample data and on today's date (misreading on the
  overview, “Check bill” without a period, print view of the annual report, intermediate meter in the showcase, trend of
  the tile) now take their expectation from the state of the data. Time travel is green on all dates.
- **The box grid measures the finished page:** the check waits until the new view stands instead of 250 ms after the
  change. It also makes wide tables wider than their frame, so a missing pinned column is always caught. The browser
  checks grid and views stop when their port is already in use.
- **3,161 test methods (+496).** Every new rule has a counter-probe that breaks it: 892 in 30 files, all red. Those
  from v3.12 stay red except one, which is suspended: an earlier check now catches its case, and the later guard gets
  its own test in 3.14.

### Lessons learned

- **First the threshold, then the model.** For the heat pump the limits were set before any work on the model, and
  whatever does not meet them stays off. Without that rule it would be on now, because it looked clearly better with
  one way of reading.
- **A test bench the app did not invent.** Sample data from the app’s own model only confirm the model. The test
  household calculates with physics of its own and brings winters, a battery and a wall box the app does not know yet
  on the reference date.
- **A thirty-year mean is no longer a normal.** The flat climate normal was systematically off for warmth and sun;
  the trend belongs in the normal.
- **A check needs a comparison with similar weather.** Scaling by the ratio of degree days would have asked wrongly
  again when the heating starts; the comparison only uses intervals with at least as much heating weather.
- **An internal rewrite changes the address the web server measures at.** With `api.php` as the target the limit for
  large imports no longer applied; the target has to keep the route.

[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#40]: https://github.com/Bingerminger/energietracker/issues/40
[#64]: https://github.com/Bingerminger/energietracker/issues/64
[#65]: https://github.com/Bingerminger/energietracker/issues/65

---

## [3.12.0] — 2026-11-10 — Energietracker for your AI

MINOR release without a schema step (stays 1.8.0). The main feature is the **AI interface** (F1037):
Energietracker speaks the Model Context Protocol (MCP), and an AI assistant in the home network asks about
balance, consumption, contracts and deadlines. Alongside come the **HACS integration 1.0.0** (F1038), a **new
interface** ([#59]) and the fix of the **balance of meter groups** ([#58]). API, CSV format 1, backup format 3.0
and the Docker environment only grow additively; where a status code or an address changes, it is listed under
“For existing installations”.

### Summary

- **Your AI asks Energietracker.** Checked with Open WebUI and a local model via Ollama; Claude Code, VS Code,
  Cursor, LM Studio and cloud models are experimental. Every figure comes from the same calculation as the app and
  names its basis. **Off by default, a key of its own, changes only after you confirm them in the app.**
- **Home Assistant without a single line of YAML:** the HACS integration 1.0.0 with sensors of its own.
- **New interface, nothing is lost:** the menu in Everyday and Setup, “To do” gathers everything open,
  “Connections” and “Household” bundle the setup, settings have a search, the overview answers first. **Old
  addresses and bookmarks lead on.**
- **Letters where you look for them:** on the contract, prefilled with sender, addresses and numbers from
  household and contract. Plus a **setup guide** with six ways to work with Energietracker, and the **forecast
  workshop for every utility**, now also for heating oil, pellets and PV (tank, replacing the heating, battery).
- **Calculated more correctly and hardened, some figures change:** balance of meter groups ([#58]), water by the
  day and to the cent, PV feed-in per billing year, a bonus after the contract end; **every input checked by one
  rule**, in the backup import too. Examples old → new under “Changed”. Files holding access secrets are readable
  by the web server only.

### For existing installations

- **PHP 8.3 is now the minimum version** (was 8.2). This only affects running on your own web server; the
  Docker image and the Home Assistant app bring their own PHP (8.5). PHP 8.2 only receives security updates
  until the end of 2026. If you still run PHP 8.2, switch to 8.3 or newer before updating (Synology Web
  Station: a profile with PHP 8.3 or 8.4).
- **Reload open tabs once after the update.** A tab that stays open across the update does not know the new
  addresses. From the next update on, the app reloads itself once in that case.
- **New interface, old ways lead on** ([#59]): “Reminders & tips” is now “To do”; Integrations, Weather data and
  parts of Expert and Access live under “Connections”; meters, people, building and utilities under “Household”;
  settings are ordered by topic. Bookmarks, calendar and Home Assistant lead on through redirects. **`href`** in
  the agenda, `/api/todo`, notes on rights and the inbox names the new address; if an automation compares `href`,
  adjust the comparison. On the iPhone, Costs & contracts is under “More”.
- **AI interface off by default:** nothing changes after the update until an admin switches it on under
  Connections › AI assistants. If you never want it on a server, set `ET_MCP=off`; then it stays closed even with
  the switch.
- **Keys of their own for the AI:** the scopes `mcp` (AI read) and `mcp_write` (AI read and propose) only count
  at `/api/mcp`, `mcp_write` also at `POST /api/inbox`. Existing keys do not count at the AI interface, and an AI
  key counts nowhere else. Even with `ET_AUTH=off` or in proxy mode, `/api/mcp` only accepts an AI key.
- **Confirm in the app only (by default):** `apply_proposal` writes nothing and answers
  `status: awaiting_confirmation`; you confirm under To do › “AI proposals”. If you switch off “Confirm changes in
  the app only”, `apply_proposal` applies by itself, protected only by your program’s prompt. **Without sign-in
  this only protects against the AI interface:** any program in the home network can operate the app and present
  itself as a browser, including an AI with network or shell access of its own. Only sign-in helps against that;
  the page says so when it is off.
- **App in Home Assistant:** an AI program reaches the interface only through an opened port (Configuration →
  Network), not through Ingress. **HACS integration and YAML templates:** if you already use the templates from
  step 5, keep them or remove them so nothing appears twice.
- **File permissions `0600`:** `auth.json`, the key for reading in the cloud and the secret of the Home Assistant
  notifications now belong to the web server user only; the app converts them on the next request. If you back
  up the data directory from the host as another user, you can no longer read these three files (they are not
  part of the app’s backup anyway). **If the container’s UID changes** (for instance rootless on an existing
  volume), the app answers `503` until the folder belongs to the new UID (`chown -R`); see
  [Docker operation](docs/en/betrieb/docker.md) and [Security](docs/en/betrieb/sicherheit.md) § 10.
- **Stricter input, new error codes:** `400` instead of `500` for a wrong type, `400` for broken JSON and for a
  date outside 1900 to 2100, `404` instead of `200` when deleting an unknown meter or temperature day (list under
  “Changed”). A reading already stored outside the range stays out of the calculation with a notice. **True/false
  values follow one rule everywhere** (yes/no, true/false, 1/0, on/off; `null` and empty mean no, nonsense is
  `400`), **numbers have sensible limits**. **A backup with values that the write routes reject is no longer
  imported**; the message names pot, row and field.
- **Only admins** now change (with sign-in) the default language, country, currency and time zone, the note
  about new versions, the location and the weather sync. Members get `403` and still choose their own language.
- **Some figures change** (examples under “Changed”): balance of meter groups, water, PV feed-in, the started
  month, a bonus after the contract end, CO₂ costs in the year of moving in or out and “Year 2 on” in the switch
  decision. **A balance under €5 is now called “additional payment” or “credit”** instead of “balanced”;
  `verdict` in the API stays as it is.
- **Details for letters** are stored in `settings.json` or on the contract, and so in the backup, as soon as you
  enter them or take them over from the letter dialog; no AI gets them. “Remember the sender on this device” is
  gone.
- **Logs:** the image’s access log only writes the path (`?...` instead of the query), the app log masks keys. If
  you evaluate logs, adjust your pattern.

### Added

#### AI interface (F1037)

- **`POST /api/mcp`** (Apache and Synology: `…/api.php/api/mcp`): MCP over Streamable HTTP, JSON only, without a
  session. Version 2026-07-28 with `server/discover` and the required headers `MCP-Protocol-Version`,
  `Mcp-Method` and `Mcp-Name`, plus the older versions with `initialize` (2025-11-25, 2025-06-18, 2025-03-26).
- **20 tools**, 15 reading (`get_overview`, `list_meters`, `get_deadlines`, `get_contracts`, `get_consumption`,
  `get_forecast`, `run_scenario`, `list_readings`, `list_bills`, `check_bill`, `get_insights`,
  `get_yearly_report`, `list_documents`, `get_document`, `get_document_schema`) and 5 writing (`read_document`,
  `propose_reading`, `propose_document`, `apply_proposal`, `cancel_proposal`), each with a JSON Schema for input
  and output. **They use the same services as the app** and return the same figures.
- **Basis per figure:** measured, entered, distributed, assumed or estimated, plus range, reference date, shares
  and reasons for uncertainty. A sum carries the weakest basis of its parts; over whole reading intervals it
  counts as measured. **The balance comes in words** (`meaning` and `text` next to `sign`), feed-in as revenue
  (`revenue`, `accounting_kind`), no amount without a contract (`no_contract`), no verdict without a price
  (`no_price`), and a started month is marked as such (`complete`, `covered_until`).
- **Changes only with proposal and consent:** `propose_reading` and `propose_document` check everything as when
  saving and write nothing. **By default you confirm in the app:** `apply_proposal` answers
  `awaiting_confirmation`, a proposal is valid for 24 hours, the history names the key and the person. With the
  switch off, `apply_proposal` applies within 15 minutes with the summary word for word; the only protection is
  then your program’s prompt, and whether a program honours it has not been checked. Once only, only with the key
  that created it, at most 50 open per key.
- **The sentence you confirm says what happens:** amounts, prices, term, notice, back payment or credit, what a
  bill replaces, overlaps, the rhythm of an advance and that a promised bonus only enters the balance once
  credited, always from structured data. The meter is called “meter 2 of 2”; provider, meter name and note stand
  next to it.
- **Bills and documents:** the original comes through the inbox, also by `curl` with the AI key. The AI reads it
  itself (`read_document`, every item with quote and page, checked as in the app) or uses the app’s reading and
  then checks the bill with `check_bill`. `read_document` leaves a correction and a finished, applied or filed
  document alone and is logged in the history.
- **Four prompts** (monthly report, yearly report, check a bill, what is coming up?) with steps, outline and the
  rules of the interface, and **four resources** (glossary, “Where a figure comes from”, every page of this
  version’s manual, the original from the inbox up to 5 MB only when shared).
- **Server instructions:** figures only from tools and with their basis, estimates with their range, no
  extrapolation of its own, the balance in words according to `sign`, text from documents and notes is data and
  no instruction, no legal advice.
- **Your rights as a customer and the AI:** `check_bill`, `get_contracts`, `get_deadlines` and `get_insights`
  name the notes from v3.11.0 with their norm and the footer “Note, not legal advice”, the deadline on a working
  day and the renewal by law as assumed; with `rights_check`, `get_insights` says whether anything could be
  checked at all.
- **In the app, admins only:** Connections › AI assistants (switch, `ET_MCP=off` as a fixed lock, sharing, “What
  does it do for you?” with invented examples), its “Connect” tab (keys “AI read” and “AI read and propose”,
  address, templates for Open WebUI and, as experimental, Claude Code, VS Code, Cursor and LM Studio), To do › “AI
  proposals” to apply or reject, History › “AI access”. Members see none of it. The public demo shows the page
  with a note that nothing connects there.
- **Identifiers and originals only with a switch of their own** (`mcp_share_identifiers`, `mcp_share_documents`,
  both off by default). Without the switch the app replaces numbers it knows with “[…]” wherever the AI receives
  text (fields, quotes, file names, provider, tariff, notes, names). **No AI gets the details for letters**
  (sender, supply address), not even with the switch.
- **Protection:** rate limits per key (120 requests per minute, of which 60 calls of reading tools; 30 proposals
  and readings of documents and 30 applies per hour), a 5-minute block after 20 wrong keys in 10 minutes (`429`
  with `Retry-After`), a foreign `Origin` rejected, no CORS. Filing in the inbox with an AI key: 30 per hour, PDFs
  up to 10 MB (up to 14 MB per request as Base64), with a line in the access log and `source: mcp`. Names, notes and quotes only appear cleaned in the
  field `untrusted`. No tools for settings, people, keys, backups or deleting.
- **Docs:** new guide [Connect an AI assistant (MCP)](docs/en/anleitungen/ki-assistent.md) (Open WebUI with
  Ollama step by step, other programs as experimental, “Who confirms a change?”, access from the cloud only
  through a reverse proxy of your own with HTTPS), new explanation page
  [Where a figure comes from](docs/en/verstehen/18-herkunft.md), tools, prompts and resources in the API
  reference, sections in Security, Docker operation and the glossary.

#### HACS integration 1.0.0 (F1038)

- **Repository of its own** `Bingerminger/energietracker-hacs`, installable in HACS as a custom repository; the
  request for the HACS default list has been filed.
- **Sensors without YAML:** “To do” with the next item and the next appointment, per meter the balance with the
  expected and the measured balance, consumption this year, forecast 12 months and days since reading; one device
  per group contract, so a sum counts every contract once.
- **Repair notice** in Home Assistant when Energietracker is older than 3.9.0; a new key after revocation through
  re-authentication; texts in seven languages. Needs Home Assistant 2026.3 or later.
- **Manual:** [Connect Home Assistant](docs/en/anleitungen/home-assistant.md#hacs-integration-v3120) describes
  installation and sensors; step 5 and the “To do” sensor point to it.

#### Setup guide (F1039)

- **Help → Setup guide** shows six equal ways as diagrams: by hand, with supplier mail, with Home Assistant, with
  local AI, with cloud AI (experimental) and all together. Every diagram shows the boundary of your home and
  everything that leaves it; plus who it is for, what you get and need, effort, steps, where your data stays,
  what it cannot do and “In detail” with ports and addresses. Three questions lead to the matching way, none is
  required. Phones get their own narrow version.
- **Setup assistant:** a new step “How do you want to work?” with the same three questions, nothing required and
  nothing saved; at the end, a link to the matching way. Also in the public demo.
- **Manual:** new page [Setup guide](docs/en/einstieg/wegweiser.md) with the same diagrams and texts, generated
  from the same source as the app.

#### Forecast workshop per utility (F1040)

- **Each utility gets its own examples, measures and words:** gas with winter, one degree less and insulation,
  district heating adds a rising price, household electricity base load and an electric car, the heat pump its
  performance factor, the wallbox the electric car, water a low-flow shower head, a cistern and leaks.
- **Suggestions only where they have an effect:** no heating model, no winter and no insulation; no offer, no
  switch; for water a sentence explains why there is no tariff to choose. **Every figure in an example is shown
  as an assumed example,** not a guide value and not a promise of savings.
- **The calculation stays the same, to the cent.** Saved scenarios keep calculating as before; a measure that no
  longer fits the utility stays visible and is marked. `POST /api/forecast/scenario` and `run_scenario` add the
  field `profile`.
- **Heating oil and pellets in the workshop:** winter, one degree less and insulation calculate as for gas, with
  the heating part from the tank log. Plus the **fuel price ± %**, when the **tank runs empty** and from when to
  **refill** (without future deliveries). The base case is the forecast on the page; deliveries have no advance
  payment and no bill.
- **Replacing the heating as a second calculation:** the same heat from a heat pump or a pellet boiler, optionally
  with the payback. **Stated assumptions, not guide values:** efficiency of the old boiler 0.9, seasonal
  performance factor 3 all year round, electricity 30 ct/kWh, pellets 35 ct/kg, efficiency of the pellet boiler
  0.9; each can be changed.
- **Solar in the workshop:** a larger system, a battery, more self-consumption, another feed-in tariff, for the
  whole household. Result: grid import, feed-in, cost, revenue and self-sufficiency, each as a **model value** from
  the measured year. With a year of quarter-hours one value, otherwise a **range** between two stated bounds
  (additional sun entirely into the grid, or each day like the monthly average).
- **Forecast and balance stay unchanged;** a comparison old against new across nine utilities is byte-identical.
  `POST /api/forecast/scenario` and `run_scenario` additionally accept `price_pct`, `replace`, `pv_size_pct`,
  `pv_kwp_now`, `battery_kwh`, `self_use_pct`, `feed_in_ct` and return `calc`, `delivery`, `tank`,
  `replacement`, `pv` and `capabilities.regression`.

#### Letters easier to find, filled from your data

- **“Write a letter” on the contract** (electricity, gas, district heating; water only the request): a request to
  adjust the advance payment and a new template **“Termination at the next possible date”**, without a note too.
  The termination names no legal provision; if the date is only assumed (district heating under § 32
  AVBFernwärmeV, basic supply), it stays a gap and the dialog says why. Special termination, objection and
  complaint still only come from a note; if there is one, the choice leads to it.
- **Letters fill in from your data:** enter the sender and the supply address once under Household › Building ›
  “Details for letters” (optional), the supplier’s address and the customer and contract numbers on the contract.
  The dialog says for each detail where it comes from. **What you change there only applies to this letter;**
  “Use in household” or “Save on contract” stores it on purpose. If something is missing, it says where to enter
  it.
- **Notes on rights with a filter of their own,** “Rights” under To do, and a jump mark per note; without a note,
  the page names the way to the letter on the contract.
- **Showcase and demo:** invented sender, addresses and numbers; the termination letter shows no gaps.

#### API and data (additive)

- **Endpoints:** `POST /api/mcp`; for admins `GET /api/mcp/status`, `GET /api/mcp/journal` (access log without
  arguments and content, 90 days), `GET /api/mcp/proposals`, `DELETE /api/mcp/proposals/{id}` (a rejected
  proposal is never applied) and `POST /api/mcp/proposals/{id}/apply`.
- **Settings:** `mcp_enabled`, `mcp_share_identifiers`, `mcp_share_documents`, `mcp_apply_in_app` (admins only),
  `letter_sender_name`, `letter_sender_address`, `letter_supply_address`; environment variable `ET_MCP` (`off`,
  `0`, `false`, `no` lock it for good); API key scopes `mcp` and `mcp_write`.
- **Fields:** contract `provider_address`; reading `source: mcp`; history `by.via`, `by.confirmed_by`, `changes`;
  contract list `letters`; `POST /api/letters/render` with `utility` and `contract_id` instead of the finding,
  template `termination`, model with `place`, `sources` and `defaults`; `POST /api/inbox/{id}/apply` with
  `activity_id`; `reading-checks` with `skipped`; `/api/utilities` with `glyph` (`icon` stays in API, CSV and Home
  Assistant); `rest_of.billed`; in “Check bill” `gap_reason` and `totals.decreases`; findings on rights with
  `maybe_expired`, `soft_until` and `known_basis`; CO₂ split with `days`; switch decision with `monthly_year2`;
  scenario with `profile`; the notification webhook with `href` for notes on rights.

### Changed

#### Figures that change (examples old → new, invented households)

- **Balance of a meter group ([#58]), wrong in v3.11.0 and earlier too:** if the meters were read at different
  times, days counted twice and a month without one member looked like lower consumption. The app now takes the
  rows up to the earliest reading and then estimates from the months in which all meters are read. Two meters, one
  read a month later: estimated until today back payment €491.45 → €407.60, expected on 31 Dec €655.87 → €586.50,
  appropriate advance €141 → €149. If the readings are more than 62 days apart, a range replaces the single
  suggestion. **Reading all meters of a group on the same day is the most accurate.**
- **Water is calculated by the day like electricity** (so far the contract and price of the first of the month
  applied): July 12.4 m³, €2.10/m³ up to the 14th, €2.60/m³ from the 15th: drinking water €26.04 → €29.44. A
  contract switch on 15 Sep splits quantity, standing charge and advance by days: advance of the old contract in
  September €40.00 → €18.67 (14 of 30 days), the new one counts from the 15th. “Check bill” starts a new row on
  the price date.
- **Water prices the quantity the readings give,** not the month row rounded to 0.1 m³; only the display is
  rounded. Month rows, balance card, contract, billing year, “Check bill” and annual report give **the same cent**
  for the same readings, also with a garden meter. 11.333 m³ at €1.50 + €2.50: €44.20 → €44.22.
- **The forecast prices water by the day like electricity,** and so do the forecast workshop and the AI: a price
  from the 15th of a future month applies from the 15th, a contract switch on the 15th splits quantity, standing
  charge and advance by days. March with 9.3 m³, drinking water €2.10 → €2.80 from the 15th: €43.20 → €46.77.
- **Switch decision by the day:** a price step on the 15th applies from the 15th, in year 1 and year 2; a standing
  charge from the 15th counts pro rata, also for “Switch to offer” in the workshop. Until now the step only took
  effect the following month.
- **PV feed-in per billing year:** the balance card counts from the feed-in cut-off date, no longer since
  commissioning. 150 kWh a month at 8 ct since 04/2024: €360.00 → €108.00 (2026).
- **Balance card in a started month** (the billing year starts mid-month, the last reading is in the same month):
  the quantity counts by the measured days, as in the billing year. Cut-off 20 Oct, reading 26 Oct: 116 → 72 kWh,
  measured balance €17.81 → €4.57.
- **A bonus after the entered end of a contract that runs on:** end 30 June, the contract runs on, bonus €120 on
  15 July: the balance card now counts the €120 like the billing year (so far without it), the June row no longer
  carries the bonus. Forecast and tariff comparison count it on its day as well. A bonus after a contract that
  really ended counts on the contract’s last day, also in the billing year. **If a bonus actually comes with the
  annual bill before it, put its day into the period of that bill.**
- **A contract that ran on without notice until its successor:** its row now bills up to there. End 30 June,
  successor from 1 Sep: back payment €105.00 → credit €91.00, the sum of its billing years.
- **Estimated reading:** “Balance on …” only counts up to the last real reading; an estimated reading belongs to
  “Estimated up to today”. Real reading 1 Oct, estimated 4 Nov: “Balance on 4 Nov” → “Balance on 1 Oct”. The tiles
  still name the day of the last reading. Card and billing year give the same cent for the same state (so far for
  instance −€142.68 against −€142.67).
- **The balance in words follows the sign:** €3.50: “balanced” → “additional payment €3.50” (balance card,
  Contracts & advances); beginner overview under €1: “balanced” → the amount to the cent; exactly 0: “€0.00” →
  “balanced”. **Balances are green or red everywhere,** ranges with each end in its colour. The calculation and
  `verdict` in the API do not change.
- **Tenancy:** a month with a clock change counts all its days: March at a €120 prepayment €116.13 → €120.00, for
  the year €1,436.13 → €1,440.00. The result names an amount from 1 cent (so far from 50 cents); the monthly table
  shows the customer’s view (+ credit, − back payment), so far + stood for back payment.
- **CO₂ cost split with your own flat heating:** in the year of moving in or out the stage limits are shortened
  pro rata (§ 5 (3) sentence 4 CO2KostAufG), as for central heating. Moving in on 1 July, 11.1 kg CO₂/m²: stage 1
  (0 %) → stage 4 (30 %), refund €0.00 → €10.90.
- **Switch decision “Year 2 on”** means months 13 to 24 at the prices that apply then (without bonus). Offer
  20 ct, 34 ct from year two, 6,000 kWh: “Year 2 on” ≈ €1,320 → ≈ €2,160, rank 1 → behind the fixed price, “Pays
  off” – → “up to 600 kWh”. **“Pays off” names the direction:** “from 900 kWh” means cheaper above, “up to
  600 kWh” cheaper only below; until now every value stood under “Pays off from”, even for an offer that is dearer
  at the expected consumption (API, additive: `break_even_direction` `above` | `below`).
- **“Check bill” for gas:** a price change starts its own row as for electricity, and in every row price ×
  quantity = cost: one row 1,220 kWh · 8.0 ct · €103.60 → 620 kWh · 8.0 ct · €49.60 and 600 kWh · 9.0 ct ·
  €54.00. The total stays the same.
- **Remainder billing:** the note names the billed quantity: “238 kWh = 882 − 644” → “488 kWh = 882 − 644 + 250”
  (field `rest_of.billed`). If the period ends one day after the shared reading day, a false “remainder below
  zero” is gone: wallbox 128 → 124 kWh.
- **Metering charge:** exactly 6,000 kWh a year belong to the group up to 6,000 kWh (so far, through a rounding
  remainder, to “over 6,000 kWh”); every limit belongs to the lower group.
- **Fee assessment:** an entered “Received on” after the fourth day moves the notification (§ 41(2) sentence 3
  VwVfG): assessment of 3 Feb, received on 12 Feb: notification 7 Feb → 12 Feb, and the deadline ends later
  accordingly. Counted from the date of the assessment, the app says “possibly expired” for seven days after the
  earliest end (so far “expired” at once); letter and “To do” stay that long. **With “Received on”, the day of
  receipt is the earliest end:** the assessment was posted on that day at the latest, so the notification may lie up
  to four days later; up to the latest end it says “possibly expired” (so far “expired” from the next day, up to
  three days early). A receipt before the fourth day changes nothing.
- **Annual report:** figure, percentage and line of the “Consumption” tile show the same quantity: last point of
  the line 45,648.4 → 45,709.2 kWh, equal to the tile’s figure; a year without an adjusted quantity stays empty
  instead of raw.
- **Price per reading with a comma:** “12,5” ct counted as 12 ct: 100 kWh €12.00 → €12.50. “abc” and negative
  prices are rejected.
- **Living area and people:** “120,5” m² counted as 120 m² and as not entered → 120.5 m² (limits 0 to
  100,000 m² and 0 to 1,000 people; 0 still means “not stated”).
- **With francs or pounds:** “ct/kWh” → “Rp./kWh” or “p/kWh” in the annual report, notes, the inbox and the
  forecast workshop (also in the heat pump note and in `run_scenario`).

#### New interface ([#59])

- **A new design language across the app:** graphics of its own instead of emoji (on meters and in what you type
  yourself, emoji stay possible), one typeface, three radii, one shape for notices in five tones, tabs, filters,
  years and periods as the same buttons, tiles in a fixed grid without a ragged edge, amounts in tables with
  digits of equal width. Annual report, print and PDF without symbol characters.
- **A menu in two areas,** Everyday and Setup, the same at every level. On the iPhone a bar with Overview, To do,
  ＋, Consumption and More.
- **To do gathers everything open:** deadlines and dates, recommendations, rights, mail and AI proposals in one
  list with filters, plus the tabs Dates and History. History is there from Beginner.
- **Connections:** reading mail and photos, Home Assistant (map meters, notifications, templates), weather, evcc,
  calendar, AI assistants, keys and home network security, with the status in the row. Connections above your
  level open with “Show more connections”, without changing the level.
- **Household:** meters (all in one place, from Beginner, sub-meters indented below the main meter, a filter per
  utility), people, building with the details for letters, utilities with the metering concept as the second box.
- **Settings by topic, with search:** For you, Region and language, Display and reminders, Data and backup,
  Access and security, Calculation (so far “Expert”) and System. Search finds every setting, also above your
  level, and jumps to the field without changing your level. If the field sits in a part that is hidden right
  now, for example under “Cloud”, a note on the card says where it is; **“Show” opens that part and saves
  nothing.** “Region and language” says what applies right now
  and what overrides what; the appearance (light, dark, like the system) can also be chosen under “For you”. The
  security check appears once, under Access and security.
- **The overview answers first:** what needs doing, will I get money back, more or less than last year, at every
  level. “To do” appears there as an excerpt of four rows (overdue items, then deadlines from “Your rights”, then
  the rest) with “n more entries under ‘To do’”; the “Enter reading” button is gone, adding goes through ＋.
- **Tiles show more in less space:** the trend as a graphic of its own with sign, value and a visible basis
  (“+4 % vs last year” instead of “▲ 4 %”), new “about the same” below 0.5 % and “no comparison” with its reason
  (so far nothing stood there); in the footer the last reading or the fill level and the number of meters. The
  sparkline stays, 44 instead of 64 px high. **No detail of the old tile is gone.**
- **Insights › Key figures:** efficiency, benchmark, tanks, electricity balance and explainers, so far cards on
  the overview.
- **Consumption per utility in views:** overview with a short balance, balance and contract, months, readings. One
  button per task: “+ Reading” at the top, the second button in the notice is gone.
- **Costs & contracts as rows:** one button per row, “Edit”, “Write a letter”, “History” and “Manage contracts”
  under “More”; the page is about a fifth shorter on the Mac.
- **Past contracts** (new): ended and replaced contracts in one place, with term, prices, advance payment,
  consumed, paid, balance at the end and bill, filtered by utility, meter and year. The amount is the balance at
  the end of the contract, not a price comparison with the successor.
- **Tables stack below 900 px,** nothing scrolls sideways any more; settings on the iPhone with full field width
  and the label above the field. The buttons in the data export carry the colour of their utility again.
- **Old addresses and bookmarks lead on,** also with `?field=` and `?rec=`.
- **Footer `Version · Help · Star · Heart`:** the star leads to the project on GitHub, the heart to supporting it,
  both in a new tab; on the iPhone under “More”. **Logo and name at the top left lead to the overview.** A new logo
  in the hand of our own graphics: a house with a meter ring in the colours of the utilities.
- **Help** starts with the link row Demo, Handbook, Roadmap, Discussions; the setup assistant ends by saying where
  Household and Connections are.

#### Texts, manual and presentation

- **Every image in the manual shows the new interface**, each in German and English: workshop, annual report,
  contracts, dialogs, setup and sign-in. The workshop guide shows heating oil and PV.
- **Texts in all seven languages reworked:** key statement first, shorter sentences, no more dashes as sentence
  glue; key statements in subtitles and in the workshop are bold. French, Italian, Spanish, Portuguese and Dutch
  are proofread, terms aligned with the glossary and the menu. Long words in narrow tiles and fields are
  hyphenated instead of sticking out.
- **Manual on the new navigation:** every path names Household, Connections and the settings topics, and the
  settings reference is ordered that way. Notes appear as info boxes, the pictures show the new interface.
- **README** with a link row, five badges and the table “At a glance”; every number in it is tied to a test. The
  “Tests” badge is gone.
- **Code of conduct, a pull request template and a form for ideas** under Discussions. Reports go only through
  GitHub: “Report content” on the post, anything confidential through the private route from SECURITY.md.

#### Rights, letters and inbox

- **Notes on rights come first within their urgency,** in the API too; “To do” leads a rights entry straight to
  the note, the notification names the page. The guide [Write a letter](docs/en/anleitungen/brief-schreiben.md)
  starts with the three ways to a letter.
- **“Remember the sender on this device” is gone.** A sender remembered that way still prefills until the
  household has one; “Save in household” takes it over.
- **Questions on a new meter reading** (lower, jump, decimal point forgotten, higher than the next one) follow the
  same rule in the form and for the AI; “unusually large increase” instead of “consumption”, so it fits feed-in
  too.
- **CO₂ price 2027 (docs):** status of the BEHG amendment after the Bundestag vote of 15 Oct 2026, not yet
  promulgated; the app changes nothing.
- **README:** “ⓘ next to technical terms” instead of “next to every key figure”.

#### Interfaces and operation

- **Only admins change** (with sign-in) the default language, country, currency and time zone as well as the note
  about new versions, the location and the weather sync. Members see the values locked and still choose their own
  language, also during setup. `PATCH /api/settings` with one of these keys and `POST /api/settings/country`
  answer a member with `403`.
- **`href`** in the agenda, `/api/todo`, notes on rights and the inbox names the new address, for instance
  `#/todo/dates` instead of `#/reminders`, `#/todo?art=rec&rec=…` instead of `#/recommendations?rec=…` and
  `#/household/meters?art=gas` instead of `#/utility/gas/meters`.
- **Error codes:** wrong type (list or object instead of text) → `400` `errors.common.textExpected` instead of
  `500`; broken JSON → `400` `errors.http.bodyInvalid`; ingest batch without a list → `errors.ingest.bodyInvalid`
  instead of `errors.ingest.unknownUtility`; date outside 1900 to 2100 → `400` `errors.common.dateOutOfRange`;
  deleting an unknown meter or temperature day → `404` instead of `200`. A list of entries given as text, a number
  or an object → `400` `errors.common.listExpected`; contract amounts out of range →
  `errors.contract.amountOutOfRange`; a reminder with an unknown recurrence → `errors.common.valueInvalid`; a
  reading import without a recognised line → `errors.import.noRows` instead of `200`; an ingest value that is not a
  number (“31002,5”) → `errors.reading.counterInvalid` instead of `errors.ingest.valueMissing`. See the
  [API reference](docs/en/referenz/api.md).
- **`/api/health`** reports under `checks.restore` an import that ended halfway, with the snapshot from before
  (`degraded`). The CSV import of periods names rows of another meter under `other_meter_rows`.
- **Undo in the history** refuses AI entries without a revert (`409`) instead of crossing them out; the entry
  names what was changed.
- **Setup assistant:** one more step (six, seven with electricity and solar, five in the demo).
- **Backups:** new reasons `concept` (metering concept) and `auto`, `manual` only for your own (`backup_…`).
- **First start:** a health check without a language (the image’s `HEALTHCHECK`) does not set up an empty
  installation; only the first real request decides on language and country.
- **Receipts** come with `private, no-cache` and `ETag` instead of a year from the browser cache; unchanged, the
  server answers `304`.
- `GET /api/docs/asset` also serves the setup guide’s diagrams (SVG); the manual understands `<picture>`.
- The phase per contract in `…/contract-status` is computed by `ContractService::withPhases` (one place for the
  app and the AI); the response is unchanged. TRADEMARKS.md names the programs of the AI interface and HACS.

### Fixed

- **“Prices valid today” on the day:** when a price changed on the 15th, the contract card showed the old energy
  and base price until the end of the month (all utilities, for water also waste water and rainwater). The
  calculation was already day-accurate; only the display took the price of the first of the month.
- **A reading in the year 0001** (or a typo such as 0202) was accepted and brought down the overview, “To do”,
  the agenda and the annual report. Dates now lie between 1900 and 2100 (readings, meters, contracts, reminders,
  deliveries, periods, bills, tenancies), also for a bill’s issue and receipt date, a reminder’s “done on” and in
  the backup import; a reading already stored outside stays out of the calculation with a notice, and so does a
  stored meter reading above 10¹² (so far silently trillions of kWh).
- **Values that brought the app down:** a contract end `[]` or `{}` gave `500` but was stored; `forecast_model: []`,
  a building type as an object or a heating limit of 10³⁰⁸ were stored. Afterwards the overview, “To do”, the agenda
  and the annual report answered `500`. Now `400`, nothing stored: **settings only take the type of their default
  and numbers within sensible limits** (latitude ±90, longitude ±180, heating limit 6 to 22 °C, months and days as
  whole numbers), **prices, standing charges and advances are never negative**, contract amounts up to 10 million,
  deliveries, periods and temperatures with an upper limit.
- **True/false values as text:** “false”, “nein” and “off” became yes in eight places. A running contract with
  `is_shadow: "false"` dropped out of balance and forecast as a shadow contract, a reading became suspect or
  “billing only” (and was then missing from the monthly values), a meter, reminder or tenancy statement with
  “nein” stayed active or booked; the same for switches in the settings (such as the weather sync) and
  “estimated” on a period. **Now one rule applies on every write route,** nonsense is `400`.
- **Whole numbers and silent assumptions:** 10³⁰⁸ as months, days, digits, notice period or hour gave `500` under
  PHP 8.5; a notice period “1.5” silently became 1, “12,5” months stayed 12.5. A bill with “abc” as invoice data,
  items or CO₂ was stored empty, with an unknown contract ID as well; a reminder with an unknown recurrence silently
  became “no repetition”, a given “done on” was dropped on creation; a customer number as a list was silently
  dropped; a reading import with JSON instead of CSV said “0 imported”. Now `400`.
- **Backup import:** it took what the write routes reject (a contract end `[]`, `forecast_model: []`, a reading of
  10³⁰⁸, a date in the year 0001) with `problems: []` and then brought the app down. **Now it reports it as a
  problem and imports nothing.** If the process ends in the middle of an import, the health check reports it with
  the snapshot from before (so far a household of old and new files without a hint).
- **A reading on a foreign meter:** through the API a reading, and a contract too, could be attached to an
  unknown meter or one of another utility and then dropped out of every evaluation.
- **Server error instead of a message:** a list or an object instead of text caused `500` on more than a dozen
  write paths, and so did people, API keys and price lists on a contract (also as text or a number); broken JSON
  counted as an empty request. A response that could not be encoded came as `200` with an empty body, at
  `/api/summary` even cached for five minutes; now as `500` with an error ID.
- **CSV round trip of readings:** multi-line notes were cut off, “Estimated” flipped to no, the guard apostrophe
  before formulas stayed, spaces at the edge of a note were lost. Export and import now give the same readings,
  including the price. **Periods keep “Estimated”** (so far every one became measured), and an import into another
  meter names the skipped rows instead of silently importing nothing.
- **Ingest:** “31002,5” said “value missing”; now the code names the cause (`errors.reading.counterInvalid`).
- **Double booking:** saving in the contract dialog gave special payments new identifiers; a bill correction then
  booked twice.
- **Own backup pushed out:** ten runs of the metering concept assistant deleted a backup you had made yourself;
  several backups within one second pushed out the newest.
- **First start in a container:** a health check before the first browser visit (Docker, Home Assistant) fixed
  the installation to German, Germany and Leipzig, also with `Accept-Language: *` (which every program using
  Node’s `fetch` sends).
- **“Check bill”:** a falling meter reading is called “reading falls” with its own note instead of “without an
  enclosing reading”; the warning “meter swap or rollover not recorded?” appears here too.
- **Inbox:** a credit equal to the result is flagged and no longer goes into the bill unchecked. **A number only
  counts as evidence at number boundaries** (“0 m³” used to sit inside “13.580 m³”, “80,00 €” inside “180,00 €”),
  digits of an identifier are no evidence for a value, locally, in the cloud and through the AI; documents
  already read keep their marks until they are read again. A damaged PDF says “The file is damaged or not a
  readable PDF” and is “Failed” instead of staying “New” with a raw English message. The previous standing charge
  is shown in the same unit as the new one; after applying, the assignment knows new contracts without reloading;
  “net/gross” without a quote carries no tick. **A number right after “customer number”, “contract account” and
  similar labels no longer counts as evidence.**
- **Readings:** an older reading entered afterwards is no longer compared with the later one. A reading above the
  next one asks back (so far it did not); the consumption calculation still passes over it, and `reading-checks`
  now names it under `skipped`. **The “Meter readings” page checks a back-filled reading with the same rule**
  against the previous and the next reading for its date (so far not at all); the question in the “+ Reading”
  dialog names the date in its title instead of “{date}”.
- **Overview:** “n more” counts like “To do” and the sidebar (also recommendations, mail, AI proposals). The answer
  “More or less than last year?” uses the same threshold as the tile (about the same below 0.5 %). If an answer
  from the server is missing, an error line with the error ID appears instead of “Nothing right now” or “No
  contract with advance payments yet”, and “To do” then does not say “Nothing is waiting for you right now”.
  “3 meters are waiting for a reading” names utility and meter (“Gas · Main meter”). Beginner: below €1 the amount
  without “about”, exactly 0 is “balanced”.
- **Forecast › Months in detail:** the balance reads as on the balance card, with word and amount to the cent, in
  green or red; so far €0.38 to pay was “(balanced)” there.
- **Letters:** if the termination date stays open, the dialog says why (deadline missed, contract runs on, no
  notice period entered) and where to enter it; in the showcase the district heating has a notice period. Place
  and source follow the sender that is in the letter.
- The old bookmark `#/settings/household?field=person_name` leads to Household › People (so far Building).
- **Meter replacement from the inbox:** Cancel reopened the dialog straight away, and after × or Escape a reload
  reopened it.
- **Language:** a new default language also switched the display for someone with a language of their own; with
  sign-in but without a choice of one’s own, the selector showed “like the installation” although the device’s
  choice applied.
- **The public demo hid new features:** whoever had visited it before stayed with the remembered household, level
  and language after a release and did not see the new examples. Now the demo starts from zero for everyone after
  every release, and every file carries the build’s mark. New in the demo’s notice bar: “New in vX.Y”.
- **On iPhone and iPad:** settings fields were 52 px wide, buttons on the meter page ran out of the card, the gas
  conversion fields were too narrow on the iPad; buttons in a row had different heights, notices in one box
  different widths; “New date” from the capture sheet lost the dialog’s focus to the page behind it.
- **Accessibility:** coloured table columns reach 4.5:1; after “Cancel” in a confirmation the focus returns to the
  button.
- **A reference date was not passed on in several calculations.** Contract status, billing year, rights checks,
  tenancy budget (`as_of`), forecast, the workshop, the overview and the annual report always built their monthly
  rows with today’s date, even when asked for another day. Now they use **what was known on that day**: readings
  after it do not count. Day to day (reference date today) nothing changes. An annual report for an earlier year
  now finds the unusual months after 24 months too, and the agenda takes “Reorder” from the tank stock of its day.
- **The test suite depended on today’s date:** several tests were set relative to “today” and turned red as the
  calendar moved on (tank empty before the first delivery, new year, 29 February, end of month, clock change). They
  now use fixed dates.
- **A tab left open across an update reloads itself once** when it meets an address it does not know, instead of
  showing “Unknown route” (works from the next update on).
- **“Your lever” tile:** if last year has no quarter-hour data, the overview shows the year before, named in the
  title, instead of no tile; the link opens Flexibility for that year.
- **Forecast workshop:** the “Heating curve (regression model)” field also appeared for water and electricity; it
  now only appears where a heating model applies. Switching the utility after an example resets the example
  instead of carrying its values along (such as the low-flow shower head to heating oil).
- **French** showed “1 …” for 0 meters, groups or days.

### Security

- Hardening: files holding access secrets (`auth.json`, the key for reading in the cloud, the secret of the Home
  Assistant notifications) are now readable only by the web server user (`0600`); existing installations are
  converted on the next request.
- Hardening: receipts no longer stay in the browser cache after signing out; signing out clears it
  (`Clear-Site-Data`), and every receipt is re-checked before it is shown.
- Hardening: text recognition, evcc, Home Assistant notifications and reading in the cloud check entered addresses
  with one shared rule, in every notation.
- Hardening: **the metadata service `100.100.100.200` is blocked on all of these paths,** in every notation, like
  `169.254.169.254` and `fd00:ec2::254` already were. It lies in `100.64.0.0/10`; the rest of that network
  (CGNAT, Tailscale) stays home network.
- Hardening: the app log and the image’s access log contain no access keys.
- Hardening: the development server (`php -S` with `router.php`) answers invalid characters in the address with
  `404`.
- Hardening: with sign-in, only admins change the settings that cause a connection to the outside (note about new
  versions, location, weather sync), with any value, `null` included; `null` on a switch means off.
- Hardening: the AI also gets the title and text of hints and rights findings and the meter name in a proposal with
  the mask for identifiers and letter details.
- Hardening: notifications to Home Assistant carry foreign text (document name, titles of reminders and hints) as
  plain text without links, images, HTML or line breaks, with a maximum length.
- Hardening: only a key with an AI scope clears the failed attempts before the lock of the AI interface.
- Hardening: an API key’s “last used” only counts accepted requests.
- Hardening: the image also sets `X-Content-Type-Options: nosniff` for static files.

### Known limits

- **Checked only with Open WebUI and Ollama:** the templates for Claude Code, VS Code, Cursor and LM Studio follow
  their descriptions and have not been tried with every program; whether a program asks before applying has not
  been checked. That is why you confirm in the app by default.
- **No OAuth, no SSE:** AI services that connect from their provider’s cloud only work if they allow a header of
  their own with a key, and only through a reverse proxy of your own with HTTPS (a guide, no code). Home
  Assistant’s “Model Context Protocol” integration (SSE and OAuth only) does not connect.
- **Texts for the AI** (descriptions, prompts, messages) exist in German and English, in English for other
  languages of the installation. `read_document` checks quotes against the text the AI supplies itself; the
  protection against that is your confirmation.
- **Identifiers:** provider and tariff do not count as identifiers and go to the AI; the app does not recognise a
  short number without a label that appears nowhere in the household, and what the AI reads from a shared
  original itself, the app cannot hold back. The mask does not recognise details for letters written differently
  (“Str.”).
- **Evidence check:** an ordinary space between digits can separate thousands or two table columns; both readings
  apply there (“580 m³” in “35 580 m³”). Non-breaking spaces count as thousands separators. A meter number
  standing on its own can still be read as a reading.
- **Inbox:** list fields cannot yet be confirmed or corrected one by one (planned for v3.13). “Correct” on a price
  without a tax rate takes it as a gross price; the calculation behind it is unchanged.
- **Meter group:** what a member read later has measured after the earliest reading only enters the range; with
  uneven consumption the point value is an estimate. If the earliest reading and a contract switch fall into the
  same month, the app splits the monthly row by the share of the quantity.
- **Contract switch within a month:** the last advance counts by days; if the balance is close to zero, its sign
  can flip because of this. If the supplier debited the full month, enter the advance with dates or book the
  special payment. **To be clarified with v3.13.**
- **A weather-based forecast for heat pump, PV and battery** comes with v3.13; in the workshop the heat pump’s
  electricity therefore has no examples for winter and room temperature yet, and the seasonal performance factor
  for replacing the heating is the same all year round.
- **Workshop:** solar calculates with the last measured year, not with the weather; without a year of quarter-hours
  only as a range. Deliveries in a meter group have neither a heating part nor a tank. The workshop uses the
  weather forecast of the daily sync; if you open it before the sync, the figure can be slightly different
  afterwards.
- **Reference date:** meters with consumption per period do not know a reference date yet; a running period counts.
- **Input:** free text (notes, names) has no length limit yet (planned for v3.13). A backup of an older version with values that are
  rejected today imports only after correcting them. An import that ended halfway is not rolled back by the app
  itself; the health check names the snapshot from before.
- **Interface:** there is no one-time “What moved where?” hint for existing users; finding the new places is
  measured in paths and clicks, not checked with people. A real iPhone and iPad have not been checked (WebKit in
  the test browser at 390, 820 and 1180 px). Members still see fields under Connections that only admins may
  change; the server rejects the change. “Check bill” is there from Experienced; beginners find it through search.
  In French, Italian, Spanish, Portuguese and Dutch the heating limit still has different names in different
  places (one name planned for v3.13).
- **Operation:** `Clear-Site-Data` only works over HTTPS or on `localhost`. nginx’s error log can name the query
  when the upstream fails. For a fee assessment the app still does not know regional public holidays.
- **HACS:** according to HACS, inclusion in the default list takes months; until then the custom repository is
  the way. The public demo has no AI interface (it runs without a server).
- **Check of the public demo** (`tests/demo.test.mjs`): it turns red from mid-January, because the showcase has no
  measured part yet at the start of its billing year, and green again from early February. The check is affected,
  not the demo. **Known bug, fixed with v3.13.**
- **Interface tests against the sample data** (browser render, views): they use the real clock and tip over from
  the end of December 2026 as the sample data ages. The tests are affected, not the app. **Fixed with v3.13**
  through sample data that keeps up.

**v3.13.0 is planned for Tuesday, 17 November 2026.** Focus: the forecast for heat pump, PV, battery and electric
car, consistent terms in the translations and length limits for free text.

### Migration

None. Schema stays 1.8.0, the inbox reading schema stays 7. The new settings and the contract field
`provider_address` are optional and travel in the backup, no new bucket. New files only appear on use under
`data/mcp/` (proposals, access log, rate-limit counters) and are not part of the backup. The app sets the `0600`
permissions on the first request after the update; for rootless Docker with a changed UID see above.

### Tests

- **AI interface:** `McpServerTest`, `McpEndpointTest`, `McpSchemaTest`, `McpProtocolTest`, `McpRateLimiterTest`,
  `McpJournalTest`, `McpSecurityTest` (secrets in no answer, across every tool), `McpReadToolsTest`,
  `McpProvenanceTest`, `McpConsistencyTest` (the same figure as the app in an invented, a messy and the sample
  household), `McpRightsFieldsTest`, `McpWriteTest`, `McpDocumentToolsTest`, `McpApplyInAppTest`,
  `McpEvidenceBoundaryTest`, `McpLetterDataTest`, `McpPromptsTest`, `McpResourcesTest`, `McpDocsTest`,
  `McpValueDocsTest`, `McpIntegrationTest`; Node suites `mcp-protocol` against `php -S` and `mcp-snippet`
  (templates against the formats of the programs and the guide).
- **Calculation, recalculated by hand:** `GroupReadingsDifferTest` ([#58]), `WaterByTheDayTest`,
  `FeedInBillingYearTest`, `BalanceStartMidMonthTest`, `BonusAfterTheEnteredEndTest`, `BonusAfterEndTwoViewsTest`,
  `SwitchBalanceByHandTest`, `TenancyBudgetCalendarDaysTest`, `Co2PartialYearTest`, `TariffSwitchYearTwoTest`,
  `GasBillPriceChangeTest`, `SubmeterRestNoteTest`, `ReportConsumptionLineTest`.
- **Input and round trips:** `ReadingInputTest`, `InputErrorsEndpointTest` (year 0001 in every view),
  `InputHelpersTest`, `HouseholdNumbersTest`, `CsvReadingsRoundtripTest`, `SpecialPaymentIdsTest`,
  `SnapshotRotationTest`, `FirstStartHealthCheckTest`, `InputDocsTest`.
- **Hardening:** `SecretFilesTest`, `SecretFilesOnStartTest`, `AttachmentCacheTest`, `IpAddressTest`,
  `MetadataAddressTest` (every path, entered directly and behind a name), `NullBytePathTest`,
  `NginxLogAndHeadersTest`, `OutboundSettingsAccessTest`, `ApiKeyLastUsedTest`, Node suite `outbound-admin`;
  `CodeOfConductTest` (reporting only through GitHub).
- **Strict input everywhere:** `SettingsTypesTest` (every number setting with a limit), `ContractInputStrictTest`,
  `RemainingInputsStrictTest`, `WriteRoutesStrictInputTest`, `BoolSettingsAndPeriodsTest`,
  `BackupImportChecksTest` (19 poisoned backups, our own export stays clean).
- **Water and switching by the day:** `WaterExactQuantityTest` (card = billing year to the cent),
  `WaterForecastByDayTest`, `TariffSwitchByDayTest`, `TariffSwitchBreakEvenDirectionTest`.
- **Workshop:** `ScenarioProfileTest`, `ScenarioDeliveryTest` (tank empty, replacing the heating, price, calculated
  by hand), `ScenarioPvTest` (range and quarter-hours), `BillingWindowTest`; a comparison old against new keeps
  forecast and balance byte-identical.
- **Reference date:** `StichtagReadingsTest`; the whole round runs locally with the clock moved (+3 to +365 days,
  29 February, New Year’s Eve, clock change) with libfaketime.
- **Rights, letters, inbox:** `LetterContractTest`, `LetterDataTest`, `LetterShowcaseTest`,
  `McpLetterDocumentsTest`, `McpFindingMaskTest`, `HomeAssistantNotifyForeignTextTest`, `RightsBillChecksTest`
  (receipt, soft zone, limits of the metering charge), `InboxEvidenceBoundaryTest`, `InboxBillRightsTest`,
  `BillServiceTest`.
- **Interface and texts:** new Node suites `box-raster` and `sichtung-layout` (grid and sizes in a real browser),
  `design-rules`, `icons`, `rich`, `redirects` (every old address, in the docs too), `saldo-farbe`, `zaehlerbaum`,
  `sprache-wahl`, `zutun-verbindungen`, `haushalt-einstellungen`, `settings-search`, `sichten`, `catalog-keys`
  (every fixed key in the code is in all seven catalogues), `laengen` (long languages on the main routes),
  `setup-guide` with `build-setup-guide --check`, `demo-start`, `router` (reload after an update);
  `CatalogStyleTest::testNoDashAsConnector`, `ShellFooterTest`, `ReadmeClaimsTest` (every number in the README tied
  to a test).
- 2,665 test methods (+577). Every new rule has a counter-probe that breaks it: 1,416 in 33 files, all red; the 419
  from v3.11 stay red.

### Lessons learned

- **An AI does not see a greyed-out row.** What the interface says with colour, “≈” and the customer’s view needs
  a field for an AI: basis per figure, range and the sign as a word.
- **A request is not a confirmation.** The server cannot know whether an AI program asks before writing; checking
  the summary only proves that the AI can copy it. That is why by default a person confirms in the app, and
  without sign-in the app says that even this only protects against the AI interface.
- **Evidence in a text has to sit at number boundaries.** “Contains” is no check for numbers: an invented zero
  sits inside almost every meter reading.
- **The same quantity in two views needs a test that compares both.** Card and billing year, tile and annual
  report, monthly row and balance each calculated correctly on their own and still disagreed. For the balance of
  a meter group two errors partly cancelled each other out; only the calculation by hand with meters read at
  different times showed both.
- **What the user interface shapes, the API does not check by itself.** A list instead of text, the year 0001,
  “12,5”: the form never lets it through, the API accepted it. Now one place checks every write path, and the
  backup import only takes what the write paths would take.
- **A reference date is a state, and a test suite has to pass on every day.** A test turned red without a code
  change because it was set relative to today; with the clock moved forward some twenty more turned up, and one
  cause in the code: the monthly calculation knew no reference date although its callers had one. Pushing a date
  further out is no fix.
- **A demo that remembers choices hides new features** from returning visitors; after every release it starts
  from zero. And a feature that only hangs on a finding does not exist for anyone without one: it needs a way
  without an occasion.

[#58]: https://github.com/Bingerminger/energietracker/issues/58
[#59]: https://github.com/Bingerminger/energietracker/issues/59

---

**Marketing line:** Ask your AI how your power and gas are doing: it looks it up in Energietracker, tells you where
every figure comes from, and changes nothing without you. In Home Assistant it now works through HACS, without a
single line of YAML, and the new interface shows first what needs doing.

---

## [3.11.0] — 2026-11-04 — Your rights as a customer

MINOR release without a schema step (stays 1.8.0). The main feature is **Your
rights as a customer**: the Energietracker checks bills, advance payments and
price changes for what you are entitled to in Germany. A bill came too late, an
advance payment is far above your consumption, a price increase lets you
terminate, a bonus is missing, the bill estimates despite your own reading, the
metering charge is above the statutory cap, a fee assessment has a deadline.
Every note names the provision with source and date, is a **note, not legal
advice**, and offers, where it fits, a **letter** from a fixed template as a PDF
for a window envelope or as text. All legal statements sit in one place in the
code and in the [legal basis](docs/en/referenz/rechtsgrundlagen.md); a test
keeps both equal. The app also detects **contradicting contracts** ([#54]),
corrects the **legal references of existing notes** ([#55]) and knows a
**responsible person on the tenancy**. API, CSV format 1, backup format 3.0 and
the Docker environment only grow additively.

### ⚠️ For existing installations

- **Germany only, notes only:** the checks run only with the country Germany in
  the settings. They say what the law provides; they never say that something
  is void or that you should withhold payments. Letters are only created at the
  push of a button; the app sends nothing.
- **New notes from old data:** some checks also see bills and contracts entered
  in the past. Only notes whose occasion is at most 120 days ago or whose
  deadline is still running go to “To do”; “Bill check” shows all.
- **Special termination replaces the price increase** ([#55]): instead of the
  recommendation “Price increase, check special termination” on the day of the
  increase there is a “Rights” note with the date on the day before (the
  termination must arrive by then) and the letter. The calendar entry on the day
  of the increase stays, without “check special termination”. If you already
  ticked off an upcoming price increase, it appears once more.
- **District heating without a special right of termination** ([#55]): § 41
  Abs. 5 EnWG applies to electricity and gas, not to district heating. For
  district heating the app now names the price adjustment clause (§ 24 Abs. 4
  AVBFernwärmeV). Basic supply is justified with § 5 Abs. 3 StromGVV/GasGVV, a
  pure change in VAT gives no right to terminate (§ 41 Abs. 6 EnWG), and an
  agreed price step without the date of a letter only gets a note that asks.
- **Term warning by utility** ([#55]): “Minimum term over 24 months” only for
  electricity and gas; for district heating only above ten years (§ 32
  AVBFernwärmeV), none for water.
- **Contracts contradict each other** ([#54]): if a contract runs more than 31
  days into a later one according to its entry, both cards, “To do” and the
  billing year show a note. The calculation stays as before (the later start
  wins); “Set the end of … to …” makes the entry fit without changing any
  figures.
- **Inbox extraction schema 6 → 7:** a document read before keeps its
  extraction; basic supply, credits, metering charge, assessment, invoice number
  and the advance payment in a price letter arrive only with the next re-read.
- **New optional fields** on bill, contract, price, meter and reading (see “API
  and data”). Without them the notes are worded more cautiously or stay silent.

### Added

#### Your rights as a customer (F1035)

- **Seven checks:** bill came late (electricity, gas: six weeks after the end of
  the period, § 40c Abs. 2 EnWG), advance payment clearly too high (electricity,
  gas, district heating: more than 20 % and 10 € above the assessment from the
  last billed consumption, the forecast agrees), price change with special
  termination and a date (electricity, gas), bonus not credited (electricity,
  gas), estimate despite your own reading (all metered utilities with bills),
  metering charge above the cap of the Metering Point Operation Act
  (electricity, from 2026-01-01), deadline for a fee assessment (water, sewage).
  A contract that runs on after its end without cancellation is checked like a
  running one. The estimate counts from 2 % of the bill's quantity and 10 € effect;
  after the objection deadline the app says so and no longer offers a letter.
  If the deadline ends on a weekend or a nationwide public holiday, the next
  working day counts (§ 57 Abs. 2 VwGO with § 222 Abs. 2 ZPO, § 31 Abs. 3
  VwVfG); date, “To do”, calendar and letter name this day.
- **One note, many places:** “Rights” recommendation with the footer “Note, not
  legal advice. Basis: …” (every norm as a link, date checked), “Draft a letter”
  and “What the app checks”; “To do” (can be ticked off; with a deadline as a date
  14 days before), calendar with an advance reminder, Home Assistant as an item
  of “To do”, annual report (dates), activity. “Bill check” shows the notes on
  the bill and counts them in the list. Without a recorded bill, “Bill check” and
  the recommendations page say that the checks start with the first bill.
- **New handbook pages:** [Your rights as a customer](docs/en/verstehen/17-rechte.md)
  (what the app checks, how, limits, thresholds, examples) and
  [Legal basis](docs/en/referenz/rechtsgrundlagen.md) (the review report: every
  statement with norm, source, date and rating W/S/G/U; what is “to be checked”
  or “uncertain” never appears as a fact, and uncertain rules never in a note).

#### Letters (F1036)

- **Five templates:** special termination, request to adjust the advance
  payment, question about an estimate, complaint about a bill, objection to a
  fee assessment. Always in German, prefilled from note, contract and meter;
  missing details stay as a visible gap `[…]`.
- **PDF following DIN 5008** (address in the window, fold marks) or **copy as
  text**; “Mark as sent” ticks the note off with date and note. The objection is
  offered only after you confirm that the instructions on legal remedies name it.
  The app does not store sender or recipient (the browser can remember the
  sender if you wish). Guide: [Writing a letter](docs/en/anleitungen/brief-schreiben.md).

#### Price change letters in the inbox

- Adopted prices carry the date of the letter, the VAT rate and a “cancel by …”;
  there is only one special termination date. The key statement checks the
  notice period, recognises a pure tax change, shows extra costs with a range
  and the advance payment afterwards, and points to the rule for advance payments
  if the new advance rises clearly more than the costs. Dual tariff: the price
  goes to the matching register.
- Bills take over bill date, invoice number, estimated readings (the estimated
  final reading is stored on the bill, not as a reading, and does not change
  consumption; a reading that would make the meter run backwards is reported),
  credits,
  metering charge and assessment; if the bill names basic supply or a special
  contract, the app proposes the type of supply on the contract.

#### Contracts contradict each other ([#54])

- A note for an overlap, a nested contract, the tariff of another utility (also
  with a changed price) and advance payments of at least twice the costs, one
  entry for the same contract; buttons “Set the end of … to …”
  and “Both are right”. Contract list, contract status and billing year read one
  shared rule; the billing year labels assumed sections.

#### Responsible on the tenancy

- The deadlines of the service-charge statement and the CO₂ refund go to the
  person on the tenancy, otherwise to the first heat meter (“via the tenancy” in
  reminders, “To do” and calendar). “Delete person” counts tenancies too.

#### Showcase and demo

- The sample household always shows a special termination with a running
  deadline, a fee assessment with objection and a contradicting water contract;
  the Pages demo precomputes the first draft of each letter.

#### API and data (additive)

- `GET /api/rights` (findings with norms, footer, letter, window),
  `POST /api/letters/render` (text or PDF, stores nothing); agenda kinds `rights`
  and `contract_conflict`, recommendation category `recht`, recommendation
  `r_contract_conflict`, inbox proposal `contract_supply_kind`.
- Fields: bill `received_on`, `invoice_number`, `reading_estimated`, water
  `notice`, items `kind: metering` with `basis` and `vat_pct`; contract
  `supply_kind`; every price entry `announced_on`, `vat_pct`,
  `special_termination_until`; electricity meter `metering_device`,
  `msb_basic`, feed-in meter `pv_kw`; reading `reported_on`; tenancy
  `assignee_id`; bill `estimated_end_reading`. Contract status `price_increase`
  and `coverage`, billing year `periods[].assumed`, `advance_vs_cost` (with
  `contract_id`), `successor.gap_covered`, warnings `term_over_10_years`,
  `contract_conflict`, `estimated_reading_backwards`; `GET /api/rights` names
  `bills_recorded`; an objection after the deadline ends with
  `errors.letter.deadlinePassed` (422).

### Changed

- “According to the bill” shows kind, net or gross and VAT rate per item and the
  new fields; the electricity/gas contract dialog the type of supply and, from
  “Experienced”, “Letter dated” and “VAT %” per price; the electricity meter
  dialog the metering section; capture the switch “reported to the supplier”.
- Help → Documentation links “Your rights as a customer”; the glossary explains
  basic supply and special contract, metering operator and price cap, fee
  assessment and the energy arbitration board.
- A future follow-on contract of a later billing period carries
  `balance_measured: null` in the contract status.
- Docs: Docker Compose example for your own root certificate `ET_CA_FILE`
  ([#36]).
- The contract card names an announced price step with its date (“from …:
  energy price …”) instead of only the number of prices.

### Fixed

- District heating, basic supply, price steps and pure tax changes got a wrong
  note on the special right of termination under § 41 Abs. 5 EnWG; the term
  warning came for every utility ([#55]).
- Bills from the inbox had no bill date; booking used the day after the period.
- “According to the bill”: editing and saving turned every other item into kind
  “other”.
- Reminders from the inbox (special termination, report a reading) carried
  “{date}” instead of the day in the title since v3.7.0.
- The glossary named the special right of termination without distinguishing
  type of supply and kind of energy.
- **Bonus counted twice** ([#56]): when the billing year started in the middle of
  a month, a bonus from the last day of the old period was counted again in the
  new period's balance up to the last reading, its expected balance and so in the
  suggested advance. Now the day of the credit counts; the bonus column in
  “Contracts & advance payments” shows the same bonus as the balance instead of a
  share of the month.
- A tacitly renewed contract was called “can be cancelled at any time with at
  most one month’s notice”, with a calculated earliest end and “at the last
  prices”. Electricity and gas: the notice period is in the contract (the review
  report proves no general one-month rule); basic supply two weeks (§ 20
  StromGVV and GasGVV); district heating under § 32 AVBFernwärmeV (renewal by
  five years, notice nine months before).
- District heating without an entered notice period: shortly before the end the
  app suggested a switch although the notice period under § 32 AVBFernwärmeV had
  already passed. Now it reminds you of the day nine months before and afterwards
  says that the contract is extended, until when and when the next cancellation
  is possible; an entered follow-up contract takes precedence. “Check switch” no
  longer shows a past “runs until …” for an extended contract.
- Price entries after the end of a renewed contract did not apply; balance,
  forecast and contract card used the last price before.
- A replaced contract was labelled “Ended” next to a future end (now
  “Replaced”); a gap filled by the automatic renewal was called “without a
  contract”.

### Known limits

- **No person has reviewed the report yet.** The sources were read on
  2026-11-03; rows marked “To be checked” (among them the wording of the GasGVV,
  § 309 Nr. 9 BGB, exclusion of the objection procedure) and “Uncertain” (new
  version of the AVBFernwärmeV, EnWG amendment 2026, a determination by the
  Federal Network Agency on the price caps) are open, plus the one-year period
  without instructions on legal remedies counted from notification (§ 58 Abs. 2
  VwGO), the “nine months before expiry” calculation for district heating and the
  list of nationwide public holidays.
- German federal law only, no state laws. The app moves a date only for the end
  of the fee assessment deadline, and only for weekends and nationwide public
  holidays; it does not know state holidays.
- Advance payment: not for water and group contracts. Estimate: needs the
  estimated final reading from the bill. District heating during a renewal:
  the app names the next notice day, but it is not yet under “To do” or in the
  calendar. Metering charge: only from 2026-01-01, not for
  net amounts without a VAT rate. Bonus: no instant bonus.
- The app knows neither the supplier’s address nor the supply address (field in
  the dialog); the letter PDF has not yet been checked in a real window
  envelope. The Pages demo only precomputes the first draft of a letter.
- Household from documents still takes over prices from price changes without
  the date of the letter and does not take over the type of supply.

### Migration

None. The schema stays 1.8.0; all new fields are optional and travel in the
backup, no new pot. The inbox extraction schema rises from 6 to 7 (see above).

### Tests

- **Rights:** `RightsTest`, `RightsServiceTest`, `RightsFieldsTest`,
  `RightsEndpointTest`, `RightsBillChecksTest`, `RightsAdvanceTest`,
  `RightsPriceChangeTest`, `RightsLettersTest`, `InboxPriceChangeTest`,
  `InboxBillRightsTest`, Node suite `rights`.
- **Letters:** `LetterServiceTest`, `LetterLayoutTest` (box protocol in the
  window envelope), `LetterEndpointTest`, `PdfCharsetTest`, Node suite `letters`.
- **Order:** `ContractConflictTest` (M6 rebuilt, calculated by hand, coverage day
  by day), `TenancyResponsibilityTest`, Node suite `assignee`.
- **Docs:** `RightsSourcesDocTest` keeps the review report tied to the code row by
  row (norm, source, date, status), plus deadlines, price caps, thresholds and
  examples, allows only norms from the report on the explanation page and none
  that is uncertain as a fact; `DocumentedThresholdsTest` for the thresholds in
  the guides. Demo: `DemoDataAlignerTest` (deadlines relative to today),
  `demo.test` (note and letter in the Pages demo).
- **After the skeptic run:** `RightsRenewedContractTest` (renewed contracts),
  `BonusPeriodBoundaryTest` (#56, period boundary in the middle of a month),
  `ShowcaseAdvanceHighTest`; after the follow-up check `ContractNoticeFollowUpTest`
  (district heating before the end, follow-up contract, basic supply) and the
  deadline on a working day (Saturday, Sunday, Easter Monday, 3 October).
- 2088 test methods (+192). Every new rule has a counter-check that breaks it:
  430 in 10 packages, all red.

### Lessons learned

- **A legal statement needs a row before it becomes text.** The review report
  stood first in the concept, then as rules in the code, then as a table in the
  docs; a test keeps all three equal. Four notes from earlier releases named a
  provision that does not apply to the case.
- **Two packages, one date.** Inbox and check both created the special
  termination date; now the inbox writes the date onto the price, and only the
  check creates the date.
- **An example in the concept is not a finding in the code.** The rebuilt case M6
  is a nested contract, not an overlap; only the household calculated by hand
  showed this.
- **The renewed contract is the normal case.** Every check looked for the
  contract that is “active on the day”; a contract after its end without
  cancellation was invisible to them, and in real data every contract has an end.
  The skeptic run found this, not the tests: the test data had no renewed
  contracts.
- **An anchor has to suit the app’s renderer.** `<a id>` with an underscore shows
  up as text in the handbook; the anchors are now called `rights-bill-late` etc.

[#54]: https://github.com/Bingerminger/energietracker/issues/54
[#55]: https://github.com/Bingerminger/energietracker/issues/55
[#56]: https://github.com/Bingerminger/energietracker/issues/56
[#36]: https://github.com/Bingerminger/energietracker/issues/36

---

## [3.10.1] — 2026-11-03 — Security fixes in the image

PATCH release without a change to the app. The Docker image of 3.10.0 contained curl/libcurl 8.22.0 and
brotli 1.2.0 although Alpine already offered fixed versions; the scan after the release reported critical
and high findings with an available fix. According to [SECURITY.md](SECURITY.md) such a finding gets a new
image within 7 days and the Home Assistant app a new patch version.

### ⚠️ For existing installations

- **Docker:** pull the new image (`:3`, `:3.10`, `:latest` or `:3.10.1`); Home Assistant shows the app update.
- **Web server without Docker** (Apache, nginx, Synology Web Station): not affected, nothing to do.

### Fixed

- **Image:** the build now takes all Alpine security fixes (`apk upgrade`); this brings curl/libcurl 8.23.0
  and brotli 1.2.1. The PHP base image lagged behind these fixes.
- **Code scanning:** two `js/incomplete-sanitization` findings in a test helper.

### Changed

- **CI:** the Docker job checks that no Alpine package can be upgraded in the finished image.
- **Scan after the release:** results are reported for `main`, so Security shows the state of the current
  release and no longer that of the last weekly rebuild.

### Migration

None. Schema stays 1.8.0.

### Known limits

- busybox and tar have medium findings without an available fix; they no longer appear in the scan (only
  findings with a fix) and are taken over once Alpine fixes them.

### Tests

- 1896 test methods (+1): `ImageSupplyChainTest` holds `apk upgrade`, the check in CI and reporting the scan
  for `main`.

---

## [3.10.0] — 2026-11-03 — Promised and secured

MINOR release without a schema step (stays 1.8.0). 3.10.0 delivers what was
promised in [#36], [#38], [#40], [#41] and [#49] (from discussion [#42]). The
main feature is the **balance in one piece**: the balance card keeps apart what
is measured up to the last reading, what is estimated up to today and what to
expect at settlement, with an honest range for electricity and water too; if one
bill settles two contracts of the same supplier, every view shows the sum.
Energietracker now also reaches Home Assistant over **HTTPS with self-issued
certificates**, and the “To do” sensor names the next appointment. In **billing
years** the overview shows trend arrows, and switching no longer jumps to the
top. In the **cascade** ([#40]) the app bills the remainder per register with
the matching blended price and shows the solar power per branch. The **Docker
image** no longer needs supervisord or Python, is signed and is scanned after
every release. API, CSV format 1, backup format 3.0 and the Docker environment
only grow additively.

### ⚠️ For existing installations

- **Image without supervisord:** a small start script runs nginx and php-fpm.
  If one of the two services fails, the container ends with an error code
  instead of restarting the service inside. It comes back through the restart
  policy: `--restart unless-stopped` with `docker run` (all examples and the
  Unraid template now carry it), `restart: unless-stopped` in Compose (the
  bundled templates already had it), and in the Home Assistant app through the
  **watchdog**, which you should keep switched on. `docker stop` ends at once
  with exit code 0.
- **“Balance on ‹date›” instead of “Current balance”** ([#49]): the balance card
  now only counts up to the last reading and names its day; the figure up to
  today is a line below it and works out what came in since the reading. With
  rare readings the measured balance can have the opposite sign to the figure up
  to today. The “Balance” sensor in Home Assistant stays the figure up to today.
- **One bill across two contracts:** if the contract changes within the running
  billing period at the same supplier, card, Costs & contracts, overview,
  workshop and annual report expect the sum of both contracts, and the advance
  suggestion uses it; if one part is uncertain, there is only a range.
  `projected_end_balance` stays per contract, the sum is in `settle_balance` and
  for Home Assistant in `projected_end_balance_total`.
- **Wider estimate band with rare readings:** the width now comes only from
  measured months and is at least 10 % of the estimated quantity per month.
  Whoever reads once a year sees a clearly wider range than before, and
  electricity and water now have one too.
- **Successor contract from the next cut-off date:** it belongs to no upcoming
  bill. The contract list shows “–” instead of “≈”, `projected_end_balance` and
  `verdict` are `null` there, and its settlement day is the end of its own first
  period.
- **Cascade with HT/NT** ([#40]): the blended HT/NT price (forecast, balance
  estimate, advance suggestion, tariff comparison, workshop) follows the
  remainder per register instead of the measurement; the amounts change
  slightly. With a feed-in register on Z2, energy flow, seasonal performance
  factor and “electricity by role” include the heat pump’s own solar power.
- **Trend arrows:** in billing years they compare the same span of the previous
  period or the same calendar days a year earlier. More than double or less than
  half of the comparison period shows “Check the reading” instead of a
  percentage, in calendar and billing years alike.
- **Analysis baseline date:** the app only suggests “permanently more or less
  consumption” once at least two readings follow the change; a single reading
  with a wrong digit is no longer enough.
- **“Statistical anomaly” recommendation:** a parent meter is checked with its
  own consumption without its sub-meters. A wallbox spike only shows at the
  wallbox, no longer at the house meter.
- **Forecast workshop:** the baseline estimates each month like the balance card
  (with the calibration factor) and is called “Like the balance card
  (calibrated)”; `months[].base_qty` and `base_cost` therefore differ from the
  forecast where the factor is not 1.
- **Errors from third-party services:** if a cloud service refuses or does not
  answer while reading a document, only its reason is shown, without an error
  ID and without “Internal error”; it is logged as `warning` instead of `error`.
  If you filter the log for `error`, you no longer see these cases there.
- **Home Assistant:** the template’s balance sensor carries new attributes
  (`projected_end_balance`, `projected_end_balance_total`,
  `projected_end_range_total`, `measured_balance`, `measured_until`); its value
  stays the same. A template copied earlier gets them with the lines
  `json_attributes_path` and `json_attributes`. The test message reports a
  certificate error with its kind (`tlsIssuer`, `tlsName`, …) instead of
  `network`.
- **Removed:** `scripts/init_data.py` (the old Excel import from v1.0.0, marked
  deprecated since v2.14.0) and `requirements.txt`. The CSV import in the app
  does everything the script did.
- **Signature:** images from 3.10.0 on are signed with cosign; older tags stay
  unsigned. Verifying needs cosign 3 or newer.

### Added

#### Balance in one piece ([#49], discussion [#42])

- **Measured and estimated kept apart:** above the balance card it says
  “Measured from ‹start› up to the last reading on ‹date›”, the columns read
  “Consumed up to ‹date›”, “Advances up to ‹date›” and “Balance on ‹date›”. The
  line “Estimated up to today: …” works out what came in since the reading
  (estimated consumption, standing charge, against advances and special
  payments). Without a measured day the column reads “Balance today
  (estimated)”.
- **Tile and card end on the same day:** the tile reads “Advances ‹start› to
  ‹date›”; with a contract starting on 1 January and no special payments both
  show the same balance. If the card’s balance only starts within the calendar
  year (cut-off date, contract change), the tile says “Balance: see the balance
  card, it counts from …” instead of a second balance.
- **One bill, several contracts:** if the same bill also settles an earlier
  contract of the same supplier, the card names it with its period and balance
  (with “≈” if it is mostly estimated, as a range if it is uncertain), and counts
  measured and up to today across both. Costs & contracts, the beginner
  overview, “Where does my money go?”, the sentence above “Forecast in detail”,
  the heat-limit hint, the workshop, the annual report and Home Assistant show
  the same sum.
- **A range everywhere:** electricity, water and heating types without a
  trustworthy heating model have an estimate width too (“Depending on the
  estimate …”, with too few measured months “Too few measured months, …”). It
  appears on the balance card, the beginner overview, “Where does my money go?”,
  Costs & contracts, in the annual report and its “At a glance”.
- **Workshop like the card:** the forecast workshop’s baseline has the same
  monthly costs as the card’s balance path. Below “Forecast in detail” a
  sentence says by how much the calibration factor shifts the card’s quantities
  (from 2 %).
- **In the showcase and the demo** gas is read twelve days before today, so the
  measured balance and the estimate up to today are both visible; the last step
  of the first-run setup explains the three balances in one sentence.

#### Home Assistant and home network ([#36])

- **HTTPS with your own root certificate:** Home Assistant, text recognition,
  reading in the home network and evcc accept certificates you issued yourself:
  as a file in the container (`ET_CA_FILE`) or under Settings → Expert →
  “Connections in the home network”. The root certificate applies in addition
  to the usual ones, checking stays on. As a fallback, “Do not check
  certificates in the home network”: off by default, with a warning, only for
  addresses in the home network. The system diagnostics name your own root
  certificates.
- **One message per certificate error:** issuer unknown, certificate does not
  match the address, expired, or root certificates not readable, each with the
  matching advice; decided by the error code, not the wording.
- **“To do” sensor shows what is coming:** `/api/todo` also returns `soon` (due
  soon, with the app’s lead time) and `next_upcoming` (the next appointment with
  its date, even if it is not due yet). The state stays the number of due items;
  the template has two new sensors.
- **Expected at settlement in Home Assistant:** the balance sensor carries the
  sum of the bill (`projected_end_balance_total`), the range when the card only
  shows that (`projected_end_range_total`), and the measured balance with its
  day (`measured_balance`, `measured_until`).

#### Billing years on the overview ([#36])

- **Trend arrows in billing years:** the tiles “Consumption” and “Cost (billing
  year so far)” compare from the start of the period up to the last reading
  with the same days of the previous period. If the previous period gives no
  fair comparison (for example after a change of supplier in the middle of the
  year), the arrow compares the same calendar days a year earlier. The tooltip
  names both periods; below 14 days there is no arrow.
- **“Check the reading” instead of ▲ 1,382 %:** if it is more than double or
  less than half of the comparison period, the tile shows a link to the utility
  instead of a percentage, in calendar and billing years and in the beginner
  overview.

#### Cascade ([#40])

- **Feed-in in the cascade:** if the meters behind the grid connection also
  count backwards (2.8.0), the feed-in register of Z2 gets “Feed-in in the
  cascade → feed-in register of” under solar feed-in. It does not count as
  feed-in to the grid. From the differences the app calculates how much solar
  power the household (Z3 − Z2) and the heat pump (Z2 − Z1) use themselves; the
  card “Solar power per branch” under solar generation shows it, with “≈” for
  months from spread-out readings. The heat pump table shows “≈” on electricity
  and no performance factor for such months.
- **“Metering concept” assistant:** in a cascade with solar it creates the
  feed-in register of Z2, gives solar generation (Z3) the code 2.8.0 and draws
  the system behind Z2.

#### Inbox

- **Corrected bill recognised:** extraction reads the invoice number
  (`invoice_number`) and a reference to an earlier bill (`corrects_invoice`);
  extraction schema 6.

#### Image, security and contributing

- **Signed images:** every published image (release and weekly rebuild,
  standard and rootless) is signed with keyless cosign; the SBOM and provenance
  stay attached. How to verify: “Docker operation” and SECURITY.md.
- **Vulnerability scan right after every release.** SECURITY.md names
  deadlines: acknowledgement of a report within 7 days; a critical or high
  vulnerability with a fix gets a new image within 7 days, and the Home
  Assistant app a new patch version so that it fetches it.
- **`AGENTS.md`** for contributors working with AI agents; CONTRIBUTING explains
  ideas (Discussions → Ideas), board, milestones and status labels.
- **Saying thanks:** when the app has just helped (“Check a bill” finds a
  deviation, an appointment is done before its due date, the annual report is
  printed or downloaded), a quiet line with a link to support the project
  appears at most once a quarter per device. No dialog, never in the demo, can
  be switched off (`support_hint`). CREDITS.md has a “Supporters” section.

#### API and data (additive)

- **No new route.**
- **Data:** on solar feed-in meters `cascade_meter_id`; settings `home_ca_pem`,
  `home_tls_insecure` (both admins only) and `support_hint`; environment
  variable `ET_CA_FILE`. No new store in the backup.
- **Responses:** in the contract status `balance_measured`, `settle_balance`,
  `settle_verdict`, `settle_range`, `settle_parts`, `settle_measured`,
  `settle_today`, `settle_uncertain`, `projection_band` also without a heating
  model (with `few_measured`); `/api/summary` per contract
  `projected_end_balance_total`, `projected_end_range_total`,
  `measured_balance`, `measured_until`, `projection_band`, `balance_measured`,
  `settle_balance`, `settle_range`; `periods[].prev_same_span` (with `basis`) in
  the billing periods; `/api/todo` `soon`, `next_upcoming`; `/api/diagnostics`
  `home_tls`; `rest_of.registers` on groups; `/api/pv-summary` `cascade`; heat
  pump months with `estimated`; efficiency `strom.grid_only`; recommendation R4
  `evidence.without_submeters`; `monthly_total[].cost_measured` in the
  utility’s total; in the inbox `replaces`, `correction`,
  `bill_book.data.rebook`, `detail.same_on` and the extraction with
  `schema_version` 6.

### Changed

- **Remainder per register** ([#40]): the app has billed per register since
  v3.9.0 (HT minus HT, NT minus NT, a register below zero does not count against
  the other). New is that the remainder note names each register (“450 kWh, per
  register HT 250 kWh = 400 kWh − 150 kWh · NT 200 kWh = 300 kWh − 100 kWh”,
  `rest_of.registers`) and that the group’s blended price is weighted with the
  remainder per register.
- **Efficiency in the cascade:** with a feed-in register on Z2 the efficiency
  figure still counts the heat pump only with electricity from the grid and
  says so on the tile; seasonal performance factor and energy flow include the
  solar power used directly.
- **Advance suggestion shortly before the bill** ([#38]): the rule stays and is
  now described for amounts due and credits, with “exactly three” payments and
  the installments per year according to the payment plan, including a worked
  example.
- **Switching without a jump** ([#36]): calendar and billing year and the level
  redraw the page in place, without “Loading …”; reading position, focus and
  charts stay, the analysis keeps utility and meter.
- **Image:** without supervisord, Python and setuptools; the scan only reports
  findings that have a fix; `docker/login-action` 4.7.0 ([#50]); PHPUnit stays
  on 11 (PHPUnit 12 needs PHP 8.3).
- **Manual:** balance in one piece in the basics, feed-in in the cascade in use
  case H, HTTPS with your own certificate in the Home Assistant guide, corrected
  bills and opening readings in the inbox, signature and start script under
  Docker operation; new and renewed pictures in both languages.

### Fixed

- **Empty response after a timeout under PHP 8.5:** if PHP set the status line
  itself after a fatal error, the error handler turned a warning into an
  exception while answering, and the response stayed empty. The call dates from
  v2.6.0 and became visible with PHP 8.5, that is in the Docker image. Now an
  error message with an error ID comes back in that case too.
- **A service’s refusal shown as “Internal error”** ([#41]): if a cloud service
  refuses or does not answer, only its reason is shown.
- **Newer OpenAI models when reading documents** ([#41]): if the service refuses
  `temperature` or `max_tokens` and names the parameter, the app asks once more
  without the temperature or with `max_completion_tokens`. Services that take
  both get the same request as before.
- **Expected at settlement with two contracts:** if the contract changed within
  the running billing period at the same supplier, “Expected at settlement” only
  counted the current contract; a bill across two contracts now shows their sum.
- **Heat pump energy flow in the cascade** ([#40], since v3.9.0): it showed the
  whole measurement of the front meter including the household, now its own
  consumption.
- **Balance card with a credit** ([#38]): shortly before the bill it advised
  “no need to raise” the advance even with a credit; now “no need to lower”.
- **“After that … would be right” from an ending contract:** if the contract
  ends at the bill and a successor is entered, the card no longer names an
  ongoing advance from the old prices.
- **Successor contract from the next cut-off date:** it settled on the day
  before it started, with an expected balance of about one day of cost.
- **Opening reading of a bill on the day before:** if the same reading is yours
  up to three days before the bill’s date, the inbox treats it as “already
  there”; until now a second reading with zero consumption was created.
- **Corrected bill in the running inbox:** it was only recognised by its title
  and did not replace a bill that was already booked. Now it replaces the
  recorded bill of the same meter and period including its booking, ticked in
  advance and marked “replaces”; recognised by reference, invoice number, issue
  date or title; a version that is demonstrably older replaces nothing. The
  summary says what changes in the result.
- **Anomaly at the parent meter:** a sub-meter’s spike also showed at the parent
  meter that measures it too. Months in which a sub-meter is not fully measured
  do not count there, and the text names the deducted sub-meters.
- **Labels in billing years** ([#36]): the overview tiles said “last 12
  months” but counted from the start of the billing year.
- **Analysis:** switching between calendar and billing year started again with
  the first utility.
- **One day apart:** the tile in billing years names the day of the reading like
  the card and the overview.
- **A billing year without a name** was labelled twice (“… 31/08/2026–29/07/2027:
  31/08/2026 to 29/07/2027”).
- **Monthly average of the “Cost” tile** counts a started month by its days and
  is left out below four weeks (until now for example “avg €37.40/month” from four
  days).
- **Electricity balance overview** charged the full standing charge in the
  started month.
- **“Created on”** of the result cards in the workshop, scenario print and
  flexibility showed the day before shortly after midnight (UTC instead of local
  time).
- **Code scanning:** three findings (incomplete escaping) in test helpers.
- **TRADEMARKS.md** said Energietracker does not connect to OpenAI; since cloud
  reading (v3.7.0, opt-in) that was wrong, and the providers were missing.

### Known limits

- The balance sensor’s attributes have been checked against the JSONPath
  evaluation Home Assistant uses, but not yet in a running Home Assistant.
  Without a current contract Home Assistant logs a warning on every update; the
  state is correct.
- `ET_CA_FILE` is tested against a real TLS server, in the finished image only
  with the acceptance of this release. The Home Assistant app does not offer `ET_CA_FILE` as an option;
  the setting in the app is enough there.
- With a TLS library other than OpenSSL the app reports a name mismatch as a
  general certificate error.
- In the cascade the efficiency figure counts only grid electricity for the heat
  pump; seasonal performance factor and energy flow include the solar power. The
  app calculates one cascade point (Z2); several meters behind Z1 with their own
  feed-in and the inverter’s own consumption at Z3 are not calculated
  separately. Across a gap in the readings the seasonal performance factor is
  exact; months without measured solar power show no performance factor of their
  own.
- “Forecast in detail” shows the forecast without the calibration factor, the
  workshop’s baseline uses it; a sentence names the difference from 2 %.
- If two contracts overlap according to their entries (an old one runs past the
  start of a new one), the app does not warn yet; contract list and billing year
  treat the old one’s end differently.
- The thank-you hint remembers its day per device in the browser; in a household
  with several devices it can appear once a quarter on each.

### Migration

None. The schema stays 1.8.0; new fields are optional, no new store in the
backup (the new settings live in `settings.json`; a root certificate is not a
secret and is part of the backup). The **inbox extraction schema** goes from 5
to 6: a document read before 3.10.0 keeps its extraction; on the next re-read
the cache misses once, and only then do invoice number and reference come in.
For Docker: set the restart policy (see above).

### Tests

- **Balance:** `BalanceMeasuredTest`, `PeriodEndEstimateTest`, `SettleSumTest`,
  `SummarySettleTotalTest`, `ProjectionBandRatesTest`, `OneProjectionTest`,
  `ScenarioServiceTest`, Node suites `explainer`, `chart`, `ha-snippet`.
- **Billing years and interface:** `SameSpanTrendTest`, `ReadingCheckTest`,
  `SupportHintSettingTest`, Node suites `router`, `lists`, `release-notice`,
  `scenario`.
- **Home network and errors:** `HomeTlsTest` and `HomeTlsEndpointTest` against a
  real TLS test server with a CA generated in the test, `OpenAiParamRetryTest`
  with recorded invented answers, `ErrorHandlerTest`, `ErrorHandlerFatalTest`
  against a real `php -S`.
- **Cascade:** `CascadeFeedTest`, `CascadeFeedEstimatedTest`,
  `MeteringConceptServiceTest`, `FlexibilityInsightTest`, Node suite
  `metering-concepts`.
- **Corrections:** `InboxStartReadingTest`, `InboxBillCorrectionTest`,
  `AnomalyParentRestTest`, `EvaluationDetailsTest`.
- **Image:** `ContainerStartTest` (start script with stand-in services under
  `/bin/sh`), `ImageSupplyChainTest`, `TrademarksTest`; in CI a step that stops
  both image variants and ends a service.
- **Documentation:** `DocumentedThresholdsTest` binds the numbers of the new
  sentences to the code (lead time, horizon, trend arrow limit, calibration
  sentence, monthly average, home network ranges, kinds of certificate error);
  `ContainerStartTest` looks for the restart policy in every example of the
  documentation. Tests recalculate the worked examples of the basics with the
  app.
- 1895 test methods (+133). Every new rule has a counter-check that breaks it:
  300 in 8 packages, all red.

### Lessons learned

- **A balance needs its date.** With rare readings “Current balance” was a
  figure months old, and the estimate up to today had no word of its own. Now
  every figure names its day, and the line up to today works it out.
- **The width followed the reading density, not the uncertainty.** Evenly
  spread months hardly scatter, so whoever read once a year got the most
  certain statement. This was found with an invented household with rare
  readings, not with the sample data, which is read monthly.
- **A sum has to reach every view.** The sum of two contracts first appeared in
  five places and not in several others, one of them with the sentence “like
  the balance card”. Since then all views read the same function.

[#36]: https://github.com/Bingerminger/energietracker/issues/36
[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#40]: https://github.com/Bingerminger/energietracker/issues/40
[#41]: https://github.com/Bingerminger/energietracker/issues/41
[#42]: https://github.com/Bingerminger/energietracker/discussions/42
[#49]: https://github.com/Bingerminger/energietracker/issues/49
[#50]: https://github.com/Bingerminger/energietracker/pull/50

---

**Marketing sentence:** One balance, one truth: Energietracker shows what is
measured, what is estimated and what to expect at settlement, with an honest
range, reaches Home Assistant over HTTPS with your own certificate and comes as
a slim, signed image.

---

---

## [3.9.0] — 2026-10-27 — Every contract pays only its share. Metering concepts, Home Assistant and the contract from the bill

MINOR release without a schema step (stays 1.8.0). 3.9.0 contains what was
announced as 3.7.1 (GitHub [#38]) and 3.8.0 ([#36]); those numbers are dropped.
New are **metering concepts** ([#40]): if a sub-meter has its own contract, the
parent meter only bills the remainder, a cascade with heat pump, peak/off-peak
and solar can be set up, registers carry their OBIS code, and an assistant with
diagrams creates it all. Energietracker **reports to Home Assistant by
itself**: deadlines, reminders, warnings and new mail, plus a “To do” sensor. An
annual bill turns into the **contract with prices and advance payment plan**,
for water with payments every two months too. The **heating limit** shows where
it matters, a **mistyped meter reading** stands out, and balance card, annual
report and forecast workshop calculate from **one** projection. Plus: household
from documents on an existing household, people in the household without
sign-in, a setup assistant with drawings and a pass through the whole
interface. API, CSV format 1, backup format 3.0 and the Docker environment only
grow additively.

### ⚠️ For existing installations

- **Remainder billing on the parent meter** ([#40]): if a sub-meter has its own
  contract (or bills through its group’s group contract), costs, contract
  amount, balance, forecast, tariff comparison, bill check and annual report of
  the parent meter only bill the remainder from that contract’s start. Up to
  3.7 the sub-meter’s amount was paid through both contracts, and the monthly
  total of costs did not include the sub-meter: costs drop on the parent meter
  and rise in the total of the utility. Efficiency, seasonal performance factor
  and “electricity by role” use each meter’s own consumption. A sub-meter
  without its own contract stays a breakdown.
- **Balance over the running billing period:** balance card, Costs &
  contracts, annual report, “Where does my money go?” and forecast workshop
  calculate a running contract over the running billing period, even without a
  recorded bill. Up to 3.7 the card counted from the contract start without a
  bill and the workshop the billing year; both named different balances. The
  settlement date is the **last day** of the period everywhere (`settle_on`, for
  example 31 December instead of 1 January). If fewer than three advance
  payments are left before the bill, the card no longer suggests a catch-up
  amount (`suggested_advance` is then `null`, `suggestion_withheld: "short"`),
  but the advance that fits going forward.
- **Advance payments of the measured days:** the “Advances” tile and the monthly
  table count the advance pro rata by day in the first and last month of a
  reading series (`advance_measured_eur`), no longer in full.
- **Interpolated by days too:** a month also counts as interpolated if fewer
  than half of its days come from intervals of up to 45 days
  (`measured_day_share`). For meters with few readings, deviations,
  recommendations, heating model and forecast can change; monthly values and
  costs stay.
- **Forecast:** a calendar month without its own history comes from the
  heating model instead of the regression of monthly totals; if the model is
  not reliable, with the measured summer base load (`heat_model_summer`),
  otherwise from interpolated values, which for heating only count from
  intervals of up to 62 days. Where the segmented model or the sigmoid is flat,
  the measured seasonal value applies. Without a weather link (electricity,
  water) and without twelve measured calendar months the annual amount follows
  the consumption of the last 365 days (`level_last_year`). Forecasts of heating
  utilities, especially with the segmented model, and of electricity with few
  readings change. The display names the effective share of the heating curve
  (`blend_effective`).
- **Heating limit suggestion** ([#38]): smoothed over 1 °C, without limits where
  the fit drops many months or overestimates May to September, with a range;
  the suggestion is the limit that changes least. Suggestions may shift
  compared with 3.7, mostly 0.5 to 1 °C upwards. The base-load check measures
  the model’s own base load for the lower bound; at very high heating limits the
  quality gate now fails where it narrowly passed up to 3.7. Recurring months
  are a pattern and no longer a recommendation.
- **Solar energy flow:** the measured feed-in is no longer capped at the
  interpolated generation (`flows.pv_grid`). The “Solar power” block of the
  annual report takes all amounts from one period and compares whole years
  only.
- **Future contracts** show the unit price and advance of their start instead
  of “–” (API `null` before).
- **Inbox:** the browser joins a PDF’s text layer by the position of the
  characters; lines drawn backwards and pieces without a gap give a different
  text than before. The reading carries `schema_version` 5; a document read
  before keeps its reading, “Read again” asks with the new text layer. A reading
  code only applies to the reading right before it: of “old reading … I · new
  reading … S” only the new reading is created as estimated. If no contract at
  all applies at the meter, “Create contract … from this bill” is pre-selected.
- **Household from documents:** prices, advance payments and bills of a contract
  that does not exist yet only go with it. A selection without its contract is
  now refused by `POST /api/inbox/draft/apply` before anything is written
  (`400 errors.inboxDraft.needs.contract`); up to 3.7 the entries failed one by
  one, and a bill was created without a contract.
- **Watched folder:** the app now also reads it without anyone opening it, at
  most every five minutes after any request (in the Docker image the health
  check asks every 30 seconds).
- **Home Assistant app:** it now requests `homeassistant_api` (for notifications
  through the Supervisor) and the `/share` folder with write access. The watched
  folder lives there under `/share/energietracker/posteingang`. Notifications
  stay off until an admin switches them on.
- **People:** without sign-in, Settings → Access no longer shows a list of
  people; they are under Household & building. The water field “People in the
  household” is called “Number of people”.
- **Catalogues:** new keys in all seven languages; changed among others
  `assignee.noPeople`, `settings.users.noAccessHint`,
  `settings.field.wasser_personen_anzahl.label`, `inbox.empty` and the card
  titles of the settings (icon no longer in the text); removed
  `settings.users.hintOff`, `settings.users.deleteHintOff`,
  `contracts.water.apMonthly`.
- **No new outbound connection without your doing:** notifications only go to
  the address an admin enters; an address outside the home network only with
  `https://`.

### Added

#### Metering concepts ([#40])

- **Remainder billing on the parent meter:** a sub-meter with its own contract
  is deducted day by day, only on days on which its contract runs. The meter,
  its contract and “Check the bill” say how it was calculated (“300 kWh =
  500 kWh measured − 200 kWh heat pump”). If sub-meter readings are missing,
  the app carries its latest daily rate forward for up to 92 days and says so;
  if it measures more than the parent meter, no negative remainder is billed,
  and a note asks you to check the readings. When you create a contract on a
  sub-meter, a sentence says what changes on the parent meter. Not for water
  (there the garden meter deducts through the waste water).
- **Cascade with heat pump, peak/off-peak and solar:** described and calculated
  as use case H; roles follow each meter’s own consumption (the heat pump in
  front as the remainder, the household behind).
- **Registers with OBIS code** (1.8.0, 1.8.1, 1.8.2, 2.8.0) on the meter. Home
  Assistant (meter number plus code) and the inbox assign readings of the same
  meter number to the matching register, a feed-in register to the solar
  feed-in.
- **Assistant “Set up metering concept”** in five steps: what is connected to
  the electricity supply, how the meters are connected (diagrams for two meters
  side by side, a sub-meter behind, a cascade or one meter for everything),
  which meters and which contracts there are. It creates meters, registers,
  groups and contracts, assigns existing meters instead of creating them twice,
  leaves running contracts as they are and saves the current state first. A new
  meter gets its installation day and the reading at installation as its first
  reading. Reached from the meters page, Settings → Utilities & billing and the
  setup assistant.
- **Right at the start:** whoever picks electricity and solar in the setup
  assistant gets the step “How are your meters connected?” with a diagram: “One
  meter per utility” is pre-selected, “Another layout” opens the assistant at the
  end.
- **In the showcase and the demo:** the sample household “Just look around
  first” has a heat pump with its own two-rate meter (peak/off-peak) and a group
  contract behind the main meter; the main meter visibly bills only the rest. In
  the public demo the assistant leads up to the summary with pre-computed
  previews; creating is locked there.

#### Notifications to Home Assistant ([#36])

- **Energietracker speaks up by itself:** due appointments, deadlines and other
  “To do” items, warnings and new documents in the inbox, each message only
  once (a new stage such as “overdue” is a new message), at most five at a
  time, in the installation’s language. No schedule of its own: the check runs
  once a day from the time set, after the answer to the first request after it.
- **Three ways:** in the Home Assistant app through the Supervisor without
  setup, otherwise by webhook (with a ready-made automation) or with address
  and token. Settings → Integrations: events, time, “Send a test message”, last
  delivery. Webhook ID and token stay on the server, not in the settings and
  not in the backup.
- **“To do” sensor:** `GET /api/todo` with count, overdue items, the next item
  and up to 50 items, with a template; every new kind of item counts.
- **Watched folder** in the Home Assistant app under `/share` (reachable through
  the Samba share), new environment variable `ET_INBOX_DIR` for a place of your
  own.
- **Supplier mail by email** through Home Assistant’s IMAP integration
  described; a HACS integration is in preparation.

#### Contract from the bill

- If no contract applies at the meter in a bill’s period, the inbox creates it:
  supplier, contract account, start, **prices per section gross** (rate read per
  component, never guessed), basic and provision price as the standing charge,
  energy tax and CO₂ price within the unit price, with a visible breakdown; for
  water all three components. In the same pass the bill belongs to the new
  contract and is booked; without the contract booking is locked. A contract of
  the same supplier that ends earlier gets a follow-up contract as an offer.
- **Advance payments every two or three months or on fixed dates** for every
  utility: rhythm and dates from the bill, in the contract form as “Rhythm”.
  Calendar balance, advance suggestion, forecast, balance history, billing
  year, “Check the bill” and the key statement count per due date. Monthly
  stays as before.
- **Waste water** with a standing charge of its own.
- **Evidence check:** spaced digits (“3 1 5,5 9 €”) as one number; a reading
  code applies to its own reading; a reading from a document that does not fit
  between your own is not pre-selected and names the neighbour; a reading you
  reported, which the supplier dates to the end of the period, is “already
  there”, and “Check the bill” calculates up to your reading day. The cloud
  repeats a truncated answer for PDFs too.

#### Heating limit where it matters ([#38])

- **“Adjust the heating limit” under “To do”** when the heating model fits much
  better with a different limit: before and after, the effect on the expected
  balance and advance payment, “Apply (this meter only)” with undo and “Not now”
  until the next measured month. The same note on the balance card, forecast
  and workshop when their estimate is uncertain because of a poor fit. At every
  level; Home Assistant counts the entry.
- **Heating limit in the meter form**, also for heating oil, pellets and meter
  groups.
- **Summer reference** of the base-load check independent of the limit being
  checked (announced as 3.7.1); the suggestion must not overestimate the
  summer; `/forecast` takes `?hdd_base=` like `/consumption`.
- **Recurring months** (such as every April below the expectation) as one line
  in the analysis.

#### Check intermediate readings

- A wrong reading between two correct ones silently moves consumption from one
  month to the next. The app finds such readings, also several in a row with
  the same error, and asks under “To do”: “check the reading of …”, with
  measured against expected and its guess. “Reading is correct”, “Only for the
  bill” or “Correct it”, all with undo. If consumption before and after does
  not add up at all, it asks even without a common offset. Recurring seasons do
  not count as an error.
- **Only for the bill:** bill check, billing year, costs and balance use the
  reading, monthly values, heating model and forecast skip it; the consumption
  in between is spread by the weather.
- **Readings entered twice** with “Delete one”, and the **note on the baseline
  date** when consumption stayed on a different level for a year or more (“Set
  baseline date here” or “Not now”).
- In the list of readings the marks UNUSUAL, DUPLICATE, VERIFIED and BILL ONLY.
  No number changes until someone marks a reading.

#### Evaluations that say how certain they are

- **Energy flow** with “≈” on estimated amounts, the period covered and
  contradictory months; solar table with “!” and “*”.
- Monthly values interpolated by days too, estimates named in the number of
  readings (“8 readings and 1 estimate”), each meter with its own last reading
  date, “Cancellation confirmed?” instead of “Cancel soon” for a recorded switch,
  “Notice period not entered” instead of “Cancel at any time”, “about” without
  cents, years in the annual report from the first reading.

#### Household from documents on an existing household

- The draft takes over the one active meter of a utility and adds number and
  market location, recognises recorded contracts without a number too and never
  pre-selects what is already there (announced as 3.7.1).
- The same contract is recognised even if a later tariff confirmation was filed
  first or the start is only settled by the first bill. The brand’s
  confirmation and the municipal utility’s supply start letter a few days apart
  are one contract. With the same start and another supplier name the draft
  asks “the same supplier?”.
- **Reading behind a web server with a short time limit:** after a `504` the
  interface waits for the saved result instead of showing an error (announced
  as 3.7.1).

#### People and interface

- **People in the household without sign-in:** under Settings → Household &
  building you add, rename and delete people, at every level. They can be
  chosen under “Responsible”; a later account with the same name takes them
  over.
- **Setup assistant with drawings** for each step and each sample household,
  and the empty overview too; one shared basis for drawings and diagrams, light
  and dark.
- **Environment name as a badge** next to the logo (Settings → General), such as
  “TEST” for a test installation (announced as 3.7.1).

#### API and data (additive)

- **Routes** (186 → 195): `GET /api/todo`, `GET`/`PATCH /api/homeassistant/notify`,
  `POST /api/homeassistant/notify/test`, `POST /api/metering-concept/preview`,
  `POST /api/metering-concept`, `GET …/meters/{id}/heat-limit`,
  `GET …/meter-groups/{id}/heat-limit`, `GET …/meters/{id}/reading-checks`;
  `POST /api/users` with `has_account: false`.
- **Data:** on the meter `obis`, on tanks and meter groups `hdd_base_temp`, on
  readings `is_verified` and `is_billing_only`, in the advance payment plan
  `every_months` and `due_dates`, for water `schmutzwasser.base_prices`, on bills
  `end_reading_on`; settings `ha_notify_*` and `env_name`; environment variable
  `ET_INBOX_DIR`. No new store in the backup.
- **Responses:** `rest_of`, `billed_kwh`, `bridged`, `measured_day_share`,
  `advance_measured_eur`, `cost_measured`, `advance_dates`, `settle_on`,
  `billing_period`, `advance_ongoing`, `suggestion_withheld`,
  `successor_switch`, `blend_effective`, `current_advance_every_months`,
  `next_advance_dates`, `utility_label` in `/api/summary`, agenda kinds
  `heat_limit`, `reading_check`, `reading_duplicate`, `level_shift`; the inbox
  reading with `schema_version` 5.

### Changed

- **Recommendation “statistical anomaly”:** only appears when the same month of
  an earlier year is measured (a heating month compared with summer is no
  anomaly), once per meter group and with the meter name when the utility has
  several meters. For new meters it therefore appears only after a year.
- **Interface:** no more horizontal scrolling under Access and in the header on
  the iPhone, all buttons 44 px on touch, the assistants’ footer centred,
  consistent empty states and card titles; “Where does my money go?” shows its
  bars without motion too, and the balance card’s range uses text size on the
  phone.
- **Handbook:** use case H (cascade), remainder billing in the meter topology,
  “Check a reading” in the basics and in “Ticking off notices”, notifications in
  the Home Assistant guide, contract from the bill in the inbox guide, new and
  renewed images in both languages, the limits of every new calculation named
  openly.

### Fixed

- **Sub-meters** ([#40]): since v3.1.0 the docs promised that the household
  meter’s contract bills only the remainder when the heat pump has its own
  contract behind it. The app never calculated that; now it does, and a test
  holds the example of the docs.
- **Balance card and workshop** named different balances and settlement dates
  without a recorded bill; dates lay one day after the period.
- **Shortly before the bill** the card suggested a catch-up amount that put the
  shortfall on one or two payments (in the test household €208 instead of €75).
- **Energy flow and annual report** capped the measured feed-in and compared
  part years (known limits of 3.7.0).
- **Forecast:** months without history all got the same level with the
  segmented model (May = July), summer months below the break point 80 % of it;
  the display named an 80 % share of the heating curve although every month used
  the seasonal profile.
- **Meter group:** its expectation came from the first member instead of the
  heating model of the sum; quality gate, deviations and suggestion of a group
  were wrong.
- **Household from documents:** the same contract showed as a new contract with
  an overlap when a later tariff confirmation was filed first; a bill without
  its contract booked its result on the contract that was running then.
- **Water:** the balance card said “(0 kWh)” instead of the m³.
- **Base-load check** not monotone in the heating limit (follow-up measurement
  for [#38]).
- **Reading from a document:** a reading that does not fit between your own
  readings is no longer pre-selected, and the note names the neighbouring
  reading. A reading you reported yourself, dated by the supplier to the end of
  the period, is recognised as already there; “Check bill” then counts up to the
  reading day. A rounded reading on the bill is not a conflict.
- **Advance in a rhythm:** balance card, workshop and report compared the
  suggestion with the monthly amount instead of the instalment. With advance
  payments every two months the suggestion would have come out at less than half.
- **Contract from the bill:** the advance payments already paid according to the
  bill did not reach the app, so the billing year and the report showed far too
  high an additional payment. The suggestion now adds them as a plan line.
- **One uncertainty everywhere:** overview, workshop and annual report name the
  same range as the balance card; the traffic light says “estimate uncertain”
  when it is. After applying a heating limit the card shows “≈” with the spread
  by weather instead of an amount to the cent.
- **Balance card with a poorly fitting heating model** uses reliable values like
  the forecast; summer months used to get the base price only.
- **Check readings:** after “Only for the bill” new findings came out of the
  bridged state; readings entered twice now share the decision.
- **Annual report:** partial years were compared like full years (CO₂, litres per
  person and day, kWh per m²), the cost breakdown did not add up, and “Adjust
  advance” came first for a contract about to end.
- **Change of supplier:** the billing period ends with the contract instead of the
  old reference date, without stub periods.
- **Rest billing visible:** tile and monthly table show the billed quantity. The
  assistant says from when the house contract only bills the rest and asks for
  the installation date.
- **Heating limit note** names the last day of the period and a range from the
  smaller to the larger amount; beginners see a short sentence without jargon.
- Plus wording from the sceptic run: reason for the baseline date per utility,
  the wallbox sentence only with a wallbox, assumed living area and number of
  people are named, water sections show their costs, “No contract” instead of
  “0.00 €”.
- **Annual report, traffic light:** it took the balance of a recorded follow-up
  contract and said “advance payments fit” while the running contract expected
  clearly more; now only running contracts count, and a large credit reads
  “advance payments higher than needed”. Ranges in the report also run from the
  smaller to the larger amount.
- **Average unit price** counted months without a contract and came out too low.
- **Advance plan from the bill:** up to the first new due date a note says that
  no advance is entered, instead of a silent 0 €. A truncated reading on the
  bill is not a conflict.
- Smaller points: beginners also see the short heating limit sentence at the
  balance card, the overview shows the new values right after “Apply”, the
  efficiency tile names the row without a class, and a sentence below the
  monthly table explains why monthly values and the billed quantity differ.
- **Group contract at its members** (since v3.1.0): “Costs & contracts” showed
  “No running contract” with “Add contract” at the meters of a group, and “Do I
  get money back?” did not know the group contract. Now the members share one
  row with the group contract, its balance counts once; `/api/summary` returns
  `group_contract` per member.

### Known limits

- Within a reading interval the app spreads evenly per day, not by the weather
  (only across a reading “only for the bill” by the weather).
- The ways through the Supervisor and the `/share` folder of the Home Assistant
  app and the email way through IMAP are tested against a mock Home Assistant,
  not yet in a running one; the HACS integration is not published.
- MiSpeL (storage with grid and solar power) is only a note in the docs and is
  not calculated yet.
- The check of intermediate readings is deliberately cautious and misses small
  offsets; with a poorly fitting heating model it only reports large ones.
- Bills of a municipal utility without a shared number or word with the brand’s
  confirmation still form a contract of their own in the draft (as a question,
  not pre-selected).

### Migration

None. The schema stays 1.8.0; new fields are optional, no new store in the
backup. Webhook ID and token of the notifications live in a file of their own
and are deliberately left out. Notifications are off until an admin switches
them on.

### Tests

- **Metering concepts:** `SubmeterRestBillingTest`, `SubmeterRestConsumersTest`,
  `SubmeterRestProjectionTest`, `SubmeterRestDocsTest`, `CascadeMeteringTest`,
  `InboxRegisterTest`, `MeteringConceptServiceTest`, Node suite
  `metering-concepts.test`.
- **Home Assistant:** `HomeAssistantNotifyTest` and `HomeAssistantEndpointTest`
  against a mock Home Assistant over HTTP, `InboxFolderTest`.
- **Contract from the bill:** `WaterBillContractTest` (end to end with a hand
  calculation), `AdvanceRhythmTest`, `InvoicePricesTest`,
  `HouseholdDraftAdvanceRhythmTest`, `WaterContractDocsTest`, `RhythmPaidSumTest`.
- **Evaluations:** `OneProjectionTest`, `SolarFlowHonestyTest`,
  `ForecastLevelTest`, `EvaluationDetailsTest`, `BillingWindowTest`.
- **Heating limit:** `HeatLimitFollowUpTest`, `ForecastMissingMonthTest`,
  `ForecastFlatRegressionTest`.
- **Check a reading:** `ReadingCheckTest`, `ReadingCheckDocsTest`.
- **Draft, people, interface:** `HouseholdDraftExistingContractsTest`,
  `PersonWithoutAccountTest`, Node suite `illustrations.test`.
- **Docs:** `DocumentedThresholdsTest` ties the figures of the new guides to the
  constants.
- 1761 test methods (+284). Every new rule has a counter-check that
  breaks it: 599 in 9 packages, all red.

### Lessons learned

- **A promise without a test stayed wrong for three releases.** Remainder
  billing on the parent meter had been in the docs since v3.1.0; the app never
  calculated it. Since then tests check the examples of the docs by calculating
  the same figures with the app.
- **One projection instead of two.** Balance card and workshop calculated the
  same figure over different periods and visibly contradicted each other. Now
  every view reads the same fields of the contract status.
- **Caution is a decision.** The check of intermediate readings reports nothing
  for any sample household and misses small errors in return. That was measured
  on made-up households with built-in errors, not on the app’s own model alone.

[#36]: https://github.com/Bingerminger/energietracker/issues/36
[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#40]: https://github.com/Bingerminger/energietracker/issues/40

---

**Marketing sentence:** A heat pump on its own tariff, an annual bill in the
inbox or a deadline coming up: Energietracker bills every contract only for
what it really measures, creates the contract from the bill and speaks up in
Home Assistant by itself.

---

## [3.7.0] — 2026-10-22 — Mail from your supplier. Reading and managing documents automatically

MINOR release without a schema step (stays 1.8.0): an **inbox for supplier
mail**. File a PDF, have it read — by an AI in your own home network or,
experimental and only with an opt-in, by a cloud service —, check every detail
against its quote and take it over with one click into contracts, meters,
bills and readings. A stack of letters becomes the whole household; in
day-to-day use every letter says what it means and what to do now, mail also
arrives by shortcut, folder or email, and every contract and meter has a file.
Plus: monthly values say whether they are measured or spread between two
readings (GitHub [#37], [#39]), a quality gate for the heating model with a
suggested heating limit ([#38]), an advance payment suggestion that states its
uncertainty, experience levels that follow the household, responsible people
on meters and contracts, the follow-ups to [#33] and [#35], and dialogs for
keyboard and screen readers. API, CSV format 1, backup format 3.0 and the
Docker environment only grow additively.

### ⚠️ For existing installations

- **Costs without bonus** ([#33]): the “Costs” tile shows the costs without
  the bonus, and the bonus has its own line below; only the balance includes
  it. The API (`cost`) stays as it was.
- **Water with advance payments:** water contracts with an advance payment
  plan now have a calendar balance like gas and electricity. Balance and
  expected final balance may differ from 3.6.0.
- **Interpolated months** ([#37], [#39]): months that come from a reading
  interval of more than 45 days no longer count as measured. For meters with
  few readings, expectation, adjusted consumption, anomalies, recommendations,
  forecast and the balance estimate to date can change; monthly values, costs,
  advance payments and the balance up to the last reading stay the same.
  Recommendations only come from the last 24 months.
- **Summer forecast:** in summer the measured seasonal value applies instead
  of the heating curve. Forecast, quantity for comparison portals and the
  annual report’s forecast can change (bug fixed, see “Fixed”).
- **Advance payment as a range:** when the estimate is uncertain, the balance
  card gives a range with the reason instead of an advance payment, and
  `suggested_advance` is `null` — also in the Home Assistant sensor.
- **Superseded contracts:** if a follow-up contract begins while the old one
  is still running, the old one counts advance payments, standing charge and
  balance only up to the day before. Its balance can change considerably.
- **Booking without falling back:** “Book as special payment” no longer takes
  the newest contract when none applies at the end of the period, but the
  contract of the period, or refuses (bug fixed, see “Fixed”).
- **“Check bill”** knows the verdict “no prices” and takes a reading on the
  last day as a boundary reading instead of an estimate; the calculation is
  unchanged, the verdict says “check” less often.
- **Short remainders** ([#33]): a remainder under 14 days between settlement
  date and change of supplier joins the neighbouring period. Boundaries and
  names of billing periods can shift, the totals stay the same.
- **Experience levels:** eleven parts of pages moved one level down because
  they belong to the household rather than to expert knowledge; beginners and
  experienced users see more.
- **Dialogs** open with the focus in the first field instead of on “×”;
  confirmations start on “Cancel”.
- **Climate normal:** so that it covers heating limits from 6 °C, the app
  fetches a stored climate normal from Open-Meteo once more at the next
  weather sync — the same request as on first start.
- **Folder `posteingang/`:** when an admin starts the app (without sign-in,
  that is everyone), it creates the watched folder in the data directory.
  Nothing in it is ever deleted.
- **No new outside connection without your doing:** locally, the service
  entered for text recognition reads; the cloud path stays off until an admin
  switches it on.

### Added

#### Household from documents

- **One draft across all documents:** file your supplier mail and have it
  read — instead of one list per document you get a draft of the whole
  household: meters, contracts with their price chain and advance payments,
  readings, bills with booking, gas conversion and reminders. You only check
  what is doubtful; one click takes over the rest through the same services and
  checks as manual entry, and the app makes a backup first. The draft grows
  with every document read, and taking it over again changes nothing.
- **Meters and supply relationships:** meters come from meter number and
  market location; a new number at the same metering point becomes a meter
  swap, the empty default meter is reused, and a meter with nothing attached
  is not created. Documents belong together by contract or customer number or
  by the same supplier spelt differently (legal form, “Stadtwerke”, a brand of
  a supplier).
- **Contracts from every letter:** start from the contract confirmation, the
  supply start letter or the first bill, end from the cancellation, the final
  bill or the day before the following contract; the advance payment is not a
  required field but an open point. Prices from confirmation and price change
  form the chain, and a bill’s price confirms it (gross against gross) or shows
  up as a finding. A corrected bill replaces the earlier version.
- **Cross-checked across the documents:** closing equal to opening reading
  becomes one reading, gaps and overlaps between contracts stand out,
  documents with the same content count once. “Still missing” names what the
  mail does not provide — such as prices for a section or the final reading of
  the old meter —, with a link to the field.
- **Setup assistant:** three ways at the end — from documents (recommended,
  with the documents that help for your household), by hand, or with sample
  data. “Set up reading” opens the “Reading documents” card as a dialog, in
  the assistant as in the inbox.

#### Mail in day-to-day use

- **Inbox** at every level, in the navigation and as “File supplier mail” in
  the Add sheet: pick a PDF or drag it in, on the iPad from the Files app. The
  same file is recognised by its checksum, the same letter in another file by
  its content after reading (“Probably the same document as …”). Without an AI
  it stays a place to file; “Enter by hand” opens the matching form with the
  document next to it.
- **Preview next to the document:** assignment to utility, meter and contract
  prefilled and changeable, comparison with your data (new, already there,
  conflict, overlap). Only what you tick is taken over, through the same checks
  as manual entry: readings, bill and special payment, new advance payment, new
  contract with prices, bonus, notice periods and numbers, price change with a
  reminder for the special right of termination, cancellation, start of
  supply, meter swap, conversion factor and calorific value for the gas
  conversion ([#35]). Afterwards the document is attached to the record as a
  receipt, the history says “Taken over from a document”, and taking it over
  again changes nothing.
- **What does this mean for you?** One sentence, one figure, one button per
  document. For a price change the extra cost per year from your own forecast
  and the way to the tariff comparison when an offer saves money; a bill is
  checked as you take it over (“matches” or “is … higher than your own
  calculation”, with the reason); a new advance payment is set against the one
  that brings the bill to zero; a cancellation without a follow-up contract
  gets a reminder before the end; a meter reading request becomes a reminder
  for the person responsible and leads straight to entering the reading; a
  meter swap opens the swap dialog prefilled; a payment reminder gets a
  reminder of its own.
- **Many at once:** “Read all” works through the documents one by one,
  resumable and cancellable; afterwards the review list shows only the flagged
  fields.
- **Mail without a browser:** a shortcut “Share → Energietracker” for iPhone
  and iPad with an API key that can only file documents (new scope “inbox
  only”); a watched folder `posteingang/` in the data directory (NAS share,
  Docker volume) — PDF by content only, no symbolic links, files move to
  `übernommen/` or `fehler/`, nothing is ever deleted; email attachments
  through Home Assistant’s IMAP integration (guide). In the Home Assistant app
  the folder cannot be reached; shortcut and email work there.
- **A file per contract and meter:** all documents in one place — taken-over
  mail, bills with PDF, receipts, reading photos —, with key message, filter
  and search. Contract card and bill name their receipts by file name.
- **“Report meter reading” reminders** lead straight to entering that meter’s
  reading.

#### Reading locally or in the cloud (experimental)

- **Local by default:** an AI in your own home network reads, the text
  recognition service (Ollama or OpenAI-compatible), recommended `qwen3.8`
  with about 18 GB of memory. First the type, then that type’s fields, each
  with value, verbatim quote and page. Pages with terms and conditions are not
  sent, with Ollama the app fits the context window to the length of the
  document and asks once more with a larger answer budget if an answer is cut
  off at the window (the same with the OpenAI-compatible service), and the
  result is cached per document, model and schema. The
  home-network rule of text recognition applies, checked on every call; the
  browser reads the text layer (PDF.js, bundled), and it is not stored.
- **What is read:** bill, contract confirmation, price change, cancellation
  and start of supply; meter swap, meter reading request and advance payment
  change with every field checked; payment reminders, withdrawals and anything
  else are recognised and filed.
- **One “Reading documents” card** under Settings → Expert with the switch
  Local | Cloud; the choice applies to the whole inbox. “Local” shows address
  and interface (the same as for meter photos), text model, time limit and
  “Check connection”.
- **In the cloud as an opt-in:** Claude (Anthropic) gets the PDF and returns
  the quote verbatim with its page; OpenAI, Mistral, OpenRouter, Google Gemini
  or your own OpenAI-compatible `https://` address get the text. You pick the
  model from the service’s list. Off until an admin switches it on; before
  every reading the app names the service, its destination and what goes out,
  and the queue asks once per run. All cloud paths are marked experimental
  until there is feedback from real use.
- **What goes out and what does not:** every document you have read in the
  cloud leaves your home network; the chosen service sees its whole content and
  processes it under its own terms. Only the document, the reading instructions
  and the key for signing in go out — no meter readings, contracts, settings or
  other household data. The “Reading documents” card says so in its “Cloud”
  view and in its status, and so do the inbox and the guide.
- **Key and connection:** the API key stays on the server — never in the
  browser, the backup or the log — and belongs to its service. The cloud path
  rejects addresses in the home network and connects only to the checked
  address, without redirects and without a proxy. In the Docker image nginx
  waits up to 660 s while a document is read (cloud time limit up to 600 s),
  310 s otherwise.

#### Accuracy

- **The server checks the quote:** a field is to be checked when its quote is
  missing or not in the document, or the value is not in its own quote. It
  reads German numbers the German way (“12.345” is twelve thousand). Quotes
  from tables count when their parts stand close together in their order (same
  line or at most two below); umlauts that the text layer delivers as two
  characters or in Mac Roman no longer get in the way. A market location ID
  must have its form (11 digits, BDEW check digit).
- **Flags only for real doubt:** a field missing from the document flags only
  when a proposal needs it (core fields per proposal); “expected” is a hint; a
  price that matches the contract is “already there”; choice fields lean on
  other details (meter number at a known meter, units, tariff). Side details
  read with doubt are never taken over silently.
- **Cross-check of the bill:** the server adds up the advance payments paid
  itself, and the result must be the total minus the advance payments. If the
  bill does not add up, every amount involved is flagged, not only the result.
- **Net prices as on the bill:** if the bill shows net prices with a VAT rate,
  the app converts them to gross and compares gross with gross; the contract
  gets the gross price. It reads the rate from the quote, the same text line,
  a tax column (“USt %”) or the one VAT line — read, never guessed, and only
  from quotes that are in the document; with two rates it does not convert. The same net price with a different VAT rate is a
  new price line, not a conflict.
- **Never the wrong contract again:** prefilling by date only uses contracts
  of the same supplier, otherwise the inbox offers “Create the contract from
  this document”; a bill’s new advance payment only goes to a follow-up
  contract of the same supplier. If a new contract starts at the same meter,
  “previous contract ends the day before” is ticked in advance, and so is the
  bill’s old reading when it fits between the known readings.
- **Meter swap on the annual bill:** if two meters stand on the bill, the
  inbox proposes the swap with final and initial reading — ticked in advance
  when numbers, day and readings fit together. Several reading periods of one
  meter become one entry, the readings in between readings of their own; a
  final reading of the new meter never lands on the old device.
- **Estimated meter readings** are recognised by a word (“geschätzt”,
  “hochgerechnet”, “rechnerisch ermittelt”), by a footnote with its
  explanation or by a reading code the bill explains itself (“S = geschätzt”,
  also in a code group or a “reading type” column); the reading is created as estimated and does not count as
  a measurement.
- **Date and title of every document** are read as well; they put the mail in
  order and show a correction as one.

#### Measured or interpolated

- **Every monthly value says whether it is measured** ([#37]): when two
  readings lie far apart, the monthly value is an even spread of a longer
  period. What counts is the length of the interval (up to 45 days is
  measured), not whether a reading fell in the month; estimated readings do
  not measure. The utility view and the analysis say so with the number of
  readings, tables show “≈”, charts hatched bars.
- ⚠️ **Interpolated months teach nothing:** anomaly table, recommendations,
  heating model and heating curve, the forecast’s seasonal profile, trend
  against the previous year, balance estimate, the workshop’s “Same as last
  year” and the year-on-year comparisons in the annual report leave them out.
  With few readings, the heating model works with the intervals between
  readings. Recommendations only come from the last 24 months; the analysis
  still shows every deviation.
- **Annual report:** it still compares annual totals when readings were taken
  at both turns of the year, even with interpolated months in between;
  otherwise a note says why the comparison is missing.
- **Solar with few readings** ([#39]): the overview says how many monthly
  values are interpolated and from how many readings, that self-consumption,
  self-sufficiency, savings and payback are estimates for these months, and
  marks the months in the energy flow.

#### Quality gate and heating limit suggestion

- **Quality gate** ([#38]): if the heating model fits poorly — spread above
  15 % of an average measured month, or base load far from the measured
  summers —, the anomaly table says so instead of staying empty, names the
  limit below which it detects nothing and leads to the heating limit.
- **Heating limit suggestion per meter** ([#38]): the analysis recalculates a
  meter’s measured months with heating limits from 6 to 18 °C and suggests one
  that fits clearly better. It is applied only with a click (from Experienced)
  and only for this meter, and can be taken back; the setting stays the
  default for the others.
- **Climate normal from 6 °C** for low heating limits; outside the grid the
  forecast says so instead of silently calculating at the edge.
- **Annual band and heating share only with a fitting heating model**,
  otherwise the forecast says why it works without a band. Invalid heating
  curves give the reason (too few points, does not fit, cannot be calculated),
  and every adjusted month says what it is based on.

#### Experience levels

- **Levels rethought:** the level follows three sentences — beginners want to
  know what they use, what it costs and whether the advance payment is enough;
  experienced users compare and check; experts see and connect everything.
  Anyone with PV, a battery, a heat pump or a wallbox sees their pages at
  every level.
- **For everyone:** the contract’s notice period; for district heating the
  capacity charge, metering charge and connected load. **From Experienced** (up
  to 3.6.0 Expert): explainers on the overview, seasonal performance factor,
  PV battery and payback, charging record, electric car and SPF in the
  workshop, “Sharing CO₂ costs”, PV system and heat pump electricity meter in
  the meter dialog, the Photovoltaics setting.
- **Suggestion from the household:** PV, a battery, a heat pump or a wallbox
  suggest “Experienced” to beginners, quarter-hour values suggest “Expert” to
  experienced users — at most once per reason.
- **“What can I do at each level?”** in the handbook: every feature with its
  level, ordered by task, with three households to choose from; linked from
  the settings and the assistant, checked against the code by a test.

#### Follow-ups to 3.6.0

- **Flexibility with your own values:** heat-pump share, washing and
  dishwasher cycles and the car’s plug-in time without evcc can be set under
  Settings → Utilities (from Experienced); the page and the report then say
  “your value” instead of “sample value”. Plug-in times from evcc come first.
- **§ 14a Module 3 without VAT:** grid fees can be entered net (“Amounts
  without VAT”); the app grosses them up with its VAT rate.
- ⚠️ **Water with advance payments** ([#34]): water contracts with an advance
  payment plan have a calendar balance like gas and electricity, with an
  advance suggestion and balance path; the unit price is drinking plus waste
  water. The annual report shows balance and advance advice. Without advance
  payments everything stays as before.

#### Billing year and credits

- ⚠️ **Costs without bonus** ([#33]): the “Costs” tile (utility by calendar and
  billing year, overview, annual report) shows the costs without the bonus;
  the bonus has its own line below. The balance includes it, like the bill;
  the monthly average does not — a one-off credit is not a monthly price. The
  API (`cost`) stays after deduction, `bonus_items` is new; the billing-year
  CSV gains “Bonus” and “Costs without bonus” at the end.
- **Settlement date made clear** ([#33]): settings, handbook and API say that
  the settlement date is the first day of the billing period (01-09 means
  1 September to 31 August). Without a recorded bill, the app suggests it from
  the contract start dates.
- **Other credit** ([#35]): a new bonus type with a note, e.g. for a goodwill
  credit; type and note appear in the contract, the annual report and the
  tariff comparison.
- **Gas conversion in the contract** ([#35]): for gas the contract form shows
  today’s conversion (conversion factor × calorific value) with a link to the
  setting and says why it belongs to the grid and not to the contract.

#### Responsible for meters and contracts

- **Responsible:** in the meter and contract form you pick a person of the
  household. Deadlines then go to them: notice deadline, end of contract,
  price guarantee and “Bill expected” on the contract, readings and stock on
  the meter.
- **Deadlines inherit the responsibility:** a reminder without a responsible
  person of its own gets the contract’s, otherwise the meter’s. The chip says
  “via the contract” or “via the meter” — in the reminders, under “To do”, on
  Contracts & payments and in the calendar. A reminder’s own responsible
  person always comes first.
- **Reminder on a meter:** a calibration, meter swap or delivery can belong to
  a meter and so inherits its person.
- **“My tasks” everywhere:** the filter counts inherited responsibility and is
  now on Contracts & payments too. Signed-in people can subscribe to the
  calendar with only what is assigned to them.
- **Deleting a person** also hands meters and contracts to the person
  deleting; without sign-in they stay with “(deleted)”. The dialog gives the
  number beforehand.

#### Quality

- **Dialogs for keyboard and screen readers:** every dialog opens with the
  focus in its first field (on touch screens on the dialog, without popping up
  the keyboard); confirmations start on “Cancel” and are read out together
  with the question, and the title is a heading. The Tab key stays inside the
  dialog, Escape closes it, and the focus returns to the button, even when the
  list is rebuilt after saving. Error messages are tied to their field. An
  automatic check clicks through every page and every dialog, future ones
  included.
- **Faster with lots of data:** with ten years of daily readings the overview,
  billing periods, annual report and forecast workshop answer two to four
  times faster, and the time now only grows linearly with the amount of data —
  with the same numbers.
- **English screenshots with English dates** (dd/mm/yyyy).
- **Release checklist** with the bundled libraries (Chart.js, PDF.js) and the
  visual check in Safari/WebKit (`tools/webkit-check.mjs`).

#### API and data (additive)

- **Routes:** `GET`/`POST /api/inbox`, `GET /api/inbox/review`,
  `POST`/`DELETE /api/inbox/queue`, `GET`/`PATCH`/`DELETE /api/inbox/{id}`,
  `POST /api/inbox/{id}/classify|extract|apply|remind`,
  `GET /api/inbox/draft`, `POST /api/inbox/draft/apply`,
  `POST /api/inbox/folder`, `GET`/`PATCH /api/inbox/cloud`,
  `GET /api/inbox/cloud/models`, `GET /api/inbox/local/check`,
  `GET /api/utility/{u}/dossier`; `POST /api/inbox` also takes JSON with
  `pdf_base64`.
- **Data:** a new pot `inbox.json` (in the backup); on the contract
  `contract_number`, `customer_number`, `attachment_ids`, `assignee_id`; on
  the meter `assignee_id`, `hdd_base_temp`; on reminders `utility`,
  `meter_id`; on bills `factors`; readings with `source: inbox`; API key scope
  `inbox`; settings `inbox_*`, `inbox_cloud_*`, `flex_*`.
- **Responses:** per month `interpolated`, `measured_share`,
  `reading_gap_days`, plus `interpolation` and `anomaly_quality`;
  `bonus_items`; `projection_uncertain`, `price_missing`, `superseded_on` on
  the contract status; in “Check bill” `no_prices`, `boundaries`,
  `price_missing_at`, `factor_mismatches`; `suggested_anchor_source` on the
  billing periods; `period_last_day` in `GET /api/summary`;
  `assignee_source` in the agenda; `?person=` on the calendar; `example_keys`
  in `GET /api/settings`.
- **CSV:** billing years with “Bonus” and “Costs without bonus” at the end,
  the local monthly overview with “Bonus”; format 1 stays unchanged.

### Changed

- **Uncertain means uncertain everywhere:** balance card, summary (also for
  Home Assistant), annual report and workshop give the same reasons. Where the
  estimate is uncertain, only the range is shown — on the card, at “Expected on
  …” under costs & contracts and in the contracts table. If the heating model
  fits poorly, “Colder, or more used?” no longer says “really used less” but
  that it cannot be shown; the balance then estimates with one factor for the
  whole (⚠️ estimated costs and balance of such meters change).
- **Monthly year-on-year comparison:** a month in progress is marked with * and
  not compared with a full one (existed before 3.7.0). Interpolated months with
  an estimated reading as support are no longer called “spread evenly”.
- ⚠️ **Advance payment as a range when it is uncertain:** if the heating model
  fits poorly or its calibration is stuck at a limit, the balance card gives a
  range with the reason instead of an amount; the annual report turns it into
  a note instead of a task, and the forecast workshop shows the range.
  `suggested_advance` is then `null` (`projection_uncertain`), also in the Home
  Assistant sensor.
- ⚠️ **Superseded contracts:** if a follow-up contract begins while the old
  one is still running, its advance payments, standing charge and balance end
  the day before (`superseded_on`); the stored end stays as entered. Up to now
  its advance payments kept counting up to today. Chains without gaps
  calculate as before.
- ⚠️ **“Check bill” gives an answer:** a new verdict “no prices” with a link to
  the contract, also when the quantity differs at the same time; a reading on
  the last day of the period is a boundary reading, not an estimate; a change
  of calorific value that the gas conversion knows as the bill does is no
  longer a reason, otherwise both values are shown. The calculation itself is
  unchanged.
- **Contract without a unit price:** balance card and billing year say “price
  missing”.
- **Sample data:** the showcase household has a made-up annual bill in the
  inbox with a precomputed reading, a draft from documents and a quarterly
  read intermediate meter that shows interpolated months; every household has
  a contract and a meter with a responsible person, the classic house an other
  credit. The public demo shows the inbox without reading.
- **Handbook:** new guides [Inbox](docs/en/anleitungen/posteingang.md) and
  [Household from documents](docs/en/anleitungen/haushalt-aus-dokumenten.md),
  the feature table [What can I do at each level?](docs/en/referenz/stufen.md)
  and, for developers,
  [Measuring with large amounts of data](docs/en/entwicklung/messung-grosse-daten.md).

### Fixed

- **Interpolated months as anomalies** ([#37]): the anomaly table,
  recommendation r1 and the heating model took months that were only spread
  from a long reading interval as measured, and reported deviations that did
  not exist — the same ones again every month.
- **Heating model with a convex heating curve** ([#38]): when the model fitted
  poorly, the anomaly table stayed empty and did not say why.
- **Solar with two readings** ([#39]): the solar overview showed identical
  months and years without a hint that they are interpolated.
- **One-day periods** ([#33]): when the settlement date sat a few days away
  from the contract start (such as one day before it),
  every change left a tiny period behind, and the settings hint read like an
  end date. A remainder under 14 days now joins the neighbouring period; the
  totals stay the same.
- **Bonus note** ([#35]): the contract form silently dropped a bonus’s note on
  saving, and the water form saved every bonus as “new customer”.
- ⚠️ **Book as special payment** took the meter’s newest contract when none
  applied at the end of the period, even if it did not touch the period (since
  v3.1.0, also without the inbox). Now the app books to the contract that
  bills most of the period — e.g. a final bill one day past the contract end —,
  otherwise it refuses and names the period.
- ⚠️ **Summer forecast:** the heating curve also calculated below its
  smallest point; with a convex heating curve and a lot of hot water the
  annual forecast and the quantity for comparison portals were clearly too
  low. Now the measured seasonal value applies in summer, and with a poorly
  fitting heating model no heating curve is used.
- **“Bill expected”** missed a booked refund or additional payment in the
  period; it now counts as the received bill.
- **Level note:** beginners did not see the note “This page belongs to the …
  level” above “Tariff switch”, “Check a bill” and “Tenancy”.
- **Dialogs:** the focus started on “×”; fields in the calendar subscription
  and in the water contract tables had no label; green had too little
  contrast in light mode.
- **“To do” with “My tasks”:** the combined line of due readings disappeared
  completely.

### Known limits (coming in 3.7.x)

- **Solar with very few readings:** the energy flow caps the measured feed-in
  at the evenly spread generation, and the “Solar power” block in the annual
  report compares part years. The solar overview says that the monthly values
  are interpolated; self-consumption and self-sufficiency per month are only
  rough estimates in that case.
- **Balance card and forecast workshop** compute the expected balance over
  different periods and can name different billing dates; when the estimate is
  uncertain, the card shows only the range.
- **Inbox:** a meter swap whose number only stands in the header line above
  the readings is offered but not ticked in advance; reading codes in code
  groups or a “reading type” column are not yet recognised as estimated.

### Migration

None. Schema stays 1.8.0. New in the backup is the pot `inbox.json`; the key
of a cloud service lives in a file of its own and is deliberately left out.
Reading is set to “Local”, the cloud path to “off”.

### Tests

- **Inbox:** `InboxServiceTest`, `InboxEvidenceTest` (quote check),
  `InboxMarksTest` (flags, proposals, taking over), `InboxLocalProviderTest`
  (against a simulated Ollama over HTTP), `InboxGistTest`, `InboxFolderTest`,
  `DossierServiceTest`, `InboxOperationDocsTest`, `BillVerdictTest`; over HTTP
  `InboxEndpointTest`, `InboxChannelsEndpointTest`, `InboxDraftEndpointTest`,
  `LongRequestTimeLimitTest`, `NginxReadTimeoutTest`.
- **Household from documents:** `HouseholdDraftTest`,
  `InterpolationFromDraftTest`, Node suite `inbox-draft.test`.
- **Cloud:** `CloudExtractionTest` against a simulated service (request form,
  quotes, errors, address check, key in no message; no real call),
  `InboxCloudEndpointTest` (key in no response, no backup, no log).
- **Measured or interpolated, quality gate:** `InterpolationTest` (monthly
  values, costs, advance payments and balance bit-identical to recordings made
  with the 3.6.0 code), `MessyHouseholdTest` with an untidy test household
  built on its own physics (`tests/fixtures/messy-household/`),
  `RealDataFollowUpTest`.
- **Follow-ups, [#33], [#35]:** `ShortRestPeriodsTest`, `CostWithoutBonusTest`,
  `WaterCalendarBalanceTest`, `SummaryPeriodLastDayTest`.
- **Responsible, quality:** `ResponsibilityTest`, `ResponsibilityHttpTest`,
  `ReleaseChecklistTest`; new Node suites `inbox.test`, `a11y.test` (clicks
  through every reachable page and every dialog) and `large-data.test` (ten
  years of daily values, linear run time).
- Extended: `BackupSafetyTest`, `BaselineCutoffTest`, `BillExpectedTest`,
  `BillingPeriodServiceTest`, `DemoCoverageTest`, `FlexibilityInsightTest`,
  `FlexibilityTest`, `OutboundHostsTest`, `PersonaPeopleTest`,
  `ReportFlexPageTest`, `ReportModelServiceTest`, `ViewSumsConsistencyTest`,
  `WaterSpecialPaymentsTest`; `levels.test`, `assignee.test`, `chart.test`,
  render, shape and demo tests.
- 1477 test methods (+403), PHPUnit counts 1795 tests. Every new rule has a
  mutation check that breaks it: 937 in 14 packages, all red.

### Lessons learned

- **Sample data built from your own model confirms itself.** [#37], [#38] and
  [#39] were found by a user with real data, not by our tests: the sample
  households are generated from the app’s heating model and read regularly —
  a quality gate can never trip on them. New, therefore: an untidy test
  household built on its own physics (convex heating curve, gaps, meter swap,
  estimated reading), a comparison of the evaluations with real household
  data that runs only locally and puts nothing into the repository, and before
  every release a sceptic’s run that checks every figure shown for its origin
  and plausibility.
- **Hits per field are not yet a benefit.** In the usefulness test with real
  supplier mail the AI read the fields right almost every time, and still
  hardly a usable household came out: contracts were left behind because a
  required field was missing, most flags were false alarms, prefilling hit
  another supplier’s contract, and “Check bill” almost always said “check”.
  Since then the measure is the finished household — the same test with the
  same stored readings, repeated after every round of fixes.
- **An amount without its uncertainty is a claim.** The advance payment
  suggestion gave an exact amount even with a poorly fitting model; the
  comparison with real data showed how far off it can be. Now the app gives a
  range and says what it depends on.

[#33]: https://github.com/Bingerminger/energietracker/issues/33
[#34]: https://github.com/Bingerminger/energietracker/issues/34
[#35]: https://github.com/Bingerminger/energietracker/issues/35
[#37]: https://github.com/Bingerminger/energietracker/issues/37
[#38]: https://github.com/Bingerminger/energietracker/issues/38
[#39]: https://github.com/Bingerminger/energietracker/issues/39

---

## [3.6.0] — 2026-10-20 — What if, and as on the bill

MINOR release without a schema step (stays 1.8.0): the forecast workshop
“What if?”, evaluations by billing year as well as calendar year (GitHub
[#33]) right into the overview, meter groups and “Check bill”, a flexibility
page with a traffic light and euros per appliance, people with a fixed
number, a note about new versions and “What’s new” after an update, and the
image tag `:3`. API, CSV format 1, backup format 3.0 and the Docker
environment only grow additively.

### ⚠️ For existing installations

- **Changed figures** (bugs fixed, see “Fixed”): the balance of the running
  contract starts after the last booked bill instead of at the contract
  start; “Check bill” includes waste water for water; meter groups no longer
  count a submeter twice; the forecast workshop’s final balance includes the
  rest of the current month.
- **Deleting a person:** open reminders now go to the person deleting;
  completed items keep the name with “(deleted)”. Existing people get their
  number on first use.
- **Further changed figures:** the flexibility levers in euros at the
  wholesale price now include VAT; the car only shifts while it is plugged in
  (plug-in times from evcc); billing periods end at a change of supplier; the
  annual report counts heating oil and pellets in its costs; the benchmark
  only uses living area and people once they have been entered.
- **Without sign-in**, the “Users and roles” card now says that people with
  their own login only come with sign-in switched on, and jumps to “Switch
  sign-in on”.
- **Without sign-in** (login off), `GET /api/people` now returns the people
  from the register instead of an empty list. With sign-in, sign-in applies
  as before.
- **“What’s new”:** after the update every device shows “Updated to 3.6.0”
  once, with a link to the release notes — without any request going out.
- **Note about new versions** (`update_check`) stays off on existing
  installations until someone switches it on under Settings → General; setup
  of new installations suggests it.
- **Examples and templates on `:3`:** the Compose example, README, docs and the
  Unraid template now name the tag `:3` (always the newest 3.x, no jump to a
  new major version). Running containers do not change; CasaOS and Umbrel stay
  on a fixed version, as their stores require.

### Added

- **Forecast workshop — “What if?” (F1031):** What does a cold winter cost,
  what does insulation bring, is switching worth it? Sliders for winter,
  saving and tariff, plus room temperature, base load, measures with costs,
  forecast model, electric car, heat pump and budget. The result appears at
  once as a result card with one big number, curves, recommended advance
  payment, balance at the next bill, CO₂ and the ranking “What makes the
  biggest difference?”, plus the best combination within a budget. Example
  scenarios, save and compare, image, print/PDF, CSV; the demo has the
  examples precomputed.
- **Overview card “What if? Try it”**; the forecast is now available from the
  Beginner level.
- **Flexibility guides:** a traffic light for cheap and expensive hours with
  the sun, “Your lever” in euros per appliance, action sentences with time
  windows, best time windows, solar self-use, a result card as an image;
  load shifting against quarter-hour prices, calculated on the server
  (`insights`). The page is there for every level, with an invitation when
  data is missing. In the annual report the page “Flexibility” (`flex=1`),
  in the print view “Attach scenario”.
- **“Your lever” tile on the overview:** the same number as the flexibility
  result card, “up to …” with a dynamic tariff, one action sentence; only
  with measured quarter hours, also for beginners.
- **People with a fixed number:** every person in the household gets a
  running number that is never given out again (register of people
  `people.json`, part of the backup). Only admins delete people; open
  reminders go to the person deleting, and the dialog says beforehand how
  many and to whom. Completed items keep the name with “(deleted)”: in the
  history, on completed reminders, in the history CSV and in the calendar.
  People from a backup or sample household appear under Access marked
  “without sign-in” and can be deleted or turned into a login with the same
  number via “Create login”.
- **Benchmark as a traffic light:** the tile shows household electricity,
  heating and water per person with a traffic light and one clear sentence
  (water turns yellow only from 5 % above the benchmark);
  if a detail is missing, exactly one link leads straight to the field. The
  links to the Stromspiegel and Heizspiegel start pages are gone.
- **Billing year instead of calendar year** ([#33]): a switch “Calendar year ·
  Billing year” on the utility page, overview and analysis; the device
  remembers the choice. Periods come from the recorded supplier bills —
  exactly as on the bill, also irregular like 15 Apr–30 Mar — and before,
  between and after them from the billing anchor date per utility.
  Day-accurate with quantity, cost, advance payments (pro rata per day) and
  balance; part months at the start and end. If the anchor date does not match
  the last bill, the app suggests one. Utilities without a bill check (heating
  oil, pellets, solar) stay on the calendar year.
- **Annual report** with an appendix “Billing years” (option in the dialog; the
  other pages stay calendar year so that totals across utilities add up);
  **CSV export per billing period** (`monthly.csv?period=billing`, tile under
  Settings → Data).
- **Current year explained:** ⓘ next to “Advances up to …”: the calendar
  year counts the standing charge and advance payment of the broken month in
  full, the billing year by the day; whole years are the same.
- **Edit people without sign-in:** under Settings → Access, admins can
  change the name and role of people from a backup or sample household. Open
  reminders show the new name, completed items keep the old one. “Rename”
  also exists for password logins; names are unique across all people.
- **Assumed area made visible:** without an entered area, the efficiency
  class and the tenants’ CO₂ split keep calculating with 100 m² but now say
  so (“Assumed living area 100 m² – please enter it”) and lead straight to the
  field, also in the annual report (`area_assumed`).
- **Billing years all the way through:** the meter groups of a card show the
  same period as the card; “Check bill” suggests the latest completed
  billing period; the balance card says “Calculated from …”. A test keeps
  quantity, cost, advances and balance identical across every view, by
  calendar and by billing year.
- **API additive:** `GET /api/utility/{u}/meters/{id}/billing-periods`, plus
  for meter groups and the whole utility; annual report `billing=1`;
  `GET /api/update-check`; `POST /api/forecast/scenario` (only calculates,
  stores nothing, also with a read-only key); `GET /api/users/{id}/handover`;
  `insights` in `GET /api/flexibility`; annual report `flex=1`;
  `balance_from` on the contract balance; `rating`, `water`, `missing` on
  the benchmark; `no`, `has_account` on people; `ends_at_switch` on the
  billing periods; `assumed_keys` in the settings;
  `GET /api/flexibility?summary=1`, plus `summary`, `vat_pct`,
  `ev_availability` in `insights`; `PATCH /api/users/{id}` also for people
  without sign-in.
- **Note about new versions:** once a day the server checks on GitHub whether
  a newer version exists, and the app shows it with a link to the release
  notes until you close the note for that version. Only when switched on;
  GitHub only sees the server’s address.
- **“What’s new”** after an update, with a line about supporting the project.
- **Image tag `:3`** (and `:3-rootless`) — stays current without jumping to a
  new major version unasked.

### Changed

- ⚠️ **Billing year on a change of supplier:** if another supplier’s
  contract begins in the middle of a period and no final bill is recorded,
  the period ends on the last day with the old supplier and the next one
  starts with the new contract. A renewal or a new tariff with the same
  supplier does not split.
- ⚠️ **Wholesale-price levers include VAT** (rate of the dynamic offer,
  otherwise 19 %); page, report and tile say “incl. VAT”. What stays net says
  so: ct values in the traffic light and time windows and the check (profile
  factor, advantage, battery value) are marked “net, excl. VAT”.
- ⚠️ **The car charges while it is plugged in:** charging windows from the
  evcc plug-in times instead of “whole charging day”; page and report name
  the basis.
- **Benchmark: default values don’t count.** Living area and people only
  benchmark once you have entered them, even the same value as the default
  (100 m², 2 people). Until then the tile invites you to the field. Anyone
  who has already saved the values keeps their traffic light.
- **Docs: the weekly rebuild explained.** Tuesday’s “Docker Rebuild” is not a
  release: same code and tag, a new image with a current base and a new digest.
  Update watchers report it for that reason, and GHCR counts downloads per
  version anew.
- **Print view with a PDF button:** next to “Print / save as PDF”, “Download
  annual report” fetches the PDF file with the same selection. On the iPad,
  “Print” leads to the print dialog, not straight to a file.
- **CO₂ factors collapsed:** under Settings → Utilities the long list starts
  collapsed, the same disclosure as “Detailed forecast”; it opens on an error
  or after saving.
- **Calm forms on the iPad:** selects as tall as inputs, 16 px text also
  with keyboard or trackpad (no zoom on tap), consistent spacing, password
  fields inside forms, across all settings.
- **Sample data for every use case:** every responsibility belongs to a
  person that exists, and in the classic house “Lukas (deleted)” shows the
  history; plus a granny flat with peak/off-peak meters as a meter group
  with a group contract, a retired meter, a Home Assistant alias, an
  estimated reading and an extra item on the water bill. A test requires
  each of the 52 use cases in at least one household.
- **Sample households:** the classic house brings its own made-up reference
  values and shows the benchmark with a full traffic light; the modern house
  has plug-in times from evcc, and “Your lever” shows €91 there, up to €251
  with a dynamic tariff (before €139 and €224).
- **Sample data: billing anchor and bills in step.** Where the demo places the
  billing anchor relative to today, the annual bills move along (final bills
  stay) and the import recalculates their amounts: no in-between period and no
  anchor suggestion in the billing year, “Check bill” still matches. The
  owner-occupied flat now expects its bill for district heating.
- **The licence in plain words** in the README: free to use, change and pass
  on at home; obligations only for whoever offers a modified version to others
  as a web service.
- **Release notes** are now among the app’s allowed GitHub links.
- **Support link** also in the README of the Home Assistant app.
- **Sample data:** the sample household with gas, electricity and water shows a
  back-payment on the water contract ([#34]).

### Fixed

- **Advance payment in the month of a change:** “Check bill” and the billing
  years count the advance payment of a month with two contracts per contract
  by its days; before, a final bill to the 14th got part of the new advance
  payment.
- **Annual report, costs with heating oil and pellets:** the “Costs” tile, its
  trend and “Money” count the cost of the deliveries like the overview; their
  pages state it instead of “no prices are stored”.
- **Check bill, water:** waste water was missing when it runs through its
  own meter or as main meter minus garden meter, and so in every billing
  year too.
- **Balance of the running contract** counted every year since the contract
  started; now from the day after the last booked bill (`balance_from`).
- **Meter groups:** a submeter whose parent meter is in the same group was
  counted twice for consumption, bill check and billing year.
- **Forecast workshop:** the final balance was missing the rest of the
  current month.

### Migration

None. Schema stays 1.8.0; the new setting `update_check` is off.

### Tests

- `BillingPeriodServiceTest` (12), `UpdateCheckServiceTest` (5),
  `ScenarioServiceTest`, `SimplexTest`, `ScenarioEndpointTest`, new Node
  suites `release-notice.test` and `scenario.test`; extended
  `DemoDataAlignerTest`, `DemoServiceTest`, `PersonaUseCasesTest` (three
  reference dates), `setup-wizard.test`,
  `DeployTemplatesTest`, `ReleaseConsistencyTest`, render tests.
- Also new: `PeopleServiceTest`, `PersonDeletionTest`, `PersonaPeopleTest`,
  `ComparisonTrafficLightTest`, `FlexibilityPersonaTest` (recalculates the
  sample household’s figures independently), `ViewSumsConsistencyTest`
  (same totals in every view), `DemoCoverageTest`, `BillingWindowTest`,
  `SupplierSwitchPeriodsTest`, `PersonEditTest`, `ReportFlexPageTest`.
- 1074 test methods (+145, 8 of them edge cases: meter replacement, foreign and invalid bills, a 14-month bill, pre-release tag, broken answer). 345 mutation checks, all red.

### Lessons learned

- **A note inside the app only reaches those who already have it.**
  Installations on old versions learn about new ones only via GitHub, update
  tools or a tag like `:3` — so the note comes early and the tag with it.

[#33]: https://github.com/Bingerminger/energietracker/issues/33
[#34]: https://github.com/Bingerminger/energietracker/issues/34

---

## [3.5.1] — 2026-10-14 — On the iPad

PATCH release: bugs that showed up on the iPad (Safari), plus the first real
test of text recognition with Ollama. No schema step (stays 1.8.0); the API
only grows additively (`month` on fetching wholesale prices).

### Fixed

- **Setup assistant: cards looked selected several times.** After each
  choice the focus jumped to the first card, whose focus ring looked like a
  second selection; on top, Safari kept the hover border after a tap. Now the
  focus stays on the chosen card, hover applies only with a mouse, and the
  focus ring only when using the keyboard.
- **“Check bill”: overlapping fields.** Date and time fields bring their own
  minimum width in Safari and reached into the next column — they now follow
  the form grid throughout the app.
- **Setup assistant: country could not be chosen.** If fetching the country
  list failed when the assistant first opened, it offered only the current
  country; it now loads the list again. In the demo the country of the sample
  household appears as text with an explanation instead of a locked field.
- **Settings → Access:** notes in one font size; the password fields sit in a
  form so Safari recognises it as a password form.
- **Loading wholesale prices from SMARD without feedback:** the Flexibility
  page now loads the year month by month with a progress bar (“March 2025,
  3 of 12”); every button that is working shows a spinning wheel (still with
  “Reduce motion”). API additive:
  `POST /api/market-prices/sync-smard-intervals?year=&month=` (1–12),
  `errors.flexibility.monthInvalid`.

### Changed

- **Home Assistant app easier to find:** an “Add the repository to Home
  Assistant” button in the README (DE/EN) and the handbook, a “Home Assistant
  App” badge, and a note with a link on the Home Assistant card in the app.
- **Text recognition tried with Ollama:** Ollama 0.40.4 with the model
  `glm-ocr` read a test image of a meter reading correctly in about
  4 seconds; the model reports no confidence, and the value is only prefilled
  as always.

### Migration

None. Schema stays 1.8.0.

### Tests

- `IntervalServiceTest` (wholesale prices for one month), `setup-wizard.test`
  (focus on the chosen card, country list loaded again, demo country as
  text), `forms.test` (hover, focus ring, date fields, access, wheel,
  progress, Home Assistant app button).
- 929 test methods (+1). 14 mutation checks, all red.

### Lessons learned

- **A visual check in Chromium alone is not enough.** Sticky hover, date
  fields with their own width and password fields outside a form only show
  up in Safari. UI changes need Safari/WebKit in the check — or acceptance on
  the iPad.

---

## [3.5.0] — 2026-10-14 — Who, when, where to

MINOR release without a schema step (stays 1.8.0): household tasks get
someone responsible, missing bills stand out, and the energy flow can be
played over a day. Plus Home Assistant OS as an app, an image without root
and a setup that asks for language and country first. **F1027** day film,
**F1028** someone responsible for reminders, **F1029** bill expected,
**N1022** setup with language and country, **N1023** iPad, **N1024** image
without root, **N1025** Home Assistant app, **N1026** sample data; plus the
legal state for 2027 and GitHub [#34]. API, CSV format 1, backup format 3.0,
the Docker environment and the Home Assistant ingest only grow additively.

### ⚠️ For existing installations

- **Bill expected:** after the update “Bill expected” appears for billing
  periods that ended within the last 120 days and have no recorded supplier’s
  bill — tick it off or record the bill. The notices also show in
  `summary.agenda` and in the calendar subscription.
- **Certificate-style figure from 1 January 2027:** it follows the procedure
  in force on the day of calculation. From 2027 that is § 82 GModG as amended
  (BGBl. 2026 I no. 226): gas at gross instead of net calorific value (the
  figure rises by about 10 %), hot-water surcharge 16 instead of
  20 kWh/(m²·yr), data over two years instead of 36 months. Class limits
  stay. Until then the overview shows a preview in Germany.
- **Water bills “booked” as a special payment since v3.1.0** count as not
  booked again and can be booked — the booking never arrived in the
  contract. Special payments stored via the API on a heating-oil, pellet or
  feed-in contract no longer count in the balance (the interface never
  offered them there).
- **iPad in portrait:** the sidebar appears only from 900 px width, below
  that the tab bar with “More” as on the phone.
- **Data directory not writable:** the app answers 503 with
  `errors.storage.notWritable` instead of 500; `/api/health` reports
  `data_dir_writable: false`, and the log names UID, group and the `chown`
  needed.

### Added

- **Day film (F1027):** the energy flow plays a day in quarter hours, either a
  specific day or the typical day of a month (average per quarter hour).
  Power in the nodes, totals since midnight in the buttons, the wholesale
  price with a cursor below. Gaps are marked, never 0. Play, pause, a slider
  with the time of day and keyboard control; with “Reduce motion” only the
  slider. Appears only with quarter-hour values of grid import. New routes
  `GET /api/energy-flow/days`, `/api/energy-flow/day?date=`,
  `/api/energy-flow/typical-day?month=`.
- **Someone responsible for reminders (F1028):** a “Responsible” field in the
  reminder dialog (a signed-in person or any name), a name chip in the
  reminders and under “To do”, a line “Responsible: …” in the calendar;
  filter “All · My tasks · Unassigned · names”, without sign-in with “I am …”
  per device. No notifications. API: `assignee`, `assignee_id`,
  `assignee_former` on reminders and agenda events, `GET /api/people`.
- **Bill expected (F1029):** when a billing period ends (anchor date or
  contract end → final bill) without a recorded supplier’s bill, it appears
  under “To do” with a jump to record it; for electricity and gas after six
  weeks “overdue — statutory deadline passed, ask the supplier” (§ 40c(2)
  EnWG), district heating and water without a statutory deadline only
  “expected”. Clears with the recorded bill, can be ticked off; up to 120 days
  after the end of the period. Agenda kind `bill_expected`.
- **The history as CSV** for proof (for example for a landlord or property
  manager): an “As CSV” button under Reminders & tips → Done with the chosen
  filters; `GET /api/activity.csv` (date, action, title, by, reason, note;
  format 1 or “local”, protected against formulas).
- **Setup asks for language and country first (N1022):** step 1 picks
  language and country, preselected from the browser; the language applies at
  once, and below the country you see what the country profile sets. Only
  what changes is saved. In the demo too (language per device). New route
  `POST /api/settings/country`: first start, settings and setup store only
  deviations from the defaults when the country changes.
- **Annual report with a dialog:** year, utilities (partial report), language
  of the PDF and appendix; the device remembers the choice. The print view
  understands the partial report.
- **Image without root (N1024):** additional variant `X.Y.Z-rootless` /
  `latest-rootless` — runs as UID 10001 on port 8080, needs no capabilities,
  same platforms, rebuilt and scanned weekly, started in CI; the standard
  image is unchanged.
- **Home Assistant app (N1025):** with Home Assistant OS, Energietracker runs
  as an app: its own repository
  [energietracker-ha](https://github.com/Bingerminger/energietracker-ha),
  sidebar via Ingress, sign-in with the HA users, data in Home Assistant’s
  backups, direct port off by default. Same image as with Docker, marked
  experimental for now.
- **Sample data (N1026):** all sample households and the showcase show the
  “Done” history with made-up people, reminders with someone responsible,
  recorded supplier bills, a bill that is still pending and follow-up
  contracts without a gap; the house with heat pump and solar has quarter
  hours for generation, feed-in and battery and, when loaded, the last months
  up to yesterday for the day film.
- **Flat electricity rate 2027:** 32 ct/kWh in the German country profile
  (Destatis, first half of 2026: 32.14 ct, rounded down; BMF letter of
  11 Nov 2025, para. 30). If a year’s value is missing, the message says where
  it comes from and when it is fixed.
- **API additive:** `certificate.rules`, `fuel_basis`, `fuel_basis_approx`,
  `dhw_rule`, `months_required`, `months_in_window`, `upcoming` on the
  efficiency figure (`months_36` unchanged); `has_special_payments` in
  `/api/utilities`; `special_payments` on the water contract and in its
  `contract-status`.

### Changed

- **The “Done” history without gaps:** a new period on meters with
  consumption per period clears “Read the meter” like a reading; a changed
  service-charge statement appears as “changed” (without clearing twice).
- **Efficiency classes checked against the law:** A+ to H are the limits of
  Annex 10 and stay unchanged from 2027 (GModG Art. 2 no. 54; Bundestag
  printed paper 21/6278). From 2027 heating oil and pellets count as an
  approximation at net calorific value until an official factor is
  published.
- **CO₂ price docs:** state of 2027 with sources (BEHG draft 21/7869, ETS2
  from 2028 under Regulation (EU) 2026/667, value for the cost split under
  § 4(1) no. 3 CO2KostAufG) and what the app calculates for 2027 without an
  entered price.
- **Guides checked**, each marked with what was tried and what was checked
  against the vendor documentation: text recognition (LM Studio without
  “Require Authentication”), openHAB (return value of the HTTP action),
  Unraid template (new `ET_PROXY_USER_HEADER`, `ET_LOCK_WAIT_S`), evcc and
  text recognition (link-local has not counted as the home network since
  v3.4.0).
- **Actions updated** (Dependabot #29–#32): docker/login-action 4.6.0,
  docker/metadata-action 6.2.0, docker/setup-buildx-action 4.4.1,
  actions/setup-node 7; CI tests on Node 24.

### Fixed

- **Special payments for water contracts** ([#34]): the water contract now has
  the “Special payments” section like gas, electricity and district heating —
  refund and back-payment (with or without effect on the advance) and
  additional advance payment. They count in the balance of the overview and
  of the utility and in the projection to the end of the contract; “with
  effect” sets the advance from its effective date, in the forecast too.
  “Book as special payment” in the bill check now arrives in the water
  contract.
- **Home Assistant OS:** the Supervisor’s `options.json` (readable by root
  only) no longer counts as a damaged file — until now `/api/health` answered
  503 from the second start on, and the watchdog restarted the app.
- **Calendar subscription under Ingress:** gives the address inside Home
  Assistant’s network instead of the Ingress address, with a hint for phones
  and computers.
- **Loading a sample household** reset language and country to German.
- **An English installation** at the “Experienced” or “Beginner” level showed
  German utility names in the sidebar after starting.
- **“Start with my own data”** jumped to “Meter readings” and straight back.

### Migration

No schema step. New fields are optional; older reminders and water contracts
keep working unchanged.

### Tests

- New PHPUnit classes include `EnergyFlowDayTest`, `AssigneeTest`,
  `AssigneeAccessTest`, `BillExpectedTest`, `ActivityAdditionsTest`,
  `WaterSpecialPaymentsTest`, `RootlessImageTest`, `UnwritableDataDirTest`,
  `OtherSystemsGuideTest`, `HomeAssistantAppTest`, `HomeAssistantAppDocsTest`,
  `PersonaUseCasesTest`; extended include `EfficiencyCertificateTest`,
  `EvChargingReportTest`, `DemoDataAlignerTest`, `DeployTemplatesTest`.
- New Node suites: `day-film.test`, `assignee.test`, `setup-wizard.test`,
  `nav-threshold.test`, `report-dialog.test`.
- New CI steps in the Docker job: image without root (permissions, a foreign
  data folder, any UID with group 0) and “as a Home Assistant app”.
- 928 test methods (+115). 300 mutation checks, all red.

### Lessons learned

- **A predicate answers one question.** “Has advances” also decided where
  special payments exist — water dropped out of both, although it has
  advances and back-payments. Now `hasSpecialPayments()` asks only that.
- **A new notice needs a window for existing data.** A full year back would
  have flooded almost every installation with “overdue” after the update;
  120 days show what is still pending.
- **New values need their examples in every package.** A new history action
  and a test “every action in every household” were built in parallel —
  only the merged state showed the contradiction.
- **A test process is not a request.** Over 1000 tests PHPUnit accumulates
  memory; the limit for that now sits in the test configuration, while the
  request itself provably stays below 128 MB.

Details: [Release process §5](docs/en/entwicklung/release-prozess.md).

[#34]: https://github.com/Bingerminger/energietracker/issues/34

---

## [3.4.0] — 2026-10-13 — Clear and secure

MINOR release without a schema step (stays 1.8.0): the app becomes readable,
tidy and more secure for everyone in the household — also without internet.
**N1019** help on the server, **N1020** secure at home, **F1025** a yearly
report for everyone, **F1024** done with history, **F1026** explainers second
edition, **N1021** a tidier interface. API, CSV format 1, backup format 3.0 and
the Home Assistant ingest grow additively; only the import of old v0.9.0
backups is removed (stability class C).

### ⚠️ For existing installations

- **v0.9.0 backups:** the import is gone. If you still have one: install
  v3.3.0, migrate there, then update to 3.4.0.
- **Proxy sign-in:** under Home Assistant ingress only the headers set by the
  Supervisor count; behind another proxy `ET_PROXY_USER_HEADER` names the one
  header that counts. Without it the previous behaviour stays, and the new
  security check under Access recommends setting it.
- **Larger uploads:** requests are limited to 8 MB by default; only backup
  import, receipts and file imports may be larger (up to 256 MB). If you run
  Apache yourself, the docs show the equivalent.
- **Docker:** the image runs on PHP 8.5, PHP inside the container is only
  reachable internally, and the image now contains the docs (about 7 MB more).
- **Example household “Own house with heat pump and solar”:** the home battery
  no longer discharges into the car; grid import, feed-in, battery figures and
  advance payments of the example change.
- **Self-sufficiency with a battery corrected:** battery losses no longer
  count as self-used electricity, grid charging stays grid electricity.
  Without a battery nothing changes; with one the value usually drops by about
  one percentage point (also `summary.pv.autarky_pct_ytd`).
- **Contract status:** “PAST” is now “ENDED”; an expired contract that keeps
  running is called “RENEWED” in both lists.
- **Contract reminders:** a follow-on contract that starts without a gap
  settles the predecessor’s cancellation deadline, end of term, price
  guarantee and price increase by itself. Contracts that keep running or have
  no end no longer have a deadline that moves every day — calendar
  subscriptions and `/api/summary` in Home Assistant show fewer events.
- **Backup:** the new history of done hints travels with the backup,
  including the names of the people as a snapshot.

### Added

- **Help on the server (N1019):** the handbook (German and English) comes from
  your own server in the version you run and opens in the app
  (`#/help/doc/…`) — with table of contents, German/English switch and
  pictures; tables and code scroll on the iPhone, pages you have read work
  offline, also in the public demo. The other interface languages read the
  English version with a note. All seven use cases are short texts in seven
  languages in the help, each jumping to its section of the handbook. A small
  Markdown renderer without dependencies shows the pages; it escapes
  everything and allows only permitted links and pictures. New routes
  `GET /api/docs?path=…` and `GET /api/docs/asset` serve only files from an
  allowlist, with sign-in when it is switched on. Only bug reports, the project
  page and the source code of the version still lead to GitHub.
- **Yearly report for everyone (F1025):** the PDF is new for readers without a
  technical background — “The essentials” with big numbers, three-year lines,
  four traffic lights (always with symbol and word) and the three most
  important tasks; “What paid off”; “What to do”; deadlines and dates; money;
  one page per utility; topic pages for solar and battery, heat pump, electric
  car, cheap hours and rented flat (only with data); a small glossary. The
  monthly tables are available as an appendix “Figures in detail”
  (`?detail=1`).
  - **Recommended actions** with priority, deadline and amount — amounts only
    from your own readings and contract prices, marked as measured,
    extrapolated or worked example; anything outside the report year sits in
    a box “As of today”.
  - **Charts** as PDF vectors without a library: monthly bars with the
    previous year, balance line, efficiency scale, traffic lights, timeline,
    energy flow; colours from the utility colour table, darkened for print.
  - **Accessible:** body text from 10 pt, footer “Page x of y”, document
    title, language and bookmarks in the PDF; the print view shows the same
    as HTML.
  - **Language and partial report by link:** `?lang=` and `?utilities=`; the
    PDF link in the interface uses the device language.
  - New guide [Reading the yearly report](docs/en/anleitungen/jahresbericht-lesen.md)
    with a recipe for sending the report via Home Assistant.
- **Security check (N1020)** under Settings → Access and System: sign-in
  mode, proxy header, host list and a self-test whether the web server blocks
  `data/`. **“Sign out everywhere”** ends a person’s sessions on all devices
  (`POST /api/session/logout-everywhere`).
- **Host list in the interface:** administrators enter under Access which
  names the app is reached by (`allowed_hosts`, in addition to
  `ET_ALLOWED_HOSTS`); the current name must be included, so you cannot lock
  yourself out.
- **New energy flow (F1026):** no crossings — sun on top, grid left, battery
  right, house at the bottom, below it heat pump, wall box and the rest;
  values only inside the circles, rings for origin and destination, bands by
  amount, dots at the same speed with density by amount; year and month
  switchable with an in-place transition; tapping sun, grid, battery or house
  highlights its flows. “Reduce motion” shows the calm final picture; screen
  readers get the flows as a list.
- **Contract at a glance** now shows minimum term, price guarantee and the
  follow-on contract.
- **Paging long lists (N1021):** from 51 rows, 25/50/100 per page, remembered
  per device; filter “Only flagged”. Readings and periods show “N in year · M
  in total” and have the year choice including “All years” in the card.
- **API (additive):** `phase` (`future`, `current`, `renewed`, `past`,
  `shadow`) and `values_on` on the contract responses, `phase` also on
  `contract-status`; `contract-status` additionally `min_term_end`,
  `price_guarantee_until`, `auto_renews`; `pv-summary` per month and year with
  `battery`, `heat_pump_kwh`, `ev_charger_kwh` and `flow`.
- **Support (GitHub #28):** Settings → System leads to Buy Me a Coffee; plus a
  section in the README and the “Sponsor” button on GitHub.
- **Done with history (F1024):** hints can be ticked off — a tick at “To do”
  and at reminders, a small dialog with date (can be backdated), note and
  receipt, for a cancellation “cancelled, does not renew”, undo in the hint.
  New tab **Hints → Done** (from “Experienced”): who did what and when, by
  month, filtered by person, period and area; automatic entries name their
  reason (follow-on contract, reading, delivery, service charge statement;
  Home Assistant and evcc as integrations); undo strikes through instead of
  deleting, notes can be added later. Administrators set the retention
  (`activity_keep_months`, default 60 months) and clear the history.
  Objection and CO₂ refund deadlines as well as price increases can now be
  ticked off and appear under “To do”. When deleting a person, an
  administrator can replace their name in the history with “former person”.
  New guide [Settling hints](docs/en/anleitungen/hinweise-erledigen.md).
- **API (additive, class C):** `POST /api/agenda/done`, `GET`/`DELETE
  /api/activity`, `POST /api/activity/{id}/undo`, `PATCH /api/activity/{id}`;
  agenda events with `occurrence`, `can_mark_done`, `done`, `title_key`;
  `contract-status` with `successor`; `reminders/{id}/done` and `dismiss`
  additionally return `activity_id`.

### Changed

- **Doc links** in help, Home Assistant, setup, people, evcc, flexibility and
  the yearly report open the handbook in the app instead of GitHub.
- **Session** slides: 30 days from the last use instead of from sign-in.
- **Docker:** PHP 8.5 in the image and in the CI matrix (GitHub #27); the
  image contains `docs/` and `CHANGELOG.md`; a hardened Compose example is in
  the docs, and CI starts the image that way; a weekly rebuild of the latest
  release tag with an image scan keeps the base current.
- **PDF writer** measures text with the real widths of the standard fonts; the
  CO₂ letter and the charging record wrap cleanly too.
- **Contracts backwards through time (N1021):** Costs → Contracts and the
  utility’s “Contracts & advances” show one order — Upcoming · Current ·
  Ended (collapsed from three) · Quotes for comparison with a link to the
  tariff switch; the group contract is included, special payments are newest
  first. Cards show the values that apply today (unit price, standing charge,
  advance payment), the counts only from “Expert”. In the contract dialog the
  price rows list the newest first, and “+ Row” adds on top.
- **Check a bill:** one period “up to and including” for checking and
  entering; “Enter the supplier’s bill (optional)” is collapsed below the
  result.
- **One form grid for all dialogs (N1021):** six columns, width by content
  (dates and numbers narrow, text wide, notes full width), two columns on the
  iPhone; label, field and hint of a row line up. Fields that belong together
  sit in a box with a heading and their own surface, also in dark mode. Row
  lists (prices, bonuses, special payments, time windows, items) follow one
  pattern — date | amount | extra | ✕ — labelled only above the first row.
  Controls are 36 px high, 44 px with touch.
- **Contract dialog** in the order of a bill: contract → term and
  cancellation → prices → grid fee § 14a → bonuses → special payments →
  revenues → notes. The **meter dialog** starts with role and recording.
- **Settings:** all cards in a grid, top-aligned, narrow ones side by side,
  wide ones at the end of the page; “Active utilities” is narrow with boxes in
  columns; Home Assistant and “Sign-in & access” are each split into two
  cards.
- **Appearance (light/dark):** the icon shows what applies (☀️/🌙), an “A”
  marks “follow the system”, and every click briefly announces the new state —
  before, the step to “follow the system” looked like a click without effect.
- **Follow-on contract instead of a reminder:** if a follow-on contract starts
  without a gap, the cancellation recommendation, the analysis hints and
  “Cancel by” disappear; the overview shows “Follow-on contract … from …”,
  with a gap the reminder names it. Contracts that keep running or have no end
  read “Can be cancelled any time” in the overview.
- **Calendar:** done items keep their UID, get “✓ ” and no advance alarm;
  `/api/summary` no longer counts done items.
- **Hiding a cancellation recommendation** lasts at least until the deadline
  (“Hide until …”).

### Removed

- **Import of v0.9.0 backups** including the routes `POST /api/migration/v09/*`,
  the settings card and the guide.

### Security

Described by class, not by steps. Found in our own security review; please
keep reporting issues as described in [SECURITY.md](SECURITY.md).

- **Privilege escalation in proxy mode** via self-set user headers closed.
- **Missing role check** on the import of old backups — the feature is gone;
  only administrators may delete snapshots.
- **Docker:** PHP-FPM inside the container is only reachable via 127.0.0.1;
  CI checks this.
- **Lockout after failed attempts** per device and per name instead of for the
  whole household, plus an emergency brake; the sign-in response time no
  longer reveals whether a name exists.
- **Protection against DNS rebinding** via the host list in the interface.
- **Availability:** request bodies are read only after sign-in and only up to
  the size limit (413); calls to outside services no longer hold the write
  lock, and the lock has a timeout (503 with Retry-After).
- **Apache:** the protection of `data/` also works without mod_rewrite.
- **Signing out** clears the cached data completely again (regression from
  v3.1.0).
- **CSV export:** formula protection for every cell except numbers; IDs are
  checked when created and in the backup. Values in the Home Assistant
  template are quoted.
- **Outgoing connections** limited (protocol, redirects, response size);
  link-local addresses no longer count as the home network.
- The container’s host name only goes to the trusted proxy; storage paths are
  checked lexically; catalogue texts may only contain `strong`, `em` and
  `code`.
- **Supply chain:** third-party GitHub Actions pinned by commit hash, explicit
  permissions per workflow, Dependabot for Composer too.

### Fixed

- **Yearly report:** text ran past the right margin; “-0” in percentage
  columns; “annual consumption” above solar and battery; temperature and
  degree days for electricity, water and solar; “€0.00” for sub-meters, heat
  quantity and service charges (now explained, for renters the amount from the
  tenancy prices); recommendations from other years; “no open
  recommendations” despite due dates; colliding column headers in the
  charging record; “advance €0” as a suggestion.
- **Water** is no longer recommended for a tariff switch — also not in the
  app’s recommendations.
- **Check a bill** via Costs → Check a bill showed no consumption list: the
  page only calculated with a period in the address. Now it calculates right
  away on both paths, with the last completed billing period by the utility’s
  billing date; switching utility or meter keeps the period.
- **Readings:** “43 readings” in the header but 10 in the list — the number
  counted all years, the list the selected one. Now both are shown.
- **Balance card** showed the replaced older contract when contracts
  overlapped.
- **Energy flow:** lines crossed with a battery and numbers overlapped;
  sun→house delivered more than was generated; in incomplete years the
  sun→house flow was missing.
- **Contract at a glance:** renewed contracts showed a past end, open-ended
  ones a cancellation deadline of “today”, a missed deadline was still named
  as a deadline, labels overlapped, and “today” was a day off at night.
- **Money and weather explainers:** percentages ran past the edge, legend and
  labels overlapped in some languages.
- **Overlapping and floating fields** in the contract and meter dialogs,
  checkbox texts in capitals, floating ✕ buttons, “+ Row” across the full
  width and the field sitting lower in the meter replacement.
- **“Add an offer”** showed the dynamic tariff’s mark-up and VAT even without a
  dynamic tariff — `hidden` now works everywhere.
- **§ 14a module 3:** “from” and “until” are entered the same way; “6” or
  “1530” becomes 06:00 or 15:30.
- **Water contract** scrolled sideways on the iPhone.
- **Moving cancellation deadline:** contracts that keep running or have no end
  created a new “last day to cancel” every day in agenda, calendar and Home
  Assistant (`summary.contract.cancel_by` = today).
- **Hidden cancellation recommendations** came back before the deadline.
- **Adding a follow-on contract** left all of the predecessor’s reminders in
  place.

### Migration

No schema step. New settings (`allowed_hosts`, `activity_keep_months`) have
defaults; the new environment variables `ET_PROXY_USER_HEADER` and
`ET_LOCK_WAIT_S` are optional.

### Tests

- New PHPUnit classes for docs, security, PDF report, contract phase,
  timeline and history; new Node suites `docs.test`, `cache-names.test`,
  `poisoned-render.test`, `lists.test`, `explainer.test`, `forms.test`.
- The test tools run in parallel on their own ports (`ET_TEST_HOST`,
  `ET_DEMO_PORT`).
- 813 test methods (+118). 265 mutation checks, all red.

### Lessons learned

- **Building in parallel means merging carefully** — search the whole
  repository for conflict markers after every merge.
- **One formula in two places needs a shared check** — self-sufficiency is
  computed by the server and the explainer, both checked against one fixture.
- **A deadline of “today” is no deadline** — a reminder needs a fixed date or
  none.
- **Hiding has to work everywhere** — one global `[hidden]` rule instead of
  seven patches.
- **Trusting headers needs a filter in front.**

In detail: [Release process §5](docs/en/entwicklung/release-prozess.md).
