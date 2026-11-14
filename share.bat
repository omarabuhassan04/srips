@echo off
rem SRIPS - gives the running site a temporary public https link (Cloudflare quick tunnel, no account needed).
rem Run start.bat first. The link works while this window stays open, and changes every time.
setlocal
cd /d "%~dp0"
title SRIPS public link

if not exist "runtime\cloudflared\cloudflared.exe" (
    echo Downloading cloudflared from Cloudflare's GitHub releases ...
    if not exist "runtime\cloudflared" mkdir "runtime\cloudflared"
    powershell -NoProfile -Command "Invoke-WebRequest -UseBasicParsing -Uri 'https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe' -OutFile 'runtime\cloudflared\cloudflared.exe'"
    if errorlevel 1 (
        echo [!] Download failed. Check the internet connection and try again.
        pause
        exit /b 1
    )
)

echo.
echo The public link appears below in a box, ending in .trycloudflare.com
echo Keep this window open while people use the link. Close it to stop sharing.
echo.
"runtime\cloudflared\cloudflared.exe" tunnel --no-autoupdate --url http://127.0.0.1:8080
pause
