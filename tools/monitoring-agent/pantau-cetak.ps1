<#
.SYNOPSIS
  ORION - Pantau job cetak di spooler Windows selama 2 menit (Windows 7 / PS 2.0+).
.DESCRIPTION
  Dijalankan TANPA Administrator dan TIDAK membaca token/password/agent.config.
  Tujuan: membuktikan apa yang SEBENARNYA terlihat Windows saat mesin mencetak
  — nama antrean job, dokumen, halaman, status, dan berapa lama job ada di
  spooler. Sampling tiap detik supaya job yang hanya lewat sebentar (mis.
  diserahkan ke Onyx/Flexi) tetap terekam.

  Cara pakai: klik dua kali PANTAU-CETAK.cmd, lalu SEGERA cetak 1 file dari
  aplikasi/RIP ke mesin yang dipantau. Tunggu 2 menit, kirim
  pantau-cetak-<COMPUTERNAME>.txt.
#>
param(
    [int]$Detik = 120
)

$ErrorActionPreference = 'SilentlyContinue'
$script:out = New-Object System.Collections.ArrayList

function Tulis([string]$s) {
    [void]$script:out.Add($s)
    Write-Host $s
}

function Angka([object]$obj, [string]$nama) {
    try { return [int]$obj.$nama } catch { return 0 }
}

if ($Detik -lt 5) { $Detik = 5 }
if ($Detik -gt 600) { $Detik = 600 }

Tulis '=== PANTAU JOB CETAK ORION ==='
Tulis ('Komputer   : ' + $env:COMPUTERNAME)
Tulis ('User       : ' + $env:USERDOMAIN + '\' + $env:USERNAME)
Tulis ('Mulai      : ' + (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'))
Tulis ('Durasi     : ' + $Detik + ' detik (sampling tiap 1 detik)')
$os = Get-WmiObject -Class Win32_OperatingSystem
if ($os) { Tulis ('OS         : ' + $os.Caption + ' (' + $os.Version + ')') }
Tulis ('PowerShell : ' + $PSVersionTable.PSVersion.ToString())

$spooler = Get-WmiObject -Class Win32_Service -Filter "Name='Spooler'"
if ($spooler) { Tulis ('Spooler    : state=' + $spooler.State + ' | start=' + $spooler.StartMode) }

Tulis ''
Tulis '=== PRINTER WINDOWS DI PC INI ==='
$printers = @(Get-WmiObject -Class Win32_Printer)
if ($printers.Count -eq 0) {
    Tulis '(TIDAK ADA printer terdaftar)'
} else {
    foreach ($p in $printers) {
        Tulis ('- ' + $p.Name + ' | port=' + $p.PortName + ' | status=' + $p.PrinterStatus + ' | kerja=' + $p.WorkOffline)
    }
}

Tulis ''
Tulis '=== JOB SPOOLER YANG SUDAH ADA SAAT MULAI ==='
$awal = @(Get-WmiObject -Class Win32_PrintJob)
if ($awal.Count -eq 0) {
    Tulis '(kosong)'
} else {
    foreach ($j in $awal) {
        Tulis ('- ' + $j.Name + ' | doc=' + $j.Document + ' | ' + $j.PagesPrinted + '/' + $j.TotalPages + ' hal | status=' + $j.JobStatus)
    }
}

Tulis ''
Tulis ('=== MULAI MEMANTAU - SILAKAN CETAK SEKARANG (' + $Detik + ' dtk) ===')

$terlihat = @{}
$riwayat = New-Object System.Collections.ArrayList

for ($i = 0; $i -lt $Detik; $i++) {
    $sekarang = Get-Date
    $stamp = $sekarang.ToString('HH:mm:ss')
    $jobsSekarang = @()
    $gagalWmi = $false
    try {
        $jobsSekarang = @(Get-WmiObject -Class Win32_PrintJob -ErrorAction Stop)
    } catch {
        $gagalWmi = $true
    }
    if ($gagalWmi) {
        if ($i -eq 0) { Tulis ($stamp + ' : query Win32_PrintJob gagal') }
        Start-Sleep -Seconds 1
        continue
    }

    $kini = @{}
    foreach ($j in $jobsSekarang) {
        $nm = [string]$j.Name
        $doc = [string]$j.Document
        $ts = ''
        try { $ts = [string]$j.TimeSubmitted } catch { }
        $kunci = $nm + '|' + $doc + '|' + $ts
        $kini[$kunci] = $true
        $tot = Angka $j 'TotalPages'
        $cetak = Angka $j 'PagesPrinted'
        $st = ''
        try { $st = [string]$j.JobStatus } catch { }
        $sz = 0
        try { $sz = [long]$j.Size } catch { }

        if (-not $terlihat.ContainsKey($kunci)) {
            $terlihat[$kunci] = @{
                Name = $nm; Doc = $doc; Mulai = $sekarang; Terakhir = $sekarang
                Cetak = $cetak; Total = $tot; Status = $st; Size = $sz
            }
            Tulis ($stamp + ' MUNCUL  : ' + $nm + ' | doc=' + $doc + ' | ' + $cetak + '/' + $tot + ' hal | status=' + $st + ' | ' + $sz + ' B')
        } else {
            $r = $terlihat[$kunci]
            $r.Terakhir = $sekarang
            if ($cetak -ne $r.Cetak -or $tot -ne $r.Total) {
                Tulis ($stamp + ' PROGRES : ' + $nm + ' | doc=' + $doc + ' | ' + $cetak + '/' + $tot + ' hal | status=' + $st)
            }
            if ($st -ne $r.Status) {
                Tulis ($stamp + ' STATUS  : ' + $nm + ' | doc=' + $doc + ' | status ' + $r.Status + ' -> ' + $st)
            }
            $r.Cetak = $cetak
            $r.Total = $tot
            $r.Status = $st
            $r.Size = $sz
        }
    }

    foreach ($k in @($terlihat.Keys)) {
        if (-not $kini.ContainsKey($k)) {
            $r = $terlihat[$k]
            $lama = [int]($sekarang - $r.Mulai).TotalSeconds
            Tulis ($stamp + ' HILANG  : ' + $r.Name + ' | doc=' + $r.Doc + ' | terlihat ' + $lama + ' dtk | terakhir ' + $r.Cetak + '/' + $r.Total + ' hal | status=' + $r.Status)
            [void]$riwayat.Add(@{ Name = $r.Name; Doc = $r.Doc; Mulai = $r.Mulai; Terakhir = $sekarang; Detik = $lama; Cetak = $r.Cetak; Total = $r.Total; Status = $r.Status })
            $terlihat.Remove($k)
        }
    }

    Start-Sleep -Seconds 1
}

Tulis ''
Tulis '=== RINGKASAN JOB YANG TERLIHAT SELAMA PANTAUAN ==='
if ($riwayat.Count -eq 0 -and $terlihat.Count -eq 0) {
    Tulis '(TIDAK ADA job spooler Windows terlihat sama sekali selama pantauan)'
    Tulis 'Artinya: saat mencetak, Windows TIDAK menahan job di antrean.'
    Tulis 'Kemungkinan RIP (Onyx/Flexi) mengirim langsung ke printer atau job'
    Tulis 'diserahkan ke RIP dalam waktu kurang dari 1 detik. Kirim file ini'
    Tulis 'beserta diagnosa-<NAMAPC>.txt (DIAGNOSA-MESIN.cmd) ke operator ERP.'
} else {
    foreach ($x in $riwayat) {
        Tulis ('- ' + $x.Name + ' | doc=' + $x.Doc + ' | mulai=' + $x.Mulai.ToString('HH:mm:ss') + ' | selesai=' + $x.Terakhir.ToString('HH:mm:ss') + ' | ' + $x.Detik + ' dtk | ' + $x.Cetak + '/' + $x.Total + ' hal | status=' + $x.Status)
    }
    foreach ($k in @($terlihat.Keys)) {
        $r = $terlihat[$k]
        $lama = [int](((Get-Date) - $r.Mulai).TotalSeconds)
        Tulis ('- ' + $r.Name + ' | doc=' + $r.Doc + ' | masih ada saat pantauan berakhir | ' + $lama + ' dtk | ' + $r.Cetak + '/' + $r.Total + ' hal | status=' + $r.Status)
    }
}

Tulis ''
Tulis '=== LOG AGENT TERBARU (tanpa token) ==='
$logDir = Join-Path $env:ProgramData 'OrionMonitor'
$logs = @(Get-ChildItem -LiteralPath $logDir -Filter '*.log' -ErrorAction SilentlyContinue | Where-Object { $_.Name -match '^(hotfolder-)?agent' })
if ($logs.Count -eq 0) {
    Tulis '(tidak ada file log agent di ' + $logDir + ')'
} else {
    foreach ($f in $logs) {
        Tulis ('--- ' + $f.FullName + ' ---')
        foreach ($baris in @(Get-Content -LiteralPath $f.FullName -ErrorAction SilentlyContinue | Select-Object -Last 15)) {
            Tulis ([string]$baris)
        }
    }
}

Tulis ''
Tulis '=== SELESAI ==='
Tulis ('Selesai    : ' + (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'))

$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$dest = Join-Path $scriptDir ('pantau-cetak-' + $env:COMPUTERNAME + '.txt')
try {
    $script:out | Out-File -FilePath $dest -Encoding UTF8
} catch {
    $dest = Join-Path $env:TEMP ('pantau-cetak-' + $env:COMPUTERNAME + '.txt')
    $script:out | Out-File -FilePath $dest -Encoding UTF8
}

Write-Host ''
Write-Host ('HASIL TERSIMPAN: ' + $dest)
Write-Host 'File ini TIDAK berisi token/password. Kirim isinya ke operator ERP.'
