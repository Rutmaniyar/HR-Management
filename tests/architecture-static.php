<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$files = [
    'view' => file_get_contents($root . '/app/Core/View.php'),
    'layout' => file_get_contents($root . '/app/Views/layout.php'),
    'viewComposer' => file_get_contents($root . '/app/Core/ViewComposer.php'),
    'documentController' => file_get_contents($root . '/app/Controllers/DocumentController.php'),
    'documentService' => file_get_contents($root . '/app/Services/DocumentService.php'),
    'employeeController' => file_get_contents($root . '/app/Controllers/EmployeeController.php'),
    'payrollController' => file_get_contents($root . '/app/Controllers/PayrollController.php'),
    'payrollService' => file_get_contents($root . '/app/Services/PayrollService.php'),
    'performanceController' => file_get_contents($root . '/app/Controllers/PerformanceController.php'),
    'performanceService' => file_get_contents($root . '/app/Services/PerformanceService.php'),
    'documentPolicy' => file_get_contents($root . '/app/Policies/DocumentPolicy.php'),
    'employeePolicy' => file_get_contents($root . '/app/Policies/EmployeePolicy.php'),
    'migrationRunner' => file_get_contents($root . '/app/Services/MigrationRunner.php'),
    'installer' => file_get_contents($root . '/install/index.php'),
    'architectureDocs' => file_get_contents($root . '/docs/ARCHITECTURE.md'),
    'designationMigration' => file_get_contents($root . '/database/migrations/2026_06_12_000002_general_designations.sql'),
];

$checks = [
    'view composer owns layout data' => str_contains($files['view'], 'ViewComposer::layoutData()')
        && str_contains($files['viewComposer'], 'themeSettings')
        && !str_contains($files['layout'], 'Database::fetchAll'),
    'document policy owns document authorization' => str_contains($files['documentPolicy'], 'allowedUploadVisibilities')
        && str_contains($files['documentPolicy'], 'visibilityFilterSql')
        && str_contains($files['documentController'], 'DocumentPolicy::')
        && str_contains($files['documentService'], 'DocumentPolicy::normalizeVisibility'),
    'employee policy owns employee visibility decisions' => str_contains($files['employeePolicy'], 'canAccess')
        && str_contains($files['employeePolicy'], 'canViewPayrollDetails')
        && str_contains($files['employeeController'], 'EmployeePolicy::canAccess'),
    'installer runs migrations' => str_contains($files['migrationRunner'], 'final class MigrationRunner')
        && str_contains($files['installer'], 'MigrationRunner::run')
        && is_file($root . '/database/migrations/2026_05_02_000001_architecture_baseline.sql'),
    'sensitive workflow writes are service-audited' => str_contains($files['payrollController'], 'PayrollService::createPeriod')
        && str_contains($files['payrollService'], 'payroll_period_created')
        && str_contains($files['performanceController'], 'PerformanceService::createCycle')
        && str_contains($files['performanceService'], 'appraisal_cycle_created'),
    'architecture docs mention policies and migrations' => str_contains($files['architectureDocs'], 'Policy classes')
        && str_contains($files['architectureDocs'], 'MigrationRunner'),
    'general designations upgrade existing installations without assigning admin roles' => str_contains($files['designationMigration'], 'INSERT IGNORE INTO designations')
        && !str_contains($files['designationMigration'], 'UPDATE employees')
        && !str_contains($files['installer'], 'name="designation_id"'),
];

foreach ($checks as $name => $passed) {
    if (!$passed) {
        fwrite(STDERR, "Architecture static check failed: {$name}\n");
        exit(1);
    }
}

echo "Architecture static checks passed.\n";
