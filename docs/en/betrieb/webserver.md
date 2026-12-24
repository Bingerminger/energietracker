# Web server: Apache and nginx

[Deutsch](../../betrieb/webserver.md) · **English**

[← Compendium index](../README.md)

The Docker image brings its own web server ([Docker](docker.md)). This page is
for running on an existing web server with PHP 8.4 or newer (since v3.13.0; 8.3 in
v3.12, before that 8.2) — Apache (including Synology Web Station) or nginx. The rules
are the same in both cases and come from the tested configuration of the image
(`docker/nginx.conf`) and the shipped `.htaccess`:

1. **Serve only what is meant to be served.** `data/` (all user data and
   backups), `src/`, `tests/`, `scripts/`, `docker/`, `docs/`, `demo-data/`,
   `vendor/`, since v3.1.0 also `tools/`, `dist/` and `deploy/` (templates for
   Unraid, CasaOS and Umbrel), every dot file (`.git/`, `.env` …) and the
   project files in the root directory (`composer.json`, `Dockerfile`,
   `VERSION`, `*.md`) must never go out over HTTP.
2. **API through `api.php`.** The interface calls `api.php/api/…`; no rewriting
   is needed. *(v3.13.0)* Like nginx, the shipped `.htaccess` (with
   `mod_rewrite`) also rewrites `/api/…` to `api.php`, for example
   `…/api/ingest` for Home Assistant.
3. **Interface through `index.php`.** Navigation uses the hash (`#/…`).
4. **Cache headers.** Always revalidate application code and language
   catalogues, keep fonts for long — otherwise a browser serves old modules
   after an update ([Troubleshooting](fehlersuche.md)).
5. **Pass the `Authorization` header on to PHP** — otherwise the Home Assistant
   push fails with 401.
6. **Write permission** for the web server user on `data/`
   ([Installation → Write permissions](installation.md#33-write-permissions)).
7. **Enough room for large requests** — since v3.1.0 the backup contains the
   receipts ([Upload limits](#upload-limits-and-php-memory-v310)).

---

## Apache

The shipped `.htaccess` implements points 1, 2 (`/api/…`), 4 and 5,
`data/.htaccess` is the second safeguard. Requirements:

- `AllowOverride` at least `FileInfo` for the project directory,
- the modules `mod_rewrite` (or alternatively `mod_alias`, since v3.4.0; then
  the API only works through `api.php/api/…`), `mod_headers` and `mod_setenvif`,
- PHP 8.4 or newer (PHP-FPM or `mod_php`; tested with 8.4 to 8.6).
  Ubuntu 24.04 and RHEL, AlmaLinux or Rocky Linux 10 ship PHP 8.3: on Ubuntu
  24.04, 8.4 comes from the PPA `ppa:ondrej/php` (for the move to
  packages.sury.org see the maintainer’s notes on the PPA page), on RHEL 10, AlmaLinux 10
  and Rocky Linux 10 from 10.2 on from AppStream (package `php8.4`) or from the
  Remi repository. Otherwise use the [Docker image](docker.md); it ships PHP 8.6.

A VirtualHost for it:

```apache
<VirtualHost *:80>
    ServerName energietracker.example
    DocumentRoot /var/www/energietracker

    <Directory /var/www/energietracker>
        AllowOverride FileInfo
        DirectoryIndex index.php
        Require all granted
    </Directory>

    # second safeguard in case the .htaccess is ever missing
    <Directory /var/www/energietracker/data>
        Require all denied
    </Directory>

    # optional: data outside the web root
    # SetEnv ET_DATA_DIR /srv/energietracker-data

    # v3.4.0 — size limits like the app: 8 MB, large only for the imports
    LimitRequestBody 8388608
    <LocationMatch "/api(\.php/api)?/(attachments|inbox|.+/import-(csv|series|evcc))$">
        LimitRequestBody 268435456
    </LocationMatch>
    # v3.15.0 — restoring a backup up to 1 GB
    <LocationMatch "/api(\.php/api)?/backup/import$">
        LimitRequestBody 1073741824
    </LocationMatch>
</VirtualHost>
```

`AllowOverride None` silences the `.htaccess` — then Apache serves `data/`, and
the cache rules are missing. If only `mod_rewrite` is missing, a fallback with
`mod_alias` (`RedirectMatch 404`) blocks the same paths since v3.4.0. Whether
the protection works is shown under Settings → Access and security → "Security check". Running in a sub-directory (such as
`/energietracker/`) works without changes; the rules of the `.htaccess` are
relative.

### Synology Web Station

- **Web Station → Web service**: Apache 2.4 with a PHP profile from 8.4 (since
  v3.13.0); put the folder under `web/`. The `.htaccess` is honoured there.
- The user `http` needs write permission on `data/` (File Station → Properties →
  Permission).
- HTTPS: certificate under Control Panel → Security → Certificate (Let's
  Encrypt), forwarding under Control Panel → Login Portal → Advanced → Reverse
  Proxy.
- Alternatively as a container in **Container Manager** — see
  [Docker](docker.md#synology-container-manager).

## nginx

Derived from `docker/nginx.conf`; adjust the socket path and the root directory.
The order matters: the API rule comes before the general block on `.php` files.

```nginx
server {
    listen 80;
    server_name energietracker.example;
    root /var/www/energietracker;
    index index.php;
    client_max_body_size 256m;             # receipts, CSV upload (v3.1.0; previously 32m); a backup up to 1 GB: 1024m (v3.15.0, table below)

    # 1. only what is meant to be served
    location ~ ^/(data|src|tests|scripts|docker|docs|vendor|demo-data|tools|dist|deploy)/ { return 404; }
    location ~ /\. { return 404; }
    location ~* ^/[^/]+\.(md|json|lock|ya?ml|dist|txt|conf|sh|ini)$ { return 404; }
    location ~ ^/(Dockerfile|VERSION)$ { return 404; }

    # 2a. inbox: recognising and reading wait for the AI model (v3.7.0)
    location ~ ^/api(\.php/api)?/inbox/[^/]+/(classify|extract)$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/api.php;
        fastcgi_param SCRIPT_NAME /api.php;
        fastcgi_read_timeout 660s;         # cloud service up to 600 s, PHP raises its limit to 660 s
        # fastcgi_param ET_DATA_DIR /srv/energietracker-data;
    }

    # 2. API → api.php
    location ~ ^/api(\.php)?(/|$) {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/api.php;
        fastcgi_param SCRIPT_NAME /api.php;
        fastcgi_read_timeout 310s;         # text recognition up to 300 s (v3.1.0; previously 120s)
        # fastcgi_param ET_DATA_DIR /srv/energietracker-data;
    }

    # never serve other PHP source raw
    location ~ \.php$ { return 404; }

    # 4. cache headers; nosniff in every location with files (v3.12.0)
    location ~ ^/public/(js|css|locales)/ {
        add_header Cache-Control "no-cache, must-revalidate" always;
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri =404;
    }
    location ~ \.(woff2?|ttf|eot)$ {
        add_header Cache-Control "public, max-age=31536000, immutable" always;
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri =404;
    }

    # 3. static file or the interface
    location / { add_header X-Content-Type-Options "nosniff" always; try_files $uri @spa; }
    location @spa {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
    }
}
```

nginx passes the `Authorization` header on to PHP-FPM by itself (point 5). For a
sub-directory every pattern would need the prefix — a host name of its own is
simpler.

**Access log without the query** *(v3.12.0)*: the calendar subscription carries
its key in the link. The default format writes it into the log; the `et_main`
format from `docker/nginx.conf` (`map` and `log_format` in the `http` block)
names only the path. The Apache counterpart is in
[Security § 10](sicherheit.md#10-logging-and-troubleshooting).

## Upload limits and PHP memory *(v3.1.0)*

Since v3.1.0 a backup contains the receipts (photos, PDFs) base64-encoded — so
it is about a third larger than the files themselves and grows with every
photo. The Docker image is set up for this; on your own web server you set the
same values:

| Where | Setting | Docker image | What for |
|---|---|---|---|
| PHP | `post_max_size` | `1024M` *(v3.15.0, previously `256M`)* | the largest backup upload (the app itself accepts at most 1 GB there, all other large routes 256 MB) |
| PHP | `upload_max_filesize` | `256M` | a file in a form, for example a PDF receipt up to 10 MB |
| PHP | `memory_limit` | `768M` | many years of daily values need more than the PHP default (below) *(v3.14.0)*. *(v3.15.0)* The app restores the receipts of a backup file by file; memory no longer grows with them; pots and quarter-hour series are read at once as before ([measurement](../entwicklung/messung-grosse-daten.md#v3150-restoring-a-backup-file-by-file)); up to v3.14 restoring needed about two and a half times the backup |
| PHP | `max_execution_time` | `120` | large imports |
| nginx | `client_max_body_size` | `8m`, `256m` only for receipts and imports *(v3.4.0)*, `1024m` only for restoring a backup *(v3.15.0)* | otherwise `413 Request Entity Too Large` before PHP |
| nginx | `fastcgi_read_timeout` | `310s`; `660s` only for recognising and reading in the inbox *(v3.7.0)* | large imports, text recognition: its time limit (`ocr_timeout_s`) goes up to 300 s; previously `120s`, when nginx cut off a slow recognition before PHP. The inbox waits for a cloud service up to 600 s (`inbox_cloud_timeout_s`), PHP raises its limit to 660 s for that — nginx waits just as long on these two routes (`/api/inbox/{id}/classify`, `/extract`) |

**Uploading a backup: limit per installation** *(v3.15.0)*. The page “Data and backup” knows the limit PHP knows and
warns beforehand when a backup of this household grows larger. If a place in front of the app refuses (web server,
proxy, Home Assistant ingress), the page says so with the same way out.

| Installation | Upload limit | Where it is set | If the backup is larger |
|---|---|---|---|
| Docker image | 1 GB | nginx (own location for `/api/backup/import`), PHP `post_max_size` | put the file into `data/backups/` in the volume |
| Home Assistant app | 1 GB, through Ingress as well (checked with Home Assistant 2026.12 and 900 MB) | in the image (nginx, PHP); the ingress sets no lower limit | no way without an upload: the app's data folder is not reachable from outside |
| Apache with PHP (for example a NAS) | the smallest of `post_max_size`, `LimitRequestBody` and the app's 1 GB | `php.ini` or PHP profile, VirtualHost (template above) | put the file into `data/backups/` |
| own nginx with PHP-FPM | the smallest of `client_max_body_size`, `post_max_size` and the app's 1 GB | locations from `docker/nginx.conf`, PHP-FPM pool | put the file into `data/backups/` |

A file in `data/backups/` appears under “Stored backups” when its name looks like `backup_2026-12-21_120000.json`
(any date and time); from there it can be restored without an upload and without a size limit.

**Space while uploading:** during the request the backup sits twice in the temporary area: nginx buffers the body, PHP
stores it as a temporary file. Measured in the Docker image for a 700 MB backup: 667 MB under `/tmp` and 667 MB under
`/var/lib/nginx/tmp` (both under `/tmp` in the variant without root). In hardened operation (`read_only: true`,
[Docker](docker.md)) these are `tmpfs`, that is RAM: a 1 GB backup then needs about 2 GB of free RAM on the device,
otherwise put the file into `data/backups/`.

- **PHP values** go into `php.ini` or the PHP-FPM pool
  (`php_admin_value[post_max_size] = 256M`); in Synology Web Station into the
  PHP profile under the script language settings.
- **Apache** limits the body itself with `LimitRequestBody`; current versions
  allow 1 GB by default — that is enough.
- **Since v3.4.0 small wherever possible:** the app itself accepts at most
  8 MB outside the backup import, receipts and the CSV/time-series imports,
  routes reachable without sign-in at most 1 MB (`413`), and reads the body
  only after sign-in. The web server should do the same, so large bodies never
  reach PHP: for nginx the two locations from `docker/nginx.conf`, for Apache
  `LimitRequestBody` in the server or VirtualHost configuration (in `.htaccess`
  only with `AllowOverride All`) —
  [Security § 12](sicherheit.md#12-size-limits-and-write-lock-v340).
- For photos (at most 3 MB) the PHP defaults (8 MB) are enough. For PDF
  receipts and backups with many photos raise the limits — otherwise the upload
  aborts ([Troubleshooting](fehlersuche.md)).
- `memory_limit` is an upper bound per request. More than the PHP default of
  128 MB is needed to restore a large backup and *(v3.14.0)* for **many years
  of daily values**: the overview, dates, calendar and annual report compute
  every meter over the whole period.
  - Measured with five meters read every day
    ([measurement](../entwicklung/messung-grosse-daten.md#v3140-memory-with-many-years-of-daily-values)):
    for ten years about 52 MB used and up to 72 MB reserved (PHP checks the
    limit against the reserved memory; with 64 MB the annual report failed,
    with 72 MB it did not), for twenty years about 91 MB used and up to
    120 MB reserved. With 128 MB the annual report with appendix failed for
    twenty years under v3.13 (error 500); under v3.14.0 the measurement ran
    three rounds without an error, with little margin to the limit.
  - More meters, more years or a long tank history need more. The need depends
    on the shape of the data, not just its amount; there is no fixed figure per
    year.
  - If the limit is too tight, the error message names an ID (`err_…`). The
    app's log (by default PHP's error output, `docker logs` for the Docker
    image) has the matching line “Fataler Serverfehler: Allowed memory size of
    … bytes exhausted”. Then raise `memory_limit`; the Docker image has
    768 MB. Seen with the built-in server `php -S`; where Apache or PHP-FPM
    write the error output depends on their configuration.
  - *(v3.14.0)* **The diagnostics name the highest peak** of a request in the
    last seven days against the limit (Settings → System → System diagnostics,
    row “Memory per request”, without a warning). It is measured at the end of
    every request, also when the request runs out of memory, the way PHP checks
    the limit (allocated memory). If the figure is close to the limit, raise
    `memory_limit`. Measuring after an abort is shown with the built-in server
    `php -S`.
- An upload above `post_max_size` reaches PHP empty; the app recognises this
  and answers with `400` and `errors.attachment.size` including the limit
  (“The file is too large. … MB at most.”). *(v3.15.0)* A backup above `post_max_size` gets `413` with
  `errors.backup.uploadTooLarge`: size, limit and the way via `data/backups/` (up to v3.14 this read “No
  backup_version field”).
- If a reverse proxy sits in front, it too needs a time limit above 300
  seconds when text recognition may take long — for reading in the inbox via a
  cloud service up to 660 seconds *(v3.7.0)*.

## Results across requests *(v3.14.0)*

Since v3.14.0 **the app keeps the monthly values of every meter** between two
requests. Overview, deadlines, benchmark and Home Assistant then do not compute
them again each time. With many years of daily values they answer clearly
faster ([measurement](../entwicklung/messung-grosse-daten.md#v3140-results-across-requests-n1006)).

- **Where:** in the `cache/` folder of the data directory, as JSON files. The
  web server never serves it, like the whole data directory.
- **May be deleted at any time.** The app then computes again and creates it
  anew. It does not belong in the backup; a restore does not need it.
- **Never stale:** an entry only holds as long as no file of the data
  directory has changed (size, modification time, file ID), and likewise the
  app's code, the language and the day. Quarter-hours, receipts and logs do not
  count. Every change in the app, a restored backup and also a file you replace
  by hand make all entries invalid.
- **After a change the app keeps nothing for two seconds.** A file's
  modification time only knows whole seconds; this way a second change within
  the same second is noticed too.
- **Size:** at most 256 MB; the app clears the oldest entries when writing.
- If the folder is not writable, the app computes as before, without an error.
- **Switching off:** `ET_CACHE=off` ([Docker](docker.md#configuration-via-environment-variables)).
  If you cannot set an environment variable, delete the folder when needed.

## Short time limit in front of PHP *(3.9.0)*

Recognising and reading in the inbox take up to 300 seconds per step (your own
AI), with a cloud service up to 600. If a web server or reverse proxy in front
gives up earlier, it answers with `504` — PHP still finishes and saves (the
app sets `ignore_user_abort` for this). On a Synology this happened after 60
seconds.

- **The interface then waits:** after a `504` or a network interruption it
  asks for the document every 5 seconds (`GET /api/inbox/{id}`) until the step
  is saved — at most 660 seconds from sending — and only shows an error after
  that. This applies to a single document as well as to reading many
  documents.
- **Better raise the limit**, then nobody waits: nginx `fastcgi_read_timeout`
  (as a reverse proxy `proxy_read_timeout`), Apache `Timeout` (default 60
  seconds) or `ProxyTimeout` — to 660 seconds; for `/api/inbox/{id}/classify`
  and `/extract` that is enough. On a Synology this concerns the web service of
  Web Station and a reverse proxy of the login portal in front, as far as DSM
  offers the setting.

## PHP's own server — only for trying out

```bash
php -S 127.0.0.1:8080 router.php
```

Always with `router.php`: it implements the same rules. Without it, the PHP
server serves every file, including `data/`. It handles one request after the
other and does not belong in permanent use; never expose it on `0.0.0.0` to
others.

## Check

After setting up, `data/`, `.git/` and `src/` must answer with 404 — the
commands are in
[Security & network operation → Web server](sicherheit.md#9-web-server-what-must-not-be-served).
Before allowing access from outside: sign-in and HTTPS
([Security & network operation](sicherheit.md)).

---

[← Compendium index](../README.md)
