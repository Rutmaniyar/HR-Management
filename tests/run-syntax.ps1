$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$php = Get-Command php -ErrorAction SilentlyContinue
if (-not $php) {
    Write-Error "PHP CLI was not found in PATH."
}

$files = Get-ChildItem -Path $root -Recurse -Filter *.php |
    Where-Object { $_.FullName -notmatch "\\.codex\\" }

foreach ($file in $files) {
    php -l $file.FullName
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
}

Write-Output "PHP syntax check passed for $($files.Count) files."
