<#
.SYNOPSIS
  Hapus ORION Monitor Agent dari PC ini. Jalankan sebagai Administrator.
  Tidak menyentuh ERP maupun mesin.

  -KeepConfig mempertahankan file agent.config* (hanya script .ps1 yang
  dihapus dari InstallDir).
#>
[CmdletBinding()]
param(
    [string]$TaskName = 'OrionMonitorAgent',
    [string]$InstallDir = (Join-Path $env:SystemDrive 'OrionMonitor'),
    [switch]$KeepConfig
)

$ErrorActionPreference = 'Stop'

# Task bisa saja belum ada; jangan biarkan stderr schtasks menghentikan
# script karena $ErrorActionPreference='Stop' (pembungkus cmd menahan stderr).
cmd /c "schtasks /end /tn `"$TaskName`" >nul 2>&1" | Out-Null
cmd /c "schtasks /delete /tn `"$TaskName`" /f >nul 2>&1" | Out-Null
if ($LASTEXITCODE -ne 0) {
    Write-Host "PERINGATAN: schtasks /delete untuk '$TaskName' exit $LASTEXITCODE (task mungkin tidak ada)." -ForegroundColor Yellow
} else {
    Write-Host "Scheduled task '$TaskName' dihapus."
}

if (Test-Path $InstallDir) {
    if ($KeepConfig) {
        Get-ChildItem -Path $InstallDir -Filter '*.ps1' -ErrorAction SilentlyContinue | Remove-Item -Force
        Write-Host "Script agent dihapus; config di $InstallDir dipertahankan (-KeepConfig)."
    } else {
        Remove-Item $InstallDir -Recurse -Force
        Write-Host "Folder $InstallDir dihapus."
    }
}

Write-Host 'Catatan: folder log %ProgramData%\OrionMonitor TIDAK dihapus (berisi agent.log historis).'
Write-Host 'Selesai. Cabut token di server ERP bila Anda mau menggunakannya lagi.'
