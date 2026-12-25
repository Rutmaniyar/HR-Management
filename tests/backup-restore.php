<?php

declare(strict_types=1);

use App\Services\BackupArchive;
use Defuse\Crypto\Key;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--disposable') {
    exit("Run with --disposable and OPENHR_TEST_MYSQL_PORT against a loopback test instance.\n");
}
$port = filter_var(getenv('OPENHR_TEST_MYSQL_PORT'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1024,'max_range'=>65535]]);
if (!$port) {
    throw new RuntimeException('Set OPENHR_TEST_MYSQL_PORT explicitly.');
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/app/Services/BackupArchive.php';
require $root . '/app/Services/DatabaseBackupService.php';
$pdo = new PDO('mysql:host=127.0.0.1;port=' . $port . ';charset=utf8mb4', 'root', (string) getenv('OPENHR_TEST_MYSQL_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$tmp = sys_get_temp_dir() . '/openhr-restore-' . bin2hex(random_bytes(8));
mkdir($tmp . '/source/documents', 0700, true);
$source = 'qa_openhr_' . bin2hex(random_bytes(8));
$restore = $source . '_restore';
$created = [];
try {
    foreach ([$source, $restore] as $name) {
        $pdo->exec("CREATE DATABASE $name CHARACTER SET utf8mb4");
        $created[] = $name;
    }
    $pdo->exec("USE $source");
    $pdo->exec('CREATE TABLE payslips (id INT PRIMARY KEY, gross DECIMAL(10,2), note TEXT NULL, issued TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE documents (name VARCHAR(100))');
    $pdo->exec("INSERT INTO documents VALUES ('test.pdf')");
    $pdo->exec("INSERT INTO payslips VALUES (1, 2345.67, 'sample: O''Brien', '2026-01-01 09:00:00')");
    $fixture = "%PDF-1.7\nSynthetic payslip.\n%%EOF\n";
    file_put_contents($tmp . '/source/documents/test.pdf', $fixture);
    putenv('OPENHR_BACKUP_KEY=' . Key::createNewRandomKey()->saveToAsciiSafeString());
    BackupArchive::create($pdo, $tmp . '/source', $tmp . '/snapshot');
    foreach (glob($tmp . '/snapshot/*') as $file) {
        $bytes = file_get_contents($file);
        if (str_contains($bytes, 'payslip') || str_contains($bytes, 'test.pdf') || str_contains($bytes, '2345.67')) {
            throw new RuntimeException('Unexpected cleartext in snapshot.');
        }
    }
    BackupArchive::restore($tmp . '/snapshot', $tmp . '/recovery');
    $pdo->exec("USE $restore");
    $pdo->exec(file_get_contents($tmp . '/recovery/database.sql'));
    $original = $pdo->query("SELECT * FROM $source.payslips")->fetchAll(PDO::FETCH_ASSOC);
    $restored = $pdo->query('SELECT * FROM payslips')->fetchAll(PDO::FETCH_ASSOC);
    $doc = $pdo->query('SELECT name FROM documents')->fetchColumn();
    if ($restored !== $original || $doc !== 'test.pdf' || file_get_contents($tmp . '/recovery/uploads/documents/' . $doc) !== $fixture) {
        throw new RuntimeException('Restored content differs from original.');
    }
    file_put_contents($tmp . '/snapshot/1.enc', 'changed', FILE_APPEND);
    try {
        BackupArchive::restore($tmp . '/snapshot', $tmp . '/altered');
        throw new LogicException('Modified upload accepted.');
    } catch (RuntimeException $e) {
        if (!str_contains($e->getMessage(), 'changed backup')) {
            throw $e;
        }
    }
    putenv('OPENHR_BACKUP_KEY=' . Key::createNewRandomKey()->saveToAsciiSafeString());
    try {
        BackupArchive::restore($tmp . '/snapshot/database.sql.enc', $tmp . '/wrong');
        throw new LogicException('Invalid backup key accepted.');
    } catch (\Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException) {
        if (file_exists($tmp . '/wrong/database.sql')) {
            throw new LogicException('A failed restore left an incomplete SQL dump.');
        }
    }
    echo "Backup restore drill passed (payslip, document, altered upload, wrong key).\n";
} finally {
    foreach ($created as $name) {
        $pdo->exec("DROP DATABASE $name");
    }
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($tmp);
}
