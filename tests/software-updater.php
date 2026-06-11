<?php

declare(strict_types=1);

$root = dirname(__DIR__);
define('BASE_PATH', $root);

require $root . '/app/Core/Config.php';
require $root . '/app/Services/SoftwareUpdater.php';

use App\Core\Config;
use App\Services\SoftwareUpdater;

Config::load(require $root . '/config/app.php');

$temporaryRoot = $root . '/storage/cache/software-updater-test-' . bin2hex(random_bytes(5));
$staging = $temporaryRoot . '/storage/cache/staging';
$archive = $temporaryRoot . '/package.tar';

mkdir($temporaryRoot . '/storage/cache', 0750, true);

$removeTree = static function (string $path) use (&$removeTree, $temporaryRoot): void {
    $normalized = str_replace('\\', '/', $path);
    $allowed = str_replace('\\', '/', $temporaryRoot);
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
    $updater = new SoftwareUpdater($temporaryRoot);
    $githubHeaders = new ReflectionMethod($updater, 'githubHeaders');
    $anonymousHeaders = $githubHeaders->invoke($updater, '');
    $authenticatedHeaders = $githubHeaders->invoke($updater, 'test-token');
    if (str_contains(implode("\n", $anonymousHeaders), 'Authorization:')) {
        throw new RuntimeException('Anonymous GitHub requests must not send authorization.');
    }
    if (!in_array('Authorization: Bearer test-token', $authenticatedHeaders, true)) {
        throw new RuntimeException('Optional GitHub authentication header is missing.');
    }

    $versionFromTag = new ReflectionMethod($updater, 'versionFromTag');
    if ($versionFromTag->invoke($updater, 'v1.2.3') !== '1.2.3') {
        throw new RuntimeException('Release tag parsing failed.');
    }

    $releaseAssets = new ReflectionMethod($updater, 'releaseAssets');
    $assetNames = ['hr-system-v1.2.3.tar.gz', 'hr-system-v1.2.3.tar.gz.sha256'];
    $assets = [];
    foreach ($assetNames as $name) {
        $assets[] = [
            'name' => $name,
            'browser_download_url' => 'https://github.com/Rutmaniyar/HR-Management/releases/download/v1.2.3/' . $name,
        ];
    }
    $resolvedAssets = $releaseAssets->invoke($updater, $assets, $assetNames);
    if (array_keys($resolvedAssets) !== $assetNames) {
        throw new RuntimeException('Release asset resolution failed.');
    }

    $managedPath = new ReflectionMethod($updater, 'isManagedPath');

    $managedChecks = [
        'release.json' => true,
        'app/Core/Auth.php' => true,
        'public/assets/app.css' => true,
        'config/database.php' => false,
        'config/app.key.php' => false,
        'storage/uploads/company/logo.png' => false,
        'app/../../config/database.php' => false,
        '../index.php' => false,
        '.env.production' => false,
    ];
    foreach ($managedChecks as $path => $expected) {
        if ($managedPath->invoke($updater, $path) !== $expected) {
            throw new RuntimeException('Managed path check failed for ' . $path);
        }
    }

    $required = [
        '.htaccess',
        'index.php',
        'release.json',
        'app/bootstrap.php',
        'app/Services/MigrationRunner.php',
        'app/Services/SoftwareUpdater.php',
        'config/app.php',
        'database/schema.sql',
        'routes/web.php',
    ];
    $phar = new PharData($archive);
    $contents = [
        '.htaccess' => "RewriteRule ^storage/ - [F,L]\nRewriteRule ^config/ - [F,L]\nRewriteRule ^app/ - [F,L]\n",
        'release.json' => json_encode([
            'schema' => 1,
            'version' => '1.1.0',
            'tag' => 'v1.1.0',
            'repository' => 'Rutmaniyar/HR-Management',
            'commit' => str_repeat('b', 40),
        ], JSON_PRETTY_PRINT),
        'app/bootstrap.php' => "<?php\n// storage/update.lock\n// Retry-After\n",
        'app/Services/SoftwareUpdater.php' => "<?php\nfinal class SoftwareUpdater {}\n// assertSafeRelativePath\n",
        'config/app.php' => "<?php\nreturn ['version' => '1.1.0'];\n",
        'routes/web.php' => "<?php\n// /settings/update/check /settings/update/apply manage_settings\n",
    ];
    foreach ($required as $file) {
        $phar->addFromString('release-root/' . $file, $contents[$file] ?? "<?php\n// updater test fixture\n");
    }
    $phar->addFromString('release-root/config/database.php', "<?php\nreturn ['password' => 'must-not-deploy'];\n");
    $phar->addFromString('release-root/storage/uploads/private.txt', 'must-not-deploy');
    unset($phar);

    $extract = new ReflectionMethod($updater, 'extractArchive');
    $manifest = $extract->invoke($updater, $archive, $staging);
    $validate = new ReflectionMethod($updater, 'validatePackage');
    $validate->invoke($updater, $staging, $manifest, [
        'version' => '1.1.0',
        'tag' => 'v1.1.0',
        'sha' => str_repeat('b', 40),
    ]);

    if (in_array('config/database.php', $manifest, true) || in_array('storage/uploads/private.txt', $manifest, true)) {
        throw new RuntimeException('The updater extracted protected installation data.');
    }

    $checksum = $temporaryRoot . '/storage/cache/package.sha256';
    $archiveName = 'hr-system-v1.1.0.tar.gz';
    $expectedHash = str_repeat('a', 64);
    file_put_contents($checksum, $expectedHash . '  ' . $archiveName . PHP_EOL);
    $checksumFromFile = new ReflectionMethod($updater, 'checksumFromFile');
    if ($checksumFromFile->invoke($updater, $checksum, $archiveName) !== $expectedHash) {
        throw new RuntimeException('Release checksum parsing failed.');
    }

    echo "Software updater checks passed.\n";
} finally {
    $removeTree($temporaryRoot);
}
