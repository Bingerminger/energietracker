# UI reference — all views

**English** · [Deutsch](../../referenz/ansichten.md)

[← Compendium index](../README.md)

> **Real screenshots.** The following images are **actual screen captures** of the
> running app with the bundled [demo dataset](../../../demo-data/) (light theme; base
> set v1.9.2, sign-in, security card and the capture question v2.6.0, navigation
> v2.11.0, capture, settings and import preview v2.12.0, help and explanations
> v2.13.0, analysis v2.15.0, overview, gas, PV and temperatures v2.16.0; captured
> again with v3.9.0: overview, gas, settings, welcome and the new views). Since
> v2.14.0 the views show the
> English interface, since v3.7.0 with English dates (dd/mm/yyyy); a few older
> captures (sign-in, the capture question, the CSV import preview) are still
> German. How the images are made: [Screenshots](../entwicklung/screenshots.md).
> Older images predate the experience levels (v3.2.0): they show what the
> “Expert” level shows today, and they do not show the level switch yet. The
> v3.9.0 captures show the “Expert” level with the switch.

The app is a single-page application. **Since v3.12.0 the menu has two
groups:** Everyday for what you do regularly, and Setup for what you set once.
The menu is the same at every experience level.

| Area | Pages |
|---|---|
| **Everyday** | |
| Overview | answers, a tile per utility, figures, total energy; cards under Insights → Key figures, recommendations under To do |
| To do *(v3.12.0)* | Open (deadlines, recommendations, rights notices, mail, AI proposals) · Dates · History (with the AI's access) |
| Meter readings | all meters in one go |
| Inbox *(v3.7.0)* | File, read and take over supplier mail; key message per document (“What does this mean for you?”), review list; a file below every contract and meter — [guide](../anleitungen/posteingang.md) |
| Documents *(v3.15.0)* | All documents with readable names, search and filters; what each is linked to, rename, link, unlink — [guide](../anleitungen/posteingang.md#all-documents-v3150) |
| Consumption | one page per active utility, since v3.12.0 in views: Overview · Balance and contract · Months · Readings |
| Costs & contracts | Contracts & payments · Past contracts (v3.12.0) · Tariff switch · Check a bill · Tenancy (v3.1.0, only “in a rented home”) |
| Insights | Key figures (v3.12.0) · Analysis · Forecast · Flexibility (v3.3.0) · Annual report |
| **Setup** *(v3.12.0)* | |
| Household | Meters · People · Building · Utilities |
| Connections | Reading mail and photos · Home Assistant · Weather data · evcc · Calendar · AI assistants · Notifications · Keys · Home network security |
| Settings | Overview with search and “For you” · Region and language · Display and reminders · Data and backup · Access and security · Calculation · System |

The pages of an area appear as **tabs** above the view. Menu name and page title
match, and the browser tab names the view.
**Old addresses and bookmarks lead on,** also with `?field=`, for example `#/settings/integrations` to `#/connections` and `#/reminders` to `#/todo/dates`.
The sidebar shows only the *active* utilities
(Household → Utilities → Active utilities) and follows a change
immediately. Since v3.2.0 navigation and tabs leave out the pages that only a
higher experience level shows (below).

**Mac and iPad in landscape:** sidebar on the left once the window is at least
**900 px** wide (since v3.5.0; up to v3.4 from 801 px — the iPad in portrait got
it and left two thirds of the width to the content). The top bar holds **＋ Add**: meter readings,
delivery and tank reading for heating oil and pellets, reminder, since v3.7.0
filing supplier mail. Next to it the
appearance switch (system, light, dark), since v3.2.0 with the experience
level in front of it.

**Appearance (v3.4.0):** each click moves on — like the system → light → dark
→ like the system again. The icon shows what currently applies: a sun for light, a
moon for dark. While the app follows the system, the button also carries a small
**“A”** (automatic); in the evening it then switches along with the system.
After each click a short message says what applies now (“Automatic – follows
the system”, “Light”, “Dark”) — the step to “like the system” often changes
nothing visible. Up to v3.3 the icon showed the mode (a screen for “like the
system”).

**Experience level (v3.2.0):** in front of the light/dark button sits the
choice **“Experience level”** with **Beginner**, **Experienced** and
**Expert** — a menu on the Mac, the system’s wheel on the iPhone, where the
top bar shows only the level’s graphic (sprout, twig, tree). The level applies at once: sidebar, tabs and
the open view rebuild. It decides what the interface shows, not what the app
calculates — API, CSV export, backup and Home Assistant deliver the same at
every level. Hidden form fields stay in the form: a contract saved by a
beginner keeps its notice period. Without sign-in the level applies to the
installation (`ui_level`), with sign-in to the person signed in
([Users in the household](../anleitungen/benutzer.md)); the public demo keeps
it in the browser. An existing installation is on “Expert” after the update.

**Technology and connections (v3.15.0):** the level says how much energy
detail you see, not how technical you are. Home Assistant, AI assistants,
keys, evcc, home network security, access and system come with a separate
switch: **“Show technology and connections”** in Settings → Overview, card
“Experience level and setup”, and in the setup assistant at the “Level” step.
Like the level it applies to the person or the installation (`ui_tech`).
Without a choice of your own it follows the level: off for “Beginner”, on
from “Experienced”. Up to v3.14 Home Assistant and AI hung on “Experienced”,
the rest on “Expert”.

| From level | Pages | Parts of pages |
|---|---|---|
| Beginner | Overview (a view of its own, §1), To do with dates and history (v3.12.0), Meter readings, Inbox (v3.7.0), Documents (v3.15.0), Consumption per utility, Contracts & payments, Past contracts (v3.12.0), Forecast workshop (v3.6.0, since v3.15.0 in three stages and complete at every level), Flexibility (v3.6.0: result, action sentences, typical day), Annual report, Help; Household with all four pages (v3.12.0); Connections → Reading mail and photos, Calendar; Settings → Overview, Region and language, Display and reminders, Data and backup | since v3.7.0 in the contract dialog the notice period and, for district heating, capacity charge, metering charge and connected load |
| Experienced | Insights → Key figures (v3.12.0), Tariff switch, Check a bill, Tenancy, Analysis; Connections → Weather data | the overview with every key figure and, since v3.7.0, the “Explainers” section; in Flexibility (v3.6.0) the week, the best time windows, “Using solar power at home” and “Your lever”; under Tariff switch since v3.15.0 the card “Is a dynamic tariff worth it?”; in the consumption view the CO₂ tile, “Measured”/“Weather-adjusted”, the monthly table, the PV energy flow, “Check a bill”, since v3.7.0 charging record, heat pump and the PV battery and payback; in the contract dialog price guarantee, how cancellation takes effect, minimum term, “Renews unless cancelled”, bonuses and special payments; in the meter dialog since v3.7.0 PV system and the heat pump’s electricity meter; in the tenancy since v3.7.0 “Sharing CO₂ costs”; in the settings Display, Reminders, Own reference values, Water reference values, Physical constants, Energy sources (delivery) and since v3.7.0 Photovoltaics |
| Expert | Settings → Calculation | in Flexibility the check per meter, battery, module 3 and the quarter-hour series (up to v3.5.0 the whole page was reserved for experts); in the consumption view hot-water heat and CO₂ price in the fuel; in the analysis the baseline date and “Effect of the measure”; in the forecast in detail the model and the CO₂ price scenario, in the workshop the view “Expert” preselected (since v3.15.0, switchable at every level); under Tariff switch “Wholesale electricity prices” (the tick “Dynamic tariff” and the card “Is a dynamic tariff worth it?” from “Experienced” since v3.15.0); in the contract list the counts per contract (v3.4.0); in the contract dialog the key figures of district heating, the reduced grid fee (§ 14a), the time-variable grid fee (§ 14a module 3, v3.3.0), the energy price per meter of a group, credit notes from the direct marketer and “Import monthly prices”; in the meter dialog group, baseline dates and “Import time series”; in the settings CO₂ emission factors |
| Technology and connections | Settings → Access and security, System; Connections → Home Assistant, AI assistants, Keys, evcc, Home network security | at the wallbox “Charging sessions from evcc” (§3); in the meter dialog “Note when the reading stands still”; under Data and backup the attachments (storage limit) |

Every feature on its own, ordered by task and checked against the code:
[What can I do at each level?](stufen.md)

An area shows as tabs only the pages of its level, none if just one is left;
“Insights” in the sidebar takes beginners to the forecast workshop since v3.6.0, next to the annual report. A link, a
bookmark or an old address still opens a hidden page. A notice then sits on
top: “This page belongs to the “Experienced” level. It is open anyway.” with
**“Switch to “Experienced””** and ✕ — for example when a beginner follows a
recommendation to “Tariff switch”. A page of the technology opens the same way
while the switch is off, with “This page belongs to “Technology and
connections”. It is open anyway.” and **“Show technology and connections”**
(v3.15.0). Details:
[Setup and experience levels](../einstieg/einrichtung.md#3-experience-levels).

![Navigation on the Mac](../../ui/screenshots/en/navigation-mac.png)

**iPhone and iPad in portrait (below 900 px):** a tab bar at the bottom, in thumb reach: Overview, To do,
**＋ Add**, Usage, More (since v3.12.0; Costs is under “More”).

- "More" opens the sidebar as a menu.
- **Tablet (v3.5.0):** what counts is the width of the window, not the device.
  An iPad in portrait (744–834 px) shows the tab bar, in landscape (from
  1024 px) the sidebar; in Split View the width of the app decides. Rotating
  switches the navigation without a reload: an open menu closes, and focus in
  the sidebar stays there, or moves to “More” when the sidebar becomes a drawer.
- The utilities appear as tabs on their page.
- Dialogs slide up as a sheet; header and footer stay in place.
- The back gesture closes a dialog instead of leaving the page.
- Touch targets are at least 44 px, inputs 16 px, so Safari no longer zooms
  on every focus.
- As a home-screen app the page extends under the clock and home indicator.

<p><img src="../../ui/screenshots/en/navigation-iphone.png" alt="Overview with tab bar on the iPhone" width="260"> <img src="../../ui/screenshots/en/erfassen-iphone.png" alt="Add sheet on the iPhone" width="260"> <img src="../../ui/screenshots/en/mehr-iphone.png" alt="“More” on the iPhone, footer with version, help, star, heart at the bottom" width="260"></p>

**Sidebar footer (v3.12.0):** `Version · Help · Star · Heart`. The **star** leads to the project page on
GitHub, the **heart** to supporting the project via Buy Me a Coffee; both are our own graphics, open a new
tab and name the service on hover and for screen readers. Since v3.14.0 the star also says what it is for:
“Support on GitHub: a star helps others find Energietracker”. Neither link passes on where you came from. On
the iPhone the footer sits at the bottom under “More”. **Logo and name at the top left lead to the overview.**

**Explanations on tap (v2.13.0):** technical terms carry an **ⓘ** — heating
degree days, R², moving average, balance, baseline date, break-even, notice deadline
and more. Tapping or clicking opens the explanation: on the Mac as a bubble
below the term, on the iPhone as a sheet above the tab bar. "All terms" leads
to the help (§15); Escape or a tap elsewhere closes it. Up to
v2.12 these explanations lived in tooltips, which the iPhone does not have.
Where an explanation belongs to a single row — why a reading carries "CHECK",
what "FULL" means on a delivery — the ⓘ next to it opens exactly that one.
Since v3.1.0 the explanation of a billing term also gives its wording on the
bill of the configured country, such as "On your bill (Austria):
“Teilbetrag”" for the advance payment
([country profiles §8](../verstehen/14-laenderprofile.md#8-what-your-bill-calls-it)).

<p><img src="../../ui/screenshots/en/erklaerung-mac.png" alt="Explanation of the billing year on the Mac" width="420"> <img src="../../ui/screenshots/en/erklaerung-iphone.png" alt="The same explanation as a sheet on the iPhone" width="260"></p>

The **help** sits in the footer of the sidebar, on the iPhone under "More".

**Charts (v2.15.0)** follow the same rules everywhere:

- **Partial months** — the first month after installation, the current one, a
  month up to the last reading — appear pale (bars) or as a hollow point at the
  end of a dashed line. The tooltip names the recorded days ("Partial month: 14
  of 31 days recorded"), tables show "14 / 31". Trends and the seasonal profile
  leave them out.
- **Trends** compare the same full months a year earlier. The banner of a
  heating utility is weather-adjusted by the heating model when every month
  involved has a value; the cards on the overview compare measured values. Up to
  v2.14 the last three stood against the three before — heating season against
  summer.
- **Colours** are those of the utility, darkened in the light theme (at least
  3:1 on the card); open charts recolour at once when you switch.
- **Data as a table:** below every chart without a table of its own the numbers
  can be expanded. Screen readers hear a short description with period, total
  and the highest and lowest month.
- **Year and meter in the address:** `#/utility/gas?year=2025` (with several
  meters `&meter=…`) opens exactly that selection — to share, as a bookmark,
  after reloading. Each utility remembers its year.

---

## 1. Overview (dashboard)

**Since v3.12.0:** three answers for every level (to-do excerpt, money back, more or less), from Experienced a tile per
utility in a fixed grid, then figures, “What if” and total energy. The efficiency, comparison, tank, electricity balance and
explainer cards are under **Analysis › Key figures** (`#/figures`), recommendations and the assignee filter under **To do**. A utility shows
views (`?view=balance`, `months`, `readings`), Costs & contracts has **Past contracts** (`#/contracts/past`). Images and details below follow in a later step.
*(v3.14.0)* If the Heat utility only measures the heat of the heat pump (a meter with the role heat pump output, not in
the utility’s total because the same energy is in the heat pump’s electricity), its tile shows **“Heat measured”** with
the twelve months of that meter and the sentence “not a consumption of its own: the heat comes from the heat pump’s
electricity”, and under cost “included in the heat pump’s electricity”; until then it said “0 kWh, no contract on file”.

The entry point. 12-month figures per utility (since v3.6.0 in **billing
years**: for each utility with bill check the current billing period with its
own settlement date, named and with the advance payments so far, without
sub-meters — switch above the cards, see the consumption view; a card’s
expandable **meter groups** then show the same period, or, if a group has bills
of its own, its latest one with its name), efficiency class **per heat
source**, tank levels (oil/pellets), **electricity balance & self-sufficiency** for
PV, the combined consumption history (as many months as set under *Months on
dashboard* in the settings, since v2.9.0) and due appointments. Since v2.10.0 the
**certificate-style figure** appears below the efficiency (with several heat
sources one for all of them together, ⓘ with the reference area and the
months); an incomplete year gets no class but a note instead. Since v3.5.0
the ⓘ also names the basis (net or gross calorific value) and the months the
procedure in force requires; up to 31 Dec 2026 a line below says what the new
procedure changes from 2027 and which figure it would give
([Fundamentals §7](../verstehen/00-overview.md#7-efficiency-class)). If the heat
pump sits at the front of a cascade with a feed-in register on Z2, the card
says since v3.10.0 “Heat pump: grid electricity only …”: efficiency does not
count the solar power used directly, the seasonal performance factor and the
energy flow do. The PV card
additionally shows the **self-consumption savings** and, as long as fewer than
twelve months have data from all three meters, over how many months the rates
are calculated. Since
v2.7.0 the efficiency class appears only in countries with a scale (Germany);
elsewhere the card shows kWh/m²·yr and gives the reason ([country profiles](../verstehen/14-laenderprofile.md)).
Since v2.11.0 a due reminder reads "overdue by 65 days" instead of "now". The
header action "Temperatures" is gone; "Add" sits globally in the top bar or
the tab bar.

**Billing year in the overview (v3.10.0, GitHub #36):** In billing years the
tiles read “Consumption (billing year so far)” and “Cost (billing year so
far)”. They count from the start of the current period up to the last
reading. If the period shown is calculated to its end (the new billing year
has no reading yet), they read “(billing year)”. The arrow next to them
compares with the same span of the period before: the same number of days
from its start, so from the start of the billing year to the last reading
against the same days one billing year earlier. Compared with the whole
previous year, every tile would show a big minus after two months. The
tooltip names both spans with dates; a period calculated to its end faces the
whole period before. Sometimes the comparison with the period before would
not be fair: there is no whole period before, a period before starts more
than 31 days away from “one year earlier” (for example after a change of
supplier in the middle of the year, its days would fall in another season),
or it is shorter than the span. Then the arrow compares the same calendar days
a year earlier: the same span, shifted by one year, whatever period and
supplier it falls in. The tooltip then says “compared with the same calendar
days a year earlier” and names both spans. A 29 February becomes 28 February;
a span across 29 February is therefore one day shorter a year earlier. There
is no arrow with fewer than 14 days since the start, and when the data only
start after the first of these calendar days (no data in the previous year,
no comparison). The arrow compares costs without the bonus, as the
tile shows them; if a working price is missing in either span, the amount gets
no arrow. The server calculates the spans (`prev_same_span` in
[`…/billing-periods`](api.md#billing-periods-v360)). Up to v3.9 the tiles said
“last 12 months”, and there was no arrow in billing years.

![Overview in billing years: per utility “Consumption so far” and “Cost so far” with a trend arrow against the year before, below the advance payments so far](../../ui/screenshots/en/uebersicht-abrechnungsjahr.png)

**Changed a lot: check the reading (v3.10.0):** If it is more than double or
less than half of the comparison period, the tile shows “Check the reading”
instead of a percentage, a link to the utility with its readings; the
beginner overview does the same. This applies in calendar and billing years.
A household rarely changes that much from one year to the next, whereas a
wrong digit in a meter reading quickly gives “▲ 1,382 %”. It is the same limit
as the second stage of “Check the reading” under “To do”. If consumption
really is that different (heat pump, electric car, moving out), a
[baseline date](../verstehen/00-overview.md#effect-of-a-measure-baseline-date) helps.

**Switching without a jump (v3.10.0, GitHub #36):** The switch *Calendar year
· Billing year* and the level choice at the top right redraw the page in
place. The current content stays until the new one is ready, without
“Loading …”, and the page stays where it was, also further down at
electricity or water. The charts stay until then too, and the overview only
swaps once its parts loaded afterwards (charts, “Your lever”) are there.
Focus stays on the switch. This applies in the overview, the consumption view
and the analysis; the analysis keeps the selected utility and meter. Up to
v3.9 the switch drew the page as if opening a new one and jumped to the top,
and the analysis started again with the first utility.

**"To do" (v2.12.0)** sits at the top: overdue and due reminders, meters whose
last reading is older than set under Settings → Display and reminders → *Warn after*, notice
deadlines and tanks — each with a button that goes there. With up to two due
meters the entry jumps straight to that meter's card in the capture view; more
are combined into one line ("7 meters are waiting for a reading"). Each line
is tappable as a whole, on the iPhone with "›" instead of a button. The reminder card further
down and the "Active meters" tile per utility are gone; key-figure tiles no
longer lift on hover, because they are not clickable. Since v3.1.0 the entries
come from the agenda (`GET /api/agenda`, every event with `due_now`) — the same
source as the calendar subscription (§9) and the sensors for Home Assistant.
The rules are the same as before; up to v3.0 the browser assembled the list
itself.

**Ticking off (v3.4.0):** to the right of a row that can be done by hand
(reminder, cancellation deadline, contract end, price increase, plan a
delivery, objection and CO₂ deadlines) there is a tick **✓** — a button of its
own, not part of the link. It opens the dialog **“Mark as done”** with “Done
on” (today, can be backdated), note and receipt, for a cancellation deadline
also “Cancelled: the contract does not renew”. The row then disappears; the
message at the bottom offers “Undo”. “Read the meter” has no tick — a reading
clears it. New under “To do” are price increases and the objection and CO₂
deadlines as soon as they are due; a follow-on contract with a gap is named in
the second line. The beginner overview has the tick as well.
[Ticking off notices](../anleitungen/hinweise-erledigen.md).

**Adjust the heating limit (v3.9.0, GitHub #38):** If a meter’s heating model
fits much better with a different heating limit, “To do” shows “Adjust the
heating limit: with X °C the heating model fits much better”. Below it, before
and after: how far a month typically deviates from the expectation and which
summer base load the model assumes, plus the expected balance and the advance
payment suggestion of the current contract today and with the new limit.
**“Apply (this meter only)”** sets the limit on the meter (on the group for a
group contract); the message afterwards offers “Undo”. **“Not now”** hides the
entry until a new month is measured or the suggestion changes. The same note
with the same button appears on the balance card, in the forecast and in the
workshop when their estimate is uncertain because the heating model fits poorly.
Both buttons exist at every level; the analysis with the whole grid stays from
Experienced. In the beginner overview the entry is short: “Estimate more
accurately: …”, below it “Your home only heats below about … °C outside, and with
this value the app estimates your usage more accurately.”, the balance on the
settlement date and the suitable advance payment with the new limit, the same two
buttons and **“More about this”** for the technical lines.

**Check a reading (v3.9.0):** If a reading between two correct ones is too low
or too high, “To do” shows “check the reading of …” (for several readings in a
row “check the readings from … to …”). Below it one line each for the interval
before and after (“Before (… to …): … measured, about … expected.”) and the
guess, such as “This reading is probably about 250 m³ too low.” Three buttons:
**“Reading is correct”**, **“Only for the bill”** and **“Correct it”** (opens the
edit dialog of the reading with the value that would fit). If consumption
before and after does not add up at all, the entry says “Consumption before and
after … does not add up”, with the same buttons and no suggested value. Notes on
the readings get a line of their own (“Notes: … ‘…’”). After “Only for the bill” no new
entries appear that would only exist because of that decision. The same reading on
the same day twice gives “Reading of … entered twice” with **“Delete one”**, before
“check”; “Reading is correct” and “Only for the bill” apply to both identical
readings. If consumption stayed on a different level for a year or
more, the entry suggests a baseline date: **“Set baseline date here”** (a
dialog with the day filled in) or **“Not now”**. All with “Undo” and at every
level ([Ticking off notices §11](../anleitungen/hinweise-erledigen.md#11-check-a-reading-v390),
[basics](../verstehen/00-overview.md#check-a-reading-since-v390)).

!["To do" with "Adjust the heating limit" and "Check the reading of …" (one reading of the sample data deliberately too low)](../../ui/screenshots/en/ablesung-pruefen.png)

**Without data (v2.13.0, rewritten in v3.14.0)** a welcome replaces the empty
tiles: what the Energietracker does, the **“Getting started”** list with its
groups and the **“Next: …”** button to the next item, for administrators also
**“View a sample household”** (the choice of six sample households; your data
stays untouched, “Leave” takes you back). With data the list sits as the
“Getting started” card at the top of the overview until the basics are in
place, with **“Hide”** per device
([The “Getting started” list](../einstieg/erste-schritte.md#3-the-getting-started-list)).
Since v3.9.0 a small drawing (house, meters, sheet) stands to the right of the
welcome, from a window width of 1200 px.

![Welcome without data](../../ui/screenshots/en/willkommen.png)

**Period per card (v2.15.0):** every card names its window ("Period:
Apr 2025 – Mar 2026 · Mar 2026: 14 of 31 days") — the utilities end in
different months. The arrow compares the same full months a year earlier; up to
v2.14 the twelve months before, with half a month against a whole one.

**Small multiples (v2.16.0):** every card shows its own history over the card's
window, the same months a year earlier as a dotted line. The shared history below
is called "Total energy" and only stacks what adds up: consumption in kWh; water
and PV are in their cards. Up to v2.15 heating utilities and electricity shared a
line axis on which electricity lay flat at the bottom. The values can be expanded
as a table below.

**PV on the overview (v2.13.0):** the feed-in shows "Feed-in" and
"Remuneration", the generation "Generation" without a cost tile. For both,
more is good: the upward arrow is green. The combined chart now shows only
what is drawn from the grid — up to v2.12 it also stacked the PV kilowatt-hours
as if they were consumption.

**Benchmark (v3.1.0, a traffic light since v3.6.0):** the card
**“Benchmark {year}”** (previous year, calendar year) sets the annual
consumption against a comparison, each line with a traffic light, a word and
one sentence:

| Line | compared with | Traffic light |
|---|---|---|
| Household electricity | your reference value (Household → Building → Own reference values) | **Good** at or below it · **Above** up to 10 % above · **Well above** more |
| per heating type, kWh/m² | your heating reference value | as for electricity |
| Water, litres per person per day | the benchmark under Water (default 122 L, BDEW) and the people in the household | by the bands of the water saving index (default: Good up to 100, yellow only from 5 points above, Well above from 150) |

For example “**Above** Household electricity: 3,650 kWh, 7% above your
reference value (3,400 kWh).” There is a traffic light only for full years;
before that the value stands without a colour, with the note that the year
does not yet have every month. Below, where it applies: that with PV, a heat
pump or a wallbox the general electricity benchmark does not fit (heat pump
and wallbox are already excluded), and the source of the reference values.

If something is missing, the card invites you with **exactly one link** that
leads straight to the field (the settings page opens with the field focused):
“Enter reference values”, “Enter living area” (no kWh/m² without an area) or
“Enter number of people”. **Default values do not count** (since v3.6.0):
the living area (default 100 m²) and the people in the household (default 2)
only benchmark once someone has entered them — even the same value as the
default. Until then heating or water get no traffic light but the invitation.
Anyone who has already saved the values (or loaded a sample household or a
backup with them) keeps their traffic light. Efficiency class, CO₂ stage and
water saving index keep calculating with the default until then; the efficiency
card then says **“Assumed living area 100 m² – please enter it”** with the link
“Enter living area”, and the efficiency page of the annual report (PDF and print
view) adds a sentence. With neither a line nor a missing detail — for
example without consumption in the previous year — the card is left out. The
links to the start pages of Stromspiegel and Heizspiegel (up to v3.5) are
gone: they led out of the app without leading back to where the value goes.

![Overview](../../ui/screenshots/en/dashboard.png)

![Insights → Key figures: the cards of the former overview in a fixed grid](../../ui/screenshots/en/kennzahlen.png)

**Your lever (v3.6.0):** if there are measured quarter hours for the previous
year (electricity, or generation and feed-in) and a lever of €1 or more, the
tile **“Your lever {year}”** sits among the others: in large the same number
as the result card of the [Flexibility](#valuing-flexibility-v330-under-insights)
page — what you can save a year on your tariff, incl. VAT (if there is no lever
there, what a dynamic tariff would bring, and it says so) —, small below it
“With a dynamic tariff up to …”, plus one action sentence for the current
season (on your tariff first) and the button **“Flexibility”**. The server
calculates the number with a lean request (`GET /api/flexibility?summary=1`);
the overview does not wait for it, the tile appears as soon as it arrives. No
data, no tile. The beginners’ overview shows it as well.

**Overview for beginners (v3.2.0):** at the “Beginner” level, as soon as there
is consumption data, the overview shows three answers instead of every key
figure. Readings go through **“Add”** at the top or in the tab bar; a reading that is due stands under “To do”. Without data, every level
shows the welcome.

- **“Will I get money back?”** — per meter with a running contract (without
  sub-meters and PV) “about … back” in green, “about … additional payment” in
  red or “about even” (below €1), plus “bill on …”. Without a contract: “No
  contract with advance payments yet.” with the link “Add contract”.
  *(v3.9.0)* A group contract appears once with the group’s name, for example
  “Electricity (Heat pump (HT/NT))”, even when its meters are sub-meters.
  *(v3.13.0)* If the contract has no unit price, it says “Price missing” with the link
  “Enter the unit price in the contract” instead of an amount “back”; so does the tile of
  the utility.
- **“More or less than last year?”** — per utility the last twelve months
  against the same months a year earlier, from six comparable months on: “…
  more than last year”, “… less than last year” or, below 2 %, “about the
  same as last year” — green when it is good (for PV, more), otherwise red.
  Without a previous year: “No previous year to compare yet.” With a previous
  year but too few measured months *(v3.9.0)*: “Too few measured months to
  compare. Interpolated and partial months do not count.”
- **“Does the prepayment cover it?”** — only “in a rented home” with a
  running tenancy: “Yes, probably about … back.” or “Tight: probably about …
  additional payment.”, then with “Suitable prepayment: … a month.”
- **“Has the plug-in solar paid for itself?”** *(v3.15.0)* — only with a PV
  generation meter ticked “plug-in solar” and no feed-in meter, at every level:
  “… saved since commissioning” and “Paid back since …” or “Paid back probably
  by …”, below it “Self-consumption assumed at …%”. Without a purchase price,
  the saving of the year and **“Enter the purchase price”** (opens the meter
  dialog); without a share, the sentence “For the saving, … is missing” with
  **“Assume self-consumption”**; only admins see the links. “Saving per month”
  leads to the PV generation view. The same figures as there
  (`GET /api/pv-summary`, part of the combined request). *(v3.15.0)* The same figure is the
  second value of the “PV generation” tile ([PV §plug-in solar](../verstehen/12-pv.md)).
- **“What needs doing?”** — the first four entries from “To do”, each with
  “›”; otherwise “Nothing right now. Good.”

Below, the explainer “Where does my money go?” explains the contract with the
highest advance payment. The figures are the same as at the other levels
(`GET /api/summary`, contract status).

**Suggestion to move up (v3.2.0):** if the household needs more than the
level shows, the top of the overview reads “Your household has more than this
level shows — “…” shows it.” with the reason in small print. For beginners
that is, since v3.7.0, a PV system or a meter with the role battery, heat pump
or wallbox, plus sub-meters, values from Home Assistant (a meter with an
alias) and several meters for one utility — suggestion “Experienced”; for the
experienced level, since v3.7.0, quarter-hour values — suggestion “Expert”.
**“Switch to “…””** moves up with one click. Since v3.7.0 each reason appears
at most once per device and level, **“Don’t ask again”** closes it at once.
The suggestion blocks nothing
([What can I do at each level?](stufen.md#3-the-app-suggests)).

**Explainers (v3.2.0, since v3.7.0 from the Experienced level, up to v3.6 Expert):** between “To do” with the efficiency,
tank, electricity-balance and recommendation cards and the cards of the
utilities sits the section **“Explainers”**: “Where
does my money go?” and “Contract at a glance” for the contract with the
highest advance payment, “Energy flow in the house” for the previous year
(otherwise the last year with PV data) and “Colder, or used more?” for the
first heating meter. Each picture appears only with its data; if all of them
lack it, the section is left out.

The four explainers are explanatory graphics with your own figures — each
answers one question instead of showing a series:

| Explainer | What it shows | Empty when … |
|---|---|---|
| **“Where does my money go?”** | two bars up to the end of the billing period: “Advance payments” against “Cost”, the cost split into “Consumption”, “Standing charge” (less bonuses) and “still estimated”; the gap as credit or additional payment. Text: “By the bill on … you pay … in advance payments; consumption and standing charge will probably cost …. That makes about … credit.” *(v3.14.0)* Like the balance card: with days without a unit price the result is provisional (“That makes ≈ … (provisional).”, without credit or additional payment, without a range and without a gap in the picture), plus “Price missing for n days”; with no unit price at all the cost says “Price missing”, and the picture names no amount for cost and result | there is no running contract with a balance path |
| **“Energy flow in the house”** | Solar, Grid, Battery, House and up to three consumers (Heat pump, Wallbox, Other) with the flows between them, for a year or a month — details below. Text: “{period}: the solar system delivered …, of which … went to the grid. The house needed …; … of it came from the grid. Self-sufficiency: ….”, with a battery also “The battery took in … and gave back ….” | the year has no generation |
| **“Colder, or used more?”** | “Consumption” and “Heating degree days”, each “the same months a year earlier” against “recently” with the change in %, below it the badge “weather-adjusted …”. The text says “you really used less”, “you really used more — not just the weather” or “about the same — the difference is the weather” (threshold ±2 %) | fewer than six whole months with a weather-adjusted value (`heat_adjusted`) from the last twelve have a previous year |
| **“Contract at a glance”** | a timeline with “Start”, “today” and, depending on the contract, “Cancel by” or “Deadline missed”, “End” or “Earliest end”, “Term ended”, “Minimum term ends”, “Price guaranteed until” (as a band on the axis), “Price increase” and “Next contract” — details below | the contract has no start |

For money and weather, labels and amounts sit above the bars; the bars leave
room on the right for the percentage, and the legend wraps instead of running
into the next item (v3.4.0).

**Energy flow in the house (v3.4.0, F1026).** Solar sits at the top, the grid
on the left, the battery on the right, the house at the bottom in the middle;
below it the consumers “Heat pump” and “Wallbox” (electricity meters with that
role) and “Other” as the remainder. No flow crosses another and no number sits
on a line: the amounts are inside the nodes — generation in Solar, consumption
in House, ↓ drawn and ↑ fed in at the grid, ↓ charged and ↑ discharged at the
battery. All nodes use the same unit (kWh, from 100,000 kWh in MWh). The width
of a flow follows the amount; the dots on it move at the same speed and their
density follows the amount — so a longer line does not suggest a larger
amount. The rings around the nodes show shares: at Solar, where the generation
went; at House, where the power came from (the grid share is exactly
1 − self-sufficiency); at Battery, what came back and what was lost; at Grid,
drawn against fed in.

- **Year or month.** Above the picture, **“Year”** and **“Month”** switch the
  period, the arrows ‹ › step back or forward. Within a year, values, bands and
  rings glide to the new period in place. A year with fewer than twelve months
  with all three meters is called, for example, “2023 (7 months)” — only those
  months count, as for the key figure.
- **Day (v3.5.0, F1027).** If there are values per quarter hour (imported from
  a portal or from Home Assistant with a timestamp,
  [Valuing flexibility](../anleitungen/flexibilitaet.md)), **“Day”** appears as
  a third level — otherwise it does not. Below it you choose **“One day”**
  (month and day; only days with data are offered, days with gaps read “… (with
  gaps)”; the default is the last complete day) or **“Typical day”** (ⓘ: per
  quarter hour the average over all days of the month with data — the pattern,
  say when the midday sun charges the battery; the default is the latest month).
  The picture plays the day in about 15 seconds: the nodes show the **power** of
  the quarter hour in kW (kWh × 4), the buttons below what has **built up**
  since midnight (“Running total up to 13:15:”), calculated like a month. The
  bands are measured against the strongest flow of the day — thin at night,
  wide at noon. **“Play”** (a triangle) plays, **“Pause”** (two bars) pauses, the **slider** picks the time (screen
  readers hear “13:15”); Space plays or pauses, the arrow keys move one quarter
  hour, Page Up/Down one hour, Home/End to the start and end. Below the slider
  the **wholesale price** of the quarter hour runs along as a small line with a
  cursor (if loaded), and red marks show missing quarter hours — a gap shows as
  “–” in the picture, never as 0. On the day the clocks change the film has 92
  or 100 quarter hours; the repeated hour in October reads “02:15 (after the
  clocks go back)”. Nodes without data are left out; which meters count and how
  gaps arise: [API](api.md#day-film-energy-flow-per-quarter-hour-v350). With
  “Reduce motion” there is no playback and no moving dots, only the slider
  (starting at 12:00).
- **Highlight.** The buttons below the picture (“Solar: …, … used yourself”,
  “House: …, … self-sufficient”, “Battery: … charged, … discharged”, “Grid: …
  drawn, … fed in”) highlight the flows of their node; the line below names
  them. Tapping the node in the picture does the same, tapping again clears it.
- **Calculated.** The meters do not measure whether the battery was charged
  from solar or from the grid. Solar → Battery and Grid → Battery are therefore
  calculated from the monthly totals and drawn dashed; the note “Dashed:
  calculated from monthly totals, not measured.” says so.
- **Grid charging.** If the battery took in more than the solar surplus, a flat
  arc Grid → Battery appears; where it crosses the solar line it passes over it
  as a bridge. The text explains it: this power counts as grid power.
- **Motion.** The nodes pop up one after another, the flows draw themselves,
  the rings turn in and the numbers count up; then the dots start moving. With
  “Reduce motion” the final picture appears at once, arrows show the direction
  and nothing moves.

The calculation is the same as for the key figure “self-sufficiency”
([Photovoltaics](../verstehen/12-pv.md#4-self-consumption--self-sufficiency-rate)).

**Contract at a glance (v3.4.0, F1026).** The axis shows a window around
today: a good year back and a good two years ahead. Whatever lies before or
after sits dashed at the edge, with its date. Labels are spread over levels
above and below the axis by proximity and are left- or right-aligned at the
edges. “today” is the local date.

| Contract | Marks | Text |
|---|---|---|
| fixed term with notice period | “Cancel by”, “End” | “To switch, cancel by …; it then ends on ….” |
| deadline missed | “Deadline missed”, “End” | “The deadline to cancel passed on …; without cancellation it runs on after ….” |
| does not renew | “End” | “… it ends on … without you having to cancel.” |
| renewed (term over) | “Term ended” | “Its term ended on …; since then it has been running on until you cancel. The notice period is set out in the contract.” *(v3.11.0; up to v3.10 “can be cancelled at any time” with an earliest end)* |
| district heating, renewed *(v3.11.0)* | “Term ended”, “Cancel by”, “End” | “… a district heating contract is extended by five years each time (§ 32 AVBFernwärmeV); unless your contract says otherwise, it runs until …, and the written cancellation must reach the supplier by ….” |
| open-ended with notice | “Earliest end”, “cancel any time” | “… You can cancel at any time — cancelled today, it ends on … at the earliest.” |
| open-ended with minimum term | “Earliest end” (end of the minimum term) | “… with a minimum term: cancelled today, it ends on … at the earliest.” |
| open-ended without notice | — | “… No notice period has been entered.” |

“Earliest end” is the day before the earliest switch (`switch_date − 1`). In
addition, where entered: “Minimum term ends”, the price guarantee as a green
band up to “Price guaranteed until”, the next “Price increase” and — as soon as
`contract-status` reports it — the “Next contract” with its own stretch; a gap
before it starts is dashed red and stated in the text (“In between there are
… days without a contract.”).

Bars grow and flows run as soon as a picture comes into view. With “Reduce
motion” on the device the finished picture appears at once, and so it does
when printing. The graphic is hidden from screen readers; its message is the
text below it, for the energy flow also the list of flows. The pictures are
SVG with CSS animation (dots: SMIL), without a library, with vector symbols
instead of emoji, and follow light/dark; the colours come from the utilities.
Where else they appear: in every consumption view (§3) and on the overview for
beginners ([Explainers](../einstieg/einrichtung.md#4-explainers)).

---

## 2. Meter-reading capture (F1004)

The central, mobile-friendly input mask: all active cumulative meters
(gas/electricity/water/district heating/PV, since v3.1.0 heat) each with the last reading for
orientation — ideal for the monthly reading on the phone.

**Since v2.6.0 with plausibility checks:** while typing, a note appears when the
new reading would mean an unusual daily consumption (more than three times the
usual one), is lower than the last one, lies in the future or when there is
already a reading for that day. On save the app asks per conspicuous card (title:
utility · meter); "Replace" updates the existing reading instead of creating a
second one. Whoever declines keeps the input; the card shows "Not saved – please
check". Details: [Meter readings → plausibility](../verstehen/11-zaehlerstaende.md).
*(v3.13.0)* For gas, district heating, heat and heat pump the jump is measured by the weather: the expected
amount follows the temperatures since the previous reading, and the start of the heating season no longer
counts as a typo ([By the weather](../verstehen/11-zaehlerstaende.md#by-the-weather-v3130)).

**Since v2.12.0:**

- The date at the top applies to all cards; per card it is collapsed ("Other
  date"). A card with a date of its own keeps it when the top date changes.
- No example value in the field any more — "e.g. 1,395" looked like a
  pre-filled reading. The last reading sits above it.
- The keyboard shows "Next": Enter jumps to the next meter field, from the last
  one to "Save all". On the iPhone the reading can also come from the camera:
  tap the field → "Scan Text" (Live Text; the field is a text field with a
  decimal keyboard for this).
- An error appears below the field instead of only in the title of the ✗.
- After saving, the message names what changed ("Gas +5.4 m³") and offers
  **"Undo"** for ten seconds — it deletes the readings just created.
- **Direct link per meter:** `#/zaehlerstaende?meter=<id>` opens the capture
  view with that meter's card in focus — for a home-screen bookmark, a shortcut
  or "To do".

**Since v3.1.0:**

- **“Photo”** on every card takes a picture of the register along as a
  receipt; on a phone the camera opens. The card shows a thumbnail with
  “Remove photo”. The picture is scaled down in the browser to at most 1600
  pixels and re-encoded as JPEG (without EXIF and GPS data) and saved with the
  reading.
- **Text recognition:** if a service is set up under Connections → Reading mail and photos,
  “Photo” uploads the picture right away and first shows “Recognising
  text…”, then “Recognised: 12,345.6” with **“Use”** — that puts the value into
  the field; saving works as usual with “Save all”. If the service recognises
  nothing, it says “No meter reading recognised. Please enter it by hand.”
  ([Text recognition in the home network](../anleitungen/texterkennung.md)).
- **Without a connection:** a card whose saving fails for lack of a connection
  shows “Waiting for a connection” with an hourglass; the reading sits in the browser's queue.
  At the top the card **“Not saved yet”** appears with every waiting reading
  (meter · value · date, a camera when there is a photo), “Discard” and **“Send now”**. The
  number of waiting readings also shows on the “Meter readings” menu item and
  on the ＋ in the tab bar.
- **Conflict:** if, when sending later, there is already a different reading on
  the same day, the entry asks “There is already a reading on … (…) – replace
  it or keep the existing one?” with **“Replace”** and **“Keep existing”**. If
  the server rejects a reading, “Not saved: reason” appears with **“Edit”**
  (values and photo back into the card) and **“Discard”**. Details:
  [Use on your phone](../einstieg/handy.md#the-not-saved-yet-queue).
- **Meters with “consumption per period”:** instead of date and reading the
  card shows “Month” and “Consumption (kWh)” or the utility's unit, above it
  “Last period:” with the period and its value. The month after the last
  period is pre-filled, without a period the previous month. Expandable
  **“Comparison values from the consumption information”** with previous month,
  same month last year and average user — as the monthly consumption
  information from the metering service states them. “estimated” and the note
  work as for readings; “Save all” creates a period covering the whole month,
  and the offline queue applies here too. For gas the card enters kWh; m³ go
  through the consumption view. Background: [Heat](../verstehen/15-waerme.md).

**Reported to the supplier (v3.11.0):** one switch per meter, “reported to the
supplier”. When on, the reading carries the day of capture as “reported on”,
through the offline queue too. This makes the note “Estimate despite your own
reading” firmer
([Your rights as a customer](../verstehen/17-rechte.md#5-estimate-despite-your-own-reading)).

![Meter readings](../../ui/screenshots/en/zaehlerstaende.png)

![Question about an unusual jump](../../ui/screenshots/en/pruefung-zaehlerstand.png)

---

## 3. Consumption view — cumulative utilities (gas/electricity/water/district heating)

Identical structure per utility: year selection, meter selection, KPI bar
(consumption, costs, advances with the balance of the months read, daily average,
CO₂), contract/balance card, a consumption chart with a temperature overlay, and a
monthly table with moving averages (MA-3/MA-6) and weather adjustment.

**Billed quantity (v3.9.0):** if a parent meter’s contract bills only the
remainder (a sub-meter has its own contract), the consumption tile shows
“billed … (remainder)” below the consumption, and the monthly table has the
column “Billed”. Price and costs belong to this quantity, consumption stays the
measurement ([remainder billing](../verstehen/13-meter-topologie.md#remainder-billing-v390)).

<!-- doc-claim: group-view -->
**Meter group (v3.14.0):** the meter selection lists
every group with members as “Group: …” right before its first meter; the address
carries it like a meter (`?meter=<group>`). The first meter stays preselected.
For a group the page shows the year selection and the monthly table of the
group, the sum of its meters as the API returns it. If a meter is missing in a
month, it says “incomplete, without …” with its name, and a legend below.
Readings, contracts, balance, tiles and chart are shown with the individual
meters; the group has no sights and only the calendar year
([meter topology](../verstehen/13-meter-topologie.md#group-contract-v310)). <!-- /doc-claim -->

**Costs without the bonus (v3.7.0, GitHub #33):** the “Costs” tile — here as
on the overview, in calendar and billing years — shows the costs without the
bonus; the bonus is a line of its own below (“Bonus −€50.00 on 15/03/2025”, an
other credit with its note). The balance includes it, like the bill; the
monthly average excludes it, because a one-off credit is not a monthly price.
The monthly table still shows each month’s cost net of the bonus (in the month
it is credited).

**Calendar year or billing year (v3.6.0, GitHub #33):** above the year
selection sits the switch *Calendar year · Billing year*. The device remembers
the choice; it also applies in the overview and the analysis. In billing years
the selection lists the **billing periods** instead of years: first the
periods of the recorded supplier bills, exactly as on the bill (also 15 Apr to
30 Mar), before, between and after them the periods by the utility’s
settlement date ([Settings](einstellungen.md)). A whole period is called
“2025/26”, a broken one shows its dates. Below, the view says where the period
comes from (bill or settlement date) and up to which reading it is
calculated. Figures, monthly chart and monthly table follow the period; the
first and last month are partial months when the settlement date falls within
a month. The server calculates quantity and cost like *Check bill* (pro rata
per day), the advance payments pro rata per day (with “Counting advance
payments: full payment on the due day” each payment in full in the period of its
day, since v3.13.0); the balance deducts extra advance payments. The chart compares with the **previous period**. The address
carries the period (`?period=2025-09-01`). Only gas, electricity, water and
district heating with meter readings have billing years; the other utilities
stay with the calendar year and say so when the device shows billing years.
If the settlement date does not match the last bill, the view suggests the day
after its end as the settlement date. A **change of supplier** without a
recorded final bill ends the period on the last day with the old supplier
(“ends with the change of supplier”), and the next one starts with the new
contract; a renewal or a follow-up contract of the same supplier without a gap
does not split ([Annual bill](../anleitungen/jahresabrechnung.md#8-afterwards)).
In the **current year** the calendar year counts the standing charge and
advance payment of the month of the last reading in full, the billing year
only the days up to the reading; the ⓘ next to “Advances … to …” explains
it. Whole years are the same in both views.

**Balance over time (v2.16.0):** below the figures of the balance card stand the
cumulative costs and what was paid (advances, special payments) across the billing
period — dashed where estimated, hollow points after today. The gap between the
lines is the balance, the last point the expected bill; the numbers can be
expanded as a table. The backend calculates it with the same function as the
expected balance (`balance_path`).

**Monthly chart (v2.16.0):** next to every month stands the same month of the
previous year as an outline. Heating utilities switch between *Measured* and
*Weather-adjusted*: adjusted by the heating model to a normal year at your
location, so the comparison shows whether you saved — not whether the winter was
mild. The monthly table has an "adjusted" column for it, the tooltip names a
meter replacement in the month.

**Comparison year (v3.15.0):** <!-- doc-claim: compare-year (CompareYearPhotoDocsTest) -->From the Experienced level,
**“Compare with”** sits above the chart. The previous year is preselected, in the billing year the previous period. Any
other year with monthly values can be chosen, a later one too. The choice is a **fixed year**: whoever picks 2019 sees
every year shown against 2019; when the year shown is 2019 itself, the previous year applies there. It holds for
measured and weather-adjusted and stays while the browser tab is open, also after reloading. If the comparison year
has no weather-adjusted values in the months shown, a sentence below the chart says so. That is the case **before a
baseline date**, for example: whoever enters a change to the heating as a baseline date compares adjusted values only
for years from the baseline date on, measured values for every year. In the billing year the choice holds the same
way, measured and weather-adjusted.<!-- /doc-claim -->

**Billing year weather-adjusted (v3.15.0, GitHub #92):** <!-- doc-claim: billing-adjusted (BillingYearAdjustedDocsTest) -->In
the billing year too, gas and district heating switch between *Measured* and *Weather-adjusted*, and the monthly table
has the column “adjusted”. **The adjusted value comes from the same calculation as in the calendar year** (heating
model, normal year at your location). If the settlement date splits a month, each part gets its measured quantity and,
of the month's adjustment, the share of its days. **Both parts together give the adjusted month**
([calculation](../verstehen/00-overview.md#fields-per-month)). Measured here is the quantity of the billing year, not
the one of the calendar year distributed by the weather. With rare readings a month can therefore differ from the
calendar year, measured as well as adjusted.<!-- /doc-claim -->

**Balance card (v2.8.0):** computes by calendar up to today — "Consumed (as of
today)" breaks down into working price and base price (minus bonuses); below it,
the card states up to when consumption is measured and from when it is
estimated. "Advance paid" counts the advances as they were debited. If the
expected balance deviates noticeably, the card suggests an advance (since
v3.9.0 not shortly before the bill, see below). The KPI
tiles, by contrast, sum up the months that have been read; if the last reading in
the current year is some time back, the tile has been labelled "Advances ‹start›
to ‹date›" since v3.10.0 (before: "Advances up to ‹date›"). The **Contracts & advances** table lists per contract tariff, advance,
consumed, paid, bonus, **special payments** (since v2.5.1: net from the
customer's perspective; since v2.13.0 the items expand instead of sitting in
the tooltip; gas/electricity/district heating, since v3.5.0 water too), balance today and
expected balance. The standing charge is spelled out ("standing charge
12.95 €/month" instead of "13 € base"). A future contract shows its expected
balance with “≈” if it starts within the running billing period. *(since
v3.10.0)* If it starts on the next anchor date or later, it belongs to no bill
that is due: the column shows “–”, and its settlement day is the last day of its
own first period. Up to v3.9 an open-ended successor from the anchor date showed
“≈” with about one day of cost, settled the day before it started.

**Balance after the last booked bill (v3.6.0):** if the contract runs on beyond
a recorded supplier bill whose result is booked, the balance card, the balance
history and the row in **Contracts & advances** count from the day after; the
card says so (“Counted from ‹date›: the bill before is booked in the contract
…”). The booked refund or additional payment then no longer counts. A recorded
bill that is not booked yet keeps its result in the balance until it is booked.
Up to v3.5 the balance always counted from the contract start — on a contract
over several years every year without a booked settlement stayed in it.

**One calculation for card, workshop and report (v3.9.0):** the balance card
counts the current contract over the running billing period, even without a
recorded bill; Costs & contracts, the annual report, “Where does my money go?”
and the forecast workshop show the same balance on the same day. The date is
the **last day** of the period (“next settlement: 31/12/2026”, not 1 January).
If fewer than three advance payments are left before the bill, the card no
longer suggests a higher advance but says: “Only 2 advance payments are left
before the bill on …. The bill settles the rest, so there is no need to raise
the advance now.” With a credit it says since v3.10.0 (#38) “The bill pays out
the credit, so there is no need to lower the advance now.” If the ongoing amount differs, it adds “After that, about …
instead of … a month would be right.” (with a rhythm “… every 2 months would be
right.”). Up to v3.7 the card counted from the
contract start without a bill and named the day after
([basics §10](../verstehen/00-overview.md#one-projection-for-balance-and-workshop-since-v390)).
If the heating model passes the quality gate, the expected balance shows to the
euro with “≈”, and a sentence names the width: “Depending on the weather and the
estimate about … to about … (80 %, … days estimated).” With an uncertain
estimate it stays a range with its reason
([basics §10](../verstehen/00-overview.md#10-balance-to-date)). Without a
contract the “Costs” tile has shown “no contract” instead of €0.00 since v3.9.0.
*(v3.13.0)* If a contract without a unit price applies in a month of the year (or in the
billing year), it shows “Price missing” with the link “Enter the unit price in the
contract” instead of an amount (which would only be the standing charge); so do the
“Balance” line below it and the short balance card in the overview.

**Measured and estimated kept apart (v3.10.0, GitHub #49):** the card’s
balance only counts up to the last reading: above the card it says “Measured
from ‹start› up to the last reading on ‹date›”, the columns read “Consumed up to
‹date›”, “Advances up to ‹date›” and “Balance on ‹date›” (only when the reading
is from today, “Current balance”). The estimate up to today is a second line
below it and works from the measured balance to today’s figure: “Estimated up
to today: … Since the reading on …: consumption … (estimated) and standing
charge …, against advances …”, plus special payments since the reading. The
forecast stays under “Expected at settlement”. Without a measured day in the
period (for example a new contract without its own reading) the column reads
“Balance today (estimated)”. The tile “Advances … to …” and the card end on the
same day and name their start (calendar year or billing period, or the balance
from the contract or period start). If the same bill settles another contract
of the same supplier (tariff change within the period), “Expected at
settlement” includes it, and a sentence names its period and balance (with “≈”
if it is mostly estimated, as a range if it is uncertain); measured and up to
today the card then counts both contracts. If the
card’s balance only starts within the calendar-year tile (cut-off date, contract
change), the tile shows “Balance: see the balance card, it counts from …”
instead of a second balance. *(v3.14.0)* For a meter with consumption per period,
the tile names start and advance payments of the card in the running year if the
card starts in that year: all advance payments from the start of the balance to the
day after the last period, also for months before and between without a period
(until then it counted only months with a period); the card then names the balance.
*(v3.15.0)* In earlier years and if the card already starts in an earlier year, the tile
adds the advance payments of months without a period after the first period up to today
from the contract’s plan (`plan_advances`); instead of the balance it then says “Balance: the
consumption is missing for n months.” or “see the balance card”. A year without any period has
its year button; consumption, cost and CO₂ show “—” there. The monthly average of the “Costs” tile counts a
started month by its days and is left out below four weeks. The width of a reliable estimate also shows for
electricity and water since v3.10.0 (“Depending on the estimate …”) and on the
beginner overview, “Where does my money go?”, Costs & contracts and in the annual
report ([basics §10](../verstehen/00-overview.md#balance-in-one-piece-since-v3100)).

**Advance payments with a rhythm (v3.9.0):** if the supplier collects the
advance every two or three months or on fixed dates, the card names the amount
per due date (“current: €165.00 every 2 months”) and the “next due date: …”;
the suggestion is then per due date too. For water the waste water standing
charge appears in the breakdown when the contract has one
([water](../verstehen/03-wasser.md#advance-payments-every-two-or-three-months-v390)).

**Remainder billing (v3.9.0):** if a sub-meter has its own contract, the parent
meter’s contract only bills the remainder. The parent meter’s balance card, the
row in Contracts & advances and “Check the bill” say so: “Only the remainder is
billed here: 300 kWh = 500 kWh measured − 200 kWh heat pump. …”. If sub-meter
readings are missing, a sentence names the estimated amount or the days without
a reading; if the sub-meter measures more than its parent in a month, the card
asks you to check the readings
([meter topology](../verstehen/13-meter-topologie.md#remainder-billing-v390)).
Since v3.9.0 a heat pump with its own HT/NT meter and a group contract hangs
behind the showcase’s main electricity meter; the picture shows the tile
“billed … (remainder)”, the sentence on remainder billing and the balance card.

![Electricity view with remainder billing at the main meter](../../ui/screenshots/en/strom-view.png)

**Order and status of the contracts (v3.4.0):** the table runs backwards
through time, grouped under header rows: **Upcoming**, **Current** (a renewed
contract too) and **Ended (n)** — in Upcoming and Current the latest start on
top, in Ended the latest end. From three ended contracts the group is
collapsed; a click on “Ended (n)” expands it. A group contract is sorted in
instead of hanging at the end, and the special payments of a cell list the
newest first. The status (ACTIVE · RENEWED · FUTURE · ENDED) comes from the
server (`phase`) and reads the same in **Costs → Contracts**. Up to v3.3 the
oldest row was on top, and an expired contract running on was called “PAST”
there and “RENEWED” here. A contract replaced by one that started later is
listed under Ended.

**Balance from the customer's side (v2.13.0):** card and tile name the balance
with a word and without a sign — "Credit €120.00" in green, "Additional
payment €60.00" in red, with the period it covers. In tables **+ means credit** and
**− means additional payment**, explained in a line below. Up to v2.12 the app showed
the accounting view (cost − advances, minus = credit) — the opposite of what
the bill says. The API and the CSV export keep their sign.

**No monthly values yet (v2.13.0):** if a meter has no reading or only one,
the page explains that monthly values come from the difference between two
readings and leads to the capture of exactly this meter.

**Since v2.9.0** the card calculates to the day: a switch or a price change in
mid-month applies from its own day. Below the figures, notes appear when they
apply — the contract has expired and runs on without cancellation (status
**RENEWED**, end date = next billing date), the cancellation deadline has been
missed, or an entered price increase is coming up. In Germany the note names,
since v3.11.0, the rule that fits the contract: special contract § 41(5) EnWG,
basic supply § 5(3) StromGVV or GasGVV, both if not specified; without “Letter
dated” on the price the addition that an agreed price step gives no right to
terminate; for a pure change of VAT § 41(6) EnWG; for district heating the price
adjustment clause (§ 24(4) AVBFernwärmeV) and no special right to terminate. The "reading overdue" banner follows
the setting *Warn after* (days without a reading; warning from ⅔, alert from
the value itself). Since v2.15.0 it names the trend of the last three full
months against the same months a year earlier ("Dec 2025 – Feb 2026 vs.
previous year, weather-adjusted"), for PV too, where more is good.

**Implausible readings (v2.6.0):** if there are outliers, a falling reading
without a meter swap or an unconfirmed suspect value from Home Assistant, a
notice above the year selection lists the affected readings with a link to the
meter swap. In the readings table they carry "CHECK" or "IMPLAUSIBLE" (since
v2.13.0 with an ⓘ and the reason, before in the tooltip); the button **“Confirm reading”** confirms a suspect reading — only then does it count. The
reading dialog asks the same questions as the meter-reading capture.

**Readings and paging (v3.4.0):** the **“Readings”** card names the number in
the selected year and in total (“10 in 2026 · 43 in total”; up to v3.3 only the
total stood above a list of the year). On the right of its header sits a small
year selection, newest years first, plus **“All years”**: a year switches the
whole page like the year selection at the top, “All years” only the list. If
the list has more than 50 rows — daily values from Home Assistant or evcc,
“All years” —, the paging bar **“‹ Previous · 1–25 of 365 · Next ›”** appears
below it with **“Rows per page”** (25, 50, 100). The device remembers the page
size per list; not the page: every visit starts on page 1 with the newest
readings, so does another year or another meter, and after editing you stay on
the page. If a long list holds readings with CHECK or IMPLAUSIBLE, the tick box
**“Only flagged (n)”** shows exactly those. Paging happens in the browser; the
interface still delivers all readings.

**Checking readings in the list (v3.9.0):** readings that “To do” asks about
carry **UNUSUAL** (with ⓘ: interval before, after and the guess), duplicates
**DUPLICATE**, readings marked as correct **VERIFIED** and readings that only
count for the bill **BILL ONLY**. “Only flagged (n)” counts UNUSUAL and
DUPLICATE too. The row of an unusual reading has the button **“Reading is correct”**.
If there are readings only for the bill, a sentence above the list says that
monthly values skip them. The **edit dialog** of every reading has the ticks
“Only for the bill” (also when creating) and “Reading is correct (do not check
again)”; with a finding it names the value that would fit, with “Insert”. In a
month that a bill-only reading bridges, amount and cost in the monthly table do
not match: the amount is spread by the weather (≈, with a legend of its own), the cost
uses the reading; the billed amount stands in the column “Billed” (without that column,
such as for water, in brackets next to it: “(billed …)”). If the bridging spans the turn
of the year, a sentence below the table says by how much the two totals differ because of it
([Ticking off notices §11](../anleitungen/hinweise-erledigen.md#11-check-a-reading-v390)).

**Photo with the reading (v3.1.0):** if a reading carries a photo, the readings
table shows a small thumbnail. A click opens the large view with “Open in new
tab” and “Remove photo” — removing detaches the photo from the reading; the
photo stays *(v3.15.0)* under “Documents” as not linked until you delete it there.

**Photo later (v3.15.0):** <!-- doc-claim: photo-later (CompareYearPhotoDocsTest) -->A reading without a photo, for
example from the CSV import, has the **“Add photo”** button (camera) in the readings table; planned readings in the
future do not. It opens a dialog: take a photo or choose one from the gallery, then **“Save photo”**. Only the photo is
saved; reading, note and “estimated” stay as they are. If text recognition is set up, it reads the photo as a
**cross-check**: with less than one unit of difference it says “That matches the saved reading.”, otherwise it shows
both numbers and the button **“Save photo and edit reading”**, which leads to the familiar dialog. The cross-check
never changes the reading.<!-- /doc-claim -->

**Periods instead of readings (v3.1.0):** for a meter with “consumption per
period” the readings table gives way to the card **“Periods”** (since v3.4.0
with the number in the year and in total, year selection and paging as for
readings) with
period, consumption and the comparison values (previous month · same month
last year · average user), **“Edit”** and **“Delete”** per row. **“+ Period”** opens the dialog
with “From”, “To (inclusive)” — pre-filled with the month after the last
period, otherwise the previous month —, “Consumption”, “Unit”, the comparison
values, “estimated” and a note. The unit can only be chosen for gas: kWh
(consumption) or m³ (meter unit, converted with the gas factors). An
overlapping period is rejected. When empty, it says “No period this year yet”
with the hint to enter month by month from the consumption information or to
import a CSV file under Meters. The “reading overdue” banner counts from the
end of the last period here (“Last period ended … days ago”). Chart, monthly
table, contracts and weather adjustment work as with readings.

**Hot-water heat (v3.1.0):** for a water meter with the role “Hot water”, a
line below the tables says “Heat for this hot water in {year}: about … kWh at
… °C. Calculated under HeizkostenV § 9, not measured.” with an ⓘ. The
temperature comes from Household → Building → Home and hot water.

**Check a bill (v3.1.0):** gas, electricity, water and district heating carry
the card **“Check a bill”** below the tables with the button “Check the {year}
bill”. It opens the page with utility, meter and the last completed billing
period after the utility’s settlement date
(`#/bill-check?utility=…&meter=…&from=…&until=…`) and recalculates straight away.
If the settlement date is not 1 January, the button reads “Check the bill
{from} – {to}”. Up to v3.3 it took the year on display, mostly the current one
— with a gap up to 31 Dec and “no reading”. Up to v3.0 the link existed for gas
only. Since v3.6.0 the button takes the latest completed billing period like the
page itself (from the recorded bills, otherwise by the settlement date), in
**billing years** the selected one if it is completed.

**CO₂ price in the fuel (v3.1.0):** for gas, heating oil, district heating and
heat — in Germany — the card **“CO₂ price in the fuel {year}”** follows, with an
ⓘ: “Included” (the amount including VAT), “Per kWh”, “Emissions (BEHG)” and
“CO₂ price” in €/t. Below it “Already part of the unit price – not a surcharge.
Net …, shown above including VAT.”, the source (standard factor, supplier bill
or the heat network’s emission factor) and, where they apply, the notes on the
approximation for heat and on an assumed price. Without consumption in the year
or without a factor — district heating without a network factor in the contract
— the card is left out ([CO₂ price in fuel](../verstehen/16-co2-preis.md)).

**Group contract (v3.1.0):** if the meter is a member of a group with a group
contract, the balance card shows the group contract with the note “This meter
is billed through the group contract “…”. Balance and advance payments apply to
the whole group.” ([Meter topology](../verstehen/13-meter-topologie.md#group-contract-v310)).

**Charging record (v3.1.0):** for an electricity meter with the role “Wallbox
(EV charger)” the card **“Charging record (company car)”** follows, with “Year”
(current and three previous years, the previous year preselected), “Price”
(“Contract price with pro-rata standing charge” or “Flat electricity rate”),
for the flat rate “Flat rate per kWh (cents)”, the line “Charged: … kWh · to
reimburse: …”, the buttons “Download CSV” and “Download PDF” and the note “not
tax advice”. Without a paying contract or without a flat rate the message
appears there ([Charging record](../anleitungen/ladestrom-nachweis.md)).

**Heat pump (v3.1.0):** for the electricity meter with the role “Heat pump
(heating electricity)” and for the heat meter with the role “Heat pump output”
the card **“Heat pump {year}”** follows with an ⓘ: “Seasonal performance
factor” (“from … months with both meters”), “Heating season (Oct–Apr)”, “Heat
/ electricity” in kWh and a table per month with heat, electricity and
performance factor; below it the field-test values for context. Since v3.10.0
a month in which the heat pump’s solar power in the cascade is not measured
shows ≈ at the electricity and “–” instead of a performance factor, with a
sentence below the table. If the heat
meter, the link or a common month is missing, the card says so
([Heat §7](../verstehen/15-waerme.md#7-seasonal-performance-factor-of-the-heat-pump-v310)).

**Explainers (v3.2.0):** below the balance card, every level shows the card
**“Explainers”** with those that fit the utility (§1): with a running contract
“Where does my money go?” and “Contract at a glance” (not for feed-in), for
heating utilities — heating oil and pellets too (§4) — “Colder, or used more?”
over the last twelve months, for both PV utilities “Energy flow in the house”,
first for the selected year, switchable to the months (§1). If none fits, the
card is left out. Since v3.9.0 the energy flow names the period it covers when
that is not a whole year, puts “≈” in front of amounts from interpolated months
and says in the sentence below which series is interpolated or which month
contradicts itself; it no longer caps the measured feed-in
([PV](../verstehen/12-pv.md)).

**Charging sessions from evcc (v3.2.0):** for an electricity meter with the
role “Wallbox”, with “Show technology and connections” *(v3.15.0; up to v3.14 from the “Experienced” level)*, the card **“Charging sessions
from evcc {year}”** follows for the selected year. A sentence explains that
evcc controls the wallbox and the app checks the result. With sessions it reads
“… charging sessions, … kWh, … of it from the sun”, with “· … according to
evcc” when evcc supplies prices, and a table with Month, Sessions, kWh, Solar
and “Price (evcc)”; without them “No charging sessions from evcc for {year}
yet.” Below it the choice **“Meter readings”** — “from the wallbox meter
(otherwise added up)”, “add up from the energy charged” or “none – only the
sessions” — and the buttons **“Choose CSV from evcc …”** and, when an address
is set under Connections → evcc, **“Fetch from evcc”**. Both show the preview
“Take over the charging sessions?” first: number and period of the sessions
with kWh, how many meter readings come along and how many existing ones on the
same day are replaced, a session still running, several charging points in the
file. “Take over” writes, the message names the number of sessions. Without an
address the card says where evcc offers the CSV file; “Guide” leads to
[Charging sessions from evcc](../anleitungen/evcc.md).

**What the levels show (v3.2.0):** beginners see year and meter, the tiles
consumption, cost, advances and daily average, balance card, explainers,
contracts, the monthly chart and the readings, periods or deliveries. From
“Experienced” on the CO₂ tile, the “Measured”/“Weather-adjusted” switch, the
monthly table, for PV the energy flow and the cards “Check a bill” and
“Charging sessions from evcc” are added, since v3.7.0 also the charging record,
the heat pump and, for PV generation, battery, payback and notes (up to v3.6
Expert). Only “Expert” shows hot-water heat and CO₂ price in the fuel.
The button “Meters” in the header of the view
leads to Household → Meters; since v3.12.0 that page is open at every level (up to v3.11 from Experienced).

![Gas view](../../ui/screenshots/en/gas-view.png)

---

## 4. Consumption view — delivery-based utilities (heating oil/pellets)

Instead of meter readings: a tank card and a delivery table (date, quantity,
price, total, supplier). No contract area — the tank invoice is the cost basis.

**Tank ledger (v2.10.0):** the tank card shows the fill level and the **stock
history** of the selected year — calculated as a solid line, estimated dashed,
known stocks as points — and states below it up to when the calculation is based
on known stocks. Notes appear when levels do not add up, the tank is empty by
calculation or no calculation is possible yet. Below that, the **tank readings**
with "Record tank reading" (date, level, note) and delete. In the delivery
dialog, **"Filled to full"** marks a delivery as an anchor; the table shows it
with "FULL". Months with estimated days carry "≈" in the monthly table; the
ct/kWh column shows the effective price. For heating oil, since v3.1.0 the card
“CO₂ price in the fuel” follows below, as in §3.

![Heating oil view](../../ui/screenshots/en/heizoel-view.png)

---

## 5. Analysis (heating signature)

An HDD correlation scatter plot with the curves of **all five** models (linear,
polynomial, robust, segmented, sigmoid) and their R² comparison, a year
comparison (since v3.6.0 in billing years by period: months from the first
month of the billing year, the last two periods compared) and anomalies.
Above this, the contract reminders appear in three
levels; since v2.9.0, when a notice period is maintained, they name the **cancellation
deadline** ("Cancel … by …, otherwise the contract runs on beyond …"),
otherwise the contract end.

Since v2.8.0: filled points feed the curves, **hollow** ones are your own months
outside the fit (partial month, too few heating degree days or temperatures),
**grey** ones lie before the baseline date. Below the table, a note says that R²
measures the fit to the months shown, not predictive quality. The "Effect of the
measure" card says whether the difference before/after the baseline date is
statistically supported, with a 95 % range. Anomalies measure each month against
its own expectation (heating model or the same month in other years). For
heating oil and pellets a note appears instead of the curves: their monthly
values are distributed by degree days.

Since v3.1.0 “Effect of the measure” also exists for **electricity, water and
PV**: “before”, “after” (each scaled to “… per year”) and the “change” in % and
per year, with the sentence that without a heating curve the same calendar
months before and after the baseline date are compared, scaled up to a year,
and that the weather is not adjusted.

**Year comparison weather-adjusted (v3.15.0, GitHub #92):** <!-- doc-claim: years-adjusted (BillingYearAdjustedDocsTest) -->For
meters that heat, the year comparison switches between *Measured* and *Weather-adjusted* from the Experienced level.
**Adjusted, it shows the same values as the column “adjusted” of the monthly table**, in the billing year those of the
periods. The table below with the differences per month follows the choice. Years without weather-adjusted values,
**before a baseline date** for example, are then left out; a sentence below the chart names them. A gas meter for hot
water only has no switch, adjusted would equal measured there. The choice holds per utility while the page is open.<!-- /doc-claim -->

![Analysis](../../ui/screenshots/en/analyse.png)

---

## 6. Forecast

### Forecast workshop (v3.6.0, since v3.15.0 in three stages)

The page opens with the **workshop in three stages** “What can we save?”: **Today**, **Save now**, **Invest**, as
stairs with the amount per month for each stage. Above them the **Winter**, **Living** and **View** switches (Simple,
Expert); the workshop is there at every level of the app. The server calculates, the page recalculates nothing; the
**report as a PDF** carries the same figures. In the page header **Guide** leads to
[What if? The forecast workshop](../anleitungen/was-waere-wenn.md) with the method and its limits.

Until v3.15.0 the **workshop per meter** (sliders, example scenarios, saving and comparing, image, CSV, ranking,
optimisation) stood below it, with the entry “What are you considering?”. Both were dropped with v3.15.0, each lever
has a place in the three stages. The annual report still attaches saved scenarios.
Old addresses lead on: `#/forecast/print` to the forecast page, `?preset=cold_winter` and `?preset=mild_winter` to
the winter switch.
The overview invites into the workshop with the **“What if?”** card. In the public demo the start and the choices of
the stages are precomputed; your own installation calculates your own values.

### Detailed forecast

Below the workshop, per meter (header “Per meter” with utility and meter), collapsible (“Detailed forecast”, the
state is kept per device): the previous view.

Model selection (all five), a 12-month forecast as an R²-weighted blend of
regression and seasonal profile, a cost forecast with the balance of open contracts.

Since v2.8.0 with an **uncertainty band** (the range within which consumption
lies in 80 % of years) and a line for the year ("in 80 % of years between … and
…"). Below it, the source of the heating degree days (climate normal at the
location or your own history) and notices when the history is short. The
"Method" column says per month how it was computed; months after the end of the
contract in which the last contract continues as an assumption carry an
asterisk.

Since v2.13.0 the model name is in the interface language and the balance
column is from the customer's side (+ credit, − additional payment) with an ⓘ. Model
and horizon are pre-set from the settings.

**CO₂ price scenario (v3.1.0):** next to the what-if fields sits **“CO₂ price
from 2028 (€/t)”** with an ⓘ — empty = off, pre-filled from Settings → Calculation →
“CO₂ price”. With a value the page writes below the forecast something like
“With 150 €/t CO₂ from 2028: +1.83 ct/kWh, … more over the next 12 months (incl.
VAT).” The forecast itself does not change. The start year comes from “Scenario
from year” in the same settings; if the forecast does not reach it, the line is
missing. For gas, heating oil and heat with gas or heating oil as the energy
source ([CO₂ price in fuel](../verstehen/16-co2-preis.md#6-where-you-see-it)).

![Forecast workshop in three stages](../../ui/screenshots/en/prognose.png)

### Valuing flexibility (v3.3.0, under Insights)

The page **“Valuing flexibility”** (`#/flexibility?year=…`, since v3.6.0 for
every level, up to v3.5.0 Expert only) answers: when is it worth using power,
what can shifting bring — and what did it achieve? It calculates with
consumption, generation and wholesale price per quarter hour, every number on
the server — control happens elsewhere (evcc, Home Assistant, the battery
itself). The introduction says so and links the **Guide**
([Valuing flexibility](../anleitungen/flexibilitaet.md)); the data comes from
`GET /api/flexibility` including `insights` ([API](api.md#valuing-flexibility-v330)).

- **Header:** the choice **“Year”** (the current one and the three before it,
  pre-set to the previous year; a year in the address counts from 2018 to
  today) and the button **“Load wholesale prices {year} from SMARD”**. It
  fetches the prices per quarter hour — only on request —, reports “Wholesale
  prices {year} loaded: … quarter hours.” and rebuilds the page.
- **Invitation “What this page can show as well”** (v3.6.0) instead of notes:
  one sentence per missing building block, saying what it brings — wholesale
  prices per quarter hour (with the button to load them), consumption per
  quarter hour, wallbox or heat pump with its own meter, generation and
  feed-in per quarter hour (only with PV meters), dynamic tariff or module 3;
  below it the link “Step by step in the guide”.
- **Result card “Your lever {year}”** (v3.6.0, all levels): big number, “This
  much you can save a year on your tariff by shifting use into cheap and sunny
  hours.” (without a lever on your own contract the sentence about the dynamic
  tariff), up to three facts (biggest lever, “With a dynamic tariff: up to …”,
  “Solar power used at home”, “Module 3 already saved”), source, “amounts incl.
  VAT” and date; button **“Save as image”** (PNG, 1200 × 630, drawn in the
  browser). Since v3.6.0 the “Your lever” tile of the
  [overview](#1-overview-dashboard) shows the same number.
- **“What you can do”** (all levels): one action sentence per appliance with
  the time window of the current half-year and the amount, for example “Run
  the heat pump more in the low grid tariff, 00:00–06:00: up to €40 a year.”,
  with the tags “on your tariff” or “with a dynamic tariff” and “sample value”,
  for the car “plug-in times from evcc” or “whole charging day (sample value)”,
  below it, small, the window of the other half-year.
- **“When power is cheap”** (traffic light): choice “Winter half-year · Summer
  half-year · Whole year”; **“A typical day”** (all levels) as a band of 24
  hours — green with a tick cheap, yellow with a warning triangle medium, red with a cross expensive, a sun for strong sun,
  one sentence per hour for screen readers —, the sentence “Cheapest: …
  Most expensive: …” and the range; **“The week”** (from Experienced) as a
  7 × 24 table. The sentence above and the range call the ct values “wholesale
  share, net, excl. VAT”. Without wholesale prices the module 3 time windows
  colour the traffic light.
- **“Best time windows of the week”** (from Experienced, tag **“net, excl.
  VAT”**): time window, “Avg. wholesale price (net)”, “vs. average”, sun.
- **“Using solar power at home”** (from Experienced, with generation and
  feed-in per quarter hour): used at home, fed in, how much more would be
  possible, with a bar.
- **“Your lever”** (from Experienced): table appliance, price signal, shifted,
  per year — biggest first, sample values marked, for the car the basis of its
  charging windows; below it the sum (biggest lever per appliance, of it on
  your tariff, incl. VAT), the sample values, a sentence about the car (“Car:
  shifted only while it is plugged in — plug-in times from … charging sessions
  in evcc.” or the assumption “whole charging day”) and “Upper limit: …” with
  the VAT rate.
- **“Checked: what shifting achieved”** (from Expert) with the following
  cards; since v3.6.0 the sentence below says that amounts and ct values at
  the wholesale price are the wholesale share, net, excl. VAT (module 3 with
  the amounts on the contract).
- **One card per electricity meter** (only with prices), heat pump and wallbox first with the tag **“controllable”**, each with the tag **“net, excl.
  VAT”**. Key figures: “Consumption with
  price”, “In cheap quarter hours” (share), “At negative prices”, “Own avg. /
  market avg. (net)”, **“Profile factor”** with an ⓘ and “Advantage (wholesale
  share, net)”. Below it a sentence such as “Cheaper than average: €17.78 saved on
  the wholesale share excl. VAT (profile factor 0.95).” or “More expensive than average:
  … — consumption tends to fall in expensive times.” Expandable **“Per
  month”**: month, kWh, cheap, negative, own avg., market avg., advantage,
  coverage. Without a common quarter hour it says “No quarter hour with both
  consumption and wholesale price.”
- **“Battery by wholesale price”** (tag **“net, excl. VAT”**) — with series for
  charging and discharging the battery (PV generation): “Charged · avg.
  price”, “Discharged · avg. price” and “Value of shifting (net)” with an
  explanation.
- **“§ 14a module 3 — {meter}”** with an ⓘ — for every meter whose contract
  carries time windows (§12), also without wholesale prices: “In the low
  tariff”, “In the high tariff”, “In the standard tariff” (kWh) and “Saving
  vs. standard”, below it the note that time-variable grid fees only exist on
  top of module 1 and with a smart metering system.
- **“Quarter-hour series”** — the list of all series: series (“Wholesale
  prices DE-LU” or utility · meter ID), year, coverage, source (“File”, “Home
  Assistant”, “SMARD”) and **“Delete series”** with the question “Delete this
  series? Meter readings and daily values stay.”

With prices the source “Wholesale prices: Bundesnetzagentur | SMARD.de (CC BY
4.0)” appears at the bottom. The ⓘ on the profile factor explains: “Your
wholesale price per kWh (weighted by consumption) divided by the market
average. Below 1: you use more when electricity is cheap; above 1: more when it
is expensive.” The term is also in the glossary of the help. To try it out: the
example household “House with heat pump and PV” with the year 2025. The
annual report has the same figures as the page “Flexibility” (option in the
dialog, `flex=1`).

### Annual report (under Insights since v2.11.0)

One year at a glance. Since v3.6.0 the dialog offers the appendix **“Billing
years”**: for each utility with bill check, the periods ending in the report
year (period, basis, quantity, cost, advance payments, balance), in the PDF
and the print view (`billing=1`). The other pages stay with the calendar year;
otherwise the totals across utilities would not add up.
Up to v2.10 the report lived in the settings. Since
v3.4.0 (“Annual report for everyone”) it is built for readers without a
technical background: at a glance with status lights and the three most
important tasks, what paid off, what needs doing, deadlines, money, one page per
utility, topic pages only with data, a short glossary — structure, lights and
rules in [Reading the annual report](../anleitungen/jahresbericht-lesen.md).

**Print view (v3.1.0)** is the main button: **Open print view** shows the report
of the chosen year as a page inside the app (`#/report/print?year=…`) — in the
language of this device, with numbers, dates and amounts written as in the rest
of the interface, the charts as vector graphics. **Print / save as PDF** opens
the browser's print dialog; when printing, the page hides sidebar, header, tabs
and buttons and sets A4. On the iPhone this works via Share → Print, where the
report can also be saved as a PDF. The data comes from
`GET /api/reports/yearly`. Since v3.4.0 the print view shows the same model as
the PDF (`model`): all sentences, the app’s explainer graphics (money, energy
flow, “Colder, or more used?”, contract timeline) and simple bars; the
checkbox **“With appendix ‘Figures in detail’”** adds the monthly tables
(`#/report/print?year=…&detail=1`). It is the accessible version: real
headings, tables with header rows, every chart with its message as text.

Below it the **PDF file** stays as before: **Open in browser** shows the PDF in
a new tab (`yearly.pdf?inline=1`) — in the home-screen app on the iPhone a
download often never arrived —, **Download annual report** saves it. Since
v3.4.0 the link carries this device’s language (`lang`); the note says: "The
PDF is created in the language of this device (…), as is the print view." The
built-in PDF fonts only know
Western European characters (CP1252); since v3.1.0 "CO₂" becomes "CO2" there
instead of "CO". For a language the PDF cannot set, the block disappears and
the print view remains.

![Print view of the annual report](../../ui/screenshots/en/jahresbericht.png)

---

## 7. Costs & contracts

### Contracts & payments (v2.11.0)

Per utility and meter, the current contract:

- provider, tariff and term, or "renews automatically"
- **Cancel by** with the days left, highlighted from six weeks before; a
  missed deadline in red. Since v3.4.0 a follow-on contract without a gap shows
  **“Follow-on contract … from …”** (green) instead, with a gap “Follow-on
  contract only from … – a gap of n days” next to it
- *(v3.4.0)* **“History (n)”** as soon as the contract has entries: what was
  done (cancellation, follow-on contract …), when and by whom
- the advance payment per month
- what to expect at the next bill: credit (green) or back-payment (red)
- *(v3.9.0)* meters of a group billed through a **group contract** (for
  example HT and NT of a heat pump) share one row with that contract and the
  sentence “Through the group “…”: balance and advance payments apply to the
  whole group.” The balance appears once; until then every member showed “No
  current contract recorded. Add contract”.

"Manage contracts" leads to the utility's contract list. The figures come from
the same calculation as the utility's balance card. Heating oil and pellets
are no longer listed since v2.13.0 — their costs sit on the deliveries, and the
"Add contract" link led to a page without contracts.

![Contracts & payments](../../ui/screenshots/en/navigation-mac.png)

![Costs → Past contracts](../../ui/screenshots/en/fruehere-vertraege.png)

### Check a bill

Up to v2.10 the bill check sat at the end of the gas page, since v2.11.0 it is a
page of its own (`#/bill-check`), since **v3.1.0** for **gas, electricity, water
and district heating**. At the top the selection **“Utility”** (with several)
and **“Meter”** (with several), below it “From”, **“To (inclusive)”** and
**“Recalculate”**.

**Calculated at once, on both routes (v3.4.0):** the page calculates as soon
as it opens — via **Costs → Check a bill** just as via the button on the
utility’s page. Since v3.6.0 it is pre-filled with the latest completed billing
period as in billing years — from the recorded bills, otherwise by the
utility’s settlement date; if there is none, as before with the last completed
billing period after the settlement date (Household → Utilities,
default 1 January = last year). If the supplier bills in a different rhythm than
the settlement date, the suggestion no longer cuts across the bills. A note
below says so. With
wastewater by a meter of its own or minus a garden meter the table now also
recalculates the wastewater (before, it was missing — and with it in the costs
of the billing years). Switching utility or meter
keeps the period and recalculates; utility, meter and period are in the
address (`?utility=…&meter=…&from=…&until=…`, `until` inclusive), without a
new history entry. Older links with `to` (exclusive) still work. Up to v3.3 the
page only calculated with a period in the address: via Costs the result stayed
empty, and right below the selection stood the “According to the bill” form
with a second period meant differently (“To (exclusive)” at the top, “To
(inclusive)” there).

The table cuts the period like the supplier bill: for gas at every reading and
every calorific-value change (m³ × correction factor × calorific value = kWh),
for the other utilities at every reading and every price or contract date
(boundary “Price change”). Per section period, old and new reading with reading
type, days, boundary, quantity and since v3.1.0 **Price**, **Consumption cost**
and **Fixed costs**; below it “Recalculated: …” (less any bonus) and the legend
of the reading types.

**According to the bill (v3.1.0):** since v3.4.0 it sits collapsed below the
result as **“Record the supplier’s bill (optional)”**, with the number of
bills recorded (“· 2 recorded”). It takes the period from above (“Period as
above: … to … (inclusive).”) and the figures of the
supplier bill — bill date, consumption on the bill (kWh
or m³), bill amount (incl. VAT), advance payments made, additional
payment/credit (positive = additional payment; empty = amount − advances),
**“Other items”** (levies, fees, credits with “Add item”), for gas “Emissions (kg
CO₂)” and “CO₂ cost on the bill” and “Attach bill (PDF or photo)”. **“Save
bill”** creates it and compares at once. The list below shows per bill period,
quantity, amount and additional payment/credit, a document icon per receipt, **“Compare”**, **“Book
as special payment”** (afterwards the tag “booked”) and **“Delete”**. The comparison sets
recalculated, on the bill and difference side by side for quantity, amount and
advances, with the verdict **“matches”** or **“check”** and the possible
reasons ([Annual bill](../anleitungen/jahresabrechnung.md#7-on-the-bill-enter-compare-book)).

**Editing a bill (v3.2.0):** every row of the list carries **“Edit”** (a pencil)
before **“Delete”**. It fills the “According to the bill” card with the values of
that bill — bill date, quantity, amount, advances, additional
payment/credit, other items, for gas the CO₂ figures and the attached
receipts; since v3.4.0 it puts the bill’s period into the fields at the top and
recalculates it — and says above the buttons “You are editing the bill from … to ….”
If it is already booked, “It is already booked as a special payment – the
booking in the contract does not change with it.” follows. The button then
reads **“Save changes”** (message “Bill updated”, then the comparison), next
to it **“Cancel”**. Up to v3.1 a bill could only be deleted and entered again;
the interface (`PATCH /api/utility/{utility}/bills/{id}`) already existed. The
page belongs to the “Experienced” level.

**Notes on your rights (v3.11.0, Germany):** under “Compare” the notes on the
selected bill appear: title, text, with a deadline “Deadline: …”, the footer
“Note, not legal advice” with the norms as links and, where it fits, **“Draft a
letter”**. The list of bills shows for example “2 notes on your rights” with scales. Older
notes that no longer go to “To do” appear here too. For this the form “According
to the bill” has “Received on”, “Invoice number”, “Estimated according to the
bill” (opening or closing reading), per item “Kind”, net or gross and VAT rate,
and for water “Fee assessment” with date, service, legal remedy and file number
([Annual bill](../anleitungen/jahresabrechnung.md#7-on-the-bill-enter-compare-book),
[Your rights as a customer](../verstehen/17-rechte.md)).

### Tariff switch (tariff comparison)

Answers the question the Energietracker exists for: **should I switch?** The
view is split into two blocks, and the order is deliberate.

#### Switching decision

At the top sits the **expected annual consumption** from the forecast — exactly
the figure comparison sites ask for as input. One click copies it. The workflow
is therefore: take the number, search elsewhere, enter the offer you found with
**"+ Add offer"** (technically a shadow contract).

There is deliberately no integration with comparison sites. The application
fetches no tariffs from outside; the user enters what they found. Where the
configured country has an official tariff comparison (Austria, France, Italy,
Spain, Portugal), the view links it below the annual consumption since v3.1.0:
"Official tariff comparison (Austria)" with the arrow for an outside page, a link, not a fetch
([country profiles §8](../verstehen/14-laenderprofile.md#8-what-your-bill-calls-it)).

Next to it sits the **switch date**, derived from the contract end and the
notice period. The deadline is shown with the days remaining and highlighted
once it gets tight — it is the thing people miss in everyday life. To model a
different scenario, set the date by hand.

**Groups (v3.1.0):** the meter choice also lists “Group: …” for every meter
group with a group contract. Forecast and ranking then calculate with the
consumption of the whole group, with unit prices per register using a blended
price; an offer created here applies to the group. The card “Have ready for
switching” is left out for groups — it applies per meter.

What counts here is not the currently running contract alone but the **binding
chain**: if the follow-on contract has already been signed, the switch for the
next period is done, and the date follows that contract's end. The view states
such a follow-on explicitly. The baseline follows the chain too — each month is
billed with the tariff that applies then, not with the expiring one. A gap of
more than a day ends the chain; after that you are free.

Notice period, minimum term and price guarantee are maintained **on the
contract** (contract management of the respective utility). Without them the
comparison cannot derive a date or warn before a deadline passes.

**Have ready for switching (v3.1.0):** a card with the details the new supplier
asks for — **Market location ID**, **Meter number** (serial number of the
installed device) and **“Last meter reading ({date})”** — and the button **“Copy
details”**. Whatever is missing is left out; without any detail the card is left
out. You enter the market location ID in the meter dialog (§12).

**Price increase (v3.1.0, since v3.11.0 “Rights”):** if the running electricity
or gas contract has a future price increase entered, the app reports, in
Germany, the recommendation “Rights · Price change: special termination” with
the rule by type of supply (special contract § 41(5) EnWG, basic supply § 5(3)
StromGVV or GasGVV), the deadline on the day before the change (if the letter
names an earlier date, the earlier one; the text names both) and the button
“Draft a letter”. Without “Letter dated” on the price the note is a question (it
may be an agreed price step); a pure change of VAT and district heating report
no special termination. Under “To do” the deadline stands 14 days ahead; once
hidden it stays in the calendar. On the day of the increase itself the calendar
still shows “{label}: price increase ({provider})”.

**Advance payment clearly too high (v3.11.0, “Rights”):** for electricity, gas and
district heating in Germany the app compares the next advance instalment with the
amount that follows from the consumption of the last billed period (recorded
annual or final bill, otherwise the last completed billing period from your
readings without interpolated months) and the prices on the next due date:
quantity scaled to 365 days × energy price + 12 × fixed costs per month, divided
by the instalments per year. If the instalment is more than 20% and at least
10 € above it and the forecast also considers it that much too high, the
recommendation “Rights · Advance payment clearly too high” appears with the norm
by type of supply (§ 13 StromGVV or GasGVV, § 41b(3) EnWG, § 25 AVBFernwärmeV)
and the letter “Request to adjust the advance payment”. No note without a
billed period, shortly before the bill (fewer than three instalments left), with
an uncertain forecast, for group contracts and for water.

The ranking shows, per offer:

| Column | Meaning |
|---|---|
| **Year 1** | cost of the first twelve months, sign-up bonus already deducted |
| **Year 2 on** | the ongoing cost: **months 13 to 24** after the switch at the prices that apply then, without one-off bonuses *(v3.12.0; up to v3.11 the same year as "Year 1" without the bonus)* |
| **Difference** | against the current contract carried forward |
| **Pays off** | the annual consumption at which offer and current contract cost the same: **"from 900"** = cheaper above it, **"up to 600"** = cheaper only below it, dearer above *(v3.12.0; until then every value stood under "Pays off from")* |

Since v2.13.0 this explanation sits below the ranking instead of only in the
tooltip of the column headers; "Pays off" carries an ⓘ.

The costs include *(v3.15.1)* **all fixed costs** for your contract and for the
offer: standing charge, for district heating capacity and metering charge, minus the
grid fee reduction under § 14a module 1. If an offer names no capacity or metering
charge, today’s apply; module 1 carries on with every supplier. With module 1 both
amounts are therefore lower than what a portal shows by the reduction; the
difference is the same.

<!-- doc-claim: tariff-switch-year-two -->
**Ranking follows "Year 2 on".** An offer that is only cheap in the first year
does not win the ranking, neither with a bonus nor with a **price step** that
only gets dearer from month 13. Example (made up): 20 ct in the first year,
34 ct from the second, €10 a month, at 6,000 kWh: "Year 1" €1,320, "Year 2 on"
€2,160. The year-1 figure still sits beside it so it can be checked against
what the portal displayed. "Pays off" and the ±10 % range also use the
second year; this offer pays off only **up to 600 kWh** (34 ct against 30 ct,
but €10 against €12 a month), at 6,000 kWh it is the dearer one.

The **Pays off** column is the honest answer to an uncertain forecast.
Instead of claiming a saving to the euro, it names the volume at which the
ranking flips: if that is far from the expected consumption, the decision holds
even when the forecast is off. A ±10 % consumption range sits below the annual
figures.

The chart overlays the offers **on top of** the current contract as a cost
curve. Monthly rather than as an annual total, because only then can you see
where the difference comes from — with gas it arises almost entirely in winter.
Months beyond the **price guarantee** are drawn dashed: there the price is an
assumption, not a commitment.

The calculation covers twelve months from the switch date, seasonally weighted.
A switch on 1 July therefore still covers a full winter; a one-twelfth
calculation would get this wrong.

#### Looking back at real months

Below, collapsed: the same tariffs applied to **actually measured** consumption
— "what would tariff X have cost?". This is the proof. Anyone who sees the
maths hold up on real data will also trust the forecast.

Real contracts refer to **exactly the days they cover** — what the bill booked;
contracts with a shorter term carry their month count as a marker, plus an
extrapolation to the full period. **Shadow contracts count as a price sheet for
the whole period** (since v2.9.0): an offer entered only from April to September
used to look cheaper than the same offer for the whole year, because it was
missing the winter. The **difference** counts *(v3.15.1)* only months that are
**fully billed**; cost and consumption still refer to the whole period. If there
are fewer of them, the row says “compared over {N} fully billed months”. Up to
v3.15.0 a month without a contract counted as a bill of €0, and every offer looked
too expensive.

The **ct/unit** column holds the total cost per kWh or m³ — unit price,
standing charge and bonuses combined. It is the only figure independent of the
term length, and therefore the basis for the ranking. Only pure tariff costs
are compared; advance payments and one-off settlements are cash flows against
the balance and stay out of it (they live in the consumption view). Both
stand below the table since v2.13.0.

Since v2.12.0 the year picker offers only years with consumption data (up to
v2.11 always the last seven years); months follow the language's notation
("Jan 2027"). A year without tariff rows shows a note instead of hiding the
whole retrospective including the picker.

#### Maintaining offers

An offer is captured with the fields a portal result actually carries: unit
price, standing charge, **sign-up bonus as an amount** (not as a credit date —
nobody knows that when entering it), price guarantee and notice period. The
calculated switch date is pre-filled as the start.

**Dynamic tariff (v3.1.0, electricity):** the offer form has the tick
**“Dynamic tariff (wholesale price)”** (up to v3.14 “… per month”; since v3.15.0 from “Experienced”, with the field “Metering system: extra cost per year”). With it the unit price field
disappears; instead there are “Mark-up per kWh” (with a hint on what belongs to
it) and “VAT on the wholesale price (%)”, pre-filled with 19. In the ranking and
the look-back, such an offer carries “Wholesale price as a monthly average — as
if your consumption were spread evenly across the day; evening use usually
costs more.” and, if needed, for how many months the previous year’s month was
assumed. If wholesale prices are missing, a note to load them under “Wholesale
electricity prices” appears instead of the offer. Since v3.3.0 the look-back
uses your own load profile where consumption and wholesale price per quarter
hour exist for the meter (months with at least 90 % coverage); the offer then
carries “Wholesale price with your quarter-hour load profile in {N} months,
otherwise the monthly average.” instead of the sentence about the monthly
average. The ranking of the switching decision stays with the monthly average
([Flexibility](#valuing-flexibility-v330-under-insights)).

**“Is a dynamic tariff worth it?” (v3.15.0, electricity, from “Experienced”):**
the card applies every dynamic offer to the last twelve full months and
compares it with the bill for the same months (months that are not billed, or only
in part, are named and not counted, *v3.15.1*), as a range with the assumptions
below it. “Load wholesale prices” fetches monthly averages and quarter-hour
prices, only on request
([Electricity → Dynamic tariffs](../verstehen/02-strom.md#dynamic-tariffs-v310)).

**“§ 14a: module 1 or 2?” (v3.15.0, electricity):** if an electricity meter
has the role “Heat pump (heating electricity)” or “Wallbox (EV charger)” and
the country is Germany, the card works out whether a separate metering point
with module 2 saves more than the flat reduction of module 1. Your entries are
not saved ([Electricity → Module 1 or 2?](../verstehen/02-strom.md#module-1-or-2-v3150)).

**Wholesale electricity prices (v3.1.0, electricity):** the card **“Wholesale
electricity prices”** with an ⓘ names the range of available monthly averages
(“Monthly averages available: … to …” or “No wholesale prices loaded yet.”),
explains the dynamic tariff check and has the buttons **“Load from SMARD”**
(fetches the monthly values, only on request) and **“Import file”** (SMARD
download or `YYYY-MM;€/MWh`). Below it the source “Wholesale prices
Germany/Luxembourg: Bundesnetzagentur | SMARD.de (CC BY 4.0)”
([Electricity → Dynamic tariffs](../verstehen/02-strom.md#dynamic-tariffs-v310)).

Offers can be created, edited and deleted; the delete question names the offer
(v2.12.0). In the contract list they carry
their own marker so they are not mistaken for a running contract. They affect
**neither the balance nor the forecast nor the contract status** — they exist
for this comparison only.

> **Water** stays out: the three-component model (drinking, waste and rainwater)
> needs a calculation of its own. Heating oil and pellets are delivery-based —
> there the delivery invoice is the cost basis.

![Tariff comparison](../../ui/screenshots/en/tarifvergleich.png)

### Tenancy *(v3.1.0)*

For tenants who pay heating and water through the service charges. The page
(`#/tenancy`) appears under **Costs & contracts** as soon as “I live: in a
rented home” is chosen under Household → Building → Home and hot
water; in your own home it does not exist. At the top “+ Tenancy”, with several
a selection. Without a tenancy it says “No tenancy yet” and asks you to set up
prepayment, billing date and the meters from the consumption information. Step
by step: [As a tenant](../anleitungen/mieter.md).

**Responsible (v3.11.0):** in the tenancy form, “Responsible” picks a person
from the register (as on a contract); the name appears as a chip in the card
header. The deadlines “service charge statement due”, “objections until” and
“claim CO₂ costs” go to that person, with “via the tenancy”. Without a choice
the person of the tenancy’s first heat meter applies (“via the meter”),
otherwise nobody. Up to v3.10 these deadlines had no responsible person.

Three cards, in Germany since v3.1.0 a fourth (“Sharing CO₂ costs”):

**Prepayment and costs** ⓘ — the estimate for the current billing period
(“Billing period … – …”):

- Key figures **Expected costs**, **Prepaid**, **Likely outcome** (“…
  additional payment”, “… credit” or “about even”) with a note on the risk —
  “Little additional payment expected”, “Small additional payment possible”
  (up to 10 % of the prepayment) or “Additional payment likely” — and
  **Suitable prepayment per month**.
- Always below: “An estimate from your meters and the prices of the last
  statement – not a service charge statement. What the landlord bills may
  differ.”
- The **assumptions**, where they apply: a missing price for heat, hot water or
  cold water, a missing prepayment, no meters assigned, how many months are
  estimated.
- Expandable **“Month by month”**: month, heating (kWh), water (m³, hot and
  cold together), expected costs, prepaid and running total. Estimated months
  are pale with “estimated”.

**Sharing CO₂ costs {year}** ⓘ *(v3.1.0)* — for the previous year, the
landlord’s share of the CO₂ costs under the CO2KostAufG. One sentence names the
case (own heating with your own contract, or central heating), below it **CO₂
per m² and year**, **Stage** (… / 10), **Landlord’s share** and **Refund**,
differences in the heating cost statement as a warning, the reductions and “An
estimate under the CO2KostAufG, not legal advice.” *(v3.15.1)* If a gas bill with
CO₂ information does not cover the whole year, the card says for how many kg the
amount is calculated; if the bills do not match the period, a warning names the
days. **“Letter (PDF)”** opens the
letter to the landlord or the check result in a new tab. Without an area or data
the card says what is missing; in your own home or outside Germany it is left
out. If the tenancy’s area is empty and the living area was never entered, the
card (since v3.6.0) keeps calculating with 100 m² but says **“Assumed living
area 100 m² – please enter it”** with the link “Enter the area in the tenancy”
(opens the tenancy with the field focused); the annual report names the
assumption in the tenancy topic
([Share CO₂ costs with the landlord](../anleitungen/co2-aufteilung.md)).

**Master data** — titled with the name of the tenancy, next to it **“Edit”**.
Start (and end), landlord or managing agent, start of the billing period
(DD.MM.), the prepayment valid today (“Heating … + operating costs … per
month”), the prices for heat (per kWh in the minor unit), hot water and “Cold
water and sewage” (per m³) and the number of assigned meters. A sentence with
an ⓘ points to the utility: “You enter the monthly consumption information
under the utility: Heat” — only if Heat is active.

The dialog **“Set up tenancy”/“Edit tenancy”** has name, landlord or managing
agent, since v3.1.0 **“Floor area per tenancy agreement (m²)”** (empty = from
settings), start, “End (empty = ongoing)”, “Billing period starts on (DD.MM.)”
and three lists with “+ Row” and ✕, each row with a “From” date:

- **Prepayments** — heating and operating costs per month,
- **Prices** — heat per kWh, hot water per m³, cold water per m³; hint: from
  the last statement, cost of the category divided by consumption, standing
  charges included,
- **Flat charges** — name and amount per year (waste, cleaning, insurance,
  cable …).

Under **Assigned meters** there are checkboxes for “Heating:” (meters of the
Heat utility), “Hot water:” and “Cold water:” (water meters). Since v3.1.0 the
field group **“CO₂ costs (CO2KostAufG)”** follows: the checkbox “Gas also for
own appliances (e.g. gas cooker) – refund −5%” and the selection “Public-law
restrictions (§ 9)” — none, “against renovation or replacing the heating (share
halved)” or “against both (no sharing)”; plus a note. “Delete tenancy” asks
first — it takes its statements with it.

**Service charge statements** ⓘ — a list with period, received, costs,
prepaid and result (“… additional payment” or “… credit”), a document icon per receipt
(“Open statement”), **“Edit”** and **“Delete”**. **“+ Statement”** opens “Record statement”:

- period from, to, “Received on” (this starts the objection period),
- total costs and prepaid,
- heat consumption on the statement (kWh) and heating costs,
- **Items** with name, kind (heating, hot water, cold water, sewage, operating
  costs, other), amount and consumption — “For the prices, hot and cold water
  with cost and consumption (m³) are enough; sewage counts towards cold
  water.”,
- *(v3.1.0)* **CO₂ information on the heating cost statement**: emissions (kg
  CO₂), CO₂ costs, stage on the statement, landlord’s share on the statement
  (%), landlord’s amount on the statement — basis of the check with central
  heating,
- **New prepayment as per the statement** (from, heating, operating costs),
- “Attach PDF or photo” (several possible),
- two checkboxes, ticked by default: **“Take over prices from it (from the day
  after the period)”** and **“Take over the new prepayment”**, plus a note.

With “in a rented home”, agenda and calendar know two deadlines: by when the
statement must arrive at the latest and until when objections are possible
([Calendar](../anleitungen/kalender.md)). With your own gas boiler, since v3.1.0
the deadline for the refund of the CO₂ costs is added.

---

## 8. Recommendations

Seven statistical rule families (over-consumption trend, summer base, anomaly, tank
level, contract end, efficiency, …), sorted by urgency, individually hideable.
Purely data-driven, no advertising. Since v2.11.0 under **Reminders & tips**;
the button reads "Hide for 30 days" instead of "✕". Since v2.12.0 the message
names the recommendation and offers **"Undo"** for ten seconds. Since v2.13.0
the page says when there is too little data (no meter with three readings)
that it is too early for recommendations — before, it read "all clear". Since
v3.4.0 a recommendation with a deadline more than 30 days away (cancellation,
contract end, price increase) has the button **“Hide until …”** — it does not
come back before the deadline; every hide is recorded in the history
(To do → History). Since v3.9.0 the “anomaly” rule only reports a month
if the same month was measured in an earlier year. It checks HT and NT of a
meter group together, with one recommendation per group; if a utility has
several meters or groups, the title names it
([anomalies](../verstehen/00-overview.md#9-anomalies)).

**Finding them (v3.12.0):** within their urgency the notes on rights come first,
before ordinary notes of the same level (in the API too). Next to All, Urgent,
Attention and Note, **“Rights (n)”** filters them. The address
`#/todo?art=rec&rec=<id>` scrolls to a card and highlights it; an unknown ID
just shows the list. “To do” and the
[notification](../anleitungen/home-assistant.md) lead there. If there is no note
on rights, the page names the way through the contract card.

**Rights (v3.11.0, Germany):** cards of the category “Rights” name the check
(“Rights · Price change: special termination”). Below them is the footer “Note,
not legal advice. Basis: …” with every norm as a link to its source and the date,
plus **“Draft a letter”** (opens the
[letter dialog](../anleitungen/brief-schreiben.md)) and **“What the app checks”**
(the handbook at the place of this check). A note with a deadline also appears
under “To do” and in the calendar; hidden, the date stays until the deadline.
Since v3.11.0 the note on special termination replaces the recommendation
“Price increase” ([Your rights as a customer](../verstehen/17-rechte.md)).

![To do, filter “Rights”: norm as a link, “Draft a letter”, “What the app checks”](../../ui/screenshots/en/rechte-hinweis.png)

![Dialog “Draft a letter” with preview](../../ui/screenshots/en/brief-dialog.png)

![To do: open items with deadlines, recommendations and mail](../../ui/screenshots/en/zu-tun.png)

![To do, filter Recommendations](../../ui/screenshots/en/empfehlungen.png)

---

## 9. Dates

Recurring appointments (heating service, chimney sweep, calibration deadlines —
since v2.9.0 with a category of its own for heat meter calibration). Due/overdue
ones appear on the dashboard; on completion the next appointment is
rolled forward according to the recurrence. Since v2.11.0 the first tab under
**Reminders & tips**; the count in the sidebar adds due reminders and open
recommendations.

Since v2.12.0 **"Done"** reports the reminder with its next due date and offers
**"Undo"** for ten seconds (date and status as before). A missing title or date
appears at the field instead of in a message at the bottom right; the delete
question names the reminder. An interval in months reads "Every 48 months"
instead of "Every N months (48)".

Since v3.4.0 **✓** opens the dialog “Mark as done” (date, note, receipt);
every completion is recorded in the history, “Undo” restores date and status
and strikes the entry through. Below the title it says **“Last done on … by
…”** (the person only with sign-in).

**Subscribe in your calendar (v3.1.0):** the button above the list opens a
dialog with two addresses to copy — `webcal://…` (opens the calendar app
directly) and `https://…`. The subscription holds reminders, cancellation
deadlines, contract ends, ends of price guarantees, price increases and due
readings; the calendar fetches it again every 12 hours. With sign-in switched
on, the app creates a dedicated **calendar key** for it and appends it to the
link; it only works for this subscription and can be revoked under Connections →
Keys. Notes on Apple Calendar and Google Calendar are in the dialog. Setup
per calendar app: [Deadlines in your calendar](../anleitungen/kalender.md).

![Appointments](../../ui/screenshots/en/termine.png)

### Done (v3.4.0, under Reminders & tips)

Since v3.12.0 **To do → History**, at every level (up to v3.11 the third tab under Reminders & tips, from Experienced): the
history of done notices, grouped by month, newest first, with the number of
entries per month.

- **Filters:** “Person” (only if people appear in the history), “Period”
  (entire history, last 3 or 12 months, this and last year) and “Area”
  (reminders, contracts, meter readings, tank and store, tenancy,
  recommendations).
- **Entry:** title in the interface language, “on … by …” (without sign-in
  only the day), for automatic entries the badge “automatic” and “Reason:
  Follow-on contract … from …”, “hidden” for a recommendation, note and
  the link “Receipt”.
- **The pencil** (“Edit note”) changes the note, **“Undo”** strikes the entry through (“Undone on …
  by …”) and restores what it changed. Automatic entries have no “Undo” —
  they follow the data.
- **“Manage history”** (admins only): retention in months
  (`activity_keep_months`, default 60, 0 = unlimited) and “Clear history” —
  all entries before a day, or all of them.

Guide: [Ticking off notices](../anleitungen/hinweise-erledigen.md).

![To do → History](../../ui/screenshots/en/erledigt.png)

---

## 10. Weather data (settings)

Since v3.12.0 under Connections → Weather data, address `#/connections/weather` (up to v3.11 under Settings, older bookmarks lead on); the old address `#/temperatures`
remains. CSV import (drag & drop), Open-Meteo sync for the stored location, a monthly chart
min/avg/max. The basis of every HDD evaluation.

**Since v2.12.0** this is the only place for location and weather:

- **Place search:** enter a name or postcode and pick a hit — coordinates and
  place name are taken over and saved. Only the search text goes to Open-Meteo.
- Latitude, longitude and place name save on change; *Fill weather
  automatically* is a switch on this page.
- The sync saves a changed location first.
- CSV in the usual format `DD.MM.YYYY;avg;min;max` with a decimal comma; tab and
  the old double-quote format are read as well. Up to v2.11 the import also
  split at the decimal comma. Since v3.1.0 it also understands spreadsheets
  from other languages — dates as `D/M/YYYY` or `D-M-YYYY`, a header such as
  "Date;Moyenne;Min;Max" — and every export file of your own; the example CSV
  comes in the interface language.

Since v2.8.0 a line above the
chart states up to when measured values and from when forecasts are available;
the option "Also replace existing older values with archive values" cleans up
forecasts that earlier versions stored like measured values. With *Fill weather
automatically* (on by default) the app syncs by itself once a day when
it is opened and loads the climate normal the first time. If the location is
still the country default, a note says so (v2.7.0) — the degree days then use the
weather of another place.

Below the chart, since v2.13.0, the source and licence: "Weather data by
Open-Meteo.com (CC BY 4.0)"; the PDF annual report names it too as soon as it
shows temperatures. Since v2.16.0 the range from minimum to maximum is a filled
area, the average the line inside it.

![Temperatures](../../ui/screenshots/en/temperaturen.png)

---

## 11. Settings

Since v2.12.0 sub-pages instead of one long page; since **v3.12.0** Household and Connections are areas of their
own, and the settings have seven pages. A test checks the level of every page against the code
(`tests/levels.test.mjs`):

| Page | Contents | From level |
|---|---|---|
| Settings → Overview | search, “For you”: experience level and setup, your own language, appearance, with sign-in “My account”; corrected defaults | Beginner |
| Settings → Region and language | default language, country, currency, time zone | Beginner |
| Settings → Display and reminders | notice of new versions, support, *(v3.15.0)* “Hide inbox” (admins only, applies to the household), environment; display (months, forecast horizon, warn after days without a reading), contract reminders | Beginner; the groups “Display” and “Reminders” from Experienced |
| Settings → Data and backup | *(v3.14.0)* “Move from another app”: take over meters and readings from a file, with a preview and a backup first, for administrators only and not in the demo ([Move from another app](../anleitungen/umzug.md)); CSV export (spreadsheet in the default language or format 1), backup & restore with stored backups, sample data, receipts (storage limit); link to the annual report | Beginner; moving at every level, administrators only; receipts with “Technology and connections” |
| Settings → Access and security | “Security check” (does the web server serve `data/`?, proxy header, open operation without a host list), sign-in with “Sign out everywhere”, “Users and roles”, embedding, “Host names” | Technology and connections |
| Settings → Calculation | with a warning: regression, forecast model, anomaly and recommendation thresholds, CO₂ factors (since v3.1.0 with “CO₂ avoided by PV”), CO₂ price, corrected defaults | Expert |
| Settings → System | version, licence, “Support Energietracker”, system diagnostics | Technology and connections |
| Household → Meters | every meter in one place, filter per utility (§12) | Beginner |
| Household → People | “People in the household”: add, rename and delete names for “Responsible”, also without sign-in ([Users in the household](../anleitungen/benutzer.md#people-in-the-household-v390)) | Beginner |
| Household → Building | living area, building type, heated basement, hot water; “Details for letters”; “Home and hot water”; “Own reference values” (for the benchmark); water reference values with the number of people in the household | Beginner; “Own reference values” and “Water reference values” from Experienced |
| Household → Utilities | active utilities (since v3.1.0 including heat), “Metering concept” (assistant, below), all billing dates in one card, “Counting advance payments” (below), physical constants (gas factors, heating threshold), calorific values and tank warning, own flexibility values, “Photovoltaics” (assumed self-consumption of plug-in solar) | Beginner; counting advance payments, physical constants, calorific values, flexibility and Photovoltaics from Experienced |
| Connections → Reading mail and photos | the “Reading documents” card (Local \| Cloud), text recognition of meter photos, input channels | Beginner |
| Connections → Home Assistant | token, assigning meters, “Notifications to Home Assistant”, templates | Technology and connections |
| Connections → Weather data | §10 | Experienced |
| Connections → evcc | “evcc in your home network” | Technology and connections |
| Connections → Calendar | calendar subscription | Beginner |
| Connections → AI assistants | “AI assistants (MCP)”, admins only (below) | Technology and connections |
| Connections → Keys | API keys for scripts, admins only | Technology and connections |
| Connections → Home network security | “Connections in the home network”: your own root certificate, “do not verify” | Technology and connections |

Each page saves through a bar at the bottom ("Discard" · "Save") that appears
only after a change. Leaving the page with unsaved changes asks first.

**Cards in a grid (v3.4.0):** every sub-page lays all its cards out in one
grid — three columns on the Mac, two or one on the iPad, one on the iPhone.
Narrow cards (such as “Active utilities” with the checkboxes in two columns,
“Language & country”, “Sign-in & access”) sit side by side and aligned at the
top; wide cards with tables (physical constants, data export, backup, API
keys, users and roles, system diagnostics, “Meters and templates for Home
Assistant”) span the full width at the end of the page. The Home Assistant
integration is split for this: status and token in a narrow card, meter
aliases and YAML templates in a wide one; likewise “Sign-in & access”
(narrow) and “API keys for scripts” (wide). Number fields in wide cards are at
most 12 rem wide.

**Support Energietracker (v3.4.0, GitHub #28):** under System, next to “About
Energietracker”, a small card links to Buy Me a Coffee
(`buymeacoffee.com/bingerminger`, opens a new tab). Support is voluntary; the
app stays the same and nothing depends on it.

**Saying thanks (v3.10.0):** When the app has just helped, a quiet line with
the same text and link appears now and then: when “Check a bill” finds a
deviation while comparing with the bill (verdict “check”; the line sits with
some space at the end of the result, and it is left out if the deviation may
come from gaps in your own data: time without a reading or contract, missing
prices), when you mark an appointment as done before its due date (under “To
do” or in the appointments) and when the annual report is done, that is after
printing or “save as PDF” or after “Download annual report” (not already when
opening it, not on paper). At most once a quarter per device: after a note, at least 92 days pass
before the next one. Never in the demo and never as a dialog that covers
anything. “Don’t show again” switches it off, as does the setting *Show the
note about supporting* under Settings → Display and reminders
([`support_hint`](einstellungen.md#support-v3100)).

**Since v2.13.0:** 18 more fields carry a hint on what they do. The card of
billing dates lists the **PV feed-in** (its remuneration is calculated up to
the billing date); heating oil and pellets are gone there — they have no
advances and therefore no billing date, the fields had no effect. Under Expert
the forecast models carry names instead of keys, and the **forecast band
width** can be set (effective since v2.8.0, until now only via the API). The
Home Assistant card links the guide in the matching language.

**Counting advance payments (v3.13.0, Household → Utilities):** one choice for
all contracts, from Experienced. **“Pro rata by day (default)”** counts a monthly
advance payment by the contract days in the month, as up to v3.12. **“Full
payment on the due day”** counts a full payment on every due day within the
contract; only then the field **“Due day”** (1 to 31, the last day in shorter
months) and a warning appear: whoever booked the full payment as a special
payment following the advice from v3.12.0 counts it twice after switching. The
hint below the choice works through the example from
[Balance to date](../verstehen/00-overview.md#10-balance-to-date), the ⓘ at the
title explains the advance payment. With full payments the balance card names
the next due date (“next due date: …”) as for an advance payment with a rhythm
([Settings](einstellungen.md#counting-advance-payments-v3130)).

The PDF annual report sits under Insights since v2.11.0. After demo data, backup import
or a restore the app restarts, so that sidebar, language and cache match the
new state.

**Experience level and setup (v3.2.0, Overview page):** the card
“Experience level and setup” sits at the very top. Its hint reads “Decides how much energy detail the interface
shows, not how technical you are. Every level calculates everything.” and says who the level applies to: “Applies to all
devices of this installation.” or, with sign-in, “Applies to you (…) on all
devices.” Below it the choice “Experience level” — the same as in the top bar;
it saves at once (“Level saved.”) — and one line per level on what you can do
there (since v3.7.0, wording since v3.15.0): Beginner “See what you use, what it costs and whether
the advance payment is enough. Enter readings, let the app read supplier mail,
deal with reminders.”, Experienced “Plus compare and check: tariffs and
switching, bills, analyses with weather, meter structure, tenancy.”, Expert
“All the energy detail: quarter hours and recalculation per meter, calculation
parameters, CO₂ factors, special cases of tariff and grid fee.” *(v3.15.0)* Below
that the switch **“Show technology and connections”** with “Home Assistant, AI
assistants, keys, evcc, access and system. Independent of the level.” and
“Without your own choice the switch follows the level: off for “Beginner”, on from
“Experienced”.” ([Experience levels § 4](stufen.md#4-technology-and-connections-v3150)). The
buttons **“Set up again”** (§16; your values stay), **“Guide”**
([Setup and experience levels](../einstieg/einrichtung.md)) and since v3.7.0
**“What can I do at each level?”** ([feature table](stufen.md)) close the card.

**My account (v3.2.0, Overview page):** only with sign-in and a person signed
in — **“My account: {name}”** with the role (“Admin” or “Member”). Whoever
signs in with a password changes it here with “Current password”, “New
password” (at least 8 characters) and **“Change password”**; in proxy mode it
says “Signed in through the service in front of the app; change the password
there.” instead ([Users in the household](../anleitungen/benutzer.md)).

**Language & country (v2.7.0, Region and language page):** language, country, currency
and time zone, all taking effect immediately. Since v3.1.0 there are two
language fields:

- **Your language** — applies to this browser only and is stored
  there, not on the server. The first choice, "Same as the installation (…)",
  follows the default language. So one phone in a household can show English
  and another German.
- **Default language of the installation** — the setting `language`. It
  applies to devices without a choice of their own and to everything produced
  without a device: PDF annual report, CSV files, messages to Home Assistant
  and scripts.

With sign-in and a person signed in (v3.2.0), the choice under “Language on
this device” also saves that person’s language; it then applies on all of
their devices and takes precedence over the choice in the browser.

Up to v3.0 one person switched the language for every device. When the country
changes, a dialog
shows the values the country profile would change — current and new side by
side, with the source of the CO₂ factor — and offers "Apply all", "Change
country only" or "Cancel". Since v2.7.0 the gas conversion factors accept the
calorific value in kWh/m³, MJ/m³ or GJ/Smc, with a hint for British, Italian
and Dutch bills.

Since v2.10.0: **CO₂ factors** of the energy sources with their source, all per
kWh (heating oil and pellets were labelled g/L and g/kg respectively, but
calculated per kWh; water stays per m³ and without a source), electricity **per year** as a table; **Building & efficiency** with *Heated
basement* and *Decentralised hot water*. If an installation still carries the old
default values, **"Newer default values available"** appears at the top with the
old and the new value and the button "Use the new values". If only the default
gas factor 11.5 is active, the gas factor table points this out.

**Embedding** (since v2.6.0, Access and security page): addresses allowed to embed the app,
such as a Home Assistant dashboard. The **Home Assistant integration
(F1009)** under Connections → Home Assistant — manage the API token, maintain meter aliases and copy three
ready-made templates: the REST command, the `secrets.yaml` entry and (since v2.5.3)
an automation built from the aliases that checks `has_value` before every push.
Since v3.3.0 the REST command also sends
`"timestamp": "{{ now().isoformat() }}"`, since v3.15.0 also `"day": "midnight"`. The automation sends once a day,
since v3.15.0 at 0:00 (before that 23:55); for consumption per quarter hour, switch its trigger to every 15
minutes (`time_pattern`, `minutes: "/15"`).
Since v3.1.0 **“Step 5 · Values back into Home Assistant”** follows: REST
sensors for `configuration.yaml` that query `GET /api/summary` once an hour —
per meter the balance (for utilities with a contract), the forecast for the
next 12 months and the days since the last reading. With sign-in switched on,
the `secrets.yaml` entry `energietracker_read` for an API key with scope
“Read” appears below. When the app runs under Home Assistant ingress, the
templates name `http://<container host name>` as the address instead of the
ingress address from the address bar
([Home Assistant, step 5](../anleitungen/home-assistant.md)).
*(v3.14.0)* Below the token it says **“Home Assistant last read: …”** (or that it has not read anything yet). The
“Home Assistant” row in Connections shows “active” when a token exists **or** Home Assistant has read within the last
7 days; an integration without a token thus counts as set up
([API: token](api.md#getpostdelete-apiauthtoken-f1009)).
Number fields and billing anchors are validated before saving; errors appear in
red at the field.

**Data export (CSV, v3.1.0):** above the buttons sits the choice of format:
“Spreadsheet (…, recommended)”, the spreadsheet in the default language, opens directly in
Excel or LibreOffice with the column names, decimal separator and dates of the
default language; "CSV format 1 (stable, for scripts)" stays as it has been
since version 1.1. The browser remembers the choice; both can be imported
again. Exported are the monthly overview, readings or deliveries per utility
and the temperature series ([CSV formats](api.md#csv-formats-v310)).

**Backup and restore (v2.6.0):** buttons **“Download backup”**, **“Save backup”** (on the server; *(v3.15.0)* up to
v3.14 “Save snapshot”)
and, for administrators only, **“Restore a backup…”** and **“View a sample
household”** (opens the choice of the sample household). *(v3.14.0)* **Members**
see instead of these two the sentence on who can: “Restoring a backup, bringing
back or deleting a stored backup and viewing a sample household is up to whoever
manages this installation. You can download the backup and save a backup
yourself.” *(v3.15.1)* If the file of a receipt is damaged, it is missing from the backup, everything else is in it: “Save
backup” names it right away, after that it is listed under “To do”. Before restoring, a backup is checked completely and shown as the
preview “Restore backup?” (what is restored, what stays unchanged for lack of content); a faulty
backup changes nothing and names the findings. *(v3.14.0)* **Entries without their meter or group** (for example
deliveries to a tank that no longer exists, from an older version) are not an error: the preview names them in a
notice per utility and kind of entry (“Heating oil – deliveries: 2”), they are restored unchanged, and afterwards the
“System” page lists them under “System diagnostics”. Likewise **values by older rules** (for example a reading in the
year 0150 or a note as an object): a second notice names them per utility and kind of entry (“Electricity – readings:
1”, “Settings: 1”); they are restored as saved. Up to v3.13 the app rejected such a backup, even its own. A stored
backup takes the same way, without a preview. *(v3.14.0)* After restoring, the “Getting started” list first shows
administrators **“Back in service”** (sign-ins, tokens, connections; [Getting started](../einstieg/erste-schritte.md)).
“Check connections” ticks itself off as soon as an administrator opens the “Connections” page or one of its sub-pages;
the weather location comes along unchanged and does not add an item. Below, the **“Stored backups”**
with time, occasion and size — **“Download”**, **“Restore…”** (the app saves the
current state first) or **“Delete”**. If backing up the state before fails, the app asks
whether to restore anyway. Since v3.1.0, as soon as there are receipts, a line
above the buttons reads “Receipts in the backup: 12 files, 3.4 MB of 500
MB.”; from 80 % of the limit in the warning colour with “The storage
for receipts is almost full.”

**Home and hot water (v3.1.0, Household → Building):** the card sits
between “Building & efficiency” and the water reference values. “I live” — “in
my own home” or “in a rented home”; renting adds the [Tenancy](#tenancy-v310)
page under Costs & contracts. “Heat comes from” and “Hot water is heated by” —
a choice of energy sources, first option “not specified”; “Hot water
temperature” in °C ([Settings](einstellungen.md#home-and-hot-water-v310)).

**Receipts and text recognition (v3.1.0; since v3.12.0 the receipts under Settings → Data and backup, from
Expert, the text recognition under Connections → Reading mail and photos):** two groups, not calculation
parameters. **Receipts** with “Storage for receipts, at
most” (`attachments_max_mb`). **Text recognition in the home network** with
“Model” and “Time limit”; “Service address” and “Interface” (Ollama or
“OpenAI-compatible (LM Studio, LocalAI)”) have been in the **Reading
documents** card under “Local” since v3.7.0, because the inbox uses them too.
Left empty, text recognition stays off
([Settings](einstellungen.md#text-recognition-in-the-home-network-v310),
[guide](../anleitungen/texterkennung.md)).

**Reading documents (v3.7.0; since v3.12.0 under Connections → Reading mail and photos, at every level):** the
card comes first there. The switch **Local | Cloud (experimental)** is the choice of who
reads the post in the inbox (`inbox_provider`). “Local”: address and interface
of your own service (with the sentence that they also apply to meter photos),
“Check connection”, text model and time limit per step. “Cloud”: the
“Experimental” note, provider (Claude, OpenAI, Mistral, OpenRouter, Google
Gemini, own address), key (never shown, only “Stored”), model from the service’s
list or by hand, time limit and “Switched on”. A **Save** button of its own; only
admins change the switch and the cloud fields
([Inbox](../anleitungen/posteingang.md#setting-up-reading)).

**evcc in your home network (v3.2.0; since v3.12.0 under Connections → evcc, since v3.15.0 with “Show technology and connections”):** the field **“evcc
address”** (`evcc_endpoint`) takes the address you open evcc at in the
browser, such as `http://192.168.178.30:7070` or `http://evcc.local:7070`;
only addresses in your own network. Left empty, fetching stays off — the CSV
file from evcc always works. With an address, the card “Charging sessions from
evcc” shows the button “Fetch from evcc” (§3,
[Charging sessions from evcc](../anleitungen/evcc.md)).

**Connections in the home network (v3.10.0; since v3.12.0 under Connections → Home network security, since
v3.15.0 with “Show technology and connections”):** for Home Assistant, text recognition,
reading in the home network and evcc over `https://` with self-issued
certificates. **“Own root certificate (PEM)”** is a text field for the text
from `-----BEGIN CERTIFICATE-----`; it applies in addition to the usual root
certificates, and a private key is refused. The switch **“Do not check
certificates in the home network”** is the fallback, with a warning in orange.
The system diagnostics name in the row “Own root certificates” how many apply
and whether the file from `ET_CA_FILE` can be read. Only admins change either
([Home Assistant, HTTPS with your own certificate](../anleitungen/home-assistant.md#https-with-your-own-certificate-v3100)).

![Connections in the home network](../../ui/screenshots/en/einstellungen-heimnetz.png)

**CO₂ price (v3.1.0; since v3.12.0 under Settings → Calculation):** the
group with “CO₂ price per year” — a table year → €/t with delete per row and
the fields year and €/t for adding; your own values take precedence over the
country profile —, “Scenario: CO₂ price” (default for the forecast, empty = off)
and “Scenario from year” ([Settings](einstellungen.md#co₂-price-v310)).

**Sign-in & access (v2.6.0):** shows the mode (no sign-in, password, proxy),
switches password sign-in on, changes the password or switches it off again
(with the current password) and manages **API keys** for scripts (read or
manage, plaintext once, last used). Since v3.1.0 it also lists the calendar
keys that “Subscribe in your calendar” creates after asking first (“Create
link”; scope “calendar subscription only”); revoking one ends the
subscription. Whatever is fixed by an
environment variable is only displayed here. Since v2.6.0 the Home Assistant card shows when a value
last arrived with the token and warns when sign-in is on but no token exists.
Once people have been added (v3.2.0), the fields for changing the password are
gone here; instead it says “Each person changes their password under Settings → For you →
My account.”

**People in the household (v3.9.0, Household → People):** the card
appears at every level and without sign-in too. It lists everyone with their
number; people without sign-in have **“Rename”** and **“Delete person”** (the
same dialog as under Access and security), people with sign-in the note “with sign-in” and no
buttons. Below it the field **“New person”** (placeholder “Name, e.g. Anna”)
with **“Add”**; Enter is enough, the focus then stays in the field, and the
message says “… can now be chosen under “Responsible”.” Members only see the
names. Without people it says “No people yet. Add the first one, then you can
assign reminders, meters and contracts to them.” The field for the water saving
index has since been called “Number of people”
([Users in the household](../anleitungen/benutzer.md#people-in-the-household-v390)).

![People in the household](../../ui/screenshots/en/personen.png)

**Users and roles (v3.2.0, Access and security page):** with sign-in switched on,
the card **“Users and roles”** follows “Sign-in & access”, with the
hint “Each person signs in with name and password and has their own level and
language. Everyone shares the household’s data.” — in proxy mode “… the app
knows each person by name. The first one to arrive manages.” — and the link
“Guide”. The table lists per person the name (your own row with “(you)”) and
the role as a choice of “Admin” or “Member”, which saves at once; plus
**“Reset password”** (for people with a password, “New password” in a dialog;
the person is signed out on every device) and **“Delete person”** (not on your
own row; it asks “This person will no longer be able to sign in. The
household’s data stays.”). In password mode **“Add a person”** with name, “New
password” (at least 8 characters) and role (“Member” preselected) creates a
person — “{name} can now sign in.” Before the first new person, the list only
holds the admin “admin”; the installation’s previous password belongs to
them. The last person who manages can neither be deleted nor made a member
(“At least one person must manage the installation.”). Without sign-in the
card shows, since v3.9.0, only the note that own accounts only come with
sign-in and the button **“Go to people”**; there is no second list of people
there any more.

To a **member** the Access and security page shows only “Access is managed by whoever
manages the installation. Change your own password under Settings → For you.”
What only admins may do — people, API keys and sign-in, restoring a backup or
stored backup, loading sample data, the addresses for embedding, text recognition
and evcc, since v3.9.0 the notifications to Home Assistant — the server refuses
for members with “Only someone who manages this
installation may do that.” ([Users in the household](../anleitungen/benutzer.md)).

**Notifications to Home Assistant (v3.9.0, Connections → Home Assistant):** the card
sits next to the Home Assistant integration. At the top a sentence on what is
reported and “The messages only go to your Home Assistant. Nothing leaves your
home network unless you enter an address outside it yourself.” Below it the
switch **“Send notifications”**, **“Where to?”** (Through the Supervisor, only
selectable in the Home Assistant app · Webhook in Home Assistant · Address and
token), depending on the target “Home Assistant address”, “Webhook ID” with
**“Create a new ID”** and the ready-made automation to copy, or “Token
(long-lived)”, plus “Action in Home Assistant”, **“What to report?”**
(appointments, deadlines and other items from “To do”, warnings, new documents
in the inbox) and “Daily check from” (time). After saving, the card shows
webhook ID and token only as “stored”. **“Send a test message”** checks the
target; the line below names the last delivery or why it failed. Only admins
may change it
([Home Assistant, step 6](../anleitungen/home-assistant.md#step-6--notifications-to-home-assistant-v390)).

![Notifications to Home Assistant](../../ui/screenshots/en/ha-benachrichtigungen.png)

**AI assistants (MCP) (v3.12.0, Connections → AI assistants, admins only):** three cards.
The narrow card **“AI assistants (MCP)”** sits next to the Home Assistant
cards: at the top the state (“Switched off”, “Switched on, but there is no key
yet”, “Switched on” or “Locked” when the operator has set `ET_MCP=off`; the
switch is then locked), above it, collapsed, **“What does it do for you?”** (two
sentences, six example questions with an invented answer, a link to the guide; the “New in
vX.Y” line of the demo opens the block), below it **“Switch on the AI interface”**,
**“Confirm changes in the app only”** (on by default, the sentence below says what applies,
on or off), **“Give identifiers to the AI”** and **“Give originals to the AI”**, each switch
with a sentence, and the note that an assistant passes everything it reads to its language
model, including amounts, providers, notes and the names of people responsible. The switches save at once
([Settings, AI assistants](einstellungen.md#ai-assistants-mcp-v3120)).

The wide card **“Connect an AI assistant”** has two steps. *1. Create a key:*
the AI keys (name, scope, created, last used, “Revoke” with a confirmation) and
creating one with a name and the scope **“AI read”** or **“AI read and
propose”**. The new key appears once for copying and is filled into the
templates at once; after leaving the page they show the placeholder `etk_…`
again. *2. Set up the assistant:* the address of the interface
(`…/api.php/api/mcp`, works with every web server) with “Copy address” and one expandable
template to copy each: first and expanded Open WebUI (**recommended**, the values for its
form), then, each marked **experimental**, Claude Code (the command `claude mcp add` for all
projects, plus `.mcp.json` with the environment variable `ENERGIETRACKER_KEY`), VS Code
(`.vscode/mcp.json`; VS Code asks for the key, it is not stored in the file), Cursor
(`~/.cursor/mcp.json`) and LM Studio (`mcp.json`). A sentence above says what has been
checked, with the way to give feedback. If the app runs under Home
Assistant ingress, the address contains `PORT`, with a note to open a port for
80/tcp in the app. While the interface is still off, the card says so at the
top; everything can be prepared anyway.

The wide card **“Proposals and access”** shows the **open proposals** with their
number (created, key, type, proposal with the meter in the app or the provider according to
the document, valid until) with **“Take over”** and **“Reject”**. “Take over” asks back with the whole
sentence and then records it; “Reject” names the proposal, and afterwards the assistant can no
longer take it over. If proposals are waiting, the dashboard states their number above “To do”.
Proposals of revoked keys are no longer listed. Below
it the **access log** (time, key, program, call, result, duration), newest first,
paged from 51 entries. “Refresh” reloads both. Members do not see the three
cards.

**Metering concept (v3.9.0, Household → Utilities):** the card “Metering concept” asks
“Solar, heat pump or EV charger with its own tariff?” and opens the assistant
from §12 with **“Set up metering concept”**, in the public demo too (where it
saves nothing).

![Settings with search and “For you”](../../ui/screenshots/en/einstellungen.png)

![Household → Meters: all meters in one place](../../ui/screenshots/en/haushalt.png)

![Connections: getting data, giving data, access from outside](../../ui/screenshots/en/verbindungen.png)

![Connections → AI assistants](../../ui/screenshots/en/ki-assistenten.png)

![Apply a country profile](../../ui/screenshots/en/laenderprofil.png)

![Access and security: security check, sign-in, embedding, host names](../../ui/screenshots/en/einstellungen-sicherheit.png)

---

## 12. Meters & contracts — incl. topology (F1006)

Meter/device management incl. meter swap (the device chain) and contract maintenance
(working/base price history, advances, bonuses, special payments). Since v2.5.3 the
**meter swap** requires the final reading, shows the last known reading and
summarises the swap before performing it. A **contract** needs a provider or tariff
and at least one working price; the start is prefilled with the day after the
current commitment, and the app asks before a new contract supersedes a running one. Since v2.12.0 the first price rows apply from the contract start and follow it until someone changes their date; a pre-filled row without an amount stays empty. "From start" (up to v2.11 "⇧ Start") sets a row to the contract start. The contract card counts in the right plural ("1 working price"), delete is an outlined button, and the question names the contract. Since **v3.12.0** the card of a running contract has **“Write a letter”**: a request to adjust the advance payment and a termination at the next possible date, without a note too ([Writing a letter](../anleitungen/brief-schreiben.md#2-letters-on-the-contract-card-v3120)). Since v2.9.0 the **Notice period** takes months, weeks or days, plus **Cancellation takes effect** ("automatic", "at the end of the term", "any time, at month end", "any time, to any day") and the **"Renews unless cancelled"** checkbox — clear it once you have cancelled. A meter with *Active* cleared still counts in every total, but no longer appears in the reading entry and raises no warnings. Below the unit prices of a gas contract, **"Convert a price per m³"** (v2.7.0) turns a price per m³ or Smc into ct/kWh and enters it. For oil/pellets only the tank/store
management is relevant here. When creating or editing a tank, **tank capacity** and **initial stock** are captured (instead of a cumulative meter reading), since v2.10.0 optionally the **price of the initial stock** (empty = price of the first delivery). For cumulative meters the **register digits** can be maintained since v2.6.0 — the evaluation then calculates a rollover (99,999 → 0) correctly; the device line shows them.

**Heating limit (v3.9.0):** For gas, district heating, heat, heating oil and pellets
the form has its own block with this meter’s heating limit (6 to 22 °C). Empty
means the default from the settings, shown as the placeholder. The explanation
says what the limit changes (expectation, adjustment, forecast, balance; for
tanks how deliveries are spread over the months). If the measured months give a
suggestion, it appears below with a button that enters it into the field; it is
only stored with “Save”.

**Contract list (v3.4.0):** the contracts of a utility (Costs → Contracts →
“Manage contracts”) stand in one view, backwards through time and grouped:
**Upcoming**, **Current** (renewed too), **Ended (n)** — collapsible from three
entries — and at the end **“Quotes for comparison (not counted)”** with the
shadow contracts and a link to the tariff switch. In Upcoming and Current the
latest start is on top, in Ended the latest end; a contract replaced by one
that started later counts as ended. Every card carries the status tag from the
server’s phase (as in the “Contracts & advances” table), the years
(“2024–2025”, “since 2022”) and, instead of the counts, the values that apply
today: “Unit price … ct/kWh · Standing charge … €/month · Advance payment
… €/month” — for an ended contract those of its last day, for an upcoming one
those of its first, then with “(as of …)”. The counts (“1 unit price · 1
standing charge …”) appear at the “Expert” level. Up to v3.3 the list sorted
by start only: a quote for next year stood on top as the “newest contract”,
the open-ended heat pump contract among the ended ones. In the contract dialog
the price rows (unit price, standing charge, advance payment, for district
heating capacity and metering charge, for water all price lists) also list the
newest first, and **“+ Row”** adds on top; saving still stores them in
ascending order.

**Contracts contradict each other (v3.11.0, GitHub #54):** below the data of a
card it says what the contract bills: “Superseded: applies until …” (a contract
of the same meter that started later applies from the next day) and “Renewed
since …” or “Renewed until …” (ended, continued without notice). Contract status
and billing year use the same rule. If two entries contradict each other, both
cards show a yellow note: a later contract starts more than 31 days before the
entered end of the earlier one (overlap), a later one lies entirely within an
earlier one and ends more than 31 days before it (after that the app keeps
using the later one), or a contract probably carries the tariff of another
utility (supplier, tariff and unit price like a contract of another utility, a
document the inbox assigns to another utility, or a unit price outside 0.4 to
2.5 times that of the meter’s other contracts; copy and price only count
together with an overlap or with each other). Buttons: **“Set the end of … to
…”** (the day before the later start; the entry then matches the calculation,
the figures stay) and **“Both are right”** (hides the note). The same note is a
recommendation (category contract) under “To do” and appears as a message when
saving. The calculation stays as before: the later start wins. In the
utility’s **billing year**, above the monthly chart, it says “Assumed: from …
to … the app keeps using …, although according to the entry … runs until …”
when a contract only bills by being continued while another one claims that
time, and “The advance payments are about … times the costs” when they were at
least twice as high in a closed billing year, each with “Check contracts”.

![Contracts contradict each other: note on both cards with “Set the end of … to …” and “Both are right”](../../ui/screenshots/en/vertragskonflikt.png)

![Contracts & payments of a utility, the ended ones expanded, below the quotes](../../ui/screenshots/en/zaehler-vertraege.png)

**One form grid (v3.4.0):** all dialogs — contract, meter, device replacement,
group, delivery, tank reading, period, reminder, offer, tenancy and statement —
and the “As billed” form lay out their fields in the same six-column grid:
dates and numbers narrow, text wide, notes across the full width, two columns
on the iPhone. Label, field and hint of one row line up, even when a label
wraps. Fields that belong together sit in a box with a heading; its fields have
their own surface, in dark mode too. Lists of rows (prices, bonuses, special
payments, time windows, prepayments, items) share one grid — date | amount |
extra | ✕ — with the labels only above the first row. The **contract dialog**
orders its boxes like a bill: contract → term and cancellation → unit price,
standing charge, advance payment → grid fee (§ 14a module 1 and module 3) →
bonuses → special payments → credit notes → notes at the end. The **water
contract** has the same box of special payments after its bonuses (since v3.5.0,
[#34](https://github.com/Bingerminger/energietracker/issues/34)). The module 3
time windows take “from” and “until” the same way (also “6” or “1530”, which
the app writes as 06:00 and 15:30). The **meter dialog** starts with name,
icon, role and recording, then device, structure, market location, system,
baseline dates, notes.

![Contract dialog in the form grid](../../ui/screenshots/en/vertragsdialog.png)

**Role and recording (v3.1.0):** for electricity, water, PV generation and
heat, the meter dialog has the choice **“Role”** with a hint below — it
replaces the former “Heating electricity (heat pump)” checkbox:

| Utility | Roles |
|---|---|
| Electricity | Household · Heat pump (heating electricity) — counts towards the efficiency figure · Wallbox (EV charger) |
| Water | Cold water · Hot water — the app also shows the heat needed for it · Garden |
| PV generation | Generation · Battery (charging) · Battery (discharging) |
| Heat | Home consumption · Heat pump output — does not count as heating energy, otherwise it would be counted twice next to the heating electricity |

All utilities with meter readings also get **“Recording”**: “Meter readings”
or “Consumption per period” — “for values that already come as consumption –
such as the monthly consumption information from the metering service.
Switching is possible while the meter has no data.” The meter card then
carries the tag “per period”, likewise any role other than the default. A
meter with consumption per period has no meter swap; “CSV import” opens the
import of periods for it: one line each with a month and the consumption, or
`from; to; consumption; note`, header optional, with a preview (“N periods can
be imported”); overlapping periods are skipped and reported
([Heat](../verstehen/15-waerme.md)).

**Market and metering location (v3.1.0):** except for heating oil and pellets,
the meter dialog has the fields **“Market location ID (MaLo)”** and **“Metering
location ID (MeLo)”** with the hint “For switching supplier; shown on the bill.
MaLo: 11 digits; MeLo: 33 characters starting with “DE”.” The app rejects a
wrong ID — such as a market location ID with a wrong check digit — with a
message. The market location ID appears in the switching decision under “Have
ready for switching” (§7).

**Register and parent meter (v3.9.0):** for electricity and solar feed-in the
meter dialog has the field **“Register (OBIS code)”** with suggestions (1.8.0
import, 1.8.1 import HT, 1.8.2 import NT, or 2.8.0 feed-in) and the hint to
create one meter per register with the same meter number. The meter card shows
“Register 1.8.1”. Below “Parent meter” it now says what it does: “If this meter
has its own contract, the parent meter’s contract only bills the remainder.
Without its own contract it is a breakdown.” When you create a contract on a
sub-meter, the contract dialog says in one sentence what changes on the parent
meter.

**Advance payments with a rhythm (v3.9.0):** every row of the advance payment
plan has the choice **“Rhythm”** (every month, every 2 months, every 3 months);
the amount is then “€ per due date”. If the plan came from a bill, it shows
“Due dates according to the bill: …, then yearly on the same days” below
(*v3.14.0*: if the dates do not cover a whole year, “…, then at the pace of the
plan (assumed) until you enter the new plan”; the contract card then says
“Advance payment plan ends on …: enter the new plan from the bill.”); a
different rhythm removes the dates. *(v3.14.0)* Dates without a rhythm (unequal
gaps) show the amount “per due date” instead of “/month”. The water contract also has the field
**“Waste water standing charge (€/month)”**, and its advance payment plan counts
per due date too ([water](../verstehen/03-wasser.md#advance-payments-every-two-or-three-months-v390)).

**District heating (v3.1.0):** the district heating contract dialog has two
more price lists with an effective date — **“Capacity charge”** (€ per kW and
year) and **“Metering charge”** (€ per year) — and the field group **“District
heating: connection and key figures”** with “Connected load (kW)”, “Network CO₂
factor (g/kWh)” and “Primary energy factor” plus a hint where the values are
found ([District heating](../verstehen/04-fernwaerme.md#fixed-costs-capacity-and-metering-charge-v310)).

**Group contract (v3.1.0):** for gas, electricity and district heating the
“Meter” choice in the contract dialog also lists **“Meter groups (one contract
for all)”** — every group with members. With a group, **“Unit price per meter
(e.g. peak/off-peak)”** appears: one price list with effective dates per
member, empty means the unit price above. The contract card then names “Meter
group: …” instead of the meter
([Group contract](../verstehen/13-meter-topologie.md#group-contract-v310)).

**Reduced grid fee (v3.1.0):** the electricity contract has the price list
**“Reduced grid fee (§ 14a EnWG, module 1)”** in € per year, with an effective
date ([Electricity](../verstehen/02-strom.md#controllable-consumers-v310)).

**Time-variable grid fee (v3.3.0):** after the price lists, the electricity
contract has, at the Expert level, the section **“§ 14a module 3:
time-variable grid fee”** with the hint “Standard tariff and time windows from
your grid operator’s price sheet (grid fee per kWh). A window across midnight is
two windows. Evaluated under Insights → Flexibility.” Fields: “Standard tariff
(ct/kWh)” and per time window “Quarters” (Q1–Q4 to tick, all four for a new
one), “From”, “Until (HH:MM, also 24:00)” and “ct/kWh in the window”, plus ✕
“Remove time window” and **“+ Time window”**. If standard tariff and windows
stay empty, the contract has no module 3. The app rejects invalid entries with
“Module 3 time windows invalid (…): quarters 1–4, times HH:MM with from before
until, prices 0–100 ct and a standard tariff.”
([API](api.md#contracts-time-variable-grid-fee-module-3-v330-additive)). Balance
and forecast do not change because of it.

**Credit notes from the direct marketer (v3.1.0):** the feed-in contract
dialog has the section **“Credit notes from the direct marketer”** with “From”,
“To (inclusive)” and “Amount” per row and “Add credit note”
([PV §11](../verstehen/12-pv.md#11-credit-notes-from-the-direct-marketer-v310)).

**Import monthly prices (v3.1.0):** on the card of a real contract (not for
water and feed-in), **“Import monthly prices”** reads a file
`month;ct/kWh[;standing charge]`. The preview “Apply monthly prices” names the
months (“The file contains prices for … months …”) and skipped lines; “Apply”
enters a unit price (and standing charge) per month from the first
([Electricity](../verstehen/02-strom.md#dynamic-tariffs-v310)).

**PV system and heat pump in the meter dialog (v3.1.0):** for PV generation the
field group **“PV system”** with “Plug-in solar device (balcony system, no
feed-in meter)”, “Investment (incl. VAT)”, “In operation since” and “Storage
capacity (kWh)” with hints. For heat with the role “Heat pump output” the
choice **“Heat pump electricity meter”** — electricity meters with the heat
pump role to tick.

**Feed-in in the cascade in the meter dialog (v3.10.0):** for solar feed-in,
from “Experienced” on, the field group **“Feed-in in the cascade”** with the
choice **“Feed-in register of”**: “Grid connection (feed-in to the grid)” or an
electricity meter behind another one. The meter card then carries the tag
“Register in the cascade”; the meter does not count as feed-in to the grid
([use case H](../anleitungen/anwendungsfaelle.md#feed-in-in-the-cascade)).

**Import time series (v3.1.0):** every meter card of a utility with meter
readings carries the button **“Import time series”**. The dialog “Time series
from a portal — …” shows the first lines after “Choose file” and asks for
“Header rows”, “Date (and time) column”, “Time column (if separate)”, “Value
column”, “The values are” (consumption per interval or meter readings), “Unit
of the values”, “Time stamp marks” (start or end of the interval) and “Start
value (meter reading)”. “Preview” names days, period and total; “Import”
writes and remembers the mapping per meter in the browser
([Time series from portals](../anleitungen/daten-aus-portalen.md)). Since
v3.3.0 “Import” also keeps values at 15, 30 or 60 minute intervals per quarter
hour — for Insights → Flexibility; the preview names them in a line “Plus
{count} quarter-hour values (every {N} minutes) — evaluated under Insights →
Flexibility.”

**Minimum term over 24 months (v3.1.0, by type since v3.11.0):** if the minimum
term of an electricity or gas contract ends more than 24 months after its start,
the app shows after saving the note “The minimum term is longer than 24 months.
For electricity and gas, the law does not allow a longer initial term in consumer
contracts with standard terms (§ 309 no. 9 BGB).” For district heating a note
only comes beyond ten years (§ 32 AVBFernwärmeV), for water none. The contract is
saved anyway. *(v3.15.0)* Both notes cite German law and only come with the
country Germany.

**Type of supply and origin of a price (v3.11.0):** for electricity and gas the
contract dialog asks “Type of supply” (basic supply, special contract or not
specified; shown on the bill). Below each row of energy price and standing charge,
from “Experienced”, there are “Letter dated” (date of the letter in which the
supplier changes the prices) and “VAT %” (tax rate in the price). From these the
app tells a supplier’s price change from an agreed price step and a pure tax
change.

**Meter topology:** submeters are shown indented under their parent meter, groups as
an expandable collective entry; **"Group meters"** (up to v2.11 "Merge meters")
combines several existing meters into a group — the meters stay separate, the
group shows the total. A missing selection or name appears at the field. Per
meter, the HA alias (`external_id`) can also be set here.

**CSV import with preview (v2.12.0):** choosing a file only reads it. The
preview shows each row with its effect — new, replaces the existing reading
(with the old value) or unchanged — and the checks of manual entry: decrease,
jump, order of magnitude, future, duplicate date. Conspicuous rows are always
listed, others up to 50. Only "Import N rows" writes; "Choose another file"
starts over. *(v3.13.0)* For heating meters the jump is measured by the weather as
in manual entry; the expectation for all rows comes in one request
([Meter readings → By the weather](../verstehen/11-zaehlerstaende.md#by-the-weather-v3130)).

Since v3.1.0 the import reads spreadsheets in every language of the app: column
names such as "Date", "Index" or "Lectura", dates as `DD.MM.YYYY`,
`DD/MM/YYYY`, `DD-MM-YYYY` or `YYYY-MM-DD`, "estimated" as the yes of the
language. A date with the month before the day (`01/15/2026`) is not
reinterpreted; the row is reported. The example below the file field and the
example CSV are in the interface language.

![CSV import preview](../../ui/screenshots/en/import-vorschau.png)

**Metering (v3.11.0, electricity only):** the meter dialog has the section
“Metering” with “Metering device” (conventional meter, modern metering device,
smart metering system, don’t know) and “Metering operator” (default operator,
freely chosen, don’t know); on the feed-in meter “Plant capacity (kW)”. The note
[Metering charge above the cap](../verstehen/17-rechte.md#6-metering-charge-above-the-cap)
needs both.

### Assistant “Set up metering concept” *(v3.9.0, GitHub #40)*

Reached through **“Set up metering concept”** on the meters page of
electricity and the solar utilities, through the card “Metering concept” under
Household → Utilities and through the item **“Metering concept”** of the
“Getting started” list (group Expert); since v3.14.0 the setup assistant (§16)
no longer leads there. It asks about the layout, not about the name of the metering concept,
because the names differ from one grid operator to the next. Five steps, “Step 2
of 5” in the footer:

1. **What is connected to your electricity supply?** Solar system, battery, a
   device with its own tariff (heat pump or EV charger) and “Two time-of-use
   rates (HT/NT)?” (no, on every import meter, only on the device’s meter).
   *(v3.14.0)* As long as the metering concept is not set up, the answers from
   “Energy” are prefilled (`setup_equipment`: solar, battery), with the sentence
   “Prefilled from your answers under “Energy”: …”; the roles of existing meters
   come first. A heat pump (before the electric car as an EV charger) with its
   own tariff is a **suggestion**: marked, with “Yes, with its own tariff” and
   “No, part of the household”; you only go on after an answer (or a choice of
   your own). “Energy” does not ask about tariff or meter, so nothing is created
   unasked.
2. **How are the meters connected?** Cards with a diagram: with a device on
   its own tariff “Two meters side by side”, “Sub-meter behind” and “Cascade”,
   without such a device only “One meter for everything”. Each card says in one
   sentence what each meter measures and which contract bills what.
3. **Which meters are there?** Name and meter number per position, the register
   codes filled in; you pick an existing meter instead of creating it twice, it
   then appears under its own name. A new meter gets “Installed on” (empty:
   from the start of its contract, otherwise today) and the reading at
   installation, per register with HT/NT. This reading becomes the first
   reading on the installation day; consumption counts from then on.
4. **Which contracts are there?** Start, unit price (per register with HT/NT),
   standing charge and advance; leaving it empty is fine. A running contract on
   an existing meter is shown with provider and start and stays as it is; with
   remainder billing it says “Bills only the remainder: … minus …”.
5. **What the assistant will create:** the diagram of your installation with a
   legend and the list of steps. A notice says with a date from when the
   parent meter’s contract only bills the remainder, retroactively if the new
   contract has already started, and whether a contract starts before the
   installation. “Create” makes a backup of the current state first.

The diagrams are line drawings in the colours of the utilities, light and dark;
a screen reader reads their name (“Diagram: Cascade”). Obstacles (such as a
meter with sub-meters of its own that is supposed to hang behind another)
appear in the summary; “Create” is then disabled. In the public demo the
preview is precomputed for the layout of the sample household. Any other layout
gives “In the demo the preview is only precomputed for the layout of this sample
household.”, and “Create” saves nothing
([use case H](../anleitungen/anwendungsfaelle.md#h--cascade-with-heat-pump-htnt-and-solar-v390),
[meter topology](../verstehen/13-meter-topologie.md#3-interaction--data-model)).

![Assistant “Set up metering concept”: choose the layout](../../ui/screenshots/en/messkonzept.png)

---

## 13. PV — feed-in & generation (F1005)

A dedicated view for photovoltaics: the feed-in meter (remuneration as revenue), the
generation meter, the **electricity balance** (grid import − feed-in) and the
**self-sufficiency rate/self-consumption**. Since v2.10.0 the generation shows
"Generation" and avoided CO₂ instead of "Consumption" and an emission, without a
cost tile; in the tariff switch of the feed-in, the higher remuneration comes
first. PV utilities have no default meter — anyone without a system sees no
phantom meters.

**Since v2.13.0** the feed-in speaks of remuneration throughout: the monthly
table has "Revenue" instead of "Cost" and no advance columns, the contract
table "Earned" and "Received" instead of "Consumed" and "Paid", and an open
claim is green instead of red (legend "+ credit, − reclaim"). Avoided CO₂ has
no minus in front — the word "avoided" carries the direction, as in the annual
report. Both PV utilities drop temperature and heating
degree days; anomalies and the year-on-year comparison rate less feed-in as a
decline, not as a saving.

**Energy flow (v2.16.0):** both PV pages show per month where the solar power
went — self-consumed and fed in, stacked to the generation — and as a line what
still came from the grid. The short description only adds up months with data
from all three meters.

**Battery, payback, notes (v3.1.0):** the PV generation view shows, where the
data allows:

- **“Battery {year}”** — “Charged”, “Discharged”, “Efficiency” with “Losses …
  kWh” and “Full cycles” (only with a storage capacity);
- **“Solar power per branch {year}”** *(v3.10.0, only with a feed-in register
  in the cascade)* — per branch the role (“Household”, “Heat pump (heating
  electricity)”) with the solar power used directly and the meter’s name, below
  it what it is calculated from and over how many months; if a branch is
  estimated in distributed months, ≈ stands in front of the value with the
  sentence “Of these, … months come from distributed readings …”; a note names
  months in which all readings are measured and a meter further forward still
  counted more backwards than the one behind;
- **“Payback”** — “Investment”, “Benefit so far” with “recently … a year” and
  “Paid back since” or “Paid back probably” with “about … years”, below it what
  the benefit includes and what it does not; *(v3.15.1)* with fewer than twelve months
  “extrapolated from … months”, with gaps “Without … months: electricity price
  missing.” with “Enter the unit price in the contract” or “… electricity meter not
  read.”; if no month is known, there is no amount;
- for plug-in solar without a feed-in meter “Plug-in solar: self-consumption
  assumed at …% of generation (settings).”;
- in Germany, for commissioning on or after 25 Feb 2025, the note on § 51 EEG
  (no feed-in tariff at negative wholesale prices, below 100 kW from the year
  after a smart metering system is installed).

More in [PV §7–10](../verstehen/12-pv.md#7-battery-v310).

![PV](../../ui/screenshots/en/pv.png)

---

## 14. Sign-in (v2.6.0, opt-in)

Only with sign-in switched on: a plain sign-in screen with a password field and
the note how to get back in after forgetting the password. After signing in, the
browser stays signed in for 30 days; the top bar then carries a **Sign out**
button (it also discards this browser's offline data). When a session expires,
the screen appears instead of a series of error messages. Setup and background:
[Security & network operation](../betrieb/sicherheit.md).

**Name (v3.2.0):** once people have been added under Settings → Access and security
(`named_login` in `GET /api/session`), the field **“Name”** sits above the
password, and the cursor starts there. Upper and lower case do not matter in
the name. An empty name field signs in with the installation’s previous
password as long as the first admin “admin” still exists. The note below then
reads “Forgot your password? Someone who manages this installation can reset
it under Settings → Access and security.” In proxy mode the service in front of the app
signs you in; the app recognises the person by the name it reports
([Users in the household](../anleitungen/benutzer.md)).

**Offline notice:** when data comes from the offline storage of the installed
app, the top bar shows “Offline: data as of …”. Changes without a connection
are reported as "Not saved. No connection to Energietracker."

![Sign-in](../../ui/screenshots/en/anmeldung.png)

---

## 15. Help (v2.13.0)

Reached from the footer of the sidebar, on the iPhone under "More"
(`#/help`). At the very top since v3.12.0 the link to the [setup guide](../einstieg/wegweiser.md) (`#/help/setups`), below it
since v3.14.0 **“How to set up”** (`#/help/map`, button **“Open the map”**): the process map of getting started with every
station to expand (question, answers with what they do, ⓘ), the branches (`#/help/map/u-d` jumps to the sub-map), the home
status and the three steps. **“You are here”** marks the point from the status of the home; **“Where am I?”** in the home
status opens it (`#/help/map?at=<status>`), and from there **“To the … list”** leads to the list below. The same map is in
the docs ([How to set up](../einstieg/so-richtest-du-ein.md)).
Four cards, since v3.2.0 the use cases, and the glossary:

- **Getting started:** *(rewritten in v3.14.0)* the same list as in the
  welcome, by groups (basics, experienced, expert, ways to get your values in),
  with ticks from the data; here always, also when it is hidden on the
  overview. Once the basics are in place, it says “The basics are in place.”
- **Documentation:** since v3.4.0 **“Open the handbook”** at the top (the
  index of this handbook), below it getting started, frequently asked
  questions, glossary, “Setup, example households and levels”
  ([Setup and experience levels](../einstieg/einrichtung.md)), “Use cases”
  ([Use cases](../anleitungen/anwendungsfaelle.md)), the Home Assistant guide
  and troubleshooting. All of them open **in the app** (up to v3.3 on GitHub,
  as of `main`) — in German for a German interface, otherwise in English, with
  a note when your own language is missing. A sentence below says that the
  handbook lives on your own server, matches the version and opens without
  internet access.
- **Questions and bugs:** GitHub issues and the pointer to the diagnostics
  under Settings → System, whose details a bug report needs.
- **Your data:** everything stays on your own server — no accounts, no
  advertising, no telemetry. The app talks only to Open-Meteo: for the daily
  weather sync (location rounded to about 1 km) and the place search — and,
  only if set up, to your own text recognition service in the home network
  (v3.1.0) and to evcc in your home network (v3.2.0) — and, only on request
  (“Load from SMARD” under Tariff switch), to SMARD for wholesale electricity
  prices (v3.1.0). Since v3.9.0 the card also names the notifications to Home
  Assistant (what is sent and where to) and reading in the inbox through a
  cloud service (PDF or text, after asking); both are off until someone who
  manages the installation switches them on.
- **Use cases (v3.2.0):** a card of its own between the cards above and the
  glossary, in every language of the app — the documentation exists only in
  German and English. Since v3.4.0 all seven cases of the
  [guide](../anleitungen/anwendungsfaelle.md) (A–G: shared flat with shared
  meters, smart home with Home Assistant, solar household with a heat pump,
  landlord with several units, wallbox and company car, **“District heating
  or heat?”**, **“Control with evcc or Home Assistant”**), since v3.9.0 as the
  eighth case **“Cascade with heat pump, HT/NT and solar”** (H), and **“Simple first,
  everything later”** (the experience levels), each with title, a short
  explanation and **“Read more in the handbook”** — the jump leads exactly to
  the section, in German or English. Below them **“View a sample
  household”** — it leads to the settings with “Set up again” under For you —
  and “Use cases” to the whole guide.
- **Terms:** since v3.1.0 43 entries (33 in v2.13.0) in all seven languages with a search. The ⓘ in the app
  opens the same texts; `#/help?term=hdd` jumps to a term. Since v3.1.0
  billing terms also show what the bill of the configured country calls them
  ("On your bill (France): “Mensualité”").

![Help](../../ui/screenshots/en/hilfe.png)

Since v3.11.0 the list of documentation links also leads to
[Your rights as a customer](../verstehen/17-rechte.md).

<!-- doc-claim: help-folds -->
**Since v3.14.0 the help is laid out differently** (the picture above still shows the state before):

- **Search at the top:** it searches from two characters on: this page straight away (terms, use cases, getting
  started), shortly after the whole handbook in the language of the page. The places found in the handbook appear below the
  search field, each with page, section and an excerpt. **A tap leads into the section, the word is marked there.**
- **Tiles with totals:** Getting started (how many basics are done), What Energietracker can do, Setup guide, How to
  set up, Handbook, Use cases and Terms.
- **What Energietracker can do** (`#/help/functions`): every function of the app in the groups of the menu, each row
  with what an AI assistant, Home Assistant and other connections can use of it. Search at the top, a filter per
  column, totals and groups that expand; tapping a sign shows what exactly works. The same list is a
  [page in the handbook](funktionsliste.md).
- **Sections that expand:** Getting started, Documentation, Use cases, Terms, Questions and bugs, Your data. **When
  the page opens, all of them are collapsed.** A jump (`#/help?term=hdd`, “Where am I?” to the list) and a match of
  the search open their section. “Expand all” and “Collapse all” sit next to the search.
- In the setup guide “In detail” is collapsed on opening at every level as well. The setup guide and “How to set up”
  have the search at the top; a match opens “In detail” or its station.

### Handbook in the app (v3.4.0)

`#/help/doc/<path>` shows a page of this handbook, loaded from your own server
in the version that is running — the same files as on GitHub for that tag. It
opens without internet access; pages that were open before also open without a
connection to the server (service worker).

- **Header:** “Help › Handbook” and the **Deutsch | English** switch when the
  page exists in both languages; a jump target is kept when switching.
- **Note** in French, Italian, Spanish, Portuguese and Dutch: the handbook
  exists in German and English, the app shows the English version.
- **Contents:** a collapsible table of contents of the headings (from three
  sections on); a tap jumps to the section without reloading the page.
  Since v3.14.0 it is collapsed when the page opens.
- **Sections that expand (v3.14.0):** every second-level heading is the head of a section. **When the page opens,
  all of them are collapsed,** the text before them stays open. A jump to a place (table of contents, a link from
  another page, ⓘ in the app) opens its section. Pages with fewer than two sections or fewer than 1500 characters of
  text in the sections stay open. If, before the first heading, 1500 characters of text or more follow the first
  paragraph, they sit in a section of their own, “Overview”, collapsed as well. **On paper everything is open.**
- **Search (v3.14.0):** at the top of the page. Places found are marked, their sections open, Enter jumps to the
  next one. Next to it “Expand all” and “Collapse all”.
- **Text:** headings, lists, tables, code, quotes and images as on GitHub. Wide
  tables and code blocks scroll within themselves, so the page stays as wide
  as the screen on the iPhone.
- **Links:** links within the docs, to the changes (CHANGELOG), the licence and
  the notes on security and contributing stay in the app. Other files of the
  project (roadmap, templates, sample data) open GitHub at the tag of this
  version, external pages a new tab.
- A page that does not exist says so, with the way back to the handbook; an old
  path (before v2.14.0) leads to the new page.

Every way there — Help, “Guide” at Home Assistant, setup, users, evcc and
flexibility — opens in the app. Only “Open the GitHub project”, the link in the
sidebar and the source code of the version under Settings → System still lead
to GitHub. Technical details: [Docs in the app](api.md#docs-in-the-app-get-apidocs-v340).

![Handbook in the app](../../ui/screenshots/en/handbuch.png)

---

## 16. Setup assistant (v3.2.0)

Since v3.14.0 (O6) the **“Set up”** dialog goes through the stations
**“Language” → “My home” → “Look or set up” → “Data” → “Level” → “Done”** and
then sets up utilities, meters, tenure and experience level, or loads a sample
household. Only what someone chooses is created, and only at the end. Explained
in [Setup and experience levels](../einstieg/einrichtung.md).

**When it appears** — by the state of the home (`household_state` in
`GET /api/settings`, one rule on the server):

- by itself **only in the state “new”** (nothing set up: `setup_pending`, no
  data, no more than one account, no connection) and only for administrators;
  never with a sample household, never once set up, never after restoring a
  backup, never after an update;
- on request under Settings → For you → **“Set up again”** (§11); members open
  **“My settings”** there (only language and level);
- in the **public demo**, as long as this browser has not picked a sample
  household: start screen “How would you like to start?” with “Choose a sample
  household” and “Matching my home”.

**Household with data** — first **“You already have data”** with the count
(“In the household: 3 meters, 120 readings, 2 contracts.”) and the cards
**“Continue with your data”** (completing: five stations without “Look or set
up”, only adds, switches nothing off, names before applying what stays: people,
appointments, connections), **“Start over”** (`#/settings/data?reset=1`) and,
when a sample household is loaded, **“Leave the sample household”**
(`#/settings/data?leave=1`); small “View a sample household”.

**The steps** — at the top a path bar with the stations and their names
(“Step 1 of 6 · Language”; done with a tick, now with `aria-current`), below
each answer one sentence on its effect. The footer has “Cancel” (saves
nothing), **“Continue later”** (keeps the answers on this device; next time
“Continue at step n?”), “Back” (keeps every answer) and a button with the name
of the next station as in the path bar (“Next: My home”; within a station the
next step, “Next: Energy”):

1. **“Language”** — “Which language do you speak?”, plus the country; what the
   country sets is expandable below ([Setup](../einstieg/einrichtung.md#the-steps));
   small “Restore a backup” (`#/settings/data?field=backup`).
2. **“My home”** — “How do you live?” (“Renting”, “Owner-occupied flat”, “Own
   house”) and “Energy” (heating with seven answers, electricity fixed on with
   heat pump, solar or electric car, water, solar, plug-in solar, battery,
   electric car; plug-in solar: only PV generation with the `plug_in` tick, excludes solar). For
   heating oil and wood pellets without a meter tank capacity and initial
   stock, optional (both empty: the tank comes later via the list).
   *(v3.14.0)* With heat from a heat meter, optionally “What produces the
   heat?” (preselected “I don’t know”; only while “Heat comes from” is empty).
3. **“Look or set up”** — “How would you like to start?”: **“Set up my home”**
   (*recommended*) or **“View a sample household”** (the household matching
   “My home” and the heating preselected; if none matches both, “comes closest
   to your answers”); small **“Start empty”** (no utility switched on, a stored
   empty choice).
4. **“Data”** — “Do you already have data?” (no, a backup of this app, “Move
   from another app”, “From documents”; one-time, `setup_source`) and “How do
   new values come in?” (“By hand”, “Home Assistant” — preselected in the Home
   Assistant app —, “Bills as they come”, “Decide later”; continuous,
   `setup_way`).
5. **“Level”** — the three levels with the same lines as in the settings, the
   suggestion from “My home” and “Data” is marked; after it the link **“What
   can I do at each level?”** ([feature table](stufen.md)).
6. **“Done”** — “The assistant sets up:” (household, level, new meters, a tank
   for later; when completing, the utilities that stay and the consequences)
   and the notice of new versions.

![Setup assistant: station “Look or set up”, “How would you like to start?”](../../ui/screenshots/en/einrichtung.png)

![Step “Energy” with electricity, water and wood pellets with a tank](../../ui/screenshots/en/einrichtung-zaehler.png)

Only the button at the end saves — **“Set up”**, with data **“Apply”**: first
`POST /api/household/setup` (one meter for each chosen utility without a
meter, heating oil and wood pellets with a tank when size and stock are given;
utilities that are on and have meters stay; administrators only), then the
country, the settings (`active_utilities`, `wohnverhaeltnis`, `setup_persona`,
`setup_way`, `setup_source`, `setup_pending`, notice of new versions) and the
level. Then it goes to the one-time way (Data and backup with the move, inbox),
otherwise to the continuous one (Connections → Home Assistant) or to the
overview.


| Answer | `setup_persona` | Level (suggestion) |
|---|---|---|
| “Rented” | `mieterin` | Beginner |
| “Owner-occupied flat” | `etw-fernwaerme` | Beginner |
| “Own house” | `eigenheim-klassisch` | Experienced |
| “Own house” with heat pump, solar, battery or electric car | `eigenheim-modern` | Experienced (with heat pump, solar and battery the note on “Expert”) |

*(v3.15.0)* With **“Plug-in solar”** in a rented or owner-occupied flat the
assistant suggests **“Flat with plug-in solar”** to look at, whatever the
heating; `setup_persona` stays the type of home.

**View a sample household** — two steps: **“Sample household”** (six cards
with a drawing, each naming the household’s utilities; “The sample household
brings its own utilities”) and **“Level”** (the household’s suggestion). The
button is **“View a sample household”**. If there is data already, the app
asks first; only then does it save language and level and load the household,
and cancelling saves nothing.

| Sample household | Utilities | Level |
|---|---|---|
| “Renting” (`mieterin`) | Electricity, Water, Heat | Beginner |
| “Flat with district heating” (`etw-fernwaerme`) | Electricity, District heating | Beginner |
| “Flat with plug-in solar” (`wohnung-balkonkraftwerk`) *(v3.15.0)* | Electricity, PV generation | Beginner |
| “House with gas heating” (`eigenheim-klassisch`) | Gas, Electricity, Water | Experienced |
| “House with heat pump and PV” (`eigenheim-modern`) | Electricity, PV feed-in, PV generation, Heat | Experienced |
| “Showcase” (`showcase`) | all except Heat | Expert |

**Public demo** ([bingerminger.github.io/energietracker](https://bingerminger.github.io/energietracker/demo/)):
the start screen has the language, **“Choose a sample household”** (then the
same two steps) and **“Matching my home”** (four steps: first “My home”, then
the matching sample household, preselected as in station 3, and “Level”); the
last button reloads the page with this household. The browser remembers the sample household, language and level;
“Later” shows the showcase.

---

[← Compendium index](../README.md)
