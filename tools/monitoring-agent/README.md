# ORION Monitor Agent (ERP) — Paket Instalasi LAN

Tanggal: 19 November 2026
Scope: tools/monitoring-agent/ (repo `percetakan-app`)
Referensi: `docs/reviews/MONITORING_CETAK_ERP.md`

CATATAN PENTING: `Server` = **base URL ERP lengkap**, mis.
`http://192.168.1.26/grafikaorionV2` — bukan hanya IP. Path agent
(`AgentPath`) ditempel di belakang Server.

Instalasi default memakai `C:\OrionMonitor` (TANPA spasi di path). Git-bash /
installer versi lama memakai `Program Files` yang memutus argumen `-File`
pada Task Scheduler SYSTEM; jangan dipakai.

Dua jenis agent disertakan, pilih sesuai cara mesin menerima pekerjaan:

| File | Untuk | Cara kerja |
| --- | --- | --- |
| `OrionMonitorAgent.ps1` | Mesin cetak lewat **Windows spooler** (driver printer dipasang di PC) | `Win32_PrintJob` via WMI, event started/completed + heartbeat |
| `OrionHotfolderAgent.ps1` | Mesin cetak lewat **hotfolder RIP** (Onyx/Flexi/dll; file di-drop ke folder, RIP yang mengolah) | memantau file masuk/hilang di `HotPath`, event started/completed + heartbeat |
| `LIHAT-PRINTER.cmd` | Operator di PC tujuan | satu klik: tampilkan daftar nama printer PERSIS (Get-Printer, fallback Get-WmiObject); tanpa admin/token |
| `DIAGNOSA-MESIN.cmd` | Operator di PC tujuan | satu klik: diagnosa PC lengkap (printer, job, proses RIP, folder hotfolder); tanpa admin/token |
| `PANTAU-CETAK.cmd` | Operator di PC tujuan | satu klik: pantau job spooler tiap detik selama 2 menit saat mencetak (nama queue asli, dokumen, halaman, status) + 15 baris log agent; tanpa admin/token |

## Apa ini

Agent yang dijalankan **di PC yang men-drive printer** (PC produksi / spooler).
Agent memantau spooler Windows, lalu mengirim event ke server ERP via HTTP LAN:

```
PC produksi  ──HTTP LAN──▶  ERP (http://<host-erp>/api/monitoring-cetak/agent/*)
  spooler                      hello / event / ping (token X-Agent-Token)
```

Tidak butuh internet, tidak butuh database prod di PC, tidak mengubah apa pun
di PC selain Scheduled Task + file di `C:\OrionMonitor`.

## Prasyarat server (operator + owner)

1. Server ERP sudah terinstal kode Monitoring Cetak (branch
   `sync/xampp-hybrid-t4a-20261116` / PR #21 + migrasi berhasil).
2. Migrasi dijalankan **sekali** di server ERP: `php artisan migrate --force`
   (additive — tidak menyentuh tabel lama).
3. Mesin sudah didaftarkan: `php artisan monitoring-cetak:seed-machines`;
   **isi** kolom `software` / `pc_ip` / `printer_name` per mesin ERP
   (default seed = `other`).
4. `MONITORING_CETAK_AGENT_ENABLED=true` di env server (termasuk restart web
   server bila PHP-FPM/Apache). Tanpa ini, endpoint agent balas **503** walau
   token benar.

## Langkah per PC produksi (administrator)

Di setiap PC yang men-drive printer, langkah umum:

```powershell
# 1. Buat token untuk mesin yang DIDRIVE PC ini (di server ERP):
php artisan monitoring-cetak:create-agent <monitoring_mesin_id> --nama="PC-PRODUKSI-01"

# 2. Copy folder tools\monitoring-agent\ ke PC itu (USB/network share)

# 3. Di PC itu, PowerShell SEBAGAI ADMINISTRATOR, folder tools\monitoring-agent:
.\install-agent.ps1                                # interaktif: tanya Token + Printers (Server default http://192.168.1.26/grafikaorionV2)
# ATAU non-interaktif:
.\install-agent.ps1 -Server http://<host-erp>/<subpath-erp> -Token <token> -Printers '<NAMA PERSIS WMI>'
```

Installer memvalidasi nama printer persis ada di `Win32_Printer`, menghentikan
instance lama sebelum memasang ulang, memeriksa exit-code `schtasks`, dan hanya
menyatakan sukses setelah log agent memuat `Hello OK`. Agent sendiri me-retry
`hello` tanpa batas (30 dtk) — kegagalan sesaat saat boot (jaringan/flag server)
tidak lagi mematikan agent permanen sampai reboot.

Progress berjalan: agent spooler mengirim event `progress` dari counter halaman
spooler (`PagesPrinted`) bila driver melaporkannya. Job 1 halaman / jalur RIP
yang counternya selalu 0 tidak bisa memberi % dari spooler — untuk itu server
menampilkan **perkiraan ETA** (label "~%") dari histori durasi mesin yang sama,
bukan 0% yang tampak seperti macet.

Verifikasi (PC mana pun di LAN, atau browser): buka
`http://<host-erp>/monitoring-cetak` — mesin harus muncul **SIAGA** dalam
<1 menit setelah task terdaftar; **CETAK** saat job muncul di spooler.

Log agent: `%ProgramData%\OrionMonitor\<LogName di config>` — bundle dari halaman
memakai `agent-<id_mesin>.log` (hotfolder: `hotfolder-agent-<id_mesin>.log`).
Status task: `schtasks /query /tn <TaskName di config> /v` — bundle memakai
`OrionMonitorAgent-<id_mesin>`.
Log kegagalan instalasi (termasuk error merah): `%ProgramData%\OrionMonitor\install-agent.log`.

**Satu PC banyak mesin (mis. .17: INDOOR + KONICA + ROLAND):** bundle dari
halaman sudah otomatis memberi tiap mesin Scheduled Task, file config, dan log
sendiri, jadi memasang mesin kedua tidak mematikan agent mesin pertama. Jangan
pernah memasang dua mesin dengan `-TaskName`/`-ConfigName` default yang sama —
itu saling menimpa (gejala: kartu SIAGA lalu OFFLINE beberapa menit kemudian).

## Contoh: PC 192.168.1.17 (INDOOR + KONICA)

INDOOR = EPSON SureColor S80670 (print share
`EPSON_SureColor_S80670-4_Onyx_RIPCenter_18_EPSON-INDOOR-PC` terlihat di LAN);
KONICA MINOLTA = printer Windows terpasang lokal (tidak perlu dishare). Di PC ini:

```powershell
# Cek nama PERSIS printer Windows (Win7 — via WMI)
Get-WmiObject Win32_Printer | Format-Table Name, DriverName, PortName -AutoSize
# Queue INDOOR yang terlihat di LAN bernama persis:
#   EPSON_SureColor_S80670-4_Onyx_RIPCenter_18_EPSON-INDOOR-PC
# (nama contoh lama "EPSON SC-S80670" TIDAK akan pernah cocok dengan
#  pencocokan prefix agent — selalu salin dari output WMI di atas.)
# Lalu pasang dengan installer (menulis agent.config sendiri):
.\install-agent-win7.ps1 -Token <token mesin INDOOR> -Printers 'EPSON_SureColor_S80670-4_Onyx_RIPCenter_18_EPSON-INDOOR-PC'
```

Catatan jujur jalur INDOOR: queue di atas adalah gerbang **Onyx RIPCenter** —
agent spooler hanya melihat serah-terima job Windows ke RIP (started langsung
disusul completed saat RIP menerima), bukan proses cetak fisik di printer.
Progress fisik jalur ini tidak bisa diturunkan dari `Win32_PrintJob`; yang
tampil di dashboard adalah waktu tunggu/serah-terima + perkiraan ETA server.
Untuk progress fisik RIP, sumbernya harus folder/log output RIP itu sendiri.

Untuk KONICA MINOLTA (driver Windows) di PC yang sama: buat token kedua untuk
mesin KONICA, lalu pasang agent kedua terpisah dengan config + task sendiri
(installer kini mendukungnya langsung):

```powershell
.\install-agent-win7.ps1 -Token <token mesin KONICA> -Printers '<NAMA PERSIS KONICA DARI WMI>' -ConfigName agent.konica.config -TaskName OrionMonitorAgent-KONICA
```

Satu agent tidak bisa memakai dua token; satu token/config per printer adalah
model yang disarankan (event tidak akan pernah tertukar kartu). Mencampur
banyak `Printers` dalam satu config/token diizinkan installer, tetapi server
hanya menerima event printer yang terdaftar untuk mesin pemilik token —
nama printer lain tertolak 422.

## Contoh: PC 192.168.1.149 (FLORA OUTDOOR — hotfolder RIP)

FLORA OUTDOOR menerima pekerjaan lewat **hotfolder**, bukan Windows spooler,
jadi agent spooler tidak akan melihat apa pun. Gunakan installer hotfolder
khususnya (menyalin `OrionHotfolderAgent.ps1` ke `C:\OrionMonitor`, menulis
config sendiri termasuk `HotPath`, dan mendaftarkan task yang menunjuk file
hasil copy — bukan file sumber di USB):

```powershell
.\install-hotfolder-agent.ps1 -Token <token mesin FLORA> -HotPath 'C:\RIP\IN' -Printers 'FLORA OUTDOOR'
# Config yang ditulis installer (agent.hotfolder.config):
#   Server     = http://192.168.1.26/grafikaorionV2
#   Token      = <token mesin FLORA OUTDOOR>
#   Printers   = FLORA OUTDOOR
#   HotPath    = C:\RIP\IN    <-- GANTI dengan hotfolder RIP yang sebenarnya
#   AgentPath  = /api/monitoring-cetak/agent
#   PollSeconds= 3
#   HeartbeatSeconds=30
#   SettleSeconds=15
```

`HotPath` harus PERSIS folder hotfolder RIP di PC itu (tanyakan ke operator
RIP; bukan folder proofing). File yang ditahan RIP saat diproses dikontrol
`SettleSeconds` (default 15 detik — file harus stabil dulu sebelum dilaporkan).

## Windows 7 / PowerShell 2.0

PC produksi (mis. .17 INDOOR/KONICA, .149 FLORA) diketahui memakai **Windows 7**.
Di Win7, cmdlet `Get-Printer`/`Get-PrintJob` tidak ada; agent versi Win7-compatible
mampu membaca `Win32_PrintJob` via WMI (`OrionMonitorAgent.ps1` kompatibel PS 2.0+),
serta `install-agent-win7.ps1` untuk registrasi task via `schtasks.exe`.

Remote-automation (WinRM, RDP, PsExec) dari server **ditolak** di tiap PC
(`5985/5986/3389 closed`), dan workgroup tanpa akun admin berarti tidak ada
jalur instalasi otomatis dari server ini. Instalasi harus dilakukan manual via
USB di setiap PC:

```powershell
# Cek printer via WMI (pengganti Get-Printer di Win7)
Get-WmiObject Win32_Printer | Select-Object Name, DriverName, PortName

# Scheduled Task sudah di-create untuk SYSTEM; folder bebas dari Program Files:
.\install-agent-win7.ps1 -Token <token mesin> -Printers '<NAMA PERSIS WMI>'
```

## Contoh: PC 192.168.18.4 (CENTURY) — BEDA SUBNET

`192.168.18.4` **tidak merespons** ping/port apa pun dari subnet ini
(192.168.1.x/.26). Artinya agent yang terpasang di sana tetap harus mengakses
ERP di `192.168.1.26`; dari sini kita tidak bisa mengetes. Yang bisa dilakukan:

1. Pasang folder ini di PC CENTURY (USB/network) — langkahnya sama seperti PC
   lain.
2. Pastikan PC CENTURY bisa membuka ERP di `192.168.1.26:80` (koneksi jaringan
   antara subnet 192.168.18.x dan 192.168.1.x). Di Win7/PS2.0
   `Test-NetConnection` tidak tersedia — pakai TcpClient:

   ```powershell
   try { (New-Object System.Net.Sockets.TcpClient).Connect('192.168.1.26', 80)
         'TCP 80 OK' } catch { 'GAGAL: ' + $_.Exception.Message }
   ```
3. Jika tidak terjangkau, naikkan ke administrator jaringan — tidak bisa
   diselesaikan dari sisi aplikasi.


## Konfigurasi (`C:\OrionMonitor\agent.config` — key=value, tanpa JSON)

| Key | Default | Keterangan |
| --- | --- | --- |
| Server | `http://<host-erp>/<subpath>` | Base URL ERP lengkap, contoh `http://192.168.1.26/grafikaorionV2` |
| Token | — | Token plaintext dari `create-agent` (hanya tampil sekali di terminal) |
| Printers | — | Nama printer PERSIS WMI (Win7) — `Get-WmiObject Win32_Printer` (boleh >1 dipisah koma atau pipe) |
| AgentPath | `/api/monitoring-cetak/agent` | Satu-satunya path yang didukung paket ini (ERP). Path standalone lama `/api/agent` **tidak** ada di ERP ini — memakainya membuat hello gagal selamanya. |
| PollSeconds | `2` | Jeda poll spooler |
| HeartbeatSeconds | `30` | Jeda `ping` (status online) |
| SettleSeconds | `15` | File harus stabil sebelum dilaporkan (hotfolder RIP) |

File config berisi token; ACL file dibatasi `SYSTEM` + `Administrators`.

## Uninstall per PC

```powershell
.\uninstall-agent.ps1            # hapus task + folder
.\uninstall-agent.ps1 -KeepConfig # hanya hapus file agent, pertahankan config
```
ERP/mesin/database **tidak** disentuh.

## Rehearsal (uji coba sebelum produksi)

Bayangkan target akhir = LAN produksi. Uji coba dilakukan di environment
LOKAL yang terisolasi (127.0.0.1 / DB terisolasi `percetakan_erp_testing`
@ 3307), bukan di `oriondb` produksi:

- `php artisan serve --port=8899` dengan `MONITORING_CETAK_AGENT_ENABLED=true`
- Seed mesin + buat agent token → PC/agent tersambung → event `started`,
  `completed`, `progress` tersimpan → dashboard menampilkan mesin CETAK.
- Bukti: `docs/reviews/assets/monitoring-cetak/agent-rehearsal-live.png`
  (EPSON S80670, 14/20 hal, ETA 13:08) dan
  `rehearsal` log: hello/ping/event terbaca HTTP 200, `agent_last_seen` ter-update.

Keterbatasan yang harus dipahami: rehearsal lolos untuk jalur
REST API + dashboard + PowerShell agent. **End-to-end dengan printer fisik
belum diverifikasi** (tidak ada spooler di mesin dev); status CETAK "live"
baru nyata setelah agent dipasang di PC yang men-drive printer produksi.

## Peta rollback

1. `.\uninstall-agent.ps1` di PC produksi (agent berhenti melapor; tidak ada
   perubahan data ERP).
2. Bila perlu mengehentikan seluruh fitur: set `MONITORING_CETAK_AGENT_ENABLED=false`
   (atau hapus env) → endpoint balas 503, dashboard hanya menampilkan antrean SPK
   tanpa status live.
3. Migrasi TIDAK dikembalikan otomatis (additive); bila benar-benar perlu:
   hapus tabel `monitoring_mesins`, `monitoring_agents`, `monitoring_events`
   (tidak ada FK keluar dari tabel-tabel ini; relasi monitoring ke `mesin`
   adalah satu arah).

## Checklist per PC produksi (operasional)

- [ ] `install-agent.ps1` dijalankan sebagai Administrator di PC itu
- [ ] `agent.log` menunjukkan `Hello OK - token tervalidasi server` (atau
      `started: ...` saat job pertama), BUKAN error token/server
- [ ] Dashboard `/monitoring-cetak` menampilkan mesin sesuai (SIAGA/CETAK)
- [ ] `software` / `pc_ip` / `printer_name` mesin ERP sudah diisi
- [ ] Token sudah disalin aman (tidak ditempel di chat/HRC)
- [ ] Rotasi token bila salah salin: `php artisan monitoring-cetak:create-agent <id> --nama=PC-XX`
      (token lama otomatis digantikan; agent lama berhenti 401)
