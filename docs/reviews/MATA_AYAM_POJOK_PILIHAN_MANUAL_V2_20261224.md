# Mata Ayam Pojok (Standar) FLS280 — Pilihan Manual (Hapus Auto-Inject)

Tanggal: 24 Desember 2026
Branch: `feat/fls280-finishing-v2`
Status: perubahan lokal V2 siap; eksekusi migrasi data di DB lokal oleh operator.
Keputusan owner: opsi **C** — hilangkan auto-inject sepenuhnya, jadikan
`Mata Ayam Pojok (Standar)` pilihan manual.

## Masalah sebelumnya

`PenjualanCheckoutService::validasiItems()` selalu menyuntikkan finishing
`Mata Ayam Pojok (Standar)` untuk semua produk ber-`kelompok_minimum = FLS280`,
tanpa melihat apakah operator sudah memilih finishing lain. Qty yang dipotong
dari stok mata ayam = `qty_otomatis_per_unit (4) × qty_input`.

Akibatnya:
- Operator memilih finishing lain (slobokan, potong press, dll.) tetap mendapat
  baris `Mata Ayam Pojok (Standar)` 4 pcs/unit.
- Memilih `Mata Ayam Tambahan` menghasilkan dua baris sekaligus (4 pojok
  otomatis + qty tambahan), sehingga pemakaian stok mata ayam jauh lebih besar
  dari yang diinput operator.
- Baris otomatis tidak terlihat di keranjang sebelum nota disimpan.

## Perubahan

| File | Perubahan |
|---|---|
| `app/Services/PenjualanCheckoutService.php` | Hapus prefetch finishing otomatis dan seluruh blok penyuntikan `autoKelompok`; batas 5 finishing sekarang murni dari daftar yang dipilih operator. |
| `database/seeders/Fls280FinishingSeeder.php` | Baris `Mata Ayam Pojok (Standar)` diset `otomatis_kelompok = null`, `qty_otomatis_per_unit = 0`, keterangan menjadi pilihan manual. |
| `database/migrations/2026_12_24_110000_mata_ayam_pojok_pilihan_manual.php` | Migrasi data untuk DB yang sudah berjalan: mengosongkan konfigurasi otomatis pada baris `Mata Ayam Pojok (Standar)`, dengan backup untuk rollback. |
| `resources/views/penjualan/create.blade.php` | Hapus atribut `data-auto-kelompok`/`data-qty-auto` yang sudah tidak dipakai (tidak ada perubahan tampilan). |
| `tests/Feature/Fls280FinishingRulesTest.php` | Tes auto-inject diganti: tanpa memilih finishing tidak ada mata ayam terpotong; memilih manual memotong stok sesuai qty; `Mata Ayam Tambahan` hanya 1 baris (6 pcs, bukan 10); tes reversal dan migrasi. |

Perilaku setelah perubahan:
- Menyimpan produk FLS280 tanpa memilih finishing tidak membuat baris
  `Mata Ayam Pojok (Standar)` dan tidak memotong stok mata ayam.
- `Mata Ayam Pojok (Standar)` tetap tersedia di dropdown finishing produk
  FLS280 dengan harga default Rp0; operator menentukan sendiri qty-nya.
- Stok `RING MATA AYAM` hanya terpotong sebesar qty finishing yang benar-benar
  dipilih dan disimpan.
- Tidak ada perubahan logika perhitungan harga, jurnal, SPK, produksi,
  RBAC, route, atau API.

## Tindak lanjut operator

Kode sudah menghentikan auto-inject tanpa perlu migrasi. Jalankan migrasi
berikut di lokal/staging agar data master juga bersih:

```
php artisan migrate --path=database/migrations/2026_12_24_110000_mata_ayam_pojok_pilihan_manual.php
```

Atau cukup `php artisan migrate`. Migrasi idempoten; bila baris sudah bersih
tidak mengubah apa pun. `down()` mengembalikan `FLS280` / `4` dari tabel backup
`finishing_mata_ayam_manual_backup_20261224`.

## Validasi (worktree staging + MariaDB sintetis 3307)

- `php -l` seluruh file PHP yang diubah: PASS
- `git diff --check`: PASS
- PHPUnit staging (`percetakan_erp_v2maint_testing`):
  - `Fls280FinishingRulesTest`: 11 passed (71 assertions)
  - Gabungan `Fls280FinishingRulesTest`, `LebihanAliasRekonsiliasiTest`,
    `MinimumLuasAkumulasiTest`, `FinishingBahanTerpakaiTest`,
    `PenjualanSusulanModeTest`, `EditNotaSelisihTest`: **60 passed**
    (260 assertions), 0 failure.
  - Ada warning deprecation PHPUnit untuk metadata doc-comment pada suite lama
    (tidak terkait perubahan ini).
- Eksekusi migrasi di DB lokal V2 nyata: NOT TESTED (dijalankan operator)
- Uji klik browser manual: NOT TESTED (tidak ada perubahan tampilan; form
  finishing manual sudah tersedia sebelumnya)
