# FLS280 — Porting Aturan Finishing ke V2

Status: **KODE TERPORTING & TERUJI — BELUM DI-MERGE/DEPLOY**
Tanggal: 3 Desember 2026
Branch: `feat/fls280-finishing-v2`
Basis: `b3ef9fbd` (HEAD `feat/thermal-font-ui-20261130` saat porting)
Commit kode: `c2bc24bc1d65490f19ccb35fb7bedae30b9e5df2`
Sumber: worktree staging `feat/fls280-finishing-staging` @ `9578c311`
Database uji: `percetakan_erp_finishing_v2_testing` + staging terisolasi
`percetakan_erp_finishing_testing` (MySQL 3307, data sintetis)

## 1. Ringkasan

Seluruh aturan FLS280 yang dibuktikan di staging diporting ke V2 **tanpa
mengubah route, controller, model, RBAC, atau alur bisnis lain**. Perubahan
terbatas pada lima file:

| File | Perubahan |
|---|---|
| `database/migrations/2026_12_02_090000_fls280_finishing_rules.php` | Kolom metadata master `finishing` (baru). |
| `app/Services/PenjualanCheckoutService.php` | Finishing otomatis kelompok, slobokan/lebihan, metode `sisi`, ukuran bahan untuk BOM, paritas minimum order erpV3. |
| `resources/views/penjualan/create.blade.php` | Data finishing di form, catatan ukuran tagihan vs bahan, ukuran tagihan di keranjang, penjaga simpan tidak memblokir minimum. |
| `tests/Feature/Fls280FinishingRulesTest.php` | 5 skenario aturan FLS280 (baru). |
| `tests/Feature/MinimumLuasAkumulasiTest.php` | Dua tes penolakan diganti tes penerimaan. |

File staging-only **tidak** diporting: `Fls280FinishingSeeder`,
`Fls280LiveDemoSeeder`, `serve-staging.php`, laporan/screenshot staging.
Keduanya seeder sengaja di-hard-fail pada database selain staging, jadi tidak
berguna untuk V2 produksi.

## 2. Perilaku yang sekarang berlaku di V2

- **Mata ayam pojok standar**: 4 pcs per unit disuntik server-side untuk
  produk ber-`kelompok_minimum = FLS280`, masuk `transaksi_detail_finishing`,
  nota, SPK, produksi, pemakaian bahan, dan reversal. Biaya Rp0.
- **Slobokan** (`ubah_ukuran = 1`): ukuran tagihan berubah sebelum harga,
  minimum, dan stok dihitung. 100×50 atas-bawah → 100×62; kiri-kanan → 112×50;
  4 sisi → 112×62. Biaya finishing Rp0; harga mengikuti tier ukuran baru.
- **Lebihan 2,5 cm** (`ubah_ukuran = 0`): tagihan tetap; hanya
  `p_bahan`/`l_bahan` yang bertambah (100×50 → bahan 105×55), dan BOM memakai
  ukuran bahan.
- **Potong press**: tarif per meter potong, minimum charge Rp2.000; tidak
  mengubah ukuran.
- **Mata ayam tambahan**: Rp700/pcs, memotong stok.
- **Minimum order**: **tidak ada lagi hard-block** untuk item tunggal di bawah
  `min_luas_total`. Selisih digulung ke baris terbesar sebagai
  `biaya_minimum`, `is_minimum_order=1`, dan catatan produksi
  `Termasuk Minimum Order <kelompok>: selisih X m²`. Ini paritas erpV3 dan
  menggantikan blokir V2 + pengecualian Styrofoam yang sekarang usang.

## 3. Aktivasi di V2 (wajib dilakukan owner/operator)

Migrasi hanya menambah kolom dengan nilai default aman. **Perilaku tidak
berubah sampai baris master `finishing` diisi.** Nilai yang dipakai staging:

| Nama finishing | Metode | `ubah_ukuran` | `sisi_panjang` | `sisi_lebar` | `tambah_panjang_cm` | `tambah_lebar_cm` | Otomatis | Harga |
|---|---|---|---|---|---|---|---|---|
| Potong Press Gambar | `LINEAR_GRID` | 0 | 0 | 0 | 0 | 0 | – | 450/m, min 2.000 |
| Slobokan Atas-Bawah | `sisi` | 1 | 1 | 0 | 0 | 12 | – | 0 |
| Slobokan Kiri-Kanan | `sisi` | 1 | 0 | 1 | 12 | 0 | – | 0 |
| Slobokan 4 Sisi | `sisi` | 1 | 1 | 1 | 12 | 12 | – | 0 |
| Lebihan 2,5 cm | `sisi` | 0 | 1 | 1 | 5 | 5 | – | 0 |
| Mata Ayam Pojok (Standar) | `quantity` | 0 | 0 | 0 | 0 | 0 | FLS280, qty 4 | 0 |
| Mata Ayam Tambahan | `quantity` | 0 | 0 | 0 | 0 | 0 | – | 700/pcs |

`id_bahan` + `qty_bahan_per_satuan` wajib diisi untuk kedua baris mata ayam
(1 pcs per satuan) agar stok terpotong. Produk FLS280 juga harus memiliki
`kelompok_minimum = FLS280` dan `min_luas_total = 1.0000`.

Langkah aktivasi (tidak dijalankan oleh agen ini):

```
php artisan migrate --force
# isi/ sesuaikan master finishing sesuai tabel di atas
php artisan optimize:clear
```

## 4. Bukti uji otomatis (V2, database sintetis)

```
DB_PORT=3307 DB_DATABASE=percetakan_erp_finishing_v2_testing \
  php vendor/bin/phpunit --filter='Fls280FinishingRulesTest|FinishingBahanTerpakaiTest|MinimumLuasAkumulasiTest'
```

**17 tes, 116 assertion — OK** (PHPUnit 11.5.58, PHP 8.2.12).
`RefreshDatabase` menjalankan seluruh migrasi dari nol, termasuk migrasi baru,
sehingga skema V2 tervalidasi. `php -l` pada semua file PHP berubah dan
`php artisan view:cache` juga PASS.

Tes terkait rekonsiliasi susulan juga dijalankan karena blokir di
`rekonsiliasiKelompokSusulan` ikut dihapus:

```
php vendor/bin/phpunit --filter='MinimumLuasRekonsiliasiTest'
```

**7 tes, 92 assertion — OK.** Total empat kelas terkait: **24 tes,
208 assertion — OK**. Seluruh suite V2 tidak dijalankan pada sesi ini.

## 5. Bukti live browser — kode V2, DB staging terisolasi

Server V2 dijalankan pada `127.0.0.1:8898` dengan env staging ditanam di proses
(tanpa `.env` produksi), database `percetakan_erp_finishing_testing`.

Alur: login admin → `/penjualan/kasir?id_konsumen=18` → produk
FLS280 Banner 3.2m → 100×50 → Slobokan Atas-Bawah → tambah keranjang →
Simpan.

Hasil layar:

- Catatan: *"Finishing mengubah ukuran: ukuran tagihan menjadi 100 × 62 cm;
  bahan 100 × 62 cm."*
- Harga estimasi Rp12.400 (0,62 m² × Rp20.000), finishing Rp0.
- Keranjang: *"Termasuk Minimum Order FLS280: selisih 0.38 m² (7.600)"*;
  subtotal dan total **Rp20.000**.
- Simpan berhasil: *"Berhasil! Transaksi disimpan."*

![Keranjang V2 100x50 + slobokan](assets/fls280-v2/01-kasir-keranjang-100x50-slobokan.png)

Bukti database nota `INV-20261203-001` (`id_transaksi=22`):

| Field | Nilai |
|---|---|
| `p_ukuran` × `l_ukuran` | 100 × **62** |
| `biaya_cetak` / `biaya_minimum` / `biaya_finishing` / `subtotal` | 20.000 / **7.600** / 0 / 20.000 |
| `is_minimum_order` | 1 |
| `catatan_produksi` | `Termasuk Minimum Order FLS280: selisih 0.38 m²` |
| Slobokan Atas-Bawah | `qty_pakai=2`, `biaya=0` |
| Mata Ayam Pojok | `qty_pakai=4`, `biaya=0` |
| Bahan FLS280 / MATA-AYAM | 0,6200 m² / 4 pcs |

![Nota V2 100x62 dengan minimum order](assets/fls280-v2/02-nota-100x62-minimum.png)

Catatan: V2 memakai nomor `INV-...`, sedangkan staging memakai `UJI-...`.
Angka tagihan, ukuran, dan pemotongan stok identik.

## 6. Keterbatasan

- **Belum dijalankan di database V2 produksi**; migrasi dan pengisian master
  finishing adalah kewenangan owner/operator. Tidak ada akses `.env`,
  `oriondb`, atau server produksi.
- Uji live V2 di atas memakai database staging yang sudah dimigrasi; validasi
  migrasi dari nol dilakukan oleh tes otomatis.
- Belum diuji ulang lewat UI: edit nota, order susulan, pembatalan/reversal
  lewat tombol, cetak SPK, dan papan produksi.
- Nota hasil uji berstatus `Menunggu Kasir`, jadi belum muncul di `/produksi`
  atau daftar SPK.
- Harga tier mengikuti master V2; keputusan harga final tetap milik owner.

## 7. Rollback

- Kode: revert commit `c2bc24bc` pada branch ini.
- Skema: `php artisan migrate:rollback --step=1` menjalankan `down()` yang
  menghapus tujuh kolom baru. Rollback hanya aman sebelum data finishing
  produksi diisi; setelah itu backup dulu.

## 8. Yang tidak dilakukan

- Tidak merge ke `main`, tidak deploy, tidak menyentuh produksi.
- Tidak mengubah `.env`, database produksi, RBAC, route, atau controller.
- Branch `feat/thermal-font-ui-20261130` tidak diubah; porting berada di
  branch terpisah `feat/fls280-finishing-v2`.
