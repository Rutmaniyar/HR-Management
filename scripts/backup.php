<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\BackupArchive;
use App\Services\PrivateStorage;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$base = dirname(__DIR__);
require $base . '/vendor/autoload.php';
require $base . '/app/Services/BackupArchive.php';

try {
    if (($argv[1] ?? '') === 'restore' && count($argv) === 4) {
        $parent = realpath(dirname($argv[3]));
        if (!$parent || str_starts_with(strtolower($parent . DIRECTORY_SEPARATOR), strtolower($base . DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('Use a private destination outside the application.');
        }
        BackupArchive::restore($argv[2], $argv[3]);
        echo "Restored to a new directory. No database was overwritten.\n";
    } elseif (($argv[1] ?? '') === 'create' && count($argv) === 2) {
        require $base . '/app/bootstrap.php';
        $directory = $base . '/storage/backups/snapshot-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        BackupArchive::create(Database::connection(), PrivateStorage::root($base), $directory);
        echo $directory . PHP_EOL;
    } else {
        throw new RuntimeException('Usage: php scripts/backup.php create OR php scripts/backup.php restore <snapshot-directory|database.sql.enc> <new-private-directory>');
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Backup operation failed. ' . ($error instanceof RuntimeException ? $error->getMessage() : 'Check your key, backup and storage permissions.') . PHP_EOL);
    exit(1);
}
