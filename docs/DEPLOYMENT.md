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

After installation, leave `storage` writable and make `config` read-only if your host supports it.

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
