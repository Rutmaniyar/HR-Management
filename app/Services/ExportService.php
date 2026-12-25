<?php

namespace App\Services;

use App\Core\Security;

final class ExportService
{
    public static function batches(string $orderedSql, array $params = []): \Generator
    {
        for ($offset = 0; ; $offset += 500) {
            $batch = \App\Core\Database::fetchAll($orderedSql . ' LIMIT 500 OFFSET ' . $offset, $params);
            yield from $batch;
            if (count($batch) < 500) {
                break;
            }
        }
    }

    public static function csv(string $filename, array $headers, iterable $rows): never
    {
        $filename = Security::safeFilename($filename, 'export.csv');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . addcslashes($filename, '"\\') . '"');
        $out = fopen('php://output', 'w');
        fputcsv($out, array_map(static fn ($cell) => self::spreadsheetCell($cell), $headers), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(static fn ($header) => self::spreadsheetCell($row[$header] ?? ''), $headers), ',', '"', '');
        }
        fclose($out);
        exit;
    }

    private static function spreadsheetCell(mixed $value): string
    {
        $cell = (string) $value;
        return preg_match('/^[\x00-\x20]*[=+\-@＝＋－＠]|^[\x00-\x1f]/u', $cell) ? "\t" . $cell : $cell;
    }
}
