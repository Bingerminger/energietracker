# Energietracker — Roadmap

What comes next, in plain words. The [project board](https://github.com/users/Bingerminger/projects/1)
shows what is being worked on, the [milestones](https://github.com/Bingerminger/energietracker/milestones)
where each release stands. You can suggest your own ideas any time under
[Discussions → Ideas](https://github.com/Bingerminger/energietracker/discussions/categories/ideas).

*Auf Deutsch:* [roadmap.md](roadmap.md). For contributors: the [planning page](roadmap-planung.md) with
every open item and the rules, earlier concepts in the [archive](roadmap-archiv.md) (both in German).

**As of:** 28 Nov 2026 · **Current version:** v3.13.0

---

## Next

The order is set; dates are announced per release. A release has one theme and comes out when it is
done and tested, usually after one to three weeks.

| Version | Theme | What it is about |
|---|---|---|
| **v3.14.0** | **Long histories, moving in and a new start** | **New: a start that begins at zero.** Start empty, look at a sample household and leave it again, start over with a backup first, meters only for the utilities your home has, and a "First steps" list from simple to detailed (#94). For this, 3.14 comes later. Many years of data stay fast, and anyone coming from another app brings their history along: an import with free column mapping and a dry run, plus the history from Home Assistant. Monthly values distribute the consumption between two readings by the weather, similar to the degree-day method suppliers use; billing and balance stay pro rata by day. The app tells you when a meter reading from Home Assistant stays the same for days (#69), and the weather sync waits when Open-Meteo is overloaded. Plus fixes to the balance of meters with consumption per period, to advance payments after moving in and to the notice period of the basic supply (always two weeks). **To be open about it: the forecast of heat pump and PV by the weather stays off.** In a preliminary study on the test household, no building block met its threshold set in advance, not even with a curved heating curve (#38). The notes in the app remain; a new attempt has no release yet. |
| **v3.15.0** | **Understandable for everyone** | Guides in French, Italian, Spanish, Portuguese and Dutch, country profiles for Austria and Switzerland. Price changes in the middle of a billing year are split the way suppliers do it (gas by degree days), in time for the first bills across 1 January 2027. |

---

## Later

- **v4.0.0 — Several properties:** several properties and small managements in one installation,
  service charge and heating cost statements as a landlord, splitting the CO₂ price. We will ask in
  Discussions first what you need for it.
- **Storage with grid and solar power (MiSpeL),** once the rules are settled, at the latest in 2027.
- **Ideas without a date:** deadlines and advance payments as a calendar and “To do” as a to-do list in Home
  Assistant, prices for the energy dashboard, checking a switching offer against your own consumption, “Is a
  dynamic tariff worth it?” with your own quarter hours, recalculating § 14a module 1 or 2, more countries in
  Europe. You decide what comes first: give the ideas on the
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
