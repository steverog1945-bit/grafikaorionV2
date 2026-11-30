# UI Nota Thermal: ukuran font dapat diubah dari Pengaturan Aplikasi

## Status

SELESAI untuk implementasi yang diminta. Tidak ada perubahan business logic, transaksi, stok, jurnal, route, atau RBAC. Perubahan hanya menambah pengaturan tampilan nota.

## Perubahan

- `database/migrations/2026_11_30_120000_add_font_size_nota_to_app_settings.php`
  - Menambah kolom `font_size_nota` dengan guard `hasColumn`; default disesuaikan ke 12 px.
- `app/Models/AppSetting.php`
  - `font_size_nota` ditambahkan ke fillable.
  - `current()` memakai `Schema::hasColumn()` untuk `qris_path` dan `font_size_nota`, sehingga halaman pengaturan tidak 500 bila kolom belum termigrasi.
- `app/Http/Controllers/SettingAplikasiController.php`
  - Validasi `font_size_nota` (11,12,13,14,15).
  - `update()` menyimpan `font_size_nota` hanya bila kolom tersedia (guard migrasi).
  - `previewNota()` membaca query `fontsize`, sanitasi footer, dan memakai data contoh statis.
- `resources/views/pengaturan/aplikasi.blade.php`
  - Dropdown Ukuran Font Nota pada tab Nota.
  - Preview mengirim parameter `fontsize`.
  - Lebar iframe continuous diset 240 mm (24 cm), bukan 190 mm.
- `resources/views/kasir/print_nota.blade.php`
  - Semua teks nota memakai satu ukuran font dari setting (`$fontSizeNota`).
  - Default 12 px, `line-height: 1.3`.
  - Baris harga tier memakai `!empty($item->harga_tier)` supaya preview yang tidak mengirim field itu tidak memicu `ErrorException`.
  - Continuous form: padding rincian barang lebih lebar; lebih lebar lagi bila hanya 1 item (`nota--single`).
- `resources/views/partials/print-style.blade.php`
  - Continuous form memakai `@page size: 240mm 140mm` (24 x 14 cm) dan `.sheet max-width: 240mm`.
- `resources/views/partials/spk-print-style.blade.php`
  - Semua `font-size` dinormalisasi ke 13px agar SPK thermal tidak memakai ukuran font berbeda.

## Validasi staging terisolasi

- PASS — `php artisan migrate --force` pada DB sintetis 3307 (`percetakan_erp_testing`).
- PASS — `php artisan view:clear && php artisan view:cache`.
- PASS — `php -l` pada controller, model, dan view yang diubah.
- PASS — `git diff --check`.
- PASS — `GET /pengaturan-aplikasi/preview-nota` HTTP 200 untuk format `continuous`, `thermal`, dan `a4`; tidak ada `Undefined property`, `SQLSTATE`, `Whoops`, atau `ErrorException`.
- PASS — preview continuous mengandung `240mm` dan `line-height: 1.3`.
- PASS — `POST /pengaturan-aplikasi` HTTP 200 dengan `font_size_nota=12`; nilai tersimpan dan dropdown menampilkan `12 px selected`.
- PASS — `JerseyOrderHttpTest` 15/15 dan filter `Jersey` 101/101 (dari commit sebelumnya pada branch ini).

## Catatan staging

Server 8006 masih mengarah ke worktree lama `grafikaorionV2-kelola-kas`, jadi bukan source branch ini. Server 8007 yang dibuat singkat tanpa sengaja jatuh ke DB default `grafikaorionv2` karena env override tidak terbawa; server itu sudah dihentikan. Verifikasi final memakai server 8008 dengan router yang men-set env DB eksplisit ke `127.0.0.1:3307` / `percetakan_erp_testing`.

## Keselamatan

- File produksi, `.env`, `oriondb`, kredensial, sertifikat, backup: TIDAK DISENTUH.
- Merge/deploy: TIDAK DILAKUKAN.
- Perubahan hanya pada view, controller, model, dan migration.
