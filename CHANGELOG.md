# Changelog

All notable changes to HR System are documented in this file.

## [Unreleased]

### 1.2.0 candidate

- Separate sign-in and personnel changes, two-mailbox verification, optional authenticator enrolment, factor recovery, session revocation and progressive throttling.
- Add employee search and pagination, Resume, team review queues, reassignment, private files, versioned acknowledgements and retryable document reminders.
- Show payroll reconciliation, optional independent publication, leave review stages and location feedback. Improve safety, learning, recruitment, scheduling, project time, performance and settings workflows.
- Add cursor pagination to API feeds. Change demographic CSV to grouped counts with a minimum of five people per group.
- Package locked PHP dependencies, verify signed updates and support encrypted backup and restore. See [upgrade steps](docs/OPERATIONS_1_2.md).

## [1.1.0] - 2026-06-11

### Added

- Admin-managed software updates with maintenance mode, code/database backups, migrations, and rollback.
- Stable GitHub Release packaging with SHA-256 verification.
- Automated GitHub Actions release publishing and generated release notes.
- SMTP configuration and delivery testing from Settings.
- General starter designations for employee create and edit dropdowns.

### Fixed

- Retry-safe database installation and duplicate foreign-key handling.
- Installer logo and favicon file picker behavior.
