@echo off
setlocal
cd /d "%~dp0"
fltmc >nul 2>&1
if errorlevel 1 (
  echo Please right-click this file and select Run as administrator.
  pause
  exit /b 1
)
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0install-services.ps1"
set "RESULT=%ERRORLEVEL%"
pause
exit /b %RESULT%
