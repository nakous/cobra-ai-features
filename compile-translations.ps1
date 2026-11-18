# Compile the translations: languages\*.po  ->  languages\cobra-ai-<locale>.mo
# Usage: .\compile-translations.ps1
#
# Single source of truth: languages\compile.php (uses WordPress' own PO/MO classes, so plurals
# and escaped characters are handled correctly). Do not compile with another tool: the plugin
# loads languages\cobra-ai-<locale>.mo first, a stale file with that name would win.

$compile = Join-Path $PSScriptRoot 'languages\compile.php'

if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    Write-Host 'php was not found in PATH (with XAMPP: C:\xampp\php).' -ForegroundColor Red
    exit 1
}

& php $compile
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Translation compilation failed.' -ForegroundColor Red
    exit $LASTEXITCODE
}

Write-Host 'Translations compiled.' -ForegroundColor Green
