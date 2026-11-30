# UI Nota Thermal: ukuran font dapat diubah dari Pengaturan Aplikasi

## Status

SELESAI untuk implementasi yang diminta. Tidak ada perubahan business logic, transaksi, stok, jurnal, route, atau RBAC. Perubahan hanya menambah pengaturan tampilan nota.

## Perubahan

- `database/migrations/2026_11_30_120000_add_font_size_nota_to_app_settings.php`
  - Menambah kolom `font_size_nota` (default 13) dengan guard `hasColumn`.
- `app/Models/AppSetting.php`
  - `font_size_nota` ditambahkan ke fillable dan query fallback.
- `app/Http/Controllers/SettingAplikasiController.php`
  - Validasi `font_size_nota` (11,12,13,14,15).
  - `update()` menyimpan nilai.
  - `previewNota()` membaca query `fontsize` dan meneruskannya ke view.
- `resources/views/pengaturan/aplikasi.blade.php`
  - Dropdown Ukuran Font Nota pada tab Nota.
  - Preview mengirim parameter `fontsize`.
- `resources/views/kasir/print_nota.blade.php`
  - Semua teks nota memakai satu ukuran font dari setting (`$fontSizeNota`).
  - Ukuran font khusus (11px/12px) dinormalisasi ke `inherit`.
- `resources/views/partials/spk-print-style.blade.php`
  - Semua `font-size` dinormalisasi ke 13px agar SPK thermal tidak memakai ukuran font berbeda.

## Validasi

- PASS — `php artisan migrate --force` pada DB sintetis 3307 (termasuk migration font size).
- PASS — `php artisan view:clear && view:cache`.
- PASS — `php -l` pada controller dan model.
- PASS — `git diff --check`.
- NOT TESTED — browser visual setelah perubahan ini pada run ini.

## Keselamatan

- Produksi, `.env`, `oriondb`, kredensial, sertifikat, backup: TIDAK DISENTUH.
- Merge/deploy: TIDAK DILAKUKAN.
- Perubahan hanya pada view, controller, model, dan migration.
