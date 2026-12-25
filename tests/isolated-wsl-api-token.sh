#!/usr/bin/env bash
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)

if [[ "${HRMS_ISOLATED_STAGE:-}" != runtime ]]; then
    echo 'Run this test through the parent-owned WSL audit launcher.' >&2
    exit 2
fi

if [[ -n "$(ip -4 route show)$(ip -6 route show)" \
    || "$(ip -o link show | wc -l)" -ne 1 \
    || ",$(findmnt -n -o OPTIONS --target "$root/app/Controllers/ApiController.php")," != *,ro,* ]]; then
    echo 'Disposable runtime isolation is not in effect.' >&2
    exit 1
fi
mkdir -p "$root/storage"/{sessions,logs,uploads,cache,backups}
touch "$root/storage/installed.lock"

/opt/lampp/bin/php -r '
    $db = require $argv[1] . "/config/database.php";
    if ($db["host"] !== "127.0.0.1" || (string) $db["port"] !== "3306"
        || $db["database"] !== "hr_system_local" || $db["username"] !== "root"
        || $db["password"] !== "") {
        fwrite(STDERR, "Database config does not match the disposable sandbox.\n");
        exit(1);
    }
' "$root"

mkdir -p /tmp/mysql
if ! /opt/lampp/bin/mysql_install_db --no-defaults --basedir=/opt/lampp --datadir=/tmp/mysql --user=root > /tmp/mysql-init.log 2>&1; then
    sed -n '1,80p' /tmp/mysql-init.log >&2
    exit 1
fi
/opt/lampp/sbin/mysqld --no-defaults --user=root --basedir=/opt/lampp --datadir=/tmp/mysql \
    --socket=/tmp/mysql.sock --pid-file=/tmp/mysql.pid --port=3306 --bind-address=127.0.0.1 \
    --skip-grant-tables --innodb-buffer-pool-size=64M --log-error=/tmp/mysql-error.log &
db_pid=$!
cleanup() {
    local status=$?
    if (( status != 0 )); then
        grep -Ei 'error|fatal' /tmp/mysql-error.log | tail -n 20 >&2 || true
        if [[ -f /tmp/php-server.log ]]; then
            grep -E 'PHP (Warning|Notice|Fatal)|Fatal error|Uncaught' /tmp/php-server.log | tail -n 30 >&2 || true
        fi
        if [[ -f "$root/storage/logs/app.log" ]]; then
            tail -n 30 "$root/storage/logs/app.log" >&2
        fi
    fi
    if [[ -n "${server_pid:-}" ]]; then
        kill "$server_pid" 2>/dev/null || true
    fi
    kill "$db_pid" 2>/dev/null || true
}
trap cleanup EXIT

mysql=(/opt/lampp/bin/mysql --no-defaults --protocol=TCP -h127.0.0.1 -P3306 -uroot)
ready=false
for _ in {1..50}; do
    if "${mysql[@]}" -e 'SELECT 1' > /dev/null 2>&1; then
        ready=true
        break
    fi
    sleep 0.2
done
if [[ "$ready" != true ]]; then
    sed -n '1,100p' /tmp/mysql-error.log >&2
    exit 1
fi

"${mysql[@]}" -e 'CREATE DATABASE hr_system_local CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
"${mysql[@]}" hr_system_local < "$root/database/schema.sql" > /dev/null
for migration in "$root"/database/migrations/*.sql; do
    "${mysql[@]}" hr_system_local < "$migration" > /dev/null
done
"${mysql[@]}" hr_system_local < "$root/database/seeds.sql" > /dev/null

if [[ "${1:-}" == --full ]]; then
    "${mysql[@]}" hr_system_local < "$root/database/demo.sql" > /dev/null
    "${mysql[@]}" hr_system_local -e "
        INSERT INTO company_settings (company_name, company_email, country) VALUES ('OpenHR Test', 'test@openhr.test', 'United Kingdom');
        INSERT INTO users (name, email, password_hash, status, email_verified_at) VALUES
            ('Local Admin', 'admin@openhr.test', 'unusable-test-password', 'active', NOW()),
            ('Avery Brooks', 'avery.brooks@example.com', 'unusable-test-password', 'active', NOW()),
            ('Mina Patel', 'mina.patel@example.com', 'unusable-test-password', 'active', NOW()),
            ('Noah Chen', 'noah.chen@example.com', 'unusable-test-password', 'active', NOW());
        INSERT INTO user_roles (user_id, role_id)
        SELECT u.id, r.id FROM users u CROSS JOIN roles r WHERE
            (u.email = 'admin@openhr.test' AND r.slug = 'company_admin') OR
            (u.email = 'avery.brooks@example.com' AND r.slug = 'employee') OR
            (u.email = 'mina.patel@example.com' AND r.slug = 'payroll_officer') OR
            (u.email = 'noah.chen@example.com' AND r.slug = 'manager');
        UPDATE employees e INNER JOIN users u ON u.email = e.work_email SET e.user_id = u.id
        WHERE e.employee_number IN ('DEMO001', 'DEMO002', 'DEMO003');
        INSERT INTO employees (user_id, employee_number, legal_name, work_email, employment_status, joining_date, created_by)
        SELECT id, 'ADMIN001', name, email, 'active', CURDATE(), id FROM users WHERE email = 'admin@openhr.test';
        INSERT INTO employee_personal_details (employee_id) SELECT id FROM employees WHERE employee_number = 'ADMIN001';
        INSERT INTO employee_contact_details (employee_id) SELECT id FROM employees WHERE employee_number = 'ADMIN001';
        INSERT INTO employee_payroll_details (employee_id) SELECT id FROM employees WHERE employee_number = 'ADMIN001';
        INSERT INTO payroll_periods (name, start_date, end_date, pay_date, status)
        VALUES ('Isolated January', '2026-01-01', '2026-01-31', '2026-02-05', 'closed');
        SET @period_id = LAST_INSERT_ID();
        INSERT INTO payroll_runs (payroll_period_id, status, created_by)
        SELECT @period_id, 'approved', id FROM users WHERE email = 'admin@openhr.test';
        SET @run_id = LAST_INSERT_ID();
        INSERT INTO payslips (payroll_run_id, employee_id, gross_pay, total_deductions, net_pay, status, published_at)
        SELECT @run_id, id, 100, 10, 90, 'published', NOW() FROM employees WHERE employee_number = 'ADMIN001';
    "
fi

token=$(php -r 'echo "openhr_" . bin2hex(random_bytes(24));')
token_hash=$(printf '%s' "$token" | sha256sum | cut -d' ' -f1)
"${mysql[@]}" hr_system_local -e "
    INSERT INTO users (name, email, password_hash, status) VALUES ('Isolated API check', 'api-check@openhr.test', 'unusable-test-password', 'active');
    SET @creator_id = LAST_INSERT_ID();
    INSERT INTO user_roles (user_id, role_id) SELECT @creator_id, id FROM roles WHERE slug = 'company_admin';
    INSERT INTO api_tokens (name, token_prefix, token_hash, scopes, created_by, created_at)
    VALUES ('Isolated demotion check', 'openhr_0123456', '$token_hash', 'employees:read', @creator_id, NOW());
"

run_api() {
    local method=$1 expected=$2 status
    /opt/lampp/bin/php -d display_errors=0 -r '
        define("BASE_PATH", $argv[1]);
        require BASE_PATH . "/app/Core/Database.php";
        require BASE_PATH . "/app/Controllers/ApiController.php";
        $_SERVER["HTTP_AUTHORIZATION"] = "Bearer " . $argv[2];
        register_shutdown_function(static function (): void {
            fwrite(STDERR, "HTTP_STATUS=" . http_response_code() . "\n");
        });
        (new App\Controllers\ApiController())->{$argv[3]}();
    ' "$root" "$token" "$method" > /tmp/api-body.json 2> /tmp/api-status
    status=$(sed -n 's/^HTTP_STATUS=//p' /tmp/api-status | tail -n 1)
    if [[ "$status" != "$expected" ]]; then
        printf '%s: expected HTTP %s, got %s\n' "$method" "$expected" "$status" >&2
        sed -n '1,25p' /tmp/api-status >&2
        exit 1
    fi
}

run_api employees 200
"${mysql[@]}" hr_system_local -e "
    DELETE ur FROM user_roles ur INNER JOIN users u ON u.id = ur.user_id WHERE u.email = 'api-check@openhr.test';
    INSERT INTO user_roles (user_id, role_id)
    SELECT u.id, r.id FROM users u CROSS JOIN roles r WHERE u.email = 'api-check@openhr.test' AND r.slug = 'employee';
"
run_api employees 401
run_api attendance 401
run_api leave 401
"${mysql[@]}" hr_system_local -e "
    DELETE ur FROM user_roles ur INNER JOIN users u ON u.id = ur.user_id WHERE u.email = 'api-check@openhr.test';
    INSERT INTO user_roles (user_id, role_id)
    SELECT u.id, r.id FROM users u CROSS JOIN roles r WHERE u.email = 'api-check@openhr.test' AND r.slug = 'company_admin';
"
run_api employees 200
echo 'Isolated API token role check passed (200 before demotion, 401 on all API endpoints during demotion, 200 after restoration).'

if [[ "${1:-}" == --full ]]; then
    "${mysql[@]}" hr_system_local -e "UPDATE users SET status = 'inactive' WHERE email = 'api-check@openhr.test'"
    /opt/lampp/bin/php "$root/tests/smoke.php"
    /opt/lampp/bin/php "$root/tests/security-smoke.php"
    /opt/lampp/bin/php "$root/tests/public-url.php"
    (cd "$root" && /opt/lampp/bin/php tests/release-package.php)
    /opt/lampp/bin/php "$root/tests/database-integrity.php"
    /opt/lampp/bin/php "$root/tests/complete-feature-suite.php"
    /opt/lampp/bin/php "$root/tests/rtw.php"
    /opt/lampp/bin/php -d session.save_path="$root/storage/sessions" -S 127.0.0.1:8000 -t "$root" "$root/dev-router.php" > /tmp/php-server.log 2>&1 &
    server_pid=$!
    ready=false
    for _ in {1..50}; do
        if curl -fsS http://127.0.0.1:8000/login > /dev/null 2>&1; then
            ready=true
            break
        fi
        sleep 0.2
    done
    if [[ "$ready" != true ]]; then
        echo 'Isolated PHP server did not become ready.' >&2
        exit 1
    fi
    /opt/lampp/bin/php "$root/tests/screen-matrix.php" http://127.0.0.1:8000
    /opt/lampp/bin/php "$root/tests/feature-workflows-e2e.php" --mutate-test-data http://127.0.0.1:8000
    /opt/lampp/bin/php "$root/tests/workflow-e2e.php" --mutate-test-data http://127.0.0.1:8000
    /opt/lampp/bin/php "$root/tests/database-integrity.php"
fi
