# Kesiapan Deploy VPS — Status Persiapan GO

Tanggal: 25 November 2026 — pembaruan hasil test: 26 November 2026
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
| Commit perbaikan Feature (`26 Nov 2026`) | `d5b42617` — 29 file, suite Feature 1567 test PASS |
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
| B3 | Full test suite belum dijalankan | **SELESAI untuk eksekusi lokal & CI definition** — Unit 70 test PASS; Feature **1567 test / 7082 assertion / 15 skipped, exit 0** pada MariaDB 10.4 terisolasi port 3307 (26 Nov 2026). CI menjalankan 1567 test pada MySQL 8 service container; hasil run GitHub tidak dapat dipantau dari mesin ini (repo privat, `gh` tidak tersedia) | Buka GitHub Actions pada HEAD rilis; setelah hijau, hapus `continue-on-error` agar menjadi gate rilis |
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
7. **CI otomatis** — `.github/workflows/ci.yml`: Unit suite pada PHP 8.2 & 8.3, build Vite,
   `composer audit` + `npm audit`, dan **1566 test Feature pada MySQL 8** (service container,
   database sintetis `percetakan_erp_testing`). Job Feature diberi `continue-on-error` sebagai
   baseline; setelah hijau dijadikan gate. `phpunit.xml` mendapat `APP_KEY` khusus uji (bukan
   kunci produksi) supaya suite dapat berjalan tanpa menyalin `.env` kantor.

## Bukti pemeriksaan (HEAD persiapan)

| Pemeriksaan | Hasil |
|---|---|
| `php -l` 781 file PHP | **PASS** — 0 gagal |
| `phpunit --testsuite Unit` | **PASS** — 70 test, 232 assertion |
| `phpunit tests/Unit/PemeriksaanDeployTest.php` | **PASS** — 17 test |
| `npm run build` | **PASS** — 484 modul, tanpa peringatan CSS |
| `composer validate` + `check-platform-reqs` | **PASS** |
| `composer audit` | **PASS** — 0 advisory |
| `npm audit` | **PASS** — 0 kerentanan |
| `php artisan deploy:periksa` (mesin lokal) | **PASS sebagai alat** — 18 OK, 1 GAGAL wajar (`APP_URL` masih `http://192.168.1.26`, bukan HTTPS produksi) |
| Kompatibilitas migrasi MariaDB | **PASS (statis)** — 240 migrasi tanpa sintaks khusus MySQL 8 |
| Feature test suite (lokal, MariaDB 10.4 port 3307) | **PASS** — 1567 test, 7082 assertion, 15 skipped, exit 0; log `%TEMP%\opencode\feature-run7-final.log` (setelah pembaruan dependency) |
| `AlurParalelTest` (2x berturut-turut) | **PASS** — 13 test, 138 assertion tiap run; log `%TEMP%\opencode\paralel-fixed-1.log`, `paralel-fixed-2.log` |
| Unit suite setelah pembaruan dependency | **PASS** — 70 test, 232 assertion |
| `npm run build` setelah pembaruan dependency | **PASS** — 484 modul, Vite 7.3.8, tanpa peringatan CSS |
| `composer audit` / `npm audit` setelah pembaruan | **PASS** — 0 advisory / 0 kerentanan (2 paket `laravel-lang` abandoned = informasi) |
| `composer validate` + `check-platform-reqs` | **PASS** |
| `php artisan deploy:periksa --json` | **PASS sebagai alat** — 18 OK, 1 GAGAL wajar (`APP_URL` bukan HTTPS produksi) |
| Feature test suite di CI (MySQL 8) | **DEFINISI SIAP, HASIL RUN BELUM DIPANTAU** — 1567 test; repo privat dan `gh` tidak tersedia dari mesin ini |
| Workflow CI | **PASS (statis)** — YAML tervalidasi Symfony YAML; belum ada run yang dapat dipantau dari mesin ini |
| Uji browser/fungsional di VPS | **NOT TESTED** — belum ada server |

## Perbaikan Feature test 26 November 2026

Kegagalan yang tersisa di suite Feature berasal dari tiga kelompok, semuanya sudah dituntaskan:

1. **Risky test `SecAuditTest`** — `@section('deskripsi', $post->ringkasan)` gagal bila ringkasan null;
   diubah ke `(string) $post->ringkasan`. Semua `fwrite` debug penginvestigasi dihapus.
2. **Ekspektasi test yang tertinggal dari perubahan bisnis** — `AksesApiHargaTest`, `KasOpeningRekapTest`,
   `KasSesiTest`, `KelolaKasFilterTest`, `PenjualanSusulanModeTest`, `SpkLengkapTest`,
   `UploadBerkasDesainTest`, `MinimumLuasRekonsiliasiTest`, Jersey (seed `jersey_price_settings` +
   order bernilai 0), `MonitoringCetakTest` (mock `QueryException`, bukan `DROP TABLE`).
   Perubahan produksi yang menyertainya: subquery `total_terbayar` di `PenjualanController` menghilangkan
   N+1 di `NotaEditService`; `angka()` di `PenjualanCheckoutService`; `now()->toDateString()` di kasir.
3. **`AlurParalelTest` gagal saat dijalankan satu kelas** — proses anak memakai **file cache** karena
   `config/cache.php` menolak `DB_USERNAME=root`; pada Laravel 12 `FileStore` **tidak memakai**
   `cache.prefix`, sehingga hasil `submit:` dari jalan sebelumnya (TTL 15 menit) dibaca kembali dan
   kiriman dijawab `ulang:true` tanpa menulis transaksi. `CACHE_PREFIX` tidak berpengaruh. Perbaikannya:
   `config/cache.php` kini menerima `CACHE_PATH` (default tetap `storage/framework/cache/data`), dan
   setiap `tembak()` memakai direktori cache unik yang dihapus di `tearDown()`. Idempotensi `submit_id`
   tetap diuji karena keenam proses anak berbagi direktori yang sama dalam satu `tembak()`.

Status skip: `BackupTest` dilewati bila `mysqldump` tidak ada; `DaftarHargaCetakSelisihRehearsalTest`
dilewati bila `oriondb_rehearsal` tidak ada. Keduanya memerlukan prasyarat lingkungan, bukan kegagalan aplikasi.

Batasan: MySQL 8 lokal tidak tersedia (Docker absen; unduhan portable 403/404), sehingga verifikasi lokal
memakai MariaDB 10.4 terisolasi port 3307. MySQL 8 hanya dijamin oleh definisi service container CI.

## Pembaruan dependency 26 November 2026

Diperbarui **dalam batas constraint yang sudah ada** (`composer update … -W`, `npm update`), bukan major
version: Laravel `12.72.0 → 12.74.0`; `laravel-lang/lang 15.37.3 → 15.39.2`; `laravel/pail 1.2.6 → 1.3.0`;
`laravel/pint 1.27.1 → 1.30.4`; `laravel/sail 1.53.0 → 1.71.0`; `mockery 1.6.12 → 1.6.15`;
`collision 8.9.1 → 8.9.6`; `phpunit 11.5.55 → 11.5.58` (plus transitive). Frontend:
`tailwindcss` dan `@tailwindcss/vite 4.2.1 → 4.3.5`, `bootstrap 5.3.8 → 5.3.9`,
`sweetalert2 11.26.20 → 11.26.26`. **Vite tetap 7.3.8** — kenaikan ke Vite 8 adalah major bump dan
ditunda sampai ada jendela uji tersendiri. `laravel/tinker` juga tetap 2.x (major 3.2 tidak diambil).
`composer.json` dan `package.json` tidak diubah; `composer.lock` dan `package-lock.json` yang dipush
menjadi sumber `composer install` / `npm ci` di VPS.

Pembaruan ini mengungkap regresi yang sudah ada: `MinimumLuas::fragmen()` memakai `angka()` (koma
Indonesia) sehingga `selisihDariCatatan()` membaca `"0,7"` sebagai `7.0`, dan `FormatAngkaTest` melarang
`number_format` mentah. Fragmen dikembalikan ke format titik memakai `Angka::polos()`; ekspektasi Feature
`MinimumLuasRekonsiliasiTest` diselaraskan. Unit 70 test, Feature 1567 test, dan build kini hijau lagi.

## Urutan GO yang tersisa (operator di VPS)

1. Clone `release/vps-20261125` dari repo `grafikaorionV2`.
2. `composer install --no-dev --optimize-autoloader && npm ci && npm run build`.
3. `cp .env.production.example .env`, isi semua `GANTI_...`, salin `APP_KEY` dari kantor.
4. Impor database + unggahan, `php artisan storage:link`, atur izin `storage`/`bootstrap/cache`.
5. `php artisan migrate --force`, lalu `php artisan optimize:clear && php artisan app:config-cache`.
6. `php artisan deploy:periksa` → perbaiki semua **GAGAL**; tinjau **PERINGATAN**.
7. Pasang cron scheduler, aktifkan backup luar (snapshot/S3), jalankan `backup:run manual`, uji restore.
8. Buka GitHub Actions pada commit rilis: pastikan job **Feature tests (MySQL 8)** hijau, lalu hapus
   `continue-on-error` di `.github/workflows/ci.yml` agar menjadi gate tetap.
9. Jalankan checklist langkah 14 panduan (login, nota, thumbnail privat, QR, kasir, backup) sebelum
   membuka akses pengguna.

## Catatan keamanan & batas

- `.env` asli tidak dibaca, tidak dibuat, dan tidak di-commit.
- Tidak ada merge ke `main`, tidak ada deploy, tidak ada force-push.
- Branch rilis dibuat dari HEAD yang sama; `main` V2 tetap 155 commit di belakang dan tidak diubah.
- `release/vps-20261125` adalah titik deploy yang dapat diulang; perbarui dengan push fast-forward
  setelah perbaikan berikutnya.

## Perbaikan kegagalan GitHub Actions (run #5, commit e09b90c)

Dua job gagal dan penyebabnya sudah teridentifikasi dari log run:

1. **Dependency audit - exit 1.** `composer audit` melaporkan dua paket
   *abandoned* (`dragon-code/contracts`, `dragon-code/support`) yang dibawa
   `laravel-lang/locales`. Keduanya bukan kerentanan keamanan, hanya status
   paket. `composer.json` kini memakai `config.audit.abandoned = "report"`
   sehingga status tetap terlihat di log tanpa menggagalkan gate.
   Verifikasi lokal: `composer audit` -> exit 0, `composer validate` -> valid.
2. **Feature tests (MySQL 8) - exit 2.** Ratusan error (catatan log berhenti
   di nomor #198) berakar pada satu hal:
   `public/build/manifest.json` tidak ada karena job Feature tidak menjalankan
   `npm run build`, sehingga setiap view ber-`@vite` melempar
   `ViteManifestNotFoundException` dan respons 200 berubah 500.
   `tests/TestCase.php` kini memanggil `$this->withoutVite()` di `setUp()`,
   jadi suite tidak lagi bergantung pada artefak build. Kelengkapan manifest
   tetap dijaga job **Frontend build** (`test -s public/build/manifest.json`).

Verifikasi yang sudah dijalankan:

- Seluruh Feature suite **tanpa** folder `public/build` (meniru runner CI):
  **1567 test, 7082 assertion, 15 skipped, PASS** (`feature-ci-sim.log`).
- `LandingPageLoginAccessTest` + `PwaTest` tanpa `public/build`: 37 test PASS.
- Unit suite dan `npm run build` tetap hijau.

Sisa risiko: runner CI memakai MySQL 8 sedangkan verifikasi lokal memakai
MariaDB 10.4 (port 3307). Perbedaan mode ketat MySQL 8 belum diuji di mesin
ini; konfirmasi akhir tetap dari re-run GitHub Actions setelah push.

## Re-run #6 (commit dd92b52) � dua akar masalah lagi

Perbaikan `withoutVite()` dan `audit.abandoned` sudah bekerja: job Unit,
Frontend build, dan Dependency audit hijau. Job Feature masih gagal dengan
**58 failure**, terbagi dua penyebab yang sama-sama spesifik CI:

1. **Locale uji tidak dipatikan.** Runner tidak punya `.env`, sehingga
   `app.locale` jatuh ke default `en`. Akibatnya 57 test yang mengharapkan
   pesan validasi Bahasa Indonesia gagal (`The nama supplier field is
   required.` vs `Nama supplier wajib diisi.`), termasuk
   `TerjemahanValidasiTest::test_locale_adalah_indonesia` yang melihat `en`.
   `phpunit.xml` kini mematikan `APP_LOCALE=id`; `tests/TestCase.php` juga
   menulis `id` ke `$_SERVER`, `$_ENV`, dan `putenv()` sebelum aplikasi boot,
   karena `ServerConstAdapter` Dotenv memprioritaskan `$_SERVER` (jadi pin
   XML saja bisa kalah bila lingkungan shell menetapkan `en`).
2. **Header dump mysqldump berbeda mesin.** `BackupTest` mengharuskan
   `-- MariaDB dump`, padahal CI memakai klien MySQL 8 yang menulis
   `-- MySQL dump`. Test kini menerima salah satu dari keduanya; perilaku
   backup tidak diubah.

Job juga tidak lagi memakai `continue-on-error: true`, jadi kegagalan Feature
benar-benar memblokir gate. Verifikasi lokal dengan `APP_LOCALE=en` sengaja
diset untuk meniru kondisi runner: 126 test terkait (locale, umpan balik,
backup) **PASS** setelah perbaikan. Hasil suite penuh dicatat di bawah.

Hasil suite penuh terakhir (meniru runner: tanpa `public/build`, `APP_LOCALE=en`,
MariaDB 10.4 port 3307): **1567 test, 7082 assertion, 15 skipped, exit 0**.
Sisa perbedaan runner hanya versi MySQL 8 yang sudah diakomodasi `BackupTest`.

## Verifikasi GitHub Actions setelah push be2c141

- Run #9 (`release/vps-20261125`): https://github.com/steverog1945-bit/grafikaorionV2/actions/runs/45934089325
- Run #8 (`sync/xampp-hybrid-t4a-20261116`): https://github.com/steverog1945-bit/grafikaorionV2/actions/runs/45934085465

Keduanya **completed successfully**. Lima job hijau: Unit PHP 8.2, Unit PHP 8.3,
Frontend build, Dependency audit, dan Feature tests (MySQL 8). Satu-satunya
annotation adalah peringatan Node.js 20 deprecated pada `actions/*`, bukan
kegagalan. `continue-on-error` sudah dihapus, jadi ini benar-benar gate.

## Catatan gate audit (run #10/#11, commit 2f192dd)

Kedua run pada commit dokumentasi itu gagal hanya pada **Dependency audit** karena
Packagist `security-advisories` mengembalikan HTTP 502 sesaat; seluruh job lain,
termasuk Feature tests (MySQL 8), tetap hijau. Re-run failed jobs masih kena 502
yang sama, jadi langkah `composer audit` kini diulang maksimal 3 kali **hanya**
bila keluarannya mengandung pola jaringan sementara (`could not be downloaded`,
502/503/504, timeout, reset). Advisory sungguhan tetap exit nonzero dan
menggagalkan job.

## Verifikasi akhir HEAD 53ee523

- Run #12 (`sync/xampp-hybrid-t4a-20261116`): https://github.com/steverog1945-bit/grafikaorionV2/actions/runs/45936303727
- Run #13 (`release/vps-20261125`): https://github.com/steverog1945-bit/grafikaorionV2/actions/runs/45936302123

Keduanya **completed successfully** dengan lima job hijau. Retry audit tidak
terpakai secara berlebihan (hanya menangani 502 sesaat); tidak ada annotation error.
