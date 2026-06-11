<?php

declare(strict_types=1);

function build_release_package(string $root, string $version, string $outputDirectory, string $commit): array
{
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $outputDirectory = rtrim(str_replace('\\', '/', $outputDirectory), '/');

    if (!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $version)) {
        throw new RuntimeException('Release version must use stable semantic versioning, for example 1.2.3.');
    }
    $commit = strtolower(trim($commit));
    if (!preg_match('/^[a-f0-9]{40}$/', $commit)) {
        throw new RuntimeException('Release commit must be a full Git commit SHA.');
    }

    $appConfig = require $root . '/config/app.php';
    if (!is_array($appConfig) || (string) ($appConfig['version'] ?? '') !== $version) {
        throw new RuntimeException('The release version must match config/app.php.');
    }

    $updates = (array) ($appConfig['updates'] ?? []);
    $repository = (string) ($updates['repository'] ?? '');
    $assetPrefix = (string) ($updates['asset_prefix'] ?? 'hr-system');
    if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repository)
        || !preg_match('/^[A-Za-z0-9._-]+$/', $assetPrefix)) {
        throw new RuntimeException('The release repository or asset prefix is invalid.');
    }

    if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0755, true) && !is_dir($outputDirectory)) {
        throw new RuntimeException('Could not create the release output directory.');
    }

    $packageName = $assetPrefix . '-v' . $version;
    $tarFile = $outputDirectory . '/' . $packageName . '.tar';
    $archiveFile = $tarFile . '.gz';
    $checksumFile = $archiveFile . '.sha256';
    foreach ([$tarFile, $archiveFile, $checksumFile] as $file) {
        if (is_file($file) && !unlink($file)) {
            throw new RuntimeException('Could not replace existing release file: ' . basename($file));
        }
    }

    $phar = new PharData($tarFile);
    $rootFiles = ['.htaccess', 'index.php', 'README.md', 'CHANGELOG.md'];
    $directories = ['app', 'config', 'cron', 'database', 'install', 'public', 'routes', 'scripts'];
    if (is_dir($root . '/vendor')) {
        $directories[] = 'vendor';
    }
    $excluded = [
        'config/database.php' => true,
        'config/app.key.php' => true,
    ];

    $addFile = static function (string $relative) use ($root, $packageName, $phar, $excluded): void {
        $relative = str_replace('\\', '/', ltrim($relative, '/'));
        if (isset($excluded[$relative])) {
            return;
        }
        $absolute = $root . '/' . $relative;
        if (!is_file($absolute) || is_link($absolute)) {
            return;
        }
        $phar->addFile($absolute, $packageName . '/' . $relative);
    };

    foreach ($rootFiles as $file) {
        if (is_file($root . '/' . $file)) {
            $addFile($file);
        }
    }

    foreach ($directories as $directory) {
        if (!is_dir($root . '/' . $directory)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }
            $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $root)) + 1);
            $addFile($relative);
        }
    }

    foreach (['storage', 'storage/backups', 'storage/cache', 'storage/logs', 'storage/uploads'] as $directory) {
        $phar->addEmptyDir($packageName . '/' . $directory);
    }
    foreach (['storage/.htaccess', 'storage/backups/.htaccess', 'storage/logs/.htaccess', 'storage/uploads/.htaccess'] as $file) {
        $addFile($file);
    }

    $metadata = [
        'schema' => 1,
        'name' => (string) ($appConfig['name'] ?? 'HR System'),
        'version' => $version,
        'tag' => 'v' . $version,
        'repository' => $repository,
        'minimum_php' => '8.0.0',
        'commit' => $commit,
    ];
    $phar->addFromString(
        $packageName . '/release.json',
        json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL
    );

    $phar->compress(Phar::GZ);
    unset($phar);
    if (!unlink($tarFile)) {
        throw new RuntimeException('Could not remove the intermediate release archive.');
    }

    $hash = hash_file('sha256', $archiveFile);
    if (!is_string($hash) || file_put_contents($checksumFile, $hash . '  ' . basename($archiveFile) . PHP_EOL, LOCK_EX) === false) {
        throw new RuntimeException('Could not create the release checksum.');
    }

    return [
        'archive' => $archiveFile,
        'checksum' => $checksumFile,
        'package' => $packageName,
    ];
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $root = dirname(__DIR__);
    $version = (string) ($argv[1] ?? '');
    $output = (string) ($argv[2] ?? ($root . '/dist'));
    $commit = (string) ($argv[3] ?? '');

    try {
        $result = build_release_package($root, $version, $output, $commit);
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } catch (Throwable $exception) {
        fwrite(STDERR, $exception->getMessage() . PHP_EOL);
        exit(1);
    }
}
