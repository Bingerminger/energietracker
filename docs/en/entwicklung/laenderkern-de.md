# Country core Germany *(v3.15.0)*

**What this page is for:** since v3.15.0 the German rules and yearly values live in a module of their own, the
**country core** (N1027). Every value carries its **validity** and its **source**. A change in the law is then a new row
in the data, not a rework of the services. The country core is also the groundwork for further countries. The table
below lists **every data table** of the module with value, validity, source, date of review and the date of the next
review. `DeDataDocTest` ties it to the code: every table in `De\DeData::META` appears here in exactly one row, with the
same details.

The legal statements with wording and status (rights checks, deadlines, metering charges) are on the page
[Legal basis](../referenz/rechtsgrundlagen.md). This page is for developers and for anyone who adds values. It is not
legal advice.

## Structure

| Building block | File | Content |
|---|---|---|
| Interface | `src/Country/CountryRules.php` | what a country regulates: features (`has()`), deadlines (`Deadlines`), rights (`RightsCatalog`), prices and levies (`Charges`), splitting quantities (`QuantitySplit`) |
| Selection | `src/Country/Registry.php` | country `DE` → `De\DeRules`, every other country → `BaseRules` |
| Base | `src/Country/BaseRules.php` | the behaviour of a country without a module of its own and the arithmetic without national law (working days, metering tables) |
| Germany, rules | `src/Country/De/DeRules.php` | the calculation with German law |
| Germany, data | `src/Country/De/DeData.php` | constants only: the tables below, the sources (`SOURCES`) and a head per table (`META`) |
| Germany, rights | `src/Country/De/DeRights.php` | the rules of the rights checks, the nationwide public holidays, the metering charges, the list of checks |

**The old names stay.** `Config\Countries`, `Config\Rights` and some constants of the services (such as
`Co2CostService::CO2KOSTAUFG_STAGES`, `MarketPriceService::DEFAULT_VAT_PCT`) point to the country core. They go away later
in a step of their own.

**Two places of German law apply in every country** (marked `@leak N1027` in `BaseRules`): the arithmetic of deadlines
under §§ 187, 188 BGB and the calculated value for hot water under § 9 (2) HeizkostenV. In addition, until further
countries get their profiles, the bidding zone, the tax rates and tax lines of the inbox and the German defaults (CO₂
factors, water, efficiency limits) apply in every country.

## Rules for a new value

- **Dated list:** rows with `valid_from` and `valid_to` (inclusive, `null` means open), `value`, `source` (a key from
  `SOURCES` or from the rights rules) and optionally `utilities` and `also` (further sources). A change in the law is a
  **new row**; the old one gets its `valid_to`.
- **Second row → alias goes.** If an old name points to the first row of a list, it has to go first, and the caller
  asks the method with a date. `DeDataTest`, `DeRightsTest` and `DeChargesTest` hold this.
- **Yearly tables** stay tables (year → value). Whoever updates them every year sets the date `next_review` in `META`;
  from that day the value counts as due and is checked before a release.
- **Keep the types:** `42` stays an integer, `25.0` a decimal; the app's responses write the two differently.
- **Source and date of review** only from a source that was read; unknown means `null`, no invented date.

**CO₂ price per year:** from 2027 the Federal Environment Agency publishes the relevant price at the latest ten working
days before the start of the year (§ 4 (2) CO2KostAufG). **2027: €65.00** per tonne (DEHSt notice of 11 Dec 2026); the
notice is in `CO2_PRICE_PUBLISHED` and appears in the ⓘ next to the law. Until a year is in `CO2_PRICE_EUR_T`,
`CO2_PRICE_PENDING` lists it and the app calculates with the last value as an **assumption** (2028: €65). A value of your
own in the settings always comes first.

<!-- doc-claim: eeg2027-switch -->
**EEG 2027 *(promulgated, applies from 1 January 2027)*:** promulgated in BGBl. 2026 I Nr. 426 on 23 December 2026.
`EEG_2027` holds the stage (`stage` `promulgated`, `promulgated_on`, `in_force_from`) and the switch
**`state_aid_approved_on`**: under § 104 the payments (part 3) for systems from 2027 may only be applied after the European
Commission's approval; until the Federal Gazette (Bundesanzeiger) announces it, the switch stays empty and the workshop and
the household calculation add the note `eeg2027_state_aid` to a new PV system. The values are in tables of their own, by
the day of commissioning: `FEED_IN_CAP` (§ 9, feed-in limit, applies without the reservation), `NEW_PV_VALUE_CT` (§ 48 (2)),
`NEW_PV_DEGRESSION` (§ 49), `NEW_PV_DEDUCTION_CT` (§ 53 (2)) and `FEED_IN_TARIFF` (§ 21). `DeRules::newPvFeedInCap()` and
`DeRules::newPvFeedIn()` read them; `Charges::feedInCapApplies()` says who has the limit. Systems commissioned before 2027
keep the old law (§ 100 (1)); the country core holds nothing for them. A day of promulgation without values fails loudly
(`DeEeg2027Test`); before promulgation the note was `eeg2027_pending`.
<!-- /doc-claim -->

<!-- doc-claim: electricity-tax-2027 (DeElectricityTaxTest) -->
**Electricity tax 2027 *(v3.15.0)*:** the 2027 budget act (BGBl. 2026 I Nr. 393, promulgated on 21 December 2026) lowers
the electricity tax from 1 January to 31 December 2027 from 20.50 to 1.00 € per MWh (section 16 (2) StromStG); from
1 January 2028 section 3 applies again. `ELECTRICITY_TAX` holds the three rows, `ELECTRICITY_TAX_PASS_ON` the duty to bill
the lower rate for 2027 (section 118 (55) EnWG, with no exception for price guarantees). The app does not calculate with
the rate; prices are stored gross on the contract. `DeRules::taxChanges()` only names the days on which the price of an
electricity contract changes; “New year without a new price” (also with a price guarantee) and “Read the meter at the
price change” ask on those days.
<!-- /doc-claim -->

<!-- doc-claim: value-sources (DeValueSourcesTest) -->
**ⓘ on country values** *(v3.15.0)*: where the interface names a country value, an ⓘ next to it shows value, validity
(from, to), source and next review. The values are listed in `DeRules::UI_VALUES` (`co2_price`, for heat from EU ETS 1
installations `co2_price_heat` per year of invoicing, `ev_flat_rate`, `vat`,
`co2_split`, `basic_notice`, for the § 14a card `para14a`, `enfg_kwkg` and `enfg_offshore`) and come as `value_sources` on the profile DE in `GET /api/countries`; a country without its
own module has none. The ⓘ names a norm only with retrieved wording: a rights rule that a notice may name, or a source
from `SOURCES` with `cite: true`, status `W`, retrieval date and address (`DeDataTest`).
<!-- /doc-claim -->

## The tables

“Value” names a single number; “list” means several values (per utility, per stage), see the code. “Valid”: “open”
without limits, “per year” for yearly tables, “–” for tables without a date. Date of review and next review as a date,
“–” if none.

| Table | Content | Value | Unit | Valid | Source | Reviewed | Next review |
|---|---|---|---|---|---|---|---|
| `CO2_STROM_G_PER_KWH` <!-- doc-claim: de-data CO2_STROM_G_PER_KWH --> | CO₂ per kWh of electricity (grid mix) per year | 2015–2025 | g/kWh | per year | `de.uba.co2_strommix`: Umweltbundesamt, Emissionsfaktor Strommix (Climate Change 13/2025, Tabelle 2; Veröffentlichung 2026) | – | 2027-06-30 |
| `CO2_PRICE_EUR_T` <!-- doc-claim: de-data CO2_PRICE_EUR_T --> | relevant CO₂ price per year (BEHG, CO2KostAufG) | 2021–2027 | EUR/t | per year | `de.behg.co2_price`: § 10 BEHG, § 4 CO2KostAufG | 2026-12-21 | 2027-12-17 |
| `EV_FLAT_RATE_CT` <!-- doc-claim: de-data EV_FLAT_RATE_CT --> | flat rate for charging a company car at home per year | 2026–2027 | ct/kWh | per year | `de.bmf.ev_flat_rate`: BMF-Schreiben vom 11.11.2025, Rn. 30, und vom 21.07.2026, Rn. 20; Destatis-Tabelle 61243-0001 | – | 2027-09-30 |
| `CO2_PRICE_PENDING` <!-- doc-claim: de-data CO2_PRICE_PENDING --> | years whose CO₂ price is not yet published (until then “assumption”); empty since 21 Dec 2026 | list | year | – | `de.co2kostaufg.4`: § 4 Abs. 1 Nr. 3, Abs. 2 CO2KostAufG | 2026-12-10 | – |
| `CO2_PRICE_HEAT_ETS1_EUR_T` <!-- doc-claim: de-data CO2_PRICE_HEAT_ETS1_EUR_T --> | CO₂ price for heat from EU ETS 1 installations, per year of invoicing (average of the auctions of the previous year; values from DEHSt) | 2023–2027 | EUR/t | per year | `de.co2kostaufg.3.4`: § 3 Abs. 4 Nr. 4 CO2KostAufG | 2026-12-21 | 2027-12-17 |
| `BILL_DEADLINE_DAYS` <!-- doc-claim: de-data BILL_DEADLINE_DAYS --> | supplier's deadline for the bill (electricity, gas) | 42 | days | open | `de.enwg.40c.2`: § 40c Abs. 2 EnWG | 2026-10-13 | – |
| `QUANTITY_SPLIT` <!-- doc-claim: de-data QUANTITY_SPLIT --> | splitting a quantity at a price change per utility (degree days or days) | list | method | open | `de.gvv.12.2`: § 12 Abs. 2 GasGVV und StromGVV, § 24 Abs. 3 AVBFernwärmeV, § 24 Abs. 2 AVBWasserV | 2026-12-09 | – |
| `DEGREE_DAYS` <!-- doc-claim: de-data DEGREE_DAYS --> | modified degree days: room temperature, heating limit, offset | list | °C | open | `de.dvgw.g685`: DVGW-Arbeitsblatt G 685 (Gasabrechnung), Teil 4: Mengenaufteilung nach modifizierten Gradtagzahlen | 2026-12-09 | – |
| `ANNOUNCE_SPECIAL_MONTHS` <!-- doc-claim: de-data ANNOUNCE_SPECIAL_MONTHS --> | notice of a price change, special contract | 1 | months | open | `de.enwg.41.5.s1`: § 41 Abs. 5 Satz 1 bis 3 EnWG | 2026-11-16 | – |
| `ANNOUNCE_BASIC_DAYS` <!-- doc-claim: de-data ANNOUNCE_BASIC_DAYS --> | notice of a price change, default supply | 42 | days | open | `de.stromgvv.5.2`: § 5 Abs. 2 StromGVV | 2026-11-16 | – |
| `NOTICE_POSTAL_DAYS` <!-- doc-claim: de-data NOTICE_POSTAL_DAYS --> | fee assessment: notification after posting | 4 | days | open | `de.vwvfg.41.2`: § 41 Abs. 2 Satz 1 VwVfG | 2026-11-03 | – |
| `NOTICE_MONTHS` <!-- doc-claim: de-data NOTICE_MONTHS --> | fee assessment: deadline for an appeal | 1 | months | open | `de.vwgo.70.1`: § 70 Abs. 1 VwGO | 2026-11-03 | – |
| `BASIC_NOTICE_DAYS` <!-- doc-claim: de-data BASIC_NOTICE_DAYS --> | cancelling the default supply (electricity, gas) | 14 | days | open | `de.stromgvv.20`: § 20 StromGVV | 2026-11-13 | – |
| `HEAT_RENEWAL` <!-- doc-claim: de-data HEAT_RENEWAL --> | district heating: renewal and notice period | list | months | open | `de.avbfernwaermev.32`: § 32 AVBFernwärmeV | 2026-11-13 | – |
| `METERING_ONE_OFF_EUR` <!-- doc-claim: de-data METERING_ONE_OFF_EUR --> | metering: one-off amount for early installation | 100 | EUR | open | `de.msbg.35.1`: § 35 Abs. 1 Nr. 1 MsbG | 2026-11-03 | – |
| `TERM_WARNING` <!-- doc-claim: de-data TERM_WARNING --> | note on a long minimum term per utility | list | months | open | `de.bgb.309.9`: § 309 Nr. 9 BGB | 2026-12-10 | – |
| `TENANCY_STATEMENT_MONTHS` <!-- doc-claim: de-data TENANCY_STATEMENT_MONTHS --> | service charge statement: due after the end of the period | 12 | months | open | `de.bgb.556.3.s2`: § 556 Abs. 3 Satz 2 BGB | 2026-12-09 | – |
| `TENANCY_OBJECTION_MONTHS` <!-- doc-claim: de-data TENANCY_OBJECTION_MONTHS --> | service charge statement: objections after receipt | 12 | months | open | `de.bgb.556.3.s5`: § 556 Abs. 3 Satz 5 BGB | 2026-12-09 | – |
| `CO2_BEHG_FACTORS` <!-- doc-claim: de-data CO2_BEHG_FACTORS --> | CO₂ factors of fuel emissions trading (gas, heating oil) | list | kg/kWh | open | `de.ebev2030`: Emissionsberichterstattungsverordnung 2030 (EBeV 2030), Anlage 2 Teil 4 | – | – |
| `VAT_STANDARD_PCT` <!-- doc-claim: de-data VAT_STANDARD_PCT --> | standard VAT rate (CO₂ price, spot market, net credit) | 19 | % | open | `de.ustg.12.1`: § 12 Abs. 1 UStG | – | – |
| `VAT_REDUCED_ENERGY_PCT` <!-- doc-claim: de-data VAT_REDUCED_ENERGY_PCT --> | temporarily reduced VAT on gas and district heating | 7 | % | 2022-10-01 to 2024-03-31 | `de.ustg.28.5`: § 28 Abs. 5 UStG | – | – |
| `VAT_RATES_PCT` <!-- doc-claim: de-data VAT_RATES_PCT --> | usual tax rates the inbox accepts as a rate | list | % | – | `de.ustg.12`: § 12 Abs. 1 bis 3, § 28 Abs. 1, 2, 5 UStG | – | – |
| `ENERGY_TAX_WORDS` <!-- doc-claim: de-data ENERGY_TAX_WORDS --> | words of the tax lines in the inbox | list | words | – | `de.energiestg`: Energiesteuergesetz, Stromsteuergesetz (Namen der Steuern auf der Rechnung) | – | – |
| `CO2_SPLIT_STAGES` <!-- doc-claim: de-data CO2_SPLIT_STAGES --> | stages of the CO₂ split between landlord and tenant | list | kg/(m²·a) → % | open | `de.co2kostaufg.anlage`: Anlage zu §§ 5 bis 7 CO2KostAufG (Stufenmodell) | – | – |
| `CO2_SPLIT_REDUCTIONS` <!-- doc-claim: de-data CO2_SPLIT_REDUCTIONS --> | reductions of the landlord's share (gas stove, restrictions) | list | factor | open | `de.co2kostaufg.6.3`: § 6 Abs. 3 CO2KostAufG | 2026-12-10 | – |
| `CO2_CLAIM_MONTHS` <!-- doc-claim: de-data CO2_CLAIM_MONTHS --> | reimbursement of CO₂ costs with a flat heating system | 12 | months | open | `de.co2kostaufg.6.2`: § 6 Abs. 2 CO2KostAufG | 2026-12-10 | – |
| `MARKET_PRICES` <!-- doc-claim: de-data MARKET_PRICES --> | bidding zone and source of spot market prices | list | zone | open | `de.smard`: Bundesnetzagentur, SMARD.de, Großhandelspreise Day-Ahead (Filter 4169), CC BY 4.0; Ausweichquelle Energy-Charts.info (Fraunhofer ISE), Zone DE-LU, dieselben Daten | – | – |
| `NEGATIVE_PRICE_RULE` <!-- doc-claim: de-data NEGATIVE_PRICE_RULE --> | note on negative spot prices for new PV systems | yes | date | 2025-02-25 to … | `de.eeg.51`: § 51 EEG (Anlagen in Betrieb seit dem 25.02.2025; nach dem EEG 2027, BGBl. 2026 I Nr. 426, bei Inbetriebnahme ab 2030 auch negativer Intraday-Referenzpreis) | 2026-12-23 | – |
| `EEG_2027` <!-- doc-claim: de-data EEG_2027 --> | EEG 2027: stage (promulgated), entry into force and switch `state_aid_approved_on` (European Commission's approval, § 104) | list | status | – | `de.eeg.2027`: EEG 2027, Gesetz vom 21.12.2026, BGBl. 2026 I Nr. 426 (ausgegeben am 23.12.2026, in Kraft am 01.01.2027) | 2026-12-23 | 2027-01-01 |
| `FEED_IN_CAP` <!-- doc-claim: de-data FEED_IN_CAP --> | feed-in limit of new rooftop PV by commissioning: 50 % of capacity, below 20 kW until a smart meter, 20 to below 100 kW always | list | share, kW | 2027-01-01 to … | `de.eeg.9.2`: § 9 Abs. 2 Satz 1 Nr. 3 a, Abs. 2b EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 12) | 2026-12-23 | – |
| `NEW_PV_VALUE_CT` <!-- doc-claim: de-data NEW_PV_VALUE_CT --> | statutory value of new rooftop PV below 20 kW by commissioning and year of payment | list | ct/kWh | 2027-01-01 to 2028-12-31; 2029-01-01 to 2029-12-31; 2030-01-01 to … | `de.eeg.48.2`: § 48 Abs. 2 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 80) | 2026-12-23 | – |
| `NEW_PV_DEGRESSION` <!-- doc-claim: de-data NEW_PV_DEGRESSION --> | reduction of 1 % per half-year for commissioning from 1 Aug 2027, chained unrounded | list | %, months | 2027-08-01 to … | `de.eeg.49`: § 49 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 82): berechnet nach § 49 EEG 2027; maßgeblich ist die Veröffentlichung der Bundesnetzagentur | 2026-12-23 | 2027-07-31 |
| `NEW_PV_DEDUCTION_CT` <!-- doc-claim: de-data NEW_PV_DEDUCTION_CT --> | deduction from the statutory value for the feed-in tariff by year of payment | list | ct/kWh | 2027-01-01 to 2028-12-31; 2029-01-01 to 2029-12-31; 2030-01-01 to … | `de.eeg.53.2`: § 53 Abs. 2 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 89) | 2026-12-23 | – |
| `FEED_IN_TARIFF` <!-- doc-claim: de-data FEED_IN_TARIFF --> | fixed feed-in tariff only below 20 kW and commissioning before 2031, otherwise market value | list | kW | 2027-01-01 to 2030-12-31 | `de.eeg.21.1`: § 21 Abs. 1 Satz 1 Nr. 1 und 3 EEG 2027 (BGBl. 2026 I Nr. 426, Art. 1 Nr. 20) | 2026-12-23 | – |
| `ELECTRICITY_TAX` <!-- doc-claim: de-data ELECTRICITY_TAX --> | electricity tax, standard rate, net; only for notices about the price change, the app does not calculate with it | list | EUR/MWh | … to 2026-12-31; 2027-01-01 to 2027-12-31; 2028-01-01 to … | `de.stromstg.16.2`: § 16 Abs. 2 StromStG (Haushaltsbegleitgesetz 2027, BGBl. 2026 I Nr. 393, Art. 15) | 2026-12-23 | 2027-11-30 |
| `ELECTRICITY_TAX_PASS_ON` <!-- doc-claim: de-data ELECTRICITY_TAX_PASS_ON --> | duty to bill the lower rate for 2027, with no exception for price guarantees | yes | flag | 2027-01-01 to 2027-12-31 | `de.enwg.118.55`: § 118 Abs. 55 EnWG (Haushaltsbegleitgesetz 2027, BGBl. 2026 I Nr. 393, Art. 17) | 2026-12-23 | 2027-11-30 |
| `GAS_HS_TO_HI` <!-- doc-claim: de-data GAS_HS_TO_HI --> | natural gas gross → net calorific value | 0.906 | factor | open | `de.bafa.co2_factors`: BAFA, Infoblatt CO₂-Faktoren v3.4 (2026) | – | – |
| `EFFICIENCY_CERT_RULES` <!-- doc-claim: de-data EFFICIENCY_CERT_RULES --> | rules of the energy-certificate-like figure (geg2024, gmodg2027) | list | rules | – | `de.geg.82`: § 82 GEG in der bis 31.12.2026 geltenden Fassung; § 82 GModG n. F. (BGBl. 2026 I Nr. 226) ab 01.01.2027 | – | – |
| `EFFICIENCY_CLASS_THRESHOLDS` <!-- doc-claim: de-data EFFICIENCY_CLASS_THRESHOLDS --> | limits of the efficiency classes (default) | list | kWh/(m²·a) | – | `de.gmodg.anlage10`: GModG (bis Juli 2026 GEG) Anlage 10, Energieeffizienzklassen von Wohngebäuden | – | – |
| `CO2_FACTORS_G_PER_KWH` <!-- doc-claim: de-data CO2_FACTORS_G_PER_KWH --> | CO₂ factors of the balance for gas, heating oil, pellets, district heating (default) | list | g/kWh | – | `de.bafa.co2_factors`: BAFA, Infoblatt CO₂-Faktoren v3.4 (2026) | – | – |
| `CO2_STROM_BEFORE_G_PER_KWH` <!-- doc-claim: de-data CO2_STROM_BEFORE_G_PER_KWH --> | CO₂ of electricity for years before the yearly values (default) | 380 | g/kWh | – | `de.uba.co2_strommix`: Umweltbundesamt, Emissionsfaktor Strommix (Climate Change 13/2025, Tabelle 2; Veröffentlichung 2026) | – | – |
| `WATER_LITRES_PER_PERSON_DAY` <!-- doc-claim: de-data WATER_LITRES_PER_PERSON_DAY --> | water per person and day (default) | 122 | L | – | `de.bdew.water`: BDEW, Wasserverbrauch je Einwohner und Tag (2024) | – | – |
| `DHW_TEMP_C` <!-- doc-claim: de-data DHW_TEMP_C --> | hot water temperature for the calculated value (default) | 60 | °C | – | `de.heizkostenv.9.2`: § 9 Abs. 2 HeizkostenV | 2026-12-10 | – |
| `HEAT_PUMP_FIELD_JAZ` <!-- doc-claim: de-data HEAT_PUMP_FIELD_JAZ --> | measured seasonal performance factors of air-source heat pumps in existing houses (49 systems, 2.6 to 4.9, mean 3.4); comparison in the whole-house calculation, not a default | list | factor | open | `de.ise.wp_qs_bestand`: Fraunhofer ISE, Forschungsprojekt „WP-QS im Bestand“ (Feldtest, Hauptauswerteperiode 2024) | 2026-12-10 | – |
| `PARA14A_MODULES` <!-- doc-claim: de-data PARA14A_MODULES --> | § 14a EnWG, modules 1 and 2: €80 + 3,750 kWh × unit price × 0.2; module 2 with 40% of the unit price (card “§ 14a: module 1 or 2?”) | list | rules | 2024-01-01 to … | `de.bnetza.bk8_22_010a`: Bundesnetzagentur, Festlegung BK8-22/010-A vom 23.11.2023 (Netzentgelte für steuerbare Verbrauchseinrichtungen nach § 14a EnWG) | 2026-12-15 | – |
| `ENFG_KWKG_CT` <!-- doc-claim: de-data ENFG_KWKG_CT --> | CHP levy per year, net; not charged for a heat pump with its own metering point (§ 22 EnFG) | 2026–2027 | ct/kWh | per year | `de.uenb.kwkg_levy`: Übertragungsnetzbetreiber, KWKG-Umlage je Jahr (netztransparenz.de) | 2026-12-15 | 2027-10-26 |
| `ENFG_OFFSHORE_CT` <!-- doc-claim: de-data ENFG_OFFSHORE_CT --> | offshore grid levy per year, net; not charged for a heat pump with its own metering point (§ 22 EnFG) | 2026–2027 | ct/kWh | per year | `de.uenb.offshore_levy`: Übertragungsnetzbetreiber, Offshore-Netzumlage je Jahr (netztransparenz.de) | 2026-12-15 | 2027-10-26 |
| `FEED_IN_ADVANCE_PAY_DAY` <!-- doc-claim: de-data FEED_IN_ADVANCE_PAY_DAY --> | pay day of the advances on the feed-in tariff: the 15th of the following month for the previous month; from then an advance counts as paid out | list | day | open | `de.eeg.26.1`: § 26 Abs. 1 Satz 1 EEG | 2026-12-23 | – |
