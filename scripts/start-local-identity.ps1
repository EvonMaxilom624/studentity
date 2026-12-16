param(
    [switch]$PreparePasswords,
    [switch]$InitializeOnly,
    [switch]$NoServe,
    [ValidateSet('system_admin','coordinator','student')][string]$Role,
    [ValidateRange(1024,65535)][int]$Port = 8000
)
$ErrorActionPreference = 'Stop'
if ($PreparePasswords -and $InitializeOnly) { throw 'Choose preparation or initialize-only, not both.' }
$repoRoot = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repoRoot
$phpCli = 'C:\tools\php84\php.exe'
if (-not (Test-Path -LiteralPath $phpCli)) { throw 'PHP 8.4 is required.' }
$envPath = Join-Path $repoRoot '.env'
if (Test-Path -LiteralPath (Join-Path $repoRoot 'bootstrap/cache/config.php')) { throw 'Cached configuration must be reviewed/cleared before switching local runtimes.' }
& git -c "safe.directory=$($repoRoot.Replace('\','/'))" check-ignore -q .env
if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $envPath)) { throw 'An ignored local .env is required.' }
# Add missing dedicated local keys only. Never rotate or print existing values.
$originalEnvText = [IO.File]::ReadAllText($envPath)
$envText = $originalEnvText
foreach ($keyName in @('SYNTHETIC_M1_MFA_KEY','SYNTHETIC_M1_AUTHENTICATION_KEY','SYNTHETIC_M1_REGISTRATION_KEY')) {
    $keyMatches = [regex]::Matches($envText, "(?m)^$keyName=(.*)$")
    if ($keyMatches.Count -gt 1) { throw 'Duplicate local security-key entries require manual review.' }
    $value = if ($keyMatches.Count) { $keyMatches[0].Groups[1].Value.Trim().Trim('"').Trim("'") } else { '' }
    if (-not $value) {
        $keyBytes = New-Object byte[] 32
        $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
        try { $rng.GetBytes($keyBytes) } finally { $rng.Dispose() }
        $value = 'base64:' + [Convert]::ToBase64String($keyBytes)
        if ($keyMatches.Count) { $envText = $envText.Replace($keyMatches[0].Value, "$keyName=$value") }
        else { $envText += "`n$keyName=$value`n" }
    }
    if (-not $value.StartsWith('base64:') -or [Convert]::FromBase64String($value.Substring(7)).Length -ne 32) { throw 'Invalid dedicated local key; it was not replaced.' }
    [Environment]::SetEnvironmentVariable($keyName,$value,'Process')
}
if ([IO.File]::ReadAllText($envPath) -cne $originalEnvText) { throw 'The local environment file changed concurrently; no write performed.' }
if ($envText -cne $originalEnvText) { [IO.File]::WriteAllText($envPath,$envText,(New-Object Text.UTF8Encoding($false))) }
$env:APP_ENV = 'local'
$env:APP_URL = "http://127.0.0.1:$Port"
$env:STUDENTITY_DEVELOPMENT = 'false'
$env:STUDENTITY_SYNTHETIC_M1 = 'true'
$env:STUDENTITY_HOSTED_M1 = 'false'
$env:STUDENTITY_STUDENT_DEMO = 'false'
$env:SYNTHETIC_M1_LOCAL_ACCOUNTS = 'true'
$env:MONGODB_URI = 'mongodb://127.0.0.1:27017/?replicaSet=rs0'
$env:DEVELOPMENT_MAIL_EXTERNAL_ENABLED = 'false'
& $phpCli artisan studentity:synthetic-m1:init
if ($LASTEXITCODE -ne 0) { throw 'Local M1 metadata check failed. No reset or repair attempted.' }
$accountArgs = @('artisan','studentity:local-accounts')
if ($Role) { $accountArgs += "--role=$Role" }
if (-not $PreparePasswords) { $accountArgs += '--initialize-only' }
& $phpCli @accountArgs
if ($LASTEXITCODE -ne 0) { throw 'Local account preparation failed; review authority and existing state.' }
if ($InitializeOnly -or $NoServe) { return }
& npm.cmd run build
if ($LASTEXITCODE -ne 0) { throw 'Frontend build failed.' }
Write-Host "Open http://127.0.0.1:$Port . Complete first password setup, then sign in. Staff require TOTP."
Write-Host 'Use only local test accounts. No student records, email verification or university appointments were created.'
& $phpCli artisan serve --host=127.0.0.1 --port=$Port
