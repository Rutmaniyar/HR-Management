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

$tokenColor = static function (string $token) use ($css): ?string {
    return preg_match('/--' . preg_quote($token, '/') . '\s*:\s*(#[0-9a-f]{6})/i', $css, $match)
        ? strtolower($match[1])
        : null;
};
$luminance = static function (string $hex): float {
    $channels = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    $channels = array_map(static function (int $channel): float {
        $value = $channel / 255;
        return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }, $channels);
    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
};
$contrast = static function (string $foreground, string $background) use ($luminance): float {
    $light = max($luminance($foreground), $luminance($background));
    $dark = min($luminance($foreground), $luminance($background));
    return ($light + 0.05) / ($dark + 0.05);
};
foreach ([
    ['color-text', 'color-surface-app'],
    ['color-muted', 'color-surface'],
    ['color-primary', 'color-surface'],
    ['teal', 'teal-soft'],
    ['amber', 'amber-soft'],
    ['rose', 'rose-soft'],
] as [$foregroundToken, $backgroundToken]) {
    $foreground = $tokenColor($foregroundToken);
    $background = $tokenColor($backgroundToken);
    if ($foreground === null || $background === null || $contrast($foreground, $background) < 4.5) {
        $failures[] = "Color tokens --{$foregroundToken} and --{$backgroundToken} must meet WCAG AA text contrast.";
    }
}

if (!str_contains($css, '--focus-ring: var(--primary);')) {
    $failures[] = 'Focus indicators must use the full semantic accent color.';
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
