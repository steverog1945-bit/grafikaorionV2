# Kesiapan Deploy VPS — Status Persiapan GO

Tanggal: 25 November 2026
Branch: `sync/xampp-hybrid-t4a-20261116`
Lingkungan penilaian: `C:\xampp\htdocs\grafikaorionV2` (PHP 8.2.12, Node 24.22.2, npm 11.19.1)
Produksi: **tidak disentuh**. Tidak ada akses `.env`, database `oriondb`, kredensial, server, atau backup produksi.

## Putusan

**SIAP NAIK STAGING VPS. GO PRODUKSI menunggu 4 hal yang hanya bisa dilakukan di server/oleh owner.**

Seluruh pekerjaan yang bisa diselesaikan dari repo sudah dikerjakan: cacat CSS diperbaiki, commit
dipush ke remote, branch rilis V2 dibuat, template `.env` produksi lengkap, alat pemeriksaan
kesiapan server ditambahkan, dan panduan deploy diselaraskan dengan kode V2.

## Checkpoint rilis

| Item | Nilai |
|---|---|
| HEAD pemeriksaan kode & test | `6d019399d00f0f1dc401fab77bc1392ae5c0fad5` |
| `origin/sync/xampp-hybrid-t4a-20261116` | fast-forward, tanpa force |
| `grafikaorionV2/release/vps-20261125` | branch rilis, di-fast-forward setiap commit |
| Sumber clone VPS | `git@github.com:steverog1945-bit/grafikaorionV2.git`, branch `release/vps-20261125` |

Commit dokumen ini berada setelah `6d019399` pada branch yang sama; gunakan `git log -1` di VPS
untuk SHA yang benar-benar terpasang.

Catatan: GitHub menampilkan peringatan Dependabot pada **default branch `percetakan-app`** (repo
lineage lain, bukan sumber deploy V2). `composer audit` dan `npm audit` pada repo V2 bersih.


## Blocker: status setelah persiapan

| # | Blocker awal | Status sekarang | Sisa tindakan |
|---|---|---|---|
| B1 | 19 commit belum di remote | **SELESAI** — dipush ke `origin` dan branch rilis V2 | — |
| B2 | Sumber rilis ganda | **SELESAI** — branch rilis `release/vps-20261125` di repo V2; panduan menunjuk repo V2 | Owner memutuskan kapan merge ke `main` |
| B3 | Full test suite belum dijalankan | **PARSIAL** — seluruh Unit suite 70 test PASS; Feature suite tetap NOT TESTED (butuh MySQL uji) | Jalankan `php artisan test` di staging dengan DB uji |
| B4 | Backup luar server belum aktif | **PARSIAL** — `deploy:periksa` menolak konfigurasi backup yang salah (path Windows di Linux, kredensial S3 kosong); panduan berisi uji restore | Isi kredensial/snapshot di VPS, uji restore |
| B5 | `.env` produksi belum lengkap | **SELESAI** — `.env.production.example` memuat seluruh variabel yang dibaca aplikasi | Isi nilai sebenarnya di VPS |
| B6 | Uji fungsional server belum ada | **BELUM** — hanya bisa setelah staging hidup | Jalankan checklist langkah 14 panduan |

## Pekerjaan yang diselesaikan dalam persiapan ini

1. **Perbaikan CSS tema premium** — `resources/css/premium-theme.css` berisi pecahan komentar yang
   menempel ke selector sehingga satu aturan tema invalid dan Vite mengeluarkan peringatan. Selector
   dipulihkan; build ulang bersih tanpa peringatan.
2. **`.env.production.example`** — template produksi lengkap (146 variabel yang dibaca kode; sebelumnya
   `.env.example` hanya memuat 43). Mencakup APP_KEY, sesi HTTPS, DB, log harian, mysqldump, enkripsi
   backup, salinan kedua, audit AI, dan gate API. Tanpa rahasia.
3. **`php artisan deploy:periksa`** — pemeriksaan kesiapan server tanpa membuka database dan tanpa
   menulis apa pun. Memeriksa 19 hal: PHP & ekstensi, APP_KEY/DEBUG/URL, sesi HTTPS, database
   (bawaan/root/tanpa sandi/placeholder), cache, log, antrean, aset Vite, tautan storage, izin tulis,
   mysqldump, salinan backup luar (termasuk path Windows di Linux dan kredensial S3), enkripsi backup,
   serta bukti scheduler. Mendukung `--json` dan `--ketat` untuk gate rilis.
4. **`app/Support/PemeriksaanDeploy.php`** — aturan dipisah sebagai fungsi murni supaya dapat diuji
   tanpa boot Laravel/DB. 17 test baru.
5. **Panduan deploy diselaraskan** — repo `grafikaorionV2`, branch rilis, Node ≥ 22.12, template `.env`
   produksi, `app:config-cache` (bukan `optimize` yang menulis config non-atomik), `deploy:periksa`
   di langkah optimasi, HTTPS, pembaruan rutin, dan checklist akhir; ditambah prosedur uji restore
   backup terenkripsi.
6. **Push & branch rilis** — commit dipush ke `origin/sync/xampp-hybrid-t4a-20261116` (fast-forward,
   tanpa force) dan ke repo V2 sebagai `release/vps-20261125` untuk di-clone VPS.

## Bukti pemeriksaan (HEAD persiapan)

| Pemeriksaan | Hasil |
|---|---|
| `php -l` 780 file PHP | **PASS** — 0 gagal |
| `phpunit --testsuite Unit` | **PASS** — 70 test, 232 assertion |
| `phpunit tests/Unit/PemeriksaanDeployTest.php` | **PASS** — 17 test |
| `npm run build` | **PASS** — 484 modul, tanpa peringatan CSS |
| `composer validate` + `check-platform-reqs` | **PASS** |
| `composer audit` | **PASS** — 0 advisory |
| `npm audit` | **PASS** — 0 kerentanan |
| `php artisan deploy:periksa` (mesin lokal) | **PASS sebagai alat** — 18 OK, 1 GAGAL wajar (`APP_URL` masih `http://192.168.1.26`, bukan HTTPS produksi) |
| Kompatibilitas migrasi MariaDB | **PASS (statis)** — 240 migrasi tanpa sintaks khusus MySQL 8 |
| Feature test suite | **NOT TESTED** — butuh MySQL `percetakan_erp_testing`; kebijakan melarang menjalankan migrasi ke DB |
| Uji browser/fungsional di VPS | **NOT TESTED** — belum ada server |

## Urutan GO yang tersisa (operator di VPS)

1. Clone `release/vps-20261125` dari repo `grafikaorionV2`.
2. `composer install --no-dev --optimize-autoloader && npm ci && npm run build`.
3. `cp .env.production.example .env`, isi semua `GANTI_...`, salin `APP_KEY` dari kantor.
4. Impor database + unggahan, `php artisan storage:link`, atur izin `storage`/`bootstrap/cache`.
5. `php artisan migrate --force`, lalu `php artisan optimize:clear && php artisan app:config-cache`.
6. `php artisan deploy:periksa` → perbaiki semua **GAGAL**; tinjau **PERINGATAN**.
7. Pasang cron scheduler, aktifkan backup luar (snapshot/S3), jalankan `backup:run manual`, uji restore.
8. Jalankan checklist langkah 14 panduan (login, nota, thumbnail privat, QR, kasir, backup) dan
   `php artisan test` dengan DB uji sebelum membuka akses pengguna.

## Catatan keamanan & batas

- `.env` asli tidak dibaca, tidak dibuat, dan tidak di-commit.
- Tidak ada merge ke `main`, tidak ada deploy, tidak ada force-push.
- Branch rilis dibuat dari HEAD yang sama; `main` V2 tetap 155 commit di belakang dan tidak diubah.
- `release/vps-20261125` adalah titik deploy yang dapat diulang; perbarui dengan push fast-forward
  setelah perbaikan berikutnya.
