<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$checks = [
    'reset links are not logged' => !str_contains(file_get_contents($root . '/app/Controllers/AuthController.php'), 'mail.log'),
    'failed reset deliveries do not consume reset quota' => str_contains(file_get_contents($root . '/app/Controllers/AuthController.php'), 'DELETE FROM password_resets WHERE id = ?')
        && str_contains(file_get_contents($root . '/app/Controllers/AuthController.php'), 'Password reset email delivery failed'),
    'smtp secrets are encrypted' => str_contains(file_get_contents($root . '/app/Core/Mailer.php'), 'Encryption::decrypt')
        && str_contains(file_get_contents($root . '/install/index.php'), 'encrypt_secret')
        && str_contains(file_get_contents($root . '/app/Controllers/SettingsController.php'), 'Encryption::encrypt($password)'),
    'smtp settings are permission protected and testable' => str_contains(file_get_contents($root . '/routes/web.php'), "'/settings/smtp'")
        && str_contains(file_get_contents($root . '/app/Controllers/SettingsController.php'), "requirePermission('manage_settings')")
        && str_contains(file_get_contents($root . '/app/Controllers/SettingsController.php'), 'SMTP settings saved and test email sent.'),
    'cron is cli-only' => str_contains(file_get_contents($root . '/cron/document_expiry.php'), "PHP_SAPI !== 'cli'")
        && str_contains(file_get_contents($root . '/cron/attendance_daily.php'), "PHP_SAPI !== 'cli'"),
    'private paths blocked by htaccess' => str_contains(file_get_contents($root . '/.htaccess'), 'cron|docs|tests|graphify-out')
        && str_contains(file_get_contents($root . '/.htaccess'), 'dev-router\.php'),
    'payslip ownership enforced' => str_contains(file_get_contents($root . '/app/Controllers/PayrollController.php'), "payslip['employee_id']"),
    'employee access scoped' => str_contains(file_get_contents($root . '/app/Policies/EmployeePolicy.php'), 'canAccess')
        && str_contains(file_get_contents($root . '/app/Controllers/EmployeeController.php'), 'EmployeePolicy::canAccess'),
    'manager seed is least privilege' => !str_contains(
        preg_replace('/\s+/', ' ', file_get_contents($root . '/database/seeds.sql')),
        "manager' AND p.slug IN ('view_employees','view_own_profile','view_attendance','clock_attendance','upload_documents','view_documents','request_leave','approve_leave','request_expenses','approve_expenses','manage_performance','self_appraisal','view_reports')"
    ),
    'uploads use mime-derived extension' => str_contains(file_get_contents($root . '/app/Services/DocumentService.php'), 'extensionForMime'),
    'generated secrets are gitignored' => str_contains(file_get_contents($root . '/.gitignore'), '/config/database.php')
        && str_contains(file_get_contents($root . '/.gitignore'), '/config/app.key.php')
        && str_contains(file_get_contents($root . '/.gitignore'), '/.env.*')
        && str_contains(file_get_contents($root . '/.gitignore'), '/.codex/'),
    'secret scan script exists' => is_file($root . '/scripts/scan-secrets.php')
        && str_contains(file_get_contents($root . '/scripts/scan-secrets.php'), 'generic_secret_assignment')
        && str_contains(file_get_contents($root . '/scripts/scan-secrets.php'), "'.codex'"),
    'software updates require admin permission and csrf' => str_contains(file_get_contents($root . '/routes/web.php'), "'/settings/update/check'")
        && str_contains(file_get_contents($root . '/routes/web.php'), "'/settings/update/apply'")
        && substr_count(file_get_contents($root . '/routes/web.php'), "'permission' => 'manage_settings'") >= 7
        && str_contains(file_get_contents($root . '/app/Controllers/SettingsController.php'), 'confirm_update'),
    'software update token is encrypted' => str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), 'Encryption::encrypt($token)')
        && str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), 'Encryption::decrypt($encrypted)')
        && str_contains(file_get_contents($root . '/.gitignore'), '/storage/update-state.json'),
    'software updater preserves installation secrets and runtime data' => str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), "['config/database.php', 'config/app.key.php']")
        && !str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), "'storage/' =>")
        && str_contains(file_get_contents($root . '/.gitignore'), '/storage/backups/*'),
    'software updater validates archives and uses maintenance mode' => str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), 'assertSafeRelativePath')
        && str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), 'Symbolic links are not allowed')
        && str_contains(file_get_contents($root . '/app/bootstrap.php'), 'storage/update.lock'),
    'software updater consumes verified stable releases' => str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), '/releases/latest')
        && str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), "hash_file('sha256'")
        && str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), 'version_compare')
        && str_contains(file_get_contents($root . '/app/Services/SoftwareUpdater.php'), 'release.json'),
    'release workflow has restricted write permission and checksums' => str_contains(file_get_contents($root . '/.github/workflows/release.yml'), 'contents: write')
        && str_contains(file_get_contents($root . '/.github/workflows/release.yml'), 'tests/security-smoke.php')
        && str_contains(file_get_contents($root . '/.github/workflows/release.yml'), '.tar.gz.sha256'),
    'release builder excludes installation secrets' => str_contains(file_get_contents($root . '/scripts/build-release.php'), "'config/database.php' => true")
        && str_contains(file_get_contents($root . '/scripts/build-release.php'), "'config/app.key.php' => true"),
];

foreach ($checks as $name => $passed) {
    if (!$passed) {
        fwrite(STDERR, "Security smoke check failed: {$name}\n");
        exit(1);
    }
}

echo "Security smoke checks passed.\n";
