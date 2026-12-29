# Connecting Energietracker with Home Assistant

**English** · [Deutsch](../../anleitungen/home-assistant.md)

**Which function works together with Home Assistant** is in [Feature list: What Energietracker can do](../referenz/funktionsliste.md).

> **Goal:** Home Assistant (HA) reads your smart meters automatically and sends
> the meter readings to Energietracker. You no longer maintain values by hand —
> Energietracker handles contracts, cost calculation and forecasts, while HA
> quietly delivers the data in the background.

This guide describes the interface that Energietracker itself provides (since Energietracker **v1.9.0**,
feature F1009).

> [!WARNING]
> **Beware of circulating forum guides.** There is a popular but
> **technically wrong** guide (AI-generated) that describes `POST /api.php` with
> a `{"action":"add_reading", "value":…, "timestamp":…}` and a token from
> `settings.json`. **None of that exists in Energietracker** — a `timestamp`
> field exists only in `POST /api/ingest` (since v3.3.0, step 3). Use only the
> interface described here.

---

## Overview: how the connection works

```
┌─────────────────┐   daily push          ┌────────────────────┐
│  Home Assistant │  ──────────────────▶  │   Energietracker   │
│  (smart meter)  │   POST /api/ingest    │  contracts · costs │
│                 │   Bearer token        │  forecasts · UI    │
│                 │  ◀──────────────────  │                    │
│  sensors        │   GET /api/summary    │                    │
└─────────────────┘   hourly              └────────────────────┘
```

1. Generate an **API token** in Energietracker (once) → protects the push.
2. Give each meter an **alias** (e.g. `stromzaehler_haus`).
3. In HA, create a **REST command** + an **automation** that sends the meter
   readings at midnight.
4. Optional (since v3.1.0): **values back** — REST sensors show balance,
   forecast and days since the last reading in Home Assistant
   ([step 5](#step-5--values-back-to-home-assistant)).
5. Optional (since v3.9.0): **notifications**. Energietracker reports due
   appointments, deadlines, warnings and new documents to Home Assistant by
   itself ([step 6](#step-6--notifications-to-home-assistant-v390)), plus the
   [“To do” sensor](#to-do-sensor-v390).

**Privacy:** none of this leaves your home network unless you set it up that
way yourself (for example a Home Assistant address outside it, through remote
access). Energietracker only contacts the address you enter.

All steps can be prepared directly in Energietracker under
**Connections → Home Assistant** (including
copy-and-paste YAML).

Where does Energietracker run? With **Home Assistant OS**, as an app right
inside Home Assistant (next section). If it already runs as a Docker
container, on a NAS or a web server ([Installation](../betrieb/installation.md)),
continue with [step 1](#step-1--generate-an-api-token).

---

## As an app in Home Assistant OS

*New since v3.5.0.* With Home Assistant OS (or Supervised), Energietracker
runs as an app (formerly “add-on”) inside Home Assistant — no Docker host of
your own, an entry in the sidebar and sign-in with your Home Assistant users.
The app uses the same image as the Docker installation; its version is the
Energietracker version. *(v3.14.0)* It is no longer marked experimental;
feedback from real installations remains welcome
([issues](https://github.com/Bingerminger/energietracker/issues)).

**Installing**

In one click: [Add the repository to Home Assistant](https://my.home-assistant.io/redirect/supervisor_add_addon_repository/?repository_url=https%3A%2F%2Fgithub.com%2FBingerminger%2Fenergietracker-ha) — opens your Home
Assistant instance with the dialog and the address
`https://github.com/Bingerminger/energietracker-ha`. By hand:

1. Add the app repository: in Home Assistant, open the app store under
   **Settings → Apps**, choose **⋮ → Repositories** and enter
   `https://github.com/Bingerminger/energietracker-ha`. Or with one click:
   [add the repository to Home Assistant](https://my.home-assistant.io/redirect/supervisor_add_addon_repository/?repository_url=https%3A%2F%2Fgithub.com%2FBingerminger%2Fenergietracker-ha).
2. Install **Energietracker** and start it.
3. On the app’s info page, switch on **“Show in sidebar”**: after installing,
   the switch is off. **“Auto update”** is recommended there too: then every
   new version arrives by itself. In the app, Settings → Display and reminders
   therefore shows this note with a link to the app’s info page instead of
   “Tell me about new versions” *(v3.14.0)*.
4. **Energietracker** appears in the sidebar. The first person to open it
   manages the installation.

**What the app sets** (excerpt from its `config.yaml`):

```yaml
image: ghcr.io/bingerminger/energietracker   # the same image as with Docker
arch: [aarch64, amd64]
init: false            # the image's start script is PID 1
ingress: true
ingress_port: 80       # nginx in the image
ingress_stream: true   # uploads above 16 MiB (backups with receipts)
ports:
  80/tcp: null         # direct port off
homeassistant_api: true   # v3.9.0: notifications through the Supervisor
map:
  - type: share        # v3.9.0: folder /share for the inbox
    read_only: false
environment:
  ET_DATA_DIR: "/data"
  ET_AUTH: "proxy"
  ET_TRUSTED_PROXIES: "172.30.32.2"
  ET_INBOX_DIR: "/share/energietracker/posteingang"
```

**Differences from running it with Docker**

| | App in Home Assistant OS | Docker |
|---|---|---|
| Opening | sidebar (Ingress) | own address and port |
| Sign-in | Home Assistant users, fixed | off, password or proxy — your choice |
| Roles | whoever opens it first manages it; everyone after that is a member | depends on the sign-in |
| Offline entry, install as phone app | no — the page belongs to Home Assistant | yes |
| Data | the app’s storage (`/data`), included in Home Assistant backups | volume or folder |
| Inbox folder *(v3.9.0)* | `/share/energietracker/posteingang` (share “share”) | `posteingang/` in the data directory |
| Notifications *(v3.9.0)* | through the Supervisor, no further setup | webhook or address with token |
| Updates | as an app update in Home Assistant, recommended with “Auto update” | new image tag; optionally “Tell me about new versions” |
| Environment variables | set by the app | all `ET_*` |
| Log | the app’s “Log” tab | `docker logs` |

Every Home Assistant user sees the sidebar entry; you change roles under
Settings → Access and security. A person is kept by the ID of the HA user, so renaming the
user in Home Assistant does not create a new one. The image’s health check
(`/api/health`) is also the app’s monitoring: with “Watchdog” on, Home
Assistant restarts it when the check fails. Since v3.10.0 the app ends when
nginx or php-fpm inside the image fails (up to v3.9 `supervisord` restarted the
service inside the container); it then comes back through the watchdog. So keep
it switched on.

**Readings from Home Assistant into the app.** Steps 1 to 5 below apply
unchanged; only the address differs: Home Assistant reaches the app inside its
own network at `http://<host name of the app>` (port 80, no Ingress), for
example `http://1a2b3c4d-energietracker`. The templates under Connections →
Home Assistant fill in the right name. Because
sign-in is on, the push needs a **token** (step 1) and the sensors a **read
key** (step 5).

**Moving from a Docker installation.** In the old installation, download the
backup under Settings → Data and backup → Backup and restore and restore it in the
app at the same place (*v3.15.0:* up to 1 GB, through Ingress as well; up to v3.14 at most 256 MB).
Persons, token and keys are not part of the backup: create the token and read
key again in the app and change the address in the `rest_command` and the
sensors. The app must not be older than the installation the backup comes
from.

**Direct port (optional).** Off by default. If devices outside Home Assistant
should reach the app (a push from another machine, a calendar subscription on
your phone), open a port in the app under Configuration → Network, for
example `8095`. The app knows no person there: the push needs its token, the
calendar its key; the interface stays in the sidebar. Under Ingress,
“Subscribe in your calendar” gives the address inside Home Assistant’s network
([Calendar](kalender.md)) — for a phone, replace the start up to `/api.php`
with `http://<Home Assistant address>:8095`.

**Supplier mail into the inbox *(v3.9.0)*.** Since v3.9.0 the app mounts
Home Assistant’s share `/share`. The
[watched folder](posteingang.md#watched-folder) is
`/share/energietracker/posteingang` there; the app creates it at start. With
the “Samba share” app it appears on the network as
`\\<Home Assistant address>\share\energietracker\posteingang`. A PDF you put
there is in the inbox within five minutes at most (the app reads the folder
after requests, and the health check asks every 30 seconds). *(v3.14.0)* The
app reads and moves files that come through “Samba share”. **Do not create a
folder there over the network:** it then belongs to `root`, the app cannot
write in it and reads nothing from the folder until it can; the inbox says so
([write access in the folder](posteingang.md#write-access-in-the-folder-v3140)). Other ways:
**email** through Home Assistant’s IMAP integration ([below](#supplier-mail-by-email))
and the **shortcut** from the iPhone or iPad through an enabled direct port
([shortcut](posteingang.md#with-a-shortcut-from-the-iphone-or-ipad)).

**Notifications *(v3.9.0)*.** The app may talk to Home Assistant through the
Supervisor (`homeassistant_api: true`). Under Connections →
Notifications, “Send notifications” is all it takes
([step 6](#step-6--notifications-to-home-assistant-v390)). Through this access
the app acts towards Home Assistant with the rights of an administrator (as
Home Assistant’s documentation puts it); it only calls the action set for
notifications.

Everything else that applies under Ingress is listed under
[Running under Home Assistant Ingress](#running-under-home-assistant-ingress).

---

## Step 1 — Generate an API token

1. Open Energietracker → **Connections** → **Home Assistant**
   (tab “Connect”).
2. Click **"Generate token"**. The token is shown **only once** — copy it
   immediately and store it safely (e.g. in the HA secrets).
3. The token protects **only** the push endpoint `/api/ingest`, not the rest of
   the app. As long as none is set, the push accepts values without a token
   (intended for the home network only). **Once a token exists, HA must send it
   along** — otherwise the endpoint responds with `401`.
4. **With sign-in switched on** (Settings → Access and security → "Sign-in & access", since
   v2.6.0) the token is **mandatory**: without a token the push then rejects
   every value. The app itself is protected by sign-in — see
   [Security & network operation](../betrieb/sicherheit.md).

> The token is stored server-side only as a **hash** (in `data/auth.json`), never
> in clear text and not in the normal settings. If you lose it, simply generate a
> new one (the old one then becomes invalid).
>
> Since v2.6.0 the card shows when a value last arrived with the token
> (accurate to the hour) — the first question when troubleshooting.

---

## Step 2 — Assign meter aliases

HA should not address the meters via cryptic internal IDs (`m_strom_main`).
Instead, give each meter an **alias**:

- In **Connections → Home Assistant → Assign
  meters**, enter an alias per meter (e.g. `stromzaehler_haus`,
  `gaszaehler_wohnung`) and **save**.
- Allowed are 1–64 characters from letters, digits, `_`, `.`, `-`.
- The alias must be unique within a utility.

The ingest endpoint accepts both the alias and the internal ID — the alias is
just the more convenient, readable variant.

---

## Step 3 — REST command in Home Assistant

In the `configuration.yaml` (adjust the URL — the ready-made snippet with the
right address is also in the settings, ready to copy):

```yaml
rest_command:
  energietracker_push:
    url: "http://YOUR-ENERGIETRACKER-IP:8080/api.php/api/ingest"
    method: POST
    headers:
      Authorization: !secret energietracker_auth   # whole value from secrets.yaml, including “Bearer”
      Content-Type: "application/json"
    # float without a default: if the sensor is unavailable the push fails instead of recording 0.
    payload: >
      {
        "utility": "{{ utility }}",
        "meter": "{{ meter }}",
        "value": {{ states(sensor_entity) | float }},
        "date": "{{ now().strftime('%Y-%m-%d') }}",
        "day": "midnight",
        "timestamp": "{{ now().isoformat() }}"
      }
```

> **Path note:** `…/api.php/api/ingest` always works. In the Docker image, with
> nginx following `docker/nginx.conf` and *(since v3.13.0)* with Apache and the
> bundled `.htaccess`, `…/api/ingest` works too. If Apache lacks the module
> `mod_rewrite`, only `…/api.php/api/ingest` works.

Token in `secrets.yaml` — the **whole** header value, including `Bearer`:

```yaml
energietracker_auth: "Bearer et_your_copied_token"
```

> **Why like this?** In Home Assistant, `!secret` only works as a complete YAML
> value. Inside `"Bearer !secret energietracker_token"` (as this guide said up to
> v2.5.2) it is plain text — Energietracker receives the string literally and
> answers `401`.

> [!WARNING]
> **Did you copy the template before v2.5.3?** Then your config contains
> `| float(0)`. Please remove it (`| float`) and add the condition from step 4.
> `float(0)` turns an unavailable sensor into a meter reading of **0**; the next
> real reading then counts as the consumption of a single day and distorts
> costs, balance and forecast.

---

## Step 4 — Automation (daily push)

```yaml
alias: "Energy: send meter readings to Energietracker"
description: "Sends the meter readings at midnight for contract & cost upkeep"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  # Only send when the sensor has a value. Right after a restart it is briefly “unavailable”.
  - if:
      - condition: template
        value_template: "{{ has_value('sensor.stromzaehler_total_kwh') }}"
    then:
      - action: rest_command.energietracker_push
        data:
          utility: "strom"
          meter: "stromzaehler_haus"
          sensor_entity: "sensor.stromzaehler_total_kwh"
  - if:
      - condition: template
        value_template: "{{ has_value('sensor.gaszaehler_total_m3') }}"
    then:
      - action: rest_command.energietracker_push
        data:
          utility: "gas"
          meter: "gaszaehler_haus"
          sensor_entity: "sensor.gaszaehler_total_m3"
mode: single
```

> **At 0:00 with today’s date** *(v3.15.0)*: Energietracker reads the reading of a
> day as the reading at the **start** of the day, as the bill does. The push at
> midnight is exactly that reading; with `"day": "midnight"` Energietracker also picks
> the push closest to midnight (window 22:00 to 02:00,
> [API reference](../referenz/api.md#reading-at-midnight-day-midnight-v3150)).
> **Please switch if you took the template before v3.15.0:** time from 23:55 to
> 00:00 and in the REST command insert the line `"day": "midnight",` after the
> `date` line. With 23:55 the reading from the end of a day landed on that day;
> every month thus got the first day of the next. Older readings stay as they are;
> on the day you switch, Energietracker spreads the consumption over two days,
> nothing is lost.

> **The condition is part of it.** If a sensor is unavailable right now (HA
> restart, radio dropout at midnight), the automation skips that meter for today —
> the others keep running. A skipped day costs nothing: Energietracker spreads
> consumption linearly between two readings anyway. A wrong reading, on the other
> hand, distorts everything until someone finds it. The settings generate this
> automation ready-made from your aliases.

> **Idempotent:** A repeated push on the same day (e.g. a manual test + the
> automation) creates **no** duplicate — Energietracker updates the existing daily
> value (upsert per meter & date). With `"day": "midnight"` only a push between
> 22:00 and 02:00 counts as the reading of a day; a test in the afternoon only feeds
> the quarter hours (`"status": "outside_window"`).

> **Sample household loaded?** *(v3.14.0)* Then Energietracker accepts the
> reading with `202` and `"status": "held"` and holds it back for your own home;
> it does not appear in the sample household. **“Leave the sample household”**
> → **“Back to before”** enters the held readings in your home; **“Start empty”**
> lets them go (the backup made on the way keeps them). More in the
> [API reference](../referenz/api.md#example-households-v320).

### Quarter hours: additionally every 15 minutes *(v3.3.0)*

Since v3.3.0 the template from step 3 also sends `timestamp` — the moment of
the reading with time zone (`{{ now().isoformat() }}`). If readings come often
enough, Energietracker spreads the difference to the previous reading over the
quarter hours in between, by share of time. [Valuing flexibility](flexibilitaet.md)
calculates with that: when consumption happened and at what wholesale price.
For this a second automation sends every 15 minutes; the daily one above stays
as it is:

```yaml
alias: "Energy: electricity per quarter hour to Energietracker"
description: "Sends the meter reading with a timestamp every 15 minutes"
triggers:
  - trigger: time_pattern
    minutes: "/15"
actions:
  - if:
      - condition: template
        value_template: "{{ has_value('sensor.stromzaehler_total_kwh') }}"
    then:
      - action: rest_command.energietracker_push
        data:
          utility: "strom"
          meter: "stromzaehler_haus"
          sensor_entity: "sensor.stromzaehler_total_kwh"
mode: single
```

- **Only electricity meters** (and the battery meters under PV generation)
  belong in it: only they are evaluated by the Flexibility page. Meters of their
  own for the heat pump and the wallbox tell the most.
- *(v3.15.0)* With `"day": "midnight"` from step 3 only the push closest to
  midnight becomes the reading of the day (usually the one at 00:00); the others
  only feed the quarter hours (`"status":"kept"` or `"outside_window"`). Without the
  line, as up to v3.14, each push updates the day’s reading and the last one at
  23:45 wins. The response additionally names `intervals`, the number of quarter
  hours the reading touched.
- **Nothing is spread** for the first reading with a timestamp, for a reading
  that is not newer than or lower than the previous one, and after a gap of more
  than six hours — the reading then counts as a new start. The daily push alone
  therefore gives no quarter hours.
- **A lower reading on the same device is a suspect** *(v3.14.0 also on the
  same day)* and does not count at all: the previous reading stays the
  reference, the next correct reading spreads only its own consumption. A lower
  reading is a new start after a meter replacement or a rollover, and when the
  reference is from another day and more than six hours old
  ([falling values](#falling-values-since-v260)).
- Without `date`, the day of the timestamp in the installation’s time zone
  applies.
- **Copied the template before v3.3.0?** Then the line `"timestamp"` is
  missing: put a comma after the `date` line and add
  `"timestamp": "{{ now().isoformat() }}"`. Without a timestamp everything works
  as before, just without quarter hours.

---

## Step 5 — Values back to Home Assistant

> **Without YAML:** the [integration from the Marketplace (formerly HACS)](#integration-from-the-marketplace-formerly-hacs-v3120) creates these sensors itself.

Since v3.1.0 it also works the other way round: Energietracker calculates
balance, forecast and due dates, Home Assistant shows them and reacts to them.
The source is `GET /api/summary` — one request for all sensors; the fields are
in the [API reference](../referenz/api.md#get-apisummary-v310).

The settings generate the block ready-made from your meters (card
**“Step 5 · Values back into Home Assistant”**): per meter the forecast of the
next twelve months and the days since the last reading, plus the balance for
meters with a contract. For an electricity meter it looks like this — into
`configuration.yaml`:

```yaml
rest:
  - resource: "http://YOUR-ENERGIETRACKER-IP:8080/api.php/api/summary"
    scan_interval: 3600   # once an hour is enough
    headers:
      Authorization: !secret energietracker_read   # only needed if sign-in is enabled
    sensor:
      - name: "Electricity – Balance"
        unique_id: energietracker_strom_m_strom_1a2b3c4d_balance
        value_template: "{{ value_json.data.meters | selectattr('key', 'eq', 'strom.m_strom_1a2b3c4d') | map(attribute='contract.balance', default=none) | first }}"
        device_class: monetary
        unit_of_measurement: "EUR"
        json_attributes_path: "$.data.meters[?(@.key == 'strom.m_strom_1a2b3c4d')].contract"
        json_attributes:
          - projected_end_balance
          - projected_end_balance_total
          - projected_end_range_total
          - measured_balance
          - measured_until
      - name: "Electricity – Forecast 12 months"
        unique_id: energietracker_strom_m_strom_1a2b3c4d_forecast_12m
        value_template: "{{ value_json.data.meters | selectattr('key', 'eq', 'strom.m_strom_1a2b3c4d') | map(attribute='forecast_12m.value', default=none) | first }}"
        device_class: energy
        unit_of_measurement: "kWh"
      - name: "Electricity – Days since reading"
        unique_id: energietracker_strom_m_strom_1a2b3c4d_days_since_reading
        value_template: "{{ value_json.data.meters | selectattr('key', 'eq', 'strom.m_strom_1a2b3c4d') | map(attribute='days_since_reading', default=none) | first }}"
        device_class: duration
        unit_of_measurement: "d"
```

- **`key`** is `<utility>.<internal meter ID>` (not the alias) — the template
  from the settings fills it in correctly. `m_strom_1a2b3c4d` is only an example
  here: every meter gets its own ID when it is created, so take your keys from
  the template. The `unique_id` is derived from it
  and stays stable as long as the meter does.
- **`scan_interval: 3600`**: the values change at most with a new reading; once
  an hour is enough. The response may be cached for five minutes.
- **Balance** has the sign of the API: positive = additional payment, negative =
  credit (for PV feed-in: positive = payout). The unit `EUR` stands for the
  currency of your settings. *(v3.15.0)* For the feed-in with an advance plan at
  the contract, the balance is the outstanding amount (remuneration minus the
  grid operator’s advances), no longer the whole claim; positive means something
  follows with the settlement, negative means the grid operator asks for money
  back ([PV, section 13a](../verstehen/12-pv.md#13a-the-grid-operators-advance-plan-v3150)).
- *(v3.10.0)* **Expected at billing as attributes:** the balance sensor carries
  two attributes from the contract of its meter. `projected_end_balance` is the
  expected balance of the current contract at the next bill, as before.
  `projected_end_balance_total` is the amount the balance card shows: if one
  bill settles several contracts (a tariff change with the same supplier), the
  sum of their expected balances, otherwise the same value as
  `projected_end_balance`. The state of the sensor stays the balance so far;
  existing automations keep working. In a template:
  `{{ state_attr('sensor.electricity_balance', 'projected_end_balance_total') }}`.
  Templates copied before v3.10.0 have no attributes; adding the lines
  `json_attributes_path` and `json_attributes` is enough.
- *(v3.10.0)* **Which balance is which:** the sensor’s **state** is the balance
  **up to today**, with the days since the last reading estimated (like the
  second line “Estimated up to today” on the card). `measured_balance` is the
  measured balance at the last reading on the day `measured_until`, like
  “Balance on …” or “Current balance” on the card (the sum when one bill settles
  several contracts). If the estimate is uncertain, the card shows only a range
  under “Expected at settlement”; it is then in `projected_end_range_total`
  (`[from, to]`, otherwise empty); `projected_end_balance_total` is then just a
  single value of the estimate, the range is what counts.
- *(v3.10.0)* **Limits of the attributes:** the path in `json_attributes_path`
  has *(since v3.13.0)* been checked in a running Home Assistant 2026.11: the
  attributes arrive and match `/api/summary`. Without a current contract Home
  Assistant logs a warning “JSON result was not a dictionary” on every update;
  the sensor’s state stays correct.
- A sensor shows “unknown” when the value does not exist — for example without a
  current contract or before the forecast has enough data.
- *(v3.4.0)* **Done items do not count:** `agenda.due`, `agenda.overdue` and
  `agenda.next` leave out notices that were ticked off or cleared by
  themselves; `contract.cancel_by` is empty when a follow-on contract continues
  without a gap or the contract can be cancelled at any time (up to v3.3 it
  then said “today” every day). Readings from Home Assistant only appear in the
  history (“Home Assistant”) when the reading was due —
  [Ticking off notices](hinweise-erledigen.md).

**With sign-in switched on**, Home Assistant needs an API key with scope
**“Read”** to read (Connections → Keys → “API keys for scripts”). The ingest
token from step 1 does not work for this. Into `secrets.yaml`, again the whole
header value:

```yaml
energietracker_read: "Bearer etk_…"
```

Without sign-in, leave out the two lines `headers:` and `Authorization: …` —
otherwise Home Assistant complains about the missing secret.

**Dashboard card** (card “Entities”, in the card editor “Code editor”):

```yaml
type: entities
title: Energietracker
entities:
  - entity: sensor.electricity_balance
  - entity: sensor.electricity_forecast_12_months
  - entity: sensor.electricity_days_since_reading
```

Home Assistant builds the entity IDs from the name; check them under
Settings → Devices & services → Entities.

**Automation “Cancellation deadline in 30 days”.** It needs a fourth sensor,
appended under `sensor:` in the block above:

```yaml
      - name: "Electricity – Days to deadline"
        unique_id: energietracker_strom_m_strom_1a2b3c4d_days_to_cancel
        value_template: "{{ value_json.data.meters | selectattr('key', 'eq', 'strom.m_strom_1a2b3c4d') | map(attribute='contract.days_to_cancel', default=none) | first }}"
        unit_of_measurement: "d"
```

And the automation:

```yaml
alias: "Energietracker: cancellation deadline in 30 days"
triggers:
  - trigger: numeric_state
    entity_id: sensor.electricity_days_to_deadline
    below: 31
    above: 0
actions:
  - action: persistent_notification.create
    data:
      title: "Electricity: cancellation deadline"
      message: >-
        {{ states('sensor.electricity_days_to_deadline') }} days left until the
        last day to cancel. Time to compare offers.
mode: single
```

It fires once when the value drops below 31. If you prefer to see deadlines in
your calendar: [Subscribe in your calendar](kalender.md).

---

## Step 6 — Notifications to Home Assistant *(v3.9.0)*

Energietracker reports to Home Assistant by itself. You do not have to open it
for that, and you do not build an automation for each deadline
([#36](https://github.com/Bingerminger/energietracker/issues/36)).

**What is reported** (each line can be switched on and off):

| Event | When |
|---|---|
| Appointments | as soon as an appointment is due (maintenance, calibration, “Report meter reading”), once more when it becomes overdue |
| Deadlines and other items from “To do” | notice periods, end of contract, price increase, due readings, expected bills, planning a delivery and every other item the “To do” list shows; once more when an item becomes urgent |
| Warnings | recommendations at the level warning or urgent, for example a month far above the expectation. What is already an item in “To do” does not come twice |
| New documents in the inbox | right after they arrive, whichever way (browser, shortcut, email, watched folder). Several in quick succession come in one message |

**When:** Energietracker checks appointments, deadlines and warnings once a
day from the time set (default 8 o’clock). The app has no schedule of its own:
the check runs after the first request after that time, once the answer is on
its way. In the Docker image and in the app for Home Assistant the health check
asks every 30 seconds. On a web server without Docker the
[“To do” sensor](#to-do-sensor-v390), which asks every 15 minutes, is enough.

- **Each message only once.** Energietracker remembers what it has sent. New
  is an item that becomes due, and one that becomes urgent or overdue.
- **At most five at a time.** If there are more (for example when switching it
  on the first time), four come one by one and the rest in a summary message.
- **Home Assistant not reachable?** Then it tries again after half an hour,
  not with every request.
- **Language:** that of the installation (Settings → Region and language → default for
  everyone), not that of the device.

### Setting up the destination

Connections → Notifications:

| Destination | For | What you enter |
|---|---|---|
| Through the Supervisor | app in Home Assistant OS | nothing, just switch on “Send notifications” |
| Webhook | Docker, NAS, web server; your own automation decides what happens | Home Assistant address and a webhook ID |
| Address and token | Docker, NAS, web server; Energietracker calls an action directly | Home Assistant address and a long-lived token (profile → Security) |

With the Supervisor and the token Energietracker calls an **action**.
`persistent_notification.create` (default) shows the message under
notifications in Home Assistant; a second message about the same item replaces
the first. `notify.mobile_app_<device>` sends it to the Companion app on your
phone. Both take `title` and `message`.

**Foreign text without links or images** *(v3.12.0)*: names of documents and
titles or texts from your data (appointments, meters, suppliers) appear in the
message without line breaks, shortened, and in a form from which Home Assistant
makes no link, no image and no HTML: square and angle brackets become round ones,
an address is not clickable. With the folder or forwarding,
the sender decides the name of a document.

- **“Send a test message”** checks the destination, even before you switch it
  on.
- **Webhook ID and token are secrets.** They are only on the server, not in
  the settings and not in the backup; the card only shows “stored”. After
  restoring a backup on another server you enter them again.
- **Address:** for example `http://192.168.178.10:8123`, without a path. In
  the home network `http://` works. An address outside (remote access to Home
  Assistant) only works with `https://`, otherwise Energietracker refuses.
- *(v3.13.0)* **Does Home Assistant redirect?** If Home Assistant redirects
  the address you entered, for example from `http://192.168.178.10:8123` to
  `http://192.168.178.10`, Energietracker does not follow: it only connects to
  the address you enter. “Send a test message” then names the new address.
  Enter that one. *(v3.14.0)* **“Use the new address”** below the result
  enters it for you and runs the test again. Nothing goes to the new address
  before you click.
- Only admins can change this.

> **What is tested, and what is not (v3.13.0).** All three destinations are
> tested against a mock Home Assistant (requests, secrets, each message once,
> retry, upper limit, language). **Tested in a running Home Assistant** are the
> way through the Supervisor (Home Assistant OS 18.4, the test message arrives
> under notifications) and the webhook with the template below (Home Assistant
> 2026.11, title and text arrive). *(v3.14.0)* **Also tested** is the `/share`
> folder of the Home Assistant app with the “Samba share” app (Home Assistant
> OS 18.4, Supervisor 2026.11): the app reads in and moves a PDF you put there
> over the network. This also holds with the Supervisor switches
> `app_drop_net_raw` and `app_reduced_capabilities` turned on. The app cannot
> write in a folder you create over the network; until it can, it reads nothing
> from it ([write access in the folder](posteingang.md#write-access-in-the-folder-v3140)).
> If something does not arrive,
> “Send a test message” names the reason; reports from real installations are
> welcome.

### HTTPS with your own certificate *(v3.10.0)*

If Home Assistant runs over `https://` with a certificate you issued yourself
(with your own root certificate; experts call this “your own PKI”),
Energietracker does not know its issuer. “Send a test message” then reports
that it does not know the issuer
([#36](https://github.com/Bingerminger/energietracker/issues/36)). Two ways:

**1. Your own root certificate (recommended).** Checking stays on and the
certificates you issued yourself are accepted. The root certificate applies
**in addition** to the usual root certificates; public destinations keep
working.

- **In the app:** Connections → Home network security →
  “Own root certificate (PEM)”. Paste the text of your root certificate file,
  from `-----BEGIN CERTIFICATE-----` to `-----END CERTIFICATE-----`, and save.
  Only the certificate, never the private key (the app refuses it).
- **As a file in the container:** mount the file read-only and name its path
  in `ET_CA_FILE`, for example
  `-v $PWD/my-root-ca.pem:/certs/my-root-ca.pem:ro` and
  `-e ET_CA_FILE=/certs/my-root-ca.pem`. Both ways can be combined.
  With Docker Compose *(v3.11.0, GitHub #36)*:

  ```yaml
  services:
    energietracker:
      image: ghcr.io/bingerminger/energietracker:3
      volumes:
        - ./certs/my-root-ca.pem:/certs/my-root-ca.pem:ro
      environment:
        ET_CA_FILE: /certs/my-root-ca.pem
  ```

  The file must be readable for the user inside the container, for example with
  `chmod 644 certs/my-root-ca.pem`. Mount only the certificate, never the
  private key.
- Settings → System (diagnostics) shows how many own root certificates apply
  and whether the file from `ET_CA_FILE` is readable.

**2. Do not check certificates in the home network (fallback).** Same
section, switch “Do not check certificates in the home network”, off by
default. Your Home Assistant token goes over this connection; without
checking, anyone who gets in between on the network can read it. The switch
only works for addresses in the home network (decided by the resolved
address, such as `192.168.178.10`), never for remote access over the
internet.

**Interim way with 3.9.x.** Until the update, your own bundle helps: a file
with the usual root certificates and your own, mounted read-only at
`/etc/ssl/certs/ca-certificates.crt` in the container.

```bash
docker cp energietracker:/etc/ssl/certs/ca-certificates.crt .
cat ca-certificates.crt my-root-ca.pem > bundle.pem
docker run ... -v $PWD/bundle.pem:/etc/ssl/certs/ca-certificates.crt:ro ...
```

Tested with image 3.9.0: without the bundle “unable to get local issuer
certificate”, with the bundle Energietracker reaches the server with its own
CA, also without root and as a `:ro` mount; public destinations keep working.
The bundle **replaces** the image's list: put it together again after larger
updates. From 3.10.0 on, prefer way 1 and remove the bundle again.

The same settings apply to all connections into the home network:
[text recognition](texterkennung.md), reading in the [inbox](posteingang.md)
with your own service, and [evcc](evcc.md).

**What the message advises.** If the connection fails because of the
certificate, the app says why (decided by the error code, not the wording):

| Message | What to do |
|---|---|
| Issuer not known | Way 1: enter your root certificate |
| Certificate does not match this address | Enter the address as it appears in the certificate, for example the name instead of the IP address. Your own root certificate does not help here. |
| Expired or not valid yet | Renew the certificate, check the clock of both devices |
| Root certificates not readable | Check the file from `ET_CA_FILE` or a mounted bundle: path, content, read permission for the container's user |

### Webhook

1. In Home Assistant, create a new automation, choose “Edit in YAML” and
   paste the template from the card. “Create a new ID” puts a random webhook
   ID in it. The template looks like this:

```yaml
alias: "Energietracker: pass on the notification"
triggers:
  - trigger: webhook
    webhook_id: "energietracker_your_own_id"   # your own ID that cannot be guessed
    allowed_methods:
      - POST
    local_only: true
actions:
  - action: notify.notify   # or notify.mobile_app_… for your phone
    data:
      title: "{{ trigger.json.title }}"
      message: "{{ trigger.json.message }}"
mode: queued
```

2. Enter the same webhook ID in the card, plus the Home Assistant address,
   save and “Send a test message”.

- `local_only: true` only accepts requests from your own network.
- `mode: queued`: if several messages come in quick succession, all go
  through. In mode `single` only the first would run.
- The webhook ID works like a password: whoever knows it can trigger the
  automation. Choose your own that cannot be guessed.
- An answer 200 only means that Home Assistant accepted the request. Whether
  the automation ran is shown in its trace.

What the webhook receives (JSON; in the automation under `trigger.json`):

| Field | Content |
|---|---|
| `title`, `message` | finished text in the installation’s language |
| `event` | `reminder`, `deadline`, `warning`, `document`, `more` (summary message) or `test` |
| `kind` | kind of the “To do” item (`cancel_by`, `reading_due` …), for warnings the category (`anomalie`, `trend` …) |
| `key` | unique key of the message |
| `date`, `severity` | due date and level (`overdue`, `urgent`, `due`, `info`) |
| `items` | for summary messages and documents the single items |
| `href` | *(v3.12.0)* only for a note “Your rights as a customer”: the jump mark in the app, for example `#/todo?art=rec&rec=rights-…`. Append it to the address of your app. The message cannot carry a ready link, because the app does not know its own address; the text therefore names the page |
| `language`, `instance_id`, `sent_at`, `source` | language, ID of the installation, time; `source` is always `energietracker` |

---

## “To do” sensor *(v3.9.0)*

> **Without YAML:** the [integration from the Marketplace](#integration-from-the-marketplace-formerly-hacs-v3120) creates these sensors itself.

`GET /api/todo` returns the “To do” list: how many items are due, how many of
them are overdue or urgent, and the next one. Every due item counts, also a
kind that is added later. Three due readings are three items (the overview
combines them in one line). Since v3.10.0 the sensor also shows what is
coming: how many appointments become due soon and the next appointment with
its date, even if it is not due yet
([#36](https://github.com/Bingerminger/energietracker/issues/36)). The fields
are in the [API reference](../referenz/api.md#get-apitodo-v390).

The template is in the settings under Integrations (card “Set up the Home
Assistant integration”, section “To do” sensor). Into `configuration.yaml`:

```yaml
rest:
  - resource: "http://YOUR-ENERGIETRACKER-IP:8080/api.php/api/todo"
    scan_interval: 900   # every 15 minutes
    headers:
      Authorization: !secret energietracker_read   # only needed if sign-in is enabled
    sensor:
      - name: "Energietracker to do"
        unique_id: energietracker_todo_count
        value_template: "{{ value_json.data.count }}"
        json_attributes_path: "$.data"
        json_attributes:
          - overdue
          - soon
          - next_upcoming
          - items
      - name: "Energietracker next item"
        unique_id: energietracker_todo_next
        value_template: "{{ value_json.data.next.title if value_json.data.next else '-' }}"
      - name: "Energietracker next item due"
        unique_id: energietracker_todo_next_date
        value_template: "{{ value_json.data.next.date if value_json.data.next else none }}"
        device_class: date
      - name: "Energietracker next appointment"
        unique_id: energietracker_todo_upcoming
        value_template: "{{ value_json.data.next_upcoming.title if value_json.data.next_upcoming else '-' }}"
      - name: "Energietracker next appointment on"
        unique_id: energietracker_todo_upcoming_date
        value_template: "{{ value_json.data.next_upcoming.date if value_json.data.next_upcoming else none }}"
        device_class: date
```

- **to do:** the number of due items, plus the attributes `overdue`, `soon`
  (how many appointments become due in the next days, *v3.10.0*),
  `next_upcoming` (the next appointment, *v3.10.0*) and `items` (per item
  `title`, `date`, `kind`, `severity`). The state stays the number of due
  items, so automations on “greater than 0” keep working.
- **next item:** the title of the first item (overdue first, then urgent, then
  by date); “-” when there is nothing to do.
- **next item due:** its date; “unknown” when there is nothing to do.
- **next appointment** *(v3.10.0)*: the title of the next appointment that is
  not due yet (such as “Boiler service” in two days), even if it is further
  away; “-” when there is none in the calendar.
- **next appointment on** *(v3.10.0)*: its date.
- `soon` counts with the same lead time as “due soon” in the app (setting
  `reminder_warn_days_before`, default 14 days).
- With sign-in switched on the sensor needs the read key from step 5
  (`energietracker_read`). Without sign-in, leave out the lines `headers:` and
  `Authorization: …`.

---

## Supplier mail by email

If the mail comes as an email attachment, Home Assistant passes it on to the
inbox through the **IMAP integration**. The integration reports every new mail
as an `imap_content` event, the action `imap.fetch_part` fetches the attachment
(`part_data`, plus `filename` and `content_transfer_encoding`), and a
`rest_command` files it under `/api.php/api/inbox` with an “inbox only” key,
as JSON `{"name": …, "pdf_base64": …}`. The template step by step is under
[Inbox → By email via Home Assistant](posteingang.md#by-email-via-home-assistant).
With the app for Home Assistant the address is `http://<host name of the app>/api.php/api/inbox`.
If the notification “New documents” is on, Energietracker reports the document
back afterwards.

> **Not tested in a running Home Assistant.** The template follows the
> documentation of the IMAP integration and of the action `imap.fetch_part`
> (looked up on 26 Oct 2026). Energietracker’s side is tested: it accepts the
> attachment as Base64 with line breaks, as the action delivers it. Home
> Assistant’s documentation does not describe the fields of the single parts in
> the event (`content_type`, `filename`) in detail. Reports from real
> installations are welcome.

---

<a id="hacs-integration-v3120"></a>

## Integration from the Marketplace (formerly HACS) *(v3.12.0)*

The integration **Energietracker for Home Assistant** creates the sensors itself, without YAML. It reads the
same endpoints as the templates above (`/api/summary` and `/api/todo`) and needs Energietracker 3.9.0 or later
(the attributes for the expected and the measured balance, “due soon” and the next appointment from 3.10.0) and
Home Assistant 2026.3 or later.

**Install:** the integration is in the default list of the Marketplace. In Home Assistant, open the
**Marketplace**, **search for “Energietracker”**, download it and restart Home Assistant.

With Home Assistant 2026.3 to 2026.10 the way is still called HACS, likewise through the search for “Energietracker”.

Then **Settings → Devices &
services → Add integration → Energietracker**: the address at which you open Energietracker and, only when
sign-in is switched on, a key (scope “Read”, as in step 5; *(v3.15.0)* “Read and tick off” if you want to tick off
items of “To do” in Home Assistant). For the app in Home Assistant, the address is shown under Connections → Home
Assistant.

**What you get:**

- Device “Energietracker”: **To do** (attributes `overdue`, `soon`, `next_upcoming`, `items`), **Next item**,
  **Next item due**, **Next appointment**, **Next appointment on**.
- One device per meter: **Balance** (with a current contract, with the attributes
  `projected_end_balance_total`, `projected_end_range_total`, `projected_end_balance`, `measured_balance`,
  `measured_until` as above), **Consumption this year**, **Forecast 12 months** (not for heating oil and
  pellets), **Days since reading**; from integration 1.1.0 with Energietracker 3.13.0, heating oil and pellets
  add **Stock** (L or kg, attributes `capacity`, `estimated_from`) and **Fill level** (%), a feed-in with a
  current contract **Already paid out**, **Still outstanding** and **Outstanding at settlement**.
- A group of meters with a group contract gets a device of its own with **Balance**, so a sum over all balance
  sensors counts every contract once. From integration 1.1.0 with Energietracker 3.13.0 also **Forecast 12
  months** (peak plus off-peak) and **Forecast costs 12 months** (under the group contract, with the standing
  charge).

The integration asks every 15 minutes. A new meter appears after reloading the integration. When sign-in is
switched on or the key is revoked, Home Assistant asks for a new key; when Energietracker is older than 3.9.0, a
notice appears under Settings → Repairs. More in the
[README of the integration](https://github.com/Bingerminger/energietracker-integration#readme).

**Ready-made dashboard** *(v3.14.0)*: the [dashboard template](https://github.com/Bingerminger/energietracker-integration/blob/main/examples/dashboard.yaml)
of the integration shows “To do” and the next appointment on top, below that per utility the balance, consumption
since the start of the year, forecast and days since the reading, with built-in cards only. How to replace the
placeholders with your sensors is explained at the top of the file.

The templates from step 5 and the “To do” sensor stay valid, for instance for values the integration does not
create (days to the cancellation date, PV figures).

### Costs in the energy dashboard *(v3.15.0, integration 1.3.0)*

The Home Assistant energy dashboard calculates costs itself: the quantity from your energy sensor times the price valid
at the moment of the change. **The prices come from your contracts in Energietracker**, you do not maintain them twice.
With Energietracker 3.15.0, integration 1.3.0 adds to every meter with a contract:

<!-- doc-claim: dashboard-prices -->
- **Unit price** in `EUR/kWh` (electricity, gas, district heating) or `EUR/m³` (water: drinking water plus
  wastewater). On a register with a group contract (peak/off-peak) the price of this register. For the feed-in it is
  called **feed-in tariff**.
- **Unit price per m³** for gas only: unit price times the gas factor (z-number × calorific value) of the day.
- **Standing charge per day** in `EUR/day`: the standing charge of the month divided by its days, as Energietracker
  calculates day by day, with capacity and metering price and minus the reduction of § 14a module 1. For a group
  contract once, on the group’s device. With § 14a module 1 the **standing charge per day can be negative** (the
  reduction is larger than the standing charge); the sensor shows it that way.
- The prices **switch exactly at midnight**, also in the middle of a month; the standing charge a few seconds before,
  because Home Assistant books it at the start of the day.
<!-- /doc-claim -->

**How to set it up:** Settings → Dashboards → **Energy**. At the source (grid consumption, gas, water) choose
**“Use an entity with current price”** and the price sensor of the meter.

- **Gas:** since 2026.11 Home Assistant requires the unit of the price to match the gas meter. If your gas meter
  counts m³, take **unit price per m³**; if it counts kWh, the **unit price**. Otherwise Home Assistant calculates no
  costs and reports the unit.
- **Feed-in:** for the return to the grid the **feed-in tariff**.
- **Peak and off-peak:** one grid consumption per register with the price of its register.
- <!-- doc-claim: garden-price -->
  **Garden water** *(v3.15.0)*: the unit price of the main meter includes the
  wastewater. A **garden meter** that the main meter’s contract deducts from the wastewater gets **only the drinking water
  price** from that contract as its unit price, without wastewater and without a standing charge. If you add it as a
  water source of its own, use a sensor **“main meter minus garden”** (a template in Home Assistant) for the house, with
  the unit price of the main meter; otherwise Home Assistant counts the garden water twice. The parts are the attributes
  `drinking_water_price` and `wastewater_price` on the price of the main meter.<!-- /doc-claim -->
- **Standing charge:** into the fixed costs of the energy dashboard,
  **from the Home Assistant version with the fixed cost function on** (expected with 2027.1). Older versions show the sensor but do not count it.

**Limits:**

- Home Assistant calculates **from the moment you set it up** and never changes past costs. If you enter a price
  increase for 1 January only on 15 January, the days in between stay at the old price in Home Assistant; not in
  Energietracker.
- **Prices within a day** (time-variable grid fee under § 14a module 3) are not included, nor credits from direct
  marketing or a price per reading.
- Energietracker and Home Assistant need **the same time zone** (otherwise the price switches at the wrong hour) and
  **the same currency**: Home Assistant does not check the currency of a price. If it differs, the prices stay
  unavailable and a notice appears under Settings → Repairs.
- If the unit price is missing on a day, the sensor is unknown; Home Assistant then charges the quantity at the next
  known price.

The values are also in `/api/summary` under `price` ([API reference](../referenz/api.md#prices-for-the-energy-dashboard-v3150)).

### Calendars and to-do lists *(v3.15.0, integration 1.3.0)*

<!-- doc-claim: ha-calendar-todo -->
With Energietracker 3.15.0 the integration also adds to the device “Energietracker”:

- **Calendar “Deadlines and dates”:** appointments, cancellation deadlines, contract ends, price guarantees and other
  deadlines with a date of their own, 365 days ahead, plus what is overdue. The same entries as the
  [calendar subscription](kalender.md), but without the hints that always stand on “today”; those are in the to-do
  list. Done entries stay, with “✓” in front.
- **Calendar “Advance payments”:** every advance payment of your contracts for gas, electricity, water and district
  heating, with its amount. If Energietracker counts advance payments **pro rata by day** (the default), it knows no
  day of the debit. Then the payment stands on the **due day** from Household → Utilities → Counting advance payments
  (default the 1st) and is marked as “assumed”. This changes nothing in Energietracker’s calculation.
- **To-do list “To do”:** the due items you can also tick off in the app.
  **Ticking off in Home Assistant ticks off in Energietracker**, with an entry in the history (without sign-in as
  “Home Assistant”, with sign-in under the name of the key). The description at the item says what ticking off means: mostly
  “done”, for some items a decision, such as “no reading is taken at the price change”. Home Assistant ticks off the
  cancellation deadline only as done; whether you cancelled, you enter in the app. **Undo** works in the app under
  To do → History.
- **To-do list “Notices”:** due items that clear themselves from the data, such as a due reading. No checkbox; they go
  away once you take the reading or record the bill.

**Key:** If sign-in is switched on in Energietracker, ticking off needs a key with scope **“Read and tick off”**
(Connections → Keys → API keys for scripts). It reads like “Read” and may change nothing else. With a “Read” key the
item stays open, and Settings → Repairs explains how to swap the key: Settings → Devices & services → Energietracker →
⋮ → **Reconfigure**.
<!-- /doc-claim -->

The data come from `GET /api/calendar` and `GET /api/todo`, ticking off goes to `POST /api/todo/done`
([API reference](../referenz/api.md#get-apicalendar-v3150)).

### Diagnostics and repairs *(integration 1.3.0)*

<!-- doc-claim: ha-diagnostics -->
**Download diagnostics** (Settings → Devices & services → Energietracker → ⋮) gives a file for looking into a problem:
the versions of Home Assistant, the integration and Energietracker, the last fetch and error, the entities and the
structure of Energietracker’s answers. **Without the key and without your data:** the key only appears as “set”, the
address only as its kind (for example local or domain). Texts, identifiers, days and amounts only appear as
placeholders such as `<text>` or `<number>`. Counts, units, currency, kinds and version numbers stay visible. So you can
attach the file to an issue.

**Repairs** (Settings → Repairs):

- **Invalid key** (sign-in switched on, key revoked): Home Assistant itself reports “Authentication expired” and asks
  for a new key.
- **Energietracker too old:** below 3.9.0 for the whole integration; below 3.15.0 for calendars and to-do lists, the
  sensors keep working.
- **Key may only read:** when ticking off with a “Read” key, with instructions for swapping it.
- **Other currency:** see [Costs in the energy dashboard](#costs-in-the-energy-dashboard-v3150-integration-130).
<!-- /doc-claim -->

---

## Important: the units must match

Energietracker works with the units of the respective utility. The HA sensor must
deliver **the same cumulative meter reading** in that unit:

| Utility | `utility` | Expected unit |
|---------|-----------|---------------|
| Electricity   | `strom`     | kWh |
| Gas           | `gas`       | m³  |
| Water         | `wasser`    | m³  |
| District heat | `fernwaerme`| kWh |
| PV feed-in    | `pv_einspeisung` | kWh |
| PV generation | `pv_erzeugung` | kWh |
| Heat *(v3.1.0)* | `waerme` | kWh |

> **Not supported:** heating oil and pellets (`heizoel`/`pellets`) — they work
> with **deliveries** instead of meter readings. An ingest on them is rejected
> with `400`. So is a meter with the recording “consumption per period”
> (`errors.ingest.periodMeter`, since v3.1.0).

What matters is the **absolute meter reading** (the value on the meter), not the
daily consumption — Energietracker forms the differences itself and accounts for
meter swaps without loss.

**Data volume:** one push per day and meter is enough. Further ones on the same
day overwrite that day's reading (`"status":"updated"`) — the file grows by one
entry per day, about 90 KB a year per meter. A push every 15 minutes does not
change that; it additionally creates a quarter-hour series of up to about
250 KB per meter and year
([Valuing flexibility](flexibilitaet.md#8-managing-quarter-hour-series)).

> **Data quality:** only send real, absolute meter readings — never a substitute
> value. When a meter is replaced, record it in Energietracker (meter view →
> **Meter swap**), not in the push: the new meter starts again at a small value,
> and without a swap entry that would look like the meter running backwards.

---

## Use case A — detached house with PV and district heating

**Situation:** detached house, smart meter for grid draw, heat meter for district
heating, PV system with feed-in meter. HA already has all these sensors.

**Aliases in Energietracker:**

| Meter | Utility | Alias |
|-------|---------|-------|
| House connection electricity | `strom` | `strom_haus` |
| District heating | `fernwaerme` | `fernwaerme_haus` |
| PV feed-in | `pv_einspeisung` | `pv_einspeisung_haus` |

**HA automation:**

```yaml
alias: "Energy: detached house → Energietracker"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  - if: [{ condition: template, value_template: "{{ has_value('sensor.netz_bezug_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "strom",          meter: "strom_haus",          sensor_entity: "sensor.netz_bezug_total_kwh" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.waermemenge_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "fernwaerme",     meter: "fernwaerme_haus",     sensor_entity: "sensor.waermemenge_total_kwh" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.einspeisung_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "pv_einspeisung", meter: "pv_einspeisung_haus", sensor_entity: "sensor.einspeisung_total_kwh" }
mode: single
```

In Energietracker you then see grid-draw costs, the district-heating bill and the
PV feed-in compensation — without ever typing a value manually.

---

## Use case B — rented flat (electricity, gas, water)

**Situation:** rented flat with electricity, gas and a (readable) water meter. HA
reads electricity/gas via a smart-meter reading head, water e.g. via a pulse
sensor.

**Aliases in Energietracker:**

| Meter | Utility | Alias |
|-------|---------|-------|
| Flat electricity meter | `strom` | `strom_wohnung` |
| Flat gas meter | `gas` | `gas_wohnung` |
| Water meter | `wasser` | `wasser_wohnung` |

**HA automation:**

```yaml
alias: "Energy: flat → Energietracker"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  - if: [{ condition: template, value_template: "{{ has_value('sensor.strom_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "strom",  meter: "strom_wohnung",  sensor_entity: "sensor.strom_total_kwh" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.gas_total_m3') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "gas",    meter: "gas_wohnung",    sensor_entity: "sensor.gas_total_m3" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.wasser_total_m3') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "wasser", meter: "wasser_wohnung", sensor_entity: "sensor.wasser_total_m3" }
mode: single
```

Energietracker takes over advance-payment monitoring, the surcharge forecast and
(for water) the saving index — ideal for preparing the annual utility bill.

---

## Use case C — heat pump with a heat meter

**Situation:** a detached house with a heat pump. HA reads the heat pump’s
electricity meter and its heat meter (via the manufacturer’s integration or an
M-Bus adapter). Since v3.1.0 Energietracker calculates the seasonal performance
factor from them ([Heat §7](../verstehen/15-waerme.md#7-seasonal-performance-factor-of-the-heat-pump-v310)).

**In Energietracker:**

| Meter | Utility, role | Alias |
|--------|---------------|-------|
| Heat pump electricity | `strom`, role “Heat pump (heating electricity)”, sub-meter of the house connection | `strom_waermepumpe` |
| Heat pump heat output | `waerme`, role “Heat pump output”, linked to `strom_waermepumpe` under “Heat pump electricity meter” | `waerme_wp` |

The utility **Heat** must be switched on (Household → Utilities). Both
sensors deliver cumulative meter readings in kWh.

**HA automation:**

```yaml
alias: "Energy: heat pump → Energietracker"
triggers:
  - trigger: time
    at: "00:00:00"
actions:
  - if: [{ condition: template, value_template: "{{ has_value('sensor.waermepumpe_strom_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "strom",  meter: "strom_waermepumpe", sensor_entity: "sensor.waermepumpe_strom_total_kwh" }
  - if: [{ condition: template, value_template: "{{ has_value('sensor.waermepumpe_waerme_total_kwh') }}" }]
    then:
      - action: rest_command.energietracker_push
        data: { utility: "waerme", meter: "waerme_wp",         sensor_entity: "sensor.waermepumpe_waerme_total_kwh" }
mode: single
```

Both readings arrive in the same minute; the card “Heat pump {year}” only
counts months in which both meters have values.

---

## Plug-in solar with a metering smart plug *(v3.15.0)*

**Situation:** a plug-in solar device is plugged into a metering smart plug that
Home Assistant reads. Its energy sensor (kWh, rising) is the meter reading of
**PV generation**. There is no feed-in meter.

**In Energietracker:** a meter under **PV generation** with the tick
**“plug-in solar”**, alias for example `pv_balkon`. Add Household → Utilities →
Photovoltaics **“Assumed self-consumption”** and in the meter dialog
**“Purchase price (incl. VAT)”** with “In operation since”. Overview and PV
generation view then show saving and payback
([PV §8](../verstehen/12-pv.md#saving-and-payback-up-front-v3150)).

**Send** as in [Step 4](#step-4--automation-daily-push), with
`utility: "pv_erzeugung"`, `meter: "pv_balkon"` and, as `sensor_entity`, the
sensor from the next section.

### Resets: a helper in between

Some metering smart plugs reset their energy counter to 0 after a power cut or a
restart. Energietracker then accepts every lower reading but **marks it as
suspect** and leaves it out of the calculation until you clear it up
([Falling values](#falling-values-since-v260)). To avoid that, do not send the
plug’s sensor but a helper that only rises:

1. In Home Assistant under Settings → Devices & services → Helpers → “Create
   helper”, create the helper **Utility Meter**.
2. Choose the plug’s energy sensor as input sensor. As cycle choose *No cycle*:
   the helper should never go to 0 by itself.
3. Leave *Net consumption* switched off (the default): a drop of the source
   then does not count, the helper only rises and keeps counting after the
   reset. Leave *Periodically resetting* switched on (the default): the option
   is meant for sources that go to 0 when they restart.
4. Send the helper’s sensor in the automation.

This is how the Home Assistant documentation on the *Utility Meter* helper and
its source code describe it (as of December 2026). What the plug counted between the last value
and the restart is unknown to the helper too.

**If the reset did arrive** (for example before the helper): the PV generation
view names the readings since the restart, they carry “CHECK”.

1. On the meter, record a **“Meter swap”** on the day of the first low reading:
   final reading of the old device = last reading before, initial reading of
   the new one = 0.
2. Then confirm the marked readings (“Confirm reading”). The swap alone does not
   remove the mark.

Then the app calculates with all readings; only what the plug no longer sent
before the restart is missing. A test plays this through with a made-up plug.
In 3.15 the app does not detect resets by itself.

### Battery and old meter

- **Battery on the plug-in solar:** the plug measures what goes into the flat
  behind the battery. That is the right quantity for self-consumption; you do
  not need separate meters for charging and discharging. The share is usually
  higher with a battery.
- **Meter without a backstop:** if it runs backwards, enter 100 % under
  “Assumed self-consumption” ([PV §8](../verstehen/12-pv.md#meter-without-a-backstop)).

---

## Backfilling after an outage

If Home Assistant was down for a few days or the reading head delivered
nothing, those days are missing. That costs nothing: Energietracker spreads
consumption linearly between two readings. If you still have the readings —
from the HA statistics, an InfluxDB or the reading head’s log —, since v3.1.0
you can send them in **one** batch: a list of up to 500 entries, each like a
single push.

```bash
curl -X POST "http://YOUR-IP:8080/api.php/api/ingest" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"readings":[
        {"utility":"strom","meter":"strom_haus","value":12301.4,"date":"2026-10-03"},
        {"utility":"strom","meter":"strom_haus","value":12312.9,"date":"2026-10-04"},
        {"utility":"strom","meter":"strom_haus","value":12324.0,"date":"2026-10-05"}
      ]}'
```

The response is `200` even if individual entries fail. **Check `failed`**: the
response names `status` per entry (`created`, `updated` or `error`) and, for
errors, the `code`, plus the totals `created`, `updated` and `failed`. With
`jq`:

```bash
… | jq '.data.failed, [.data.results[] | select(.status == "error") | {index, code}]'
```

With Node-RED a function node builds the batch, for example from a query of
the last few days, and an `http request` node sends it:

```js
// msg.payload: [{ day: '2026-10-03', kwh: 12301.4 }, …] from the previous query
const readings = msg.payload
  .filter(r => Number.isFinite(Number(r.kwh)))          // never send 0 or empty values
  .map(r => ({ utility: 'strom', meter: 'strom_haus', value: Number(r.kwh), date: r.day }));
if (readings.length === 0) return null;
msg.payload = { readings };
msg.headers = { Authorization: 'Bearer ' + env.get('ET_TOKEN') };
return msg;
```

With a `timestamp` per entry, backfilling creates quarter hours too; the batch
processes the entries per meter in time order. That only applies to readings
newer than this meter’s last reading with a timestamp — a gap after which Home
Assistant is already sending again can only be filled by a
[portal file](daten-aus-portalen.md).

How a function node then evaluates `failed`, and how Home Assistant does it with
`response_variable`, is in the [API reference](../referenz/api.md#batch-v310);
the complete recipes for Node-RED, ioBroker and openHAB are under
[Other systems](andere-systeme.md).

---

## Running under Home Assistant Ingress

If Energietracker itself runs behind Home Assistant Ingress (opened from the Home
Assistant sidebar), the following applies since v3.1.0. The
[app](#as-an-app-in-home-assistant-os) already sets the variables named here and
`ingress_stream`.

- **Not offline.** Under Ingress the app shares its origin with Home Assistant
  and registers no service worker. Offline entry only works when it is opened
  directly via its own port.
- **Address in the templates.** The Ingress address needs an HA session and
  changes. The templates in the settings therefore name
  `http://<container hostname>` — Home Assistant reaches the app that way on the
  internal network. Since v3.4.0 the app reports the host name only to requests
  from the Supervisor; this needs `ET_TRUSTED_PROXIES=172.30.32.2` (otherwise
  the templates name the address the page is currently opened under).
- **Sign-in via Home Assistant.** Ingress only lets signed-in HA users through.
  If the app should take over the user, set `ET_AUTH=proxy` and
  `ET_TRUSTED_PROXIES=172.30.32.2` (the address Ingress requests come from).
  Home Assistant sends `X-Remote-User-Name` and `X-Remote-User-Id`;
  Energietracker recognises them since v3.1.0. Since v3.4.0 **only** these two
  count under Ingress (the Supervisor filters them from user requests but passes
  `Remote-User` through), and a person is kept by `X-Remote-User-Id` — renaming
  in Home Assistant does not create a new person. Leave `ET_PROXY_USER_HEADER`
  empty for this. Push and sensors do not go through Ingress and then need the
  token or read key as above. More:
  [Security & network operation](../betrieb/sicherheit.md#6-sign-in-via-an-upstream-proxy).
- **Templates with your own names.** Since v3.4.0 meter names, addresses and
  aliases are quoted in the templates; a name with quotes or a line break no
  longer changes the configuration you paste.
- **Uploads up to 16 MiB.** Without `ingress_stream: true` in the app’s
  configuration, Home Assistant limits uploads through Ingress to 16 MiB. Restore
  a larger backup via the direct port.
- **Calendar subscription.** The Ingress address needs an HA session; a
  calendar cannot fetch it. Since v3.5.0 “Subscribe in your calendar” therefore
  gives the address inside Home Assistant’s network under Ingress
  ([Calendar](kalender.md)).
- **The file `options.json`.** Before every start of the app the Supervisor
  writes an `options.json` into its data directory, readable by root only.
  Since v3.5.0 the health check no longer counts it as a damaged file — before,
  the app was “unhealthy” from its second start on.

---

## Troubleshooting

| Symptom (HA log) | Cause & fix |
|------------------|-------------|
| `401` | Token set, but the header is missing/wrong. `!secret` only works as the **whole** value: `Authorization: !secret energietracker_auth`, with `"Bearer et_…"` in `secrets.yaml`. A `"Bearer !secret …"` sends the text literally. Otherwise regenerate the token. Since v2.6.0 also: sign-in switched on but no token generated yet. |
| The value arrives but does not count | It is lower than the previous reading and therefore **marked as suspect** (since v2.6.0; response `"suspect": true`). The view of the utility shows a notice and the reading carries "CHECK" — confirm it (“Confirm reading” in the row), correct it or record a meter swap and confirm the readings afterwards (*v3.15.0*, the swap alone does not remove the mark; [smart plug](#resets-a-helper-in-between)). |
| `400 No meter found for "…"` | The alias/ID does not match the meter. Check the alias in the settings. |
| `400 … works with deliveries` | Heating oil/pellets are not supported via ingest. |
| `400 Reading … is not a number` | The HA sensor delivers `unknown`/`unavailable`. **Skip** the push then, never replace it with 0: condition `has_value(…)` as in step 4. `| float(0)` trades the visible error for a silent wrong booking. |
| Template error “float got invalid input” in the HA log | Same cause, reported by `| float` without a default — intended: nothing is booked. Add the `has_value(…)` condition and the log stays quiet. |
| Response `created`/`updated`, but the value does not appear | The utility is deselected under Household → Utilities → Active utilities (then it is missing from the menu, but the value is stored anyway), or the view shows another meter or another year. A meter set to "inactive" also accepts values and counts. |
| Sensors from step 5: `401` or “unknown” | `401`: sign-in switched on, but no read key (`energietracker_read`) — the ingest token does not work for this. “unknown”: `key` does not match (it names the internal meter ID, not the alias) or the value is missing (no current contract, no forecast yet). The template in the settings fills in the keys correctly. |
| Batch: response `200`, but readings are missing | Individual entries failed — `failed` and the entries with `"status": "error"` name the reason (`code`) and position (`index`). |
| `400 Timestamp “…” not readable` | `timestamp` without a time zone or in another format. ISO 8601 with a zone is expected, e.g. `2026-10-12T14:15:00+02:00`; the template `{{ now().isoformat() }}` delivers that. |
| No quarter hours (`"intervals": 0`) | First reading with a timestamp, a gap of more than six hours (e.g. only the daily push) or a reading that is not newer than or lower than the previous one — see [quarter hours](#quarter-hours-additionally-every-15-minutes-v330). If `intervals` is missing from the response altogether, the REST command sends no `timestamp`, or the reading is marked as suspect. |
| Test message: “Home Assistant refuses (401)” *(v3.9.0)* | Destination “Address and token”: the token is wrong or deleted. Create a new one in your Home Assistant profile under Security and enter it. |
| Test message: “cannot be reached” or “name cannot be resolved” | Check the address. From inside a container a name ending in `.local` often does not resolve; then enter the IP address. |
| Test message: “status 400” | The action does not exist in Home Assistant (for example a typo in `notify.mobile_app_…`). |
| Test message: issuer of the certificate unknown, certificate does not match the address, expired, or root certificates not readable *(v3.10.0)* | Home Assistant runs over `https://` with a certificate you issued yourself. What to do for each message: [HTTPS with your own certificate](#https-with-your-own-certificate-v3100). |
| The test message arrives, nothing else | The check runs once a day from the time set, and each message comes only once. On a web server without Docker a request after that time is needed, for example from the [“To do” sensor](#to-do-sensor-v390). |
| Webhook: nothing arrives in Home Assistant | Different webhook IDs in the card and the automation, or the automation runs in mode `single` (then messages in quick succession are lost). Use the template with `mode: queued`. |

**Quick test** (from the HA machine, open mode or with a token):

```bash
curl -X POST "http://YOUR-IP:8080/api.php/api/ingest" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"utility":"strom","meter":"strom_haus","value":12345.6}'
```

A successful response contains `"status":"created"` (or `"updated"` on the second
call on the same day).

### Falling values (since v2.6.0)

A meter reading cannot go down — except on a meter swap or a rollover. If Home
Assistant still delivers a value lower than the previous one of the same device
(typically a reading-head dropout arriving as 0), Energietracker stores it but
**marks it as suspect**: it counts in no evaluation until you confirm it. The
response names `"suspect": true` and the previous reading. Up to v2.5.3 a single
such value turned a normal month into consumption the size of the whole meter
reading.

Maintain the **register digits** on the meter (edit meter → "Register digits")
if it can start again at 0 after 99,999 — then a rollover is not flagged and
the evaluation calculates it correctly.

**On the same day** *(v3.14.0)*: a second push on the same day with a lower
reading is a suspect, too. Up to v3.13 Energietracker only compared with earlier
days. With a timestamp, such a reading became the reference of the quarter
hours, and the next correct reading spread too much: 1,000, 990 and 1,001 kWh
turned into 11 kWh in one quarter hour instead of 1 kWh in half an hour.

- With a timestamp, the **last accepted reading with a timestamp** also counts
  as the previous reading, if it belongs to the same device and is from the same
  day or at most six hours old. So a second, less deep drop stays a suspect too.
- After a **meter replacement** Energietracker does not compare across devices,
  and the quarter hours start anew, even if the new device starts higher.
- **Correcting downwards:** if you correct a reading that was too high with a
  second, lower push on the same day, you get a suspect at first. Without a
  timestamp the reading counts as soon as it arrives once more (the comparison
  is then with the previous day); with a timestamp it stays a suspect until the
  end of the day. Then confirm or correct the reading in the view.
- **A single reading that is too high** with a timestamp makes every following
  one of the day a suspect, because it stays the reference. On the next day (at
  the latest six hours later) the comparison with the readings applies again.
  Then confirm the last reading of the day.

### Reading stands still *(v3.14.0)*

When a sensor fails, Home Assistant often keeps sending the last known reading
every day. The reminder “take a meter reading” (`alert_days_since_reading`) then
never fires, because readings keep arriving.

- **Note under “To do”:** if the last reading of a meter comes from Home
  Assistant and has not changed for **3 days**, it shows, for example, “Water:
  reading from Home Assistant unchanged since 26/09/2026 (Laundry room)”.
  Counted from the last change, also when no push arrives at all.
- **In Home Assistant, too:** the note counts in the
  [“To do” sensor](#to-do-sensor-v390) and arrives as a
  [notification](#step-6--notifications-to-home-assistant-v390), once per gap.
  Its kind is `reading_stale`.
- **Ticking off:** if the meter really stands still (holidays, gas in summer, PV
  under snow), mark the note as done. It then holds for this gap. If the meter
  counts again and then stands still once more, the note comes back.
- **Not for meters that stand still for good reason** *(v3.15.0)*: for
  **feed-in**, **battery** (charging and discharging), **EV charger** and
  **garden water** the note does not come in the first place, nor does the note
  after the gap. These meters often stand still for days, for example the
  feed-in with a battery in winter. The **generation meter** of the PV stays
  watched: if the inverter fails, it shows there.
- **Switch it per meter** *(v3.15.0)*: Household → Meters → Edit, **“Note when
  the reading stands still”** (with “Show technology and connections”; the threshold below
  stays from level Experienced; the role’s default always applies). A tick brings the note back, for example for an
  EV charger that charges every day. Without the tick it stays quiet for this
  meter, for example in a second home. In the API the field is called
  `stale_alert` ([reference](../referenz/api.md#meters-stale_alert-v3150-additive)).
- **Setting:** Settings → Display and reminders, “Home Assistant: note after …
  days without a change” (level Experienced). **0 switches it off.**
- **Only readings through the ingest** (`source: ingest`, also from Node-RED or
  other systems). Readings entered by hand, by CSV, from the inbox or by the AI
  are not checked: there an unchanged reading is almost always real.
- **What the note does not change:** the standing readings remain readings.
  When the meter counts again, the first new reading carries the consumption of
  the whole gap. If the gap lies within a month, the month’s total is right;
  across the end of a month the consumption lands in the later month. You fix
  that with [Removing unchanged readings](#removing-unchanged-readings-v3140).

### Removing unchanged readings *(v3.14.0)*

When the meter counts again after such a gap, “To do” shows, for example,
“Water: reading from Home Assistant unchanged from 26/09/2026 to 03/10/2026
(Laundry room)”. Its kind is `reading_catchup`.

- **Button “Remove unchanged readings”:** on the note and above the list of
  readings of the meter. First the app shows the readings it would delete (day
  and reading, *(v3.15.0)* plus note and whether verified). **It deletes them
  only on your click.**
- **What is deleted:** only the unchanged readings from Home Assistant
  (`source: ingest`) after the day of the last change. That reading and the new
  reading stay. Readings entered by hand, by CSV, from the inbox or by the AI are
  never deleted.
- **What you edited stays** *(v3.15.0, #113)*: every touch on a reading from
  Home Assistant makes it your reading: changing the value, date or note,
  “Add photo”, “estimated”, “reported to the supplier”, “Only for the bill” or
  “Reading is correct”. The app does not delete it. If you confirmed the last
  reading before the new one with “Reading is correct”, the standstill counts
  as confirmed: no note, nothing to remove. Any other touch, such as a note like
  “sensor broken”, does not change that. Up to v3.14 the app deleted such
  readings too.
- **Afterwards** the app spreads the consumption over the whole gap: evenly, for
  gas, heat and PV across a month end by the weather. In the example 5 of the 8
  days land in September and 3 in October. Quarter hours from pushes with a
  timestamp stay as they are.
- **Undo:** in the message right afterwards or under To do › History. The app
  creates the readings again. If another reading now sits on one of these days,
  this is not possible.
- **If the meter really stood still** (holidays, gas in summer), mark the note
  as done; the readings stay. If you already marked “reading stands still” as
  done for this gap, the note does not come at all.
- **When it comes:** after every gap for which “reading stands still” was due,
  so with the same setting (**0 switches both off**) and only for meters with
  “Note when the reading stands still” *(v3.15.0)*. The list above the readings
  shows the gaps of every meter. Under “To do” it stays up
  to 120 days after the day the meter counted again; above the list of readings
  all gaps that are not done remain.

---

← [Docs index](../README.md) · [API reference](../referenz/api-beispiele.md) ·
[Other systems](andere-systeme.md) · [Subscribe in your calendar](kalender.md)
