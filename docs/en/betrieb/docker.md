# Docker operation (for beginners)

**English** · [Deutsch](../../betrieb/docker.md)

> Applies from **v1.7.3**. This chapter explains step by step how to run
> Energietracker as a Docker container — even without prior Docker knowledge. If you
> prefer a "classic" install with PHP/nginx, see
> [Installation & operation](installation.md).

---

## Why Docker?

A **container** is a ready-packed box that already contains everything
Energietracker needs (PHP 8.6, nginx, the app code). You need to install **nothing**
on your computer/server except Docker. Advantages:

- **One command, runs everywhere** the same (Mac, Linux, Windows, Synology/NAS).
- **Clean separation** of the app and your data — a new container leaves your data
  directory in place. (If an update raises the data schema, Energietracker adapts
  the files once, see [Performing updates](#performing-updates).)
- **No manual PHP/nginx setup.**

For this you need **Docker Desktop** (Mac/Windows) or **Docker Engine** (Linux).
Check whether Docker is running:

```bash
docker --version
```

---

## The two building blocks: image and container

- **Image** = the immutable template (loaded from the internet). Address:
  `ghcr.io/bingerminger/energietracker`.
- **Container** = a running instance of this image.

The official image is **multi-arch** (`linux/amd64` **and** `linux/arm64`), so it
runs natively on Intel/AMD servers **and** on Apple Silicon (M1–M4) as well as ARM
NAS.

For 32-bit ARM (`linux/arm/v7`, older Raspberry Pi and NAS) there is no published
image yet. A trial run in CI already builds and starts it (since v3.1.0); the
platform joins the published image once that run passes reliably.

**What the image contains (since v3.4.0):** besides the app, its handbook — the
documentation in German and English with its images, plus the CHANGELOG. Help
shows it in the app, matching the version of the image and without internet
access. Tests, tools, templates and promotional images stay outside.

---

## Where is my data? (the most important part!)

Energietracker stores everything as JSON files in the container folder `/data`. **So
that your data survives a container update, you must "mirror" `/data` out of the
container onto your host** — this is called a *volume*.

```
-v "$PWD/data:/data"
   └── host folder ──┘ └─ folder in the container
```

`$PWD/data` is the subfolder `data` in the current directory. So your Energietracker
data always lives there, no matter how often you rebuild the container.

> [!WARNING]
> **Without a `-v` volume your data is gone as soon as the container is
> deleted.** Always mount a volume.

### Folder or named volume?

- **Folder** (`-v "$PWD/data:/data"`, as in `docker-compose.yml`): the JSON
  files are visible on the host — handy on a NAS.
- **Named volume** (`-v energietracker-data:/data`): Docker manages the storage
  itself. The data survives updates just the same; back it up through the app
  (Settings → Data and backup → Download backup).

> **Docker Desktop (Mac, Windows):** a folder under your home directory can only
> be mounted if it is shared under Settings → Resources → File sharing.
> Otherwise the container does not start — it stays "Created", and Docker
> Desktop reports an error (`mounts denied`, in the interface often just
> "HTTP 500"). A named volume is the easiest choice there.

**Folder for supplier mail *(v3.7.0)*.** PDFs in `/data/posteingang/` move into
the [inbox](../anleitungen/posteingang.md#watched-folder) — with the folder
volume that is `./data/posteingang/` on the host. With a named volume, mount a
host folder just for this:

```
-v energietracker-data:/data -v "$PWD/posteingang:/data/posteingang"
```

The folder must be writable for the container user (afterwards the file moves
to `übernommen/` or `fehler/`).

---

## Variant A — `docker compose` (recommended)

This is the simplest and most robust way. You only need the bundled
`docker-compose.yml` from the project.

```bash
# in the project folder (where docker-compose.yml is)
docker compose up -d
```

- `up` starts the container, `-d` lets it run in the background.
- Open in the browser: **<http://localhost:8080>**
- The container is always called **`energietracker`** (set in the compose file via
  `container_name`) and restarts automatically after a reboot
  (`restart: unless-stopped`).

Useful follow-up commands:

```bash
docker compose logs -f      # watch the logs live (JSON Lines, see below)
docker compose down         # stop & remove the container (data stays!)
docker compose pull         # fetch the image named in docker-compose.yml
docker compose up -d        # … and restart with it
```

---

## Variant B — `docker run` (without Compose)

```bash
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v "$PWD/data:/data" \
  ghcr.io/bingerminger/energietracker:3
```

Line by line:

| Part | Meaning |
|------|-----------|
| `-d` | in the background (detached) |
| `--name energietracker` | **fixed container name** |
| `--restart unless-stopped` | starts the container again after a reboot and after a failure, unless you stopped it yourself (since v3.10.0 the container ends when nginx or php-fpm fails, see [Building your own image](#building-your-own-image-optional)) |
| `-p 8080:80` | host port 8080 → container port 80 |
| `-v "$PWD/data:/data"` | data volume (see above) |
| `…/energietracker:3` | the image including the tag: `:3` stays on the newest 3.x and never jumps to a new major version unasked; `:latest` is always the newest, `:3.5.1` a fixed version |

> [!WARNING]
> **If you leave out `--name energietracker`, Docker assigns a random name** like
> `thirsty_archimedes`. With `--name` the container is always called
> `energietracker` — clearer with `docker ps`, `docker logs` etc.

---

## Synology Container Manager

On a Synology with DSM 7.2 the image runs in the **Container Manager** (package
from the Package Center; ARM and Intel models, the image is multi-arch):

1. Create a folder for the data, for example `docker/energietracker` in the
   shared folder `docker`.
2. **Container Manager → Project → Create**, the same folder as path, "Create
   docker-compose.yml" as source and this content:

   ```yaml
   services:
     energietracker:
       image: ghcr.io/bingerminger/energietracker:3
       container_name: energietracker
       restart: unless-stopped
       ports:
         - "8080:80"
       volumes:
         - ./data:/data
   ```

3. Start the project and open `http://<NAS address>:8080`.

Updates: in the project "Action → Build" after pulling the new image, or set the
tag in the file to the new version. HTTPS comes through the DSM reverse proxy
(Control Panel → Login Portal → Advanced → Reverse Proxy) with a Let's Encrypt
certificate. Without a container it also works through Web Station — see
[Web server](webserver.md#synology-web-station).

---

## Unraid

Since v3.1.0 the project ships a template for the Unraid Docker tab:
[`deploy/unraid/energietracker.xml`](../../../deploy/unraid/energietracker.xml).
Energietracker is not listed in Community Applications yet, so the template
goes onto the server by hand.

1. Load the template into the folder for your own templates (Unraid terminal,
   the `>_` icon at the top right):

   ```bash
   wget -O /boot/config/plugins/dockerMan/templates-user/my-Energietracker.xml \
     https://raw.githubusercontent.com/Bingerminger/energietracker/main/deploy/unraid/energietracker.xml
   ```

2. **Docker → Add Container**, under *Template* pick “Energietracker” (user
   templates).
3. The defaults usually fit: port **8080** on the host (the container always
   listens on 80), data under **`/mnt/user/appdata/energietracker`** (`/data`
   in the container). The `ET_*` variables are under *Show more settings*, all
   optional. **Apply** starts the container.
4. Open it via the container icon → *WebUI*.

The template uses `:latest`. If you want to apply updates deliberately, set a
fixed version under *Repository* (see [Which tag should I use?](#which-tag-should-i-use)).

**Permissions:** Unraid shares belong to `nobody:users` (99:100). On start the
container hands `/data` to its web server user `www-data` (UID 82) if the owner
is wrong — on the host the folder then belongs to UID 82. If the Unraid tool
*New Permissions* resets the permissions, restart the container; it changes
them back.

> **How it was checked (October 2026):** the template is checked against the
> format Unraid's Docker tab writes (compared with templates from Community
> Applications) and against the image: port, data path and every environment
> variable of the table below except `ET_DATA_DIR`, `ET_LOG_FILE` and
> `ET_DEBUG` — a test keeps template, image and documentation together. Icon,
> images and links are reachable. The template has not been tried on an
> Unraid server.

---

## CasaOS and ZimaOS

Since v3.1.0 a compose file in the CasaOS format is included:
[`deploy/casaos/docker-compose.yml`](../../../deploy/casaos/docker-compose.yml).
It pins the current version, port **8080**, data under
`/DATA/AppData/$AppID/data` (`/data` in the container).

1. In CasaOS (or ZimaOS), in the *Apps* area click **+** → **Custom Install**
   (install a customised app).
2. Choose **Import** at the top right, paste the file’s content and apply it.
3. Install, then open the app through its icon.

For an update, set the tag under `image:` and `version:` to the new version.

---

## Umbrel

[`deploy/umbrel/`](../../../deploy/umbrel/) contains, since v3.1.0, the template
for an Umbrel package (`umbrel-app.yml` and `docker-compose.yml`) — for your own
community app store or a later submission to the official store. Energietracker
is not listed there yet.

- Umbrel’s `app_proxy` sits in front of the app: whoever opens the interface
  signs in to Umbrel.
- The exception is the Home Assistant push: `/api/ingest` and
  `/api.php/api/ingest` are in `PROXY_AUTH_WHITELIST` and reachable without the
  Umbrel cookie. So create an ingest token in the app (Connections → Home
  Assistant), otherwise anyone on the network can send readings.
- Every other path requires the Umbrel sign-in, including `/api/summary`
  (values back to Home Assistant) and the calendar subscription. If you need
  them from outside, add them to `PROXY_AUTH_WHITELIST` and switch on the app’s
  own sign-in ([Security & network operation](sicherheit.md)).
- The data lives under `${APP_DATA_DIR}/data` (`/data` in the container).
- For a submission the image has to be pinned by digest (`repo:tag@sha256:…`);
  the file says what is still missing.

---

## Home Assistant

With Home Assistant OS you do not need your own container: since v3.5.0 the
same image runs as a Home Assistant app (formerly “add-on”) with an entry in
the sidebar — [As an app in Home Assistant OS](../anleitungen/home-assistant.md#as-an-app-in-home-assistant-os).
If you run the container next to Home Assistant (Container or Core
installation) or embed it yourself, the specifics are in the
[Home Assistant](../anleitungen/home-assistant.md) guide.

---

## Which tag should I use?

| Tag | Meaning | Recommendation |
|-----|-----------|------------|
| `:X.Y.Z` (e.g. the current version from the CHANGELOG) | exactly this version | **Production** — predictable |
| `:X.Y` | newest X.Y.z | bugfixes automatically |
| `:X` (e.g. `:3`) | newest X.y.z, never jumps to a new major version | new features and fixes automatically; default of `docker-compose.yml` |
| `:latest` | always the newest | for trying out |

The bundled `docker-compose.yml` uses `:3`.

Since v3.5.0 each of these tags also exists without root, with the suffix
`-rootless` (`X.Y.Z-rootless`, `X.Y-rootless`, `X-rootless`, `latest-rootless`) —
[Without root](#without-root-v350).

Since v3.4.0 GitHub rebuilds the latest release tag **every week** on the
current base image (same code, current Alpine and PHP packages) and pushes it
under the same names (`X.Y.Z`, `X.Y`, `X`, `latest`), since v3.5.0 the variant without
root as well. A pinned
tag thus receives security updates of the underlying system;
`docker compose pull` fetches them.

**What you notice:** the rebuild runs on Tuesdays on a schedule (GitHub often
starts it hours later) and shows up under “Actions” as “Docker Rebuild”. It is
not a new release and not new code. Afterwards the same tag points to an image
with a new digest. Watchtower, Diun or Portainer therefore report “update
available”, and GHCR counts downloads per version from zero again; the
package’s total stays. Whoever pins an image by digest (`@sha256:…`) only gets
the security updates after updating the digest.

Best practice for a server: pin a **concrete version number** and perform updates
consciously.

---

## First start: set up, empty or sample household?

On the very first start with an empty `data` volume, Energietracker creates a fresh,
empty data directory, **without meters** (since v3.14.0). In the browser the assistant
then starts; at the station “Look or set up” it asks **“How would you like to start?”**:

1. **“Set up my home”:** on to data and level, then exactly the meters your home needs
   ([Getting started](../einstieg/erste-schritte.md), [How to set up](../einstieg/so-richtest-du-ein.md)).
2. **“Start empty”:** no questions; the “Getting started” list guides you.
3. **“View a sample household”:** load one of six sample households, with a backup
   first and **“Leave”** back to the state before.

Small, at the first station, **“Restore a backup”**, for instance the bundled
[`demo-data/energietracker-demo-backup.json`](../../../demo-data/energietracker-demo-backup.json)
or the backup of another installation. Here, too, the app first creates a snapshot of
the current data (N1004).

---

## Viewing logs (troubleshooting)

Energietracker writes structured logs (one JSON object per line) to `stderr` — they
appear directly in the Docker logs:

```bash
docker logs -f energietracker
# or with Compose:
docker compose logs -f
```

You get more detail (e.g. one entry per HTTP request) by setting the log level to
`debug`:

```bash
docker run -e ET_LOG_LEVEL=debug …   # or in docker-compose.yml under environment:
```

---

## Configuration via environment variables

| Variable | Default | Effect |
|----------|---------|---------|
| `ET_DATA_DIR` | `/data` | data path in the container (normally do not change) |
| `ET_LOG_DEST` | `stderr` | `stderr` \| `file` \| `null` |
| `ET_LOG_LEVEL` | `info` | `debug` \| `info` \| `warning` \| `error` |
| `ET_LOG_FILE` | `<dataDir>/logs/app.log` | path when `ET_LOG_DEST=file` |
| `ET_AUTH` | *(empty)* | *(v2.6.0)* `off` \| `password` \| `proxy` — fixes the sign-in mode; empty = switchable in the settings. `ET_AUTH=off` is also the emergency exit for a forgotten password |
| `ET_ADMIN_PASSWORD_HASH` | *(empty)* | *(v2.6.0)* the password as a `password_hash()` value; in Compose double every `$` |
| `ET_TRUSTED_PROXIES` | *(empty)* | *(v2.6.0)* addresses/networks of the upstream proxy (comma-separated, CIDR allowed) — a user header only counts from there, and only from there does `X-Forwarded-For` count for the lock after failed attempts (v3.4.0) |
| `ET_PROXY_USER_HEADER` | *(empty)* | *(v3.4.0)* the one header proxy mode reads the user from (e.g. `X-Forwarded-User`); recommended for every proxy except Home Assistant Ingress — [Security § 6](sicherheit.md#6-sign-in-via-an-upstream-proxy) |
| `ET_ALLOWED_HOSTS` | *(empty = all)* | *(v2.6.0)* allowed host names, comma-separated, `*.domain` possible; others → 421. IP addresses and `localhost` always. Since v3.4.0 also in the settings (`allowed_hosts`); both lists apply |
| `ET_LOCK_WAIT_S` | `15` | *(v3.4.0)* how long a writing request waits for the write lock (1–120 s), then `503` with `Retry-After` |
| `ET_INBOX_DIR` | *(empty = `<dataDir>/posteingang`)* | *(v3.9.0)* your own [watched folder](../anleitungen/posteingang.md#watched-folder) for the inbox, absolute path, also outside the data directory (the Home Assistant app sets `/share/energietracker/posteingang`). The image creates it at start and hands it to `www-data`; without root (variant `rootless`) it must be writable for the container’s user |
| `ET_CA_FILE` | *(empty)* | *(v3.10.0)* your own root certificate (PEM file in the container, several certificates are fine) for connections into the home network: Home Assistant, text recognition, reading in the home network, evcc. Applies **in addition** to the image's root certificates, checking stays on; mount the file read-only. The same works in the settings (`home_ca_pem`), see [Home Assistant, HTTPS with your own certificate](../anleitungen/home-assistant.md#https-with-your-own-certificate-v3100) |
| `ET_MCP` | *(empty)* | *(v3.12.0)* `off` (also `0`, `false`, `no`) locks the [AI interface](../anleitungen/ki-assistent.md) for good, even when the switch in the settings is on; empty = the switch decides (off by default) |
| `ET_WEATHER` | *(empty)* | *(v3.14.0)* `off`, `0`, `false` or `no` (as with `ET_MCP`) locks every request to Open-Meteo for good: archive, forecast, climate normal and place search. The [weather sync](../referenz/einstellungen.md#location-and-sync) then answers `skipped` without an error and writes nothing. The place search shows a grey note that weather requests are switched off (`403`, code `errors.weather.off`). Temperatures then only come from a CSV file or by hand. Meant for tests and for operators who want no request to the outside; empty = the sync runs as set |
| `ET_MARKET_PRICES` | *(empty)* | *(v3.15.0)* `off`, `0`, `false` or `no` (as with `ET_WEATHER`) locks every request for wholesale prices for good: SMARD and the fallback source Energy-Charts, monthly means and quarter hours. The buttons “Load from SMARD” and “Load wholesale prices” say so (`403` as for the weather, code `errors.marketPrices.off`). Monthly means then only come from a file. Empty = requests only on a button press as before |
| `ET_CACHE` | *(empty)* | *(v3.14.0)* With `off` the app no longer keeps computed results between two requests. Every request then computes all monthly values again, as up to v3.13. `0`, `false` and `no` do the same. Empty = the app keeps the results in the `cache/` folder of the data directory ([Results across requests](webserver.md#results-across-requests-v3140)). Meant for troubleshooting and for comparisons |
| `ET_FPM_MAX_CHILDREN` | `5` | *(v3.15.0)* how many PHP processes at most answer requests at the same time (whole number from 1 to 100). Each process may use up to `memory_limit`. **On a small device 1 or 2**; since v3.15.0 the start page asks with one combined request, one process is enough for a household. An invalid value gives a warning in the log and the default |
| `ET_FRAME_ANCESTORS` | *(empty)* | *(v2.6.0)* origins allowed to embed the app (e.g. the Home Assistant dashboard) |
| `ET_DEBUG` | *(empty)* | *(v2.6.0)* `1` = file/line in error responses — only briefly for troubleshooting |

With `docker run` via `-e NAME=value`, with Compose under `environment:`.
What sign-in does and when you need it:
[Security & network operation](sicherheit.md).

**Your own root certificate with Docker Compose** *(v3.11.0, GitHub #36)*:
mount the file read-only under `volumes:` and name its path in `ET_CA_FILE`.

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
`chmod 644 certs/my-root-ca.pem` (also in the variant without root). Mount only
the certificate, never the private key. The diagnostics under Settings → System
show whether the app can read the file.

**PHP settings (since v2.6.0):** the image ships its own `php.ini` —
`max_execution_time` 120 s, error display off, OPcache on. Since v3.15.0 it runs
on **PHP 8.6** (v3.4.0 to v3.14 on PHP 8.5; OPcache is built in). From 8.6 on the
base image no longer ships the `mbstring` extension; the image builds it itself,
checks every extension the app needs while building and stops the build if one
is missing. Since v3.1.0
`post_max_size`/`upload_max_filesize` **256 MB** and `memory_limit` **768 MB**
(previously 32 MB and 256 MB): with receipts (photos, PDFs) a
backup quickly grows. *(v3.15.0)* Uploading a backup works up to **1 GB** (`post_max_size` 1024 MB, nginx only for
`/api/backup/import`); the app reads the receipts in it file by file, memory no longer grows with them (up to v3.14
restoring needed about two and a half times the backup). If it is larger, put the file into `data/backups/` in the volume
([limit per installation](webserver.md#upload-limits-and-php-memory-v310)). Since v3.4.0 nginx accepts large requests
only for receipts and the CSV/time-series imports (256 MB) and for restoring a backup, otherwise at most 8 MB
(`client_max_body_size`; v3.1 to v3.3 256 MB everywhere) —
[Size limits](sicherheit.md#12-size-limits-and-write-lock-v340). Up to v2.5.3 the PHP defaults applied (128 MB, 8 MB); a backup with
many years of daily data could not be restored with them. Also since v3.1.0,
nginx waits up to **310 seconds** for PHP (`fastcgi_read_timeout`, previously
120 s): text recognition in the home network may take up to 300 seconds
(`ocr_timeout_s`), which happens on a NAS without a graphics card. Under Linux,
waiting for the service does not count towards `max_execution_time`. Since
v3.7.0 nginx waits up to **660 seconds** when the inbox recognises and reads a
document (`/api/inbox/{id}/classify` and `/extract`): a cloud service may take
up to 600 seconds to answer (`inbox_cloud_timeout_s`), and PHP raises its limit
to 660 seconds for that. All other routes stay at 310 seconds. If your own
reverse proxy sits in front, its time limit applies as well.

**Health check:** the container queries `GET /api/health`. Since v2.6.0 the
endpoint answers a real fault (data not writable, corrupt file, data newer than
the app) with HTTP 503 — Docker then shows the container as *unhealthy*.

---

## Performing updates

1. **Download a backup:** *Settings → Data and backup → Backup and restore → Download
   backup*. This is your way back — a schema migration cannot be undone.
2. **Read the CHANGELOG:** whatever is listed under “Migration” applies to you.
3. **Fetch the new version:**

```bash
# Compose: first set the tag in docker-compose.yml to the new version
# (or run `git pull` in the project folder — then it is already there)
docker compose pull && docker compose up -d

# docker run
docker pull ghcr.io/bingerminger/energietracker:X.Y.Z
docker rm -f energietracker
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v "$PWD/data:/data" ghcr.io/bingerminger/energietracker:X.Y.Z
```

> `docker compose pull` fetches exactly the image named in `docker-compose.yml`.
> Without a changed tag you get the same version again.

Your data stays in the host volume. If the new version needs a new data schema,
Energietracker adapts the files on first start and first stores a snapshot in
`data/backups/` (`pre-migration-…`, since v2.5.3). It does not replace the way
back: an older version cannot read the new schema — you can only go back with the
old version **and** the backup from step 1. Since v2.6.0 an older version
recognises newer data and **writes nothing** (HTTP 503, `/api/health` reports
`error`) instead of silently stamping it back to the old schema as up to v2.5.3.

---

## Backing up & restoring data

- **Back up:** *Settings → Data and backup → Backup and restore → Download backup*
  downloads a JSON file with all your data.
- **Restore:** the same place → *Restore a backup…*. Since v2.6.0 the app checks the
  backup completely first and shows a preview; a faulty backup changes nothing.
  Before overwriting, Energietracker automatically creates a snapshot. *(v3.14.0)*
  **Entries without their meter or group** from an older version (for example
  deliveries to a tank that no longer exists) and **values by older rules** (for
  example a reading in the year 0150) are restored as saved; the preview names
  them as a notice. Up to v3.13 the app rejected such a backup, even its own.
  *(v3.14.0)* Afterwards the list **“Back in service”** guides you through
  sign-ins, tokens and connections ([Getting started](../einstieg/erste-schritte.md));
  “Check connections” ticks itself off as soon as you open the “Connections”
  page. The weather location comes along unchanged.
- **Stored backups** (since v2.6.0, in `data/backups/`): *Settings → Data and backup → Backup and restore → Stored
  backups* lists them with time and occasion; download, restore or delete
  them from there. Automatic ones are cleaned up after 30 days (at least
  three per occasion remain), your own after ten. Your own household before a
  sample household stays permanently after “Start empty” *(v3.15.0)*.
- On the file level everything is in the mounted `data/` folder — you can
  additionally back it up classically (copy it).
- **Receipts** (since v3.1.0): photos of meter readings live in
  `data/attachments/` and are part of every backup and every snapshot. So the
  volume grows with every photo — once for the file, once per snapshot in
  `data/backups/`. Settings → Data and backup shows above the backup buttons how much the
  receipts take; `attachments_max_mb` sets the upper limit (default 500 MB).

---

## Building your own image (optional)

If you have adapted the code yourself, build locally:

```bash
docker build -t energietracker .
docker run -d --name energietracker --restart unless-stopped -p 8080:80 \
  -v "$PWD/data:/data" energietracker
```

The image bundles nginx + php-fpm and uses the endpoint `GET /api/health` for
the container `HEALTHCHECK`. Since v3.4.0 php-fpm listens only on
`127.0.0.1:9000` (own pool file `zzz-energietracker.conf`); other containers
cannot reach FastCGI.

**Start and stop (since v3.10.0):** a small shell script (`docker/start.sh`)
starts both services; up to v3.9 it was `supervisord`. So `supervisor` and
Python are no longer in the image. The script

- passes the stop signal on to nginx and php-fpm: `docker stop` ends after a
  moment with exit code 0, not only after Docker's grace period;
- ends the container with an error code as soon as one of the two services
  ends. The log then shows `"msg":"Dienst beendet, Container endet"` (service
  ended, container ends) with the name of the service. Docker restarts it
  through the restart policy (`restart: unless-stopped` in
  `docker-compose.yml`, `--restart unless-stopped` with `docker run`), in Home
  Assistant the app's watchdog does. Up to v3.9 `supervisord` restarted the
  service inside the container.

---

## Checking signature and SBOM *(v3.10.0)*

Since v3.10.0 every published image is signed, every weekly rebuild too. The
signature is made without a key using [cosign](https://docs.sigstore.dev/):
the certificate names the GitHub workflow that built the image, and the
signature is recorded in the public transparency log (Rekor). Check it with
cosign 3 or newer:

```bash
cosign verify ghcr.io/bingerminger/energietracker:3 \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com \
  --certificate-identity-regexp '^https://github\.com/Bingerminger/energietracker/\.github/workflows/docker-(publish|rebuild)\.yml@refs/'
```

The same works for every other tag, `-rootless` included. Without a match
cosign stops with an error message; images before v3.10.0 are not signed.

Software bill of materials (SBOM) and provenance attestation have been part of
the image since v2.6.0:

```bash
docker buildx imagetools inspect ghcr.io/bingerminger/energietracker:3 --format '{{ json .SBOM }}'
docker buildx imagetools inspect ghcr.io/bingerminger/energietracker:3 --format '{{ json .Provenance }}'
```

After every release and every weekly rebuild GitHub checks the image for known
vulnerabilities (Grype, only findings with an available fix). Deadlines and how
to report: [SECURITY.md](../../../SECURITY.md).

---

## Hardened operation *(v3.4.0)*

If you want the container to run with fewer rights: no new privileges, only the
capabilities nginx, php-fpm and the start need, a read-only file system (only
`/data` and volatile `tmpfs` are written) and the port only on `127.0.0.1` —
then reachable through a reverse proxy on the same machine. CI starts the image
exactly like that on every run.

```yaml
services:
  energietracker:
    image: ghcr.io/bingerminger/energietracker:X.Y.Z
    container_name: energietracker
    restart: unless-stopped
    ports:
      - "127.0.0.1:8080:80"
    volumes:
      - ./data:/data
    security_opt:
      - no-new-privileges:true
    cap_drop:
      - ALL
    cap_add:
      - CHOWN
      - DAC_OVERRIDE
      - KILL
      - NET_BIND_SERVICE
      - SETGID
      - SETUID
    read_only: true
    tmpfs:
      - /run
      - /tmp
      - /var/lib/nginx/tmp:mode=0755
```

Operation needs the six capabilities: `CHOWN` sets `/data` to `www-data`,
`SETUID`/`SETGID` let php-fpm and nginx start their worker processes as their
own user, `KILL` lets them end these again, `NET_BIND_SERVICE` opens port 80,
`DAC_OVERRIDE` lets the start look into `/data`. Without a reverse proxy on the
same machine, drop `127.0.0.1:`.

---

## Without root *(v3.5.0)*

Since v3.5.0 the image also comes as a variant in which **no process runs as
root** — for platforms that refuse root containers (such as Kubernetes with
`runAsNonRoot`), or when you want to allow the container as little as
possible. App, environment variables and data path `/data` are the same. The
standard image stays unchanged and remains the basis of the templates for
Unraid, CasaOS and Umbrel.

| | Standard | Without root |
|---|---|---|
| Tags | `X.Y.Z`, `X.Y`, `X`, `latest` | `X.Y.Z-rootless`, `X.Y-rootless`, `X-rootless`, `latest-rootless` |
| User | starts as root; nginx and php-fpm work as their own users | UID `10001`, group `0` throughout |
| Port in the container | `80` | `8080` |
| Rights on `/data` | the start sets them to `www-data` (UID 82) | the start changes nothing — `/data` must be writable for UID 10001 |
| Capabilities | six ([Hardened operation](#hardened-operation-v340)) | none |

The platforms are the same (`linux/amd64`, `linux/arm64`), and GitHub rebuilds
this variant every week and scans it for known vulnerabilities as well.

```yaml
services:
  energietracker:
    image: ghcr.io/bingerminger/energietracker:X.Y.Z-rootless
    container_name: energietracker
    restart: unless-stopped
    ports:
      - "8080:8080"
    volumes:
      - energietracker-data:/data
    security_opt:
      - no-new-privileges:true
    cap_drop:
      - ALL
    read_only: true
    tmpfs:
      - /tmp

volumes:
  energietracker-data:
```

Not a single capability: nginx listens on port 8080 instead of 80, no process
switches users, and the start changes no rights. With `read_only: true` only
`/data` and the volatile `/tmp` are written (PID files, nginx buffers, PHP
uploads). CI starts the image exactly like this on every run, writes to the
volume and checks that no process runs with UID 0.

**Rights on the data folder:**

- **Named volume** (as above): on first start a new volume takes over owner
  and rights of `/data` from the image (`10001:0`, the group may write).
  Nothing to do.
- **Folder on the host** (`./data:/data`): it must belong to UID 10001,
  otherwise the container may not write to it:

  ```bash
  mkdir -p data
  sudo chown -R 10001:0 data
  ```

- **Your own UID:** if the files on the host should belong to your user, set
  `user: "1000:1000"` in the Compose file (or `--user 1000:1000`, your UID and
  group) — then the folder must belong to that UID. With group `0`
  (`user: "1234:0"`, as OpenShift assigns it) any UID also writes to a fresh
  named volume.
- **Changing the UID:** since v3.12.0 only their owner reads files with secrets
  (`auth.json` and two more, permissions `0600`, [Security § 10](sicherheit.md#10-logging-and-troubleshooting)).
  If you give an existing volume a different UID, hand the folder over first
  with `chown -R <uid>:0`, as when switching from the standard image (below).

**Switching from the standard image:**

1. Download a backup (*Settings → Data and backup → Download backup*).
2. Stop the container: `docker compose down`.
3. Hand over the existing data folder — so far it belongs to `www-data`
   (UID 82):

   ```bash
   # folder on the host
   sudo chown -R 10001:0 ./data
   # or named volume
   docker run --rm -v energietracker-data:/data alpine chown -R 10001:0 /data
   ```

4. In the Compose file set the tag to `X.Y.Z-rootless` and the port to
   `"8080:8080"` (host port as before, now 8080 in the container), then
   `docker compose up -d`.

Going back is just as easy: reset tag and port; the standard image hands
`/data` back to `www-data` on start by itself.

**If `/data` is not writable,** the container starts anyway and says what is
missing: the log shows `Datenverzeichnis nicht beschreibbar — Rechte am Volume
anpassen` (data directory not writable — adjust the rights on the volume) with
the UID and group that need to write; `GET /api/health` answers `503` with
`data_dir_writable: false` (Docker shows *unhealthy*), and the app reports
“Energietracker cannot write to its data directory …”. After the `chown`,
reloading the page is enough. *(v3.13.0)* This also holds for a **folder already
set up after a change of UID** (for example the image without root on an existing
volume): **every write path answers `503`** with this message
(`errors.storage.notWritable`), reading stays `200`, and so does the preview of
an import (dry run), which writes nothing. Up to v3.12 saving answered
`500` “Internal error” there. This also holds for the paths that Home Assistant
and a calendar subscription read (`/api/summary`, `/api/todo`,
`/api/calendar.ics`): if the identifier of the installation (`instance.json`) is
missing, one derived from the data folder applies, the same on every request; as
soon as writing is allowed again, the app stores exactly this one. Up to v3.12
these three paths then answered `503`.

**Building it yourself:** `docker build --target rootless -t energietracker:rootless .`
— without `--target` you get the standard image as before. The image sets
`ET_IMAGE_VARIANT=rootless`; that is how the start recognises the variant (do
not change it).

---

## Common problems

| Symptom | Cause / solution |
|---------|------------------|
| `no matching manifest for linux/arm64/v8` | An outdated image. From v1.7.3 it is multi-arch — run `docker pull …:latest` again. |
| Container called `nervous_…`/`thirsty_…` | Forgot `--name energietracker` (or use `docker compose`). |
| Data gone after `docker rm` | No `-v` volume mounted. Always `-v "$PWD/data:/data"` or a named volume. |
| Docker Desktop: container stays "Created", error `mounts denied` or "HTTP 500" | The data folder is not shared under Settings → Resources → File sharing. Share it or use a named volume: `-v energietracker-data:/data`. |
| Port 8080 occupied | Choose another host port, e.g. `-p 9000:80`. |
| Container shows "Exited" with an error code, log says "Dienst beendet, Container endet" | nginx or php-fpm failed; the container then ends on purpose (since v3.10.0). With `--restart unless-stopped` or `restart: unless-stopped` Docker starts it again. An error just before that line in the log is the cause. |
| "403/Permission denied" on `data` | The container sets the permissions on start; with your own host folder, check the write permissions if needed. |
| Unraid: “data not writable” after *New Permissions* | Restart the container — it hands `/data` back to `www-data` (UID 82). |
| Without root: log says “Datenverzeichnis nicht beschreibbar”, `/api/health` and every write path answer `503` (since v3.13.0) | The data folder does not belong to the container's UID (10001). `sudo chown -R 10001:0 <folder>` or a named volume — [Without root](#without-root-v350). |
| Text recognition “cannot be reached” although Ollama runs on the same computer | Inside the container, `localhost` is the container itself. Enter the address of the computer in the home network and start Ollama with `OLLAMA_HOST=0.0.0.0` — [Text recognition in the home network](../anleitungen/texterkennung.md#if-the-energietracker-runs-in-docker). |
| Text recognition with a long time limit ends with `504` | Since v3.1.0 the image itself waits up to 310 s; a reverse proxy in front waits less. Set its time limit above 300 s or lower `ocr_timeout_s`. |

---

[← Compendium index](../README.md) · [Installation & operation](installation.md)
