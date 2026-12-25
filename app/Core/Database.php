<?php

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;
    private static int $transactionDepth = 0;

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $configFile = BASE_PATH . '/config/database.php';
        if (!is_file($configFile)) {
            throw new RuntimeException('Database is not configured. Run the installer.');
        }

        $config = require $configFile;
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['port'] ?? '3306',
            $config['database'],
            $config['charset'] ?? 'utf8mb4'
        );

        try {
            $pdo = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $utc = getenv('OPENHR_UTC_STORAGE') === '1';
            if ($utc) {
                $pdo->exec("SET SESSION time_zone = '+00:00'");
            }
            if (is_file(BASE_PATH . '/storage/installed.lock')) {
                $mode = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='openhr_timestamp_storage'")->fetchColumn();
                if (($utc && $mode !== 'utc-v1') || (!$utc && $mode !== false)) {
                    throw new RuntimeException('Database time mode mismatch. See docs/UTC.md before enabling writes.');
                }
            }
            self::$pdo = $pdo;
        } catch (PDOException $exception) {
            throw new RuntimeException('Database connection failed.');
        }

        return self::$pdo;
    }

    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int) self::connection()->lastInsertId();
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        $depth = self::$transactionDepth;
        $savepoint = 'sp_' . ($depth + 1);

        if ($depth === 0) {
            $pdo->beginTransaction();
        } else {
            $pdo->exec('SAVEPOINT ' . $savepoint);
        }

        self::$transactionDepth++;

        try {
            $result = $callback($pdo);
            self::$transactionDepth--;

            if ($depth === 0) {
                $pdo->commit();
            } else {
                $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }

            return $result;
        } catch (\Throwable $exception) {
            self::$transactionDepth--;

            if ($depth === 0) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } elseif ($pdo->inTransaction()) {
                $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
            }

            throw $exception;
        }
    }
}
