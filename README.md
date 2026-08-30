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
├── config.php            ← Admin password — NOT committed, create on each server
│
├── upload.php            ← Media upload endpoint (MIME-validated)
├── media-list.php        ← Lists uploaded media for the admin panel
├── rename.php            ← Renames a media file
├── archive.php           ← Recycle bin: archive / restore / delete
│
├── data/                 ← All editable content stored as JSON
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

### 4. Access the admin panel
Go to: `https://yoursite.com/admin.php`

This URL is not linked anywhere on the public site — it is hidden by URL only.
Log in with the password you set above.

---

## How to Use the Admin Panel

1. Open `admin.php` in your browser
2. Log in with the password
3. Click any page in the sidebar (Home, About, Exhibit, BSME Program, BSME Compliance)
4. Edit any field — text fields, image URLs, PDF paths, YouTube IDs
5. Click **Save Changes** — the JSON file is updated immediately
6. Click **Preview** to see the live page in a new tab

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
- The admin password is stored only as a bcrypt hash and checked with
  `password_verify()`; the plaintext is never written to disk
- CSRF tokens on all four write endpoints are compared with `hash_equals()`,
  so the check does not leak information through timing
- `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` and
  `Permissions-Policy` are set site-wide in `.htaccess`
- **Never commit `config.php`** — it is in `.gitignore` and must be created
  separately on each server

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
| Images not showing | Verify the image path is correct relative to the site root |
