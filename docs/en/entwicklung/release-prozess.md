# Release process

**English** · [Deutsch](../../entwicklung/release-prozess.md)

[← Tests](tests.md) · [Compendium index](../README.md)

Every functional change produces a complete, internally consistent release. Typos
or minimal doc fixes do **not** trigger a release.

---

## 1. Semantic versioning

| Bump | When |
|---|---|
| **PATCH** (x.y.**Z**) | a bugfix without a behaviour/data-model/API change |
| **MINOR** (x.**Y**.0) | a new feature *or* an additive, backward-compatible model/API change |
| **MAJOR** (**X**.0.0) | a breaking change to the data model/API |

Examples from the history:

- v1.4.0 — tank stock model + efficiency per heat source (an additive model/API
  change) → MINOR
- v1.4.1 — sigmoid selectable in the forecast (a pure UI bugfix) → PATCH
- v1.4.2 — export of new utilities, date format, PDF figures, total-amount
  precedence, logo, compendium → MINOR (additive exports + API extension)
- v1.4.3 — sigmoid in the analysis, contract logic per utility, doc markdown, app
  name → PATCH (pure fixes, no new feature)
- v1.4.4 — audit hardening: service extraction (`DeliveryConsumptionService`,
  internal, API unchanged), CI pipeline, `JsonStore` traversal protection, demo
  data schema, test rename → PATCH (no new user feature, no API/data-model break;
  pure code quality and operations)
- v1.4.5 — CI actions to the Node 24 runtime (`checkout`/`setup-node` `@v4`→`@v5`)
  → PATCH (pure build-infrastructure maintenance, no code/behaviour change; fixes a
  GitHub deprecation warning)
- v1.5.0 — F1003 special payments (refund/back-payment, advance payment) → MINOR (a
  new, backward-compatible feature; additive data structure, no migration step,
  schema unchanged at 1.1.0)
- v1.5.1 — CI fix: test server via `router.php` instead of `api.php` (static assets
  + `/api` routing), server+tests in one CI step → PATCH (pure test/CI
  infrastructure, no application code)
- v1.6.0 — F1004 central meter-reading capture (new menu item `#/zaehlerstaende`,
  aggregate endpoint `/api/readings-overview`, mobile-first view) → MINOR (a new
  backward-compatible feature; additive endpoint, no schema field, no migration
  step)
- v1.6.1 — bugfix Issue #14 (the water sub-dashboard showed 0 m³; utility.js summed
  `m.kwh` instead of the utility-specific `consKey`) + Issue #13 (a huge spike on a
  meter swap; four-layered: (a) `replaceDevice` requires `old_final_counter`
  explicitly, (b) an off-by-one in `deviceOnDate` on the swap day fixed, (c) a
  plausibility check on the value range of the old device in `consumptionBetween`,
  (d) a `device_swap` flag for swap months, the AnomalyService respects it) → PATCH
  (pure bugfixes, no API or schema changes)

---

## 2. Release checklist

1. **Check the code against real effect.** Never document docs/schemas from memory
   — always against the source code (grep/`php -l`/smoke). *(Lesson learned: in the
   v1.0.0 refactor, schemas had to be corrected afterwards because field names were
   documented from memory.)*
2. **`VERSION`** updated (the single source of the version number).
3. **`CHANGELOG.md`**: a new section per "Keep a Changelog" (`Added` / `Changed` /
   `Fixed` / `Migration` / `Notes`). Since v3.4.0 the same section in English in
   **`CHANGELOG.en.md`**; the release notes on GitHub are bilingual (English
   first, then German), and `ReleaseConsistencyTest` checks that both files list
   the same versions from 3.4.0 on.
4. **Version stamps** pulled in sync: `README.md` (badge + status), the `INSTALL.md`
   reference, the compendium header (`docs/README.md` and the affected chapters).
5. **Maintain the compendium** — *mandatory at every release from v1.4.2*: changed
   endpoints → `referenz/api.md`; changed behaviour/model → the affected page under
   `verstehen/`; a new/changed view → `referenz/ansichten.md` + a new screenshot in
   `ui/screenshots/` (English in `ui/screenshots/en/`); migration notes on a
   data-model change in `referenz/datenmodell.md`; a new setting →
   `referenz/einstellungen.md` (the test requires every key).
6. **Tests** green: `frontend-api-shape` + `browser-render` (incl. the module-graph
   pre-check). Since v1.4.4 both plus a PHP syntax lint run automatically in the CI
   (`.github/workflows/ci.yml`) — the green CI run is a prerequisite for tagging. On
   a data-model change, pull the demo data and schemas along.
7. **A fresh smoke against a clean data set**: start the server with
   `ET_DATA_DIR` pointing at a copy of `demo-data/`, check the migration, then
   query the core endpoints and the changed paths. Never against the local
   `data/` — that holds real user data.
8. **Bundled libraries** (since v3.7.0): check the version and security notices
   of the files under `public/vendor/` and update them if needed —
   - **Chart.js** — `public/vendor/chart.umd.min.js` (version in the file
     header; the architecture docs and `CREDITS.md` name it, a test compares),
   - **pdf.js** for the inbox — `public/vendor/pdfjs/` (version in the file
     headers, licence and `CREDITS.md` as with Chart.js).

   Every script file under `public/vendor/` must be named here
   (`ReleaseChecklistTest`) — so a new library cannot drop out of the check.
9. **Visual check in Safari/WebKit** (since v3.7.0): the app runs on the iPad in
   Safari; JSDOM and Chromium do not see its quirks. With a running instance:

   ```bash
   NODE_PATH=<node_modules with playwright> node tools/webkit-check.mjs \
     --base=http://127.0.0.1:8899 [--login=<password>] [--shots] [route …]
   ```

   Each page is checked at 820 px portrait and 1180 px landscape (device “iPad
   Pro 11”): no input below 16 px font size, equal field heights, label above
   the field, password fields inside a form, no horizontal scrolling, no
   script error. Exit code 1 on findings. Without routes it checks the
   settings pages and the overview; append the pages changed in the release as
   routes (`/utility/gas/contracts`, without “#”). Playwright is not part of
   the repository: once, `npm i playwright && npx playwright install webkit`.

---

## 3. Doc-maintenance rule (from v1.4.2)

The compendium is part of the release, **not** a downstream extra. Rule of thumb
per change type:

| Change | Doc to maintain |
|---|---|
| a new/changed endpoint | `referenz/api.md` |
| a changed calculation/data model | the matching page under `verstehen/` + possibly `referenz/datenmodell.md` |
| a new setting | `referenz/einstellungen.md` |
| a new utility | a new page under `verstehen/`, the index, architecture |
| a new/changed view | `referenz/ansichten.md` + a screenshot under `ui/screenshots/` (a real capture with demo data, English under `ui/screenshots/en/`) |
| a new question or fault | `einstieg/faq.md` or `betrieb/fehlersuche.md` |
| a new lesson learned | here in this document |

The product's contents (code/docs) are only changed when the user explicitly
prompts it — no unsolicited "best-practice refactorings".

---

## 4. Git publication

**The CI gate sits between push and tag** — not both in one step:

```bash
# 1. Commit and push, still WITHOUT the tag
git add -A
git commit -m "vX.Y.Z — <short description>"
git push origin main

# 2. Wait for CI. Only proceed on green.
#    (jobs: test, lint-php, phpunit, docker; the time travel ran locally before,
#    in CI it runs weekly and on demand in the "Zeitreise" workflow)

# 3. Set and push the tag → triggers the GHCR publish
git tag -a vX.Y.Z -m "vX.Y.Z — …"
git push origin vX.Y.Z
```

A tag is the basis for the container image and the GitHub release. It must not
exist before the pipeline is green. `git push origin main --tags` pushes it out
before CI has confirmed it.

Then create the **GitHub release** (`gh release create vX.Y.Z --verify-tag
--latest`). It is the approval marker: what gets published is what has been
accepted.

> Up to v2.3.3 a ZIP-based procedure was described here. Since v2.0.0 no
> release carries attachments — installation runs via the container image from
> GHCR, `git clone`, or `git checkout` of a tag. The section was dropped in
> v2.3.4.

---

## 5. Lessons learned (cumulative)

- **Test the frontend browser-realistically.** Backend curl + JSDOM direct import
  are not enough — the module graph must be crawled over HTTP (catches 404 imports
  like v1.4.1).
- **Check the docs against the real code**, never from memory.
- **Check backend↔frontend field names on both sides** (several mismatch bugs in
  the history).
- **`str_replace` on large methods cautiously** — it can cut off adjacent docblocks;
  afterwards `php -l`.
- **Recognise model dual use.** `dailyDeliveryConsumption` served costs *and* the
  stock curve; the final-stock-0 assumption was correct for costs but wrong for the
  stock curve → decoupled in v1.4.0.
- **Service extraction without a breaking change (v1.4.4).** When extracting
  `DeliveryConsumptionService`, the public signature of `ConsumptionService` was
  preserved: the new constructor parameter is `?DeliveryConsumptionService = null`,
  a lazy getter creates the service itself if needed. This way existing callers
  (tests, `DeliveryService::stockHistory()`) do not break. Rule of thumb: internal
  refactors must not force the outer API to change.
- **Keep an eye on the CI action runtime (v1.4.5).** GitHub periodically deprecates
  the Node runtime on which the actions *themselves* run (Node 20 → 24). This is
  independent of the Node version you set up in the workflow for your own tests.
  Pinning to major tags (`@v5` instead of a SHA) lets GitHub pull patch updates
  automatically; on a major bump, check whether behaviour changes (e.g.
  `checkout@v6` moved the credential storage → irrelevant for simple CI, but decide
  consciously, do not blindly take the newest tag).
- **An additive feature without a migration (v1.5.0, F1003).** `special_payments`
  was modelled like `bonuses` as an optional array that defaults to `[]` on
  normalisation. This way existing contracts without the field work unchanged — no
  migration step, the schema stays 1.1.0. Rule of thumb: keep a new contract
  subfield additive and default-`[]`, then it is backward-compatible by
  construction. Scope gating belongs in `Utilities` (single source of truth:
  `hasAdvancePaymentContracts()`, since v3.5.0 `hasSpecialPayments()` — the
  predicate of the advance-payment contract also kept water out of special
  payments, #34), not in hardcoded utility lists in the service/frontend.
- **The dev/CI server needs a router (v1.5.1).** `php -S host:port api.php` makes
  `api.php` the router for EVERYTHING — static assets (`/public/js/*`) then land in
  `api.php` → 404, the module-graph crawl of the browser render test breaks.
  Solution: a `router.php` that mirrors the nginx behaviour (file → direct, `/api` →
  api.php, otherwise index.php). Secondly: in GitHub Actions every `run:` is its own
  shell — a `php -S … &` backgrounded in step A is gone in step B. Server start,
  readiness probe, tests and teardown must be in ONE step. Lesson: always mirror
  the local test infrastructure once for real against the CI setup, do not only
  check backend endpoints.
- **Aggregate endpoint over a bulk POST (v1.6.0, F1004).** When building the central
  meter-reading capture, the question "one API call to save all meters or one per
  meter?" was a real fork. Decided against a new batch endpoint, **for** the
  existing POST per meter — reasoning: partial failures stay precisely localisable,
  no new data format, no additional validation path. Instead aggregation **on the
  read side** via `GET /api/readings-overview` (all meters + last reading in one
  round trip) — this addresses "minimise API calls" where it makes domain sense (the
  initial data load) and leaves writing granular. Rule of thumb: aggregates are
  often the right answer for read performance; they are rarely the right answer for
  write robustness.
- **Default values are hidden data corruption (v1.6.1, Issue #13).**
  `(float)($input['old_final_counter'] ?? 0)` in `replaceDevice` made an
  incompletely configured meter swap look like a cleanly closed one — the bridging
  logic then found a plausible-looking `final_counter=0`, computed `partA = 0 −
  prev.counter`, which discarded as negative one sub-case, but another case (a
  swap-day reading with `device_id=old`) produced a huge jump. Lesson: a missing
  mandatory value must be an explicit 400 error, not a silent numeric default —
  especially when the field later feeds into plausibility checks.
- **An off-by-one at the cut-off date must be identical everywhere (v1.6.1, Issue
  #13).** `deviceOnDate` (creating a reading) and `deviceIdOnDate` (evaluation) both
  used `$date > removed_on`, i.e. on the swap day itself the reading still belonged
  to the OLD device. In the bridging path this leads to a fatal jump. Convention
  clarified: an interval at `removed_on` ends before that day, the swap day itself
  belongs to the NEW device (`$date >= removed_on` everywhere). Lesson: with date
  inclusivities at cut-off dates, decide by convention before the first commit and
  nail it down with a comment at the day-1 check — not "this feels right" per spot.
- **A content plausibility check instead of magic numbers (v1.6.1, Issue #13).** The
  first line of defence was a cap `total > 100 × finalOld`. It did NOT catch
  the reporter's real data, because the new reading stayed just below a hundredfold. Only the **content** check "does
  `prev.counter` even lie in the value range `[initial_counter_old,
  final_counter_old]` of the supposedly old device?" caught it cleanly, because it
  checks the CAUSE (the device_id assignment) instead of the symptom (a large
  value). Lesson: before tuning thresholds, check whether the underlying assumption
  about the data even holds — that is usually exactly where the lever is.
- **Frontend-backend field names across several stages (v1.6.1, Issue #14).**
  `kwh_per_day` was computed in `enrichWithWeather` from the raw `kwh` field, BEFORE
  `applyUtilityFields` shifted `kwh → m3` for water and nulled `kwh`. Result: in the
  same month row there was `kwh = 0` (which the m³ column showed) and
  `kwh_per_day = 0.3` (which the m³/day column showed) — a self-contradictory
  record. Lesson: utility-specific shifts either at the very end or consistently
  across all derived fields. Secondly: the frontend must resolve field names
  utility-aware (`consKey = consumption_unit==='kWh' ? 'kwh' : 'm3'`), not hardcode
  onto one field.
- **A backend mandatory field without a frontend input = a guaranteed failure
  path (v2.1.1, Issue #18).** `MeterService::create()` requires `capacity > 0` +
  `initial_stock` for delivery-based utilities, yet the "New meter" form never
  rendered or sent these fields → every oil/pellet tank failed on creation with no
  field to fill in. Lesson: treat `reading_kind`-dependent mandatory fields as a
  pair — validation in `Utilities`/`MeterService` AND the matching input field in
  the same change; a mandatory field the UI cannot capture is a 400 generator by
  construction.
- **A serializer with a hardcoded field list goes silently incomplete (v2.1.2).**
  `BackupService::export()` saved only `meters/readings/contracts`; `deliveries`
  (v1.3.0) and `meter_groups` (v1.8.0) were added as new per-utility data stores,
  but the list was never updated → backup/restore lost the data silently, as did
  the top-level `reminders`. Aggravatingly, the roadmap assumed "BackupService
  pulls all JSON files per utility anyway", and no test checked a round-trip.
  Lesson: a backup/export needs an export→import round-trip test that is
  mandatorily extended for every new data store; completeness assumptions about
  the serializer belong in tests, not in documentation.
- **A domain rule must be propagated to EVERY aggregator (v2.1.3).** The F1006
  rule "submeters do not count in utility totals" lived only in
  `ConsumptionService::forUtility`. Three other places that sum over meters
  themselves — `PdfReportService::yearAggregate`, `BenchmarkService` and the
  dashboard `groupBreakdown` — never got it at v1.8.0 → submeter double-counting in
  the annual PDF report and the efficiency class. Lesson: an exclusion/filter rule
  that applies to one aggregation applies to ALL; it belongs in a shared source
  (e.g. a "root meter" helper), not copied/forgotten per consumer.
- **Save-path validation does not protect the compute path (v2.1.4).**
  `applyWaterContracts` silently billed waste water on the drinking-water volume
  when `basis='separater_zaehler'` had no meter reference — contrary to its own
  code comment (which says 0). `ContractService` does prevent that state on save,
  but un-validated data (backup import, legacy) still reaches the computation.
  Lesson: the compute layer must be defensively correct (follow its documented
  behaviour), not rely on write-path validation — especially since restore writes
  data straight into the store.
- **No second colour/value source beside the SSOT (v2.1.5).** The monthly chart
  had its own hardcoded 2-colour palette (`utilityColor`: only gas/strom, the rest
  blue) instead of the utility `color` from the SSOT — 6 of 8 utilities got the
  wrong chart colour, while the rest of the UI used `u.color`. Plus: PHP
  `modify('+N months')` overflows at month-end (31 Aug + 6 months → 3 Mar instead
  of 28 Feb) — clamp the day to the target month's length. Lesson: pull any display
  property that already lives in the SSOT (Utilities) from there; and guard date
  arithmetic against month-end overflow.
- **An exclusion filter applies to every consumer (v2.2.0).** `is_shadow` was
  filtered in `ConsumptionService` at both call sites, but not in
  `ForecastService` — even though `ContractService::create()` promised in a
  comment that shadow contracts never feed into the forecast. As soon as the last
  real contract ended before the forecast horizon, the forecast projected prices
  and advance payments from the hypothesis. Same class as the sub-meter double
  counting in v2.1.3: an exclusion that only sits at some call sites is not an
  exclusion. Lesson: raw getters (`contracts->list()`) put the burden on the
  caller — a getter that enforces the filter is better; and a promise in a comment
  is not a mechanism, a test is.
- **Retro-fitted languages need a completeness check (v2.2.0).**
  `lib/format.js` mapped number, date and month formatting via a hand-maintained
  `{de, en}` table; the languages added in 2026 silently fell back to `de-DE`, so
  five of seven locales showed German number grouping and "Mär/Mai/Dez". Lesson: a
  new language (or utility) is only done once every place holding an enumeration
  has been carried along — catalogue, formatting, CSS tokens, default names. Where
  the platform can do it (`Intl`), no hand-written table belongs in the code.
- **A default instead of an error is data loss (v2.2.0).** `collectWaterForm()`
  turned a forgotten price into a valid tariff of 0 ct/m³ via
  `parseFloat(x || 0)`. The backend guard could not catch it because both fields
  arrived filled. Lesson: `|| 0` on user input destroys exactly the information
  the validation path needs — "not filled in". Pass empty through and let the
  guard decide.
- **A figure without a frame of reference lies (v2.2.0).** The tariff comparison
  reported the total consumption of the period on every row, but computed cost
  only over the months the respective contract covered. Both numbers were
  correct on their own — side by side they produced an invented saving (49 %
  instead of the real 15 %). Lesson: when a table puts values next to each other
  for comparison, every column must share the same frame of reference; where
  terms differ in length, a normalised figure is needed (here: total cost per
  unit). And: don't mix costs with cash flows (advance payments, one-off
  settlements) — they answer different questions.
- **`vendor` in .gitignore matches at every level (v2.2.0).** When self-hosting
  the fonts and Chart.js under `public/vendor/`, the unanchored `vendor/`
  pattern would have kept those files out of both the repository and the Docker
  image — the app would have shipped without fonts and without charts, and no
  test would have noticed. Lesson: gitignore patterns without a leading slash
  apply at every level; check newly added asset directories with
  `git check-ignore` and pin their delivery in the Docker smoke test.
- **Whatever is updated by hand on release day eventually gets forgotten
  (v2.2.0).** `docker-compose.yml` still pinned `1.9.3` across seven releases;
  anyone starting from the repository got a version predating the entire v2.x
  bundle. Lesson: every version stated outside the `VERSION` file belongs in a
  test (see `ReleaseConsistencyTest`) — service worker cache, compose pin,
  changelog section, README and INSTALL stamps.
- **Behaviour must not depend on the wording of a message (v2.2.1).**
  `ErrorHandler::statusFor()` detected "nicht gefunden" via `str_contains` and
  derived 404 from it. That worked while every message was German; once
  localisation landed in v2.0.0 it only covered German and English — a Spanish
  interface ("no encontrado") got **500 instead of 404**. Lesson: the moment
  texts get translated, every string check in the code becomes a time bomb.
  Meaning belongs in the type (here `Http\NotFoundException`), text only in the
  display. When introducing i18n, deliberately search for `str_contains`,
  `match` and `switch` over message texts.
- **A cache buster that only versions the entry point versions nothing
  (v2.2.3).** `index.php` appends `?v=<version>` to `app.js` — but the modules
  import each other with bare paths (`./lib/sidebar.js`). Under
  `stale-while-revalidate` the service worker kept serving them from the old
  cache after an update: a fresh `app.js` met a stale `sidebar.js` without the
  expected export, the module graph aborted with a SyntaxError, and the UI got
  stuck on "Loading…". Every running installation was affected. **Lesson:** with
  ES modules it is not the entry point that decides freshness, but the weakest
  building block. Application code therefore belongs in the network-first branch
  of the service worker — the speed gain of stale-while-revalidate does not
  outweigh a total outage. And: adding an export changes the contract between two
  files; across version boundaries that is a breaking change no same-revision
  test can see. A self-healing step in the shell (cache version ≠ shell version →
  purge and reload once) catches exactly this case.
  A second, unrelated lesson: this hole **had been named in the review** and was
  left open because it was filed under "C12, cache buster" as polish. A known
  defect in the delivery path is not polish.
- **Demo data is part of the feature (v2.2.2).** Neither
  `demo-data/reminders.json` nor the demo backup carried any appointments —
  anyone loading the demo saw an empty module and might well have thought it
  broken. Exactly the same class as the missing heating oil and pellet
  deliveries in v2.1.2: the backup carries a fixed field list, and a new data
  bucket has to be carried along there. Lesson: a new data module is only done
  once the demo data shows it — via **both** routes (copying the directory and
  "load demo") with the same content. The test
  `DemoServiceTest::testDemoDirectoryAndBackupCarryTheSameReminders` keeps the
  two in step from now on.
- **A PDF is testable (v2.2.2).** `PdfReportService` stayed untested for a long
  time because "you can't really check a PDF". But `PdfWriter` writes
  uncompressed: `preg_match_all('/\((.*?)\) Tj/s', $pdf)` yields the printed
  text fragments, so the figures can be compared directly. Comparing file size,
  by contrast, is useless — an extra meter adds its own page and shifts the
  length without any total being wrong.
- **Screenshots go stale silently (v2.2.1).** The UI reference still showed
  images from v1.9.2 — including the tariff comparison with exactly the
  miscalculation v2.2.0 fixed. No test fires when a picture is old. Lesson: a
  visible change to a view means its screenshot belongs in the same release.
  Capture with demo data, light theme and a tall viewport (1440 × 1500) rather
  than `fullPage` — full-page captures cut off the fixed sidebar. Then run
  `pngquant`.
- **"A default instead of an error" lived on in the frontend (v2.5.3).**
  `type="number"` returns an empty string for "12,5" in some browsers, and
  `Number("")` is 0 — ten forms silently booked a 0 this way, including the
  final reading of a meter swap. Numbers are now entered as text with a decimal
  keyboard and read by **one** parser (`parseDecimal`) that tells "empty" from
  "0". Any new number field takes this route.
- **A template users copy is code (v2.5.3).** The Home Assistant snippet lived
  in the app and in the guide — two versions, both wrong: `float(0)` recorded a
  meter reading of 0 when the sensor was unavailable, `"Bearer !secret …"` sent
  the text literally. The template now lives in one module
  (`public/js/lib/ha-snippet.js`), and `tests/ha-snippet.test.mjs` holds both
  language versions of the guide against it.
- **A scroll container only clips what is positioned against it (v2.5.3).** The
  invisible `.sr-only` label "Actions" in the table header is absolutely
  positioned; its containing block lay outside the `overflow-x: auto` — the whole
  page became wider on the iPhone. `.table-wrap` therefore carries
  `position: relative`. Measure overflow via `document.documentElement.scrollWidth`,
  not via the position of single elements: clipped elements still report their
  full width.
- **Discarding the negative interval is no protection (v2.6.0).** After a wrong
  reading (a 0 from Home Assistant) the consumption calculation only discarded
  the decrease and counted the next interval in full from the wrong reading — a
  month received the whole meter reading as consumption. The error sits in the
  **reading**, not in the interval: sandwiched outliers are now recognised as
  such and left out (`plausibleReadings`). Lesson 6 in new clothes — check the
  cause, not the symptom.
- **A protection that guards one door suggests a lock (v2.6.0).** The Home
  Assistant token protected only the push; the text in the settings read as if
  it locked the API. And a sign-in without web server rules could have been
  bypassed via `data/backups/`. Hence the order: first the delivery rules
  (Apache, nginx, development server), then sign-in — and every hint text says
  **what** is protected.
- **A route list without a test is a claim (v2.6.0).** `docs/API.md` knew 37 of
  70 routes, the reference claimed "68, v1.9.2", documented bodies did not work,
  and `verdict` was silently broken in v2.0.0. `ReleaseConsistencyTest` now
  compares the routes from `bootstrap.php` with the reference in both
  languages; formerly documented field names stay valid as aliases. A stability
  promise defines what may change.
- **Listeners on a long-lived container must be removed (v2.6.0).** The settings
  view re-renders itself after an import or a language switch; every round
  attached `input` and `beforeunload` listeners to the same container and to
  `window`. Result: a false "unsaved" warning on close. Listeners attached to
  objects outside the view are collected in a list and removed on the next
  render. And: a message must not cover the button it refers to — with a dialog
  open, toasts appear at the top.
- **"Language-country" is not always a region anyone wants (v2.7.0).** The
  first draft of the country profiles built the `Intl` region as
  `${language}-${country}` — for English with the default country DE that is
  "en-DE", and `Intl` writes German numbers there. Every existing English
  installation would have got them overnight. An older test
  (`format.test.mjs`) that expected English numbers caught it. The rule since:
  the country refines only languages spoken there; the backend follows the
  same rule. And `Intl` sometimes separates amounts differently from numbers
  (de-AT "€ 1.234,56" next to "1 234,5") — the backend mirrors that so PDF
  and interface write the same.
- **A default profile is a promise to every existing installation (v2.7.0).**
  `CountriesTest` checks that the German profile equals the previous defaults
  exactly — otherwise a small deviation (location name, CO₂ value) would
  silently change every installation that picks "Apply all". On first start
  the app writes only values that differ from the defaults; writing every
  profile value would freeze the defaults, and a later correction would no
  longer reach new installations.
- **An expectation that contains the value being checked checks nothing
  (v2.8.0).** The seasonal mean of the anomaly detection contained the checked
  month itself, the trend mainly measured in which month the data ended, and
  heating utilities got an expectation of 0 in summer — every summer was an
  "outlier", and a genuine +35 % February went unnoticed. Expectations belong to
  the month (heating model, the same calendar month in other years), the checked
  value never goes into its own expectation, and the spread is estimated
  robustly.
- **Synthetic test data must be able to refute the old calculation
  (v2.8.0).** Several new rules were green on the first test data even
  **without** the rule: no noise, the same climate every year. Only the
  counter-check — deliberately revert the rule, the test must turn red — revealed
  this. Since then every calculation rule gets a counter-check, and the test data
  is built so that the old way is visibly wrong.
- **A balance follows the calendar, not the readings (v2.8.0).** The advances
  only counted for months with a reading: anyone who last read the meter in March
  saw the balance of three months in September, while nine advances had been
  debited. And a breakdown must add up to its total — the first version of the
  new card showed parts that lacked the base price of the estimated months. The
  same applied to the annual tiles next to it; they now state their as-of date.
- **A setting without effect is false information (v2.8.0).**
  `confidence_band_sigma` and `weather_auto_fill` sat in the settings and did
  nothing. Both take effect now — and the daily fetch from Open-Meteo made the
  README sentence "makes no external requests" false. Whoever brings a setting to
  life checks which statements in the docs depended on it doing nothing.
- **One rule, one place (v2.8.0).** Which months feed the heating curve was
  decided slightly differently by the analysis, adjustment, forecast and
  anomalies; the same meter showed R² 0.42 in the analysis and 0.56 in the
  forecast. Now `ConsumptionService::isRegressionCandidate()` decides, and the
  chart draws exactly the points that are in the fit. Lesson 26 (month
  arithmetic) nearly bit again twice along the way — in a test
  (`strtotime('-8 months')`) and in the calibration window (`-12 months` on
  29 February); both now compute from the first of the month.
- **A formula for annual values does not carry over to months unchecked
  (v2.8.0).** The first version of `heat_adjusted` scaled the heating share
  (`actual − base load`) by `HDD_normal / HDD_actual`, as VDI 3807 provides for
  annual values. In a warm September with 11 instead of 30 degree days, however,
  this "heating share" is noise — ×2.7 produced +32 %, enough to push the annual
  trend over its 3 % threshold. Now only the weather influence according to the
  model is converted (`actual + a × (HDD_normal − HDD_actual)`). The tests were
  green because their synthetic climate was the same every year, so the ratio was
  always 1; it only came to light when reading the finished PDF report. Test data
  needs a year that deviates from the normal.
- **Every projection needs the "nothing to project" case (v2.8.1).** The
  balance projection introduced in v2.8.0 called its estimator even when there
  was none — a contract on a meter with fewer than two readings, the usual
  first step of a new user. `contract-status` answered with 500, and the
  consumption view showed nothing but the error message. The browser and shape
  tests run against the complete demo data and never see that state. It came
  to light while writing a test for the next package. Since then every new
  calculation gets a test with an empty data set and with one that is
  excluded entirely (for example everything before a cut-off).
- **A test can also cement a bug (v2.9.0).** For years
  `ContractEdgeCasesTest` explicitly guaranteed that a contract switch on the
  15th assigns the whole month to the old contract
  (`…AttributesEntireMonthToContractActiveOnFirst`). The test described the
  behaviour, not the supplier's bill — and so stood in the way of the fix. Such
  a test is not adjusted silently: it is renamed (`…SplitsTheMonthByDay`), the
  CHANGELOG names the changed values, and the counter-check shows that the new
  test rejects the old way.
- **No record does not mean zero (v2.9.0).** Consumption after a forgotten
  contract end cost €0 — the app assumed that the bill ends with the end date.
  The supplier keeps billing. Related to Lesson 24: where data is missing, what
  belongs there is the correct domain assumption (the contract runs on) plus a
  note that it is an assumption — not a silent zero.
- **A reminder counts down to the action, not to the event (v2.9.0).** The
  three levels counted down to the contract end. With one month's notice, two
  of three reminders came after the last day to cancel — punctual and useless.
  Whoever reminds counts back from the last day on which something can still be
  done.
- **A comparison needs the same period (v2.9.0).** A shadow contract applied
  only to its own term. An offer entered from April to September therefore
  looked cheaper than the same offer for the whole year: it was missing the
  winter. An offer is a price sheet and applies to the whole comparison period.
- **What "inactive" means was defined differently in four places (v2.9.0).**
  The consumption view and the CSV counted a deselected meter, the PDF report
  and the efficiency class did not — the same meter, two annual totals. The
  same class as Lessons 19 and 22. Now the meaning lives in one place
  (`MeterService::countsInTotals()` for totals, `inService()` for capture and
  warnings): a meter out of service still has a past.
- **A setting without effect is not removed silently (v2.9.0).**
  `min_temp_days_forecast` and `baujahr` did nothing. They are gone from the
  interface but not from the API: anyone who sets them by script would
  otherwise get a different state back without notice. They are marked as
  deprecated and are only dropped with a major version.
- **Two calculations of the same quantity will contradict each other sooner or
  later (v2.10.0).** For heating oil and pellets, the costs came from a balance
  that assumed the tank was empty today, the stock curve from a calibrated rate.
  Lesson 12 had recommended pulling the two apart — which was only right as long
  as both assumptions held. The one behind the costs never did: a delivery made
  today raised the previous years by 20 %. The answer was not a second model but
  a correct one: known stock levels as anchors, one calculation for consumption,
  costs and curve.
- **A quantity that describes a year must be estimated from a year
  (v2.10.0).** The daily shape of the tank ledger needs the degree days of a normal
  year. The first version took them from the tank's window — anyone who started
  in May had a "year" with hardly any degree days, and the rate calibrated in
  summer turned into 767 L a day in autumn. It came to light in a test with data
  relative to today. Now: climate normal, otherwise a history covering all twelve
  months, otherwise a rough monthly mean.
- **A corrected default needs a migration step (v2.10.0).** Lesson 36 applied:
  gas, pellet, district-heating and electricity CO₂ and the water reference have
  new, documented defaults. Anyone who never saved them would have seen different
  figures without doing anything. Schema 1.6.0 pins the old values in existing
  installations — but only for data older than 1.6.0, otherwise a later step
  would force old values onto a new installation. The settings offer the switch.
- **A unit on the interface is a claim (v2.10.0).** The CO₂ factors for heating
  oil and pellets were labelled g/L and g/kg, but calculated per kWh — for nine
  releases, because no test compared the label with the calculation. The render
  test now checks it.
- **A flag only takes effect where it is read (v2.10.0).** `accounting_kind` has
  existed since v1.7.0, but the annual report, the tariff switch and the
  generation view never asked for it: the feed-in appeared as "costs", more
  remuneration as "more expensive", the generation as an emission. The same class
  as Lesson 22 — a property that only some consumers respect is not one.
- **Rates need the same basis in numerator and denominator (v2.10.0).** The PV
  rates summed annual values of meters with different coverage: a generation
  meter from July onwards yielded "self-consumption 0". Now only months in which
  all three meters have data count, and the card says how many there are.
- **A shared container is a race (v2.11.0).** All views wrote into `#view` after
  their `await`. Whoever clicked on quickly saw the previous page's response under
  the new heading, and its cleanup was lost. The fix sits in the router, not in
  twelve views: per navigation its own container, a token and an abort signal. A
  late view writes into the void and cleans up afterwards.
- **`history.back()` after a navigation undoes it (v2.11.0).** For the back
  button to close a dialog, the dialog pushes a history entry and takes it back
  when it closes. If a page change closes it instead, the entry has to stay —
  otherwise the asynchronous step back jumps to the old page. The router
  therefore closes dialogs with the reason "navigation".
- **Contrast belongs in a test (v2.11.0).** v2.2.0 had fixed it once already.
  Afterwards a gradient on the buttons, a fixed "62 % with black" mix for every
  utility and white text on orange pushed it below 4.5:1 again, unnoticed.
  `tests/contrast.test.mjs` now recalculates every text/surface pair from the
  tokens.
- **During local testing the service worker serves old files (v2.11.0).** Static
  files come from its cache, and it matches without the query. In a release the
  cache changes with the version; between two states of the same version the
  browser shows old CSS, though. Unregister the worker before visual checks.
- **One separator per line (v2.12.0).** The temperature import split with
  `[;,]` — in countries with a decimal comma that hits the number itself:
  `01.01.2024;4,2;-1,0;7,1` became mean 4, min 2, max −1. It surfaced only when
  a test read the usual Excel format. Detect the separator from the line
  (semicolon, else tab, else comma) instead of guessing with a character class;
  the readings import already did.
- **Pre-filled is not entered (v2.12.0).** The first price row of a new
  contract now carries the contract start. Without further care, a row with a
  date and no amount would have been "half filled" and blocked saving — for
  instance for a contract without advance payments. The pre-filled date
  therefore carries a marker (`data-auto`) until someone changes it; a marked
  row without an amount counts as empty. The per-m³ conversion helper looked for
  "the first row without a date" and found none any more — an existing render
  test failed before anyone noticed.
- **Undo needs a way back in the API (v2.12.0).** "Done" and "Hide" could not
  be taken back: `last_done` was not changeable, and hiding had no counterpart.
  A toast with "Undo" is quick to build, the way back in the data model is not;
  both belong in the same change, or the interface promises something it cannot
  do.
- **A local name shadows an import (v2.13.0).** In the forecast the `#fc-info`
  element had always been called `info`; since v2.13.0 that is also the name of
  the ⓘ button. The local variable won, `info('balance')` threw, and the error
  ended up in the view's `try/catch`: the page stood, only the table stayed
  empty. An existing render test failed; a scan over all modules found no second
  case. Short names for shared helpers are convenient and collide for exactly
  that reason.
- **A tooltip is not an explanation (v2.13.0).** Some thirty explanations lived
  in `title` attributes — visible on hover on the Mac, not at all on the iPhone.
  Now an ⓘ opens them on tap, from a catalogue that is also the glossary of the
  help; a test keeps list and catalogue in step.
- **A sign is a point of view (v2.13.0).** The balance is cost − advances, minus
  means credit: right for accounting, wrong for someone whose bill says
  "credit". Calculation and API keep their sign, integrations depend on it; the
  interface translates it into words and flips it in tables, with a legend. The
  same for "CO₂ avoided −674 kg": the word carries the direction, a minus in
  front negates twice.
- **Composed keys escape a literal check (v2.13.0).** `` t(`glossary.${id}.term`) ``
  slips past the test for literal keys; a missing entry would show raw in the
  interface. The check now runs over the lists the keys come from (glossary,
  settings fields).
- **Documentation without a test rots (v2.14.0).** Up to v2.13 no test checked
  the documentation below README and INSTALL. The index promised "all 68
  endpoints" when there were 86, and guides walked through menu items under
  names the app had not used for releases ("merge wizard", "Analysis → heating
  signature"). `DocsIntegrityTest` now checks links, anchors, mirrors, redirects, the
  index and the settings reference against `SettingsService::DEFAULTS`. It
  compares the path segment by segment with the directory listing:
  `file_exists` would have passed every link with the wrong upper/lower case on
  the Mac, and such a link is dead on GitHub.
- **Moving means redirecting (v2.14.0).** 61 files moved. Issues, forum posts and
  bookmarks of people you cannot reach point to the old paths. Every old file
  stays as a short redirect; the test forbids the documentation itself to link
  one of them — otherwise the transition becomes permanent.
- **A documented command must have run once (v2.14.0).** The installation guide
  recommended `python3 scripts/init_data.py --help`. The script knew no options:
  the call started the import and wrote to `./data`. After that `--help`
  answered before any import and the script was marked as deprecated; v3.10.0
  removed it.
- **A translation needs a glossary (v2.14.0).** In the English catalogue the
  unit price was called "working price" and "energy price", the standing charge
  "base price" and "base charge" — four words for two things, and the
  documentation used yet others. Now it is "unit price" and "standing charge"
  everywhere, as on British bills. The same for counts: "1 meters" and
  "group(s)" are not a translation; counts go through `Intl.PluralRules`; the
  catalogue test checks that every counting key has its forms in every
  language, and knows the categories French, Spanish, Italian and Portuguese
  need in addition.
- **An update does not re-read the defaults (v2.15.0).** Open charts were meant
  to recolour on a theme change: set the defaults again, `chart.update()`. The
  bars followed, the axes did not — Chart.js copies the axis defaults into the
  chart's configuration when it is created. It only showed in the browser; the
  stub in the test knows nothing of this copy. Now the chart layer releases the
  copied colours before redrawing, and the test reproduces the copy.
- **A replaced module is an untested module (v2.15.0).** The render test loaded
  a stub in place of `components/chart.js`, left over from the time Chart.js was
  an ES module. The registry, colours and descriptions of the charts ran in no
  test; only the new checks failed on missing exports. Replace only what the
  environment cannot do — here the canvas, so `window.Chart`, not your own layer
  on top of it.
- **A trend needs the same period (v2.15.0).** Three months against the three
  before measured the season: district heating +470 %, gas −48 % with half a
  March. The arrow now compares the same full months a year earlier,
  weather-adjusted for heating utilities, and every card on the overview names
  its window, because the utilities end in different months. The new trend
  nearly took the wrong field: `weather_adjusted` has the right name but also
  scales the hot water and only remains for the API; since v2.8.0 the adjustment
  is `heat_adjusted`. A test now recomputes the displayed value from the right
  field.
- **A description nobody sees is checked by nobody (v2.15.0).** The short
  descriptions of the year comparison and the seasonal profile were swapped, in
  every language: screen readers heard "bar chart" for a line. Now they name
  period, total and extremes, and the render test checks the type.
- **A chart calculates like the number next to it (v2.16.0).** The balance over
  time could have been assembled from the forecast. Its months, however, only
  start after the last measured month; the rest of a half month was missing, and
  the chart would have ended at a different number than the card above it. The
  series is now built in the backend in the same function as the expected
  balance, and a test demands that the last point is exactly that balance.
- **A sum only over comparable months (v2.16.0).** The short description of the
  energy flow first added up all months: self-consumed and fed in did not make
  the generation, because one month lacked the generation. Now it only adds up
  months with data from all three meters and says how many.
- **In Chart.js `order` also arranges the bars (v2.16.0).** The previous year was
  meant to stand left of the current one and stood on the right: `order` decides
  not only what is drawn on top but also the position within a bar pair. The
  render test checks the order.
- **A demo is only as current as its data (v3.0.0).** The demo data were a
  snapshot from May 2026. Half a year later "Try with sample data" showed a
  household nobody had read since March, with overdue reminders. The import now
  carries the data forward to today (`DemoDataAligner`) — for the public demo
  as well as in the app.
- **Carry forward from the last reading, not from the snapshot day (v3.0.0).**
  The first version started at the export day. Between the last gas reading
  (March) and the export (May) there was then a long interval that spread the
  consumption over the months differently than a year earlier — and the demo
  reported "+15 % against the previous year, weather-adjusted" for an exact
  repetition. Only a look in the browser showed it; since then every series
  starts at its own last entry, and a test demands summer consumption as in the
  year before.
- **Tests with dates relative to today run with the calendar (v3.0.0).**
  `TankModelTest` put days relative to today into a seasonal climate. From
  07/10/2026 the tank ran empty before the first delivery, and the checked
  balance only holds while it is not empty — red without a code change.
  Conversely, the check "a demo reminder is due" was only green because time
  had passed. A precondition a test depends on belongs into the test as its own
  assertion; fixtures that need "today" fix it.
- **A new file name may already be taken (v3.0.0).** The new demo module was
  to be called `lib/demo.js` — that file had existed since v2.13.0 (the "Load
  demo data" button) and was overwritten on creation. That was caught before the
  commit; the module is now called `lib/demo-mode.js`. Since then, creating a
  file starts with checking whether it already exists.
- **One schema step for many new stores (v3.1.0).** Eight packages brought
  six new stores and one utility. Instead of one step per package, a single
  stage 1.7.0 only creates empty stores and changes no record; new fields on
  existing records are optional and need no migration. Every new store is in
  the `BackupService` list, and a round-trip test guards it.
- **Measuring roles do not belong in totals (v3.1.0).** Battery charge and
  discharge and the heat output of a heat pump measure energy that is already
  counted. The first version added them to the total of their utility — PV
  generation twice, heat twice next to the heat pump's electricity. Now
  `MeterService::ROLES_OUTSIDE_TOTALS` treats them like sub-meters, and a test
  checks the totals.
- **Describing it is a code review (v3.1.0).** The documentation briefs asked
  to report contradictions with the code instead of adjusting the docs. That
  surfaced four bugs before anyone noticed them: the summary gave `null`
  instead of the default role, a meter with periods could be deleted, a reading
  could be moved onto a period meter by PATCH, and measuring roles counted in
  the totals.
- **Check the data licence before building on it (v3.1.0).** BDEW publishes
  the standard load profiles (H25) without a licence for reuse; the tables of
  the German electricity and heating benchmarks need written permission. Both
  stayed out: the dynamic tariff check uses the monthly average and says so,
  the comparison uses your own reference values and links to the benchmarks.
  Since then, research comes before the specification.
- **Generate time series in UTC (v3.1.0).** The test generator for quarter-hour
  values counted with `modify('+15 minutes')` in local time and skipped the
  repeated hour of the autumn clock change — the test expected a 24-hour day
  where the meter measures 25. The generator now runs over UTC timestamps.
- **A list kept by hand is a list that goes stale (v3.2.0).** Switching
  between example households created missing stores empty — from its own
  enumeration. The first new store (`ev_sessions`) was missing from it, and the
  charging sessions of the previous household stayed behind. The code now reads
  `BackupService::TOP_POTS`; a mutation check keeps it that way.
- **Stateless sessions need an epoch (v3.2.0).** A signed cookie stays valid
  as long as nothing that is signed along changes. With several people per
  household, a new password would not have signed that person out on their
  other devices. Every person now carries a session epoch that each new
  password raises; the signature includes it.
- **Example data are tests with real questions (v3.2.0).** The household with
  a wallbox and a dynamic offer showed “no market data” although the prices were
  there: the dynamic shadow contract only started its monthly prices at its
  future contract start. No unit test had an offer starting in the future — a
  realistic example household did.
- **Hide, don’t switch off (v3.2.0).** The experience levels cost little
  because they only touch the interface: a minimum level per page
  (`VIEW_LEVEL`), an attribute on the element (`data-min-level`), CSS hides it.
  Calculation, storage and export are the same at every level; hidden form
  fields stay in the form.
- **A legal check is a calculation check (v3.2.0).** The docs said the supplier
  shows the CO₂ costs net, and the code calculated accordingly. § 3 (3)
  CO2KostAufG says “plus the VAT due on this amount” — the amount on the bill is
  gross, and every refund was 19 % too high. Legal statements are now checked
  with source and date before they become a calculation rule.
- **A quarter hour is a local time (v3.3.0).** The series count their 35,040
  slots in UTC, but which month and which time window a quarter hour belongs to
  depends on the installation's time zone. A monthly mean or a module 3 window
  “5 to 8 pm” taken in UTC shifts by two hours in summer.
  `IntervalService::localClock()` works out both once per year from the clock
  changes; the tests use a year with daylight saving time. The other way round,
  a portal file without a time zone names the repeated autumn hour twice with
  the same clock time, and PHP reads both as winter time — the second
  occurrence overwrote the first until the import placed the first one hour
  earlier.
- **A wrapper around a return value stays silent (v3.3.0).**
  `ContractService::resolveForDate()` returns `['contract' => …, 'assumed' => …]`,
  not the contract. `$c['grid_tou'] ?? null` on the wrapper was silently `null` —
  module 3 stayed empty without an error. Only the test with an expected saving
  in cents found it; a test for “key present” would have been green.
- **Side effects only after success (v3.3.0).** The portal import wrote the
  quarter hours first and the daily values afterwards — if the check of the
  daily values failed, the quarter hours stayed behind anyway. The import now
  collects them and writes them only on the paths that end successfully.
- **JSON has no decimal with a zero (v3.3.0).** `10.0` is written as `10` and
  read back as an integer; a strict comparison in a test fell for it.
  `IntervalService::values()` therefore always returns floats.
- **Building in parallel means merging carefully (v3.4.0).** Six packages
  were built in separate working copies. Once, conflict markers stayed in the
  CI file because only the end of the merge output was read. Since then: after
  every merge search the whole repository for markers and check the list of
  unmerged files (`git diff --diff-filter=U`); don't merge translations
  textually but re-apply the package's key file.
- **One formula in two places needs a shared check (v3.4.0).** Self-sufficiency
  is computed by the server and by the explainer; both are checked against the
  same file `tests/fixtures/energy-flows.json`.
- **A deadline of “today” is no deadline (v3.4.0).** Contracts that kept
  running reported a new cancellation deadline every day; calendar and Home
  Assistant showed it as an event. A reminder needs a fixed date or none.
- **Hiding has to work everywhere (v3.4.0).** `.form-grid label
  {display:flex}` overrode the `hidden` attribute; dynamic tariff fields stood
  visibly next to the unit price. One global `[hidden]` rule replaces seven
  single patches.
- **Trusting headers needs a filter in front (v3.4.0).** A user header is only
  as trustworthy as the service that sets it and strips the client's own.
- **A predicate answers one question (v3.5.0).** `hasAdvancePaymentContracts()`
  also decided where special payments exist; water dropped out of both,
  although it has advances and back-payments (GitHub #34). A second question
  gets its own predicate (`hasSpecialPayments()`), and a test pins down how
  the two relate.
- **A new notice needs a window for existing data (v3.5.0).** A full year back,
  “Bill expected” would have flooded almost every installation with “overdue”,
  because hardly anyone had recorded supplier bills. 120 days show what is
  really still pending.
- **New values need their examples in every package (v3.5.0).** A new history
  action and a test “every action in every household” were built in parallel;
  only the merged state showed the contradiction. Run the full suite after
  every merge, not only at the end.
- **A test process is not a request (v3.5.0).** PHPUnit accumulates memory over
  about 1000 tests; the limit for that sits in `phpunit.xml.dist`. Whether a
  request stays below 128 MB is checked by measuring the request itself.
  **Since v3.14.0 every test starts like a request of its own**
  (`tests/unit/Support/TestIsolationExtension.php`): static memos of the app,
  caches of a test class and cycles between services no longer stay around for
  the whole run. A new static memo (a static property that starts empty)
  belongs in the list there; `TestIsolationTest` finds it otherwise, and also
  any `static $x` in a function under `src/`.
- **A visual check in Chromium alone is not enough (v3.5.1).** On the iPad the
  hover stayed after a tap, date fields brought their own width, and password
  fields outside a form confused Safari — Chromium showed none of it. UI
  changes need Safari/WebKit in the check or acceptance on the device; a
  programmatic focus after a choice belongs on the chosen field, not the first.
- **A note inside the app only reaches those who already have it (v3.6.0).** No
  version before 3.6.0 checked for updates; whoever pinned a fixed version
  learns about new ones only via GitHub, update tools or a tag like `:3`. So
  the note came as early as possible, and the tag with it — moving old tags to
  new versions would be no solution.
- **A JSDOM test does not see the focus the way the browser sets it (v3.7.0).**
  The dialogs were meant to focus the first field; in the browser the focus
  landed on “×” — the first focusable element in the document — and even
  overwrote the focus a dialog had set itself. JSDOM has no layout
  (`offsetParent` is always null), so the test saw the intended field. Checking
  focus and visibility needs a layout stand-in in the test
  (`tests/a11y.test.mjs`) and a rule that does not depend on document order.
- **Quadratic run time only shows with lots of data (v3.7.0).** With the demo
  data every view answers in milliseconds. With ten years of daily readings the
  annual report with appendix took 3.4 s, with twenty 12 s: the calculation
  rebuilt the cut days of all contracts for every reading interval, read all
  readings for every contract and all intervals for every period. A
  measurement with a large invented household
  ([measurement](messung-grosse-daten.md)) belongs before any statement about
  the limits of the storage.
- **Switching a verdict off means switching it off in one place (v3.14.0).**
  With days without a price, the overview, the annual report, “To do” and the
  notes still said “back payment” or “credit” after the first step. Only one
  rule that every place asks held the verdict back everywhere.
- **“Old” means the last release (v3.14.0).** A comparison of old against new
  measures against a published state, not against an interim state of the
  build; otherwise the examples in the CHANGELOG do not match what users saw
  before.
- **Physics of its own shows how sensitive an analysis is (v3.14.0).** A sample
  household with a milder measure showed that the before-and-after comparison
  only measures the slope per heating degree day and misses a lower base
  amount.
- **Smooth test data hide a path (v3.14.0).** With the same temperature on
  every day of a month, two paths compute the same; a test that only checks
  the result does not notice which path was taken. The counter-probe from
  v3.7.0 for it stayed green until the test checked the heating model itself.
- **A test run is a user too (v3.14.0).** Every test that opened the app in a
  browser called the weather service, and memos that never bother a single
  request filled the memory over thousands of tests. Tests now start like a
  request of their own, without weather requests (`ET_WEATHER=off`,
  `TestIsolationTest`).
- **Whoever builds the app is just another new user on the first start
  (v3.14.0).** Every test began with data or the sample household; only a
  fresh installation showed that the way to an empty household was missing
  ([#94](https://github.com/Bingerminger/energietracker/issues/94)). The use
  cases now begin at zero, each as a scenario test.
- **One name, four versions (v3.14.0).** The same button had different names
  in the app, the help, the README and the project page, and two versions
  promised something other than what the app did. `OnboardingNamesDocsTest`
  reads the names from the catalogs and looks for them in the docs; a list of
  terms per package belongs before the first text.
- **Every kind of file needs a cache rule (v3.15.0).** Styles without a cache
  rule of their own came from the browser’s storage after an update, although
  the service worker was new. The development server could not show it, only a
  web server with cache headers like the image.
- **One rule in one place (v3.15.0).** The forecast knew whether a household
  heats with its own electricity; the workshop asked separately and came to
  another answer with metered heat. Now both ask the same rule.
- **Two correct parts do not make a correct whole by themselves (v3.15.0).**
  The AI proposal and § 14a in the workshop were each tested on their own;
  together, a proposal without a contract would have switched § 14a off
  silently. Only the merge showed it, and now a test holds the seam.
- **What the page shows, the report has to show (v3.15.0).** The workshop
  report had its own, shorter list of optional values and wrote “missing”
  where the page calculated. Now both read the same list, and a test keeps
  them equal.
- **Slow hardware is a user of its own (v3.15.0).** The workshop search was
  fast on the development machine and many times slower on small hardware.
  Only measuring there showed that a coarse search is needed, and that it has
  to find the same suggestions as the full one.
- **A forecast is not a demand (v3.15.0).** An “additional payment” as large
  as the yearly cost on a new contract without an advance read like a bill.
  Result and forecast now have different words, and without an advance there
  is no balance.
- **A rework is done when everything stays the same (v3.15.0).** The country
  core moved without a single response changing by a byte; every difference
  was a finding, not rounding noise.

---

[← Tests](tests.md) ·
[Compendium index](../README.md)
