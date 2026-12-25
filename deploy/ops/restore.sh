#!/usr/bin/env bash
# Extract into a new protected directory only. No database connection or service changes.
set -Eeuo pipefail
umask 077
export LC_ALL=C TZ=UTC

fail() { printf '%s\n' "$1" >&2; exit 1; }
[[ $# == 3 ]] || fail "Usage: restore.sh SNAPSHOT_DIR AGE_IDENTITY_FILE NEW_PRIVATE_DIRECTORY"
identity=$(realpath -e "$2")
target=$(realpath -m "$3")
cd "$1"
for file in COMPLETE inventory.age database.sql.gz.age state.tar.gz.age SHA256SUMS; do
    [[ -f $file && ! -L $file ]] || fail "Missing or invalid snapshot component"
done
sha256sum database.sql.gz.age state.tar.gz.age inventory.age | cmp -s - SHA256SUMS ||
    fail "Snapshot checksum mismatch"
decrypt() { age -d -i "$identity" "$1"; }
inventory=$(decrypt inventory.age)
[[ $inventory == format=openhr-oci-1$'\n'* ]] || fail "Unsupported snapshot format"
sha256sum database.sql.gz.age state.tar.gz.age | cmp -s - <(tail -n 2 <<<"$inventory") ||
    fail "Payload does not match encrypted inventory"

mkdir -m 700 -- "$target"
trap 'echo "Restore incomplete. Keep this directory isolated." >&2' ERR
printf '%s\n' "$inventory" >"$target/inventory.txt"
decrypt database.sql.gz.age | gzip -dc >"$target/database.sql"
test -s "$target/database.sql"
decrypt state.tar.gz.age | gzip -dc | python3 -c '
import pathlib, sys, tarfile
root = pathlib.Path(sys.argv[1])
required = {"config/database.php", "config/app.key.php", "storage/installed.lock"}
uploads = pathlib.PurePosixPath("storage/uploads")
with tarfile.open(fileobj=sys.stdin.buffer, mode="r|") as archive:
    for entry in archive:
        path = pathlib.PurePosixPath(entry.name)
        if entry.name in required and entry.isfile():
            required.remove(entry.name)
        elif not (path.is_relative_to(uploads) and ".." not in path.parts
                  and (entry.isfile() or entry.isdir())):
            raise ValueError("Invalid archive entry")
        archive.extract(entry, root, filter="data")
if required or not (root / uploads).is_dir():
    raise ValueError("Required application state missing")
# Read past tar padding so gzip and age can verify the complete stream.
while sys.stdin.buffer.read(65536):
    pass
' "$target"
touch "$target/RESTORED"
echo "Snapshot extracted. Review inventory and import the SQL into a fresh isolated database."
