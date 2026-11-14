@echo off
rem SRIPS - starts the AI service and the PHP dashboard, then opens the browser.
setlocal
cd /d "%~dp0"
title SRIPS

if not exist ".venv\Scripts\python.exe" echo [!] Python environment not found. Run:  powershell -ExecutionPolicy Bypass -File scripts\setup.ps1
if not exist ".venv\Scripts\python.exe" pause
if not exist ".venv\Scripts\python.exe" exit /b 1
if not exist "runtime\php\php.exe" echo [!] PHP not found. Run:  powershell -ExecutionPolicy Bypass -File scripts\setup.ps1
if not exist "runtime\php\php.exe" pause
if not exist "runtime\php\php.exe" exit /b 1

echo Starting the AI service (YOLO + rail model) on 127.0.0.1:8765 ...
start "SRIPS AI" /min "%~dp0.venv\Scripts\python.exe" "%~dp0ai_service\app.py"

echo Starting the dashboard on http://127.0.0.1:8080 ...
start "SRIPS Web" /min "%~dp0runtime\php\php.exe" -c "%~dp0web\php.ini" -d "extension_dir=%~dp0runtime\php\ext" -S 127.0.0.1:8080 -t "%~dp0web\public" "%~dp0web\router.php"

echo Waiting for the models to load (about 15 seconds) ...
powershell -NoProfile -Command "for($i=0;$i -lt 90;$i++){try{$r=Invoke-RestMethod 'http://127.0.0.1:8765/health' -TimeoutSec 2; if($r.ok){exit 0}}catch{}; Start-Sleep -Seconds 1}; exit 1"
if errorlevel 1 echo [!] The AI service did not become ready. Open the "SRIPS AI" window to see why.

rem Set RG_NO_BROWSER=1 to start the services without opening the browser.
if not defined RG_NO_BROWSER start "" "http://127.0.0.1:8080/"
echo.
echo SRIPS is running. Use stop.bat to shut it down.
ping -n 4 127.0.0.1 >nul
