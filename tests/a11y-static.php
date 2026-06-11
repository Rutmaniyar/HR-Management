<?php

declare(strict_types=1);

$basePath = dirname(__DIR__);
$failures = [];

$read = static fn (string $path): string => file_get_contents($basePath . DIRECTORY_SEPARATOR . $path) ?: '';

$layout = $read('app/Views/layout.php');
if (!str_contains($layout, 'class="skip-link"') || !str_contains($layout, 'href="#main-content"')) {
    $failures[] = 'Layout must include a skip link to #main-content.';
}
if (!str_contains($layout, 'id="main-content"')) {
    $failures[] = 'Layout main landmark must expose id="main-content".';
}

$dataTable = $read('app/Views/partials/data_table.php');
if (!str_contains($dataTable, '<caption class="visually-hidden"')) {
    $failures[] = 'Reusable data table partial must render a visually hidden caption.';
}
if (!str_contains($dataTable, '<th scope="col"')) {
    $failures[] = 'Reusable data table partial must add scope="col" to header cells.';
}

$appJs = $read('public/assets/js/app.js');
foreach ([
    'label.form-label:not([for])' => 'App JS must associate visible form labels with controls.',
    'setAttribute(\'aria-label\'' => 'App JS must provide a fallback accessible name for unlabeled controls.',
    'setAttribute(\'scope\', \'col\')' => 'App JS must repair table header scope for legacy raw tables.',
] as $needle => $message) {
    if (!str_contains($appJs, $needle)) {
        $failures[] = $message;
    }
}

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($basePath . '/app/Views', FilesystemIterator::SKIP_DOTS)
);

foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $relative = str_replace($basePath . DIRECTORY_SEPARATOR, '', $file->getPathname());
    $contents = file_get_contents($file->getPathname()) ?: '';

    foreach (preg_split('/\R/', $contents) as $line) {
        if (str_contains($line, '<i') && str_contains($line, 'class="bi') && !str_contains($line, 'aria-hidden=')) {
                $failures[] = $relative . ' contains a Bootstrap icon without aria-hidden="true".';
            break;
        }
    }

    if (preg_match('/<th(?=[\s>])(?![^>]*\bscope=)/i', $contents)) {
        $failures[] = $relative . ' contains a table header without scope.';
    }

    if (preg_match('/class=(["\'])btn-close\1(?![^>]*aria-label=)/i', $contents)) {
        $failures[] = $relative . ' contains a close button without aria-label.';
    }

    if (preg_match('/<(button|a)\b(?![^>]*\baria-label=)(?![^>]*\btitle=)(?![^>]*\bdata-bs-title=)[^>]*>\s*<i\b[^>]*aria-hidden=["\']true["\'][^>]*>\s*<\/i>\s*<\/\1>/is', $contents)) {
        $failures[] = $relative . ' contains an icon-only control without an accessible name.';
    }
}

$installer = $read('install/index.php');
if (!str_contains($installer, 'class="skip-link"') || !str_contains($installer, '<caption class="visually-hidden"')) {
    $failures[] = 'Installer must include skip-link and requirement-table caption accessibility affordances.';
}
if (!str_contains($installer, 'for="install-logo"')
    || !str_contains($installer, 'for="install-favicon"')
    || !str_contains($installer, '<script src="installer.js" defer></script>')) {
    $failures[] = 'Installer branding file controls must have explicit labels and use the CSP-safe installer script.';
}

$installerJs = $read('install/installer.js');
if (!str_contains($installerJs, 'label.form-label:not([for])')) {
    $failures[] = 'Installer JS must associate remaining visible form labels with controls.';
}

if ($failures) {
    fwrite(STDERR, "Accessibility static checks failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "Accessibility static checks passed.\n";
