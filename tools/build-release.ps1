<#
.SYNOPSIS
    Builds a release of the plugin for the self-hosted updater (includes/Updater.php).

.DESCRIPTION
    1. Checks that the version is identical in the plugin header, const VERSION and composer.json
    2. Copies the plugin to a temp folder (without .git, docs, tools, *.md ...)
    3. Runs "composer install --no-dev" there, so vendor/ (Stripe SDK) is clean and included
    4. Creates dist/cobra-ai-features-<version>.zip (top-level folder "cobra-ai-features/", as WordPress expects)
    5. Creates dist/info.json (what the sites download to know if an update exists)

    Then upload BOTH files from dist/ to the folder served at -BaseUrl.

.EXAMPLE
    .\tools\build-release.ps1 -Changelog "Google login: cancel returns to the login page","reCAPTCHA v3"
#>
param(
    [string]$BaseUrl = 'https://onlevelup.com/updates/cobra-ai-features',
    [string]$OutDir = (Join-Path $PSScriptRoot '..\dist'),
    [string[]]$Changelog = @(),
    [string]$Tested = ''
)

$ErrorActionPreference = 'Stop'
$slug = 'cobra-ai-features'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$BaseUrl = $BaseUrl.TrimEnd('/')

# --- 1. Version consistency -------------------------------------------------------------
$mainSrc = Get-Content (Join-Path $root 'cobra-ai-features.php') -Raw
$headerVersion = [regex]::Match($mainSrc, '(?m)^\s*\*\s*Version:\s*(\S+)').Groups[1].Value
$constVersion = [regex]::Match($mainSrc, "const VERSION = '([^']+)'").Groups[1].Value
$composerVersion = (Get-Content (Join-Path $root 'composer.json') -Raw | ConvertFrom-Json).version
if (-not $headerVersion -or $headerVersion -ne $constVersion -or $headerVersion -ne $composerVersion) {
    throw "Version mismatch: plugin header=$headerVersion, const VERSION=$constVersion, composer.json=$composerVersion. Make them identical."
}
$version = $headerVersion
$requires = [regex]::Match($mainSrc, '(?m)^\s*\*\s*Requires at least:\s*(\S+)').Groups[1].Value
$requiresPhp = [regex]::Match($mainSrc, '(?m)^\s*\*\s*Requires PHP:\s*(\S+)').Groups[1].Value
Write-Host "Building $slug $version" -ForegroundColor Cyan

if (-not (Get-Command composer -ErrorAction SilentlyContinue)) { throw 'composer not found in PATH.' }

# --- 2. Stage a clean copy ---------------------------------------------------------------
$stage = Join-Path ([IO.Path]::GetTempPath()) ("cobra-build-" + [guid]::NewGuid().ToString('N'))
$pkg = Join-Path $stage $slug
New-Item -ItemType Directory -Path $pkg -Force | Out-Null

try {
    $excludeDirs = '.git', '.github', '.claude', '.vscode', '.idea', 'vendor', 'dist', 'tools', 'docs', 'node_modules' |
        ForEach-Object { Join-Path $root $_ }
    robocopy $root $pkg /E /XD $excludeDirs /XF *.md .gitignore compile-translations.ps1 compile.php composer.lock *.log /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "robocopy failed (exit $LASTEXITCODE)" }

    # --- 3. Production dependencies -----------------------------------------------------
    Push-Location $pkg
    $ErrorActionPreference = 'Continue'   # composer writes progress to stderr
    composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
    $composerExit = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    Pop-Location
    if ($composerExit -ne 0) { throw "composer install failed (exit $composerExit)" }
    if (-not (Test-Path (Join-Path $pkg 'vendor\autoload.php'))) { throw 'vendor/autoload.php missing after composer install.' }
    Remove-Item (Join-Path $pkg 'composer.lock') -Force -ErrorAction SilentlyContinue

    # --- 4. Zip (forward-slash entries, folder "cobra-ai-features/" at the root) ---------
    New-Item -ItemType Directory -Path $OutDir -Force | Out-Null
    $OutDir = (Resolve-Path $OutDir).Path
    $zipPath = Join-Path $OutDir "$slug-$version.zip"
    if (Test-Path $zipPath) { Remove-Item $zipPath -Force }

    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zip = [IO.Compression.ZipFile]::Open($zipPath, 'Create')
    try {
        Get-ChildItem $pkg -Recurse -File -Force | ForEach-Object {
            $entry = $_.FullName.Substring($stage.Length + 1) -replace '\\', '/'
            [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $entry, 'Optimal')
        }
    }
    finally { $zip.Dispose() }

    # --- 5. info.json ---------------------------------------------------------------------
    $infoPath = Join-Path $OutDir 'info.json'
    $date = Get-Date -Format 'yyyy-MM-dd'

    $items = ($Changelog | ForEach-Object { '<li>' + [System.Net.WebUtility]::HtmlEncode($_) + '</li>' }) -join ''
    $entryHtml = "<h4>$version - $date</h4><ul>$items</ul>"
    $previous = ''
    if (Test-Path $infoPath) {
        try {
            $old = Get-Content $infoPath -Raw | ConvertFrom-Json
            if ($old.version -ne $version -and $old.sections.changelog) { $previous = [string]$old.sections.changelog }
        } catch { }
    }

    $info = [ordered]@{
        name         = 'Cobra AI Features'
        version      = $version
        download_url = "$BaseUrl/$slug-$version.zip"
        requires     = $requires
        requires_php = $requiresPhp
        last_updated = $date
        author       = '<a href="https://onlevelup.com">Nakous Mustapha</a>'
        sections     = [ordered]@{
            description = 'Modular AI-powered features for WordPress.'
            changelog   = $entryHtml + $previous
        }
    }
    if ($Tested) { $info['tested'] = $Tested }

    # UTF-8 *without* BOM
    [IO.File]::WriteAllText($infoPath, ($info | ConvertTo-Json -Depth 5), (New-Object Text.UTF8Encoding($false)))

    $hash = (Get-FileHash $zipPath -Algorithm SHA256).Hash
    Write-Host ''
    Write-Host 'Done.' -ForegroundColor Green
    Write-Host "  $zipPath  ($([math]::Round((Get-Item $zipPath).Length / 1MB, 1)) MB)"
    Write-Host "  $infoPath"
    Write-Host "  SHA-256: $hash"
    Write-Host ''
    Write-Host "Upload both files to: $BaseUrl/" -ForegroundColor Yellow
    Write-Host "Sites will then see the update within 12h (or immediately via Dashboard > Updates > Check again)."
}
finally {
    if (Get-Location | Where-Object { $_.Path -like "$stage*" }) { Set-Location $root }
    Remove-Item $stage -Recurse -Force -ErrorAction SilentlyContinue
}
