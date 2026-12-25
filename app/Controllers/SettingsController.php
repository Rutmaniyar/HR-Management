<?php

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Encryption;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Security;
use App\Core\Auth;
use App\Services\ActivityLogger;
use App\Services\SoftwareUpdater;
use App\Support\ReferenceData;
use App\Support\FeatureRegistry;
use App\Support\PublicUrl;

final class SettingsController extends Controller
{
    public function features(): void
    {
        $this->requirePermission('manage_settings');
        $catalog = FeatureRegistry::catalog();
        $groups = [];
        foreach ($catalog as $feature) {
            $groups[$feature['group']][] = $feature;
        }
        $counts = [
            'active' => count(array_filter($catalog, static fn (array $feature): bool => $feature['enabled'])),
            'inactive' => count(array_filter($catalog, static fn (array $feature): bool => $feature['available'] && !$feature['enabled'])),
            'unavailable' => count(array_filter($catalog, static fn (array $feature): bool => !$feature['available'])),
        ];
        $this->render('settings/features', compact('groups', 'counts') + ['title' => 'Feature control']);
    }

    public function saveFeatures(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();
        $selected = Request::input('features', []);
        if (!is_array($selected)) {
            $selected = [];
        }
        try {
            $changes = FeatureRegistry::save($selected);
            ActivityLogger::log(null, 'feature_settings_updated', 'features', null, $changes);
            flash('success', $changes ? count($changes) . ' feature settings updated.' : 'Feature settings are already up to date.');
        } catch (\DomainException $exception) {
            flash('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            app_log('Feature settings update failed: ' . $exception->getMessage());
            flash('error', 'Feature settings could not be saved.');
        }
        redirect('feature-control');
    }

    public function index(): void
    {
        $this->requirePermission('manage_settings');
        $company = Database::fetch('SELECT * FROM company_settings ORDER BY id LIMIT 1') ?? [];
        $departments = Database::fetchAll('SELECT * FROM departments ORDER BY name');
        $branches = Database::fetchAll('SELECT * FROM branches ORDER BY name');
        $designations = Database::fetchAll('SELECT * FROM designations ORDER BY name');
        $documentTypes = Database::fetchAll('SELECT * FROM document_types ORDER BY name');
        $notificationSettings = Database::fetchAll('SELECT * FROM notification_settings ORDER BY setting_key');
        $systemSettings = Database::fetchAll('SELECT * FROM system_settings ORDER BY setting_key');
        $smtp = Database::fetch(
            "SELECT id, host, port, username, encryption, from_email, from_name,
                    CASE WHEN LENGTH(COALESCE(password_encrypted, '')) > 0 THEN 1 ELSE 0 END AS has_password
             FROM smtp_settings ORDER BY id DESC LIMIT 1"
        ) ?? [];
        $smtpTestEmail = Auth::user()['email'] ?? ($company['company_email'] ?? '');
        $referenceData = [
            'countries' => ReferenceData::countries(),
            'currencies' => ReferenceData::currencies(),
            'timezones' => ReferenceData::timezones(),
            'payrollTaxModes' => ReferenceData::payrollTaxModes(),
        ];
        try {
            $updateStatus = (new SoftwareUpdater())->status();
        } catch (\Throwable $exception) {
            $updateConfig = (array) Config::get('updates', []);
            $updateStatus = [
                'configured' => false,
                'repository' => (string) ($updateConfig['repository'] ?? ''),
                'channel' => (string) ($updateConfig['channel'] ?? 'stable'),
                'current_version' => (string) Config::get('version', '0.0.0'),
                'current_sha' => '',
                'latest_version' => '',
                'latest_tag' => '',
                'latest_sha' => '',
                'update_available' => false,
                'latest_message' => '',
                'latest_date' => '',
                'latest_url' => '',
                'checked_at' => '',
                'applied_at' => '',
                'last_backup' => '',
                'token_saved' => false,
                'error' => $exception->getMessage(),
            ];
        }
        $this->render('settings/index', compact('company', 'departments', 'branches', 'designations', 'documentTypes', 'notificationSettings', 'systemSettings', 'smtp', 'smtpTestEmail', 'referenceData', 'updateStatus') + ['title' => 'Settings']);
    }

    public function saveCompany(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();
        $company = Database::fetch('SELECT id FROM company_settings ORDER BY id LIMIT 1');
        $countries = ReferenceData::countries();
        $timezones = ReferenceData::timezones();
        $currencies = ReferenceData::currencies();
        $taxModes = ReferenceData::payrollTaxModes();
        $companyName = trim((string) Request::input('company_name'));
        $companyEmail = strtolower(trim((string) Request::input('company_email')));
        $publicUrlInput = Request::input('public_url');
        $publicUrl = PublicUrl::normalise(is_string($publicUrlInput) ? $publicUrlInput : '');
        if ($companyName === '' || mb_strlen($companyName) > 190 || !filter_var($companyEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($companyEmail) > 190) {
            flash('error', 'Enter a company name and a valid company email address.');
            redirect('settings');
        }
        if ($publicUrl === null) {
            flash('error', 'Enter a valid HTTPS public app URL (HTTP is allowed only for localhost).');
            redirect('settings');
        }
        try {
            $logoPath = $this->storeBrandingUpload('logo', 'logo');
            $faviconPath = $this->storeBrandingUpload('favicon', 'favicon');
        } catch (\RuntimeException $exception) {
            flash('error', $exception->getMessage());
            redirect('settings');
        }
        $params = [
            $companyName,
            $companyEmail,
            ReferenceData::optionValue((string) Request::input('country'), $countries, 'United Kingdom'),
            ReferenceData::optionValue((string) Request::input('timezone'), $timezones, 'Europe/London'),
            ReferenceData::optionValue(strtoupper((string) Request::input('currency')), $currencies, 'GBP'),
            ReferenceData::optionValue((string) Request::input('payroll_country'), $countries, null),
            ReferenceData::optionValue((string) Request::input('payroll_tax_mode'), $taxModes, 'manual'),
            Request::input('show_company_name_login') ? 1 : 0,
            Request::input('show_company_name_app') ? 1 : 0,
        ];
        if ($company) {
            $params[] = $company['id'];
            Database::query(
                'UPDATE company_settings
                 SET company_name = ?, company_email = ?, country = ?, timezone = ?, currency = ?, payroll_country = ?, payroll_tax_mode = ?,
                     show_company_name_login = ?, show_company_name_app = ?, updated_at = NOW()
                 WHERE id = ?',
                $params
            );
            if ($logoPath !== null) {
                Database::query('UPDATE company_settings SET logo_path = ?, updated_at = NOW() WHERE id = ?', [$logoPath, $company['id']]);
            }
            if ($faviconPath !== null) {
                Database::query('UPDATE company_settings SET favicon_path = ?, updated_at = NOW() WHERE id = ?', [$faviconPath, $company['id']]);
            }
        } else {
            $params[] = $logoPath;
            $params[] = $faviconPath;
            Database::query(
                'INSERT INTO company_settings
                 (company_name, company_email, country, timezone, currency, payroll_country, payroll_tax_mode, show_company_name_login, show_company_name_app, logo_path, favicon_path, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                $params
            );
        }
        Database::query('INSERT INTO system_settings (setting_key, setting_value, setting_type, is_public) VALUES ("public_url", ?, "string", 0) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$publicUrl]);
        flash('success', 'Company settings saved.');
        redirect('settings');
    }

    public function saveMasterData(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();
        $type = is_scalar(Request::input('type')) ? (string) Request::input('type') : '';
        $name = trim((string) Request::input('name'));
        $code = is_scalar(Request::input('code')) ? trim((string) Request::input('code')) : '';
        $city = is_scalar(Request::input('city')) ? trim((string) Request::input('city')) : '';
        if (!in_array($type, ['department', 'branch', 'designation', 'document_type'], true)) {
            flash('error', 'Select a valid master-data type.');
            redirect('settings');
        }
        if ($name === '' || mb_strlen($name) > 120 || mb_strlen($code) > 40 || mb_strlen($city) > 100) {
            flash('error', 'Enter a name of 120 characters or fewer. Keep the code under 40 characters and the city under 100.');
            redirect('settings');
        }

        $country = ReferenceData::optionValue(Request::input('country'), ReferenceData::countries(), null);
        $slug = trim(strtolower((string) preg_replace('/[^a-z0-9]+/i', '_', $name)), '_');
        if ($slug === '') {
            $slug = 'document_' . substr(hash('sha256', $name), 0, 12);
        }
        try {
            match ($type) {
                'department' => Database::query('INSERT INTO departments (name, code, status, created_at, updated_at) VALUES (?, ?, "active", NOW(), NOW())', [$name, $code ?: null]),
                'branch' => Database::query('INSERT INTO branches (name, code, city, country, status, created_at, updated_at) VALUES (?, ?, ?, ?, "active", NOW(), NOW())', [$name, $code ?: null, $city ?: null, $country]),
                'designation' => Database::query('INSERT INTO designations (name, status, created_at, updated_at) VALUES (?, "active", NOW(), NOW())', [$name]),
                'document_type' => Database::query('INSERT INTO document_types (name, slug, requires_expiry, is_sensitive, status, created_at, updated_at) VALUES (?, ?, ?, ?, "active", NOW(), NOW())', [$name, $slug, Request::input('requires_expiry') ? 1 : 0, Request::input('is_sensitive') ? 1 : 0]),
            };
        } catch (\Throwable $exception) {
            app_log('Master data creation failed: ' . $exception->getMessage());
            flash('error', 'Master data could not be added. The name or code may already be in use.');
            redirect('settings');
        }
        $label = match ($type) {
            'department' => 'Department',
            'branch' => 'Branch',
            'designation' => 'Designation',
            'document_type' => 'Document type',
        };
        flash('success', $label . ' added.');
        redirect('settings');
    }

    public function saveNotifications(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();
        $settings = is_array(Request::input('settings', [])) ? Request::input('settings', []) : [];
        $system = is_array(Request::input('system', [])) ? Request::input('system', []) : [];
        $intervals = trim((string) ($settings['document_expiry_intervals'] ?? ''));
        $repeat = trim((string) ($settings['document_expiry_repeat_after'] ?? ''));
        $emailExpiry = trim((string) ($settings['email_document_expiry'] ?? ''));
        $geolocation = trim((string) ($system['attendance_geolocation'] ?? ''));
        $dateFormat = trim((string) ($system['date_format'] ?? ''));
        $currency = strtoupper(trim((string) ($system['default_currency'] ?? '')));
        $workdayStart = trim((string) ($system['workday_start'] ?? ''));
        $workdayEnd = trim((string) ($system['workday_end'] ?? ''));
        if (!preg_match('/^\d{1,3}(,\d{1,3})*$/', $intervals)
            || !ctype_digit($repeat) || (int) $repeat > 365
            || !in_array($emailExpiry, ['0', '1'], true)
            || !in_array($geolocation, ['disabled', 'optional', 'required'], true)
            || !in_array($dateFormat, ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd-m-Y'], true)
            || !array_key_exists($currency, ReferenceData::currencies())
            || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $workdayStart)
            || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $workdayEnd)
            || $workdayEnd <= $workdayStart) {
            flash('error', 'Review the reminder days, location rule, date format, currency, and workday times. The workday must end after it starts.');
            redirect('settings');
        }
        Database::transaction(function () use ($intervals, $repeat, $emailExpiry, $geolocation, $dateFormat, $currency, $workdayStart, $workdayEnd): void {
            foreach (['document_expiry_intervals' => $intervals, 'document_expiry_repeat_after' => $repeat, 'email_document_expiry' => $emailExpiry] as $key => $value) {
                Database::query('UPDATE notification_settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?', [$value, $key]);
            }
            foreach (['attendance_geolocation' => $geolocation, 'date_format' => $dateFormat, 'default_currency' => $currency, 'workday_start' => $workdayStart, 'workday_end' => $workdayEnd] as $key => $value) {
                Database::query('UPDATE system_settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?', [$value, $key]);
            }
        });
        flash('success', 'Notification and attendance settings saved.');
        redirect('settings');
    }

    public function saveTheme(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();

        $accent = in_array(Request::input('theme_accent'), ['blue', 'teal', 'indigo', 'rose', 'slate'], true)
            ? Request::input('theme_accent')
            : 'blue';
        $density = in_array(Request::input('theme_density'), ['comfortable', 'compact'], true)
            ? Request::input('theme_density')
            : 'comfortable';

        foreach (['theme_accent' => $accent, 'theme_density' => $density] as $key => $value) {
            Database::query(
                'INSERT INTO system_settings (setting_key, setting_value, setting_type, is_public, created_at, updated_at)
                 VALUES (?, ?, "string", 1, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()',
                [$key, $value]
            );
        }

        flash('success', 'Appearance saved.');
        redirect('settings');
    }

    public function saveSmtp(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();

        $existing = Database::fetch('SELECT * FROM smtp_settings ORDER BY id DESC LIMIT 1');
        $host = trim((string) Request::input('host'));
        $port = (int) Request::input('port', 587);
        $username = trim((string) Request::input('username'));
        $password = (string) Request::input('password', '');
        $encryption = in_array(Request::input('encryption'), ['none', 'ssl', 'tls'], true)
            ? (string) Request::input('encryption')
            : 'tls';
        $fromEmail = strtolower(trim((string) Request::input('from_email')));
        $fromName = trim((string) Request::input('from_name', 'HR System'));
        $testEmail = strtolower(trim((string) Request::input('test_email')));
        $action = (string) Request::input('action', 'save');

        if ($host === '' || mb_strlen($host) > 190 || $port < 1 || $port > 65535 || mb_strlen($username) > 190 || mb_strlen($fromName) > 190) {
            flash('error', 'Enter a valid SMTP host and port.');
            redirect('settings');
        }
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid From email address.');
            redirect('settings');
        }
        if ($action === 'test' && !filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid test recipient email address.');
            redirect('settings');
        }

        $passwordEncrypted = (string) ($existing['password_encrypted'] ?? '');
        if ($password !== '') {
            $passwordEncrypted = Encryption::encrypt($password);
        } elseif ($username !== '' && $passwordEncrypted === '') {
            flash('error', 'Enter the SMTP password.');
            redirect('settings');
        }

        if ($existing) {
            Database::query(
                'UPDATE smtp_settings
                 SET host = ?, port = ?, username = ?, password_encrypted = ?, encryption = ?,
                     from_email = ?, from_name = ?, updated_at = NOW()
                 WHERE id = ?',
                [$host, $port, $username, $passwordEncrypted, $encryption, $fromEmail, $fromName, $existing['id']]
            );
        } else {
            Database::query(
                'INSERT INTO smtp_settings
                 (host, port, username, password_encrypted, encryption, from_email, from_name, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [$host, $port, $username, $passwordEncrypted, $encryption, $fromEmail, $fromName]
            );
        }

        ActivityLogger::log(null, 'smtp_settings_updated', 'host', $existing['host'] ?? null, $host);

        if ($action === 'test') {
            $sent = Mailer::send(
                $testEmail,
                'HR System SMTP test',
                "SMTP is configured correctly.\n\nSent at " . gmdate('c') . '.'
            );
            if (!$sent) {
                flash('error', 'SMTP settings were saved, but the test email could not be sent. Check the host, port, encryption, username, password, and From email.');
                redirect('settings');
            }
            ActivityLogger::log(null, 'smtp_test_sent', 'recipient', null, $testEmail);
            flash('success', 'SMTP settings saved and test email sent.');
            redirect('settings');
        }

        flash('success', 'SMTP settings saved.');
        redirect('settings');
    }

    public function checkSoftwareUpdate(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();

        $updater = new SoftwareUpdater();
        try {
            if (Request::input('clear_token')) {
                $updater->clearToken();
                flash('success', 'GitHub update token removed.');
                redirect('settings');
            }

            $token = trim((string) Request::input('github_token'));
            if ($token !== '') {
                $updater->saveToken($token);
                $status = $updater->status(true);
            } else {
                $status = $updater->status(true);
            }

            ActivityLogger::log(
                null,
                'software_update_checked',
                'latest_version',
                null,
                $status['latest_version'] ?: null
            );
            flash(
                'success',
                $status['update_available']
                    ? 'A software update is available.'
                    : 'The software is up to date.'
            );
        } catch (\Throwable $exception) {
            flash('error', $exception->getMessage());
        }

        redirect('settings');
    }

    public function applySoftwareUpdate(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();

        if ((string) Request::input('confirm_update') !== '1') {
            flash('error', 'Confirm that you want to install the software update.');
            redirect('settings');
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        try {
            $result = (new SoftwareUpdater())->applyLatest();
            try {
                ActivityLogger::log(
                    null,
                    $result['updated'] ? 'software_update_installed' : 'software_update_checked',
                    'version',
                    null,
                    $result['version'] ?? null,
                    !empty($result['backup']) ? 'Backup: ' . $result['backup'] : null
                );
            } catch (\Throwable $logException) {
                app_log('Could not write software update activity log: ' . $logException->getMessage());
            }

            if (!$result['updated']) {
                flash('success', 'The software is already up to date.');
            } else {
                $migrationCount = count((array) ($result['migrations'] ?? []));
                flash('success', 'Software updated to v' . $result['version'] . '. Database migrations run: ' . $migrationCount . '.');
            }
        } catch (\Throwable $exception) {
            app_log('Software update failed: ' . $exception->getMessage());
            flash('error', $exception->getMessage());
        }

        redirect('settings');
    }

    private function storeBrandingUpload(string $field, string $prefix): ?string
    {
        $file = Request::file($field);
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Branding file upload failed.');
        }

        $maxBytes = 2 * 1024 * 1024;
        if (($file['size'] ?? 0) > $maxBytes) {
            throw new \RuntimeException('Branding file is too large.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, Config::get('branding_upload_mimes', []), true)) {
            throw new \RuntimeException('Branding file type is not allowed.');
        }

        $extension = Security::extensionForMime($mime);
        if ($extension === null) {
            throw new \RuntimeException('Branding file type is not allowed.');
        }

        $relativeDir = 'storage/uploads/company/' . date('Y/m');
        $absoluteDir = base_path($relativeDir);
        if (!is_dir($absoluteDir)) {
            mkdir($absoluteDir, 0755, true);
        }

        $name = $prefix . '-' . bin2hex(random_bytes(12)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], $absoluteDir . '/' . $name)) {
            throw new \RuntimeException('Could not store branding file.');
        }

        return $relativeDir . '/' . $name;
    }
}
