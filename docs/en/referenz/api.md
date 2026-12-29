# API reference

**English** · [Deutsch](../../referenz/api.md)

[← Architecture](../entwicklung/architektur.md) · [Compendium index](../README.md)

All endpoints under `/api/…`. A uniform response envelope:

```json
{ "success": true,  "data": … }
{ "success": false, "error": "message in the language of the request", "code": "errors.reading.dateInvalid" }
```

*(v3.13.0)* <!-- doc-claim: error-detail --> **Field and limit machine-readable:**
a message about an input that names a field also carries its details as
`detail`, limits and lengths as numbers, for example
`errors.common.tooLong` with `detail {field, max, length}` and
`errors.common.numberOutOfRange` with `detail {field, value, min, max}`
(likewise `boolExpected`, `textExpected`, `dateOutOfRange`, `valueInvalid` …).
Up to v3.12 they were only in the translated sentence. A meter reading or
initial reading above 10¹² reports `numberOutOfRange` with the limit, no longer
“a number from 0”. <!-- /doc-claim -->

*(v3.14.0)* <!-- doc-claim: too-long-label --> **The field by its label:** the sentence of
`errors.common.tooLong` names the field as the form calls it, in the language of the
request: ““Note” is too long: 501 characters, at most 500 are allowed.” A field without a
label gets a sentence without a field name: “The text is too long: 201 characters, at most
200 are allowed.” Code, status and `detail` stay; `detail.field` is still the technical key
(`note`). Up to v3.13 the sentence named the key (““note” is too long …”). <!-- /doc-claim -->

*(v3.13.0)* <!-- doc-claim: number-text --> **Numbers as text** are read by
every write path and the backup import under the rule of their kind:

- **Meter readings** (reading, initial reading, meter swap, ingest, readings in
  the backup): a point as the decimal separator, “12.5”. **“12,5” is `400`**
  (`errors.reading.counterInvalid`, the message names the point), as since
  v2.5.3: a comma can be a thousands separator, and a reading that is silently
  off by a factor of 1000 would be worse than a loud `400`.
- **Prices, amounts, settings, temperatures** (price per reading, prices and
  amounts of a contract, payouts, settings, temperatures): a comma or a point as
  the decimal separator, “12,5” is 12.5 (up to v3.12 `400` at the contract
  price, the settings with a fixed range and temperatures). “2.405,5” and
  “2,405.5” are ambiguous and `400`.
- **Quantities per period** and some further fields (items and values of a
  bill, the service charge statement, district heating and market values of a
  contract, the VAT rate of a price, details at the meter) also read thousands
  separators like the CSV import, unchanged since v3.12. <!-- /doc-claim -->

`{utility}` is one of: `gas`, `strom`, `wasser`, `fernwaerme`, `heizoel`,
`pellets`, `pv_einspeisung`, `pv_erzeugung` and, since v3.1.0, `waerme`
(heat). As of: **234 routes**, v3.15.0 —
`ReleaseConsistencyTest` checks that every registered route appears in the
table below (German and English).

> Detailed request/response examples for the most-used endpoints are in
> [`docs/API.md`](api-beispiele.md). **This** document is authoritative for paths and
> fields.

### Status codes of all endpoints

| Code | When |
|------|------|
| `400` | Invalid input. Since v2.5.3 on every write path: a date that is not a calendar date (`2026-02-30`, text), or an amount/meter reading that is not a number. Up to v2.5.2 both were stored. Since v2.6.0 also query parameters outside their range (forecast, annual report, temperature sync). *(v3.1.0)* A receipt with the wrong content, too large, or storage full (`errors.attachment.*`) — also an upload above PHP's `post_max_size`, then with that limit in the message (`errors.attachment.size`; under `php -S` from PHP 8.6 on the server's `413` instead, see there); text recognition not set up or not in the home network (`errors.ocr.off`, `errors.ocr.notLocal`); a meter reading on a meter with consumption per period (`errors.reading.periodMeter`), overlapping periods (`errors.period.overlap`), errors in the tenancy (`errors.tenancy.*`); an invalid year for the CO₂ price (`errors.co2.yearInvalid`), errors in a supplier bill (`errors.bill.periodInvalid`, `…amountInvalid`, `…noResult`, `…noContract`), a bill check for a utility without one (`errors.billCheck.unsupportedUtility`), an invalid market or metering location ID (`errors.meter.maloInvalid`, `…meloInvalid`), a capacity charge without a connected load (`errors.contract.capacityMissing`), deleting a meter that still has periods or bills (`errors.meter.hasPeriods`, `…hasBills`); a group contract on an unsuitable group or with prices for non-members (`errors.contract.targetInvalid`), a member with its own contract in the same period (`errors.contract.groupMemberOverlap`), deleting a group with contracts (`errors.meter.groupHasContracts`), a dynamic tariff as a real contract or outside electricity (`errors.contract.dynamicShadowOnly`), an unknown price model (`errors.contract.priceModelInvalid`), monthly prices without a readable line or for water and feed-in (`errors.contract.priceImportEmpty`, `…priceImportUnsupported`), wholesale prices without values (`errors.marketPrices.noRows`), a charging record without a paying contract, without a flat rate or with invalid parameters (`errors.evReport.*`), an invalid heat pump year (`errors.heatPump.yearInvalid`), a link to an electricity meter without the heat pump role (`errors.meter.heatPumpLinkInvalid`), an invalid PV value on the meter (`errors.meter.valueInvalid`), a time series with an unsuitable mapping or without a starting reading (`errors.import.mappingInvalid`, `…anchorMissing`) — all v3.1.0. *(v3.2.0)* An unknown example household (`errors.demo.personaUnknown`); a person’s name empty or too long, an unknown role, deleting your own person (`errors.users.nameInvalid`, `…roleInvalid`, `…notSelf`), own settings without a signed-in person, the password of a person from the proxy (`errors.users.noUser`, `…proxyNoPassword`); evcc not set up or not in the home network, no finished charging sessions, a CSV without the required columns, an unknown choice for the meter readings, meter readings of several charging points (`errors.evcc.off`, `…notLocal`, `…noSessions`, `…columns`, `…countersInvalid`, `…loadpointNeeded`). *(v3.3.0)* Invalid time windows for § 14a module 3 on an electricity contract (`errors.contract.gridTouInvalid`), an ingest timestamp without a time zone or in a form other than ISO 8601 (`errors.ingest.timestampFormat`), a year outside 2018–2100 for flexibility and for fetching quarter-hour prices (`errors.flexibility.yearInvalid`). *(v3.4.0)* A host list that does not contain the name of the request (`errors.settings.hostNotListed`); a self-chosen device ID outside letters, digits, `_` and `-` (`errors.meter.idInvalid`); a backup with identifiers made of control characters, quotes, angle brackets or backslash (problem `unsafe_id:<field>` in `detail.problems`). *(v3.4.0, F1024)* A done date that is not a calendar day or lies in the future (`errors.activity.dateInvalid`), a note over 500 characters (`errors.activity.noteInvalid`, since v3.14.0 `errors.common.tooLong`), an unknown receipt (`errors.attachment.notFound`). *(v3.5.0, F1027)* Day film: a date that is not a calendar day or lies outside 2000–2100 (`errors.energyFlow.dateInvalid`), an invalid month (`errors.energyFlow.monthInvalid`). *(v3.12.0)* **Input checked in one place:** a list or an object where text or a number belongs (`errors.common.textExpected`, up to v3.11 often `500`), text where an object belongs (`errors.common.objectExpected`), a true/false value that is neither yes nor no (`errors.common.boolExpected`, so far `"nein"` counted as true), a delivery quantity or amount that is not a number (`errors.common.numberExpected`); **a date outside the years 1900 to 2100** in a reading, meter, meter swap, contract, reminder, delivery, period, bill, tenancy, metering concept and temperature (`errors.common.dateOutOfRange`; in the metering concept `errors.concept.field`, for baseline events and tank levels their own codes; so far a reading in the year 0001 brought down the overview, “To do” and the agenda), a date with a trailing line break (so far accepted); a price per reading that is not a number of 0 or more (`errors.reading.priceInvalid`; **“12,5” is now 12.5**, so far silently 12), a meter reading above 10¹²; a body announced as JSON that is not JSON (`errors.http.bodyInvalid`, so far treated as empty); at the ingest a batch whose `readings` is not a list (`errors.ingest.bodyInvalid`, so far `errors.ingest.unknownUtility`); `PATCH` of a reading or a contract to a meter that does not exist in this utility (`errors.common.meterNotFound`, so far `200`). **The same check on the remaining routes:** a list of entries (prices, advances, bonuses, special payments, bill items) given as text, a number or an object (`errors.common.listExpected`, so far `500` or silently empty); true/false values on a contract (`is_shadow`, `auto_renews`), a reading (`is_suspect`, `is_billing_only`, `is_verified`), meter, reminder, delivery, tenancy statement, bill and settings follow **one** rule (yes/no, true/false, 1/0, on/off; `null` and empty mean no); numbers within sensible limits (settings `errors.settings.valueInvalid`, contract amounts up to 10 million, prices, standing charges and advances from 0 `errors.contract.amountOutOfRange`, deliveries, periods, temperatures); whole numbers without decimals (notice period, reminder months, digits of the register; so far “1.5” silently became 1 and 10³⁰⁸ gave `500`); a contract end that is neither empty nor a date (`[]`, `0`, `false`; so far stored despite `500`); a bill with an unknown contract (`errors.contract.notFound`) or an unknown kind, a reminder with an unknown recurrence (`errors.common.valueInvalid`), a reading import without a recognised line (`errors.import.noRows`, so far `200` with “0 imported”); at the ingest a value that is present but not a number (`errors.reading.counterInvalid`, so far `errors.ingest.valueMissing`). A backup with such values is not imported; `detail.problems` names pot, row and field (`date_range:<field>`, `bool:<field>`, `list:<field>`, `amount:<field>`, `number:<field>`, `setting:<key>`, `counter`). *(v3.13.0)* **Free text above its maximum length** (note, name, provider, tariff, title …, list in [data model, maximum lengths](datenmodell.md#maximum-lengths-for-free-text-v3130)): `errors.common.tooLong` with `field`, `max` and `length`; nothing is ever cut (so far bills, tenancies, periods, the inbox, tank levels and baseline events cut silently). The exception is the file name of a receipt or an inbox document, which is not input into a field: above 120 characters the app shortens the stem and keeps the extension. A value above the limit from an older version stays readable; the message comes when a request sends it. The CSV import names the line (`errors.import.noteTooLong`, also in a dry run), since v3.14.0 a backup counts the entry under `outdated` and restores it as saved (up to v3.13 a problem `too_long:<field>` with `field` and `max` in `detail.problems`). *(v3.13.0)* **One rule per field for write paths, backup and stored data:** a number outside its limits on a tank (size, stock, price of the initial stock, also when changed), the initial reading of a meter (up to 10¹² like any meter reading) and the comparison value of a period (`errors.common.numberOutOfRange` with `field`, `value`, `min`, `max`); a negative amount of a delivery; gas calorific sections outside 1900 to 2100 (`errors.common.dateOutOfRange`); “hide until” of a recommendation that is not a day; a list or an object inside an entry (baseline event, tank level, bill item, fixed costs, group); `PATCH` of a contract with an empty meter (`errors.common.meterNotFound`). Switches in the address (`?dry_run=`, `?allow_without_snapshot=`, `?anonymize_activity=`) read the same rule as truth values in the body: yes/no, true/false, 1/0, on/off; any other value is `errors.common.boolExpected` (so far only `1` counted, `?dry_run=true` really imported). |
| `401` | `/api/ingest` with a token set but a missing or wrong bearer header. *(v2.6.0)* With sign-in switched on: any non-public route without a session or API key (`errors.auth.required`); wrong password, since v3.2.0 also an unknown name (`errors.auth.wrongPassword`). *(v3.1.0)* A calendar key on any route other than `/api/calendar.ics`, a `read` or `admin` key as `?token=` in the calendar link. |
| `403` | *(v2.5.3)* Writing request (`POST`/`PUT`/`PATCH`/`DELETE`) from the browser of a **foreign** website — checked via `Sec-Fetch-Site`, falling back to `Origin` against `Host`. Requests without these headers (Home Assistant, curl, scripts) are not affected. *(v2.6.0)* Writing request with a read-only key (`errors.auth.readOnlyKey`), *(v3.15.0)* likewise with a key `read_todo` on every route except `POST /api/todo/done`. *(v3.2.0)* A member on a route for admins only (`errors.auth.adminOnly`) — [People in the household](#people-in-the-household-v320). |
| `404` | Unknown route or unknown record. Since v2.6.0 consistently also for records addressed in the URL (up to v2.5.3 partly 400). *(v3.1.0)* Also an unknown period (`errors.period.notFound`), tenancy (`errors.tenancy.notFound`), statement (`errors.tenancy.statementNotFound`) or supplier bill (`errors.bill.notFound`). *(v3.2.0)* An unknown person (`errors.users.notFound`). *(v3.3.0)* An unknown quarter-hour series (`errors.intervals.notFound`). *(v3.4.0)* A page or image of the documentation outside the allowlist (`errors.docs.notFound`; for an old path with `detail.moved_to`); a history entry (`errors.activity.notFound`) or an agenda event (`errors.activity.eventNotFound`) that does not exist (any more). *(v3.12.0)* `DELETE` of an unknown meter (`errors.meter.notFound`) or of a day without a temperature (`errors.temperature.notFound`); so far `200` with `deleted: true`. |
| `405` | *(v2.6.0)* Known path, wrong method — with an `Allow` header. `HEAD` is answered like `GET`, `OPTIONS` with `204` and `Allow`. Up to v2.5.3: `404`. |
| `409` | *(v2.6.0)* The safety snapshot before an import/restore failed (`errors.backup.snapshotFailed`) — possible anyway with `?allow_without_snapshot=1`. Password or sign-in mode are fixed by the environment. *(v3.2.0)* A person’s name is taken (`errors.users.nameTaken`), the last admin would become a member or be deleted (`errors.users.lastAdmin`), the first admin’s password is fixed by the environment (`errors.auth.passwordFixed`). *(v3.4.0)* Ticking off with an `occurrence` that no longer applies — for example after a changed contract end (`errors.activity.occurrenceChanged`). |
| `413` | *(v3.4.0)* Body larger than allowed (`errors.http.tooLarge`) — checked against `Content-Length` before reading: routes reachable without sign-in (`POST /api/ingest`, `POST /api/session`) 1 MB, receipts, filing into the inbox (`POST /api/inbox`) and the imports (`…/import-csv`, `…/import-series`, `…/import-evcc`) 256 MB, *(v3.15.0)* backup import (`POST /api/backup/import`) 1 GB (256 MB before), all others 8 MB. A backup above `post_max_size` is answered with `413` and `errors.backup.uploadTooLarge` *(v3.15.0)*. With sign-in switched on, a request without a session comes back as `401` before that. *(v3.15.0)* From PHP 8.6 on, the built-in development server (`php -S`) answers a body above `post_max_size` itself with `413` (a page of its own in HTML, without the JSON envelope and `code`) before the app sees it ([receipts, size](#receipts-and-text-recognition-v310)). |
| `421` | *(v2.6.0)* Host name not in `ET_ALLOWED_HOSTS` (only when set; IP addresses and `localhost` are always allowed). *(v3.4.0)* Likewise for the setting `allowed_hosts`; both lists apply. |
| `422` | *(v3.1.0)* PDF annual report, CO₂ letter or charging record in a language the built-in PDF fonts cannot set (`errors.report.pdfUnsupportedLanguage`) — the print view can. *(v3.4.0)* `POST /api/agenda/done` for a kind that only the data clears — “read the meter”, “service-charge statement due”, end of the price guarantee (`errors.activity.notManual`). |
| `429` | *(v2.6.0)* Sign-in locked for 5 minutes after five failures within 15 minutes (`errors.auth.locked`). *(v3.4.0)* The lock applies per device (client address; behind a proxy from `ET_TRUSTED_PROXIES` the one from `X-Forwarded-For`), after ten failures per name, after a hundred for everyone. |
| `502` | A service outside the app does not answer or answers with nothing usable — a fault on the other side, not invalid input: the place search (`errors.temperature.geocodeFailed`); *(v3.1.0)* `POST /api/ocr/reading` when your own text recognition service does not answer in time, cannot be reached or returns nothing usable (`errors.ocr.timeout`, `errors.ocr.unreachable`, `errors.ocr.badAnswer`); *(v3.1.0)* `POST /api/market-prices/sync-smard` when SMARD cannot be reached or returns no values (`errors.marketPrices.syncFailed`); *(v3.2.0)* `POST …/sync-evcc` when evcc cannot be reached or returns no list of charging sessions (`errors.evcc.unreachable`, `errors.evcc.badAnswer`); *(v3.3.0)* `POST /api/market-prices/sync-smard-intervals` when SMARD cannot be reached, a weekly package fails or there is no value for the year (`errors.marketPrices.syncQuarterHoursFailed`). |
| `503` | *(v2.5.3)* A data file is corrupt (not valid JSON). The file stays untouched; a quarantine copy `<file>.corrupt-<checksum>` is placed next to it. Up to v2.5.2 it was read as empty and overwritten on the next write. Since v3.1.0 the message is in the language of the request (up to v3.0 always German); `code` stays `errors.storage.corrupted`. *(v2.6.0)* The data comes from a **newer** version (e.g. after rolling back the image tag): all routes except `/api/health`, nothing is written (`errors.storage.dataTooNew`). `/api/health` itself answers `503` when `status` = `error`. *(v3.4.0)* The write lock has been held for more than 15 seconds (`errors.http.busy`, header `Retry-After: 5`; `ET_LOCK_WAIT_S` changes the deadline). *(v3.5.0)* The data directory is not writable and the app would have to create or migrate on start: all routes except `/api/health` (`errors.storage.notWritable`; up to v3.4 it was `500`). `/api/health` then reports `data_dir_writable: false`. *(v3.13.0)* A folder already set up that is no longer writable (another owner after a change of UID): every write path (`POST`, `PUT`, `PATCH`, `DELETE` except previews that write nothing) with `errors.storage.notWritable`, reading stays `200` (up to v3.12 writing gave `500`). The **dry run of an import** is such a preview too <!-- doc-claim: dry-run-routes -->(`?dry_run=1`, `true` or `yes` on `…/readings/import-csv`, `…/periods/import-csv`, since v3.14.0 `/api/household/import-csv`, `/api/market-prices/import-csv` and `/api/backup/import`)<!-- /doc-claim -->: it answers with its preview and writes nothing. |
| `500` | Unexpected error. Since v2.6.0 with `error_id`; the server log holds the details under the same ID. *(v3.12.0)* Also a response that cannot be written as JSON (an infinite number); so far `200` with an empty body. |

Since v2.5.3 writing requests run one after another (lock on
`data/.write.lock`): a Home Assistant push during an edit no longer loses a
change. Since v3.4.0 syncs with outside services lock only after fetching
(`POST /api/temperatures/sync-open-meteo`, `…/market-prices/sync-smard`,
`…/sync-smard-intervals`, `…/sync-evcc`), text recognition
(`POST /api/ocr/reading`) not at all; whoever waits longer than the deadline
gets `503`.

### Error codes *(v2.6.0)*

Every error response carries `code` — the catalogue key of the message
(`errors.reading.dateInvalid`, `errors.backup.invalid` …) or, for general HTTP
errors, `errors.http.*` (`badRequest`, `unauthorized`, `forbidden`,
`notFound`, `methodNotAllowed`, `unavailable`, `internal`). `error` is
translated into the language of the request (see below) and may change between
versions — **scripts evaluate `code`, never the message text.**

**Deprecated *(v3.1.0)*:** `errors.billCheck.gasOnly` is no longer sent — the
bill check exists for every utility with meter readings and a contract; a
utility without one reports `errors.billCheck.unsupportedUtility`. The key stays
in the catalogue until the next major version.

`detail` with file, line and exception type is only returned with
`ET_DEBUG=1` (up to v2.5.3 on every error, including absolute paths). Domain
details are still always returned, such as the findings of a faulty backup in
`detail.problems`.

### Language of the responses *(v3.1.0)*

Messages and labels of the API (utility names, recommendation texts, `error`)
come in **one** language per request. It is chosen in this order:

1. Header `X-ET-Language` — the interface sends the language of the device
   with every request (Settings → For you → "Your language").
2. Setting `language` — the default language of the installation.
3. `Accept-Language` — only while there is no valid setting (in practice on
   first start).

An unknown value in `X-ET-Language` does not count; the default language
applies. The browser opens downloads (PDF annual report, CSV) as a page without
this header — so they are produced in the default language, as is everything
Home Assistant and scripts fetch. A script that wants another language sends
`X-ET-Language: fr`. Every JSON response carries
`Vary: X-ET-Language, Accept-Language` so that a cache does not mix the
languages. Up to v3.0 the setting applied to every device.

### Sign-in *(v2.6.0, opt-in)*

Without sign-in (the default) the API stays open as before. When it is switched
on (Settings → Access and security → "Sign-in & access", or `ET_AUTH`), **one** of these applies to
every route:

| Way | For | Passed as |
|---|---|---|
| Session | the browser | cookie `et_session` (HttpOnly, SameSite=Strict, 30 days; since v3.4.0 sliding: a session older than one day gets a new cookie with the full duration when used) after `POST /api/session` |
| API key | scripts, other programs, Home Assistant | `Authorization: Bearer etk_…`; scope `read` (`GET` only), *(v3.15.0)* `read_todo` (“Read and tick off”: like `read`, plus only `POST /api/todo/done`) or `admin` |
| Calendar key *(v3.1.0)* | calendar apps | API key with scope `calendar`, **only** as `?token=etk_…` and **only** for `GET /api/calendar.ics` |
| Inbox key *(v3.7.0)* | shortcut “Share → Energietracker”, Home Assistant (email) | API key with scope `inbox`, as `Authorization: Bearer etk_…`, **only** for `POST /api/inbox` (any other route `401`) |
| AI key *(v3.12.0)* | AI assistants via MCP (for example VS Code, Cursor, LM Studio, Open WebUI) | API key with scope `mcp` (read) or `mcp_write` (read and propose), as `Authorization: Bearer etk_…`, **only** for `POST /api/mcp`; `mcp_write` also for `POST /api/inbox` (filing an original). Any other route `401`. At `/api/mcp` it is **always required**, even without sign-in and in proxy mode; sessions and other keys do not count there |
| Proxy | behind Authelia, Authentik, Home Assistant Ingress or similar | `ET_AUTH=proxy`, only from addresses in `ET_TRUSTED_PROXIES`. Since v3.4.0: with `ET_PROXY_USER_HEADER` exactly that header; under Home Assistant Ingress only `X-Remote-User-Id`/`X-Remote-User-Name` (person by ID); otherwise as before the first of `Remote-User`/`X-Forwarded-User`/`X-Remote-User`/`X-Remote-User-Name`/`X-Remote-User-Id` (with a warning in `GET /api/diagnostics`) |

Reachable without sign-in: `POST /api/ingest` (own token, **mandatory** once
sign-in is on), `GET|HEAD /api/health` (then only `{status, version}`),
`GET|POST|DELETE /api/session`, `GET|HEAD /api/manifest` (since v3.1.0;
contains no data), `POST /api/mcp` (since v3.12.0; always requires its own AI
key, [AI interface](#ai-interface-mcp-v3120)) and `OPTIONS`. Details:
[Security](../betrieb/sicherheit.md).

**Calendar subscription *(v3.1.0)*.** Calendar apps cannot send a header, so the
key sits in the link. So that a link in a calendar sync or a log does not open
the whole API, only a key with scope `calendar` counts there — a `read` or
`admin` key in the link gives `401`. Conversely, a calendar key opens no other
route, not even as an `Authorization` header (`401`). With a session (the
browser) or a `read`/`admin` key in the header, `/api/calendar.ics` can be
fetched like any other route.

**People and roles *(v3.2.0)*.** With sign-in, every person in the household
can have an account of their own (mode `password`: name and password; mode
`proxy`: the reported name). Admins (`admin`) may do everything; members
(`member`) record and see everything but do not change access, do not restore
data and do not change network addresses — there the app answers `403`
`errors.auth.adminOnly`. Without sign-in and with an API key there is no
person; a request may then do what it could before. Which routes only admins
reach: [People in the household](#people-in-the-household-v320).

### Stability promise *(v2.6.0)*

Whoever builds on the API — Home Assistant, scripts, own evaluations — needs a
promise about what may change. Three classes:

| Class | Scope | Promise |
|---|---|---|
| **A — interfaces for other systems** | `POST /api/ingest` (also as a batch), `GET /api/health`, `GET /api/summary` (`summary_version: 1`, v3.1.0), `GET /api/todo` (`todo_version: 1`, v3.9.0), `POST /api/todo/done` (v3.15.0), `GET /api/calendar.ics` (shape and UIDs, v3.1.0), `GET /api/calendar` (`calendar_version: 1`, v3.15.0), backup format 3.0 (`/api/backup/export`, `/api/backup/import`), CSV exports in format 1 and the CSV imports ([CSV formats](#csv-formats-v310)), master data (`meters`, `readings`, `contracts`, `deliveries`, `reminders`, `settings`, `temperatures`; since v3.1.0 `periods` including `periods.csv` and the period import, `tenancies` and `statements`), uploading and fetching receipts (`POST /api/attachments`, `GET /api/attachments/{id}`, v3.1.0), error envelope with `code` | Additive changes only. Renaming or removing only with a **major version**, announced at least one minor version earlier in the CHANGELOG under "Deprecated". Old field names stay valid as aliases. |
| **B — evaluations** | consumption, balance, forecast, tariff comparison/switch, bill check, efficiency, recommendations, PV/balance, `readings-overview`, `meters-overview` (v3.13.0), `agenda` (v3.1.0), the tenancy budget (`tenancies/{id}/budget`, v3.1.0), CO₂ price and sharing (`co2-costs`, `co2-split`, `reports/co2-split.pdf`, v3.1.0), supplier bills (`bills` including `check` and `book`, v3.1.0), the evaluations of a meter group (`meter-groups/{id}/…`, v3.1.0), the charging record (`reports/ev-charging` as JSON, CSV and PDF, v3.1.0), the seasonal performance factor (`heat-pump`, v3.1.0), the benchmark (`benchmarks/comparison`, v3.1.0), flexibility (`flexibility`, v3.3.0), the day film (`energy-flow/day`, `energy-flow/typical-day`, `energy-flow/days`, v3.5.0) | Documented fields keep their name and meaning; new ones are added. **Values** may change when a calculation is corrected — the CHANGELOG says so. |
| **C — user interface** | `session` (since v3.4.0 including `session/logout-everywhere`), `auth/token`, `auth/keys`, `backup/snapshots`, `diagnostics`, `demo`, `countries`, the receipt list and deleting (`GET /api/attachments`, `DELETE /api/attachments/{id}`) and `ocr/reading` (v3.1.0), wholesale electricity prices (`market-prices` including import and SMARD download), monthly prices from a file (`contracts/{id}/prices/import-csv`) and time series with a column mapping (`meters/{id}/import-series`, all v3.1.0), the move from another app (`household/import-csv`, v3.14.0; recognising the format `household/import-format`, v3.15.0), setting up the household and starting over (`household/setup`, `household/reset`, `meters/{id}/dependents`, v3.14.0), people (`users`, `session/me`, v3.2.0), charging sessions from evcc (`import-evcc`, `sync-evcc`, `ev-sessions`, v3.2.0), quarter-hour series (`intervals`) and wholesale prices per quarter hour (`market-prices/sync-smard-intervals`, both v3.3.0), docs in the app (`docs`, `docs/asset`, v3.4.0), history of done notices (`activity`, `agenda/done`, v3.4.0) | Built for the app's own interface; changes are possible but listed in the CHANGELOG. |

Reason: v2.0.0 silently switched `verdict` from "Nachzahlung/Erstattung" to keys
(`surcharge`/`refund`/`balanced`) — without notice. That must not happen again.

---

## 1. Full route overview

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/health` | health check: `status` ok/degraded/error, checks, last ingest (HTTP 503 on `error`); also `HEAD` |
| GET | `/api/update-check` | *(v3.6.0)* is there a newer version? `{enabled, current, latest, newer, url, checked_at}` — only with the setting `update_check`, otherwise `{enabled: false, current}` without any outgoing request; the server asks GitHub at most once a day |
| GET | `/api/session` | sign-in mode, signed in?, fixed by the environment? *(v2.6.0)*; since v3.2.0 `named_login`, `user`, `role` — [People](#people-in-the-household-v320) |
| POST | `/api/session` | sign in `{name?, password}` → session cookie *(v2.6.0; `name` since v3.2.0)* |
| DELETE | `/api/session` | sign out *(v2.6.0)*; since v3.12.0 with `Clear-Site-Data: "cache"` |
| POST | `/api/session/logout-everywhere` | *(v3.4.0)* sign out everywhere: all sessions of the signed-in person end, on every device (including this one); API keys stay; since v3.12.0 with `Clear-Site-Data: "cache"` — [People](#people-in-the-household-v320) |
| POST | `/api/session/password` | set/change the password `{password, current?}` — switches sign-in on *(v2.6.0)*; since v3.2.0 admins only |
| DELETE | `/api/session/password` | switch sign-in off `{current}` *(v2.6.0)*; since v3.2.0 admins only |
| PATCH | `/api/session/me` | *(v3.2.0)* own settings of the signed-in person `{ui_level?, language?, ui_tech?}` (*v3.15.0* `ui_tech`) — [People](#people-in-the-household-v320) |
| POST | `/api/session/me/password` | *(v3.2.0)* change your own password `{current, password}` |
| GET | `/api/users` | *(v3.2.0)* people in the household, without password hash — admins only; *(v3.6.0)* with running number `no` and `has_account`, followed by the people without sign-in from the register (`has_account: false`, `source: "none"`) |
| GET | `/api/people` | *(v3.5.0)* people for the “Responsible” choice: only `[{id, name}]`, sorted by name, for every signed-in role (read keys too); *(v3.6.0)* from the [register of people](#register-of-people-v360), without deleted ones, also without sign-in switched on (up to v3.5 `[]` then) — [Responsible](#responsible-for-reminders-v350). Class C |
| POST | `/api/users` | *(v3.2.0)* add a person `{name, password, role?}`; `201` — admins only; *(v3.6.0)* response with `no`; *(v3.9.0)* with `has_account: false` a person without sign-in `{name, role?}` (no password, response as in the list with `source: "none"`); without sign-in like every setting — card “People in the household” |
| PATCH | `/api/users/{id}` | *(v3.2.0)* change name, role or password `{name?, role?, password?}` — admins only; *(v3.6.0)* also for people without sign-in (name and role; a password gives `400` `errors.users.noAccountPassword`) — [Register of people](#register-of-people-v360) |
| GET | `/api/users/{id}/handover` | *(v3.6.0)* preview for “Delete person”: `{person: {id, name, no}, to: {id, name}\|null, open, done}` — open reminders and to whom, completed history entries — admins only; *(v3.7.0)* plus `meters`, `contracts` (responsibilities that pass over). Class C |
| DELETE | `/api/users/{id}` | *(v3.2.0)* delete a person; the last admin stays — admins only; since v3.4.0 `?anonymize_activity=1` replaces their name in the history with “former member” (response `activity_anonymized`); *(v3.6.0)* open reminders pass to the person deleting, completed items keep the name with “(deleted)” (response additionally `handed_over`, `handed_over_to`, `kept`) — [Register of people](#register-of-people-v360); *(v3.7.0)* meters and contracts too (`records_handed_over`, `records_kept`) — [Responsible](#responsible-for-meters-and-contracts-v370) |
| GET | `/api/auth/keys` | API keys (without plaintext) *(v2.6.0)*; since v3.2.0 admins only |
| POST | `/api/auth/keys` | create a key `{name, scope: read\|admin\|calendar\|inbox\|mcp\|mcp_write\|read_todo}`; plaintext once *(v2.6.0; `calendar` since v3.1.0, `inbox` since v3.7.0, `mcp` and `mcp_write` since v3.12.0, `read_todo` “Read and tick off” since v3.15.0)*; since v3.2.0 admins only |
| DELETE | `/api/auth/keys/{id}` | revoke a key *(v2.6.0)*; since v3.2.0 admins only |
| GET | `/api/diagnostics` | system status, write permissions, schema; since v3.4.0 `security` (sign-in mode, proxy header, host lists, `notices`: `proxy_header`, `open_without_hosts` with a suggested `host`); since v3.10.0 `home_tls` (own root certificates: `ca_file` `off`/`ok`/`unreadable`/`invalid`, `ca_file_certs`, `ca_settings_certs`, `system_bundle`, `insecure_local`; no path); since v3.13.0 `php_minimum` (`8.4`; tested with 8.4 to 8.6) and `php_supported` (`false` below the minimum version: a notice on the diagnostics page; `/api/health` stays unchanged); since v3.13.0 `data_issues`: values from an older version that the write paths reject today, as a list `{pot, index, id, problems, excluded}` (problem kinds as in the backup import; `excluded`: the record drops out of the calculation, otherwise the field counts as not entered); count and kinds also in `GET /api/health`; since v3.14.0 also temperatures per day and, as a notice, a tank capacity of 0 (`tank_capacity`, effect `notice`); since v3.14.0 `memory_peak`: the highest memory peak of a request in the last seven days `{peak_mb, used_mb, limit_mb, day, days}` (`peak_mb` allocated, the way PHP checks the limit; `limit_mb` null without a limit), `null` as long as no request has been measured; *(v3.15.0)* `memory_tight` `{peak_mb, limit_mb, share_pct, warn_pct}` when this peak reaches 75 % of today's limit (a warning on the diagnostics page), otherwise `null` |
| GET | `/api/utilities` | list of utilities + configuration; since v2.13.0 each with `has_contracts`, `has_advance_payment_contracts` and `accounting_kind` (`consumption`, `feed_in`, `generation`); since v3.1.0 `meter_roles` for utilities with meter roles and `supports_bill_check` (bill check available: gas, electricity, water, district heating); since v3.5.0 `has_special_payments` (special payments on the contract: gas, electricity, water, district heating — [#34](https://github.com/Bingerminger/energietracker/issues/34)); `has_advance_payment_contracts` stays without water (balance by calendar, group contract); since v3.15.0 the default of the note on a reading that stands still: `stale_alert: false` on the utility (PV feed-in) and `stale_alert_off_roles` ([Meters: `stale_alert`](#meters-stale_alert-v3150-additive)) |
| GET | `/api/manifest` | *(v3.1.0)* web app manifest in one language (`?lang=`, otherwise the device or installation language); reachable without sign-in, contains no data. Class C |
| GET | `/api/docs` | *(v3.4.0)* one page of the documentation of this release: `?path=` (`README.md`, `en/anleitungen/kalender.md`, `root/CHANGELOG.md`) → `{path, lang, mirror, root_files, markdown}`; only from the allowlist — [Docs in the app](#docs-in-the-app-get-apidocs-v340). Class C |
| GET | `/api/docs/asset` | *(v3.4.0)* one image of the documentation (`?path=ui/screenshots/…png&v=<version>`), `image/png`, since v3.12.0 also the diagrams of the setup guide (`ui/wegweiser/…svg`), `image/svg+xml`; cached as immutable with the version of this release. Class C |
| GET | `/api/settings` | settings; *(v3.6.0)* plus `assumed_keys` — [Assumed values](#assumed-values-assumed_keys-v360); *(v3.14.0)* `demo_household` (marker of the example household or `null`, read-only) — [Example households](#example-households-v320); *(v3.14.0)* `default_keys` (choices that only carry their default) — [Assumed values](#assumed-values-assumed_keys-v360); *(v3.14.0)* `restore_followup` (marker after a restore or `null`, read-only) — [Back in service](#back-in-service-after-a-restore-v3140) |
| PATCH | `/api/settings` | change settings; `frame_ancestors`, `ocr_endpoint` and `evcc_endpoint` since v3.2.0 admins only, as are `allowed_hosts` and `activity_keep_months` (v3.4.0), `language`, `country`, `currency` and `timezone` (v3.12.0), `update_check`, `location_name`, `latitude`, `longitude` and `weather_auto_fill` (v3.12.0) |
| GET | `/api/countries` | country profiles: defaults per country *(v2.7.0)*; since v3.1.0 with bill terms (`bill_terms`) and the official tariff comparison (`comparison_portal`) — see below |
| POST | `/api/settings/country` | change the country: `{"country": "AT", "profile": true}` applies the country profile, `"profile": false` only the country; only values that differ from the defaults are stored *(v3.5.0)* — see below; since v3.12.0 admins only |
| GET | `/api/settings/default-updates` | corrected defaults this installation does not use yet (CO₂, water reference) *(v2.10.0)* — see below |
| GET | `/api/temperatures` | daily temperatures (map) |
| POST | `/api/temperatures` | upsert a day |
| POST | `/api/temperatures/import-csv` | CSV import; `DD.MM.YYYY;avg;min;max`, also tab and the old double-quote format — one separator per line (v2.12.0); since v3.1.0 every export format and dates as `D/M/YYYY`, `D-M-YYYY` or ISO — [Import](#import-v310) |
| GET | `/api/geocode` | place search for the location; `?q=` (2–80 characters) — v2.12.0, see below |
| POST | `/api/temperatures/sync-open-meteo` | Open-Meteo sync; `?start=&end=&reload=1&auto=1` (v2.8.0) — see below |
| GET | `/api/temperatures/sync-status` | Is the sync waiting after “too many requests”, and until when? *(v3.14.0)* — [see below](#get-apitemperaturessync-status-v3140) |
| DELETE | `/api/temperatures/{date}` | delete a day |
| GET | `/api/meters-overview` | *(v3.13.0)* meters and meter groups of several utilities in one response; `?utilities=gas,strom` (otherwise all) — [see below](#get-apimeters-overview-v3130) |
| GET | `/api/utility/{u}/meters` | meters/tanks; *(v3.7.0)* per meter `assignee`, `assignee_id`, `assignee_former`, `assignee_deleted` — [Responsible](#responsible-for-meters-and-contracts-v370) |
| POST | `/api/utility/{u}/meters` | create; *(v3.7.0)* with `assignee_id`; since v3.1.0 with `role` and `capture` — [see below](#meters-role-capture-v310-additive) — and `malo_id`, `melo_id` ([see below](#meters-malo_id-melo_id-v310-additive)); for PV generation `plug_in`, `investment_eur`, `commissioned_on`, `battery_capacity_kwh` ([PV](#pv-battery-plug-in-solar-payback-v310-additive)), for heat `heat_pump_meter_ids` ([heat pump](#seasonal-performance-factor-of-the-heat-pump-v310)) |
| GET | `/api/utility/{u}/meters/{id}` | single |
| PATCH | `/api/utility/{u}/meters/{id}` | change; `capture` only while the meter has no data of the previous kind (v3.1.0) |
| DELETE | `/api/utility/{u}/meters/{id}` | delete; `400` while readings, deliveries, contracts or sub-meters depend on it, since v3.1.0 also periods (`errors.meter.hasPeriods`) or supplier bills (`errors.meter.hasBills`); *(v3.14.0)* with `?with_data=1` together with this data, snapshot `pre-delete-…` first, a parent meter with sub-meters stays locked — [see below](#set-up-the-household-and-start-over-v3140) |
| GET | `/api/utility/{u}/meters/{id}/dependents` | *(v3.14.0)* what hangs on the meter, as a count per kind (readings, deliveries, contracts, periods, bills, sub-meters, quarter-hour series, charging sessions, payouts), `blocked`, `deletable_with_data` |
| POST | `/api/utility/{u}/meters/{id}/replace-device` | meter swap |
| GET | `/api/utility/{u}/meter-groups` | meter groups (F1006) |
| POST | `/api/utility/{u}/meter-groups` | create a group |
| POST | `/api/utility/{u}/meter-groups/merge` | "Group meters": bundle several meters |
| PATCH | `/api/utility/{u}/meter-groups/{groupId}` | rename a group |
| DELETE | `/api/utility/{u}/meter-groups/{groupId}` | dissolve a group (members remain); since v3.1.0 `400` `errors.meter.groupHasContracts` while contracts are attached to the group |
| GET | `/api/utility/{u}/meter-groups/{id}/consumption` | *(v3.1.0)* monthly series of the group as the sum of its members, fields as for a meter — [Group contract](#group-contract-v310) |
| GET | `/api/utility/{u}/meter-groups/{id}/contract-status` | *(v3.1.0)* balance of the group contract, as for a meter |
| GET | `/api/utility/{u}/meter-groups/{id}/forecast` | *(v3.1.0)* forecast of the group; with unit prices per member using a blended price |
| GET | `/api/utility/{u}/meter-groups/{id}/tariff-switch` | *(v3.1.0)* switch decision for the group |
| GET | `/api/utility/{u}/meter-groups/{id}/bill-check` | *(v3.1.0)* bill check of the group: sections per member, fixed costs once |
| POST | `/api/metering-concept/preview` | *(v3.9.0)* “metering concept” assistant: preview from the layout (`concept`, `device`, `pv`, `battery`, `tou`, `slots`, `contracts`) → `{concept, slots, actions, problems}`; writes nothing, also with a read-only key — [see below](#set-up-a-metering-concept-v390-f1032) |
| POST | `/api/metering-concept` | *(v3.9.0)* create the same: meters, registers, groups, sub-meters and contracts through the existing services, with a snapshot first (`concept_…`); `201` `{concept, actions, created: {meters, groups, contracts}, snapshot}`. *(v3.15.0)* Admins only (members `403` `errors.auth.adminOnly`); the preview stays open to everyone |
| GET | `/api/utility/{u}/meter-groups/{id}/billing-periods` | *(v3.6.0)* billing periods of the group (members together) — [Billing periods](#billing-periods-v360) |
| GET | `/api/utility/{u}/meter-groups/{id}/heat-limit` | *(v3.9.0)* heating limit suggestion of the group, as for a meter |
| GET | `/api/utility/{u}/readings` | readings |
| POST | `/api/utility/{u}/readings` | create; since v3.1.0 with `client_ref` (same identifier on the same meter → `200` with `duplicate: true` instead of a second reading) and `attachment_id` (photo) — [see below](#readings-client_ref-attachment_id-v310-additive) |
| PATCH | `/api/utility/{u}/readings/{id}` | change; since v3.1.0 also `attachment_id` (`null` detaches the photo); moving it to a meter with consumption per period → `400` `errors.reading.periodMeter`; since v3.9.0 `is_verified` and `is_billing_only` — [see below](#readings-is_verified-is_billing_only-v390-additive) |
| DELETE | `/api/utility/{u}/readings/{id}` | delete (a photo is detached; since v3.15.0 it stays under “Documents” as not linked) |
| POST | `/api/utility/{u}/meters/{id}/readings/import-csv` | CSV bulk import; `?dry_run=1` only reads (preview, v2.12.0); since v3.1.0 headers and date formats of every language — see below |
| POST | `/api/utility/{u}/meters/{id}/import-series` | *(v3.1.0)* time series from a portal with a column mapping `{csv, mapping}`, condensed into daily values; `?dry_run=1` only reads — [Import time series](#import-time-series-v310); since v3.3.0 values at 15, 30 or 60 minute intervals additionally per quarter hour (`intervals`) |
| POST | `/api/utility/strom/meters/{id}/import-evcc` | *(v3.2.0)* charging sessions from evcc’s CSV export `{csv, counters?, loadpoint?}`, plus the wallbox meter readings; `?dry_run=1` only reads — [Charging sessions from evcc](#charging-sessions-from-evcc-v320) |
| POST | `/api/utility/strom/meters/{id}/sync-evcc` | *(v3.2.0)* the same straight from evcc in the home network (`evcc_endpoint`) `{counters?, loadpoint?}`; `?dry_run=1` only reads, `502` on errors of evcc |
| GET | `/api/utility/{u}/periods` | *(v3.1.0)* consumption per period, sorted by start; `?meter_id=` only this meter — [Consumption per period](#consumption-per-period-v310) |
| POST | `/api/utility/{u}/periods` | *(v3.1.0)* create a period `{meter_id, from, to, value}` or `{meter_id, month, value}`; `client_ref` as for readings (`200` with `duplicate: true`) |
| PATCH | `/api/utility/{u}/periods/{id}` | *(v3.1.0)* change a period |
| DELETE | `/api/utility/{u}/periods/{id}` | *(v3.1.0)* delete a period |
| POST | `/api/utility/{u}/meters/{id}/periods/import-csv` | *(v3.1.0)* periods from CSV (`month;value[;note]` or `from;to;value[;note]`); `?dry_run=1` only reads |
| **GET** | **`/api/readings-overview`** | **all active cumulative meters + last reading (F1004, v1.6.0); since v3.1.0 with `capture`, `last_period` and `role`** |
| GET | `/api/utility/{u}/meters/{id}/reading-checks` | *(v3.9.0)* check intermediate readings: readings with a common offset (`checks`), readings entered twice (`duplicates`), note on the baseline date (`level_shift`) — [Check intermediate readings](#check-intermediate-readings-v390) |
| GET | `/api/utility/{u}/meters/{id}/reading-expectation` | *(v3.13.0)* expected amount between two readings by the weather (`?from=&to=[&exclude=]`) for the question at entry — [Expectation at entry](#expectation-at-entry-v3130) |
| POST | `/api/utility/{u}/meters/{id}/reading-expectations` | *(v3.13.0)* the same expectation for many intervals in one request (`{pairs: [{from, to}, …]}` → `{expectations: […]}`), for the preview of a CSV import; writes nothing, also allowed with a read key — [Expectation at entry](#expectation-at-entry-v3130) |
| GET | `/api/utility/{u}/meters/{id}/standing-readings` | *(v3.14.0, GitHub #69)* gaps with unchanged readings from Home Assistant and, per gap, the readings “Remove unchanged readings” would delete — [Removing unchanged readings](#removing-unchanged-readings-v3140) |
| POST | `/api/utility/{u}/meters/{id}/standing-readings/remove` | *(v3.14.0)* delete the unchanged readings of one gap `{changed_on, ids?}`, with an entry in the history (undo) — [Removing unchanged readings](#removing-unchanged-readings-v3140) |
| GET | `/api/utility/{u}/deliveries` | deliveries (heating oil/pellets) |
| POST | `/api/utility/{u}/deliveries` | create |
| PATCH | `/api/utility/{u}/deliveries/{id}` | change |
| DELETE | `/api/utility/{u}/deliveries/{id}` | delete |
| GET | `/api/utility/{u}/meters/{id}/stock-history` | tank stock curve; since v2.10.0 the tank ledger with anchors and the start of the estimate — see below |
| GET | `/api/utility/{u}/contracts` | contracts; since v3.4.0 with `phase` and `values_on` per contract ([see below](#contracts-phase-values_on-v340-additive)); *(v3.7.0)* responsibility as on the meter |
| POST | `/api/utility/{u}/contracts` | create; *(v3.7.0)* with `assignee_id`; since v3.1.0 district heating with capacity and metering charges, response possibly with `warnings` — [see below](#contracts-district-heating-fixed-costs-warnings-v310-additive); for a meter group with `meter_group_id` ([Group contract](#group-contract-v310)); electricity with `grid_reduction`, price model `price_model`/`dynamic`, feed-in with `revenue_statements` ([see below](#contracts-reduced-grid-fee-price-model-credit-notes-v310-additive)); since v3.3.0 electricity with `grid_tou` ([time-variable grid fee](#contracts-time-variable-grid-fee-module-3-v330-additive)) |
| GET | `/api/utility/{u}/contracts/{id}` | single; since v3.4.0 with `phase` and `values_on` |
| PATCH | `/api/utility/{u}/contracts/{id}` | change; as when creating |
| DELETE | `/api/utility/{u}/contracts/{id}` | delete |
| POST | `/api/utility/{u}/contracts/{id}/prices/import-csv` | *(v3.1.0)* monthly prices from a file (`month;ct_kwh[;standing_charge]`), sets `price_model: "monthly"`; `?dry_run=1` only reads |
| GET | `/api/market-prices` | *(v3.1.0)* wholesale electricity prices (day-ahead DE/LU) as monthly averages, with attribution — [Wholesale prices](#wholesale-electricity-prices-and-dynamic-tariff-check-v310) |
| POST | `/api/market-prices/import-csv` | *(v3.1.0)* wholesale prices from a file (SMARD download or `YYYY-MM;€/MWh`); `?dry_run=1` only reads |
| POST | `/api/market-prices/sync-smard` | *(v3.1.0)* fetch the monthly values from SMARD — only on request |
| POST | `/api/market-prices/sync-smard-intervals` | *(v3.3.0)* fetch a year's wholesale prices per quarter hour from SMARD, `?year=` (default previous year) — only on request, `502` on SMARD errors — [Flexibility](#valuing-flexibility-v330) |
| GET | `/api/utility/{u}/consumption` | monthly consumption (utility-wide) |
| GET | `/api/utility/{u}/meters/{id}/consumption` | consumption + anomalies + regressions |
| GET | `/api/utility/{u}/meters/{id}/contract-status` | balance per contract; since v2.5.1 with `special_payments[]` (items, gas/electricity/district heating, since v3.5.0 water too); since v2.8.0 by calendar up to today, since v2.9.0 day-exact with the cancellation deadline, since v3.4.0 with `phase` — see below — and `min_term_end`, `price_guarantee_until`, `auto_renews` ([Explainers](#explainers-energy-flow-and-timeline-v340-additive)) and `successor` ([follow-on contract](#done-with-history-v340)) |
| GET | `/api/utility/{u}/meters/{id}/forecast` | forecast with uncertainty band, climate normal and warnings (v2.8.0); since v3.1.0 CO₂ price scenario `?co2_scenario_eur_t=&co2_scenario_from=` — see below |
| POST | `/api/forecast/scenario` | *(v3.6.0)* forecast workshop: calculate a scenario against the baseline (winter, room temperature, measures, tariff, model, budget); writes nothing — [see below](#post-apiforecastscenario--forecast-workshop-v360-f1031-additive) |
| POST | `/api/forecast/scenario/household` | *(v3.15.0)* workshop “whole-house calculation”: heating, electricity and PV of the house together in a normal year (heating replacement also for gas, heat pump electricity from your own contract and the PV, purchase cost, payback, sensitivity); writes nothing — [see below](#post-apiforecastscenariohousehold--whole-house-calculation-v3150) |
| POST | `/api/forecast/scenario/stages` | *(v3.15.0)* workshop in three stages: the house today, after saving, after investing (staircase, heating surfaces and hybrid, PV and battery, money month by month, search within a budget, calculation path); writes nothing — [see below](#post-apiforecastscenariostages--workshop-in-three-stages-v3150) |
| POST | `/api/forecast/scenario/stages/uncertainty` | *(v3.15.0)* how certain is it? Ranges, “pays off in x of 100 cases”, paid off after, tornado, for the choice and the proposals (Sobol with Owen scrambling); writes nothing — [see below](#post-apiforecastscenariostagesuncertainty--how-certain-is-it-v3150) |
| POST | `/api/forecast/scenario/stages/report.pdf` | *(v3.15.0)* workshop report as PDF: the same body as `/stages`, plus `detail` (`short` chapters 1 to 5, `full` everything); writes nothing — [see below](#post-apiforecastscenariostagesreportpdf--workshop-report-as-pdf-v3150) |
| GET | `/api/utility/{u}/meters/{id}/tariff-comparison` | tariff comparison real vs. shadow (retrospective); since v3.3.0 a dynamic shadow contract uses your own load profile where quarter hours exist (`dynamic_profile_months`) — [dynamic tariff check](#wholesale-electricity-prices-and-dynamic-tariff-check-v310); *(v3.15.0)* a month without a wholesale price takes the same month from one of the three previous years (counted in `dynamic_assumed_months`); if there is no price there either, it is listed in `dynamic_missing_months` and not counted (up to v3.14 silently the previous month) |
| GET | `/api/utility/{u}/meters/{id}/dynamic-tariff-check` | *(v3.15.0)* “Is a dynamic tariff worth it?” (electricity only; any other utility answers `supported: false` without offers): every dynamic offer over the last twelve full months against the billed costs, as a range. `period`, `quarter_hour_from` (country core), `attribution`, `load_months[]` (months for which loading the quarter-hour prices is worthwhile) with `load_for` (`own`: own quarter hours, `shapes`: without them for the two load shapes, otherwise `null`), *(v3.15.1, additive)* `series_missing[]` (`id`, `name`: sub-meters with their own contract or registers of the group without quarter hours; the load profile of the contract is then unknown), `metering` (MsbG price caps: `case`, `cap_eur`, `current_cap_eur`, `extra_eur_year`, `one_off_eur`), `offers[]` with `months[]` (`basis` own, month_mean, previous_year, missing, no_real; `resolution` 15 or 60), `counts`, `missing_months`, `profile` (own, own_band, unknown), `profile_band` and `totals` (`delta_eur` = dynamic − bill, positive means dearer; `…_low`/`…_high`). Read only — [Electricity](../verstehen/02-strom.md#dynamic-tariffs-v310) |
| GET | `/api/utility/{u}/meters/{id}/tariff-switch` | switching decision from the switch date; optional `?switch_date=YYYY-MM-DD` |
| GET | `/api/para14a` | *(v3.15.0)* § 14a EnWG: module 1 or 2 for a heat pump or wallbox; pre-fill from your own data, inputs as parameters, writes nothing — [see below](#get-apipara14a--module-1-or-2-v3150) |
| GET | `/api/utility/{u}/meters/{id}/bill-check` | bill verification: sections per reading and calorific-value change or price date, with costs, `?from=&to=` (F1012; up to v3.0 gas only, since v3.1.0 gas, electricity, water, district heating, otherwise 400) — [see below](#get-apiutilityumetersidbill-checkfromto-f1012-v250-all-utilities-since-v310) |
| GET | `/api/utility/{u}/meters/{id}/billing-periods` | *(v3.6.0)* billing periods of the meter from bills and settlement date, with quantity, cost, advance payments, balance; `?months=1` with a monthly series — [Billing periods](#billing-periods-v360) |
| GET | `/api/utility/{u}/billing-periods` | *(v3.6.0)* the same for the whole utility (meters without a parent meter, without consumption per period) |
| GET | `/api/utility/{u}/meters/{id}/heat-limit` | *(v3.9.0)* heating limit suggestion of the meter `{heat_limit}` as with `…/consumption?heat_limit=1`, with a suggestion also `effect` (balance and advance payment of the current contract before and after) — [Heating limit suggestion](#heating-limit-suggestion-v390) |
| GET | `/api/utility/{u}/bills` | *(v3.1.0)* supplier bills, the newest first; `?meter_id=` only this meter — [Supplier bills](#supplier-bills-v310) |
| POST | `/api/utility/{u}/bills` | *(v3.1.0)* record a bill; `201` |
| PATCH | `/api/utility/{u}/bills/{id}` | *(v3.1.0)* change a bill |
| DELETE | `/api/utility/{u}/bills/{id}` | *(v3.1.0)* delete a bill; receipts are released, a booked special payment stays in the contract |
| GET | `/api/utility/{u}/bills/{id}/check` | *(v3.1.0)* own calculation against the supplier’s: difference, verdict, reasons |
| POST | `/api/utility/{u}/bills/{id}/book` | *(v3.1.0)* book the result as a special payment in the contract (once per bill) |
| GET | `/api/feed-in-payouts` | *(v3.13.0)* feed-in payouts, by date; `?meter_id=` only this meter — [Feed-in payouts](#feed-in-payouts-v3130) |
| POST | `/api/feed-in-payouts` | *(v3.13.0)* record a payout; `201` |
| PATCH | `/api/feed-in-payouts/{id}` | *(v3.13.0)* change a payout |
| DELETE | `/api/feed-in-payouts/{id}` | *(v3.13.0)* delete a payout; response `{deleted, payout}` with the deleted entry |
| GET | `/api/benchmarks/efficiency` | efficiency class per heat source; since v2.10.0 with coverage and the certificate-style figure — see below |
| GET | `/api/benchmarks/comparison` | *(v3.1.0)* benchmark of the annual consumption against your own reference values (household electricity, heating per m²; since v3.6.0 with traffic light `rating`, water per person and missing details `missing`), `?year=` (default previous year) — [Benchmark](#benchmark-get-apibenchmarkscomparison-v310) |
| GET | `/api/heat-pump` | *(v3.1.0)* seasonal performance factor per heat pump: heat ÷ electricity per month and year, `?year=` (default previous year) — [Heat pump](#seasonal-performance-factor-of-the-heat-pump-v310) |
| GET | `/api/flexibility` | *(v3.3.0)* flexibility of a year from consumption and wholesale price per quarter hour: profile factor and advantage per electricity meter, battery, § 14a module 3; *(v3.6.0)* plus `insights` — traffic light, levers, time windows, solar power; `?year=` (default previous year), *(v3.6.0)* `?summary=1` only the result card’s number — [Flexibility](#valuing-flexibility-v330) |
| GET | `/api/intervals` | *(v3.3.0)* index of the quarter-hour series (consumption per meter, wholesale prices) |
| DELETE | `/api/intervals/{id}` | *(v3.3.0)* delete one quarter-hour series; meter readings and daily values stay |
| GET | `/api/energy-flow/days` | *(v3.5.0)* days and months with quarter-hour values of grid import, defaults for the day film — [Day film](#day-film-energy-flow-per-quarter-hour-v350) |
| GET | `/api/energy-flow/day` | *(v3.5.0)* energy flow of one day per quarter hour, `?date=YYYY-MM-DD` — [Day film](#day-film-energy-flow-per-quarter-hour-v350) |
| GET | `/api/energy-flow/typical-day` | *(v3.5.0)* typical day of a month (average per quarter hour), `?month=YYYY-MM` — [Day film](#day-film-energy-flow-per-quarter-hour-v350) |
| GET | `/api/recommendations` | statistical recommendations |
| POST | `/api/recommendations/{id}/dismiss` | hide a recommendation; `{until?}`, otherwise 30 days — since v3.4.0 with a deadline (`evidence.deadline`) at least until then; the response also has `until` and `activity_id` |
| DELETE | `/api/recommendations/{id}/dismiss` | undo hiding (v2.12.0); an ID that is not hidden is not an error |
| GET | `/api/rights` | *(v3.11.0)* notes on your rights as a customer: all findings of the checks, also outside the window; `?utility=`, `?meter_id=`, `?contract_id=`, `?bill_id=`, `?check=`, `?todo=1` — [Customer rights](#customer-rights-v3110) |
| POST | `/api/letters/render` | *(v3.11.0)* letter for a finding from a fixed template, always in German: `{finding_id, kind?, format: text\|pdf, sender, recipient, place, refs, extra}`; *(v3.12.0)* instead of the finding `utility` and `contract_id` → text (`{subject, lines, text, gaps, …}`) or PDF (DIN 5008, window envelope); writes nothing, also with a read-only key — [see below](#letter-for-a-finding-v3110) |
| GET | `/api/reminders` | appointments + due status; since v3.4.0 `last_done_by` (who did it last, from the history); since v3.5.0 per reminder `assignee`, `assignee_id`, `assignee_former` — [Responsible](#responsible-for-reminders-v350); *(v3.7.0)* `assignee_inherited` (the meter’s person when the reminder has none of its own) |
| POST | `/api/reminders` | create; since v3.5.0 optional `assignee` (name) and `assignee_id` (person); *(v3.7.0)* `utility` and `meter_id` (reminder on a meter) |
| PATCH | `/api/reminders/{id}` | change; since v2.12.0 also `last_done` (date or `null`) — for "Undo" after "Done"; since v3.5.0 `assignee`/`assignee_id` |
| DELETE | `/api/reminders/{id}` | delete |
| POST | `/api/reminders/{id}/done` | done, roll the recurrence forward; `{done_date?, note?, attachment_id?}` — since v3.4.0 with a history entry, the response also has `activity_id` |
| GET | `/api/tenancies` | *(v3.1.0)* tenancies, the most recent first — [Tenancy](#tenancy-v310) |
| POST | `/api/tenancies` | *(v3.1.0)* create a tenancy |
| PATCH | `/api/tenancies/{id}` | *(v3.1.0)* change; lists (`prepayments`, `prices`, `fixed_costs`) always whole |
| DELETE | `/api/tenancies/{id}` | *(v3.1.0)* delete together with its statements; their receipts are released |
| GET | `/api/tenancies/{id}/budget` | *(v3.1.0)* estimate for the current billing period: prepayment against expected costs; `?as_of=YYYY-MM-DD` |
| GET | `/api/tenancies/{id}/statements` | *(v3.1.0)* service charge statements, the newest first |
| POST | `/api/tenancies/{id}/statements` | *(v3.1.0)* record a statement; `apply_prices`, `apply_prepayment` take over prices and the new prepayment |
| PATCH | `/api/tenancies/{id}/statements/{sid}` | *(v3.1.0)* change a statement |
| DELETE | `/api/tenancies/{id}/statements/{sid}` | *(v3.1.0)* delete a statement; its receipts are released |
| GET | `/api/co2-costs` | *(v3.1.0)* CO₂ price in fuel per utility, `?year=` (default: previous year) — [CO₂ price and sharing](#co₂-price-and-sharing-v310) |
| GET | `/api/co2-split` | *(v3.1.0)* CO₂ costs between tenant and landlord (CO2KostAufG), `?year=` |
| GET | `/api/reports/yearly.pdf` | PDF annual report (file download; `?inline=1` shows it in the browser, v2.11.0) |
| GET | `/api/reports/yearly` | Annual report as data for the print view (v3.1.0) |
| GET | `/api/reports/co2-split.pdf` | *(v3.1.0)* letter “Refund of the landlord’s share” or check result as a PDF, `?year=`, `?inline=1` |
| GET | `/api/reports/ev-charging` | *(v3.1.0)* charging record for a company car per month, `?meter_id=&year=&method=contract\|flat[&flat_ct=]` — [Charging record](#charging-record-v310) |
| GET | `/api/reports/ev-charging.csv` | *(v3.1.0)* the same as CSV; `format`, `lang` as for the CSV exports |
| GET | `/api/reports/ev-charging.pdf` | *(v3.1.0)* the same as PDF with meter readings and a signature line; `?inline=1` |
| GET | `/api/ev-sessions` | *(v3.2.0)* stored charging sessions from evcc, newest first, `?meter_id=&year=`; with both parameters also monthly totals `monthly` — [Charging sessions from evcc](#charging-sessions-from-evcc-v320) |
| GET | `/api/agenda` | *(v3.1.0)* deadlines and dates of the next `?days=` days (default 90) plus anything overdue; source of “To do” on the dashboard — [Agenda](#get-apiagendadays90-v310); since v3.4.0 per event `occurrence`, `can_mark_done`, `done`, `title_key` |
| POST | `/api/agenda/done` | *(v3.4.0)* tick off a notice `{uid, occurrence?, done_on?, note?, attachment_id?, cancelled?}`; `201` with `{activity_id, entry, event}`, already done `200` with `duplicate: true` — [Done with history](#done-with-history-v340). Class C |
| GET | `/api/activity` | *(v3.4.0)* history of done notices, newest first; `?from=&to=` (day it was done), `?by=` (person ID or `person`, `key`, `integration`, `auto`, `none`), `?kind=` (comma-separated), `?ref=` (an identifier, for example a contract ID), `?limit=` (default 500, at most 5000). Class C |
| DELETE | `/api/activity` | *(v3.4.0)* clear the history: entries done before `?before=YYYY-MM-DD`, without a date all of them → `{deleted}` — admins only |
| GET | `/api/activity.csv` | *(v3.5.0)* the history as CSV for proof: filters as `GET /api/activity`, `?format=1\|local&lang=`; columns date, action, title, by, reason, note; without struck-through entries — [History as CSV](#history-as-csv-v350). Class C |
| POST | `/api/activity/{id}/undo` | *(v3.4.0)* undo: strikes through (`undone {at, by}`) and restores what the entry changed → the entry with `reverted` |
| PATCH | `/api/activity/{id}` | *(v3.4.0)* change the note `{note}` (up to 500 characters) |
| GET | `/api/calendar.ics` | *(v3.1.0)* the same events as a calendar subscription (iCalendar, 365 days) — [Calendar](#get-apicalendarics-v310); *(v3.7.0)* `?person=<id>` only what is assigned to this person |
| GET | `/api/summary` | *(v3.1.0)* key figures per meter for Home Assistant and scripts, `?utility=&meter=` — [Summary](#get-apisummary-v310) |
| GET | `/api/dashboard` | *(v3.15.0)* the start page in one request (class C, for the app's own interface): `?utilities=gas,strom,…` (unknown utility `400` `errors.common.unknownUtility`), `&billing=1` adds the billing years. Response `{parts: {key: {status, data} or {status, error, code}}}`; each part is the response of its own route (`consumption.<utility>`, `billing_periods.<utility>`, `efficiency`, `strom_saldo`, `pv_summary`, `summary` like `/api/summary` without ETag, `comparison`, `agenda` with 90 days, `recommendations`, `inbox`, `rights`, `reminders`, for delivery utilities `meters.<utility>` and `stock_history.<utility>.<meter>`); an error stays with its part. The single routes remain. `&parts=agenda,inbox,…` selects parts by the name before the dot (unknown `400` `errors.common.valueInvalid`), without `parts` all come; this way the sidebar asks only for its parts |
| GET | `/api/todo` | *(v3.9.0)* the “To do” list for a sensor: `count`, `overdue`, `next`, `items`; *(v3.10.0)* `soon`, `next_upcoming`; *(v3.15.0)* per item `occurrence`, `can_mark_done`, `done_means`, `done_hint` — [To do](#get-apitodo-v390) |
| POST | `/api/todo/done` | *(v3.15.0)* tick off one item of “To do” `{uid, occurrence}`, as in the app; key `read_todo` or one with write access — [Ticking off](#post-apitododone-v3150) |
| GET | `/api/calendar` | *(v3.15.0)* the calendar for Home Assistant as JSON: entries with a date of their own and the advance payments, `?days=` — [Calendar as JSON](#get-apicalendar-v3150) |
| GET | `/api/homeassistant/notify` | *(v3.9.0)* state of the notifications to Home Assistant, without webhook ID and token — [Notifications](#notifications-to-home-assistant-v390). Class C |
| PATCH | `/api/homeassistant/notify` | *(v3.9.0)* save and switch on the notifications (admins only) |
| POST | `/api/homeassistant/notify/test` | *(v3.9.0)* test message to the destination set, `{ok, status, error, target}` (admins only) |
| GET | `/api/attachments` | *(v3.1.0)* receipts: index and storage use `usage` — [Receipts](#receipts-and-text-recognition-v310) |
| POST | `/api/attachments` | *(v3.1.0)* upload a receipt: the file as raw body, `?kind=reading_photo` (or `bill_pdf`, `statement_pdf`, `other`), optional `&name=`; `201` with the index entry |
| GET | `/api/attachments/{id}` | *(v3.1.0)* the file of a receipt (photo, PDF) |
| DELETE | `/api/attachments/{id}` | *(v3.1.0)* delete a receipt; the reference on the record goes with it |
| POST | `/api/ocr/reading` | *(v3.1.0)* read the meter value from a reading photo `{attachment_id}` — through your own text recognition service in the home network, `502` on errors of the service |
| GET | `/api/inbox` | *(v3.7.0)* inbox: documents, queue, provider — [Inbox](#inbox-v370) |
| POST | `/api/inbox` | *(v3.7.0)* file a PDF (raw body, `?name=`, or JSON `{name?, pdf_base64}`, *(v3.13.0)* or as a form like a receipt); `409 errors.inbox.duplicate` for the same checksum; also with an “inbox” key |
| GET | `/api/inbox/review` | *(v3.7.0)* check list: only the flagged fields |
| GET | `/api/inbox/draft` | *(v3.7.0)* household from documents: one draft across all read documents (`?documents=` selection) — [Draft](#household-from-documents-v370) |
| POST | `/api/inbox/draft/apply` | *(v3.7.0)* take over a selection from the draft `{items, confirm?, choose?, documents?}`. *(v3.15.0)* Admins only (members `403` `errors.auth.adminOnly`); everyone sees the draft (`GET`) |
| POST | `/api/inbox/folder` | *(v3.7.0)* read the watched folder `posteingang/` (admins only) — [folder](#folder--post-apiinboxfolder) |
| POST | `/api/inbox/queue` | *(v3.7.0)* queue documents for reading `{ids?}` |
| DELETE | `/api/inbox/queue` | *(v3.7.0)* cancel the queue |
| GET | `/api/inbox/cloud` | *(v3.7.0)* reading in the cloud: state and providers (name, destination host, notice), never the key — only `has_key` — [Reading in the cloud](#get-apiinboxcloud--patch-apiinboxcloud-v370) |
| PATCH | `/api/inbox/cloud` | *(v3.7.0)* save and switch on reading in the cloud (admins only) |
| GET | `/api/inbox/cloud/models` | *(v3.7.0)* models of the cloud service that is set up, the key stays on the server (admins only) — [Model list](#get-apiinboxcloudmodels--get-apiinboxlocalcheck-v370-reading-documents-card) |
| GET | `/api/inbox/local/check` | *(v3.7.0)* “Check connection” for your own service in the home network (admins only) |
| GET | `/api/inbox/{id}` | *(v3.7.0)* preview: reading with quotes, assignment, proposals compared with your data |
| PATCH | `/api/inbox/{id}` | *(v3.7.0)* assignment, corrections (`edits`), type, status, note |
| DELETE | `/api/inbox/{id}` | *(v3.7.0)* delete a document |
| POST | `/api/inbox/{id}/classify` | *(v3.7.0)* recognise the type `{pages, consent?, fresh?}` |
| POST | `/api/inbox/{id}/extract` | *(v3.7.0)* read and check the fields `{pages, consent?, fresh?}` |
| POST | `/api/inbox/{id}/apply` | *(v3.7.0)* take over the ticked proposals `{proposals: [id]}`; afterwards the key message (`gist`), for a bill with its check |
| POST | `/api/inbox/{id}/remind` | *(v3.7.0)* reminder for a filed document (payment reminder) `{date}` |
| GET | `/api/documents` | *(v3.15.0)* all documents with names and places; `?count=1` only the number — [documents](#documents--get-apidocuments) |
| PATCH | `/api/documents/{id}` | *(v3.15.0)* change the name `{label}`, empty = the built one again |
| POST | `/api/documents/{id}/links/{type}/{u}/{target}` | *(v3.15.0)* attach a document to a contract, meter or bill |
| DELETE | `/api/documents/{id}/links/{type}/{u}/{target}` | *(v3.15.0)* detach it there, the document stays |
| GET | `/api/utility/{u}/dossier` | *(v3.7.0)* file of a meter (`?meter_id=`) or contract (`?contract_id=`) — [file](#file--get-apiutilityudossier) |
| GET | `/api/export/{u}/monthly.csv` | monthly aggregates as CSV; `?format=1` (default) or `?format=local&lang=` *(v3.1.0)* — [CSV formats](#csv-formats-v310); *(v3.6.0)* `?period=billing`: one row per billing period ([Billing periods](#billing-periods-v360)) |
| GET | `/api/export/{u}/readings.csv` | readings as CSV (cumulative); `format`, `lang` as above |
| GET | `/api/export/{u}/deliveries.csv` | **v1.4.2** deliveries as CSV (heating oil/pellets); `format`, `lang` as above |
| GET | `/api/export/{u}/periods.csv` | *(v3.1.0)* consumption per period as CSV, all meters of the utility; `format`, `lang` as above |
| GET | `/api/export/temperatures.csv` | temperature series as CSV; `format`, `lang` as above |
| GET | `/api/backup/export` | full backup JSON; since v3.1.0 with the receipts (`attachment_files`), `?attachments=0` without the files — [see below](#snapshots-and-import-v260); since v3.3.0 always with the quarter-hour series (`interval_files`) |
| POST | `/api/backup/import` | restore a backup; `?dry_run=1` only checks, `?allow_without_snapshot=1` see 409; since v3.2.0 admins only |
| POST | `/api/household/setup` | *(v3.14.0)* set up the household: exactly one meter for each chosen utility without one, a tank per delivered utility (capacity and stock, both empty: later), sets `active_utilities` (the choice plus switched-on utilities with meters); idempotent; admins only — [see below](#set-up-the-household-and-start-over-v3140) |
| POST | `/api/household/reset` | *(v3.14.0)* start over `{mode: empty \| keep_structure, confirm}`: always with a snapshot `pre-reset-…` first, a word to confirm (otherwise `422`); admins only, not a tool of the AI — [see below](#set-up-the-household-and-start-over-v3140) |
| POST | `/api/household/import-csv` | *(v3.14.0)* move from another app: readings of several meters from one file, added to the household `{csv, preset?, mapping?, series?}`; `?dry_run=1` only reads; a backup `pre-import-…` first; admins only — [see below](#move-from-another-app-v3140) |
| POST | `/api/household/import-format` | *(v3.15.0)* recognises the format of a file for the move from its head `{csv}` → `{format}`: `null` or `{id, name, mapping, evidence}`; writes nothing, applies nothing; admins only — [see below](#recognising-the-format-v3150) |
| POST | `/api/backup/snapshot` | place a snapshot; since v3.15.1 the answer names [damaged receipts](#damaged-receipts) |
| GET | `/api/backup/snapshots` | snapshots: name, size, time, occasion *(v2.6.0)* |
| GET | `/api/backup/snapshots/{name}` | download a snapshot (file) *(v2.6.0)* |
| POST | `/api/backup/snapshots/{name}/restore` | restore a snapshot (saving the current state first) *(v2.6.0)*; since v3.2.0 admins only |
| DELETE | `/api/backup/snapshots/{name}` | delete a snapshot *(v2.6.0)*; since v3.4.0 admins only |
| POST | `/api/backup/followup` | *(v3.14.0)* list “Back in service”: `{"done": "access"}` ticks off an item by hand — [see below](#back-in-service-after-a-restore-v3140); admins only |
| DELETE | `/api/backup/followup` | *(v3.14.0)* remove the “Back in service” marker (all done or hidden); admins only |
| GET | `/api/strom-saldo` | electricity balance (import − PV feed-in), F1005 |
| GET | `/api/pv-summary` | PV self-consumption + self-sufficiency rate, F1005; since v2.10.0 over jointly covered months, with savings — see below; since v3.1.0 battery, payback, the assumption for plug-in solar and the § 51 EEG note ([PV](#pv-battery-plug-in-solar-payback-v310-additive)); since v3.4.0 the energy flow per month and year (`flow`) ([Explainers](#explainers-energy-flow-and-timeline-v340-additive)) |
| GET | `/api/demo/status` | demo data available/store empty? (F1007); since v3.2.0 with `personas` — [Example households](#example-households-v320) |
| POST | `/api/demo/leave` | *(v3.14.0)* leave the example household `{to: before \| empty}`: the state before (remembered snapshot, `409` if missing) or empty; admins only — [Example households](#example-households-v320) |
| POST | `/api/demo/import` | load the demo dataset (F1007); since v3.0.0 carried forward to today (readings, deliveries, temperatures as in the same period a year earlier, reminders relative to today); since v3.2.0 `{persona}` for an example household, admins only |
| GET | `/api/auth/token` | API token status (never the token itself), F1009; since v3.2.0 admins only |
| POST | `/api/auth/token` | generate a token (one-time plaintext), F1009; since v3.2.0 admins only |
| DELETE | `/api/auth/token` | revoke the token → API open again, F1009; since v3.2.0 admins only |
| **POST** | **`/api/ingest`** | **idempotent meter-reading push for Home Assistant (F1009); since v3.1.0 also as a batch of up to 500 readings; since v3.3.0 with `timestamp` for consumption per quarter hour** |
| POST | `/api/mcp` | *(v3.12.0, F1037)* AI interface (MCP, JSON-RPC over Streamable HTTP, JSON only, no session): version 2026-07-28 (`server/discover`, `_meta`) and the older ones with `initialize` (2025-11-25, 2025-06-18). Off by default (`mcp_enabled`, `ET_MCP=off` locks it) → `403`; always with an AI key (`mcp`/`mcp_write`), otherwise `401` with `WWW-Authenticate`; any other key `403`; too many requests or an address locked after wrong keys `429` with `Retry-After`. Notification → `202`; `GET`/`DELETE` → `405`. Apache and Synology: `…/api.php/api/mcp` — [AI interface](#ai-interface-mcp-v3120) |
| GET | `/api/mcp/journal` | *(v3.12.0)* access log of the AI interface `[{at, key_id, key_name, client, method, name, result, status, code, error_id, version, ms}]`, newest first, `?limit=` 1 to 500 (default 100), without arguments and contents; admins only — [Access log](#access-log) |
| GET | `/api/mcp/proposals` | *(v3.12.0)* open proposals of the AI `[{id, kind, summary, key_name, status, created_at, expires_at}]` (without payload), admins only |
| DELETE | `/api/mcp/proposals/{id}` | *(v3.12.0)* reject an open proposal in the app (card “AI assistants”), whichever key created it → `{rejected: true}`; afterwards `apply_proposal` reports `errors.mcp.proposal.rejected` and applies nothing. Unknown, expired, applied or already rejected → `404` `errors.mcp.proposal.gone`. Admins only. Accepts no key: `Authorization: Bearer` → `403` `errors.mcp.proposal.noKey`, even without sign-in (this applies to all routes under `/api/mcp/`). Only from the app’s own interface (`Sec-Fetch-Site: same-origin` or own `Origin`), otherwise `403` `errors.mcp.proposal.appOnly` |
| POST | `/api/mcp/proposals/{id}/apply` | *(v3.12.0)* apply an open proposal in the app (card “AI assistants”): the same write lock and the same checks as `apply_proposal`, whichever still valid key created it → `{proposal_id, kind, status: "applied", applied, skipped, failed, activity_ids, document?}`. `apply_proposal` then returns this result with `repeated: true`. Unknown, expired, already applied or rejected, key revoked → `404` `errors.mcp.proposal.gone`; data changed → `409` (`errors.mcp.proposal.stale`, `errors.inbox.proposalStale`, `errors.mcp.reading.sameDay`); interface off → `403`. Admins only, CSRF like the interface. Key and origin as for reject: `403` `errors.mcp.proposal.noKey` or `errors.mcp.proposal.appOnly`. Without sign-in a program can imitate a browser’s headers; only sign-in helps against that |
| GET | `/api/mcp/status` | *(v3.12.0)* state for the card “AI assistants” `{enabled, setting, locked_by_env, share_identifiers, share_documents, apply_in_app, login_active}`: `setting` = the switch `mcp_enabled`, `locked_by_env` = `ET_MCP=off`, `enabled` = both together. Admins only |

---

## 2. Selected endpoints in detail

### `GET /api/readings-overview` *(F1004, v1.6.0)*

The aggregate endpoint for the central meter-reading capture
(`#/zaehlerstaende`). Delivers in one round trip all active meters of the
cumulative utilities (gas/electricity/water/district heating) plus each one's last
real (non-planned) reading as a validation baseline. Delivery utilities (heating
oil/pellets) are excluded — there are no meter readings there, but deliveries.

```json
{
  "success": true,
  "data": {
    "rows": [
      {
        "utility": "gas",
        "utility_label": "Gas",
        "utility_icon": "🔥",
        "unit": "m³",              // unit of the METER READING (since v2.4.2)
        "consumption_unit": "kWh", // unit of the CONSUMPTION
        "color": "#f59e0b",
        "meter_id": "m_gas_main",
        "meter_name": "Main meter gas",
        "meter_icon": "🔥",
        "meter_notes": "Cellar",
        "active_device_id": "d_gas_1",
        "last_reading": {
          "date": "2026-04-15",
          "counter": 12345.67,
          "is_estimated": false,
          "id": "20260415-3f2a9c1b",   // since v2.6.0: "already a reading today → replace"
          "device_id": "d_gas_1"       // since v2.6.0: other device → no decrease
        },
        "expected_next_min": 12345.67,
        "typical_per_day": 4.2,        // since v2.6.0: median of the last ≤ 10 intervals, null with < 2
        "suspect_count": 0,            // since v2.6.0: unconfirmed suspect readings (Home Assistant)
        "reading_count": 41,           // since v2.13.0: number of real readings (no planned or suspect ones)
        "capture": "counter",          // since v3.1.0: "counter" (meter readings) or "period"
        "last_period": null,           // since v3.1.0: last period of a period meter
        "role": null                   // since v3.1.0: role of the meter, null for utilities without roles
      },
      {
        "utility": "waerme",
        "utility_label": "Heat",
        "unit": "kWh",
        "consumption_unit": "kWh",
        "meter_id": "m_waerme_1",
        "meter_name": "Heat meter",
        "last_reading": null,
        "reading_count": 0,
        "capture": "period",
        "last_period": { "id": "p_3c9a…", "from": "2026-09-01", "to": "2026-09-30",
                         "value": 412.0, "value_unit": "consumption" },
        "role": "consumption",
        "…": "…"
      }
    ]
  }
}
```

**Since v3.1.0**, additively: `capture` (the meter's way of recording,
`counter` or `period`), `last_period` (`{id, from, to, value, value_unit}` of the
period with the latest end, otherwise `null`) and `role` (the meter's role;
`null` for utilities without roles — gas, district heating, PV feed-in). A meter
with `capture: "period"` has no readings: the capture view shows a card with
month and consumption for it and saves via `POST /api/utility/{u}/periods`
([Consumption per period](#consumption-per-period-v310)).

**Since v2.6.0** suspect readings (`is_suspect`) do not count as
`last_reading` — a Home Assistant push of 0 would otherwise become the baseline
of the next capture. `typical_per_day` backs the question "That would be
400 kWh a day, usually it is 8". `reading_count` (since v2.13.0) counts the
readings a consumption can come from: the setup checklist and the empty states
ask whether there are two yet.

**`unit` versus `consumption_unit` (since v2.4.2, GitHub #21).** A gas meter
counts cubic metres; kWh only comes into being through the conversion factor.
`unit` is the unit of `counter` and `expected_next_min`, `consumption_unit` that
of the consumption derived from them. Up to v2.4.1 `unit` was missing from the
response, and the reading-capture view labelled the gas meter reading "kWh" —
while it was always stored and calculated in m³. Among the cumulative utilities
gas is the **only** one where the two units differ — electricity, district
heating and PV count in kWh, water in m³, each identical to its consumption
unit. That is why the defect only ever showed for gas.

`expected_next_min` is the value against which the frontend validation warns about
a backward meter reading (not hard-blocked — a meter swap is legitimate). Saving is
**not** done via this endpoint, but per row via the existing route
`POST /api/utility/{u}/readings`.

### `GET /api/meters-overview` *(v3.13.0)*

A read aggregate for Household → Meters, filter “All”: the meters and meter groups of every utility in one
response. Up to v3.12 the page asked `…/meters` and `…/meter-groups` per utility, 18 requests for nine
utilities.

```json
{ "utilities": [
    { "utility": "gas",   "meters": [ { "id": "m_gas_main", "name": "Main meter", … } ], "groups": [] },
    { "utility": "strom", "meters": [ … ], "groups": [ { "id": "g_…", "name": "Two-rate", … } ] } ] }
```

- `?utilities=gas,strom` names the utilities and their order (duplicates count once); without it every
  utility in the order of `/api/utilities`. An unknown utility returns `400` (`errors.common.unknownUtility`).
- Per utility it holds exactly what `GET /api/utility/{u}/meters` (with responsibility) and
  `GET /api/utility/{u}/meter-groups` return. Writing stays per meter and per group.

### `GET /api/utility/{u}/meters/{id}/consumption`

Monthly aggregates of a meter including regressions and anomalies. Fields per month
include: `ym`, `days`, `kwh` *or* `m3`, `cost`, `avg_temp`, `hdd`, `temp_days`,
`co2_kg`, `advance_eur`, `monthly_balance`, `cumulative_balance` as well as
smoothings (`ma3`/`ma6`/`ma12`).

**Since v3.1.0:**

- Water meters with the role `warm` additionally carry, per month, `dhw_kwh` —
  the heat for this hot water as a calculated value under HeizkostenV § 9 (2),
  `2.5 × m³ × (dhw_temp_c − 10)`, 1 m³ at 60 °C = 125 kWh — and `dhw_temp_c`
  (setting `warmwasser_temp_c`, default 60). Not a measurement; meters without
  this role stay unchanged.
- A meter with `capture: "period"` calculates from its periods instead of
  readings: value ÷ days of the period, spread over the months to the day; gaps
  stay gaps (`days` only counts covered days). The fields are the same, and so
  are contracts, weather adjustment and forecast.
- Heat (`waerme`) is HDD-relevant like gas and district heating; `co2_kg` uses
  the factor of the energy source in `waerme_energietraeger` (0 if not set).
- Electricity with a reduced grid fee (§ 14a EnWG, module 1) carries
  `grid_reduction_eur`; `base_price_eur` is then already reduced by it
  ([Contracts](#contracts-reduced-grid-fee-price-model-credit-notes-v310-additive)).
- Feed-in with credit notes from the direct marketer carries `revenue_source`
  (`statement` or `mixed`).
- A meter that is a member of a group with a group contract calculates its
  share of it; the ID of a group returns the sum of the members
  ([Group contract](#group-contract-v310)).
- PV generation and feed-in calculate `co2_kg` with your own avoidance factor
  `co2_pv_avoided` when it is set.

**Since v3.7.0 (GitHub #37, #38, #39), additive** — measured or interpolated
([Basics §1](../verstehen/00-overview.md#measured-or-interpolated-since-v370)):

| Field per month | Meaning |
|---|---|
| `measured_share` | share of the month's consumption from reading intervals of up to 45 days (0 … 1); estimated readings do not measure |
| `interpolated` | `true` when `measured_share` is below 0.5 (since v3.9.0 also when `measured_day_share` is below 0.5, see the v3.9.0 table on evaluations below): the value is spread from a longer interval (since v3.14.0 by the weather for gas, heat and PV, otherwise evenly). Heating oil and pellets: `null` |
| `reading_gap_days` | longest reading interval the month draws from (`null` when a real reading is missing on one side) |
| `reading_gap_estimated` | *(v3.7.0)* the month is interpolated with an estimated reading as a support point (each side has its own daily rate) |

Interpolated months feed no anomaly, no recommendation R1/R3, no heating curve
(`regression_point: false`) and no heating model; costs, advance payments and the
balance stay unchanged. The utility's `monthly_total` carries the same fields,
weighted by consumption.

**Since v3.14.0, additive** — monthly values by the weather
([Basics](../verstehen/00-overview.md#spread-by-the-weather-since-v3140)): for
gas, district heating, heat, PV generation and feed-in, `kwh` (for gas also `m3`)
spreads an interval across a month boundary by the weather.

| Field per month | Meaning |
|---|---|
| `distributed_by` | `heat` (by degree days) or `sun` (by solar radiation), only on months whose value changes through it; otherwise the field is missing |
| `billed_by` | *(v3.15.0, F1045)* `degree_days`: the amount the contracts bill in the month (`billed_kwh`) is split by degree days and differs from the split by days after rounding; otherwise the field is missing |
| `billed_kwh` | there the amount by days the contracts bill (costs, balance, billing year), as with `bridged`; missing for types without contracts (PV generation) |

`interpolated`, `measured_share` and `reading_gap_days` stay the ones of the
readings. `…/forecast` still learns from the months by days, `historical` shows
the monthly values. `GET /api/pv-summary` names `feed_in_billed_kwh` per month, the
amount by days the feed-in revenue is based on, when it differs from the monthly
value.

For “measured or interpolated” (v3.7.0) at the top level:

```json
"interpolation": {                 // null for heating oil and pellets
  "max_gap_days": 45,
  "months": 36, "interpolated_months": 36, "interpolated": ["2023-06", "…"],
  "readings": 12, "readings_by_year": { "2023": 3, "2024": 4, "2025": 4, "2026": 1 },
  "from": "2023-06", "to": "2026-05",
  "heat_basis": "intervals",        // months | intervals | null (no heating model)
  "heat_points": 11
},
"anomaly_quality": {               // null without a heating model or below 5 checked months
  "model_quality": "poor",          // good | poor (one of the checks in reasons)
  "reasons": ["scatter", "base_load"],
  "ratio": 0.31, "poor_above": 0.15, // resid_scale / mean_month
  "resid_scale": 210.4, "mean_month": 678.7, "typical": 680.0,
  "base_load": {                    // null below 2 measured summer months
    "model_per_day": 0.4, "measured_per_day": 6.1, "ratio": 0.066,
    "allowed": [0.5, 1.5], "months": 4
  },
  "threshold_sigma": 2.0,
  "detect_floor": 420.8, "unit": "kWh",
  "months": 29
}
```

`readings` counts real readings that enter the calculation (without estimated
and skipped ones), for meters with periods the real periods. `heat_basis:
"intervals"`: below 8 measured months, the heating model works with the
intervals between real readings ([Basics §5](../verstehen/00-overview.md#heating-model)).
`detect_floor` is the deviation a typical month needs at least to be reported
([Basics §9](../verstehen/00-overview.md#9-anomalies)).

**Since v3.7.0 (check against real data), all additive:**

| Where | Field | Meaning |
|---|---|---|
| `…/meters/{id}/consumption?heat_limit=1` | `heat_limit` | heating limit suggestion of the meter: `{current, current_ratio, current_ok, best, best_ratio, suggest, default, own, months, grid: [{base, ratio, base_load_ok, summer_ratio, summer_ok}]}`, `null` without a heating model, below 12 measured months or without the parameter ([Basics §5](../verstehen/00-overview.md#heating-limit-suggestion-since-v370)). *(v3.9.0)* `summer_ratio`: expectation ÷ measured summer (the same months for every limit), `summer_ok`: at most 1.10 — a condition for a suggestion |
| `anomaly_quality.base_load` | `reference`, `reference_months` | *(v3.9.0)* where the summer months of the base-load check come from: `no_hdd_top` (no degree days at 18 °C) or `window` (June to August), and which they are |
| `monthly[]` | `hdd_top` | *(v3.9.0)* degree days of the month at 18 °C, independent of the heating limit (summer reference) |
| `GET …/meters/{id}/forecast` | `?hdd_base=` | *(v3.9.0)* heating limit for this forecast (6 to 22 °C) as with `…/consumption`, without storing it on the meter; outside: 400 |
| `PATCH …/meters/{id}`, meter | `hdd_base_temp` | this meter's own heating limit in °C (6 to 22, only heating types; up to v3.7 only with meter readings, since v3.9.0 also tanks and groups); `null` or empty removes it, then the setting applies |
| `monthly[]` | `heat_adjusted_basis` | why `heat_adjusted` is what it is: `model`, `summer`, `base_load`, `normal_is_actual`, *(v3.15.0)* `hot_water` (gas meter for hot water only: not adjusted) (or `null`) |
| `regressions.*`, `forecast.regression` | `reason` | with `valid: false`: `too_few_points`, `poor_fit`, `degenerate` |
| `…/contract-status` | `projection_uncertain` | `{reasons: [factor_clamped \| few_measured \| poor_fit \| group_readings_differ], factor, factor_raw, factor_part, factor_limits, fit_ratio, base_load_per_day, projected_range, suggested_range}` or `null`; then `suggested_advance` is `null`. `factor_part`: which factor is clamped (`base`, `heat`, `both`); `base_load_per_day`: `{model, measured}` when the range uses the measured summer base load; `suggested_range` is `null` if both ends would be equal |
| `…/contract-status` | `projection_factor_base`, `projection_factor_heat` | calibration separately for base load and heating share (0.5–1.5; `projection_factor_heat` `null` without a heating model); since v3.7.0 `projection_factor` is the effective factor |
| `…/contract-status` | `superseded_on` | last day before the follow-up contract that supersedes this contract (otherwise `null`); `end` stays the stored end |
| `…/contract-status`, `…/billing-periods` | `price_missing` | contract without a unit price: costs and balance without consumption costs. *(v3.13.0)* Also when the unit price is only entered after the start of the balance or the period; if a price per reading carries all these months, nothing is missing (the same rule as on `monthly[]`). *(v3.14.0)* If it is missing on only part of the days of a month (`price_missing_days` on the month), the month counts with its costs: if only such months lie in the balance, `price_missing` is `false` and the balance has an amount. Contract and period name the days as `price_missing_days`. *(v3.14.0)* With `price_missing`, balance card, overview, contracts overview and “Where does my money go?” say “Price missing” without amount or verdict; until then the contracts overview and the chart named an additional payment without the missing consumption costs |
| `…/consumption`, `monthly[]`, `monthly_total[]`, groups | `price_missing` | *(v3.13.0, additive, only when true)* in this month a contract without a unit price applies, also when the price is only entered from a later day: `cost` is then just the standing charge, no consumption costs. The interface and the overview show no amount there but “Price missing”. A price per reading carries the month (then the field is absent); feed-in needs no unit price. *(v3.14.0)* Only when the price is missing on **all** days with consumption; a partial month carries `price_missing_days` |
| `…/consumption`, `monthly[]`, `monthly_total[]`, groups | `price_missing_days` | <!-- doc-claim: price-missing-days --> *(v3.14.0, additive, only when above 0)* **Partial month without a price:** the unit price is missing on n days with consumption, a price applies on the others. `cost` is the cost of the days with a price plus the standing charge, `price_missing` is absent, totals count the month (utility total and group: the most days of one meter). The monthly table, the “Costs” tile, the overview and the yearly report add “Price missing for n days”, the AI `price_missing_days` on month, year, total and yearly report. The days with consumption are counted by the same sections and prices as the costs; days without a contract do not count. If the price is missing on all days with consumption (say a month measured only up to the 5th, price from the 15th), it stays `price_missing` without an amount. Up to v3.13 a month said “Price missing” as soon as its first contract day had no unit price. *(v3.14.0)* Contract status (`contract-status`), billing year with its month rows (`billing-periods`), `/api/summary`, the workshop and forecast months name the days too as `price_missing_days`; while such days lie in the period, the app gives no verdict on balance and advance payments (see the rows below) <!-- /doc-claim --> |
| `…/contract-status` | `price_missing_days`, `settle_price_missing_days` | <!-- doc-claim: price-missing-days-balance --> *(v3.14.0, additive, only when above 0)* days without a unit price in partial months of this balance: from `balance_from`, only the days on which this contract bills, counted as on `monthly[]` (in a border month only the days in the balance). The balance counts them without consumption costs and is therefore too favourable; `price_missing` stays `false`. If one bill settles several contracts, each row carries `settle_price_missing_days`, the days of all parts (summed). The balance card then shows the amount as a provisional balance without “back payment” or “credit”, without verdict, range and advance advice, next to it “Price missing for n days”. `verdict` stays set as with `price_missing`; the yearly report (“Billing” light), the rights note “advance payment too high” and the AI (`verdict`) give no verdict. *(Addendum W2-50)* Likewise the overview (“Is my advance enough?”), the contracts overview and the yearly report (sentence per contract, appendix “Billing years”) show the amount as provisional with “Price missing for n days”, without “back”, colour and range and without advice on the advance payment, not even as a task or note in the yearly report. *(Addendum 2, W2-54)* Likewise the forecast box “Balance at the bill on …, as on the balance card” (provisional, with the days, without colour) and, in the PDF of the yearly report, the balance path without red and green area. Likewise the chart “Where does my money go?” on the utility page and the overview: the result “(provisional)” without a range in words and without a red or green gap in the picture, plus the sentence of the card; the yearly report leaves it out <!-- /doc-claim --> |
| `…/billing-periods` | `periods[].price_missing_days`, `periods[].months[].price_missing_days` | *(v3.14.0, additive, only when above 0)* days without a unit price in partial months of the counted days of the period (up to `as_of`), in a border month only the days in the period; across several meters per month the most days of one meter. The month rows of the period carry their part. Next to `price_missing: true` the field is absent on the period. While the period contains such days there is no `advance_vs_cost` and no trend arrow in the billing year of the overview |
| `GET …/meters/{id}/forecast`, `forecast[]` | `price_missing` | *(v3.13.0, additive, only when true)* in this forecast month a contract without a unit price applies: `cost_estimated` is then no consumption cost (*(v3.14.0)* by days as on `monthly[]`: only when the price is missing on all contract days of the month; up to v3.13 the first day of the contract in the month decided) |
| `…/consumption`, `monthly[]`, `monthly_total[]`, groups; `billing-periods` `periods[].months[]` | `price_carried` | *(v3.15.0, additive, only when set, GitHub #88)* contract with prices per month (`price_model: "monthly"`), this month has no price of its own: `{from, running?}`. `from` (YYYY-MM) is the month whose price applies, `running: true` the current month (its price is usually known only afterwards). The amounts are the same as before. Fixed prices never carry the field |
| `GET …/meters/{id}/forecast`, `forecast[]` | `price_assumed`, `price_carried` | *(v3.15.0, additive, only when set, GitHub #88)* prices per month: a future month without its own price uses the same calendar month of the latest year with a price (`price_assumed: {from, same_month: true}`), otherwise the last price (`same_month: false`). Months up to today that have not been read yet carry `price_carried` as above. Up to v3.14 the last price applied to all of them without a note. Expected balance, workshop and tariff switch follow the same rule |
| `…/contract-status` | `price_months` | *(v3.15.0, additive, only when set, GitHub #88)* the months of this balance without their own monthly price: `{carried: [{ym, from, running?}], assumed: [{ym, from, same_month}]}`, `carried` from `balance_from` until today, `assumed` until the bill |
| `…/bill-check` (`totals`) | `price_months` | *(v3.15.0, additive, only when set, GitHub #88)* the same for the checked period up to today: `{carried: [{ym, from, running?}]}`, over all contracts with prices per month (in a group contract the prices of the register; a group merges those of its members). The costs are the same as before; “Check bill” names the months like the balance card |
| `…/billing-periods` | `periods[].price_carried_months` | *(v3.15.0, additive, only when set, GitHub #88)* the counted months of the period (up to `as_of`) with a carried-over price, `[{ym, from, running?}]`; the overview tile names them in the billing year |
| `/api/reports/yearly`, `money` | `forecast.price_assumed` | *(v3.15.0, additive, only when set, GitHub #88)* forecast months with an assumed monthly price (once per month across all utilities); `forecast.text` and, for past months with a carried-over price, `total.sentence` name them, in the PDF as in print |
| `GET …/meters/{id}/forecast`, `forecast[]` | `price_missing_days` | <!-- doc-claim: forecast-price-missing-days --> *(v3.14.0, additive, only when above 0)* **Partial forecast month:** a price from a day in the middle of a forecast month makes it a partial month instead of `price_missing`: n contract days without a unit price (per register; across a group the most days of one register), a price applies on the others. `cost_estimated` then has an amount; the forecast prices the days without a price as before at the last known unit price of the utility. Likewise `/api/summary` (`forecast_12m.price_missing_days`), the AI (`get_forecast`, `get_overview`) and the expected costs in the yearly report <!-- /doc-claim --> |
| `POST /api/forecast/scenario` | `billing.price_missing`, `billing.contract_id`, `billing.renewed` | *(v3.13.0, additive)* `price_missing`: a contract of this bill has no unit price, the balances are then just standing charge and advance payments (the same rule as on `contract-status`); `contract_id`: the contract of the advance payment or `null`; `renewed`: this contract runs on without an entry, its prices are assumed |
| `POST /api/forecast/scenario` | `billing.price_missing_days` | *(v3.14.0, additive, only when above 0)* days without a unit price in partial months of this bill, summed over its contracts (from the contract status `price_missing_days`, without contract status from the period): the balances count them without consumption costs |
| `…/forecast` | `fit_quality` | `{model_quality, ratio, reasons}` of the quality gate (or `null`); with `poor` `annual.low/high = null`, `annual.withheld = "poor_fit"`, months without a band |
| `…/forecast` | `annual.withheld` | why the year has no band: `poor_fit`, `few_measured` (heating model only over the reading intervals, or unchecked), `few_years` (without a weather reference fewer than 3 degrees of freedom of the spread) |
| `…/forecast` | `warnings[]` | new `poor_fit {ratio, reasons}`, `few_measured {heat_basis}`, `regression_invalid {model, reason, n, r2}`, `climate_normal_grid {base, min, max, hdd_source}` |
| `POST /api/forecast/scenario` | `advance.uncertain` | with a failed quality gate or too little measured `{reasons: [few_measured \| poor_fit], fit_ratio, spread, base_range, scen_range}`, then `base_/scen_recommended: null`; `warnings[]` new `poor_fit`, `few_measured`, `basis.heat_share_year: null` |

### Heat pump by the weather *(v3.13.0)*

Additive, only for electricity meters and groups that follow the weather ([Electricity](../verstehen/02-strom.md#heat-pump-by-the-weather-v3130-not-yet-switched-on)):

| Endpoint | Field | Meaning |
|---|---|---|
| `…/forecast` | `heat_pump_weather` | `{kind, on, reason, band}`: `kind` `heat_pump` (own meter), `cascade_rest` (rest of a cascade), `heating_power` (main meter when heating with electricity; *(v3.15.0)* not when an active heat meter with the role “consumption” of a heat utility in use measures the heat, e.g. renting with a central heat pump), `group`; `on` calculates with heating model and climate normal, then `normal_shift` (kelvin by which the normal of the first forecast month is taken warmer after the temperature trend, 0 without a trend); otherwise `reason` `not_validated` (not yet switched on), `no_normal`, `few_measured`, `no_heating`, `no_summer` |
| `…/forecast` | `warnings[]` | `heat_pump_no_weather {reason}` while `on` is false; `annual.withheld = "heat_pump_band"` when the band is not switched on |
| `…/contract-status` | `heat_pump_weather` | `{kind, on, reason}` for “Expected at billing” |
| `POST /api/forecast/scenario` | `warnings[]` | `heat_pump_no_weather {reason}` from the forecast |
| `POST /api/forecast/scenario` | `replacement.jaz_months`, `replacement.jaz_shape` | when replacing the heating with a heat pump, the performance factor per month (seasonal performance factor = input) and its shape: `carnot` (heating curve and climate normal) or `measured` (measured curve); without a climate normal `null` |

### A new battery or wallbox in the history *(v3.13.0)*

Additive in `…/forecast` ([PV](../verstehen/12-pv.md), [electricity](../verstehen/02-strom.md)); notes only in the
first two years after the installation:

| Field | Meaning |
|---|---|
| `warnings[]` `battery_history {reason, since, months, kind}` | meter with months before a battery was installed (`kind` `feed_in` or `import`); `reason` `adjusted`, `few_months` (battery meter under three months), `one_side` (charging or discharging meter missing), `not_validated` (not switched on) |
| `warnings[]` `ev_history {reason, since, months, meter_id, name}` | parent meter of a wallbox with months before its installation; `reason` `adjusted`, `few_months`, `no_solar_share` (PV without evcc sessions), `not_validated` |
| `warnings[]` `ev_months {sessions, assumed, per_kelvin_pct, temp_ref}` | wallbox: calendar months (1–12) from the charging sessions or by the assumption |
| `forecast[].method` | new `ev_sessions`, `ev_assumed` (wallbox months without history) |

### Heating limit suggestion *(v3.9.0)*

`GET /api/utility/{u}/meters/{id}/heat-limit` (also `…/meter-groups/{id}/heat-limit`)
answers `{heat_limit}` in the form of `…/consumption?heat_limit=1`, without the rest
of the consumption response. New and additive ([Basics §5](../verstehen/00-overview.md#heating-limit-suggestion-since-v370)):

| Field | Meaning |
|---|---|
| `best_smoothed` | smoothed spread of the suggested limit (mean of all limits up to 1 °C either side); the choice uses it, `best_ratio` is the spread the quality gate shows with that limit |
| `range` | `[from, to]`: adjoining limits that fit equally well (at most 15 % above the best smoothed spread); the suggestion is the one closest to today's limit |
| `before`, `after` | `{ratio, model_quality, base_per_day, model_per_day, measured_per_day}` today and with the suggested limit |
| `grid[]` | plus `fit_n`, `fit_dropped` (dropped months more than 10 % of a typical month off), `fit_ok` (at most one in ten, at least one), `warm_ratio`, `warm_ok` (expectation ÷ consumption May to September, at most 1.10), `smoothed` |
| `effect` | only with a suggestion: `{contract_id, until, current_advance, before, after}` (`until`: last day of the period, like `settle_on`), each `{balance, balance_range, advance, advance_range, uncertain}` of the current contract today and with the suggested limit; `null` without a current contract |

More fields since v3.9.0: `monthly[].expected_base` (the base load part `c × days`),
`anomaly_quality.base_load.base_per_day` and `base_ratio` (the base load `c` alone
against the measured summer: the lower bound 0.5 of the check), `anomaly_quality.warm`
(`{ratio, months}` for May to September), `anomalies[].pattern` and `pattern_years`
(the same calendar month reported in the same direction in at least two years and on
the same side in every checked year: a pattern, not an event), `hdd_base_temp` also on
tanks (heating oil, pellets), when creating a meter and on meter groups
(`PATCH …/meter-groups/{id}`). The agenda knows the kind `heat_limit` (recommendation of
category `modell`, `ref` with `best`, `current`, `range`, `before`, `after`, `effect`).

### Check intermediate readings *(v3.9.0)*

`GET /api/utility/{u}/meters/{id}/reading-checks` — the finding for a meter with
meter readings (method and thresholds: [Basics §1](../verstehen/00-overview.md#check-a-reading-since-v390)).
Empty for periods, groups and delivery types.

```jsonc
{ "checks": [ {
    "uid": "reading_check-gas-m_gas_main-2025-01-01", "kind": "offset",
    "date": "2025-01-01", "until": "2025-03-01", "count": 3,
    "reading_ids": ["r1", "r2", "r3"], "direction": "low", "offset": 250.0, "unit": "m³",
    "basis": "heat_model",
    "before": { "from": "2024-10-15", "to": "2025-01-01", "days": 78, "measured": 108.0, "expected": 358.0, "ratio": 0.3 },
    "after":  { "from": "2025-03-01", "to": "2025-05-25", "days": 85, "measured": 489.0, "expected": 239.0, "ratio": 2.04 },
    "suggested": [ { "id": "r1", "date": "2025-01-01", "counter": 4210.0, "suggested": 4460.0 } ] } ],
  "duplicates": [ { "uid": "reading_duplicate-gas-m_gas_main-2025-03-01", "date": "2025-03-01",
    "counter": 4890.0, "unit": "m³", "keep_id": "r7", "delete_ids": ["r8"] } ],
  "level_shift": null, "basis": "heat_model", "unit": "m³", "billing_only": [], "skipped": [], "rounded": [] }
```

| Field | Meaning |
|---|---|
| `checks[]` | a reading or a block of consecutive readings (`count`, `reading_ids`) where the interval before (`before`) and the one after (`after`) deviate clearly from the expectation in opposite directions and one common offset explains both. `direction`: `low` (the readings are probably too low) or `high`; `offset` in the meter unit; `measured`, `expected` per interval in the meter unit, `ratio` = measured ÷ expected; `suggested[]` the reading that would fit. `kind`: `offset` (common offset) or *(follow-up v3.9.0)* `mismatch` (very strong counter-movement, at most half before and at least twice after or the other way round, without a matching sum): then `offset` is `null` and `suggested` empty |
| `basis` | where the expectation comes from: `heat_model` (heating model over the reading intervals), `mean_rate` (mean daily amount half a year before and after), `other_years` (the same days in other years, also for a season that recurs every year); `null`: no check (too few intervals, charging point) |
| `duplicates[]` | the same reading on the same day more than once: `keep_id` (with a photo, otherwise with a note, otherwise the first), `delete_ids` |
| `level_shift` | note on the baseline date or `null`: `{uid, date, from, direction, factor, days, months, basis}`. `direction: "higher"` means: from `from` to `date` consumption was consistently `factor` times today’s. `basis` here is `heat_model` or `mean_rate` (also when the check uses other years) |
| `billing_only` | IDs of the readings “only for the bill” (`is_billing_only`) |
| `skipped[]` | *(v3.12.0)* readings the consumption calculation passes over: `{type, reading_id, date, counter}`, `type` `suspect` (marked as suspect) or `outlier` (a trapped outlier, with `kind`: `spike` too high, `dip` too low). *(v3.15.0, #111)* Before the first reading of a replacement device its initial reading applies: a reading on the swap day clearly above the final reading of the old device and above the next reading of the new one is a spike (`outlier`, `spike`). The agenda does not report them as events |
| `rounded[]` | *(v3.15.0, #111, additive)* separately, the readings on the swap day that count and were probably entered rounded, like `swap_rounded` in the warnings of the consumption view: `{type, reading_id, date, counter, kind, swap_counter}`. The agenda does not report them as events |

The agenda reports each finding as an event with `due_now` (and so also in
[`/api/todo`](#get-apitodo-v390) and to Home Assistant): `reading_check`,
`reading_duplicate` and `level_shift`, with `uid` as above and the fields of the
finding in `ref`. They are settled by the data: “Reading is correct”
(`PATCH …/readings/{id}` with `is_verified: true` per reading), “only for the bill”
(`is_billing_only: true`), a corrected reading or deleting a duplicate make the
finding go away. Only `level_shift` can be ticked off (`POST /api/agenda/done`), or a
baseline date on the day `date` settles it.

**Since v3.9.0, additive, in `…/consumption` (`monthly[]`):** `bridged: true` on
months spread by the weather across a reading “only for the bill”; there `billed_kwh`
carries the quantity the contracts use (by the reading, as with remainder billing),
`kwh` the monthly value; for water `billed_m3`. Each finding in `checks[]` also has
`notes[]` (`{date, note}`): the notes on the readings from the start of the interval
before to the end of the interval after. Findings that would only exist because of
readings “only for the bill” are left out (only what would also exist with those readings
as ordinary readings is reported). `is_verified` and `is_billing_only` set by `PATCH`
also apply to readings entered twice (same day, same reading).

**Since v3.9.0 (evaluation), additive** — every number is right or says why it
is uncertain ([Basics §1](../verstehen/00-overview.md#measured-or-interpolated-since-v370),
[§10](../verstehen/00-overview.md#one-projection-for-balance-and-workshop-since-v390)):

| Where | Field | Meaning |
|---|---|---|
| `…/consumption`, `monthly[]` | `measured_day_share` | share of the month's **days** from reading intervals of up to 45 days (0 … 1). Since v3.9.0 `interpolated` is `true` when `measured_share` **or** `measured_day_share` is below 0.5 |
| `…/consumption`, `monthly[]` | `advance_measured_eur`, `cost_measured` | advance payment and cost of the **measured days**: pro rata in the first and last month of a reading series, otherwise equal to `advance_eur` and `cost`. Basis of the “Balance” tile and the monthly table |
| `…/consumption`, `monthly[]` | `advance_dates` | only with an advance rhythm (every 2 or 3 months, due dates from the bill): the month's installments `[{date, amount_eur, contract_id}]`. Partial periods (billing year, “Check bill”, measured days, rest of the month in the workshop) count each on its day like the card's balance, not pro rata over the month's days |
| `…/consumption`, `monthly[]` | `contract_from`, `contract_until` | *(v3.13.0, additive)* only when a single contract does not cover the whole month (start or end within the month): its first and last day in the month (inclusive). `advance_eur` and `base_price_eur` then already apply to these days only; partial periods (billing year, “Check bill”, measured days, rest of the month in the workshop) split them by these days. With two contracts, `contract_parts` carry the days |
| `…/consumption`, `interpolation` | `estimated_by_year` | estimated readings per year, next to `readings_by_year` (they measure nothing but appear in the list) |
| `…/contract-status` | `settle_on` | **last day** of the billing period (inclusive): one rule for balance card, Costs & contracts, annual report, “Where does my money go?” and workshop |
| `…/contract-status` | `billing_period` | `{from, until, open_from, source, bill_id}`: the running one of the [billing periods](#billing-periods-v360) the balance is calculated over; `open_from` is the day after the last bill when the cut-off date does not match it. `null` for contracts outside the running period. *(v3.12.0)* Feed-in too: the cut-off grid around today (`source` `anchor`, cut-off date `billing_cycle_anchor_pv_einspeisung`); up to v3.11 `null`, the balance ran since the contract start; *(v3.15.1, #136)* with an advance plan `open_from` is the first reading if that is later. <!-- doc-claim: money-without-cut --> *(v3.14.0)* For the money without a baseline cut: if a cut lies in the running year, the period of the balance still starts at the settlement date or the first reading, and so do the billing periods (view, yearly report, CSV, AI); the cut only separates analysis and heating model. Up to 3.13 balance and billing periods started at the cut. <!-- /doc-claim --> |
| `…/contract-status` | `months_left`, `advance_ongoing`, `suggestion_withheld` | advance payments left until the bill; advance that fits going forward (estimated cost of the twelve months after it ÷ 12, whole euros, `null` when the estimate is uncertain); `"short"` when with fewer than 3 payments left no catch-up amount is suggested (`suggested_advance` is then `null`) |
| `…/contract-status` | `successor_switch` | the recorded successor contract is with another supplier: instead of “Cancel or switch by …” the app asks “Cancellation confirmed?” |
| `…/forecast` | `blend_effective` | effective share of the heating curve in the first twelve forecast months (0 … 1); `blend_weight` stays the weight by model quality |
| `…/forecast` | `warnings[]` | new `level_last_year {value, from, to, factor}`: without a weather link and without twelve measured calendar months the annual amount follows the consumption of the last 365 days |
| `GET /api/pv-summary` | `monthly[].partial_series`, `monthly[].feed_above_generation` | series that cover the month only in part (below 90 % of the days of the longest series; the month then does not count as covered); measured feed-in above generation (contradictory) |
| `GET /api/pv-summary` | `yearly[].flow_period` | period of the energy flow: `{from, to, months, interpolated_months, interpolated_series, feed_above_generation, partial, generation_kwh}` or `null` |
| `GET /api/readings-overview` | `first_date` | first real reading of the meter (year choice of the report) |
| `GET /api/reports/yearly` | `model.topics.pv.notes`, `.estimated` | notes on the solar block (period, interpolated, contradictory, no comparison); `estimated`: the block rests on interpolated months (≈, “estimated” instead of “measured”) |
| `POST /api/forecast/scenario` | `advance.base_ongoing`, `.scen_ongoing`, `.withheld` | like the card's `advance_ongoing` and `suggestion_withheld`; the scenario shifts the ongoing advance by its monthly costs |
| `…/contract-status` | `projection_band` | for a certain estimate with a heating model `{low, high, half, level_pct, estimated_days, weather, model}`: width from the weather of the coming days and the model's spread, otherwise `null` (not below €1) |
| `…/contract-status` | `billing_period.anchor`, `.suggested_anchor`, `.suggested_anchor_source`, `.last_bill_until` | settlement date and suggestion as under “Billing year”, for the hint on the card and in “Costs & contracts” |
| `…/contract-status` | `advance_ongoing` | with an advance rhythm per installment (annual cost ÷ installments per year), otherwise per month |
| `POST /api/forecast/scenario` | `advance.every_months`, `billing.advance_every_months`, `billing.base_end_range`, `billing.scen_end_range` | rhythm of the amounts (per installment); the card's range for an uncertain estimate, shifted in the scenario like the point value (otherwise `null`) |
| `GET /api/reports/yearly` | `headline` (costs), lights | cost comparison only over utilities with costs in both years, newly billed ones named separately; CO₂ comparison over whole years only; with an uncertain estimate the “Bill” light gives no verdict |
| `GET /api/reports/yearly` | `pages[].water.days`, `.persons_assumed`, `pages[].efficiency.partial` | litres per person and day over the recorded days; number of people only assumed; heating energy per m² of an incomplete year (“so far”) |

**Changed values (v3.9.0):**

- **Balance over the running billing period.** A contract that falls into the
  running billing period calculates balance, costs, advance payments and
  suggestion over exactly that period, also without a captured bill. Up to v3.7
  the card counted from the contract start without a bill (several years), the
  workshop the running billing year. `effective_end` is then the day after the
  end of the period (or the maintained contract end when it comes first); in a
  period covered only in part, only additional advance payments count among the
  special payments. The workshop (`billing`, `advance`) takes balance, date and
  suggestion from the contract status.
- **Energy flow without capping.** `flows.pv_grid` is the measured feed-in, also
  when it is above the (interpolated) generation; up to v3.7 it was
  `min(feed-in, generation)`. `eigenverbrauchsquote` refers to the sun in the
  figure.
- **Future contracts** show the working price and advance payment of their start (up to v3.7 `null`).
- **Forecast:** without a weather link and without twelve measured calendar
  months the annual total is that of the last 365 days (warning `level_last_year`).

**Changed values (v3.10.0):** a future contract that starts on the next anchor
date or later (and after the running billing period) belongs to no bill that is
due: `effective_end` is the next anchor date after its start (or its stored end),
`settle_on` the day before, so the last day of its own first period;
`projected_end_balance` and `verdict` are `null`. Up to v3.9 an open-ended
successor from the next anchor date got that anchor date as `effective_end` (its
own start), `settle_on` lay before the start, and the expected balance was about
one day of cost. A switch before the anchor date still counts up to the anchor date.

**Since v3.10.0 (balance in one piece), additive** — measured and estimated kept
apart, one width for all views
([basics §10](../verstehen/00-overview.md#balance-in-one-piece-since-v3100)):

| Where | Field | Meaning |
|---|---|---|
| `…/contract-status` | `balance_measured` | *(GitHub #49)* `{from, until, energy_cost, base, bonus, cost, advance, special_net, balance}`: the balance up to the last reading (`until`, exclusive), measured only; advances pro rata by days like `advance_measured_eur`, special payments before `until`. `null` without a reading in the balance period. `current_balance` stays the balance today with the estimate. *(v3.11.0)* A future successor contract that only starts in a later billing period also carries the field (`null`) instead of lacking it. *(v3.13.0)* A payment (full payment or due date) on the day `until` does not count: a reading is the boundary at the start of its day, and the payment belongs to the next period, like the pro rata part. If `until` falls on the last day of the period (end of contract, end of the billing year), that day counts, as in the billing year |
| `…/contract-status` | `settle_balance`, `settle_verdict`, `settle_range`, `settle_parts` | only when the same bill (`settle_on`, running period) settles several contracts (tariff change at the same supplier): sum of the expected balances, verdict with the same thresholds as `verdict`, range from the ranges or bands of all parts (otherwise `null`), per contract `{contract_id, provider, from, until, balance, is_current}`. The current contract’s `suggested_advance` then uses the sum |
| `…/contract-status` | `settle_measured`, `settle_today`, `settle_uncertain`, `settle_parts[].range`, `.uncertain`, `.estimated_share` | with `settle_balance`: measured balance across all parts of the bill (fields as `balance_measured`, `null` without a measured day), today across all parts `{balance, cost, energy_estimated, base, bonus, advance, special_net}`, the uncertainty of the sum (like `projection_uncertain`, range `settle_range`) or `null`; per part range or band, uncertain, share of estimated working-price cost. `settle_range` is the sum of all parts’ ranges |
| `…/contract-status` | `projection_band` | also without a trustworthy heating model (electricity, water): width from the spread of measured months per calendar month, at least 10 % of the estimated quantity per month; `weather` is then `0`, `few_measured` `true` when only the floor counts |
| `GET /api/summary` | `meters[].contract.measured_balance`, `.measured_until`, `.projected_end_range_total` | *(for Home Assistant)* measured balance at the last reading and its day (sum of the bill); range of the expected balance when the card shows only that, otherwise `null`. `balance` stays the balance today |
| `…/consumption` (utility total) | `monthly_total[].cost_measured` | cost of the measured days (standing charge pro rata in the started month); the electricity balance overview uses it |
| `GET /api/summary` | `meters[].contract.projection_band`, `.balance_measured`, `.settle_balance`, `.settle_range` | as in the contract status (beginner overview, Home Assistant) |
| `GET /api/summary` | `meters[].contract.projected_end_balance_total` | always filled: `settle_balance`, otherwise `projected_end_balance` (attribute of the balance sensor in Home Assistant; `projected_end_balance` stays unchanged) |
| `GET /api/reports/yearly` | money: `balances[].band`, `balances[].explainer.projection_band` | width of a reliable estimate; the balance sentence names it (“Depending on the weather and the estimate, between … and …”) |

**Changed values (v3.10.0):** the forecast workshop estimates the base-case
quantities per month like the balance card (daily estimate with calibration
factor); `months[].base_qty` and `base_cost` therefore differ from the forecast’s
monthly quantities where the factor is not 1. The report expects the sum of a
bill that settles several contracts.

**Since v2.8.0** `hdd` only counts the days with consumption; `temp_days` says for
how many of them temperatures are available. For HDD-relevant utilities with meter
readings (gas, district heating, since v3.1.0 heat), the fields of the heating model are added
(formulas in [Fundamentals §5](../verstehen/00-overview.md#5-weather-adjustment--consumed-more-or-just-colder)):

| Field | Meaning |
|---|---|
| `regression_point` | `true` if the month feeds the heating curve (one rule for analysis, adjustment and forecast) |
| `expected_heat` | expectation from `a × HDD + c × days` for exactly this month |
| `weather_delta_pct` | over- or under-consumption in % for the given weather; `null` for partial months |
| `hdd_normal` | heating degree days of a normal year for the same days (climate normal, otherwise your own history) |
| `heat_adjusted` | weather-adjusted consumption: `actual + a × (hdd_normal − hdd)`, at least the base load — only the weather influence according to the model is converted |

**Deprecated (since v2.8.0, removed with v3.0.0):** `expected_hgt`,
`weather_adjusted`, `delta_pct`. They continue to be delivered unchanged.
`weather_adjusted` also scaled the base load with the HDD ratio, `delta_pct`
compared with the mean of all months and thus measured the season — the
successors are `heat_adjusted` and `weather_delta_pct`.

`regressions` contains all five models with `r2`/`n`/`valid`, since v2.8.0 also
`curve` (points `{x, y}` of the curve up to the largest HDD value, computed by the
backend) and, for the linear model, `se_a` (standard error of the slope). The
breakpoint model is continuous: `split` is the breakpoint, `base.b` the base,
`heat.a` the slope above it. For heating oil and pellets `regressions` stays empty
and `regressions_note` is `"delivery_modelled"`: their monthly values are
distributed by degree days, so a curve on top would be circular reasoning.

**Since v2.4.0 (F1011)** every month additionally carries `pre_baseline`
(`true` = the month lies before the meter's analysis baseline date). Such
months stay in the response but feed **no** evaluation: `expected_heat`,
`weather_delta_pct` and `heat_adjusted` are `null` for them (the heating model
describes the building after the measure), and the regressions leave them out.
The before/after comparison is carried by `baseline_comparison`.

Two new top-level fields go with it:

```json
"baseline": {
  "active_from": "2021-09-01",     // null = no baseline date in effect
  "active_label": "Loft insulation",
  "first_month": "2021-10",        // first full month after it
  "events": [ { "date": "2021-09-01", "label": "Loft insulation" } ],
  "months_total": 144, "months_after": 58, "points_after": 41,
  "limits": [                       // what cannot be computed right now
    { "key": "weather_adjustment", "need": 12, "have": 144, "ok": true },
    { "key": "regression",         "need": 8,  "have": 41,  "ok": true },
    { "key": "regression_before",  "need": 8,  "have": 63,  "ok": true },   // since v3.14.0, only with a baseline date
    { "key": "anomalies",          "need": 5,  "have": 58,  "ok": true }
  ]
},
"baseline_comparison": {            // null when one epoch is too thin
  "before": { "slope": 0.42, "base": 11.8, "r2": 0.97, "points": 63, "se": 0.011 },
  "after":  { "slope": 0.28, "base": 12.1, "r2": 0.98, "points": 41, "se": 0.009 },
  "delta_pct": -33.3, "unit": "kWh",
  "significant": true,               // since v2.8.0
  "delta_pct_ci95": [-38.5, -28.1]   // since v2.8.0
}
```

`slope` is consumption **per degree day** and therefore already
weather-corrected; `delta_pct` is the effect of the measure. Since v2.8.0
`significant` says whether the difference is supported (test of the slope
difference, |z| ≥ 1.96), and `delta_pct_ci95` gives the 95 % range of the change;
`se` is the standard error of the respective slope. `limits` is filled
in **without** a baseline date too — a history that is simply too short gets explained
instead of an evaluation silently disappearing.
<!-- doc-claim: baseline-regression-before -->
*(v3.14.0, additive)* With a baseline date in effect there is also
`regression_before`: the measured heating months **before** the baseline date,
with the same minimum as after it (8). A month only counts if at least half of
its days and of its consumption come from reading intervals of up to 45 days;
months spread from a
longer interval do not count, and an estimated reading is no support for this.
If the limit is not met, `baseline_comparison` is missing and the analysis
names the reason. Up to v3.13 the comparison was then missing without an
explanation.
<!-- /doc-claim -->

**Without a heating curve *(v3.1.0, additive)*.** Up to v3.0
`baseline_comparison` existed only for utilities with heating degree days.
Since v3.1.0 the app also compares electricity, water and PV before and after
the baseline date — via the **daily average per calendar month**, only over
calendar months that exist in both phases (at least three, months with at least
`min_days_period` days). The heating-curve variant has since carried
`method: "hdd_slope"` in addition.

```json
"baseline_comparison": {
  "method": "seasonal_mean",
  "before": { "per_year": 2810.4, "months": 9 },
  "after":  { "per_year": 2395.0, "months": 9 },
  "delta_pct": -14.8, "delta_per_year": -415.4,
  "delta_pct_ci95": [-19.6, -10.0], "significant": true,
  "months_compared": 9, "unit": "kWh"
}
```

`per_year` scales the compared months up to a year; `delta_pct_ci95` comes from
the spread of the monthly ratios after ÷ before, and `significant` means the
range does not include 0. Example: baseline date “Plug-in solar in operation”
on the electricity meter ([Flat scenario](../verstehen/07-szenario-wohnung.md#7-special-case-plug-in-solar)).

**Since v2.6.0** additionally `warnings` — readings that do not enter the
calculation, or only with reservations:

```json
"warnings": [
  { "type": "suspect",  "reading_id": "20260920-5c425cf2", "date": "2026-09-20", "counter": 0 },
  { "type": "outlier",  "reading_id": "20260220-dabada46", "date": "2026-02-20", "counter": 13300, "kind": "spike" },
  { "type": "decrease", "reading_id": "…", "date": "…", "counter": 5.0,
    "previous": { "date": "…", "counter": 18432.5 } }
]
```

| `type` | Meaning | in the calculation? |
|---|---|---|
| `suspect` | Home Assistant delivered a reading lower than the previous one; awaiting confirmation (`PATCH …/readings/{id}` with `is_suspect: false`) | no |
| `outlier` | sandwiched outlier of the same device: `kind` = `spike` (upwards) or `dip` (downwards) | no |
| `decrease` | the reading drops without an identifiable outlier — meter swap or rollover not recorded? | the negative interval is not |
| `swap_rounded` | *(v3.15.0)* a reading on the swap day slightly above the final reading of the old device (`kind` = `final`) or slightly below the initial reading of the new one (`kind` = `initial`), within the rounding margin; `swap_counter` names the reading of the swap that was probably entered rounded ([data model, Device](datenmodell.md#device-a-device-within-a-meter--meter-swap)) | yes |

Up to v2.5.3 the calculation only discarded the negative interval and counted
the next one in full from the wrong reading: a single value of 0 turned 190 kWh
in a month into 50,270 kWh. A **rollover** (99,998 → 12) is calculated
correctly when `digits` (register digits) is maintained on the device.

### Expectation at entry *(v3.13.0)*

`GET /api/utility/{u}/meters/{id}/reading-expectation?from=YYYY-MM-DD&to=YYYY-MM-DD[&exclude=<reading id>]` — the
expected amount between the previous reading (`from`) and the new one (`to`) by the weather, for the question
"Typo?" in the dialog and the capture (rule: [Meter readings → By the weather](../verstehen/11-zaehlerstaende.md#by-the-weather-v3130),
GitHub #65). `exclude`: the reading being edited or *(v3.13.0)* the one a new reading on the same day replaces (its
old figure does not count). `from` not before `to` or no
date: `400`; unknown meter: `404`.

```jsonc
{ "basis": "heat_model", "reason": null, "from": "2026-01-01", "to": "2026-01-08", "days": 7,
  "expected": 39.667, "spread": 0.0, "high": 119.0, "unit": "m³", "hdd_per_day": 15.0 }
```

| Field | Meaning |
|---|---|
| `basis` | where the expectation comes from: `heat_model` (heating model, if it knows weather that cold), `other_years` (the same days in other years, since v3.14.0 only years with at least as much heating weather per day), `degree_days` (intervals with at least as much heating weather per day); `null`: no expectation by the weather, the capture checks as before with the typical daily consumption |
| `reason` | why there is no upper limit: `not_weather` (not a heating meter), `no_temperatures` (the interval or the comparison intervals without temperatures and normal), `colder_than_history` (colder than anything so far: the amount is open, it only asks "Missing decimal separator?"); otherwise `null` |
| `expected`, `spread` | expected amount and its spread in the meter unit (gas m³ with the dated factors of the interval) |
| `high` | from this amount since the previous reading the capture asks: three times the expectation, at least the expectation plus a quarter of a typical month or plus three spreads; `null` without an upper limit |
| `hdd_per_day` | degree days per day in the interval (actual temperatures, missing days from the normal) |

Read only; the demo has no answers for it (the capture checks there as before).

*(v3.13.0)* **Many intervals in one request:** `POST /api/utility/{u}/meters/{id}/reading-expectations` with
`{"pairs": [{"from": "2025-11-01", "to": "2025-11-08"}, …]}` returns `{"expectations": […]}`, per interval in the same
order exactly the answer of `GET …/reading-expectation` (without `exclude`). The preview of a CSV import asks this way
once for the whole file instead of once per line; the server computes readings, heating model and temperatures only
once. At most 4,000 intervals (`errors.readingCheck.tooMany`) covering at most 40,000 days in total
(`errors.readingCheck.tooManyDays`), `pairs` not a list (`errors.common.listExpected`) or an
interval without a date or backwards: `400`; unknown meter: `404`. Writes nothing, also allowed with a read key. The
proposal of an AI (`propose_reading`, readings from a document, taking it over) uses the same expectation on the
server. *(v3.13.0)* Optional `"exclude": ["<reading id>", …]`: the stored readings the file overwrites with a
different value; they count for no interval (a single one: the same answer as
`GET …/reading-expectation?…&exclude=`). Not a list of ids: `400` (`errors.common.listExpected`).

### Removing unchanged readings *(v3.14.0)*

When a sensor fails, Home Assistant keeps sending the last reading every day (GitHub #69). When the meter counts again,
the first new reading carries the consumption of the whole gap; across a month end it lands in the later month. The
app does not correct this by itself: it reports the gap (kind `reading_catchup` in the [agenda](#get-apiagendadays90-v310))
and deletes the unchanged readings only on a click. Afterwards it calculates as between two readings: evenly over the
gap, for gas, heat and PV across a month end by the weather.

**A gap:** the meter counts again on the same device (a device swap ends the gap), and on the day before, `reading_stale`
was due: the last real reading came through the ingest and had not changed for `alert_days_unchanged_ingest` days
(default 3, `0` = off). **Only unchanged readings from the ingest are deleted** (`source: ingest`) after the day of the
last change. That reading and the jump stay; readings entered by hand, by CSV, from the inbox or by the AI never go.

<!-- doc-claim: edited-ingest-stays -->
*(v3.15.0, GitHub #113)*
**An edited reading from Home Assistant is your own reading:** every touch by a person counts: value, date, note, price,
“estimated”, meter, “reported on”, photo, time or suspicion changed ([`edited`](#readings-edited-v3150-additive)), “reading
is correct” (`is_verified`) or “only for the bill” (`is_billing_only`) set. The action does not delete such a reading. If
the last reading before the jump is confirmed with “reading is correct”, there is no gap (the standstill is confirmed),
and `reading_stale` does not report it; any other touch alone does not end the gap. The source stays `ingest`. Up to v3.14 the action only checked the source and deleted
such readings too.<!-- /doc-claim -->

`GET /api/utility/{u}/meters/{id}/standing-readings` — all gaps of the meter, oldest first:

```jsonc
{ "utility": "wasser", "meter_id": "m_waschkueche", "unit": "m³", "threshold": 3, "gaps": [
  { "changed_on": "2026-09-26", "last_standing": "2026-10-03", "resumed_on": "2026-10-04", "days_unchanged": 7,
    "counter": 22.451, "resumed_counter": 22.687, "dismissed": false,
    "readings": [ { "id": "r_1027", "date": "2026-09-27", "counter": 22.451 }, … ] } ] }
```

| Field | Meaning |
|---|---|
| `threshold` | the threshold `alert_days_unchanged_ingest` (`0`: no gaps) |
| `changed_on` | day of the last change before the gap; names the gap |
| `last_standing`, `resumed_on` | day of the last unchanged reading and the day the meter counts again |
| `days_unchanged` | days from `changed_on` to the day before the jump, as `reading_stale` on that day |
| `counter`, `resumed_counter` | the unchanged reading and the reading on the day of the jump |
| `dismissed` | `reading_stale` or `reading_catchup` is ticked off for this gap (a real standstill); the interface then does not offer the button |
| `readings` | the readings that would be deleted: `id`, `date`, `counter`; *(v3.15.0)* for the dialog also `note` (text, empty without a note) and `is_verified` |

Meter with consumption per period: `400` (`errors.reading.periodMeter`); unknown meter: `404`. Read only, also with a
read key. The demo has no readings from Home Assistant and therefore no gaps.

`POST /api/utility/{u}/meters/{id}/standing-readings/remove` with `{"changed_on": "2026-09-26", "ids": ["…", …]}` —
deletes the unchanged readings of this gap in one write. Which ones, the server works out again from `changed_on`;
`ids` (optional) is the list the dialog showed. Answer `{removed, readings, activity_id, entry}`. In each of these
cases nothing changes:

- `400` `errors.common.dateInvalid` (`changed_on` not a day) or `errors.common.listExpected` (`ids` not a list of
  texts);
- `404` `errors.reading.standingNotFound` (no gap from this day, for example already removed or the threshold `0`);
- `409` `errors.reading.standingChanged` (`ids` differs from the list).

Rights as for deleting a reading: admins and members, a read key not (`403`). The history gets an entry `updated` with
`subject.kind: "reading_catchup"`, `title_key` `activity.standingRemoved` and `revert: {type: "records", …}`.
[Undo](#done-with-history-v340) creates the readings again. If another reading of the same meter now sits on one of
their days, nothing changes (`409` `errors.reading.standingTaken`).

### `GET /api/utility/{u}/meters/{id}/contract-status` — balance by calendar *(v2.8.0)*

For contracts with advances (gas, electricity, district heating), the balance is
computed up to **today**, like the annual statement: advances according to the
payment plan, the base price day-exact, the consumption since the last reading
estimated. New fields per contract (additive):

| Field | Meaning |
|---|---|
| `balance_as_of` | reference date of the calculation (today, limited to the contract term) |
| `projection_method` | `forecast` (heating model or seasonal profile) or `flat_average` |
| `measured_until` | date of the last valid reading. <!-- doc-claim: period-measured-until --> *(v3.14.0)* **For a meter with consumption per period, the day after the end of the latest period** (`to` + 1 day; a period entered as estimated does not count), like a reading on that day. The balance estimates from there, as with readings. Up to v3.13 it estimated from the contract start and counted every measured month a second time |
| `cost_to_date` | cost up to the reference date = `energy_cost_to_date + base_to_date - bonus_to_date` |
| `energy_cost_to_date` | working price × consumption, measured plus estimated |
| `base_to_date` | base price, day-exact, up to the reference date |
| `bonus_to_date` | bonuses credited up to and including the current month |
| `estimated_cost_to_date` | the estimated part of it: working price for the period since `measured_until` |
| `estimated_cost_remaining` | estimated cost from the reference date to the end of the contract |
| `advance_remaining` | advances still due until the end of the contract |
| `suggested_advance` | advance that evens out the expected balance by the end of the contract (≥ 0), otherwise `null` |
| `projection_missing` | *(v3.13.0, additive, only when set)* `too_few_readings`: there is no usable measured consumption yet (for example only the initial reading of a new contract, or a second reading after a few days), but days remain until the bill. Then `projected_end_balance`, `verdict`, `suggested_advance`, `advance_ongoing` and `balance_path` are `null`: no expected credit from a consumption of zero. The supplier sets the first advance payment from the consumption of comparable customers (StromGVV/GasGVV § 13 (1)); the app does not have that figure. Likewise on an ended contract entirely before the first reading or on a meter without readings: there `current_balance` and `balance_measured` are `null` as well (no balance without a measured day). *(v3.15.1, #136)* Likewise water without advance payments (`flat_average`) as long as no day has been measured in the billing year: `projected_end_balance` and `verdict` are `null`; up to v3.15.0 they were 0.00 and `balanced` |
| `projection_factor` | calibration of the estimate to the most recent level (0.5–1.5); since v3.7.0 the effective factor from `projection_factor_base` and `projection_factor_heat` |
| `balance_path` | *(v2.16.0)* only on the current contract, otherwise `null`: the same calculation as a monthly series from the contract start (since v3.6.0 from `balance_from`) to its end or the next bill — per month `ym`, cumulative `cost` (measured + estimated + standing charge − bonuses) and `paid` (advances by plan − special payments net), `balance = cost − paid`, `estimated` (contains days after the last reading), `future` (month after today). The last point is `projected_end_balance` |

**Changed values:** since v2.8.0 `advance_paid` counts the advances by calendar up
to and including the current month (previously only months with a reading);
`current_balance = cost_to_date − advance_paid + special_payment_net`,
`projected_end_balance = current_balance + estimated_cost_remaining −
advance_remaining`. `actual_cost`, `actual_kwh_cost` and `actual_base_total` still
describe only the measured months.

**Balance after the last booked bill *(v3.6.0)*:** if a current contract runs on
beyond a recorded supplier bill whose result is booked in the contract as a
refund or additional payment (gas, electricity, water, district heating),
balance, costs, advances and `balance_path` start on the day after that bill.
The booked results of the bills no longer count, they settle the bill’s period;
special payments before that day neither. `special_payments` and the `special_*`
totals list only the payments that count. New field (additive):

| Field | Meaning |
|---|---|
| `balance_from` | from when balance, costs and advances count: contract start or the day after the meter’s last booked bill (for a group: its members’). *(v3.13.0)* If a contract starts before the first reading, the first reading, like its billing years: before it the consumption is unknown, and standing charge and advance payments of those months counted against a consumption of zero (a baseline cut does not move the start). *(v3.14.0)* An earlier contract that ends before the running billing period: the start of the billing year its end falls in, if that is later (see below). *(v3.15.1, #136)* Feed-in with an advance plan likewise from the first reading if it is after the start of the billing year (also `billing_period.open_from` and `payouts.from`); without a plan from the start of the billing year |
| `settled_until` | *(v3.13.0, additive, only when set)* an ended contract whose end is covered by a booked bill: its last day. **`current_balance` and `projected_end_balance` are then 0.00, `verdict` is `balanced`**, `balance_from` is the day after; `balance_measured`, `balance_path` and the projection fields are missing, `special_payments` is empty. Never `null` and never `projection_missing`, not even entirely before the first reading |

<!-- doc-claim: settled-until -->
**Earlier contracts *(v3.13.0)*:** an ended contract counts its balance like a
current one **from the day after its last booked bill**, never before the first
reading; the booked results do not count. Its bills are those whose result is
booked in it, and a bill of the same supplier that is booked in another contract
and bills days of this contract (an annual bill across a tariff change with the
same supplier); a bill of another supplier never settles it. If a booked bill
covers the end of the contract, it is settled (`settled_until`, 0.00). If it
covers only part, the rest after it stays open. A bill that ends before the
first reading stays out. The difference between bill and app shows under “Check
bill” (`…/bills/{id}/check`), not in the balance. Until then the balance of an
ended contract started at the first reading and added the result of every bill
reaching into it in full. <!-- /doc-claim -->

<!-- doc-claim: ended-contract-window -->
**Earlier contracts without a booked final bill *(v3.14.0)*:** if an ended
contract ends before the running billing period, its balance counts in the
**billing year its end falls in**: from the
start of that year (or from the day after its last booked bill, if that is
later) up to the end of the contract. That is how the card counted it in the
running period, and that is where it stays. The years before count as settled,
as in the billing year. Special payments count as in the running period:
additional advance payments up to the end of the contract; refunds and
additional payments settle an earlier bill and do not count. A bill of another
supplier is not its billing year (if it reaches back over its end, the year after
the settlement date its end falls in applies), and a baseline cut does not move
the start. A meter with
consumption per period has no billing year; there it stays as before (from the
first period or the day after the last booked bill). Up to 3.13 the balance
counted the whole term from the first reading once the period was over and
jumped without new data, on a switch to another supplier already the day after
the end. Basis: § 40b (1) EnWG (billing in periods that must not exceed one
year; final bill when supply ends). <!-- /doc-claim -->

<!-- doc-claim: special-payments-billing-year (SpecialPaymentsLikeTheBillingYearTest) -->
**Special payments as in the billing year *(v3.15.0, [#114](https://github.com/Bingerminger/energietracker/issues/114))*:**
In the running billing period and in the billing year of its end, a contract
counts **only additional advance payments up to its end** among the special
payments, also when it starts with its period or within it. This applies to
`current_balance`, `projected_end_balance`, `special_payment_net`,
`special_payments`, `balance_measured.special_net` and `balance_path`.
Refunds and additional payments never count there; an ended contract is settled
by the captured and booked final bill (`settled_until`). Up to v3.14 a contract
that started with its period or within it counted all special payments, also
those after its end, and the card was off the billing year by them. <!-- /doc-claim -->

<!-- doc-claim: settled-by-hand (SettledByHandNoteTest) -->
**Settled by hand *(v3.15.0)*:** An ended contract without a booked final bill
carries `settled_by_hand` when a refund (on a credit) or a back-payment (on an
amount due) was entered by hand after its end:
`{date, kind, amount, of, full}` with the day of the last payment, `refund` or
`surcharge`, the sum of the payments, the amount of the result and `full` when
both match to the cent. Payments of a captured bill and payments with the other
sign do not count. The balance stays the result; the card shows “settled on …”
or “partly settled: … of …” next to it. Otherwise the field is missing
(additive); the AI reads it in `get_contracts`. <!-- /doc-claim -->

<!-- doc-claim: advance-missing (BalanceOutlookWordsTest) -->
**No advance, no balance *(v3.15.0, [#122](https://github.com/Bingerminger/energietracker/issues/122))*:**
A running contract of a utility with advance payments that has no advance above
€0 entered for its running period (from `balance_from` to `settle_on`) carries
`advance_missing: true`. The numbers stay; they are costs then, neither credit
nor additional payment (like `price_missing`). The AI reports
`meaning: no_advance` and no `verdict`, as does `/api/summary` (`verdict: null`). For forecasts (`expected_balance`,
`settle_balance`) and the running period so far (`balance_today`,
`balance_measured`) its sentence talks about the advance (“the advance is
likely not enough, about … short”); “credit” and “additional payment” only
belong to results. `meaning` stays. <!-- /doc-claim -->

<!-- doc-claim: next-advance (FutureAdvanceTest) -->
**First advance only later *(v3.15.1, [#137](https://github.com/Bingerminger/energietracker/issues/137))*:**
An advance that has been entered counts for `advance_missing` from the start of
the period to `settle_on`, even if it only starts later (contract from 1 January,
first advance from 1 February). Up to v3.15.0 only what applies up to today
counted; the numbers were then called costs although the future advances were
already deducted. If none applies today yet, the additive `next_advance` names
the next one: `from`, `amount_eur`, plus `every_months` and `dates_per_year`
where the plan has them. `current_advance_amount` stays `null` until then; an
advance from a day in the middle of a month applies there from the first of the
next month. <!-- /doc-claim -->

**Advance plan of the feed-in *(v3.15.0, [#128](https://github.com/Bingerminger/energietracker/issues/128))*:**
A feed-in contract accepts `advance_payments` (the same rows as for
electricity, `from`, `amount_eur`, optional rhythm); up to v3.14 `POST` and
`PATCH` silently dropped them. If an advance above €0 applies in the running
billing year, the current row carries `feed_in_plan: true` (additive, only when
set), and `current_balance`/`projected_end_balance` are **remuneration minus
advances** (positive: something follows with the settlement, negative: the grid
operator asks for money back), `advance_paid` the advances paid up to today: the
one for a month from the 15th of the following month (section 26 (1) EEG: by the
15th for the previous month; country core, outside Germany from the first of the
month), a row with its own dates or rhythm on its date. In the outlook and the
monthly rows every advance counts for the month it is paid for, like every plan
under the setting `advance_counting`.
`suggested_advance`, `advance_ongoing` and `projection_uncertain.suggested_range`
stay `null` for the feed-in: the grid operator sets the advance. If a row does not start on the
first of a month, saving answers with `warnings: ["feed_in_advance_mid_month"]`
(it is saved anyway). Without a plan everything stays as before (the claim, no
`advance_missing`).

<!-- doc-claim: feed-in-outlook-api (FeedInOutlookTest) -->
**Feed-in without an expectation *(v3.15.1, [#136](https://github.com/Bingerminger/energietracker/issues/136))*:**
With an advance plan but without the weather model
(`projection_method: flat_average`), `projected_end_balance` and `verdict` are
`null` as long as fewer days are measured in the billing year (from the first
reading to the last) than are left until the settlement. The row, `/api/summary`
(`contract`) and the AI (`get_contracts`) then carry the additive
`feed_in_outlook_missing: true`, and `payouts.open_at_settle` is `null` as well.
`current_balance` and `balance` in `/api/summary` stay: that amount is measured.
Up to v3.15.0 the average of a few winter days stood against all advances of the
year, with `verdict: reclaim`. <!-- /doc-claim -->

Without a booked bill after the contract start nothing changes. Up to v3.5 the
balance always started at the contract start; on a contract over several years
every year without a booked settlement stayed in the balance.

**Advance payment with a rhythm *(v3.9.0)*:** a row of `advance_payments`
(every utility, water too) optionally carries `every_months` (`2` or `3`; `1`
means monthly and is not stored) and `due_dates` (dates, ascending, none before
`from`; regular dates give `every_months`). Anything else → 400
`errors.contract.advanceEveryInvalid` or `errors.contract.advanceDueBeforeStart`.
The amount applies per due date: every N months from `from` (day clamped at the
end of a month) or on the dates and then yearly on the same days, until the
next row. *(v3.15.1)* If a row names exactly one due date and `every_months` `2`
or `3`, it is the first one: the instalments run from it every N months; without
`every_months` a single due date counts once a year as before. `advance_paid`, `advance_remaining`, `balance_path` and the forecast
count each instalment in full on its day; `suggested_advance` then applies per
due date (rest ÷ instalments still due). New fields per contract, only with a
rhythm (additive):

| Field | Meaning |
|---|---|
| `current_advance_every_months` | rhythm of the current advance payment in months |
| `next_advance_dates` | the next due dates after today (at most six, one year); *(v3.13.0)* a due date today already counts in `current_balance` and is no longer listed |
| `current_advance_dates_per_year` *(v3.14.0)* | only for named dates without a rhythm (unequal gaps, about four a year, one moved by a weekend): instalments per year, as many as the app counts. The amount then applies per due date, the interface says “per due date” instead of “a month” |

**After the last due date *(v3.14.0)*:** if the dates of a row do not cover a
whole year, for example the first plan after moving in, payments continue after
the last date at the pace of the plan instead of yearly. The pace is the gap
between the last two dates, only if all gaps are equal and one, two or three
calendar months long. A yearly plan covers at least ten months with its dates
(number × pace): ten to twelve monthly, five two-monthly or four quarterly
dates. It stays as before; a plan with eleven dates gets no twelfth. The assumed instalments carry
`assumed: true` in `advance_dates` of the monthly rows and count in balance,
forecast and suggestion. Only the last row of the plan assumes: with a new row
(the new plan from the bill, or the advance payments paid according to the bill
from the inbox) the assumption ends, and in between only what is named counts,
as before. Per contract in addition (additive, only then):

| Field | Meaning |
|---|---|
| `advance_plan_end` | last named due date of the plan |
| `advance_assumed_from` | first assumed due date after it |

*(v3.15.0, B-06)* If the plan runs every two or three months, a new advance row without its own `due_dates` takes over the due dates of the row before it when
saved (in the yearly rhythm from its `from`) and its `every_months`, unless it names another rhythm; saved rows stay.
*(v3.15.1)* If the row before it has only one due date, the new row takes over the rhythm and the next date of that series from its `from`.
*(v3.15.0, F1045)* Agenda kind `price_change_reading`: “take a reading at the price change” on the day of a new working
price (not the contract start), `ref.price_from`; announced up to the end of the window, due from three days before to
three days after, done with a reading in these days (`ref.near_from` to `ref.near_until`). *(v3.15.0, st27)*
`ref.trigger`: `price` (entered price row), `tax` (tax change on the working price, country core, then also
`ref.tax_change`) or `new_year_price` (open notice `new_year_price`); “price stays the same” ends `tax` and
`new_year_price`. *(v3.15.0, E40)* Can be ticked off
(`can_mark_done`, `POST /api/agenda/done`): the history entry carries the reason `activity.reason.notRead`
(“no reading taken”); the interface offers “I won’t take a reading” for it. A price counts if the contract applies on its
day as in the contract selection: a running contract (`auto_renews`) keeps applying after its stored end until a successor
begins; an ended one does not.

<!-- doc-claim: new-year-price (NewYearPriceTest) -->
*(v3.15.0, C1)* Agenda kind `new_year_price`: **new year without a new price.** If a contract applies on 01 January (by
the rule of the contract selection) and has no price entry from 01 December of the year before (unit price, standing
charge, capacity and metering price, prices per member, water per part), the notice is shown in “To do” from 01 December to 31 January,
in the calendar on 01 January (`ref.year`, `ref.price_from`, `ref.last_price_from`, `ref.until`). *(v3.15.1, #138)* The
amount for module 1 (`grid_reduction`) is not a new price: it comes from the grid operator, the notice stays. Not for offers, feed-in,
monthly prices and dynamic tariffs, without any price, with a price guarantee beyond 01 January and for a meter out of
service. Can be ticked off (`can_mark_done`) with the reason `activity.reason.priceUnchanged` (“price stays the same”), for
the year (occurrence on 01 January); a new price completes it from the data. The same rule adds `new_year_price` to the
contract list (`GET /api/utility/{u}/contracts` and a single contract) with `year`, `from`, `last_price_from`, `until`,
`uid` and `occurrence`, only while the notice is open.
<!-- /doc-claim -->

<!-- doc-claim: tax-change (ElectricityTax2027Test) -->
*(v3.15.0, st27)* **Tax change on 01 January** (country core, `Charges::taxChanges`, promulgated values only; today the
electricity tax: 20.50 → 1.00 €/MWh on 01 January 2027, back to 20.50 on 01 January 2028): `new_year_price` then also
asks with a price guarantee beyond 01 January, and only a price entry from 01 January counts as new. Agenda
(`ref.tax_change`) and contract list (`new_year_price.tax_change`) carry the change: `tax` (`electricity_tax`), `on`,
`rate_before`, `rate_after`, `unit` (`EUR/MWh`, net), `direction` (`down`, `up`), `source`, `pass_on` (`null` or
`{source}`: duty to pass it on with no exception for price guarantees, 2027 `de.enwg.118.55`), plus for display only
`ct_per_kwh_net`, `vat_pct` and `ct_per_kwh_gross` (rounded to hundredths of a cent). The app does not calculate with the rate.
The AI tool `get_deadlines` also reads `ref.trigger` and per entry `tax_change` with `tax`, `on`, `direction`, `pass_on`
and the rates `rate_before`, `rate_after` plus the difference `ct_per_kwh_net`, `ct_per_kwh_gross` as number objects
(basis `law`, the difference `derived`).
<!-- /doc-claim -->

Both also appear in `values_on` of the contract list, together with
`advance_dates_per_year` as above. The agenda reports the end as kind
`advance_plan_end`. In the workshop (`POST /api/forecast/scenario`)
`billing.advance_dates_per_year` and `advance.dates_per_year` carry the
instalments per year of named dates without a rhythm; the current advance
payment then shifts per instalment by the costs of twelve divided by this
number of months.

Without a rhythm all values stay as before. Water: `schmutzwasser.base_prices`
*(v3.9.0, optional)* is the standing charge of the waste water
(`eur_per_month`); it counts in costs, balance and forecast like the one of the
drinking water.

**Full payment on the due day *(v3.13.0)*:** with the setting
`advance_counting: "due_day"` (day `advance_due_day`, below under
`PATCH /api/settings`) every monthly row counts like a row with a rhythm: a full
payment on each due day within the contract. Monthly advance payments then also
carry `current_advance_every_months` (`1`) and `next_advance_dates`;
`advance_paid`, `balance_measured`, `advance_remaining`, `balance_path`,
`months_left` (payments still due) and `suggested_advance` count by due dates,
monthly rows carry `advance_dates`, and `advance_measured_eur`, the billing years
and `…/bills/{id}/check` count each payment in the period its day lies in.
Nothing is stored on the contract. With the default `pro_rata` every response
stays as it was.

### Contracts day-exact, cancellation deadline *(v2.9.0)*

**Contract fields (additive, optional):** `notice_period_days` (0–730, takes
precedence over `notice_period_months`), `notice_mode` (`term_end` |
`month_end` | `any_day`, `null` = automatic) and `auto_renews` (`false` =
cancelled). Invalid values → 400 `errors.contract.noticeDaysOutOfRange` or
`errors.contract.noticeModeInvalid`. Meaning: [data model](datenmodell.md).

**Monthly rows** (`…/consumption`, gas/electricity/district heating/heating
oil/pellets/PV): contract and prices apply from their own day. `contract_id` is
the contract with the most days in the month; new are `contract_assumed`
(`true` = the contract has expired and runs on without a successor) and — only
with more than one contract in the month — `contract_parts[]`, each entry with
`contract_id`, `days`, `kwh`, `kwh_cost`, `base_price_eur`, `advance_eur`,
`bonus_eur`, `cost`, `assumed`. The totals of the monthly row are the sums of the
parts. *(v3.12.0)* Water likewise: contract and the prices of all three
components apply from their day, a month with two contracts carries
`contract_parts[]` (plus per part `m3` and `trinkwasser`, `schmutzwasser`,
`niederschlagswasser` with quantity and cost); up to v3.11 water stayed with
the contract and price of the first of the month. `trinkwasser.ct_per_m3` is
then the month's average price (cost ÷ quantity). *(v3.7.0,
additive)* Months with a bonus carry `bonus_items[]` — per bonus
`credit_date`, `amount_eur`, `type` (`sofort`, `wechsel`, `neukunde`,
`sonstige`) and `label` (note); their sum is `bonus_eur`. `monthly_total` of
the whole utility then also has `bonus_eur` and `bonus_items`. `cost` stays
net of the bonus; the “Costs” tile shows `cost + bonus_eur` and the bonus as a
line of its own.

**`contract-status`, new fields per contract:**

| Field | Meaning |
|---|---|
| `renewed` | expired, without a successor, not cancelled: runs on (`is_current: true`); the balance runs up to the next billing date |
| `cancel_by` <!-- doc-claim: contract-status-cancel-by --> | last day on which the cancellation can arrive (cancellation deadline, [legal sources](rechtsgrundlagen.md) no. 52: if the contract ends on the last day of a month, the last day of a month); today for contracts that can be cancelled at any time (`open_ended`, `min_term`); `null` for renewed contracts (`renewed`), in basic supply (`basic_supply`, *v3.14.0* also before the end) and without a notice period (`unknown`) |
| `days_to_cancel` | days until `cancel_by` (negative = passed) |
| `cancel_end` | *(v3.13.0, additive)* the end that `cancel_by` cancels to: in the extension of district heating (`renewal_term`) its end (day before `switch_date`), otherwise the contract end (`null` without an end) |
| `switch_date` | earliest day with the new supplier |
| `notice_basis` <!-- doc-claim: contract-status-notice-basis --> | `fixed_end` (end entered, cancellation at the end of the term), `open_ended` (can be cancelled at any time), `min_term` (at any time, at the earliest at the end of the minimum term), `renewed` (runs on after its end, the notice period is in the contract), `renewal_term` (district heating in Germany after the end: extension by five years under § 32 AVBFernwärmeV, `cancel_by` is its cancellation day), `basic_supply` (basic supply, electricity and gas in Germany: two weeks’ notice to any day, whatever is entered for notice period, mode and end, but never beyond an entered end: if it lies before the two weeks are up, the switch date is the day after it *(v3.14.0)*; *v3.14.0* also before the end and without an end, up to v3.13 only after the end) or `unknown` (no notice period maintained) |
| `remind_basis` | `cancel_by` or `end` — what `remind_stage` and `should_remind` refer to; `null` for open-ended and renewed contracts (no staged reminder); *(v3.13.0)* `cancel_by` for district heating in its extension (`renewal_term`) |
| `cancel_missed` | deadline passed, the contract runs on beyond its end |
| `price_increase` | next entered increase: `{from, working_price_ct: [old, new] \| null, base_price_eur: [old, new] \| null}`, otherwise `null`. *(v3.11.0, additive)* `announced_on` (date of the letter on the new price or `null`), `special_termination_until` (terminate by … according to the letter or `null`), `vat_only` (only the VAT changes), `supply_kind`, `termination` (`special`, `basic`, `unknown` or `null`: no special right to terminate, e.g. district heating, pure tax change, country not DE), `legal_deadline` (day before the change), `deadline` (the earlier of both), `notes` (sentences of the note, catalogue `rights.priceNote.<note>`: `special`, `basic`, `unknown`, `stepped`, `vat`, `heat`) and `note_params` (`{gvv}`) |

**Renewed contracts** <!-- doc-claim: contract-status-renewed --> *(as of
v3.13.0)*: how a contract can be cancelled after its end is in the contract;
the app invents no notice period (`notice_basis: renewed`, `cancel_by` and
`switch_date` `null`, legal sources no. 59). With a rule: an entered successor
contract (`renewed`, `switch_date` = its start), basic supply (`basic_supply`,
`switch_date` = today + 15 days, without a dated deadline) and district heating
in Germany (`renewal_term`). Up to v3.3 `cancel_by` was today every day, up to
v3.10 “at most one month’s notice” applied.

**Basic supply** *(v3.14.0)*: electricity and gas in Germany with
`supply_kind: basic` also count two weeks to any day before the end and without
an end, whatever is entered for notice period, mode and end: `notice_basis:
basic_supply`, `switch_date` = today + 15 days, `cancel_by` and
`days_to_cancel` `null`. Up to v3.13 the entered notice period applied before
the end, and without one there was no date. As before: a contract that does not
run today (starts later or is over) and one that does not renew
(`auto_renews: false`) and ends before the two weeks are up. *Changed values:*
`switch_date`, `cancel_by`, `days_to_cancel`, `remind_basis` (`end` instead of
`cancel_by` when an end is entered) and `cancel_missed` (never `true`);
“Check switch” (`…/tariff-switch`) switches on the same day.

**Changed values:** months with a contract switch or a price change in
mid-month, advances in the first and last contract month (pro rata) and
consumption after a contract end without a successor (previously €0).
`days_until_end` still counts down to the contract end; `remind_stage` and
`should_remind` refer to `cancel_by` when a notice period is maintained
(`remind_basis: "cancel_by"`).

**`tariff-switch`:** the `current` block additionally carries
`notice_period_days`, `notice_mode` and `renewed`; a renewed contract forms the
commitment chain instead of reporting "no running contract".
*(v3.15.1)* `year1_eur`, `year2_eur` and `monthly[].cost` include all fixed costs
for contract and offer: standing charge, capacity and metering charge of district
heating (if an offer names none, those of today’s contract) and the reduction
under § 14a module 1 (always that of today’s contract).

**`tariff-comparison` (retrospective):** real contracts show what the bill
booked (with two contracts in a month, only their part). Shadow contracts count
as a price sheet for **all** months of the period, before their first price
entry with its price — up to v2.8 only for their own term, which made a summer
offer without a winter look cheaper. *(v3.15.1)* `vs_real_eur` and `vs_real_pct`
of an offer count only months that are fully billed (a contract with a unit price
on every day); additive `vs_real_months` gives their number, without any such
month 0 and both `null`. `total_eur` and `consumption` still refer to the whole
period. Since v2.12.0 the response carries
`years`: the years with consumption data, newest first — even when the chosen
year is empty, so the year picker stays usable.

**`PATCH /api/settings`:** `billing_cycle_anchor_*` must be a calendar day
`MM-DD`, otherwise 400 `errors.settings.valueInvalid`.
`min_temp_days_forecast` is **deprecated** (without effect,
dropped no earlier than v4.0.0); it is still delivered and accepted. `baujahr` (a year from
1000 to 2100 or empty) takes effect again since v3.15.0: the workshop in three stages suggests the
heating surfaces from it. Since v2.13.0 the
same applies to `billing_cycle_anchor_heizoel` and `…_pellets`; new is
`billing_cycle_anchor_pv_einspeisung` (default `01-01`). *(v3.13.0)*
`advance_counting` is `pro_rata` (default, by the day) or `due_day` (full
payment on the due day), `advance_due_day` a whole number from 1 to 31 (default
1, the last day in shorter months; `null` or `""` restores 1); anything else →
400 `errors.settings.valueInvalid`. Both apply to all contracts
([Settings](einstellungen.md#counting-advance-payments-v3130)).

### Contracts: district heating fixed costs, `warnings` *(v3.1.0, additive)*

**District heating** (CALC-31) — five optional contract fields, `fernwaerme`
only:

| Field | Meaning | Limits |
|---|---|---|
| `capacity_kw` | connected load in kW | 0–100,000 |
| `capacity_prices` | capacity charge, dated list `[{from, eur_per_kw_year}]` | like the other price lists |
| `metering_prices` | metering charge, dated list `[{from, eur_per_year}]` | like the other price lists |
| `co2_g_per_kwh` | emission factor of the heat network in g CO₂ per kWh | 0–2000 |
| `primary_energy_factor` | primary energy factor, only stored and shown | 0–5 |
| `co2_heat_ets1` | *(v3.15.0)* heat from an EU ETS 1 installation: `yes`, `no`, `unknown`; empty or `null` counts as `unknown`. Chooses the CO₂ price of district heating ([CO₂ price and sharing](#co₂-price-and-sharing-v310)) | one of the three values |

`null` or empty removes a value; a decimal comma is accepted. An invalid value →
`400` `errors.contract.valueInvalid`, a capacity charge without a connected load
→ `400` `errors.contract.capacityMissing`.

```text
fixed costs per month = base price + capacity_kw × capacity charge / 12 + metering charge / 12
Example without a base price: 10 kW × 60 / 12 + 120 / 12 = 60 € per month
```

The fixed costs count everywhere the base price counts — monthly rows
(`…/consumption`), `contract-status` including the balance, forecast and bill
check —, by calendar days of the month; effective dates in either list split
sections like a price change. `co2_g_per_kwh` replaces the `co2_fernwaerme` value
in `co2_kg` for the months of the contract and is the basis of the CO₂ price of
district heating ([CO₂ price and sharing](#co₂-price-and-sharing-v310)). Shadow
contracts do not count for it.

**`warnings`** — `POST` and `PATCH` of a contract (any utility) return the
saved contract, since v3.1.0 additively with `warnings` when there is something
to note. Values: `term_over_24_months` — for electricity and gas the minimum term
(`min_term_end`) ends more than 24 months after the contract start (§ 309 no. 9
BGB); *(v3.11.0)* `term_over_10_years` — for district heating more than ten years
(§ 32 AVBFernwärmeV). Up to v3.10 `term_over_24_months` came for every utility,
including district heating and water (GitHub #55). *(v3.15.0)* Both notes cite
German law and only come when the country (setting `country`) is Germany; up
to v3.14 they came in every country. The note is
not stored, the contract is; `GET` does not return it either. The interface
shows it after saving. *(v3.11.0, GitHub #54)* `contract_conflict`: the saved
contract contradicts another one; the rows are then in `conflicts`
([Coverage and conflicts](#contracts-phase-values_on-v340-additive)). Not
blocking.

```json
{ "success": true, "data": { "id": "c_strom_004", "start": "2026-11-01",
  "min_term_end": "2029-10-31", "…": "…", "warnings": ["term_over_24_months"] } }
```

### Group contract *(v3.1.0)*

Since v3.1.0 a contract can belong to a **meter group** instead of a meter
([#17](https://github.com/Bingerminger/energietracker/issues/17)) — e.g. a
dual-rate meter with peak and off-peak (HT/NT) whose two registers sit as two
meters in one group. Only for utilities with advance-payment contracts: gas,
electricity, district heating.

| Field | Meaning |
|---|---|
| `meter_group_id` | target of the contract; `meter_id` is then `null`. The group must belong to the utility and have members, otherwise `400` `errors.contract.targetInvalid` |
| `working_prices_by_meter` | optional `{meter_id: [{from, ct_per_kwh}]}` — a unit price of its own per member (peak/off-peak). If a member is missing, `working_prices` applies. Prices for a meter outside the group → `errors.contract.targetInvalid` |

`PATCH` with `meter_group_id` moves a contract onto a group, `PATCH` with
`meter_id` back onto a meter (then `meter_group_id` and
`working_prices_by_meter` are dropped). `GET …/contracts?meter_id=<group-id>`
returns the group’s contracts.

**How the app calculates.** Each member calculates its consumption at its unit
price. Standing charge, advance payments and bonuses are carried only by the
**first member** in the order of the meter list — so they count exactly once,
and every sum across meters (utility, overview, PDF, CSV, efficiency) is right
without a special path.

```text
Example (specification): peak 2,000 kWh × 30 ct + off-peak 1,000 kWh × 22 ct + 12 × €12 standing charge
                         = €600 + €220 + €144 = €964 per year
```

**No double counting.** A member may not have a real contract of its own in the
period of a group contract, and vice versa: `400`
`errors.contract.groupMemberOverlap` — end the old contract first. Shadow
contracts on the group are allowed. A group with contracts attached cannot be
deleted (`errors.meter.groupHasContracts`).

**Evaluations of the group** (sum of the members) come from the routes
`GET /api/utility/{u}/meter-groups/{id}/consumption`, `…/contract-status`,
`…/forecast`, `…/tariff-switch` and `…/bill-check` (class B), in the same form
as for a meter; the meter routes `…/meters/{id}/…` accept the group ID as well.
Differences:

- **Blended price.** The projection in the balance, the forecast and the switch
  decision calculate with a total amount. With prices per member they use a
  blended price, weighted with the members’ consumption over their last twelve
  months; the contract there carries `working_prices_blended: true`.
- **Bill check.** The members’ sections follow one another, each row with
  `meter_id` and `meter_name`; fixed costs count once (with the first member).
  The response carries `group_id`.
- **Members.** `contract-status` of a member additionally carries
  `group_contract: {group_id, contract_id}` — the balance sits with the group
  contract.
- **Forecast (v3.13.0).** If the group contract has unit prices per register
  (`working_prices_by_meter`, peak/off-peak), the quantity of a forecast month
  of the group is the sum of the forecasts of its registers (without sub-meters
  of a member); if a register has no forecast, the group calculates that month
  itself. Up to v3.12 the group took the median of its sum, which for
  electricity can differ from peak + off-peak once a calendar month has three
  values. The energy cost of a month uses each register’s quantity at its own
  unit price (up to v3.12 the total quantity at a price blended over twelve
  months), plus the standing charge and the advance payment of the group
  contract; `working_price_ct` and `unit_eur` are the price of that month. The
  forecast of a register stays without standing charge and advance payment. The “Forecast” page offers the group before its registers, the
  annual report counts it once, `/api/summary` names it at every register as
  `group_forecast_12m`. <!-- doc-claim: register-price -->
  *(v3.15.0)* The forecast of a register
  follows, day by day, the contract that applies to the register (an earlier
  contract of its own ends where the group contract begins) and prices its
  energy at the price the group contract has for this register on that day:
  dated prices day by day, prices per month with `price_carried` or
  `price_assumed` as for the group. With prices per register, the group is the
  sum of its registers plus `fixed_eur`, to the cent, in every month that all
  its registers forecast. Not so with one price for all registers (the group
  then calculates its own quantity) and on days without a price for the
  register (no contract day, no unit price): there each uses its own last known
  price. Up to v3.14 a register without a contract of its own priced every
  month at its last known price.<!-- /doc-claim -->
  *(v3.15.1)* **Without a group contract** the group’s money comes from the contracts
  of its meters: `fixed_eur` is the sum of their standing charges, `unit_eur` their
  average price by quantity. `contract_id` and `advance_estimated` stay `null`. Up to
  v3.15.0 the standing charges were missing.
- **Missing member (v3.14.0, additive).** <!-- doc-claim: members-missing -->
  A monthly row of the group carries `members_missing` (list of meter IDs) when a
  member should count in that month and has no row: from its own first month, out
  of service (`active: false`) only up to its last. Typical cases are a register
  that was last read earlier and a meter replacement without a final reading. The
  total stays the sum of the members with a row, no number changes; a member
  without any row is never missing. The monthly table of the group (page of the
  utility, `?meter=<group>`) and the history of the forecast show
  “incomplete, without NT”, the AI `members_missing` at month, year
  and total of `get_consumption`. If a member in service has fewer than 6 monthly
  rows and therefore no forecast of its own, the group forecast carries
  `{code: "member_no_forecast", members: [{meter_id, name, months}],
  min_months: 6}` in `warnings`; its forecast months stay as they are. <!-- /doc-claim -->

Agenda, calendar and recommendations (cancellation deadline, contract end,
price increase) also run for group contracts. Background:
[Meter topology](../verstehen/13-meter-topologie.md#group-contract-v310).

### Remainder billing at the parent meter *(v3.9.0, additive)*

If a submeter (`parent_meter_id`) has a contract of its own or is billed through
the group contract of its group, the parent meter’s contracts only bill the
remainder: measured minus submeter, on the days with its own contract
([meter topology](../verstehen/13-meter-topologie.md#remainder-billing-v390)).
Gas, electricity, district heating and feed-in; not water. New fields, only
where the rule applies:

| Where | Field | Meaning |
|---|---|---|
| monthly row of the parent meter (`…/consumption`, also of a group) | `billed_kwh` | amount of its contracts (remainder, never below zero); `kwh` stays the measurement |
| group (monthly row, `…/contract-status`, group `bill-check`), since v3.10.0 | `rest_of.registers` | per register (member) `{meter_id, name, obis, measured, deducted, rest, billed}` (`billed` since v3.12.0), `short_kwh` only with a remainder below zero. Billing is per register (HT − HT, NT − NT, each at its own price); a register below zero does not count against another. The group’s blended price (forecast, balance estimate, tariff comparison) is weighted with this amount per register |
| there, `…/contract-status` (per contract), `…/bill-check` (`totals`) | `rest_of` | `{measured, submeters: [{meter_id, name, kwh}], rest, billed}` — `rest` = measured − submeters (signed), *(v3.12.0)* `billed` = the quantity the contract bills: never below zero per section or month, i.e. `rest + short_kwh` (the note names it). Plus only where present `estimated_kwh` (the submeter’s latest daily rate carried forward, at most 92 days), `open_days` (days without a submeter reading), `short_kwh` (remainder below zero, not billed), *(v3.15.1)* `settled_kwh` (offset against other days of the same reading interval, signed; then `billed` = `rest + short_kwh + settled_kwh`, 0 over the whole interval; only gas, and district heating split by degree days) |
| `…/bill-check`, rows and `totals` | `measured_kwh`, `submeter_kwh` | measurement and deduction per section; there `kwh` is the contract’s amount. *(v3.15.1)* Rows with `settled_kwh`: `kwh` = `measured_kwh − submeter_kwh + settled_kwh` |
| `…/forecast`, forecast months | `billed_kwh`, `deducted_kwh`, `rest_of` | costs and advance use `billed_kwh`; `kwh` stays the forecast of the measurement |

Totals across meters (`…/consumption` of the utility `monthly_total`, billing
year of the utility, annual report, PDF, CSV) keep counting the **amount** only
from meters without a parent and add the **money** of submeters with their own
contract (costs, advances, balance, bonuses). `contract-status`, bill check,
tariff comparison (`actual_kwh`, `consumption`, `expected_consumption`) and the
forecast workshop calculate with the remainder.

<!-- doc-claim: submeter-at-rate -->
**Submeter without a forecast of its own *(v3.14.0)*.**
If a submeter with its own contract has fewer than 6 monthly rows, the forecast
of the meter before it deducts it at its average daily rate of the last twelve
monthly rows (as before). The expected costs of the annual report
(`money.forecast`) now count its money at the same rate and in the same months:
quantity × unit price and the standing charge of its contract days. Marked as
estimated: `estimated_cost` (the estimated part of `cost`), `estimated_meters`
(names) and a sentence in `text`. Up to v3.13 this money was missing, the total
was smaller than its parts. The submeter’s own forecast stays `valid: false`,
`/api/summary` gives no `forecast_12m` for it: the daily rate knows no
seasons. <!-- /doc-claim -->

### Contracts: reduced grid fee, price model, credit notes *(v3.1.0, additive)*

**§ 14a EnWG, module 1** — electricity only: `grid_reduction: [{from,
eur_per_year, module: 1}]`, the annual reduction of the grid fee for a
controllable consumer (heat pump, wallbox). It applies day-exact as a
deduction from the fixed costs:

```text
fixed costs per month = standing charge − reduction / 12      example: €120/yr → €10 per month
```

Monthly rows (`…/consumption`) then additionally carry `grid_reduction_eur`;
`base_price_eur` is the standing charge minus the reduction. In the retrospective,
the switch decision and the dynamic tariff check it counts *(v3.15.1)* on both
sides — it applies equally to every supplier, an entry on the offer does not count
(up to v3.15.0 on neither side in the switch decision, otherwise only for the
contract). Module 2 (a
meter of its own) is calculated without a field: a meter with its own contract
([Electricity](../verstehen/02-strom.md#controllable-consumers-v310)).

**§ 14a EnWG, module 2** *(v3.15.0, additive)* — electricity only:
`grid_module2: true` marks the contract of a separate metering point with the
reduced grid unit price (40%, determination BK8-22/010-A, tenor 2). The mark
changes no cost calculation (the price is in the contract’s unit price); it
tells the metering charge check that an agreement under § 14a EnWG exists for
the metering point (cap under § 30(1) no. 4 MsbG), and the AI reads it
(`get_contracts`, `grid_module`). Only `true` is stored; `false`, `"no"` or
`null` remove the field, any other text → `400` `errors.common.boolExpected`.
Module 2 is an alternative to module 1: with an entry in `grid_reduction` on the
same contract → `400` `errors.contract.module2WithModule1`. For utilities other
than electricity the field is not stored.

**Price model** — `price_model` on every contract except water:

| Value | Meaning |
|---|---|
| missing, `fixed` | prices with effective dates as before; `fixed` is not stored |
| `monthly` | a real contract with prices per month (e.g. a dynamic tariff as it was billed); set by the monthly price import |
| `dynamic` | **only an electricity shadow contract** for the dynamic tariff check, with `dynamic: {markup_ct_per_kwh, base_eur_month, vat_pct, weighting}`, *(v3.15.0, additive)* `metering_eur_year` (extra cost of the metering system per year, 0 to 1,000, only if given) — otherwise `400` `errors.contract.dynamicShadowOnly` |

An unknown value → `400` `errors.contract.priceModelInvalid`. Within `dynamic`
the mark-up is 0–100 ct/kWh, the standing charge 0–1000 € per month, VAT
0–30 % (default 19); `weighting` is always `flat`. *(v3.15.0)* The same rule
applies when restoring a backup: the import rejects values outside it
(`number:dynamic.<field>`, `object:dynamic`, `value:price_model` in
`detail.problems`); up to v3.14 even a mark-up below 0 went through. How monthly prices come out
of it: [Wholesale prices and dynamic tariff check](#wholesale-electricity-prices-and-dynamic-tariff-check-v310).

**Monthly prices from a file** — `POST
/api/utility/{u}/contracts/{id}/prices/import-csv[?dry_run=1]`, body
`text/plain`, one line `month;ct_kwh[;standing_charge]` each (month as
`MM.YYYY`, `MM/YYYY` or `YYYY-MM`; a header line is allowed). Each line becomes
a unit price (and a standing charge in € per month) from the first of the
month; entries with the same effective date are replaced, the price model
becomes `monthly`. Response `{months, from, to, base_prices, errors[{line,
text}]}`, in a dry run additionally `would_import`. No readable line → `400`
`errors.contract.priceImportEmpty`; water and feed-in →
`errors.contract.priceImportUnsupported`.

```text
monat;ct_kwh;grundpreis
01.2026;31,42;9,90
02.2026;29,87;9,90
```

**Credit notes from the direct marketer** — feed-in only:
`revenue_statements: [{from, to, amount_eur, kwh?, attachment_id?}]`, `to`
inclusive. A credit note replaces kWh × feed-in tariff for its period, spread
over the months day by day. A month then carries `revenue_source: "statement"`
(fully covered) or `"mixed"`. Example: a credit note for June 2026 of €23.40
appears in June exactly like that.

### Contracts: time-variable grid fee (module 3) *(v3.3.0, additive)*

**§ 14a EnWG, module 3** — electricity only: `grid_tou` describes the
time-variable grid fee from the grid operator’s price sheet, a standard tariff
and time windows with a different price per kWh. Example with made-up prices,
as on the heat pump contract of the example household “Own house with heat
pump and solar” (`eigenheim-modern`):

```json
"grid_tou": {
  "standard_ct": 8.1,
  "windows": [
    { "quarters": [1, 2, 3, 4], "from": "00:00", "to": "06:00", "ct": 2.4 },
    { "quarters": [1, 4],       "from": "17:00", "to": "20:00", "ct": 11.9 }
  ]
}
```

| Field | Meaning |
|---|---|
| `standard_ct` | grid fee per kWh outside the windows, ct/kWh (0–100); required as soon as there are windows |
| `windows[].quarters` | quarters in which the window applies: 1 = January–March … 4 = October–December; stored sorted and without duplicates |
| `windows[].from`, `windows[].to` | local time `HH:MM`, `to` also `24:00`; `from` lies before `to` — a window across midnight is two (`22:00`–`24:00` and `00:00`–`06:00`) |
| `windows[].ct` | grid fee per kWh in the window (0–100); below `standard_ct` low tariff, above it high tariff |
| `net` | *(v3.7.0, additive)* `true`: the amounts are on the contract **without VAT**; the flexibility analysis grosses them up with the app’s rate (that of the dynamic offer, otherwise 19 %, like the wholesale levers; `module3[].prices_net`, `vat_pct`). Missing or `false`: as entered (gross, as on the bill) — the field is only stored with `true` |

At most 24 windows. Numbers may also come as text with a decimal comma
(`"2,4"`). If two windows overlap, the first in the list applies. Invalid →
`400` `errors.contract.gridTouInvalid`; the message names the place
(`standard_ct`, `windows[1]`, `windows[1].ct` or `windows`). `null`, `{}` or an
object without a standard tariff and without windows removes the field; a
window that is not an object is dropped. For utilities other than electricity
`grid_tou` is not stored.

Balance, forecast and tariff comparison keep calculating with the contract’s
prices. `grid_tou` is only evaluated under
[flexibility](#valuing-flexibility-v330): per month with the meter’s real
contract (not a shadow contract) that applies on the first of the month.
Module 3 only exists on top of module 1 (`grid_reduction`) and with a smart
metering system — determination BK8-22/010-A of the Federal Network Agency; as
of and sources: [Use cases](../anleitungen/anwendungsfaelle.md), section G.

### `GET /api/para14a` — module 1 or 2 *(v3.15.0)*

“§ 14a: module 1 or 2?” under Tariff switch: does a separate metering point
with module 2 pay off for a heat pump or wallbox instead of the flat reduction
of module 1? Reads only, saves nothing (`Para14aService`, calculation in the
country core: `De\DeRules::gridModules`, Germany only). Without parameters:
pre-fill from your own data and the calculation with it; every parameter
overrides its value. The same function (`Para14aService::evaluate`, the
calculation alone via `CountryRules::charges()->gridModules`) is open to other
parts of the app.

| Parameter | Meaning |
|---|---|
| `device_id` | device: electricity meter in service with role `heat_pump` or `ev_charger`; a group of registers with the same role (HT/NT) is one device (its ID); default the first |
| `year` | year of the calculation: the current or the next; default the next as soon as its levies are in the country core |
| `kwh` | the device’s grid consumption per year (E) |
| `ap_ct`, `ap_net` | grid unit price, low voltage, in ct/kWh; `ap_net=1`: entered without VAT |
| `module1_eur`, `module1_net` | module 1 amount in € per year (price sheet, bill); without a unit price, the price is worked back from it |
| `own_point` | `1`: the device already has its own metering point; `0`: module 2 would add one |
| `module3_eur` | savings from module 3 per year (counts with module 1) |
| `supplier_base_eur_month`, `metering_eur`, `install_eur` | only without an own metering point: standing charge of the second contract per month, metering charge of the second metering point per year, one-off installation |
| `new_point` | *(v3.15.0, additive)* only without an own metering point and with PV: layout of the new metering point, `cascade` (default, solar stays usable) or `parallel` (next to the household meter, no solar power) |
| `solar_kwh`, `household_ct`, `feed_in_ct` | *(v3.15.0, additive)* only `parallel`: solar power that used to cover the device (kWh per year), household unit price and feed-in payment (ct/kWh, as on the contract); from these the lost self-consumption |

Numbers from 0, also with a decimal comma; limits `Para14aService::LIMITS`; only
`module3_eur` may be below 0 *(v3.15.1)*. An
invalid value, a year outside the range, an unknown device, another layout →
`400` `errors.para14a.valueInvalid`.

**Pre-fill** (`prefill`, origin per value in `input_source`: `prefill`,
`input` or `null`):

| Value | from |
|---|---|
| `own_point` | the device (register or group) has its own real contract, also one that continues without notice |
| `module1_eur` | `grid_reduction` on 1 January of the year (today at the earliest): on the device’s contract, else the parent meter’s, else the first electricity contract with a reduction (`from`, `contract_id`) |
| `kwh` | quantity of the last full calendar year without open days (`year`). *(v3.15.0, additive)* In a cascade the meter minus the meters behind it (`basis: cascade`, otherwise `reason: cascade`); behind the household meter with PV from the quarter hours of device and household meter (from 90% of the year): per quarter hour min(device, import at the household meter), solar covers the household first (BK8-22/010-A margin 117, as a cascade bills Z1 − Z2); the share applies to the annual quantity from the readings (`basis: intervals`, `consumption_kwh`, `grid_kwh`, `solar_kwh`, `coverage`; value: `grid_kwh`, without an own metering point and `parallel` the whole consumption); without quarter hours `reason: pv_behind`, otherwise `no_full_year`. *(v3.15.0, W4)* Estimated heat pump: `basis: estimate` with `low`, `high`; with PV the grid consumption `basis: estimate_grid` (`consumption_kwh`, `grid_kwh`, `solar_kwh`, range from the months), `parallel` all of its electricity |
| `module3_eur` | savings from [module 3](#valuing-flexibility-v330) in the last full year at the metering point where module 1 applies for the device (its own metering point or the parent meter), only with a real contract with `grid_tou`. *(v3.15.1)* Below 0 if module 3 costs more than it saves (up to v3.15.0 then 0); for day and night rate with a group contract the sum of both registers, only with quarter hours on both |
| `supplier_base_eur_month` | without an own metering point: standing charge of the contract at the parent meter or household |
| `metering_eur` | without an own metering point: cap at the new metering point with § 14a (§ 30(1) no. 4 MsbG, `rule`) |
| `solar_kwh` | *(v3.15.0, additive)* the device’s solar power from the quarter hours (`year`) |
| `household_ct`, `feed_in_ct` | *(v3.15.0, additive)* without an own metering point and with PV: unit price of the contract at the parent meter or household, payment of the first feed-in meter with a contract (`contract_id`) |

**Response** `{supported, reason, today, year, years, devices[], device_id,
inputs, input_source, prefill, pv, result, sources[]}`, *(v3.15.0, additive)* plus
`module3_assumed`, `result_assumed`, `dynamic`, and in `inputs` also `pv` and
`new_point`; without a device or
outside Germany only `{supported: false, reason: "no_device"|"country",
devices: []}` (no card). `devices[]`: `{id, name, role, is_group, meter_ids,
own_point, contract_id, module, parent_meter_id, cascade}` (`module`: 1, 2 or
`null`, as `grid_module` in `get_contracts`; *(v3.15.1)* on the day: module 1 from its
entry in `grid_reduction` until one with €0). *(v3.15.0, W4)* A heat pump **without a meter
of its own** is an estimated device `estimate:<grid connection>` with `estimated: true`
and `estimate` (`value`, `low`, `high`, with PV `grid`): only if a heat pump is chosen in
the setup **and** the house heats with its own electricity (“heat comes from:
electricity”, no heat meter with the role consumption), and only with a measured
summer month in the last full year. Estimated as the workshop estimates the heating
share at the grid connection: the extra consumption compared with summer (winter
lighting is counted in, hot water is missing), lower bound with the base load × 1.5 in
winter. `sources[]`: citable sources `{key, norm,
url, checked_on}` with `valid_from` (modules) or `year`, `assumed` (levies).

`result` (all amounts gross, € per year; `null` without grid consumption):

| Field | Meaning |
|---|---|
| `status` | `ok`; `need_price` without unit price and amount |
| `ap_ct`, `ap_source` | grid unit price gross, from the input (`input`) or worked back from the amount (`module1`): (amount − 80) ÷ 750 |
| `module1_eur`, `module1_source`, `module1_formula_eur` | module 1: amount (`input`) or €80 + 3,750 kWh × unit price × 0.2 (`formula`); `module1_formula_eur` always from the formula |
| `module3_eur`, `module1_total_eur` | savings from module 3 (below 0: loss) and module 1 in total |
| `without_module3` | *(v3.15.1, additive)* only with a loss from module 3, otherwise absent: `{module1_total_eur, advantage_eur, break_even_kwh}` of the same calculation without module 3 |
| `module2_saving_ct`, `levy_ct`, `levy_applies`, `levy_year`, `levy_assumed` | per kWh less grid fee with module 2 (60% of the unit price) and levies (CHP levy and offshore grid levy gross, only a heat pump with a new metering point of its own) |
| `extra_cost_eur` | standing charge × 12 + metering charge (new metering point only) |
| `module2_grid_saving_eur`, `levy_saving_eur`, `module2_total_eur` | module 2 in total = (grid fee + levies) × E − extra costs |
| `advantage_eur` | module 2 total − module 1 total; above 0: module 2 saves more |
| `break_even_kwh` | module 2 pays off from this grid consumption (rounded up, never below 0) |
| `install_eur`, `payback_years` | installation and years until it has paid for itself (only with an advantage) |
| `flags` | `without_grid_base_price`, `module1_floor_possible`, `module1_mismatch`, `module1_too_low`, `levy_assumed`; *(v3.15.0, additive)* `self_use_unknown` (next to the household meter without solar power: the loss is missing), `self_use_price_missing` (without the household unit price: no amount) |
| `year`, `device`, `own_point`, `vat_pct`, `valid_from`, `flat_eur`, `ref_kwh`, `stability`, `module2_share` | input values and values of the determination |
| `new_point`, `solar_kwh`, `household_ct`, `feed_in_ct`, `self_use_loss_eur` | *(v3.15.0, additive)* layout of the new metering point with PV (`null` with an own metering point or without PV) and, next to the household meter, the lost self-consumption L = solar power × (unit price − feed-in payment); module 2 total = (grid fee + levies) × E − extra costs − L, “pays off from” including L |

*(v3.15.0, additive)* Beside the calculation, read only:

| Field | Meaning |
|---|---|
| `module3_assumed` | module 3 by shadow contract: `{value, year, contract_id, label}` of the shadow with `grid_tou` and the latest start at the metering point where module 1 applies for the device; its windows over the whole last full year. Without quarter hours there `value: null, reason: no_intervals`; without such a shadow `null` |
| `result_assumed` | the same calculation as `result`, with the assumed module 3 instead of the real one (never added); `null` without an amount |
| `dynamic` | dynamic tariff for the device only (BK8-22/010-A margin 118): `basis: offer` with a contract of its own, a dynamic offer at the metering point and quarter hours (`label`, `months`, `delta_eur`, `delta_eur_low`, `delta_eur_high` as `GET /api/utility/strom/meters/{id}/dynamic-tariff-check`); `basis: profile` with quarter hours (`year`, `priced_kwh`, `own_ct`, `market_ct`, `profile_factor`, `advantage_eur`, `coverage`: exchange share of the grid consumption as in Flexibility); otherwise `basis: null` |

Example (made up): heat pump, 2027, unit price 8.00 ct net = 9.52 ct gross,
4,500 kWh, new metering point with €8 standing charge and €30 metering charge:
module 1 €151.40, module 2 257.04 + 85.36 − 126.00 = €216.40, advantage
€65.00, pays off from 3,646 kWh. With a metering point already in place:
257.04 − 151.40 = €105.64. Calculation and sources:
[Electricity](../verstehen/02-strom.md#module-1-or-2-v3150).

### Contracts: `phase`, `values_on` *(v3.4.0, additive)*

Every contract in `GET /api/utility/{u}/contracts` (also with `?meter_id=`)
and `GET …/contracts/{id}` carries two fields that exist in the answer only —
they are not stored, and a `PATCH` with them changes nothing:

| Field | Meaning |
|---|---|
| `phase` | `future` (starts after today), `current` (applies today), `renewed` (ended, runs on without cancellation), `past` (ended or replaced by a contract that started later), `shadow` (quote for comparison, counts nowhere) |
| `values_on` | `{date, working_price_ct, base_price_eur, advance_eur}`: unit price (minor unit per consumption unit, for water drinking water per m³), standing charge (€/month, for water drinking water) and advance payment from the effective plan (with special payments that change it) on the day `date` — today, for an ended contract its last day, for an upcoming one its first; a missing value is `null` |

The phase follows `ContractService::resolveForDate()` per target (meter or
meter group; quotes do not count): whoever applies today is `current` or
`renewed`; with overlapping contracts the later start wins and the older one is
`past`. `GET …/meters/{id}/contract-status` and
`…/meter-groups/{id}/contract-status` carry the same `phase` per contract
(there without `shadow`, quotes are not part of the balance). The interface
reads the status of both contract lists from it only and orders by phase:
upcoming, current (with renewed), ended, quotes. Up to v3.3 each list derived
it itself — the same contract was called “PAST” and “RENEWED”.

**Coverage and conflicts *(v3.11.0, additive, GitHub #54)*.** In addition every
contract carries `coverage` (per target, without quotes; `null` for a quote) and
the list `GET …/contracts` carries `conflicts` per contract. `coverage` comes
from `ContractService::coverage()`, the same source for phase, contract status
(`superseded_on`, renewal) and billing year (`periods[].assumed`); it follows
`resolveForDate()` day by day (a test compares every day):

| Field | Meaning |
|---|---|
| `coverage.from`, `coverage.to` | first and last day on which the contract bills (`to` `null` = open; `from` `null` = never bills, for example two contracts with the same start) |
| `coverage.assumed`, `coverage.assumed_from` | keeps billing beyond its effective end (ended, continued without notice), from this day |
| `coverage.superseded_on` | last day before the start of a later contract of the same target (“Superseded: applies until …”), otherwise `null` |
| `coverage.renewed_until` | last day of the continuation (the day before the next contract), `null` = open or none |
| `coverage.claimed_by` | `{contract_id, until}`: the continuation lies within the entered term of another contract of the same target — “assumed” in the billing year; otherwise `null` |
| `conflicts[]` | conflicts the contract is part of: `kind` (`overlap`, `nested`, `foreign_tariff`), `contract_id` (the contract the app uses, or the foreign tariff), `other_id` (the other one, `null` for `foreign_tariff`), `meter_id`/`meter_group_id`, for `overlap`/`nested` `from`, `until`, `days`, `other_end`, `fix_end` (the end with which the other entry matches the calculation), for `foreign_tariff` `signals` (`copy`, `document`, `price`), `other_utility`, `factor`, `price_ct`; plus `recommendation_id`, `dismissed`, `title`, `detail` (language of the request) |

Rules (`ContractService::conflicts()`, per target, without quotes): **`overlap`**
— a later contract starts before the entered end of an earlier one, runs at
least until then, and the overlap is longer than `OVERLAP_TOLERANCE_DAYS` (31);
**`nested`** — the later one ends more than 31 days before the earlier one; per
earlier contract only the first later start counts, an open end contradicts
nothing. **`foreign_tariff`** — `document`: the contract’s document is assigned
to another utility in the inbox (a correction by the user wins); `copy`:
supplier, tariff name and unit price at the start like a contract of another
utility; `price`: unit price outside `PRICE_BAND` (0.4 to 2.5) around the median
of at least two other contracts of the target. `copy` and `price` only count
together with `overlap`/`nested` or with each other. The calculation is
unchanged (the later start wins); the recommendation `r_contract_conflict`
(category `vertrag`, `evidence.rule` = `r_contract_conflict`, `evidence.kind`)
and the agenda kind `contract_conflict` carry the finding, plus
`advance_vs_cost` from the billing year (per meter or group the latest closed
period, if it ends within the last 24 months; the agenda asks on every request).

### Wholesale electricity prices and dynamic tariff check *(v3.1.0)*

What would a dynamic electricity tariff have cost? For this the app keeps the
wholesale prices (day-ahead, bidding zone Germany/Luxembourg) as **monthly
averages** in the pot `market_prices.json` (in the backup):

```json
{ "source": "smard", "area": "DE-LU", "unit": "ct/kWh",
  "months": { "2025-01": { "avg_ct": 11.414 }, "2025-02": { "avg_ct": 12.82 } },
  "imported_at": "2026-02-03T19:12:00+01:00",
  "attribution": "Bundesnetzagentur | SMARD.de (CC BY 4.0)" }
```

| Route | Purpose |
|---|---|
| `GET /api/market-prices` | the pot including `attribution` |
| `POST /api/market-prices/import-csv[?dry_run=1]` | file as body: a SMARD download with hourly or quarter-hour values (header with “Datum von” and the column “Deutschland/Luxemburg [€/MWh]”, decimal comma, “-” for missing) or simply `YYYY-MM;€/MWh`. Averages per month and replaces those months. Response `{months, from, to, rows, skipped}`, in a dry run additionally `would_import` and `preview` |
| `POST /api/market-prices/sync-smard` | fetches the monthly values of recent years from SMARD (Federal Network Agency). **Only on request**, never in the background. Response `{months, from, to}`; *(v3.15.0)* on failure or gaps from Energy-Charts in the same call (below) |

Errors: no values in the file → `400` `errors.marketPrices.noRows`; SMARD
unreachable or empty → `502` `errors.marketPrices.syncFailed`. Attribution:
“Bundesnetzagentur | SMARD.de (CC BY 4.0)”.

**Fallback source Energy-Charts** *(v3.15.0)*. If SMARD does not answer (error,
`429`, pause after `429`) or months of the last 24 full months are still missing
afterwards, the same call asks `api.energy-charts.info/price` (Fraunhofer ISE,
bidding zone DE-LU only) for the missing months in **one** request; the request
only holds the zone, start and end. Energy-Charts publishes the same data from
SMARD (CC BY 4.0, naming Energy-Charts.info required): protection against a
failed download, not a second measurement. Only answers with “CC BY 4.0” in the
licence field and in €/MWh are taken; a month needs prices for at least 90 % of
its quarter hours. The fallback **only fills gaps**: a month from it carries
`"source": "energy_charts"` (`{ "avg_ct": 8.0, "source": "energy_charts" }`); if
SMARD or a file replaces it later, the note goes with the old value. Additive,
only when set:

| Field | Meaning |
|---|---|
| `GET …/market-prices`: `energy_charts_months`, `energy_charts_days` | months and number of days with quarter-hour prices from Energy-Charts; `attribution` then names both sources |
| `sync-smard`: `energy_charts_months` | number of months from Energy-Charts |
| `sync-smard`: `unchanged: true` | SMARD does not answer, but no month is missing: no error, nothing written (`months: 0`) |
| `retry_at` in the pot | per source (`smard`, `energy_charts`), from when it is asked again after `429` (`Retry-After`, at most 24 hours); until then the app does not ask that source |

Further errors of both downloads *(v3.15.0)*: `429` `errors.marketPrices.rateLimited`
with `detail.retry_at`, `detail.source` and `detail.time` when the source asks for a
pause and nothing can be fetched without it (the interface waits out a pause of up
to 2.5 minutes and then asks once more); `403` `errors.marketPrices.off` (as `errors.weather.off`) when
`ET_MARKET_PRICES=off` locks every request ([Docker](../betrieb/docker.md)).

**Dynamic tariff check.** An electricity shadow contract with
`price_model: "dynamic"` is translated into monthly prices for the look-back
(`tariff-comparison`) and the switch (`tariff-switch`):

```text
unit price (month) = spot average × (1 + VAT) + mark-up      standing charge = base_eur_month
Example: 3,000 kWh, spot 10 ct, VAT 19 %, mark-up 15 ct, standing charge €10
         → 3,000 × 26.9 ct + 12 × €10 = €807 + €120 = €927 per year
```

A month without a market value takes the same month of an earlier year as an
assumption: a past one up to three years back, a future one *(v3.15.0)* from the
latest year with a price. The candidate’s row carries `price_model: "dynamic"` and
`dynamic_assumed_months` (number of assumed months in the comparison; up to v3.14
all assumed months within today ± 36 months in the tariff switch). If market data is missing entirely, the candidate is dropped
and the response carries `dynamic_missing_market: true`.

Without quarter hours the check works **without a load profile** with the
monthly average, as if consumption were spread evenly across the day. Evening
use usually costs more; a real dynamic tariff is billed per quarter hour via a
smart metering system (§ 41a EnWG). Background:
[Electricity → Dynamic tariffs](../verstehen/02-strom.md#dynamic-tariffs-v310).

**With your own load profile *(v3.3.0)*.** If consumption and wholesale price
per quarter hour exist for the meter ([flexibility](#valuing-flexibility-v330)),
the look-back (`tariff-comparison`) uses the consumption-weighted wholesale
price instead of the monthly average in every month in which at least 90 % of
the quarter hours have both. Consumption means *(v3.15.1)* what the contract of the
target bills: without sub-meters that have their own contract, for a group the sum
of its registers:

```text
spot (month)  = Σ (kWh × ct/kWh) ÷ Σ kWh      over the quarter hours with consumption and price
unit price    = spot × (1 + VAT) + mark-up
```

The candidate’s row then also carries `dynamic_profile_months` — the number of
these months, otherwise 0. The switching decision (`tariff-switch`) looks ahead
and stays with the monthly average.

### Valuing flexibility *(v3.3.0)*

Did shifting pay off? Control happens elsewhere — in evcc, Home Assistant or
the battery itself; Energietracker recalculates with consumption and wholesale
price **per quarter hour**. Only quarter hours that have both count, and only
the wholesale share — without taxes, levies and grid fee (the levers in
`insights` include VAT since v3.6.0, see below). Step by step:
[Valuing flexibility](../anleitungen/flexibilitaet.md); how the series are
stored: [Data model](datenmodell.md#quarter-hour-series-intervalsjson-v330).

| Route | Purpose | Class |
|---|---|---|
| `GET /api/flexibility?year=` | evaluation of a calendar year; *(v3.6.0)* `&summary=1` only the result card’s number | B |
| `GET /api/intervals` | index of the quarter-hour series | C |
| `DELETE /api/intervals/{id}` | delete one series | C |
| `POST /api/market-prices/sync-smard-intervals?year=` | fetch wholesale prices per quarter hour from SMARD | C |

`year` is a calendar year from 2018 to 2100, without it the previous year. The
year runs in the installation’s time zone (`timezone`) from 1 January 0:00 to
1 January 0:00.

**Where the quarter hours come from.**

| Source | Route | `source` |
|---|---|---|
| file from a portal (grid operator, metering operator, inverter) | `POST …/import-series` with values at 15, 30 or 60 minute intervals — [Import time series](#import-time-series-v310) | `import` |
| Home Assistant, Node-RED, scripts | `POST /api/ingest` with `timestamp` — [Timestamps and quarter hours](#timestamps-and-quarter-hours-v330) | `ingest` |
| wholesale prices day-ahead DE-LU | `POST /api/market-prices/sync-smard-intervals` — see below | `smard` |

A new value replaces the old one in the same quarter hour. Consumption can exist
for any meter of a utility with meter readings; evaluated are electricity and
the battery meters of PV generation.

**Evaluation — `GET /api/flexibility`.** Example: the example household
`eigenheim-modern` in 2025 (consumption made up, wholesale prices from SMARD),
lists shortened:

```json
{ "year": 2025,
  "prices": { "available": true, "coverage": 1, "area": "DE-LU" },
  "meters": [
    { "meter_id": "m_strom_waermepumpe", "name": "Wärmepumpe", "role": "heat_pump",
      "controllable": true, "coverage": 1,
      "months": [ { "month": 1, "kwh": 773.22, "coverage": 1, "priced_kwh": 773.22,
                    "cheap_kwh": 434.72, "negative_kwh": 12.28, "own_ct": 10.602,
                    "market_ct": 11.414, "profile_factor": 0.929, "advantage_eur": 6.28 }, "…" ],
      "total": { "priced_kwh": 3465.67, "cheap_kwh": 1942.37, "cheap_share": 0.5605,
                 "negative_kwh": 83.45, "own_ct": 9.732, "market_ct": 10.245,
                 "profile_factor": 0.95, "advantage_eur": 17.78 } },
    "…" ],
  "battery": {
    "months": [ { "charged_kwh": 103.05, "discharged_kwh": 94.8, "charge_ct": 10.373,
                  "discharge_ct": 12.119, "value_eur": 0.8, "month": 1 }, "…" ],
    "total": { "charged_kwh": 1694.7, "discharged_kwh": 1555.91, "charge_ct": 8.114,
               "discharge_ct": 11.612, "value_eur": 43.15 } },
  "module3": [
    { "meter_id": "m_strom_waermepumpe", "name": "Wärmepumpe",
      "months": [ { "month": 1, "low_kwh": 300.44, "high_kwh": 30.93,
                    "standard_kwh": 441.85, "saving_eur": 15.95 }, "…" ],
      "total": { "low_kwh": 1346.55, "high_kwh": 120.19, "standard_kwh": 1998.92,
                 "saving_eur": 72.19 } } ] }
```

| Field | Meaning |
|---|---|
| `prices` | `available`: price series of the year exists; `coverage`: share of the year’s quarter hours with a price (0–1); `area`: bidding zone `DE-LU` |
| `meters[]` | per electricity meter with a consumption series for the year: `meter_id`, `name`, `role`, `controllable` (role `heat_pump` or `ev_charger` — consumption that can be shifted), `coverage` (share of quarter hours with consumption). Without prices `months: []` and `total: null` |
| `months[]` | per month with consumption: `month` (1–12), `kwh` (the month’s consumption), `priced_kwh` (of that in quarter hours with a price), `coverage` (share of the month’s quarter hours with consumption and price), `cheap_kwh`, `negative_kwh`, `own_ct`, `market_ct`, `profile_factor`, `advantage_eur` — `own_ct`, `profile_factor` and `advantage_eur` are `null` without a quarter hour with consumption and price, `market_ct` without a price in the month |
| `total` | over the months with an own price and a market average: the same figures without `month`, `kwh` and `coverage`, plus `cheap_share` (share of `cheap_kwh` in `priced_kwh`); `null` if no quarter hour has consumption and price |
| `battery` | battery: per month and in total `charged_kwh`, `discharged_kwh`, `charge_ct` and `discharge_ct` (wholesale price, weighted by quantity; `null` without quantity) and `value_eur`. Needs one PV generation consumption series each with the role `battery_charge` (“Battery (charging)”) and `battery_discharge` (“Battery (discharging)”) and prices, otherwise `null` |
| `module3[]` | per electricity meter with a consumption series whose real contract carries `grid_tou` on at least one first of a month in the year ([module 3](#contracts-time-variable-grid-fee-module-3-v330-additive)): per month and in total `low_kwh`, `high_kwh`, `standard_kwh` (consumption in the low, high and standard tariff) and `saving_eur`. Needs no wholesale prices |

```text
cheap           = quarter hour with a price below the simple market average of its month
own_ct          = Σ (kWh × ct/kWh) ÷ Σ kWh             own wholesale price, weighted by consumption
market_ct       = simple market average of the month; for the year weighted by kWh per month
profile_factor  = own_ct ÷ market_ct                   below 1: more consumption in cheap quarter hours
advantage_eur   = (market_ct − own_ct) × kWh ÷ 100     positive: saved compared with even consumption
value_eur       = (Σ kWh discharged × ct/kWh − Σ kWh charged × ct/kWh) ÷ 100
saving_eur      = Σ kWh × (standard_ct − ct/kWh of the window) ÷ 100

Example heat pump 2025: (10.079 − 9.596) ct/kWh × 3,890.98 kWh ÷ 100 ≈ €18.8
                        profile factor 9.596 ÷ 10.079 = 0.952
```

`profile_factor` is `null` when the market average is around 0 (magnitude up
to 0.01 ct). For module 3, quarter and time of day of every quarter hour count
in local time; months without a contract with `grid_tou` are missing from
`months`.

**What you can do — `insights`** *(v3.6.0, additive)*. The same response
carries traffic light, levers and time windows (`FlexibilityInsightService`);
the interface only formats ([Flexibility, § 4](../anleitungen/flexibilitaet.md#4-the-page-card-by-card)):

| Field | Meaning |
|---|---|
| `signal` | price signal of the traffic light: `spot` (wholesale price per quarter hour), `tou` (without wholesale prices: module 3 time windows on the contract) or `null` |
| `season_now` | `summer` (April–September) or `winter` — the season of the action sentences, by today’s date |
| `pattern` | per `all`, `summer`, `winter`: `week[7][24]` (Monday first; per field `ct`, `level` `cheap`/`mid`/`expensive`), `hours[24]` (`ct`, `level`, `sun` 0–1 as a share of the strongest hour, `sun_level` `strong`/`some`/`none`), `windows[]` (the three cheapest windows of the week: `weekday` 1–7, `from`, `to`, `ct`, `below_ct`, `below_pct`, `sun`), `day_cheap`, `day_peak` (cheapest or most expensive three hours of the typical day), `days`, `mean_ct`, `min_ct`, `max_ct`, `cheap_ct`, `expensive_ct` (third limits; `null` for module 3, where the grid fee stages apply); `null` without prices and without generation |
| `levers[]` | per appliance and signal, biggest first: `kind` (`ev`, `heat_pump`, `battery`, `washer`, `dishwasher`), `meter_id`, `name`, `signal` (`spot`, `tou`, `solar`), `real` (`true` = on the contract as it is), `basis` (`measured` or `assumed` = sample value), `share`, `kwh`, `shift_kwh`, `eur` (€ a year, ≥ 1; *v3.6.0* for `spot` including VAT `vat_pct`), `window` per `summer`/`winter` (`weekday` or `null`, `from`, `to`, `ct`, `what` `cheap`/`peak`/`sun`/`low`; *v3.6.0* `plugged: true` when the window comes from the plug-in times — with plug-in times and solar power `null` in a season in which the car is never plugged in while the sun shines), for sample values `assumption`; *(v3.6.0)* `availability` (`ev`: `sessions` = charging windows from the evcc charging sessions, `day` = assumption “whole charging day”; otherwise `null`), `sessions` (number of charging sessions in the year) and `session_share` (share of the charging inside a charging window, 0–1), both `null` without charging sessions |
| `total_eur`, `total_real_eur` | sum of the biggest lever per appliance; of it only levers with `real` |
| `vat_pct` | *(v3.6.0)* VAT on the wholesale price in percent: `dynamic.vat_pct` of the dynamic offer, without an offer 19 |
| `ev_availability` | *(v3.6.0)* the car’s charging windows across all wallboxes: `basis` (`sessions` or `day`; *v3.7.0* `window` = your own plug-in time from the settings, without evcc), `sessions`, `share` (as above), *(v3.7.0)* `window` (`{from, until}` in hours or `null`); `null` without a wallbox with quarter hours. In `levers[]`, `availability` is then `window` too |
| `summary` | *(v3.6.0)* the result card’s number, one rule for page, report and overview: `year`, `eur` (`total_real_eur` if ≥ 1 — otherwise `total_eur`), `real` (which of the two), `dynamic_eur` (`total_eur` if `real` and more than €1 larger, otherwise `null`), `vat_pct`, `measured` (measured quarter hours: electricity, or generation and feed-in — only then does the overview show the tile), `action` (first sentence with a time window, with `real` first one with `real`; fields as in `actions[]`); `null` without a lever |
| `actions[]` | one sentence per appliance: the biggest lever with `real`, otherwise the biggest; *(v3.6.0)* if the one with `real` has no time window in the current season, the biggest if it has one; `kind`, `meter_id`, `name`, `signal`, `real`, `basis`, `eur`, `season`, `window` (current season), `other` (the other) |
| `solar` | with generation and feed-in per quarter hour: `generation_kwh`, `feed_kwh`, `charged_kwh`, `self_kwh` (generation − feed-in), `direct_kwh`, `self_share`, `more_kwh`, `more_eur`, `self_share_after`, `more_share`, `working_ct`, `feed_ct`; otherwise `null` |
| `achieved` | from the check: `profile_eur` (advantage of the controllable meters), `battery_eur`, `module3_eur` — each `null` without data |
| `missing[]` | what is missing: `prices`, `intervals`, `devices` (no wallbox or heat pump with quarter hours), `pv` (PV meters without quarter hours), `tariff` (neither a dynamic offer nor module 3 time windows) |
| `assumptions` | the assumptions: `heat_pump_share` (sample 0.3), `ev_share` (1), `appliances` (`washer`, `dishwasher` with `kwh_per_cycle`, `cycles_per_week`, `hours`), `window_hours` (3); *(v3.7.0, additive)* `ev_window` and `own` (each of `heat_pump_share`, `washer`, `dishwasher`, `ev_window`: `true` = your own value from the [settings](einstellungen.md#flexibility-v370), otherwise the sample value). An appliance with your own value has the basis `basis: own` in `levers[]`; 0 cycles a week = no lever |

```text
lever (spot, tou)  = Σ days (cost today − cost if the day’s free part (share) fills the day’s cheapest
                     quarter hours, at most at the highest measured power) ÷ 100
                     — for spot × (1 + vat_pct ÷ 100)
lever (battery)    = Σ days (discharging in the most expensive quarter hours without charging, at most the
                     house’s grid import + discharge − value today) ÷ 100 × (1 + vat_pct ÷ 100)
lever (solar)      = shifted kWh × (unit price − feed-in tariff) ÷ 100; only house connection and sub-meters
lever (appliances) = Σ days kWh per day × (average of all start times − best window) ÷ 100 (spot with VAT)
car (v3.6.0)       days → charging windows: per evcc charging session (`ev_sessions`) the quarter hours from
                     `created` (plugging in) to `finished` (unplugging), also across midnight; on days with a
                     charging window charging outside it stays where it is; days without a session as above
```

**Only the card’s number — `GET /api/flexibility?summary=1`** *(v3.6.0,
additive)*. Response `{year, summary}` with `summary` as above (or `null`),
without `prices`, `meters`, `battery`, `module3` and without the other fields
of `insights` — this is how the overview fetches its “Your lever” tile, without
the check per meter. `year` as above, without it the previous year.

```json
{ "year": 2025,
  "summary": { "year": 2025, "eur": 90.63, "real": true, "dynamic_eur": 250.75, "vat_pct": 19,
               "measured": true,
               "action": { "kind": "heat_pump", "meter_id": "m_strom_waermepumpe", "name": "Wärmepumpe",
                           "signal": "tou", "real": true, "basis": "measured", "eur": 39.68, "season": "winter",
                           "window": { "weekday": null, "from": 0, "to": 6, "ct": 2.4, "what": "low" },
                           "other": { "weekday": null, "from": 0, "to": 6, "ct": 2.4, "what": "low" } } } }
```

**Series — `GET /api/intervals`.**

```json
{ "series": [
  { "id": "e-strom-m_strom_waermepumpe-2025", "kind": "energy", "utility": "strom",
    "meter_id": "m_strom_waermepumpe", "unit": "kWh", "year": 2025, "step": 900,
    "slots": 35040, "filled": 35040, "from": "2025-01-01T00:00:00+01:00",
    "to": "2026-01-01T00:00:00+01:00", "source": "import", "updated_at": "…" },
  { "id": "p-de-lu-2025", "kind": "price", "area": "DE-LU", "unit": "ct/kWh",
    "year": 2025, "step": 900, "slots": 35040, "filled": 35040,
    "from": "2025-01-01T00:00:00+01:00", "to": "2026-01-01T00:00:00+01:00",
    "source": "smard", "updated_at": "…" } ] }
```

Sorted by `kind`, meter and year. `slots` are the year’s places, `filled` those
with a value; `from` and `to` the start of the first and the end of the last
quarter hour with a value (local time, `null` without a value); `source` the
source of the last write. The fields in detail:
[Data model](datenmodell.md#quarter-hour-series-intervalsjson-v330).

**Deleting — `DELETE /api/intervals/{id}`** removes the index entry and the file
and answers `{"deleted": true}`. Meter readings, daily values and the monthly
market averages stay.

**Wholesale prices — `POST /api/market-prices/sync-smard-intervals?year=`**,
without a body. Fetches the day-ahead wholesale price DE-LU per quarter hour from
SMARD (Federal Network Agency): first the list of weekly packages, then every
package of the year — about 53 requests. Conversion €/MWh ÷ 10 = ct/kWh. Before
1 October 2025 hours were traded; SMARD then carries the hourly value in all
four quarter hours. SMARD has quarter-hour values from October 2018. Future
quarter hours stay empty, existing values are replaced. **Only on request**,
never in the background; only the requests to SMARD go out (*v3.15.0* on gaps one to
Energy-Charts), none of your data.

```json
{ "year": 2025, "slots": 35040, "from": "2025-01-01", "to": "2025-12-31" }
```

`slots` counts the quarter hours taken over, `from` and `to` are the first and
last day with a value. Attribution: “Bundesnetzagentur | SMARD.de (CC BY 4.0)”.

*(v3.15.0)* If after SMARD a place stays empty on a **past** day of the period
(before today), the same call asks Energy-Charts in one request from the first to
the last such day (see [fallback source](#wholesale-electricity-prices-and-dynamic-tariff-check-v310)).
Hourly values apply to all four quarter hours. Energy-Charts **only fills empty
places**; the days are listed at the series index under
`source_days.energy_charts`, the series’ `source` stays. If SMARD later replaces
all places of such a day, it leaves the list. Additive in the result:
`energy_charts_slots` (filled quarter hours) and `retry_at` when Energy-Charts asked
for a pause and gaps remain. Without a missing past day, a silent SMARD is no
error (`slots: 0`). `GET /api/flexibility` names the days of the year as
`prices.energy_charts_days` (additive, only when above 0).

| Status | `code` | When |
|---|---|---|
| `400` | `errors.flexibility.yearInvalid` | `year` is not a year from 2018 to 2100 (`flexibility`, `sync-smard-intervals`) |
| `400` | `errors.flexibility.monthInvalid` | *(v3.5.1)* `month` is not a number from 1 to 12 (`sync-smard-intervals`) |
| `404` | `errors.intervals.notFound` | `DELETE`: no series with this ID in the index |
| `502` | `errors.marketPrices.syncQuarterHoursFailed` | `sync-smard-intervals`: SMARD unreachable, a package with an HTTP error or no value for the year — nothing is stored then. *(v3.15.0)* Only if Energy-Charts returns nothing either |
| `429` | `errors.marketPrices.rateLimited` | *(v3.15.0)* the source asks for a pause (`detail.retry_at`), and without it there is nothing new |
| `403` | `errors.marketPrices.off` | *(v3.15.0)* `ET_MARKET_PRICES=off` locks every request |

### `GET /api/utility/{u}/meters/{id}/forecast` *(extended in v2.8.0)*

Additionally per forecast month:

| Field | Meaning |
|---|---|
| `band_low`, `band_high` | uncertainty band (width `confidence_band_sigma`, default 1.28 σ ≈ 80 %) |
| `hdd_estimated` | normal heating degree days of the month (climate normal, otherwise your own history) |
| `contract_assumed` | `true` if the last contract continues as an assumption after the end of the contract |
| `method` | `blend(reg=…, seasonal=…)`, `seasonal_only`, `heat_model` (calendar month without own history, since v3.9.0 before the regression), `heat_model_summer` (likewise, heating model not reliable: base load from the measured summer months), `seasonal_interpolated` (interpolated values only, or the heating model does not know months this warm, fails the quality gate or has a base load below half the measured summer; for heating only from gaps of up to 62 days as long as there is a heating model), `regression_only` (without a heating model), `filled` |

At the top level:

```json
"hdd_source": "climate_normal",       // or "temperature_history", "consumption_months", null
"annual": { "value": 9387.3, "low": 8619.3, "high": 10155.4, "sigma": 1.28, "level_pct": 80 },
"warnings": [
  { "code": "history_short", "months": 8, "missing": [1, 2, 3, 4] },
  { "code": "no_climate_normal", "hdd_source": "temperature_history" }
],
"climate_normal": { "period": { "from": "1996-01-01", "to": "2025-12-31" },
                    "latitude": 51.34, "longitude": 12.37, "fetched_at": "…" }
```

`annual` is absent (`null`) when there are no twelve months with a band. The
forecast's advances come from the effective payment plan (special payments "with
effect" change it).

**Since v3.7.0 (#37, additive):** interpolated months do not form the seasonal
profile. A calendar month without a measured value and without a model gets
`method: "seasonal_interpolated"` (the interpolated values). `warnings` then
carries `{ "code": "interpolated", "months": 12, "readings": 2, "heat_basis": null }`,
and `heat_model` names its basis (`basis`: `months` or `intervals`).

**CO₂ price scenario *(v3.1.0, MKT-26, additive)*.** What a higher CO₂ price
would cost — shown next to the forecast only; `cost_estimated` and all other
values stay unchanged.

| Parameter | Meaning |
|---|---|
| `co2_scenario_eur_t` | scenario price in €/t (0–1000). Without the parameter the setting `co2_price_scenario_eur_t` applies; empty (`co2_scenario_eur_t=`) switches the scenario off for this request |
| `co2_scenario_from` | first year of the scenario (2021–2100); without it `co2_price_scenario_from` applies (default 2028) |

Invalid → `400` `errors.forecast.paramInvalid` like the other parameters. With
a scenario, every forecast month from `co2_scenario_from` on additionally
carries `co2_delta_eur` (the month’s extra cost including VAT), and at the top
level:

```json
"co2_scenario": { "eur_t": 150.0, "from": 2028,
                  "delta_ct_per_kwh": 1.83476, "delta_cost_12m_eur": 0.0 }
```

```text
delta_ct_per_kwh = (eur_t − CO₂ price of the year) × factor [kg/kWh] / 10 × (1 + 0.19)
```

`delta_ct_per_kwh` is the value of the first scenario month, `null` if the
forecast does not reach the year `from`. *(v3.15.1)* It has five decimal places;
the page rounds it to two (1.83 ct). Up to v3.15.0 there were three, and the page
rounded the rounded value once more (1.84). `delta_cost_12m_eur` sums
`co2_delta_eur` over the **first twelve** forecast months — if they lie before
`from`, the sum is 0. Factor and price as for `/api/co2-costs` (gas, heating
oil, heat via its energy source); without a factor (electricity, water, district
heating) `co2_scenario` is `null`, as it is without a scenario. In a country
without a CO₂ scheme `delta_ct_per_kwh` stays `null`.

### `POST /api/forecast/scenario` — forecast workshop *(v3.6.0, F1031, additive)*

Calculates a scenario for a meter or meter group against the baseline (the
forecast for the next twelve months). **Writes nothing:** no write lock, also
allowed with a read-only key. POST only because of the nested inputs. Guide
and method: [What if?](../anleitungen/was-waere-wenn.md). *(v3.15.0, K3b)* Without a user interface of its own: the
workshop per meter was dropped; the route calculates for the AI (`run_scenario`) and for a saved scenario in the
annual report. Where “the workshop” appears below, this calculation is meant.

| Field | Meaning (default) |
|---|---|
| `utility`, `meter_id` | required; meter or group. Unknown meter → `404` |
| `model` | `standard` (forecast), `last_year`, `trend` (`standard`) |
| `regression` | regression model of the forecast: `linear`, `polynomial`, `robust`, `segmented`, `sigmoid` (setting) |
| `winter_pct` | heating degree days ± % (−50…50; 0) — only the heating-dependent part |
| `room_temp_delta` | room temperature ± K (−5…5; 0) — heating threshold shifted, heating degree days from the climate normal or history |
| `saving_pct` | consumption − % (0…80; 0) |
| `baseload_pct` | base load ± % (−80…100; 0) |
| `ev_km`, `ev_kwh_per_100km` | electric car (electricity only): km per year (0…100,000) and consumption (5…60, required when km > 0) |
| `jaz_from`, `jaz_to` | SPF today and in the scenario (1…8, both or none; electricity with the heat pump role only) |
| `measures[]` | at most 10: `id` (A–Z, a–z, 0–9, `_`, `-`), `kind`, `label`, `heat_pct` (0…90), `base_pct` (0…90), `cost_eur` (0…10,000,000 or `null`), `active` (`true`) |
| `tariff` | `{"kind":"current"}`, `{"kind":"contract","contract_id":…}` (contract or offer of the meter), `{"kind":"custom","working_price_ct":…,"base_eur_month":…}` (€0 without `base_eur_month`), `{"kind":"cheapest"}`. *(v3.15.1)* **Fixed costs besides the standing charge** count on both sides: module 1 (§ 14a) stays, capacity and metering charges of district heating are the offer’s, otherwise today’s. An offer with today’s prices gives €0 |
| `budget_eur` | with a value: best combination of measures within this budget (0…10,000,000) |
| `price_pct` | *(v3.12.0)* heating oil, pellets: fuel price ± % (−50…100; 0) |
| `replace` | *(v3.12.0)* heating oil, pellets: heating replacement `{"to":"heat_pump"\|"pellets", "efficiency_old", "efficiency_new" (0.5…1), "jaz" (1…8), "power_ct", "pellet_ct" (0…200), "invest_eur"}`; empty assumptions use stated example values |
| `pv_size_pct`, `pv_kwp_now` | *(v3.12.0)* solar: system larger by % (0…300; 0), optionally today’s capacity in kWp (0.1…1,000) |
| `battery_kwh` | *(v3.12.0)* solar: add a battery, usable kWh (0…100; 0) |
| `self_use_pct` | *(v3.12.0)* solar: self-consumption ± % (−50…50; 0) |
| `feed_in_ct` | *(v3.12.0)* solar: feed-in tariff in ct/kWh (0…100) instead of the contract’s |

Invalid → `400` `errors.forecast.paramInvalid` with the field and the allowed
range. Utilities without the workshop (since v3.12.0 only heat output) answer
with `supported: false`, a short history with `valid: false`,
`reason_code: "too_few_months"` (solar without twelve full months: `pv_incomplete`).

The response has the same shape as in the German reference (shortened example
there): `months[]` (`ym`, `base_qty`, `scen_qty`, `base_cost`, `scen_cost`,
`base_cum_cost`, `scen_cum_cost`, `advance`, `heat_share`, band fields),
`totals` (`base`, `scenario`, `delta` with `qty_pct`, `cost_pct`), `band`,
`models` (`standard`, `last_year`, `trend` with `growth_pct`), `advance`,
`billing`, `tariff`, `offers[]`, `ranking[]`, `optimization`,
`winter_presets`, `capabilities`, `basis`, `warnings[]`, `inputs`.

- `ranking`: each lever on its own against the baseline (normal winter,
  current contract), sorted by `saving_eur` (positive = saves); `kind` =
  `room_temp`, `saving`, `baseload`, `ev`, `jaz`, `tariff`, `measure`.
- `optimization` (only with `budget_eur`): exact by enumerating every
  combination within the budget with the model; `lp` = linear relaxation with
  the simplex solver (`bound_eur` upper bound, `budget_value_per_eur` shadow
  price of the budget in € per € per year).
- `advance.method`: `billing_period` (advance payment + final balance ÷
  remaining months of the running billing period) or `year_twelfth`.
- `billing`: balance at the end of the running billing period (positive =
  additional payment); `null` without a period. `balance_so_far` is the period’s
  balance as in `…/billing-periods` (as of `as_of`). *(v3.6.0)* `rest_days`
  (additive): days after `as_of` up to the end of the month that have neither a
  reading nor a forecast month — estimated with the daily rate of the measured
  part of that month, standing charge and advance pro rata (payments by their
  day, `advance_dates`); before, they were
  missing from the end balance.
- `warnings[].code`: `room_temp_unavailable`, `last_year_unavailable`,
  `trend_unavailable`, `model_filled` (with `months`), `ev_unsupported`,
  `jaz_unsupported`, `no_heat_model`, `tariff_unsupported` (water),
  `tariff_no_price`, `no_offers`.
- `profile` *(v3.12.0, F1040, additive)*: examples, measures and words of the
  group, one source for the interface and MCP; it calculates nothing. `null` for
  utilities without a workshop. `group`: `heat_fuel`, `heat_grid`, `power_household`,
  `power_heat_pump`, `power_ev`, `water`. `presets[]`: only what has an effect here,
  each with `id`, `direction` (`more`, `less`), `apply` (the inputs of this endpoint)
  and `assumed` (the assumed example values, not guide values). `measures[]`: `kind`
  and `levers` (`heat`, `base`). `kind_aliases`: old kind → new kind.
  `preset_redirects`: old identifier for `?preset=` → new one. `levers`: `winter`,
  `room_temp`, `saving`, `baseload`, `tariff`, `ev`, `jaz`. `base_word`: `baseload`,
  `hot_cook`, `hot_water`, `usage`. `no_heat_model`: gas or district heating without
  a heating model. Without enough months (`too_few_months`) `presets` is empty.
- *(v3.12.0, F1040 phase 2, additive)* `calc`: `delivery` (heating oil, pellets) or
  `pv`; the other utilities have no such field, their response is unchanged. New
  groups `heat_delivery` and `pv`, new levers in `profile.levers`: `measures`,
  `model`, `budget`, `price`, `replacement`, `pv_size`, `battery`, `self_use`,
  `feed_in`; `profile.replace_targets` (what the heating can be replaced with).
  `capabilities.regression`: the choice of heating curve has an effect (only with a
  heating model).
- **`calc: "delivery"`:** `advance` and `billing` are `null`, `tariff` stays
  `current`. `delivery`: `unit`, `kwh_per_unit`, `base_units`, `scen_units`,
  `base_ct_per_unit`, `scen_ct_per_unit` (price per litre or kg), `assumed_replace`.
  `tank`: `stock`, `capacity`, `as_of`, `refill_level` (from `tank_warn_pct`), `base`
  and `scenario` each `{empty_on, refill_on}` (a date or `null` within the horizon;
  `scenario: null` after a heating replacement). `replacement` (with `replace`):
  `to`, `assumed`, `heat_kwh`, `energy_kwh`, `energy_units`, `cost`, `fuel_cost`,
  `saving_eur`, `co2_kg`, `fuel_co2_kg`, `payback_years`. With `replace` the scenario
  is the new heating (`totals.scenario.qty` = its final energy). New
  `ranking[].kind`: `price`, `replacement`; `warnings[].code`: `no_price`,
  `tariff_delivery`, `replace_same`.
- **`calc: "pv"`:** the whole household; `months[].base_qty`/`scen_qty` are grid
  import, `base_cost`/`scen_cost` the net electricity cost (import − revenue), plus
  per month `pv: {base, scenario, scenario_low, scenario_high}`. `pv`: `source`
  (`intervals` or `months`), `year`, `kwp`, `battery_kwh`, `assumed`, `prices`,
  `base`, `scenario`, `scenario_low`, `scenario_high`, each with `generation`,
  `feed_in`, `import`, `self_use`, `autarky`, `import_cost`, `feed_revenue`,
  `net_cost`. Without quarter-hours `scenario` is the midpoint of the range. New
  `ranking[].kind`: `pv_size`, `battery`, `self_use`, `feed_in`;
  `warnings[].code`: `pv_range`, `no_price`, `no_feed_price`, `feed_above_generation`.

In addition, since v3.6.0 `GET …/forecast` carries per month `heat_share`
(heating share from the heating model or `null`), `fixed_eur` and `unit_eur`
(cost of the month = `fixed_eur` + `unit_eur` × quantity) and at the top level
`heat_model` (`a`, `c`, `n`) and `hdd_base` — additive.

### `POST /api/forecast/scenario/household` — whole-house calculation *(v3.15.0)*

Heating, electricity and PV of the house together. **Writes nothing**; like
`/api/forecast/scenario` it is allowed with a read-only key. *(v3.15.0, K3b)*
Without the entry “What are you considering?”: the route calculates for the AI (`run_house_scenario`).
Errors: 400 `errors.forecast.paramInvalid` with the
path of the field (`heat.replace.jaz`), 404 `errors.meter.notFound` for an
unknown meter.

**Request** (every part optional; without parts it is the house today):

| Field | Values | Meaning |
|---|---|---|
| `heat.utility`, `heat.meter_id` | `gas`, `heizoel`, `pellets`; meter or group | the heating |
| `heat.measures[]` | as in the per-meter workshop (`id`, `heat_pct`, `base_pct`, `cost_eur`, `active` …) | insulation and saving; the cost of active measures counts towards the purchase |
| `heat.replace` | `to: heat_pump`, `jaz` (1 to 8), `efficiency_old` (0.5 to 1), `invest_eur`, `subsidy_eur`, `gas_disconnect` (gas only), `disconnect_eur` | heating replacement; assumptions left empty use the app's example value and are named |
| `power.meter_id` | electricity meter or group | the house connection; if not given, the one electricity meter without a parent with the household role (several: the group of exactly these meters) |
| `power.working_price_ct` | 0 to 200 | only where the contract has no unit price |
| `power.ev_km`, `power.ev_kwh_per_100km` | 0 to 100,000; 5 to 60 | electric car as a new load, evenly per day |
| `power.ev_charging` | `night` (default), `day`, `even` | *(stage 3)* when the electric car charges: evening and night 6 pm to 6 am, daytime 9 am to 4 pm, or evenly; only matters with quarter hours of the existing PV |
| `power.supply` | `household`, `p14a_m1`, `p14a_m2` | where the heat pump or wallbox draws its power; only `household` is calculated, the other two answer `valid: false`, `reason_code: supply_pending` (§ 14a comes with a package of its own) |
| `pv.size_pct`, `pv.self_use_pct`, `pv.feed_in_ct`, `pv.invest_eur` | as in the PV workshop | existing PV: larger, shift, feed-in tariff, purchase cost of the extension |
| `pv.new` | `yield_kwh` (required, 1 to 1,000,000), `kwp`, `orientation` (`south`, `south_east`, `south_west`, `east_west`, `east`, `west`, `north`, `other`), `self_use_pct_low` and `self_use_pct_high` (both or none, 0 to 100), `feed_in_ct`, `invest_eur`, *(E72)* `smart_meter` (`yes`, `no`, `open`; default `open`) | *(stage 2)* new PV from an offer: annual yield and self-consumption only from the offer, no default; the orientation is for information only. `smart_meter`: smart metering system with control device installed and tested; decides whether the limit of the EEG 2027 applies (see below) |
| `battery.kwh`, `battery.invest_eur` | 0 to 100 kWh | add a battery |
| `prices.change_pct_year` | −10 to 20, default 0 | price trend per year for the course |
| `prices.interest_pct` | 0 to 10, default 3 | *(stage 3)* interest rate for the net present value and the discounted course |
| `years` | 1 to 30, default 20 | length of the course |
| `budget_eur` | 0 to 10,000,000 | *(stage 3)* budget across all meters: two proposals from the items with costs (`budget`) |

**Calculation.** A normal year January to December (`basis: normal_year`).
Heating and house connection come from the forecast as in the per-meter workshop
(quantity of the balance card, fixed part and price per kWh of the running
contracts in the next twelve months): **today is, per energy carrier, the same
figure as the baseline of the per-meter workshop.** Heat = fuel after the
measures × efficiency; heat pump electricity = heat ÷ performance factor of the
month (shape from the heating curve and the climate normal, or measured; over the
year the entered SPF). The new load (heat pump and electric car) runs through the
PV model: with quarter hours per day by the heating degree days of the normal;
within the day *(stage 3)* the heating by heating degree hours of a daily
temperature curve (daily mean of the normal, half range from the low and high of
the measured day in the PV base year, warmest at 3 pm; evenly without a measured
day), hot water evenly, the electric car in its charging window
(`power.ev_charging`); without quarter hours as a range (at the bottom the PV
covers none of it, at the top at most the month's feed-in, so it covers every
daily profile); without PV entirely from the grid. After the replacement gas keeps its fixed part unless the
connection is cancelled; heating oil and pellets drop out entirely. CO₂: fuel as
in the consumption view, grid import with the year's electricity mix, feed-in
without credit. **If a price is missing, the amounts stay `null`** (warning), the
quantities remain.

**New PV (`pv.new`).** Generation per month = annual yield from the offer × the
month's share of the irradiation of the normal (without irradiation in the normal
no calculation: `reason_code: pv_new_no_radiation`). Self-consumed = self-consumption
from the offer × generation, at most the month's demand after everything else, as a
range (lower and upper value; without them 0 to “as much as the demand takes”,
warning `pv_new_self_use_bounds`). A battery without existing PV charges once a day
from the rest at the top. Feed-in counts at the tariff from the offer; in Germany the
note on § 51 EEG is shown (`pv_new_negative_prices`; the workshop does not calculate
hours with negative wholesale prices).

<!-- doc-claim: eeg2027-promulgated -->
**EEG 2027 *(E72)*.** Promulgated in BGBl. 2026 I Nr. 426, applies to systems
commissioned from 1 January 2027. The household calculation commissions the
new PV system on the first day of the month after the day of the calculation
and asks the country core on that day. The feed-in limit (`pv_new.feed_in_cap`,
§ 9) applies (`applies`) `always` without a smart meter (`no`) or from
`always_from_kw` to below `always_below_kw`, `none` with a smart meter (`yes`)
and a known capacity below `always_from_kw` and from `always_below_kw`,
otherwise `range` (`open`, or `yes` without `kwp`). If it applies, the
unfavourable edge feeds in at most `share` × the new system's feed-in (the
worst case: every kWh at full power), the favourable edge loses nothing;
`curtailed_kwh_max` is what the worst case cuts off per year. The tariff stays
“as offered” here (`pv.new.feed_in_ct`); the workshop in three stages has the
country core's suggestion. While the European Commission's approval is missing
(§ 104), the warning `eeg2027_state_aid` appears (`source: de.eeg.104`,
`commissioned_on`).
<!-- /doc-claim -->

**Response:**

- `form: "household"`, `basis`, `as_of`, `valid`; invalid with `reason_code`
  (`too_few_months` with `carrier`, `supply_pending`, `pv_new_no_radiation`).
- `pv_new` *(stage 2)*: `yield_kwh`, `kwp`, `orientation`, `months_from`
  (`radiation_normal`), `month_share` (twelve shares), *(E72)* `feed_in_cap`
  (`null` for commissioning before 2027 or outside Germany; otherwise `applies`,
  `share`, `always_from_kw`, `always_below_kw`, `source`, `curtailed_kwh_max`); `null` without new PV. Also per
  month in `scen` `pv_new_kwh` and `pv_new_self_use_kwh`, in `load` `pv_new_kwh`,
  `pv_new_self_use_kwh` (with `_low`, `_high`), in `invest.items` `pv_new`, in
  `sensitivity` `pv_yield` (± 10 %), in `not_included` `negative_price_hours`.
- `inputs`: the checked request with every default. **The same form as the
  request:** sent again it gives the same answer. A scenario can thus be saved,
  passed on as a proposal and loaded into the workshop.
- `carriers`: `heat` (`utility`, `meter_id`), `power` (`meter_id`), `feed_in`
  (`null` without PV). The keys of the amounts are utilities (`gas`, `heizoel`,
  `pellets`, `strom`, `pv_einspeisung`), colours from `/api/utilities`.
- `pv`: `source` (`intervals`, `months`), `year`, `normal_sun`; `null` without PV.
- `months[]` (m = 1 to 12): `days`, `base` and `scen` each with
  `eur_by_carrier`, `kwh_by_carrier`, `co2_kg`; in `scen` also `hp_kwh`,
  `ev_kwh`, `heat_kwh`, `jaz`, `load_kwh`, `load_from_pv_kwh`,
  `load_from_grid_kwh`, `pv_to_hp_kwh`; `scen_low`, `scen_high` (only without
  quarter hours, otherwise `null`); `delta_eur`.
- `totals`: `base` and `scen` (`eur`, `eur_by_carrier`, `kwh_by_carrier`,
  `co2_kg`), `delta` (`eur`, `eur_low`, `eur_high`, `eur_by_carrier`, `co2_kg`,
  `co2_kg_low`, `co2_kg_high`).
- `load`: `heat_kwh`, `hp_kwh`, `ev_kwh`, `load_kwh`, `from_pv_kwh` (with `_low`,
  `_high`), `from_grid_kwh`, `jaz_year`.
- `invest`: `items` (`heat_pump`, `pv`, `battery`, `disconnect`, `measures`),
  `subsidy_eur`, `total_eur` (`null` when nothing is entered).
- `payback`: `invest_eur`, `saving_eur_year`, `years`, `years_low`,
  `years_high`, `never`, `beyond_horizon`, `horizon_years`, `change_pct_year`,
  `curve[]` (`year` 0 to the horizon, `eur`, `eur_low`, `eur_high`: sum starting
  at −purchase cost). *(stage 3)* Also `interest_pct`, `npv_eur` (net present
  value after the horizon: −purchase cost + sum of the saving of year y ÷
  (1 + rate)^y, with `_low`, `_high`), `years_discounted` (first year in which the
  discounted sum reaches zero, with `_low`, `_high`) and per year in the course
  `disc_eur`, `disc_eur_low`, `disc_eur_high`. At 0 % they equal the simple
  calculation; "paid back" without interest stays. **`saving_eur_year` is the
  saving from the purchase, not against today:** it counts against the same
  request without items that cost money, as in `budget`. Free savings, an
  electric car and an item without an entered price are on both sides; the
  difference to today is in `totals.delta`. The same holds for each case in
  `sensitivity` (`payback_years`).
- `budget` *(stage 3, `null` without `budget_eur`)*: `budget_eur`, `reason_code`
  (`null`, `no_candidates`, `too_many_candidates` above ten items, `no_price`),
  `candidates[]` (`kind`: `measure` with `id`, `heat_pump` net of subsidy and
  including the disconnection, `pv_size`, `pv_new`, `battery`; `cost_eur`,
  `saving_eur_year` alone), `fixed[]` (items without costs, part of every
  combination), `evaluated`, `max_saving` and `fastest_payback` (each `chosen[]`,
  `cost_eur`, `saving_eur_year`, `years`, `years_discounted`, `npv_eur`), `same`.
  Every combination runs the whole calculation; its saving counts against the
  request without any candidate (electric car and items without costs stay).
  `max_saving` saves the most within the budget (on a tie the cheaper one, as in
  the per-meter workshop), `fastest_payback` has the smallest ratio cost ÷
  saving. If both are the same combination, `fastest_payback` is `null` and
  `same` is `true`.
- `sensitivity[]`: `key` (`power_price` ± 20 %, `fuel_price` ± 20 %, `jaz` ± 0.5,
  `winter` mild and cold from the climate normal), `unit`, `low` and `high` each
  with `change`, `delta_eur`, `payback_years`.
- `assumptions[]`: `key`, `value`, `origin` (`measured`, `entered`, `example`,
  `country`, `settings`), with `country` also `source`. For example `jaz` and
  `efficiency_old` (the app's example values when empty), `jaz_field_test` (only
  in Germany: field test of Fraunhofer ISE, 49 air-source heat pumps, SPF 2.6 to
  4.9, mean 3.4; a comparison, not a default). *(E72, only after promulgation)*
  `pv_new_feed_in_cap` (share, `origin: country`, with `source` and `applies`). *(stage 3)* `interest_pct`; with
  quarter hours `hp_in_day` (`temperature_curve` or `even`, with
  `warmest_hour`, `days_with_curve`, `heating_days`) and `ev_in_day` (the
  charging window), without quarter hours `load_in_day: range`.
- `not_included`: `maintenance`, `chimney_sweep`, `financing`, `tax`,
  `pv_ageing`, with an electric car `car_fuel`.
- `warnings[]` (`code`): `interpolated`, `few_measured`, `poor_fit` (each with
  `carrier`), `no_heat_model`, `no_fuel_price`, `no_power_price`,
  `no_feed_price`, `power_too_few_months`, `power_meter_missing`,
  `power_meter_ambiguous`, `other_power_meters` (`count`; a metering point of its
  own, such as a heat pump with its own contract, is not included),
  `pv_incomplete`, `pv_range`, `pv_interpolated`, `pv_levers_without_pv`,
  `subsidy_above_invest`; *(stage 2)* `pv_new_self_use_bounds`,
  `pv_new_negative_prices` (with `source`), `no_feed_price_new`; *(E72)*
  `eeg2027_state_aid` (with `source`, `commissioned_on`; only in Germany with a new PV
  system, until the European Commission's approval under § 104 EEG 2027 is in the
  country core; before promulgation it was `eeg2027_pending`); *(stage 3)*
  `pv_new_demand_unknown` (without a forecast of the house connection the demand
  of the new PV is only the new load), `price_partial` (with `carrier`,
  `months`: the contract starts mid-month and no price is known before; the
  month's price per kWh counts the days before at 0, as the per-meter workshop
  and the balance card do).

**One rule for signs and bounds:** `delta` = scenario − today, negative means
cheaper. For numbers, `*_low` is always the smaller, `*_high` the larger
(`eur_low` the cheaper difference, the PV covers the most; `from_pv_kwh_low` the
smaller quantity from the PV). `years_low` follows from `eur_low` (paid back
fastest). Likewise in the course (`curve[].eur_low` the smaller sum, since stage
3) and for the net present value (`npv_eur_low` from the less favourable
difference, `years_discounted_low` from the more favourable one). **`scen_low` and `scen_high` per month, by contrast, are variants:**
`scen_low` the one of the cheaper difference (the PV covers the most, so more
`load_from_pv_kwh`), `scen_high` the one of the less favourable; their fields are
not ordered by size.

`pv.feed_in_ct` replaces the feed-in tariff in the scenario; if the contract has
no feed-in tariff, the input also applies to today.

The fixtures `tests/fixtures/scenario-household/answer.json` (request and
response of a gas house with PV without quarter hours) and `answer-pv-new.json`
(gas house without PV with heat pump, new PV and battery) have the shape of the
real response (`ScenarioHouseholdTest`); `tests/scenario-household.test.mjs`
checks them for the user interface.

### `POST /api/forecast/scenario/stages` — workshop in three stages *(v3.15.0)*

The house **today**, **after saving** and **after investing**, in one
calculation. **Writes nothing** and is also allowed with a read-only key. Errors:
400 `errors.forecast.paramInvalid` with the path of the field (`invest.pv_kwp`),
404 `errors.meter.notFound` for an unknown meter.

**Request** (every part optional; without any part it is the house today):

| Field | Values | Meaning |
|---|---|---|
| `basis` | `saved` (default), `today` | what the investment counts against |
| `model`, `regression` | *(v3.15.0, K1-2)* `standard` (default), `last_year`, `trend`; curve of the heating model as in the per-meter workshop | stage 1: forecast model for all meters |
| `weather` | `kind`: `normal`, `cold`, `mild`, `year` (with `year`) | winter across all stages |
| `heat` | `utility` (`gas`, `heizoel`, `pellets`, `fernwaerme`), `meter_id`, `efficiency`, `surface` (`old` 75/65, `large` 55/45, `floor` 35/28), *(K1-2)* `hp_kw` (heat output of the existing heat pump) | the heating; without it the existing one, the heating surfaces from the year of construction |
| `power.meter_id`, `water.meter_id` | meter | without it the house connection and the water meters |
| `saving` | `room_delta` (degrees), `hot_water_pct`, `standby_watt`, `dryer_loads_week` with `dryer_kwh_per_load`, `water_pct`, `tariffs` (`gas`, `strom`, `fernwaerme`, same form as `tariff` of the per-meter workshop; *(v3.15.1)* a price of your own without `base_eur_month` leaves the standing charge as today, a 0 is €0; `carriers[].base_eur_month` names today’s), `measures[]` (`heat_pct`, `base_pct`, `power_pct`); *(K1-2)* `hybrid` (`current`, `cheapest`: set an existing hybrid heating to the cheapest switch point), `fuel_prices` (`heizoel` € per litre, `pellets` € per kg), `hp_jaz_from` with `hp_jaz_to` (tune the heat pump); *(W4)* `p14a` (`true`: “register under § 14a” for an existing heat pump or wallbox without a module; without such a device it has no effect) | stage 2, costs nothing |
| `ev` | `km`, `kwh_per_100km`, `charging`, `fuel_saved_eur_year`, `invest_eur` | electric car, counts on both sides of the investment |
| `p14a` | *(v3.15.0, W4)* `ap_ct` (grid unit price, low voltage, in ct/kWh, gross; with `ap_net: true` net), `module` (`best` default, `module1`, `module2`), `new_point` (`cascade` default, `parallel`), `install_eur` (installation for module 2, one-off) | § 14a EnWG, the same calculation as `GET /api/para14a` |
| `invest` | `heating` (`stay`, `heat_pump`, `hybrid`, `district`, *(K1-2)* `pellets`), `hybrid_mode` (`cheapest`, `max`), `surface_new` (`large`, `floor`), `jaz`, `roof_heat_pct`, `roof` (`true`: insulate the roof with the suggestion from `values.roof_heat_pct` as long as no share is entered), `pv_kwp`, `pv_yield_per_kwp`, `feed_in_ct`, `battery_kwh`, `plug_kwp`, `district_ct`, `district_base_eur_month`; *(K1-2)* `hp_kw` (heat output of the new heat pump at −12 °C), `smart_meter` (`yes`, `no`, `open`; EEG 2027), `pellet_eur_per_kg`, `pv_kwp_now` (size of the existing PV system: "extend PV" with its yield per kWp) | stage 3, the technology |
| `costs` | `heat_pump_eur`, `hybrid_eur`, `district_eur`, `surface_eur`, `roof_eur`, `pv_eur_per_kwp`, `battery_eur_per_kwh`, `plug_eur`, `boiler_new_eur`, `disconnect_eur`, `subsidy_eur`, *(K1-2)* `pellets_eur` | purchase, no defaults. *(v3.15.1)* **`subsidy_eur` only counts for a new heating** (with heating surfaces, disconnection, § 14a installation) **and the roof**, if you rent for balcony solar, at most up to their cost; the same in search and stage 3 |
| `tenant` | *(v3.15.1)* `true`, `false` (default) | rented, for requests without `search` (there `search.tenant`): what the subsidy counts for |
| `boiler_due` | `true`, `false` | "heating is due anyway": against a new boiler instead of nothing |
| `money` | `mode` (`own`, `loan`, `mix`), `own_eur`, `loan_interest_pct`, `loan_years`, `power_pct_year`, `fuel_pct_year`, `water_pct_year`, `feed_in_pct_year`, `maintenance_eur_year`, `replacements[]` (`key`, `after_years`, `eur`; *(v3.15.1)* `battery` only counts with a battery in the solution), `discount_pct`, `years`; *(v3.15.0, co2w)* `co2_scenario_eur_t` (0–1000 €/t), `co2_scenario_from` (2021–2100, whole number) | money; everything beyond savings has a neutral default. Without `co2_scenario_*` the settings `co2_price_scenario_eur_t` / `_from` apply (empty = off); a value here counts for this request only, the workshop writes nothing |
| `search` | `budget_eur`, `tenant`, `allow` (`heat_pump`, `hybrid`, `district`, `surface`, `pv`, `pv_max_kwp`, `battery`, `roof`, `plug`, *(K1-2)* `pellets`), *(v3.15.0)* `roof_heat_pct` (0 to 80, your own share for “insulate the roof”, only for the search; stage 3 counts the roof only through `invest`) | calculate every allowed combination |

**Calculation.** "Today" is the same figure per meter as the base case of the
per-meter workshop, also for water and a heat pump with its own meter; meters
without a price are listed in `uncounted`, *(v3.15.0)* with the meter's name in
`name` (null without a name). *(v3.15.1)* **Meters of a group with a shared contract**
(peak and off-peak, two gas meters) are one carrier: `carriers[].meter_id` is the
group, its standing charge counts, and a new heating replaces the whole group.
Savings are calculated together, not
added up. **The investment counts against `stages.reference`,** that is the house
after saving (and with the electric car), never against today. Flow temperature
per day from the radiator law, coefficient of performance from Carnot times a
quality factor, set so that larger radiators (55/45) reach the app's seasonal
performance factor of 3.0. Hybrid: `cheapest` takes the cheaper source each day,
`max` uses the heat pump as often as possible; it supplies 55 °C at most, above
that it preheats and the boiler adds the rest. Sun and battery hour by hour on
your own quarter-hours, otherwise with two daily shapes (even, double in the
evening) as a range. What counts is the change against the same grid without the
change.

*(v3.15.0, K1-2)* **1 degree less** on a heat pump without a weather model (and on
the house connection when the settings say the house heats with electricity):
base load from June to August, the rest is heating, which falls with the ratio of
the normal's heating degree days; range with the heating limit ±1 degree,
assumption "the coefficient of performance stays the same"
(`values.room_effect_pct`). The same heating share applies to winter, measures and
hot water of this meter. *(v3.15.0)* **With a heat model** (gas, heating oil, pellets,
district heating): a × the difference of the heating degree days, the range likewise
with the heating limit ±1 degree at the same heat a × HDD (`detail.heat_kwh`).
**Sub-meters with their own contract** behind the house
connection count with their money in "today" (`carriers[].behind`, *(v3.15.0)* also
per stage in `by_carrier[].behind`: page and report give the quantity as "of which"), their quantity
and CO₂ in the house connection. **Existing hybrid heating:** model against model,
today the same share of the heat on every day, adjusted to "always the cheaper one"
with the output from `heat.hp_kw` or the highest measured one (`heating.existing`).
**Own sun** lowers the switch point: electricity from it costs the feed-in tariff
you forgo (`heating.chosen.sun_share`). An entered **output** limits the heat pump
per day; on its own, the immersion heater then heats (warning `heating_rod`). The
**range of the sun** reaches the daily shape "away during the day" without your own
quarter-hours (only the bounds, `solar.self_kwh_by_profile`). **EEG 2027**
*(eeg2)*: the new PV system goes into operation on the first day of the month after
the day of the calculation; on that day the feed-in limit per hour (`solar.feed_cap`,
`cut_kwh`) and the tariff apply. `values.feed_in_ct` suggests the fixed tariff
(`basis: at_commissioning`, `detail`: `commissioned_on`, `kind` `feed_in_tariff`,
`by_year` with `value_ct`, `deduction_ct`, `ct` per year of payment,
`degression_steps`, `state_aid`, `sources`); from 20 kWp or commissioning from 2031 it
stays open (`hint: market_value`). A rate of your own (`invest.feed_in_ct`) comes
first. The search takes PV from 20 kWp only with a rate of your own, in a flat (`gebaeudetyp` `whg`) PV only with a rate or
a choice of your own (`invest.pv_kwp`), otherwise reason `no_own_roof`; balcony solar stays. Notice
`eeg2027_state_aid` while the European Commission's approval (§ 104) is missing.
**Balcony solar:** modules up to the limit of the
country core (Germany 2 kWp, § 8 (5a) EEG; above it 400 `invest.plug_kwp`), the
inverter (800 VA) clips per hour (`solar.inverter_va`, `clipped_kwh`); without a limit
in the country core `plug_limit_unknown`.

*(v3.15.0, W4)* **§ 14a EnWG** with the same calculation and the same pre-fills as the
card `GET /api/para14a` (module 1 = €80 + 750 kWh × grid unit price, module 2 =
(d + u) × grid consumption − standing and metering charges − lost self-consumption):
- **Grid unit price:** entered (`p14a.ap_ct`), otherwise worked back from the module 1
  amount on an electricity contract; without either no amount, `missing` `p14a_ap_ct`.
- **Module 1 applies per market location, however many devices** (BK8-22/010-A tenor 1):
  if the grid connection already has module 1 or a device before got it, it brings the
  next one nothing more (`module1_shared`). Order: stage 2, electric car, new heat pump.
- **Stage 2 “register under § 14a”** (`saving.p14a`): heat pump or wallbox without a
  module (`p14a.lever_devices`). Behind the household meter module 1; at an existing own
  metering point the better of modules 1 and 2. Module 2 with a new metering point never
  counts here (stage 2 costs nothing); it is shown beside it with `module2_more_eur` and
  `payback_years`. Grid consumption: the workshop’s quantity after the other levers ×
  the card’s share of grid consumption; without its own carrier the card’s figure.
- **New wallbox** (`ev`): module 1 in the step `ev`. **New heat pump** (stage 3, own step
  `p14a_new`): `p14a.module` `best` takes the better one by the amount per year; module 2
  only counts with an entered installation (`p14a.install_eur`, then an item
  `money.items[].key` `p14a`), otherwise module 1 with `module2_more_eur`. With PV the
  heat pump’s grid consumption comes from the workshop’s hourly grid: the same run with
  and without it, solar covers the household first (`kwh_basis` `workshop_hours`; the
  electric car per month min(device, draw at the grid connection), an upper bound);
  `new_point` `parallel`: all of its electricity plus the lost self-consumption. With
  module 2 a new hybrid “always the cheaper one” switches with the electricity made
  cheaper by d + u (second pass).
- Module 3 for a device that gets § 14a here for the first time is not included
  (`not_included` `p14a_module3`); an assumed one from a shadow contract is on the card.
  Likewise the dynamic tariff for the device alone (`p14a_dynamic`, BK8-22/010-A para. 118).
- The calculation path (`steps[].values.p14a`) says where the grid unit price comes
  from (`ap_source` `input` or `module1` with `ap_contract` and `ap_meter`, contract and meter).

**Answer** (`valid: false` only with `reason_code: no_priced_meter`):

- `stages`: `today`, `saved`, `reference`, `invested`, each with `eur_year` (with
  `_low`, `_high`), `eur_month` (whole euros), `co2_kg`, `by_carrier[]`, `months[]`.
  What cannot be calculated is `null` with a `reason_code`, never 0.
- `stairs[]`: `level` and `step` in a fixed order. Between two `level` entries the
  steps' `eur_year` add up to the cent to exactly the difference, and their
  `eur_month` in whole euros to the difference of the `eur_year` ÷ 12, rounded
  *(v3.15.0; before, the difference of the rounded months: €85.82 a year is €7 a
  month, even when the stages show €349 and €341)*.
- `heating`: *(v3.15.0)* **the house today** (stage 1, without the levers of stage 2
  and without the choice of stage 3): `fuel_kwh`, `room_heat_kwh`, `hot_water_kwh`, the
  heat load at −12 °C from your consumption (`load_kw`, a suggestion, not a heat load
  according to DIN EN 12831, the same figure as `values.hp_kw`), `break_even_cop_today`
  (from this coefficient on a heat pump would be cheaper at today's prices) and
  `curve[]` (today's heating surfaces at 20 °C). **After saving** come `break_even_cop`,
  `switch_c` (switch point of a new hybrid heating) and `options[]` (all heatings
  compared). `null` without a fuel heating.
- `solar`: `yield_kwh`, `self_kwh` (less grid electricity through PV and battery,
  with `_low`, `_high`), `feed_kwh`, `autarky_pct`, `profile` (`measured`, `shapes`).
- `ev`: electricity per year against saved fuel; open without
  `fuel_saved_eur_year` (`car_fuel_open`).
- `money`: `items[]`, `net_eur`, `saving_eur_year`, `rate_eur_month`, `paid_month`
  (the first month from which the sum no longer falls below zero), `paid_years` and
  `paid_rest_months` (133 months are 11 years and 1 month), `relief_month` (from then
  on you pay less per month than before), `dearer_months`, `never`,
  `beyond_horizon`, `plus_eur`, `npv_eur` (only with `discount_pct`), `years[]`.
  *(v3.15.1)* **If a loan runs longer than the period** (`years`, 20 years),
  `rest_debt_eur` names what is still open then. `plus_eur`, `npv_eur` (discounted) and
  the last sum in `years[]` deduct it; without remaining debt the field is missing. If
  something is missing: `reason_code` (`costs_open`, `loan_open`, `feed_in_open`,
  `district_price_open`, `pv_yield_open`, `no_day_temperatures`).
  *(v3.15.0, co2w, only with a CO₂ price scenario and gas or heating oil in the house)* `money.co2`:
  `eur_t`, `from`, `reference_eur_year`, `with_eur_year` (surcharge of a full year from the
  scenario on, without and with the investment, “of which CO₂ price”); `years[]` additionally
  `co2_reference_eur`, `co2_with_eur` (the part of the surcharge in `reference_eur` and `with_eur`).
  The surcharge per kWh is the forecast’s (`Co2CostService::scenarioDeltaCtPerKwh`, scenario against
  the price of the year); it counts per month of the normal year by its calendar month, year p of the
  period p − 1 years later, from January of the scenario year, without price development. The
  stages (normal year) stay at today’s prices.
- *(v3.15.0, co2w, only with a CO₂ price scenario)* `co2_scenario`: `eur_t`, `from`, `origin`
  (`settings` from the settings, `entered` from the request), `from_origin` (also `default`: 2028 as
  the app’s default), `ct_per_kwh` per carrier in the first scenario year (like
  `co2_scenario.delta_ct_per_kwh` of the forecast, to three decimal places; empty without gas and
  heating oil or in a country without a CO₂ price).
- `search`: `evaluated`, `within_budget`, `excluded[]` with a reason, up to three
  `proposals[]` (`tags`: `smallest` with savings or `lowest` with a loan, `fastest`,
  `most`) with `why[]` (the best other choice per group and why it dropped out),
  `frontier[]` (what each further euro brings) and `points[]` (`net_eur`,
  `saving_eur_year`, `plus_eur`); *(v3.15.0)* `combos[]` in the same order as
  `points[]`, for each combination the choice and the month it is paid back, as a list
  in the order of `combo_keys` (`heating`, `hybrid_mode`, `surface_new`, `roof`,
  `pv_kwp`, `battery_kwh`, `plug`, `paid_month`). *(v3.15.0, co2w)* With a CO₂ price scenario every
  proposal carries `co2_scenario_eur_year` (the surcharge with this choice in a full year). *(v3.15.0, k7b)* With
  more than 400 possible combinations the workshop searches coarse, then fine: solar in steps of 4 kWp, then the
  sizes of the proposals and their reasons with their neighbours. *(v3.15.1)* Which size in between is worth a look it
  estimates from the calculated neighbours, the purchase cost exactly; only calculated ones are named.
  Tested with the sample households and budgets from €15,000 to €60,000: proposals including `why[]` as with all
  combinations. This is not promised for every house. `evaluated`, `within_budget`, `points[]`, `combos[]` and `frontier[]` show only the
  calculated ones, and `coarse` names `step_kwp` (the step) and `of` (all possible). Without a coarse search
  `coarse` is missing.
- `values[]`: every value with its `origin` (`measured`, `house`, `entered`,
  `source`, `assumption`, `open`, `default` for a default of the app such as
  the loan term, *(v3.15.0, co2w)* `settings` from the app’s settings), `value` (suggestion) and `used` (the number the calculation
  uses once the field comes into play, such as the interest only with a loan;
  for the roof and the electric car `null` as long as nothing is chosen).
  *(v3.15.0, additive)* `low`, `high` (range, `null` where the source gives none),
  `source` (key), `source_name` (short readable name of the body, not translated),
  `source_url`, `as_of` (date of the source, `YYYY-MM-DD` or `YYYY-MM`),
  `checked_on` (day of retrieval), `source_status` (`W` primary source read, `S`
  test institute or secondary source), `derived` (number formed from figures of
  the source, such as the middle of a range), `hint` (code for an open field:
  where to find the number; *(v3.15.1)* `feed_in_rate_at_commissioning` only in Germany,
  elsewhere that `hint` stays `null`) and `detail` (size classes, the insulation
  calculation, missing house data in `ask`). `basis` `comparison_only` stands
  beside the calculation, not in it. Without a value in the request the money
  uses the guide values (prices by size, interest with a loan, solar maintenance, battery
  replacement); `inputs.money.maintenance_eur_year` and `replacements` are then
  `null`. Guide values exist only in Germany (`De\DeWorkshop`); the grant is never
  suggested. Sources: [What-if, section 6d](../anleitungen/was-waere-wenn.md#6d-where-the-suggestions-come-from-since-v3150).
  *(v3.15.0, co2w)* In countries with a CO₂ price `co2_scenario_eur_t` (unit `EUR/t`, suggestion
  from the settings; without an entry `open` with `detail` `assumed_from` and `assumed_eur_t`: from
  which year the app continues with which last published price) and `co2_scenario_from` (unit
  `year`, `default` 2028 or `settings`); `used` is `null` as long as no price applies.
- `steps[]`: the calculation path, per step the inserted figures as keys and
  values. `missing[]` names what has to be entered, `not_included` what the
  calculation does not know. *(v3.15.0, co2w)* With a CO₂ price scenario the step `co2` (`for`
  `money`) comes before `paid`: `values` `eur_t`, `from`, `lines[]` per year of the period with a
  surcharge (`year`, `parts[]` with `carrier`, `cal_year`, `months`, `kwh_ref`, `kwh_with`, `ct`,
  plus `reference_eur`, `with_eur` as in `money.years[]`), `result` `reference_eur_year`,
  `with_eur_year`.
  *(v3.15.1)* The step `paid` (when it pays for itself) names everything needed to check it,
  each only if it counts: `replacements[]`, `growth[]` (per energy `key`, the saving in the
  first year `saving_eur_year`, `pct_year`) and `rest_debt_eur` with `horizon_years`.
- *(v3.15.0, W4, additive)* `p14a`: `year`, `ap_ct`, `ap_origin` (`entered`, `house`,
  `open`), `module1_contract`, `household` (`meter_id`, `module` today), `module`,
  `new_point`, `install_eur`, `lever_devices[]` (devices for “register under § 14a”)
  and per stage `saved`, `reference`, `invested` the devices (`kind` `lever`, `ev`,
  `heat_pump`; `module`, `amount_eur`, `kwh`, `kwh_basis`, `module1_eur`,
  `module1_shared`, `module2_eur`, `module2_counted`, `module2_more_eur`,
  `install_eur`, `payback_years`, `reason_code` `new_point_needed` or `install_open`,
  `result` like the card). `null` without a device. The amount is its own item
  `strom_p14a` (role `p14a`, quantity 0) in `stages[].by_carrier` and `carriers`, the
  calculation paths are under `steps[].values.p14a`; in the search `why[].p14a: true`
  says that § 14a decided the choice (without the new heat pump’s amount the other one
  would be better). Values `p14a_ap_ct`, `p14a_install_eur`.

`inputs` is the checked request; sent again it gives the same answer. The fixtures
`tests/fixtures/scenario-stages/` (gas house, the same with heat pump, electric car
and loan, rented flat, house with heat pump and quarter-hours, *(co2w)* gas house
with heat pump and a CO₂ price of 150 €/t from 2028 in `answer-co2`) have the form of
the real answer (`ScenarioStagesTest`).

### `POST /api/forecast/scenario/stages/uncertainty` — how certain is it? *(v3.15.0)*

How certain the **chosen solution** and the **three proposals** of the search are
when prices, coefficient of performance, weather and yield turn out differently.
Always against the house after saving (`stages.reference`), like `/stages`.
**Writes nothing**, also allowed with a read-only key. Errors as for `/stages`,
plus 400 with the path in `uncertainty.sd`.

**Request:** the same body as `/stages` (with `search` also the proposals), plus an
optional `uncertainty.sd` with your own spread per quantity (unit as `dims[].sd`,
0 switches the quantity off).

**Calculation.** Sobol sampling with Owen scrambling: `n` = 1,024 points, `r` = 8
independent scramblings, fixed `seed` (two runs are identical, except `ms`). The
same points for every option. Prices, interest and maintenance go into the money
calculation of `/stages` point by point; winter, coefficient of performance and
yield are calculated per option at nodes (−2 to +2 standard deviations in half
steps), linear in between. **The centre is always the value of the page;** with
spread 0 every number is exactly the one of the page.

| Quantity (`dims[].key`) | Distribution | Spread from |
|---|---|---|
| `fuel_growth` | normal, %/year | price history of natural gas, heating oil, district heating or pellets (Destatis), including CO₂ |
| `jaz` | lognormal, factor on the coefficient of performance | range of the field test (Fraunhofer ISE) as ± 2 standard deviations, assumption |
| `pv_yield` | normal, kWh/kWp | the best roof (Fraunhofer ISE) as the top tenth, assumption |
| `power_growth` | normal, %/year | price history of electricity (Destatis), correlated with the fuels (`corr`) |
| `maintenance` | lognormal, factor | assumption of the app (30 %) |
| `interest` | normal, % | range of the Bundesbank, only with a loan |
| `heat` | normal, % against the normal | climate normal, as the mean over the period |

Prices run as one fixed rate per run. Its spread is calibrated so that the sum of
the costs over the period spreads like a random path with the yearly spread of the
price history (for 20 years about 0.26 × yearly spread, for heating oil 0.27 ×).

**Answer:** `n`, `r`, `seed`, `ms` (run time), `horizon_years`, `valid`,
`reason_code`, `not_included` (climate trend, own CO₂ path from 2028, water price,
feed-in rate, interactions of the quantities). *(v3.15.0, co2w, only with a CO₂ price
scenario)* `co2_scenario` (`eur_t`, `from`): every point includes the page’s surcharge as a
fixed path without spread; the quantity follows the heating demand.

- `dims[]`: `key`, `dist` (`normal`, `lognormal`), `mean` (for `lognormal` the
  median, `center`), `sd` (for `lognormal` the spread of the logarithm), `unit`,
  `origin` (form as `values[]` of `/stages`), `active`, `coord` (coordinate of the
  sample), for `power_growth` `corr`, *(v3.15.0)* for `fuel_growth` `carrier` (the price series
  of the first heating of the house, for example `fernwaerme`).
- `variants[]`: `key` (`chosen` the choice of the page, `smallest` smallest purchase
  or burden, `fastest`, `largest` largest plus), `choice`, `tags` (names of the
  search), `same_as` (the same proposal under two keys), `reason_code` (not
  computable: all numbers `null`), `jaz`, `yield_kwh`, and:
  - `saving_eur`: `p10`, `p25`, `p50`, `p75`, `p90`, `mean` of `money.plus_eur` (the
    plus after the period, after purchase, instalment, maintenance and
    replacement), per run and averaged; `err` the largest standard error (spread of
    the runs ÷ √r), `err_by` per value.
  - `pays_off`: `share` (share with “paid off” and a plus above zero), `lo`, `hi`
    (± 1.96 standard errors).
  - `paid_year`: `p50` and `hist` (share per full year until “paid off”, `beyond`
    after the period or never).
  - `month_eur`: `p10`, `p50`, `p90` of the energy costs per month with the
    investment, averaged over the period (without instalment and maintenance).
  - `fan[]`: per year (`year` from 0) the percentiles of the accumulated saving.
- `tornado[]`: each quantity on its own at centre ± 1 standard deviation, `low` and
  `high` with `at` (value of the quantity) and `saving_eur`, `span_eur`; sorted,
  for `tornado_for`.

### `POST /api/forecast/scenario/stages/report.pdf` — workshop report as PDF *(v3.15.0)*

The same body as `POST /api/forecast/scenario/stages`, plus `detail`: `short`
(chapters 1 to 5) or `full` (default: all nine chapters with appendix). Answer:
`application/pdf`, with `?inline=1` to show it in the browser instead of
downloading, with `?lang=…` in another language (like the yearly report). The
server calculates the stages itself (`ScenarioStages`), the report recalculates
nothing: the amounts of chapters 1, 4 and 5 are those of the `/stages` answer for
the same body (`WorkshopReportTest`). Writes nothing; also allowed with a
read-only key.

Chapters: 1 At a glance · 2 Your house today · 3 Save now · 4 Invest ·
5 Your money · 6 How certain is this? · 7 How we calculated · 8 Assumptions and
sources · 9 Next steps · appendix (monthly tables, terms).

Errors: `400` (`errors.forecast.paramInvalid`) for an invalid body or `detail`,
`404` (`errors.meter.notFound`) for an unknown meter, `422`
(`errors.report.pdfUnsupportedLanguage`) for a language the PDF fonts cannot set.

### `POST /api/temperatures/sync-open-meteo` *(v2.8.0)*

Fetches daily temperatures for the location from the settings — measured values
from the archive, the forecast for the last few days and the coming week — and,
the first time, the climate normal (30 years).

| Parameter | Meaning |
|---|---|
| `start`, `end` | period (ISO date). Without `start`: from the first reading or delivery, otherwise the last 30 days |
| `reload=1` | replace existing values with archive values — except your own (`csv`, `manual`) |
| `auto=1` | automatic fetch by the interface: once a day after a sync without errors (after an error see below, since v3.14.0); with `weather_auto_fill = false` `{"skipped": true, "reason": "auto_fill_off"}`, otherwise possibly `{"skipped": true, "reason": "already_today"}` |

Response: `imported`, `archive_rows`, `forecast_rows`, `archive_range`,
`archive_error`, `forecast_error`, `measured_until`, `forecast_until` and
`climate_normal` (`status`: `present` | `fetched` | `failed`, plus period and
coordinates).

**Since v3.14.0** the environment variable `ET_WEATHER=off` locks every request
([Docker](../betrieb/docker.md#configuration-via-environment-variables)). The
response is then `200` with `{"skipped": true, "reason": "weather_off"}`, with
no request to the outside and no error; nothing is written, not even the state
of the last sync. For the automatic fetch, `auto_fill_off` and `already_today`
come first.

**Since v3.14.0: backing off after “too many requests”.** Open-Meteo limits the
requests per internet connection and answers beyond that with HTTP 429.
- The error code is then `rate_limited` (table below). The response
  additively carries `rate_limited`, `retry_at`: whether a 429 came and from
  when the sync asks again (ISO time in the time zone of the installation).
  `retry_at` comes from the `Retry-After` header (seconds or a date, at most
  24 hours); without it, the next full hour applies.
- **Before `retry_at` the sync does not ask**, neither by hand nor
  automatically, not even with `reload=1`:
  `{"skipped": true, "reason": "rate_limited", "retry_at": "2026-11-20T14:00:00+01:00", "rate_limited": true}`.
- After another error (network, HTTP error, format) only the automatic fetch
  waits, one hour at first, twice as long after each further error in a row,
  at most one day:
  `{"skipped": true, "reason": "after_error", "retry_at": "…"}`. By hand the sync
  asks anyway.
- `already_today` only applies after a sync without errors.
- After a 429 from the archive the same sync asks for no further chunk and not
  for the climate normal; it still asks for the forecast (another service).

**Since v3.14.0: the archive in yearly chunks.** The sync asks the archive only
for the days that need it (missing days, forecasts, measured days without solar
radiation), at most one chunk per calendar year and at most 20 chunks per sync;
`reload=1` fetches the whole period. After an error the next sync continues with
the next chunk. `archive_range` runs from the first to the last day asked for. A
new climate normal stays one request over thirty years. If a stored one only
lacks the solar radiation or the temperature trend, it is completed in yearly
chunks over several syncs: `climate_normal.status` is `in_progress` until the
last year, with `years_done` and `years_total`; if a chunk fails, `failed`, also
with both numbers.

**Since v3.1.0** `archive_error` and `forecast_error` are in the language of the
request (catalogue `errors.weather.<code>`; up to v3.0 raw English or German
text). Next to them, additively, the stable reason as `archive_error_code` or
`forecast_error_code` — `null` without an error:

| Code | Meaning |
|---|---|
| `network` | Open-Meteo cannot be reached (DNS, connection, timeout) |
| `http` | Open-Meteo answered with an HTTP error |
| `rate_limited` | *(v3.14.0)* too many requests from this connection (HTTP 429), next attempt from `retry_at` |
| `badFormat` | response in an unexpected format |
| `noDays` | response without usable days |
| `noTransport` | PHP cannot fetch web addresses (neither cURL nor `allow_url_fopen`) |

If the climate normal fails, `climate_normal` carries `error_code` as well,
next to `status: "failed"` and `error`. Scripts evaluate the codes, not the
text.

Since v2.8.0 every entry in `GET /api/temperatures` carries `source`:
`archive`, `forecast`, `csv` or `manual`. Forecasts are replaced by archive values
as soon as these are available; your own values never are. Only the location,
rounded to two decimal places, is sent to Open-Meteo.

### `GET /api/temperatures/sync-status` *(v3.14.0)*

For the weather data page (class C): Is the sync waiting after a 429, and until
when? Does not ask Open-Meteo.

```json
{ "last_sync_at": "2026-11-20T13:17:20+01:00", "last_sync_date": "2026-11-19",
  "rate_limited": true, "retry_at": "2026-11-20T14:00:00+01:00" }
```

`rate_limited` is `true` as long as `retry_at` after a 429 lies in the future.
`retry_at` is only set while it lies in the future, otherwise `null`; after
another error with `rate_limited: false` (then only the automatic fetch waits).
The page then shows “Next attempt at …” on the button.

### `GET /api/geocode?q=…` *(v2.12.0)*

Place search for the weather data page via Open-Meteo geocoding. `q` must be
2–80 characters long, otherwise 400 `errors.temperature.geocodeQuery`; if
Open-Meteo cannot be reached, 502 `errors.temperature.geocodeFailed`. Names
follow the interface language. Only the search text is sent, and only when
someone searches. With `ET_WEATHER=off` *(v3.14.0)* nothing goes out, the
response is 403 `errors.weather.off` (like `errors.mcp.lockedByEnv` with
`ET_MCP`); the page shows the note in grey. A search that is too short or too
long stays 400 `errors.temperature.geocodeQuery`.

```json
[ { "name": "Leipzig", "latitude": 51.3396, "longitude": 12.3713,
    "country": "Germany", "admin1": "Saxony", "postcode": "04303" } ]
```

At most five hits; `country`, `admin1` and `postcode` may be `null`.

### `POST /api/utility/{u}/meters/{id}/readings/import-csv?dry_run=1` *(v2.12.0)*

Reads the CSV like the import but writes nothing. The response has the same
fields (`imported` and `overwritten` are 0, `skipped`, `errors`, possibly
`encoding_converted_from` and `other_meter_rows`) plus:

```json
{ "dry_run": true,
  "rows": [ { "line": 2, "date": "2024-02-01", "counter": 1395.2,
              "note": "", "is_estimated": false,
              "effect": "new", "replaces": null } ] }
```

The interface shows each row's effect (new, replaces, unchanged) and the checks
of manual entry. *(v3.15.1, #141, additive)* The dry run names the effect
itself: `effect` is `new`, `overwrite`, `same` or `superseded` (a later row of
the same day applies), `replaces` is the ID of the stored reading the row
affects.

*(v3.15.1, #141)* **Several rows on the same day:** the last one applies, at
every import. The rows before it change nothing and count in `unchanged`. On the
day of a meter replacement this holds per device (final reading of the old one,
initial reading of the new one), and a reading “only for the bill” counts on its
own next to your own. Up to v3.15.0, importing the same file a second time let
the earlier row overwrite the reading.

*(v3.15.0)* **Stored readings stay protected**, as with the move: what the
file does not state for a stored reading stays (the note when the row has none
or the cell is empty; “estimated” when the file has no column for it). If a
row then changes nothing, the reading stays untouched and counts in
`unchanged` (import and dry run, additive), not in `overwritten`. Up to v3.14
the import emptied note and “estimated”, even on unchanged days. Numbers may
use point, comma, space or apostrophe as thousands separator (`1.395,2`,
`1 395,2`, `1'395.2`). Without `dry_run` the import stays as it was. Which
headers and date formats the import understands since v3.1.0:
[Import](#import-v310).

### Import time series *(v3.1.0)*

`POST /api/utility/{u}/meters/{id}/import-series[?dry_run=1]` reads a file
from a portal (grid operator, metering operator, inverter, heat pump) with a
**column mapping** and condenses it into daily values. For every utility with
meter readings, not for heating oil and pellets. JSON body:

```json
{ "csv": "Datum;Uhrzeit;Wert (kWh)\n01.01.2025;00:15;0,061\n…",
  "mapping": { "skip_rows": 1, "date_col": 0, "time_col": 1, "value_col": 2,
               "value_kind": "consumption", "unit_factor": 1,
               "interval_stamp": "end", "start_counter": 40211.0 } }
```

| `mapping` | Meaning |
|---|---|
| `delimiter` | `;`, `,` or tab; empty = detect per line |
| `skip_rows` | lines before the data (default 0) |
| `date_col` | column with the date or date and time, **from 0** (default 0) |
| `time_col` | column with the time, if separate; otherwise omit |
| `tz` | time zone for stamps without one; default that of the installation |
| `value_col` | column with the value — required |
| `value_kind` | `counter` (meter reading: per day the value with the latest stamp, *(v3.15.0)* whatever the order of the lines, up to v3.14 the last line of the day; *(v3.15.0)* in a dense series the reading at midnight, see below) or `consumption` (consumption per interval: sum per day, default) |
| `unit_factor` | factor on the values, e.g. `0.001` for Wh → kWh (default 1, greater than 0) |
| `interval_stamp` | `start` (default) or `end` — with `end`, an interval ending at 0:00 belongs to the previous day |
| `start_counter` | reading at the start of the first day, only for `consumption` on a meter with readings |

Stamps: `DD.MM.YYYY[ HH:MM[:SS]]`, `YYYY-MM-DD[ HH:MM]` and ISO 8601 with a
time zone (`2025-03-30T01:00:00+01:00`, `…Z`); the days of the clock change
(23 or 25 hours) count correctly. Numbers with decimal comma or point; UTF-8 or
Windows-1252. *(v3.14.0)* A stamp that does not exist in the calendar
(`2026-02-30`, `2026-04-31`, `24:30`) counts as an unreadable line (`skipped`,
`errors`), with a time zone too; up to v3.13 the value silently landed on another
day. `24:00` is the end of the day (0:00 of the next day).

| `value_kind` | Meter | Result |
|---|---|---|
| `counter` | meter readings | one reading per day with the value of the latest stamp (equally late: the later line); existing readings on the same day are replaced. *(v3.15.0)* **Dense series** (at least 24 values, median gap at most 60 minutes): the reading at midnight, i.e. the latest stamp up to the midnight at the start of the day (a value at 00:00 belongs to the day that begins then); a last day after today is left out as long as the data do not reach its midnight |
| `consumption` | consumption per period (`capture: "period"`) | one period per day via the period import; overlaps are skipped |
| `consumption` | meter readings | readings from an anchor — the reading on the first day or `start_counter`; the reading at the end of a day sits on the next day. Without an anchor `400` `errors.import.anchorMissing` |
| `counter` | consumption per period | `400` `errors.import.mappingInvalid` |

Response:

```json
{ "rows_read": 35040, "skipped": 0, "errors": [], "days": 365,
  "from": "2025-01-01", "to": "2025-12-31", "total": 3412.618,
  "value_kind": "consumption",
  "intervals": { "step": 900, "slots": 35040 },
  "preview": [ { "date": "2025-01-01", "value": 9.412 }, "…" ],
  "target": "readings", "readings": 366,
  "result": { "imported": 366, "overwritten": 0, "skipped": 0, "errors": [] } }
```

`total` only for `consumption`; `preview` is the first ten days; `errors` names
up to twenty unreadable lines (`errors.import.seriesRow`). In a dry run `result`
is omitted; for readings `dry_run: true` is set. With `target: "periods"`,
`result` is the response of the period import. A mapping with invalid values or
a file without a single day → `400` `errors.import.mappingInvalid`. *(v3.15.0)* A
dense series with values from today only (they make up tomorrow’s reading) →
`400` `errors.import.onlyToday`. Step by
step: [Time series from portals](../anleitungen/daten-aus-portalen.md).

**Quarter hours *(v3.3.0, additive)*.** If the values come at 15, 30 or 60
minute intervals — the most frequent gap between the stamps decides —, the
import also keeps them per quarter hour for
[flexibility](#valuing-flexibility-v330). `intervals` names the interval in
seconds (`step`) and the number of quarter hours (`slots`); for coarser values
(daily values) or fewer than two lines it is `null`. A consumption per interval
is spread evenly over its quarter hours (with `interval_stamp: "end"` the
interval ends at the stamp). For meter readings the difference between two
readings exactly one interval apart is spread; nothing arises across a gap or a
decrease. A dry run only counts; the series is stored when taking over (source
`import`), for meters with readings and with periods alike. Existing values in
the same quarter hours are replaced.

### Set up the household and start over *(v3.14.0)*

Since v3.14.0 the first start creates **no meters** (up to v3.13 one “main meter” per cumulative utility, also for
utilities the home does not have). Meters are created on request: through the setup (below), by hand, from the metering
concept, the inbox or a move. A write without `meter_id` (`POST …/readings`, `…/contracts`, `…/bills`, `…/periods`,
for instance from a script of your own) still creates a meter of its utility (`m_<utility>_default`, named in the language of
the installation) if the utility has none yet; otherwise its first active meter applies. If the write is rejected, no meter is
created either *(v3.15.1, #158; until then it was for `…/contracts` and `…/periods`)*. Creating the meter is allowed to the same people
as with `POST …/meters`: a member gets `403` `errors.auth.adminOnly` while the utility has none. The push from Home Assistant (`POST /api/ingest`) always needs a meter (alias or ID) and creates none.

**`POST /api/household/setup`** — body `{utilities, tanks?, plug_in?}`, admins only. Creates **exactly one** meter for each
chosen utility **without a meter**, with the translated default name in the language of the request (“Main meter”,
“Pellet store” …), and sets `active_utilities` to the choice (in the order of the utilities); *(O6)* switched-on
utilities with meters stay switched on even if the choice does not name them (response `kept`): the route only adds. A utility that already
has a meter (even a switched-off one) stays as it is: **the same call again creates nothing.** All or nothing: the app
checks every value first, then writes all meters and the utilities in one go.

| Field | Meaning |
|---|---|
| `utilities` | list of utilities, at least one (`errors.household.utilitiesRequired`); an unknown utility is `errors.common.unknownUtility` |
| `tanks` | per delivered utility (`heizoel`, `pellets`) `{capacity, initial}`: capacity above 0 and initial stock of 0 or more, the same rule as when creating a tank (unit from the utility: L or kg). Only for chosen delivered utilities (`errors.household.tankNotChosen`). *(v3.14.0)* Optionally also `earlier {date, stock}` (see below) |
| `plug_in` | *(v3.14.0)* optional, yes/no: plug-in solar. The **new** PV generation meter gets the tick “Plug-in solar device (balcony system, no feed-in meter)” (field `plug_in` as when creating a meter); an existing one stays as it is. Only with `pv_erzeugung` chosen (`errors.household.plugInNotChosen`); anything that is not a truth value is `errors.common.boolExpected` |

If capacity or initial stock is missing for a **new tank**, the app answers `400` `errors.household.tankDetails` with
`detail.missing` per delivered utility, for example `{"pellets": ["capacity"]}`, and creates nothing. A tank
without a capacity would have no fill level and no warning, and a stock nobody entered would be an assumption. *(O6)* If
**both** are missing, no tank is created, the utility is switched on anyway, and the response names it under
`tank_later`; the “Getting started” list then leads to the tank.

<!-- doc-claim: tank-earlier -->
*(v3.14.0)* **Stock on an earlier day:** optionally `tanks.<utility>.earlier {date, stock}`, for example
`{"capacity": 3000, "initial": 1500, "earlier": {"date": "2026-10-05", "stock": 2000}}`. It is stored in the existing
fields: the **start of the tank** (`devices[0].installed_on`) is that day, the **initial stock** (`initial_stock`) that
stock, and `initial` becomes **today’s tank reading** (`tank_levels`). Deliveries between the two days count as
deliveries, and there is consumption right away (in the example with a delivery of 500 L in between: 2000 + 500 − 1500
= 1000 L). Both values empty counts as “without”. Checks, nothing is created:

| Case | Response |
|---|---|
| only the day or only the stock, stock below 0 or not a number | `422` `errors.household.earlierIncomplete` |
| day today or later | `422` `errors.household.earlierNotBeforeToday` |
| stock above the tank capacity (2 % reading tolerance as for the initial stock) | `422` `errors.household.earlierAboveCapacity` |
| day unreadable or before 1900 (as for every date) | `400` `errors.common.dateInvalid` or `errors.common.dateOutOfRange` |
| earlier stock without capacity and initial stock | `400` `errors.household.tankDetails` (no tank for later) |

The `422` responses carry `detail.earlier` per delivered utility with the field (`earlierDate`, `earlierStock`,
`earlier_not_before`, `earlier_above`). The “New meter” dialog stores the same through `POST …/meters` (`installed_on`,
`initial_stock`, `tank_levels`).
<!-- /doc-claim -->

```json
{ "created": [ { "utility": "strom", "id": "m_strom_…", "name": "Main meter", "devices": [ … ], … },
               { "utility": "pellets", "id": "m_pellets_…", "name": "Pellet store", "capacity": 5000, "capacity_unit": "kg", "initial_stock": 1200, … } ],
  "existing": [ { "utility": "wasser", "meters": 1 } ],
  "active_utilities": ["strom", "wasser", "pellets"] }
```

`created`: the meters created, with their stored fields, plus `utility`; `existing`: chosen utilities that already had
meters, with their number.

**`POST /api/household/reset`** — body `{mode, confirm}`, admins only, **not a tool of the AI** (an AI key only works
at `/api/mcp` anyway). **Always a snapshot first** (`pre-reset-…`, reason `reset`); if it fails, the app changes
nothing (`409` `errors.household.snapshotFailed`). The answer names it; the way back is the same as for any snapshot
(`POST /api/backup/snapshots/{name}/restore`).

| Field | Meaning |
|---|---|
| `mode` | `empty` (completely empty) or `keep_structure` (keep meters and contracts, delete values); otherwise `400` `errors.household.modeInvalid`. *(v3.14.0)* Not `keep_structure` while a sample household is loaded: `409` `errors.household.sampleKeep` with `detail.alternative: "leave"`, before the word, without a snapshot (the home would stay a sample; the way to your own home is `POST /api/demo/leave`) |
| `confirm` | the word the interface shows, in the language of the request (`household.reset.confirmWord`: `NEU`, `NEW`, `NOUVEAU`, `NUOVO`, `NUEVO`, `NOVO`, `NIEUW`); upper and lower case and spaces at the edges do not count. Another word: `422` `errors.household.confirmWrong` with `detail.word` |

```json
{ "mode": "empty", "snapshot": "pre-reset-2026-11-28_101500.json", "setup_pending": true }
```

**`empty`** empties every pot of the backup (`BackupService::TOP_POTS`, `UTILITY_POTS`), including the quarter-hour
series and their files. The settings start like after the first start with the country profile; language, country,
currency, time zone, unit of the calorific value, the notice of new versions, the experience level, the badge of the
installation and all settings for access and connections stay (`HouseholdService::KEEP_SETTINGS`: the admin settings
without the location and, since v3.14.0, without the answers of the setup, `setup_*`). `setup_pending` becomes `true`,
the setup starts again. Untouched: people with an account (their
numbers keep counting), sign-in, API keys and tokens (`auth.json`), the installation ID, secrets, snapshots and logs;
people without an account belong to the household and go with it.

**`keep_structure`** keeps the master data and deletes the values, pot by pot (`HouseholdService::STRUCTURE_TOP`,
`STRUCTURE_UTILITY`; a new pot needs an entry there, otherwise a test fails):

| Pot | | Reason |
|---|---|---|
| `temperatures` | stays | weather at the location, not a value of the household; the location stays |
| `settings` | stays | master data of the household: location, building, cut-off days, factors |
| `reminders` | stays | appointments and maintenance belong to the home |
| `recommendations_dismissed` | empty | hidden notices about the old values |
| `attachments` | without values | receipts on contracts and in the inbox stay; those on deleted values (reading, period, bill, statement, history) lose their link and stay *(v3.15.0)* under “Documents” as not linked, *(v3.15.1)* photos of bills too; only photos of readings and periods go after 24 hours |
| `tenancies` | stays | tenancy |
| `tenancy_statements` | empty | service charge statements are values |
| `market_prices` | stays | market prices per month, not a value of the household |
| `ev_sessions` | empty | charging sessions |
| `intervals` | without values | series of the meters and their reference values go, market prices per quarter hour stay |
| `activity` | empty | history of ticked-off notices about the old values |
| `people` | stays | people in the household |
| `inbox` | stays | documents are the household’s papers (often the only copy) and stay as they are |
| `feed_in_payouts` | empty | feed-in payouts |
| `ingest_held` | empty | *(v3.14.0)* readings from Home Assistant waiting in the sample household for your own home (this way is not available there) |
| `meters` | without values | meters with devices, group, tank (capacity, initial stock) and baselines; the dip readings (`tank_levels`) go |
| `readings` | empty | readings |
| `contracts` | stays | contracts in full, with prices, advance payments, bonuses and special payments |
| `deliveries` | empty | deliveries |
| `meter_groups` | stays | groups |
| `periods` | empty | consumption per period |
| `bills` | empty | supplier bills (the document stays in the inbox) |

**Open proposals of the AI** go with both modes (status `discarded`, `apply_proposal` then reports
`errors.mcp.proposal.discarded`); the AI’s log stays. *(v3.15.0)* `keep_structure` too: a proposal is a value for the
old state and would write into the emptied meter when taken over (until v3.14 it stayed valid).

**Delete a meter with its data.** `GET /api/utility/{u}/meters/{id}/dependents` names what hangs on a meter, as a
count per kind; `DELETE /api/utility/{u}/meters/{id}?with_data=1` deletes it **together with this data**, after a
snapshot (`pre-delete-…`, reason `delete`; without it `409` `errors.household.snapshotFailed`, nothing deleted). A
**parent meter with sub-meters stays locked** (`400` `errors.meter.isParent`, the same message as without
`with_data`): the sub-meters would lose their reference. Without `with_data`, `DELETE` stays as before (`400` as long as
something hangs on it). Receipts on deleted readings, periods, bills and contracts lose their link and stay *(v3.15.0)* under
“Documents” as not linked, *(v3.15.1)* photos of bills and contracts too; only photos of readings and periods go after
24 hours. Reminders on the meter stay, as when deleting without data. **Admins only** (`with_data`; a
member gets `403` `errors.auth.adminOnly` and can still delete a meter without data).

**References from other records go along**, on both ways (with and without `with_data`): a deduction meter or separate
waste-water meter in the water contract of another meter (if it was the last one, waste water is then charged on the
drinking-water volume, `basis: trinkwasser`), the electricity meter of the heat pump on a heat meter, the cascade of a
feed-in meter, the meter of a tenancy. The group loses the meter with it. `references` names each place beforehand, the
interface with its consequence.

```json
{ "utility": "strom", "meter_id": "m_strom_…",
  "counts": { "readings": 41, "deliveries": 0, "contracts": 2, "periods": 0, "bills": 1, "sub_meters": 0,
              "interval_series": 1, "ev_sessions": 0, "feed_in_payouts": 0 },
  "total": 45, "blocked": true, "deletable_with_data": true,
  "references": [{ "kind": "heat_pump", "utility": "waerme", "meter_id": "m_waerme_…", "meter": "Heat meter" }] }
```

`blocked`: a delete without `with_data` would be refused (readings, deliveries, contracts, periods, bills or
sub-meters). `deletable_with_data`: false with sub-meters. `total`: everything that would go. `references`
*(v3.14.0)*: per reference `kind` (`deduction`, `separate`, `group`, `heat_pump`, `cascade`, `tenancy`) and where it
is (`meter`/`meter_id`, `contract`/`contract_id`, `group`/`group_id`, `tenancy`/`tenancy_id` and `role`); `last` with
`deduction` and `group`: no other meter stays. The answer of
`DELETE …?with_data=1`: `{"deleted": true, "snapshot": "pre-delete-…", "removed": {…}}` with the counts from before
(without `sub_meters`).

### Move from another app *(v3.14.0)*

`POST /api/household/import-csv[?dry_run=1]` takes over the readings of several meters from one file
and **adds** them to the household, into existing or new meters. Admins only, the dry run too. For
all kinds with meter readings, not for heating oil, pellets and meters with consumption per period.
**No contracts are created.** JSON body:

```json
{ "csv": "Date;Electricity;Water\n01.03.2026;1000,5;50,1\n…",
  "mapping": { "form": "wide", "skip_rows": 1, "date_col": 0, "value_cols": [1, 2] },
  "series": [ { "key": "Electricity", "utility": "strom", "meter_id": "m_strom_…" },
              { "key": "Water", "utility": "wasser", "name": "Garden", "unit_factor": 1 } ] }
```

| Field | Meaning |
|---|---|
| `preset` | `home_assistant`: history from Home Assistant (CSV download), fixed columns `entity_id,state,last_changed`, time in UTC, day in the installation's time zone; no `mapping` |
| `mapping.form` | `long`: one row per reading, `meter_col` names the meter, `value_col` the value. `wide`: one column per meter (`value_cols`), names from the header row |
| other `mapping` | as for the [time series import](#import-time-series-v310): `delimiter`, `skip_rows`, `date_col`, `time_col`, `tz`, `value_kind` (default here `counter`), `unit_factor`, `interval_stamp` |
| `mapping.field_cols` | *(v3.15.0)* flags of the reading from columns, as an object field → column (from 0): `note`, `price_cents`, `is_estimated`, `is_future`, `is_billing_only`, `is_verified`, `reported_on`. Long layout with `counter` only, no column twice; otherwise `errors.import.mappingInvalid`. The template of the app’s own readings file pre-fills it ([recognising the format](#recognising-the-format-v3150)) |
| `series[]` | per series of the file (`key`: value of the meter column or column name): `utility` and `meter_id` (existing meter), `utility` and `name` (new meter, installed on the series' first valid day) or `skip: true`; plus `unit_factor` and for `consumption` `start_counter` |

One value per day remains: for `consumption` the sum, for readings the one with the latest stamp of the
local day (*(v3.15.0)* also in a file with the newest line first; up to v3.14 the last line). *(v3.15.0)* **With `preset: home_assistant` it is the
reading at midnight:** the latest one up to the midnight at the start of the day. A reading on a day that already has one replaces it (like the CSV import); its note stays. The
same value is not written (`unchanged`); the stored reading keeps its note, “estimated” flag and
origin. <!-- doc-claim: moved-readings-source -->Moved readings carry
`source: "csv"`, *(v3.15.0, GitHub #118)* a replaced reading too (up to v3.14 it kept its origin, such as `ingest`); the
notices about readings from Home Assistant (`reading_stale`, `reading_catchup`)
do not apply to them.<!-- /doc-claim --> In the Home Assistant history, states without a number (`unavailable`,
`unknown`) are left out and counted in `not_countable`; a value at exactly 00:00 local time belongs
to the day that begins then (up to v3.14 to the day before).

**Dry run** (`?dry_run=1`): only reads. Per series `status` (`ok`, `unassigned` with `suggestion`,
`skip`, `empty`, `anchor_missing`), `rows_read`, `not_countable` (`{total, states}`), `days`, `from`,
`to`, `target`, `readings`, `new`, `overwrite`, `same`, `flagged`, `invalid` and `rows`: the rows with a
question or a replacement <!-- doc-claim: household-import-limits -->(at most 200 per series, the rest
in `more_rows`). Each row is judged as if the file's earlier rows were already stored, with the same
rule as when entering a reading (`issues`: `lower`, `jump`, `magnitude`, `higher_than_next`, `future`),
without a limit on the number of intervals and also for an empty or new meter. For heating kinds the
weather expectation applies; its history grows every 365 days of the file. A file names at most 50
meters<!-- /doc-claim -->. Plus `totals`, `skipped`, `errors` (up to twenty) and `not_countable` over
all series.

*(v3.14.0)* `invalid` counts the rows that saving would not accept, each with a message in `errors`: a
day outside the years 1900 to 2100 with the text of `errors.common.dateOutOfRange` (up to v3.13
“invalid meter reading”), otherwise a reading that is not a number of 0 or more
(`errors.reading.counterInvalid`). `from` and `to` are the period of the readings taken over. If no
valid row is left in a series, its status is `empty`: it does not count in `meters_new`, and taking over
creates no meter for it (up to v3.13 an empty meter was created). When taking over, the rejected rows
are in the series' `skipped` and `errors`; a new meter is installed on the first valid day.

**Take over** (without `dry_run`): every series needs an assignment (otherwise `400`
`errors.import.seriesUnassigned`). First the server saves a backup `pre-import-…` (reason `import`),
then it writes all meters in one step and records the move in the history (`subject.kind`
`household_import`, `ref.snapshot`). Answer: `{snapshot, activity_id, series: [{key, utility,
meter_id, name, created, imported, overwritten, unchanged, skipped, errors}], totals}`.

Errors: `400` `errors.import.haHeader` (not a history from Home Assistant), `errors.import.mappingInvalid`,
`errors.import.tooManySeries`, `errors.import.seriesSameMeter`, `errors.import.notCounterMeter`,
`errors.import.anchorMissing`, `errors.import.noRows`, *(v3.15.0)* `errors.import.onlyToday` (history from Home
Assistant with values from today only; they make up tomorrow’s reading); `404` for an unknown meter. Step by step:
[Move from another app](../anleitungen/umzug.md).

*(v3.15.0)* **Several lines in one cell:** the move reads records, not lines. A quoted cell may span several lines
(such as a note of the app’s own export); it belongs to its record. Up to v3.14 every following line was an unreadable
line, and in the long form a series of its own. Line numbers in `errors` and `skip_rows` still count lines of the file.

*(v3.15.0)* **Flags from columns** (`mapping.field_cols`): per day the flags of the row whose reading the day takes
(latest time) come along, by the rules of the CSV import on the meter: note without the guard apostrophe of the export,
price a number from 0 (empty: no price), yes/no values, `reported_on` a day (empty: not reported), *(v3.15.0)*
`time_of_day` a time `HH:MM` (empty: none; one the app cannot read is left out). A row with an
unreadable flag counts under `invalid` with line and reason in `errors`. `is_future` yes keeps a reading planned even
when its day has passed (it does not count in the consumption and is no previous reading in the preview). The dry run
names `flags` per series (field → number of readings with the flag: text not empty, price set, yes) and the same in
total in `totals.flags`; both only with `field_cols`. The same reading on a day that already has one stays with its
flags; an empty note in the file keeps the stored one.

*(v3.15.0)* **Suggestion by name:** `suggestion` names a meter whose `external_id` is the key or, by name, only a meter
that is the only one with this name. Up to v3.14, with several meters of the same name it was the first in the order
of the utilities (for example gas for a file with electricity).

#### Recognising the format *(v3.15.0)*

`POST /api/household/import-format` with `{csv}` (the head of the file is enough; the app reads at most the first 64
records) recognises a known format by its head: separator, the lines before the header row (each with a pattern),
the header row word for word and the first data row (as many cells as the header, the date in the pattern of the
template and readable as in the move, the value a number). Answer `{format: null}` or:

```json
{ "format": { "id": "own-readings-csv1-13", "name": "Readings from Energietracker (CSV format 1)",
              "mapping": { "delimiter": ";", "skip_rows": 1, "form": "long", "date_col": 3, "time_col": null,
                           "meter_col": 1, "value_col": 4, "value_kind": "counter", "interval_stamp": "start",
                           "field_cols": { "price_cents": 5, "note": 6, "is_estimated": 7, "is_future": 8,
                                           "is_billing_only": 9, "reported_on": 10, "is_verified": 11,
                                           "time_of_day": 12 } },
              "evidence": { "from": "3.15.0", "until": null, "checked": "2026-12-10" } } }
```

The route writes nothing and applies nothing: the dialog pre-fills its assignment with `mapping` and sends it with
the move (`POST /api/household/import-csv`). `name` is in the language of the request. `evidence` names the versions
from and up to which the template is evidenced by a real export (`until` `null`: up to this version) and the day it was
checked. The list of formats is in the [guide](../anleitungen/umzug.md#recognised-formats-v3150). Admins only, like
the move; also without write access to the data folder. Errors: `400` for an empty file
(`errors.import.emptyCsv` as text) or `csv` that is not text (`errors.common.textExpected`).

### `GET /api/utility/{u}/meters/{id}/tariff-switch` — forecast quality *(extended in v2.8.0)*

The `forecast` block (quality of the consumption assumption) additionally carries
`warnings` and `hdd_source` like the forecast, and `annual_band` (= `annual` of
the forecast): the switching decision shows how far the annual consumption can
vary depending on the winter.

### Readings: `is_suspect`, `source` *(v2.6.0, additive)*

Two optional fields on a reading — only present when set:

- `source`: `ingest` (Home Assistant) or `csv` (CSV import). Basis of
  `last_ingest` in `/api/health`. *(v3.15.0, GitHub #118)* If a CSV import or a
  [move](#move-from-another-app-v3140) replaces the value of a stored reading, it
  carries `csv` afterwards; up to v3.14 it kept its old origin. The same value does
  not change it.
- `is_suspect: true`: the ingest received a falling reading on the same device.
  The reading is stored anyway (201) but only counts after confirmation.
  `PATCH` with `is_suspect: false` confirms it; a corrected `counter` resolves
  the suspicion as well.
  *(v3.14.0)* The comparison is with the last non-suspect reading **up to and
  including** the day of the reading: a second push on the same day with a lower
  reading is a suspect, as for an earlier day (up to v3.13 only earlier days);
  the response then names that reading as `previous`. With `timestamp`, the
  last accepted reading with a timestamp also counts as the previous reading if
  it belongs to the same device and is from the same day or at most six hours
  old. A rollover with maintained register digits is still no suspect.
  Consequence: a downward correction by a second push on the same day is a
  suspect at first. Without `timestamp` it counts as soon as the same reading
  arrives once more: the suspect has replaced the day’s reading, so the
  comparison is then with the previous day. With `timestamp` it stays a suspect
  until the end of the day.

### Readings: `client_ref`, `attachment_id` *(v3.1.0, additive)*

Two more optional fields, likewise only present when set:

- `client_ref` — an identifier of the entry, chosen by the client: 8–64
  characters from `A–Z`, `a–z`, `0–9`, `-` and *(v3.13.0)* `_` (the interface uses a UUID). If
  the same meter already has a reading with the same `client_ref`,
  `POST …/readings` does not create a second one but answers **`200`** with
  the existing reading and `duplicate: true`; otherwise `201` as before. So a
  client may safely send again after a timeout — the interface's offline queue
  does exactly that. Wrong format → `400` `errors.reading.clientRefInvalid`.
- `attachment_id` — photo of the meter reading
  ([Receipts](#receipts-and-text-recognition-v310)). The receipt must exist and
  have `kind: reading_photo`, otherwise `400` `errors.attachment.notFound` or
  `errors.attachment.wrongKind`. `PATCH` with another ID replaces the photo,
  with `null` detaches it. A detached photo — including that of a deleted
  reading — stays *(v3.15.0)* under “Documents” as not linked until someone deletes it.

```jsonc
// POST /api/utility/strom/readings
{ "meter_id": "m_strom_main", "date": "2026-10-07", "counter": 48212.3,
  "client_ref": "7d0f6c1e-2b8a-4c55-9e3d-0a1b2c3d4e5f",
  "attachment_id": "att_5f0c2a9e81d34b67" }
```

### Readings: `previous` *(v3.14.0, additive)*

`POST …/readings` optionally takes **`previous {date, counter}`**: an earlier reading of the same meter, such as the one
from the last bill, saved **together with** the reading (both or neither). The “Meter readings” page sends it with a
meter’s first reading; so there is consumption on the first day.

- `previous.date` must be **before** `date`, otherwise `400` `errors.reading.previousNotEarlier`; without a date or a
  value `400` `errors.reading.previousInvalid`. The app checks date and value as for any reading (input range, number).
- The response is the reading with the earlier one under `previous` (with `id`). A repeat with the same `client_ref`
  answers `200` with `duplicate: true` and does not create the earlier one again either.

```jsonc
// POST /api/utility/strom/readings
{ "meter_id": "m_strom_main", "date": "2026-12-03", "counter": 12345,
  "previous": { "date": "2025-12-03", "counter": 9845 } }
```

### Readings: `is_verified`, `is_billing_only` *(v3.9.0, additive)*

Two flags of the [check of intermediate readings](#check-intermediate-readings-v390),
stored only when set (`PATCH` with `false` removes them):

- `is_verified: true` — “Reading is correct”: the check no longer asks about any block
  with this reading. Changing `counter` or `date` cancels the confirmation (so does a
  CSV import with a different reading on the same day).
- `is_billing_only: true` — “only for the bill”: bill check, billing year, costs and
  balance keep using the reading; monthly values, heating model and forecast skip it.
  The consumption from the reading before to the next one without the flag is spread
  by the weather (`bridged`). Without a reading after it (or across a meter
  replacement) the reading stays in the monthly values. Also when creating
  (`POST …/readings`). *(v3.15.1, #152)* If your own reading stands next to it on
  the same day, the monthly values use that one (without `bridged`), and `billed_kwh`
  or `billed_m3` names the quantity by the reading for the bill.

*(v3.15.1, #152)* `POST …/readings` and `PATCH` still allow two readings on one day.
Every calculation then uses the one created last (on the day of a meter replacement one
per device); up to v3.15.0 the consumption between the two was missing.

### Readings: `time_of_day` *(v3.15.0)*

Optional, stored only when set: the time of the value as `HH:MM` in the installation’s time zone (`00:00` to `23:59`). The
ingest writes it with the [push at midnight](#reading-at-midnight-day-midnight-v3150); there a time from 22:00 on belongs to
the evening before `date`. Also when creating and with `PATCH` (empty removes it); anything else is `400`
`errors.common.valueInvalid`. Changing `counter` or `date` removes it, and so do a CSV import, a move and a push without
`day` with a different reading. In the backup with the rule `time` (finding `time:time_of_day`). In the CSV export of the
readings the column `Uhrzeit` *(v3.15.0)*; the CSV import and the move of the app’s own file read it back and then set it
with a different reading too. The time only chooses between pushes of the same night.

### Readings: `edited` *(v3.15.0, additive)*

Optional, stored only when set, only on readings from Home Assistant (`source: ingest`): `edited: true` means a person
touched the reading: changed `counter`, `date`, `note`, `price_cents`, `is_estimated`, `meter_id`, `reported_on`,
`attachment_id` (photo set, replaced or removed), `time_of_day` or `is_suspect` (`PATCH …/readings/{id}` without
`source`, also through the inbox). A dialog saved without changes and the ingest itself do not set the flag. It stays
even if Home Assistant sends another value on the same day. Such a reading is your own reading:
[Removing unchanged readings](#removing-unchanged-readings-v3140) does not delete it, nor one with “reading is correct” (`is_verified`) or
“only for the bill” (`is_billing_only`); the app reads these two directly, `PATCH` with `false` takes them back. If a CSV import or a move replaces the value, the flag
goes with the origin. In the backup with the rule `bool` (finding `bool:edited`); not in the CSV, like `source`.

### Meters: `role`, `capture` *(v3.1.0, additive)*

Two optional fields on a meter, on creation and via `PATCH …/meters/{id}`.

**`role`** — what the meter stands for. The first role per utility is the
default and is **not stored** (missing = default); `null` or empty resets to
the default. The list per utility is in `GET /api/utilities` under
`meter_roles` (absent for utilities without roles).

| Utility | Roles (default first) | Effect |
|---|---|---|
| `gas` | `heating`, `hot_water` *(v3.15.0)* | `hot_water`: heating model without a heating part (`heat_adjusted` = measured, `heat_adjusted_basis` `hot_water`), no heating limit suggestion, no heating curve (`regressions` empty), forecast without `heat_model`, workshop `profile.hot_water_only`; counts in totals. Up to v3.14 gas had no roles (`role` was `null`), since then `heating` for every gas meter without one |
| `strom` | `household`, `heat_pump`, `ev_charger` | `heat_pump` counts as heating energy in the efficiency figure |
| `wasser` | `cold`, `warm`, `garden` | `warm` gets `dhw_kwh` per month (hot-water heat) |
| `pv_erzeugung` | `generation`, `battery_charge`, `battery_discharge` | battery charging and discharging as meters of their own |
| `waerme` | `consumption`, `heat_pump_output` | only `consumption` counts in the efficiency figure; a heat pump's heat output would otherwise be counted twice next to its electricity |

Other utilities have no roles. An unknown role — or a role on a utility
without roles — gives `400` `errors.meter.roleInvalid`. For electricity the
older field `heat_source` (v2.10.0) stays in step: `role: "heat_pump"` sets
`heat_source: true`, any other role removes it, and `heat_source: true` without
`role` sets the role `heat_pump`. Older versions thus still recognise the heat
pump.

Meters with the roles `battery_charge`, `battery_discharge` and
`heat_pump_output` do **not count in the totals of their utility** — like
sub-meters: not in the utility’s monthly overview, the dashboard, the CSV
monthly overview, the PDF, efficiency, PV balance and CO₂. They measure energy
that is not consumption or generation of the utility and serve figures of their
own.

**`capture`** — the way of recording: `counter` (meter readings, default, not
stored) or `period` (consumption per period, [see below](#consumption-per-period-v310)).
`period` exists only for utilities with meter readings, not for heating oil and
pellets; any other value → `400` `errors.meter.captureInvalid`. It can only be
switched while the meter has no data of the previous kind (readings or
periods), otherwise `400` `errors.meter.captureLocked`.

### Meters: `malo_id`, `melo_id` *(v3.1.0, additive)*

Two optional fields for switching supplier, on creation and via
`PATCH …/meters/{id}`; only present when set. Spaces are removed, an empty
value deletes the field.

| Field | Form | Error (`400`) |
|---|---|---|
| `malo_id` | market location ID: 11 digits, the first not 0, the last a check digit per BDEW — add the digits in odd positions (1st, 3rd, … 9th) once and those in even positions (2nd, … 10th) twice; the check digit tops the sum up to the next ten. Example (synthetic): `51234567895` | `errors.meter.maloInvalid` |
| `melo_id` | metering location ID: 33 characters, `DE` and 31 digits or capital letters; lower case is converted to upper case | `errors.meter.meloInvalid` |

The interface offers both fields in the meter dialog (not for heating oil and
pellets); the switching decision shows the market location ID under “Have ready
for switching”.

### Meters: `digits` *(v2.6.0, additive)*

Register digits before the decimal point (3–12) per device. On creation as the
single field `digits` or inside the device; `PATCH …/meters/{id}` with `digits`
sets it on the installed device (`null`/empty removes it); `replace-device`
carries it over to the new device unless specified otherwise. Invalid → 400
`errors.meter.digitsInvalid`.

Since v2.6.0 the bodies described in `docs/API.md` up to v2.5.3 are accepted as
well: on creation an object `device {serial, installed_on, initial_counter}`,
on a meter swap `removed_on`, `final_counter` and
`new_device {serial, installed_on, initial_counter}`. The current names take
precedence.

### Meters: `obis` *(v3.9.0, additive)*

The meter’s register as an OBIS code, such as `1.8.0` (import), `1.8.1`
(import HT), `1.8.2` (import NT), `2.8.0` (feed-in), also with prefix
(`1-0:1.8.1`) and suffix (`*255`). Optional, on creation and with
`PATCH …/meters/{id}`; empty removes the field. The input is stored without
spaces; comparison uses the form `C.D.E` (`1-0:1.8.1*255` is `1.8.1`).
Invalid → 400 `errors.meter.obisInvalid`. A meter with several registers is
one meter per register with the same device number (`serial`).

- **Home Assistant** (`POST /api/ingest`): if `meter` matches neither alias nor
  ID, it counts together with `obis` as a device number: exactly the meter of
  the utility whose installed device carries this number and whose register
  matches.
- **Inbox:** entries of `meter_readings` also carry `obis` and `register`
  (label such as “HT”, “Einspeisung”; helper fields, `schema_version` 5). If the
  same meter number appears with several registers on the bill, each reading
  goes to the meter with that register (code on the meter, otherwise its name);
  a feed-in register on the electricity bill goes to solar feed-in (proposal
  with `utility`). Without a unique assignment these entries make no proposal.

### Meters: `stale_alert` *(v3.15.0, additive)*

Switch “Note when the reading stands still”: does the app report “reading from
Home Assistant unchanged” (agenda kind `reading_stale`) and the note after the
gap (`reading_catchup`) for this meter? <!-- doc-claim: stale-alert-roles -->**Without
the field the role’s default applies: off for PV feed-in, battery
(`battery_charge`, `battery_discharge`), EV charger (`ev_charger`) and garden
water (`garden`), on for all others**<!-- /doc-claim -->. The default is part of
`GET /api/utilities`: `stale_alert: false` on the utility (PV feed-in) and
`stale_alert_off_roles` (roles that stand still for good reason).

- **Setting it:** on creation and with `PATCH …/meters/{id}`, a truth value by
  the one rule (`true`/`false`, `ja`/`nein`, `1`/`0`, `on`/`off`); anything
  unreadable → 400 `errors.common.boolExpected` with the field. `null` or empty
  removes the switch.
- **Only a deviation is stored**, measured against the default of the role the
  meter has after the change: `true` on an EV charger stays, `true` on a
  household meter is not kept (the default says the same). Without the field in
  the request a stored switch stays, also when the role changes.
- **What it does not change:** the list “Remove unchanged readings”
  (`GET …/standing-readings`) shows the gaps of every meter;
  `last_change_date` and `days_since_change` in `GET /api/summary` stay. Agenda,
  the “To do” sensor, `GET /api/todo`, notifications and the AI tool
  `get_deadlines` follow the switch.
- Part of the meter in the backup (truth value; a text such as `"false"` is
  imported as a truth value).

### Set up a metering concept *(v3.9.0, F1032)*

The “metering concept” assistant ([#40](https://github.com/Bingerminger/energietracker/issues/40))
asks about the layout, not the name of the metering concept (names differ
between grid operators). Body of both routes:

| Field | Values |
|---|---|
| `concept` | `single` (one meter, bidirectional with solar), `side_by_side` (device with its own meter next to the main meter), `behind` (device as a sub-meter behind the main meter), `cascade` (the front meter measures everything, the household behind it, the device is the remainder) |
| `device` | `heat_pump` or `ev_charger`; required except for `single` |
| `pv`, `battery` | feed-in (`pv_einspeisung`, register `2.8.0`) and generation (`pv_erzeugung`); battery with charging and discharging (roles `battery_charge`, `battery_discharge`) |
| `tou` | `none`, `all` (HT/NT on every import meter), `device` (only on the device’s meter; not in a cascade: `400` `errors.concept.touCascade`) |
| `slots.<slot>` | `name`, `serial`, `obis.<register>` (prefilled `1.8.0` or `1.8.1`/`1.8.2`, validated like [`obis`](#meters-obis-v390-additive)), `meter_id` or `meter_ids.<register>` for an existing meter |
| `contracts.<slot>` | `provider`, `start`, `ct`, `ct_nt` (HT/NT), `base` and `advance` per month; left empty the slot gets no contract |

Slots: `main` (front or main meter), `house` (cascade: household), `dev`
(device), `feed`, `feed_house` (since v3.10.0, cascade with solar: feed-in
register of Z2 with [`cascade_meter_id`](#feed-in-in-the-cascade-v3100-additive);
`gen` gets the code `2.8.0` there), `gen`, `bat_in`, `bat_out`. The preview
names per slot `cascade` (the slot where the register sits, otherwise `null`)
and per meter step `cascade_ref`. With HT/NT a slot becomes one
meter per register in a group with a group contract and a price per register; a
sub-meter hangs register by register behind the register of the same name of
its parent. The cascade sets roles by own consumption: the front meter gets
`heat_pump` or `ev_charger` (the remainder), the one behind it `household`.

Existing meters are assigned (role, register, parent, group), not created
again; an existing register is kept. A contract is only created where the
target has no running or agreed contract today (`skip_contract`). The preview
lists each step as `op` (`activate`, `create_meter`, `update_meter`,
`create_group`, `reuse_group`, `create_contract`, `skip_contract`) and under
`problems` obstacles such as `chain` (a meter with sub-meters is meant to hang
behind another one); `POST /api/metering-concept` then refuses with
`errors.concept.<code>`. Other errors: `errors.concept.field`,
`errors.concept.meterUnknown`, `errors.concept.meterTwice`.

### Consumption per period *(v3.1.0)*

The third way of recording next to meter readings and deliveries: each period
holds the consumption itself — for example from the monthly consumption
information of the metering service (HeizkostenV § 6a), from interval values of
a portal, or from a heat meter of which only monthly values are known. It
applies to meters with `capture: "period"` ([see above](#meters-role-capture-v310-additive))
of every utility with meter readings, not to heating oil and pellets (there
`400` `errors.common.unknownUtility`). Stability class A (master data).
Background: [Heat and consumption per period](../verstehen/15-waerme.md).

A period in the pot `<utility>/periods.json` (example values):

```json
{ "id": "p_8f2c41d0a9b3", "meter_id": "m_waerme_1",
  "from": "2026-09-01", "to": "2026-09-30",
  "value": 410.0, "value_unit": "consumption",
  "is_estimated": false, "source": "manual",
  "reference": { "prev_month": 180.0, "prev_year_month": 450.0, "average_user": 390.0 },
  "note": "Consumption information September",
  "attachment_id": "att_5f0c2a9e81d34b67",
  "client_ref": "7d0f6c1e-2b8a-4c55-9e3d-0a1b2c3d4e5f" }
```

| Field | Meaning |
|---|---|
| `from`, `to` | first and last day, **both inclusive** (`YYYY-MM-DD`). Not a calendar date → `400` `errors.period.dateInvalid`; start after end → `400` `errors.period.order` |
| `month` | only when writing: `YYYY-MM` as a shorthand for a whole month instead of `from`/`to` (invalid → `errors.period.dateInvalid`) |
| `value` | consumption in the period, a number ≥ 0 (as text also with a decimal comma), rounded to three decimals; otherwise `400` `errors.period.valueInvalid` |
| `value_unit` | `consumption` (default) = the utility's consumption unit (kWh, m³ for water) or `meter` = the meter unit. They only differ for gas: `meter` means m³, converted to kWh with the dated factors; with `consumption` the app works the m³ back out (bill check, CSV). For every other utility `consumption` is always stored |
| `is_estimated` | estimated (default `false`) |
| `source` | `manual` (default), `csv` (CSV import) or `import` |
| `reference` | optional, the comparison values of the consumption information: `prev_month` (previous month), `prev_year_month` (same month last year), `average_user` (average user), each a number ≥ 0; without values `null`. For display only, they do not enter the calculation |
| `note` | at most 500 characters |
| `attachment_id` | optional: a receipt for the period, such as the consumption information as a PDF ([Receipts](#receipts-and-text-recognition-v310)); `PATCH` with another ID replaces it, with `null` detaches it |
| `client_ref` | as for readings ([see above](#readings-client_ref-attachment_id-v310-additive)): if the same meter already has a period with this identifier, `POST` answers **`200`** with the existing period and `duplicate: true`; otherwise `201`. Wrong format → `400` `errors.reading.clientRefInvalid` |

**Rules.**

- `POST` needs `meter_id` (without it, the utility's default meter applies).
  Unknown meter → `404` `errors.common.meterNotFound`; a meter with meter
  readings → `400` `errors.period.meterNotPeriod`.
- Periods of the same meter must not overlap, not even on one day → `400`
  `errors.period.overlap`, the message names the existing period. Gaps in
  between are allowed.
- `PATCH` changes only the fields sent; the meter stays. Unknown ID → `404`
  `errors.period.notFound`, likewise for `DELETE` (response `{deleted: true}`;
  a receipt is detached and stays *(v3.15.0)* under “Documents” as not linked until someone deletes it).
- A meter with consumption per period accepts **no readings**: `POST
  …/readings` and the readings import answer `400` `errors.reading.periodMeter`,
  the ingest `400` `errors.ingest.periodMeter` (in a batch as a result row with
  this `code`).

**Calculation.** Per period a daily rate = `value` ÷ days (from `from` to `to`
inclusive), spread over the months to the day. Gaps stay gaps: a month only
counts its covered days (`days`), as with readings. After that everything runs
as with meter readings — monthly rows, contracts and balance, CSV monthly
overview, PDF, forecast, weather adjustment. In the agenda the next entry is due
`alert_days_since_reading` days after the end of the last period.

<!-- doc-claim: period-gaps (PeriodGapBalanceTest) -->
*(v3.14.0)* **Gaps in the calendar balance:** days between two periods that no period
covers are estimated by the balance like the time after the last period (daily rate of
the model). They count as estimated (`estimated_cost_to_date`) and so enter
`current_balance`, `projected_end_balance`, `balance_path` and the width of the estimate.
A period up to D and the next one from D + 1 is no gap. The monthly rows and the
measured balance (`balance_measured`) stay without the gap. **An ended contract** that
began before the earliest period counts its balance from it, as from the first reading;
one that ended before it has no balance. **So does a running contract:** if it began before
the earliest period, its balance (`balance_from`) starts there, as with readings at the
first reading.
<!-- /doc-claim -->

<!-- doc-claim: plan-advances (PeriodPlanAdvancesTest) -->
*(v3.15.0, additive)* **Planned advances per month without a period:** `GET …/meters/{id}/consumption`
carries `plan_advances` only for a meter with consumption per period (`capture: period`), per month
`{ym, advance_eur}`. These are the months without a monthly row from the first period up to today (today’s
month up to and including today), computed from the plan of the contracts as in “Check bill” and in the
billing year (a contract change within the month by days). Before the first period nothing counts, as with
readings before the first reading; after today nothing, those instalments are not paid yet. A month without a
plan is missing (for example after the end of a contract that does not renew), without a gap up to today the
list is empty. For meters with readings and for groups the key is missing. The interface adds the amounts to
the “Advances” tile of their year; a year without any period thus gets its year button.
<!-- /doc-claim -->

<!-- doc-claim: estimated-gaps (EstimatedGapsTest) -->
*(v3.14.0, additive)* **The gaps one by one:** if a contract estimates a gap, its contract
status carries `estimated_gaps`, per gap `{from, until, days, energy_cost}`. `from` and
`until` are the first and the last day of the gap, **both inclusive** as for a period
(unlike `balance_measured.until`). `days` counts calendar days, `energy_cost` the estimated
unit-price costs. They are the same days the balance estimates: capped at its start
(`balance_from`) and at today or the end of the contract. Their costs are part of
`estimated_cost_to_date`. Without a gap or without an estimate the field is missing. The
balance card names the gaps in a sentence of its own (“Included as an estimate: …”), the
line “Since …” leaves them out: **measured balance + line “Since …” + gaps = balance today.**
The AI names the same field in the status of a contract (`get_contracts`, `get_overview`:
`status.estimated_gaps`), `energy_cost` as an amount with `basis: estimated`.
<!-- /doc-claim -->

<!-- doc-claim: settle-gaps (PriceMissingDaysBalanceTest) -->
*(v3.14.0, additive)* **`settle_gaps`:** if one bill settles several contracts (`settle_today`),
each of its rows carries the gaps of all parts in the same form as `estimated_gaps`, ordered by
`from`; so does the AI (`status.settle_gaps`). If the balance card shows the total of the bill, it names these
gaps in the sentence “Included as an estimate: …”. **Today the field does not appear:** meters with
consumption per period have no billing year, their contracts never settle in one bill together.
It is additive for the case that they get one.
<!-- /doc-claim -->

**CSV import — `POST /api/utility/{u}/meters/{id}/periods/import-csv`.** The
CSV as the raw body, as for the readings import. Per row:

```text
month;value[;note]          month as MM.YYYY, MM/YYYY or YYYY-MM (whole month)
from;to;value[;note]        dates as in the readings import (ISO or D.M.YYYY …)
```

Separator `;`, tab or `,`; header optional. The app's own export
(`periods.csv`, format 1 and "local") can be read back in: if the header has a
meter ID column, only the rows of this meter count. Imported periods have
`source: "csv"` and `value_unit: "consumption"`. A row that overlaps an existing
period or an earlier one in the file is **skipped and reported**, not
overwritten. Empty file → `400` `errors.import.emptyCsv`.

```json
{ "imported": 11, "skipped": 1,
  "errors": [ "Line 5: The period overlaps an existing one (2026-03-01 – 2026-03-31)." ] }
```

Row errors in `errors` (language of the request): `errors.period.csvDate`
(period not recognised), `errors.period.csvValue` (value not a number or
negative), `errors.period.csvLine` (otherwise, with the message — such as the
overlap). With **`?dry_run=1`** nothing is written; the response carries
`imported: 0`, `skipped`, `errors`, `dry_run: true`, `would_import` (how many
could be imported) and `rows` (`[{line, from, to, value, note}]`).

**Export:** `GET /api/export/{u}/periods.csv` — all periods of the utility,
[CSV formats](#csv-formats-v310).

### Tenancy *(v3.1.0)*

For tenants who pay for heating and water through the service charges (F1008).
The app records what the landlord asks for and bills, and calculates an
**estimate** from it — not a service charge statement and not a billing program
for landlords. The interface shows the page (Costs & contracts → Tenancy) only
with the setting `wohnverhaeltnis: "miete"`; the routes answer regardless.
Master data (tenancy, statements) stability class A, the budget class B. Step
by step: [As a tenant](../anleitungen/mieter.md).

Amounts (`*_eur`) are in the major unit of the configured currency, not
converted. Dated lists (`prepayments`, `prices`, `fixed_costs`) apply per entry
from `from`; `PATCH` always takes a list **whole** and sorts it by `from`.

**Tenancy** (`tenancies.json`, example values):

```json
{ "id": "t_1a2b3c4d5e6f", "label": "Flat, 2nd floor", "landlord": "Example Property Management",
  "start": "2024-04-01", "end": null, "wohnflaeche_m2": 68,
  "co2_own_appliances": false, "co2_restriction": "none",
  "billing_anchor": "01-01",
  "prepayments": [ { "from": "2024-04-01", "heating_eur_month": 70, "operating_eur_month": 50 } ],
  "prices": [ { "from": "2026-01-01", "heat_eur_per_kwh": 0.15, "warm_water_eur_per_m3": 12,
                "cold_water_eur_per_m3": 5, "source": "statement", "statement_id": "s_9e8d7c6b5a40" } ],
  "fixed_costs": [ { "from": "2026-01-01", "label": "Waste collection", "eur_per_year": 180 } ],
  "meter_ids": { "heat": ["m_waerme_1"], "warm_water": ["m_wasser_warm"], "cold_water": ["m_wasser_kalt"] },
  "notes": "" }
```

| Field | Meaning |
|---|---|
| `start`, `end` | start (required) and end (`null` or empty = ongoing); end before start → `400` `errors.tenancy.endBeforeStart` |
| `label`, `landlord`, `notes` | text, at most 120 or 2000 characters |
| `wohnflaeche_m2` | optional, 1–10,000 — floor area per the tenancy agreement; empty means the setting `wohnflaeche_m2` applies. Basis of the CO₂ stage ([CO₂ price and sharing](#co₂-price-and-sharing-v310)) |
| `co2_own_appliances` | *(v3.1.0, H4)* `true` if the gas also supplies your own appliances such as a gas cooker — the refund with self-contained heating drops to 95 % (default `false`) |
| `co2_restriction` | *(v3.1.0, H4)* public-law restrictions under § 9 CO2KostAufG: `none` (default), `one` (against renovation **or** replacing the heating — share halved), `both` (against both — no sharing); an unknown value becomes `none` |
| `billing_anchor` | start of the billing period as `MM-DD`, default `01-01`; not a calendar day → `400` `errors.tenancy.anchorInvalid` |
| `assignee_id` | *(v3.11.0, optional)* responsible person from the register, as on meters and contracts ([Responsible for meters and contracts](#responsible-for-meters-and-contracts-v370)): missing = unchanged, `null` or empty = nobody, unknown → `400` `errors.assignee.unknown`; `assignee_former: true` after “former person”. The responses also carry `assignee`, `assignee_former`, `assignee_deleted`. Service charge and CO₂ deadlines inherit it ([Agenda](#get-apiagendadays90-v310)); `GET /api/users/{id}/handover` also counts tenancies in `tenancies`, and when a person is deleted they pass over like meters and contracts |
| `prepayments` | `{from, heating_eur_month, operating_eur_month}` — monthly prepayment for heating and operating costs |
| `prices` | `{from, heat_eur_per_kwh?, warm_water_eur_per_m3?, cold_water_eur_per_m3?, source, statement_id?}` — prices per kWh of heat, per m³ of hot water and per m³ of cold water (sewage included), each 0–1000; `source` `statement` (from a statement) or `estimate` (default). For each price the most recent entry carrying it applies |
| `fixed_costs` | `{from, label, eur_per_year}` — flat charges (waste, cleaning, insurance …); per label the most recent entry applies |
| `meter_ids` | assigned meters: `heat` (heat), `warm_water` and `cold_water` (water); unknown ID → `400` `errors.tenancy.meterNotFound` |

A list entry without a valid `from` → `400` `errors.tenancy.dateInvalid`;
anything other than a list of objects → `errors.tenancy.listInvalid`; an amount
that is not a number or outside its range → `errors.tenancy.amountInvalid`.
`DELETE` deletes the tenancy **together with its statements**; their receipts
are detached and stay *(v3.15.0)* under “Documents” as not linked. Response `{deleted: true}`.

**Service charge statement** (`tenancy_statements.json`, example values):

```json
{ "id": "s_9e8d7c6b5a40", "tenancy_id": "t_1a2b3c4d5e6f",
  "period_from": "2025-01-01", "period_to": "2025-12-31", "received_on": "2026-06-15",
  "total_cost_eur": 1740, "prepaid_eur": 1440, "result_eur": 300,
  "positions": [
    { "label": "Heating",     "category": "heating",    "amount_eur": 900 },
    { "label": "Hot water",   "category": "warm_water", "amount_eur": 240, "consumption": 20, "unit": "m³" },
    { "label": "Cold water",  "category": "cold_water", "amount_eur": 150, "consumption": 60, "unit": "m³" },
    { "label": "Sewage",      "category": "sewage",     "amount_eur": 150 },
    { "label": "Operating costs", "category": "operating", "amount_eur": 300 } ],
  "heat": { "consumption": 6000, "unit": "kWh", "cost_eur": 900 },
  "co2": null,
  "new_prepayment": { "from": "2026-07-01", "heating_eur_month": 80, "operating_eur_month": 55 },
  "attachment_ids": [ "att_0b1c2d3e4f5a6b7c" ], "booked": false, "note": "",
  "created_at": "2026-06-16T19:02:11+02:00" }
```

| Field | Meaning |
|---|---|
| `period_from`, `period_to` | the billed period (required); start after end → `400` `errors.tenancy.periodInvalid` |
| `received_on` | the day the statement arrived (optional) — start of the objection deadline in the agenda |
| `total_cost_eur`, `prepaid_eur` | total costs and the prepayments credited |
| `result_eur` | the result, **positive = additional payment**, negative = credit (as balance and budget). If not given, `total_cost_eur − prepaid_eur`, also after a change of either |
| `positions` | items `{label, category, amount_eur, consumption?, unit?}`; `category` ∈ `heating`, `warm_water`, `cold_water`, `sewage`, `operating`, `other` (unknown → `other`) |
| `heat` | optional: heat consumption on the statement `{consumption, unit: kWh \| MWh, cost_eur?}` |
| `co2` | optional: the CO₂ information on the heating cost statement (§ 7 CO2KostAufG) — `{emissions_kg?, cost_eur?, stage?, landlord_share_pct?, landlord_amount_eur?}`; emissions 0–10,000,000 kg, amounts 0–1,000,000, `stage` 1–10, `landlord_share_pct` 0–100, otherwise `400` `errors.tenancy.amountInvalid`; without values `null`. Since v3.1.0 (H4) validated instead of stored as it comes. When it is set, `GET /api/co2-split` calculates the central-heating case for the year in which the period ends |
| `new_prepayment` | optional: new prepayment as per the statement `{from, heating_eur_month, operating_eur_month}` |
| `attachment_ids` | receipts (PDF or photo, [Receipts](#receipts-and-text-recognition-v310)); a receipt removed from the list is detached |
| `booked` | booked yes/no (default `false`) |
| `note`, `created_at` | note (at most 2000 characters), time of creation |

**Taking over on save.** `POST` and `PATCH` of a statement accept two switches
that are not stored themselves:

- `apply_prices: true` — prices from the statement into the tenancy: the costs
  of the category (fixed charges included) divided by its consumption. Heat =
  `heat.cost_eur` (if not given, the sum of the `heating` items) ÷
  `heat.consumption` (MWh × 1000); hot water = `warm_water` items ÷ their
  consumption; cold water = `cold_water` **and** `sewage` items ÷ the
  consumption of the `cold_water` items (sewage per m³ of fresh water). Without
  a consumption there is no price. The new entry applies from the day after
  `period_to`, with `source: "statement"` and `statement_id`; an entry taken
  over earlier from the same statement is replaced. In the example: €900 ÷
  6,000 kWh = €0.15/kWh, €240 ÷ 20 m³ = €12/m³, (€150 + €150) ÷ 60 m³ = €5/m³.
- `apply_prepayment: true` — take `new_prepayment` into `prepayments` (an entry
  with the same `from` is replaced).

Unknown tenancy → `404` `errors.tenancy.notFound`, unknown statement → `404`
`errors.tenancy.statementNotFound`.

<!-- doc-claim: budget-as-of (StichtagReadingsTest) -->
**Budget — `GET /api/tenancies/{id}/budget[?as_of=YYYY-MM-DD]`.** The
prepayment against the costs the current billing period is likely to bring — an
estimate from your own meters and the prices of the last statement; what the
landlord bills may differ. `as_of` is the reference date (missing or not a
date: today). *(v3.12.0)* The calculation **uses what was known on that date**:
meter readings after `as_of` do not count. *(v3.13.0)* A period counts from its
last day; one that ends only after `as_of` does not count
([heat](../verstehen/15-waerme.md#how-the-app-calculates)).

- **Period:** one year from the `billing_anchor` that `as_of` falls into,
  limited to the start and end of the tenancy — the first period starts on
  moving in. Months at the edges count pro rata (`share`).
- **Per month** (prices, prepayment and flat charges as of the 15th):

```text
expected = heat kWh × price per kWh + hot-water m³ × price + cold-water m³ × price
           + flat charges per year / 12                              (all × share)
paid     = prepayment heating + prepayment operating costs           (× share)
```

- **Consumption:** measured from the assigned meters (readings or periods) when
  they cover the whole month; otherwise estimated — heat from the meter's
  heating model with the climate normal, else from the same month last year,
  else from the daily mean of all known months. A month is `measured` when it
  has ended by `as_of` and all meters cover it fully. *(v3.13.0)* A month that
  has ended by `as_of` but is covered by the readings only in part (reading on
  31 December without a later one, moving in or out during the month) counts
  its measured days as measured and estimates only the missing days; if the
  measured days cover the period within the month, it is `measured`. The annual
  report asks for the budget of the report year (key date 31 December) with the
  readings of the day it is calculated: the reading on 1 January that closes
  December counts there.
- **Water unrounded** <!-- doc-claim: tenancy-water-unrounded (TenancyBudgetWaterUnroundedTest) -->
  *(v3.15.0, [#116](https://github.com/Bingerminger/energietracker/issues/116))*:
  cold and hot water are calculated with the **unrounded amount** per month from
  the readings or periods, also in the estimate from the same month last year
  and from the daily mean. `warm_water_m3` and `cold_water_m3` carry two decimals
  per month; the monthly consumption rows stay rounded to 0.1 m³. Up to v3.14 the
  budget (and with it the annual report “renting”) used these rounded rows, about
  one euro a year off the result from the readings. <!-- /doc-claim -->

```json
{ "success": true, "data": {
  "tenancy_id": "t_1a2b3c4d5e6f",
  "period_from": "2026-01-01", "period_to": "2026-12-31", "as_of": "2026-10-07",
  "months": [
    { "ym": "2026-01", "share": 1, "heat_kwh": 1200.0, "warm_water_m3": 1.7, "cold_water_m3": 2.0,
      "expected_eur": 225.4, "prepaid_eur": 120, "balance_eur": 105.4, "measured": true },
    { "…": "…" } ],
  "expected_eur": 1500.0, "prepaid_eur": 1440, "projected_result_eur": 60.0,
  "to_date": { "expected_eur": 1150.0, "prepaid_eur": 1080, "result_eur": 70.0 },
  "risk": "medium", "suggested_prepayment_eur": 125,
  "components": { "heat_eur": 960.0, "warm_water_eur": 240.0, "cold_water_eur": 120.0, "fixed_eur": 180.0,
                  "heat_kwh": 6400.0, "warm_water_m3": 20.0, "cold_water_m3": 24.0 },
  "assumptions": [ "months_estimated" ], "months_estimated": 3 } }
```

In the example: 6,400 kWh × €0.15 + 20 m³ × €12 + 24 m³ × €5 + €180 flat
charges = €1,500 expected, against 12 × €120 = €1,440 prepayment → €60 likely
additional payment, just over 4 % of the prepayment, hence `medium`; suitable
prepayment €1,500 ÷ 12 = €125. October to December are estimated.

| Field | Meaning |
|---|---|
| `tenancy_id`, `period_from`, `period_to`, `as_of` | tenancy, billing period, reference date |
| `months[]` | per month `ym`, `share` (share of the period, 0–1), `heat_kwh`, `warm_water_m3`, `cold_water_m3`, `expected_eur`, `prepaid_eur`, `balance_eur` (running: expected − paid), `measured` |
| `expected_eur`, `prepaid_eur` | totals over the whole period, measured and estimated |
| `to_date` | `{expected_eur, prepaid_eur, result_eur}` — over the measured months only |
| `projected_result_eur` | `expected_eur − prepaid_eur`: positive = likely additional payment, negative = credit |
| `risk` | `low` (result ≤ 0), `medium` (additional payment up to 10 % of the prepayment), `high` (more); `null` without a prepayment and *(v3.13.0)* with `price_missing` |
| `price_missing` | *(v3.13.0, additive, only when true)* the costs are unknown: an assigned meter has no price, or there is neither a meter with a price nor flat-rate costs. The figures stay; the tenancy view, the overview and the annual report then say “Price missing” instead of a credit of the whole prepayment |
| `suggested_prepayment_eur` | expected costs of the period ÷ number of its months, rounded up to a whole unit — for a full year, the annual costs / 12 |
| `components` | totals of the period: `heat_eur`, `warm_water_eur`, `cold_water_eur`, `fixed_eur`, `heat_kwh`, `warm_water_m3`, `cold_water_m3` |
| `assumptions` | what the calculation assumes: `price_missing_heat`, `price_missing_warm_water`, `price_missing_cold_water` (meter assigned but no price — the costs are missing), `prepayment_missing` (no prepayment for a month), `months_estimated`, `no_meters` (flat charges only) |
| `months_estimated` | number of estimated months |

The deadlines of the service charge statement appear in the
[agenda](#get-apiagendadays90-v310) and the calendar once `wohnverhaeltnis` is
set to `miete`. Sharing the CO₂ costs between tenant and landlord:
[CO₂ price and sharing](#co₂-price-and-sharing-v310).

### `GET|PATCH /api/settings` — `gas_conversion_factors` *(F1012, v2.5.0)*

Since schema 1.5.0 the scalar `gas_conversion_factor` is a **dated list**;
the migration turns the legacy value into the undated entry:

```json
"gas_conversion_factors": [
  { "from": null,         "zustandszahl": null, "brennwert": null,  "kwh_per_m3": 11.5 },
  { "from": "2024-01-01", "zustandszahl": 0.96, "brennwert": 11.4,  "kwh_per_m3": 10.944 },
  { "from": "2025-01-01", "zustandszahl": 0.96, "brennwert": 11.65, "kwh_per_m3": 11.184 }
]
```

- `PATCH` takes the whole list (no single-entry edit); a decimal comma is
  accepted. When `zustandszahl` (volume correction factor) **and**
  `brennwert` (calorific value) are set, `kwh_per_m3` is derived from them
  (5 decimals) and overrides any supplied value. Only one of the two → 400.
- Plausibility (400 with `errors.settings.*`): volume correction 0.8–1.1,
  calorific value 8–13, factor 5–15; at most one undated entry; no duplicate
  dates. The response is sorted by `from`, undated first.
- Empty list → default (undated 11.5).
- Effect: `kwh` in every consumption response is calculated **day-exact**
  with the factor valid on that day; an effective date inside a reading
  interval splits the interval.

### Assumed values: `assumed_keys` *(v3.6.0)*

`GET /api/settings`, `PATCH /api/settings` and `POST /api/settings/country`
return the list `assumed_keys` next to the settings (additive): values that are
only the default because nobody has entered them — currently `wohnflaeche_m2`
and `wasser_personen_anzahl`.

```json
{ "wohnflaeche_m2": 100, "wasser_personen_anzahl": 3, …,
  "assumed_keys": ["wohnflaeche_m2"] }
```

- The value itself stays the default; efficiency class, CO₂ stage, water
  saving index and annual report keep calculating with it. Only the benchmark
  (`GET /api/benchmarks/comparison`) waits for the entry. Where the assumed
  area flows in, the response says so with `area_assumed: true`:
  `GET /api/benchmarks/efficiency`, `GET /api/co2-split` and `per_m2` in
  `GET /api/co2-costs` (where the tenancy’s area comes first).
- Entered means: `settings.json` holds the key — saved via `PATCH`, from a
  backup or a sample household, even with a value equal to the default.
  `PATCH` with `null` or `""` withdraws it (the key disappears from
  `settings.json`).
- `assumed_keys` is not a setting: sent in a `PATCH`, it is listed under
  `ignored_keys`.
- *(v3.7.0, additive)* `example_keys`: the same form for the sample values of
  the flexibility analysis (`flex_*`, [settings](einstellungen.md#flexibility-v370))
  that nobody has entered. The default is used; entered (even equal to the
  default) means “your value”, `null` or `""` withdraws it. `example_keys` is
  not a setting either.
- *(v3.14.0, additive)* `default_keys`: the same form for choices nobody has
  made, today `active_utilities`. The default (gas, electricity, water) is used;
  a reading without a meter through the REST routes creates a meter but chooses
  nothing. Chosen means: `settings.json` carries the key (assistant, utilities
  page, metering concept, backup, sample household), also as an empty list
  (*O6:* “no utility chosen”, utilities with meters stay on). Without a choice,
  “Set up again” prefills “Energy” only with the utilities that have meters.
  `default_keys` is not a setting either.
- *(v3.14.0, additive)* `suggested_keys`: the same form for settings the
  assistant suggests during setup as long as nobody has stored them, today
  `update_check` (hint about new versions) and `gebaeudetyp` (from the answer to
  “How do you live?”: owner-occupied flat → `whg`, own house → `efh`). Once the
  key is stored (also with the default value; `update_check` also after
  “Completely empty”, which keeps it), the assistant shows or keeps the stored
  value. `suggested_keys` is not a setting either.
- *(v3.14.0, O6)* `active_utilities` comes **resolved**: the stored choice,
  without a choice the default, an empty choice as the utilities with meters
  (none in an empty home).
- *(v3.14.0, O6, additive, read-only)* `household_state`: the state of the home
  `{state, basics_done, basics_total, set_up, connections, held, today}` (`today`: the day the server counts with,
  YYYY-MM-DD in the installation’s time zone; “Second reading” is waiting until the reading is due and counts meanwhile;
  *(v3.15.0)* with the other basics in place it counts afterwards too, and `ready` no longer falls back to `setup`) — `state` is `new`,
  `demo`, `setup` (set up, basics open), `ready` or `restored` (marker
  `restore_followup` after a backup, as long as `GET` returns it, i.e. not
  `null`; a loaded example household comes first, as in the list “Back in
  service”); `set_up` names what is set up (`wizard`, `data`, `accounts`,
  `connections`); the home counts as set up only with `wizard` or `data`
  (v3.14.0: further accounts and connections alone leave an empty home `new`,
  for example after “Completely empty” or when a second person opens the Home
  Assistant app), `connections` the connections
  that are set up (`homeassistant`: a token exists; `evcc`, `reader` and
  `notifications`, notifications to Home Assistant, just as their items of the
  list “Getting started” count as done). The last two for administrators only.
  The setup assistant appears by itself only with `new`. *(v3.14.0)* `held`:
  readings from Home Assistant waiting in the sample household for your own
  home. A home that is set up and gets a new utility through “Set up again”
  stays `ready` (marker `household_ready` in settings.json, not a setting;
  “Completely empty” and “delete values” remove it); the new utility appears
  under “To do”.

### Country profile: `country`, `currency`, `timezone`, `gas_cv_unit` *(v2.7.0, additive)*

Four new settings; the defaults keep the previous behaviour (`DE`, `EUR`,
`Europe/Berlin`, `kwh`). `PATCH` rejects unknown values with 400
(`errors.settings.valueInvalid`):

| Key | Allowed | Effect |
|---|---|---|
| `country` | `DE AT CH FR IT ES PT NL GB` | how numbers and dates are written (together with the language), efficiency scale |
| `currency` | `EUR CHF GBP` | symbol and minor unit in every text. Amounts are **not** converted; `*_eur`/`ct_per_kwh` mean the major/minor unit of the chosen currency |
| `timezone` | IANA name (`Europe/Vienna`) | PHP time zone (today, due dates) and day boundaries of the weather data |
| `gas_cv_unit` | `kwh mj gj` | unit in which the interface takes the calorific value; storage is always kWh/m³ |

`GET /api/countries` returns the profiles the interface proposes values from
when the country changes (class C):

```json
{ "code": "AT", "languages": ["de"], "currency": "EUR", "timezone": "Europe/Vienna",
  "hdd_base_temp": 15.0, "co2_strom": 103.0, "co2_strom_source": "ember-2024",
  "efficiency_scale": null, "gas_cv_unit": "kwh",
  "location_name": "Wien", "latitude": 48.2082, "longitude": 16.3738 }
```

The German profile additionally carries `co2_strom_years` (yearly values of
the German Environment Agency, since v2.10.0) and `"co2_strom_source": "uba"`.

**Since v3.1.0**, additively, per profile:

```json
"bill_terms": { "workingPrice": "Energie-Verbrauchspreis", "basePrice": "Energie-Grundpreis",
                "advance": "Teilbetrag", "calorificValue": "Verrechnungsbrennwert",
                "balance": "Nachzahlung / Guthaben" },
"comparison_portal": "https://www.e-control.at/tarifkalkulator"
```

- `bill_terms`: glossary ID (`glossary.<id>` in the catalogue) → the wording on
  the country's bill, in the language of the bill. Only documented terms — a
  missing ID means the bill has no item with the same meaning. Switzerland
  carries one more level, per language: `{"de": {…}, "fr": {…}, "it": {…}}`.
- `comparison_portal`: address of the official or regulatory tariff
  comparison, or `null` (Germany, Switzerland, Netherlands, United Kingdom).

Terms, portals and sources:
[country profiles §8](../verstehen/14-laenderprofile.md#8-what-your-bill-calls-it).

**Since v3.15.0** a profile with its own country core (today only `DE`) additionally carries `value_sources`: per country
value the interface names (`co2_price`, `co2_price_heat`, `ev_flat_rate`, `vat`, `co2_split`, `basic_notice`, `para14a`, `enfg_kwkg`, `enfg_offshore`), `unit`, `next_review` and
`rows` with `valid_from`, `valid_to`, `value` (null for a table), `utilities` and `sources` (`key`, `norm`, `url`,
`checked_on`; only norms with retrieved wording); a yearly value not yet published with `pending: true` and `expected_by`.
The ⓘ next to the value shows value, validity, source and next review from it.

**Since v3.15.1** additionally `"feed_in_cap": true`, only in a country that limits the feed-in of new solar systems (today
only `DE`, § 9 EEG 2027): there the workshop asks about the smart meter (`invest.smart_meter`). Otherwise the field is missing.

On **first start** (empty data directory) the app picks language and country
from `Accept-Language` and writes only the values that differ from the
defaults. After that the header changes nothing; since v3.1.0 a device picks
its language via `X-ET-Language`
([language of the responses](#language-of-the-responses-v310)). Details:
[country profiles](../verstehen/14-laenderprofile.md).

**Changing the country *(v3.5.0)*:** `POST /api/settings/country` with
`{"country": "AT", "profile": true}` sets the country and every value of its
profile (`currency`, `timezone`, `hdd_base_temp`, `co2_strom`,
`co2_strom_years`, location, `gas_cv_unit`); with `"profile": false` only the
country. The rule is the same as on first start: a value that equals the
default is not stored, and an earlier stored value is dropped. Whoever picks
Germany after an English first start (profile GB) has no profile value left in
`settings.json`. Response: all settings, as with `PATCH`; an unknown country
ends with 400 `errors.settings.valueInvalid`. The setup assistant and the
settings change the country this way; `PATCH /api/settings` with `country`
remains valid.

### CO₂ factors per year, corrected defaults *(v2.10.0)*

- `co2_strom_years`: object `{"2024": 353, "2025": 344}` (year → g/kWh).
  `PATCH` also accepts it as a list `[{year, g_per_kwh}]`; years 1990–2100,
  values 0–2000, otherwise 400 `errors.settings.valueInvalid`. A year uses the
  value of the last listed year up to it; before the first listed year,
  `co2_strom` applies. Monthly rows (`co2_kg`) use the factor of their year.
- New defaults with a source: `co2_gas` 182 (BAFA 201 on net calorific value ×
  0.906), `co2_pellets` 36, `co2_fernwaerme` 280, `co2_strom_years` German
  Environment Agency (UBA) 2015–2025, `wasser_personen_referenz` 122 (BDEW
  2024).
- **Existing installations:** the 1.6.0 migration pins the previous default for
  each of these keys that the installation never saved (`co2_strom_years: []`).
  `GET /api/settings/default-updates` returns what could be adopted:
  `[{ "key": "co2_gas", "current": 201, "recommended": 182 }, …]` — only keys
  that still carry exactly the old default. Adopting them is done via
  `PATCH /api/settings`.
- `beheizter_keller`, `warmwasser_dezentral` (bool, default `false`) for the
  certificate-style figure.

### PV: rates, savings, tariff rank *(v2.10.0)*

`GET /api/pv-summary`: monthly rows carry `covered` (all three meters have
data), `bezug_price_ct`, `savings_eur` (self-consumption × working price of the
import) and `feed_in_revenue_eur`; in months that are not covered,
`eigenverbrauch_kwh` and the rates are `null`. Annual rows carry
`months_with_data`, `months_covered`, `savings_eur`, `feed_in_revenue_eur`,
`pv_benefit_eur`; self-consumption and rates are calculated over covered months
only (up to v2.9 over all months — with "0" for uneven coverage).

*(v3.15.1, #155)* If the unit price of electricity is missing in a month,
`bezug_price_ct` and `savings_eur` are `null`, even if the contract is already running
and only its price starts later (up to v3.15.0 they were `0` there); annual rows count
such months in `months_without_price`, they are missing from `savings_eur`. If the price
starts in the middle of a month, the days with a price count and the monthly row carries
`price_missing_days`.

`tariff-switch` and `tariff-comparison` return `higher_is_better`: `true` for the
feed-in; the offers are then sorted by **higher** revenue.

### PV: battery, plug-in solar, payback *(v3.1.0, additive)*

**Fields on the meter** (`pv_erzeugung`, all optional; empty or `false`
removes them, invalid → `400` `errors.meter.valueInvalid`):

| Field | Meaning |
|---|---|
| `plug_in` | `true` = plug-in solar device (balcony system) without a feed-in meter |
| `investment_eur` | investment incl. VAT, 0–10,000,000 |
| `commissioned_on` | date of commissioning (ISO) |
| `battery_capacity_kwh` | storage capacity, 0–10,000 — on the meter with the role `battery_charge` |

Meters with the roles `battery_charge` and `battery_discharge` do not count
towards generation (nor towards sums). Self-consumption keeps its definition;
since v3.4.0 self-sufficiency uses the energy flow
([below](#explainers-energy-flow-and-timeline-v340-additive)).

**`GET /api/pv-summary`** additively:

- per year row `battery: {charged_kwh, discharged_kwh, losses_kwh,
  efficiency_pct, full_cycles}` or `null` (without battery meters);
  `full_cycles` = charged ÷ capacity, only with `battery_capacity_kwh`.
- `payback: {investment_eur, commissioned_on, benefit_to_date_eur,
  avg_benefit_12m_eur, years_to_break_even, break_even_ym,
  break_even_projected}` — `null` without an investment. Benefit = avoided
  purchase (self-consumption × unit price) + feed-in revenue since
  commissioning; if the investment has not come back yet, `break_even_ym`
  projects with the benefit of the last twelve months
  (`break_even_projected: true`). Example: €800 at €160 a year = 5 years.
- *(v3.15.1, #155)* additively in `payback`: `months`, `months_without_price`,
  `months_without_readings`. `months` (0 to 12): calendar months behind
  `avg_benefit_12m_eur`, for each calendar month the latest one whose saving is known; below
  12 the value is extrapolated (sum × 12 ÷ `months`). Saving and feed-in revenue each have
  their own average, `months` is the smaller one. `months_without_price`: months since
  commissioning with self-consumption but without a unit price; `months_without_readings`:
  months with generation before the first electricity reading. Both are missing from
  `benefit_to_date_eur` (up to v3.15.0 they also counted as €0 in the average). If no month
  is known, `avg_benefit_12m_eur`, `years_to_break_even` and `break_even_ym` are `null`,
  `benefit_to_date_eur` stays `0`.
- `self_consumption_assumed_pct` — set when a generation meter carries
  `plug_in`, there is no feed-in meter and the setting
  `pv_assumed_self_consumption_pct` has a value. Self-consumption is then
  generation × share, and the months carry `self_consumption_assumed: true`.
- *(v3.15.0, F1052)* `plug_in: {meter_id, investment_missing}` — only in the
  “plug-in solar” case: a generation meter carries `plug_in` and there is no
  feed-in meter; otherwise the field is missing. `meter_id` is the meter for
  “Enter the purchase price” (an active device without a price, otherwise the
  first), `investment_missing` means `payback` is `null`. The figures are in
  `payback`, `yearly` and `self_consumption_assumed_pct` as for any PV. In this
  case the note `negative_prices` does not appear (without a feed-in tariff
  nothing is lost).
- `hints: ["negative_prices"]` — country Germany and commissioning on or after
  25 Feb 2025: there is no feed-in tariff for periods with a negative wholesale
  price — for systems below 100 kW from the calendar year after a smart
  metering system is installed (§ 51 EEG). A longer funding period partly
  offsets this (§ 51a EEG).
- *(since v3.7.0, #39)* `hints` contains `"interpolated"` when a month rests on
  an interpolated series; in addition `interpolation: {utility, readings, from,
  to, months, interpolated_months}` — the series with the most interpolated
  months and its real readings, otherwise `null`. Each monthly row carries
  `interpolated` (bool) and `interpolated_series` (which fields:
  `erzeugung_kwh`, `einspeisung_kwh`, `bezug_kwh`), each yearly row
  `months_interpolated`. Self-consumption, self-sufficiency, savings and payback
  of these months are estimates; their values stay unchanged.

The setting `co2_pv_avoided` (g/kWh) replaces the electricity mix in the
avoided CO₂ of PV generation and feed-in ([Settings](einstellungen.md)).
Credit notes from the direct marketer on the feed-in:
[Contracts](#contracts-reduced-grid-fee-price-model-credit-notes-v310-additive).

### Feed-in in the cascade *(v3.10.0, additive)*

If the meters behind the grid connection in the cascade (#40) also count
backwards (2.8.0), the feed-in register of Z2 is a solar feed-in meter with
`cascade_meter_id` ([data model](datenmodell.md)). It does not count in totals.
**`GET /api/pv-summary`** additionally per monthly row `cascade`, `null` without
such a register or if generation, feed-in to the grid and the register do not
cover the month over the same span:

| Field | Meaning |
|---|---|
| `feed_kwh` | feed-in at Z2 |
| `strands` | `[{position, role, name, meter_ids, kwh}]`: `behind` (branch behind Z2, role of Z2, `kwh` = generation − feed-in at Z2) and `front` (branch between Z1 and Z2, role of Z1, `kwh` = feed-in at Z2 − feed-in to the grid), solar power used directly, never below zero |
| `inconsistent` | a branch was below zero (by more than 0.5 kWh) although both of its series measure the month: usually a reading error |
| `interpolated` | one of the three series is distributed in this month |
| `clamped` | a branch was below zero and is set to 0 (measured or distributed) |
| `strands[].estimated` | the branch is estimated: one of its two series is distributed (behind: generation and Z2, front: Z2 and Z1) or it is set to 0 |

Per yearly row `cascade`: `{months, feed_kwh, strands, inconsistent_months,
interpolated_months}` over the months with `cascade`, otherwise `null`; per
branch `estimated_months` (months in which it is estimated; the card then shows
≈). The yearly figures count a distributed month with its unclamped value (even
below zero), so that the sum across a gap is exact, and a measured contradiction
as 0; the monthly row always shows the clamped value. These
values feed `heat_pump_kwh` and the energy flow, the seasonal performance
factor (`GET /api/heat-pump`: heat pump electricity = remainder + solar power of
its branch) and “electricity by role” in the annual report.

### Explainers: energy flow and timeline *(v3.4.0, additive)*

**`GET /api/pv-summary`**, additionally per monthly row:

| Field | Meaning |
|---|---|
| `battery` | `{charged_kwh, discharged_kwh}` of the month; `null` without battery meters |
| `heat_pump_kwh` | consumption of the electricity meters with the role `heat_pump` in the month (sub-meters too); `null` without such a meter. Since v3.10.0 each meter’s own consumption (without its sub-meters, as in the cascade) and, with feed-in registers in the cascade, plus the solar power of its branch |
| `ev_charger_kwh` | the same for the role `ev_charger` (wallbox) |
| `flow` | energy flow of the month (see below); `null` if the month is not covered (`covered: false`) |

Additionally per yearly row `heat_pump_kwh` and `ev_charger_kwh` (sum of all
months, like `bezug_kwh`) and `flow`: the sum of the monthly flows over the
**covered** months, with `months` (= `months_covered`); `null` without a
covered month. This way the key figure and the explainer use the same months.

`flow` — all amounts in kWh:

| Field | Meaning |
|---|---|
| `pv_house`, `pv_battery`, `pv_grid` | solar → house, → battery, → grid (sum = generation) |
| `grid_house`, `grid_battery` | grid → house, grid → battery (sum = import) |
| `battery_house` | battery → house (= discharged) |
| `house` | house consumption = `pv_house + battery_house + grid_house` |
| `grid_in_house` | grid power in the house, also via the battery |
| `heat_pump`, `ev_charger` | share of heat pump and wallbox in the house consumption; `null` without a meter |
| `autarky` | `1 − grid_in_house / house` (0–1), `null` below 0.1 kWh |
| `months` | yearly rows only: number of months |

`pv_battery` and `grid_battery` are calculated from monthly totals: solar
charges the battery first, the grid supplied the rest. Formula:
[PV §4](../verstehen/12-pv.md#4-self-consumption--self-sufficiency-rate).

**Changed values:** since v3.4.0 `autarkiequote` (month and year) is
`flow.autarky`. Without a battery it is the same figure as before; with a
battery its losses no longer count as used in the house, so the rate drops
slightly. `eigenverbrauch_kwh` and `eigenverbrauchsquote` are unchanged;
`summary.pv.autarky_pct_ytd` follows the key figure.

**`contract-status`**, additionally per contract:

| Field | Meaning |
|---|---|
| `min_term_end` | end of the minimum term from the contract or `null` |
| `price_guarantee_until` | end of the price guarantee from the contract or `null` |
| `auto_renews` | renews without cancellation (bool, effective value: missing in the contract = `true`) |

The meaning of `cancel_by`, `switch_date` and `notice_basis` is unchanged; the
explainer “Contract at a glance” shows “cancel any time” for renewed and
open-ended contracts and `switch_date − 1` as the earliest end.

### Day film: energy flow per quarter hour *(v3.5.0)*

The energy flow of a day from the quarter-hour series
([Flexibility](#valuing-flexibility-v330), storage in the
[data model](datenmodell.md#quarter-hour-series-intervalsjson-v330)) — for the
explainer “Energy flow in the house”, level **“Day”**
([Views](ansichten.md#1-overview-dashboard)). Class B, read only.

| Route | Purpose |
|---|---|
| `GET /api/energy-flow/days` | days and months that can be shown; defaults |
| `GET /api/energy-flow/day?date=YYYY-MM-DD` | one day per quarter hour |
| `GET /api/energy-flow/typical-day?month=YYYY-MM` | typical day of a month |

**Which meters.** As in the energy flow of month and year: grid import is the
electricity meters that count in totals — **sub-meters do not count** (F1006);
feed-in and generation are the PV meters that count in totals; the battery is
the meters with the roles `battery_charge` and `battery_discharge`. A kind
without meters is 0 (no PV: generation and feed-in 0, the house is the import).

**Complete or gap.** A quarter hour is complete when every meter in service on
that day (active, with a device installed) has a value. Otherwise it is a
**gap**: the missing kind `null`, `house` and `flow` `null` — never a silent 0.
With generation but no feed-in meter (or the other way round), the other half
is always missing: without it, generation cannot be split. Without quarter-hour
values of grid import there is no day film.

**Local time.** A day runs from midnight to midnight in the installation's time
zone (`timezone`): 96 quarter hours, on the day the clocks change 92 in March
(2:00–2:45 does not exist) and 100 in October (2:00–2:45 twice, the second time
with `"repeat": true`). The typical day averages by time of day: 96 quarter
hours, `n` = number of quarter hours in the average.

**`GET /api/energy-flow/day?date=2025-06-14`** (made-up values, shortened):

```json
{ "mode": "day", "date": "2025-06-14", "month": "2025-06",
  "timezone": "Europe/Berlin", "step_minutes": 15,
  "slots": [
    { "t": "00:00", "grid": 0.082, "gen": 0, "feed": 0, "charged": 0, "discharged": 0.05,
      "house": 0.132, "price": 9.84,
      "flow": { "pv_house": 0, "pv_battery": 0, "pv_grid": 0, "grid_house": 0.082, "grid_battery": 0,
                "battery_house": 0.05, "house": 0.132, "grid_in_house": 0.082, "autarky": 0.3788 } },
    "…",
    { "t": "15:00", "grid": null, "gen": 0.41, "feed": 0.12, "charged": 0, "discharged": 0,
      "house": null, "price": 7.9, "flow": null },
    "…" ],
  "totals": { "grid": 6.412, "gen": 24.87, "feed": 11.903, "charged": 4.2, "discharged": 3.75,
              "flow": { "house": 18.929, "grid_in_house": 6.412, "autarky": 0.6613, "…": "…" },
              "house": 18.929, "autarky": 0.6613 },
  "completeness": { "slots": 96, "complete": 94, "price": 96 },
  "kinds": { "gen": true, "feed": true, "battery": true, "price": true },
  "missing": [] }
```

| Field | Meaning |
|---|---|
| `slots[].t` | start of the quarter hour, local time `HH:MM`; `repeat` only for the second hour in October |
| `slots[].grid`, `gen`, `feed`, `charged`, `discharged` | kWh in the quarter hour (sum of the meters of the kind); `null` = missing |
| `slots[].house` | house consumption from the flow; `null` in a gap |
| `slots[].price` | wholesale price of the quarter hour in ct/kWh (SMARD, DE-LU); `null` without a price |
| `slots[].flow` | flow of the quarter hour as in [Explainers](#explainers-energy-flow-and-timeline-v340-additive), amounts in kWh with 4 decimals; `null` in a gap |
| `slots[].n` | typical day only: number of quarter hours in the average |
| `totals` | amounts over the complete quarter hours and the flow **from these amounts** — calculated like a month, so grid charging stays grid power even if the battery only discharges in the evening; `house`, `autarky` from it |
| `completeness` | number of quarter hours, complete ones and ones with a price |
| `kinds` | which kinds the household has (for the nodes of the picture) |
| `missing[]` | `{kind, utility, meter_id, name}`: meters that should deliver values on that day but have no quarter-hour series; `meter_id: null` = missing half of the PV |
| `days` | typical day only: days of the month with at least one complete quarter hour |

Power in kW is `kWh × 60 / step_minutes` (× 4 at 15 minutes).

**`GET /api/energy-flow/days`**: `available` (bool), `days[]` (days with at
least one quarter hour of grid import, ascending, without today and later),
`complete_days[]` (those without a gap), `months[]`, `default_day` (last
complete day, otherwise the last with data) and `default_month` (latest month)
— `null` without data.

Errors: `400` with `errors.energyFlow.dateInvalid` or
`errors.energyFlow.monthInvalid` if `date` is not a calendar day or `month` not
a month, or the year lies outside 2000–2100.

### `GET /api/utility/{u}/meters/{id}/bill-check?from=…&to=…` *(F1012, v2.5.0; all utilities since v3.1.0)*

Recalculates the supplier bill: one section per boundary within the range.
`to` is exclusive, `to_inclusive` the last calendar day of the section;
`from < to` in ISO form, otherwise 400 `errors.billCheck.invalidRange`.

**Since v3.1.0 (package H5)** for **every utility with meter readings and a
contract**: gas, electricity, water, district heating (`supports_bill_check` in
`GET /api/utilities`). Not heating oil, pellets, PV feed-in, PV generation and
heat — there `400` with the new code `errors.billCheck.unsupportedUtility`. Up
to v3.0 the error was `errors.billCheck.gasOnly`; the key stays in the catalogue
but is no longer sent (**deprecated**). Unknown meter → `404`.

Section boundaries:

- **Gas:** start, end, every reading, every change of calorific value or
  volume correction factor and *(v3.12.0)* every effective date of the
  contracts as for electricity (`reason` `price`, on the same day as a factor
  change `factor+price`). Up to v3.11 a section with a price change stayed one
  row with the old price.
- **Electricity, water, district heating:** start, end, every reading and every
  effective date of the contracts (start, day after the end, working, base,
  capacity and metering prices, advances; for water *(v3.12.0)* also the prices
  of drinking, waste and rain water) — `reason` then `price`, with a
  reading on the same day `reading+price`. Consumption per section in `kwh`
  (water: `m3`).

The gas response (cost fields since v3.1.0, see below):

```json
{
  "from": "2025-01-01", "to": "2026-01-01",
  "rows": [
    { "from": "2025-01-01", "to": "2025-03-10", "to_inclusive": "2025-03-09",
      "days": 68, "reason": "start",
      "m3": 412.3, "zustandszahl": 0.96, "brennwert": 11.65, "kwh_per_m3": 11.184,
      "kwh": 4611.2 },
    { "from": "2025-03-10", "to": "2025-10-01", "to_inclusive": "2025-09-30",
      "days": 205, "reason": "reading", "m3": 301.0, "…": "…" },
    { "from": "2025-10-01", "to": "2025-11-04", "to_inclusive": "2025-11-03",
      "days": 34, "reason": "factor", "…": "…" },
    { "from": "2025-11-04", "to": "2026-01-01", "to_inclusive": "2025-12-31",
      "days": 58, "reason": "reading", "m3": null, "kwh": null, "…": "…" }
  ],
  "totals": { "days": 365, "m3": 812.4, "kwh": 9034.7, "gaps": 1 }
}
```

`reason` ∈ `start`, `end`, `reading`, `reading_estimated`, `factor`, since
v3.1.0 `price` — combinations joined with `+` (`reading+factor`). **Since v2.5.2** every row
carries `counter_from`/`counter_to` (meter reading at the start/end of the
section) with `counter_from_kind`/`counter_to_kind` ∈ `reading` (real
reading), `reading_estimated` (recorded as estimated), `interpolated`
(substitute value: no reading on that day, interpolated day-exact) or
`null` (no enclosing interval). Across a meter swap the substitute value is
`null` with `kind = interpolated`. `m3`/`kwh` are `null` when
no reading interval encloses the section (before the first, after the last
reading) or the reading falls within the reading interval; `totals.gaps`
counts those sections, they are missing from the sums. *(v3.12.0)* A row
without a quantity carries `gap_reason`: `no_reading` (no enclosing interval)
or `decrease` (both ends read, the reading falls: meter swap or rollover not
recorded?); `totals.decreases` counts the decreases, and `warnings` names them
as the consumption view does (`type: decrease`). `m3` per section is the linear interpolation of the enclosing
interval — the supplier estimates at the very same places. *(v3.15.0, F1045, changed values)* For heating gas (and a contract
with `quantity_split: degree_days`) a section that is only part of its reading interval is split by modified degree
days, and so is the calculated reading (`interpolated`); the row then carries `split: "degree_days"` (additive). If
temperatures are missing for the interval, it splits by days and carries `split: "days"`,
`split_reason: "no_temperatures"`. Without a split both fields are missing. The sum of a whole reading interval stays
([basics](../verstehen/00-overview.md#split-at-a-price-change-since-v3150)). In `GET …/bills/{id}/check` the reason
`price_change_inside` keeps its name; the AI interface (`check_bill`) lists the split sections as `quantity_split`
(`from`, `until`, `method`, `reason`).

**Costs *(v3.1.0, additive)*.** Every row also carries the section’s costs,
calculated with the same building blocks as the monthly rows and the balance
(contract sections, price on the day, fixed costs per month by calendar days;
shadow contracts do not count):

| Field | Meaning |
|---|---|
| `ct_per_kwh` | working price of the section (ct per kWh; not for water). Since v3.12.0 every section has exactly one, gas included |
| `energy_cost` | consumption cost: quantity × working price (`kwh × ct_per_kwh / 100`); `null` if a price is missing |
| `fixed_cost` | fixed costs: base price, for district heating plus capacity and metering charges ([Contracts](#contracts-district-heating-fixed-costs-warnings-v310-additive)) |
| `fixed_days` | days over which the fixed costs run |
| `contract_id` | the section’s contract |
| `tw_m3`, `tw_cost`, `sw_m3`, `sw_cost`, `nw_cost` | water only: drinking water (working and base price), wastewater and rainwater. The wastewater volume follows the contract’s basis: drinking water, a meter of its own (`separater_zaehler`) or drinking water minus the deduction meters (`trinkwasser_minus_abzug`) — their volume in the same section, day-exact *(since v3.6.0; up to v3.5 only with the drinking-water basis, otherwise `null`)*. `energy_cost` = drinking water + wastewater per m³, `fixed_cost` = base price + rainwater |

`totals` additively: `energy_cost`, `fixed_cost`, `bonus` (bonuses credited in
the period), `total` (= `energy_cost + fixed_cost − bonus`) and `price_missing`
(`true` if a price is missing for part of it). Plus `utility` at the top level.
*(v3.13.0)* `totals.fixed_cost` is the standing charge over all days, rounded
once (as the balance card calculates it), not the sum of the `fixed_cost` rounded
per section; `energy_cost` stays the sum of the sections. For water with a
deduction meter or its own wastewater meter, the monthly rows too count that
meter's volume only on the days the main meter has measured.

```json
{ "from": "2025-01-01", "to": "2026-01-01", "utility": "strom",
  "rows": [
    { "from": "2025-01-01", "to": "2025-04-01", "to_inclusive": "2025-03-31",
      "days": 90, "reason": "start", "kwh": 812.4,
      "counter_from": 40211.0, "counter_from_kind": "reading",
      "counter_to": 41023.4, "counter_to_kind": "interpolated",
      "ct_per_kwh": 29.8, "energy_cost": 242.1, "fixed_days": 90,
      "fixed_cost": 37.5, "contract_id": "c_strom_003" },
    { "from": "2025-04-01", "to": "2026-01-01", "to_inclusive": "2025-12-31",
      "days": 275, "reason": "price", "kwh": 2190.6, "…": "…" } ],
  "totals": { "days": 365, "kwh": 3003.0, "gaps": 0,
              "energy_cost": 901.47, "fixed_cost": 150.0, "bonus": 0.0,
              "total": 1051.47, "price_missing": false },
  "warnings": [] }
```

The supplier bill’s own figures are kept in the pot `<utility>/bills.json`;
`GET …/bills/{id}/check` provides the comparison
([Supplier bills](#supplier-bills-v310)).

### Billing periods *(v3.6.0)*

`GET /api/utility/{u}/meters/{id}/billing-periods` (also
`…/meter-groups/{id}/…` and `/api/utility/{u}/billing-periods` for the whole
utility) — F1030, GitHub #33. Only utilities with bill check, otherwise `400`
`errors.billCheck.unsupportedUtility`. The single source for the utility page,
the overview and the analysis in billing years, the appendix “Billing years”
and `monthly.csv?period=billing` (`BillingPeriodService`).

Periods, ascending: first the recorded **supplier bills** (`period_from` to
`period_to`, also shorter or longer than a year; if a bill overlaps an earlier
one, the earlier one wins). Before, between and after them the **settlement
date** of the utility (`billing_cycle_anchor_<utility>`, 29 Feb acts as
28 Feb): a gap is split at the settlement dates, the current period starts the
day after the last bill and ends the day before the next settlement date. The
first period starts with the first reading; there is none before that.
*(v3.14.0)* An analysis break does not move the start: it separates analysis
and heating model (`pre_baseline` on the monthly rows), not the money. The
billing years before it remain, the running one is calculated like the balance
card from the settlement date. Up to v3.13 the first period started at the
break, and the years before were missing. *(v3.6.0, addendum)* A **change of supplier**
without a recorded bill splits a settlement-date period: it ends on the last
day with the old supplier, and the next one starts with the follow-up
contract. A change means: a follow-up contract of another supplier (provider,
otherwise tariff name, ignoring case) or of the same one only after a gap,
when the old one does not renew (`auto_renews: false`) — the same rule by
which “Bill expected” expects a final bill. A gap without a contract is a
partial period of its own; a contract that renews runs until the day before
the follow-up contract. With several meters (whole utility, group) the changes
of all meters cut, like their bills. Each period (and `…/bills/{id}/check`)
counts the advance payment of a month with two contracts per contract by its
days. *(v3.7.0)* The settlement date is the **first day** of a period. **No
short remainders:** a piece under 14 days between the settlement date and a
change of supplier (settlement date 31-08, contracts from 1 September) joins
the neighbouring period across the settlement date, never across a change or a
bill; if today lies in the remainder, the current period runs to the
settlement date after next. The totals stay the same. *(v3.9.0)* A supply that
begins and ends at a change of supplier and lasts at most 400 days is one period
up to the end of the contract (`ends_at_switch: true`); the settlement date does
not split it.

| Field | Meaning |
|---|---|
| `anchor` | settlement date of the utility (MM-DD) |
| `suggested_anchor` | the day after the end of the last bill (MM-DD) if it differs from the settlement date; without a bill *(v3.7.0)* the start of the follow-up contract at the latest change of supplier, otherwise the day on which at least two contracts begin; otherwise `null` |
| `suggested_anchor_source` | *(v3.7.0, additive)* `bill`, `contracts` or `null` — where the suggestion comes from |
| `data_from`, `measured_until` | first and last reading; *(v3.13.0)* `measured_until` is the last **real** reading (a reading entered as estimated does not count), for a meter group the **earliest** last reading of its members: the same rule as `measured_until` of the balance card. <!-- doc-claim: billing-group-period-member --> *(v3.14.0)* **Exception:** a member with consumption per period does not count here, because the billing year works with readings only. The balance card of the group also takes its end (the day after its last period). The utility total stays at the latest real reading of its meters |
| `unit_key` | `kwh` or `m3` (water) |
| `periods[].from`, `until` | period, `until` inclusive |
| `periods[].source`, `bill_id` | `bill` (with the bill’s ID) or `anchor` |
| `periods[].complete`, `running` | whole, closed period with data from its start, or still running; a period up to a change of supplier or from a follow-up contract counts as whole |
| `periods[].ends_at_switch` | *(v3.6.0, additive)* `true` if the period ends on the last day with the old supplier (change of supplier) |
| `periods[].label` | “2025” (calendar year) or “2025/26” for a whole year, otherwise `null` (the app then shows the dates) |
| `periods[].as_of`, `days` | calculated up to the last reading in the period (`measured_until`; the reading belongs to the next day, `as_of` is the day before); days up to then. If the reading lies on the last day of the period or *(v3.13.0)* on the last day of a contract (final reading, the contract ends without renewal), it is the closing reading and `as_of` is that day, as with an entered final bill. *(v3.13.0)* If the last contract in the period ends before the last reading (no successor, no renewal, for example a handover days after moving out), `as_of` ends on its last day: days and quantity as on the balance card and the final bill; no contract bills the days after |
| Sum of the utility (`GET /api/utility/{u}/billing-periods`) | *(v3.13.0)* the sum of its targets: meters billed by a group contract as their group, every other meter on its own. Each target counts up to its own limit as in its own billing year (a group up to the earliest last reading of its members, a meter up to its last real reading, the last contract up to its last day); a meter without readings counts nothing. `as_of` and `days` of the utility reach the latest target. Up to v3.12 the utility counted all meters up to the latest reading: the standing charge and advance payments of a group ran past the earliest reading, and next to an empty main meter the quantity after the contract end was counted |
| `periods[].contract_end` | *(v3.13.0, additive, only when true)* `as_of` is the last day of the last contract; a reading on that day is the closing reading (AI `reading_on`) |
| `periods[].member_as_of` | *(v3.13.0, additive, only on the sum of the utility)* per meter the last day its target counts (`null`: nothing counted). The AI derives the basis of the row from it: if a target ends before its next reading (spread at the contract end), the row is distributed, even if the period ends at a reading of the latest target |
| `periods[].kwh` or `m3` (gas both), `energy_cost`, `fixed_cost`, `bonus`, `cost` | as `bill-check` (`cost` = `total`, net of the bonus) |
| `periods[].bonus_items` | *(v3.7.0, additive)* the period’s bonuses one by one (`credit_date`, `amount_eur`, `type`, `label`; like `totals.bonus_items` of `bill-check`) |
| `periods[].advances` | advance payments pro rata per day from the monthly series, as `…/bills/{id}/check`. *(v3.14.0)* months of the span without a monthly row count from the plan, over the same days as standing charge and quantity (up to `as_of`), for example before the first reading in a bill that starts earlier, or in the sum of the utility for a meter read later than the others; up to 3.13 they were missing. “Check a bill” counts the whole period of the bill, the billing year only up to `as_of`: if it ends before the end of the bill, the two differ. Installments with a rhythm and *(v3.13.0)* with “full payment on the due day” every payment in full in the period of its day. *(v3.13.0)* If a contract covers a month only in part (`contract_from`, `contract_until` of the monthly row), its advance payment counts by its days, not once more by the calendar month |
| `periods[].special` | special payments dated within the period: `extra_advances`, `refunds`, `surcharges` |
| `periods[].co2_kg`, `periods[].months[].co2_kg` | CO₂ from the month rows. *(v3.15.0)* If all days of a row lie in the period, its CO₂ counts in full, otherwise by the share of its quantity in the period (CO₂ = quantity × factor). Up to v3.14 the period split the CO₂ of a row once more by the days of the calendar month: in the first and last month of the readings part of it was missing (first reading on 17.03.: 25.0 instead of 51.6 kg), and a month split at the settlement date followed the days instead of the quantity. *(v3.15.1)* If the contract splits a month by degree days (`billed_by`), it is the measured quantity of this split × the factor of the row, the same quantity as `kwh` of the period; up to v3.15.0 the CO₂ counted by days there |
| `periods[].balance` | `cost − advances − extra_advances`; positive = additional payment. Refunds and additional payments settle an earlier bill and do not count |
| `periods[].invoice` | only for `bill`: `amount_eur`, `advances_paid_eur`, `result_eur`, `energy_kwh` or `volume_m3` of the bill |
| `periods[].months[]` | only with `?months=1`: calendar months, the first and last as partial months (`ym`, `from`, `until`, `days`, quantity, `cost`, `kwh_cost`, `base_price_eur`, `bonus_eur`, `advance_eur`, `co2_kg`) |
| `periods[].months[].heat_adjusted` | *(v3.15.0, additive, GitHub #92)* only for utilities that depend on the weather (gas, district heating), otherwise the field is absent as on `monthly[]`: weather-adjusted from the same month rows as `…/consumption`. Per meter the measured quantity of the month in the period (with the remainder billing the measurement) plus the adjustment of its month row (`heat_adjusted` − monthly value), in full if the period month contains all days of the row, otherwise by its days. If the settlement date splits a month, both parts together give the adjusted month. `null` if a row has no adjusted value (before a baseline date, without temperatures). No field on the period itself and without `?months=1` ([calculation](../verstehen/00-overview.md#fields-per-month)) |
| `periods[].assumed` | *(v3.11.0, additive, GitHub #54)* parts of the period that a contract only bills by being continued beyond its end, while another contract of the same target claims them by its entry (`coverage.claimed_by`, [contracts](#contracts-phase-values_on-v340-additive)): `[{contract_id, name, from, until, claimed_by, claimed_name, claimed_until}]`, `from`/`until` inclusive and within the period, `name` “supplier · tariff”, `claimed_until` the entered end of the other one. Empty if nothing is assumed; the calculation stays the same |
| `periods[].no_contract` | *(v3.12.0, additive)* `true` if no contract bills in the period: a 0 is then not a settled balance. The AI interface gives no amount and no sentence there |
| `periods[].advance_vs_cost` | *(v3.11.0, additive)* `{factor}` (one decimal) if in a closed period (complete, past, with prices, costs above 0) the advance payments are at least `ContractService::ADVANCE_COST_FACTOR` (2) times the costs, otherwise `null` — data plausibility, not a legal finding |
| `periods[].prev_same_span` | *(v3.10.0, additive, GitHub #36)* only on the latest period with data: the comparison for the trend arrow in billing years (`from`, `until` inclusive, `days`, quantity as above, `cost`, `bonus`, `price_missing`, `whole`, `basis`). `basis: "period"`: the same span of the period before, the same number of days from its start; `whole: true` if the period is calculated to its end, then the whole period before. If the period before gives no fair comparison (it is missing, only part of one, starts more than 31 days away from “one year earlier”, for example after a change of supplier in the middle of the year, or is shorter than the span), `basis: "calendar"` applies: the same calendar days a year earlier, regardless of periods and supplier; a 29 February becomes 28 February there. `null` under 14 days or if the data only start after the first of these calendar days. The overview shows the trend arrow in billing years from it |

Sub-meters do not count for the whole utility (they are inside the parent
meter); a group is the sum of its members; fixed costs and advance payments of
a group contract are carried by the first member.

`monthly.csv?period=billing` (also with `format=local`): columns from, to,
basis, days, consumption, cost, advance payments, extra advance payments,
balance, complete; *(v3.7.0, added at the end)* bonus and cost without bonus
(the number of the “Costs” tile and of the annual report) — “cost” stays net
of the bonus; file name `…-abrechnungsjahre-…` (format 1) or
`…-billing-years-…` (local, English). The monthly overview in the “local”
format has *(v3.7.0)* the month’s bonus as its last column; the monthly
overview in format 1 keeps its columns. A value of `period` other than
`calendar` or `billing` is `400` `errors.export.periodInvalid`.

### Supplier bills *(v3.1.0)*

The supplier’s bill with its own figures — basis for comparing with your own
calculation, for booking the result and for the CO₂ details (package H5,
B3/UI-35). For the same utilities as the bill check, otherwise `400`
`errors.billCheck.unsupportedUtility`. Stability class B. Step by step:
[Annual bill](../anleitungen/jahresabrechnung.md#7-on-the-bill-enter-compare-book).

Pot `<utility>/bills.json` (schema 1.7.0, part of the backup), one entry
(example values):

```json
{ "id": "b_3f9c0a1d2e4b", "meter_id": "m_gas_main", "contract_id": null,
  "kind": "annual", "period_from": "2025-01-01", "period_to": "2025-12-31",
  "issued_on": "2026-02-10",
  "invoice": { "energy_kwh": 16437, "amount_eur": 1667.5, "advances_paid_eur": 1800,
               "result_eur": -132.5 },
  "items": [ { "label": "Metering", "amount_eur": 12.5, "kind": "other" } ],
  "co2": { "emissions_kg": 2981.5, "cost_eur": 163.98 },
  "attachment_ids": [ "att_0b1c2d3e4f5a6b7c" ],
  "special_payment_id": null, "note": "",
  "created_at": "2026-02-14T18:20:05+01:00" }
```

| Field | Meaning |
|---|---|
| `meter_id` | meter; without it, the utility’s default meter. Unknown → `404` `errors.common.meterNotFound` |
| `contract_id` | optional: the contract `book` books into; without it, the contract that applied at the end of the period |
| `kind` | `annual` (annual bill, default), `final` (final bill), `interim` (interim bill) |
| `period_from`, `period_to` | billed period, **both inclusive**; not a date or start after end → `400` `errors.bill.periodInvalid` |
| `issued_on` | bill date (optional) — date of the booking and start of the CO₂ deadline (the day the supplier billed) |
| `invoice` | `energy_kwh` (for water `volume_m3`), `amount_eur` (bill amount incl. VAT), `advances_paid_eur`, `result_eur` (**positive = additional payment**, negative = credit; without it `amount_eur − advances_paid_eur`), `net` (optional, only stored). Every value optional; not a number or out of range → `400` `errors.bill.amountInvalid` |
| `items` | other items `{label, amount_eur, kind}` with `kind` ∈ `levy`, `fee`, `credit`, `other` (default), *(v3.11.0)* `metering` (metering charge); description at most 120 characters. *(v3.11.0, optional)* per item `basis` (`net`/`gross`, as printed) and `vat_pct` (0–30); invalid → `400` `errors.bill.valueInvalid`. The app does not recalculate them |
| `received_on`, `reading_estimated`, `notice` | *(v3.11.0, optional)* when the bill arrived, estimated ends `{start, end}`, fee assessment (water only) — [New fields](#new-fields-v3110-additive) |
| `co2` | optional, meaningful for gas: `{emissions_kg, cost_eur?, stated_factor?}` — emissions and CO₂ amount as on the bill, the amount **including VAT**, as the bill states it (CO2KostAufG § 3(3); read as net up to v3.1), stated factor in kg/kWh. Take precedence over the standard factor for the [CO₂ price](#co₂-price-and-sharing-v310) |
| `factors` | *(v3.7.0, optional, gas)* correction factor and calorific value as on the bill per section `[{from, to?, zustandszahl, brennwert}]` (correction factor 0.5–1.5, calorific value 5–20 kWh/m³), e.g. from the inbox; the comparison holds them against the [gas conversion](einstellungen.md). Without them the field is missing |
| `quantity_parts` | *(v3.15.0, optional; gas, electricity, district heating, water)* **Partial quantities on the bill**: if the bill shows the consumption in several “unit price” lines with their own period (for example before and after a price change), one entry per line `{from, to, kwh, ct_per_kwh?, amount_eur?, basis?, vat_pct?}` as printed: `from`/`to` inclusive and within the period of the bill, `kwh` 0 to 10⁸ (required), price in ct/kWh, amount 0 to 10⁷ €, `basis` `net`/`gross` and `vat_pct` 0–30 as for the items (without `basis` the price counts as gross). Stored sorted by `from`; empty removes them (`null`). **Water** per section: `{section, from, to, m3, ct_per_m3?, amount_eur?, basis?, vat_pct?}` with `section` `trinkwasser` or `schmutzwasser` (drinking water or waste water, required; not rainwater, which is charged by area), `m3` 0 to 10⁷ (required), price in ct per m³ as in the water contract; sorted by section and `from`. No date, start after end or outside the period → `400` `errors.bill.periodInvalid`; invalid quantity, price or amount → `errors.bill.amountInvalid`; not a list → `errors.common.listExpected`; missing or unknown section, an invalid `basis`/`vat_pct` → `errors.bill.valueInvalid`. Without them the field is missing |
| `attachment_ids` | receipts (`kind: bill_pdf`, otherwise `other`); a receipt removed from the list is released, the receipt’s `ref.type` is `bill` |
| `special_payment_id` | set once the result is booked |
| `note`, `created_at` | note (at most 2000 characters), time of creation |

`GET …/bills` returns the bills by `period_to` descending, `?meter_id=` only
those of one meter. `POST` answers `201` with the bill, `PATCH` changes only
the fields sent, `DELETE` answers `{deleted: true}`. Unknown ID → `404`
`errors.bill.notFound`. A meter with bills cannot be deleted
(`errors.meter.hasBills`).

**Comparison — `GET …/bills/{id}/check`.** Recalculates the bill’s period with
the bill check (`period_to` inclusive) and sets both side by side:

```json
{ "bill_id": "b_3f9c0a1d2e4b", "utility": "gas", "meter_id": "m_gas_main", "group_id": null,
  "period_from": "2025-01-01", "period_to": "2025-12-31",
  "ours": { "kwh": 16437.2, "energy_cost": 1512.22, "fixed_cost": 142.8, "bonus": 0.0,
            "items_total": 12.5, "total": 1667.52, "advances": 1800.0 },
  "invoice": { "energy_kwh": 16437, "amount_eur": 1667.5, "advances_paid_eur": 1800, "result_eur": -132.5 },
  "delta": { "kwh": -0.2, "kwh_pct": 0.0, "eur": -0.02, "eur_pct": 0.0 },
  "verdict": "ok",
  "reasons": [ "factor_change_inside", "items_not_modelled" ],
  "rows": [ "… as bill-check …" ] }
```

| Field | Meaning |
|---|---|
| `group_id` | ID of the meter group when a group contract touches the period: then the app recalculates the whole group (peak and off-peak on one bill), even if the bill is recorded on one member; otherwise `null` |
| `ours` | recalculated: quantity (`kwh` or `m3`), `energy_cost`, `fixed_cost`, `bonus`, `items_total` (sum of the other items), `total` = consumption cost + fixed costs − bonus + other items, `advances` (advances in the period per payment plan, pro rata by days; `null` without advances; *(v3.14.0)* from the start of the period like `fixed_cost`, also before the first and after the last reading; an advance payment after the end of the period does not count, even if the bill names it before its date, and is no reason in `reasons`) |
| `delta` | bill − recalculated: quantity absolute and in % (`kwh_pct` or `m3_pct`), amount in € and % |
| `verdict` | `ok` if the quantity differs by at most 1 % and the amount by at most 1 % **or** 2 €; *(v3.7.0)* `no_prices` if the quantity matches (or is missing) but the contract lacks a price (or there is no contract) for part of the period, so the amount cannot be recalculated; otherwise `check` (a differing quantity stays `check`). `null` if the bill states neither quantity nor amount |
| `reasons` | possible reasons: `estimated_reading_at_boundary` (estimated or interpolated reading at an edge of the period; *since v3.7.0* only there, and a reading on the last day or on the day before the first counts as a boundary reading, as on the bill), `price_change_inside`, `factor_change_inside` (gas: the gas conversion changes within the period, the bill does not state its values), *(v3.7.0)* `factor_mismatch` (calorific value or correction factor on the bill differ from the gas conversion), `items_not_modelled` (other items taken over, not recalculated), `price_missing`, `gaps` (sections without readings; not the single day after a boundary reading on the last day), *(v3.12.0)* `decrease` (the meter reading falls within the period; those sections do not count as `gaps`); *(v3.15.0)* `quantity_parts` (the partial quantities on the bill carry the unit price cost; `price_change_inside` is then dropped), `parts_incomplete` (the partial quantities do not cover the period, the calculation runs without them), `parts_section_missing` (water: partial quantities are missing for a section the contract charges in the period; the calculation runs without them), `part_price_differs` and `part_amount_differs` (in one part the price differs from the contract, or quantity × price does not give the amount: a reason only, the verdict follows the total, 1 % or 2 €) |
| `boundaries` | *(v3.7.0)* kind of reading at the edges `{start, end}`: `reading` (reading on the first day or on the day after the last), `reading_adjacent` (on the day before or on the last day), `reading_estimated`, `interpolated` or `null` (no reading before or after); for a group the weakest member |
| `price_missing_at` | *(v3.7.0)* where the price is missing: `[{from, to, contract_id, provider?, meter_id?}]`, `to` inclusive, `contract_id` `null` without a contract — with every verdict, so also with `check` when the quantity differs (the page then shows the same notice with the jump to the contracts) |
| `factor_mismatches` | *(v3.7.0, gas)* per day with differing values `{from, invoice: {zustandszahl, brennwert, kwh_per_m3}, list: {…}}`; empty when the gas conversion knows the change as the bill does |
| `rows` | the sections of the bill check — the classification above does not change them. *(v3.9.0)* If the last reading lies on the last day, it is the closing reading: the one day after it has the quantity 0 and is no gap any more (also in `bill-check` and in the billing year) |
| `ours.quantity_until` | *(v3.9.0, additive)* if the bill carries `end_reading_on` (your reported reading, which the supplier dates to the end of the period), quantity and working price count up to that day, fixed costs over the whole period |
| `quantity_parts` | *(v3.15.0, additive, only for a bill with partial quantities)* “Check a bill” per partial quantity: `{covers, used, sum_kwh, invoice_kwh, ours_kwh, parts[]}`. `covers`: the parts cover the period without gaps and without overlap. `used`: then (and if every part has a price in the contract) `ours.energy_cost` uses the quantities on the bill and the prices of the contract, and the own split from the readings stands next to it as `ours.energy_cost_estimate`; `ours.kwh` stays your measurement over the whole period (with `end_reading_on` up to that day). If the bill states no total quantity, `delta` compares with `sum_kwh`. Per part `{from, to, days, kwh, ct_per_kwh, amount_eur, basis, vat_pct}` as printed, `gross_ct`/`gross_amount_eur` (net turned into gross only with a rate, otherwise `null`), `contract_ct` (unit price of the contract; if it changes within the part, the average of the own sections and `contract_ct_mixed: true`; *(v3.15.1, #154)* without a quantity of your own in the part the price from the contract if it is the same on all days, otherwise `null`), `ours_amount_eur` (= `kwh` × `contract_ct`), `estimate_kwh` (what your readings suggest over the days of the part, the same split as balance and billing year; *(v3.15.1)* `null` without a quantity of your own), `price_ok` (gross at most 0.01 ct/kWh away from the contract; `null` without a comparison), `amount_ok` (quantity × price = amount in the basis of the line, to 2 cents plus 0.005 ct per kWh). **Water** per section: `{covers, used, missing_sections, sum_m3, invoice_m3, ours_m3, parts[]}`, per part `section`, `m3`, `ct_per_m3`, `estimate_m3` instead of the fields in kWh, `contract_ct` is the unit price of the section in ct per m³ (per section the price of its first day; if it changes within the part, the average by quantity). `used` only once every section the contract charges in the period has parts (otherwise `missing_sections`) and every section covers the period without gaps; `sum_m3` is the sum of the drinking water parts and stands in for a missing quantity on the bill; `estimate_m3` for waste water follows its basis in the contract. The amount check allows 2 cents plus 0.5 ct per m³ (half a step of a price printed in € per m³ with two decimals) |
| `ours.energy_cost_estimate` | *(v3.15.0, additive)* only with `quantity_parts.used`: the unit price cost by the own split from the readings (without partial quantities this would be `energy_cost`) |

**Book — `POST …/bills/{id}/book`.** Adds the result (`invoice.result_eur`) as
a special payment (F1003) in the contract: positive as `nachzahlung_ohne`,
negative as `rueckzahlung_ohne` — **not affecting the advance** —, amount
without sign, date = `issued_on`, otherwise the day after `period_to`, note
“Annual bill {from} – {to}” in the language of the request. Contract:
`contract_id`, otherwise *(since v3.7.0)* the contract that applies on
`period_to` (a renewing one too) if it bills more than half of the days;
otherwise the one that bills more than half (e.g. the old contract of a final
bill that runs one day past its end); otherwise the one on `period_to` — in
each case including a group contract of the group the meter belongs to
(without shadow contracts). Up to v3.6 the app took the meter’s newest contract
when none applied on `period_to`, even if it did not touch the period at all.
Response: the bill with
`special_payment_id` and `contract_id`. **Once per bill** — if it is already
booked, another call changes nothing and returns the bill unchanged. Without a
result (missing or 0) → `400` `errors.bill.noResult`, without a contract →
`400` `errors.bill.noContract` (the message names the period). Deleting the bill keeps the booked special
payment in the contract.

*(v3.5.0, [#34](https://github.com/Bingerminger/energietracker/issues/34))*
For the water contract too: up to v3.4 the call answered there with
`special_payment_id`, but the contract silently dropped the special payment.
Such a “booked” bill is now returned with `special_payment_id: null` as long as
its contract has no `special_payments` field at all — it can then be booked. If
a contract does not take the special payment, `book` answers `500` instead of
“booked”.

### Feed-in payouts *(v3.13.0)*

What the grid operator has transferred for the feed-in. Pot
`feed_in_payouts.json` (in the backup, key `feed_in_payouts`; the file is
created with the first payout, no schema step), one entry:

```json
{ "id": "fip_0123456789ab", "meter_id": "m_pv_einspeisung_main", "date": "2026-03-31",
  "amount": 120.00, "period_from": "2025-07-01", "period_until": "2026-06-30",
  "note": "half-year advance", "source": "manual", "created_at": "2026-03-31T18:02:11+02:00" }
```

| Field | Meaning |
|---|---|
| `meter_id` | a PV feed-in meter (otherwise `400`, `errors.feedInPayout.meterInvalid`) |
| `date` | credit date, `YYYY-MM-DD` |
| `amount` | amount in the installation’s currency, not zero, at most 1,000,000 (a repayment negative) |
| `period_from`, `period_until` | optional, both or neither: the period the payout settles, `period_until` inclusive |
| `note` | optional, at most 500 characters |
| `source` | `manual` (default) or `inbox` |

**Assignment to the billing year.** With a period, the payout counts pro rata
by the days that fall into the billing year (the annual settlement for 2025,
transferred in February 2026, counts for 2025); without a period on the credit
date. Only what has been credited up to today counts.

**Balance card.** `contract-status` of the feed-in additionally carries
`payouts` on the current row:

```json
"payouts": { "from": "2026-01-01", "until": "2026-12-31", "received": 159.51, "count": 2,
             "open": 1.20, "open_at_settle": 282.44 }
```

`received` = received in the billing year, `open` = `current_balance` −
`received` (to date), `open_at_settle` = `projected_end_balance` − `received`.
Sign as the feed-in balance: positive = the grid operator still owes, negative
= more paid out than expected. `current_balance`, `projected_end_balance` and
`verdict` stay the claim without payouts. Without a recorded payout `received`
is 0 and the card shows the claim as before.

*(v3.15.0, #128)* **With an advance plan** (`feed_in_plan`), `current_balance`
and `projected_end_balance` already are remuneration minus advances. In the
months of the plan, the plan counts: a payout with a period counts only with its
days outside it; one without a period counts as the advance for the previous
month (section 26 (1) EEG: by the 15th for the previous month) and counts only
if the plan does not apply on the first of that month (it still falls into the
billing year of its credit date). The others
stay in the list and are counted in `payouts.in_plan` (additive, only when
above 0), so an advance already recorded as a payout does not count twice.
`payouts.paid_to_date` (additive, only with a plan) is “Already paid out” of the
card: `advance_paid` plus `received`; `/api/summary` passes it on as
`contract.payouts_paid_to_date`, the AI as `payouts_paid_to_date`. An advance is
paid from its pay day: the one for month M on the 15th of month M + 1 (section
26 (1) EEG, country core `FEED_IN_ADVANCE_PAY_DAY`), a row with its own dates or
rhythm on its date. Until then it counts in `advance_remaining` and in the
outlook to the settlement. Without the weather model the remuneration only runs
up to the last reading; if that is before today, the row carries the additive
`feed_in_window`: `until` (day of the reading), up to which `current_balance`,
`advance_paid` and `payouts.open` count, and `advance_paid_today` (the advances
paid up to today; `paid_to_date` counts these).

**Rights and history.** Admins and members may record, change and delete (as
with bills), a key with scope `read` may not. Every recorded payout appears in
the history (`activity`, kind `feed_in_payout`); deleting strikes its entry
through. `DELETE` answers with the deleted entry so the interface can re-create
it on “Undo”.

### CO₂ price and sharing *(v3.1.0)*

Package H4. Both routes calculate only in countries with a CO₂ scheme
(`Countries::co2Scheme`, today only Germany: `behg`) and otherwise answer with
`supported: false` and a note in `note`. `?year=` is the year (2021–2100,
default: previous year); anything else → `400` `errors.co2.yearInvalid`.
Stability class B. Background: [CO₂ price in fuel](../verstehen/16-co2-preis.md),
[Share CO₂ costs with the landlord](../anleitungen/co2-aufteilung.md).

**`GET /api/co2-costs?year=2025`** — the CO₂ price contained in the unit price
of gas, heating oil and district heating (CALC-27). **Shown, not added**:

```json
{ "supported": true, "scheme": "behg", "year": 2025,
  "rows": [
    { "utility": "gas", "kwh": 10000.0, "factor_kg_per_kwh": 0.18139,
      "emissions_kg": 1813.9, "price_eur_t": 55.0,
      "cost_eur_net": 99.76, "cost_eur_gross": 118.72, "ct_per_kwh": 1.187,
      "source": "computed", "vat": 0.19, "approx": false, "coverage_days": 365 } ],
  "total": { "emissions_kg": 1813.9, "cost_eur_net": 99.76, "cost_eur_gross": 118.72 },
  "per_m2": { "kg": 18.1, "area_m2": 100.0, "stage": 3, "landlord_share_pct": 20 },
  "price": { "eur_t": 55.0, "assumed": false },
  "vat": 0.19, "note": null }
```

| Field | Meaning |
|---|---|
| `rows[]` | one row per utility (`gas`, `heizoel`, `fernwaerme`, `waerme`) if there are emissions and a price. Meters that count in the totals are included (no sub-meters; for heat only the role `consumption`) |
| `kwh` | consumption of the calendar year. *(v3.15.1)* If the contract splits this year by degree days (`billed_by` on a month row), it is the quantity of this split, as for a part of the year and in the billing year; up to v3.15.0 the sum of the monthly values |
| `factor_kg_per_kwh` | BEHG standard factor — gas 0.18139 (per kWh gross calorific value), heating oil 0.2664 (per kWh net calorific value) —, for district heating the contract’s `co2_g_per_kwh` / 1000, for heat the factor of the energy source (`waerme_energietraeger`, gas or heating oil only); with figures from the bill emissions ÷ consumption |
| `source` | `bill` (supplier bills whose period ends in the year and carry `co2.emissions_kg` — summed, *(v3.15.1)* plus the consumption of the remaining days × factor, see `estimated_emissions_kg`), `contract` (district heating with network factor) or `computed` (consumption × standard factor). In this order; district heating without a network factor, pellets and electricity never appear |
| `price_eur_t` | applicable price of the year: setting `co2_price_eur_t_years`, otherwise the country profile (DE 2021: 25, 2022: 30, 2023: 30, 2024: 45, 2025: 55, 2026: 60, 2027: 65), otherwise the last known value (`price.assumed: true`, today from 2028). *(v3.15.0)* District heating with `heat_ets1: "yes"`: the price for heat from EU ETS 1 installations (`ets1_price.eur_t`) |
| `cost_eur_net` | emissions / 1000 × price; with bills their `co2.cost_eur` ÷ (1 + `vat`) — the bill amount includes VAT (CO2KostAufG § 3(3)). *(v3.15.0)* Bills without `co2.cost_eur` contribute emissions / 1000 × price, the others their amount (up to v3.14 the amounts of all were then dropped) |
| `cost_eur_gross` | net × (1 + `vat`); with bills their `co2.cost_eur` (since v3.2.0; up to v3.1 net × (1 + `vat`), i.e. the tax twice); mixed, the bills’ amounts plus the calculated part × (1 + `vat`) |
| `estimated_emissions_kg` | *(v3.15.0, only with `source: bill`)* emissions of the bills without `co2.cost_eur` whose amount is calculated. *(v3.15.1)* Plus the days of the year without a bill with `co2.emissions_kg`: consumption of these days × factor, per meter. Not if a bill of the meter starts before the year (it counts in full), if one with `co2.emissions_kg` that ends in another year covers these days, or if a bill belongs to none of the counted meters. In a part of the year of the tenancy, bills only count with their days in it; a start before the year is no obstacle there |
| `emission_days` | *(v3.15.1, additive, only if more than 14 days off)* for how many days `emissions_kg` stands (bills and calculated days), for example 457 with an annual bill until September and one until December. Too few days only once the year is over |
| `heat_ets1` | *(v3.15.0, district heating only)* answer `co2_heat_ets1` on the district heating contract of the year: `yes`, `no` or `unknown` (also without an answer) |
| `ets1_price` | *(v3.15.0, district heating with `yes` or `unknown`, when something is calculated)* `{eur_t, invoice_year, assumed}`: CO₂ price for heat from EU ETS 1 installations under § 3(4) no. 4 b CO2KostAufG for bills from `invoice_year` (issue date, otherwise the day after the period; without a bill the year after the consumption); `assumed`: not published yet, the last value |
| `range_eur_gross` | *(v3.15.0, district heating with `unknown`)* `[min, max]` gross between the BEHG price and the price for EU ETS 1 heat; `cost_eur_gross` stays the amount with the BEHG price |
| `ct_per_kwh` | gross per kWh in ct |
| `vat` | *(v3.2.0)* VAT rate applied to the row: per month 19 %, for `gas` and `fernwaerme` (and heat from gas or district heating) 7 % from 10/2022 to 3/2024 (§ 28(5) and (6) UStG), weighted by consumption for the year, without consumption the average of the twelve months. Gas 2023: `0.07`; heating oil always `0.19`; heat by its energy source (`waerme_energietraeger`) |
| `approx` | `true` for heat with a calculated value — the heat is counted, not the fuel |
| `coverage_days` | days of the year with consumption data |
| `total` | totals of all rows, `null` without rows |
| `per_m2` | emissions per m² of floor area (one decimal place) with `stage` (1–10) and `landlord_share_pct` per the annex to the CO2KostAufG; area from the year’s tenancy (with `wohnverhaeltnis: miete`), otherwise `wohnflaeche_m2`. `null` without rows or area. *(v3.6.0)* `area_assumed`: the area is only the default (entered nowhere) |
| `price` | `{eur_t, assumed}` |
| `vat` | standard VAT rate on the CO₂ price (`0.19`); the rate applied per row is in `rows[].vat` |

Stages (kg CO₂ per m² and year, upper limit exclusive → landlord’s share):
< 12 → 0 %, < 17 → 10 %, < 22 → 20 %, < 27 → 30 %, < 32 → 40 %, < 37 → 50 %,
< 42 → 60 %, < 47 → 70 %, < 52 → 80 %, above 95 %. For a period shorter than a
year the limits are shortened pro rata. *(v3.12.0)* With `wohnverhaeltnis: miete`
this also applies when the tenancy starts or ends during the year:
`per_m2.days` and (self-contained heating) `days` in `/api/co2-split` are the
days of the tenancy in the calendar year, otherwise the days of the year.
*(v3.13.0)* Emissions and costs count over the same days: `per_m2.kg` and, in
`/api/co2-split`, `emissions_kg`, `co2_cost_eur`, `landlord_amount_eur` take
only the consumption on the days of the tenancy in a part of the year (day by
day from readings or the tank ledger; emissions from a bill by the quantity in both
periods, without readings by days); up to v3.12 the whole year. `per_m2` then
also carries `emissions_kg`, `from`, `to` (additive). `rows` and `total` stay
the whole year.

**`GET /api/co2-split?year=2025`** — the landlord’s share of the CO₂ costs
(MKT-15). Only with `wohnverhaeltnis: miete` and a CO₂ scheme, otherwise
`{supported: false, year, note}`. An estimate, not legal advice. The app
determines the case:

- **`central`** (central heating) — a service charge statement of the tenancy
  whose period ends in the year carries `co2` ([Tenancy](#tenancy-v310)). The
  app recalculates stage, share and amount (`co2.cost_eur` × share) from
  emissions and area and compares them with the statement’s figures.
- **`self_supplied`** (self-contained heating) — otherwise, from the `gas` and
  `heizoel` rows of `/api/co2-costs`: costs **gross**, reductions from the
  tenancy (`co2_own_appliances` × 0.95; `co2_restriction` `one` × 0.5, `both`
  → 0).

```json
{ "supported": true, "year": 2025, "tenancy_id": "t_1a2b3c4d5e6f", "area_m2": 80.0,
  "case": "self_supplied", "source": "computed",
  "emissions_kg": 2176.7, "kg_per_m2": 27.2, "stage": 5, "landlord_share_pct": 40,
  "co2_cost_eur": 142.46, "landlord_amount_eur": 56.98,
  "checks": [], "reductions": [], "deadline": "2027-02-10",
  "price": { "eur_t": 55.0, "assumed": false }, "utilities": [ "gas" ] }
```

| Field | Meaning |
|---|---|
| `case` | `self_supplied`, `central` or `null` (no gas or heating-oil data and no CO₂ details; then `note`) |
| `tenancy_id`, `area_m2` | the year’s tenancy (the most recent) and its floor area (`wohnflaeche_m2`, otherwise the setting; `null` without) |
| `area_assumed` | *(v3.6.0)* `true` when the tenancy’s area is empty and the living area was never entered — the calculation still uses the default (100 m²), the interface asks you to enter it ([Assumed values](#assumed-values-assumed_keys-v360)) |
| `emissions_kg`, `kg_per_m2`, `stage`, `landlord_share_pct` | emissions, per m² (one decimal place), stage and landlord’s share |
| `co2_cost_eur`, `landlord_amount_eur` | the year’s CO₂ costs and the landlord’s amount |
| `source` | `self_supplied`: the sources of the rows from `/api/co2-costs`, joined with a comma (for instance `bill` or `bill,computed`); `central`: `statement` |
| `checks[]` | `central`: `stage`, `share`, `amount` (difference above 0.50 €), `missing_values` (emissions or area missing); `self_supplied`: `area_missing` (no stage without an area), *(v3.15.1)* `bill_days` (the bills with CO₂ information do not match the period: `emission_days` instead of `days`) |
| `estimated_emissions_kg`, `emission_days` | *(v3.15.1, additive, only `self_supplied` and only if set)* sum and largest deviation of the rows from `/api/co2-costs` |
| `reductions[]` | `own_appliances`, `restriction_one`, `restriction_both` |
| `deadline` | `self_supplied` only: deadline for the refund (§ 6(2): twelve months from the date the supplier billed) = bill date of the gas bill whose period ends in the year (`issued_on`, otherwise the day after the period) + 12 months; `null` without a recorded gas bill. *(v3.15.1)* With several bills the next one still open (on the day of the deadline it is open), otherwise the last; only bills with at least one day in the tenancy. Up to v3.15.0 always that of the last bill |
| `statement_id`, `days`, `stated` | `central` only: the statement, the days of its period and its figures `{stage, landlord_share_pct, landlord_amount_eur}` |
| `price`, `utilities` | `self_supplied` only: price as above and the utilities included (`gas`, `heizoel`) |

**`GET /api/reports/co2-split.pdf?year=2025`** — the result as a PDF: for
`self_supplied` a letter “Refund of the landlord’s share of CO₂ costs
(CO2KostAufG)”, for `central` the check result with the differences, always
with the note “An estimate … not legal advice”. File
`energietracker-co2-<year>.pdf`, `?inline=1` shows it in the browser instead of
downloading it. Language as for the PDF annual report (without `X-ET-Language`
the default language); a language without a PDF character set → `422`
`errors.report.pdfUnsupportedLanguage`.

**Settings:** `co2_price_eur_t_years`, `co2_price_scenario_eur_t`,
`co2_price_scenario_from` ([Settings](einstellungen.md#co₂-price-v310)); the
scenario is part of the [forecast](#get-apiutilityumetersidforecast-extended-in-v280).

### `GET /api/utility/{u}/meters/{id}/stock-history` *(heating oil/pellets only)*

```json
{ "success": true, "data": {
  "capacity": 3000, "capacity_unit": "L", "initial_stock": 2400,
  "days": [ { "date": "2023-01-01", "stock": 2389.4,
              "delivery": 0, "consumption": 10.6, "estimated": false }, … ],
  "anchors": [ { "date": "2023-01-01", "kind": "start", "stock": 2400 },
               { "date": "2025-09-17", "kind": "level", "stock": 1650 } ],
  "estimated_from": "2025-09-17",
  "calibration": "anchors",
  "warnings": []
}}
```

**Since v2.10.0 (tank ledger)** stock and consumption come from **one**
calculation — the same one the monthly rows, the costs and the efficiency figure
come from. `stock` is the stock at the end of the day. `anchors` lists the known
stock levels (`start` = initial stock, `full` = delivery "filled to full",
`level` = tank reading); between them the consumption is calculated, from
`estimated_from` onwards it is estimated (`estimated` per day). `calibration`
names the origin of the rate: `anchors`, `deliveries` (delivery cadence),
`first_delivery` or `none`. `warnings`: `inconsistent_level` (`from`, `to`,
`excess` — the levels do not add up, nothing is booked in between),
`stock_exhausted` (`date` — empty by calculation, checked on estimated days
only), `no_calibration` (no rate: fewer than 14 days between known levels, no
two deliveries and no single delivery after an initial stock above 0),
`flat_no_temperatures`. Up to v2.9 the curve was a
second model alongside the cost calculation. Details:
[Heating oil](../verstehen/05-heizoel.md).

**Monthly rows** of heating oil and pellets (`…/consumption`) carry, since
v2.10.0, `estimated_days` (days after the last anchor) and `working_price_ct`
(effective price per kWh from the moving average price of the tank content; up
to v2.9 `null`). `cost` is calculated at the average price of the tank content,
the initial stock at `initial_stock_price_ct` or at the price of the first
delivery (up to v2.9: €0).

### Tank: `tank_levels`, `initial_stock_price_ct`; delivery: `fill_to_full` *(v2.10.0, additive)*

- `PATCH …/meters/{id}` (heating oil/pellets only) with `tank_levels`: the
  **whole** list `[{date, level, note}]`. Strict: a real date, not in the future,
  one level per day, 0 ≤ `level` ≤ capacity (+2 %), decimal comma allowed.
  Errors → 400 `errors.meter.invalidTankLevels`, `…invalidTankLevelDate`,
  `…tankLevelFuture`, `…duplicateTankLevel`, `…tankLevelInvalid`,
  `…tankLevelAboveCapacity`.
- `initial_stock_price_ct` (ct per L or kg) on creation or via `PATCH`;
  empty/`null` removes it (the price of the first delivery then applies).
  Invalid → 400 `errors.meter.initialPriceInvalid`.
- `POST|PATCH …/deliveries` with `fill_to_full: true` (also `"true"`, `1`;
  `"false"` is false): after the delivery the tank is full. A quantity above the
  capacity (+2 %) → 400 `errors.delivery.fullAboveCapacity`.
- Electricity: `heat_source: true` on the meter marks a heat pump — it then
  counts in the efficiency figure. Since v3.1.0 equivalent to the role
  `heat_pump` ([meter roles](#meters-role-capture-v310-additive)).

All fields travel in the backup (whole records); the CSV export of the
deliveries stays unchanged.

### `GET /api/benchmarks/efficiency?year=YYYY`

Since **v1.4.0** per heat source:

```json
{ "success": true, "data": {
  "year": 2024, "wohnflaeche_m2": 100,
  "per_source": [
    { "utility": "gas", "label": "Gas", "kwh": 10685.8,
      "kwh_per_m2": 106.9, "class": "D" }
  ],
  "primary":  { "utility": "gas", "label": "Gas", "kwh": 10685.8,
                "kwh_per_m2": 106.9, "class": "D" },
  "combined": { "kwh": 10685.8, "kwh_per_m2": 106.9, "class": "D" },
  "certificate": { "area_m2": 120, "area_factor": 1.2, "kwh": 9681,
                   "kwh_per_m2": 80.7, "dhw_surcharge": 0,
                   "weather_adjusted": true, "complete": true,
                   "class": "C", "months_36": 36,
                   "rules": "geg2024", "fuel_basis": "hi", "fuel_basis_approx": [],
                   "dhw_rule": 20, "months_required": 36, "months_in_window": 36,
                   "upcoming": { "from": "2027-01-01", "rules": "gmodg2027",
                                 "kwh": 10685, "kwh_per_m2": 89, "dhw_surcharge": 0, "class": "C",
                                 "fuel_basis": "hs", "fuel_basis_approx": [], "dhw_rule": 16,
                                 "months_required": 24, "months_in_window": 24 } },
  "thresholds": { "A+": 30, "A": 50, "…": 0 },
  "scale": "geg", "scale_note": null,
  "note": null,
  "total_kwh": 10685.8, "kwh_per_m2": 106.9, "class": "D",
  "breakdown": { "gas": 10685.8 }
}}
```

`per_source` lists each heating-energy utility (gas, district heating, heating oil,
pellets, since v3.1.0 heat) **individually** — a house really mostly heats with one source; summing
several would yield a nonsensical class. `primary` = the highest-consuming source,
`combined` = the sum (only meaningful with deliberately combined heating operation,
`note` points to it). The top-level fields are backward-compatible aliases and have
reflected the **primary** source since v1.4.0. Since v3.10.0 the `strom` entry
additionally carries `grid_only: true` if the heat pump sits at the front of a
cascade with a feed-in register on Z2: efficiency then counts only its grid
electricity, the seasonal performance factor and the energy flow also the solar
power used directly.

*(v3.6.0)* `area_assumed`: `true` when `wohnflaeche_m2` is only the default
(never entered). Metric and class keep calculating with it; the overview and
the annual report say “assumed living area” and ask you to enter it.

*(v2.7.0)* `scale` names the efficiency scale of the configured country —
today only `geg` (Germany). For other countries `scale` is `null`, every
`class` field is `null`, and `scale_note` explains why; the figure
`kwh_per_m2` stays. A class under German law would mislead in France (DPE)
or Austria (HWB).

*(v2.10.0)* Each source carries `coverage_days` and `complete` (≥ 360 days);
**no class without a full year** (`class: null`, `note` explains why). Limits
are inclusive ("up to 100" = C). Electricity meters with `heat_source: true`
(since v3.1.0: role `heat_pump`) appear as source `strom`. *(v3.1.0)* Heat
(`waerme`) only counts with meters of the role `consumption`; the role
`heat_pump_output` (a heat pump's heat output) stays out, otherwise the same
heat would be counted twice next to the heating electricity. `certificate` is the certificate-style figure:
weather-adjusted (`weather_adjusted`), relative to `area_m2` = living area ×
`area_factor` (1.2; 1.35 for `gebaeudetyp` efh/rh with `beheizter_keller`),
plus `dhw_surcharge` with `warmwasser_dezentral`. `months_36` counts the months
with heating data in the three years up to the reference year (meaning
unchanged).

*(v3.5.0, additive)* The figure follows the consumption-certificate procedure
in force **on the day of calculation** (§ 82 GModG; "as if the certificate
were issued today"), for every reference year:

| Field | up to 31 Dec 2026 | from 1 Jan 2027 |
|---|---|---|
| `rules` | `geg2024` | `gmodg2027` |
| `fuel_basis` | `hi` — net calorific value, gas × 0.906 | `hs` — gross calorific value, gas × 1 |
| `dhw_rule` | 20 (surcharge per m² with decentralised hot water) | 16 |
| `months_required` | 36 | 24 (two years) |

`months_in_window` counts the months with heating data in the rule's period up
to the reference year. `fuel_basis_approx` names utilities that are not
converted to `fuel_basis` (from 2027 `heizoel` and `pellets`: the app counts
them at net calorific value, and there is no freely available factor to the
gross calorific value). `upcoming` is present until the next rule takes effect
(`from`, the same fields under the new rule), then `null`. Class limits and
`thresholds` are the same under both rules (Annex 10).
Formulas: [Fundamentals §7](../verstehen/00-overview.md#7-efficiency-class).

### Benchmark: `GET /api/benchmarks/comparison` *(v3.1.0)*

Places the annual consumption against **your own reference values** (class B,
`?year=`, default previous year). The app deliberately ships no tables from the
German electricity or heating benchmarks (Strom-/Heizspiegel) — using them
requires written permission (§ 87b UrhG); the household enters the values
itself ([Settings](einstellungen.md#own-reference-values-v310)).

```json
{ "year": 2025, "supported": true, "source": "Stromspiegel 2025",
  "strom": { "kwh": 2950, "complete": true, "own_value": 2800, "delta_pct": 5.4,
             "rating": "near",
             "persons": 2, "building": "house", "dhw_electric": false,
             "special_household": true },
  "heating": [ { "utility": "gas", "kwh_per_m2": 118.4, "weather_adjusted": true,
                 "complete": true, "own_value": 130, "delta_pct": -8.9, "rating": "good" } ],
  "water": { "m3": 88.0, "complete": true, "persons": 2, "reference_l": 122,
             "liters_per_person_day": 121, "index": 99, "delta_pct": -1.0, "rating": "good" },
  "missing": [],
  "area_m2": 120,
  "links": { "stromspiegel": "https://www.stromspiegel.de/",
             "heizspiegel": "https://www.heizspiegel.de/" } }
```

| Field | Meaning |
|---|---|
| `strom` | household electricity: all electricity meters in sums **without** the roles `heat_pump` and `ev_charger`; `null` without values in the year |
| `strom.special_household` | `true` with PV, a heat pump or a wallbox — then the general electricity benchmark does not fit |
| `strom.persons`, `building`, `dhw_electric` | the characteristics the electricity benchmark distinguishes by: persons in the household, `house` (detached, semi-detached or terraced) or `flat`, hot water by electricity (`warmwasser_elektrisch`) |
| `heating[]` | per heating type (gas, heating oil, pellets, district heating, heat) kWh per m² living area, weather-adjusted where the heating model exists (`weather_adjusted`) |
| `complete` | all twelve months with values; only then is there a `delta_pct` |
| `own_value`, `delta_pct` | your reference value (`reference_strom_kwh` or `reference_heat_kwh_m2`) and the deviation in % |
| `rating` | *(v3.6.0)* traffic light: `good` at or below the reference value, `near` up to 10 % above, `high` more; `null` without `delta_pct` |
| `water` | *(v3.6.0)* water of the main meters in the year against the benchmark: `liters_per_person_day` = m³ × 1000 / days / `persons` (`wasser_personen_anzahl`), `index` = litres / `reference_l` (`wasser_personen_referenz`) × 100, `delta_pct` = `index` − 100; `rating` by the bands of the water saving index (`good` up to `wasser_sparindex_gut`, `high` from `wasser_sparindex_warnung`), only in a full year; `null` without values in the year or without the utility water active |
| `missing` | *(v3.6.0)* settings that make a benchmark possible in the first place, in the order the overview invites you: `reference_strom_kwh`, `wohnflaeche_m2` (before `reference_heat_kwh_m2`), `wasser_personen_anzahl` (before `wasser_personen_referenz`). Living area and people are missing until someone has entered them — the default (100 m², 2 people) does not count; then there is no `heating[]` line, `water.persons` is `0` and `area_m2` is `null` ([Assumed values](#assumed-values-assumed_keys-v360)) |
| `source` | `reference_source`, otherwise `null` |
| `links` | the pages for checking yourself — only for the country Germany, otherwise empty; the overview no longer shows them since v3.6.0 |

### Seasonal performance factor of the heat pump *(v3.1.0)*

**Link on the meter.** A heat meter with the role `heat_pump_output` (heat
pump output) names the heat pump’s electricity meters in `heat_pump_meter_ids`
— electricity meters with the role `heat_pump`, otherwise `400`
`errors.meter.heatPumpLinkInvalid`. An empty list removes the field.

**`GET /api/heat-pump?year=`** (class B, default previous year, year 1990–2100,
otherwise `400` `errors.heatPump.yearInvalid`):

```json
{ "year": 2025,
  "pumps": [ { "heat_meter_id": "m_wp_waerme", "name": "Heat pump output",
    "elec_meter_ids": ["m_wp_strom"], "linked": true,
    "months": [ { "ym": "2025-01", "month": 1, "heat_kwh": 1620.0, "elec_kwh": 520.0,
                  "cop": 3.12, "hdd": 512.3 }, "…" ],
    "months_covered": 12, "heat_kwh": 9000.0, "elec_kwh": 2500.0,
    "jaz": 3.6, "jaz_heating_season": 3.3,
    "by_hdd": [ { "ym": "2025-01", "hdd": 512.3, "cop": 3.12 }, "…" ] } ],
  "reference": { "air_water": 3.4, "ground_water": 4.3 } }
```

```text
performance factor (month) = heat / electricity      SPF (jaz) = Σ heat / Σ electricity
Example: 9,000 kWh heat / 2,500 kWh electricity = SPF 3.6
```

Only months in which **both** sides have values count (with several electricity
meters, all of them). `jaz_heating_season` covers October to April. Since
v3.10.0 the branch’s solar power counts in the cascade
([feed-in in the cascade](#feed-in-in-the-cascade-v3100-additive)); if it is not
measured in a month (distributed, set to 0 or not covered by all three
registers), the month carries `estimated: true` and `cop: null` and is left out
of `by_hdd`. `jaz` and `jaz_heating_season` still cover all months; their
electricity (and the yearly `elec_kwh`) counts a distributed month with the
unclamped solar power, so that the sum across a gap is exact. The monthly rows
show the clamped value, so their sum can differ from the yearly figure.
`reference` holds the averages of the Fraunhofer field test “WP-QS im Bestand”
(2025) for context. A performance factor is **not** weather-adjusted; `by_hdd`
shows how it varies with the heating degree days. Which energy counts (backup
heater, hot water, pumps) depends on where the meters sit; depending on this
balance boundary, performance factors of the same system differ by around 15 %.

The heat meter with `heat_pump_output` counts neither in the sums of heat nor
in the efficiency figure: the heat pump is already there with its electricity.

### `GET /api/export/{u}/deliveries.csv` *(v1.4.2, heating oil/pellets)*

CSV with one row per delivery (columns below). Heating oil and pellets only;
for cumulative utilities the route answers 400 (`errors.csv.notDeliveryBased`)
— use `readings.csv` there.

### CSV formats *(v3.1.0)*

The exports (`/api/export/{u}/monthly.csv`, `…/readings.csv`,
`…/deliveries.csv`, since v3.1.0 `…/periods.csv`, and
`/api/export/temperatures.csv`) return a file
(`text/csv`, `Content-Disposition: attachment`) in one of two formats:

| Parameter | Format | Meant for |
|---|---|---|
| `format=1` or none | **Format 1** — stable, stability class A (new columns only at the end) | scripts, own evaluations |
| `format=local`, optionally `lang=xx` | **Spreadsheet in one language** | Excel, LibreOffice, Numbers |

Any other value for `format` → 400 with `code` `errors.export.formatInvalid`.
The interface offers both under Settings → Data and backup → Data export ("Spreadsheet
(…, recommended)", the spreadsheet in the default language, and "CSV format 1 (stable, for scripts)")
and remembers the choice in the browser.

#### Format 1

<!-- doc-claim: csv-format-1 -->
As it has been written since v1.1.0; since v3.1.0 `CsvFormatV1Test` pins it
against the files under `tests/fixtures/csv-format-1/`. **New columns are added
only at the end** (stability class A: additive only): three on `readings.csv` in
v3.13.0, one (`Uhrzeit`) in v3.15.0. Existing columns, their order, separators, number
and date forms stay byte for byte. Scripts therefore best read a column by its
name, not by its position. **v3.12.0 reads the new file** (it skips the columns
it does not know; the three flags are missing afterwards), **and v3.13.0 reads
the old one** (without those columns the flags of a stored reading stay as
they are).
<!-- /doc-claim -->

- Field separator `;`, line ending CRLF, UTF-8 with BOM.
- Numbers with a decimal comma, without thousands separators, at most four
  decimals, trailing zeros removed (`1480,5`, `80`, `-0,1`). Empty cell = no
  value.
- Dates ISO `YYYY-MM-DD`, months `YYYY-MM`.
- Booleans `ja` and `nein`.
- A cell containing `;`, `"` or a line break is quoted, with `"` doubled.
- **Formula guard:** free text (meter name, note, supplier) that starts with
  `=`, `+`, `-`, `@`, tab or carriage return gets a leading `'` — spreadsheets
  then do not evaluate it as a formula. Numbers stay untouched, negative ones
  too. *(v3.12.0)* Likewise when whitespace or apostrophes come first (` =1`,
  `'=1`); the import removes exactly this one `'` again.

The headers, verbatim:

| File | Header |
|---|---|
| `readings.csv` | `Zaehler-ID;Zaehler;Geraet-ID;Datum;Zaehlerstand;Preis (ct);Notiz;Geschaetzt;Zukunft;Nur-Abrechnung;Gemeldet-am;Bestaetigt;Uhrzeit` (`Nur-Abrechnung`, `Gemeldet-am`, `Bestaetigt` since v3.13.0, `Uhrzeit` since v3.15.0: `HH:MM` or empty) |
| `deliveries.csv` | `Tank/Lager-ID;Tank/Lager;Datum;Menge (L);Preis (ct/L);Gesamt (EUR);Lieferant;Notiz;Geplant` — for pellets `kg` instead of `L` |
| `temperatures.csv` | `Datum;oe Temp (C);Min (C);Max (C)` |
| `periods.csv` *(v3.1.0)* | `Von;Bis;Wert;Notiz;Zaehler-ID;Zaehler;Einheit;Geschaetzt;Quelle` |
| `monthly.csv` | the frozen keys `csv.*` in the language of the request (see below) |

`periods.csv` has one row per period across all meters of the utility: `Bis`
is the last day (inclusive), `Einheit` the unit of `Wert` (for gas `m³` with
`value_unit: meter`, otherwise the consumption unit), `Quelle` is `manual`,
`csv` or `import`.

The monthly overview carries its header in the language of the request —
without `X-ET-Language`, that is the default language of the installation.
English:

```text
Month;Days;Consumption (kWh);Cost (EUR);Advance payment (EUR);Monthly balance (EUR);Cumulative balance (EUR);Avg temp (°C);HDD;CO2 (kg)
```

German: `Monat;Tage;Verbrauch (kWh);Kosten (EUR);Abschlag (EUR);…`; the headers
of all seven languages are reference files in the test directory. The `csv.*`
keys are frozen: translations do not change them, and the typography of the
output leaves them out. The consumption unit is the utility's (`kWh` or `m³`);
the balance has the sign of the API (positive = additional payment).

In format 1, `EUR` and `ct` are fixed labels for the major and minor unit of
the configured currency — amounts are not converted. Only the monthly overview
fills in the currency code (`EUR`, `CHF` or `GBP`).

File names (date of the export):
`energietracker-<utility>-monatsuebersicht-YYYY-MM-DD.csv`,
`energietracker-<utility>-ablesungen-YYYY-MM-DD.csv`,
`energietracker-<utility>-lieferungen-YYYY-MM-DD.csv`,
`energietracker-<utility>-zeitraeume-YYYY-MM-DD.csv` (v3.1.0),
`energietracker-temperaturen-YYYY-MM-DD.csv`.

#### Format "local"

The spreadsheet in one language, so that Excel or LibreOffice open it correctly
with a double click. The language is `lang` (one of the seven); without `lang`,
or with an unknown one, the **default language of the installation** — not the
language of the device.

- Headers from the catalogue keys `csvLocal.*` of the language, with currency
  and minor unit (`Reading`, `Price (ct)`; French `Index`, `Prix (ct)`; with
  Swiss francs as currency `Price (Rp.)`). Periods (v3.1.0) from
  `csvLocal.periods.*`.
- Decimal separator of language and country (German in Switzerland `.`), no
  thousands separators, at most four decimals.
- Field separator `;` with a decimal comma, otherwise `,`.
- Dates in the pattern of the language: de `15.01.2026`, en, fr, it, es and pt
  `15/01/2026`, nl `15-01-2026` (country variants such as French in
  Switzerland `15.01.2026`). Months `YYYY-MM`.
- Yes and no in the language (`Yes`/`No`, `Oui`/`Non`).
- UTF-8 with BOM, CRLF, quoting and formula guard as in format 1.
- File name from `csvLocal.file.*`, e.g.
  `energietracker-strom-releves-2026-01-15.csv` (French). The utility key
  stays.

Column names and words come from the catalogues and may change with a better
translation. Scripts read format 1.

#### Import *(v3.1.0)*

Readings (`…/readings/import-csv`) and temperatures
(`/api/temperatures/import-csv`) read their exports (`readings.csv`,
`temperatures.csv`) back in — format 1 and "local" in every language
(`CsvLocalFormatTest`):

- *(v3.12.0)* **Without loss:** exporting and importing a reading gives the same
  reading (`CsvReadingsRoundtripTest`): a **multi-line note** stays whole (line
  breaks inside quotes no longer split a record; up to v3.11 the note ended after
  the first line and “Estimated” flipped to no), the **guard apostrophe** of the
  formula guard is removed, and the **price** (`Preis (ct)`) comes along when the
  header names it. An empty price cell leaves the price as it is. The same holds for
  the notes of periods (`…/periods/import-csv`).
  *(v3.13.0)* So do the flags **“billing only”** (`Nur-Abrechnung`), **“reported on”**
  (`Gemeldet-am`) and **“reading confirmed”** (`Bestaetigt`), three columns at the end of
  `readings.csv` (`CsvReadingsFlagsRoundtripTest`: export, import, the same monthly
  values). Up to v3.12 they were missing: a billing-only reading counted as a monthly
  reading again after the round trip. A file without these columns (older export, own
  sheet) leaves the flags of an existing reading as they are.
  *(v3.15.0)* So does **“future”** (`Zukunft`): a planned reading stays planned even when
  its day has passed; up to v3.14 it came back as an ordinary reading and counted in the
  consumption. Without the column or with “nein” the day decides as before (after today:
  planned).
  *(v3.15.0)* So does the **time of the value** (`Uhrzeit`, [`time_of_day`](#readings-time_of_day-v3150)) that the push
  at midnight writes, only from the app’s own export (with the column `Zaehler-ID`; another file with a column “time”
  stays as before): `HH:MM`, also `H:MM` and with seconds (they are dropped). Empty removes it; a time the app cannot
  read is left out, the reading still comes. Without the column the earlier rule applies: a different reading removes it.

- **Dates** ISO `YYYY-MM-DD` or day before month with a four-digit year:
  `D.M.YYYY`, `D/M/YYYY`, `D-M-YYYY`, day and month with one or two digits.
  Checked against the calendar (`31.02.2026` is not a date).
- **Month before day** (US style) is never reinterpreted: if the second
  position holds a value above 12 (`01/15/2026`), the row is an error — the
  readings import reports it with its own message
  (`errors.import.dateMonthFirst`) in `errors`, the temperature import counts
  it under `skipped`.
- The **header** is the first row if it contains letters and does not start
  with a date or a number — "Date;Moyenne;Min;Max" is recognised, a data row
  is not swallowed.
- **Columns** of the readings are found by name: names from
  `csvLocal.readings.*` of every language, from format 1 and the earlier ones
  (`datum`, `zaehlerstand`, `counter`, `wert`, `notiz` …). Case, accents,
  umlauts and a unit in brackets do not matter. Without a header: date,
  reading, note, estimated.
- **"Estimated"** holds for `1`, `true`, `x`, `ja` and the yes of every
  language (`oui`, `sì`, `sí`, `sim` …).
- Messages in `errors` are in the language of the request.

**Periods** (`…/meters/{id}/periods/import-csv`, v3.1.0) read per row either
`month;value[;note]` with the month as `MM.YYYY`, `MM/YYYY` or `YYYY-MM` (whole
month) or `from;to;value[;note]` with dates as above; separator `;`, tab or
`,`, header optional. The import reads the app's own `periods.csv` export
(format 1 and "local") back in: if the header has a meter ID column, only the
rows of this meter count. Details:
[Consumption per period](#consumption-per-period-v310).

Since v3.1.0 the file behind "Download example CSV" in the interface is in the
interface language, with its date format and decimal separator.

### `POST /api/utility/{u}/deliveries`

Required: `meter_id`, `date`, `quantity` (> 0). Optional `unit_price_cents`
**or** `total_eur`, `supplier`, `note`, `is_planned`, `fill_to_full` (v2.10.0).
**Since v1.4.2** `total_eur` takes precedence over `unit_price_cents` — the
invoice amount is the figure actually paid (incl. the delivery fee/rebate); the
effective unit price is derived from it (`total_eur · 100 / quantity`).

### `GET /api/reports/yearly.pdf?year=YYYY`

Delivers **no JSON**, but directly a PDF (`Content-Type: application/pdf`). Since
**v1.4.2** without the former axis-less mini chart — instead a figures bar (annual
consumption, avg/month, total costs, strongest/weakest month) plus the monthly
table. Generated by the built-in, dependency-free PDF writer.

Since **v2.11.0** with `inline=1`: `Content-Disposition: inline` instead of
`attachment` — the browser shows the PDF instead of downloading it. The interface
opens it that way in a new tab ("Open in browser"); in the home-screen app on the
iPhone the download often never arrived. Without the option nothing changes.

Since **v3.1.0** the writer maps characters instead of dropping them ("CO₂" →
"CO2", the middle dot in "kWh/m²·a" stays) and measures widths in characters.
The built-in fonts only know CP1252; a language with `format.pdfCharset = none`
gets `422` with `code` `errors.report.pdfUnsupportedLanguage` and a pointer to
the print view. Today all seven languages are `cp1252`. The PDF is in the
language of the request; loaded from the interface (without `X-ET-Language`)
that is the default language of the installation — the print view, in
contrast, uses the language of the device.

Since **v3.4.0** (F1025, “Annual report for everyone”) the PDF is laid out anew
for readers without a technical background: at a glance with four status lights
and the three most important tasks, what paid off, what needs doing (priority,
amount, deadline), deadlines and appointments, money, one page per utility,
topic pages only with data (solar power, heat pump, electric car, cheap hours,
rented home), a short glossary — with charts as vector graphics, a footer
“Page x of y”, bookmarks, `/Lang` and document title. The monthly tables are now
only in the appendix “Figures in detail”. Reading guide:
[Reading the annual report](../anleitungen/jahresbericht-lesen.md). Additional
parameters (for both routes):

| Parameter | Meaning |
|---|---|
| `lang` | language of the report (`de`, `en`, `fr`, `it`, `es`, `pt`, `nl`), as for `/api/manifest`; an unknown one silently falls back to the language of the request. The interface appends the device language to the PDF link |
| `utilities` | partial report: comma-separated utilities (`gas,wasser`); an unknown one → `400` with `code` `errors.common.unknownUtility`. The file name gets the utilities appended (`energietracker-2025-gas-wasser.pdf`) |
| `detail` | `1` = with appendix “Figures in detail” (one monthly table per utility; temperature and degree days only for heating utilities) |
| `billing` | *(v3.6.0)* `1` = with appendix “Billing years”: for each utility with bill check, the periods ending in the report year ([Billing periods](#billing-periods-v360)); the other pages stay with the calendar year |
| `flex` | *(v3.6.0)* `1` = with page “Flexibility”: result, action sentences, typical day per half-year, best time windows, “Your lever”, solar power ([Flexibility](#valuing-flexibility-v330)); left out without traffic light and levers |

### `GET /api/reports/yearly?year=YYYY` *(v3.1.0)*

The same report as data, unformatted — the basis of the print view
(`#/report/print`), which formats numbers, dates and amounts in the browser and
prints any script. Stability class B. Fields: `year`, `created_on`,
`location_name`, `version`, `efficiency` (as `/api/benchmarks/efficiency`),
`utilities[]` (`utility`, `label`, `accounting_kind`, `unit`, `consumption`,
`cost`, `co2_kg`), `has_generation`, `meters[]` (`utility`, `label`,
`meter_id`, `meter_name`, `accounting_kind`, `unit`, `months[]` with `ym`,
`value`, `cost`, `avg_temp`, `hdd`, `heat_adjusted`, `weather_delta_pct`;
`kpis` with `sum`, `avg_month`, `cost`, `peak`, `low`; `has_weather_adjusted`,
`has_temperature`) and `recommendations[]` (the first 12, as
`/api/recommendations`). Selection: active utilities, one entry per meter with
consumption in the year.

Since **v3.4.0** (additive) also **`model`** — the data model the PDF is built
from too (`ReportModelService`), with finished sentences in the language of the
request and the figures for the charts. Parameters `lang`, `utilities` and
`detail` as for the PDF; they apply to `model`, `utilities` also to the fields
up to v3.3. Fields:

| Field | Content |
|---|---|
| `version`, `year`, `today`, `today_text`, `lang`, `created_on`, `location_name`, `options` | frame; `today` = “as of today” |
| `texts` | headings and fixed sentences of both outputs |
| `utilities[]` | utilities of the report with `color` (SSOT) and `print_color` (darkened for print, ≥ 3:1 on white) |
| `headline` | `tiles[]` (`key`, `label`, `value`, `value_text`, `pct`, `sub`, `spark` over three years), `lights[]` (`key` cost/consumption/billing/deadlines, `level` ok/warn/alert/none, `word`, `detail`, `as_of_today`), `top_tasks[]` |
| `tasks[]`, `successes[]`, `infos[]` | per entry `id`, `kind`, `rule`, `priority` (1–3, tasks only), `utility`, `title`, `reason`, `euro` (`value`, `per` year/once/per100, `basis` measured/projected/example, `effect`, `text`, `basis_text`) or `null`, `deadline`, `deadline_text`, `steps[]`, `as_of_today` |
| `agenda` | `events[]` (`date`, `date_text`, `title`, `kind`, `severity`, `days`, `state`), `timelines[]` per current contract (`points[]`, `sentence`, `explainer`; *v3.14.0* in basic supply `sentence` names the two weeks’ notice and the earliest end, and `explainer` then additionally carries `notice_basis: basic_supply` and `renewed`; *(v3.15.0)* in basic supply the entry itself carries `basic_supply: true`, otherwise the field is missing, as the 3.14.0 changelog had promised) |
| `money` | `total` (`cost`, `prev`, `pct`, `price_effect`, `volume_effect`, `sentence` — like the “Costs” tile: utilities with a contract, since v3.6.0 also heating oil and pellets from the deliveries), `by_utility[]`, `revenue[]`, `monthly[]` (with previous year), `bonus_notes[]`, `balances[]` per contract (`projected_end_balance`, `current_advance`, `suggested_advance` — `null` if the suggestion would be ≤ 0 —, `text`, `advance_text`, `path[]`, `explainer`; *(v3.13.0)* `price_missing` or `projection_missing`: no amount, `text` says “price missing” or “no amount yet”; *(v3.14.0, additive)* `price_missing_days`: days without a unit price in the balance, `text` names the amount as provisional and the days, `advance_text`, `uncertain`, `band` and `explainer` are `null`), `forecast` (*(v3.14.0)* with `estimated_cost` and `estimated_meters` when submeters without a forecast of their own count at the daily rate, see [remainder billing](#remainder-billing-at-the-parent-meter-v390-additive)); `null` without costs |
| `pages[]` | per utility: `value`, `prev_value`, `pct`, `months[]` (with `prev`, `estimated`), `sentence`, `cost` (`basis` contract/deliveries *(v3.6.0: heating oil, pellets)*/tenancy/none, `value`, `text`), `weather`, `efficiency`, `roles`, `water`, `tank`, `sub_meters[]`, `notes[]`, `weather_rows[]` |
| `topics` | `pv`, `heat_pump`, `ev`, `flexibility`, `tenancy` — each `null` when there is no data |
| `glossary[]`, `sources[]` | glossary (only terms that appear) and sources |
| `appendix[]` | only with `detail=1`: per utility `head[]`, `rows[]`, `total[]`, `notes[]` |
| `billing[]` | *(v3.6.0)* with `detail=1` or `billing=1`: appendix “Billing years” per utility with bill check, same shape; periods ending in the report year. The PDF shows it only with `billing=1` (`options.billing`) |
| `flex_page` | *(v3.6.0)* with `detail=1` or `flex=1`: page “Flexibility” as finished sentences — `big`, `sentence`, `facts[]` (`label`, `value`), `footer`, `actions[]` (`text`, `tag`, `other`, `signal`), `actions_lead`, `bands[]` per half-year (`season`, `label`, `hours[]` with `level`, `sun`, `ct`, `summary`), `band_lead`, `band_lead_pdf`, `windows` (`lead`, `head[]`, `rows[]`), `levers` (`head[]`, `rows[]` with `label`, `signal`, `real`, `real_text`, `kwh`, `eur`, `total`, `dynamic_note`), `solar_text`, `notes[]`, `legend[]`; `null` without traffic light and levers. The PDF shows it only with `flex=1` (`options.flex`), the print view with `flex=1` in its address |
| `errors[]` | sections that could not be read — the rest of the report stands |

### Charging record *(v3.1.0)*

The statement for reimbursing the charging electricity of a company car under
the German Federal Ministry of Finance (BMF) letter of 11 Nov 2025 — a
statement, not tax advice ([Guide](../anleitungen/ladestrom-nachweis.md)).
Class B.

| Route | Response |
|---|---|
| `GET /api/reports/ev-charging` | JSON (see below) |
| `GET /api/reports/ev-charging.csv` | CSV `energietracker-ladestrom-YYYY.csv`; `format=1` (default) or `local` with `lang` like the [CSV formats](#csv-formats-v310) |
| `GET /api/reports/ev-charging.pdf` | PDF `energietracker-ladestrom-YYYY.pdf` in the default language, `?inline=1` shows it in the browser; a language without PDF fonts → `422` `errors.report.pdfUnsupportedLanguage` |

| Parameter | Meaning |
|---|---|
| `meter_id` | electricity meter of the wallbox (role `ev_charger`, usually a sub-meter of the household meter); unknown → `404` |
| `year` | 2017–2100, default previous year; otherwise `400` `errors.evReport.yearInvalid` |
| `method` | `contract` (default) or `flat`; otherwise `400` `errors.evReport.methodInvalid` |
| `flat_ct` | your own flat rate in ct/kWh (0–200) for `flat`; otherwise `400` `errors.evReport.flatInvalid` |

**`contract`** — price of the paying contract: the wallbox’s own contract
(§ 14a EnWG, module 2) or that of the parent meter. Per month the unit price =
energy cost ÷ kWh of the paying meter (day-exact), plus the standing charge pro
rata by kWh (wallbox ÷ parent meter; in full with a contract of its own).
Splitting by kWh is an assumption — the letter says “pro rata”. Without a
paying contract `400` `errors.evReport.noContract`.

**`flat`** — flat electricity rate × kWh. The rate comes from `flat_ct` or from
the country profile (`ev_flat_rate_ct_years`, Germany 2026: 34 ct/kWh,
2027: 32 ct/kWh; a year is missing until Destatis has published the first half
of the previous year); if it
is missing, `400` `errors.evReport.flatMissing`. Example from the letter:
3,000 kWh × €0.34 = €1,020. The choice applies uniformly per calendar year.

```json
{ "meter_id": "m_wallbox", "meter_name": "Wallbox", "serial": "WB-0001",
  "role": "ev_charger", "year": 2026, "method": "contract", "flat_ct": null,
  "payer_meter_id": "m_strom_haus",
  "rows": [ { "ym": "2026-03", "kwh": 100.0, "price_ct": 30.0, "base_share_eur": 3.0,
              "amount_eur": 33.0, "estimated": false,
              "first_reading": { "date": "2026-03-01", "counter": 1520.4 },
              "last_reading":  { "date": "2026-03-31", "counter": 1617.9 } }, "…" ],
  "total": { "kwh": 1180.5, "amount_eur": 389.62 },
  "price_missing": false }
```

`estimated` = the month contains estimated days; `first_reading`/`last_reading`
are the first and last reading in the month (`null` without a reading).
`price_ct` and `amount_eur` are `null` where a price is missing; then
`price_missing` is `true`.

CSV in format 1 with a fixed header:

```text
Monat;Zaehler-ID;kWh;Preis ct/kWh;Grundpreis-Anteil;Betrag;Methode
```

*(v3.2.0)* The wallbox meter readings can come from evcc — as readings on the
meter they enter the record like recorded ones:
[Charging sessions from evcc](#charging-sessions-from-evcc-v320).

### Charging sessions from evcc *(v3.2.0)*

evcc controls the wallbox — with solar power or in cheap hours — and keeps,
per charging session, start, end, energy, solar share, price and, where the
wallbox measures it, the meter reading. The Energietracker takes over these
sessions and does the maths; it controls nothing. Two ways with the same
processing: the CSV export from evcc (charging sessions → download) or the
fetch through the evcc API in your own network. Step by step:
[Charging sessions from evcc](../anleitungen/evcc.md). Class C.

| Route | Body | Purpose |
|---|---|---|
| `POST /api/utility/strom/meters/{id}/import-evcc[?dry_run=1]` | `{csv, counters?, loadpoint?}` | take over the CSV export |
| `POST /api/utility/strom/meters/{id}/sync-evcc[?dry_run=1]` | `{counters?, loadpoint?}` | fetch the sessions from `GET <evcc_endpoint>/api/sessions` |
| `GET /api/ev-sessions?meter_id=&year=` | — | stored sessions and monthly totals |

`{id}` is an electricity meter with meter readings. The interface offers both
in the view of a meter with the role `ev_charger` (wallbox).

| Field | Meaning |
|---|---|
| `csv` | content of the file as text. Header in one of the languages de, en, fr, it, es, pt, nl or with the English field names (`created`, `chargedEnergy` …); a BOM is removed; separator comma or semicolon (decided from the header); numbers with a point or a comma. The columns for start and energy are required |
| `counters` | where the meter readings come from: `auto` (default) — the wallbox meter readings, if they are missing the summed-up energy; `energy` — always sum up, from the last reading before the first session, without one from the initial reading of the installed device (say when the meter in the Energietracker is not the one in the wallbox); `none` — only the sessions, no readings |
| `loadpoint` | only sessions of this charging point (name as in evcc); if missing, all |

Processing:

- A session needs start and energy (not negative), otherwise it counts under
  `skipped`. If it is still running (end empty or `0001-01-01…`), it counts
  under `running` and comes complete with the next import.
- Times without a time zone are taken in the installation’s time zone
  (`timezone`); `date` is the day of the end.
- Every session gets an identifier from start and charging point. Importing
  the same session again replaces it instead of counting it twice.
- Meter readings (a reading on day D counts as the reading at the start of D):
  with wallbox meter readings (`counter_source: "meter"`) the start reading on
  the day of the start and the end reading on the day after the end (the
  highest per day); otherwise (`"energy"`) the reading up to the day of the
  first session plus the charged energy, on the day after each session.
  Readings after today and a drop are left out. They go to the meter as
  readings with the note `evcc`; an existing reading on the same day is
  replaced.
- Meter readings belong to one wallbox: if the sessions come from several
  charging points and `counters` is not `none`, the route answers `400`
  `errors.evcc.loadpointNeeded` — then give `loadpoint`.

Response, here the preview with `?dry_run=1`:

```json
{ "sessions": 12, "skipped": 0, "running": 1, "loadpoints": ["Garage"],
  "from": "2026-09-02", "to": "2026-09-30",
  "charged_kwh": 214.37, "solar_kwh": 131.902,
  "readings": 12, "replaces": 0, "counter_source": "meter", "dry_run": true }
```

| Field | Meaning |
|---|---|
| `sessions` | sessions taken over (after the `loadpoint` filter) |
| `skipped`, `running` | unreadable or still running sessions |
| `loadpoints` | every charging point in the file or the answer — also those `loadpoint` filters out |
| `from`, `to` | first and last day |
| `charged_kwh`, `solar_kwh` | charged energy and the part from the sun (energy × solar share per session) |
| `readings`, `replaces` | derived meter readings; `replaces` of them replace an existing reading on the same day |
| `counter_source` | `meter`, `energy` or `none` |
| `import` | only without `dry_run`: result of the reading import as for the CSV import (`imported`, `overwritten`, `skipped`, `errors`); `null` without meter readings |

**Fetch — `sync-evcc`.** The server fetches `GET <evcc_endpoint>/api/sessions`
(at most 30 seconds) and expects a list with the fields `created`, `finished`,
`loadpoint`, `vehicle`, `meterStart`, `meterStop`, `chargedEnergy`,
`solarPercentage`, `price`, `pricePerKWh`; the envelope `{result: […]}` of
older evcc versions is unwrapped. As with
[text recognition](#post-apiocrreading), home network only: the name is
resolved, every address must be local, the connection goes to exactly the
checked address, redirects are not followed.

**Stored sessions — `GET /api/ev-sessions`.**

```json
{ "sessions": [ { "id": "evs_1a2b3c4d5e6f", "meter_id": "m_wallbox",
      "created": "2026-09-30T17:02:11+02:00", "finished": "2026-09-30T21:40:03+02:00",
      "date": "2026-09-30", "loadpoint": "Garage", "vehicle": "Small car",
      "charged_kwh": 18.402, "solar_pct": 0, "price_eur": 5.15, "price_per_kwh": 0.28,
      "meter_start": 4120.551, "meter_stop": 4138.953, "source": "csv" } ],
  "monthly": { "2026-09": { "kwh": 214.37, "solar_kwh": 131.902, "solar_pct": 61.5,
                            "price_eur": 38.4, "sessions": 12 } } }
```

`meter_id` and `year` filter, both are optional; an unknown meter gives an
empty list. `monthly` only exists with both, otherwise `null`: per month
`kwh`, `solar_kwh`, `solar_pct` (weighted by energy), `price_eur` (sum of the
prices according to evcc, `null` without prices) and `sessions`. A `year`
outside 2017–2100 → `400` `errors.evReport.yearInvalid`. The fields per
session: [Data model](datenmodell.md#charging-sessions-ev_sessionsjson-v320).

| Status | `code` | When |
|---|---|---|
| `404` | `errors.common.meterNotFound` | no electricity meter with this ID |
| `400` | `errors.reading.periodMeter` | a meter with consumption per period — it takes no readings |
| `400` | `errors.evcc.countersInvalid` | `counters` is not `auto`, `energy` or `none` |
| `400` | `errors.evcc.loadpointNeeded` | sessions of several charging points with meter readings — give `loadpoint` or `counters: "none"` |
| `400` | `errors.evcc.columns` | a CSV without the columns for start or energy |
| `400` | `errors.evcc.noSessions` | no finished session — also for an empty file or a `loadpoint` without a match |
| `400` | `errors.evcc.off` | `sync-evcc`: `evcc_endpoint` is empty |
| `400` | `errors.evcc.notLocal` | `sync-evcc`: an address of evcc is not in your own network |
| `502` | `errors.evcc.unreachable` | `sync-evcc`: name does not resolve, no connection or an HTTP error |
| `502` | `errors.evcc.badAnswer` | `sync-evcc`: the answer is not a list of charging sessions |

### `GET /api/agenda?days=90` *(v3.1.0)*

Deadlines and dates from **one** source: the dashboard (“To do”), the calendar
and Home Assistant read the same events (`AgendaService`). Up to v3.0 the
dashboard assembled “To do” in the browser. Stability class B.

`days` is the window from today (default 90, limited to 0–730). Anything
already due or overdue is added. Sorted by date, then kind.

```json
{ "success": true, "data": { "events": [
  { "uid": "reading-strom-m_strom_main", "kind": "reading_due", "date": "2026-10-07",
    "title": "Electricity: take a meter reading (Main electricity meter)",
    "params": { "label": "Electricity", "meter": "Main electricity meter" },
    "severity": "due", "due_now": true,
    "href": "#/zaehlerstaende?meter=m_strom_main",
    "ref": { "utility": "strom", "meter_id": "m_strom_main", "last_reading": "2026-08-19",
             "days_since_reading": 49, "icon": "⚡" } },
  { "uid": "cancel_by-c_strom_003", "kind": "cancel_by", "date": "2026-11-30",
    "title": "Electricity: last day to cancel (Musterstadt Utilities)",
    "params": { "label": "Electricity", "provider": "Musterstadt Utilities" },
    "severity": "upcoming", "due_now": false,
    "href": "#/utility/strom/contracts",
    "ref": { "utility": "strom", "meter_id": "m_strom_main", "contract_id": "c_strom_003", "days": 54 } }
] } }
```

| `kind` | Event | `date` | `due_now` (listed under “To do”) |
|---|---|---|---|
| `reminder` | date (maintenance, calibration deadline …) | next due date | date due or overdue |
| `reading_due` | reading due (cumulative meters in service) | last reading + `alert_days_since_reading`; if that has passed or there is no reading: today | last reading older than `alert_days_since_reading` |
| `reading_stale` *(v3.14.0, GitHub #69)* | reading from Home Assistant stands still: the last real reading of a meter in service (not suspect, not planned) comes through the ingest (`source: ingest`, *(v3.15.0)* not confirmed with “reading is correct”: no `is_verified`) and has not changed for `alert_days_unchanged_ingest` days (default 3, `0` = off), counted from the last change as of the reference day. Title “{utility}: reading from Home Assistant unchanged since {day} ({meter})”, `params` `{label, meter, date}`, `ref` `{utility, meter_id, changed_on, last_reading, days_unchanged, counter, unit, icon}`, `href` to the utility with the meter. Readings entered by hand, by CSV, from the inbox or by the AI are not checked. *(v3.15.0)* Only for meters with the note: switch [`stale_alert`](#meters-stale_alert-v3150-additive), otherwise the role’s default (not for PV feed-in, battery, EV charger and garden water); the same rule for `reading_catchup` | today | as soon as it is due; can be ticked off once per gap (`occurrence` = `uid@changed_on`): once done it holds until the next change, a new gap brings it back |
| `reading_catchup` *(v3.14.0, GitHub #69)* | catch-up consumption: the meter counts again after a gap with unchanged readings from the ingest, on the day before the jump `reading_stale` was due ([Removing unchanged readings](#removing-unchanged-readings-v3140)). Per gap, as long as the jump lies at most 120 days back; not if `reading_stale` is ticked off for this gap. Title “{utility}: reading from Home Assistant unchanged from {day} to {day} ({meter})”, `params` `{label, meter, date, until}`, `ref` `{utility, meter_id, changed_on, last_standing, resumed_on, days_unchanged, standing, counter, unit, icon}` (`standing`: number of readings that would be deleted), `uid` `reading_catchup-{u}-{meter}-{changed_on}` | today | as soon as the meter counts again; can be ticked off once per gap (`occurrence` = `uid@changed_on`, a real standstill); done from the data with “Remove unchanged readings” |
| `cancel_by` | last day to cancel | cancellation deadline of a current or future contract | contract reminder (recommendation R6) active and not dismissed |
| `term_end` | fixed contract end (not for contracts that keep running) | contract end | like `cancel_by` when the reminder refers to the end |
| `price_guarantee_end` | end of the price guarantee | `price_guarantee_until` | never |
| `price_increase` | recorded price increase | day of the increase | *(since v3.1.0)* while the recommendation `r_price_increase` (country DE only) stands and is not hidden — then `severity` `due` and `ref.recommendation_id`; hidden, `upcoming` again. Up to v3.0: never. *(v3.11.0)* If the rights check `special_termination` runs (country DE), its finding (kind `rights`, deadline on the day before the increase) replaces the recommendation; this event then stays `upcoming`. `r_price_increase` only comes with a special right to terminate (`price_increase.termination`) |
| `tank_reorder` | heating oil/pellets: stock low (recommendation R5) | today | always, as long as the recommendation is not dismissed |
| `tenancy_statement_due` *(v3.1.0)* | service charge statement for the last completed billing period due (§ 556 (3) BGB) — only as long as no statement for that period has been recorded | end of the period + 12 months; if that day is missing in the month, its last day (§ 188 (3) BGB) *(v3.15.0)*. If the date falls on a Saturday, Sunday or nationwide holiday, it stays, and the event carries `hint` (a sentence in the language of the request, without the norm) and `hint_key` `calendar.hint.statementDueMayMove`; in the calendar subscription a line in `DESCRIPTION` *(v3.15.0)* | never |
| `objection_deadline` *(v3.1.0)* | last day to object to a statement | receipt (`received_on`) + 12 months; if that day is missing in the month, its last day, not moved on a weekend *(v3.15.0)* | from 30 days before (`severity` then `due`) |
| `co2_claim_deadline` *(v3.1.0)* | self-contained heating in a rented home: claim the landlord’s share of the CO₂ costs (CO2KostAufG § 6(2)) — only with `case: self_supplied` and an amount above 0 | `deadline` from `/api/co2-split`: bill date of the gas bill + 12 months; if that day is missing in the month, its last day *(v3.15.0)*. *(v3.15.1)* With several bills in the year the next open one that is not ticked off; one entry per year (`uid` stays, `occurrence` carries the date) | from 30 days before (`severity` then `due`) |
| `bill_expected` *(v3.5.0)* | a billing period of a contract has ended, no supplier’s bill recorded — [Bill expected](#bill-expected-v350) | electricity/gas in DE: end + 42 days (§ 40c(2) EnWG); otherwise the day after the end | always; `severity` `due`, after the statutory deadline `overdue` |
| `reading_check` *(v3.9.0)* | check a reading (or a block) — [Check intermediate readings](#check-intermediate-readings-v390) | today | always, until “Reading is correct”, “only for the bill” or a corrected reading settles it; cannot be ticked off |
| `reading_duplicate` *(v3.9.0)* | the same reading entered twice on the same day | today | always, until one is deleted; cannot be ticked off |
| `level_shift` *(v3.9.0)* | consumption consistently different from today for at least a year: note on the baseline date | today | until ticked off (“Not now”) or a baseline date near `ref.date` is set |
| `rights` *(v3.11.0)* | finding “Your rights as a customer” within the window; the check is in `ref.check` — [Customer rights](#customer-rights-v3110) | without a deadline today; with a deadline (`ref.deadline`) the deadline | without a deadline: as long as the recommendation (category `recht`) stands; with a deadline from 14 days before (`remind_on`); can be ticked off |
| `contract_conflict` *(v3.11.0, GitHub #54)* | contracts contradict each other, or advance payments are a multiple of the costs (recommendation `r_contract_conflict`); kind in `ref.conflict`, plus `ref.utility`, `meter_id`, `contract_id`, `other_id`, `recommendation_id`; `uid` = ID of the recommendation, `title` = its title, `href` to the contracts (for `advance_vs_cost` to the utility) — [Coverage and conflicts](#contracts-phase-values_on-v340-additive) | today | as long as the recommendation stands (hiding = “Both are right”); done from the data once the entries match; cannot be ticked off |
| `advance_plan_end` *(v3.14.0)* | an advance payment plan whose dates do not cover a whole year (for example after moving in) ends; afterwards the app assumes the instalments at the pace of the plan (`advance_plan_end` in the contract status). `ref.plan_end`, `ref.assumed_from`, plus `utility`, `meter_id`, `contract_id` | last named due date | after this day; done from the data once the new plan is entered; cannot be ticked off |
| `climate_normal_sample` *(v3.15.0, GitHub #112)* | The stored climate normal is **exactly** the one of the sample households (every field including the time it was fetched; no similarity), no sample is loaded and the normal applies at the configured location. Title “The climate normal probably comes from the sample household. Please check the location.”, `href` `#/connections/weather` (location), `ref.fetched_on` (day the sample normal was fetched, also the anchor of the occurrence) | today | as soon as due; done from the data with a normal of your own or another location; can be ticked off (if you live where the samples are), per version of the sample normal |
| `attachment_damaged` *(v3.15.1, GitHub #142)* | The file of a receipt is damaged; it is missing from every new backup ([Damaged receipts](#damaged-receipts)). Title “The receipt “{name}” is damaged and missing from new backups. Please upload it again or delete it.”, one event per receipt, `ref.attachment_id`, `href` to “Documents” | today | as soon as it is found; done from the data (deleted, or back from a good backup), cannot be ticked off |

**Period meters *(v3.1.0)*.** For a meter with consumption per period,
`reading_due` counts from the end of the last period instead of the last
reading; `ref.last_reading` then carries that date.

**Tenancy *(v3.1.0)*.** The two deadlines of the service charge statement only
exist with `wohnverhaeltnis: "miete"`, *(v3.15.0)* only in the country Germany
(§ 556 (3) BGB; up to v3.14 in every country) and per tenancy
([Tenancy](#tenancy-v310)). The billing period follows from `billing_anchor`;
`tenancy_statement_due` appears when this period lies within the tenancy and no
statement ending 31 days or less before its end has been recorded — `ref`:
`{tenancy_id, period_to}`, `params.period` = end of the period, `severity`
`upcoming` (after it has passed `overdue`). `objection_deadline` exists per
statement with `received_on`, until the deadline has passed — `ref`:
`{tenancy_id, statement_id, days}`. Both point to `#/tenancy`. The deadlines
are a pointer, not legal advice.

**CO₂ costs *(v3.1.0, H5)*.** `co2_claim_deadline` exists with
`wohnverhaeltnis: "miete"` for billing years up to two years back when
`GET /api/co2-split` returns `case: self_supplied`, a `landlord_amount_eur`
above 0 and a `deadline` that has not passed yet. Title “CO₂ cost {year}: last
day to claim the landlord’s share of {amount}”, `params` `{year, amount}`
(amount formatted), `href` `#/tenancy`, `ref` `{year, landlord_amount_eur, days}`.

`severity`: `overdue` (date overdue), `urgent` (deadline within 14 days, stock
urgent), `due` (due), `upcoming` (still to come). `title` is in the language of
the request, `params` holds its parts. `href` is the matching view of the
interface, `ref` points to the data (meter, contract, date, recommendation).
`uid` stays the same for the same object — a date marked done keeps it and
moves to the new date.

**Done *(v3.4.0, F1024)*.** Every event also carries `title_key` (catalogue
key of the title), `occurrence` (`uid@anchor`), `can_mark_done` and `done`
(`null` or a note of it); something done is never `due_now` and has
`severity` `upcoming`. A follow-on contract without a gap clears `cancel_by`,
`term_end`, `price_guarantee_end` and `price_increase` of the predecessor by
itself; contracts that renew or have no end no longer have a `cancel_by` (it
was today every day). Details: [Done with history](#done-with-history-v340).

**Responsible *(v3.5.0, F1028)*.** Every event additionally carries
`assignee`, `assignee_id` and `assignee_former` — for reminders the
responsibility ([Responsible for reminders](#responsible-for-reminders-v350)),
otherwise `null`, `null`, `false`; *(v3.6.0)* plus `assignee_deleted` (person
deleted, the name stays).

**Inherited *(v3.7.0)*.** Without a responsible person of their own, the four
fields carry the contract’s, otherwise the meter’s
([Responsible for meters and contracts](#responsible-for-meters-and-contracts-v370)),
plus additionally `assignee_source`: `own` (on the reminder), `contract`,
`meter`, *(v3.11.0)* `tenancy` or `null` (nobody). A reminder on a meter carries
`ref.utility` and `ref.meter_id`.

| Kind | inherits from |
|---|---|
| `reminder` | the reminder’s meter (`utility`, `meter_id`) |
| `cancel_by`, `term_end`, `price_guarantee_end`, `price_increase`, `bill_expected`, *(v3.11.0)* `contract_conflict`, *(v3.14.0)* `advance_plan_end` | contract, then meter (a group has no responsible person) |
| `reading_due`, `tank_reorder` | meter |
| `tenancy_statement_due`, `objection_deadline`, `co2_claim_deadline` | *(v3.11.0)* tenancy (`assignee_id`, `assignee_source: tenancy`), then its first heat meter (`meter_ids.heat[0]`, `meter`), otherwise nobody — `objection_deadline` from the tenancy of the statement, `co2_claim_deadline` from the tenancy of the year (the latest). Up to v3.10: nobody |

When ticked off (`POST /api/agenda/done`) the history entry carries the
responsibility as the snapshot `assignee`.

#### Bill expected *(v3.5.0)*

`bill_expected` (F1029): when a billing period of a real contract (not a
shadow contract) of a utility with bill checking (`supports_bill_check`: gas,
electricity, water, district heating — never heating oil, pellets, feed-in)
has ended and no recorded supplier’s bill covers it, the event is in the
agenda. Only the latest ended period per contract:

- **running** (also renewed): the last completed period after
  `billing_cycle_anchor_<utility>`, from the contract start; shorter than 60
  days → no event;
- **ended**: final bill from the last anchor date to the end (a renewed
  contract ends the day before the follow-on contract); if a follow-on contract
  with the same supplier continues without a gap, none.

Not for periods that ended more than 120 days ago
(`BillExpectedService::WINDOW_DAYS`: deadline 42 days plus a good eleven weeks;
after that the event disappears without a history entry), before the first
reading (or first period) or before an effective baseline date. A **matching** bill is
one on the meter, on a member of the group or on the group, without or with
this `contract_id`, whose `period_to` differs by at most 31 days from the end
of the period — then there is no event.

**Deadline** (`Countries::BILL_DEADLINE_DAYS`): only electricity and gas in
Germany, 42 days after the end (§ 40c(2) EnWG: six weeks after the billing
period or after supply ends); after that `overdue` with the title “… —
statutory deadline passed, ask the supplier”. District heating (§ 4(3) FFVAV)
and water (§ 24(1) AVBWasserV) have no deadline: `deadline: null`, never
`overdue`. Monthly billing (three weeks) and § 193 BGB are not modelled.

| Field | Value |
|---|---|
| `uid` | `bill_expected-<contract>-<period end>`; `occurrence` = `uid@<period end>` |
| `title_key` | `calendar.event.billExpected`, `…billOverdue`, `…finalBillExpected`, `…finalBillOverdue`; `params` `{label, provider, from, until}` (days as YYYY-MM-DD, in `title` in the language’s date format) |
| `date` | `deadline`, without a deadline the day after the end of the period |
| `ref` | `{utility, meter_id (meter or group), contract_id, period_from, period_until, final, deadline, overdue}` |
| `href` | `#/bill-check?utility=…&meter=…&from=…&until=…&capture=1` — bill check with this period and the recording section open |
| `can_mark_done` | yes — ticked off means “arrived without being recorded” (`reason` `activity.reason.billWithout`) |

When a bill is recorded (`POST /api/utility/{u}/bills`) or changed so that it
covers the period, a history entry `auto_done` with `reason`
`activity.reason.bill` and `ref.bill_id` is created; deleting or moving the
bill strikes it through and the event is open again.

### Customer rights *(v3.11.0)*

`GET /api/rights` returns the findings of the checks “Your rights as a
customer” (F1035): bill came late, advance payment clearly too high, price
change with special termination, bonus not credited, estimate despite your own
reading, metering charge above the cap, deadline of a fee assessment. They
exist only in a country with stored legal rules (today Germany, setting
`country`); otherwise `enabled: false` and no findings. Every finding names its
norms with source and date checked and is a note, not legal advice. Without a
filter all findings come, also those outside the window (`todo: false`, for the
bill check). *(v3.11.0, additive)* `bills_recorded`: number of recorded supplier
bills across all kinds; without a bill most checks have nothing to check, and the
recommendations page says so. Stability class B.

```json
{ "success": true, "data": {
  "enabled": true, "country": "DE", "today": "2026-11-17", "bills_recorded": 3,
  "findings": [
    { "id": "rights-bonus_missing-3f2a9c1e0b7d", "check": "bonus_missing", "severity": "warning",
      "utility": "strom", "meter_id": "m_strom_main", "contract_id": "c_strom_003", "bill_id": "b_3f9c0a1d2e4b",
      "date": "2026-10-20", "deadline": null, "remind_on": null, "amount_eur": 100.0,
      "facts": { "bonus_eur": 100.0, "bill_date": "2026-10-20" },
      "params": { "bonus_eur": 100.0, "bill_date": "2026-10-20" },
      "rules": ["de.enwg.41.4", "de.vz.bonus"],
      "norms": [ { "key": "de.enwg.41.4", "norm": "§ 41 Abs. 4 Satz 2 Nr. 6, Abs. 1 Satz 2 Nr. 5 EnWG",
                   "url": "https://www.gesetze-im-internet.de/enwg_2005/__41.html",
                   "checked_on": "2026-11-03", "status": "W" } ],
      "title_key": "rights.bonus_missing.title", "text_key": "rights.bonus_missing.text",
      "title": "…", "text": "…",
      "footer": "Note, not legal advice. Basis: § 41 Abs. 4 Satz 2 Nr. 6, Abs. 1 Satz 2 Nr. 5 EnWG (checked 03/11/2026). Help: …",
      "help": "Help: consumer advice centre (Verbraucherzentrale), energy arbitration board (Schlichtungsstelle Energie).",
      "letter": "complaint", "todo": true, "href": "#/bill-check?utility=strom&meter=m_strom_main" } ],
  "failed": [] } }
```

| Field | Meaning |
|---|---|
| `id` | stable: `rights-<check>-<12 hex>` from the check and what it refers to (utility, meter, contract, bill, plus a `key` of the check if there are several on one reference). Recommendation (`id`) and to-do (`uid`) carry the same ID |
| `check` | the check: `bill_late`, `advance_high`, `special_termination`, `bonus_missing`, `estimate_despite_reading`, `metering_cap`, `fee_notice_deadline` |
| `severity` | `info` or `warning` |
| `utility`, `meter_id`, `contract_id`, `bill_id` | reference; `meter_id` can be a meter group; what is missing is `null` |
| `date` | occasion (date of the bill, start of an advance payment, day of the price change, date of the assessment), never “today”; the done occurrence depends on it |
| `deadline`, `remind_on` | deadline (special termination, fee assessment) and from when it stands under “To do” (14 days before); otherwise `null` |
| `amount_eur` | the amount at stake (bonus, excess advance per instalment, metering charge above the cap) or `null` |
| `facts`, `params` | figures for text and letter (object); `params` are the placeholders of the texts, raw (days as YYYY-MM-DD) |
| `rules`, `norms` | keys of the legal rules and per rule `{key, norm, url, checked_on, status}`; `status` `W` (wording retrieved), `S` (secondary source), `G` (to be checked again) |
| `title_key`, `text_key`, `title`, `text` | catalogue keys and texts in the language of the request (days, amounts and percentages in its format) |
| `footer`, `help` | “Note, not legal advice. Basis: … (checked …).” with the oldest retrieval of the sources named; `help`: where to get help (for electricity and gas including the energy arbitration board) |
| `letter` | letter template the finding offers (`special_termination`, `advance_adjustment`, `estimate_query`, `complaint`, `objection`) or `null`. A letter is only drafted at the push of a button |
| `todo` | within the window: a deadline is still running, or the occasion is at most 120 days ago. Only then recommendation and “To do”. *(v3.12.0)* For a fee assessment without service until 7 days after the earliest end, with a later receipt until the latest end (the month from the fourth day after the receipt; `facts.soft_until`, also `params.soft_until`); during that time `facts.maybe_expired: true`, the letter stays, `facts.expired` only becomes `true` afterwards. `facts.known_basis`: `post` (fourth day after the notice date), `received` (“Received on” of the bill, after the fourth day) or `served` (service) |
| `href` | where to jump to in the app |

`failed` names checks that stopped with an error (`{check, error}`); the other
findings still come. Filters: `?utility=`, `?meter_id=`, `?contract_id=`,
`?bill_id=`, `?check=` compare exactly, `?todo=1` returns only findings within
the window. The Pages demo only knows the answer without filters.

**Recommendation and “To do”.** Every finding within the window is a
recommendation of the category `recht` (`GET /api/recommendations`: `id` = ID
of the finding, `evidence` with the reference, `check`, `finding_id`, `date`,
`deadline`, `amount_eur`, `letter`, `norms`, `footer`, `help`, `href`) and an
event of the [agenda](#get-apiagendadays90-v310) (`kind: rights`, `uid` = ID,
`ref` with the reference, `check`, `deadline`, `letter`, `amount_eur` and, as
long as the recommendation stands, `recommendation_id`; then, since v3.12.0,
`href` is the jump mark `#/todo?art=rec&rec=<id>`, otherwise the finding’s
target). Within the same `severity` the recommendations of the category `recht`
come first since v3.12.0. Hiding removes a
finding without a deadline from “To do”; for one with a deadline it holds at
least until the deadline, and the deadline stays in the calendar. Ticking off
(`POST /api/agenda/done`) applies to the occurrence on the occasion `date`.
Responsible is the contract’s person, otherwise the meter’s. Home Assistant
reports findings as items from “To do”, not additionally as a warning; the
annual report lists a finding among the dates only with a deadline.

#### Letter for a finding *(v3.11.0)*

`POST /api/letters/render` writes a letter for a finding that offers one
(`letter`), from a fixed template (F1036). The letter is always in German; it
names legal provisions only from the stored legal rules, and missing details
appear as a visible gap `[…]`. The app stores none of it (not even sender and
recipient); the route is also allowed with a read-only key. Stability class B.

```json
{ "finding_id": "rights-special_termination-3f2a9c1e0b7d", "format": "text",
  "sender": ["Erika Mustermann", "Musterweg 1", "12345 Musterstadt"],
  "recipient": ["Stadtwerke Musterstadt", "Postfach 12 34", "12345 Musterstadt"],
  "place": "Musterstadt", "refs": { "customer_number": "K-4711" },
  "extra": { "reading_value": 12345.6, "reading_date": "2026-11-30" } }
```

| Field | Meaning |
|---|---|
| `finding_id` | ID of the finding (`GET /api/rights`); unknown → `404` (`errors.letter.findingNotFound`) |
| `kind` | template; without it the finding’s. Another one → `422` (`errors.letter.notOffered`), unknown → `400` |
| `utility`, `contract_id` | *(v3.12.0)* instead of `finding_id`: a letter from the contract ([see below](#letter-from-the-contract-without-a-finding-v3120)) |
| `format` | `text` (default): JSON with `kind`, `subject`, `lines`, `text`, `gaps` (missing details), `form` (`text` text form is enough, `written` sign it), `norms`, `refs`, `paragraphs`, `defaults` (prefilled from contract, meter and finding), `finding` (title, text, footer, deadline in the request’s language). `pdf`: the file, DIN 5008 form B for a window envelope |
| `sender`, `recipient` | at most 6 lines of 60 characters each (list or text with line breaks); without `recipient` the contract’s supplier, *since v3.12.0* with its address `provider_address`; without `sender` *(v3.12.0)* the sender from the household (`letter_sender_name`, `letter_sender_address`), `[]` leaves it empty |
| `place` | town before the date; without it *(v3.12.0)* from the last line of the address of the sender in the letter (from `sender`, otherwise from the household) if it starts with a postcode. `sources.sender` names where the sender comes from: `household` (also when sent back unchanged), `request` (a different one from the request) or `null` (none) |
| `refs` | details for reference: `customer_number`, `contract_number`, `meter_serial`, `malo_id`, `supply_address`, `invoice_number`, `file_number`; without them from contract, meter and *(v3.12.0)* household (`letter_supply_address`), `""` leaves one out |
| `extra` | per template: `special_termination` `reading_value`, `reading_date`; `advance_adjustment` `amount_eur`, `reasons`; `estimate_query` `attach_photo`; `complaint` `note`; `objection` `confirm_objection` (required, otherwise `422` `errors.letter.confirmRequired`), `levy`, `reason`, `suspend`; `termination` `term_date`, `reading_value`, `reading_date` |

Templates: `special_termination` (termination because of a price change),
`advance_adjustment` (request to adjust the advance payment), `estimate_query`
(question about an estimate), `complaint` (bill came late, bonus missing,
metering charge), `objection` (objection to a fee assessment, only if the
notice of legal remedies names “Widerspruch”). Invalid input → `400`
(`errors.letter.fieldInvalid`, `errors.letter.formatInvalid`). In the Pages demo
only the first draft is precomputed. *(v3.15.0)* For `special_termination` and
`termination` the model carries `arrival` (`key`, `norm`, `url`, `checked_on`,
`status` of the rule on § 130 Abs. 1 Satz 1 BGB): the dialog uses it to say
that the letter has to arrive by the deadline. Only in a country with this rule
(Germany), otherwise the field is missing; the letter itself does not change.

#### Letter from the contract, without a finding *(v3.12.0)*

`POST /api/letters/render` also takes `utility` and `contract_id` instead of
`finding_id`; `kind` is then required. Rights as for a finding, nothing is stored.
There are two templates: `advance_adjustment` (request to adjust the advance
payment) and `termination` (termination at the next possible date, with no
provision and no legal statement; `form: written` only for district heating,
review no. 30). `GET /api/utility/{u}/contracts` and `…/contracts/{id}` name per
contract in `letters` what it offers:

| Contract | `letters` |
|---|---|
| electricity, gas, district heating, running | `advance_adjustment` (only in a country with legal rules), `termination` |
| water, running | `advance_adjustment`, without a provision (only in a country with legal rules) |
| starts later | `termination` (water: nothing) |
| offer, ended, other utilities | nothing |

Any other template → `422` (`errors.letter.notOffered`), explicitly for
`special_termination`, `complaint`, `estimate_query` and `objection`: they claim
something and only come from a finding. Unknown contract or utility → `404`
(`errors.letter.contractNotFound`). `model` carries `finding_id: null`,
`contract_id` and `rules` (are there legal rules for the country?).
`extra.amount_eur` is prefilled with the suggestion of the balance card if it shows
one, `extra.term_date` with the date according to the contract; otherwise a gap
remains. *(v3.12.0)* If the date is a gap, `term_gap` says why
(`{reason, cancel_by, end}`): `missed` (the deadline before the end has passed),
`renewed` (the contract runs on after its end), `no_notice` (no notice period
entered; `end` says whether an end is entered, and the dialog names only what
is missing), *(v3.13.0)* `basic_supply` (basic supply in Germany, electricity
or gas: the two weeks run from receipt of the letter, so the date is **always**
a gap, with or without end and notice period; up to v3.12 the letter named
today + 14 days when a past end was entered). `term_assumed` instead of
`term_gap`: the date would only follow from the assumption under § 32
AVBFernwärmeV.

#### New fields *(v3.11.0, additive)*

All optional; schema 1.8.0 stays, data without the fields stays unchanged, the
backup carries them. Empty (`null`, `""`) removes a value; an invalid value is
an error (`400`), not silently dropped.

| Where | Field | Values |
|---|---|---|
| bill | `received_on` | when the bill arrived, YYYY-MM-DD (`errors.bill.valueInvalid`) |
| bill | `invoice_number` | invoice number, text up to 80 characters (no surrounding spaces); reference in the letters; the inbox takes it over |
| bill | `reading_estimated` | `{start, end}`: the bill states the opening or closing reading as estimated |
| bill | `estimated_end_reading` | *(skeptic M5)* `{value, on}`: the estimated closing reading on the bill (`on` within the period or the day after, without it the end); not a reading, not in consumption. Create and update answer with `warnings: ["estimated_reading_backwards"]` and `estimated_reading_neighbor {date, counter}` if it lies above a later or below an earlier reading of yours; *(follow-up review)* likewise the inbox proposal (`estimate_backwards {date, counter}`) and `applied[]` after applying |
| bill | `items[].kind: metering`, `items[].basis`, `items[].vat_pct` | metering charge; `net` or `gross` as printed; VAT rate 0–30 |
| bill (water) | `notice` | fee assessment `{public_law, dated_on, served_on, remedy, file_number}`; `remedy` `objection`, `action` or `null`; `dated_on` required with `public_law`; `400` for another utility |
| contract | `supply_kind` | `basic` (basic supply) or `special` (special contract); missing = not stated (`errors.contract.valueInvalid`) |
| contract (gas, district heating) | `quantity_split` | *(v3.15.0, F1045)* `degree_days` or `days`: split at a price change; missing or empty = the country's default (`errors.contract.quantitySplitInvalid`, other types: 400) |
| every price list of a contract | `announced_on`, `vat_pct` per entry | date of the letter announcing the price (a unilateral change, not a staged price); VAT rate the price includes, 0–30 |
| every price list of a contract | `special_termination_until` per entry | “terminate by …” according to the letter, YYYY-MM-DD; if it lies before the day before the change, it is the deadline of the special termination (both in the text) |
| meter (electricity) | `metering_device`, `msb_basic` | `conventional`, `mme` (modern metering device) or `imsys` (smart metering system); `true` default metering operator, `false` freely chosen one (`errors.meter.valueInvalid`, also for another utility) |
| meter (feed-in) | `pv_kw` | power of the system in kW |
| reading | `reported_on` | reported to the supplier on, YYYY-MM-DD (`errors.reading.reportedOnInvalid`) |
| inbox | `schema_version` 7 | new fields on bill, price change and contract confirmation — [Inbox](#inbox-v370) |

### `GET /api/calendar.ics` *(v3.1.0)*

The same events as a subscribable calendar according to RFC 5545, without a
third-party service. Stability class A for the **shape** (all-day events, fields
below) and the **UIDs**; the texts may change with a translation. Setting it up
in Apple Calendar, Thunderbird and Google Calendar:
[Subscribe in your calendar](../anleitungen/kalender.md).

- Events of the next **365 days** (`/api/agenda` with `days=365`), all-day
  (`DTSTART;VALUE=DATE`, `DTEND` = next day), `TRANSP:TRANSPARENT` (blocks no
  time), `CATEGORIES` = kind in capitals.
- `UID:<kind>-<id>@<instance_id>`, e.g. `cancel_by-c_strom_003@et_3f9a1c0b7d2e4a61`.
  Forms: `reminder-<id>`, `reading-<utility>-<meter>`, `cancel_by-<contract>`,
  `term_end-<contract>`, `price_guarantee_end-<contract>`,
  `price_increase-<contract>-<date>`, `tank_reorder-<utility>-<meter>`, since
  v3.1.0 `tenancy_statement_due-<tenancy>-<period end>`,
  `objection_deadline-<statement>` and `co2_claim_deadline-<year>`, since
  v3.5.0 `bill_expected-<contract>-<period end>`. When a
  date is marked done, the next fetch shows the same event on the new date.
- *(v3.5.0)* A reminder with someone responsible carries
  `DESCRIPTION:Responsible: <name>` (text `calendar.assignee`; after the
  person was deleted possibly “former member”) — just the line, no
  notification. *(v3.7.0)* Inherited responsibility with an addition:
  `Responsible: <name> (via the contract)` or `(via the meter)`
  (`calendar.assigneeContract`, `…Meter`), *(v3.11.0)* tenancy deadlines
  `(via the tenancy)` (`calendar.assigneeTenancy`).
- *(v3.7.0)* **`?person=<id>`** (a person id like `u_3f9a1c2e`, otherwise 400
  `errors.assignee.unknown`): only events assigned to this person — own or
  inherited responsibility by id, a free name on a reminder if it matches
  theirs; deleted people and “former member” do not count. `X-WR-CALNAME`
  names the person (`calendar.nameFor`). Together with the calendar link:
  `…/calendar.ics?token=etk_…&person=u_…`.
- Advance reminder (`VALARM`, `TRIGGER:-P<n>D`) for dates, cancellation
  deadlines, contract ends, price guarantees, price increases and *(v3.11.0)*
  findings of “Your rights as a customer” with a deadline (`rights` with
  `ref.deadline`); `<n>` is `reminder_warn_days_before` (setting, default 14,
  `0` = none). The deadlines of the service charge statement and of the CO₂
  refund (v3.1.0) and notes without a deadline carry no advance reminder.
- *(v3.4.0)* Something **done** (`done` in the agenda) stays in the calendar
  with the same UID, `SUMMARY` starts with “✓ ”, a `VALARM` is dropped.
- `REFRESH-INTERVAL;VALUE=DURATION:PT12H` and `X-PUBLISHED-TTL:PT12H`: calendars
  ask again every 12 hours. `X-WR-CALNAME` is the calendar’s name.
- Texts in the **default language of the installation** — calendars send no
  language.
- Response headers `Content-Type: text/calendar; charset=utf-8`,
  `Cache-Control: private, max-age=900`; lines over 75 bytes are folded, CRLF.

```text
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//Energietracker//Kalender//EN
CALSCALE:GREGORIAN
METHOD:PUBLISH
X-WR-CALNAME:Energietracker: deadlines and dates
REFRESH-INTERVAL;VALUE=DURATION:PT12H
X-PUBLISHED-TTL:PT12H
BEGIN:VEVENT
UID:cancel_by-c_strom_003@et_3f9a1c0b7d2e4a61
DTSTAMP:20261007T071502Z
DTSTART;VALUE=DATE:20261130
DTEND;VALUE=DATE:20261201
SUMMARY:Electricity: last day to cancel (Musterstadt Utilities)
CATEGORIES:CANCEL_BY
TRANSP:TRANSPARENT
BEGIN:VALARM
ACTION:DISPLAY
DESCRIPTION:Electricity: last day to cancel (Musterstadt Utilities)
TRIGGER:-P14D
END:VALARM
END:VEVENT
END:VCALENDAR
```

**Access.** Without sign-in open like every route. With sign-in: a session or an
API key in the header; for calendar apps a key with scope `calendar` in the
link — `…/api.php/api/calendar.ics?token=etk_…`. Only this scope counts in the
link (see [Sign-in](#sign-in-v260-opt-in)). The interface creates it under
To do → Dates → “Subscribe in your calendar”; it can be revoked under
Connections → Keys.

### `GET /api/summary` *(v3.1.0)*

Key figures for Home Assistant and scripts in one flat response: one request
for all sensors instead of `consumption`, `contract-status` and `forecast` per
meter. Stability class A with its own version number `summary_version` (today
`1`): **every key is always present** — with a value or `null` —, new ones are
only added, and the number only rises with a breaking change.

| Parameter | Meaning |
|---|---|
| `utility` | only this utility |
| `meter` | only this meter — internal ID or alias (`external_id`) |

```json
{ "success": true, "data": {
  "summary_version": 1,
  "instance_id": "et_3f9a1c0b7d2e4a61",
  "generated_at": "2026-10-07T09:15:02+02:00",
  "app_version": "3.1.0",
  "currency": "EUR",
  "meters": [
    { "key": "strom.m_strom_main", "utility": "strom", "meter_id": "m_strom_main",
      "external_id": "stromzaehler_haus", "name": "Main electricity meter",
      "unit": "kWh", "consumption_unit": "kWh", "role": "household", "is_sub_meter": false,
      "last_reading_date": "2026-09-30", "last_counter": 48211.4,
      "days_since_reading": 7, "reading_due": false,
      "month_to_date": { "value": 61.2, "estimated": true },
      "year_to_date":  { "value": 2318.7, "estimated": true },
      "contract": { "contract_id": "c_strom_003", "provider": "Musterstadt Utilities",
        "tariff_name": "Basic electricity", "working_price_ct": 29.8, "base_price_month": 12.5,
        "advance_month": 78, "suggested_advance": 74, "balance": -41.3,
        "projected_end_balance": -52.9, "verdict": "refund", "balance_as_of": "2026-10-07",
        "period_end": "2027-03-31", "period_last_day": "2027-03-31",
        "cancel_by": "2027-02-28", "days_to_cancel": 144,
        "price_increase_from": null },
      "forecast_12m": { "value": 3120.4, "cost": 1080.55, "low": 2890.1, "high": 3350.7 },
      "tank": null,
      "capture": "counter",
      "utility_label": "Electricity",
      "group_contract": null,
      "group_forecast_12m": null }
  ],
  "pv": { "autarky_pct_ytd": null, "self_consumption_pct_ytd": null, "strom_saldo_ytd": null },
  "agenda": { "due": 1, "overdue": 0,
              "next": { "kind": "reminder", "date": "2026-10-15", "title": "Test smoke alarms" } },
  "warnings": 0
}}
```

| Field | Meaning |
|---|---|
| `instance_id` | identifier of this installation (`et_` + 16 hex digits), created on first use in `data/instance.json`. The calendar builds its UIDs from it; scripts use it to tell several installations apart. Deliberately **not** in the backup — otherwise two installations would share it after a restore |
| `currency` | currency of the amounts (setting, not converted) |
| `meters[]` | one entry per meter in service of the active utilities |
| `pv` | self-sufficiency and self-consumption rate (%) and electricity balance of the current year, otherwise `null` |
| `agenda` | `due` = entries under “To do”, `overdue` = of these overdue or urgent, `next` = next date or deadline (`kind`, `date`, `title`) or `null`; since v3.4.0 each without what is done; since v3.5.0 `bill_expected` counts too (overdue after the statutory deadline, `next` with its date) |
| `warnings` | number of unconfirmed suspect readings (Home Assistant) |

Per meter:

| Field | Meaning |
|---|---|
| `key` | `<utility>.<meter_id>` — unique, basis of the Home Assistant template |
| `external_id` | alias for Home Assistant or `null` |
| `unit`, `consumption_unit` | unit of the meter reading and of the consumption (m³ and kWh for gas) |
| `role`, `is_sub_meter` | the **effective** role of the meter — without a stored role the utility’s default role (for instance `household`), `null` only for utilities without roles —, sub-meter yes/no |
| `last_reading_date`, `last_counter`, `days_since_reading` | last valid reading (without suspect and planned ones). For a meter with consumption per period: `last_reading_date` = end of the last period, `last_counter` `null`, the days counted from that end |
| `reading_due` | reading or next period older than `alert_days_since_reading` (cumulative meters only) |
| `last_change_date`, `days_since_change` | *(v3.14.0, additive)* day of the last change of the reading (the first reading with today’s value, without suspect and planned ones, as of the reference day) and the days since; `null` without meter readings (period, delivery, no reading). The note `reading_stale` counts the same number |
| `capture` | *(v3.1.0)* way of recording: `counter` (meter readings) or `period` (consumption per period) |
| `utility_label` | *(v3.9.0)* name of the utility in the language of the request (without `X-ET-Language` that of the installation), for example “Electricity” |
| `month_to_date`, `year_to_date` | consumption of the current month and year in `consumption_unit`, `estimated: true` = contains estimated days; `null` without data in the year. *(v3.13.0)* `year_to_date` is the sum of the unrounded daily sections, rounded only at the end (two readings 2,000 kWh apart give 2,000 kWh, not the sum of months rounded to 0.1). *(v3.15.1)* If the contract splits the year by degree days (heating gas), `year_to_date` follows this split, like `kwh` of the current billing year; `month_to_date` remains the monthly value (column “Consumption”). In January the two can therefore differ |
| `contract` | current contract (utilities with contracts), otherwise `null`: prices and advance payment, `balance` and `projected_end_balance` with the sign of `contract-status` (positive = additional payment, for feed-in = payout), `verdict`, `period_end`, *(v3.7.0, additive)* `period_last_day`, `cancel_by`, `days_to_cancel`, `price_increase_from`. *(v3.10.0, additive)* `projected_end_balance_total` is always filled: the expected balance of the whole bill as on the balance card, i.e. the sum `settle_balance` if one bill settles several contracts (a tariff change with the same supplier), otherwise the same value as `projected_end_balance`; `projected_end_balance` stays the value of the contract. The Home Assistant template carries both as attributes of the balance sensor. For a contract with a maintained end date `period_end` is that end (inclusive), otherwise the settlement date of the next bill — the **first day of the next period**; it stays that way for existing sensors. `period_last_day` is always the **last day** of the period: the end itself or the day before the settlement date (settlement date 01-09: `period_end` 2027-09-01, `period_last_day` 2027-08-31). Since v3.4.0 `cancel_by` and `days_to_cancel` are `null` when the contract has no dated deadline (renewing, open-ended, cancellable at any time — up to v3.3 it said “today” every day) or a follow-on contract continues without a gap. *(v3.13.0)* Exception: district heating in its extension under § 32 AVBFernwärmeV (`notice_basis: renewal_term`) has a dated deadline; it is given there |
| `forecast_12m` | forecast of the next twelve months: `value` in `consumption_unit`, `cost` (`null` for generation only), `low`/`high` = annual band; `null` for heating oil/pellets or without a valid forecast. *(v3.13.0, additive, only when true)* `price_missing: true` when a contract without a unit price applies in one of the months: `cost` is then not consumption costs. *(v3.13.0)* On a register billed by a group contract that is the group contract when it has no unit price for this register; the forecast months of the register carry it as `contract_id`. *(v3.14.0, additive, only when above 0)* `price_missing_days`: days without a unit price in partial months of the twelve months (`cost` has an amount there, the days without a price at the last known price). *(v3.15.0, additive, only when above 0)* `price_assumed`: months of the twelve that use an assumed price with a contract with prices per month (the same month of the latest year with a price, otherwise the last price) |
| `contract.price_months` | *(v3.15.0, additive, only when set)* contract with prices per month: the months of the balance without their own monthly price as in the contract status (`carried` until today, the current one with `running`; `assumed` until the bill). The overview names them at the answer “Is my advance enough?” |
| `contract.price_missing` | *(v3.13.0, additive, only when true)* the current contract has no unit price (or only from a day after the start of the balance): `balance` and the expected balances are just standing charge and advance payments. The overview then says “Price missing” instead of “back”. *(v3.14.0)* If the price is missing on only part of the days of a month, the month counts, and the field is then absent (as on `contract-status`) |
| `contract.price_missing_days` | *(v3.14.0, additive, only when above 0)* days without a unit price in partial months of the balance (contract status `price_missing_days`; if one bill settles several contracts, those of all parts like `projected_end_balance_total`): `balance` and the expected balances count them without consumption costs and are therefore too favourable. `verdict` stays as with `price_missing` |
| `contract.projection_missing` | *(v3.13.0, additive, only when set)* `too_few_readings` as on the contract status: no usable measured consumption yet; **`balance`**, `projected_end_balance`, `verdict` and `suggested_advance` are then `null`. `balance` would be standing charge minus advance payments against a consumption of zero since the last reading; the balance card does not show it either, the integration reports “unknown”. On the contract status `current_balance` stays |
| `tank` | heating oil/pellets: `stock`, `capacity`, `unit`, `percent`, `estimated_from`; otherwise `null` |
| `group_contract` | *(v3.9.0, additive)* when the meter is billed through the running contract of its group: `group_id`, `name` (of the group) and `contract` in the same shape as above; otherwise `null`. `contract` stays `null` on a member without a contract of its own. Balance and advance payments belong to the group: whoever sums over meters counts them once per `group_id` |
| `group_forecast_12m` | *(v3.13.0, additive, last key of the entry)* with `group_contract`, the forecast of the group in the same shape as `forecast_12m` plus `group_id`: quantity of the registers together, costs including the standing charge; otherwise `null`. `forecast_12m` of the register stays without standing charge and advance payment. Whoever sums over meters counts `group_forecast_12m` once per `group_id` instead of the registers’ `forecast_12m` |
| `contract.payouts_received`, `.payouts_open`, `.payouts_open_at_settle` | *(v3.13.0, additive)* feed-in only, otherwise `null`: payouts received in the billing year, outstanding to date (`balance` − received) and outstanding at settlement (`projected_end_balance` − received) — [Feed-in payouts](#feed-in-payouts-v3130). `balance` and `projected_end_balance` stay the claim without payouts. *(v3.15.0, #128, changed)* With an advance plan at the feed-in contract, `balance` and `projected_end_balance` are the outstanding amount (remuneration minus advances), no longer the whole claim; without a plan as before. Plus `contract.payouts_paid_to_date` (additive, only with a plan): “Already paid out” as on the balance card, the advances paid up to today (by the 15th for the previous month) plus `payouts_received` (which only counts payouts outside the plan). *(v3.15.1, #136)* `contract.feed_in_outlook_missing` (additive, only when true): not enough measured yet for an expectation; `projected_end_balance`, `projected_end_balance_total`, `verdict` and `payouts_open_at_settle` are `null`, the integration reports “unknown”, `balance` stays |
| `price` | *(v3.15.0, additive, F1048)* prices of the day for the Home Assistant energy dashboard and the next change, see [Prices for the energy dashboard](#prices-for-the-energy-dashboard-v3150); `null` for utilities without contracts (PV generation, heat) and for heating oil/pellets |
| `group_contract.price` | *(v3.15.0, additive)* at the group contract the same block for the group’s device: only `base_price_day` (once per group), the unit prices stay with the registers |

#### Prices for the energy dashboard *(v3.15.0)*

Home Assistant calculates costs itself: the quantity from its own energy sensor times the price valid at the moment of the
change. `price` provides this price per meter or register from the contracts, calculated like the month rows, and the next
change. The Home Assistant integration turns it into sensors and switches exactly at midnight.

```json
"price": {
  "working_price": 0.305, "working_price_m3": null, "gas_factor": null, "base_price_day": 0.4,
  "drinking_water_price": null, "wastewater_price": null,
  "contract_id": "c_1a2b3c4d", "assumed": false,
  "next": { "date": "2027-01-01", "at": "2027-01-01T00:00:00+01:00",
            "working_price": 0.32, "working_price_m3": null, "gas_factor": null, "base_price_day": 0.4,
            "drinking_water_price": null, "wastewater_price": null } }
```

<!-- doc-claim: dashboard-price -->
| Field | Meaning |
|---|---|
| `working_price` | unit price in the main unit of the currency (`currency`) per `consumption_unit`, gross as entered: 30.5 ct/kWh is `0.305`. For the feed-in the tariff paid. On a register of a group contract the price of this register. Water: drinking water plus wastewater when the wastewater follows the quantity of this meter (basis `trinkwasser` or `trinkwasser_minus_abzug`); with a separate wastewater meter drinking water only. *(v3.15.0)* A **deduction meter** (garden, in `abzug_meter_ids` of a contract with basis `trinkwasser_minus_abzug`) without a contract of its own: only the drinking water price from the main meter’s contract of the day, `base_price_day` and `wastewater_price` stay `null`, `contract_id` is the main meter’s contract |
| `working_price_m3`, `gas_factor` | gas only: unit price per m³ (`working_price` × factor of the day) and the factor z × Hs in kWh/m³; otherwise `null` |
| `base_price_day` | fixed costs per day: standing charge per month (district heating with capacity and metering price, minus § 14a module 1; water with wastewater and rainwater) divided by the days of the month, as the app calculates day by day. `null` on a register of a group contract, the group carries it once (`group_contract.price`) |
| `drinking_water_price`, `wastewater_price` | water only: the two parts per m³; on a deduction meter only `drinking_water_price` *(v3.15.0)* |
| `contract_id`, `assumed` | contract of the day; `assumed: true` when it runs on after its end without notice |
| `next` | the first day after today (up to 400 days) on which a value changes: new price, contract, factor or a month of a different length (`base_price_day`); `at` is midnight at the start of that day in the installation’s time zone, with offset. Same keys as above; `null` without a change |

Without a contract on the day the values are `null`. Not included: the price per reading as a fallback, the time-variable
grid fee within the day (§ 14a module 3) and credits from direct marketing. The AI reads the same values in `get_overview`
(`dashboard_price`).
<!-- /doc-claim -->

**Access.** Open without sign-in. With sign-in an API key with scope `read` as
`Authorization: Bearer etk_…` (the ingest token `et_…` does not work here).
Response header *(v3.14.0)* `Cache-Control: private, no-cache` with an `ETag`
from the state of the data and the code, the language and the selection: the
browser asks before every view and gets `304 Not Modified` without a change,
and the new answer after every change (sample household, backup, start over, a
reading). Without a usable state (just changed, `ET_CACHE=off`) no `ETag`. Up
to v3.13 `private, max-age=300`: afterwards the overview showed the previous
state for up to five minutes. `agenda.next.title` is in the default language of the
installation unless the request sends `X-ET-Language`. Template for Home
Assistant:
[Home Assistant, step 5](../anleitungen/home-assistant.md#step-5--values-back-to-home-assistant).

### `GET /api/todo` *(v3.9.0)*

The “To do” list for a sensor in Home Assistant and for scripts
([#36](https://github.com/Bingerminger/energietracker/issues/36)). The source
is the [agenda](#get-apiagendadays90-v310) events with `due_now`, without what
is done. Every due event counts, whatever its kind: a new kind counts without
any change to sensors. Three due readings are three items (the overview
combines them in one line). Stability class A with its own version number
`todo_version` (today `1`).

```json
{ "success": true, "data": {
  "todo_version": 1,
  "instance_id": "et_3f9a1c0b7d2e4a61",
  "generated_at": "2026-11-03T08:00:04+01:00",
  "count": 2,
  "overdue": 1,
  "next": { "uid": "reminder-r_1a2b", "kind": "reminder", "title": "Check smoke detectors",
            "date": "2026-11-01", "severity": "overdue", "href": "#/todo/dates" },
  "items": [
    { "uid": "reminder-r_1a2b", "kind": "reminder", "title": "Check smoke detectors",
      "date": "2026-11-01", "severity": "overdue", "href": "#/todo/dates" },
    { "uid": "reading-strom-m_strom_main", "kind": "reading_due", "title": "Electricity: take a meter reading (Main meter)",
      "date": "2026-11-03", "severity": "due", "href": "#/zaehlerstaende?meter=m_strom_main" }
  ],
  "soon": 1,
  "next_upcoming": { "uid": "reminder-r_3c4d", "kind": "reminder", "title": "Boiler service",
                     "date": "2026-11-05", "severity": "upcoming", "href": "#/todo/dates" }
}}
```

| Field | Meaning |
|---|---|
| `count` | number of due items (the state of the sensor) |
| `overdue` | of which overdue or urgent (as `agenda.overdue` in `/api/summary`) |
| `next` | the first item of the order, otherwise `null` |
| `items[]` | the items, at most 50: overdue, then urgent, then due; within that by date, then by kind and `uid`. Per item `uid`, `kind` (kind as in the agenda), `title` (in the language of the request, without `X-ET-Language` that of the installation), `date`, `severity`, `href` (jump into the app) |
| `soon` | *(v3.10.0)* number of events that are not due yet and become due in the next days: date from today up to today plus `reminder_warn_days_before` (default 14), without what is done. Not counted in `count` |
| `next_upcoming` | *(v3.10.0)* the next event that is not due yet (date from today, also beyond the lead time, in the calendar up to one year ahead), otherwise `null`; fields as in `items[]`. On the same date by kind, then `uid` |
| `instance_id` | ID of this installation, as in `/api/summary` |
| `items[].occurrence` | *(v3.15.0, additive)* the occurrence a tick applies to (`uid@anchor`, as in the agenda); goes back with `POST /api/todo/done` |
| `items[].can_mark_done` | *(v3.15.0)* whether the item can be ticked off, as in the app |
| `items[].done_means` | *(v3.15.0)* what ticking off means, otherwise `null` (see [Ticking off](#post-apitododone-v3150)) |
| `items[].done_hint` | *(v3.15.0)* the same as a sentence, in the language of the request; for items without a tick “Clears itself in the app once the data fit.” |

**Access** as for `/api/summary`: open without sign-in, with sign-in an API key
with scope `read` (or `read_todo`). Template:
[Home Assistant → “To do” sensor](../anleitungen/home-assistant.md#to-do-sensor-v390).

### `POST /api/todo/done` *(v3.15.0)*

<!-- doc-claim: todo-done -->
Tick off one item of “To do”, for the to-do list of the integration in Home Assistant
([#83](https://github.com/Bingerminger/energietracker/issues/83)). Stability class A. Body `{uid, occurrence}`, both
from `GET /api/todo`; without `occurrence` `400` `errors.todo.occurrenceMissing`, so that a repeated call never ticks
off a later occurrence. It works **like ticking off in the app**:
an entry in the history, undo in the app under To do → History. The item is done **today**, without a note and without a
receipt; the cancellation deadline is only ticked off as done through the interface, never as “cancelled”.

The kinds that can be ticked off by hand in the app can be ticked off. `done_means` says what ticking off means:

| `done_means` | kinds | ticking off means |
|---|---|---|
| `done` | appointment, cancellation deadline, end of contract, price increase, reorder the tank, objection deadline, CO₂ refund, your rights as a customer, *(v3.15.0)* climate normal of the samples (the location is right) | done |
| `bill_without_entry` | `bill_expected` | the bill arrived, it will not be recorded |
| `not_read` | `price_change_reading` | no reading is taken at the price change |
| `standing_ok` | `reading_stale` | the reading is right to stand still, for this gap |
| `readings_stay` | `reading_catchup` | the readings stay |
| `not_now` | `level_shift` | not now |
| `price_unchanged` | `new_year_price` | the price stays the same in the new year |

Answer `201` `{todo_version: 1, uid, occurrence, activity_id, duplicate: false}`; already done `200` with
`duplicate: true` (an appointment moves to its next day when ticked off; a second call with the old occurrence then
gets `409`). Errors as when ticking off in the app: `404` `errors.activity.eventNotFound`, `409`
`errors.activity.occurrenceChanged` (another occurrence by now, for example a new date), `422`
`errors.activity.notManual` (clears itself from the data), `400` for a list instead of a text.

**Access:** open without sign-in. With sign-in a key with scope `read_todo` (“Read and tick off”) or one with write
access, or a session. A `read` key gets `403` `errors.auth.readOnlyKey`; the scope `read_todo` opens no other writing
route (not `POST /api/agenda/done` and not undo either). The history names the key; without sign-in “Home Assistant”
when the request carries the identifier of Home Assistant (`User-Agent` `HomeAssistant/…`), otherwise nobody.
<!-- /doc-claim -->

### `GET /api/calendar` *(v3.15.0)*

<!-- doc-claim: calendar-json -->
The calendar for Home Assistant as JSON ([#83](https://github.com/Bingerminger/energietracker/issues/83)), stability
class A with `calendar_version` (today `1`); every key is always there. Period as for the subscription: today up to
`?days=` days ahead (default 365, 0 to 730), plus what is overdue. Texts in the language of the request.

- **`events`** — the entries of the [calendar subscription](#get-apicalendarics-v310) with a **date of their own**, from
  the same source and with the same UID: appointments, deadlines and key dates, the reading that is not due yet. Hints
  that always stand on “today” (reading stands still, catch-up consumption, reorder the tank, contracts contradict each
  other, heating limit, check a reading, duplicate reading, hint at the baseline break, climate normal of the samples, damaged receipt, the
  reading that is due and rights without a deadline) are only in “To do”. Per entry `uid`, `kind`, `date`, `end` (the next day, all-day),
  `title`, `done` (done entries stay), `description` (responsibility, sentence at the date, otherwise `null`), `href`.
- **`payments`** — the **advance payments** (`kind: advance_payment`), only here, not in the subscription, not in the
  agenda and not for the AI. Per contract (group contracts too, no offers) of the utilities with advance payments (gas,
  electricity, water, district heating; not the feed-in), as long as the contract applies on that day (also when it runs
  on). The day comes from the plan (rhythm, named dates) or, with “full payment on the due day”, from the setting. With
  the default “pro rata by day” a monthly plan has no day: then the due day `advance_due_day` applies (default the 1st)
  and the payment carries `assumed: true`, as do payments the app assumes in the rhythm after a short plan. Per payment
  `uid` (`advance_payment-<contract>-<day>@<instance>`), `kind`, `date`, `end`, `title` (“Gas: advance payment €100.00
  (…)”), `done` (always `false`), `description` (why assumed, otherwise `null`), `amount`, `assumed`, `utility`,
  `contract_id`.
- `name`, `payments_name` — the names of the two calendars, `days`, `instance_id`, `generated_at`.

**Access** as for `/api/todo`: open without sign-in, with sign-in a key `read` or `read_todo`. The calendar key
(`calendar`) does not apply here. Energietracker before 3.15.0 answers `404`; the integration then shows a repair “too old
for calendars and to-do lists”.
<!-- /doc-claim -->

### Notifications to Home Assistant *(v3.9.0)*

`GET /api/homeassistant/notify` returns the state, `PATCH` saves (admins only),
`POST /api/homeassistant/notify/test` sends a test message (admins only).
Class C. Webhook ID and token never come back, only `has_webhook` and
`has_token`; they are in `data/ha_notify_secret.json` (mode 0600), not in the
settings and not in the backup.

```json
{ "success": true, "data": {
  "enabled": true, "target": "webhook", "url": "http://192.168.178.10:8123",
  "service": "persistent_notification.create",
  "events": ["reminder", "deadline", "warning", "document"], "hour": 8,
  "has_webhook": true, "has_token": false, "supervisor_available": false,
  "complete": true, "ready": true,
  "targets": ["supervisor", "webhook", "token"], "all_events": ["reminder", "deadline", "warning", "document"],
  "last": { "at": "2026-11-03T08:00:05+01:00", "ok": true, "status": 200, "error": null, "category": "deadline" },
  "daily_on": "2026-11-03", "sent_count": 12
}}
```

| `PATCH` field | Meaning |
|---|---|
| `enabled` | switch; switching on only works with a complete destination (otherwise `400` `errors.haNotify.incomplete`) |
| `target` | `supervisor` (app in Home Assistant, `SUPERVISOR_TOKEN`), `webhook` or `token` |
| `url` | Home Assistant address without a path; in the home network `http://` or `https://`, outside only `https://` |
| `webhook_id` | 8 to 200 characters from letters, digits, `-`, `_`; a whole address `…/api/webhook/<id>` is shortened; empty = keep |
| `token` | long-lived token from Home Assistant (a copied `Bearer ` is dropped); empty = keep |
| `clear_webhook`, `clear_token` | `true` deletes the secret |
| `service` | `persistent_notification.create` or `notify.<name>` (not `notify.send_message`) |
| `events` | subset of `reminder`, `deadline`, `warning`, `document` |
| `hour` | hour (0 to 23) from which the daily check runs |

The test message answers `200` with `{ok, status, error, target}`; `error` is
`incomplete`, `url`, `dns`, `address` (link-local, blocked), `insecure`
(public address without `https://`), `timeout`, `network`, `http` (then
`status` from Home Assistant), *(v3.13.0)* `redirect` or `noTransport`;
*(v3.10.0)* if the connection
fails because of the certificate, the kind instead of `network`: `tlsIssuer`
(issuer unknown), `tlsName` (certificate does not match the address),
`tlsExpired`, `tlsFile` (root certificates not readable) or `tlsOther`. With
`redirect`, Home Assistant redirects to another address (`status` such as
`307`); `location` names scheme, host and port of the target, without a path,
and is then in `last` too. Energietracker does not follow the redirect. When what is sent:
[Home Assistant, step 6](../anleitungen/home-assistant.md#step-6--notifications-to-home-assistant-v390).

### Done with history *(v3.4.0)*

Notices can be marked as done — by hand or by themselves from the data — and a
history records what was done when and by whom
([guide](../anleitungen/hinweise-erledigen.md), pot
[`activity`](datenmodell.md#history-of-done-notices-activityjson-v340)).
`/api/activity` and `POST /api/agenda/done` are stability class C; the new
fields in the agenda and `contract-status` belong to their class B.

**Follow-on contract (`contract-status`, additive).** Per contract
`successor`: `null` or `{contract_id, provider, start, gap_days}` — the next
real contract of the same meter or group (no shadow contract) that starts later
and does not end before this one. `provider` falls back to the tariff name.
`gap_days` = days without a contract between end + 1 and the start, `0` =
without a gap (also when they overlap); a contract that renews or has no end
runs until the follow-on contract, so there it is always `0`. With
`gap_days: 0`, `should_remind` is `false`, `remind_stage` `0` and
`cancel_missed` `false` — recommendation R6, the notices in the analysis and
“Cancel by” go away. With a gap the reminder stays; the R6 text names the gap.
*(v3.11.0, additive)* `gap_covered: true` if the contract renews without
cancellation (`auto_renews` not `false`): the renewal then fills the gap, and R6,
timeline and overview name the follow-up contract instead of “… days without a
contract”.
*(v3.11.0 follow-up review, additive)* `renewal_term` `{until, cancel_by}` or
`null`: district heating in Germany, fixed term, renews, no notice period
entered — the five-year extension under § 32 AVBFernwärmeV that follows without
cancellation; `cancel_by` is then the end minus nine months (*v3.13.0* for an
end on the last day of a month the last day of a month, legal sources no. 52),
and once it has
passed, `switch_date` is the day after `renewal_term.until`. `notice_basis` new
`basic_supply`: extended basic supply (electricity, gas), cancellable any time
with two weeks’ notice, `switch_date` = today + 15 days, `cancel_by` `null`.
Extended with a follow-up contract: `notice_basis` `renewed`, `switch_date` = its
start (no end of an extension).
*Changed value:* `remind_basis` is `cancel_by` only for a dated deadline; a
fixed-term contract that can be cancelled at any time (`notice_mode`
`month_end`/`any_day`) reminds of its end (`end`) instead of “cancel by today”
every day.

**Agenda (additive).**

| Field | Meaning |
|---|---|
| `title_key` | catalogue key of the title (with `params` it can be rendered in any language) |
| `occurrence` | `uid@anchor`: a contract its end or `renewed`/`open`, a tank the last delivery (`none` without), a reminder `next_due`, a reading the last reading, tenancy deadlines their date. A tick applies to this occurrence; if the anchor changes, the notice is open again |
| `can_mark_done` | can be ticked off by hand: `reminder`, `cancel_by`, `term_end`, `price_increase`, `tank_reorder`, `objection_deadline`, `co2_claim_deadline`, since v3.5.0 `bill_expected` — and not done yet |
| `done` | `null` or `{auto, on, by, activity_id, note, reason, successor_id}` (fields without a value are left out). `auto: true` with `reason {key: "activity.reason.successor", params: {provider, date}}` = follow-on contract without a gap |

Contracts that renew or have no end, and fixed-term contracts that can be
cancelled at any time, no longer have a `cancel_by` event (`switchTiming` still
returns “today” there for switch planning). R6 and `r_price_increase` and R5
carry the additive `evidence.contract_id`, `evidence.deadline` (deadline,
contract end or day of the increase) and `evidence.anchor` (last delivery).
Ticked off by hand they no longer appear for that occurrence. *(v3.10.0,
additive)* R4 (statistical anomaly) at a parent meter checks its own
consumption and carries `evidence.without_submeters` (names of the sub-meters
left out).

**`POST /api/agenda/done`** `{uid, occurrence?, done_on?, note?, attachment_id?, cancelled?}`

- `uid` from the agenda (window 730 days); `occurrence` optional as a check —
  if it differs, `409` `errors.activity.occurrenceChanged`.
- `done_on` a calendar day, not in the future (default today); `note` up to
  500 characters; `attachment_id` an existing receipt (upload with
  `kind=other`, reference type `activity`).
- `cancelled: true` on `cancel_by`: sets `auto_renews: false` on the contract
  (undo restores it).
- A reminder goes through `ReminderService::markDone` — like
  `POST /api/reminders/{id}/done` (next due date, `last_done`).
- Response `201` `{activity_id, entry, event}`; already done `200` with
  `duplicate: true` and the existing entry. `404`
  `errors.activity.eventNotFound`, `422` `errors.activity.notManual`
  (`reading_due`, `tenancy_statement_due`, `price_guarantee_end`).

**Automatic entries** (`action: "auto_done"`, `reason`): a follow-on contract
without a gap created or changed (the predecessor still runs or renews;
`subject.kind: "contract"`, `ref.successor_id`; deleting or changing the
follow-on contract strikes it through), a reading recorded — **only if
`reading_due` was due** and the reading is newer than the last one, otherwise
the daily Home Assistant ingest would fill the history —, a delivery with low
stock, a service-charge statement for the open period. `by` is the acting
person or key, for the ingest `{type: "integration", name: "home_assistant"}`,
for evcc `name: "evcc"`, without sign-in `{type: "auto", reason}`. Since
v3.5.0 also: a new period on meters with consumption per period (like a
reading, only when due; `reason` `activity.reason.period` with `from`, `to`), a
recorded supplier’s bill for an expected bill (`activity.reason.bill`,
`ref.bill_id`).

**Changed *(v3.5.0)*** (`action: "updated"`): a changed service-charge
statement (`PATCH /api/tenancies/{id}/statements/{sid}`) appears as
`subject.kind: "tenancy_statement"`, `title_key` `activity.changed.statement`
in the history — as proof only, it clears nothing and cannot be undone. If only
the change closes the open period, the entry is the `auto_done` for
`tenancy_statement_due` instead (never both); if the change reopens it, that
clearing is struck through. Unchanged statements create no entry.

**Responsible *(v3.5.0)*.** When a reminder is done the entry additionally
carries `assignee`: `{name, id?}` as a snapshot or `{former: true}` after
“former member”.

**`GET /api/activity`** — list of entries (fields in the
[data model](datenmodell.md#history-of-done-notices-activityjson-v340)),
newest first by `done_on`, then `recorded_at`. Filters `from`, `to` (`400`
`errors.activity.dateInvalid` for an invalid day), `by`, `kind`, `ref`,
`limit`. Read keys may read.

**`POST /api/activity/{id}/undo`** — sets `undone {at, by}` and restores what
`revert` names (reminder: `next_due`, `active`, `last_done`; cancellation:
`auto_renews`; hiding: show the recommendation again), as long as the state is
still the one after it was done. Response: the entry with `reverted`
(`true`/`false`). A second undo changes nothing. `404`
`errors.activity.notFound`. *(v3.13.0)* A change made by the AI (`by.via: "mcp"`)
carries `revert: {type: "records", changes, also?, proposal_id?}` — for every record it
touched, the state before and after. Undo puts each back to the state before (created ones
deleted, changed ones as before, on the document status, applied items and assignment) and
strikes through the entries in `also`; only as long as every record is still the state
after the change, otherwise `409` `errors.activity.undoChanged` with `detail.changed` and
nothing changes. `detail.changed` names the changed records as `file#id` (such as
`strom/readings.json#…`, at most 20) *(v3.14.0; up to v3.13 it was missing from the body and a
header `changed: Array` came instead)*. Changes from before v3.13.0 (without `revert`) stay `409`
`errors.activity.undoNotPossible`. The undo shows up in the AI access log
(`result: "undone"`); another `apply_proposal` of the same proposal reports
`errors.mcp.proposal.undone`. Members may undo as for other entries.

*(v3.14.0)* “Remove unchanged readings” carries the same way back (`subject.kind: "reading_catchup"`, `updated`): undo
creates the readings again, but not if another reading of the same meter now sits on one of their days (`409`
`errors.reading.standingTaken`). More under [Removing unchanged readings](#removing-unchanged-readings-v3140).

**`PATCH /api/activity/{id}`** `{note}` — change the note; without `note` or with a list
instead of text `400` `errors.activity.noteInvalid` (*v3.14.0* “The note must be text.”). Above 500 characters (counted without
control characters and surrounding white space, also when ticking off with a note)
*(v3.14.0)* `400` `errors.common.tooLong` with `detail {field: "note", max: 500, length}` like
every text field; up to v3.13 `errors.activity.noteInvalid` without `detail`. <!-- doc-claim: activity-note-text -->*(v3.15.0)*
**Text or `null` only:** a number or a true/false value is `400` `errors.activity.noteInvalid`, here as when ticking off
with a note (`POST /api/agenda/done`, `POST /api/reminders/{id}/done`). Up to v3.14, 5 became the note “5” and `true`
became “1”; when ticking off a reminder a list was silently dropped. A backup with such a note is not imported (problem
`note` in `detail.problems`). <!-- /doc-claim -->

**`DELETE /api/activity?before=YYYY-MM-DD`** — removes entries done before that
day, without `before` all of them; response `{deleted}`. Admins only. Receipts
of removed entries are released.

**Rights.** Admins and members may tick off, undo and edit notes; only admins
clear the history and change `activity_keep_months` (`403`
`errors.auth.adminOnly`); a read key writes nothing (`403`
`errors.auth.readOnlyKey`). Without sign-in everything is allowed, `by` is then
`null`. **Hiding** (`POST /api/recommendations/{id}/dismiss`) adds a
`dismissed` entry (`subject.kind: "recommendation"`); `DELETE …/dismiss`
strikes it through. **Retention:** `activity_keep_months` (default 60, `0` =
unlimited), cleaned up when writing.

### History as CSV *(v3.5.0)*

`GET /api/activity.csv` — the same history as a file for proof (for example for
a landlord or property manager). Filters as `GET /api/activity` (`from`, `to`,
`by`, `kind`, `ref`, `limit`; without `limit` up to 5000 entries), newest
first; struck-through (undone) entries are left out. Format as the other CSV
exports ([CSV formats](#csv-formats-v310)): UTF-8 with BOM, CRLF, protection
against formulas (apostrophe before `=`, `+`, `-`, `@`).

| `format` | header | action | language of title, by, reason |
|---|---|---|---|
| `1` (default) | `Datum;Aktion;Titel;Wer;Grund;Notiz` | code: `done`, `auto_done`, `dismissed`, `updated` | of the request (without `X-ET-Language` the default language) |
| `local` (`&lang=`) | `csvLocal.activity.*` of the language, separator `;` with a decimal comma, otherwise `,` | `activity.actionName.*` | `lang`, otherwise the default language |

File name `energietracker-verlauf-YYYY-MM-DD.csv` (format 1) or after
`csvLocal.file.activity`. The interface downloads “As CSV” with
`format=local` and the language of the device. Unknown format `400`
`errors.export.formatInvalid`, invalid day `400` `errors.activity.dateInvalid`.
Class C.

### Responsible for reminders *(v3.5.0)*

A reminder (`reminders.json`) optionally has a responsible person (F1028). No
schema step; missing fields = nobody. Since v3.7.0 meters and contracts too
([below](#responsible-for-meters-and-contracts-v370)). Nobody is notified.

| Field | Meaning |
|---|---|
| `assignee` | display name, trimmed, up to 60 characters, no control characters; empty or missing = nobody |
| `assignee_id` | person id ([People](#people-in-the-household-v320), [register](#register-of-people-v360)), only when picked from the list of people; then the person’s current name applies — on a completed one-off reminder the name at the time it was done |
| `assignee_former` | `true` after the person was deleted and their name replaced (“former member”) |
| `assignee_deleted` | *(v3.6.0)* `true`: the person has been deleted (note on the reminder or according to the register); name and id stay, the interface shows “Name (deleted)”, so does the calendar |

`GET /api/reminders` always returns all four (`null`, `null`, `false`, `false`
without anyone responsible). `POST`/`PATCH /api/reminders…` take `assignee` and
`assignee_id`: a known `assignee_id` sets the person’s name, `assignee` without
`assignee_id` is a free name, both empty = nobody; a `PATCH` without these
fields leaves the responsibility unchanged. Errors `400`
`errors.reminder.assigneeInvalid` (control characters, not text; *v3.14.0* ““Responsible” must be text on
one line, without control characters.”) or
`errors.reminder.assigneeUnknown` (unknown or, since v3.6.0, deleted person). A
name above 60 characters *(v3.14.0)* `400` `errors.common.tooLong` with
`detail {field: "assignee", max: 60, length}` like every text field; up to v3.13
`errors.reminder.assigneeInvalid` without `detail`.
Ticking off (`…/done`) keeps the responsibility; the history entry names it.

**Person deleted** (`DELETE /api/users/{id}`), *v3.6.0* — up to v3.5.0 only
the `assignee_id` disappeared and the name stayed as a free name: **open**
reminders (active; by id or with the same free name without an id) pass to
the person deleting. **Completed** ones keep name and id with
`assignee_deleted: true`, with `?anonymize_activity=1` `assignee_former: true`
instead. If an API key deletes (no person), open reminders also stay with
`assignee_deleted: true`. In the history `by`, `undone.by` and `assignee` of
the person get `deleted: true` (or, with `anonymize_activity`, `former: true`
as before).

**List of people:** `GET /api/people` → `[{id, name}]` for every signed-in role
(the full list `GET /api/users` stays with admins). Since v3.6.0 from the
register of people, without deleted ones, and also without sign-in. The admin
from before v3.2 only counts once they are stored.

### Responsible for meters and contracts *(v3.7.0)*

Meters and contracts optionally accept `assignee_id` — a person from the
[register](#register-of-people-v360), no free names. Additive, no schema step;
a `PATCH` without the field changes nothing.

| Route | What |
|---|---|
| `POST`/`PATCH /api/utility/{u}/meters…`, `…/contracts…` | `assignee_id`: person id; `null` or empty = nobody. Unknown, deleted or not an id → `400` `errors.assignee.unknown`. The current person may stay unchanged even if deleted in the meantime |
| `GET` (list, single) and the responses of `POST`/`PATCH` | plus `assignee` (name from the register), `assignee_former`, `assignee_deleted` — always all four; an unknown id shows nobody |
| `POST`/`PATCH /api/reminders…` | `utility` and `meter_id`: the reminder’s meter (must exist, otherwise `400` `errors.reminder.meterUnknown`); `meter_id: null` removes it |
| `GET /api/reminders` | `assignee_inherited`: `{assignee, assignee_id, assignee_former, assignee_deleted, assignee_source: "meter"}` or `null` — only when the reminder has no responsible person of its own |
| `GET /api/agenda` | per event the inherited responsibility and `assignee_source` ([Agenda](#get-apiagendadays90-v310)) |
| `GET /api/calendar.ics` | inherited with an addition in `DESCRIPTION`, `?person=<id>` ([Calendar](#get-apicalendarics-v310)) |
| `GET /api/users/{id}/handover` | plus `meters`, `contracts`, *(v3.11.0)* `tenancies`: how many pass over |
| `POST`/`PATCH /api/tenancies…` *(v3.11.0)* | `assignee_id` on the tenancy as on meters and contracts; the responses (also `GET /api/tenancies`) with `assignee`, `assignee_former`, `assignee_deleted` ([Tenancy](#tenancy-v310)) |
| `DELETE /api/users/{id}` | meters and contracts to the person deleting (`records_handed_over`); without one the id stays (`records_kept`, “Name (deleted)”), with `?anonymize_activity=1` `assignee_former: true` replaces the id |

Home Assistant: `POST /api/ingest` and `GET /api/summary` stay unchanged.

### Register of people *(v3.6.0)*

Every person gets a **running number** `no` that is never given out again;
deleted people stay noted in the register (`data/people.json`, pot `people` in
the backup, without passwords —
[data model](datenmodell.md#register-of-people-peoplejson-v360)). The id stays
the account’s (`u_…`). Existing accounts get their number on the first read. A
new account with the name of a person without an account (e.g. from a backup)
takes over their id and number.

**People without sign-in** (from a backup or a sample household) are listed by
`GET /api/users` after the accounts, with `has_account: false` and
`source: "none"`. `GET …/handover` and `DELETE /api/users/{id}` work for them
too (register only, `auth.json` stays untouched), and so does
`PATCH /api/users/{id}` with `{name?, role?}` — the same rules as for an
account (name 1–40 characters, `400` `errors.users.nameInvalid`; unique among
all people and accounts, case-insensitive, otherwise `409`
`errors.users.nameTaken`, or `errors.users.nameTakenPerson` when a person
without sign-in has the name; role `admin` or `member`, otherwise `400`
`errors.users.roleInvalid`); a password gives `400`
`errors.users.noAccountPassword` (create an account for that). The response
looks like an entry of `GET /api/users` (`has_account: false`). Open reminders
then show the new name (they read it via `assignee_id`); completed reminders
and the history keep the name from when the item was done. A deleted person
can no longer be changed (`404`).

**Names are unique across all people** (accounts and people without sign-in;
deleted ones do not count). If `PATCH /api/users/{id}` renames an account to
the name of a person without sign-in, the app answers `409`
`errors.users.nameTakenPerson`. `POST /api/users` with that name is no
conflict: the new account takes over the person’s id and number (as before).
Without sign-in every `/api/users` route is reachable like any setting; `to`
is then `null`, and open reminders stay with `assignee_deleted: true`.

`GET /api/users/{id}/handover` (admins only) for the dialog:

```json
{ "person": { "id": "u_8b0d4f17", "name": "Kim", "no": 2, "has_account": true },
  "to": { "id": "u_3f9a1c2e", "name": "Alex" },
  "open": 1, "done": 3 }
```

`open` = open reminders that pass over; `done` = history entries the person
appears in; `to` = the requesting person (`null` with an API key).
`DELETE /api/users/{id}` additionally answers with `handed_over` (reminders
passed over), `handed_over_to` (`{id, name}` or `null`) and `kept` (reminders
that stay with the note). Unknown person `404` `errors.users.notFound`; a
member `403` `errors.auth.adminOnly`.

### Receipts and text recognition *(v3.1.0)*

Receipts are files belonging to a record: the photo of a meter reading, since
v3.1.0 also the consumption information for a period (`attachment_id`) and the
PDF or photo of a service charge statement (`attachment_ids`) and of a supplier
bill (`attachment_ids`, v3.1.0). The files live under
`data/attachments/<id>.<ext>`, the index in the pot `attachments.json`
([Data model](datenmodell.md#receipts-v310)). They are only served through the
API — the data directory is blocked for the web server.

**Upload — `POST /api/attachments?kind=reading_photo`.** The file comes as the
**raw body** or *(v3.13.0)* as a form (`multipart/form-data`, field `file` or
the only file; the form's file name counts as `name` if `&name=` is missing). <!-- doc-claim: attachment-upload -->
`kind` ∈ `reading_photo`, `bill_pdf`,
`statement_pdf`, `inbox_pdf`, `other`; without it, `other`. **Any other value
is `400` `errors.common.valueInvalid`** with
`detail {field: "kind", value, allowed}` *(v3.13.0; up to v3.12 it silently
became `other`)*. <!-- /doc-claim --> `&name=` keeps the original file name
(`original_name`, at most 120 characters). *(v3.13.0)* A longer name is
shortened before its extension, and the extension stays (`…-page-2.pdf`); up to
v3.12 it was lost. A file name is not input into a field, so there is no
`errors.common.tooLong`.

| Check | Rule | Error (`400`) |
|---|---|---|
| Content | JPEG, PNG, WebP or PDF — recognised by the first bytes, not by the extension or `Content-Type`. SVG, HTML and everything else is rejected | `errors.attachment.type` |
| Size | photo at most 3 MB, PDF at most 10 MB. If the upload is larger than PHP's `post_max_size`, PHP does not read it; then also `errors.attachment.size`, with that limit in the message, raw and *(v3.13.0)* as a form. As a form above `upload_max_filesize`, with that limit. The same rule applies in the inbox. *(v3.15.0)* The exception is PHP's built-in development server (`php -S`): from PHP 8.6 on it answers a body above `post_max_size` itself with `413` and a page of its own in HTML, without the JSON envelope and without `code`; the app does not see the request. Under PHP-FPM (Docker image) and Apache it stays `errors.attachment.size` | `errors.attachment.size` |
| Storage | all receipts together at most `attachments_max_mb` (default 500 MB) | `errors.attachment.quota` |

Response `201` with the index entry:

```json
{ "success": true, "data": {
  "id": "att_5f0c2a9e81d34b67", "kind": "reading_photo", "mime": "image/jpeg",
  "size": 284113, "sha256": "9c1e…", "created_at": "2026-10-07T08:12:40+02:00",
  "ref": null } }
```

Through the API the server takes a photo as it comes. Scaling it down and
removing the EXIF data (GPS location included) is only done by the interface
in the browser before it uploads.

`ref` stays `null` until a record links the receipt — for a reading via
`attachment_id` ([see above](#readings-client_ref-attachment_id-v310-additive)),
`ref.type` then `reading`; for a period `period`, for a service charge statement
`tenancy_statement`, for a supplier bill `bill` (v3.1.0).
A receipt that was uploaded and never saved is orphaned: after **24 hours** the app
cleans it up, on the next upload and when the snapshots rotate. *(v3.15.0)* What was
once attached to a record stays after that record is deleted: it is listed under
“Documents” as not linked (`unlinked_from` names the kind of record) until someone
deletes it. Up to v3.14 that went after 24 hours as well. Files in
`data/attachments/` without an index entry also disappear after 24 hours.

**Fetch — `GET /api/attachments/{id}`.** Returns the file itself, no JSON
envelope: `Content-Type` from the index, `Content-Disposition: inline`,
`Cache-Control: private, no-cache` with an `ETag` (since v3.12.0: the browser
asks again before every display, unchanged it gets `304` without content, after
signing out `401`; up to v3.11 a year `immutable`), `X-Content-Type-Options: nosniff`, for PDFs also
`Content-Security-Policy: sandbox`: a PDF runs without scripts and without
access to the app. Unknown ID → `404`.

**List — `GET /api/attachments`.**

```json
{ "success": true, "data": {
  "attachments": [ { "id": "att_5f0c2a9e81d34b67", "kind": "reading_photo", "mime": "image/jpeg",
      "size": 284113, "sha256": "9c1e…", "created_at": "2026-10-07T08:12:40+02:00",
      "ref": { "type": "reading", "utility": "strom", "id": "20261007-1a2b3c4d" } } ],
  "usage": { "count": 1, "bytes": 284113, "max_bytes": 524288000 },
  "backup": { "size_bytes": 412000, "upload_max_bytes": 268435456 } } }
```

*(v3.15.0)* `backup`: how large a backup of this installation will be (estimated from the files) and how large an
uploaded backup may be here, as far as PHP knows (the app's 1 GB, or `post_max_size` if smaller). Limits in front of it
(web server, proxy, Home Assistant ingress) are invisible to the app.

**Delete — `DELETE /api/attachments/{id}`.** Removes the file and the index
entry right away and takes the reference on the record with it
(`attachment_id` on the reading); response `{deleted: true}`. *(v3.15.0)* A
receipt attached in more than one place (a bill and a contract, say, or the inbox)
gives `409 errors.inbox.linked` with the list in `detail.links`; with `?confirm=1`
it disappears everywhere.

#### `POST /api/ocr/reading`

```json
{ "attachment_id": "att_5f0c2a9e81d34b67" }
```

Reads the meter value from a reading photo through **your own text recognition
service in the home network** — Ollama or an OpenAI-compatible server such as
LM Studio (settings `ocr_*`, [guide](../anleitungen/texterkennung.md)). The
request to the service is made by the server, never by the browser. Response
`200`:

```json
{ "success": true, "data": {
  "value": 12345.6, "confidence": 0.92,
  "raw": "{\"value\": 12345.6, \"confidence\": 0.92}",
  "model": "qwen2.5vl", "duration_ms": 23810 } }
```

| Field | Meaning |
|---|---|
| `value` | the recognised reading, or `null` if the model could not read anything. **Nothing is saved** — the interface offers the value to take over |
| `confidence` | the model's own estimate, 0–1, or `null` |
| `raw` | the model's answer, at most 500 characters — for troubleshooting |
| `model`, `duration_ms` | the model from `ocr_model` and the duration of the request |

The prompt is fixed and in English: only the digits of the register, decimal
places as on the roller register, answer as `{"value": …, "confidence": …}`.
The answer is read tolerantly — JSON also inside code fences or in the middle of
text, otherwise the first number; “12.345,6” and “12345,6” become `12345.6`.

**Interface (`ocr_api`).** `ollama`: `POST <ocr_endpoint>/api/chat`, the image
base64-encoded in `images[]`. `openai`: `POST <ocr_endpoint>/v1/chat/completions`
(if the address ends in `/v1`, only `/chat/completions` is appended), the image
as a data URI. An address that is already complete stays as it is.

**Home network only.** The server resolves the name in `ocr_endpoint`, and
**every** address must be local: loopback (`127.0.0.0/8`, `::1`),
`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `100.64.0.0/10` (Tailscale,
CGNAT) and IPv6 ULA (`fc00::/7`). Link-local (`169.254.0.0/16`, `fe80::/10`)
no longer counts since v3.4.0 (on rented servers that is where the providers'
metadata services answer), nor do the metadata services `fd00:ec2::254` and
(since v3.12.0) `100.100.100.200`. The response may be at
most 20 MB.
Checked on every call; the connection goes to exactly the checked address
(protection against DNS rebinding), redirects are not followed. There is no
switch to lift this — a cloud service is deliberately not provided for.

| Status | `code` | When |
|---|---|---|
| `400` | `errors.ocr.off` | `ocr_endpoint` is empty |
| `400` | `errors.ocr.notLocal` | an address of the service is not in your own network |
| `400` | `errors.attachment.notFound`, `errors.attachment.wrongKind` | the receipt is missing or is not a reading photo |
| `502` | `errors.ocr.timeout` | no answer within `ocr_timeout_s` |
| `502` | `errors.ocr.unreachable` | name does not resolve, no connection, or an HTTP error of the service (an unknown model, say) |
| `502` | `errors.ocr.badAnswer` | an answer without usable content |

### Inbox *(v3.7.0)*

File supplier mail as a PDF, have it read, check it and take it over
([guide](../anleitungen/posteingang.md), pot `inbox.json` in the
[data model](datenmodell.md#inbox-v370)).

**File — `POST /api/inbox?name=…`.** The PDF comes as a raw body like a
receipt (up to 10 MB, recognised by its first bytes; anything else →
`400 errors.inbox.pdfOnly`). *(v3.13.0)* Also as a form (`multipart/form-data`,
field `file` or the only file, `curl -F file=@bill.pdf`; the file name counts
when `name` is missing), with the same limits as a receipt: above PHP's
`post_max_size` or `upload_max_filesize`, `errors.attachment.size` with the
limit that applied. Up to v3.12 a form was “too large, at most 10 MB”, even with
a few hundred bytes. The name (`name`) has at most 120 characters; a longer one
is shortened before its extension, and the extension stays. It is stored in the receipt store (kind
`inbox_pdf`, reference `{type: "inbox", id}`). If the same file (same SHA-256)
is already in the inbox: `409 errors.inbox.duplicate`, the message names the
date and `detail.existing` is the existing entry. Answer `201` with the entry.
*(Package betrieb)* Without `name` the document is called “Document YYYY-MM-DD
HH.MM.pdf” (in the language of the installation). Instead of the raw body, JSON
`{"name": "…", "pdf_base64": "…"}` works too — that is how Home Assistant passes
on attachments from the IMAP integration; line breaks in the Base64 are allowed,
invalid Base64 → `400 errors.inbox.base64Invalid`. With sign-in switched on, an
API key with the scope **`inbox`** (“inbox only”) is enough: it may use exactly
this route and no other (`401`); a read key gets `403 errors.auth.readOnlyKey`.
Example:

```sh
curl -X POST -H "Authorization: Bearer etk_…" -H "Content-Type: application/pdf" \
  --data-binary @Bill.pdf "http://YOUR-ENERGIETRACKER-IP:8080/api.php/api/inbox?name=Bill.pdf"
```

**List — `GET /api/inbox`.** `entries` (newest first: `id`, `attachment_id`,
`name`, `status`, `type`, `flags`, `queued_at`, `created_at`, `applied`,
`error`, *(package betrieb)* `gist`, `meter_id`, `contract_id`, *(v3.7.0)*
 `duplicate_of` — the older document with the same content or
`null`), `folder` (`dir`, `present`, `pending` — the watched folder;
*(v3.14.0)* `writable`: the app may write in the folder and in `übernommen/`
and `fehler/` inside it, otherwise it reads nothing from it; also `false`
without a folder), `queue`
(`counts` per status, `queued`, `next`) and `provider`
(`id`, `label`, `local`, `available`, `model`, `destination`, `notice`, `pdf`,
`recommended_model`). `available` means the provider really sends — locally
with an address set up, in the cloud switched on and with a key. `destination`
(host) and `notice` (what leaves, in the language of the request) come from the
cloud connections; the interface shows both in the dialog “This document goes
to …”, for the local provider they are `null`.

**Preview — `GET /api/inbox/{id}`.** `entry` (without the cache),
`assignment` (saved or pre-filled: `utility`, `meter_id`, `contract_id`),
`assignment_saved`, `suggested` (`by`: `meter_number`, `market_location`,
`contract_number`, `utility`, `single_meter`, `date`, *(v3.15.0)*
`document_type`), `proposals`, `schema` (kind per field), `review_all`,
`recognize_only`, *(v3.15.0)* `experimental: true` (only for
`feed_in_credit`), *(package betrieb)* `gist`,
*(v3.7.0)* `duplicates` (`[{id, name, created_at, status}]`:
documents of the same type with the same period or effective date and the same
numbers and amounts — in another file; nothing is deleted).

*(v3.15.0, experimental)* **Credit from the grid operator — `type: feed_in_credit`.**
Proposals of kind `feed_in_payout` (`data`: `meter_id`, `date`, `amount`,
`period_from`, `period_until`, `part: result|advances`), taken over as a
[feed-in payout](#feed-in-payouts-v3130) with `source: inbox`; `amount` is
positive towards the household, negative for a repayment due. Always with
`check: true` and the reason `experimental`, never `checked`. Notes in `hints`:
`experimental`, `date_from_document`, `vat_included`,
`metering_fee_deducted` (amount in `params.metering_fee`),
`feed_in_advances_unclear`. The field `result_kind` (`payout|reclaim`) carries
the direction, amounts have no sign; if the direction is not clear, it carries
`direction_unclear` and there is no proposal for the result.

`by: date` means *since v3.7.0*: the contract **of the same supplier** (name
without case, punctuation and legal form) on the reference date, for a bill the
one that bills most of its period. The preview never pre-fills another
supplier’s contract, and none without a supplier in the document.

**Key message — `gist`** (computed fresh in the preview; in the list the one
saved after the last write, field `gist` of the entry in `inbox.json`; if it is
missing, the list computes it fresh, *v3.14.0* also after undoing a change in the history):

```json
{ "type": "price_change", "key": "inbox.gist.priceChange.more",
  "params": { "date": "2026-04-01", "provider": "Stadtwerke Musterstadt", "amount": 52.4 },
  "figure": { "kind": "money_year", "value": 52.4, "tone": "bad", "signed": true },
  "action": { "kind": "apply", "key": "inbox.gist.action.applyPrices" },
  "details": [{ "key": "inbox.gist.detail.termination", "params": { "date": "2026-03-31" } }],
  "computed_at": "2026-10-21T10:00:00+02:00" }
```

`figure.kind`: `money_year`, `money_month`, `money`, `result` (positive =
additional payment), `date`, `price_ct`; `tone`: `good`, `warn`, `bad`,
`neutral`. `action.kind`: `apply` (take over the ticked proposals), `link`
(`href` in the app), `remind` (create a reminder with `due`, `POST …/remind`),
`file` (file away), *(v3.15.0)* `review` (only leads there, takes nothing over:
`target` is `proposals`, `fields` or `assign`). Texts are catalogue keys with raw values (dates ISO,
amounts as numbers). After taking over, a bill carries `check` (`verdict`,
`delta_eur`, `reasons`, `bill_id`) from “Check bill”; with `verdict: no_prices`
the sentence is `inbox.gist.invoice.noPrices`, the details name
the sections without a price, and the button leads to the contracts
(`inbox.gist.action.addPrices`). If the quantity differs and prices are
missing as well (`verdict: check`, `price_missing_at` not empty), it is
`inbox.gist.invoice.offQuantityNoPrices` with `pct` (deviation of the
quantity); the details name the sections without a price as well, and the
button opens “Check bill”. Open points of the proposals
appear as details `inbox.note.missing` or `inbox.note.unsure` with `fields`;
`duplicate_of` names a document with the same content (if nothing is left to
take over, `action` is “file”). Without type or reading `null`.
*(v3.11.0)* A price change also carries `rights` (otherwise `null`): `lines`
(`[{key, params}]`, keys below `inbox.gist.rights.*`, days ISO, `days` as a
number), `norms` (`[{key, norm, url, checked_on, status}]` from `Config\Rights`)
and `energy` (electricity/gas); plus the details `inbox.gist.detail.range`
(`low`, `high`) and `inbox.gist.detail.yearAfter`/`yearAfterRate` (`amount`,
`recommended`). If `rights` holds a legal deadline,
`inbox.gist.detail.termination` is left out.

A field of the reading (`entry.extraction.fields.<name>`):

```json
{ "value": 1235.6, "raw": "1.235,6", "quote": "Zählerstand neu am 31.12.2025: 1.235,6 m³",
  "page": 1, "status": "ok", "reasons": [] }
```

`status` is `ok`, `check` or `empty`. Reasons in `reasons`: `empty` (empty, but
a proposal needs the field — *since v3.7.0* per proposal, not per document
type), `no_quote`, `quote_not_found` (after normalising white space,
hyphenation and case the quote is not in the text), `value_not_in_quote`,
`unreadable`, `estimated` (“voraussichtlich”), `mandatory` (meter swap, meter
reading request, advance payment change — *(v3.7.0)* not `document_date` and
`document_title` unless a proposal needs them), `price_from_invoice`, `sum_mismatch`
(total of the advance payments), `inconsistent` (result ≠ total − advance
payments; *(v3.7.0)* then every field involved is flagged: result, total and
the sum of the advance payments, without a sum each advance payment),
*(v3.7.0)* `invalid_format` (market location ID not in its form:
11 digits, the first 1–9, check digit as in the BDEW application guide
“Identifikatoren in der Marktkommunikation”, chapters 3 and 8.1; a meter number
with an asterisk in the value or the quote, such as an abbreviation “*EMH” in
front of it — what belongs to the number would stay open; matching against the
devices ignores an asterisk). List fields (`advances_paid`, `gas_factors`, `working_prices`) carry
`items`, each with its own quote; the server adds up the advance payments
(`sum`).

*(v3.7.0)* These reasons do not flag, they explain — the `status`
stays `ok` or `empty`:

| Reason | Meaning |
|---|---|
| `missing` | not in the document, no proposal needs it (`status: empty`) |
| `estimated` | “voraussichtlich” (expected): taken over as a hint, the proposal stays ticked (a flag up to v3.6) |
| `supported` | a choice field without a valid quote that other details back: meter number, market location or contract number at the assigned meter or contract, units and keywords of the other quotes, for the bill type the new advance, for the result amount against advances |
| `price_matches` | price from the bill = price line of the assigned contract on the same day (to rounding); the proposal is `exists` — a net price counts gross |
| `net_price` | the price is printed net and its VAT rate is read: converted to gross (the app keeps gross prices); the entry carries `net: {vat_pct, gross}`, the proposal the gross price |
| `vat_changed` | same net price as in the contract, only a different VAT rate: no flag, a new price line (gross) from the day the bill shows the price for |

*(v3.7.0)* **Net and VAT rate.** A price on the bill counts as net when the
rate stands in the quote (read, never guessed — not by utility or date
either; only from a quote that stands in the document — for a quote with “…”
only from the parts that stand there) and net is stated: by the model (`basis: net` on the unit price,
`base_price_basis` on the standing charge) or in the quote (“netto”,
“zzgl.”), without “brutto”/“inkl.” next to it. If the model names a rate
(`vat_pct`, `base_price_vat_pct`), exactly that rate must stand in the quote.
If the quote carries no rate, a rate the server reads in the text layer while
reading counts — on the entry or field as `vat_read: {vat_pct, from}`:
`from: row` when the model names net/gross **and** a rate and exactly that rate
with “%” is the only one in the text line that holds the whole quote (one line
below does not count); `from: column` when the row carries exactly one number without “%” that is a
usual rate (0, 5, 7, 16 or 19 — § 12 (1)–(3) and § 28 (1), (2) and (5) UStG),
not the price itself, and the header of a tax column stands above it on the
same page (“USt %”, “MwSt.-Satz in %”); `from: line` when the bill shows
exactly one rate in a line of its own (“Umsatzsteuer 19 % auf …”, “zzgl. 19 %
MwSt.”). If two rates stand there (say 7 % and 19 %), neither counts — which
price line carries which would be a guess. *(v3.15.1)* If a water bill has
several components (drinking water, waste water, storm water, in `water_prices` or
`quantity_parts`), a rate from this line also carries `shared: true`: it does not
convert a net price, because it may belong to another component (drinking water at
7 %, waste water without VAT). The price stays flagged and open until you confirm
or correct it; if the decided entry names a rate, that rate counts. A printed
“0 %” rules out any rate from the column or the VAT line. Both also apply to
documents already read. Otherwise the price stays as printed
and the flag as before. *(v3.15.0)* If the head of the price table (the first
line without a digit above the line of the quote, at most 15 lines, same page)
says net or gross, the entry or field carries `basis_read: net|gross`. If the
quote itself says nothing and the model says the opposite of the head, the VAT
counts as not recognised: the price stays flagged and does not go into the
contract. Without a statement from the model the head alone converts nothing;
it never overrules an entry the user corrected. Only reading the document again
reads `basis_read`. “Different VAT
rate” needs the rate of the contract price: from a document on the contract
(contract confirmation or price change from the inbox, rate in the quote of
the price or in the field `vat_pct`) or from the same bill. Balance and
forecast keep calculating with the contract’s gross prices. Helper fields
(`basis`, `vat_pct`, `base_price_basis`, `base_price_vat_pct`, `vat_pct` of
the confirmation) never flag. A reading carries `schema_version` **8**; the
cache depends on this version. A document read with an older version keeps its
reading until you read it again: the app recognises net there from the quote,
only reading again asks the model for the new fields. Reading again without
`fresh` with the same version hits the cache: the model is not asked, the check
runs again with the text layer sent along.

*(v3.7.0, `schema_version` 3)* **Date, title, readings per meter.** Every type
that is read carries `document_date` (date of the letter or bill) and
`document_title` (heading, such as “Rechnungskorrektur”, also from the page
header) — checked like every field (the date stands in the quote), without a
flag when missing (no proposal needs them). The bill also carries
`meter_readings` (`items` per meter: `meter_number`, `reading_old`,
`reading_old_date`, `reading_new`, `reading_new_date`, each entry with its own
quote); the single fields `meter_number`, `reading_old` … stay and are still
filled. `meter_readings` yields readings at the assigned meter (by meter
number, without duplicating the single fields). If exactly one entry with a
foreign number stands next to exactly one of the meter, the app proposes a meter
swap (`meter_change`, `label_key` `inbox.proposal.meterSwapInvoice`, final
reading of the old and initial reading of the new meter, swap day = date of the
initial reading). It is ticked in advance only when everything fits: the
meter’s entry carries the number of the device that ran until then; removal on
the same day or the day before; the readings rise; no known reading of the old
device lies above the final reading, none from the swap day on; nothing
flagged. The readings on the swap day are carried by the swap, not by a
reading. The same number twice with two readings on the same day (two
registers) or a foreign meter without the old one’s final reading yield no
proposal.

*(v3.7.0, `schema_version` 4)* **Periods per meter, number in the header
line.** The server merges entries with the same number (one per reading
period) into one: earliest initial reading, latest final reading, the entry
keeps its form. The readings in between stand on the entry as `between:
[{date, counter, estimated}]`, together with `merged` (number of periods) and
`estimated_ends` (how the initial and final reading were taken); every reading
in between becomes a reading like the final one. If a reading falls with the
date, the entry is flagged (`inconsistent`). If the number is not in the quote
but in the header line directly above the reading lines, it counts as backed
(`number_from: header`); the header line of another meter backs nothing. The
readings of the new meter are ticked in advance only when the swap is —
otherwise they would land on the old device. If the bill shows several
numbers, a reading of the single fields is ticked in advance only when an
entry that may be ticked carries it at this device.

*(v3.7.0, `schema_version` 3)* **Estimated readings.** Every reading on the bill
carries how it was taken: `reading_new_estimated`, `reading_old_estimated`
(bool, helper fields without a flag) and `estimated` per entry of
`meter_readings` (applies to both readings of the entry). A reading counts as
estimated only when its quote says so — with a word (“geschätzt”, “Schätzung”,
“rechnerisch ermittelt”, *(version 4)* “hochgerechnet”) or a reading code the document itself explains as an
estimate (“S = geschätzt”, “R: rechnerisch ermittelt”); a code without that
explanation does not count, nor does the explanation alone. *(Version 4)* The
same goes for a footnote mark (“5)”, “*”) the document explains as an estimate
(“5) hochgerechnet”), a code in a code group (“10/12/26” with “12 =
geschätzt”) and a number below a column “Ableseart” or “Ablesegrund” when the
document explains it; what stands in the line right after the quote counts
too. `estimated_by` (`word`/`code`/`mark`) tells why. The reading proposal then carries
`is_estimated: true` in `data` (`label_key` `inbox.proposal.readingEstimated`)
and creates the reading as estimated — the monthly marker does not count it as
a measurement.

*(v3.7.0)* **Quote from several places.** A quote with “…” (or “...”) counts
as found when its parts stand in this order on the same page, each in the same
text line as the previous one or at most 2 text lines below the previous one —
label and value stand in the same line or in the line below, also in a wide
table row (counted in lines, not characters); the value must be in one part.
Without “…” a quote may split into two parts (column header and row) if both
stand on the same page, the first before the second and at most 2 text lines
above it, each at least four characters long, and the value is in the second,
not the first. Umlauts as two characters in the text layer (“Ã¤” or “√§”
instead of “ä”, letter + diaeresis) and Mac Roman bytes read as Windows-1252
(“Š” for “ä”, “š” for “ö”, “Ÿ” for “ü”) are evened out by the comparison. The server checks quotes when reading, against the text layer,
which it does not keep — an older reading benefits only when read again.

The server determines the flags from today’s records: preview, list (`flags`)
and review list recalculate on every call, also for documents read by an older
version. They are stored when reading, changing and taking over — a
`PATCH /api/inbox/{id}` with an empty body writes them to `inbox.json`. `flags`
counts what is still to check (without what was confirmed).

A proposal:

```json
{ "id": "p_3f2a9c1e0b7d", "kind": "reading", "label_key": "inbox.proposal.reading",
  "params": { "date": "2025-12-31", "counter": 1235.6, "meter": "Main gas meter" },
  "data": { "meter_id": "m_gas_main", "date": "2025-12-31", "counter": 1235.6 },
  "sources": ["reading_new", "reading_new_date"], "status": "new", "detail": null,
  "check": false, "checked": true }
```

`kind`: `reading`, `bill`, `bill_book` (result as a special payment),
`contract_create`, `contract_end`, `contract_start`, `contract_price`,
`contract_base_price`, `contract_advance`, `contract_ids`, `meter_ids`
(market location), `meter_change`, `gas_factor` (effective date of the gas
conversion), `reminder`, *(v3.11.0)* `contract_supply_kind` (type of supply
according to the bill, `data: {contract_id, supply_kind}`, only if the contract
has none). `status`: `new`, `exists` (skipped), `conflict`
(overwrites only when ticked), `overlap`. `checked` is the default: new and not
flagged. The `id` depends on kind and content.

*(v3.7.0, additive)* `core` — the fields whose doubt flags the
proposal (if absent, `sources` apply); `reasons` — `[{field, reasons}]`, why
`check` holds; `hints` — `[{field, reason}]` without a flag (`estimated`);
`open` — `[{field, reason}]` with `missing` (not in the document) or `unsure`
(flagged and therefore **not** taken over, e.g. the advance of a contract
confirmation: the contract is created without it). *(v3.15.1)* Every price,
advance and water line of a bill is taken over or stands here: at
`contract_create` also `advance_new` when the contract does not take over the new
advance (no sure start, then with `advance_new_from`; a start before the
contract; a final bill), and `advance_new_dates` for due dates read with doubt
(also at `contract_advance`); at `bill` what gives no proposal at the existing
contract, and without a supplier in the document `supplier` (`missing`) with all
prices. New as an offer (not
ticked): `contract_create` with `label_key`
`inbox.proposal.contractFromInvoice` (a bill with period and supplier but no
contract of that supplier; a final bill ends with its period) and
`inbox.proposal.contractFromSupplyStart` (supply start without a contract).
Without a contract of that supplier `bill_book` is only an offer (`open` names
`contract`); taken over it books only to a contract of the supplier that bills
the period, otherwise `errors.bill.noContract`. The new advance of a bill only
goes to a follow-up contract of the same supplier.

*(v3.9.0, `schema_version` 5)* **Contract from the bill.** If no contract at all
applies at the meter during the period, `contract_create`
(`inbox.proposal.contractFromInvoice`) is prefilled and carries the prices per
section (gross), for water all three components, and the new advance payment
plan; `data.for_bill: true` means the bill of this run belongs to it (`bill` and
`bill_book` then carry `data.contract_new: true`). `params.lines` breaks it
down: `{section, kind: working|base|rate|advance|paid|gap, from, value, parts: [{label,
price, unit, net, vat_pct, gross}], area?, every?, dates?, to?, total?}`; `paid`
are the advance payments made in the period according to the bill (on the
contract the first row of `advance_payments`, evenly per month or on the dates
of the payments, then a row with 0 until the new plan). `gap` names this €0 row
as a note: `from` the day after the period, `to` the day before the first new
due date, or `null` if the bill names no new advance payment. *(v3.15.0)* Which
total `paid` carries, the app decides from the values (also for documents read
earlier): if the single amounts differ from the stated total by more than 5 cents,
the total only counts when total amount − total = result (to 5 cents); otherwise
there is no `paid` row, even if the single amounts added up. Without a
contradiction the stated total counts, without one the sum of the single amounts,
as long as the bill does not demonstrably fail to add up with it. A total the user
confirmed always counts, and so do the single amounts if the user confirmed or
corrected every one of them (`item_edits`); a total read with doubt does not count
as stated. If the bill
names advance payments and no row results, the proposal carries the note
`advances_unclear` in `hints` (no flag). After taking over, the
document is assigned to the new contract; an assignment that only taking over
stored carries `auto: true`, and the preview then shows `assignment_applied:
true` instead of `assignment_saved` (additive). If a contract
applies in the period, it stays an offer; if one of the same supplier ends
earlier, a follow-up or preceding contract is offered (`label_key`
`inbox.proposal.contractSpanFromInvoice` when it ends). `bill_book` at the new
contract carries `requires` (the `id` of the contract proposal) and
`checked_with` (its prefill once the contract is ticked; *(v3.15.1)* `checked` is
false as long as the contract itself is not ticked in advance); without the contract
in the selection, taking over refuses it (`failed`, `code`
`errors.inboxDraft.needs.contract`). New kind `contract_water_price`
(`inbox.proposal.waterWorking`, `waterBase`, `waterRate`): a price row of the
bill at an existing water contract, `data.list` like
`trinkwasser.working_prices`, `params.section`, never prefilled; “already
there” when the contract has it on that day.

New fields of the bill: `water_prices` (list: `section`
`trinkwasser`/`schmutzwasser`/`niederschlagswasser`, `label`, `from`, `to`,
`price`, `unit` `m3`/`year`/`month`/`m2_year`, `area_m2`, `vat_pct`, `basis`;
the component also counts from the heading above the line, `section_from:
heading`; a component other than the heading's is flagged), `advance_new_dates`
(list of `date`) and `advance_new_every` (`monthly`/`bimonthly`/`quarterly`);
`working_prices` carries `part` (`energy`/`energy_tax`/`co2`/`other`): rows of
the same day with exactly one `energy` give one working price. *(v3.15.1)* If
different prices of the same day cannot be added up, the proposal takes none
(`open: {field: "working_prices", reason: "unsure"}`), not even after all are
confirmed; `contract_create` then carries `check` and is not ticked in advance,
and at an existing contract every price stays to be checked. The same price
several times (printed net and gross) counts once. A line of `water_prices`
without a price, `from`, `section` or `unit` (or with a unit its component does
not have in the contract), one of `working_prices` without `ct` or `from`, and a
standing charge without a sure period (`base_price_period`) are open points
(`water_prices`, `working_prices`, `base_price`, `unsure`) of `contract_create`,
at an existing contract of `bill`, even after confirming. If the new contract
lacks a working price because of that, it carries `check`. The new advance
payment (`contract_advance`, in the plan of `contract_create`) carries
`every_months`/`due_dates` in `data.row`, `params.every` and `params.dates`; an
advance payment change keeps the rhythm of the current row. *(v3.15.1)* A single
sure due date is the start (`from`), not `due_dates`: monthly from it or from the
“from” date in the same month, every two or three months from it; only if the
“from” date is earlier, the row starts there and names it in `due_dates`. Digits with spaces
(“3 1 5,5 9 €”) are read as one number when every digit stands alone. A reading
code applies to the reading right before it: `estimated_ends` per entry of
`meter_readings` is `[old, new]` and says which reading is estimated
(`estimated` still means: at least one); only that one is created as estimated.

*(v3.10.0, `schema_version` 6)* **Corrected bill.** New helper fields of the
bill (never flagged): `invoice_number` and `corrects_invoice` (reference to an
earlier invoice that the document corrects or replaces). If the meter already
has a bill for exactly this period with other values (`bill` with `status:
conflict`), the document is a correction if it is not provably older and one of
these applies (`correction`, list of reasons): `reference` (it names an earlier
invoice), `number` (another invoice number than the document the recorded bill
came from), `later` (issued after the recorded one: its `issued_on`, otherwise
the date of its documents, otherwise the day it was recorded), `marked` (title or
file name says “Korrektur”, “korrigiert” or “berichtigt”, not “Korrekturfaktor”).
Then `bill` carries `replaces: true`, `label_key` `inbox.proposal.billCorrection`
and `params.before` (the previous result) and is ticked in advance. If the bill
was booked and the result changes, `bill_book` comes with `status: conflict`,
`data.rebook: true`, `replaces: true`, `label_key` `inbox.proposal.billRebook`
and `detail {bill_id, special_payment_id, before}`: applying removes the old
special payment from the contract and books the new result (none at €0). Before
applying, the gist itself says that the correction replaces the recorded bill of
the period and how the result changes: `gist.key`
`inbox.gist.invoice.correction` or `inbox.gist.invoice.correctionBooked` (if it
was booked), `params {from, to, balance, result}` with `balance` = the previous
result. Without any of
these signs it stays a conflict as before, not ticked.

*(v3.11.0, `schema_version` 7)* **Customer rights.** New fields, none of them
a core field (missing is no flag): on the bill `basic_supply` (basic supply
yes/no, as the bill states it), `credits` (list `{label, amount, kind}` with
`kind` `bonus` or `credit_other`: credits such as a bonus, not the advance
payments and not the result), `metering_fee` (metering charge for the period,
as printed) with `metering_fee_basis` and `metering_fee_vat_pct`, `fee_notice`
(fee assessment with instructions on legal remedies), `remedy` (`objection` or
`action`, as the instructions name it) and `file_number` (file or cash
reference); on the price change `basic_supply`, `advance_new` and
`advance_new_from` (new advance payment in the letter); on the contract
confirmation `basic_supply`. `basic_supply`, `credits.label`, `credits.kind`,
`metering_fee_basis`, `metering_fee_vat_pct`, `fee_notice` and `remedy` are
helper fields (never flag), `file_number` is a helper entry. *(v3.15.1)*
`basic_supply` only counts with a quote that stands in the document and names the
type of supply (“Grundversorgung”, “Sondervertrag” …), or as a statement of the
person (`edits`); otherwise neither `contract_supply_kind` nor `supply_kind` in
`contract_create` results. Documents read
before keep their reading; only reading again asks for the new fields.

*(v3.15.0, `schema_version` 8)* **Partial quantities on the bill.** New list
field `quantity_parts` on the bill: if it splits the consumption into several
“unit price” lines (Arbeitspreis) with their own period (for example before and
after a price change), one item per line `{from, to, kwh, ct, amount, basis,
vat_pct}` with its own quote; not the energy tax or CO₂ price lines. For
**water** one item per section and line `{section, from, to, m3, eur_per_m3,
amount, basis, vat_pct}`: the section (`trinkwasser`, `schmutzwasser`) also from
the heading above the lines, the price in € per m³ as printed (on the bill in ct
per m³), the rate per section; taken over only once a section has at least two
lines, then all lines of both sections; not rainwater, not standing, basic or
provision charges. The fields are added, the version stays 8. No core field and no mandatory review; the VAT rate is read as for the
unit prices (quote, tax column, VAT line). The “bill” proposal takes them over
as `quantity_parts` (see [Supplier bills](#supplier-bills-v310)), with
`quantity_parts` in `sources`, when there are **at least two** lines and none is
flagged; a flagged line, one without dates or quantity or one outside the
period holds all of them back, and the proposal names the open point
`{field: "quantity_parts", reason: "unsure"}`. Confirming or correcting the line
(`item_edits`) brings them along. A bill without partial quantities stays as it
was. A new version of a recorded bill (conflict, correction) brings its partial
quantities; if the bill is already recorded with the same values (`exists`),
add them in the form. The draft “Household from documents”
(`GET /api/inbox/draft`) takes them into the “bill” entry by the same rule
(field `quantity_parts`, kind `parts`): different partial quantities of two
versions are a decision, a recorded bill without partial quantities gets them
added (`update`), one with other partial quantities is a conflict (`conflict`).

**Change — `PATCH /api/inbox/{id}`** with `assignment`, `edits`
(`{field: value}` confirmed or corrected; `null` takes it back), `type`
(another type: the reading is discarded), `status` (`filed` file away, *(v3.15.0)*
without a stored assignment with the prefilled one, marked `auto: true`; `new`
back; *(v3.12.0)* `failed` only with `reason: "pdf_unreadable"`: the browser
could not read the PDF, the entry is then “failed” with the error
`errors.inbox.pdfUnreadable`; a done or filed document stays) or `note`.
*(v3.13.0)* `item_edits` decides per entry of a list field:
`{field: {"<position>": {action: "confirm" | "correct" | "discard", value?}}}`,
`null` takes the decision back; `value` names only the changed sub-fields (a second
correction adds to the first). An unknown field, a position the reading does not
have or an unknown decision → `400` `errors.inbox.itemEditInvalid`, an unreadable
value → `errors.inbox.editInvalid`. In the preview every entry carries `index`
(position as stored), `origin` (`read` | `corrected`), `confirmed`, `decision` and,
when corrected, `read_value`; discarded entries show `status: "discarded"` and go
into no proposal; `schema.<field>.item_options` names the choices of the
sub-fields. Answer like the preview.

**Read — `POST /api/inbox/{id}/classify`, then `…/extract`** with
`{pages: [text per page], consent?, fresh?}`. The browser reads the text layer
(pdf.js), *(v3.9.0)* with the position of every text piece: pieces of one line
(same baseline, within one line of the document) stand from left to right, even
if the PDF draws a right-aligned number character by character from the right,
and a space stands only where the document has a gap. Lines the document writes
from the left stay as before. `classify` recognises the type, `extract` reads the fields of that
type and checks them; without a type `extract` does both. Cached per provider,
model and schema version (`fresh: true` asks again). The write lock is taken
only after the service answers. A provider other than `local` requires
`consent: true`, otherwise `409 errors.inbox.consentRequired` with the name of
the service.

| Status | `code` | When |
|---|---|---|
| `400` | `errors.inbox.off` | no service set up (`ocr_endpoint` empty) |
| `400` | `errors.ocr.notLocal` | an address of the service is not in the home network |
| `400` | `errors.inbox.noText` | no text layer (a scan) and a provider that takes text only |
| `400` | `errors.inbox.pagesInvalid`, `errors.inbox.providerUnknown` | unreadable text layer, provider not registered |
| `409` | `errors.inbox.consentRequired` | provider outside the home network without consent |
| `502` | `errors.inbox.truncated` *(v3.7.0)* | the answer broke off at the context window (`done_reason` or `finish_reason`: `length`), also on the second attempt with a larger window and double the answer budget; names budget and window |
| `502` | `errors.ocr.timeout`, `errors.ocr.unreachable`, `errors.inbox.badAnswer`, `errors.inbox.modelMissing` | the service does not answer, gives no usable answer, or the model is missing |

When a cloud service reads, its messages come on top
([below](#get-apiinboxcloud--patch-apiinboxcloud-v370), “When reading”).

**Take over — `POST /api/inbox/{id}/apply`** with `{proposals: [id, …]}`. Only
those, through the same services as manual entry. An unknown ID →
`400 errors.inbox.proposalStale` (nothing happens). Answer: `applied`,
`skipped` (already there), `failed` (error per proposal), `entry`, `proposals`,
*(v3.12.0)* `activity_id` (history entry, `null` without anything applied).

**Queue — `POST /api/inbox/queue`** (`{ids?}`; without, all new and failed
documents) and **`DELETE /api/inbox/queue`** (queued ones become new again).
The open page works through them one document at a time.

**Check list — `GET /api/inbox/review`.** Only the flagged fields of all
documents that have been read and not yet taken over: `entry_id`, `name`,
`type`, `field`, `item`, `value`, `quote`, `page`, `reasons`.

#### Household from documents *(v3.7.0)*

One draft across all documents that have been read and not yet taken over
([guide](../anleitungen/haushalt-aus-dokumenten.md)). It works only with the
stored readings (`extraction`, plus `edits`) and asks no service. Whoever may
take over a single document may write.

**Draft — `GET /api/inbox/draft`** (`?documents=inb_…,inb_…` takes only these).
Answer: `summary` (`documents`, `used`, `duplicates`, `without`, `meters`,
`meter_changes`, `contracts`, `prices`, `advances`, `readings`, `bills`,
`reminders`, `questions`), `utilities` (order of the sections), `items`,
`documents` (per document `state`: `used`, `duplicate` with `duplicate_of` —
the same older document as `entries[].duplicate_of` in `GET /api/inbox`, even
if it has already been taken over —, `no_utility`, `no_meter`, `no_start`,
`meter_choice` *(3.9.0)* — meter open, see `missing` —, `nothing`; plus
`items`), `findings` (`start_near` *(3.9.0)* — recorded contract with a start
up to 7 days off, `{provider, from, date}`: start according to the document
and on record —, `gap`, `overlap`, `falling`,
`chain_mismatch`, `duplicate`, `no_meter`, `same_supplier` — bills in another
spelling at the meter and in the time of a contract with a shared name —,
`invoice_wp`/`invoice_bp` — a bill price differs from the confirmation or price
change, `{name, date, invoice, chain}` —, `start_from_invoice` — start moved
forward to the first bill of the same contract —, `bill_corrected` — corrected
bill, the later version applies — with `params` and `docs`), `missing`
(`advance`, `prices`, `working_price`, `base_price`, `prices_unconfirmed` —
prices only on bills, still to be confirmed; each with `which`: `wp`, `bp`,
what is missing after taking over what is pre-selected —,
`working_price_gap`/`base_price_gap` — a period without a price, `params`
`{provider, from, to}` —, `meter_choice` *(3.9.0)* — a number or market
location without a recorded meter, and several meters with data are possible,
the one already has another measuring point or fits only half; `params`
`{meter, count, meters}`, `docs`, `href` to the first document (choose the
meter there; a saved assignment applies in the next draft) —, `water_prices`, `contract_start`, `old_final` (meter
swap without the closing reading of the old meter: it is only inferred from a
reading at most 7 days before), `open` — the open points of the proposals,
`open: [{field, reason: missing|unsure}]`, one line per contract or supply
relationship with its documents in `docs`, unless the draft has them from
another document — with `href`), `targets` and `queue` (as in
`GET /api/inbox`).

An entry is a group of fields with one tick:

```json
{ "id": "d_5c1e0a9b3f27", "kind": "contract", "utility": "strom", "status": "new",
  "check": false, "checked": true, "actionable": true, "optional": false,
  "label_key": "inboxDraft.item.contract.new",
  "params": { "provider": "Nordlicht Energie GmbH", "from": "2025-04-01", "to": null },
  "fields": [
    { "name": "start", "kind": "date", "value": "2025-04-01", "core": true, "basis": "supply_start",
      "check": false, "reasons": [], "status": "new",
      "sources": [{ "doc": "inb_…", "name": "lieferbeginn.pdf", "field": "supply_start", "quote": "…", "page": 1 }] },
    { "name": "tariff_name", "kind": "text", "value": "Basis 12", "check": true, "reasons": ["differs"],
      "options": [{ "value": "Basis 12", "sources": [] }, { "value": "Basis 24", "sources": [] }] }
  ],
  "docs": ["inb_…"] }
```

`kind` in the order of the take-over: `meter` (`action`: `create`, `adopt` —
the empty default meter —, `existing`; *(3.9.0)* also the one active meter
with data without number and market location if nothing contradicts; the
field `serial` then carries `device_id`, the device that ran at the time of the
number), `meter_change`, `contract`,
`contract_end` (previous contract, only as an offer), `prices` (fields
`wp:<date>`, `bp:<date>` per month), `advances` (`ap:<date>`), `readings`
(`r:<date>`), `bill` (with booking of the result), `gas_factor` (`gf:<date>`),
`reminder`. `status` of the entry: `new`, `update` (existing, gets added to),
`exists`, `conflict`, `overlap`; `update` and `overlap` are *(3.9.0)* always
`check` with the reason `existing_update` or `existing_overlap` and never
`checked` (pre-selected is only what does not touch the recorded data); a
contract at an existing meter counts as recorded with the same start or — same
supplier or same contract number — with a start up to 7 days off
(`start_near`, the recorded start stays); contracts of the meter's group count
too. *(3.9.0)* The final start is compared, also after moving it forward to the
first bill (`invoice_earlier`) and for a predecessor contract made from bills.
Confirmations with the same contract number give the earliest start, whatever
order they were filed in. Within the same supply relationship, a start up to
7 days off at the same meter is the same contract (for example the brand's
confirmation and the supply start letter of the billing municipal utility);
different contract numbers stay two. Same start with another supplier name,
and the recorded contract carries no other contract number: the recorded
contract as a question “the same supplier?” (`label_key`
`inboxDraft.item.contract.sameSupplier`, `params.existing` = the recorded
name, reason `same_supplier`, `detail` `{provider, start, end, document}`, field
`provider` with `status: conflict`, `existing` and `check: false`; taking over
never writes the recorded name). `requires` *(3.9.0)*: on `prices`, `advances`
and `bill` the `id` of the contract entry without which the entry is not taken
over (the contract does not exist yet, or its supplier is a question),
otherwise `null`; such an entry is only `checked` when its contract is, and
`checked_with` is its default once the contract is ticked. Meter readings
belong to the meter, not to the contract. Per field `new`, `exists`, `conflict` (with
`existing`; a bill price with `price_matches` is `exists`). `check` on a field:
doubtful (flagged quote — the marks by today’s data as in the list and the
preview, `Proposals::marks` — and no second document that confirms it; bill
prices do not confirm each other), reasons
from the quote check plus `differs`, `conflict_existing`, `chain_mismatch`,
`inferred`, `falling_reading`, `assumed_date`, `swap_open` (reading after a
swap without a closing reading), `swap_readings` (a swap from the readings
does not quite fit: another running device, a reading above the closing
reading, a falling new meter or a reading from the swap day on in the existing
data — then not pre-selected, as in the single document). `hint` `newest`:
different identifiers, the one from the most recent document is pre-selected,
the others in `options`. Read where the extraction has them: `document_date`,
`document_title` (corrected bill) and `meter_readings` (readings per meter of
a bill; the same number with consecutive periods → readings of that meter,
with overlapping ones → `missing` `two_registers`). No meter reading
is created on the swap day (the swap carries the readings). A reading field
marked as estimated (`is_estimated`, according to the bill:
`reading_*_estimated`, `meter_readings[].estimated`) creates an estimated
meter reading. `basis` of the start:
`confirmation`, `supply_start`, `invoice`, `invoice_earlier` (moved forward to
the first bill), `existing`; of the end `document`, `successor`; on a price
row `vat_changed` (same net price, different VAT rate according to the bill).
Bill prices count gross (net with a VAT rate that was read, converted as in the
inbox, also when confirmed or corrected — entered in the same basis as
printed); a price row only from net prices carries `net: {vat_pct}`. `core`:
core field — if one is doubtful, the entry is `check` and not pre-selected.

**Take over — `POST /api/inbox/draft/apply`** with
`{items: [id, …], confirm: {id: [field, …]}, choose: {id: {field: option}}, documents?}`.
A selected entry writes its fields that are new and not doubtful, plus the core
fields (ticking confirms them), the ones named in `confirm` and the option
picked in `choose`. An unknown ID, an unknown field or an option outside the
list → `400 errors.inbox.proposalStale` before anything is written; nothing
selected → `400 errors.inboxDraft.nothingSelected`; *(3.9.0)* an entry without
the contract entry named in its `requires` → `400 errors.inboxDraft.needs.contract`,
also before anything is written. If a bill's contract is missing while taking
over (it failed), the bill is listed in `failed` with this code and is not
created; up to 3.7 it was created without a contract and booked its result on
the contract that ran at the time. First the server makes a
backup `pre-inbox-…` (Settings → Data and backup, reason “before household from
documents”). Answer: `applied` (per entry `ref`), `failed` (per entry or field
with `error`, `code`), `created` (`meters`, `meter_changes`, `contracts`,
`rows`, `readings`, `bills`, `booked`, `gas_factors`, `reminders`), `bills`
(for “Check the bill”: `utility`, `id`, `meter_id`, `period_from`,
`period_to`, `booked`), `missing`, `documents` (`done`, `filed`, `open`) and
`snapshot`. Documents the draft covers completely are `done` afterwards (what
was taken over in `applied`, assignment set, marks and key message `gist`
renewed as after `POST /api/inbox/{id}/apply`), probable duplicates `filed`
when their original is `done`; the list keeps working out `duplicate_of` from
the content, it is not stored. *(v3.15.0)* Duplicates get the assignment of their
original; `documents` also names `linked` and `unlinked` (documents of the draft with
and without a place).

**Delete — `DELETE /api/inbox/{id}`.** The entry and its PDF. *(v3.15.0)* If the
document is attached anywhere (stored assignment, something taken over from it, a
receipt on a record), the server answers `409 errors.inbox.linked` and nothing is
deleted; `detail.links` names every place: `{type, utility?, id, keeps_file, …}`
with `type` `contract`, `meter`, `bill`, `reading`, `period`, `tenancy_statement`
or `activity` and details to name it (`provider`, `start`, `end`, `name`,
`period_from`, `period_to`, `date`, `counter`). With **`?confirm=1`** it deletes
anyway; the PDF only stays where `keeps_file` is true (the record itself names it
as a receipt). Up to v3.14 the call deleted an assigned document without asking.

**Reminder — `POST /api/inbox/{id}/remind`** with `{date: "YYYY-MM-DD"}`
*(package betrieb)*: a reminder for the document (payment reminder: “sort out
…”) at the assigned meter, with the person responsible for the contract; the
document is filed afterwards. Answer like the preview. Without a valid date
`400 errors.reminder.dueRequired`.

#### Folder — `POST /api/inbox/folder`

*(v3.7.0, package betrieb)* Reads `<data directory>/posteingang/` (admins only,
otherwise `403 errors.auth.adminOnly`; a missing folder is created). Only files
directly in the folder, no hidden ones, no symbolic links; PDF by content, up
to 10 MB; at most 20 per call, a file younger than 10 seconds waits. Afterwards
it is in `posteingang/übernommen/` (a duplicate too), a refused one in
`posteingang/fehler/`. Answer:

```json
{ "dir": "posteingang", "imported": [{ "name": "Bill.pdf", "id": "inb_…", "moved": "übernommen/Bill.pdf" }],
  "duplicates": [], "failed": [{ "name": "photo.pdf", "reason": "type", "moved": "fehler/photo.pdf" }],
  "skipped": [{ "name": "link.pdf", "reason": "symlink" }], "waiting": 0, "more": false }
```

`reason`: `type` (not a PDF), `size`, `rejected` (with `code`), `quota` (the
receipt store is full — the file stays), for `skipped` `symlink`,
`not_a_file`, `outside`, `unreadable`. `moved` is `null` when moving failed.
*(v3.14.0)* If the app may not write in the folder or in an existing store
(`folder.writable: false` in `GET /api/inbox`), it reads nothing in, not in the
run after a request either: the lists stay empty, the files stay, and only then
the answer also carries `"blocked": "not_writable"`.

#### Documents — `GET /api/documents`

*(v3.15.0)* All documents of the installation, newest first; the inbox is the view of the open ones. Each appears once in
`documents`: `{id, attachment_id, inbox_id, title, label, file_name, type, photo, mime, size, added, date, provider,
utilities, status, links, unlinked_reason}`.

- `title` is the readable name in the language of the request: type, supplier and date of the document, without a reading
  type and arrival date; a name given by hand (`label`) comes first. The file name is in `file_name`.
- `links` names every place like `detail.links` when deleting; `taken_over: true` means the record or a value in it came
  from the document. It cannot be unlinked there (`400 errors.document.takenOver`). Without a place `unlinked_reason` says why: the kind of the
  deleted record (`bill`, `contract`, …), `detached` (unlinked there) or the state from the household from documents (`duplicate`, `no_utility`,
  `no_meter`, `meter_choice`, `no_start`, `nothing`).
- `status`: `open` (waits in the inbox), `filed`, `done` or `null` (never in the inbox).
- `targets` lists contracts (ended ones too), meters and bills a document can be attached to.

**Name — `PATCH /api/documents/{id}`** with `{label}` (at most 120 characters). **Places —**
`POST` and `DELETE /api/documents/{id}/links/{type}/{u}/{target}` with `type` `contract`, `bill` or `meter`. Contract and
bill then name the file themselves as a receipt. The meter is part of the document’s assignment and can only be set while
there is none (otherwise `400 errors.document.notLinkable`). A detached contract or meter counts as the person’s choice.
If the target does not exist, `404`. Response: the document as in the list. Deleting goes through the inbox or the
receipts.

#### File — `GET /api/utility/{u}/dossier`

*(v3.7.0, package betrieb)* `?meter_id=` or `?contract_id=` (otherwise `400
errors.dossier.scope`; unknown → `404`). `items`, newest first:

| `kind` | What | Fields |
|---|---|---|
| `inbox` | a done or filed inbox document assigned to the meter or contract | `type` (document type), `inbox_id`, `status`, `gist`, `bill_id` (when it became a bill) |
| `bill` | supplier bill | `type` (`annual`, `final`, `interim`), `bill_id`, `period_from`, `period_to`, `result_eur`, `amount_eur`, `attachment_ids` |
| `receipt` | receipt on the contract | `contract_id`, `provider` |
| `photo` | photo of a reading (meter only) | `counter` |

Every item has `date` (the document’s effective date, otherwise when it
arrived), `title` and `attachment_id` (or `null`). A PDF appears only once.

#### `GET /api/inbox/cloud` · `PATCH /api/inbox/cloud` *(v3.7.0)*

Reading in the cloud for the inbox: an opt-in, off until someone who manages
the installation switches it on
([guide](../anleitungen/posteingang.md#reading-in-the-cloud)). Text recognition
stays in the home network; this is a separate path. `GET` returns the
state, **never the key**:

```json
{ "success": true, "data": {
  "enabled": false, "provider": "anthropic", "endpoint": "", "model": "",
  "timeout_s": 120, "has_key": false, "keys": { "anthropic": false, "openai": false }, "ready": false,
  "active": false,
  "preset": "anthropic", "experimental": true,
  "presets": [
    { "id": "anthropic", "provider": "anthropic", "endpoint": null, "label": "Claude (Anthropic)", "host": "api.anthropic.com", "has_key": false },
    { "id": "mistral", "provider": "openai", "endpoint": "https://api.mistral.ai/v1", "label": "Mistral", "host": "api.mistral.ai", "has_key": false },
    { "id": "custom", "provider": "openai", "endpoint": null, "label": null, "host": "", "has_key": false } ],
  "providers": [
    { "id": "anthropic", "label": "Claude (Anthropic)", "destination": "api.anthropic.com",
      "notice": "The document goes as a PDF to …", "sends": "pdf", "default_model": "claude-opus-5-5" },
    { "id": "openai", "label": "OpenAI-compatible service", "destination": "",
      "notice": "The document’s text goes to …", "sends": "text", "default_model": "" } ] } }
```

(`presets` shortened; in full: `anthropic`, `openai`, `mistral`, `openrouter`,
`gemini`, `custom`.) `notice` is the note the inbox shows before every reading
(in the language of the request), `destination` the host the document goes to,
`sends` what leaves (`pdf` or `text`). `ready` means the service could send —
switched on **and** with a key. After restoring a backup on another server
`enabled` is true, `ready` is not. `active` means ready **and** chosen with the
switch of the “Reading documents” card (`inbox_provider`) — then something
really leaves. *(“Reading documents” card, additive)* `preset` is the preset that
matches provider and address (otherwise `custom`), `presets[].has_key` whether a
key is stored for that destination — on the OpenAI-compatible path it belongs to
the host. `experimental`: no cloud path has been checked against real-world
feedback yet; `GET /api/inbox` reports the same (`provider.experimental`).

`PATCH` takes the same fields (`enabled`, `provider`, `endpoint`, `model`,
`timeout_s`), all optional, plus `api_key` (new key; empty = keep) and
`clear_key` (`true` = the provider's key, otherwise the id of a provider; the
selection stays). *(“Reading documents” card, additive)* `preset` sets provider
and address from the preset; `select: true` lets the service read as soon as it
is ready, `select: false` leaves `inbox_provider` as it is. Response as for
`GET`. Only a complete connection is switched on. If that makes it ready, the
server without `select` sets `inbox_provider` to the provider, and back to
`local` when switched off; whoever chose “Local” while the cloud was ready keeps
that. Via `PATCH /api/settings`, `inbox_provider` only accepts a
cloud service while it is ready, otherwise `400` (text of
`errors.inboxCloud.off`). Admins only, otherwise `403` `errors.auth.adminOnly` —
the same for the `inbox_*` keys via `PATCH /api/settings`.

| Status | `code` | When |
|---|---|---|
| `400` | `errors.inboxCloud.noKey` | switching on without a key |
| `400` | `errors.inboxCloud.noEndpoint`, `errors.inboxCloud.noModel` | OpenAI-compatible without an address or model |
| `400` | `errors.inboxCloud.httpsOnly` | address not `https://` or with credentials |
| `400` | `errors.inboxCloud.notPublic` | address or name in the home network (`192.168.…`, `nas.local`, `fritz.box`, a name without a dot) |
| `400` | `errors.inboxCloud.keyFormat` | key not 8–500 printable characters without spaces |

**When reading** (through the inbox) the connections report: `400`
`errors.inboxCloud.off` or `noKey` (not switched on), `notPublic` (a resolved
address is not public), `notPdf`, `emptyDocument`; `413` `tooLarge` or
`tooLargeLimits`; `422` `refusal` (the model declines); `429` `rateLimited` with
`Retry-After`; `502` `unauthorized` (the service rejects the key — deliberately
not `401`, which in the interface means “sign in again”), `redirect`,
`unreachable`, `badAnswer`, `truncated`, `rejected`; `503` `overloaded` with
`Retry-After`; `504` `timeout`. What each provider sees and how the connection
is checked: [Security](../betrieb/sicherheit.md#reading-in-the-cloud-v370).

#### `GET /api/inbox/cloud/models` · `GET /api/inbox/local/check` *(v3.7.0, “Reading documents” card)*

Both admins only (otherwise `403` `errors.auth.adminOnly`), both without a
document.

**`GET /api/inbox/cloud/models`** — the models of the cloud service that is set
up (stored provider, address and key; the key stays on the server).
OpenAI-compatible `GET <base>/models` with `Authorization: Bearer`, Claude
`GET https://api.anthropic.com/v1/models?limit=1000` with `x-api-key` and
`anthropic-version`. The same rules as for reading (HTTPS only, never the home
network, the checked address, no redirect) and the same errors (`noKey`,
`noEndpoint`, `notPublic`, `unauthorized`, `redirect` …). Only ids that may be
stored as `inbox_cloud_model`, at most 1000, in the service’s order:

```json
{ "success": true, "data": { "provider": "openai", "preset": "mistral",
  "models": [ { "id": "test-model-a", "label": "" }, { "id": "vendor/test-model-b", "label": "Test Model B" } ] } }
```

**`GET /api/inbox/local/check?endpoint=…&api=ollama|openai`** — “Check
connection” for your own service (without parameters the stored
`ocr_endpoint`/`ocr_api`): Ollama `GET /api/tags`, OpenAI-compatible
`GET /v1/models`, home network only like text recognition. Response
`{ host, api, models: ["qwen3.8:latest", …], model, model_found }` — `model` is
`inbox_model`, `model_found` says whether it is among them (also with
`:latest`). Errors as for text recognition: `400` `errors.ocr.off`,
`errors.ocr.notLocal`, `errors.ocr.unreachable`, `errors.ocr.timeout`,
`errors.ocr.badAnswer`.

### `POST /api/ingest` *(F1009, v1.9.0 — Home Assistant)*

An idempotent push intake for external data suppliers. **Upsert per (meter,
date):** a renewed push on the same day updates the value instead of creating a
second reading.

```jsonc
// Header (only if a token is set): Authorization: Bearer <token>
{
  "utility": "strom",
  "meter":   "stromzaehler_haus",  // external_id alias OR internal meter ID
  "value":   12345.6,              // alias: "counter"
  "date":    "2026-06-02"          // optional, default today; an ISO stamp is truncated
}
```

Response `201` (new) resp. `200` (updated) with
`{ status: "created"|"updated", utility, meter_id, date, counter, reading_id,
suspect }` — `suspect` since v2.6.0: if the value is lower than the previous
reading of the same device, it is stored but marked as suspect
(`suspect: true`, plus `previous: {date, counter}`) and only counts after
confirmation in the interface. A rollover with maintained `digits` is not
suspect. A push is therefore never rejected where it was
accepted before.
Errors: `401` (token needed/wrong; since v2.6.0 with sign-in switched on also
without a token set: `errors.ingest.tokenRequiredWithLogin`), `400` (unknown
utility/meter, no numeric value, no valid calendar date, delivery utility
heating oil/pellets; since v3.1.0 a meter with consumption per period:
`errors.ingest.periodMeter` — it accepts no readings).

If the date lies before the installation of the **first** device, that device is
backdated since v2.5.3 instead of rejecting the reading (typical when back-filling
older readings after a new installation). A date in a gap between two devices
remains a `400`.

#### Timestamps and quarter hours *(v3.3.0)*

Optional `timestamp` — the moment the reading applied to, as ISO 8601 **with a
time zone**: `YYYY-MM-DDTHH:MM[:SS[.ffffff]]` followed by `Z`, `±HH:MM` or
`±HHMM`, just as Home Assistant writes `now().isoformat()`. Anything else →
`400` `errors.ingest.timestampFormat`. Without `date` the day of the timestamp
in the installation’s time zone applies. The day’s reading stays as it was: one
reading per meter and day, the last push wins.

```json
{ "utility": "strom", "meter": "stromzaehler_haus", "value": 12345.6,
  "timestamp": "2026-10-12T14:37:00+02:00" }
```

Two readings with a timestamp give consumption per quarter hour: the difference
is spread over the quarter hours in between in proportion to time.

```text
reading 12,345.0 at 14:07, reading 12,345.6 at 14:37  →  0.6 kWh in 30 minutes
14:00–14:15   8 minutes  → 0.16 kWh   added to the share before 14:07
14:15–14:30  15 minutes  → 0.30 kWh
14:30–14:45   7 minutes  → 0.14 kWh   the next reading brings the rest
```

Nothing is spread for the first reading with a timestamp, for a moment equal to
or before the previous one (the previous one stays the reference), for a
decrease and for a gap of more than six hours — in the last two cases the new
reading is the new start. A suspect reading (`suspect: true`) does not count at all.
*(v3.14.0)* A decrease on the same device is a suspect on the same day too (see
[`is_suspect`](#readings-is_suspect-source-v260-additive)); it never becomes
the reference, and the next correct reading spreads only its own consumption.
Up to v3.13 a decrease on the same day became the reference: 1,000, 990 and
1,001 kWh turned into 11 kWh in one quarter hour instead of 1 kWh in half an
hour. A decrease that is no suspect is a new start: after a meter replacement or
a rollover, or when the reference is from another day and more than six hours
old and the readings show no decrease. After a **meter replacement** the quarter hours start anew even if the new
device starts higher. With
`timestamp` the response also carries `intervals`, the number of quarter hours
touched (`0` if nothing was spread); for a suspect reading the field is
missing.

```json
{ "status": "updated", "utility": "strom", "meter_id": "m_strom_main",
  "date": "2026-10-12", "counter": 12345.6, "reading_id": "20261012-1a2b3c4d",
  "suspect": false, "intervals": 3 }
```

For a profile per quarter hour the reading must arrive at least every 15
minutes — in Home Assistant an automation with `time_pattern` and
`minutes: "/15"`. Since v3.3.0 the template’s REST command sends `timestamp`
along; its automation, however, sends once a day (since v3.15.0 at 0:00, before that 23:55), and nothing is spread
over more than six hours ([Home Assistant](../anleitungen/home-assistant.md)).
Readings up to six hours apart are spread evenly over their gap.

#### Reading at midnight: `"day": "midnight"` *(v3.15.0)*

The app reads the reading of a day D as the reading at the **start** of D (midnight), as the bill does. Up to 3.14 a push
at 23:55 with `date` = D put the reading from the end of the day on D; every month thus got the first day of the next.
With the optional field `day` and the value `"midnight"` the timestamp decides:

<!-- doc-claim: ingest-midnight -->
- `timestamp` is then required, otherwise `400` `errors.ingest.dayNeedsTimestamp`; a value other than `"midnight"` is `400`
  `errors.common.valueInvalid`. **`date` does not win** (it may come along so that older versions of the app read the push
  as before).
- Only in the **window from 22:00 to before 02:00 local time** (the installation’s time zone) does the value become the
  reading of a day: from 22:00 on the reading of the next day, up to 01:59 that of its own day. Counted on the clock; on the
  days the clocks change, 02:00 to 02:59 always lies outside.
- The push **closest to midnight** wins; on a tie the later one (00:05 against 23:55), within the same minute the new one.
  The order of arrival does not matter. The reading carries the time of the value as
  [`time_of_day`](#readings-time_of_day-v3150) (`HH:MM`). A reading without a time (by hand, from a file) gives way to the
  push as with the upsert per day.
- Answer as above, plus `time_of_day`. A push in the window that loses: `status` **`kept`** (`200`, `date`, `reading_id`
  and `counter` of the stored reading). A push **outside** the window creates no reading and only feeds the quarter hours:
  `status` **`outside_window`** (`200`, `date` and `reading_id` `null`). Suspect check and quarter hours as with every push;
  the comparison is with the reading before the day, not with the reading of the same day that the push may replace (it may
  have been measured later). In a batch `kept` and `outside_window` are counted too (additive).
- A push before midnight creates the reading of the next day; until midnight it is planned (`is_future`), after that it
  counts. If no closer push comes after midnight, the next push of the same meter removes the flag.
<!-- /doc-claim -->

```json
{ "utility": "strom", "meter": "stromzaehler_haus", "value": 12345.6,
  "timestamp": "2026-12-01T00:00:00+01:00", "date": "2026-12-01", "day": "midnight" }
```

Without `day` everything stays as before, also for templates from v3.3.0 on with `timestamp`.
**The history stays as it is:** readings from before carry no time, and the app does not shift them. Since v3.15.0 the app’s template sends at 0:00
with `date` = today and `"day": "midnight"` ([Home Assistant](../anleitungen/home-assistant.md)).

#### Batch *(v3.1.0)*

Several readings in one request — for backfilling after a Home Assistant
outage or from Node-RED, ioBroker and openHAB
([Other systems](../anleitungen/andere-systeme.md)). The body is a **list** of
single objects or an object `{"readings": [...]}`; token as for the single push.

```json
{ "readings": [
  { "utility": "strom", "meter": "stromzaehler_haus", "value": 48190.2, "date": "2026-10-05" },
  { "utility": "strom", "meter": "stromzaehler_haus", "value": 48201.7, "date": "2026-10-06" },
  { "utility": "gas",   "meter": "gaszaehler_garten", "value": 9876.5,  "date": "2026-10-06" }
] }
```

- At most **500** entries, otherwise `400` with `code` `errors.ingest.tooMany`.
  An empty list under `readings` or anything other than a list → `400`
  `errors.ingest.bodyInvalid`. In both cases nothing is stored.
- Every entry is handled like a single push: same checks, upsert per meter and
  day, same response fields. A faulty entry does not stop the others.
- Processing runs by utility, meter and date, since v3.3.0 on the same day by
  `timestamp` (for the order, an entry without `date` counts with the date at
  the start of its timestamp). That way the suspect check sees earlier readings of the same
  batch, and the quarter hours arise in the right order. Every data file is
  written once.
- Response **`200` even with partial errors**, results in input order:

```json
{ "success": true, "data": {
  "results": [
    { "index": 0, "status": "created", "utility": "strom", "meter_id": "m_strom_main",
      "date": "2026-10-05", "counter": 48190.2, "reading_id": "20261005-1a2b3c4d", "suspect": false },
    { "index": 1, "status": "created", "utility": "strom", "meter_id": "m_strom_main",
      "date": "2026-10-06", "counter": 48201.7, "reading_id": "20261006-5e6f7a8b", "suspect": false },
    { "index": 2, "status": "error", "code": "errors.ingest.meterNotFound",
      "error": "gas: no meter found for “gaszaehler_garten” (neither as alias nor as ID)" }
  ],
  "created": 2, "updated": 0, "failed": 1 } }
```

`status` is `created`, `updated` or `error`; an error carries `code` (stable)
and `error` (text in the language of the request) — such as
`errors.ingest.periodMeter` for an entry to a meter with consumption per period
(v3.1.0). **Whoever backfills checks
`failed`** — the HTTP status alone only says that the batch arrived. *(v3.14.0)* While a sample household is loaded,
`status` is `held` (held for your own home, a single reading answers `202`), plus the count `held`; see
[Example households](#example-households-v320).

Home Assistant: `rest_command` with `response_variable` (the response is then
under `content`):

```yaml
rest_command:
  energietracker_batch:
    url: "http://192.168.178.10:8080/api.php/api/ingest"
    method: POST
    headers:
      Authorization: !secret energietracker_auth
    content_type: "application/json"
    payload: "{{ readings | tojson }}"

# in an automation or a script:
actions:
  - action: rest_command.energietracker_batch
    data:
      readings: "{{ batch }}"         # list of {utility, meter, value, date}
    response_variable: answer
  - if:
      - condition: template
        value_template: "{{ answer.status != 200 or answer.content.data.failed > 0 }}"
    then:
      - action: persistent_notification.create
        data:
          title: "Energietracker"
          message: >-
            {% if answer.status != 200 %}HTTP {{ answer.status }}: {{ answer.content.code | default('') }}
            {% else %}Rejected: {{ answer.content.data.results | selectattr('status', 'eq', 'error')
            | map(attribute='code') | join(', ') }}{% endif %}
```

Node-RED: a function node after the `http request` node (return “a parsed JSON
object”):

```js
const d = msg.payload && msg.payload.data;
if (msg.statusCode !== 200 || !d) {
  node.error(`Energietracker: HTTP ${msg.statusCode} ${(msg.payload && msg.payload.code) || ''}`, msg);
  return null;
}
if (d.failed > 0) {
  const bad = d.results.filter(r => r.status === 'error').map(r => `#${r.index} ${r.code}`);
  node.warn(`Energietracker: ${d.failed} rejected – ${bad.join(', ')}`);
}
return msg;
```

A single object in the body behaves as before (`201`/`200`).

> **Template for Home Assistant:** `| float` **without** a default and check
> `has_value(…)` before the push — see [`docs/HOME-ASSISTANT.md`](../anleitungen/home-assistant.md).
> `float(0)` from templates up to v2.5.2 recorded a meter reading of 0 when the
> sensor was unavailable.

### `GET|POST|DELETE /api/auth/token` *(F1009)*

Management of the **opt-in** token for the push endpoint. It protects
`/api/ingest` **only**: without a token the ingest accepts values without a
header; as soon as a token exists, it requires `Authorization: Bearer <token>`.
The rest of the API is protected by sign-in (see above), not by this token. The
token is stored only as a SHA-256 hash in `data/auth.json` and returned in
plaintext **once** on creation. Since v2.6.0 `GET` also reports `last_used_at`
(accurate to the hour) — useful for the question "is anything arriving at all?".
<!-- doc-claim: ha-read -->
*(v3.14.0)* `GET` also reports `last_read_at` (when Home Assistant last read `GET /api/summary` or `GET /api/todo`,
recognised by a `User-Agent` starting with `HomeAssistant/`, kept at most hourly in `data/ha_read.json`, not in the
backup) and `connected`: **a token exists or Home Assistant has read within the last 7 days.** The row in Connections,
the “Getting started” list and the home status (`household_state.connections`) use this one rule, so an integration
that reads without a token (open mode, Home Assistant app) counts as set up.

### AI interface (MCP) *(v3.12.0)*

`POST /api/mcp` speaks the Model Context Protocol: JSON-RPC 2.0 over
Streamable HTTP, one message per request, the answer always `application/json`
(no SSE), without a session (no `Mcp-Session-Id`). Versions: `2026-07-28`
(version per request in `params._meta["io.modelcontextprotocol/protocolVersion"]`
and in the header `MCP-Protocol-Version`, `server/discover`, every result with
`resultType: "complete"`) and `2025-11-25`, `2025-06-18` and `2025-03-26` with
`initialize`; without header and without `_meta`, `2025-03-26` applies. A key
with scope `mcp` only sees the reading tools in `tools/list`.

#### Versions and headers

- **2026-07-28:** Every request carries the version
  (`io.modelcontextprotocol/protocolVersion`) and the client’s capabilities
  (`io.modelcontextprotocol/clientCapabilities`) in `_meta`, plus the headers
  `MCP-Protocol-Version` (equal to the version in `_meta`) and `Mcp-Method`
  (equal to `method`). `tools/call` and `prompts/get` also send `Mcp-Name`
  with `params.name`, `resources/read` with `params.uri`. A value that is not
  plain ASCII (umlauts, whitespace at the edges) comes as `=?base64?…?=`
  (UTF-8 in Base64); the server decodes it before comparing. If one of these
  headers is missing, does not match the body or contains characters that are
  not allowed: `400` with `-32020` (`errors.mcp.headerMissing`,
  `errors.mcp.headerMismatch` or `errors.mcp.headerInvalid`; `data.header`
  names the header, never its value). `initialize` and `ping` no longer exist
  in this version (`404`, `-32601`).
- **Older versions:** `initialize` answers with the client’s version if the
  server knows it (`2025-11-25`, `2025-06-18`, `2025-03-26`), otherwise with
  `2025-11-25`. After that the header `MCP-Protocol-Version` names the
  version. `Mcp-Method` and `Mcp-Name` are optional there; if they come, the
  same check applies.
- **Batches** *(v3.13.0)*: Only version `2025-03-26` knows JSON-RPC batches (an
  array of messages in the body; that version requires a server to accept them,
  `2025-06-18` removed them). With this header or without a header the server
  answers up to **20** messages one by one, in the same order, as an array;
  notifications get no answer, notifications only give `202` without a body.
  `initialize` is never part of a batch (`errors.mcp.batchInitialize` at that place
  of the answer), nor is a message of another version. Every message counts in the
  rate limit and in the access log like a request of its own. With a later version a
  batch stays `400` with `-32600` (`errors.mcp.batch`).
- If the header names `2026-07-28` but `_meta` has no version: `400`,
  `-32020`. An unknown version (header or `_meta`): `400`, `-32022` with
  `data.supported` and `data.requested`.
- **Caching** (2026-07-28 only): `server/discover`, `tools/list`,
  `prompts/list` and `resources/templates/list` carry `ttlMs: 300000`
  (5 minutes), `resources/list` `ttlMs: 60000` and `resources/read`
  `ttlMs: 0` (stale at once; a resource may bring its own values), always with
  `cacheScope: "private"`: every answer depends on the key and must not be
  cached across keys.

Checked before the message, in this order:

| Check | Answer |
|---|---|
| switched off (`mcp_enabled`) or `ET_MCP=off` | `403`, `errors.mcp.disabled` or `errors.mcp.lockedByEnv` |
| `Origin` set and not the own address | `403`, `errors.mcp.origin`. Websites in a browser have no access (no allow list, no CORS); a foreign website is already rejected by the CSRF guard in front. Programs such as VS Code or LM Studio send no `Origin` |
| address locked after wrong keys | `429`, `errors.mcp.keyLocked`, `Retry-After` |
| no key | `401`, `errors.mcp.keyRequired`, `WWW-Authenticate: Bearer realm="energietracker"` |
| unknown key | `401`, `errors.mcp.keyRequired`, `WWW-Authenticate: Bearer realm="energietracker", error="invalid_token"`; a failed attempt of the address |
| key without an AI scope (`read`, `admin`, `calendar`, `inbox`) | `403`, `errors.mcp.keyScope`, `WWW-Authenticate` with `error="insufficient_scope", scope="mcp"` |
| more requests than the key may make | `429`, `errors.mcp.rateLimited`, `Retry-After` |
| body over 1 MB | `413` |

The key only counts in the header `Authorization`; one in the address
(`?token=…`) does not.

#### Rate limits

Fixed limits per key, without a setting. A window starts with the first
request after the end of the previous one; rejected requests do not count. The
answer is `429` with `-31005`, `data.retry_after` and the header `Retry-After`
(seconds until the end of the window).

| Bucket | Limit |
|---|---|
| every request to `/api/mcp` | 120 per minute |
| `tools/call` with a reading tool | 60 per minute |
| `propose_*` and `read_document` | 30 per hour |
| `apply_proposal` | 30 per hour |
| `POST /api/inbox` with an AI key | 30 per hour |

`cancel_proposal` counts in the bucket of the reading tools: discarding changes
nothing in the household and still works when the bucket of proposals is full.

Wrong keys: after 20 unknown keys within 10 minutes the address is locked for
5 minutes (behind a proxy from `ET_TRUSTED_PROXIES` the one from
`X-Forwarded-For` counts). Every request to `/api/mcp` from there then gets
`429` `errors.mcp.keyLocked`, even with a valid key. A request without any key
does not count as a failed attempt. Only a key with an AI scope (`mcp`,
`mcp_write`) resets the count; any other valid key (`403`) leaves it unchanged
*(v3.12.0)*.

#### Access log

`GET /api/mcp/journal` (admins only) returns the latest entries, newest
first; `?limit=` from 1 to 500, default 100.

```jsonc
[{ "at": "2026-11-03T10:15:00+01:00", "key_id": "k_1a2b3c4d", "key_name": "AI on the laptop",
   "client": { "name": "Example client", "version": "1.2" }, "method": "tools/call",
   "name": "list_meters", "result": "ok", "status": 200, "version": "2026-07-28", "ms": 12 }]
```

`result` is `ok`, `tool_error` (business error of a tool), `error` (protocol
error), `denied` (origin, key, scope), `rate_limited` or *(v3.13.0)* `undone` (not a
request of the AI: one of its changes was undone in the app’s history,
`method: "app/undo"`, `name: "apply_proposal"`, the AI’s key name); `code` then names the
error code (`errors.*`), an unexpected error also `error_id`. Fields without a
value are left out. The log never contains arguments, contents, meter
readings, document texts or keys; the client’s name is its own statement,
cleaned. Requests of a locked address are not in it, only the attempt that
triggers the lock. Stored in `data/mcp/journal.jsonl`: from 1 MB the file
becomes `journal.1.jsonl` (the previous one is dropped), entries older than
90 days are dropped. Not in the backup; nothing is created while switched off.

Errors come as JSON-RPC errors `{jsonrpc, id, error: {code, message, data: {code, …}}}`:
`message` translated (German for a German installation, otherwise English),
`data.code` the stable key `errors.mcp.*`.

| `error.code` | HTTP | Meaning |
|---|---|---|
| `-32700` | 400 | not JSON |
| `-32600` | 400 | not a valid JSON-RPC message; a batch (array) outside version 2025-03-26 (`errors.mcp.batch`), an empty one or one with more than 20 messages (`errors.mcp.batchTooLarge`) |
| `-32601` | 404 for 2026-07-28, otherwise 200 | unknown method (for 2026-07-28 also `initialize` and `ping`) |
| `-32602` | 200; 400 when a required field in `_meta` is missing | invalid parameters, unknown tool, unknown prompt, unknown resource |
| `-32603` | 500 | unexpected error, only with `data.error_id` (details in the server log) |
| `-32020` | 400 | header `MCP-Protocol-Version`, `Mcp-Method` or `Mcp-Name` missing, not matching the body or containing characters that are not allowed; `data.header` |
| `-32022` | 400 | version not supported; `data.supported`, `data.requested` |
| `-31001` | 403 | switched off or locked by `ET_MCP` |
| `-31002` | 401 | no valid key |
| `-31003` | 403 | foreign origin, key without an AI scope |
| `-31004` | 403 | the tool needs `mcp_write` (`WWW-Authenticate` with `scope="mcp_write"`) |
| `-31005` | 429 | too many requests (`errors.mcp.rateLimited`) or address locked (`errors.mcp.keyLocked`); `data.retry_after`, header `Retry-After` |
| `-31006` | 413 | body over 1 MB (without a length header) |

The own codes lie outside the range that JSON-RPC and MCP reserve for
themselves (`-32768` to `-32000`). Business errors of a tool (unknown meter,
input does not match the schema) are not protocol errors but a result with
`isError: true`: text for the model and `structuredContent.error`
`{code, message}`, with schema errors also `errors` `[{path, rule, expected}]`.
Every figure carries its basis as a number object
`{value, unit, basis, range?, as_of?, parts?, uncertain?, derived?, sign?}`
with `basis` from `measured`, `entered`, `law` *(v3.15.0: from the law, country core)*, `distributed`, `assumed`, `estimated`;
text that someone typed in or that a document brought along (names, notes,
quotes) only appears in the field `untrusted`.

#### Tools, prompts and resources

`tools/list` describes the input and output of every tool as JSON Schema
(`inputSchema`, `outputSchema`); names and inputs belong to class A, outputs
to class B of the stability promise. Setup and examples:
[Connect an AI assistant](../anleitungen/ki-assistent.md); basis and sign:
[Where a figure comes from](../verstehen/18-herkunft.md).

<!-- mcp-tools -->
| Tool | Scope | Purpose |
|---|---|---|
| `get_overview` | `mcp` | start here: state per meter, balance, deadlines, warnings |
| `list_meters` | `mcp` | resolve meters and groups with their IDs |
| `get_deadlines` | `mcp` | deadlines and appointments |
| `get_contracts` | `mcp` | contracts with prices, cancellation date and balance |
| `get_consumption` | `mcp` | consumption and costs per month, year or billing year |
| `get_forecast` | `mcp` | forecast per month with range |
| `get_dynamic_tariff_check` | `mcp` | is a dynamic tariff worth it? *(v3.15.0)* |
| `run_scenario` | `mcp` | what if, against the base case |
| `run_house_scenario` | `mcp` | heating, electricity and PV of the house together *(v3.15.0)* |
| `get_workshop_stages` | `mcp` | workshop in three stages *(v3.15.0)* |
| `list_readings` | `mcp` | readings of a meter |
| `list_bills` | `mcp` | recorded bills |
| `check_bill` | `mcp` | recalculate a bill: verdict, reasons, difference |
| `get_insights` | `mcp` | pointers and recommendations |
| `get_yearly_report` | `mcp` | yearly report as data |
| `list_documents` | `mcp` | documents in the inbox |
| `get_document` | `mcp` | one document: type, fields with quote, proposals |
| `get_document_schema` | `mcp` | fields a document type needs when it is read |
| `read_document` | `mcp_write` | the AI reads a document itself (fields with quote and page, checked against the text) |
| `propose_reading` | `mcp_write` | propose a reading (writes only the proposal) |
| `propose_document` | `mcp_write` | propose taking over a document |
| `propose_workshop_scenario` | `mcp_write` | propose a selection to the workshop, applied only in the app *(v3.15.0)* |
| `apply_proposal` | `mcp_write` | take over a proposal with its ID and summary |
| `cancel_proposal` | `mcp_write` | discard a proposal |
<!-- /mcp-tools -->

A proposal is valid for 15 minutes, once, only for the key that created it; at
most 50 open per key. With `mcp_apply_in_app` (on by default) `apply_proposal` writes
nothing: the person confirms in the app, and the proposal is then valid for 24 hours.

Every balance (`balance_today`, `balance_measured`, `expected_balance`,
`settle_balance`, billing year, bill result, *(v3.13.0)* balance at billing in
`run_scenario`) carries next to `sign` the fields `meaning`
(`credit`, `back_payment`, `balanced`, `payout`, `reclaim`, `no_price`, *(v3.13.0)* `too_few_readings`, *(v3.15.0)*
`provisional`: days without a price in the period, an amount without a verdict like the balance card) and `text`, a ready
sentence in the server’s language (“Credit of €828.01”). An answer with a balance also has
a second text block in `content`, one line per balance: some programs pass on only
`content`. Money is `cost` for consumption, `revenue` for feed-in (`accounting_kind:
feed_in`), and absent for generation. If no contract applies, the amount is missing
(`no_contract: true`, on a sub-meter also `included_in_parent: true`). *(v3.13.0)* If a
contract without a unit price applies (even for part of the period only, say before a
price entered later), the amount is missing as well; instead `price_missing: true` stands
on month, year, billing year, total, forecast and yearly report, and the balance is
`no_price`. *(v3.14.0)* If the price is missing on only part of the days of a month, month,
year, total and yearly report name the amount of the days with a price plus
`price_missing_days`; so do the billing year, the forecast (`get_forecast`, month and total) and
the status of a contract (`status.price_missing_days`, across one bill of several contracts the
days of all parts). The status then names no `verdict`, its balances carry
`uncertain: ["price_missing_days"]`. *(v3.14.0)* <!-- doc-claim: provenance-by-days --> **Basis by days:** if
a total starts or ends in the middle of a month, that month counts with the share of its days
inside (`parts`, `measured_share`); an estimated rest after the end no longer weighs like the
whole month. If the month as a whole is estimated, the total stays estimated, with a smaller
share. The basis of the balance of an earlier contract ends on its last day, not at the
reading after it. The utility total and the total over billing years go through the same
lower limit as every total: shares below 0.5 % drop out, the weakest basis stays with the
smallest share shown. <!-- /doc-claim --> *(v3.14.0)* `payouts_open` and
`payouts_open_at_settle` carry `meaning` and `text` like every balance. *(v3.13.0)* With too few readings yet (`projection_missing`) `balance_today` is `too_few_readings` with basis `assumed`: no credit from a consumption of zero. Month rows: `bonus`, partial months `complete: false` and `covered_until`. Rows
with money carry *(v3.13.0)* `money_basis`, the basis of their money (the weakest input of
quantity and prices), months also `price_basis: assumed` with an assumed price. Billing
years: `reading_on` is the day of the reading the row counts up to (`as_of` the last day
counted; if the reading lies on the last day of the period, it is that day). *(v3.13.0)* If
no reading lies there, `reading_on` is missing and `end_distributed: true` says that the
meter value at the end is spread between two readings (up to v3.12 it was always `as_of`
+ 1). *(v3.13.0)* The row of the whole utility derives its basis from the targets: if a
target ends before its next reading (spread at the contract end), it is distributed, not
measured. The sum over the billing years (`total`) carries `parts` from its rows and is
never stronger than its weakest row. `list_readings`: `skipped: true` if the consumption calculation leaves the reading
out. `measured_until` and `balance_measured` reach only to the last real reading; an
estimated reading after it counts as the estimated part. An output *(v3.13.0)* also
matches its `outputSchema` on the wire: a sub-object without content (say `advance`
without an advance payment) comes as `{}`, never as `[]`.

<!-- mcp-prompts -->
| Prompt | Arguments (all optional) |
|---|---|
| `monthly_report` | `month` (YYYY-MM), `utility` |
| `yearly_report` | `year` (YYYY), `billing_period` (`true`/`false`) |
| `bill_review` | `document_id`, `bill_id`, `utility` |
| `deadlines_check` | `days` (1 to 366) |
| `workshop_proposal` | none *(v3.15.0)* |
<!-- /mcp-prompts -->

`prompts/get` returns a `user` message with steps, outline and rules in the
server’s language. An unsuitable argument → `-32602` with `data.code`
`errors.mcp.promptArgument` and `data.argument`.

<!-- mcp-resources -->
| Resource | MIME | Content |
|---|---|---|
| `energietracker://hilfe/glossar` | `text/markdown` | glossary and formulas (server’s language) |
| `energietracker://hilfe/herkunft` | `text/markdown` | where a figure comes from |
| `energietracker://hilfe/{path}` | `text/markdown` | template: every page that `GET /api/docs` also serves (`LICENSE` as `text/plain`) |
| `energietracker://dokument/{id}.pdf` | `application/pdf` | template: original from the inbox as `blob`, only with `mcp_share_documents`, at most 5 MB |
<!-- /mcp-resources -->

`resources/list` names the fixed ones, `resources/templates/list` the
templates; the document template only when originals are shared. Switched off,
a read answers with `-32602` and `errors.mcp.documentsNotShared`, over 5 MB with
`errors.mcp.documentTooLarge`.

#### Read tools *(v3.12.0)*

Scope `mcp`, all with `readOnlyHint: true`, inputs with
`additionalProperties: false`. `utility` is a utility from `GET /api/utilities`,
`meter` the ID of a meter or group or an alias (`external_id`). Each tool calls
the same service as the endpoint named, on the day of the request, and returns
the same values.

| Tool | Inputs | Returns | Like |
|---|---|---|---|
| `list_meters` | `utility`, `include_inactive` | meters and groups, last reading | `GET /api/utility/{u}/meters` |
| `get_overview` | `utility`, `meter` | per meter the last reading, year and month up to the last reading, twelve-month forecast, current contract (prices, balance to date, balance at the last reading, expected balance, suggested advance payment), tank; deadlines, suspect readings. *(v3.13.0)* On registers of a group with a group contract `group_forecast_12m` (forecast of the group including the standing charge, once, then `same_as`); for the feed-in with recorded payouts the status carries `payouts_received` (`entered`), `payouts_open`, `payouts_open_at_settle`; *(v3.15.0, #128)* with an advance plan the balance is remuneration minus advances, the current advance is under `prices.advance`, there is no `suggested_advance`, and `payouts_in_plan` (payouts in the months of the plan that do not count again; only when above 0). *(v3.14.0)* Per meter `last_change_date` and `days_since_change` (last change of the reading, as in `/api/summary`); among the deadlines of `get_deadlines` also `reading_stale`; *(v3.14.0, onboarding)* `demo_household` `{persona, loaded_at, note}` as the first field, only while the example household is loaded (`note`: a sentence for the AI that it is not the person’s household). *(v3.15.0)* Per meter `dashboard_price` (unit price, for gas also per m³, standing charge per day, `next_change`; as `price` in `/api/summary`, read only); *(v3.15.0, F1052)* `pv_payback` as the last field, only with plug-in solar without a feed-in meter or an entered investment: `plug_in`, `self_consumption` `{source: assumed|measured|missing, assumed_share}`, `investment_missing` (only for plug-in solar without a price), `investment` (`entered`), `commissioned_on`, `benefit_since_commissioning` and `benefit_per_year` (avoided purchase plus feed-in revenue; basis the weakest of price, assumption and interpolated months; per year from the last at most twelve months, with fewer than twelve `estimated` and `uncertain: ["annualised"]`), *(v3.15.1)* `months_without_price` and `months_without_readings` (only when above 0; the saving then carries `uncertain: ["price_missing"]` or `["readings_missing"]`), `break_even` `{month, reached, projected, years}` — the same figures as `GET /api/pv-summary` (`payback`); read-only, no proposal sets price, commissioning or share | `GET /api/summary`, `GET /api/pv-summary` |
| `get_deadlines` | `days` (1 to 366, 60), `include_done`, `utility` | entries from “To do” with `date_source` (`entered` or `derived`), at most 100 | `GET /api/agenda` |
| `list_readings` | `utility`, `meter`, `from`, `to`, `limit` (up to 100, 50), `include_planned` | readings with `basis` (`measured` or `estimated`), the most recent | `GET /api/utility/{u}/readings` |
| `get_insights` | `category` | recommendations, each with `basis: estimated`, figures under `figures`, at most 30 | `GET /api/recommendations` |
| `get_yearly_report` | `year` (default: previous year), `utilities`, `billing_period` | consumption, costs and CO₂ per utility, months per meter, on request the billing years that end in the year | `GET /api/reports/yearly` |
| `get_contracts` | `utility`, `meter`, `include_past` | contracts per meter or group with phase, deadlines (`notice_source`, `renewal_term`), successor (`gap_days`, `gap_covered`), prices, status and rights notes; contract and customer number only with `mcp_share_identifiers`, under `untrusted`. *(v3.13.0)* A settled earlier contract (`settled_until`) names in its status only `balance_today` and `expected_balance` at 0.00 (`entered`) with the sentence “Settled: billed with the bill up to …”, no `balance_measured`. *(v3.14.0)* Due dates without a rhythm: `prices.advance_dates_per_year` (instalments per year, unit `dates/year`, like `current_advance_dates_per_year`); the advance then applies per date | `GET /api/utility/{u}/meters/{id}/contract-status` |
| `get_consumption` | `utility`, `meter`, `granularity` (`month`, `year`, `billing_period`), `from`, `to` (YYYY-MM), `heat_adjusted` | rows with `basis` per row, at most 60 (the most recent), total as a number object | `GET /api/utility/{u}/[meters/{id}/]consumption`, `…/billing-periods` |
| `get_forecast` | `utility`, `meter`, `months` (1 to 60, 12) | months with band, total, annual value with range, model and quality, warnings; all `estimated`. *(v3.13.0)* A register of a group with a group contract names `priced_by_group` (the group as `meter` returns the costs including standing charge and advance payment); its months are billed by the group contract: costs at the unit price of the register, without one `price_missing`. *(v3.15.0)* `price_from` on a month: contract with prices per month, the price comes from this earlier month (assumption); likewise on the months of `get_consumption`, there with `price_basis: assumed` | `GET /api/utility/{u}/meters/{id}/forecast` |
| `get_dynamic_tariff_check` | *(v3.15.0)* `meter` (electricity meter) | per saved dynamic offer the bill of the last twelve full months (`bill`), the same months with the offer including the metering system (`with_offer`) and the difference (`difference`, positive: costs more), both `estimated` with a `range`; `result` (`cheaper`, `more_expensive`, `even`, `depends_on_assumptions` when the ends of the range disagree), `assumptions` (every assumption as a sentence as on the card), `months_without_price`, `months_without_bill`; without an offer `reason: no_dynamic_offer`. The name of the offer is under `untrusted` | `GET /api/utility/strom/meters/{id}/dynamic-tariff-check` |
| `run_scenario` | `utility`, `meter` (instead of `meter_id`), otherwise like `POST /api/forecast/scenario`: `winter_pct`, `room_temp_delta`, `saving_pct`, `baseload_pct`, `ev_km`, `jaz_from`, `jaz_to`, `measures`, `tariff`, `budget_eur`, *(v3.12.0)* `price_pct`, `replace`, `pv_size_pct`, `pv_kwp_now`, `battery_kwh`, `self_use_pct`, `feed_in_ct` … | baseline, scenario and difference, months, advance payment, balance at settlement, ranking; all `estimated`. *(v3.12.0)* `profile`: the group’s examples with `arguments` (path, value, `basis: assumed`), measures, levers; `calc`; for deliveries `delivery`, `tank`, `replacement` (assumptions `assumed`), for solar `pv` (measured year `measured`, scenario `estimated` with a `range` without quarter-hours) | `POST /api/forecast/scenario` |
| `run_house_scenario` | *(v3.15.0)* `heat` (`utility`, `meter` instead of `meter_id`, `measures`, `replace`), `power` (`meter`, `working_price_ct`, `ev_km`, `ev_kwh_per_100km`, `ev_charging`, `supply`), `pv` (with `new`: new PV from an offer, *(E72)* with `smart_meter`), `battery`, `prices` (with `interest_pct`), `years` (1 to 30, 20), `budget_eur` | house today and after per energy carrier (`carriers`), difference per year with a `range` without quarter-hours, CO₂, new load and how much of it the PV covers, *(eeg2)* `feed_in_cap` (feed-in limit of the new PV system under the EEG 2027: `applies`, `share` `law`, `curtailed_max`, `source`; no field without a limit), purchase cost (`entered`; *(v3.15.0)* `null` without any purchase), payback in years, net present value and discounted year (rate 3 % `assumed` when not given), sensitivity, with a budget two proposals (`budget`, budget and costs `entered`), assumptions with `origin` and `basis` (example values `assumed`); everything `estimated`, every figure a number object | `POST /api/forecast/scenario/household` |
| `get_workshop_stages` | *(v3.15.0)* like `POST /api/forecast/scenario/stages`: `basis`, `model`, `regression`, `weather`, `heat` (`meter` instead of `meter_id`), `saving` (without own measures; contracts only as `contract: true`, the cheapest offer per contract as on the page; with `p14a` “register under § 14a”), `ev`, `invest`, `p14a` (grid unit price, module of the new heat pump, layout, installation), `costs`, `boiler_due`, `money` (*(co2w)* with `co2_scenario_eur_t`, `co2_scenario_from`), `search` | `stages` (`today`, `saved`, `reference`, `invested`, each `cost_year` with `range`, `cost_month`, `co2_kg`), `steps` (the stairs), `heating` (heating load, switch point, `chosen` with the share of own sun and the immersion heater, `existing_hybrid`), `solar`, `money` (`purchase`, `saving_year`, `paid_after_months`, `plus_at_end`, *(v3.15.1)* `rest_debt`: remaining debt of a longer loan, already deducted in `plus_at_end`), search `proposals`, `p14a` (grid unit price with `basis`, per device stage, module, `saving_year`, `grid_kwh`), *(co2w, only with a price)* `co2_scenario` (`price` and `from` with `basis`, `origin` `settings` or `entered`, `from_origin`, `surcharge` per fuel in ct/kWh, `reference_year`, `with_year`), `values` (values used with `basis`: measured, entered or assumed; from the settings `entered`), `missing`, `not_included`, `warnings`; everything `estimated` | `POST /api/forecast/scenario/stages` |
| `list_bills` | `utility`, `meter` | recorded bills, amounts `entered`, at most 50; `reading_estimated`, `estimated_end_reading` (`estimated`); *(v3.15.0)* `quantity_parts` (partial quantities on the bill: `from`, `to`, `quantity`, `price`, `amount` `entered`, `basis`, `vat_pct`; for water also `section`, quantity in m³, price in ct/m³); invoice number only with `mcp_share_identifiers`, under `untrusted` | `GET /api/utility/{u}/bills` |
| `check_bill` | `utility`, `bill_id` | verdict, reasons with text, the bill against the own calculation, edges with their basis, difference, missing prices, gas factors, findings “Your rights as a customer” (deadline `deadline`; if it moved to the next working day, also `nominal_end`); *(v3.15.0)* `quantity_parts` per part: `invoice` (as in `list_bills`), `gross_price`, `contract_price`, `recalculated` (derived), `estimate` (`distributed`: what your own readings suggest over the days of the part), `price_ok`, `amount_ok`, plus `covers`, `used`, `sum`, `measured`; for water `sum` is the sum of the drinking water parts, plus `missing_sections` (sections without partial quantities); read only, partial quantities are proposed only by the inbox; invoice number as in `list_bills` | `GET /api/utility/{u}/bills/{id}/check` |

Basis per value:

- **Month:** `measured` from reading intervals of up to 45 days, `distributed`
  for longer intervals like the “≈” mark in the app, `estimated` at an estimated
  reading or after the last known tank level. *(v3.13.0)* In a total over several
  meters a month is `estimated` as soon as one meter behind it spreads it at an
  estimated reading.
- **Total** (year to date, billing year, total of a query): shares per basis
  (`parts`), `basis` the weakest. If a reading lies at both edges, distributing
  evens out: the distributed share is then measured. Shares below 0.5 % are dropped,
  *(v3.13.0)* except the weakest basis: it stays with 0.01.
- **Contract:** prices and advance payment `entered`, after the end of the price
  guarantee or for a contract that continues without an entry `assumed`; a price
  that only starts after that is entered (`entered`). Balance
  to date from its parts (energy costs up to the last reading with the basis of
  their months, estimated ones after it; standing charge and advance payments
  entered, *(v3.13.0)* `assumed` on days with an assumed price; `bonus_to_date` by
  the day of the credit), balance at the last
  reading with the basis of its months, expected balance and suggested advance
  payment `estimated` with `range` and `uncertain`. *(v3.13.0)* **The basis follows
  the weakest input:** an amount from assumed prices (continued without an entry,
  after the price guarantee) is never `measured` or `entered`, not as a balance,
  annual cost, billing year or total over meters either (up to v3.12 such a balance
  was called measured). An entered price does not weaken a balance. Every balance
  carries `sign: positive_is_back_payment` (feed-in: `positive_is_payout`).
- **Deadline:** `notice_source` says where it comes from: `entered` from the end
  and notice period of the entry, `assumed` by law: in basic supply
  (`notice_basis: basic_supply`, *v3.14.0* always, also with an entered notice
  period and before the end) and for district heating without an entered notice
  period (`renewal_term {until, cancel_by, basis: assumed}`, where a different
  contract takes precedence).
- **Check bill:** the bill `entered`, the own quantity as good as the readings at
  its edges (`reading` measured, `interpolated` distributed, `reading_estimated`
  or no reading estimated), costs the weaker of quantity and price (*v3.13.0:*
  price, standing charge and advance payments `assumed` when a month of the period
  uses an assumed price).
- **Scenario:** everything `estimated`; today’s advance payment as on the contract
  (*v3.13.0:* `assumed` when continued without an entry or after the price
  guarantee), amounts of the measured PV year `entered` (measured quantity times
  entered price; up to v3.12 `measured`).
- Only counts and calendar gaps go without a basis (`count`, `days`,
  `days_since_reading`, `months_left`, `gap_days`, `bills_recorded`, years).

`get_insights` also names `rights_check {enabled, bills_recorded}`: no rights
notes do not mean “all clear”, without a recorded bill the bill checks do not run
at all. Rows of the billing year carry `advance_vs_cost {factor, basis,
contract_id}` if the advance payments were at least twice the costs.

#### Changing data: proposal and apply *(v3.12.0)*

An AI never changes anything directly. With an `mcp_write` key it creates a
proposal (`propose_reading`, `propose_document`); that writes nothing in the
household and returns `{proposal_id, expires_at, summary, …}`. The server
builds the summary from structured data (utility, figures, days), never from
names, notes or document text; meter name and note stand beside it as foreign
text (`untrusted`). It is applied with
`apply_proposal {proposal_id, summary}`:

<!-- doc-claim: mcp-proposal-limits -->
- **bound** to the key that created the proposal (another key gets
  `errors.mcp.proposal.notFound`),
- valid for **24 hours** (default, confirmation in the app, below) or **15 minutes**
  (switch off, `errors.mcp.proposal.expired`), at most **50**
  open per key (`errors.mcp.proposal.limit`),
- **once only**: a second call returns the same result with
  `repeated: true` and writes nothing,
- only with the **summary word for word** (whitespace does not count,
  otherwise `errors.mcp.proposal.summaryMismatch`),
- the definition asks the client in `_meta` to check back before every call
  (`requiresUserInteraction: true`); whether programs honour it has not been checked,
  and the server cannot check it.

**Confirmation in the app (`mcp_apply_in_app`, on by default).** `apply_proposal` writes
nothing and answers as a normal result, not an error: `{proposal_id, kind, status:
"awaiting_confirmation", repeated: false, summary, expires_at, confirm_in: "app", message}`.
`message` tells the person where to confirm. The proposal is then valid for **24 hours**
(`errors.mcp.proposal.expiredHours`). Once applied in the app, a further call returns
`status: "applied"` and its result with `repeated: true`; if rejected or expired, the errors
above. With the switch off `apply_proposal` writes (`status: "applied"`), and even a proposal
with a longer validity only goes through MCP for 15 minutes. `propose_*` states in
`confirm_in` (`app`, `client`) who confirms, with `app` also `message`.

Applying takes the write lock first, then reads again and writes through the
same services as the interface. A reading carries `source: "mcp"` and
`client_ref` = the proposal’s ID, literally (`mp_…`; *v3.13.0*, up to v3.12 with a
hyphen instead of the underscore); the history gets an entry
(`subject.kind: "reading"` or `"inbox"`) with `by: {type: "key", name, via:
"mcp"}`, when confirmed in the app also `confirmed_by`, and `changes` with the confirmed
sentence. If a question arises on applying that the sentence does not state, nothing is
written (`errors.mcp.proposal.stale`). *(v3.13.0)* `POST /api/activity/{id}/undo` undoes
such entries like others: the data go back to the state before the change, as long as it is
the latest one (otherwise `409` `errors.activity.undoChanged`); up to v3.12 `409`
`errors.activity.undoNotPossible`, which stays for older entries without a way back.
`cancel_proposal` discards an open proposal.

Readings through the AI are stricter than the form: no day in the future, no
second reading on the same day (`errors.mcp.reading.sameDay`), no moving the
first device back (`errors.reading.noDevice`). The questions of the entry form
(lower than the previous reading, unusual jump, decimal point forgotten, higher than the
next reading) are in `checks.issues` and at the end of the summary; they do not block. A
reading above 9,999,999,999 is an input error. `read_document` refuses a document that a
person has corrected or that was applied (`errors.mcp.document.alreadyChecked`), and otherwise
writes a history entry.

**Documents** only arrive through the inbox (interface, shortcut, folder,
e-mail or `curl` with the `mcp_write` key to `POST /api/inbox`); no tool
accepts a PDF. `read_document` lets the AI read a document itself: type, text
per page (at most **40 pages** and **200,000 characters**) and fields with
value, verbatim quote and page. The server checks every quote against that
text as when reading in the app and stores the reading with
`extraction.provider: "mcp_client"`; no provider is asked, nothing goes to the
cloud. Without a selection, `propose_document` takes the inbox’s pre-selected
proposals; it refuses a proposal with a review mark
(`errors.mcp.document.needsReview`), which the person checks in the app.
Identifiers from documents (customer, contract, invoice and meter number,
market location, file reference) only come out of `get_document` with
`mcp_share_identifiers`, the original PDF only with `mcp_share_documents`
(resource `energietracker://dokument/{id}.pdf`, up to 5 MB). *(v3.13.0)* Entries
of a list the person has decided in the app show up in `get_document` with
`confirmed: true` or `origin: "corrected"` (the corrected value); discarded ones are
left out. A proposal from a confirmed or corrected entry no longer carries a check
mark and can be chosen through `propose_document`. The note of `propose_reading`
has at most 200 characters ([maximum lengths](datenmodell.md#maximum-lengths-for-free-text-v3130)).
*(v3.15.0)* If the “bill” proposal carries partial quantities (`quantity_parts`), the
summary names each of them (“partial quantity {from} to {to}: {quantity} × {price} = {amount}”),
because they decide what “Check a bill” calculates with; there is no proposal kind of their own.
For water the section comes first (“drinking water partial quantity {from} to {to}: 45 m³ × 200 ct/m³ = {amount}”).

*(v3.15.0)* <!-- doc-claim: mcp-workshop-proposal (McpWorkshopProposalDocsTest) -->
**Proposal for the workshop** (`propose_workshop_scenario`): the AI sends a selection in the
form of the page: `saving` (levers from stage 2 as with `get_workshop_stages`, plus `contract`
for the cheapest offer from “Check a switch”; not given means 0 or off; only `p14a`, “Register under
§ 14a”, is on when not given, as on the page, and the summary then names it if a device for it is in the house), `choice` (like
`proposals[].choice`), `budget_eur`, `money` (`mode`, `own_eur` only with `mix`,
`loan_years`) and `reason`, one sentence on why (foreign text under `untrusted.reason`).
Limits and steps are those of the page’s sliders (one source:
`public/js/lib/werkstatt-limits.js`); anything off them is rejected
(`errors.mcp.workshop.step`, `errors.mcp.workshop.combination`), as is a selection without levers and
technology (`errors.mcp.workshop.nothing`), a subsidy with a code of its own (`errors.mcp.workshop.subsidy`). The AI does not propose costs, prices, interest or
weather. The server calculates the selection once with the body the page sends after
“Take over” and returns `figures` (`today_month`, `month`, `purchase`, `rate_month`,
`paid_after_months`, all `estimated`), `missing`, `summary` and `message`. The proposal
is always valid for **24 hours** and is **always confirmed in the app**, in the workshop,
even with `mcp_apply_in_app` switched off: `apply_proposal` always answers
`status: "awaiting_confirmation"` for it. `GET /api/mcp/proposals` lists it with
`kind: "workshop"` and `workshop {selection, figures, as_of}`. Taking it over in the app only
sets the workshop’s inputs; the data does not change apart from an entry in the history
(`subject.kind: "workshop"`, action `updated`, without a way back). <!-- /doc-claim -->

*(v3.15.0)* **Inbox hidden** (`inbox_hidden`, [Settings](einstellungen.md#hiding-the-inbox-v3150)):
`list_documents`, `get_document`, `get_document_schema`, `read_document` and
`propose_document` stay in the tool list and answer without an error with
`{"hidden": true, "message": "…"}` (a sentence in the language of the
request); `list_documents` also with `"documents": []`. Nothing is read or
written. The resource `energietracker://dokument/{id}.pdf` returns the same
sentence as text. The output schemas name both forms (`oneOf` over
`required`). `/api/inbox` itself stays unchanged.

### `/api/session`, `/api/session/password`, `/api/auth/keys` *(v2.6.0)*

```jsonc
// GET /api/session
{ "mode": "off", "authenticated": true, "mode_fixed": false,
  "password_fixed": false, "has_password": false,
  "named_login": false, "user": null, "role": "admin" }   // the last three since v3.2.0

// POST /api/session/password   (switch on: password only; change: + current)
{ "password": "at-least-8-characters", "current": "previous" }
// → { "mode": "password" } + session cookie; a new password ends all other sessions

// POST /api/auth/keys
{ "name": "backup script", "scope": "read" }
// → 201 { "id": "k_…", "key": "etk_…", "hint": "…" }   plaintext only here
```

- `mode`: `off` · `password` · `proxy`. `mode_fixed`/`password_fixed`: fixed by
  `ET_AUTH` or `ET_ADMIN_PASSWORD_HASH` — the changing routes then answer `409`.
- Failed attempts: after five within 15 minutes sign-in is locked for
  5 minutes (`429`). This also applies to `current` when changing or switching
  off. Since v3.4.0 per device (client address, behind a proxy from
  `ET_TRUSTED_PROXIES` the one from `X-Forwarded-For`); ten failures for one
  name lock that name, a hundred in total lock everyone. An unknown name takes
  as long as a known one.
- *(v3.4.0)* `POST /api/session/logout-everywhere` — no body; raises the
  session epoch of the signed-in person, all their sessions end (including the
  one of this request, the cookie is deleted). Response
  `{authenticated: false, logged_out_everywhere: true}`; without a signed-in
  person (open operation, API key) `400` `errors.users.noUser`.
- *(v3.4.0)* Sliding session: a valid session older than one day gets a new
  cookie with the full duration (30 days) on the next request. A cookie nobody
  uses expires 30 days after its last use.
- `GET /api/auth/keys` returns `id`, `name`, `scope`, `created_at`,
  `last_used_at` — never the key or its hash.
- *(v3.2.0)* `/api/session/password`, `/api/auth/keys` and `/api/auth/token`
  are reached by admins only. `POST /api/session/password` sets the
  installation password (that of the first admin `u_admin`); `current` is the
  password of the signed-in person. Every person changes their own password via
  `POST /api/session/me/password`.
- *(v3.15.1, #157)* If `POST /api/session/password` switches sign-in on (`mode` was `off`, or
  `proxy` without `ET_AUTH`) and there are people but no `u_admin`, the route creates it again
  with the role `admin`; the cookie is for that person. If a person with the role `admin` and
  a password of their own already has the name “admin”, the new password is theirs. If a
  member has that name, `u_admin` is called “admin 2”. While sign-in is on, the route creates
  nobody.

### People in the household *(v3.2.0)*

With sign-in switched on, every person in the household can have an account of
their own: their own sign-in, their own experience level and language. Everyone
shares the household’s data. People are stored in `data/auth.json`, not in the
backup, without a schema step
([Data model](datenmodell.md#people-in-authjson-v320)); since v3.6.0 also in
the [register of people](#register-of-people-v360), which is part of the
backup. Guide:
[Users in the household](../anleitungen/benutzer.md).

| Role | `role` | may |
|---|---|---|
| Admin | `admin` | everything |
| Member | `member` | record and see everything; change their own level, language and password |

**Admins only** — a member gets `403` `errors.auth.adminOnly`:

- `/api/users…`, `/api/auth/keys…`, `/api/auth/token` and
  `/api/session/password` — every method, `GET` included;
- `POST /api/backup/import`, `POST /api/backup/snapshots/{name}/restore` and
  `POST /api/demo/import` — all three replace the data;
- *(v3.4.0)* `DELETE /api/backup/snapshots/{name}` — among them are the
  safety copies before an import, the way back;
- `PATCH /api/settings` with `frame_ancestors`, `ocr_endpoint`,
  `evcc_endpoint` or (since v3.4.0) `allowed_hosts` in the body, when the
  value changes — settings that make the app talk to other addresses, let it
  be embedded or block names; since v3.4.0 also `activity_keep_months`, which
  shortens the history. Without these keys, members may change settings too;
- *(v3.4.0)* `DELETE /api/activity` — clearing the history
  ([Done with history](#done-with-history-v340));
- *(v3.12.0)* `GET /api/mcp/journal`, `GET /api/mcp/proposals`, `GET /api/mcp/status` and
  `DELETE /api/mcp/proposals/{id}`, and
  `PATCH /api/settings` with `mcp_enabled`,
  `mcp_share_identifiers` or `mcp_share_documents` when the value changes.

The role applies to signed-in people. Without sign-in and with an API key there
is no person; a request may then do what it could before (a `read` key still
only reads).

**Transition from v3.1.** Up to v3.1 there was one password. It now belongs to
the first admin: identifier `u_admin`, name `admin`. As long as nobody adds a
person, it only appears in the list (`GET /api/users`); with the first change
it is written into `auth.json`. It still signs in **without a name**, with the
installation password or `ET_ADMIN_PASSWORD_HASH`. Sessions from v3.1 stay
valid for it. If `u_admin` is deleted, the installation password goes, and with
it sign-in without a name, until sign-in is switched off and on again *(v3.15.1)*.

**Proxy.** In mode `proxy` the app recognises the person by the reported name
([Sign-in](#sign-in-v260-opt-in)) and creates them on the first visit
(`source: "proxy"`, name cut to 40 characters): as an admin while there is no
admin from the proxy, otherwise as a member. They have no password in the app.

**Person.** Every response with a person has these fields, never a password
hash:

```json
{ "id": "u_3f9a1c2e", "name": "Alex", "role": "member", "source": "password",
  "prefs": { "ui_level": "beginner", "language": "en" },
  "created_at": "2026-10-09T18:20:11+02:00" }
```

| Field | Meaning |
|---|---|
| `id` | `u_` and eight hex digits; the first admin `u_admin` |
| `name` | 1–40 characters without control characters, repeated white space becomes one; unique regardless of upper and lower case |
| `role` | `admin` or `member` |
| `source` | `password` (sign-in in the app) or `proxy` (from the upstream service) |
| `prefs` | own settings, only those set: `ui_level` (`beginner`, `advanced`, `expert`) and `language`. Without an own level the installation’s applies, without an own language that of the device or the installation |
| `created_at` | created (ISO 8601) |
| `no` | *(v3.6.0, only `GET`/`POST /api/users`)* running number from the [register of people](#register-of-people-v360) |

**`GET /api/session`** additionally reports since v3.2.0:

```jsonc
{ "mode": "password", "authenticated": true, "mode_fixed": false,
  "password_fixed": false, "has_password": true,
  "named_login": true,
  "user": { "id": "u_3f9a1c2e", "name": "Alex", "role": "member", "source": "password",
            "prefs": { "ui_level": "beginner" }, "created_at": "…" },
  "role": "member" }
```

- `named_login`: mode `password`, and there is at least one added person with a
  password other than `u_admin` — sign-in then asks for the name.
- `user`: the person of this session; `null` without sign-in, with an API key
  and when not signed in.
- `role`: `admin` or `member`; `null` when not signed in, `admin` without a
  person.

**`POST /api/session`** — `{name?, password}`. Without a name (empty or
missing) the first admin with the installation password applies. The name
counts regardless of upper and lower case and only for people with
`source: "password"`. An unknown name and a wrong password answer the same:
`401` `errors.auth.wrongPassword`. The lock after five failures (`429`) applies
per device, not per person; ten failures for one name lock that name, a hundred
in total lock everyone (see above, `429`). Outside mode `password` → `400`
`errors.auth.notPasswordMode`.

| Route | Body | Response | Errors |
|---|---|---|---|
| `PATCH /api/session/me` | `{ui_level?, language?, ui_tech?}`; `null` or `""` removes your own value; *(v3.15.0)* `ui_tech` a boolean (“Show technology and connections”) | your own person | `400` `errors.users.noUser` (no person signed in: without sign-in or with an API key); `400` `errors.settings.valueInvalid` (unknown level or language, `ui_tech` not a boolean) |
| `POST /api/session/me/password` | `{current, password}` | `{changed: true}` and a new session cookie | `400` `errors.users.noUser`; `400` `errors.users.proxyNoPassword` (person from the proxy); `401` `errors.auth.wrongPassword` or `429` `errors.auth.locked` (previous password); `400` `errors.auth.passwordTooShort` (fewer than 8 characters); `409` `errors.auth.passwordFixed` (`u_admin` with `ET_ADMIN_PASSWORD_HASH`) |
| `GET /api/users` | — | list of people, including `u_admin` while it exists | — |
| `POST /api/users` | `{name, password, role?}`; `role` default `member` | `201` with the person (`source: "password"`) | `400` `errors.users.nameInvalid`, `errors.users.roleInvalid`, `errors.auth.passwordTooShort`; `409` `errors.users.nameTaken` |
| `PATCH /api/users/{id}` | `{name?, role?, password?}`, each field on its own; the password without the previous one (“Reset password”) | the changed person | `404` `errors.users.notFound`; `400` as when adding; `409` `errors.users.nameTaken`, `errors.users.lastAdmin` (the last admin would become a member), `errors.auth.passwordFixed` |
| `GET /api/users/{id}/handover` | — *(v3.6.0)* | `{person, to, open, done}` ([Register of people](#register-of-people-v360)); *(v3.7.0)* plus `meters`, `contracts` | `404` `errors.users.notFound` |
| `DELETE /api/users/{id}` | — ; *(v3.4.0)* `?anonymize_activity=1` replaces the name in the history with “former member” | `{deleted: true, activity_anonymized}`; *(v3.6.0)* plus `handed_over`, `handed_over_to`, `kept`; *(v3.7.0)* `records_handed_over`, `records_kept` | `400` `errors.users.notSelf` (your own person); `404` `errors.users.notFound`; `409` `errors.users.lastAdmin`, `errors.auth.passwordFixed` (`u_admin` with `ET_ADMIN_PASSWORD_HASH`) |

A deleted person is signed out at once: their session cookie no longer counts.
A new password — changed by the person or reset by an admin — signs that person
out on every device; whoever changes their own gets a new cookie for the
current device right away. The other people stay signed in.

### Snapshots and import *(v2.6.0)*

`GET /api/backup/snapshots` lists `data/backups/` (newest first):

```json
[ { "name": "pre-restore-2026-09-25_000438.json", "size": 215512,
    "created_at": "2026-09-25T00:04:38+02:00", "reason": "restore" } ]
```

`reason` ∈ `manual` (own snapshot, `backup_…`), `restore` (before import/restore),
`migration`, `demo`, `v09`, `inbox` (before “take over household from documents”),
since v3.12.0 `concept` (before the metering concept, `concept_…`), since v3.14.0 `import` (before
the move from another app, `pre-import-…`), `reset` (before “start over”, `pre-reset-…`), `delete` (before “delete a meter with its data”, `pre-delete-…`), since v3.15.0 `own_house` (your own household before a sample household, after things went on empty, `own-house-…`) and `auto` (any other prefix). **Retention:** of your own the last ten; automatic
ones 30 days, keeping at least the three newest per occasion. *(v3.15.0)* `own_house` stays until someone deletes the
snapshot: “leave the sample household → empty” and “start over → completely empty” in the sample rename the marker’s
`pre-demo-…` snapshot when your own household lay underneath (up to v3.14 it aged afterwards like any other).
**Since v3.12.0 no
automatic snapshot pushes out one of your own:** up to v3.11 the snapshots before the
metering concept counted as your own, and after ten runs of the assistant a backup you
made yourself was deleted. If several are made in the same second, the running number
in the name decides (`…-12` is newer than `…-9`).

Since v2.6.0 `POST /api/backup/import` **checks everything first**: every pot
must be a list of objects with mandatory fields and valid dates. A faulty
backup changes nothing and answers `400` with `detail.problems` (at most 50):

```json
{ "success": false, "code": "errors.backup.invalid",
  "error": "The backup is incomplete or damaged (problems: 3). Nothing was restored.",
  "detail": { "problems": [ { "pot": "gas/meters", "index": 0, "problem": "missing:devices" } ] } }
```

<!-- doc-claim: backup-problems -->
`problem` is a kind, often with the place after the colon. **The complete list** *(v3.13.0)*:

- **Shape:** `not_an_object`, `not_a_list`, `unknown_utility`, `missing:<field>`, `entry:<date>` (temperatures),
  `devices` (device list), `unsafe_id:<field>` (identifier with forbidden characters), `duplicate_id` (the same
  identifier twice in one pot, v3.13.0).
- **Values by the same rules as the write paths** (Support\FieldRules): `date:<field>` (not a calendar day),
  `date_range:<field>` (outside 1900 to 2100), `counter` or `counter:<field>` (meter reading not a number from 0 to
  10¹²), `number:<field>` (number outside its limits, such as tank size, tank stock, price per reading, amount of a
  delivery), `amount` or `amount:<list>` (amount in a price or advance list), `bool:<field>` (neither yes nor no),
  `text:<field>` (a list or an object instead of text, v3.13.0), `list:<field>`, `object:<field>`,
  `time:<field>` (not a time of day HH:MM, such as the time of a reading, v3.15.0), `value:<day>.<field>` (temperature), `too_long:<field>` (free text above its limit, v3.13.0, up to v3.13 with `field`
  and `max`), `personal:<field>` (letter detail not text), `setting:<key>` (a setting `PATCH /api/settings` rejects),
  `recurrence` (rhythm of a reminder). Since v3.14.0 references into nothing and every value the stock reports as well
  are no longer a problem (see below, “Entries without their target” and “Values from older versions”).
- **History, people, inbox:** `action`, `subject`, `note` (history note that is not text, v3.15.0), `id`, `status`,
  `assignee_id`, `assignee_former`.
- **Receipts** *(v3.1.0)*: `id` and `mime` (index entry in the pot `attachments`), `unknown:<id>`, `sha256:<id>` and
  `mime:<id>` (file in the pot `attachment_files`, see below), `size:<id>` (file larger than the app accepts for a
  receipt: photo 3 MB, PDF 10 MB, v3.15.0), `invalid:<id>` (quarter-hour series).

*(v3.13.0)* What the import accepts it writes the way the write paths store it: a truth value `"false"` as `false`,
a number `"12,5"` as `12.5`. A backup from the app does not change.

*(v3.14.0)* **Temperatures and settings, too,** are read by the import like the write paths read them: “12,5” and
“12.5” become the number 12.5, on a setting the number that `PATCH /api/settings` would store. Up to v3.13 it rejected
“12,5” as a temperature, wrote “12.5” as text and took settings as they were (for example “182,5” m² as text). For
temperatures it reports one finding per day, no longer only the first, also after an unusable irradiation (up to v3.13
the check ended there). **It accepts a tank capacity of 0**, so no own
older backup is rejected; the diagnostics name it as a notice (see “Values from an older version” under /api/health).
<!-- /doc-claim -->

<!-- doc-claim: backup-unlinked -->
*(v3.14.0)* **Entries without their target: “What the app exports, it restores.”** If an entry refers to a meter,
parent meter or group that does not exist after the import (a reading, delivery, period, bill or contract on such a
meter or group, a meter with such a parent meter or in such a group, a delivery without any tank), the import restores
it **as saved**: nothing deleted, nothing changed. The report, also that of the dry run, counts such entries under
`unlinked` per utility and pot (without such entries `{}`); the app's preview names them as a notice. Afterwards the
stock reports them as before (`data_issues`, kind `reference`, effect `notice`). Up to v3.13 the import rejected them as
`reference:<field>`, including the own backup of a stock with such entries from an older version, every snapshot of it
and so “Leave the sample household → Back to before”.

**Values from older versions:** Likewise the import restores values that the write paths reject today and that the
stock reports (a reading in the year 0150, a truth value “maybe”, a note as an object, an amount of −7.5, a due day of
40, a temperature “warm” …) **as saved**. The report counts the affected entries under `outdated` per pot
(`strom/readings`, `settings`, `temperatures` …; without such entries `{}`), the preview names them as a notice, and
afterwards the stock reports them with their effect (`data_issues`). Still rejected are errors of form (a pot that is
not a list, an entry that is not an object, a missing mandatory part `missing:<field>`, a duplicate identifier
`duplicate_id`, an identifier with forbidden characters), the receipts and values the stock does not check (for example
the rhythm of a reminder or the amount of a payout). Up to v3.13 the import rejected every one of these values, even in
its own backup. The directory of people is reconciled as before: a name that is too long arrives shortened.

```json
{ "success": true, "data": { "utilities": { "heizoel": { "meters": 1, "deliveries": 4 } }, "problems": [],
  "unlinked": { "heizoel": { "deliveries": 3 } }, "outdated": { "heizoel/deliveries": 1 }, "dry_run": true } }
```
<!-- /doc-claim -->

With `?dry_run=1` the import stops
after the check and returns the report (counts per pot, `untouched` = pots not
contained in the backup and therefore unchanged, since v3.14.0 `unlinked` and `outdated`). Further changes: the envelope
of `GET /api/backup/export` (`{success, data}`) is unwrapped; if a file fails
mid-write, the files already written are rolled back;
`recommendations_dismissed` is part of the backup since v2.6.0.

**Receipts in the backup *(v3.1.0)*.** The format stays `3.0`. New are the pot
`attachments` (the index) and the key `attachment_files` with the content of
every file, base64-encoded: `{"att_…": "<base64>"}`. Older versions skip the
unknown key.

- `GET /api/backup/export?attachments=0` leaves out the files, the index
  stays. Meant for a quick backup of the figures: whoever restores such a
  backup has references to photos without a file (`404` when fetching).
- Export and snapshot are streamed file by file; the export keeps the envelope
  `{success, data}`. *(v3.15.0)* `GET /api/backup/export?download=1` returns the same backup without the envelope as a
  file to save (`Content-Disposition: attachment`); this is how the interface downloads it.
- *(v3.15.0)* **Restoring file by file:** uploads and stored backups are read as a stream. The pots go through
  `json_decode` as before; each receipt is only measured while reading (checksum, size, first bytes) and read again from
  its place in the file, checked and written only after the snapshot and the marker. Memory no longer grows with the
  receipts; pots and quarter-hour series are read at once as before. `POST /api/backup/import` accepts up to **1 GB** (all other large routes 256 MB); above `post_max_size` the
  app answers `413` with `errors.backup.uploadTooLarge` (size, limit, the way via the file on the server). Broken JSON
  stays `400` `errors.http.bodyInvalid`, also without a JSON content type.
- The import checks every file **before the first write**: it needs an index
  entry (`unknown:<id>`), its SHA-256 checksum must match (`sha256:<id>`) and
  its content must fit the type in the index (`mime:<id>`). The receipts are
  written first, then the index; an existing file with the same ID stays
  untouched, *(v3.15.1)* if its content is right: restoring replaces a damaged
  file. The report counts the files under `attachment_files`.
- Snapshots contain the receipts too — so `data/backups/` grows with every
  photo, once per snapshot. A backup with receipts is larger than the files
  themselves (base64: about a third more); upload limits for restoring:
  [Web server](../betrieb/webserver.md).

<a id="damaged-receipts"></a>
**Damaged receipts *(v3.15.1, GitHub #142)*.** What the app exports, it restores, even if the file of a receipt is damaged
on disk (an interrupted write, a fault of the storage medium). Every backup first checks the files against the checksum in
the index. A damaged or unreadable receipt is left out together with its entry, everything else is complete. Up to v3.15.0
it was written into the file, and the import rejected the whole backup with `sha256:<id>`; it still rejects a backup made
that way.

- **It is named** under `attachments_damaged` as a list `{id, name}`: in the answer of `POST /api/backup/snapshot`, in the
  report of a restore and of the sample household (it is then missing from the backup made before) and in the backup
  itself. The key only exists if something is missing; the import skips it.
- **Afterwards** `/api/health` (`checks.attachments`) and “To do” (`attachment_damaged`) name it until it is deleted or a
  good backup brings it back.
- **If the file is missing altogether**, for example after restoring a backup made with `?attachments=0`, that is no
  damage: the entry goes into the backup as before.
- **Changes while the backup is written** (a receipt is deleted, the first quarter hour of a series arrives) no longer make
  the file unusable: receipts and series follow the index that is in the backup. A damaged series is left out too;
  `/api/health` reports the damage under `files`.

**Charging sessions in the backup *(v3.2.0)*.** New pot `ev_sessions` (the
format stays `3.0`); every entry needs `id`, `meter_id`, `date` and
`charged_kwh`, and `date` must be a calendar date. An older backup without the
pot leaves the stored charging sessions unchanged (`untouched`). People and
passwords (`auth.json`) are still not part of the backup.

**History in the backup *(v3.4.0)*.** New pot `activity` (the format stays
`3.0`); every entry needs `id`, `action` (`done`, `auto_done`, `dismissed`),
`subject` with `kind` and `occurrence`, and `done_on` as a calendar date. The
names of people are in it as a snapshot. An older backup without the pot
leaves the history unchanged (`untouched`).

**Quarter-hour series in the backup *(v3.3.0)*.** The format stays `3.0`. New
are the pot `intervals` (the index `intervals.json` including `samples`) and the
key `interval_files` with every series of the index:
`{"<id>": {id, kind, year, step, start, values}}`. It is always in the backup,
also with `?attachments=0` and in every snapshot — a series is data, not a
receipt, and takes up to about 250 KB per year as a file.

- On restore every series needs a valid ID, an entry in the backup’s index and
  a list `values`; otherwise the check reports `invalid:<id>` (pot
  `interval_files`, not an object: `not_an_object`), and nothing is restored.
  The report counts the series under `interval_files`.
- If the backup brings the pot `intervals`, series without an entry in the new
  index are deleted afterwards — after switching households no series of the
  previous one lie around. Without the pot the existing series stay unchanged
  (`untouched`).

#### Back in service after a restore *(v3.14.0)*

A backup deliberately leaves out what stays on the device: accounts,
passwords, sessions and API keys (`auth.json`), the key for reading in the
cloud and the secret of the notifications. On the same installation they stay
when you restore; on a new one they are missing. That is why a successful
restore (`POST /api/backup/import` without `dry_run`,
`POST /api/backup/snapshots/{name}/restore`) sets the marker `restore_followup`
in the settings:

```json
{ "at": "2026-11-29T10:15:00+01:00", "source": "file", "done": [] }
```

`source` is `file` or `snapshot`; `done` names the items someone ticked off by
hand (`access`, `haToken`, `aiKey`, `connections`). A sample household, leaving
it, the dry run and a rejected backup set no marker; a marker inside the backup
itself is replaced. `GET /api/settings` shows it (otherwise `null`),
`PATCH /api/settings` does not change it (`ignored_keys`). While it is set, the
list “Getting started” shows the group “Back in service” before the basics.
`POST /api/backup/followup {"done": "<item>"}` ticks off an item by hand
(without a marker: `null`, nothing changed; an unknown item: `400`
`errors.settings.valueInvalid`), `DELETE /api/backup/followup` removes the
marker; both admins only, answer `{"restore_followup": …}`.

### Example households *(v3.2.0)*

Next to the previous demo household with every utility (now the “showcase”,
`showcase`) there are five example households, one for each persona of the
setup assistant ([Setup](../einstieg/einrichtung.md)). Class C.

`GET /api/demo/status`:

```json
{ "available": true, "is_empty": true,
  "personas": ["mieterin", "etw-fernwaerme", "eigenheim-klassisch", "eigenheim-modern", "wohnung-balkonkraftwerk", "showcase"],
  "household": null }
```

- `available`: the showcase is included.
- `is_empty`: nothing in the household yet. *(v3.14.0)* Every pot of the
  backup counts (`BackupService::TOP_POTS`, `UTILITY_POTS`), including meters,
  groups, bills, people, reminders, receipts and the inbox; settings,
  temperatures, market prices (per month and per quarter hour) and people with
  an account are not data. Up to v3.13 only readings, deliveries, periods and
  contracts counted (since v3.2.0, because every new installation had default
  meters); a household with only meters, bills or people counted as empty.
- `personas`: the example households whose file is present; `showcase` is
  always in it.
- `household` *(v3.14.0)*: the loaded example household `{persona, loaded_at, snapshot, before, climate_normal, snapshot_available, held, backup, own_house}`, otherwise `null` (marker, see below; `climate_normal` since v3.15.0).
  `backup`: the snapshot of the way back as in `GET /api/backup/snapshots` (`{name, size, created_at, reason}`), `null`
  if it is missing; `own_house`: your own home with data lies under the example and the way back exists (then the
  “Leave” dialog names it for `to: empty`).

`POST /api/demo/import` — body `{force?, persona?}`, admins only:

| `persona` | Household |
|---|---|
| `mieterin` | rented flat: electricity, heat from the monthly consumption information, hot and cold water, tenancy with service charge statements |
| `etw-fernwaerme` | owner-occupied flat with district heating (own supply contract) and electricity |
| `eigenheim-klassisch` | detached house with gas, electricity and water including a garden meter |
| `eigenheim-modern` | heat pump, PV with battery, wallbox with charging sessions from evcc |
| `wohnung-balkonkraftwerk` | *(v3.15.0)* rented flat with electricity and plug-in solar without a feed-in meter (generation as daily readings from Home Assistant, purchase price) |
| `showcase` or empty | the showcase with every utility |

- An unknown persona → `400` `errors.demo.personaUnknown`; if there is data
  already and `force: true` is missing → `400` `errors.demo.dataExists`.
- An example household replaces the **whole** household: every pot of every
  utility, also those it does not use. The app takes a snapshot of the current
  state first (`pre-demo-`; back with `POST /api/demo/leave`). The experience level (`ui_level`) stays; `setup_pending` becomes
  `false`, `setup_persona` the loaded persona.
- Response: the report of the backup import, plus `demo_import: true` and
  `persona`; *(v3.14.0)* `snapshot`: the way back (see below); *(v3.15.0)* `backup`: the backup of this import as in
  `GET /api/backup/snapshots` (`{name, size, created_at, reason}`, otherwise `null`); the message after loading names
  it by occasion and time instead of the file name. Since v3.14.0
  the snapshot before loading is named `pre-demo-…` (reason `demo`, its own
  retention), up to v3.13 `pre-restore-…`.

**Marker and leaving** *(v3.14.0)*. A loaded example household is marked:
`demo_household` `{persona, loaded_at, snapshot, before, climate_normal}` in the settings,
read-only in `GET /api/settings` (otherwise `null`; `PATCH` does not change it,
`ignored_keys`) and as `household` in `GET /api/demo/status` (plus
`snapshot_available`). `snapshot` is the state **before the first** example
household: switching to another example keeps it, and so does *(v3.14.0)*
`before` `{state, data}`: the state of the home before (`new`, `setup`,
`ready`, `restored`; `demo` if the way back is itself an example) and whether it
held data; a marker without this has `null`.
*(v3.15.0, #112)* `climate_normal`: whether a climate normal was there before the first example (`true`, `false`;
`null` for a marker from before v3.15.0). The normal is not a pot of the backup; your own stays unchanged in
`climate_normal_before_demo.json` until you leave (not a pot either), together with the interim state of the weather
sync (`weather_sync.json`). While the marker is set,
retention does not remove this snapshot. Editing the example household leaves
the marker in place. The AI reads it in `get_overview` (`demo_household`,
only when loaded).

`POST /api/demo/leave` — body `{to}`, admins only:

| `to` | Effect |
|---|---|
| `before` | restores the remembered snapshot (like `POST /api/backup/snapshots/{name}/restore`, with a snapshot `pre-restore-…` of the example first). Language, country, currency, time zone, unit of the calorific value and experience level stay as they are now. If the snapshot is missing (deleted by hand, backup from another installation): `409` `errors.demo.snapshotMissing` with `detail.alternative: "empty"`, nothing changed |
| `empty` | like `POST /api/household/reset` with `mode: empty` (snapshot `pre-reset-…`), without a confirmation word: the marker shows that only an example is emptied. *(v3.14.0)* Your own connections (AI, evcc, notifications, text recognition and the other settings “Completely empty” keeps) come from the state before, not from the sample |

Without a marker `POST /api/demo/leave` answers `409` `errors.demo.notLoaded`
(otherwise `empty` would be a “start over” without confirmation); another
target is `400` `errors.demo.leaveTargetInvalid`. Afterwards the marker is
gone: the state before the first example carries none (if it was an example
itself, it carries that example’s marker). *(v3.15.0, #112)* Both ways bring back the climate normal from before the
first example (if there was none, the example’s goes); “Back to before” also brings back the interim state of the
weather sync (or none) and thus restores the data folder file by file. *(v3.15.0, #112)* If, without a marker, exactly
the samples’ normal lies in the data folder and applies at the configured location (for example after leaving before
v3.15), “To do” shows the hint `climate_normal_sample` (check the location). A
marker without `climate_normal` leaves the normal as it is. Response:

```json
{ "left": true, "to": "before", "restored": "pre-demo-2026-11-28_101500.json", "snapshot": "pre-restore-2026-11-28_103000.json",
  "held": { "total": 3, "applied": 3, "failed": 0 },
  "backup": { "name": "pre-restore-2026-11-28_103000.json", "size": 48211, "created_at": "2026-11-28T10:30:00+01:00", "reason": "restore" } }
```

*(v3.14.0)* `backup`: the backup the message afterwards points to, as in `GET /api/backup/snapshots`. For
`to: before` the snapshot of the example; for `to: empty` with your own home under the example the way back it lies in
(`own_house: true`), otherwise the snapshot `pre-reset-…`.

**Readings from Home Assistant in the sample household** *(v3.14.0)*. While
the marker is set, `POST /api/ingest` accepts readings and holds them for your
own home (`202`, `status: held`; in a batch `held` per entry and as a count),
checked like any reading except for the meter. A reading without a timestamp
replaces the waiting one of the same meter on the same day (like the ingest
itself); readings with a timestamp all stay. They are kept in the backup pot
`ingest_held` and travel with the sample into every snapshot; switching to
another sample keeps them. `to: before` enters them into your own home after
the restore, through the usual ingest path in batches (`held`: `total`, `applied`,
`failed`; anything that matches no meter is in the snapshot `pre-restore-…`).
`to: empty` treats them like the rest of your own data: the empty home does not
have them, the snapshot `pre-reset-…` keeps them (`applied: 0`). How many are
waiting is shown by `household.held` in `GET /api/demo/status` and
`household_state.held` in `GET /api/settings`; at most 2,000 (about five days
of quarter-hour values of one meter), beyond that `409` `errors.ingest.heldFull`.

### Docs in the app: `GET /api/docs` *(v3.4.0)*

Help reads the documentation from your own server — the same Markdown files as
on GitHub, as of this release — and renders it itself
(`public/js/lib/markdown.js`, view `#/help/doc/<path>`).

`GET /api/docs?path=anleitungen/kalender.md`

```json
{ "path": "anleitungen/kalender.md", "lang": "de", "mirror": "en/anleitungen/kalender.md",
  "root_files": ["CHANGELOG.md", "CONTRIBUTING.de.md", "CONTRIBUTING.md", "CREDITS.md",
                 "LICENSE", "SECURITY.md", "TRADEMARKS.md"],
  "markdown": "# Kalender …" }
```

- `path` is a key of the **allowlist**: pages under `docs/` (English under
  `en/`) without the redirects of old paths, plus a fixed list of files in the
  root directory as `root/<name>` — `CHANGELOG.md` (and `CHANGELOG.en.md` once
  it exists), `CONTRIBUTING.md`, `CONTRIBUTING.de.md`, `SECURITY.md`,
  `CREDITS.md`, `TRADEMARKS.md`, `LICENSE`.
- `lang` is `de`, `en` or `mul` (both languages in one file), `mirror` the same
  page in the other language or `null`. `root_files` names the served files of
  the root directory: links from the docs to them stay in the app, every other
  file of the repository (such as `roadmap.md` or the templates under
  `deploy/`) opens GitHub at the tag of this version.
- Everything else — `..`, `%2e%2e`, absolute paths, `docs/…`, unknown pages —
  returns `404` `errors.docs.notFound`. The path is never joined with a
  directory, symbolic links are not on the list. A redirect (old path since
  v2.14.0) names its target in `detail.moved_to`; the app follows it.
- `GET /api/docs/asset?path=ui/screenshots/dashboard.png&v=<version>` serves
  only PNG under `docs/ui/screenshots/`, with `Content-Type: image/png`, and since
  v3.12.0 the generated SVG under `docs/ui/wegweiser/`, with `image/svg+xml` and a
  `Content-Security-Policy` with `sandbox`; both with
  `X-Content-Type-Options: nosniff`. With the version of this release in `v`,
  `Cache-Control: private, max-age=31536000, immutable` applies, otherwise
  `private, no-cache`.
- Sign-in as for every other route — the docs are not public. The service
  worker keeps pages you have read and their images for offline use.
- Directly under `/docs/…` the docs stay blocked (Apache, nginx,
  `router.php`). Since v3.4.0 they are in the Docker image, without
  `docs/assets/promo/`.

### `GET|HEAD /api/health` *(N1003; extended in v2.6.0)*

```json
{ "status": "ok", "version": "2.10.0", "schema_version": "1.6.0",
  "data_initialized": true,
  "data_dir_writable": true, "migrations_pending": 0,
  "data_initialized_at": "2026-09-24T23:58:03+02:00",
  "php_version": "8.4.12", "timezone": "Europe/Berlin",
  "last_ingest": { "m_strom_main": "2026-09-20" },
  "checks": {
    "data_dir_writable": { "ok": true, "level": "ok" },
    "schema":            { "ok": true, "level": "ok" },
    "files":             { "ok": true, "level": "ok", "corrupt": [] },
    "disk":              { "ok": true, "level": "ok", "free_mb": 736175 },
    "temp_files":        { "ok": true, "level": "ok", "removed": 0 },
    "restore":           { "ok": true, "level": "ok" },
    "attachments":       { "ok": true, "level": "ok" } } }
```

*(v3.12.0)* `checks.restore`: If an import (backup, snapshot, example household) stopped halfway because the
process ended (killed, memory or time limit), the household may consist of old and new files. Then
`{ "ok": false, "level": "degraded", "interrupted_at": "…", "snapshot": "pre-restore-….json" }`: the snapshot
from before is restored by `POST /api/backup/snapshots/{name}/restore`; a complete import clears the report too.

*(v3.15.1)* `checks.attachments`: if the file of a receipt is damaged, this reads
`{ "ok": false, "level": "degraded", "damaged": ["att_…"] }`: it is missing from every new backup
([Damaged receipts](#damaged-receipts)). The call only compares the size; what only the checksum shows, it names as
soon as a backup has found it.

`status` ∈ `ok` · `degraded` (pending migration, less than 50 MB free, interrupted import, damaged receipt) ·
`error` (not writable, corrupt file, data newer than the app, less than 5 MB
free) — with HTTP `503` on `error`, so Docker HEALTHCHECK and monitors detect
the fault. Since v2.6.0 `migrations_pending` counts the pending migration steps
(up to v2.5.3 only `0` or `1`; `0` still means "nothing to do"). With sign-in
switched on and the caller not signed in, only `{status, version}` is returned.

*(v3.13.0)* **Fresh data directory:** `data_initialized` is `false` while the directory is empty.
`/api/health` does not set it up (since v3.12.0); the first ordinary call does, for example the first browser.
Until then `schema_version` reports the schema that this call creates (without a migration), and
`data_initialized_at` is `null`; `status` stays `ok`. Up to v3.12 it said `"?"`, which a monitor could not tell
apart from a damaged `meta.json`.

<!-- doc-claim: health-data-issues -->
*(v3.13.0)* **Values from an older version:** `data_issues` `{ "count": 3, "kinds": { "date_range": 1, "setting": 2 } }`
counts stored values that the write paths reject today (a reading in the year 0150, a contract end as a list,
`forecast_model: []` …), with their kinds as in the backup import (see above). **The app keeps calculating without
them:** a record without a usable required field (day, reading, start) drops out of the calculation, any other field
counts as not entered, a setting as its default; the files stay as they are. That is why `data_issues` is **not**
under `checks` and does not change `status`: **HTTP stays `200`**, the container HEALTHCHECK does not turn
“unhealthy”. The list with pot, identifier and finding is in `GET /api/diagnostics` under `data_issues` and on the
“Diagnostics” page. Without signing in (when sign-in is on) the field is not there.

*(v3.14.0)* **`count` is the sum of the kinds,** that is every reported value: two findings on one reading count 2. Up
to v3.13 `count` counted the records with a finding. **Temperatures** are included (pot `temperatures`, identifier the
day, one finding per day with the kinds of the backup import, for example `value:2025-01-10.avg` for `avg: "warm"`): a
day with an unusable temperature drops out of the calculation like a day without an entry (up to v3.13 “warm” counted
as 0 °C), an unusable irradiation counts as not entered. **A tank capacity of 0** on heating oil or pellets is a notice
(`tank_capacity`), **and so is a tank with no capacity at all** (the field is missing or empty): without a capacity, the
fill level in per cent and the tank warning are missing.
<!-- /doc-claim -->

*(v3.13.0)* <!-- doc-claim: data-issues-parity --> **The same findings as the import of the own export:** in addition
references into nothing (`reference:<field>`, for example a parent meter or a group that does not exist), free text
above its maximum length (`too_long:<field>`) and a setting that its reader reads leniently (`setting:advance_due_day`
outside 1 to 31, calculated clamped). The app calculates these values as they are stored. Every finding in the list
names its effect `effect`: `excluded` (out of the calculation), `field` (the field counts as not entered), `default`
(the setting's default) or `kept` (stays as stored). Up to v3.12 the stock did not report these values, and only
restoring a backup failed on them. *(v3.14.0)* **The import names them as a notice, not as a problem:** it restores
each of these values as saved and counts the entries, references into nothing under `unlinked`, the others under
`outdated` (up to v3.13 it rejected them). References into nothing have the effect `notice` in the stock (up to v3.13
`kept`). Only the stock reports a tank capacity of 0 (`tank_capacity`), with the effect `notice`; the import accepts it
without a notice. Up to v3.13 the import named no further temperature days after a day with an unusable irradiation
(`value:<day>.rad`); since v3.14.0 it counts every one, like the stock. <!-- /doc-claim -->

### Parameter limits *(v2.6.0)*

Previously accepted silently, now `400` with `code` and — for the forecast —
`detail {param, value, range}`:

| Endpoint | Parameter | allowed |
|---|---|---|
| `…/forecast` | `forecast_months` | 1–60 |
| | `temp_offset` | −30 to +30 °C |
| | `price_factor` | 0–10 |
| | `model` | `linear`, `polynomial`, `robust`, `segmented`, `sigmoid` |
| | `co2_scenario_eur_t` | 0–1000 €/t, empty = off (v3.1.0) |
| | `co2_scenario_from` | 2021–2100 (v3.1.0) |
| `/api/co2-costs`, `/api/co2-split`, `/api/reports/co2-split.pdf` | `year` | 2021–2100, default previous year, otherwise `errors.co2.yearInvalid` (v3.1.0) |
| `…/bill-check` | `from`, `to` | ISO date, `from` < `to`, otherwise `errors.billCheck.invalidRange` |
| `/api/reports/yearly.pdf` | `year` | 2000–2100 |
| | `inline` | `1` = show instead of download (v2.11.0) |
| `/api/reports/yearly` | `year` | 2000–2100 (v3.1.0) |
| `/api/reports/yearly…` | `utilities` | comma-separated utilities, otherwise `errors.common.unknownUtility` (v3.4.0) |
| | `lang` | language code; unknown = language of the request (v3.4.0) |
| | `detail` | `1` = with appendix (v3.4.0) |
| `/api/reports/ev-charging…` | `year` | 2017–2100, default previous year, otherwise `errors.evReport.yearInvalid` (v3.1.0) |
| | `method` | `contract`, `flat`, otherwise `errors.evReport.methodInvalid` |
| | `flat_ct` | 0–200 ct/kWh, otherwise `errors.evReport.flatInvalid` |
| `/api/ev-sessions` | `year` | 2017–2100 or empty (all years), otherwise `errors.evReport.yearInvalid` (v3.2.0) |
| `…/import-evcc`, `…/sync-evcc` | `counters` | `auto` (default), `energy`, `none`, otherwise `errors.evcc.countersInvalid` (v3.2.0) |
| `/api/heat-pump` | `year` | 1990–2100, default previous year, otherwise `errors.heatPump.yearInvalid` (v3.1.0) |
| `/api/flexibility`, `…/sync-smard-intervals` | `year` | 2018–2100, default previous year, otherwise `errors.flexibility.yearInvalid` (v3.3.0) |
| `…/sync-smard-intervals` | `month` | optional 1–12: only this month (the interface loads month by month with progress), otherwise `errors.flexibility.monthInvalid` (v3.5.1) |
| `POST /api/ingest` | `timestamp` | ISO 8601 with a time zone or empty, otherwise `errors.ingest.timestampFormat` (v3.3.0) |
| `/api/energy-flow/day` | `date` | calendar day YYYY-MM-DD, year 2000–2100, required, otherwise `errors.energyFlow.dateInvalid` (v3.5.0) |
| `/api/energy-flow/typical-day` | `month` | YYYY-MM, year 2000–2100, required, otherwise `errors.energyFlow.monthInvalid` (v3.5.0) |
| `/api/benchmarks/comparison` | `year` | a year, default previous year (v3.1.0) |
| `/api/export/…` | `format` | `1` (default) or `local`, otherwise `errors.export.formatInvalid` (v3.1.0) |
| | `lang` | language code for `format=local`; unknown = default language |
| `POST /api/temperatures` | `avg`, `min`, `max` | numbers, mandatory |
| `…/sync-open-meteo` | `start`, `end` | ISO date, `start` ≤ `end` |

> Full examples for auth + ingest and the step-by-step setup in Home Assistant:
> [`docs/HOME-ASSISTANT.md`](../anleitungen/home-assistant.md) and [`docs/API.md`](api-beispiele.md).

### Meter groups *(F1006, v1.8.0)*

`GET/POST /api/utility/{u}/meter-groups`, `PATCH/DELETE …/{groupId}` as well as
`POST …/meter-groups/merge` ("Group meters"). Membership is set via `meter_group_id`
on the meter, not in the group. Since v3.1.0 a group can carry a contract, and
the evaluations exist for the whole group (`…/meter-groups/{id}/consumption`
etc., [Group contract](#group-contract-v310)); it can then only be deleted once
no contract is attached to it. Submeters are linked via `parent_meter_id` on the
meter (see [data model](datenmodell.md) and
[meter topology](../verstehen/13-meter-topologie.md)).

---

[← Architecture](../entwicklung/architektur.md) ·
[Data model →](datenmodell.md)
