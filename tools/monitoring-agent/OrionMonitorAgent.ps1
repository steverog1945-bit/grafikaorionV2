<#
.SYNOPSIS
  ORION Monitor Agent (ERP) - kompatibel Windows 7 / PowerShell 2.0 / .NET 3.5
.DESCRIPTION
  Pantau spooler Windows (Win32_PrintJob) dan laporkan started/progress/
  completed ke ERP. Tanpa menggunakan ConvertFrom-Json / ConvertTo-Json
  (tidak ada di PS 2.0). Config pakai format key=value sederhana; event
  dikirim sebagai JSON rakit manual.

  Kirim log ke: <Server><AgentPath>/hello | /event | /ping
#>
[CmdletBinding()]
param(
    [string]$ConfigPath = $null
)

$ErrorActionPreference = 'Stop'
if (-not $ConfigPath) { $ConfigPath = Join-Path $env:SystemDrive 'OrionMonitor\agent.config' }

$LogDir = Join-Path $env:ProgramData 'OrionMonitor'
# Satu PC bisa men-drive beberapa mesin (mis. .17: INDOOR + KONICA + ROLAND).
# Tiap agent memakai log sendiri dari config LogName= supaya log tidak saling
# timpa dan deteksi "Hello OK" installer tidak membaca log agent lain.
$script:LogFile = Join-Path $LogDir 'agent.log'

function Write-Log([string]$msg) {
    try {
        if (-not (Test-Path $LogDir)) { New-Item -ItemType Directory -Path $LogDir -Force | Out-Null }
        if ((Test-Path $script:LogFile) -and ((Get-Item $script:LogFile).Length -gt 5MB)) {
            Move-Item $script:LogFile ($script:LogFile + '.1') -Force
        }
        $line = '{0} | {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $msg
        Add-Content -Path $script:LogFile -Value $line -Encoding UTF8
    } catch { }
}

function Read-Config {
    if (-not (Test-Path $ConfigPath)) { throw "Config tidak ditemukan: $ConfigPath" }
    $raw = Get-Content $ConfigPath
    $cfg = @{}
    foreach ($l in $raw) {
        $l = ($l -replace '\s+$','')
        if ($l -eq '' -or $l.StartsWith('#')) { continue }
        $i = $l.IndexOf('=')
        if ($i -lt 1) { continue }
        $key = $l.Substring(0, $i).Trim()
        $val = $l.Substring($i + 1).Trim()
        $cfg[$key] = $val
    }
    foreach ($k in 'Server','Token','Printers') {
        if (-not $cfg.ContainsKey($k)) { throw "Config kurang: $k" }
    }
    $cfg.Server = $cfg.Server.TrimEnd('/')
    if (-not $cfg.ContainsKey('PollSeconds')) { $cfg.PollSeconds = '2' }
    if (-not $cfg.ContainsKey('HeartbeatSeconds')) { $cfg.HeartbeatSeconds = '30' }
    if (-not $cfg.ContainsKey('AgentPath')) { $cfg.AgentPath = '/api/monitoring-cetak/agent' }
    $cfg.AgentPath = $cfg.AgentPath.TrimEnd('/')
    # Printers, dipisah dengan koma atau pipe; spasi di sekitar dipotong
    $printers = @()
    foreach ($p in ($cfg.Printers -split '[,|]')) {
        $t = $p.Trim()
        if ($t) { $printers += $t }
    }
    $cfg.Printers = $printers
    return $cfg
}

function Json-Escape([string]$s) {
    if ($null -eq $s) { return '' }
    return $s.Replace('\','\\').Replace('"','\"').Replace("`r",'').Replace("`n",'')
}

function Truncate-Text([string]$s, [int]$max) {
    if ($null -eq $s) { return '' }
    if ($s.Length -gt $max) { return $s.Substring(0, $max) }
    return $s
}

# Mengembalikan $true hanya bila server menerima (HTTP sukses). Status dan
# body respons dicatat pada kegagalan supaya 401/422/429/503 terbedakan di
# log — sebelumnya semua kegagalan ditelan dan state tetap ditandai sukses,
# sehingga started/completed hilang permanen.
function Post-Json([string]$url, [string]$json) {
    try {
        $req = [System.Net.HttpWebRequest]::Create($url)
        $req.Method = 'POST'
        $req.ContentType = 'application/json'
        $req.Timeout = 10000
        $req.Headers.Add('X-Agent-Token', $script:Cfg.Token)
        $bytes = [System.Text.Encoding]::UTF8.GetBytes($json)
        $req.ContentLength = $bytes.Length
        $s = $req.GetRequestStream()
        $s.Write($bytes, 0, $bytes.Length)
        $s.Close()
        $resp = $req.GetResponse()
        $status = [int]$resp.StatusCode
        $resp.Close()
        return ($status -ge 200 -and $status -lt 300)
    } catch [System.Net.WebException] {
        $detail = $_.Exception.Message
        try {
            $resp2 = $_.Exception.Response
            if ($resp2) {
                $reader = New-Object System.IO.StreamReader($resp2.GetResponseStream())
                $body = $reader.ReadToEnd()
                $reader.Close()
                if ($body) { $detail = $detail + ' body=' + $body }
            }
        } catch { }
        Write-Log "POST gagal $url : $detail"
        return $false
    } catch {
        Write-Log "POST gagal $url : $($_.Exception.Message)"
        return $false
    }
}

# Null = query WMI gagal (jangan disamakan dengan "tidak ada job": itu akan
# menghasilkan completed palsu untuk semua job yang sedang berjalan).
# SUKSES dengan antrean kosong WAJIB mengembalikan array kosong yang utuh
# (return ,$jobs): return $jobs biasa ter-unwrap PowerShell menjadi $null
# saat kosong, dan pemanggil akan salah mengira WMI gagal lalu melewatkan
# deteksi completed selamanya (job terakhir menggantung "printing").
# Satu query per poll dipakai untuk semua printer di config SEKALIGUS
# mendeteksi job di queue lain (Onyx/Flexi kadang mencetak lewat queue
# berbeda); nama job dimulai dengan nama printer ("NamaPrinter, JobId").
function Get-SemuaPrintJob {
    try {
        $all = @(Get-WmiObject -Query 'SELECT * FROM Win32_PrintJob')
        return ,$all
    } catch {
        return $null
    }
}

function Get-PrintJobs($semua, [string]$PrinterName) {
    if ($null -eq $semua) { return $null }
    $jobs = @()
    foreach ($j in $semua) {
        if (([string]$j.Name).StartsWith($PrinterName, [System.StringComparison]::OrdinalIgnoreCase)) { $jobs += $j }
    }
    return ,$jobs
}

function Get-IntProp($obj, [string]$name) {
    try { return [int]$obj.$name } catch { return 0 }
}

try { $script:Cfg = Read-Config } catch {
    Write-Log "FATAL: $($_.Exception.Message)"
    exit 1
}

if ($script:Cfg.ContainsKey('LogName') -and $script:Cfg.LogName) {
    $script:LogFile = Join-Path $LogDir $script:Cfg.LogName
}

Write-Log "Agent mulai (PS2.0/Win7). Config=$ConfigPath Log=$($script:LogFile) Server=$($script:Cfg.Server) Path=$($script:Cfg.AgentPath) Printers=$($script:Cfg.Printers -join ', ')"

# Validasi nama printer di startup: config yang tidak persis sama dengan
# queue Windows membuat agent online tetapi tidak pernah melihat satu pun
# job — tampilkan daftar yang tersedia supaya bisa diperbaiki dari log.
try {
    $tersedia = @(Get-WmiObject -Class Win32_Printer | ForEach-Object { $_.Name })
    foreach ($p in $script:Cfg.Printers) {
        if ($tersedia -notcontains $p) {
            Write-Log "PERINGATAN: printer config '$p' TIDAK ada di Win32_Printer. Tersedia: $($tersedia -join ' | ')"
        }
    }
} catch {
    Write-Log "PERINGATAN: tidak bisa membaca daftar printer WMI: $($_.Exception.Message)"
}

# Verifikasi server & token DENGAN RETRY: kegagalan sesaat saat boot
# (jaringan belum siap, flag server belum dinyalakan) tidak boleh mematikan
# agent permanen sampai reboot berikutnya.
$helloOk = $false
while (-not $helloOk) {
    if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/hello" '{}') {
        $helloOk = $true
        Write-Log 'Hello OK - token tervalidasi server.'
    } else {
        Write-Log 'hello gagal, retry 30d (cek Server/token/flag MONITORING_CETAK_AGENT_ENABLED di server).'
        Start-Sleep -Seconds 30
    }
}

$pollSec = [int]$script:Cfg.PollSeconds
if ($pollSec -lt 1) { $pollSec = 2 }
$heartbeatSec = [int]$script:Cfg.HeartbeatSeconds
if ($heartbeatSec -lt 1) { $heartbeatSec = 30 }

$jobs = @{}
$terakhirHeartbeat = [datetime]::MinValue
$terakhirWmiGagal = [datetime]::MinValue
$asingJobs = @{}
$gagalBeruntun = 0

while ($true) {
    try {
        $sekarang = Get-Date

        # Heartbeat di AWAL iterasi juga: satu POST/WMI yang macet di tengah
        # pemindaian tidak boleh membuat agent terlihat offline >2 menit.
        if (($sekarang - $terakhirHeartbeat).TotalSeconds -ge $heartbeatSec) {
            if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/ping" '{}') { }
            $terakhirHeartbeat = $sekarang
        }

        $semuaJob = Get-SemuaPrintJob
        if ($null -eq $semuaJob -and ($sekarang - $terakhirWmiGagal).TotalSeconds -ge 300) {
            Write-Log 'PERINGATAN: query Win32_PrintJob gagal (WMI/spooler) - job tidak terlihat sampai query pulih.'
            $terakhirWmiGagal = $sekarang
        }

        foreach ($printer in $script:Cfg.Printers) {
            $current = Get-PrintJobs $semuaJob $printer
            if ($null -eq $current) { continue }
            $current = @($current)
            $currentMap = @{}
            foreach ($j in $current) {
                $jobId = $j.JobId
                if (-not $jobId) { $jobId = $j.Name }
                $tsSubmitted = ''
                try { $tsSubmitted = [string]$j.TimeSubmitted } catch { }
                $docName = Truncate-Text ([string]$j.Document) 250
                # Key menyertakan waktu submit + nama dokumen: JobId spooler
                # yang dipakai ulang untuk job berikutnya tidak lagi menelan
                # started job baru secara diam-diam.
                $key = "$printer|$jobId|$tsSubmitted|$docName"
                $currentMap[$key] = $j

                # Nama queue aktual dari WMI ("NamaPrinter, JobId") — yang
                # dikirim ke server, bukan string config apa adanya.
                $actualPrinter = $printer
                try {
                    $lastComma = ([string]$j.Name).LastIndexOf(',')
                    if ($lastComma -gt 0) { $actualPrinter = ([string]$j.Name).Substring(0, $lastComma).Trim() }
                } catch { }

                $pages = Get-IntProp $j 'TotalPages'
                $printed = Get-IntProp $j 'PagesPrinted'
                $sizeBytes = 0
                try { $sizeBytes = [long]$j.Size } catch { }
                $jobIdOut = Truncate-Text (($jobId.ToString() + '-' + ($tsSubmitted -replace '[^0-9]','')) ) 64

                if (-not $jobs.ContainsKey($key)) {
                    $clientId = [guid]::NewGuid().ToString()
                    $docEsc = Json-Escape $docName
                    $printerEsc = Json-Escape $actualPrinter
                    $evt = (
                        '{"event":"started","printer":"' + $printerEsc + '","doc_name":"' + $docEsc + '","job_id":"' + $jobIdOut + '","client_event_id":"' + $clientId + '","pages_total":' + $pages + ',"pages_done":' + $printed + ',"bytes_total":' + $sizeBytes + ',"bytes_done":0,"detail":{"job_id":"' + $jobIdOut + '"}}'
                    )
                    if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/event" $evt) {
                        $jobs[$key] = @{ Doc = $docName; Printer = $actualPrinter; JobIdOut = $jobIdOut; Pages = $pages; PagesDone = $printed; BytesTotal = $sizeBytes; Missed = 0; LastProgress = $sekarang; CompletedId = ''; ErrorSent = $false }
                        Write-Log "started: $actualPrinter [$jobId] $docName ($pages hal)"
                    } else {
                        Write-Log 'POST started gagal - dicoba lagi poll berikutnya'
                    }
                } else {
                    $info = $jobs[$key]
                    $info.Missed = 0
                    # Total halaman/bytes terbaru menang atas nilai beku.
                    if ($pages -gt 0) { $info.Pages = $pages }
                    if ($sizeBytes -gt 0) { $info.BytesTotal = $sizeBytes }

                    # Job error/dihapus operator dilaporkan sebagai error,
                    # bukan completed — completed palsu mengotori histori
                    # ETA dan menyembunyikan kegagalan cetak dari operator.
                    $jobStatus = ''
                    try { $jobStatus = [string]$j.JobStatus } catch { }
                    if (($jobStatus -match 'Error' -or $jobStatus -match 'Deleting') -and -not $info.ErrorSent) {
                        $clientId = [guid]::NewGuid().ToString()
                        $docEsc = Json-Escape ([string]$info.Doc)
                        $printerEsc = Json-Escape ([string]$info.Printer)
                        $statusEsc = Json-Escape $jobStatus
                        $evt = (
                            '{"event":"error","printer":"' + $printerEsc + '","doc_name":"' + $docEsc + '","job_id":"' + $jobIdOut + '","client_event_id":"' + $clientId + '","pages_total":' + [int]$info.Pages + ',"pages_done":' + [int]$info.PagesDone + ',"detail":{"job_id":"' + $jobIdOut + '","status":"' + $statusEsc + '"}}'
                        )
                        if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/event" $evt) {
                            Write-Log "error: $($info.Printer) $($info.Doc) status=$jobStatus"
                            $jobs.Remove($key)
                            continue
                        }
                        $info.ErrorSent = $true
                    }

                    # Progress berkala dari counter spooler (bila driver
                    # melaporkannya). Dibatasi >=10 dtk per job. Job 1 halaman
                    # atau RIP yang PagesPrinted-nya selalu 0 tidak akan
                    # pernah mengunggah progress — untuk itu server memakai
                    # perkiraan ETA, bukan persen palsu.
                    if ($printed -gt [int]$info.PagesDone -and [int]$info.Pages -gt 0 -and ($sekarang - $info.LastProgress).TotalSeconds -ge 10) {
                        $clientId = [guid]::NewGuid().ToString()
                        $docEsc = Json-Escape ([string]$info.Doc)
                        $printerEsc = Json-Escape ([string]$info.Printer)
                        $evt = (
                            '{"event":"progress","printer":"' + $printerEsc + '","doc_name":"' + $docEsc + '","job_id":"' + $jobIdOut + '","client_event_id":"' + $clientId + '","pages_total":' + [int]$info.Pages + ',"pages_done":' + $printed + ',"bytes_total":' + [long]$info.BytesTotal + ',"bytes_done":0,"detail":{"job_id":"' + $jobIdOut + '"}}'
                        )
                        if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/event" $evt) {
                            $info.PagesDone = $printed
                            $info.LastProgress = $sekarang
                        }
                    }
                }
            }

            foreach ($k in @($jobs.Keys)) {
                if (-not $currentMap.ContainsKey($k) -and $k.StartsWith("$printer|")) {
                    $info = $jobs[$k]
                    $info.Missed = [int]$info.Missed + 1
                    # Hilang 1 poll bisa jadi gangguan sesaat — completed
                    # hanya dinyatakan setelah 2 poll berturut-turut hilang.
                    if ([int]$info.Missed -ge 2) {
                        if (-not $info.CompletedId) { $info.CompletedId = [guid]::NewGuid().ToString() }
                        $docEsc = Json-Escape (Truncate-Text ([string]$info.Doc) 250)
                        $printerEsc = Json-Escape ([string]$info.Printer)
                        $donePages = [int]$info.PagesDone
                        if ($donePages -le 0) { $donePages = [int]$info.Pages }
                        $evt = '{"event":"completed","printer":"' + $printerEsc + '","doc_name":"' + $docEsc + '","job_id":"' + ([string]$info.JobIdOut) + '","client_event_id":"' + $info.CompletedId + '","pages_total":' + [int]$info.Pages + ',"pages_done":' + $donePages + ',"bytes_total":' + [long]$info.BytesTotal + '}'
                        if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/event" $evt) {
                            Write-Log "completed: $($info.Printer) $($info.Doc)"
                            $jobs.Remove($k)
                        } else {
                            Write-Log 'POST completed gagal - dicoba lagi poll berikutnya'
                        }
                    }
                }
            }
        }

        # Diagnosa "mesin jalan tapi kartu tidak berubah": catat job di queue
        # LAIN yang tidak cocok printer config — saat MUNCUL dan saat HILANG,
        # lengkap dengan nama queue, dokumen, halaman, status. Onyx/Flexi
        # kadang mencetak lewat queue berbeda; transisi ini (tiap poll)
        # menangkap job yang lebih singkat dari cek berkala 5 menit.
        if ($null -ne $semuaJob) {
            try {
                $kiniAsing = @{}
                foreach ($j in @($semuaJob)) {
                    $cocok = $false
                    foreach ($pr in $script:Cfg.Printers) {
                        if (([string]$j.Name).StartsWith($pr, [System.StringComparison]::OrdinalIgnoreCase)) { $cocok = $true; break }
                    }
                    if ($cocok) { continue }
                    $nmAsing = [string]$j.Name
                    $docAsing = Truncate-Text ([string]$j.Document) 120
                    $kunciAsing = $nmAsing + '|' + $docAsing
                    $kiniAsing[$kunciAsing] = $true
                    $totHalAsing = Get-IntProp $j 'TotalPages'
                    $cetakHalAsing = Get-IntProp $j 'PagesPrinted'
                    $stAsing = ''
                    try { $stAsing = [string]$j.JobStatus } catch { }
                    $ringkasAsing = ([string]$cetakHalAsing + '/' + [string]$totHalAsing)
                    if (-not $asingJobs.ContainsKey($kunciAsing)) {
                        Write-Log ("INFO: job di queue LAIN muncul: Name=" + $nmAsing + " | doc=" + $docAsing + " | " + $ringkasAsing + " hal | status=" + $stAsing)
                        $asingJobs[$kunciAsing] = @{ Mulai = $sekarang; Hal = $ringkasAsing; Status = $stAsing }
                    } else {
                        $asingJobs[$kunciAsing].Hal = $ringkasAsing
                        $asingJobs[$kunciAsing].Status = $stAsing
                    }
                }
                foreach ($ka in @($asingJobs.Keys)) {
                    if (-not $kiniAsing.ContainsKey($ka)) {
                        $infoAsing = $asingJobs[$ka]
                        $lamaAsing = [int]($sekarang - $infoAsing.Mulai).TotalSeconds
                        Write-Log ("INFO: job di queue LAIN selesai/hilang: " + $ka + " | terlihat " + [string]$lamaAsing + " dtk | terakhir " + $infoAsing.Hal + " hal | status=" + $infoAsing.Status)
                        $asingJobs.Remove($ka)
                    }
                }
            } catch { }
        }

        $sekarang = Get-Date
        if (($sekarang - $terakhirHeartbeat).TotalSeconds -ge $heartbeatSec) {
            if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/ping" '{}') { }
            $terakhirHeartbeat = $sekarang
        }

        $gagalBeruntun = 0
        Start-Sleep -Seconds $pollSec
    } catch {
        $gagalBeruntun++
        Write-Log "ERROR ($gagalBeruntun): $($_.Exception.Message)"
        Start-Sleep -Seconds 10
    }
}
