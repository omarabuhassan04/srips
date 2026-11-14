@echo off
rem SRIPS - stops the AI service (port 8765) and the dashboard (port 8080).
powershell -NoProfile -Command "Get-NetTCPConnection -LocalPort 8765,8080 -State Listen -ErrorAction SilentlyContinue | Select-Object -ExpandProperty OwningProcess -Unique | ForEach-Object { Stop-Process -Id $_ -Force -ErrorAction SilentlyContinue }"
echo SRIPS stopped.
ping -n 2 127.0.0.1 >nul
