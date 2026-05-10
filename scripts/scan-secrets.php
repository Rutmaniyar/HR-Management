<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Secret scanning must run from the command line.\n");
    exit(1);
}

$root = realpath($argv[1] ?? dirname(__DIR__));
if ($root === false || !is_dir($root)) {
    fwrite(STDERR, "Usage: php scripts/scan-secrets.php [repo-root]\n");
    exit(1);
}

$root = rtrim(str_replace('\\', '/', $root), '/');
$maxBytes = 512 * 1024;
$ignoredDirs = [
    '.codex',
    '.git',
    '.phpunit.cache',
    'graphify-out',
    'node_modules',
    'vendor',
    'storage/cache',
    'storage/logs',
    'storage/uploads',
];
$candidateExtensions = [
    'css',
    'env',
    'htaccess',
    'ini',
    'js',
    'json',
    'md',
    'php',
    'ps1',
    'sh',
    'sql',
    'toml',
    'xml',
    'yaml',
    'yml',
];
$patterns = [
    ['critical', 'aws_access_key_id', '/\bAKIA[0-9A-Z]{16}\b/'],
    ['critical', 'github_token', '/\bgh[ps]_[A-Za-z0-9]{20,}\b|\bgithub_pat_[A-Za-z0-9_]{40,}\b/'],
    ['critical', 'openai_like_key', '/\bsk-[A-Za-z0-9]{20,}\b/'],
    ['high', 'private_key_block', '/-----BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY-----/'],
    ['high', 'connection_string', '/\b(mysql|postgres|postgresql|mongodb|redis):\/\/[^:\s]+:[^@\s]+@/i'],
    ['high', 'generic_secret_assignment', '/(?<![?&])\b(secret|token|password|passwd|api[_-]?key)\b\s*(=>|=|:)\s*[\'"][^\'"]{8,}[\'"]/i'],
    ['medium', 'jwt_like', '/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b/'],
];

$findings = [];

$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $file) use ($root, $ignoredDirs): bool {
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = ltrim(substr($path, strlen($root)), '/');
            if (!$file->isDir()) {
                return true;
            }

            foreach ($ignoredDirs as $ignored) {
                if ($relative === $ignored || str_starts_with($relative, $ignored . '/')) {
                    return false;
                }
            }

            return true;
        }
    )
);

foreach ($iterator as $file) {
    if (!$file instanceof SplFileInfo || !$file->isFile()) {
        continue;
    }

    $path = str_replace('\\', '/', $file->getPathname());
    $relative = ltrim(substr($path, strlen($root)), '/');
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($extension === '' && str_starts_with(basename($path), '.env')) {
        $extension = 'env';
    }
    if ($extension === '' && basename($path) === '.htaccess') {
        $extension = 'htaccess';
    }

    if (!in_array($extension, $candidateExtensions, true) || $file->getSize() > $maxBytes) {
        continue;
    }

    if (in_array($relative, ['config/database.php', 'config/app.key.php'], true)) {
        $findings[] = ['high', 'generated_secret_file', $relative, 1, 'Generated config secret file is present in the working tree. Keep it ignored and local.'];
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        continue;
    }

    foreach ($lines as $lineNumber => $line) {
        foreach ($patterns as [$severity, $name, $pattern]) {
            if (preg_match($pattern, $line) === 1) {
                $findings[] = [$severity, $name, $relative, $lineNumber + 1, trim(substr($line, 0, 180))];
            }
        }
    }
}

if ($findings === []) {
    echo "Secret scan passed. No likely secrets found.\n";
    exit(0);
}

echo "Secret scan found " . count($findings) . " finding(s):\n";
foreach ($findings as [$severity, $name, $file, $line, $snippet]) {
    echo strtoupper($severity) . " {$file}:{$line} ({$name})\n";
    echo "  {$snippet}\n";
}

exit(1);
