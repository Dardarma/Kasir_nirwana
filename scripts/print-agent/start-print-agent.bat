@echo off
title Kasir Nirwana - Thermal Print Agent
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0print-agent.ps1"
pause
