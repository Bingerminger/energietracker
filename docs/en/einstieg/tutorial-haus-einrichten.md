# Step by step: an empty house with electricity, water and pellets

**English** · [Deutsch](../../einstieg/tutorial-haus-einrichten.md)

[← Getting started](erste-schritte.md) · [Compendium index](../README.md)

A detached house with **electricity, water and a pellet heating**, freshly installed, no data yet. At the end you see
your **consumption**, your **costs** and whether the advance payment is enough. Every step has the same name as in the
app. All figures here are invented.

> **Time:** about 15 minutes. **You need:** the readings of the electricity and water meters (read today and from the
> last bill), the size and fill level of your pellet store (an estimate is fine), the last pellet delivery with quantity
> and price, and your electricity contract (unit price, standing charge, advance payment).

---

## Goal

- **Three meters:** electricity, water and wood pellets with a tank, no others.
- **The “Getting started” list** on the overview guides you; at the top **“Setup 1 of 7”** keeps count.
- **After the second reading** the app shows the consumption, with the contract also costs and balance.

## Steps

### 1. Starting

Open the app after installing it ([Docker](../betrieb/docker.md), [Installation](../betrieb/installation.md)). The
assistant starts by itself. At the top the path bar shows its six stations, **Language → Home → Look → Data → Level →
Done**, with **“Step 1 of 6 · Language”**; the button names the next step. The whole map with every question and what
it does: [How to set up](so-richtest-du-ein.md).

- **“Back”** keeps your answers, **“Continue later”** keeps them on this device, **“Cancel”** saves nothing.

### 2. The assistant: six stations

1. **“Language”:** “Which language do you speak?” comes from your browser and usually fits. Next.
2. **“My home”:** “How do you live?” → **“Own house”**. Then “How do you heat, and what else do you have?”: electricity
   is already chosen. Tick **Water** and choose **Wood pellets** under “Heating”. Below, **“Tank: Wood pellets”**
   (optional) appears: enter the **tank capacity** (say 6000 kg) and today’s **initial stock** (say 2500 kg). If you
   do not know yet, leave both empty; the list reminds you later. If you know the stock on an earlier day (say after the
   last delivery), optionally enter it under **“Stock on an earlier day”** with its day: the tank then starts on that
   day, and you see consumption right away.

   ![“My home” with electricity, water and wood pellets with a tank](../../ui/screenshots/en/einrichtung-zaehler.png)

3. **“Look or set up”:** “How would you like to start?” → **“Set up my home”**.

   ![Station “Look or set up”: “How would you like to start?”](../../ui/screenshots/en/einrichtung.png)

4. **“Data”:** “Do you already have data?” → **“No”**. “How do new values come in?” → **“By hand”** (preselected).
5. **“Level”:** “Experienced” is suggested. For a start choose **“Beginner”**: the overview then answers three
   questions instead of showing every figure. You can switch at any time at the top next to day/night.
6. **“Done”:** “Ready to set up” says what will be created: “3 new meters: Electricity, Water, Wood pellets with
   tank”. Click **“Set up”**.

### 3. The “Getting started” list

The app shows the overview with the **“Getting started”** card, and the home status at the top says **“Setup 1 of 7”**. In the
**“Basics”** group:

| Item | Status |
|---|---|
| Utilities and meters | done |
| First reading: Electricity | **Next** |
| First reading: Water | open |
| Tank and first delivery: Wood pellets | open |
| Second reading | Cannot start yet (needs a first reading first) |
| Price or contract: Electricity | open |
| Price or contract: Water | open |

**A click on an item takes you right there.** The list ticks itself off as soon as the data is there.

### 4. First reading: electricity and water

Click **“First reading: Electricity”**. The **“Meter readings”** page lists electricity and water one below the other
(on the phone: **“Add”** at the bottom). Read both meters, enter the readings (say 12,480 kWh and 431 m³) and click
**“Save all”**. The date applies to all of them, at the top under “Reading date for all”. Below each meter there is the
optional **“Reading from your last bill”**: with the reading and the date of the bill you see your consumption right
away, and step 6 is done.

**Now:** “Setup 4 of 7”. “Second reading” is *waiting*: only time is missing, the item already counts. Pellets are not
on this page: they have no meter reading, but deliveries.

### 5. Tank and first delivery: wood pellets

Click **“Tank and first delivery: Wood pellets”**. The wood pellets page opens, the tank is already there. Click
**“+ Delivery”** and enter the last delivery: delivery date, quantity (say 3000 kg) and price per kg or the total. Save.

**Now:** “Setup 5 of 7”. From the initial stock and the deliveries the app keeps the tank ledger
([Understanding pellets](../verstehen/06-pellets.md)). A delivery counts towards consumption only if it is after the
tank’s start. If the tank starts today, the item is **waiting** for the next tank reading, at the earliest 14 days after
the start, and already counts. With the **“Stock on an earlier day”** from step 2 the tank starts earlier, the delivery
counts, and the item is done.

### 6. Second reading

Consumption comes from the **difference between two readings**. You do not have to wait for it: add the reading from
your last bill. On **“Meter readings”** choose **“Other date”** per row, enter the date and reading from the bill, save.

**Now:** “Setup 5 of 7”. The electricity page shows the first consumption, spread over the months between the two
readings.

### 7. Price or contract: electricity and water

Click **“Price or contract: Electricity”** and there **“+ New contract”**. Enter supplier and tariff, the contract
start, the **unit price** (ct/kWh), the **standing charge** and the monthly **advance payment**. Save. The same for
water with the price of your water supplier.

**Now the basics are in place:** the card on the overview disappears, the home status at the top says **“Set up”**. The help keeps the
list, with **“The basics are in place.”**

## Result

- **Three meters,** no others: electricity, water and wood pellets with a tank.
- **The overview answers:** “Will I get money back?” calculates with your advance payment, “More or less than last
  year?” appears once six months can be compared
  ([The overview for beginners](einrichtung.md#the-overview-for-beginners)).
- **The page of each utility** shows consumption, costs and balance; for pellets the stock in the tank.
- **“Ready for more?”** appears once on the overview: “Experienced” shows comparisons, checks and the billing year.
  The level only changes when you click.

## What next?

- **The “Experienced” group** in the same list, to expand: **“Location for weather and forecast”** (important with a
  pellet heating, the forecast uses the weather where you live), **“Billing year and advance payment”** and
  **“Reminders”** for the reading dates.
- **New readings** go in whenever you read the meters, most easily on the phone ([Use on your phone](handy.md)).
- **Set something up wrongly?** **“Set up again”** (at the bottom of the “Getting started” list or under Settings → For
  you) asks once more and only adds, and your values
  stay. Right from the start: [Start over](tutorial-neu-anfangen.md).

---

[← Getting started](erste-schritte.md) · [Compendium index](../README.md)
