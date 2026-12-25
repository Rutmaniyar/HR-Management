# HR System

HR System is a self-hosted HR and payroll application built with PHP, MySQL/MariaDB, Bootstrap, and vanilla JavaScript. The primary deployment target is Oracle Cloud Ampere A1 with Docker, Coolify, PHP 8.4 and MariaDB 10.11. Follow [deployment](docs/DEPLOYMENT.md), [UTC upgrades](docs/UTC.md) and [optional licensing](docs/LICENSING.md). For mobile integration see [personal API](docs/MOBILE.md).

## What it covers

- Employee records, role-based access, and employee self-service.
- Attendance, rotas, timesheets, leave, sickness, expenses, and mileage.
- Private documents, expiry reminders, recruitment, learning, performance, engagement, and safety.
- Payroll, payslips, reporting, and configurable feature access.
- A browser installer, scheduled maintenance, and updates from published GitHub Releases.

Third-party integrations need their own provider configuration and credentials. Review the available modules and permissions in a staging installation before enabling them for staff.

## Standalone PHP requirements

- PHP 8.1 or newer with PDO MySQL, mbstring, fileinfo, OpenSSL, cURL, Phar, and zlib.
- MySQL 5.7+ or MariaDB 10.3+.
- Apache with working .htaccess rules and HTTPS.
- Write access to config and storage during installation; storage must remain writable afterward.

## Prepare a standalone ZIP

Use the full release ZIP with its vendor directory. From source, run `composer install --no-dev --prefer-dist --no-plugins --no-scripts` on the build machine first. The installer cannot load a source checkout without dependencies. PHP needs the extensions in composer.lock. Check them with `composer check-platform-reqs --no-dev`.

Read the [1.2 operations guide](docs/OPERATIONS_1_2.md) before upgrading an existing installation. It covers private storage, runtime database grants, migrations, notification delivery, reporting changes and API pagination. See [release and recovery](docs/RELEASING.md) for backup encryption, signing and key provisioning.

## Alternative Apache installation

1. Create an empty MySQL/MariaDB database and user in your database manager.
2. Upload the complete application to the site root, usually public_html. Do not upload only the public directory: the root .htaccess protects private folders and routes requests to public/index.php.
3. Confirm the PHP version and extensions above, then make config, storage, storage/uploads, and storage/logs writable by PHP.
4. Check that all file requests respect the Apache access rules, including requests through a cache or proxy.
5. Open https://your-domain.example/install/ and complete the setup wizard. Keep the generated installer lock and application key private.
6. Add the scheduled jobs below.

Before storing real employee records, verify HTTPS, role permissions, backups, and that a harmless test file placed under storage/uploads cannot be fetched by its direct public URL while signed out. A blocked request should return 403 or 404, never 200. See [the deployment guide](docs/DEPLOYMENT.md) for the full checklist.

## Run locally

Start XAMPP's MySQL service, then run this from the project root with PHP available on your PATH:

~~~bash
php -S 127.0.0.1:8000 dev-router.php
~~~

Open http://127.0.0.1:8000/install/ for a fresh installation, or http://127.0.0.1:8000/login for an installed one.

## Scheduled jobs

Add these daily jobs in the standalone host scheduler, replacing the example account path with your actual path:

~~~bash
php /home/YOUR_ACCOUNT/public_html/cron/document_expiry.php
php /home/YOUR_ACCOUNT/public_html/cron/attendance_daily.php
~~~

If you enable Right to Work provider checks, configure its key and monthly allowance in the app, then schedule the worker every 5–15 minutes:

~~~bash
php /home/YOUR_ACCOUNT/public_html/cron/rtw.php
~~~

## Updates and checks

On standalone installations, administrators can install newer published stable releases from Settings > Software Updates. Release assets are checksum-verified and the updater creates backups, but database migrations are forward-only; keep an independent database and upload backup before updating. See [the release guide](docs/RELEASING.md).

For local checks:

~~~bash
powershell -ExecutionPolicy Bypass -File tests/run-syntax.ps1
php tests/smoke.php
php tests/security-smoke.php
~~~

Run workflow tests only against a disposable database; some intentionally create or retain records.

Further reading: [deployment](docs/DEPLOYMENT.md), [security](docs/SECURITY.md), and [architecture](docs/ARCHITECTURE.md).
