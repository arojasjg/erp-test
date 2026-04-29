# Run erp-tests with ERP vendor PHPUnit (no coverage).
# Usage: .\run-test.ps1 [extra phpunit args...]
# Requires: php on PATH or ERP_PHP env var pointing to PHP 8.3 executable.
$ErrorActionPreference = "Stop"

$here = $PSScriptRoot
$phpunit = Join-Path $here "..\erp\vendor\bin\phpunit"
$config  = Join-Path $here "phpunit.xml"

if (-not (Test-Path $phpunit)) {
    Write-Error "Missing $phpunit. Run composer install in erp/."
    exit 1
}

$phpExe = if ($env:ERP_PHP) { $env:ERP_PHP } else { "php" }

& $phpExe $phpunit -c $config --no-coverage @args
exit $LASTEXITCODE
