# Architecture

> **Oracle deployment update** · The Earthlink specification supersedes prior hosting constraints. Use [the Oracle and Coolify guide](DEPLOYMENT.md) for ARM64 deployment, scheduled jobs and image updates. Review [UTC migration](UTC.md) and [remote licensing](LICENSING.md). Shared hosting and ZIP instructions apply only to standalone installations.

HR System uses a dependency-light PHP MVC architecture.

## Request Flow

1. Apache rewrites requests to `public/index.php`.
2. `app/bootstrap.php` loads helpers, autoloading, config, and secure sessions.
3. `routes/web.php` maps paths to controllers and permissions.
4. Controllers call policy classes for resource authorization and services for workflows.
5. `ViewComposer` prepares shared layout data before PHP views render.
6. Views escape output with `e()` and include CSRF fields for POST forms.

## Core Components

- `App\Core\Database`: PDO connection, prepared queries, transactions.
- `App\Core\Auth`: login, user lookup, RBAC permission checks, login throttling.
- `App\Core\Csrf`: per-session CSRF token generation/validation.
- `App\Core\Router`: small route dispatcher with auth/permission options.
- `App\Core\ViewComposer`: layout data provider for current user and theme settings.
- `App\Core\Mailer`: no-dependency SMTP client with PHP `mail()` fallback.
- Policy classes under `app/Policies`: resource-level authorization for employee and document access.
- `App\Services\ActivityLogger`: immutable audit log writer.
- `App\Services\DocumentService`: private file upload validation/storage.
- `App\Services\MigrationRunner`: timestamped SQL migration runner for installer and upgrades.
- `App\Services\NotificationService`: dashboard/email notification generation.
- `App\Services\PayrollService`: payroll periods, payroll runs, payslip generation, and payroll audit logging.
- `App\Services\PerformanceService`: appraisal-cycle workflow and performance audit logging.

## Data Design

The schema is normalized around `employees`, with separate tables for personal details, contacts, addresses, education, immigration, payroll, contracts, documents, attendance, leave, expenses, performance, payroll, settings, and activity logs.

Foreign keys are used where shared-hosting MySQL/MariaDB supports them. Soft deletes are included on records that should remain auditable.
Attendance uses a generated open-session key so the database enforces one active, non-missing open clock-in per employee.

Fresh installs import `database/schema.sql`, then run timestamped SQL files from `database/migrations/`, then import seed data. The initial migration is a baseline marker because `schema.sql` remains the canonical fresh-install schema for shared hosting.

## Extension Points

- Add routes in `routes/web.php`.
- Add controllers in `app/Controllers`.
- Add data access or business logic in `app/Services`.
- Add resource authorization rules in `app/Policies`.
- Add tables through `database/migrations/*.sql`, then update `schema.sql` so new installs and upgrades stay aligned.
- Add permissions to `permissions` and `role_permissions`.

## Shared Hosting Notes

The app does not require Composer, Node.js, queues, Docker, or shell daemons. Cron scripts are plain PHP files under `cron/`.
