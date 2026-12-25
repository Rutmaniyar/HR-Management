<?php

declare(strict_types=1);

if (($argv[1] ?? '') !== '--mutate-test-data') {
    fwrite(STDERR, "This test exercises real workflows. Re-run with --mutate-test-data against a disposable database.\n");
    exit(2);
}

$root = dirname(__DIR__);
$baseUrl = rtrim((string) ($argv[2] ?? 'http://127.0.0.1:8000'), '/');
$userAgent = 'OpenHR-Workflow-E2E/1.0';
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
$createdFiles = [];
$temporaryFiles = [];
$suffix = date('YmdHis') . bin2hex(random_bytes(2));

$expect = static function (bool $condition, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$condition) {
        $failures[] = $message;
    }
};
$value = static function (string $sql, array $params = []) use ($pdo): mixed {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
};
$row = static function (string $sql, array $params = []) use ($pdo): ?array {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $result = $statement->fetch();
    return $result === false ? null : $result;
};
$execute = static function (string $sql, array $params = []) use ($pdo): void {
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
};

$sessionDir = $root . '/storage/sessions';
if (!is_dir($sessionDir) && !mkdir($sessionDir, 0775, true) && !is_dir($sessionDir)) {
    throw new RuntimeException('Unable to create the local test session directory.');
}
session_save_path($sessionDir);
session_name('hr_system_session');
ini_set('session.use_strict_mode', '0');

$makeSession = static function (?int $userId = null) use ($userAgent, $value, &$sessions): array {
    $sessionId = 'workflow' . bin2hex(random_bytes(12));
    $csrf = bin2hex(random_bytes(32));
    session_id($sessionId);
    session_start();
    $_SESSION = [
        '_csrf' => $csrf,
        '_fingerprint' => hash('sha256', $userAgent),
        '_last_activity' => time(),
        '_created' => time(),
    ];
    if ($userId !== null) {
        $_SESSION['user_id'] = $userId;
        $_SESSION['auth_version'] = (int) $value('SELECT auth_version FROM users WHERE id = ?', [$userId]);
    }
    session_write_close();
    $sessions[] = $sessionId;
    return [$sessionId, $csrf];
};

$request = static function (string $method, string $path, ?string $sessionId = null, array $data = [], bool $multipart = false) use ($baseUrl, $userAgent): array {
    $curl = curl_init($baseUrl . $path);
    $headers = ['Accept: text/html, text/csv;q=0.9, */*;q=0.8'];
    if ($sessionId !== null) {
        $headers[] = 'Cookie: hr_system_session=' . $sessionId;
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => $userAgent,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($method === 'POST') {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $multipart ? $data : http_build_query($data));
    }
    $rotated = null;
    curl_setopt($curl, CURLOPT_HEADERFUNCTION, static function ($curl, string $header) use (&$rotated): int {
        if (preg_match('/^Set-Cookie: hr_system_session=([a-z0-9,-]+)/i', $header, $match)) {
            $rotated = $match[1];
        }
        return strlen($header);
    });
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $contentType = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    $error = curl_error($curl);
    return [$status, is_string($body) ? $body : '', $contentType, $error, $rotated];
};

register_shutdown_function(static function () use (&$sessions, &$createdFiles, &$temporaryFiles, $sessionDir, $root): void {
    foreach ($sessions as $sessionId) {
        $sessionFile = $sessionDir . '/sess_' . $sessionId;
        if (is_file($sessionFile)) {
            @unlink($sessionFile);
        }
    }
    foreach ($createdFiles as $relativePath) {
        $absolutePath = $root . '/' . ltrim(str_replace('\\', '/', $relativePath), '/');
        if (is_file($absolutePath)) {
            @unlink($absolutePath);
        }
    }
    foreach ($temporaryFiles as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
});

$admin = $row('SELECT u.id, e.id AS employee_id, u.name, u.email, u.password_hash FROM users u LEFT JOIN employees e ON e.user_id = u.id WHERE u.email = ?', ['admin@openhr.test']);
$expect($admin !== null, 'Admin test account is missing.');
if (!$admin) {
    fwrite(STDERR, "Workflow checks cannot run without the local admin account.\n");
    exit(1);
}
[$adminSession, $adminCsrf] = $makeSession((int) $admin['id']);
[$publicSession, $publicCsrf] = $makeSession();

// Public authentication failure and generic password-reset response.
$loginAttempts = (int) $value('SELECT COUNT(*) FROM login_attempts');
[$status] = $request('POST', '/login', $publicSession, ['_csrf' => $publicCsrf, 'email' => 'nobody@example.invalid', 'password' => 'wrong']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM login_attempts') === $loginAttempts + 1, 'Invalid login was not safely recorded and redirected.');
$resetCount = (int) $value('SELECT COUNT(*) FROM password_resets');
[$status] = $request('POST', '/password/forgot', $publicSession, ['_csrf' => $publicCsrf, 'email' => 'nobody@example.invalid']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM password_resets') === $resetCount, 'Unknown-account password reset leaked or created state.');

// Profile validation and save.
[$status] = $request('POST', '/profile', $adminSession, ['_csrf' => $adminCsrf, 'name' => '', 'email' => 'bad']);
$expect($status === 302 && $value('SELECT name FROM users WHERE id = ?', [$admin['id']]) === $admin['name'], 'Invalid profile data changed the account.');
$adminTestName = 'Admin 🧪 ' . $suffix;
[$status] = $request('POST', '/profile', $adminSession, ['_csrf' => $adminCsrf, 'name' => $adminTestName, 'email' => $admin['email']]);
$expect($status === 302 && $value('SELECT name FROM users WHERE id = ?', [$admin['id']]) === $adminTestName, 'Valid profile update failed.');
[$status] = $request('POST', '/profile/password', $adminSession, [
    '_csrf' => $adminCsrf,
    'current_password' => 'definitely-wrong',
    'password' => 'StrongLocal123!',
    'password_confirmation' => 'StrongLocal123!',
]);
$expect($status === 302 && $value('SELECT password_hash FROM users WHERE id = ?', [$admin['id']]) === $admin['password_hash'], 'Rejected password change altered the password hash.');

// Employee create, edit, login settings, self-service, and reset-password workflow.
$employeeCount = (int) $value('SELECT COUNT(*) FROM employees');
[$status] = $request('POST', '/employees', $adminSession, ['_csrf' => $adminCsrf, 'employee_number' => '', 'legal_name' => '']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM employees') === $employeeCount, 'Invalid employee creation inserted a row.');
$employeeNumber = 'E2E-' . $suffix;
$employeeEmail = 'e2e-' . strtolower($suffix) . '@example.test';
$initialPassword = 'Init-' . bin2hex(random_bytes(6)) . 'aA1!';
[$status] = $request('POST', '/employees', $adminSession, [
    '_csrf' => $adminCsrf,
    'employee_number' => $employeeNumber,
    'legal_name' => 'مرحبا Test 🧪',
    'work_email' => $employeeEmail,
    'work_phone' => '+44 7700 900123',
    'department_id' => '',
    'branch_id' => '',
    'designation_id' => '',
    'employment_type' => 'Full-time',
    'manager_id' => (string) $admin['employee_id'],
    'joining_date' => '2026-09-25',
    'employment_status' => 'onboarding',
    'birthday' => '1995-02-28',
    'rtw_evidence_route' => 'manual',
    'create_user' => '1',
    'password' => $initialPassword,
]);
$createdEmployee = $row('SELECT id, user_id FROM employees WHERE employee_number = ?', [$employeeNumber]);
$expect($status === 302 && $createdEmployee !== null && (int) $value('SELECT COUNT(*) FROM employees') === $employeeCount + 1, 'Valid Unicode employee creation failed.');
if (!$createdEmployee) {
    fwrite(STDERR, "Workflow checks stopped because the test employee was not created.\n");
    exit(1);
}
$employeeId = (int) $createdEmployee['id'];
$employeeUserId = (int) $createdEmployee['user_id'];
$expect($value('SELECT status FROM rtw_checks WHERE employee_id = ? AND check_type = "manual" ORDER BY id DESC LIMIT 1', [$employeeId]) === 'needs_attention', 'New manual-route hire did not request evidence.');

$manualFile = tempnam(sys_get_temp_dir(), 'openhr-rtw-');
file_put_contents($manualFile, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));
$temporaryFiles[] = $manualFile;
[$status] = $request('POST', '/right-to-work/manual', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'checked_on' => date('Y-m-d'),
    'permission_expires_on' => '', 'evidence' => new CURLFile($manualFile, 'image/png', 'rtw-evidence.png'),
], true);
$manualEvidence = $row('SELECT c.status, d.id AS document_id, d.file_path FROM rtw_checks c LEFT JOIN employee_documents d ON d.id = c.evidence_document_id WHERE c.employee_id = ? AND c.check_type = "manual" ORDER BY c.id DESC LIMIT 1', [$employeeId]);
$expect($status === 302 && ($manualEvidence['status'] ?? null) === 'manual_recorded' && !empty($manualEvidence['file_path']), 'Manual Right to Work upload failed.');
if (!empty($manualEvidence['file_path'])) {
    $createdFiles[] = $manualEvidence['file_path'];
}

[$status] = $request('POST', '/employees', $adminSession, [
    '_csrf' => $adminCsrf,
    'employee_number' => $employeeNumber,
    'legal_name' => 'Duplicate employee',
    'work_email' => $employeeEmail,
    'employment_status' => 'active',
]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM employees WHERE employee_number = ?', [$employeeNumber]) === 1, 'Duplicate employee creation changed state or crashed.');

[$status] = $request('POST', '/employees/' . $employeeId . '/work', $adminSession, [
    '_csrf' => $adminCsrf,
    'change_reason' => 'Employee correction',
    'legal_name' => 'مرحبا Updated 🧪',
    'work_email' => $employeeEmail,
    'work_phone' => '+44 7700 900124',
    'department_id' => '',
    'branch_id' => '',
    'designation_id' => '',
    'employment_type' => 'Full-time',
    'manager_id' => (string) $admin['employee_id'],
    'joining_date' => '2026-09-25',
    'employment_status' => 'active',
    'onboarding_status' => 'complete',
]);
$expect($status === 302 && $value('SELECT legal_name FROM employees WHERE id = ?', [$employeeId]) === 'مرحبا Updated 🧪', 'Employee work-profile update failed.');

$addressCount = (int) $value('SELECT COUNT(*) FROM employee_addresses WHERE employee_id = ?', [$employeeId]);
[$status] = $request('POST', '/employees/' . $employeeId . '/personal', $adminSession, [
    '_csrf' => $adminCsrf, 'work_permit_expiry_date' => 'not-a-date',
]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM employee_addresses WHERE employee_id = ?', [$employeeId]) === $addressCount, 'Invalid personal date changed the profile instead of rolling back.');

[$status] = $request('POST', '/employees/' . $employeeId . '/personal', $adminSession, [
    '_csrf' => $adminCsrf,
    'birthday' => '1995-02-28', 'show_birthday' => '1', 'place_of_birth' => 'London', 'country_of_birth' => 'United Kingdom',
    'gender' => 'Prefer not to say', 'marital_status' => 'Single', 'spouse_legal_name' => '', 'spouse_birthdate' => '', 'dependent_children' => '',
    'personal_email' => 'personal-' . strtolower($suffix) . '@example.test', 'personal_phone' => '+44 7700 900125',
    'bank_account_reference' => 'TEST-' . $suffix, 'emergency_contact_name' => 'Emergency Contact',
    'emergency_contact_phone' => '+44 7700 900126', 'emergency_contact_relationship' => 'Friend',
    'address_line1' => '1 Test Street', 'address_line2' => '', 'city' => 'London', 'state_county' => 'Greater London',
    'postcode' => 'SW1A 1AA', 'country' => 'United Kingdom', 'home_work_distance' => '4.5',
    'nationality' => 'United Kingdom', 'identification_number' => 'TEST-ID', 'social_security_number' => 'TEST-SS',
    'passport_number' => 'TEST-PASS', 'passport_expiry_date' => '2030-01-01', 'visa_number' => '',
    'work_permit_number' => '', 'work_permit_expiry_date' => '', 'certificate_level' => 'Degree',
    'field_of_study' => 'Testing', 'institution' => 'Local Test University', 'graduation_year' => '2018',
]);
$expect($status === 302 && $value('SELECT city FROM employee_addresses WHERE employee_id = ? AND address_type = "home"', [$employeeId]) === 'London', "Employee personal-profile update failed (HTTP {$status}).");

[$status] = $request('POST', '/employees/' . $employeeId . '/payroll', $adminSession, [
    '_csrf' => $adminCsrf, 'contract_status' => 'active', 'wage' => '5432.10', 'employee_type' => 'employee',
    'contract_type' => 'permanent', 'pay_category' => 'salary', 'working_hours' => '37.5', 'work_schedule' => 'Monday-Friday',
    'pay_frequency' => 'monthly', 'salary_structure' => 'Standard', 'tax_code' => 'TEST',
    'social_security_number' => 'TEST-SS', 'bank_payment_details' => 'TEST ONLY', 'pension_benefits_information' => 'TEST ONLY',
]);
$expect($status === 302 && (float) $value('SELECT wage FROM employee_payroll_details WHERE employee_id = ?', [$employeeId]) === 5432.10, 'Employee payroll-profile update failed.');

$employeeRoleId = (int) $value('SELECT id FROM roles WHERE slug = "employee"');
[$status] = $request('POST', '/employees/' . $employeeId . '/settings', $adminSession, [
    '_csrf' => $adminCsrf, 'email' => $employeeEmail, 'status' => 'active', 'password' => '', 'roles' => [$employeeRoleId],
]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM user_roles WHERE user_id = ? AND role_id = ?', [$employeeUserId, $employeeRoleId]) === 1, 'Employee user-role update failed.');

[$employeeSession, $employeeCsrf] = $makeSession($employeeUserId);
if (!empty($manualEvidence['document_id'])) {
    [$status, $body, $type] = $request('GET', '/documents/download?id=' . $manualEvidence['document_id'], $employeeSession);
    $expect($status === 200 && str_starts_with($type, 'image/png') && $body !== '', 'Employee could not download their own manual RTW evidence.');
    $outsider = $row('SELECT id FROM users WHERE email = "noah.chen@example.com" AND status = "active"');
    $expect($outsider !== null, 'Unrelated manager is required for the document access check.');
    if ($outsider) {
        [$outsiderSession] = $makeSession((int) $outsider['id']);
        [$status] = $request('GET', '/documents/download?id=' . $manualEvidence['document_id'], $outsiderSession);
        $expect($status === 403, 'Unrelated manager downloaded an employee document.');
    }
    [$status] = $request('GET', '/' . $manualEvidence['file_path']);
    $expect(in_array($status, [403, 404], true), 'Private employee evidence was served directly.');
}
[$status] = $request('POST', '/self-service/personal', $employeeSession, [
    '_csrf' => $employeeCsrf, 'show_birthday' => '1', 'personal_email' => 'self-' . strtolower($suffix) . '@example.test',
    'personal_phone' => '+44 7700 900127', 'emergency_contact_name' => 'Self Service Contact',
    'emergency_contact_phone' => '+44 7700 900128', 'emergency_contact_relationship' => 'Friend',
    'address_line1' => '2 Self Service Road', 'address_line2' => '', 'city' => 'Bristol', 'state_county' => 'Bristol',
    'postcode' => 'BS1 1AA', 'country' => 'United Kingdom', 'home_work_distance' => '2.5',
]);
$expect($status === 302 && $value('SELECT city FROM employee_addresses WHERE employee_id = ? AND address_type = "home"', [$employeeId]) === 'Bristol', 'Self-service personal update failed.');
[$status] = $request('POST', '/self-service/personal', $employeeSession, ['_csrf' => $employeeCsrf, 'show_birthday' => '1']);
$expect($status === 302
    && $value('SELECT personal_email FROM employee_contact_details WHERE employee_id = ?', [$employeeId]) === 'self-' . strtolower($suffix) . '@example.test'
    && $value('SELECT city FROM employee_addresses WHERE employee_id = ? AND address_type = "home"', [$employeeId]) === 'Bristol', 'A partial self-service update failed or erased existing details.');

$profilePassword = 'Profile-' . bin2hex(random_bytes(6)) . 'aA1!';
$execute('INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())', [$employeeEmail, hash('sha256', bin2hex(random_bytes(32)))]);
$profileResetId = (int) $pdo->lastInsertId();
$beforePasswordVersion = (int) $value('SELECT auth_version FROM users WHERE id = ?', [$employeeUserId]);
[$otherProfileSession] = $makeSession($employeeUserId);
[$status, , , , $rotated] = $request('POST', '/profile/password', $employeeSession, [
    '_csrf' => $employeeCsrf,
    'current_password' => $initialPassword,
    'password' => $profilePassword,
    'password_confirmation' => $profilePassword,
]);
$expect($status === 302 && password_verify($profilePassword, (string) $value('SELECT password_hash FROM users WHERE id = ?', [$employeeUserId])), 'Valid password change failed.');
$expect((int) $value('SELECT auth_version FROM users WHERE id = ?', [$employeeUserId]) === $beforePasswordVersion + 1, 'Password change did not advance the session version.');
$expect($rotated && $rotated !== $employeeSession, 'The current session ID was not rotated.');
[$oldStatus] = $request('GET', '/profile', $employeeSession);
$expect($oldStatus === 302, 'Previous session ID still grants access.');
$employeeSession = $rotated;
$sessions[] = $employeeSession;
[$status, $profileBody] = $request('GET', '/profile', $employeeSession);
preg_match('/name="_csrf" value="([^"]+)"/', $profileBody, $csrfMatch);
$employeeCsrf = $csrfMatch[1] ?? '';
$expect($status === 200, 'Changing browser was signed out after its own password change.');
[$status] = $request('GET', '/profile', $otherProfileSession);
$expect($status === 302, 'Another browser stayed signed in after password change.');
$expect($value('SELECT used_at FROM password_resets WHERE id = ?', [$profileResetId]) !== null, 'Profile password change left a reset link valid.');
$execute('DELETE FROM password_resets WHERE id = ?', [$profileResetId]);
$profileName = (string) $value('SELECT name FROM users WHERE id = ?', [$employeeUserId]);
$aliasEmail = 'alias-' . $employeeEmail;
$execute('INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())', [$employeeEmail, hash('sha256', bin2hex(random_bytes(32)))]);
$oldEmailResetId = (int) $pdo->lastInsertId();
[$status] = $request('POST', '/profile', $employeeSession, ['_csrf' => $employeeCsrf, 'name' => $profileName, 'email' => $aliasEmail]);
$expect($status === 302 && $value('SELECT email FROM users WHERE id = ?', [$employeeUserId]) === $employeeEmail
    && $value('SELECT used_at FROM password_resets WHERE id = ?', [$oldEmailResetId]) === null, 'Display name editing changed the sign-in email or reset links.');
[$status] = $request('POST', '/profile/security', $employeeSession, ['_csrf'=>$employeeCsrf,'action'=>'email','new_email'=>$aliasEmail,'current_password'=>'incorrect']);
$expect($status === 302 && $value('SELECT email FROM users WHERE id = ?', [$employeeUserId]) === $employeeEmail, 'Email change bypassed reauthentication.');
[$status] = $request('POST', '/profile', $employeeSession, ['_csrf' => $employeeCsrf, 'name' => $profileName, 'email' => $employeeEmail]);
$expect($status === 302 && $value('SELECT email FROM users WHERE id = ?', [$employeeUserId]) === $employeeEmail, 'Email change fixture could not restore the employee address.');
$execute('DELETE FROM password_resets WHERE id = ?', [$oldEmailResetId]);

$resetToken = bin2hex(random_bytes(32));
$otherResetToken = bin2hex(random_bytes(32));
$execute('INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())', [$employeeEmail, hash('sha256', $resetToken)]);
$execute('INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())', [$employeeEmail, hash('sha256', $otherResetToken)]);
[$status] = $request('GET', '/password/reset?email=' . urlencode($employeeEmail) . '&token=' . urlencode($resetToken));
$expect($status === 200, 'Valid reset link did not render.');
[$status] = $request('POST', '/password/reset', $publicSession, [
    '_csrf' => $publicCsrf, 'email' => $employeeEmail, 'token' => $resetToken, 'password' => 'weak', 'password_confirmation' => 'weak',
]);
$expect($status === 302 && $value('SELECT used_at FROM password_resets WHERE email = ? ORDER BY id DESC LIMIT 1', [$employeeEmail]) === null, 'Weak reset password consumed the token.');
$newPassword = 'Reset-' . bin2hex(random_bytes(6)) . 'aA1!';
[$secondEmployeeSession] = $makeSession($employeeUserId);
[$status] = $request('POST', '/password/reset', $publicSession, [
    '_csrf' => $publicCsrf, 'email' => $employeeEmail, 'token' => $resetToken, 'password' => $newPassword, 'password_confirmation' => $newPassword,
]);
$newHash = (string) $value('SELECT password_hash FROM users WHERE id = ?', [$employeeUserId]);
$expect($status === 302 && password_verify($newPassword, $newHash) && $value('SELECT used_at FROM password_resets WHERE email = ? ORDER BY id DESC LIMIT 1', [$employeeEmail]) !== null, 'Valid password reset failed.');
$expect((int) $value('SELECT COUNT(*) FROM password_resets WHERE email = ? AND used_at IS NULL', [$employeeEmail]) === 0, 'Another reset link remained valid after the password changed.');
foreach ([$employeeSession, $secondEmployeeSession] as $oldSession) {
    [$status] = $request('GET', '/profile', $oldSession);
    $expect($status === 302, 'Password reset left an existing browser session authenticated.');
}
[$employeeSession, $employeeCsrf] = $makeSession($employeeUserId);
[$status] = $request('GET', '/profile', $employeeSession);
$expect($status === 200, 'A new session after password reset could not access the profile.');
[$status] = $request('POST', '/password/reset', $publicSession, [
    '_csrf' => $publicCsrf, 'email' => $employeeEmail, 'token' => $resetToken, 'password' => 'Another-Strong123!', 'password_confirmation' => 'Another-Strong123!',
]);
$expect($status === 302 && $value('SELECT password_hash FROM users WHERE id = ?', [$employeeUserId]) === $newHash, 'Used reset token changed the password twice.');
[$status] = $request('POST', '/password/reset', $publicSession, [
    '_csrf' => $publicCsrf, 'email' => $employeeEmail, 'token' => $otherResetToken, 'password' => 'Another-Strong123!', 'password_confirmation' => 'Another-Strong123!',
]);
$expect($status === 302 && $value('SELECT password_hash FROM users WHERE id = ?', [$employeeUserId]) === $newHash, 'A second reset token changed the password after recovery.');
$execute('INSERT INTO password_resets (email, token_hash, expires_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())', [$employeeEmail, hash('sha256', bin2hex(random_bytes(32)))]);
$adminResetId = (int) $pdo->lastInsertId();
[$status] = $request('POST', '/employees/' . $employeeId . '/settings', $adminSession, [
    '_csrf' => $adminCsrf, 'email' => $employeeEmail, 'status' => 'active',
    'password' => 'Managed-' . bin2hex(random_bytes(6)) . 'aA1!', 'roles' => [$employeeRoleId],
]);
$expect($status === 302 && $value('SELECT used_at FROM password_resets WHERE id = ?', [$adminResetId]) !== null, 'Admin password change left a reset link valid.');
[$status] = $request('GET', '/profile', $employeeSession);
$expect($status === 302, 'Admin password reset left the employee session authenticated.');
[$employeeSession, $employeeCsrf] = $makeSession($employeeUserId);
$execute('DELETE FROM password_resets WHERE id = ?', [$adminResetId]);

// Attendance clock, duplicate protection, date-filter validation, and correction validation.
$adminEmployeeId = (int) $admin['employee_id'];
$attendanceBefore = (int) $value('SELECT COUNT(*) FROM attendance_records WHERE employee_id = ?', [$adminEmployeeId]);
[$status] = $request('POST', '/attendance/clock-in', $adminSession, ['_csrf' => $adminCsrf, 'latitude' => '51.5074', 'longitude' => '-0.1278', 'location_accuracy' => '10']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM attendance_records WHERE employee_id = ?', [$adminEmployeeId]) === $attendanceBefore + 1, 'Clock-in failed.');
[$status] = $request('POST', '/attendance/clock-in', $adminSession, ['_csrf' => $adminCsrf]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM attendance_records WHERE employee_id = ?', [$adminEmployeeId]) === $attendanceBefore + 1, 'Duplicate clock-in created another record.');
[$status] = $request('POST', '/attendance/clock-out', $adminSession, ['_csrf' => $adminCsrf]);
$attendanceId = (int) $value('SELECT id FROM attendance_records WHERE employee_id = ? ORDER BY id DESC LIMIT 1', [$adminEmployeeId]);
$expect($status === 302 && $value('SELECT clock_out_at FROM attendance_records WHERE id = ?', [$attendanceId]) !== null, 'Clock-out failed.');
$clockOut = $value('SELECT clock_out_at FROM attendance_records WHERE id = ?', [$attendanceId]);
$attendanceDate = (string) $value('SELECT attendance_date FROM attendance_records WHERE id = ?', [$attendanceId]);
[$status] = $request('POST', '/attendance/clock-out', $adminSession, ['_csrf' => $adminCsrf]);
$expect($status === 302 && $value('SELECT clock_out_at FROM attendance_records WHERE id = ?', [$attendanceId]) === $clockOut, 'Duplicate clock-out changed a closed record.');
[$status] = $request('POST', '/attendance/correct', $adminSession, [
    '_csrf' => $adminCsrf, 'attendance_record_id' => $attendanceId, 'clock_in_at' => $attendanceDate . 'T17:00',
    'clock_out_at' => $attendanceDate . 'T09:00', 'reason' => 'Invalid reversed correction',
]);
$expect($status === 302 && $value('SELECT clock_out_at FROM attendance_records WHERE id = ?', [$attendanceId]) === $clockOut, 'Reversed attendance correction was accepted.');
[$status] = $request('POST', '/attendance/correct', $adminSession, [
    '_csrf' => $adminCsrf, 'attendance_record_id' => $attendanceId, 'clock_in_at' => $attendanceDate . 'T09:00',
    'clock_out_at' => $attendanceDate . 'T17:00', 'reason' => 'End-to-end correction test',
]);
$expect($status === 302 && (int) $value('SELECT total_minutes FROM attendance_records WHERE id = ?', [$attendanceId]) === 480, 'Valid attendance correction failed.');
[$status, $body] = $request('GET', '/attendance?from=bad&to=worse', $adminSession);
$expect($status === 200 && !str_contains($body, 'Fatal error'), 'Invalid attendance filter broke the screen.');

// Leave validation, overlap protection, manager review, and final HR approval.
$leaveYear = 2030;
while ((int) $value('SELECT COUNT(*) FROM leave_requests WHERE employee_id = ? AND deleted_at IS NULL AND start_date <= ? AND end_date >= ?', [$employeeId, $leaveYear . '-10-06', $leaveYear . '-10-01']) > 0) {
    $leaveYear++;
}
$leaveStart = $leaveYear . '-10-01';
$leaveEnd = $leaveYear . '-10-02';
$leaveOverlapEnd = $leaveYear . '-10-03';
$leaveRejectStart = $leaveYear . '-10-05';
$leaveRejectEnd = $leaveYear . '-10-06';
$leaveBefore = (int) $value('SELECT COUNT(*) FROM leave_requests');
[$status] = $request('POST', '/leave/request', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'leave_type_id' => '1', 'start_date' => $leaveOverlapEnd, 'end_date' => $leaveStart, 'reason' => 'Invalid range',
]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM leave_requests') === $leaveBefore, 'Reversed leave request was inserted.');
[$status] = $request('POST', '/leave/request', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'leave_type_id' => '1', 'start_date' => $leaveStart, 'end_date' => $leaveEnd, 'reason' => 'E2E leave 🧪',
]);
$leaveId = (int) $value('SELECT id FROM leave_requests WHERE employee_id = ? AND start_date = ? ORDER BY id DESC LIMIT 1', [$employeeId, $leaveStart]);
$expect($status === 302 && $leaveId > 0, 'Valid leave request failed.');
[$status] = $request('POST', '/leave/request', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'leave_type_id' => '1', 'start_date' => $leaveEnd, 'end_date' => $leaveOverlapEnd, 'reason' => 'Overlapping request',
]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM leave_requests WHERE employee_id = ? AND start_date = ?', [$employeeId, $leaveEnd]) === 0, 'Overlapping leave request was inserted.');
$usedBefore = (float) $value('SELECT used_days FROM leave_allocations WHERE employee_id = ? AND leave_type_id = 1 AND period_start <= ? AND period_end >= ? LIMIT 1', [$employeeId, $leaveStart, $leaveEnd]);
[$status] = $request('POST', '/leave/approve', $employeeSession, ['_csrf' => $employeeCsrf, 'id' => $leaveId, 'decision' => 'approve']);
$expect($status === 403 && $value('SELECT status FROM leave_requests WHERE id = ?', [$leaveId]) === 'pending_manager', 'Employee was allowed to approve their own leave.');
[$status] = $request('POST', '/leave/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $leaveId, 'decision' => 'approve', 'note' => 'Approved in E2E']);
$usedAfterManager = (float) $value('SELECT used_days FROM leave_allocations WHERE employee_id = ? AND leave_type_id = 1 AND period_start <= ? AND period_end >= ? LIMIT 1', [$employeeId, $leaveStart, $leaveEnd]);
$expect($status === 302 && $value('SELECT status FROM leave_requests WHERE id = ?', [$leaveId]) === 'pending_hr' && $usedAfterManager === $usedBefore, 'Manager leave approval skipped HR or charged the balance.');
$execute('UPDATE leave_requests SET manager_decision_by = NULL WHERE id = ?', [$leaveId]);
[$status, $body] = $request('GET', '/leave', $adminSession);
$expect($status === 200 && preg_match('/name="id" value="' . $leaveId . '"(?:(?!<\/form>).)*Approve leave/s', $body) === 1, 'HR leave action disappeared when the manager account reference was missing.');
[$status] = $request('POST', '/leave/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $leaveId, 'decision' => 'approve', 'note' => 'HR approved in E2E']);
$usedAfter = (float) $value('SELECT used_days FROM leave_allocations WHERE employee_id = ? AND leave_type_id = 1 AND period_start <= ? AND period_end >= ? LIMIT 1', [$employeeId, $leaveStart, $leaveEnd]);
$expect($status === 302 && $value('SELECT status FROM leave_requests WHERE id = ?', [$leaveId]) === 'approved' && $usedAfter === $usedBefore + 2.0, 'Final HR leave approval did not update the request and balance.');
[$status] = $request('POST', '/leave/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $leaveId, 'decision' => 'approve']);
$expect($status === 302 && (float) $value('SELECT used_days FROM leave_allocations WHERE employee_id = ? AND leave_type_id = 1 AND period_start <= ? AND period_end >= ? LIMIT 1', [$employeeId, $leaveStart, $leaveEnd]) === $usedAfter, 'Repeated leave approval charged the balance twice.');

[$status] = $request('POST', '/leave/request', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'leave_type_id' => '1', 'start_date' => $leaveRejectStart, 'end_date' => $leaveRejectEnd, 'reason' => 'E2E rejection path',
]);
$rejectedLeaveId = (int) $value('SELECT id FROM leave_requests WHERE employee_id = ? AND start_date = ? ORDER BY id DESC LIMIT 1', [$employeeId, $leaveRejectStart]);
$expect($status === 302 && $rejectedLeaveId > 0, 'Leave request for rejection path failed.');
$execute('UPDATE leave_requests SET manager_id = NULL WHERE id = ?', [$rejectedLeaveId]);
[$status] = $request('POST', '/leave/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $rejectedLeaveId, 'decision' => 'reject', 'note' => 'Rejected in E2E']);
$expect($status === 302
    && $value('SELECT status FROM leave_requests WHERE id = ?', [$rejectedLeaveId]) === 'rejected'
    && (float) $value('SELECT used_days FROM leave_allocations WHERE employee_id = ? AND leave_type_id = 1 AND period_start <= ? AND period_end >= ? LIMIT 1', [$employeeId, $leaveStart, $leaveEnd]) === $usedAfter,
    'Administrator could not resolve unassigned-manager leave or rejection changed the balance.');

// Expense validation, file rejection, and idempotent approval.
$pngFile = tempnam(sys_get_temp_dir(), 'openhr-e2e-');
file_put_contents($pngFile, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true));
$temporaryFiles[] = $pngFile;
$expenseBefore = (int) $value('SELECT COUNT(*) FROM expense_claims');
[$status] = $request('POST', '/expenses', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'title' => 'Invalid expense', 'claim_date' => '2026-09-25',
    'currency' => 'GBP', 'category' => 'Travel', 'amount' => '-1', 'description' => 'Negative',
]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM expense_claims') === $expenseBefore, 'Negative expense was inserted.');
$textFile = tempnam(sys_get_temp_dir(), 'openhr-e2e-');
file_put_contents($textFile, 'not an allowed receipt');
$temporaryFiles[] = $textFile;
[$status] = $request('POST', '/expenses', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'title' => 'Bad receipt', 'claim_date' => '2026-09-25',
    'currency' => 'GBP', 'category' => 'Travel', 'amount' => '12.34', 'description' => 'Rejected file',
    'receipt' => new CURLFile($textFile, 'text/plain', 'receipt.txt'),
], true);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM expense_claims') === $expenseBefore, 'Disallowed expense receipt created a claim.');
[$status] = $request('POST', '/expenses', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'title' => 'E2E Travel 🧪', 'claim_date' => '2026-09-25',
    'currency' => 'GBP', 'category' => 'Travel', 'amount' => '123.45', 'description' => 'Valid end-to-end expense',
]);
$expenseId = (int) $value('SELECT id FROM expense_claims WHERE title = ? ORDER BY id DESC LIMIT 1', ['E2E Travel 🧪']);
$expect($status === 302 && $expenseId > 0, 'Valid expense claim failed.');
[$status] = $request('POST', '/expenses/approve', $employeeSession, ['_csrf' => $employeeCsrf, 'id' => $expenseId, 'decision' => 'approve']);
$expect($status === 403 && $value('SELECT status FROM expense_claims WHERE id = ?', [$expenseId]) === 'submitted', 'Employee was allowed to approve their own expense.');
[$status] = $request('POST', '/expenses/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $expenseId, 'decision' => 'approve', 'note' => 'Approved in E2E']);
$expect($status === 302 && $value('SELECT status FROM expense_claims WHERE id = ?', [$expenseId]) === 'manager_approved' && $value('SELECT reimbursement_status FROM expense_claims WHERE id = ?', [$expenseId]) === 'not_ready', 'Manager expense approval skipped HR or enabled reimbursement.');
$execute('UPDATE expense_claims SET approved_by = NULL WHERE id = ?', [$expenseId]);
[$status, $body] = $request('GET', '/expenses', $adminSession);
$expect($status === 200 && preg_match('/name="id" value="' . $expenseId . '"(?:(?!<\/form>).)*Approve for reimbursement/s', $body) === 1, 'HR expense action disappeared when the manager account reference was missing.');
[$status] = $request('POST', '/expenses/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $expenseId, 'decision' => 'approve', 'note' => 'HR approved in E2E']);
$expect($status === 302 && $value('SELECT status FROM expense_claims WHERE id = ?', [$expenseId]) === 'hr_approved' && $value('SELECT reimbursement_status FROM expense_claims WHERE id = ?', [$expenseId]) === 'ready', 'Final HR expense approval failed.');
[$status] = $request('POST', '/expenses/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $expenseId, 'decision' => 'reject']);
$expect($status === 302 && $value('SELECT status FROM expense_claims WHERE id = ?', [$expenseId]) === 'hr_approved', 'Repeated expense decision changed a closed claim.');

$rejectedExpenseTitle = 'E2E Rejected Receipt ' . $suffix;
[$status] = $request('POST', '/expenses', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => (string) $employeeId, 'title' => $rejectedExpenseTitle, 'claim_date' => '2026-09-25',
    'currency' => 'GBP', 'category' => 'Meals', 'amount' => '45.67', 'description' => 'Receipt and rejection path',
    'receipt' => new CURLFile($pngFile, 'image/png', 'receipt.png'),
], true);
$rejectedExpense = $row(
    'SELECT ec.id, eci.receipt_path FROM expense_claims ec INNER JOIN expense_claim_items eci ON eci.expense_claim_id = ec.id WHERE ec.title = ? ORDER BY ec.id DESC LIMIT 1',
    [$rejectedExpenseTitle]
);
$expect($status === 302 && $rejectedExpense !== null && !empty($rejectedExpense['receipt_path']), 'Valid expense receipt upload failed.');
if ($rejectedExpense) {
    $createdFiles[] = $rejectedExpense['receipt_path'];
    $execute('UPDATE employees SET manager_id = NULL WHERE id = ?', [$employeeId]);
    [$status] = $request('POST', '/expenses/approve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $rejectedExpense['id'], 'decision' => 'reject', 'note' => 'Rejected in E2E']);
    $execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$adminEmployeeId, $employeeId]);
    $expect($status === 302
        && $value('SELECT status FROM expense_claims WHERE id = ?', [$rejectedExpense['id']]) === 'rejected'
        && $value('SELECT reimbursement_status FROM expense_claims WHERE id = ?', [$rejectedExpense['id']]) === 'not_ready',
        'Administrator could not resolve unassigned-manager expense or rejection left reimbursement ready.');
}

// Document metadata, upload, download, and repeated delete.
$documentBefore = (int) $value('SELECT COUNT(*) FROM employee_documents');
$expiringDocumentTypeId = (int) $value('SELECT id FROM document_types WHERE slug = "id_card"');
$nonExpiringDocumentTypeId = (int) $value('SELECT id FROM document_types WHERE slug = "resume_cv"');
[$status] = $request('POST', '/documents', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => '1', 'document_type_id' => (string) $expiringDocumentTypeId, 'visibility' => 'employee',
    'issue_date' => '2026-01-01', 'expiry_date' => '', 'document' => new CURLFile($pngFile, 'image/png', 'e2e-required-expiry.png'),
], true);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM employee_documents') === $documentBefore, 'Required-expiry document was accepted without an expiry.');
$documentName = 'e2e-' . $suffix . '.png';
[$status] = $request('POST', '/documents', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => '1', 'document_type_id' => (string) $nonExpiringDocumentTypeId, 'visibility' => 'employee',
    'issue_date' => '2026-09-25', 'expiry_date' => '', 'document' => new CURLFile($pngFile, 'image/png', $documentName),
], true);
$document = $row('SELECT id, file_path FROM employee_documents WHERE original_file_name = ? ORDER BY id DESC LIMIT 1', [$documentName]);
$expect($status === 302 && $document !== null, "Valid document upload failed (HTTP {$status}).");
if ($document) {
    $createdFiles[] = $document['file_path'];
    [$status, $body, $contentType] = $request('GET', '/documents/download?id=' . $document['id'], $adminSession);
    $expect($status === 200 && str_starts_with($contentType, 'image/png') && $body !== '', 'Uploaded document could not be downloaded.');
    [$status] = $request('POST', '/documents/delete', $adminSession, ['_csrf' => $adminCsrf, 'id' => $document['id'], 'reason' => 'E2E cleanup']);
    $expect($status === 302 && $value('SELECT deleted_at FROM employee_documents WHERE id = ?', [$document['id']]) !== null, 'Document delete failed.');
    $deletedAt = $value('SELECT deleted_at FROM employee_documents WHERE id = ?', [$document['id']]);
    [$status] = $request('POST', '/documents/delete', $adminSession, ['_csrf' => $adminCsrf, 'id' => $document['id'], 'reason' => 'Repeated delete']);
    $expect($status === 302 && $value('SELECT deleted_at FROM employee_documents WHERE id = ?', [$document['id']]) === $deletedAt, 'Repeated document delete changed state.');
}

// Performance goal, cycle, and appraisal validation.
$goalBefore = (int) $value('SELECT COUNT(*) FROM performance_goals');
[$status] = $request('POST', '/performance/goals', $adminSession, ['_csrf' => $adminCsrf, 'employee_id' => '1', 'title' => '', 'due_date' => 'bad']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM performance_goals') === $goalBefore, 'Invalid goal was inserted.');
$goalTitle = 'E2E Goal ' . $suffix;
[$status] = $request('POST', '/performance/goals', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => '1', 'title' => $goalTitle, 'description' => 'Goal 🧪',
    'metric' => 'Completion', 'target_value' => '100%', 'due_date' => '2027-12-31',
]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM performance_goals WHERE title = ?', [$goalTitle]) === 1, 'Valid goal creation failed.');
$cycleBefore = (int) $value('SELECT COUNT(*) FROM appraisal_cycles');
[$status] = $request('POST', '/performance/cycles', $adminSession, ['_csrf' => $adminCsrf, 'name' => 'Invalid cycle', 'start_date' => '2027-12-31', 'end_date' => '2027-01-01', 'status' => 'open']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM appraisal_cycles') === $cycleBefore, 'Reversed appraisal cycle was inserted.');
$cycleName = 'E2E Cycle ' . $suffix;
[$status] = $request('POST', '/performance/cycles', $adminSession, ['_csrf' => $adminCsrf, 'name' => $cycleName, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'open']);
$cycleId = (int) $value('SELECT id FROM appraisal_cycles WHERE name = ? ORDER BY id DESC LIMIT 1', [$cycleName]);
$expect($status === 302 && $cycleId > 0, 'Valid appraisal cycle creation failed.');
$appraisalBefore = (int) $value('SELECT COUNT(*) FROM appraisals WHERE employee_id = 1 AND appraisal_cycle_id = ?', [$cycleId]);
[$status] = $request('POST', '/performance/appraisals', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => '1', 'appraisal_cycle_id' => $cycleId, 'rating' => '9', 'self_review' => 'Invalid rating',
]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM appraisals WHERE employee_id = 1 AND appraisal_cycle_id = ?', [$cycleId]) === $appraisalBefore, 'Out-of-range appraisal rating was accepted.');
[$status] = $request('POST', '/performance/appraisals', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => '1', 'appraisal_cycle_id' => $cycleId, 'rating' => '4.5',
    'self_review' => 'Self review 🧪', 'manager_review' => 'Manager review', 'hr_review' => 'HR review', 'status' => 'completed',
]);
$expect($status === 302 && (float) $value('SELECT rating FROM appraisals WHERE employee_id = 1 AND appraisal_cycle_id = ?', [$cycleId]) === 4.5, 'Valid appraisal save failed.');

[$status] = $request('POST', '/performance/appraisals', $employeeSession, [
    '_csrf' => $employeeCsrf, 'employee_id' => '1', 'appraisal_cycle_id' => $cycleId, 'rating' => '5',
    'self_review' => 'Employee self review', 'manager_review' => 'Injected manager review', 'hr_review' => 'Injected HR review', 'status' => 'completed',
]);
$employeeAppraisal = $row('SELECT employee_id, self_review, manager_review, hr_review, rating, status FROM appraisals WHERE employee_id = ? AND appraisal_cycle_id = ?', [$employeeId, $cycleId]);
$expect($status === 302 && $employeeAppraisal !== null
    && (int) $employeeAppraisal['employee_id'] === $employeeId
    && $employeeAppraisal['self_review'] === 'Employee self review'
    && $employeeAppraisal['manager_review'] === null
    && $employeeAppraisal['hr_review'] === null
    && $employeeAppraisal['rating'] === null
    && $employeeAppraisal['status'] === 'manager_review',
    'Employee self-appraisal accepted privileged review fields.');

// Payroll period validation, effective assignments, and duplicate-run protection.
$payYear = 2030;
while ((int) $value('SELECT COUNT(*) FROM payroll_periods WHERE start_date <= ? AND end_date >= ?', [$payYear . '-02-28', $payYear . '-02-01']) > 0) {
    $payYear++;
}
$periodStart = $payYear . '-02-01';
$periodEnd = $payYear . '-02-28';
$payDate = $payYear . '-03-01';
$periodBefore = (int) $value('SELECT COUNT(*) FROM payroll_periods');
[$status] = $request('POST', '/payroll/periods', $adminSession, ['_csrf' => $adminCsrf, 'name' => 'Invalid period', 'start_date' => '2028-02-28', 'end_date' => '2028-02-01', 'pay_date' => '2028-03-01']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM payroll_periods') === $periodBefore, 'Reversed payroll period was inserted.');
$periodName = 'E2E Payroll ' . $suffix;
[$status] = $request('POST', '/payroll/periods', $adminSession, ['_csrf' => $adminCsrf, 'name' => $periodName, 'start_date' => $periodStart, 'end_date' => $periodEnd, 'pay_date' => $payDate]);
$periodId = (int) $value('SELECT id FROM payroll_periods WHERE name = ? ORDER BY id DESC LIMIT 1', [$periodName]);
$expect($status === 302 && $periodId > 0, 'Valid payroll period creation failed.');
$eligible = (int) $value('SELECT COUNT(DISTINCT ess.employee_id) FROM employee_salary_structures ess INNER JOIN employees e ON e.id = ess.employee_id WHERE ess.status = "active" AND e.deleted_at IS NULL AND ess.effective_from <= ? AND (ess.effective_to IS NULL OR ess.effective_to >= ?)', [$periodEnd, $periodStart]);
[$status] = $request('POST', '/payroll/run', $adminSession, ['_csrf' => $adminCsrf, 'payroll_period_id' => $periodId]);
$runId = (int) $value('SELECT id FROM payroll_runs WHERE payroll_period_id = ? ORDER BY id DESC LIMIT 1', [$periodId]);
$payslipCount = (int) $value('SELECT COUNT(*) FROM payslips WHERE payroll_run_id = ?', [$runId]);
$expect($status === 302 && $runId > 0 && $payslipCount === $eligible && $value('SELECT status FROM payroll_periods WHERE id = ?', [$periodId]) === 'processing', 'Payroll run did not create one payslip per eligible employee.');
[$status] = $request('POST', '/payroll/run', $adminSession, ['_csrf' => $adminCsrf, 'payroll_period_id' => $periodId]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM payroll_runs WHERE payroll_period_id = ?', [$periodId]) === 1 && (int) $value('SELECT COUNT(*) FROM payslips WHERE payroll_run_id = ?', [$runId]) === $payslipCount, 'Repeated payroll generation created duplicates.');

// Notifications, settings, exports, and external-update failure handling.
$execute('INSERT INTO notifications (user_id, employee_id, type, title, body, created_at) VALUES (?, ?, "info", ?, "E2E", NOW())', [$admin['id'], $adminEmployeeId, 'E2E Notification ' . $suffix]);
$notificationId = (int) $pdo->lastInsertId();
[$status, $body] = $request('GET', '/notifications', $employeeSession);
$expect($status === 200 && !str_contains($body, 'E2E Notification ' . $suffix), 'Employee could read an unrelated notification.');
[$status] = $request('POST', '/notifications/resolve', $employeeSession, ['_csrf' => $employeeCsrf, 'id' => $notificationId]);
$expect($status === 302 && $value('SELECT resolved_at FROM notifications WHERE id = ?', [$notificationId]) === null, 'Employee resolved an unrelated notification.');
[$status] = $request('POST', '/notifications/resolve', $adminSession, ['_csrf' => $adminCsrf, 'id' => $notificationId]);
$expect($status === 302 && $value('SELECT resolved_at FROM notifications WHERE id = ?', [$notificationId]) !== null, 'Notification resolution failed.');

$companyBefore = (string) $value('SELECT company_name FROM company_settings ORDER BY id LIMIT 1');
[$status] = $request('POST', '/settings/company', $adminSession, ['_csrf' => $adminCsrf, 'company_name' => '', 'company_email' => 'bad']);
$expect($status === 302 && $value('SELECT company_name FROM company_settings ORDER BY id LIMIT 1') === $companyBefore, 'Invalid company settings changed state.');
[$status] = $request('POST', '/settings/company', $adminSession, [
    '_csrf' => $adminCsrf, 'company_name' => 'OpenHR E2E 🧪', 'company_email' => 'company@example.test',
    'public_url' => $baseUrl,
    'country' => 'United Kingdom', 'timezone' => 'Europe/London', 'currency' => 'GBP', 'payroll_country' => 'United Kingdom',
    'payroll_tax_mode' => 'manual', 'show_company_name_login' => '1', 'show_company_name_app' => '1',
    'logo' => new CURLFile($pngFile, 'image/png', 'logo.png'),
    'favicon' => new CURLFile($pngFile, 'image/png', 'favicon.png'),
], true);
$company = $row('SELECT company_name, logo_path, favicon_path FROM company_settings ORDER BY id LIMIT 1');
session_id($adminSession);
session_start();
$companyFlash = (string) ($_SESSION['flash']['error'] ?? '');
session_write_close();
$expect($status === 302 && $company !== null && $company['company_name'] === 'OpenHR E2E 🧪' && $company['logo_path'] && $company['favicon_path'], "Valid company settings and branding upload failed (HTTP {$status}; {$companyFlash}).");
if ($company && $company['logo_path'] && $company['favicon_path']) {
    $createdFiles[] = $company['logo_path'];
    $createdFiles[] = $company['favicon_path'];
    foreach (['logo', 'favicon'] as $brandingType) {
        [$status, $body, $contentType] = $request('GET', '/branding/' . $brandingType);
        $expect($status === 200 && str_starts_with($contentType, 'image/png') && $body !== '', 'Stored ' . $brandingType . ' could not be rendered.');
    }
}

$departmentBefore = (int) $value('SELECT COUNT(*) FROM departments');
[$status] = $request('POST', '/settings/master-data', $adminSession, ['_csrf' => $adminCsrf, 'type' => 'invalid', 'name' => 'Invalid']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM departments') === $departmentBefore, 'Invalid master-data type changed state.');
$departmentName = 'E2E Department ' . $suffix;
[$status] = $request('POST', '/settings/master-data', $adminSession, ['_csrf' => $adminCsrf, 'type' => 'department', 'name' => $departmentName, 'code' => 'E2E' . substr($suffix, -6)]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM departments WHERE name = ?', [$departmentName]) === 1, 'Valid master-data creation failed.');
[$status] = $request('POST', '/settings/master-data', $adminSession, ['_csrf' => $adminCsrf, 'type' => 'department', 'name' => $departmentName, 'code' => 'DUP' . substr($suffix, -6)]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM departments WHERE name = ?', [$departmentName]) === 1, 'Duplicate master data created another row or crashed.');

$workdayBefore = (string) $value('SELECT setting_value FROM system_settings WHERE setting_key = "workday_end"');
[$status] = $request('POST', '/settings/notifications', $adminSession, [
    '_csrf' => $adminCsrf,
    'settings' => ['document_expiry_intervals' => '90,30,7,0', 'document_expiry_repeat_after' => '7', 'email_document_expiry' => '1'],
    'system' => ['attendance_geolocation' => 'optional', 'date_format' => 'Y-m-d', 'default_currency' => 'GBP', 'workday_start' => '18:00', 'workday_end' => '09:00'],
]);
$expect($status === 302 && $value('SELECT setting_value FROM system_settings WHERE setting_key = "workday_end"') === $workdayBefore, 'Invalid workday settings changed state.');
[$status] = $request('POST', '/settings/notifications', $adminSession, [
    '_csrf' => $adminCsrf,
    'settings' => ['document_expiry_intervals' => '90,30,7,0', 'document_expiry_repeat_after' => '7', 'email_document_expiry' => '1'],
    'system' => ['attendance_geolocation' => 'optional', 'date_format' => 'Y-m-d', 'default_currency' => 'GBP', 'workday_start' => '08:30', 'workday_end' => '17:30'],
]);
$expect($status === 302 && $value('SELECT setting_value FROM system_settings WHERE setting_key = "workday_end"') === '17:30', 'Valid notification/system settings save failed.');

[$status] = $request('POST', '/settings/notifications', $adminSession, [
    '_csrf' => $adminCsrf,
    'settings' => ['document_expiry_intervals' => '90,30,7,0', 'document_expiry_repeat_after' => '7', 'email_document_expiry' => '1'],
    'system' => ['attendance_geolocation' => 'required', 'date_format' => 'Y-m-d', 'default_currency' => 'GBP', 'workday_start' => '08:30', 'workday_end' => '17:30'],
]);
$requiredGeoAttendance = (int) $value('SELECT COUNT(*) FROM attendance_records WHERE employee_id = ?', [$adminEmployeeId]);
[$status] = $request('POST', '/attendance/clock-in', $adminSession, ['_csrf' => $adminCsrf]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM attendance_records WHERE employee_id = ?', [$adminEmployeeId]) === $requiredGeoAttendance, 'Required geolocation allowed a clock-in without location.');
[$status] = $request('POST', '/attendance/clock-in', $adminSession, ['_csrf' => $adminCsrf, 'latitude' => '51.5074', 'longitude' => '-0.1278', 'location_accuracy' => '10']);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM attendance_records WHERE employee_id = ?', [$adminEmployeeId]) === $requiredGeoAttendance + 1, 'Required geolocation rejected a valid location.');
[$status] = $request('POST', '/attendance/clock-out', $adminSession, ['_csrf' => $adminCsrf]);
$expect($status === 302, 'Required-geolocation attendance could not be clocked out.');
[$status] = $request('POST', '/settings/theme', $adminSession, ['_csrf' => $adminCsrf, 'theme_accent' => 'teal', 'theme_density' => 'compact']);
$expect($status === 302 && $value('SELECT setting_value FROM system_settings WHERE setting_key = "theme_accent"') === 'teal', 'Theme save failed.');

[$status] = $request('POST', '/settings/smtp', $adminSession, ['_csrf' => $adminCsrf, 'host' => '', 'port' => '0', 'from_email' => 'bad']);
$expect($status === 302, 'Invalid SMTP settings did not recover safely.');
[$status] = $request('POST', '/settings/smtp', $adminSession, [
    '_csrf' => $adminCsrf, 'host' => '127.0.0.1', 'port' => '2525', 'encryption' => 'none', 'username' => '',
    'password' => '', 'from_email' => 'hr@example.test', 'from_name' => 'OpenHR E2E', 'test_email' => '', 'action' => 'save',
]);
$expect($status === 302 && $value('SELECT host FROM smtp_settings ORDER BY id DESC LIMIT 1') === '127.0.0.1', 'Valid SMTP settings save failed.');
[$status] = $request('POST', '/settings/smtp', $adminSession, [
    '_csrf' => $adminCsrf, 'host' => '127.0.0.1', 'port' => '2525', 'encryption' => 'none', 'username' => '',
    'password' => '', 'from_email' => 'hr@example.test', 'from_name' => 'OpenHR E2E', 'test_email' => 'recipient@example.test', 'action' => 'test',
]);
$expect($status === 302 && $value('SELECT host FROM smtp_settings ORDER BY id DESC LIMIT 1') === '127.0.0.1', 'SMTP delivery failure did not recover with saved settings intact.');
$resetCount = (int) $value('SELECT COUNT(*) FROM password_resets WHERE email = ?', [$employeeEmail]);
[$status] = $request('POST', '/password/forgot', $publicSession, ['_csrf' => $publicCsrf, 'email' => $employeeEmail]);
$expect($status === 302 && (int) $value('SELECT COUNT(*) FROM password_resets WHERE email = ?', [$employeeEmail]) === $resetCount, 'Failed reset-email delivery left a usable reset token behind.');

[$status] = $request('POST', '/settings/update/check', $adminSession, ['_csrf' => $adminCsrf, 'github_token' => '']);
$expect($status === 302, 'Software-update check failure did not return safely.');
[$status] = $request('POST', '/settings/update/apply', $adminSession, ['_csrf' => $adminCsrf]);
$expect($status === 302, 'Unconfirmed software update did not stop safely.');

foreach (['/attendance/export', '/reports/export?type=employees', '/reports/export?type=payroll'] as $exportPath) {
    [$status, $body, $contentType] = $request('GET', $exportPath, $adminSession);
    $expect($status === 200 && str_starts_with($contentType, 'text/csv') && str_contains($body, ','), 'CSV export failed: ' . $exportPath);
}

// Retained files count toward the employee cap; HR/admin may still upload required evidence.
for ($i = 0; $i < 100; $i++) {
    $execute(
        'INSERT INTO employee_documents (employee_id, document_type_id, original_file_name, stored_file_name, file_path, file_size, mime_type, visibility, uploaded_by, deleted_at)
         VALUES (?, ?, ?, ?, ?, 68, "image/png", "employee", ?, ?)',
        [$employeeId, $nonExpiringDocumentTypeId, 'quota-' . $suffix . '-' . $i . '.png', 'quota-' . $i . '.png', 'storage/uploads/documents/quota-' . $suffix . '-' . $i . '.png', $employeeUserId, $i === 0 ? date('Y-m-d H:i:s') : null]
    );
}
$quotaDocumentName = 'quota-blocked-' . $suffix . '.png';
$documentFilesBefore = count(glob($root . '/storage/uploads/documents/*/*/*') ?: []);
$documentsBeforeQuotaAttempt = (int) $value('SELECT COUNT(*) FROM employee_documents WHERE employee_id = ?', [$employeeId]);
[$status] = $request('POST', '/documents', $employeeSession, [
    '_csrf' => $employeeCsrf, 'employee_id' => $employeeId, 'document_type_id' => $nonExpiringDocumentTypeId,
    'visibility' => 'employee', 'document' => new CURLFile($pngFile, 'image/png', $quotaDocumentName),
], true);
session_id($employeeSession);
session_start();
$documentQuotaError = (string) ($_SESSION['flash']['error'] ?? '');
session_write_close();
$expect($status === 302 && str_contains($documentQuotaError, 'retained document upload limit')
    && (int) $value('SELECT COUNT(*) FROM employee_documents WHERE employee_id = ?', [$employeeId]) === $documentsBeforeQuotaAttempt
    && count(glob($root . '/storage/uploads/documents/*/*/*') ?: []) === $documentFilesBefore,
    'Employee document quota did not block and clean up the upload.');
$adminQuotaDocumentName = 'quota-admin-' . $suffix . '.png';
[$status] = $request('POST', '/documents', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => $employeeId, 'document_type_id' => $nonExpiringDocumentTypeId,
    'visibility' => 'employee', 'document' => new CURLFile($pngFile, 'image/png', $adminQuotaDocumentName),
], true);
$adminQuotaDocument = $row('SELECT file_path FROM employee_documents WHERE original_file_name = ? ORDER BY id DESC LIMIT 1', [$adminQuotaDocumentName]);
$expect($status === 302 && $adminQuotaDocument !== null, 'Administrator could not override the document cap for required evidence.');
if ($adminQuotaDocument) {
    $createdFiles[] = $adminQuotaDocument['file_path'];
}

$quotaClaimNumber = 'E2E-QUOTA-' . $suffix;
$execute('INSERT INTO expense_claims (employee_id, claim_number, title, claim_date, currency, total_amount, status) VALUES (?, ?, "Quota receipts", "2026-09-25", "GBP", 0, "rejected")', [$employeeId, $quotaClaimNumber]);
$quotaClaimId = (int) $pdo->lastInsertId();
for ($i = 0; $i < 100; $i++) {
    $execute('INSERT INTO expense_claim_items (expense_claim_id, category, expense_date, amount, receipt_path) VALUES (?, "Quota", "2026-09-25", 0, ?)', [$quotaClaimId, 'storage/uploads/expenses/quota-' . $suffix . '-' . $i . '.png']);
}
$execute('UPDATE employees SET manager_id = ? WHERE id = ?', [$adminEmployeeId, $employeeId]);
$receiptFilesBefore = count(glob($root . '/storage/uploads/expenses/*/*/*') ?: []);
$blockedClaimTitle = 'Quota blocked claim ' . $suffix;
[$status] = $request('POST', '/expenses', $employeeSession, [
    '_csrf' => $employeeCsrf, 'title' => $blockedClaimTitle, 'claim_date' => '2026-09-25',
    'currency' => 'GBP', 'category' => 'Quota', 'amount' => '1',
    'receipt' => new CURLFile($pngFile, 'image/png', 'receipt.png'),
], true);
session_id($employeeSession);
session_start();
$receiptQuotaError = (string) ($_SESSION['flash']['error'] ?? '');
session_write_close();
$expect($status === 302 && str_contains($receiptQuotaError, 'retained receipt upload limit')
    && (int) $value('SELECT COUNT(*) FROM expense_claims WHERE title = ?', [$blockedClaimTitle]) === 0
    && count(glob($root . '/storage/uploads/expenses/*/*/*') ?: []) === $receiptFilesBefore,
    'Employee receipt quota did not block and clean up the upload.');
$overrideClaimTitle = 'Quota admin override ' . $suffix;
[$status] = $request('POST', '/expenses', $adminSession, [
    '_csrf' => $adminCsrf, 'employee_id' => $employeeId, 'title' => $overrideClaimTitle, 'claim_date' => '2026-09-25',
    'currency' => 'GBP', 'category' => 'Quota', 'amount' => '1',
    'receipt' => new CURLFile($pngFile, 'image/png', 'receipt.png'),
], true);
$adminReceipt = $value('SELECT eci.receipt_path FROM expense_claim_items eci INNER JOIN expense_claims ec ON ec.id = eci.expense_claim_id WHERE ec.title = ? ORDER BY ec.id DESC LIMIT 1', [$overrideClaimTitle]);
$expect($status === 302 && $adminReceipt !== false && $adminReceipt !== null, 'Administrator could not override the receipt cap.');
if ($adminReceipt) {
    $createdFiles[] = $adminReceipt;
}

if ($failures) {
    fwrite(STDERR, "Workflow E2E failed ({$checks} checks):\n- " . implode("\n- ", array_values(array_unique($failures))) . "\n");
    exit(1);
}

echo "Workflow E2E passed ({$checks} mutation and recovery checks).\n";
