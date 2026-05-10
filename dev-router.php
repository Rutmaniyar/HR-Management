<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;

if ($path === '/install' || str_starts_with($path, '/install/')) {
    require __DIR__ . '/install/index.php';
    return;
}

if (is_file($file)) {
    return false;
}

require __DIR__ . '/public/index.php';
