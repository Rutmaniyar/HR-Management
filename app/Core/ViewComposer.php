<?php

namespace App\Core;

use Throwable;

final class ViewComposer
{
    public static function layoutData(): array
    {
        $softwareName = Config::get('name', 'HR System');
        $themeSettings = ['theme_accent' => 'blue', 'theme_density' => 'comfortable'];
        $companySettings = [
            'company_name' => '',
            'logo_path' => '',
            'favicon_path' => '',
            'show_company_name_login' => 1,
            'show_company_name_app' => 1,
        ];
        if (installed()) {
            try {
                $themeRows = Database::fetchAll(
                    'SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ("theme_accent", "theme_density")'
                );
                foreach ($themeRows as $themeRow) {
                    $themeSettings[$themeRow['setting_key']] = $themeRow['setting_value'];
                }
                $companySettings = array_replace(
                    $companySettings,
                    Database::fetch('SELECT company_name, logo_path, favicon_path, show_company_name_login, show_company_name_app FROM company_settings ORDER BY id LIMIT 1') ?? []
                );
            } catch (Throwable) {
                $themeSettings = ['theme_accent' => 'blue', 'theme_density' => 'comfortable'];
            }
        }

        $themeColors = [
            'blue' => '#1f6feb',
            'teal' => '#0f766e',
            'indigo' => '#4f46e5',
            'rose' => '#be123c',
            'slate' => '#334155',
        ];

        $themeAccent = preg_replace('/[^a-z0-9_-]/i', '', (string) ($themeSettings['theme_accent'] ?? 'blue'));
        $themeDensity = preg_replace('/[^a-z0-9_-]/i', '', (string) ($themeSettings['theme_density'] ?? 'comfortable'));
        if (!array_key_exists($themeAccent, $themeColors)) {
            $themeAccent = 'blue';
        }
        if (!in_array($themeDensity, ['comfortable', 'compact'], true)) {
            $themeDensity = 'comfortable';
        }

        $companyName = trim((string) ($companySettings['company_name'] ?? ''));
        $showCompanyOnLogin = !empty($companySettings['show_company_name_login']);
        $showCompanyInApp = !empty($companySettings['show_company_name_app']);
        $loginBrandName = $showCompanyOnLogin && $companyName !== '' ? $companyName : $softwareName;
        $appBrandName = $showCompanyInApp && $companyName !== '' ? $companyName : $softwareName;
        $logoPath = (string) ($companySettings['logo_path'] ?? '');
        $faviconPath = (string) ($companySettings['favicon_path'] ?? '');
        $logoVersion = $logoPath !== '' && is_file(base_path($logoPath)) ? filemtime(base_path($logoPath)) : false;
        $faviconVersion = $faviconPath !== '' && is_file(base_path($faviconPath)) ? filemtime(base_path($faviconPath)) : false;

        return [
            'layoutUser' => Auth::user(),
            'softwareName' => $softwareName,
            'companySettings' => $companySettings,
            'loginBrandName' => $loginBrandName,
            'appBrandName' => $appBrandName,
            'brandInitials' => self::initials($appBrandName),
            'loginBrandInitials' => self::initials($loginBrandName),
            'companyLogoUrl' => $logoVersion !== false ? url('branding/logo') . '?v=' . $logoVersion : null,
            'companyFaviconUrl' => $faviconVersion !== false ? url('branding/favicon') . '?v=' . $faviconVersion : null,
            'showCompanyOnLogin' => $showCompanyOnLogin,
            'showCompanyInApp' => $showCompanyInApp,
            'themeSettings' => $themeSettings,
            'themeColors' => $themeColors,
            'themeAccent' => $themeAccent,
            'themeDensity' => $themeDensity,
            'themeClass' => 'theme-' . $themeAccent,
            'densityClass' => 'density-' . $themeDensity,
        ];
    }

    private static function initials(string $name): string
    {
        preg_match_all('/[A-Za-z0-9]+/', $name, $matches);
        $parts = $matches[0] ?? [];
        if (!$parts) {
            return 'HR';
        }

        $first = strtoupper(substr($parts[0], 0, 1));
        $secondSource = $parts[1] ?? substr($parts[0], 1, 1);
        $second = strtoupper(substr($secondSource, 0, 1));

        return substr($first . $second, 0, 2);
    }
}
