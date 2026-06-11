# cPanel Deployment Guide

## Upload

Upload all files to the hosting root, commonly `public_html`.

Do not move only `public/`; this project is designed so root `.htaccess` protects private folders and rewrites to `public/index.php`.

## Database

Create a MySQL/MariaDB database and user in cPanel. Grant the user all privileges on that database.

## Permissions

During installation, these must be writable:

- `config`
- `storage`
- `storage/uploads`
- `storage/logs`

After installation, leave `storage` writable. `config` can be read-only during normal use, but the application root and managed code directories must be writable by PHP when using one-click software updates.

## Installer

Open:

```text
https://your-domain.example/install/
```

Complete all steps. The installer writes `config/database.php` and `config/app.key.php`, imports `database/schema.sql` and `database/seeds.sql`, creates the first admin, stores encrypted SMTP settings, and writes `storage/installed.lock`.

Before packaging or publishing a copy of the project, run:

```bash
php scripts/scan-secrets.php
```

The generated `config/database.php`, `config/app.key.php`, local `.env*` files, runtime logs, and uploaded files are intentionally ignored by `.gitignore` and should stay local to each installation.

## Software Updates

Open **Settings > Software Updates** as a user with `manage_settings`.

1. Click **Check for Updates**. The public repository does not require a GitHub token.
2. When a newer stable release is shown, confirm and click **Install Update**.
3. Optional: if the server reaches GitHub's anonymous API rate limit, create a fine-grained token with read-only **Contents** access and save it in the update settings.

The updater checks GitHub's latest published full release, caches checks for six hours, and compares semantic versions. Draft releases, prereleases, and unreleased `main` commits are ignored. If an optional token is configured, it is encrypted with `config/app.key.php` and stored in `storage/update-state.json`; it is never displayed after saving.

The release must contain these exact assets:

```text
hr-system-vX.Y.Z.tar.gz
hr-system-vX.Y.Z.tar.gz.sha256
```

The SHA-256 checksum and embedded release metadata are verified before any application files are replaced.

Before replacing files, the updater writes:

- `storage/backups/software-update-*/database.sql`
- `storage/backups/software-update-*/files/`
- `storage/backups/software-update-*/files.json`

The site returns HTTP 503 while an update is being applied. Locks older than one hour are treated as stale so a terminated PHP process does not permanently block the site.

The updater preserves `config/database.php`, `config/app.key.php`, `.env*`, all of `storage`, uploads, logs, and local backups. It requires PHP cURL, OpenSSL, Phar, and zlib, and PHP must be able to write the application files. Code files are restored automatically if deployment or migrations fail. SQL migrations are forward-only, so restore `database.sql` manually through phpMyAdmin if a migration changed the schema before failing.

## Cron

Add daily cron jobs:

```bash
php /home/YOUR_ACCOUNT/public_html/cron/document_expiry.php
php /home/YOUR_ACCOUNT/public_html/cron/attendance_daily.php
```

## Troubleshooting

- 404 on clean URLs: confirm Apache `mod_rewrite` and `.htaccess` are enabled.
- Installer cannot write config: temporarily set `config` writable.
- Uploads fail: check `upload_max_filesize`, `post_max_size`, and `storage/uploads` permissions.
- Emails fail: verify SMTP host, port, encryption, username, password, and outbound SMTP restrictions with your host.
- Update check fails: verify that at least one stable GitHub Release has been published and outbound HTTPS to `api.github.com`, `github.com`, and `release-assets.githubusercontent.com` is allowed. If GitHub's anonymous API rate limit was reached, configure an optional read-only token.
- Update install fails: verify PHP has cURL, OpenSSL, Phar, and zlib, and that the application root plus `storage` are writable.
