# OpenHR on Oracle Cloud and Coolify

This runbook follows the Earthlink infrastructure specification v1.0. It targets the existing Ubuntu LTS ARM64 host, Docker Engine, Compose v2, Coolify and private Tailscale administration. The existing PHP application requires MariaDB. Keep the monolith and local assets. No separate queue, registry, object storage subscription, Kubernetes or paid service is required to build it.

Fresh databases use UTC storage. Read [UTC upgrades](UTC.md) before connecting any existing database. The server name in the installer is db, port 3306. Use the database name and user provisioned in the deployment environment.

## Preflight and release ownership

1. Get approval for the environment, access class, hostname, resource budget, data region, retention and dependencies. Verify the OCI tenancy type, home region, Ampere A1 allocation, actual free quotas and other workloads. Confirm Tailscale licensing for commercial administration. Keep a tested independent OCI recovery path. Preserve existing infrastructure.
2. From an authorised private session run the read-only checks below. Keep hostnames and raw output private. Verify the installed Coolify version, proxy, proxy network and scheduled task timezone separately.

~~~sh
uname -m
cat /etc/os-release
nproc
free -h
lsblk
df -h
docker version
docker compose version
docker system df
docker stats --no-stream
tailscale status
sudo ss -ltnp
~~~

3. Use the specification's 2 OCPU and 12 GB planning baseline until measured. Reserve at least 3 GB for platform and headroom. Measure CPU, memory peaks, database growth, storage and build time under representative load. Run one heavy build at a time. Inspect disk at 70% and investigate by 80%. Never prune production volumes indiscriminately.
4. Check actual database and backup capacity, request and egress quotas, CI minutes and registry storage. Review usage monthly and before increasing traffic. Use hard limits where available. Alerts alone cannot prevent overages. No paid upgrade, new domain, new provider or entitlement change is authorised by this guide.

## Coolify deployment

- In the authorised environment select the private Git repository and reviewed release commit. Use the root Compose definition, multi-stage Dockerfile and final runtime target. Build with BuildKit on native ARM64 or a controlled off-host Buildx builder. Inspect upstream image manifests for linux/arm64. Do not run untrusted pull requests on a production builder. Record commit, image ID, registry digest if used, image size, migration version, settings revision, backup reference and previous good release before promotion.
- Keep one release path through Coolify. Disable unattended deployments until approval and tests are in place. Use the environment example as a field list. Inject secrets at runtime through Coolify. Never print the resolved Compose configuration, use build arguments for secrets or paste keys in logs. Use independent random credentials for this database. Only the database service receives its administrator password.
- Route only app port 8080 through the approved Coolify proxy. Keep db on its project-private network at db port 3306. Do not publish host application or data ports. Restrict SSH and Coolify administration to the tailnet. Test an independent private session and recovery route before tightening existing firewall rules. Verify OCI rules, Docker firewall behaviour and actual reachability. Keep public ingress to the proxy on 80 and 443 where applicable. For private deployments verify denial over both the public IP and hostname.
- Configure the approved DNS record, ACME certificate and HTTPS redirect. If Cloudflare is enabled use Full (strict) and bypass caching for protected routes. Confirm client-supplied forwarding headers cannot override trusted proxy metadata. Set the company public URL to the canonical HTTPS origin for reset links. Keep deployment and administration routes private.
- Use project-specific persistent volumes for MariaDB data, /var/www/html/config and /var/www/html/storage. Confirm the image's unprivileged user can access its writable paths. Never attach a new release to an empty volume by mistake. The backup scripts assume uploads within storage/uploads. Arrange separate coverage first if relocating files.
- Keep setup private over HTTPS. For a new deployment provision OPENHR_INSTALL_TOKEN with at least 32 random characters. Use HTTP Basic user setup and that secret on /install/. Use an empty dedicated database with a temporary schema owner. Set company timezone, first administrator and approved SMTP relay. Omit demo data. Finish setup, remove the installer token and confirm /install/ remains locked. Preserve storage/installed.lock and config/app.key.php.
- Before opening access, have the DBA create a fresh restricted account. With the maintenance connection still in place run the following command using the actual isolated Docker network and dotted netmask. The subnet below is illustrative. Review and apply the printed table grants as the DBA. Replace the connection in config/database.php with this account through an approved private maintenance session. Use project-private networking and restrict the MariaDB account to the narrowest working client range. Check SHOW GRANTS and test audit insert success and update/delete denial on a copy.

~~~sh
docker compose exec -T app php scripts/runtime-grants.php openhr_app 172.30.8.0/255.255.255.0
~~~

## Upgrade and acceptance

Use the deployed Compose project context, including the exact project name and environment Coolify uses. Check docker compose ps first. Keep all administrative commands off the public web. Back up first, stop scheduled jobs and drain writes. Rehearse migrations on a restored copy. Review [UTC conversion](UTC.md) before changing storage mode on an existing installation. Never assume old wall-clock timestamps were UTC. Run explicit schema changes from the new image in maintenance mode with temporary schema credentials. Do not run migrations on each restart.

~~~sh
docker compose run --rm --no-deps app php scripts/migrate.php --apply
~~~

Refresh table grants for new tables, restore the restricted runtime connection and deploy the reviewed image. Check /healthz for process liveness and /readyz for installation and database readiness. Verify redirects, HTTPS, sign-in, role changes, revocation, protected downloads and anonymous denial. Inspect no-store headers and confirm no CDN hit on private HTML. Check direct access to a synthetic upload and configuration path returns 403 or 404. Test persistence after replacing the container in isolation. Verify ARM64, resource limits, health, restart, image contents and absence of unintended published ports. Record results, then reopen access and resume schedules. Use a controlled immutable redeploy for later updates.

## Scheduled work and monitoring

Use Coolify scheduled commands inside app from /var/www/html. Start with the following UTC examples and tune to measured load. Choose the attendance maintenance time after company-local midnight, including daylight saving transitions. Avoid overlapping jobs and the backup window. Check that disabled features remain inactive.

| Command | Example schedule | Purpose |
| --- | --- | --- |
| php cron/document_expiry.php | 10 and 40 minutes past each hour | Catch up missed thresholds and retry failed delivery |
| php cron/attendance_daily.php | Daily at 02:20 | Reconcile missing checkouts |
| php cron/license.php | Every 15 minutes when [licensing](LICENSING.md) is configured | Verify signed status and refresh the local cache |
| php cron/rtw.php | Hourly at minute 25, only when approved | Process the provider queue under its allowance |

Use the approved authenticated SMTP relay with TLS. Avoid direct outbound port 25. Keep automated Right to Work disabled until the provider, key, quota, privacy and cost are approved. Check usage outside OpenHR too. Manual evidence stays available. Limit access to unencrypted files on the upload volume and include them in encrypted backups.

Assign an on-call operator for health, certificate expiry, external reachability, high memory or sustained CPU load, disk growth, overdue backups and failed jobs. Bound both Docker log rotation and application file retention. Inspect queue age, SMTP retries and cron completion. Escalate persistent failures to the service owner. Redact identifiers in shared reports.

## Daily native encrypted snapshots

The host operator needs Compose access, Bash, GNU core utilities, util-linux, gzip and age. The runtime image needs a shell, find and GNU tar. The database service must have MariaDB client tools and its database-scoped MARIADB_USER, MARIADB_PASSWORD and MARIADB_DATABASE available. No Docker socket goes into the app. age is open source under BSD-3-Clause. Existing private storage can be used without introducing an external API. Confirm commercial licensing, available capacity, retention and all transfer costs before enabling any optional destination.

Generate a dedicated age identity on a separate trusted recovery system. Store its private key in independent escrow. Provide only the public recipient line to the backup host. Approve and mount a dedicated, private off-host destination over an encrypted transport. Verify its actual source with findmnt, available bytes, write access, durability, versioning and retention. A mountpoint check alone cannot prove independence. The operator should retain a second independently controlled recovery copy and separate encrypted Coolify configuration, environment, key material and release metadata. A volume snapshot alone is insufficient.

~~~sh
# Offline recovery system only
umask 077
age-keygen -o recovery.agekey
age-keygen -y recovery.agekey > recipient.txt

# Authorised host, in the running application's Compose project
findmnt --target /mnt/openhr-offsite
bash deploy/ops/snapshot.sh /mnt/openhr-offsite /etc/openhr/recipient.txt
~~~

Schedule the host script daily in a verified quiet window, avoiding deployments and all independent writers. Drain traffic and pause schedules first. The script requires a single running app. It stops that service briefly, streams a transactional native MariaDB dump and a read-only tar of the installer lock, database config, application key and uploads through age, and records encrypted image and migration metadata. It restarts the app before transfer and attempts a restart on failure. Keep local temporary capacity for one encrypted set. Sessions, caches, mutable logs and older backups are excluded. The immutable image supplies application code and default configuration. A successful transfer includes COMPLETE and verified checksums. Verify readiness after each run, resume jobs and alert on a nonzero exit, missing marker or backup age over 24 hours. Keep a trusted separate record of the checksum manifest and destination version. Encryption to a public recipient does not identify the sender.

## Isolated restore and rollback

Use an isolated recovery host with age, Python 3.12 or newer and space for the decrypted SQL and uploads on a protected encrypted filesystem. Disable integrations, email, jobs and external traffic there. Choose a trusted completed snapshot and verify its version against the independent record. Run as an unprivileged recovery operator.

~~~sh
bash deploy/ops/restore.sh /mnt/openhr-offsite/SNAPSHOT /secure/recovery.agekey /secure/new-recovery
~~~

The script checks hashes and encrypted inventory, then decrypts into a new private directory. Discard incomplete output securely. Only proceed with a RESTORED marker. Review inventory.txt, confirm the matching image and migration set, then provision an empty, isolated database using a compatible MariaDB version. Import with a disposable database-scoped account using a protected client defaults file. Never import over an active database.

~~~sh
mariadb --defaults-extra-file=/secure/recovery-client.cnf openhr_recovery < /secure/new-recovery/database.sql
~~~

Restore config/app.key.php, storage/installed.lock and storage/uploads into fresh matched volumes. Rewrite the recovered database config to the isolated credentials before starting PHP. Ensure the runtime UID owns the writable paths. Regenerate restricted grants. Compare row counts, employee identifiers, payroll totals, audit entries, encrypted values, private document hashes and download permissions. Verify readiness, sign-in, cancellation of old sessions and persistence after restart. Measure each drill against the proposed 24-hour recovery point and 8-hour recovery time. These are targets.

For rollback, isolate traffic, pause jobs and preserve the failed state. Redeploy the previous immutable image and matching configuration only if the schema is compatible. Otherwise restore the matching database, uploads and configuration together to fresh volumes as above. Reconcile writes after the recovery point with the owner before switching traffic. Record the outcome and keep the previous recoverable copy until the replacement has passed a restore drill. Never automatically discard the only usable backup.

Run bash tests/ops-recovery.sh --disposable on a non-root Linux test machine with MariaDB client and server tools, age and Python. The fixture uses an isolated socket, native SQL and real encryption with simulated Docker transport and mount checks. It does not validate actual OCI access, storage durability or a live deployment. Rehearse on approved staging before production.
