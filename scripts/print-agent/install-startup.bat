@echo off
title Kasir Nirwana - Pasang Auto-Start Windows
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "$ws = New-Object -ComObject WScript.Shell; $s = $ws.CreateShortcut((Join-Path ([Environment]::GetFolderPath('Startup')) 'KasirNirwanaPrintAgent.lnk')); $s.TargetPath = 'powershell.exe'; $s.Arguments = '-NoProfile -ExecutionPolicy Bypass -WindowStyle Minimized -File \"' + (Join-Path '%~dp0' 'print-agent.ps1') + '\"'; $s.WorkingDirectory = '%~dp0'; $s.Save(); Write-Host 'Berhasil dipasang di Windows Startup!' -ForegroundColor Green"
pause
