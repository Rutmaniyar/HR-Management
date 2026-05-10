<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\NotificationService;

if (!installed()) {
    echo "Application is not installed.\n";
    exit(1);
}

$count = NotificationService::createDocumentExpiryReminders();
echo "Created {$count} document expiry reminders.\n";
