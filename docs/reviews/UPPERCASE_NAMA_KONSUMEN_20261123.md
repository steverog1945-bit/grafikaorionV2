# Nama konsumen uppercase di semua tampilan

Tanggal: 23 November 2026
Keputusan pemilik: **tampilan saja**, **semua halaman**. Data di DB sengaja tidak diubah.

## Yang dilakukan

- 40 file Blade diubah. Semua penyebutan nama konsumen yang tampil ke pengguna dibungkus
  `mb_strtoupper((string) (...))` (untuk ekspresi PHP di Blade) atau
  `String(x.nama_konsumen ?? '').toUpperCase()` (untuk baris yang dirender JS).
- Cakupan: dashboard, kasir (form pembayaran, kelola kas, monitoring, waiting list, nota cetak),
  penjualan (create/edit approval/riwayat/show), SPK & cetak SPK, Jersey (order, keuangan, cetak),
  laporan (order, job costing, HPP-related, piutang, biaya desain, kebocoran tagihan, produksi, order Jersey),
  collecting, produksi, monitoring cetak, konsumen deposit/timeline, berkas order, publik lacak nota,
  quotation, dan master konsumen (termasuk monogram, daftar "nama serupa", dan konfirmasi hapus).
- Atribut yang dipakai mesin **tidak** diubah: `value`, `data-nama`, `data-telp`, `data-gol`,
  `name`, `action`, `onclick` handler (kecuali argumen tampilan nama pada konfirmasi hapus),
  payload AJAX, dan input pencarian `nama_konsumen`. Pencarian tetap case-insensitive seperti sebelumnya.

## Yang sengaja tidak diubah

- Kolom/kolom di DB (`konsumen.nama_konsumen`, `transaksi.nama_konsumen`, dll.).
- Field input pencarian (mis. `collecting/index.blade.php` `name="nama_konsumen"`), supaya perilaku filter tidak berubah.
- Data payload JS `nama_konsumen: nama` di `penjualan/create.blade.php` dan `penjualan-barang/create.blade.php`.
- Logika bisnis, route, controller, model, migrasi, RBAC, API, service worker.

## Validasi

- PASS: `git diff --check` bersih.
- PASS: 62 ekspresi `mb_strtoupper` di Blade lolos `php -l` sebagai ekspresi PHP.
- PASS: semua **208 file Blade** di-compile dengan `BladeCompiler` lalu hasil kompilasinya lolos `php -l` (0 gagal).
- PASS: audit ulang — tidak ada lagi `{{ $var->nama_konsumen }}` yang tampil tanpa uppercase, kecuali atribut data/payload yang memang dikecualikan.
- NOT TESTED: render ERP asli (tidak ada sesi login / DB uji aktif).
- BLOCKED: akses DB produksi dilarang; tidak ada lingkungan sintetis aktif.

## Risiko

- `mb_strtoupper` memakai encoding internal PHP (UTF-8 di aplikasi ini). Nama dengan karakter non-ASCII tetap terbaca.
- Monogram memakai `substr(..., 0, 1)` seperti sebelumnya; hanya hurufnya yang di-uppercase.
- Karena ini tampilan saja, kontrol duplikat nama di DB masih membedakan huruf besar/kecil. Jika pemilik
  mau "tidak ada pembeda besar kecil" juga di data/pencarian, itu butuh keputusan dan GO terpisah.
