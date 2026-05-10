<?php

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Security;
use App\Support\ReferenceData;

final class SettingsController extends Controller
{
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
        $referenceData = [
            'countries' => ReferenceData::countries(),
            'currencies' => ReferenceData::currencies(),
            'timezones' => ReferenceData::timezones(),
            'payrollTaxModes' => ReferenceData::payrollTaxModes(),
        ];
        $this->render('settings/index', compact('company', 'departments', 'branches', 'designations', 'documentTypes', 'notificationSettings', 'systemSettings', 'referenceData') + ['title' => 'Settings']);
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
        try {
            $logoPath = $this->storeBrandingUpload('logo', 'logo');
            $faviconPath = $this->storeBrandingUpload('favicon', 'favicon');
        } catch (\RuntimeException $exception) {
            flash('error', $exception->getMessage());
            redirect('settings');
        }
        $params = [
            trim((string) Request::input('company_name')),
            trim((string) Request::input('company_email')),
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
        flash('success', 'Company settings saved.');
        redirect('settings');
    }

    public function saveMasterData(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();
        $type = Request::input('type');
        $name = trim((string) Request::input('name'));
        if ($name === '') {
            flash('error', 'Name is required.');
            redirect('settings');
        }

        $country = ReferenceData::optionValue(Request::input('country'), ReferenceData::countries(), null);
        match ($type) {
            'department' => Database::query('INSERT INTO departments (name, code, status, created_at, updated_at) VALUES (?, ?, "active", NOW(), NOW())', [$name, Request::input('code') ?: null]),
            'branch' => Database::query('INSERT INTO branches (name, code, city, country, status, created_at, updated_at) VALUES (?, ?, ?, ?, "active", NOW(), NOW())', [$name, Request::input('code') ?: null, Request::input('city') ?: null, $country]),
            'designation' => Database::query('INSERT INTO designations (name, status, created_at, updated_at) VALUES (?, "active", NOW(), NOW())', [$name]),
            'document_type' => Database::query('INSERT INTO document_types (name, slug, requires_expiry, is_sensitive, status, created_at, updated_at) VALUES (?, ?, ?, ?, "active", NOW(), NOW())', [$name, strtolower(preg_replace('/[^a-z0-9]+/i', '_', $name)), Request::input('requires_expiry') ? 1 : 0, Request::input('is_sensitive') ? 1 : 0]),
            default => null,
        };
        flash('success', 'Master data saved.');
        redirect('settings');
    }

    public function saveNotifications(): void
    {
        $this->requirePermission('manage_settings');
        Csrf::requireValid();
        foreach ((array) Request::input('settings', []) as $key => $value) {
            Database::query('UPDATE notification_settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?', [$value, $key]);
        }
        foreach ((array) Request::input('system', []) as $key => $value) {
            Database::query('UPDATE system_settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = ?', [$value, $key]);
        }
        flash('success', 'Notification and system settings saved.');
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

        flash('success', 'Theme settings saved.');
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
