@echo off
setlocal
title Diagnosa Mesin Cetak - ORION
cd /d "%~dp0"

rem Tidak butuh Administrator dan tidak membaca token/password.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0diagnosa-mesin.ps1"
echo.
echo Selesai. Kirim isi file diagnosa-^<NAMA-PC^>.txt di folder ini ke operator ERP.
echo File TIDAK berisi token atau password.
echo.
pause
endlocal
