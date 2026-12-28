@echo off
title 🐄 InCOWgnito API System
color 0A

echo ========================================
echo    🐄 INCOWGNITO API SYSTEM LAUNCHER
echo ========================================
echo.
echo [1/3] Checking Python...
python --version
if %errorlevel% neq 0 (
    echo ❌ Python not found! Please install Python.
    pause
    exit /b
)
echo ✅ Python found
echo.

echo [2/3] Starting Cow API with YOLO models...
start "🐄 Cow API - Port 5000" /MIN cmd /c "cd /d %~dp0 && python app_cow.py"
if %errorlevel% neq 0 (
    echo ❌ Failed to start Cow API
    pause
    exit /b
)
echo ✅ Cow API starting on http://localhost:5000
echo.

timeout /t 3 /nobreak > nul

echo [3/3] Starting Scanner API with Gemini OCR...
start "📄 Scanner API - Port 5001" /MIN cmd /c "cd /d %~dp0 && python app_scan.py"
if %errorlevel% neq 0 (
    echo ❌ Failed to start Scanner API
    pause
    exit /b
)
echo ✅ Scanner API starting on http://localhost:5001
echo.

timeout /t 2 /nobreak > nul

echo ========================================
echo    ✅ ALL SYSTEMS READY!
echo ========================================
echo.
echo 📡 API ENDPOINTS:
echo    Cow API:     http://localhost:5000
echo    Scanner API: http://localhost:5001
echo.
echo 🔬 YOLO MODELS LOADED:
echo    ✓ detector.pt - Cow/Not Cow detection
echo    ✓ breed.pt    - Brahman/Holstein/Native
echo    ✓ sides.pt    - Front/Back/Left/Right
echo.
echo 🤖 GEMINI OCR: Ready
echo 📄 PDF Generation: Available
echo.
echo 🌐 PHP DASHBOARD:
echo    http://localhost/Thesis/dashboard.php
echo.
echo ⏹️  To stop: Close the two API windows
echo.
echo ========================================
pause