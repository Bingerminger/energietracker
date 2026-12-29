# Troubleshooting

[Deutsch](../../betrieb/fehlersuche.md) · **English**

[← Compendium index](../README.md)

Symptom → cause → fix. Questions about using the app are answered in the
[FAQ](../einstieg/faq.md); if none of this helps, the case belongs in the
[GitHub issues](https://github.com/Bingerminger/energietracker/issues) — with the
details from Settings → System → System diagnostics.

---

## Start-up and access

| Symptom | Cause | Fix |
|---|---|---|
| Docker Desktop: the container stays "Created", the interface reports "HTTP 500" or `mounts denied` | The data folder is under your home directory and not shared in Docker Desktop | Share it under Settings → Resources → File sharing — or use a named volume: `-v energietracker-data:/data` ([Docker](docker.md#folder-or-named-volume)) |
| After an update the interface stays at "Loading…" or shows the old version | The browser keeps old modules in its cache | Reload the page; close the installed app completely and reopen it. If it persists, the cache rules are missing on the web server (`AllowOverride None` silences the `.htaccess`) — [Web server](webserver.md) |
| "Not saved. No connection to Energietracker." | The server is not reachable (other Wi-Fi, server off, VPN disconnected) | Check the connection; meanwhile the installed app shows the last state (“Offline: data as of …”). Since v3.1.0 readings in “Meter readings” wait in the queue and are sent later ([Use on your phone](../einstieg/handy.md#the-not-saved-yet-queue)) |
| The app cannot be installed on the phone or shows nothing offline | Opened over `http://`; the service worker and installation need HTTPS | HTTPS through a reverse proxy — [Use on your phone](../einstieg/handy.md) |
| After signing in, the sign-in screen keeps coming back | The session cookie does not arrive (proxy, other host name, embedding) | [Security & network operation](sicherheit.md#8-host-names-and-embedding) |
| Password forgotten | — | Set `"mode"` to `"off"` in `data/auth.json`, or start the Docker container with `ET_AUTH=off`; then set a new password and sign in as “admin” *(v3.15.1: also if “admin” had been deleted)* ([Security](sicherheit.md#3-switching-sign-in-on)) |

## Saving and data

| Symptom | Cause | Fix |
|---|---|---|
| Saving fails, the diagnostics report missing write permissions | The web server user may not write `data/` | Set the permissions ([Installation → Write permissions](installation.md#33-write-permissions)); the diagnostics show which directory is affected |
| After “View a sample household” your own data is not visible | The sample household stands in its place; the app saved the state before | In the bar at the bottom **“Leave”** → **“Back to before”**. If the bar (sample from a version before v3.14) or that way is missing: Settings → Data and backup → Stored backups → choose **“Restore…”** on the backup “before sample household” ([Start over](../einstieg/tutorial-neu-anfangen.md)) |
| A meter cannot be deleted, “still has readings” | Readings, deliveries, contracts or bills belong to it | In the dialog **“Delete meter with its data”** (with a backup first); a meter with sub-meters only once the sub-meters are detached |
| A backup import is rejected | The file is not a backup in format 3.0 or is damaged; the preview names the places | Check the file. Since v3.4.0 an old v0.9.0 backup can only be read by v3.3.0: import it there, then update. The import rejects identifiers with control characters, quotes or angle brackets (v3.4.0). *(v3.14.0)* **Entries without their meter or group** (finding “refers to a meter or group that does not exist”, for example deliveries to a tank replaced long ago) are no longer a reason, nor are **values by older rules** (for example a reading in the year 0150, a note as an object, a due day of 40): from v3.14.0 the app restores them as saved, the preview names them as a notice. v3.13 rejected such a backup, even its own: update to v3.14.0 and restore again. Errors of form stay rejected (an entry that is not an object, a missing mandatory part, a duplicate identifier) |
| “The receipt “…” is damaged and missing from new backups” (“To do”, after “Save backup”) or `checks.attachments` in `/api/health` | *(v3.15.1)* The file of the receipt on disk no longer matches what was filed (power cut while writing, a full or faulty storage medium). Everything else is in the backup. Up to v3.15.0 the app wrote the receipt into the backup, and the whole backup could not be restored (finding “receipt … does not match its checksum”) | Delete the receipt under “Documents” and file it again. Or restore an older backup in which it is intact: it replaces the file, but also sets **all other data** back to its state. Then check the storage medium |
| Response `413` “The request is too large” | Since v3.4.0 the app checks the size before reading: routes reachable without sign-in (ingest, sign-in) at most 1 MB, backup import, receipts and imports 256 MB, everything else 8 MB; nginx in the Docker image the same | Restore a large backup under Settings → Data and backup (the import may be large); your own reverse proxy needs the same limit for these routes — [Size limits](sicherheit.md#12-size-limits-and-write-lock-v340) |
| Response `503` “Another write is in progress” | Another write (e.g. a large backup import) holds the write lock for more than 15 seconds (v3.4.0) | Try again after a few seconds; the response names the wait in `Retry-After` |
| Sign-in reports “Too many failed attempts” | Since v3.4.0 the lock applies per device (five attempts) and per name (ten), no longer to the whole household | Wait 5 minutes or sign in from another device. Behind a reverse proxy, enter its address in `ET_TRUSTED_PROXIES`, otherwise all devices share one lock |
| Upload of large files aborts, or “The file is too large. … MB at most.” | Limits of PHP (`upload_max_filesize`, `post_max_size`) or nginx (`client_max_body_size`, otherwise `413`). Above `post_max_size` the app answers with `400` and `errors.attachment.size` including the limit (v3.1.0) | Raise the limits; since v3.1.0 the Docker image allows 256 MB (previously 32 MB) — [Upload limits](webserver.md#upload-limits-and-php-memory-v310). Receipts also have their own limits: photo 3 MB, PDF 10 MB |
| Backup import aborts (too large), or “The backup is … MB; this installation accepts at most … MB when uploading” | Since v3.1.0 the receipts are part of the backup; it is larger than the upload limit (PHP `post_max_size`, web server, proxy or ingress). *(v3.15.0)* The app reads the receipts (photos, PDFs) file by file while restoring, they no longer need memory (`memory_limit`); pots and quarter-hour series are read at once as before. Up to v3.14 restoring needed about two and a half times the backup and failed with 128 MB from about 35 MB: update to v3.15.0 | The page “Data and backup” names the limit and warns beforehand. Raise the limits ([limit per installation](webserver.md#upload-limits-and-php-memory-v310), 1 GB in the Docker image), or put the file into `data/backups/` (name like `backup_2026-12-21_120000.json`) and restore it under “Stored backups”, without an upload. For a quick backup of the figures only: `GET /api/backup/export?attachments=0` ([API](../referenz/api.md#snapshots-and-import-v260)) |
| The overview or the annual report ends with error 500 (an internal error with an ID `err_…`), the app's log has “Allowed memory size of … bytes exhausted” for this ID | *(v3.14.0)* Many years of daily values (for example from Home Assistant or an import): the large pages compute every meter over the whole period and need more than `memory_limit` allows | Raise `memory_limit` ([PHP memory](webserver.md#upload-limits-and-php-memory-v310)); the Docker image has 768 MB |
| A reading makes a huge jump | Typo or a meter swap that was not entered | Correct the reading; enter a swap under Household → Meters → Meter swap with the final reading of the old device. The readings table marks such readings "IMPLAUSIBLE" |
| Values from Home Assistant carry "CHECK" | The reading is lower than the previous one (suspected faulty value) | Check and confirm with **“Confirm reading”** in the row — only then does it count |
| “This meter records consumption per period …” (from Home Assistant too) | *(v3.1.0)* The meter records “consumption per period” and takes no readings (`errors.reading.periodMeter`, `errors.ingest.periodMeter`) | Enter a period, or create a separate meter with “Meter readings” for readings ([Heat](../verstehen/15-waerme.md)) |
| “The recording method cannot be changed …” | *(v3.1.0)* The meter already has readings or periods of the current kind (`errors.meter.captureLocked`) | Create a new meter with the desired recording; the old data stays with the old meter |
| The “Tenancy” page is missing | *(v3.1.0)* It only appears with “I live: in a rented home” | Household → Building → Home and hot water ([As a tenant](../anleitungen/mieter.md)) |

## Photos, queue and text recognition *(v3.1.0)*

| Symptom | Cause | Fix |
|---|---|---|
| “The image cannot be read. Please choose another photo.” | The browser cannot open the image format (HEIC in some Android browsers, say) | Take the photo with the camera from the app or save it as JPEG |
| “The storage for receipts is full …” | All receipts together reach `attachments_max_mb` (default 500 MB) | Raise the limit under Settings → Data and backup → Receipts or remove old photos (readings table → thumbnail → “Remove photo”; the file goes after 24 hours) |
| A reading stays under “Not saved yet” | No network, the server does not answer, the sign-in has expired — or the entry shows a conflict or “Not saved: …” | Check the connection and “Send now”; sign in; settle a conflict with “Replace” or “Keep existing”, correct a rejected reading with “Edit” ([Use on your phone](../einstieg/handy.md#the-not-saved-yet-queue)) |
| Readings recorded offline are gone | The queue lives in the device's browser; Safari may delete the data of websites that are not installed after seven days without use; clearing the website data in the browser empties it too | Put the app on the home screen and open it again with a connection soon |
| Text recognition: “cannot be reached”, “did not answer within … seconds”, “not an address in the home network” | The service cannot be reached, is too slow, or the address is outside your own network | [Text recognition in the home network → If something does not work](../anleitungen/texterkennung.md#if-something-does-not-work) |
| Text recognition with a long time limit ends without a message from the app (`504`) | The web server waits less than `ocr_timeout_s`. Since v3.1.0 the Docker image waits up to 310 s (previously 120 s) | Set your own web server or reverse proxy above 300 s (`fastcgi_read_timeout`, [Web server](webserver.md#upload-limits-and-php-memory-v310)) or lower the time limit |

## Calculating and display

| Symptom | Cause | Fix |
|---|---|---|
| No costs | No contract with a unit price for the period | Create a contract ([Annual bill](../anleitungen/jahresabrechnung.md)) |
| Gas in kWh differs from the bill | Only the default factor 11.5 is entered, or a period is missing | Enter volume correction factor and calorific value per period; Check a bill shows the sections |
| Balance differs from the bill | Billing date, a missing refund or back-payment, a missing factor, an estimated reading | [Enter and check the annual bill](../anleitungen/jahresabrechnung.md#5-compare-the-balance) |
| Analysis, weather adjustment or forecast empty | Too little data: 12 months with at least 8 usable points, anomalies from 5 months; or no temperatures | Keep reading; sync temperatures under Connections → Weather data |
| No temperatures, the sync fails | No location set, or the server cannot reach `archive-api.open-meteo.com` or `api.open-meteo.com` (firewall, proxy) | Search for and take over the place; allow outgoing HTTPS connections from the server to Open-Meteo — or import temperatures as CSV |
| “Open-Meteo reports too many requests from this internet connection. Next attempt on … at …” *(v3.14.0)* | Open-Meteo limits the requests per internet connection, for example when several installations on the same connection sync | Wait: until the time shown the app does not ask, afterwards it tries again by itself. Until then import temperatures as CSV |
| “Weather requests are switched off on this server (ET_WEATHER=off).” *(v3.14.0)* | The operator set `ET_WEATHER=off` (also `0`, `false`, `no`); the app then never asks Open-Meteo, not even for the place search | Remove the variable from the environment and restart the app, or import temperatures as CSV and enter latitude and longitude by hand |
| “Load from SMARD” reports an error *(v3.1.0)* | The server reaches neither `www.smard.de` nor *(v3.15.0)* the fallback source `api.energy-charts.info` (firewall, proxy, no curl in PHP), or both currently return no values | Try again later; allow outgoing HTTPS connections to both — or import the download from smard.de as a file (“Import file”) |
| “… reports too many requests. Try again from …” *(v3.15.0)* | SMARD or Energy-Charts answered with 429 (Energy-Charts allows 2 requests per minute). Until the time given, the app does not ask that source | Tap again at the time given; what is already loaded stays, and only the gaps are fetched |
| “Fetching wholesale prices is switched off on this server (ET_MARKET_PRICES=off).” *(v3.15.0)* | The operator set `ET_MARKET_PRICES=off` (also `0`, `false`, `no`) | Remove the variable from the environment and restart the app, or import monthly means as a file |
| Degree days seem too high or too low | The location is still the country default | Set your own place under Connections → Weather data; a note shows when the default is in use |
| No efficiency class | No whole year (360 covered days), no floor area, or a country without a scale | Floor area under Household → Building; see the [FAQ](../einstieg/faq.md#why-is-the-efficiency-class-missing) |
| Numbers or dates in the wrong format | Language or country do not fit | Settings → Region and language |
| Umlauts missing in the PDF annual report | The PHP extension `iconv` is missing | Install `iconv`; the report also works without it, with simplified umlauts |
| PDF or CSV in another language than the app | Downloads are produced in the default language of the installation; since v3.1.0 the app shows the language of the device | Change the default language under Settings → Region and language — or use the print view of the annual report, which follows the device |
| CSV opens in Excel in one column or with wrong numbers | CSV format 1 (semicolon, decimal comma) in an Excel that expects a comma and a decimal point | Settings → Data and backup → Data export: choose "Spreadsheet (…, recommended)", the spreadsheet in the default language ([CSV formats](../referenz/api.md#csv-formats-v310)) |
| CSV import reports "month above 12" | A date with the month before the day (US style `01/15/2026`); the app does not reinterpret it | Write the date as `DD.MM.YYYY`, `DD/MM/YYYY` or `YYYY-MM-DD` |

## Inbox *(v3.14.0)*

| Symptom | Cause | Fix |
|---|---|---|
| “The app may not write in the folder …”, files in the watched folder do not arrive | The app’s user lacks write access in the folder or in `übernommen/` or `fehler/`; without it the app reads nothing from the folder | Give write access ([Write access in the folder](../anleitungen/posteingang.md#write-access-in-the-folder-v3140)); for Home Assistant with “Samba share” see there |

More in the [inbox guide → If something does not work](../anleitungen/posteingang.md#if-something-does-not-work).

## Home Assistant

| Symptom | Cause | Fix |
|---|---|---|
| `401` on push | Wrong or revoked token — or Apache does not pass the `Authorization` header on to PHP | Generate a new token; with Apache check that the shipped `.htaccess` applies |
| `400` "No meter found for … (neither as alias nor as ID)" | Alias or meter ID is wrong, or the utility in the URL does not match | Check the alias under Connections → Home Assistant → Assign meters |
| Values arrive, but in the wrong unit | Home Assistant delivers kWh, the meter counts m³ (or the other way round) | [The units must match](../anleitungen/home-assistant.md#important-the-units-must-match) |

More in the [troubleshooting of the Home Assistant guide](../anleitungen/home-assistant.md#troubleshooting).

## Finding out more

- **Diagnostics:** Settings → System → System diagnostics — version, schema,
  data directory, write permissions, number of meters and readings.
- **Health:** `GET /api/health` reports `ok`, `degraded` or `error` (then with
  HTTP 503).
- **Log:** Docker: `docker logs energietracker`; more detail with
  `ET_LOG_LEVEL=debug`. A `500` names an error ID, the same one is in the log
  ([Security → Logging](sicherheit.md#10-logging-and-troubleshooting)).

---

[← Compendium index](../README.md)
