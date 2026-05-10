<?php

namespace App\Controllers;

use App\Core\Database;
use App\Core\Config;
use App\Core\Security;

final class BrandingController
{
    public function show(string $type): void
    {
        $column = match ($type) {
            'logo' => 'logo_path',
            'favicon' => 'favicon_path',
            default => null,
        };

        if ($column === null) {
            http_response_code(404);
            exit;
        }

        $company = Database::fetch('SELECT logo_path, favicon_path FROM company_settings ORDER BY id LIMIT 1') ?? [];
        $relativePath = (string) ($company[$column] ?? '');
        $path = $relativePath !== '' ? realpath(base_path($relativePath)) : false;
        $allowedRoot = realpath(base_path('storage/uploads/company'));

        if (!$path || !$allowedRoot || !str_starts_with($path, $allowedRoot . DIRECTORY_SEPARATOR) || !is_file($path)) {
            http_response_code(404);
            exit;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        if (!in_array($mime, Config::get('branding_upload_mimes', []), true) || Security::extensionForMime($mime) === null) {
            http_response_code(404);
            exit;
        }

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: public, max-age=86400');
        readfile($path);
        exit;
    }
}
