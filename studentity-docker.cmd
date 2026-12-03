@echo off
setlocal EnableExtensions
pushd "%~dp0" || exit /b 1
call :dispatch "%~1"
set "result=%errorlevel%"
popd
exit /b %result%

:dispatch
if /i "%~1"=="build" goto build
if /i "%~1"=="run" goto run
if /i "%~1"=="stop" goto stop
if /i "%~1"=="logs" goto logs
if not "%~1"=="" goto help

echo Studentity local Docker
echo [B] Build  [R] Run  [S] Stop  [L] Logs  [Q] Quit
choice /c BRSLQ /n /m "Select an action: "
if errorlevel 5 exit /b 0
if errorlevel 4 goto logs
if errorlevel 3 goto stop
if errorlevel 2 goto run
if errorlevel 1 goto build
exit /b 1

:build
docker --context desktop-linux build -t studentity-m0:local .
exit /b %errorlevel%

:run
docker --context desktop-linux container inspect studentity-m0 >nul 2>&1
if not errorlevel 1 goto existing
docker --context desktop-linux image inspect studentity-m0:local >nul 2>&1
if errorlevel 1 (
    echo Start Docker Desktop and run "%~nx0 build" if the image is missing.
    exit /b 1
)
set "APP_KEY="
for /f "delims=" %%K in ('docker --context desktop-linux run --rm studentity-m0:local php artisan key:generate --show') do set "APP_KEY=%%K"
if not "%APP_KEY:~0,7%"=="base64:" (
    echo Could not generate a disposable application key.
    exit /b 1
)
docker --context desktop-linux run --rm -d --name studentity-m0 -p 127.0.0.1:10000:10000 --env APP_KEY --env APP_ENV=production --env APP_DEBUG=false --env SESSION_DRIVER=array --env CACHE_STORE=array --env QUEUE_CONNECTION=sync studentity-m0:local
if errorlevel 1 exit /b 1
goto show_url

:existing
docker --context desktop-linux start studentity-m0 >nul
if errorlevel 1 exit /b 1

:show_url
echo Preview: http://127.0.0.1:10000/
echo Health:  http://127.0.0.1:10000/m0/health
exit /b 0

:stop
docker --context desktop-linux stop studentity-m0
exit /b %errorlevel%

:logs
docker --context desktop-linux logs --tail 60 studentity-m0
exit /b %errorlevel%

:help
echo Usage: %~nx0 [build^|run^|stop^|logs]
echo Run without arguments for the menu.
exit /b 0
