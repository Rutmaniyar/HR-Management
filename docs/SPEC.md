# HR System Specification

> **Oracle deployment update** · The Earthlink specification supersedes prior hosting constraints. Use [the Oracle and Coolify guide](DEPLOYMENT.md) for ARM64 deployment, scheduled jobs and image updates. Review [UTC migration](UTC.md) and [remote licensing](LICENSING.md). Shared hosting and ZIP instructions apply only to standalone installations.

Status: Approved initial implementation from user-provided requirements.

## Context

Growing businesses need a PHP HR and payroll system that installs like common shared-hosting software instead of requiring Docker, Node.js, queues, or VPS administration. The system must provide HR operations, payroll workflows, employee self-service, document security, and auditability while remaining portable to cPanel.

## Functional Requirements

FR-1 The system MUST install through a browser wizard with requirement checks, database setup, company setup, admin setup, SMTP setup, and installer lock.

FR-2 The system MUST use PHP 8+, MySQL/MariaDB, PDO prepared statements, and a clean MVC structure.

FR-3 The system MUST implement RBAC roles for Company Admin, HR Manager, Payroll Officer, Manager/Supervisor, and Employee.

FR-4 The system MUST support secure login, logout, password reset, password change, user profile, CSRF protection, and session hardening.

FR-5 The system MUST support employee records, departments, branches, designations, employment details, reporting manager, onboarding, job changes, and status tracking.

FR-6 Employee profiles MUST include Work, Resume, Personal, Payroll, Documents, Activity Log, and Settings tabs.

FR-7 Employees MUST be able to use self-service for permitted profile edits, document uploads, attendance, leave, expenses, payslips, notifications, and password changes.

FR-8 Attendance MUST support clock in/out, prevent duplicate open sessions, store IP/user agent/geolocation, flag late/early/missing checkout, support HR corrections with reason, and export CSV.

FR-9 Documents MUST be stored outside public access, validated by MIME/size, downloaded through permission-checked PHP routes, and support expiry dates.

FR-10 Document expiry reminders MUST support dashboard notifications, email notifications, configurable intervals, cron execution, and resolution.

FR-11 Activity logs MUST be immutable and record sensitive employee, document, payroll, attendance, leave, and expense changes.

FR-12 Leave, expense, performance, payroll, reports, and settings modules MUST provide working workflows compatible with shared hosting.

FR-13 The app MUST include PWA manifest and service worker assets.

## Non-Functional Requirements

NFR-1 No required Node.js build step.

NFR-2 No Docker requirement.

NFR-3 Uploads MUST be private by default.

NFR-4 List pages SHOULD use indexed queries and bounded exports.

NFR-5 UI MUST be responsive for desktop and mobile.

NFR-6 The installer MUST not run after `storage/installed.lock` exists.

## Acceptance Criteria

AC-1 Given a compatible PHP host, when the installer is opened, then each requirement is shown with pass/fail status.

AC-2 Given valid database credentials, when the database setup is continued, then `schema.sql` and `seeds.sql` are imported.

AC-3 Given company/admin details, when setup finishes, then the admin can sign in and the installer is locked.

AC-4 Given an employee user, when clock-in is open, then a second clock-in is blocked until clock-out.

AC-5 Given a private document, when a user downloads it, then authorization is checked before the file is streamed.

AC-6 Given expiring documents, when the document expiry cron runs, then notifications are created for employee, HR/admin, and manager recipients.

AC-7 Given a payroll period and salary assignments, when payroll is run, then payslips are generated.

## Out Of Scope For Initial Build

- Country-specific statutory tax engines are represented as configurable/manual rules, not certified tax filing logic.
- Native mobile apps are out of scope; PWA support is included.
- Background workers are out of scope; cPanel cron scripts are included.
