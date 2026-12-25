<?php
declare(strict_types=1);

use App\Core\Database;
use App\Services\UtcMigration;

if (PHP_SAPI !== 'cli' || getenv('OPENHR_UTC_STORAGE') === '1') {
    exit(2);
}
$options = getopt('', ['company-zone:', 'database-zone:', 'apply'], $next);
if ($next !== $argc || !is_string($options['company-zone'] ?? null) || !is_string($options['database-zone'] ?? null)
    || !in_array($options['company-zone'], timezone_identifiers_list(), true)
    || !in_array($options['database-zone'], timezone_identifiers_list(), true)) {
    fwrite(STDERR, "Usage: php scripts/convert-utc.php --company-zone=Europe/London --database-zone=UTC [--apply]\n");
    exit(2);
}
require dirname(__DIR__) . '/app/bootstrap.php';
try {
    $apply = isset($options['apply']);
    $count = UtcMigration::run(Database::connection(), new DateTimeZone($options['company-zone']), new DateTimeZone($options['database-zone']), $apply);
    echo ($apply ? 'Applied UTC conversion' : 'Dry run only') . " for $count rows.\n";
} catch (Throwable $e) {
    fwrite(STDERR, ($e instanceof PDOException ? 'Database error. Verify schema and permissions.' : $e->getMessage()) . "\n");
    exit(1);
}
