param([ValidateRange(1024,65535)][int]$Port = 8085)
$ErrorActionPreference = 'Stop'
$projectPath = Split-Path -Parent $PSScriptRoot
$demoPhp = 'C:\tools\php84\php.exe'
if (!(Test-Path -LiteralPath $demoPhp)) { throw 'PHP 8.4 is required at C:\tools\php84\php.exe.' }
$privatePath = Join-Path $projectPath 'storage\app\private\student-demo-runtime.json'
if (!(Test-Path -LiteralPath $privatePath)) {
    $runtime = [ordered]@{purpose='student-demo-local-v1'}
    foreach ($key in @('APP_KEY','SYNTHETIC_M1_REGISTRATION_KEY','SYNTHETIC_M1_AUTHENTICATION_KEY','SYNTHETIC_M1_MFA_KEY')) {
        $bytes = New-Object byte[] 32
        $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
        try { $generator.GetBytes($bytes) } finally { $generator.Dispose() }
        $runtime[$key] = 'base64:' + [Convert]::ToBase64String($bytes)
    }
    $runtime | ConvertTo-Json | Set-Content -LiteralPath $privatePath -Encoding UTF8
}
$runtime = Get-Content -LiteralPath $privatePath -Raw | ConvertFrom-Json
if ($runtime.purpose -ne 'student-demo-local-v1') { throw 'Unexpected demo key file; it has not been changed.' }
$settings = @{'APP_ENV'='local';'APP_DEBUG'='false';'APP_URL'="http://127.0.0.1:$Port";'STUDENTITY_SYNTHETIC_M1'='true';'STUDENTITY_STUDENT_DEMO'='true';'SANCTUM_STATEFUL_DOMAINS'="127.0.0.1:$Port";'PATH'=('C:\tools\php84;' + $env:PATH)}
foreach ($key in @('APP_KEY','SYNTHETIC_M1_REGISTRATION_KEY','SYNTHETIC_M1_AUTHENTICATION_KEY','SYNTHETIC_M1_MFA_KEY')) {
    $value = $runtime.$key
    if ($value -notmatch '^base64:[A-Za-z0-9+/]{43}=$') { throw 'Demo key file is incomplete; no key was rotated.' }
    $settings[$key] = $value
}
$previousDemoEnv = @{}
Push-Location $projectPath
try {
    foreach ($key in $settings.Keys) {
        $previousDemoEnv[$key] = [Environment]::GetEnvironmentVariable($key,'Process')
        [Environment]::SetEnvironmentVariable($key,$settings[$key],'Process')
    }
    & $demoPhp artisan studentity:student-demo:init
    if ($LASTEXITCODE -ne 0) { throw 'Demo initialization failed. Check that local MongoDB rs0 is running.' }
    Write-Host "Student demo: http://127.0.0.1:$Port/demo/start"
    Write-Host 'Use fictional @example.invalid accounts. Ctrl+C stops this server; saved drafts are retained.'
    & $demoPhp artisan serve --host=127.0.0.1 --port=$Port --no-reload
} finally {
    foreach ($key in $previousDemoEnv.Keys) { [Environment]::SetEnvironmentVariable($key,$previousDemoEnv[$key],'Process') }
    Pop-Location
}
