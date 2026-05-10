<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

if (!installed()) {
    echo "Application is not installed.\n";
    exit(1);
}

Database::query(
    'UPDATE attendance_records
     SET missing_checkout = 1, updated_at = NOW()
     WHERE attendance_date < CURDATE() AND clock_in_at IS NOT NULL AND clock_out_at IS NULL AND deleted_at IS NULL'
);

echo "Attendance daily maintenance complete.\n";
