# Security

## Implemented Controls

- PDO prepared statements with emulated prepares disabled.
- Password hashing with `password_hash()`.
- Session cookies configured as HTTP-only, SameSite=Lax, and secure when HTTPS is active.
- CSRF token validation on POST routes.
- RBAC checks on protected routes.
- Progressive login throttling by account and address. Optional authenticator codes and one-use recovery codes. Sign-in email changes require reauthentication and confirmation from both mailboxes.
- Password reset request throttling and email-only reset delivery.
- Escaped output through `e()`.
- Response security headers from PHP and `.htaccess`.
- Private upload storage supports OPENHR_PRIVATE_STORAGE outside the site. The fallback under storage requires verified static access protection. See [deployment checks](PRIVATE_UPLOADS.md).
- Use [restricted runtime grants](OPERATIONS_1_2.md) for append-only activity history. A database administrator can still modify stored data.
- `.htaccess` denies access to `app`, `config`, `database`, `routes`, and `storage`.
- `.htaccess` also denies web access to cron scripts, docs, tests, graph output, local dev router, and common backup/log file extensions.
- Document downloads stream through `DocumentController::download`.
- Upload MIME and size validation through `finfo`.
- Uploaded files use MIME-derived safe extensions and randomized stored names.
- Installer lock through `storage/installed.lock`.
- Installer-generated application encryption key in `config/app.key.php`.
- SMTP passwords encrypted with AES-256-GCM.
- Generated secret-bearing files are ignored by `.gitignore`, including `config/database.php`, `config/app.key.php`, local `.env*` files, runtime logs, and uploads.
- `scripts/scan-secrets.php` scans application files for likely committed credentials while excluding local tool/reference folders.
- Employee, manager, attendance export, appraisal, report, notification, and payslip views are scoped server-side to prevent IDOR leaks.
- Cron scripts enforce CLI-only execution.
- Immutable activity logs for sensitive actions.

## Deployment Hardening

- Use HTTPS only.
- Keep backups encrypted.
- Restrict cPanel file manager/FTP accounts.
- Disable PHP error display in production.
- Remove write permissions from `config/` after installation when possible.
- Run `php scripts/scan-secrets.php` before packaging or publishing the project.
- Review payroll/document permissions before adding HR users.

## Known Operational Decisions

The installer generates `config/app.key.php` and uses it for SMTP secret encryption. If this key is lost, encrypted SMTP credentials cannot be decrypted and must be re-entered. Limit admin access to the hosting account and database.
