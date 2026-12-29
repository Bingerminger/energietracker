# Settings — every key

[Deutsch](../../referenz/einstellungen.md) · **English**

[← Compendium index](../README.md)

Every setting with key, default, place in the interface and effect. Through the
API, `GET`/`PATCH /api/settings` reads and writes the same keys
([API reference](api.md)); the app rejects invalid values with 400. Keys stay
stable: anything is removed only with a new major version and after notice — the
deprecated ones are at the end.

Since v3.2.0 a household can have several people with roles
([Users in the household](../anleitungen/benutzer.md)). Forty-six keys can then
only be changed by admins, because they make the app talk to other addresses,
let it be embedded, block names, shorten the history or hand data to the
outside: `frame_ancestors`, `ocr_endpoint`, `evcc_endpoint`, (since v3.4.0)
`allowed_hosts` and `activity_keep_months`, and (since v3.7.0) `inbox_provider`,
where supplier mail goes to be read, and `inbox_cloud_enabled`,
`inbox_cloud_provider`, `inbox_cloud_endpoint` and `inbox_cloud_model`, (since
v3.9.0) `ha_notify_enabled`, `ha_notify_target`, `ha_notify_url` and
`ha_notify_service`, whether and where notifications to Home Assistant go,
(since v3.10.0) `home_ca_pem` and `home_tls_insecure`, whom connections into
the home network trust, (since v3.12.0) `mcp_enabled`,
`mcp_share_identifiers`, `mcp_share_documents` and `mcp_apply_in_app`, whether and what an AI may
read and who confirms a change, `language`, `country`, `currency` and `timezone`, the default for everyone, and `update_check`, `location_name`, `latitude`, `longitude` and `weather_auto_fill`, whether the app asks for new versions and which location it gives the weather service, and (since v3.13.0) `letters_admin_only`; while it is on, the details for letters join them (`letter_sender_name`, `letter_sender_address`, `letter_supply_address`). Since v3.13.0 also the remaining settings of text recognition and of reading documents, `ocr_api`, `ocr_model`, `ocr_timeout_s`, `inbox_model`, `inbox_timeout_s` and `inbox_cloud_timeout_s`, and of the Home Assistant notification, `ha_notify_events` and `ha_notify_hour`, and the storage for receipts, `attachments_max_mb` (they apply to everyone). Since v3.14.0 also the answers of the setup, `setup_pending`, `setup_persona`, `setup_way`, `setup_source` and `setup_equipment`: the admins set up the home. Since v3.15.0 also the utilities, `active_utilities` (up to v3.14 members changed them; the same utilities in another order count as unchanged), and `inbox_hidden`, whether the inbox is hidden. A member who sends one of them **changed** gets `403` `errors.auth.adminOnly`; an unchanged value that a page sends along goes through. Members may
change every other key; a test assigns every key to one of the two roles. Without sign-in the restriction does not apply.

The defaults apply to a new installation in Germany. Another country sets its
profile on the first start (location, currency, time zone, heating limit, CO₂
factors …) — see [Country profiles](../verstehen/14-laenderprofile.md). A test
checks that this page names every key.

## Settings → For you

Address `#/settings`. First page of the settings, with the search across all settings at the top.

**A result leads to the field**, even above your own level. If it sits in a
part that is hidden right now, for example under “Cloud”, a note on the card
says where it is; **“Show” opens that part and saves nothing** *(v3.12.0)*.

**The search also knows earlier names and the heading of a card:** “HDD base
temperature” leads to the heating limit, “weather location” and “location” to
the place under Connections → Weather data *(v3.13.0)*.

### Experience level and setup *(v3.2.0)*

The level decides what the interface shows, not what the app calculates:
calculations, API and export are the same at every level. A page above the
level stays reachable and shows a note whose one click raises the level. More:
[Setup](../einstieg/einrichtung.md).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `ui_level` | `expert` | Switch at the top next to day/night; card “Experience level and setup” | `beginner` (Beginner), `advanced` (Experienced) or `expert` (Expert). Beginner: see what you use, what it costs and whether the advance payment is enough; enter readings, let the app read supplier mail, deal with reminders. Experienced: plus compare and check (tariffs, bills, analyses, meter structure, tenancy). Expert: all the energy detail (quarter hours, calculation parameters, CO₂ factors, special cases of tariff and grid fee). Since v3.15.0 the level only says how much energy detail the interface shows; technology and connections are `ui_tech`. Every feature: [What can I do at each level?](stufen.md). The default Expert means: an existing installation sees everything as before after the update; a new installation picks the level in the setup assistant. While setup is open (`setup_pending`: first start, “Completely empty”), the home has no values yet (a meter on its own does not count) and no level is stored, Beginner applies (v3.14.0). With sign-in every person has their own level (`PATCH /api/session/me`); this key then applies to people without a choice of their own. |
| `ui_tech` | `null` | Card “Experience level and setup”: “Show technology and connections”; setup assistant, “Level” step | *(v3.15.0)* Shows Home Assistant, AI assistants, keys, evcc, home network security, access and system, independent of the level ([§ 4](stufen.md#4-technology-and-connections-v3150)). `true` on, `false` off; `null` (or empty) means no choice of your own: the interface then follows the level, off for Beginner, on from Experienced. Only a choice is saved, an existing installation changes nothing. With sign-in every person has their own choice (`PATCH /api/session/me`); this key then applies to people without a choice of their own. It only changes what the interface shows: connections that are set up keep running, roles stay. |
| `setup_pending` | `false` | — | `true` means: the setup assistant appears the next time the app opens. It is only set on the very first start of a new installation, never after an update; the assistant resets it when it is finished or skipped, and so does loading an example household. The assistant can be started again at any time with “Set up again” on the card “Experience level and setup” (changes settings, deletes nothing; deleting data is called “Start over” under Data and backup) — that does not need this key. |
| `setup_persona` | empty (`null`) | “Set up my home” (from “Household” and “Energy”), sample household (step “Sample household”) | The persona chosen last: `mieterin`, `etw-fernwaerme`, `eigenheim-klassisch`, `eigenheim-modern`, `wohnung-balkonkraftwerk` *(v3.15.0)* or `showcase` (“Showcase”); empty or `none` = none. The assistant suggests the answer from it; loading an example household sets the loaded persona. Calculates nothing. |
| `setup_way` | empty (`null`) | Setup assistant, station “Data” | *(v3.14.0)* How new values keep coming in: `hand` (by hand), `homeassistant` (Home Assistant), `docs` (bills into the inbox) or `later` (decide later); empty = not chosen (started empty, existing installations). The “Getting started” list highlights the items of that way. Calculates nothing. A `move` stored here earlier counts as `setup_source`. |
| `setup_source` | empty (`null`) | Setup assistant, station “Data” | *(v3.14.0)* Where the values come from once: `none` (no data yet), `move` (move from another app or a spreadsheet) or `docs` (bills into the inbox); empty = not chosen. A backup of this app is restored instead of chosen here. Calculates nothing. |
| `setup_equipment` | empty (`[]`) | Setup assistant, step “Energy” | *(v3.14.0)* What else the household has: `heat_pump` (heat pump as heating), `battery` (battery), `ev` (electric car), `pv` (PV); empty = nothing chosen (started empty, existing installations). The assistant and the “Getting started” list recommend the metering concept by the same rule, also when renting and in a flat; the “Metering concept” assistant prefills its first step from it as long as the metering concept is not set up. Calculates nothing. |

## Settings → Region and language

Address `#/settings/region`.

### Language & country

| Key | Default | In the app | Effect |
|---|---|---|---|
| `language` | `de` | Language, default for everyone | de, en, fr, it, es, pt, nl. Applies to everyone without a choice of their own, to CSV files, to annual reports without their own language choice, and to messages for Home Assistant and scripts. **Order in the app:** the choice of the signed-in person (on all their devices), then the choice on this device (stored in the browser), then this default. The app sends the language it shows as `X-ET-Language`, and labels and messages of the API follow it. Only admins change the default; a person's own choice stays free. |
| `country` | `DE` | Country | Country (ISO code). Changing it offers to apply the country profile — see [Country profiles](../verstehen/14-laenderprofile.md). |
| `currency` | `EUR` | Currency | Currency (ISO code) for display; nothing is converted. |
| `timezone` | `Europe/Berlin` | Time zone | Time zone for "today", billing dates and reminders. |

## Settings → Display and reminders

Address `#/settings/display`.

### Display

| Key | Default | In the app | Effect |
|---|---|---|---|
| `dashboard_months` | 12 | Months on dashboard | How many months the history on the overview shows (3–36). |
| `forecast_months` | 12 | Forecast horizon | How many months the forecast looks ahead (1–24). Default of the forecast view. |
| `alert_days_since_reading` | 45 | Warn after | If the last reading is older, the meter appears under “To do” and the consumption view reminds you. |
| `alert_days_unchanged_ingest` *(v3.14.0)* | 3 | Home Assistant: note after … days without a change | **Reading from Home Assistant stands still:** if the last reading of a meter comes from Home Assistant (`source: ingest`) and has not changed for this many days, a note appears under “To do”, and with it in the “To do” sensor and in the notifications. Counted from the last change, also when no push arrives any more. **0 switches the note off.** Readings entered by hand, by CSV, from the inbox or by the AI are not checked. Can be ticked off once per gap ([Home Assistant](../anleitungen/home-assistant.md#reading-stands-still-v3140)). The same threshold applies to the note after the gap and the button “Remove unchanged readings”; 0 switches them off, too ([Removing unchanged readings](../anleitungen/home-assistant.md#removing-unchanged-readings-v3140)). Whole days from 0 to 3650. |

### New versions *(v3.6.0)*

| Key | Default | In the app | Effect |
|---|---|---|---|
| `update_check` | off | Tell me about new versions | Once a day the server asks GitHub for the newest published version (`GET /api/update-check`); if it is newer, a note with a link to the release notes appears until you close it for that version. GitHub only sees the server’s address. When switched off, no request goes out. Setup suggests it; existing installations stay off until someone switches it on. **Admins only** *(v3.12.0)*. *(v3.14.0)* **In the Home Assistant app** a note to switch on “Auto update” on the app’s info page, with a link there, replaces the setting; setup does not ask for it there, and the app does not ask GitHub. |

Independently of this, every device shows “Updated to …” once after an update, with a link to the release notes — without any request going out.

### Support *(v3.10.0)*

| Key | Default | In the app | Effect |
|---|---|---|---|
| `support_hint` | on | Show the note about supporting | When the app has just helped (“Check a bill” finds a deviation, an appointment is done before its due date, the annual report is printed or downloaded), a quiet line with a link to Buy Me a Coffee appears ([Views](ansichten.md)). At most once a quarter per device (the browser remembers the day), never in the demo, no dialog. “Don’t show again” in the line switches the setting off. |

### Hiding the inbox *(v3.15.0)*

| Key | Default | In the app | Effect |
|---|---|---|---|
| `inbox_hidden` | off | Display and reminders → Inbox → “Hide inbox” | For the whole household, **admins only**. On: the menu item and its number, “File supplier mail” in the Add sheet, the “Mail” rows and filter in “To do”, the “File your first bill” step and the section with shortcut and folder under Connections → Reading mail and photos disappear; the “New document” notification to Home Assistant pauses. Documents, `/api/inbox`, the watched folder and the shortcut stay. The AI interface answers `hidden: true` with a sentence instead of an error for documents ([API](api.md)). A link opens the inbox with “Show again”. [Hiding the inbox](../anleitungen/posteingang.md#hiding-the-inbox-v3150) |

### Environment *(v3.9.0)*

| Key | Default | In the app | Effect |
|---|---|---|---|
| `env_name` | empty | Environment name | Text of up to 12 characters; the server removes tags and control characters, collapses white space and shortens it. Shown at the top next to the logo as a badge in the style of “DEMO” — for example to tell a test installation from the real one. Empty: no badge. The public demo keeps “DEMO”. |

### Reminders

| Key | Default | In the app | Effect |
|---|---|---|---|
| `contract_remind_days_1` | 90 | First reminder | Days before the last day to cancel (without a notice period: before the contract end) for the first reminder. |
| `contract_remind_days_2` | 30 | Second reminder | second stage |
| `contract_remind_days_3` | 1 | Final reminder | third stage |
| `reminder_warn_days_before` | 14 | Reminder “due soon” from | From this many days before the date, a reminder counts as “due soon”. |
| `reminder_overdue_days` | 0 | Grace until “overdue” | For this many days after the date a reminder still counts as due, then as overdue. 0 = from the next day. |

## Settings → Data and backup

Address `#/settings/data`.

### Receipts *(v3.1.0)*

| Key | Default | In the app | Effect |
|---|---|---|---|
| `attachments_max_mb` | 500 | Storage for receipts, at most | Upper limit for all receipts together (photos, PDFs) in MB, 10–100000. Once it is reached, the app refuses new receipts. From 80 % the backup card under Settings → Data and backup shows a warning. A single photo may have at most 3 MB, a PDF 10 MB. |

## Settings → Access and security

Address `#/settings/access`.

### Embedding

| Key | Default | In the app | Effect |
|---|---|---|---|
| `frame_ancestors` | empty | Allowed embedding addresses | Address with scheme and port, e.g. http://homeassistant.local:8123; separate several with spaces. Empty = only this installation itself. Addresses allowed to embed the app (Content Security Policy), such as a Home Assistant dashboard. Since v3.2.0 admins only. |

### Host names *(v3.4.0)*

| Key | Default | In the app | Effect |
|---|---|---|---|
| `allowed_hosts` | empty | Allowed host names | Comma list without scheme and port, `*.domain` as a wildcard, at most 20 entries; stored as `a.example, *.b.example`. Empty = all names. Otherwise the app answers other names with `421` (against DNS rebinding); IP addresses and `localhost` always work. Applies together with `ET_ALLOWED_HOSTS`. When saving, the name the request comes in on must be included, otherwise `400` `errors.settings.hostNotListed`. Admins only — [Security § 8](../betrieb/sicherheit.md#8-host-names-and-embedding). |

## Settings → Calculation

Address `#/settings/calculation`. The calculation parameters, from the Expert level. Up to v3.11 the page was called “Expert”.

### CO₂ emission factors

Since v3.6.0 the long list in the tile is collapsed (“Factors per utility and
electricity per year” — the same disclosure as “Detailed forecast”; each
device remembers whether it is open). An error in one of the fields and saving
a change in it open it.

| Key | Default | In the app | Effect |
|---|---|---|---|
| `co2_gas` | 182 | CO₂ gas | BAFA: 201 g/kWh, based on the net calorific value. The app counts gas by gross calorific value (z-number × calorific value), hence × 0.906 = 182. Existing installations keep the former default 201 (net calorific value) until they take over the new values. |
| `co2_strom` | 380 | CO₂ electricity | Applies to years before the first yearly value. Without yearly values, it applies to all years. |
| `co2_strom_years` | 2015–2025 (344–530) | CO₂ electricity per year | Electricity mix per year (German Environment Agency, UBA). After the last year its value applies, before that “CO₂ electricity”. Electricity mix per year, 2015–2025 from the German Environment Agency (g/kWh). |
| `co2_wasser` | 350 | CO₂ water | For treatment and pumping per m³ of water. An estimate without an official source. |
| `co2_fernwaerme` | 280 | CO₂ district heating | BAFA flat rate. Your heat network’s own value is more accurate; your supplier has it. Former default 180. |
| `co2_heizoel` | 266 | CO₂ heating oil | BAFA, based on the net calorific value, as the app calculates heating oil. |
| `co2_pellets` | 36 | CO₂ pellets | BAFA, CO₂ equivalents including the upstream chain. Former default 26. |
| `co2_pv_avoided` | empty (`null`) | CO₂ avoided by PV | *(v3.1.0)* Your own avoidance factor in g/kWh (0–2000) for PV generation and feed-in. Empty = electricity mix as for “CO₂ electricity” (previous behaviour). The app suggests no value; the German Environment Agency’s emissions balance of renewable energy gives a guide. |

### Regression & forecast

| Key | Default | In the app | Effect |
|---|---|---|---|
| `min_days_period` | 20 | Min. days per period | Months with fewer recorded days (partial months) stay out of the heating signature and anomalies. |
| `min_hdd_regression` | 5 | Min. HDD for regression | Months with fewer heating degree days stay out of the heating signature. In summer the base load drives consumption, not the weather. |
| `blend_max` | 0.8 | Max. blend weight | Highest weight of the weather model in the forecast; the rest comes from the seasonal profile. 0.8 means at least 20 % seasonal profile. |
| `forecast_model` | `linear` | Default model | Model for forecast and tariff comparison. Linear suits most homes; the analysis shows which one explains your data best. Values: `linear`, `polynomial`, `robust`, `segmented`, `sigmoid`. |
| `segmented_split_mode` | `auto` | Segment breakpoint | auto = fitted from data, fixed = fixed HDD value below. Values: `auto`, `fixed`. |
| `segmented_fixed_split` | 50 | Fixed breakpoint | Only effective in “fixed” mode. |
| `confidence_band_sigma` | 1.28 | Forecast band width | In units of spread σ: 1.28 means consumption falls inside the band in 80 % of years; 1.64 would be 90 %. |
| `anomaly_threshold` | 2 | Anomaly threshold | From what deviation (in units of spread σ) a month counts as unusual in the analysis. Smaller means more sensitive. |

### Recommendations & distribution

| Key | Default | In the app | Effect |
|---|---|---|---|
| `recommendation_anomaly_sigma` | 2 | Recommendation anomaly threshold | The same kind of threshold for recommendations: only from this deviation on does a tip appear. |
| `recommendation_trend_pct_year` | 3 | Recommendation trend threshold | From what increase per year the recommendations report rising consumption. |
| `delivery_baseload_share` | 0.15 | Base-load share distribution | Share of consumption as weather-independent base load (rest HDD-weighted). |

### CO₂ price *(v3.1.0)*

The CO₂ price in fuel (BEHG) — background and calculation under
[CO₂ price in fuel](../verstehen/16-co2-preis.md). Effective only in countries
with a CO₂ price, today Germany.

| Key | Default | In the app | Effect |
|---|---|---|---|
| `co2_price_eur_t_years` | empty (`{}`) = country profile | CO₂ price per year | Your own yearly values in € per tonne as a table year → €/t (years 1990–2100, values 0–1000); they take precedence over the country profile (Germany: 2021 25, 2022 30, 2023 30, 2024 45, 2025 55, 2026 60, 2027 65). For a year without a value the last known one applies as an assumption — for 2028 therefore 65, until the German Environment Agency publishes the average of the auctions from 1 July to 30 November 2027 (§ 4(1) no. 3, (2) CO2KostAufG). Via the API an object `{"2028": 70}` or a list `[{year, eur_t}]`. The price for district heating from EU ETS 1 installations is not a setting: it depends on the answer on the district heating contract. |
| `co2_price_scenario_eur_t` | empty (`null`) = off | Scenario: CO₂ price | Default for the forecast field “CO₂ price from 2028 (€/t)” (0–1000 €/t): the forecast then shows what this price would cost extra. Since v3.15.0 the workshop calculates with it too (gas and heating oil, in every year from the scenario year); there it is the suggestion for “CO₂ price in the scenario”. Empty = off. |
| `co2_price_scenario_from` | 2028 | Scenario from year | First year the scenario applies to (2021–2100). In 2028 the European emissions trading for buildings and road transport (ETS2) starts and replaces the national price (Art. 2 Regulation (EU) 2026/667). |

## Household → Building

Address `#/household/building`.

### Building & efficiency

| Key | Default | In the app | Effect |
|---|---|---|---|
| `wohnflaeche_m2` | 100 | Living area | Heated area. The efficiency figure is based on it. Since v3.1.0 also the area for the CO₂ stage ([CO₂ price](../verstehen/16-co2-preis.md)); when you rent, the floor area from the tenancy takes precedence. Since v3.6.0 the “Benchmark” card only rates heating once the area has been entered (see below). |
| `baujahr` | empty | Year built | Year the house was built (1000 to 2100). Since v3.15.0 the workshop suggests the heating surfaces from it: from 1995 larger radiators, from 2009 underfloor heating, otherwise old radiators. If it is missing, the workshop asks for it. Without effect up to v3.14. |
| `gebaeudetyp` | `efh` | Building type | Multi-family means three or more flats. Values: `efh` detached/semi-detached, `rh` terraced house, `mfh` apartment building, `whg` flat. Determines the reference area of the certificate-style figure; the comparison values name it as a feature of the electricity benchmark (`building`). If none is stored, the setup assistant sets it from “How do you live?” (owner-occupied flat → `whg`, own house → `efh`, v3.14.0). |
| `beheizter_keller` | off | Heated basement | Residential building with up to two dwellings (detached/semi-detached, also terraced house) with heated basement: usable floor area = 1.35 × living area (otherwise 1.2; § 82(2) GModG, formerly GEG) — for the certificate-style figure. Only takes effect with `gebaeudetyp` `efh` or `rh`. |
| `warmwasser_dezentral` | off | Decentralised hot water | Hot water from an instantaneous heater or boiler, not from the heating: the certificate-style figure gets a surcharge of 20 kWh/m²·yr, from 2027 of 16 kWh/m²·yr (§ 82 GModG). |

### Details for letters *(v3.12.0)*

**Optional.** The letter dialog uses them to prefill the sender and the supply
address ([Writing a letter](../anleitungen/brief-schreiben.md)). They stay in
your data and in the backup; **the app never passes them on to an AI**, not
even with the switch for identifiers
([AI assistant → privacy](../anleitungen/ki-assistent.md#security-and-privacy)). At most 60 characters per line.

| Key | Default | In the app | Effect |
|---|---|---|---|
| `letter_sender_name` | empty | Name (sender) | One line; first line of the sender and the signature under the letter. Empty: no sender, the letter shows the gap `[…]`. |
| `letter_sender_address` | empty | Address (sender) | Up to four lines, for example street and number, then postcode and town. If the last line starts with a postcode, the letter suggests the town for “place, date”. Only appears in the letter when there is a name too. |
| `letter_supply_address` | empty | Supply address (point of consumption) | One line; appears in the letter among the references as “Lieferanschrift” (the letter is always German). |
| `letters_admin_only` | off | Only admins change these details | *(v3.13.0)* Only applies with [sign-in](../anleitungen/benutzer.md): then only admins change the name, address and supply address; members see them locked, and the letter dialog does not offer them “take over” (a letter with a different sender still works). The API then answers members with `403`. Only an admin sets the switch. |

### Home and hot water *(v3.1.0)*

If you rent, the Costs area gets the “Tenancy” page; the energy source sets the
CO₂ value of the heat. Step by step for tenants:
[As a tenant](../anleitungen/mieter.md); the calculation:
[Heat](../verstehen/15-waerme.md).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `wohnverhaeltnis` | `eigentum` | I live | “in my own home” (`eigentum`) or “in a rented home” (`miete`). Rented: the “Tenancy” page appears under Costs & contracts (prepayment, estimate, service charge statements), and agenda and calendar know the two deadlines of the service charge statement. In Germany the app also splits the CO₂ costs between tenant and landlord ([Share CO₂ costs](../anleitungen/co2-aufteilung.md)). *(v3.15.1)* The forecast workshop starts with “rented” until you choose otherwise there. In your own home nothing changes. |
| `waerme_energietraeger` | empty | Heat comes from | For the CO₂ value of the Heat utility. An approximation, since the heat is counted, not the fuel. Values: `gas`, `heizoel`, `pellets`, `fernwaerme`, `strom` (heat pump, instantaneous water heater) or empty (“not specified”) — then the CO₂ value is 0. The CO₂ factor of that energy source is used (electricity per year). *(v3.14.0)* Not at the heat meter of a heat pump (role “Heat pump output”): its CO₂ is in the heat pump’s electricity, it shows 0. The setup assistant enters the answer on the heating (heat pump as `strom`) if nothing is set here; “none of your own” leaves it empty. With heat from a heat meter it asks, optionally, “What produces the heat?” (only while nothing is set here) and enters the answer; “I don’t know” (preselected) leaves it empty. |
| `warmwasser_energietraeger` | empty | Hot water is heated by | What heats the hot water: the same values plus `waerme` (“Heat (central)”). For information only; the calculation does not change. |
| `warmwasser_temp_c` | 60 | Hot water temperature | For the heat of the hot-water meters under HeizkostenV § 9 (2): 2.5 kWh per m³ and degree above 10 °C (30–90 °C). Unknown: 60 °C — then 1 m³ of hot water is 125 kWh. Only affects water meters with the role “Hot water”. |

### Own reference values *(v3.1.0)*

For the card “Benchmark {year}” on the overview. The app ships no tables from
the German electricity or heating benchmarks (Strom-/Heizspiegel) — using them
requires permission —; you enter the values that, for example, the electricity
benchmark gives for your household. Empty = no benchmark
([API](api.md#benchmark-get-apibenchmarkscomparison-v310)). Since v3.6.0 the
invitation on the card (“Enter reference values”) leads straight here, with the
field focused.

| Key | Default | In the app | Effect |
|---|---|---|---|
| `reference_strom_kwh` | empty (`null`) | Reference household electricity | kWh per year (0–100000), without heat pump and wallbox. The app sets the household electricity of a full year next to it — all electricity meters without the roles heat pump and wallbox — and states the deviation in %. |
| `reference_heat_kwh_m2` | empty (`null`) | Reference heating | kWh per m² living area and year (0–1000). Compared per heating type, weather-adjusted where the heating model exists. Heating benchmarks use the whole building; for a flat it is only a guide. |
| `reference_source` | empty | Source | Text of up to 120 characters, e.g. title and year; shown below the benchmark. |
| `warmwasser_elektrisch` | off | Hot water by electricity | Instantaneous electric heater or electric boiler. Electricity benchmarks distinguish by it; the app returns the setting with the benchmark but does not calculate with it. |

### Water reference values

| Key | Default | In the app | Effect |
|---|---|---|---|
| `wasser_personen_anzahl` | 2 | Number of people | For the water saving index: litres per person and day compared with the reference. Since v3.6.0 the “Benchmark” card only rates water once the number has been entered (see below). Up to v3.7 the field was called “People in household”; since v3.9.0 that is the name of the card with the names for “Responsible”. |
| `wasser_personen_referenz` | 122 | Reference | BDEW 2024: 122 L per person and day (Germany). Existing installations keep the former default 127 until they take over the new values. |
| `wasser_sparindex_gut` | 100 | Saving index: good up to | Index ≤ this value is considered unremarkable. |
| `wasser_sparindex_warnung` | 150 | Saving index: warning from | Index ≥ this value indicates saving potential. |

### Living area and people: entered or assumed *(v3.6.0)*

The default (100 m², 2 people) is only an assumption. As long as nobody has
entered the value, the field stays **empty**, with the default as placeholder
and the sentence “Not entered yet …”; the “Benchmark” card then invites you to
the field instead of rating with the default. The value counts as entered once
it is saved — even if it equals the default (enter 100 if your home has
100 m²). Saving the field empty withdraws the value. Values from a backup or a
sample household count as entered; anyone who has already saved the page with
the value keeps it. Efficiency class, CO₂ stage, water saving index and annual
report keep calculating with the default until then. Where an assumed area
flows in — efficiency class, CO₂ cost split for tenants (where the tenancy’s
area comes first) — it says **“Assumed living area 100 m² – please enter it”**
with a link straight to the field, and the annual report adds a sentence. The API reports the open
values under `assumed_keys` ([API](api.md#assumed-values-assumed_keys-v360)).

**Checked when saving *(v3.12.0)*:** <!-- doc-claim: household-limits -->
The living area is a number from 0 to 100,000 m², the number of people a whole number
from 0 to 1,000; 0 means “not given”, as before. A decimal comma works through the API
too (**“120,5” is 120.5 m²**). Text such as “viel”, negative or larger values are
rejected by `PATCH /api/settings` with `400` (`errors.settings.valueInvalid`). Up to
v3.11 any value got through: “120,5” was calculated as 120 m² and counted as not entered
at the same time. What an older version stored this way the app reads honestly: “120,5”
as 120.5 m², unreadable or negative values as not entered. The same check for a number
applies to **all number settings** (for example the heating limit `hdd_base_temp`).

## Household → Utilities

Address `#/household/utilities`.

### Active utilities

| Key | Default | In the app | Effect |
|---|---|---|---|
| `active_utilities` | `gas, strom, wasser` | Active utilities | Which utilities the menu and evaluations show. Deselected ones keep their data. Since v3.1.0 there are nine; the new Heat utility (`waerme`) is not active by default — choose it here if you need it. *(v3.14.0)* One rule for server and interface: never stored, the default applies (gas, electricity, water), which `GET /api/settings` returns; *(O6)* **an empty list means “no utility chosen”** (“Start empty”), utilities with meters stay switched on (until then it meant “all utilities”). Up to v3.13 the metering concept assistant read an empty list as “none” and switched to the concept’s utilities when creating it. |

### Billing cycle

| Key | Default | In the app | Effect |
|---|---|---|---|
| `billing_cycle_anchor_gas` | `01-01` | Settlement date gas: first day of the billing period | The **first day** of the billing period as `MM-DD` (displayed `DD-MM`): `09-01` means 1 September to 31 August, `01-01` the calendar year. The balance card projects the expected bill up to the day before, the last day of the period. Since v3.6.0 it also cuts the **billing years** (switch “Calendar year · Billing year” on the utility page, the overview and the analysis, appendix in the annual report, CSV per period). Recorded supplier bills take precedence: their period applies exactly as on the bill; the settlement date only fills the gaps before, between and after them. If the last bill does not end the day before the settlement date, the utility page suggests the matching day; without a bill *(v3.7.0)* the start of the contract after the latest change of supplier, otherwise the day on which several contracts begin. If a change of supplier shortly before or after the settlement date cuts off fewer than 14 days, they join the neighbouring period *(v3.7.0)*. 29 Feb acts as 28 Feb. |
| `billing_cycle_anchor_strom` | `01-01` | Settlement date electricity: first day of the billing period | like gas |
| `billing_cycle_anchor_wasser` | `01-01` | Settlement date water: first day of the billing period | like gas |
| `billing_cycle_anchor_fernwaerme` | `01-01` | Settlement date district heating: first day of the billing period | like gas |
| `billing_cycle_anchor_pv_einspeisung` | `01-01` | Settlement date PV feed-in: first day of the billing period | First day of the billing period of the feed-in remuneration (since v2.13.0; before, 1 January applied). |

### Counting advance payments (v3.13.0)

Household → Utilities, card “Counting advance payments”, from Experienced. One setting for all contracts with a monthly
advance payment; an advance payment with due dates (every two or three months, dates from the bill) always counts in
full on its day. Calculation and example: [Balance to date](../verstehen/00-overview.md#10-balance-to-date).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `advance_counting` | `pro_rata` | Count the advance payment | `pro_rata` “Pro rata by day (default)”: if a contract starts or ends mid-month, that month’s advance payment counts by the contract days, as up to v3.12. `due_day` “Full payment on the due day”: every monthly row of the payment plan counts a full payment on each due day within the contract (start and end included), with the amount that applies on that day; the current month, the last reading and a billing year that starts mid-month also count the payment only on its day. Whoever booked the full payment as a special payment following the advice from v3.12.0 deletes it after switching (otherwise it counts twice). Other values: `400` `errors.settings.valueInvalid`. Country profiles do not set it. |
| `advance_due_day` | 1 | Due day | Day of the month from 1 to 31, a whole number, effective in the calculation only with `due_day`; *(v3.15.0)* with `pro_rata` only the day of the advance payments in the calendar for Home Assistant (`GET /api/calendar`, marked as “assumed”), so always shown; the last day in shorter months (31 means 28 or 29 February). Empty (`null`, `""`) means the 1st again. Other values: `400` `errors.settings.valueInvalid`. |

### Physical constants

| Key | Default | In the app | Effect |
|---|---|---|---|
| `gas_conversion_factors` | 11.5 kWh/m³ (undated) | Gas conversion factors | One entry per calorific-value period, as on the gas bill: valid from, volume correction factor and calorific value. The app derives the kWh/m³ factor from them; without a breakdown, enter the factor directly. The undated entry applies to everything before the first effective date. At each effective date the app splits the reading interval to the day. List with "valid from", volume correction factor and calorific value per period; one entry may be undated. Default: undated 11.5 kWh/m³. |
| `gas_cv_unit` | `kwh` | Enter calorific value in | Unit in which the calorific value is entered: `kwh` (kWh/m³), `mj` (MJ/m³) or `gj` (GJ/Smc). Always stored as kWh/m³. |
| `hdd_base_temp` | 15 | Heating limit | Base temperature of the heating degree days: days below count as heating days. *(v3.13.0)* Up to v3.12 the field was called “HDD base temperature”. |

### Fuels (delivery)

| Key | Default | In the app | Effect |
|---|---|---|---|
| `heizoel_kwh_per_l` | 10 | Heating oil energy content | Energy per litre of heating oil (net calorific value, usually 10 kWh/L). Converts litres to kWh. |
| `pellets_kwh_per_kg` | 4.8 | Pellets energy content | Energy per kg of pellets (usually 4.8 kWh/kg). Converts kg to kWh. |
| `tank_warn_pct` | 15 | Tank warning from | Below this level the tank turns yellow, below half of it red, and “To do” suggests a delivery. |

### Photovoltaics *(v3.1.0)*

| Key | Default | In the app | Effect |
|---|---|---|---|
| `pv_assumed_self_consumption_pct` | empty (`null`) | Assumed self-consumption | Share of generation in % (0–100) that the household uses itself — for a plug-in solar device without a feed-in meter. Only takes effect when a generation meter is marked as plug-in solar and there is no feed-in meter: self-consumption is then generation × share. Empty = no assumption, no ratio ([PV](../verstehen/12-pv.md#8-plug-in-solar-v310)). |

### Flexibility *(v3.7.0)*

What “Your lever” on the Flexibility page uses where nothing is measured. An
empty field means **sample value** (the default); what you enter — even the
same value — the page and the annual report call **your value**. Clearing the
field withdraws it. The fields stay empty with the sample value as placeholder
as long as nothing is entered (`example_keys` in `GET /api/settings`).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `flex_heat_pump_share_pct` | 30 | Heat pump: shiftable share | Share of the heat pump’s daily use in % (0–100) that the building and buffer tank let you move to other hours. |
| `flex_washer_cycles_per_week` | 4 | Washing machine: cycles a week | 0–21; 0 = no such appliance, the lever is dropped. |
| `flex_washer_kwh_per_cycle` | 0.9 | Washing machine: kWh per cycle | 0–5 kWh. |
| `flex_dishwasher_cycles_per_week` | 5 | Dishwasher: cycles a week | 0–21; 0 = no such appliance. |
| `flex_dishwasher_kwh_per_cycle` | 1.0 | Dishwasher: kWh per cycle | 0–5 kWh. |
| `flex_ev_plugged_from` | empty (`null`) | Car without evcc: plugged in from | Full hour 0–23. Together with `flex_ev_plugged_until` the car’s plug-in time when there are no charging sessions from evcc: charging is only shifted within it. Empty = available all day on charging days (sample value). With charging sessions from evcc, their plug-in times count. |
| `flex_ev_plugged_until` | empty (`null`) | Car without evcc: plugged in until | Full hour 0–23; if it comes before “from”, the time runs past midnight (18 to 7 = evening to morning). Equal to “from” = no window. |

## Connections → Reading mail and photos

Address `#/connections/reading`. One “Reading documents” card for both paths, with the switch **Local | Cloud**.

### Text recognition in the home network *(v3.1.0)*

Suggests the meter reading from a photo using your own service such as Ollama
or LM Studio — only in your own network. Setup:
[Text recognition in the home network](../anleitungen/texterkennung.md). Text
recognition shares address and interface with the inbox; since v3.7.0 they
therefore appear only once, in the “Reading documents” card under “Local”. The
“Text recognition in the home network” card shows the image model and the time
limit.

| Key | Default | In the app | Effect |
|---|---|---|---|
| `ocr_endpoint` | empty | Reading documents → Local: Service address | Base address with `http://` or `https://`, for example `http://192.168.178.20:11434` (Ollama) or `http://192.168.178.20:1234/v1` (LM Studio); the app appends the path. Empty = off, the app opens no connection. Every address the name points to must be in your own network, otherwise text recognition refuses. Since v3.2.0 admins only. |
| `ocr_api` | `ollama` | Reading documents → Local: Interface | `ollama` (`/api/chat`) or `openai` — OpenAI-compatible (`/v1/chat/completions`), such as LM Studio or LocalAI. |
| `ocr_model` | empty | Model | Name of a vision model as the service knows it, for example `qwen2.5vl`, `llama3.2-vision` or `minicpm-v` (at most 200 characters). |
| `ocr_timeout_s` | 30 | Time limit | Seconds the server waits for the answer (5–300). On a NAS without a graphics card, vision models often need 20 to 60 seconds. Since v3.1.0 nginx in the Docker image waits up to 310 seconds, so the whole time limit applies; behind your own web server or reverse proxy, its limit counts. |

### Inbox *(v3.7.0)*

Reads supplier mail in the inbox — locally through the text recognition service
(address and interface as above), with a text model. Everything for it is in
**one** card, “Reading documents” (Connections → Reading mail and photos), with the switch **Local |
Cloud** and a **Save** button of its own; “Local” shows address, interface, text
model, time limit and “Check connection” (`GET /api/inbox/local/check`, admins
only). Setup:
[Inbox → Setting up reading](../anleitungen/posteingang.md#setting-up-reading).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `inbox_provider` | `local` | Reading documents → Local \| Cloud | Who reads — the one place for it is the switch of the “Reading documents” card: `local` = the text recognition service in the home network, `anthropic` or `openai` = a cloud service ([reading in the cloud](#inbox-reading-in-the-cloud-v370)). The server only accepts a cloud service while reading in the cloud is switched on for exactly that service and a key is stored. Saving on “Cloud” sets the value to the service once it is ready, saving on “Local” sets `local`; switching off sets it back to `local`. Before every reading in the cloud the app asks whether the document may go there. Admins only. |
| `inbox_model` | `qwen3.8` | Reading documents → Local: Text model | Name of a text model as the service knows it (at most 200 characters; empty = `qwen3.8`). Recommended: `qwen3.8`, needs about 18 GB of memory. |
| `inbox_timeout_s` | 300 | Reading documents → Local: Time limit per step | Seconds per step (recognise the type, read the fields), 30–300. Every step is a request of its own and so stays below the 310 seconds nginx waits in the Docker image. |

### Inbox: reading in the cloud *(v3.7.0)*

An opt-in for the inbox: a cloud service reads the post from your supplier
when there is no powerful computer at home. Off until an admin switches it on;
before every reading the app names the service. **Experimental:** all cloud
paths, Claude included, have not yet been checked against real-world feedback;
the card and the question say so. The cloud side of the “Reading documents” card
(Connections → Reading mail and photos) saves via `PATCH /api/inbox/cloud`
([API](api.md#get-apiinboxcloud--patch-apiinboxcloud-v370)). Setup:
[Reading in the cloud](../anleitungen/posteingang.md#reading-in-the-cloud).

**Presets** *(“Reading documents” card)*: Claude (Anthropic), OpenAI
(`https://api.openai.com/v1`), Mistral (`https://api.mistral.ai/v1`), OpenRouter
(`https://openrouter.ai/api/v1`), Google Gemini
(`https://generativelanguage.googleapis.com/v1beta/openai`) and “Own address”.
They are not a setting of their own: they only fill in `inbox_cloud_provider`
and `inbox_cloud_endpoint`, and which one applies follows from those two. Any
other address is “Own address”. The card loads the **list of models** once the
key is saved, via `GET /api/inbox/cloud/models` (admins only; the key stays on
the server); if that fails, the field stays free.

The **API key is not a settings key**: it lives in a separate file on the server
(`inbox_cloud_key.json`, readable only by the web server), never in
`settings.json`, never in `GET /api/settings` and never in the backup. On the
OpenAI-compatible path it belongs to the host of the address: switching the
preset does not send the previous key to the new service, and it is still there
when you switch back.

Who reads is decided by `inbox_provider` ([Inbox](#inbox-v370)), that is the
card’s switch; the keys here set up the cloud service.

| Key | Default | In the app | Effect |
|---|---|---|---|
| `inbox_cloud_enabled` | off | Reading documents → Cloud: Switched on | The switch of the opt-in. Off = no document leaves the home network. The card only switches on with a key (for OpenAI-compatible also with an address and a model). Admins only. |
| `inbox_cloud_provider` | `anthropic` | Reading documents → Cloud: Provider | `anthropic` — Claude (Anthropic), the PDF goes along and the service returns the source passage with its page — or `openai`, an OpenAI-compatible service (OpenAI, Mistral, OpenRouter, Google Gemini or your own address) that only gets the document’s text. Admins only. |
| `inbox_cloud_endpoint` | empty | Reading documents → Cloud: Provider or address | Only for `openai`: base address with `https://` up to the version, for example `https://api.example.com/v1`; the app appends `/chat/completions` (without a version, as before, `/v1/chat/completions`). The presets enter their address. Never an address in the home network (the counterpart of `ocr_endpoint`); checked when saving and on every call after name resolution. Admins only. |
| `inbox_cloud_model` | empty | Reading documents → Cloud: Model | From the service’s list or by hand. Empty = the provider’s default (`claude-opus-5-5` for Claude, the only built-in name); required for `openai`. Letters, digits and `. _ : / @ + -`, at most 200 characters. Changing the provider or the service behind the address clears the model. Admins only. |
| `inbox_cloud_timeout_s` | 120 | Reading documents → Cloud: Time limit | Seconds the server waits for the cloud service (10–600). Behind your own web server or reverse proxy its limit applies; in the Docker image nginx waits up to 660 seconds when recognising and reading *(v3.7.0)*. |

## Connections → Notifications

Address `#/connections/homeassistant/notifications`.

### Notifications to Home Assistant *(v3.9.0)*

Connections → Notifications. Webhook ID and
token are not stored here but in a separate file on the server (not in the
backup, never in the browser). When what is sent:
[Home Assistant, step 6](../anleitungen/home-assistant.md#step-6--notifications-to-home-assistant-v390).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `ha_notify_enabled` | off | Send notifications | The switch. Off = nothing goes to Home Assistant. Switching on only works with a complete destination. Admins only. |
| `ha_notify_target` | `supervisor` | Where to? | `supervisor` (app in Home Assistant, no setup), `webhook` or `token` (address and token). Admins only. |
| `ha_notify_url` | empty | Home Assistant address | For webhook and token, without a path, for example `http://192.168.178.10:8123`. In the home network `http://` or `https://`, an address outside only with `https://`. Admins only. |
| `ha_notify_service` | `persistent_notification.create` | Action in Home Assistant | For Supervisor and token: `persistent_notification.create` or `notify.<name>` (for example `notify.mobile_app_…`). Admins only. |
| `ha_notify_events` | all | What to report? | Subset of `reminder` (appointments), `deadline` (deadlines and other items from “To do”), `warning` (warnings), `document` (new documents in the inbox). |
| `ha_notify_hour` | `8` | Daily check from | Hour (0 to 23) from which the daily check runs, with the first request after it. |

## Connections → evcc

Address `#/connections/evcc`.

### evcc in your home network *(v3.2.0)*

Fetches the wallbox charging sessions straight from evcc when you tap “Fetch
from evcc” in the wallbox view. The CSV file from evcc always works, also
without this key. Setup:
[Charging sessions from evcc](../anleitungen/evcc.md).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `evcc_endpoint` | empty | evcc address | Base address with `http://` or `https://` at which you open evcc in the browser, for example `http://192.168.178.30:7070` or `http://evcc.local:7070`; the app appends `/api/sessions`. Empty = off, the app opens no connection. Every address the name points to must be in your own network, otherwise the fetch refuses (as with text recognition). Admins only. |

## Connections → Weather data

Address `#/connections/weather`.

### Location and sync

| Key | Default | In the app | Effect |
|---|---|---|---|
| `location_name` | `Leipzig Zentrum` | Place name | Name of the location, for display. Set under Connections → Weather data by place search. **Admins only** *(v3.12.0)*. At most 120 characters *(v3.13.0)*. |
| `latitude` | 51.3397 | Latitude | Latitude for temperatures and climate normal (sent to Open-Meteo rounded to two decimals, about 1 km). **Admins only** *(v3.12.0)*. |
| `longitude` | 12.3731 | Longitude | Longitude, like latitude. **Admins only** *(v3.12.0)*. |
| `weather_auto_fill` | on | Fill weather automatically | Fetches temperatures from Open-Meteo at most once a day when the app opens (location rounded to about 1 km). After an error the app asks again one hour later at the earliest, after too many requests only at the time shown. **Admins only** *(v3.12.0)*. |

**Too many requests and yearly chunks** *(v3.14.0)*: Open-Meteo limits the requests per internet connection. Several
installations behind one connection share the limit.
- **If Open-Meteo reports too many requests** (HTTP 429), the sync waits until the time Open-Meteo names (at most 24
  hours), otherwise until the next full hour. Until then the app does not ask, not even on “Sync Open-Meteo”. The
  button then shows “Next attempt at …”, the time in the time zone of the installation; the same appears in the
  Connections list under “Weather”.
- **After another error** (network, HTTP error) only the automatic sync waits: one hour, twice as long after each
  further error in a row, at most one day. The button asks right away.
- **The archive comes in chunks per calendar year**, at most 20 yearly chunks per sync, only for days without a
  measured value or without solar radiation. After an error the next sync continues with the next chunk. A day added
  later by CSV gets its solar radiation at the next sync, with a request just for it.
- **If a stored climate normal only lacks the solar radiation**, it is completed in yearly chunks over several syncs as
  well. Until then the app calculates with the normal without solar radiation. A new normal stays one request.

**Switching the weather requests off for good** *(v3.14.0)*: The environment variable `ET_WEATHER=off`
([Docker](../betrieb/docker.md#configuration-via-environment-variables)) locks every request to Open-Meteo, even when
“Fill weather automatically” is on.
- “Sync Open-Meteo” then reports that the requests are switched off, without an error, and writes nothing.
- The place search shows the note in grey
  “Weather requests are switched off on this server (ET_WEATHER=off), and so is the place search. Enter latitude and longitude by hand.”
- Temperatures only come from a CSV file or by hand.

## Connections → Home network security

Address `#/connections/homenet`.

### Connections in the home network *(v3.10.0)*

Connections → Home network security. For Home Assistant,
text recognition, reading in the home network and evcc over `https://` with
certificates you issued yourself ([#36](https://github.com/Bingerminger/energietracker/issues/36)).
The cloud services and the public services (weather, exchange prices, update
notice) keep checking only against the system's root certificates. Guide:
[Home Assistant, HTTPS with your own certificate](../anleitungen/home-assistant.md#https-with-your-own-certificate-v3100).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `home_ca_pem` | empty | Own root certificate (PEM) | The root certificate you issue your own certificates with, as PEM text (`-----BEGIN CERTIFICATE-----` …), several are fine. It applies **in addition** to the system's root certificates and to the file from `ET_CA_FILE`; checking stays on. Only the certificates themselves are stored; a private key or an unreadable block is refused (`errors.settings.caPrivateKey`, `errors.settings.caInvalid`). A certificate is not a secret, it is part of the backup. Admins only. |
| `home_tls_insecure` | off | Do not check certificates in the home network | Fallback: connections to addresses in the home network do not check the certificate (neither issuer nor name). Without checking, anyone who gets in between on the network can read along, including the Home Assistant token. Decided by the address the app connects to (after name resolution): home network means 127.0.0.0/8, 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 100.64.0.0/10, `::1` and `fc00::/7`. No effect for any other address. Admins only. |

## Connections → AI assistants

Address `#/connections/ai`.

### AI assistants (MCP) *(v3.12.0)*

Connections → AI assistants. An AI assistant (for example in VS
Code, Cursor, LM Studio, Open WebUI) reads along via `POST /api/mcp`; it always needs
an API key with scope `mcp` (read) or `mcp_write` (read and propose), even
without sign-in. The environment variable `ET_MCP=off` locks the interface,
even when the switch is on. Websites in a browser have no access; there is no
setting for that. The rate limits are fixed. Interface:
[API, AI interface](api.md#ai-interface-mcp-v3120).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `mcp_enabled` | off | Switch on the AI interface | The switch. Off = `/api/mcp` answers with `403` and says where to switch it on. A truth value; a text such as `"false"` or `"off"` counts as off, anything unreadable is rejected (`errors.settings.valueInvalid`). The same applies to the two switches below. Admins only. |
| `mcp_share_identifiers` | off | Give identifiers to the AI | Meter number, market and metering location, customer, contract and invoice number (on contract and bill as well as from documents in the inbox), from documents also the file number, appear in the answers to the AI only with this switch, free text of it under `untrusted`. Without it the field is missing (`withheld`), and the app replaces known numbers (of the document and the household) in everything taken from documents: quotes, text values, file names; a quote that still carries an unknown long number is dropped. What the AI reads from an original itself, the app cannot hold back. Admins only. |
| `mcp_share_documents` | off | Give originals to the AI | Original PDFs from the inbox (up to 5 MB) only with this switch; without it the document names no address for one. Admins only. |
| `mcp_apply_in_app` | on | Confirm changes in the app only | Safety switch. On: `apply_proposal` writes nothing and answers with `status: awaiting_confirmation`; the person confirms under Open proposals with “Apply”, the proposal is valid for 24 hours. Off: `apply_proposal` writes, the proposal is valid for 15 minutes, protected only by the AI program’s prompt, which the server cannot check. Admins only. |

**In the app** *(card “AI assistants (MCP)”, admins only)*: the three switches
save at once, without a save bar; if saving fails, the box flips back. The card
reads its state from `GET /api/mcp/status`. If `ET_MCP=off` locks the interface,
the card says “Locked” at the top, the switch “Switch on the AI interface”
cannot be used, and the card “Connect an AI assistant” is left out. The card
creates keys with scope `mcp` (“AI read”) or `mcp_write` (“AI read and
propose”) itself; they also appear in the list under Connections → Keys → “API keys for
scripts”, with the same label. The interface shows no origin list for websites
([Views, Settings](ansichten.md#11-settings)).

## To do → History

Address `#/todo/history`.

### History of done notices *(v3.4.0)*

Not under Settings, but under **To do → History → “Manage history”** —
where the history is
([Ticking off notices](../anleitungen/hinweise-erledigen.md)).

| Key | Default | In the app | Effect |
|---|---|---|---|
| `activity_keep_months` | 60 | Keep (months, 0 = unlimited) | History entries that are older (day they were done) drop out with the next entry; their receipts are released. 0–1200, `0` = unlimited. Admins only. |

## Only via the API

| Key | Default | In the app | Effect |
|---|---|---|---|
| `efficiency_class_thresholds` | A+ … G | — | Upper limits of the efficiency classes in kWh/m²·yr (each inclusive): A+ 30, A 50, B 75, C 100, D 130, E 160, F 200, G 250, above that H. Only changeable via the API. |

## Deprecated — removed in v3.0.0

| Key | Default | In the app | Effect |
|---|---|---|---|
| `min_temp_days_forecast` | 20 | — | Deprecated (v2.9.0), without effect — replaced by the rule that temperatures must exist for 90 % of a month's consumption days. |
| `billing_cycle_anchor_heizoel` | `01-01` | — | Deprecated (v2.13.0), without effect: heating oil has no advances and so no balance up to a billing date. |
| `billing_cycle_anchor_pellets` | `01-01` | — | Deprecated (v2.13.0), without effect, like heating oil. |

---

[← Compendium index](../README.md)
