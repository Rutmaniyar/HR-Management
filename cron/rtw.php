<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\RtwService;

if (!installed()) {
    echo "Application is not installed.\n";
    exit(1);
}

\App\Services\JobStatus::track('rtw');
try {
    $checked = RtwService::processQueue(1);
    $emailed = RtwService::sendDueRequests(2);
    Database::query('UPDATE rtw_settings SET last_worker_at = NOW() WHERE id = 1');
    echo "Processed {$checked} check(s); sent {$emailed} request email(s).\n";
} catch (Throwable $exception) {
    app_log('RTW cron failed: ' . $exception->getMessage());
    echo "Right to Work worker failed. Check the private application log.\n";
    exit(1);
}

\App\Services\JobStatus::complete('rtw');
