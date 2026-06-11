# Release Guide

HR System uses stable semantic versions and GitHub Releases. Production installations only consume published release assets; commits pushed to `main` are not offered as updates.

## Prepare a Release

1. Update `version` in `config/app.php`.
2. Move completed entries from `Unreleased` into a versioned section in `CHANGELOG.md`.
3. Run the full test suite and secret scan.
4. Merge the release-ready changes into `main`.

Versions must use `MAJOR.MINOR.PATCH`, for example `1.2.0`. Prerelease tags are intentionally not consumed by the in-application updater.

## Publish

Use either method:

- GitHub Actions: open **Actions > Publish Release > Run workflow**, enter the version without `v`, and run it from `main`.
- Git tag: create and push `vX.Y.Z`; the same workflow runs automatically.

The workflow verifies that the tag/input matches `config/app.php`, runs syntax and project checks, builds the package, creates its SHA-256 checksum, and publishes a GitHub Release with generated notes.

Published assets:

```text
hr-system-vX.Y.Z.tar.gz
hr-system-vX.Y.Z.tar.gz.sha256
```

Do not manually rename these assets. The application updater requires the exact names.

## Package Contents

The package builder includes deployable application code, installer files, migrations, public assets, and protected empty storage directories. It excludes:

- `config/database.php`
- `config/app.key.php`
- `.env*`
- uploads, logs, caches, backups, and installer lock files
- `.git`, `.github`, tests, local analysis output, and editor files

## Recovery

If publishing fails before the GitHub Release is created, fix the issue and rerun the workflow. If an incorrect release is published, delete it before any installation consumes it, correct the version/package, and publish a new patch version. Never replace assets on an existing version after users may have downloaded them.
