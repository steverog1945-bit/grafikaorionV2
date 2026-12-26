# Panduan Deploy ORION GRAFIKA ke Hostinger

Panduan ringkas khusus Hostinger untuk aplikasi ERP ini (Laravel 12, PHP ^8.2, MySQL/MariaDB, Vite 7).
Panduan teknis lengkah-langkahnya (perintah SSH, Apache, MariaDB, certbot, backup) ada di
`docs/PANDUAN_DEPLOY_VPS.md` — file ini berisi keputusan Hostinger, ringkasan urutan, dan checklist
pasca-deploy hasil audit 25 Desember 2026 (`docs/audit/report.md`).

Contoh nilai di seluruh panduan (ganti dengan milik Anda):

| Contoh | Artinya |
|---|---|
| `namadomain.com` | Domain yang sudah Anda punya di Hostinger |
| `erp.namadomain.com` | Subdomain untuk aplikasi |
| `203.0.113.10` | Alamat IP VPS |
| `/var/www/orion` | Folder aplikasi di VPS |
| `oriondb_vps` | Nama database di VPS |

---

## 1. Pilih produk Hostinger yang tepat

| Produk | Bisa menjalankan ERP ini? | Catatan |
|---|---|---|
| **VPS (KVM 1/KVM 2, Ubuntu 24.04)** | **YA — direkomendasikan** | Akses root SSH; Apache + PHP-FPM + MariaDB + cron penuh; ikuti `docs/PANDUAN_DEPLOY_VPS.md`. |
| **Web hosting / shared hosting (LiteSpeed)** | **TIDAK disarankan** | Lihat batasan di bagian 2. Hanya layak bila Anda tidak punya pilihan lain dan trafik sangat kecil. |
| **Cloud hosting panel** | Sebagian | Bisa, tapi semua langkah di panduan VPS harus diterjemahkan ke panel; di luar cakupan file ini. |

Alasan memilih VPS:

1. ERP ini membutuhkan **cron scheduler Laravel** tiap menit (`php artisan schedule:run`) untuk backup
   terjadwal, retensi monitoring, audit integritas, dan pembersihan data (`routes/console.php:15-33`).
   Shared hosting Hostinger membatasi cron minimal tiap 5–15 menit dan jumlah tugas cron.
2. **`mysqldump`** untuk fitur Backup & Recovery harus bisa dieksekusi oleh PHP — di shared hosting
   biner ini sering diblokir, sehingga fitur backup di aplikasi menjadi tidak berfungsi.
3. **PHP-FPM + mod_rewrite Apache penuh** — aturan keamanan berkas di `.htaccess` (blokir `.env`,
   `storage/`, `backups/`, skrip PHP di luar `public/`) dan `public/.htaccess` (CSP berkas unggahan,
   folder privat lewat login) langsung berlaku di Apache VPS.

---

## 2. Kalau terpaksa shared hosting (LiteSpeed) — batasan yang harus diterima

- LiteSpeed membaca `.htaccess`, jadi aturan blokir berkas di root proyek dan `public/.htaccess`
  umumnya tetap bekerja. **Namun** verifikasi manual wajib (bagian 9, checklist B2–B4).
- Docroot Hostinger adalah `public_html`. Dua opsi:
  - **Opsi A (disarankan bila panel mengizinkan):** unggah seluruh proyek ke folder SEJAJAR
    `public_html` (mis. `~/orion`), lalu buat `public_html` sebagai tautan/salinan isi `public/`.
  - **Opsi B:** unggah isi proyek ke `public_html` dan biarkan front controller `index.php` di root
    proyek yang dilayani (root `.htaccess` memblokir semua berkas internal). Uji aturan blokirnya
    sebelum go-live.
- PHP minimal **8.2**, ekstensi wajib: `pdo_mysql`, `mbstring`, `zip`, `gd`, `openssl`, `bcmath` (opsional), `fileinfo`.
- `QUEUE_CONNECTION=sync` — jangan pakai Redis/beanstalkd di shared hosting.
- Fitur yang TIDAK akan berfungsi penuh: **Backup & Recovery** (butuh `mysqldump`), **scheduler
  menit-per-menit**, **Monitoring Cetak agent** (butuh endpoint API publik persisten), **API publik
  token** (sebaiknya tetap OFF).

---

## 3. Ringkasan urutan kerja (VPS)

Urutan lengkap ada di `docs/PANDUAN_DEPLOY_VPS.md` (bagian 4–14). Ringkasnya:

1. **Persiapan di komputer kantor**: `php artisan down`, ekspor DB (`mysqldump --single-transaction`),
   kompres `storage/app/public`, catat `APP_KEY` (WAJIB sama di VPS).
2. **DNS di hPanel**: Domains → `namadomain.com` → DNS records → tambah A record
   `erp` → `203.0.113.10`. Lakukan paling awal (propagasi 5–30 menit).
3. **Provision VPS**: template Ubuntu 24.04 polos, lalu set **snapshot awal** di hPanel
   (VPS → Snapshots) SEBELUM aplikasi dipasang — ini titik rollback tercepat.
4. **Server**: `apt update && apt upgrade`, buat pengguna kerja + SSH key, firewall UFW
   (izinkan 22, 80, 443), pasang Apache, PHP 8.2+ dan ekstensi, MariaDB, Composer, Node 22.
5. **Database**: `mysql_secure_installation`, buat database + user khusus (jangan root),
   impor dump dari kantor.
6. **Kode**: `git clone` repo rilis ke `/var/www/orion` (branch yang disetujui owner),
   `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`,
   salin `.env` dari kantor, `php artisan storage:link`, `php artisan migrate --force`
   (hanya bila DB belum terbaru), `php artisan config:cache && php artisan route:cache`.
7. **Docroot**: VirtualHost Apache menunjuk ke `/var/www/orion/public`
   (panduan VPS bagian 9). Jangan pernah mengekspos folder proyek tanpa `.htaccess` root.
8. **HTTPS**: `certbot --apache -d erp.namadomain.com` (Let's Encrypt gratis, auto-renew).
9. **Cron** (satu baris saja, scheduler Laravel yang mengatur sisanya):

   ```cron
   * * * * * cd /var/www/orion && php artisan schedule:run >> /dev/null 2>&1
   ```

10. **hPanel**: pastikan snapshot otomatis/mingguan VPS menyala; verifikasi backup aplikasi
    (`backup:run daily`) menghasilkan berkas terenkripsi di luar VPS (panduan VPS bagian 12).
11. **Pengaturan di dalam aplikasi**: Pengaturan Aplikasi (identitas, logo), Hak Akses per role,
    ganti semua sandi akun setelah pindah.
12. **Checklist pasca-deploy** (bagian 9 di bawah) — kerjakan SEMUA sebelum dinyatakan siap.

---

## 4. Berkas `.env` produksi (isi, tanpa rahasia)

Nilai wajib/aman hasil audit (`docs/audit/report.md`). Jangan salin rahasia asli ke file ini —
isi saat deploy dari penyimpanan sandi Anda:

```dotenv
APP_ENV=production
APP_DEBUG=false              # WAJIB false (APP_DEBUG=true membocorkan stack trace & konfigurasi)
APP_URL=https://erp.namadomain.com
APP_KEY=base64:...           # DISALIN dari komputer kantor — jangan generate ulang

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=oriondb_vps     # DB khusus VPS, user khusus non-root
DB_USERNAME=orion
DB_PASSWORD=...             # dari password manager
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true       # default Laravel
QUEUE_CONNECTION=sync        # tanpa supervisor di VPS kecil

# Gate API publik — DEFAULT OFF, nyalakan hanya dengan GO operator+owner:
ORION_PUBLIC_API_ENABLED=false
ORION_API_CHECKOUT_ENABLED=false

# Monitoring Cetak agent (PC produksi) — DEFAULT OFF (fail-closed 503):
MONITORING_CETAK_AGENT_ENABLED=false
MONITORING_CETAK_RETENSI_HARI=90

# Landing page builder: sesuaikan bila homepage publik dipakai:
LANDING_PAGE_BUILDER_ENABLED=false

# Backup terenkripsi (wajib untuk backup:run terjadwal):
BACKUP_ENCRYPTION_KEY=...   # simpan juga di password manager — tanpa ini restore tidak bisa
# Opsional bila mysqldump tidak ada di PATH user PHP/cron:
# MYSQLDUMP_PATH=/usr/bin/mysqldump

MAIL_MAILER=log             # ganti ke smtp milik Anda bila email nyata dibutuhkan
```

Catatan penting:

- `APP_KEY` berbeda = sesi login lama hangus dan data terenkripsi tidak terbaca. Selalu salin.
- `BACKUP_ENCRYPTION_KEY` hilang = **backup tidak bisa direstore**. Simpan di dua tempat.
- `ORION_PUBLIC_API_ENABLED=true` membuka `/api/*` (konsumen, produk, transaksi, laporan) lewat token —
  pastikan hanya diaktifkan setelah keputusan GO, dan token dibuat dari akun dengan hak minimal.

---

## 5. Hak akses folder (permission)

```bash
cd /var/www/orion
chown -R $USER:www-data .
chmod -R ug+rX .                      # baca untuk semua, eksekusi folder saja
chmod -R ug+w storage bootstrap/cache # web server perlu menulis log/cache
# folder unggahan publik:
chmod -R ug+w storage/app/public
php artisan storage:link
```

Verifikasi: `storage/logs` bisa ditulis (buka halaman apa pun lalu cek `storage/logs/laravel.log`),
dan berkas unggahan tampil lewat `https://erp.namadomain.com/storage/...`.

---

## 6. Build frontend (Vite)

```bash
npm ci
npm run build       # hasil di public/build
```

Build Vite **bukan** bukti siap produksi (`AGENTS.md`) — setelah build, tetap jalankan
checklist pasca-deploy. Jika mengubah CSS/JS lagi, ulangi `npm run build` lalu refresh halaman
dengan cache dibersihkan.

---

## 7. Cron & fitur yang bergantung scheduler

Satu cron `schedule:run` menit-per-menit menjalankan SEMUA tugas ini (`routes/console.php`):

| Tugas | Jadwal | Kegunaan |
|---|---|---|
| `backup:run daily` + `backup:verify daily` | 01:00 / 01:45 | Backup DB terenkripsi + verifikasi integritas |
| `backup:run weekly` / `monthly` | Senin 01:30 / tgl 1 02:00 | Lapisan cadangan |
| `nota:audit-ai` | 02:30 | Audit nota |
| `data:rapikan` | 03:00 | Pembersihan data rutin |
| `monitoring-cetak:bersihkan` | 03:15 | Retensi event monitoring (default 90 hari) |
| `audit:integritas` | 04:00 | Audit integritas jurnal/stok |
| `log:periksa` | tiap 15 menit | Pemantauan error log |

Tanpa cron ini: backup tidak terjadi, tabel `monitoring_events` tumbuh tanpa batas, dan audit
integritas tidak jalan. **Wajib verifikasi** dengan `php artisan schedule:list` lalu cek
`storage/logs` keesokan harinya.

---

## 8. Batasan fitur di VPS kecil (1–2 vCPU)

- **Queue**: pakai `QUEUE_CONNECTION=sync`; email/notifikasi diproses seketika dalam request.
- **Monitoring Cetak agent**: endpoint `/api/monitoring-cetak/agent/*` tetap OFF
  (`MONITORING_CETAK_AGENT_ENABLED=false`) sampai ada GO. Halaman web `/monitoring-cetak` tetap
  bisa dipakai (menu SPK/produksi) tanpa agent.
- **API publik token** (`ORION_PUBLIC_API_ENABLED`): tetap OFF di hari pertama. Setelah GO, token
  kedaluwarsa 24 jam dan dibuat per-akun (`docs/API_TOKEN_CUTOVER.md`).
- **Backup**: `mysqldump` per jam sibuk bisa membebani VPS 1 vCPU — jadwalnya sudah ditaruh
  malam (01:00) oleh scheduler; jangan digeser ke jam kerja.

---

## 9. Checklist pasca-deploy (WAJIB semua, sebelum GO)

**A. Dasar**
- [ ] `https://erp.namadomain.com` terbuka, redirect HTTP→HTTPS aktif.
- [ ] Login Administrator berhasil; sandi semua akun diganti.
- [ ] `php artisan about` menampilkan env=production, debug=false.
- [ ] Snapshot VPS pasca-instal dibuat di hPanel.

**B. Keamanan berkas (menggunakan browser logout / mode incognito)**
- [ ] `https://erp.namadomain.com/.env` → 403/404 (bukan isi file).
- [ ] `https://erp.namadomain.com/storage/logs/laravel.log` → 403/404.
- [ ] `https://erp.namadomain.com/composer.json` dan `/vendor/` → 403/404.
- [ ] `https://erp.namadomain.com/storage/order_thumbnails/` (folder privat) → halaman login,
      bukan daftar file.
- [ ] Skrip di `/storage/` tidak dieksekusi (coba unggah `.php` palsu via fitur unggah → gagal).

**C. Bisnis inti**
- [ ] Buat nota uji (produk, jasa, finishing) → total benar, stok berkurang, kartu stok tercatat.
- [ ] Pembayaran DP + lunas; laporan kas sesuai.
- [ ] Cetak nota & Cetak ulang nota bekerja (Chrome).
- [ ] HPP terisi di detail nota (bila tarif listrik dikonfigurasi) dan Laporan HPP & Margin jalan.
- [ ] Backup manual dari menu aplikasi berhasil DAN bisa direstore ke DB uji (`BackupOffsiteTest`
      di suite lokal membuktikan jalur ini; jalankan sebelum go-live).

**D. Scheduler**
- [ ] `crontab -l` berisi baris `schedule:run`.
- [ ] Besok pagi: `storage/app/backups/` berisi file backup terbaru; `storage/logs` bersih dari error.

**E. Fitur keputusan audit 25-12-2026**
- [ ] `/pengaturan-tarif-listrik` TERBUKA untuk Administrator; 403 untuk role tanpa hak lihat harga.
- [ ] `/monitoring-cetak` sesuai menu Hak Akses (SPK/produksi); agent API masih OFF (kartu mesin
      menampilkan OFFLINE + alasan "API agent belum aktif").
- [ ] `/api/penjualan/produk/{id}` dan `/api/produk/{id}` hanya mengembalikan kolom publik
      (tanpa `printing_jam_per_unit`/`curring_jam_per_unit`) — uji dengan role Operator.
- [ ] Pencarian catatan (panel kanan) hanya menampilkan PII konsumen untuk role berizin.
- [ ] Detail nota (`/penjualan/{id}`), SPK, Laporan Order (`/laporan/order`), dan Form Pembayaran Kasir menampilkan rincian finishing operator (ukuran keping, jumlah keping, meter jahit, potong/media untuk linear grid, catatan).
- [ ] Bila API publik diaktifkan: 10× gagal `POST /api/auth/token` untuk username/IP yang sama → respons **429** selama 15 menit; login sukses mereset counter.
- [ ] Backup: `mysqldump` tersedia untuk user PHP/cron (`MYSQLDUMP_PATH` bila perlu), `backup:run daily` menghasilkan file terenkripsi, dan restore ke DB uji berhasil.
- [ ] Administrator melihat semua menu (termasuk modul nonaktif) di sidebar & mega menu, dan tidak tertutup di halaman Pengaturan.

---

## 10. Rollback

1. **Cepat (perubahan kode buruk):** hPanel → VPS → Snapshots → pulihkan snapshot pasca-instal
   (menit), lalu impor ulang DB dari backup malam sebelumnya bila data juga terdampak.
2. **Database saja:** lewat UI **Cadangan & Pemulihan → Pulihkan (Restore)** (Administrator saja, `POST /backup/restore` + `hanya.admin` + throttle) — pilih backup di server atau unggah `.sql`/`.sql.enc`, ketik nama database target dua kali sebagai konfirmasi. Berkas divalidasi berlapis (ekstensi, magic JLA1/JLA2, pemindaian isi: kode program dan pernyataan DROP/CREATE DATABASE, GRANT, USE ditolak), disimpan di luar `public/` dengan nama acak dan dihapus setelah proses. Menimpa database aktif wajib dicentang dan didahului backup keselamatan otomatis. Alternatif CLI: dekripsi (`BackupService::dekripsiBerkas()` untuk JLA2, `dekripsiDump()` untuk JLA1) lalu impor manual ke DB kosong — prosedur lengkap di `docs/PANDUAN_DEPLOY_VPS.md` bagian uji restore.
3. **Aplikasi saja:** `git checkout <commit-rilis-sebelumnya>` + `composer install --no-dev` +
   `npm ci && npm run build` + `php artisan config:cache`.
4. Selalu uji restore di **DB uji** (mis. `oriondb_vps_staging`), bukan langsung produksi.

---

## 11. Keputusan fitur dari audit 25 Desember 2026 (ringkas)

| Fitur | Keputusan | Alasan singkat |
|---|---|---|
| **Tarif listrik per divisi** | **PERTAHANKAN** | Parameter HPP listrik/overhead dipakai `PenjualanCheckoutService` (hpp_printing/hpp_curring/hpp_overhead per baris nota), `LaporanController` (Laporan HPP & Margin), `AnalisisController`, `DashboardEksekutifService`, Quotation. Menonaktifkan membuat HPP = 0 → margin/laporan salah. Halaman kini ikut gembok `khusus_harga` (403 untuk role tanpa hak lihat harga). Tidak ada PII di payload halaman ini. |
| **Monitoring Cetak (web)** | **PERTAHANKAN** | Halaman operasional read-only (antrean SPK + status mesin) untuk tim produksi (menu 22/41/42); tanpa nominal; nama konsumen memang sudah terlihat di modul SPK oleh role yang sama. |
| **Monitoring Cetak (agent API)** | **DEFAULT OFF (fail-closed)** | `monitoring_cetak.enabled=false` → semua `/api/monitoring-cetak/agent/*` balas 503; token agent hash SHA-256 dirotasi tiap unduhan bundle. Aktifkan hanya dengan GO + token per mesin + retensi 90 hari. |
| **API publik token** | **DEFAULT OFF** | `orion_api.enabled=false` + checkout gate terpisah. Aktifkan hanya dengan GO. |

Rincian bukti: `docs/audit/report.md` bagian fitur.

## 12. Catatan penutupan temuan (26 Desember 2026)

- **Dependensi (F-05):** `composer update` patch/minor sudah dijalankan lokal — `composer audit` **0 advisory** (Symfony 7.4.27, Guzzle 7.19.1, CommonMark 2.11.5, Pint 1.30.7). Saat deploy tetap jalankan `composer install --no-dev --optimize-autoloader` dari `composer.lock` yang sudah di-review. Dua paket *abandoned* (`dragon-code/contracts`, `dragon-code/support`) adalah dependensi transitif `laravel-lang/lang`; tidak ada advisory, tinjau pemindahan/penghapusan `laravel-lang/lang` setelah memastikan file `lang/` lengkap.
- **Lockout API (R-01):** `POST /api/auth/token` kini memakai counter cache yang sama dengan login web (10 gagal / 15 menit per IP+username, balas 429 saat terkunci, reset saat sukses). Saat API publik diaktifkan, pastikan cache driver produksi (database/redis) dipakai bersama semua worker PHP-FPM.
- **Backup (R-02):** jalur dump/verifikasi/offsite sudah lulus 12 test lokal dengan `mysqldump` tersedia; di VPS wajib menyediakan `mysqldump` (atau set `MYSQLDUMP_PATH`), menjalankan `backup:run daily`, dan melakukan **restore drill** ke DB staging sebelum GO.
- **Akses Administrator:** Administrator kini selalu melihat semua menu (termasuk modul nonaktif) dan boleh menambah item susulan / edit langsung nota operator lain; role lain tetap hanya pembuat nota. Uji di VPS dengan akun Administrator setelah `config:cache`/`route:cache`.
- **Rincian finishing:** KEPING_ROLL & LINEAR_GRID tampil per item di detail nota, SPK, Laporan Order, dan Form Pembayaran Kasir.
