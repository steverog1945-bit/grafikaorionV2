<#
.SYNOPSIS
  Pasang ORION Monitor Agent (ERP) sebagai Scheduled Task SYSTEM.
.DESCRIPTION
  Dengan -ConfigName/-TaskName, satu PC yang men-drive dua printer (mis.
  EPSON + KONICA di PC yang sama) bisa memasang DUA agent terpisah dengan
  token masing-masing — satu agent tidak pernah berbagi token antar-mesin.

.CARA PAKAI
  PALING MUDAH: ekstrak zip bundle lalu klik dua kali PASANG-AGENT.cmd
  (klik Yes di UAC). Token/Server/Printers dibaca otomatis dari agent.config.
  1. Buat token di server ERP: php artisan monitoring-cetak:create-agent <id_mesin> --nama=PC-PRODUKSI-XX
  2. Klik kanan PowerShell -> Run as administrator
  3. .\install-agent.ps1 -ConfigFile .\agent.config
     (atau .\install-agent.ps1 -Token <token> -Printers '<NAMA PERSIS WMI>')
     Printer kedua di PC yang sama:
     .\install-agent.ps1 -Token <token2> -Printers '<PRINTER2>' -ConfigName agent.kedua.config -TaskName OrionMonitorAgent-KEDUA
#>
[CmdletBinding()]
param(
    [string]$Server = 'http://192.168.1.26/grafikaorionV2',
    [string]$Token = '',
    [string[]]$Printers = @(),
    [string]$InstallDir = (Join-Path $env:SystemDrive 'OrionMonitor'),
    [string]$TaskName = 'OrionMonitorAgent',
    [string]$ConfigName = 'agent.config',
    [string]$ConfigFile = ''
)

$ErrorActionPreference = 'Stop'

Write-Host '=== ORION Monitor Agent - Instalasi ===' -ForegroundColor Cyan

# Mode satu-klik: baca Server/Token/Printers dari agent.config bundle.
if ($ConfigFile) {
    if (-not (Test-Path $ConfigFile)) { throw "ConfigFile tidak ditemukan: $ConfigFile" }
    foreach ($baris in (Get-Content $ConfigFile)) {
        $t = ([string]$baris).Trim()
        if ($t.Length -eq 0 -or $t.StartsWith('#')) { continue }
        $eq = $t.IndexOf('=')
        if ($eq -lt 1) { continue }
        $k = $t.Substring(0, $eq).Trim()
        $v = $t.Substring($eq + 1).Trim()
        if ($k -eq 'Server' -and -not $PSBoundParameters.ContainsKey('Server')) { $Server = $v }
        elseif ($k -eq 'Token' -and -not $PSBoundParameters.ContainsKey('Token')) { $Token = $v }
        elseif ($k -eq 'Printers' -and -not $PSBoundParameters.ContainsKey('Printers')) {
            $Printers = @($v -split ',' | ForEach-Object { $_.Trim() } | Where-Object { $_ })
        }
    }
}

if (-not $Token) { $Token = Read-Host 'Token agent dari server ERP' }
if ($Printers.Count -eq 0) {
    Get-WmiObject -Class Win32_Printer | Select-Object Name, DriverName, PortName | Format-Table -AutoSize
    $p = Read-Host 'Nama printer Windows PERSIS, pisahkan dengan koma'
    $Printers = $p -split ',' | ForEach-Object { $_.Trim() } | Where-Object { $_ }
}
if ($Printers.Count -eq 0) { throw 'Minimal satu printer harus diisi.' }

# Validasi nama printer HARUS persis ada di Win32_Printer. Tanpa ini agent
# bisa "online" (hello/ping sukses) tetapi tidak pernah melihat satu pun
# job karena pencocokan prefix tidak pernah cocok.
$tersedia = @(Get-WmiObject -Class Win32_Printer | ForEach-Object { $_.Name })
foreach ($p in $Printers) {
    if ($tersedia -notcontains $p) {
        throw "Printer '$p' TIDAK ada persis di Win32_Printer. Tersedia: $($tersedia -join ' | '). Perbaiki baris Printers= di agent.config (Notepad) atau isi field Nama Printer di halaman Monitoring Cetak lalu unduh bundle baru, kemudian jalankan PASANG-AGENT.cmd lagi."
    }
}

if (-not (Test-Path $InstallDir)) { New-Item -ItemType Directory -Path $InstallDir -Force | Out-Null }

$path = Join-Path $InstallDir $ConfigName
$content  = "Server=$Server`r`n"
$content += "Token=$Token`r`n"
$content += "Printers=" + ($Printers -join ',') + "`r`n"
$content += "AgentPath=/api/monitoring-cetak/agent`r`n"
$content += "PollSeconds=2`r`n"
$content += "HeartbeatSeconds=30`r`n"
Set-Content -Path $path -Value $content -Encoding ASCII

# $PSScriptRoot tidak valid pada .ps1 di PowerShell 2.0 (hanya .psm1) —
# Split-Path $MyInvocation.MyCommand.Path adalah cara yang valid di PS2.0.
$srcDir = Split-Path -Parent $MyInvocation.MyCommand.Path
Copy-Item (Join-Path $srcDir 'OrionMonitorAgent.ps1') (Join-Path $InstallDir 'OrionMonitorAgent.ps1') -Force

$acl = Get-Acl $path
$acl.SetAccessRuleProtection($true, $false) | Out-Null
$acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('SYSTEM', 'FullControl', 'Allow')))
$acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('BUILTIN\Administrators', 'FullControl', 'Allow')))
Set-Acl $path $acl

# Hentikan instance lama lebih dulu: config hanya dibaca sekali saat proses
# mulai, jadi reinstall tanpa ini tidak berpengaruh dan token lama terus
# dipakai proses zombie.
# Task lama mungkin belum ada (pemasangan PERTAMA). Kegagalan /end bukan
# error — tanpa pembungkus cmd, stderr schtasks menjadi NativeCommandError
# dan $ErrorActionPreference='Stop' mematikan installer sebelum task dibuat.
cmd /c "schtasks /end /tn `"$TaskName`" >nul 2>&1" | Out-Null

$taskPath = Join-Path $InstallDir 'OrionMonitorAgent.ps1'
schtasks /create /tn $TaskName /tr "powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$taskPath`" -ConfigPath `"$path`"" /sc onstart /ru SYSTEM /rl HIGHEST /f | Out-Null
if ($LASTEXITCODE -ne 0) { throw "schtasks /create gagal (exit $LASTEXITCODE) untuk task $TaskName" }

$mulaRun = Get-Date
schtasks /run /tn $TaskName | Out-Null
if ($LASTEXITCODE -ne 0) { throw "schtasks /run gagal (exit $LASTEXITCODE) untuk task $TaskName" }

# Jangan nyatakan sukses sebelum agent benar-benar lolos hello.
$logPath = Join-Path $env:ProgramData 'OrionMonitor\agent.log'
$helloOk = $false
for ($i = 0; $i -lt 30; $i++) {
    Start-Sleep -Seconds 1
    if ((Test-Path $logPath) -and ((Get-Item $logPath).LastWriteTime -ge $mulaRun)) {
        if ((Get-Content $logPath -Tail 30 -ErrorAction SilentlyContinue) -match 'Hello OK') { $helloOk = $true; break }
    }
}

Write-Host ''
if ($helloOk) {
    Write-Host "Scheduled Task '$TaskName' terdaftar dan agent lolos Hello OK." -ForegroundColor Green
} else {
    Write-Host "PERINGATAN: task '$TaskName' terdaftar tetapi Hello OK belum terlihat dalam 30 dtk." -ForegroundColor Yellow
    Write-Host "Agent akan terus retry sendiri; cek log: $logPath" -ForegroundColor Yellow
}
Write-Host "Log agent: $logPath"
Write-Host "Config: $path"
