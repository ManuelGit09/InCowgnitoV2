@echo off
REM InCOWgnito Integration - Quick Start Script for Windows

echo ==================================
echo InCOWgnito - Quick Start
echo ==================================
echo.

REM Check if Python is installed
python --version >nul 2>&1
if errorlevel 1 (
    echo X Python is not installed
    pause
    exit /b 1
)

echo + Python found

REM Check if Flask is installed
python -c "import flask" >nul 2>&1
if errorlevel 1 (
    echo ! Flask not installed
    echo Installing required packages...
    pip install -r requirements.txt
)

echo + Flask installed

REM Check if users.db exists
if not exist "users.db" (
    echo ! users.db not found
    echo The database will be created automatically
)

echo.
echo ==================================
echo Starting API Bridge Server...
echo ==================================
echo.
echo API will be available at: http://localhost:5000
echo Press Ctrl+C to stop
echo.

REM Start the Flask API
python api_bridge.py

pause
