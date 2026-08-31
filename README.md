# PUP Maragondon CMS — Setup Guide

## File Structure

```
your-project/
│
├── cms-load.php          ← Helper: reads JSON into PHP arrays
├── cms-save.php          ← API endpoint: saves JSON from admin panel
├── admin.php             ← Hidden admin panel (secret URL, password login)
├── config.sample.php     ← Template for config.php (committed)
├── hash-password.php     ← CLI tool: generates the bcrypt hash for config.php
│
├── db.php                ← PDO connection to the content database
├── schema.sql            ← Table definitions (pages, content_revisions)
├── migrate.php           ← CLI tool: imports data/*.json into the database
├── revisions.php         ← API endpoint: list, view and restore past versions
├── backup.php            ← CLI tool: dump, restore and prune the database
├── users.php             ← CLI tool: manage editor accounts
│
├── backups/              ← Gzipped database dumps — NOT committed
├── config.php            ← Admin password — NOT committed, create on each server
│
├── upload.php            ← Media upload endpoint (MIME-validated, registers in DB)
├── media-list.php        ← Lists uploaded media for the admin panel
├── rename.php            ← Renames a media file
├── archive.php           ← Recycle bin: archive / restore / delete
│
├── assets/uploads/       ← The media files themselves (not committed)
│
├── data/                 ← JSON mirror of the content (fallback + backup)
│   ├── index.json
│   ├── about.json
│   ├── exhibit.json
│   ├── bsme-program.json
│   └── bsme-compliance.json
│
├── index.php             ← Updated (reads from data/index.json)
├── about.php             ← Updated (reads from data/about.json)
├── exhibit.php           ← Updated (reads from data/exhibit.json)
├── bsme-program.php      ← Updated (reads from data/bsme-program.json)
├── bsme-compliance.php   ← Updated (reads from data/bsme-compliance.json)
│
├── header.php            ← Unchanged
├── footer.php            ← Unchanged
├── viewer-modal.php      ← Unchanged
├── main.js               ← Unchanged
└── style.css             ← Unchanged
```

## Setup Steps

### 1. Upload all files
Upload everything to your server, keeping the folder structure above.

### 2. Set folder permissions
The `data/` folder must be writable by the web server:
```bash
chmod 755 data/
chmod 644 data/*.json
```

### 3. Create the config file and set the admin password
The password lives in `config.php`, which is excluded from version control and is
not part of this repository. Create it from the template:

```bash
cp config.sample.php config.php
```

Then generate the password hash:

```bash
php hash-password.php
```

It prompts for a password and prints a line like:
```php
define('CMS_PASSWORD_HASH', '$2y$10$...');
```

Paste that into `config.php`, replacing the empty placeholder. The plaintext
password is never written to disk — only the bcrypt hash is stored, and
`admin.php` checks it with `password_verify()`.

`admin.php` refuses to start if `config.php` is missing or the hash is unset.
Never commit `config.php`, and never put a real hash in `config.sample.php`.

To change the password later, run `hash-password.php` again and replace the line.

### 4. Set up the content database
Page content lives in MySQL/MariaDB. Create the schema and a limited account:

```sql
CREATE DATABASE pup_maragondon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pupcms'@'localhost' IDENTIFIED BY 'a-strong-password';
GRANT SELECT, INSERT, UPDATE, DELETE ON pup_maragondon.* TO 'pupcms'@'localhost';
```

The account deliberately has no CREATE or DROP rights — the application never
needs them. Then create the tables and import the existing content:

```bash
mysql -u root pup_maragondon < schema.sql
php migrate.php          # page content
php migrate.php --media  # register any files already in assets/uploads/
```

Put the same credentials in `config.php` (`DB_HOST`, `DB_NAME`, `DB_USER`,
`DB_PASS`). Check the result with `php migrate.php --status`.

### 5. Create the first editor account
Accounts live in the database. Create the first one from the password you just
set in `config.php`:

```bash
php users.php --seed
```

It asks for a username and display name, reuses the existing password hash, and
prints what to do next. After that you can remove `CMS_PASSWORD_HASH` from
`config.php` — it is no longer used for signing in.

Managing accounts afterwards:

```bash
php users.php --list
php users.php --add <username>       # prompts for name and password
php users.php --passwd <username>    # change someone's password
php users.php --disable <username>   # revoke access, keep their history
php users.php --enable  <username>
```

Accounts are disabled rather than deleted, because `content_revisions.saved_by`
names the person who made each change and that attribution should survive them
leaving. The tool refuses to disable the last active account.

### 6. Access the admin panel
Go to: `https://yoursite.com/admin.php`

This URL is not linked anywhere on the public site — it is hidden by URL only.
Log in with the username and password you set above.

---

## How to Use the Admin Panel

1. Open `admin.php` in your browser
2. Log in with the password
3. Click any page in the sidebar (Home, About, Exhibit, BSME Program, BSME Compliance)
4. Edit any field — text fields, image URLs, PDF paths, YouTube IDs
5. Click **Save Changes** — the JSON file is updated immediately
6. Click **Preview** to see the live page in a new tab

### Undoing a change
Every save is recorded. Click **History** in the top bar to see all past versions
of the current page with their timestamp and author.

- **View** shows the exact content of that version
- **Restore** puts that version back

Restoring does not erase anything: the restored content is written as a *new*
version, so the restore itself appears in the history and you can undo it in turn.

### Adding/Removing Items
- **Exhibit cards** — You can add and remove cards freely
- **Alumni** — Add/remove alumni on the program page
- **Faculty** — Add/remove faculty members
- **Gallery** — Add/remove gallery photos
- **Timeline** — Add/remove timeline entries

### For Other Programs (BSEE, BSECE, etc.)
To add another program:
1. Duplicate `data/bsme-program.json` → rename to e.g. `data/bsee-program.json`
2. Duplicate `bsme-program.php` → rename and change the `cms_load('bsme-program')` call to `cms_load('bsee-program')`
3. Do the same for compliance pages
4. Add the new page key to the `$allowed` whitelist in `cms-save.php`
5. Add a new `<li>` entry in `admin.php`'s sidebar nav and page renderers

---

## Security Notes

- The admin panel is protected by a PHP session + password login, with a 30-minute
  idle timeout, login rate limiting, and CSRF tokens on every write endpoint
- JSON files are only writable via `cms-save.php`, which checks the session and
  accepts only whitelisted page keys
- `data/` and `assets/uploads/recycle/` are blocked from HTTP access by their own
  `.htaccess` files — they are not merely relying on directory listing being off
- `assets/uploads/` has script execution disabled, so an uploaded file can never
  run as code even if it reaches the folder
- `upload.php` derives each file's extension from its sniffed MIME type, never
  from the uploaded filename. SVG is rejected because it executes script when
  opened directly
- Each editor has their own account; passwords are stored only as bcrypt hashes
  and checked with `password_verify()`, and plaintext is never written to disk
- A failed sign-in gives the same message whether the username or the password
  was wrong, and an unknown username still runs a hash comparison, so neither the
  wording nor the response time reveals which accounts exist
- Sign-in attempts are rate limited to 5 failures per IP address in 5 minutes,
  recorded in the database rather than a JSON file inside the web root
- CSRF tokens on all four write endpoints are compared with `hash_equals()`,
  so the check does not leak information through timing
- `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` and
  `Permissions-Policy` are set site-wide in `.htaccess`
- The database account is limited to SELECT/INSERT/UPDATE/DELETE on one schema
- Every save is wrapped in a transaction and recorded in `content_revisions`,
  giving a full audit trail of who changed what and when
- Saves use optimistic locking: if the page changed since you loaded it, the
  save is refused rather than silently overwriting the other editor's work
- **Never commit `config.php`** — it is in `.gitignore` and must be created
  separately on each server

### Media
Uploaded files live on disk under `assets/uploads/`; only their metadata is in
the database. Large binaries do not belong in a database — see the note below.

The `media` table records the type, size, original filename, who uploaded it and
when, plus recycle-bin state. If files are ever added or removed outside the CMS,
reconcile with:

```bash
php migrate.php --media
```

It registers files it finds that have no row, and reports rows whose file has
gone missing without deleting them — the row may hold the only record of who
uploaded it. The media library also reports a `missing` count for the same reason.

Deleting from the media library moves the file to `assets/uploads/recycle/` and
marks the row archived. It is purged automatically after 30 days.

### Why files are not stored in the database
A 300 MB PDF as a `LONGBLOB` would need `max_allowed_packet` raised to match, and
PHP would have to hold the whole file in memory to insert or serve it. Serving
through PHP also loses HTTP range requests, so opening page 2 of a large PDF would
download the entire file. Files on disk let Apache serve them directly, with range
support, while the database keeps the metadata it is good at.

### Backups
`data/*.json` only mirrors the *current* content. The revision history lives
solely in the database, so it needs its own backup:

```bash
php backup.php                       # dump to backups/, keeping the last 14
php backup.php --keep=30             # keep 30 instead
php backup.php --list                # show what you have
php backup.php --restore <file>      # restore one (asks to confirm)
```

Dumps use `--single-transaction`, so they are consistent and do not lock the
site. Restoring recreates the tables and therefore needs an administrative
database account — `backup.php` asks for one rather than granting DROP rights
to the account the site runs as.

**Schedule it.** On Windows, once a day at 2am:

```
schtasks /create /tn "PUP CMS backup" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\pup-maragondon-accreditation-noassets\backup.php" /sc daily /st 02:00
```

On Linux, the cron equivalent:

```
0 2 * * * /usr/bin/php /path/to/site/backup.php
```

The `backups/` folder is blocked from HTTP access and excluded from git.

### Pruning revision history
Every save stores a full copy of the page, so history grows steadily — the
largest page here is about 67 KB per version. To cap it:

```bash
php backup.php --prune-revisions=20   # keep the newest 20 versions per page
```

The version a page currently sits on is always kept, whatever the limit.

### Before hosting this publicly

The application side is hardened, but XAMPP's defaults are chosen for local
development. Work through this before exposing the site to the internet.

**1. Serve over HTTPS.** Without it the admin password and the session cookie
travel in plaintext. Once a certificate is in place, the session cookie marks
itself `Secure` automatically (see `session.php`) — then add HSTS to `.htaccess`:

```apache
Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
```

Do not add that line before HTTPS works, or browsers will refuse the site.

**2. Turn off error display.** In `php.ini`:

```ini
display_errors = Off
log_errors = On
expose_php = Off
```

A visible stack trace exposes filesystem paths and query structure.

**3. Set a MySQL root password.** The site itself connects as `pupcms`, which is
limited to this one schema, so this is about the server rather than the app:

```sql
ALTER USER 'root'@'localhost' IDENTIFIED BY 'a-strong-password';
```

**4. Trim the server banner.** In `httpd.conf` (not settable from `.htaccess`):

```apache
ServerTokens Prod
```

**5. Consider a Content-Security-Policy.** Left off deliberately: the pages load
Google Fonts and use inline scripts, so a strict policy silently breaks the admin
panel unless it is tested first.

**6. Restrict or remove phpMyAdmin**, which XAMPP ships and which should never be
reachable from the internet.
### Deployment note
`Options -Indexes` in `.htaccess` needs `AllowOverride Options` (or `All`) on the
server. If the site returns HTTP 500 after deploying, check that first. The
`php_value` lines only apply under mod_php; if PHP runs as FastCGI or FPM, set
those limits in `php.ini` instead.

---

## Troubleshooting

| Problem | Solution |
|---|---|
| "Could not write temp file" | Run `chmod 755 data/` on the server |
| "Missing config.php" on the admin page | Run `cp config.sample.php config.php`, then `php hash-password.php` |
| Login not working | Regenerate the hash with `php hash-password.php` and update `config.php` |
| Upload rejected as too large | `upload.php` caps uploads at 100 MB; host larger PDFs externally |
| Changes not appearing | Clear browser cache, or check JSON was saved correctly |
| "Database unavailable" when saving | Start MySQL. Public pages keep working from the `data/` mirror, but saving requires the database |
| "This page was changed by someone else" | Another editor saved while you were editing. Reload, redo your change, save again |
| Want to see edit history | Click **History** in the admin top bar, or query `content_revisions` directly |
| Restored the wrong version | Open History again and restore the one you wanted — nothing is ever deleted |
| Lost the database entirely | `php backup.php --list`, then `php backup.php --restore <file>` |
| Restore says "DROP command denied" | Enter an admin account (usually `root`) at the prompt, not the site's own database user |
| Images not showing | Verify the image path is correct relative to the site root |
