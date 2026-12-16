param(
    [switch]$ProvisionReviewer,
    [ValidateRange(1024, 65535)][int]$Port = 8000
)
$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repoRoot
$phpCli = 'C:\tools\php84\php.exe'
if (-not (Test-Path -LiteralPath $phpCli)) { throw 'PHP 8.4 CLI is required.' }
$env:APP_ENV = 'local'
$env:APP_URL = "http://127.0.0.1:$Port"
$env:STUDENTITY_DEVELOPMENT = 'true'
$env:STUDENTITY_SYNTHETIC_M1 = 'false'
$env:STUDENTITY_HOSTED_M1 = 'false'
$env:STUDENTITY_STUDENT_DEMO = 'false'
$env:DEVELOPMENT_LOCAL_PROFILES = 'true'
$env:DEVELOPMENT_DATABASE = 'studentity_development'
$env:MONGODB_URI = 'mongodb://127.0.0.1:27017/?replicaSet=rs0'
$env:DEVELOPMENT_MAIL_EXTERNAL_ENABLED = 'false'
& $phpCli artisan development:initialize
if ($LASTEXITCODE -ne 0) { throw 'Ensure the local MongoDB rs0 primary is running. No database reset was attempted.' }
& $phpCli artisan development:local-profiles:init
if ($LASTEXITCODE -ne 0) { throw 'Review local profile metadata before continuing.' }
if ($ProvisionReviewer) {
    & $phpCli artisan development:account projectstudentity@gmail.com --role=reviewer
    if ($LASTEXITCODE -ne 0) { throw 'Reviewer setup failed; existing accounts were not overwritten.' }
}
& npm.cmd run build
if ($LASTEXITCODE -ne 0) { throw 'Frontend build failed.' }
Write-Host "Open http://127.0.0.1:$Port and choose Local full profile and questionnaire."
Write-Host 'Local solo testing only. No student identity, official submission or university roles are granted.'
& $phpCli artisan serve --host=127.0.0.1 --port=$Port
