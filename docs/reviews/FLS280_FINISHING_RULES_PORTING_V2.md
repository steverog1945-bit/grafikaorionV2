# FLS280 — Porting Aturan Finishing ke V2

> **Pembaruan 24 Desember 2026:** penyuntikan otomatis `Mata Ayam Pojok (Standar)`
> 4 pcs/unit sudah **dihapus** (keputusan owner, opsi C). Finishing ini sekarang
> murni pilihan manual operator. Lihat
> `docs/reviews/MATA_AYAM_POJOK_PILIHAN_MANUAL_V2_20261224.md`. Catatan di bawah
> adalah riwayat porting 3 Desember 2026 sebelum perubahan tersebut.

Status: **KODE TERPORTING, TERUJI, DAN SUDAH DITERAPKAN DI DB LOKAL — BELUM DI-MERGE/DEPLOY**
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

File staging-only **tidak** diporting: `Fls280LiveDemoSeeder`, `serve-staging.php`,
laporan/screenshot staging, dan versi lama `Fls280FinishingSeeder` yang
hard-fail pada database selain staging. Sebagai gantinya V2 memiliki
`database/seeders/Fls280FinishingSeeder.php` yang idempotent, tidak bergantung
nama database staging, dan hanya menolak `oriondb`.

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

## 3. Aktivasi di V2

Migrasi hanya menambah kolom dengan nilai default aman. **Perilaku tidak
berubah sampai baris master `finishing` diisi.** Nilai yang dipakai staging dan
sudah diterapkan di database V2 `grafikaorionv2`:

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
agar stok terpotong. Produk FLS280 juga harus memiliki
`kelompok_minimum = FLS280` dan `min_luas_total = 1.0000`.

### 3.1 Sudah diterapkan di `grafikaorionv2` (3 Desember 2026)

- Migrasi `2026_12_02_090000_fls280_finishing_rules` sudah tercatat di tabel
  `migrations`; tujuh kolom baru ada di tabel `finishing`.
- Lima produk FLS280 (`FLS280 3.2m`, `2.2m`, `2.6m`, `1.6m`, `1.1m`) sudah
  memiliki `kelompok_minimum = FLS280` dan `min_luas_total = 1.0000`.
- Tujuh baris master finishing diisi lewat
  `php artisan db:seed --class=Fls280FinishingSeeder --force`:
  `Potong Press Gambar` (id 23), `Slobokan Atas-Bawah` (24),
  `Slobokan Kiri-Kanan` (25), `Slobokan 4 Sisi` (26), `Lebihan 2,5 cm` (27),
  `Mata Ayam Pojok (Standar)` (28), `Mata Ayam Tambahan` (29).
- Ketujuh baris diberi `id_kategori = 3` (OUTDOOR) mengikuti kategori bahan
  produk FLS280, supaya tidak muncul sebagai opsi gratis di produk
  indoor/stiker. Penyuntikan mata ayam standar tetap server-side lewat
  `otomatis_kelompok`, tidak bergantung filter kategori.
- Ketujuh baris juga sudah ditempatkan di divisi **FLORA OUTDOOR**
  (`id_mesin` mesin bernama FLORA OUTDOOR). Sebelumnya `id_mesin` kosong,
  sehingga baris finishing ini tampil sebagai "Tanpa Divisi" dan pekerjaan
  finishing FLS280 tidak punya penanggung jawab divisi.
- Bahan mata ayam memakai master yang sudah ada: `RING MATA AYAM` (id 96).
  Stok RING dilacak dalam **pack** (`nilai_konversi = 1000`, 1 pack = 1000
  pcs), sedangkan jalur finishing mengurangi `bahan_baku.stok` langsung.
  Karena itu `qty_bahan_per_satuan` diisi **0,001** (1 pcs = 0,001 pack),
  bukan 1. Untuk bahan yang stoknya sudah dalam pcs, nilainya 1.
- Seeder aman dijalankan berulang (cari berdasarkan `nama_finishing`) dan
  hanya menolak database `oriondb`.

Verifikasi baca-saja setelah penerapan:

```
DB_DEFAULT=grafikaorionv2
APP_ENV=production
rows=7
```

Perintah aktivasi untuk environment lain (tidak dijalankan otomatis):

```
php artisan migrate --force
php artisan db:seed --class=Fls280FinishingSeeder --force
php artisan optimize:clear
```

### 3.2 Metode hitung yang dipakai

| Baris | `metode_hitung` | Cara hitung |
|---|---|---|
| Potong Press Gambar | `LINEAR_GRID` | Meter potong dari ukuran media × Rp450; minimum charge Rp2.000. Tidak mengubah ukuran/tagihan. |
| Slobokan Atas-Bawah / Kiri-Kanan / 4 Sisi | `sisi` | Qty = meter sisi yang dipilih × qty. `harga_default=0`, jadi tidak ada jasa tambahan; yang berubah adalah ukuran tagihan (`ubah_ukuran=1`). |
| Lebihan 2,5 cm | `sisi` | Qty = keliling (100×50 = 3 m), `harga_default=0`; hanya menambah bahan 5 cm keliling. |
| Mata Ayam Pojok (Standar) | `quantity` | 4 pcs/unit otomatis, Rp0. |
| Mata Ayam Tambahan | `quantity` | Qty input × Rp700/pcs. |

Harga produk FLS280 tetap memakai `setting_harga` per golongan konsumen.
Untuk golongan 1 (retail), produk `FLS280 3.2m`:

| Range luas | Harga |
|---|---|
| 0,01 – 0,99 m² | Rp20.000/m² |
| 1,00 – 224,00 m² | Rp20.000/m² |
| 224,01 – 448,00 m² | Rp17.000/m² |

Golongan lain sudah punya tarif sendiri di `setting_harga` (mis. golongan 2/3
Rp16.000, golongan 7 Rp14.000); aturan FLS280 tidak menimpanya.

Minimum order: luas aktual dibandingkan `min_luas_total = 1,0 m²`. Kekurangan
ditagih sebagai `biaya_minimum` pada baris terbesar, bukan blokir simpan.
Contoh 100×50 + Slobokan Atas-Bawah:

```
ukuran tagihan = 100 × 62 cm = 0,62 m²
0,62 × Rp20.000 = Rp12.400
minimum 1 m² = Rp20.000
biaya_minimum = Rp7.600
total = Rp20.000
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

- Aturan sudah **diterapkan di database lokal `grafikaorionv2`** (migrasi +
  tujuh baris master finishing) atas instruksi owner. Database produksi
  `oriondb` dan server produksi tidak disentuh.
- Uji live V2 pada bagian 5 memakai database staging terisolasi; validasi
  migrasi dari nol dilakukan oleh tes otomatis. **Belum ada nota uji yang
  disimpan ke `grafikaorionv2`** agar data operasional tidak tercemar.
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

## 9. Penetapan divisi FLORA OUTDOOR & audit hardcode (3 Desember 2026)

### 9.1 Penyebab "bocor ke divisi lain"

`finishing.id_mesin` adalah kolom divisi (divisi = mesin di master). Tujuh
baris finishing FLS280 dibuat tanpa `id_mesin`, sehingga:

- halaman Master Finishing menampilkannya sebagai `-` / "Umum";
- filter divisi tidak menemukannya di divisi mana pun;
- pekerjaan finishing FLS280 tidak punya divisi penanggung jawab.

Ini **bukan** hardcode yang mengarahkan finishing ke divisi lain; ini data
yang belum lengkap. Namun cara memperbaikinya menentukan apakah solusinya
menjadi hardcode baru atau tidak.

### 9.2 Perbaikan tanpa id numerik

`Fls280FinishingSeeder` sekarang mencari mesin lewat **nama**:

```php
$idMesinFlora = DB::table('mesin')
    ->whereRaw('UPPER(TRIM(nama_mesin)) = ?', [self::DIVISI])
    ->value('id_mesin');
```

Jika mesin `FLORA OUTDOOR` tidak ada, seeder berhenti dengan pesan jelas -
tidak menebak `id_mesin = 2`. Nama divisi dan kunci kelompok disimpan sebagai
konstanta di seeder (`DIVISI`, `KELOMPOK`), bukan tersebar sebagai angka.

Hasil di `grafikaorionv2`:

| id | Finishing | Divisi |
|---|---|---|
| 23 | Potong Press Gambar | FLORA OUTDOOR |
| 24 | Slobokan Atas-Bawah | FLORA OUTDOOR |
| 25 | Slobokan Kiri-Kanan | FLORA OUTDOOR |
| 26 | Slobokan 4 Sisi | FLORA OUTDOOR |
| 27 | Lebihan 2,5 cm | FLORA OUTDOOR |
| 28 | Mata Ayam Pojok (Standar) | FLORA OUTDOOR |
| 29 | Mata Ayam Tambahan | FLORA OUTDOOR |

`tanpa divisi = 0` untuk ketujuh baris.

### 9.3 Hardcode yang ditemukan dan diperbaiki

1. **`metode_hitung` ganda.** Perhitungan checkout sudah mendukung `sisi`,
   tetapi validasi `FinishingController` dan form master hanya mengenal
   `luas, keliling, quantity, LINEAR_GRID, KEPING_ROLL`. Akibatnya baris
   slobokan tidak bisa diedit lewat UI (selalu gagal validasi) dan hanya bisa
   diperbaiki lewat SQL - kondisi yang mempertahankan data tanpa divisi.
   Sekarang daftar metode menjadi satu sumber di
   `App\Models\Finishing::METODE_HITUNG`; controller memakai
   `Rule::in(Finishing::METODE_HITUNG)` dan form/filter/badge membaca
   konstanta label yang sama.
2. **Menambah `sisi` di UI.** Form tambah/edit, filter, badge, satuan tier
   harga, dan perhitungan qty di layar kasir sekarang mengenali `sisi`
   (qty = meter sisi yang ditandai di master × qty cetak).
3. **Sebelumnya seeder memakai angka `id_kategori`/`id_bahan`.** Sekarang
   kategori diturunkan dari BOM produk FLS280, bahan dicari lewat
   `kode_bahan`, satuan lewat nama, dan divisi lewat nama mesin.

Yang tetap berupa konstanta domain (bukan hardcode lingkungan): teks
`FLS280` sebagai kunci `kelompok_minimum`/`otomatis_kelompok` dan nama
`FLORA OUTDOOR` sebagai divisi aturan ini. Keduanya adalah aturan bisnis yang
memang diminta owner, bukan id database yang berubah antar environment.

### 9.4 Bukti uji

Dua tes baru di `tests/Feature/Fls280FinishingRulesTest.php`:

- `test_seeder_menetapkan_divisi_flora_outdoor_tanpa_hardcode_id` - mesin
  FLORA OUTDOOR sengaja diberi id bukan 2; ketujuh baris tetap harus
  menunjuk id tersebut.
- `test_finishing_metode_sisi_bisa_diubah_divisinya_lewat_master` - PUT
  `/finishing/{id}` dengan `metode_hitung=sisi` dan `id_mesin` FLORA OUTDOOR
  berhasil, dan sifat slobokan (`ubah_ukuran`, tambahan 12 cm) tidak hilang.

Hasil gabungan enam kelas terkait: **35 tes, 256 assertion - OK**.
`php -l`, `php artisan view:cache`, dan `git diff --check` juga PASS.

---

## 10. Audit lanjutan 3 Desember 2026 - sinkron layar vs server, hint, bukti visual

### 10.1 Temuan: angka finishing di layar bisa beda dari nota

Server (`PenjualanCheckoutService` baris 1044-1060) menambahkan ukuran
slobokan ke `$p/$l` SEBELUM menghitung qty finishing `luas`, `keliling`, dan
`sisi`. Layar kasir sebelumnya memakai `input_p`/`input_l` mentah untuk
`luas`/`keliling`, sehingga order `100x50 + Slobokan Atas-Bawah`:

- layar: luas finishing 0,50 m2 (Styrofoam 0,50 x Rp35.000 = Rp17.500)
- nota tersimpan: luas 0,62 m2 (0,62 x Rp35.000 = Rp21.700)

Selisih ini tidak pernah terlihat operator karena server menghitung ulang saat
simpan. Perbaikan di `resources/views/penjualan/create.blade.php`:

- `qtyAcuanFinishing()` memakai `ukuranBahanEfektif()` (ukuran tagihan setelah
  slobokan) untuk `luas` dan `keliling`, dengan parameter `extra` untuk
  finishing yang sedang dipilih tetapi belum masuk daftar.
- `qtySisiDariPanel()` ikut menghitung slobokan yang sedang dipilih.
- `qtySisiDariEntri()` (baru) menghitung ulang qty `sisi` dari SELURUH daftar
  saat `hitungUlangFinishingStandar()` berjalan, jadi urutan penambahan
  (sisi dulu lalu slobokan, atau sebaliknya) menghasilkan angka yang sama.
- Entri daftar menyimpan `sisi_panjang`/`sisi_lebar` dari `data-*` option.

`lebihan` tidak berubah: hanya menambah bahan, tidak mengubah luas tagihan.

### 10.2 Tes regresi yang ditambahkan

- `test_finishing_sisi_berbayar_memakai_ukuran_setelah_slobokan` -
  100x50 + slobokan atas-bawah + kiri-kanan = 112x62, qty sisi 3,48 m,
  biaya Rp8.700 (bukan 3,00 m / Rp7.500).
- `test_finishing_luas_berbayar_memakai_luas_setelah_slobokan` - laminasi
  Rp30.000/m2 ditagih 0,62 m2 = Rp18.600 walau slobokan ditaruh SETELAH
  laminasi di payload.

Hasil gabungan enam kelas finishing: **37 tes, 266 assertion - PASS**
(sebelumnya 35/256). `php -l`, `php artisan view:cache`, `git diff --check`
juga PASS.

### 10.3 Hint dipersingkat (tanpa mengubah id/name/action/logika)

- Papan mode edit dan susulan: paragraf panjang diringkas, makna tetap.
- Panel Potong Manual: contoh orientasi keping yang panjang dihapus; tinggal
  rumus + catatan produk per lembar.
- Panel Jahit Keping: pesan awal dan teks bantuan diringkas.
- Master Finishing: keterangan Harga Default diringkas.
- Tooltip "File Siap Cetak" dan "Saran Total Biaya" diringkas.

### 10.4 Bukti visual modal Master Bahan 390 px

Dua berkas nyata (bukan tautan karangan):

| Berkas | Sumber | Viewport |
| --- | --- | --- |
| ![](assets/modal-visual/v2-bahan-modal-390.png) | V2 live, staging terisolasi `127.0.0.1:8899`, login Administrator, commit kerja branch `feat/fls280-finishing-v2` | 390 x 844 (emulasi) |
| ![](assets/modal-visual/erpv3-bahan-modal-390.png) | ERPv3 `docs/reviews/assets/pwa-mobile-phase2/master-bahan-modal-390-real.png`, branch `visual/pro-direction` | 390 x 844 |

Kesimpulan: komponen `resources/views/components/modal.blade.php` identik di
kedua repo; perbedaan yang terlihat hanya tema (ERPv3 navy/Command Center vs
V2 dopelycolors) dan posisi scroll. Struktur field, urutan, label, dan
perilaku modal sama.

Catatan jujur: ERPv3 tidak dapat dijalankan ulang di mesin ini (tanpa `.env`,
`node_modules`, `public/build`), jadi gambarnya diambil dari artefak
screenshot nyata yang sudah ada di repo ERPv3, bukan capture baru.

### 10.5 Yang belum diuji (NOT TESTED)

- Simpan nota langsung di database operasional `grafikaorionv2` - sengaja
  tidak dilakukan agar data operasional tidak tercemar.
- Uji klik layar kasir pada rilis ini: JS diperiksa sintaksnya (node --check)
  dan alur server diuji lewat feature test, tetapi belum ada sesi browser
  pada DB V2 operasional.
