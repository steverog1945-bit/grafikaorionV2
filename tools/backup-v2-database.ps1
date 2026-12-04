<#
.SYNOPSIS
  Backup database V2 ke file .sql (mysqldump). Dijalankan OLEH USER di mesin
  sendiri. Tidak membaca .env, tidak menyentuh produksi otomatis.

.NOTES
  - Isi variabel DB_* sendiri (jangan tempel kredensial ke chat/git).
  - Secara bawaan ditolak bila nama DB = 'oriondb' (produksi) kecuali
    -IzinkanOriondb dan Anda sengaja melakukan backup sendiri.
  - Read-only: mysqldump + --single-transaction, tidak mengubah DB.
  - Backup production yang Anda jalankan sendiri bukan akses agen ini.

.EXAMPLE
  $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3306'
  $env:DB_DATABASE='nama_db_v2'; $env:DB_USERNAME='root'; $env:DB_PASSWORD=''
  .\tools\backup-v2-database.ps1
#>
param(
    [string]$OutDir = (Join-Path $PSScriptRoot '..\backups'),
    [switch]$IzinkanOriondb
)

$ErrorActionPreference = 'Stop'

$host_ = $env:DB_HOST; if (-not $host_) { $host_ = '127.0.0.1' }
$port  = $env:DB_PORT; if (-not $port)  { $port  = '3306' }
$db    = $env:DB_DATABASE
$user  = $env:DB_USERNAME
$pass  = $env:DB_PASSWORD

if (-not $db)   { throw 'Set $env:DB_DATABASE.' }
if (-not $user) { throw 'Set $env:DB_USERNAME.' }

if ($db -eq 'oriondb' -and -not $IzinkanOriondb) {
    throw "DB 'oriondb' (produksi) ditolak. Backup production hanya Anda jalankan sendiri dengan -IzinkanOriondb."
}

$dump = (Get-Command mysqldump -ErrorAction SilentlyContinue).Source
if (-not $dump -and (Test-Path 'C:\xampp\mysql\bin\mysqldump.exe')) { $dump = 'C:\xampp\mysql\bin\mysqldump.exe' }
if (-not $dump) { throw 'mysqldump tidak ditemukan.' }

New-Item -ItemType Directory -Force $OutDir | Out-Null
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$out = Join-Path $OutDir ("{0}-{1}-{2}.sql" -f $db, $stamp, 'backup')

$args = @(
    '-h', $host_, '-P', $port, '-u', $user,
    '--no-tablespaces', '--single-transaction', '--routines', '--triggers',
    $db
)

# Password via env MYSQL_PWD agar tidak muncul di command line/log.
$prevPwd = $env:MYSQL_PWD
$env:MYSQL_PWD = $pass
try {
    & $dump @args | Out-File -FilePath $out -Encoding utf8
} finally {
    $env:MYSQL_PWD = $prevPwd
}

if (-not (Test-Path $out)) { throw 'Backup gagal.' }
Write-Host "Backup tersimpan: $out  ($((Get-Item $out).Length) bytes)"
