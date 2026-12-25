#!/usr/bin/env bash
# Run on an authorised Ubuntu host in the deployed Compose project context.
set -Eeuo pipefail
umask 077
export LC_ALL=C TZ=UTC

fail() { printf '%s\n' "$1" >&2; exit 1; }
[[ $# == 2 ]] || fail "Usage: snapshot.sh OFFSITE_MOUNT AGE_PUBLIC_RECIPIENT_FILE"
for program in docker age gzip sha256sum flock mountpoint; do
    command -v "$program" >/dev/null || fail "Missing $program"
done
mount=$(realpath -e "$1")
if [[ ! -d $mount || ! -w $mount || $mount == / ]] || ! mountpoint -q "$mount"; then
    fail "A dedicated, writable off-host mount is required"
fi
recipient=$(<"$2")
[[ $recipient =~ ^age1[a-z0-9]{58}$ ]] || fail "Expected one native age public recipient"
app=$(docker compose ps -q --status running app)
[[ $app =~ ^[0-9a-f]{12,64}$ ]] || fail "Expected exactly one running app container"
image=$(docker inspect -f '{{.Image}}' "$app")
[[ $image =~ ^sha256:[0-9a-f]{64}$ ]] || fail "Cannot determine application image"
mounts=$(docker inspect -f '{{range .Mounts}}{{println .Destination}}{{end}}' "$app")
for dir in config storage; do
    grep -Fxq "/var/www/html/$dir" <<<"$mounts" || fail "Missing $dir mount"
done
docker compose exec -T app sh -ec '
    test "${OPENHR_PRIVATE_STORAGE:-/var/www/html/storage/uploads}" = /var/www/html/storage/uploads
' || fail "External upload mounts require a matching backup plan"

work=$(mktemp -d)
restart=0
cleanup() {
    local result=$?
    trap - EXIT
    if ((restart)); then
        docker compose start app >&2 || result=1
    fi
    rm -f -- "$work"/{database.sql.gz.age,state.tar.gz.age,inventory.age,SHA256SUMS}
    rmdir -- "$work"
    exit "$result"
}
trap cleanup EXIT
trap 'exit 1' INT TERM HUP
exec 9>"${XDG_RUNTIME_DIR:-$HOME}/.openhr-$app.lock"
flock -n 9 || fail "A backup is already running"
stamp=$(date -u +%Y%m%dT%H%M%SZ)
backup="openhr-$stamp-${app:0:12}"
encrypt() { age -r "$recipient" >"$work/$1.age"; }

# Pause deployments, scheduled jobs and independent writers for this window.
restart=1
docker compose stop -t 90 app >&2
[[ $(docker inspect -f '{{.State.Status}}' "$app") == exited ]] || fail "App still running"
docker compose exec -T db sh -ec '
    export MYSQL_PWD="$MARIADB_PASSWORD"
    exec mariadb-dump --user="$MARIADB_USER" --single-transaction --quick --skip-lock-tables \
        --hex-blob --no-tablespaces --default-character-set=utf8mb4 -- "$MARIADB_DATABASE"
' | gzip -c | encrypt database.sql.gz

# Use the exact stopped image and its read-only mounts. No runtime secrets or network.
docker run --rm --pull=never --network none --read-only --cap-drop ALL --security-opt no-new-privileges \
    --volumes-from "$app:ro" --entrypoint /bin/sh "$image" -ec '
        cd /var/www/html
        test -s config/database.php && test -s config/app.key.php || exit 1
        test -f storage/installed.lock && test -d storage/uploads || exit 1
        set -- config/database.php config/app.key.php storage/installed.lock storage/uploads
        # Recovery only permits plain files and directories.
        invalid=$(find "$@" ! -type d ! -type f -print -quit)
        test -z "$invalid" || exit 1
        exec tar --hard-dereference -czf - "$@"
    ' | encrypt state.tar.gz
{
    printf 'format=openhr-oci-1\nutc=%s\napp_image=%s\n' "$stamp" "$image"
    docker compose exec -T db sh -ec '
        export MYSQL_PWD="$MARIADB_PASSWORD"
        exec mariadb --user="$MARIADB_USER" --batch --skip-column-names \
            -e "SELECT VERSION(); SELECT migration FROM migrations ORDER BY migration" "$MARIADB_DATABASE"
    '
    (cd "$work" && sha256sum database.sql.gz.age state.tar.gz.age)
} | encrypt inventory
docker compose start app >&2
restart=0

# Only ciphertext leaves the machine. An incomplete copy has no completion marker.
(cd "$work" && sha256sum database.sql.gz.age state.tar.gz.age inventory.age > SHA256SUMS)
(
    cd "$mount"
    mountpoint -q . || fail "Backup mount disappeared"
    mkdir -- "$backup"
    cd "$backup"
    cp -- "$work"/*.age "$work/SHA256SUMS" .
    cmp -s "$work/SHA256SUMS" SHA256SUMS
    sha256sum --check --strict "$work/SHA256SUMS" >&2
    touch COMPLETE
)
printf 'Snapshot verified %s\n' "$backup"
