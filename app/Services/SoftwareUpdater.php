<?php

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Encryption;
use PharData;
use RecursiveIteratorIterator;
use RuntimeException;

final class SoftwareUpdater
{
    private string $basePath;
    private string $storagePath;
    private array $config;

    public function __construct(?string $basePath = null)
    {
        $this->basePath = rtrim($basePath ?? BASE_PATH, '/\\');
        $this->storagePath = $this->basePath . '/storage';
        $this->config = (array) Config::get('updates', []);
    }

    public function status(bool $force = false): array
    {
        $this->assertRuntimeRequirements(false);
        $state = $this->readState();
        $currentSha = $this->currentSha($state);
        $currentVersion = $this->currentVersion($state);

        if (!$force) {
            return $this->statusPayload($state, $currentSha, $currentVersion, true);
        }

        $token = $this->token($state);
        try {
            $latest = $this->latestRelease($token);
        } catch (\Throwable $exception) {
            if ($force) {
                throw $exception;
            }
            return $this->statusPayload($state, $currentSha, $currentVersion, true, $exception->getMessage());
        }
        $state = $this->storeLatestRelease($state, $latest);
        $this->writeState($state);

        return $this->statusPayload($state, $currentSha, $currentVersion, true);
    }

    public function saveToken(string $token): void
    {
        $this->assertRuntimeRequirements(false);
        $token = trim($token);
        if ($token === '') {
            return;
        }
        if (strlen($token) < 20 || strlen($token) > 512 || str_contains($token, "\n") || str_contains($token, "\r")) {
            throw new RuntimeException('Enter a valid GitHub access token.');
        }

        $repository = (string) ($this->config['repository'] ?? '');
        $this->assertRepository($repository);
        $this->githubJson('https://api.github.com/repos/' . $repository, $token);
        $state = $this->readState();
        $state['github_token_encrypted'] = Encryption::encrypt($token);
        $this->writeState($state);
    }

    public function clearToken(): void
    {
        $state = $this->readState();
        unset($state['github_token_encrypted']);
        $this->writeState($state);
    }

    public function applyLatest(): array
    {
        if (getenv('OPENHR_CONTAINER') === '1') {
            throw new RuntimeException('Deploy a new image through Coolify.');
        }
        $this->assertRuntimeRequirements(true);

        $state = $this->readState();
        $token = $this->token($state);

        $latest = $this->latestRelease($token);
        $currentSha = $this->currentSha($state);
        $currentVersion = $this->currentVersion($state);
        if (!version_compare($latest['version'], $currentVersion, '>')) {
            return [
                'updated' => false,
                'version' => $currentVersion,
                'sha' => $currentSha,
                'migrations' => [],
                'backup' => null,
            ];
        }

        $lock = $this->acquireLock();
        $workspace = $this->storagePath . '/cache/software-update-' . bin2hex(random_bytes(8));
        $backupRoot = $this->storagePath . '/backups/software-update-' . date('Ymd-His') . '-v' . $latest['version'];
        $backup = null;

        try {
            $this->makeDirectory($workspace);
            $this->makeDirectory($backupRoot);

            $archive = $workspace . '/' . $latest['archive_name'];
            $this->downloadReleaseAssets($latest, $archive, $workspace . '/' . $latest['checksum_name']);
            $staging = $workspace . '/staging';
            $manifest = $this->extractArchive($archive, $staging);
            $this->validatePackage($staging, $manifest, $latest);
            DatabaseBackupService::create(Database::connection(), $backupRoot . '/database.sql.enc');

            $oldManifest = array_values(array_filter((array) ($state['managed_files'] ?? []), 'is_string'));
            $backup = $this->backupFiles(array_values(array_unique(array_merge($manifest, $oldManifest))), $backupRoot . '/files');
            $this->deployFiles($staging, $manifest, $oldManifest);

            require_once $this->basePath . '/app/Services/MigrationRunner.php';
            $migrations = MigrationRunner::run(Database::connection(), $this->basePath . '/database/migrations');

            $state['applied_sha'] = $latest['sha'];
            $state['applied_version'] = $latest['version'];
            $state['applied_tag'] = $latest['tag'];
            $state['applied_at'] = gmdate('c');
            $state = $this->storeLatestRelease($state, $latest);
            $state['managed_files'] = $manifest;
            $state['last_backup'] = $this->relativePath($backupRoot);
            $this->writeState($state);

            return [
                'updated' => true,
                'version' => $latest['version'],
                'sha' => $latest['sha'],
                'migrations' => $migrations,
                'backup' => $this->relativePath($backupRoot),
            ];
        } catch (\Throwable $exception) {
            if (is_array($backup)) {
                try {
                    $this->restoreFiles($backup);
                } catch (\Throwable $rollbackException) {
                    if (function_exists('app_log')) {
                        app_log('Software update rollback failed: ' . $rollbackException->getMessage());
                    }
                }
            }
            throw new RuntimeException('Software update failed: ' . $exception->getMessage(), 0, $exception);
        } finally {
            $this->removeTree($workspace);
            $this->releaseLock($lock);
        }
    }

    private function latestRelease(string $token = ''): array
    {
        $repository = (string) ($this->config['repository'] ?? '');
        $this->assertRepository($repository);

        $response = $this->githubJson(
            'https://api.github.com/repos/' . $repository . '/releases/latest',
            $token
        );
        if (!empty($response['draft']) || !empty($response['prerelease'])) {
            throw new RuntimeException('GitHub returned a non-stable release.');
        }

        $tag = trim((string) ($response['tag_name'] ?? ''));
        $version = $this->versionFromTag($tag);
        $assetPrefix = (string) ($this->config['asset_prefix'] ?? 'hr-system');
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $assetPrefix)) {
            throw new RuntimeException('The release asset configuration is invalid.');
        }
        $archiveName = $assetPrefix . '-v' . $version . '.tar.gz';
        $checksumName = $archiveName . '.sha256';
        $signatureName = $checksumName . '.sig';
        $assets = $this->releaseAssets((array) ($response['assets'] ?? []), [$archiveName, $checksumName, $signatureName]);
        $sha = $this->resolveTagCommit($tag, $token);

        return [
            'version' => $version,
            'tag' => $tag,
            'sha' => $sha,
            'message' => trim((string) ($response['name'] ?? '')) ?: 'HR System ' . $tag,
            'date' => (string) ($response['published_at'] ?? ''),
            'url' => (string) ($response['html_url'] ?? ''),
            'archive_name' => $archiveName,
            'archive_url' => $assets[$archiveName],
            'checksum_name' => $checksumName,
            'checksum_url' => $assets[$checksumName],
            'signature_url' => $assets[$signatureName],
        ];
    }

    private function assertRepository(string $repository): void
    {
        if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repository)) {
            throw new RuntimeException('The update repository configuration is invalid.');
        }
    }

    private function versionFromTag(string $tag): string
    {
        if (!preg_match('/^v?([0-9]+\.[0-9]+\.[0-9]+)$/', $tag, $matches)) {
            throw new RuntimeException('The latest release tag is not a stable semantic version.');
        }
        return $matches[1];
    }

    private function releaseAssets(array $assets, array $requiredNames): array
    {
        $available = [];
        foreach ($assets as $asset) {
            if (!is_array($asset)) {
                continue;
            }
            $name = (string) ($asset['name'] ?? '');
            $url = (string) ($asset['browser_download_url'] ?? '');
            if ($name !== '' && $url !== '') {
                $available[$name] = $url;
            }
        }

        $result = [];
        foreach ($requiredNames as $name) {
            if (!isset($available[$name])) {
                throw new RuntimeException('The latest release is missing required asset: ' . $name);
            }
            $this->assertReleaseAssetUrl($available[$name]);
            $result[$name] = $available[$name];
        }
        return $result;
    }

    private function resolveTagCommit(string $tag, string $token): string
    {
        $repository = (string) $this->config['repository'];
        $reference = $this->githubJson(
            'https://api.github.com/repos/' . $repository . '/git/ref/tags/' . rawurlencode($tag),
            $token
        );
        $object = (array) ($reference['object'] ?? []);

        for ($depth = 0; $depth < 3; $depth++) {
            $type = (string) ($object['type'] ?? '');
            $sha = strtolower((string) ($object['sha'] ?? ''));
            if (!preg_match('/^[a-f0-9]{40}$/', $sha)) {
                break;
            }
            if ($type === 'commit') {
                return $sha;
            }
            if ($type !== 'tag') {
                break;
            }
            $tagObject = $this->githubJson(
                'https://api.github.com/repos/' . $repository . '/git/tags/' . $sha,
                $token
            );
            $object = (array) ($tagObject['object'] ?? []);
        }

        throw new RuntimeException('GitHub could not resolve the release tag to a commit.');
    }

    private function githubJson(string $url, string $token = ''): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $this->githubHeaders($token),
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);

        if (!is_string($body) || $status !== 200) {
            if ($status === 404 && str_ends_with($url, '/releases/latest')) {
                throw new RuntimeException('No published stable GitHub Release is available yet.');
            }
            throw new RuntimeException($status === 401 || $status === 403 || $status === 404
                ? ($token === ''
                    ? 'GitHub could not access the public repository. The anonymous API rate limit may have been reached.'
                    : 'GitHub could not authenticate or access the configured repository.')
                : 'GitHub update check failed' . ($error !== '' ? ': ' . $error : '.'));
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('GitHub returned an invalid update response.');
        }
        return $decoded;
    }

    private function downloadReleaseAssets(array $release, string $archive, string $checksum): void
    {
        $maxBytes = max(5, (int) ($this->config['max_archive_mb'] ?? 50)) * 1024 * 1024;
        $this->downloadReleaseAsset((string) $release['checksum_url'], $checksum, 16384);
        $this->downloadReleaseAsset((string) $release['signature_url'], $checksum . '.sig', 4096);
        $this->verifyReleaseSignature($checksum, $checksum . '.sig');
        $expectedHash = $this->checksumFromFile($checksum, (string) $release['archive_name']);
        $this->downloadReleaseAsset((string) $release['archive_url'], $archive, $maxBytes, 100);

        $actualHash = hash_file('sha256', $archive);
        if (!is_string($actualHash) || !hash_equals($expectedHash, strtolower($actualHash))) {
            @unlink($archive);
            throw new RuntimeException('The software update checksum does not match the published release.');
        }
    }

    private function downloadReleaseAsset(string $url, string $destination, int $maxBytes, int $minBytes = 1): void
    {
        $this->assertReleaseAssetUrl($url);
        $handle = fopen($destination, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Could not create a release download file.');
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FILE => $handle,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'HR-System-Updater',
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static function ($resource, float $downloadSize, float $downloaded) use ($maxBytes): int {
                return $downloadSize > $maxBytes || $downloaded > $maxBytes ? 1 : 0;
            },
        ]);
        $ok = curl_exec($curl);
        $downloadStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $effectiveUrl = (string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);
        $downloadError = curl_error($curl);
        fclose($handle);

        $effectiveHost = strtolower((string) parse_url($effectiveUrl, PHP_URL_HOST));
        $allowedHosts = ['github.com', 'release-assets.githubusercontent.com', 'objects.githubusercontent.com'];
        if ($ok !== true || $downloadStatus !== 200 || !is_file($destination) || filesize($destination) < $minBytes
            || filesize($destination) > $maxBytes || !in_array($effectiveHost, $allowedHosts, true)) {
            @unlink($destination);
            throw new RuntimeException('Could not download a valid release asset' . ($downloadError !== '' ? ': ' . $downloadError : '.'));
        }
    }

    private function assertReleaseAssetUrl(string $url): void
    {
        $repository = (string) ($this->config['repository'] ?? '');
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        $requiredPrefix = '/' . $repository . '/releases/download/';
        if ($scheme !== 'https' || $host !== 'github.com' || !str_starts_with($path, $requiredPrefix)) {
            throw new RuntimeException('GitHub returned an invalid release asset URL.');
        }
    }

    private function verifyReleaseSignature(string $file, string $signatureFile): void
    {
        // The trusted key is supplied by the operator independently of the downloaded release.
        $pem = (string) getenv('OPENHR_RELEASE_PUBLIC_KEY_PEM');
        $publicKey = $pem === '' ? false : openssl_pkey_get_public($pem);
        if (!$publicKey) {
            throw new RuntimeException('Configure OPENHR_RELEASE_PUBLIC_KEY_PEM with the verified release public key before updating.');
        }
        $manifest = file_get_contents($file);
        $signature = file_get_contents($signatureFile);
        if ($manifest === false || $signature === false || $signature === ''
            || openssl_verify($manifest, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Release signature verification failed. No update was installed.');
        }
    }

    private function checksumFromFile(string $file, string $archiveName): string
    {
        $contents = file_get_contents($file);
        if (!is_string($contents) || !preg_match(
            '/^([a-f0-9]{64})[ \t]+\*?' . preg_quote($archiveName, '/') . '\r?$/im',
            trim($contents),
            $matches
        )) {
            throw new RuntimeException('The release checksum file is invalid.');
        }
        return strtolower($matches[1]);
    }

    private function extractArchive(string $archive, string $staging): array
    {
        $this->makeDirectory($staging);
        $phar = new PharData($archive);
        $prefix = 'phar://' . str_replace('\\', '/', $archive) . '/';
        $root = null;
        $manifest = [];
        $manifestLookup = [];
        $extractedBytes = 0;
        $maxExtractedBytes = max(20, (int) ($this->config['max_extracted_mb'] ?? 200)) * 1024 * 1024;

        foreach (new RecursiveIteratorIterator($phar) as $path => $file) {
            $normalizedPath = str_replace('\\', '/', (string) $path);
            if (!str_starts_with($normalizedPath, $prefix)) {
                throw new RuntimeException('The update archive contains an invalid path.');
            }
            $archivePath = substr($normalizedPath, strlen($prefix));
            $parts = explode('/', $archivePath);
            $entryRoot = array_shift($parts);
            if ($root === null) {
                $root = $entryRoot;
            } elseif ($entryRoot !== $root) {
                throw new RuntimeException('The update archive contains multiple roots.');
            }

            $relative = implode('/', $parts);
            if ($relative === '') {
                continue;
            }
            $this->assertSafeRelativePath($relative);
            if ($file->isLink()) {
                throw new RuntimeException('Symbolic links are not allowed in update archives.');
            }
            if ($file->isDir() || !$this->isManagedPath($relative)) {
                continue;
            }

            $lookupKey = strtolower($relative);
            if (isset($manifestLookup[$lookupKey])) {
                throw new RuntimeException('The update archive contains duplicate file paths.');
            }
            $manifestLookup[$lookupKey] = true;
            $extractedBytes += max(0, (int) $file->getSize());
            if ($extractedBytes > $maxExtractedBytes) {
                throw new RuntimeException('The extracted update package is too large.');
            }

            $target = $staging . '/' . $relative;
            $this->makeDirectory(dirname($target));
            $source = fopen($file->getPathname(), 'rb');
            $output = fopen($target, 'wb');
            if ($source === false || $output === false || stream_copy_to_stream($source, $output) === false) {
                if (is_resource($source)) {
                    fclose($source);
                }
                if (is_resource($output)) {
                    fclose($output);
                }
                throw new RuntimeException('Could not extract the update archive.');
            }
            fclose($source);
            fclose($output);
            $manifest[] = $relative;
        }

        sort($manifest, SORT_STRING);
        return array_values(array_unique($manifest));
    }

    private function validatePackage(string $staging, array $manifest, ?array $release = null): void
    {
        $required = [
            '.htaccess',
            'index.php',
            'release.json',
            'app/bootstrap.php',
            'app/Services/MigrationRunner.php',
            'app/Services/SoftwareUpdater.php',
            'vendor/autoload.php',
            'vendor/defuse/php-encryption/src/File.php',
            'vendor/phpmailer/phpmailer/src/PHPMailer.php',
            'vendor/spomky-labs/otphp/src/TOTP.php',
            'config/app.php',
            'database/schema.sql',
            'routes/web.php',
        ];
        $available = array_fill_keys($manifest, true);
        foreach ($required as $file) {
            if (!isset($available[$file]) || !is_file($staging . '/' . $file)) {
                throw new RuntimeException('The update package is missing required file: ' . $file);
            }
        }

        $safetyMarkers = [
            '.htaccess' => ['RewriteRule ^storage/ - [F,L]', 'RewriteRule ^config/ - [F,L]', 'RewriteRule ^app/ - [F,L]'],
            'app/bootstrap.php' => ['storage/update.lock', 'Retry-After'],
            'app/Services/SoftwareUpdater.php' => ['final class SoftwareUpdater', 'assertSafeRelativePath'],
            'routes/web.php' => ['/settings/update/check', '/settings/update/apply', 'manage_settings'],
        ];
        foreach ($safetyMarkers as $file => $markers) {
            $contents = file_get_contents($staging . '/' . $file);
            if (!is_string($contents)) {
                throw new RuntimeException('The update package contains an unreadable file: ' . $file);
            }
            foreach ($markers as $marker) {
                if (!str_contains($contents, $marker)) {
                    throw new RuntimeException('The update package does not preserve required safeguards in ' . $file . '.');
                }
            }
        }

        $metadata = json_decode((string) file_get_contents($staging . '/release.json'), true);
        if (!is_array($metadata)
            || (int) ($metadata['schema'] ?? 0) !== 1
            || (string) ($metadata['repository'] ?? '') !== (string) ($this->config['repository'] ?? '')
            || !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', (string) ($metadata['version'] ?? ''))
            || (string) ($metadata['tag'] ?? '') !== 'v' . (string) ($metadata['version'] ?? '')
            || !preg_match('/^[a-f0-9]{40}$/', strtolower((string) ($metadata['commit'] ?? '')))) {
            throw new RuntimeException('The update package release metadata is invalid.');
        }
        if ($release !== null && (string) $metadata['version'] !== (string) ($release['version'] ?? '')) {
            throw new RuntimeException('The update package version does not match the GitHub Release.');
        }
        $minimumPhp = (string) ($metadata['minimum_php'] ?? '');
        if (!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $minimumPhp) || version_compare(PHP_VERSION, $minimumPhp, '<')) {
            throw new RuntimeException('The update package requires a newer PHP version.');
        }
        if ($release !== null
            && ((string) ($metadata['tag'] ?? '') !== (string) ($release['tag'] ?? '')
                || strtolower((string) ($metadata['commit'] ?? '')) !== strtolower((string) ($release['sha'] ?? '')))) {
            throw new RuntimeException('The update package source does not match the GitHub Release tag.');
        }

        $packageConfig = require $staging . '/config/app.php';
        if (!is_array($packageConfig) || (string) ($packageConfig['version'] ?? '') !== (string) $metadata['version']) {
            throw new RuntimeException('The update package application version is inconsistent.');
        }
    }

    private function backupFiles(array $files, string $backupPath): array
    {
        $this->makeDirectory($backupPath);
        $existing = [];
        $missing = [];

        foreach ($files as $relative) {
            if (!$this->isManagedPath($relative)) {
                continue;
            }
            $source = $this->basePath . '/' . $relative;
            if (is_file($source)) {
                $target = $backupPath . '/' . $relative;
                $this->makeDirectory(dirname($target));
                if (!copy($source, $target)) {
                    throw new RuntimeException('Could not back up ' . $relative . '.');
                }
                $existing[] = $relative;
            } else {
                $missing[] = $relative;
            }
        }

        $manifest = ['path' => $backupPath, 'existing' => $existing, 'missing' => $missing];
        $encoded = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded) || file_put_contents(dirname($backupPath) . '/files.json', $encoded . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the code backup manifest.');
        }
        return $manifest;
    }

    private function deployFiles(string $staging, array $newManifest, array $oldManifest): void
    {
        foreach ($newManifest as $relative) {
            $source = $staging . '/' . $relative;
            $target = $this->basePath . '/' . $relative;
            $this->makeDirectory(dirname($target));
            $temporary = $target . '.update-' . bin2hex(random_bytes(4));
            if (!copy($source, $temporary)) {
                throw new RuntimeException('Could not stage updated file: ' . $relative);
            }
            @chmod($temporary, 0644);
            if (is_file($target) && !unlink($target)) {
                @unlink($temporary);
                throw new RuntimeException('Could not replace file: ' . $relative);
            }
            if (!rename($temporary, $target)) {
                @unlink($temporary);
                throw new RuntimeException('Could not install file: ' . $relative);
            }
        }

        $newLookup = array_fill_keys($newManifest, true);
        foreach ($oldManifest as $relative) {
            if (!isset($newLookup[$relative]) && $this->isManagedPath($relative)) {
                $target = $this->basePath . '/' . $relative;
                if (is_file($target) && !unlink($target)) {
                    throw new RuntimeException('Could not remove obsolete file: ' . $relative);
                }
            }
        }
    }

    private function restoreFiles(array $backup): void
    {
        foreach ((array) ($backup['missing'] ?? []) as $relative) {
            $target = $this->basePath . '/' . $relative;
            if (is_file($target)) {
                @unlink($target);
            }
        }
        foreach ((array) ($backup['existing'] ?? []) as $relative) {
            $source = $backup['path'] . '/' . $relative;
            $target = $this->basePath . '/' . $relative;
            $this->makeDirectory(dirname($target));
            if (!copy($source, $target)) {
                throw new RuntimeException('Could not restore ' . $relative . '.');
            }
        }
    }

    private function isManagedPath(string $relative): bool
    {
        $relative = str_replace('\\', '/', ltrim($relative, '/'));
        if ($relative === '' || str_contains($relative, "\0") || preg_match('/^[A-Za-z]:/', $relative)) {
            return false;
        }
        foreach (explode('/', $relative) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }
        if (in_array($relative, ['.htaccess', 'index.php', 'release.json', 'composer.json', 'composer.lock'], true)) {
            return true;
        }
        if (in_array($relative, ['config/database.php', 'config/app.key.php'], true) || str_starts_with($relative, '.env')) {
            return false;
        }
        foreach (['app/', 'config/', 'cron/', 'database/', 'install/', 'public/', 'routes/', 'scripts/', 'vendor/'] as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }
        return false;
    }

    private function assertSafeRelativePath(string $relative): void
    {
        if ($relative === '' || str_contains($relative, "\0") || str_starts_with($relative, '/')
            || preg_match('/^[A-Za-z]:/', $relative)) {
            throw new RuntimeException('The update archive contains an unsafe path.');
        }
        foreach (explode('/', str_replace('\\', '/', $relative)) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new RuntimeException('The update archive contains path traversal.');
            }
        }
    }

    private function statusPayload(array $state, string $currentSha, string $currentVersion, bool $configured, ?string $error = null): array
    {
        $latestSha = (string) ($state['latest_sha'] ?? '');
        $latestVersion = (string) ($state['latest_version'] ?? '');
        return [
            'configured' => $configured,
            'repository' => (string) ($this->config['repository'] ?? ''),
            'channel' => (string) ($this->config['channel'] ?? 'stable'),
            'current_version' => $currentVersion,
            'current_sha' => $currentSha,
            'latest_version' => $latestVersion,
            'latest_tag' => (string) ($state['latest_tag'] ?? ''),
            'latest_sha' => $latestSha,
            'update_available' => $latestVersion !== '' && version_compare($latestVersion, $currentVersion, '>'),
            'latest_message' => (string) ($state['latest_message'] ?? ''),
            'latest_date' => (string) ($state['latest_date'] ?? ''),
            'latest_url' => (string) ($state['latest_url'] ?? ''),
            'checked_at' => (string) ($state['checked_at'] ?? ''),
            'applied_at' => (string) ($state['applied_at'] ?? ''),
            'last_backup' => (string) ($state['last_backup'] ?? ''),
            'token_saved' => !empty($state['github_token_encrypted']),
            'keys_configured' => (bool) getenv('OPENHR_RELEASE_PUBLIC_KEY_PEM') && (bool) getenv('OPENHR_BACKUP_KEY'),
            'error' => $error,
        ];
    }

    private function storeLatestRelease(array $state, array $release): array
    {
        $state['latest_version'] = $release['version'];
        $state['latest_tag'] = $release['tag'];
        $state['latest_sha'] = $release['sha'];
        $state['latest_message'] = $release['message'];
        $state['latest_date'] = $release['date'];
        $state['latest_url'] = $release['url'];
        $state['checked_at'] = gmdate('c');
        return $state;
    }

    private function currentVersion(array $state): string
    {
        $configured = (string) Config::get('version', '0.0.0');
        if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $configured)) {
            return $configured;
        }

        $stored = (string) ($state['applied_version'] ?? '');
        return preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $stored) ? $stored : '0.0.0';
    }

    private function currentSha(array $state): string
    {
        $stored = strtolower((string) ($state['applied_sha'] ?? ''));
        if (preg_match('/^[a-f0-9]{40}$/', $stored)) {
            return $stored;
        }

        $git = $this->gitHead();
        if ($git !== null) {
            return $git;
        }

        $baseline = strtolower((string) ($this->config['baseline_sha'] ?? ''));
        return preg_match('/^[a-f0-9]{40}$/', $baseline) ? $baseline : str_repeat('0', 40);
    }

    private function gitHead(): ?string
    {
        $headFile = $this->basePath . '/.git/HEAD';
        if (!is_file($headFile)) {
            return null;
        }
        $head = trim((string) file_get_contents($headFile));
        if (preg_match('/^[a-f0-9]{40}$/i', $head)) {
            return strtolower($head);
        }
        if (str_starts_with($head, 'ref: ')) {
            $reference = trim(substr($head, 5));
            if (!preg_match('/^[A-Za-z0-9._\/-]+$/', $reference)) {
                return null;
            }
            $referenceFile = $this->basePath . '/.git/' . $reference;
            if (is_file($referenceFile)) {
                $sha = trim((string) file_get_contents($referenceFile));
                return preg_match('/^[a-f0-9]{40}$/i', $sha) ? strtolower($sha) : null;
            }
            $packedRefs = $this->basePath . '/.git/packed-refs';
            if (is_file($packedRefs)) {
                foreach (file($packedRefs, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                    if ($line[0] === '#' || $line[0] === '^') {
                        continue;
                    }
                    [$sha, $name] = array_pad(preg_split('/\s+/', trim($line), 2) ?: [], 2, '');
                    if ($name === $reference && preg_match('/^[a-f0-9]{40}$/i', $sha)) {
                        return strtolower($sha);
                    }
                }
            }
        }
        return null;
    }

    private function token(array $state): string
    {
        $encrypted = (string) ($state['github_token_encrypted'] ?? '');
        return $encrypted === '' ? '' : Encryption::decrypt($encrypted);
    }

    private function readState(): array
    {
        $file = $this->stateFile();
        if (!is_file($file)) {
            return [];
        }
        $state = json_decode((string) file_get_contents($file), true);
        return is_array($state) ? $state : [];
    }

    private function writeState(array $state): void
    {
        $this->makeDirectory(dirname($this->stateFile()));
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $temporary = $this->stateFile() . '.tmp-' . bin2hex(random_bytes(4));
        if (!is_string($json) || file_put_contents($temporary, $json . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('Could not save software update state.');
        }
        @chmod($temporary, 0600);
        if (is_file($this->stateFile()) && !@unlink($this->stateFile())) {
            @unlink($temporary);
            throw new RuntimeException('Could not replace software update state.');
        }
        if (!@rename($temporary, $this->stateFile())) {
            @unlink($temporary);
            throw new RuntimeException('Could not replace software update state.');
        }
    }

    private function stateFile(): string
    {
        return $this->storagePath . '/update-state.json';
    }

    private function githubHeaders(string $token): array
    {
        $headers = [
            'Accept: application/vnd.github+json',
            'User-Agent: HR-System-Updater',
            'X-GitHub-Api-Version: 2026-03-10',
        ];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        return $headers;
    }

    private function assertRuntimeRequirements(bool $forApply): void
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required for software updates.');
        }
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('The PHP OpenSSL extension is required for software updates.');
        }
        if ($forApply && (!class_exists(PharData::class) || !extension_loaded('zlib'))) {
            throw new RuntimeException('The PHP Phar and zlib extensions are required to install updates.');
        }
        if ($forApply && (!is_dir($this->basePath) || !is_writable($this->basePath))) {
            throw new RuntimeException('The application directory must be writable to install updates.');
        }
    }

    private function acquireLock()
    {
        $file = $this->storagePath . '/update.lock';
        if (is_file($file) && filemtime($file) !== false && filemtime($file) < time() - 3600) {
            @unlink($file);
        }
        $handle = @fopen($file, 'x');
        if ($handle === false) {
            throw new RuntimeException('Another software update is already running.');
        }
        fwrite($handle, gmdate('c') . PHP_EOL);
        fflush($handle);
        return $handle;
    }

    private function releaseLock($handle): void
    {
        if (is_resource($handle)) {
            fclose($handle);
        }
        @unlink($this->storagePath . '/update.lock');
    }

    private function makeDirectory(string $directory): void
    {
        $normalized = str_replace('\\', '/', $directory);
        $storage = str_replace('\\', '/', $this->storagePath);
        $mode = str_starts_with($normalized, $storage . '/') || $normalized === $storage ? 0750 : 0755;
        if (!is_dir($directory) && !mkdir($directory, $mode, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create directory: ' . $this->relativePath($directory));
        }
    }

    private function removeTree(string $path): void
    {
        if ($path === '' || !str_starts_with(str_replace('\\', '/', $path), str_replace('\\', '/', $this->storagePath . '/cache/'))
            || !is_dir($path)) {
            return;
        }
        $items = scandir($path);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $target = $path . '/' . $item;
            if (is_dir($target) && !is_link($target)) {
                $this->removeTree($target);
            } else {
                @unlink($target);
            }
        }
        @rmdir($path);
    }

    private function relativePath(string $path): string
    {
        $base = str_replace('\\', '/', $this->basePath) . '/';
        $normalized = str_replace('\\', '/', $path);
        return str_starts_with($normalized, $base) ? substr($normalized, strlen($base)) : $normalized;
    }
}
