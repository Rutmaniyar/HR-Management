# UTC storage and upgrade

Set `OPENHR_UTC_STORAGE=1` **before installation on an empty database** and keep it set for every web process, CLI task and worker. The installer records `openhr_timestamp_storage=utc-v1` in `system_settings`. UTC connections set the SQL session time zone to `+00:00`. Keep the company time zone configured for local entry and display. Calendar dates such as attendance days stay local.

Existing installations without the marker can continue in legacy mode with the variable unset or set to `0`. The installed app blocks database access if the flag and marker disagree. Never add or remove the marker by hand.

## Convert an existing installation

1. Rehearse on a restored copy. Confirm the historical PHP company zone and the SQL session zone used by database-generated values. Use IANA names. Check the historical host configuration if SQL used `SYSTEM`. If either zone changed over time or the source is uncertain, stop and reconcile the affected records first.
2. Schedule downtime. Pause traffic, jobs and all writers. Take a verified, restorable backup of the database, files and configuration. Complete the release's schema migrations in legacy mode. The converter requires InnoDB for all affected tables.
3. From the project root, with `OPENHR_UTC_STORAGE=0`, run a dry run against the configured database. Replace both example zones with the verified historical zones.

   ```sh
   php scripts/convert-utc.php --company-zone=Europe/London --database-zone=UTC
   ```

   The count covers rows with at least one populated target field, including values already at UTC. The command checks selected legacy `DATETIME` fields, including manual versus automated right-to-work checks. It leaves `DATE` and SQL `TIMESTAMP` fields alone.

   An invalid or ambiguous clock time aborts the transaction. Review the reported field and key against original evidence. Correct proven data errors and repeat the dry run. A valid repeated hour requires a separately reviewed conversion using the original offset for that record. The standard command cannot choose between the two instants. Keep legacy mode until the ambiguity is resolved.

4. With all writers still stopped, apply once using the same zones.

   ```sh
   php scripts/convert-utc.php --company-zone=Europe/London --database-zone=UTC --apply
   ```

   The changes and marker commit together. If the process disconnects, inspect the marker before deciding whether to retry.
5. Set `OPENHR_UTC_STORAGE=1` everywhere and restart the processes. Verify the marker, readiness, a local midnight crossing, shift durations across DST, reminder times and an export before reopening traffic and resuming jobs.

## Recovery and tests

For rollback after commit, keep writers stopped, restore the verified pre-conversion backup and matching release configuration, then restart in legacy mode. Reconcile any later writes before restoring an older backup.

Run `php tests/utc.php` for application time handling. For database coverage, provide `OPENHR_TEST_MYSQL_PORT` and `OPENHR_TEST_MYSQL_PASSWORD` for a **disposable loopback** MariaDB root account, leave UTC mode off and run `php tests/utc-upgrade.php --disposable`. It creates and drops its own randomly named database, testing the actual schema, multiple batches, clock-change failures, rollback and repeat-run prevention.
