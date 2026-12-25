<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function build_release_package(string $root, string $version, string $outputDirectory, string $commit, bool $preview = false): array
{
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $outputDirectory = rtrim(str_replace('\\', '/', $outputDirectory), '/');
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('Enable the PHP zip extension on the build machine.');
    }
    if (!is_file($root . '/vendor/autoload.php')) {
        throw new RuntimeException('Run composer install --no-dev before packaging.');
    }
    if (!$preview) {
        $privateKey = openssl_pkey_get_private((string) getenv('OPENHR_SIGNING_KEY_PEM'));
        if (!$privateKey) {
            throw new RuntimeException('Configure OPENHR_SIGNING_KEY_PEM to sign releases or use --unsigned-preview for local tests only.');
        }
    }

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
    $signatureFile = $checksumFile . '.sig';
    $zipFile = $outputDirectory . '/' . $packageName . '.zip';
    foreach ([$tarFile, $archiveFile, $checksumFile, $signatureFile, $zipFile] as $file) {
        if (is_file($file) && !unlink($file)) {
            throw new RuntimeException('Could not replace existing release file: ' . basename($file));
        }
    }

    $phar = new PharData($tarFile);
    $phar->startBuffering();
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException('Could not create the manual installation ZIP.');
    }
    $rootFiles = ['.htaccess', 'index.php', 'README.md', 'CHANGELOG.md'];
    $directories = ['app', 'config', 'cron', 'database', 'install', 'public', 'routes', 'scripts'];
    if (is_dir($root . '/vendor')) {
        $directories[] = 'vendor';
    }
    $excluded = [
        'config/database.php' => true,
        'config/app.key.php' => true,
    ];

    $addFile = static function (string $relative) use ($root, $packageName, $phar, $zip, $excluded): void {
        $relative = str_replace('\\', '/', ltrim($relative, '/'));
        if (str_starts_with($relative, 'config/') && !in_array($relative, [
            'config/app.php', 'config/.htaccess', 'config/app.key.example.php', 'config/database.example.php',
        ], true)) return;
        if (str_ends_with(strtolower($relative), '.sql') && !preg_match(
            '~^database/(?:(?:demo|schema|seeds)|migrations/20[0-9]{2}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-z0-9_]+)\.sql$~D', $relative
        )) return;
        if (isset($excluded[$relative]) || preg_match('~(?:^|/)(?:\.env(?:\..*)?|.*\.(?:pem|key|p12|pfx|log|bak|age|sql.gz|dump|tar|tar.gz|keystore|jks|backup|zip))$~i', $relative)) {
            return;
        }
        $absolute = $root . '/' . $relative;
        if (!is_file($absolute) || is_link($absolute)) {
            return;
        }
        $phar->addFile($absolute, $packageName . '/' . $relative);
        if (!$zip->addFile($absolute, $relative)) {
            throw new RuntimeException('Could not add file to ZIP: ' . $relative);
        }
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
        $zip->addEmptyDir($directory);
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
        'minimum_php' => '8.1.0',
        'commit' => $commit,
    ];
    $metadataJson = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    $phar->addFromString($packageName . '/release.json', $metadataJson);
    if (!$zip->addFromString('release.json', $metadataJson) || !$zip->close()) {
        throw new RuntimeException('Could not finish the installation ZIP.');
    }

    $phar->stopBuffering();
    $phar->compress(Phar::GZ);
    unset($phar);
    if (!unlink($tarFile)) {
        throw new RuntimeException('Could not remove the intermediate release archive.');
    }

    $hash = hash_file('sha256', $archiveFile);
    $zipHash = hash_file('sha256', $zipFile);
    $manifest = $hash . '  ' . basename($archiveFile) . "\n" . $zipHash . '  ' . basename($zipFile) . "\n";
    if (!$hash || !$zipHash || file_put_contents($checksumFile, $manifest, LOCK_EX) !== strlen($manifest)) {
        throw new RuntimeException('Could not create the release checksum.');
    }
    if (!$preview && (!openssl_sign($manifest, $signature, $privateKey, OPENSSL_ALGO_SHA256)
        || file_put_contents($signatureFile, $signature, LOCK_EX) !== strlen($signature))) {
        throw new RuntimeException('Could not sign the release manifest.');
    }

    return [
        'archive' => $archiveFile,
        'zip' => $zipFile,
        'signature' => $preview ? null : $signatureFile,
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
        $result = build_release_package($root, $version, $output, $commit, ($argv[4] ?? '') === '--unsigned-preview');
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } catch (Throwable $exception) {
        fwrite(STDERR, $exception->getMessage() . PHP_EOL);
        exit(1);
    }
}
