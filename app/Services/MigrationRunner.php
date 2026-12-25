<?php

namespace App\Services;

use PDO;
use RuntimeException;

final class MigrationRunner
{
    public static function run(PDO $pdo, string $directory): array
    {
        if (getenv('OPENHR_UTC_STORAGE') === '1') {
            $pdo->exec("SET SESSION time_zone = '+00:00'");
        }
        self::ensureTable($pdo);

        if (!is_dir($directory)) {
            return [];
        }

        $files = glob(rtrim($directory, '/\\') . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $executed = self::executed($pdo);
        $ran = [];

        foreach ($files as $file) {
            $name = basename($file);
            if (isset($executed[$name])) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('Cannot read migration: ' . $name);
            }

            $statements = self::statements($sql);
            $useTransaction = self::canRunInTransaction($sql);
            if ($useTransaction) {
                $pdo->beginTransaction();
            }

            try {
                foreach ($statements as $statement) {
                    self::execute($pdo, $statement);
                }

                $stmt = $pdo->prepare('INSERT INTO migrations (migration, executed_at) VALUES (?, NOW())');
                $stmt->execute([$name]);
                $stmt->closeCursor();
                if ($useTransaction && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                $ran[] = $name;
            } catch (\Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $exception;
            }
        }

        return $ran;
    }

    private static function ensureTable(PDO $pdo): void
    {
        self::execute(
            $pdo,
            'CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(190) NOT NULL UNIQUE,
                executed_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    private static function executed(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT migration FROM migrations');
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $stmt->closeCursor();

        return array_fill_keys($rows ?: [], true);
    }

    private static function execute(PDO $pdo, string $sql): void
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $stmt->closeCursor();
    }

    private static function statements(string $sql): array
    {
        $withoutComments = preg_replace('/^\s*(--|#).*$/m', '', $sql) ?? '';

        return array_values(array_filter(
            array_map('trim', explode(';', $withoutComments)),
            static fn (string $statement): bool => $statement !== ''
        ));
    }

    private static function canRunInTransaction(string $sql): bool
    {
        return preg_match('/\b(ALTER|CREATE|DROP|RENAME|TRUNCATE)\s+(TABLE|INDEX|DATABASE)\b/i', $sql) !== 1;
    }
}
