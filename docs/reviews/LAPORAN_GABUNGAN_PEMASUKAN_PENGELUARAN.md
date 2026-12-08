# Laporan Pemasukan & Pengeluaran Digabung Satu Halaman

Tanggal: 8 Desember 2026
Branch: `feat/fls280-finishing-v2`
Lingkungan uji: Laravel + DB sintetis `percetakan_erp_audit_fix_testing`
(MariaDB port 3307). Produksi tidak disentuh, tidak ada migration/seed baru.

## Permintaan

"Bisakah kita jadikan satu laporan pemasukan dan laporan pengeluaran?"

Sebelumnya dua halaman terpisah (menu 68 dan 69): pemasukan penjualan per
hari, dan pengeluaran kas tak terduga. Untuk membaca kondisi uang pada satu
rentang tanggal, pemilik harus membuka dua halaman dan membandingkan sendiri.

## Yang dibuat

Satu halaman baru: **Laporan Pemasukan & Pengeluaran**
(`GET /laporan/pemasukan-pengeluaran`, nama route
`laporan.pemasukan-pengeluaran`).

Isi satu lembar:

1. **Kartu ringkasan** - Cash, Transfer + QRIS, Debit, Total Pemasukan,
   Pengeluaran Kas Tak Terduga, dan Selisih (Masuk - Keluar).
2. **Tabel Pemasukan per Hari** - kolom Tanggal, Cash, Transfer + QRIS,
   Debit, Total + baris total (persis perhitungan halaman Pemasukan).
3. **Tabel Detail Pengeluaran Kas Tak Terduga** - Waktu, Keterangan, Oleh,
   Nominal + baris total (persis perhitungan halaman Pengeluaran).
4. **Satu kali cetak** - satu kop laporan, satu tabel resume (semua angka),
   dan dua tabel cetak. Tombol Cetak memakai `cetakLaporanPenuh()` yang sama
   dengan laporan lain.

Scope data TIDAK berubah, hanya disatukan:

- Pemasukan: `pembayaran_riwayat` metode Tunai / Transfer / QRIS BRI / Debit;
  Deposit, baris void, dan nota dibatalkan tetap dikecualikan.
- Pengeluaran: hanya `kas_manual` Keluar bertanda jurnal `KAS-MANUAL-{id}`;
  setoran/pengurangan laci closing, deposit, kas masuk, dan kas kurang tetap
  dikecualikan.

## Navigasi

- Sidebar dan panel premium sekarang punya **satu** menu
  "Laporan Pemasukan & Pengeluaran" (tampil bila role punya menu 68 atau 69).
- Halaman lama tetap ada dan tetap berfungsi untuk yang membutuhkannya; dari
  halaman gabungan ada tautan "Hanya Pemasukan" / "Hanya Pengeluaran".
- Aturan akses: `laporan/pemasukan-pengeluaran => [68, 69]` di
  `config/menu_access.php` (boleh dibuka pemegang salah satu izin).

## Hak akses per bagian (bukan sekadar disembunyikan)

Controller hanya MENGISI bagian yang diizinkan:

- pemegang menu 68 -> `harian` + total pemasukan dihitung; bagian
  pengeluaran tidak dikirim ke view sama sekali (tanpa query);
- pemegang menu 69 -> sebaliknya;
- pemegang keduanya -> semua + Selisih;
- role tanpa 68 dan 69 -> 403 dari `CheckMenuAccess` (fail closed).

Diuji lewat `assertViewMissing('totalPengeluaran')` untuk role yang hanya
punya izin pemasukan, jadi angkanya benar-benar tidak ada di respons.

## Perubahan file

| File | Isi |
| --- | --- |
| `app/Http/Controllers/LaporanController.php` | query dipindah ke `dataPemasukan()` / `dataPengeluaran()` (dipakai halaman lama & gabungan), method baru `pemasukanPengeluaran()` dengan penjagaan izin per bagian |
| `resources/views/laporan/pemasukan-pengeluaran.blade.php` | halaman gabungan + resume cetak |
| `routes/web.php` | route `laporan.pemasukan-pengeluaran` |
| `config/menu_access.php` | peta akses route baru `[68, 69]` |
| `resources/views/layouts/app.blade.php` | sidebar: dua entri menjadi satu |
| `resources/views/layouts/_premium-bar.blade.php` | panel premium: dua entri menjadi satu |
| `tests/Feature/LaporanPemasukanPengeluaranTest.php` | 3 tes baru (gabungan, izin per bagian, 403) + penyesuaian tes menu |

Tidak ada perubahan: model, jurnal, stok, perhitungan transaksi, migration,
PWA/service worker, atau tampilan halaman lama.

## Validasi

| Pemeriksaan | Hasil |
| --- | --- |
| `php -l` controller | PASS |
| `LaporanPemasukanPengeluaranTest` (9 tes, 64 asersi) | PASS |
| Tes laporan terkait (CetakSeragam, PrintLaporanTabel, CetakLaporanSenada, SinkronJurnal, GerbangClosing; 39 tes, 172 asersi) | PASS (1 deprecation PHPUnit lama) |

Angka yang diuji: pemasukan Tunai 50.000 + QRIS 25.000 (Deposit 10.000
dikecualikan), pengeluaran tak terduga 12.000 -> Selisih 63.000.

## Batas pengujian (jujur)

- **NOT TESTED**: tampilan browser langsung halaman baru. Tidak ada instance
  aplikasi sintetis yang aman dijalankan terhadap DB (aturan proyek: tanpa
  `artisan serve`/migration ke DB mana pun); halaman dirender di tes HTTP
  (Blade compile + komponen `x-table`, `x-laporan.resume-table`,
  `x-laporan.print-table` benar-benar dipanggil).
- **NOT TESTED**: cetak fisik halaman baru dan pengukuran kertas (pola cetak
  sama dengan laporan lain yang sudah diuji; komponen cetak yang dipakai
  identik).
- Data produksi tidak dibaca. Tidak ada perubahan pada menu di DB; menu 68/69
  tetap dipakai sebagai penanda izin, judulnya di sidebar digabung.
