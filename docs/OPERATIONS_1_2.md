# OpenHR 1.2 operations guide

> **Oracle deployment update** · The Earthlink specification supersedes prior hosting constraints. Use [the Oracle and Coolify guide](DEPLOYMENT.md) for ARM64 deployment, scheduled jobs and image updates. Review [UTC migration](UTC.md) and [remote licensing](LICENSING.md). Shared hosting and ZIP instructions apply only to standalone installations.

## Before accepting employee records

1. Use a reviewed release. Keep credentials and keys outside the package. Install the locked PHP dependencies on the build machine. Review [signing and encrypted recovery](RELEASING.md) and [private file storage](PRIVATE_UPLOADS.md). Keep the application key, backup key and signing key separate. Test restoration away from live data.
2. For an upgrade, pause writes and scheduled jobs. Back up the current database, configuration, keys, uploads and application tree. Restore a copy in isolation and rehearse the upgrade there. Preserve config/database.php, config/app.key.php, the installer lock and persistent storage. Deploy the matching application and vendor files together.
3. With a maintenance account configured on the isolated installation, run `php scripts/migrate.php --apply`. Check the migrations table and repeat to confirm zero pending scripts. The fresh installer runs these migrations automatically. Some database DDL commits immediately. Restore the complete previous snapshot if the upgrade fails.
4. Provision a fresh database account with no inherited or global privileges. As the maintenance account run `php scripts/runtime-grants.php openhr_app localhost` with the actual account name and exact client host. Review the printed SQL and have the database administrator apply it. Rebuild grants when tables change. Switch config/database.php to the runtime account before allowing web access. Never leave maintenance credentials in the running application.
5. Check SHOW GRANTS for the web account. It should only read and append activity_logs, and cannot delete users or employees because those deletes can clear audit references. Test on a copy with a synthetic entry. Verify UPDATE and DELETE fail. Record exceptional historical redactions with an authorised ticket, affected IDs, reason and operator in an independent change register. Privileged database administrators remain capable of changing data.
6. The restricted account cannot apply schema changes through the browser updater. Use maintenance deployments for upgrades. If the hosting panel cannot provide table-level grants, record that limitation and resolve it before treating the history as immutable.
7. Verify anonymous, unrelated and authorised downloads through the real web server, including the static delivery path and the configured subdirectory. Verify HTTPS, sign-out, recovery, role changes, scheduled jobs and outbound delivery before opening access. Resume jobs and writes only after those checks.

## Account and workflow changes

Employees can edit their display name. HR records changes to legal name, work email or employment status with a reason. Use a short case reference and avoid private details in reasons. Sign-in email changes require verification at both mailboxes. For loss of mailbox access, verify identity independently before a company administrator confirms recovery in the employee account settings. Check the recovery event and review active access. Pilot authenticator enrolment with privileged users and keep one-use recovery codes offline.

Review payroll policy before publishing. Enable independent approval where staffing permits. Document any single-operator exception and inspect the gross, deduction and net totals. Manager approval of manual leave sends the request to HR. The dashboard shows the next requests and counts colleagues already away.

Attendance exports use the same access rules and filters as the attendance screen. People with only payroll access see their own attendance. HR and attendance correction roles can choose employees. The screen shows 50 records per page. Export downloads the full filtered date range in batches of 500, including pages beyond the first 5,000 records. Use the missing checkout filter to reconcile flagged shifts. Direct CSV requests default to the current month.

The demographic CSV now contains field, label and total. It excludes groups smaller than five and omits employee identifiers. Update any dependent imports. Wellbeing results show at most 100 people on screen, with the total calculated separately. Only authorised HR users should receive these indicators.

## Reminders

Run `php cron/document_expiry.php` regularly. The most urgent elapsed threshold catches up after a missed run. The job processes up to 50 queued emails per invocation and delays failed attempts by 30 minutes. Schedule runs at least every 30 minutes if that retry interval matters. After five attempts, check SMTP, the job log and pending deliveries. Investigate failures before manually requeuing individual rows. A successful SMTP handoff does not prove inbox delivery. Managers receive a generic prompt for employee-visible documents. They do not gain file access. A renewal closes the old cycle.

## Integration clients

Use an HTTPS Bearer token with the matching read scope on GET /api/v1/employees, /api/v1/attendance or /api/v1/leave. New tokens default to 90 days. Replace them before expiry, test the new credential and revoke the old token. Rotate legacy tokens without expiry. Keep external providers disabled until approved.

Without query parameters, response data retains the existing limits of 500 employees or 1,000 attendance or leave rows. Request `?limit=100` to receive next_cursor. Pass it as `?limit=100&cursor=123` on the same feed until null. Values are stable for an unchanged dataset. A concurrent rename or date correction may move a row. Reconcile after bulk edits. Invalid sizes or missing anchors return 400. Restart if an anchor disappeared. Invalid, expired or revoked credentials return 401. Missing scope or resource access returns 403. Retain X-Request-ID for support and never log the token. Page limits apply per request. No application-wide requests-per-minute quota is imposed on these feeds. Configure host limits and back off on 429.

## Local verification

Use a disposable loopback MariaDB instance only. The mutation suites intentionally create and modify records. The large-data test requires a fresh wizard installation named openhr_pilot followed by digits on port 33918, a test admin at admin@openhr.test, demo data, and linked accounts for DEMO001, DEMO002 and DEMO003 with employee, payroll officer and manager roles. Serve the isolated tree on 127.0.0.1 ports 18918 and 18919 with PHP dev-router.php and the same storage/sessions path. Do not expose these ports externally.

Run the workflow, feature workflow, screen matrix and integrity checks before the large fixtures. Run `php tests/release-workflows.php --disposable`, then `php tests/publication-race.php --disposable`. Use Playwright, Chromium and axe-core on the development machine for `node tests/clock-race.cjs` and `node tests/ui-journeys.cjs`. Supply OPENHR_QA_PASSWORD for the synthetic administrator and optionally CHROME for a local Chromium executable. Run `node tests/offline.cjs` with the same environment for the offline cache and back navigation checks. The clock test replaces the demo password. To repeat the journeys on other engines, install their Playwright binaries and set OPENHR_BROWSER to firefox or webkit. The default is chromium. The browser test also checks attendance CSV filters and counts, so run it after the large fixtures.

To rehearse an upgrade, extract only the database directory of a trusted prior release into a temporary directory. Configure OPENHR_TEST_MYSQL_PORT and OPENHR_TEST_MYSQL_PASSWORD for an isolated loopback server. Run `php tests/upgrade-rollback.php --disposable /path/to/previous/database`. The test creates two random databases, checks the migration history on a repeat run, restores a pre-upgrade encrypted snapshot into the second database and removes its fixtures. Discard the test installation when finished.

Complete the five-manager leave handoff and five-employee location failure pilot in [the report](FINAL_IMPROVEMENTS.md) before wider rollout. Check physical phones, keyboard zoom and screen readers with representative users. The app keeps frequent controls stationary and does not delay server-rendered content to display a loading effect.
