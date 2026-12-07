# Pemakaian Sublime: Input m² / Panjang × Lebar dan Koreksi

Tanggal: 7 Desember 2026
Branch: `feat/fls280-finishing-v2`
Database uji: MariaDB 10.4.32 port **3307**, `percetakan_erp_audit_fix_testing`
(sintetis). Tidak menyentuh `oriondb`, `.env`, atau instalasi produksi.

## Masalah yang dilaporkan

Pemakaian Sublime Paper dan Tinta Sublime dicatat dalam **roll/liter**, padahal
operator produksi mengukur kertas sublim dalam **meter persegi** (panjang ×
lebar) atau langsung m². Akibatnya operator harus membagi sendiri dengan
konversi roll, rawan salah, dan salah input tidak bisa diperbaiki tanpa
mengubah stok secara manual.

## Perubahan

| Berkas | Perubahan |
| --- | --- |
| `database/migrations/2026_12_07_120000_jersey_sublime_usage_dimensi.php` (baru) | Kolom additive `panjang_m`, `lebar_m`, `luas_m2`, `luas_estimasi_m2` di `jersey_sublime_usage`. Aman dijalankan berulang (`hasColumn`) dan tidak menyentuh kolom `qty` lama. |
| `app/Http/Controllers/Jersey/JerseyOrderController.php` | `storeSublimeUsage` menerima dimensi/m²/qty; `updateSublimeUsage` (baru) untuk koreksi; helper `hitungSublime()` mengubah input jadi qty satuan stok. |
| `routes/web.php` | `PUT /jersey/{order}/sublime-usage/{usage}` → `jersey.orders.sublime-usage.update`. |
| `app/Services/JerseySublimeStokService.php` | `catatUsage()` menyimpan dimensi dan ikut memotong stok bila order sudah diproses; `perbaruiUsage()` (baru) mengoreksi baris dan menyesuaikan stok/snapshot/HPP hanya atas **selisih** qty. |
| `resources/views/jersey/orders/show.blade.php` | Form catat memakai panjang/lebar/luas/qty; tabel menampilkan kolom Input (m²); form "Edit pemakaian" per baris. |
| `tests/Feature/JerseySublimeDimensiTest.php` (baru) | 8 test: konversi, input m², tinta non-roll, input kosong, edit sebelum & sesudah potong stok (dua arah), tampilan form. |

## Aturan konversi

- Bahan dengan `satuan_stok = roll` (SUBLIME PAPER):
  - `panjang_m × lebar_m` → luas m², lalu `qty roll = luas ÷ nilai_konversi`.
  - `luas_m2` langsung → `qty roll = luas ÷ nilai_konversi`.
  - `qty` roll → luas diturunkan `qty × nilai_konversi` (kompatibilitas input lama).
  - Bahan roll tanpa `nilai_konversi` ditolak dengan pesan yang menyebut Master Bahan.
- Bahan non-roll (TINTA SUBLIME, liter): `qty` dipakai apa adanya; dimensi diabaikan.
- Estimasi memakai aturan yang sama (`luas_estimasi_m2` ⇄ `qty_estimasi`).

Contoh: 2 m × 3 m = 6 m² → 6 ÷ 160 = **0,0375 roll**.

## Koreksi (edit)

- Bahan pada baris tidak bisa diganti; salah bahan = hapus lalu catat ulang.
- Bila order **belum** memotong stok (belum ada snapshot `jersey_sublime_potong_stok`),
  edit hanya mengubah baris.
- Bila **sudah** dipotong: selisih qty langsung diterapkan —
  - qty naik → potong tambahan, `kartu_stok` OUT, snapshot qty/biaya naik, jurnal HPP selisih;
  - qty turun → stok dikembalikan, `kartu_stok` IN, snapshot turun, jurnal HPP dibalik.
- Form edit hanya menampilkan field sumber: baris roll menampilkan panjang/lebar
  (atau luas bila itu sumbernya), baris tinta menampilkan qty. Field turunan
  tidak dikirim, supaya koreksi qty tidak tertimpa nilai luas lama.

## Verifikasi

```
php vendor/bin/phpunit tests/Feature/JerseySublimeDimensiTest.php \
  tests/Feature/JerseySublimeStokTest.php tests/Feature/JerseySpkCetakTest.php
OK (24 tests, 213 assertions)
```

Suite penuh (MariaDB 10.4, berurutan agar `RefreshDatabase` tidak bertabrakan):

```
php artisan test
Tests: 116 skipped, 1678 passed (7847 assertions) — 390 detik
```

Kasus yang diuji matematis: 6 m² → 0,0375 roll; 80 m² → 0,5 roll; 160 m² → 1
roll; koreksi 1 → 0,5 → 2 roll menyesuaikan stok 99 → 99,5 → 98, snapshot
biaya 500 → 250 → 1000, dan HPP total 1000.

## Kompatibilitas

- Migration additive; instalasi yang belum menjalankannya tetap mencatat qty
  seperti sebelumnya (service memeriksa `Schema::hasColumn`).
- Backend bisnis lain (kain jersey `JerseyStokService::potong()`, HPP kain,
  laporan) tidak diubah.
- Tidak ada perubahan tampilan desktop di luar kartu Sublime; halaman lain
  tidak tersentuh. Aturan mobile CSS tidak berubah.

## Yang belum diuji

- Pemotongan stok nyata pada order produksi dengan banyak baris bersamaan —
  **NOT TESTED** (hanya data sintetis).
- Bahan roll tanpa `nilai_konversi` di data produksi — perilaku sudah ditolak
  dengan pesan, tetapi data asli belum diperiksa (**NOT TESTED**).
- Tampilan cetak SPK yang memuat catatan sublime — tidak berubah pada ronde ini.
