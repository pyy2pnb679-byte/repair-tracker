@echo off
title MZ Computer Solutions - Repair Job Tracker
cd /d "%~dp0"
echo Starting MZ Computer Solutions Repair Job Tracker...
py app.py
if errorlevel 1 (
    python app.py
)
pause
