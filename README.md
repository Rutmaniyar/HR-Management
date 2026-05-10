# HR System

HR System is an open-source PHP 8+ HR and payroll application designed for standard shared hosting and cPanel. It uses a clean MVC structure, MySQL/MariaDB, Bootstrap via CDN, vanilla JavaScript, private file storage, a browser installer, and cron-compatible maintenance scripts.

## Features

- Browser installer with requirement checks, database test/import, company setup, admin setup, SMTP setup, and installer lock.
- Secure authentication, password reset flow, password change, session hardening, CSRF protection, login throttling, and RBAC.
- Roles for Company Admin, HR Manager, Payroll Officer, Manager/Supervisor, and Employee.
- Employee management with Work, Resume, Personal, Payroll, Documents, Activity Log, and Settings tabs.
- Employee self-service for profile updates, documents, attendance, leave, expenses, payslips, appraisals, and password changes.
- Clock in/out with duplicate open-session prevention, IP/user agent, optional geolocation, late/early/missing-checkout flags, corrections, audit logs, and CSV export.
- Private document uploads/downloads, document types, expiry dates, expiry reminders, dashboard notifications, and email notifications.
- Leave, expense, performance, payroll, reports, company settings, master data, notification settings, PWA manifest, and service worker.

## Requirements

- PHP 8.0 or newer.
- MySQL 5.7+/MariaDB 10.3+ recommended.
- PHP extensions: PDO, PDO MySQL, mbstring, fileinfo, openssl, json, curl. GD or Imagick is recommended for logo/image handling.
- Apache with `.htaccess` support for shared hosting protection and clean URLs.

## Installation

1. Upload the project files to your hosting root directory.
2. Create an empty MySQL/MariaDB database and database user in cPanel.
3. Make these folders writable during installation:
   - `storage`
   - `storage/uploads`
   - `storage/logs`
   - `config`
4. Open `https://your-domain.example/install/` in a browser.
5. Follow the setup wizard.
6. After installation, the wizard creates `storage/installed.lock` and redirects to login.
7. If your host allows it, remove write permissions from `config` after `config/database.php` has been created.

## Cron Jobs

Set these in cPanel Cron Jobs:

```bash
php /home/YOUR_ACCOUNT/public_html/cron/document_expiry.php
php /home/YOUR_ACCOUNT/public_html/cron/attendance_daily.php
```

Recommended schedule:

- `cron/document_expiry.php`: once daily.
- `cron/attendance_daily.php`: once daily after midnight.

## Development Checks

Run PHP syntax checks:

```powershell
powershell -ExecutionPolicy Bypass -File tests/run-syntax.ps1
```

Run the smoke checks:

```bash
php tests/smoke.php
php tests/security-smoke.php
php tests/backend-static.php
php tests/architecture-static.php
php tests/a11y-static.php
php tests/design-system.php
```

Run locally with PHP's built-in server:

```bash
php -S 127.0.0.1:8000 dev-router.php
```

## Project Structure

```text
app/         MVC controllers, core classes, models, services, views
config/      App config and generated database.php
database/    schema.sql and seeds.sql
public/      Front controller assets, manifest, service worker
routes/      Web route definitions
install/     Browser installer
cron/        Cron-compatible maintenance scripts
storage/     Private uploads, logs, cache, installed.lock
docs/        Architecture, security, deployment, and spec notes
tests/       Syntax and smoke checks
```

## Security Checklist

- Use HTTPS.
- Keep `storage/`, `config/`, `database/`, `app/`, and `routes/` out of public access.
- Keep `storage/installed.lock` after installation.
- Use strong admin passwords.
- Review roles before granting payroll/document permissions.
- Configure cron from the hosting control panel, not public web routes.
- Back up the database and `storage/uploads` regularly.
