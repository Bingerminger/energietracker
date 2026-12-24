# Measuring with large amounts of data

[Deutsch](../../entwicklung/messung-grosse-daten.md) · **English**

[← Tests](tests.md) · [Compendium index](../README.md)

How long does the app take when a household reads its meters every day for ten
or twenty years — via Home Assistant, say, or a CSV import of long histories?
The measurement answers that with an invented household and sets the point
from which N1006 (caching and storage rework, see the roadmap) becomes
necessary. As of v3.7.0; print view and tank ledger: v3.13.0
([below](#v3130-print-view-and-tank-ledger)); memory: v3.14.0
([below](#v3140-memory-with-many-years-of-daily-values)).

---

## Tools

| Tool | Purpose |
|---|---|
| `tools/large-household.mjs` | builds the invented household into an empty data directory |
| `tools/measure-large-household.mjs` | builds households of different sizes, starts a server for each, measures the endpoints, with `--render` the views and with `--memory` the memory per request *(v3.14.0)* |
| `tests/large-data.test.mjs` | guards the limits in the CI (see below) |

```bash
node tools/large-household.mjs --out /tmp/et-large              # 10 years, 2 years of quarter hours
ET_DATA_DIR=/tmp/et-large php -S 127.0.0.1:8930 router.php      # to look at it
NODE_PATH=<node_modules with jsdom> node tools/measure-large-household.mjs \
  --years 5,10,20 --runs 5 --demo --render                      # tables below
node tools/large-household.mjs --out /tmp/et-tank --tank --tank-years 75   # plus a heating oil tank over 75 years
node tools/measure-large-household.mjs --years 10 --tank        # also measures the heating oil views
node tools/measure-large-household.mjs --demo --years 10,20 --memory --memory-limit 128M   # plus memory per request (v3.14.0)
```

**The household** (all invented, fixed seed): gas, electricity, water, PV
generation and PV feed-in with one meter each and a reading on **every day** up
to yesterday, daily temperatures for the same period, one contract per calendar
year for gas, electricity and water, a feed-in tariff over 20 years and, for
the last two full calendar years, quarter hours for electricity, PV generation
and PV feed-in (sum per day = reading) plus market prices. Ten years are
18,260 readings and 280,704 quarter-hour values. Not in `demo-data/`: the demo
data comes from `tools/build-personas.mjs`. *(v3.13.0)* `--tank` adds a
heating oil tank (6,000 L, filled “to full” every 1 July, a dipstick level every
quarter), `--tank-years` over more years than the rest; the temperatures before
come from a series of their own, so the household without a tank stays the same
file by file.

**Measured** on the development machine (Apple M1 Max, PHP 8.5 with the
built-in server `php -S`, Node 26): per endpoint the median of five requests
after one warm-up, response read completely.

## Result: endpoint response times

Per view the requests it waits for. The last column is the state before the
changes of this release (v3.6.0, ten years).

| View | Request | Demo data | 5 years | 10 years | 20 years | 10 years (v3.6.0) |
|---|---|---:|---:|---:|---:|---:|
| Overview | Summary | 67 ms | 199 ms | 403 ms | 876 ms | 1.13 s |
| Overview | Dates (90 days) | 53 ms | 170 ms | 340 ms | 771 ms | 873 ms |
| Overview | Benchmark | 29 ms | 84 ms | 174 ms | 361 ms | 324 ms |
| Utility | Gas: consumption per month | 6 ms | 36 ms | 73 ms | 152 ms | 150 ms |
| Utility | Gas: contract status/balance | 7 ms | 41 ms | 83 ms | 181 ms | 260 ms |
| Utility | Electricity: consumption per month | 5 ms | 33 ms | 66 ms | 139 ms | 143 ms |
| Utility | Electricity: readings (list) | 2 ms | 5 ms | 9 ms | 17 ms | 9 ms |
| Utility | PV: self-consumption | 8 ms | 83 ms | 166 ms | 353 ms | 253 ms |
| Insights | Efficiency | 26 ms | 35 ms | 68 ms | 146 ms | 149 ms |
| Billing periods | Gas: periods per meter | 6 ms | 76 ms | 161 ms | 374 ms | 761 ms |
| Billing periods | Gas: periods of the utility | 6 ms | 76 ms | 162 ms | 370 ms | 760 ms |
| Annual report | Model (print view) | 94 ms | 215 ms | 417 ms | 901 ms | 1.59 s |
| Annual report | Model with appendix | 114 ms | 410 ms | 777 ms | 1.70 s | 3.41 s |
| Flexibility | Analysis | 12 ms | 77 ms | 75 ms | 76 ms | 71 ms |
| Flexibility | Overview tile | 7 ms | 59 ms | 57 ms | 58 ms | 53 ms |
| Forecast workshop | Gas: forecast | 6 ms | 36 ms | 71 ms | 147 ms | 147 ms |
| Forecast workshop | Gas: scenario “Cold winter” | 8 ms | 80 ms | 160 ms | 369 ms | 761 ms |

With twenty years, v3.6.0 took 3.91 s for the summary, 2.75 s for the billing
periods and 12.2 s for the annual report with appendix. Since v3.7.0 every
request grows **linearly** with the number of readings (twice the data, twice
the time); before, several grew quadratically. The quarter hours do not grow
along: one file per year, and the flexibility analysis covers one year.

## Result: views

Time from the page change until the view stands without “Loading …” — the real
app in JSDOM against the same server, without drawing the charts.

| View | Demo data | 5 years | 10 years | 20 years |
|---|---:|---:|---:|---:|
| Overview | 359 ms | 1.23 s | 2.36 s | 4.83 s |
| Utility (gas) | 77 ms | 251 ms | 452 ms | 926 ms |
| Utility (electricity) | 51 ms | 204 ms | 369 ms | 764 ms |
| Insights | 38 ms | 104 ms | 191 ms | 386 ms |
| Forecast workshop | 48 ms | 148 ms | 266 ms | 534 ms |
| Flexibility | 20 ms | 111 ms | 112 ms | 107 ms |
| Annual report (print view) | 159 ms | 429 ms | 822 ms | 1.67 s |
| Capture meter readings | 21 ms | 29 ms | 46 ms | 76 ms |

The overview makes about ten requests. `php -S` answers them one after the
other; behind nginx with php-fpm (Docker image) they run in parallel, and the
overview then stands roughly after the slowest request.

## What v3.7.0 fixed

Four small changes in `ConsumptionService` and `ContractService`, without
changing any number (the results of all meters, contract status, bill checks
and billing periods are byte-identical before and after, measured on the demo
data and on the large household):

1. **Cut days once per meter.** The monthly calculation splits every reading
   interval at contract boundaries and price dates (`segmentsBetween`) and
   rebuilt the list of all dates of all contracts each time — with daily
   readings and one contract per year that is readings × contracts. Now it
   fetches the list once (`ContractService::cutDates()`, `segmentsWithin()`);
   the bill check per row likewise.
2. **Last reading once per meter.** The contract status asks for every
   contract how far the measurements go and read all readings for it each
   time.
3. **Basis of the bill check once per meter.** The billing periods check every
   period (with the appendix every month); each check rebuilt all intervals and
   searched the daily rate of every row from the start.
4. **Daily temperatures once per request** instead of per meter and contract.

All of it only applies within one request (like the existing in-request cache
of `forMeter()`), until the next write.

## v3.13.0: print view and tank ledger

In the CI the response time of “Model (print view)” was once 4,328 ms, above
the limit of 4,170 ms (ten times the measurement). The limit stays; the print
view got faster. In addition the tank ledger (heating oil, pellets) computes
its daily series once per request. All values stay the same: old against new
byte for byte on the demo households, the messy test household and a household
with a tank, on several reference dates.

1. **Last real reading once per meter and reference date.** Since v3.12.0 the
   contract status asks, for every contract, up to when it is really measured,
   and read all readings again each time. With ten years of daily values and
   one contract per year that was more than half of the print view and almost
   half of the overview. Now like the last reading: once per request.
2. **The tank ledger in columns, once per tank and reference date.** It no
   longer keeps one row per day but one list per quantity (consumption, stock,
   average price). The request reads the temperatures once, not per tank. The
   date of a day is a text of exactly its ten characters:
   `DateTimeImmutable::format()` returns about 250 bytes per text under
   PHP 8.5, which was 7 MB per tank ledger over 75 years.
3. **Only the requested period.** Overview, recommendations and agenda need
   today's stock (`DeliveryService::stockLatest()`), the annual report the days
   from the report year on. Up to v3.12 they built the daily rows of all years
   for it. The tank ledger itself still starts at the start: stock, price and
   rate depend on all days before.

The rules are held by `TankSeriesTest` (once per tank and reference date, only
the stock, a period as a slice, about 130 bytes per day) and
`LastMeasuredOnceTest`.

**Measured** alternately old and new on the same machine, a server of its own
per round, median of three rounds of three requests each. Other processes ran
during the measurement (load 4 to 10 on 10 cores); the numbers are therefore
higher than the “10 years” column above and only comparable with each other.
The column above and the limits of the test stay unchanged.

| View · request (10 years) | v3.12 | v3.13 |
|---|---:|---:|
| Overview · Summary | 2.27 s | 1.11 s |
| Overview · Dates (90 days) | 1.87 s | 1.03 s |
| Utility · Gas: contract status/balance | 295 ms | 173 ms |
| Annual report · Model (print view) | 3.14 s | 1.36 s |
| Annual report · Model with appendix | 3.63 s | 1.86 s |
| Forecast workshop · Gas: scenario “Cold winter” | 390 ms | 206 ms |

The other eleven requests of the table above are equally fast old and new
(differences up to 5 %, within the noise of the measurement). With a heating
oil tank over ten years (`--tank`): consumption per month 30 → 23 ms, stock
13 → 12 ms, forecast 36 → 24 ms.

**A tank over 75 years** (`--tank --tank-years 75`, otherwise ten years):

| Request | v3.12 | v3.13 |
|---|---:|---:|
| Overview · Summary | 2.57 s · 134 MB | 1.32 s · 112 MB |
| Overview · Dates (90 days) | 2.07 s · 134 MB | 1.25 s · 112 MB |
| Annual report · Model (print view) | 3.28 s · 146 MB | 1.57 s · 126 MB |
| Annual report · Model with appendix | HTTP 500 · 154 MB | 2.03 s · 132 MB |
| Heating oil · Consumption per month | 186 ms · 88 MB | 145 ms · 54 MB |
| Heating oil · Stock (tank ledger) | 76 ms · 64 MB | 72 ms · 52 MB |

Time at the server as above; memory as the peak per request in a PHP process of
its own without a limit. With the server's limit (`memory_limit = 128M`), under
v3.12 the appendix failed at the server and, in a process of its own, the print
view as well (error 500); under v3.13 both get through, the appendix just at the
limit. A tank ledger over 75 years now holds about 3 MB instead of 18 MB.

**What remains:** the showcase with heating oil and pellets, carried forward to
2099 (sceptic run on v3.12.0), still needs more than 128 MB for overview,
agenda, annual report and calendar: 134 to 142 MB instead of 164 to 176 MB;
only the recommendations fit now (116 MB). The rest is no longer in the tank
but in all meters over 77 years: monthly rows (about 32 MB), temperatures
(15 MB), the degree-day grid of the heating limit (15 MB) and the daily spans
(14 MB). That belongs to N1006.

## v3.14.0: memory with many years of daily values

With the PHP default `memory_limit = 128M`, the annual report with appendix
failed with error 500 for **twenty years** of daily values for five meters, in
a second measurement the overview summary as well. Which request fails depends
on the order: the built-in server computes the requests one after another in
one process, and a request carries part of the memory of the previous one. It
was not a bug in the code.

**The tool** also measures memory since v3.14.0:

- `--memory`: a fresh server without a limit for each endpoint. It measures the
  peak per request, *used* (the allocated pieces of memory) and *reserved*
  (blocks of 2 MB, against which PHP checks the limit).
- `--memory-limit 128M`: the server's limit for the time measurement,
  otherwise the one from php.ini.
- `--root <directory>`: measures another state, such as the base of a package
  against the working copy.
- The output matches rows by view and request. Up to v3.13 it aborted when the
  sets had different numbers of endpoints (sample data with a heating oil tank,
  large household without). The status is the worst of all calls, not the last
  one.

**What v3.14.0 saves:** the day spans of the monthly calculation
(`[from, to, amount]`, kept per meter and request) carry their days as text of
exactly ten characters instead of straight from `DateTime::format()` (about
250 bytes per text under PHP 8.5). A span costs about 320 instead of
750 bytes, and with daily readings there is one span per day: for twenty years
of five meters every large request needs about 14 MB less (table). The values
stay the same, old against new byte-identical (monthly rows, contract status,
billing year, overview, annual report with appendix, workshop, tank ledger) on
the sample households, the messy test household and large households.
`CoverageSpanSizeTest` holds the rest.

Peak per request without a limit, used (reserved in brackets), in MB; five
meters with daily values, PHP 8.5 with OPcache:

| Request | 10 years v3.13 | 10 years v3.14 | 20 years v3.13 | 20 years v3.14 | Tank over 75 years v3.13 | Tank over 75 years v3.14 |
|---|---:|---:|---:|---:|---:|---:|
| Overview · summary | 54.1 (60) | 46.8 (52) | 105.2 (114) | 90.7 (98) | 95.9 (106) | 88.7 (100) |
| Overview · dates (90 days) | 54.0 (58) | 46.8 (50) | 105.2 (112) | 90.7 (98) | 95.9 (102) | 88.6 (96) |
| Annual report · model (print view) | 54.8 (74) | 47.6 (66) | 105.4 (128) | 90.9 (114) | 96.1 (116) | 88.8 (108) |
| Annual report · model with appendix | 59.2 (80) | 51.9 (72) | 105.4 (134) | 90.9 (120) | 96.1 (124) | 88.8 (114) |

The other requests need at most 46 MB used for twenty years. With 128 MB and
five calls per endpoint: under v3.13 error 500 twice for twenty years, under
v3.14 every answer 200 in three rounds, likewise for the tank over 75 years in
two rounds, with little margin to the limit. A household with more meters or
more years needs more than 128 MB.

**How much used memory works, with the tool's whole sequence** (five calls per
endpoint) under different limits; share = largest used peak without a limit ÷
limit:

| Household | State | Limit | Share | Result |
|---|---|---:|---:|---|
| 10 years | v3.14 | 80 MB | 65% | all 200 |
| 10 years, tank over 75 years | v3.14 | 136 MB | 65% | all 200 |
| 20 years | v3.14 | 136 MB | 67% | all 200 |
| 10 years, tank over 75 years | v3.14 | 128 MB | 69% | all 200 (two rounds) |
| 20 years | v3.14 | 128 MB | 71% | all 200 (three rounds) |
| 10 years | v3.14 | 72 MB | 72% | all 200 |
| 10 years | v3.14 | 64 MB | 81% | annual report (both) error 500 |
| 20 years | v3.13 | 128 MB | 82% | summary and appendix error 500 |

Up to 72% every sequence got through, from 81% not: without a limit PHP
reserves 1.28 to 1.39 times the used memory for a request (blocks of 2 MB).

**An estimate from the amount of data does not hold.** The plan was a notice in
the diagnostics when `memory_limit` gets too tight for the stored data. But the
need depends on the shape of the data: with daily values the readings count,
with long histories of many meters the monthly rows and the degree-day grid per
meter and month, with tanks the day spans of the tank ledger. A rule that fitted
the large households clearly underestimated the showcase carried forward to
2099; a second one with these parts also underestimated a household outside its
derivation. So there is no notice from the amount of data; the docs give the measured values and the
sign in the app's log ([Web server](../betrieb/webserver.md#upload-limits-and-php-memory-v310)).
*(v3.15.0)* **Measured, not estimated:** the diagnostics warn as soon as the
highest measured peak of a request in the last days (“Memory per request”)
reaches <!-- doc-claim: memory-tight -->75 %<!-- /doc-claim --> of today's limit;
up to 72 % every sequence above got through, from 81 % on it did not. A raised
limit ends the warning.
The **75 years** of the showcase remain a known limit.

## v3.14.0: Results across requests (N1006)

Since v3.14.0 **the app keeps the monthly values of every meter** between two
requests in `data/cache/` ([Web server](../betrieb/webserver.md#results-across-requests-v3140)).
Overview, deadlines, benchmark and PV no longer compute them each on their own.
**The values stay the same:** old against new byte-identical at all endpoints of
the table above and, per meter, at the views of the utility, at the sample
households, the messy and the edge household, with cache, without cache and
after a change between two requests.

**Measured** with `--cache aus|kalt|warm` (off: `ET_CACHE=off`; cold: emptied
before every request; warm: the warm-up run fills it), alternating old and new,
two rounds at ten years (the mean), one at twenty. Beforehand the tool requests
the summary once: the first time it creates the installation's ID, and after
every write the app keeps nothing for two seconds. Other processes ran during
the measurement (load 2 to 6 on 10 cores); the figures are only comparable with
each other. The “10 years” column above and the bounds of the test stay
unchanged.

| Request | 10 years old | 10 years cold | 10 years warm | 20 years old | 20 years cold | 20 years warm |
|---|---:|---:|---:|---:|---:|---:|
| Overview · summary | 1.19 s | 1.20 s | 680 ms | 3.37 s | 3.43 s | 1.67 s |
| Overview · dates (90 days) | 1.08 s | 1.08 s | 565 ms | 3.05 s | 3.15 s | 1.38 s |
| Overview · benchmark | 425 ms | 434 ms | 8 ms | 1.59 s | 1.63 s | 14 ms |
| Utility · gas: consumption per month | 170 ms | 172 ms | 37 ms | 594 ms | 603 ms | 77 ms |
| Utility · gas: contract status/balance | 186 ms | 190 ms | 60 ms | 662 ms | 670 ms | 154 ms |
| Utility · PV: self-consumption | 300 ms | 312 ms | 10 ms | 859 ms | 864 ms | 18 ms |
| Billing periods · gas: periods per meter | 320 ms | 319 ms | 183 ms | 1.17 s | 1.23 s | 676 ms |
| Annual report · model (print view) | 1.41 s | 1.39 s | 894 ms | 3.85 s | 3.90 s | 2.17 s |
| Annual report · model with appendix | 1.92 s | 1.91 s | 1.37 s | 5.60 s | 5.78 s | 4.02 s |
| Sum of all 17 requests | 8.14 s | | 4.29 s | 24.5 s | | 11.4 s |

- **Warm** the summary answers 43 % faster at ten years and 51 % at twenty; the
  sum of all requests drops by 47 and 54 %. Readings (list) and flexibility
  compute no monthly values and stay the same.
- **Cold** (the first request after a change) keeping costs up to 3 %.
- **Cache off** is as fast as old (differences up to 2 %, measurement noise).
- **Memory per request** (without a limit, used): warm at most 0.2 MB more than
  old (summary at twenty years 90.9 instead of 90.7 MB), allocated the same,
  except the appendix at ten years with one block more (74 instead of 72 MB);
  where the monthly values carry the request, clearly less (benchmark at twenty
  years 11.8 instead of 42.6 MB). Cold like old. The kept rows store their keys
  only once per form; otherwise a hit lay about 1 MB above the computation.
  With `memory_limit = 128M` all requests answered 200 at twenty years
  (three rounds each, cold and warm).
- **What the cache does not save:** balance, billing year and annual report
  still read all readings and compute their basis per request (bill check,
  advances); that is why the annual report with appendix stays the slowest
  request.

## v3.15.0: Restoring a backup file by file

Up to v3.14 the app read a backup as one text, decoded it with `json_decode` and every receipt once more with
`base64_decode`: about **two and a half times** the backup in memory. Since v3.15.0 it reads in pieces of 1 MiB; the
pots go through `json_decode` as before, each receipt is only measured and, after the check, read again from its place
in the file and written (API reference, “Receipts in the backup”). The snapshot before it writes each receipt in pieces
of 768 KiB.

Measured on 21 Dec 2026 with the showcase and made-up PDFs of 1 MiB each, peak per request (allocated memory, as PHP
checks the limit), same installation:

| PDFs (backup) | Way | v3.14 (base) 128 / 512 / 768 MB | v3.15.0, Mac | v3.15.0, Docker image, one core |
|---|---|---|---|---|
| 50 (70 MB) | upload | abort / 173 MB / 173 MB | 6 to 8 MB | 6 to 12 MB, 5 to 9 s |
| 50 (70 MB) | file on the server | abort / 169 MB / 169 MB | 10 MB | 10 to 16 MB, 1 s |
| 200 (280 MB) | upload | `413` (limit 256 MB) | 6 to 8 MB | 6 to 12 MB, 6 to 18 s |
| 200 (280 MB) | file on the server | abort / abort / 671 MB | 10 MB | 10 MB, 3 s |
| 500 (700 MB) | upload | `413` (limit 256 MB) | 6 to 10 MB, 39 to 48 s (see below) | 6 to 12 MB, 11 to 26 s |
| 500 (700 MB) | file on the server | abort with all three | 10 MB, 5 to 14 s | 16 MB, 8 s |

- Each limit of 128, 512 and 768 MB gave the same figures; memory no longer depends on the receipts. Pots and
  quarter-hour series still go through `json_decode` at once (with many years of daily values that counts, above).
- “Upload” means dry run and restore; in the image also with missing receipt files, which the second pass writes from
  the request body. “File on the server” is a stored backup (`…/snapshots/{name}/restore`).
- Mac: `php -S` (PHP 8.6). Uploads of 700 MB that took longer than about 60 s under heavy load of the machine ended
  without an answer (curl without a status line, no entry of the app); the cause is not clear. With less load, dry run
  and restore went through (39 and 48 s, peak 6 and 10 MB, all 501 PDFs). The Docker image (nginx and PHP-FPM,
  `--cpus=1`) accepted every upload.
- The times in the image include the upload over the Docker Desktop network; the computing share is the smaller one.
- The test `BackupLargeRestoreTest` holds this: six PDFs of 9 MiB (backup about 72 MB) with `memory_limit = 32M`,
  uploaded and as a stored backup.

## What remains — and the threshold for N1006

Open, because there is no small and safe change:

- **Every request reads the files again.** Ten years of daily readings are a
  JSON file of 0.7 to 1 MB per meter; every request reads and decodes it. Since
  v3.14.0 the requests share the monthly values of the meters
  ([above](#v3140-results-across-requests-n1006)), but not the readings and the
  basis of balance and billing year.
- Home Assistant polls the summary every few minutes; the browser asks before
  every view (since v3.14.0 `Cache-Control: private, no-cache` with `ETag`,
  `304` without a change; until v3.13 `max-age=300`).

**Threshold:** N1006 becomes necessary as soon as the **summary
(`/api/summary`) takes longer than 300 ms on the development machine**. On a
NAS or a Raspberry Pi expect three to five times that (an assumption from the
computing power, not measured), so 1 to 1.5 s per request and a noticeably
sluggish overview. Since v3.7.0 the threshold lies at around **7.5 years of
daily readings for five meters (about 13,500 readings in the household)**;
under v3.6.0 it was about four years. With monthly readings it is practically
out of reach. Whoever imports many years of daily values is the case N1006 is
for — measure again first with `tools/measure-large-household.mjs`, ideally
with your own number of meters (`--years`).

## The test

`tests/large-data.test.mjs` runs **in the CI**, with generous limits: every
endpoint must stay below **ten times** its value from the “10 years” column
(at least 500 ms). A GitHub runner is slower than the development machine and
fluctuates; a tight limit would be flaky, no limit at all would let a relapse
into quadratic run time through (v3.6.0: up to five times slower with ten
years, up to seven times with twenty). Without any timing it checks that every
request answers with 200 and complete data. Locally,
`ET_PERF_STRICT=1 node tests/large-data.test.mjs` checks against the measured
value plus 50 %. The reference values in the test and the “10 years” column
above must match; the test compares both.

---

[← Tests](tests.md) · [Compendium index](../README.md)
