#!/usr/bin/env bash
# Simulate the Compose transport and remote mount, using real MariaDB, age and tar.
set -Eeuo pipefail
umask 077
[[ ${1-} == --disposable ]] || { echo "Pass --disposable"; exit 2; }
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
export OPS_FIXTURE="$tmp" XDG_RUNTIME_DIR="$tmp"
cleanup() {
    if [[ -n ${pid-} ]]; then
        kill "$pid" 2>/dev/null || :
        wait "$pid" || :
    fi
    rm -rf -- "${tmp:?}"
}
trap cleanup EXIT
base=${MARIADB_BASE:-/usr}
export PATH="$tmp/bin:$base/bin:$base/sbin:$PATH"
mkdir -p "$tmp"/{bin,offsite,config,storage/uploads}
cd "$tmp"
for pair in mariadb:mysql mariadb-dump:mysqldump mariadb-install-db:mysql_install_db mariadbd:mysqld; do
    if ! command -v "${pair%:*}" >/dev/null; then
        ln -s "$(command -v "${pair#*:}")" "$tmp/bin/${pair%:*}"
    fi
done
mariadb-install-db --no-defaults --basedir="$base" --datadir="$tmp/data" \
    --auth-root-authentication-method=normal >"$tmp/install.log"
mariadbd --no-defaults --basedir="$base" --datadir="$tmp/data" --skip-networking \
    --socket="$tmp/db.sock" --pid-file="$tmp/db.pid" --log-error="$tmp/db.log" &
pid=$!
db() { mariadb --no-defaults -uroot --socket="$tmp/db.sock" --batch --skip-column-names "$@"; }
for ((i=0; i<100; i++)); do
    if db -e 'SELECT 1' >/dev/null 2>&1; then break; fi
    sleep 0.2
done
db -e "CREATE DATABASE original; CREATE DATABASE restored;
    CREATE USER 'fixture'@'localhost' IDENTIFIED BY 'only-for-isolated-test';
    GRANT ALL ON original.* TO 'fixture'@'localhost';
    USE original; CREATE TABLE migrations (migration VARCHAR(255));
    INSERT INTO migrations VALUES ('test_migration');
    CREATE TABLE payslips (gross DECIMAL(12,2), attachment VARBINARY(8));
    INSERT INTO payslips VALUES (1234.56, 0x0001ff);"
printf 'test db settings' >config/database.php
printf 'test app key' >config/app.key.php
printf 'private document' >storage/uploads/test.txt
touch storage/installed.lock
age-keygen -o key 2>/dev/null
age-keygen -y key >recipient
age-keygen -o wrong-key 2>/dev/null
echo running >status
cat >bin/mountpoint <<'SH'
#!/usr/bin/env bash
[[ $(realpath "$2") == "$OPS_FIXTURE/offsite" ]]
SH
cat >bin/docker <<'SH'
#!/usr/bin/env bash
set -eu
cd "$OPS_FIXTURE"
case "$*" in
    'compose ps '*) printf '%064d\n' 1 ;;
    'inspect -f {{.Image}}'*) printf 'sha256:%064d\n' 2 ;;
    'inspect -f {{range'*) printf '/var/www/html/config\n/var/www/html/storage\n' ;;
    'inspect -f {{.State.Status}}'*) cat status ;;
    'compose stop '*) echo exited >status ;;
    'compose start app') echo running >status ;;
    'compose exec -T app '*) shift 4; exec "$@" ;;
    'compose exec -T db '*)
        [[ $(cat status) == exited ]]
        shift 4
        export MARIADB_DATABASE=original MARIADB_USER=fixture MARIADB_PASSWORD=only-for-isolated-test
        command=${!#}
        command=${command//--user=/--no-defaults --socket=$OPS_FIXTURE\/db.sock --user=}
        exec sh -ec "$command" ;;
    'run '*)
        [[ $(cat status) == exited && $* == *':ro '* && $* == *'--network none'* ]]
        [[ -z ${FAIL_TAR:-} ]] || exit 42
        command=${!#}
        exec sh -ec "${command//\/var\/www\/html/$OPS_FIXTURE}" ;;
    *) exit 90 ;;
esac
SH
chmod +x bin/*
snapshot() { bash "$root/deploy/ops/snapshot.sh" "$@"; }
restore() { bash "$root/deploy/ops/restore.sh" "$@"; }
if snapshot "$tmp" recipient; then exit 1; fi
if FAIL_TAR=1 snapshot offsite recipient; then exit 1; fi
[[ $(cat status) == running ]]
snapshot offsite recipient
[[ $(cat status) == running ]]
backup=$(echo offsite/openhr-*)
if grep -aEq 'test db settings|test app key|private document|1234.56' "$backup"/*; then exit 1; fi
restore "$backup" key recovery
[[ -f recovery/RESTORED ]]
cmp storage/uploads/test.txt recovery/storage/uploads/test.txt
cmp config/app.key.php recovery/config/app.key.php
cmp config/database.php recovery/config/database.php
db restored <recovery/database.sql
[[ $(db restored -e 'SELECT gross,HEX(attachment) FROM payslips') == $'1234.56\t0001FF' ]]
if restore "$backup" key recovery; then exit 1; fi
if restore "$backup" wrong-key invalid; then exit 1; fi
printf 'tamper' >>"$backup/state.tar.gz.age"
if restore "$backup" key invalid; then exit 1; fi
(cd "$backup" && sha256sum database.sql.gz.age state.tar.gz.age inventory.age >SHA256SUMS)
if restore "$backup" key invalid; then exit 1; fi
[[ ! -d invalid ]]
echo 'Native backup drill passed with real SQL restore, encryption, tamper and failure checks.'
