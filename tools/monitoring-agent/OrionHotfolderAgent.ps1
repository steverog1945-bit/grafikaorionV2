<#
.SYNOPSIS
  ORION Monitor Agent (Hotfolder RIP) - Windows 7 / PowerShell 2.0
  Pantau file yang masuk ke hotfolder RIP (Flexi/Onyx/dll.) dan laporkan started/completed ke ERP.

.DESCRIPTION
  Tidak menggunakan ConvertFrom-Json. Config: <InstallDir>\agent.config
    Server=http://192.168.1.26/grafikaorionV2
    Token=<token mesin>
    Printers=FLORA OUTDOOR
    AgentPath=/api/monitoring-cetak/agent
    HotPath=C:\RIP\IN        <-- folder hotfolder RIP (survey ke operator RIP)
    PollSeconds=3
    HeartbeatSeconds=30
    SettleSeconds=15
#>
[CmdletBinding()]
param(
    [string]$ConfigPath = $null
)

$ErrorActionPreference = 'Stop'
if (-not $ConfigPath) { $ConfigPath = Join-Path $env:SystemDrive 'OrionMonitor\agent.config' }

$LogDir = Join-Path $env:ProgramData 'OrionMonitor'
# Satu PC bisa men-drive beberapa mesin; log per agent lewat config LogName=.
$script:LogFile = Join-Path $LogDir 'hotfolder-agent.log'

function Write-Log([string]$msg) {
    try {
        if (-not (Test-Path $LogDir)) { New-Item -ItemType Directory -Path $LogDir -Force | Out-Null }
        if ((Test-Path $script:LogFile) -and ((Get-Item $script:LogFile).Length -gt 5MB)) {
            Move-Item $script:LogFile ($script:LogFile + '.1') -Force
        }
        $line = '{0} | {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $msg
        $line | Out-File -FilePath $script:LogFile -Append -Encoding UTF8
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
    foreach ($k in 'Server','Token','Printers','HotPath') {
        if (-not $cfg.ContainsKey($k)) { throw "Config kurang: $k" }
    }
    $cfg.Server = $cfg.Server.TrimEnd('/')
    if (-not $cfg.ContainsKey('AgentPath')) { $cfg.AgentPath = '/api/monitoring-cetak/agent' }
    if (-not $cfg.ContainsKey('PollSeconds')) { $cfg.PollSeconds = '3' }
    if (-not $cfg.ContainsKey('HeartbeatSeconds')) { $cfg.HeartbeatSeconds = '30' }
    if (-not $cfg.ContainsKey('SettleSeconds')) { $cfg.SettleSeconds = '15' }
    $cfg.AgentPath = $cfg.AgentPath.TrimEnd('/')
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

# Mengembalikan $true hanya bila server menerima. Kegagalan dicatat dengan
# status/body respons supaya 401/422/429/503 terbedakan di log.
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

try { $script:Cfg = Read-Config } catch {
    Write-Log "FATAL: $($_.Exception.Message)"
    exit 1
}

if ($script:Cfg.ContainsKey('LogName') -and $script:Cfg.LogName) {
    $script:LogFile = Join-Path $LogDir $script:Cfg.LogName
}

Write-Log "Agent hotfolder mulai. Config=$ConfigPath Log=$($script:LogFile) Server=$($script:Cfg.Server) Printers=$($script:Cfg.Printers -join ', ') HotPath=$($script:Cfg.HotPath)"

if (-not $script:Cfg.HotPath) {
    Write-Log "FATAL: HotPath kosong di config"
    exit 1
}
$hotPath = $script:Cfg.HotPath
if ($hotPath.StartsWith('"') -and $hotPath.EndsWith('"')) { $hotPath = $hotPath.Trim('"') }
# Hotfolder yang belum dibuat/dimount tidak boleh mematikan agent: tunggu
# dan coba lagi (log berkala), bukan exit permanen.
$hotPathDitulis = $false
while (-not (Test-Path $hotPath)) {
    if (-not $hotPathDitulis) {
        Write-Log "Menunggu HotPath yang belum ada: $hotPath"
        $hotPathDitulis = $true
    }
    Start-Sleep -Seconds 30
}

Write-Log "Hotfolder siap dipantau. HotPath=$hotPath"

# Hello dengan retry tak terbatas ber-backoff: kegagalan sesaat saat boot
# (jaringan/flag server) tidak boleh mematikan agent sampai reboot.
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

$state = @{}          # key = "printer|fullpath" -> @{ size; firstSeen; reported }
$terakhirHeartbeat = [datetime]::MinValue
$pollSec = [int]$script:Cfg.PollSeconds
if ($pollSec -lt 1) { $pollSec = 3 }
$heartbeatSec = [int]$script:Cfg.HeartbeatSeconds
if ($heartbeatSec -lt 1) { $heartbeatSec = 30 }
$settleSec = [int]$script:Cfg.SettleSeconds
if ($settleSec -lt 1) { $settleSec = 15 }

while ($true) {
    try {
        $sekarang = Get-Date

        # Heartbeat di awal iterasi juga (agent tidak terlihat offline hanya
        # karena satu iterasi pemindaian memakan waktu).
        if (($sekarang - $terakhirHeartbeat).TotalSeconds -ge $heartbeatSec) {
            if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/ping" '{}') { }
            $terakhirHeartbeat = $sekarang
        }

        foreach ($printer in $script:Cfg.Printers) {
            # TANPA -File: parameter itu tidak dikenal PowerShell 2.0 dan
            # membuat seluruh loop crash setiap iterasi di Win7.
            $files = Get-ChildItem -Path $hotPath -ErrorAction SilentlyContinue |
                Where-Object { -not $_.PSIsContainer -and $_.Length -gt 0 }

            foreach ($f in $files) {
                $key = "$printer|$($f.FullName)"
                if (-not $state.ContainsKey($key)) {
                    $jobIdOut = Truncate-Text ($f.Name + '-' + $sekarang.ToString('yyyyMMddHHmmss')) 64
                    $state[$key] = @{ size = $f.Length; firstSeen = $sekarang; reported = $false; clientId = [guid]::NewGuid().ToString(); jobIdOut = $jobIdOut; completedId = '' }
                }
                $s = $state[$key]
                if ($f.Length -ne $s.size) {
                    $s.size = $f.Length
                    $s.firstSeen = $sekarang
                }
                $umur = ($sekarang - $s.firstSeen).TotalSeconds
                if (-not $s.reported -and $umur -ge $settleSec) {
                    $doc = Json-Escape (Truncate-Text $f.Name 250)
                    $printerEsc = Json-Escape $printer
                    $evt = "{`"event`":`"started`",`"printer`":`"$printerEsc`",`"doc_name`":`"$doc`",`"job_id`":`"$($s.jobIdOut)`",`"client_event_id`":`"$($s.clientId)`",`"pages_total`":0,`"pages_done`":0,`"bytes_total`":$($f.Length),`"bytes_done`":0,`"detail`":{`"job_id`":`"$($s.jobIdOut)`"}}"
                    if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/event" $evt) {
                        $s.reported = $true
                        Write-Log "started: $printer $($f.Name) ($($f.Length) bytes)"
                    } else {
                        Write-Log 'POST started gagal - dicoba lagi poll berikutnya'
                    }
                }
            }

            # File yang hilang setelah sebelumnya dilaporkan selesai
            foreach ($key in @($state.Keys)) {
                $parts = $key -split '\|', 2
                if ($parts[0] -ne $printer) { continue }
                $path = $parts[1]
                if (-not (Test-Path $path)) {
                    $s = $state[$key]
                    if ($s.reported) {
                        $docName = Split-Path $path -Leaf
                        $escdoc = Json-Escape (Truncate-Text $docName 250)
                        $printerEsc = Json-Escape $printer
                        if (-not $s.completedId) { $s.completedId = [guid]::NewGuid().ToString() }
                        $evt = "{`"event`":`"completed`",`"printer`":`"$printerEsc`",`"doc_name`":`"$escdoc`",`"job_id`":`"$($s.jobIdOut)`",`"client_event_id`":`"$($s.completedId)`",`"pages_total`":0,`"pages_done`":0,`"bytes_total`":$($s.size),`"bytes_done`":$($s.size)}"
                        if (Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/event" $evt) {
                            Write-Log "completed: $printer $docName"
                            $state.Remove($key)
                        } else {
                            Write-Log 'POST completed gagal - dicoba lagi poll berikutnya'
                        }
                    } else {
                        $state.Remove($key)
                    }
                }
            }
        }

        if (($sekarang - $terakhirHeartbeat).TotalSeconds -ge $heartbeatSec) {
            try { Post-Json "$($script:Cfg.Server)$($script:Cfg.AgentPath)/ping" '{}' } catch { }
            $terakhirHeartbeat = $sekarang
        }

        Start-Sleep -Seconds $pollSec
    } catch {
        Write-Log "ERROR: $($_.Exception.Message)"
        Start-Sleep -Seconds 10
    }
}

Write-Log 'Agent berhenti tanpa alasan.'
