# Build script for cs-osmembership-plan-styles (plg_system_csosmembershipplanstyles).
#
#   .\build.ps1            test build:    plg_system_csosmembershipplanstyles_v<version>_<yyyyMMdd>_<HHmm>.zip
#   .\build.ps1 -Release   release build: plg_system_csosmembershipplanstyles_v<version>.zip
#
# Zips the contents of plg_system_csosmembershipplanstyles\ (the manifest sits
# at the top of the zip). Writes integrity.json (Joomla-Brain tools/integrity)
# first, so the plugin's File check knows what it shipped. Never overwrites an
# existing zip, so a released zip in the repo root stays as it is.
#
# Zips are built with 7-Zip because PowerShell's Compress-Archive omits
# directory entries, which breaks Joomla's installer.

param(
    [switch]$Release,
    [string]$OutDir = ''
)

$ErrorActionPreference = 'Stop'

$root     = Split-Path -Parent $MyInvocation.MyCommand.Path
$src      = Join-Path $root 'plg_system_csosmembershipplanstyles'
$manifest = Join-Path $src 'csosmembershipplanstyles.xml'
$sevenZip = 'C:\Program Files\7-Zip\7z.exe'

if (-not (Test-Path $sevenZip)) {
    throw "7-Zip not found at $sevenZip."
}

if (-not $OutDir) { $OutDir = $root }
New-Item -ItemType Directory -Force -Path $OutDir | Out-Null

if ((Get-Content $manifest -Raw) -notmatch '<version>([^<]+)</version>') {
    throw "Could not read <version> from $manifest"
}
$version = $matches[1]

# The changelogs must have an entry for this version before a release build.
if ($Release) {
    foreach ($file in 'CHANGELOG.md', 'changelog.xml') {
        if ((Get-Content (Join-Path $root $file) -Raw) -notmatch [regex]::Escape($version)) {
            throw "$file has no entry for $version."
        }
    }
}

# A UTF-8 BOM in front of <?php or in an .ini breaks Joomla.
$bom = @()
Get-ChildItem -Path $src -Recurse -File -Include '*.php', '*.xml', '*.ini' | ForEach-Object {
    $head = [IO.File]::ReadAllBytes($_.FullName) | Select-Object -First 3
    if ($head.Count -ge 3 -and $head[0] -eq 0xEF -and $head[1] -eq 0xBB -and $head[2] -eq 0xBF) { $bom += $_.FullName }
}
if ($bom) {
    $bom | ForEach-Object { Write-Host "BOM: $_" -ForegroundColor Red }
    throw 'Strip the UTF-8 BOM and build again.'
}

# Integrity list, right before zipping.
$integrityTool = @(
    (Join-Path $root '.joomla-brain\tools\integrity\New-IntegrityList.ps1'),
    (Join-Path (Split-Path $root -Parent) 'Joomla-Brain\tools\integrity\New-IntegrityList.ps1')
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $integrityTool) { throw 'Joomla-Brain tools/integrity not found (git submodule update --init).' }

& $integrityTool -ExtensionDir $src -Manifest $manifest

$name = if ($Release) {
    "plg_system_csosmembershipplanstyles_v$version.zip"
} else {
    "plg_system_csosmembershipplanstyles_v${version}_$(Get-Date -Format 'yyyyMMdd_HHmm').zip"
}
$zip = Join-Path $OutDir $name

if (Test-Path $zip) {
    throw "$zip already exists. Not overwriting it."
}

Push-Location $src
try {
    & $sevenZip a -tzip -mx=9 $zip '*' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "7-Zip failed ($LASTEXITCODE)." }
} finally {
    Pop-Location
}


# Both changelogs ride along at the root of the zip (Joomla-Brain: every release zip carries them).
foreach ($file in 'CHANGELOG.md', 'CHANGELOG.html') {
    $path = Join-Path $root $file
    if (-not (Test-Path $path)) { throw "$file is missing; the zip must carry it." }
    & $sevenZip a -tzip -mx=9 $zip $path | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "7-Zip failed on $file ($LASTEXITCODE)." }
}

$hash = (Get-FileHash $zip -Algorithm SHA256).Hash.ToLowerInvariant()
Write-Host "Built $zip"
Write-Host "  $((Get-Item $zip).Length) bytes, sha256 $hash"
