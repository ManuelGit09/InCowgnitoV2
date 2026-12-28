@echo off
title InCOWgnito System
color 0A

echo ========================================
echo    🐄 InCOWgnito System Launcher
echo ========================================
echo.
echo [1/2] Starting API Servers (for PHP dashboard)...
echo.

:: Start Cow API from api folder
cd /d "%~dp0api"
start /min cmd /c "python cow_api.py"

:: Wait 2 seconds
timeout /t 2 /nobreak > nul

:: Start Scanner API from api folder
start /min cmd /c "python scan_api.py"

:: Go back to main folder
cd /d "%~dp0"

echo [2/2] Starting Desktop Applications...
echo.

:: Start Desktop Apps
start /min cmd /c "python cow.py"
start /min cmd /c "python scan.py"

echo.
echo ========================================
echo    ✅ SYSTEM READY!
echo ========================================
echo.
echo 📡 APIs:      http://localhost:5000  +  http://localhost:5001
echo 🖥️ Desktop:   Cow + Scanner apps running
echo 🌐 Dashboard: http://localhost/Thesis/dashboard.php
echo.
echo ⏹️  To stop everything, close the windows
echo.
pause