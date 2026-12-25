<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$requiredFiles = [
    'app/bootstrap.php',
    'routes/web.php',
    'install/index.php',
    'database/schema.sql',
    'database/seeds.sql',
    'database/demo.sql',
    'database/migrations/2026_05_02_000001_architecture_baseline.sql',
    'database/migrations/2026_05_02_000002_attendance_open_session_constraint.sql',
    'database/migrations/2026_06_12_000002_general_designations.sql',
    'database/migrations/2026_09_25_000001_hr_expenses_access.sql',
    'database/migrations/2026_09_26_000001_feature_control.sql',
    'database/migrations/2026_09_26_000002_complete_feature_suite.sql',
    'database/migrations/2026_09_26_000003_activity_log_display.sql',
    'database/migrations/2026_09_26_000004_leave_automation_projects.sql',
    'database/migrations/2026_09_27_000003_revoke_sessions_on_reset.sql',
    'public/manifest.json',
    'public/service-worker.js',
    'public/assets/vendor/bootstrap/bootstrap.min.css',
    'public/assets/vendor/bootstrap/bootstrap.bundle.min.js',
    'public/assets/vendor/bootstrap-icons/bootstrap-icons.min.css',
    'public/assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff2',
    'public/assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff',
    'cron/document_expiry.php',
    'app/Policies/DocumentPolicy.php',
    'app/Policies/EmployeePolicy.php',
    'app/Services/MigrationRunner.php',
    'app/Services/DatabaseBackupService.php',
    'app/Services/SoftwareUpdater.php',
    'app/Services/PerformanceService.php',
    'scripts/build-release.php',
    '.github/workflows/release.yml',
    '.github/release.yml',
    'docs/RELEASING.md',
    'CHANGELOG.md',
];

foreach ($requiredFiles as $file) {
    if (!is_file($root . '/' . $file)) {
        fwrite(STDERR, "Missing required file: {$file}\n");
        exit(1);
    }
}

$schema = file_get_contents($root . '/database/schema.sql');
$tables = [
    'users', 'roles', 'permissions', 'employees', 'employee_documents',
    'attendance_records', 'leave_requests', 'expense_claims',
    'performance_goals', 'payroll_runs', 'payslips', 'activity_logs',
    'company_settings', 'system_settings'
];

foreach ($tables as $table) {
    if (!str_contains($schema, 'CREATE TABLE IF NOT EXISTS ' . $table)) {
        fwrite(STDERR, "Schema missing table: {$table}\n");
        exit(1);
    }
}

if (!str_contains($schema, "CONSTRAINT_NAME = 'fk_departments_manager'")) {
    fwrite(STDERR, "Schema foreign key setup is not retry-safe.\n");
    exit(1);
}

$seeds = file_get_contents($root . '/database/seeds.sql');
$expensePermissionMigration = file_get_contents($root . '/database/migrations/2026_09_25_000001_hr_expenses_access.sql');
$designationMigration = file_get_contents($root . '/database/migrations/2026_06_12_000002_general_designations.sql');
$employeeIndex = file_get_contents($root . '/app/Views/employees/index.php');
$employeeShow = file_get_contents($root . '/app/Views/employees/show.php');
$employeeController = file_get_contents($root . '/app/Controllers/EmployeeController.php');
foreach (['Managing Director', 'General Manager', 'Operations Manager', 'Department Manager', 'Team Leader', 'Administrator', 'Senior Employee', 'Employee', 'Assistant', 'Intern'] as $designation) {
    if (!str_contains($seeds, "('" . $designation . "'") || !str_contains($designationMigration, "('" . $designation . "'")) {
        fwrite(STDERR, "Missing general designation: {$designation}\n");
        exit(1);
    }
}
if (!str_contains($employeeIndex, 'name="designation_id"')
    || !str_contains($employeeShow, 'name="designation_id"')
    || !str_contains($employeeController, 'SELECT * FROM designations WHERE status = "active" ORDER BY name')) {
    fwrite(STDERR, "Employee designation dropdown support is incomplete.\n");
    exit(1);
}
if (!str_contains($employeeController, "unset(\$data['_csrf'], \$data['password'], \$data['share_code'])")
    || !str_contains($employeeController, "\$_SESSION['_errors'] = \$errors")
    || !str_contains($employeeIndex, 'data-focus-on-load')) {
    fwrite(STDERR, "Employee creation must preserve safe input and expose recoverable validation errors.\n");
    exit(1);
}
if (!preg_match("/hr_manager'[\\s\\S]*request_expenses/", $seeds)
    || !str_contains($expensePermissionMigration, "p.slug = 'request_expenses'")) {
    fwrite(STDERR, "HR managers must receive expenses screen access on fresh and existing installs.\n");
    exit(1);
}

$manifest = json_decode(file_get_contents($root . '/public/manifest.json'), true);
if (!is_array($manifest) || empty($manifest['name']) || empty($manifest['icons'])
    || ($manifest['start_url'] ?? null) !== '../dashboard'
    || ($manifest['scope'] ?? null) !== '../'
    || ($manifest['icons'][0]['src'] ?? null) !== 'assets/icon.svg') {
    fwrite(STDERR, "Manifest is invalid.\n");
    exit(1);
}

$appJs = file_get_contents($root . '/public/assets/js/app.js');
$serviceWorker = file_get_contents($root . '/public/service-worker.js');
$layout = file_get_contents($root . '/app/Views/layout.php');
if (!str_contains($appJs, "form.dataset.submitting === '1'")
    || !str_contains($appJs, "submitter.getAttribute('data-confirm')")) {
    fwrite(STDERR, "POST forms must prevent duplicate submissions and support consequence confirmations.\n");
    exit(1);
}
if (str_contains($serviceWorker, "'/dashboard'")
    || !str_contains($serviceWorker, '!SHELL.includes(url.pathname)')
    || !str_contains($serviceWorker, "new URL('public/assets/', self.location.href).pathname")) {
    fwrite(STDERR, "Service worker must never cache authenticated HTML.\n");
    exit(1);
}
if (str_contains($layout, 'cdn.jsdelivr.net')
    || !str_contains($layout, "asset('vendor/bootstrap/bootstrap.min.css')")
    || !str_contains($layout, "url('service-worker.js')")
    || !str_contains($appJs, 'navigator.serviceWorker.register(serviceWorkerUrl)')
    || !str_contains($serviceWorker, 'vendor/bootstrap-icons/fonts/bootstrap-icons.woff2')
    || !str_contains($serviceWorker, 'cache.match(url.pathname)')
    || !str_contains($serviceWorker, 'key.startsWith(CACHE_PREFIX)')
    || !str_contains($serviceWorker, '/^hr-system-shell-v[1-5]$/')) {
    fwrite(STDERR, "Runtime UI dependencies must be self-hosted and available offline.\n");
    exit(1);
}

require_once $root . '/app/Core/Validator.php';
if (!\App\Core\Validator::date('2026-02-28')
    || \App\Core\Validator::date('2026-02-30')
    || !\App\Core\Validator::dateTime('2026-09-25T09:30')
    || \App\Core\Validator::dateTime('2026-09-25T25:00')
    || \App\Core\Validator::optionalId(null) !== null
    || \App\Core\Validator::optionalId('12') !== 12
    || \App\Core\Validator::optionalId('invalid') !== false) {
    fwrite(STDERR, "Strict date validation failed.\n");
    exit(1);
}

echo "Smoke checks passed.\n";
