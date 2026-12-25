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
    $options = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
    if (is_file('C:/xampp/apache/conf/openssl.cnf')) {
        $options['config'] = 'C:/xampp/apache/conf/openssl.cnf';
    }
    $key = openssl_pkey_new($options);
    if (!$key || !openssl_pkey_export($key, $privatePem, null, $options)) {
        throw new RuntimeException('Cannot create test signing key. Check OPENSSL_CONF.');
    }
    putenv('OPENHR_SIGNING_KEY_PEM=' . $privatePem);
    putenv('OPENHR_RELEASE_PUBLIC_KEY_PEM=' . openssl_pkey_get_details($key)['key']);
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

    if (!is_file($result['archive']) || !is_file($result['checksum']) || !is_file($result['signature']) || !is_file($result['zip'])) {
        throw new RuntimeException('Release builder did not create all assets.');
    }

    $checksum = trim((string) file_get_contents($result['checksum']));
    $actualHash = hash_file('sha256', $result['archive']);
    if (!is_string($actualHash) || !str_starts_with($checksum, $actualHash . '  ')) {
        throw new RuntimeException('Release package checksum is invalid.');
    }

    $package = $result['package'];
    if (!str_contains($checksum, hash_file('sha256', $result['zip']) . '  ' . basename($result['zip']))) {
        throw new RuntimeException('ZIP hash is missing.');
    }
    $zip = new ZipArchive();
    if ($zip->open($result['zip']) !== true) {
        throw new RuntimeException('Cannot read the installer ZIP.');
    }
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
        $package . '/app/Services/RtwService.php',
        $package . '/config/app.php',
        $package . '/cron/rtw.php',
        $package . '/database/schema.sql',
        $package . '/database/migrations/2026_09_27_000002_revoke_password_reset_links.sql',
        $package . '/database/migrations/2026_09_27_000003_revoke_sessions_on_reset.sql',
        $package . '/public/manifest.json',
        $package . '/public/service-worker.js',
        $package . '/storage/.htaccess',
        $package . '/storage/uploads/.htaccess',
    ];
    foreach ($required as $file) {
        if (!isset($phar[$file]) || $zip->locateName(substr($file, strlen($package) + 1)) === false) {
            throw new RuntimeException('Release package is missing ' . $file);
        }
    }

    foreach ([
        $package . '/config/database.php',
        $package . '/config/app.key.php',
        $package . '/storage/installed.lock',
    ] as $file) {
        if (isset($phar[$file]) || $zip->locateName(substr($file, strlen($package) + 1)) !== false) {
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
    if (!is_array($metadata) || ($metadata['version'] ?? '') !== $version || ($metadata['commit'] ?? '') !== $commit || ($metadata['minimum_php'] ?? '') !== '8.1.0') {
        throw new RuntimeException('Release package metadata version is invalid.');
    }

    unset($phar);
    gc_collect_cycles();

    $updaterRoot = $output . '/updater-root';
    mkdir($updaterRoot . '/storage/cache', 0750, true);
    $updater = new SoftwareUpdater($updaterRoot);
    $verify = new ReflectionMethod($updater, 'verifyReleaseSignature');
    $verify->invoke($updater, $result['checksum'], $result['signature']);
    $verifyHash = new ReflectionMethod($updater, 'checksumFromFile');
    if ($verifyHash->invoke($updater, $result['checksum'], basename($result['archive'])) !== $actualHash) {
        throw new RuntimeException('Cannot read hash from signed release manifest.');
    }
    file_put_contents($result['checksum'], "changed\n", FILE_APPEND);
    try {
        $verify->invoke($updater, $result['checksum'], $result['signature']);
        throw new LogicException('A changed manifest was accepted.');
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(), 'signature verification failed')) {
            throw $error;
        }
    }
    putenv('OPENHR_RELEASE_PUBLIC_KEY_PEM');
    try {
        $verify->invoke($updater, $result['checksum'], $result['signature']);
        throw new LogicException('An unconfigured installation accepted a release.');
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(), 'OPENHR_RELEASE_PUBLIC_KEY_PEM')) {
            throw $error;
        }
    }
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
    unset($phar, $zip);
    gc_collect_cycles();
    $removeTree($output);
}
