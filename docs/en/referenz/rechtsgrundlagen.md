# Legal basis

**English** · [Deutsch](../../referenz/rechtsgrundlagen.md)

[← Compendium index](../README.md)

The notes under [Your rights as a customer](../verstehen/17-rechte.md) rely on
these provisions and sources. Each row gives the statement, the norm with a link
to the source, the day the source was last read, and how certain the statement
is. The app keeps the same details in one place in the code
(`src/Config/Rights.php`). A test checks that this page and the code agree:
every rule here, no row without a rule, same norm, same source, same date.

> **Note, not legal advice.** This page summarises laws and sources as they read
> on the given day. It does not replace advice. Help is available from the
> consumer advice centre (Verbraucherzentrale) and, for electricity and gas, the
> energy arbitration board (Schlichtungsstelle Energie).

The rules apply to Germany only. In any other country the app shows no notes on
rights. Of the letters only the termination on the contract card remains there;
it names no provision and makes no legal statement (v3.12.0). Norms keep their German citation, as on the official
source.

## Status

| Status | Meaning | What the app does with it |
|---|---|---|
| **W** | Wording of the official source read and summarised | may appear in a note |
| **S** | Secondary source: consumer advice centre, vzbv, Federal Network Agency, specialist portal | may appear in a note, the source is named |
| **G** | to be checked: from knowledge, not retrieved, or a detail is open | may appear in a note; this page marks the statement “To be checked” |
| **U** | uncertain: legal situation open or not documented | never appears in a note; this page lists it only so that what is open stays visible |

A rule marked “Not in app texts” only guides the design. The column **No.** is
the row in the review report for v3.11.0; several rules can share a row, such as
StromGVV and GasGVV.

**Review:** Before every release a person reads each row against the wording
then in force and sets the date anew. For v3.11.0 this is still outstanding.

## Deadlines

The app calculates these deadlines. A test keeps the numbers tied to the values
in the code.

| Deadline | Duration | Basis |
|---|---|---|
| Bill for electricity and gas <!-- doc-claim: rights-deadline bill --> | 42 days (six weeks) after the end of the billing period or of supply | § 40c Abs. 2 EnWG |
| Notice of a price change, special contract <!-- doc-claim: rights-deadline announce_special_months --> | 1 month before the change | § 41 Abs. 5 Satz 1 bis 3 EnWG |
| Notice of a price change, basic supply <!-- doc-claim: rights-deadline announce_basic_days --> | 42 days (six weeks) before the change, which takes effect at the start of a month | § 5 Abs. 2 StromGVV, § 5 Abs. 2 GasGVV |
| Notification of an assessment by post <!-- doc-claim: rights-deadline notice_postal_days --> | on the 4th day after posting | § 41 Abs. 2 Satz 1 VwVfG, § 122 Abs. 2 Nr. 1 AO |
| Objection or action against an assessment <!-- doc-claim: rights-deadline notice_months --> | 1 month after notification | § 70 Abs. 1 VwGO; end of the period under §§ 187 Abs. 1, 188 Abs. 2, 3 BGB; on a Saturday, Sunday or public holiday the next working day (§ 57 Abs. 2 VwGO, § 222 Abs. 2 ZPO, § 31 Abs. 3 VwVfG) |

How the app calculates the dates:

- **Cancellation deadline** *(v3.13.0, no. 52)*: the **last day on which the
  cancellation can reach the supplier** so that the notice period ends no later
  than the end of the contract. The period starts the day after receipt
  (§ 187 Abs. 1 BGB) and ends on the day with the same number, in a shorter
  month on its last day (§ 188 Abs. 2, 3 BGB). **If the contract ends on the
  last day of a month, the deadline is the last day of a month:**
  <!-- doc-claim: notice-last-day --> end 29.02.2028 with one month’s notice:
  31.01.2028; end 30.09.2029 with six months: 31.03.2029; end 31.03.2029 with
  one month: 28.02.2029. Otherwise the day with the same number (end
  15.05.2028, one month: 15.04.2028). Up to v3.12 it was always the day with
  the same number, 1 to 3 days too early for an end on the last day of a
  month. A notice period in days: end minus days. The same rule applies to
  the nine months for district heating (§ 32 AVBFernwärmeV). **If the deadline
  falls on a weekend or public holiday, it stays:** § 193 BGB does not apply
  to notice periods.
- **Special termination:** the termination must arrive before the day of the
  price change; the date is the day before. If the letter names an earlier date,
  the earlier one is the date and the note names both.
- **Notice of a price change** *(v3.13.0, no. 18, 24)*: counted like the
  cancellation deadline. <!-- doc-claim: announcement-forward --> The period (one
  month for a special contract, six weeks in basic supply) starts on the day
  after the letter and must have run out by the last day of the old price:
  **change on 01.03.2027, special contract: in time up to 31.01.2027, basic
  supply up to 17.01.2027.** A letter exactly one calendar month or 42 days
  ahead (01.02.2027 or 18.01.2027) is **“tight, please check”**, not “too
  late”; only after that is it too late. Up to v3.12 that day counted as in
  time. <!-- /doc-claim --> Reasons: §§ 187, 188 BGB apply accordingly to periods
  that run back from an event (IHK München, “Rückwärtsfristen”, PDF of
  24.10.2022, retrieved 2026-11-16: start on 07.05., 14 days, last day 22.04.);
  for the statutory backward period of a general meeting the legislator counts
  neither the day of the invitation nor the day of the meeting (§ 121 Abs. 7,
  § 123 Abs. 1 AktG, retrieved 2026-11-16; comparison only). A guide for
  suppliers, on the other hand (retrieved 2026-11-16), counts the calendar
  distance. No court has decided how to count (BGH, 10.09.2024, EnVR 75/23, and
  21.10.2025, EnZR 97/23: an increase announced too late is void, the period is
  not counted out). **What counts is receipt** by the customer (Verbraucherzentrale,
  “Preiserhöhungen bei Strom und Gas”, as of 19.11.2025, retrieved 2026-11-16);
  the app only knows the date of the letter. In basic supply the public
  announcement counts, the letter goes out at the same time. District heating
  has no general notice period (§ 24 AVBFernwärmeV, retrieved 2026-11-16); the
  app checks none there.
- **Fee assessment:** date of the assessment plus four days, with a certificate
  of service the day of service; then one month. If the day does not exist in
  that month, the last day of the month applies. If that day is a Saturday,
  Sunday or a public holiday that applies throughout Germany, the date is the
  next working day (no. 60, 61); the app does not know holidays of individual
  states, and the note says so. Date, “To do”, calendar and letter name this
  day; the deadline only counts as expired the day after *(v3.11.0, follow-up
  review; before, the day of the month applied)*.
- Both dates appear under “To do” 14 days before. The app counts calendar days,
  without a time of day.

## Price caps for metering

Gross per year and metering point, the connection user’s share, for the default
metering operator. The app checks from 2026-01-01 (Metering Point Operation
Act, version of 23.12.2025); the table shows the state from **2027-01-01**
*(v3.15.0)*: Art. 4 No. 3 of the act introducing the EEG 2027 (BGBl. 2026 I Nr. 426) replaces “7
Kilowatt” with “2 Kilowatt” in § 30 (1) No. 4 MsbG. For 2026 the same table
applies with “above 7 up to 15 kW”; the app splits a bill across the turn of the
year on 1 January 2027. Each feature of a row is
enough on its own; if several rows apply, the highest cap applies. If no group
applies to a smart metering system, the optional installation applies.

| Case | Annual consumption | System | § 14a EnWG | Cap per year | Norm |
|---|---|---|---|---|---|
| Modern metering device <!-- doc-claim: rights-metering-cap mme --> | – | – | – | 25 € | [§ 32 Abs. 1 MsbG](https://www.gesetze-im-internet.de/messbg/__32.html) |
| Smart metering system, optional installation <!-- doc-claim: rights-metering-cap imsys_optional --> | – | – | – | 30 € | [§ 30 Abs. 1, 3 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) |
| Smart metering system <!-- doc-claim: rights-metering-cap imsys_6000 --> | above 6,000 up to 10,000 kWh | – | – | 40 € | [§ 30 Abs. 1, 3 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) |
| Smart metering system <!-- doc-claim: rights-metering-cap imsys_10000 --> | above 10,000 up to 20,000 kWh | above 2 up to 15 kW | yes | 50 € | [§ 30 Abs. 1 Nr. 4 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) |
| Smart metering system <!-- doc-claim: rights-metering-cap imsys_20000 --> | above 20,000 up to 50,000 kWh | above 15 up to 25 kW | – | 110 € | [§ 30 Abs. 1, 3 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) |
| Smart metering system <!-- doc-claim: rights-metering-cap imsys_50000 --> | above 50,000 up to 100,000 kWh | above 25 up to 100 kW | – | 140 € | [§ 30 Abs. 1, 3 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) |
| Smart metering system <!-- doc-claim: rights-metering-cap imsys_100000 --> | above 100,000 kWh | above 100 kW | – | an appropriate charge, no fixed amount | [§ 30 Abs. 1, 3 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) |

The app takes annual consumption as the mean of the last three full years. It
checks nothing for conventional meters and for gas.

**A year stays a year** *(v3.13.0)*: the law names gross annual amounts and
the annual electricity consumption, but no conversion to 365 days. A calendar
year from readings and a bill covering **exactly one year** (anniversary to
anniversary, 365 or 366 days) are therefore taken as they are; only a shorter
or longer period is converted to 365 days, quantity and amount by the same
rule. The annual value from readings comes from the unrounded daily amounts,
not from the monthly rows rounded to 0.1 kWh. Up to v3.12 a leap year was
converted too (6,012 kWh in 366 days counted as 5,996 kWh), and the sum of
the monthly rows could lift exactly 6,000 kWh over the limit.

## Statements and sources

### Billing and the bill

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 1 <!-- doc-claim: rights-rule de.enwg.40c.2 --> | The bill arrives no later than six weeks after the end of the billing period, the final bill six weeks after supply ends; with monthly billing three weeks. | [§ 40c Abs. 2 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40c.html) | 2026-11-03 | W |
| 2 <!-- doc-claim: rights-rule de.enwg.40c.3 --> | A credit is paid out within two weeks or fully offset against the next advance payment; a credit from a final bill is paid out within two weeks. | [§ 40c Abs. 3 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40c.html) | 2026-11-03 | W |
| 3 <!-- doc-claim: rights-rule de.enwg.40c.1 --> | A payment is due no earlier than two weeks after the payment request is received. | [§ 40c Abs. 1 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40c.html) | 2026-11-03 | W |
| 4 <!-- doc-claim: rights-rule de.enwg.40b.1 --> | The billing period is at most one year; the supplier also offers monthly, quarterly and half-yearly billing. | [§ 40b Abs. 1 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40b.html) | 2026-11-03 | W |
| 5 <!-- doc-claim: rights-rule de.enwg.40.2.6 --> | The bill states the opening and closing readings and how they were determined. | [§ 40 Abs. 2 Satz 1 Nr. 6 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40.html) | 2026-11-03 | W |
| 6 <!-- doc-claim: rights-rule de.enwg.40.2.13 --> | The bill states whether you are in basic supply (Grundversorgung). | [§ 40 Abs. 2 Satz 1 Nr. 13 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40.html) | 2026-11-03 | W |
| 7 <!-- doc-claim: rights-rule de.enwg.40.3.4 --> | Charges for metering are shown separately on the bill where they are part of the price calculation. | [§ 40 Abs. 3 Nr. 4 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40.html) | 2026-11-03 | W |
| 33 <!-- doc-claim: rights-rule de.avbfernwaermev.24.1 --> | *Uncertain:* District heating has no statutory deadline for the bill, billing is at least yearly; whether a new version of the AVBFernwärmeV is in force is open. The app checks nothing here. | [§ 24 Abs. 1 AVBFernwärmeV](https://www.gesetze-im-internet.de/avbfernw_rmev/__24.html) | 2026-11-03 | U |
| 34 <!-- doc-claim: rights-rule de.avbwasserv.24.1 --> | Water (under private law) is billed in periods that do not significantly exceed twelve months. | [§ 24 Abs. 1 AVBWasserV](https://www.gesetze-im-internet.de/avbwasserv/__24.html) | 2026-11-03 | W |

### Determining and estimating consumption

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 8 <!-- doc-claim: rights-rule de.enwg.40a.2.s1 --> | The supplier may estimate only if no reading was submitted despite the obligation, or if it cannot determine consumption for reasons it is not responsible for; the basis is the previous year or comparable customers. | [§ 40a Abs. 2 Satz 1, 2 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40a.html) | 2026-11-03 | W |
| 9 <!-- doc-claim: rights-rule de.enwg.40a.2.s3 --> | An estimate is highlighted on the bill, with reason and factors; on request the supplier explains it free of charge in text form. | [§ 40a Abs. 2 Satz 3 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40a.html) | 2026-11-03 | W |
| 10 <!-- doc-claim: rights-rule de.enwg.40a.1 --> | With smart metering systems and load profile metering, the values of the metering or grid operator take precedence; the supplier states how the reading was determined. | [§ 40a Abs. 1 Satz 4, 5 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__40a.html) | 2026-11-03 | W |
| 11 <!-- doc-claim: rights-rule de.stromgvv.11 --> | Basic supply, electricity: consumption is determined under § 40a EnWG. | [§ 11 Abs. 1 StromGVV](https://www.gesetze-im-internet.de/stromgvv/__11.html) | 2026-11-03 | W |
| 11 <!-- doc-claim: rights-rule de.gasgvv.11 --> | *To be checked:* Basic supply, gas: the same. | [§ 11 Abs. 1 GasGVV](https://www.gesetze-im-internet.de/gasgvv/__11.html) | 2026-11-03 | G |
| 27 <!-- doc-claim: rights-rule de.stromgvv.17 --> | Basic supply, electricity: objections to a bill only justify deferring payment if an obvious error is seriously possible or consumption is more than twice as high and is being re-checked. The app never advises withholding payments. | [§ 17 Abs. 1 StromGVV](https://www.gesetze-im-internet.de/stromgvv/__17.html) | 2026-11-03 | W |
| 27 <!-- doc-claim: rights-rule de.gasgvv.17 --> | *To be checked:* Basic supply, gas: the same. | [§ 17 Abs. 1 GasGVV](https://www.gesetze-im-internet.de/gasgvv/__17.html) | 2026-11-03 | G |
| 28 <!-- doc-claim: rights-rule de.stromgvv.18 --> | Basic supply, electricity: if the bill amount is wrong, overpayments are refunded and underpayments charged, as a rule for the reading period before the error was found, for at most three years. | [§ 18 StromGVV](https://www.gesetze-im-internet.de/stromgvv/__18.html) | 2026-11-03 | W |
| 28 <!-- doc-claim: rights-rule de.gasgvv.18 --> | *To be checked:* Basic supply, gas: the same. | [§ 18 GasGVV](https://www.gesetze-im-internet.de/gasgvv/__18.html) | 2026-11-03 | G |
| 35 <!-- doc-claim: rights-rule de.avbwasserv.20.2 --> | Water: the supplier may estimate as long as its agent cannot enter the premises to read the meter; the basis is the last reading. | [§ 20 Abs. 2 AVBWasserV](https://www.gesetze-im-internet.de/avbwasserv/__20.html) | 2026-11-03 | W |
| 35 <!-- doc-claim: rights-rule de.avbfernwaermev.20.2 --> | District heating: the same. | [§ 20 Abs. 2 AVBFernwärmeV](https://www.gesetze-im-internet.de/avbfernw_rmev/__20.html) | 2026-11-03 | W |
| 57 <!-- doc-claim: rights-rule de.bnetza.bills --> | An estimate is recognisable on the bill, with reason and factors; if there is a problem, complain to the supplier first, then the Federal Network Agency’s consumer service and the arbitration board. | [Bundesnetzagentur: Rechnungen](https://www.bundesnetzagentur.de/DE/Vportal/Energie/RechnungenSperrungen/Rechnungen-table.html) | 2026-11-03 | S |

### Advance payments

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 12 <!-- doc-claim: rights-rule de.stromgvv.13 --> | Basic supply, electricity: the advance payment is based pro rata on consumption in the last billed period; if the customer credibly shows a considerably lower consumption, this must be taken into account appropriately. After a price change the advance may be adjusted by the same percentage; advances paid in excess are refunded without delay. | [§ 13 StromGVV](https://www.gesetze-im-internet.de/stromgvv/__13.html) | 2026-11-03 | W |
| 12 <!-- doc-claim: rights-rule de.gasgvv.13 --> | Basic supply, gas: the same. | [§ 13 GasGVV](https://www.gesetze-im-internet.de/gasgvv/__13.html) | 2026-11-03 | W |
| 13 <!-- doc-claim: rights-rule de.enwg.41b.3 --> | Special contract with household customers: prepayments or advance payments are based on consumption in the previous billing period or of comparable customers; a credibly considerably lower consumption must be taken into account appropriately; they are not due before supply begins. | [§ 41b Abs. 3 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__41b.html) | 2026-11-03 | W |
| 14 <!-- doc-claim: rights-rule de.avbfernwaermev.25 --> | District heating: advance payments as in basic supply (consumption in the last billed period, credibly considerably lower consumption, adjustment after a price change, refund). | [§ 25 AVBFernwärmeV](https://www.gesetze-im-internet.de/avbfernw_rmev/__25.html) | 2026-11-03 | W |
| 15 <!-- doc-claim: rights-rule de.avbwasserv.25 --> | Water (under private law): advance payments as in basic supply. | [§ 25 AVBWasserV](https://www.gesetze-im-internet.de/avbwasserv/__25.html) | 2026-11-03 | W |
| 16 <!-- doc-claim: rights-rule de.lg_ffm.3_06_o_13_23 --> | Single case: raising advance payments although a calculation based on consumption would give a reduction violates the EnWG (final according to the vzbv). | [LG Frankfurt a. M., 30.05.2023, 3-06 O 13/23](https://www.vzbv.de/urteile/gaspreise-vzbv-stoppt-ueberhoehte-abschlaege) | 2026-11-03 | S |
| 17 <!-- doc-claim: rights-rule de.vz.advance --> | Advance payments follow the previous year’s consumption; you should not cut them on your own. | [Verbraucherzentrale Niedersachsen: Abschlagszahlungen](https://www.verbraucherzentrale-niedersachsen.de/wissen/energie/preise-tarife-anbieterwechsel/abschlagszahlungen-fuer-strom-und-gas-richtig-berechnen-120062) | 2026-11-03 | S |

### Price changes and termination

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 18 <!-- doc-claim: rights-rule de.enwg.41.5.s1 --> | Special contract: the supplier informs household customers of a price change no later than one month in advance, in simple and clear terms, with reason, conditions and extent. | [§ 41 Abs. 5 Satz 1 bis 3 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__41.html) | 2026-11-16 | W |
| 19 <!-- doc-claim: rights-rule de.enwg.41.5.s4 --> | Special contract: you can terminate without notice period with effect from the date the price change takes effect, without a separate charge. | [§ 41 Abs. 5 Satz 4 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__41.html) | 2026-11-03 | W |
| 20 <!-- doc-claim: rights-rule de.enwg.41.6 --> | Special contract: no duty to inform and no right to terminate if the supplier passes on a statutory change in VAT unchanged, or a reduction of the price components under § 40 Abs. 3 Nr. 1 to 5 EnWG. | [§ 41 Abs. 6 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__41.html) | 2026-11-03 | W |
| 21 <!-- doc-claim: rights-rule de.vz.special_termination --> | The termination must reach the supplier by the date the change takes effect; the supplier may not set its own deadline for it; a minimum term does not exclude the right. | [Verbraucherzentrale Niedersachsen: Sonderkündigungsrecht (Stand 24.04.2026)](https://www.verbraucherzentrale-niedersachsen.de/themen/energie-wohnen/energiepreise-anbieterwechsel/preiserhoehung-wenn-energieanbieter-das-sonderkuendigungsrecht-verweigern) | 2026-11-03 | S |
| 22 <!-- doc-claim: rights-rule de.enwg.41b.1 --> | Special contract: the supplier confirms a termination in text form within one week of receipt, stating the end of the contract. | [§ 41b Abs. 1 Satz 2 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__41b.html) | 2026-11-03 | W |
| 62 <!-- doc-claim: rights-rule de.bgb.130.1 --> | A termination only takes effect when it reaches the supplier; the deadline counts from receipt, not from sending. The letter dialog says so for termination and special termination *(v3.15.0)*; the letter itself does not cite the norm. | [§ 130 Abs. 1 Satz 1 BGB](https://www.gesetze-im-internet.de/bgb/__130.html) | 2026-12-10 | W |
| 24 <!-- doc-claim: rights-rule de.stromgvv.5.2 --> | Basic supply, electricity: price changes take effect at the start of a month, publicly announced at least six weeks in advance, together with a letter stating extent, reason and conditions. | [§ 5 Abs. 2 StromGVV](https://www.gesetze-im-internet.de/stromgvv/__5.html) | 2026-11-16 | W |
| 24 <!-- doc-claim: rights-rule de.gasgvv.5.2 --> | Basic supply, gas: the same. | [§ 5 Abs. 2 GasGVV](https://www.gesetze-im-internet.de/gasgvv/__5.html) | 2026-11-16 | W |
| 25 <!-- doc-claim: rights-rule de.stromgvv.5.3 --> | Basic supply, electricity: you can terminate without notice with effect from the date of the change; the change does not apply if you prove an initiated switch of supplier within one month of your termination being received. | [§ 5 Abs. 3 StromGVV](https://www.gesetze-im-internet.de/stromgvv/__5.html) | 2026-11-03 | W |
| 25 <!-- doc-claim: rights-rule de.gasgvv.5.3 --> | Basic supply, gas: the same. | [§ 5 Abs. 3 GasGVV](https://www.gesetze-im-internet.de/gasgvv/__5.html) | 2026-11-03 | W |
| 26 <!-- doc-claim: rights-rule de.stromgvv.20 --> | Basic supply, electricity: termination at any time with two weeks’ notice, in text form; the basic supplier confirms without delay, free of charge. When the two weeks end depends on receipt; the cancellation letter therefore leaves the date open *(v3.13.0)*. The app always counts the two weeks, also before the end and whatever is entered for notice period, mode and end: cancelled today, switch on the 15th day *(v3.14.0)*. | [§ 20 StromGVV](https://www.gesetze-im-internet.de/stromgvv/__20.html) | 2026-11-13 | W |
| 26 <!-- doc-claim: rights-rule de.gasgvv.20 --> | Basic supply, gas: the same (same wording). | [§ 20 GasGVV](https://www.gesetze-im-internet.de/gasgvv/__20.html) | 2026-11-13 | W |
| 29 <!-- doc-claim: rights-rule de.avbfernwaermev.24.4 --> | District heating: prices change according to the price adjustment clause with a cost and a market element; the calculation factors must be shown. A special right of termination exists only in the special case of a gas price increase under the Energy Security Act. | [§ 24 Abs. 4 bis 7 AVBFernwärmeV](https://www.gesetze-im-internet.de/avbfernw_rmev/__24.html) | 2026-11-03 | W |
| 58 <!-- doc-claim: rights-rule de.enwg.2026 --> | *Uncertain:* The EnWG was amended in 2026 (BGBl. 2026 I Nr. 226); whether this affects §§ 40 to 41b has not been checked. | [EnWG, Änderung durch BGBl. 2026 I Nr. 226](https://www.buzer.de/41_EnWG.htm) | 2026-11-03 | U |

### Contract term

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 30 <!-- doc-claim: rights-rule de.avbfernwaermev.32 --> | District heating: term at most ten years; without notice nine months before expiry it is extended by five years; termination is in writing. | [§ 32 AVBFernwärmeV](https://www.gesetze-im-internet.de/avbfernw_rmev/__32.html) | 2026-11-13 | W |
| 31 <!-- doc-claim: rights-rule de.bgb.310.2 --> | §§ 308, 309 BGB do not apply to special customer contracts of electricity, gas, district heating and water suppliers unless these deviate from the supply conditions of the ordinances to the customer’s disadvantage; the same for sewage. | [§ 310 Abs. 2 BGB](https://www.gesetze-im-internet.de/bgb/__310.html) | 2026-11-03 | W |
| 32 <!-- doc-claim: rights-rule de.bgb.309.9 --> | In a contract for regular deliveries or services, a term in standard terms that binds the customer for more than two years is invalid (letter a). The app’s warning for electricity and gas is based on this (initial term over 24 months). Whether this applies to an electricity or gas contract has to be checked under § 310 Abs. 2 BGB (no. 31). | [§ 309 Nr. 9 BGB](https://www.gesetze-im-internet.de/bgb/__309.html) | 2026-12-10 | W |
| 59 <!-- doc-claim: rights-rule de.bgb.309.9.b --> | *Uncertain:* In standard terms, a tacit extension is only valid if the contract then runs for an indefinite period and can be cancelled at any time with at most one month’s notice. Whether this applies to an extended electricity or gas contract depends on § 310 Abs. 2 BGB (no. 31) and on the date the contract was concluded. The app therefore names no notice period and calculates no earliest end; it refers to the contract. | [§ 309 Nr. 9 Buchst. b BGB](https://www.gesetze-im-internet.de/bgb/__309.html) | 2026-11-03 | U |

### Bonus

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 23 <!-- doc-claim: rights-rule de.enwg.41.4 --> | The contract summary states bonus agreements and minimum terms; the contract states special offers and discounts. | [§ 41 Abs. 4 Satz 2 Nr. 6, Abs. 1 Satz 2 Nr. 5 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__41.html) | 2026-11-03 | W |
| 37 <!-- doc-claim: rights-rule de.vz.bonus --> | The consumer advice centre applies the two-week rule for credits to bonuses as well: pay out or offset against the next advance payment. | [§ 40c Abs. 3 EnWG (Auslegung der Verbraucherzentrale)](https://www.verbraucherzentrale.de/wissen/vertraege-reklamation/kundenrechte/wenn-energieanbieter-guthaben-oder-bonus-nicht-auszahlen-10913) | 2026-11-03 | S |
| 38 <!-- doc-claim: rights-rule de.bgh.ix_zr_267_20 --> | Single case (insolvency): a new-customer bonus designed as a consumption-based discount reduces the final bill. Only an example, not a general rule. | [BGH, 27.07.2023, IX ZR 267/20](https://rewis.io/urteile/urteil/f7q-27-07-2023-ix-zr-26720/) | 2026-11-03 | S |
| 39 <!-- doc-claim: rights-rule de.bgb.195 --> | *To be checked:* Claims are generally time-barred three years after the end of the year in which they arose. | [§§ 195, 199 Abs. 1 BGB](https://www.gesetze-im-internet.de/bgb/__195.html) | 2026-11-03 | G |

### Metering

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 40 <!-- doc-claim: rights-rule de.msbg.30 --> | Smart metering system: caps per case group for the connection user 40, 50, 110 and 140 € a year, above 100,000 kWh an appropriate charge, 30 € for an optional installation; gross per year and metering point, for the default metering operator (version of 23.12.2025). The amounts of older versions are not documented; the app checks only from 2026-01-01. | [§ 30 Abs. 1, 3 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) | 2026-11-13 | W |
| 41 <!-- doc-claim: rights-rule de.msbg.30.1.4 --> | With an agreement under § 14a EnWG or a system above 7 up to 15 kW the 50 € group applies. | [§ 30 Abs. 1 Nr. 4 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) | 2026-11-13 | W |
| 42 <!-- doc-claim: rights-rule de.msbg.30.4 --> | Annual consumption is the mean of the last three annual values, otherwise the grid operator’s forecast; if several groups apply, the highest cap applies; a determination by the Federal Network Agency would take precedence. Whether one exists is open (as of 2026-11). The wording names no conversion to 365 days. | [§ 30 Abs. 4 bis 6 MsbG](https://www.gesetze-im-internet.de/messbg/__30.html) | 2026-11-13 | W |
| 43 <!-- doc-claim: rights-rule de.msbg.32.1 --> | Modern metering device: at most 25 € gross a year (since 2025, before 20 €; the date of the increase is still to be checked). | [§ 32 Abs. 1 MsbG](https://www.gesetze-im-internet.de/messbg/__32.html) | 2026-11-03 | W |
| 44 <!-- doc-claim: rights-rule de.msbg.35.1 --> | Additional service early installation on request: once up to 100 €, in the optional case up to 30 € a year; installation on request within four months. | [§ 35 Abs. 1 Nr. 1 MsbG](https://www.gesetze-im-internet.de/messbg/__35.html) | 2026-11-03 | W |
| 45 <!-- doc-claim: rights-rule de.msbg.29 --> | Mandatory installation of a smart metering system above 6,000 kWh, with an agreement under § 14a EnWG and for systems above 7 kW; otherwise optional; modern metering device until the end of 2032. | [§ 29 MsbG](https://www.gesetze-im-internet.de/messbg/__29.html) | 2026-11-03 | W |
| 46 <!-- doc-claim: rights-rule de.bnetza.msb_costs --> | The price caps apply to the default metering operator; one you chose freely is not bound by them. | [Bundesnetzagentur: Kosten des Messstellenbetriebs](https://www.bundesnetzagentur.de/DE/Vportal/Energie/Metering/_faq/Kosten_table.html) | 2026-11-03 | S |

### Fee assessment (water, sewage)

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 36 <!-- doc-claim: rights-rule de.avbwasserv.30 --> | *To be checked:* Water (under private law): objections to a bill only justify deferring payment in case of obvious errors. | [§ 30 AVBWasserV](https://www.gesetze-im-internet.de/avbwasserv/__30.html) | 2026-11-03 | G |
| 47 <!-- doc-claim: rights-rule de.vwgo.70.1 --> | Objection within one month of notification, in writing, electronically under § 3a Abs. 2 VwVfG or recorded in writing at the authority that issued the notice. | [§ 70 Abs. 1 VwGO](https://www.gesetze-im-internet.de/vwgo/__70.html) | 2026-11-03 | W |
| 48 <!-- doc-claim: rights-rule de.vwgo.58.2 --> | Without or with incorrect instructions on legal remedies the deadline is one year. | [§ 58 Abs. 2 VwGO](https://www.gesetze-im-internet.de/vwgo/__58.html) | 2026-11-03 | W |
| 49 <!-- doc-claim: rights-rule de.vwgo.68.1 --> | *To be checked:* State law can exclude the objection procedure; then an action must be brought within one month. | [§ 68 Abs. 1 Satz 2, § 74 Abs. 1 VwGO](https://www.gesetze-im-internet.de/vwgo/__68.html) | 2026-11-03 | G |
| 50 <!-- doc-claim: rights-rule de.vwvfg.41.2 --> | A notice sent by post within Germany is deemed notified on the fourth day after posting. | [§ 41 Abs. 2 Satz 1 VwVfG](https://www.gesetze-im-internet.de/vwvfg/__41.html) | 2026-11-03 | W |
| 50 <!-- doc-claim: rights-rule de.ao.122.2 --> | For levies the same under the Fiscal Code; the reference in each state’s municipal levies act is still to be checked. | [§ 122 Abs. 2 Nr. 1 AO](https://www.gesetze-im-internet.de/ao_1977/__122.html) | 2026-11-03 | W |
| 50 <!-- doc-claim: rights-rule de.vwvfg.41.2.3 --> | If the notice did not arrive or arrived later, the fourth day does not apply; in case of doubt the authority must prove receipt and its date (“Dies gilt nicht, wenn der Verwaltungsakt nicht oder zu einem späteren Zeitpunkt zugegangen ist …”). | [§ 41 Abs. 2 Satz 3 VwVfG](https://www.gesetze-im-internet.de/vwvfg/__41.html) | 2026-11-09 | W |
| 50 <!-- doc-claim: rights-rule de.ao.122.2.zugang --> | The same for levies (“außer wenn er nicht oder zu einem späteren Zeitpunkt zugegangen ist”). | [§ 122 Abs. 2 AO, letzter Halbsatz](https://www.gesetze-im-internet.de/ao_1977/__122.html) | 2026-11-09 | W |
| 51 <!-- doc-claim: rights-rule de.vwgo.80 --> | Objection and action against public levies do not defer payment; enforcement should be suspended if there are serious doubts or it would cause undue hardship. | [§ 80 Abs. 2 Satz 1 Nr. 1, Abs. 4 Satz 3 VwGO](https://www.gesetze-im-internet.de/vwgo/__80.html) | 2026-11-03 | W |
| 52 <!-- doc-claim: rights-rule de.bgb.188 --> | A one-month period starts the day after the event and ends on the day of the last month with the same number; if there is none, on the last day of that month (the BGB also applies under § 222 Abs. 1 ZPO and § 31 Abs. 1 VwVfG). For an end on a weekend or holiday see no. 60. For the cancellation deadline the app counts forwards: the last day on which the cancellation can arrive so that the period ends no later than the end of the contract; for an end on the last day of a month, the last day of a month (see “How the app calculates the dates”). | [§§ 187 Abs. 1, 188 Abs. 2, 3 BGB](https://www.gesetze-im-internet.de/bgb/__188.html) | 2026-11-13 | W |
| 52 <!-- doc-claim: rights-rule de.bgh.iii_zr_172_04 --> | § 193 BGB applies to notice periods neither directly nor by analogy: a cancellation deadline on a weekend or public holiday does not move. In that case (“by 30.04.2002 with one month’s notice”) the court of appeal named 31.03.2002 as the end of the period; the BGH did not decide on that. Not in app texts. | [BGH, 17.02.2005, III ZR 172/04](https://lorenz.userweb.mwn.de/urteile/iiizr172_04.htm) | 2026-11-13 | S |
| 60 <!-- doc-claim: rights-rule de.vwgo.57.2 --> | If the end of a deadline falls on a Sunday, a general public holiday or a Saturday, it ends at the end of the next working day; under § 57 Abs. 2 VwGO this applies to the deadlines of the VwGO. | [§ 57 Abs. 2 VwGO, § 222 Abs. 2 ZPO](https://www.gesetze-im-internet.de/vwgo/__57.html) | 2026-11-03 | W |
| 60 <!-- doc-claim: rights-rule de.vwvfg.31.3 --> | Likewise in administrative proceedings: a deadline ending on a Sunday, public holiday or Saturday ends at the end of the next working day (not if the authority, referring to the provision, named a specific day as the end). | [§ 31 Abs. 3 VwVfG](https://www.gesetze-im-internet.de/vwvfg/__31.html) | 2026-11-03 | W |
| 60 <!-- doc-claim: rights-rule de.ao.108.3 --> | Likewise for levies under the Fiscal Code. | [§ 108 Abs. 3 AO](https://www.gesetze-im-internet.de/ao_1977/__108.html) | 2026-11-03 | W |
| 61 <!-- doc-claim: rights-rule de.feiertage --> | Public holidays throughout Germany are New Year’s Day, Good Friday, Easter Monday, 1 May, Ascension Day, Whit Monday, 3 October, 25 and 26 December; 3 October under the Unification Treaty, the others under the public holiday acts of the states (all 16 read in their wording *(v3.15.0)*; each names the eight days for the whole state, 15 also name 3 October themselves). The app does not know further holidays of individual states. | [Art. 2 Abs. 2 Einigungsvertrag, Feiertagsgesetze der Länder](https://www.gesetze-im-internet.de/einigvtr/art_2.html) | 2026-12-10 | W |
| 63 <!-- doc-claim: rights-rule de.bgb.193 --> | *Uncertain:* If the end of the deadline for the service charge statement (§ 556 Abs. 3 Satz 2 BGB) falls on a Saturday, Sunday or public holiday, the widely held view is that the next working day takes its place (§ 193 BGB by analogy); no decision of the Federal Court of Justice on this was found. The app always names the earliest end; at the deadline a sentence without the norm says that this is not finally settled *(v3.15.0)*. | [§ 193 BGB](https://www.gesetze-im-internet.de/bgb/__193.html) | 2026-12-10 | U |
| 53 <!-- doc-claim: rights-rule de.land.vorverfahren --> | *Uncertain:* The states regulate the objection procedure differently (examples 2021: North Rhine-Westphalia, Bavaria). Not in app texts. | [§ 110 JustG NRW, Art. 12 AGVwGO (Bayern)](https://steuerzahler.de/aktuelles/detail/rechtsschutz-gegenueber-behoerden-das-widerspruchsverfahren/) | 2026-11-03 | U |

### Complaints, terms, design

| No. | Statement | Norm and source | Checked | Status |
|---|---|---|---|---|
| 54 <!-- doc-claim: rights-rule de.enwg.111a --> | Consumer complaint: energy suppliers, metering operators and metering service providers answer within four weeks; if they refuse, they give the reasons in text form and point to the arbitration board. | [§ 111a EnWG](https://www.gesetze-im-internet.de/enwg_2005/__111a.html) | 2026-11-03 | W |
| 55 <!-- doc-claim: rights-rule de.enwg.3.31 --> | “Energy” within the meaning of the EnWG is electricity, gas and hydrogen, not district heating; the same section defines household customer. | [§ 3 Nr. 31, Nr. 57 EnWG](https://www.gesetze-im-internet.de/enwg_2005/__3.html) | 2026-11-03 | W |
| 56 <!-- doc-claim: rights-rule de.bgh.i_zr_113_20 --> | A program that creates documents from templates is not a legal service (like a form book). Basis for how the letters are designed, not in app texts. | [BGH, 09.09.2021, I ZR 113/20](https://www.lto.de/recht/juristen/b/bgh-urteil-izr11320-vertragsgenerator-smartlaw-keine-unzulaessige-rechtsdienstleistung-rak-hamburg-rdg-legal-tech) | 2026-11-03 | S |

## Electricity tax 2027 *(v3.15.0)*

<!-- doc-claim: electricity-tax-2027-law (ElectricityTax2027Test) -->
**Promulgated:** 2027 budget act (Haushaltsbegleitgesetz 2027) of 21 December 2026
([BGBl. 2026 I Nr. 393](https://www.recht.bund.de/bgbl/1/2026/393/VO.html), wording read on 2026-12-23), in force on
1 January 2027 (Art. 18 (1)). The country core holds the rates as dated rows
([Country core Germany](../entwicklung/laenderkern-de.md), `ELECTRICITY_TAX`, `ELECTRICITY_TAX_PASS_ON`).

| What | Wording (German original, our translation) | What the app does |
|---|---|---|
| Tax rate (section 3 StromStG) | “The tax is 20.50 euros per megawatt hour.” ([§ 3 StromStG](https://www.gesetze-im-internet.de/stromstg/__3.html)) | notices only: prices are stored gross on the contract, the app does not calculate with the rate |
| Reduction 2027 (section 16 (2) StromStG, Art. 15) | Section 3 applies with the proviso that the tax is 1.00 euro per megawatt hour from 1 January 2027 to 31 December 2027. From 1 January 2028 section 3 applies again unless a law extends it. | “New year without a new price” asks on 1 January 2027 and 1 January 2028 also with a price guarantee; “take a reading at the price change” reminds you of a reading around the day |
| Passing it on (section 118 (55) EnWG, Art. 17) | Electricity suppliers must take the 2027 rate into account in their price calculation for bills covering any part of 1 January to 31 December 2027. The law makes no exception for price guarantees. The bill shows both rates in ct/kWh; section 41 (6) EnWG applies, so no letter is needed for the reduction. | the notice names the reduction (1.95 ct/kWh, about 2.32 ct/kWh with VAT) and that the new price is often only on the bill |
| Split without a reading (section 118 (55) EnWG) | Without a meter reading on 1 January 2027, the consumption is split pro rata at that date, taking seasonal variation into account appropriately. | without a reading the app splits electricity by days (`QUANTITY_SPLIT`); a reading from three days before to three days after splits more accurately |

A note, not legal advice.
<!-- /doc-claim -->

## EEG 2027 *(v3.15.0)*

<!-- doc-claim: eeg2027-promulgated -->
**Applies from 1 January 2027.** “Gesetz für einen planbaren, kosteneffizienten, netzverträglichen und marktorientierten
Ausbau der erneuerbaren Energien im Stromsektor” of 21 December 2026, [BGBl. 2026 I Nr. 426](https://www.recht.bund.de/bgbl/1/2026/426/VO.html),
issued on 23 December 2026 (text read on 2026-12-23). Art. 9: “Dieses Gesetz tritt vorbehaltlich des Satzes 2 am 1. Januar
2027 in Kraft.” For systems commissioned before 1 January 2027 the EEG as in force on 31 December 2026 applies (§ 100 (1)).
In the country core: [Country core Germany](../entwicklung/laenderkern-de.md).

| What | Wording | What the app does |
|---|---|---|
| Tariff of new systems (§ 48 (2), § 53 (2)) | Solar systems below 20 kW on, at or in a building, “vor dem 1. Januar 2029 in Betrieb genommen”: statutory value “in den Jahren 2027 und 2028 jeweils 8 Cent”, “im Jahr 2029 7,5 Cent”, “danach 7,4 Cent”; commissioning 2029: 7 and then 6.9 cents; from 2030: 6.4 cents. Deduction for the feed-in tariff “im Jahr 2027 und 2028 1 Cent”, “im Jahr 2029 0,5 Cent”, “danach 0,4 Cent”. Paid out: 7.00 ct/kWh for commissioning up to 31 Jul 2027. | suggestion at the workshop's “feed-in tariff” field for a new PV system, with the assumed day of commissioning (first day of the next month); a rate of your own comes first |
| Reduction (§ 49) | “Der anzulegende Wert nach § 48 Absatz 1 und 2 verringert sich ab dem 1. August 2027 … und sodann jeweils alle sechs Monate für die nach diesem Zeitpunkt in Betrieb genommenen Anlagen um 1 Prozent”; calculated with the unrounded values (sentence 2). | calculates the chain itself, about 6.92 ct for commissioning from 08/2027; what counts is the publication of the Federal Network Agency |
| Fixed tariff or market value (§ 21 (1)) | Feed-in tariff for “Anlagen mit einer installierten Leistung von weniger als 20 Kilowatt, die vor dem 1. Januar 2031 in Betrieb genommen worden sind”; passing on the market value for smaller ones from 2031 and for “Anlagen mit einer installierten Leistung ab 20 Kilowatt und von weniger als 50 Kilowatt”. Not for plug-in solar devices up to 2 kW and 800 VA. | from 20 kW or commissioning from 2031 no suggestion, the note names the **market value**; the app gives no figure for it |
| Feed-in limit (§ 9 (2), (2b)) | Until a smart metering system with a control device is installed and tested successfully once: systems “von weniger als 20 Kilowatt” that do not sell directly, “Solaranlagen des zweiten Segments auf maximal 50 Prozent”; from 20 to below 100 kW “dauerhaft und unabhängig vom Einbau eines intelligentem Messsystems”. Not for plug-in solar devices up to 2 kW and 800 VA behind the point of consumption. | “smart meter” choice in the workshop: without one (or “don't know” as the unfavourable edge) the calculation caps the new system's feed-in per hour at 50 % of its kWp |
| Negative prices (§ 51) | No claim when “der Spotmarktpreis negativ ist”; for systems with a statutory value “die nach dem 31. Dezember 2029 in Betrieb genommen werden” also at a negative **intraday reference price**. Not for systems below 100 kW in grid operator purchase “für Zeiträume vor dem Ablauf des Kalenderjahres, in dem die Anlage mit einem intelligenten Messystem ausgestattet wird”. | this text and a sentence at the “smart meter” choice; the app does not calculate lost quarter hours |
| Reservation (§ 104) | Part 3 (the payments) may be applied for systems from 2027 “erst nach der beihilferechtlichen Genehmigung durch die Europäische Kommission”; the ministry announces it in the Federal Gazette. The limit under § 9 is in part 2 and applies without the reservation. | calculates with the rates of the act; note `eeg2027_state_aid` until the announcement is in the country core |

A note, not legal advice.
<!-- /doc-claim -->

## What is open

- **Review** by a person before the release (all rows).
- **To be checked (G):** GasGVV §§ 11, 17, 18 in their wording; limitation (§§ 195, 199 BGB); exclusion
  of the objection procedure (§ 68, § 74 VwGO);
  § 30 AVBWasserV; each state’s reference from the municipal levies act to
  the Fiscal Code; the date since which 25 € applies to the modern metering
  device.
- **Uncertain (U):** new version of the AVBFernwärmeV; amendment of the EnWG by
  BGBl. 2026 I Nr. 226; objection procedure in the states; amounts of the MsbG
  versions of 2023 and 02/2025; a determination by the Federal Network Agency on
  the price caps; the notice period of a tacitly extended electricity or gas
  contract (no. 59); § 193 BGB for the deadline of the service charge
  statement (no. 63).
- **Not documented (notice of a price change, no. 18, 24):** a decision or a
  commentary that counts the period of § 41 Abs. 5 Satz 2 EnWG or § 5 Abs. 2
  GVV forwards or backwards (commentaries not consulted); a postal time for
  receipt in civil law. That is why the one day on which the counts differ is
  “tight, please check”.
- **Not documented (cancellation deadline, no. 52):** a decision that
  explicitly fixes the deadline for an energy contract ending on the last day
  of a month, and a worked example in a supplier’s terms. Documented are the
  wording of §§ 187, 188, 193 BGB, the forward calculation, the end of the
  period 31.03. for the termination date 30.04. in case III ZR 172/04
  (statement of the court of appeal) and that § 193 BGB does not apply. A contract that fixes the
  deadline itself takes precedence; the supplier’s confirmation states the end
  of the contract (§ 41b Abs. 1 Satz 2 EnWG).
