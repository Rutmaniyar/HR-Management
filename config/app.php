<?php

return [
    'name' => 'HR System',
    'version' => '1.0.0',
    'debug' => false,
    'timezone' => 'Europe/London',
    'session_name' => 'hr_system_session',
    'session_idle_timeout' => 1800,
    'installed_lock' => dirname(__DIR__) . '/storage/installed.lock',
    'upload_max_mb' => 10,
    'allowed_upload_mimes' => [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ],
    'branding_upload_mimes' => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/x-icon',
        'image/vnd.microsoft.icon',
    ],
];
