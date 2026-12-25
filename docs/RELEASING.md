# Release, backup and recovery

> **Oracle deployment update** · The Earthlink specification supersedes prior hosting constraints. Use [the Oracle and Coolify guide](DEPLOYMENT.md) for ARM64 deployment, scheduled jobs and image updates. Review [UTC migration](UTC.md) and [remote licensing](LICENSING.md). Shared hosting and ZIP instructions apply only to standalone installations.

Only publish stable semantic versions (`vX.Y.Z`) from a reviewed commit. Check `config/app.php`, `CHANGELOG.md`, project tests, migration rehearsal and the private file checks in [Deployment](DEPLOYMENT.md). The host needs PHP and the packaged dependencies. Composer and ZIP creation run on the build machine.

## Initial provisioning

1. On a trusted administrative computer, use OpenSSL to generate a dedicated signing key. Run these commands in a private directory outside the checkout. Restrict the key file to its owner.
2. Store the complete private PEM as the protected Actions secret `OPENHR_SIGNING_KEY_PEM`. Restrict release tags, workflow changes and access to dispatch releases. The web host only receives the public PEM.
3. Compare the public key fingerprint through an independent trusted channel. Give PHP the verified, multiline public PEM in `OPENHR_RELEASE_PUBLIC_KEY_PEM`, including the header and footer. Configure it outside web-accessible files. Repeat this independent verification before changing keys. Do not trust a replacement public key supplied in an update.

~~~sh
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out release-private.pem
openssl pkey -in release-private.pem -pubout -out release-public.pem
openssl pkey -pubin -in release-public.pem -outform DER | openssl dgst -sha256
~~~

Set a separate `OPENHR_BACKUP_KEY` in the PHP runtime and scheduled job environment. Generate it once on a trusted machine from a dependency-installed checkout. Capture the value privately, outside shell history and CI logs. Store its escrow copy and the existing application key (`config/app.key.php`) separately from backups. Keep previous backup keys until their snapshots expire.

~~~sh
php -r 'require "vendor/autoload.php"; echo Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString(), PHP_EOL;'
~~~

An installation without these keys can still check for updates. Installation via Settings requires both keys. Backups require only the backup key. A first upgrade from a version without signature checks should use a manually verified package on staging.

## Build and verify

Run `composer install --no-dev --prefer-dist --no-plugins --no-scripts` against the committed lockfile. The release workflow tests PHP 8.4 and 8.5, performs a MariaDB restore drill and checks package contents. Push a protected tag or dispatch **Publish Release** against the reviewed commit with version X.Y.Z. Publish a new version to correct a release. Never replace production artifacts in place.

The workflow publishes four assets. The ZIP contains the installer at the archive root. The tar archive contains a single versioned directory for the in-app updater. Both include production dependencies and notices. Local configuration, private keys, uploads, tests, database credentials, installer state and caches are excluded.

Verify the exact signed manifest before using either archive. Replace X.Y.Z with the version. Download both archives for the checksum command.

~~~sh
openssl dgst -sha256 -verify release-public.pem -signature hr-system-vX.Y.Z.tar.gz.sha256.sig hr-system-vX.Y.Z.tar.gz.sha256
sha256sum -c hr-system-vX.Y.Z.tar.gz.sha256
~~~

Stop if any verification fails. On a development machine without a signing key, an isolated test build can use `php scripts/build-release.php X.Y.Z dist COMMIT_SHA --unsigned-preview` with the full 40-character commit identifier. Such output is for local testing only. The updater rejects a missing or invalid signature.

## Recovery drill

1. Pause writes, uploads and scheduled changes during the snapshot. Confirm adequate temporary disk space. Run `php scripts/backup.php create` from the application directory with the same private upload path as the web process. Save the printed snapshot directory off-host using a private destination. Retain the entire folder, including its encrypted inventory.
2. On an isolated system with the same verified application version and dependencies, run `php scripts/backup.php restore /private/snapshot-path /private/new-recovery`. The destination must be new, outside the application and all public roots. The command decrypts data and checks the file inventory. It never imports a database. Discard any partial output after an error.
3. Import the recovered `database.sql` with the MySQL client or phpMyAdmin into a **new, empty database**. The dump contains DROP TABLE statements. It covers application tables and data. Reapply separate database grants, custom triggers or other host-level configuration. Point the staging installation at this database and the restored uploads directory. Restore the matching application key from escrow.
4. Verify a known payslip, document download, employee record and latest migration in staging. Compare hashes and totals with the snapshot source. Record recovery time, delete private plaintext staging files when finished and resume writes only after validation.
5. Before applying updates take a full snapshot. The automatic pre-update backup separately captures the encrypted SQL dump, a manifest and managed code files, without copying uploads. To recover only the SQL dump, pass `storage/backups/software-update-…/database.sql.enc` as the restore source. If a forward-only migration fails, take the site offline, check file rollback, restore matching data into a fresh database and rehearse the corrected migration on a clone.

The repeatable fixture test uses a local MariaDB service and a temporary pair of randomly named databases. Set `OPENHR_TEST_MYSQL_PORT` and `OPENHR_TEST_MYSQL_PASSWORD` for a disposable loopback test instance and run `php tests/backup-restore.php --disposable`. This also checks corrupted uploads and wrong-key rejection. It is independent of the installed application's credentials.
