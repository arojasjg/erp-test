# Run erp-tests with ERP vendor PHPUnit (WAMP: php.exe often not on PATH).
# Usage: pwsh ./run-phpunit.ps1 [--coverage-text] [extra phpunit args...]
$ErrorActionPreference = "Stop"
$here = $PSScriptRoot
$phpunit = Join-Path $here "..\erp\vendor\bin\phpunit"
$config = Join-Path $here "phpunit.xml"

if (-not (Test-Path $phpunit)) {
    Write-Error "Missing $phpunit. Run composer install in erp/."
    exit 1
}

function Get-DefaultPhpExe {
    $existing = Get-Command php -ErrorAction SilentlyContinue
    if ($existing -and $existing.Source) {
        return $existing.Source
    }
    foreach ($root in @("C:\wamp64\bin\php", "C:\wamp\bin\php")) {
        if (-not (Test-Path $root)) { continue }
        $dir = Get-ChildItem -Path $root -Directory -ErrorAction SilentlyContinue |
            Where-Object { Test-Path (Join-Path $_.FullName "php.exe") } |
            Sort-Object Name -Descending |
            Select-Object -First 1
        if ($dir) { return (Join-Path $dir.FullName "php.exe") }
    }
    return $null
}

$phpExe = if ($env:ERP_PHP) { $env:ERP_PHP } else { Get-DefaultPhpExe }
if (-not $phpExe -or -not (Test-Path $phpExe)) {
    Write-Error "PHP not found. Set ERP_PHP to php.exe, add PHP to PATH, or install WAMP under C:\wamp64 or C:\wamp."
    exit 1
}

& $phpExe $phpunit -c $config @args
exit $LASTEXITCODE
