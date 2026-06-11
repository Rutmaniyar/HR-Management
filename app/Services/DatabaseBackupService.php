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

        $handle = fopen($file, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Could not create the database backup file.');
        }
        @chmod($file, 0600);

        try {
            self::write($handle, "-- HR System automatic pre-update backup\n");
            self::write($handle, '-- Created: ' . date('c') . "\n\n");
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
                    if (stripos((string) ($column['Extra'] ?? ''), 'GENERATED') !== false) {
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

                if ($batch !== []) {
                    self::writeInsert($handle, $quotedTable, $columnSql, $batch);
                }
                self::write($handle, "\n");
            }

            self::write($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($handle);
        }
    }

    private static function writeInsert($handle, string $table, string $columns, array $rows): void
    {
        self::write($handle, "INSERT INTO {$table} ({$columns}) VALUES\n" . implode(",\n", $rows) . ";\n");
    }

    private static function write($handle, string $content): void
    {
        if (fwrite($handle, $content) === false) {
            throw new RuntimeException('Could not write the database backup.');
        }
    }
}
