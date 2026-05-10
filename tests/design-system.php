<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = file_get_contents($root . '/public/assets/css/app.css') ?: '';
$layout = file_get_contents($root . '/app/Views/layout.php') ?: '';
$failures = [];

preg_match_all('/--([a-z0-9_-]+)\s*:/i', $css, $definitionMatches);
$defined = array_fill_keys($definitionMatches[1], true);

preg_match_all('/var\(--([a-z0-9_-]+)/i', $css, $usageMatches);
foreach (array_unique($usageMatches[1]) as $token) {
    if (!isset($defined[$token])) {
        $failures[] = 'Undefined CSS token: --' . $token;
    }
}

foreach (['space-4', 'radius-md', 'font-size-base', 'focus-ring', 'indigo', 'slate'] as $token) {
    if (!isset($defined[$token])) {
        $failures[] = 'Missing required design token: --' . $token;
    }
}

if (preg_match('/nth-child\([^)]*\)\s+\.metric/i', $css)) {
    $failures[] = 'Metric colors must use explicit tone classes, not column order selectors.';
}

if (!str_contains($layout, '$themeColors') || !str_contains($layout, 'name="theme-color" content="<?= e($themeColors[$themeAccent]) ?>"')) {
    $failures[] = 'Layout must derive meta theme-color from the selected theme accent.';
}

if ($failures) {
    fwrite(STDERR, "Design system checks failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "Design system checks passed.\n";
