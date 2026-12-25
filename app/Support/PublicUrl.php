<?php

namespace App\Support;

final class PublicUrl
{
    public static function normalise(string $value): ?string
    {
        $value = rtrim(trim($value), '/');
        if ($value === '' || strlen($value) > 255 || preg_match('/[\x00-\x20\\\\]/', $value) || !filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($value);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || ($scheme !== 'https' && !($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)))) {
            return null;
        }
        return $value;
    }
}
