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

App\Core\Config::load(require BASE_PATH . '/config/app.php');
App\Core\Session::start();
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
