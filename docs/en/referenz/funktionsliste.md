# Feature list: What Energietracker can do

**English** · [Deutsch](../../referenz/funktionsliste.md)

[← Compendium index](../README.md)

<!-- This page is generated from `docs/referenz/funktionen.json` (`node tools/build-funktionen.mjs`). Do not edit by hand. -->

**153 functions in 11 groups, as of 3.15.0.** The groups match the items of the menu. For each function you see what it does for you, which version added it, and what an **AI assistant** (through the AI interface, MCP), **Home Assistant** and **other connections** can do with it. The app shows the same list with filter and search under Help.

- **✓** works fully
- **◐** works in part; the sentence next to it explains how
- **–** does not work, or not yet

For the AI, “reads” means it fetches figures, and “proposes” means it creates a proposal: **nothing is written until you confirm it in the app.** “Not yet” may still come; “stays in the app” is on purpose (settings, people, keys, backup, deleting).

- **AI assistant: 65 of 153.** 52 read, 13 propose, 31 of them work in part. “Not yet”: 33.
- **Home Assistant: 44 of 153** (25 fully, 19 in part).
- **Other connections: 44 of 153.**

| Group | Functions | AI assistant | of which proposals | Home Assistant | Other connections |
|---|---|---|---|---|---|
| [Overview](#overview) | 3 | 3 | 0 | 2 | 0 |
| [To do](#to-do) | 15 | 11 | 2 | 9 | 6 |
| [Meter readings](#meter-readings) | 11 | 4 | 3 | 3 | 7 |
| [Inbox](#inbox) | 8 | 4 | 3 | 1 | 3 |
| [Consumption](#consumption) | 18 | 12 | 0 | 7 | 8 |
| [Costs & contracts](#costs--contracts) | 21 | 15 | 3 | 4 | 5 |
| [Insights](#insights) | 13 | 6 | 1 | 2 | 3 |
| [Household](#household) | 10 | 4 | 1 | 2 | 0 |
| [Connections](#connections) | 21 | 1 | 0 | 11 | 8 |
| [Settings](#settings) | 17 | 0 | 0 | 2 | 4 |
| [Help and getting started](#help-and-getting-started) | 16 | 5 | 0 | 1 | 0 |
| **Total** | **153** | **65** | **13** | **44** | **44** |

See also: [What can I do at each level?](stufen.md), [Connecting an AI assistant](../anleitungen/ki-assistent.md), [Connecting Home Assistant](../anleitungen/home-assistant.md).

## Overview

At a glance: what is due, where the balance stands and how consumption is going. Where: Everyday › Overview.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-uebersicht-antworten"></a>**Three answers at a glance** The overview tells you what to do, whether you will get money back and whether you are using more or less than last year. *(since 3.2, Overview)* | ✓ reads: `get_overview` | ✓ Sensors, “To do” sensor. Balance, consumption this year and the number of open items are available as sensors. | – |
| <a id="f-uebersicht-kacheln"></a>**Tile per utility** For each utility you see consumption, costs and the trend against the same months last year, with a small chart. *(since 1.0, Overview)* | ✓ reads: `get_overview`, `get_consumption` | ◐ Sensors. Consumption this year and the forecast per meter are sensors; the trend against last year is not. | – |
| <a id="f-uebersicht-energie-gesamt"></a>**Total energy** A chart stacks all energy sources per month in kilowatt hours, excluding water and solar power, so you see the whole house at once. *(since 2.16, Overview)* | ◐ reads in part: `get_consumption`. The AI reads the months per utility; only the overview adds up all energy sources. | – | – |

## To do

Everything waiting for you: deadlines, dates, notices, mail and your AI’s proposals. Where: Everyday › To do.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-zutun-offen"></a>**Open items in one place** Deadlines, due readings, recommendations, notices on your rights and new mail sit in one list, most urgent first. *(since 2.12, To do › Open)* | ✓ reads: `get_deadlines`, `get_insights`, `deadlines_check` | ✓ “To do” sensor, Notifications | – |
| <a id="f-zutun-erledigen"></a>**Mark as done, with undo** You tick an item off with a date, note and receipt, and undo it if it was a mistake. *(since 3.4, To do › Open)* | – not yet. The AI sees what is done through get_deadlines, but does not tick anything off. | – | – |
| <a id="f-zutun-termine"></a>**Dates** Maintenance, chimney sweep, calibration deadlines and your own dates, recurring if you like, so nothing is forgotten. *(since 1.3, To do › Dates)* | ◐ proposes, in part: `get_deadlines`, `propose_document`. The AI reads the dates. It only proposes a date together with a document from the inbox and cannot create one on its own. | ✓ “To do” sensor, Notifications. The next date has its own sensor. | ✓ Calendar subscription |
| <a id="f-zutun-fristen"></a>**Notice periods and contract end** The app reminds you in three stages up to the cancellation deadline and tells you when a price guarantee ends or a deadline has been missed. *(since 2.3, To do › Open)* | ✓ reads: `get_deadlines`, `get_contracts` | ✓ “To do” sensor, Notifications | ✓ Calendar subscription |
| <a id="f-zutun-ablesung-faellig"></a>**Reading due** The app tells you when a meter should be read again. *(since 1.0, To do › Open)* | ✓ reads: `get_overview`, `get_deadlines` | ✓ Sensors, Notifications. The “Days since reading” sensor shows it per meter. | ✓ Calendar subscription |
| <a id="f-zutun-zustaendig"></a>**Responsible person** Dates, meters and contracts show who is responsible, and you can filter the list by that. *(since 3.5, To do › Open and Dates)* | ◐ reads in part: `get_deadlines`. The AI reads who is responsible but does not change it. | – | ✓ Calendar subscription (The calendar entry names who is responsible) |
| <a id="f-zutun-empfehlungen"></a>**Recommendations from your data** The app suggests what is worth doing, for example when a month is far above expectation, and you hide what does not apply to you. *(since 1.3, To do › Open)* | ✓ reads: `get_insights` | ◐ Notifications. Only warnings and urgent recommendations are sent as messages. | – |
| <a id="f-zutun-rechte"></a>**Your rights as a customer** In Germany the app checks bills, advance payments and price changes for what you are entitled to, each notice citing the legal provision and its source. *(since 3.11, To do › Open)* | ✓ reads: `get_insights`, `check_bill`, `get_contracts` | ◐ “To do” sensor, Notifications. The notices count as items in “To do”; the text citing the provision is in the app. | – |
| <a id="f-zutun-brief"></a>**Write a letter** From a notice or the contract card the app writes a ready-to-send letter as PDF or text, for example to adjust the advance payment or to give notice. *(since 3.11, To do › Open and Costs & contracts)* | – stays in the app. You create the letter in the app; the AI points you to it. | – | – |
| <a id="f-zutun-ablesung-pruefen"></a>**Check a reading** The app finds readings that do not fit their neighbours or were entered twice, and asks instead of correcting them itself. *(since 3.9, To do › Open)* | ◐ reads in part: `get_overview`, `list_readings`. The AI sees the flag on a reading and the number of flagged readings; you decide in the app. | ◐ “To do” sensor. The item counts in the “To do” sensor. | – |
| <a id="f-zutun-heizgrenze"></a>**Adjust the heating limit** If the heating model fits much better with a different heating limit, the app shows the effect on balance and advance payment and applies it with one click. *(since 3.9, To do › Open)* | ◐ reads in part: `get_deadlines`. The AI sees the item in the list. The effect on balance and advance payment, and applying the change, stay in the app. | ◐ “To do” sensor. The item counts in the “To do” sensor. | – |
| <a id="f-zutun-stand-steht"></a>**Reading unchanged** If an automatically sent reading stays the same for three days, the app tells you and removes the unchanged readings as soon as the meter counts again. For feed-in, battery, EV charger and garden meters, the note only appears when switched on at the meter. *(since 3.14, To do › Open)* | ◐ reads in part: `get_overview`. The AI reads since when a reading has been unchanged; removing unchanged readings is only possible in the app. | ✓ “Same reading” notice | ✓ ioBroker, Node-RED, openHAB (Applies to every reading that arrives through the API) |
| <a id="f-zutun-ki-vorschlaege"></a>**Confirm AI proposals** Whatever your AI wants to enter appears as a proposal in “To do” and is only written when you click “Take over”. *(since 3.12, To do › Open, filter AI proposals)* | ✓ proposes: `propose_reading`, `propose_document`, `apply_proposal`, `cancel_proposal` | – | – |
| <a id="f-zutun-verlauf"></a>**History** You see who did or changed what and when, undo steps and download the history as a table. *(since 3.4, To do › History)* | – not yet | – | ✓ Table (CSV) |
| <a id="f-zutun-zugriffe-ki"></a>**AI access** A log shows which key called which tool and when, without any content. *(since 3.12, To do › History › AI access)* | – stays in the app. You read the log about the AI yourself in the app. | – | – |

## Meter readings

Values come in by hand, by photo, from a file or automatically from the smart home. Where: Everyday › Meter readings and ＋ Add.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-erfassen-durchgang"></a>**All meters in one go** You enter the readings of all meters one after another, on a phone with a Next key, and see the consumption since the last reading straight away. *(since 1.6, Meter readings)* | ✓ proposes: `propose_reading`, `apply_proposal` | ✓ Sending readings | ✓ ioBroker, Node-RED, openHAB |
| <a id="f-erfassen-rueckfragen"></a>**Checks before saving** Before a reading is saved, the app asks about anything odd: a missing decimal separator, a value below the last one, a date in the future. *(since 2.6, Meter readings)* | ✓ proposes: `propose_reading`. An AI proposal goes through the same checks as the form. | ◐ Sending readings. The app flags a falling value as suspect; it only counts once you confirm it. The other checks only apply when typing. | – |
| <a id="f-erfassen-geschaetzt"></a>**Estimated and planned readings** A reading can be marked as estimated or scheduled for a future day; it only counts once that day arrives. *(since 1.0, Meter readings)* | ◐ proposes, in part: `propose_reading`, `list_readings`. The AI reads both marks and can propose a reading as estimated, but not for a future day. | – | – |
| <a id="f-erfassen-foto"></a>**Photo as a receipt** Each reading can have a photo of the meter, resized in the browser and without location data. *(since 3.1, Meter readings)* | – not yet | – | – |
| <a id="f-erfassen-texterkennung"></a>**Suggest the reading from the photo** With your own language model on the home network, the app reads the value from the photo and fills in the field; only you save it. *(since 3.1, Meter readings)* | – not yet | – | ✓ Reading on the home network |
| <a id="f-erfassen-offline"></a>**Entering offline** If a reading from the basement does not reach the server, it waits in the browser and is sent later, without duplicates. *(since 3.1, Meter readings)* | – | – The app inside Home Assistant has no queue, because there the page belongs to Home Assistant. | – |
| <a id="f-erfassen-zeitraum"></a>**Consumption per period** Where the consumption is already known, such as the monthly consumption information for heating and hot water, you enter it instead of a reading. *(since 3.1, Meter readings and Consumption)* | ◐ reads in part: `get_consumption`. The AI reads the consumption, but can only propose meter readings. | – | ✓ Table (CSV) |
| <a id="f-erfassen-lieferung"></a>**Delivery and tank reading** You record heating oil and pellets through deliveries and tank readings instead of meter readings. *(since 1.3, ＋ Add › Delivery or Tank reading)* | – not yet. The AI reads the tank stock but cannot propose a delivery. | – | ✓ Table (CSV) |
| <a id="f-erfassen-csv"></a>**Readings from a table** The app imports a table of readings with a preview: each row shows its effect before anything is written. *(since 1.2, Household › Meters)* | – not yet | – | ✓ Table (CSV) |
| <a id="f-erfassen-zeitreihe"></a>**Time series from portals** The app imports quarter-hour, hourly or daily values from grid operator, inverter or heat pump portals, with column mapping. *(since 3.1, Household › Meters › Import time series)* | – not yet | – | ✓ Files from portals |
| <a id="f-erfassen-umzug"></a>**Moving from another app** Meters and readings move over from the Home Assistant history or from a table, with the same checks as when typing and a backup first. *(since 3.14, Settings › Data and backup, assistant)* | – stays in the app. A move changes a lot of data at once and stays in the app. | ✓ Importing the history | ✓ Table (CSV) |

## Inbox

The app reads your supplier’s mail for you: file it, have it read, check it, take it over. Where: Everyday › Inbox.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-post-ablegen"></a>**File supplier mail** You file a bill, contract confirmation, price change or cancellation as a PDF, from your computer, your phone or automatically through a folder. *(since 3.7, Inbox)* | ◐ reads in part: `list_documents`. The AI sees what is in the inbox. No tool accepts a PDF; it comes in through the inbox. | ✓ Supplier mail by email, Folder in the share | ✓ Watched folder, iPhone shortcut |
| <a id="f-post-auslesen"></a>**Reading with source passages** A language model reads the details from the document, each with a verbatim source passage, and the server flags anything the document does not support. *(since 3.7, Inbox)* | ✓ proposes: `read_document`, `get_document_schema`, `energietracker://dokument/{id}.pdf`. The AI reads the document itself and returns each detail with quote and page; the server checks them as it does in the app. It only gets the original if you switch that on. | – | ✓ Reading on the home network, Reading in the cloud |
| <a id="f-post-uebernehmen"></a>**Check and take over** After a comparison with your data you take over the reading, bill, prices or contract with one click, and the document is then attached as a receipt. *(since 3.7, Inbox)* | ✓ proposes: `get_document`, `propose_document`, `apply_proposal`, `cancel_proposal`, `bill_review` | – | – |
| <a id="f-post-kernaussage"></a>**What does this mean for you?** For each letter the app says in one sentence what it means and what to do, for example the extra costs per year. *(since 3.7, Inbox)* | – not yet | – | – |
| <a id="f-post-vertrag-aus-rechnung"></a>**Contract from the bill** If the meter has no contract yet, an annual bill creates one too: prices per period and the advance payment plan. *(since 3.9, Inbox)* | ✓ proposes: `propose_document`. As part of applying the document, with all prices in the set you confirm. | – | – |
| <a id="f-post-von-hand"></a>**Entering by hand** Without automatic reading, you enter the values next to the open document. *(since 3.7, Inbox)* | – | – | – |
| <a id="f-post-entwurf"></a>**Set up the household from documents** From many documents at once the app drafts the household with meters and contracts, which you check and take over. *(since 3.7, Inbox › Household draft from documents)* | – not yet | – | ✓ Reading on the home network, Reading in the cloud |
| <a id="f-post-akte"></a>**File per contract and meter** Each contract and meter keeps all its documents in date order. *(since 3.7, Costs & contracts and Household › Meters)* | – not yet | – | – |

## Consumption

Per utility: key figures, months, balance and contract, plus solar power, heat pump, wallbox and tank. Where: Everyday › Consumption, one page per utility.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-verbrauch-art"></a>**Consumption per utility** Gas, electricity, water, district heating, heat, heating oil, pellets and solar power each have a page with key figures and a monthly chart. *(since 1.0, Consumption › Overview)* | ✓ reads: `get_consumption`, `get_overview`, `monthly_report` | ◐ Sensors. Consumption this year is a sensor per meter; the months are not. | ✓ Table (CSV) (The monthly overview can be downloaded as a table) |
| <a id="f-verbrauch-monate"></a>**Months and years compared** The monthly table puts each year next to the previous one and shows for each month whether the value is measured, distributed or estimated. *(since 1.0, Consumption › Months)* | ✓ reads: `get_consumption` | – | ✓ Table (CSV) |
| <a id="f-verbrauch-bereinigt"></a>**Measured or weather-adjusted** For heating, the app removes the effect of the weather and answers: did you use more, or was it just colder? *(since 1.3, Consumption › Overview and Months)* | ✓ reads: `get_consumption`. With heat_adjusted the tool returns the adjusted values. | – | ✓ Weather service (The temperatures come from the weather service or a table) |
| <a id="f-verbrauch-wetter-verteilt"></a>**Monthly values by the weather** If a month boundary falls between two readings, the app spreads gas and heat by degree days and solar power by solar radiation. *(since 3.14, Consumption › Months)* | ✓ reads: `get_consumption`. Each monthly row says whether it is measured, distributed or estimated. | – | ✓ Weather service |
| <a id="f-verbrauch-ablesungen"></a>**View and correct readings** All readings of a meter are in one list, with source and note, and can be changed or deleted. *(since 1.0, Consumption › Readings)* | ◐ reads in part: `list_readings`. The AI reads the readings with their basis but cannot change or delete anything. | – | ✓ Table (CSV) |
| <a id="f-verbrauch-saldo"></a>**Balance: credit or additional payment** For each contract you see how advance payments compare with costs, split into what is measured up to the last reading and the estimate up to today. *(since 1.0, Consumption › Balance and contract)* | ✓ reads: `get_overview`, `get_contracts` | ✓ Sensors. The “Balance” sensor also includes the balance at the last reading. | – |
| <a id="f-verbrauch-abrechnung-erwartet"></a>**Expected bill and suggested advance payment** The app estimates the result on the billing date, with a range, and suggests a suitable advance payment. *(since 1.0, Consumption › Balance and contract)* | ✓ reads: `get_contracts`, `get_overview` | ◐ Sensors. The “Balance” sensor includes “Expected at settlement” with a range, but not the suggested advance payment. | – |
| <a id="f-verbrauch-co2"></a>**CO₂ per utility** For each energy source the app calculates the emissions, naming where the factor comes from; for solar power, the CO₂ avoided. *(since 1.7, Consumption › Overview)* | ◐ reads in part: `get_yearly_report`. The AI reads the CO₂ per utility and year, not per month. | – | – |
| <a id="f-verbrauch-co2-preis"></a>**CO₂ price in fuel** In Germany the app shows how much CO₂ price is included in gas, heating oil and district heating. *(since 3.1, Consumption › Overview)* | – not yet | – | – |
| <a id="f-verbrauch-tankbuch"></a>**Tank for heating oil and pellets** A tank ledger of initial stock, deliveries and tank readings gives the stock in the tank and the consumption in between, with estimates marked. *(since 1.4, Consumption › Heating oil or Wood pellets)* | ◐ reads in part: `get_overview`, `get_consumption`. The AI reads stock, fill level and consumption, not the individual deliveries. | ✓ Sensors. Stock and fill level per tank are available as sensors. | ✓ Table (CSV) |
| <a id="f-tank-frueherer-bestand"></a>**Tank with an earlier stock** If you enter the stock on an earlier day when creating the tank, the tank starts there and you see consumption straight away. *(since 3.14, Assistant and Household › Meters)* | – stays in the app. Setting up the household stays in the app. | – | – |
| <a id="f-verbrauch-pv"></a>**Solar power: generation, self-consumption, self-sufficiency** The app shows how much the system generates, what you use yourself, what goes into the grid and what self-consumption saves. *(since 1.7, Consumption › PV generation and PV feed-in)* | ◐ reads in part: `get_consumption`. The AI reads generation and feed-in per month, only the app works out self-consumption and self-sufficiency. | ◐ Sensors. This year’s amount is a sensor for each meter of the system; self-sufficiency is not. | – |
| <a id="f-verbrauch-pv-speicher"></a>**Battery and payback** For the system and battery, the app works out losses, efficiency, full cycles and how far along the payback is. *(since 3.1, Consumption › PV generation)* | ◐ reads in part: `get_overview`. Since v3.15.0 the AI reads saving and payback (`pv_payback`); the battery’s losses, efficiency and full cycles it does not. | – | – |
| <a id="f-verbrauch-einspeisung"></a>**Feed-in payouts** You record what the grid operator has already paid out for the feed-in and see what is still outstanding. Since 3.15 also with its advance plan at the contract: the card counts the advances itself and tells you whether they are enough. The inbox can read its credit statement (since 3.15, experimental). *(since 3.13, Consumption › PV feed-in)* | ◐ reads in part: `get_contracts`, `get_overview`. The AI reads feed-in revenue and payouts but cannot enter any. | ✓ Sensors. Three sensors: already paid out, still outstanding, outstanding at settlement. | – |
| <a id="f-verbrauch-energiefluss"></a>**Energy flow in the house** An animation shows where the electricity flows: sun, grid, battery, house, heat pump and wallbox, for a year, a month or a single day. *(since 3.2, Consumption › Electricity and PV, Insights › Key figures)* | – not yet | ◐ Quarter-hour values. The single-day view needs quarter-hour values, for example from Home Assistant. | ✓ Files from portals (Quarter-hour values also come from portal files) |
| <a id="f-verbrauch-waermepumpe"></a>**Heat pump with seasonal performance factor** From the heat meter and the electricity meter, the app works out how efficiently the heat pump runs, per month and over the heating season. *(since 3.1, Consumption › Heat or Electricity)* | – not yet. The AI’s forecast workshop uses a seasonal performance factor but does not read the measured one. | – | – |
| <a id="f-verbrauch-warmwasser"></a>**Heat for hot water** For hot water meters the app works out how much heat is in the hot water. *(since 3.1, Consumption › Water)* | – not yet | – | – |
| <a id="f-verbrauch-ladestrom"></a>**Charging record for the company car** The monthly amount at the wallbox at contract price or flat rate, as a table and as a PDF with meter readings. *(since 3.1, Consumption › Electricity › Wallbox)* | – not yet | – | ✓ Table (CSV) |

## Costs & contracts

Contracts as they appear on the bill, plus tariff switch, bill check and tenancy. Where: Everyday › Costs & contracts.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-kosten-vertraege"></a>**Contracts & payments** One contract per meter with unit price, standing charge and advance payment, to the day: a price change mid-month applies from that day. *(since 1.0, Costs & contracts › Contracts & payments)* | ◐ proposes, in part: `get_contracts`, `propose_document`. The AI reads contracts with prices, deadlines and balance. Creating or changing one is only possible as a proposal from a document in the inbox. | – | – |
| <a id="f-kosten-boni"></a>**Bonuses and special payments** Sign-up and loyalty bonuses, refunds, additional payments and voluntary advance payments feed into the balance and the comparison. *(since 1.0, Costs & contracts › Contract)* | ◐ reads in part: `get_contracts`. The AI reads bonuses and special payments on the contract but cannot enter any. | – | – |
| <a id="f-kosten-abschlag-rhythmus"></a>**Advance payments on the supplier’s schedule** If the supplier collects every two or three months or on fixed dates, the app counts each advance payment on its date. *(since 3.9, Costs & contracts › Contract)* | ✓ reads: `get_contracts` | – | – |
| <a id="f-kosten-gruppenvertrag"></a>**One contract for several meters** Peak and off-peak, or meters side by side, run under one contract with one standing charge; balance and forecast cover the whole group. *(since 3.1, Costs & contracts › Contract)* | ✓ reads: `get_contracts`, `get_overview`, `list_meters` | ✓ Sensors. The group appears as its own device with balance and forecast. | – |
| <a id="f-kosten-fernwaerme"></a>**District heating with capacity and metering charges** The district heating contract holds capacity charge, metering charge and connected load as shown on the bill. *(since 3.1, Costs & contracts › Contract)* | – not yet. The AI reads unit price, standing charge and advance payment; the tool does not list capacity and metering charges separately. | – | – |
| <a id="f-kosten-wasser"></a>**Water in three parts** The app calculates drinking water, waste water and rainwater (by sealed area) separately, as fee assessments do. *(since 1.0, Costs & contracts › Contract)* | – not yet. The AI reads the balance and costs of the water contract, but not the three parts separately. | – | – |
| <a id="f-kosten-14a"></a>**Controllable consumers under § 14a** The reduced grid fee for a heat pump or wallbox is set on the electricity contract, including the grid operator’s time windows. *(since 3.1, Costs & contracts › Contract)* | – not yet | – | – |
| <a id="f-kosten-monatspreise"></a>**Monthly prices for a dynamic contract** For a dynamic electricity contract the app imports the monthly prices from a file. *(since 3.1, Costs & contracts › Contract)* | – not yet | – | ✓ Table (CSV) |
| <a id="f-kosten-fruehere"></a>**Past contracts** Ended and replaced contracts have their own view with term, prices, balance and bill. *(since 3.12, Costs & contracts › Past contracts)* | ✓ reads: `get_contracts`. The tool includes expired contracts on request. | – | – |
| <a id="f-kosten-widerspruch"></a>**Conflicting contracts** If a contract overlaps a later one, the app tells you and offers to set the end date. *(since 3.11, Costs & contracts and To do)* | ◐ reads in part: `get_deadlines`. The AI sees the item in the list; you resolve it in the app. | ◐ “To do” sensor. The item counts in the “To do” sensor. | – |
| <a id="f-kosten-preiserhoehung"></a>**Price increase and special right to terminate** If the supplier announces higher prices, the app shows the extra costs, your special right to terminate and the last day to use it. *(since 2.9, Costs & contracts and To do)* | ✓ reads: `get_overview`, `get_deadlines`, `get_insights` | ✓ “To do” sensor, Notifications | ✓ Calendar subscription |
| <a id="f-kosten-wechsel"></a>**Tariff switch** The app gives the annual consumption for comparison sites, the switch date from contract end and notice period, and ranks your offers by their long-term costs. *(since 2.3, Costs & contracts › Tariff switch)* | ◐ reads in part: `run_scenario`. The AI calculates an offer against your consumption. It does not read your saved offers, the ranking or the switch date. | – | – |
| <a id="f-kosten-rueckblick"></a>**Looking back: what would another tariff have cost?** The app applies the same offers to your measured consumption, month by month. *(since 1.3, Costs & contracts › Tariff switch)* | – not yet | – | – |
| <a id="f-kosten-dynamik"></a>**Dynamic tariff check with wholesale prices** The app works out what a dynamic electricity tariff would have cost, using wholesale prices and, where available, your own load profile. Since 3.15 the card “Is a dynamic tariff worth it?” answers with a range against your bill. *(since 3.1, Costs & contracts › Tariff switch)* | ✓ reads: `get_dynamic_tariff_check` | – | ✓ Wholesale electricity prices, Table (CSV) |
| <a id="f-kosten-bereithalten"></a>**Ready for the switch** Market location, meter number and last reading are ready to copy, just as the new supplier asks for them. *(since 3.1, Costs & contracts › Tariff switch)* | ◐ reads in part: `list_meters`. The AI always reads the last reading, and identifiers only if you switch that on. | – | – |
| <a id="f-kosten-rechnung-pruefen"></a>**Check a bill** The app recalculates the annual bill section by section and says “matches” or “check”, with reasons. *(since 2.5, Costs & contracts › Check a bill)* | ✓ reads: `list_bills`, `check_bill`, `bill_review` | – | – |
| <a id="f-kosten-rechnung-buchen"></a>**Record and book a bill** You enter the values “According to the bill” or take them from the inbox, and book the result as an additional payment or a credit. *(since 3.1, Costs & contracts › Check a bill)* | ◐ proposes, in part: `propose_document`, `list_bills`. Only from a document in the inbox, as a proposal that you confirm. | – | – |
| <a id="f-kosten-gas-umrechnung"></a>**Gas: volume correction factor and calorific value** The app converts cubic metres into kilowatt hours using the values on your bill and the dates they apply from. *(since 2.5, Household › Utilities and Check a bill)* | ◐ proposes, in part: `check_bill`, `propose_document`. The AI’s bill check reports gas factors that differ. It only proposes new values from a document in the inbox. | – | – |
| <a id="f-kosten-miete"></a>**Tenancy: is the prepayment enough?** If you pay for heating and water through service charges, you see the prepayment against the expected costs and the right amount per month. *(since 3.1, Costs & contracts › Tenancy)* | – not yet | – | – |
| <a id="f-kosten-nebenkosten"></a>**Service charge statements with deadlines** You file the landlord’s statements with their PDF, and the deadlines for the statement and objections appear in “To do” and the calendar. *(since 3.1, Costs & contracts › Tenancy)* | ◐ reads in part: `get_deadlines`. The AI reads only the deadlines, not the statements. | ◐ “To do” sensor, Notifications. The deadlines count as items in “To do”. | ✓ Calendar subscription |
| <a id="f-kosten-co2-teilen"></a>**Sharing CO₂ costs with the landlord** For tenants in Germany the app works out the landlord’s share and writes the cover letter as a PDF. *(since 3.1, Costs & contracts › Tenancy)* | ◐ reads in part: `get_deadlines`. The AI reads only the deadline for the refund, not the calculation behind it. | – | ✓ Calendar subscription (The deadline for the refund is in the subscription) |

## Insights

Understand and look ahead: key figures, analysis, forecast, flexibility and the annual report. Where: Everyday › Insights.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-auswertung-effizienz"></a>**Building efficiency** Heating consumption per square metre and year is shown in classes A+ to H, alongside a certificate-style figure. *(since 1.3, Insights › Key figures)* | ◐ reads in part: `get_insights`. The AI reads the efficiency notices, not the card with class and figure. | – | – |
| <a id="f-auswertung-einordnung"></a>**Benchmark as a traffic light** Household electricity, heating per square metre and water per person are set against benchmarks, each row with a traffic light and one sentence. *(since 3.1, Insights › Key figures)* | – not yet | – | – |
| <a id="f-auswertung-schaubilder"></a>**Charts with your figures** Animated explainer charts show where your money goes, whether it was colder or you used more, and how your contract is doing. *(since 3.2, Insights › Key figures and Consumption)* | – The AI reads the figures behind them through balance, consumption and contracts. | – | – |
| <a id="f-auswertung-analyse"></a>**Analysis: heating signature and years compared** Consumption and temperature side by side: five models show how your house responds to cold, and unusual months stand out. *(since 1.0, Insights › Analysis)* | ◐ reads in part: `get_forecast`, `get_insights`. The AI reads the chosen model with its goodness of fit and notes on unusual months, but not the scatter chart or the model comparison. | – | ✓ Weather service |
| <a id="f-auswertung-zaesur"></a>**Baseline date: before and after a renovation** You enter the date of a renovation on the meter; from then on every analysis starts afresh, and the effect is shown as before and after. *(since 2.4, Insights › Analysis and Household › Meters)* | – not yet | – | – |
| <a id="f-auswertung-prognose"></a>**Forecast with uncertainty band** The app estimates consumption and costs for the coming months from your history and the local climate, with the range covering most years. *(since 1.0, Insights › Forecast)* | ✓ reads: `get_forecast`, `get_overview` | ✓ Sensors. The “Forecast 12 months” sensor per meter, and for groups the costs too. | ✓ Weather service |
| <a id="f-auswertung-werkstatt"></a>**Forecast workshop: what if?** The house in three stages: what it costs today, what saving without money brings and how a budget saves the most. *(since 3.6, Insights › Forecast)* | ✓ proposes: `run_scenario`, `run_house_scenario`, `get_workshop_stages`, `propose_workshop_scenario`, `workshop_proposal`. The AI calculates like the workshop and proposes a selection to it. It is only taken over in the workshop, which sets the inputs of the page; nothing is saved. | – | – |
| <a id="f-auswertung-massnahmen"></a>**Compare measures** Insulation, new heating, a solar system, a battery or an electric car: the workshop calculates every combination within the limits and suggests three. *(since 3.6, Insights › Forecast › Invest)* | ✓ reads: `run_scenario` | – | – |
| <a id="f-auswertung-ergebnis"></a>**The result as a report** The workshop passes on its result as a report in a PDF; the annual report attaches a saved scenario. *(since 3.6, Insights › Forecast)* | – get_workshop_stages returns the figures; the server sets the report as a PDF. | – | – |
| <a id="f-auswertung-fachleute"></a>**For experts: assumptions, model, spread** If you want the details, you see every assumption with its origin, choose the model and heating curve, set the spreads and see all combinations. *(since 3.6, Insights › Forecast › Expert)* | – not yet | – | – |
| <a id="f-auswertung-flex"></a>**Flexibility: when electricity is cheap** From consumption and wholesale price per quarter hour, the app shows what shifting has gained and names cheap hours with sunshine. *(since 3.3, Insights › Flexibility)* | – not yet | ◐ Quarter-hour values. Home Assistant supplies the quarter-hour values; the analysis is only in the app. | ✓ Wholesale electricity prices, Files from portals |
| <a id="f-auswertung-hebel"></a>**Your lever per appliance** The app works out in money what shifting can gain for the car, heat pump, battery, washing machine and dishwasher. *(since 3.6, Insights › Flexibility and Overview)* | – not yet | – | – |
| <a id="f-auswertung-jahresbericht"></a>**Annual report as PDF and for printing** The year for readers without a technical background: the essentials with traffic lights, what to do, deadlines, money and one page per utility. *(since 1.3, Insights › Annual report)* | ◐ reads in part: `get_yearly_report`, `yearly_report`. The AI reads the report’s figures and summarises it; the PDF stays in the app. | – | – |

## Household

What you set up once: meters, people, building and utilities. Where: Setup › Household.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-haushalt-zaehler"></a>**Manage meters** All meters are in one place, several per utility, with roles such as heat pump, wallbox, cold or hot water. *(since 1.0, Household › Meters)* | ◐ reads in part: `list_meters`. The AI reads meters, roles and groups but cannot create or change any. | ✓ Sensors, Sending readings. Each meter appears as a device; an alias maps the values from Home Assistant. | – |
| <a id="f-haushalt-zaehlertausch"></a>**Meter swap** A meter groups its devices with serial number, installation, removal, start and final reading, so consumption across the swap is correct. *(since 1.0, Household › Meters)* | ◐ proposes, in part: `propose_document`. Only from a document in the inbox, such as a bill with a new meter number, as a proposal that you confirm. | – | – |
| <a id="f-haushalt-subzaehler"></a>**Sub-meters and groups** A sub-meter behind the main meter is not counted twice, and groups combine meters into one total. *(since 1.8, Household › Meters)* | ◐ reads in part: `list_meters`. The AI reads the structure but cannot change it. | ◐ Sensors. A group with its own contract appears as a device; other groups do not. | – |
| <a id="f-haushalt-messkonzept"></a>**“Set up metering concept” assistant** The assistant asks about the layout in the meter cabinet, shows it as a diagram and creates meters, registers, groups and contracts. *(since 3.9, Household › Utilities and Household › Meters)* | – stays in the app. Setting up the household stays in the app. | – | – |
| <a id="f-haushalt-anlage"></a>**Solar system, battery and heat pump on the meter** Investment, commissioning, battery, plug-in solar device and the heat pump’s electricity meter are stored on the meter, as the basis for payback and seasonal performance factor. *(since 3.1, Household › Meters)* | – not yet | – | – |
| <a id="f-haushalt-zaehler-loeschen"></a>**Delete a meter with its data** An admin deletes a meter with all its values and references, after a confirmation and with a backup first. *(since 3.14, Household › Meters)* | – stays in the app. Deleting stays in the app. | – | – |
| <a id="f-haushalt-personen"></a>**People in the household** Names for “Responsible” on dates, meters and contracts, even without sign-in. *(since 3.9, Household › People)* | – stays in the app. You manage people in the app. | – | – |
| <a id="f-haushalt-gebaeude"></a>**Building and tenure** Living area, building, heating, hot water and whether you rent: these determine efficiency, benchmark and the pages that suit you. *(since 1.3, Household › Building)* | – stays in the app. Settings stay in the app. | – | – |
| <a id="f-haushalt-arten"></a>**Choose utilities** You switch on what your home has, and the menu shows only those utilities. *(since 1.3, Household › Utilities)* | – stays in the app. Settings stay in the app. | – | – |
| <a id="f-haushalt-abrechnungsjahr"></a>**Billing year with billing date** Each utility uses your supplier’s billing date, and the overview, balance and annual report calculate by calendar year or billing year, as you choose. *(since 3.6, Household › Utilities, switch in the overview)* | ✓ reads: `get_consumption`, `get_yearly_report`. On request, both tools return billing years instead of calendar years. | – | – |

## Connections

What talks to the app and what receives its data. All of it is optional. Where: Setup › Connections.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-verb-liste"></a>**Connections at a glance** A list shows what talks to the app, what is set up and what is off; without any connection, everything works by hand. *(since 3.12, Connections)* | – | – | – |
| <a id="f-verb-auslesen"></a>**Set up reading mail and photos** Set up once who reads the mail: a language model on your home network or a cloud service with your key. *(since 3.7, Connections › Reading mail and photos)* | – stays in the app. Settings stay in the app. | – | ✓ Reading on the home network, Reading in the cloud |
| <a id="f-verb-ha-staende"></a>**Meter readings from Home Assistant** With a token, an alias per meter and ready-made templates, Home Assistant sends readings automatically, including as a batch after an outage. *(since 1.9, Connections › Home Assistant)* | – stays in the app. Settings and token stay in the app. | ✓ Sending readings | – |
| <a id="f-verb-ha-viertelstunden"></a>**Quarter-hour values from Home Assistant** If Home Assistant sends a timestamped reading every 15 minutes, the app knows the consumption per quarter hour. *(since 3.3, Connections › Home Assistant)* | – not yet | ✓ Quarter-hour values | – |
| <a id="f-verb-ha-sensoren"></a>**Values back to Home Assistant** Balance, consumption this year, forecast, days since the last reading, tank and payouts appear as sensors in Home Assistant. *(since 3.1, Connections › Home Assistant)* | – The AI reads the same figures with get_overview, plus the basis of each figure. | ✓ Sensors | – |
| <a id="f-verb-ha-integration"></a>**Integration from the Marketplace** The integration (Marketplace, formerly HACS) sets up all sensors without YAML, and each meter becomes a device. *(since 3.12, Home Assistant › Devices & services)* | – | ✓ Sensors, “To do” sensor | – |
| <a id="f-verb-ha-zutun"></a>**“To do” sensor** A sensor in Home Assistant counts the open items and names the next item and the next date. *(since 3.9, Connections › Home Assistant)* | – The AI reads the same list with get_deadlines. | ✓ “To do” sensor | – |
| <a id="f-verb-ha-benachrichtigungen"></a>**Notifications to Home Assistant** The app sends due dates, deadlines, warnings and new mail to Home Assistant on its own, each message only once. *(since 3.9, Connections › Notifications)* | – stays in the app. Settings stay in the app. | ✓ Notifications, HTTPS with your own certificate | – |
| <a id="f-verb-ha-app"></a>**As an app in Home Assistant** With Home Assistant OS, Energietracker runs as an app in the sidebar without a separate Docker host, and its data is in Home Assistant’s backups. *(since 3.5, Home Assistant › Settings › Apps)* | – The AI interface is available there too, through an exposed port. | ✓ App in the sidebar, Home Assistant backup. Entering offline and installing as a phone app do not work in the sidebar. | – |
| <a id="f-verb-ha-app-updates"></a>**App updates in Home Assistant** As an app in Home Assistant, the settings point to “Auto update” instead of the app’s own new version notice, with a link to the app’s info page. *(since 3.14, Settings › Display and reminders)* | – | ✓ App in the sidebar | – |
| <a id="f-verb-ha-anmeldung"></a>**Sign-in through Home Assistant** In the app for Home Assistant, every Home Assistant user opens Energietracker without a separate password. *(since 3.5, Home Assistant › Sidebar)* | – | ✓ Sign-in through Home Assistant | – |
| <a id="f-verb-systeme"></a>**ioBroker, Node-RED and openHAB** Other systems in the house send readings the same way as Home Assistant. *(since 3.1, Connections › Keys)* | – | – | ✓ ioBroker, Node-RED, openHAB |
| <a id="f-verb-wetter"></a>**Weather data for your location** The app fetches temperatures and the 30-year climate for your location, updates daily or imports a table. *(since 1.0, Connections › Weather data)* | – not yet. The AI reads weather-adjusted values, not the temperatures themselves. | – | ✓ Weather service, Table (CSV) |
| <a id="f-verb-evcc"></a>**Charging sessions from evcc** Wallbox charging sessions come from evcc as a file or fetched over the home network, per month with amount, solar share and price. *(since 3.2, Connections › evcc and Consumption › Electricity)* | – not yet | – | ✓ evcc |
| <a id="f-verb-kalender"></a>**Calendar subscription** Dates, cancellation deadlines, contract ends and due readings appear in your own calendar, with advance warning. *(since 3.1, Connections › Calendar)* | – not yet. The AI reads the deadlines themselves with get_deadlines. | ◐ Calendar in Home Assistant. Home Assistant can add the subscription as a calendar. | ✓ Calendar subscription |
| <a id="f-verb-ki"></a>**Connect AI assistants** You switch on the AI interface (MCP), create a key and copy the template for your AI program; it is off by default. *(since 3.12, Connections › AI assistants)* | – stays in the app. Switching on and keys stay in the app. | – | – |
| <a id="f-verb-ki-prompts"></a>**Ready-made tasks for the AI** Monthly report, annual report, checking a bill and “What is coming up?” are ready-made tasks in the AI program. *(since 3.12, in the AI program)* | ✓ reads: `get_overview`, `get_consumption`, `get_contracts`, `get_deadlines`, `get_yearly_report`, `check_bill`, `monthly_report`, `yearly_report`, `bill_review`, `deadlines_check` | – | – |
| <a id="f-verb-ki-schutz"></a>**Safeguards for the AI** Nothing is written until you confirm in the app, identifiers and originals only go out with their own switch, and each key has rate limits. *(since 3.12, Connections › AI assistants)* | – The protection applies to every tool and can only be changed in the app. | – | – |
| <a id="f-verb-schluessel"></a>**Keys in one place** You create the Home Assistant token, AI keys and API keys with read or admin rights in one place, and revoke them there. *(since 2.6, Connections › Keys)* | – stays in the app. You manage keys in the app. | – | ✓ Open API |
| <a id="f-verb-api"></a>**Open API for your own scripts** Everything the user interface can do also works through the API, with a stability promise. *(since 2.6, Help › Handbook › API reference)* | – The AI uses its own tools, not this API. | – | ✓ Open API, ioBroker, Node-RED, openHAB |
| <a id="f-verb-heimnetz"></a>**Home network security** With your own root certificate, the app reaches services on the home network over HTTPS. *(since 3.10, Connections › Home network security)* | – stays in the app. Settings stay in the app. | ◐ HTTPS with your own certificate. Applies to notifications sent to a Home Assistant with a self-signed certificate. | ✓ evcc (Also applies to fetching from evcc), Reading on the home network (Also applies to text recognition and reading on the home network) |

## Settings

Language and country, display, backup, access and the calculation parameters. Where: Setup › Settings.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-einst-suche"></a>**Settings with search** You search for what you want to change, and “For you” shows what belongs to your household. *(since 3.12, Settings › Overview)* | – | – | – |
| <a id="f-einst-stufen"></a>**Usage levels** Beginner, Experienced or Expert: the level decides what the interface shows; every level calculates everything. *(since 3.2, Top bar and Settings › Overview)* | – The AI gets the same at every level. | – Home Assistant gets the same at every level. | – |
| <a id="f-einst-sprachen"></a>**Seven languages** German, English, French, Italian, Spanish, Portuguese and Dutch, selectable per device or person. *(since 2.1, Settings › Region and language)* | – Texts for the AI exist in German and English; the AI still answers in your language. | – The integration comes in the same seven languages. | – |
| <a id="f-einst-laender"></a>**Country profiles** For nine countries, currency, formats, time zone, heating limit, CO₂ factor, gas units and billing terms are set correctly. *(since 2.7, Settings › Region and language)* | – stays in the app. Settings stay in the app. | – | – |
| <a id="f-einst-darstellung"></a>**Light, dark or system** One button cycles through the modes; the icon shows the current one. *(since 1.2, Top bar)* | – | – | – |
| <a id="f-einst-erinnerungen"></a>**Display and reminders** You decide what the overview shows and how many days ahead the app reminds you of deadlines and readings. *(since 3.12, Settings › Display and reminders)* | – stays in the app. Settings stay in the app. | – | – |
| <a id="f-einst-sicherung"></a>**Backup and restore** All data including photos goes into one file, checked and shown as a preview before restoring, and before every restore the app makes a backup of the current state. *(since 1.0, Settings › Data and backup)* | – stays in the app. Backups stay in the app. | ◐ Home Assistant backup. With the app in Home Assistant, the data is also in its backups. | – |
| <a id="f-einst-wieder-in-betrieb"></a>**Up and running again after a restore** After a restore, a list takes you through what the backup does not contain: sign-ins, tokens and connections. *(since 3.14, Overview after restoring)* | – | – The list reminds you to re-enter the token and address in Home Assistant. | – |
| <a id="f-wieder-in-betrieb-verbindungen"></a>**Check connections after restoring** The list names the connections that are set up and have their own page, and just opening the Connections page ticks the item off. *(since 3.14, Overview after restoring and Connections)* | – stays in the app. Settings stay in the app. | – | – |
| <a id="f-einst-export"></a>**Export as a table** You download the monthly overview, meter readings, deliveries, periods and temperatures as a table for Excel, LibreOffice or scripts. *(since 1.2, Settings › Data and backup)* | – not yet. The AI reads the same figures through its tools; it does not get a file. | – | ✓ Table (CSV) |
| <a id="f-einst-belege"></a>**Manage receipts** Photos and documents attached to readings, bills and contracts are in one list. *(since 3.1, Settings › Data and backup)* | – not yet | – | – |
| <a id="f-einst-anmeldung"></a>**Sign-in** No sign-in by default; optionally a password or a proxy in front of the app. *(since 2.6, Settings › Access and security)* | – stays in the app. Sign-ins stay in the app. | – | ✓ Sign-in through a proxy |
| <a id="f-einst-benutzer"></a>**Users and roles** With sign-in, each person has their own account, the role Admin or Member, and their own level and language. *(since 3.2, Settings › Access and security)* | – stays in the app. People and sign-ins stay in the app. | ◐ Sign-in through Home Assistant. In the app for Home Assistant, these are the Home Assistant users. | – |
| <a id="f-einst-sicherheit"></a>**Security check, host names and embedding** The app shows how it can be reached, and you decide under which names it answers and whether it may be embedded. *(since 2.6, Settings › Access and security)* | – stays in the app. Settings stay in the app. | – | – |
| <a id="f-einst-rechnen"></a>**Calculation parameters** Forecast model, recommendations, CO₂ factors and CO₂ price can be adjusted, each default names its source. *(since 3.12, Settings › Calculation)* | – stays in the app. Settings stay in the app. | – | – |
| <a id="f-einst-system"></a>**Version, diagnostics and health check** The System page shows the version and data directory and checks that everything is running. *(since 1.2, Settings › System)* | – stays in the app. Operation and diagnostics stay in the app. | – | ✓ Open API (The health check also serves Docker and uptime monitors) |
| <a id="f-einst-neue-version"></a>**New version notice** The app tells you when a new version is out and shows what’s new after the update. *(since 3.6, Settings › Display and reminders)* | – | – | ✓ Version check |

## Help and getting started

From the first start to looking things up: assistant, sample households, handbook and use on the phone. Where: Footer › Help, assistant on first start.

| Function | AI assistant | Home Assistant | Other connections |
|---|---|---|---|
| <a id="f-hilfe-assistent"></a>**“Set up my home” assistant** Six stations, one question each, lead to your own home; afterwards it has exactly the meters it needs. *(since 3.2, on first start, later “Set up again”)* | – stays in the app. Setting up the household stays in the app. | – | – |
| <a id="f-hilfe-balkonkraftwerk"></a>**Plug-in solar device in the assistant** A plug-in solar device only gets the generation meter, without a feed-in meter, and the list leads you to the assumed self-consumption. *(since 3.14, Assistant › My home › What else do you have?)* | – stays in the app. Setting up the household stays in the app. | – | – |
| <a id="f-hilfe-erste-schritte"></a>**Getting started and home status** A list leads from the first reading to the contract and ticks itself off from your data; the top always shows where your home stands. *(since 2.13, Overview and Help)* | – | – | – |
| <a id="f-hilfe-beispiel"></a>**View sample households** Five sample households and a showcase show the app with data; your own data stays untouched, and “Leave” takes you back to where you were. *(since 3.2, Assistant and Settings › Data and backup)* | ◐ reads in part: `get_overview`. If a sample household is loaded, the overview tells the AI first so that it does not present those figures as yours. Loading and leaving stay in the app. | ◐ Sending readings. Readings that arrive in the meantime are held back and added to your own home when you leave. | – |
| <a id="f-hilfe-neu-anfangen"></a>**Start over** You empty the home completely or keep meters and contracts, always with a backup beforehand. *(since 3.14, Settings › Data and backup)* | – stays in the app. Deleting stays in the app. | – | – |
| <a id="f-hilfe-wegweiser"></a>**Setup guide: which way suits you?** A few questions lead to the right setup, from no connection at all to a smart home, each way shown as a picture. *(since 3.12, Help › Setup guide)* | – | – | – |
| <a id="f-hilfe-karte"></a>**How to set up** A map shows every question of the setup and marks where you are now. *(since 3.14, Help › How to set up)* | – | – | – |
| <a id="f-hilfe-handbuch"></a>**Handbook in the app** The whole handbook is on your own server, matching your version and available offline, in German and English. *(since 3.4, Help › Handbook)* | ✓ reads: `energietracker://hilfe/{path}`. Every page of the handbook is available to the AI as reading material. | – | – |
| <a id="f-hilfe-suche"></a>**Search in help and handbook** At the top of Help you search terms, use cases and the whole handbook, and a result takes you to its section. *(since 3.14, Help and Help › Handbook)* | – | – | – |
| <a id="f-hilfe-abschnitte"></a>**Expandable sections** In Help and the handbook, content sits in expandable sections, collapsed when you open the page, and a link opens its section. *(since 3.14, Help and Help › Handbook)* | – | – | – |
| <a id="f-funktionsliste"></a>**What Energietracker can do** A table lists every function of the app and which of them the AI, Home Assistant and other connections can use. *(since 3.14, Help › What Energietracker can do)* | ✓ reads: `energietracker://hilfe/{path}`. The handbook page with the table is available to the AI as reading material. | – | – |
| <a id="f-hilfe-glossar"></a>**Glossary and tap-to-explain** Technical terms have an ⓘ next to them that explains the term, including how it is worded on bills in your country. *(since 2.13, everywhere and Help › Glossary)* | ✓ reads: `energietracker://hilfe/glossar`. Glossary and formulas are available to the AI as reading material. | – | – |
| <a id="f-hilfe-herkunft"></a>**Where a figure comes from** Every figure says whether it is measured, entered, distributed, assumed or estimated. *(since 3.7, everywhere, with ≈ on estimated values)* | ✓ reads: `get_overview`, `get_consumption`, `list_meters`, `energietracker://hilfe/herkunft`. Every read-only tool returns the basis of each figure. | – | – |
| <a id="f-hilfe-anwendungsfaelle"></a>**Use cases and guides** Typical households, from a rented flat to a house with a heat pump, are described step by step. *(since 3.2, Help)* | – The AI reads the pages as part of the handbook. | – | – |
| <a id="f-hilfe-handy"></a>**Like an app on the phone** A bar at the bottom puts “＋ Add” within thumb reach, dialogs open as sheets, and the page can be added to the home screen. *(since 2.11, Phone and tablet)* | – | – In the Home Assistant sidebar the page cannot be installed as a separate phone app. | – |
| <a id="f-hilfe-barrierearm"></a>**For keyboard and screen readers** Contrast to WCAG AA, with the figures as a table below each chart and a short description for screen readers. *(since 2.0, everywhere)* | – | – | – |

## Ways to Home Assistant

- **Sending readings:** Home Assistant sends meter readings automatically, including as a batch after an outage.
- **Quarter-hour values:** Timestamped readings give the consumption per quarter hour.
- **Sensors:** For each meter the integration shows the balance, consumption this year, forecast and days since the last reading, plus tank and payouts.
- **“To do” sensor:** A sensor counts the open items and names the next item and the next date.
- **Notifications:** The app sends due dates, deadlines, warnings and new mail to Home Assistant on its own, each message only once.
- **App in the sidebar:** Energietracker runs as an app in Home Assistant and sits in its sidebar.
- **Sign-in through Home Assistant:** In the app for Home Assistant, Home Assistant users sign in without a separate password.
- **Supplier mail by email:** Home Assistant passes an email attachment on to the inbox.
- **Folder in the share:** The app for Home Assistant reads a folder in “share” as its inbox.
- **Importing the history:** Meters and readings move over from the Home Assistant history, with a preview and a backup first.
- **“Same reading” notice:** If a reading from Home Assistant stays the same for three days, the app tells you and, if you wish, removes the unchanged readings.
- **Calendar in Home Assistant:** Home Assistant can add the app’s calendar subscription as a calendar.
- **Home Assistant backup:** With the app, the data lives in the app’s storage and so in Home Assistant’s backups.
- **HTTPS with your own certificate:** The app also reaches Home Assistant over HTTPS with a self-signed certificate.

## Other connections in detail

- **evcc:** Wallbox charging sessions from evcc, as a file or fetched over the home network.
- **Calendar subscription:** Dates and deadlines as a subscription for any calendar app.
- **Weather service:** Temperatures and the climate normal for your location from Open-Meteo (can be switched off).
- **Wholesale electricity prices:** Wholesale prices from SMARD, fetched only when you ask, or from a file.
- **Reading on the home network:** Your own language model on the home network reads mail and meter photos; nothing leaves the house.
- **Reading in the cloud:** A cloud service reads the mail with your own key, and only if you switch it on.
- **Watched folder:** A PDF placed in the watched folder lands in the inbox automatically.
- **iPhone shortcut:** Share, then choose Energietracker, to file a document from an iPhone or iPad.
- **ioBroker, Node-RED, openHAB:** Other systems in the house send readings the same way as Home Assistant.
- **Files from portals:** Import files from the grid operator, metering operator, inverter or heat pump, with column mapping.
- **Table (CSV):** In or out as a table, for Excel, LibreOffice and scripts.
- **Open API:** Your own scripts and programs read and write through the API, with a key.
- **Sign-in through a proxy:** A proxy in front of the app handles sign-in.
- **Version check:** The app checks GitHub for a new version (can be switched off).
