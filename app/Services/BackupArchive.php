<?php

declare(strict_types=1);

namespace App\Services;

use Defuse\Crypto\File;
use Defuse\Crypto\Key;
use PDO;
use RuntimeException;

/** A snapshot is complete only when the encrypted inventory has been written. */
final class BackupArchive
{
    public static function key(): Key
    {
        try {
            return Key::loadFromAsciiSafeString((string) getenv('OPENHR_BACKUP_KEY'));
        } catch (\Throwable) {
            throw new RuntimeException('Configure a separate OPENHR_BACKUP_KEY before backing up or applying updates. See docs/RELEASING.md.');
        }
    }

    public static function seal($source, string $destination, Key $key): void
    {
        self::transform($source, $destination, $key, true);
    }

    private static function transform($source, string $destination, Key $key, bool $encrypt): void
    {
        $output = fopen($destination, 'xb');
        if (!$output) {
            throw new RuntimeException('Backup output must be a new file in a writable directory.');
        }
        @chmod($destination, 0600);
        $complete = false;
        try {
            if ($encrypt) {
                File::encryptResource($source, $output, $key);
            } else {
                File::decryptResource($source, $output, $key);
            }
            if (!fflush($output)) {
                throw new RuntimeException('Backup output could not be flushed.');
            }
            $complete = true;
        } finally {
            fclose($output);
            if (!$complete) {
                @unlink($destination);
            }
        }
    }

    public static function create(PDO $pdo, string $uploads, string $directory): void
    {
        $key = self::key();
        if (!is_dir($uploads) || file_exists($directory) || !mkdir($directory, 0700, true)) {
            throw new RuntimeException('Confirm the uploads location and use a fresh snapshot directory.');
        }
        DatabaseBackupService::create($pdo, $directory . '/database.sql.enc');
        $files = ['database.sql' => hash_file('sha256', $directory . '/database.sql.enc')];
        $uploads = rtrim($uploads, '/\\');
        $paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uploads, \FilesystemIterator::SKIP_DOTS));
        foreach ($paths as $path) {
            if ($path->isLink()) {
                throw new RuntimeException('Backups require regular files in the upload directory.');
            }
            if (!$path->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($path->getPathname(), strlen($uploads) + 1));
            $target = $directory . '/' . count($files) . '.enc';
            $source = fopen($path->getPathname(), 'rb');
            if (!$source) {
                throw new RuntimeException('Cannot open upload for backup.');
            }
            try {
                self::seal($source, $target, $key);
            } finally {
                fclose($source);
            }
            $files['uploads/' . $relative] = hash_file('sha256', $target);
        }
        $inventory = fopen('php://temp', 'w+b');
        try {
            $json = json_encode($files, JSON_THROW_ON_ERROR);
            if (fwrite($inventory, $json) !== strlen($json)) {
                throw new RuntimeException('Cannot write inventory.');
            }
            rewind($inventory);
            self::seal($inventory, $directory . '/inventory.enc', $key);
        } finally {
            fclose($inventory);
        }
    }

    /** Extract to a fresh staging directory only. Never connect to the restored database. */
    public static function restore(string $source, string $destination): void
    {
        $key = self::key();
        if (file_exists($destination) || !mkdir($destination, 0700)) {
            throw new RuntimeException('Choose a new restoration directory under an existing private parent.');
        }
        if (is_file($source)) {
            self::extract($source, $destination . '/database.sql', $key);
            return;
        }
        $inventory = fopen('php://temp', 'w+b');
        $input = fopen($source . '/inventory.enc', 'rb');
        if (!$input) {
            throw new RuntimeException('Missing inventory. Do not use an incomplete snapshot.');
        }
        try {
            File::decryptResource($input, $inventory, $key);
            rewind($inventory);
            $files = json_decode(stream_get_contents($inventory), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            fclose($input);
            fclose($inventory);
        }
        if (!is_array($files) || array_key_first($files) !== 'database.sql') {
            throw new RuntimeException('Invalid backup inventory.');
        }
        $index = 0;
        foreach ($files as $relative => $expected) {
            if (($relative !== 'database.sql' && !str_starts_with($relative, 'uploads/'))
                || str_contains($relative, '\\') || str_contains($relative, ':')
                || preg_match('~(^|/)\.{1,2}(/|$)~', $relative)) {
                throw new RuntimeException('Invalid backup file name.');
            }
            $encrypted = $source . '/' . ($index === 0 ? 'database.sql' : $index) . '.enc';
            ++$index;
            if (!is_file($encrypted) || hash_file('sha256', $encrypted) !== $expected) {
                throw new RuntimeException('Missing or changed backup file. Discard partial restore.');
            }
            $file = $destination . '/' . $relative;
            if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0700, true)) {
                throw new RuntimeException('Could not prepare restore directory.');
            }
            self::extract($encrypted, $file, $key);
        }
    }

    private static function extract(string $source, string $destination, Key $key): void
    {
        $input = fopen($source, 'rb');
        if (!$input) {
            throw new RuntimeException('Cannot read backup.');
        }
        try {
            self::transform($input, $destination, $key, false);
        } finally {
            fclose($input);
        }
    }
}
