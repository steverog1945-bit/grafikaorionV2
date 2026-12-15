# Monitoring Cetak Mesin Lainnya (CENTURY STAR dst) — Diagnosis & Penyambungan

Tanggal: 15 Desember 2026
Branch kerja: `audit/staging-2026-12-12` (staging terisolasi) → fast-forward ke `grafikaorionV2`
Ruang lingkup: kartu pemakaian per mesin di halaman Monitoring Cetak + kesiapan agent per PC. Tidak ada perubahan bisnis/RBAC; tidak ada pemotongan stok otomatis.

## 1. Diagnosis (data nyata DB lokal V2, 15 Des 2026)

Selama ini **hanya ESPON F7270** yang pernah melapor. Mesin lain terdaftar, tetapi agent-nya tidak pernah terlihat server:

| Mesin monitoring | id | PC | Agent (monitoring_agents) | Terakhir terlihat | Event sepanjang waktu |
| --- | --- | --- | --- | --- | --- |
| EPSON S80670 | 1 | 192.168.1.17 | PC-INDOOR-17 | tidak pernah | 0 |
| FLORA OUTDOOR | 2 | 192.168.1.149 | PC-FLORA-OUTDOOR-149 | tidak pernah | 0 |
| KONICA MINOLTA | 3 | 192.168.1.17 | PC-KONICA-17 | tidak pernah | 0 |
| CENTURY STAR | 4 | 192.168.18.4 | PC-CENTURY-184 | tidak pernah | 0 |
| RHINO DTF | 5 | — | belum ada baris agent | — | 0 |
| ESPON F7270 | 6 | 192.168.1.26 | PC-F7270-26 | 15 Des (hari ini) | 330 (163 completed) |
| LAINNYA | 7 | — | belum ada baris agent | — | 0 |
| ROLAND G540 | 8 | — | belum ada baris agent | — | 0 |

CENTURY STAR tidak bisa dijangkau dari server ERP: port 80/445/5985/3389 ke `192.168.18.4` tidak merespons (beda subnet `192.168.18.x`, sesuai catatan lama di `tools/monitoring-agent/README.md`). Remote-automation dari server karenanya **tidak mungkin**; agent di PC Century harus **dipicu keluar** (outbound HTTP ke ERP) dan dipasang fisik/manual di PC itu. Token lama PC-CENTURY-184 (19 Nov 2026) belum pernah dipakai, jadi dirotasi baru 15 Des 2026 (token plaintext hanya di file temp server di luar repo — lihat §4; jangan ditempel ke chat/repo, hapus file setelah terpasang).

Master konsumsi Century sudah siap di ERP: media `TC110` (TC Textile Import 110cm, 242 m²/roll) dan `TC` (120cm, 271,2 m²/roll), tinta `TINTA DIRECT PRINT CENTURY STAR` 18 ml/m². Begitu event `completed` mengalir, kartu per mesin langsung menghitungnya tanpa perubahan kode lagi.

## 2. Perubahan kode

- `App\Services\PemakaianMesinMonitoringService` (baru): `ringkasanMesin()` menghitung per mesin monitoring — job `completed`, luas dari ukuran di nama berkas (parser `SublimeMonitoringService::luasDariNama`), media roll aktif terikat `id_mesin` ERP (kata LAMINASI/LANYARD/SPIRAL dikecualikan sebagai bahan finishing), tinta dari `pemakaian_tinta` dasar m² milik mesin. `semuaHariIni()` untuk semua mesin aktif; mesin Sublime dikecualikan (sudah ada kartu khusus).
- `MonitoringCetakController::payload()` menambah kunci `pemakaian_mesin` pada halaman dan pada polling JSON 4 detik yang sama.
- `monitoring_cetak/index.blade.php`: seksi baru **"Pemakaian Bahan & Tinta per Mesin Hari Ini"** — satu kartu per mesin (nama, tipe, Job Selesai, Luas Tercetak, Tanpa Ukuran, rincian media roll setara + tinta ml/liter, catatan jujur tiga keadaan). JS `renderPemakaianMesin()` memperbarui per kartu dari payload polling yang sama; teks bahan ditulis via `textContent` (bukan `innerHTML`).
- Hasil tetap **usulan**: tidak ada stok terpotong otomatis; pencatatan pemakaian tetap lewat form yang sudah ada.

## 3. Validasi

| Uji | Hasil |
| --- | --- |
| `tests/Feature/PemakaianMesinMonitoringTest.php` (baru, 4 tes) | PASS - ringkasan CENTURY STAR (3 job, 2 terhitung, 3,5 m², TC110 0,0145 roll, tinta 63 ml/0,063 liter), semuaHariIni memuat Century & mengecualikan Sublime, kartu tampil di halaman, tanda belum ada job |
| Regresi Sublime + MonitoringCetak (27 tes total bersama file baru) | PASS |
| PHPStan (service + controller) | `[OK] No errors` |
| `php artisan view:cache` | Blade terkompilasi tanpa galat |
| `git diff --check` | bersih |

Full suite tidak dijalankan ulang untuk perubahan aditif ini di luar trio file di atas; bila diperlukan jalankan sebelum rilis.

## 4. Pasang agent di PC CENTURY STAR (192.168.18.4) — langkah operator

Token terrotasi tersimpan hanya di file temp server (di luar repo): `C:\Users\User\AppData\Local\Temp\opencode\token-agent-century-20261215.txt` — salin isinya ke PC Century saat instalasi, lalu **hapus file itu**. Bila hilang/bocor, buat token baru kapan saja (token lama otomatis hangus):

```powershell
# di server ERP:
php artisan monitoring-cetak:create-agent 4 --nama=PC-CENTURY-184
```

Di PC CENTURY (PowerShell Administrator):

```powershell
# 1) Nama printer PERSIS (spooler):
Get-WmiObject Win32_Printer | Select-Object Name, DriverName, PortName
# 2) Jaringan ke ERP wajib OK (beda subnet 192.168.18.x -> 192.168.1.26):
Test-NetConnection 192.168.1.26 -Port 80   # harus TcpTestSucceeded: True
# 3) Salin folder tools\monitoring-agent\ dari server ERP (USB/network), lalu:
.\install-agent.ps1 -Server http://192.168.1.26/grafikaorionV2 -Token <token-baru> -Printers '<NAMA PERSIS DARI WMI>'
#    Win7: .\install-agent-win7.ps1 -Token <token-baru> -Printers '<NAMA PERSIS DARI WMI>'
```

Bila CENTURY STAR menerima job lewat **hotfolder RIP** (bukan spooler Windows), pakai `OrionHotfolderAgent.ps1` dengan `HotPath` = folder hotfolder RIP yang sebenarnya (tanyakan operator RIP), `Printers=CENTURY STAR`, token yang sama. Agent spooler tidak akan melihat job hotfolder — jangan tertukar.

Verifikasi selesai pasang:

- Log `%ProgramData%\OrionMonitor\agent.log` menampilkan `Hello OK - token tervalidasi server.` (bukan error token/server; error jaringan = langkah 2 gagal).
- Halaman `/monitoring-cetak`: kartu CENTURY STAR berubah OFFLINE → **SIAGA** dalam <1 menit (heartbeat 30 detik), menjadi **CETAK** saat job masuk spooler/hotfolder.
- Event `started/completed` muncul; kartu "Pemakaian Bahan & Tinta per Mesin Hari Ini" pada CENTURY STAR terisi (TC setara roll + tinta direct print).
- `schtasks /query /tn OrionMonitorAgent /v` menampilkan task terdaftar.

Bila `Test-NetConnection` gagal: itu masalah routing/firewall antar-subnet (naikkan ke administrator jaringan) — tidak bisa diselesaikan dari sisi aplikasi. Server ERP juga harus mengizinkan port 80 dari subnet 192.168.18.x.

## 5. Mesin lain (status & jalur yang sama)

- **FLORA OUTDOOR (id 2, .149)**: menerima job via hotfolder RIP → `OrionHotfolderAgent.ps1`, `HotPath` persis folder RIP. Token agent sudah ada (PC-FLORA-OUTDOOR-149) tetapi belum pernah melapor — rotasi bila perlu dengan `create-agent 2 --nama=PC-FLORA-OUTDOOR-149`.
- **EPSON S80670 (id 1) & KONICA MINOLTA (id 3), keduanya di PC .17**: agent spooler per mesin (satu PC = satu task per token, nama printer persis WMI). Rotasi: `create-agent 1 --nama=PC-INDOOR-17` / `create-agent 3 --nama=PC-KONICA-17`.
- **RHINO DTF (id 5) / ROLAND G540 (id 8) / LAINNYA (id 7)**: belum ada baris agent — buat token saat PC-nya disiapkan: `create-agent 5 --nama=<PC-RHINO>` dst. ROLAND adalah cutting plotter: kartu pemakaiannya akan menampilkan job/luas tanpa tinta (tidak ada `pemakaian_tinta` dasar m²).

Tidak ada merge ke `main`, tidak ada deploy, tidak ada akses ke produksi `C:\xampp\htdocs\grafikaorion`, `.env`, atau `oriondb`. Token agent tidak pernah ditulis ke repo/chat.
