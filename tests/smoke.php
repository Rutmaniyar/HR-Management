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
    'database/migrations/2026_06_12_000001_default_designations.sql',
    'public/manifest.json',
    'public/service-worker.js',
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
$designationMigration = file_get_contents($root . '/database/migrations/2026_06_12_000001_default_designations.sql');
$installer = file_get_contents($root . '/install/index.php');
foreach (['HR Manager', 'HR Officer', 'Managing Director', 'Operations Manager', 'Finance Manager', 'Payroll Officer', 'Department Manager', 'Team Leader', 'Employee', 'Intern'] as $designation) {
    if (!str_contains($seeds, "('" . $designation . "'") || !str_contains($designationMigration, "('" . $designation . "'")) {
        fwrite(STDERR, "Missing starter designation: {$designation}\n");
        exit(1);
    }
}
if (!str_contains($installer, 'name="designation_id"')
    || !str_contains($installer, "name = \"HR Manager\"")
    || !str_contains($installer, 'designation_id, employment_status')) {
    fwrite(STDERR, "Installer does not assign the selected admin designation.\n");
    exit(1);
}

$manifest = json_decode(file_get_contents($root . '/public/manifest.json'), true);
if (!is_array($manifest) || empty($manifest['name']) || empty($manifest['icons'])) {
    fwrite(STDERR, "Manifest is invalid.\n");
    exit(1);
}

echo "Smoke checks passed.\n";
