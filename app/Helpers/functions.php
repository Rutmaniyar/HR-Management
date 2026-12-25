<?php

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;

function base_path(string $path = ''): string
{
    $path = ltrim($path, '/');
    if ($path === 'storage/uploads' || str_starts_with($path, 'storage/uploads/')) {
        return App\Services\PrivateStorage::path(BASE_PATH, $path);
    }
    return BASE_PATH . ($path ? '/' . ltrim($path, '/') : '');
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $path = '/' . ltrim($path, '/');
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptDir === '/' || $scriptDir === '\\') {
        $scriptDir = '';
    }
    if (str_ends_with($scriptDir, '/public')) {
        $scriptDir = substr($scriptDir, 0, -7);
    }
    return rtrim($scriptDir, '/') . $path;
}

function absolute_url(string $path = ''): string
{
    $setting = \App\Core\Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = "public_url" LIMIT 1');
    $base = \App\Support\PublicUrl::normalise((string) ($setting['setting_value'] ?? ''));
    return $base === null ? '' : $base . ($path === '' ? '' : '/' . ltrim($path, '/'));
}

function asset(string $path): string
{
    return url('public/assets/' . ltrim($path, '/'));
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function partial(string $name, array $data = []): void
{
    $file = base_path('app/Views/partials/' . trim($name, '/') . '.php');
    if (!is_file($file)) {
        throw new RuntimeException('Partial not found: ' . $name);
    }

    extract($data, EXTR_SKIP);
    require $file;
}

function flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['flash'][$key] = $value;
        return null;
    }

    $message = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $message;
}

function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

function current_user(): ?array
{
    return Auth::user();
}

function can(string $permission): bool
{
    return Auth::can($permission);
}

function installed(): bool
{
    return is_file(Config::get('installed_lock', base_path('storage/installed.lock')));
}

function money_fmt(float|int|string|null $value, string $currency = ''): string
{
    $amount = number_format((float) $value, 2);
    return trim($currency . ' ' . $amount);
}

function app_log(string $message): void
{
    if (getenv('OPENHR_CONTAINER') === '1') {
        // Log the source of the failure without exception text, identifiers or mail content.
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        error_log(sprintf('OpenHR event %s UTC %s line %d', gmdate('Y-m-d H:i:s'),
            basename($caller['file'] ?? 'unknown'), $caller['line'] ?? 0));
        return;
    }
    $line = '[' . gmdate('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    @file_put_contents(base_path('storage/logs/app.log'), $line, FILE_APPEND);
}
