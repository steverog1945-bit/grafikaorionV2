# Salin Tagihan di Riwayat Penjualan (V2, 22 Desember 2026)

Branch: `feat/fls280-finishing-v2` · Diuji di worktree staging (`test/copy-tagihan`, DB sintetis 3307) sebelum diterapkan ke V2.

## Tujuan

Operator mengirim ringkasan tagihan ke konsumen (WhatsApp, dsb.) langsung dari baris Riwayat Nota. Isi: nomor nota, tanggal pesan, nama konsumen, total tagihan, DP/terbayar dan sisa (atau LUNAS), serta rekening transfer dari Master Bank. Susunan teks dapat diubah Administrator tanpa deploy.

## Perubahan

- `app/Http/Controllers/PenjualanController.php` - `riwayat()` mengirim `$bankPerusahaan` dan `$formatTagihan`.
- `app/Http/Controllers/SettingAplikasiController.php` - validasi & simpan `format_salin_tagihan` (dengan guard `Schema::hasColumn`).
- `app/Models/AppSetting.php` - `FORMAT_SALIN_TAGIHAN_DEFAULT`, `formatSalinTagihan()`, kolom baru di `$fillable`/`current()`.
- `database/migrations/2026_12_22_100000_add_format_salin_tagihan_to_app_settings.php` - kolom `app_settings.format_salin_tagihan` (TEXT nullable).
- `resources/views/pengaturan/aplikasi.blade.php` - isian "Format Salin Tagihan (Riwayat Nota)" di tab Nota.
- `resources/views/penjualan/riwayat.blade.php`:
  - tombol **Salin** per baris (disembunyikan untuk nota `Dibatalkan` dan role tanpa hak lihat harga),
  - teks disusun dari template + placeholder, disalin lewat Clipboard API atau cadangan textarea + `execCommand('copy')` untuk akses http:// LAN,
  - **kolom Aksi kini ikon saja** (Lihat, Cetak, Salin, Edit, Tambah Item) dengan `title` + `aria-label`, karena label teks membuat kolom terlalu lebar.
- `tests/Feature/SalinTagihanRiwayatTest.php` - 5 tes.

## Format yang bisa diatur Administrator

Placeholder: `{nota}` `{tanggal}` `{konsumen}` `{total}` `{terbayar}` `{sisa}` `{status}` `{rekening}`.
Baris yang memuat placeholder bernilai kosong otomatis dihilangkan (mis. baris DP pada nota yang belum dibayar). Kosong = format bawaan:

```
*TAGIHAN PEMBAYARAN - ORION GRAFIKA*
No. Nota : {nota}
Tanggal  : {tanggal}
Konsumen : {konsumen}
Total    : {total}
Sudah dibayar: {terbayar}
Sisa tagihan : {sisa}
{status}

Transfer ke:
{rekening}
```

## Validasi

- PASS `php -l` seluruh file PHP yang berubah; `git diff --check`.
- PASS `php artisan view:cache` di staging (semua Blade, termasuk dua view yang diubah) lalu `view:clear`.
- PASS PHPUnit staging: `SalinTagihanRiwayatTest` 5 tes / 23 assertion; regresi 80 tes / 333 assertion (QueryCount, DateValidation, PenjualanSusulanMode, EditNotaSelisih, NotaKoreksiCetak, DesainInputDanCetakNota, CatatanAwalRegresi, JasaJahitNotaTercatat, LogoSidebar, PengaturanQrisUpload) - semua lolos.
- PASS uji browser nyata (Playwright + Edge, server PHP staging + CSRF + DB sintetis):
  - kolom Aksi tanpa teks (5 kontrol ikon pada baris),
  - salin nota DP, nota belum bayar (baris DP/sisa hilang otomatis), dan LUNAS,
  - format diubah lewat halaman Pengaturan Aplikasi (UI) lalu teks salinan mengikuti format baru,
  - fallback `execCommand` (akses http LAN) menghasilkan teks yang sama.
- Screenshot: `storage/app/public/tagihan-demo/riwayat-ikon.png`, `pengaturan-format.png`, `baris-dp-tersalin.png` (folder storage, tidak ikut git).
- NOT TESTED: pemakaian di browser produksi; pemicu 419 produksi (lihat laporan 419).

## Catatan operasional

- Server perlu `php artisan migrate --force` untuk kolom baru. Sebelum migrasi, fitur tetap jalan dengan format bawaan (isian pengaturan diabaikan diam-diam, bukan error) berkat guard `hasColumn`.
- Tombol dibungkus `@bolehHarga`. Operator Desain bawaannya tidak boleh melihat harga; bila role itu perlu memakai fitur ini, keputusan pemberian hak ada di owner (Pengaturan Hak Akses).
