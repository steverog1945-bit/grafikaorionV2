# Minimalisasi error 500 di V2 — 24 November 2026

## Status

DITERAPKAN (V2 lokal). Produksi lama, `.env`, database, kredensial, dan server tidak disentuh.

## Gejala dan bukti

Sumber: `storage/logs/laravel.log` dan `C:\xampp\apache\logs\access.log` (dibaca saja).

- 24 Nov 2026: **50 respons HTTP 500** dari total ~9.600 request dinamis.
- 50/50 respons 500 itu berpasangan 1:1 dengan entri `production.ERROR` di `laravel.log` pada detik yang sama.
- 100% entri tersebut adalah `SQLSTATE[HY000] [1045] Access denied for user 'root'@'localhost' (using password: NO)`, dengan `Database: laravel` — bukan database aplikasi `grafikaorionv2`.
- Dua jalur yang terserang:
  1. `StartSession → DatabaseSessionHandler::read()` — sesi dibaca di awal request (endpoint terdampak: `/kasir/check-pembayaran`, `/sinyal`, `/spk/cek-antrian-baru`, `/penjualan/kasir`, `/penjualan/upload-thumbnail`, `/api/penjualan/get-harga/*`, dll).
  2. `CacheEventMutex → DatabaseLock::acquire()` — kunci `withoutOverlapping()` pada scheduler `log:periksa` tiap 15 menit (00:00, 00:15, …).
- Mayoritas request ke endpoint yang sama berstatus 200, jadi konfigurasinya **intermiten**, bukan mati total.

## Akar masalah

`config/database.php`, `config/session.php`, dan `config/cache.php` memiliki nilai bawaan yang persis sama dengan kesalahan di log:

- `DB_DATABASE=laravel`, `DB_USERNAME=root`, `DB_PASSWORD=''`
- `SESSION_DRIVER=database`
- `CACHE_STORE=database`

Saat variabel lingkungan V2 tidak terbaca pada suatu request, Laravel memakai bawaan itu; sesi dan kunci cache lalu mencoba koneksi `mysql` yang ditolak dan request berujung 500.

Mekanisme intermitennya: Laravel mengaktifkan adapter `putenv()` secara default (`Illuminate\Support\Env::$putenv = true`). Nilai `.env` juga ditulis ke environment **proses Apache**, bukan hanya `$_ENV`/`$_SERVER` request berjalan. Nilai itu bertahan antar-request dan dapat tertimpa aplikasi Laravel lain yang dijalankan di proses Apache yang sama (bukti probe sementara: `getenv('DB_DATABASE')` bernilai `grafikaorionv2` pada 10/60 request dan `false` pada 50/60 request, tanpa menyentuh isi `.env`). Repository Dotenv bersifat immutable, begitu nilai proses tercemar, nilai `.env` V2 tidak menggantikannya pada request tersebut.

## Perubahan

1. `bootstrap/app.php`
   - Memanggil `Env::disablePutenv()` sebelum `Application::configure(...)`.
   - Efek: `env()` hanya membaca `$_ENV`/`$_SERVER` yang baru dimuat Dotenv dari `.env` V2 untuk request itu. Tidak ada lagi env proses yang bocor antar-request/antar-aplikasi.

2. `config/session.php`
   - Fallback `driver` ke `file` hanya bila `DB_DATABASE`/`DB_USERNAME` kosong atau masih `laravel`/`root`.
   - Environment sehat tetap memakai `SESSION_DRIVER` apa adanya.

3. `config/cache.php`
   - Fallback `default` store ke `file` dengan syarat sama, sehingga kunci scheduler tidak lagi bergantung pada DB saat konfigurasi rusak.

4. Test regresi
   - `tests/php/konfigurasi-fallback.php` — 8 pemeriksaan, 4 skenario (env kosong, env bawaan `laravel`/`root`, env benar tanpa driver eksplisit, env benar dengan driver eksplisit). PASS.
   - `tests/Unit/KonfigurasiFallbackTest.php` — menjalankan gate tersebut dan memastikan `Env::disablePutenv()` ada di bootstrap. PASS.

Tidak ada perubahan pada route, controller, model, transaksi, stok, perhitungan, jurnal, RBAC, API, service worker, atau `.env`.

## Validasi

- `php -l`: `bootstrap/app.php`, `config/session.php`, `config/cache.php`, kedua file test — **PASS**.
- Gate konfigurasi: **PASS** (8/8 pemeriksaan).
- PHPUnit (`--filter KonfigurasiFallbackTest|PotongManualGridTest|KeranjangQtyGateTest`): **12 test, 36 assertion, PASS**.
- Smoke HTTP nyata ke Apache/XAMPP:
  - Sebelum perbaikan: 1/30, lalu 1/60 request `/masuk` berujung 500 dengan entri `Database: laravel` di log.
  - Sesudah perbaikan: **500/500 request** (`/masuk` dan `/`) berstatus 200 dalam dua window (12:55:16–12:57:18), dengan **nol baris log baru**.
- Entri error 500 lama di log tidak dihapus; angka di atas adalah pengukuran sebelum/sesudah.

## Yang masih menjadi kewenangan owner

- Perbaikan definitif tetap: memastikan `DB_*`, `SESSION_DRIVER`, dan `CACHE_STORE` di `.env` V2, serta menertibkan aplikasi/proses lain yang menulis env ke proses Apache. Agen tidak membaca/mengubah `.env`.
- Task Scheduler Windows `GrafikaOrion Scheduler` langsung memanggil `artisan schedule:run` dan menghasilkan error kunci cache saat env belum benar. Setelah perbaikan di atas, jalur itu memakai file lock bila DB tidak valid.
- Bila 500 muncul lagi, ambil URL + detik kejadian lalu cocokkan dengan `laravel.log` dan `access.log`; jangan langsung menyalahkan kode UI.

## Risiko

- Fallback `file` berarti sesi tidak dibagikan antar-server; untuk deployments satu server seperti XAMPP ini tidak berdampak. Environment dengan beberapa host sebaiknya tetap memakai `database`/`redis` dengan env DB yang benar.
- `Env::disablePutenv()` mengubah sumber pembacaan `env()` untuk V2. Semua konfigurasi V2 tetap dibaca dari `.env`; tidak ada variabel yang dihapus.
- Tidak ada akses ke database aplikasi, kredensial, produksi, backup, atau sertifikat. Merge/deploy tidak dilakukan.
