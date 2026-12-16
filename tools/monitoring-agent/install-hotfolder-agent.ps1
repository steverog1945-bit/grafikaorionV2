<#
.SYNOPSIS
  Pasang ORION Hotfolder Agent sebagai Scheduled Task SYSTEM (PS 2.0+).
.DESCRIPTION
  Jalur instalasi khusus mesin yang menerima pekerjaan lewat hotfolder RIP
  (FLORA OUTDOOR, Flexi/Onyx, dst). Sebelumnya tidak ada installer hotfolder:
  prosedur manual menunjuk file sumber di USB ($PWD) dan berbagi config/task
  dengan spooler agent, sehingga agent patah setiap USB dicabut / boot.

.CARA PAKAI
  PALING MUDAH: ekstrak zip bundle lalu klik dua kali PASANG-AGENT.cmd
  (klik Yes di UAC). Token/Server/Printers/HotPath dibaca dari agent.config.
  1. Buat token di server ERP: php artisan monitoring-cetak:create-agent <id_mesin> --nama=PC-<MESIN>
  2. PowerShell Administrator di PC mesin:
     .\install-hotfolder-agent.ps1 -ConfigFile .\agent.config
     (atau .\install-hotfolder-agent.ps1 -Token <token> -HotPath 'C:\RIP\IN' -Printers 'FLORA OUTDOOR')
  3. HotPath HARUS folder hotfolder RIP yang sebenarnya (tanya operator RIP).
#>
[CmdletBinding()]
param(
    [string]$Server = 'http://192.168.1.26/grafikaorionV2',
    [string]$Token = '',
    [string[]]$Printers = @(),
    [string]$HotPath = '',
    [int]$SettleSeconds = 15,
    [string]$InstallDir = (Join-Path $env:SystemDrive 'OrionMonitor'),
    [string]$ConfigName = 'agent.hotfolder.config',
    [string]$TaskName = 'OrionMonitorAgent-Hotfolder',
    [string]$LogName = 'hotfolder-agent.log',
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

Write-Host '=== ORION Hotfolder Monitor Agent - Instalasi ===' -ForegroundColor Cyan

# Mode satu-klik: baca nilai dari agent.config bundle.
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
        elseif ($k -eq 'HotPath' -and -not $PSBoundParameters.ContainsKey('HotPath')) { $HotPath = $v }
        elseif ($k -eq 'SettleSeconds' -and -not $PSBoundParameters.ContainsKey('SettleSeconds')) {
            $n = 0
            if ([int]::TryParse($v, [ref]$n) -and $n -ge 0) { $SettleSeconds = $n }
        }
        elseif ($k -eq 'Printers' -and -not $PSBoundParameters.ContainsKey('Printers')) {
            $Printers = @($v -split ',' | ForEach-Object { $_.Trim() } | Where-Object { $_ })
        }
    }
}

if (-not $Token) { $Token = Read-Host 'Token agent dari server ERP' }
if ($Printers.Count -eq 0) {
    $p = Read-Host 'Nama mesin (kolom Printers, mis. FLORA OUTDOOR)'
    $Printers = $p -split ',' | ForEach-Object { $_.Trim() } | Where-Object { $_ }
}
if ($Printers.Count -eq 0) { throw 'Minimal satu Printers harus diisi.' }
if (-not $HotPath) { $HotPath = Read-Host 'HotPath folder hotfolder RIP yang sebenarnya (mis. C:\RIP\IN)' }
if (-not (Test-Path $HotPath)) { throw "HotPath tidak ditemukan di PC ini: $HotPath. Perbaiki baris HotPath= di agent.config (Notepad) atau isi field HotPath di halaman Monitoring Cetak lalu unduh bundle baru, kemudian jalankan PASANG-AGENT.cmd lagi." }

if (-not (Test-Path $InstallDir)) { New-Item -ItemType Directory -Path $InstallDir -Force | Out-Null }

$path = Join-Path $InstallDir $ConfigName
$content  = "Server=$Server`r`n"
$content += "Token=$Token`r`n"
$content += "Printers=" + ($Printers -join ',') + "`r`n"
$content += "HotPath=$HotPath`r`n"
$content += "SettleSeconds=$SettleSeconds`r`n"
$content += "AgentPath=/api/monitoring-cetak/agent`r`n"
$content += "PollSeconds=3`r`n"
$content += "HeartbeatSeconds=30`r`n"
$content += "LogName=$LogName`r`n"
Set-Content -Path $path -Value $content -Encoding ASCII

$srcDir = Split-Path -Parent $MyInvocation.MyCommand.Path
Copy-Item (Join-Path $srcDir 'OrionHotfolderAgent.ps1') (Join-Path $InstallDir 'OrionHotfolderAgent.ps1') -Force

$acl = Get-Acl $path
$acl.SetAccessRuleProtection($true, $false) | Out-Null
$acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('SYSTEM', 'FullControl', 'Allow')))
$acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('BUILTIN\Administrators', 'FullControl', 'Allow')))
Set-Acl $path $acl

# Task lama mungkin belum ada (pemasangan PERTAMA). Kegagalan /end bukan
# error — tanpa pembungkus cmd, stderr schtasks menjadi NativeCommandError
# dan $ErrorActionPreference='Stop' mematikan installer sebelum task dibuat.
cmd /c "schtasks /end /tn `"$TaskName`" >nul 2>&1" | Out-Null

$taskPath = Join-Path $InstallDir 'OrionHotfolderAgent.ps1'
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
