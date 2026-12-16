@echo off
setlocal
title Daftar Nama Printer - ORION
cd /d "%~dp0"

echo ============================================================
echo  DAFTAR PRINTER DI PC INI
echo  Salin nama PERSIS dari kolom Name untuk mesin yang dipasang.
echo ============================================================
echo.

rem Jalankan lewat Windows PowerShell (powershell.exe). Get-Printer ada di
rem Windows 8/10/11; bila tidak ada, pakai Get-WmiObject (Windows 7).
set "CEK=$ada = Get-Command Get-Printer -ErrorAction SilentlyContinue; if ($ada) { Get-Printer | Select-Object Name, DriverName, PortName | Format-Table -AutoSize } else { Get-WmiObject -Class Win32_Printer | Select-Object Name, DriverName, PortName | Format-Table -AutoSize }"
set "PS=%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe"
if not exist "%PS%" set "PS=powershell"
"%PS%" -NoProfile -ExecutionPolicy Bypass -Command "%CEK%"

echo.
echo Tips kalau ingin mengetik sendiri:
echo  - Windows PowerShell (powershell.exe): Get-Printer ^| Select-Object Name
echo  - PowerShell 7 (pwsh):                  Get-CimInstance Win32_Printer ^| Select-Object Name
echo  - Command Prompt (cmd):                 wmic printer get name
echo.
echo Nama printer HARUS persis: huruf, spasi, tanda hubung, dan versi driver.
echo.
pause
endlocal
