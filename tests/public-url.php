<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/Support/PublicUrl.php';
require dirname(__DIR__) . '/app/Core/Request.php';

$cases = [
    'https://example.com/hr/' => 'https://example.com/hr',
    'https://example.com:8443/hr' => 'https://example.com:8443/hr',
    'http://127.0.0.1:8000' => 'http://127.0.0.1:8000',
    'http://localhost/hr' => 'http://localhost/hr',
    'http://example.com/hr' => null,
    'https://example.com/hr?x=1' => null,
    'https://example.com/hr#part' => null,
    'https://user:pass@example.com' => null,
    "https://example.com/\r\nattack" => null,
    'https://example.com\\@evil.com' => null,
];

foreach ($cases as $input => $expected) {
    if (App\Support\PublicUrl::normalise($input) !== $expected) {
        throw new RuntimeException('Public URL validation failed for ' . var_export($input, true));
    }
}

$requestPaths = [
    ['/public/index.php', '/dashboard?tab=team', '/dashboard'],
    ['/hr/public/index.php', '/hr/dashboard?tab=team', '/dashboard'],
    ['/hr/public/index.php', '/hr/', '/'],
    ['/hr/public/index.php', '/hrms/dashboard', '/hrms/dashboard'],
];
foreach ($requestPaths as [$scriptName, $uri, $expected]) {
    $_SERVER['SCRIPT_NAME'] = $scriptName;
    $_SERVER['REQUEST_URI'] = $uri;
    if (App\Core\Request::path() !== $expected) {
        throw new RuntimeException('Request path normalisation failed for ' . $uri);
    }
}

echo "Public URL checks passed.\n";
