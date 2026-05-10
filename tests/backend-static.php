<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$files = [
    'database' => file_get_contents($root . '/app/Core/Database.php'),
    'router' => file_get_contents($root . '/app/Core/Router.php'),
    'auth' => file_get_contents($root . '/app/Core/Auth.php'),
    'documentPolicy' => file_get_contents($root . '/app/Policies/DocumentPolicy.php'),
    'employeePolicy' => file_get_contents($root . '/app/Policies/EmployeePolicy.php'),
    'documentService' => file_get_contents($root . '/app/Services/DocumentService.php'),
    'documentController' => file_get_contents($root . '/app/Controllers/DocumentController.php'),
    'employeeController' => file_get_contents($root . '/app/Controllers/EmployeeController.php'),
    'attendanceController' => file_get_contents($root . '/app/Controllers/AttendanceController.php'),
    'attendanceService' => file_get_contents($root . '/app/Services/AttendanceService.php'),
    'expenseController' => file_get_contents($root . '/app/Controllers/ExpenseController.php'),
    'schema' => file_get_contents($root . '/database/schema.sql'),
];

$checks = [
    'nested transactions use savepoints' => str_contains($files['database'], 'SAVEPOINT')
        && str_contains($files['database'], 'transactionDepth'),
    'post routes enforce csrf centrally' => str_contains($files['router'], "Request::method() === 'POST'")
        && str_contains($files['router'], 'Csrf::requireValid()'),
    'login attempts are pruned' => str_contains($files['auth'], 'pruneAttempts')
        && str_contains($files['auth'], 'INTERVAL 1 DAY'),
    'documents use visibility policy' => str_contains($files['documentPolicy'], 'visibilityFilterSql')
        && str_contains($files['documentPolicy'], 'canView(array $document)')
        && str_contains($files['documentService'], 'DocumentPolicy::normalizeVisibility')
        && str_contains($files['documentController'], 'DocumentPolicy::canView'),
    'employee profile redacts sensitive sections' => str_contains($files['employeePolicy'], 'canViewSensitivePersonal')
        && str_contains($files['employeePolicy'], 'canViewPayrollDetails')
        && str_contains($files['employeePolicy'], 'view_activity_logs')
        && str_contains($files['employeeController'], 'EmployeePolicy::canAccess'),
    'clock in locks employee row' => str_contains($files['attendanceController'], 'FOR UPDATE')
        && str_contains($files['attendanceController'], 'open_clock_in'),
    'expense submission is transactional' => str_contains($files['expenseController'], 'Database::transaction(function () use')
        && str_contains($files['expenseController'], '@unlink(base_path($receiptPath))'),
    'backend indexes exist' => str_contains($files['schema'], 'idx_attendance_open')
        && str_contains($files['schema'], 'idx_employee_documents_visibility')
        && str_contains($files['schema'], 'idx_login_attempts_prune'),
    'attendance open session is schema constrained' => str_contains($files['schema'], 'open_session_key')
        && str_contains($files['schema'], 'uq_attendance_one_open_session')
        && str_contains($files['attendanceService'], 'missing_checkout = 0'),
    'attendance correction preserves open-session constraint' => str_contains($files['attendanceController'], 'missing_checkout = ?')
        && str_contains($files['attendanceController'], 'id <> ?')
        && str_contains($files['attendanceController'], "getMessage() === 'open_clock_in'")
        && str_contains($files['attendanceController'], "getCode() === '23000'"),
];

foreach ($checks as $name => $passed) {
    if (!$passed) {
        fwrite(STDERR, "Backend static check failed: {$name}\n");
        exit(1);
    }
}

echo "Backend static checks passed.\n";
