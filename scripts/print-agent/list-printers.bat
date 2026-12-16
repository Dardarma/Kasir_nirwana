@echo off
title Kasir Nirwana - Daftar Printer Windows
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0print-agent.ps1" -ListPrinters
pause
