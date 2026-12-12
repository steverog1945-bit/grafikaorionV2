# Laporan Perbaikan Audit - 5 Butir Prioritas

**Tanggal:** 12 Desember 2026
**Branch staging:** `feat/maint-audit-5` (worktree terpisah, lokal V2 tidak disentuh)
**Basis:** `d9692f4a` (HEAD lokal saat pengerjaan)

## Ringkasan

| Butir | Status | Commit |
| --- | --- | --- |
| 1. Enum status PHP | Selesai untuk situs ekspresi di `app/` | `947ad488` |
| 2. Foreign key kritis | Selesai (31 FK) | `176a2726` |
| 3. Kebersihan repo + `.gitignore` | Selesai | `548fa98d` |
| 4. Kode mati + `Schema::has*` | Kode mati selesai; `Schema::has*` diverifikasi, checkpoint di `SCHEMA_GUARD_UTANG_TEKNIS.md` | `0947bee1` |
| 5. Playwright + PHPStan | Selesai | `cd8427ee` |

## Rincian

### 1. Enum status
- Enum baru di `app/Enums/`: `StatusSpk`, `StatusOrder`, `StatusPembayaran`, `StatusNota`.
- Nilai enum sama persis dengan nilai database (string-backed), jadi tidak ada perubahan data.
- `StatusTransitionGuard` ditulis ulang memakai enum; pesan error tidak berubah.
- Konstanta status di `JasaJahitController` dan `MonitoringCetakQuery` memakai enum.
- Literal pada query/perbandingan di 13 berkas diganti otomatis dengan codemod yang hanya
  mengganti token string utuh pada baris yang jelas milik satu kolom status.
- Tampilan Blade dan SQL mentah (`IN ('Selesai','Batal')`) sengaja belum diubah karena
  bukan ekspresi PHP; tahap berikutnya bila diinginkan.

### 2. Foreign key
- Migrasi `2026_12_12_010000_tambah_foreign_key_kritis`: 31 FK untuk harga, stok jersey,
  pemakaian tinta, kas harian, pembayaran hutang/riwayat, finishing, pivot, dan detail transaksi.
- Semua kolom dicek tidak punya baris yatim di database staging sebelum dipasang.
- `pemakaian_tinta.id_bahan/id_mesin` dinaikkan dari int ke bigint agar tipenya cocok.
- Query preflight untuk database berisi data ada di `docs/audit/FOREIGN_KEY_KRITIS.md`.
- Dua data uji yang mengarang referensi (`PelunasanHutangPecahanTest` id_user=1,
  `KasOpeningRekapTest` id_transaksi=1) diperbaiki agar memakai baris nyata.

### 3. Kebersihan repo
- `bootstrap/cache/packages.php` dan `services.php` tidak lagi dilacak, ditambah
  `/bootstrap/cache/*.php` di `.gitignore`.
- Akar repo ini memang sudah hanya berisi `README.md`, `AGENTS.md`, `CLAUDE.md`.

### 4. Kode mati dan Schema guard
- `MasterController` (tanpa route) dihapus.
- `SpkController::ambilSatu` dan `finishingPost` (tanpa route) dihapus.
- `simpanFinishing` dipertahankan karena dipakai tes `A3TanpaTierValidasiTest`.
- `KatalogProdukController` sengaja tidak dihapus: ada keputusan operator di `routes/web.php`
  untuk menyimpannya demi bisa menghidupkan fitur katalog lagi.
- 117 `Schema::has*` diverifikasi: 112 statis dan semuanya menunjuk tabel/kolom yang ada.
  Penghapusan per situs dicatat di `SCHEMA_GUARD_UTANG_TEKNIS.md`.

### 5. Playwright dan PHPStan
- `@playwright/test` ditambahkan ke devDependencies; `playwright.config.js` dan
  `tests/e2e/smoke.spec.js` berisi 4 smoke test: form masuk, login + dashboard tanpa
  error konsol, POS memuat jQuery/SweetAlert2/Select2 dan dropdown bisa dibuka, dan
  Monitoring Kasir tanpa error konsol.
- Larastan dipasang; `phpstan.neon` level 1 untuk `app/`, baseline `phpstan-baseline.neon`
  membekukan 144 temuan lama. Skrip composer `phpstan` ditambahkan.

## Validasi

- **PASS** - Suite PHPUnit penuh di staging (MariaDB terisolasi port 3307, database uji
  terpisah): **1.718 lulus, 109 dilewati, 0 gagal** (8.095 assertion, 397 detik).
  Yang dilewati adalah guard keamanan tes yang mensyaratkan nama database
  `percetakan_erp_testing`.
- **PASS** - Playwright: 4 dari 4 smoke test lulus di staging berjalan.
- **PASS** - PHPStan level 1: `No errors` setelah baseline.
- **PASS** - Frontend build Vite dari source staging.
- **NOT TESTED** - Penghapusan `Schema::has*` per situs, tampilan Blade untuk enum, dan
  alur interaksi E2E penuh (buat nota/bayar/closing) belum dikerjakan.

## Catatan lingkungan

- Tes PHPUnit memakai database `percetakan_erp_v2maint_testing` dan aplikasi staging
  memakai `orion_pwa_staging_pr21` di instance MariaDB terisolasi port 3307.
- Tanpa `mysqldump` di PATH, `BackupOffsiteTest` gagal; dengan `C:\xampp\mysql\bin` di PATH
  tes tersebut lulus. Itu masalah lingkungan, bukan kode.
- Tiga berkas perubahan pengguna di lokal V2 (`resources/views/penjualan/create.blade.php`,
  `tools/backup-v2-database.ps1`, `tools/backup-v2-database.sh`) tidak disentuh.

## Uji staging total (12 Des 2026, sesi lanjutan)

Dijalankan di atas branch yang sama (`feat/maint-audit-5`) di worktree terpisah,
tanpa menyentuh lokal V2:

- **PASS** - `tests/e2e/semua-halaman.spec.js`: 147 route GET dibuka di browser.
  0 gagal. 3 route 404 yang memang nonaktif (landing page, preview published,
  pelunasan-info tanpa parameter). 10 endpoint `/api/*` membalas 503 placeholder
  "API eksternal masih dalam tahap persiapan" (memang disengaja).
- **PASS** - `tests/e2e/input-pesanan.spec.js`: alur input pesanan POS penuh
  (pilih konsumen lewat Select2, pilih produk, isi ukuran, unggah berkas,
  tambah ke keranjang, simpan). Nota benar-benar tersimpan lewat
  `POST /penjualan/store` dan respons `status: success`.
- **PASS** - `tests/e2e/smoke.spec.js`: 4 tes.
- Catatan: `bootstrap/cache/.gitignore` ditambahkan (pola standar Laravel) karena
  folder itu tidak boleh hilang setelah berkas cache berhenti dilacak.
- Data uji staging (bukan bagian repo): satu produk diaktifkan, BOM dan
  setting_harga ditambahkan agar alur POS bisa diuji. Tes input pesanan
  dilewati dengan pesan jelas bila data itu tidak tersedia.

