<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$updateLock = BASE_PATH . '/storage/update.lock';
if (PHP_SAPI !== 'cli' && is_file($updateLock)) {
    $lockTime = filemtime($updateLock);
    if ($lockTime !== false && $lockTime < time() - 3600) {
        @unlink($updateLock);
    } else {
        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        header('Retry-After: 60');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Updating HR System</title></head><body><main><h1>Software update in progress</h1><p>Please try again in a minute.</p></main></body></html>';
        exit;
    }
}

require_once BASE_PATH . '/vendor/autoload.php';
require BASE_PATH . '/app/Helpers/functions.php';

spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $path = BASE_PATH . '/app/' . $relative . '.php';
    if (is_file($path)) {
        require $path;
    }
});

// Coolify terminates TLS. Never accept a client-supplied scheme as proof of HTTPS.
if (getenv('OPENHR_CONTAINER') === '1' && PHP_SAPI !== 'cli') {
    $_SERVER['HTTPS'] = 'on';
}
App\Core\Config::load(require BASE_PATH . (getenv('OPENHR_CONTAINER') === '1' ? '/defaults/app.php' : '/config/app.php'));
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', App\Core\Config::get('debug', false) ? '1' : '0');
    set_exception_handler(static function (Throwable $exception): void {
        app_log('Unhandled request exception [' . $exception::class . ']: ' . $exception->getMessage());
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);
        if (str_starts_with(App\Core\Request::path(), '/api/')) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['error' => 'The request could not be completed.'], JSON_UNESCAPED_SLASHES);
            return;
        }
        try {
            App\Core\View::render('errors/500', ['title' => 'Something went wrong']);
        } catch (Throwable) {
            header('Content-Type: text/html; charset=UTF-8');
            echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Something went wrong</title></head><body><main><h1>Something went wrong</h1><p>Please try again. If the problem continues, contact your administrator.</p></main></body></html>';
        }
    });
}
if (PHP_SAPI !== 'cli') {
    App\Core\Session::start();
}
App\Core\Security::sendHeaders();

$timezone = App\Core\Config::get('timezone', 'Europe/London');
if (installed()) {
    try {
        $company = App\Core\Database::fetch('SELECT timezone FROM company_settings ORDER BY id LIMIT 1') ?? [];
        if (!empty($company['timezone']) && in_array($company['timezone'], timezone_identifiers_list(), true)) {
            $timezone = $company['timezone'];
        }
    } catch (Throwable) {
        // Keep the configured fallback during install recovery or database outages.
    }
}

date_default_timezone_set($timezone);
