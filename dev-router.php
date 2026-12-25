<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path === '/install/installer.js') {
    return false;
}
if ($path === '/install' || str_starts_with($path, '/install/')) {
    require __DIR__ . '/install/index.php';
    return;
}

if ($path === '/service-worker.js') {
    header('Content-Type: text/javascript; charset=UTF-8');
    header('Cache-Control: no-store');
    readfile(__DIR__ . '/public/service-worker.js');
    return;
}

if (str_starts_with($path, '/public/')) {
    $public = realpath(__DIR__ . '/public');
    $file = realpath(__DIR__ . $path);
    if ($public && $file && str_starts_with($file, $public . DIRECTORY_SEPARATOR)
        && is_file($file) && strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') {
        return false;
    }
}

require __DIR__ . '/public/index.php';
