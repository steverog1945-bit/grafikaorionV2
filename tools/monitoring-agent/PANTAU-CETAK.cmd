@echo off
setlocal
title Pantau Job Cetak - ORION
cd /d "%~dp0"

echo ============================================================
echo  PANTAU JOB CETAK - ORION (tanpa admin, tanpa token)
echo ============================================================
echo  1. Biarkan jendela ini terbuka; pemantauan berjalan 2 menit.
echo  2. SEGERA cetak 1 file dari aplikasi/RIP ke mesin yang dipantau.
echo  3. Tunggu sampai muncul baris === SELESAI ===.
echo  4. Kirim file pantau-cetak-NAMAPC.txt (lihat baris HASIL TERSIMPAN).
echo ============================================================
echo.

set "PS=%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe"
if not exist "%PS%" set "PS=powershell"
"%PS%" -NoProfile -ExecutionPolicy Bypass -File "%~dp0pantau-cetak.ps1" -Detik 120

echo.
echo Selesai. Kirim file pantau-cetak-NAMAPC.txt ke operator ERP (tanpa token).
pause
endlocal
