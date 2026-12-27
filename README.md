# PYP Encoder UI

A small, self-hosted web UI around **ProtectYourePHP (PYP) 1.6.4** — encode PHP files, WordPress plugins and arbitrary PHP applications into licensed ZIP packages, with a built-in license endpoint and an allowed-domains manager.

Plain PHP 8.1+, HTML, CSS and a little JavaScript. No framework, no Composer dependencies, no build step. The encoder, loader and reference license server are vendored from the MIT-licensed [pyp-encoder](https://github.com/ProtectYourePHP/pyp-encoder) release 1.6.4 (`lib/pyp-encoder/`).

## Features

- **Encode selected files or folders** from the server (`ENCODER_SOURCE_ROOTS`) or an uploaded ZIP. The file tree lets you pick individual PHP files or whole folders. PHP files are encrypted individually (XChaCha20-Poly1305); other selected files are copied unchanged unless listed as data extensions.
- **WordPress plugin support**: the plugin/theme header block is preserved at the top of the encrypted main file so WordPress still detects the plugin, shows its name/version and installs the ZIP normally (`Plugins → Add New → Upload Plugin`). Assets, readme, translations and templates that are not PHP stay unchanged.
- **Full PYP encoder options**: project selection, license server URL, product name, baked license key, external key (`env:` / `file:`), obfuscation, keep docblocks, allow replacing active license, require native extension, binary/text container, PHP/data extensions, exclude patterns, grace period, loader directory, activation URL, banner and custom error messages.
- **Projects**: create `pyp.project.json`-compatible projects, import/download existing project files (for example from a PYP License Server), and keep them in sync with the built-in endpoint.
- **Licenses & allowed domains**: create licenses per project with allowed domains, expiry, support/update dates, IPs/CIDR, MACs, installation paths, cache TTL, CLI permission, refusal message, type and notes. Add or remove single domains on the license page, or edit the full list. Revoke, restore and delete licenses.
- **Built-in license endpoint**: implements the signed PYP license protocol v1 at `/license-api.php` using the reference `Pyp\LicenseServer` class, so builds encoded with its URL are licensed immediately.
- **Dedicated license server guide** (`?page=guide`): explains the built-in endpoint and the full PYP License Server (Docker / PHP hosting), how to add and remove authorized domains in both, domain matching rules, WordPress notes and troubleshooting.
- **Builds**: ZIP packages with an optional top-level folder, build history, warnings, external key reveal, automatic cleanup.

## Requirements

- PHP **8.1–8.5** (tested on 8.4) with `sodium`, `tokenizer` and `zip`
- Web server with HTTPS for production (Apache, nginx, or shared hosting)
- Customer servers need PHP 7.4–8.5 with `sodium` (bundled) and outgoing HTTPS to the license endpoint

## Installation

### Document root = `public/` (recommended)

Point the site's document root to `/var/www/encoder/public` (Apache, nginx, Plesk, cPanel).

Make `data/` writable by the web server user (keep it outside the document root):

```bash
chown -R www-data:www-data /var/www/encoder/data
chmod 700 /var/www/encoder/data
```

Apache uses `public/.htaccess` as is. For nginx with PHP-FPM:

```nginx
server {
    listen 443 ssl;
    server_name tools.example.com;
    root /var/www/encoder/public;
    index index.php;

    location / { try_files $uri $uri/ =404; }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;   # adjust to your PHP-FPM socket
    }
}
```

### Shared hosting with the repository folder as document root

The included root `.htaccess` rewrites every request internally to `public/` (the same approach as the PYP License Server), so `data/`, `src/`, `lib/` and `tests/` are never served. This requires Apache `mod_rewrite`; without it the folder denies all requests. On nginx the document root **must** be `public/` (nginx ignores `.htaccess`).

### First start

Open the UI in a browser and create the administrator account. On a public server do this immediately, or provision the first admin from the environment before the first request:

```bash
ENCODER_ADMIN_USER=admin ENCODER_ADMIN_PASSWORD='a-long-password' php-fpm ...
```

Then open **Settings** and check the **Public base URL** and the built-in license endpoint URL (for example `https://tools.example.com/license-api.php`).

### Local test

```bash
cd /var/www/encoder
ENCODER_SOURCE_ROOTS=/var/www ENCODER_BASE_URL=http://127.0.0.1:8080 \
  php -S 127.0.0.1:8080 -t public
```

## Configuration (environment variables)

| Variable | Default | Purpose |
|---|---|---|
| `ENCODER_DATA_DIR` | `./data` | Projects, config, uploads, builds, `licenses.json`. Must be writable by PHP and outside the public web root. |
| `ENCODER_SOURCE_ROOTS` | parent of the app folder | Colon-separated folders the encoder may read from (server folder browser / path input). |
| `ENCODER_BASE_URL` | auto-detected | Public base URL used for the built-in license endpoint (e.g. `https://tools.example.com`). Takes precedence over the Settings value. |
| `ENCODER_TRUST_PROXY` | off | Set to `1` behind a reverse proxy so `X-Forwarded-Proto: https` marks cookies secure. |
| `ENCODER_SESSION_IDLE` | `43200` | Admin session idle timeout in seconds. |
| `ENCODER_RETENTION_DAYS` | `7` | Delete uploads and builds older than this (`0` keeps them forever). |
| `ENCODER_MAX_FILES` | `20000` | Maximum files in one source. |
| `ENCODER_MAX_UPLOAD_MB` | `64` | Maximum uploaded ZIP size. |
| `ENCODER_MAX_UNZIP_MB` | `256` | Maximum total uncompressed size of an uploaded ZIP. |
| `ENCODER_ADMIN_USER`, `ENCODER_ADMIN_PASSWORD` | — | Create the first admin account automatically when none exists. |
| `ENCODER_DEBUG` | off | Show exception details on 500 errors (development only). |
| `PYP_RATE_LIMIT` | `120` | License API requests per IP and minute (`0` disables the rate limit). |

PHP upload limits (`upload_max_filesize`, `post_max_size`) apply to ZIP uploads in addition to `ENCODER_MAX_UPLOAD_MB`.

## Usage

1. **Projects** — create a project (or import a `pyp.project.json`). A project holds the encryption secret and Ed25519 signing keys; it is automatically registered with the built-in license endpoint.
2. **Encode** — choose a server folder (browse or type the path) or upload a ZIP, check the files/folders to include, pick the project and keep the license server URL (the built-in endpoint by default). Set options and click **Encode & build ZIP**.
3. **Licenses & domains** — create a license for the project, enter allowed domains such as `example.com` and `*.example.com`, then send the key to the customer. Add or remove single domains on the license page.
4. **Install and activate** — WordPress: upload the ZIP under *Plugins → Add New → Upload Plugin*. Other PHP apps: extract the ZIP into the target directory, keeping `<loader dir>/` inside it. The first browser request is redirected to `pyp/activate.php`; entering the license key stores it in `pyp/license.php` (the directory must be writable, or provide `PYP_LICENSE`).

### WordPress notes

- Encode the whole plugin folder (or upload the plugin ZIP). The main PHP file keeps its `Plugin Name:` header; the code below it is encrypted.
- Allowed domains must cover the site hostname(s), e.g. `example.com` and `www.example.com` (or `example.com` plus `*.example.com`). `*.example.com` does **not** match the bare `example.com`.
- Cron jobs, WP-CLI and queue workers have no request domain. Keep **Allow CLI runs without a domain** checked on the license, or set `PYP_DOMAIN` (for WordPress: `putenv('PYP_DOMAIN=example.com');` in `wp-config.php` before plugins load).
- Behind a reverse proxy or when a site has several hostnames, set `PYP_DOMAIN` the same way so the loader reports the expected domain.
- `pyp/.htaccess` denies direct access to loader files on Apache; `license.php` has a PHP 404 guard on other servers and `pyp-config.php` contains only public settings.

### License server

The built-in endpoint (`/license-api.php`) is the reference PYP license server stored in `data/licenses.json` (flock-protected, mode 0600). It supports domains, expiry, IPs, MACs, paths, TTL, type, refusal messages, revoke/restore/delete and the CLI flag, but not activation lock, activity log, two-factor authentication or encrypted-at-rest storage.

For production or multiple administrators, use the full [pyp-license-server](https://github.com/ProtectYourePHP/pyp-license-server) and import its `pyp.project.json` here; the in-app **License server guide** page walks through both options and how to add/remove authorized domains. The built-in endpoint answers the same protocol, so builds only differ in the license server URL they were encoded with.

### External keys (strongest key layer)

Set **External key** to `env:NAME` or `file:PATH` when encoding. Leave the value empty to generate a random one. The build page shows it once; create it on the customer server or the encoded files refuse to run. The license server URL and the external key can be combined.

## Security

- The admin UI is protected by a single admin account (Argon2id or bcrypt hash), CSRF tokens on every POST, login throttling, HttpOnly/SameSite session cookies, strict CSP and clickjacking protection.
- `data/` holds project secrets, signing keys and license data outside the public web root. Back it up privately; anyone with these files can sign licenses and decrypt builds.
- Encoded packages are only as strong as PYP itself: the server-issued key share, expiry/domain/IP/path checks and optional external key stop casual copying. A pure-PHP loader can be patched by whoever controls the customer server; the optional native PYP extension raises that bar.
- Keep this tool behind HTTPS and restricted access (VPN, IP allowlist or HTTP auth in front). It can read folders under `ENCODER_SOURCE_ROOTS` and can encode code.

## Tests

```bash
php tests/e2e.php
```

The end-to-end test starts the app with a temporary data directory, drives the real UI over HTTP (auth, projects, encoding, subset selection, uploads, licenses/domains, settings) and runs encoded builds with the PYP loader in CLI, HTTP activation and WordPress-style plugin scenarios, including domain add/remove enforcement, revoke, expiry, external keys and ZIP-slip rejection.

## Layout

```
public/index.php          UI front controller (?page=...)
public/license-api.php    built-in license endpoint (PYP protocol v1)
public/assets/            app.css, app.js
src/bootstrap.php         helpers, auth, sessions, settings
src/store.php             projects, license store operations, validation
src/encode.php            source tree, uploads, encoder invocation, WP headers, ZIPs
src/ui.php                HTML helpers and tree rendering
src/views/                page templates (layout, dashboard, encode, licenses, guide...)
lib/pyp-encoder/          vendored ProtectYourePHP 1.6.4 (MIT)
data/                     runtime data (not in version control)
tests/e2e.php             end-to-end tests
```

## Credits

[ProtectYourePHP](https://github.com/ProtectYourePHP/ProtectYourePHP) (encoder, loader, license protocol) — MIT License. See `lib/pyp-encoder/LICENSE`.
