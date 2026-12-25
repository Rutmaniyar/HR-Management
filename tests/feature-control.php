<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/app/Core/Database.php';
require_once $root . '/app/Core/Auth.php';
require_once $root . '/app/Support/FeatureRegistry.php';

$features = \App\Support\FeatureRegistry::definitions();

foreach (['people', 'leave', 'documents', 'expenses', 'performance', 'payroll', 'reports', 'workflows', 'surveys', 'scheduling', 'safety', 'learning', 'recruitment', 'integrations', 'api', 'activity_logs', 'xero', 'ai_receipts'] as $key) {
    if (!isset($features[$key])) {
        fwrite(STDERR, "Missing feature definition: {$key}\n");
        exit(1);
    }
}

if (!$features['people']['locked'] || !$features['people']['available']) {
    fwrite(STDERR, "People records must remain available and locked on.\n");
    exit(1);
}

foreach (['xero', 'ai_receipts'] as $key) {
    if ($features[$key]['available'] || $features[$key]['default'] || !$features[$key]['note']) {
        fwrite(STDERR, "External provider feature must stay unavailable with setup guidance: {$key}\n");
        exit(1);
    }
}

foreach ($features as $key => $feature) {
    foreach ($feature['depends'] as $dependency) {
        if (!isset($features[$dependency])) {
            fwrite(STDERR, "Unknown dependency {$dependency} for {$key}.\n");
            exit(1);
        }
    }
}

$schema = file_get_contents($root . '/database/schema.sql');
if (substr_count($schema, 'CREATE TABLE IF NOT EXISTS feature_settings') !== 1) {
    fwrite(STDERR, "Feature settings table must be declared exactly once.\n");
    exit(1);
}

echo "Feature control checks passed.\n";
