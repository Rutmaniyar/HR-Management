<?php

namespace App\Services;

use PDO;
use RuntimeException;

final class DatabaseBackupService
{
    public static function create(PDO $pdo, string $file): void
    {
        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the database backup directory.');
        }

        if ($pdo->inTransaction()) {
            throw new RuntimeException('Backups must run outside an existing transaction.');
        }
        $key = BackupArchive::key();
        $handle = tmpfile();
        if ($handle === false) {
            throw new RuntimeException('Could not create the database backup file.');
        }
        try {
            $pdo->beginTransaction();
            self::dump($pdo, $handle);
            $pdo->commit();
            rewind($handle);
            BackupArchive::seal($handle, $file, $key);
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        } finally {
            fclose($handle);
        }
    }

    private static function dump(PDO $pdo, $handle): void
    {
        $bufferAttribute = PHP_VERSION_ID >= 80400 ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $buffered = $pdo->getAttribute($bufferAttribute);
        try {
            self::write($handle, "-- HR System automatic pre-update backup\n");
            self::write($handle, '-- Created: ' . gmdate('c') . "\n\n");
            if (getenv('OPENHR_UTC_STORAGE') === '1') {
                self::write($handle, "SET SESSION time_zone='+00:00';\n");
            }
            self::write($handle, "SET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
            foreach ($tables as $tableRow) {
                $table = (string) ($tableRow[0] ?? '');
                if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                    throw new RuntimeException('Unsafe database table name encountered.');
                }

                $quotedTable = '`' . $table . '`';
                $createRow = $pdo->query('SHOW CREATE TABLE ' . $quotedTable)->fetch(PDO::FETCH_NUM);
                if (!$createRow || empty($createRow[1])) {
                    throw new RuntimeException('Could not read database structure for ' . $table . '.');
                }

                self::write($handle, "DROP TABLE IF EXISTS {$quotedTable};\n");
                self::write($handle, $createRow[1] . ";\n\n");

                $columns = $pdo->query('SHOW COLUMNS FROM ' . $quotedTable)->fetchAll(PDO::FETCH_ASSOC);
                $insertColumns = [];
                foreach ($columns as $column) {
                    if (preg_match('/\b(VIRTUAL|STORED|PERSISTENT) GENERATED\b/i', (string) ($column['Extra'] ?? ''))) {
                        continue;
                    }
                    $name = (string) ($column['Field'] ?? '');
                    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                        throw new RuntimeException('Unsafe database column name encountered.');
                    }
                    $insertColumns[] = $name;
                }

                if ($insertColumns === []) {
                    continue;
                }

                $columnSql = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $insertColumns));
                $pdo->setAttribute($bufferAttribute, false);
                $rows = $pdo->query("SELECT {$columnSql} FROM {$quotedTable}");
                $batch = [];

                while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $values = [];
                    foreach ($insertColumns as $column) {
                        $value = $row[$column] ?? null;
                        if ($value === null) {
                            $values[] = 'NULL';
                            continue;
                        }
                        $quoted = $pdo->quote((string) $value);
                        if ($quoted === false) {
                            throw new RuntimeException('Could not encode database backup data.');
                        }
                        $values[] = $quoted;
                    }
                    $batch[] = '(' . implode(', ', $values) . ')';

                    if (count($batch) >= 100) {
                        self::writeInsert($handle, $quotedTable, $columnSql, $batch);
                        $batch = [];
                    }
                }
                $rows->closeCursor();
                $pdo->setAttribute($bufferAttribute, $buffered);

                if ($batch !== []) {
                    self::writeInsert($handle, $quotedTable, $columnSql, $batch);
                }
                self::write($handle, "\n");
            }

            self::write($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            $pdo->setAttribute($bufferAttribute, $buffered);
        }
    }

    private static function writeInsert($handle, string $table, string $columns, array $rows): void
    {
        self::write($handle, "INSERT INTO {$table} ({$columns}) VALUES\n" . implode(",\n", $rows) . ";\n");
    }

    private static function write($handle, string $content): void
    {
        $length = strlen($content);
        for ($offset = 0; $offset < $length; $offset += $written) {
            $written = fwrite($handle, substr($content, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Could not write the database backup.');
            }
        }
    }
}
