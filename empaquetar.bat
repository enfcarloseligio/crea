@echo off
rem crea/empaquetar.bat
rem Doble clic: genera el ZIP instalable del plugin en builds\ (usa build.ps1).
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0build.ps1"
echo.
pause
