<?php
declare(strict_types=1);

// Run on the owner's publishing host. No application or database access is needed.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function previousLicense(string $path, string $id, string $publicKey): array
{
    $json = file_get_contents($path, false, null, 0, 16385);
    if ($json === false || strlen($json) > 16384) {
        throw new RuntimeException('Cannot read the existing license.');
    }
    $envelope = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
    $payload = base64_decode($envelope['payload'] ?? '', true);
    $signature = base64_decode($envelope['signature'] ?? '', true);
    if (!$payload || !$signature || openssl_verify($payload, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
        throw new RuntimeException('Existing signature failed verification. Check the signing key and file.');
    }
    $license = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
    if (($license['installation'] ?? '') !== $id || !in_array($license['status'] ?? '', ['active', 'suspended'], true)
        || !is_int($license['issued_at'] ?? null) || !is_int($license['expires_at'] ?? null)) {
        throw new RuntimeException('Invalid license or installation mismatch.');
    }
    return $license;
}

function publishLicense(array $args): void
{
    $action = $args[1] ?? '';
    $id = $args[2] ?? '';
    $addDays = in_array($action, ['issue', 'renew'], true);
    if ((!$addDays && !in_array($action, ['suspend', 'reactivate'], true)) || count($args) !== ($addDays ? 4 : 3)
        || !preg_match('/\A[A-Za-z0-9_-]{8,80}\z/', $id)
        || ($addDays && !preg_match('/\A[1-9][0-9]{0,4}\z/', $args[3]))) {
        throw new RuntimeException('Usage: php publish.php (issue|renew) ID DAYS or php publish.php (suspend|reactivate) ID');
    }
    $directory = getenv('OPENHR_LICENSE_DIRECTORY');
    $keyPath = getenv('OPENHR_LICENSE_PRIVATE_KEY_FILE');
    $directory = $directory ? realpath($directory) : false;
    $keyPath = $keyPath ? realpath($keyPath) : false;
    if (!$directory || !is_dir($directory) || !$keyPath || !is_file($keyPath)
        || str_starts_with($keyPath, $directory . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Set OPENHR_LICENSE_DIRECTORY and OPENHR_LICENSE_PRIVATE_KEY_FILE. Keep the private key outside the served directory.');
    }
    $key = openssl_pkey_get_private(file_get_contents($keyPath));
    $details = $key ? openssl_pkey_get_details($key) : false;
    if (!$details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
        throw new RuntimeException('Use a dedicated RSA private key of 2048 bits or more.');
    }

    // Serialise the full read/modify/replace sequence, including concurrent renewals.
    $lock = fopen($directory . '/.publish.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Cannot lock the publication directory.');
    }
    $temp = null;
    try {
        $path = $directory . '/' . $id . '.json';
        clearstatcache(true, $path);
        $exists = file_exists($path);
        if (is_link($path) || ($exists && !is_file($path))) {
            throw new RuntimeException('Expected a regular license file.');
        }
        if ($exists === ($action === 'issue')) {
            throw new RuntimeException($exists ? 'Already issued. Use renew.' : 'Unknown installation. Use issue first.');
        }
        $now = time();
        $prior = $exists ? previousLicense($path, $id, $details['key']) : null;
        if (($prior['issued_at'] ?? 0) > $now) {
            throw new RuntimeException('System clock precedes the last issue time. Check UTC synchronisation.');
        }
        $status = match ($action) {
            'suspend' => 'suspended',
            'renew' => $prior['status'],
            default => 'active',
        };
        $expires = $addDays ? max($now, $prior['expires_at'] ?? 0) + (int) $args[3] * 86400 : $prior['expires_at'];
        if ($expires <= $now) {
            throw new RuntimeException('Renew the expired installation before changing status.');
        }
        $payload = json_encode([
            'revision' => ($prior['revision'] ?? 0) + 1, 'installation' => $id, 'status' => $status, 'issued_at' => $now, 'expires_at' => $expires,
        ], JSON_THROW_ON_ERROR);
        if (!openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing failed.');
        }
        $json = json_encode(['payload'=>base64_encode($payload), 'signature'=>base64_encode($signature)], JSON_THROW_ON_ERROR);
        $temp = tempnam($directory, '.license-');
        if (!$temp || realpath(dirname($temp)) !== $directory || file_put_contents($temp, $json) !== strlen($json)
            || !chmod($temp, 0640) || !rename($temp, $path)) {
            throw new RuntimeException('Cannot publish. Check directory ownership and storage space.');
        }
        $temp = null;
        echo $id . ' ' . $status . ' expires ' . gmdate('Y-m-d\TH:i:s\Z', $expires) . PHP_EOL;
    } finally {
        if ($temp && is_file($temp)) {
            unlink($temp);
        }
        fclose($lock);
    }
}

umask(0027);
try {
    publishLicense($argv);
} catch (Throwable $error) {
    fwrite(STDERR, $error instanceof RuntimeException ? $error->getMessage() . PHP_EOL : "Invalid input or publication failure.\n");
    exit(1);
}
