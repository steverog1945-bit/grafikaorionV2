# Perbaikan Input Nomor HP/WA saat Menambah Konsumen

Status: **DIPERBAIKI & TERUJI — BELUM DI-MERGE/DEPLOY**
Tanggal: 3 Desember 2026
Branch: `feat/fls280-finishing-v2`
Database uji: `percetakan_erp_finishing_v2_testing` (MySQL 3307, sintetis)

## 1. Masalah

Di halaman Input Pesanan (`/penjualan/kasir`), modal **Daftar Konsumen Baru**
menyimpan nama dan golongan, tetapi nomor HP/WA sering tidak tersimpan utuh.
Operator harus membuka Master Konsumen dan mengedit ulang untuk menambahkan
nomor.

## 2. Akar masalah

Modal di `resources/views/penjualan/create.blade.php` memakai:

```blade
<x-form.input type="number" id="new_hp" placeholder="0812xxxx" />
```

Input `type="number"` membuang karakter yang bukan angka. Nomor yang lazim
diketik operator (`+62 812-1705-855`, `0812-3456-7890`, atau nomor dengan
spasi) terpotong pada spasi/tanda hubung pertama. Contoh data di database
lokal `grafikaorionv2`: ada konsumen dengan `telepon = '+62'` dan `telepon =
'62'`, bukan nomor lengkap.

Modal serupa di `penjualan-barang/create.blade.php` sudah memakai
`type="text" inputmode="tel"`, jadi tidak terkena masalah ini.

## 3. Perbaikan

1. `resources/views/penjualan/create.blade.php`
   - Input nomor diubah menjadi `type="text"`, `inputmode="tel"`,
     `maxlength="20"`, `autocomplete="off"`.
   - `saveKonsumen()` melakukan `trim()` pada nama/nomor.
   - Nomor boleh kosong; bila diisi, minimal 8 digit angka. Ini mencegah
     tersimpannya potongan seperti `+62` saja.
2. `app/Http/Controllers/KonsumenController.php` (`storeAjax`)
   - Nomor di-`trim()` sekali, dipakai untuk cek duplikat dan penyimpanan.
   - Nomor kosong konsisten disimpan sebagai `'-'` (sebelumnya cek duplikat
     membandingkan string kosong sementara data disimpan `'-'`).

Tidak ada perubahan route, model, RBAC, atau alur transaksi.

## 4. Bukti uji

Test baru di `tests/Feature/KonsumenStoreAjaxTest.php`:

- `test_telepon_dengan_spasi_dan_tanda_baca_tersimpan_utuh`
  — `+62 812-1705-855` tersimpan persis, baik di response JSON maupun database.
- `test_telepon_kosong_disimpan_sebagai_strip`
  — nomor kosong tersimpan `'-'` dan response konsisten.

Hasil:

```
php vendor/bin/phpunit --filter='KonsumenStoreAjaxTest'
Tests: 10, Assertions: 38 — OK
```

`php -l` controller dan test, `php artisan view:cache`, serta `git diff --check`
juga PASS.

## 5. Keterbatasan

- Uji live UI pada aplikasi V2 lokal tidak dijalankan karena kredensial login
  tidak tersedia untuk agen ini; endpoint diuji lewat feature test dan
  perilaku input dibuktikan dari data `konsumen` yang sudah ada.
- Data konsumen lama yang sudah terlanjur tersimpan sebagai `+62`/`62` tidak
  diubah otomatis; perbaikan hanya mencegah kejadian baru. Koreksi data lama
  adalah keputusan owner/operator.

## 6. Keselamatan

- Tidak ada akses `.env`, `oriondb`, atau server produksi.
- Tidak merge/deploy.
