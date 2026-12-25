<?php

declare(strict_types=1);

use App\Services\PrivateStorage;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$base = sys_get_temp_dir() . '/openhr-uploads-' . bin2hex(random_bytes(8));
define('BASE_PATH', $base . '/website/app');
require dirname(__DIR__) . '/app/Services/PrivateStorage.php';
require dirname(__DIR__) . '/app/Helpers/functions.php';
$root = $base . '/private';
$owns = [$base, $base . '/website', BASE_PATH, $root, $root . '/documents', $root . '/company'];
foreach ($owns as $dir) {
    if (!mkdir($dir, 0700)) {
        throw new RuntimeException('Could not initialise the test directory.');
    }
}
$expect = static function (bool $result, string $message): void {
    if (!$result) {
        throw new RuntimeException($message);
    }
};
$file = $root . '/documents/example.pdf';
try {
    $_SERVER['DOCUMENT_ROOT'] = $base . '/website';
    putenv('OPENHR_PRIVATE_STORAGE');
    $expect(base_path('storage/uploads') === BASE_PATH . '/storage/uploads', 'Existing installations lost the default root.');
    foreach (['relative/path', $base, $base . '/website', BASE_PATH, $base . '/missing'] as $invalid) {
        putenv('OPENHR_PRIVATE_STORAGE=' . $invalid);
        try {
            base_path('storage/uploads');
        } catch (RuntimeException) {
            continue;
        }
        throw new RuntimeException('Unsafe or missing private folder accepted.');
    }
    putenv('OPENHR_PRIVATE_STORAGE=' . $root);
    $expect(base_path('storage/uploads') === realpath($root), 'Wrong private folder.');
    $expect(base_path('storage/logs') === BASE_PATH . '/storage/logs', 'Non-uploads were redirected.');
    file_put_contents($file, 'fixture');
    $expect(PrivateStorage::file('storage/uploads/documents/example.pdf', 'documents') === realpath($file), 'Document unavailable.');
    foreach (['company', 'company-documents', 'expenses', 'rtw'] as $scope) {
        $expect(!PrivateStorage::file('storage/uploads/documents/example.pdf', $scope), 'Files crossed upload categories.');
        $expect(str_starts_with(base_path('storage/uploads/' . $scope . '/2026/01'), realpath($root) . DIRECTORY_SEPARATOR), 'Write path ignored private root.');
    }
    foreach (['../documents/example.pdf', '..\\documents\\example.pdf', "bad\0name", 'missing.png'] as $invalid) {
        $expect(!PrivateStorage::file('storage/uploads/company/' . $invalid, 'company'), 'Unexpected file resolved.');
    }
    if (function_exists('symlink') && @symlink($file, $root . '/company/linked.png')) {
        $expect(!PrivateStorage::file('storage/uploads/company/linked.png', 'company'), 'File link accepted.');
    }
    echo "Private storage configuration, writes and download boundaries passed.\n";
} finally {
    if (is_link($root . '/company/linked.png')) {
        unlink($root . '/company/linked.png');
    }
    if (is_file($file)) {
        unlink($file);
    }
    foreach (array_reverse($owns) as $dir) {
        rmdir($dir);
    }
}
