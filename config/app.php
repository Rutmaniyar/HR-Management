<?php

return [
    'name' => 'HR System',
    'version' => '1.2.0',
    'debug' => false,
    'timezone' => 'Europe/London',
    'session_name' => 'hr_system_session',
    'session_idle_timeout' => 1800,
    'installed_lock' => dirname(__DIR__) . '/storage/installed.lock',
    'updates' => [
        'repository' => 'Rutmaniyar/HR-Management',
        'channel' => 'stable',
        'asset_prefix' => 'hr-system',
        'baseline_sha' => '4d7ee15e5012cfa4f824b076e6e2406670427d44',
        'check_interval' => 21600,
        'max_archive_mb' => 50,
        'max_extracted_mb' => 200,
    ],
    'upload_max_mb' => 10,
    'upload_records_per_employee' => 100,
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
