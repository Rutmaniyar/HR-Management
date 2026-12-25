<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Database paths stay relative so an installation can move between hosts. */
final class PrivateStorage
{
    public static function root(string $base): string
    {
        $configured = getenv('OPENHR_PRIVATE_STORAGE');
        if ($configured === false || $configured === '') {
            return $base . '/storage/uploads';
        }
        $configured = str_replace('\\', '/', $configured);
        if (!str_starts_with($configured, '/') && !preg_match('~^[a-zA-Z]:/~', $configured)) {
            throw new RuntimeException('Configure a full private upload directory path.');
        }
        $root = realpath($configured);
        if (!$root || !is_dir($root) || !is_writable($root) || dirname($root) === $root) {
            throw new RuntimeException('Private upload storage must exist and be writable.');
        }
        foreach ([$base, $_SERVER['DOCUMENT_ROOT'] ?? ''] as $directory) {
            if ($directory === '' || !($public = realpath($directory))) {
                continue;
            }
            if (self::within($root, $public) || self::within($public, $root)) {
                throw new RuntimeException('Choose a separate private directory outside the website and application folders.');
            }
        }
        return $root;
    }

    public static function path(string $base, string $relative): string
    {
        $path = self::root($base);
        if ($relative === 'storage/uploads') {
            return $path;
        }
        if (!str_starts_with($relative, 'storage/uploads/')) {
            throw new RuntimeException('Invalid private upload location.');
        }
        foreach (explode('/', substr($relative, strlen('storage/uploads/'))) as $part) {
            if (!preg_match('~^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*$~D', $part)) {
                throw new RuntimeException('Invalid private upload path.');
            }
            $path .= DIRECTORY_SEPARATOR . $part;
            if (is_link($path)) {
                throw new RuntimeException('Linked upload paths are not supported.');
            }
        }
        return $path;
    }

    public static function file(string $relative, string $folder): ?string
    {
        $prefix = 'storage/uploads/' . $folder;
        if (!str_starts_with($relative, $prefix . '/')) {
            return null;
        }
        try {
            $file = realpath(self::path(BASE_PATH, $relative));
            $dir = realpath(self::path(BASE_PATH, $prefix));
        } catch (RuntimeException) {
            return null;
        }
        return $file && $dir && self::within($file, $dir) && is_file($file) && is_readable($file) ? $file : null;
    }

    private static function within(string $path, string $parent): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $parent = strtolower($parent);
        }
        return $path === $parent || str_starts_with($path, rtrim($parent, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
    }
}
