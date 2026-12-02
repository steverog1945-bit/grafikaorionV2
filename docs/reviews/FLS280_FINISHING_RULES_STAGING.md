# FLS280 — Aturan Finishing Banner (STAGING, MENUNGGU PERSETUJUAN OWNER)

Status: **STAGING / TERBUKTI DI BROWSER — V2 BELUM DIUBAH**
Tanggal: 2 Desember 2026
Branch staging: `feat/fls280-finishing-staging`
Basis V2: `b3ef9fbd` (HEAD V2, tidak disentuh)
Database uji: `percetakan_erp_finishing_testing` (MySQL port 3307, terisolasi, data sintetis)
Commit kode: `50772dca` + `f54f4547` (tier V2 & bukti live) + `4809e086` (laporan)
Aplikasi uji: `php -S 127.0.0.1:8899` dengan env staging ditanam di proses (tanpa `.env` produksi)

## 0. Jawaban singkat: bagaimana dengan 100×50?

Dengan tier dan minimum order **disamakan persis dengan V2**, satu item FLS280
100×50 **tidak ditagih 0,5 m²** — order **diblokir** oleh minimum order
kelompok FLS280 sebesar 1 m². Pesan yang muncul di browser:

> Minimum order kelompok "FLS280" belum terpenuhi (0.50 m² dari 1 m²).
> Tambah item lain sekelompok atau ubah ukuran item ini ke minimum order.

Slobokan atas-bawah mengubah ukuran tagihan 100×50 menjadi 100×62
(0,62 m²), tetapi sebagai **satu-satunya item** kelompok FLS280 ukuran itu
tetap di bawah 1 m², jadi simpan tetap ditolak. Jadi aturan finishing belum
sempat menagih apa pun pada 100×50 tunggal.

Agar aturan finishing terbukti, uji live memakai order yang memenuhi minimum
V2: **100×100 = 1,00 m²**. Dua nota nyata tersimpan dan cocok dengan tampilan
browser (bagian 4).

## 1. Keputusan owner yang diuji

| Aturan | Perilaku |
|---|---|
| Potong press gambar | Jasa potong manual; Rp450/meter potong, minimum charge Rp2.000 per item. |
| Slobokan | Mengubah ukuran pesanan: 100×50 + atas-bawah → **100×62**; kiri-kanan → **112×50**; 4 sisi → **112×62**. Biaya finishing **Rp0**; harga mengikuti ukuran baru per tier. |
| Lebihan 2,5 cm | **Rp0**; tidak mengubah ukuran tagihan, hanya menambah bahan (100×50 → bahan 105×55). |
| Mata ayam pojok standar | **4 pcs otomatis** per unit, **Rp0**, ikut nota/SPK/produksi/stok. |
| Mata ayam tambahan | **Rp700/pcs** sesuai permintaan, memotong stok. |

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

UI `penjualan/create.blade.php` (staging) mengenal `sisi`, `ubah_ukuran`, dan
`tambah_*`: menampilkan ukuran tagihan vs ukuran bahan serta menghitung
subtotal dari ukuran tagihan.

## 4. Bukti live browser (ERP staging asli, bukan mockup)

Lingkungan: Chrome 152, viewport **850×777 CSS px** (layout desktop ≥768 px),
login `admin` (role Administrator staging), data sintetis, tier V2.

### 4.1 Nota UJI-20261202-003 — Slobokan 100×100 → 100×112

- Route: `/penjualan/kasir?id_konsumen=18`
- Input 100×100, tambah `Slobokan Atas-Bawah`.
- Layar: *"Finishing mengubah ukuran: ukuran tagihan menjadi 100 × 112 cm;
  bahan 100 × 112 cm."*
- Harga estimasi **Rp22.400** untuk **1,12 m²** × Rp20.000.
- Tersimpan sebagai nota `UJI-20261202-003` (`id_transaksi=19`).

![Kasir slobokan 100x112](assets/fls280-staging/01-kasir-slobokan-100x112.png)

![Keranjang slobokan](assets/fls280-staging/02-keranjang-slobokan-100x112.png)

Bukti database nota 003:

| Field | Nilai |
|---|---|
| `p_ukuran` × `l_ukuran` | 100 × **112** |
| `biaya_cetak` / `biaya_finishing` / `subtotal` | 22.400 / 0 / 22.400 |
| Finishing Slobokan Atas-Bawah | `qty_pakai=2` (2 m sisi), `biaya=0` |
| Finishing Mata Ayam Pojok | `qty_pakai=4`, `biaya=0`, catatan `Standar FLS280` |
| Bahan cetak FLS280 | 1,1200 m² (stok 97,7775 → 96,6575) |
| Bahan mata ayam | 4 pcs (stok 490 → 486) |

![Nota slobokan](assets/fls280-staging/05-nota-slobokan-100x112.png)

### 4.2 Nota UJI-20261202-004 — Potong press + lebihan + mata ayam tambahan

- Input 100×100, tambah `Potong Press Gambar`, `Lebihan 2,5 cm`, dan
  `Mata Ayam Tambahan` qty 2.
- Layar: Potong Press **Rp2.000** (minimum charge; potong 50×50 dari media
  100×100), Lebihan **Rp0**, Mata Ayam Tambahan **2 × Rp700 = Rp1.400**,
  Total Finishing **Rp3.400**.
- Catatan ukuran: *"ukuran bahan menjadi 105 × 105 cm"*; tagihan tetap
  1,00 m².
- Subtotal **Rp23.400** (cetak 20.000 + finishing 3.400).
- Tersimpan sebagai nota `UJI-20261202-004` (`id_transaksi=20`).

![Kasir potong press, lebihan, mata ayam tambahan](assets/fls280-staging/03-kasir-potong-lebihan-extra.png)

![Keranjang potong press, lebihan, mata ayam tambahan](assets/fls280-staging/04-keranjang-potong-lebihan-extra.png)

Bukti database nota 004:

| Field | Nilai |
|---|---|
| `p_ukuran` × `l_ukuran` | 100 × **100** (tagihan tidak berubah) |
| `biaya_cetak` / `biaya_finishing` / `subtotal` | 20.000 / 3.400 / 23.400 |
| Potong Press | potong 50×50, media 100×100, `biaya=2.000` |
| Lebihan 2,5 cm | `qty_pakai=4`, `biaya=0` |
| Mata Ayam Tambahan | `qty_pakai=2`, `biaya=1.400` |
| Mata Ayam Pojok otomatis | `qty_pakai=4`, `biaya=0` |
| Bahan cetak FLS280 | **1,1025 m²** = 105×105 (stok 96,6575 → 95,5550) |
| Bahan mata ayam | 2 + 4 = 6 pcs (stok 486 → 480) |

![Nota potong press, lebihan, mata ayam tambahan](assets/fls280-staging/06-nota-potong-lebihan-extra.png)

### 4.3 100×50 tunggal — diblokir minimum order V2

Input 100×50 + Slobokan Atas-Bawah (tagihan menjadi 100×62 = 0,62 m²),
lalu Simpan. Browser menolak:

> Minimum order kelompok "FLS280" belum terpenuhi (0.50 m² dari 1 m²).
> Tambah item lain sekelompok atau ubah ukuran item ini ke minimum order.

![Minimum order 100x50 diblokir](assets/fls280-staging/07-minimum-100x50-diblokir.png)

Catatan: penjaga simpan di layar memakai ukuran **input** (0,50 m²), bukan
ukuran tagihan slobokan (0,62 m²). Server juga akan menolak karena 0,62 m²
masih di bawah 1 m² sebagai item tunggal. Untuk 100×50 hasilnya sama
(diblokir); celah tepi kasus ini dicatat di bagian 6.

### 4.4 Kartu stok (dari DB staging)

| Nota | Bahan | Qty OUT | Stok |
|---|---|---|---|
| UJI-20261202-001 | FLS280 | 1,1200 m² | 100 → 98,88 |
| UJI-20261202-001 | Mata ayam | 4 pcs | 500 → 496 |
| UJI-20261202-002 | FLS280 | 1,1025 m² | 98,88 → 97,7775 |
| UJI-20261202-002 | Mata ayam | 2 + 4 pcs | 496 → 490 |
| UJI-20261202-003 | FLS280 | 1,1200 m² | 97,7775 → 96,6575 |
| UJI-20261202-003 | Mata ayam | 4 pcs | 490 → 486 |
| UJI-20261202-004 | FLS280 | 1,1025 m² | 96,6575 → 95,5550 |
| UJI-20261202-004 | Mata ayam | 2 + 4 pcs | 486 → 480 |

Nota 001/002 adalah dua order pertama dengan input yang sama; nota 003/004
adalah pengulangan yang dipakai untuk screenshot. Nilainya identik.

## 5. Bukti uji otomatis (staging terisolasi)

```
php vendor/bin/phpunit --filter='Fls280FinishingRulesTest|FinishingBahanTerpakaiTest|MinimumLuasAkumulasiTest'
```

**17 tes, 108 assertion — OK** (PHPUnit 11.5.58, PHP 8.2.12).

`Fls280FinishingRulesTest` membuktikan:
1. Mata ayam 4 pojok otomatis masuk nota, biaya 0, stok mata ayam 1000→996.
2. Slobokan atas-bawah → `p_ukuran=100`, `l_ukuran=62`, biaya finishing 0,
   harga ikut tier 0,62 m², stok bahan 100→99,38.
3. Lebihan → `qty_pakai=3 m`, biaya 0, bahan 0,5775 m², subtotal tetap.
4. Mata ayam tambahan 6 → baris otomatis 4 + tambahan 6, stok 990,
   biaya 6×Rp700 = Rp4.200.
5. Reversal mengembalikan bahan cetak dan mata ayam, snapshot bersih.

Tes memakai produk sendiri (bukan seeder live), jadi angka tier V2 di seeder
tidak mengubah hasil tes.

## 6. Keterbatasan yang jujur

- **Celah ukuran minimum vs slobokan**: penjaga simpan dan panel Minimum Order
  di layar memakai ukuran input, bukan ukuran tagihan setelah slobokan. Untuk
  100×50 keduanya di bawah 1 m² sehingga sama-sama diblokir. Tetapi input
  mis. 100×95 (0,95 m²) yang setelah slobokan menjadi 100×107 (1,07 m²) bisa
  diblokir lebih awal oleh layar, padahal server akan menerimanya. Ini perlu
  diselaraskan sebelum porting; belum diuji di browser (NOT TESTED).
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
  `migrate:fresh` ke `percetakan_erp_finishing_testing` setiap run, jadi nota
  UJI-20261202-001…004 tidak lagi ada setelah tes terakhir dijalankan. Semua
  angka database di laporan ini dicatat **sebelum** reset; screenshot dan
  capture DB adalah bukti saat nota masih tersimpan. Untuk memeriksa ulang,
  jalankan `php artisan db:seed --class=Fls280LiveDemoSeeder` (dengan env
  staging) lalu ulangi alur kasir di bagian 4.

## 6b. Cara mereproduksi bukti

```
# 1. seed data sintetis (DB harus bernama ..._finishing_testing)
php artisan db:seed --class=Fls280FinishingSeeder
php artisan db:seed --class=Fls280LiveDemoSeeder

# 2. jalankan server staging terisolasi
php -S 127.0.0.1:8899 -t public serve-staging.php

# 3. buka http://127.0.0.1:8899/masuk  (admin / staging123)
# 4. Kasir: /penjualan/kasir?id_konsumen=18
#    - 100×100 + Slobokan Atas-Bawah -> tagihan 100×112, Rp22.400
#    - 100×100 + Potong Press + Lebihan 2,5 cm + Mata Ayam Tambahan 2
#      -> cetak Rp20.000, finishing Rp3.400, total Rp23.400
#    - 100×50 tunggal -> Simpan ditolak minimum order FLS280
```


## 7. Yang belum diubah

- **V2 tidak disentuh.** Tidak ada migration, service, view, route, atau tes V2
  yang diubah. Semua perubahan berada di worktree staging.
- Tidak ada merge, deploy, atau akses produksi/`.env`/`oriondb`.

## 8. Persetujuan yang diminta

1. Setujui aturan dan harga finishing di tabel bagian 1.
2. Setujui bahwa slobokan mengubah ukuran pesanan (bukan sekadar bahan) dan
   lebihan hanya menambah bahan.
3. **Keputusan minimum order FLS280**: tetap seperti V2 (item tunggal <1 m²
   diblokir, sehingga 100×50 tidak bisa dipesan), atau beri pengecualian
   FLS280 agar 100×50 boleh dan ditagih sesuai luasnya? Ini menentukan apakah
   100×50 akan pernah sampai ke penagihan finishing.
4. Setelah disetujui: port migration + service + seeder + tes + JS UI ke V2
   pada branch yang ditunjuk, lalu uji ulang di staging V2.
