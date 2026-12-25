<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit(2);
}
require dirname(__DIR__) . '/app/bootstrap.php';
foreach (App\Services\RuntimeGrants::statements(App\Core\Database::connection(), $argv[1], $argv[2]) as $sql) {
    echo $sql, PHP_EOL;
}
