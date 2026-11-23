# Thumbnail default gelap di input pembayaran

Tanggal: 23 November 2026
Permintaan pemilik: masih menemukan gambar hitam/gelap di halaman input pembayaran Kasir.

## Temuan

Perbaikan thumbnail default sebelumnya hanya masuk ke `resources/views/penjualan/create.blade.php`
(input pesanan). Halaman pembayaran dan dua jalur lain punya blok tampil thumbnail sendiri,
jadi tidak ikut tersentuh.

Riwayat sumbernya: sebelum commit `d7537f39`, `kasir/form_pembayaran.blade.php` menyematkan
`<img src="{{ asset('storage/default-thumbnail.png') }}">` secara hardcode untuk berkas
non-gambar. PNG itu berupa placeholder gelap, bukan acuan desain. Hardcode sudah dihapus,
tetapi data lama yang menyimpan path `.../default-thumbnail.png` di kolom `thumbnail`
tetap terbaca sebagai PNG oleh `BerkasDesain::bisaDitampilkan()` dan dirender sebagai
`<img>` — itulah blok hitam yang masih muncul.

`default-thumbnail.png` juga tidak ditulis ke database oleh kode upload saat ini
(`PenjualanController::uploadThumbnail` menyimpan path hasil unggah asli), jadi ini
murni kasus data historis, bukan perilaku upload baru.

## Perubahan

Tiga view kini menolak path `default-thumbnail` sebelum memutuskan memakai `<img>`:

| File | Jalur |
|---|---|
| `resources/views/kasir/form_pembayaran.blade.php` | daftar item pada input pembayaran |
| `resources/views/penjualan/show.blade.php` | detail penjualan |
| `resources/views/spk/print-lengkap.blade.php` | hero SPK cetak |

Syarat `<img>` sekarang: `bisaDitampilkan(path) && ! str_contains(path, 'default-thumbnail')`.
Selain itu, `<x-thumb-berkas>` menerima `:ext="'DESAIN'"` untuk path placeholder lama,
supaya lencananya menjelaskan format berkas asli, bukan `PNG` yang menyesatkan.

Tidak ada `id`, `name`, `form action`, handler JS, route, controller, atau data yang diubah.
File PNG di `public/storage/` dan `storage/app/public/` sengaja dibiarkan (aset di luar scope).

## Validasi

- PASS: `git diff --check` bersih.
- PASS: 208 file Blade berhasil di-compile dan lolos `php -l` (0 gagal).
- PASS: komponen `thumb-berkas` memang mendeklarasikan prop `ext` (`resources/views/components/thumb-berkas.blade.php:3`).
- NOT TESTED: render ERP asli / screenshot. Tidak ada sesi login atau DB uji sintetis yang tersedia.
- CATATAN: jika gambar hitam berasal dari file gambar asli yang memang gelap (bukan path
  `default-thumbnail`), perubahan ini tidak mengubahnya — perlu konfirmasi path atau screenshot
  dari operator untuk membedakan kedua kasus.

## Validasi tambahan yang sempat gagal dan sudah diperbaiki

Saat pertama kali diedit, pemakaian `@php($var = ...)` inline tidak didukung oleh versi Blade
yang terpasang dan menyebabkan parse error di `kasir/form_pembayaran.blade.php`. Seluruh
pemakaian sudah diganti ekspresi `str_contains(...)` langsung; lint akhir 0 gagal.
