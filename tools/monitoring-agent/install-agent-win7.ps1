<#
.SYNOPSIS
  OrionMonitor Agent - Installer (Windows 7 / PowerShell 2.0+)
  Jalankan sebagai Administrator di PC mesin.
.DESCRIPTION
  Versi PS2.0-compatible dari install-agent.ps1 (logika sama): tidak memakai
  $PSScriptRoot (tidak valid pada .ps1 di PS 2.0), Get-WmiObject untuk
  daftar printer, dan memvalidasi hasil schtasks + Hello OK agent.

.CARA PAKAI (PALING MUDAH - satu klik)
  Ekstrak zip bundle, lalu klik dua kali PASANG-AGENT.cmd (klik Yes di UAC).
  Token, Server, dan Printers dibaca otomatis dari agent.config di folder itu.

.CARA PAKAI (manual)
  1. Copy folder monitoring-agent ke PC (mis. C:\monitoring-agent)
  2. Buka PowerShell sebagai Administrator
  3. Set-ExecutionPolicy RemoteSigned -Scope CurrentUser   (sekali saja, bila perlu)
  4. .\install-agent-win7.ps1 -ConfigFile .\agent.config
     (atau .\install-agent-win7.ps1 -Token <token> -Printers '<NAMA PERSIS WMI>')

  Cek daftar printer (Win7): Get-WmiObject Win32_Printer | Select-Object Name, DriverName, PortName

  Config file: C:\OrionMonitor\agent.config (plain key=value; dipanggil OrionMonitorAgent.ps1).
  Token didapat dari server ERP (tombol "Pasang agent" di halaman Monitoring Cetak).
#>
[CmdletBinding()]
param(
    [string]$Server = 'http://192.168.1.26/grafikaorionV2',
    [string]$Token = '',
    [string[]]$Printers = @(),
    [string]$InstallDir = (Join-Path $env:SystemDrive 'OrionMonitor'),
    [string]$TaskName = 'OrionMonitorAgent',
    [string]$ConfigName = 'agent.config',
    [string]$LogName = 'agent.log',
    [string]$ConfigFile = ''
)

$ErrorActionPreference = 'Stop'

# Transkrip seluruh proses (termasuk pesan error merah) ke satu file supaya
# operator bisa mengirim bukti kegagalan tanpa menyalin layar.
$logInstalasi = Join-Path $env:ProgramData 'OrionMonitor\install-agent.log'
try {
    $folderLog = Split-Path -Parent $logInstalasi
    if (-not (Test-Path $folderLog)) { New-Item -ItemType Directory -Path $folderLog -Force | Out-Null }
    try { Start-Transcript -Path $logInstalasi -Force | Out-Null }
    catch { Start-Transcript -Path $logInstalasi | Out-Null }
} catch { }

# Error apa pun ditampilkan sebagai SATU baris [ERROR] yang mudah dibaca.
# Tanpa trap, PowerShell 2.0/5.1 mencetak blok merah besar (CategoryInfo /
# FullyQualifiedErrorId) yang membingungkan operator; detailnya tetap masuk
# ke install-agent.log lewat transkrip di atas.
trap {
    Write-Host ''
    Write-Host ('[ERROR] ' + $_.Exception.Message) -ForegroundColor Red
    Write-Host 'Detail teknis tersimpan di %ProgramData%\OrionMonitor\install-agent.log - kirim file itu bila butuh bantuan.' -ForegroundColor Yellow
    if ($logInstalasi) { try { Stop-Transcript | Out-Null } catch { } }
    exit 1
}

# Get-WmiObject TIDAK ada di PowerShell 7 (hanya Windows PowerShell). Pakai
# Get-Printer (Windows 8+) lebih dulu, lalu fallback ke Get-WmiObject (Win7).
function Get-DaftarPrinter {
    $hasil = @()
    try { $hasil = @(Get-Printer -ErrorAction Stop | ForEach-Object { $_ }) } catch { }
    if ($hasil.Count -gt 0) { return $hasil }
    try { $hasil = @(Get-WmiObject -Class Win32_Printer -ErrorAction Stop | ForEach-Object { $_ }) } catch { }
    return $hasil
}

Write-Host '=== ORION Monitor Agent - Instalasi (Win7/PS2.0) ===' -ForegroundColor Cyan

# Mode satu-klik: baca Server/Token/Printers dari agent.config bundle.
# Parameter yang dikirim eksplisit di command line tetap menang.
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
        elseif ($k -eq 'LogName' -and -not $PSBoundParameters.ContainsKey('LogName') -and $v) { $LogName = $v }
        elseif ($k -eq 'Printers' -and -not $PSBoundParameters.ContainsKey('Printers')) {
            $Printers = @($v -split ',' | ForEach-Object { $_.Trim() } | Where-Object { $_ })
        }
    }
}

if (-not $Token) { $Token = Read-Host 'Token agent dari server ERP' }
if ($Printers.Count -eq 0) {
    Write-Host 'Printer belum diisi. Daftar printer di PC ini (atau jalankan LIHAT-PRINTER.cmd):'
    $printerObj = Get-DaftarPrinter
    $printerObj | Select-Object Name, DriverName, PortName | Format-Table -AutoSize
    $inputPrinters = Read-Host 'Nama printer Windows PERSIS, pisahkan dengan koma'
    $Printers = $inputPrinters -split ',' | ForEach-Object { $_.Trim() } | Where-Object { $_ }
}
if ($Printers.Count -eq 0) { throw 'Minimal satu printer harus diisi.' }

# Validasi nama printer harus persis ada di daftar printer PC ini (agent yang
# namanya meleset tetap online tetapi buta permanen).
$printerObj = Get-DaftarPrinter
$tersedia = @($printerObj | ForEach-Object { $_.Name })
foreach ($p in $Printers) {
    if ($tersedia -notcontains $p) {
        throw "Printer '$p' TIDAK ada persis di daftar printer PC ini. Tersedia: $($tersedia -join ' | '). Jalankan LIHAT-PRINTER.cmd di folder bundle untuk melihat nama PERSIS, lalu perbaiki baris Printers= di agent.config (Notepad) atau isi field Nama Printer di halaman Monitoring Cetak dan unduh bundle baru, kemudian jalankan PASANG-AGENT.cmd lagi."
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
$content += "LogName=$LogName`r`n"
Set-Content -Path $path -Value $content -Encoding ASCII

# JANGAN $PSScriptRoot: pada PS 2.0 variabel itu hanya valid di script
# module (.psm1), sehingga installer ini crash sebelum task dibuat.
$srcDir = Split-Path -Parent $MyInvocation.MyCommand.Path
Copy-Item (Join-Path $srcDir 'OrionMonitorAgent.ps1') (Join-Path $InstallDir 'OrionMonitorAgent.ps1') -Force

# ACL: hanya SYSTEM & Administrators
$acl = Get-Acl $path
$acl.SetAccessRuleProtection($true, $false) | Out-Null
$ruleSystem = New-Object System.Security.AccessControl.FileSystemAccessRule('SYSTEM', 'FullControl', 'Allow')
$ruleAdmin  = New-Object System.Security.AccessControl.FileSystemAccessRule('BUILTIN\Administrators', 'FullControl', 'Allow')
$acl.AddAccessRule($ruleSystem) | Out-Null
$acl.AddAccessRule($ruleAdmin)  | Out-Null
Set-Acl $path $acl

# Hentikan instance lama: config hanya dibaca saat proses mulai.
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

# Mesin lain di PC yang sama TIDAK boleh terganggu. Hanya task versi lama
# (nama default sebelum penamaan per-mesin) yang menunjuk printer SAMA yang
# dihapus — itu agent mesin ini juga, bukan mesin lain.
function BacaPrinterConfig([string]$cfgPath) {
    if (-not (Test-Path $cfgPath)) { return '' }
    $baris = @(Get-Content $cfgPath | Where-Object { $_ -match '^\s*Printers\s*=' })
    if ($baris.Count -eq 0) { return '' }
    $nilai = ([string]$baris[0]) -replace '^\s*Printers\s*=\s*', ''
    $daftar = @($nilai -split '[,|]' | ForEach-Object { $_.Trim().ToLower() } | Where-Object { $_ } | Sort-Object)
    return ($daftar -join ';')
}

function ConfigPathTask([string]$namaTask) {
    try {
        $out = @(& schtasks /query /tn $namaTask /xml 2>$null)
        if ($LASTEXITCODE -ne 0) { return '' }
        $teks = [string]::Join(' ', $out)
        $m = [regex]::Match($teks, '-ConfigPath\s+&quot;([^&]+)&quot;')
        if (-not $m.Success) { $m = [regex]::Match($teks, '-ConfigPath\s+"([^"]+)"') }
        if ($m.Success) { return $m.Groups[1].Value }
    } catch { }
    return ''
}

$printerKita = (@($Printers | ForEach-Object { $_.Trim().ToLower() } | Sort-Object) -join ';')
foreach ($namaLama in @('OrionMonitorAgent', 'OrionMonitorAgent-Hotfolder')) {
    if ($namaLama -eq $TaskName) { continue }
    $cfgLama = ConfigPathTask $namaLama
    if (-not $cfgLama) { continue }
    if ((BacaPrinterConfig $cfgLama) -eq $printerKita) {
        cmd /c "schtasks /end /tn `"$namaLama`" >nul 2>&1" | Out-Null
        cmd /c "schtasks /delete /tn `"$namaLama`" /f >nul 2>&1" | Out-Null
        Write-Host "Task lama '$namaLama' (printer sama) dihapus; tidak ada dua agent untuk mesin yang sama." -ForegroundColor Yellow
    }
}

$logPath = Join-Path (Join-Path $env:ProgramData 'OrionMonitor') $LogName
$helloOk = $false
for ($i = 0; $i -lt 30; $i++) {
    Start-Sleep -Seconds 1
    if ((Test-Path $logPath) -and ((Get-Item $logPath).LastWriteTime -ge $mulaRun)) {
        # -Tail baru ada di PowerShell 3+; PC Windows 7 (PS 2.0) gagal dengan
        # "parameter cannot be found" -> Select-Object -Last 30 (PS 2.0+).
        if ((@(Get-Content $logPath -ErrorAction SilentlyContinue) | Select-Object -Last 30) -match 'Hello OK') { $helloOk = $true; break }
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
if ($logInstalasi) { try { Stop-Transcript | Out-Null } catch { } }
