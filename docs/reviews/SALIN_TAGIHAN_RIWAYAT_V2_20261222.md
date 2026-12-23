# Salin Tagihan di Riwayat Penjualan (V2, 22 Desember 2026)

Branch: `feat/fls280-finishing-v2` · Diuji di worktree staging (`test/copy-tagihan`, DB sintetis 3307) sebelum diterapkan ke V2. Dirapikan 23 Des 2026 (lihat bagian Perapian).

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
  - **kolom Aksi kini ikon saja** (Lihat, Cetak, Salin, Edit, Tambah Item) dengan `title` + `aria-label`, target sentuh 44x44 px (`w-11 h-11`), karena label teks membuat kolom terlalu lebar.
- `tests/Feature/SalinTagihanRiwayatTest.php` - 5 tes.

## Format yang bisa diatur Administrator

Placeholder: `{nota}` `{tanggal}` `{konsumen}` `{total}` `{terbayar}` `{sisa}` `{status}` `{rekening}`.
Baris yang memuat placeholder bernilai kosong otomatis dihilangkan (mis. baris DP pada nota yang belum dibayar). Bila baris yang hilang berada tepat di bawah judul bagian (mis. `Transfer ke:`), judulnya ikut dibuang agar tidak menggantung tanpa isi. Kosong = format bawaan:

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

## Perapian (23 Desember 2026)

- `resources/views/penjualan/riwayat.blade.php`: ikon aksi diperbesar ke 44x44 px; umpan balik gagal salin (ikon silang, merah, `aria-label` "Gagal menyalin tagihan" dengan tooltip petunjuk salin manual, pulih otomatis); judul bagian yang yatim ikut dibuang saat placeholder-nya kosong; timer umpan balik dibersihkan bila tombol diklik lagi.
- `resources/views/pengaturan/aplikasi.blade.php`: peringatan tampil bila kolom `format_salin_tagihan` belum ada di database, jadi admin tidak mengira isian tersimpan padahal belum.
- `docs/reviews/JASA_JAHIT_NOTA_TERCATAT_STAGING_20261222.md`: status basi "belum diterapkan ke V2" diperbarui menjadi sudah diterapkan di `9390b798`.
- Folder demo `storage/app/public/tagihan-demo/` dibersihkan dari storage V2 (salinan demo tetap di folder sementara di luar repo).

## Validasi

- PASS `php -l` seluruh file PHP yang berubah; `git diff --check`.
- PASS `php artisan view:cache` di staging (semua Blade) lalu `view:clear`.
- PASS PHPUnit staging: `SalinTagihanRiwayatTest` 5 tes / 23 assertion; regresi 80 tes / 333 assertion (QueryCount, DateValidation, PenjualanSusulanMode, EditNotaSelisih, NotaKoreksiCetak, DesainInputDanCetakNota, CatatanAwalRegresi, JasaJahitNotaTercatat, LogoSidebar, PengaturanQrisUpload) - semua assertion lolos (1 PHPUnit deprecation dari suite lama, bukan dari fitur ini).
- PASS uji browser nyata (Playwright + Edge, server PHP staging + CSRF + DB sintetis):
  - kolom Aksi tanpa teks, semua kontrol 44x44 px,
  - salin nota DP dengan 2 rekening tetap memuat "Transfer ke:" dan daftar rekening,
  - template dengan rekening kosong tidak menyisakan judul "Transfer ke:" atau baris kosong ganda,
  - simulasi gagal salin total menampilkan status gagal (ikon silang, aria-label, tooltip) lalu pulih,
  - sebelumnya juga diuji: nota belum bayar/LUNAS, fallback `execCommand` http LAN, ubah format lewat UI.
- Screenshot demo saat audit disimpan sementara di luar repo dan tidak di-commit; folder `storage/app/public/tagihan-demo/` sudah dihapus.
- NOT TESTED: pemakaian di browser produksi; pemicu 419 produksi (lihat laporan 419).

## Catatan operasional

- Server perlu `php artisan migrate --force` untuk kolom baru. Sebelum migrasi, fitur tetap jalan dengan format bawaan dan halaman Pengaturan menampilkan peringatan bahwa isian belum tersimpan sampai migrasi dijalankan (guard `hasColumn`).
- Tombol dibungkus `@bolehHarga`. Operator Desain bawaannya tidak boleh melihat harga; bila role itu perlu memakai fitur ini, keputusan pemberian hak ada di owner (Pengaturan Hak Akses).
