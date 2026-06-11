<?php

declare(strict_types=1);

$root = dirname(__DIR__);
define('BASE_PATH', $root);

require $root . '/app/Core/Config.php';
require $root . '/app/Services/SoftwareUpdater.php';

use App\Core\Config;
use App\Services\SoftwareUpdater;

Config::load(require $root . '/config/app.php');

$output = $root . '/storage/cache/release-package-test-' . bin2hex(random_bytes(5));
$phar = null;

$removeTree = static function (string $path) use (&$removeTree, $output): void {
    $normalized = str_replace('\\', '/', $path);
    $allowed = str_replace('\\', '/', $output);
    if (!str_starts_with($normalized, $allowed) || !file_exists($path)) {
        return;
    }
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $removeTree($path . '/' . $item);
            }
        }
        rmdir($path);
        return;
    }
    unlink($path);
};

try {
    $config = require $root . '/config/app.php';
    $version = (string) $config['version'];
    $commit = str_repeat('c', 40);
    $descriptorSpec = [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open([PHP_BINARY, $root . '/scripts/build-release.php', $version, $output, $commit], $descriptorSpec, $pipes, $root);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the release package builder.');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0) {
        throw new RuntimeException('Release package builder failed: ' . trim((string) $stderr));
    }

    $result = json_decode((string) $stdout, true);
    if (!is_array($result)) {
        throw new RuntimeException('Release package builder returned invalid output.');
    }

    if (!is_file($result['archive']) || !is_file($result['checksum'])) {
        throw new RuntimeException('Release builder did not create both assets.');
    }

    $checksum = trim((string) file_get_contents($result['checksum']));
    $actualHash = hash_file('sha256', $result['archive']);
    if (!is_string($actualHash) || !str_starts_with($checksum, $actualHash . '  ')) {
        throw new RuntimeException('Release package checksum is invalid.');
    }

    $package = $result['package'];
    $archiveForRead = ltrim(substr(
        str_replace('\\', '/', $result['archive']),
        strlen(str_replace('\\', '/', $root))
    ), '/');
    $phar = new PharData($archiveForRead);
    $required = [
        $package . '/.htaccess',
        $package . '/index.php',
        $package . '/release.json',
        $package . '/app/bootstrap.php',
        $package . '/config/app.php',
        $package . '/database/schema.sql',
        $package . '/storage/.htaccess',
    ];
    foreach ($required as $file) {
        if (!isset($phar[$file])) {
            throw new RuntimeException('Release package is missing ' . $file);
        }
    }

    foreach ([
        $package . '/config/database.php',
        $package . '/config/app.key.php',
        $package . '/storage/installed.lock',
    ] as $file) {
        if (isset($phar[$file])) {
            throw new RuntimeException('Release package contains protected file ' . $file);
        }
    }

    $metadataContent = null;
    foreach (new RecursiveIteratorIterator($phar) as $path => $file) {
        if (str_ends_with(str_replace('\\', '/', (string) $path), '/' . $package . '/release.json')) {
            $metadataContent = $file->getContent();
            break;
        }
    }
    $metadata = json_decode((string) $metadataContent, true);
    if (!is_array($metadata) || ($metadata['version'] ?? '') !== $version || ($metadata['commit'] ?? '') !== $commit) {
        throw new RuntimeException('Release package metadata version is invalid.');
    }

    unset($phar);
    gc_collect_cycles();

    $updaterRoot = $output . '/updater-root';
    mkdir($updaterRoot . '/storage/cache', 0750, true);
    $updater = new SoftwareUpdater($updaterRoot);
    $staging = $updaterRoot . '/storage/cache/staging';
    $extract = new ReflectionMethod($updater, 'extractArchive');
    $manifest = $extract->invoke($updater, $result['archive'], $staging);
    $validate = new ReflectionMethod($updater, 'validatePackage');
    $validate->invoke($updater, $staging, $manifest, [
        'version' => $version,
        'tag' => 'v' . $version,
        'sha' => $commit,
    ]);

    echo "Release package checks passed.\n";
} finally {
    unset($phar);
    gc_collect_cycles();
    $removeTree($output);
}
