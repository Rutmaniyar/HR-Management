<?php
declare(strict_types=1);

use App\Services\BackupArchive;
use App\Services\MigrationRunner;
use Defuse\Crypto\Key;

// Provide a trusted previous release's database directory and a disposable loopback server.
$port = (int) getenv('OPENHR_TEST_MYSQL_PORT');
$legacy = $argv[2] ?? '';
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--disposable' || $port < 1024
    || !is_file("$legacy/schema.sql") || !is_dir("$legacy/migrations")) {
    exit(2);
}
$root = dirname(__DIR__);
require "$root/vendor/autoload.php";
require "$root/app/Services/MigrationRunner.php";
require "$root/app/Services/BackupArchive.php";
require "$root/app/Services/DatabaseBackupService.php";
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', getenv('OPENHR_TEST_MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$tag = 'qa_upgrade_' . bin2hex(random_bytes(10));
$tmp = sys_get_temp_dir() . '/' . $tag;
$created = [];
$read = static function (string $sql) use ($pdo): array {
    return $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
};
$people = 'SELECT employee_number,legal_name,work_email FROM employees ORDER BY id';
try {
    mkdir("$tmp/uploads", 0700, true);
    file_put_contents("$tmp/uploads/fixture.txt", 'A synthetic document');
    foreach ([$tag, $tag . '_rollback'] as $database) {
        $pdo->exec("CREATE DATABASE $database CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $created[] = $database;
    }
    $pdo->exec("USE $tag");
    $pdo->exec(file_get_contents("$legacy/schema.sql"));
    MigrationRunner::run($pdo, "$legacy/migrations");
    foreach (['seeds','demo'] as $name) {
        $pdo->exec(file_get_contents("$legacy/$name.sql"));
    }
    $rows = $read($people);
    $tables = $read('SHOW TABLES');
    $before = $read('SELECT migration FROM migrations ORDER BY migration');
    if (!$rows) {
        throw new RuntimeException('Empty prior release fixture');
    }
    putenv('OPENHR_BACKUP_KEY=' . Key::createNewRandomKey()->saveToAsciiSafeString());
    BackupArchive::create($pdo, "$tmp/uploads", "$tmp/backup");
    $migrations = MigrationRunner::run($pdo, "$root/database/migrations");
    if (!$migrations || $rows !== $read($people) || MigrationRunner::run($pdo, "$root/database/migrations")) {
        throw new RuntimeException('Migration or idempotency check failed');
    }
    BackupArchive::restore("$tmp/backup", "$tmp/restore");
    $pdo->exec("USE {$tag}_rollback");
    $pdo->exec(file_get_contents("$tmp/restore/database.sql"));
    if ($tables !== $read('SHOW TABLES') || $rows !== $read($people)
        || $before !== $read('SELECT migration FROM migrations ORDER BY migration')
        || file_get_contents("$tmp/restore/uploads/fixture.txt") !== 'A synthetic document') {
        throw new RuntimeException('Rollback differs from the prior installation');
    }
    echo count($migrations) . ' migrations applied once. Restored ' . count($tables) . " prior tables, employee records and a private file.\n";
} finally {
    foreach ($created as $db) {
        $pdo->exec("DROP DATABASE $db");
    }
    if (is_dir($tmp)) {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($tmp);
    }
}
