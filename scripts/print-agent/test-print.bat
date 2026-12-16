@echo off
title Kasir Nirwana - Test Print Thermal
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0print-agent.ps1" -TestPrint
pause
