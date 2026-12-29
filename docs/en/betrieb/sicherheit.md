# Security & network operation

**English** · [Deutsch](../../betrieb/sicherheit.md)

> Applies from **v2.6.0**. This chapter describes whom Energietracker lets in,
> how to protect it and what to check before making it reachable beyond your
> own home network.

---

## 1. The operating model in one sentence

**Without sign-in, anyone who can reach the address can read, change and
delete everything** — meter readings, contracts, location, backups. That is the
default and meant for your own home network, where only you and your devices
are.

Switch sign-in on (§ 3) as soon as one of these applies:

- The app is reachable from outside: port forwarding on the router, reverse
  proxy, Synology QuickConnect, dynamic DNS.
- Others use the same network: shared flat, guest Wi-Fi without isolation,
  apartment building with a shared network.
- The data is not only yours (letting, property management).

> **Not onto the internet without protection.** The best way to reach it on
> the road is a VPN (WireGuard, Tailscale, the VPN of your router or NAS): the
> app stays in the home network and you dial in. Whoever makes it publicly
> reachable anyway needs HTTPS **and** sign-in — either the built-in one (§ 3)
> or that of an upstream proxy (§ 6).

## 2. What is protected even without sign-in

Since v2.5.3/v2.6.0 the following also applies in open operation:

| Protection | Effect |
|---|---|
| Foreign websites | Another page open in your browser cannot change anything (check of `Sec-Fetch-Site`/`Origin`, answer 403) and cannot embed the app invisibly (`frame-ancestors`, § 8). |
| Web server rules | `data/` (all user data and backups), `src/`, `.git/` and other non-deliverable files are not served (§ 9). |
| Content Security Policy | Only scripts of your own installation run — a second line of defence against injected HTML. |
| Error messages | No paths, file names or line numbers in API responses (only with `ET_DEBUG=1`); a server error names an error ID, the details are in the log. |
| Receipts *(v3.1.0)* | Photos and PDFs are checked by their content and only served through the API, a PDF without scripts (§ 9). |
| Text recognition *(v3.1.0)* | The server only connects to addresses in your own network, checked on every call (§ 9). |
| Inbox *(v3.7.0)* | The document stays on the server, reading happens in your own network; a foreign provider only after consent (§ 9). |
| Size and write lock *(v3.4.0)* | Large requests only where they belong, the body is read only after sign-in; a slow service no longer holds up any write (§ 12). |
| Host list *(v3.4.0)* | Can be set in the settings, so a foreign site cannot point its name at your address (§ 8). |

This protects against foreign **websites**, not against foreign **people or
devices on the network** — that is what sign-in is for.

## 3. Switching sign-in on

**In the app:** Settings → Access and security → "Sign-in & access" → enter a password (at
least 8 characters) twice → "Switch sign-in on". This browser stays signed in;
every other one asks for the password once and then stays signed in — since
v3.4.0 for **30 days after the last use** (sliding; up to v3.3 30 days after
signing in). Sign out with the button in the top bar.

<!-- doc-claim: logout-clears-cache (AttachmentCacheTest) -->
**Signing out deletes what this browser keeps from the app:**

- **the session cookie**;
- **the app's stored responses** for offline use (complete again since v3.4.0;
  v3.1 to v3.3 left them behind);
- **the browser cache** for this address *(v3.12.0)*: the sign-out response
  carries `Clear-Site-Data: "cache"`. Browsers only honour it over HTTPS and on
  `localhost`.
- **Receipts** (photos, bills) come with `Cache-Control: private, no-cache`
  since v3.12.0: the browser asks the server again before every display. After
  signing out the server answers `401` and the receipt stays hidden, **even
  without HTTPS**.

**Sign out everywhere** *(v3.4.0)*: Settings → For you → "My account" or
Settings → Access and security. All sessions of this person end on every device, including
this one — for example after a lost phone or if someone might have copied the
cookie. API keys and the Home Assistant token stay valid; revoke them
individually.

What changes:

- Every API route requires a session (browser) or an API key (scripts, § 5).
  Without either: `401`.
- **Home Assistant then needs a token** (§ 4) — without a token the push
  rejects every value. Values back to Home Assistant also need an API key
  `read` (§ 5).
- The **calendar subscription** needs a calendar key in the link (§ 5); the app
  creates it when you subscribe (since v3.1.0).
- Without sign-in `/api/health` only answers `{status, version}` — enough for
  Docker and uptime monitors.
- After **five** wrong passwords within 15 minutes sign-in is locked **for
  this device for 5 minutes**; ten failed attempts for the same name lock
  that name, a hundred in total lock everyone (emergency brake). Up to v3.3
  one lock applied to the whole household — any device on the network could
  lock everyone out. Behind a reverse proxy the address from
  `X-Forwarded-For` counts, but only if the proxy is listed in
  `ET_TRUSTED_PROXIES`.
- The response time does not reveal whether a name exists (v3.4.0).
- A new password signs out all other devices.

**Forgot the password?** On the server, set `"mode"` to `"off"` in
`data/auth.json` — sign-in is then off and you can set a new password in the
settings. In the Docker container it is simpler: start the container with
`ET_AUTH=off` (you then set the password
[via the API](../anleitungen/benutzer.md#5-forgotten-password), because the variable
locks the form). *(v3.15.1)* The new password belongs to **“admin”**: if you had deleted
that person, the app creates it again when sign-in is switched on. Up to v3.15.0 the new
password then worked for nobody.

### Via environment variables (Docker)

| Variable | Effect |
|---|---|
| `ET_AUTH` | `off`, `password` or `proxy` — fixes the mode; the settings can then not change it |
| `ET_ADMIN_PASSWORD_HASH` | the password as a hash instead of in `data/auth.json`; the app can then not change it |

Create a hash:

```bash
php -r 'echo password_hash("your-password", PASSWORD_DEFAULT), PHP_EOL;'
# or without a local PHP:
docker run --rm php:8.5-cli php -r 'echo password_hash("your-password", PASSWORD_DEFAULT), PHP_EOL;'
```

> In `docker-compose.yml` double every `$` in the hash (`$$2y$$10$$…`) —
> otherwise Compose reads `$` as a variable and silently truncates the hash.

## 4. Home Assistant

The **token** protects only the push endpoint `/api/ingest` — not the rest of
the API. Without sign-in it is optional; with sign-in it is mandatory. Setup:
[Home Assistant](../anleitungen/home-assistant.md).

- Connections → Home Assistant shows when a value last
  arrived with the token (accurate to the hour) — the first question when
  troubleshooting.
- A new token invalidates the old one immediately — then enter the new one in
  Home Assistant (`secrets.yaml`) and restart Home Assistant.
- If a meter reading drops compared with the previous one (sensor dropout,
  swap), it is stored but **marked as suspect** and only counts after your
  confirmation — so a 0 from Home Assistant creates no phantom consumption.
- **Values back to Home Assistant** (since v3.1.0): the REST sensors read
  `GET /api/summary`. The token does not apply there — with sign-in switched
  on, Home Assistant needs an API key with the `read` permission (§ 5), stored
  in `secrets.yaml` as `energietracker_read`. It can only read; an `admin` key
  does not belong in Home Assistant.

## 5. API keys for scripts

With sign-in switched on, scripts and other programs need a key: Connections → Keys →
"API keys for scripts". The key (`etk_…`) is shown
**once**; only its hash is stored.

| Permission | may |
|---|---|
| Read (`read`) | fetch only (`GET`) — e.g. for the REST sensors in Home Assistant (`/api/summary`) or an evaluation |
| Read and tick off (`read_todo`, since v3.15.0) | fetch like “Read”, plus only tick off an item of “To do” (`POST /api/todo/done`) — for the [to-do list of the integration in Home Assistant](../anleitungen/home-assistant.md#calendars-and-to-do-lists-v3150-integration-130); any other writing route `403` |
| Manage (`admin`) | everything, including changing and deleting — e.g. for a backup script that also restores |
| Calendar (`calendar`, since v3.1.0) | only the calendar subscription `GET /api/calendar.ics`, and only as `?token=…` in the link |
| Inbox only (`inbox`, since v3.7.0) | only put a PDF into the inbox (`POST /api/inbox`) — for the [shortcut](../anleitungen/posteingang.md#with-a-shortcut-from-the-iphone-or-ipad) and [email via Home Assistant](../anleitungen/posteingang.md#by-email-via-home-assistant); any other route `401` |
| AI read (`mcp`, since v3.12.0) | only the AI interface `POST /api/mcp`, reading ([Connect an AI assistant](../anleitungen/ki-assistent.md)) |
| AI read and propose (`mcp_write`, since v3.12.0) | in addition create and apply proposals and put a PDF into the inbox (`POST /api/inbox`) |

```bash
curl -H "Authorization: Bearer etk_…" https://energy.example.org/api.php/api/backup/export > backup.json
```

The list shows for every key when it was last used. **Since v3.12.0 only a
request the app accepted with the key counts**; a rejected attempt (wrong
scope, wrong route) leaves the value unchanged. Revoke keys you no longer
need.

**Calendar key.** Calendar apps cannot send a header; the key therefore sits in
the link and ends up in calendar syncs and logs. That is why it is narrowly
scoped:

- It only works for `/api/calendar.ics` and only as `?token=…`. On any other
  route, including as an `Authorization` header, the app answers `401`.
- **It does not appear in the app's log or in the image's access log**
  *(v3.12.0)*, see [§ 10](#10-logging-and-troubleshooting). For your own web
  server, see the note there.
- A `read` or `admin` key in the link is rejected (`401`) — otherwise a key
  with read access to everything would sit in every calendar app.
- The app creates the key when you choose “Subscribe in your calendar” under
  To do → Dates and confirm the question with
  “Create link” — not merely on opening. Revoke it under Connections → Keys; the
  calendar then receives nothing more. Setup:
  [Subscribing to the calendar](../anleitungen/kalender.md).

### AI keys and the AI interface *(v3.12.0)*

An AI assistant (for example in VS Code, Cursor, LM Studio or Open WebUI)
reads along via `/api/mcp` once an admin switches the interface on (Connections →
AI assistants). It is off by default; `ET_MCP=off` locks it.
Its own rules apply ([API, AI interface](../referenz/api.md#ai-interface-mcp-v3120)):

| Protection | Effect |
|---|---|
| Own key, always | Scope `mcp` (read) or `mcp_write` (read and propose), only in the header `Authorization`, even without sign-in and in proxy mode. A `read` or `admin` key does not work there, an AI key nowhere else (except `mcp_write` for putting a document into the inbox). |
| No access from the browser | A request with a foreign `Origin` gets `403`. There is no allow list and no CORS; AI programs send no `Origin`. |
| Rate limits | Per key at most 120 requests per minute, 60 calls of reading tools per minute, 30 proposals and 30 applications per hour each; above that `429` with `Retry-After`. The limits are fixed. |
| Wrong keys | After 20 unknown keys within 10 minutes the address is locked for 5 minutes (`429`), also for valid keys. Behind a reverse proxy the address from `X-Forwarded-For` only counts with `ET_TRUSTED_PROXIES`; otherwise all devices behind the proxy share one lock. |
| Access log | Every request is listed with time, key, client, tool and result in `data/mcp/journal.jsonl`, without arguments, contents or keys. Admins see it under Connections → AI assistants (`GET /api/mcp/journal`). Entries older than 90 days are dropped, the file rotates from 1 MB. Not in the backup. |
| Foreign text | Names, notes and quotes from documents only appear cleaned in the field `untrusted` of the answers (without control characters and role markers), never in descriptions or instructions to the AI. |
| No secrets | Passwords, keys, tokens, network addresses from the settings and entries of other keys never leave the interface. |

If you do not need the interface, leave it off. Revoke an AI key nobody uses
any more; the log shows when it last asked.

## 6. Sign-in via an upstream proxy

If you already run a sign-in service (Authelia, Authentik, oauth2-proxy,
Synology SSO behind a reverse proxy), let it handle sign-in:

```bash
ET_AUTH=proxy
ET_TRUSTED_PROXIES=172.18.0.0/16   # address(es) or networks of the proxy, comma-separated
```

The proxy reports the user in a header — and it counts **only** for requests
from the addresses in `ET_TRUSTED_PROXIES`. From anywhere else it does not
count, otherwise anyone could set it themselves. Which header counts (since
v3.4.0):

| Operation | What counts |
|---|---|
| `ET_PROXY_USER_HEADER` is set (e.g. `X-Forwarded-User`, `Remote-User`) | exactly this one header — **recommended** for every proxy except Home Assistant |
| Home Assistant Ingress (recognised by `X-Ingress-Path` or `X-Remote-User-Id`) | only `X-Remote-User-Id` and `X-Remote-User-Name`; the person is kept by the stable ID (renaming in Home Assistant does not create a new person) |
| neither | as up to v3.3, the first non-empty one of `Remote-User`, `X-Forwarded-User`, `X-Remote-User`, `X-Remote-User-Name`, `X-Remote-User-Id` — with a warning in the security check |

```bash
ET_PROXY_USER_HEADER=X-Forwarded-User   # the header your proxy sets
```

Why one fixed header: some proxies only remove their own header from user
requests and pass others through unchanged. If the first header of a list
counts, a signed-in person can then pose as another — including an
administrator. With `ET_PROXY_USER_HEADER` only the header the proxy sets
itself counts. API keys work in proxy mode as well.

Under Home Assistant Ingress the proxy is the Supervisor: `ET_AUTH=proxy` and
`ET_TRUSTED_PROXIES=172.30.32.2`; leave `ET_PROXY_USER_HEADER` empty. Since
v3.4.0 the app also reports the internal host name for the templates only to
the Supervisor. Details in [Home Assistant](../anleitungen/home-assistant.md).

## 7. HTTPS

The app itself does not speak TLS — the reverse proxy does (Caddy, nginx,
Traefik, Synology). The session cookie automatically gets the `Secure`
attribute when the request arrives via HTTPS or the proxy sets
`X-Forwarded-Proto: https`.

**HTTPS pays off in the home network too** (v2.11.0). Browsers allow some
features only in a secure context, that is via HTTPS or `localhost`:

- The service worker, and with it the offline view, does not run via
  `http://<NAS address>`.
- The home-screen app on the iPhone is then only a bookmark.

Copying (token, YAML, annual consumption) works without HTTPS since v2.11.0;
the app has a fallback for it. A reverse proxy with a certificate unlocks
the rest, for example the Synology with Let's Encrypt, or Caddy.

**Connections from the app into the home network** *(v3.10.0)*. When the app
itself talks to a service in the home network over `https://` (Home
Assistant, text recognition, reading in the home network, evcc), it checks
that service's certificate. For certificates you issued yourself there is your own root
certificate (file `ET_CA_FILE` or setting `home_ca_pem`), in addition to the
system's root certificates, and as a fallback the switch `home_tls_insecure`
(“Do not check certificates in the home network”). It only works for
addresses in the home network, decided by the resolved address the app then
also connects to. Without checking, anyone who gets in between on the network
can read along, including a token. Details:
[Settings](../referenz/einstellungen.md#connections-in-the-home-network-v3100).

## 8. Host names and embedding

A **host list** (opt-in) protects against *DNS rebinding*: a foreign page
points its domain to the address in your home network and would then be "the
same site" for the browser. With the list set, the app only answers known host
names and all others with `421`. Two ways, both apply together:

- **In the app** *(v3.4.0)*: Settings → Access and security → "Host names" (administrators
  only, setting `allowed_hosts`). For Apache and the Synology, which have no
  environment variables. When saving, the name you are using right now must
  be included — otherwise the app refuses instead of locking you out. The
  security check (Settings → Access and security) reports open operation without a host
  list and offers to take over the current name.
- **Via the environment:**

```bash
ET_ALLOWED_HOSTS=energy.example.org,*.fritz.box
```

IP addresses and `localhost` are always allowed — whoever opens the app by its
address always gets in. With sign-in switched on, rebinding is ineffective
anyway (the cookie does not belong to the foreign domain); the list is the
second line of defence for open operation.

**Embedding:** foreign pages may not show the app in a frame — otherwise clicks
on "Start over" or "Generate token" could be slipped in. For a webpage card
on a Home Assistant dashboard, enter its address: Settings → Access and security →
"Embedding", or
`ET_FRAME_ANCESTORS=http://homeassistant.local:8123`. Origins are allowed
(scheme, host, optional port, also `*.domain`), several separated by spaces.

## 9. Web server: what must not be served

| Path | Content |
|---|---|
| `data/` | all user data, `auth.json`, backups and snapshots |
| `src/`, `tests/`, `scripts/`, `docker/`, `docs/`, `demo-data/`, `vendor/`, `tools/`, `dist/`, `deploy/` | source code, tests, auxiliary files, templates (the last three since v3.1.0). Since v3.4.0 the app reads the handbook under `docs/` via `GET /api/docs` — only from an allowlist and with sign-in when that is on; directly it stays blocked |
| `.git/`, `.github/`, `.env` and all dotfiles | history, configuration |
| `composer.json`, `Dockerfile`, `VERSION`, `*.md` in the root directory | project files |

- **Docker (nginx):** configured in the image, nothing to do.
- **Apache (Synology Web Station, shared hosting):** the bundled `.htaccess`
  blocks these paths with `mod_rewrite` (404); `data/.htaccess` is the second
  safeguard. Prerequisite: `AllowOverride` at least `FileInfo` and an active
  `mod_rewrite` — the default in Web Station. If `mod_rewrite` is missing,
  `mod_alias` blocks the same paths since v3.4.0 (`RedirectMatch 404`, also
  only `FileInfo`); up to v3.3 the protection was then silently off.
- **Own nginx:** adopt the `location` rules from `docker/nginx.conf`.
- **Development server:** always start it with the router —
  `php -S 127.0.0.1:8080 router.php`. Without `router.php` the PHP server serves
  every file, including `data/`. Never expose it on `0.0.0.0` to others. Since
  v3.12.0 `router.php` answers a null byte in the address (`%00`) with `404`
  instead of showing an error output with a path.

**Self-test in the app** *(v3.4.0)*: Settings → Access and security →
"Security check". The browser itself asks for `data/meta.json` there; if the
web server serves the file, the item turns red — then the rules have no effect
(`AllowOverride` too narrow or neither module active).

**Check by hand** (adjust the address) — all three must return `404`:

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://nas.local/energietracker/data/meta.json
curl -s -o /dev/null -w '%{http_code}\n' http://nas.local/energietracker/.git/config
curl -s -o /dev/null -w '%{http_code}\n' http://nas.local/energietracker/src/bootstrap.php
```

### Receipts and text recognition *(v3.1.0)*

**Receipts.** Photos and PDFs live under `data/attachments/` — blocked for the
web server like the rest of `data/`. They only come out through
`GET /api/attachments/{id}`, i.e. with the same sign-in as everything else.

- Only what is a JPEG, PNG, WebP or PDF by its **content** (the first bytes) is
  accepted; the extension and `Content-Type` do not count. The app rejects SVG
  and HTML, which could carry scripts.
- Files are served with the stored type and `X-Content-Type-Options: nosniff`
  — the browser does not guess what the file might be. Since v3.12.0 the image
  also sets `nosniff` for all static files.
- Since v3.12.0 with `Cache-Control: private, no-cache` and an `ETag`: no
  receipt stays in the browser after signing out ([§ 3](#3-switching-sign-in-on)).
- A PDF comes with `Content-Security-Policy: sandbox`: it runs without scripts
  and without access to the app.
- Limits: photo 3 MB, PDF 10 MB, all together `attachments_max_mb`.

**Privacy of the photo.** The browser scales a meter photo down before the
upload and re-encodes it as JPEG. This drops the EXIF data — including the GPS
location that phones often store. Backups and snapshots contain the photos:
whoever passes on a backup passes on the photos.

**Text recognition in the home network only.** If a text recognition service
is set up (`ocr_endpoint`), the **server** connects to it — never the browser,
whose Content Security Policy only allows its own site. Every address the name
points to must be local (loopback, private networks, `100.64.0.0/10`, IPv6
ULA). Link-local (`169.254.0.0/16`, `fe80::/10`) no longer counts since
v3.4.0: on rented servers that is where the providers' metadata services
answer. The check runs on every call after name
resolution, the connection goes to exactly the checked address, redirects are
not followed. So neither a typo nor a bent DNS entry (DNS rebinding) sends a
meter photo to the internet. There is no switch to lift this; empty means no
connection. The target is set by whoever may change the settings — with sign-in
switched on, only signed-in users and `admin` keys. Setup:
[Text recognition in the home network](../anleitungen/texterkennung.md).

**Outgoing connections** *(v3.4.0)*: weather (Open-Meteo), exchange prices
(SMARD, *v3.15.0* Energy-Charts as the fallback source) and — only when switched on, once a day — the note about new versions
(GitHub, *v3.6.0*) only via HTTPS, also after a redirect, and at most two redirects; text
recognition and evcc in the home network without redirects; reading in the
cloud (only when switched on, *v3.7.0*) only via HTTPS and without redirects.
Every response at most 20 MB — the app aborts a larger one instead of loading it
into memory. **With sign-in, only admins change the note about new versions,
the location and the weather sync** *(v3.12.0)*, like the other addresses in
the network.

**One rule for entered addresses** *(v3.12.0)*. An IPv4 address can be written
in IPv6 in several ways: `::ffff:…` with dots or in hex, shortened or written
out, `::a.b.c.d`, NAT64 (`64:ff9b::/96`) and 6to4 (`2002::/16`). **All three
paths with an entered address check them in one place**, comparing the address
itself, not how it is written:

| Path | Allowed | Embedded IPv4 |
|---|---|---|
| Text recognition, evcc | home network only | counts only as `::ffff:…`, with which the system itself connects via IPv4. NAT64, 6to4 and `::a.b.c.d` go through someone else's translator and are **never home network**. |
| Notifications to Home Assistant | everything except link-local, unspecified (`0.0.0.0/8`, `::`) and the metadata service | **every form counts like the IPv4**; the local NAT64 prefix `64:ff9b:1::/48` is blocked |
| Reading in the cloud | public only | `::ffff:…`, NAT64 and 6to4 count with the IPv4; the deprecated forms `::a.b.c.d` and `::ffff:0:a.b.c.d` are **never public** |

<!-- doc-claim: metadata-blocked (MetadataAddressTest) -->
**Metadata services are blocked on all three paths** *(v3.12.0)*, however they
are written: `169.254.169.254` (link-local anyway), `fd00:ec2::254` and
`100.100.100.200`. The last one lies in `100.64.0.0/10`, which otherwise counts
as home network (CGNAT, Tailscale). **Only this one address is blocked**, not
the network.

### Reading in the cloud *(v3.7.0)*

For the inbox, a cloud service can read the post from your supplier. This is an
**opt-in**: off until someone who manages the installation switches it on
(Connections → Reading mail and photos → “Cloud”). Without this opt-in
no document leaves the home network. All cloud paths, Claude included, are
**experimental**: not yet checked against real-world feedback; the card and the
question before reading say so. Setup:
[Reading in the cloud](../anleitungen/posteingang.md#reading-in-the-cloud).

**Who sees what.**

| Provider | Destination | What leaves |
|---|---|---|
| Claude (Anthropic) | `api.anthropic.com` | the document’s PDF and the task (which kind, which fields) |
| OpenAI-compatible: OpenAI, Mistral, OpenRouter, Google Gemini, own address | `api.openai.com`, `api.mistral.ai`, `openrouter.ai`, `generativelanguage.googleapis.com` or the address you entered | the document’s text (the text layer the browser reads) and the task |

The presets only fill in the address; all of them use the same connection and
the same rules (below). **The list of models** is fetched by the server once the
key is saved (`GET /api/inbox/cloud/models`, admins only): only the key and the
request for the list leave, no document, and only the service that is set up is
asked.

The service sees the whole content of the document — including name, address,
meter, customer and contract number, and amounts. Other data from Energietracker
(readings, contracts, settings) does not go along. Before every reading the app
names the service and its destination. How long the service keeps a request and
what it may use it for is governed by its terms; Energietracker has no influence
on that.

**The API key**

- lives only on the server, in `data/inbox_cloud_key.json` (permissions `0600`,
  blocked for the web server like the rest of `data/`);
- never goes back to the browser — the interface only reports `has_key`, the
  field stays empty;
- is not in `settings.json`, so not in `GET /api/settings`, not in the backup
  and in no snapshot. After restoring a backup on another server it is missing;
  nothing leaves there until someone enters it again;
- appears in no log and no error message. If a service repeats it in its
  answer, the app replaces it with `***`;
- belongs to the host of the address on the OpenAI-compatible path: if someone
  switches the preset (from Mistral to OpenRouter, say), the previous key does
  not go to the new service.

Whoever copies the data directory as a whole (the Docker volume, say) copies the
file along — such a copy is as confidential as the key itself.

**The connection** is made by the server, never by the browser. It is the
counterpart of text recognition: there every address must be in the home
network, here none may be.

- Only `https://`. A name without a dot or with an ending like `.local`,
  `.lan`, `.home.arpa` or `fritz.box` is rejected when saving.
- On every call the server resolves the name, and **every** address must be
  public: no private network, no loopback, no link-local including the metadata
  service, no `100.64.0.0/10`, no multicast. IPv4 in IPv6 (`::ffff:…`, NAT64,
  6to4) counts with the embedded address, the deprecated forms never
  ([One rule for entered addresses](#receipts-and-text-recognition-v310)).
- The connection goes to exactly the checked address, without a proxy from the
  environment and without redirects. The response may be at most 20 MB.

**Only an admin may switch it on**: `PATCH /api/inbox/cloud`, the model list
`GET /api/inbox/cloud/models`, the check of your own service
`GET /api/inbox/local/check` and the `inbox_*` keys in `PATCH /api/settings`
answer members with `403`. *(v3.13.0)* So do the interface, the model and the time
limit of text recognition (`ocr_api`, `ocr_model`, `ocr_timeout_s`) and the events
and hour of the Home Assistant notification (`ha_notify_events`, `ha_notify_hour`):
they apply to everyone. An unchanged value that a page sends along goes through;
members see these fields locked. A test assigns every settings key to a role (admin
or member), so that a new one is not silently open to members. Without sign-in anyone
who can reach the app may do it — like everything else (section 1).

### Inbox *(v3.7.0)*

The inbox reads supplier mail with an AI in your own network
([guide](../anleitungen/posteingang.md)). What goes where:

| What | Where to |
|---|---|
| the PDF | into the receipt store (`data/attachments/`, kind `inbox_pdf`), served like any receipt; in the backup |
| the text layer | read by the **browser** with the bundled PDF.js (without `eval`, no scripts from the PDF) and sent to your own server; it is not stored |
| the text without terms pages | from the **server** to the text recognition service (`ocr_endpoint`) — the same home-network rule as above, checked on every call after name resolution, connected to exactly the checked address |
| the result (values, quotes, pages) | in `inbox.json`, cached per document; in the backup |

- With sign-in switched on, only administrators switch the provider
  (`inbox_provider`, the Local | Cloud switch of the “Reading documents” card) —
  like the text recognition address. “Check connection” only asks your own
  service for its models, with the same home-network rule and without a
  document. The server only
  accepts a provider outside the home network there while an administrator has
  switched on [reading in the cloud](#reading-in-the-cloud-v370) for it and a key
  is stored. It only gets a document after explicit consent in the browser —
  per document, for the queue once for the documents of that run; it is not
  remembered. Without it the server answers `409` and sends nothing.
- A call to the service does not hold the write lock (§ 12); writing only
  happens once the answer is there.
- Taking over goes through the same services and checks as manual entry;
  nothing without a click.

**Ways in *(v3.7.0, package betrieb)*.** Shortcut, folder and email only file
documents — reading and taking over work as above.

- **“Inbox only” key** (`inbox`, § 5): may use `POST /api/inbox` and nothing
  else, not even reading; a lost phone opens no data with it. Without sign-in
  the inbox accepts PDFs from the whole home network — like every other route.
- **Watched folder** `data/posteingang/`: read only with admin rights
  (`POST /api/inbox/folder`), only files directly in the folder that are there
  according to `realpath`; no symbolic links (neither file nor folder nor the
  stores), no sub-folders, no hidden files. A PDF is recognised by its content
  (`%PDF-`), the limit is the same as for uploads (10 MB). Filed files are moved
  to `übernommen/` or `fehler/`, never deleted. The folder lives in the data
  directory, which no web server delivers (§ 9).
- **Email via Home Assistant**: the attachment comes as Base64 in the JSON body;
  the same checks as for uploads. Only Home Assistant knows the mailbox
  credentials.

### AI assistants (MCP) *(v3.12.0)*

The AI interface `POST /api/mcp` is off by default; only an admin can switch it
on, and `ET_MCP=off` locks it for good. Setup:
[Connect an AI assistant](../anleitungen/ki-assistent.md).

- **Always a key of its own** with scope `mcp` (read) or `mcp_write` (read and
  propose), even without sign-in and in proxy mode. It only counts at
  `/api/mcp` (`mcp_write` also at `POST /api/inbox`); other keys and sessions do
  not count there. Never in the URL.
- **No browser:** a request with a foreign `Origin` is rejected, and there is
  no CORS. AI programs send no `Origin`.
- **Writing only in two steps:** a proposal writes nothing; it is applied only
  with its ID and the summary word for word, within 15 minutes, once, with the
  same key. The server builds the summary from structured data, never from
  document text; it states amounts, prices and deadlines.
- **Confirmation in the app (`mcp_apply_in_app`, on by default):** `apply_proposal`
  then writes nothing; a person with admin rights applies in the interface, CSRF like
  every action there, for up to 24 hours. Apply and reject accept no key (`403`, even
  without sign-in) and only work from the app’s own interface. This protects against a
  script with the key, a program set to “always allow” and injected instructions in
  documents. **Without sign-in**, however, any program in the home network can operate the
  app and present itself as a browser, including an AI with network or shell access of its
  own: **only sign-in helps against that.** With the switch off, only the request to the
  program remains (`requiresUserInteraction`); whether programs honour it has not been
  checked.
- **Foreign text** (names, notes, quotes) appears cleaned and shortened only in
  the field `untrusted`, never in descriptions, instructions or summaries.
- **What never goes out:** `data/auth.json` and any key or hash, settings with
  network addresses, people and roles, backups, logs, proposals of other keys.
  Identifiers and original PDFs only with `mcp_share_identifiers` or
  `mcp_share_documents` (off by default). Without the first switch the app also replaces
  numbers it knows in quotes, text values, file names, provider, tariff, notes, names and in
  the title and text of hints and rights findings *(v3.12.0)*.
  Provider and tariff themselves do not count as identifiers, the app does not recognise a
  short number without a label, and what the AI reads from an original itself, it cannot
  hold back.
- **No tools** for settings, people, keys, backups or deleting; no tool fetches
  an address or starts reading in the cloud.
- **Rate limits** per key and a block after wrong keys per address
  ([Limits](../anleitungen/ki-assistent.md#limits)). Proposals and log live
  under `data/mcp/`, not in the backup. Filing in the inbox with the AI key also has its
  bucket, a smaller body limit and a line in the log, and it only works with the interface
  switched on.
- **From the internet** only through a reverse proxy with HTTPS that lets only
  `/api/mcp` through; v3.12.0 offers no OAuth
  ([From the cloud](../anleitungen/ki-assistent.md#from-the-cloud-only-with-your-own-https-access)).

## 10. Logging and troubleshooting

- `ET_DEBUG=1` writes file, line and exception type into error responses — set
  it only briefly for troubleshooting, never permanently in open operation.
- A `500` names an error ID (`error_id`); the log holds the same ID (Docker:
  `docker logs energietracker`). Since v3.10.0 only for unexpected errors:
  when a service refuses or does not answer (such as `502` or `504` when
  reading in the cloud), its reason is in the answer and in the log as
  `warning`, without an error ID.
- Snapshots and backups contain all user data. `data/auth.json` (password hash,
  token hashes, keys) is **not** part of the backup — after a move, set up
  sign-in and the token again.
- **No credentials in the log** *(v3.12.0)*. The app writes the request URI
  with every message, but without the values of `token`, `key`, `password`,
  `secret` and related parameters and without anything that looks like a key
  of the app (`etk_…`, `et_…`); `***` stands there instead. The image's nginx
  access log names only the path, a query shows as `?...`.
- **Your own web server:** the default format of Apache (`combined`, `%r`) and
  nginx (`$request`) writes the whole address including the calendar
  subscription's `?token=…` into the access log. If you pass the log on, use a
  format without the query: with Apache `%m %U %H` instead of `%r`, with nginx
  the `et_main` format from `docker/nginx.conf`.

  ```apache
  LogFormat "%h %l %u %t \"%m %U %H\" %>s %b \"%{Referer}i\" \"%{User-Agent}i\"" et_without_query
  CustomLog ${APACHE_LOG_DIR}/access.log et_without_query
  ```

- **Only the web server reads files with secrets** *(v3.12.0)*. The app writes
  `auth.json` (session secret, password, token and key hashes),
  `inbox_cloud_key.json` and `ha_notify_secret.json` with permissions `0600`;
  all other files stay `0644`. The app converts older installations on the next
  request. Backing up the data directory from the host needs `root` or the web
  server's user (Docker: UID 82, rootless: UID 10001, Synology: `http`). If the
  container's UID changes, hand the folder to the new UID (`chown -R`);
  otherwise the app can no longer read these files and answers `503`.

## 11. Checklist before exposing it

- [ ] Sign-in switched on (§ 3) or proxy sign-in with `ET_PROXY_USER_HEADER` (§ 6)
- [ ] HTTPS via the reverse proxy (§ 7)
- [ ] Home Assistant with a token, the way back with a `read` key (§ 4)
- [ ] Calendar subscription only with a calendar key in the link (§ 5)
- [ ] `data/` & co. return `404` — the security check shows it (§ 9)
- [ ] Host list set: Settings → Access and security or `ET_ALLOWED_HOSTS` (§ 8)
- [ ] `ET_DEBUG` not set (§ 10)
- [ ] Docker: hardened or without root, port only on `127.0.0.1` behind the reverse proxy (§ 13)
- [ ] Better still: VPN instead of exposure (§ 1)

## 12. Size limits and write lock *(v3.4.0)*

**Size of a request.** The app checks the declared size before it reads a
single byte, and reads the body only after sign-in. Up to v3.3 it read every
request in full beforehand — a few parallel requests from one device without
sign-in brought a NAS to its memory limit.

| Route | At most |
|---|---|
| reachable without sign-in: `POST /api/ingest`, `POST /api/session` | 1 MB |
| receipts, inbox (`POST /api/inbox`, *v3.7.0*), CSV and time-series imports (`…/import-csv`, `…/import-series`, `…/import-evcc`) | 256 MB |
| backup import (`POST /api/backup/import`) *(v3.15.0, 256 MB before)* | 1 GB |
| all others | 8 MB |

Above that the app answers `413`. In the Docker image nginx sets the same
limits (`client_max_body_size` 8 MB, 256 MB or 1 GB only for these routes). *(v3.15.0)* The app reads the receipts
of a backup file by file; memory does not grow with them. With
**Apache** the equivalent belongs in the server or VirtualHost configuration —
`LimitRequestBody` is only allowed in `.htaccess` with `AllowOverride All` and
would otherwise answer every request with `500`:

```apache
LimitRequestBody 8388608
<LocationMatch "/api(\.php/api)?/(attachments|inbox|.+/import-(csv|series|evcc))$">
    LimitRequestBody 268435456
</LocationMatch>
<LocationMatch "/api(\.php/api)?/backup/import$">
    LimitRequestBody 1073741824
</LocationMatch>
```

**Write lock.** Writing requests run one after another (otherwise changes would
be lost with simultaneous writers). Since v3.4.0 a call to an outside service
no longer holds the lock: text recognition writes nothing and does not lock at
all, weather, SMARD and evcc first fetch the data and only lock for writing.
Up to v3.3 a text recognition blocked every write for up to five minutes,
including the Home Assistant push. If a request waits longer than 15 seconds
for the lock, the app answers `503` with `Retry-After: 5` instead of waiting
forever (`ET_LOCK_WAIT_S` changes the deadline, 1 to 120 seconds).

## 13. Hardening the container *(v3.4.0)*

**php-fpm internal only.** The base image lets php-fpm listen on all
interfaces. Since v3.4.0 the image binds it to `127.0.0.1`; other containers on
the same Docker network — with `network_mode: host` every device on the
network — no longer reach FastCGI directly, past any sign-in. CI checks this on
every run against the running container.

**Hardened operation.** If you like, start the container with fewer rights: no
new privileges, only the capabilities needed, a read-only file system and the
port only on `127.0.0.1` behind a reverse proxy. The example is in
[Docker operation](docker.md#hardened-operation-v340); CI starts the image
exactly like that on every run.

**Without root *(v3.5.0)*.** The variant with the suffix `-rootless` goes one
step further: no process runs as root, the container needs not a single
capability, and the start changes no rights. In return the data folder must
belong to the container's UID (10001) — example and switch-over in
[Docker operation → Without root](docker.md#without-root-v350). CI starts this
variant on every run as well and checks that no process runs with UID 0.

**Current base image.** Every week GitHub rebuilds the latest release tag on
the current base image (same code, new packages; since v3.5.0 both variants)
and scans the images for known vulnerabilities. A pinned tag such as `3.4.0` thus receives security updates of
Alpine and PHP without anything in the app changing.

**Signed and checked *(v3.10.0)*.** Every published image is signed with
cosign, every weekly rebuild too; a software bill of materials (SBOM) and a
provenance attestation are attached. The image is scanned right after every
release and after every rebuild; only vulnerabilities with an available fix
are reported. For a critical or high vulnerability with a fix the image is
rebuilt within 7 days ([SECURITY.md](../../../SECURITY.md)), and the Home
Assistant app gets a new patch version, so that Home Assistant fetches the
rebuilt image. The image no
longer contains Python or supervisord. How to check:
[Docker → Checking signature and SBOM](docker.md#checking-signature-and-sbom-v3100).

## 14. Found a vulnerability?

Please do **not** report it as a public issue, but as described in
[`SECURITY.md`](../../../SECURITY.md). You will receive an acknowledgement of
receipt within 7 days.

---

[← Compendium index](../README.md) · [Docker operation](docker.md) ·
[API reference](../referenz/api.md)
