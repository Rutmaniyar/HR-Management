<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class LicenseService
{
    private const CACHE = BASE_PATH . '/storage/license.json';
    private const MAX_BYTES = 16384;
    private static ?string $state = null;

    private static function configured(): bool
    {
        foreach (['ID', 'URL', 'PUBLIC_KEY_PEM', 'TOKEN'] as $name) {
            if ((string)getenv('OPENHR_LICENSE_' . $name) !== '') return true;
        }
        return false;
    }

    private static function validateConfig(): void
    {
        $url = (string)getenv('OPENHR_LICENSE_URL');
        if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/D', (string)getenv('OPENHR_LICENSE_ID'))
            || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null || !getenv('OPENHR_LICENSE_PUBLIC_KEY_PEM')
            || preg_match('/[\x00-\x20\x7f]/', (string)getenv('OPENHR_LICENSE_TOKEN'))) {
            throw new RuntimeException('Invalid licensing configuration.');
        }
    }

    private static function verify(string $json): array
    {
        $doc = json_decode($json, true, 5, JSON_THROW_ON_ERROR);
        $body = base64_decode($doc['payload'] ?? '', true);
        $signature = base64_decode($doc['signature'] ?? '', true);
        $key = @openssl_pkey_get_public((string)getenv('OPENHR_LICENSE_PUBLIC_KEY_PEM'));
        if (!$body || !$signature || !$key || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA
            || openssl_verify($body, $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Invalid signature.');
        }
        $claims = json_decode($body, true, 5, JSON_THROW_ON_ERROR);
        if (($claims['installation'] ?? null) !== getenv('OPENHR_LICENSE_ID')
            || !in_array($claims['status'] ?? null, ['active','suspended'], true)
            || !is_int($claims['issued_at'] ?? null) || !is_int($claims['expires_at'] ?? null)
            || $claims['issued_at'] > time() || $claims['expires_at'] <= $claims['issued_at']
            || !is_int($claims['revision'] ?? 0)) {
            throw new RuntimeException('Invalid claims.');
        }
        return $claims;
    }

    public static function status(): string
    {
        if (self::$state !== null) return self::$state;
        if (!self::configured()) return self::$state = 'unmanaged';
        try {
            self::validateConfig();
            $claims = self::verify((string)@file_get_contents(self::CACHE, false, null, 0, self::MAX_BYTES));
            if ($claims['status'] === 'suspended') return self::$state = 'suspended';
            if ($claims['expires_at'] <= time()) return self::$state = 'expired';
            $age = time() - (int)filemtime(self::CACHE);
            return self::$state = ($age < 0 || $age >= 72 * 3600) ? 'stale' : 'active';
        } catch (\Throwable) {
            return self::$state = 'unverified';
        }
    }

    public static function writable(): bool
    {
        return in_array(self::status(), ['active','unmanaged'], true);
    }

    public static function refresh(): void
    {
        if (PHP_SAPI !== 'cli') throw new RuntimeException();
        self::validateConfig();
        $curl = curl_init(getenv('OPENHR_LICENSE_URL'));
        $token = (string)getenv('OPENHR_LICENSE_TOKEN');
        $json = '';
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $token === '' ? [] : ['Authorization: Bearer ' . $token],
            CURLOPT_WRITEFUNCTION => static function ($handle, $data) use (&$json): int {
                if (strlen($json) + strlen($data) > self::MAX_BYTES) return 0;
                $json .= $data;
                return strlen($data);
            },
        ]);
        if (!curl_exec($curl) || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
            throw new RuntimeException('License endpoint unavailable.');
        }
        self::accept($json);
    }

    public static function accept(string $json): void
    {
        if (PHP_SAPI !== 'cli' || strlen($json) > self::MAX_BYTES) throw new RuntimeException();
        self::validateConfig();
        $claims = self::verify($json);
        $lock = fopen(self::CACHE . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException();
        $temp = self::CACHE . '.tmp';
        try {
            clearstatcache(true, self::CACHE);
            if (is_file(self::CACHE)) {
                $old = self::verify((string)file_get_contents(self::CACHE));
                if ($claims['issued_at'] < $old['issued_at'] || ($claims['revision'] ?? 0) < ($old['revision'] ?? 0)
                    || (($claims['revision'] ?? 0) === ($old['revision'] ?? 0) && $claims !== $old)) {
                    throw new RuntimeException('Outdated license.');
                }
            }
            if (file_put_contents($temp, $json) !== strlen($json) || !chmod($temp, 0600) || !rename($temp, self::CACHE)) {
                throw new RuntimeException('Cannot save license.');
            }
            self::$state = null;
        } finally {
            if (is_file($temp)) unlink($temp);
            fclose($lock);
        }
    }
}
