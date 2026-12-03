# FLS280 — Aturan Finishing Banner (STAGING, MENUNGGU PERSETUJUAN OWNER)

Status: **STAGING / TERBUKTI DI BROWSER — V2 BELUM DIUBAH**
Tanggal bukti terbaru: 3 Desember 2026
Branch staging: `feat/fls280-finishing-staging`
Basis V2: `b3ef9fbd` (HEAD V2, tidak disentuh)
Database uji: `percetakan_erp_finishing_testing` (MySQL port 3307, terisolasi, data sintetis)
Commit staging sebelumnya: `50772dca` + `f54f4547` (tier V2 & bukti live) + `4809e086` + `20c64e2a` (laporan)
Commit paritas & bukti 3 Des 2026: HEAD branch `feat/fls280-finishing-staging` (lihat `git log -1`)
Aplikasi uji: `php -S 127.0.0.1:8899` dengan env staging ditanam di proses (tanpa `.env` produksi)

## 0. Jawaban singkat: bagaimana dengan 100×50?

Sesuai perilaku **erpV3** dan instruksi owner 2 Desember 2026, order 100×50
**tetap tersimpan** dan **ditagih minimum order** — tidak diblokir:

- 100×50 tanpa finishing ukuran: luas 0,50 m², minimum 1 m².
  `biaya_cetak` = 20.000 (1 m² × Rp20.000), `biaya_minimum` = 10.000
  (selisih 0,50 m²), `subtotal` = 20.000.
- 100×50 + Slobokan Atas-Bawah: ukuran tagihan menjadi 100×62 = 0,62 m².
  `biaya_cetak` = 20.000, `biaya_minimum` = 7.600 (selisih 0,38 m²),
  `subtotal` = 20.000.

Keduanya benar-benar tersimpan sebagai nota (`UJI-20261203-002` dan
`UJI-20261203-001`) dan stok terpotong sesuai ukuran bahan. Bukti browser dan
database ada di bagian 4.

**Perbedaan dengan V2 saat ini:** V2 masih memblokir item tunggal di bawah
minimum (keputusan owner 15 Nov 2026 + pengecualian Styrofoam). Staging sudah
disamakan dengan erpV3: blokir dihapus, kekurangan tetap ditagihkan. Porting ke
V2 belum dilakukan dan menunggu persetujuan owner.

## 1. Keputusan owner yang diuji

| Aturan | Perilaku |
|---|---|
| Potong press gambar | Jasa potong manual; Rp450/meter potong, minimum charge Rp2.000 per item. |
| Slobokan | Mengubah ukuran pesanan: 100×50 + atas-bawah → **100×62**; kiri-kanan → **112×50**; 4 sisi → **112×62**. Biaya finishing **Rp0**; harga mengikuti ukuran baru per tier. |
| Lebihan 2,5 cm | **Rp0**; tidak mengubah ukuran tagihan, hanya menambah bahan (100×50 → bahan 105×55). |
| Mata ayam pojok standar | **4 pcs otomatis** per unit, **Rp0**, ikut nota/SPK/produksi/stok. |
| Mata ayam tambahan | **Rp700/pcs** sesuai permintaan, memotong stok. |
| Minimum order | Kekurangan luas **tidak memblokir simpan**; selisih ditagihkan sebagai `biaya_minimum` pada baris terbesar (paritas erpV3). |

## 2. Tier dan minimum order — sama persis dengan V2

Produk staging `FLS280 Banner 3.2m` memakai data V2 FLS280 (lihat
`docs/reviews/MINIMUM_ORDER_AKUMULASI_LUAS_VERIFIKASI.md`, produk #1):

| Konfigurasi | Nilai |
|---|---|
| `kelompok_minimum` | `FLS280` |
| `min_luas_total` | `1,0000` m² |
| `min_panjang` / `min_lebar` | `0` / `0` |
| Tier harga | `0,01–0,99` → Rp20.000/m² |
|  | `1,00–224` → Rp20.000/m² |
|  | `224,01–448` → Rp17.000/m² |

Tidak ada angka tier sintetis yang berbeda dari V2. Harga pada nota di bawah
murni hasil tier V2 di atas.

## 3. Implementasi (staging)

Kolom baru master `finishing`:

| Kolom | Arti |
|---|---|
| `otomatis_kelompok` | kelompok produk yang selalu mendapat finishing ini (`FLS280`) |
| `qty_otomatis_per_unit` | qty yang disuntikkan per unit (4 pojok) |
| `sisi_panjang`, `sisi_lebar` | sisi yang dihitung untuk metode `sisi` |
| `tambah_panjang_cm`, `tambah_lebar_cm` | tambahan ukuran (total dua sisi) |
| `ubah_ukuran` | 1 = mengubah ukuran tagihan (slobokan); 0 = hanya menambah bahan (lebihan) |

Alur checkout (`PenjualanCheckoutService::validasiItems`):

1. Baris otomatis disuntik server-side untuk `produk.kelompok_minimum = FLS280`,
   sehingga masuk `transaksi_detail_finishing`, nota, SPK, produksi, snapshot
   bahan, dan reversal.
2. Slobokan menambah `p`/`l` **sebelum** harga, minimum, dan stok dihitung.
3. Lebihan tidak menyentuh `p`/`l` tagihan; hanya `p_bahan`/`l_bahan`.
4. Baris ber-`ubah_ukuran` dilewati saat menjumlah tambahan bahan agar tidak
   terhitung dua kali.
5. Bahan cetak dipotong saat checkout; reversal mengembalikan snapshot.
6. **Paritas erpV3:** tidak ada lagi `throw` untuk item tunggal di bawah
   `min_luas_total`. Selisih digulung ke baris terbesar sebagai `biaya_minimum`
   + `is_minimum_order=1` + catatan `Termasuk Minimum Order <kelompok>: selisih
   X m²`. Penghapusan blok dilakukan di `validasiItems` **dan**
   `rekonsiliasiKelompokSusulan`; pengecualian Styrofoam yang jadi usang ikut
   dihapus.

UI `penjualan/create.blade.php` (staging):

- Mengenal `sisi`, `ubah_ukuran`, dan `tambah_*`: menampilkan ukuran tagihan vs
  ukuran bahan serta menghitung subtotal dari ukuran tagihan.
- Penjaga `simpanTransaksi()` tidak lagi menolak item tunggal di bawah minimum.
  Peringatan diubah menjadi informasi: kekurangan tetap ditagihkan, simpan
  tetap boleh.
- Baris keranjang menyimpan `p_tagihan`/`l_tagihan`; panel Minimum Order
  memakai ukuran tagihan (bukan ukuran input), sehingga slobokan 100×50
  dihitung 0,62 m² dan selisihnya 0,38 m².

## 4. Bukti live browser (ERP staging asli, bukan mockup)

Lingkungan: Chrome 152, viewport **850×777 CSS px**, DPR 0,8 (screenshot
842 px lebar), login `admin` (role Administrator staging), data sintetis, tier
V2. Nota dibuat 3 Desember 2026, database **tidak** di-reset setelah capture.

### 4.1 Nota UJI-20261203-001 — 100×50 + Slobokan (tagihan 100×62), tersimpan & ditagih minimum

- Route: `/penjualan/kasir?id_konsumen=18`
- Input 100×50, tambah `Slobokan Atas-Bawah`.
- Layar: *"Finishing mengubah ukuran: ukuran tagihan menjadi 100 × 62 cm;
  bahan 100 × 62 cm."*
- Harga estimasi **Rp12.400** untuk **0,62 m²** × Rp20.000.
- Keranjang: selisih minimum **0,38 m² (Rp7.600)**; subtotal dan total
  **Rp20.000**.
- Tombol Simpan berhasil — SweetAlert *"Berhasil! Transaksi disimpan."*

![Kasir slobokan 100x62](assets/fls280-staging/01-kasir-slobokan-100x62.png)

![Keranjang slobokan dengan minimum](assets/fls280-staging/02-keranjang-slobokan-minimum.png)

Bukti database nota 001:

| Field | Nilai |
|---|---|
| `p_ukuran` × `l_ukuran` | 100 × **62** |
| `biaya_cetak` / `biaya_minimum` / `biaya_finishing` / `subtotal` | 20.000 / **7.600** / 0 / 20.000 |
| `is_minimum_order` | 1 |
| `catatan_produksi` | `Termasuk Minimum Order FLS280: selisih 0.38 m²` |
| Finishing Slobokan Atas-Bawah | `qty_pakai=2` (2 m sisi), `biaya=0` |
| Finishing Mata Ayam Pojok | `qty_pakai=4`, `biaya=0` |
| Bahan cetak FLS280 | 0,6200 m² |
| Bahan mata ayam | 4 pcs |

![Nota slobokan dengan minimum](assets/fls280-staging/03-nota-slobokan-minimum.png)

### 4.2 Nota UJI-20261203-002 — 100×50 tanpa finishing ukuran, tersimpan & ditagih minimum

- Input 100×50 tanpa finishing pengubah ukuran.
- Keranjang: luas 0,5 m², minimum 1 m², kekurangan **0,5 m² (Rp10.000)**.
- Subtotal dan total **Rp20.000**; Simpan berhasil.

![Keranjang 100x50 dengan minimum](assets/fls280-staging/04-keranjang-100x50-minimum.png)

Bukti database nota 002:

| Field | Nilai |
|---|---|
| `p_ukuran` × `l_ukuran` | 100 × **50** |
| `biaya_cetak` / `biaya_minimum` / `biaya_finishing` / `subtotal` | 20.000 / **10.000** / 0 / 20.000 |
| `is_minimum_order` | 1 |
| `catatan_produksi` | `Termasuk Minimum Order FLS280: selisih 0.5 m²` |
| Bahan cetak FLS280 | 0,5000 m² |
| Bahan mata ayam | 4 pcs |

![Nota 100x50 dengan minimum](assets/fls280-staging/05-nota-100x50-minimum.png)

### 4.3 Nota UJI-20261203-003 — Potong press + lebihan + mata ayam tambahan

- Input 100×100, tambah `Potong Press Gambar`, `Lebihan 2,5 cm`, dan
  `Mata Ayam Tambahan` qty 2.
- Layar: Potong Press **Rp2.000** (minimum charge; potong 50×50 dari media
  100×100), Lebihan **Rp0**, Mata Ayam Tambahan **2 × Rp700 = Rp1.400**,
  Total Finishing **Rp3.400**.
- Catatan ukuran: *"ukuran bahan menjadi 105 × 105 cm"*; tagihan tetap
  1,00 m².
- Subtotal **Rp23.400** (cetak 20.000 + finishing 3.400); tersimpan.

![Kasir potong press, lebihan, mata ayam tambahan](assets/fls280-staging/06-kasir-potong-lebihan-extra.png)

![Keranjang potong press, lebihan, mata ayam tambahan](assets/fls280-staging/07-keranjang-potong-lebihan-extra.png)

Bukti database nota 003:

| Field | Nilai |
|---|---|
| `p_ukuran` × `l_ukuran` | 100 × **100** (tagihan tidak berubah) |
| `biaya_cetak` / `biaya_finishing` / `subtotal` | 20.000 / 3.400 / 23.400 |
| `biaya_minimum` / `is_minimum_order` | 0 / 0 (minimum terpenuhi) |
| Potong Press | potong 50×50, media 100×100, `biaya=2.000` |
| Lebihan 2,5 cm | `qty_pakai=4`, `biaya=0` |
| Mata Ayam Tambahan | `qty_pakai=2`, `biaya=1.400` |
| Mata Ayam Pojok otomatis | `qty_pakai=4`, `biaya=0` |
| Bahan cetak FLS280 | **1,1025 m²** = 105×105 |
| Bahan mata ayam | 2 + 4 = 6 pcs |

![Nota potong press, lebihan, mata ayam tambahan](assets/fls280-staging/08-nota-potong-lebihan-extra.png)

### 4.4 Kartu stok (dari DB staging setelah tiga nota)

| Bahan | Qty OUT | Stok akhir |
|---|---|---|
| FLS280 | 0,6200 + 0,5000 + 1,1025 = 2,2225 m² | 100 → **97,7775** |
| Mata ayam | 4 + 4 + (2 + 4) = 14 pcs | 500 → **486** |

Tidak ada pemotongan stok saat menambah ke keranjang; stok baru berkurang saat
nota disimpan.

## 5. Bukti uji otomatis (staging terisolasi)

```
php vendor/bin/phpunit --filter='Fls280FinishingRulesTest|FinishingBahanTerpakaiTest|MinimumLuasAkumulasiTest'
```

**17 tes, 116 assertion — OK** (PHPUnit 11.5.58, PHP 8.2.12).

`Fls280FinishingRulesTest` membuktikan:
1. Mata ayam 4 pojok otomatis masuk nota, biaya 0, stok mata ayam 1000→996.
2. Slobokan atas-bawah → `p_ukuran=100`, `l_ukuran=62`, biaya finishing 0,
   harga ikut tier 0,62 m², stok bahan 100→99,38.
3. Lebihan → `qty_pakai=3 m`, biaya 0, bahan 0,5775 m², subtotal tetap.
4. Mata ayam tambahan 6 → baris otomatis 4 + tambahan 6, stok 990,
   biaya 6×Rp700 = Rp4.200.
5. Reversal mengembalikan bahan cetak dan mata ayam, snapshot bersih.

`MinimumLuasAkumulasiTest` sekarang mengunci paritas erpV3:
- `test_satu_item_di_bawah_minimum_tetap_tersimpan_dan_ditagih_minimum`
  (60×40 = 0,24 m² → `biaya_minimum=15.200`, `biaya_cetak`/`subtotal` 20.000);
- `test_satu_item_di_bawah_minimum_dengan_finishing_lain_tetap_tersimpan`.

Dua tes penolakan lama dihapus karena perilaku blokir sudah tidak dipakai.

## 6. Keterbatasan yang jujur

- **V2 masih memblokir.** Hasil di laporan ini adalah perilaku staging
  (paritas erpV3). Bila owner menyetujui, porting ke V2 harus ikut menghapus
  blokir di `PenjualanCheckoutService` (dua tempat), penjaga
  `simpanTransaksi()` di blade, dan dua tes penolakan. Belum dikerjakan.
- **Cetak SPK** (`/spk/nota/{id}/print`) membuka dialog print native sehingga
  tab tidak responsif; tidak dijadikan bukti screenshot. Isi finishing yang
  sama sudah terbukti di detail nota dan tabel `transaksi_detail_finishing`.
- **Papan Produksi** (`/produksi`) dan daftar **SPK** masih kosong karena nota
  berstatus `Menunggu Kasir` (belum masuk antrean produksi). Bukan kegagalan
  aturan finishing; alur status produksi tidak diubah.
- Belum diuji lewat UI: edit nota, order susulan, pembatalan penuh, dan reversal
  lewat tombol. Reversal sudah diuji otomatis (tes 5).
- Harga tier memakai data V2, tetapi keputusan harga final tetap milik owner.
- **Database staging di-reset oleh tes otomatis.** `RefreshDatabase` melakukan
  `migrate:fresh` ke `percetakan_erp_finishing_testing` setiap run. Nota
  `UJI-20261203-001…003` dicatat setelah run tes terakhir dan **masih ada** di
  DB saat laporan ini ditulis; semua angka di bagian 4 diambil dari DB tersebut.

## 6b. Cara mereproduksi bukti

```
# 1. seed data sintetis (DB harus bernama ..._finishing_testing)
php artisan db:seed --class=Fls280FinishingSeeder
php artisan db:seed --class=Fls280LiveDemoSeeder

# 2. jalankan server staging terisolasi
php -S 127.0.0.1:8899 -t public serve-staging.php

# 3. buka http://127.0.0.1:8899/masuk  (admin / staging123)
# 4. Kasir: /penjualan/kasir?id_konsumen=18
#    - 100x50 + Slobokan Atas-Bawah -> tagihan 100x62, total Rp20.000
#      (biaya_minimum 7.600) dan TERSIMPAN
#    - 100x50 tanpa finishing ukuran -> total Rp20.000
#      (biaya_minimum 10.000) dan TERSIMPAN
#    - 100x100 + Potong Press + Lebihan 2,5 cm + Mata Ayam Tambahan 2
#      -> cetak Rp20.000, finishing Rp3.400, total Rp23.400
```

## 7. Yang belum diubah

- **V2 tidak disentuh.** Tidak ada migration, service, view, route, atau tes V2
  yang diubah. Semua perubahan berada di worktree staging.
- Tidak ada merge, deploy, atau akses produksi/`.env`/`oriondb`.

## 8. Persetujuan yang diminta

1. Setujui aturan dan harga finishing di tabel bagian 1.
2. Setujui bahwa slobokan mengubah ukuran pesanan (bukan sekadar bahan) dan
   lebihan hanya menambah bahan.
3. **Setujui paritas minimum order**: item tunggal di bawah 1 m² tetap
   tersimpan dan ditagih selisihnya (seperti erpV3), menggantikan blokir V2
   saat ini.
4. Setelah disetujui: port migration + service + seeder + tes + JS UI ke V2
   pada branch yang ditunjuk, lalu uji ulang di staging V2.
