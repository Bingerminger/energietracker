# Energietracker — Roadmap

What comes next, in plain words. The [project board](https://github.com/users/Bingerminger/projects/1)
shows what is being worked on, the [milestones](https://github.com/Bingerminger/energietracker/milestones)
where each release stands. You can suggest your own ideas any time under
[Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas).

*Auf Deutsch:* [roadmap.md](roadmap.md). For contributors: the [planning page](roadmap-planung.md) with
every open item and the rules, earlier concepts in the [archive](roadmap-archiv.md) (both in German).

**As of:** 29 Dec 2026 · **Current version:** v3.15.1

---

## Next

The order is set; dates are announced per release. A release has one theme and comes out when it is
done and tested, usually after two to four weeks.

| Version | Theme | For you | Under the hood |
|---|---|---|---|
| **v3.16.0** | **Understandable for everyone** | Long texts in the app as clear as the new help, the costs from Home Assistant as a statistic of their own, templates for moving in from common apps. | The consumption calculation moves into smaller building blocks, with unchanged figures: the base for a new attempt at the forecast by the weather. |

---

## Later

- **v4.0.0 — Several properties:** several properties and small managements in one installation,
  service charge and heating cost statements as a landlord, splitting the CO₂ price. We will ask in
  Discussions first what you need for it.
- **More countries and languages:** Austria and Switzerland come as soon as someone from there tests with a bill of
  their own ([#80](https://github.com/Bingerminger/energietracker/issues/80)); guides in more languages come with the
  countries ([#79](https://github.com/Bingerminger/energietracker/issues/79)).
- **Storage with grid and solar power (MiSpeL),** once the rules are settled, at the latest in 2027.
- **Heat pump and PV forecast by the weather:** in a preliminary study on the test household, no building block met
  its threshold set in advance, not even with a curved heating curve (#38). The notes in the app remain; a new attempt
  has no release yet.
- **Ideas without a date:** checking a switching offer against your own consumption, more countries in Europe.
  You decide what comes first: give the ideas on the
  [board](https://github.com/users/Bingerminger/projects/1/views/3) under “Accepted” a 👍, and post new ideas under
  [Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas).
- **Every year:** CO₂ price and the flat-rate electricity price, as soon as they are published.

## Deliberately not planned

- Reading smart meters ourselves: Home Assistant does that, Energietracker takes over the values.
- A cloud service with accounts: your data stays on your device.
- Controlling battery and car ourselves: evcc and Home Assistant do that.

---

## Suggest ideas, report bugs

- **Ideas** under [Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas).
  Give existing ideas a 👍 so we see what matters to many. Before each release the ideas are assessed:
  benefit for many, closeness to the bill and to understanding it, effort, privacy. Accepted ideas get a
  milestone, declined ones a short reason.
- **Bugs** as an [issue](https://github.com/Bingerminger/energietracker/issues/new/choose), ideally with
  version, steps and an invented example instead of real bills.
- **Security issues** please not in public, see [SECURITY.md](SECURITY.md).

---

## Recently released

| Version | Date | Theme |
|---|---|---|
| v3.15.1 | 29 Dec 2026 | **Bug fixes.** **For you:** comparisons with equal sides (#134, #135), the turn of the year for advances and feed-in (#136, #137, #138), unclear prices stay open in the inbox (#139, #140), backups even with a damaged receipt (#142), the workshop for groups, subsidies and long loans (#144 to #148), no consumption is lost any more (#141, #152, #153), CO₂ costs after a change of supplier (#151). |
| v3.15.0 | 24 Dec 2026 | **What can we save?** **For you:** the workshop works in three stages with your own data: what you pay today, what works without spending money and what solar, a battery, a heat pump or insulation brings, with a PDF report; assigning documents and finding them again in the archive (#123, #124); is a dynamic tariff worth it (#88) and module 1, 2 or 3 under § 14a (#89); prices in the middle of the year split the way suppliers do it; prices for the Home Assistant energy dashboard (#84), plus calendar, tasks and diagnostics (#83, #86); plug-in solar as a case of its own (#100); the grid operator’s credit in the inbox (#82, experimental); the advance payment plan for feed-in (#128). **Under the hood:** the German rules in a country module of their own, PHP 8.6. |
| v3.14.0 | 8 Dec 2026 | A new start, moving from other apps, months by the weather: start empty, look at a sample household and leave it again, start over with a backup first, meters only for the chosen utilities and a "First steps" list (#94), meters and readings from the Home Assistant history or a spreadsheet, monthly values by degree days and sun, a note when a reading from Home Assistant stays the same (#69), long histories faster, a balance that stays put at the end of a contract, the basic supply with two weeks' notice |
| v3.13.0 | 17 Nov 2026 | Battery, wall box and peak/off-peak in the forecast: feed-in by the sun, a new battery and a new wall box in the forecast, peak and off-peak as one contract (#40), the check at entry knows the season (#65), the integration from the Marketplace (formerly HACS) |
| v3.12.0 | 10 Nov 2026 | Energietracker for your AI: MCP with the origin of every figure, proposals instead of writes, the HACS integration, a new interface, the balance of meter groups (#58) |
| v3.11.0 | 4 Nov 2026 | Your rights as a customer: seven checks with a source, five letters, price changes in the inbox, contradicting contracts |
| v3.10.1 | 3 Nov 2026 | Security fixes in the Docker image |
| v3.10.0 | 3 Nov 2026 | Promised and secured: the balance in one piece, the promises from #36, #38, #40, #41 and #49, a slimmer signed image |
| v3.9.0 | 27 Oct 2026 | Every contract pays only its share: metering concepts, Home Assistant, the contract from the bill |
| v3.7.0 | 22 Oct 2026 | Mail from your supplier: reading and managing documents automatically |
| v3.6.0 | 20 Oct 2026 | What if, and as on the bill |
| v3.5.0 | 14 Oct 2026 | Who, when, where to |
| v3.4.0 | 13 Oct 2026 | Clear and secure |
| v3.3.0 | 12 Oct 2026 | What flexibility is worth |
| v3.2.0 | 09 Oct 2026 | Easy for everyone |
| v3.1.0 | 07 Oct 2026 | For every household |
| v3.0.0 | 07 Oct 2026 | Free to try |

Every change in detail: [changelog](CHANGELOG.en.md).
