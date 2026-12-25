<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\MigrationRunner;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--apply') {
    exit(2);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$pdo = Database::connection();
$ran = MigrationRunner::run($pdo, BASE_PATH . '/database/migrations');
echo count($ran) . " migration(s) applied.\n";
