<?php
declare(strict_types=1);

header('Content-Type: text/plain');
header('Cache-Control: no-store');
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/healthz') {
    exit('ok');
}
http_response_code(503);
if (!is_file(__DIR__ . '/storage/installed.lock') || !is_file(__DIR__ . '/config/app.key.php')
    || !is_file(__DIR__ . '/config/database.php') || !is_writable(__DIR__ . '/storage/uploads')
    || is_file(__DIR__ . '/storage/update.lock')) {
    exit('unavailable');
}
try {
    define('BASE_PATH', __DIR__);
    require __DIR__ . '/app/Core/Database.php';
    App\Core\Database::connection()->query('SELECT id FROM company_settings LIMIT 1')->fetchColumn() ?: throw new RuntimeException();
    http_response_code(200);
    echo 'ok';
} catch (Throwable) {
    echo 'unavailable';
}
