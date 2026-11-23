# Status Pembayaran pada Cetak SPK Thermal - V2

Tanggal: 23 November 2026  
Lokasi: `grafikaorionV2`, branch `sync/xampp-hybrid-t4a-20261116`.  
HEAD sebelum perubahan: `baa57ad1457d7b439fc87ffeca7eef4db3eb56f9`.

## Permintaan

Tambah status pembayaran pada cetak thermal SPK. Perubahan diterapkan ke V2, bukan ke `C:\xampp\htdocs\grafikaorion`.

## Perubahan sumber

- `app/Http/Controllers/SpkController.php`: menambahkan import `StatusPembayaran`, menghitung `$statusBayarCetak` dari `pembayaran_riwayat` dengan `voided_at` dikecualikan, lalu meneruskannya ke view cetak.
- `resources/views/spk/_spk-sheet.blade.php`: menambah baris `Status Bayar` tepat di bawah baris `Status` produksi.

Partial `_spk-sheet` hanya dipakai oleh `spk.print`, jadi `print-semua` dan `print-lengkap` tidak terkena perubahan ini.

Status dihitung ulang karena `transaksi.status_pembayaran` adalah kolom salinan yang bisa tertinggal saat pembayaran masuk lewat jalur lain. Aturan memakai `StatusPembayaran::dari()`, sama dengan nota kasir dan Monitoring Kasir.

## Validasi

- PASS: `php -l` pada `SpkController.php` dan `_spk-sheet.blade.php`.
- PASS: diff hanya menyentuh dua file sumber di atas. File untracked milik user tidak disentuh.
- PASS: uji fungsional dilakukan lebih dulu di `grafikaorion-staging` dengan SQLite sintetis. Nota `UJI-SPK-BELUM-001`, `UJI-SPK-DP-001`, `UJI-SPK-LUNAS-001` berturut-turut menampilkan `BELUM BAYAR`, `DP`, `LUNAS` pada `/spk/{id}/print/thermal`. Format `a4` dan `lengkap` tetap HTTP 200.
- NOT TESTED: runtime V2 tidak dijalankan karena `.env` dan database tidak diakses sesuai batas mutlak proyek. Verifikasi V2 hanya syntax dan inspeksi sumber.
- NOT TESTED: cetak fisik thermal/A4.

## Catatan

- Daftar SPK V2 masih membaca `status_pembayaran` dari kolom salinan. Tidak diubah dalam task ini agar scope tetap pada cetak SPK.
- Tidak ada merge, deploy, push, atau akses ke produksi lama.
