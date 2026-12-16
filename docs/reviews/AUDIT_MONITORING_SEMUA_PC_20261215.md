# Audit Monitoring Cetak Semua PC Produksi — Temuan & Perbaikan (15 Des 2026)

Metode: 3 audit paralel (script agent PS, server Monitoring Cetak, review 4 commit
terakhir) + diagnostik jaringan/data nyata DB lokal V2. Semua perbaikan diuji di
staging terisolasi sebelum fast-forward; produksi (`grafikaorion`) tidak disentuh.

## 1. Kondisi nyata yang ditemukan (sebelum perbaikan)

- Hanya ESPON F7270 yang pernah melapor (330 event). FLORA/INDOOR/KONICA/CENTURY:
  baris agent ada sejak 19 Nov tetapi `last_seen_at` null & event 0. RHINO/ROLAND/
  LAINNYA: belum ada baris agent.
- F7270 **sedang mencetak live** saat audit (job 14:06) tetapi dashboard
  menampilkan `progres: 0` — agent hanya mengirim `started`, server menghitung
  % dari `pages_done=0`.
- Jaringan dari server ERP (192.168.1.26): `.17` dan `.149` port 445 terbuka,
  WinRM/RDP/HTTP tertutup dan admin-share SMB tidak bisa dibuka dengan kredensial
  sesi server; `192.168.18.4` (CENTURY, beda subnet) sama sekali tidak terjangkau
  inbound. Route agent via `http://192.168.1.26/grafikaorionV2/api/monitoring-cetak/agent/*`
  terbukti hidup (401 tanpa token), Apache listen 0.0.0.0:80, flag agent enabled.
- Agent F7270 yang berjalan di PC server adalah varian lama (config JSON,
  script 19 Nov) yang berbeda dari repo — perbaikan progress karena itu
  dikerjakan dua sisi: server (berlaku langsung) + script repo (untuk redeploy).

## 2. Temuan kritis & perbaikan

### Server (`MonitoringCetakService`, ETA, controller agent, payload)
- Sesi sebelumnya satu flag per mesin: `completed` job A menutup sesi job B yang
  masih berjalan. Kini sesi dipasangkan **per job_id** (kolom baru + `detail.job_id`
  lama), progress tanpa started membuka sesi, jendela sesi 48 jam. Jembatan
  identitas legacy ditambahkan setelah verifikasi live di V2 membuktikan agent
  lama mengirim `started` dengan `detail.job_id` tetapi `completed` tanpa job_id
  sama sekali — completed seperti itu kini menutup sesi job tertua berdokumen
  sama (FIFO), dan progress legacy menempel ke sesi dokumen yang sama.
- Status `printing` sebelumnya dikunci agent online <2 menit: agent putus =
  job berjalan disembunyikan jadi OFFLINE. Kini sesi terbuka tetap `printing`
  dengan tanda `session_stale`; agent dipilih yang paling baru terlihat
  (preload 1 query, bukan N+1, bukan `first()` arbitrer).
- "0%" vs "belum dilaporkan" dibedakan: counter hanya dari event `progress`
  (atau counter started terisi); selain itu `progres=null` + `progres_perkiraan`
  dari ETA (label "~% (perkiraan ETA)" + "sudah berjalan …"). ETA jalur-progress
  dijangkar ke waktu laporan (tidak bergeser maju tiap poll), dukungan bytes,
  basis global dibatasi akurasi "rendah" dan ditampilkan di UI.
- Routing `printer_name`: event tidak lagi bisa mendarat di mesin lain.
  Nama dinormalisasi dari bentuk WMI "Printer, JobId"; bila terdaftar untuk
  mesin lain → **422**; belum terdaftar → fallback mesin pemilik token.
- Idempotensi: kolom `client_event_id` unique per agent; retry agent tidak
  menggandakan event/luas/tinta. Throttle agent kini **per-agent**
  (ping 120/mnt, event 600/mnt), bukan bucket IP bersama antar-PC.
- `last_seen_at` hanya ditulis bila >20 dtk; payload memuat
  `agent_api_enabled` + banner jelas bila API agent server nonaktif.
- Polling gagal tidak lagi ditelan diam-diam: banner "menampilkan data terakhir
  pukul …" (+ pesan khusus `needs_migration`); kartu yang baru tersedia
  memicu reload sekali.
- URL polling JS kini relatif terhadap base path request. Sebelumnya
  `route()` absolut memakai APP_URL tanpa subpath folder
  (`http://192.168.1.26/monitoring-cetak/status` → 404 terbukti di Apache),
  sehingga polling halaman monitoring dan panel Sublime jersey **tidak
  pernah** bisa update di LAN produksi — halaman membeku di render awal. `machineHTML`: escape sekali (dulu `&amp;` tampil mentah),
  angka di-coerce Number, toast via textContent.
- ETA antrean hanya ditempel ke item Cetak pertama per mesin ERP (dulu ETA mesin
  yang sama tampil sebagai ETA semua item).
- `create-agent` kini menonaktifkan agent aktif lain untuk mesin yang sama
  (rotasi nama baru tidak lagi meninggalkan agent zombie yang dibaca kartu).
- Deteksi "tabel belum migrasi" kini dari kode driver 1146/42S02 + nama tabel,
  bukan substring bebas (error kolom hilang tidak lagi salah klasifikasi).

### Jersey / Sublime / Pemakaian per-mesin (commit saya yang diaudit)
- KRITIS: guard biaya desain bisa dibypass payload parsial (input disabled
  tidak terkirim). Kini guard ditegakkan pada **keadaan final efektif**
  (biaya terkirim atau lama) setiap request menyentuh biaya/status/desainer;
  JS tidak lagi men-disable input (mengirim 0 eksplisit).
- Preview harga kini memakai penjaga yang sama dengan store (+ flag
  `biaya_desain_ditolak`) dan toggle status di form create menyegarkan preview.
- Gate biaya desain memakai `bolehInputBiayaDesain()` (`@bolehDesain` blade +
  server) terpisah dari `@bolehHarga`; normalisasi rupiah sebelum validasi
  (format "1.000.000" diterima konsisten).
- Parser luas: satuan per sisi ("150cm x 900mm" benar), kata penuh
  meter/millimeter, pasangan polos kecil (<40) ditolak (dulu "3 x 2" = 6 m²).
- Token order anti false-match: token numerik/tanggal dibuang, pencocokan
  per token utuh pada nama berkas, nomor order sebagai chuỗi utuh
  ternormalisasi ("star" tidak lagi cocok dengan "start").
- Panel order: field utama TIDAK lagi ditimpa total mesin. Tanpa job cocok,
  angka order = 0, total mesin hanya di `semua` (pembanding), tombol
  "Isi dari Monitoring" nonaktif (server + JS guard), daftar berkas pembentuk
  angka ditampilkan. `Isi` juga mengosongkan panjang/lebar (server
  memprioritaskan dimensi atas luas monitoring).
- Mesin Sublime wajib `aktif`; daftar umum mengecualikan semua mesin berpola
  Sublime/F7270. Tinta berkualifikasi 0 dilewati (dulu qty = ml mentah,
  meleset 1000×); flag `mesin_erp_terikat`/`tinta_tersedia` menggantikan "0 ml"
  yang menyesatkan. Roll Sublime disaring `id_mesin` bila terikat + label
  "setara roll bila semua luas pada bahan ini".
- Jendela produksi memakai siklus `proses` terakhir (reset saat keluar proses).
- Panel Sublime DOM-safe (createElement/textContent; dialog Swal di-escape),
  kartu tidak render-server kini muncul via reload-sekali, query bahan
  dijaga hasTable, wrapper biaya desain 1 kolom + visibilitas awal server.

### Script agent PC (`tools/monitoring-agent`)
- Progress: spooler kini mengirim event `progress` dari `PagesPrinted`
  (throttle ≥10 dtk/job, hanya bila berubah). Jujur dibatasi: job 1 halaman /
  driver RIP yang counternya selalu 0 tetap hanya bisa perkiraan ETA server.
- `Post-Json` mengembalikan bool + mencatat status/body; state job hanya maju
  bila POST sukses (started/completed yang gagal di-retry dengan
  `client_event_id` yang sama, tidak hilang permanen).
- Gangguan WMI dibedakan dari spooler kosong (`$null` → lewati diff);
  completed hanya setelah 2 poll hilang; status Error/Deleting dilaporkan
  sebagai event `error`, bukan completed palsu.
- Key job menyertakan JobId + TimeSubmitted + dokumen (JobId daur-ulang tidak
  lagi menelan job berikutnya); started me-seed `pages_done` dari counter saat
  itu (restart agent di tengah job tidak mulai dari 0); total halaman/bytes
  diperbarui tiap poll; nama queue aktual dikirim; doc_name dipotong 250.
- Hello: retry tanpa batas tiap 30 dtk (dulu `exit 1` sekali = mati sampai
  reboot). Heartbeat juga di awal iterasi loop.
- Installer Win7: `$PSScriptRoot` (crash PS2.0) diganti
  `Split-Path $MyInvocation.MyCommand.Path`; validasi nama printer persis
  WMI (dulu nama contoh README dijamin tidak cocok); `schtasks /end` sebelum
  pasang ulang; exit-code diperiksa; sukses hanya setelah log memuat
  "Hello OK" (30 dtk). Parameter `-ConfigName`/`-TaskName` untuk printer
  kedua di satu PC (.17 INDOOR+KONICA).
- Hotfolder: crash `Get-ChildItem -File` di PS2.0 diperbaiki; HotPath yang
  belum ada ditunggu (bukan exit); **installer hotfolder baru**
  (`install-hotfolder-agent.ps1`) menggantikan prosedur manual $PWD-USB yang
  bentrok config/task dengan spooler.
- Uninstaller: `-KeepConfig` yang dijanjikan README kini benar-benar ada;
  task di-end dulu; folder log dibiarkan dan disebutkan.
- README/config.example diperbaiki: nama queue INDOOR persis dari WMI,
  peringatan spooler=Onyx hanya serah-terima (bukan progress fisik RIP),
  `Test-NetConnection` diganti varian TcpClient untuk Win7, saran path
  `/api/agent` dihapus, lokasi `Program Files` keliru diluruskan.

## 3. Kesiapan semua PC produksi (token + bundle)

Token segar dibuat & terverifikasi hash-nya cocok DB untuk PC-INDOOR-17 (1),
PC-FLORA-OUTDOOR-149 (2), PC-KONICA-17 (3), PC-CENTURY-184 (4, terrotasi),
PC-RHINO-DTF (5, baru), PC-ROLAND-G540 (8, baru). Plaintext token hanya di
file temp server (di luar repo) dan di dalam bundle per-PC di bawah — tidak
pernah dicetak ke chat/log/repo. Hapus bundle/token file setelah agent
terpasang; rotasi kapan saja dengan `monitoring-cetak:create-agent`.

Bundle siap-salin (script + agent.config terisi Server/token + CARA-PASANG.txt):
`C:\Users\User\AppData\Local\Temp\opencode\agent-bundles\<MESIN>\`
(INDOOR-17, FLORA-149 hotfolder, KONICA-17, CENTURY-STAR-184, RHINO-DTF,
ROLAND-G540). Sisa pekerjaan fisik per PC: salin bundle, isi nama printer
persis WMI (atau HotPath RIP untuk FLORA), jalankan installer sebagai
Administrator, verifikasi log "Hello OK" + kartu SIAGA/CETAK di dashboard.
Untuk CENTURY: dari PC itu wajib lolos `TcpClient 192.168.1.26:80`
(beda subnet; gagal = eskalasi admin jaringan, bukan masalah aplikasi).
PC F7270 (server ini sendiri): agent lama diganti script repo current
(config JSON dikonversi ke plain) saat spooler kosong — lihat laporan akhir.

## 4. Validasi

| Uji | Hasil |
| --- | --- |
| `MonitoringSessionTest` (baru, 12 tes) | PASS - sesi per-job, progres counter 50% + ETA berjangkar, tanpa counter → null + perkiraan 20%, stale printing, progress-tanpa-started, routing 422/sufiks, dedup client_event_id, create-agent menonaktifkan lama, agent terbaru terpilih, flag payload, jembatan identitas legacy (completed/progress tanpa job_id) |
| `MonitoringAgentScriptTest` (baru, 8 tes) | PASS - penjaga statis PS2.0/progress/retry/installer |
| `SublimeMonitoringTest` (12 tes) + `PemakaianMesinMonitoringTest` (4) | PASS - parser baru, token anti false-match, field utama tidak ditimpa total mesin, siklus produksi terakhir |
| `JerseyBiayaDesainTest` (10 tes) | PASS - bypass parsial ditolak, preview ikut guard, format jutaan |
| `MonitoringAgentBundleTest` (baru, 7 tes) | PASS - bundle spooler/hotfolder, token cocok DB & berotasi per unduhan, anti-injeksi config, tamu/kasir ditolak, admin bisa unduh |
| Suite Jersey + Monitoring (18 berkas) | PASS - 146 tes / 812 assertion |
| PHPStan file berubah | `[OK] No errors` |
| PowerShell Parser semua .ps1 | OK (6 file) |
| `view:cache` | OK |

## 5. Sisa keterbatasan yang disengaja (bukan diam-diam)

- Progress fisik mesin RIP yang queue Windows-nya hanya gerbang serah-terima
  (INDOOR/Onyx) dan job 1-halaman tidak bisa memberi % dari spooler mana pun;
  yang ditampilkan adalah perkiraan ETA server berlabel jelas.
- Persistensi state agent antar-restart tidak disimpan ke disk: restart di
  tengah job membuat started baru di server (session lama yatim dibatasi
  jendela 48 jam dan ditandai stale, bukan disembunyikan).
- Antrean halaman tetap "hari ini" sesuai nama seksi existing; item lama yang
  belum selesai dari hari sebelumnya tidak masuk daftar (perubahan semantik
  antrean di luar scope audit ini).
- `statusCounts` tetap query terpisah dari queue (beban poll turun dari
  preload agent + cache pemakaian + progress per-grup, bukan nol).

## 6. Pasang agent dari halaman Monitoring Cetak (16 Des 2026)

Setiap kartu mesin kini punya tombol/feld **Pasang agent**. Tombol membuka
modal berisi field Nama Printer (dan HotPath khusus FLORA) lalu tombol
"Unduh bundle (.zip)". Server (`MonitoringAgentBundleService`) membuat zip
berisi script agent terkini, `agent.config` terisi Server + token BARU
(rotasi per unduhan; token lama mesin itu langsung tidak berlaku) + nilai
field operator, dan CARA-PASANG.txt. Endpoint berada di grup route yang sama
dengan halaman (menu SPK) — tamu diarahkan ke login, role tanpa menu SPK
ditolak.

Batasan Windows yang tidak bisa ditawar: browser/server tidak bisa
mengeksekusi instalasi di PC lain (WinRM/RDP antar-PC produksi tertutup dan
Windows sendiri menuntut Administrator di PC tujuan). Jadi alurnya tetap:
unduh dari halaman → bawa ke PC tujuan → extract → jalankan installer
sebagai Administrator (satu perintah, sudah tercetak di CARA-PASANG.txt).
Setelah agent pertama terpasang, sisanya melapor sendiri. Override base URL
agent tersedia lewat `MONITORING_CETAK_AGENT_SERVER_URL` bila hostname LAN
server berbeda dari yang dipakai membuka halaman.

## 7. Uji "bisa langsung dipasang di masing-masing mesin?" (16 Des 2026)

Jawaban: **tidak dari server**; pemasangan tetap 1x fisik per PC. Diuji
ulang, bukan asumsi:

- Status 13:20: hanya ESPON F7270 (mesin 6) online (`last_seen` segar).
  Enam lainnya OFFLINE, token sudah ada, `last_seen_at` NULL.
- Jaringan dari server (SUBLIME-ORION, `192.168.1.26`):
  - `.17` (INDOOR + KONICA) dan `.149` (FLORA): ping OK, 445 + 135 BUKA,
    5985/5986/3389/80 timeout.
  - CENTURY `192.168.18.4`: ping gagal, semua port timeout (beda subnet).
- Jalur eksekusi jarak-jauh diuji dan semuanya gagal: `Test-WSMan` gagal
  (WinRM tak terbuka), `Get-WmiObject -ComputerName .17` -> "RPC server is
  unavailable", `sc \\192.168.1.17 query` -> Access denied (5),
  `dir \\192.168.1.17\C$` -> Access denied. Tidak ada kredensial admin
  domain/workgroup yang sah dari sesi server, dan itu memang bukan sesuatu
  yang boleh ditebak.
- RHINO (`PC-RHINO-DTF`) dan ROLAND (`PC-ROLAND-G540`) belum ada catatan IP;
  dipasang langsung di PC masing-masing seperti lainnya.

Yang sudah bisa diuji dan terbukti hari ini (end-to-end, DB staging + server
lokal `127.0.0.1:8011`, token mesin asli tidak tersentuh):

1. Bundle dari `MonitoringAgentBundleService` diekstrak: berisi script agent,
   installer Win7, uninstaller, README, `agent.config` (Server + token baru +
   printer) dan CARA-PASANG.txt.
2. Installer dijalankan sebagai Administrator di mesin uji:
   `.\install-agent-win7.ps1 -Token ... -Printers 'EPSON SC-F7200 Series Comm Driver'`.
3. Scheduled Task terdaftar, agent mulai, log `Hello OK - token tervalidasi
   server.`, DB staging mencatat `last_seen_at` + `last_ip`, job spooler
   terdeteksi (`started`). Uninstaller menghapus task + folder.
4. Dua bug nyata ketemu dan diperbaiki dalam uji ini:
   - **Installer gagal pada pemasangan PERTAMA**: `schtasks /end /tn $TaskName`
     untuk task yang belum ada mengeluarkan stderr -> NativeCommandError ->
     `$ErrorActionPreference='Stop'` menghentikan installer sebelum
     `schtasks /create`. Akan mengenai semua PC baru (yang belum punya task).
     Kini dibungkus `cmd /c "schtasks /end ... >nul 2>&1"` di keempat script
     (install-agent, install-agent-win7, install-hotfolder-agent,
     uninstall-agent) + tes penjaga.
   - **CARA-PASANG.txt meng-hardcode** `http://192.168.1.26/grafikaorionV2`
     padahal bundle memakai `serverUrl` yang dihitung/di-override; kini memakai
     `serverUrl` yang sama dengan baris `Server=` + tes.

Sisa pekerjaan yang tidak bisa didelegasikan ke server: di tiap PC (INDOOR
`.17`, KONICA `.17`, FLORA `.149`, CENTURY `192.168.18.4`, RHINO, ROLAND)
buka halaman Monitoring Cetak -> **Pasang agent** -> isi Nama Printer persis
dari `Get-WmiObject Win32_Printer` (dan HotPath RIP untuk FLORA) -> unduh zip
-> extract -> jalankan installer sebagai Administrator. Satu mesin yang
selesai akan langsung SIAGA di halaman tanpa langkah server tambahan.

## 8. Pemasangan satu-klik PASANG-AGENT.cmd (16 Des 2026)

Umpan balik operator: mengetik perintah PowerShell ribet dan jendela
PowerShell hilang begitu saja. Bundle kini berisi `PASANG-AGENT.cmd` per
mesin (spooler atau hotfolder, dipilih server sesuai mesin):

- Klik dua kali `PASANG-AGENT.cmd` di folder hasil ekstrak zip. Bila belum
  Administrator, launcher memanggil UAC (`Start-Process ... -Verb RunAs`) dan
  menjalankan ulang dirinya sendiri.
- Launcher memanggil installer dengan `-ConfigFile agent.config`; Server,
  Token, Printers (dan HotPath/SettleSeconds untuk FLORA) dibaca otomatis dari
  bundle — operator tidak mengetik token/printer. Parameter yang dikirim
  eksplisit tetap menang.
- Hasil dicetak dan jendela BERHENTI (`pause`) dengan ringkasan `[OK]` /
  `[GAGAL]`, tidak hilang sendiri. Pesan gagal printer/hotpath menyebut cara
  memperbaiki `agent.config` (Notepad) atau unduh ulang bundle.
- Bila nama printer di `agent.config` keliru, installer tetap menolak dan
  mencantumkan daftar printer yang ada di PC itu — tidak ada pemasangan buta.

Diuji end-to-end (DB staging + server lokal `127.0.0.1:8011`, token mesin
asli tidak tersentuh), tanpa mengetik token/printer:
1. Spooler: ekstrak zip -> `PASANG-AGENT.cmd` -> Scheduled Task terdaftar ->
   log `Hello OK` -> `last_seen_at` + `last_ip` terisi di DB staging ->
   ringkasan `[OK]` + berhenti di `Press any key`.
2. Hotfolder FLORA: sama, `HotPath=C:\RIP\UJI` terbaca dari config ->
   `Hotfolder agent mulai` + `Hello OK`.
3. Bug ketemu saat uji: komentar `#` di `.cmd` bukan komentar batch dan
   mencetak error — diganti `rem` + tes penjaga.

Batas tetap: ini tetap butuh seseorang di PC tujuan untuk klik dua kali + Yes
di UAC. Dorong dari server tanpa sentuhan butuh kanal admin (WinRM/admin
share/GPO) yang saat ini tertutup di `.17`, `.149`, dan CENTURY beda subnet
(lihat §7).

## 9. Mesin FlexiPRINT: CENTURY STAR & RHINO DTF (16 Des 2026)

Kedua mesin ternyata memakai FlexiPRINT yang mencetak langsung dari RIP
sehingga di Windows sering tidak ada printer/antrean bernama mesin seperti
S80670 (Onyx) / KONICA (Job Centro). Penanganan:

- Metadata DB dikoreksi: mesin 4 CENTURY STAR `software=flexi` +
  `pc_ip=192.168.1.151`; mesin 5 RHINO DTF `software=flexi` +
  `pc_ip=192.168.1.150` (sebelumnya masih `other` / `192.168.18.4` / kosong).
- Bundle kini berisi `DIAGNOSA-MESIN.cmd` + `diagnosa-mesin.ps1` (tanpa
  Administrator, tidak membaca token/password/agent.config): Win32_Printer,
  Win32_PrintJob, port TCP/IP, proses & program Flexi/Onyx, service, folder
  kandidat hotfolder/RIP (pencarian 3 tingkat), file dokumen terbaru, output
  ke `diagnosa-<PC>.txt`.
- Mode untuk mesin Flexi: `hotfolderUntuk()` sekarang true bila nama FLORA
  ATAU (`software=flexi` dan operator mengisi HotPath). Halaman menampilkan
  field HotPath + catatan Flexi untuk mesin `software=flexi`: HotPath diisi =
  bundle hotfolder RIP; HotPath kosong = bundle spooler dengan nama antrean
  Windows yang dicantumkan.
- Langkah berikut di lapangan: unduh bundle CENTURY & RHINO, ekstrak, jalankan
  `DIAGNOSA-MESIN.cmd` di .151 dan .150, kirim `diagnosa-<PC>.txt`; hasilnya
  menentukan mode final (nama printer/antrean Flexi di Windows atau HotPath
  folder RIP).

## 10. SIAGA lalu OFFLINE + error merah saat pasang (16 Des 2026)

Laporan operator: S80670 dan KONICA sempat SIAGA, saat mesin mencetak kartu
tidak berubah, lalu beberapa menit kemudian OFFLINE; jendela cmd sempat
menampilkan error merah.

**Akar masalah yang terbukti:** PC `.17` men-drive TIGA mesin (INDOOR/KONICA/
ROLAND), tetapi semua bundle memakai nama default yang sama:
`TaskName=OrionMonitorAgent`, `ConfigName=agent.config`, `LogName=agent.log`.
Pemasangan mesin kedua menjalankan `schtasks /end OrionMonitorAgent` dan
menimpa config mesin pertama — agent pertama mati, kartu OFFLINE sekitar 2
menit kemudian (ambang online server). Jejak DB saat kejadian: last_seen
ROLAND 14:32, INDOOR 14:33, KONICA 14:37 — tiap agent hidup hanya sampai
pemasangan berikutnya, bukan tiga agent bersamaan.

**Perbaikan:**
- Setiap bundle kini memakai identitas unik per mesin: task
  `OrionMonitorAgent-<id>` (hotfolder `OrionHotfolderAgent-<id>`), config
  `agent-<id>.config`, log `%ProgramData%\OrionMonitor\agent-<id>.log`
  (hotfolder `hotfolder-agent-<id>.log`). Launcher meneruskan ketiganya ke
  installer; config menyimpan `LogName=` sehingga agent memakai log sendiri.
- Installer hanya menghentikan task miliknya sendiri. Task versi lama ber-nama
  default dihapus HANYA bila config lama menunjuk daftar printer yang sama
  (berarti mesin yang sama); task mesin lain di PC itu dipertahankan.
- Transkrip seluruh proses instalasi disimpan ke
  `%ProgramData%\OrionMonitor\install-agent.log`, termasuk pesan error merah;
  launcher menunjuk file itu saat `[GAGAL]`.
- Agent spooler mencatat sekali per 5 menit bila ada job berjalan di queue
  yang TIDAK cocok dengan `Printers=` (mis. RIP mencetak lewat queue lain):
  `INFO: job berjalan di queue LAIN ...` — supaya "mesin jalan, kartu diam"
  bisa didiagnosis dari log tanpa menebak.
- README dan CARA-PASANG menjelaskan aturan satu PC banyak mesin.

**Uji nyata di PC server (DB staging + server lokal, task/config/log di folder
uji, token mesin asli tidak disentuh):**
1. Dua bundle mesin uji (printer berbeda) dipasang berurutan lewat
   `PASANG-AGENT.cmd` + `-InstallDir` uji. Keduanya `[OK]`, task
   `OrionMonitorAgent-47` dan `-48` `Running` BERSAMAAN, `last_seen_at` kedua
   agent terus diperbarui, dan log terpisah `agent-47.log`/`agent-48.log`
   berisi `Hello OK`. Task asli F7270 (`OrionMonitorAgent`) tidak tersentuh.
2. Uji pembersihan task lama: task `OrionMonitorAgent-Hotfolder` dengan
   printer berbeda DIPERTAHANKAN saat memasang mesin lain; task dengan printer
   yang sama dihapus setelah pemasangan mesin itu. Tidak ada mesin lain yang
   ikut mati.
3. Uji kegagalan: printer salah → error merah tercatat di
   `install-agent.log`, launcher menampilkan `[GAGAL] Kode 1` + lokasi log,
   task mesin lain tetap `Running`.
4. Semua data/task/folder uji dibersihkan setelah pengujian.

**Tindakan di lapangan:** unduh ulang bundle untuk S80670, KONICA, dan ROLAND
dari halaman, lalu pasang satu per satu di `.17` (unduh → pasang → verifikasi
SIAGA, lanjut mesin berikut). Jangan menyimpan unduhan lama: setiap unduhan
merotasi token mesin tersebut, jadi agent lama untuk mesin itu langsung mati.
Bila kartu tetap tidak berubah saat mencetak, kirim
`%ProgramData%\OrionMonitor\agent-<id>.log` (baris `queue LAIN`) atau jalankan
`DIAGNOSA-MESIN.cmd` saat job sedang mencetak.

## 11. "Get-WmiObject is not recognized" (16 Des 2026)

Operator menempelkan `Get-WmiObject` di **Command Prompt** (cmd) sehingga
muncul "is not recognized". Itu normal: `Get-WmiObject` adalah cmdlet
PowerShell, bukan perintah cmd; di PowerShell 7 (`pwsh`) cmdlet itu juga sudah
dihapus (penggantinya `Get-CimInstance`).

Penanganan:
- Bundle kini membawa `LIHAT-PRINTER.cmd` (satu klik, tanpa admin/token):
  menampilkan kolom Name/Driver/Port, memakai `Get-Printer` (Windows 8+),
  fallback `Get-WmiObject` (Windows 7), memanggil `powershell.exe` lewat path
  absolut supaya tidak bergantung PATH, lalu berhenti dengan `pause`.
- Installer tidak lagi hanya memakai `Get-WmiObject`: helper
  `Get-DaftarPrinter` mencoba `Get-Printer` lebih dulu, lalu `Get-WmiObject`.
  Pesan gagal printer menyebut `LIHAT-PRINTER.cmd` dan menjelaskan bahwa
  `Get-WmiObject` bukan perintah cmd. Ini juga membuat installer tetap jalan
  bila dijalankan manual dari PowerShell 7.
- Modal "Pasang agent" menambahkan petunjuk: nama printer bisa dilihat dengan
  `LIHAT-PRINTER.cmd`; jangan mengetik `Get-WmiObject` di Command Prompt.
- Alternatif mengetik: Windows PowerShell `Get-Printer | Select-Object Name`
  (atau `Get-WmiObject Win32_Printer | Select-Object Name`), PowerShell 7
  `Get-CimInstance Win32_Printer | Select-Object Name`, cmd
  `wmic printer get name`.

Diuji nyata di PC server: `LIHAT-PRINTER.cmd` menampilkan daftar printer
lengkap (termasuk `SC-F7200 Series Comm Driver (Network)` dan
`EPSON SC-F7200 Series Comm Driver`) dan berhenti di `pause`. Parser kedua
installer 0 error; 34 tes / 265 assertion PASS.

## 12. Nama printer persis dari PC .17 (16 Des 2026)

Operator mengirim tangkapan `LIHAT-PRINTER.cmd` dari PC `.17`. Nama persis
yang dipakai bundle:

| Mesin (id) | Printer Windows |
| --- | --- |
| EPSON S80670 (1) | `EPSON SureColor S80670-4 Onyx RIPCenter 18` |
| KONICA MINOLTA (3) | `KONICA MINOLTA C7000/C6000PS` |
| ROLAND G540 (8) | `Roland GR-540` |

Ketiganya kini tersimpan di kolom `printer_name` mesin tersebut dan dipakai
untuk **mengisi otomatis** field printer di modal "Pasang agent"
(`data-printer` pada kartu, render awal maupun polling), jadi operator cukup
memeriksa lalu mengunduh — tidak mengetik ulang dan tidak salah ketik.

Catatan: pada daftar yang sama juga muncul `SC-F7200 Series Comm Driver
(Network)` — satu PC memang men-drive beberapa printer sekaligus. Karena itu
identitas task/config/log per mesin pada §10 wajib dipakai, supaya pemasangan
mesin berikutnya tidak mematikan agent mesin sebelumnya.

Tes: 47 tes / 313 assertion PASS (termasuk assert `data-printer` pada HTML
kartu), `view:cache` OK.

## 13. Error merah "FullyQualifiedErrorId ..." saat pasang agent (16 Des 2026)

Operator melaporkan jendela pemasangan menampilkan blok error merah
PowerShell (`FullyQualifiedErrorId`, `CategoryInfo`, `At line`, dst).

Penyebab yang ditemukan di kode: ketiga installer memakai
`Get-Content $logPath -Tail 30` saat menunggu baris `Hello OK`. Parameter
`-Tail` baru ada di **PowerShell 3.0+**; PC Windows 7 (default PowerShell
2.0) menolaknya dengan error `NamedParameterNotFound`. Karena
`$ErrorActionPreference = 'Stop'`, installer berhenti tepat setelah task
dibuat dan mencetak blok merah besar; launcher lalu melaporkan `[GAGAL]`
padahal Scheduled Task sudah terdaftar. Semua `throw` yang tidak tertangkap
juga menampilkan blok merah yang sama membingungkan.

Perbaikan:
- `-Tail 30` diganti `@(Get-Content ... ) | Select-Object -Last 30` (tersedia
  di PowerShell 2.0) pada ketiga installer.
- Setiap installer memasang `trap` tingkat skrip: error apa pun ditampilkan
  sebagai **satu baris** `[ERROR] <pesan>` + lokasi
  `%ProgramData%\OrionMonitor\install-agent.log`, lalu `exit 1` (launcher
  menampilkan `[GAGAL] Kode 1`). Blok merah CategoryInfo/FullyQualifiedErrorId
  tidak lagi muncul; detail tetap masuk transkrip.
- `Start-Transcript` mencoba `-Force`, fallback tanpa `-Force` bila versi
  PowerShell lama menolak parameter itu.

Diuji nyata di PC server (DB staging + server lokal, data/task uji dibersihkan):
1. Jalur sukses lewat `PASANG-AGENT.cmd`: `[OK]`, task `OrionMonitorAgent-47`
   `Running`, `last_seen_at` agent diperbarui di DB, log agent berisi
   `Hello OK`; output tanpa `FullyQualifiedErrorId`/`CategoryInfo`.
2. Jalur gagal (nama printer salah): hanya satu baris `[ERROR] Printer
   'PRINTER_TIDAK_ADA_UJI' TIDAK ada persis ...`, tanpa blok merah, launcher
   `[GAGAL] Kode 1`, baris `[ERROR]` juga tersimpan di
   `install-agent.log`; task asli F7270 tetap `Running`.
3. Parser ketiga installer 0 error; 35 tes / 289 assertion PASS.

## 14. SIAGA tetapi saat mencetak tidak ada progress (16 Des 2026)

Laporan operator: kartu mesin sudah SIAGA, tetapi saat ada proses cetak
tidak ada progress yang tampil.

**Kemungkinan penyebab (perlu bukti dari PC):**
- Untuk Onyx (S80670), antrean Windows `EPSON SureColor S80670-4 Onyx
  RIPCenter 18` bisa hanya gerbang serah-terima: job ada di spooler sangat
  singkat (atau RIP mengirim langsung ke printer) sehingga tidak terlihat
  oleh poll 2 detik; sisa proses cetak berjalan di dalam Onyx tanpa jejak
  `Win32_PrintJob`. Ini batas yang sudah dicatat di §5.
- Atau job berjalan di antrean Windows dengan nama yang TIDAK cocok
  `Printers=` di agent.config (mis. queue lain milik RIP).

Sebelum menebak lebih jauh, agent dan bundle diperkuat supaya buktinya
terekam otomatis:

- **Satu query `Win32_PrintJob` per poll** (`Get-SemuaPrintJob` →
  `Get-PrintJobs`), dipakai semua printer di config sekaligus deteksi job
  queue lain. Pencocokan nama memakai `StartsWith(..., OrdinalIgnoreCase)`
  (persis, tidak terpengaruh karakter wildcard `-like`).
- **Log transisi job queue LAIN** (bukan lagi snapshot tiap 5 menit): saat
  job muncul dan saat hilang, agent mencatat `Name=... | doc=... | x/y hal |
  status=...`, durasi terlihat, dan halaman terakhir. Job singkat ikut
  tertangkap selama ada di poll.
- **Peringatan WMI** dicatat (maks sekali per 5 menit) bila query
  `Win32_PrintJob` gagal, supaya agent yang "diam" bisa dibedakan dari
  antrean kosong.
- **PollSeconds spooler 1 detik** (dulu 2) di bundle dan installer.
- **Alat baru `PANTAU-CETAK.cmd` + `pantau-cetak.ps1`** di bundle (tanpa
  admin/token): sampling `Win32_PrintJob` tiap detik selama 2 menit, mencatat
  `MUNCUL / PROGRES / STATUS / HILANG` lengkap (nama queue, dokumen,
  halaman, status, ukuran), mendaftar printer Windows, menyalin 15 baris
  terakhir log agent, dan menulis `pantau-cetak-<COMPUTERNAME>.txt`. Bila
  tidak ada job spooler sama sekali, file menyatakan hal itu apa adanya
  beserta artinya (RIP mengirim langsung / handoff <1 detik).
- CARA-PASANG dan README menjelaskan kapan menjalankan `PANTAU-CETAK.cmd`.

Diuji: parser 8 script PowerShell 0 error; `pantau-cetak.ps1` dijalankan
nyata di PC server (`-Detik 5`) → daftar printer, log agent, ringkasan, dan
file hasil terbentuk; fungsi `Get-SemuaPrintJob`/`Get-PrintJobs` diuji
terhadap job palsu (nama persis cocok, prefix salah tidak cocok, `$null` saat
WMI gagal tetap dibedakan dari array kosong); 37 tes / 324 assertion PASS.

Langkah operator di PC yang belum menampilkan progress: unduh bundle baru
(berisi PANTAU-CETAK + agent baru), pasang ulang, klik `PANTAU-CETAK.cmd`,
SEGERA cetak 1 file, tunggu 2 menit, kirim `pantau-cetak-<PC>.txt`.
