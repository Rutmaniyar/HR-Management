<?php
if (PHP_SAPI !== 'cli') exit(2);
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Services/LicenseService.php';
try {
    App\Services\LicenseService::refresh();
    echo 'License refreshed. Status ' . App\Services\LicenseService::status() . PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "License refresh failed. Check endpoint, signature, clock and storage.\n");
    exit(1);
}
