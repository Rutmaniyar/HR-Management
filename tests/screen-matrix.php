<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$baseUrl = rtrim((string) ($argv[1] ?? 'http://127.0.0.1:8000'), '/');
$userAgent = 'OpenHR-Hardening-Smoke/1.0';
$failures = [];
$checks = 0;

$db = require $root . '/config/database.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $db['host'], $db['port'] ?? '3306', $db['database'], $db['charset'] ?? 'utf8mb4'),
    $db['username'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$users = $pdo->query(
    'SELECT u.id, u.email, e.id AS employee_id, GROUP_CONCAT(r.slug ORDER BY r.slug) AS roles
     FROM users u
     LEFT JOIN employees e ON e.user_id = u.id AND e.deleted_at IS NULL
     LEFT JOIN user_roles ur ON ur.user_id = u.id
     LEFT JOIN roles r ON r.id = ur.role_id
     WHERE u.status = "active" AND u.deleted_at IS NULL
     GROUP BY u.id ORDER BY u.id'
)->fetchAll();

$permissionRows = $pdo->query(
    'SELECT r.slug AS role_slug, p.slug AS permission_slug
     FROM roles r
     LEFT JOIN role_permissions rp ON rp.role_id = r.id
     LEFT JOIN permissions p ON p.id = rp.permission_id'
)->fetchAll();
$permissionsByRole = [];
foreach ($permissionRows as $row) {
    if ($row['permission_slug'] !== null) {
        $permissionsByRole[$row['role_slug']][] = $row['permission_slug'];
    }
}

$payslips = $pdo->query('SELECT id, employee_id, status FROM payslips ORDER BY id')->fetchAll();
$firstPayslipId = (int) ($payslips[0]['id'] ?? 0);

$sessionDir = $root . '/storage/sessions';
if (!is_dir($sessionDir) && !mkdir($sessionDir, 0775, true) && !is_dir($sessionDir)) {
    throw new RuntimeException('Unable to create the local test session directory.');
}
session_save_path($sessionDir);
session_name('hr_system_session');
ini_set('session.use_strict_mode', '0');

$sessions = [];
$makeSession = static function (int $userId) use ($userAgent, $pdo, &$sessions): array {
    $sessionId = 'harden' . bin2hex(random_bytes(12));
    $csrf = bin2hex(random_bytes(32));
    $version = $pdo->prepare('SELECT auth_version FROM users WHERE id = ?');
    $version->execute([$userId]);
    session_id($sessionId);
    session_start();
    $_SESSION = [
        'user_id' => $userId,
        'auth_version' => (int) $version->fetchColumn(),
        '_csrf' => $csrf,
        '_fingerprint' => hash('sha256', $userAgent),
        '_last_activity' => time(),
        '_created' => time(),
    ];
    session_write_close();
    $sessions[] = $sessionId;
    return [$sessionId, $csrf];
};

$request = static function (string $method, string $path, ?string $sessionId = null, array $data = []) use ($baseUrl, $userAgent): array {
    $curl = curl_init($baseUrl . $path);
    $headers = ['Accept: text/html'];
    if ($sessionId !== null) {
        $headers[] = 'Cookie: hr_system_session=' . $sessionId;
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => $userAgent,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($method === 'POST') {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $contentType = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    $error = curl_error($curl);
    return [$status, is_string($body) ? $body : '', $error, $contentType];
};

$auditHtml = static function (string $label, string $html) use (&$failures, &$checks): void {
    $checks++;
    if (preg_match('/(?:Fatal error|Parse error|Warning:|Notice:|Deprecated:)/i', $html)) {
        $failures[] = $label . ': rendered a PHP error or warning.';
    }

    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $loaded = $dom->loadHTML($html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    if (!$loaded) {
        $failures[] = $label . ': response is not parseable HTML.';
        return;
    }
    $xpath = new DOMXPath($dom);
    $htmlElement = $dom->getElementsByTagName('html')->item(0);
    if (!$htmlElement || trim($htmlElement->getAttribute('lang')) === '') {
        $failures[] = $label . ': missing document language.';
    }
    if (!$dom->getElementById('main-content')) {
        $failures[] = $label . ': missing main content landmark.';
    }

    $ids = [];
    foreach ($xpath->query('//*[@id]') as $element) {
        $id = $element->getAttribute('id');
        if (isset($ids[$id])) {
            $failures[] = $label . ': duplicate id #' . $id . '.';
        }
        $ids[$id] = true;
    }

    foreach ($xpath->query('//button | //a[@href]') as $control) {
        $text = trim((string) preg_replace('/\s+/', ' ', $control->textContent));
        if ($text === '' && !$control->hasAttribute('aria-label') && !$control->hasAttribute('aria-labelledby') && !$control->hasAttribute('title')) {
            $failures[] = $label . ': icon-only control has no accessible name.';
        }
        if (in_array($text, ['Save', 'Submit', 'Add', 'Create', 'Update', 'CSV'], true)) {
            $failures[] = $label . ': action label “' . $text . '” does not name its outcome.';
        }
    }

    foreach ($xpath->query('//label') as $formLabel) {
        $text = trim((string) preg_replace('/\s+/', ' ', $formLabel->textContent));
        if (preg_match('/^[a-z]+(?:_[a-z]+)+$/', $text)) {
            $failures[] = $label . ': internal field name “' . $text . '” is exposed as a label.';
        }
    }

    foreach ($xpath->query('//img') as $image) {
        if (!$image->hasAttribute('alt')) {
            $failures[] = $label . ': image is missing alt text.';
        }
    }
    foreach ($xpath->query('//form[translate(@method,"POST","post")="post"]') as $form) {
        if ($xpath->query('.//input[@name="_csrf"]', $form)->length === 0) {
            $failures[] = $label . ': POST form is missing a CSRF field.';
        }
    }
    foreach ($xpath->query('//table') as $table) {
        if ($xpath->query('./caption', $table)->length === 0 && !$table->hasAttribute('aria-label') && !$table->hasAttribute('aria-labelledby')) {
            $failures[] = $label . ': table is missing a caption or accessible name.';
        }
    }
};

$publicScreens = [
    '/login' => 200,
    '/password/forgot' => 200,
    '/password/reset' => 404,
    '/definitely-not-a-route' => 404,
    '/database/schema.sql' => 404,
    '/README.md' => 404,
    '/scripts/build-release.php' => 404,
];
[$workerStatus, $workerBody, $workerError, $workerType] = $request('GET', '/service-worker.js');
$checks++;
if ($workerError !== '' || $workerStatus !== 200 || !str_contains($workerType, 'javascript')
    || !str_contains($workerBody, "new URL('public/assets/', self.location.href)")) {
    $failures[] = "service worker: expected app-root script, got {$workerStatus}" . ($workerError !== '' ? " ({$workerError})" : '') . '.';
}
[$installerStatus, $installerBody, $installerError, $installerType] = $request('GET', '/install/installer.js');
$checks++;
if ($installerError !== '' || $installerStatus !== 200 || !str_contains($installerType, 'javascript')
    || !str_contains($installerBody, "label.form-label:not([for])")) {
    $failures[] = "installer script: expected JavaScript, got {$installerStatus}" . ($installerError !== '' ? " ({$installerError})" : '') . '.';
}
foreach ($publicScreens as $path => $expected) {
    [$status, $body, $error] = $request('GET', $path);
    $checks++;
    if ($error !== '' || $status !== $expected) {
        $failures[] = "public {$path}: expected {$expected}, got {$status}" . ($error !== '' ? " ({$error})" : '') . '.';
        continue;
    }
    $auditHtml('public ' . $path, $body);
}

$screenPermissions = [
    '/dashboard' => null,
    '/profile' => null,
    '/employees' => 'view_employees',
    '/employees/{employee}' => 'view_employees',
    '/self-service' => null,
    '/attendance' => 'view_attendance',
    '/documents' => 'view_documents',
    '/right-to-work' => 'manage_employees',
    '/notifications' => null,
    '/leave' => 'request_leave',
    '/expenses' => 'request_expenses',
    '/performance' => 'self_appraisal',
    '/people-operations' => 'view_own_profile',
    '/engagement' => 'self_appraisal',
    '/scheduling' => 'view_attendance',
    '/safety' => 'view_own_profile',
    '/learning' => 'view_own_profile',
    '/recruitment' => 'manage_employees',
    '/payroll' => 'manage_payroll',
    '/payroll/payslip/{payslip}' => 'view_payslips',
    '/reports' => 'view_reports',
    '/settings' => 'manage_settings',
    '/feature-control' => 'manage_settings',
    '/integrations' => 'manage_settings',
];

$sessionByEmail = [];
foreach ($users as $user) {
    [$sessionId] = $makeSession((int) $user['id']);
    $sessionByEmail[$user['email']] = $sessionId;
    [$status, $json] = $request('GET', '/api/v1/me?employee_id=999999', $sessionId);
    $me = json_decode($json, true);
    $checks++;
    if ($status !== 200 || ($me['id'] ?? null) !== (int)$user['id']
        || ($me['employee_id'] ?? null) !== ($user['employee_id'] ? (int)$user['employee_id'] : null)
        || array_diff(array_keys($me), ['id','employee_id','name','timezone','license_allows_changes'])) {
        $failures[] = 'Personal API did not return the scoped identity.';
    }
    $roles = array_filter(explode(',', (string) $user['roles']));
    $permissions = [];
    foreach ($roles as $role) {
        if ($role === 'company_admin') {
            $permissions = ['*'];
            break;
        }
        $permissions = array_merge($permissions, $permissionsByRole[$role] ?? []);
    }
    $permissions = array_unique($permissions);
    $ownPayslipId = 0;
    $ownPayslipStatus = null;
    foreach ($payslips as $payslip) {
        if ((int) $payslip['employee_id'] === (int) $user['employee_id']) {
            $ownPayslipId = (int) $payslip['id'];
            $ownPayslipStatus = $payslip['status'];
            break;
        }
    }

    foreach ($screenPermissions as $route => $permission) {
        $path = str_replace('{employee}', (string) ($user['employee_id'] ?: 0), $route);
        $path = str_replace('{payslip}', (string) ($ownPayslipId ?: $firstPayslipId), $path);
        $allowed = $permission === null || in_array('*', $permissions, true) || in_array($permission, $permissions, true);
        $expected = $allowed ? 200 : 403;
        if ($route === '/payroll/payslip/{payslip}' && $allowed && !in_array('*', $permissions, true) && !in_array('manage_payroll', $permissions, true)) {
            $expected = $ownPayslipId === 0 ? 403 : (in_array($ownPayslipStatus, ['published', 'paid'], true) ? 200 : 404);
        }
        [$status, $body, $error] = $request('GET', $path, $sessionId);
        $checks++;
        $label = $user['email'] . ' ' . $path;
        if ($error !== '' || $status !== $expected) {
            $failures[] = "{$label}: expected {$expected}, got {$status}" . ($error !== '' ? " ({$error})" : '') . '.';
            continue;
        }
        $auditHtml($label, $body);
        if ($route === '/self-service' && $expected === 200) {
            $checks++;
            if (!str_contains($body, 'id="self-rtw-heading"') || !str_contains($body, 'name="own_submission"')) {
                $failures[] = "{$label}: employee share-code panel is missing.";
            }
        }
    }

    if (in_array('view_attendance', $permissions, true) && !array_intersect(['*', 'manage_employees', 'correct_attendance'], $permissions)) {
        $other = $pdo->prepare('SELECT id,employee_number FROM employees WHERE deleted_at IS NULL AND id<>?
            ORDER BY EXISTS(SELECT 1 FROM attendance_records a WHERE a.employee_id=employees.id AND a.deleted_at IS NULL) DESC,id LIMIT 1');
        $other->execute([$user['employee_id'] ?: 0]);
        $target = $other->fetch();
        if ($target) {
            $start = date('Y-m-d', strtotime('-29 days'));
            [$status, $csv, $error] = $request('GET', '/attendance/export?from=' . $start . '&employee_id=' . $target['id'], $sessionId);
            $checks++;
            if ($error !== '' || $status !== ($user['employee_id'] ? 200 : 403)
                || str_contains($csv, "\n" . $target['employee_number'] . ',')) {
                $failures[] = $user['email'] . ': attendance CSV exposed an unrelated record or returned the wrong status.';
            }
        }
    }
    $canReport = in_array('*', $permissions, true) || in_array('view_reports', $permissions, true);
    $canHr = in_array('*', $permissions, true) || in_array('manage_employees', $permissions, true);
    $canPayroll = in_array('*', $permissions, true) || in_array('manage_payroll', $permissions, true);
    if ($canReport && ($canHr || $canPayroll)) {
        [$status, $body, $error] = $request('GET', '/reports', $sessionId);
        $checks++;
        if ($error !== '' || $status !== 200 || (!$canPayroll && str_contains($body, 'Net payroll')) || (!$canHr && str_contains($body, 'Workforce demographics'))) {
            $failures[] = $user['email'] . ': report sections did not respect HR/payroll permissions.';
        }
        foreach (['payroll' => $canPayroll, 'demographics' => $canHr, 'burnout' => $canHr] as $type => $allowed) {
            [$status, , $error] = $request('GET', '/reports/export?type=' . $type, $sessionId);
            $checks++;
            if ($error !== '' || $status !== ($allowed ? 200 : 403)) {
                $failures[] = $user['email'] . ': ' . $type . ' export permission mismatch.';
            }
        }
    }
}

[$adminSession] = $makeSession((int) $users[0]['id']);
[$rtwStatus, $rtwBody, $rtwError] = $request('GET', '/right-to-work?employee_id=' . (int) $users[0]['employee_id'], $adminSession);
$checks++;
if ($rtwError !== '' || $rtwStatus !== 200 || !str_contains($rtwBody, 'Record manual evidence') || !str_contains($rtwBody, 'right-to-work/submit')) {
    $failures[] = 'admin employee RTW detail: manual or automated check control is missing.';
} else {
    $auditHtml('admin employee RTW detail', $rtwBody);
}
$errorScreens = [
    '/employees/999999' => 404,
    '/payroll/payslip/999999' => 404,
    '/documents/download?id=999999' => 404,
    '/documents/company/download?id=999999' => 404,
    '/right-to-work/pdf/999999' => 404,
];
foreach ($errorScreens as $path => $expected) {
    [$status, $body, $error] = $request('GET', $path, $adminSession);
    $checks++;
    if ($error !== '' || $status !== $expected) {
        $failures[] = "error {$path}: expected {$expected}, got {$status}" . ($error !== '' ? " ({$error})" : '') . '.';
        continue;
    }
    $auditHtml('error ' . $path, $body);
}

$managerSession = $sessionByEmail['noah.chen@example.com'] ?? null;
if ($managerSession !== null) {
    [$status, $body, $error] = $request('GET', '/employees/2', $managerSession);
    $checks++;
    if ($error !== '' || $status !== 403) {
        $failures[] = "restricted employee record: expected 403, got {$status}" . ($error !== '' ? " ({$error})" : '') . '.';
    } else {
        $auditHtml('restricted employee record', $body);
    }
}

$postRoutes = [
    '/login', '/login/verify', '/logout', '/profile', '/profile/security', '/profile/password', '/password/forgot', '/password/reset',
    '/employees', '/employees/1/work', '/employees/1/personal', '/employees/1/payroll', '/employees/1/settings',
    '/self-service/personal', '/attendance/clock-in', '/attendance/clock-out', '/attendance/correct',
    '/attendance/manual',
    '/documents', '/documents/delete', '/documents/company', '/documents/company/acknowledge', '/right-to-work/submit', '/right-to-work/manual', '/right-to-work/settings', '/right-to-work/send-requests', '/right-to-work/retry', '/notifications/resolve', '/leave/request', '/leave/types', '/leave/approve', '/leave/automation',
    '/expenses', '/expenses/approve', '/expenses/policies', '/performance/goals', '/performance/cycles', '/performance/appraisals',
    '/performance/company-goals', '/performance/deliverables', '/performance/deliverables/status', '/performance/one-to-ones', '/performance/one-to-ones/complete',
    '/people-operations/reviews', '/people-operations/sickness', '/people-operations/sickness/return', '/people-operations/workflows', '/people-operations/workflows/assign', '/people-operations/tasks/status', '/people-operations/custom-fields', '/people-operations/custom-fields/value',
    '/engagement/surveys', '/engagement/respond', '/engagement/posts', '/engagement/posts/status',
    '/scheduling/projects', '/scheduling/pay-rates', '/scheduling/templates', '/scheduling/shifts', '/scheduling/swaps', '/scheduling/swaps/decide', '/scheduling/time', '/scheduling/time/decide',
    '/safety/reviews', '/safety/risks', '/safety/events', '/safety/certifications', '/safety/roles', '/safety/checks', '/safety/checks/complete',
    '/learning/courses', '/learning/playlists', '/learning/assignments', '/learning/progress',
    '/recruitment/vacancies', '/recruitment/candidates', '/recruitment/candidates/status',
    '/integrations/api-tokens', '/integrations/api-tokens/revoke', '/feature-control',
    '/payroll/approval-policy', '/payroll/periods', '/payroll/run', '/payroll/runs/publish', '/settings/company', '/settings/master-data', '/settings/notifications',
    '/settings/theme', '/settings/smtp', '/settings/update/check', '/settings/update/apply',
];
$routeSource = file_get_contents($root . '/routes/web.php');
preg_match_all("/\\\$router->post\\('([^']+)'/", $routeSource, $registered);
$registeredPostRoutes = array_map(
    static fn (string $path): string => preg_replace('/\{[^}]+\}/', '1', $path),
    $registered[1]
);
$testedPostRoutes = $postRoutes;
sort($registeredPostRoutes);
sort($testedPostRoutes);
$checks++;
if (count($registered[1]) !== substr_count($routeSource, '$router->post(') || $registeredPostRoutes !== $testedPostRoutes) {
    $failures[] = 'POST route registry and CSRF screen matrix do not match. Missing ' . implode(',',array_diff($registeredPostRoutes,$testedPostRoutes)) . ' extra ' . implode(',',array_diff($testedPostRoutes,$registeredPostRoutes));
}
preg_match_all("/\\\$router->get\\('([^']+)'/", $routeSource, $registeredGets);
$publicGetRoutes = [
    '/branding/{type}', '/login', '/password/forgot', '/password/reset',
    '/api/v1/employees', '/api/v1/attendance', '/api/v1/leave',
];
$checks++;
if (count($registeredGets[1]) !== substr_count($routeSource, '$router->get(')) {
    $failures[] = 'GET route registry could not be fully inspected.';
}
foreach ($registeredGets[1] as $path) {
    if (in_array($path, $publicGetRoutes, true)) {
        continue;
    }
    $path = preg_replace('/\{[^}]+\}/', '999999', $path);
    [$status, , $error] = $request('GET', $path);
    $checks++;
    $expected = $path === '/api/v1/me' ? 401 : 302;
    if ($error !== '' || $status !== $expected) {
        $failures[] = "signed-out GET {$path}: expected {$expected}, got {$status}" . ($error !== '' ? " ({$error})" : '') . '.';
    }
}
foreach ($registered[1] as $path) {
    if (in_array($path, ['/login', '/login/verify', '/password/forgot', '/password/reset'], true)) {
        continue;
    }
    $path = preg_replace('/\{[^}]+\}/', '999999', $path);
    [$status, , $error] = $request('POST', $path, null, ['_csrf' => 'invalid']);
    $checks++;
    if ($error !== '' || $status !== 302) {
        $failures[] = "signed-out POST {$path}: expected login redirect, got {$status}" . ($error !== '' ? " ({$error})" : '') . '.';
    }
}
foreach ($postRoutes as $path) {
    [$status, $body, $error] = $request('POST', $path, $adminSession, ['_csrf' => 'invalid']);
    $checks++;
    if ($error !== '' || $status !== 419) {
        $failures[] = "POST {$path}: expected CSRF 419, got {$status}" . ($error !== '' ? " ({$error})" : '') . '.';
    } else {
        $auditHtml('POST ' . $path, $body);
    }
}

[$status] = $request('GET', '/dashboard');
$checks++;
if ($status !== 302) {
    $failures[] = "unauthenticated /dashboard: expected redirect 302, got {$status}.";
}

foreach (['/api/v1/employees', '/api/v1/attendance', '/api/v1/leave'] as $path) {
    [$status, $body, $error] = $request('GET', $path);
    $checks++;
    if ($error !== '' || $status !== 401 || !str_contains($body, 'Bearer token')) {
        $failures[] = "API {$path}: expected JSON 401 with token guidance, got {$status}" . ($error !== '' ? " ({$error})" : '') . '.';
    }
}

foreach ($sessions as $sessionId) {
    $sessionFile = $sessionDir . '/sess_' . $sessionId;
    if (is_file($sessionFile)) {
        @unlink($sessionFile);
    }
}

if ($failures) {
    fwrite(STDERR, "Screen matrix failed ({$checks} checks):\n- " . implode("\n- ", array_values(array_unique($failures))) . "\n");
    exit(1);
}

echo "Screen matrix passed ({$checks} checks across " . count($users) . " users).\n";
