<#
.SYNOPSIS
  ORION - Diagnosa PC mesin cetak (Windows 7 / PowerShell 2.0+).
.DESCRIPTION
  Dijalankan TANPA Administrator dan TIDAK membaca token/password/agent.config.
  Mengumpulkan fakta apa adanya dari PC ini:
    - daftar printer Windows (Win32_Printer), antrean (Win32_PrintJob), port TCP/IP
    - proses RIP yang berjalan (Flexi/Onyx/dll)
    - program cetak/RIP yang terpasang + service terkait
    - folder kandidat hotfolder/RIP (nama mengandung flexi/hot/rip/job/print/dst)
    - file dokumen terbaru di Desktop/Documents/Downloads/Public
  Hasil ditampilkan di layar DAN disimpan ke diagnosa-<COMPUTERNAME>.txt
  di folder script ini. File ini aman dikirim ke operator ERP.
#>
$ErrorActionPreference = 'SilentlyContinue'
$script:out = New-Object System.Collections.ArrayList

function Tulis([string]$s) {
    [void]$script:out.Add($s)
}

Tulis '=== IDENTITAS PC ==='
Tulis ('Komputer   : ' + $env:COMPUTERNAME)
Tulis ('User       : ' + $env:USERDOMAIN + '\' + $env:USERNAME)
Tulis ('Waktu      : ' + (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'))
$os = Get-WmiObject -Class Win32_OperatingSystem
if ($os) { Tulis ('OS         : ' + $os.Caption + ' (' + $os.Version + ')') }
Tulis ('PowerShell : ' + $PSVersionTable.PSVersion.ToString())

Tulis ''
Tulis '=== PRINTER WINDOWS (Win32_Printer) ==='
$printers = @(Get-WmiObject -Class Win32_Printer)
if ($printers.Count -eq 0) {
    Tulis '(TIDAK ADA printer terdaftar di Windows / spooler)'
} else {
    Tulis ('Jumlah printer: ' + $printers.Count)
    foreach ($p in $printers) {
        Tulis ('- ' + $p.Name)
        Tulis ('    driver=' + $p.DriverName + ' | port=' + $p.PortName + ' | default=' + $p.Default + ' | shared=' + $p.Shared + ' | network=' + $p.Network + ' | workoffline=' + $p.WorkOffline + ' | status=' + $p.PrinterStatus)
    }
}

Tulis ''
Tulis '=== ANTREAN SPOOLER SAAT INI (Win32_PrintJob) ==='
$jobs = @(Get-WmiObject -Class Win32_PrintJob)
if ($jobs.Count -eq 0) {
    Tulis '(tidak ada job di antrean spooler saat diagnosa dijalankan)'
} else {
    foreach ($j in $jobs) {
        Tulis ('- ' + $j.Name + ' | doc=' + $j.Document + ' | ' + $j.PagesPrinted + '/' + $j.TotalPages + ' hal | status=' + $j.JobStatus)
    }
}

Tulis ''
Tulis '=== PORT PRINTER TCP/IP (Win32_TCPIPPrinterPort) ==='
$ports = @(Get-WmiObject -Class Win32_TCPIPPrinterPort)
if ($ports.Count -eq 0) {
    Tulis '(tidak ada port TCP/IP printer)'
} else {
    foreach ($pt in $ports) {
        Tulis ('- ' + $pt.Name + ' | host=' + $pt.HostAddress + ' | port=' + $pt.PortNumber + ' | protokol=' + $pt.Protocol)
    }
}

Tulis ''
Tulis '=== PROSES TERKAIT CETAK/RIP ==='
$polaProses = '(?i)flexi|SAi|prod(uction)?\s*manager|photoprint|wasatch|onyx|rip|maint|century|rhino|dtf|mimaki|roland|print'
$proses = @(Get-WmiObject -Class Win32_Process | Where-Object { $_.Name -match $polaProses -or ($_.CommandLine -and $_.CommandLine -match $polaProses) })
if ($proses.Count -eq 0) {
    Tulis '(tidak ada proses cocok)'
} else {
    foreach ($pr in $proses) {
        $cmd = ''
        if ($pr.CommandLine) { $cmd = [string]$pr.CommandLine }
        if ($cmd.Length -gt 220) { $cmd = $cmd.Substring(0, 220) + '...' }
        Tulis ('- ' + $pr.Name + ' (PID ' + $pr.ProcessId + ') | ' + $pr.ExecutablePath)
        if ($cmd -and $cmd -notmatch '(?i)powershell|WMIC') { Tulis ('    cmd=' + $cmd) }
    }
}

Tulis ''
Tulis '=== PROGRAM TERPASANG TERKAIT ==='
$roots = @(
    'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\*',
    'HKLM:\SOFTWARE\WOW6432Node\Microsoft\Windows\CurrentVersion\Uninstall\*',
    'HKCU:\SOFTWARE\Microsoft\Windows\CurrentVersion\Uninstall\*'
)
$program = @()
foreach ($root in $roots) {
    $items = @(Get-ItemProperty -Path $root -ErrorAction SilentlyContinue)
    foreach ($it in $items) {
        $nama = [string]$it.DisplayName
        if ($nama -and ($nama -match '(?i)flexi|SAi|RIP|print|onyx|wasatch|century|rhino|dtf|mimaki|roland|photo|maint')) {
            $program += ('- ' + $nama + ' | versi=' + $it.DisplayVersion + ' | lokasi=' + $it.InstallLocation)
        }
    }
}
$program = @($program | Select-Object -Unique)
if ($program.Count -eq 0) { Tulis '(tidak ada program cocok di registry Uninstall)' } else { foreach ($x in $program) { Tulis $x } }

Tulis ''
Tulis '=== SERVICE TERKAIT ==='
$svc = @(Get-WmiObject -Class Win32_Service | Where-Object { $_.Name -match '(?i)spool|flexi|sai|rip|print|onyx|century|rhino|dtf' -or ($_.PathName -and $_.PathName -match '(?i)flexi|SAi|RIP|production|onyx|century|rhino|dtf') })
$cekSpooler = Get-WmiObject -Class Win32_Service -Filter "Name='Spooler'"
if ($cekSpooler) {
    Tulis ('- Spooler (WAJIB) | state=' + $cekSpooler.State + ' | start=' + $cekSpooler.StartMode + ' | ' + $cekSpooler.PathName)
}
foreach ($s in $svc) {
    if ($s.Name -ne 'Spooler') {
        Tulis ('- ' + $s.Name + ' | state=' + $s.State + ' | start=' + $s.StartMode + ' | ' + $s.PathName)
    }
}

Tulis ''
Tulis '=== FOLDER KANDIDAT HOTFOLDER/RIP ==='
$skip = @('windows','$recycle.bin','system volume information','winsxs','windowsapps','config.msi','perflogs','recovery','msocache','documents and settings','node_modules','.git')
$polaFolder = '(?i)flexi|hot|rip|sai|job|print|out|drop|cetak|produksi|production|spool|dtf|century|rhino|onyx'
$kandidat = @()
$drives = @(Get-WmiObject -Class Win32_LogicalDisk -Filter 'DriveType=3')
foreach ($disk in $drives) {
    $root = [string]$disk.DeviceID + '\'
    $atas = @(Get-ChildItem -LiteralPath $root -ErrorAction SilentlyContinue | Where-Object { $_.PSIsContainer } | Select-Object -ExpandProperty Name)
    Tulis ('Drive ' + $root + ' folder atas: ' + ($atas -join ', '))
    $queue = New-Object System.Collections.Queue
    foreach ($sub in @(Get-ChildItem -LiteralPath $root -ErrorAction SilentlyContinue | Where-Object { $_.PSIsContainer })) {
        if ($skip -notcontains $sub.Name.ToLower()) {
            $queue.Enqueue((New-Object PSObject -Property @{ Path = [string]$sub.FullName; Depth = 1 }))
        }
    }
    $visited = 0
    while ($queue.Count -gt 0 -and $visited -lt 5000) {
        $item = $queue.Dequeue()
        $p = [string]$item.Path
        $depth = [int]$item.Depth
        $visited++
        $nm = Split-Path -Leaf $p
        if ($nm -match $polaFolder) { $kandidat += $p }
        if ($depth -lt 3) {
            foreach ($sub in @(Get-ChildItem -LiteralPath $p -ErrorAction SilentlyContinue | Where-Object { $_.PSIsContainer })) {
                $low = $sub.Name.ToLower()
                if ($skip -notcontains $low) {
                    $queue.Enqueue((New-Object PSObject -Property @{ Path = [string]$sub.FullName; Depth = ($depth + 1) }))
                }
            }
        }
    }
}
$kandidat = @($kandidat | Select-Object -Unique)
if ($kandidat.Count -eq 0) {
    Tulis '(tidak ada folder cocok dalam 3 tingkat dari root drive)'
} else {
    Tulis ('Jumlah kandidat: ' + $kandidat.Count + ' (terbatas pemindaian 5000 folder per drive)')
    $no = 0
    foreach ($k in $kandidat) {
        $no++
        if ($no -gt 25) { Tulis '... (daftar dipotong 25 folder)'; break }
        Tulis ('DIR: ' + $k)
        $files = @(Get-ChildItem -LiteralPath $k -ErrorAction SilentlyContinue | Where-Object { -not $_.PSIsContainer })
        Tulis ('    file langsung=' + $files.Count)
        foreach ($f in @($files | Sort-Object LastWriteTime -Descending | Select-Object -First 6)) {
            Tulis ('    ' + $f.LastWriteTime.ToString('yyyy-MM-dd HH:mm') + ' | ' + $f.Length + ' B | ' + $f.Name)
        }
        $subs = @(Get-ChildItem -LiteralPath $k -ErrorAction SilentlyContinue | Where-Object { $_.PSIsContainer })
        if ($subs.Count -gt 0) {
            Tulis ('    subfolder: ' + ((@($subs | Select-Object -First 12 | ForEach-Object { $_.Name })) -join ', '))
        }
    }
}

Tulis ''
Tulis '=== DOKUMEN/FILE TERBARU DI FOLDER UMUM ==='
function DaftarFileBaru([string]$folder, [string]$label) {
    if (-not (Test-Path -LiteralPath $folder)) { return }
    $files = @(Get-ChildItem -LiteralPath $folder -ErrorAction SilentlyContinue | Where-Object { -not $_.PSIsContainer -and $_.Extension -match '(?i)^\.(pdf|tif|tiff|prn|plt|ps|eps|jpg|jpeg|png|bmp|rip|job)$' } | Sort-Object LastWriteTime -Descending | Select-Object -First 8)
    if ($files.Count -eq 0) { return }
    Tulis ('[' + $label + '] ' + $folder)
    foreach ($f in $files) {
        Tulis ('    ' + $f.LastWriteTime.ToString('yyyy-MM-dd HH:mm') + ' | ' + $f.Length + ' B | ' + $f.Name)
    }
}
DaftarFileBaru (Join-Path $env:USERPROFILE 'Desktop') 'Desktop'
DaftarFileBaru (Join-Path $env:USERPROFILE 'Documents') 'Documents'
DaftarFileBaru (Join-Path $env:USERPROFILE 'Downloads') 'Downloads'
DaftarFileBaru (Join-Path $env:PUBLIC 'Documents') 'Public Documents'
DaftarFileBaru (Join-Path $env:PUBLIC 'Desktop') 'Public Desktop'

Tulis ''
Tulis '=== LOG/OUTPUT BARU (3 HARI) DI FOLDER FLEXI/RIP ==='
$logDirs = @()
foreach ($d in @('C:\Program Files\SA International','C:\Program Files (x86)\SA International', (Join-Path $env:ProgramData 'SAi'), (Join-Path $env:APPDATA 'SAi'), (Join-Path $env:LOCALAPPDATA 'SAi'))) {
    if (Test-Path -LiteralPath $d) { $logDirs += $d }
}
foreach ($k in $kandidat) {
    if ($k -match '(?i)flexi|sai|production|jobs') { $logDirs += $k }
}
$logDirs = @($logDirs | Select-Object -Unique)
if ($logDirs.Count -eq 0) {
    Tulis '(tidak ada folder SAi/Flexi ditemukan)'
} else {
    $batas = (Get-Date).AddDays(-3)
    $found = 0
    foreach ($d in $logDirs) {
        $recent = @(Get-ChildItem -LiteralPath $d -Recurse -ErrorAction SilentlyContinue | Where-Object { -not $_.PSIsContainer -and $_.LastWriteTime -ge $batas } | Sort-Object LastWriteTime -Descending | Select-Object -First 10)
        foreach ($f in $recent) {
            if ($found -lt 30) {
                Tulis ('    ' + $f.LastWriteTime.ToString('yyyy-MM-dd HH:mm') + ' | ' + $f.Length + ' B | ' + $f.FullName)
                $found++
            }
        }
    }
    if ($found -eq 0) { Tulis '(tidak ada file berubah dalam 3 hari terakhir di folder Flexi/RIP)' }
}

Tulis ''
Tulis '=== SELESAI ==='

$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$dest = Join-Path $scriptDir ('diagnosa-' + $env:COMPUTERNAME + '.txt')
try {
    $script:out | Out-File -FilePath $dest -Encoding UTF8
} catch {
    $dest = Join-Path $env:TEMP ('diagnosa-' + $env:COMPUTERNAME + '.txt')
    $script:out | Out-File -FilePath $dest -Encoding UTF8
}

Write-Host ($script:out -join "`r`n")
Write-Host ''
Write-Host ('HASIL TERSIMPAN: ' + $dest)
Write-Host 'File ini TIDAK berisi token/password. Kirim isinya ke operator ERP.'
