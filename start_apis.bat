@echo off
rem Opens the InCOWgnito window. The same as the InCOWgnito icon on the desktop.
cd /d "%~dp0"
if not exist "venv\Scripts\pythonw.exe" (
    echo The folder "venv" is missing. See OPERATING_GUIDE.md, part 9.
    pause
    exit /b 1
)
start "" "venv\Scripts\pythonw.exe" "desktop\panel.pyw"
