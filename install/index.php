<?php

declare(strict_types=1);

session_name('hr_system_install');
session_start();

$basePath = dirname(__DIR__);
$lockFile = $basePath . '/storage/installed.lock';

require_once $basePath . '/app/Services/MigrationRunner.php';
require_once $basePath . '/app/Support/ReferenceData.php';

if (is_file($lockFile)) {
    http_response_code(403);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Installer Locked</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-light"><main class="container py-5"><div class="alert alert-warning" role="alert"><h1 class="h4">Installer is locked</h1><p>HR System is already installed. Delete <code>storage/installed.lock</code> only if you intentionally need to reinstall from a trusted maintenance session.</p><a class="btn btn-primary" href="../login">Go to login</a></div></main></body></html>';
    exit;
}

function installer_token(): string
{
    if (empty($_SESSION['_installer_csrf'])) {
        $_SESSION['_installer_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_installer_csrf'];
}

function check_installer_token(): void
{
    if (!hash_equals($_SESSION['_installer_csrf'] ?? '', $_POST['_csrf'] ?? '')) {
        http_response_code(419);
        exit('Security token expired. Refresh and try again.');
    }
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function bytes_from_ini(string $value): int
{
    $value = trim($value);
    $unit = strtolower(substr($value, -1));
    $number = (int) $value;
    return match ($unit) {
        'g' => $number * 1024 * 1024 * 1024,
        'm' => $number * 1024 * 1024,
        'k' => $number * 1024,
        default => $number,
    };
}

function extension_for_mime(string $mime): ?string
{
    return [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ][$mime] ?? null;
}

function option_tags(array $options, ?string $selected, string $empty = 'Select'): string
{
    $html = '<option value="">' . h($empty) . '</option>';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . h((string) $value) . '" ' . ((string) $selected === (string) $value ? 'selected' : '') . '>' . h((string) $label) . '</option>';
    }
    return $html;
}

function store_branding_upload(string $basePath, string $field, string $prefix): ?string
{
    if (empty($_FILES[$field]['tmp_name']) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Branding upload failed.');
    }

    if (($_FILES[$field]['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new RuntimeException('Branding file must be 2 MB or smaller.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($_FILES[$field]['tmp_name']);
    $allowed = ['image/png', 'image/jpeg', 'image/webp', 'image/x-icon', 'image/vnd.microsoft.icon'];
    $extension = is_string($mime) && in_array($mime, $allowed, true) ? extension_for_mime($mime) : null;
    if ($extension === null) {
        throw new RuntimeException('Branding file must be PNG, JPG, WebP, or ICO.');
    }

    $relativeDir = 'storage/uploads/company/' . date('Y/m');
    $dir = $basePath . '/' . $relativeDir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $file = $prefix . '-' . bin2hex(random_bytes(8)) . '.' . $extension;
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dir . '/' . $file)) {
        throw new RuntimeException('Could not store branding file.');
    }

    return $relativeDir . '/' . $file;
}

function requirement_checks(string $basePath): array
{
    $requiredExtensions = ['pdo', 'pdo_mysql', 'mbstring', 'fileinfo', 'openssl', 'json', 'curl'];
    $checks = [
        ['label' => 'PHP 8.0+', 'ok' => version_compare(PHP_VERSION, '8.0.0', '>='), 'detail' => PHP_VERSION],
    ];

    foreach ($requiredExtensions as $extension) {
        $checks[] = ['label' => 'PHP extension: ' . $extension, 'ok' => extension_loaded($extension), 'detail' => extension_loaded($extension) ? 'Loaded' : 'Missing'];
    }

    $checks[] = ['label' => 'Image extension: gd or imagick', 'ok' => extension_loaded('gd') || extension_loaded('imagick'), 'detail' => extension_loaded('gd') ? 'GD loaded' : (extension_loaded('imagick') ? 'Imagick loaded' : 'Optional for logo processing')];

    foreach (['storage', 'storage/uploads', 'storage/logs', 'config'] as $path) {
        $absolute = $basePath . '/' . $path;
        $checks[] = ['label' => $path . ' writable', 'ok' => is_dir($absolute) && is_writable($absolute), 'detail' => is_dir($absolute) ? (is_writable($absolute) ? 'Writable' : 'Not writable') : 'Missing'];
    }

    $upload = ini_get('upload_max_filesize') ?: '0';
    $post = ini_get('post_max_size') ?: '0';
    $checks[] = ['label' => 'Upload size limit', 'ok' => bytes_from_ini($upload) >= 2 * 1024 * 1024, 'detail' => $upload];
    $checks[] = ['label' => 'POST size limit', 'ok' => bytes_from_ini($post) >= bytes_from_ini($upload), 'detail' => $post];
    $checks[] = ['label' => '.htaccess support files present', 'ok' => is_file($basePath . '/.htaccess') && is_file($basePath . '/storage/.htaccess'), 'detail' => 'Apache protection files'];

    return $checks;
}

function pdo_from(array $db): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['database']);
    return new PDO($dsn, $db['username'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
    ]);
}

function import_sql(PDO $pdo, string $file): void
{
    $sql = file_get_contents($file);
    if ($sql === false) {
        throw new RuntimeException('Cannot read SQL file: ' . basename($file));
    }

    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        if ($statement !== '') {
            $query = $pdo->prepare($statement);
            $query->execute();
            $query->closeCursor();
        }
    }
}

function write_database_config(string $basePath, array $db): void
{
    $content = "<?php\n\nreturn " . var_export([
        'driver' => 'mysql',
        'host' => $db['host'],
        'port' => $db['port'],
        'database' => $db['database'],
        'username' => $db['username'],
        'password' => $db['password'],
        'charset' => 'utf8mb4',
    ], true) . ";\n";

    if (file_put_contents($basePath . '/config/database.php', $content) === false) {
        throw new RuntimeException('Could not write config/database.php. Check folder permissions.');
    }
}

function ensure_app_key_file(string $basePath): void
{
    $file = $basePath . '/config/app.key.php';
    if (is_file($file)) {
        return;
    }

    $key = base64_encode(random_bytes(32));
    $content = "<?php\n\nreturn '" . $key . "';\n";
    if (file_put_contents($file, $content) === false) {
        throw new RuntimeException('Could not write config/app.key.php. Check folder permissions.');
    }
}

function app_key(string $basePath): string
{
    ensure_app_key_file($basePath);
    $encoded = require $basePath . '/config/app.key.php';
    $key = base64_decode((string) $encoded, true);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('Application encryption key is invalid.');
    }
    return $key;
}

function encrypt_secret(string $basePath, string $plainText): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipherText = openssl_encrypt($plainText, 'aes-256-gcm', app_key($basePath), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipherText === false) {
        throw new RuntimeException('Secret encryption failed.');
    }
    return 'v1:' . base64_encode($iv . $tag . $cipherText);
}

function decrypt_secret(string $basePath, string $payload): string
{
    if (!str_starts_with($payload, 'v1:')) {
        return base64_decode($payload, true) ?: '';
    }
    $decoded = base64_decode(substr($payload, 3), true);
    if ($decoded === false || strlen($decoded) < 28) {
        throw new RuntimeException('Encrypted secret is invalid.');
    }
    $plain = openssl_decrypt(substr($decoded, 28), 'aes-256-gcm', app_key($basePath), OPENSSL_RAW_DATA, substr($decoded, 0, 12), substr($decoded, 12, 16));
    if ($plain === false) {
        throw new RuntimeException('Secret decryption failed.');
    }
    return $plain;
}

function database_config_from_file(string $basePath): array
{
    $file = $basePath . '/config/database.php';
    if (!is_file($file)) {
        throw new RuntimeException('Database step must be completed first.');
    }
    return require $file;
}

function strong_password(string $password): bool
{
    return strlen($password) >= 10
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[a-z]/', $password)
        && preg_match('/[0-9]/', $password)
        && preg_match('/[^A-Za-z0-9]/', $password);
}

function installer_flash(?string $message = null, string $type = 'success'): ?array
{
    if ($message !== null) {
        $_SESSION['_installer_flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    $flash = $_SESSION['_installer_flash'] ?? null;
    unset($_SESSION['_installer_flash']);
    return $flash;
}

$steps = ['requirements', 'database', 'company', 'admin', 'smtp', 'finish'];
$step = $_GET['step'] ?? 'requirements';
if (!in_array($step, $steps, true)) {
    $step = 'requirements';
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_installer_token();
        $action = $_POST['action'] ?? '';

        if ($step === 'database') {
            ensure_app_key_file($basePath);
            $db = [
                'host' => trim($_POST['host'] ?? 'localhost'),
                'port' => trim($_POST['port'] ?? '3306'),
                'database' => trim($_POST['database'] ?? ''),
                'username' => trim($_POST['username'] ?? ''),
                'password' => (string) ($_POST['password'] ?? ''),
            ];
            if ($db['password'] === '' && !empty($_SESSION['install']['db_password_encrypted'])) {
                $db['password'] = decrypt_secret($basePath, (string) $_SESSION['install']['db_password_encrypted']);
            }
            $pdo = pdo_from($db);

            if ($action === 'test') {
                $_SESSION['install']['db_preview'] = array_diff_key($db, ['password' => true]);
                $_SESSION['install']['db_password_encrypted'] = encrypt_secret($basePath, $db['password']);
                installer_flash('Database connection successful.');
                header('Location: ?step=database');
                exit;
            }

            write_database_config($basePath, $db);
            import_sql($pdo, $basePath . '/database/schema.sql');
            \App\Services\MigrationRunner::run($pdo, $basePath . '/database/migrations');
            import_sql($pdo, $basePath . '/database/seeds.sql');
            if (!empty($_POST['demo_data'])) {
                import_sql($pdo, $basePath . '/database/demo.sql');
            }
            unset($_SESSION['install']['db_password_encrypted']);
            $_SESSION['install']['db_ready'] = true;
            installer_flash('Database schema and seed data imported.');
            header('Location: ?step=company');
            exit;
        }

        if ($step === 'company') {
            $db = database_config_from_file($basePath);
            $pdo = pdo_from($db);
            $countries = \App\Support\ReferenceData::countries();
            $timezones = \App\Support\ReferenceData::timezones();
            $currencies = \App\Support\ReferenceData::currencies();
            $taxModes = \App\Support\ReferenceData::payrollTaxModes();
            $logoPath = store_branding_upload($basePath, 'logo', 'logo');
            $faviconPath = store_branding_upload($basePath, 'favicon', 'favicon');

            $stmt = $pdo->prepare('INSERT INTO company_settings (company_name, company_email, country, timezone, currency, payroll_country, payroll_tax_mode, logo_path, favicon_path, show_company_name_login, show_company_name_app, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
            $stmt->execute([
                trim($_POST['company_name'] ?? ''),
                trim($_POST['company_email'] ?? ''),
                \App\Support\ReferenceData::optionValue($_POST['country'] ?? null, $countries, 'United Kingdom'),
                \App\Support\ReferenceData::optionValue($_POST['timezone'] ?? null, $timezones, 'Europe/London'),
                \App\Support\ReferenceData::optionValue(strtoupper(trim($_POST['currency'] ?? 'GBP')), $currencies, 'GBP'),
                \App\Support\ReferenceData::optionValue($_POST['payroll_country'] ?? null, $countries, null),
                \App\Support\ReferenceData::optionValue($_POST['payroll_tax_mode'] ?? null, $taxModes, 'manual'),
                $logoPath,
                $faviconPath,
                !empty($_POST['show_company_name_login']) ? 1 : 0,
                !empty($_POST['show_company_name_app']) ? 1 : 0,
            ]);
            $pdo->prepare('UPDATE system_settings SET setting_value = ? WHERE setting_key = "default_currency"')->execute([\App\Support\ReferenceData::optionValue(strtoupper(trim($_POST['currency'] ?? 'GBP')), $currencies, 'GBP')]);
            installer_flash('Company profile saved.');
            header('Location: ?step=admin');
            exit;
        }

        if ($step === 'admin') {
            $db = database_config_from_file($basePath);
            $password = (string) ($_POST['password'] ?? '');
            if (!strong_password($password)) {
                throw new RuntimeException('Password must be at least 10 characters and include uppercase, lowercase, number, and symbol.');
            }
            if ($password !== (string) ($_POST['password_confirmation'] ?? '')) {
                throw new RuntimeException('Password confirmation does not match.');
            }

            $pdo = pdo_from($db);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, status, email_verified_at, created_at, updated_at) VALUES (?, ?, ?, "active", NOW(), NOW(), NOW())');
            $stmt->execute([
                trim($_POST['name'] ?? ''),
                strtolower(trim($_POST['email'] ?? '')),
                password_hash($password, PASSWORD_DEFAULT),
            ]);
            $userId = (int) $pdo->lastInsertId();
            $roleId = (int) $pdo->query('SELECT id FROM roles WHERE slug = "company_admin" LIMIT 1')->fetchColumn();
            $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
            $designationId = (int) ($_POST['designation_id'] ?? 0);
            if ($designationId <= 0) {
                $designationId = (int) $pdo->query('SELECT id FROM designations WHERE name = "HR Manager" AND status = "active" LIMIT 1')->fetchColumn();
            } else {
                $designationStatement = $pdo->prepare('SELECT id FROM designations WHERE id = ? AND status = "active" LIMIT 1');
                $designationStatement->execute([$designationId]);
                $designationId = (int) $designationStatement->fetchColumn();
            }
            if ($designationId <= 0) {
                throw new RuntimeException('Select a valid admin designation.');
            }
            $pdo->prepare('INSERT INTO employees (user_id, employee_number, legal_name, work_email, designation_id, employment_status, joining_date, created_by, created_at, updated_at) VALUES (?, "ADMIN001", ?, ?, ?, "active", CURDATE(), ?, NOW(), NOW())')->execute([$userId, trim($_POST['name'] ?? ''), strtolower(trim($_POST['email'] ?? '')), $designationId, $userId]);
            $employeeId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO employee_personal_details (employee_id, created_at, updated_at) VALUES (?, NOW(), NOW())')->execute([$employeeId]);
            $pdo->prepare('INSERT INTO employee_contact_details (employee_id, created_at, updated_at) VALUES (?, NOW(), NOW())')->execute([$employeeId]);
            $pdo->prepare('INSERT INTO employee_payroll_details (employee_id, created_at, updated_at) VALUES (?, NOW(), NOW())')->execute([$employeeId]);
            $pdo->commit();
            installer_flash('Company admin account created.');
            header('Location: ?step=smtp');
            exit;
        }

        if ($step === 'smtp') {
            $db = database_config_from_file($basePath);
            $pdo = pdo_from($db);

            if ($action === 'test') {
                $host = trim($_POST['host'] ?? '');
                $port = (int) ($_POST['port'] ?? 587);
                $socket = @fsockopen($host, $port, $errno, $errstr, 8);
                if (!$socket) {
                    throw new RuntimeException('Could not reach SMTP server: ' . $errstr);
                }
                fclose($socket);
                installer_flash('SMTP server is reachable.');
                header('Location: ?step=smtp');
                exit;
            }

            if ($action !== 'skip') {
                $stmt = $pdo->prepare('INSERT INTO smtp_settings (host, port, username, password_encrypted, encryption, from_email, from_name, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
                $stmt->execute([
                    trim($_POST['host'] ?? ''),
                    (int) ($_POST['port'] ?? 587),
                    trim($_POST['username'] ?? ''),
                    encrypt_secret($basePath, (string) ($_POST['password'] ?? '')),
                    $_POST['encryption'] ?? 'tls',
                    trim($_POST['from_email'] ?? ''),
                    trim($_POST['from_name'] ?? 'HR System'),
                ]);
                installer_flash('SMTP settings saved.');
            } else {
                installer_flash('SMTP setup skipped. Configure it later in Settings.');
            }
            header('Location: ?step=finish');
            exit;
        }

        if ($step === 'finish') {
            unset($_SESSION['install']);
            file_put_contents($lockFile, 'Installed at ' . date('c') . PHP_EOL);
            session_destroy();
            header('Location: ../login');
            exit;
        }
    }
} catch (Throwable $exception) {
    installer_flash($exception->getMessage(), 'danger');
    header('Location: ?step=' . urlencode($step));
    exit;
}

$checks = requirement_checks($basePath);
$allChecksPassed = count(array_filter($checks, fn ($check) => !$check['ok'])) === 0;
$flash = installer_flash();
$storedDb = $_SESSION['install']['db_preview'] ?? ['host' => 'localhost', 'port' => '3306', 'database' => '', 'username' => ''];
$countries = \App\Support\ReferenceData::countries();
$timezones = \App\Support\ReferenceData::timezones();
$currencies = \App\Support\ReferenceData::currencies();
$payrollTaxModes = \App\Support\ReferenceData::payrollTaxModes();
$installerDesignations = [];
$defaultAdminDesignationId = 0;
if ($step === 'admin' && is_file($basePath . '/config/database.php')) {
    try {
        $installerPdo = pdo_from(database_config_from_file($basePath));
        $installerDesignations = $installerPdo->query('SELECT id, name FROM designations WHERE status = "active" ORDER BY name')->fetchAll();
        foreach ($installerDesignations as $designation) {
            if ($designation['name'] === 'HR Manager') {
                $defaultAdminDesignationId = (int) $designation['id'];
                break;
            }
        }
    } catch (Throwable) {
        $installerDesignations = [];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Install HR System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f6f7fb; }
        .installer-shell { max-width: 980px; }
        .step-pill { border-radius: 999px; font-size: .82rem; }
        .skip-link { position: fixed; top: .75rem; left: .75rem; z-index: 2000; transform: translateY(-5rem); opacity: 0; padding: .65rem .9rem; border-radius: .6rem; background: #172033; color: #fff; font-weight: 700; text-decoration: none; }
        .skip-link:focus { transform: translateY(0); opacity: 1; color: #fff; }
    </style>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="container installer-shell py-4 py-lg-5" id="main-content" tabindex="-1">
    <div class="d-flex flex-column flex-md-row justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">HR System Setup</h1>
            <p class="text-secondary mb-0">Browser-based installer for shared hosting and cPanel.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-start">
            <?php foreach ($steps as $name): ?>
                <span class="badge step-pill <?= $name === $step ? 'text-bg-primary' : 'text-bg-light text-secondary border' ?>"><?= h(ucfirst($name)) ?></span>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?= h($flash['type']) ?>" role="alert"><?= h($flash['message']) ?></div>
    <?php endif; ?>

    <section class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <?php if ($step === 'requirements'): ?>
                <h2 class="h5">1. Requirement Check</h2>
                <div class="table-responsive mt-3">
                    <table class="table align-middle">
                        <caption class="visually-hidden">Server requirement checks</caption>
                        <thead><tr><th scope="col">Requirement</th><th scope="col">Status</th><th scope="col">Details</th></tr></thead>
                        <tbody>
                        <?php foreach ($checks as $check): ?>
                            <tr>
                                <td><?= h($check['label']) ?></td>
                                <td><span class="badge <?= $check['ok'] ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $check['ok'] ? 'Pass' : 'Fail' ?></span></td>
                                <td class="text-secondary"><?= h($check['detail']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <a class="btn btn-primary <?= $allChecksPassed ? '' : 'disabled' ?>" href="?step=database">Continue</a>
            <?php elseif ($step === 'database'): ?>
                <h2 class="h5">2. Database Setup</h2>
                <form method="post" class="row g-3 mt-1">
                    <input type="hidden" name="_csrf" value="<?= h(installer_token()) ?>">
                    <div class="col-md-6"><label class="form-label">Database host</label><input class="form-control" name="host" value="<?= h($storedDb['host']) ?>" required></div>
                    <div class="col-md-2"><label class="form-label">Port</label><input class="form-control" name="port" value="<?= h($storedDb['port']) ?>" required></div>
                    <div class="col-md-4"><label class="form-label">Database name</label><input class="form-control" name="database" value="<?= h($storedDb['database']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Username</label><input class="form-control" name="username" value="<?= h($storedDb['username']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Password</label><input class="form-control" type="password" name="password" autocomplete="new-password"><div class="form-text">Leave blank after a successful test to reuse the encrypted value for this installer session.</div></div>
                    <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="demo_data" value="1"> <span class="form-check-label">Install demo records for UI, reporting, and accessibility smoke testing</span></label></div>
                    <div class="col-12 d-flex gap-2">
                        <button class="btn btn-outline-primary" name="action" value="test">Test Connection</button>
                        <button class="btn btn-primary" name="action" value="continue">Create Tables and Continue</button>
                    </div>
                </form>
            <?php elseif ($step === 'company'): ?>
                <h2 class="h5">3. Company Setup</h2>
                <form method="post" enctype="multipart/form-data" class="row g-3 mt-1">
                    <input type="hidden" name="_csrf" value="<?= h(installer_token()) ?>">
                    <div class="col-md-6"><label class="form-label">Company name</label><input class="form-control" name="company_name" required></div>
                    <div class="col-md-6"><label class="form-label">Company email</label><input class="form-control" type="email" name="company_email" required></div>
                    <div class="col-md-4"><label class="form-label">Country</label><select class="form-select" name="country" required><?= option_tags($countries, 'United Kingdom', 'Select country') ?></select></div>
                    <div class="col-md-4"><label class="form-label">Timezone</label><select class="form-select" name="timezone" required><?= option_tags($timezones, 'Europe/London', 'Select timezone') ?></select></div>
                    <div class="col-md-4"><label class="form-label">Currency</label><select class="form-select" name="currency" required><?= option_tags($currencies, 'GBP', 'Select currency') ?></select></div>
                    <div class="col-md-6"><label class="form-label">Payroll country</label><select class="form-select" name="payroll_country"><?= option_tags($countries, 'United Kingdom', 'Select payroll country') ?></select></div>
                    <div class="col-md-6"><label class="form-label">Payroll tax mode</label><select class="form-select" name="payroll_tax_mode"><?= option_tags($payrollTaxModes, 'manual', 'Select tax mode') ?></select></div>
                    <div class="col-md-6">
                        <label class="form-label" for="install-logo">Logo</label>
                        <input class="form-control" id="install-logo" type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
                        <div class="form-text">PNG, JPG, or WebP up to 2 MB.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="install-favicon">Favicon</label>
                        <input class="form-control" id="install-favicon" type="file" name="favicon" accept=".png,.jpg,.jpeg,.webp,.ico,image/png,image/jpeg,image/webp,image/x-icon,image/vnd.microsoft.icon">
                        <div class="form-text">PNG, JPG, WebP, or ICO up to 2 MB.</div>
                    </div>
                    <div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_company_name_login" value="1" checked> <span class="form-check-label">Show company name on login screen</span></label></div>
                    <div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_company_name_app" value="1" checked> <span class="form-check-label">Show company name after login</span></label></div>
                    <div class="col-12"><button class="btn btn-primary">Save Company</button></div>
                </form>
            <?php elseif ($step === 'admin'): ?>
                <h2 class="h5">4. Admin Account Setup</h2>
                <form method="post" class="row g-3 mt-1">
                    <input type="hidden" name="_csrf" value="<?= h(installer_token()) ?>">
                    <div class="col-md-6"><label class="form-label">Admin name</label><input class="form-control" name="name" required></div>
                    <div class="col-md-6"><label class="form-label">Admin email</label><input class="form-control" type="email" name="email" required></div>
                    <div class="col-md-6">
                        <label class="form-label">Admin designation</label>
                        <select class="form-select" name="designation_id" required>
                            <?php foreach ($installerDesignations as $designation): ?>
                                <option value="<?= h((string) $designation['id']) ?>" <?= (int) $designation['id'] === $defaultAdminDesignationId ? 'selected' : '' ?>><?= h($designation['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">HR Manager is selected by default. The account still receives full Company Admin permissions.</div>
                    </div>
                    <div class="col-md-6"><label class="form-label">Password</label><input class="form-control" type="password" name="password" required></div>
                    <div class="col-md-6"><label class="form-label">Confirm password</label><input class="form-control" type="password" name="password_confirmation" required></div>
                    <div class="col-12"><p class="small text-secondary mb-0">Use at least 10 characters with uppercase, lowercase, number, and symbol.</p></div>
                    <div class="col-12"><button class="btn btn-primary">Create Admin</button></div>
                </form>
            <?php elseif ($step === 'smtp'): ?>
                <h2 class="h5">5. SMTP Setup</h2>
                <form method="post" class="row g-3 mt-1">
                    <input type="hidden" name="_csrf" value="<?= h(installer_token()) ?>">
                    <div class="col-md-6"><label class="form-label">SMTP host</label><input class="form-control" name="host"></div>
                    <div class="col-md-2"><label class="form-label">Port</label><input class="form-control" name="port" value="587"></div>
                    <div class="col-md-4"><label class="form-label">Encryption</label><select class="form-select" name="encryption"><option value="tls">TLS</option><option value="ssl">SSL</option><option value="none">None</option></select></div>
                    <div class="col-md-6"><label class="form-label">Username</label><input class="form-control" name="username"></div>
                    <div class="col-md-6"><label class="form-label">Password</label><input class="form-control" type="password" name="password"></div>
                    <div class="col-md-6"><label class="form-label">From email</label><input class="form-control" type="email" name="from_email"></div>
                    <div class="col-md-6"><label class="form-label">From name</label><input class="form-control" name="from_name" value="HR System"></div>
                    <div class="col-12 d-flex gap-2">
                        <button class="btn btn-outline-primary" name="action" value="test">Test SMTP Server</button>
                        <button class="btn btn-primary" name="action" value="continue">Save SMTP</button>
                        <button class="btn btn-link" name="action" value="skip">Skip</button>
                    </div>
                </form>
            <?php elseif ($step === 'finish'): ?>
                <h2 class="h5">6. Finish Installation</h2>
                <div class="alert alert-success">The application is ready to lock the installer and redirect to login.</div>
                <ul class="text-secondary">
                    <li>Keep `config/database.php` private and do not expose `storage/` publicly.</li>
                    <li>Set a daily cron for `cron/document_expiry.php`.</li>
                    <li>Remove write permissions from `config/` after installation if your host allows it.</li>
                    <li>Use HTTPS and enable secure cookies at the hosting level.</li>
                </ul>
                <form method="post">
                    <input type="hidden" name="_csrf" value="<?= h(installer_token()) ?>">
                    <button class="btn btn-primary">Lock Installer and Login</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
</main>
<script src="installer.js" defer></script>
</body>
</html>
