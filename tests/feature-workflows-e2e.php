<?php

declare(strict_types=1);

if (($argv[1] ?? '') !== '--mutate-test-data') {
    fwrite(STDERR, "This test exercises feature workflows. Re-run with --mutate-test-data against a disposable database.\n");
    exit(2);
}

$root = dirname(__DIR__);
$baseUrl = rtrim((string) ($argv[2] ?? 'http://127.0.0.1:8000'), '/');
$userAgent = 'OpenHR-Feature-E2E/1.0';
$db = require $root . '/config/database.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $db['host'], $db['port'] ?? '3306', $db['database'], $db['charset'] ?? 'utf8mb4'),
    $db['username'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$checks = 0;
$failures = [];
$sessions = [];
$files = [];
$cleanup = [];
$suffix = date('YmdHis') . bin2hex(random_bytes(3));
$activityBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id),0) FROM activity_logs')->fetchColumn();
$featureSnapshot = $pdo->query('SELECT feature_key, enabled FROM feature_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
require $root . '/app/Support/FeatureRegistry.php';
require_once $root . '/app/Services/PrivateStorage.php';
$featureDefaults = array_map(static fn (array $feature): bool => $feature['default'], App\Support\FeatureRegistry::definitions());

$expect = static function (bool $condition, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$condition) {
        $failures[] = $message;
    }
};
$value = static function (string $sql, array $params = []) use ($pdo): mixed {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
};
$row = static function (string $sql, array $params = []) use ($pdo): ?array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch();
    return $result === false ? null : $result;
};
$execute = static function (string $sql, array $params = []) use ($pdo): void {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
};

$sessionDir = $root . '/storage/sessions';
if (!is_dir($sessionDir) && !mkdir($sessionDir, 0775, true) && !is_dir($sessionDir)) {
    throw new RuntimeException('Unable to create the local test session directory.');
}
session_save_path($sessionDir);
session_name('hr_system_session');
ini_set('session.use_strict_mode', '0');

$makeSession = static function (int $userId) use ($userAgent, $value, &$sessions): array {
    $sessionId = 'features' . bin2hex(random_bytes(12));
    $csrf = bin2hex(random_bytes(32));
    session_id($sessionId);
    session_start();
    $_SESSION = ['user_id' => $userId, 'auth_version' => (int) $value('SELECT auth_version FROM users WHERE id = ?', [$userId]), '_csrf' => $csrf, '_fingerprint' => hash('sha256', $userAgent), '_last_activity' => time(), '_created' => time()];
    session_write_close();
    $sessions[] = $sessionId;
    return [$sessionId, $csrf];
};

$request = static function (string $method, string $path, ?string $sessionId = null, array $data = [], bool $multipart = false, array $extraHeaders = []) use ($baseUrl, $userAgent): array {
    $curl = curl_init($baseUrl . $path);
    $headers = array_merge(['Accept: text/html, application/json;q=0.9, */*;q=0.8'], $extraHeaders);
    if ($sessionId !== null) {
        $headers[] = 'Cookie: hr_system_session=' . $sessionId;
    }
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => $userAgent, CURLOPT_TIMEOUT => 20]);
    if ($method === 'POST') {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $multipart ? $data : http_build_query($data));
    }
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $type = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    $error = curl_error($curl);
    return [$status, is_string($body) ? $body : '', $type, $error];
};

register_shutdown_function(static function () use (&$cleanup, &$sessions, &$files, $sessionDir, $root, $pdo, $featureSnapshot, $activityBaseline): void {
    foreach (array_reverse($cleanup) as [$sql, $params]) {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
        } catch (Throwable) {
        }
    }
    try {
        $delete = $pdo->prepare('DELETE FROM feature_settings WHERE feature_key = ?');
        foreach ($pdo->query('SELECT feature_key FROM feature_settings') as $feature) {
            if (!array_key_exists($feature['feature_key'], $featureSnapshot)) {
                $delete->execute([$feature['feature_key']]);
            }
        }
        $stmt = $pdo->prepare('UPDATE feature_settings SET enabled = ? WHERE feature_key = ?');
        foreach ($featureSnapshot as $key => $enabled) {
            $stmt->execute([(int) $enabled, $key]);
        }
        $pdo->prepare('DELETE FROM activity_logs WHERE id > ?')->execute([$activityBaseline]);
    } catch (Throwable) {
    }
    foreach ($files as $relative) {
        $path = \App\Services\PrivateStorage::path($root, $relative);
        if (is_file($path)) {
            @unlink($path);
        }
    }
    foreach ($sessions as $sessionId) {
        $path = $sessionDir . '/sess_' . $sessionId;
        if (is_file($path)) {
            @unlink($path);
        }
    }
});

$admin = $row('SELECT u.id, e.id employee_id FROM users u INNER JOIN employees e ON e.user_id = u.id WHERE u.email = "admin@openhr.test"');
$colleague = $row('SELECT u.id, e.id employee_id FROM users u INNER JOIN employees e ON e.user_id = u.id WHERE e.id <> ? ORDER BY e.id LIMIT 1', [(int) ($admin['employee_id'] ?? 0)]);
$expect($admin !== null && $colleague !== null, 'Admin and colleague test accounts are required.');
if (!$admin || !$colleague) {
    exit(1);
}
[$adminSession, $adminCsrf] = $makeSession((int) $admin['id']);
[$colleagueSession, $colleagueCsrf] = $makeSession((int) $colleague['id']);
$adminEmployee = (int) $admin['employee_id'];
$colleagueEmployee = (int) $colleague['employee_id'];

// A company day different from the database server's day must date clock-ins consistently.
$companyTimezone = (int) gmdate('G') < 11 ? 'Pacific/Pago_Pago' : 'Pacific/Kiritimati';
$previousTimezone = (string) $value('SELECT timezone FROM company_settings ORDER BY id LIMIT 1');
$clockInBaseline = (int) $value('SELECT COALESCE(MAX(id), 0) FROM attendance_records');
$execute('UPDATE company_settings SET timezone = ?', [$companyTimezone]);
try {
    [$status] = $request('POST', '/attendance/clock-in', $colleagueSession, ['_csrf' => $colleagueCsrf, 'latitude'=>'51.5', 'longitude'=>'-0.12', 'location_accuracy'=>'15']);
    $timezoneClockInId = (int) $value('SELECT COALESCE(MAX(id), 0) FROM attendance_records WHERE employee_id = ?', [$colleagueEmployee]);
    $expectedCompanyDay = (new DateTimeImmutable('now', new DateTimeZone($companyTimezone)))->format('Y-m-d');
    $expect($status === 302 && $timezoneClockInId > $clockInBaseline
        && (string) $value('SELECT attendance_date FROM attendance_records WHERE id = ?', [$timezoneClockInId]) === $expectedCompanyDay, 'Clock-in used the database server date instead of the company date.');
    if ($timezoneClockInId > $clockInBaseline) {
        $cleanup[] = ['DELETE FROM attendance_records WHERE id = ?', [$timezoneClockInId]];
        [$status] = $request('POST', '/attendance/clock-out', $colleagueSession, ['_csrf' => $colleagueCsrf]);
        $expect($status === 302 && $value('SELECT clock_out_at FROM attendance_records WHERE id = ?', [$timezoneClockInId]) !== null, 'Timezone test clock-in could not be closed.');
    }
} finally {
    $execute('UPDATE company_settings SET timezone = ?', [$previousTimezone]);
}

// A rejected employment update must not leave a success-looking activity trail.
$workRecord = $row('SELECT * FROM employees WHERE id = ?', [$colleagueEmployee]);
$duplicateWorkEmail = (string) $value('SELECT work_email FROM employees WHERE id = ?', [$adminEmployee]);
$expect($workRecord !== null && $duplicateWorkEmail !== '' && $duplicateWorkEmail !== ($workRecord['work_email'] ?? ''), 'Distinct work emails are required for the employee-update regression.');
if ($workRecord && $duplicateWorkEmail !== '' && $duplicateWorkEmail !== ($workRecord['work_email'] ?? '')) {
    $workData = ['_csrf' => $adminCsrf, 'change_reason' => 'Employee correction'];
    foreach (['legal_name', 'work_email', 'work_phone', 'department_id', 'branch_id', 'designation_id', 'employment_type', 'manager_id', 'joining_date', 'employment_status', 'onboarding_status'] as $field) {
        $workData[$field] = (string) ($workRecord[$field] ?? '');
    }
    $workData['legal_name'] = 'Rejected update ' . $suffix;
    $workData['work_email'] = $duplicateWorkEmail;
    [$status] = $request('POST', '/employees/' . $colleagueEmployee . '/work', $adminSession, $workData);
    $expect($status === 302 && (string) $value('SELECT legal_name FROM employees WHERE id = ?', [$colleagueEmployee]) === $workRecord['legal_name'], 'Duplicate work email changed the employee record or caused a server error.');
    $expect((int) $value('SELECT COUNT(*) FROM activity_logs WHERE employee_id = ? AND action_type = "employee_updated" AND new_value = ?', [$colleagueEmployee, $workData['legal_name']]) === 0, 'Rejected employment update left an activity log.');
}

// A payroll officer must publish a reviewed run before an employee can see its payslip.
$periodName = 'E2E publication ' . $suffix;
$execute('INSERT INTO payroll_periods (name, start_date, end_date, pay_date, status) VALUES (?, "2097-05-01", "2097-05-31", "2097-06-05", "processing")', [$periodName]);
$publishPeriodId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM payroll_periods WHERE id = ?', [$publishPeriodId]];
$execute('INSERT INTO payroll_runs (payroll_period_id, status, created_by) VALUES (?, "draft", ?)', [$publishPeriodId, $admin['id']]);
$publishRunId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM payroll_runs WHERE id = ?', [$publishRunId]];
$execute('INSERT INTO payslips (payroll_run_id, employee_id, gross_pay, total_deductions, net_pay, status) VALUES (?, ?, 123, 23, 100, "draft")', [$publishRunId, $colleagueEmployee]);
$draftPayslipId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM payslips WHERE id = ?', [$draftPayslipId]];
[$status, $body] = $request('GET', '/self-service', $colleagueSession);
$expect($status === 200 && !str_contains($body, $periodName), 'Draft payslip appeared in employee self-service.');
[$status] = $request('GET', '/payroll/payslip/' . $draftPayslipId, $colleagueSession);
$expect($status === 404, 'Employee could open a draft payslip directly.');
[$status] = $request('GET', '/payroll/payslip/' . $draftPayslipId, $adminSession);
$expect($status === 200, 'Payroll staff could not review a draft payslip.');
[$status] = $request('POST', '/payroll/runs/publish', $colleagueSession, ['_csrf' => $colleagueCsrf, 'payroll_run_id' => $publishRunId]);
$expect($status === 403 && (string) $value('SELECT status FROM payroll_runs WHERE id = ?', [$publishRunId]) === 'draft', 'Employee could publish payroll.');
$oldApproval = $row('SELECT setting_value FROM system_settings WHERE setting_key = "payroll_dual_control"');
$cleanup[] = $oldApproval
    ? ['UPDATE system_settings SET setting_value = ? WHERE setting_key = "payroll_dual_control"', [$oldApproval['setting_value']]]
    : ['DELETE FROM system_settings WHERE setting_key = "payroll_dual_control"', []];
[$status] = $request('POST', '/payroll/approval-policy', $adminSession, ['_csrf' => $adminCsrf, 'mode' => 'dual', 'reason' => 'Test two operators']);
$expect($status === 302 && (int) $value('SELECT setting_value FROM system_settings WHERE setting_key = "payroll_dual_control"') === 1, 'Admin could not enable dual approval.');
[$status] = $request('POST', '/payroll/runs/publish', $adminSession, ['_csrf' => $adminCsrf, 'payroll_run_id' => $publishRunId]);
$expect($status === 302 && $value('SELECT status FROM payroll_runs WHERE id = ?', [$publishRunId]) === 'draft', 'Preparer published under dual approval.');
[$status] = $request('POST', '/payroll/approval-policy', $adminSession, ['_csrf' => $adminCsrf, 'mode' => 'single', 'reason' => 'Test single operator']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM activity_logs WHERE action_type = "payroll_policy_changed" AND id > ?', [$activityBaseline]) === 2, 'Approval policy change not audited.');
[$status] = $request('POST', '/payroll/runs/publish', $adminSession, ['_csrf' => $adminCsrf, 'payroll_run_id' => $publishRunId]);
$expect($status === 302 && (string) $value('SELECT status FROM payroll_runs WHERE id = ?', [$publishRunId]) === 'approved'
    && (string) $value('SELECT status FROM payroll_periods WHERE id = ?', [$publishPeriodId]) === 'closed'
    && (string) $value('SELECT status FROM payslips WHERE id = ?', [$draftPayslipId]) === 'published'
    && $value('SELECT published_at FROM payslips WHERE id = ?', [$draftPayslipId]) !== null, 'Publication did not update the run, period, and payslip together.');
[$status, $body] = $request('GET', '/self-service', $colleagueSession);
$expect($status === 200 && str_contains($body, $periodName) && str_contains($body, '/payroll/payslip/' . $draftPayslipId), 'Published payslip did not appear in employee self-service.');
[$status] = $request('GET', '/payroll/payslip/' . $draftPayslipId, $colleagueSession);
$expect($status === 200, 'Employee could not open a published payslip.');
[$status] = $request('POST', '/payroll/runs/publish', $adminSession, ['_csrf' => $adminCsrf, 'payroll_run_id' => $publishRunId]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM activity_logs WHERE action_type = "payroll_run_published" AND new_value = ?', [$publishRunId]) === 1, 'Repeated publication created another audit event.');
$execute('UPDATE payslips SET status = "paid" WHERE id = ?', [$draftPayslipId]);
[$status] = $request('GET', '/payroll/payslip/' . $draftPayslipId, $colleagueSession);
$expect($status === 200, 'Employee could not open a paid payslip.');

// An employee-role account without a linked employee must not inherit a global attendance view.
$execute('INSERT INTO users (name, email, password_hash, status, created_at) VALUES (?, ?, ?, "active", NOW())', ['E2E unlinked', 'unlinked-' . $suffix . '@example.test', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
$unlinkedUserId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM users WHERE id = ?', [$unlinkedUserId]];
$employeeRoleId = (int) $value('SELECT id FROM roles WHERE slug = "employee"');
$execute('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$unlinkedUserId, $employeeRoleId]);
[$unlinkedSession] = $makeSession($unlinkedUserId);
[$status] = $request('GET', '/attendance', $unlinkedSession);
$expect($status === 403, 'Unlinked employee account could view company attendance.');

// Master feature control: disable, enforce, keep recording, restore, and keep core people records locked on.
$enabledKeys = array_keys(array_filter(array_replace($featureDefaults, $featureSnapshot), static fn ($enabled): bool => (bool) $enabled));
$withDisplaysDisabled = array_values(array_diff($enabledKeys, ['surveys', 'activity_logs', 'people']));
[$status] = $request('POST', '/feature-control', $adminSession, ['_csrf' => $adminCsrf, 'features' => $withDisplaysDisabled]);
$expect($status === 302 && (int) $value('SELECT enabled FROM feature_settings WHERE feature_key = "surveys"') === 0, 'Feature control did not disable engagement surveys.');
$expect((int) $value('SELECT enabled FROM feature_settings WHERE feature_key = "activity_logs"') === 0, 'Feature control did not disable activity-log display.');
$expect((int) $value('SELECT enabled FROM feature_settings WHERE feature_key = "people"') === 1, 'Locked People records feature was disabled.');
[$status] = $request('GET', '/engagement', $adminSession);
$expect($status === 404, 'Disabled engagement route was still accessible.');
[$status, $body] = $request('GET', '/dashboard', $adminSession);
$expect($status === 200 && !str_contains($body, '<h2 class="h5 mb-3">Activity</h2>'), 'Dashboard activity remained visible after its display toggle was disabled.');
[$status, $body] = $request('GET', '/employees/' . $adminEmployee, $adminSession);
$expect($status === 200 && !str_contains($body, 'id="activity-tab"'), 'Employee activity tab remained visible after its display toggle was disabled.');

// Back-office attendance: validation, overlap protection, calculation, and auditing while log display is off.
$manualReason = 'E2E manual attendance ' . $suffix;
[$status, $body] = $request('GET', '/attendance', $adminSession);
$expect($status === 200 && str_contains($body, '/attendance/manual'), 'Manual attendance form is unavailable to an authorised administrator.');
[$status] = $request('POST', '/attendance/manual', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'clock_in_at' => '2099-12-29T17:00', 'clock_out_at' => '2099-12-29T09:00', 'reason' => $manualReason]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM attendance_records WHERE correction_reason = ?', [$manualReason]) === 0, 'Reversed manual attendance was accepted.');
[$status] = $request('POST', '/attendance/manual', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'clock_in_at' => '2099-12-29T09:00', 'clock_out_at' => '2099-12-29T17:00', 'reason' => $manualReason]);
$manualAttendanceId = (int) $value('SELECT id FROM attendance_records WHERE correction_reason = ?', [$manualReason]);
$expect($status === 302 && $manualAttendanceId > 0 && (int) $value('SELECT total_minutes FROM attendance_records WHERE id = ?', [$manualAttendanceId]) === 480, 'Valid manual attendance was not recorded with calculated time.');
$expect((int) $value('SELECT COUNT(*) FROM activity_logs WHERE action_type = "attendance_added_manually" AND employee_id = ? AND note = ?', [$adminEmployee, $manualReason]) === 1, 'Manual attendance was not audited while log display was disabled.');
if ($manualAttendanceId > 0) {
    $cleanup[] = ['DELETE FROM attendance_records WHERE id = ?', [$manualAttendanceId]];
}
[$status] = $request('POST', '/attendance/manual', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'clock_in_at' => '2099-12-29T12:00', 'clock_out_at' => '2099-12-29T13:00', 'reason' => $manualReason . ' overlap']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM attendance_records WHERE correction_reason = ?', [$manualReason]) === 1, 'Overlapping manual attendance was accepted.');
[$status] = $request('POST', '/attendance/manual', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'clock_in_at' => '2099-12-29T18:00', 'clock_out_at' => '2099-12-29T19:00', 'reason' => $manualReason . ' second']);
$secondAttendanceId = (int) $value('SELECT id FROM attendance_records WHERE correction_reason = ?', [$manualReason . ' second']);
$expect($status === 302 && $secondAttendanceId > 0, 'Second manual attendance fixture was not created.');
if ($secondAttendanceId > 0) {
    $cleanup[] = ['DELETE FROM attendance_records WHERE id = ?', [$secondAttendanceId]];
    foreach ([
        ['2099-12-30T18:00', '2099-12-30T19:00', 'date mismatch'],
        ['2099-12-29T18:00', '2099-12-30T19:00', 'over 24 hours'],
        ['2099-12-29T16:00', '2099-12-29T19:00', 'overlap'],
    ] as [$start, $end, $case]) {
        [$status] = $request('POST', '/attendance/correct', $adminSession, ['_csrf' => $adminCsrf, 'attendance_record_id' => $secondAttendanceId, 'clock_in_at' => $start, 'clock_out_at' => $end, 'reason' => 'E2E correction ' . $case]);
        $expect($status === 302 && (string) $value('SELECT clock_in_at FROM attendance_records WHERE id = ?', [$secondAttendanceId]) === '2099-12-29 18:00:00'
            && (int) $value('SELECT COUNT(*) FROM attendance_corrections WHERE attendance_record_id = ?', [$secondAttendanceId]) === 0, 'Invalid attendance correction was saved: ' . $case . '.');
    }
    [$status] = $request('POST', '/attendance/correct', $adminSession, ['_csrf' => $adminCsrf, 'attendance_record_id' => $secondAttendanceId, 'clock_in_at' => '2099-12-29T18:30', 'clock_out_at' => '2099-12-29T19:30', 'reason' => 'E2E valid correction']);
    $correctedMinutes = (int) $value('SELECT total_minutes FROM attendance_records WHERE id = ?', [$secondAttendanceId]);
    $correctionCount = (int) $value('SELECT COUNT(*) FROM attendance_corrections WHERE attendance_record_id = ?', [$secondAttendanceId]);
    $expect($status === 302 && $correctedMinutes === 60 && $correctionCount === 1,
        "Valid attendance correction was not audited and saved (status {$status}, minutes {$correctedMinutes}, audit rows {$correctionCount}).");
}

[$status] = $request('POST', '/feature-control', $adminSession, ['_csrf' => $adminCsrf, 'features' => $enabledKeys]);
$expect($status === 302 && (int) $value('SELECT enabled FROM feature_settings WHERE feature_key = "surveys"') === 1 && (int) $value('SELECT enabled FROM feature_settings WHERE feature_key = "activity_logs"') === 1, 'Feature control did not restore disabled displays.');
$execute('RENAME TABLE feature_settings TO feature_settings_e2e_outage');
try {
    [$status] = $request('GET', '/documents', $colleagueSession);
    $expect($status === 404, 'Documents reopened when feature settings could not be read.');
} finally {
    $execute('RENAME TABLE feature_settings_e2e_outage TO feature_settings');
}

// HR can audit employment changes without reading another employee's payroll values.
$activityHrRoleId = (int) $value('SELECT id FROM roles WHERE slug = "hr_manager"');
$hadActivityHrRole = (int) $value('SELECT COUNT(*) FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $activityHrRoleId]);
$expect($activityHrRoleId > 0, 'HR role is missing from the test database.');
if ($activityHrRoleId > 0 && !$hadActivityHrRole) {
    $execute('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$colleague['id'], $activityHrRoleId]);
    $cleanup[] = ['DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $activityHrRoleId]];
}
$wageMarker = 'E2E wage ' . $suffix;
$netMarker = 'E2E net pay ' . $suffix;
$ownWageMarker = 'E2E own wage ' . $suffix;
$ownNetMarker = 'E2E own draft net ' . $suffix;
$publicLogMarker = 'E2E public change ' . $suffix;
foreach ([
    [$adminEmployee, 'payroll_updated', 'wage', $wageMarker],
    [$adminEmployee, 'payslip_generated', 'net_pay', $netMarker],
    [$adminEmployee, 'employee_updated', 'legal_name', $publicLogMarker],
    [$colleagueEmployee, 'payroll_updated', 'wage', $ownWageMarker],
    [$colleagueEmployee, 'payslip_generated', 'net_pay', $ownNetMarker],
] as [$loggedEmployee, $action, $field, $marker]) {
    $execute('INSERT INTO activity_logs (employee_id, user_id, action_type, field_name, new_value, created_at) VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 SECOND))', [$loggedEmployee, $admin['id'], $action, $field, $marker]);
}
[$status, $body] = $request('GET', '/dashboard', $colleagueSession);
$expect($status === 200 && str_contains($body, 'Employee Updated') && !str_contains($body, $publicLogMarker) && !str_contains($body, $ownWageMarker)
    && !str_contains($body, $wageMarker) && !str_contains($body, $netMarker) && !str_contains($body, $ownNetMarker), 'HR dashboard exposed a draft payslip log or another employee payroll log.');
[$status, $body] = $request('GET', '/employees/' . $adminEmployee, $colleagueSession);
$expect($status === 200 && str_contains($body, $publicLogMarker)
    && !str_contains($body, $wageMarker) && !str_contains($body, $netMarker), 'HR employee timeline exposed payroll values.');
[$status, $body] = $request('GET', '/employees/' . $colleagueEmployee, $colleagueSession);
$expect($status === 200 && str_contains($body, $ownWageMarker) && !str_contains($body, $ownNetMarker), 'Own employee timeline exposed draft payslip pay.');
[$status, $body] = $request('GET', '/employees/' . $adminEmployee, $adminSession);
$expect($status === 200 && str_contains($body, $wageMarker) && str_contains($body, $netMarker), 'Administrator could not audit payroll activity.');
if ($activityHrRoleId > 0 && !$hadActivityHrRole) {
    $execute('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $activityHrRoleId]);
    [$status, $body] = $request('GET', '/dashboard', $colleagueSession);
    $expect($status === 200 && !str_contains($body, '<h2 class="h5 mb-3">Activity</h2>'), 'Employee without activity-log permission saw the dashboard timeline.');
}

// People operations: sickness, return-to-work, workflow assignment, and typed custom fields.
$sicknessCount = (int) $value('SELECT COUNT(*) FROM sickness_records');
[$status] = $request('POST', '/people-operations/sickness', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'start_date' => '2026-12-02', 'end_date' => '2026-12-01']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM sickness_records') === $sicknessCount, 'Reversed sickness dates were accepted.');
[$status] = $request('POST', '/people-operations/sickness', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'reason' => 'E2E sickness ' . $suffix]);
$sicknessId = (int) $value('SELECT id FROM sickness_records WHERE reason = ?', ['E2E sickness ' . $suffix]);
$expect($status === 302 && $sicknessId > 0 && (float) $value('SELECT total_days FROM sickness_records WHERE id = ?', [$sicknessId]) === 2.0, 'Valid sickness record was not created.');
$cleanup[] = ['DELETE FROM sickness_records WHERE id = ?', [$sicknessId]];
[$status] = $request('POST', '/people-operations/sickness/return', $adminSession, ['_csrf' => $adminCsrf, 'id' => $sicknessId]);
$expect($status === 302 && (int) $value('SELECT return_to_work_completed FROM sickness_records WHERE id = ?', [$sicknessId]) === 1, 'Return-to-work completion failed.');

$workflowName = 'E2E onboarding ' . $suffix;
[$status] = $request('POST', '/people-operations/workflows', $adminSession, ['_csrf' => $adminCsrf, 'name' => $workflowName, 'category' => 'onboarding', 'description' => 'E2E', 'steps' => "Welcome\nRead handbook"]);
$workflowId = (int) $value('SELECT id FROM workflow_templates WHERE name = ?', [$workflowName]);
$expect($status === 302 && $workflowId > 0 && (int) $value('SELECT COUNT(*) FROM workflow_steps WHERE workflow_template_id = ?', [$workflowId]) === 2, 'Workflow template and steps were not created.');
$cleanup[] = ['DELETE FROM workflow_templates WHERE id = ?', [$workflowId]];
[$status] = $request('POST', '/people-operations/workflows/assign', $adminSession, ['_csrf' => $adminCsrf, 'workflow_template_id' => $workflowId, 'employee_id' => $adminEmployee, 'start_date' => '2026-12-01']);
$taskId = (int) $value('SELECT id FROM employee_tasks WHERE workflow_template_id = ? ORDER BY id LIMIT 1', [$workflowId]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM employee_tasks WHERE workflow_template_id = ?', [$workflowId]) === 2, 'Workflow assignment did not generate tasks.');
[$status] = $request('POST', '/people-operations/tasks/status', $adminSession, ['_csrf' => $adminCsrf, 'id' => $taskId, 'status' => 'completed']);
$expect($status === 302 && $value('SELECT status FROM employee_tasks WHERE id = ?', [$taskId]) === 'completed', 'Workflow task completion failed.');

$fieldName = 'E2E score ' . $suffix;
[$status] = $request('POST', '/people-operations/custom-fields', $adminSession, ['_csrf' => $adminCsrf, 'name' => $fieldName, 'field_type' => 'number']);
$fieldId = (int) $value('SELECT id FROM custom_field_definitions WHERE name = ?', [$fieldName]);
$expect($status === 302 && $fieldId > 0, 'Custom field creation failed.');
$cleanup[] = ['DELETE FROM custom_field_definitions WHERE id = ?', [$fieldId]];
[$status] = $request('POST', '/people-operations/custom-fields/value', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'custom_field_id' => $fieldId, 'value' => 'not-a-number']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM employee_custom_field_values WHERE custom_field_id = ?', [$fieldId]) === 0, 'Invalid numeric custom-field value was accepted.');
[$status] = $request('POST', '/people-operations/custom-fields/value', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'custom_field_id' => $fieldId, 'value' => '42.5']);
$expect($status === 302 && (float) $value('SELECT value_text FROM employee_custom_field_values WHERE custom_field_id = ?', [$fieldId]) === 42.5, 'Valid custom-field value failed.');
$expect((int) $value('SELECT COUNT(*) FROM activity_logs WHERE employee_id = ? AND action_type = "custom_field_updated" AND field_name = ? AND old_value IS NULL AND new_value IS NULL', [$adminEmployee, strtolower(str_replace(' ', '_', $fieldName))]) === 1, 'Custom-field audit row is missing or contains the private value.');

// Engagement: eNPS response, duplicate protection, and idea collection.
$surveyTitle = 'E2E eNPS ' . $suffix;
[$status] = $request('POST', '/engagement/surveys', $adminSession, ['_csrf' => $adminCsrf, 'title' => $surveyTitle, 'survey_type' => 'enps', 'question' => 'Recommend OpenHR?', 'anonymous' => '1', 'status' => 'open']);
$surveyId = (int) $value('SELECT id FROM surveys WHERE title = ?', [$surveyTitle]);
$expect($status === 302 && $surveyId > 0, 'eNPS survey creation failed.');
$cleanup[] = ['DELETE FROM surveys WHERE id = ?', [$surveyId]];
[$status] = $request('POST', '/engagement/respond', $adminSession, ['_csrf' => $adminCsrf, 'survey_id' => $surveyId, 'score' => '10', 'comment' => 'E2E response']);
$expect($status === 302 && (int) $value('SELECT score FROM survey_responses WHERE survey_id = ? AND employee_id IS NULL AND created_at IS NULL', [$surveyId]) === 10
    && (int) $value('SELECT COUNT(*) FROM survey_participations WHERE survey_id = ? AND employee_id = ?', [$surveyId, $adminEmployee]) === 1, 'Anonymous eNPS answer retained identity or lost duplicate protection.');
[$status] = $request('POST', '/engagement/respond', $adminSession, ['_csrf' => $adminCsrf, 'survey_id' => $surveyId, 'score' => '9']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM survey_responses WHERE survey_id = ?', [$surveyId]) === 1
    && (int) $value('SELECT COUNT(*) FROM activity_logs WHERE action_type = "survey_responded" AND new_value = ?', [$surveyId]) === 0, 'Duplicate anonymous response or identifying activity log was created.');
[$status, $body] = $request('GET', '/engagement', $adminSession);
$expect($status === 200 && str_contains($body, 'Anonymous results appear after at least five responses.'), 'Small anonymous survey revealed its result.');
$ideaTitle = 'E2E idea ' . $suffix;
[$status] = $request('POST', '/engagement/posts', $adminSession, ['_csrf' => $adminCsrf, 'post_type' => 'idea', 'title' => $ideaTitle, 'body' => 'Test the idea workflow.']);
$ideaId = (int) $value('SELECT id FROM engagement_posts WHERE title = ?', [$ideaTitle]);
$expect($status === 302 && $ideaId > 0 && $value('SELECT status FROM engagement_posts WHERE id = ?', [$ideaId]) === 'under_review', 'Employee idea workflow failed.');
$cleanup[] = ['DELETE FROM engagement_posts WHERE id = ?', [$ideaId]];
[$status] = $request('POST', '/engagement/posts/status', $adminSession, ['_csrf' => $adminCsrf, 'id' => $ideaId, 'status' => 'implemented']);
$expect($status === 302 && $value('SELECT status FROM engagement_posts WHERE id = ?', [$ideaId]) === 'implemented', 'Engagement idea status update failed.');

// Scheduling: pay rates, templates, shifts, swaps, project budgets, and time logs.
$rateName = 'E2E rate ' . $suffix;
[$status] = $request('POST', '/scheduling/pay-rates', $adminSession, ['_csrf' => $adminCsrf, 'name' => $rateName, 'hourly_amount' => '22.50', 'multiplier' => '1.25']);
$rateId = (int) $value('SELECT id FROM pay_rates WHERE name = ?', [$rateName]);
$expect($status === 302 && $rateId > 0, 'Pay rate creation failed.');
$cleanup[] = ['DELETE FROM pay_rates WHERE id = ?', [$rateId]];
$projectName = 'E2E time project ' . $suffix;
$projectCode = 'E2E-' . strtoupper(substr(hash('sha256', $suffix), 0, 10));
[$status] = $request('POST', '/scheduling/projects', $adminSession, ['_csrf' => $adminCsrf, 'name' => $projectName, 'code' => $projectCode, 'budget_hours' => '40', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31']);
$projectId = (int) $value('SELECT id FROM work_projects WHERE code = ?', [$projectCode]);
$expect($status === 302 && $projectId > 0 && (float) $value('SELECT budget_hours FROM work_projects WHERE id = ?', [$projectId]) === 40.0, 'Project time budget creation failed.');
$cleanup[] = ['DELETE FROM work_projects WHERE id = ?', [$projectId]];
$templateName = 'E2E shift ' . $suffix;
[$status] = $request('POST', '/scheduling/templates', $adminSession, ['_csrf' => $adminCsrf, 'name' => $templateName, 'start_time' => '09:00', 'end_time' => '17:00', 'location' => 'Test office', 'pay_rate_id' => $rateId]);
$templateId = (int) $value('SELECT id FROM shift_templates WHERE name = ?', [$templateName]);
$expect($status === 302 && $templateId > 0, 'Shift template creation failed.');
$cleanup[] = ['DELETE FROM shift_templates WHERE id = ?', [$templateId]];
[$status] = $request('POST', '/scheduling/shifts', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'shift_template_id' => $templateId, 'pay_rate_id' => $rateId, 'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-10T17:00', 'location' => 'Test office']);
[$status] = $request('POST', '/scheduling/shifts', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'shift_template_id' => $templateId, 'pay_rate_id' => $rateId, 'starts_at' => '2026-12-10T16:59', 'ends_at' => '2026-12-10T18:00', 'location' => 'Test office']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM shifts WHERE shift_template_id = ?', [$templateId]) === 1, 'Overlapping shift published.');
$shiftId = (int) $value('SELECT id FROM shifts WHERE shift_template_id = ? ORDER BY id DESC LIMIT 1', [$templateId]);
$expect($status === 302 && $shiftId > 0, 'Shift scheduling failed.');
$cleanup[] = ['DELETE FROM shifts WHERE id = ?', [$shiftId]];
[$status] = $request('POST', '/scheduling/swaps', $adminSession, ['_csrf' => $adminCsrf, 'shift_id' => $shiftId, 'target_employee_id' => $colleagueEmployee, 'note' => 'E2E swap']);
$swapId = (int) $value('SELECT id FROM shift_swap_requests WHERE shift_id = ?', [$shiftId]);
$expect($status === 302 && $swapId > 0, 'Shift swap request failed.');
[$status] = $request('POST', '/scheduling/swaps', $adminSession, ['_csrf' => $adminCsrf, 'shift_id' => $shiftId, 'target_employee_id' => $colleagueEmployee, 'note' => 'E2E stale swap']);
$staleSwapId = (int) $value('SELECT id FROM shift_swap_requests WHERE shift_id = ? AND note = "E2E stale swap"', [$shiftId]);
$expect($status === 302 && $staleSwapId > 0, 'Second shift swap request failed.');
[$status] = $request('POST', '/scheduling/swaps/decide', $adminSession, ['_csrf' => $adminCsrf, 'id' => $swapId, 'decision' => 'approved']);
$expect($status === 302 && (int) $value('SELECT employee_id FROM shifts WHERE id = ?', [$shiftId]) === $colleagueEmployee
    && $value('SELECT status FROM shift_swap_requests WHERE id = ?', [$staleSwapId]) === 'cancelled', 'Approved shift swap did not reassign the shift and cancel competing requests.');
[$status] = $request('POST', '/scheduling/swaps/decide', $adminSession, ['_csrf' => $adminCsrf, 'id' => $staleSwapId, 'decision' => 'approved']);
$expect($status === 302 && $value('SELECT status FROM shift_swap_requests WHERE id = ?', [$staleSwapId]) === 'cancelled'
    && (int) $value('SELECT employee_id FROM shifts WHERE id = ?', [$shiftId]) === $colleagueEmployee, 'Stale shift swap request was approved after reassignment.');
$timeCount = (int) $value('SELECT COUNT(*) FROM time_entries WHERE employee_id = ? AND work_date = "2026-12-11"', [$adminEmployee]);
[$status] = $request('POST', '/scheduling/time', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'work_project_id' => $projectId, 'started_at' => '2026-12-11T17:00', 'ended_at' => '2026-12-11T09:00']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM time_entries WHERE employee_id = ? AND work_date = "2026-12-11"', [$adminEmployee]) === $timeCount, 'Reversed time entry was accepted.');
[$status] = $request('POST', '/scheduling/time', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'work_project_id' => $projectId, 'started_at' => '2026-12-11T09:00', 'ended_at' => '2026-12-11T17:00', 'note' => 'E2E time']);
$timeId = (int) $value('SELECT id FROM time_entries WHERE employee_id = ? AND work_date = "2026-12-11" ORDER BY id DESC LIMIT 1', [$adminEmployee]);
$expect($status === 302 && $timeId > 0 && (int) $value('SELECT total_minutes FROM time_entries WHERE id = ?', [$timeId]) === 480 && (int) $value('SELECT work_project_id FROM time_entries WHERE id = ?', [$timeId]) === $projectId, 'Valid project time entry failed.');
$expect((int) $value('SELECT COALESCE(SUM(total_minutes),0) FROM time_entries WHERE work_project_id = ? AND status <> "rejected"', [$projectId]) === 480, 'Project budget did not include logged time.');
$execute('UPDATE time_entries SET status = "submitted", approved_by = NULL WHERE id = ?', [$timeId]);
[$status] = $request('POST', '/scheduling/time/decide', $adminSession, ['_csrf' => $adminCsrf, 'id' => $timeId, 'status' => 'approved']);
$expect($status === 302 && $value('SELECT status FROM time_entries WHERE id = ?', [$timeId]) === 'approved'
    && (int) $value('SELECT approved_by FROM time_entries WHERE id = ?', [$timeId]) === (int) $admin['id'], 'Submitted time entry approval failed.');
$cleanup[] = ['DELETE FROM time_entries WHERE id = ?', [$timeId]];

// Safety: event, risk, role, certification, and recurring check completion.
$eventDescription = 'E2E near miss ' . $suffix;
$eventLocation = 'Private E2E event ' . $suffix;
[$status] = $request('POST', '/safety/events', $adminSession, ['_csrf' => $adminCsrf, 'event_type' => 'near_miss', 'occurred_at' => '2026-12-12T10:00', 'location' => $eventLocation, 'severity' => 'medium', 'description' => $eventDescription]);
$eventId = (int) $value('SELECT id FROM safety_events WHERE description = ?', [$eventDescription]);
$expect($status === 302 && $eventId > 0, 'Safety event reporting failed.');
$cleanup[] = ['DELETE FROM safety_events WHERE id = ?', [$eventId]];
[$status, $body] = $request('GET', '/safety', $adminSession);
$expect($status === 200 && str_contains($body, $eventLocation), 'HR could not see a reported safety event.');
[$status, $body] = $request('GET', '/safety', $colleagueSession);
$expect($status === 200 && !str_contains($body, $eventLocation), 'Staff could see an unrelated safety event.');
$ownEventLocation = 'Own E2E event ' . $suffix;
[$status] = $request('POST', '/safety/events', $colleagueSession, ['_csrf' => $colleagueCsrf, 'event_type' => 'incident', 'occurred_at' => '2026-12-12T11:00', 'location' => $ownEventLocation, 'severity' => 'low', 'description' => $ownEventLocation]);
$ownEventId = (int) $value('SELECT id FROM safety_events WHERE description = ?', [$ownEventLocation]);
$expect($status === 302 && $ownEventId > 0, 'Employee safety event reporting failed.');
$cleanup[] = ['DELETE FROM safety_events WHERE id = ?', [$ownEventId]];
[$status, $body] = $request('GET', '/safety', $colleagueSession);
$expect($status === 200 && str_contains($body, $ownEventLocation) && !str_contains($body, $eventLocation), 'Employee safety view omitted their own event or exposed an unrelated event.');
$riskTitle = 'E2E risk ' . $suffix;
[$status] = $request('POST', '/safety/risks', $adminSession, ['_csrf' => $adminCsrf, 'title' => $riskTitle, 'area' => 'Office', 'hazard' => 'Trip hazard', 'controls' => 'Remove obstacle', 'risk_level' => 'medium', 'owner_employee_id' => $adminEmployee, 'review_date' => '2027-01-01']);
$riskId = (int) $value('SELECT id FROM risk_assessments WHERE title = ?', [$riskTitle]);
$expect($status === 302 && $riskId > 0, 'Risk assessment creation failed.');
$cleanup[] = ['DELETE FROM risk_assessments WHERE id = ?', [$riskId]];
$certTitle = 'E2E certificate ' . $suffix;
[$status] = $request('POST', '/safety/certifications', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'title' => $certTitle, 'issuer' => 'Test issuer', 'issue_date' => '2026-01-01', 'expiry_date' => '2027-01-01']);
$certId = (int) $value('SELECT id FROM safety_certifications WHERE title = ?', [$certTitle]);
$expect($status === 302 && $certId > 0, 'Safety certification creation failed.');
$cleanup[] = ['DELETE FROM safety_certifications WHERE id = ?', [$certId]];
$roleName = 'E2E marshal ' . $suffix;
[$status] = $request('POST', '/safety/roles', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'role_name' => $roleName, 'effective_from' => '2026-12-01']);
$roleId = (int) $value('SELECT id FROM safety_roles WHERE role_name = ?', [$roleName]);
$expect($status === 302 && $roleId > 0, 'Safety role assignment failed.');
$cleanup[] = ['DELETE FROM safety_roles WHERE id = ?', [$roleId]];
$checkTitle = 'E2E safety check ' . $suffix;
[$status] = $request('POST', '/safety/checks', $adminSession, ['_csrf' => $adminCsrf, 'title' => $checkTitle, 'frequency' => 'monthly', 'due_date' => '2026-12-20', 'assigned_to_employee_id' => $adminEmployee]);
$checkId = (int) $value('SELECT id FROM safety_checks WHERE title = ?', [$checkTitle]);
$expect($status === 302 && $checkId > 0, 'Recurring safety check creation failed.');
$cleanup[] = ['DELETE FROM safety_checks WHERE id = ?', [$checkId]];
$execute('UPDATE safety_checks SET due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id = ?', [$checkId]);
$execute('UPDATE safety_certifications SET expiry_date = DATE_ADD(CURDATE(), INTERVAL 15 DAY) WHERE id = ?', [$certId]);
$metricCount = static function (string $body, string $label): ?int {
    return preg_match('/aria-label="' . preg_quote($label, '/') . ': ([0-9]+)"/', $body, $match) === 1 ? (int) $match[1] : null;
};
[$status, $body] = $request('GET', '/safety', $adminSession);
$expect($status === 200 && str_contains($body, $riskTitle) && str_contains($body, $checkTitle) && str_contains($body, $certTitle) && str_contains($body, $roleName), 'Administrator could not see company safety records.');
[$status, $body] = $request('GET', '/safety', $colleagueSession);
$openRisksBefore = $metricCount($body, 'Open risks');
$overdueBefore = $metricCount($body, 'Overdue checks');
$expiringBefore = $metricCount($body, 'Certificates expiring');
$expect($status === 200 && !str_contains($body, $riskTitle) && !str_contains($body, $checkTitle) && !str_contains($body, $certTitle) && !str_contains($body, $roleName)
    && $openRisksBefore !== null && $overdueBefore !== null && $expiringBefore !== null, 'Employee saw unrelated safety records or missing summary counts.');
$previousSafetyManager = $value('SELECT manager_id FROM employees WHERE id = ?', [$adminEmployee]);
$cleanup[] = ['UPDATE employees SET manager_id = ? WHERE id = ?', [$previousSafetyManager, $adminEmployee]];
$execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$colleagueEmployee, $adminEmployee]);
[$status, $body] = $request('GET', '/safety', $colleagueSession);
$expect($status === 200 && str_contains($body, $riskTitle) && str_contains($body, $checkTitle) && str_contains($body, $certTitle) && str_contains($body, $roleName)
    && $metricCount($body, 'Open risks') > $openRisksBefore
    && $metricCount($body, 'Overdue checks') > $overdueBefore
    && $expiringBefore !== null && $metricCount($body, 'Certificates expiring') > $expiringBefore, 'Manager could not see direct-report safety records and counts.');
$execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$previousSafetyManager, $adminEmployee]);
$execute('UPDATE safety_checks SET assigned_to_employee_id = ? WHERE id = ?', [$colleagueEmployee, $checkId]);
$execute('UPDATE safety_certifications SET employee_id = ? WHERE id = ?', [$colleagueEmployee, $certId]);
$execute('UPDATE safety_roles SET employee_id = ? WHERE id = ?', [$colleagueEmployee, $roleId]);
[$status, $body] = $request('GET', '/safety', $colleagueSession);
$expect($status === 200 && str_contains($body, $checkTitle) && str_contains($body, $certTitle) && str_contains($body, $roleName)
    && $overdueBefore !== null && $metricCount($body, 'Overdue checks') > $overdueBefore
    && $expiringBefore !== null && $metricCount($body, 'Certificates expiring') > $expiringBefore, 'Employee could not see their own safety records and counts.');
[$status] = $request('POST', '/safety/checks/complete', $adminSession, ['_csrf' => $adminCsrf, 'id' => $checkId, 'notes' => 'Completed in E2E']);
$expect($status === 302 && $value('SELECT status FROM safety_checks WHERE id = ?', [$checkId]) === 'completed', 'Safety check completion failed.');
[$status] = $request('POST', '/safety/checks/complete', $adminSession, ['_csrf' => $adminCsrf, 'id' => $checkId, 'notes' => 'Replayed completion']);
$expect($status === 302 && $value('SELECT notes FROM safety_checks WHERE id = ?', [$checkId]) === 'Completed in E2E', 'Completed safety check was overwritten.');
$execute('UPDATE safety_checks SET status = "cancelled" WHERE id = ?', [$checkId]);
[$status] = $request('POST', '/safety/checks/complete', $adminSession, ['_csrf' => $adminCsrf, 'id' => $checkId, 'notes' => 'Reopened cancellation']);
$expect($status === 302 && $value('SELECT status FROM safety_checks WHERE id = ?', [$checkId]) === 'cancelled', 'Cancelled safety check was reopened.');

// Learning: course, role allocation playlist, training record, and assessment progress.
$courseTitle = 'E2E course ' . $suffix;
[$status] = $request('POST', '/learning/courses', $adminSession, ['_csrf' => $adminCsrf, 'title' => $courseTitle, 'description' => 'Test course', 'duration_minutes' => '30', 'required_score' => '80']);
$courseId = (int) $value('SELECT id FROM learning_courses WHERE title = ?', [$courseTitle]);
$expect($status === 302 && $courseId > 0, 'Learning course creation failed.');
$cleanup[] = ['DELETE FROM learning_courses WHERE id = ?', [$courseId]];
$playlistTitle = 'E2E playlist ' . $suffix;
[$status, $body] = $request('POST', '/learning/playlists', $adminSession, ['_csrf' => $adminCsrf, 'title' => $playlistTitle, 'description' => 'Test allocation', 'course_ids' => [$courseId]]);
$playlistId = (int) $value('SELECT id FROM learning_playlists WHERE title = ?', [$playlistTitle]);
$playlistAssignments = (int) $value('SELECT COUNT(*) FROM learning_assignments WHERE learning_playlist_id = ?', [$playlistId]);
$expect($status === 302 && $playlistId > 0 && $playlistAssignments > 0, "Learning playlist allocation failed (HTTP {$status}, playlist {$playlistId}, assignments {$playlistAssignments}, response " . trim(substr(strip_tags($body), 0, 160)) . ').');
$cleanup[] = ['DELETE FROM learning_playlists WHERE id = ?', [$playlistId]];
$assignmentId = (int) $value('SELECT id FROM learning_assignments WHERE learning_playlist_id = ? AND employee_id = ? LIMIT 1', [$playlistId, $adminEmployee]);
$colleagueAssignmentId = (int) $value('SELECT id FROM learning_assignments WHERE learning_playlist_id = ? AND employee_id = ? LIMIT 1', [$playlistId, $colleagueEmployee]);
$expect($assignmentId > 0 && $colleagueAssignmentId > 0, 'Playlist did not assign both test employees.');
$adminProgress = $value('SELECT progress_percent FROM learning_assignments WHERE id = ?', [$assignmentId]);
[$status] = $request('POST', '/learning/progress', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $assignmentId, 'progress_percent' => '100', 'score' => '90']);
$expect($status === 403 && $value('SELECT progress_percent FROM learning_assignments WHERE id = ?', [$assignmentId]) === $adminProgress, 'Employee changed another employee learning assignment.');
[$status] = $request('POST', '/learning/progress', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $colleagueAssignmentId, 'progress_percent' => '25', 'score' => '']);
$expect($status === 302 && (int) $value('SELECT progress_percent FROM learning_assignments WHERE id = ?', [$colleagueAssignmentId]) === 25, 'Employee could not update their own learning assignment.');
[$status] = $request('POST', '/learning/progress', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $colleagueAssignmentId, 'progress_percent' => '100', 'score' => '90']);
$expect($status === 302 && (int) $value('SELECT progress_percent FROM learning_assignments WHERE id = ?', [$colleagueAssignmentId]) === 25, 'Employee could submit their own assessment score.');
[$status] = $request('POST', '/learning/progress', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $colleagueAssignmentId, 'progress_percent' => '100']);
$pending = $row('SELECT status, progress_percent, score, completed_at FROM learning_assignments WHERE id = ?', [$colleagueAssignmentId]);
$expect($status === 302 && $pending['status'] === 'in_progress' && (int) $pending['progress_percent'] === 100 && $pending['score'] === null && $pending['completed_at'] === null, 'Employee 100% progress was not held for verification.');
[$status] = $request('POST', '/learning/progress', $adminSession, ['_csrf' => $adminCsrf, 'id' => $colleagueAssignmentId, 'progress_percent' => '100', 'score' => '90']);
$expect($status === 302 && $value('SELECT status FROM learning_assignments WHERE id = ?', [$colleagueAssignmentId]) === 'completed', 'Administrator could not verify another employee learning assignment.');
$hrRoleId = (int) $value('SELECT id FROM roles WHERE slug = "hr_manager"');
$expect($hrRoleId > 0, 'HR role is missing from the test database.');
$hadHrRole = (int) $value('SELECT COUNT(*) FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $hrRoleId]);
if ($hrRoleId > 0 && !$hadHrRole) {
    $execute('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$colleague['id'], $hrRoleId]);
    $cleanup[] = ['DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $hrRoleId]];
}
[$status] = $request('POST', '/learning/progress', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $colleagueAssignmentId, 'progress_percent' => '100', 'score' => '75']);
$expect($status === 302 && $value('SELECT status FROM learning_assignments WHERE id = ?', [$colleagueAssignmentId]) === 'completed', 'HR staff could verify their own learning result.');
if ($hrRoleId > 0 && !$hadHrRole) {
    $execute('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $hrRoleId]);
}
[$status] = $request('POST', '/learning/progress', $adminSession, ['_csrf' => $adminCsrf, 'id' => $assignmentId, 'progress_percent' => '100', 'score' => '75']);
$expect($status === 302 && $value('SELECT status FROM learning_assignments WHERE id = ?', [$assignmentId]) === 'failed', 'Learning assessment did not enforce the required score.');
[$status] = $request('POST', '/learning/progress', $adminSession, ['_csrf' => $adminCsrf, 'id' => $assignmentId, 'progress_percent' => '100', 'score' => '90']);
$expect($status === 302 && $value('SELECT status FROM learning_assignments WHERE id = ?', [$assignmentId]) === 'completed', 'Passing learning assessment did not complete.');
$previousLearningManager = $value('SELECT manager_id FROM employees WHERE id = ?', [$adminEmployee]);
$execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$colleagueEmployee, $adminEmployee]);
$cleanup[] = ['UPDATE employees SET manager_id = ? WHERE id = ?', [$previousLearningManager, $adminEmployee]];
$execute('UPDATE learning_assignments SET status = "assigned", progress_percent = 0, score = NULL, completed_at = NULL WHERE id = ?', [$assignmentId]);
[$status] = $request('POST', '/learning/progress', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $assignmentId, 'progress_percent' => '100', 'score' => '90']);
$expect($status === 302 && $value('SELECT status FROM learning_assignments WHERE id = ?', [$assignmentId]) === 'assigned', 'Manager verified learning before employee submission.');
$execute('UPDATE learning_assignments SET status = "in_progress", progress_percent = 100 WHERE id = ?', [$assignmentId]);
[$status, $body] = $request('GET', '/learning', $colleagueSession);
$expect($status === 200 && str_contains($body, 'name="id" value="' . $assignmentId . '"') && str_contains($body, 'Verify result'), 'Assigned manager could not see the verification action.');
[$status] = $request('POST', '/learning/progress', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $assignmentId, 'progress_percent' => '100', 'score' => '75']);
$expect($status === 302 && $value('SELECT status FROM learning_assignments WHERE id = ?', [$assignmentId]) === 'failed'
    && (int) $value('SELECT user_id FROM activity_logs WHERE action_type = "learning_result_verified" AND employee_id = ? AND field_name = "learning_assignment_id" AND old_value = ? ORDER BY id DESC LIMIT 1', [$adminEmployee, $assignmentId]) === (int) $colleague['id'], 'Assigned manager could not verify and audit a failed assessment.');
[$status] = $request('POST', '/learning/progress', $adminSession, ['_csrf' => $adminCsrf, 'id' => $assignmentId, 'progress_percent' => '100', 'score' => '90']);
$expect($status === 302 && $value('SELECT status FROM learning_assignments WHERE id = ?', [$assignmentId]) === 'completed', 'Administrator could not correct a manager-reviewed result.');
$execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$previousLearningManager, $adminEmployee]);
[$status] = $request('POST', '/learning/assignments', $adminSession, ['_csrf' => $adminCsrf, 'learning_course_id' => $courseId, 'employee_id' => $adminEmployee, 'due_date' => '2027-01-15']);
$manualAssignmentId = (int) $value('SELECT id FROM learning_assignments WHERE learning_course_id = ? AND employee_id = ? AND learning_playlist_id IS NULL ORDER BY id DESC LIMIT 1', [$courseId, $adminEmployee]);
$expect($status === 302 && $manualAssignmentId > 0 && $value('SELECT due_date FROM learning_assignments WHERE id = ?', [$manualAssignmentId]) === '2027-01-15', 'Manual course assignment failed.');
if ($manualAssignmentId > 0) {
    $cleanup[] = ['DELETE FROM learning_assignments WHERE id = ?', [$manualAssignmentId]];
}
[$status] = $request('POST', '/learning/assignments', $adminSession, ['_csrf' => $adminCsrf, 'learning_course_id' => $courseId, 'employee_id' => $adminEmployee]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM learning_assignments WHERE learning_course_id = ? AND employee_id = ? AND learning_playlist_id IS NULL', [$courseId, $adminEmployee]) === 1, 'Duplicate active course assignment was accepted.');

// Recruitment: vacancy, applicant stages, shortlisting, and onboarding handoff.
$vacancyTitle = 'E2E vacancy ' . $suffix;
[$status, $body] = $request('POST', '/recruitment/vacancies', $adminSession, ['_csrf' => $adminCsrf, 'title' => $vacancyTitle, 'location' => 'London', 'description' => 'E2E vacancy', 'closing_date' => '2027-01-31', 'status' => 'open']);
$vacancyId = (int) $value('SELECT id FROM vacancies WHERE title = ?', [$vacancyTitle]);
$expect($status === 302 && $vacancyId > 0, "Vacancy creation failed (HTTP {$status}, vacancy {$vacancyId}, response " . trim(substr(strip_tags($body), 0, 160)) . ').');
$cleanup[] = ['DELETE FROM vacancies WHERE id = ?', [$vacancyId]];
$candidateEmail = 'candidate-' . strtolower($suffix) . '@example.test';
[$status] = $request('POST', '/recruitment/candidates', $adminSession, ['_csrf' => $adminCsrf, 'vacancy_id' => $vacancyId, 'name' => 'E2E Candidate', 'email' => $candidateEmail, 'source' => 'Test']);
$candidateId = (int) $value('SELECT id FROM candidates WHERE email = ?', [$candidateEmail]);
$expect($status === 302 && $candidateId > 0, "Candidate creation failed (HTTP {$status}, candidate {$candidateId}, vacancy {$vacancyId}).");
[$status] = $request('POST', '/recruitment/candidates/status', $adminSession, ['_csrf' => $adminCsrf, 'id' => $candidateId, 'status' => 'shortlisted', 'note' => 'E2E shortlist']);
$expect($status === 302 && $value('SELECT status FROM candidates WHERE id = ?', [$candidateId]) === 'shortlisted', 'Candidate shortlisting failed.');
[$status] = $request('POST', '/recruitment/candidates/status', $adminSession, ['_csrf' => $adminCsrf, 'id' => $candidateId, 'status' => 'hired', 'note' => 'E2E hire']);
$hiredEmployeeId = (int) $value('SELECT hired_employee_id FROM candidates WHERE id = ?', [$candidateId]);
$expect($status === 302 && $hiredEmployeeId > 0 && $value('SELECT onboarding_status FROM employees WHERE id = ?', [$hiredEmployeeId]) === 'recruitment_handoff', 'Candidate onboarding handoff failed.');
$cleanup[] = ['DELETE FROM employees WHERE id = ?', [$hiredEmployeeId]];

// Company documents: secure upload, acknowledgement signature, and download.
$pdf = tempnam(sys_get_temp_dir(), 'openhr-feature-');
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF");
$documentTitle = 'E2E handbook ' . $suffix;
[$status] = $request('POST', '/documents/company', $adminSession, ['_csrf' => $adminCsrf, 'title' => $documentTitle, 'category' => 'Policy', 'version' => '1.0', 'requires_acknowledgement' => '1', 'document' => new CURLFile($pdf, 'application/pdf', 'handbook.pdf')], true);
@unlink($pdf);
$document = $row('SELECT id, file_path FROM company_documents WHERE title = ?', [$documentTitle]);
$expect($status === 302 && $document !== null, 'Company document upload failed.');
if ($document) {
    $cleanup[] = ['DELETE FROM company_documents WHERE id = ?', [$document['id']]];
    $files[] = $document['file_path'];
    [$status] = $request('POST', '/documents/company/acknowledge', $adminSession, ['_csrf' => $adminCsrf, 'id' => $document['id'], 'signature_name' => 'Local Admin']);
    $expect($status === 302 && (int) $value('SELECT COUNT(*) FROM document_acknowledgements WHERE company_document_id = ? AND employee_id = ?', [$document['id'], $adminEmployee]) === 1, 'Company document acknowledgement failed.');
    [$status, $body, $type] = $request('GET', '/documents/company/download?id=' . $document['id'], $adminSession);
    $expect($status === 200 && str_contains($type, 'application/pdf') && str_starts_with($body, '%PDF'), 'Company document download failed.');
    $request('POST', '/documents/company/acknowledge', $adminSession, ['_csrf' => $adminCsrf, 'id' => $document['id'], 'signature_name' => 'Second attempt']);
    $expect($value('SELECT signature_name FROM document_acknowledgements WHERE company_document_id = ? AND employee_id = ?', [$document['id'], $adminEmployee]) === 'Local Admin', 'A repeat signature overwrote the original acknowledgement.');
    $draft = tempnam(sys_get_temp_dir(), 'openhr-revision-');
    file_put_contents($draft, "%PDF-1.4\nRevised company policy\n%%EOF");
    [$status] = $request('POST', '/documents/company', $adminSession, [
        '_csrf' => $adminCsrf, 'title' => $documentTitle, 'replaces_id' => $document['id'], 'version' => '2.0',
        'document' => new CURLFile($draft, 'application/pdf', 'revision.pdf'),
    ], true);
    unlink($draft);
    $revision = $row('SELECT * FROM company_documents WHERE replaces_id = ?', [$document['id']]);
    $expect($status === 302 && $revision && $revision['requires_acknowledgement'] && $revision['status'] === 'published'
        && $value('SELECT status FROM company_documents WHERE id = ?', [$document['id']]) === 'archived', 'Replacement did not archive the original policy and carry its signature requirement.');
    if ($revision) {
        $files[] = $revision['file_path'];
        $cleanup[] = ['DELETE FROM company_documents WHERE id = ?', [$revision['id']]];
        $expect(!(int) $value('SELECT COUNT(*) FROM document_acknowledgements WHERE company_document_id = ?', [$revision['id']]), 'A new revision inherited stale acknowledgements.');
        $request('POST', '/documents/company/acknowledge', $adminSession, ['_csrf' => $adminCsrf, 'id' => $revision['id'], 'signature_name' => 'Revision signed']);
        $expect($value('SELECT signature_name FROM document_acknowledgements WHERE company_document_id = ? AND employee_id = ?', [$revision['id'], $adminEmployee]) === 'Revision signed', 'New revision could not be acknowledged.');
        $execute('UPDATE company_documents SET content_sha256 = ? WHERE id = ?', [str_repeat('0', 64), $revision['id']]);
        [$status] = $request('GET', '/documents/company/download?id=' . $revision['id'], $adminSession);
        $expect($status === 404, 'Mismatched company document was served.');
    }
}

// Day-zero expiry reminders must skip resolved rows and honour document visibility.
$reminderType = 'E2E private reminder ' . $suffix;
$execute('INSERT INTO document_types (name, slug, requires_expiry, status) VALUES (?, ?, 1, "active")', [$reminderType, 'e2e-reminder-' . strtolower($suffix)]);
$reminderTypeId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM document_types WHERE id = ?', [$reminderTypeId]];
$today = (string) $value('SELECT CURDATE()');
$reminderDocuments = [];
foreach (['employee', 'admin_only'] as $visibility) {
    $execute('INSERT INTO employee_documents (employee_id, document_type_id, original_file_name, stored_file_name, file_path, file_size, mime_type, expiry_date, visibility, uploaded_by, uploaded_at) VALUES (?, ?, ?, ?, ?, 1, "application/pdf", ?, ?, ?, NOW())', [$colleagueEmployee, $reminderTypeId, 'test.pdf', 'e2e-' . $visibility . '.pdf', 'storage/uploads/documents/e2e-' . $suffix . '-' . $visibility . '.pdf', $today, $visibility, $admin['id']]);
    $reminderDocuments[$visibility] = (int) $pdo->lastInsertId();
    $cleanup[] = ['DELETE FROM employee_documents WHERE id = ?', [$reminderDocuments[$visibility]]];
}
$execute('INSERT INTO document_expiry_notifications (employee_id, employee_document_id, document_type_id, reminder_days, status, created_at) VALUES (?, ?, ?, 0, "resolved", NOW())', [$colleagueEmployee, $reminderDocuments['employee'], $reminderTypeId]);
$oldIntervals = $value('SELECT setting_value FROM notification_settings WHERE setting_key = "document_expiry_intervals"');
$oldEmailExpiry = $value('SELECT setting_value FROM notification_settings WHERE setting_key = "email_document_expiry"');
$cleanup[] = ['UPDATE notification_settings SET setting_value = ? WHERE setting_key = "document_expiry_intervals"', [$oldIntervals]];
$cleanup[] = ['UPDATE notification_settings SET setting_value = ? WHERE setting_key = "email_document_expiry"', [$oldEmailExpiry]];
$execute('UPDATE notification_settings SET setting_value = "0" WHERE setting_key IN ("document_expiry_intervals", "email_document_expiry")');
require_once $root . '/app/bootstrap.php';
$remindersCreated = \App\Services\NotificationService::createDocumentExpiryReminders();
$reminderBody = $reminderType . ' expires on ' . $today;
$cleanup[] = ['DELETE FROM notifications WHERE title = "Document expiry reminder" AND body = ?', [$reminderBody]];
$expect($remindersCreated >= 1 && $value('SELECT status FROM document_expiry_notifications WHERE employee_document_id = ? AND reminder_days = 0', [$reminderDocuments['employee']]) === 'resolved'
    && $value('SELECT status FROM document_expiry_notifications WHERE employee_document_id = ? AND reminder_days = 0', [$reminderDocuments['admin_only']]) === 'open', 'Resolved reminder blocked a later day-zero reminder.');
$expect((int) $value('SELECT COUNT(*) FROM notifications WHERE title = "Document expiry reminder" AND body = ? AND user_id = ? AND employee_id IS NULL', [$reminderBody, $admin['id']]) === 1
    && (int) $value('SELECT COUNT(*) FROM notifications WHERE title = "Document expiry reminder" AND body = ? AND user_id = ?', [$reminderBody, $colleague['id']]) === 0, 'Private document reminder reached the employee or lacked an admin recipient.');
[$status, $body] = $request('GET', '/notifications', $colleagueSession);
$expect($status === 200 && !str_contains($body, $reminderType), 'Employee saw an admin-only document expiry notice.');
[$status, $body] = $request('GET', '/notifications', $adminSession);
$expect($status === 200 && str_contains($body, $reminderType), 'Administrator could not see the private document expiry notice.');

// Performance: company goals, deliverables, and one-to-one actions.
$goalTitle = 'E2E company goal ' . $suffix;
[$status] = $request('POST', '/performance/company-goals', $adminSession, ['_csrf' => $adminCsrf, 'title' => $goalTitle, 'description' => 'E2E goal', 'metric' => 'Completion', 'target_value' => '100%', 'due_date' => '2027-03-31']);
$goalId = (int) $value('SELECT id FROM company_goals WHERE title = ?', [$goalTitle]);
$expect($status === 302 && $goalId > 0, 'Company goal creation failed.');
$cleanup[] = ['DELETE FROM company_goals WHERE id = ?', [$goalId]];
$deliverableTitle = 'E2E deliverable ' . $suffix;
[$status] = $request('POST', '/performance/deliverables', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'company_goal_id' => $goalId, 'title' => $deliverableTitle, 'due_date' => '2027-02-28']);
$deliverableId = (int) $value('SELECT id FROM deliverables WHERE title = ?', [$deliverableTitle]);
$expect($status === 302 && $deliverableId > 0, 'Deliverable assignment failed.');
[$status] = $request('POST', '/performance/deliverables/status', $adminSession, ['_csrf' => $adminCsrf, 'id' => $deliverableId, 'status' => 'completed', 'progress_percent' => '45']);
$expect($status === 302 && (int) $value('SELECT progress_percent FROM deliverables WHERE id = ?', [$deliverableId]) === 100, 'Completed deliverable did not reach 100 percent.');
[$status] = $request('POST', '/performance/one-to-ones', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'manager_id' => $colleagueEmployee, 'scheduled_at' => '2026-12-15T10:00', 'notes' => 'E2E agenda', 'preparation' => 'private-' . $suffix]);
$meetingId = (int) $value('SELECT id FROM one_to_ones WHERE employee_id = ? AND manager_id = ? AND scheduled_at = "2026-12-15 10:00:00"', [$adminEmployee, $colleagueEmployee]);
$expect($status === 302 && $meetingId > 0, 'One-to-one scheduling failed.');
$cleanup[] = ['DELETE FROM one_to_ones WHERE id = ?', [$meetingId]];
$encryptedPrep = $value('SELECT encrypted_note FROM meeting_preparation WHERE meeting_id = ?', [$meetingId]);
$expect(is_string($encryptedPrep) && !str_contains($encryptedPrep, 'private-' . $suffix), 'Meeting preparation was not encrypted.');
[$status, $body] = $request('GET', '/performance', $adminSession);
$expect($status === 200 && str_contains($body, 'private-' . $suffix), 'Meeting author cannot read preparation.');
[$status, $body] = $request('GET', '/performance', $colleagueSession);
$expect($status === 200 && !str_contains($body, 'private-' . $suffix), 'Private meeting preparation exposed.');
[$status] = $request('POST', '/performance/one-to-ones/complete', $adminSession, ['_csrf' => $adminCsrf, 'id' => $meetingId, 'action_items' => 'Follow up']);
$expect($status === 302 && $value('SELECT status FROM one_to_ones WHERE id = ?', [$meetingId]) === 'completed', 'One-to-one completion failed.');
[$status] = $request('POST', '/performance/one-to-ones/complete', $adminSession, ['_csrf' => $adminCsrf, 'id' => $meetingId, 'action_items' => 'Replayed replacement']);
$expect($status === 302 && $value('SELECT action_items FROM one_to_ones WHERE id = ?', [$meetingId]) === 'Follow up', 'Completed one-to-one was overwritten.');

// Expenses: spending policy and mileage calculation.
$reviewEmployee = $colleagueEmployee;
$previousManager = $value('SELECT manager_id FROM employees WHERE id = ?', [$reviewEmployee]);
$execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$adminEmployee, $reviewEmployee]);
$cleanup[] = ['UPDATE employees SET manager_id = ? WHERE id = ?', [$previousManager, $reviewEmployee]];
$policyName = 'E2E mileage ' . $suffix;
[$status] = $request('POST', '/expenses/policies', $adminSession, ['_csrf' => $adminCsrf, 'name' => $policyName, 'category' => 'Mileage', 'per_claim_limit' => '500', 'monthly_limit' => '1000', 'mileage_rate' => '0.45']);
$policyId = (int) $value('SELECT id FROM expense_policies WHERE name = ?', [$policyName]);
$expect($status === 302 && $policyId > 0, 'Expense policy creation failed.');
$cleanup[] = ['DELETE FROM expense_policies WHERE id = ?', [$policyId]];
$foreignClaimNumber = 'E2E-USD-' . $suffix;
$execute('INSERT INTO expense_claims (employee_id, claim_number, title, claim_date, currency, total_amount, status, submitted_at, created_at, updated_at) VALUES (?, ?, ?, "2026-12-16", "USD", 990, "submitted", NOW(), NOW(), NOW())', [$reviewEmployee, $foreignClaimNumber, 'Other-currency limit fixture']);
$foreignClaimId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM expense_claims WHERE id = ?', [$foreignClaimId]];
$rejectedClaimNumber = 'E2E-REJECT-' . $suffix;
$execute('INSERT INTO expense_claims (employee_id, claim_number, title, claim_date, currency, total_amount, status, submitted_at, created_at, updated_at) VALUES (?, ?, ?, "2026-12-16", "GBP", 990, "rejected", NOW(), NOW(), NOW())', [$reviewEmployee, $rejectedClaimNumber, 'Rejected limit fixture']);
$rejectedClaimId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM expense_claims WHERE id = ?', [$rejectedClaimId]];
$claimTitle = 'E2E mileage claim ' . $suffix;
[$status] = $request('POST', '/expenses', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $reviewEmployee, 'title' => $claimTitle, 'claim_date' => '2026-12-16', 'currency' => 'GBP', 'category' => 'Mileage', 'amount' => '', 'mileage_distance' => '100', 'distance_unit' => 'mile', 'start_location' => 'A', 'destination' => 'B']);
[$status] = $request('POST', '/expenses', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $reviewEmployee, 'title' => $claimTitle, 'claim_date' => '2026-12-16', 'currency' => 'GBP', 'category' => 'Mileage', 'amount' => '', 'mileage_distance' => '100', 'distance_unit' => 'mile', 'start_location' => 'A', 'destination' => 'B']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM expense_claims WHERE title = ?', [$claimTitle]) === 1, 'Repeated mileage request created a duplicate claim.');
$claim = $row('SELECT id, total_amount FROM expense_claims WHERE title = ?', [$claimTitle]);
$expect($status === 302 && $claim !== null && (float) $claim['total_amount'] === 45.0 && (float) $value('SELECT distance * rate FROM expense_mileage WHERE expense_claim_id = ?', [$claim['id']]) === 45.0, 'Mileage claim calculation failed.');
[$status, $body] = $request('GET', '/expenses', $adminSession);
$gbpTotal = number_format((float) $value('SELECT SUM(total_amount) FROM expense_claims WHERE currency = "GBP" AND deleted_at IS NULL'), 2);
$usdTotal = number_format((float) $value('SELECT SUM(total_amount) FROM expense_claims WHERE currency = "USD" AND deleted_at IS NULL'), 2);
$totalsCard = preg_match('/<section class="metric metric-teal"[^>]*>(.*?)<\/section>/s', $body, $matches) === 1 ? $matches[1] : '';
$expect($status === 200 && str_contains($totalsCard, 'GBP ' . $gbpTotal) && str_contains($totalsCard, 'USD ' . $usdTotal), 'Expense summary combined amounts from different currencies.');
if ($claim) {
    $cleanup[] = ['DELETE FROM expense_claims WHERE id = ?', [$claim['id']]];
}

// Leave automation and sick-leave bridge.
$leaveTypeName = 'E2E study leave ' . $suffix;
$leaveTypeCode = 'E2E_' . strtoupper(substr($suffix, -6));
[$status] = $request('POST', '/leave/types', $adminSession, ['_csrf' => $adminCsrf, 'name' => $leaveTypeName, 'code' => $leaveTypeCode, 'annual_days' => '367', 'paid' => '1']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM leave_types WHERE name = ?', [$leaveTypeName]) === 0, 'Invalid leave allowance was stored.');
[$status] = $request('POST', '/leave/types', $adminSession, ['_csrf' => $adminCsrf, 'name' => $leaveTypeName, 'code' => $leaveTypeCode, 'annual_days' => '2.50', 'paid' => '1']);
$leaveTypeId = (int) $value('SELECT id FROM leave_types WHERE name = ?', [$leaveTypeName]);
$expect($status === 302 && $leaveTypeId > 0 && (float) $value('SELECT annual_days FROM leave_types WHERE id = ?', [$leaveTypeId]) === 2.5, 'Leave type did not persist its allowance.');
if ($leaveTypeId) {
    $cleanup[] = ['DELETE FROM leave_types WHERE id = ?', [$leaveTypeId]];
    $cleanup[] = ['DELETE FROM leave_allocations WHERE leave_type_id = ?', [$leaveTypeId]];
    $expect((float) $value('SELECT allocated_days FROM leave_allocations WHERE leave_type_id = ? AND employee_id = ? AND period_start = "2026-01-01"', [$leaveTypeId, $adminEmployee]) === 2.5, 'New leave type did not allocate its annual days.');
    [$status] = $request('POST', '/leave/types', $adminSession, ['_csrf' => $adminCsrf, 'name' => $leaveTypeName, 'code' => $leaveTypeCode, 'annual_days' => '2.50']);
    $expect($status === 302 && (int) $value('SELECT COUNT(*) FROM leave_types WHERE name = ?', [$leaveTypeName]) === 1, 'Duplicate leave type was stored.');
}
$otherManager = (int) $value('SELECT id FROM employees WHERE id NOT IN (?, ?) AND deleted_at IS NULL ORDER BY id LIMIT 1', [$adminEmployee, $colleagueEmployee]);
$managerRoleId = (int) $value('SELECT id FROM roles WHERE slug = "manager"');
if ($leaveTypeId && $otherManager > 0 && $managerRoleId > 0) {
    $hadManagerRole = (int) $value('SELECT COUNT(*) FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $managerRoleId]);
    if (!$hadManagerRole) {
        $execute('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$colleague['id'], $managerRoleId]);
        $cleanup[] = ['DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $managerRoleId]];
    }
    $originalManager = $value('SELECT manager_id FROM employees WHERE id = ?', [$adminEmployee]);
    $execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$otherManager, $adminEmployee]);
    $cleanup[] = ['UPDATE employees SET manager_id = ? WHERE id = ?', [$originalManager, $adminEmployee]];
    $handoffReason = 'E2E manager handoff ' . $suffix;
    [$status] = $request('POST', '/leave/request', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $adminEmployee, 'leave_type_id' => $leaveTypeId, 'start_date' => '2035-10-01', 'end_date' => '2035-10-03', 'reason' => $handoffReason]);
    $handoffLeaveId = (int) $value('SELECT id FROM leave_requests WHERE reason = ?', [$handoffReason]);
    $expect($status === 302 && $handoffLeaveId > 0 && $value('SELECT status FROM leave_requests WHERE id = ?', [$handoffLeaveId]) === 'pending_manager', 'Manager-handoff leave request failed.');
    if ($handoffLeaveId > 0) {
        $cleanup[] = ['DELETE FROM leave_requests WHERE id = ?', [$handoffLeaveId]];
        [$status, $body] = $request('GET', '/leave', $colleagueSession);
        $expect($status === 200 && preg_match('/name="id" value="' . $handoffLeaveId . '"(?:(?!<\/form>).)*Send to HR/s', $body) !== 1, 'Non-manager saw the manager leave action.');
        $execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$colleagueEmployee, $adminEmployee]);
        [$status, $body] = $request('GET', '/leave', $colleagueSession);
        $expect($status === 200 && preg_match('/name="id" value="' . $handoffLeaveId . '"(?:(?!<\/form>).)*Send to HR/s', $body) === 1, 'Current manager could not see the leave action.');
        [$status] = $request('POST', '/leave/approve', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $handoffLeaveId, 'decision' => 'approve']);
        $expect($status === 302 && $value('SELECT status FROM leave_requests WHERE id = ?', [$handoffLeaveId]) === 'pending_hr'
            && (int) $value('SELECT manager_id FROM leave_requests WHERE id = ?', [$handoffLeaveId]) === $otherManager, 'Current manager could not approve leave after reassignment.');
    }
    $execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$originalManager, $adminEmployee]);
    if (!$hadManagerRole) {
        $execute('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$colleague['id'], $managerRoleId]);
    }
}
[$status] = $request('GET', '/leave', $adminSession);
$expect($status === 200 && (int) $value('SELECT COUNT(*) FROM leave_allocations WHERE employee_id = ? AND period_start = "2026-01-01"', [$adminEmployee]) > 0, 'Annual leave allocation automation failed.');
$annualType = $row('SELECT id, auto_approve_max_days, auto_approve_annual_limit FROM leave_types WHERE annual_days > 0 ORDER BY id LIMIT 1');
$expect($annualType !== null, 'An annual leave type is required for automation checks.');
if ($annualType) {
    $cleanup[] = ['UPDATE leave_types SET auto_approve_max_days = ?, auto_approve_annual_limit = ? WHERE id = ?', [$annualType['auto_approve_max_days'], $annualType['auto_approve_annual_limit'], $annualType['id']]];
    $balanceUsed = $value('SELECT used_days FROM leave_allocations WHERE employee_id = ? AND leave_type_id = ? AND period_start = "2026-01-01"', [$reviewEmployee, $annualType['id']]);
    if ($balanceUsed !== false) {
        $cleanup[] = ['UPDATE leave_allocations SET used_days = ? WHERE employee_id = ? AND leave_type_id = ? AND period_start = "2026-01-01"', [$balanceUsed, $reviewEmployee, $annualType['id']]];
    }
    [$status] = $request('POST', '/leave/automation', $adminSession, ['_csrf' => $adminCsrf, 'leave_type_id' => $annualType['id'], 'auto_approve_max_days' => '1', 'auto_approve_annual_limit' => '365']);
    $expect($status === 302 && (float) $value('SELECT auto_approve_max_days FROM leave_types WHERE id = ?', [$annualType['id']]) === 1.0, 'Leave automation rule was not saved.');
    $autoReason = 'E2E auto-approved leave ' . $suffix;
    [$status] = $request('POST', '/leave/request', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $reviewEmployee, 'leave_type_id' => $annualType['id'], 'start_date' => '2026-11-17', 'end_date' => '2026-11-17', 'reason' => $autoReason]);
    $autoLeaveId = (int) $value('SELECT id FROM leave_requests WHERE reason = ?', [$autoReason]);
    $expect($status === 302 && $autoLeaveId > 0 && $value('SELECT status FROM leave_requests WHERE id = ?', [$autoLeaveId]) === 'approved', 'Eligible leave was not auto-approved.');
    $cleanup[] = ['DELETE FROM leave_requests WHERE id = ?', [$autoLeaveId]];
    $thresholdReason = 'E2E threshold leave ' . $suffix;
    [$status] = $request('POST', '/leave/request', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $reviewEmployee, 'leave_type_id' => $annualType['id'], 'start_date' => '2026-11-24', 'end_date' => '2026-11-25', 'reason' => $thresholdReason]);
    $thresholdLeaveId = (int) $value('SELECT id FROM leave_requests WHERE reason = ?', [$thresholdReason]);
    $expect($status === 302 && $thresholdLeaveId > 0 && $value('SELECT status FROM leave_requests WHERE id = ?', [$thresholdLeaveId]) === 'pending_manager', 'Leave above the automation threshold bypassed approval.');
    $cleanup[] = ['DELETE FROM leave_requests WHERE id = ?', [$thresholdLeaveId]];
}
if ($leaveTypeId) {
    [$status] = $request('POST', '/leave/automation', $adminSession, ['_csrf' => $adminCsrf, 'leave_type_id' => $leaveTypeId, 'auto_approve_max_days' => '2', 'auto_approve_annual_limit' => '2']);
    $expect($status === 302, 'Cross-year leave automation rule failed.');
    $priorReason = 'E2E prior-year leave ' . $suffix;
    [$status] = $request('POST', '/leave/request', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $reviewEmployee, 'leave_type_id' => $leaveTypeId, 'start_date' => '2031-10-10', 'end_date' => '2031-10-10', 'reason' => $priorReason]);
    $priorLeaveId = (int) $value('SELECT id FROM leave_requests WHERE reason = ?', [$priorReason]);
    $expect($status === 302 && $priorLeaveId > 0 && $value('SELECT status FROM leave_requests WHERE id = ?', [$priorLeaveId]) === 'approved', 'One-day leave did not auto-approve.');
    $cleanup[] = ['DELETE FROM leave_requests WHERE id = ?', [$priorLeaveId]];
    $crossYearReason = 'E2E cross-year leave ' . $suffix;
    [$status] = $request('POST', '/leave/request', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $reviewEmployee, 'leave_type_id' => $leaveTypeId, 'start_date' => '2031-12-31', 'end_date' => '2032-01-01', 'reason' => $crossYearReason]);
    $crossYearLeaveId = (int) $value('SELECT id FROM leave_requests WHERE reason = ?', [$crossYearReason]);
    $expect($status === 302 && $crossYearLeaveId > 0 && $value('SELECT status FROM leave_requests WHERE id = ?', [$crossYearLeaveId]) === 'approved'
        && (float) $value('SELECT used_days FROM leave_allocations WHERE employee_id = ? AND leave_type_id = ? AND period_start = "2031-01-01"', [$reviewEmployee, $leaveTypeId]) === 2.0
        && (float) $value('SELECT used_days FROM leave_allocations WHERE employee_id = ? AND leave_type_id = ? AND period_start = "2032-01-01"', [$reviewEmployee, $leaveTypeId]) === 1.0,
        'Cross-year leave did not split auto-approval and balance usage by year.');
    $cleanup[] = ['DELETE FROM leave_requests WHERE id = ?', [$crossYearLeaveId]];
    $overlongReason = 'E2E overlong leave ' . $suffix;
    [$status] = $request('POST', '/leave/request', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $reviewEmployee, 'leave_type_id' => $leaveTypeId, 'start_date' => '2033-01-01', 'end_date' => '2034-01-02', 'reason' => $overlongReason]);
    $expect($status === 302 && (int) $value('SELECT COUNT(*) FROM leave_requests WHERE reason = ?', [$overlongReason]) === 0, 'Leave request above 366 days was accepted.');
}
$sickTypeId = (int) $value('SELECT id FROM leave_types WHERE code = "SL" LIMIT 1');
[$status] = $request('POST', '/leave/request', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => $reviewEmployee, 'leave_type_id' => $sickTypeId, 'start_date' => '2026-12-21', 'end_date' => '2026-12-22', 'reason' => 'E2E approved sickness ' . $suffix]);
$leaveId = (int) $value('SELECT id FROM leave_requests WHERE reason = ?', ['E2E approved sickness ' . $suffix]);
$expect($status === 302 && $leaveId > 0, 'Sick leave request failed.');
$cleanup[] = ['DELETE FROM leave_requests WHERE id = ?', [$leaveId]];
[$status] = $request('POST', '/leave/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $leaveId, 'decision' => 'approve']);
$expect($status === 302 && $value('SELECT status FROM leave_requests WHERE id = ?', [$leaveId]) === 'pending_hr', 'Sick leave did not advance from manager to HR review.');
[$status] = $request('POST', '/leave/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $leaveId, 'decision' => 'approve']);
$sickBridgeId = (int) $value('SELECT id FROM sickness_records WHERE employee_id = ? AND start_date = "2026-12-21"', [$reviewEmployee]);
$expect($status === 302 && $sickBridgeId > 0, 'Approved sick leave did not feed sickness records.');
$cleanup[] = ['DELETE FROM sickness_records WHERE id = ?', [$sickBridgeId]];

// API tokens: controller lifecycle plus scoped Bearer access.
$tokenName = 'E2E token ' . $suffix;
[$status] = $request('POST', '/integrations/api-tokens', $adminSession, ['_csrf' => $adminCsrf, 'name' => $tokenName, 'scopes' => ['employees:read']]);
$tokenId = (int) $value('SELECT id FROM api_tokens WHERE name = ?', [$tokenName]);
$expect($status === 302 && $tokenId > 0 && strlen((string) $value('SELECT token_hash FROM api_tokens WHERE id = ?', [$tokenId])) === 64, 'API token creation and hashing failed.');
$cleanup[] = ['DELETE FROM api_tokens WHERE id = ?', [$tokenId]];
[$status] = $request('POST', '/integrations/api-tokens/revoke', $adminSession, ['_csrf' => $adminCsrf, 'id' => $tokenId]);
$expect($status === 302 && $value('SELECT revoked_at FROM api_tokens WHERE id = ?', [$tokenId]) !== null, 'API token revocation failed.');
$plainToken = 'openhr_' . bin2hex(random_bytes(24));
$execute('INSERT INTO api_tokens (name, token_prefix, token_hash, scopes, created_by, created_at) VALUES (?, ?, ?, "employees:read", ?, NOW())', ['E2E direct token ' . $suffix, substr($plainToken, 0, 14), hash('sha256', $plainToken), $admin['id']]);
$directTokenId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM api_tokens WHERE id = ?', [$directTokenId]];
[$status, $body, $type] = $request('GET', '/api/v1/employees', null, [], false, ['Authorization: Bearer ' . $plainToken]);
$json = json_decode($body, true);
$expect($status === 200 && str_contains($type, 'application/json') && is_array($json['data'] ?? null), 'Scoped employee API access failed.');
[$status] = $request('GET', '/api/v1/leave', null, [], false, ['Authorization: Bearer ' . $plainToken]);
$expect($status === 403, 'API token accessed an endpoint outside its scope.');
$previousAdminStatus = (string) $value('SELECT status FROM users WHERE id = ?', [$admin['id']]);
$execute('UPDATE users SET status = "inactive" WHERE id = ?', [$admin['id']]);
$cleanup[] = ['UPDATE users SET status = ? WHERE id = ?', [$previousAdminStatus, $admin['id']]];
[$status] = $request('GET', '/api/v1/employees', null, [], false, ['Authorization: Bearer ' . $plainToken]);
$expect($status === 401, 'A deactivated token creator retained API access.');
$execute('UPDATE users SET status = ? WHERE id = ?', [$previousAdminStatus, $admin['id']]);

$execute('INSERT INTO users (name, email, password_hash, status, created_at) VALUES (?, ?, ?, "active", NOW())', ['E2E token creator', 'api-token-creator-' . $suffix . '@example.test', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
$tokenCreatorId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM users WHERE id = ?', [$tokenCreatorId]];
$companyAdminRoleId = (int) $value('SELECT id FROM roles WHERE slug = "company_admin"');
$execute('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$tokenCreatorId, $companyAdminRoleId]);
$demotionToken = 'openhr_' . bin2hex(random_bytes(24));
$execute('INSERT INTO api_tokens (name, token_prefix, token_hash, scopes, created_by, created_at) VALUES (?, ?, ?, "employees:read", ?, NOW())', ['E2E demotion token ' . $suffix, substr($demotionToken, 0, 14), hash('sha256', $demotionToken), $tokenCreatorId]);
$demotionTokenId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM api_tokens WHERE id = ?', [$demotionTokenId]];
[$status] = $request('GET', '/api/v1/employees', null, [], false, ['Authorization: Bearer ' . $demotionToken]);
$expect($status === 200, 'An authorised token creator could not access the API.');
$execute('DELETE FROM user_roles WHERE user_id = ?', [$tokenCreatorId]);
$employeeRoleId = (int) $value('SELECT id FROM roles WHERE slug = "employee"');
$execute('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$tokenCreatorId, $employeeRoleId]);
[$status] = $request('GET', '/api/v1/employees', null, [], false, ['Authorization: Bearer ' . $demotionToken]);
$expect($status === 401, 'A token creator retained API access after role demotion.');
$execute('DELETE FROM user_roles WHERE user_id = ?', [$tokenCreatorId]);
$execute('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$tokenCreatorId, $companyAdminRoleId]);
[$status] = $request('GET', '/api/v1/employees', null, [], false, ['Authorization: Bearer ' . $demotionToken]);
$expect($status === 200, 'A token did not resume after its creator regained manage_settings access.');

// Private Right to Work PDFs: owner/HR access, cross-user denial, integrity, and direct-path denial.
$rtwPdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";
$rtwRelative = 'storage/uploads/rtw/' . date('Y/m') . '/e2e-' . bin2hex(random_bytes(8)) . '.pdf';
$rtwAbsolute = \App\Services\PrivateStorage::path($root, $rtwRelative);
if (!is_dir(dirname($rtwAbsolute)) && !mkdir(dirname($rtwAbsolute), 0750, true) && !is_dir(dirname($rtwAbsolute))) {
    throw new RuntimeException('Unable to create the private RTW test directory.');
}
$files[] = $rtwRelative;
if (file_put_contents($rtwAbsolute, $rtwPdf) !== strlen($rtwPdf)) {
    throw new RuntimeException('Unable to write the private RTW test PDF.');
}
$execute('INSERT INTO rtw_checks (employee_id, check_type, status, pdf_path, pdf_sha256, created_at) VALUES (?, "rtw", "accepted", ?, ?, NOW())', [$colleagueEmployee, $rtwRelative, hash('sha256', $rtwPdf)]);
$rtwCheckId = (int) $pdo->lastInsertId();
$cleanup[] = ['DELETE FROM rtw_checks WHERE id = ?', [$rtwCheckId]];
[$status, $body, $type] = $request('GET', '/right-to-work/pdf/' . $rtwCheckId, $colleagueSession);
$expect($status === 200 && str_contains($type, 'application/pdf') && $body === $rtwPdf, 'Employee could not download their own RTW PDF.');
[$status, $body] = $request('GET', '/right-to-work/pdf/' . $rtwCheckId, $adminSession);
$expect($status === 200 && $body === $rtwPdf, 'HR administrator could not download an employee RTW PDF.');
$outsider = $row('SELECT id FROM users WHERE email = "noah.chen@example.com" AND status = "active"');
$expect($outsider !== null, 'An unrelated staff account is required for the RTW access check.');
if ($outsider) {
    [$outsiderSession] = $makeSession((int) $outsider['id']);
    [$status, $body] = $request('GET', '/right-to-work/pdf/' . $rtwCheckId, $outsiderSession);
    $expect($status === 403 && !str_starts_with($body, '%PDF-'), 'Unrelated staff downloaded another employee RTW PDF.');
}
[$status] = $request('GET', '/right-to-work/pdf/' . $rtwCheckId);
$expect($status === 302, 'An anonymous visitor reached a private RTW PDF.');
$execute('UPDATE rtw_checks SET pdf_path = "README.md" WHERE id = ?', [$rtwCheckId]);
[$status] = $request('GET', '/right-to-work/pdf/' . $rtwCheckId, $adminSession);
$expect($status === 404, 'A Right to Work PDF path escaped its private directory.');
$execute('UPDATE rtw_checks SET pdf_path = ? WHERE id = ?', [$rtwRelative, $rtwCheckId]);
[$status] = $request('GET', '/' . $rtwRelative);
$expect(in_array($status, [403, 404], true), 'A private RTW PDF was served directly by the local web router.');
file_put_contents($rtwAbsolute, $rtwPdf . 'tampered');
[$status] = $request('GET', '/right-to-work/pdf/' . $rtwCheckId, $adminSession);
$expect($status === 404, 'A tampered RTW PDF passed its integrity check.');

// RTW HTTP actions use an invalid provider domain and no key: no provider call or email can leave this fixture.
$rtwSettings = $row('SELECT provider_name, api_base_url, api_key_encrypted, app_base_url, monthly_limit, external_used_month, external_used_count, updated_at FROM rtw_settings WHERE id = 1');
$expect($rtwSettings !== null, 'RTW settings are required for HTTP action checks.');
if ($rtwSettings) {
    $cleanup[] = ['UPDATE rtw_settings SET provider_name = ?, api_base_url = ?, api_key_encrypted = ?, app_base_url = ?, monthly_limit = ?, external_used_month = ?, external_used_count = ?, updated_at = ? WHERE id = 1', array_values($rtwSettings)];
    [$status] = $request('POST', '/right-to-work/settings', $adminSession, [
        '_csrf' => $adminCsrf, 'provider_name' => 'E2E local provider', 'api_base_url' => 'https://example.invalid',
        'app_base_url' => $baseUrl, 'monthly_limit' => '10', 'external_used_count' => '0', 'clear_api_key' => '1',
    ]);
    $expect($status === 302 && $value('SELECT provider_name FROM rtw_settings WHERE id = 1') === 'E2E local provider'
        && $value('SELECT api_key_encrypted FROM rtw_settings WHERE id = 1') === null, 'RTW settings were not saved without a provider key.');
    [$status] = $request('POST', '/right-to-work/settings', $colleagueSession, ['_csrf' => $colleagueCsrf, 'provider_name' => 'unauthorised']);
    $expect($status === 403, 'An employee changed RTW provider settings.');

    $beforeCheckId = (int) $value('SELECT COALESCE(MAX(id), 0) FROM rtw_checks');
    [$status] = $request('POST', '/right-to-work/submit', $colleagueSession, [
        '_csrf' => $colleagueCsrf, 'own_submission' => '1', 'employee_id' => $adminEmployee,
        'check_type' => 'rtw', 'share_code' => 'W1234567', 'code_issued_on' => date('Y-m-d', strtotime('-1 day')),
    ]);
    $queuedCheck = $row('SELECT id, employee_id, status FROM rtw_checks WHERE id > ? ORDER BY id DESC LIMIT 1', [$beforeCheckId]);
    $expect($status === 302 && $queuedCheck !== null && (int) $queuedCheck['employee_id'] === $colleagueEmployee
        && $queuedCheck['status'] === 'queued', 'Employee RTW submission was not confined to their own record.');
    [$status] = $request('POST', '/right-to-work/submit', $colleagueSession, [
        '_csrf' => $colleagueCsrf, 'check_type' => 'immigration', 'share_code' => 'S1234567',
        'code_issued_on' => date('Y-m-d', strtotime('-1 day')),
    ]);
    $expect($status === 403 && (int) $value('SELECT COALESCE(MAX(id), 0) FROM rtw_checks') === (int) ($queuedCheck['id'] ?? $beforeCheckId), 'Employee submitted an HR-only immigration check.');
    if ($queuedCheck) {
        $cleanup[] = ['DELETE FROM rtw_checks WHERE id = ?', [$queuedCheck['id']]];
        $execute('UPDATE rtw_checks SET status = "needs_attention" WHERE id = ?', [$queuedCheck['id']]);
        [$status] = $request('POST', '/right-to-work/retry', $adminSession, ['_csrf' => $adminCsrf, 'id' => $queuedCheck['id']]);
        $expect($status === 302 && $value('SELECT status FROM rtw_checks WHERE id = ?', [$queuedCheck['id']]) === 'queued', 'HR could not requeue an eligible RTW check.');
        [$status] = $request('POST', '/right-to-work/retry', $colleagueSession, ['_csrf' => $colleagueCsrf, 'id' => $queuedCheck['id']]);
        $expect($status === 403 && $value('SELECT status FROM rtw_checks WHERE id = ?', [$queuedCheck['id']]) === 'queued', 'An employee requeued an RTW check.');
    }
    $remindersBefore = (int) $value('SELECT COUNT(*) FROM rtw_reminders');
    [$status] = $request('POST', '/right-to-work/send-requests', $adminSession, ['_csrf' => $adminCsrf]);
    $expect($status === 302 && (int) $value('SELECT COUNT(*) FROM rtw_reminders') === $remindersBefore, 'RTW reminders ran without a provider key.');
}

[$logoutSession, $logoutCsrf] = $makeSession((int) $colleague['id']);
[$status] = $request('POST', '/logout', $logoutSession, ['_csrf' => $logoutCsrf]);
$expect($status === 302, 'Valid logout did not redirect.');
[$status] = $request('GET', '/profile', $logoutSession);
$expect($status === 302, 'Logged-out session still accessed the profile.');

if ($failures) {
    fwrite(STDERR, "Feature workflow checks failed ({$checks} checks):\n- " . implode("\n- ", array_values(array_unique($failures))) . "\n");
    exit(1);
}

echo "Feature workflow checks passed ({$checks} checks).\n";
