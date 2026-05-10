<?php

namespace App\Services;

use App\Core\Security;

final class ExportService
{
    public static function csv(string $filename, array $headers, array $rows): never
    {
        $filename = Security::safeFilename($filename, 'export.csv');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . addcslashes($filename, '"\\') . '"');
        $out = fopen('php://output', 'w');
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, array_map(static fn ($header) => $row[$header] ?? '', $headers));
        }
        fclose($out);
        exit;
    }
}
